<?php
/**
 * Plugin Name: HMDIA Login & Registration
 * Description: Custom login, registration and account pages with email OTP and Magic Link sign-in and registration verification, spam protection, redirects and email customization. Extend with HMDIA Pro for advanced authentication and security.
 * Version: 2.4.2
 * Author: HMDIA
 * Text Domain: hmdia-login-registration
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Safe one-time directory migration.
 *
 * WordPress treats `site-access/site-access.php` as a different plugin from the
 * previous `secure-access-verification/secure-access-verification.php` path. If
 * the previous copy is still active during activation, it has already loaded
 * the Core classes for this request. Deactivate that legacy copy silently and
 * let WordPress finish activating this neutral package. Activation work is
 * completed on the next request when only this copy is loaded.
 */
if ( defined( 'HMDIA_REGISTRATION_FILE' ) || defined( 'SAV_FILE' ) ) {
    $hmdia_login_loaded_file  = defined( 'HMDIA_REGISTRATION_FILE' ) ? (string) HMDIA_REGISTRATION_FILE : (string) SAV_FILE;
    $hmdia_login_current_file = __FILE__;
    $hmdia_login_normalize    = static function ( $path ) {
        $path = (string) $path;
        return function_exists( 'wp_normalize_path' ) ? wp_normalize_path( $path ) : str_replace( '\\', '/', $path );
    };

    if ( $hmdia_login_loaded_file && $hmdia_login_normalize( $hmdia_login_loaded_file ) !== $hmdia_login_normalize( $hmdia_login_current_file ) ) {
        if ( function_exists( 'plugin_basename' ) && function_exists( 'deactivate_plugins' ) ) {
            $hmdia_login_legacy_plugin = plugin_basename( $hmdia_login_loaded_file );
            $hmdia_login_network_wide  = function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $hmdia_login_legacy_plugin );
            deactivate_plugins( $hmdia_login_legacy_plugin, true, $hmdia_login_network_wide );
        }

        if ( function_exists( 'update_option' ) ) {
            update_option( 'hmdia_registration_site_access_activation_pending', '1', false );
        }
        return;
    }
}

// A new installation waits while the site has too little memory to load it.
$hmdia_login_memory = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
if ( $hmdia_login_memory > 0 && $hmdia_login_memory < 48 * MB_IN_BYTES && ! filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ) && get_option( 'hmdia_registration_memory_guard' ) ) {
    add_action( 'admin_notices', static function () use ( $hmdia_login_memory ) {
        if ( current_user_can( 'activate_plugins' ) ) {
            /* translators: %s: PHP memory limit, for example 40 MB. */
            $message = sprintf( __( 'HMDIA Login & Registration is waiting because this site has only %s of PHP memory. Ask your host to raise the limit to at least 64 MB. The plugin then starts by itself.', 'hmdia-login-registration' ), size_format( $hmdia_login_memory ) );
            echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
        }
    } );
    // The setup and settings screens are not registered yet. Show the notice instead.
    add_action( 'admin_menu', static function () {
        $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( 0 === strpos( $page, 'hmdia-registration' ) && ! wp_doing_ajax() ) {
            wp_safe_redirect( admin_url( 'plugins.php' ) );
            exit;
        }
    } );
    return;
}
unset( $hmdia_login_memory );

define( 'HMDIA_REGISTRATION_VERSION', '2.4.2' );
define( 'HMDIA_REGISTRATION_WOO_ACCOUNT_NAV_API_VERSION', 1 );
define( 'HMDIA_REGISTRATION_FILE', __FILE__ );
define( 'HMDIA_REGISTRATION_DIR', plugin_dir_path( __FILE__ ) );
define( 'HMDIA_REGISTRATION_URL', plugin_dir_url( __FILE__ ) );
define( 'HMDIA_REGISTRATION_EMAIL_SOURCE_REGISTRY_VERSION', 3 );

require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-compatibility.php';
HMDIA_Registration_Compatibility::bootstrap();

require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-admin-routes.php';
HMDIA_Registration_Admin_Routes::bootstrap();

/**
 * Register the shared responsive Turnstile script and enqueue its layout stylesheet.
 *
 * @param bool $in_footer Whether to load the script in the footer.
 * @return string Script handle for renderers that depend on the layout helper.
 */
