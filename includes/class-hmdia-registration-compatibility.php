<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Saved-data, installed-page and in-flight request compatibility.
 * Core PHP symbols and asset handles use their current HMDIA names exclusively.
 */
final class HMDIA_Registration_Compatibility {
    private static $booted = false;
    private static $syncing = false;
    private static $reading_meta = false;
    const OPTIONS = array(
        'sav_contact_form_settings' => 'hmdia_registration_contact_form_settings',
        'sav_emergency_reset_at' => 'hmdia_registration_emergency_reset_at',
        'sav_form_design_templates' => 'hmdia_registration_form_design_templates',
        'sav_form_submissions_db_version' => 'hmdia_registration_form_submissions_db_version',
        'sav_license_state' => 'hmdia_registration_license_state',
        'sav_migrated_1_9_113' => 'hmdia_registration_migrated_1_9_113',
        'sav_migrated_1_9_120' => 'hmdia_registration_migrated_1_9_120',
        'sav_migrated_1_9_121' => 'hmdia_registration_migrated_1_9_121',
        'sav_migrated_1_9_123' => 'hmdia_registration_migrated_1_9_123',
        'sav_migrated_1_9_145' => 'hmdia_registration_migrated_1_9_145',
        'sav_migrated_1_9_146' => 'hmdia_registration_migrated_1_9_146',
        'sav_migrated_1_9_164' => 'hmdia_registration_migrated_1_9_164',
        'sav_migrated_1_9_166' => 'hmdia_registration_migrated_1_9_166',
        'sav_migrated_1_9_167' => 'hmdia_registration_migrated_1_9_167',
        'sav_migrated_1_9_171' => 'hmdia_registration_migrated_1_9_171',
        'sav_migrated_1_9_172' => 'hmdia_registration_migrated_1_9_172',
        'sav_migrated_1_9_178' => 'hmdia_registration_migrated_1_9_178',
        'sav_migrated_1_9_207' => 'hmdia_registration_migrated_1_9_207',
        'sav_migrated_1_9_266' => 'hmdia_registration_migrated_1_9_266',
        'sav_migrated_1_9_267' => 'hmdia_registration_migrated_1_9_267',
        'sav_migrated_1_9_272' => 'hmdia_registration_migrated_1_9_272',
        'sav_migrated_1_9_299' => 'hmdia_registration_migrated_1_9_299',
        'sav_migrated_1_9_303' => 'hmdia_registration_migrated_1_9_303',
        'sav_migrated_1_9_309' => 'hmdia_registration_migrated_1_9_309',
        'sav_migrated_1_9_312' => 'hmdia_registration_migrated_1_9_312',
        'sav_migrated_1_9_319' => 'hmdia_registration_migrated_1_9_319',
        'sav_migrated_1_9_322' => 'hmdia_registration_migrated_1_9_322',
        'sav_migrated_1_9_323' => 'hmdia_registration_migrated_1_9_323',
        'sav_migrated_1_9_327' => 'hmdia_registration_migrated_1_9_327',
        'sav_migrated_1_9_339' => 'hmdia_registration_migrated_1_9_339',
        'sav_migrated_1_9_374' => 'hmdia_registration_migrated_1_9_374',
        'sav_migrated_1_9_91' => 'hmdia_registration_migrated_1_9_91',
        'sav_migrated_1_9_92' => 'hmdia_registration_migrated_1_9_92',
        'sav_migrated_1_9_93' => 'hmdia_registration_migrated_1_9_93',
        'sav_page_assignment_repair_2056' => 'hmdia_registration_page_assignment_repair_2056',
        'sav_schema_version' => 'hmdia_registration_schema_version',
        'sav_secrets_migration_20043' => 'hmdia_registration_secrets_migration_20043',
        'sav_settings' => 'hmdia_registration_settings',
        'sav_setup_wizard_pending' => 'hmdia_registration_setup_wizard_pending',
        'sav_setup_wizard_status' => 'hmdia_registration_setup_wizard_status',
        'sav_site_access_activation_pending' => 'hmdia_registration_site_access_activation_pending',
        'sav_uninstall_cleanup_enabled' => 'hmdia_registration_uninstall_cleanup_enabled',
        'sav_uninstall_pages_enabled' => 'hmdia_registration_uninstall_pages_enabled',
    );
    const META = array(
        '_sav_created_auth_page' => '_hmdia_registration_created_auth_page',
        '_sav_default_auth_page' => '_hmdia_registration_default_auth_page',
        '_sav_pending_registration_upload' => '_hmdia_registration_pending_registration_upload',
        '_sav_private_archives' => '_hmdia_registration_private_archives',
        '_sav_private_cleanup_pending' => '_hmdia_registration_private_cleanup_pending',
        '_sav_private_file' => '_hmdia_registration_private_file',
        '_sav_private_legacy_metadata' => '_hmdia_registration_private_legacy_metadata',
        '_sav_registration_user_id' => '_hmdia_registration_registration_user_id',
        'sav_email_verified' => 'hmdia_registration_email_verified',
        'sav_last_activity' => 'hmdia_registration_last_activity',
        'sav_last_login' => 'hmdia_registration_last_login',
        'sav_passwordless_account' => 'hmdia_registration_passwordless_account',
        'sav_pending_email_change_key' => 'hmdia_registration_pending_email_change_key',
        'sav_phone' => 'hmdia_registration_phone',
        'sav_phone_country' => 'hmdia_registration_phone_country',
        'sav_reg_field_' => 'hmdia_registration_reg_field_',
        'sav_registration_approval_status' => 'hmdia_registration_registration_approval_status',
        'sav_registration_custom_fields' => 'hmdia_registration_registration_custom_fields',
        'sav_registration_fields_snapshot' => 'hmdia_registration_registration_fields_snapshot',
        'sav_registration_pending_notified' => 'hmdia_registration_registration_pending_notified',
        'sav_registration_pending_notify_lock' => 'hmdia_registration_registration_pending_notify_lock',
        'sav_registration_pending_user_notified' => 'hmdia_registration_registration_pending_user_notified',
        'sav_terms_accepted_at' => 'hmdia_registration_terms_accepted_at',
        'sav_terms_url' => 'hmdia_registration_terms_url',
    );
    const REQUESTS = array(
        'sav_account_logout_others' => 'hmdia_registration_account_logout_others',
        'sav_account_password_change' => 'hmdia_registration_account_password_change',
        'sav_account_preview' => 'hmdia_registration_account_preview',
        'sav_account_profile_update' => 'hmdia_registration_account_profile_update',
        'sav_check_page_status' => 'hmdia_registration_check_page_status',
        'sav_contact_submit' => 'hmdia_registration_contact_submit',
        'sav_create_missing_pages' => 'hmdia_registration_create_missing_pages',
        'sav_email_preview' => 'hmdia_registration_email_preview',
        'sav_emergency_reset' => 'hmdia_registration_emergency_reset',
        'sav_export_diagnostics' => 'hmdia_registration_export_diagnostics',
        'sav_export_form_submissions' => 'hmdia_registration_export_form_submissions',
        'sav_form_preview' => 'hmdia_registration_form_preview',
        'sav_form_submission_action' => 'hmdia_registration_form_submission_action',
        'sav_login_start' => 'hmdia_registration_login_start',
        'sav_register_start' => 'hmdia_registration_register_start',
        'sav_registration_decision' => 'hmdia_registration_registration_decision',
        'sav_registration_pending_notify_async' => 'hmdia_registration_registration_pending_notify_async',
        'sav_resend_code' => 'hmdia_registration_resend_code',
        'sav_reset_request' => 'hmdia_registration_reset_request',
        'sav_reset_submit' => 'hmdia_registration_reset_submit',
        'sav_save_settings' => 'hmdia_registration_save_settings',
        'sav_send_test_email' => 'hmdia_registration_send_test_email',
        'sav_sensitive_auth_begin' => 'hmdia_registration_sensitive_auth_begin',
        'sav_sensitive_auth_confirm' => 'hmdia_registration_sensitive_auth_confirm',
        'sav_set_uninstall_cleanup' => 'hmdia_registration_set_uninstall_cleanup',
        'sav_setup_wizard_create_pages' => 'hmdia_registration_setup_wizard_create_pages',
        'sav_setup_wizard_save' => 'hmdia_registration_setup_wizard_save',
        'sav_setup_wizard_skip' => 'hmdia_registration_setup_wizard_skip',
        'sav_test_captcha' => 'hmdia_registration_test_captcha',
        'sav_test_sms' => 'hmdia_registration_test_sms',
        'sav_user_delete' => 'hmdia_registration_user_delete',
        'sav_user_details' => 'hmdia_registration_user_details',
        'sav_user_password_reset' => 'hmdia_registration_user_password_reset',
        'sav_user_registration_decision' => 'hmdia_registration_user_registration_decision',
        'sav_user_update' => 'hmdia_registration_user_update',
        'sav_verify_code' => 'hmdia_registration_verify_code',
        'sav_verify_status' => 'hmdia_registration_verify_status',
    );
    const SHORTCODES = array(
        'sav_account' => 'hmdia_registration_account',
        'sav_account_password' => 'hmdia_registration_account_password',
        'sav_account_profile' => 'hmdia_registration_account_profile',
        'sav_account_security' => 'hmdia_registration_account_security',
        'sav_account_sessions' => 'hmdia_registration_account_sessions',
        'sav_auth' => 'hmdia_registration_auth',
        'sav_login' => 'hmdia_registration_login',
        'sav_logout' => 'hmdia_registration_logout',
        'sav_register' => 'hmdia_registration_register',
        'sav_reset_password' => 'hmdia_registration_reset_password',
    );
    const TRANSIENTS = array(
        'sav_form_submissions_cleanup_lock' => 'hmdia_registration_form_submissions_cleanup_lock',
        'sav_pending_notify_token_' => 'hmdia_registration_pending_notify_token_',
        'sav_reset_session_' => 'hmdia_registration_reset_session_',
        'sav_email_change_' => 'hmdia_registration_email_change_',
        'sav_recent_auth_' => 'hmdia_registration_recent_auth_',
        'sav_otp_done_' => 'hmdia_registration_otp_done_',
        'sav_flow_' => 'hmdia_registration_flow_',
        'sav_otp_' => 'hmdia_registration_otp_',
        'sav_rl2_' => 'hmdia_registration_rl2_',
    );
    const CRON = array(
        'sav_cleanup_pending_registration_upload' => 'hmdia_registration_cleanup_pending_registration_upload',
        'sav_registration_pending_notify' => 'hmdia_registration_registration_pending_notify',
    );

