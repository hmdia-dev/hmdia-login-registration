<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Redacted diagnostics and non-destructive emergency access recovery.
 */
final class HMDIA_Registration_Diagnostics {
    private const MAIL_FAILURE_TRANSIENT = 'hmdia_registration_mail_failure';
    private const MAIL_NOTICE_META = 'hmdia_registration_mail_notice_dismissed';
    private const MAIL_NOTICE_ACTION = 'hmdia_registration_dismiss_mail_notice';

    public function __construct() {
        if ( wp_doing_ajax() ) {
            add_action( 'wp_ajax_hmdia_registration_cache_probe', array( __CLASS__, 'cache_probe_targets' ) );
        }
        add_action( 'admin_post_hmdia_registration_export_diagnostics', array( $this, 'export' ) );
        add_action( 'admin_post_hmdia_registration_emergency_reset', array( $this, 'handle_emergency_reset' ) );
        add_action( 'hmdia_email_sent', array( $this, 'record_mail_failure' ), 10, 1 );
        add_action( 'admin_notices', array( $this, 'render_mail_failure_notice' ) );
        add_action( 'admin_post_' . self::MAIL_NOTICE_ACTION, array( $this, 'dismiss_mail_failure_notice' ) );
        add_action( 'init', array( $this, 'register_cli' ), 99 );
    }

    /** Record only a short-lived failure flag from the HMDIA account mailer. */
    public function record_mail_failure( $sent ) {
        if ( false === $sent && ! get_transient( self::MAIL_FAILURE_TRANSIENT ) ) {
            set_transient( self::MAIL_FAILURE_TRANSIENT, time(), DAY_IN_SECONDS );
        }
    }

    public static function clear_mail_failure() {
        delete_transient( self::MAIL_FAILURE_TRANSIENT );
    }

