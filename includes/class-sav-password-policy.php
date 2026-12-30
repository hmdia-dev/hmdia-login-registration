<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Password requirements shared by HMDIA and native WordPress password flows.
 */
final class HMDIA_Registration_Password_Policy {
    public function __construct() {
        add_action( 'user_profile_update_errors', array( $this, 'validate_profile_password' ), 20, 3 );
        add_action( 'validate_password_reset', array( $this, 'validate_reset_password' ), 20, 2 );
        add_filter( 'woocommerce_registration_errors', array( $this, 'validate_woocommerce_registration_password' ), 25, 3 );
    }

    public static function enabled() {
        // v1.9.303: the UI always uses a strength preset. Keep this method for
        // compatibility with callers that still ask whether the policy is active.
        return class_exists( 'HMDIA_Registration_Settings' );
    }

    public static function rules() {
        $preset = class_exists( 'HMDIA_Registration_Settings' ) ? sanitize_key( (string) HMDIA_Registration_Settings::get( 'password_policy_preset' ) ) : 'basic';
        $rules = array(
            'min_length' => 8,
            'uppercase'  => false,
            'lowercase'  => false,
            'number'     => false,
            'special'    => false,
            'repeated'   => false,
        );

        if ( 'balanced' === $preset ) {
            $rules = array( 'min_length' => 10, 'uppercase' => true, 'lowercase' => true, 'number' => true, 'special' => false, 'repeated' => false );
        } elseif ( 'strong' === $preset ) {
            $rules = array( 'min_length' => 12, 'uppercase' => true, 'lowercase' => true, 'number' => true, 'special' => true, 'repeated' => true );
        } elseif ( 'custom' === $preset ) {
            $rules = array(
                'min_length' => max( 8, min( 64, absint( HMDIA_Registration_Settings::get( 'password_policy_min_length' ) ) ) ),
                'uppercase'  => (bool) HMDIA_Registration_Settings::get( 'password_policy_require_uppercase' ),
                'lowercase'  => (bool) HMDIA_Registration_Settings::get( 'password_policy_require_lowercase' ),
                'number'     => (bool) HMDIA_Registration_Settings::get( 'password_policy_require_number' ),
                'special'    => (bool) HMDIA_Registration_Settings::get( 'password_policy_require_special' ),
                'repeated'   => (bool) HMDIA_Registration_Settings::get( 'password_policy_block_repeated' ),
            );
        }

        return $rules;
    }

    /** Describe the current rules in one sentence. */
    public static function hint() {
        $rules = self::rules();
        $needs = array_values( array_intersect_key(
            array(
                'uppercase' => __( 'an uppercase letter', 'hmdia-login-registration' ),
                'lowercase' => __( 'a lowercase letter', 'hmdia-login-registration' ),
                'number'    => __( 'a number', 'hmdia-login-registration' ),
                'special'   => __( 'a special character', 'hmdia-login-registration' ),
            ),
            array_filter( $rules )
        ) );
        if ( ! $needs ) {
            /* translators: %d: minimum password length. */
            return sprintf( __( 'At least %d characters', 'hmdia-login-registration' ), $rules['min_length'] );
        }
        /* translators: 1: minimum password length, 2: list of required character types. */
        return sprintf( __( 'At least %1$d characters, with %2$s', 'hmdia-login-registration' ), $rules['min_length'], wp_sprintf( '%l', $needs ) );
    }