    public static function bootstrap( $migrate = true ) {
        if ( self::$booted ) { return; }
        self::$booted = true;

        // Legacy names are accepted only as input/migration data. New runtime
        // registrations, hooks and saved data use the HMDIA prefix exclusively.
        self::rewrite_legacy_request_action();
        if ( $migrate ) {
            self::migrate_options();
            self::migrate_cron_events();
            add_action( 'switch_blog', array( __CLASS__, 'migrate_options' ) );
        }

        foreach ( array( 'user', 'post' ) as $type ) {
            add_filter( 'get_' . $type . '_metadata', static function ( $value, $id, $key, $single ) use ( $type ) {
                return self::meta_read( $value, $type, $id, $key, $single );
            }, 10, 4 );
            add_filter( 'add_' . $type . '_metadata', static function ( $value, $id, $key, $data, $unique ) use ( $type ) {
                if ( null !== $value || self::$syncing || ! $unique ) { return $value; }
                $other = self::other_meta_key( $key );
                return $other && metadata_exists( $type, $id, $other ) ? false : $value;
            }, 10, 5 );
            add_filter( 'delete_' . $type . '_metadata', static function ( $value, $id, $key, $data, $all ) use ( $type ) {
                if ( null !== $value || self::$syncing ) { return $value; }
                $other = self::other_meta_key( $key );
                if ( ! $other ) { return $value; }
                // Remove the alias even if only a legacy row exists. Let WordPress
                // perform the requested deletion and retain its usual return value.
                self::$syncing = true;
                try { $removed = delete_metadata( $type, $id, $other, wp_slash( $data ), $all ); }
                finally { self::$syncing = false; }
                self::$reading_meta = true;
                try { $exists = metadata_exists( $type, $id, $key ); }
                finally { self::$reading_meta = false; }
                return ! $all && ! $exists && $removed ? true : $value;
            }, 10, 5 );
            foreach ( array( 'added', 'updated' ) as $event ) {
                add_action( $event . '_' . $type . '_meta', static function ( $mid, $id, $key, $data ) use ( $type ) {
                    self::meta_written( $type, $id, $key, $data );
                }, 10, 4 );
            }
        }

        // Preserve old shortcode text on existing pages without registering the
        // historical unprefixed shortcode names as new global declarations.
        add_filter( 'the_content', array( __CLASS__, 'rewrite_legacy_shortcodes' ), 8 );
        add_filter( 'widget_text_content', array( __CLASS__, 'rewrite_legacy_shortcodes' ), 8 );
    }

