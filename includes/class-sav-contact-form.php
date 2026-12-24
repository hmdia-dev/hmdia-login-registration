<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-sav-contact-table.php';

/**
 * Isolated public Contact Form surface.
 *
 * This class owns only contact-form rendering, validation, delivery and its
 * settings. It never participates in credential validation, authentication,
 * registration, sessions, cookies or redirect resolution.
 */
final class HMDIA_Registration_Contact_Form {
    const OPTION = 'hmdia_registration_contact_form_settings';
    const MULTIPLE_API_VERSION = 1;
    const DESIGNER_PREVIEW_SHORTCODE = true;
    const COMPLETED_FORM_HOOK = true;
    const POST_TYPE = 'hmdia_contact_form';
    const FORM_META = '_hmdia_contact_form_settings';
    const COPY_RECIPIENT_KEYS = array( 'email_admin_cc', 'email_admin_bcc', 'email_user_cc', 'email_user_bcc' );
    const SPAM_DEFAULTS = array( 'captcha_enabled' => 0, 'honeypot_enabled' => 1 );
    const LEGACY_SPAM_OPTION = 'hmdia_registration_contact_spam_legacy_defaults';
    const LEGACY_WIDTH_DEFAULTS = array( 'max_width' => 620, 'max_width_unit' => 'px' );
    const TEXTAREA_ROWS_DEFAULT = 5;
    const TEXTAREA_ROWS_MIN = 2;
    const TEXTAREA_ROWS_MAX = 20;
    const FIELD_LIMIT = 30;
    const GROUP_LIMIT = 10;

    private $frontend;
    private static $posted_fields;
    private static $validated_fields;

    public function __construct( HMDIA_Registration_Frontend $frontend ) {
        $this->frontend = $frontend;

        add_action( 'init', array( __CLASS__, 'capture_legacy_spam_defaults' ), 5 );
        add_action( 'init', array( $this, 'register_shortcode' ) );
        add_action( 'wp_ajax_nopriv_hmdia_registration_contact_submit', array( $this, 'submit' ) );
        add_action( 'wp_ajax_hmdia_registration_contact_submit', array( $this, 'submit' ) );
        add_action( 'hmdia_settings_saved', array( __CLASS__, 'save_settings' ), 20, 3 );
        add_action( 'hmdia_settings_section_reset', array( __CLASS__, 'reset_settings' ) );
        add_filter( 'hmdia_registration_settings_extension_error', array( __CLASS__, 'validate_field_keys' ), 5 );
        add_filter( 'hmdia_registration_settings_extension_error', array( __CLASS__, 'validate_default_email_copies' ), 5 );

        add_filter( 'hmdia_email_types', array( __CLASS__, 'email_types' ) );
        add_filter( 'hmdia_email_preview_types', array( __CLASS__, 'email_preview_types' ) );
        add_filter( 'hmdia_email_preview_template', array( __CLASS__, 'email_preview_template' ), 10, 3 );
        add_filter( 'hmdia_email_preview_variables', array( __CLASS__, 'email_preview_variables' ), 10, 2 );
    }

    public static function defaults() {
        return array(
            'enabled'                 => 0,
            'title'                   => __( 'Contact us', 'hmdia-login-registration' ),
            'subtitle'                => __( 'Send us a message and we will get back to you.', 'hmdia-login-registration' ),
            'button'                  => __( 'Send message', 'hmdia-login-registration' ),
            'step_style'              => 'progress',
            'success_message'         => __( 'Thanks — your message has been sent.', 'hmdia-login-registration' ),
            'recipient_email'         => sanitize_email( get_option( 'admin_email' ) ),
            'store_submissions'       => 1,
            'retention_days'          => 180,
            'max_width'               => 100,
            'max_width_unit'          => '%',
            'background'              => '#ffffff',
            'text'                    => '#1f2937',
            'muted'                   => '#64748b',
            'border_width'            => 1,
            'border'                  => '#dbe4ff',
            'radius'                  => 14,
            'padding_top'             => 36,
            'padding_right'           => 36,
            'padding_bottom'          => 36,
            'padding_left'            => 36,
            'label_font_size'         => 13,
            'label_font_weight'       => 600,
            'label_color'             => '#1f2937',
            'required_mark_color'     => '#dc2626',
            'label_margin_top'        => 0,
            'label_margin_right'      => 0,
            'label_margin_bottom'     => 0,
            'label_margin_left'       => 0,
            'field_background'        => '#ffffff',
            'field_text'              => '#111827',
            'field_font_size'         => 15,
            'field_font_weight'       => 450,
            'field_padding_top'       => 10,
            'field_padding_right'     => 12,
            'field_padding_bottom'    => 10,
            'field_padding_left'      => 12,
            'field_border_width'      => 1,
            'field_border_style'      => 'solid',
            'field_border'            => '#d1d5db',
            'field_radius'            => 9,
            'button_background'       => '#4f46e5',
            'button_text'             => '#ffffff',
            'button_font_size'        => 15,
            'button_font_weight'      => 700,
            'button_padding_top'      => 12,
            'button_padding_right'    => 18,
            'button_padding_bottom'   => 12,
            'button_padding_left'     => 18,
            'button_border_width'     => 0,
            'button_border'           => '#4f46e5',
            'button_radius'           => 10,
            'email_admin_active'      => 1,
            'email_admin_subject'     => __( 'New contact message from {name}', 'hmdia-login-registration' ),
            'email_admin_body'        => __( '<h2>New contact message</h2><p>A new message was submitted through {site_name}.</p><p><strong>From:</strong> {name} ({email})</p><p><strong>Subject:</strong> {subject}</p>{all_fields}', 'hmdia-login-registration' ),
            'email_admin_cc'          => '',
            'email_admin_bcc'         => '',
            'email_user_active'       => 1,
            'email_user_subject'      => __( 'We received your message', 'hmdia-login-registration' ),
            'email_user_body'         => __( '<h2>Thanks for contacting us</h2><p>Hello {name},</p><p>We received your message and will reply as soon as possible.</p><p><strong>Your subject:</strong> {subject}</p>', 'hmdia-login-registration' ),
            'email_user_cc'           => '',
            'email_user_bcc'          => '',
            'fields'                  => self::default_fields(),
        ) + self::SPAM_DEFAULTS;
    }

    private static function default_fields() {
        return array(
            array( 'key' => 'name', 'type' => 'text', 'label' => __( 'Name', 'hmdia-login-registration' ), 'placeholder' => __( 'Your name', 'hmdia-login-registration' ), 'required' => 1, 'options' => array() ),
            array( 'key' => 'email', 'type' => 'email', 'label' => __( 'Email address', 'hmdia-login-registration' ), 'placeholder' => __( 'you@example.com', 'hmdia-login-registration' ), 'required' => 1, 'options' => array() ),
            array( 'key' => 'phone', 'type' => 'tel', 'label' => __( 'Phone number', 'hmdia-login-registration' ), 'placeholder' => '', 'required' => 0, 'options' => array(), 'default_country' => self::phone_default_country() ),
            array( 'key' => 'subject', 'type' => 'text', 'label' => __( 'Subject', 'hmdia-login-registration' ), 'placeholder' => __( 'How can we help?', 'hmdia-login-registration' ), 'required' => 1, 'options' => array() ),
            array( 'key' => 'message', 'type' => 'textarea', 'label' => __( 'Message', 'hmdia-login-registration' ), 'placeholder' => __( 'Write your message…', 'hmdia-login-registration' ), 'required' => 1, 'options' => array() ),
        );
    }

    /**
     * Match a built-in field by its non-editable type and default label.
     *
     * This is only used to repair legacy numeric keys. The field builder
     * uses the original stored identity to identify the built-in fields.
     */
    private static function core_field_role( $field ) {
        if ( ! is_array( $field ) ) {
            return '';
        }

        $type  = isset( $field['type'] ) ? sanitize_key( (string) $field['type'] ) : '';
        $label = isset( $field['label'] ) ? strtolower( trim( sanitize_text_field( (string) $field['label'] ) ) ) : '';
        $english_labels = array(
            'name'    => 'name',
            'email'   => 'email address',
            'phone'   => 'phone number',
            'subject' => 'subject',
            'message' => 'message',
        );

        foreach ( self::default_fields() as $default_field ) {
            $role = $default_field['key'];
            if ( $type !== $default_field['type'] ) {
                continue;
            }
            $default_label = strtolower( trim( sanitize_text_field( (string) $default_field['label'] ) ) );
            if ( $label === $default_label || ( isset( $english_labels[ $role ] ) && $label === $english_labels[ $role ] ) ) {
                return $role;
            }
        }

        return '';
    }

    private static function numeric_field_key( $key ) {
        return 1 === preg_match( '/^\d+(?:_\d+)?$/', sanitize_key( (string) $key ) );
    }