function hmdia_registration_turnstile_layout_handle( $in_footer = true ) {
    $handle = 'hmdia-registration-turnstile-layout';
    if ( ! wp_script_is( $handle, 'registered' ) ) {
        $script = 'assets/js/turnstile-layout.js';
        $script_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . $script ), 0, 12 );
        wp_register_script( $handle, HMDIA_REGISTRATION_URL . $script, array(), $script_version, $in_footer );
    }
    if ( ! wp_style_is( $handle, 'enqueued' ) ) {
        $style = 'assets/css/turnstile-layout.css';
        $style_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . $style ), 0, 12 );
        wp_enqueue_style( $handle, HMDIA_REGISTRATION_URL . $style, array(), $style_version );
    }
    return $handle;
}

/**
 * Enqueue the small browser compatibility layer before any HMDIA JavaScript.
 * WordPress 6.4+ supplies Promise through wp-polyfill; HMDIA adds the DOM/fetch
 * helpers still missing in some Safari/WebView/Firefox ESR environments.
 */

function hmdia_registration_enqueue_browser_compat() {
    $notice_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/form-notice.js' ), 0, 12 );
    wp_enqueue_script( 'hmdia-registration-form-notice', HMDIA_REGISTRATION_URL . 'assets/js/form-notice.js', array(), $notice_version, true );
    if ( wp_script_is( 'hmdia-registration-browser-compat', 'enqueued' ) ) {
        return;
    }
    $version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/compat.js' ), 0, 12 );
    wp_enqueue_script( 'hmdia-registration-browser-compat', HMDIA_REGISTRATION_URL . 'assets/js/compat.js', array( 'wp-polyfill' ), $version, true );
    wp_localize_script( 'hmdia-registration-browser-compat', 'HMDIA_Registration_Compat', array( 'offline' => __( 'No connection. Check your internet and try again.', 'hmdia-login-registration' ) ) );
}

/** Share password feedback between the frontend authentication and Account forms. */
function hmdia_registration_enqueue_password_feedback() {
    $handle = 'hmdia-registration-password-feedback';
    if ( wp_script_is( $handle, 'enqueued' ) ) {
        return;
    }
    $css = 'assets/css/password-feedback.css';
    $js  = 'assets/js/password-feedback.js';
    $css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . $css ), 0, 12 );
    $js_version  = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . $js ), 0, 12 );
    wp_enqueue_style( $handle, HMDIA_REGISTRATION_URL . $css, array( 'hmdia-registration-form-design' ), $css_version );
    wp_enqueue_script( $handle, HMDIA_REGISTRATION_URL . $js, array(), $js_version, true );
    wp_localize_script(
        $handle,
        'HMDIA_Registration_Password_Feedback',
        array(
            'weak'     => __( 'Very weak', 'hmdia-login-registration' ),
            'moderate' => __( 'Medium', 'hmdia-login-registration' ),
            'strong'   => __( 'Strong', 'hmdia-login-registration' ),
            /* translators: %s: password strength label. */
            'status'   => __( 'Password strength: %s', 'hmdia-login-registration' ),
            'title'    => __( 'Password too short', 'hmdia-login-registration' ),
            'dismiss'  => __( 'OK', 'hmdia-login-registration' ),
            'meterEnabled' => (bool) HMDIA_Registration_Settings::get( 'reg_show_password_strength' ),
        )
    );
}

/** Shared calendar labels for public forms and isolated builder previews. */
function hmdia_registration_date_picker_text() {
    return array(
        'locale' => str_replace( '_', '-', function_exists( 'determine_locale' ) ? determine_locale() : get_locale() ),
        'firstDay' => (int) get_option( 'start_of_week', 0 ),
        'placeholder' => __( 'Select a date', 'hmdia-login-registration' ),
        'openLabel' => __( 'Choose a date', 'hmdia-login-registration' ),
        'previousMonth' => __( 'Previous month', 'hmdia-login-registration' ),
        'nextMonth' => __( 'Next month', 'hmdia-login-registration' ),
        'chooseMonthYear' => __( 'Choose month and year', 'hmdia-login-registration' ),
        'previousYear' => __( 'Previous year', 'hmdia-login-registration' ),
        'nextYear' => __( 'Next year', 'hmdia-login-registration' ),
        'clear' => __( 'Clear', 'hmdia-login-registration' ),
        'today' => __( 'Today', 'hmdia-login-registration' ),
        'month' => __( 'Month', 'hmdia-login-registration' ),
        'year' => __( 'Year', 'hmdia-login-registration' ),
        'apply' => __( 'Apply', 'hmdia-login-registration' ),
        'close' => __( 'Close', 'hmdia-login-registration' ),
        'selectedDate' => __( 'Selected date', 'hmdia-login-registration' ),
    );
}

