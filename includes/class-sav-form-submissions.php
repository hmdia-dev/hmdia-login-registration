<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Stored, non-authentication form messages submitted through HMDIA Core. */
final class HMDIA_Registration_Form_Submissions {
    /** Request-local proof for rolling back only a just-created Contact row. */
    private static $created_contact_submissions = array();
    private static $view_filters = null;
    private $page_hook = false;
    private static $form_filter_choices = null;
    private static $contact_fields_for_columns = array();
    private static $historical_field_labels = array();
    private static $schema_checked = array();
    const DB_VERSION = 2;
    const DB_OPTION  = 'hmdia_registration_form_submissions_db_version';
    const COLUMNS_USER_OPTION = 'hmdia_registration_submission_columns';
    const COLUMN_DEFAULTS = array( 'subject' => true, 'message' => false, 'form' => true, 'sender' => true, 'status' => true, 'date' => true );
    private const TABLE_SNAPSHOTS_KEY = '.hmdia_contact_tables';

    public function __construct() {
        add_action( 'wp_ajax_hmdia_registration_filter_form_submissions', array( $this, 'ajax_filter' ) );
        add_action( 'wp_ajax_hmdia_registration_save_submission_columns', array( $this, 'ajax_save_columns' ) );
        add_action( 'admin_menu', array( $this, 'menu' ), 20 );
        add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'admin_post_hmdia_registration_form_submission_action', array( $this, 'submission_action' ) );
        add_action( 'admin_post_hmdia_registration_export_form_submissions', array( $this, 'export_csv' ) );
    }

    private static function contact_available() {
        return class_exists( 'HMDIA_Registration_Contact_Form' ) && HMDIA_Registration_Contact_Form::available();
    }

    public static function table_name() {
        return HMDIA_Registration_Compatibility::form_submissions_table();
    }

    public static function table_ready() {
        return absint( get_option( self::DB_OPTION, 0 ) ) >= 1;
    }

    public static function ensure_table() {
        if ( absint( get_option( self::DB_OPTION, 0 ) ) >= self::DB_VERSION ) {
            return true;
        }
        global $wpdb;
        $table = self::table_name();
        if ( isset( self::$schema_checked[ $table ] ) ) {
            return self::$schema_checked[ $table ];
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            form_key varchar(64) NOT NULL DEFAULT 'contact',
            form_label varchar(120) NOT NULL DEFAULT '',
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            sender_name varchar(190) NOT NULL DEFAULT '',
            sender_email varchar(190) NOT NULL DEFAULT '',
            subject varchar(255) NOT NULL DEFAULT '',
            payload longtext NOT NULL,
            field_labels longtext NULL,
            status varchar(20) NOT NULL DEFAULT 'new',
            admin_email_sent tinyint(1) unsigned NOT NULL DEFAULT 0,
            user_email_sent tinyint(1) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status_created (status, created_at),
            KEY sender_email (sender_email),
            KEY form_created (form_key, created_at)
        ) {$charset};";
        dbDelta( $sql );
        // Keep reading version-1 rows if this database cannot add the column.
        // Verify the nullable column before new writes use it or advance the marker.
        $columns = $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the additive inbox migration against its exact plugin-owned table.
        $supports_labels = in_array( 'field_labels', $columns, true );
        if ( $supports_labels ) {
            update_option( self::DB_OPTION, self::DB_VERSION, false );
        } elseif ( in_array( 'payload', $columns, true ) && ! self::table_ready() ) {
            update_option( self::DB_OPTION, 1, false );
        }
        self::$schema_checked[ $table ] = $supports_labels;
        return $supports_labels;
    }

    private static function contact_form_key( $form_id ) {
        return $form_id > 0 ? 'contact_' . $form_id : 'contact';
    }

    private static function contact_form_id( $form_key ) {
        if ( 'contact' === $form_key ) {
            return 0;
        }
        return preg_match( '/\Acontact_([1-9][0-9]*)\z/D', $form_key, $match ) ? (int) $match[1] : null;
    }

    private static function form_filter_choices() {
        if ( null !== self::$form_filter_choices ) {
            return self::$form_filter_choices;
        }
        $choices = array( 'contact' => __( 'Default contact form', 'hmdia-login-registration' ) );
        foreach ( HMDIA_Registration_Contact_Form::form_choices() as $id => $label ) {
            $choices[ self::contact_form_key( $id ) ] = $label;
        }
        if ( self::table_ready() ) {
            global $wpdb;
            $table = self::table_name();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Read historical names from the bounded plugin-owned table.
            $stored = $wpdb->get_results( "SELECT entry.form_key, entry.form_label FROM {$table} entry INNER JOIN (SELECT MAX(id) AS id FROM {$table} GROUP BY form_key) latest ON entry.id = latest.id ORDER BY entry.id" );
            foreach ( $stored as $row ) {
                if ( null !== self::contact_form_id( $row->form_key ) && ! isset( $choices[ $row->form_key ] ) ) {
                    $choices[ $row->form_key ] = $row->form_label ?: sprintf(
                        /* translators: %d: contact form ID. */
                        __( 'Contact form #%d', 'hmdia-login-registration' ),
                        self::contact_form_id( $row->form_key )
                    );
                }
            }
        }
        self::$form_filter_choices = $choices;
        return $choices;
    }

    private static function contact_fields_for_columns( $form_key ) {
        if ( ! isset( self::$contact_fields_for_columns[ $form_key ] ) ) {
            $form_id = self::contact_form_id( $form_key );
            $fields = array();
            if ( 0 === $form_id ) {
                $fields = HMDIA_Registration_Contact_Form::settings()['fields'];
            } elseif ( $form_id ) {
                $form = HMDIA_Registration_Contact_Form::stored_form( $form_id );
                if ( $form ) {
                    $fields = $form['settings']['fields'] ?? HMDIA_Registration_Contact_Form::settings()['fields'];
                }
            }
            self::$contact_fields_for_columns[ $form_key ] = is_array( $fields ) ? array_intersect( array( 'subject', 'message' ), array_column( $fields, 'key' ) ) : array();
        }
        return self::$contact_fields_for_columns[ $form_key ];
    }

    private static function column_labels( $form_key ) {
        $optional = array();
        $forms = 'all' === $form_key ? array_keys( self::form_filter_choices() ) : array( $form_key );
        foreach ( $forms as $form ) {
            $optional = array_merge( $optional, self::contact_fields_for_columns( $form ) );
            if ( in_array( 'subject', $optional, true ) && in_array( 'message', $optional, true ) ) {
                break;
            }
        }

        return array_intersect_key(
            array(
                'subject' => __( 'Subject', 'hmdia-login-registration' ),
                'message' => __( 'Message', 'hmdia-login-registration' ),
                'form'    => __( 'Form', 'hmdia-login-registration' ),
                'sender'  => __( 'Sender', 'hmdia-login-registration' ),
                'status'  => __( 'Status', 'hmdia-login-registration' ),
                'date'    => __( 'Date', 'hmdia-login-registration' ),
            ),
            array_fill_keys( $optional, true ) + array( 'form' => true, 'sender' => true, 'status' => true, 'date' => true )
        );
    }

    private static function column_preferences() {
        $saved = get_user_option( self::COLUMNS_USER_OPTION );
        $validated = is_array( $saved ) ? array_intersect_key( array_filter( $saved, 'is_bool' ), self::COLUMN_DEFAULTS ) : array();
        return array_replace( self::COLUMN_DEFAULTS, $validated );
    }

    public function ajax_save_columns() {
        if ( ! current_user_can( 'manage_options' ) || ! self::contact_available() ) {
            wp_send_json_error( array(), 403 );
        }
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
            wp_send_json_error( array(), 405 );
        }
        $nonce = HMDIA_Registration_Security::post_scalar( 'nonce', 128 );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'hmdia_save_submission_columns' ) ) {
            wp_send_json_error( array(), 403 );
        }

        $column = HMDIA_Registration_Security::post_scalar( 'column', 12 );
        $visible = HMDIA_Registration_Security::post_scalar( 'visible', 1 );
        $reset = 'reset' === $column && null === $visible;
        if ( ! $reset && ( ! isset( self::COLUMN_DEFAULTS[ $column ] ) || ! in_array( $visible, array( '0', '1' ), true ) ) ) {
            wp_send_json_error( array(), 400 );
        }

        $user_id = get_current_user_id();
        $preferences = HMDIA_Registration_Security::with_lock(
            'submission_columns:' . get_current_blog_id() . ':' . $user_id,
            static function () use ( $user_id, $reset, $column, $visible ) {
                // Capabilities may have loaded metadata before another request saved its change.
                wp_cache_delete( $user_id, 'user_meta' );
                $previous = self::column_preferences();
                $next = $reset ? self::COLUMN_DEFAULTS : array_replace( $previous, array( $column => '1' === $visible ) );
                if ( $previous !== $next && ! update_user_option( $user_id, self::COLUMNS_USER_OPTION, $next ) ) {
                    return false;
                }
                return $next;
            }
        );
        if ( ! is_array( $preferences ) ) {
            wp_send_json_error( array(), is_wp_error( $preferences ) ? 503 : 500 );
        }
        wp_send_json_success( $preferences );
    }

    /** Apply the inbox retention policy before reconciling related uploads. */
    public static function maybe_cleanup() {
        if ( ! self::table_ready() || HMDIA_Registration_Compatibility::get_transient( 'hmdia_registration_form_submissions_cleanup_lock' ) ) {
            return;
        }
        HMDIA_Registration_Compatibility::set_transient( 'hmdia_registration_form_submissions_cleanup_lock', 1, DAY_IN_SECONDS );
        global $wpdb;
        $table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned inbox table has no WordPress CRUD API; scan only its indexed form keys.
        $form_keys = $wpdb->get_col( "SELECT DISTINCT form_key FROM {$table}" );
        $keys_by_retention = array();
        foreach ( $form_keys as $form_key ) {
            $form_id = self::contact_form_id( $form_key );
            $days = class_exists( 'HMDIA_Registration_Contact_Form' ) && null !== $form_id
                ? HMDIA_Registration_Contact_Form::form_retention_days( $form_id )
                : null;
            // Preserve messages if their form no longer has a retention policy.
            if ( $days > 0 ) {
                $keys_by_retention[ $days ][] = $form_key;
            }
        }
        $pruned = false;
        foreach ( $keys_by_retention as $days => $keys ) {
            $cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
            foreach ( array_chunk( $keys, 100 ) as $batch ) {
                $placeholders = implode( ', ', array_fill( 0, count( $batch ), '%s' ) );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table, generated placeholders and bound filter values.
                $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE form_key IN ({$placeholders}) AND created_at < %s", array_merge( $batch, array( $cutoff ) ) ) );
                $pruned = $deleted > 0 || $pruned;
            }
        }
        if ( $pruned ) {
            do_action( 'hmdia_registration_contact_submissions_pruned' );
        }
    }

    public static function insert( $data ) {
        $supports_labels = self::ensure_table();
        if ( ! $supports_labels && ! self::table_ready() ) {
            return 0;
        }
        self::maybe_cleanup();
        global $wpdb;
        $data = is_array( $data ) ? $data : array();
        $form_key = sanitize_key( isset( $data['form_key'] ) ? $data['form_key'] : 'contact' );
        if ( 'contact' === $form_key && ! empty( $data['form_id'] ) ) {
            $form_key = self::contact_form_key( absint( $data['form_id'] ) );
        }
        $form_label = sanitize_text_field( isset( $data['form_label'] ) ? $data['form_label'] : '' );
        $payload = isset( $data['payload'] ) && is_array( $data['payload'] ) ? $data['payload'] : array();
        $payload = array_map( static function ( $value ) {
            // A validated 10,000-character answer can require four bytes per character.
            return is_scalar( $value ) ? HMDIA_Registration_Contact_Form::limit_text_bytes( sanitize_textarea_field( (string) $value ), 40000 ) : '';
        }, $payload );
        $row = array(
            'form_key'         => $form_key,
            'form_label'       => mb_substr( $form_label, 0, 120, 'UTF-8' ),
            'user_id'          => absint( isset( $data['user_id'] ) ? $data['user_id'] : 0 ),
            'sender_name'      => HMDIA_Registration_Contact_Form::limit_text_bytes( sanitize_text_field( isset( $data['sender_name'] ) ? $data['sender_name'] : '' ), 190 ),
            'sender_email'     => substr( sanitize_email( isset( $data['sender_email'] ) ? $data['sender_email'] : '' ), 0, 190 ),
            'subject'          => HMDIA_Registration_Contact_Form::limit_text_bytes( sanitize_text_field( isset( $data['subject'] ) ? $data['subject'] : '' ), 255 ),
            'payload'          => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
            'status'           => 'new',
            'admin_email_sent' => 0,
            'user_email_sent'  => 0,
            'created_at'       => current_time( 'mysql', true ),
        );
        $formats = array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s' );
        if ( $supports_labels ) {
            $labels = array();
            $field_labels = is_array( $data['field_labels'] ?? null ) ? $data['field_labels'] : array();
            foreach ( array_intersect_key( $field_labels, $payload ) as $key => $label ) {
                $label = is_string( $label ) ? sanitize_text_field( $label ) : '';
                if ( '' !== $label ) {
                    $labels[ $key ] = mb_substr( $label, 0, 120, 'UTF-8' );
                }
            }
            // Keep the scalar payload for search, export and existing consumers. Store row boundaries alongside the field labels.
            if ( null !== self::contact_form_id( $form_key ) ) {
                $tables = self::table_snapshots( $data['table_rows'] ?? null, $payload );
                if ( $tables ) {
                    $labels[ self::TABLE_SNAPSHOTS_KEY ] = $tables;
                }
            }
            if ( $labels ) {
                $row['field_labels'] = wp_json_encode( $labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
                $formats[] = '%s';
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
        $inserted = $wpdb->insert( self::table_name(), $row, $formats );
        if ( ! $inserted ) {
            return 0;
        }
        $inserted_id = absint( $wpdb->insert_id );
        if ( null !== self::contact_form_id( $form_key ) ) {
            self::$created_contact_submissions[ $inserted_id ] = $form_key;
        }

        // Keep this general-form inbox bounded even when retention is disabled.
        $count = absint( $wpdb->get_var( "SELECT COUNT(*) FROM " . self::table_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
        if ( $count > 10000 ) {
            $remove = $count - 10000;
            $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM " . self::table_name() . " ORDER BY id ASC LIMIT %d", $remove ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
            if ( $deleted > 0 ) {
                do_action( 'hmdia_registration_contact_submissions_pruned' );
            }
        }
        return $inserted_id;
    }

    /** Remove a failed, undelivered Contact save from this request only. */
    public static function discard_failed_contact_submission( $id ) {
        $id = absint( $id );
        if ( ! $id || empty( self::$created_contact_submissions[ $id ] ) || ! self::table_ready() ) {
            return false;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact request-owned row rollback; this is not a public deletion endpoint.
        $removed = 0 < (int) $wpdb->delete( self::table_name(), array( 'id' => $id, 'form_key' => self::$created_contact_submissions[ $id ], 'status' => 'new', 'admin_email_sent' => 0, 'user_email_sent' => 0 ), array( '%d', '%s', '%s', '%d', '%d' ) );
        if ( $removed ) {
            unset( self::$created_contact_submissions[ $id ] );
            do_action( 'hmdia_registration_contact_submission_deleted', $id );
        }
        return $removed;
    }

    public static function update_delivery( $id, $admin_sent, $user_sent ) {
        if ( ! self::table_ready() ) {
            return;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
        $wpdb->update(
            self::table_name(),
            array( 'admin_email_sent' => $admin_sent ? 1 : 0, 'user_email_sent' => $user_sent ? 1 : 0 ),
            array( 'id' => absint( $id ) ),
            array( '%d', '%d' ),
            array( '%d' )
        );
    }

    private static function has_rows() {
        if ( ! self::table_ready() ) {
            return false;
        }
        global $wpdb;
        return (bool) $wpdb->get_var( "SELECT id FROM " . self::table_name() . " LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
    }

    public function menu() {
        if ( ! current_user_can( 'manage_options' ) || ! self::contact_available() ) {
            return;
        }
        if ( ! HMDIA_Registration_Contact_Form::active() && ! self::has_rows() && count( HMDIA_Registration_Contact_Form::form_choices() ) < 2 ) {
            return;
        }
        $this->page_hook = add_submenu_page(
            'hmdia-registration-settings',
            __( 'Form Submissions', 'hmdia-login-registration' ),
            __( 'Form Submissions', 'hmdia-login-registration' ),
            'manage_options',
            'hmdia-registration-form-submissions',
            array( $this, 'page' )
        );
    }

    public function assets( $hook ) {
        if ( ! $this->page_hook || $this->page_hook !== $hook ) {
            return;
        }
        wp_enqueue_style( 'dashicons' );
        wp_enqueue_style( 'hmdia-registration-admin', HMDIA_REGISTRATION_URL . 'assets/css/admin.css', array(), HMDIA_REGISTRATION_VERSION );
        $style_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/form-submissions.css' ), 0, 12 );
        $script_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/form-submissions.js' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-form-submissions', HMDIA_REGISTRATION_URL . 'assets/css/form-submissions.css', array( 'hmdia-registration-admin' ), $style_version );
        wp_enqueue_script( 'hmdia-registration-form-submissions', HMDIA_REGISTRATION_URL . 'assets/js/form-submissions.js', array(), $script_version, true );
        wp_localize_script( 'hmdia-registration-form-submissions', 'HMDIA_Form_Submissions_Text', array(
            'loading' => __( 'Loading submission…', 'hmdia-login-registration' ),
            'error' => __( 'The submission could not be loaded. Try again or open the full page.', 'hmdia-login-registration' ),
            'open' => __( 'Open full page', 'hmdia-login-registration' ),
            'close' => __( 'Close submission details', 'hmdia-login-registration' ),
            'title' => __( 'Submission details', 'hmdia-login-registration' ),
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'sav_filter_form_submissions' ),
            'columns_nonce' => wp_create_nonce( 'hmdia_save_submission_columns' ),
            'column_preferences' => self::column_preferences(),
            'column_defaults' => self::COLUMN_DEFAULTS,
            'column_save_error' => __( 'The column preference could not be saved. Try again.', 'hmdia-login-registration' ),
            'today' => current_datetime()->format( 'Y-m-d' ),
            'week_start' => (int) get_option( 'start_of_week', 0 ),
            'months' => array_map( static function ( $month ) { return wp_date( 'F', gmmktime( 12, 0, 0, $month, 15, 2020 ), new DateTimeZone( 'UTC' ) ); }, range( 1, 12 ) ),
            'weekdays' => array( __( 'Sun', 'hmdia-login-registration' ), __( 'Mon', 'hmdia-login-registration' ), __( 'Tue', 'hmdia-login-registration' ), __( 'Wed', 'hmdia-login-registration' ), __( 'Thu', 'hmdia-login-registration' ), __( 'Fri', 'hmdia-login-registration' ), __( 'Sat', 'hmdia-login-registration' ) ),
            'presets' => self::periods(),
            'apply' => __( 'Apply', 'hmdia-login-registration' ),
            'cancel' => __( 'Cancel', 'hmdia-login-registration' ),
            'from' => __( 'Start date', 'hmdia-login-registration' ),
            'to' => __( 'End date', 'hmdia-login-registration' ),
            'date_range' => __( 'Date range', 'hmdia-login-registration' ),
            'previous_month' => __( 'Previous month', 'hmdia-login-registration' ),
            'next_month' => __( 'Next month', 'hmdia-login-registration' ),
            'select_date' => __( 'Select date', 'hmdia-login-registration' ),
            'search_loading' => __( 'Loading submissions…', 'hmdia-login-registration' ),
            'search_error' => __( 'Submissions could not be loaded. Please try again.', 'hmdia-login-registration' ),
            'line' => __( 'Line chart', 'hmdia-login-registration' ),
            'bar' => __( 'Bar chart', 'hmdia-login-registration' ),
            'submissions' => __( 'Submissions', 'hmdia-login-registration' ),
            'all_statuses' => __( 'All statuses', 'hmdia-login-registration' ),
            'chart_empty' => __( 'No submissions in this range.', 'hmdia-login-registration' ),
            'range_error' => __( 'Choose a valid date range.', 'hmdia-login-registration' ),

        ) );
    }

    private static function periods() {
        return array(
            'today' => __( 'Today', 'hmdia-login-registration' ), '7' => __( 'Last 7 Days', 'hmdia-login-registration' ), 'this_month' => __( 'This Month', 'hmdia-login-registration' ), '12_months' => __( 'Last 12 Months', 'hmdia-login-registration' ),
            'yesterday' => __( 'Yesterday', 'hmdia-login-registration' ), '30' => __( 'Last 30 Days', 'hmdia-login-registration' ), 'last_month' => __( 'Last Month', 'hmdia-login-registration' ), 'this_year' => __( 'This Year', 'hmdia-login-registration' ),
            'this_week' => __( 'This Week', 'hmdia-login-registration' ), '60' => __( 'Last 60 Days', 'hmdia-login-registration' ), '3_months' => __( 'Last 3 Months', 'hmdia-login-registration' ), 'last_year' => __( 'Last Year', 'hmdia-login-registration' ),
            'last_week' => __( 'Last Week', 'hmdia-login-registration' ), '90' => __( 'Last 90 Days', 'hmdia-login-registration' ), '6_months' => __( 'Last 6 Months', 'hmdia-login-registration' ), 'all' => __( 'All Available', 'hmdia-login-registration' ), 'custom' => __( 'Custom range', 'hmdia-login-registration' ),
        );
    }

    /** Only reporting filters are accepted; this never changes a submission. */
    private static function normalize_filters( $input ) {
        foreach ( array( 'status', 'period', 's', 'start', 'end', 'paged', 'hmdia_form' ) as $key ) {
            if ( isset( $input[ $key ] ) && ! is_string( $input[ $key ] ) && ! is_int( $input[ $key ] ) ) {
                return new WP_Error( 'invalid_filter', __( 'Choose valid submission filters.', 'hmdia-login-registration' ) );
            }
        }
        $status = isset( $input['status'] ) ? (string) $input['status'] : 'all';
        $form = isset( $input['hmdia_form'] ) ? (string) $input['hmdia_form'] : 'all';
        $period = isset( $input['period'] ) ? (string) $input['period'] : 'all';
        $search = isset( $input['s'] ) ? (string) $input['s'] : '';
        $paged = isset( $input['paged'] ) ? (string) $input['paged'] : '1';
        if ( ! in_array( $status, array( 'all', 'new', 'read', 'spam', 'trash' ), true ) || ! array_key_exists( $period, self::periods() ) || strlen( $search ) > 480 || false === preg_match( '/\A[\s\S]*\z/uD', $search ) || preg_match_all( '/./us', $search ) > 120 || ! preg_match( '/\A[1-9][0-9]{0,2}\z/D', $paged ) || (int) $paged > 200 ) {
            return new WP_Error( 'invalid_filter', __( 'Choose valid submission filters.', 'hmdia-login-registration' ) );
        }
        if ( 'all' !== $form && ! isset( self::form_filter_choices()[ $form ] ) ) {
            return new WP_Error( 'invalid_form', __( 'Choose a valid contact form.', 'hmdia-login-registration' ) );
        }
        $today = new DateTimeImmutable( 'today', wp_timezone() );
        $start = ''; $end = '';
        if ( 'custom' === $period ) {
            $start = isset( $input['start'] ) ? (string) $input['start'] : '';
            $end = isset( $input['end'] ) ? (string) $input['end'] : '';
            foreach ( array( $start, $end ) as $date ) {
                if ( 10 !== strlen( $date ) || ! preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $date ) || $date < '1900-01-01' || $date > $today->format( 'Y-m-d' ) ) {
                    return new WP_Error( 'invalid_date', __( 'Choose valid start and end dates.', 'hmdia-login-registration' ) );
                }
                $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
                if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
                    return new WP_Error( 'invalid_date', __( 'Choose valid start and end dates.', 'hmdia-login-registration' ) );
                }
            }
            if ( $start > $end ) { return new WP_Error( 'invalid_date', __( 'The start date must be before the end date.', 'hmdia-login-registration' ) ); }
        } elseif ( 'all' !== $period ) {
            $first = $today; $last = $today;
            if ( in_array( $period, array( '7', '30', '60', '90' ), true ) ) { $first = $today->modify( '-' . ( (int) $period - 1 ) . ' days' ); }
            elseif ( 'yesterday' === $period ) { $first = $today->modify( '-1 day' ); $last = $first; }
            elseif ( 'this_week' === $period || 'last_week' === $period ) {
                $delta = ( (int) $today->format( 'w' ) - (int) get_option( 'start_of_week', 0 ) + 7 ) % 7;
                $first = $today->modify( '-' . $delta . ' days' );
                if ( 'last_week' === $period ) { $last = $first->modify( '-1 day' ); $first = $first->modify( '-7 days' ); }
            } elseif ( 'this_month' === $period ) { $first = $today->modify( 'first day of this month' ); }
            elseif ( 'last_month' === $period ) { $first = $today->modify( 'first day of last month' ); $last = $today->modify( 'last day of last month' ); }
            elseif ( 'this_year' === $period ) { $first = $today->setDate( (int) $today->format( 'Y' ), 1, 1 ); }
            elseif ( 'last_year' === $period ) { $first = $today->setDate( (int) $today->format( 'Y' ) - 1, 1, 1 ); $last = $first->setDate( (int) $first->format( 'Y' ), 12, 31 ); }
            elseif ( preg_match( '/\A(3|6|12)_months\z/D', $period, $match ) ) { $first = $today->modify( 'first day of this month' )->modify( '-' . ( (int) $match[1] - 1 ) . ' months' ); }
            $start = $first->format( 'Y-m-d' ); $end = $last->format( 'Y-m-d' );
        }
        return array( 'status' => $status, 'period' => $period, 'search' => sanitize_text_field( $search ), 'start' => $start, 'end' => $end, 'paged' => (int) $paged, 'hmdia_form' => $form );
    }

    private static function request_filters() {
        if ( null !== self::$view_filters ) { return self::$view_filters; }
        $filters = self::normalize_filters( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters after capability checks; detail mutation has its separate row nonce.
        return is_wp_error( $filters ) ? self::normalize_filters( array() ) : $filters;
    }

    private static function where_sql( $filters, &$params ) {
        global $wpdb;
        $where = array( '1=1' );
        if ( 'all' !== $filters['status'] ) { $where[] = 'status = %s'; $params[] = $filters['status']; }
        else { $where[] = "status <> 'trash'"; }
        if ( 'all' !== $filters['hmdia_form'] ) {
            $where[] = 'form_key = %s';
            $params[] = $filters['hmdia_form'];
        }
        if ( '' !== $filters['start'] && '' !== $filters['end'] ) {
            $zone = wp_timezone(); $utc = new DateTimeZone( 'UTC' );
            $first = new DateTimeImmutable( $filters['start'] . ' 00:00:00', $zone );
            $after = ( new DateTimeImmutable( $filters['end'] . ' 00:00:00', $zone ) )->modify( '+1 day' );
            $where[] = 'created_at >= %s AND created_at < %s';
            $params[] = $first->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
            $params[] = $after->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
        }
        if ( '' !== $filters['search'] ) {
            $like = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
            $where[] = '(sender_name LIKE %s OR sender_email LIKE %s OR subject LIKE %s OR form_label LIKE %s)';
            array_push( $params, $like, $like, $like, $like );
        }
        return implode( ' AND ', $where );
    }

    /**
     * Internal SQL only: table_name() uses the WordPress prefix and a fixed
     * suffix; where_sql() binds every variable filter through placeholders.
     * Reads intentionally bypass caches so the admin sees current status.
     */
    private static function prepare_query( $sql, $params ) {
        global $wpdb;
        return $params ? $wpdb->prepare( $sql, $params ) : $sql; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL from internal callers; where_sql uses bound placeholders only.
    }

    private static function counts( $filters = null ) {
        global $wpdb;
        $counts = array( 'new' => 0, 'read' => 0, 'spam' => 0, 'total' => 0 );
        if ( ! self::table_ready() ) { return $counts; }
        $filters = null === $filters ? self::request_filters() : $filters;
        $filters['status'] = 'all'; $params = array(); $where = self::where_sql( $filters, $params );
        $rows = $wpdb->get_results( self::prepare_query( "SELECT status, COUNT(*) AS total FROM " . self::table_name() . " WHERE {$where} GROUP BY status", $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed reporting query with bound filters.
        foreach ( (array) $rows as $row ) {
            if ( isset( $counts[ $row['status'] ] ) ) { $counts[ $row['status'] ] = absint( $row['total'] ); }
            $counts['total'] += absint( $row['total'] );
        }
        return $counts;
    }

    private static function chart( $filters ) {
        global $wpdb;
        $params = array(); $where = self::where_sql( $filters, $params );
        $rows = self::table_ready() ? $wpdb->get_results( self::prepare_query( "SELECT created_at, COUNT(*) AS total FROM " . self::table_name() . " WHERE {$where} GROUP BY created_at ORDER BY created_at", $params ), ARRAY_A ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed reporting query with bound filters; inbox is bounded to 10,000 rows by insert().
        $days = array();
        foreach ( (array) $rows as $row ) {
            $day = get_date_from_gmt( $row['created_at'], 'Y-m-d' );
            if ( ! isset( $days[ $day ] ) ) { $days[ $day ] = 0; }
            $days[ $day ] += absint( $row['total'] );
        }
        ksort( $days );
        $keys = array_keys( $days );
        $start = $filters['start'] ? $filters['start'] : ( $keys ? reset( $keys ) : current_datetime()->modify( '-6 days' )->format( 'Y-m-d' ) );
        $end = $filters['end'] ? $filters['end'] : ( $keys ? end( $keys ) : current_datetime()->format( 'Y-m-d' ) );
        $first = new DateTimeImmutable( $start, new DateTimeZone( 'UTC' ) );
        $last = new DateTimeImmutable( $end, new DateTimeZone( 'UTC' ) );
        $sparse = (int) $first->diff( $last )->days > 3660;
        if ( ! $sparse ) {
            for ( $date = $first; $date <= $last; $date = $date->modify( '+1 day' ) ) { $key = $date->format( 'Y-m-d' ); if ( ! isset( $days[ $key ] ) ) { $days[ $key ] = 0; } }
        } else {
            // Keep exact daily totals over long histories without generating unbounded zero-day arrays.
            $edges = array_merge( array( $start, $end ), $keys );
            foreach ( $edges as $edge ) {
                foreach ( array( -1, 0, 1 ) as $offset ) {
                    $key = ( new DateTimeImmutable( $edge, new DateTimeZone( 'UTC' ) ) )->modify( $offset . ' days' )->format( 'Y-m-d' );
                    if ( $key >= $start && $key <= $end && ! isset( $days[ $key ] ) ) { $days[ $key ] = 0; }
                }
            }
        }
        ksort( $days );
        return array( 'labels' => array_keys( $days ), 'values' => array_values( $days ), 'range_start' => $start, 'range_end' => $end, 'sparse' => $sparse );
    }

    private static function report( $filters ) {
        global $wpdb;
        $params = array(); $where = self::where_sql( $filters, $params ); $table = self::table_name();
        $total = self::table_ready() ? absint( $wpdb->get_var( self::prepare_query( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $params ) ) ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed reporting query with bound filters.
        $pages = max( 1, (int) ceil( $total / 50 ) ); $page = min( $filters['paged'], $pages ); $filters['paged'] = $page;
        $rows = self::table_ready() ? $wpdb->get_results( self::prepare_query( "SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $params, array( 50, ( $page - 1 ) * 50 ) ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed reporting query with bound filters and pagination.
        return array( 'filters' => $filters, 'rows' => $rows, 'counts' => self::counts( $filters ), 'chart' => self::chart( $filters ), 'total' => $total, 'page' => $page, 'pages' => $pages );
    }

    public function ajax_filter() {
        if ( ! current_user_can( 'manage_options' ) || ! self::contact_available() ) { wp_send_json_error( array( 'message' => __( 'You are not allowed to view submissions.', 'hmdia-login-registration' ) ), 403 ); }
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) { wp_send_json_error( array( 'message' => __( 'Use a valid reporting request.', 'hmdia-login-registration' ) ), 405 ); }
        $input = wp_unslash( $_POST );
        $allowed = array( 'action', 'nonce', 'status', 'period', 's', 'start', 'end', 'paged', 'hmdia_form' );
        foreach ( $input as $key => $value ) { if ( ! in_array( $key, $allowed, true ) || ! is_scalar( $value ) ) { wp_send_json_error( array( 'message' => __( 'Choose valid submission filters.', 'hmdia-login-registration' ) ), 400 ); } }
        if ( ! isset( $input['nonce'] ) || ! is_string( $input['nonce'] ) || strlen( $input['nonce'] ) > 128 || ! wp_verify_nonce( $input['nonce'], 'sav_filter_form_submissions' ) ) { wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 ); }
        $filters = self::normalize_filters( $input );
        if ( is_wp_error( $filters ) ) { wp_send_json_error( array( 'message' => $filters->get_error_message() ), 400 ); }
        self::$view_filters = $filters;
        $report = self::report( $filters ); self::$view_filters = $report['filters'];
        ob_start(); self::table( $report['rows'], self::column_labels( $report['filters']['hmdia_form'] ), self::column_preferences() ); $report['table_html'] = ob_get_clean();
        ob_start(); self::pagination( $report['total'], $report['page'], 50 ); $report['pagination_html'] = ob_get_clean();
        $report['url'] = self::filter_url( array( 'paged' => $report['page'] ) );
        unset( $report['rows'] );
        nocache_headers(); wp_send_json_success( $report );
    }

    private static function row( $id ) {
        if ( ! self::table_ready() ) {
            return null;
        }
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . self::table_name() . " WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
    }

    private static function status_label( $status ) {
        $labels = array( 'new' => __( 'New', 'hmdia-login-registration' ), 'read' => __( 'Read', 'hmdia-login-registration' ), 'spam' => __( 'Spam', 'hmdia-login-registration' ), 'trash' => __( 'Trash', 'hmdia-login-registration' ) );
        return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
    }

    private static function filter_url( $overrides = array() ) {
        $filters = array_merge( self::request_filters(), $overrides );
        $args = array( 'page' => 'hmdia-registration-form-submissions' );
        foreach ( array( 'status', 'period', 'search', 'start', 'end', 'paged', 'hmdia_form' ) as $key ) {
            if ( isset( $filters[ $key ] ) && '' !== $filters[ $key ] && 'all' !== $filters[ $key ] ) {
                $args[ 'search' === $key ? 's' : $key ] = $filters[ $key ];
            }
        }
        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    private static function action_form( $id, $command, $label, $class = '' ) {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sav-submission-inline-action">
            <input type="hidden" name="action" value="hmdia_registration_form_submission_action"><input type="hidden" name="submission_id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="command" value="<?php echo esc_attr( $command ); ?>"><input type="hidden" name="return_url" value="<?php echo esc_url( self::filter_url() ); ?>"><?php wp_nonce_field( 'sav_form_submission_action_' . absint( $id ) ); ?><button type="submit" class="button <?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
        </form>
        <?php
    }

    /** Viewing is permission checked; changing unread state also needs a nonce. */
    private static function view_url( $id ) {
        $id = absint( $id );
        return wp_nonce_url( add_query_arg( 'submission', $id, self::filter_url() ), 'sav_read_submission_' . $id, '_sav_read_nonce' );
    }

    private static function pagination( $total, $page, $per_page ) {
        $pages = max( 1, (int) ceil( $total / $per_page ) );
        if ( $pages <= 1 ) {
            return;
        }
        $links = paginate_links(
            array(
                'base'      => add_query_arg( 'paged', '%#%', self::filter_url() ),
                'format'    => '',
                'current'   => $page,
                'total'     => $pages,
                'type'      => 'array',
                'prev_text' => __( 'Previous', 'hmdia-login-registration' ),
                'next_text' => __( 'Next', 'hmdia-login-registration' ),
            )
        );
        if ( ! $links ) {
            return;
        }
        ?><nav class="sav-table-pagination hmdia-pagination" aria-label="<?php esc_attr_e( 'Form submissions pagination', 'hmdia-login-registration' ); ?>"><ul class="page-numbers"><?php foreach ( $links as $link ) : ?><li><?php echo wp_kses_post( $link ); ?></li><?php endforeach; ?></ul></nav><?php
    }

    private static function field_labels( $row, $payload ) {
        $snapshot = json_decode( (string) ( $row->field_labels ?? '' ), true );
        $labels = is_array( $snapshot ) ? array_filter( $snapshot, 'is_string' ) : array();
        if ( ! array_diff_key( $payload, $labels ) || ! class_exists( 'HMDIA_Registration_Contact_Form' ) ) {
            return $labels;
        }

        $form_id = self::contact_form_id( $row->form_key );
        if ( null === $form_id ) {
            return $labels;
        }
        $cache_key = get_current_blog_id() . ':' . $form_id;
        if ( ! isset( self::$historical_field_labels[ $cache_key ] ) ) {
            if ( 0 === $form_id ) {
                $settings = HMDIA_Registration_Contact_Form::settings();
            } else {
                $record = HMDIA_Registration_Contact_Form::stored_form( $form_id );
                $settings = $record['settings'] ?? array();
            }
            $fields = isset( $settings['fields'] ) && is_array( $settings['fields'] ) ? $settings['fields'] : array();
            self::$historical_field_labels[ $cache_key ] = array_filter( array_column( $fields, 'label', 'key' ), 'is_string' );
        }
        return $labels + self::$historical_field_labels[ $cache_key ];
    }

    private static function field_label( $key, $labels ) {
        if ( isset( $labels[ $key ] ) && '' !== $labels[ $key ] ) {
            return $labels[ $key ];
        }
        if ( preg_match( '/\A(?:field|contact)_[a-z0-9]{7,9}_[a-z0-9]{3,7}\z/D', (string) $key ) ) {
            return __( 'Custom field', 'hmdia-login-registration' );
        }
        return ucwords( str_replace( array( '_', '-' ), ' ', $key ) );
    }

    private static function table_snapshots( $raw, $payload ) {
        if ( ! is_array( $raw ) || ! class_exists( 'HMDIA_Registration_Contact_Table' ) ) {
            return array();
        }

        $tables = array();
        foreach ( array_intersect_key( $raw, $payload ) as $key => $rows ) {
            if ( ! is_array( $rows ) || ! $rows || count( $rows ) > HMDIA_Registration_Contact_Table::MAX_ROWS ) {
                continue;
            }
            $valid_rows = array();
            foreach ( $rows as $row ) {
                if ( ! is_array( $row ) ) {
                    continue 2;
                }
                $label = $row['label'] ?? null;
                $cells = $row['cells'] ?? null;
                if ( ! is_string( $label ) || ! is_array( $cells ) || ! $cells || count( $cells ) > HMDIA_Registration_Contact_Table::MAX_COLUMNS ) {
                    continue 2;
                }
                $valid_cells = array();
                foreach ( $cells as $cell ) {
                    if ( ! is_array( $cell ) || ! is_string( $cell['label'] ?? null ) || ! is_string( $cell['value'] ?? null ) ) {
                        continue 3;
                    }
                    $valid_cells[] = array(
                        'label' => mb_substr( sanitize_text_field( $cell['label'] ), 0, HMDIA_Registration_Contact_Table::LABEL_LENGTH, 'UTF-8' ),
                        'value' => mb_substr( sanitize_text_field( $cell['value'] ), 0, HMDIA_Registration_Contact_Table::CELL_LENGTH, 'UTF-8' ),
                    );
                }
                $valid_rows[] = array(
                    'label' => mb_substr( sanitize_text_field( $label ), 0, HMDIA_Registration_Contact_Table::LABEL_LENGTH, 'UTF-8' ),
                    'cells' => $valid_cells,
                );
            }
            $tables[ $key ] = $valid_rows;
        }
        return $tables;
    }

    private static function contact_table_fields( $form_key ) {
        $form_id = self::contact_form_id( $form_key );
        if ( null === $form_id ) {
            return array();
        }
        if ( 0 === $form_id ) {
            $settings = HMDIA_Registration_Contact_Form::settings();
        } else {
            $form = HMDIA_Registration_Contact_Form::stored_form( $form_id );
            $settings = $form['settings'] ?? array();
        }
        return array_filter( array_column( $settings['fields'] ?? array(), null, 'key' ), static function ( $field ) {
            return 'table' === $field['type'];
        } );
    }

    /** Recover old rows only when each line matches the current table definition without ambiguity. */
    private static function legacy_table_rows( $value, $field ) {
        if ( ! is_string( $value ) || '' === $value || empty( $field['table_columns'] ) ) {
            return array();
        }
        $columns = array_column( $field['table_columns'], 'label' );
        $row_labels = 'fixed' === ( $field['table_row_mode'] ?? '' ) ? ( $field['table_rows'] ?? array() ) : array();
        $lines = preg_split( '/\r\n|\r|\n/', $value );
        if ( count( $lines ) > HMDIA_Registration_Contact_Table::MAX_ROWS || ( $row_labels && count( $lines ) !== count( $row_labels ) ) ) {
            return array();
        }

        $values = array();
        foreach ( $lines as $index => $line ) {
            if ( $row_labels ) {
                $prefix = $row_labels[ $index ] . ' — ';
                if ( 0 !== strpos( $line, $prefix ) ) {
                    return array();
                }
                $line = substr( $line, strlen( $prefix ) );
            }
            $parts = explode( ' | ', $line );
            if ( count( $parts ) !== count( $columns ) ) {
                return array();
            }
            $cells = array();
            foreach ( $columns as $column_index => $label ) {
                $part = $parts[ $column_index ];
                $prefix = $label . ': ';
                if ( $part === $label . ':' ) {
                    // The stored textarea value can trim the space at the end of the final line.
                    $cells[] = '';
                } elseif ( 0 === strpos( $part, $prefix ) ) {
                    $cells[] = substr( $part, strlen( $prefix ) );
                } else {
                    return array();
                }
            }
            $values[] = $cells;
        }
        return HMDIA_Registration_Contact_Table::display_rows( $values, $field['table_columns'], $row_labels );
    }

    private static function stacked_rows( $rows ) {
        ?>
        <div class="sav-submission-stacked-rows">
            <?php foreach ( $rows as $row ) : ?>
                <section class="sav-submission-stacked-row">
                    <h3 class="sav-submission-stacked-heading"><?php echo esc_html( $row['label'] ); ?></h3>
                    <ul class="sav-submission-stacked-cells">
                        <?php foreach ( $row['cells'] as $cell ) : ?>
                            <li class="sav-submission-stacked-cell"><strong><?php echo esc_html( $cell['label'] ); ?>:</strong> <?php echo esc_html( $cell['value'] ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>
        <?php
    }

    private static function drawer( $row ) {
        if ( ! $row ) {
            return;
        }
        $payload = json_decode( (string) $row->payload, true );
        $payload = is_array( $payload ) ? $payload : array();
        $labels = self::field_labels( $row, $payload );
        $snapshot = json_decode( (string) ( $row->field_labels ?? '' ), true );
        $tables = self::table_snapshots( $snapshot[ self::TABLE_SNAPSHOTS_KEY ] ?? null, $payload );
        $legacy_tables = array_diff_key( self::contact_table_fields( $row->form_key ), $tables );
        ?>
        <div class="sav-submission-drawer" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Submission details', 'hmdia-login-registration' ); ?>">
            <a class="sav-submission-drawer-backdrop" href="<?php echo esc_url( self::filter_url() ); ?>" aria-label="<?php esc_attr_e( 'Close submission details', 'hmdia-login-registration' ); ?>"></a>
            <section class="sav-submission-drawer-panel" tabindex="-1">
                <header><div><span><?php echo esc_html( $row->form_label ); ?></span><h2><!--email_off--><?php echo esc_html( $row->subject ? $row->subject : __( '(No subject)', 'hmdia-login-registration' ) ); ?><!--/email_off--></h2></div><a class="sav-submission-drawer-close" aria-label="<?php esc_attr_e( 'Close submission details', 'hmdia-login-registration' ); ?>" href="<?php echo esc_url( self::filter_url() ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></a></header>
                <div class="sav-submission-drawer-meta"><span class="sav-submission-status is-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( self::status_label( $row->status ) ); ?></span><span><?php echo esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></span></div>
                <div class="sav-submission-sender"><div class="sav-submission-avatar" aria-hidden="true"><?php echo esc_html( strtoupper( substr( $row->sender_name ? $row->sender_name : $row->sender_email, 0, 1 ) ) ); ?></div><div><!--email_off--><strong><?php echo esc_html( $row->sender_name ? $row->sender_name : __( 'Anonymous visitor', 'hmdia-login-registration' ) ); ?></strong><?php if ( is_email( $row->sender_email ) ) : ?><a href="mailto:<?php echo esc_attr( $row->sender_email ); ?>"><?php echo esc_html( $row->sender_email ); ?></a><?php endif; ?><!--/email_off--></div></div>
                <?php // These Cloudflare HTML markers are scoped to submitted data on this authenticated screen. ?>
                <dl class="sav-submission-values">
                    <?php foreach ( $payload as $key => $value ) : ?>
                        <?php $rows = $tables[ $key ] ?? self::legacy_table_rows( $value, $legacy_tables[ $key ] ?? array() ); ?>
                        <div><dt><?php echo esc_html( self::field_label( $key, $labels ) ); ?></dt><dd><!--email_off--><?php
                            if ( $rows ) {
                                self::stacked_rows( $rows );
                            } else {
                                echo nl2br( esc_html( (string) $value ) );
                            }
                        ?><!--/email_off--></dd></div>
                    <?php endforeach; ?>
                </dl>
                <?php do_action( 'hmdia_registration_form_submission_attachments', $row ); ?>
                <div class="sav-submission-delivery"><span class="<?php echo $row->admin_email_sent ? 'is-sent' : 'is-failed'; ?>"><i aria-hidden="true"></i><?php echo esc_html( $row->admin_email_sent ? __( 'Admin email sent', 'hmdia-login-registration' ) : __( 'Admin email not sent', 'hmdia-login-registration' ) ); ?></span><span class="<?php echo $row->user_email_sent ? 'is-sent' : 'is-failed'; ?>"><i aria-hidden="true"></i><?php echo esc_html( $row->user_email_sent ? __( 'Confirmation sent', 'hmdia-login-registration' ) : __( 'Confirmation not sent', 'hmdia-login-registration' ) ); ?></span></div>
                <footer><?php if ( 'spam' !== $row->status ) { self::action_form( $row->id, 'spam', __( 'Mark as spam', 'hmdia-login-registration' ) ); } else { self::action_form( $row->id, 'read', __( 'Not spam', 'hmdia-login-registration' ) ); } ?><?php self::action_form( $row->id, 'trash', __( 'Move to trash', 'hmdia-login-registration' ), 'sav-danger-action' ); ?></footer>
            </section>
        </div>
        <?php
    }

    private static function table( $rows, $columns, $preferences ) {
        $visible = count( array_filter( array_intersect_key( $preferences, $columns ) ) ) + 2;
        ?>
        <table class="sav-submission-table">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e( 'Submission', 'hmdia-login-registration' ); ?></th>
                    <?php foreach ( $columns as $key => $label ) : ?>
                        <th scope="col" data-hmdia-submission-column="<?php echo esc_attr( $key ); ?>" <?php echo $preferences[ $key ] ? '' : 'hidden'; ?>><?php echo esc_html( $label ); ?></th>
                    <?php endforeach; ?>
                    <th scope="col" aria-label="<?php esc_attr_e( 'Actions', 'hmdia-login-registration' ); ?>"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $rows as $row ) : ?>
                    <?php
                    $url = self::view_url( $row->id );
                    $payload = isset( $columns['subject'] ) || isset( $columns['message'] ) ? json_decode( (string) $row->payload, true ) : array();
                    $contact_fields = is_array( $payload ) && $payload ? self::contact_fields_for_columns( $row->form_key ) : array();
                    ?>
                    <tr data-sav-submission-row class="<?php echo 'new' === $row->status ? 'is-new' : ''; ?>">
                        <td><a class="sav-submission-title" href="<?php echo esc_url( $url ); ?>"><strong>#<?php echo esc_html( $row->id ); ?></strong></a></td>
                        <?php foreach ( $columns as $key => $label ) : ?>
                            <td data-hmdia-submission-column="<?php echo esc_attr( $key ); ?>" <?php echo $preferences[ $key ] ? '' : 'hidden'; ?>>
                                <?php if ( 'subject' === $key || 'message' === $key ) : ?>
                                    <?php $value = in_array( $key, $contact_fields, true ) && isset( $payload[ $key ] ) && is_scalar( $payload[ $key ] ) ? trim( (string) $payload[ $key ] ) : ''; ?>
                                    <span class="sav-submission-cell-preview"><!--email_off--><?php echo esc_html( '' === $value ? '—' : $value ); ?><!--/email_off--></span>
                                <?php elseif ( 'form' === $key ) : ?>
                                    <span class="sav-submission-form-chip"><?php echo esc_html( $row->form_label ); ?></span>
                                <?php elseif ( 'sender' === $key ) : ?>
                                    <div class="sav-submission-table-sender"><!--email_off--><strong><?php echo esc_html( $row->sender_name ? $row->sender_name : __( 'Anonymous visitor', 'hmdia-login-registration' ) ); ?></strong><span><?php echo esc_html( $row->sender_email ); ?></span><!--/email_off--></div>
                                <?php elseif ( 'status' === $key ) : ?>
                                    <span class="sav-submission-status is-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( self::status_label( $row->status ) ); ?></span>
                                <?php elseif ( 'date' === $key ) : ?>
                                    <time datetime="<?php echo esc_attr( mysql2date( 'c', $row->created_at, false ) ); ?>"><?php echo esc_html( get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></time>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td><a class="button sav-submission-view" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'View', 'hmdia-login-registration' ); ?></a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ( ! $rows ) : ?><tr><td colspan="<?php echo esc_attr( $visible ); ?>" class="sav-submission-empty"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><strong><?php esc_html_e( 'No submissions found', 'hmdia-login-registration' ); ?></strong><span><?php esc_html_e( 'New valid Contact Form messages will appear here.', 'hmdia-login-registration' ); ?></span></td></tr><?php endif; ?>
            </tbody>
        </table>
        <?php
    }

    public function page() {
        if ( ! self::contact_available() ) { wp_die( esc_html__( 'The HMDIA Contact Form is unavailable.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) ); }
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        HMDIA_Registration_Security::require_get_shape( array( 'status', 'period', 's', 'start', 'end', 'paged', 'submission', '_sav_read_nonce', 'hmdia_form' ) );
        self::ensure_table(); self::maybe_cleanup();
        global $wpdb;
        $filters = self::request_filters(); self::$view_filters = $filters;
        $table = self::table_name(); $counts = self::counts( $filters );
        $open_id = isset( $_GET['submission'] ) ? absint( $_GET['submission'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $open_row = $open_id ? self::row( $open_id ) : null;
        $read_nonce = isset( $_GET['_sav_read_nonce'] ) && is_scalar( $_GET['_sav_read_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_sav_read_nonce'] ) ) : '';
        if ( $open_row && 'new' === $open_row->status && wp_verify_nonce( $read_nonce, 'sav_read_submission_' . $open_id ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
            $updated = $wpdb->update( $table, array( 'status' => 'read' ), array( 'id' => $open_row->id, 'status' => 'new' ), array( '%s' ), array( '%d', '%s' ) );
            if ( 1 === $updated ) {
                $open_row->status = 'read';
                $counts['new'] = max( 0, $counts['new'] - 1 );
                $counts['read']++;
            }
        }
        $report = self::report( $filters ); $filters = $report['filters']; self::$view_filters = $filters;
        $forms = self::form_filter_choices();
        $columns = self::column_labels( $filters['hmdia_form'] );
        $preferences = self::column_preferences();
        ?>
        <div class="wrap sav-admin-wrap sav-form-submissions-page">
            <header class="sav-submissions-heading sav-submissions-primary-header"><h1><?php esc_html_e( 'Form Submissions', 'hmdia-login-registration' ); ?></h1><form method="post" data-sav-submission-export action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="hmdia_registration_export_form_submissions"><?php foreach ( array( 'status', 'period', 'search', 'start', 'end', 'hmdia_form' ) as $key ) : ?><input type="hidden" name="<?php echo esc_attr( 'search' === $key ? 's' : $key ); ?>" value="<?php echo esc_attr( $filters[ $key ] ); ?>"><?php endforeach; ?><?php wp_nonce_field( 'sav_export_form_submissions' ); ?><button type="submit" class="button"><span class="dashicons dashicons-download" aria-hidden="true"></span><span><?php esc_html_e( 'Export CSV', 'hmdia-login-registration' ); ?></span></button></form></header>
            <div class="sav-submission-metrics">
                <?php foreach ( array( 'all' => array( __( 'All', 'hmdia-login-registration' ), 'dashicons-list-view' ), 'new' => array( __( 'New', 'hmdia-login-registration' ), 'dashicons-email-alt' ), 'read' => array( __( 'Read', 'hmdia-login-registration' ), 'dashicons-yes-alt' ), 'spam' => array( __( 'Spam', 'hmdia-login-registration' ), 'dashicons-shield' ), 'total' => array( __( 'Total', 'hmdia-login-registration' ), 'dashicons-forms' ) ) as $key => $metric ) : $status = 'total' === $key ? 'all' : $key; $selected = 'total' !== $key && $filters['status'] === $status; $count_key = 'all' === $key ? 'total' : $key; ?><a class="sav-submission-metric is-<?php echo esc_attr( $key ); ?><?php echo $selected ? ' is-active' : ''; ?>" data-sav-submission-status="<?php echo esc_attr( $status ); ?>" aria-current="<?php echo $selected ? 'true' : 'false'; ?>" href="<?php echo esc_url( self::filter_url( array( 'status' => $status, 'paged' => 1 ) ) ); ?>"><span class="dashicons <?php echo esc_attr( $metric[1] ); ?>" aria-hidden="true"></span><div><strong><?php echo esc_html( number_format_i18n( $report['counts'][ $count_key ] ) ); ?></strong><span><?php echo esc_html( $metric[0] ); ?></span></div></a><?php endforeach; ?>
            </div>
            <section class="sav-submission-chart"><header><h2><?php esc_html_e( 'Submission activity', 'hmdia-login-registration' ); ?></h2><div><button type="button" data-sav-submission-chart-type="line" aria-pressed="true" aria-label="<?php esc_attr_e( 'Line chart', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span></button><button type="button" data-sav-submission-chart-type="bar" aria-pressed="false" aria-label="<?php esc_attr_e( 'Bar chart', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span></button></div></header><div data-sav-submission-chart></div><script type="application/json" id="sav-submission-chart-data"><?php echo wp_json_encode( $report['chart'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script></section>
            <article class="sav-card sav-submissions-card">
                <form method="get" class="sav-submission-filters<?php echo count( $forms ) > 1 ? ' has-form-filter' : ''; ?>"><input type="hidden" name="page" value="hmdia-registration-form-submissions"><label class="sav-submission-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" aria-label="<?php esc_attr_e( 'Search submissions', 'hmdia-login-registration' ); ?>" placeholder="<?php esc_attr_e( 'Search sender, email or subject', 'hmdia-login-registration' ); ?>"></label><select name="status" aria-label="<?php esc_attr_e( 'Status', 'hmdia-login-registration' ); ?>"><option value="all"><?php esc_html_e( 'All statuses', 'hmdia-login-registration' ); ?></option><?php foreach ( array( 'new', 'read', 'spam', 'trash' ) as $status ) : ?><option value="<?php echo esc_attr( $status ); ?>" <?php selected( $filters['status'], $status ); ?>><?php echo esc_html( self::status_label( $status ) ); ?></option><?php endforeach; ?></select>
                    <?php if ( count( $forms ) > 1 ) : ?>
                        <select name="hmdia_form" aria-label="<?php esc_attr_e( 'Contact form', 'hmdia-login-registration' ); ?>">
                            <option value="all"><?php esc_html_e( 'All forms', 'hmdia-login-registration' ); ?></option>
                            <?php foreach ( $forms as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['hmdia_form'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <div class="sav-submission-filter-actions">
                        <span data-sav-submission-date></span>
                        <button type="button" class="sav-submission-columns-trigger" data-hmdia-submission-columns aria-expanded="false" aria-controls="hmdia-submission-columns" hidden><span class="dashicons dashicons-editor-table" aria-hidden="true"></span><?php esc_html_e( 'Columns', 'hmdia-login-registration' ); ?></button>
                        <section id="hmdia-submission-columns" class="sav-submission-columns-popover" aria-labelledby="hmdia-submission-columns-heading" hidden>
                            <header>
                                <h2 id="hmdia-submission-columns-heading"><?php esc_html_e( 'Table columns', 'hmdia-login-registration' ); ?></h2>
                                <button type="button" class="sav-submission-columns-close" aria-label="<?php esc_attr_e( 'Close table columns', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
                            </header>
                            <div data-hmdia-submission-column-switches></div>
                            <footer><button type="button" class="sav-submission-columns-reset"><?php esc_html_e( 'Reset columns', 'hmdia-login-registration' ); ?></button></footer>
                        </section>
                    </div>
                    <span data-sav-submission-native-dates><select name="period" aria-label="<?php esc_attr_e( 'Period', 'hmdia-login-registration' ); ?>"><?php foreach ( self::periods() as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['period'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select><input type="date" name="start" aria-label="<?php esc_attr_e( 'Start date', 'hmdia-login-registration' ); ?>" value="<?php echo esc_attr( $filters['start'] ); ?>"><input type="date" name="end" aria-label="<?php esc_attr_e( 'End date', 'hmdia-login-registration' ); ?>" value="<?php echo esc_attr( $filters['end'] ); ?>"></span>
                    <noscript><button type="submit" class="button"><?php esc_html_e( 'Apply filters', 'hmdia-login-registration' ); ?></button></noscript>
                </form>
                <p class="sav-submission-column-error" data-hmdia-submission-column-error role="alert" hidden></p>
                <p data-sav-submission-filter-status role="status" aria-live="polite" hidden></p>
                <div class="sav-submission-table-wrap"><?php self::table( $report['rows'], $columns, $preferences ); ?></div>
                <div data-sav-submission-pagination><?php self::pagination( $report['total'], $report['page'], 50 ); ?></div>
            </article>
            <?php self::drawer( $open_row ); ?>
        </div>
        <?php
    }

    public function submission_action() {
        if ( ! self::contact_available() ) {
            wp_die( esc_html__( 'The HMDIA Contact Form is unavailable.', 'hmdia-login-registration' ), esc_html__( 'Contact Form unavailable', 'hmdia-login-registration' ), array( 'response' => 403 ) );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'hmdia-login-registration' ) );
        }
        $id = HMDIA_Registration_Security::post_id( 'submission_id' );
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_form_submission_action_' . $id );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        HMDIA_Registration_Security::require_post_shape( array( 'submission_id', 'command', 'return_url', '_wpnonce' ) );
        $command = isset( $_POST['command'] ) ? sanitize_key( wp_unslash( $_POST['command'] ) ) : '';
        $status_map = array( 'read' => 'read', 'new' => 'new', 'spam' => 'spam', 'trash' => 'trash', 'restore' => 'read' );
        if ( $id && isset( $status_map[ $command ] ) && self::table_ready() ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
            $updated = $wpdb->update( self::table_name(), array( 'status' => $status_map[ $command ] ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
            if ( $updated && 'trash' === $command ) {
                do_action( 'hmdia_registration_contact_submission_trashed', $id );
            }
        }
        $return = isset( $_POST['return_url'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return_url'] ) ), self::filter_url() ) : self::filter_url();
        wp_safe_redirect( $return );
        exit;
    }

    /**
     * Export formula-like input as text without changing the stored submission.
     * CSV has no cell types; consumers must retain this text prefix on re-save.
     */
    private static function csv_text_cell( $value ) {
        $value = (string) $value;
        // The byte-level check also works when an imported value contains invalid UTF-8.
        if ( preg_match( '/\A[\s\x00-\x1f]*[=+@\-]/', $value ) || preg_match( '/\A[\s\x00-\x1f\p{Z}\x{FEFF}]*[=+@\-\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $value ) || preg_match( '/\A[\t\r\n]/', $value ) ) {
            return "'" . $value;
        }
        return $value;
    }

    public function export_csv() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to export submissions.', 'hmdia-login-registration' ) );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_export_form_submissions' );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }

        HMDIA_Registration_Security::require_post_shape( array( 'status', 'period', 's', 'start', 'end', '_wpnonce', 'hmdia_form' ) );
        if ( ! self::contact_available() ) {
            wp_die( esc_html__( 'The HMDIA Contact Form is unavailable.', 'hmdia-login-registration' ), esc_html__( 'Contact Form unavailable', 'hmdia-login-registration' ), array( 'response' => 403 ) );
        }
        if ( ! self::table_ready() ) {
            wp_die( esc_html__( 'No submissions are available.', 'hmdia-login-registration' ) );
        }
        $filters = self::normalize_filters( wp_unslash( $_POST ) );
        if ( is_wp_error( $filters ) ) { wp_die( esc_html( $filters->get_error_message() ), '', array( 'response' => 400 ) ); }
        $params = array();
        $where = self::where_sql( $filters, $params );
        global $wpdb;
        $rows = $wpdb->get_results( self::prepare_query( "SELECT * FROM " . self::table_name() . " WHERE {$where} ORDER BY created_at DESC LIMIT 10000", $params ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state. prepare_query() calls wpdb::prepare; where_sql() supplies only fixed fragments with bound filter placeholders and trusted table names.
        nocache_headers();
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="hmdia-form-submissions-' . gmdate( 'Y-m-d' ) . '.csv"' );
        $output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        fputcsv( $output, array( 'ID', 'Form', 'Name', 'Email', 'Subject', 'Status', 'Submitted', 'Fields' ), ',', '"', '' );
        foreach ( $rows as $row ) {
            $cells = array_map( array( __CLASS__, 'csv_text_cell' ), array( $row->id, $row->form_label, $row->sender_name, $row->sender_email, $row->subject, $row->status, $row->created_at, $row->payload ) );
            fputcsv( $output, $cells, ',', '"', '' );
        }
        fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    public static function privacy_export_rows( $email ) {
        return self::privacy_export_page( $email, 1 )['data'];
    }

    public static function privacy_export_page( $email, $page ) {
        $email = sanitize_email( $email );
        $page = max( 1, absint( $page ) );
        $page_size = 500;
        if ( ! is_email( $email ) || $page > intdiv( PHP_INT_MAX, $page_size ) || ! self::table_ready() ) {
            return array( 'data' => array(), 'done' => true );
        }
        global $wpdb;
        $offset = ( $page - 1 ) * $page_size;
        // The extra row tells WordPress whether to request another page.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE sender_email = %s ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d', self::table_name(), $email, $page_size + 1, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded privacy reads require current submission state.
        $done = count( $rows ) <= $page_size;
        $data = array();
        foreach ( array_slice( $rows, 0, $page_size ) as $row ) {
            $payload = json_decode( (string) $row->payload, true );
            $payload = is_array( $payload ) ? $payload : array();
            $labels = self::field_labels( $row, $payload );
            $items = array(
                array( 'name' => __( 'Form', 'hmdia-login-registration' ), 'value' => $row->form_label ),
                array( 'name' => __( 'Subject', 'hmdia-login-registration' ), 'value' => $row->subject ),
                array( 'name' => __( 'Submitted', 'hmdia-login-registration' ), 'value' => $row->created_at ),
            );
            foreach ( $payload as $key => $value ) {
                $items[] = array( 'name' => self::field_label( $key, $labels ), 'value' => (string) $value );
            }
            $data[] = array( 'group_id' => 'hmdia-form-submissions', 'group_label' => __( 'HMDIA form submissions', 'hmdia-login-registration' ), 'item_id' => 'hmdia-form-submission-' . $row->id, 'data' => $items );
        }
        return array( 'data' => $data, 'done' => $done );
    }

    public static function privacy_erase_rows( $email ) {
        $email = sanitize_email( $email );
        if ( ! is_email( $email ) || ! self::table_ready() ) {
            return false;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned inbox table has no WordPress CRUD API or row cache; bounded admin/privacy reads and writes require current submission state.
        $removed = 0 < (int) $wpdb->delete( self::table_name(), array( 'sender_email' => $email ), array( '%s' ) );
        if ( $removed ) {
            do_action( 'hmdia_registration_contact_submissions_erased', $email );
        }
        return $removed;
    }
}
