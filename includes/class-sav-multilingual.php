<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Keep language selection at the public presentation boundary. */
final class HMDIA_Registration_Multilingual {
    public const GROUP = 'HMDIA Login & Registration';

    public static function bootstrap() {
        add_action( 'admin_init', array( __CLASS__, 'register_saved_text' ), 30 );
        // Settings read by an early bootstrap hook precede the active site language.
        add_action( 'pll_language_defined', array( 'HMDIA_Registration_Settings', 'clear_cache' ), 100 );
        add_action( 'wpml_language_has_switched', array( 'HMDIA_Registration_Settings', 'clear_cache' ), 100 );
    }

    public static function register_saved_text() {
        if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || ( ! function_exists( 'pll_register_string' ) && ! has_action( 'wpml_register_single_string' ) ) ) {
            return;
        }
        $settings = get_option( 'hmdia_registration_settings', array() );
        foreach ( (array) ( $settings['reg_custom_fields'] ?? array() ) as $field ) {
            if ( is_array( $field ) && ! empty( $field['key'] ) ) {
                self::field_text( $field, 'Registration', true );
            }
        }
        foreach ( $settings[ HMDIA_Registration_Forms::KEY ]['items'] ?? array() as $id => $form ) {
            if ( ! $id ) { continue; }
            $context = self::registration_context( $id );
            foreach ( $form['settings']['reg_custom_fields'] ?? array() as $field ) {
                if ( ! empty( $field['key'] ) ) {
                    self::field_text( $field, $context, true );
                }
            }
            self::step_text( $form['flow']['steps'] ?? array(), 'registration', $id, true );
            foreach ( array( 'reg_title', 'reg_subtitle', 'reg_button', 'reg_passwordless_button' ) as $key ) {
                self::text( $form['settings'][ $key ] ?? '', $context . ' / ' . $key, true );
            }
        }
        foreach ( HMDIA_Registration_Contact_Form::form_choices() as $form_id => $unused ) {
            // Register only actual saved custom values, not runtime gettext defaults.
            $record = $form_id ? HMDIA_Registration_Contact_Form::stored_form( $form_id ) : array();
            $form = $form_id ? ( $record['settings'] ?? array() ) : get_option( HMDIA_Registration_Contact_Form::OPTION, array() );
            $context = self::contact_context( $form_id );
            foreach ( array( 'title', 'subtitle', 'button', 'success_message' ) as $key ) {
                self::text( $form[ $key ] ?? '', $context . ' / ' . $key, true );
            }
            foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
                if ( is_array( $field ) && ! empty( $field['key'] ) ) {
                    self::field_text( $field, $context, true );
                }
            }
            if ( $form_id ) {
                self::step_text( (array) ( $record['flow']['steps'] ?? array() ), 'contact', $form_id, true );
            }
        }
        $flows = get_option( HMDIA_Registration_Form_Flows::OPTION, array() );
        foreach ( array( 'registration', 'contact' ) as $surface ) {
            self::step_text( (array) ( $flows[ $surface ]['steps'] ?? array() ), $surface, 0, true );
        }
        do_action( 'hmdia_registration_multilingual_register' );
    }

    /**
     * Look up a bundled source string for the active locale at display time.
     * Callers supply a built-in country name or an exact stock settings/template
     * value. These data-defined source strings ship in the plugin's POT.
     */
    public static function stock_text( $source ) {
        return __( $source, 'hmdia-login-registration' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- Runtime lookup of a stock catalog ID; keep the WordPress gettext filters.
    }

    public static function text( $value, $name, $register = false ) {
        if ( ! is_string( $value ) || '' === $value ) {
            return $value;
        }
        if ( $register ) {
            if ( function_exists( 'pll_register_string' ) ) {
                pll_register_string( $name, $value, self::GROUP, false !== strpos( $value, "\n" ) || false !== strpos( $value, '<' ) );
            } else {
                do_action( 'wpml_register_single_string', self::GROUP, $name, $value );
            }
            return $value;
        }
        if ( is_admin() && ! wp_doing_ajax() ) {
            return $value;
        }
        $translated = function_exists( 'pll__' )
            ? pll__( $value )
            : apply_filters( 'wpml_translate_single_string', $value, self::GROUP, $name );
        return is_string( $translated ) && '' !== trim( $translated ) ? $translated : $value;
    }

    public static function field_text( $field, $context, $register = false ) {
        $name = $context . ' / ' . $field['key'];
        $field = self::field_labels( $field, $name, $register );
        foreach ( array_values( (array) ( $field['table_columns'] ?? array() ) ) as $index => $column ) {
            if ( is_array( $column ) ) {
                $field['table_columns'][ $index ] = self::field_labels( $column, $name . ' / column ' . ( $index + 1 ), $register );
            }
        }
        // Fixed row labels are copied to the view without changing form submission data.
        foreach ( (array) ( $field['table_rows'] ?? array() ) as $index => $label ) {
            $field['table_row_labels'][ $index ] = self::text( $label, $name . ' / row ' . ( (int) $index + 1 ), $register );
        }
        return $field;
    }

    private static function field_labels( $field, $name, $register ) {
        foreach ( array( 'label', 'placeholder', 'html_content', 'description' ) as $key ) {
            if ( isset( $field[ $key ] ) ) {
                $field[ $key ] = self::text( $field[ $key ], $name . ' / ' . $key, $register );
            }
        }
        foreach ( (array) ( $field['options'] ?? array() ) as $value ) {
            if ( is_string( $value ) ) {
                $field['option_labels'][ $value ] = self::text( $value, $name . ' / option ' . hash( 'sha256', $value ), $register );
            }
        }
        return $field;
    }

    public static function registration_context( $id = null ) {
        $id = $id ?? HMDIA_Registration_Forms::active();
        return $id ? 'Registration ' . $id : 'Registration';
    }

    public static function contact_context( $form_id ) {
        return $form_id ? 'Contact ' . $form_id : 'Contact';
    }

    public static function step_text( $labels, $surface, $form_id, $register = false ) {
        $context = 'contact' === $surface ? self::contact_context( $form_id ) : self::registration_context( $form_id );
        foreach ( $labels as $index => $label ) {
            $labels[ $index ] = self::text( $label, $context . ' / step ' . ( (int) $index + 1 ), $register );
        }
        return $labels;
    }

    /** Resolve only a published translation linked to the administrator's page selection. */
    public static function page_id( $page_id ) {
        $page_id = absint( $page_id );
        if ( ! $page_id || ( is_admin() && ! wp_doing_ajax() ) || ( ! function_exists( 'pll_get_post' ) && ! has_filter( 'wpml_object_id' ) ) || 'publish' !== get_post_status( $page_id ) ) {
            return $page_id;
        }
        $translated = function_exists( 'pll_get_post' )
            ? pll_get_post( $page_id )
            : apply_filters( 'wpml_object_id', $page_id, 'page', true );
        if ( $translated && $page_id !== (int) $translated && 'page' === get_post_type( $translated ) && 'publish' === get_post_status( $translated ) ) {
            return (int) $translated;
        }
        return $page_id;
    }

    /** Cover linked translations even when a REST or collection query has no current language. */
    public static function linked_page_ids( $page_id ) {
        $page_id = absint( $page_id );
        if ( ! $page_id ) {
            return array();
        }
        $ids = array();
        if ( function_exists( 'pll_get_post_translations' ) ) {
            $ids = (array) pll_get_post_translations( $page_id );
        } elseif ( has_filter( 'wpml_element_trid' ) && has_filter( 'wpml_get_element_translations' ) ) {
            $group = absint( apply_filters( 'wpml_element_trid', null, $page_id, 'post_page' ) );
            if ( $group ) {
                $records = (array) apply_filters( 'wpml_get_element_translations', null, $group, 'post_page' );
                $ids = array_column( $records, 'element_id' );
            }
        }
        $linked = array( $page_id );
        foreach ( $ids as $id ) {
            $id = is_scalar( $id ) ? absint( $id ) : 0;
            if ( $id && $id !== $page_id && 'page' === get_post_type( $id ) ) {
                $linked[] = $id;
            }
        }
        return array_values( array_unique( $linked ) );
    }

    public static function page_url( $page_id ) {
        return self::localized_url( get_permalink( self::page_id( $page_id ) ) );
    }

    public static function uses_translated_pages() {
        return function_exists( 'pll_get_post' ) || has_filter( 'wpml_object_id' ) || class_exists( 'TRP_Translate_Press' );
    }

    public static function localized_url( $url ) {
        if ( ! $url || ( is_admin() && ! wp_doing_ajax() ) || ! class_exists( 'TRP_Translate_Press' ) || ! method_exists( 'TRP_Translate_Press', 'get_trp_instance' ) ) {
            return $url;
        }
        $converter = TRP_Translate_Press::get_trp_instance()->get_component( 'url_converter' );
        if ( ! is_object( $converter ) || ! method_exists( $converter, 'get_url_for_language' ) ) {
            return $url;
        }
        $translated = $converter->get_url_for_language( null, $url, '' );
        return is_string( $translated ) && $translated ? $translated : $url;
    }
}
