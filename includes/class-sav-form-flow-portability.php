<?php
/** Settings portability for registration and contact form steps and conditions. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class HMDIA_Registration_Form_Flow_Portability {
    const EXTENSION = 'hmdia_form_flows';
    private static $booted = false;
    private static $staged = null;
    private static $staged_contact_fields = null;

    public static function bootstrap() {
        if ( self::$booted ) { return; }
        self::$booted = true;
        // A previous Pro release may still be installed during the upgrade.
        $legacy = 'HMDIA_Login_Pro_Form_Flow_Portability';
        if ( class_exists( $legacy, false ) ) {
            remove_filter( 'hmdia_registration_export_extensions', array( $legacy, 'export_extensions' ), 10 );
            remove_filter( 'hmdia_registration_import_extensions', array( $legacy, 'import_extensions' ), 10 );
            remove_action( 'hmdia_settings_saved', array( $legacy, 'save' ), 40 );
            remove_filter( 'hmdia_registration_settings_extension_save_error', array( $legacy, 'extension_save_error' ), 20 );
        }
        add_filter( 'hmdia_registration_export_extensions', array( __CLASS__, 'export_extensions' ), 10, 2 );
        add_filter( 'hmdia_registration_import_extensions', array( __CLASS__, 'import_extensions' ), 10, 2 );
    }

    private static function enabled() {
        return HMDIA_Registration_Form_Flows::enabled();
    }

    private static function import_request() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- A purpose-specific nonce and capability are independently checked before staging or committing settings.
        return isset( $_POST['sav_import_settings'] ) && is_scalar( $_POST['sav_import_settings'] ) && ! empty( $_POST['sav_import_settings'] );
    }

    private static function authorized( $nonce_action ) {
        return current_user_can( 'manage_options' ) && wp_verify_nonce( HMDIA_Registration_Security::nonce_value( '_wpnonce', false ), $nonce_action );
    }

    private static function error( $code = 'invalid_form_flow_import' ) {
        $message = 'contact_schema_mismatch' === $code
            ? __( 'The Contact Form fields do not match this export. Match the Contact Form fields before importing its form steps and conditions.', 'hmdia-login-registration' )
            : __( 'The exported form steps or conditions are invalid. No settings were imported.', 'hmdia-login-registration' );
        return new WP_Error( $code, $message );
    }

    /** A fingerprint identifies form behavior, without labels or design choices. */
    public static function schema_fingerprint( $surface, $core_settings = null, $legacy_targets = false, $legacy_password_sources = false ) {
        $schema = HMDIA_Registration_Form_Flows::schema( $surface, $core_settings );
        $fields = array();
        foreach ( $schema as $field ) {
            if ( ( $legacy_targets || $legacy_password_sources ) && 'password' === $field['type'] ) { $field['controller'] = false; }
            if ( $legacy_targets ) {
                if ( in_array( $field['type'], array( 'hidden', 'divider', 'space' ), true ) ) { continue; }
                if ( ( 'registration' === $surface && 0 !== strpos( $field['key'], 'custom:' ) ) || ( 'contact' === $surface && in_array( $field['key'], array( 'email', 'message' ), true ) ) ) { $field['conditional'] = false; }
            }
            $fields[ $field['key'] ] = array_intersect_key( $field, array_fill_keys( array( 'key', 'name', 'type', 'conditional', 'controller', 'multiple', 'options' ), true ) );
        }
        ksort( $fields, SORT_STRING );
        if ( 'registration' === $surface ) {
            $definitions = is_array( $core_settings ) && isset( $core_settings['reg_custom_fields'] )
                ? HMDIA_Registration_Registration_Fields::sanitize_definitions( $core_settings['reg_custom_fields'] )
                : HMDIA_Registration_Registration_Fields::definitions();
        } else {
            $settings = is_array( $core_settings ) && isset( $core_settings['fields'] ) ? $core_settings : HMDIA_Registration_Contact_Form::settings();
            $definitions = $settings['fields'];
        }
        $definitions_by_key = array();
        foreach ( $definitions as $field ) {
            foreach ( array( 'label', 'placeholder', 'options_layout', 'layout', 'column' ) as $display_key ) { unset( $field[ $display_key ] ); }
            ksort( $field, SORT_STRING );
            $definitions_by_key[ $field['key'] ] = $field;
        }
        ksort( $definitions_by_key, SORT_STRING );
        $requirements = array();
        if ( 'registration' === $surface ) {
            foreach ( array( 'reg_required_icon_first_name', 'reg_required_icon_last_name', 'reg_required_icon_phone' ) as $key ) {
                $requirements[ $key ] = (bool) ( is_array( $core_settings ) && array_key_exists( $key, $core_settings ) ? $core_settings[ $key ] : HMDIA_Registration_Settings::get( $key ) );
            }
        }
        return hash( 'sha256', (string) wp_json_encode( array( 'fields' => $fields, 'definitions' => $definitions_by_key, 'requirements' => $requirements ) ) );
    }

    public static function export_extensions( $extensions, $payload = array() ) {
        if ( ! self::authorized( 'sav_export_settings' ) ) { return $extensions; }
        $extensions = is_array( $extensions ) ? $extensions : array();
        $forms = array();
        $schemas = array();
        $include_pro = self::enabled();
        foreach ( array( 'registration', 'contact' ) as $surface ) {
            $forms[ $surface ] = HMDIA_Registration_Form_Flows::settings( $surface );
            if ( ! $include_pro ) {
                unset( $forms[ $surface ]['conditions'] );
            }
            $schemas[ $surface ] = self::schema_fingerprint( $surface );
        }
        $extensions[ self::EXTENSION ] = array( 'schema_version' => 1, 'forms' => $forms, 'schemas' => $schemas );
        if ( ! empty( $forms['contact']['enabled'] ) || ! empty( $forms['contact']['conditions'] ) ) {
            $extensions[ self::EXTENSION ]['schema_version'] = 2;
            $extensions[ self::EXTENSION ]['contact_fields'] = HMDIA_Registration_Contact_Form::settings()['fields'];
        }
        return $extensions;
    }

    private static function imports_registration_schema( $payload ) {
        if ( ! isset( $payload['settings'] ) || ! is_array( $payload['settings'] ) ) { return false; }
        $keys = array( 'reg_custom_fields', 'reg_field_order', 'registration_method', 'registration_verification_method', 'reg_show_username', 'reg_show_first_name', 'reg_show_last_name', 'reg_show_email', 'reg_show_phone', 'reg_show_password_confirm', 'reg_required_icon_first_name', 'reg_required_icon_last_name', 'reg_required_icon_phone' );
        return (bool) array_intersect( array_keys( $payload['settings'] ), $keys );
    }

    /** Validate add-on metadata before Core writes the imported settings. */
    public static function import_extensions( $prepared, $payload ) {
        self::$staged = null;
        self::$staged_contact_fields = null;
        if ( is_wp_error( $prepared ) || ! self::import_request() ) { return $prepared; }
        if ( ! self::authorized( 'sav_save_settings' ) ) { return new WP_Error( 'forbidden_form_flow_import', __( 'You are not allowed to import form steps or conditions.', 'hmdia-login-registration' ) ); }
        if ( ! is_array( $prepared ) || ! is_array( $payload ) ) { return self::error(); }

        $previous_flows = get_option( HMDIA_Registration_Form_Flows::OPTION, false );
        $saved = is_array( $previous_flows ) ? $previous_flows : array();
        $candidate = $saved;
        if ( isset( $payload['extensions'] ) && ! is_array( $payload['extensions'] ) ) { return self::error(); }
        $has_extension = isset( $payload['extensions'] ) && is_array( $payload['extensions'] ) && array_key_exists( self::EXTENSION, $payload['extensions'] );
        if ( ! $has_extension ) {
            // A legacy/Core-only import must not inherit rules from a different
            // registration schema. Contact fields are not changed by Core import.
            if ( self::imports_registration_schema( $payload ) ) { unset( $candidate['registration'] ); }
            if ( $candidate !== $saved ) {
                self::$staged = array( 'previous' => $previous_flows, 'next' => $candidate );
            }
            return $prepared;
        }

        $extension = $payload['extensions'][ self::EXTENSION ];
        if ( ! is_array( $extension ) || ! isset( $extension['schema_version'], $extension['forms'], $extension['schemas'] )
            || ! in_array( $extension['schema_version'], array( 1, 2 ), true ) || ! is_array( $extension['forms'] ) || ! is_array( $extension['schemas'] ) ) {
            return self::error();
        }
        $with_contact_fields = 2 === $extension['schema_version'];
        $extension_keys = array( 'schema_version', 'forms', 'schemas' );
        if ( $with_contact_fields ) { $extension_keys[] = 'contact_fields'; }
        $encoded = wp_json_encode( $extension, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( false === $encoded || strlen( $encoded ) > ( $with_contact_fields ? 2 * MB_IN_BYTES : 300000 ) || array_diff( array_keys( $extension ), $extension_keys ) ) { return self::error(); }
        $surfaces = array_keys( $extension['forms'] );
        if ( ! in_array( 'registration', $surfaces, true ) || array_diff( $surfaces, array( 'registration', 'contact' ) )
            || count( $extension['schemas'] ) !== count( $surfaces ) || array_diff( array_keys( $extension['schemas'] ), $surfaces ) ) { return self::error(); }
        $include_pro = self::enabled();
        $contact_settings = null;
        $contact_fields_to_save = null;
        if ( $with_contact_fields ) {
            $fields = HMDIA_Registration_Contact_Form::portable_field_definitions( $extension['contact_fields'] ?? null );
            if ( ! in_array( 'contact', $surfaces, true ) || null === $fields
                || null !== HMDIA_Registration_Security::post_array( 'hmdia_contact' ) || null !== HMDIA_Registration_Security::post_array( 'hmdia_contact_email' )
                || null !== HMDIA_Registration_Security::post_array( 'hmdia_pro_form_flows' )
                || null !== HMDIA_Registration_Security::post_scalar( 'hmdia_form_design_payload', 524288 ) ) { return self::error(); }
            $contact_settings = array( 'fields' => $fields );
            $current_fields = HMDIA_Registration_Contact_Form::settings()['fields'];
            if ( $current_fields != $fields ) {
                $previous = get_option( HMDIA_Registration_Contact_Form::OPTION, false );
                if ( ! HMDIA_Registration_Contact_Form::has_stock_field_definitions( $previous ) || ! empty( $saved['contact']['enabled'] )
                    || ! empty( $saved['contact']['steps'] ) || ! empty( $saved['contact']['assignments'] ) || ! empty( $saved['contact']['conditions'] ) ) {
                    return self::error( 'contact_schema_mismatch' );
                }
                $next = is_array( $previous ) ? $previous : array();
                $next['fields'] = $fields;
                $contact_fields_to_save = array( 'previous' => $previous, 'next' => $next );
            }
        }
        foreach ( $surfaces as $surface ) {
            $flow_json = wp_json_encode( $extension['forms'][ $surface ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
            if ( false === $flow_json || strlen( $flow_json ) > 128000 ) { return self::error(); }
            $signature = $extension['schemas'][ $surface ];
            if ( ! is_string( $signature ) || ! preg_match( '/\A[a-f0-9]{64}\z/D', $signature ) ) { return self::error(); }
            $schema_settings = 'registration' === $surface ? $prepared : $contact_settings;
            $schema = HMDIA_Registration_Form_Flows::schema( $surface, $schema_settings );
            if ( ! hash_equals( self::schema_fingerprint( $surface, $schema_settings ), $signature ) && ! hash_equals( self::schema_fingerprint( $surface, $schema_settings, true ), $signature ) && ! hash_equals( self::schema_fingerprint( $surface, $schema_settings, false, true ), $signature ) ) {
                $raw_flow = $extension['forms'][ $surface ];
                $inactive_contact = ! $with_contact_fields && 'contact' === $surface && is_array( $raw_flow ) && isset( $raw_flow['enabled'] ) && in_array( $raw_flow['enabled'], array( 0, '0', false ), true )
                    && ( ! $include_pro || ! array_key_exists( 'conditions', $raw_flow ) || ( is_array( $raw_flow['conditions'] ) && ! $raw_flow['conditions'] ) );
                if ( $inactive_contact ) {
                    // Unused Contact features do not block unrelated Core imports.
                    // Validate their metadata, then retain the destination's flow.
                    $inactive_flow = HMDIA_Registration_Form_Flows::sanitize_default_update( $raw_flow, $schema, $saved['contact'] ?? array() );
                    if ( is_wp_error( $inactive_flow ) ) { return self::error(); }
                    continue;
                }
                return self::error( 'contact' === $surface ? 'contact_schema_mismatch' : 'invalid_form_flow_import' );
            }
            $raw = $extension['forms'][ $surface ];
            if ( is_array( $raw ) && ! array_key_exists( 'conditions', $raw ) ) {
                $raw['conditions'] = HMDIA_Registration_Form_Flows::settings( $surface, $schema )['conditions'];
            }
            $flow = 'registration' === $surface
                ? HMDIA_Registration_Form_Flows::sanitize_registration_update( $raw, $schema, $saved )
                : HMDIA_Registration_Form_Flows::sanitize_default_update( $raw, $schema, $saved['contact'] ?? array() );
            if ( is_wp_error( $flow ) ) { return self::error(); }
            $candidate[ $surface ] = $flow;
        }
        self::$staged = array( 'previous' => $previous_flows, 'next' => $candidate );
        self::$staged_contact_fields = $contact_fields_to_save;
        return $prepared;
    }

    /** Commit reviewed import settings before ordinary saved-setting actions run. */
    public static function commit_import( $core_settings ) {
        $flows = self::$staged;
        $contact = self::$staged_contact_fields;
        self::$staged = null;
        self::$staged_contact_fields = null;
        if ( ! self::import_request() || ! self::authorized( 'sav_save_settings' ) ) { return self::error(); }

        $updates = array();
        if ( null !== $contact ) {
            $updates[ HMDIA_Registration_Contact_Form::OPTION ] = $contact;
        }
        if ( null !== $flows ) {
            $updates[ HMDIA_Registration_Form_Flows::OPTION ] = $flows;
        }

        $applied = array();
        foreach ( $updates as $option => $change ) {
            if ( self::fresh_option( $option ) !== $change['previous'] ) {
                return self::rollback_import( $applied, self::error( 'contact_schema_mismatch' ) );
            }
            if ( $change['previous'] === $change['next'] ) { continue; }
            update_option( $option, $change['next'], false );
            if ( get_option( $option, false ) !== $change['next'] ) {
                return self::rollback_import( $applied, self::save_error() );
            }
            $applied[ $option ] = $change;
        }

        // Commit Core last to avoid dispatching its policy observers after a failed form write.
        if ( ! update_option( 'hmdia_registration_settings', $core_settings ) && get_option( 'hmdia_registration_settings', false ) !== $core_settings ) {
            $error = new WP_Error( 'settings_import_save', __( 'The settings could not be imported. Please try again.', 'hmdia-login-registration' ) );
            return self::rollback_import( $applied, $error );
        }

        if ( null !== $contact || ( $flows['previous']['contact'] ?? null ) !== ( $flows['next']['contact'] ?? null ) ) {
            HMDIA_Registration_Contact_Form::purge_page_cache_after_load();
        }
        return true;
    }

    private static function fresh_option( $option ) {
        wp_cache_delete( $option, 'options' );
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        return get_option( $option, false );
    }

    /** Restore only writes made by this import, in reverse order. */
    private static function rollback_import( $applied, $error ) {
        $restored = true;
        foreach ( array_reverse( $applied, true ) as $option => $change ) {
            if ( self::fresh_option( $option ) !== $change['next'] ) { continue; }
            if ( false === $change['previous'] ) {
                delete_option( $option );
            } else {
                update_option( $option, $change['previous'], false );
            }
            if ( get_option( $option, false ) !== $change['previous'] ) { $restored = false; }
        }
        return $restored ? $error : new WP_Error( 'settings_import_restore', __( 'The settings could not be fully restored after the import failed. Review your form settings before trying again.', 'hmdia-login-registration' ) );
    }

    private static function save_error() {
        return new WP_Error( 'form_flow_import_save', __( 'The form steps and conditions could not be imported. Please try again.', 'hmdia-login-registration' ) );
    }

}
