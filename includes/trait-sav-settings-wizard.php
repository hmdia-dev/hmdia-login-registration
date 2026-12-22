<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Lightweight first-run setup wizard.
 *
 * The wizard writes directly to the normal sav_settings option and deliberately
 * exposes only the small Free-tier setup surface. It does not maintain a second
 * configuration store.
 */
trait HMDIA_Registration_Settings_Wizard {
    /** Open onboarding only from WordPress's successful single-activation redirect. */
    public static function prepare_setup_wizard_activation_redirect( $network_wide = false ) {
        if ( $network_wide || ! is_admin() || is_network_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return;
        }
        if ( ! current_user_can( 'activate_plugins' ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Called by the activation hook after WordPress verifies the activation nonce and capability; these values only identify the single-plugin UI flow.
        $action = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The activation request is already authorized by WordPress; match this plugin before altering its success destination.
        $plugin = isset( $_GET['plugin'] ) && is_string( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : '';
        if ( 'activate' !== $action || plugin_basename( HMDIA_REGISTRATION_FILE ) !== $plugin ) {
            return;
        }
        add_filter( 'wp_redirect', array( __CLASS__, 'setup_wizard_activation_redirect' ) );
    }

    public static function setup_wizard_activation_redirect( $location ) {
        $destination = wp_parse_url( $location );
        $plugins_url = wp_parse_url( self_admin_url( 'plugins.php' ) );
        if ( ! is_array( $destination ) || ! is_array( $plugins_url ) ) {
            return $location;
        }
        foreach ( array( 'scheme', 'host', 'port', 'path' ) as $part ) {
            if ( ( isset( $destination[ $part ] ) ? $destination[ $part ] : '' ) !== ( isset( $plugins_url[ $part ] ) ? $plugins_url[ $part ] : '' ) ) {
                return $location;
            }
        }
        $query = array();
        wp_parse_str( isset( $destination['query'] ) ? $destination['query'] : '', $query );
        if ( ! isset( $query['activate'] ) || 'true' !== $query['activate'] || isset( $query['error'] ) || isset( $query['activate-multi'] ) ) {
            return $location;
        }
        remove_filter( 'wp_redirect', array( __CLASS__, 'setup_wizard_activation_redirect' ) );
        return add_query_arg( array( 'page' => 'hmdia-registration-settings', 'sav_setup_wizard' => '1' ), admin_url( 'admin.php' ) );
    }

    private function register_setup_wizard_hooks() {
        add_action( 'wp_ajax_hmdia_registration_setup_wizard_create_pages', array( $this, 'setup_wizard_create_pages' ) );
        add_action( 'wp_ajax_hmdia_registration_setup_wizard_save', array( $this, 'setup_wizard_save' ) );
        add_action( 'admin_post_hmdia_registration_setup_wizard_save', array( $this, 'setup_wizard_save' ) );
        add_action( 'admin_post_hmdia_registration_setup_wizard_skip', array( $this, 'setup_wizard_skip' ) );
    }

    /** Document SQLite's storage requirement on the settings and setup screens. */
    private function render_sqlite_compatibility_notice() {
        if ( ! current_user_can( 'manage_options' ) || ! HMDIA_Registration_Security::uses_sqlite() ) {
            return;
        }
        ?>
        <div class="notice notice-info inline is-dismissible hmdia-registration-sqlite-notice">
            <p><?php esc_html_e( 'HMDIA Login & Registration uses a separate security lock file in the SQLite database directory. Keep that directory writable by WordPress and on storage that supports SQLite locking.', 'hmdia-login-registration' ); ?></p>
        </div>
        <?php
    }

    public function register_setup_wizard_page() {
        add_submenu_page(
            null,
            __( 'HMDIA Setup Wizard', 'hmdia-login-registration' ),
            __( 'HMDIA Setup Wizard', 'hmdia-login-registration' ),
            'manage_options',
            'hmdia-registration-setup-wizard',
            array( $this, 'setup_wizard_legacy_page' )
        );
    }

    private function setup_wizard_url( $args = array() ) {
        $query = array_merge(
            array(
                'page'             => 'hmdia-registration-settings',
                'sav_setup_wizard' => '1',
            ),
            is_array( $args ) ? $args : array()
        );
        return add_query_arg( $query, admin_url( 'admin.php' ) );
    }

    public function setup_wizard_legacy_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        wp_safe_redirect( $this->setup_wizard_url() );
        exit;
    }

    public function enqueue_setup_wizard_assets() {
        $wizard_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/setup-wizard.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-setup-wizard', HMDIA_REGISTRATION_URL . 'assets/css/setup-wizard.css', array( 'hmdia-registration-admin' ), $wizard_css_version );
        hmdia_registration_enqueue_browser_compat();
        $wizard_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/setup-wizard.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-setup-wizard', HMDIA_REGISTRATION_URL . 'assets/js/setup-wizard.js', array( 'hmdia-registration-browser-compat', hmdia_registration_turnstile_layout_handle() ), $wizard_js_version, true );
        wp_localize_script(
            'hmdia-registration-setup-wizard',
            'hmdiaRegistrationWizardSelect',
            array(
                'choose' => __( 'Select a role', 'hmdia-login-registration' ),
                'pagesReady' => __( 'All HMDIA pages are ready.', 'hmdia-login-registration' ),
                'pagesNeeded' => __( 'The wizard can reuse published pages or create new public pages.', 'hmdia-login-registration' ),
            )
        );
    }

    private function setup_wizard_page_rows( $settings = null ) {
        $definitions = array(
            'login' => array(
                'label'     => __( 'Login', 'hmdia-login-registration' ),
                'shortcode' => '[hmdia_login]',
            ),
            'registration' => array(
                'label'     => __( 'Registration', 'hmdia-login-registration' ),
                'shortcode' => '[hmdia_register]',
            ),
            'password_reset' => array(
                'label'     => __( 'Password reset', 'hmdia-login-registration' ),
                'shortcode' => '[hmdia_reset_password]',
            ),
            'account' => array(
                'label'     => __( 'Account', 'hmdia-login-registration' ),
                'shortcode' => '[hmdia_account]',
            ),
        );
        $status = self::admin_auth_page_status( $settings );
        $rows   = array();

        foreach ( $definitions as $key => $definition ) {
            $page_status = isset( $status[ $key ] ) && is_array( $status[ $key ] ) ? $status[ $key ] : array();
            $page_id     = ! empty( $page_status['page_id'] ) ? absint( $page_status['page_id'] ) : 0;
            $ready       = ! empty( $page_status['published'] ) && empty( $page_status['password_protected'] ) && ! empty( $page_status['has_shortcode'] );
            $title       = $page_id ? get_the_title( $page_id ) : '';
            if ( ! is_string( $title ) || '' === trim( $title ) ) {
                $title = $ready ? $definition['label'] : __( 'Not configured', 'hmdia-login-registration' );
            }
            $rows[ $key ] = array(
                'key'       => $key,
                'label'     => $definition['label'],
                'shortcode' => $definition['shortcode'],
                'page_id'   => $page_id,
                'title'     => $title,
                'ready'     => $ready,
            );
        }

        return $rows;
    }

    private function setup_wizard_login_redirect_available( $rows, $settings ) {
        // An enabled redirect must remain possible to turn off if its page goes missing.
        return ! empty( $rows['login']['ready'] ) || ! empty( $settings['redirect_wordpress_auth_to_hmdia'] );
    }

    private function setup_wizard_page_payload( $rows ) {
        $data = array();
        foreach ( $rows as $key => $row ) {
            $data[ $key ] = array(
                'label'     => $row['label'],
                'shortcode' => $row['shortcode'],
                'title'     => $row['title'],
                'ready'     => ! empty( $row['ready'] ),
            );
        }
        return $data;
    }

    private function setup_wizard_request_is_ajax() {
        return function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
    }

    private function setup_wizard_verify_request() {
        if ( ! current_user_can( 'manage_options' ) ) {
            if ( $this->setup_wizard_request_is_ajax() ) {
                wp_send_json_error( array( 'message' => __( 'You are not allowed to change these settings.', 'hmdia-login-registration' ) ), 403 );
            }
            wp_die( esc_html__( 'You are not allowed to change these settings.', 'hmdia-login-registration' ) );
        }

        if ( $this->setup_wizard_request_is_ajax() ) {
            $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_setup_wizard' );
            if ( false === $hmdia_nonce_result ) {
                wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
            }
        } else {
            $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_setup_wizard' );
            if ( false === $hmdia_nonce_result ) {
                wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
            }
        }
        HMDIA_Registration_Security::require_post_shape( array( 'nonce', '_wpnonce', 'wizard_step', 'sav_wizard_create_pages' ), array( 'wizard' ) );
        $wizard = HMDIA_Registration_Security::post_array( 'wizard' );
        if ( null !== $wizard ) {
            self::require_settings_shape( $wizard );
        }

    }

    private function prepare_setup_wizard_pages() {
        self::persist_auth_page_defaults_after_authorization();
        $missing = $this->missing_default_auth_page_keys();
        $result  = array( 'created' => 0, 'existing' => 0, 'failed' => 0 );
        if ( ! empty( $missing ) ) {
            $result = $this->create_default_auth_pages( $missing, 'publish' );
        }
        $this->enable_created_auth_page_prompts();

        $result['error_code'] = '';
        if ( ! empty( $result['assignments_failed'] ) ) {
            $result['error_code'] = 'pages_assignment_failed';
        } elseif ( ! empty( $result['failed'] ) ) {
            $result['error_code'] = 'pages_create_failed';
        }
        return $result;
    }

    private function setup_wizard_page_failure_messages() {
        return array(
            'pages_assignment_failed' => __( 'One or more pages were prepared, but their assignments could not be saved. Review Page Setup and try again.', 'hmdia-login-registration' ),
            'pages_create_failed'     => __( 'Some pages could not be prepared. Review their status below.', 'hmdia-login-registration' ),
        );
    }

    private function redirect_after_setup_wizard_page_creation( $error_code ) {
        $args = array( 'step' => 2 );
        if ( $error_code ) {
            $args['wizard_error'] = $error_code;
        }
        wp_safe_redirect( $this->setup_wizard_url( $args ) );
        exit;
    }

    public function setup_wizard_create_pages() {
        $this->setup_wizard_verify_request();
        $result = $this->prepare_setup_wizard_pages();

        if ( $this->setup_wizard_request_is_ajax() ) {
            $errors = $this->setup_wizard_page_failure_messages();
            $settings = self::connect_auth_page_urls( self::get_saved() );
            $rows = $this->setup_wizard_page_rows( $settings );
            wp_send_json_success(
                array(
                    'message'      => $errors[ $result['error_code'] ] ?? __( 'HMDIA pages are ready.', 'hmdia-login-registration' ),
                    'pages'        => $this->setup_wizard_page_payload( $rows ),
                    'pagesReady'   => self::admin_auth_pages_ready( $settings ),
                    'redirectReady'=> $this->setup_wizard_login_redirect_available( $rows, $settings ),
                    'loginDestination' => self::wordpress_login_redirect_destination_status( $settings ),
                    'created'      => isset( $result['created'] ) ? absint( $result['created'] ) : 0,
                    'existing'     => isset( $result['existing'] ) ? absint( $result['existing'] ) : 0,
                    'failed'       => isset( $result['failed'] ) ? absint( $result['failed'] ) : 0,
                )
            );
        }

        $this->redirect_after_setup_wizard_page_creation( $result['error_code'] );
    }

    private function setup_wizard_error( $message, $code = 'invalid_settings' ) {
        if ( $this->setup_wizard_request_is_ajax() ) {
            wp_send_json_error(
                array(
                    'code'    => sanitize_key( $code ),
                    'message' => $message,
                ),
                400
            );
        }

        $url = $this->setup_wizard_url(
            array(
                'wizard_error' => sanitize_key( $code ),
                'step'         => in_array( $code, array( 'pages_required', 'login_destination_required' ), true ) ? 2 : ( 'email_invalid' === $code ? 3 : 6 ),
            )
        );
        wp_safe_redirect( $url );
        exit;
    }

    private function persist_setup_wizard_option( $name, $expected, $autoload = null ) {
        // WordPress returns false both on a failed write and when the option is
        // already equal to the requested value. Accept only the confirmed result.
        return update_option( $name, $expected, $autoload ) || $expected === get_option( $name, null );
    }

    public function setup_wizard_save() {
        $this->setup_wizard_verify_request();

        // Native no-JavaScript fallback for the page-recovery button.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- setup_wizard_verify_request() has already checked manage_options and the setup-wizard nonce.
        if ( ! $this->setup_wizard_request_is_ajax() && ! empty( $_POST['sav_wizard_create_pages'] ) ) {
            $result = $this->prepare_setup_wizard_pages();
            $this->redirect_after_setup_wizard_page_creation( $result['error_code'] );
        }

        // Finishing is intentionally a final-step action. The UI hides the
        // submit control on steps 1-5, and this server-side check prevents a
        // stale DOM, browser extension, or crafted early-step submission from
        // completing the wizard before the review step is reached.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- setup_wizard_verify_request() has already checked manage_options and the setup-wizard nonce.
        $submitted_step = isset( $_POST['wizard_step'] ) ? absint( $_POST['wizard_step'] ) : 0;
        if ( 6 !== $submitted_step ) {
            $this->setup_wizard_error(
                __( 'Finish Setup is available only on the final review step.', 'hmdia-login-registration' ),
                'finish_step_required'
            );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- setup_wizard_verify_request() has already checked manage_options and the setup-wizard nonce. Wizard input is type-checked and unslashed once; each allowed wizard setting is sanitized before saving.
        $input   = isset( $_POST['wizard'] ) && is_array( $_POST['wizard'] ) ? self::sanitize_settings_input( wp_unslash( $_POST['wizard'] ) ) : array();
        $current = wp_parse_args( (array) get_option( 'hmdia_registration_settings', array() ), self::defaults() );
        $out     = self::connect_auth_page_urls( $current );

        if ( array_key_exists( 'redirect_wordpress_auth_to_hmdia', $input )
            && $this->setup_wizard_login_redirect_available( $this->setup_wizard_page_rows( $out ), $out ) ) {
            $redirect_enabled = ! empty( $input['redirect_wordpress_auth_to_hmdia'] );
            if ( $redirect_enabled && empty( $current['redirect_wordpress_auth_to_hmdia'] ) && '' === self::wordpress_login_redirect_url( $out ) ) {
                $this->setup_wizard_error(
                    __( 'The saved login destination is unavailable. Restore it or leave the WordPress login redirect off.', 'hmdia-login-registration' ),
                    'login_destination_required'
                );
            }
            $out['redirect_wordpress_auth_to_hmdia'] = $redirect_enabled ? 1 : 0;
        }

        $email_errors = array(
            'email_from_email'   => __( 'Enter a valid sender email address or leave it blank.', 'hmdia-login-registration' ),
            'admin_notify_email' => __( 'Enter a valid admin notification email address or leave it blank.', 'hmdia-login-registration' ),
        );
        foreach ( $email_errors as $key => $message ) {
            if ( ! array_key_exists( $key, $input ) ) {
                continue;
            }
            $address = trim( (string) $input[ $key ] );
            if ( '' !== $address && ! is_email( $address ) ) {
                $this->setup_wizard_error( $message, 'email_invalid' );
            }
            $out[ $key ] = sanitize_email( $address );
        }
        if ( array_key_exists( 'email_from_name', $input ) ) {
            $out['email_from_name'] = sanitize_text_field( (string) $input['email_from_name'] );
        }

        $roles = self::registration_roles();
        $role  = isset( $input['registration_role'] ) ? sanitize_key( (string) $input['registration_role'] ) : sanitize_key( (string) $current['registration_role'] );
        if ( ! isset( $roles[ $role ] ) ) {
            $role = self::registration_role_fallback( $roles );
        }
        $out['registration_role'] = $role;

        // The Free wizard configures verification for the Email & Password
        // registration model only. If a paid Passwordless/Phone model is already
        // stored, preserve it instead of silently replacing an advanced setup.
        $registration_method = isset( $current['registration_method'] ) ? sanitize_key( (string) $current['registration_method'] ) : 'password';
        if ( 'password' === $registration_method ) {
            $verification = isset( $input['registration_verification_method'] ) ? sanitize_key( (string) $input['registration_verification_method'] ) : 'none';
            if ( ! in_array( $verification, array( 'none', 'email_otp', 'magic_link' ), true ) ) {
                $verification = 'none';
            }
            $out['registration_verification_method'] = $verification;
            $out['registration_verification']        = 'email_otp' === $verification ? 1 : 0;
            $out['registration_verification_link']   = 'magic_link' === $verification ? 1 : 0;
            $out['registration_verification_sms']    = 0;
            $out['email_registration_otp_active']    = 'email_otp' === $verification ? 1 : 0;
            $out['email_registration_link_active']   = 'magic_link' === $verification ? 1 : 0;
        }

        $out['honeypot_enabled'] = ! empty( $input['honeypot_enabled'] ) ? 1 : 0;

        $provider = isset( $input['captcha_provider'] ) ? sanitize_key( (string) $input['captcha_provider'] ) : 'none';
        if ( ! in_array( $provider, array( 'none', 'recaptcha_v3', 'turnstile' ), true ) ) {
            $provider = 'none';
        }

        $credential_keys = array( 'recaptcha_site_key', 'recaptcha_secret_key', 'turnstile_site_key', 'turnstile_secret_key' );
        foreach ( $credential_keys as $credential_key ) {
            if ( array_key_exists( $credential_key, $input ) ) {
                $out[ $credential_key ] = sanitize_text_field( (string) $input[ $credential_key ] );
            }
        }

        if ( 'recaptcha_v3' === $provider && ( '' === trim( (string) $out['recaptcha_site_key'] ) || '' === trim( (string) $out['recaptcha_secret_key'] ) ) ) {
            $this->setup_wizard_error( __( 'Enter both Google reCAPTCHA v3 keys before enabling CAPTCHA.', 'hmdia-login-registration' ), 'captcha_keys' );
        }
        if ( 'turnstile' === $provider && ( '' === trim( (string) $out['turnstile_site_key'] ) || '' === trim( (string) $out['turnstile_secret_key'] ) ) ) {
            $this->setup_wizard_error( __( 'Enter both Cloudflare Turnstile keys before enabling CAPTCHA.', 'hmdia-login-registration' ), 'captcha_keys' );
        }
        $out['captcha_provider'] = $provider;

        if ( ! self::admin_auth_pages_ready( $out ) ) {
            $this->setup_wizard_error(
                __( 'Create or assign the required authentication pages before finishing setup.', 'hmdia-login-registration' ),
                'pages_required'
            );
        }

        // Keep secret values encrypted at rest even when the setup wizard is
        // the first settings writer on a fresh site.
        $protected_settings = HMDIA_Registration_Secrets::encrypt_settings( $out );
        if ( is_wp_error( $protected_settings ) ) {
            $this->setup_wizard_error( $protected_settings->get_error_message(), 'secret_encryption' );
        }
        $out = $protected_settings;

        if ( ! $this->persist_setup_wizard_option( 'hmdia_registration_settings', $out )
            || ! $this->persist_setup_wizard_option( 'hmdia_registration_setup_wizard_status', 'complete', false ) ) {
            $this->setup_wizard_error(
                __( 'The setup could not be saved. Review the selected options and try again.', 'hmdia-login-registration' ),
                'settings_write_failed'
            );
        }
        delete_option( 'hmdia_registration_setup_wizard_pending' );
        self::clear_cache();

        $redirect_url = admin_url( 'admin.php?page=hmdia-registration-settings&general_section=setup#general' );

        if ( $this->setup_wizard_request_is_ajax() ) {
            wp_send_json_success(
                array(
                    'redirect' => $redirect_url,
                )
            );
        }

        wp_safe_redirect( $redirect_url );
        exit;
    }

    public function setup_wizard_skip() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'hmdia-login-registration' ) );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'hmdia_registration_setup_wizard_skip' );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }

        update_option( 'hmdia_registration_setup_wizard_status', 'skipped', false );
        delete_option( 'hmdia_registration_setup_wizard_pending' );
        wp_safe_redirect( admin_url( 'admin.php?page=hmdia-registration-settings' ) );
        exit;
    }

    public function setup_wizard_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings            = self::connect_auth_page_urls( self::get_saved() );
        $rows                = $this->setup_wizard_page_rows( $settings );
        $pages_ready         = self::admin_auth_pages_ready( $settings );
        $redirect_ready      = $this->setup_wizard_login_redirect_available( $rows, $settings );
        $login_redirect_status  = self::wordpress_login_redirect_destination_status( $settings );
        $login_redirect_enabled = ! empty( $settings['redirect_wordpress_auth_to_hmdia'] );
        $stored_settings = (array) get_option( 'hmdia_registration_settings', array() );
        $sender_email = array_key_exists( 'email_from_email', $stored_settings )
            ? $settings['email_from_email']
            : sanitize_email( (string) get_option( 'admin_email', '' ) );
        $sender_name = array_key_exists( 'email_from_name', $stored_settings )
            ? $settings['email_from_name']
            : sanitize_text_field( wp_specialchars_decode( get_option( 'blogname', '' ), ENT_QUOTES ) );
        $roles               = self::registration_roles();
        $registration_method = isset( $settings['registration_method'] ) ? sanitize_key( (string) $settings['registration_method'] ) : 'password';
        $verification_locked = 'password' !== $registration_method;
        $verification        = isset( $settings['registration_verification_method'] ) ? sanitize_key( (string) $settings['registration_verification_method'] ) : 'none';
        if ( ! in_array( $verification, array( 'none', 'email_otp', 'magic_link' ), true ) ) {
            $verification = 'email_otp';
        }
        $provider = isset( $settings['captcha_provider'] ) ? sanitize_key( (string) $settings['captcha_provider'] ) : 'none';
        if ( ! in_array( $provider, array( 'none', 'recaptcha_v3', 'turnstile' ), true ) ) {
            $provider = 'none';
        }
        $start_step = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $start_step = max( 1, min( 6, $start_step ) );
        $error_code = isset( $_GET['wizard_error'] ) ? sanitize_key( wp_unslash( $_GET['wizard_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $error_messages = array(
            'login_destination_required' => __( 'The saved login destination is unavailable. Restore it or leave the WordPress login redirect off.', 'hmdia-login-registration' ),
            'email_invalid'             => __( 'Enter a valid email address or leave the field blank.', 'hmdia-login-registration' ),
            'captcha_keys'        => __( 'Both CAPTCHA keys are required for the selected provider.', 'hmdia-login-registration' ),
            'finish_step_required'=> __( 'Finish Setup is available only on the final review step.', 'hmdia-login-registration' ),
            'pages_required'      => __( 'Create or assign the required authentication pages before finishing setup.', 'hmdia-login-registration' ),
            'settings_write_failed' => __( 'The setup could not be saved. Review the selected options and try again.', 'hmdia-login-registration' ),
            'invalid_settings'    => __( 'The setup could not be saved. Review the selected options and try again.', 'hmdia-login-registration' ),
        ) + $this->setup_wizard_page_failure_messages();
        $skip_url = wp_nonce_url( admin_url( 'admin-post.php?action=hmdia_registration_setup_wizard_skip' ), 'hmdia_registration_setup_wizard_skip' );
        ?>
        <div class="wrap sav-setup-wizard" data-sav-setup-wizard data-start-step="<?php echo esc_attr( $start_step ); ?>" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-captcha-test-nonce="<?php echo esc_attr( wp_create_nonce( 'sav_test_captcha' ) ); ?>">
            <div class="sav-wizard-shell">
                <header class="sav-wizard-header">
                    <div class="sav-wizard-brand">
                        <span class="sav-wizard-logo"><img src="<?php echo esc_url( HMDIA_REGISTRATION_URL . 'assets/images/hmdia-wizard-logo.png' ); ?>" alt="" aria-hidden="true"></span>
                        <div>
                            <strong>HMDIA</strong>
                            <span><?php esc_html_e( 'Login & Registration', 'hmdia-login-registration' ); ?></span>
                        </div>
                    </div>
                    <a class="sav-wizard-skip" href="<?php echo esc_url( $skip_url ); ?>"><?php esc_html_e( 'Skip setup', 'hmdia-login-registration' ); ?></a>
                </header>
                <?php $this->render_sqlite_compatibility_notice(); ?>

                <div class="sav-wizard-progress" aria-label="<?php esc_attr_e( 'Setup progress', 'hmdia-login-registration' ); ?>">
                    <?php
                    $steps = array(
                        1 => __( 'Welcome', 'hmdia-login-registration' ),
                        2 => __( 'Pages', 'hmdia-login-registration' ),
                        3 => __( 'Basics', 'hmdia-login-registration' ),
                        4 => __( 'Verification', 'hmdia-login-registration' ),
                        5 => __( 'CAPTCHA', 'hmdia-login-registration' ),
                        6 => __( 'Finish', 'hmdia-login-registration' ),
                    );
                    foreach ( $steps as $step_number => $step_label ) :
                    ?>
                        <button type="button" class="sav-wizard-progress-step<?php echo 1 === $step_number ? ' is-active' : ''; ?>" data-wizard-progress="<?php echo esc_attr( $step_number ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: step number; 2: step label. */ __( 'Step %1$d: %2$s', 'hmdia-login-registration' ), $step_number, $step_label ) ); ?>">
                            <span class="sav-wizard-step-number"><?php echo esc_html( $step_number ); ?></span>
                            <span class="sav-wizard-step-label"><?php echo esc_html( $step_label ); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <form class="sav-wizard-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-wizard-form>
                    <input type="hidden" name="action" value="hmdia_registration_setup_wizard_save">
                    <input type="hidden" name="wizard_step" value="<?php echo esc_attr( $start_step ); ?>" data-wizard-current-step>
                    <input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'sav_setup_wizard' ) ); ?>" data-wizard-nonce>
                    <?php wp_nonce_field( 'sav_setup_wizard' ); ?>

                    <?php if ( $error_code ) : ?>
                        <div class="sav-wizard-message is-error" data-wizard-message>
                            <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                            <span><?php echo esc_html( isset( $error_messages[ $error_code ] ) ? $error_messages[ $error_code ] : $error_messages['invalid_settings'] ); ?></span>
                        </div>
                    <?php else : ?>
                        <div class="sav-wizard-message" data-wizard-message hidden></div>
                    <?php endif; ?>

                    <section class="sav-wizard-panel sav-wizard-welcome-panel is-active" data-wizard-panel="1">
                        <div class="sav-wizard-welcome">
                            <span class="sav-wizard-welcome-logo"><img src="<?php echo esc_url( HMDIA_REGISTRATION_URL . 'assets/images/hmdia-wizard-logo.png' ); ?>" alt="<?php esc_attr_e( 'HMDIA Login & Registration', 'hmdia-login-registration' ); ?>"></span>
                            <span class="sav-wizard-eyebrow"><?php esc_html_e( 'Step 1 of 6', 'hmdia-login-registration' ); ?></span>
                            <h1><?php esc_html_e( 'Thank you for choosing HMDIA Login & Registration', 'hmdia-login-registration' ); ?></h1>
                            <p><?php esc_html_e( 'Set up your pages, choose how new users verify their accounts, and configure spam protection. After saving, you can test registration and email delivery.', 'hmdia-login-registration' ); ?></p>
                            <p class="sav-wizard-welcome-skip-note"><?php esc_html_e( 'You can change these settings anytime from the HMDIA dashboard. If you prefer to configure everything manually, click Skip setup in the top-right corner.', 'hmdia-login-registration' ); ?></p>
                        </div>
                    </section>

                    <section class="sav-wizard-panel" data-wizard-panel="2" hidden>
                        <div class="sav-wizard-panel-heading">
                            <span class="sav-wizard-eyebrow"><?php esc_html_e( 'Step 2 of 6', 'hmdia-login-registration' ); ?></span>
                            <h1><?php esc_html_e( 'Set up your pages', 'hmdia-login-registration' ); ?></h1>
                            <p><?php esc_html_e( 'HMDIA uses these pages for login, registration, password reset, and the user account area.', 'hmdia-login-registration' ); ?></p>
                        </div>

                        <div class="sav-wizard-page-list" data-wizard-page-list>
                            <?php foreach ( $rows as $row ) : ?>
                                <div class="sav-wizard-page-row<?php echo ! empty( $row['ready'] ) ? ' is-ready' : ' is-missing'; ?>" data-wizard-page-row="<?php echo esc_attr( $row['key'] ); ?>">
                                    <span class="sav-wizard-page-icon"><span class="dashicons <?php echo ! empty( $row['ready'] ) ? 'dashicons-yes-alt' : 'dashicons-admin-page'; ?>" aria-hidden="true"></span></span>
                                    <div class="sav-wizard-page-copy">
                                        <strong><?php echo esc_html( $row['label'] ); ?></strong>
                                        <code><?php echo esc_html( $row['shortcode'] ); ?></code>
                                    </div>
                                    <div class="sav-wizard-page-state">
                                        <span class="sav-wizard-page-title" data-wizard-page-title><?php echo esc_html( $row['title'] ); ?></span>
                                        <span class="sav-wizard-status" data-wizard-page-status><?php echo ! empty( $row['ready'] ) ? esc_html__( 'Ready', 'hmdia-login-registration' ) : esc_html__( 'Missing', 'hmdia-login-registration' ); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="sav-wizard-page-actions">
                            <div class="sav-wizard-page-ready<?php echo $pages_ready ? ' is-ready' : ''; ?>" data-wizard-pages-ready>
                                <span class="dashicons <?php echo $pages_ready ? 'dashicons-yes-alt' : 'dashicons-info-outline'; ?>" aria-hidden="true"></span>
                                <span data-wizard-pages-ready-text><?php echo $pages_ready ? esc_html__( 'All HMDIA pages are ready.', 'hmdia-login-registration' ) : esc_html__( 'The wizard can reuse published pages or create new public pages.', 'hmdia-login-registration' ); ?></span>
                            </div>
                            <button type="submit" name="sav_wizard_create_pages" value="1" class="button button-primary sav-wizard-create-pages" data-wizard-create-pages <?php echo $pages_ready ? 'hidden' : ''; ?>>
                                <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
                                <span data-wizard-create-pages-label><?php esc_html_e( 'Create Missing Pages', 'hmdia-login-registration' ); ?></span>
                            </button>
                        </div>
                        <fieldset class="sav-wizard-setting-card sav-wizard-toggle-card sav-wizard-redirect-card" data-wizard-redirect-card <?php echo $redirect_ready ? '' : 'disabled hidden'; ?>>
                            <div class="sav-wizard-setting-icon"><span class="dashicons dashicons-randomize" aria-hidden="true"></span></div>
                            <div class="sav-wizard-setting-copy">
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'Redirect default WordPress login page', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'auth_redirect' ); ?></strong>
                                <small data-wizard-login-destination-warning <?php echo ! empty( $login_redirect_status['ready'] ) && empty( $login_redirect_status['has_login_shortcode'] ) ? '' : 'hidden'; ?>><?php esc_html_e( 'No HMDIA login form was detected at the saved destination. Check that it provides a sign-in form or link.', 'hmdia-login-registration' ); ?></small>
                            </div>
                            <label class="sav-wizard-switch">
                                <input type="hidden" name="wizard[redirect_wordpress_auth_to_hmdia]" value="0">
                                <input type="checkbox" name="wizard[redirect_wordpress_auth_to_hmdia]" value="1" data-wizard-redirect-toggle aria-label="<?php esc_attr_e( 'Redirect default WordPress login page', 'hmdia-login-registration' ); ?>" <?php checked( $login_redirect_enabled ); ?>>
                                <span aria-hidden="true"></span>
                            </label>
                        </fieldset>
                        <?php $this->render_login_redirect_warning( 'wizard' ); ?>
                    </section>

                    <section class="sav-wizard-panel" data-wizard-panel="3" hidden>
                        <div class="sav-wizard-panel-heading">
                            <span class="sav-wizard-eyebrow"><?php esc_html_e( 'Step 3 of 6', 'hmdia-login-registration' ); ?></span>
                            <h1><?php esc_html_e( 'Basic access', 'hmdia-login-registration' ); ?></h1>
                            <p><?php esc_html_e( 'Set the new user role, email sender, and admin notification address.', 'hmdia-login-registration' ); ?></p>
                        </div>

                        <div class="sav-wizard-field-card">
                            <span class="sav-wizard-field-icon"><span class="dashicons dashicons-groups" aria-hidden="true"></span></span>
                            <span class="sav-wizard-field-copy">
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'User Role After Registration', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'registration_role', __( 'User Role After Registration', 'hmdia-login-registration' ) ); ?></strong>
                            </span>
                            <select name="wizard[registration_role]" data-wizard-role-select aria-label="<?php esc_attr_e( 'User Role After Registration', 'hmdia-login-registration' ); ?>">
                                <?php if ( ! isset( $roles[ $settings['registration_role'] ] ) ) : ?><option value="" selected disabled><?php esc_html_e( 'Select a role', 'hmdia-login-registration' ); ?></option><?php endif; ?>
                                <?php foreach ( $roles as $role_key => $role_label ) : ?>
                                    <option value="<?php echo esc_attr( $role_key ); ?>" <?php selected( $settings['registration_role'], $role_key ); ?>><?php echo esc_html( $role_label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="sav-wizard-field-card">
                            <span class="sav-wizard-field-icon"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span></span>
                            <div class="sav-wizard-field-copy">
                                <label for="hmdia-wizard-sender-email"><strong><?php esc_html_e( 'Sender email', 'hmdia-login-registration' ); ?></strong></label>
                                <small id="hmdia-wizard-sender-email-help"><?php esc_html_e( 'Leave blank to use your WordPress or SMTP sender address.', 'hmdia-login-registration' ); ?></small>
                            </div>
                            <input type="email" id="hmdia-wizard-sender-email" name="wizard[email_from_email]" value="<?php echo esc_attr( $sender_email ); ?>" aria-describedby="hmdia-wizard-sender-email-help" data-wizard-email>
                        </div>

                        <div class="sav-wizard-field-card">
                            <span class="sav-wizard-field-icon"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span></span>
                            <div class="sav-wizard-field-copy">
                                <label for="hmdia-wizard-sender-name"><strong><?php esc_html_e( 'Business name', 'hmdia-login-registration' ); ?></strong></label>
                            </div>
                            <input type="text" id="hmdia-wizard-sender-name" name="wizard[email_from_name]" value="<?php echo esc_attr( $sender_name ); ?>">
                        </div>

                        <div class="sav-wizard-field-card">
                            <span class="sav-wizard-field-icon"><span class="dashicons dashicons-bell" aria-hidden="true"></span></span>
                            <div class="sav-wizard-field-copy">
                                <label for="hmdia-wizard-admin-email"><strong><?php esc_html_e( 'Admin notification email', 'hmdia-login-registration' ); ?></strong></label>
                                <small id="hmdia-wizard-admin-email-help"><?php esc_html_e( 'Receives HMDIA alerts, such as registrations that need approval.', 'hmdia-login-registration' ); ?></small>
                            </div>
                            <input type="email" id="hmdia-wizard-admin-email" name="wizard[admin_notify_email]" value="<?php echo esc_attr( $settings['admin_notify_email'] ); ?>" aria-describedby="hmdia-wizard-admin-email-help" data-wizard-email>
                        </div>
                    </section>

                    <section class="sav-wizard-panel" data-wizard-panel="4" hidden>
                        <div class="sav-wizard-panel-heading">
                            <span class="sav-wizard-eyebrow"><?php esc_html_e( 'Step 4 of 6', 'hmdia-login-registration' ); ?></span>
                            <h1><?php esc_html_e( 'New user verification', 'hmdia-login-registration' ); ?></h1>
                            <p><?php esc_html_e( 'Choose whether new Email & Password registrations need an extra email verification step.', 'hmdia-login-registration' ); ?></p>
                        </div>

                        <div class="sav-wizard-choice-grid<?php echo $verification_locked ? ' is-disabled' : ''; ?>" data-wizard-verification-grid>
                            <label class="sav-wizard-choice">
                                <input type="radio" name="wizard[registration_verification_method]" value="none" <?php checked( $verification, 'none' ); ?> <?php disabled( $verification_locked ); ?>>
                                <span class="sav-wizard-choice-mark"><span class="dashicons dashicons-minus" aria-hidden="true"></span></span>
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'None', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'wizard_choice_4', __( 'None', 'hmdia-login-registration' ), __( 'Create the account immediately after registration.', 'hmdia-login-registration' ) ); ?></strong>
                            </label>
                            <label class="sav-wizard-choice">
                                <input type="radio" name="wizard[registration_verification_method]" value="email_otp" <?php checked( $verification, 'email_otp' ); ?> <?php disabled( $verification_locked ); ?>>
                                <span class="sav-wizard-choice-mark"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span></span>
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'Email OTP', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'wizard_choice_5', __( 'Email OTP', 'hmdia-login-registration' ), __( 'Verify the email address with a one-time code.', 'hmdia-login-registration' ) ); ?></strong>
                            </label>
                            <label class="sav-wizard-choice">
                                <input type="radio" name="wizard[registration_verification_method]" value="magic_link" <?php checked( $verification, 'magic_link' ); ?> <?php disabled( $verification_locked ); ?>>
                                <span class="sav-wizard-choice-mark"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span></span>
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'Magic link', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'wizard_choice_6', __( 'Magic link', 'hmdia-login-registration' ), __( 'Verify the email address by clicking a secure link.', 'hmdia-login-registration' ) ); ?></strong>
                            </label>
                        </div>

                        <?php if ( $verification_locked ) : ?>
                            <div class="sav-wizard-soft-note">
                                <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                                <span><?php esc_html_e( 'Your current advanced Registration method is preserved. Change its verification from General → Authentication.', 'hmdia-login-registration' ); ?></span>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="sav-wizard-panel" data-wizard-panel="5" hidden>
                        <div class="sav-wizard-panel-heading">
                            <span class="sav-wizard-eyebrow"><?php esc_html_e( 'Step 5 of 6', 'hmdia-login-registration' ); ?></span>
                            <h1><?php esc_html_e( 'Spam protection', 'hmdia-login-registration' ); ?></h1>
                            <p><?php esc_html_e( 'Keep the built-in no-key honeypot enabled and optionally add an external CAPTCHA provider.', 'hmdia-login-registration' ); ?></p>
                        </div>

                        <div class="sav-wizard-setting-card sav-wizard-toggle-card">
                            <div class="sav-wizard-setting-icon"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span></div>
                            <div class="sav-wizard-setting-copy">
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'Built-in honeypot', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'honeypot_enabled', __( 'Built-in honeypot', 'hmdia-login-registration' ), __( 'Invisible bot trap with no external account, cookies, or API keys.', 'hmdia-login-registration' ) ); ?></strong>
                            </div>
                            <label class="sav-wizard-switch">
                                <input type="checkbox" name="wizard[honeypot_enabled]" value="1" data-wizard-honeypot <?php checked( ! empty( $settings['honeypot_enabled'] ) ); ?>>
                                <span aria-hidden="true"></span>
                            </label>
                        </div>

                        <div class="sav-wizard-choice-grid sav-wizard-captcha-grid" data-wizard-captcha-grid>
                            <label class="sav-wizard-choice">
                                <input type="radio" name="wizard[captcha_provider]" value="none" <?php checked( $provider, 'none' ); ?> data-wizard-captcha-provider>
                                <span class="sav-wizard-choice-mark"><span class="dashicons dashicons-minus" aria-hidden="true"></span></span>
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'None', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'wizard_choice_8', __( 'None', 'hmdia-login-registration' ), __( 'No external CAPTCHA. The honeypot can still protect forms.', 'hmdia-login-registration' ) ); ?></strong>
                            </label>
                            <label class="sav-wizard-choice">
                                <input type="radio" name="wizard[captcha_provider]" value="turnstile" <?php checked( $provider, 'turnstile' ); ?> data-wizard-captcha-provider>
                                <span class="sav-wizard-choice-mark"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span></span>
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'Cloudflare Turnstile', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'wizard_choice_9', __( 'Cloudflare Turnstile', 'hmdia-login-registration' ), __( 'Privacy-friendly bot verification.', 'hmdia-login-registration' ) ); ?></strong>
                            </label>
                            <label class="sav-wizard-choice">
                                <input type="radio" name="wizard[captcha_provider]" value="recaptcha_v3" <?php checked( $provider, 'recaptcha_v3' ); ?> data-wizard-captcha-provider>
                                <span class="sav-wizard-choice-mark"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span></span>
                                <strong class="sav-option-label-line"><span><?php esc_html_e( 'Google reCAPTCHA v3', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'wizard_choice_10', __( 'Google reCAPTCHA v3', 'hmdia-login-registration' ), __( 'Score-based invisible verification.', 'hmdia-login-registration' ) ); ?></strong>
                            </label>
                        </div>

                        <div class="sav-wizard-credentials" data-wizard-captcha-settings="turnstile" <?php echo 'turnstile' === $provider ? '' : 'hidden'; ?>>
                            <div class="sav-wizard-credentials-title"><?php esc_html_e( 'Cloudflare Turnstile keys', 'hmdia-login-registration' ); ?></div>
                            <label>
                                <span><?php esc_html_e( 'Site key', 'hmdia-login-registration' ); ?></span>
                                <input type="text" name="wizard[turnstile_site_key]" value="<?php echo esc_attr( $settings['turnstile_site_key'] ); ?>" autocomplete="off" spellcheck="false">
                            </label>
                            <label>
                                <span><?php esc_html_e( 'Secret key', 'hmdia-login-registration' ); ?></span>
                                <input type="password" name="wizard[turnstile_secret_key]" value="<?php echo esc_attr( $settings['turnstile_secret_key'] ); ?>" autocomplete="off" spellcheck="false">
                            </label>
                            <div class="sav-wizard-captcha-test-row">
                                <button type="button" class="button button-primary sav-wizard-captcha-test" data-wizard-captcha-test="turnstile"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span data-wizard-captcha-test-label><?php esc_html_e( 'Test connection', 'hmdia-login-registration' ); ?></span></button>
                                <div class="sav-wizard-captcha-test-status" data-wizard-captcha-test-status="turnstile" aria-live="polite" hidden></div>
                            </div>
                            <div class="sav-wizard-captcha-test-widget" data-wizard-captcha-test-widget="turnstile" hidden></div>
                        </div>

                        <div class="sav-wizard-credentials" data-wizard-captcha-settings="recaptcha_v3" <?php echo 'recaptcha_v3' === $provider ? '' : 'hidden'; ?>>
                            <div class="sav-wizard-credentials-title"><?php esc_html_e( 'Google reCAPTCHA v3 keys', 'hmdia-login-registration' ); ?></div>
                            <label>
                                <span><?php esc_html_e( 'Site key', 'hmdia-login-registration' ); ?></span>
                                <input type="text" name="wizard[recaptcha_site_key]" value="<?php echo esc_attr( $settings['recaptcha_site_key'] ); ?>" autocomplete="off" spellcheck="false">
                            </label>
                            <label>
                                <span><?php esc_html_e( 'Secret key', 'hmdia-login-registration' ); ?></span>
                                <input type="password" name="wizard[recaptcha_secret_key]" value="<?php echo esc_attr( $settings['recaptcha_secret_key'] ); ?>" autocomplete="off" spellcheck="false">
                            </label>
                            <div class="sav-wizard-captcha-test-row">
                                <button type="button" class="button button-primary sav-wizard-captcha-test" data-wizard-captcha-test="recaptcha_v3"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span data-wizard-captcha-test-label><?php esc_html_e( 'Test connection', 'hmdia-login-registration' ); ?></span></button>
                                <div class="sav-wizard-captcha-test-status" data-wizard-captcha-test-status="recaptcha_v3" aria-live="polite" hidden></div>
                            </div>
                        </div>

                    </section>

                    <section class="sav-wizard-panel" data-wizard-panel="6" hidden>
                        <div class="sav-wizard-panel-heading sav-wizard-finish-heading">
                            <span class="sav-wizard-finish-icon"><span class="dashicons dashicons-yes" aria-hidden="true"></span></span>
                            <span class="sav-wizard-eyebrow"><?php esc_html_e( 'Step 6 of 6', 'hmdia-login-registration' ); ?></span>
                            <h1><?php esc_html_e( 'Ready to finish', 'hmdia-login-registration' ); ?></h1>
                            <p><?php esc_html_e( 'Review the basics below. You can change everything later from the HMDIA dashboard.', 'hmdia-login-registration' ); ?></p>
                        </div>

                        <div class="sav-wizard-summary">
                            <div><span><?php esc_html_e( 'Pages', 'hmdia-login-registration' ); ?></span><strong class="<?php echo $pages_ready ? '' : 'is-off'; ?>" data-wizard-summary-pages><?php echo $pages_ready ? esc_html__( 'Ready', 'hmdia-login-registration' ) : esc_html__( 'Needs attention', 'hmdia-login-registration' ); ?></strong></div>
                            <div><span><?php esc_html_e( 'WordPress login redirect', 'hmdia-login-registration' ); ?></span><strong class="<?php echo $login_redirect_enabled ? '' : 'is-off'; ?>" data-wizard-summary-redirect><?php echo $login_redirect_enabled ? esc_html__( 'On', 'hmdia-login-registration' ) : esc_html__( 'Off', 'hmdia-login-registration' ); ?></strong></div>
                            <div><span><?php esc_html_e( 'New user role', 'hmdia-login-registration' ); ?></span><strong data-wizard-summary-role><?php echo esc_html( isset( $roles[ $settings['registration_role'] ] ) ? $roles[ $settings['registration_role'] ] : $settings['registration_role'] ); ?></strong></div>
                            <div><span><?php esc_html_e( 'New user verification', 'hmdia-login-registration' ); ?></span><?php if ( $verification_locked ) : ?><strong><?php esc_html_e( 'Current settings', 'hmdia-login-registration' ); ?></strong><?php else : ?><strong class="<?php echo 'none' === $verification ? 'is-off' : ''; ?>" data-wizard-summary-verification><?php echo esc_html( 'email_otp' === $verification ? __( 'Email OTP', 'hmdia-login-registration' ) : ( 'magic_link' === $verification ? __( 'Magic link', 'hmdia-login-registration' ) : __( 'None', 'hmdia-login-registration' ) ) ); ?></strong><?php endif; ?></div>
                            <div><span><?php esc_html_e( 'Spam protection', 'hmdia-login-registration' ); ?></span><strong class="<?php echo 'none' === $provider && empty( $settings['honeypot_enabled'] ) ? 'is-off' : ''; ?>" data-wizard-summary-captcha><?php echo esc_html( 'turnstile' === $provider ? __( 'Cloudflare Turnstile', 'hmdia-login-registration' ) : ( 'recaptcha_v3' === $provider ? __( 'Google reCAPTCHA v3', 'hmdia-login-registration' ) : ( ! empty( $settings['honeypot_enabled'] ) ? __( 'Built-in honeypot', 'hmdia-login-registration' ) : __( 'Off', 'hmdia-login-registration' ) ) ) ); ?></strong></div>
                        </div>
                    </section>

                    <footer class="sav-wizard-footer">
                        <button type="button" class="button sav-wizard-back" data-wizard-back hidden><?php esc_html_e( 'Back', 'hmdia-login-registration' ); ?></button>
                        <span class="sav-wizard-footer-spacer"></span>
                        <button type="button" class="button button-primary sav-wizard-next" data-wizard-next><?php esc_html_e( 'Continue', 'hmdia-login-registration' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>
                        <button type="submit" class="button button-primary sav-wizard-finish" data-wizard-finish hidden><span data-wizard-finish-label><?php esc_html_e( 'Finish Setup', 'hmdia-login-registration' ); ?></span><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span></button>
                    </footer>
                </form>
            </div>
        </div>
        <?php
    }

    private function render_login_redirect_warning( $context ) {
        $id = 'sav-login-redirect-' . $context;
        ?>
        <div class="sav-redirect-confirm" id="<?php echo esc_attr( $id ); ?>" data-sav-redirect-confirm hidden role="group" aria-labelledby="<?php echo esc_attr( $id . '-title' ); ?>" aria-describedby="<?php echo esc_attr( $id . '-text' ); ?>">
            <strong class="sav-redirect-title" id="<?php echo esc_attr( $id . '-title' ); ?>">
                <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                <?php esc_html_e( 'Enable login redirect?', 'hmdia-login-registration' ); ?>
            </strong>
            <div id="<?php echo esc_attr( $id . '-text' ); ?>">
                <p><?php esc_html_e( 'If another plugin provides two-factor authentication (2FA), enabling this redirect may prevent access to your WordPress dashboard.', 'hmdia-login-registration' ); ?></p>
                <p><strong><?php esc_html_e( 'Disable 2FA in other plugins before enabling this redirect.', 'hmdia-login-registration' ); ?></strong></p>
            </div>
            <div class="sav-redirect-actions">
                <button type="button" class="button" data-sav-redirect-cancel><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button>
                <button type="button" class="button button-primary" data-sav-redirect-enable><?php esc_html_e( 'Enable redirect', 'hmdia-login-registration' ); ?></button>
            </div>
        </div>
        <?php
    }
}