    /**
     * Translate a known pre-2.0 AJAX/admin-post action before WordPress chooses
     * its dynamic hook. This keeps old cached forms working without registering
     * any unprefixed wp_ajax_/admin_post_ hooks.
     */
    private static function rewrite_legacy_request_action() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Dispatch-name compatibility only; exact allowlist mapping below cannot authorize the destination handler, whose nonce/capability checks still run.
        if ( ! isset( $_REQUEST['action'] ) || ! is_scalar( $_REQUEST['action'] ) ) {
            return;
        }
        $raw = wp_unslash( (string) $_REQUEST['action'] );
        if ( strlen( $raw ) > 128 ) {
            return;
        }
        $legacy = sanitize_key( $raw );
        if ( ! hash_equals( $raw, $legacy ) || ! isset( self::REQUESTS[ $legacy ] ) ) {
            return;
        }
        $current = self::REQUESTS[ $legacy ];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the fixed action selector is rewritten before core dispatch; no request is processed here.
        $_REQUEST['action'] = $current;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Same fixed selector rewrite for the original transport.
        if ( isset( $_POST['action'] ) ) { $_POST['action'] = $current; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same fixed selector rewrite for the original transport.
        if ( isset( $_GET['action'] ) ) { $_GET['action'] = $current; }
    }

