<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Settings portability using Core's sanitized, site-independent schema. */
final class HMDIA_Registration_Import_Export {
    private const MAX_FILE_BYTES = 2 * MB_IN_BYTES;
    private static $booted = false;

    public static function bootstrap() {
        if ( self::$booted ) {
            return;
        }
        self::$booted = true;
        // Core owns this action even when an older Pro add-on is still installed.
        add_action( 'admin_post_sav_export_settings', array( __CLASS__, 'export_settings' ), 5 );
    }

    public static function parse_import() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return new WP_Error( 'forbidden', __( 'You are not allowed to do this.', 'hmdia-login-registration' ) );
        }
        $nonce = HMDIA_Registration_Security::nonce_value( '_wpnonce', false );
        if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'sav_save_settings' ) ) {
            return new WP_Error( 'invalid_nonce', __( 'Security verification failed. Refresh the page and try again.', 'hmdia-login-registration' ) );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload transport; every field is validated before the temporary file is read.
        $file = isset( $_FILES['sav_settings_file'] ) && is_array( $_FILES['sav_settings_file'] ) ? $_FILES['sav_settings_file'] : array();
        if ( empty( $file ) ) {
            return new WP_Error( 'missing_file', __( 'Choose a JSON settings file to import.', 'hmdia-login-registration' ) );
        }
        if ( ! isset( $file['error'] ) || ! is_scalar( $file['error'] ) || ! ctype_digit( (string) $file['error'] ) ) {
            return new WP_Error( 'upload_failed', __( 'The settings file could not be uploaded.', 'hmdia-login-registration' ) );
        }
        $upload_error = (int) $file['error'];
        if ( UPLOAD_ERR_NO_FILE === $upload_error ) {
            return new WP_Error( 'missing_file', __( 'Choose a JSON settings file to import.', 'hmdia-login-registration' ) );
        }
        if ( UPLOAD_ERR_OK !== $upload_error ) {
            return new WP_Error( 'upload_failed', __( 'The settings file could not be uploaded.', 'hmdia-login-registration' ) );
        }
        if ( ! isset( $file['size'] ) || ! is_scalar( $file['size'] ) || ! ctype_digit( (string) $file['size'] ) || (int) $file['size'] <= 0 || (int) $file['size'] > self::MAX_FILE_BYTES ) {
            return new WP_Error( 'file_too_large', __( 'The settings file must be no larger than 2 MB.', 'hmdia-login-registration' ) );
        }
        $name = isset( $file['name'] ) && is_string( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
        if ( 'json' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
            return new WP_Error( 'invalid_type', __( 'Choose a valid .json settings file.', 'hmdia-login-registration' ) );
        }
        $temporary_path = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
        if ( '' === $temporary_path || ! is_uploaded_file( $temporary_path ) ) {
            return new WP_Error( 'upload_failed', __( 'The settings file could not be verified.', 'hmdia-login-registration' ) );
        }
        $raw = file_get_contents( $temporary_path, false, null, 0, self::MAX_FILE_BYTES + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( false === $raw ) {
            return new WP_Error( 'read_failed', __( 'The settings file could not be read.', 'hmdia-login-registration' ) );
        }
        if ( strlen( $raw ) > self::MAX_FILE_BYTES ) {
            return new WP_Error( 'file_too_large', __( 'The settings file must be no larger than 2 MB.', 'hmdia-login-registration' ) );
        }
        return HMDIA_Registration_Settings::decode_import_settings( $raw );
    }

    public static function export_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'hmdia-login-registration' ) );
        }
        $nonce = HMDIA_Registration_Security::nonce_value( '_wpnonce', false );
        if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'sav_export_settings' ) ) {
            wp_die( esc_html__( 'Security verification failed. Please go back and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }

        $payload = array(
            'format'         => 'hmdia-login-registration-settings',
            'schema_version' => 1,
            'plugin_version' => HMDIA_REGISTRATION_VERSION,
            'exported_at'    => gmdate( 'c' ),
            'settings'       => HMDIA_Registration_Settings::portable_settings(),
        );
        $pro_version = HMDIA_Registration_Features::pro_constant( 'VERSION' );
        if ( '' !== $pro_version ) {
            $payload['pro_version'] = $pro_version;
        }
        // Optional add-on settings remain separate from Core's portable values.
        $extensions = apply_filters( 'hmdia_registration_export_extensions', array(), $payload );
        if ( is_array( $extensions ) && ! empty( $extensions ) ) {
            $payload['extensions'] = $extensions;
        }
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        $json = wp_json_encode( $payload, $flags | JSON_PRETTY_PRINT );
        if ( false !== $json && strlen( $json ) > self::MAX_FILE_BYTES ) {
            $json = wp_json_encode( $payload, $flags );
        }
        if ( false === $json ) {
            wp_die( esc_html__( 'The settings export could not be created.', 'hmdia-login-registration' ) );
        }
        if ( strlen( $json ) > self::MAX_FILE_BYTES ) {
            wp_die( esc_html__( 'The settings export exceeds the 2 MB import limit. Reduce the size of the form content before exporting again.', 'hmdia-login-registration' ), '', array( 'response' => 413, 'back_link' => true ) );
        }

        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="hmdia-login-registration-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download generated by wp_json_encode().
        exit;
    }
}
