<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Recent-authentication gate for account-security changes. */
final class HMDIA_Registration_Sensitive_Actions {
    const TTL = 10 * MINUTE_IN_SECONDS;

    public static function bootstrap() {
        add_action( 'wp_ajax_hmdia_registration_sensitive_auth_begin', array( __CLASS__, 'ajax_begin' ) );
        add_action( 'wp_ajax_hmdia_registration_sensitive_auth_confirm', array( __CLASS__, 'ajax_confirm' ) );
    }

    private static function verify_ajax_nonce() {
        $nonce = HMDIA_Registration_Security::nonce_value( 'nonce', true );
        if ( ! $nonce || ( ! wp_verify_nonce( $nonce, 'sav_strong_auth_profile' ) && ! wp_verify_nonce( $nonce, 'sav_account' ) ) ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        HMDIA_Registration_Security::require_post_shape( array( 'nonce', 'method', 'value', 'token' ) );

    }

    private static function session_key( $user_id ) {
        $token = function_exists( 'wp_get_session_token' ) ? wp_get_session_token() : '';
        if ( ! $user_id || ! $token ) {
            return '';
        }
        return 'hmdia_registration_recent_auth_' . substr( hash_hmac( 'sha256', absint( $user_id ) . '|' . $token, wp_salt( 'nonce' ) ), 0, 40 );
    }

    public static function mark_recent( $user_id = 0 ) {
        $user_id = $user_id ? absint( $user_id ) : get_current_user_id();
        $key = self::session_key( $user_id );
        if ( $key ) {
            HMDIA_Registration_Compatibility::set_transient( $key, array( 'user_id' => $user_id, 'verified' => time() ), self::TTL );
            return true;
        }
        return false;
    }

    public static function is_recent( $user_id = 0 ) {
        $user_id = $user_id ? absint( $user_id ) : get_current_user_id();
        $key = self::session_key( $user_id );
        return $key && false !== HMDIA_Registration_Compatibility::get_transient( $key );
    }

    public static function require_ajax( $message = '' ) {
        if ( self::is_recent() ) {
            return true;
        }
        wp_send_json_error(
            array(
                'code'    => 'reauth_required',
                'message' => $message ? $message : __( 'Confirm your identity before changing security settings.', 'hmdia-login-registration' ),
            ),
            403
        );
    }

    /** One shared failed-password budget for every account reauthentication route. */
    public static function check_password( $password, $user ) {
        if ( ! ( $user instanceof WP_User ) || ! $user->ID ) {
            return false;
        }
        $ip = HMDIA_Registration_Security::client_ip();
        foreach ( array( array( 'reauth_ip', $ip, 30 ), array( 'reauth_user', $user->ID, 10 ) ) as $budget ) {
            $allowed = HMDIA_Registration_Request_Limiter::allow( $budget[0], $budget[1], $budget[2], 15 * MINUTE_IN_SECONDS );
            if ( is_wp_error( $allowed ) ) {
                wp_send_json_error( array( 'message' => __( 'Too many password confirmation attempts. Please wait before trying again.', 'hmdia-login-registration' ), 'code' => 'reauth_limited' ), 429 );
            }
        }
        $password = (string) $password;
        $trimmed  = trim( $password );
        if ( '' === $password || ( ! wp_check_password( $password, $user->user_pass, $user->ID )
            && ( $password === $trimmed || '' === $trimmed || ! wp_check_password( $trimmed, $user->user_pass, $user->ID ) ) ) ) {
            return false;
        }
        HMDIA_Registration_Request_Limiter::reset( 'reauth_user', $user->ID );
        return true;
    }

    public static function ajax_begin() {
        self::verify_ajax_nonce();
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'Please sign in again.', 'hmdia-login-registration' ) ), 401 );
        }
        $user = wp_get_current_user();
        $has_password = ! get_user_meta( $user->ID, 'hmdia_registration_passwordless_account', true );
        if ( $has_password ) {
            wp_send_json_success( array( 'method' => 'password', 'message' => __( 'Enter your current password to continue.', 'hmdia-login-registration' ) ) );
        }
        if ( ! is_email( $user->user_email ) || ! class_exists( 'HMDIA_Registration_OTP' ) ) {
            wp_send_json_error( array( 'message' => __( 'A verification method is not available for this account.', 'hmdia-login-registration' ) ), 409 );
        }
        $token = HMDIA_Registration_OTP::create_flow( $user->ID, 'sensitive_action', false, array(), 10 * MINUTE_IN_SECONDS );
        $sent = HMDIA_Registration_OTP::send_code( $token, false );
        if ( is_wp_error( $sent ) ) {
            HMDIA_Registration_OTP::delete_flow( $token );
            wp_send_json_error( array( 'message' => $sent->get_error_message() ), 500 );
        }
        wp_send_json_success(
            array(
                'method'  => 'email',
                'token'   => $token,
                'email'   => HMDIA_Registration_OTP::mask_email( $user->user_email ),
                'message' => __( 'We sent a verification code to your email.', 'hmdia-login-registration' ),
            )
        );
    }

    public static function ajax_confirm() {
        self::verify_ajax_nonce();
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'Please sign in again.', 'hmdia-login-registration' ) ), 401 );
        }
        $user = wp_get_current_user();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_confirm() first calls verify_ajax_nonce() and checks the signed-in user; password/challenge verification follows.
        $method = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : '';
        if ( 'password' === $method ) {
            $password = HMDIA_Registration_Security::post_password( 'value' );
            if ( ! self::check_password( $password, $user ) ) {
                wp_send_json_error( array( 'message' => __( 'The current password is incorrect.', 'hmdia-login-registration' ) ), 403 );
            }
        } elseif ( 'email' === $method ) {
            $token = HMDIA_Registration_Security::post_token( 'token' );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_confirm() first calls verify_ajax_nonce() and checks the signed-in user; password/challenge verification follows.
            $code = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
            $verified = HMDIA_Registration_OTP::verify( $token, $code );
            if ( is_wp_error( $verified ) || ! is_array( $verified ) || 'sensitive_action' !== sanitize_key( $verified['purpose'] ) || absint( $verified['user_id'] ) !== $user->ID ) {
                wp_send_json_error( array( 'message' => is_wp_error( $verified ) ? $verified->get_error_message() : __( 'The verification code is not valid.', 'hmdia-login-registration' ) ), 403 );
            }
            HMDIA_Registration_OTP::delete_flow( $token );
        } else {
            wp_send_json_error( array( 'message' => __( 'Choose a valid verification method.', 'hmdia-login-registration' ) ), 400 );
        }
        self::mark_recent( $user->ID );
        wp_send_json_success( array( 'message' => __( 'Identity confirmed. You can continue.', 'hmdia-login-registration' ) ) );
    }
}
