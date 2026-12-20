<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Authentication-policy bridge. No counters, settings or risk rules live here. */
final class HMDIA_Registration_Login_Security {
    const API_VERSION = 2;
    private static $context = array();
    private static $denial = null;
    private static $frontend = false;
    private static $failed = false;
    private static $decision = array();
    private static $reported = false;

    public static function init() {
        add_filter( 'authenticate', array( __CLASS__, 'before_native' ), 1, 3 );
        add_filter( 'wp_authenticate_user', array( __CLASS__, 'guard_password' ), PHP_INT_MAX, 2 );
        add_filter( 'authenticate', array( __CLASS__, 'after_native' ), PHP_INT_MAX, 3 );
        add_action( 'wp_login_failed', array( __CLASS__, 'native_failed' ), 5, 2 );
        add_action( 'wp_login', array( __CLASS__, 'succeeded' ), 99, 2 );
        add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'application_check' ), 99, 4 );
        add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'require_xmlrpc_enrollment' ), 110, 2 );
        add_action( 'application_password_failed_authentication', array( __CLASS__, 'application_failed' ), 5 );
    }

    public static function available() {
        return ! hmdia_registration_emergency_recovery_mode() && (bool) has_filter( 'hmdia_login_security_check' );
    }

    public static function is_policy_denial() {
        return is_wp_error( self::$denial );
    }

    /** Public configuration only. Secret keys never leave Registration. */
    public static function captcha_configuration( $provider = null ) {
        $provider = null === $provider ? sanitize_key( (string) HMDIA_Registration_Settings::get( 'captcha_provider' ) ) : $provider;
        $prefix = 'recaptcha_v3' === $provider ? 'recaptcha' : ( 'turnstile' === $provider ? 'turnstile' : '' );
        $site_key = $prefix ? trim( (string) HMDIA_Registration_Settings::get( $prefix . '_site_key' ) ) : '';
        $ready = $prefix && '' !== $site_key && '' !== trim( (string) HMDIA_Registration_Settings::get( $prefix . '_secret_key' ) );
        return array( 'type' => $prefix ? $provider : 'none', 'site_key' => $site_key, 'ready' => (bool) $ready );
    }

    public static function challenge_configuration() {
        // Older Security versions request Turnstile. Provider-aware add-ons opt in.
        return self::captcha_configuration( apply_filters( 'hmdia_login_security_captcha_provider', 'turnstile' ) );
    }

    public static function context( $identity, $method = 'password', $scope = 'wp_login', $interactive = true ) {
        return array(
            'identity' => is_scalar( $identity ) ? substr( trim( (string) $identity ), 0, 254 ) : '',
            'method' => sanitize_key( $method ), 'scope' => sanitize_key( $scope ),
            'interactive' => (bool) $interactive, 'turnstile_verified' => false,
            'captcha_verified' => false, 'captcha_provider' => '',
        );
    }

    /** Context is server-created. Never merge request fields into policy decisions. */
    public static function check( $context, $frontend = false ) {
        if ( empty( $context['attempt_id'] ) ) { $context['attempt_id'] = wp_generate_uuid4(); }
        self::$context = $context;
        self::$frontend = $frontend;
        self::$denial = null;
        self::$failed = false;
        self::$reported = false;
        if ( ! self::available() ) { return true; }
        do_action( 'hmdia_before_login_attempt', $context );
        $decision = apply_filters( 'hmdia_login_security_check', array( 'action' => 'allow' ), $context );
        // A verified Google identity replaces only the Turnstile challenge.
        // Never mark an omitted CAPTCHA as passed or override a block/throttle.
        if ( is_array( $decision ) && 'challenge' === ( $decision['action'] ?? '' )
            && 'google' === ( $context['method'] ?? '' ) && true === ( $context['google_identity_verified'] ?? false )
            && 'turnstile' === self::challenge_configuration()['type'] ) {
            $decision = array( 'action' => 'allow' );
        }
        if ( is_array( $decision ) && isset( $decision['action'] ) && 'challenge' === $decision['action'] ) {
            $captcha = self::challenge_configuration();
            $context['captcha_provider'] = $captcha['type'];
            $verified = new WP_Error( 'captcha_unavailable' );
            if ( $captcha['ready'] ) {
                $verified = 'turnstile' === $captcha['type']
                    ? apply_filters( 'hmdia_login_security_verify_turnstile', $verified, $context )
                    : apply_filters( 'hmdia_login_security_verify_captcha', $verified, $context );
            }
            if ( true === $verified ) {
                $context['captcha_verified'] = true;
                $context['turnstile_verified'] = 'turnstile' === $captcha['type'];
                self::$context = $context;
                $decision = apply_filters( 'hmdia_login_security_check', array( 'action' => 'allow' ), $context );
            }
        }
        if ( ! is_array( $decision ) || ! isset( $decision['action'] ) || ! in_array( $decision['action'], array( 'allow', 'challenge', 'throttle', 'block' ), true ) ) {
            $decision = array( 'action' => 'throttle', 'reason' => 'policy_unavailable', 'retry_after' => 5 );
        }
        if ( 'allow' === $decision['action'] ) { return true; }
        $retry = isset( $decision['retry_after'] ) ? min( DAY_IN_SECONDS, max( 0, absint( $decision['retry_after'] ) ) ) : 0;
        $message = 'challenge' === $decision['action']
            ? __( 'Please complete the security verification and try signing in again.', 'hmdia-login-registration' )
            : __( 'Sign-in is temporarily restricted. Please wait and try again.', 'hmdia-login-registration' );
        if ( isset( $decision['reason'] ) && 'interactive_required' === $decision['reason'] ) {
            $message = __( 'Please use the website sign-in form to complete security verification.', 'hmdia-login-registration' );
        }
        $data = array( 'action' => $decision['action'], 'retry_after' => $retry );
        if ( 'challenge' === $decision['action'] ) {
            $captcha = self::challenge_configuration();
            $data['challenge'] = array( 'type' => $captcha['type'], 'site_key' => $captcha['site_key'], 'action' => 'sav_' . $context['scope'] );
            if ( 'recaptcha_v3' === $captcha['type'] ) {
                $message = __( 'Please try signing in again to run the additional security check.', 'hmdia-login-registration' );
            }
            // Only a missing response to the first new-browser prompt can resume a password sign-in.
            if ( $frontend && 'new_browser' === ( $decision['reason'] ?? '' )
                && 'password' === $context['method'] && ! empty( $context['interactive'] )
                && in_array( $context['scope'], array( 'login', 'popup_login', 'woo_myaccount_login' ), true )
                && is_wp_error( $verified ) ) {
                $data['challenge']['continue_login'] = 'captcha_required' === $verified->get_error_code();
                if ( ! $data['challenge']['continue_login'] ) {
                    // A failed check ends this attempt. Wait for a fresh sign-in to prompt again.
                    $message = 'captcha_expired' === $verified->get_error_code()
                        ? __( 'Security verification expired. Please try again.', 'hmdia-login-registration' )
                        : __( 'Security verification failed. Please try again.', 'hmdia-login-registration' );
                }
            }
        }
        self::$denial = new WP_Error( 'hmdia_login_' . $decision['action'], $message, $data );
        self::$decision = $decision;
        return self::$denial;
    }

    /** Evaluate automatic sign-in after registration proof, retaining its CAPTCHA scope. */
    public static function check_registration( $identity, $scope ) {
        $result = self::check( self::context( $identity, 'password', $scope ), true );
        self::report_denial();
        return $result;
    }

    private static function report_denial() {
        if ( is_wp_error( self::$denial ) && ! self::$reported ) {
            self::$reported = true;
            do_action( 'hmdia_login_security_denied', self::$context, self::$decision );
        }
    }

    public static function send_error( WP_Error $error ) {
        self::report_denial();
        $data = (array) $error->get_error_data();
        $data['message'] = $error->get_error_message();
        $data['code'] = $error->get_error_code();
        if ( ! empty( $data['retry_after'] ) && ! headers_sent() ) {
            header( 'Retry-After: ' . absint( $data['retry_after'] ) );
        }
        wp_send_json_error( $data, isset( $data['action'] ) && 'challenge' === $data['action'] ? 403 : 429 );
    }

    public static function before_native( $user, $username, $password ) {
        if ( self::$frontend || ! self::available() || ! is_string( $username ) || ! is_string( $password ) || '' === $username || '' === $password ) { return $user; }
        $interactive = ! ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) );
        $scope = isset( $_POST['woocommerce-login-nonce'] ) ? 'woo_native_myaccount_login' : 'wp_login'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Form selection only; never authorizes a request.
        $result = self::check( self::context( $username, 'password', $scope, $interactive ) );
        return is_wp_error( $result ) ? $result : $user;
    }

    public static function guard_password( $user, $password = '' ) {
        return is_wp_error( self::$denial ) ? self::$denial : $user;
    }

    public static function after_native( $user, $username, $password ) {
        self::report_denial();
        return self::guard_password( $user );
    }

    public static function failed( $identity, $error, $direct = false ) {
        if ( ! self::available() || self::$failed || is_wp_error( self::$denial ) ) { return; }
        self::$failed = true;
        $context = self::$context ?: self::context( $identity );
        $context['identity'] = (string) $identity;
        $context['direct'] = (bool) $direct;
        do_action( 'hmdia_login_failed', $context, $error );
    }

    public static function native_failed( $username, $error = null ) {
        self::failed( $username, $error );
    }

    public static function succeeded( $username, $user ) {
        if ( $user instanceof WP_User ) {
            do_action( 'hmdia_login_success', $user, self::$context ?: self::context( $username ) );
        }
        self::$context = array();
        self::$denial = null;
        self::$frontend = false;
    }

    /** Application passwords remain usable during account challenges; source blocks still apply. */
    public static function application_check( $errors, $user, $item, $password ) {
        if ( ! self::available() || ! ( $user instanceof WP_User ) || ! ( $errors instanceof WP_Error ) ) { return; }
        $context = self::context( $user->user_login, 'application-password', 'api', false );
        if ( ! empty( self::$context['attempt_id'] ) ) { $context['attempt_id'] = self::$context['attempt_id']; }
        $result = self::check( $context );
        if ( is_wp_error( $result ) ) {
            self::report_denial();
            $errors->add( $result->get_error_code(), $result->get_error_message(), $result->get_error_data() );
        }
    }

    public static function require_xmlrpc_enrollment( WP_Error $errors, WP_User $user ) {
        if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST || $errors->has_errors() ) { return; }

        $provider = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        if ( is_callable( array( $provider, 'user_must_enroll' ) ) && $provider::user_must_enroll( $user ) ) {
            $errors->add( 'sav_2fa_enrollment_required', __( 'Two-factor authentication setup is required before this account can use the API.', 'hmdia-login-registration' ), array( 'status' => 403 ) );
        }
    }

    public static function application_failed( $error ) {
        if ( ! empty( $_SERVER['PHP_AUTH_USER'] ) && is_string( $_SERVER['PHP_AUTH_USER'] ) ) {
            $identity = sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) );
            // Keep the source-IP failure event even when the cleaned label is empty.
            self::failed( $identity, $error );
        }
    }

    public static function form_needs_challenge( $scope ) {
        if ( ! self::available() ) { return false; }
        if ( is_wp_error( self::$denial ) && 'hmdia_login_challenge' === self::$denial->get_error_code() ) { return true; }
        return (bool) apply_filters( 'hmdia_login_security_form_challenge', false, self::context( '', 'password', $scope ) );
    }
}
