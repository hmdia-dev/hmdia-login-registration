<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** A short-lived directory of email registrations that have no WordPress user yet. */
final class HMDIA_Registration_Pending {
    private const INDEX = 'hmdia_registration_pending_directory';

    private static function address_id( $email ) {
        return hash_hmac( 'sha256', 'pending-address|' . strtolower( trim( $email ) ), wp_salt( 'auth' ) );
    }

    private static function row_id( $key ) {
        // A stale button cannot target another signup, even for the same address.
        return hash_hmac( 'sha256', 'pending-row|' . $key, wp_salt( 'auth' ) );
    }

    private static function index() {
        $rows = get_transient( self::INDEX );
        $now = time();
        return is_array( $rows ) ? array_filter( $rows, static function ( $row ) use ( $now ) {
            return ( $row['expires'] ?? 0 ) > $now && is_string( $row['key'] ?? null );
        } ) : array();
    }

    /**
     * Index only one-way session keys and timestamps. The original expiring session
     * remains authoritative, including on installations using an external object cache.
     * Failure to update the directory must never interrupt registration or delivery.
     */
    private static function update( $email, $key = '', $ttl = 0, $fresh = false ) {
        $address = self::address_id( $email );
        HMDIA_Registration_Security::with_lock( self::INDEX . '|' . get_current_blog_id(), static function () use ( $address, $key, $ttl, $fresh ) {
            $rows = self::index();
            $prior = $rows[ $address ] ?? null;
            if ( '' === $key ) {
                unset( $rows[ $address ] );
            } else {
                // A resend from an older browser tab must not replace a newer signup.
                if ( ! $fresh && $prior && $prior['key'] !== $key ) {
                    return;
                }
                $rows[ $address ] = array(
                    'key'     => $key,
                    'created' => $prior && $key === $prior['key'] ? $prior['created'] : time(),
                    'expires' => time() + $ttl,
                );
            }
            if ( $rows ) {
                set_transient( self::INDEX, $rows, max( 1, max( array_column( $rows, 'expires' ) ) - time() ) );
            } else {
                delete_transient( self::INDEX );
            }
        } );
    }

    public static function remember( array $flow, $key, $ttl, $fresh ) {
        $email = $flow['pending_registration']['email'] ?? '';
        if ( empty( $flow['user_id'] ) && is_email( $email ) && in_array( $flow['purpose'], array( 'registration_pending', 'registration_link_pending' ), true ) ) {
            self::update( $email, $key, $ttl, $fresh );
        }
    }

    public static function forget( array $flow ) {
        if ( ! empty( $flow['pending_registration']['email'] ) ) {
            self::update( $flow['pending_registration']['email'] );
        }
    }

    /** Recheck the signup under the OTP delivery lock as well as in the directory. */
    public static function is_current( array $flow, $key, $rows = null ) {
        $pending = $flow['pending_registration'] ?? array();
        $email = $pending['email'] ?? '';
        if ( ! empty( $flow['user_id'] ) || ! is_email( $email ) || ! empty( $flow['public_channel'] )
            || ! in_array( $flow['purpose'] ?? '', array( 'registration_pending', 'registration_link_pending' ), true )
            || email_exists( $email ) || ( empty( $pending['auto_username'] ) && username_exists( $pending['username'] ?? '' ) ) ) {
            return false;
        }
        if ( 'registration_link_pending' === $flow['purpose'] && ( $flow['registration_resend_id'] ?? '' ) !== $key ) {
            return false;
        }
        $rows = $rows ?? self::index();
        return $key === ( $rows[ self::address_id( $email ) ]['key'] ?? null );
    }

    /** A settings change must not redirect a pending signup to a different verification method. */
    private static function disabled_message( $link ) {
        if ( HMDIA_Registration_Settings::get( $link ? 'email_registration_link_active' : 'email_registration_otp_active' ) ) {
            return '';
        }
        return $link
            ? __( 'Magic Link is disabled for registration.', 'hmdia-login-registration' )
            : __( 'Email OTP is disabled for registration.', 'hmdia-login-registration' );
    }

