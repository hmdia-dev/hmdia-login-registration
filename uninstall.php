<?php
/**
 * Optional HMDIA Login & Registration data cleanup.
 *
 * @package SecureAccessVerification
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}
require_once __DIR__ . '/includes/class-hmdia-registration-compatibility.php';
HMDIA_Registration_Compatibility::bootstrap( false );
require_once __DIR__ . '/includes/class-sav-profile-image.php';

/**
 * Remove site-scoped HMDIA options and transients when that site opted in.
 */
function hmdia_login_uninstall_cleanup_site() {
    global $wpdb;

    // Core-owned scheduled work must not survive plugin removal, even when the
    // site chooses to preserve HMDIA settings and user data. Do not clear the
    // legacy sav_activity_cleanup hook here; cleanup scheduling belongs to Security.
    HMDIA_Registration_Compatibility::wp_clear_scheduled_hook( 'hmdia_rate_limit_cleanup' );
    HMDIA_Registration_Compatibility::wp_clear_scheduled_hook( 'hmdia_registration_contact_upload_cleanup' );
    HMDIA_Registration_Profile_Image::deactivate();

    // Pending-registration notifications are single events with a user ID in
    // their arguments, so HMDIA_Registration_Compatibility::wp_clear_scheduled_hook() without the exact args is
    // not enough to reliably remove every queued notification.
    if ( function_exists( '_get_cron_array' ) && function_exists( 'wp_unschedule_event' ) ) {
        foreach ( (array) HMDIA_Registration_Compatibility::_get_cron_array() as $timestamp => $hooks ) {
            foreach ( array( 'hmdia_registration_registration_pending_notify', 'hmdia_registration_cleanup_pending_registration_upload', 'hmdia_registration_contact_upload_cleanup', 'hmdia_registration_retry_deleted_user_files' ) as $hook_name ) {
                if ( empty( $hooks[ $hook_name ] ) || ! is_array( $hooks[ $hook_name ] ) ) {
                    continue;
                }
                foreach ( $hooks[ $hook_name ] as $event ) {
                    $args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
                    if ( 'hmdia_registration_cleanup_pending_registration_upload' === $hook_name && ! empty( $args[0] ) && get_post_meta( absint( $args[0] ), '_hmdia_registration_pending_registration_upload', true ) ) {
                        wp_delete_attachment( absint( $args[0] ), true );
                    }
                    HMDIA_Registration_Compatibility::wp_unschedule_event( (int) $timestamp, $hook_name, $args );
                }
            }
        }
    }
    // Keep the uninstall decision in a tiny standalone option as well as
    // sav_settings. The standalone flag is saved immediately when the toggle
    // changes, so deleting the plugin cannot race with an unsaved Settings form.
    // Fall back to sav_settings for upgrades from releases before 1.9.403.
    $cleanup_flag = HMDIA_Registration_Compatibility::get_option( 'hmdia_registration_uninstall_cleanup_enabled', null );
    if ( null === $cleanup_flag || false === $cleanup_flag ) {
        $settings     = HMDIA_Registration_Compatibility::get_option( 'hmdia_registration_settings', array() );
        $cleanup_flag = is_array( $settings ) && ! empty( $settings['uninstall_cleanup'] ) ? '1' : '0';
    }
    if ( '1' !== (string) $cleanup_flag ) {
        return false;
    }

    HMDIA_Registration_Profile_Image::cleanup_owned();

    require_once __DIR__ . '/includes/class-sav-form-flows.php';
    HMDIA_Registration_Form_Flows::remove_registration_settings();

    require_once __DIR__ . '/includes/class-hmdia-registration-forms.php';
    foreach ( array( 'form_id', 'method' ) as $field ) {
        delete_metadata( 'user', 0, HMDIA_Registration_Forms::meta_key( $field ), '', true );
    }

    // Column preferences are stored as a separate user option for each site.
    delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'hmdia_registration_submission_columns', '', true );

    $contact_form_ids = get_posts( array(
        'post_type' => 'hmdia_contact_form', 'post_status' => 'draft', 'fields' => 'ids',
        'numberposts' => -1, 'meta_key' => '_hmdia_contact_form_settings',
    ) );
    foreach ( $contact_form_ids as $contact_form_id ) {
        wp_delete_post( absint( $contact_form_id ), true );
    }

    // Remove only private attachments explicitly created by Contact uploads.
    // Preserve unrelated media and registration uploads, including on multisite.
    do {
        $contact_upload_ids = get_posts( array(
            'post_type' => 'attachment', 'post_status' => array_values( get_post_stati() ), 'fields' => 'ids',
            'posts_per_page' => 100, 'meta_key' => '_hmdia_registration_contact_upload', 'meta_value' => '1',
        ) );
        $contact_upload_deleted = 0;
        foreach ( $contact_upload_ids as $contact_upload_id ) {
            if ( wp_delete_attachment( absint( $contact_upload_id ), true ) ) {
                ++$contact_upload_deleted;
            }
        }
    } while ( 100 === count( $contact_upload_ids ) && $contact_upload_deleted );

    // Page cleanup is a separate, default-off opt-in. Do this before deleting
    // options, and never infer creation ownership from the legacy usage marker.
    $pages_flag = HMDIA_Registration_Compatibility::get_option( 'hmdia_registration_uninstall_pages_enabled', null );
    if ( null === $pages_flag || false === $pages_flag ) {
        $settings   = HMDIA_Registration_Compatibility::get_option( 'hmdia_registration_settings', array() );
        $pages_flag = is_array( $settings ) && ! empty( $settings['uninstall_pages'] ) ? '1' : '0';
    }
    if ( '1' === (string) $pages_flag ) {
        require_once __DIR__ . '/includes/class-sav-auth-pages.php';
        HMDIA_Registration_Auth_Pages::trash_created_pages();
    }

    delete_option( 'hmdia_secret_encryption_error' );
    delete_option( 'hmdia_security_proxy' );

    // Remove only legacy options that are explicitly known to belong to Core.
    // Never wildcard-delete the historical `sav_` prefix: it is too short to
    // prove ownership and another plugin could legitimately use the same prefix.
    foreach ( array_keys( HMDIA_Registration_Compatibility::OPTIONS ) as $legacy_option ) {
        delete_option( $legacy_option );
    }

    // Current option/transient prefixes are fully HMDIA-namespaced and owned by
    // this plugin. Rate-limit rows are also Core-owned and use the HMDIA prefix.
    $patterns = array(
        $wpdb->esc_like( 'hmdia_rl_' ) . '%',
        $wpdb->esc_like( 'hmdia_registration_' ) . '%',
        $wpdb->esc_like( '_transient_hmdia_registration_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_hmdia_registration_' ) . '%',
    );
    foreach ( $patterns as $pattern ) {
        $names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        foreach ( (array) $names as $name ) {
            delete_option( $name );
        }
    }

    // Legacy transient names are cleaned only from the explicit compatibility
    // allowlist. Fixed transient names are deleted directly; dynamic historical
    // prefixes are queried narrowly rather than matching all `sav_*` transients.
    foreach ( array_keys( HMDIA_Registration_Compatibility::TRANSIENTS ) as $legacy_transient ) {
        if ( '_' !== substr( $legacy_transient, -1 ) ) {
            delete_transient( $legacy_transient );
            continue;
        }
        foreach ( array( '_transient_', '_transient_timeout_' ) as $transient_prefix ) {
            $pattern = $wpdb->esc_like( $transient_prefix . $legacy_transient ) . '%';
            $names   = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            foreach ( (array) $names as $name ) {
                delete_option( $name );
            }
        }
    }

    // Temporary Login Access storage belongs to the optional Pro add-on. Core
    // uninstall must not delete Pro-created users or drop Pro-owned tables.
    $form_submissions_table = HMDIA_Registration_Compatibility::form_submissions_table();
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $form_submissions_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Opt-in uninstall schema cleanup requires direct SQL; application row caching does not apply to dropping plugin tables.
    return true;
}