    private static function empty_field_options( $options ) {
        if ( is_string( $options ) ) {
            $options = preg_split( '/\r\n|\r|\n/', $options );
        }
        if ( ! is_array( $options ) ) {
            return true;
        }
        foreach ( $options as $option ) {
            if ( is_scalar( $option ) && '' !== trim( (string) $option ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Identify only the stock Email/Message rows added by sanitize_fields().
     */
    private static function stock_required_fallback( $field, $role ) {
        if ( ! is_array( $field ) || ! in_array( $role, array( 'email', 'message' ), true ) ) {
            return false;
        }
        if ( ! isset( $field['key'] ) || $role !== sanitize_key( (string) $field['key'] ) || $role !== self::core_field_role( $field ) ) {
            return false;
        }

        $defaults = array();
        foreach ( self::default_fields() as $default_field ) {
            $defaults[ $default_field['key'] ] = $default_field;
        }
        if ( ! isset( $defaults[ $role ] ) ) {
            return false;
        }

        $placeholder = isset( $field['placeholder'] ) ? trim( sanitize_text_field( (string) $field['placeholder'] ) ) : '';
        $allowed_placeholders = array( trim( sanitize_text_field( (string) $defaults[ $role ]['placeholder'] ) ) );
        if ( 'email' === $role ) {
            $allowed_placeholders[] = 'you@example.com';
        } else {
            $allowed_placeholders[] = 'Write your message…';
            $allowed_placeholders[] = 'Write your message...';
        }

        return in_array( $placeholder, array_unique( $allowed_placeholders ), true )
            && ! empty( $field['required'] )
            && self::empty_field_options( isset( $field['options'] ) ? $field['options'] : array() )
            && ( ! isset( $field['layout'] ) || '' === sanitize_key( (string) $field['layout'] ) )
            && ( ! isset( $field['column'] ) || 0 === absint( $field['column'] ) );
    }

    /**
     * Restore malformed numeric field keys without rewriting field content.
     *
     * Strict mode fingerprints only the known 2.0.36–2.0.39 six-row shape
     * and is used by the database migration. Normal mode also prevents a
     * malformed future save from persisting numeric-only identifiers.
     */
    private static function repair_invalid_field_keys( $raw_fields, &$changed, $strict = false ) {
        $changed = false;
        if ( ! is_array( $raw_fields ) ) {
            return $raw_fields;
        }

        $fields = array_values( $raw_fields );
        $numeric = array();
        $canonical = array();
        foreach ( $fields as $index => $field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }
            $key = isset( $field['key'] ) ? sanitize_key( (string) $field['key'] ) : '';
            if ( self::numeric_field_key( $key ) ) {
                $numeric[] = array(
                    'index' => $index,
                    'key'   => $key,
                    'role'  => self::core_field_role( $field ),
                );
            } elseif ( in_array( $key, array( 'name', 'email', 'phone', 'subject', 'message' ), true ) ) {
                if ( ! isset( $canonical[ $key ] ) ) {
                    $canonical[ $key ] = array();
                }
                $canonical[ $key ][] = $index;
            }
        }

        $known_signature = false;
        if ( 4 === count( $numeric ) ) {
            $signature_keys  = wp_list_pluck( $numeric, 'key' );
            $signature_roles = wp_list_pluck( $numeric, 'role' );
            $known_signature = array( '0', '0_2', '0_3', '0_4' ) === $signature_keys
                && array( 'name', 'email', 'subject', 'message' ) === $signature_roles
                && empty( $canonical['name'] )
                && empty( $canonical['subject'] )
                && 1 === count( isset( $canonical['email'] ) ? $canonical['email'] : array() )
                && 1 === count( isset( $canonical['message'] ) ? $canonical['message'] : array() );

            if ( $known_signature ) {
                foreach ( array( 'email', 'message' ) as $required_role ) {
                    $candidate_index = 0;
                    foreach ( $numeric as $candidate ) {
                        if ( $required_role === $candidate['role'] ) {
                            $candidate_index = $candidate['index'];
                            break;
                        }
                    }
                    $fallback_index = $canonical[ $required_role ][0];
                    if ( $fallback_index <= $candidate_index || ! self::stock_required_fallback( $fields[ $fallback_index ], $required_role ) ) {
                        $known_signature = false;
                        break;
                    }
                }
            }
        }

        if ( $strict && ! $known_signature ) {
            return $raw_fields;
        }

        $remove = array();
        $claimed_roles = array();
        foreach ( $numeric as $position => $candidate ) {
            $index = $candidate['index'];
            $role  = $candidate['role'];
            $mapped = false;

            if ( '' !== $role && empty( $claimed_roles[ $role ] ) ) {
                $conflicts = isset( $canonical[ $role ] ) ? $canonical[ $role ] : array();
                if ( empty( $conflicts ) ) {
                    $fields[ $index ]['key'] = $role;
                    $claimed_roles[ $role ] = true;
                    $mapped = true;
                } elseif ( $known_signature && in_array( $role, array( 'email', 'message' ), true ) && 1 === count( $conflicts ) ) {
                    $fallback_index = $conflicts[0];
                    if ( $fallback_index > $index && self::stock_required_fallback( $fields[ $fallback_index ], $role ) ) {
                        $fields[ $index ]['key'] = $role;
                        $remove[ $fallback_index ] = true;
                        $claimed_roles[ $role ] = true;
                        $mapped = true;
                    }
                }
            }

            if ( ! $mapped ) {
                $fields[ $index ]['key'] = 'field_' . ( $position + 1 );
            }
            $changed = true;
        }

        if ( $remove ) {
            foreach ( array_keys( $remove ) as $index ) {
                unset( $fields[ $index ] );
            }
        }

        return array_values( $fields );
    }

    /**
     * One-time 2.0.40 repair for the exact corrupted saved-field signature.
     */
    public static function migrate_corrupted_field_keys_20040() {
        $saved = get_option( self::OPTION, null );
        if ( ! is_array( $saved ) || ! isset( $saved['fields'] ) || ! is_array( $saved['fields'] ) ) {
            return true;
        }

        $changed = false;
        $fields = self::repair_invalid_field_keys( $saved['fields'], $changed, true );
        if ( ! $changed ) {
            return true;
        }

        $saved['fields'] = $fields;
        if ( ! update_option( self::OPTION, $saved, false ) ) {
            $persisted = get_option( self::OPTION, array() );
            if ( ! is_array( $persisted ) || ! isset( $persisted['fields'] ) || $fields !== $persisted['fields'] ) {
                return false;
            }
        }

        self::purge_page_cache();
        return true;
    }

    private static function collect_shortcode_option_tokens( $value, &$tokens, $path = array(), $depth = 0 ) {
        if ( $depth >= 12 || count( $tokens ) >= 20 || ! is_array( $value ) ) {
            return;
        }
        foreach ( $value as $key => $child ) {
            if ( count( $tokens ) >= 20 ) {
                break;
            }
            $segment = is_scalar( $key ) ? trim( (string) $key ) : '';
            $child_path = $path;
            if ( '' !== $segment ) {
                $child_path[] = $segment;
            }
            if ( is_array( $child ) ) {
                self::collect_shortcode_option_tokens( $child, $tokens, $child_path, $depth + 1 );
                continue;
            }
            if ( ! is_scalar( $child ) || false === strpos( (string) $child, '[hmdia_contact_form' ) ) {
                continue;
            }
            if ( '' !== $segment && strlen( $segment ) <= 120 ) {
                $tokens[] = $segment;
            }
            $path_token = implode( '::', $child_path );
            if ( '' !== $path_token && strlen( $path_token ) <= 240 ) {
                $tokens[] = $path_token;
            }
        }
    }

    /**
     * Find published URLs that render the shortcode directly or through a
     * dynamic page-builder reference to an option containing the shortcode.
     */
    private static function contact_page_cache_urls() {
        global $wpdb;

        $tokens = array( '[hmdia_contact_form' );
        if ( isset( $wpdb->options ) ) {
            $option_rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_value LIKE %s LIMIT 50",
                    '%' . $wpdb->esc_like( '[hmdia_contact_form' ) . '%'
                ),
                ARRAY_A
            );
            foreach ( is_array( $option_rows ) ? $option_rows : array() as $option_row ) {
                $value = isset( $option_row['option_value'] ) ? maybe_unserialize( $option_row['option_value'] ) : null;
                $option_name = isset( $option_row['option_name'] ) ? trim( (string) $option_row['option_name'] ) : '';
                if ( is_array( $value ) ) {
                    self::collect_shortcode_option_tokens( $value, $tokens, '' !== $option_name ? array( $option_name ) : array() );
                } elseif ( is_scalar( $value ) && false !== strpos( (string) $value, '[hmdia_contact_form' ) && '' !== $option_name && strlen( $option_name ) <= 120 ) {
                    $tokens[] = $option_name;
                }
            }
        }
        $tokens = array_slice( array_values( array_unique( array_filter( $tokens ) ) ), 0, 21 );

        $conditions = array();
        $parameters = array();
        foreach ( $tokens as $token ) {
            $like = '%' . $wpdb->esc_like( $token ) . '%';
            $conditions[] = 'LIKE %s';
            $parameters[] = $like;
        }
        if ( ! $conditions ) {
            return array();
        }

        $content_conditions = implode( ' OR ', array_map( static function ( $condition ) {
            return 'post_content ' . $condition;
        }, $conditions ) );
        $meta_conditions = implode( ' OR ', array_map( static function ( $condition ) {
            return 'pm.meta_value ' . $condition;
        }, $conditions ) );
        // Table identifiers come from wpdb; condition fragments are fixed LIKE
        // placeholders, and all search values are bound by prepare() below.
        $content_query = "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND (" . $content_conditions . ') LIMIT 100';
        $meta_query = "SELECT DISTINCT p.ID FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_status = 'publish' AND (" . $meta_conditions . ') LIMIT 100';
        $content_ids = $wpdb->get_col( $wpdb->prepare( $content_query, $parameters ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Internal LIKE %s fragments only; every search value is bound by wpdb::prepare and table names come from wpdb.
        $meta_ids = $wpdb->get_col( $wpdb->prepare( $meta_query, $parameters ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Internal LIKE %s fragments only; every search value is bound by wpdb::prepare and table names come from wpdb.
        $post_ids = array_slice( array_values( array_unique( array_merge( is_array( $content_ids ) ? $content_ids : array(), is_array( $meta_ids ) ? $meta_ids : array() ) ) ), 0, 100 );
        $urls = array();
        foreach ( is_array( $post_ids ) ? $post_ids : array() as $post_id ) {
            $post_type = get_post_type( $post_id );
            $post_type_object = $post_type ? get_post_type_object( $post_type ) : null;
            if ( ! $post_type_object || ( empty( $post_type_object->public ) && empty( $post_type_object->publicly_queryable ) ) ) {
                continue;
            }
            $url = get_permalink( $post_id );
            if ( $url ) {
                $urls[] = esc_url_raw( $url );
            }
        }

        /**
         * Filter the exact URLs invalidated after Contact Form settings change.
         */
        $urls = apply_filters( 'hmdia_contact_form_cache_urls', array_values( array_unique( array_filter( $urls ) ) ) );
        return is_array( $urls ) ? array_values( array_unique( array_filter( array_map( 'esc_url_raw', $urls ) ) ) ) : array();
    }

    /**
     * Purge only affected Super Page Cache/Cloudflare URLs. Passing an empty
     * URL list would flush the whole site, so an empty discovery is a no-op.
     */
    private static function purge_page_cache() {
        static $scheduled = false;
        if ( ! did_action( 'wp_loaded' ) ) {
            if ( ! $scheduled ) {
                $scheduled = true;
                add_action( 'wp_loaded', array( __CLASS__, 'purge_page_cache_after_load' ), 99 );
            }
            return;
        }
        if ( ! has_action( 'swcfpc_purge_cache' ) ) {
            return;
        }
        try {
            $urls = self::contact_page_cache_urls();
            if ( ! $urls ) {
                return;
            }
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Super Page Cache integration hook; its owning plugin defines this exact name.
            do_action( 'swcfpc_purge_cache', $urls );
        } catch ( Throwable $exception ) {
            // A third-party cache failure must never make Contact settings fail.
        }
    }

    public static function purge_page_cache_after_load() {
        self::purge_page_cache();
    }

    public static function multiple_available() {
        return class_exists( 'HMDIA_Login_Pro_Contact_Forms' ) && self::available() && HMDIA_Registration_Features::available( 'multiple-contact-forms' );
    }

    /** Read only plugin-owned records. Also used for retention after Pro is deactivated. */
    public static function stored_form( $form_id ) {
        $post = get_post( $form_id );
        if ( ! $post || self::POST_TYPE !== $post->post_type || 'draft' !== $post->post_status ) {
            return array();
        }
        $record = get_post_meta( $form_id, self::FORM_META, true );
        return is_array( $record ) && isset( $record['name'], $record['settings'] ) && is_string( $record['name'] ) && is_array( $record['settings'] ) ? $record : array();
    }

    public static function form_choices() {
        $choices = array( 0 => __( 'Default contact form', 'hmdia-login-registration' ) );
        if ( self::multiple_available() ) {
            foreach ( HMDIA_Login_Pro_Contact_Forms::additional_forms() as $post ) {
                $record = self::stored_form( $post->ID );
                if ( $record ) {
                    $choices[ $post->ID ] = $record['name'];
                }
            }
        }
        return $choices;
    }

    public static function form_retention_days( $form_id ) {
        $record = $form_id ? self::stored_form( $form_id ) : array( 'settings' => self::settings() );
        return isset( $record['settings']['retention_days'] ) ? (int) $record['settings']['retention_days'] : null;
    }

    private static function selected_designer_form() {
        if ( ! self::multiple_available() ) {
            return 0;
        }
        $form_id = self::parse_form_id( HMDIA_Registration_Security::get_scalar( 'hmdia_contact_form', 20 ) );
        return $form_id > 0 && self::stored_form( $form_id ) ? $form_id : 0;
    }

    public static function parse_form_id( $value ) {
        if ( null === $value || '' === $value || '0' === $value ) {
            return 0;
        }
        return is_scalar( $value ) && preg_match( '/\A[1-9][0-9]*\z/D', (string) $value ) && (string) (int) $value === (string) $value ? (int) $value : -1;
    }

    private static function shortcode_text( $form_id ) {
        return $form_id ? sprintf( '[hmdia_contact_form id="%d"]', $form_id ) : '[hmdia_contact_form]';
    }

    private static function supports_email_copies( $form_id ) {
        return ! $form_id || defined( 'HMDIA_Registration_Contact_Emails::COPY_RECIPIENTS' );
    }

    /** Preserve the effective protection of forms saved before the per-form switches. */
    private static function legacy_spam_defaults() {
        $saved = get_option( 'hmdia_registration_settings', false );
        if ( false === $saved ) {
            return self::SPAM_DEFAULTS;
        }
        $settings = wp_parse_args( is_array( $saved ) ? $saved : array(), HMDIA_Registration_Settings::defaults() );
        $captcha = ! empty( $settings['captcha_contact'] );
        return array(
            'captcha_enabled'  => (int) $captcha,
            'honeypot_enabled' => (int) ( $captcha && ! empty( $settings['honeypot_enabled'] ) ),
        );
    }

    public static function capture_legacy_spam_defaults() {
        if ( false === get_option( self::LEGACY_SPAM_OPTION, false ) ) {
            add_option( self::LEGACY_SPAM_OPTION, self::legacy_spam_defaults(), '', false );
        }
    }

    /**
     * Each missing setting inherits the original policy, independently of
     * other forms and later changes to the global honeypot.
     */
    private static function spam_settings( $input ) {
        $settings = array();
        $legacy = null;
        foreach ( self::SPAM_DEFAULTS as $key => $default ) {
            if ( in_array( $input[ $key ] ?? null, array( 0, '0', false, 1, '1', true ), true ) ) {
                $settings[ $key ] = (int) $input[ $key ];
                continue;
            }
            if ( null === $legacy ) {
                $legacy = get_option( self::LEGACY_SPAM_OPTION, false );
                $legacy = is_array( $legacy ) ? $legacy : self::legacy_spam_defaults();
            }
            $settings[ $key ] = isset( $legacy[ $key ] ) ? (int) (bool) $legacy[ $key ] : $default;
        }
        return $settings;
    }

    public static function settings( $form_id = 0 ) {
        if ( $form_id ) {
            $record = self::multiple_available() && $form_id > 0 ? self::stored_form( $form_id ) : array();
            if ( ! $record ) {
                return array();
            }
            $default = self::settings();
            $email_settings = HMDIA_Registration_Contact_Emails::effective_settings( $form_id, $default );
            $settings = array_replace( $default, $record['settings'], $email_settings, self::spam_settings( $record['settings'] ) );
            // Additional forms own this preference. Older records default to the progress bar.
            $settings['step_style'] = 'numbered' === ( $record['settings']['step_style'] ?? '' ) ? 'numbered' : 'progress';
            foreach ( self::COPY_RECIPIENT_KEYS as $key ) {
                $settings[ $key ] = self::supports_email_copies( $form_id ) ? self::stored_email_copy_list( $email_settings[ $key ] ?? '' ) : '';
            }
            $settings['fields'] = self::sanitize_fields( $settings['fields'] );
            return $settings;
        }
        $saved = get_option( self::OPTION, array() );
        $saved = is_array( $saved ) ? $saved : array();
        $defaults = self::defaults();
        if ( $saved ) {
            $defaults = array_replace( $defaults, self::LEGACY_WIDTH_DEFAULTS );
        }
        // Preserve the visual meaning of 2.0.31 settings without rewriting the
        // option: labels inherited Text color and a future button border should
        // inherit the saved Button background until the administrator chooses it.
        if ( ! array_key_exists( 'label_color', $saved ) && isset( $saved['text'] ) && HMDIA_Registration_Security::sanitize_design_color( $saved['text'] ) ) {
            $defaults['label_color'] = HMDIA_Registration_Security::sanitize_design_color( $saved['text'] );
        }
        if ( ! array_key_exists( 'button_border', $saved ) && isset( $saved['button_background'] ) && HMDIA_Registration_Security::sanitize_design_color( $saved['button_background'] ) ) {
            $defaults['button_border'] = HMDIA_Registration_Security::sanitize_design_color( $saved['button_background'] );
        }
        $settings = array_replace( $defaults, $saved, self::spam_settings( $saved ) );
        foreach ( self::COPY_RECIPIENT_KEYS as $key ) {
            $settings[ $key ] = self::stored_email_copy_list( $settings[ $key ] );
        }
        $settings['fields'] = self::sanitize_fields( isset( $settings['fields'] ) ? $settings['fields'] : array() );
        return $settings;
    }

    public static function available() {
        return class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::available( 'contact-form' );
    }

    /** Keep frontend and preview styles current during same-version maintenance. */
    public static function style_version() {
        return HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/contact-form.css' ), 0, 12 );
    }

    private static function multiselect_strings() {
        return array(
            'placeholder' => __( 'Select options', 'hmdia-login-registration' ),
            'singlePlaceholder' => __( 'Select an option', 'hmdia-login-registration' ),
            /* translators: %s: Selected option label. */
            'removeLabel' => __( 'Remove %s', 'hmdia-login-registration' ),
            /* translators: %d: Number of selected options. */
            'selectedLabel' => __( '%d options selected', 'hmdia-login-registration' ),
            'emptyLabel' => __( 'No options available', 'hmdia-login-registration' ),
        );
    }

    public static function enqueue_multiselect_assets() {
        if ( wp_script_is( 'hmdia-registration-contact-multiselect', 'enqueued' ) ) {
            return;
        }
        hmdia_registration_enqueue_browser_compat();
        $version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/contact-multiselect.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-contact-multiselect', HMDIA_REGISTRATION_URL . 'assets/js/contact-multiselect.js', array( 'hmdia-registration-browser-compat' ), $version, true );
        wp_localize_script( 'hmdia-registration-contact-multiselect', 'HMDIA_Contact_Multiselect_Text', self::multiselect_strings() );
    }

    public static function active( $form_id = 0 ) {
        $settings = self::settings( $form_id );
        return self::available() && ! empty( $settings['enabled'] );
    }

    public static function any_active() {
        if ( self::active() ) {
            return true;
        }
        if ( self::multiple_available() ) {
            foreach ( HMDIA_Login_Pro_Contact_Forms::additional_forms() as $post ) {
                $record = self::stored_form( $post->ID );
                if ( ! empty( $record['settings']['enabled'] ) ) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function field_types() {
        return array(
            'text'     => __( 'Text', 'hmdia-login-registration' ),
            'email'    => __( 'Email', 'hmdia-login-registration' ),
            'tel'      => __( 'Phone', 'hmdia-login-registration' ),
            'url'      => __( 'URL', 'hmdia-login-registration' ),
            'textarea' => __( 'Textarea', 'hmdia-login-registration' ),
            'select'   => __( 'Select', 'hmdia-login-registration' ),
            'multiselect' => __( 'Multi-select', 'hmdia-login-registration' ),
            'radio'    => __( 'Radio', 'hmdia-login-registration' ),
            'checkbox' => __( 'Checkbox', 'hmdia-login-registration' ),
            'number'   => __( 'Number', 'hmdia-login-registration' ),
            'table'    => __( 'Table', 'hmdia-login-registration' ),
            'date'     => __( 'Date', 'hmdia-login-registration' ),
            'country'  => __( 'Country', 'hmdia-login-registration' ),
            'address'  => __( 'Address', 'hmdia-login-registration' ),
            'file'     => __( 'Upload', 'hmdia-login-registration' ),
            'hidden'   => __( 'Hidden', 'hmdia-login-registration' ),
            'separator' => __( 'Separator', 'hmdia-login-registration' ),
            'spacer'    => __( 'Spacer', 'hmdia-login-registration' ),
            'heading'   => __( 'Heading', 'hmdia-login-registration' ),
            'html'      => __( 'Heading / HTML', 'hmdia-login-registration' ),
            'group'     => __( 'Group', 'hmdia-login-registration' ),
        );
    }

    private static function presentation_types() {
        return array( 'separator', 'spacer', 'heading', 'html', 'group' );
    }

    private static function submission_fields( $fields ) {
        $presentation_types = self::presentation_types();
        return array_values( array_filter( $fields, static function ( $field ) use ( $presentation_types ) {
            return ! in_array( $field['type'], $presentation_types, true );
        } ) );
    }

    public static function sanitize_presentation_html( $html, $for_display = false ) {
        if ( ! is_string( $html ) || strlen( $html ) > 80000 ) {
            return '';
        }
        $allowed = array_fill_keys( array(
            'p', 'div', 'span', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'small',
            'sub', 'sup', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        ), array() );
        $color_attribute = 'data-hmdia-editor-color';
        $allowed['span'] = array( $color_attribute => true );
        $allowed['a'] = array( 'href' => true, 'title' => true );

        // Carry only a normalized color through KSES. Some WordPress versions strip rgb() inline styles.
        $tags = new WP_HTML_Tag_Processor( $html );
        while ( $tags->next_tag( 'SPAN' ) ) {
            $style = $tags->get_attribute( 'style' );
            $color = is_string( $style ) ? self::presentation_text_color( $style ) : '';
            if ( '' !== $color ) {
                $tags->set_attribute( $color_attribute, $color );
            }
        }
        $safe = wp_kses( $tags->get_updated_html(), $allowed, array( 'http', 'https', 'mailto', 'tel' ) );
        $tags = new WP_HTML_Tag_Processor( $safe );
        while ( $tags->next_tag( 'SPAN' ) ) {
            $color = sanitize_hex_color( (string) $tags->get_attribute( $color_attribute ) );
            $tags->remove_attribute( $color_attribute );
            if ( $color ) {
                // A saved text color takes priority over the form and theme color rules.
                $tags->set_attribute( 'style', 'color:' . strtolower( $color ) . ( $for_display ? ' !important' : '' ) );
            }
        }
        return force_balance_tags( $tags->get_updated_html() );
    }

    private static function presentation_text_color( $style ) {
        if ( preg_match( '/(?:^|;)\s*color\s*:\s*(#[\da-f]{3}|#[\da-f]{6})\s*(?:;|$)/i', $style, $match ) ) {
            return strtolower( $match[1] );
        }
        if ( preg_match( '/(?:^|;)\s*color\s*:\s*rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)\s*(?:;|$)/i', $style, $match ) ) {
            $channels = array_map( 'intval', array_slice( $match, 1 ) );
            if ( max( $channels ) <= 255 ) {
                return sprintf( '#%02x%02x%02x', ...$channels );
            }
        }
        return '';
    }

    /** Reuse the registration phone country list without changing its settings. */
    private static function phone_default_country( $value = '' ) {
        $countries = HMDIA_Registration_Registration_Fields::countries();
        $iso = is_string( $value ) ? strtoupper( trim( $value ) ) : '';
        if ( isset( $countries[ $iso ] ) ) {
            return $iso;
        }
        $registration_country = HMDIA_Registration_Settings::get( 'reg_phone_default_country' );
        $registration_country = is_string( $registration_country ) ? strtoupper( trim( $registration_country ) ) : '';
        return isset( $countries[ $registration_country ] ) ? $registration_country : HMDIA_Registration_Registration_Fields::default_country();
    }

    /** Preserve existing byte limits without cutting a UTF-8 character in half. */
    public static function limit_text_bytes( $value, $byte_limit ) {
        $prefix = substr( $value, 0, $byte_limit );
        $checked = wp_check_invalid_utf8( $prefix );
        // A truncated UTF-8 character can leave up to three bytes at the end.
        for ( $removed = 0; $removed < 3 && '' === $checked && '' !== $prefix; ++$removed ) {
            $prefix = substr( $prefix, 0, -1 );
            $checked = wp_check_invalid_utf8( $prefix );
        }
        return $checked;
    }

    private static function sanitize_fields( $raw_fields ) {
        if ( ! is_array( $raw_fields ) ) { return self::default_fields(); }
        $repaired = false;
        $raw_fields = self::repair_invalid_field_keys( is_array( $raw_fields ) ? $raw_fields : array(), $repaired );
        $types = self::field_types();
        $fields = array();
        $used = array();
        $layouts = array();
        $field_count = 0;
        $group_count = 0;
        foreach ( array_slice( $raw_fields, 0, self::FIELD_LIMIT + self::GROUP_LIMIT ) as $index => $raw ) {
            if ( ! is_array( $raw ) ) {
                continue;
            }
            $key = isset( $raw['key'] ) ? sanitize_key( (string) $raw['key'] ) : '';
            if ( '' === $key ) {
                $key = 'field_' . ( $index + 1 );
            }
            $base_key = substr( $key, 0, 50 );
            $key = $base_key;
            $suffix = 2;
            while ( isset( $used[ $key ] ) ) {
                $key = substr( $base_key, 0, 45 ) . '_' . $suffix++;
            }
            $used[ $key ] = true;

            $type = isset( $raw['type'] ) ? sanitize_key( (string) $raw['type'] ) : 'text';
            if ( ! isset( $types[ $type ] ) ) {
                $type = 'text';
            }
            if ( 'email' === $key ) {
                $type = 'email';
            } elseif ( 'message' === $key ) {
                $type = 'textarea';
            } elseif ( in_array( $key, array( 'name', 'phone', 'subject' ), true ) && ( 'table' === $type || in_array( $type, self::presentation_types(), true ) ) ) {
                $type = 'text';
            }
            if ( 'group' === $type ) {
                if ( ++$group_count > self::GROUP_LIMIT ) {
                    continue;
                }
            } elseif ( ++$field_count > self::FIELD_LIMIT ) {
                continue;
            }
            $options = array();
            $raw_options = isset( $raw['options'] ) ? $raw['options'] : array();
            if ( is_string( $raw_options ) ) {
                $raw_options = preg_split( '/\r\n|\r|\n/', $raw_options );
            }
            foreach ( array_slice( is_array( $raw_options ) ? $raw_options : array(), 0, 40 ) as $option ) {
                if ( is_scalar( $option ) ) {
                    $option = trim( sanitize_text_field( (string) $option ) );
                    if ( '' !== $option ) {
                        $options[] = self::limit_text_bytes( $option, 120 );
                    }
                }
            }
            $label = isset( $raw['label'] ) ? trim( sanitize_text_field( (string) $raw['label'] ) ) : '';
            if ( '' === $label ) {
                $label = in_array( $type, self::presentation_types(), true ) ? $types[ $type ] : ucwords( str_replace( '_', ' ', $key ) );
            }
            $layout = isset( $raw['layout'] ) ? substr( sanitize_key( (string) $raw['layout'] ), 0, 48 ) : '';
            $column = isset( $raw['column'] ) ? absint( $raw['column'] ) : 0;
            if ( '' !== $layout && in_array( $column, array( 1, 2 ), true ) ) {
                if ( ! isset( $layouts[ $layout ] ) && count( $layouts ) < 20 ) {
                    $layouts[ $layout ] = array();
                }
                if ( ! isset( $layouts[ $layout ] ) || isset( $layouts[ $layout ][ $column ] ) ) {
                    $layout = '';
                    $column = 0;
                } else {
                    $layouts[ $layout ][ $column ] = true;
                }
            } else {
                $layout = '';
                $column = 0;
            }
            $placeholder = isset( $raw['placeholder'] ) ? self::limit_text_bytes( sanitize_text_field( (string) $raw['placeholder'] ), 140 ) : '';
            if ( 'tel' === $type && in_array( trim( $placeholder ), array( 'Optional', __( 'Optional', 'hmdia-login-registration' ) ), true ) ) {
                $placeholder = '';
            }
            $field = array(
                'key'         => $key,
                'type'        => $type,
                'label'       => function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 80, 'UTF-8' ) : implode( '', array_slice( preg_split( '//u', $label, -1, PREG_SPLIT_NO_EMPTY ) ?: array(), 0, 80 ) ),
                'placeholder' => $placeholder,
                'description' => HMDIA_Registration_Settings::sanitize_field_description( $raw['description'] ?? '' ),
                'required'    => ! empty( $raw['required'] ) ? 1 : 0,
                'options'     => array_values( array_unique( $options ) ),
                'options_layout' => isset( $raw['options_layout'] ) && 'horizontal' === $raw['options_layout'] ? 'horizontal' : 'vertical',
                'layout'      => $layout,
                'column'      => $column,
            );
            $field += HMDIA_Registration_Field_Keys::metadata( $raw, $key, 'contact' );
            $field += HMDIA_Field_Rules::metadata( $raw, $type, $field['options'] );
            if ( isset( $raw['parent_group'] ) && is_string( $raw['parent_group'] ) ) {
                $parent = substr( sanitize_key( $raw['parent_group'] ), 0, 50 );
                if ( '' !== $parent ) {
                    $field['parent_group'] = $parent;
                }
            }
            if ( 'number' === $type ) {
                // An older export with no number limits still has the same schema.
                $field += array_filter( HMDIA_Registration_Field_Validation::number_settings( $raw ), static function ( $value ) { return '' !== $value; } );
            }
            if ( 'textarea' === $type && isset( $raw['textarea_rows'] ) && is_numeric( $raw['textarea_rows'] ) ) {
                $rows = (int) max( self::TEXTAREA_ROWS_MIN, min( self::TEXTAREA_ROWS_MAX, (float) $raw['textarea_rows'] ) );
                if ( self::TEXTAREA_ROWS_DEFAULT !== $rows ) {
                    $field['textarea_rows'] = $rows;
                }
            }
            if ( in_array( $type, self::presentation_types(), true ) ) {
                $field['required'] = 0;
                if ( 'separator' === $type ) {
                    $thickness = $raw['separator_thickness'] ?? 1;
                    $field['separator_thickness'] = is_numeric( $thickness ) ? (int) max( 1, min( 40, (float) $thickness ) ) : 1;
                    $field['separator_color'] = HMDIA_Registration_Security::sanitize_design_color( $raw['separator_color'] ?? '' );
                } elseif ( 'spacer' === $type ) {
                    $height = $raw['spacer_height'] ?? 40;
                    $field['spacer_height'] = is_numeric( $height ) ? (int) max( 0, min( 600, (float) $height ) ) : 40;
                } elseif ( 'heading' === $type ) {
                    $level = $raw['heading_level'] ?? '';
                    $field['heading_level'] = in_array( $level, array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $level : 'h2';
                } elseif ( 'html' === $type ) {
                    $field['html_content'] = self::sanitize_presentation_html( $raw['html_content'] ?? '' );
                }
            }
            if ( 'table' === $type ) {
                $field['table_columns'] = HMDIA_Registration_Contact_Table::sanitize_columns( $raw['table_columns'] ?? array() );
                $field['table_row_mode'] = HMDIA_Registration_Contact_Table::sanitize_row_mode( $raw['table_row_mode'] ?? '' );
                $field['table_rows'] = HMDIA_Registration_Contact_Table::sanitize_rows( $raw['table_rows'] ?? array(), $field['table_row_mode'] );
                $field += HMDIA_Registration_Contact_Table::row_limits( $raw );
            }
            if ( in_array( $type, array( 'tel', 'country' ), true ) ) {
                $field['default_country'] = self::phone_default_country( isset( $raw['default_country'] ) ? $raw['default_country'] : '' );
            }
            if ( 'address' === $type ) {
                $field['address_parts'] = HMDIA_Registration_Registration_Fields::address_parts( $raw );
                $field['address_default_country'] = HMDIA_Registration_Registration_Fields::address_default_country( $raw );
            }
            if ( 'hidden' === $type ) {
                $default_value = isset( $raw['default_value'] ) && is_string( $raw['default_value'] ) ? sanitize_text_field( $raw['default_value'] ) : '';
                $field['default_value'] = function_exists( 'mb_substr' ) ? mb_substr( $default_value, 0, 500, 'UTF-8' ) : implode( '', array_slice( preg_split( '//u', $default_value, -1, PREG_SPLIT_NO_EMPTY ) ?: array(), 0, 500 ) );
                $field['required'] = 0;
            }
            $fields[] = $field;
        }

        return HMDIA_Registration_Field_Keys::suggest_existing( self::sanitize_group_parents( $fields ), 'contact' );
    }

    /** Invalid or circular references must leave the form's contents reachable. */
    private static function sanitize_group_parents( $fields ) {
        $parents = array();
        foreach ( $fields as $field ) {
            if ( 'group' === $field['type'] ) {
                $parents[ $field['key'] ] = $field['parent_group'] ?? '';
            }
        }
        foreach ( $fields as &$field ) {
            $parent = $field['parent_group'] ?? '';
            if ( '' === $parent ) {
                continue;
            }
            $visited = array( $field['key'] => true );
            while ( '' !== $parent ) {
                if ( ! isset( $parents[ $parent ] ) || isset( $visited[ $parent ] ) ) {
                    unset( $field['parent_group'] );
                    break;
                }
                $visited[ $parent ] = true;
                $parent = $parents[ $parent ];
            }
        }
        unset( $field );
        return $fields;
    }

    /** Validate a portable snapshot without repairing or renaming its stored field keys. */
    public static function portable_field_definitions( $fields ) {
        if ( ! is_array( $fields ) || array_values( $fields ) !== $fields || count( $fields ) > self::FIELD_LIMIT + self::GROUP_LIMIT ) {
            return null;
        }
        $array_keys = array( 'options', 'key_aliases', 'address_parts', 'table_columns', 'table_rows', 'rules', 'upload_rules' );
        foreach ( $fields as $index => $field ) {
            if ( ! is_array( $field ) ) { return null; }
            // Earlier exports may include the retired number constraints.
            if ( 'number' === ( $field['type'] ?? '' ) ) {
                unset( $field['step'] );
                if ( isset( $field['rules']['decimals'] ) && is_array( $field['rules'] ) ) {
                    unset( $field['rules']['decimals'] );
                    if ( ! $field['rules'] ) {
                        unset( $field['rules'] );
                    }
                }
                $fields[ $index ] = $field;
            }
            foreach ( $field as $key => $value ) {
                if ( in_array( $key, $array_keys, true ) ? ! is_array( $value ) : ! is_scalar( $value ) ) {
                    return null;
                }
            }
        }
        $clean = self::sanitize_fields( $fields );
        if ( $clean != $fields || is_wp_error( HMDIA_Registration_Field_Keys::resolve( $clean, array(), 'contact', true ) ) ) {
            return null;
        }
        return $clean;
    }

    /** Compare the full stored definition, with the same labels, defaults and layout as a fresh site. */
    public static function has_stock_field_definitions( $settings ) {
        if ( false === $settings ) { return true; }
        if ( ! is_array( $settings ) ) { return false; }
        if ( ! array_key_exists( 'fields', $settings ) ) { return true; }
        $defaults = self::default_fields();
        return $defaults === $settings['fields'] || self::sanitize_fields( $defaults ) === $settings['fields'];
    }

    public static function validate_field_keys( $error ) {
        if ( is_wp_error( $error ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_save_settings' ) ) {
            return $error;
        }

        self::$posted_fields = null;
        self::$validated_fields = null;
        $raw = HMDIA_Registration_Security::post_array( 'hmdia_contact' );
        foreach ( array_intersect_key( $raw ?? array(), self::SPAM_DEFAULTS ) as $value ) {
            if ( ! in_array( $value, array( '0', '1' ), true ) ) {
                return new WP_Error( 'hmdia_contact_spam_setting', __( 'The spam protection settings are invalid. Reload the page and try again.', 'hmdia-login-registration' ) );
            }
        }
        if ( ! array_key_exists( 'fields', $raw ?? array() ) ) {
            return $error;
        }

        $form_id = self::parse_form_id( HMDIA_Registration_Security::post_scalar( 'hmdia_contact_edit_id', 20 ) );
        $current = self::settings( $form_id );
        if ( ! $current ) {
            return $error;
        }
        $resolved = HMDIA_Registration_Field_Keys::resolve( $raw['fields'], $current['fields'], 'contact' );
        if ( is_wp_error( $resolved ) ) {
            return $resolved;
        }
        self::$posted_fields = $raw['fields'];
        self::$validated_fields = $resolved;
        return $error;
    }

    public static function sanitize_settings( $raw ) {
        $defaults = self::defaults();
        $raw = is_array( $raw ) ? $raw : array();
        $out = array_replace( $defaults, self::spam_settings( $raw ) );
        $out['step_style'] = 'numbered' === ( $raw['step_style'] ?? '' ) ? 'numbered' : 'progress';
        foreach ( array( 'enabled', 'store_submissions', 'email_admin_active', 'email_user_active' ) as $key ) {
            $out[ $key ] = ! empty( $raw[ $key ] ) ? 1 : 0;
        }
        foreach ( array( 'title', 'subtitle', 'button', 'success_message' ) as $key ) {
            $out[ $key ] = isset( $raw[ $key ] ) ? self::limit_text_bytes( sanitize_text_field( (string) $raw[ $key ] ), 240 ) : $defaults[ $key ];
        }
        $recipient = isset( $raw['recipient_email'] ) ? sanitize_email( (string) $raw['recipient_email'] ) : '';
        $out['recipient_email'] = is_email( $recipient ) ? $recipient : sanitize_email( get_option( 'admin_email' ) );
        $retention = isset( $raw['retention_days'] ) ? absint( $raw['retention_days'] ) : $defaults['retention_days'];
        $out['retention_days'] = in_array( $retention, array( 0, 30, 90, 180, 365 ), true ) ? $retention : $defaults['retention_days'];

        $width_unit = $raw['max_width_unit'] ?? ( isset( $raw['max_width'] ) ? 'px' : $defaults['max_width_unit'] );
        $width_unit = '%' === $width_unit ? '%' : 'px';
        $width_default = '%' === $width_unit ? $defaults['max_width'] : self::LEGACY_WIDTH_DEFAULTS['max_width'];
        $width_value = isset( $raw['max_width'] ) ? absint( $raw['max_width'] ) : $width_default;
        $out['max_width_unit'] = $width_unit;
        $out['max_width'] = '%' === $width_unit ? min( 100, max( 20, $width_value ) ) : min( 1200, max( 320, $width_value ) );

        $numeric_bounds = array(
            'border_width'        => array( 0, 10 ),
            'radius'              => array( 0, 50 ),
            'label_font_size'     => array( 8, 32 ),
            'label_font_weight'   => array( 100, 900 ),
            'field_font_size'     => array( 8, 32 ),
            'field_font_weight'   => array( 100, 900 ),
            'field_border_width'  => array( 0, 10 ),
            'field_radius'        => array( 0, 50 ),
            'button_font_size'    => array( 8, 32 ),
            'button_font_weight'  => array( 100, 900 ),
            'button_border_width' => array( 0, 10 ),
            'button_radius'       => array( 0, 50 ),
        );
        foreach ( array( 'padding', 'label_margin', 'field_padding', 'button_padding' ) as $spacing_prefix ) {
            foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
                $numeric_bounds[ $spacing_prefix . '_' . $side ] = array( 0, 80 );
            }
        }
        foreach ( $numeric_bounds as $key => $bounds ) {
            $value = isset( $raw[ $key ] ) ? absint( $raw[ $key ] ) : $defaults[ $key ];
            $out[ $key ] = min( $bounds[1], max( $bounds[0], $value ) );
        }
        $field_border_style = isset( $raw['field_border_style'] ) ? sanitize_key( (string) $raw['field_border_style'] ) : $defaults['field_border_style'];
        $out['field_border_style'] = in_array( $field_border_style, array( 'solid', 'dashed', 'dotted', 'double', 'none' ), true ) ? $field_border_style : $defaults['field_border_style'];
        foreach ( array( 'background', 'text', 'muted', 'border', 'label_color', 'required_mark_color', 'field_background', 'field_text', 'field_border', 'button_background', 'button_text', 'button_border' ) as $key ) {
            $out[ $key ] = HMDIA_Registration_Security::sanitize_design_color( $raw[ $key ] ?? '' ) ?: $defaults[ $key ];
        }
        foreach ( array( 'email_admin_subject', 'email_user_subject' ) as $key ) {
            $out[ $key ] = isset( $raw[ $key ] ) ? self::limit_text_bytes( sanitize_text_field( (string) $raw[ $key ] ), 240 ) : $defaults[ $key ];
        }
        foreach ( array( 'email_admin_body', 'email_user_body' ) as $key ) {
            $out[ $key ] = isset( $raw[ $key ] ) ? wp_kses_post( (string) $raw[ $key ] ) : $defaults[ $key ];
        }
        foreach ( self::COPY_RECIPIENT_KEYS as $key ) {
            $out[ $key ] = self::stored_email_copy_list( $raw[ $key ] ?? '' );
        }
        if ( array_key_exists( 'fields', $raw ) ) {
            // Both Core and Pro sanitize the same rows staged before the settings save.
            $fields = null !== self::$validated_fields && self::$posted_fields === $raw['fields'] ? self::$validated_fields : $raw['fields'];
            $out['fields'] = self::sanitize_fields( $fields );
        } else {
            $out['fields'] = isset( $raw['fields_present'] ) && is_scalar( $raw['fields_present'] ) && '1' === (string) $raw['fields_present'] ? array() : self::settings()['fields'];
        }
        return $out;
    }

    public static function save_settings( $core_settings, $core_input, $active_tab ) {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_save_settings' ) ) {
            return;
        }

        if ( empty( $_POST['hmdia_contact'] ) || ! is_array( $_POST['hmdia_contact'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }
        $raw = wp_unslash( $_POST['hmdia_contact'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save_settings() calls sanitize_settings() before update_option; it runs through Core manage_options/nonce-verified saving.
        $current = self::settings();
        $form_id = self::parse_form_id( HMDIA_Registration_Security::post_scalar( 'hmdia_contact_edit_id', 20 ) );
        if ( 0 !== $form_id ) {
            // The form editor and email editor share the settings page but can select different forms.
            $email_keys = array_flip( array_merge( array( 'recipient_email' ), self::email_template_keys() ) );
            $email_input = array_intersect_key( $raw, $email_keys );
            if ( ! $email_input ) {
                return;
            }
            $raw = array_replace( array_diff_key( $current, $email_keys ), $email_input );
        }
        if ( ! array_key_exists( 'recipient_email', $raw ) ) {
            $raw['recipient_email'] = $current['recipient_email'];
        }
        $raw['step_style'] = $raw['step_style'] ?? $current['step_style'];
        $raw += array_intersect_key( $current, self::LEGACY_WIDTH_DEFAULTS );
        $raw += array_intersect_key( $current, self::SPAM_DEFAULTS );
        foreach ( self::COPY_RECIPIENT_KEYS as $key ) {
            if ( ! array_key_exists( $key, $raw ) ) {
                $raw[ $key ] = $current[ $key ];
            }
        }
        // The Contact email source is intentionally absent while the form is inactive.
        // Preserve its saved templates instead of treating missing inputs as a reset.
        foreach ( array( 'admin', 'user' ) as $recipient ) {
            if ( ! array_key_exists( 'email_' . $recipient . '_subject', $raw ) && ! array_key_exists( 'email_' . $recipient . '_body', $raw ) ) {
                foreach ( array( 'active', 'subject', 'body' ) as $part ) {
                    $key = 'email_' . $recipient . '_' . $part;
                    $raw[ $key ] = $current[ $key ];
                }
            }
        }
        $settings = self::sanitize_settings( $raw );
        if ( update_option( self::OPTION, $settings, false ) ) {
            self::purge_page_cache();
        }
        if ( ! empty( $settings['enabled'] ) && class_exists( 'HMDIA_Registration_Form_Submissions' ) ) {
            HMDIA_Registration_Form_Submissions::ensure_table();
        }
    }

    public static function reset_settings( $section ) {
        if ( in_array( $section, array( 'forms', 'emails', 'all' ), true ) ) {
            $current = self::settings();
            $defaults = self::defaults();
            if ( 'forms' === $section ) {
                foreach ( self::email_template_keys() as $email_key ) {
                    $defaults[ $email_key ] = $current[ $email_key ];
                }
            } elseif ( 'emails' === $section ) {
                foreach ( array_diff( array_keys( $current ), self::email_template_keys() ) as $form_key ) {
                    $defaults[ $form_key ] = $current[ $form_key ];
                }
            }
            if ( update_option( self::OPTION, $defaults, false ) ) {
                self::purge_page_cache();
            }
        }
    }

    private static function email_template_keys() {
        return array_merge( array( 'email_admin_active', 'email_admin_subject', 'email_admin_body', 'email_user_active', 'email_user_subject', 'email_user_body' ), self::COPY_RECIPIENT_KEYS );
    }

    public static function validate_email_copy_list( $value ) {
        $error = new WP_Error( 'hmdia_contact_email_copies', __( 'Enter up to 20 valid email addresses in each Cc or Bcc field, separated by commas.', 'hmdia-login-registration' ) );
        if ( ! is_string( $value ) || strlen( $value ) > 4096 || preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
            return $error;
        }
        if ( '' === trim( $value ) ) {
            return '';
        }
        $addresses = explode( ',', $value );
        if ( count( $addresses ) > 20 ) {
            return $error;
        }
        $valid = array();
        foreach ( $addresses as $address ) {
            $address = trim( $address );
            if ( strlen( $address ) > 254 || ! is_email( $address ) || sanitize_email( $address ) !== $address ) {
                return $error;
            }
            $valid[ strtolower( $address ) ] = $valid[ strtolower( $address ) ] ?? $address;
        }
        $normalized = implode( ', ', $valid );
        return strlen( $normalized ) <= 4096 ? $normalized : $error;
    }

    private static function stored_email_copy_list( $value ) {
        $addresses = self::validate_email_copy_list( $value );
        return is_wp_error( $addresses ) ? '' : $addresses;
    }

    public static function validate_default_email_copies( $error ) {
        if ( is_wp_error( $error ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_save_settings' ) ) {
            return $error;
        }
        $raw = HMDIA_Registration_Security::post_array( 'hmdia_contact' ) ?? array();
        foreach ( self::COPY_RECIPIENT_KEYS as $key ) {
            if ( array_key_exists( $key, $raw ) ) {
                $validated = self::validate_email_copy_list( $raw[ $key ] );
                if ( is_wp_error( $validated ) ) {
                    return $validated;
                }
            }
        }
        return $error;
    }

    public function register_shortcode() {
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_contact_form', array( $this, 'shortcode' ) );
    }

    /**
     * Preserve the pre-template Contact appearance when the template service is
     * unavailable during a mixed-version update.
     */
    private static function legacy_form_style( $settings ) {
        $width_unit = isset( $settings['max_width_unit'] ) && '%' === $settings['max_width_unit'] ? '%' : 'px';
        $variables = array(
            '--ui-contact-width'                 => absint( $settings['max_width'] ) . $width_unit,
            '--ui-contact-bg'                    => $settings['background'],
            '--ui-contact-text'                  => $settings['text'],
            '--ui-contact-muted'                 => $settings['muted'],
            '--ui-contact-border-width'          => absint( $settings['border_width'] ) . 'px',
            '--ui-contact-border'                => $settings['border'],
            '--ui-contact-radius'                => absint( $settings['radius'] ) . 'px',
            '--ui-contact-padding-top'           => absint( $settings['padding_top'] ) . 'px',
            '--ui-contact-padding-right'         => absint( $settings['padding_right'] ) . 'px',
            '--ui-contact-padding-bottom'        => absint( $settings['padding_bottom'] ) . 'px',
            '--ui-contact-padding-left'          => absint( $settings['padding_left'] ) . 'px',
            '--ui-contact-label-size'            => absint( $settings['label_font_size'] ) . 'px',
            '--ui-contact-label-weight'          => absint( $settings['label_font_weight'] ),
            '--ui-contact-label-color'           => $settings['label_color'],
            '--ui-contact-required-color'        => $settings['required_mark_color'],
            '--ui-contact-label-margin-top'      => absint( $settings['label_margin_top'] ) . 'px',
            '--ui-contact-label-margin-right'    => absint( $settings['label_margin_right'] ) . 'px',
            '--ui-contact-label-margin-bottom'   => absint( $settings['label_margin_bottom'] ) . 'px',
            '--ui-contact-label-margin-left'     => absint( $settings['label_margin_left'] ) . 'px',
            '--ui-contact-field-bg'              => $settings['field_background'],
            '--ui-contact-field-text'            => $settings['field_text'],
            '--ui-contact-field-size'            => absint( $settings['field_font_size'] ) . 'px',
            '--ui-contact-field-weight'          => absint( $settings['field_font_weight'] ),
            '--ui-contact-field-padding-top'     => absint( $settings['field_padding_top'] ) . 'px',
            '--ui-contact-field-padding-right'   => absint( $settings['field_padding_right'] ) . 'px',
            '--ui-contact-field-padding-bottom'  => absint( $settings['field_padding_bottom'] ) . 'px',
            '--ui-contact-field-padding-left'    => absint( $settings['field_padding_left'] ) . 'px',
            '--ui-contact-field-border-width'    => absint( $settings['field_border_width'] ) . 'px',
            '--ui-contact-field-border-style'    => $settings['field_border_style'],
            '--ui-contact-field-border'          => $settings['field_border'],
            '--ui-contact-field-radius'          => absint( $settings['field_radius'] ) . 'px',
            '--ui-contact-button-bg'             => $settings['button_background'],
            '--ui-contact-button-text'           => $settings['button_text'],
            '--ui-contact-button-size'           => absint( $settings['button_font_size'] ) . 'px',
            '--ui-contact-button-weight'         => absint( $settings['button_font_weight'] ),
            '--ui-contact-button-padding-top'    => absint( $settings['button_padding_top'] ) . 'px',
            '--ui-contact-button-padding-right'  => absint( $settings['button_padding_right'] ) . 'px',
            '--ui-contact-button-padding-bottom' => absint( $settings['button_padding_bottom'] ) . 'px',
            '--ui-contact-button-padding-left'   => absint( $settings['button_padding_left'] ) . 'px',
            '--ui-contact-button-border-width'   => absint( $settings['button_border_width'] ) . 'px',
            '--ui-contact-button-border'         => $settings['button_border'],
            '--ui-contact-button-radius'         => absint( $settings['button_radius'] ) . 'px',
        );
        $style = '';
        foreach ( $variables as $name => $value ) {
            $style .= $name . ':' . $value . ';';
        }
        return $style;
    }

    /** Resolve the assigned reusable design and expose Contact-scoped CSS vars. */
    private static function form_style( $settings, $form_id = 0 ) {
        if ( ! class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
            return self::legacy_form_style( $settings );
        }

        $design = HMDIA_Registration_Form_Design_Templates::resolve( HMDIA_Registration_Form_Design_Templates::contact_surface( $form_id ) );
        if ( ! is_array( $design ) ) {
            return self::legacy_form_style( $settings );
        }
        $design = HMDIA_Registration_Form_Design_Templates::sanitize_values( $design );
        $width_unit = '%' === $design['width_unit'] ? '%' : 'px';
        $shadow = HMDIA_Registration_Form_Design_Templates::shadow_css( $design );

        $variables = array(
            '--ui-primary'                       => $design['accent'],
            '--ui-shadow'                        => $shadow,
            '--ui-contact-width'                 => absint( $design['width'] ) . $width_unit,
            '--ui-contact-accent'                => $design['accent'],
            '--ui-contact-bg'                    => $design['main_background'],
            '--ui-contact-text'                  => $design['main_text'],
            '--ui-contact-muted'                 => $design['main_muted'],
            '--ui-contact-border-width'          => absint( $design['main_border_width'] ) . 'px',
            '--ui-contact-border-style'          => $design['main_border_style'],
            '--ui-contact-border'                => $design['main_border_color'],
            '--ui-contact-radius'                => absint( $design['main_radius_top_left'] ) . 'px',
            '--ui-contact-radius-top-left'       => absint( $design['main_radius_top_left'] ) . 'px',
            '--ui-contact-radius-top-right'      => absint( $design['main_radius_top_right'] ) . 'px',
            '--ui-contact-radius-bottom-right'   => absint( $design['main_radius_bottom_right'] ) . 'px',
            '--ui-contact-radius-bottom-left'    => absint( $design['main_radius_bottom_left'] ) . 'px',
            '--ui-contact-padding-top'           => absint( $design['main_padding_top'] ) . 'px',
            '--ui-contact-padding-right'         => absint( $design['main_padding_right'] ) . 'px',
            '--ui-contact-padding-bottom'        => absint( $design['main_padding_bottom'] ) . 'px',
            '--ui-contact-padding-left'          => absint( $design['main_padding_left'] ) . 'px',
            '--ui-contact-title-size'            => absint( $design['title_font_size'] ) . 'px',
            '--ui-contact-title-weight'          => absint( $design['title_font_weight'] ),
            '--ui-contact-title-color'           => $design['title_color'],
            '--ui-contact-subtitle-size'         => absint( $design['subtitle_font_size'] ) . 'px',
            '--ui-contact-subtitle-weight'       => absint( $design['subtitle_font_weight'] ),
            '--ui-contact-subtitle-color'        => $design['subtitle_color'],
            '--ui-contact-heading-align'         => $design['heading_align'],
            '--ui-contact-label-size'            => absint( $design['label_font_size'] ) . 'px',
            '--hmdia-field-description-size'     => absint( $design['description_font_size'] ) . 'px',
            '--hmdia-field-description-color'    => $design['description_color'],
            '--ui-contact-label-weight'          => absint( $design['label_font_weight'] ),
            '--ui-contact-label-color'           => $design['label_color'],
            '--ui-contact-required-color'        => $design['required_color'],
            '--ui-contact-label-margin-top'      => absint( $design['label_margin_top'] ) . 'px',
            '--ui-contact-label-margin-right'    => absint( $design['label_margin_right'] ) . 'px',
            '--ui-contact-label-margin-bottom'   => absint( $design['label_margin_bottom'] ) . 'px',
            '--ui-contact-label-margin-left'     => absint( $design['label_margin_left'] ) . 'px',
            '--ui-contact-field-bg'              => $design['field_background'],
            '--ui-contact-field-text'            => $design['field_text'],
            '--ui-contact-field-size'            => absint( $design['field_font_size'] ) . 'px',
            '--ui-contact-field-weight'          => absint( $design['field_font_weight'] ),
            '--ui-contact-field-padding-top'     => absint( $design['field_padding_top'] ) . 'px',
            '--ui-contact-field-padding-right'   => absint( $design['field_padding_right'] ) . 'px',
            '--ui-contact-field-padding-bottom'  => absint( $design['field_padding_bottom'] ) . 'px',
            '--ui-contact-field-padding-left'    => absint( $design['field_padding_left'] ) . 'px',
            '--ui-contact-field-margin-top'      => absint( $design['field_margin_top'] ) . 'px',
            '--ui-contact-field-margin-right'    => absint( $design['field_margin_right'] ) . 'px',
            '--ui-contact-field-margin-bottom'   => absint( $design['field_margin_bottom'] ) . 'px',
            '--ui-contact-field-margin-left'     => absint( $design['field_margin_left'] ) . 'px',
            '--ui-contact-field-border-width'    => absint( $design['field_border_width_top'] ) . 'px',
            '--ui-contact-field-border-top'      => absint( $design['field_border_width_top'] ) . 'px',
            '--ui-contact-field-border-right'    => absint( $design['field_border_width_right'] ) . 'px',
            '--ui-contact-field-border-bottom'   => absint( $design['field_border_width_bottom'] ) . 'px',
            '--ui-contact-field-border-left'     => absint( $design['field_border_width_left'] ) . 'px',
            '--ui-contact-field-border-style'    => $design['field_border_style'],
            '--ui-contact-field-border'          => $design['field_border_color'],
            '--ui-contact-field-radius'          => absint( $design['field_radius_top_left'] ) . 'px',
            '--ui-contact-field-radius-top-left' => absint( $design['field_radius_top_left'] ) . 'px',
            '--ui-contact-field-radius-top-right'=> absint( $design['field_radius_top_right'] ) . 'px',
            '--ui-contact-field-radius-bottom-right' => absint( $design['field_radius_bottom_right'] ) . 'px',
            '--ui-contact-field-radius-bottom-left'  => absint( $design['field_radius_bottom_left'] ) . 'px',
            '--ui-contact-choice-text-size'      => absint( $design['choice_text_font_size'] ) . 'px',
            '--ui-contact-choice-text-color'     => $design['choice_text_color'],
            '--ui-contact-choice-link-color'     => $design['choice_link_color'],
            '--ui-contact-choice-box-size'       => absint( $design['choice_box_size'] ) . 'px',
            '--ui-contact-choice-box-bg'         => $design['choice_box_background'],
            '--ui-contact-choice-box-border-width'=> absint( $design['choice_box_border_width'] ) . 'px',
            '--ui-contact-choice-box-border'     => $design['choice_box_border_color'],
            '--ui-contact-choice-box-radius'     => absint( $design['choice_box_radius'] ) . 'px',
            '--ui-contact-choice-box-checked'    => $design['choice_checked_background'],
            '--ui-contact-choice-check'          => $design['choice_check_color'],
            '--ui-contact-choice-margin-top'     => absint( $design['choice_margin_top'] ) . 'px',
            '--ui-contact-choice-margin-right'   => absint( $design['choice_margin_right'] ) . 'px',
            '--ui-contact-choice-margin-bottom'  => absint( $design['choice_margin_bottom'] ) . 'px',
            '--ui-contact-choice-margin-left'    => absint( $design['choice_margin_left'] ) . 'px',
            '--ui-contact-button-bg'             => $design['button_background'],
            '--ui-contact-button-hover-bg'       => $design['button_hover_background'],
            '--ui-contact-button-text'           => $design['button_text'],
            '--ui-contact-button-hover-text'     => $design['button_hover_text'],
            '--ui-contact-button-size'           => absint( $design['button_font_size'] ) . 'px',
            '--ui-contact-button-weight'         => absint( $design['button_font_weight'] ),
            '--ui-contact-button-padding-top'    => absint( $design['button_padding_top'] ) . 'px',
            '--ui-contact-button-padding-right'  => absint( $design['button_padding_right'] ) . 'px',
            '--ui-contact-button-padding-bottom' => absint( $design['button_padding_bottom'] ) . 'px',
            '--ui-contact-button-padding-left'   => absint( $design['button_padding_left'] ) . 'px',
            '--ui-contact-button-border-width'   => absint( $design['button_border_width'] ) . 'px',
            '--ui-contact-button-border-style'   => $design['button_border_style'],
            '--ui-contact-button-border'         => $design['button_border_color'],
            '--ui-contact-button-radius'         => absint( $design['button_radius_top_left'] ) . 'px',
            '--ui-contact-button-radius-top-left'=> absint( $design['button_radius_top_left'] ) . 'px',
            '--ui-contact-button-radius-top-right'=> absint( $design['button_radius_top_right'] ) . 'px',
            '--ui-contact-button-radius-bottom-right'=> absint( $design['button_radius_bottom_right'] ) . 'px',
            '--ui-contact-button-radius-bottom-left'=> absint( $design['button_radius_bottom_left'] ) . 'px',
            '--ui-contact-button-margin-top'     => absint( $design['button_margin_top'] ) . 'px',
            '--ui-contact-button-margin-right'   => absint( $design['button_margin_right'] ) . 'px',
            '--ui-contact-button-margin-bottom'  => absint( $design['button_margin_bottom'] ) . 'px',
            '--ui-contact-button-margin-left'    => absint( $design['button_margin_left'] ) . 'px',
            '--ui-contact-link-text-size'        => absint( $design['link_text_font_size'] ) . 'px',
            '--ui-contact-link-text-weight'      => absint( $design['link_text_font_weight'] ),
            '--ui-contact-link-text-color'       => $design['link_text_color'],
            '--ui-contact-link-anchor-size'      => absint( $design['link_anchor_font_size'] ) . 'px',
            '--ui-contact-link-anchor-weight'    => absint( $design['link_anchor_font_weight'] ),
            '--ui-contact-link-anchor-color'     => $design['link_anchor_color'],
            '--ui-contact-message-size'          => absint( $design['message_font_size'] ) . 'px',
            '--ui-contact-message-weight'        => absint( $design['message_font_weight'] ),
            '--ui-contact-message-radius'        => absint( $design['message_radius'] ) . 'px',
            '--ui-contact-success-bg'            => $design['success_background'],
            '--ui-contact-success-text'          => $design['success_text'],
            '--ui-contact-success-border'        => $design['success_border'],
            '--ui-contact-error-bg'              => $design['error_background'],
            '--ui-contact-error-text'            => $design['error_text'],
            '--ui-contact-error-border'          => $design['error_border'],
        );

        if ( ! empty( $design['button_hover_border_color'] ) ) {
            $variables['--ui-submit-hover-border'] = $design['button_hover_border_color'];
        }
        $alignment = isset( $design['button_alignment'] ) ? $design['button_alignment'] : 'legacy';
        if ( in_array( $alignment, array( 'left', 'center', 'right', 'full' ), true ) ) {
            $variables['--ui-submit-align'] = 'full' === $alignment ? 'stretch' : $alignment;
            $variables['--ui-submit-width'] = 'full' === $alignment ? '100%' : 'auto';
        }

        $variables += HMDIA_Registration_Form_Design_Templates::multi_step_style_vars( $design );

        $style = '';
        foreach ( $variables as $name => $value ) {
            $style .= $name . ':' . $value . ';';
        }
        return $style;
    }

    private static function render_phone_field( $field, $preview ) {
        $countries = HMDIA_Registration_Registration_Fields::countries( true );
        $default = self::phone_default_country( isset( $field['default_country'] ) ? $field['default_country'] : '' );
        $country = $countries[ $default ];
        $key = sanitize_key( $field['key'] );
        $required = ! empty( $field['required'] );
        $label_id = wp_unique_id( 'hmdia-contact-phone-label-' );
        $list_id = wp_unique_id( 'hmdia-contact-phone-countries-' );
        /* translators: 1: country name, 2: calling code. */
        $country_label_format = __( 'Choose country calling code: %1$s (%2$s)', 'hmdia-login-registration' );
        $placeholder = $field['placeholder'] ?? '';
        $use_example = '' === $placeholder;
        if ( $use_example ) {
            $placeholder = HMDIA_Registration_Field_Validation::phone_example( $default );
        }
        if ( ! $preview ) {
            HMDIA_Registration_Field_Validation::enqueue_phone_display_formats();
        }
        ?>
        <div class="ui-contact-field ui-contact-field-tel ui-phone-field ui-phone-field-formatted" data-contact-preview-field="<?php echo esc_attr( $key ); ?>" data-ui-contact-phone<?php if ( ! $preview ) : ?> data-ui-phone-field<?php endif; ?>>
            <span id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i aria-hidden="true">*</i><?php endif; ?></span>
            <div class="ui-phone-control">
                <select name="<?php echo esc_attr( $preview ? '' : 'contact_phone_country[' . $key . ']' ); ?>" data-ui-phone-country-value data-contact-phone-country-native aria-label="<?php esc_attr_e( 'Choose country calling code', 'hmdia-login-registration' ); ?>"<?php if ( $preview ) : ?> hidden disabled<?php endif; ?>>
                    <?php foreach ( $countries as $iso => $item ) : ?><option value="<?php echo esc_attr( $iso ); ?>" <?php selected( $default, $iso ); ?>><?php echo esc_html( HMDIA_Registration_Registration_Fields::flag( $iso ) . ' ' . $item['name'] . ' (' . $item['dial'] . ')' ); ?></option><?php endforeach; ?>
                </select>
                <button type="button" class="ui-phone-country" data-ui-phone-country aria-haspopup="listbox" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>" data-contact-phone-label="<?php echo esc_attr( $country_label_format ); ?>" aria-label="<?php echo esc_attr( sprintf( $country_label_format, $country['name'], $country['dial'] ) ); ?>"<?php echo $preview ? ' disabled' : ' hidden'; ?>>
                    <b data-ui-phone-flag aria-hidden="true"><?php echo esc_html( HMDIA_Registration_Registration_Fields::flag( $default ) ); ?></b><span data-ui-phone-dial><?php echo esc_html( $country['dial'] ); ?></span><i aria-hidden="true"></i>
                </button>
                <input type="tel" name="<?php echo esc_attr( $preview ? '' : 'contact_phone_local[' . $key . ']' ); ?>" data-ui-phone-local<?php if ( $use_example ) : ?> data-ui-phone-example<?php endif; ?> aria-labelledby="<?php echo esc_attr( $label_id ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="tel-national" inputmode="tel" maxlength="30"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>>
                <input type="hidden" name="<?php echo esc_attr( $preview ? '' : 'contact_fields[' . $key . ']' ); ?>" value="" data-ui-phone-full<?php disabled( $preview ); ?>>
                <div class="ui-phone-menu" data-ui-phone-menu hidden>
                    <div class="ui-phone-search-wrap"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" class="ui-phone-search" data-ui-phone-search placeholder="<?php esc_attr_e( 'Search country or code', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Search country or code', 'hmdia-login-registration' ); ?>" autocomplete="off"></div>
                    <div class="ui-phone-options" id="<?php echo esc_attr( $list_id ); ?>" role="listbox" aria-label="<?php esc_attr_e( 'Country calling codes', 'hmdia-login-registration' ); ?>" data-ui-phone-options>
                        <?php foreach ( $countries as $iso => $item ) : ?>
                            <button type="button" class="ui-phone-option<?php echo $iso === $default ? ' is-selected' : ''; ?>" role="option" aria-selected="<?php echo $iso === $default ? 'true' : 'false'; ?>" data-country="<?php echo esc_attr( $iso ); ?>" data-dial="<?php echo esc_attr( $item['dial'] ); ?>" data-flag="<?php echo esc_attr( HMDIA_Registration_Registration_Fields::flag( $iso ) ); ?>" data-country-name="<?php echo esc_attr( $item['name'] ); ?>" data-search="<?php echo esc_attr( strtolower( $item['name'] . ' ' . $iso . ' ' . $item['dial'] ) ); ?>"><span class="ui-phone-option-flag" aria-hidden="true"><?php echo esc_html( HMDIA_Registration_Registration_Fields::flag( $iso ) ); ?></span><span class="ui-phone-option-name"><?php echo esc_html( $item['name'] ); ?></span><span class="ui-phone-option-dial"><?php echo esc_html( $item['dial'] ); ?></span></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
        </div>
        <?php
    }

    /** The same searchable country list used by registration country controls. */
    private static function render_country_select( $name, $label_id, $selected, $placeholder, $required, $preview ) {
        $countries = HMDIA_Registration_Registration_Fields::countries( true );
        $selected = isset( $countries[ $selected ] ) ? $selected : '';
        $list_id = wp_unique_id( 'hmdia-contact-countries-' );
        ?>
        <div class="ui-enhanced-select ui-contact-enhanced-select is-country<?php echo $preview ? ' is-ready' : ''; ?>" data-ui-enhanced-select data-multiple="0" data-placeholder="<?php echo esc_attr( $placeholder ); ?>">
            <select class="ui-enhanced-select-native" name="<?php echo esc_attr( $preview ? '' : $name ); ?>" aria-labelledby="<?php echo esc_attr( $label_id ); ?>" data-ui-enhanced-native data-sav-native-select<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>>
                <option value="" <?php selected( '', $selected ); ?>><?php echo esc_html( $placeholder ); ?></option>
                <?php foreach ( $countries as $iso => $country ) : ?><option value="<?php echo esc_attr( $iso ); ?>" <?php selected( $iso, $selected ); ?>><?php echo esc_html( $country['name'] ); ?></option><?php endforeach; ?>
            </select>
            <button type="button" class="ui-enhanced-select-trigger" data-ui-enhanced-trigger role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>" aria-labelledby="<?php echo esc_attr( $label_id . ' ' . $list_id . '-value' ); ?>"<?php disabled( $preview ); ?>>
                <span id="<?php echo esc_attr( $list_id . '-value' ); ?>" class="ui-enhanced-select-value<?php echo '' === $selected ? ' is-placeholder' : ''; ?>" data-ui-enhanced-value><?php echo esc_html( '' !== $selected ? $countries[ $selected ]['name'] : $placeholder ); ?></span><span class="ui-enhanced-select-chevron" aria-hidden="true"></span>
            </button>
            <div class="ui-enhanced-select-menu" data-ui-enhanced-menu hidden>
                <label class="ui-enhanced-select-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" data-ui-enhanced-search placeholder="<?php esc_attr_e( 'Search country', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Search country', 'hmdia-login-registration' ); ?>" autocomplete="off"<?php disabled( $preview ); ?>></label>
                <div class="ui-enhanced-select-options" id="<?php echo esc_attr( $list_id ); ?>" role="listbox" aria-labelledby="<?php echo esc_attr( $label_id ); ?>" data-ui-enhanced-options>
                    <?php foreach ( $countries as $iso => $country ) : ?>
                        <button type="button" class="ui-enhanced-select-option<?php echo $iso === $selected ? ' is-selected' : ''; ?>" role="option" aria-selected="<?php echo $iso === $selected ? 'true' : 'false'; ?>" data-ui-enhanced-option data-value="<?php echo esc_attr( $iso ); ?>" data-label="<?php echo esc_attr( $country['name'] ); ?>" data-search="<?php echo esc_attr( strtolower( $country['name'] . ' ' . $iso ) ); ?>"<?php disabled( $preview ); ?>><span class="ui-enhanced-select-flag" aria-hidden="true"><?php echo esc_html( HMDIA_Registration_Registration_Fields::flag( $iso ) ); ?></span><span class="ui-enhanced-select-option-label"><?php echo esc_html( $country['name'] ); ?></span></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_location_field( $field, $preview ) {
        $key = sanitize_key( $field['key'] );
        $name = 'contact_fields[' . $key . ']';
        $required = ! empty( $field['required'] );
        $address_parts = HMDIA_Registration_Registration_Fields::address_parts( $field );
        if ( 'address' === $field['type'] && ! array_filter( $address_parts ) ) {
            return;
        }
        $label_id = wp_unique_id( 'hmdia-contact-location-label-' );
        ?>
        <fieldset class="ui-contact-field ui-contact-field-<?php echo esc_attr( $field['type'] ); ?><?php echo 'address' === $field['type'] ? ' ui-custom-address-field' : ''; ?>" data-contact-preview-field="<?php echo esc_attr( $key ); ?>">
            <legend id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i aria-hidden="true">*</i><?php endif; ?></legend>
            <?php if ( 'country' === $field['type'] ) : ?>
                <?php self::render_country_select( $name, $label_id, self::phone_default_country( isset( $field['default_country'] ) ? $field['default_country'] : '' ), $field['placeholder'] ?: __( 'Select a country', 'hmdia-login-registration' ), $required, $preview ); ?>
            <?php else : ?>
                <div class="ui-custom-address-grid">
                    <?php foreach ( array(
                        'line1' => array( __( 'Address line 1', 'hmdia-login-registration' ), 'address-line1', 160, true, true ),
                        'line2' => array( __( 'Address line 2 (optional)', 'hmdia-login-registration' ), 'address-line2', 160, false, true ),
                        'city' => array( __( 'City', 'hmdia-login-registration' ), 'address-level2', 100, true, false ),
                        'state' => array( __( 'State / Province', 'hmdia-login-registration' ), 'address-level1', 100, false, false ),
                        'postal' => array( __( 'Postal / ZIP code', 'hmdia-login-registration' ), 'postal-code', 30, false, false ),
                    ) as $part => $control ) :
                        if ( empty( $address_parts[ $part ] ) ) { continue; }
                        ?>
                        <input<?php echo $control[4] ? ' class="is-full"' : ''; ?> type="text" name="<?php echo esc_attr( $preview ? '' : $name . '[' . $part . ']' ); ?>" placeholder="<?php echo esc_attr( $control[0] ); ?>" aria-label="<?php echo esc_attr( $field['label'] . ': ' . $control[0] ); ?>" autocomplete="<?php echo esc_attr( $control[1] ); ?>" maxlength="<?php echo esc_attr( (string) $control[2] ); ?>"<?php if ( $required && $control[3] ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>>
                    <?php endforeach; ?>
                    <?php if ( ! empty( $address_parts['country'] ) ) : ?>
                        <div class="ui-address-country"><?php self::render_country_select( $name . '[country]', $label_id, HMDIA_Registration_Registration_Fields::address_default_country( $field ), __( 'Select a country', 'hmdia-login-registration' ), $required, $preview ); ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
        </fieldset>
        <?php
    }

    private static function render_presentation_field( $field ) {
        $type = $field['type'];
        $description = in_array( $type, array( 'separator', 'spacer' ), true ) ? '' : ( $field['description'] ?? '' );
        ?>
        <div class="ui-contact-layout-item ui-contact-layout-<?php echo esc_attr( $type ); ?>" data-contact-preview-field="<?php echo esc_attr( $field['key'] ); ?>"<?php if ( 'spacer' === $type ) : ?> style="<?php echo '' === $description ? 'height' : 'min-height'; ?>:<?php echo esc_attr( (string) $field['spacer_height'] ); ?>px"<?php if ( '' === $description ) : ?> aria-hidden="true"<?php endif; ?><?php endif; ?>>
            <?php if ( 'separator' === $type ) :
                $thickness = $field['separator_thickness'] ?? 1;
                $color = $field['separator_color'] ?? '';
                // Saved separator settings take priority over the form's protected defaults.
                $style = 1 === $thickness ? '' : 'height:' . $thickness . 'px !important;';
                if ( '' !== $color ) {
                    $style .= 'background-color:' . $color . ' !important;';
                }
                ?>
                <hr aria-hidden="true"<?php if ( '' !== $style ) : ?> style="<?php echo esc_attr( $style ); ?>"<?php endif; ?>>
            <?php elseif ( 'heading' === $type ) : ?>
                <?php
                $level = $field['heading_level'];
                printf( '<%1$s>%2$s</%1$s>', esc_attr( $level ), esc_html( $field['label'] ) );
                ?>
            <?php elseif ( 'html' === $type ) : ?>
                <?php echo self::sanitize_presentation_html( $field['html_content'], true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized by the local contact content allowlist and balanced as an HTML fragment. ?>
            <?php endif; ?>
            <?php HMDIA_Registration_Settings::render_field_description( $description ); ?>
        </div>
        <?php
    }

    private static function render_field( $field, $preview = false, $groups = array() ) {
        $key = sanitize_key( $field['key'] );
        $type = sanitize_key( $field['type'] );
        if ( 'group' === $type ) {
            if ( ! empty( $groups[ $key ] ) ) {
                ?>
                <div class="ui-contact-group" data-contact-preview-field="<?php echo esc_attr( $key ); ?>">
                    <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
                    <?php self::render_fields( $groups[ $key ], $preview, $groups ); ?>
                </div>
                <?php
            }
            return;
        }
        if ( in_array( $type, self::presentation_types(), true ) ) {
            self::render_presentation_field( $field );
            return;
        }
        $required = ! empty( $field['required'] );
        HMDIA_Field_Rules::marker( $field, $preview );
        $name = $preview ? '' : 'contact_fields[' . $key . ']';
        $options_layout = isset( $field['options_layout'] ) && 'horizontal' === $field['options_layout'] ? 'horizontal' : 'vertical';
        if ( 'table' === $type ) {
            HMDIA_Registration_Contact_Table::render( $field, $name, $preview );
            return;
        }
        if ( 'hidden' === $type ) {
            ?><input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( empty( $field['rules']['source'] ) && isset( $field['default_value'] ) ? $field['default_value'] : '' ); ?>" data-contact-preview-field="<?php echo esc_attr( $key ); ?>"<?php disabled( $preview ); ?>><?php
            return;
        }
        if ( 'file' === $type ) {
            $label_id = wp_unique_id( 'hmdia-contact-upload-label-' );
            ?>
            <div class="ui-contact-field ui-contact-field-file" data-contact-preview-field="<?php echo esc_attr( $key ); ?>">
                <span id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i aria-hidden="true">*</i><?php endif; ?></span>
                <?php HMDIA_Field_Uploads::render( $field, 'hmdia_contact_file_' . $key, $required, $label_id, $preview ); ?>
                <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
            </div>
            <?php
            return;
        }
        if ( 'tel' === $type ) {
            self::render_phone_field( $field, $preview );
            return;
        }
        if ( in_array( $type, array( 'country', 'address' ), true ) ) {
            self::render_location_field( $field, $preview );
            return;
        }
        if ( 'radio' === $type ) {
            $group_name = $preview ? wp_unique_id( 'hmdia-contact-preview-radio-' ) : $name;
            ?>
            <fieldset class="ui-contact-field ui-contact-field-radio" data-contact-preview-field="<?php echo esc_attr( $key ); ?>" data-ui-options-layout="<?php echo esc_attr( $options_layout ); ?>">
                <legend><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i aria-hidden="true">*</i><?php endif; ?></legend>
                <div class="ui-contact-radio-options">
                    <?php foreach ( $field['options'] as $option_index => $option ) : ?>
                        <label class="ui-contact-radio-option"><input type="radio" name="<?php echo esc_attr( $group_name ); ?>" value="<?php echo esc_attr( $option ); ?>"<?php if ( $required && 0 === $option_index ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>><span><?php echo esc_html( $field['option_labels'][ $option ] ?? $option ); ?></span></label>
                    <?php endforeach; ?>
                </div>
                <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
            </fieldset>
            <?php
            return;
        }
        if ( 'checkbox' === $type && ! empty( $field['options'] ) ) {
            ?>
            <fieldset class="ui-contact-field ui-contact-field-checkbox" data-contact-preview-field="<?php echo esc_attr( $key ); ?>" data-ui-options-layout="<?php echo esc_attr( $options_layout ); ?>" data-ui-checkbox-group<?php if ( $required ) : ?> data-ui-checkbox-group-required<?php endif; ?>>
                <legend><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i aria-hidden="true">*</i><?php endif; ?></legend>
                <div class="ui-contact-checkbox-options">
                    <?php foreach ( $field['options'] as $option_index => $option ) : ?>
                        <label class="ui-contact-checkbox"><input type="checkbox" name="<?php echo esc_attr( $preview ? '' : $name . '[]' ); ?>" value="<?php echo esc_attr( $option ); ?>"<?php if ( 0 === $option_index ) : ?> data-ui-checkbox-group-validator<?php if ( $required ) : ?> required<?php endif; ?><?php endif; ?><?php disabled( $preview ); ?>><i aria-hidden="true"></i><b><?php echo esc_html( $field['option_labels'][ $option ] ?? $option ); ?></b></label>
                    <?php endforeach; ?>
                </div>
                <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
            </fieldset>
            <?php
            return;
        }
        if ( in_array( $type, array( 'select', 'multiselect' ), true ) ) {
            $multiple = 'multiselect' === $type;
            $label_id = wp_unique_id( 'hmdia-contact-choice-label-' );
            $strings = self::multiselect_strings();
            $select_placeholder = $field['placeholder'] ? $field['placeholder'] : $strings[ $multiple ? 'placeholder' : 'singlePlaceholder' ];
            ?>
            <fieldset class="ui-contact-field ui-contact-field-<?php echo esc_attr( $type ); ?> ui-choice-scope" data-contact-preview-field="<?php echo esc_attr( $key ); ?>" <?php echo $multiple ? 'data-ui-contact-multiselect' : 'data-ui-choice-select'; ?>>
                <legend id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i aria-hidden="true">*</i><?php endif; ?></legend>
                <select name="<?php echo esc_attr( $preview ? '' : $name . ( $multiple ? '[]' : '' ) ); ?>"<?php if ( $multiple ) : ?> multiple size="<?php echo esc_attr( (string) max( 2, min( 5, count( $field['options'] ) ) ) ); ?>"<?php endif; ?> aria-labelledby="<?php echo esc_attr( $label_id ); ?>" data-ui-contact-multi-native data-sav-native-select data-placeholder="<?php echo esc_attr( $select_placeholder ); ?>" data-remove-label="<?php echo esc_attr( $strings['removeLabel'] ); ?>" data-selected-label="<?php echo esc_attr( $strings['selectedLabel'] ); ?>" data-empty-label="<?php echo esc_attr( $strings['emptyLabel'] ); ?>"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>>
                    <?php if ( ! $multiple ) : ?><option value=""></option><?php endif; ?>
                    <?php foreach ( $field['options'] as $option ) : ?><option value="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $field['option_labels'][ $option ] ?? $option ); ?></option><?php endforeach; ?>
                </select>
                <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
            </fieldset>
            <?php
            return;
        }
        ?>
        <label class="ui-contact-field ui-contact-field-<?php echo esc_attr( $type ); ?>" data-contact-preview-field="<?php echo esc_attr( $key ); ?>"<?php if ( 'checkbox' === $type ) : ?> data-ui-options-layout="<?php echo esc_attr( $options_layout ); ?>"<?php endif; ?>>
            <span><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i aria-hidden="true">*</i><?php endif; ?></span>
            <?php if ( 'textarea' === $type ) : ?>
                <textarea name="<?php echo esc_attr( $name ); ?>" rows="<?php echo esc_attr( (string) ( $field['textarea_rows'] ?? self::TEXTAREA_ROWS_DEFAULT ) ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>></textarea>
            <?php elseif ( 'checkbox' === $type ) : ?>
                <span class="ui-contact-checkbox"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>><i aria-hidden="true"></i><b><?php echo esc_html( $field['placeholder'] ? $field['placeholder'] : $field['label'] ); ?></b></span>
            <?php elseif ( 'number' === $type ) : ?>
                <input type="number" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"<?php if ( isset( $field['min'] ) ) : ?> min="<?php echo esc_attr( $field['min'] ); ?>"<?php endif; ?><?php if ( isset( $field['max'] ) ) : ?> max="<?php echo esc_attr( $field['max'] ); ?>"<?php endif; ?> step="any" data-hmdia-number<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>>
            <?php else : ?>
                <input type="<?php echo esc_attr( in_array( $type, array( 'email', 'tel', 'url', 'number', 'date' ), true ) ? $type : 'text' ); ?>" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>>
            <?php endif; ?>
            <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
        </label>
        <?php
    }

    private static function fields_by_group( $fields ) {
        $groups = array( '' => array() );
        foreach ( $fields as $index => $field ) {
            $groups[ $field['parent_group'] ?? '' ][ $index ] = $field;
        }
        return $groups;
    }

    /** Combine adjacent or legacy column slots at the position of their first field. */
    private static function builder_items( $fields ) {
        $items = array();
        foreach ( $fields as $index => $field ) {
            $row = array( 'field' => $field, 'index' => $index );
            if ( empty( $field['layout'] ) || empty( $field['column'] ) ) {
                $items[] = $row;
                continue;
            }
            $layout = $field['layout'];
            $id = 'layout:' . $layout;
            $items[ $id ]['layout'] = $layout;
            $items[ $id ]['columns'][ $field['column'] ] = $row;
        }
        return $items;
    }

    private static function render_fields( $fields, $preview = false, $groups = null ) {
        if ( null === $groups ) {
            $groups = self::fields_by_group( $fields );
            $fields = $groups[''];
        }
        foreach ( self::builder_items( $fields ) as $item ) {
            if ( isset( $item['field'] ) ) {
                self::render_field( $item['field'], $preview, $groups );
                continue;
            }
            $columns = $item['columns'];
            ?>
            <div class="ui-contact-layout-two" data-contact-preview-layout="<?php echo esc_attr( $item['layout'] ); ?>">
                <?php foreach ( array( 1, 2 ) as $column ) : ?>
                    <div class="ui-contact-layout-column" data-contact-layout-column="<?php echo esc_attr( (string) $column ); ?>"><?php if ( isset( $columns[ $column ] ) ) { self::render_field( $columns[ $column ]['field'], $preview, $groups ); } ?></div>
                <?php endforeach; ?>
            </div>
            <?php
        }
    }

    private function render_form( $settings, $preview = false, $form_id = 0 ) {
        $display = $settings;
        if ( ! $preview ) {
            $context = HMDIA_Registration_Multilingual::contact_context( $form_id );
            foreach ( array( 'title', 'subtitle', 'button' ) as $key ) {
                $display[ $key ] = HMDIA_Registration_Multilingual::text( $settings[ $key ], $context . ' / ' . $key );
            }
            foreach ( $settings['fields'] as $index => $field ) {
                $display['fields'][ $index ] = HMDIA_Registration_Multilingual::field_text( $field, $context );
                if ( 'table' === $field['type'] ) {
                    // The submission is validated against the saved definition in every language.
                    $display['fields'][ $index ]['table_schema'] = HMDIA_Registration_Contact_Table::schema( $field );
                }
            }
        }
        ob_start();
        ?>
        <div class="ui-wrap ui-contact" style="<?php echo esc_attr( self::form_style( $settings, $form_id ) ); ?>" data-ui-root data-ui-contact-root data-hmdia-form-design>
            <div class="ui-card ui-contact-card">
                <div class="ui-head"><h2 data-contact-preview-title><?php echo esc_html( $display['title'] ); ?></h2><p data-contact-preview-subtitle><?php echo esc_html( $display['subtitle'] ); ?></p></div>
                <?php if ( $preview ) : ?>
                    <div class="ui-form ui-contact-form" data-ui-contact-preview-form role="form">
                <?php else : ?>
                    <form class="ui-form ui-contact-form" method="post" data-hmdia-form-guard enctype="multipart/form-data" data-ui-form="contact" data-ui-contact-form novalidate>
                        <?php HMDIA_Registration_Security::render_form_script_notice(); ?>
                        <?php if ( $form_id ) : ?>
                            <input type="hidden" name="hmdia_contact_form_id" value="<?php echo esc_attr( (string) $form_id ); ?>">
                            <input type="hidden" name="hmdia_contact_form_nonce" value="<?php echo esc_attr( wp_create_nonce( 'hmdia_contact_form_' . $form_id ) ); ?>">
                        <?php endif; ?>
                <?php endif; ?>
                    <div class="ui-contact-fields" data-contact-preview-fields>
                        <?php self::render_fields( $display['fields'], $preview ); ?>
                    </div>
                    <?php if ( $form_id ) { do_action( 'hmdia_registration_additional_contact_flow_markup', $form_id, $settings['fields'], (bool) $preview ); } else { do_action( 'hmdia_registration_form_flow_markup', 'contact', $settings['fields'], (bool) $preview ); } ?>
                    <?php if ( ! $preview ) : ?><?php echo wp_kses( $this->frontend->contact_spam_widget( $settings ), HMDIA_Registration_Security::allowed_ui_html() ); ?><?php endif; ?>
                    <div class="ui-status" role="status" aria-live="polite"></div>
                    <div class="ui-submit-spacing">
                        <button class="ui-submit" type="submit" disabled<?php if ( ! $preview ) : ?> data-hmdia-await-handler<?php endif; ?>>
                            <span data-contact-preview-button><?php echo esc_html( $display['button'] ); ?></span>
                            <?php if ( ! $preview ) : ?>
                                <i class="ui-spinner" aria-hidden="true"></i>
                                <span class="hmdia-contact-submit-waiting"><?php esc_html_e( 'Sending…', 'hmdia-login-registration' ); ?></span>
                            <?php endif; ?>
                        </button>
                    </div>
                <?php if ( $preview ) : ?>
                    </div>
                <?php else : ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode( $attributes = array() ) {
        $attributes = shortcode_atts( array( 'id' => '0' ), $attributes, 'hmdia_contact_form' );
        $form_id = self::parse_form_id( $attributes['id'] );
        $settings = self::settings( $form_id );
        if ( ! self::available() || empty( $settings['enabled'] ) ) {
            return current_user_can( 'manage_options' ) ? '<div class="ui-notice ui-notice-info">' . esc_html__( 'This HMDIA Contact Form is unavailable. Check HMDIA Login → Forms → Contact forms.', 'hmdia-login-registration' ) . '</div>' : '';
        }
        $this->frontend->enqueue_external_assets();
        wp_enqueue_style( 'hmdia-registration-contact-form', HMDIA_REGISTRATION_URL . 'assets/css/contact-form.css', array( 'hmdia-registration-front' ), self::style_version() );
        self::enqueue_multiselect_assets();
        if ( in_array( 'table', array_column( $settings['fields'], 'type' ), true ) ) {
            HMDIA_Registration_Contact_Table::enqueue();
        }
        return $this->render_form( $settings, false, $form_id );
    }

    public static function admin_preview( $form_id = 0, $draft = array() ) {
        $instance = isset( $GLOBALS['hmdia_registration_contact_form_instance'] ) && $GLOBALS['hmdia_registration_contact_form_instance'] instanceof self ? $GLOBALS['hmdia_registration_contact_form_instance'] : null;
        $settings = self::settings( $form_id );
        if ( ! $instance || ! $settings ) {
            return '';
        }

        // A Design preview may render the currently edited form without saving it.
        foreach ( array( 'title', 'subtitle', 'button' ) as $key ) {
            if ( isset( $draft[ $key ] ) ) {
                $settings[ $key ] = self::limit_text_bytes( sanitize_text_field( $draft[ $key ] ), 240 );
            }
        }
        if ( isset( $draft['fields'] ) || '1' === ( $draft['fields_present'] ?? '' ) ) {
            $settings['fields'] = self::sanitize_fields( $draft['fields'] ?? array() );
        }

        return $instance->render_form( $settings, true, $form_id );
    }

    private static function posted_value( $field, $posted, $phone_local, $phone_countries, $label ) {
        $key = $field['key'];
        $raw = isset( $posted[ $key ] ) ? $posted[ $key ] : '';
        if ( 'table' === $field['type'] ) {
            return HMDIA_Registration_Contact_Table::posted_rows( $field, $raw );
        }
        // Hidden values are controlled by the saved definition, never by the visitor.
        if ( 'hidden' === $field['type'] ) {
            return HMDIA_Field_Rules::hidden( $field );
        }
        if ( 'file' === $field['type'] ) {
            return '';
        }
        if ( 'address' === $field['type'] ) {
            if ( ! array_key_exists( $key, $posted ) ) { $raw = array(); }
            $bounds = array( 'line1' => 160, 'line2' => 160, 'city' => 100, 'state' => 100, 'postal' => 30, 'country' => 2 );
            if ( ! is_array( $raw ) || array_diff( array_keys( $raw ), array_keys( $bounds ) ) ) {
                return new WP_Error( 'hmdia_contact_address_shape', __( 'The address field format is invalid.', 'hmdia-login-registration' ) );
            }
            $visible = HMDIA_Registration_Registration_Fields::address_parts( $field );
            $value = array();
            foreach ( $bounds as $part => $limit ) {
                // Saved visibility controls collection, even if a visitor supplies a hidden part.
                if ( empty( $visible[ $part ] ) ) { continue; }
                $part_raw = array_key_exists( $part, $raw ) ? $raw[ $part ] : '';
                if ( ! is_string( $part_raw ) || strlen( $part_raw ) > 4 * $limit ) {
                    return new WP_Error( 'hmdia_contact_address_shape', __( 'The address field format is invalid.', 'hmdia-login-registration' ) );
                }
                $part_value = sanitize_text_field( wp_unslash( $part_raw ) );
                $length = function_exists( 'mb_strlen' ) ? mb_strlen( $part_value, 'UTF-8' ) : preg_match_all( '/./us', $part_value );
                if ( false === $length || $length > $limit ) {
                    return new WP_Error( 'hmdia_contact_address_shape', __( 'The address field format is invalid.', 'hmdia-login-registration' ) );
                }
                $value[ $part ] = $part_value;
            }
            if ( isset( $value['country'] ) ) { $value['country'] = strtoupper( $value['country'] ); }
            if ( isset( $value['country'] ) && '' !== $value['country'] && ! isset( HMDIA_Registration_Registration_Fields::countries()[ $value['country'] ] ) ) {
                return new WP_Error( 'hmdia_contact_country', __( 'Choose a valid country.', 'hmdia-login-registration' ) );
            }
            if ( empty( $field['rules']['parts'] ) && ! empty( $field['required'] ) ) {
                foreach ( array( 'line1', 'city', 'country' ) as $part ) {
                    if ( ! empty( $visible[ $part ] ) && '' === $value[ $part ] ) {
                        return new WP_Error( 'hmdia_contact_address_required', sprintf( /* translators: %s: Address field label. */ __( 'Complete the required parts of %s.', 'hmdia-login-registration' ), $label ) );
                    }
                }
            }
            return array_filter( $value, static function ( $part ) { return '' !== $part; } ) ? $value : array();
        }
        $checkbox_group = 'checkbox' === $field['type'] && ! empty( $field['options'] );
        if ( 'multiselect' === $field['type'] || $checkbox_group ) {
            if ( ! array_key_exists( $key, $posted ) || ( ! $checkbox_group && '' === $raw ) ) { return array(); }
            if ( ! is_array( $raw ) || count( $raw ) > 40 ) {
                return new WP_Error( $checkbox_group ? 'hmdia_contact_checkbox_shape' : 'hmdia_contact_multiselect_shape', __( 'Choose valid options.', 'hmdia-login-registration' ) );
            }
            $selected = array();
            foreach ( $raw as $option ) {
                if ( ! is_string( $option ) || strlen( $option ) > 500 ) {
                    return new WP_Error( $checkbox_group ? 'hmdia_contact_checkbox_shape' : 'hmdia_contact_multiselect_shape', __( 'Choose valid options.', 'hmdia-login-registration' ) );
                }
                $option = wp_unslash( $option );
                if ( ! in_array( $option, $field['options'], true ) ) {
                    return new WP_Error( 'hmdia_contact_option', __( 'Choose a valid option.', 'hmdia-login-registration' ) );
                }
                if ( ! in_array( $option, $selected, true ) ) { $selected[] = $option; }
            }
            return $selected;
        }
        if ( ! is_scalar( $raw ) ) {
            return new WP_Error( 'hmdia_contact_field_shape', __( 'The contact field format is invalid.', 'hmdia-login-registration' ) );
        }
        $raw = wp_unslash( (string) $raw );
        switch ( $field['type'] ) {
            case 'country':
                $country = strtoupper( trim( $raw ) );
                return '' === $country || isset( HMDIA_Registration_Registration_Fields::countries()[ $country ] ) ? $country : new WP_Error( 'hmdia_contact_country', __( 'Choose a valid country.', 'hmdia-login-registration' ) );
            case 'tel':
                $has_local = array_key_exists( $key, $phone_local );
                $phone = $has_local ? wp_unslash( (string) $phone_local[ $key ] ) : $raw;
                $region = isset( $phone_countries[ $key ] ) ? strtoupper( trim( wp_unslash( (string) $phone_countries[ $key ] ) ) ) : null;
                if ( null === $region && ( $has_local || '+' !== substr( ltrim( $phone ), 0, 1 ) ) ) {
                    $region = $field['default_country'];
                }
                return HMDIA_Registration_Field_Validation::phone( $phone, $region );
            case 'radio':
            case 'select':
                return '' === $raw || in_array( $raw, $field['options'], true ) ? $raw : new WP_Error( 'hmdia_contact_option', __( 'Choose a valid option.', 'hmdia-login-registration' ) );
            case 'email':
                return HMDIA_Registration_Field_Validation::email( $raw );
            case 'url':
                return HMDIA_Registration_Field_Validation::url( $raw );
            case 'textarea':
                return sanitize_textarea_field( $raw );
            case 'text':
                return sanitize_text_field( $raw );
            case 'number':
                return HMDIA_Registration_Field_Validation::number( $raw, $field );
            case 'date':
                return HMDIA_Registration_Field_Validation::date( $raw );
            case 'checkbox':
                return '' !== $raw ? __( 'Yes', 'hmdia-login-registration' ) : '';
            default:
                return self::limit_text_bytes( sanitize_text_field( $raw ), 500 );
        }
    }

    private static function rate_limit() {
        return ! is_wp_error( HMDIA_Registration_Request_Limiter::allow( 'contact_submit', HMDIA_Registration_Security::client_ip(), 5, 15 * MINUTE_IN_SECONDS ) );
    }

    /** Format selected contact choices for scalar email and inbox display contracts. */
    private static function value_text( $value, $type = '', $field = array() ) {
        if ( 'table' === $type ) {
            $row_labels = 'fixed' === ( $field['table_row_mode'] ?? '' ) ? $field['table_rows'] : array();
            return is_array( $value ) ? HMDIA_Registration_Contact_Table::value_text( $value, $field['table_columns'], $row_labels ) : '';
        }
        if ( 'file' === $type ) {
            if ( ! is_array( $value ) ) { return ''; }
            $items = isset( $value['name'] ) ? array( $value ) : $value;
            return implode( ', ', array_map( 'sanitize_file_name', array_filter( array_column( $items, 'name' ), 'is_string' ) ) );
        }
        if ( 'country' === $type && is_string( $value ) ) {
            $countries = HMDIA_Registration_Registration_Fields::countries();
            return isset( $countries[ $value ] ) ? $countries[ $value ]['name'] : $value;
        }
        if ( is_array( $value ) && array_key_exists( 'line1', $value ) ) {
            $parts = array();
            foreach ( array( 'line1', 'line2', 'city', 'state', 'postal' ) as $part ) {
                if ( isset( $value[ $part ] ) && '' !== $value[ $part ] ) { $parts[] = $value[ $part ]; }
            }
            if ( ! empty( $value['country'] ) ) { $parts[] = self::value_text( $value['country'], 'country' ); }
            return implode( ', ', $parts );
        }
        return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
    }

    private static function table_display_rows( $value, $field ) {
        $labels = 'fixed' === ( $field['table_row_mode'] ?? '' ) ? $field['table_rows'] : array();
        return HMDIA_Registration_Contact_Table::display_rows( $value, $field['table_columns'], $labels );
    }

    private static function table_email_html( $rows ) {
        if ( ! $rows ) {
            return '';
        }
        // Escape existing entities as literal text before adding email markup.
        $escape = static function ( $text ) {
            return esc_html( str_replace( '&', '&amp;', $text ) );
        };
        $html = '<span class="hmdia-contact-email-table" style="display:block;max-width:100%">';
        foreach ( $rows as $row ) {
            $lines = array( '<strong class="hmdia-contact-email-table-row-label">' . $escape( $row['label'] ) . '</strong>' );
            foreach ( $row['cells'] as $cell ) {
                /* translators: 1: Table column label, 2: Submitted cell value. */
                $line = sprintf( esc_html__( '%1$s: %2$s', 'hmdia-login-registration' ), $escape( $cell['label'] ), $escape( $cell['value'] ) );
                $lines[] = '<span class="hmdia-contact-email-table-cell">' . $line . '</span>';
            }
            $html .= '<span class="hmdia-contact-email-table-row" style="display:block;margin:0 0 12px;line-height:1.65">' . implode( '<br>', $lines ) . '</span>';
        }
        return $html . '</span>';
    }

    private static function all_fields_html( $values, $fields, $table_html ) {
        $definitions = array_column( $fields, null, 'key' );
        $label_color = HMDIA_Registration_Security::sanitize_design_color( HMDIA_Registration_Settings::get( 'email_button_background' ) ) ?: '#4f46e5';
        // One full-width cell per field keeps long messages readable on small screens.
        $html = '<table class="hmdia-contact-email-fields" role="presentation" width="100%" style="width:100%;max-width:100%;table-layout:fixed;border-collapse:collapse">';
        foreach ( $values as $key => $value ) {
            $field = $definitions[ $key ] ?? array();
            if ( 0 === ( $field['rules']['email'] ?? 1 ) ) {
                continue;
            }
            $value_html = $table_html[ $key ] ?? '';
            if ( ! isset( $table_html[ $key ] ) ) {
                $value_text = str_replace( array( "\r\n", "\r" ), "\n", self::value_text( $value, $field['type'] ?? '', $field ) );
                $paragraphs = preg_split( '/\n(?:[\t ]*\n)+/', trim( $value_text, "\n" ) );
                foreach ( $paragraphs as $index => $paragraph ) {
                    // Escape literal entities too, so submitted text cannot become markup later.
                    $paragraph_html = str_replace( "\n", '<br>', esc_html( str_replace( '&', '&amp;', $paragraph ) ) );
                    $gap = $index < count( $paragraphs ) - 1 ? '12px' : '0';
                    $value_html .= '<div class="hmdia-contact-email-value" style="margin:0 0 ' . $gap . ';padding:0;line-height:1.65">' . $paragraph_html . '</div>';
                }
            }
            $html .= '<tr><td class="hmdia-contact-email-field" width="100%" style="width:100%;padding:0 0 18px;vertical-align:top;overflow-wrap:anywhere;word-wrap:break-word;word-break:break-word"><div class="hmdia-contact-email-label" style="display:block;margin:0 0 4px;font-weight:700;color:' . esc_attr( $label_color ) . '">' . esc_html( $field['label'] ?? ucwords( str_replace( '_', ' ', $key ) ) ) . '</div>' . $value_html . '</td></tr>';
        }
        return $html . '</table>';
    }

    private static function email_body_html( $body ) {
        return '<div class="hmdia-contact-email-body" style="max-width:100%;overflow-wrap:anywhere;word-wrap:break-word;word-break:break-word">' . $body . '</div>';
    }

    private static function copy_headers( $to, $cc, $bcc ) {
        // Reserve the primary address, then Bcc so a duplicate cannot become visible.
        $seen = array( strtolower( $to ) => true );
        $headers = array();
        foreach ( array( 'Bcc' => $bcc, 'Cc' => $cc ) as $header => $list ) {
            $addresses = array();
            foreach ( explode( ', ', self::stored_email_copy_list( $list ) ) as $address ) {
                $identity = strtolower( $address );
                if ( '' !== $address && ! isset( $seen[ $identity ] ) ) {
                    $addresses[] = $address;
                    $seen[ $identity ] = true;
                }
            }
            if ( $addresses ) {
                $headers[] = $header . ': ' . implode( ', ', $addresses );
            }
        }
        return $headers;
    }

    private static function send_contact_email( $to, $subject, $body, $vars, $reply_to, $cc, $bcc ) {
        $to = sanitize_email( $to );
        if ( ! is_email( $to ) ) {
            return false;
        }
        $rendered = HMDIA_Registration_Mailer::render_contact( $subject, self::email_body_html( $body ), $vars );
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        $from_name = sanitize_text_field( (string) HMDIA_Registration_Settings::get( 'email_from_name' ) );
        $from_email = sanitize_email( (string) HMDIA_Registration_Settings::get( 'email_from_email' ) );
        if ( $from_name && is_email( $from_email ) ) {
            $headers[] = 'From: ' . $from_name . ' <' . $from_email . '>';
        }
        $reply_to = sanitize_email( $reply_to );
        if ( is_email( $reply_to ) ) {
            $headers[] = 'Reply-To: ' . $reply_to;
        }
        return wp_mail( $to, $rendered['subject'], $rendered['html'], array_merge( $headers, self::copy_headers( $to, $cc, $bcc ) ) );
    }

    public function submit() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( 'nonce', 'hmdia_contact_form_id', 'hmdia_contact_form_nonce', 'hmdia_contact_request_id', 'sav_hp_company_website', 'g-recaptcha-response', 'cf-turnstile-response' ), array( 'contact_fields', 'contact_phone_local', 'contact_phone_country' ) );
        $form_id = self::parse_form_id( HMDIA_Registration_Security::post_scalar( 'hmdia_contact_form_id', 20 ) );
        $form_nonce = HMDIA_Registration_Security::post_scalar( 'hmdia_contact_form_nonce', 64 );
        if ( $form_id < 0 || ( $form_id && ! wp_verify_nonce( $form_nonce ?? '', 'hmdia_contact_form_' . $form_id ) ) || ( ! $form_id && null !== $form_nonce ) ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        $settings = self::settings( $form_id );
        if ( ! self::available() || empty( $settings['enabled'] ) ) {
            wp_send_json_error( array( 'message' => __( 'This contact form is not available.', 'hmdia-login-registration' ) ), 404 );
        }
        $request_id = HMDIA_Registration_Security::post_scalar( 'hmdia_contact_request_id', 32 );
        if ( null !== $request_id && ! preg_match( '/\A[a-f0-9]{32}\z/', $request_id ) ) {
            wp_send_json_error( array( 'message' => __( 'The contact field request is invalid. Refresh the page and try again.', 'hmdia-login-registration' ) ), 400 );
        }

        $posted = isset( $_POST['contact_fields'] ) && is_array( $_POST['contact_fields'] ) ? $_POST['contact_fields'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- posted_value() unslashes and sanitizes each field once according to type; unslashing the container here would double-unslash user text.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Validate the contact-only keys and scalar shape below; posted_value() then unslashes each value and validates country/number before saving or delivery.
        $phone_local = isset( $_POST['contact_phone_local'] ) ? $_POST['contact_phone_local'] : array();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- The nonce and container shape are checked above; per-phone ISO allowlisting occurs in posted_value().
        $phone_countries = isset( $_POST['contact_phone_country'] ) ? $_POST['contact_phone_country'] : array();
        $input = array( 'fields' => $posted, 'phone_local' => $phone_local, 'phone_countries' => $phone_countries );

        // Older scripts and third-party form clients may have no request ID.
        $receipt_key = null === $request_id ? '' : 'hmdia_registration_contact_receipt_' . hash( 'sha256', $form_id . ':' . get_current_user_id() . ':' . $request_id );
        $receipt = $receipt_key ? get_transient( $receipt_key ) : false;
        $result = false === $receipt
            ? $this->process_submission( $form_id, $settings, $receipt_key, $input )
            : $this->replay_submission( $form_id, $settings, $receipt );

        if ( is_wp_error( $result ) ) {
            if ( 'hmdia_contact_submission_error' !== $result->get_error_code() ) {
                $result = self::submission_error( __( 'We could not send your message. Please try again. Your message has not been cleared.', 'hmdia-login-registration' ), 503 );
            }
            $data = $result->get_error_data();
            $response = array( 'message' => $result->get_error_message() );
            if ( '' !== $data['field'] ) {
                $response['field'] = $data['field'];
            }
            wp_send_json_error( $response, $data['status'] );
        }
        wp_send_json_success( $result );
    }

    private static function submission_error( $message, $status = null, $field = '' ) {
        return new WP_Error( 'hmdia_contact_submission_error', $message, array( 'status' => $status, 'field' => $field ) );
    }

    private function replay_submission( $form_id, $settings, $receipt ) {
        if ( is_array( $receipt ) && array_key_exists( 'admin_sent', $receipt ) ) {
            return $this->success_response( $form_id, $settings, (bool) $receipt['admin_sent'] );
        }
        return self::submission_error( __( 'We could not confirm delivery yet. Wait a moment and try again without changing your message.', 'hmdia-login-registration' ), 503 );
    }

    private static function reserve_submission( $key ) {
        return HMDIA_Registration_Security::with_lock(
            'contact_receipt|' . get_current_blog_id() . '|' . $key,
            static function () use ( $key ) {
                // Recheck shared state. An earlier read in this request may have
                // cached a miss before another worker claimed the submission.
                if ( wp_using_ext_object_cache() ) {
                    $receipt = wp_cache_get( $key, 'transient', true );
                } else {
                    wp_cache_delete( '_transient_' . $key, 'options' );
                    wp_cache_delete( '_transient_timeout_' . $key, 'options' );
                    wp_cache_delete( 'notoptions', 'options' );
                    $receipt = get_transient( $key );
                }
                if ( false !== $receipt ) {
                    return $receipt;
                }
                if ( set_transient( $key, 'pending', DAY_IN_SECONDS ) ) {
                    return true;
                }
                return self::submission_error( __( 'We could not send your message. Please try again. Your message has not been cleared.', 'hmdia-login-registration' ), 503 );
            }
        );
    }

    private function process_submission( $form_id, $settings, $receipt_key, $input ) {
        if ( ! self::rate_limit() ) {
            return self::submission_error( __( 'Too many messages were submitted. Please wait and try again.', 'hmdia-login-registration' ), 429 );
        }

        $captcha = $this->frontend->verify_contact_spam( $settings );
        if ( is_wp_error( $captcha ) ) {
            return self::submission_error( $captcha->get_error_message() );
        }

        $posted = $input['fields'];
        $all_submission_fields = self::submission_fields( $settings['fields'] );
        $scalar_keys = array();
        $multiple_keys = array();
        foreach ( $all_submission_fields as $field ) {
            if ( in_array( $field['type'], array( 'multiselect', 'address' ), true ) || ( 'checkbox' === $field['type'] && ! empty( $field['options'] ) ) ) { $multiple_keys[] = $field['key']; }
            else { $scalar_keys[] = $field['key']; }
        }
        HMDIA_Registration_Security::require_input_shape( $posted, $scalar_keys, $multiple_keys );
        if ( array_diff( array_keys( $posted ), array_column( $all_submission_fields, 'key' ) ) ) {
            return self::submission_error( __( 'The contact field request is invalid. Refresh the page and try again.', 'hmdia-login-registration' ), 400 );
        }
        $phone_keys = array();
        foreach ( $all_submission_fields as $field ) {
            if ( 'tel' === $field['type'] ) { $phone_keys[] = $field['key']; }
        }
        $phone_local = $input['phone_local'];
        $phone_countries = $input['phone_countries'];
        HMDIA_Registration_Security::require_input_shape( $phone_local, $phone_keys );
        HMDIA_Registration_Security::require_input_shape( $phone_countries, $phone_keys );
        if ( array_diff( array_keys( $phone_local ), $phone_keys ) || array_diff( array_keys( $phone_countries ), $phone_keys ) ) {
            return self::submission_error( __( 'The phone field request is invalid. Refresh the page and try again.', 'hmdia-login-registration' ), 400 );
        }
        $settings['fields'] = self::submission_fields( HMDIA_Registration_Registration_Fields::active_submission_definitions( $settings['fields'], 'contact', $form_id ) );
        $values = array();
        foreach ( $settings['fields'] as $field ) {
            $field_name = ( 'tel' === $field['type'] ? 'contact_phone_local' : 'contact_fields' ) . '[' . $field['key'] . ']';
            $label = HMDIA_Registration_Multilingual::text( $field['label'], HMDIA_Registration_Multilingual::contact_context( $form_id ) . ' / ' . $field['key'] . ' / label' );
            $value = self::posted_value( $field, $posted, $phone_local, $phone_countries, $label );
            if ( ! empty( $field['rules'] ) || in_array( $field['type'], array( 'text', 'textarea' ), true ) ) {
                $value = HMDIA_Field_Rules::validate( $field, $value, $phone_countries[ $field['key'] ] ?? '', 'contact' );
            }
            if ( is_wp_error( $value ) ) {
                return self::submission_error( $value->get_error_message(), 400, $field_name );
            }
            if ( ! in_array( $field['type'], array( 'file', 'address' ), true ) && ! empty( $field['required'] ) && ( is_array( $value ) ? ! $value : '' === trim( $value ) ) ) {
                return self::submission_error( sprintf( /* translators: 1: field label. */ __( '%s is required.', 'hmdia-login-registration' ), $label ), null, $field_name );
            }
            $values[ $field['key'] ] = $value;
        }

        $uploads = HMDIA_Registration_Contact_Uploads::validate_request( $settings['fields'], $all_submission_fields );
        if ( is_wp_error( $uploads ) ) {
            return self::submission_error( $uploads->get_error_message(), 400 );
        }
        // Claim the retry ID before any durable effect. Release the database
        // lock before staging files or sending mail so other requests can proceed.
        if ( $receipt_key ) {
            $claim = self::reserve_submission( $receipt_key );
            if ( is_wp_error( $claim ) ) {
                return $claim;
            }
            if ( true !== $claim ) {
                return $this->replay_submission( $form_id, $settings, $claim );
            }
        }
        $staged_uploads = array();
        foreach ( $settings['fields'] as $field ) {
            if ( 'file' !== $field['type'] || empty( $uploads[ $field['key'] ] ) ) { continue; }
            $records = array();
            $selected = $uploads[ $field['key'] ];
            foreach ( ! empty( $field['upload_rules']['multiple'] ) ? $selected : array( $selected ) as $file ) {
                $upload = HMDIA_Registration_Contact_Uploads::stage( $field, $file );
                if ( is_wp_error( $upload ) ) {
                    HMDIA_Registration_Contact_Uploads::rollback( $staged_uploads );
                    if ( $receipt_key ) {
                        delete_transient( $receipt_key );
                    }
                    return self::submission_error( $upload->get_error_message(), 400 );
                }
                $staged_uploads[] = $upload;
                $records[] = $upload;
            }
            $values[ $field['key'] ] = ! empty( $field['upload_rules']['multiple'] ) ? $records : $records[0];
        }

        $text_values = array();
        $table_rows = array();
        $event_values = $values;
        $event_files = array();
        foreach ( $settings['fields'] as $field ) {
            if ( 'file' === $field['type'] && ! empty( $values[ $field['key'] ] ) ) {
                $key = $field['key'];
                $event_files[ $key ] = ! empty( $field['upload_rules']['multiple'] ) ? $values[ $key ] : array( $values[ $key ] );
                // Existing integrations expect a single attachment record per field.
                $event_values[ $key ] = $event_files[ $key ][0];
            }
            $text_values[ $field['key'] ] = self::value_text( $values[ $field['key'] ], $field['type'], $field );
            if ( 'table' === $field['type'] ) {
                // The contact webhook contract accepts custom types as text.
                $event_values[ $field['key'] ] = $text_values[ $field['key'] ];
                $table_rows[ $field['key'] ] = self::table_display_rows( $values[ $field['key'] ], $field );
            }
        }
        $table_html = array_map( array( __CLASS__, 'table_email_html' ), $table_rows );
        $stored_values = $text_values;
        $excluded_keys = array();
        foreach ( $settings['fields'] as $field ) {
            if ( 'hidden' !== $field['type'] ) {
                continue;
            }
            $key = $field['key'];
            if ( 0 === ( $field['rules']['save'] ?? 1 ) ) {
                $excluded_keys[ $key ] = true;
                unset( $stored_values[ $key ] );
            }
            if ( 0 === ( $field['rules']['email'] ?? 1 ) || ( ! empty( $field['rules']['source'] ) && in_array( $key, array( 'name', 'subject', 'email' ), true ) ) ) {
                unset( $text_values[ $key ] );
            }
        }
        $email = isset( $text_values['email'] ) ? sanitize_email( $text_values['email'] ) : '';
        $name = isset( $text_values['name'] ) ? sanitize_text_field( $text_values['name'] ) : '';
        if ( '' === $name && is_email( $email ) ) {
            $name = strstr( $email, '@', true );
        }
        $subject = isset( $text_values['subject'] ) ? sanitize_text_field( $text_values['subject'] ) : __( 'Contact form message', 'hmdia-login-registration' );
        $vars = array_merge(
            $text_values,
            array(
                'name'            => $name,
                'email'           => $email,
                'phone'           => $text_values['phone'] ?? '',
                'subject'         => $subject,
                'message'         => isset( $text_values['message'] ) ? $text_values['message'] : '',
                'all_fields'      => self::all_fields_html( $values, $settings['fields'], $table_html ),
                'submission_date' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
                'site_name'       => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
                'site_url'        => home_url( '/' ),
                'year'            => wp_date( 'Y' ),
            )
        );

        $vars = self::with_field_variables( $vars, $all_submission_fields, $text_values, $table_html );

        $submission_id = 0;
        if ( ! empty( $settings['store_submissions'] ) && class_exists( 'HMDIA_Registration_Form_Submissions' ) ) {
            $submission_id = HMDIA_Registration_Form_Submissions::insert(
                array(
                    'form_key'     => 'contact',
                    'form_id'      => $form_id,
                    'form_label'   => $form_id ? ( self::stored_form( $form_id )['name'] ?? __( 'Contact form', 'hmdia-login-registration' ) ) : __( 'Contact form', 'hmdia-login-registration' ),
                    'user_id'      => get_current_user_id(),
                    'sender_name'  => isset( $excluded_keys['name'] ) ? '' : $name,
                    'sender_email' => $email,
                    'subject'      => isset( $excluded_keys['subject'] ) ? '' : $subject,
                    'payload'      => $stored_values,
                    'field_labels' => array_diff_key( array_column( $settings['fields'], 'label', 'key' ), $excluded_keys ),
                    'table_rows'   => $table_rows,
                )
            );
        }

        $upload_commit = HMDIA_Registration_Contact_Uploads::commit( $staged_uploads, $submission_id, $email, $form_id );
        if ( is_wp_error( $upload_commit ) ) {
            HMDIA_Registration_Contact_Uploads::rollback( $staged_uploads );
            $removed = ! $submission_id || HMDIA_Registration_Form_Submissions::discard_failed_contact_submission( $submission_id );
            if ( $receipt_key && $removed ) {
                delete_transient( $receipt_key );
            }
            return self::submission_error( __( 'We could not send your message. Please try again. Your message has not been cleared.', 'hmdia-login-registration' ), 503 );
        }

        if ( $receipt_key && $submission_id ) {
            set_transient( $receipt_key, array( 'admin_sent' => false ), DAY_IN_SECONDS );
        }

        $admin_sent = false;
        $user_sent = false;
        if ( ! empty( $settings['email_admin_active'] ) ) {
            $admin_vars = $vars;
            if ( $staged_uploads ) {
                $upload_links = '';
                foreach ( $staged_uploads as $upload ) {
                    $url = HMDIA_Registration_Private_Files::url( $upload['attachment_id'] );
                    $upload_links .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $upload['name'] ) . '</a></li>';
                }
                $admin_vars['all_fields'] .= '<ul>' . $upload_links . '</ul>';
            }
            $admin_sent = self::send_contact_email( $settings['recipient_email'], $settings['email_admin_subject'], $settings['email_admin_body'], $admin_vars, $email, $settings['email_admin_cc'], $settings['email_admin_bcc'] );
        }
        // A visitor receipt must follow a durable save or administrator-mail handoff.
        if ( ! $submission_id && ! $admin_sent ) {
            HMDIA_Registration_Contact_Uploads::rollback( $staged_uploads );
            if ( $receipt_key ) {
                delete_transient( $receipt_key );
            }
            return self::submission_error( __( 'We could not send your message. Please try again. Your message has not been cleared.', 'hmdia-login-registration' ), 503 );
        }
        if ( $receipt_key ) {
            set_transient( $receipt_key, array( 'admin_sent' => $admin_sent ), DAY_IN_SECONDS );
        }
        if ( ! empty( $settings['email_user_active'] ) && is_email( $email ) ) {
            $user_sent = self::send_contact_email( $email, $settings['email_user_subject'], $settings['email_user_body'], $vars, '', $settings['email_user_cc'], $settings['email_user_bcc'] );
        }
        if ( $submission_id && class_exists( 'HMDIA_Registration_Form_Submissions' ) ) {
            HMDIA_Registration_Form_Submissions::update_delivery( $submission_id, $admin_sent, $user_sent );
        }

        /**
         * Observe an accepted contact submission after persistence and email bookkeeping.
         *
         * @param array $values Sanitized values. Choice groups contain option strings, addresses contain named parts, and uploads contain attachment metadata. Never includes CAPTCHA tokens or uploaded file bytes.
         * @param int $submission_id Stored submission ID, or zero when storage is unavailable.
         * @param array $files All attachment records grouped by field key.
         */
        if ( ! $form_id ) {
            do_action( 'hmdia_registration_contact_completed', $event_values, $submission_id, $event_files );
        }
        /**
         * Observe an accepted submission for the default or a specific contact form.
         *
         * @param array $values Sanitized submitted values.
         * @param int $submission_id Stored submission ID, or zero when not stored.
         * @param int $form_id Contact form ID, or zero for the default form.
         * @param array $files All attachment records grouped by field key.
         */
        do_action( 'hmdia_registration_contact_form_completed', $event_values, $submission_id, $form_id, $event_files );

        return $this->success_response( $form_id, $settings, $admin_sent );
    }

    private function success_response( $form_id, $settings, $admin_sent ) {
        $message = HMDIA_Registration_Multilingual::text( $settings['success_message'], HMDIA_Registration_Multilingual::contact_context( $form_id ) . ' / success_message' );
        if ( ! $form_id && ! $admin_sent && '' === $message ) {
            $message = __( 'Thanks — your message has been received.', 'hmdia-login-registration' );
        }
        return array( 'message' => $message );
    }

    private static function with_field_variables( $variables, $fields, $values, $table_html ) {
        $table_variables = array();
        $reserved = HMDIA_Registration_Field_Keys::reserved( 'contact' );
        foreach ( $fields as $field ) {
            $field_key = $field['key'];
            foreach ( HMDIA_Registration_Field_Keys::tokens( $field ) as $key ) {
                $available = ! array_key_exists( $key, $variables );
                if ( $available ) {
                    $variables[ $key ] = $values[ $field_key ] ?? '';
                }
                if ( isset( $table_html[ $field_key ] ) && ( $available || $key === $field_key ) && ! in_array( $key, $reserved, true ) ) {
                    $table_variables[ $key ] = $table_html[ $field_key ];
                }
            }
        }
        if ( $table_variables ) {
            $variables[ HMDIA_Registration_Mailer::CONTACT_TABLE_VARIABLES ] = $table_variables;
        }
        return $variables;
    }

    private static function email_copy_fields( $form_id, $root, $prefix, $settings ) {
        if ( ! self::supports_email_copies( $form_id ) ) {
            return array();
        }
        $help = __( 'Enter email addresses separated by commas.', 'hmdia-login-registration' );
        return array(
            array( 'type' => 'text', 'name' => $root . '[' . $prefix . '_cc]', 'label' => __( 'Cc', 'hmdia-login-registration' ), 'value' => $settings[ $prefix . '_cc' ], 'help' => $help, 'placeholder' => 'name@example.com', 'copy_recipient' => 'cc' ),
            array( 'type' => 'text', 'name' => $root . '[' . $prefix . '_bcc]', 'label' => __( 'Bcc', 'hmdia-login-registration' ), 'value' => $settings[ $prefix . '_bcc' ], 'help' => $help, 'placeholder' => 'name@example.com', 'copy_recipient' => 'bcc' ),
        );
    }

    public static function email_types( $types ) {
        if ( ! self::active() && count( self::form_choices() ) < 2 ) {
            return $types;
        }
        $form_id = class_exists( 'HMDIA_Registration_Contact_Emails' ) ? HMDIA_Registration_Contact_Emails::selected_form_id( wp_doing_ajax() ) : 0;
        if ( null === $form_id ) {
            return $types;
        }
        $settings = self::settings( $form_id );
        if ( ! $settings ) {
            return $types;
        }
        $input_root = $form_id ? 'hmdia_contact_email' : 'hmdia_contact';
        $source = array( 'id' => 'contact_form', 'label' => __( 'Form Builder', 'hmdia-login-registration' ), 'icon' => 'dashicons-email-alt', 'priority' => 10, 'badge' => '' );
        $variables = array( '{name}', '{email}', '{phone}', '{subject}', '{message}', '{all_fields}', '{submission_date}', '{site_name}', '{site_url}', '{year}' );
        $variable_labels = array();
        foreach ( self::submission_fields( $settings['fields'] ) as $field ) {
            $token = '{' . HMDIA_Registration_Field_Keys::public_key( $field ) . '}';
            if ( ! in_array( $field['type'], array( 'hidden', 'divider', 'space' ), true ) && ! in_array( $token, $variables, true ) ) {
                $variables[] = $token;
                $variable_labels[ $token ] = $field['label'];
            }
        }
        $types['contact_form_user'] = array(
            'source' => $source,
            'recipient' => 'user',
            'label' => __( 'Message received', 'hmdia-login-registration' ),
            'help' => __( 'Sent to the visitor after a valid Contact Form submission.', 'hmdia-login-registration' ),
            'active' => ! empty( $settings['email_user_active'] ),
            'subject' => $settings['email_user_subject'],
            'body' => $settings['email_user_body'],
            'variables' => $variables,
            'variable_labels' => $variable_labels,
            'input_names' => array( 'active' => $input_root . '[email_user_active]', 'subject' => $input_root . '[email_user_subject]', 'body' => $input_root . '[email_user_body]' ),
            'fields' => self::email_copy_fields( $form_id, $input_root, 'email_user', $settings ),
        );
        $types['contact_form_admin'] = array(
            'source' => $source,
            'recipient' => 'admin',
            'label' => __( 'New contact message', 'hmdia-login-registration' ),
            'help' => __( 'Sent to the configured recipient after a valid Contact Form submission. Reply-To uses the visitor’s email address.', 'hmdia-login-registration' ),
            'active' => ! empty( $settings['email_admin_active'] ),
            'subject' => $settings['email_admin_subject'],
            'body' => $settings['email_admin_body'],
            'variables' => $variables,
            'variable_labels' => $variable_labels,
            'input_names' => array( 'active' => $input_root . '[email_admin_active]', 'subject' => $input_root . '[email_admin_subject]', 'body' => $input_root . '[email_admin_body]' ),
            'fields' => array_merge( array(
                array( 'type' => 'email', 'name' => $input_root . '[recipient_email]', 'label' => __( 'Recipient email', 'hmdia-login-registration' ), 'value' => $settings['recipient_email'], 'help' => __( 'New Contact Form messages are delivered here.', 'hmdia-login-registration' ), 'placeholder' => 'admin@example.com' ),
            ), self::email_copy_fields( $form_id, $input_root, 'email_admin', $settings ) ),
        );
        return $types;
    }

    public static function email_preview_types( $types ) {
        return self::active() || count( self::form_choices() ) > 1 ? array_values( array_unique( array_merge( (array) $types, array( 'contact_form_user', 'contact_form_admin' ) ) ) ) : $types;
    }

    public static function email_preview_template( $template, $type, $posted ) {
        if ( ! in_array( $type, array( 'contact_form_user', 'contact_form_admin' ), true ) ) {
            return $template;
        }
        $form_id = class_exists( 'HMDIA_Registration_Contact_Emails' ) ? HMDIA_Registration_Contact_Emails::selected_form_id( true ) : 0;
        if ( null === $form_id ) {
            return $template;
        }
        $settings = self::settings( $form_id );
        if ( ! $settings ) {
            return $template;
        }
        $input_root = $form_id ? 'hmdia_contact_email' : 'hmdia_contact';
        $root = isset( $posted[ $input_root ] ) && is_array( $posted[ $input_root ] ) ? wp_unslash( $posted[ $input_root ] ) : array();
        $prefix = 'contact_form_admin' === $type ? 'email_admin' : 'email_user';
        if ( $form_id && HMDIA_Registration_Contact_Emails::preview_uses_defaults( $prefix ) ) {
            $settings = self::settings();
            $root = array();
        }
        return array(
            'subject' => isset( $root[ $prefix . '_subject' ] ) ? sanitize_text_field( $root[ $prefix . '_subject' ] ) : $settings[ $prefix . '_subject' ],
            'body' => self::email_body_html( isset( $root[ $prefix . '_body' ] ) ? wp_kses_post( $root[ $prefix . '_body' ] ) : $settings[ $prefix . '_body' ] ),
        );
    }

    public static function email_preview_variables( $variables, $type ) {
        if ( ! in_array( $type, array( 'contact_form_user', 'contact_form_admin' ), true ) ) {
            return $variables;
        }
        $form_id = class_exists( 'HMDIA_Registration_Contact_Emails' ) ? HMDIA_Registration_Contact_Emails::selected_form_id( true ) : 0;
        $settings = null === $form_id ? array() : self::settings( $form_id );
        if ( ! $settings ) {
            return $variables;
        }
        $settings['fields'] = self::submission_fields( $settings['fields'] );
        $samples = array( 'name' => 'Alex Morgan', 'email' => 'alex@example.com', 'phone' => '+1 555 010 2026', 'subject' => 'Question about my account', 'message' => 'Hello, I would like some help with my account.' );
        $sample_types = array( 'name' => 'text', 'email' => 'email', 'phone' => 'tel', 'subject' => 'text', 'message' => 'textarea' );
        $values = array();
        $table_html = array();
        foreach ( $settings['fields'] as $field ) {
            $options = isset( $field['options'] ) ? $field['options'] : array();
            if ( isset( $sample_types[ $field['key'] ] ) && $sample_types[ $field['key'] ] === $field['type'] ) {
                $value = $samples[ $field['key'] ];
            } else {
                switch ( $field['type'] ) {
                    case 'table':
                        $example_row = array_map( static function ( $column ) {
                            $examples = array( 'text' => __( 'Example', 'hmdia-login-registration' ), 'email' => 'alex@example.com', 'number' => '1' );
                            return $examples[ $column['type'] ] ?? ( $column['options'][0] ?? '' );
                        }, $field['table_columns'] );
                        $value = array_fill( 0, 'fixed' === $field['table_row_mode'] ? count( $field['table_rows'] ) : 1, $example_row );
                        $table_html[ $field['key'] ] = self::table_email_html( self::table_display_rows( $value, $field ) );
                        break;
                    case 'multiselect':
                        $value = array_slice( $options, 0, 2 );
                        break;
                    case 'checkbox':
                        $value = $options ? array_slice( $options, 0, 2 ) : __( 'Yes', 'hmdia-login-registration' );
                        break;
                    case 'select':
                    case 'radio':
                        $value = $options ? reset( $options ) : '';
                        break;
                    case 'country':
                        $value = isset( $field['default_country'] ) ? $field['default_country'] : 'CA';
                        break;
                    case 'address':
                        $value = array( 'line1' => '123 Main Street', 'city' => 'Toronto', 'state' => 'ON', 'postal' => 'M5V 2T6', 'country' => HMDIA_Registration_Registration_Fields::address_default_country( $field ) ?: 'CA' );
                        $value = array_intersect_key( $value, array_filter( HMDIA_Registration_Registration_Fields::address_parts( $field ) ) );
                        break;
                    case 'file':
                        $value = array( 'name' => 'example.pdf' );
                        break;
                    case 'hidden':
                        $value = empty( $field['rules']['source'] ) && ! isset( $field['rules']['email'] ) ? ( $field['default_value'] ?? '' ) : '';
                        break;
                    case 'email':
                        $value = 'alex@example.com';
                        break;
                    case 'tel':
                        $value = '+1 555 010 2026';
                        break;
                    case 'url':
                        $value = 'https://example.com/';
                        break;
                    case 'number':
                        $value = '42';
                        break;
                    case 'date':
                        $value = wp_date( 'Y-m-d' );
                        break;
                    default:
                        $value = __( 'Sample value', 'hmdia-login-registration' );
                }
            }
            $values[ $field['key'] ] = $value;
            $samples[ $field['key'] ] = self::value_text( $value, $field['type'], $field );
        }
        $preview_variables = array_merge(
            $samples,
            array(
                'submission_date' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
                'all_fields' => self::all_fields_html( $values, $settings['fields'], $table_html ),
            ),
            array_intersect_key( (array) $variables, array_flip( array( 'site_name', 'site_url', 'year' ) ) )
        );
        return self::with_field_variables( $preview_variables, $settings['fields'], $samples, $table_html );
    }

    private static function admin_field( $name, $label, $type = 'text', $value = '', $attributes = array() ) {
        if ( 'color' === $type ) {
            $color = HMDIA_Registration_Security::sanitize_design_color( $value ) ?: '#000000';
            ?>
            <label class="sav-field sav-field-color">
                <span><?php echo esc_html( $label ); ?></span>
                <span class="sav-hex-color-control" data-sav-hex-color>
                    <button class="sav-hex-color-swatch" type="button" style="--sav-swatch-color:<?php echo esc_attr( $color ); ?>" aria-label="<?php echo esc_attr( $label . ' color. Open color picker.' ); ?>" data-sav-color-swatch></button>
                    <input class="sav-hex-color-value" type="text" name="hmdia_contact[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( strtoupper( $color ) ); ?>" maxlength="9" spellcheck="false" autocomplete="off" inputmode="text" aria-label="<?php echo esc_attr( $label . ' HEX value' ); ?>" data-sav-color-value>
                </span>
            </label>
            <?php
            return;
        }
        ?><label class="sav-field"><span><?php echo esc_html( $label ); ?></span><input type="<?php echo esc_attr( $type ); ?>" name="hmdia_contact[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $value ); ?>" <?php
        foreach ( (array) $attributes as $attribute => $attribute_value ) {
            if ( ! in_array( $attribute, array( 'min', 'max', 'step', 'data-sav-contact-preview-input' ), true ) || ! is_scalar( $attribute_value ) ) {
                continue;
            }
            if ( 'data-sav-contact-preview-input' !== $attribute && ! is_numeric( $attribute_value ) ) {
                continue;
            }
            echo esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '" ';
        }
        ?>></label><?php
    }

    private static function admin_select( $name, $label, $options, $value ) {
        ?>
        <label class="sav-field">
            <span><?php echo esc_html( $label ); ?></span>
            <select name="hmdia_contact[<?php echo esc_attr( $name ); ?>]">
                <?php foreach ( $options as $option_value => $option_label ) : ?>
                    <option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>><?php echo esc_html( $option_label ); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php
    }

    private static function admin_dimension_field( $settings ) {
        $unit = isset( $settings['max_width_unit'] ) && '%' === $settings['max_width_unit'] ? '%' : 'px';
        $value = absint( $settings['max_width'] );
        ?>
        <label class="sav-field sav-dimension-field sav-contact-width-field">
            <span class="sav-option-label-line"><span><?php esc_html_e( 'Width', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'contact_width', __( 'Width', 'hmdia-login-registration' ), array( __( 'Choose pixels or percentage.', 'hmdia-login-registration' ) ) ); ?></span>
            <span class="sav-dimension-control">
                <input type="number" name="hmdia_contact[max_width]" value="<?php echo esc_attr( $value ); ?>" min="<?php echo '%' === $unit ? '20' : '320'; ?>" max="<?php echo '%' === $unit ? '100' : '1200'; ?>" step="1">
                <select name="hmdia_contact[max_width_unit]" aria-label="<?php esc_attr_e( 'Width unit', 'hmdia-login-registration' ); ?>">
                    <option value="px" <?php selected( $unit, 'px' ); ?>>px</option>
                    <option value="%" <?php selected( $unit, '%' ); ?>>%</option>
                </select>
            </span>
            
        </label>
        <?php
    }

    private static function admin_box_values_field( $base, $label, $settings, $max = 80 ) {
        $sides = array(
            'top'    => __( 'Top', 'hmdia-login-registration' ),
            'right'  => __( 'Right', 'hmdia-login-registration' ),
            'bottom' => __( 'Bottom', 'hmdia-login-registration' ),
            'left'   => __( 'Left', 'hmdia-login-registration' ),
        );
        ?>
        <div class="sav-field sav-field-full sav-box-values-field sav-contact-box-values-field">
            <span><?php echo esc_html( $label ); ?> (px)</span>
            <div class="sav-box-values-control">
                <?php foreach ( $sides as $side => $side_label ) : ?>
                    <?php $key = $base . '_' . $side; ?>
                    <label>
                        <small><?php echo esc_html( $side_label ); ?></small>
                        <input type="number" name="hmdia_contact[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( absint( $settings[ $key ] ) ); ?>" min="0" max="<?php echo esc_attr( absint( $max ) ); ?>" step="1">
                    </label>
                <?php endforeach; ?>
            </div>
            
        </div>
        <?php
    }

    private static function admin_toggle( $name, $label, $checked, $help = '', $disabled = false, $status = '' ) {
        ?>
        <label class="sav-toggle-row">
            <span class="sav-option-label-line">
                <strong><?php echo esc_html( $label ); ?></strong>
                <?php HMDIA_Registration_Settings::render_info_help( 'contact_' . $name, $label, array( $help ) ); ?>
                <?php if ( '' !== $status ) : ?><small class="sav-contact-captcha-status"><?php echo esc_html( $status ); ?></small><?php endif; ?>
            </span>
            <span class="sav-switch">
                <input type="checkbox" name="hmdia_contact[<?php echo esc_attr( $name ); ?>]" value="1" <?php checked( $checked ); ?> <?php disabled( $disabled ); ?>>
                <i aria-hidden="true"></i>
            </span>
        </label>
        <?php
    }

    private static function render_admin_spam_settings( $settings ) {
        $provider = HMDIA_Registration_Login_Security::captcha_configuration();
        $labels = array(
            'recaptcha_v3' => __( 'Google reCAPTCHA v3', 'hmdia-login-registration' ),
            'turnstile'    => __( 'Cloudflare Turnstile', 'hmdia-login-registration' ),
        );
        $ready = $provider['ready'] && isset( $labels[ $provider['type'] ] );
        $status = $ready ? $labels[ $provider['type'] ] : __( 'Not configured', 'hmdia-login-registration' );
        $setup_url = add_query_arg( array( 'page' => 'hmdia-registration-settings', 'general_section' => 'spam' ), admin_url( 'admin.php' ) ) . '#general';
        ?>
        <section class="sav-contact-spam-settings" aria-labelledby="sav-contact-spam-heading">
            <h3 id="sav-contact-spam-heading"><?php esc_html_e( 'Spam protection', 'hmdia-login-registration' ); ?></h3>
            <?php if ( $ready ) : ?>
                <input type="hidden" name="hmdia_contact[captcha_enabled]" value="0">
            <?php endif; ?>
            <?php self::admin_toggle( 'captcha_enabled', __( 'CAPTCHA', 'hmdia-login-registration' ), $ready && ! empty( $settings['captcha_enabled'] ), __( 'Use the CAPTCHA provider configured under General → Captcha to verify submissions from this form.', 'hmdia-login-registration' ), ! $ready, $status ); ?>
            <?php if ( ! $ready ) : ?>
                <a class="sav-contact-captcha-setup" href="<?php echo esc_url( $setup_url ); ?>" data-sav-contact-captcha-setup><?php esc_html_e( 'Set up CAPTCHA', 'hmdia-login-registration' ); ?></a>
            <?php endif; ?>
            <input type="hidden" name="hmdia_contact[honeypot_enabled]" value="0">
            <?php self::admin_toggle( 'honeypot_enabled', __( 'Built-in honeypot', 'hmdia-login-registration' ), ! empty( $settings['honeypot_enabled'] ), __( 'Add an invisible field to this form to catch automated submissions.', 'hmdia-login-registration' ) ); ?>
        </section>
        <?php
    }

    private static function render_admin_field_row( $field, $index, $groups = array() ) {
        $types = self::field_types();
        $presentation_types = self::presentation_types();
        $is_presentation = in_array( $field['type'], $presentation_types, true );
        $is_group = 'group' === $field['type'];
        $has_label = ! $is_presentation || $is_group || 'heading' === $field['type'];
        $type_label = $types[ $field['type'] ] ?? $types['text'];
        $types = array_diff_key( $types, array_flip( $presentation_types ) );
        if ( in_array( $field['key'], array( 'name', 'email', 'phone', 'subject', 'message' ), true ) ) {
            unset( $types['table'] );
        }
        $default_country = self::phone_default_country( isset( $field['default_country'] ) ? $field['default_country'] : '' );
        $address_parts = HMDIA_Registration_Registration_Fields::address_parts( $field );
        $address_country = HMDIA_Registration_Registration_Fields::address_default_country( $field );
        $options = implode( "\n", isset( $field['options'] ) ? (array) $field['options'] : array() );
        $layout = isset( $field['layout'] ) ? sanitize_key( (string) $field['layout'] ) : '';
        $column = isset( $field['column'] ) ? absint( $field['column'] ) : 0;
        $options_layout = isset( $field['options_layout'] ) && 'horizontal' === $field['options_layout'] ? 'horizontal' : 'vertical';
        ?>
        <article class="sav-contact-builder-row" data-sav-contact-field-row<?php if ( $is_presentation ) : ?> data-sav-contact-presentation-row<?php endif; ?><?php if ( $is_group ) : ?> data-sav-contact-group-row<?php endif; ?> data-sav-contact-stable-key="<?php echo esc_attr( $field['key'] ); ?>">
            <input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][key]" value="<?php echo esc_attr( $field['key'] ); ?>" data-sav-contact-field-key>
            <input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][layout]" value="<?php echo esc_attr( $layout ); ?>" data-sav-contact-field-layout>
            <input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][column]" value="<?php echo esc_attr( $column ); ?>" data-sav-contact-field-column>
            <input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][parent_group]" value="<?php echo esc_attr( $field['parent_group'] ?? '' ); ?>" data-sav-contact-parent-group>
            <?php if ( $is_presentation ) : ?>
                <input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][type]" value="<?php echo esc_attr( $field['type'] ); ?>" data-sav-contact-field-type>
                <?php if ( ! $has_label ) : ?>
                    <input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][label]" value="<?php echo esc_attr( $type_label ); ?>">
                <?php endif; ?>
            <?php endif; ?>
            <header>
                <button type="button" class="sav-contact-drag" draggable="true" data-sav-contact-field-drag-handle aria-label="<?php esc_attr_e( 'Drag to reorder field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></button>
                <span class="sav-contact-type-badge" data-sav-contact-field-badge<?php if ( in_array( $field['type'], array( 'separator', 'spacer' ), true ) ) : ?> data-sav-contact-layout-badge<?php endif; ?>><?php echo esc_html( $type_label ); ?></span>
                <strong data-sav-contact-field-summary><?php echo esc_html( $has_label ? $field['label'] : '' ); ?></strong>
                <span class="sav-contact-required-pill" data-sav-contact-required-pill <?php echo ! empty( $field['required'] ) ? '' : 'hidden'; ?>><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span>
                <?php if ( $is_group ) : ?>
                    <button type="button" class="sav-contact-row-remove" data-sav-contact-group-ungroup aria-label="<?php esc_attr_e( 'Ungroup', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Ungroup', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-external" aria-hidden="true"></span></button>
                    <button type="button" class="sav-contact-row-toggle" data-sav-contact-row-toggle aria-expanded="false" aria-label="<?php esc_attr_e( 'Edit group', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
                <?php else : ?>
                    <button type="button" class="sav-contact-row-remove" data-sav-contact-row-remove aria-label="<?php esc_attr_e( 'Remove field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
                    <button type="button" class="sav-contact-row-toggle" data-sav-contact-row-toggle aria-expanded="false" aria-label="<?php esc_attr_e( 'Edit field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
                <?php endif; ?>
            </header>
            <div class="sav-contact-builder-body" data-sav-contact-row-body hidden>
            <?php if ( $is_presentation ) : ?>
                <?php self::render_admin_presentation_settings( $field, $index ); ?>
            <?php else : ?>
                <div class="sav-grid two compact sav-control-grid">
                    <label class="sav-field"><span><?php esc_html_e( 'Type', 'hmdia-login-registration' ); ?></span><select name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][type]" data-sav-contact-field-type data-sav-field-type-select><?php foreach ( $types as $type => $label ) : ?><option value="<?php echo esc_attr( $type ); ?>" <?php selected( $field['type'], $type ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
                    <label class="sav-field"><span><?php esc_html_e( 'Label', 'hmdia-login-registration' ); ?></span><input type="text" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][label]" value="<?php echo esc_attr( $field['label'] ); ?>" maxlength="80" data-sav-contact-field-label></label>
                    <label class="sav-field" data-sav-contact-placeholder<?php echo in_array( $field['type'], array( 'address', 'file', 'hidden' ), true ) ? ' hidden' : ''; ?>><span><?php esc_html_e( 'Placeholder', 'hmdia-login-registration' ); ?></span><input type="text" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][placeholder]" value="<?php echo esc_attr( $field['placeholder'] ); ?>" maxlength="140"></label>
                    <label class="sav-field sav-contact-required-toggle"<?php echo 'hidden' === $field['type'] ? ' hidden' : ''; ?>>
                        <span><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span>
                        <span class="sav-switch"><input type="checkbox" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][required]" value="1" <?php checked( ! empty( $field['required'] ) ); ?> data-sav-contact-field-required><i aria-hidden="true"></i></span>
                    </label>
                    <label class="sav-field" data-sav-contact-textarea-settings <?php echo 'textarea' === $field['type'] ? '' : 'hidden'; ?>>
                        <span><?php esc_html_e( 'Height (rows)', 'hmdia-login-registration' ); ?></span>
                        <input type="number" step="1" min="<?php echo esc_attr( (string) self::TEXTAREA_ROWS_MIN ); ?>" max="<?php echo esc_attr( (string) self::TEXTAREA_ROWS_MAX ); ?>" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][textarea_rows]" value="<?php echo esc_attr( (string) ( $field['textarea_rows'] ?? self::TEXTAREA_ROWS_DEFAULT ) ); ?>" data-sav-contact-textarea-rows="<?php echo esc_attr( (string) self::TEXTAREA_ROWS_DEFAULT ); ?>"<?php disabled( 'textarea' !== $field['type'] ); ?>>
                    </label>
                    <?php if ( in_array( $field['key'], array( 'name', 'email', 'phone', 'subject', 'message' ), true ) ) : ?>
                        <?php HMDIA_Registration_Field_Keys::render_readonly_control( $field['key'], 'contact' ); ?>
                    <?php else : ?>
                        <?php HMDIA_Registration_Field_Keys::render_control( 'hmdia_contact[fields][' . $index . '][public_key]', $field, 'contact' ); ?>
                    <?php endif; ?>
                </div>
                <label class="sav-field sav-field-full" data-sav-contact-country-default <?php echo in_array( $field['type'], array( 'tel', 'country' ), true ) ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Default country', 'hmdia-login-registration' ); ?></span><select name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][default_country]" data-sav-contact-field-country data-sav-country-searchable data-sav-search-placeholder="<?php esc_attr_e( 'Search country or calling code', 'hmdia-login-registration' ); ?>" data-sav-search-empty="<?php esc_attr_e( 'No countries found.', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Default country', 'hmdia-login-registration' ); ?>"><?php foreach ( HMDIA_Registration_Registration_Fields::countries() as $iso => $country ) : ?><option value="<?php echo esc_attr( $iso ); ?>" data-country-flag="<?php echo esc_attr( HMDIA_Registration_Registration_Fields::flag( $iso ) ); ?>" data-country-dial="<?php echo esc_attr( $country['dial'] ); ?>" data-country-name="<?php echo esc_attr( $country['name'] ); ?>" <?php selected( $default_country, $iso ); ?>><?php echo esc_html( HMDIA_Registration_Registration_Fields::flag( $iso ) . ' ' . $country['name'] . ' (' . $country['dial'] . ')' ); ?></option><?php endforeach; ?></select></label>
                <div class="sav-grid two compact sav-control-grid" data-sav-contact-address-parts<?php echo 'address' === $field['type'] ? '' : ' hidden'; ?>>
                    <?php foreach ( HMDIA_Registration_Registration_Fields::address_part_labels() as $part => $part_label ) : ?>
                        <label class="sav-toggle-row"><span><strong><?php echo esc_html( $part_label ); ?></strong></span><span class="sav-switch"><input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][address_parts][<?php echo esc_attr( $part ); ?>]" value="0"><input type="checkbox" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][address_parts][<?php echo esc_attr( $part ); ?>]" value="1" <?php checked( ! empty( $address_parts[ $part ] ) ); ?> data-sav-contact-address-part="<?php echo esc_attr( $part ); ?>"><i aria-hidden="true"></i></span></label>
                    <?php endforeach; ?>
                </div>
                <label class="sav-field sav-field-full" data-sav-contact-address-country-default<?php echo 'address' === $field['type'] && ! empty( $address_parts['country'] ) ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Default country', 'hmdia-login-registration' ); ?></span><select name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][address_default_country]" data-sav-contact-address-country data-sav-country-searchable data-sav-search-placeholder="<?php esc_attr_e( 'Search country or calling code', 'hmdia-login-registration' ); ?>" data-sav-search-empty="<?php esc_attr_e( 'No countries found.', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Default country', 'hmdia-login-registration' ); ?>"><option value=""><?php esc_html_e( 'Select a country', 'hmdia-login-registration' ); ?></option><?php foreach ( HMDIA_Registration_Registration_Fields::countries() as $iso => $country ) : ?><option value="<?php echo esc_attr( $iso ); ?>" data-country-flag="<?php echo esc_attr( HMDIA_Registration_Registration_Fields::flag( $iso ) ); ?>" data-country-dial="<?php echo esc_attr( $country['dial'] ); ?>" data-country-name="<?php echo esc_attr( $country['name'] ); ?>" <?php selected( $address_country, $iso ); ?>><?php echo esc_html( HMDIA_Registration_Registration_Fields::flag( $iso ) . ' ' . $country['name'] . ' (' . $country['dial'] . ')' ); ?></option><?php endforeach; ?></select></label>
                <div class="sav-grid two compact sav-control-grid" data-sav-contact-number-settings<?php echo 'number' === $field['type'] ? '' : ' hidden'; ?>>
                    <?php foreach ( array( 'min' => __( 'Minimum', 'hmdia-login-registration' ), 'max' => __( 'Maximum', 'hmdia-login-registration' ) ) as $rule => $label ) : ?>
                        <?php $value = $field[ $rule ] ?? ''; ?>
                        <label class="sav-field"><span><?php echo esc_html( $label ); ?></span><input type="number" step="any" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][<?php echo esc_attr( $rule ); ?>]" value="<?php echo esc_attr( $value ); ?>" data-sav-contact-number-rule="<?php echo esc_attr( $rule ); ?>"<?php disabled( 'number' !== $field['type'] ); ?>></label>
                    <?php endforeach; ?>
                </div>
                <?php HMDIA_Field_Rules::editor( $field, 'hmdia_contact[fields][' . $index . ']' ); ?>
                <label class="sav-field sav-field-full" data-sav-contact-default-value <?php echo 'hidden' === $field['type'] ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Default value', 'hmdia-login-registration' ); ?></span><input type="text" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][default_value]" value="<?php echo esc_attr( isset( $field['default_value'] ) ? $field['default_value'] : '' ); ?>" maxlength="500" data-sav-contact-field-default-value></label>
                <label class="sav-field sav-field-full sav-contact-options" data-sav-contact-options <?php echo in_array( $field['type'], array( 'select', 'multiselect', 'radio', 'checkbox' ), true ) ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Options', 'hmdia-login-registration' ); ?></span><textarea name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][options]" rows="4" placeholder="<?php esc_attr_e( 'One option per line', 'hmdia-login-registration' ); ?>"><?php echo esc_textarea( $options ); ?></textarea></label>
                <label class="sav-field sav-field-full" data-sav-contact-options-layout <?php echo in_array( $field['type'], array( 'checkbox', 'radio' ), true ) ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Options layout', 'hmdia-login-registration' ); ?></span><select name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][options_layout]" data-sav-contact-field-options-layout><option value="vertical" <?php selected( $options_layout, 'vertical' ); ?>><?php esc_html_e( 'Vertical', 'hmdia-login-registration' ); ?></option><option value="horizontal" <?php selected( $options_layout, 'horizontal' ); ?>><?php esc_html_e( 'Horizontal', 'hmdia-login-registration' ); ?></option></select></label>
                <?php if ( isset( $types['table'] ) ) { HMDIA_Registration_Contact_Table::render_editor( $field, $index ); } ?>
            <?php endif; ?>
                <?php if ( ! in_array( $field['type'], array( 'separator', 'spacer' ), true ) ) { HMDIA_Registration_Settings::render_field_description_control( 'hmdia_contact[fields][' . $index . '][description]', $field['description'] ?? '' ); } ?>
            </div>
            <?php if ( $is_group ) : ?>
                <div class="sav-contact-group-list" data-sav-contact-group-list>
                    <?php self::render_admin_builder_items( $groups[ $field['key'] ] ?? array(), $groups ); ?>
                </div>
            <?php endif; ?>
        </article>
        <?php
    }

    private static function render_admin_presentation_settings( $field, $index ) {
        $name = 'hmdia_contact[fields][' . $index . ']';
        if ( 'group' === $field['type'] ) {
            ?>
            <label class="sav-field"><span><?php esc_html_e( 'Group name', 'hmdia-login-registration' ); ?></span>
                <input type="text" name="<?php echo esc_attr( $name . '[label]' ); ?>" value="<?php echo esc_attr( $field['label'] ); ?>" maxlength="80" data-sav-contact-field-label data-sav-contact-group-label data-default-label="<?php esc_attr_e( 'Group', 'hmdia-login-registration' ); ?>">
            </label>
            <?php
        } elseif ( 'separator' === $field['type'] ) {
            $color = $field['separator_color'] ?? '';
            $default_color = self::defaults()['field_border'];
            ?>
            <div class="sav-grid two compact sav-control-grid">
                <label class="sav-field"><span><?php esc_html_e( 'Thickness (px)', 'hmdia-login-registration' ); ?></span>
                    <input type="number" name="<?php echo esc_attr( $name . '[separator_thickness]' ); ?>" min="1" max="40" step="1" value="<?php echo esc_attr( (string) ( $field['separator_thickness'] ?? 1 ) ); ?>" data-sav-contact-separator-thickness>
                </label>
                <?php self::render_separator_color_control( $name . '[separator_color]', $color, $default_color ); ?>
            </div>
            <?php
        } elseif ( 'spacer' === $field['type'] ) {
            ?>
            <label class="sav-field"><span><?php esc_html_e( 'Height (px)', 'hmdia-login-registration' ); ?></span>
                <input type="number" name="<?php echo esc_attr( $name . '[spacer_height]' ); ?>" min="0" max="600" step="1" value="<?php echo esc_attr( (string) ( $field['spacer_height'] ?? 40 ) ); ?>" data-sav-contact-spacer-height>
            </label>
            <?php
        } elseif ( 'heading' === $field['type'] ) {
            ?>
            <div class="sav-grid two compact sav-control-grid">
                <label class="sav-field"><span><?php esc_html_e( 'Heading text', 'hmdia-login-registration' ); ?></span>
                    <input type="text" name="<?php echo esc_attr( $name . '[label]' ); ?>" value="<?php echo esc_attr( $field['label'] ); ?>" maxlength="80" data-sav-contact-field-label>
                </label>
                <label class="sav-field"><span><?php esc_html_e( 'Heading level', 'hmdia-login-registration' ); ?></span>
                    <select name="<?php echo esc_attr( $name . '[heading_level]' ); ?>" data-sav-contact-heading-level>
                        <?php foreach ( array( 'h2', 'h3', 'h4', 'h5', 'h6' ) as $level ) : ?>
                            <option value="<?php echo esc_attr( $level ); ?>"<?php selected( $field['heading_level'] ?? 'h2', $level ); ?>><?php echo esc_html( strtoupper( $level ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <?php
        } elseif ( 'html' === $field['type'] ) {
            self::render_admin_content_editor( $name . '[html_content]', $field['html_content'] ?? '' );
        }
    }

    public static function render_separator_color_control( $name, $color, $default_color, $post_submission = false, $registration = false ) {
        ?>
        <label class="sav-field sav-field-color">
            <span><?php esc_html_e( 'Border color', 'hmdia-login-registration' ); ?></span>
            <span class="sav-hex-color-control" data-sav-hex-color <?php if ( $registration ) : ?>data-sav-registration-separator-color<?php elseif ( $post_submission ) : ?>data-hfc-separator-color<?php else : ?>data-sav-contact-separator-color-control<?php endif; ?> data-sav-color-optional="1" data-sav-color-fallback-value="<?php echo esc_attr( $default_color ); ?>">
                <button class="sav-hex-color-swatch" type="button" style="--sav-swatch-color:<?php echo esc_attr( $color ?: $default_color ); ?>" aria-label="<?php esc_attr_e( 'Border color. Open color picker.', 'hmdia-login-registration' ); ?>" data-sav-color-swatch></button>
                <input class="sav-hex-color-value" type="text" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( strtoupper( $color ) ); ?>" maxlength="9" spellcheck="false" autocomplete="off" inputmode="text" placeholder="<?php esc_attr_e( 'Form border color', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Border color HEX value', 'hmdia-login-registration' ); ?>" data-sav-color-value data-sav-contact-separator-color<?php echo $post_submission ? ' data-hfc-layout-setting="color"' : ''; ?>>
            </span>
        </label>
        <?php
    }

    public static function render_admin_content_editor( $name, $value ) {
        $blocks = array(
            'p'  => __( 'Paragraph', 'hmdia-login-registration' ),
            'h1' => __( 'Heading 1', 'hmdia-login-registration' ),
            'h2' => __( 'Heading 2', 'hmdia-login-registration' ),
            'h3' => __( 'Heading 3', 'hmdia-login-registration' ),
            'h4' => __( 'Heading 4', 'hmdia-login-registration' ),
            'h5' => __( 'Heading 5', 'hmdia-login-registration' ),
        );
        $styles = array(
            'bold'      => array( 'B', __( 'Bold', 'hmdia-login-registration' ) ),
            'italic'    => array( 'I', __( 'Italic', 'hmdia-login-registration' ) ),
            'underline' => array( 'U', __( 'Underline', 'hmdia-login-registration' ) ),
        );
        ?>
        <div class="sav-contact-content-editor" data-sav-contact-content-editor>
            <div class="sav-contact-content-visual" data-sav-contact-content-visual hidden>
                <div class="sav-contact-content-toolbar" role="group" aria-label="<?php esc_attr_e( 'Content formatting', 'hmdia-login-registration' ); ?>">
                    <?php foreach ( $blocks as $tag => $label ) : ?>
                        <button type="button" class="button" data-sav-contact-content-block="<?php echo esc_attr( $tag ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>"><?php echo esc_html( strtoupper( $tag ) ); ?></button>
                    <?php endforeach; ?>
                    <?php foreach ( $styles as $command => $format ) : ?>
                        <button type="button" class="button" data-sav-contact-content-command="<?php echo esc_attr( $command ); ?>" aria-label="<?php echo esc_attr( $format[1] ); ?>" title="<?php echo esc_attr( $format[1] ); ?>"><?php echo esc_html( $format[0] ); ?></button>
                    <?php endforeach; ?>
                    <span data-sav-hex-color data-sav-color-apply-label="<?php esc_attr_e( 'Apply color', 'hmdia-login-registration' ); ?>">
                        <button type="button" class="button sav-contact-content-color" aria-label="<?php esc_attr_e( 'Text color', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Text color', 'hmdia-login-registration' ); ?>" data-sav-color-swatch>
                            <span class="dashicons dashicons-editor-textcolor" aria-hidden="true"></span>
                        </button>
                        <input type="hidden" value="#111827" data-sav-color-value data-sav-contact-content-color>
                    </span>
                    <button type="button" class="button" data-sav-contact-content-command="insertUnorderedList" aria-label="<?php esc_attr_e( 'Bulleted list', 'hmdia-login-registration' ); ?>">• <?php esc_html_e( 'List', 'hmdia-login-registration' ); ?></button>
                    <button type="button" class="button" data-sav-contact-content-command="insertOrderedList" aria-label="<?php esc_attr_e( 'Numbered list', 'hmdia-login-registration' ); ?>">1. <?php esc_html_e( 'List', 'hmdia-login-registration' ); ?></button>
                    <button type="button" class="button" data-sav-contact-content-link-toggle aria-expanded="false"><?php esc_html_e( 'Link', 'hmdia-login-registration' ); ?></button>
                </div>
                <div class="sav-contact-content-link" data-sav-contact-content-link hidden>
                    <label class="sav-field"><span><?php esc_html_e( 'Link URL', 'hmdia-login-registration' ); ?></span>
                        <input type="text" inputmode="url" placeholder="https://" maxlength="2048" data-sav-contact-content-url>
                    </label>
                    <button type="button" class="button" data-sav-contact-content-link-apply><?php esc_html_e( 'Apply link', 'hmdia-login-registration' ); ?></button>
                    <span role="status" data-sav-contact-content-link-error hidden><?php esc_html_e( 'Enter a valid link URL.', 'hmdia-login-registration' ); ?></span>
                </div>
                <div class="sav-contact-content-surface" contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?php esc_attr_e( 'Content', 'hmdia-login-registration' ); ?>" data-sav-contact-content-surface></div>
            </div>
            <label class="sav-field" data-sav-contact-content-source><span><?php esc_html_e( 'HTML code', 'hmdia-login-registration' ); ?></span>
                <textarea class="code" rows="8" maxlength="20000" name="<?php echo esc_attr( $name ); ?>" data-sav-contact-html-content><?php echo esc_textarea( $value ); ?></textarea>
            </label>
            <button type="button" class="button" data-sav-contact-content-toggle data-source-label="<?php esc_attr_e( 'HTML source', 'hmdia-login-registration' ); ?>" data-visual-label="<?php esc_attr_e( 'Visual editor', 'hmdia-login-registration' ); ?>" hidden><?php esc_html_e( 'HTML source', 'hmdia-login-registration' ); ?></button>
        </div>
        <?php
    }

    private static function render_admin_layout_row( $layout_id, $columns = array(), $groups = array() ) {
        $layout_id = '__LAYOUT_ID__' === (string) $layout_id ? '__LAYOUT_ID__' : sanitize_key( (string) $layout_id );
        if ( '' === $layout_id ) {
            return;
        }
        ?>
        <div class="ui-registration-layout-row sav-contact-layout-row" data-sav-contact-layout-row data-layout-id="<?php echo esc_attr( $layout_id ); ?>">
            <div class="ui-registration-layout-row-top">
                <span class="ui-registration-drag-handle" draggable="true" data-sav-contact-layout-drag-handle role="button" tabindex="0" title="<?php esc_attr_e( 'Drag to reorder', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Drag to reorder 2-column layout', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></span>
                <span class="ui-registration-layout-badge"><?php esc_html_e( 'Layout', 'hmdia-login-registration' ); ?></span>
                <strong><?php esc_html_e( '2 Columns', 'hmdia-login-registration' ); ?></strong>
                <button type="button" class="button-link ui-registration-layout-remove ui-danger-action" data-sav-contact-layout-remove title="<?php esc_attr_e( 'Remove layout', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Remove 2-column layout', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
            </div>
            <div class="ui-registration-layout-slots">
                <?php foreach ( array( 1, 2 ) as $column ) : ?>
                    <div class="ui-registration-layout-slot<?php echo isset( $columns[ $column ] ) ? '' : ' is-empty'; ?>" data-sav-contact-layout-slot="<?php echo esc_attr( (string) $column ); ?>">
                        <div class="ui-registration-layout-placeholder" data-sav-contact-layout-placeholder><span class="dashicons dashicons-move" aria-hidden="true"></span><span><?php esc_html_e( 'Drop field here', 'hmdia-login-registration' ); ?></span></div>
                        <?php if ( isset( $columns[ $column ] ) ) { self::render_admin_field_row( $columns[ $column ]['field'], $columns[ $column ]['index'], $groups ); } ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    private static function render_admin_builder_items( $fields, $groups = null ) {
        if ( null === $groups ) {
            $groups = self::fields_by_group( $fields );
            $fields = $groups[''];
        }
        foreach ( self::builder_items( $fields ) as $item ) {
            if ( isset( $item['field'] ) ) {
                self::render_admin_field_row( $item['field'], $item['index'], $groups );
                continue;
            }
            self::render_admin_layout_row( $item['layout'], $item['columns'], $groups );
        }
    }

    public static function render_multiple_forms_badge() {
        ?><span class="sav-pro-badge" data-sav-pro-feature="<?php esc_attr_e( 'Multiple Contact Forms', 'hmdia-login-registration' ); ?>" role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Multiple Contact Forms requires Pro', 'hmdia-login-registration' ); ?>">PRO</span><?php
    }

    public static function render_designer_panel( $expanded_preview_document ) {
        $form_id = self::selected_designer_form();
        $settings = self::settings( $form_id );
        $choices = self::form_choices();
        $shortcode = self::shortcode_text( $form_id );
        $multiple_available = self::multiple_available();
        $email_url = add_query_arg(
            array( 'hmdia_email_source' => 'contact_form', 'hmdia_contact_email_form' => $form_id ),
            admin_url( 'admin.php?page=hmdia-registration-settings' )
        ) . '#emails';
        ?>
        <section class="sav-form-designer-panel sav-contact-designer-panel" data-form-designer-panel="contact" hidden>
            <?php if ( $multiple_available ) : ?>
                <?php HMDIA_Login_Pro_Contact_Forms::render_toolbar( $form_id, $choices, $shortcode ); ?>
            <?php else : ?>
                <div class="sav-card hmdia-contact-forms-toolbar">
                    <?php self::render_multiple_forms_badge(); ?>
                    <label class="hmdia-contact-forms-picker">
                        <span><?php esc_html_e( 'Form', 'hmdia-login-registration' ); ?></span>
                        <select aria-label="<?php esc_attr_e( 'Contact form', 'hmdia-login-registration' ); ?>" disabled>
                            <option><?php echo esc_html( $choices[0] ); ?></option>
                        </select>
                    </label>
                    <button type="button" class="button" disabled><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add New Form', 'hmdia-login-registration' ); ?></button>
                    <button type="button" class="button" disabled><?php esc_html_e( 'Duplicate', 'hmdia-login-registration' ); ?></button>
                </div>
            <?php endif; ?>
            <div class="sav-contact-designer-grid<?php echo empty( $settings['enabled'] ) ? ' is-contact-disabled' : ''; ?>" data-sav-contact-designer data-sav-preview-workspace>
                <aside class="sav-settings-sidebar sav-contact-settings-sidebar">
                    <nav class="sav-form-settings-nav" role="tablist" aria-label="<?php esc_attr_e( 'Contact form settings', 'hmdia-login-registration' ); ?>">
                        <div class="sav-form-settings-group" role="presentation">
                            <button type="button" class="active" data-sav-contact-settings-tab="general" aria-selected="true"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><span><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></span></button>
                            <button type="button" data-sav-contact-settings-tab="fields" aria-selected="false" <?php echo empty( $settings['enabled'] ) ? 'hidden' : ''; ?>><span class="dashicons dashicons-list-view" aria-hidden="true"></span><span><?php esc_html_e( 'Form fields', 'hmdia-login-registration' ); ?></span></button>
                            <a href="<?php echo esc_url( $email_url ); ?>" data-sav-contact-email-link data-sav-contact-enabled-only data-sav-settings-leave="<?php esc_attr_e( 'Discard unsaved changes and open email settings?', 'hmdia-login-registration' ); ?>" <?php echo empty( $settings['enabled'] ) ? 'hidden' : ''; ?>><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Manage emails', 'hmdia-login-registration' ); ?></span></a>
                            <button type="button" data-sav-contact-settings-tab="webhooks" aria-selected="false" <?php echo empty( $settings['enabled'] ) ? 'hidden' : ''; ?>><span class="dashicons dashicons-rest-api" aria-hidden="true"></span><span><?php esc_html_e( 'Webhooks', 'hmdia-login-registration' ); ?></span></button>
                        </div>
                    </nav>
                </aside>

                <div class="sav-contact-settings-content">
                    <header class="sav-form-settings-pane-header">
                        <strong data-sav-contact-settings-title><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></strong>
                        <?php HMDIA_Registration_Settings::render_compact_preview_button(); ?>
                    </header>
                    <section class="sav-contact-settings-panel active" data-sav-contact-settings-panel="general">
                        <div class="sav-contact-enable-row"><?php self::admin_toggle( 'enabled', __( 'Enable Contact Form', 'hmdia-login-registration' ), $settings['enabled'] ); ?></div>
                        <?php if ( $form_id ) { self::admin_field( 'form_name', __( 'Form name', 'hmdia-login-registration' ), 'text', $choices[ $form_id ], array( 'maxlength' => 240 ) ); } ?>
                        <div class="sav-contact-general-options" data-sav-contact-enabled-only <?php echo empty( $settings['enabled'] ) ? 'hidden' : ''; ?>>
                        <div class="sav-grid two compact sav-control-grid">
                            <?php self::admin_field( 'title', __( 'Heading', 'hmdia-login-registration' ), 'text', $settings['title'], array( 'data-sav-contact-preview-input' => 'title' ) ); ?>
                            <?php self::admin_field( 'subtitle', __( 'Subheading', 'hmdia-login-registration' ), 'text', $settings['subtitle'], array( 'data-sav-contact-preview-input' => 'subtitle' ) ); ?>
                            <?php self::admin_field( 'button', __( 'Button text', 'hmdia-login-registration' ), 'text', $settings['button'], array( 'data-sav-contact-preview-input' => 'button' ) ); ?>
                            <?php self::admin_field( 'success_message', __( 'Success message', 'hmdia-login-registration' ), 'text', $settings['success_message'] ); ?>
                            <label class="sav-field"><span><?php esc_html_e( 'Submission retention', 'hmdia-login-registration' ); ?></span><select name="hmdia_contact[retention_days]"><option value="30" <?php selected( $settings['retention_days'], 30 ); ?>><?php esc_html_e( '30 days', 'hmdia-login-registration' ); ?></option><option value="90" <?php selected( $settings['retention_days'], 90 ); ?>><?php esc_html_e( '90 days', 'hmdia-login-registration' ); ?></option><option value="180" <?php selected( $settings['retention_days'], 180 ); ?>><?php esc_html_e( '180 days', 'hmdia-login-registration' ); ?></option><option value="365" <?php selected( $settings['retention_days'], 365 ); ?>><?php esc_html_e( '1 year', 'hmdia-login-registration' ); ?></option><option value="0" <?php selected( $settings['retention_days'], 0 ); ?>><?php esc_html_e( 'Keep until deleted', 'hmdia-login-registration' ); ?></option></select></label>
                        </div>
                        <?php self::admin_toggle( 'store_submissions', __( 'Save valid submissions in Form Submissions', 'hmdia-login-registration' ), $settings['store_submissions'], __( 'When on, valid entries are stored in Form Submissions. When off, valid entries are accepted only if the admin notification email is enabled and WordPress sends it successfully.', 'hmdia-login-registration' ) ); ?>
                        <?php self::render_admin_spam_settings( $settings ); ?>
                        </div>
                    </section>

                    <section class="sav-contact-settings-panel" data-sav-contact-settings-panel="fields" hidden>
                        <div class="sav-contact-builder" data-sav-contact-builder>
                            <input type="hidden" name="hmdia_contact[fields_present]" value="1">
                            <div class="sav-contact-builder-list" data-sav-contact-builder-list data-field-limit="<?php echo esc_attr( self::FIELD_LIMIT ); ?>" data-group-limit="<?php echo esc_attr( self::GROUP_LIMIT ); ?>">
                                <?php self::render_admin_builder_items( $settings['fields'] ); ?>
                            </div>
                            <?php HMDIA_Registration_Settings::render_builder_add_menu( 'contact', $form_id ); ?>
                            <template data-sav-contact-field-template><?php self::render_admin_field_row( array( 'key' => '__KEY__', 'type' => 'text', 'label' => '', 'placeholder' => '', 'required' => 0, 'options' => array(), 'layout' => '', 'column' => 0 ), '__INDEX__' ); ?></template>
                            <?php $contact_types = self::field_types(); ?>
                            <?php foreach ( array( 'separator', 'spacer', 'html', 'group' ) as $presentation_type ) : ?>
                                <template data-sav-contact-presentation-template="<?php echo esc_attr( $presentation_type ); ?>"><?php self::render_admin_field_row( array( 'key' => '__KEY__', 'type' => $presentation_type, 'label' => $contact_types[ $presentation_type ] ), '__INDEX__' ); ?></template>
                            <?php endforeach; ?>
                            <template data-sav-contact-layout-template><?php self::render_admin_layout_row( '__LAYOUT_ID__', array() ); ?></template>
                        </div>
                        <?php if ( $form_id ) { do_action( 'hmdia_registration_additional_contact_flow_editor', $form_id, $settings['fields'] ); } else { do_action( 'hmdia_registration_form_flow_editor', 'contact', $settings['fields'] ); } ?>
                    </section>

                    <section class="sav-contact-settings-panel" data-sav-contact-settings-panel="webhooks" hidden>
                        <?php HMDIA_Registration_Settings::render_form_webhooks( 'contact', $form_id ); ?>
                    </section>

                    <section class="sav-contact-settings-panel" data-sav-contact-legacy-design hidden aria-hidden="true">
                        <div class="sav-contact-appearance-groups" data-sav-contact-legacy-appearance hidden aria-hidden="true">
                            <section class="sav-contact-appearance-group">
                                <h3><?php esc_html_e( 'Main section', 'hmdia-login-registration' ); ?></h3>
                                <div class="sav-grid two compact sav-control-grid">
                                    <?php self::admin_dimension_field( $settings ); ?>
                                    <?php self::admin_field( 'background', __( 'Background color', 'hmdia-login-registration' ), 'color', $settings['background'] ); ?>
                                    <?php self::admin_field( 'text', __( 'Text color', 'hmdia-login-registration' ), 'color', $settings['text'] ); ?>
                                    <?php self::admin_field( 'muted', __( 'Muted text color', 'hmdia-login-registration' ), 'color', $settings['muted'] ); ?>
                                    <?php self::admin_field( 'border_width', __( 'Border size', 'hmdia-login-registration' ), 'number', $settings['border_width'], array( 'min' => 0, 'max' => 10, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'radius', __( 'Border radius', 'hmdia-login-registration' ), 'number', $settings['radius'], array( 'min' => 0, 'max' => 50, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'border', __( 'Border color', 'hmdia-login-registration' ), 'color', $settings['border'] ); ?>
                                </div>
                                <?php self::admin_box_values_field( 'padding', __( 'Padding', 'hmdia-login-registration' ), $settings ); ?>
                            </section>

                            <section class="sav-contact-appearance-group">
                                <h3><?php esc_html_e( 'Labels', 'hmdia-login-registration' ); ?></h3>
                                <div class="sav-grid two compact sav-control-grid">
                                    <?php self::admin_field( 'label_font_size', __( 'Font size', 'hmdia-login-registration' ), 'number', $settings['label_font_size'], array( 'min' => 8, 'max' => 32, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'label_font_weight', __( 'Font weight', 'hmdia-login-registration' ), 'number', $settings['label_font_weight'], array( 'min' => 100, 'max' => 900, 'step' => 50 ) ); ?>
                                    <?php self::admin_field( 'label_color', __( 'Color', 'hmdia-login-registration' ), 'color', $settings['label_color'] ); ?>
                                    <?php self::admin_field( 'required_mark_color', __( 'Required mark color', 'hmdia-login-registration' ), 'color', $settings['required_mark_color'] ); ?>
                                </div>
                                <?php self::admin_box_values_field( 'label_margin', __( 'Margin', 'hmdia-login-registration' ), $settings ); ?>
                            </section>

                            <section class="sav-contact-appearance-group">
                                <h3><?php esc_html_e( 'Input fields', 'hmdia-login-registration' ); ?></h3>
                                <div class="sav-grid two compact sav-control-grid">
                                    <?php self::admin_field( 'field_font_size', __( 'Font size', 'hmdia-login-registration' ), 'number', $settings['field_font_size'], array( 'min' => 8, 'max' => 32, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'field_font_weight', __( 'Font weight', 'hmdia-login-registration' ), 'number', $settings['field_font_weight'], array( 'min' => 100, 'max' => 900, 'step' => 50 ) ); ?>
                                    <?php self::admin_field( 'field_text', __( 'Color', 'hmdia-login-registration' ), 'color', $settings['field_text'] ); ?>
                                    <?php self::admin_field( 'field_background', __( 'Background color', 'hmdia-login-registration' ), 'color', $settings['field_background'] ); ?>
                                </div>
                                <?php self::admin_box_values_field( 'field_padding', __( 'Padding', 'hmdia-login-registration' ), $settings ); ?>
                                <div class="sav-grid two compact sav-control-grid sav-contact-border-controls">
                                    <?php self::admin_field( 'field_border_width', __( 'Border size', 'hmdia-login-registration' ), 'number', $settings['field_border_width'], array( 'min' => 0, 'max' => 10, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'field_radius', __( 'Border radius', 'hmdia-login-registration' ), 'number', $settings['field_radius'], array( 'min' => 0, 'max' => 50, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'field_border', __( 'Border color', 'hmdia-login-registration' ), 'color', $settings['field_border'] ); ?>
                                    <?php self::admin_select( 'field_border_style', __( 'Border style', 'hmdia-login-registration' ), array( 'solid' => __( 'Solid', 'hmdia-login-registration' ), 'dashed' => __( 'Dashed', 'hmdia-login-registration' ), 'dotted' => __( 'Dotted', 'hmdia-login-registration' ), 'double' => __( 'Double', 'hmdia-login-registration' ), 'none' => __( 'None', 'hmdia-login-registration' ) ), $settings['field_border_style'] ); ?>
                                </div>
                            </section>

                            <section class="sav-contact-appearance-group">
                                <h3><?php esc_html_e( 'Button', 'hmdia-login-registration' ); ?></h3>
                                <div class="sav-grid two compact sav-control-grid">
                                    <?php self::admin_field( 'button_font_size', __( 'Font size', 'hmdia-login-registration' ), 'number', $settings['button_font_size'], array( 'min' => 8, 'max' => 32, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'button_font_weight', __( 'Font weight', 'hmdia-login-registration' ), 'number', $settings['button_font_weight'], array( 'min' => 100, 'max' => 900, 'step' => 50 ) ); ?>
                                    <?php self::admin_field( 'button_text', __( 'Color', 'hmdia-login-registration' ), 'color', $settings['button_text'] ); ?>
                                    <?php self::admin_field( 'button_background', __( 'Background color', 'hmdia-login-registration' ), 'color', $settings['button_background'] ); ?>
                                </div>
                                <?php self::admin_box_values_field( 'button_padding', __( 'Padding', 'hmdia-login-registration' ), $settings ); ?>
                                <div class="sav-grid two compact sav-control-grid sav-contact-border-controls">
                                    <?php self::admin_field( 'button_border_width', __( 'Border size', 'hmdia-login-registration' ), 'number', $settings['button_border_width'], array( 'min' => 0, 'max' => 10, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'button_radius', __( 'Border radius', 'hmdia-login-registration' ), 'number', $settings['button_radius'], array( 'min' => 0, 'max' => 50, 'step' => 1 ) ); ?>
                                    <?php self::admin_field( 'button_border', __( 'Border color', 'hmdia-login-registration' ), 'color', $settings['button_border'] ); ?>
                                </div>
                            </section>
                        </div>
                    </section>
                </div>

                <dialog class="sav-card sav-contact-live-preview hmdia-preview-drawer" data-sav-contact-preview-pane aria-label="<?php esc_attr_e( 'Preview', 'hmdia-login-registration' ); ?>">
                    <?php HMDIA_Registration_Form_Builder_Admin::render_preview_toolbar(
                        static function () use ( $form_id, $choices, $shortcode ) {
                            ?>
                            <div class="sav-preview-device-toggle" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'hmdia-login-registration' ); ?>">
                                <button type="button" class="active" data-sav-contact-preview-device="desktop" aria-pressed="true" aria-label="<?php esc_attr_e( 'Desktop preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Desktop', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-desktop" aria-hidden="true"></span></button>
                                <button type="button" data-sav-contact-preview-device="mobile" aria-pressed="false" aria-label="<?php esc_attr_e( 'Mobile preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Mobile', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span></button>
                            </div>
                            <button type="button" class="sav-preview-expand" data-sav-preview-expand data-sav-preview-title="<?php echo esc_attr( $form_id ? $choices[ $form_id ] : __( 'Contact form', 'hmdia-login-registration' ) ); ?>" aria-label="<?php esc_attr_e( 'Open full form preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Open full preview', 'hmdia-login-registration' ); ?>"><span class="sav-preview-expand-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5"></path></svg></span></button>
                            <?php
                            HMDIA_Registration_Settings::render_form_preview_shortcode( $shortcode );
                        },
                        array( 'HMDIA_Registration_Settings', 'render_preview_drawer_close' )
                    ); ?>
                    <template data-sav-contact-preview-document><iframe sandbox srcdoc="<?php echo esc_attr( $expanded_preview_document ); ?>" title="<?php esc_attr_e( 'Contact form preview', 'hmdia-login-registration' ); ?>"></iframe></template>
                    <div class="sav-contact-preview-stage" data-sav-contact-preview>
                        <div class="sav-contact-preview-scale-content" data-sav-contact-preview-scale-content>
                            <?php echo wp_kses( self::admin_preview( $form_id ), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                        </div>
                    </div>
                </dialog>
            </div>
        </section>
        <?php
    }
}
