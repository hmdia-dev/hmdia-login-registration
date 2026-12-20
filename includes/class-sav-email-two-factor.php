<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Core second-factor provider used when the optional Pro provider is absent. */
final class HMDIA_Registration_Email_Two_Factor {
    use HMDIA_Registration_Authenticator_App;

    const PRIMARY_LOGIN_PROOF_API_VERSION = 1;
    const API_VERSION = 1;
    const META_USER_2FA_ENABLED = 'sav_2fa_enabled';
    const META_USER_EMAIL_ENABLED = 'sav_2fa_email_enabled';
    const META_RECOVERY_CODES = 'sav_2fa_recovery_codes';
    const META_GRACE_STARTED = 'sav_2fa_grace_started_at';
    const META_TOTP_SECRET = 'sav_totp_secret';
    const META_TOTP_LAST_COUNTER = 'sav_totp_last_counter';
    const META_USER_TOTP_ENABLED = 'sav_2fa_totp_enabled';
    const META_PASSKEYS = 'sav_passkeys';
    const META_USER_PASSKEY_ENABLED = 'sav_2fa_passkey_enabled';
    const META_SMS_PHONE = 'sav_2fa_sms_phone';
    const META_USER_SMS_ENABLED = 'sav_2fa_sms_enabled';
    const FLOW_TTL = 600;
    private const CHALLENGE_METHODS = array( 'email', 'totp', 'recovery' );

    private static $instance = null;
    private static $primary_auth_depth = 0;
    private static $authorized_cookie_users = array();
    private static $login_policy_checked_users = array();

    public static function bootstrap() {
        $provider = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        if ( __CLASS__ === $provider ) { self::instance(); }
    }