$hmdia_login_site_ids        = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( get_current_blog_id() );
$hmdia_login_cleanup_site_ids = array();
foreach ( $hmdia_login_site_ids as $hmdia_login_site_id ) {
    if ( is_multisite() ) {
        switch_to_blog( absint( $hmdia_login_site_id ) );
    }
    if ( hmdia_login_uninstall_cleanup_site() ) {
        $hmdia_login_cleanup_site_ids[] = absint( $hmdia_login_site_id );
    }
    if ( is_multisite() ) {
        restore_current_blog();
    }
}

// User meta is shared across a multisite network. Delete it only when every site
// opted into cleanup; otherwise preserve it for the sites that chose retention.
if ( $hmdia_login_cleanup_site_ids && ( ! is_multisite() || count( $hmdia_login_cleanup_site_ids ) === count( $hmdia_login_site_ids ) ) ) {
    global $wpdb;

    // Delete only legacy user-meta keys explicitly owned by Core. The compatibility
    // map also contains post-meta aliases, so ignore underscore-prefixed entries
    // here. Dynamic registration fields are the sole legacy user-meta prefix.
    foreach ( array_keys( HMDIA_Registration_Compatibility::META ) as $hmdia_login_legacy_meta_key ) {
        if ( 0 === strpos( $hmdia_login_legacy_meta_key, '_' ) || 'sav_reg_field_' === $hmdia_login_legacy_meta_key ) {
            continue;
        }
        delete_metadata( 'user', 0, $hmdia_login_legacy_meta_key, '', true );
    }

    $hmdia_login_legacy_reg_field_pattern = $wpdb->esc_like( 'sav_reg_field_' ) . '%';
    $hmdia_login_legacy_reg_field_keys    = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $hmdia_login_legacy_reg_field_pattern ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    foreach ( (array) $hmdia_login_legacy_reg_field_keys as $hmdia_login_legacy_reg_field_key ) {
        delete_metadata( 'user', 0, $hmdia_login_legacy_reg_field_key, '', true );
    }

    // Short names share the hmdia_ prefix with add-ons. Remove only rows created by Core.
    require_once __DIR__ . '/includes/class-sav-field-keys.php';
    require_once __DIR__ . '/includes/class-hmdia-registration-field-storage.php';
    HMDIA_Registration_Field_Storage::uninstall();

    // Current metadata is fully HMDIA-namespaced and belongs to Core.
    $hmdia_login_current_meta_pattern = $wpdb->esc_like( 'hmdia_registration_' ) . '%';
    $hmdia_login_current_meta_keys    = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $hmdia_login_current_meta_pattern ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    foreach ( (array) $hmdia_login_current_meta_keys as $hmdia_login_current_meta_key ) {
        delete_metadata( 'user', 0, $hmdia_login_current_meta_key, '', true );
    }
}
