<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Authenticated encryption for site-owned secrets stored in wp_options. */
final class HMDIA_Registration_Secrets {
    const PREFIX = 'hmdia:gcm:v1:';

    public static function bootstrap() {
        add_action( 'admin_init', array( __CLASS__, 'migrate_legacy' ) );
        add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
    }

    public static function migrate_legacy() {
        if ( ! current_user_can( 'manage_options' ) || get_option( 'hmdia_registration_secrets_migration_20043' ) ) { return; }
        $stored = get_option( 'hmdia_registration_settings', array() );
        $encrypted = self::encrypt_settings( is_array( $stored ) ? $stored : array() );
        if ( is_wp_error( $encrypted ) ) { return; }
        if ( $encrypted !== $stored ) { update_option( 'hmdia_registration_settings', $encrypted ); HMDIA_Registration_Settings::clear_cache(); }
        update_option( 'hmdia_registration_secrets_migration_20043', 1, false );
    }

    public static function notice() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || ! in_array( $screen->id, array( 'toplevel_page_hmdia-registration-settings', 'admin_page_hmdia-registration-setup-wizard' ), true ) ) {
            return;
        }
        if ( current_user_can( 'manage_options' ) && get_option( 'hmdia_secret_encryption_error' ) ) {
            echo '<div class="notice notice-error hmdia-registration-admin-notice"><p>' . esc_html__( 'HMDIA could not encrypt a secret. Existing credentials were preserved. Ask your host to enable OpenSSL with AES-256-GCM, then save your settings again.', 'hmdia-login-registration' ) . '</p></div>';
        }
    }

    private static function key() {
        return hash( 'sha256', wp_salt( 'auth' ) . '|hmdia-login-registration-secrets-v1', true );
    }

    public static function encrypt( $value ) {
        $value = (string) $value;
        if ( '' === $value || self::is_encrypted( $value ) ) {
            return $value;
        }
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            return self::encryption_error();
        }
        try {
            $iv = random_bytes( 12 );
        } catch ( Throwable $e ) {
            return self::encryption_error();
        }
        $tag = '';
        $cipher = openssl_encrypt( $value, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, 'hmdia-secret-v1' );
        if ( false === $cipher || 16 !== strlen( $tag ) ) {
            return self::encryption_error();
        }
        return self::PREFIX . base64_encode( $iv . $tag . $cipher );
    }

    public static function encryption_error() {
        update_option( 'hmdia_secret_encryption_error', 1, false );
        return new WP_Error( 'hmdia_secret_encryption', __( 'Secret values were not saved because secure encryption is unavailable. Ask your host to enable OpenSSL with AES-256-GCM, then try again.', 'hmdia-login-registration' ) );
    }

    public static function encrypt_settings( $settings, $keys = array( 'license_key', 'recaptcha_secret_key', 'turnstile_secret_key' ) ) {
        foreach ( $keys as $key ) {
            if ( ! isset( $settings[ $key ] ) || '' === (string) $settings[ $key ] ) {
                continue;
            }
            $encrypted = self::encrypt( (string) $settings[ $key ] );
            if ( is_wp_error( $encrypted ) ) {
                return $encrypted;
            }
            $settings[ $key ] = $encrypted;
        }
        delete_option( 'hmdia_secret_encryption_error' );
        return $settings;
    }

    public static function decrypt( $value ) {
        $value = (string) $value;
        if ( ! self::is_encrypted( $value ) ) {
            return $value;
        }
        if ( ! function_exists( 'openssl_decrypt' ) ) {
            return '';
        }
        $raw = base64_decode( substr( $value, strlen( self::PREFIX ) ), true );
        if ( false === $raw || strlen( $raw ) < 29 ) {
            return '';
        }
        $iv = substr( $raw, 0, 12 );
        $tag = substr( $raw, 12, 16 );
        $cipher = substr( $raw, 28 );
        $plain = openssl_decrypt( $cipher, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, 'hmdia-secret-v1' );
        return false === $plain ? '' : (string) $plain;
    }

    public static function is_encrypted( $value ) {
        return is_string( $value ) && 0 === strpos( $value, self::PREFIX );
    }
}
