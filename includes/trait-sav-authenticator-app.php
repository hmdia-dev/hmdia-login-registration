<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Core Authenticator app enrollment and verification. */
trait HMDIA_Registration_Authenticator_App {
    /**
     * Verify and consume a code while holding the profile security lock.
     * Keep the existing metadata and counter so enrolled Pro users can sign in
     * after moving to Core.
     */
    public static function verify_totp( $user_id, $code ) {
        $user_id = absint( $user_id );
        if ( ! $user_id || ! self::user_totp_active( $user_id ) ) {
            return false;
        }

        $stored = (string) get_user_meta( $user_id, self::META_TOTP_SECRET, true );
        $last_counter = (int) get_user_meta( $user_id, self::META_TOTP_LAST_COUNTER, true );
        $secret = self::decrypt_totp_secret( $stored );
        $counter = self::matching_totp_counter( $secret, $code, $last_counter );
        if ( false === $counter ) {
            return false;
        }

        if ( ! update_user_meta( $user_id, self::META_TOTP_LAST_COUNTER, $counter ) ) {
            return new WP_Error( 'totp_counter_save', __( 'Security verification is temporarily unavailable. Please try again.', 'hmdia-login-registration' ), array( 'status' => 503 ) );
        }

        if ( ! HMDIA_Registration_Secrets::is_encrypted( $stored ) ) {
            $encrypted = HMDIA_Registration_Secrets::encrypt( $secret );
            if ( ! is_wp_error( $encrypted ) ) {
                update_user_meta( $user_id, self::META_TOTP_SECRET, $encrypted, $stored );
            }
        }
        return true;
    }

