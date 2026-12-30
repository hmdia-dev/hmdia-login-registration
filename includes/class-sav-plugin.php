<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class HMDIA_Registration_Plugin {
    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function activate() {
        // Use actual option absence as the fresh-install signal. An empty array
        // can be legitimate/corrupt legacy data, while `false` means uninstall
        // cleanup (or a brand-new site) really removed the plugin settings.
        $existing      = get_option( 'hmdia_registration_settings', false );
        $fresh_install = false === $existing;
        $seed          = is_array( $existing ) ? $existing : array();
        $seed_sender   = $fresh_install && false === HMDIA_Registration_Compatibility::get_option( 'hmdia_registration_schema_version', false );

        if ( $fresh_install ) {
            $seed = array(
                'reg_show_first_name'               => 1,
                'reg_show_last_name'                => 1,
                'reg_show_username'                 => 1,
                'reg_required_icon_first_name'      => 1,
                'reg_required_icon_last_name'       => 1,
                'signin_email_code_enabled'         => 1,
                'signin_email_code_free_configured' => 1,
                'signin_magic_link_free_configured' => 1,
                'signin_magic_link_enabled'         => 1,
                'login_alternate_methods_per_row'   => 2,
                'woo_popup_login_redirect_type'     => 'reload',
                'two_factor_enabled'                => 1,
                'two_factor_totp_enabled'           => 1,
                'email_account_deleted_user_active' => 1,
                'reg_field_order'                   => array(
                    'layout2:start:registration-names',
                    'first_name',
                    'last_name',
                    'layout2:end:registration-names',
                    'username',
                    'email',
                    'phone',
                    'password',
                    'password_confirm',
                ),
            );
        }

        if ( $seed_sender ) {
            $seed['email_from_name'] = sanitize_text_field( wp_specialchars_decode( get_option( 'blogname', '' ), ENT_QUOTES ) );
        }
        $settings = wp_parse_args( $seed, HMDIA_Registration_Settings::defaults() );
        if ( ! array_key_exists( 'email_from_email', $seed ) ) {
            // Keep the WordPress or SMTP sender until an address is explicitly saved.
            unset( $settings['email_from_email'] );
        }
        update_option( 'hmdia_registration_settings', $settings );
        if ( $fresh_install ) {
            HMDIA_Registration_Dashboard_Roles::remember_roles( true );
        } else {
            // Copies saved while the plugin was off show the shortcodes as text.
            HMDIA_Registration_Cache_Compatibility::pages_changed( array(), $settings );
        }

        if ( $seed_sender ) {
            add_option( 'hmdia_registration_email_sender_suggestion', '1', '', false );
        }
        if ( $fresh_install ) {
            add_option( HMDIA_Registration_Contact_Form::LEGACY_SPAM_OPTION, HMDIA_Registration_Contact_Form::SPAM_DEFAULTS, '', false );
            // Browser navigation belongs to this installation, not an older
            // installation that happened to use the same admin address.
            update_option( 'hmdia_registration_admin_view_state', array( 'id' => wp_generate_uuid4(), 'legacy' => false ), false );
            // Fresh defaults already match the current schema; marking them as
            // current prevents legacy upgrade migrations from rewriting them on
            // the request immediately after activation.
            update_option( 'hmdia_registration_schema_version', HMDIA_Registration_Settings::SCHEMA_VERSION, false );
            delete_option( 'hmdia_registration_setup_wizard_status' );
            update_option( 'hmdia_registration_setup_wizard_pending', '1', false );
        }
        // Activity and Temporary Access tables are intentionally installed only
        // when those features are actually used. Activation stays lightweight.
    }

    public static function deactivate() {
        HMDIA_Registration_Compatibility::wp_clear_scheduled_hook( 'hmdia_rate_limit_cleanup' );
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'activity' ) ) ) {
            HMDIA_Registration_Features::pro_class( 'activity' )::deactivate();
        }
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'temporary-access' ) ) ) {
            HMDIA_Registration_Features::pro_class( 'temporary-access' )::deactivate();
        }
        if ( class_exists( 'HMDIA_Registration_Registration_Access' ) ) {
            HMDIA_Registration_Registration_Access::clear_pending_notification_events();
        }
        if ( class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
            HMDIA_Registration_Registration_Fields::clear_pending_upload_events( true );
        }
    }

    private function __construct() {
        add_filter( 'pre_update_option_hmdia_registration_settings', array( 'HMDIA_Registration_Forms', 'preserve_registry' ), 10, 2 );
        if ( is_admin() ) {
            add_action( 'wp_ajax_hmdia_registration_manage_form', array( 'HMDIA_Registration_Forms', 'manage' ) );
            HMDIA_Registration_User_Actions::init();
            HMDIA_Registration_Analytics::init();
            HMDIA_Registration_Dashboard_Roles::bootstrap();
        }
        new HMDIA_Registration_Settings();
        if ( is_admin() ) {
            new HMDIA_Registration_Form_Submissions();
        }
        new HMDIA_Registration_Registration_Access();
        new HMDIA_Registration_Password_Policy();
        new HMDIA_Registration_Diagnostics();
        new HMDIA_Registration_Access_Control();
        new HMDIA_Registration_Account();
        HMDIA_Registration_Account_Routes::register();
        $frontend = new HMDIA_Registration_Frontend();
        $contact_form = new HMDIA_Registration_Contact_Form( $frontend );
        $GLOBALS['hmdia_registration_contact_form_instance'] = $contact_form;
        new HMDIA_Registration_WooCommerce( $frontend );
        add_filter( 'wp_authenticate_user', array( $this, 'block_unverified_users' ), 20, 2 );
        add_action( 'login_init', array( $this, 'redirect_native_authentication' ), 0 );
        // Do not filter `login_url` globally. Some themes, plugins, and HMDIA
        // Pro use wp_login_url() as a real form/challenge endpoint. Rewriting it
        // can make credentials post to a normal page or move a verified primary
        // login away from its pending 2FA screen. Browser GET requests are
        // redirected safely by redirect_native_authentication() instead.
        add_filter( 'register_url', array( $this, 'filter_registration_url' ), 20 );
        add_filter( 'lostpassword_url', array( $this, 'filter_lostpassword_url' ), 20, 2 );
        add_filter( 'logout_redirect', array( $this, 'logout_redirect' ), 10, 3 );
        add_filter( 'login_redirect', array( $this, 'login_redirect' ), 20, 3 );
        add_filter( 'allowed_redirect_hosts', array( $this, 'allowed_redirect_hosts' ), 20 );
        add_action( 'wp_login', array( $this, 'record_login' ), 10, 2 );
        add_filter( 'show_admin_bar', array( $this, 'filter_admin_bar_visibility' ), 20 );
        // The same role policy also protects the dashboard. Priority 1 lets
        // Pro's mandatory 2FA enrollment guard (priority 0) choose its secure
        // enrollment destination before the general role restriction runs.
        add_action( 'admin_init', array( $this, 'restrict_admin_access_by_role' ), 1 );
    }


    public function record_login( $user_login, $user ) {
        // Neutral lifecycle event; Pro's Sessions module may record analytics.
        do_action( 'hmdia_user_logged_in', $user_login, $user );
    }


    public function filter_admin_bar_visibility( $show ) {
        if ( ! $show || ! is_user_logged_in() ) {
            return $show;
        }

        $user = wp_get_current_user();
        if ( ! $user || ! $user->exists() ) {
            return $show;
        }

        if ( $this->protected_administrator( $user ) ) {
            return $show;
        }

        return HMDIA_Registration_Dashboard_Roles::user_is_restricted( $user ) ? false : $show;
    }


    /**
     * Never let a role-picker mistake remove access from a real administrator,
     * super administrator, or a custom administrative role.
     */
    private function protected_administrator( WP_User $user ) {
        $roles = array_map( 'sanitize_key', (array) $user->roles );
        return in_array( 'administrator', $roles, true )
            || user_can( $user, 'manage_options' )
            || ( function_exists( 'is_super_admin' ) && is_super_admin( $user->ID ) );
    }



    /**
     * Background request controllers are not dashboard screens. Their own
     * nonce and capability checks remain authoritative, and blocking them here
     * would break front-end forms, uploads, and integrations.
     */
    private function is_allowed_restricted_admin_endpoint() {
        if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
            || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
            || ( defined( 'DOING_AJAX' ) && DOING_AJAX )
            || ( defined( 'DOING_CRON' ) && DOING_CRON )
            || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
            || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return true;
        }

        global $pagenow;
        return in_array(
            (string) $pagenow,
            array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php', 'load-scripts.php', 'load-styles.php' ),
            true
        );
    }


    /**
     * If Pro requires first-time 2FA enrollment and no published Account page
     * exists, its only safe recovery screen is the user's own Profile page.
     * Allow only that narrow, temporary exception; Pro applies its own guard.
     */
    private function is_required_enrollment_profile( WP_User $user ) {
        global $pagenow;
        if ( 'profile.php' !== (string) $pagenow
            || ! class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) )
            || ! is_callable( array( HMDIA_Registration_Features::pro_class( 'strong-auth' ), 'user_must_enroll' ) )
            || ! HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_must_enroll( $user ) ) {
            return false;
        }

        $enrollment_url = is_callable( array( HMDIA_Registration_Features::pro_class( 'strong-auth' ), 'enrollment_url' ) ) ? HMDIA_Registration_Features::pro_class( 'strong-auth' )::enrollment_url( $user ) : '';
        return $this->is_wordpress_admin_destination( $enrollment_url );
    }


    private function restricted_admin_redirect_url() {
        $fallback = home_url( '/' );
        $target   = '';

        // Use only a published front-end Account page. Draft/private pages can
        // produce a second access error for the restricted user.
        $account_page_id = class_exists( 'HMDIA_Registration_Settings' ) ? absint( HMDIA_Registration_Settings::get( 'account_page_id' ) ) : 0;
        if ( $account_page_id && 'page' === get_post_type( $account_page_id ) && 'publish' === get_post_status( $account_page_id ) ) {
            $target = get_permalink( $account_page_id );
        }

        $target = wp_validate_redirect( $target ? $target : $fallback, $fallback );
        return $this->is_wordpress_admin_destination( $target ) ? $fallback : $target;
    }


    /**
     * Block normal wp-admin screens for every role that is not selected. This is
     * an access routing guard, not a replacement for WordPress capability/nonces.
     */
    public function restrict_admin_access_by_role() {
        if ( ! is_admin() || ! is_user_logged_in()
            || ( function_exists( 'hmdia_registration_emergency_recovery_mode' ) && hmdia_registration_emergency_recovery_mode() )
            || $this->is_allowed_restricted_admin_endpoint() ) {
            return;
        }

        $user = wp_get_current_user();
        if ( ! ( $user instanceof WP_User ) || ! $user->exists()
            || $this->protected_administrator( $user )
            || ! HMDIA_Registration_Dashboard_Roles::user_is_restricted( $user )
            || $this->is_required_enrollment_profile( $user ) ) {
            return;
        }

        wp_safe_redirect( $this->restricted_admin_redirect_url(), 302, 'HMDIA' );
        exit;
    }


    private function native_routing_available() {
        return class_exists( 'HMDIA_Registration_Settings' )
            && ! ( function_exists( 'hmdia_registration_emergency_recovery_mode' ) && hmdia_registration_emergency_recovery_mode() );
    }

    private function native_login_target() {
        // Keep the stored switch and destination for sites upgrading from the combined setting.
        return HMDIA_Registration_Settings::get( 'redirect_wordpress_auth_to_hmdia' )
            ? HMDIA_Registration_Settings::wordpress_login_redirect_url()
            : '';
    }

    private function safe_requested_redirect() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only native login routing; action is allowlisted, redirect URL is validated, and no account or settings are changed here.
        if ( empty( $_REQUEST['redirect_to'] ) || ! is_string( $_REQUEST['redirect_to'] ) ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only native login routing; action is allowlisted, redirect URL is validated, and no account or settings are changed here.
        return wp_validate_redirect( esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ), '' );
    }

    /**
     * Determine whether a safe redirect destination points into this site's
     * WordPress administration area, including multisite network/user admin.
     */
    private function is_wordpress_admin_destination( $redirect ) {
        return class_exists( 'HMDIA_Registration_Settings' ) && HMDIA_Registration_Settings::is_wordpress_admin_destination( $redirect );
    }

    private function native_registration_target() {
        $page_id = absint( HMDIA_Registration_Settings::get( 'registration_page_id' ) );
        $page = $page_id ? get_post( $page_id ) : null;
        if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type || 'publish' !== $page->post_status
            || '' !== $page->post_password || ! is_post_publicly_viewable( $page )
            || HMDIA_Registration_Access_Control::is_account_page( $page ) ) {
            return '';
        }

        if ( ! HMDIA_Registration_Auth_Pages::has_shortcode( $page, 'hmdia_registration_register' ) ) {
            return '';
        }

        $target = get_permalink( $page );
        if ( ! $target ) {
            return '';
        }

        $login = site_url( 'wp-login.php', 'login' );
        if ( untrailingslashit( (string) wp_parse_url( $login, PHP_URL_PATH ) ) !== untrailingslashit( (string) wp_parse_url( $target, PHP_URL_PATH ) ) ) {
            return $target;
        }

        // Plain permalinks can share the site root with a query-based login URL.
        // Only allow a distinct, assigned page. Keep the loop guard for ambiguous routes.
        wp_parse_str( (string) wp_parse_url( $login, PHP_URL_QUERY ), $login_args );
        wp_parse_str( (string) wp_parse_url( $target, PHP_URL_QUERY ), $page_args );
        if ( empty( $login_args ) || ( $page_args['page_id'] ?? '' ) !== (string) $page_id ) {
            return '';
        }
        foreach ( $login_args as $key => $value ) {
            if ( array_key_exists( $key, $page_args ) && ( 'page_id' !== $key || ! is_numeric( $value ) || absint( $value ) === $page_id ) ) {
                return '';
            }
        }
        return $target;
    }

    /** Read the destinations for ordinary WordPress login-screen visits. */
    public function admin_native_auth_redirect_urls() {
        if ( ! $this->native_routing_available() ) {
            return array();
        }

        return array(
            'login'          => esc_url_raw( wp_validate_redirect( $this->native_login_target(), '' ) ),
            'registration'   => esc_url_raw( wp_validate_redirect( $this->native_registration_target(), '' ) ),
            'password_reset' => '',
        );
    }

    /**
     * Redirect public authentication screens. WordPress still processes
     * submissions, reset links, recovery and interim authentication.
     */
    public function redirect_native_authentication() {
        if ( ! $this->native_routing_available() ) {
            return;
        }

        // Never redirect a credential submission. Front-end and third-party
        // login forms may legitimately post to wp-login.php even when the
        // visible login screen lives elsewhere. Redirecting that POST discards
        // the authentication attempt before WordPress can process it.
        $request_method = HMDIA_Registration_Security::request_method( 'GET' );
        if ( ! in_array( $request_method, array( 'GET', 'HEAD' ), true ) ) {
            return;
        }

        // HMDIA Pro's native second-factor challenge must remain on wp-login.php.
        // Its short-lived token represents an already verified primary factor;
        // moving it to the public destination would strand the login midway.
        if ( HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_native_2fa_flow', 'sav_native_2fa_flow' ) ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only native login routing; action is allowlisted, redirect URL is validated, and no account or settings are changed here.
        $action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login';
        $action = $action ? $action : 'login';
        // Native password recovery, reset links and other WordPress actions stay on WordPress.
        if ( ! in_array( $action, array( 'login', 'register' ), true ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only native login routing; action is allowlisted, redirect URL is validated, and no account or settings are changed here.
        $reauth = ! empty( $_REQUEST['reauth'] );
        $logged_out_admin_request = $reauth && ! is_user_logged_in() && $this->is_wordpress_admin_destination( $this->safe_requested_redirect() );
        // WordPress recognizes reset links and confirmation screens from query markers even without an action.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only native login routing; action is allowlisted, redirect URL is validated, and no account or settings are changed here.
        if ( isset( $_GET['key'] ) || isset( $_GET['checkemail'] ) || isset( $_REQUEST['interim-login'] ) || ( $reauth && ! $logged_out_admin_request ) ) {
            return;
        }

        $target = 'register' === $action ? $this->native_registration_target() : $this->native_login_target();
        $target = wp_validate_redirect( $target, '' );
        if ( '' === $target ) {
            return;
        }
        if ( 'login' === $action && isset( $_GET['loggedout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $target = self::signed_out_url( $target );
        }
        $redirect_to = $this->safe_requested_redirect();
        if ( $redirect_to ) {
            $target = add_query_arg( 'redirect_to', $redirect_to, $target );
        }
        if ( wp_safe_redirect( $target, 302, 'Access' ) ) {
            exit;
        }
    }

    /**
     * Retained as a public compatibility method for integrations that called it
     * directly before 2.0.3. HMDIA no longer hooks the global login_url filter,
     * because login endpoints must remain valid POST/2FA endpoints.
     */
    public function filter_login_url( $login_url, $redirect, $force_reauth ) {
        return $login_url;
    }

    public function filter_registration_url( $registration_url ) {
        return $registration_url;
    }

    public function filter_lostpassword_url( $lostpassword_url, $redirect ) {
        return $lostpassword_url;
    }

    public function logout_redirect( $redirect_to, $requested_redirect_to, $user ) {
        $configured = HMDIA_Registration_Settings::redirect_destination_url( 'redirect_after_logout', $requested_redirect_to );
        if ( ! $configured ) {
            return $redirect_to;
        }
        return self::signed_out_url( $configured );
    }

    /** Let the login page confirm that signing out worked. */
    private static function signed_out_url( $url ) {
        $login = (string) HMDIA_Registration_Settings::auth_page_url( 'login' );
        return $login && untrailingslashit( $login ) === untrailingslashit( $url ) ? add_query_arg( 'hmdia_registration_signed_out', '1', $url ) : $url;
    }

    public function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
        if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
            return $redirect_to;
        }

        $role_redirect = HMDIA_Registration_Settings::role_redirect_destination_url( $user, $requested_redirect_to );
        if ( $role_redirect ) {
            return $role_redirect;
        }

        $administrator_redirect = HMDIA_Registration_Settings::administrator_login_redirect( $user, $requested_redirect_to );
        if ( $administrator_redirect ) {
            return $administrator_redirect;
        }

        if ( $requested_redirect_to && class_exists( 'HMDIA_Registration_Account' ) ) {
            $account_url = HMDIA_Registration_Account::page_url();
            if ( $account_url && untrailingslashit( $account_url ) === untrailingslashit( wp_validate_redirect( $requested_redirect_to, '' ) ) ) {
                return $account_url;
            }
        }

        $configured = HMDIA_Registration_Settings::redirect_destination_url( 'redirect_after_login', $requested_redirect_to );
        return $configured ? $configured : $redirect_to;
    }

    public function allowed_redirect_hosts( $hosts ) {
        $hosts = is_array( $hosts ) ? $hosts : array();
        return array_values( array_unique( array_merge( $hosts, HMDIA_Registration_Settings::external_redirect_hosts() ) ) );
    }


    public function block_unverified_users( $user, $password ) {
        if ( function_exists( 'hmdia_registration_emergency_recovery_mode' ) && hmdia_registration_emergency_recovery_mode() ) {
            return $user;
        }
        if ( ! ( $user instanceof WP_User ) ) {
            return $user;
        }

        $verified = get_user_meta( $user->ID, 'hmdia_registration_email_verified', true );
        if ( '0' === (string) $verified ) {
            // Core calls wp_authenticate_user before checking the password.
            if ( ! is_string( $password ) || ! wp_check_password( $password, $user->user_pass, $user->ID ) ) {
                return new WP_Error( 'incorrect_password', __( 'The sign-in details are incorrect.', 'hmdia-login-registration' ) );
            }
            return new WP_Error( 'sav_unverified', __( 'Please verify your email address before signing in.', 'hmdia-login-registration' ) );
        }

        return $user;
    }
}