    /** Move queued legacy Core cron events to the current prefixed hook once. */
    private static function migrate_cron_events() {
        if ( get_option( 'hmdia_registration_prefix_cron_migrated', false ) ) {
            return;
        }
        if ( ! function_exists( '_get_cron_array' ) || ! function_exists( 'wp_unschedule_event' ) ) {
            return;
        }
        $cron      = (array) _get_cron_array();
        $schedules = function_exists( 'wp_get_schedules' ) ? wp_get_schedules() : array();
        foreach ( $cron as $timestamp => $hooks ) {
            foreach ( self::CRON as $legacy => $current ) {
                if ( empty( $hooks[ $legacy ] ) || ! is_array( $hooks[ $legacy ] ) ) {
                    continue;
                }
                foreach ( $hooks[ $legacy ] as $event ) {
                    $args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
                    if ( ! wp_next_scheduled( $current, $args ) ) {
                        $when = max( time() + 1, (int) $timestamp );
                        $recurrence = isset( $event['schedule'] ) ? sanitize_key( (string) $event['schedule'] ) : '';
                        if ( $recurrence && isset( $schedules[ $recurrence ] ) ) {
                            wp_schedule_event( $when, $recurrence, $current, $args );
                        } else {
                            wp_schedule_single_event( $when, $current, $args );
                        }
                    }
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- One-time removal of a fixed historical HMDIA cron name; no new unprefixed event is registered.
                    wp_unschedule_event( (int) $timestamp, $legacy, $args );
                }
            }
        }
        update_option( 'hmdia_registration_prefix_cron_migrated', 1, false );
    }

