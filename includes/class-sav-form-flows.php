<?php
/** Shared form steps and server-validated conditional custom-field rules. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class HMDIA_Registration_Form_Flows {
    const OPTION = 'hmdia_registration_pro_form_flows';
    const INPUT = 'hmdia_pro_form_flows';
    const MAX_STEPS = 8;
    // Core steps and Pro form behavior use the original shared option.
    const REGISTRATION_STEPS_API_VERSION = 1;
    private static $staged = null;
    private static $save_error = null;

    public static function bootstrap() {
        self::remove_legacy_hooks();
        add_action( 'hmdia_registration_form_flow_editor', array( __CLASS__, 'render_editor' ), 10, 2 );
        add_action( 'hmdia_registration_form_flow_markup', array( __CLASS__, 'render_markup' ), 10, 3 );
        add_action( 'hmdia_registration_additional_contact_flow_editor', array( __CLASS__, 'render_contact_editor' ), 10, 2 );
        add_action( 'hmdia_registration_additional_contact_flow_markup', array( __CLASS__, 'render_contact_markup' ), 10, 3 );
        add_filter( 'hmdia_registration_settings_extension_error', array( __CLASS__, 'validate_and_stage' ), 10, 2 );
        add_filter( 'hmdia_registration_settings_extension_save_error', array( __CLASS__, 'extension_save_error' ) );
        add_action( 'hmdia_settings_saved', array( __CLASS__, 'save' ), 35 );
        add_action( 'hmdia_settings_section_reset', array( __CLASS__, 'reset_settings' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ), 35 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'frontend_assets' ), 100 );
        add_filter( 'hmdia_registration_form_flow_preview_assets', array( __CLASS__, 'preview_assets' ) );
        add_filter( 'hmdia_registration_form_design_steps_enabled', array( __CLASS__, 'design_steps_enabled' ), 10, 3 );
        if ( self::supports_conditions() ) {
            remove_filter( 'hmdia_registration_active_form_fields', array( 'HMDIA_Login_Pro_Form_Conditions', 'select_definitions' ), 10 );
            remove_filter( 'hmdia_registration_active_additional_contact_fields', array( 'HMDIA_Login_Pro_Form_Conditions', 'select_contact_definitions' ), 10 );
            add_filter( 'hmdia_registration_active_form_fields', array( __CLASS__, 'select_active_definitions' ), 10, 2 );
            add_filter( 'hmdia_registration_active_additional_contact_fields', array( __CLASS__, 'select_active_contact_definitions' ), 10, 2 );
        }
    }

    /** Older Pro builds register these callbacks before Core takes ownership. */
    private static function remove_legacy_hooks() {
        $legacy = 'HMDIA_Login_Pro_Form_Flows';
        if ( ! class_exists( $legacy, false ) ) {
            return;
        }
        foreach ( array(
            array( 'hmdia_registration_form_flow_editor', 'render_editor', 10 ),
            array( 'hmdia_registration_form_flow_markup', 'render_markup', 10 ),
            array( 'hmdia_registration_additional_contact_flow_editor', 'render_contact_editor', 10 ),
            array( 'hmdia_registration_additional_contact_flow_markup', 'render_contact_markup', 10 ),
            array( 'hmdia_registration_settings_extension_error', 'validate_and_stage', 10 ),
            array( 'hmdia_registration_settings_extension_save_error', 'extension_save_error', 10 ),
            array( 'hmdia_settings_saved', 'save', 35 ),
            array( 'hmdia_settings_section_reset', 'reset_settings', 10 ),
            array( 'admin_enqueue_scripts', 'admin_assets', 35 ),
            array( 'wp_enqueue_scripts', 'frontend_assets', 100 ),
            array( 'hmdia_registration_form_flow_preview_assets', 'preview_assets', 10 ),
            array( 'hmdia_registration_form_design_steps_enabled', 'design_steps_enabled', 10 ),
        ) as list( $hook, $method, $priority ) ) {
            remove_filter( $hook, array( $legacy, $method ), $priority );
        }
    }

    /** Retain the Pro entitlement check for additional forms and conditional fields. */
    public static function enabled() {
        return class_exists( 'HMDIA_Login_Pro_Modules' ) && HMDIA_Login_Pro_Modules::enabled();
    }

    private static function surface_enabled( $surface, $form_id = 0 ) {
        return 'registration' === $surface
            || ( 'contact' === $surface && ( 0 === $form_id || ( $form_id > 0 && self::enabled() ) ) );
    }

    public static function supports_conditions() {
        return class_exists( 'HMDIA_Login_Pro_Form_Conditions' ) && defined( 'HMDIA\\LoginRegistration\\Extensions::FORM_CONDITIONS_API_VERSION' ) && \HMDIA\LoginRegistration\Extensions::FORM_CONDITIONS_API_VERSION >= 1 && method_exists( 'HMDIA_Registration_Registration_Fields', 'active_submission_definitions' );
    }

    private static function controller_type( $type ) {
        return in_array( $type, array( 'text', 'email', 'number', 'url', 'date', 'textarea', 'select', 'multiselect', 'checkbox', 'radio', 'country', 'password' ), true );
    }

    private static function choice_options( $field ) {
        if ( 'country' === $field['type'] ) { return array_keys( HMDIA_Registration_Registration_Fields::countries() ); }
        return isset( $field['options'] ) && is_array( $field['options'] ) ? array_values( $field['options'] ) : array();
    }

    private static function text( $value, $limit ) {
        $text = is_string( $value ) ? sanitize_text_field( $value ) : '';
        return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit, 'UTF-8' ) : implode( '', array_slice( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array(), 0, $limit ) );
    }

    /** Expanded targets require Core's matching server validation boundary. */
    public static function supports_all_condition_targets() {
        return defined( 'HMDIA\\LoginRegistration\\Extensions::FORM_CONDITIONS_API_VERSION' )
            && \HMDIA\LoginRegistration\Extensions::FORM_CONDITIONS_API_VERSION >= 2
            && method_exists( 'HMDIA_Registration_Registration_Fields', 'active_registration_builtin_fields' );
    }

    /** Public form-field names identify presentation rows; credentials are never configuration values. */
    public static function schema( $surface, $settings_override = null ) {
        $fields = array();
        if ( 'registration' === $surface ) {
            $get = static function ( $key ) use ( $settings_override ) { return is_array( $settings_override ) && array_key_exists( $key, $settings_override ) ? $settings_override[ $key ] : HMDIA_Registration_Settings::get( $key ); };
            $builtins = array(
                'username' => array( __( 'Username', 'hmdia-login-registration' ), 'reg_show_username', 'text' ),
                'first_name' => array( __( 'First name', 'hmdia-login-registration' ), 'reg_show_first_name', 'text' ),
                'last_name' => array( __( 'Last name', 'hmdia-login-registration' ), 'reg_show_last_name', 'text' ),
                'email' => array( __( 'Email address', 'hmdia-login-registration' ), '', 'email' ),
                'phone' => array( __( 'Phone number', 'hmdia-login-registration' ), 'reg_show_phone', 'phone' ),
                'password' => array( __( 'Password', 'hmdia-login-registration' ), '', 'password' ),
                'password_confirm' => array( __( 'Confirm password', 'hmdia-login-registration' ), 'reg_show_password_confirm', 'password' ),
            );
            $definitions = is_array( $settings_override ) && isset( $settings_override['reg_custom_fields'] ) ? HMDIA_Registration_Registration_Fields::sanitize_definitions( $settings_override['reg_custom_fields'] ) : HMDIA_Registration_Registration_Fields::definitions();
            foreach ( $builtins as $key => $spec ) {
                if ( in_array( $key, array( 'password', 'password_confirm' ), true ) && 'password' !== (string) $get( 'registration_method' ) ) { continue; }
                if ( 'email' === $key && 'sms_code' === (string) $get( 'registration_method' ) && ! $get( 'reg_show_email' ) ) { continue; }
                if ( $spec[1] && ! $get( $spec[1] ) ) { continue; }
                $fields[ $key ] = array( 'key' => $key, 'name' => $key, 'label' => $spec[0], 'type' => $spec[2], 'conditional' => self::supports_all_condition_targets() && in_array( $key, array( 'username', 'first_name', 'last_name', 'phone' ), true ) && ( 'phone' !== $key || ( 'sms_code' !== (string) $get( 'registration_method' ) && 'sms_otp' !== (string) $get( 'registration_verification_method' ) ) ), 'controller' => self::controller_type( $spec[2] ), 'options' => array(), 'multiple' => false );
            }
            foreach ( $definitions as $field ) {
                if ( ! self::supports_all_condition_targets() && in_array( $field['type'], array( 'hidden', 'divider', 'space' ), true ) ) { continue; }
                $key = 'custom:' . $field['key'];
                $fields[ $key ] = array( 'key' => $key, 'name' => HMDIA_Registration_Registration_Fields::field_name( $field['key'] ), 'label' => $field['label'], 'type' => $field['type'], 'conditional' => self::supports_all_condition_targets() || ! in_array( $field['type'], array( 'hidden', 'divider', 'space' ), true ), 'controller' => self::controller_type( $field['type'] ), 'options' => self::choice_options( $field ), 'multiple' => 'multiselect' === $field['type'] || ( 'checkbox' === $field['type'] && ! empty( $field['options'] ) ) );
            }
            $order = is_array( $settings_override ) && isset( $settings_override['reg_field_order'] ) ? HMDIA_Registration_Registration_Fields::sanitize_field_order( $settings_override['reg_field_order'], $definitions ) : HMDIA_Registration_Registration_Fields::field_order( $definitions );
            $ordered = array();
            foreach ( $order as $key ) {
                if ( isset( $fields[ $key ] ) ) {
                    $ordered[ $key ] = $fields[ $key ];
                    continue;
                }
                $block = HMDIA_Registration_Registration_Fields::visual_block( $key );
                if ( $block ) {
                    $ordered[ $block['key'] ] = array(
                        'key' => $block['key'],
                        'name' => $block['key'],
                        'label' => HMDIA_Registration_Registration_Fields::visual_block_label( $block['type'] ),
                        'type' => $block['type'],
                        'conditional' => false,
                        'controller' => false,
                        'options' => array(),
                        'multiple' => false,
                    );
                }
            }
            $fields = $ordered + $fields;
        } elseif ( 'contact' === $surface && class_exists( 'HMDIA_Registration_Contact_Form' ) ) {
            $settings = is_array( $settings_override ) && isset( $settings_override['fields'] ) ? $settings_override : HMDIA_Registration_Contact_Form::settings();
            foreach ( $settings['fields'] as $field ) {
                if ( ! self::supports_all_condition_targets() && in_array( $field['type'], array( 'hidden', 'divider', 'space' ), true ) ) { continue; }
                $key = $field['key'];
                $fields[ $key ] = array( 'key' => $key, 'name' => 'contact_fields[' . $key . ']', 'label' => $field['label'], 'type' => $field['type'], 'conditional' => self::supports_all_condition_targets() || ( ! in_array( $key, array( 'email', 'message' ), true ) && ! in_array( $field['type'], array( 'hidden', 'divider', 'space' ), true ) ), 'controller' => self::controller_type( $field['type'] ), 'options' => self::choice_options( $field ), 'multiple' => 'multiselect' === $field['type'] || ( 'checkbox' === $field['type'] && ! empty( $field['options'] ) ) );
                if ( in_array( $field['type'], array( 'separator', 'spacer' ), true ) ) {
                    $fields[ $key ]['conditional'] = false;
                }
                if ( ! empty( $field['parent_group'] ) ) {
                    $fields[ $key ]['parent_group'] = $field['parent_group'];
                }
            }
        }
        return array_values( $fields );
    }

    public static function defaults() {
        return array( 'enabled' => 0, 'steps' => array(), 'assignments' => array(), 'conditions' => array() );
    }

    /** Steps control display; validated conditions select custom fields before the original validators. */
    public static function sanitize_flow( $raw, $schema, $strict = false ) {
        $defaults = self::defaults();
        if ( ! is_array( $raw ) || array_diff( array_keys( $raw ), array( 'enabled', 'steps', 'assignments', 'conditions' ) ) ) { return $strict ? self::error() : $defaults; }
        if ( ! isset( $raw['enabled'], $raw['steps'], $raw['assignments'] ) || ! in_array( $raw['enabled'], array( 0, 1, '0', '1', false, true ), true ) || ! is_array( $raw['steps'] ) || ! is_array( $raw['assignments'] ) || count( $raw['assignments'] ) > 40 ) { return $strict ? self::error() : $defaults; }
        // An enabled form can remain on one page until its first manual break.
        $step_count = count( $raw['steps'] );
        if ( 1 === $step_count || $step_count > self::MAX_STEPS || ( 0 === $step_count && $raw['assignments'] ) ) { return $strict ? self::error() : $defaults; }
        $steps = array();
        foreach ( array_values( $raw['steps'] ) as $index => $label ) {
            if ( ! is_string( $label ) || strlen( $label ) > 500 ) { return $strict ? self::error() : $defaults; }
            $label = self::text( $label, 60 );
            $steps[] = '' !== $label ? $label : sprintf( /* translators: %d: Step number. */ __( 'Step %d', 'hmdia-login-registration' ), $index + 1 );
        }
        foreach ( $raw['assignments'] as $key => $step ) {
            if ( ( ! is_string( $key ) && ! is_int( $key ) ) || ! preg_match( '/\A(?:custom:)?[a-z0-9_-]{1,50}\z/D', (string) $key ) || ( ! is_int( $step ) && ! is_string( $step ) ) || ! preg_match( '/\A[1-8]\z/D', (string) $step ) || (int) $step > count( $steps ) ) { return $strict ? self::error() : $defaults; }
        }
        $assignments = array();
        if ( $step_count ) {
            $step_fields = array_values( array_filter( $schema, static function ( $field ) { return 'group' !== $field['type']; } ) );
            foreach ( $step_fields as $index => $field ) {
                $assignments[ $field['key'] ] = isset( $raw['assignments'][ $field['key'] ] ) ? (int) $raw['assignments'][ $field['key'] ] : min( $step_count, 1 + (int) floor( $index * $step_count / max( 1, count( $step_fields ) ) ) );
            }
        }
        $raw_conditions = self::without_visual_conditions( array_key_exists( 'conditions', $raw ) ? $raw['conditions'] : array(), $schema );
        $conditions = class_exists( 'HMDIA_Login_Pro_Form_Conditions' ) ? HMDIA_Login_Pro_Form_Conditions::sanitize( $raw_conditions, $schema, $strict ) : array();
        if ( is_wp_error( $conditions ) ) { return $conditions; }
        $cyclic = self::group_condition_cycles( $conditions, $schema );
        if ( $strict && $cyclic ) {
            return new WP_Error( 'hmdia_contact_group_condition_cycle', __( 'A condition depends on a field that it controls through a group. Choose a different field for the rule.', 'hmdia-login-registration' ) );
        }
        $conditions = array_diff_key( $conditions, $cyclic );
        return array( 'enabled' => (int) (bool) $raw['enabled'], 'steps' => $steps, 'assignments' => $assignments, 'conditions' => $conditions );
    }

    /** Keep group visibility, but ignore legacy rules applied directly to visual blocks. */
    private static function without_visual_conditions( $conditions, $schema ) {
        if ( is_array( $conditions ) ) {
            foreach ( $schema as $field ) {
                if ( in_array( $field['type'], array( 'separator', 'spacer' ), true ) ) {
                    unset( $conditions[ $field['key'] ] );
                }
            }
        }
        return $conditions;
    }

    /** A field's visibility depends on its parent group as well as its controllers. */
    private static function group_condition_cycles( $conditions, $schema ) {
        $parents = array_column( $schema, 'parent_group', 'key' );
        if ( ! $conditions || ! $parents ) {
            return array();
        }
        $dependencies = array();
        foreach ( $parents as $key => $parent ) {
            $dependencies[ $key ][] = $parent;
        }
        foreach ( $conditions as $key => $group ) {
            $dependencies[ $key ] = array_merge( $dependencies[ $key ] ?? array(), array_column( $group['rules'], 'field' ) );
        }
        $reaches = static function ( $key, $target, &$visited ) use ( &$reaches, $dependencies ) {
            if ( $key === $target ) {
                return true;
            }
            if ( isset( $visited[ $key ] ) ) {
                return false;
            }
            $visited[ $key ] = true;
            foreach ( $dependencies[ $key ] ?? array() as $next ) {
                if ( $reaches( $next, $target, $visited ) ) {
                    return true;
                }
            }
            return false;
        };
        $cyclic = array();
        foreach ( $conditions as $key => $group ) {
            $visited = array();
            foreach ( $group['rules'] as $rule ) {
                if ( $reaches( $rule['field'], $key, $visited ) ) {
                    $cyclic[ $key ] = true;
                    break;
                }
            }
        }
        return $cyclic;
    }

    public static function select_active_contact_definitions( $definitions, $form_id ) {
        return self::select_active_definitions( $definitions, 'contact', $form_id );
    }

    /** Core verifies the complete contact request before invoking these filters. */
    public static function select_active_definitions( $definitions, $surface, $form_id = 0 ) {
        if ( 'contact' !== $surface || ! is_array( $definitions ) || ! in_array( 'group', array_column( $definitions, 'type' ), true ) ) {
            return HMDIA_Login_Pro_Form_Conditions::select_definitions( $definitions, $surface, $form_id );
        }
        if ( ! self::enabled() ) {
            return $definitions;
        }
        $schema = self::schema( 'contact', array( 'fields' => $definitions ) );
        $flow = $form_id ? self::additional_contact_settings( $form_id, $schema ) : self::settings( 'contact', $schema );
        if ( ! $flow['conditions'] ) {
            return $definitions;
        }
        $conditions = $flow['conditions'];
        $fields = array_column( $schema, null, 'key' );
        $posted = HMDIA_Registration_Security::post_array( 'contact_fields' ) ?? array();
        $normalized = array();
        $visible = array();
        $resolve = static function ( $key ) use ( &$resolve, &$visible, &$normalized, $conditions, $fields, $posted ) {
            if ( array_key_exists( $key, $visible ) ) {
                return $visible[ $key ];
            }
            $parent = $fields[ $key ]['parent_group'] ?? '';
            if ( '' !== $parent && ! $resolve( $parent ) ) {
                return $visible[ $key ] = false;
            }
            if ( ! isset( $conditions[ $key ] ) ) {
                return $visible[ $key ] = true;
            }
            $group = $conditions[ $key ];
            $match_all = 'all' === $group['match'];
            foreach ( $group['rules'] as $rule ) {
                $controller = $rule['field'];
                $pass = false;
                if ( $resolve( $controller ) ) {
                    if ( ! array_key_exists( $controller, $normalized ) ) {
                        $field = $fields[ $controller ];
                        $raw = $posted[ $controller ] ?? ( $field['multiple'] ? array() : '' );
                        $normalized[ $controller ] = HMDIA_Login_Pro_Form_Conditions::normalize_value( $raw, $field );
                    }
                    $value = $normalized[ $controller ];
                    $pass = ! is_wp_error( $value ) && HMDIA_Login_Pro_Form_Conditions::matches( $value, $rule['operator'], $rule['value'] );
                }
                if ( $pass !== $match_all ) {
                    return $visible[ $key ] = $pass;
                }
            }
            return $visible[ $key ] = $match_all;
        };
        return array_values( array_filter( $definitions, static function ( $field ) use ( $resolve ) {
            return $resolve( $field['key'] );
        } ) );
    }

    public static function settings( $surface, $schema = null ) {
        $schema = is_array( $schema ) ? $schema : self::schema( $surface );
        if ( 'registration' === $surface && HMDIA_Registration_Forms::active() ) {
            return self::sanitize_flow( HMDIA_Registration_Forms::flow( HMDIA_Registration_Forms::active() ), $schema );
        }
        $saved = get_option( self::OPTION, array() );
        return self::sanitize_flow( is_array( $saved ) && isset( $saved[ $surface ] ) ? $saved[ $surface ] : self::defaults(), $schema );
    }

    public static function additional_contact_settings( $form_id, $schema ) {
        $record = HMDIA_Registration_Contact_Form::stored_form( $form_id );
        return self::sanitize_flow( $record['flow'] ?? self::defaults(), $schema );
    }

    /** Design visibility follows the administrator's saved toggle, even before the first break. */
    public static function design_steps_enabled( $enabled, $surface, $form_id = 0 ) {
        if ( $enabled || ! self::surface_enabled( $surface, $form_id ) ) { return $enabled; }
        if ( 'contact' === $surface && $form_id ) {
            $form_id = HMDIA_Registration_Contact_Form::parse_form_id( $form_id );
            $settings = $form_id > 0 ? HMDIA_Registration_Contact_Form::settings( $form_id ) : array();
            if ( ! $settings ) { return false; }
            $flow = self::additional_contact_settings( $form_id, self::schema( 'contact', $settings ) );
        } else {
            $flow = self::settings( $surface );
        }
        return ! empty( $flow['enabled'] );
    }

    public static function can_add_steps( $surface, $form_id = 0 ) {
        return self::surface_enabled( $surface, $form_id )
            && ( 'registration' === $surface || 0 === $form_id
                || ( class_exists( 'HMDIA_Login_Pro_License' ) && HMDIA_Login_Pro_License::license_current() ) );
    }

    /** Current licenses can add or re-enable steps; retained access can keep or remove saved steps. */
    private static function check_step_license( $surface, $flow, $previous, $form_id ) {
        if ( ( count( $flow['steps'] ) > count( $previous['steps'] ) || ( $flow['steps'] && $flow['enabled'] && ! $previous['enabled'] ) ) && ! self::can_add_steps( $surface, $form_id ) ) {
            return new WP_Error( 'hmdia_pro_form_step_license', __( 'Activate a current HMDIA Pro license to add form steps.', 'hmdia-login-registration' ) );
        }
        return $flow;
    }

    public static function posted_contact_flow( $fields, $form_id = 0 ) {
        $posted = HMDIA_Registration_Security::post_array( self::INPUT );
        if ( ! isset( $posted['contact'] ) ) { return null; }
        if ( ! self::surface_enabled( 'contact', $form_id ) || ! is_string( $posted['contact'] ) || strlen( $posted['contact'] ) > 128000 ) { return self::error(); }
        $raw = json_decode( $posted['contact'], true, 12 );
        if ( JSON_ERROR_NONE !== json_last_error() ) { return self::error(); }
        $schema = self::schema( 'contact', array( 'fields' => $fields ) );
        $saved = get_option( self::OPTION, array() );
        $flow = $form_id ? self::sanitize_flow( $raw, $schema, true ) : self::sanitize_default_update( $raw, $schema, $saved['contact'] ?? array() );
        if ( is_wp_error( $flow ) ) { return $flow; }
        $previous = $form_id ? self::additional_contact_settings( $form_id, $schema ) : self::settings( 'contact', $schema );
        return self::check_step_license( 'contact', $flow, $previous, $form_id );
    }

    private static function error() { return new WP_Error( 'hmdia_pro_form_flows', __( 'The form settings are invalid. Check the steps and conditions, then try again.', 'hmdia-login-registration' ) ); }

    public static function validate_and_stage( $error, $core_candidate = array() ) {
        self::$staged = null;
        self::$save_error = null;
        if ( is_wp_error( $error ) || ! isset( $_POST[ self::INPUT ] ) ) { return $error; } // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request shape is checked before the independent capability and nonce guard below.
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_save_settings' ) ) { return new WP_Error( 'hmdia_pro_form_flows_forbidden', __( 'You are not allowed to change form behavior.', 'hmdia-login-registration' ) ); }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact surface keys, JSON size, schema and field values are validated below after unslashing once.
        $posted = wp_unslash( $_POST[ self::INPUT ] );
        if ( ! is_array( $posted ) || array_diff( array_keys( $posted ), array( 'registration', 'contact' ) ) || ! $posted ) { return self::error(); }
        if ( ! empty( $_POST['sav_reset_section'] ) || ! empty( $_POST['sav_import_settings'] ) ) { return $error; } // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Capability and purpose-specific nonce are verified above. Utility requests do not stage unrelated form step metadata.
        $contact_id = class_exists( 'HMDIA_Registration_Contact_Form' ) ? HMDIA_Registration_Contact_Form::parse_form_id( HMDIA_Registration_Security::post_scalar( 'hmdia_contact_edit_id', 20 ) ) : 0;
        if ( array_key_exists( 'contact', $posted ) && ! self::surface_enabled( 'contact', $contact_id ) ) {
            return new WP_Error( 'hmdia_pro_form_flows_forbidden', __( 'You are not allowed to change form behavior.', 'hmdia-login-registration' ) );
        }
        if ( $contact_id > 0 && ! array_key_exists( 'registration', $posted ) ) { return $error; }
        $saved = get_option( self::OPTION, array() );
        $candidate = is_array( $saved ) ? $saved : array();
        if ( ! $core_candidate && isset( $_POST['sav'] ) && is_array( $_POST['sav'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public Core input sanitizer and field-definition sanitizer normalize this nonce-verified candidate without writing settings.
            $core_candidate = HMDIA_Registration_Settings::sanitize_settings_input( wp_unslash( $_POST['sav'] ) );
            if ( isset( $core_candidate['registration_editor'] ) ) {
                $core_candidate += array(
                    'reg_custom_fields' => array(), 'reg_show_username' => 0,
                    'reg_show_first_name' => 0, 'reg_show_last_name' => 0,
                    'reg_show_phone' => 0, 'reg_show_email' => 0, 'reg_show_password_confirm' => 0,
                );
            }
            if ( isset( $core_candidate['reg_custom_fields'] ) ) { $core_candidate['reg_custom_fields'] = HMDIA_Registration_Registration_Fields::sanitize_definitions( $core_candidate['reg_custom_fields'] ); }
        }
        foreach ( $posted as $surface => $json ) {
            // The additional form's revision-checked record owns its flow.
            if ( 'contact' === $surface && $contact_id > 0 ) { continue; }
            if ( ! is_string( $json ) || strlen( $json ) > 128000 ) { return self::error(); }
            $raw = json_decode( $json, true, 12 );
            if ( JSON_ERROR_NONE !== json_last_error() ) { return self::error(); }
            $override = 'registration' === $surface && is_array( $core_candidate ) ? $core_candidate : null;
            if ( 'contact' === $surface && isset( $_POST['hmdia_contact'] ) && is_array( $_POST['hmdia_contact'] ) ) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Core's public contact sanitizer validates all submitted field definitions; this call only builds the candidate presentation schema.
                $override = HMDIA_Registration_Contact_Form::sanitize_settings( wp_unslash( $_POST['hmdia_contact'] ) );
            }
            $schema = self::schema( $surface, $override );
            if ( 'registration' === $surface && HMDIA_Registration_Forms::posted_id() > 0 ) {
                $previous = HMDIA_Registration_Forms::flow( HMDIA_Registration_Forms::posted_id() );
                $flow = self::sanitize_default_update( $raw, $schema, $previous );
                if ( is_wp_error( $flow ) ) { return $flow; }
                HMDIA_Registration_Forms::stage_flow( $flow );
                continue;
            }
            $flow = self::sanitize_default_update( $raw, $schema, $candidate[ $surface ] ?? array() );
            if ( is_wp_error( $flow ) ) { return $flow; }
            $candidate[ $surface ] = $flow;
        }
        self::$staged = $candidate;
        return $error;
    }

    /** Step editing in Free must carry over stored Pro rules without applying them. */
    public static function sanitize_registration_update( $raw, $schema, $saved ) {
        return self::sanitize_default_update( $raw, $schema, $saved['registration'] ?? array() );
    }

    public static function sanitize_default_update( $raw, $schema, $saved_flow ) {
        if ( self::enabled() ) {
            return self::sanitize_flow( $raw, $schema, true );
        }
        if ( ! is_array( $raw ) ) {
            return self::error();
        }
        $raw['conditions'] = array();
        $flow = self::sanitize_flow( $raw, $schema, true );
        if ( ! is_wp_error( $flow ) ) {
            $flow['conditions'] = self::without_visual_conditions( $saved_flow['conditions'] ?? array(), $schema );
        }
        return $flow;
    }

    public static function save() {
        if ( null === self::$staged ) { return; }
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_save_settings' ) ) { self::$save_error = self::error(); self::$staged = null; return; }
        if ( ! self::persist_settings( self::$staged ) ) { self::$save_error = new WP_Error( 'hmdia_pro_form_flows_save', __( 'The form settings could not be saved. Please try again.', 'hmdia-login-registration' ) ); }
        self::$staged = null;
    }

    /** Save the validated default flows and refresh cached contact pages after a change. */
    public static function persist_settings( $settings ) {
        $previous = get_option( self::OPTION, array() );
        update_option( self::OPTION, $settings, false );
        if ( get_option( self::OPTION ) !== $settings ) {
            return false;
        }
        if ( ( $previous['contact'] ?? null ) !== ( $settings['contact'] ?? null ) ) {
            HMDIA_Registration_Contact_Form::purge_page_cache_after_load();
        }
        return true;
    }

    public static function extension_save_error( $error ) { return is_wp_error( $error ) ? $error : self::$save_error; }
    public static function last_save_error() { return self::$save_error; }

    /** Core dispatches this action only after authorizing the requested settings reset. */
    public static function reset_settings( $section ) {
        if ( ! current_user_can( 'manage_options' ) || ! in_array( $section, array( 'forms', 'all' ), true ) ) { return; }
        self::$staged = null;
        $saved = get_option( self::OPTION, array() );
        if ( self::enabled() ) {
            if ( delete_option( self::OPTION ) && isset( $saved['contact'] ) ) {
                HMDIA_Registration_Contact_Form::purge_page_cache_after_load();
            }
            return;
        }
        if ( ! is_array( $saved ) ) { return; }
        $settings = $saved;
        unset( $settings['registration'], $settings['contact'] );
        $contact_conditions = $saved['contact']['conditions'] ?? array();
        if ( $contact_conditions ) {
            $settings['contact'] = self::defaults();
            $settings['contact']['conditions'] = $contact_conditions;
        }
        if ( $settings === $saved ) { return; }
        if ( $settings ) {
            self::persist_settings( $settings );
        } elseif ( delete_option( self::OPTION ) && isset( $saved['contact'] ) ) {
            HMDIA_Registration_Contact_Form::purge_page_cache_after_load();
        }
    }

    public static function remove_registration_settings() {
        $saved = get_option( self::OPTION, array() );
        if ( ! is_array( $saved ) || ! array_key_exists( 'registration', $saved ) ) {
            return;
        }
        unset( $saved['registration'] );
        if ( $saved ) {
            update_option( self::OPTION, $saved, false );
        } else {
            delete_option( self::OPTION );
        }
    }

    public static function asset_urls() {
        return array( 'scripts' => array( add_query_arg( 'ver', HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/form-flows.js' ), 0, 12 ), HMDIA_REGISTRATION_URL . 'assets/js/form-flows.js' ) ), 'styles' => array( add_query_arg( 'ver', HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/form-flows.css' ), 0, 12 ), HMDIA_REGISTRATION_URL . 'assets/css/form-flows.css' ) ) );
    }

    public static function preview_assets( $assets ) {
        $assets = is_array( $assets ) ? $assets : array();
        foreach ( self::asset_urls() as $type => $urls ) { $assets[ $type ] = array_values( array_unique( array_merge( isset( $assets[ $type ] ) && is_array( $assets[ $type ] ) ? $assets[ $type ] : array(), $urls ) ) ); }
        return $assets;
    }

    public static function frontend_assets() {
        if ( ! wp_script_is( 'hmdia-registration-front', 'enqueued' ) ) { return; }
        if ( self::enabled() || self::design_steps_enabled( false, 'registration' ) || self::design_steps_enabled( false, 'contact' ) ) {
            self::enqueue_frontend();
        }
    }

    public static function enqueue_frontend( $post_submission = false ) {
        wp_enqueue_style( 'hmdia-registration-form-flows', HMDIA_REGISTRATION_URL . 'assets/css/form-flows.css', array(), HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/form-flows.css' ), 0, 12 ) );
        $standalone = $post_submission && ! wp_script_is( 'hmdia-registration-front', 'registered' );
        $dependencies = is_admin() || $standalone ? array() : array( 'hmdia-registration-front' );
        wp_enqueue_script( 'hmdia-registration-form-flows', HMDIA_REGISTRATION_URL . 'assets/js/form-flows.js', $dependencies, HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/form-flows.js' ), 0, 12 ), true );
    }

    public static function step_editor_strings() {
        return array(
            /* translators: %d: Step number. */
            'stepNumber' => __( 'Step %d', 'hmdia-login-registration' ),
            /* translators: %s: Form field label. */
            'addStepAfter' => __( 'Add step after %s', 'hmdia-login-registration' ),
            /* translators: %s: Step title. */
            'previewStep' => __( 'Preview %s', 'hmdia-login-registration' ),
            'renameStep' => __( 'Rename', 'hmdia-login-registration' ),
            'stepStyle' => __( 'Step style', 'hmdia-login-registration' ),
            'progressStyle' => __( 'Progress bar', 'hmdia-login-registration' ),
            'numberedStyle' => __( 'Numbered steps', 'hmdia-login-registration' ),
            /* translators: %s: Step title. */
            'renameNamedStep' => __( 'Rename %s', 'hmdia-login-registration' ),
            'removeStep' => __( 'Remove', 'hmdia-login-registration' ),
            /* translators: %s: Step title. */
            'removeNamedStep' => __( 'Remove %s', 'hmdia-login-registration' ),
            'stepName' => __( 'Step name', 'hmdia-login-registration' ),
            'stepNameRequired' => __( 'Enter a step name.', 'hmdia-login-registration' ),
            'saveStepName' => __( 'Save name', 'hmdia-login-registration' ),
            'cancelStepName' => __( 'Cancel', 'hmdia-login-registration' ),
            /* translators: %s: Step label and title. */
            'continuedStep' => __( '%s continued', 'hmdia-login-registration' ),
            'legacyStepGuidance' => __( 'Click a green + between fields to start a new step.', 'hmdia-login-registration' ),
            'stepEnable' => __( 'Turn on Multi-step form to add steps.', 'hmdia-login-registration' ),
            'stepRequiresPro' => __( 'Activate a current HMDIA Pro license to add form steps.', 'hmdia-login-registration' ),
            'stepAlreadyStarts' => __( 'A step already starts here.', 'hmdia-login-registration' ),
            'stepNeedsPreviousField' => __( 'Add a field before starting a new step.', 'hmdia-login-registration' ),
            /* translators: %d: Maximum number of steps. */
            'stepLimit' => __( 'This form has the maximum of %d steps. Remove a step to add another.', 'hmdia-login-registration' ),
            'stepNeedsFields' => __( 'Add at least two fields to create a step break.', 'hmdia-login-registration' ),
        );
    }

    public static function admin_assets( $hook ) {
        if ( 'toplevel_page_hmdia-registration-settings' !== $hook || ! current_user_can( 'manage_options' ) ) { return; }
        wp_enqueue_style( 'hmdia-registration-form-flows-admin', HMDIA_REGISTRATION_URL . 'assets/css/form-flows-admin.css', array( 'hmdia-registration-admin' ), HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/form-flows-admin.css' ), 0, 12 ) );
        wp_register_script( 'hmdia-registration-step-editor-admin', HMDIA_REGISTRATION_URL . 'assets/js/step-editor-admin.js', array(), HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/step-editor-admin.js' ), 0, 12 ), true );
        wp_enqueue_script( 'hmdia-registration-form-flows-admin', HMDIA_REGISTRATION_URL . 'assets/js/form-flows-admin.js', array( 'hmdia-registration-admin', 'hmdia-registration-step-editor-admin' ), HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/form-flows-admin.js' ), 0, 12 ), true );
        wp_localize_script( 'hmdia-registration-form-flows-admin', 'HMDIA_Pro_FormFlows_Admin', self::step_editor_strings() + array(
            'conditionalHeading' => __( 'Conditional fields', 'hmdia-login-registration' ),
            'conditionalGroupHeading' => __( 'Conditional group', 'hmdia-login-registration' ),
            'conditionalHelp' => __( 'Show custom fields only when their rules match.', 'hmdia-login-registration' ),
            'conditionTarget' => __( 'Field to show', 'hmdia-login-registration' ),
            'conditionAdd' => __( 'Add condition', 'hmdia-login-registration' ),
            'conditionMatch' => __( 'Show when', 'hmdia-login-registration' ),
            'conditionAll' => __( 'All rules match', 'hmdia-login-registration' ),
            'conditionAny' => __( 'Any rule matches', 'hmdia-login-registration' ),
            'conditionField' => __( 'Field', 'hmdia-login-registration' ),
            'conditionOperator' => __( 'Condition', 'hmdia-login-registration' ),
            'conditionValue' => __( 'Value', 'hmdia-login-registration' ),
            'conditionAddRule' => __( 'Add rule', 'hmdia-login-registration' ),
            'conditionRemoveRule' => __( 'Remove rule', 'hmdia-login-registration' ),
            'conditionRemove' => __( 'Remove condition', 'hmdia-login-registration' ),
            'conditionNoFields' => __( 'Add another text or choice field to create conditions.', 'hmdia-login-registration' ),
            'conditionChooseValue' => __( 'Choose a value', 'hmdia-login-registration' ),
            'conditionChecked' => __( 'Checked', 'hmdia-login-registration' ),
            'conditionEquals' => __( 'Is', 'hmdia-login-registration' ),
            'conditionNotEquals' => __( 'Is not', 'hmdia-login-registration' ),
            'conditionContains' => __( 'Contains', 'hmdia-login-registration' ),
            'conditionNotContains' => __( 'Does not contain', 'hmdia-login-registration' ),
            'conditionIsEmpty' => __( 'Is empty', 'hmdia-login-registration' ),
            'conditionNotEmpty' => __( 'Is not empty', 'hmdia-login-registration' ),
            'conditionInvalid' => __( 'Check the conditional field rules.', 'hmdia-login-registration' ),
            'conditionRuleLimit' => __( 'Use up to 5 rules per field and 100 rules per form.', 'hmdia-login-registration' ),
            'conditionProtected' => __( 'This field is required for authentication and cannot be conditional.', 'hmdia-login-registration' ),
            'conditionShowField' => __( 'Show this field when…', 'hmdia-login-registration' ),
            'conditionShowGroup' => __( 'Show this group when…', 'hmdia-login-registration' ),
            'conditionValueLimit' => __( 'Use up to 200 characters without control characters.', 'hmdia-login-registration' ),
        ) );
        self::enqueue_frontend();
    }

    public static function render_contact_editor( $form_id, $fields ) {
        self::render_editor( 'contact', $fields, $form_id );
    }

    private static function step_style( $surface, $form_id ) {
        $value = 'registration' === $surface
            ? HMDIA_Registration_Settings::get( 'reg_step_style' )
            : ( HMDIA_Registration_Contact_Form::settings( $form_id )['step_style'] ?? '' );
        return 'numbered' === $value ? 'numbered' : 'progress';
    }

    public static function render_editor( $surface, $provided_schema = null, $form_id = 0 ) {
        if ( ! self::surface_enabled( $surface, $form_id ) || ! current_user_can( 'manage_options' ) ) { return; }
        $schema = self::schema( $surface, 'contact' === $surface && is_array( $provided_schema ) ? array( 'fields' => $provided_schema ) : null );
        $flow = $form_id ? self::additional_contact_settings( $form_id, $schema ) : self::settings( $surface, $schema );
        $name = self::INPUT . '[' . $surface . ']';
        $style_name = 'registration' === $surface ? 'sav[reg_step_style]' : 'hmdia_contact[step_style]';
        $id = 'hmdia-pro-flow-' . $surface;
        $conditions_supported = self::enabled() && self::supports_conditions();
        if ( ! $conditions_supported ) {
            $flow['conditions'] = array();
        }
        ?>
        <div id="<?php echo esc_attr( $id ); ?>" hidden
            data-hmdia-pro-flow-can-add="<?php echo self::can_add_steps( $surface, $form_id ) ? '1' : '0'; ?>" data-hmdia-pro-flow-editor="<?php echo esc_attr( $surface ); ?>" data-hmdia-pro-flow-contact-id="<?php echo esc_attr( (string) $form_id ); ?>" data-hmdia-pro-conditions-supported="<?php echo $conditions_supported ? '1' : '0'; ?>" data-hmdia-pro-all-condition-targets="<?php echo self::supports_all_condition_targets() ? '1' : '0'; ?>" data-hmdia-pro-flow-max-steps="<?php echo esc_attr( (string) self::MAX_STEPS ); ?>" data-hmdia-pro-flow-schema="<?php echo esc_attr( wp_json_encode( $schema ) ); ?>" data-sav-settings-dirty-fields="<?php echo esc_attr( wp_json_encode( array( $name, $style_name ) ) ); ?>">
            <input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( wp_json_encode( $flow ) ); ?>" data-hmdia-pro-flow-payload>
            <input type="hidden" name="<?php echo esc_attr( $style_name ); ?>" value="<?php echo esc_attr( self::step_style( $surface, $form_id ) ); ?>" data-hmdia-pro-flow-style>
            <?php if ( $conditions_supported ) : ?><div data-hmdia-pro-flow-conditions></div><?php endif; ?>
        </div>
        <?php
    }

    public static function render_contact_markup( $form_id, $fields, $preview ) {
        self::render_markup( 'contact', $fields, $preview, $form_id );
    }

    public static function render_markup( $surface, $provided_schema = null, $preview = false, $form_id = 0 ) {
        if ( ! self::surface_enabled( $surface, $form_id ) ) { return; }
        $schema = self::schema( $surface, 'contact' === $surface && is_array( $provided_schema ) ? array( 'fields' => $provided_schema ) : null );
        $flow = $form_id ? self::additional_contact_settings( $form_id, $schema ) : self::settings( $surface, $schema );
        $preview = (bool) $preview || is_admin();
        $conditions_supported = self::enabled() && self::supports_conditions();
        $conditions = $conditions_supported ? $flow['conditions'] : array();
        if ( ( ! $flow['enabled'] || ! $flow['steps'] ) && ! $conditions && ! $preview ) { return; }
        self::enqueue_frontend();
        $parent_url = $preview ? wp_parse_url( admin_url( '/' ) ) : array();
        $parent_origin = isset( $parent_url['scheme'], $parent_url['host'] ) ? $parent_url['scheme'] . '://' . $parent_url['host'] . ( isset( $parent_url['port'] ) ? ':' . $parent_url['port'] : '' ) : '';
        $config = array( 'enabled' => $flow['enabled'], 'surface' => $surface, 'formId' => (string) $form_id, 'steps' => $preview ? $flow['steps'] : HMDIA_Registration_Multilingual::step_text( $flow['steps'], $surface, 'registration' === $surface ? HMDIA_Registration_Forms::active() : $form_id ), 'assignments' => $flow['assignments'], 'fields' => $schema, 'conditions' => $conditions, 'conditionsSupported' => $conditions_supported, 'preview' => (bool) $preview, 'parentOrigin' => $parent_origin );
        $config['strings'] = array(
            'next' => __( 'Next', 'hmdia-login-registration' ),
            'back' => __( 'Back', 'hmdia-login-registration' ),
            /* translators: 1: Current step number, 2: Total steps, 3: Current step label. */
            'stepStatus' => __( 'Step %1$d of %2$d: %3$s', 'hmdia-login-registration' ),
            'progress' => __( 'Form progress', 'hmdia-login-registration' ),
        );
        $config['stepStyle'] = self::step_style( $surface, $form_id );
        echo '<div hidden data-hmdia-pro-form-flow="' . esc_attr( $surface ) . '" data-hmdia-pro-flow-config="' . esc_attr( wp_json_encode( $config ) ) . '"></div>';
    }
}