/** Enhance native Date controls without changing their submitted ISO values. */
function hmdia_registration_enqueue_date_picker() {
    hmdia_registration_enqueue_browser_compat();
    $css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/date-picker.css' ), 0, 12 );
    $js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/date-picker.js' ), 0, 12 );
    wp_enqueue_style( 'hmdia-registration-date-picker', HMDIA_REGISTRATION_URL . 'assets/css/date-picker.css', array(), $css_version );
    wp_enqueue_script( 'hmdia-registration-date-picker', HMDIA_REGISTRATION_URL . 'assets/js/date-picker.js', array( 'hmdia-registration-browser-compat' ), $js_version, true );
    wp_localize_script( 'hmdia-registration-date-picker', 'HMDIA_Date_Picker_Text', hmdia_registration_date_picker_text() );
}

/**
 * Normalize legacy selectors for integrations that use this compatibility helper.
 * Core no longer accepts or applies arbitrary custom CSS.
 */

function hmdia_registration_frontend_css_namespace( $css ) {
    return str_replace( array( 'sav-', 'hmdia-' ), array( 'ui-', 'access-' ), (string) $css );
}

// Commercial licensing is provided only by the optional HMDIA Pro add-on.

/**
 * A wp-config.php recovery switch for administrators who need native WordPress
 * access after a configuration mistake. It never deletes data or changes saved
 * settings; it only bypasses HMDIA access restrictions while the constant is on.
 */

function hmdia_registration_emergency_recovery_mode() {
    return defined( 'HMDIA_LOGIN_RECOVERY_MODE' ) && true === HMDIA_LOGIN_RECOVERY_MODE;
}

// Load dashboard helpers on demand, including direct calls from extensions and cron.
spl_autoload_register( static function ( $class ) {
    static $helpers = array(
        'hmdia_registration_addons_admin'       => 'class-sav-addons-admin.php',
        'hmdia_registration_analytics'          => 'class-hmdia-registration-analytics.php',
        'hmdia_registration_cache_guidance'     => 'class-hmdia-registration-cache-guidance.php',
        'hmdia_registration_connection_status'  => 'class-hmdia-registration-connection-status.php',
        'hmdia_registration_date_range'         => 'class-hmdia-registration-date-range.php',
        'hmdia_registration_deactivation_feedback' => 'class-hmdia-deactivation-feedback.php',
        'hmdia_registration_form_builder_admin' => 'class-hmdia-registration-form-builder-admin.php',
        'hmdia_registration_form_submissions'   => 'class-sav-form-submissions.php',
        'hmdia_registration_general_feedback'   => 'class-hmdia-general-feedback.php',
        'hmdia_registration_user_actions'       => 'class-hmdia-user-actions.php',
    );
    $key = strtolower( $class );
    if ( isset( $helpers[ $key ] ) ) {
        require_once HMDIA_REGISTRATION_DIR . 'includes/' . $helpers[ $key ];
    }
} );

if ( is_admin() ) {
    HMDIA_Registration_Deactivation_Feedback::bootstrap();
    HMDIA_Registration_General_Feedback::bootstrap();
    if ( ! wp_doing_ajax() ) {
        require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-memory-notice.php';
        HMDIA_Registration_Memory_Notice::bootstrap();
    }
}

require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-features.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-extension-api.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-secrets.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-request-limiter.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-delivery-limiter.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-sensitive-actions.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-privacy.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-field-keys.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-field-validation.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-field-uploads.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-field-rules.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-registration-fields.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-form-flows.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-form-flow-portability.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-private-files.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-contact-uploads.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-form-design-templates.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-contact-form.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-account-icons.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-auth-pages.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-cache-compatibility.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/trait-sav-settings-migrations.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/trait-sav-settings-pages.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/trait-sav-settings-wizard.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-restrictions.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-forms.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-form-emails.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-settings.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-dashboard-roles.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-role-redirects.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-multilingual.php';
HMDIA_Registration_Multilingual::bootstrap();
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-import-export.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-user-create.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-profile-image.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-access-control.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-mailer.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-security.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-otp.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-verification-links.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-pending.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-sms.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-profile-phone.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-temporary-accounts.php';
HMDIA_Registration_Temporary_Accounts::bootstrap();
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-registration-access.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-password-policy.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-diagnostics.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-account.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-account-routes.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-login-security.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-two-factor-policy.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/trait-sav-authenticator-app.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-account-security-view.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-authenticator-card.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-email-two-factor.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-frontend.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-woocommerce.php';
require_once HMDIA_REGISTRATION_DIR . 'includes/class-sav-plugin.php';