    private static function other_key( $key, $map ) {
        if ( isset( $map[ $key ] ) ) { return $map[ $key ]; }
        $old = array_search( $key, $map, true );
        return false === $old ? '' : $old;
    }

    public static function migrate_options() {
        // Site creation can switch blogs before tables or initial options are ready.
        if ( is_multisite() && ( wp_installing() || doing_action( 'wp_insert_site' ) || doing_action( 'wp_initialize_site' ) ) ) {
            return;
        }

        // Versioned so newly discovered historical keys can be imported by a
        // later release without reintroducing legacy writes.
        if ( (int) get_option( 'hmdia_registration_prefix_options_migration_version', 0 ) >= 2 ) { return; }

        // WordPress switches to a new site before creating its tables.
        if ( is_multisite() && ! wp_is_site_initialized( get_current_blog_id() ) ) {
            return;
        }

        $missing = new stdClass();
        $ok = true;
        self::$syncing = true;
        try {
            foreach ( self::OPTIONS as $old => $current ) {
                $legacy = get_option( $old, $missing );
                if ( $missing === $legacy || $missing !== get_option( $current, $missing ) ) { continue; }
                if ( ! add_option( $current, $legacy, '', false ) && $missing === get_option( $current, $missing ) ) { $ok = false; }
            }
            if ( $ok ) {
                update_option( 'hmdia_registration_prefix_options_migrated', 1, false );
                update_option( 'hmdia_registration_prefix_options_migration_version', 2, false );
            }
        } finally { self::$syncing = false; }
    }

    public static function canonical_meta_key( $key ) {
        if ( isset( self::META[ $key ] ) ) { return self::META[ $key ]; }
        return 0 === strpos( $key, 'sav_reg_field_' ) ? 'hmdia_registration_reg_field_' . substr( $key, 14 ) : $key;
    }