    private static function decrypt_totp_secret( $stored ) {
        $stored = trim( (string) $stored );
        if ( HMDIA_Registration_Secrets::is_encrypted( $stored ) ) {
            return HMDIA_Registration_Secrets::decrypt( $stored );
        }
        if ( 0 !== strpos( $stored, 'savenc1.' ) ) {
            return $stored;
        }

        $parts = explode( '.', $stored );
        if ( 4 !== count( $parts ) || ! function_exists( 'openssl_decrypt' ) ) {
            return '';
        }
        $iv = base64_decode( strtr( $parts[1], '-_', '+/' ), true );
        $tag = base64_decode( strtr( $parts[2], '-_', '+/' ), true );
        $cipher = base64_decode( strtr( $parts[3], '-_', '+/' ), true );
        if ( false === $iv || 12 !== strlen( $iv ) || false === $tag || 16 !== strlen( $tag ) || false === $cipher ) {
            return '';
        }

        $key = hash( 'sha256', wp_salt( 'auth' ) . '|ui-totp-secret-v1', true );
        $secret = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'ui-totp-v1' );
        return is_string( $secret ) ? trim( $secret ) : '';
    }

    private static function generate_totp_secret() {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach ( str_split( random_bytes( 20 ) ) as $byte ) {
            $bits .= str_pad( decbin( ord( $byte ) ), 8, '0', STR_PAD_LEFT );
        }
        $secret = '';
        foreach ( str_split( $bits, 5 ) as $group ) {
            $secret .= $alphabet[ bindec( $group ) ];
        }
        return $secret;
    }

    private static function matching_totp_counter( $secret, $code, $last_counter = 0 ) {
        $code = preg_replace( '/\D+/', '', (string) $code );
        $secret = strtoupper( preg_replace( '/[\s-]+/', '', $secret ) );
        if ( 6 !== strlen( $code ) || ! preg_match( '/\A[A-Z2-7]{16,128}={0,6}\z/', $secret ) ) {
            return false;
        }

        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach ( str_split( rtrim( $secret, '=' ) ) as $letter ) {
            $bits .= str_pad( decbin( strpos( $alphabet, $letter ) ), 5, '0', STR_PAD_LEFT );
        }
        $key = '';
        foreach ( str_split( substr( $bits, 0, strlen( $bits ) - strlen( $bits ) % 8 ), 8 ) as $byte ) {
            $key .= chr( bindec( $byte ) );
        }

        $current = intdiv( time(), 30 );
        foreach ( array( $current - 1, $current, $current + 1 ) as $counter ) {
            if ( $counter <= $last_counter ) {
                continue;
            }
            $digest = hash_hmac( 'sha1', pack( 'N2', 0, $counter ), $key, true );
            $offset = ord( $digest[19] ) & 0x0f;
            $value = unpack( 'N', substr( $digest, $offset, 4 ) )[1] & 0x7fffffff;
            $expected = str_pad( (string) ( $value % 1000000 ), 6, '0', STR_PAD_LEFT );
            if ( hash_equals( $expected, $code ) ) {
                return $counter;
            }
        }
        return false;
    }

    /** One short-lived encrypted enrollment per signed-in session. */
    private static function totp_setup_key( $user_id ) {
        $session = wp_get_session_token();
        if ( ! $session || ! WP_Session_Tokens::get_instance( $user_id )->verify( $session ) ) {
            return new WP_Error( 'totp_setup_session', __( 'Sign in again before setting up your authenticator app.', 'hmdia-login-registration' ), array( 'status' => 403 ) );
        }
        return 'hmdia_registration_totp_setup_' . hash_hmac( 'sha256', $user_id . '|' . $session, wp_salt( 'auth' ) );
    }

    private static function totp_setup_allowed( $user_id ) {
        if ( ! self::totp_method_enabled() ) {
            return new WP_Error( 'totp_unavailable', __( 'Authenticator app two-factor authentication is unavailable on this site.', 'hmdia-login-registration' ) );
        }
        $active = self::active_primary_methods( $user_id );
        if ( in_array( 'totp', $active, true ) ) {
            return new WP_Error( 'totp_already_enabled', __( 'An authenticator app is already enabled for your account.', 'hmdia-login-registration' ) );
        }
        if ( count( array_unique( array_merge( $active, self::legacy_premium_methods( $user_id ) ) ) ) >= 2 ) {
            return new WP_Error( 'two_factor_limit', __( 'You can configure at most two two-factor methods. Disable or remove one before adding another.', 'hmdia-login-registration' ) );
        }
        return true;
    }

    public function ajax_totp_begin() {
        $this->verify_profile_ajax( true, true );
        $user = wp_get_current_user();
        $result = self::with_profile_security_lock( $user->ID, static function () use ( $user ) {
            $allowed = self::totp_setup_allowed( $user->ID );
            if ( is_wp_error( $allowed ) ) {
                return $allowed;
            }
            $key = self::totp_setup_key( $user->ID );
            if ( is_wp_error( $key ) ) {
                return $key;
            }
            $budget = HMDIA_Registration_Request_Limiter::allow( 'totp_setup_begin', $user->ID, 10, 10 * MINUTE_IN_SECONDS );
            if ( is_wp_error( $budget ) ) {
                return $budget;
            }
            $secret = self::generate_totp_secret();
            $encrypted = HMDIA_Registration_Secrets::encrypt( $secret );
            if ( is_wp_error( $encrypted ) ) {
                return $encrypted;
            }

            $token = bin2hex( random_bytes( 24 ) );
            $state = array( 'token' => hash( 'sha256', $token ), 'secret' => $encrypted );
            if ( ! HMDIA_Registration_Compatibility::set_transient( $key, $state, 10 * MINUTE_IN_SECONDS ) ) {
                return new WP_Error( 'totp_setup_save', __( 'Authenticator setup could not be saved. Please try again.', 'hmdia-login-registration' ) );
            }
            $issuer = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
            $label = $issuer . ':' . $user->user_login;
            $uri = 'otpauth://totp/' . rawurlencode( $label ) . '?secret=' . rawurlencode( $secret ) . '&issuer=' . rawurlencode( $issuer ) . '&algorithm=SHA1&digits=6&period=30';
            return array( 'token' => $token, 'secret' => $secret, 'uri' => $uri );
        } );
        self::send_result( $result );
    }

    public function ajax_totp_confirm() {
        $this->verify_profile_ajax( true, true );
        HMDIA_Registration_Security::require_post_shape( array( 'setup_token', 'code' ) );
        $token = (string) HMDIA_Registration_Security::post_scalar( 'setup_token', 64 );
        $code = HMDIA_Registration_Security::post_scalar( 'code', 64 );
        $user = wp_get_current_user();
        $result = self::with_profile_security_lock( $user->ID, static function () use ( $user, $token, $code ) {
            $allowed = self::totp_setup_allowed( $user->ID );
            if ( is_wp_error( $allowed ) ) {
                return $allowed;
            }
            $key = self::totp_setup_key( $user->ID );
            if ( is_wp_error( $key ) ) {
                return $key;
            }
            $state = HMDIA_Registration_Compatibility::get_transient( $key );
            if ( ! is_array( $state ) || ! isset( $state['token'], $state['secret'] ) || ! hash_equals( $state['token'], hash( 'sha256', $token ) ) ) {
                return new WP_Error( 'totp_expired', __( 'Authenticator setup expired. Please start again.', 'hmdia-login-registration' ) );
            }

            $budget = HMDIA_Registration_Request_Limiter::allow( 'totp_setup', $user->ID, 10, 10 * MINUTE_IN_SECONDS );
            if ( is_wp_error( $budget ) ) {
                return $budget;
            }
            if ( false === self::matching_totp_counter( self::decrypt_totp_secret( $state['secret'] ), $code ) ) {
                return new WP_Error( 'totp_invalid', __( 'The authenticator code is incorrect. Check your device time and try again.', 'hmdia-login-registration' ) );
            }

            $had_two_factor = self::role_requires_2fa( $user ) || self::user_opted_in( $user->ID );
            if ( ! $had_two_factor || ! self::active_primary_methods( $user->ID ) ) {
                $session = wp_get_session_token();
                $sessions = WP_Session_Tokens::get_instance( $user->ID );
                $sessions->destroy_others( $session );
                if ( 1 !== count( $sessions->get_all() ) || ! $sessions->verify( $session ) ) {
                    return new WP_Error( 'totp_enrollment_sessions', __( 'Existing sessions could not be closed. Sign in again to retry setup.', 'hmdia-login-registration' ) );
                }
            }
            $activated = self::save_totp_preferences( $user->ID, array(
                self::META_TOTP_SECRET => $state['secret'],
                self::META_TOTP_LAST_COUNTER => '0',
                self::META_USER_TOTP_ENABLED => '1',
            ) );
            if ( is_wp_error( $activated ) ) {
                return $activated;
            }

            HMDIA_Registration_Compatibility::delete_transient( $key );
            $codes = self::recovery_codes_remaining( $user->ID ) ? array() : self::generate_recovery_codes( $user->ID );
            $message = is_wp_error( $codes )
                ? __( 'Authenticator app enabled. Generate recovery codes from your security settings.', 'hmdia-login-registration' )
                : __( 'Authenticator app enabled.', 'hmdia-login-registration' );
            return array(
                'enabled' => true,
                'overall' => (bool) $activated,
                'recovery_available' => true,
                'recovery_codes' => is_wp_error( $codes ) ? array() : $codes,
                'message' => $message,
            );
        } );
        self::send_result( $result );
    }

    public function ajax_totp_cancel() {
        $this->verify_profile_ajax( false );
        HMDIA_Registration_Security::require_post_shape( array( 'setup_token' ) );
        $token = (string) HMDIA_Registration_Security::post_scalar( 'setup_token', 64 );
        $user_id = get_current_user_id();
        $result = self::with_profile_security_lock( $user_id, static function () use ( $user_id, $token ) {
            $key = self::totp_setup_key( $user_id );
            if ( is_wp_error( $key ) ) {
                return $key;
            }
            $state = HMDIA_Registration_Compatibility::get_transient( $key );
            if ( is_array( $state ) && isset( $state['token'] ) && hash_equals( $state['token'], hash( 'sha256', $token ) ) ) {
                HMDIA_Registration_Compatibility::delete_transient( $key );
            }
            return array();
        } );
        self::send_result( $result );
    }

    public function ajax_totp_disable() {
        $this->verify_profile_ajax( true, true );
        $user = wp_get_current_user();
        $result = self::with_profile_security_lock( $user->ID, static function () use ( $user ) {
            $available = (bool) array_diff( self::active_primary_methods( $user->ID ), array( 'totp' ) );
            if ( self::user_totp_active( $user->ID ) && self::role_requires_2fa( $user ) && ! $available ) {
                return new WP_Error( 'two_factor_required', __( 'Your role requires two-factor authentication. Enable another active method before removing this method.', 'hmdia-login-registration' ) );
            }
            $removed = self::save_totp_preferences( $user->ID, array(
                self::META_USER_TOTP_ENABLED => null,
                self::META_TOTP_SECRET => null,
                self::META_TOTP_LAST_COUNTER => null,
            ) );
            if ( is_wp_error( $removed ) ) {
                return $removed;
            }

            return array(
                'enabled' => false,
                'overall' => (bool) $removed,
                'recovery_available' => $available,
                'message' => __( 'Authenticator app disabled.', 'hmdia-login-registration' ),
            );
        } );
        self::send_result( $result );
    }

    /** Save the method and the account's combined 2FA state under the profile lock. */
    private static function save_totp_preferences( $user_id, array $values ) {
        $previous = array();
        $result = true;
        foreach ( $values as $key => $value ) {
            $previous[ $key ] = metadata_exists( 'user', $user_id, $key ) ? get_user_meta( $user_id, $key, true ) : null;
            if ( $previous[ $key ] === $value ) {
                continue;
            }
            $saved = null === $value ? delete_user_meta( $user_id, $key ) : update_user_meta( $user_id, $key, $value );
            if ( ! $saved ) {
                $result = new WP_Error( 'totp_save_failed', __( 'The authenticator preference could not be saved. Please try again.', 'hmdia-login-registration' ) );
                break;
            }
        }
        if ( ! is_wp_error( $result ) ) {
            $result = self::sync_user_2fa_enabled( $user_id );
        }
        if ( is_wp_error( $result ) ) {
            foreach ( $previous as $key => $value ) {
                if ( null === $value ) {
                    delete_user_meta( $user_id, $key );
                } else {
                    update_user_meta( $user_id, $key, $value );
                }
            }
        }
        return $result;
    }
}

