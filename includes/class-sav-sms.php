<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Stable phone utilities and extension-supplied SMS transport. */
class HMDIA_Registration_SMS {
    private const PHONE_META = 'hmdia_registration_phone';
    private const PHONE_REVISION_META = 'hmdia_registration_sms_phone_revision';
    private const VERIFIED_PHONE_META = 'hmdia_registration_sms_verified_phone';
    private const LEGACY_VERIFIED_PHONE_META = 'sav_2fa_sms_phone';

    public static function bootstrap() {
        foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta' ) as $hook ) {
            add_action( $hook, array( __CLASS__, 'phone_metadata_changed' ), 10, 3 );
        }
    }

    public static function phone_metadata_changed( $meta_id, $user_id, $key ) {
        if ( self::PHONE_META === $key && $user_id > 0 ) {
            // Legacy writes are mirrored to the canonical key by Core's compatibility layer.
            update_user_meta( $user_id, self::VERIFIED_PHONE_META, '' );
            update_user_meta( $user_id, self::PHONE_REVISION_META, wp_generate_uuid4() );
        }
    }

    /**
     * Reference the currently assigned primary SMS number and its revision.
     * The proof stays server-side and cannot revive when a previous number is restored.
     */
    public static function primary_identity( $user_id, $requested = '' ) {
        if ( ! $user_id || ! HMDIA_Registration_Settings::get( 'signin_sms_enabled' ) ) {
            return '';
        }
        wp_cache_delete( $user_id, 'user_meta' );
        $phone = self::verified_phone( $user_id );
        if ( ! $phone || ( '' !== $requested && $phone !== $requested ) || self::verified_user_id_by_phone( $phone, $user_id ) ) {
            return '';
        }
        $revision = (string) get_user_meta( $user_id, self::PHONE_REVISION_META, true );
        return hash_hmac( 'sha256', $user_id . '|' . $phone . '|' . $revision, wp_salt( 'auth' ) );
    }

    public static function primary_proof_is_current( $user_id, $reference ) {
        return is_string( $reference ) && '' !== $reference && hash_equals( $reference, self::primary_identity( $user_id ) );
    }

    public static function verified_phone( $user_id ) {
        $stored = get_user_meta( $user_id, self::PHONE_META, true );
        $phone = is_scalar( $stored ) ? self::normalize_phone( $stored ) : '';
        if ( '' === $phone ) {
            return '';
        }
        // A legacy Pro factor was recorded only after completing an SMS challenge.
        // An explicit empty marker means the primary phone was changed after this update.
        if ( metadata_exists( 'user', $user_id, self::VERIFIED_PHONE_META ) ) {
            return $phone === get_user_meta( $user_id, self::VERIFIED_PHONE_META, true ) ? $phone : '';
        }
        if ( $phone === get_user_meta( $user_id, self::LEGACY_VERIFIED_PHONE_META, true ) ) {
            return $phone;
        }
        return self::legacy_phone_signup( $user_id, $phone ) && ! self::user_id_by_phone( $phone, $user_id ) ? $phone : '';
    }

    private static function legacy_phone_signup( $user_id, $phone ) {
        if ( metadata_exists( 'user', $user_id, self::VERIFIED_PHONE_META )
            || '1' !== (string) get_user_meta( $user_id, 'hmdia_registration_passwordless_account', true ) ) {
            return false;
        }
        $user = get_userdata( $user_id );
        if ( ! $user || '' !== $user->user_email ) {
            return false;
        }
        // Historical HMDIA signup omitted the built-in email field only in
        // phone-only mode, which required an SMS code before creating the user.
        // Require its original server-recorded number and a fresh SMS challenge.
        $snapshot = HMDIA_Registration_Registration_Fields::registration_snapshot( $user_id );
        $original = $snapshot['core:phone']['value'] ?? '';
        return ! array_key_exists( 'core:email', $snapshot )
            && ( $snapshot['core:phone']['type'] ?? '' ) === 'phone'
            && is_string( $original ) && $phone === self::normalize_phone( $original );
    }

    /** Promote historical proof only after a new SMS code was consumed. */
    public static function recover_legacy_signup( $user_id, $reference ) {
        $phone = self::verified_phone( $user_id );
        if ( ! $phone || ! self::legacy_phone_signup( $user_id, $phone ) ) {
            return true;
        }
        return HMDIA_Registration_Security::with_lock( 'registration_phone|' . $phone, static function () use ( $user_id, $phone, $reference ) {
            return self::primary_proof_is_current( $user_id, $reference ) && self::save_verified_phone( $user_id, $phone );
        } );
    }

    /** Look up verified owners without treating a contact field as a phone claim. */
    public static function verified_user_id_by_phone( $phone, $exclude_user_id = 0 ) {
        global $wpdb;
        $phone = self::normalize_phone( $phone );
        if ( '' === $phone ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Security-sensitive exact lookup must read live ownership.
        $owner = absint( $wpdb->get_var( $wpdb->prepare(
            "SELECT candidate.user_id FROM %i AS candidate
             WHERE candidate.meta_value = %s AND candidate.user_id <> %d
               AND EXISTS (SELECT 1 FROM %i AS phone WHERE phone.user_id = candidate.user_id AND phone.meta_key = %s AND phone.meta_value = candidate.meta_value)
               AND (candidate.meta_key = %s OR (candidate.meta_key = %s AND NOT EXISTS (
                   SELECT 1 FROM %i AS marker WHERE marker.user_id = candidate.user_id AND marker.meta_key = %s)))
             ORDER BY candidate.user_id LIMIT 1",
            $wpdb->usermeta,
            $phone,
            absint( $exclude_user_id ),
            $wpdb->usermeta,
            self::PHONE_META,
            self::VERIFIED_PHONE_META,
            self::LEGACY_VERIFIED_PHONE_META,
            $wpdb->usermeta,
            self::VERIFIED_PHONE_META
        ) ) );
        if ( $owner ) {
            return $owner;
        }
        $legacy = self::user_id_by_phone( $phone );
        return $legacy && absint( $exclude_user_id ) !== $legacy && self::legacy_phone_signup( $legacy, $phone )
            && ! self::user_id_by_phone( $phone, $legacy ) ? $legacy : 0;
    }

    /** Only call after SMS proof, while holding the registration_phone lock for this number. */
    public static function save_verified_phone( $user_id, $phone ) {
        $phone = self::normalize_phone( $phone );
        if ( ! $user_id || ! $phone || self::verified_user_id_by_phone( $phone, $user_id ) ) {
            return false;
        }
        update_user_meta( $user_id, self::PHONE_META, $phone );
        if ( $phone !== get_user_meta( $user_id, self::PHONE_META, true ) ) {
            return false;
        }
        update_user_meta( $user_id, self::VERIFIED_PHONE_META, $phone );
        return $phone === get_user_meta( $user_id, self::VERIFIED_PHONE_META, true );
    }

    public static function normalize_phone( $phone ) {
        $phone = trim( (string) $phone );
        $digits = preg_replace( '/\D+/', '', $phone );
        if ( ! $digits || strlen( $digits ) < 8 || strlen( $digits ) > 15 ) {
            return '';
        }
        return '+' . $digits;
    }

    public static function mask_phone( $phone ) {
        $phone = self::normalize_phone( $phone );
        if ( ! $phone ) {
            return '';
        }
        return substr( $phone, 0, min( 3, strlen( $phone ) - 4 ) ) . str_repeat( '•', max( 2, strlen( $phone ) - 7 ) ) . substr( $phone, -4 );
    }

    public static function user_id_by_phone( $phone, $exclude_user_id = 0 ) {
        global $wpdb;

        $phone = self::normalize_phone( $phone );
        if ( ! $phone || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            return 0;
        }

        $exclude_user_id = absint( $exclude_user_id );
        if ( $exclude_user_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared exact-phone lookup must see current account ownership; stale cache results could identify the wrong account.
            $user_id = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s AND user_id <> %d LIMIT 1",
                    'hmdia_registration_phone',
                    $phone,
                    $exclude_user_id
                )
            ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared exact-phone lookup must see current account ownership; stale cache results could identify the wrong account.
            $user_id = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
                    'hmdia_registration_phone',
                    $phone
                )
            ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        return absint( $user_id );
    }

    public static function format_code_message( $template, $code, $expires_minutes, $site_name = '' ) {
        $provider = apply_filters( 'hmdia_sms_provider', '' );
        if ( is_string( $provider ) && class_exists( $provider ) && $provider !== __CLASS__ && is_callable( array( $provider, 'format_code_message' ) ) ) {
            return call_user_func_array( array( $provider, 'format_code_message' ), func_get_args() );
        }
        return '';
    }

    public static function valid_account_sid( $sid ) {
        $provider = apply_filters( 'hmdia_sms_provider', '' );
        if ( is_string( $provider ) && class_exists( $provider ) && $provider !== __CLASS__ && is_callable( array( $provider, 'valid_account_sid' ) ) ) {
            return call_user_func_array( array( $provider, 'valid_account_sid' ), func_get_args() );
        }
        return false;
    }

    public static function normalize_sender( $sender ) {
        $provider = apply_filters( 'hmdia_sms_provider', '' );
        if ( is_string( $provider ) && class_exists( $provider ) && $provider !== __CLASS__ && is_callable( array( $provider, 'normalize_sender' ) ) ) {
            return call_user_func_array( array( $provider, 'normalize_sender' ), func_get_args() );
        }
        return '';
    }

    public static function encrypt_auth_token( $token ) {
        $provider = apply_filters( 'hmdia_sms_provider', '' );
        if ( is_string( $provider ) && class_exists( $provider ) && $provider !== __CLASS__ && is_callable( array( $provider, 'encrypt_auth_token' ) ) ) {
            return call_user_func_array( array( $provider, 'encrypt_auth_token' ), func_get_args() );
        }
        return '';
    }

    public static function decrypt_auth_token( $stored ) {
        $provider = apply_filters( 'hmdia_sms_provider', '' );
        if ( is_string( $provider ) && class_exists( $provider ) && $provider !== __CLASS__ && is_callable( array( $provider, 'decrypt_auth_token' ) ) ) {
            return call_user_func_array( array( $provider, 'decrypt_auth_token' ), func_get_args() );
        }
        return '';
    }

    public static function configured(  ) {
        $provider = apply_filters( 'hmdia_sms_provider', '' );
        if ( is_string( $provider ) && class_exists( $provider ) && $provider !== __CLASS__ && is_callable( array( $provider, 'configured' ) ) ) {
            return call_user_func_array( array( $provider, 'configured' ), func_get_args() );
        }
        return false;
    }

    public static function test_connection( $sid, $token, $from ) {
        $provider = apply_filters( 'hmdia_sms_provider', '' );
        if ( is_string( $provider ) && class_exists( $provider ) && $provider !== __CLASS__ && is_callable( array( $provider, 'test_connection' ) ) ) {
            return call_user_func_array( array( $provider, 'test_connection' ), func_get_args() );
        }
        return new WP_Error( 'sms_provider_missing', __( 'The SMS provider is unavailable. Install and activate the SMS add-on.', 'hmdia-login-registration' ) );
    }

    public static function send_code( $phone, $code, $expires_minutes = 10 ) {
        $provider = apply_filters( 'hmdia_sms_provider', '' );
        if ( is_string( $provider ) && class_exists( $provider ) && $provider !== __CLASS__ && is_callable( array( $provider, 'send_code' ) ) ) {
            return call_user_func_array( array( $provider, 'send_code' ), func_get_args() );
        }
        return new WP_Error( 'sms_provider_missing', __( 'The SMS provider is unavailable. Install and activate the SMS add-on.', 'hmdia-login-registration' ) );
    }
}