    /** Return only the fields needed for display, ordering, and countdowns. */
    public static function entries() {
        $entries = array();
        $rows = self::index();
        foreach ( $rows as $row ) {
            $key = $row['key'];
            $flow = get_transient( $key );
            if ( ! is_array( $flow ) || ! self::is_current( $flow, $key, $rows ) ) {
                continue;
            }
            $pending = $flow['pending_registration'];
            $link = 'registration_link_pending' === $flow['purpose'];
            $remaining = $link ? HMDIA_Registration_Verification_Links::pending_delay( $pending['email'], $key ) : HMDIA_Registration_OTP::pending_delay( $key );
            if ( false === $remaining ) {
                continue;
            }
            $entries[] = array(
                'id'        => self::row_id( $key ),
                'email'     => $pending['email'],
                'username'  => empty( $pending['auto_username'] ) ? ( $pending['username'] ?? '' ) : '',
                'name'      => trim( ( $pending['first_name'] ?? '' ) . ' ' . ( $pending['last_name'] ?? '' ) ),
                'created'   => $row['created'],
                'method'    => $link ? 'magic_link' : 'email_code',
                'disabled'  => self::disabled_message( $link ),
                'remaining' => $remaining,
                'expires'   => $row['expires'],
            );
        }
        return $entries;
    }

    private static function expired() {
        wp_send_json_error( array(
            'message' => __( 'This registration is no longer pending verification.', 'hmdia-login-registration' ),
            'expired' => true,
        ) );
    }

    /** The browser may select a row, never a recipient, method, link target or token. */
    public static function ajax_resend( $landing_url ) {
        if ( 'POST' !== HMDIA_Registration_Security::request_method() || ! current_user_can( 'manage_options' )
            || ! check_ajax_referer( 'hmdia_registration_user_directory', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to resend registration emails.', 'hmdia-login-registration' ) ), 403 );
        }
        $id = HMDIA_Registration_Security::post_scalar( 'id', 64 );
        if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{64}$/D', $id ) ) {
            self::expired();
        }
        $rows = self::index();
        foreach ( $rows as $address => $row ) {
            $key = $row['key'];
            if ( ! hash_equals( self::row_id( $key ), $id ) ) {
                continue;
            }
            $flow = get_transient( $key );
            if ( ! is_array( $flow ) || ! self::is_current( $flow, $key, $rows ) ) {
                self::expired();
            }
            $link = 'registration_link_pending' === $flow['purpose'];
            $disabled = self::disabled_message( $link );
            if ( $disabled ) {
                wp_send_json_error( array( 'disabled' => true, 'message' => $disabled ) );
            }
            $result = $link
                ? HMDIA_Registration_Verification_Links::resend_pending( $flow['pending_registration']['email'], $key, $landing_url() )
                : HMDIA_Registration_OTP::resend_pending( $key );
            if ( is_wp_error( $result ) ) {
                if ( 'invalid_flow' === $result->get_error_code() ) {
                    self::expired();
                }
                $error = array( 'message' => $result->get_error_message() );
                if ( 'cooldown' === $result->get_error_code() ) {
                    $error['remaining'] = absint( $result->get_error_data() );
                } elseif ( 'sav_delivery_limited' === $result->get_error_code() ) {
                    $error['remaining'] = absint( $result->get_error_data()['retry_after'] ?? 0 );
                }
                wp_send_json_error( $error );
            }
            wp_send_json_success( array(
                'message'     => $link ? __( 'Verification link sent.', 'hmdia-login-registration' ) : __( 'Verification code sent.', 'hmdia-login-registration' ),
                'remaining'   => $link ? $result['resend_after'] : HMDIA_Registration_OTP::pending_delay( $key ),
                'expires'     => self::index()[ $address ]['expires'] ?? $row['expires'],
                'server_time' => time(),
            ) );
        }
        self::expired();
    }
}
