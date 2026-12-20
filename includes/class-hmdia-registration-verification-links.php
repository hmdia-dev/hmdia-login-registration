<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Registration email delivery. Only the separate, short-lived emailed token proves ownership. */
final class HMDIA_Registration_Verification_Links {
    private const SESSION_TTL = 2 * HOUR_IN_SECONDS;

    private static function index( $kind, $value ) {
        return 'hmdia_registration_link_' . $kind . '_' . hash_hmac( 'sha256', strtolower( trim( $value ) ), wp_salt( 'auth' ) );
    }

    private static function session_key( $handle ) {
        return 'hmdia_registration_link_wait_' . hash( 'sha256', $handle );
    }

    private static function invalid() {
        return new WP_Error( 'invalid_flow', __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ) );
    }

    private static function remaining( $email ) {
        return max( 0, (int) get_transient( self::index( 'delay', $email ) ) - time() );
    }

    private static function pending_available( $pending ) {
        return ! empty( $pending['email'] ) && ! email_exists( $pending['email'] )
            && ( ! empty( $pending['auto_username'] ) || ! username_exists( $pending['username'] ) )
            && ( ! empty( $pending['woo_native'] ) || HMDIA_Registration_Settings::get( 'registration_verification_link' ) );
    }

    private static function screen( $handle, $email, $sent ) {
        return array(
            'link_verification' => true,
            'resend_token'      => $handle,
            'resend_group'      => substr( hash( 'sha256', 'countdown|' . $handle ), 0, 24 ),
            'resend_after'      => self::remaining( $email ),
            'email'             => HMDIA_Registration_OTP::mask_email( $email ),
            'message'           => $sent ? __( 'We sent a secure, single-use Magic Link.', 'hmdia-login-registration' ) : __( 'Your account still needs email verification.', 'hmdia-login-registration' ),
            'link_title'        => __( 'Verify your email', 'hmdia-login-registration' ),
            'link_prefix'       => $sent ? __( 'We sent a Magic Link to', 'hmdia-login-registration' ) : __( 'Check your inbox for the verification link sent to', 'hmdia-login-registration' ),
            'link_copy'         => $sent ? __( 'Open that email and use the Magic Link to verify your email and activate your account.', 'hmdia-login-registration' ) : __( 'Use the latest link to finish registration, or request a new one below.', 'hmdia-login-registration' ),
        );
    }

    /** Only use this after the normal login checks and when no WordPress user matched. */
    public static function resume( $login, $mode, $password ) {
        $fields = 'username_email' === $mode ? array( 'username', 'email' ) : array( $mode );
        foreach ( $fields as $field ) {
            if ( ! in_array( $field, array( 'username', 'email', 'phone' ), true ) ) {
                continue;
            }
            $handle = get_transient( self::index( $field, $login ) );
            if ( ! $handle ) {
                continue;
            }
            $flow = get_transient( self::session_key( $handle ) );
            $pending = $flow['pending_registration'] ?? array();
            if ( empty( $pending['password_hash'] ) || empty( $pending[ $field ] )
                || 0 !== strcasecmp( $pending[ $field ], $login )
                || ! wp_check_password( $password, $pending['password_hash'] )
                || ! self::pending_available( $pending )
                || get_transient( self::index( 'email', $pending['email'] ) ) !== $handle ) {
                continue;
            }
            return self::screen( $handle, $pending['email'], false );
        }
        return false;
    }

    public static function start( $base, array $extra, $user = null, $reserved = false ) {
        $email = $user ? $user->user_email : ( $extra['pending_registration']['email'] ?? '' );
        if ( ! is_email( $email ) ) {
            return self::invalid();
        }
        return HMDIA_Registration_Security::with_lock( self::index( 'send', $email ), static function () use ( $base, $extra, $user, $email, $reserved ) {
            $handle = get_transient( self::index( 'email', $email ) );
            $flow = $handle ? get_transient( self::session_key( $handle ) ) : false;
            // A legacy user has already been created. Preserve their first automatic
            // delivery and resume the same screen on a repeated password login.
            if ( $user && $flow && (int) $flow['user_id'] === (int) $user->ID && HMDIA_Registration_OTP::registration_link_is_current( $flow ) ) {
                if ( ! $reserved && ( self::remaining( $email ) || HMDIA_Registration_Compatibility::get_transient( $flow['registration_link_key'] ) ) ) {
                    return self::screen( $handle, $email, false );
                }
                return self::deliver( $handle, $base, $email, $flow, $user, $reserved );
            }
            // A fresh signup must never receive the previous signup's handle.
            $result = self::deliver( wp_generate_password( 48, false, false ), $base, $email, $extra, $user, $reserved );
            if ( $flow && ! is_wp_error( $result ) ) {
                delete_transient( self::session_key( $handle ) );
            }
            return $result;
        } );
    }

    /** Resolve only the current signup's waiting screen, never the emailed token. */
    private static function pending_handle( $email, $key ) {
        $handle = get_transient( self::index( 'email', $email ) );
        return is_string( $handle ) && hash_equals( self::session_key( $handle ), $key ) ? $handle : false;
    }

    public static function pending_delay( $email, $key ) {
        return self::pending_handle( $email, $key ) ? self::remaining( $email ) : false;
    }

    public static function resend_pending( $email, $key, $base ) {
        $handle = self::pending_handle( $email, $key );
        return $handle ? self::resend( $handle, $base ) : self::invalid();
    }

    public static function resend( $handle, $base ) {
        if ( ! $handle ) {
            return self::invalid();
        }
        $key = self::session_key( $handle );
        return HMDIA_Registration_Security::with_lock( $key, static function () use ( $key, $handle, $base ) {
            $flow = get_transient( $key );
            if ( ! is_array( $flow ) || ! HMDIA_Registration_OTP::registration_link_is_current( $flow ) ) {
                return self::invalid();
            }
            $user = $flow['user_id'] ? get_user_by( 'id', $flow['user_id'] ) : null;
            if ( $user ) {
                if ( ! HMDIA_Registration_Settings::get( 'registration_verification_link' )
                    || is_wp_error( HMDIA_Registration_Registration_Access::authentication_error( $user ) ) ) {
                    return self::invalid();
                }
                $email = $user->user_email;
            } else {
                $pending = $flow['pending_registration'] ?? array();
                if ( ! self::pending_available( $pending ) ) {
                    return self::invalid();
                }
                $email = $pending['email'];
            }
            return HMDIA_Registration_Security::with_lock( self::index( 'send', $email ), static function () use ( $handle, $base, $email, $flow, $user ) {
                if ( get_transient( self::index( 'email', $email ) ) !== $handle ) {
                    return self::invalid();
                }
                return self::deliver( $handle, $base, $email, $flow, $user, false );
            } );
        } );
    }

    /** Called under the destination lock, including the original send. */
    private static function deliver( $handle, $base, $email, array $extra, $user, $reserved ) {
        $remaining = self::remaining( $email );
        if ( $remaining ) {
            return new WP_Error( 'cooldown', sprintf(
                /* translators: %d: seconds until another verification email can be sent. */
                __( 'Please wait %d seconds before requesting another verification link.', 'hmdia-login-registration' ),
                $remaining
            ), $remaining );
        }
        if ( ! $reserved ) {
            $allowed = HMDIA_Registration_Delivery_Limiter::allow( 'email', $email );
            if ( is_wp_error( $allowed ) ) {
                return $allowed;
            }
        }

        $expiry = min( 30, max( 2, absint( HMDIA_Registration_Settings::get( 'otp_expiry' ) ) ) );
        $extra['registration_resend_id'] = self::session_key( $handle );
        $token = $user
            ? HMDIA_Registration_OTP::create_registration_link_flow( $user, $extra, $expiry * MINUTE_IN_SECONDS )
            : HMDIA_Registration_OTP::create_flow( 0, 'registration_link_pending', true, $extra, $expiry * MINUTE_IN_SECONDS );
        if ( is_wp_error( $token ) ) {
            return $token;
        }
        $flow = HMDIA_Registration_OTP::get_flow( $token );
        if ( ! is_array( $flow ) || ! HMDIA_Registration_OTP::registration_link_is_current( $flow ) ) {
            HMDIA_Registration_OTP::delete_flow( $token );
            return self::invalid();
        }
        $vars = array(
            'verification_link' => add_query_arg( array( 'hmdia_registration_verify' => '1', 'hmdia_registration_token' => $token ), $base ),
            'expires_minutes'   => $expiry,
        );
        $vars = $user ? HMDIA_Registration_Mailer::user_vars( $user, $vars ) : HMDIA_Registration_Mailer::pending_vars( $flow['pending_registration'], $vars );
        if ( ! HMDIA_Registration_Mailer::send( $email, 'registration_link', $vars ) ) {
            HMDIA_Registration_OTP::delete_flow( $token );
            return new WP_Error( 'mail_failed', __( 'The registration verification-link email could not be sent. Please check the site email configuration.', 'hmdia-login-registration' ) );
        }

        // Retire the previous email only after the new one was accepted by the mailer.
        if ( ! empty( $extra['registration_link_key'] ) ) {
            HMDIA_Registration_Compatibility::delete_transient( $extra['registration_link_key'] );
        }
        $delay = max( 1, absint( HMDIA_Registration_Settings::get( 'otp_resend_seconds' ) ) );
        set_transient( self::index( 'delay', $email ), time() + $delay, $delay );
        set_transient( $flow['registration_resend_id'], $flow, self::SESSION_TTL );
        set_transient( self::index( 'email', $email ), $handle, self::SESSION_TTL );
        if ( ! empty( $flow['pending_registration']['password_hash'] ) ) {
            foreach ( array( 'username', 'phone' ) as $field ) {
                $value = $flow['pending_registration'][ $field ] ?? '';
                if ( '' !== $value ) {
                    set_transient( self::index( $field, $value ), $handle, self::SESSION_TTL );
                }
            }
        }
        if ( 'registration_link_pending' === $flow['purpose'] ) {
            HMDIA_Registration_Pending::remember( $flow, $flow['registration_resend_id'], self::SESSION_TTL, empty( $extra['registration_link_key'] ) );
        }
        return self::screen( $handle, $email, true );
    }

    /** Old links issued before the resend feature have no associated waiting screen. */
    public static function finish( array $flow ) {
        if ( ! empty( $flow['registration_resend_id'] ) ) {
            delete_transient( $flow['registration_resend_id'] );
        }
    }
}
