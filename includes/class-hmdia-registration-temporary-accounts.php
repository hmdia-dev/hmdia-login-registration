<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Keep marked temporary accounts contained even when their Pro provider is unavailable. */
final class HMDIA_Registration_Temporary_Accounts {
    const API_VERSION = 1;

    public static function bootstrap() {
        add_filter( 'authenticate', array( __CLASS__, 'block_regular_signin' ), PHP_INT_MAX );
        add_filter( 'allow_password_reset', array( __CLASS__, 'block_account_recovery' ), PHP_INT_MAX, 2 );
        add_filter( 'wp_is_application_passwords_available_for_user', array( __CLASS__, 'block_application_passwords' ), PHP_INT_MAX, 2 );
        add_filter( 'determine_current_user', array( __CLASS__, 'filter_current_user' ), PHP_INT_MAX );
        add_filter( 'send_auth_cookies', array( __CLASS__, 'filter_auth_cookies' ), PHP_INT_MAX, 4 );
        add_filter( 'map_meta_cap', array( __CLASS__, 'filter_capabilities' ), PHP_INT_MAX, 3 );
    }

    public static function is_temporary( $user_id ) {
        return $user_id && '1' === (string) get_user_meta( $user_id, 'sav_temporary_access', true );
    }

    /** Check whether this account may hold a session under its current temporary grant. */
    public static function session_allowed( $user_id ) {
        return ! self::is_temporary( $user_id ) ||
            ( is_callable( array( 'HMDIA_Login_Pro_Temporary_Access', 'can_use_marked_account' ) )
                && HMDIA_Login_Pro_Temporary_Access::can_use_marked_account( $user_id ) );
    }

    public static function block_regular_signin( $user ) {
        if ( $user instanceof WP_User && self::is_temporary( $user->ID ) ) {
            return new WP_Error( 'hmdia_registration_temporary_signin', __( 'Sign in with your temporary access link.', 'hmdia-login-registration' ) );
        }
        return $user;
    }

    public static function block_account_recovery( $allowed, $user_id ) {
        return self::is_temporary( $user_id ) ? false : $allowed;
    }

    public static function block_application_passwords( $allowed, $user ) {
        return $user instanceof WP_User && self::is_temporary( $user->ID ) ? false : $allowed;
    }

    public static function filter_current_user( $user_id ) {
        return self::session_allowed( $user_id ) ? $user_id : 0;
    }

    public static function filter_auth_cookies( $send, $expire = 0, $expiration = 0, $user_id = 0 ) {
        // Some plugins call this filter without WordPress's cookie context.
        if ( func_num_args() < 4 ) {
            return $send;
        }
        return $send && self::session_allowed( $user_id );
    }

    public static function filter_capabilities( $caps, $requested, $user_id ) {
        return self::session_allowed( $user_id ) ? $caps : array( 'do_not_allow' );
    }
}