    private static function other_meta_key( $key ) {
        $other = self::other_key( $key, self::META );
        if ( $other ) { return $other; }
        foreach ( array( 'sav_reg_field_' => 'hmdia_registration_reg_field_' ) as $old => $current ) {
            if ( 0 === strpos( $key, $old ) ) { return $current . substr( $key, strlen( $old ) ); }
            if ( 0 === strpos( $key, $current ) ) { return $old . substr( $key, strlen( $current ) ); }
        }
        return '';
    }
    private static function meta_read( $value, $type, $id, $key, $single ) {
        if ( null !== $value || self::$reading_meta || self::$syncing ) { return $value; }
        $other = self::other_meta_key( $key );
        if ( ! $other ) { return $value; }
        self::$reading_meta = true;
        try {
            if ( metadata_exists( $type, $id, $key ) || ! metadata_exists( $type, $id, $other ) ) { return $value; }
            return get_metadata( $type, $id, $other, false );
        } finally { self::$reading_meta = false; }
    }
    private static function meta_written( $type, $id, $key, $data ) {
        if ( self::$syncing ) { return; }

        // Accept writes made through a historical key only long enough to move
        // the value into the current HMDIA-prefixed key. Canonical writes never
        // recreate legacy sav_* metadata, so new runtime data stays prefixed.
        $canonical = self::canonical_meta_key( $key );
        if ( $canonical === $key ) { return; }

        self::$syncing = true;
        try { update_metadata( $type, $id, $canonical, wp_slash( $data ) ); }
        finally { self::$syncing = false; }
    }
    public static function meta_query( $query ) {
        if ( ! is_array( $query ) ) { return $query; }
        if ( isset( $query['key'] ) && is_string( $query['key'] ) ) {
            $other = self::other_meta_key( $query['key'] );
            if ( ! $other ) { return $query; }
            $alias = $query;
            $alias['key'] = $other;
            return array( 'relation' => isset( $query['compare'] ) && 'NOT EXISTS' === strtoupper( $query['compare'] ) ? 'AND' : 'OR', $query, $alias );
        }
        foreach ( $query as $key => $clause ) {
            if ( is_array( $clause ) ) { $query[ $key ] = self::meta_query( $clause ); }
        }
        return $query;
    }
    public static function get_posts( $args = null ) {
        if ( is_array( $args ) ) {
            if ( ! empty( $args['meta_key'] ) && self::other_meta_key( $args['meta_key'] ) ) {
                $clause = array( 'key' => $args['meta_key'] );
                foreach ( array( 'value', 'compare', 'type' ) as $part ) {
                    if ( isset( $args[ 'meta_' . $part ] ) ) { $clause[ $part ] = $args[ 'meta_' . $part ]; unset( $args[ 'meta_' . $part ] ); }
                }
                unset( $args['meta_key'] );
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Preserve bounded Core metadata lookups across historical and current keys; WordPress handles query caching.
                $args['meta_query'] = array( 'relation' => 'AND', isset( $args['meta_query'] ) ? $args['meta_query'] : array(), $clause );
            }
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Preserve existing metadata constraints across the two known names.
            if ( isset( $args['meta_query'] ) ) { $args['meta_query'] = self::meta_query( $args['meta_query'] ); }
        }
        return get_posts( $args );
    }

    public static function canonical_transient( $key ) {
        foreach ( self::TRANSIENTS as $old => $current ) {
            if ( 0 === strpos( $key, $old ) ) { return $current . substr( $key, strlen( $old ) ); }
        }
        return $key;
    }

    private static function legacy_transient( $key ) {
        foreach ( self::TRANSIENTS as $old => $current ) {
            if ( 0 === strpos( $key, $current ) ) { return $old . substr( $key, strlen( $current ) ); }
        }
        return '';
    }
    public static function get_transient( $key ) {
        $key = self::canonical_transient( $key );
        $value = get_transient( $key );
        $old = self::legacy_transient( $key );
        return false === $value && $old ? get_transient( $old ) : $value;
    }
    public static function set_transient( $key, $value, $expiration = 0 ) {
        $key = self::canonical_transient( $key );
        $result = set_transient( $key, $value, $expiration );
        $old = self::legacy_transient( $key );
        if ( $result && $old ) { delete_transient( $old ); }
        return $result;
    }
    public static function delete_transient( $key ) {
        $key = self::canonical_transient( $key );
        $result = delete_transient( $key );
        $old = self::legacy_transient( $key );
        $legacy = $old ? delete_transient( $old ) : false;
        return $result || $legacy;
    }

    /**
     * Validate and consume a stored bearer secret before its authorized action.
     *
     * The callback must return true and must not exit or perform the action.
     * A successful delete is required even if a worker cached an earlier read.
     * Canonical and legacy storage share the same lock and are both removed.
     *
     * @param string   $key      Transient key.
     * @param callable $validate Purpose and payload validation callback.
     * @return mixed|WP_Error Stored value on success; an error otherwise.
     */
    public static function consume_transient( $key, $validate ) {
        $key = self::canonical_transient( $key );
        return HMDIA_Registration_Security::with_lock(
            'consume_transient|' . $key,
            static function () use ( $key, $validate ) {
                $value = self::get_transient( $key );
                if ( false === $value || ! is_callable( $validate ) || true !== call_user_func( $validate, $value ) ) {
                    return new WP_Error( 'hmdia_registration_invalid_link', __( 'This verification link is invalid or has expired.', 'hmdia-login-registration' ) );
                }
                if ( ! self::delete_transient( $key ) || false !== self::get_transient( $key ) ) {
                    return new WP_Error( 'hmdia_registration_link_consumed', __( 'This verification link is no longer available. Please request a new link.', 'hmdia-login-registration' ) );
                }
                return $value;
            }
        );
    }