/**
 * Initialize extension-aware services after every active plugin/add-on file has
 * been included, but before Pro registers its modules and before Core boots.
 */
function hmdia_login_registration_services_boot() {
    HMDIA_Registration_Features::bootstrap();
    HMDIA_Registration_Import_Export::bootstrap();
    HMDIA_Registration_Mailer::bootstrap();
    HMDIA_Registration_User_Create::bootstrap();
    HMDIA_Registration_Profile_Image::bootstrap();
    HMDIA_Registration_Login_Security::init();
    HMDIA_Registration_Request_Limiter::bootstrap();
    HMDIA_Registration_Secrets::bootstrap();
    HMDIA_Registration_Private_Files::bootstrap();
    HMDIA_Registration_Contact_Uploads::bootstrap();
    HMDIA_Registration_Sensitive_Actions::bootstrap();
    HMDIA_Registration_SMS::bootstrap();
    HMDIA_Registration_OTP::bootstrap();
    add_action( 'init', array( 'HMDIA_Registration_Settings', 'clear_cache' ), 0 );
    HMDIA_Registration_Privacy::bootstrap();
    HMDIA_Registration_Auth_Pages::bootstrap();
    HMDIA_Registration_Cache_Compatibility::bootstrap();
    HMDIA_Registration_Form_Design_Templates::bootstrap();
}
add_action( 'plugins_loaded', 'hmdia_login_registration_services_boot', 5 );
add_action( 'plugins_loaded', array( 'HMDIA_Registration_Form_Flows', 'bootstrap' ), 17 );
add_action( 'plugins_loaded', array( 'HMDIA_Registration_Form_Flow_Portability', 'bootstrap' ), 17 );
add_action( 'plugins_loaded', array( 'HMDIA_Registration_Role_Redirects', 'bootstrap' ), 17 );

// Pro registers its full provider at priority 15. Core supplies only the free
// email provider when no Pro implementation was loaded for this request.
add_action( 'plugins_loaded', array( 'HMDIA_Registration_Two_Factor_Policy', 'bootstrap' ), 16 );
add_action( 'plugins_loaded', array( 'HMDIA_Registration_Email_Two_Factor', 'bootstrap' ), 16 );

/**
 * Activate Core and seed the template library only for a genuine fresh site.
 * Existing installations must reach the schema migration first so their
 * current form appearance can be captured without visual changes.
 */
function hmdia_login_registration_activate( $network_wide = false ) {
    $fresh_install = false === get_option( 'hmdia_registration_settings', false );
    HMDIA_Registration_Plugin::activate();
    if ( $fresh_install && class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
        HMDIA_Registration_Form_Design_Templates::install_defaults();
    }
    if ( $fresh_install ) {
        update_option( 'hmdia_registration_memory_guard', '1' );
        HMDIA_Registration_Settings::prepare_setup_wizard_activation_redirect( $network_wide );
    }
}

// Finish activation after a side-by-side directory migration.
if ( function_exists( 'get_option' ) && '1' === (string) get_option( 'hmdia_registration_site_access_activation_pending', '' ) ) {
    hmdia_login_registration_activate();
    if ( function_exists( 'delete_option' ) ) {
        delete_option( 'hmdia_registration_site_access_activation_pending' );
    }
}

register_activation_hook( __FILE__, 'hmdia_login_registration_activate' );
register_deactivation_hook( __FILE__, array( 'HMDIA_Registration_Plugin', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'HMDIA_Registration_Contact_Uploads', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'HMDIA_Registration_Profile_Image', 'deactivate' ) );

/**
 * Boot the core after all plugin files have been included. Pro/add-ons can load
 * their module implementations before this callback without relying on plugin
 * filename ordering.
 */
function hmdia_login_registration_boot() {
    HMDIA_Registration_Plugin::instance();
    do_action( 'hmdia_login_registration_loaded' );
}
add_action( 'plugins_loaded', 'hmdia_login_registration_boot', 20 );