    public function render_mail_failure_notice() {
        $screen = get_current_screen();
        if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'users', 'toplevel_page_hmdia-registration-settings' ), true ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $failure = (string) get_transient( self::MAIL_FAILURE_TRANSIENT );
        if ( '' === $failure || $failure === (string) get_user_meta( get_current_user_id(), self::MAIL_NOTICE_META, true ) ) {
            return;
        }
        ?>
        <div class="notice notice-error hmdia-registration-admin-notice" data-hmdia-mail-notice>
            <p><strong><?php esc_html_e( 'Your site could not send an email.', 'hmdia-login-registration' ); ?></strong> <?php esc_html_e( 'Sign-in codes, Magic Links and password reset links may not arrive. Check your mail settings.', 'hmdia-login-registration' ); ?></p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=hmdia-registration-settings#tools-diagnostics' ) ); ?>"><?php esc_html_e( 'Open Diagnostics', 'hmdia-login-registration' ); ?></a>
                <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::MAIL_NOTICE_ACTION ), self::MAIL_NOTICE_ACTION ) ); ?>"><?php esc_html_e( 'Dismiss', 'hmdia-login-registration' ); ?></a>
            </p>
        </div>
        <?php
    }

    public function dismiss_mail_failure_notice() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), self::MAIL_NOTICE_ACTION ) ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        update_user_meta( get_current_user_id(), self::MAIL_NOTICE_META, (string) get_transient( self::MAIL_FAILURE_TRANSIENT ) );
        wp_safe_redirect( wp_get_referer() ?: admin_url() );
        exit;
    }

    /**
     * Summarize the saved Spam Protection provider without making a remote
     * request while the Diagnostics screen is loading.
     */
    public static function spam_protection_check() {
        $provider = sanitize_key( (string) HMDIA_Registration_Settings::get_saved( 'captcha_provider' ) );
        $provider = in_array( $provider, array( 'recaptcha_v3', 'turnstile' ), true ) ? $provider : 'none';
        $honeypot = (bool) HMDIA_Registration_Settings::get_saved( 'honeypot_enabled' );
        $check = array(
            'key' => 'spam_protection',
            'label' => __( 'Spam protection', 'hmdia-login-registration' ),
            'status' => $honeypot ? 'good' : 'neutral',
            'message' => $honeypot ? __( 'Honeypot enabled.', 'hmdia-login-registration' ) : __( 'Not in use.', 'hmdia-login-registration' ),
            'help' => __( 'Use Test connection in General → Spam Protection to check your saved keys.', 'hmdia-login-registration' ),
        );
        if ( 'none' === $provider ) {
            $check['help'] = $honeypot ? __( 'Honeypot works automatically and does not need connection keys.', 'hmdia-login-registration' ) : __( 'Choose spam protection in General → Spam Protection.', 'hmdia-login-registration' );
            return $check;
        }
        $prefix = 'recaptcha_v3' === $provider ? 'recaptcha' : 'turnstile';
        $name = 'recaptcha_v3' === $provider ? 'Google reCAPTCHA v3' : 'Cloudflare Turnstile';
        $configured = '' !== trim( (string) HMDIA_Registration_Settings::get_saved( $prefix . '_site_key' ) ) && '' !== trim( (string) HMDIA_Registration_Settings::get_saved( $prefix . '_secret_key' ) );
        $result = class_exists( 'HMDIA_Registration_Connection_Status' ) ? HMDIA_Registration_Connection_Status::result( $provider ) : '';
        $check['status'] = ! $configured ? 'warning' : ( 'failed' === $result ? 'bad' : 'good' );
        $message = ! $configured ? __( 'Required keys are missing.', 'hmdia-login-registration' ) : ( 'passed' === $result ? __( 'Connection verified.', 'hmdia-login-registration' ) : ( 'failed' === $result ? __( 'Connection test failed. Please test again.', 'hmdia-login-registration' ) : __( 'Configured. Use Test connection to verify.', 'hmdia-login-registration' ) ) );
        /* translators: 1: spam protection provider, 2: connection status. */
        $check['message'] = sprintf( __( '%1$s: %2$s', 'hmdia-login-registration' ), $name, $message );
        return $check;
    }

    public static function sms_connection_check() {
        $needed = 'sms_otp' === HMDIA_Registration_Settings::get( 'registration_verification_method' )
            || 'sms_code' === HMDIA_Registration_Settings::get( 'registration_method' )
            || HMDIA_Registration_Settings::get( 'signin_sms_enabled' )
            || ( HMDIA_Registration_Settings::get( 'two_factor_enabled' ) && HMDIA_Registration_Settings::get( 'two_factor_sms_enabled' ) );
        $configured = class_exists( 'HMDIA_Registration_SMS' ) && HMDIA_Registration_SMS::configured();
        $result = class_exists( 'HMDIA_Registration_Connection_Status' ) ? HMDIA_Registration_Connection_Status::result( 'sms' ) : '';
        return array(
            'key' => 'sms',
            'label' => __( 'SMS connection', 'hmdia-login-registration' ),
            'status' => ! $needed ? 'neutral' : ( ! $configured ? 'warning' : ( 'failed' === $result ? 'bad' : 'good' ) ),
            'message' => ! $needed ? __( 'Not in use.', 'hmdia-login-registration' ) : ( ! $configured ? __( 'SMS setup is incomplete.', 'hmdia-login-registration' ) : ( 'passed' === $result ? __( 'Connection verified.', 'hmdia-login-registration' ) : ( 'failed' === $result ? __( 'Connection test failed. Please test again.', 'hmdia-login-registration' ) : __( 'Configured. Use Test connection to verify.', 'hmdia-login-registration' ) ) ) ),
            'help' => __( 'Use Test connection in General → SMS to check your saved Twilio details. This does not send a text message.', 'hmdia-login-registration' ),
        );
    }

    /**
     * Compare the generated login endpoint with the site's native endpoint.
     * HMDIA redirects incoming requests on login_init and does not rewrite
     * wp_login_url(). A plugin can filter either site_url or login_url.
     * Keep the private route out of markup, user metadata and diagnostics.
     */
    public static function login_url_change_key() {
        $site  = wp_parse_url( (string) get_option( 'siteurl' ) );
        $login = wp_parse_url( (string) wp_login_url() );
        if ( empty( $site['host'] ) || ! is_array( $login ) ) {
            return '';
        }

        $native_path = trailingslashit( $site['path'] ?? '' ) . 'wp-login.php';
        $path        = untrailingslashit( $login['path'] ?? '' );
        $host        = strtolower( $login['host'] ?? $site['host'] );
        $port        = isset( $login['host'] ) ? ( $login['port'] ?? 0 ) : ( $site['port'] ?? 0 );
        // HTTPS upgrades and language or redirect parameters alone keep the same endpoint.
        $default_ports = array( 0, 80, 443 );
        $site_port     = $site['port'] ?? 0;
        $same_port     = $port === $site_port || ( in_array( $port, $default_ports, true ) && in_array( $site_port, $default_ports, true ) );
        if ( $path === $native_path && strtolower( $site['host'] ) === $host && $same_port ) {
            return '';
        }

        // With plain permalinks, two different custom routes can share the
        // same path and differ only in their query string.
        return wp_hash( $host . ':' . $port . $path . '?' . ( $login['query'] ?? '' ) );
    }

    /**
     * Detect known provider policies or enrollment only on the settings screen.
     * These signals are advisory. They never determine whether login is allowed.
     */
    public static function external_2fa() {
        static $results = array();
        $empty = array( 'key' => '', 'names' => '' );
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return $empty;
        }
        $site = get_current_blog_id();
        if ( isset( $results[ $site ] ) ) {
            return $results[ $site ];
        }
        $providers = array(
            'Wordfence'        => 'wordfence_2fa',
            'Kadence Security' => 'kadence_2fa',
            'Sucuri'           => 'sucuri_2fa',
            'AIOS'             => 'aios_2fa',
        );
        $active = array();
        foreach ( $providers as $label => $method ) {
            try {
                $state = self::$method();
                if ( $state ) {
                    $active[ $label ] = $state;
                }
            } catch ( Throwable $error ) {
                // A changed provider API must not prevent administrators accessing settings.
                continue;
            }
        }
        $results[ $site ] = $active ? array(
            'key'   => wp_hash( $site . '|' . wp_json_encode( $active ) ),
            'names' => implode( ', ', array_keys( $active ) ),
        ) : $empty;
        return $results[ $site ];
    }

    private static function wordfence_2fa() {
        if ( ! is_callable( array( 'WordfenceLS\Controller_Settings', 'shared' ) ) || ! is_callable( array( 'WordfenceLS\Controller_Users', 'shared' ) ) ) {
            return false;
        }
        $settings = \WordfenceLS\Controller_Settings::shared();
        if ( ! $settings->is_2fa_enabled() ) {
            return false;
        }
        // The provider retains saved enrollments even when roles are disabled.
        $eligible = array();
        $required = array();
        foreach ( wp_roles()->roles as $role => $details ) {
            if ( ! empty( $details['capabilities']['wf2fa_activate_2fa_self'] ) ) {
                $eligible[] = $role;
            }
            $since = $settings->get_required_2fa_role_activation_time( $role );
            if ( false !== $since ) {
                $required[ $role ] = $since;
            }
        }
        $enrolled = $eligible && \WordfenceLS\Controller_Users::shared()->any_2fa_active();
        return ( $required || $enrolled ) ? array( $eligible, $required, $enrolled ) : false;
    }

    /**
     * Some providers only expose per-account checks. Confirm a bounded sample
     * of enrollment flags through their own methods, without listing accounts.
     */
    private static function enrollment_candidates( $key, $value = '' ) {
        $args = array(
            'fields'      => 'ID',
            'number'      => 5,
            'orderby'     => 'none',
            'count_total' => false,
            'meta_key'    => $key,
        );
        if ( '' !== $value ) {
            $args['meta_value'] = $value;
        }
        return array_unique( array_merge( array( get_current_user_id() ), get_users( $args ) ) );
    }

    private static function kadence_2fa() {
        if ( ! is_callable( array( 'ITSEC_Modules', 'is_active' ) ) || ! ITSEC_Modules::is_active( 'two-factor' )
            || ! is_callable( array( 'ITSEC_Two_Factor', 'get_instance' ) ) ) {
            return false;
        }
        $provider = ITSEC_Two_Factor::get_instance();
        foreach ( self::enrollment_candidates( '_two_factor_enabled_providers' ) as $id ) {
            if ( true === $provider->is_user_using_two_factor( $id ) ) {
                return true;
            }
        }
        return false;
    }

    private static function aios_2fa() {
        $provider = $GLOBALS['simba_two_factor_authentication'] ?? null;
        if ( ! ( $provider instanceof AIO_WP_Security_Simba_Two_Factor_Authentication_Plugin ) || empty( $provider->is_tfa_integrated ) ) {
            return false;
        }
        foreach ( self::enrollment_candidates( 'tfa_enable_tfa', '1' ) as $id ) {
            if ( $provider->is_activated_for_user( $id ) && ( $provider->is_activated_by_user( $id ) || $provider->is_required_for_user( $id ) ) ) {
                return true;
            }
        }
        return false;
    }

    private static function sucuri_2fa() {
        if ( ! class_exists( 'SucuriScanTwoFactor' ) || ! is_callable( array( 'SucuriScanOption', 'getAllOptions' ) ) ) {
            return false;
        }
        // Avoid getOption(), which can migrate and delete legacy options during a read.
        $options = SucuriScanOption::getAllOptions();
        $mode = $options['sucuriscan_twofactor_mode'] ?? get_option( 'sucuriscan_twofactor_mode' );
        if ( 'all_users' === $mode ) {
            return $mode;
        }
        if ( 'selected_users' !== $mode ) {
            return false;
        }
        $users = $options['sucuriscan_twofactor_users'] ?? get_option( 'sucuriscan_twofactor_users' );
        if ( ! is_array( $users ) ) {
            return false;
        }
        $selected = array();
        foreach ( $users as $id ) {
            if ( is_numeric( $id ) && (int) $id > 0 ) {
                $selected[ (int) $id ] = true;
            }
        }
        // Only a fingerprint of the policy participates in dismissal.
        return $selected && count( $selected ) <= 25000 ? wp_hash( wp_json_encode( array_keys( $selected ) ) ) : false;
    }

    public static function checks() {
        $checks = array();
        $checks[] = array(
            'key'     => 'recovery_mode',
            'label'   => __( 'Emergency recovery mode', 'hmdia-login-registration' ),
            'status'  => function_exists( 'hmdia_registration_emergency_recovery_mode' ) && hmdia_registration_emergency_recovery_mode() ? 'warning' : 'good',
            'message' => function_exists( 'hmdia_registration_emergency_recovery_mode' ) && hmdia_registration_emergency_recovery_mode()
                ? __( 'Active. HMDIA redirects, registration restrictions, two-factor enforcement, and API restrictions are bypassed.', 'hmdia-login-registration' )
                : __( 'Inactive. Normal authentication policies are enforced.', 'hmdia-login-registration' ),
            'help'    => __( 'Shows whether the temporary wp-config.php recovery switch is active. When active, HMDIA access restrictions are bypassed until the switch is removed.', 'hmdia-login-registration' ),
        );
        $checks[] = array(
            'key'     => 'https',
            'label'   => __( 'HTTPS', 'hmdia-login-registration' ),
            'status'  => is_ssl() || 'https' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) ) ? 'good' : 'warning',
            'message' => is_ssl() || 'https' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) )
                ? __( 'The site URL uses HTTPS.', 'hmdia-login-registration' )
                : __( 'HTTPS is recommended for credentials, passkeys, and Application Passwords.', 'hmdia-login-registration' ),
            'help'    => __( 'Checks whether the website uses an encrypted HTTPS connection. HTTPS protects sign-in data and is required for passkeys on production websites.', 'hmdia-login-registration' ),
        );
        $checks[] = array(
            'key'     => 'php',
            'label'   => __( 'PHP runtime', 'hmdia-login-registration' ),
            'status'  => version_compare( PHP_VERSION, '7.4', '>=' ) ? 'good' : 'bad',
            'message' => sprintf( /* translators: 1: PHP VERSION. */ __( 'PHP %s is running. HMDIA requires PHP 7.4 or newer.', 'hmdia-login-registration' ), PHP_VERSION ),
            'help'    => __( 'Checks whether the server is running a PHP version supported by HMDIA Login & Registration.', 'hmdia-login-registration' ),
        );
        $redirects_on = class_exists( 'HMDIA_Registration_Settings' ) && HMDIA_Registration_Settings::get_saved( 'redirect_wordpress_auth_to_hmdia' );
        $destination  = class_exists( 'HMDIA_Registration_Settings' ) ? HMDIA_Registration_Settings::wordpress_login_redirect_destination_status() : array();
        $destination_ready = ! empty( $destination['ready'] );
        $login_form_detected = ! empty( $destination['has_login_shortcode'] );
        $checks[] = array(
            'key'     => 'auth_pages',
            'label'   => __( 'WordPress login destination', 'hmdia-login-registration' ),
            'status'  => ! $redirects_on ? 'good' : ( ! $destination_ready ? 'bad' : ( $login_form_detected ? 'good' : 'warning' ) ),
            'message' => ! $redirects_on
                ? __( 'Default WordPress login redirection is disabled.', 'hmdia-login-registration' )
                : ( ! $destination_ready ? __( 'Choose Home or a published WordPress page for the default login redirect.', 'hmdia-login-registration' ) : ( $login_form_detected ? __( 'The selected destination is available and contains the HMDIA login shortcode.', 'hmdia-login-registration' ) : __( 'The selected destination is available, but no HMDIA login shortcode was detected. Confirm that it provides a sign-in form or link.', 'hmdia-login-registration' ) ) ),
            'help'    => __( 'Checks only the independently selected destination for ordinary wp-login.php requests. Login, Registration, Password Reset, and Account page assignments are optional.', 'hmdia-login-registration' ),
        );
        $changed = '' !== self::login_url_change_key();
        $checks[] = array(
            'key'     => 'login_url',
            'label'   => __( 'WordPress login URL', 'hmdia-login-registration' ),
            'status'  => $changed ? 'bad' : 'good',
            'message' => $changed
                ? __( 'Custom login URL detected. Check your login URL plugin settings if users have trouble signing in.', 'hmdia-login-registration' )
                : __( 'No external login URL change detected.', 'hmdia-login-registration' ),
            'help'    => __( 'Compares the login address WordPress generates with its default address. HMDIA redirects are excluded. Server redirects and changes that apply only to visitors may be missed.', 'hmdia-login-registration' ),
        );
        $external = self::external_2fa();
        if ( $external['key'] ) {
            $checks[] = array(
                'key'     => 'external_2fa',
                'label'   => __( 'Third-party two-factor authentication', 'hmdia-login-registration' ),
                'status'  => 'warning',
                /* translators: %s: security plugin names. */
                'message' => sprintf( __( 'Review the two-factor settings in %s. Test the HMDIA login form with an affected account in a separate browser while keeping your administrator session open.', 'hmdia-login-registration' ), $external['names'] ),
                'help'    => __( 'Some security plugins show their verification prompt only on supported login pages. This check detects known settings and a sample of enrolled accounts. It cannot confirm every sign-in requirement.', 'hmdia-login-registration' ),
            );
        }
        $checks[] = self::spam_protection_check();
        $checks[] = self::sms_connection_check();
        $mail_failed = (bool) get_transient( self::MAIL_FAILURE_TRANSIENT );
        $checks[] = array(
            'key'     => 'email_delivery',
            'label'   => __( 'Account email delivery', 'hmdia-login-registration' ),
            'status'  => $mail_failed ? 'bad' : 'neutral',
            'message' => $mail_failed
                ? __( 'A recent HMDIA account email could not be sent. Check your WordPress mail or SMTP logs.', 'hmdia-login-registration' )
                : __( 'No recent account email send failures recorded.', 'hmdia-login-registration' ),
            'help'    => __( 'Shows account email send failures that HMDIA recorded in the last 24 hours.', 'hmdia-login-registration' ),
        );
        $activity_retention = class_exists( 'HMDIA_Registration_Settings' ) ? absint( HMDIA_Registration_Settings::get_saved( 'activity_retention_days' ) ) : 0;
        $activity_ready     = class_exists( HMDIA_Registration_Features::pro_class( 'activity' ) ) && HMDIA_Registration_Features::pro_class( 'activity' )::table_exists();
        $checks[] = array(
            'key'     => 'activity',
            'label'   => __( 'Activity storage', 'hmdia-login-registration' ),
            'status'  => 'good',
            'message' => $activity_retention < 1
                ? __( 'Authentication Activity recording is disabled, so no activity table is required.', 'hmdia-login-registration' )
                : ( $activity_ready ? __( 'The bounded authentication activity table is available.', 'hmdia-login-registration' ) : __( 'Activity storage is ready and will be created automatically when the first event is recorded.', 'hmdia-login-registration' ) ),
            'help'    => __( 'Authentication Activity storage is created lazily only when recording is enabled and an event is actually written. This avoids database work on normal requests when the feature is unused.', 'hmdia-login-registration' ),
        );
        $checks[] = array(
            'key'     => 'cron',
            'label'   => __( 'Scheduled cleanup', 'hmdia-login-registration' ),
            'status'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'warning' : 'good',
            'message' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON
                ? __( 'WP-Cron is disabled. Make sure a server cron runs wp-cron.php so scheduled activity and temporary-access cleanup can run.', 'hmdia-login-registration' )
                : __( 'WP-Cron is available for scheduled activity and temporary-access cleanup.', 'hmdia-login-registration' ),
            'help'    => __( 'Checks whether WordPress can run the daily task that removes authentication activity after the selected retention period.', 'hmdia-login-registration' ),
        );
        return $checks;
    }

    public static function product_status() {
        $modules = array();
        if ( class_exists( 'HMDIA_Registration_Features' ) ) {
            foreach ( HMDIA_Registration_Features::catalog() as $id => $feature ) {
                $modules[ sanitize_key( (string) $id ) ] = array(
                    'label'     => isset( $feature['label'] ) ? sanitize_text_field( (string) $feature['label'] ) : (string) $id,
                    'available' => HMDIA_Registration_Features::available( $id ),
                );
            }
        }
        return array(
            'core_version' => defined( 'HMDIA_REGISTRATION_VERSION' ) ? HMDIA_REGISTRATION_VERSION : '',
            'pro_installed'=> class_exists( 'HMDIA_Registration_Features' ) ? HMDIA_Registration_Features::pro_installed() : false,
            'pro_enabled'  => class_exists( 'HMDIA_Registration_Features' ) ? HMDIA_Registration_Features::pro_enabled() : false,
            'pro_version'  => '' !== HMDIA_Registration_Features::pro_constant( 'VERSION' ) ? HMDIA_Registration_Features::pro_constant( 'VERSION' ) : '',
            'modules'      => $modules,
        );
    }

    public static function render_cache_probe() {
        if ( current_user_can( 'manage_options' ) ) {
            require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-cache-probe.php';
            HMDIA_Registration_Cache_Probe::render();
        }
    }

    public static function cache_probe_targets() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }
        check_ajax_referer( 'hmdia_registration_cache_probe', 'nonce' );
        require_once HMDIA_REGISTRATION_DIR . 'includes/class-hmdia-registration-cache-probe.php';
        wp_send_json_success( HMDIA_Registration_Cache_Probe::targets() );
    }

    /** Cache setup guidance; does not test or change another cache's settings. */
    public static function render_cache_compatibility() {
        if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'HMDIA_Registration_Cache_Compatibility' ) || ! class_exists( 'HMDIA_Registration_Cache_Guidance' ) ) {
            return;
        }
        $status = HMDIA_Registration_Cache_Compatibility::status();
        $groups = HMDIA_Registration_Cache_Guidance::pages();
        ?>
        <div class="sav-general-block sav-diagnostics-section sav-cache-compatibility">
            <h3 class="sav-option-heading-line"><span><?php esc_html_e( 'Cache compatibility', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'cache_compatibility', __( 'Cache compatibility', 'hmdia-login-registration' ), array( __( 'Add these URLs to your cache exclusions.', 'hmdia-login-registration' ) ) ); ?></h3>
            <p class="sav-section-help"><?php esc_html_e( 'Exclude the pages listed below from caching, then clear your cache.', 'hmdia-login-registration' ); ?></p>
            <?php if ( $status['layers'] ) : ?>
                <p class="sav-section-help"><?php echo esc_html( sprintf( /* translators: %s: detected cache plugin names. */ __( 'Cache plugins found: %s', 'hmdia-login-registration' ), implode( ', ', wp_list_pluck( $status['layers'], 'name' ) ) ) ); ?></p>
            <?php endif; ?>
            <?php foreach ( array( 'forms' => __( 'HMDIA form pages', 'hmdia-login-registration' ), 'protected' => __( 'Protected pages', 'hmdia-login-registration' ) ) as $group => $heading ) : ?>
            <?php if ( 'protected' === $group && ! $groups[ $group ] ) { continue; } ?>
            <div class="sav-cache-exclusion-pages" data-hmdia-cache-page-group="<?php echo esc_attr( $group ); ?>">
                <h4><?php echo esc_html( $heading ); ?></h4>
                <?php if ( $groups[ $group ] ) : ?>
                    <ul>
                        <?php foreach ( $groups[ $group ] as $page ) : ?>
                            <li class="hmdia-cache-guidance-page">
                                <span class="hmdia-cache-guidance-title"><strong><?php echo esc_html( $page['title'] ); ?></strong><?php if ( $page['label'] ) : ?><span><?php echo esc_html( $page['label'] ); ?></span><?php endif; ?></span>
                                <code><?php echo esc_html( $page['url'] ); ?></code>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else : ?>
                    <p class="sav-section-help"><?php esc_html_e( 'No published HMDIA form pages found.', 'hmdia-login-registration' ); ?></p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /** Report cache support without exporting page URLs or request tokens. */
    private static function cache_report() {
        if ( ! class_exists( 'HMDIA_Registration_Cache_Compatibility' ) ) {
            return array();
        }
        $status = HMDIA_Registration_Cache_Compatibility::status();
        $layers = array();
        foreach ( $status['layers'] as $layer ) {
            $layers[] = array(
                'id' => sanitize_key( $layer['id'] ),
                'name' => sanitize_text_field( $layer['name'] ),
                'automatic_hook' => (bool) $layer['automatic'],
            );
        }
        return array(
            'origin_protection' => true,
            'configured_page_count' => count( $status['pages'] ),
            'layers' => $layers,
        );
    }

    public static function redacted_report() {
        $settings = class_exists( 'HMDIA_Registration_Settings' ) ? HMDIA_Registration_Settings::get_saved() : array();
        return array(
            'generated_at_utc' => gmdate( 'c' ),
            'plugin_version'    => defined( 'HMDIA_REGISTRATION_VERSION' ) ? HMDIA_REGISTRATION_VERSION : '',
            'wordpress_version' => get_bloginfo( 'version' ),
            'php_version'       => PHP_VERSION,
            'product'           => self::product_status(),
            'multisite'         => is_multisite(),
            'site_scheme'       => (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ),
            'checks'            => self::checks(),
            'cache_compatibility' => self::cache_report(),
            'configuration'     => array(
                'primary_authentication'       => isset( $settings['primary_authentication'] ) ? sanitize_key( $settings['primary_authentication'] ) : '',
                'registration_method'          => isset( $settings['registration_method'] ) ? sanitize_key( $settings['registration_method'] ) : 'password',
                'registration_verification'    => isset( $settings['registration_verification_method'] ) ? sanitize_key( $settings['registration_verification_method'] ) : '',
                'two_factor_enabled'           => ! empty( $settings['two_factor_enabled'] ),
                'wordpress_redirect_enabled'   => ! empty( $settings['redirect_wordpress_auth_to_hmdia'] ),
                'wordpress_redirect_effective' => class_exists( 'HMDIA_Registration_Settings' ) && HMDIA_Registration_Settings::wordpress_auth_redirects_enabled(),
                'wordpress_redirect_target'    => ! empty( $settings['wordpress_login_redirect_target'] ) && 'home' === $settings['wordpress_login_redirect_target'] ? 'home' : ( ! empty( $settings['wordpress_login_redirect_target'] ) ? 'page' : 'none' ),
                'protected_page_count'         => isset( $settings['protected_page_ids'] ) && is_array( $settings['protected_page_ids'] ) ? count( $settings['protected_page_ids'] ) : 0,
                'protected_page_access_mode'   => isset( $settings['protected_page_access_mode'] ) ? sanitize_key( $settings['protected_page_access_mode'] ) : 'logged_in',
                'wp_admin_restricted_role_count'=> isset( $settings['hide_admin_bar_roles'] ) && is_array( $settings['hide_admin_bar_roles'] ) ? count( $settings['hide_admin_bar_roles'] ) : 0,
                'registration_access_mode'     => isset( $settings['registration_access_mode'] ) ? sanitize_key( $settings['registration_access_mode'] ) : 'open',
                'activity_logging_enabled'     => ! empty( $settings['activity_retention_days'] ),
                'activity_retention_days'      => isset( $settings['activity_retention_days'] ) ? absint( $settings['activity_retention_days'] ) : 30,
                'activity_rows'                => class_exists( HMDIA_Registration_Features::pro_class( 'activity' ) ) ? HMDIA_Registration_Features::pro_class( 'activity' )::count() : 0,
            ),
        );
    }

    public function export() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to export diagnostics.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'hmdia_registration_export_diagnostics' );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }

        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="hmdia-diagnostics-' . gmdate( 'Y-m-d' ) . '.json"' );
        wp_send_json( self::redacted_report(), 200, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        exit;
    }

    public static function emergency_reset() {
        $settings = wp_parse_args( (array) get_option( 'hmdia_registration_settings', array() ), HMDIA_Registration_Settings::defaults() );
        $reset = array(
            'redirect_wordpress_auth_to_hmdia'       => 0,
            'primary_authentication'                 => 'password',
            'signin_password_enabled'                => 1,
            'signin_email_code_enabled'              => 0,
            'signin_magic_link_enabled'              => 0,
            'signin_sms_enabled'                     => 0,
            'default_signin_method'                  => 'password',
            'registration_method'                     => 'password',
            'passwordless_enabled'                   => 0,
            'passwordless_method'                    => '',
            'login_verification'                     => 0,
            'login_verification_link'                => 0,
            'registration_verification_method'       => 'none',
            'registration_verification'              => 0,
            'registration_verification_link'         => 0,
            'registration_verification_sms'          => 0,
            'reg_show_email'                         => 1,
            'reg_show_password'                      => 1,
            'reg_show_username'                      => 0,
            'reg_show_first_name'                    => 0,
            'reg_show_last_name'                     => 0,
            'reg_show_phone'                         => 0,
            'reg_required_icon_phone'                => 0,
            'reg_show_password_confirm'              => 0,
            'login_identity'                         => 'username_email',
            'login_show_username'                    => 1,
            'login_show_password'                    => 1,
            'passkey_passwordless_enabled'           => 0,
            'two_factor_enabled'                     => 0,
            'two_factor_totp_enabled'                => 0,
            'two_factor_passkey_enabled'             => 0,
            'two_factor_sms_enabled'                 => 0,
            'two_factor_email_enabled'               => 0,
            'two_factor_required_roles'              => array(),
            'two_factor_grace_enabled'               => 0,
            'registration_access_mode'               => 'open',
            'hide_admin_bar_roles'                   => array(),
            'protected_page_ids'                     => array(),
            'protected_page_access_mode'             => 'logged_in',
            'protected_page_roles'                   => array(),
            'protected_page_unauthorized_action'     => 'redirect',
        );
        update_option( 'hmdia_registration_settings', array_replace( $settings, $reset ) );
        update_option( 'hmdia_registration_emergency_reset_at', time(), false );
        HMDIA_Registration_Settings::clear_cache();
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'activity' ) ) ) {
            HMDIA_Registration_Features::pro_class( 'activity' )::log( 'emergency_reset', 'success', array( 'user_id' => get_current_user_id(), 'user_login' => wp_get_current_user()->user_login ) );
        }
    }

    public function handle_emergency_reset() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to reset authentication restrictions.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_emergency_reset' );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }

        self::emergency_reset();
        $url = add_query_arg( array( 'page' => 'hmdia-registration-settings', 'emergency_reset' => '1' ), admin_url( 'admin.php' ) );
        wp_safe_redirect( $url . '#tools' );
        exit;
    }

    public function register_cli() {
        if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
            WP_CLI::add_command( 'hmdia-login', 'HMDIA_Registration_Diagnostics_CLI' );
        }
    }
}

if ( ! class_exists( 'HMDIA_Registration_Diagnostics_CLI' ) ) {
    class HMDIA_Registration_Diagnostics_CLI {
        /** Display the redacted HMDIA authentication diagnostic report. */
        public function diagnostics() {
            WP_CLI::line( wp_json_encode( HMDIA_Registration_Diagnostics::redacted_report(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
        }

        /** Display Core/Pro/module availability without exposing license secrets. */
        public function status() {
            WP_CLI::line( wp_json_encode( HMDIA_Registration_Diagnostics::product_status(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
        }

        /** Disable authentication restrictions without deleting users or design settings. */
        public function emergency_reset( $args, $assoc_args ) {
            if ( empty( $assoc_args['yes'] ) ) {
                WP_CLI::error( 'Re-run with --yes to disable HMDIA authentication restrictions.' );
            }
            HMDIA_Registration_Diagnostics::emergency_reset();
            WP_CLI::success( 'HMDIA authentication restrictions were disabled. User accounts and design settings were preserved.' );
        }
    }
}