    public static function get_option( $key, $default = false ) {
        $missing = new stdClass();
        $value = get_option( $key, $missing );
        $other = self::other_key( $key, self::OPTIONS );
        return $missing === $value ? ( $other ? get_option( $other, $default ) : $default ) : $value;
    }

    public static function form_submissions_table() {
        global $wpdb;
        static $tables = array();
        if ( ! isset( $tables[ $wpdb->prefix ] ) ) {
            $legacy = $wpdb->prefix . 'sav_form_submissions';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-cached legacy table discovery preserves existing submissions without a destructive table rename.
            $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $legacy ) ) );
            $tables[ $wpdb->prefix ] = $legacy === $exists ? $legacy : $wpdb->prefix . 'hmdia_registration_form_submissions';
        }
        return $tables[ $wpdb->prefix ];
    }

    public static function legacy_lock_scope( $name ) {
        return str_replace( array_values( self::TRANSIENTS ), array_keys( self::TRANSIENTS ), (string) $name );
    }

    public static function canonical_shortcode( $tag ) {
        if ( isset( self::SHORTCODES[ $tag ] ) ) {
            return self::SHORTCODES[ $tag ];
        }
        if ( 0 === strpos( $tag, 'hmdia_' ) ) {
            $long_tag = 'hmdia_registration_' . substr( $tag, strlen( 'hmdia_' ) );
            if ( in_array( $long_tag, self::SHORTCODES, true ) ) {
                return $long_tag;
            }
        }
        return $tag;
    }

    public static function shortcode_names( $tag ) {
        $tag = self::canonical_shortcode( $tag );
        $legacy = self::other_key( $tag, self::SHORTCODES );
        return $legacy ? array( $tag, 'hmdia_' . substr( $tag, strlen( 'hmdia_registration_' ) ), $legacy ) : array( $tag );
    }

    public static function add_shortcode( $tag, $callback ) {
        $names = self::shortcode_names( $tag );
        add_shortcode( $names[0], $callback );
        if ( isset( $names[1] ) ) {
            add_shortcode( $names[1], $callback );
        }
    }

    public static function rewrite_legacy_shortcodes( $content ) {
        if ( ! is_string( $content ) || false === strpos( $content, '[sav_' ) ) {
            return $content;
        }
        foreach ( self::SHORTCODES as $legacy => $current ) {
            $content = str_replace( array( '[' . $legacy, '[/' . $legacy ), array( '[' . $current, '[/' . $current ), $content );
        }
        return $content;
    }
    public static function has_shortcode( $content, $tag ) {
        foreach ( self::shortcode_names( $tag ) as $name ) {
            if ( has_shortcode( $content, $name ) ) {
                return true;
            }
        }
        return false;
    }

    public static function wp_next_scheduled( $hook, $args = array() ) {
        return wp_next_scheduled( $hook, $args );
    }
    public static function wp_clear_scheduled_hook( $hook, $args = array(), $wp_error = false ) {
        return wp_clear_scheduled_hook( $hook, $args, $wp_error );
    }
    public static function wp_unschedule_event( $time, $hook, $args = array(), $wp_error = false ) {
        return wp_unschedule_event( $time, $hook, $args, $wp_error );
    }
    public static function _get_cron_array() {
        return _get_cron_array();
    }

}