    /**
     * Validate a password against the selected strength preset. Basic keeps
     * HMDIA's historical eight-character baseline.
     */
    public static function validate( $password ) {
        $password = (string) $password;
        if ( $password !== trim( $password ) ) {
            return new WP_Error( 'sav_password_whitespace', __( 'Remove whitespace from the beginning and end of the password.', 'hmdia-login-registration' ) );
        }
        $rules = self::rules();

        if ( strlen( $password ) < absint( $rules['min_length'] ) ) {
            return new WP_Error( 'sav_password_length', sprintf( /* translators: 1: absint rules min length. */ __( 'Use a password with at least %d characters.', 'hmdia-login-registration' ), absint( $rules['min_length'] ) ) );
        }
        if ( ! empty( $rules['uppercase'] ) && ! preg_match( '/[A-Z]/', $password ) ) {
            return new WP_Error( 'sav_password_uppercase', __( 'Add at least one uppercase letter to the password.', 'hmdia-login-registration' ) );
        }
        if ( ! empty( $rules['lowercase'] ) && ! preg_match( '/[a-z]/', $password ) ) {
            return new WP_Error( 'sav_password_lowercase', __( 'Add at least one lowercase letter to the password.', 'hmdia-login-registration' ) );
        }
        if ( ! empty( $rules['number'] ) && ! preg_match( '/\d/', $password ) ) {
            return new WP_Error( 'sav_password_number', __( 'Add at least one number to the password.', 'hmdia-login-registration' ) );
        }
        if ( ! empty( $rules['special'] ) && ! preg_match( '/[^A-Za-z0-9]/', $password ) ) {
            return new WP_Error( 'sav_password_special', __( 'Add at least one special character to the password.', 'hmdia-login-registration' ) );
        }
        if ( ! empty( $rules['repeated'] ) && preg_match( '/(.)\1\1/u', $password ) ) {
            return new WP_Error( 'sav_password_repeated', __( 'Avoid using the same character three or more times in a row.', 'hmdia-login-registration' ) );
        }
        return true;
    }

    private function add_validation_error( $errors, $password ) {
        if ( ! $errors instanceof WP_Error || '' === (string) $password ) {
            return;
        }
        $result = self::validate( $password );
        if ( is_wp_error( $result ) ) {
            $errors->add( $result->get_error_code(), $result->get_error_message() );
        }
    }

    public function validate_profile_password( $errors, $update, $user ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validation-only WordPress/WooCommerce hook; the surrounding profile or reset controller authorizes the request.
        if ( isset( $_POST['pass1'] ) && ! is_scalar( $_POST['pass1'] ) ) { // Shape only; WordPress/WooCommerce owns the surrounding request verification.
            $errors->add( 'sav_password_format', __( 'The password has an invalid format.', 'hmdia-login-registration' ) );
            return;
        }
        $password = HMDIA_Registration_Security::post_password( 'pass1' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password bytes must remain unchanged after one wp_unslash; scalar validation and WordPress password verification/policy provide the appropriate validation.
        $this->add_validation_error( $errors, $password );
    }

    public function validate_reset_password( $errors, $user ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validation-only WordPress/WooCommerce hook; the surrounding profile or reset controller authorizes the request.
        if ( isset( $_POST['pass1'] ) && ! is_scalar( $_POST['pass1'] ) ) { // Shape only; WordPress/WooCommerce owns the surrounding request verification.
            $errors->add( 'sav_password_format', __( 'The password has an invalid format.', 'hmdia-login-registration' ) );
            return;
        }
        $password = HMDIA_Registration_Security::post_password( 'pass1' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password bytes must remain unchanged after one wp_unslash; scalar validation and WordPress password verification/policy provide the appropriate validation.
        $this->add_validation_error( $errors, $password );
    }

    public function validate_woocommerce_registration_password( $errors, $username, $email ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validation-only WordPress/WooCommerce hook; the surrounding profile or reset controller authorizes the request.
        if ( isset( $_POST['password'] ) && ! is_scalar( $_POST['password'] ) ) { // Shape only; WordPress/WooCommerce owns the surrounding request verification.
            $errors->add( 'sav_password_format', __( 'The password has an invalid format.', 'hmdia-login-registration' ) );
            return $errors;
        }
        $password = HMDIA_Registration_Security::post_password( 'password' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password bytes must remain unchanged after one wp_unslash; scalar validation and WordPress password verification/policy provide the appropriate validation.
        $this->add_validation_error( $errors, $password );
        return $errors;
    }
}
