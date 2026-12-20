<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HMDIA_Registration_OTP {
    private const EMAIL_REVISION_META = 'hmdia_registration_email_identity_revision';

    public static function bootstrap() {
        add_action( 'profile_update', array( __CLASS__, 'email_identity_changed' ), 10, 2 );
    }

    public static function email_identity_changed( $user_id, WP_User $previous ) {
        $user = get_user_by( 'id', $user_id );
        if ( $user instanceof WP_User && 0 !== strcasecmp( $previous->user_email, $user->user_email ) ) {
            update_user_meta( $user_id, self::EMAIL_REVISION_META, wp_generate_uuid4() );
        }
    }

    private static function email_identity( WP_User $user, $method ) {
        if ( ! is_email( $user->user_email ) ) {
            return '';
        }
        $data = array( $method, $user->ID, strtolower( $user->user_email ), get_user_meta( $user->ID, self::EMAIL_REVISION_META, true ) );
        if ( 'magic_link' === $method ) {
            $data[] = $user->user_pass;
        }
        return hash_hmac( 'sha256', implode( '|', $data ), wp_salt( 'auth' ) );
    }

    private static function current_email_user( $user_id ) {
        wp_cache_delete( $user_id, 'users' );
        wp_cache_delete( $user_id, 'user_meta' );
        return get_user_by( 'id', $user_id );
    }

    private static function email_proof_is_current( $user_id, $method, $reference ) {
        if ( ! is_string( $reference ) || '' === $reference ) {
            return false;
        }
        $user = self::current_email_user( $user_id );
        return $user instanceof WP_User && hash_equals( $reference, self::email_identity( $user, $method ) );
    }

    public static function primary_login_proof_is_current( $user_id, $method, $reference ) {
        if ( 'sms_code' === $method ) {
            return HMDIA_Registration_SMS::primary_proof_is_current( $user_id, $reference );
        }
        if ( ! in_array( $method, array( 'email_code', 'magic_link' ), true ) ) {
            return true;
        }
        return HMDIA_Registration_Settings::get( 'signin_' . $method . '_enabled' ) && self::email_proof_is_current( $user_id, $method, $reference );
    }

    /** Create the flow from the exact recipient snapshot that the transport mails. */
    public static function create_login_link_flow( WP_User $user, $remember, array $extra, $ttl_seconds ) {
        $reference = self::email_identity( $user, 'magic_link' );
        if ( ! self::primary_login_proof_is_current( $user->ID, 'magic_link', $reference ) ) {
            return new WP_Error( 'login_link_unavailable', __( 'This sign-in request is no longer available. Please start again.', 'hmdia-login-registration' ) );
        }
        $extra['login_email_reference'] = $reference;
        unset( $extra['login_request_browser'] );
        $browser = '';
        if ( self::can_bind_login_link_request() ) {
            $browser = wp_generate_password( 64, false, false );
            $extra['login_request_browser'] = self::login_link_browser_fingerprint( $browser );
        }
        $token = self::create_flow( $user->ID, 'login_link', $remember, $extra, $ttl_seconds );
        $flow = self::get_flow( $token );
        if ( ! is_array( $flow ) || $reference !== ( $flow['login_email_reference'] ?? '' ) ) {
            return new WP_Error( 'login_link_save', __( 'The sign-in link could not be saved. Please try again.', 'hmdia-login-registration' ) );
        }
        if ( '' !== $browser && ( $flow['login_request_browser'] ?? '' ) === $extra['login_request_browser'] && ! headers_sent() ) {
            // Unavailable cookies simply leave the existing confirmation path in use.
            setcookie(
                self::login_link_browser_cookie( $flow ),
                $browser,
                self::login_link_browser_cookie_options( $flow['created'] + self::flow_ttl( $ttl_seconds ) )
            );
        }
        return $token;
    }

    /** Bind only a public request whose browser is on the AJAX endpoint's origin. */
    private static function can_bind_login_link_request() {
        if ( 'hmdia_passwordless_begin' !== current_filter() || ! wp_doing_ajax() || wp_doing_cron()
            || 'POST' !== HMDIA_Registration_Security::request_method() || headers_sent() ) {
            return false;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare the browser's exact Fetch Metadata value.
        $fetch_site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
        if ( '' !== $fetch_site ) {
            return 'same-origin' === $fetch_site;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parse and compare the scheme, host, and port before using this request hint.
        $raw_origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ( ! is_string( $raw_origin ) || strlen( $raw_origin ) > 2048 ) {
            return false;
        }
        $origin = wp_parse_url( wp_unslash( $raw_origin ) );
        $endpoint = wp_parse_url( admin_url( 'admin-ajax.php' ) );
        $scheme = $endpoint['scheme'] ?? '';
        if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || $scheme !== ( $origin['scheme'] ?? '' )
            || empty( $origin['host'] ) || empty( $endpoint['host'] ) || isset( $origin['user'] ) || isset( $origin['pass'] )
            || isset( $origin['path'] ) || isset( $origin['query'] ) || isset( $origin['fragment'] ) ) {
            return false;
        }
        $default_port = 'https' === $scheme ? 443 : 80;
        return 0 === strcasecmp( $origin['host'], $endpoint['host'] )
            && ( $origin['port'] ?? $default_port ) === ( $endpoint['port'] ?? $default_port );
    }

    private static function login_link_browser_fingerprint( $browser ) {
        return hash_hmac( 'sha256', 'hmdia_login_link_browser|' . $browser, wp_salt( 'nonce' ) );
    }

    private static function login_link_browser_cookie( array $flow ) {
        $fingerprint = $flow['login_request_browser'] ?? '';
        if ( 'login_link' !== ( $flow['purpose'] ?? '' ) || ! is_string( $fingerprint ) || ! preg_match( '/^[0-9a-f]{64}$/D', $fingerprint ) ) {
            return '';
        }
        // One random name per link lets concurrent requests complete independently.
        $prefix = is_ssl() ? '__Host-' : '';
        return $prefix . 'hmdia_registration_link_browser_' . substr( $fingerprint, 0, 32 );
    }

    private static function login_link_browser_cookie_options( $expires ) {
        return array(
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        );
    }

    public static function login_link_matches_request_browser( array $flow ) {
        $name = self::login_link_browser_cookie( $flow );
        $browser = '' !== $name ? HMDIA_Registration_Security::cookie_token( $name, 64, 64 ) : '';
        return '' !== $browser && hash_equals( $flow['login_request_browser'], self::login_link_browser_fingerprint( $browser ) );
    }

    public static function clear_login_link_request_browser( array $flow ) {
        if ( ! headers_sent() && self::login_link_matches_request_browser( $flow ) ) {
            setcookie( self::login_link_browser_cookie( $flow ), '', self::login_link_browser_cookie_options( time() - HOUR_IN_SECONDS ) );
        }
    }

    public static function login_link_is_current( array $flow ) {
        return 'login_link' === ( $flow['purpose'] ?? '' )
            && self::primary_login_proof_is_current( $flow['user_id'], 'magic_link', $flow['login_email_reference'] ?? '' );
    }

    public static function create_registration_link_flow( WP_User $user, array $extra, $ttl_seconds ) {
        $extra['login_email_reference'] = self::email_identity( $user, 'registration_link' );
        $token = self::create_flow( $user->ID, 'registration_link', true, $extra, $ttl_seconds );
        $flow = self::get_flow( $token );
        if ( ! is_array( $flow ) || ! self::registration_link_is_current( $flow ) ) {
            self::delete_flow( $token );
            return new WP_Error( 'registration_link_unavailable', __( 'The registration verification link could not be saved. Please request a new link.', 'hmdia-login-registration' ) );
        }
        return $token;
    }

    public static function registration_link_is_current( array $flow ) {
        $purpose = $flow['purpose'] ?? '';
        if ( 'registration_link_pending' === $purpose ) {
            return is_array( $flow['pending_registration'] ?? null ) && is_email( $flow['pending_registration']['email'] ?? '' );
        }
        $user_id = absint( $flow['user_id'] ?? 0 );
        return 'registration_link' === $purpose && $user_id
            && self::email_proof_is_current( $user_id, 'registration_link', $flow['login_email_reference'] ?? '' )
            && '0' === (string) get_user_meta( $user_id, 'hmdia_registration_email_verified', true );
    }

    public static function registration_email_proof_is_current( array $flow ) {
        return 'registration' === ( $flow['purpose'] ?? '' )
            && self::email_proof_is_current( $flow['user_id'], 'email_code', $flow['login_email_reference'] ?? '' );
    }

    public static function create_flow( $user_id, $purpose, $remember = false, $extra = array(), $ttl_seconds = 0 ) {
        $token = wp_generate_password( 48, false, false );
        $key   = self::flow_key( $token );
        $ttl   = self::flow_ttl( $ttl_seconds );
        $data  = array(
            'user_id'  => absint( $user_id ),
            'purpose'  => sanitize_key( $purpose ),
            'remember' => (bool) $remember,
            'created'  => time(),
        );
        if ( is_array( $extra ) && ! empty( $extra['return_url'] ) ) {
            $data['return_url'] = esc_url_raw( $extra['return_url'] );
        }
        if ( is_array( $extra ) && ! empty( $extra['login_page_url'] ) ) {
            // Magic Link sign-in can continue into HMDIA 2FA. Preserve the page
            // that rendered the login form so the 2FA challenge returns to that
            // page instead of falling back to the site homepage.
            $data['login_page_url'] = esc_url_raw( $extra['login_page_url'] );
        }
        if ( is_array( $extra ) && ! empty( $extra['pending_registration'] ) && is_array( $extra['pending_registration'] ) ) {
            // Internal-only data. Passwords are stored as WordPress password hashes,
            // never as plaintext, while the email address is awaiting verification.
            $data['pending_registration'] = $extra['pending_registration'];
        }
        if ( in_array( $data['purpose'], array( 'registration_link_pending', 'registration_link' ), true ) && ! empty( $extra['registration_resend_id'] ) ) {
            // Keep only one-way references. A resend handle must never redeem an emailed link.
            $data['registration_resend_id'] = $extra['registration_resend_id'];
            $data['registration_link_key']  = $key;
        }
        if ( is_array( $extra ) && ! empty( $extra['sav_context'] ) ) {
            $data['sav_context'] = sanitize_key( $extra['sav_context'] );
        }
        foreach ( array( 'public_channel', 'public_destination', 'popup_origin' ) as $extra_key ) {
            if ( isset( $extra[ $extra_key ] ) && is_scalar( $extra[ $extra_key ] ) ) { $data[ $extra_key ] = (string) $extra[ $extra_key ]; }
        }
        if ( in_array( $data['purpose'], array( 'login', 'registration' ), true ) ) {
            $user = self::current_email_user( $data['user_id'] );
            if ( $user instanceof WP_User && ( empty( $data['public_destination'] ) || 0 === strcasecmp( $data['public_destination'], $user->user_email ) ) ) {
                $data['login_email_reference'] = self::email_identity( $user, 'email_code' );
            }
        } elseif ( in_array( $data['purpose'], array( 'login_link', 'registration_link' ), true ) && isset( $extra['login_email_reference'] ) && is_string( $extra['login_email_reference'] ) ) {
            $data['login_email_reference'] = $extra['login_email_reference'];
        }
        $browser_fingerprint = $extra['login_request_browser'] ?? '';
        if ( 'login_link' === $data['purpose'] && is_string( $browser_fingerprint ) && preg_match( '/^[0-9a-f]{64}$/D', $browser_fingerprint ) ) {
            $data['login_request_browser'] = $browser_fingerprint;
        }
        HMDIA_Registration_Compatibility::set_transient( $key, $data, $ttl );
        return $token;
    }

    private static function flow_ttl( $ttl_seconds ) {
        return $ttl_seconds > 0 ? min( DAY_IN_SECONDS, max( MINUTE_IN_SECONDS, absint( $ttl_seconds ) ) ) : self::verification_flow_ttl();
    }

    public static function get_flow( $token ) {
        if ( ! is_string( $token ) || strlen( $token ) < 20 || strlen( $token ) > 128 ) {
            return false;
        }
        return HMDIA_Registration_Compatibility::get_transient( self::flow_key( $token ) );
    }

    public static function consume_link_flow( $token, $purposes, $validate = null ) {
        if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]{20,128}$/D', $token ) ) {
            return new WP_Error( 'hmdia_registration_invalid_link', __( 'This verification link is invalid or has expired.', 'hmdia-login-registration' ) );
        }
        return HMDIA_Registration_Compatibility::consume_transient(
            self::flow_key( $token ),
            static function ( $flow ) use ( $purposes, $validate ) {
                return is_array( $flow ) && isset( $flow['purpose'] ) && in_array( $flow['purpose'], $purposes, true )
                    && ( null === $validate || true === call_user_func( $validate, $flow ) );
            }
        );
    }

    public static function delete_flow( $token ) {
        HMDIA_Registration_Compatibility::delete_transient( self::flow_key( $token ) );
    }

    /**
     * Keep a short-lived record of a successful verification response. This lets
     * the frontend recover when the account/login operation succeeds but an
     * intermediary truncates the AJAX response before valid JSON reaches the browser.
     */
    public static function mark_completion( $token, $response, $email_login = false ) {
        if ( ! is_string( $token ) || strlen( $token ) < 20 || ! is_array( $response ) ) {
            return;
        }
        HMDIA_Registration_Compatibility::set_transient( self::completion_key( $token, $email_login ), $response, 10 * MINUTE_IN_SECONDS );
    }

    public static function get_completion( $token, $email_login = false ) {
        if ( ! is_string( $token ) || strlen( $token ) < 20 || strlen( $token ) > 128 ) {
            return false;
        }
        $response = HMDIA_Registration_Compatibility::get_transient( self::completion_key( $token, $email_login ) );
        return is_array( $response ) ? $response : false;
    }

    private static function is_sms_flow( array $flow ) {
        return in_array( $flow['purpose'], array( 'login_sms', 'registration_pending_sms' ), true )
            || ( 'decoy_login' === $flow['purpose'] && 'sms' === ( $flow['public_channel'] ?? '' ) );
    }

    private static function expiry_minutes( $sms ) {
        return min( $sms ? 10 : 30, max( 2, absint( HMDIA_Registration_Settings::get( 'otp_expiry' ) ) ) );
    }

    private static function sms_delivery_identity( array $flow ) {
        $pending = 'registration_pending_sms' === $flow['purpose'];
        $raw = $pending ? ( $flow['pending_registration']['phone'] ?? '' ) : ( $flow['public_destination'] ?? '' );
        $phone = is_scalar( $raw ) ? HMDIA_Registration_SMS::normalize_phone( $raw ) : '';
        if ( '' === $phone ) {
            return false;
        }
        $reference = 'login_sms' === $flow['purpose']
            ? HMDIA_Registration_SMS::primary_identity( $flow['user_id'], $phone )
            : hash_hmac( 'sha256', $flow['purpose'] . '|' . $phone, wp_salt( 'auth' ) );
        return '' !== $reference ? array( 'phone' => $phone, 'reference' => $reference ) : false;
    }

    private static function code_hash( $key, $code, $sms ) {
        return hash_hmac( 'sha256', $sms ? $key . '|' . $code : $code, wp_salt( 'auth' ) );
    }

    public static function send_code( $token, $force = false ) {
        if ( ! is_string( $token ) || strlen( $token ) < 20 || strlen( $token ) > 128 ) {
            return new WP_Error( 'invalid_flow', __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ) );
        }
        return self::send_for_flow( self::flow_key( $token ), self::otp_key( $token ), $force, false );
    }

    /** Both keys use the same one-way digest. Never retain a visitor's bearer token for admin use. */
    private static function pending_otp_key( $flow_key ) {
        return preg_match( '/^hmdia_registration_flow_([a-f0-9]{40})$/D', $flow_key, $parts ) ? 'hmdia_registration_otp_' . $parts[1] : '';
    }

    public static function pending_delay( $flow_key ) {
        $key = self::pending_otp_key( $flow_key );
        return $key ? self::remaining( HMDIA_Registration_Compatibility::get_transient( $key ) ) : false;
    }

    public static function resend_pending( $flow_key ) {
        $key = self::pending_otp_key( $flow_key );
        if ( ! $key ) {
            return new WP_Error( 'invalid_flow', __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ) );
        }
        return self::send_for_flow( $flow_key, $key, false, true );
    }

    private static function remaining( $current ) {
        if ( ! is_array( $current ) || empty( $current['sent'] ) ) {
            return 0;
        }
        $cooldown = max( 1, absint( HMDIA_Registration_Settings::get( 'otp_resend_seconds' ) ) );
        return max( 0, absint( $current['sent'] ) + $cooldown - time() );
    }

    private static function send_for_flow( $flow_key, $otp_key, $force, $pending_only ) {
        return HMDIA_Registration_Security::with_lock( 'otp_verify|' . $otp_key, static function () use ( $flow_key, $otp_key, $force, $pending_only ) {
            $flow = HMDIA_Registration_Compatibility::get_transient( $flow_key );
            if ( ! is_array( $flow ) || ( $pending_only && ( 'registration_pending' !== ( $flow['purpose'] ?? '' )
                || ! HMDIA_Registration_Pending::is_current( $flow, $flow_key ) ) ) ) {
                return new WP_Error( 'invalid_flow', __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ) );
            }
            $current = HMDIA_Registration_Compatibility::get_transient( $otp_key );
            $remaining = self::remaining( $current );
            if ( ! $force && $remaining ) {
                return new WP_Error( 'cooldown', sprintf( /* translators: %d: seconds until another verification email can be sent. */ __( 'Please wait %d seconds before requesting another verification code.', 'hmdia-login-registration' ), $remaining ), $remaining );
            }
            $pending = ! empty( $flow['pending_registration'] ) && is_array( $flow['pending_registration'] ) ? $flow['pending_registration'] : array();
            $user = empty( $pending ) ? get_user_by( 'id', $flow['user_id'] ) : false;
            // Recheck the grant on every public Email OTP send, including resends on an open challenge.
            if ( 'email' === ( $flow['public_channel'] ?? '' )
                && in_array( $flow['purpose'], array( 'login', 'registration' ), true )
                && ( ! $user || ! HMDIA_Registration_Temporary_Accounts::session_allowed( $user->ID ) ) ) {
                $flow['purpose'] = 'decoy_login';
                $flow['user_id'] = 0;
                unset( $flow['login_email_reference'] );
                $user = false;
            }
            $decoy = 'decoy_login' === $flow['purpose'];
            $recipient = $pending ? sanitize_email( isset( $pending['email'] ) ? $pending['email'] : '' ) : ( $user ? $user->user_email : '' );
            $registration = in_array( $flow['purpose'], array( 'registration', 'registration_pending' ), true );
            $delivery = array( 'channel' => 'email', 'destination' => $recipient, 'type' => $registration ? 'registration_otp' : 'otp' );
            // Add-ons supply their own transports; Core implements email delivery.
            $delivery = apply_filters( 'hmdia_otp_delivery', $delivery, $flow, $user, $pending );
            if ( $pending_only && ( 'email' !== ( $delivery['channel'] ?? '' ) || $recipient !== ( $delivery['destination'] ?? '' )
                || 'registration_otp' !== ( $delivery['type'] ?? '' ) ) ) {
                return new WP_Error( 'invalid_destination', __( 'This verification request is no longer valid. Please start again.', 'hmdia-login-registration' ) );
            }
            if ( $decoy ) { $delivery = array( 'channel' => $flow['public_channel'], 'destination' => $flow['public_destination'], 'type' => 'otp' ); }
            if ( ! $decoy && ! $user && empty( $pending ) ) { return new WP_Error( 'invalid_flow', __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ) ); }
            if ( ! is_array( $delivery ) || empty( $delivery['destination'] ) || empty( $delivery['channel'] ) ) {
                return new WP_Error( 'invalid_destination', __( 'This verification request is no longer valid. Please start again.', 'hmdia-login-registration' ) );
            }
            $email_bound = in_array( $flow['purpose'], array( 'login', 'registration' ), true );
            if ( $email_bound && ( 'email' !== $delivery['channel'] || ! is_string( $delivery['destination'] )
                || ! $user instanceof WP_User || 0 !== strcasecmp( $delivery['destination'], $user->user_email )
                || ! self::email_proof_is_current( $user->ID, 'email_code', $flow['login_email_reference'] ?? '' )
                || ( 'login' === $flow['purpose'] && ! HMDIA_Registration_Settings::get( 'signin_email_code_enabled' ) ) ) ) {
                return new WP_Error( 'invalid_destination', __( 'This verification request is no longer valid. Please start again.', 'hmdia-login-registration' ) );
            }
            $sms = self::is_sms_flow( $flow );
            $identity = $sms ? self::sms_delivery_identity( $flow ) : false;
            if ( $sms ) {
                if ( ! $identity || 'sms' !== $delivery['channel'] || ! is_string( $delivery['destination'] ) || $identity['phone'] !== HMDIA_Registration_SMS::normalize_phone( $delivery['destination'] ) ) {
                    return new WP_Error( 'invalid_destination', __( 'This verification request is no longer valid. Please start again.', 'hmdia-login-registration' ) );
                }
                $delivery['destination'] = $identity['phone'];
            }
            $allowed = HMDIA_Registration_Delivery_Limiter::allow( $delivery['channel'], $delivery['destination'] );
            if ( is_wp_error( $allowed ) ) {
                return $allowed; // Keep an already delivered code valid when a resend is denied.
            }
            $length = min( 8, max( $sms ? 6 : 4, absint( HMDIA_Registration_Settings::get( 'otp_length' ) ) ) );
            $code = (string) random_int( (int) pow( 10, $length - 1 ), (int) pow( 10, $length ) - 1 );
            $expiry = self::expiry_minutes( $sms );
            $issued_at = time();
            if ( $decoy ) {
                $sent = true;
            } elseif ( 'email' === $delivery['channel'] ) {
                $vars = $pending
                    ? HMDIA_Registration_Mailer::pending_vars( $pending, array( 'code' => $code, 'expires_minutes' => $expiry ) )
                    : ( $user ? HMDIA_Registration_Mailer::user_vars( $user, array( 'code' => $code, 'expires_minutes' => $expiry ) ) : array() );
                $sent = $vars && is_email( $delivery['destination'] ) ? HMDIA_Registration_Mailer::send( $delivery['destination'], $delivery['type'], $vars ) : false;
            } else {
                $sent = apply_filters( 'hmdia_send_verification_message', false, $delivery, $code, $expiry );
            }
            if ( is_wp_error( $sent ) ) {
                return $sent;
            }
            if ( ! $sent ) {
                return new WP_Error( 'delivery_failed', __( 'The verification code could not be sent. Please try again later.', 'hmdia-login-registration' ) );
            }
            HMDIA_Registration_Compatibility::set_transient( $flow_key, $flow, self::verification_flow_ttl() );
            $state = array(
                'hash' => self::code_hash( $otp_key, $code, $sms ),
                'attempts' => 0,
                'sent' => $sms ? $issued_at : time(),
            );
            $ttl = $expiry * MINUTE_IN_SECONDS;
            if ( $sms ) {
                $state['sms_reference'] = $identity['reference'];
                $state['expires_at'] = $issued_at + $ttl;
                $ttl = max( 1, $state['expires_at'] - time() );
            } elseif ( $email_bound ) {
                $state['email_reference'] = $flow['login_email_reference'];
            }
            if ( ! HMDIA_Registration_Compatibility::set_transient( $otp_key, $state, $ttl )
                && $state !== HMDIA_Registration_Compatibility::get_transient( $otp_key ) ) {
                return new WP_Error( 'otp_save_failed', __( 'The verification code could not be saved. Please request a new code.', 'hmdia-login-registration' ) );
            }
            if ( 'registration_pending' === $flow['purpose'] && 'email' === $delivery['channel'] && $recipient === $delivery['destination'] ) {
                HMDIA_Registration_Pending::remember( $flow, $flow_key, self::verification_flow_ttl(), $force );
            }
            return true;
        } );
    }

    public static function public_decoy( $token ) {
        $key = self::otp_key( $token );
        HMDIA_Registration_Security::with_lock( 'otp_verify|' . $key, static function () use ( $token, $key ) {
            $flow = self::get_flow( $token );
            if ( ! is_array( $flow ) ) { return; }
            $flow['user_id'] = 0;
            $flow['purpose'] = 'decoy_login';
            unset( $flow['pending_registration'] );
            $sms = self::is_sms_flow( $flow );
            $ttl = self::expiry_minutes( $sms ) * MINUTE_IN_SECONDS;
            $state = array( 'hash' => hash( 'sha256', wp_generate_password( 64, true, true ) ), 'attempts' => 0, 'sent' => time() );
            if ( $sms ) {
                $identity = self::sms_delivery_identity( $flow );
                $state['sms_reference'] = $identity['reference'] ?? '';
                $state['expires_at'] = $state['sent'] + $ttl;
            }
            HMDIA_Registration_Compatibility::set_transient( self::flow_key( $token ), $flow, self::verification_flow_ttl() );
            HMDIA_Registration_Compatibility::set_transient( $key, $state, $ttl );
        } );
    }

    public static function verify( $token, $code ) {
        if ( ! is_string( $token ) || strlen( $token ) < 20 || strlen( $token ) > 128 ) {
            return new WP_Error( 'invalid_flow', __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ) );
        }

        if ( ! class_exists( 'HMDIA_Registration_Security' ) ) {
            return new WP_Error( 'sav_security_unavailable', __( 'Security verification is temporarily unavailable. Please try again.', 'hmdia-login-registration' ) );
        }

        $result = HMDIA_Registration_Security::with_lock(
            'otp_verify|' . self::otp_key( $token ),
            static function () use ( $token, $code ) {
                $flow = self::get_flow( $token );
                if ( ! is_array( $flow ) ) {
                    return new WP_Error( 'invalid_flow', __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ) );
                }
                $otp_key = self::otp_key( $token );
                $data = HMDIA_Registration_Compatibility::get_transient( $otp_key );
                $is_sms_flow = self::is_sms_flow( $flow );
                $identity = $is_sms_flow ? self::sms_delivery_identity( $flow ) : false;
                $sms_ttl = $is_sms_flow && isset( $data['expires_at'] ) ? (int) $data['expires_at'] - time() : 0;
                $sms_invalid = $is_sms_flow && ( ! $identity || $sms_ttl <= 0 || ! is_string( $data['sms_reference'] ?? null )
                    || ! hash_equals( $identity['reference'], $data['sms_reference'] ) );
                $email_bound = in_array( $flow['purpose'], array( 'login', 'registration' ), true );
                $email_invalid = $email_bound && ( ! isset( $data['email_reference'] ) || $data['email_reference'] !== ( $flow['login_email_reference'] ?? '' )
                    || ! self::email_proof_is_current( $flow['user_id'], 'email_code', $data['email_reference'] )
                    || ( 'login' === $flow['purpose'] && ! HMDIA_Registration_Settings::get( 'signin_email_code_enabled' ) ) );
                if ( ! is_array( $data ) || empty( $data['hash'] ) || $sms_invalid || $email_invalid ) {
                    return new WP_Error( 'expired_code', $is_sms_flow ? __( 'The SMS OTP has expired. Request a new one.', 'hmdia-login-registration' ) : __( 'The Email OTP has expired. Request a new one.', 'hmdia-login-registration' ) );
                }

                $max_attempts = min( 10, max( 3, absint( HMDIA_Registration_Settings::get( 'otp_attempts' ) ) ) );
                $attempts     = isset( $data['attempts'] ) ? absint( $data['attempts'] ) : 0;
                if ( $attempts >= $max_attempts ) {
                    HMDIA_Registration_Compatibility::delete_transient( $otp_key );
                    return new WP_Error( 'too_many_attempts', $is_sms_flow ? __( 'Too many incorrect attempts. Request a new SMS OTP.', 'hmdia-login-registration' ) : __( 'Too many incorrect attempts. Request a new Email OTP.', 'hmdia-login-registration' ) );
                }

                if ( $is_sms_flow ) {
                    // A resend or a fresh challenge never resets this destination's budget.
                    $budget = HMDIA_Registration_Request_Limiter::allow( 'primary_sms_verify', $identity['phone'], 12, 15 * MINUTE_IN_SECONDS );
                    if ( is_wp_error( $budget ) ) {
                        return $budget;
                    }
                }
                $candidate = preg_replace( '/\D+/', '', (string) $code );
                $hash      = self::code_hash( $otp_key, $candidate, $is_sms_flow );
                if ( 'decoy_login' === $flow['purpose'] || ! hash_equals( $data['hash'], $hash ) ) {
                    $data['attempts'] = $attempts + 1;
                    if ( $data['attempts'] >= $max_attempts ) {
                        HMDIA_Registration_Compatibility::delete_transient( $otp_key );
                        return new WP_Error( 'too_many_attempts', $is_sms_flow ? __( 'Too many incorrect attempts. Request a new SMS OTP.', 'hmdia-login-registration' ) : __( 'Too many incorrect attempts. Request a new Email OTP.', 'hmdia-login-registration' ) );
                    }
                    $elapsed = isset( $data['sent'] ) ? max( 0, time() - absint( $data['sent'] ) ) : 0;
                    $ttl = $is_sms_flow ? max( 1, $sms_ttl ) : max( 1, self::expiry_minutes( false ) * MINUTE_IN_SECONDS - $elapsed );
                    HMDIA_Registration_Compatibility::set_transient( $otp_key, $data, $ttl );
                    return new WP_Error( 'invalid_code', $is_sms_flow ? __( 'That SMS OTP is not correct.', 'hmdia-login-registration' ) : __( 'That Email OTP is not correct.', 'hmdia-login-registration' ) );
                }

                if ( ! HMDIA_Registration_Compatibility::delete_transient( $otp_key )
                    || false !== HMDIA_Registration_Compatibility::get_transient( $otp_key ) ) {
                    return new WP_Error( 'otp_consume_failed', __( 'The verification could not be completed. Please try again.', 'hmdia-login-registration' ) );
                }
                if ( 'login_sms' === $flow['purpose'] ) {
                    $flow['primary_sms_reference'] = $identity['reference'];
                }
                return $flow;
            }
        );

        return $result;
    }

    public static function mask_email( $email ) {
        if ( ! is_email( $email ) ) {
            return '';
        }
        list( $local, $domain ) = explode( '@', $email, 2 );
        $visible = substr( $local, 0, min( 2, strlen( $local ) ) );
        return $visible . str_repeat( '•', max( 2, strlen( $local ) - strlen( $visible ) ) ) . '@' . $domain;
    }


    private static function verification_flow_ttl() {
        // Keep OTP verification sessions alive long enough for users to request
        // replacement codes without weakening the shorter lifetime of each OTP.
        // Successful resends refresh this session window.
        return 2 * HOUR_IN_SECONDS;
    }

    private static function flow_key( $token ) {
        return 'hmdia_registration_flow_' . substr( hash( 'sha256', $token ), 0, 40 );
    }

    private static function otp_key( $token ) {
        return 'hmdia_registration_otp_' . substr( hash( 'sha256', $token ), 0, 40 );
    }

    private static function completion_key( $token, $email_login ) {
        $prefix = $email_login ? 'hmdia_registration_email_login_done_' : 'hmdia_registration_otp_done_';
        return $prefix . substr( hash( 'sha256', $token ), 0, 40 );
    }
}