    public static function instance() {
        if ( null === self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        foreach ( array( 'sav_2fa_select_method' => 'ajax_2fa_select_method', 'sav_2fa_verify' => 'ajax_2fa_verify', 'sav_2fa_sms_resend' => 'ajax_2fa_sms_resend' ) as $action => $method ) {
            add_action( 'wp_ajax_' . $action, array( $this, $method ) );
            add_action( 'wp_ajax_nopriv_' . $action, array( $this, $method ) );
        }
        foreach ( array(
            'sav_2fa_preference' => 'ajax_2fa_preference',
            'sav_2fa_method_preference' => 'ajax_2fa_method_preference',
            'sav_recovery_regenerate' => 'ajax_recovery_regenerate',
            'sav_strong_auth_admin_reset' => 'ajax_admin_reset',
            'sav_totp_begin' => 'ajax_totp_begin',
            'sav_totp_confirm' => 'ajax_totp_confirm',
            'sav_totp_cancel' => 'ajax_totp_cancel',
            'sav_totp_disable' => 'ajax_totp_disable',
        ) as $action => $method ) {
            add_action( 'wp_ajax_' . $action, array( $this, $method ) );
        }
        add_action( 'init', array( $this, 'register_shortcodes' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'frontend_security_assets' ) );
        add_action( 'show_user_profile', array( $this, 'profile_ui' ) );
        add_action( 'edit_user_profile', array( $this, 'profile_ui' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'profile_assets' ) );
        add_action( 'personal_options_update', array( $this, 'save_profile_2fa_preference' ) );
        add_action( 'edit_user_profile_update', array( $this, 'save_profile_2fa_preference' ) );
        add_action( 'login_enqueue_scripts', array( $this, 'native_login_assets' ), 20 );
        add_action( 'login_form', array( $this, 'native_login_fields' ), 30 );
        add_filter( 'login_body_class', array( $this, 'native_login_body_class' ), 20, 2 );
        add_filter( 'wp_authenticate_user', array( $this, 'enforce_global_login_policy' ), 50, 2 );
        add_action( 'plugins_loaded', array( $this, 'register_verified_login_policy' ), 21 );
        add_filter( 'send_auth_cookies', array( $this, 'filter_auth_cookies' ), 99, 6 );
        add_filter( 'login_redirect', array( $this, 'enrollment_login_redirect' ), 99, 3 );
        add_action( 'template_redirect', array( $this, 'restrict_unenrolled_session' ), 0 );
        add_action( 'admin_init', array( $this, 'restrict_unenrolled_admin' ), 0 );
        add_filter( 'rest_authentication_errors', array( $this, 'restrict_unenrolled_rest' ), 110 );
    }

    public function register_verified_login_policy() { add_filter( 'authenticate', array( $this, 'enforce_verified_login_policy' ), PHP_INT_MAX, 3 ); }
    public static function feature_available() {
        return HMDIA_Registration_Features::available( 'email-two-factor' ) || HMDIA_Registration_Features::available( 'authenticator-two-factor' );
    }
    public static function two_factor_enabled() {
        return self::feature_available() && ! ( function_exists( 'hmdia_registration_emergency_recovery_mode' ) && hmdia_registration_emergency_recovery_mode() ) && (bool) HMDIA_Registration_Settings::get_saved( 'two_factor_enabled' );
    }
    public static function email_method_enabled() {
        return self::two_factor_enabled() && HMDIA_Registration_Features::available( 'email-two-factor' ) && (bool) HMDIA_Registration_Settings::get_saved( 'two_factor_email_enabled' );
    }
    public static function totp_method_enabled() {
        return self::two_factor_enabled() && HMDIA_Registration_Features::available( 'authenticator-two-factor' ) && (bool) HMDIA_Registration_Settings::get_saved( 'two_factor_totp_enabled' );
    }
    public static function passkey_passwordless_enabled() { return false; }
    public static function passkey_2fa_method_enabled() { return false; }
    public static function sms_method_enabled() { return false; }
    public static function user_passkey_login_active( $user_id ) { return false; }
    public static function user_totp_active( $user_id ) {
        return self::totp_method_enabled() && self::user_has_totp( $user_id ) && '0' !== (string) get_user_meta( absint( $user_id ), self::META_USER_TOTP_ENABLED, true );
    }
    public static function user_passkey_active( $user_id ) { return false; }
    public static function user_sms_active( $user_id ) { return false; }
    public static function user_passkey_usage( $user_id ) {
        $usage = get_user_meta( absint( $user_id ), 'hmdia_passkey_usage', true );
        return is_string( $usage ) && in_array( $usage, array( 'signin', '2fa', 'off' ), true ) ? $usage : '';
    }
    public static function passkey_rp_id() { return preg_replace( '/:\d+$/', '', strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ); }
    public static function get_passkeys( $user_id ) {
        $keys = get_user_meta( absint( $user_id ), self::META_PASSKEYS . '_' . substr( hash( 'sha256', self::passkey_rp_id() ), 0, 16 ), true );
        return is_array( $keys ) ? $keys : array();
    }
    public static function user_has_passkey( $user_id ) { return ! empty( self::get_passkeys( $user_id ) ); }
    public static function user_has_totp( $user_id ) {
        $stored = get_user_meta( absint( $user_id ), self::META_TOTP_SECRET, true );
        return is_scalar( $stored ) ? '' !== (string) $stored : ! empty( $stored );
    }
    public static function user_sms_phone( $user_id ) {
        $phone = get_user_meta( absint( $user_id ), self::META_SMS_PHONE, true );
        return is_scalar( $phone ) ? (string) $phone : '';
    }
    public static function user_opted_in( $user_id ) { return '1' === (string) get_user_meta( absint( $user_id ), self::META_USER_2FA_ENABLED, true ); }
    public static function user_email_active( $user_id ) {
        $user = get_user_by( 'id', absint( $user_id ) );
        return self::email_method_enabled() && $user instanceof WP_User && is_email( $user->user_email ) && '1' === (string) get_user_meta( $user->ID, self::META_USER_EMAIL_ENABLED, true );
    }
    public static function required_roles() {
        $roles = HMDIA_Registration_Settings::get_saved( 'two_factor_required_roles' );
        return is_array( $roles ) ? array_map( 'sanitize_key', $roles ) : array();
    }
    public static function role_requires_2fa( WP_User $user ) {
        return self::two_factor_enabled() && (bool) array_intersect( array_map( 'sanitize_key', (array) $user->roles ), self::required_roles() );
    }
    /** Dormant paid credentials are never verified here, nor silently downgraded. */
    private static function legacy_premium_methods( $user_id ) {
        $settings = HMDIA_Registration_Settings::get_saved();
        $usage = self::user_passkey_usage( $user_id );
        $passkey = ! empty( $settings['two_factor_passkey_enabled'] ) && self::user_has_passkey( $user_id ) && ( '2fa' === $usage || ( '' === $usage && '0' !== (string) get_user_meta( $user_id, self::META_USER_PASSKEY_ENABLED, true ) ) );
        $sms = ! empty( $settings['two_factor_sms_enabled'] ) && '' !== self::user_sms_phone( $user_id ) && '0' !== (string) get_user_meta( $user_id, self::META_USER_SMS_ENABLED, true );
        return array_keys( array_filter( array( 'passkey' => $passkey, 'sms' => $sms ) ) );
    }
    private static function legacy_premium_enrollment( $user_id ) { return ! empty( self::legacy_premium_methods( $user_id ) ); }
    private static function stored_premium_credentials( $user_id ) { return self::user_has_passkey( $user_id ) || '' !== self::user_sms_phone( $user_id ); }
    public static function active_primary_methods( $user_id ) {
        return array_keys( array_filter( array( 'email' => self::user_email_active( $user_id ), 'totp' => self::user_totp_active( $user_id ) ) ) );
    }
    public static function recovery_codes_remaining( $user_id ) {
        $codes = get_user_meta( absint( $user_id ), self::META_RECOVERY_CODES, true );
        return is_array( $codes ) ? count( $codes ) : 0;
    }
    public static function enrolled_methods( WP_User $user ) {
        $methods = self::active_primary_methods( $user->ID );
        if ( ( $methods || self::legacy_premium_enrollment( $user->ID ) ) && self::recovery_codes_remaining( $user->ID ) ) { $methods[] = 'recovery'; }
        return $methods;
    }
    public static function can_complete_2fa( WP_User $user ) { return ! empty( self::enrolled_methods( $user ) ); }
    public static function should_require_2fa( WP_User $user ) {
        return self::two_factor_enabled() && ( self::role_requires_2fa( $user ) || self::user_opted_in( $user->ID ) ) && ( self::can_complete_2fa( $user ) || self::legacy_premium_enrollment( $user->ID ) );
    }
    public static function ensure_enrollment_grace_started( WP_User $user ) {
        if ( HMDIA_Registration_Settings::get_saved( 'two_factor_no_enrollment_deadline' ) || ! self::role_requires_2fa( $user ) || self::can_complete_2fa( $user ) || self::legacy_premium_enrollment( $user->ID ) ) { return 0; }
        $started = absint( get_user_meta( $user->ID, self::META_GRACE_STARTED, true ) );
        if ( ! $started ) { $started = time(); update_user_meta( $user->ID, self::META_GRACE_STARTED, $started ); }
        return $started;
    }
    public static function enrollment_grace_remaining( WP_User $user ) {
        if ( ! self::role_requires_2fa( $user ) || self::can_complete_2fa( $user ) || self::legacy_premium_enrollment( $user->ID ) ) { return 0; }
        if ( HMDIA_Registration_Settings::get_saved( 'two_factor_no_enrollment_deadline' ) ) { return PHP_INT_MAX; }
        if ( ! HMDIA_Registration_Settings::get_saved( 'two_factor_grace_enabled' ) ) { return 0; }
        $days = min( 30, max( 1, absint( HMDIA_Registration_Settings::get_saved( 'two_factor_grace_days' ) ) ) );
        return max( 0, self::ensure_enrollment_grace_started( $user ) + $days * DAY_IN_SECONDS - time() );
    }
    public static function user_must_enroll( WP_User $user ) {
        return self::role_requires_2fa( $user ) && ! self::can_complete_2fa( $user ) && ! self::legacy_premium_enrollment( $user->ID ) && 0 === self::enrollment_grace_remaining( $user );
    }
    private static function enrollment_account_url() {
        if ( ! class_exists( 'HMDIA_Registration_Account' ) ) { return ''; }
        $url = HMDIA_Registration_Account::page_url();
        $id = absint( HMDIA_Registration_Settings::get( 'account_page_id' ) );
        if ( $url && ! $id ) { $id = absint( url_to_postid( $url ) ); }
        return $url && $id && 'publish' === get_post_status( $id ) ? $url : '';
    }
    public static function enrollment_url( $user = null ) {
        if ( $user instanceof WP_User && in_array( 'administrator', (array) $user->roles, true ) ) { return admin_url( 'profile.php#ui-account-security' ); }
        $url = self::enrollment_account_url();
        return $url ? add_query_arg( 'sav_enroll_2fa', '1', $url ) : admin_url( 'profile.php#ui-account-security' );
    }
    public static function authenticate_primary_factor( $username, $password ) {
        self::$primary_auth_depth++;
        try { return wp_authenticate( $username, $password ); }
        finally { self::$primary_auth_depth = max( 0, self::$primary_auth_depth - 1 ); }
    }
    public static function authorize_current_session_cookie( $user_id ) {
        $user_id = absint( $user_id );
        if ( $user_id && get_current_user_id() === $user_id && '' !== (string) wp_get_session_token() ) { self::$authorized_cookie_users[ $user_id ] = true; return true; }
        return false;
    }
    private static function token( $value ) { return is_string( $value ) && preg_match( '/\A[A-Za-z0-9_-]{20,128}\z/', $value ) ? $value : ''; }
    private static function flow_key( $token ) { return 'sav_2fa_flow_' . $token; }
    private static function flow_ttl( array $flow ) { return max( 1, min( self::FLOW_TTL, absint( $flow['created_at'] ) + self::FLOW_TTL - time() ) ); }
    public static function begin_2fa_flow( WP_User $user, $remember = false, $return_url = '', $auth_context = '', $methods = array(), $popup_origin = '', $notification_method = '', $primary_reference = '' ) {
        $token = rtrim( strtr( base64_encode( random_bytes( 24 ) ), '+/', '-_' ), '=' );
        $flow = array( 'user_id' => $user->ID, 'remember' => (bool) $remember, 'return_url' => wp_validate_redirect( $return_url, '' ), 'created_at' => time(), 'attempts' => 0, 'methods' => array_values( array_intersect( (array) $methods, self::CHALLENGE_METHODS ) ), 'selected_method' => '', 'auth_context' => class_exists( 'HMDIA_Registration_WooCommerce' ) ? HMDIA_Registration_WooCommerce::sanitize_context( $auth_context ) : '', 'popup_origin' => wp_validate_redirect( $popup_origin, '' ) );
        $flow['primary_login_reference'] = $primary_reference;
        $flow['notification_method'] = in_array( $notification_method, array( 'password', 'email_code', 'magic_link', 'sms_code' ), true ) ? $notification_method : '';
        return set_transient( self::flow_key( $token ), $flow, self::FLOW_TTL ) ? $token : '';
    }
    public static function get_2fa_flow( $token ) {
        $token = self::token( $token );
        if ( ! $token ) { return false; }
        $flow = get_transient( self::flow_key( $token ) );
        if ( ! is_array( $flow ) || empty( $flow['created_at'] ) || absint( $flow['created_at'] ) > time() + 5 || absint( $flow['created_at'] ) + self::FLOW_TTL <= time() || empty( $flow['user_id'] ) || ! empty( $flow['google_reference'] ) || ! empty( $flow['passkey_reference'] ) ) { return false; }
        if ( ! empty( $flow['primary_method'] ) && ! in_array( $flow['primary_method'], array( 'password', 'email_code', 'magic_link', 'sms_code' ), true ) ) { return false; }
        return self::primary_login_is_current( $flow ) ? $flow : false;
    }
    private static function primary_login_is_current( array $flow ) {
        return HMDIA_Registration_OTP::primary_login_proof_is_current(
            $flow['user_id'],
            $flow['notification_method'] ?? ( $flow['primary_method'] ?? '' ),
            $flow['primary_login_reference'] ?? ( $flow['primary_sms_reference'] ?? '' )
        );
    }
    public static function delete_2fa_flow( $token ) { $token = self::token( $token ); if ( $token ) { delete_transient( self::flow_key( $token ) ); } }
    public static function two_factor_response( WP_User $user, $remember = false, $return_url = '', $auth_context = '', $primary_method = '', $popup_origin = '', $primary_reference = '' ) {
        if ( ! self::should_require_2fa( $user ) ) { return false; }
        if ( ! HMDIA_Registration_OTP::primary_login_proof_is_current( $user->ID, $primary_method, $primary_reference ) ) { return new WP_Error( 'expired_primary_login', __( 'This sign-in request has expired. Start sign-in again.', 'hmdia-login-registration' ) ); }
        $methods = self::enrolled_methods( $user );
        if ( in_array( $primary_method, array( 'email_code', 'magic_link' ), true ) ) { $methods = array_values( array_diff( $methods, array( 'email' ) ) ); }
        if ( ! $methods ) { return new WP_Error( 'sav_2fa_not_configured', __( 'This account requires a security method that is unavailable. Activate HMDIA Pro to restore its enrolled methods or contact the site administrator.', 'hmdia-login-registration' ) ); }
        $token = self::begin_2fa_flow( $user, $remember, $return_url, $auth_context, $methods, $popup_origin, $primary_method, $primary_reference );
        if ( ! $token ) { return new WP_Error( 'sav_2fa_flow_unavailable', __( 'The sign-in request could not be saved. Please try again.', 'hmdia-login-registration' ) ); }
        return array( 'two_factor' => true, 'token' => $token, 'methods' => $methods, 'message' => __( 'Choose a verification method to continue.', 'hmdia-login-registration' ) );
    }
    private static function public_nonce() {
        if ( 'POST' !== HMDIA_Registration_Security::request_method() || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' ) ) { self::send_result( new WP_Error( 'security_verification', __( 'Security verification failed. Please refresh the page and try again.', 'hmdia-login-registration' ), array( 'status' => 403 ) ) ); }
    }
    private static function public_rate_limit( $bucket, $limit, $window ) {
        $key = $bucket . '|' . HMDIA_Registration_Security::client_ip();
        $allowed = HMDIA_Registration_Request_Limiter::allow( 'email_2fa', $key, $limit, $window );
        if ( is_wp_error( $allowed ) ) { self::send_result( new WP_Error( 'email_2fa_limited', __( 'Too many authentication requests. Please wait before trying again.', 'hmdia-login-registration' ), array( 'status' => 429 ) ) ); }
    }
    private static function flow_user( array $flow ) {
        $user = get_user_by( 'id', absint( $flow['user_id'] ) );
        if ( ! ( $user instanceof WP_User ) || ! self::should_require_2fa( $user ) || ( is_multisite() && ( ! empty( $user->spam ) || ! empty( $user->deleted ) || ( ! is_user_member_of_blog( $user->ID, get_current_blog_id() ) && ! is_super_admin( $user->ID ) ) ) ) ) { return new WP_Error( 'invalid_2fa', __( 'This two-factor sign-in request is no longer valid.', 'hmdia-login-registration' ) ); }
        if ( class_exists( 'HMDIA_Registration_Registration_Access' ) ) { $error = HMDIA_Registration_Registration_Access::authentication_error( $user ); if ( is_wp_error( $error ) ) { return $error; } }
        return $user;
    }
    private static function send_flow_email( $token, array $flow, WP_User $user, $resend = false ) {
        if ( ! in_array( 'email', (array) $flow['methods'], true ) || ! self::user_email_active( $user->ID ) ) { return new WP_Error( 'email_2fa_unavailable', __( 'Email OTP verification is unavailable for this sign-in request.', 'hmdia-login-registration' ) ); }
        if ( ! empty( $flow['email_sent_at'] ) && time() - absint( $flow['email_sent_at'] ) < 60 ) { return new WP_Error( 'email_2fa_cooldown', __( 'Please wait before requesting another Email OTP.', 'hmdia-login-registration' ) ); }
        if ( ! empty( $flow['email_sends'] ) && absint( $flow['email_sends'] ) >= 4 ) { return new WP_Error( 'email_2fa_limit', __( 'Too many Email OTPs were requested. Please sign in again.', 'hmdia-login-registration' ) ); }
        $length = min( 8, max( 4, absint( HMDIA_Registration_Settings::get_saved( 'otp_length' ) ) ) );
        $expiry = min( 30, max( 2, absint( HMDIA_Registration_Settings::get_saved( 'otp_expiry' ) ) ) );
        $sent_at = time();
        $expires_at = min( $sent_at + $expiry * MINUTE_IN_SECONDS, absint( $flow['created_at'] ) + self::FLOW_TTL );
        if ( $expires_at <= $sent_at ) { return new WP_Error( 'expired_2fa', __( 'This two-factor sign-in request has expired. Please sign in again.', 'hmdia-login-registration' ) ); }
        $expires_minutes = max( 1, (int) ceil( ( $expires_at - $sent_at ) / MINUTE_IN_SECONDS ) );
        $allowed = HMDIA_Registration_Delivery_Limiter::allow( 'email', $user->user_email );
        if ( is_wp_error( $allowed ) ) { return $allowed; }
        $code = (string) random_int( (int) pow( 10, $length - 1 ), (int) pow( 10, $length ) - 1 );
        $sent = HMDIA_Registration_Mailer::send_two_factor_code( $user->user_email, HMDIA_Registration_Mailer::user_vars( $user, array( 'code' => $code, 'expires_minutes' => $expires_minutes ) ) );
        if ( ! $sent ) { return new WP_Error( 'email_2fa_failed', __( 'The Email OTP could not be sent. Please try again or contact the site administrator.', 'hmdia-login-registration' ) ); }
        $flow['selected_method'] = 'email';
        $flow['email_hash'] = wp_hash_password( $code );
        $flow['email_sent_at'] = $sent_at;
        $flow['email_expires_at'] = $expires_at;
        $flow['email_address_hash'] = hash( 'sha256', strtolower( trim( $user->user_email ) ) );
        $flow['email_sends'] = ( isset( $flow['email_sends'] ) ? absint( $flow['email_sends'] ) : 0 ) + 1;
        if ( ! set_transient( self::flow_key( $token ), $flow, self::flow_ttl( $flow ) ) ) { self::delete_2fa_flow( $token ); return new WP_Error( 'email_2fa_save_failed', __( 'The verification request could not be saved. Please sign in again.', 'hmdia-login-registration' ) ); }
        return $flow;
    }
    public function ajax_2fa_select_method() {
        self::public_nonce();
        HMDIA_Registration_Security::require_post_shape( array( 'flow_token', 'method' ) );
        self::public_rate_limit( 'select', 20, 10 * MINUTE_IN_SECONDS );
        $token = self::token( HMDIA_Registration_Security::post_scalar( 'flow_token', 128 ) );
        $method = HMDIA_Registration_Security::post_scalar( 'method', 16 );
        $result = HMDIA_Registration_Security::with_lock( '2fa_verify|' . $token, static function () use ( $token, $method ) {
            $flow = self::get_2fa_flow( $token );
            if ( ! $flow ) { return new WP_Error( 'expired_2fa', __( 'This two-factor sign-in request has expired. Please sign in again.', 'hmdia-login-registration' ) ); }
            $user = self::flow_user( $flow );
            if ( is_wp_error( $user ) ) { return $user; }
            if ( ! in_array( $method, self::CHALLENGE_METHODS, true ) || ! in_array( $method, (array) $flow['methods'], true ) || ! in_array( $method, self::enrolled_methods( $user ), true ) ) { return new WP_Error( 'invalid_2fa_method', __( 'That verification method is unavailable. Please sign in again.', 'hmdia-login-registration' ) ); }
            if ( 'email' === $method ) {
                $sent = self::send_flow_email( $token, $flow, $user );
                if ( is_wp_error( $sent ) ) { return $sent; }
                $destination = HMDIA_Registration_OTP::mask_email( $user->user_email );
                return array( 'method' => 'email', 'destination' => $destination, 'message' => sprintf( /* translators: %s: masked email address. */ __( 'Enter the Email OTP sent to %s.', 'hmdia-login-registration' ), $destination ) );
            }
            $flow['selected_method'] = $method;
            if ( ! set_transient( self::flow_key( $token ), $flow, self::flow_ttl( $flow ) ) && get_transient( self::flow_key( $token ) ) !== $flow ) { return new WP_Error( 'flow_save_failed', __( 'The sign-in request could not be saved.', 'hmdia-login-registration' ) ); }
            return array(
                'method' => $method,
                'destination' => '',
                'message' => 'totp' === $method ? __( 'Enter the six-digit code from your authenticator app.', 'hmdia-login-registration' ) : __( 'Enter one unused recovery code.', 'hmdia-login-registration' ),
            );
        } );
        self::send_result( $result );
    }
    public function ajax_2fa_sms_resend() {
        self::public_nonce();
        HMDIA_Registration_Security::require_post_shape( array( 'flow_token' ) );
        self::public_rate_limit( 'resend', 8, 10 * MINUTE_IN_SECONDS );
        $token = self::token( HMDIA_Registration_Security::post_scalar( 'flow_token', 128 ) );
        $result = HMDIA_Registration_Security::with_lock( '2fa_verify|' . $token, static function () use ( $token ) {
            $flow = self::get_2fa_flow( $token );
            if ( ! $flow ) { return new WP_Error( 'expired_2fa', __( 'This two-factor sign-in request has expired. Please sign in again.', 'hmdia-login-registration' ) ); }
            $user = self::flow_user( $flow );
            if ( is_wp_error( $user ) ) { return $user; }
            if ( 'email' !== $flow['selected_method'] ) { return new WP_Error( 'invalid_2fa_method', __( 'Select Email OTP before requesting another code.', 'hmdia-login-registration' ) ); }
            $sent = self::send_flow_email( $token, $flow, $user, true );
            return is_wp_error( $sent ) ? $sent : array( 'message' => sprintf( /* translators: %s: masked email address. */ __( 'A new Email OTP was sent to %s.', 'hmdia-login-registration' ), HMDIA_Registration_OTP::mask_email( $user->user_email ) ) );
        } );
        self::send_result( $result );
    }
    public function ajax_2fa_verify() {
        self::public_nonce();
        HMDIA_Registration_Security::require_post_shape( array( 'flow_token', 'code' ) );
        self::public_rate_limit( 'verify', 80, 10 * MINUTE_IN_SECONDS );
        $token = self::token( HMDIA_Registration_Security::post_scalar( 'flow_token', 128 ) );
        $code = HMDIA_Registration_Security::post_scalar( 'code', 128 );
        $result = HMDIA_Registration_Security::with_lock( '2fa_verify|' . $token, static function () use ( $token, $code ) {
            $flow = self::get_2fa_flow( $token );
            if ( ! $flow ) { return new WP_Error( 'expired_2fa', __( 'This two-factor sign-in request has expired. Please sign in again.', 'hmdia-login-registration' ) ); }
            $user = self::flow_user( $flow );
            if ( is_wp_error( $user ) ) { self::delete_2fa_flow( $token ); return $user; }
            $method = isset( $flow['selected_method'] ) ? $flow['selected_method'] : '';
            if ( ! in_array( $method, self::CHALLENGE_METHODS, true ) || ! in_array( $method, (array) $flow['methods'], true ) || ! in_array( $method, self::enrolled_methods( $user ), true ) ) { return new WP_Error( 'invalid_2fa_method', __( 'Choose an available verification method to continue.', 'hmdia-login-registration' ) ); }
            $verified = false;
            if ( 'email' === $method ) {
                // Legacy in-flight codes use their original send time and current configured expiry.
                $expiry = isset( $flow['email_expires_at'] ) ? absint( $flow['email_expires_at'] ) : ( ! empty( $flow['email_sent_at'] ) ? absint( $flow['email_sent_at'] ) + min( 30, max( 2, absint( HMDIA_Registration_Settings::get_saved( 'otp_expiry' ) ) ) ) * MINUTE_IN_SECONDS : 0 );
                if ( ! $expiry || time() >= $expiry ) { return new WP_Error( 'expired_email_otp', __( 'The Email OTP has expired. Request a new one.', 'hmdia-login-registration' ) ); }
                if ( ! empty( $flow['email_address_hash'] ) && ! hash_equals( (string) $flow['email_address_hash'], hash( 'sha256', strtolower( trim( $user->user_email ) ) ) ) ) { self::delete_2fa_flow( $token ); return new WP_Error( 'email_2fa_identity_changed', __( 'Your account email changed. Please sign in again.', 'hmdia-login-registration' ) ); }
                $verified = ! empty( $flow['email_hash'] ) && is_string( $flow['email_hash'] ) && is_string( $code ) && preg_match( '/\A\d{4,8}\z/', $code ) && wp_check_password( $code, $flow['email_hash'] );
            } else {
                $verified = self::with_profile_security_lock( $user->ID, static function () use ( $user, $code, $method ) {
                    if ( 'totp' === $method ) {
                        return self::user_totp_active( $user->ID ) ? self::verify_totp( $user->ID, $code ) : false;
                    }
                    return self::verify_recovery_code( $user->ID, $code );
                } );
                if ( is_wp_error( $verified ) ) { return $verified; }
            }
            if ( ! $verified ) {
                $flow['attempts'] = isset( $flow['attempts'] ) ? absint( $flow['attempts'] ) + 1 : 1;
                if ( $flow['attempts'] >= 8 ) { self::delete_2fa_flow( $token ); return new WP_Error( 'too_many_2fa_attempts', __( 'Too many incorrect two-factor attempts. Please sign in again.', 'hmdia-login-registration' ) ); }
                set_transient( self::flow_key( $token ), $flow, self::flow_ttl( $flow ) );
                return new WP_Error( 'invalid_2fa_code', __( 'The verification code is incorrect.', 'hmdia-login-registration' ) );
            }
            self::delete_2fa_flow( $token );
            return array( 'user' => $user, 'flow' => $flow );
        } );
        if ( is_wp_error( $result ) ) { self::send_result( $result ); }
        if ( ! self::primary_login_is_current( $result['flow'] ) ) { self::send_result( new WP_Error( 'expired_primary_login', __( 'This sign-in request has expired. Start sign-in again.', 'hmdia-login-registration' ) ) ); }
        $login = self::complete_login( $result['user'], ! empty( $result['flow']['remember'] ), isset( $result['flow']['notification_method'] ) ? $result['flow']['notification_method'] : 'two-factor' );
        if ( is_wp_error( $login ) ) { self::send_result( $login ); }
        self::send_result( self::login_redirect_response( $result['user'], __( 'Two-factor authentication verified.', 'hmdia-login-registration' ), $result['flow']['return_url'], $result['flow']['auth_context'], $result['flow']['popup_origin'] ) );
    }
    private static function send_result( $result ) {
        if ( is_wp_error( $result ) ) {
            $data = $result->get_error_data();
            $status = is_array( $data ) && isset( $data['status'] ) ? absint( $data['status'] ) : ( in_array( $result->get_error_code(), array( 'sav_security_busy', 'sav_security_lock_unavailable' ), true ) ? 429 : 400 );
            wp_send_json_error( array( 'code' => $result->get_error_code(), 'message' => $result->get_error_message() ), $status );
        }
        wp_send_json_success( $result );
    }


    private static function login_policy_applies( WP_User $user ) { return self::should_require_2fa( $user ) || self::user_must_enroll( $user ); }

    private static function primary_factor_context_active() {
        return self::$primary_auth_depth > 0;
    }

    private static function authorize_login_cookie( $user_id ) {
        self::$authorized_cookie_users[ absint( $user_id ) ] = true;
    }

    private static function complete_login( WP_User $user, $remember = false, $notification_method = 'two-factor' ) {
        if ( class_exists( 'HMDIA_Registration_Registration_Access' ) ) {
            $access_error = HMDIA_Registration_Registration_Access::authentication_error( $user );
            if ( is_wp_error( $access_error ) ) {
                return $access_error;
            }
        }
        $cookie_allowed = null;
        $new_token = '';
        $observe_cookie = static function ( $send, $expire = 0, $expiration = 0, $user_id = 0, $scheme = '', $token = '' ) use ( &$cookie_allowed, &$new_token, $user ) {
            if ( func_num_args() < 6 ) {
                return $send;
            }
            if ( (int) $user_id === $user->ID && $expiration > 0 ) {
                $cookie_allowed = (bool) $send;
                $new_token = is_string( $token ) ? $token : '';
            }
            return $send;
        };
        wp_clear_auth_cookie();
        wp_set_current_user( $user->ID );
        // The primary credential and required second factor succeeded before this handoff.
        self::authorize_login_cookie( $user->ID );
        add_filter( 'send_auth_cookies', $observe_cookie, PHP_INT_MAX, 6 );
        try {
            wp_set_auth_cookie( $user->ID, (bool) $remember, is_ssl() );
        } finally {
            remove_filter( 'send_auth_cookies', $observe_cookie, PHP_INT_MAX );
            unset( self::$authorized_cookie_users[ $user->ID ] );
        }
        if ( true !== $cookie_allowed ) {
            if ( '' !== $new_token ) {
                WP_Session_Tokens::get_instance( $user->ID )->destroy( $new_token );
            }
            wp_set_current_user( 0 );
            return new WP_Error( 'sav_auth_cookie_rejected', __( 'Sign-in was blocked by the site security checks. Please try another sign-in method or contact the site administrator.', 'hmdia-login-registration' ) );
        }
        do_action( 'wp_login', $user->user_login, $user, 'two-factor' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Native WordPress hook name; the optional label follows successful verification and cookie checks.
        do_action( 'hmdia_login_completed', $user, (bool) $remember, $notification_method );
        return true;
    }

    private static function login_redirect_url( WP_User $user, $requested = '', $auth_context = '' ) {
        $auth_context = class_exists( 'HMDIA_Registration_WooCommerce' ) ? HMDIA_Registration_WooCommerce::sanitize_context( $auth_context ) : '';
        if ( $auth_context && $requested ) {
            return wp_validate_redirect( $requested, home_url( '/' ) );
        }
        $administrator_redirect = HMDIA_Registration_Settings::administrator_login_redirect( $user, $requested );
        if ( $administrator_redirect ) {
            return $administrator_redirect;
        }
        if ( $requested && HMDIA_Registration_Settings::is_wordpress_admin_destination( $requested ) ) {
            return wp_validate_redirect( $requested, admin_url() );
        }
        if ( HMDIA_Registration_Settings::get( 'login_role_redirects_enabled' ) ) {
            $role_redirect = HMDIA_Registration_Settings::role_redirect_destination_url( $user, $requested );
            if ( $role_redirect ) {
                return $role_redirect;
            }
        }
        if ( $requested && class_exists( 'HMDIA_Registration_Account' ) ) {
            $account_url = HMDIA_Registration_Account::page_url();
            if ( $account_url && untrailingslashit( $account_url ) === untrailingslashit( wp_validate_redirect( $requested, '' ) ) ) {
                return $account_url;
            }
        }

        $configured = HMDIA_Registration_Settings::redirect_destination_url( 'redirect_after_login', $requested );
        if ( $configured ) {
            return $configured;
        }
        if ( $requested ) {
            return wp_validate_redirect( $requested, home_url( '/' ) );
        }
        return home_url( '/' );
    }

    private static function login_redirect_response( WP_User $user, $message, $requested = '', $auth_context = '', $popup_origin = '' ) {
        if ( $popup_origin && method_exists( 'HMDIA_Registration_Settings', 'popup_login_redirect_result' ) ) {
            $popup = HMDIA_Registration_Settings::popup_login_redirect_result( $popup_origin );
            if ( ! empty( $popup['handled'] ) ) {
                return array(
                    'message'             => $message,
                    'redirect'            => ! empty( $popup['url'] ) ? (string) $popup['url'] : '',
                    'popup_authenticated' => true,
                    'popup_stay'          => ! empty( $popup['stay'] ),
                );
            }
        }
        return array( 'message' => $message, 'redirect' => self::login_redirect_url( $user, $requested, $auth_context ) );
    }

    public function enforce_global_login_policy( $user, $password ) {
        if ( ! ( $user instanceof WP_User ) || ! self::login_policy_applies( $user ) ) {
            return $user;
        }

        // This callback runs before WordPress verifies the password and before
        // Core's last security guard. Record the credential path only; never
        // start a 2FA flow or authorize a cookie here.
        self::$login_policy_checked_users[ $user->ID ] = true;
        return $user;
    }

    public function enforce_verified_login_policy( $user, $username, $password ) {
        if ( ! ( $user instanceof WP_User ) || empty( self::$login_policy_checked_users[ $user->ID ] ) || ! self::login_policy_applies( $user ) ) {
            return $user;
        }

        // the AJAX controller asks only for the verified primary identity and
        // never creates a cookie before its own second-step response is complete.
        if ( self::primary_factor_context_active() ) {
            return $user;
        }

        // Native wp-login.php can continue to HMDIA's dedicated second-factor step.
        // Every other password form fails closed rather than silently accepting
        // password-only authentication for a protected account.
        if ( ! self::is_native_login_post() ) {
            $login_url = HMDIA_Registration_Settings::auth_page_url( 'login' );
            $login_url = $login_url ? $login_url : wp_login_url();
            return new WP_Error(
                'sav_2fa_unsupported_login',
                sprintf(
                    /* translators: %s: supported sign-in page URL. */
                    __( 'This account requires secure sign-in. Use the supported sign-in page: %s', 'hmdia-login-registration' ),
                    esc_url_raw( $login_url )
                )
            );
        }

        // An unenrolled user whose grace period has ended receives a restricted
        // WordPress session and is redirected to setup. No second factor exists yet.
        if ( self::user_must_enroll( $user ) ) {
            self::authorize_login_cookie( $user->ID );
            return $user;
        }

        if ( ! self::can_complete_2fa( $user ) ) {
            return new WP_Error( 'sav_2fa_not_configured', __( 'Two-factor authentication is required for this account, but no authentication method is configured.', 'hmdia-login-registration' ) );
        }
        $methods = self::enrolled_methods( $user );
        if ( empty( $methods ) ) {
            return new WP_Error( 'sav_2fa_not_configured', __( 'Two-factor authentication is required for this account, but no authentication method is configured.', 'hmdia-login-registration' ) );
        }

        // Stop the normal WordPress sign-in before any cookie is created. The
        // flow token identifies only this verified primary sign-in attempt.
        $redirect_raw = HMDIA_Registration_Security::post_scalar( 'redirect_to', 2048 );
        $return_url   = $redirect_raw ? wp_validate_redirect( esc_url_raw( $redirect_raw ), '' ) : '';
        $flow_token = self::begin_2fa_flow( $user, HMDIA_Registration_Security::post_flag( 'rememberme' ), $return_url, '', $methods, '', 'password' );
        if ( ! $flow_token ) { return new WP_Error( 'sav_2fa_flow_unavailable', __( 'The sign-in request could not be saved. Please try again.', 'hmdia-login-registration' ) ); }
        // This is an internal second-factor endpoint, not a public sign-in link.
        // Build the native URL directly so a login-page URL filter cannot move a
        // verified primary authentication away from its pending 2FA challenge.
        $continue_url = add_query_arg( 'sav_native_2fa_flow', $flow_token, site_url( 'wp-login.php', 'login' ) );
        wp_safe_redirect( $continue_url );
        exit;
    }

    private static function is_native_login_post() {
        if ( 'POST' !== HMDIA_Registration_Security::request_method() ) {
            return false;
        }
        $pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
        $request_path = (string) wp_parse_url( HMDIA_Registration_Security::request_uri(), PHP_URL_PATH );
        $script       = $request_path ? basename( $request_path ) : '';
        return 'wp-login.php' === $pagenow || 'wp-login.php' === $script;
    }

    private static function request_has_interactive_credentials() {
        $keys = array(
            'log',
            'pwd',
            'user_login',
            'user_pass',
            'username',
            'password',
            'email',
            'pass',
        );
        foreach ( $keys as $key ) {
            $value = HMDIA_Registration_Security::post_scalar( $key, 8192 );
            if ( null !== $value && '' !== trim( (string) $value ) ) {
                return true;
            }
        }
        return false;
    }

    private static function is_trusted_external_auth_request( WP_User $user ) {
        /**
         * A hosting or SSO integration must validate its own signed token before
         * opting in; paths, query parameters and client fields are never proof.
         *
         * @param bool    $trusted Whether the current request is trusted.
         * @param WP_User $user   User whose WordPress session is being created.
         */
        return (bool) apply_filters( 'sav_trusted_external_auth_request', false, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook retained for compatibility.
    }

    private static function is_external_auth_cookie_handoff( WP_User $user ) {
        if ( ! empty( self::$login_policy_checked_users[ $user->ID ] ) ) {
            return false;
        }
        if ( self::is_native_login_post() || self::request_has_interactive_credentials() ) {
            return false;
        }
        if ( self::is_trusted_external_auth_request( $user ) ) {
            return true;
        }

        /**
         * Generic programmatic auth-cookie handoffs are denied by default for
         * users protected by HMDIA 2FA. Explicitly recognized trusted providers
         * are handled above; other verified integrations may opt in here.
         *
         * @param bool    $allow Whether to permit the direct handoff.
         * @param WP_User $user  User whose session cookie is being created.
         */
        return (bool) apply_filters( 'sav_allow_external_auth_cookie_handoff', false, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook retained for compatibility.
    }

    public function filter_auth_cookies( $send, $expire = 0, $expiration = 0, $user_id = 0, $scheme = '', $token = '' ) {
        // Third-party probes may omit WordPress's cookie context. They must not
        // grant a session or consume a one-use authorization for the real call.
        if ( func_num_args() < 6 ) {
            return $send;
        }
        if ( ! $send ) {
            unset( self::$authorized_cookie_users[ absint( $user_id ) ] );
            return false;
        }
        $user = get_user_by( 'id', absint( $user_id ) );
        if ( ! ( $user instanceof WP_User ) || ! self::should_require_2fa( $user ) ) {
            return $send;
        }
        if ( ! empty( self::$authorized_cookie_users[ $user->ID ] ) ) {
            unset( self::$authorized_cookie_users[ $user->ID ] );
            return true;
        }

        // Preserve HMDIA 2FA for every interactive credential login while not
        // cancelling sessions already authenticated by hosting/SSO/management
        // magic-login connectors. Pending/rejected registration users remain
        // protected by the separate registration-access cookie filter.
        return self::is_external_auth_cookie_handoff( $user );
    }

    public function enrollment_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
        if ( $user instanceof WP_User && self::user_must_enroll( $user ) ) {
            return self::enrollment_url( $user );
        }
        return $redirect_to;
    }

    private static function has_account_shortcode( $content, $tag ) {
        if ( class_exists( 'HMDIA_Registration_Compatibility' ) ) {
            return HMDIA_Registration_Compatibility::has_shortcode( $content, $tag );
        }
        return has_shortcode( $content, $tag );
    }

    private static function current_page_allows_enrollment() {
        if ( ! is_singular() ) {
            return false;
        }
        $post = get_post();
        if ( ! ( $post instanceof WP_Post ) ) {
            return false;
        }
        $account_page_id = absint( HMDIA_Registration_Settings::get( 'account_page_id' ) );
        if ( $account_page_id && $post->ID === $account_page_id ) {
            return true;
        }
        $content = (string) $post->post_content;
        return self::has_account_shortcode( $content, 'sav_account' ) || self::has_account_shortcode( $content, 'sav_account_security' );
    }

    public function restrict_unenrolled_session() {
        if ( wp_doing_ajax() || ! is_user_logged_in() ) {
            return;
        }
        $user = wp_get_current_user();
        if ( ! ( $user instanceof WP_User ) || ! self::user_must_enroll( $user ) || self::current_page_allows_enrollment() ) {
            return;
        }
        wp_safe_redirect( self::enrollment_url( $user ) );
        exit;
    }

    public function restrict_unenrolled_admin() {
        if ( ! is_user_logged_in() ) {
            return;
        }
        $user = wp_get_current_user();
        if ( ! ( $user instanceof WP_User ) || ! self::user_must_enroll( $user ) ) {
            return;
        }
        if ( wp_doing_ajax() ) {
            $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $allowed = array(
                'sav_recovery_regenerate', 'sav_2fa_preference', 'sav_2fa_method_preference',
                'sav_totp_begin', 'sav_totp_confirm', 'sav_totp_cancel',
                // Enrollment-changing actions require Core's recent-identity
                // confirmation. These two nonce-protected endpoints must remain
                // reachable or an unenrolled required user cannot establish the
                // recent-auth session needed to add their first 2FA method.
                'hmdia_registration_sensitive_auth_begin', 'hmdia_registration_sensitive_auth_confirm',
                'hmdia_registration_account_logout_others',
                // Keep already-open account/profile pages compatible during an update.
                'sav_sensitive_auth_begin', 'sav_sensitive_auth_confirm', 'sav_account_logout_others',
            );
            if ( in_array( $action, $allowed, true ) ) {
                return;
            }
            wp_send_json_error( array( 'message' => __( 'Two-factor authentication setup is required before using this action.', 'hmdia-login-registration' ) ), 403 );
        }
        global $pagenow;
        $is_administrator = in_array( 'administrator', array_map( 'sanitize_key', (array) $user->roles ), true );
        if ( 'profile.php' === $pagenow && ( $is_administrator || ! self::enrollment_account_url() ) ) {
            return;
        }
        wp_safe_redirect( self::enrollment_url( $user ) );
        exit;
    }

    public function restrict_unenrolled_rest( $result ) {
        if ( is_wp_error( $result ) || ! is_user_logged_in() ) {
            return $result;
        }
        $user = wp_get_current_user();
        if ( $user instanceof WP_User && self::user_must_enroll( $user ) ) {
            return new WP_Error( 'sav_2fa_enrollment_required', __( 'Two-factor authentication setup is required before this account can use the API.', 'hmdia-login-registration' ), array( 'status' => 403 ) );
        }
        return $result;
    }

    public static function premium_feature_available() { return false; }

    private static function with_profile_security_lock( $user_id, $callback ) {
        $locked = static function () use ( $user_id, $callback ) {
            return HMDIA_Registration_Security::with_lock( 'strong-auth-preference:' . absint( $user_id ), static function () use ( $user_id, $callback ) {
                wp_cache_delete( absint( $user_id ), 'user_meta' );
                return call_user_func( $callback );
            } );
        };
        return class_exists( 'HMDIA_Registration_Two_Factor_Policy' ) ? HMDIA_Registration_Two_Factor_Policy::with_policy_lock( $locked ) : $locked();
    }

    private function verify_profile_ajax( $recent = true, $allow_account_session = false ) {
        $nonce = HMDIA_Registration_Security::nonce_value( 'nonce', true );
        $account_session = false;
        if ( $allow_account_session && is_user_logged_in() && wp_verify_nonce( $nonce, 'sav_strong_auth_account' ) ) {
            $token = wp_get_session_token();
            $account_session = $token && WP_Session_Tokens::get_instance( get_current_user_id() )->verify( $token );
        }
        if ( 'POST' !== HMDIA_Registration_Security::request_method() || ! is_user_logged_in() || ! self::feature_available() || ( ! $account_session && ! wp_verify_nonce( $nonce, 'sav_strong_auth_profile' ) ) ) {
            self::send_result( new WP_Error( 'security_verification', __( 'You are not allowed to change these security settings. Refresh the page and sign in again.', 'hmdia-login-registration' ), array( 'status' => 403 ) ) );
        }
        if ( $recent && ! $account_session ) { HMDIA_Registration_Sensitive_Actions::require_ajax(); }
    }

    private static function sync_user_2fa_enabled( $user_id ) {
        $active = self::active_primary_methods( $user_id ) || self::legacy_premium_enrollment( $user_id );
        $value = $active ? '1' : '0';
        if ( ! update_user_meta( $user_id, self::META_USER_2FA_ENABLED, $value ) && $value !== (string) get_user_meta( $user_id, self::META_USER_2FA_ENABLED, true ) ) { return new WP_Error( 'two_factor_save_failed', __( 'The security preference could not be saved. Please try again.', 'hmdia-login-registration' ) ); }
        if ( $active ) { delete_user_meta( $user_id, self::META_GRACE_STARTED ); }
        return $active;
    }

    private static function confirm_email_enrollment( WP_User $user, $code ) {
        $session = wp_get_session_token();
        $sessions = WP_Session_Tokens::get_instance( $user->ID );
        if ( ! $session || ! $sessions->verify( $session ) ) {
            return new WP_Error( 'email_enrollment_session', __( 'Sign in again before enabling Email OTP.', 'hmdia-login-registration' ), array( 'status' => 403 ) );
        }

        $key = 'hmdia_registration_email_enrollment_' . substr( hash_hmac( 'sha256', $user->ID . '|' . $session, wp_salt( 'auth' ) ), 0, 40 );
        $address = hash_hmac( 'sha256', strtolower( $user->user_email ), wp_salt( 'auth' ) );
        $state = HMDIA_Registration_Compatibility::get_transient( $key );
        $active = is_array( $state ) && isset( $state['address'], $state['flow'], $state['issued'] ) && hash_equals( $address, $state['address'] );
        if ( null === $code ) {
            if ( ! $active || time() - $state['issued'] >= MINUTE_IN_SECONDS ) {
                $token = HMDIA_Registration_OTP::create_flow( $user->ID, 'email_2fa_enrollment', false, array(), self::FLOW_TTL );
                $sent = HMDIA_Registration_OTP::send_code( $token );
                if ( is_wp_error( $sent ) ) {
                    HMDIA_Registration_OTP::delete_flow( $token );
                    return $sent;
                }
                $pending = array( 'address' => $address, 'flow' => $token, 'issued' => time() );
                if ( ! HMDIA_Registration_Compatibility::set_transient( $key, $pending, self::FLOW_TTL ) ) {
                    HMDIA_Registration_OTP::delete_flow( $token );
                    return new WP_Error( 'email_enrollment_save', __( 'The verification request could not be saved. Please try again.', 'hmdia-login-registration' ) );
                }
                if ( $active ) {
                    HMDIA_Registration_OTP::delete_flow( $state['flow'] );
                }
            }
            return array(
                'verification_required' => true,
                'message' => sprintf( /* translators: %s: masked email address. */
                    __( 'Enter the verification code sent to %s to enable Email OTP.', 'hmdia-login-registration' ),
                    HMDIA_Registration_OTP::mask_email( $user->user_email )
                ),
            );
        }

        if ( ! $active ) {
            return new WP_Error( 'email_enrollment_expired', __( 'The verification request expired. Close this dialog and request a new code.', 'hmdia-login-registration' ) );
        }
        $budget = HMDIA_Registration_Request_Limiter::allow( 'email_2fa_enrollment_attempts', $user->ID, 12, 15 * MINUTE_IN_SECONDS );
        if ( is_wp_error( $budget ) ) {
            return $budget;
        }
        $flow = HMDIA_Registration_OTP::verify( $state['flow'], $code );
        if ( is_wp_error( $flow ) ) {
            return $flow;
        }
        if ( ! is_array( $flow ) || 'email_2fa_enrollment' !== ( $flow['purpose'] ?? '' ) || $user->ID !== (int) ( $flow['user_id'] ?? 0 ) ) {
            return new WP_Error( 'email_enrollment_invalid', __( 'The verification request is no longer valid. Request a new code.', 'hmdia-login-registration' ) );
        }

        HMDIA_Registration_Compatibility::delete_transient( $key );
        HMDIA_Registration_OTP::delete_flow( $state['flow'] );
        // Invalidate password-only sessions before changing the enrollment flag.
        $sessions->destroy_all();
        if ( $sessions->get_all() ) {
            return new WP_Error( 'email_enrollment_sessions', __( 'Existing sessions could not be closed. Sign in again to retry setup.', 'hmdia-login-registration' ) );
        }
        return true;
    }

    public function ajax_2fa_method_preference() {
        $this->verify_profile_ajax( true, true );
        HMDIA_Registration_Security::require_post_shape( array( 'method', 'enabled', 'enrollment_code' ) );
        $method = HMDIA_Registration_Security::post_scalar( 'method', 16 );
        $value = HMDIA_Registration_Security::post_scalar( 'enabled', 8 );
        if ( 'email' !== $method || ! in_array( $value, array( '0', '1', '' ), true ) ) { self::send_result( new WP_Error( 'two_factor_invalid', __( 'Choose a valid Email OTP preference.', 'hmdia-login-registration' ) ) ); }
        $enabled = '1' === $value;
        $id = get_current_user_id();
        $code = HMDIA_Registration_Security::post_scalar( 'enrollment_code', 8 );
        $result = self::with_profile_security_lock( $id, static function () use ( $id, $enabled, $code ) {
            $user = get_user_by( 'id', $id );
            if ( ! ( $user instanceof WP_User ) || ! self::email_method_enabled() || ! is_email( $user->user_email ) ) { return new WP_Error( 'email_2fa_unavailable', __( 'Email OTP is not available for this account.', 'hmdia-login-registration' ) ); }
            $other_methods = array_merge( array_diff( self::active_primary_methods( $id ), array( 'email' ) ), self::legacy_premium_methods( $id ) );
            if ( $enabled && '1' !== (string) get_user_meta( $id, self::META_USER_EMAIL_ENABLED, true ) && count( $other_methods ) >= 2 ) {
                return new WP_Error( 'two_factor_limit', __( 'You can configure at most two two-factor methods. Disable one of your enrolled methods before enabling Email OTP.', 'hmdia-login-registration' ) );
            }
            if ( ! $enabled && self::role_requires_2fa( $user ) && ! self::user_totp_active( $id ) ) { return new WP_Error( 'two_factor_required', __( 'Your role requires two-factor authentication. Keep an active verification method.', 'hmdia-login-registration' ) ); }
            $previous = get_user_meta( $id, self::META_USER_EMAIL_ENABLED, true );
            $new_enrollment = $enabled && '1' !== (string) $previous;
            if ( $new_enrollment ) {
                $proof = self::confirm_email_enrollment( $user, $code );
                if ( true !== $proof ) {
                    return $proof;
                }
            }
            if ( ! update_user_meta( $id, self::META_USER_EMAIL_ENABLED, $enabled ? '1' : '0' ) && ( $enabled ? '1' : '0' ) !== (string) get_user_meta( $id, self::META_USER_EMAIL_ENABLED, true ) ) { return new WP_Error( 'two_factor_save_failed', __( 'The security preference could not be saved. Please try again.', 'hmdia-login-registration' ) ); }
            $overall = self::sync_user_2fa_enabled( $id );
            if ( is_wp_error( $overall ) ) {
                if ( '' === $previous ) { delete_user_meta( $id, self::META_USER_EMAIL_ENABLED ); }
                else { update_user_meta( $id, self::META_USER_EMAIL_ENABLED, $previous ); }
                return $overall;
            }
            if ( $new_enrollment ) {
                return array(
                    'enabled' => true,
                    'overall' => $overall,
                    'redirect' => wp_login_url(),
                    'message' => __( 'Email OTP is enabled. Sign in again to continue.', 'hmdia-login-registration' ),
                );
            }
            return array( 'enabled' => $enabled, 'overall' => $overall, 'recovery_available' => (bool) self::active_primary_methods( $id ) );
        } );
        if ( is_array( $result ) && ! empty( $result['redirect'] ) ) {
            wp_clear_auth_cookie();
            wp_set_current_user( 0 );
        }
        self::send_result( $result );
    }

    public function ajax_2fa_preference() {
        $this->verify_profile_ajax( true, true );
        HMDIA_Registration_Security::require_post_shape( array( 'enabled' ) );
        $value = HMDIA_Registration_Security::post_scalar( 'enabled', 8 );
        if ( ! in_array( $value, array( '0', '1', '' ), true ) ) { self::send_result( new WP_Error( 'two_factor_invalid', __( 'Choose a valid two-factor preference.', 'hmdia-login-registration' ) ) ); }
        $id = get_current_user_id();
        $result = self::with_profile_security_lock( $id, static function () use ( $id, $value ) {
            $user = get_user_by( 'id', $id );
            if ( ! ( $user instanceof WP_User ) || ! self::two_factor_enabled() ) { return new WP_Error( 'two_factor_unavailable', __( 'Two-factor authentication is not enabled on this site.', 'hmdia-login-registration' ) ); }
            $enabled = self::role_requires_2fa( $user ) || '1' === $value;
            if ( $enabled && ! self::role_requires_2fa( $user ) && ! self::can_complete_2fa( $user ) ) { return new WP_Error( 'two_factor_not_configured', __( 'Set up a verification method before enabling two-factor authentication.', 'hmdia-login-registration' ) ); }
            if ( ! update_user_meta( $id, self::META_USER_2FA_ENABLED, $enabled ? '1' : '0' ) && ( $enabled ? '1' : '0' ) !== (string) get_user_meta( $id, self::META_USER_2FA_ENABLED, true ) ) { return new WP_Error( 'two_factor_save_failed', __( 'The security preference could not be saved. Please try again.', 'hmdia-login-registration' ) ); }
            return array( 'enabled' => $enabled );
        } );
        self::send_result( $result );
    }

    private static function normalized_recovery_code( $code ) { return is_scalar( $code ) ? strtoupper( preg_replace( '/[^A-Z0-9]/i', '', (string) $code ) ) : ''; }

    public static function generate_recovery_codes( $user_id, $count = 8 ) {
        $user_id = absint( $user_id );
        return HMDIA_Registration_Security::with_lock( '2fa_recovery|' . $user_id, static function () use ( $user_id, $count ) {
            $plain = array();
            $hashed = array();
            for ( $i = 0; $i < min( 16, max( 1, absint( $count ) ) ); $i++ ) {
                $code = implode( '-', str_split( strtoupper( bin2hex( random_bytes( 8 ) ) ), 4 ) );
                $plain[] = $code;
                $hashed[] = wp_hash_password( self::normalized_recovery_code( $code ) );
            }
            if ( ! update_user_meta( $user_id, self::META_RECOVERY_CODES, $hashed ) ) { return new WP_Error( 'recovery_save_failed', __( 'The recovery codes could not be saved. Please try again.', 'hmdia-login-registration' ) ); }
            return $plain;
        } );
    }

    public static function verify_recovery_code( $user_id, $code ) {
        $user_id = absint( $user_id );
        $normalized = self::normalized_recovery_code( $code );
        if ( ! $user_id || strlen( $normalized ) < 8 || strlen( $normalized ) > 128 ) { return false; }
        return HMDIA_Registration_Security::with_lock( '2fa_recovery|' . $user_id, static function () use ( $user_id, $normalized ) {
            wp_cache_delete( $user_id, 'user_meta' );
            $codes = get_user_meta( $user_id, self::META_RECOVERY_CODES, true );
            if ( ! is_array( $codes ) ) { return false; }
            foreach ( $codes as $index => $hash ) {
                if ( is_string( $hash ) && wp_check_password( $normalized, $hash ) ) {
                    unset( $codes[ $index ] );
                    return (bool) update_user_meta( $user_id, self::META_RECOVERY_CODES, array_values( $codes ) );
                }
            }
            return false;
        } );
    }

    public function ajax_recovery_regenerate() {
        $this->verify_profile_ajax();
        $id = get_current_user_id();
        $result = self::with_profile_security_lock( $id, static function () use ( $id ) {
            // Existing recovery remains usable after Pro is removed; generating new
            // backup codes requires a primary method usable on this installation.
            if ( ! self::active_primary_methods( $id ) ) { return new WP_Error( 'recovery_requires_method', __( 'Set up a verification method before generating recovery codes.', 'hmdia-login-registration' ) ); }
            $codes = self::generate_recovery_codes( $id );
            return is_wp_error( $codes ) ? $codes : array( 'recovery_codes' => $codes, 'message' => __( 'New recovery codes generated.', 'hmdia-login-registration' ) );
        } );
        self::send_result( $result );
    }

    public function save_profile_2fa_preference( $user_id ) {
        if ( ! self::two_factor_enabled() || ! current_user_can( 'edit_user', $user_id ) ) { return; }
        // The WordPress profile-update controller authorizes its form before this hook.
        self::with_profile_security_lock( $user_id, static function () use ( $user_id ) {
            $user = get_user_by( 'id', $user_id );
            if ( $user instanceof WP_User && self::role_requires_2fa( $user ) ) { update_user_meta( $user_id, self::META_USER_2FA_ENABLED, '1' ); }
        } );
    }

    public function ajax_admin_reset() {
        $this->verify_profile_ajax();
        HMDIA_Registration_Security::require_post_shape( array( 'user_id' ) );
        $id = HMDIA_Registration_Security::request_positive_id( array( 'user_id' => HMDIA_Registration_Security::post_scalar( 'user_id', 20 ) ), 'user_id' );
        if ( ! $id || ! ( get_user_by( 'id', $id ) instanceof WP_User ) || $id === get_current_user_id() || ! current_user_can( 'edit_user', $id ) || ( is_multisite() && ! is_user_member_of_blog( $id, get_current_blog_id() ) && ! is_super_admin( $id ) ) ) { self::send_result( new WP_Error( 'security_reset_denied', __( 'You are not allowed to reset this user’s security methods.', 'hmdia-login-registration' ), array( 'status' => 403 ) ) ); }
        $result = self::with_profile_security_lock( $id, static function () use ( $id ) {
            if ( self::stored_premium_credentials( $id ) ) { return new WP_Error( 'premium_security_reset', __( 'Activate HMDIA Pro to manage this user’s other enrolled security methods.', 'hmdia-login-registration' ) ); }
            delete_user_meta( $id, self::META_USER_EMAIL_ENABLED );
            delete_user_meta( $id, self::META_TOTP_SECRET );
            delete_user_meta( $id, self::META_TOTP_LAST_COUNTER );
            delete_user_meta( $id, self::META_USER_TOTP_ENABLED );
            delete_user_meta( $id, self::META_RECOVERY_CODES );
            delete_user_meta( $id, self::META_GRACE_STARTED );
            update_user_meta( $id, self::META_USER_2FA_ENABLED, '0' );
            return array( 'message' => __( 'Two-factor methods and recovery codes reset.', 'hmdia-login-registration' ) );
        } );
        self::send_result( $result );
    }

    private function config() {
        return array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'sav_frontend' ), 'profileNonce' => wp_create_nonce( 'sav_strong_auth_profile' ), 'strings' => array(
            'email' => __( 'Email OTP', 'hmdia-login-registration' ), 'totp' => __( 'Authenticator app', 'hmdia-login-registration' ), 'totpCode' => __( 'Authenticator code', 'hmdia-login-registration' ), 'recovery' => __( 'Recovery code', 'hmdia-login-registration' ), 'verify' => __( 'Verify', 'hmdia-login-registration' ), 'working' => __( 'Please wait…', 'hmdia-login-registration' ),
            'generic' => __( 'Something went wrong. Please try again.', 'hmdia-login-registration' ), 'savedCodes' => __( 'Save these recovery codes now. They will not be shown again.', 'hmdia-login-registration' ), 'confirmRecovery' => __( 'Generate new recovery codes? Existing unused recovery codes will stop working.', 'hmdia-login-registration' ),
            'confirmReset' => __( 'Reset this user’s two-factor methods and recovery codes?', 'hmdia-login-registration' ), 'reauthTitle' => __( 'Confirm your identity', 'hmdia-login-registration' ), 'reauthPassword' => __( 'Current password', 'hmdia-login-registration' ), 'reauthCode' => __( 'Email OTP', 'hmdia-login-registration' ), 'verifyEmail' => __( 'Verify your email', 'hmdia-login-registration' ), 'confirm' => __( 'Confirm', 'hmdia-login-registration' ), 'cancel' => __( 'Cancel', 'hmdia-login-registration' ), 'enabled' => __( 'Enabled', 'hmdia-login-registration' ), 'disabled' => __( 'Disabled', 'hmdia-login-registration' ),
            'totpSetupTitle' => __( 'Set up Authenticator app', 'hmdia-login-registration' ),
            'totpSetupStatus' => __( 'Set up', 'hmdia-login-registration' ),
            'totpSetupDescription' => __( 'Scan the QR code or enter the setup key in your app. Then enter the six-digit code from the app.', 'hmdia-login-registration' ),
            'totpSetupKey' => __( 'Setup key', 'hmdia-login-registration' ),
            'totpDisable' => __( 'Remove Authenticator app from this account?', 'hmdia-login-registration' ),
            'emailDisable' => __( 'Remove Email OTP from this account’s two-factor methods?', 'hmdia-login-registration' ),
            'totpInvalidFormat' => __( 'Enter a six-digit code.', 'hmdia-login-registration' ),
            /* translators: %d: number of unused recovery codes. */
            'recoveryRemaining' => __( '%d recovery codes remaining.', 'hmdia-login-registration' ),
            'regenerateRecovery' => __( 'Regenerate recovery codes', 'hmdia-login-registration' ),
        ) );
    }

    private function enqueue_assets( $profile = true ) {
        hmdia_registration_enqueue_browser_compat();
        $version = HMDIA_REGISTRATION_VERSION;
        $js = 'assets/js/email-two-factor.js';
        $css = 'assets/css/email-two-factor.css';
        $dependencies = array( 'hmdia-registration-browser-compat' );
        if ( $profile && self::totp_method_enabled() ) {
            if ( is_admin() ) {
                HMDIA_Registration_Authenticator_Card::register_qr();
                $dependencies[] = HMDIA_Registration_Authenticator_Card::QR_SCRIPT;
            } else {
                HMDIA_Registration_Authenticator_Card::enqueue();
                $dependencies[] = HMDIA_Registration_Authenticator_Card::SCRIPT;
            }
        }
        wp_enqueue_script( 'hmdia-registration-email-two-factor', HMDIA_REGISTRATION_URL . $js, $dependencies, $version . '.' . substr( hash_file( 'sha256', HMDIA_REGISTRATION_DIR . $js ), 0, 12 ), true );
        wp_localize_script( 'hmdia-registration-email-two-factor', 'HMDIA_Registration_Email_2FA', $this->config() );
        wp_enqueue_style( 'hmdia-registration-email-two-factor', HMDIA_REGISTRATION_URL . $css, array(), $version . '.' . substr( hash_file( 'sha256', HMDIA_REGISTRATION_DIR . $css ), 0, 12 ) );
        if ( $profile && ! is_admin() ) {
            HMDIA_Registration_Account_Security_View::enqueue();
        }
    }
    public function enqueue_profile_assets() { $this->enqueue_assets(); }
    public function profile_assets( $hook ) { if ( in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) && self::two_factor_enabled() ) { $this->enqueue_assets(); } }
    public function native_login_assets() { if ( self::two_factor_enabled() ) { $this->enqueue_assets( false ); } }
    public function register_shortcodes() { add_shortcode( 'sav_account_security', array( $this, 'shortcode_security' ) ); }
    public function frontend_security_assets() {
        if ( ! self::two_factor_enabled() || ! is_singular() ) { return; }
        $post = get_post();
        if ( $post instanceof WP_Post && self::has_account_shortcode( $post->post_content, 'sav_account_security' ) ) { $this->enqueue_assets(); }
    }
    public function shortcode_security() {
        if ( ! is_user_logged_in() ) { return '<p>' . esc_html__( 'Sign in to manage your two-factor authentication.', 'hmdia-login-registration' ) . '</p>'; }
        if ( ! self::two_factor_enabled() ) { return ''; }
        $this->enqueue_assets();
        ob_start();
        echo '<div class="ui-account-security-shortcode">';
        $this->profile_ui( wp_get_current_user() );
        echo '</div>';
        return ob_get_clean();
    }

    private static function native_login_flow_state() {
        $token = HMDIA_Registration_Security::get_token_alias( array( 'hmdia_registration_native_2fa_flow', 'sav_native_2fa_flow' ), 20, 128, true );
        $flow = self::get_2fa_flow( $token );
        if ( ! $flow ) { return false; }
        $user = self::flow_user( $flow );
        if ( is_wp_error( $user ) ) { return false; }
        $methods = array_values( array_intersect( (array) $flow['methods'], self::enrolled_methods( $user ) ) );
        return $methods ? array( 'token' => $token, 'methods' => $methods ) : false;
    }
    public function native_login_body_class( $classes, $action ) { if ( 'login' === (string) $action && self::native_login_flow_state() ) { $classes[] = 'hmdia-email-2fa-step'; } return $classes; }
    public function native_login_fields() {
        $state = self::native_login_flow_state();
        if ( ! $state ) { return; }
        ?>
        <div class="hmdia-email-2fa-native" data-ui-native-2fa-challenge data-flow-token="<?php echo esc_attr( $state['token'] ); ?>" data-methods="<?php echo esc_attr( implode( ',', $state['methods'] ) ); ?>">
            <h2><?php esc_html_e( 'Verify your identity', 'hmdia-login-registration' ); ?></h2>
            <p><?php esc_html_e( 'Complete one more security step to sign in.', 'hmdia-login-registration' ); ?></p>
            <div data-ui-native-2fa-methods></div>
            <div data-ui-native-2fa-code-wrap hidden><label for="hmdia-email-2fa-code"><span data-ui-native-2fa-code-label><?php esc_html_e( 'Email OTP', 'hmdia-login-registration' ); ?></span><input type="text" id="hmdia-email-2fa-code" data-ui-native-2fa-code inputmode="numeric" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="128"></label><button type="button" class="button button-primary button-large" data-ui-native-2fa-verify><?php esc_html_e( 'Verify', 'hmdia-login-registration' ); ?></button></div>
            <p class="hmdia-email-2fa-message" data-ui-native-2fa-status role="status" aria-live="polite" hidden></p>
            <div class="hmdia-email-2fa-actions"><button type="button" class="button-link" data-ui-native-2fa-resend hidden><?php esc_html_e( 'Resend Email OTP', 'hmdia-login-registration' ); ?></button><button type="button" class="button-link" data-ui-native-2fa-change hidden><?php esc_html_e( 'Use another method', 'hmdia-login-registration' ); ?></button></div>
            <p><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Back to sign in', 'hmdia-login-registration' ); ?></a></p>
        </div>
        <?php
    }

    /** The free provider resets only the Email OTP methods it can manage. */
    public static function admin_reset_ui_config( $profile_user ) {
        if ( ! ( $profile_user instanceof WP_User ) || ! self::two_factor_enabled() || get_current_user_id() === (int) $profile_user->ID
            || ! current_user_can( 'edit_user', $profile_user->ID ) || self::stored_premium_credentials( $profile_user->ID )
            || ( ! self::user_email_active( $profile_user->ID ) && ! self::user_has_totp( $profile_user->ID ) && ! self::recovery_codes_remaining( $profile_user->ID ) ) ) {
            return array();
        }
        return array(
            'nonce'   => wp_create_nonce( 'sav_strong_auth_profile' ),
            'label'   => __( 'Reset 2FA & recovery codes', 'hmdia-login-registration' ),
            'confirm' => __( 'Reset this user’s two-factor methods and recovery codes? They will need to set up security again. This cannot be undone.', 'hmdia-login-registration' ),
        );
    }

    public function profile_ui( $profile_user ) {
        if ( ! ( $profile_user instanceof WP_User ) || ! self::two_factor_enabled() ) { return; }
        $own = get_current_user_id() === $profile_user->ID;
        if ( ! $own && ! current_user_can( 'edit_user', $profile_user->ID ) ) { return; }
        $security_view = $own && ! is_admin();
        $active = self::user_email_active( $profile_user->ID );
        $totp_active = self::user_totp_active( $profile_user->ID );
        $required = self::role_requires_2fa( $profile_user );
        $email_only = self::email_method_enabled() && ! self::totp_method_enabled() && ! self::passkey_2fa_method_enabled() && ! self::sms_method_enabled();
        $email_checked = $active && ( ! $email_only || $required || self::user_opted_in( $profile_user->ID ) );
        $legacy = self::legacy_premium_enrollment( $profile_user->ID );
        $recovery = self::recovery_codes_remaining( $profile_user->ID );
        ?>
        <h2><?php esc_html_e( 'HMDIA Account Security', 'hmdia-login-registration' ); ?></h2>
        <div id="ui-account-security" class="hmdia-email-2fa-profile ui-profile-security<?php if ( $security_view ) : ?> hmdia-account-security-view<?php endif; ?>" data-hmdia-email-2fa-profile<?php if ( ! $own ) : ?> data-ui-admin-user-id="<?php echo esc_attr( $profile_user->ID ); ?>"<?php elseif ( $security_view ) : ?> data-hmdia-2fa-account-nonce="<?php echo esc_attr( wp_create_nonce( 'sav_strong_auth_account' ) ); ?>"<?php endif; ?>>
            <?php if ( $legacy ) : ?><p class="hmdia-email-2fa-notice"><?php esc_html_e( 'Other enrolled security methods are preserved. Activate HMDIA Pro to use or manage them. Existing recovery codes remain available.', 'hmdia-login-registration' ); ?></p><?php endif; ?>
            <?php if ( ! $own ) : ?>
                <p><?php echo esc_html( sprintf( /* translators: 1: Email OTP status, 2: authenticator app status, 3: number of recovery codes. */ __( 'Email OTP: %1$s · Authenticator app: %2$s · Recovery codes: %3$d', 'hmdia-login-registration' ), $active ? __( 'Enabled', 'hmdia-login-registration' ) : __( 'Disabled', 'hmdia-login-registration' ), $totp_active ? __( 'Enabled', 'hmdia-login-registration' ) : __( 'Disabled', 'hmdia-login-registration' ), $recovery ) ); ?></p>
                <?php if ( ! self::stored_premium_credentials( $profile_user->ID ) ) : ?><button type="button" class="button ui-account-button danger" data-ui-admin-reset-auth><?php esc_html_e( 'Reset 2FA & recovery codes', 'hmdia-login-registration' ); ?></button><?php endif; ?>
            <?php else : ?>
                <?php if ( $security_view ) : $section_id = wp_unique_id( 'hmdia-security-two-factor-' ); ?>
                    <section class="hmdia-security-two-factor" aria-labelledby="<?php echo esc_attr( $section_id ); ?>">
                    <?php HMDIA_Registration_Account_Security_View::two_factor_header( $section_id, self::user_opted_in( $profile_user->ID ), $required ); ?>
                <?php endif; ?>
                <?php if ( $required && ! self::can_complete_2fa( $profile_user ) && ! $legacy ) : ?>
                    <p class="hmdia-email-2fa-notice" data-ui-2fa-enrollment-notice>
                        <?php
                        if ( HMDIA_Registration_Settings::get_saved( 'two_factor_no_enrollment_deadline' ) ) {
                            esc_html_e( 'Set up two-factor authentication when you’re ready. There is no enrollment deadline.', 'hmdia-login-registration' );
                        } elseif ( self::user_must_enroll( $profile_user ) ) {
                            esc_html_e( 'Your role requires two-factor authentication. Set up a verification method to restore normal account access.', 'hmdia-login-registration' );
                        } else {
                            esc_html_e( 'Your role requires two-factor authentication. Set up a verification method before your enrollment grace period ends.', 'hmdia-login-registration' );
                        }
                        ?>
                    </p>
                <?php endif; ?>
                <?php if ( ! $security_view && ! $email_only ) : ?>
                    <div class="ui-security-row ui-security-main-toggle"><div><strong><?php esc_html_e( 'Two-factor authentication', 'hmdia-login-registration' ); ?></strong><p><?php esc_html_e( 'Require a second step after password sign-in.', 'hmdia-login-registration' ); ?></p></div><label class="hmdia-email-2fa-switch"><span><?php esc_html_e( 'Enabled', 'hmdia-login-registration' ); ?></span><span class="ui-switch"><input type="checkbox" data-ui-2fa-preference <?php checked( self::user_opted_in( $profile_user->ID ) || $required ); ?> <?php disabled( $required ); ?>><i></i></span></label></div>
                <?php endif; ?>
                <?php if ( self::email_method_enabled() && $security_view ) : ?>
                    <div class="ui-security-card" data-ui-email-card>
                        <div class="ui-security-card-head">
                            <div>
                                <strong class="ui-security-title"><?php HMDIA_Registration_Account_Security_View::shield_icon(); ?><span><?php esc_html_e( 'Email OTP', 'hmdia-login-registration' ); ?></span></strong>
                                <p><?php echo esc_html( sprintf( /* translators: %s: masked account email address. */ __( 'Receive a one-time code at %s.', 'hmdia-login-registration' ), HMDIA_Registration_OTP::mask_email( $profile_user->user_email ) ) ); ?></p>
                            </div>
                            <div class="ui-security-card-tools">
                                <?php if ( $active ) : ?><span class="ui-security-status is-on"><?php esc_html_e( 'Set up', 'hmdia-login-registration' ); ?></span><?php endif; ?>
                                <?php HMDIA_Registration_Account_Security_View::email_method_action( $active, is_email( $profile_user->user_email ) ); ?>
                            </div>
                        </div>
                    </div>
                <?php elseif ( self::email_method_enabled() ) : ?>
                    <div class="ui-security-card"><div class="ui-security-card-head"><div><strong><?php esc_html_e( 'Email OTP', 'hmdia-login-registration' ); ?></strong><p><?php echo esc_html( sprintf( /* translators: %s: masked account email address. */ __( 'Receive a one-time code at %s.', 'hmdia-login-registration' ), HMDIA_Registration_OTP::mask_email( $profile_user->user_email ) ) ); ?></p></div><label class="hmdia-email-2fa-switch"><span><?php esc_html_e( 'Active', 'hmdia-login-registration' ); ?></span><span class="ui-switch"><input type="checkbox" data-ui-method-toggle data-ui-method="email" <?php checked( $email_checked ); ?> <?php disabled( ! is_email( $profile_user->user_email ) ); ?>><i></i></span></label></div></div>
                <?php endif; ?>
                <?php if ( self::totp_method_enabled() && $security_view ) : ?>
                    <?php HMDIA_Registration_Authenticator_Card::render( self::user_has_totp( $profile_user->ID ), $totp_active, false, true ); ?>
                <?php elseif ( self::totp_method_enabled() ) : ?>
                    <div class="ui-security-card">
                        <strong><?php esc_html_e( 'Authenticator app', 'hmdia-login-registration' ); ?></strong>
                        <p><?php esc_html_e( 'Use a code from your authenticator app when signing in.', 'hmdia-login-registration' ); ?></p>
                        <button type="button" class="button button-primary ui-account-button primary" data-ui-totp-begin <?php if ( $totp_active ) { echo 'hidden'; } ?>><?php esc_html_e( 'Set up Authenticator app', 'hmdia-login-registration' ); ?></button>
                        <button type="button" class="button ui-account-button secondary" data-ui-totp-disable <?php if ( ! $totp_active ) { echo 'hidden'; } ?>><?php esc_html_e( 'Remove Authenticator app', 'hmdia-login-registration' ); ?></button>
                    </div>
                <?php endif; ?>
                <div class="ui-security-card" data-ui-recovery-card>
                    <div class="ui-security-card-head">
                        <div>
                            <strong class="ui-security-title"><?php if ( $security_view ) { HMDIA_Registration_Account_Security_View::recovery_icon(); } ?><span><?php esc_html_e( 'Recovery codes', 'hmdia-login-registration' ); ?></span></strong>
                            <?php if ( $security_view ) : ?><p><?php esc_html_e( 'Use a recovery code if you lose access to your verification method.', 'hmdia-login-registration' ); ?></p><?php endif; ?>
                        </div>
                        <p data-ui-recovery-count><?php echo esc_html( sprintf( /* translators: %d: number of unused recovery codes. */ __( '%d recovery codes remaining.', 'hmdia-login-registration' ), $recovery ) ); ?></p>
                    </div>
                    <button type="button" class="button ui-account-button secondary" data-ui-recovery-regenerate <?php disabled( ! $active && ! $totp_active ); ?>><?php echo esc_html( $recovery ? __( 'Regenerate recovery codes', 'hmdia-login-registration' ) : __( 'Generate recovery codes', 'hmdia-login-registration' ) ); ?></button>
                    <div class="ui-recovery-codes" data-ui-recovery-codes hidden></div>
                </div>
                <?php if ( $security_view ) : ?></section><?php endif; ?>
            <?php endif; ?>
            <p class="hmdia-email-2fa-message" data-hmdia-email-2fa-status role="status" aria-live="polite" hidden></p>
        </div>
        <?php
    }
}
