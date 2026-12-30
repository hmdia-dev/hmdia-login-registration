<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HMDIA_Registration_Frontend {
    const FORM_PROVIDER_API_VERSION = 1;
    const VERIFIED_REGISTRATION_API_VERSION = 1;

    private static $assets_loaded = false;
    private $native_captcha_results = array();
    private $verified_turnstile = array();
    private $verified_security_captcha = array();
    private $request_fields = array();
    private $verified_provider_registrations = array();
    private $registration_notification_methods = array();
    private $woo_customer_registrations = array();
    private static $registration_activity_context = array();
    private static $registration_activity_methods = array();
    private const STOCK_PASSWORDLESS_BUTTONS = array( 'Send Email OTP', 'Send SMS OTP', 'Send email code', 'Send SMS code', 'Send Magic Link' );
    private const LOGIN_LINK_NOTICE_HTML = array( 'p' => array(), 'a' => array( 'class' => true, 'href' => true ) );
    private const LOGIN_LINK_STYLESHEET_HTML = array( 'link' => array( 'id' => true, 'rel' => true, 'href' => true, 'media' => true, 'type' => true ) );

    /** Read-only activity attribution; never used to authorize an account or session. */
    public static function registration_activity_method( $user ) {
        if ( ! ( $user instanceof WP_User ) || ! $user->ID ) {
            return '';
        }
        if ( isset( self::$registration_activity_methods[ $user->ID ] ) ) {
            return self::$registration_activity_methods[ $user->ID ];
        }
        $context = self::$registration_activity_context;
        // user_register runs inside WordPress's insert, before its ID is returned.
        // Limit that temporary attribution to the exact account being inserted.
        if ( $context && $user->user_login === $context['login'] && strtolower( $user->user_email ) === $context['email'] ) {
            return $context['method'];
        }
        return '';
    }

    /** Resolve the primary method from the server-owned pending registration. */
    private static function pending_registration_activity_method( $pending ) {
        $methods = array(
            'password' => 'password',
            'password_email_code' => 'password',
            'password_magic_link' => 'password',
            'password_sms_code' => 'password',
            'email_code' => 'email_code',
            'magic_link' => 'magic_link',
            'sms_code' => 'sms_code',
        );
        $method = isset( $pending['notification_method'] ) && is_string( $pending['notification_method'] ) ? $pending['notification_method'] : '';
        return isset( $methods[ $method ] ) ? $methods[ $method ] : '';
    }

    public function __construct() {
        add_action( 'init', array( $this, 'shortcodes' ) );
        add_action( 'hmdia_registration_multilingual_register', array( $this, 'register_passwordless_button_text' ) );
        // Run before legacy passwordless providers on mixed-version installations.
        add_action( 'hmdia_passwordless_begin', array( $this, 'begin_magic_link_signin' ), 9, 6 );
        add_action( 'template_redirect', array( $this, 'handle_login_verification_link' ), -90 );
        add_action( 'template_redirect', array( $this, 'handle_registration_verification_link' ), 1 );
        add_action( 'template_redirect', array( $this, 'exchange_password_reset_link' ), 0 );
        add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 20 );
        add_action( 'wp_ajax_nopriv_hmdia_registration_popup_login_nonces', array( $this, 'ajax_popup_login_nonces' ) );
        // Directory actions must never be registered on the guest transports below.
        add_action( 'wp_ajax_hmdia_registration_admin_resend', function () {
            HMDIA_Registration_Pending::ajax_resend( function () { return $this->registration_magic_landing_url(); } );
        } );
        add_filter( 'wp_resource_hints', array( $this, 'turnstile_resource_hints' ), 10, 2 );
        add_action( 'elementor/frontend/widget/before_render', array( $this, 'prepare_elementor_form_widget' ) );

        // Optional Spam Protection for WordPress' native wp-login.php forms.
        // These hooks remain available whenever custom authentication page redirection is off or
        // WordPress must handle one of its protected native authentication actions.
        add_action( 'login_enqueue_scripts', array( $this, 'native_login_assets' ) );
        add_action( 'login_form', array( $this, 'render_native_login_captcha' ) );
        add_action( 'login_form', array( $this, 'render_login_security_challenge' ), 40 );
        add_action( 'woocommerce_login_form', array( $this, 'render_woo_login_security_challenge' ), 40 );
        add_filter( 'hmdia_login_security_verify_turnstile', array( $this, 'verify_login_security_turnstile' ), 10, 2 );
        add_filter( 'hmdia_login_security_verify_captcha', array( $this, 'verify_login_security_captcha' ), 10, 2 );
        add_action( 'register_form', array( $this, 'render_native_registration_captcha' ) );
        add_action( 'lostpassword_form', array( $this, 'render_native_reset_captcha' ) );
        add_filter( 'authenticate', array( $this, 'verify_native_login_captcha' ), 5, 3 );
        add_filter( 'registration_errors', array( $this, 'verify_native_registration_captcha' ), 5, 3 );
        add_filter( 'lostpassword_errors', array( $this, 'verify_native_reset_captcha' ), 5, 2 );

        $actions = array(
            'hmdia_registration_register_start' => 'ajax_register_start',
            'hmdia_registration_login_start'    => 'ajax_login_start',
            'hmdia_registration_verify_code'    => 'ajax_verify_code',
            'hmdia_registration_verify_status'  => 'ajax_verify_status',
            'hmdia_registration_resend_code'    => 'ajax_resend_code',
            'hmdia_registration_resend_link'    => 'ajax_resend_link',
            'hmdia_registration_reset_request'  => 'ajax_reset_request',
            'hmdia_registration_reset_submit'   => 'ajax_reset_submit',
        );
        foreach ( $actions as $action => $method ) {
            add_action( 'wp_ajax_nopriv_' . $action, array( $this, $method ) );
            add_action( 'wp_ajax_' . $action, array( $this, $method ) );
        }

        // Verification/resend requests also have a direct admin-post transport.
        // Some hosting/security layers can truncate admin-ajax responses even after
        // the PHP callback completes. The direct endpoint avoids that response path
        // while keeping the same nonce, rate limiting, and server-side handlers.
        foreach ( array( 'hmdia_registration_verify_code', 'hmdia_registration_verify_status', 'hmdia_registration_resend_code', 'hmdia_registration_resend_link' ) as $action ) {
            $method = $actions[ $action ];
            add_action( 'admin_post_nopriv_' . $action, array( $this, $method ) );
            add_action( 'admin_post_' . $action, array( $this, $method ) );
        }
    }

    public function shortcodes() {
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_register', array( $this, 'shortcode_register' ) );
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_login', array( $this, 'shortcode_login' ) );
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_auth', array( $this, 'shortcode_auth' ) );
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_reset_password', array( $this, 'shortcode_reset' ) );
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_logout', array( $this, 'shortcode_logout' ) );
    }

    /** Supply only the guest tokens already rendered on this site's public login popup. */
    public function ajax_popup_login_nonces() {
        HMDIA_Registration_Cache_Compatibility::mark_no_cache();
        $url = HMDIA_Registration_Security::post_scalar( 'page_url', 4096 );
        if ( ! $this->same_origin_password_post() || ! $url || $this->browser_origin( $url ) !== $this->browser_origin( home_url( '/' ) ) ) {
            wp_send_json_error( null, 403 );
        }
        $page_id = url_to_postid( $url );
        $page    = $page_id ? get_post( $page_id ) : null;
        if ( ! $page || ! is_post_publicly_viewable( $page ) || post_password_required( $page ) || ! HMDIA_Registration_WooCommerce::guest_popup_enabled_on_page( $page_id ) ) {
            wp_send_json_error( null, 403 );
        }
        wp_send_json_success( array( 'nonce' => wp_create_nonce( 'sav_frontend' ), 'popupNonce' => wp_create_nonce( 'sav_popup_form' ) ) );
    }

    /** Keep form shortcode widgets from shrinking inside centered flex containers. */
    public function prepare_elementor_form_widget( $widget ) {
        if ( ! is_object( $widget ) || ! is_callable( array( $widget, 'get_name' ) ) || ! is_callable( array( $widget, 'get_settings' ) ) || ! is_callable( array( $widget, 'add_render_attribute' ) ) || 'shortcode' !== $widget->get_name() ) {
            return;
        }

        $content = $widget->get_settings( 'shortcode' );
        if ( ! is_string( $content ) || false === strpos( $content, '[' ) ) {
            return;
        }

        $tags = array( 'hmdia_contact_form' );
        foreach ( HMDIA_Registration_Compatibility::SHORTCODES as $tag ) {
            if ( 'hmdia_registration_logout' !== $tag ) {
                $tags = array_merge( $tags, HMDIA_Registration_Compatibility::shortcode_names( $tag ) );
            }
        }
        if ( ! preg_match_all( '/' . get_shortcode_regex( $tags ) . '/s', $content, $matches, PREG_SET_ORDER ) ) {
            return;
        }
        foreach ( $matches as $match ) {
            if ( '[' === $match[1] && ']' === $match[6] ) {
                continue;
            }
            $widget->add_render_attribute( '_wrapper', 'class', 'hmdia-registration-form-widget' );
            return;
        }
    }

    private function shortcode_auth_context( $atts, $shortcode ) {
        $atts = shortcode_atts( array( 'context' => '' ), is_array( $atts ) ? $atts : array(), $shortcode );
        return class_exists( 'HMDIA_Registration_WooCommerce' ) ? HMDIA_Registration_WooCommerce::sanitize_context( $atts['context'] ) : '';
    }

    public function shortcode_register( $atts = array() ) {
        if ( is_user_logged_in() ) {
            return $this->logged_in_message();
        }
        $context = $this->shortcode_auth_context( $atts, 'hmdia_registration_register' );
        $popup = is_array( $atts ) && ! empty( $atts['popup'] );
        $id = HMDIA_Registration_Forms::parse_id( is_array( $atts ) ? ( $atts['id'] ?? 0 ) : 0 );
        $previous = HMDIA_Registration_Forms::activate( $id );
        try {
            $this->assets();
            return $this->render_registration( false, $context, $popup );
        } finally {
            HMDIA_Registration_Forms::activate( $previous );
        }
    }

    public function shortcode_login( $atts = array() ) {
        if ( is_user_logged_in() ) {
            return $this->logged_in_message();
        }
        $context = $this->shortcode_auth_context( $atts, 'hmdia_registration_login' );
        $popup = is_array( $atts ) && ! empty( $atts['popup'] );
        $this->assets();
        return $this->render_login( true, false, $context, $popup );
    }

    public function shortcode_auth( $atts = array() ) {
        if ( is_user_logged_in() ) {
            return $this->logged_in_message();
        }
        $this->assets();
        if ( is_array( $atts ) && isset( $atts['layout'] ) && 'grid' === $atts['layout'] ) {
            $context = $this->shortcode_auth_context( $atts, 'hmdia_registration_auth' );
            $reg = $this->render_registration( true, $context );
            return '<div class="ui-auth-grid">' . $this->render_login( true, true, $context ) . $reg . '</div>';
        }
        return $this->render_auth_tabs( $atts );
    }

    /** Presentation assets shared by the combined shortcode, popup, and their previews. */
    public static function enqueue_auth_tabs_assets() {
        $css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/auth-tabs.css' ), 0, 12 );
        $js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/auth-tabs.js' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-auth-tabs', HMDIA_REGISTRATION_URL . 'assets/css/auth-tabs.css', array( 'hmdia-registration-front', 'hmdia-registration-form-design' ), $css_version );
        wp_enqueue_script( 'hmdia-registration-auth-tabs', HMDIA_REGISTRATION_URL . 'assets/js/auth-tabs.js', array( 'hmdia-registration-front' ), $js_version, true );
    }

    /** Compose the existing forms without replacing any authentication handler. */
    public function render_auth_tabs( $atts = array(), $popup = false, $preview = false ) {
        self::enqueue_auth_tabs_assets();
        $atts = shortcode_atts( array(
            'context' => '',
            'default_tab' => HMDIA_Registration_Settings::get( $popup ? 'woo_popup_default_tab' : 'auth_default_tab' ),
            'login_label' => HMDIA_Registration_Settings::display_text( 'auth_login_tab_label' ),
            'registration_label' => HMDIA_Registration_Settings::display_text( 'auth_registration_tab_label' ),
        ), is_array( $atts ) ? $atts : array(), 'hmdia_registration_auth' );
        $default_tab = is_string( $atts['default_tab'] ) && 'registration' === $atts['default_tab'] ? 'registration' : 'login';
        $labels = array();
        foreach ( array( 'login' => __( 'Login', 'hmdia-login-registration' ), 'registration' => __( 'Registration', 'hmdia-login-registration' ) ) as $key => $fallback ) {
            $value = isset( $atts[ $key . '_label' ] ) && is_string( $atts[ $key . '_label' ] ) ? sanitize_text_field( $atts[ $key . '_label' ] ) : '';
            $labels[ $key ] = '' !== trim( $value ) ? wp_html_excerpt( $value, 60, '' ) : $fallback;
        }
        $context = $this->shortcode_auth_context( $atts, 'hmdia_registration_auth' );
        $id = wp_unique_id( 'hmdia-auth-tabs-' );
        $login = $preview ? $this->render_admin_preview_form( 'login', (bool) $popup ) : $this->render_login( true, $id, $context, (bool) $popup );
        $registration = $preview ? $this->render_admin_preview_form( 'reg', (bool) $popup ) : $this->render_registration( $id, $context, (bool) $popup );
        if ( ! $preview ) {
            $default_tab = self::auth_initial_tab( $login . $registration, $default_tab );
        }
        ob_start();
        ?>
        <div class="hmdia-auth-tabs" data-hmdia-auth-tabs<?php if ( $preview ) : ?> data-hmdia-auth-preview="1"<?php endif; ?> data-hmdia-auth-default="<?php echo esc_attr( $default_tab ); ?>" style="<?php echo esc_attr( $this->style_vars( 'login', $popup ? 'popup' : 'login' ) ); ?>">
            <div class="hmdia-auth-tabs__navigation" data-hmdia-auth-tablist hidden role="tablist" aria-label="<?php esc_attr_e( 'Login and registration', 'hmdia-login-registration' ); ?>" aria-orientation="horizontal">
                <?php foreach ( $labels as $key => $label ) : ?>
                    <button type="button" class="hmdia-auth-tabs__tab" data-hmdia-auth-tab="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $id . '-tab-' . $key ); ?>" role="tab" aria-selected="<?php echo $default_tab === $key ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $id . '-panel-' . $key ); ?>" tabindex="<?php echo $default_tab === $key ? '0' : '-1'; ?>">
                        <span><?php echo esc_html( $label ); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="hmdia-auth-tabs__panel ui-woo-popup-view<?php echo 'login' === $default_tab ? ' is-active' : ''; ?>" data-hmdia-auth-panel="login"<?php if ( $popup ) : ?> data-ui-woo-popup-view="login"<?php endif; ?> id="<?php echo esc_attr( $id . '-panel-login' ); ?>" role="tabpanel" aria-labelledby="<?php echo esc_attr( $id . '-tab-login' ); ?>"><?php echo $login; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted existing form renderer escapes its values. ?></div>
            <div class="hmdia-auth-tabs__panel ui-woo-popup-view<?php echo 'registration' === $default_tab ? ' is-active' : ''; ?>" data-hmdia-auth-panel="registration"<?php if ( $popup ) : ?> data-ui-woo-popup-view="registration"<?php endif; ?> id="<?php echo esc_attr( $id . '-panel-registration' ); ?>" role="tabpanel" aria-labelledby="<?php echo esc_attr( $id . '-tab-registration' ); ?>"><?php echo $registration; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted existing form renderer escapes its values. ?></div>
        </div>
        <?php
        return ob_get_clean();
    }

    /** Keep an already-rendered continuation visible without reading authentication state again. */
    public static function auth_initial_tab( $form_html, $requested = 'login' ) {
        if ( is_string( $form_html ) && preg_match( '/class="ui-view\s+active"\s+data-view="(?:two-factor|reset-request|reset-new)"/', $form_html ) ) {
            return 'login';
        }
        if ( is_string( $form_html ) && preg_match( '/class="ui-view\s+active\s+ui-approval-pending-view"/', $form_html ) ) {
            return 'registration';
        }
        return 'registration' === $requested ? 'registration' : 'login';
    }

    public function render_admin_preview_auth( $default_tab = '' ) {
        $atts = in_array( $default_tab, array( 'login', 'registration' ), true ) ? array( 'default_tab' => $default_tab ) : array();
        return $this->render_auth_tabs( $atts, true, true );
    }

    public function shortcode_reset() {
        if ( is_user_logged_in() ) {
            return $this->logged_in_message();
        }
        if ( HMDIA_Registration_Settings::get( 'passwordless_enabled' ) ) {
            return '<div class="ui-notice ui-notice-info">' . esc_html__( 'Password reset is unavailable while passwordless authentication is enabled.', 'hmdia-login-registration' ) . '</div>';
        }
        $this->assets();
        return $this->render_reset();
    }

    /**
     * Render a nonce-protected WordPress logout link for normal site editors.
     * The configured General -> Setup -> Redirects -> After logout URL is used when set.
     */
    public function shortcode_logout( $atts = array() ) {
        if ( ! is_user_logged_in() ) {
            return '';
        }

        $atts = shortcode_atts(
            array(
                'text' => __( 'Log out', 'hmdia-login-registration' ),
            ),
            $atts,
            'hmdia_registration_logout'
        );

        $text = sanitize_text_field( (string) $atts['text'] );
        if ( '' === $text ) {
            $text = __( 'Log out', 'hmdia-login-registration' );
        }

        $configured = HMDIA_Registration_Settings::redirect_destination_url( 'redirect_after_logout' );
        $redirect   = $configured ? $configured : '';
        $url        = $redirect ? wp_logout_url( $redirect ) : wp_logout_url();

        return '<a class="ui-logout-link" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
    }

    private function woo_captcha_scope_nonces() {
        if ( ! class_exists( 'HMDIA_Registration_WooCommerce' ) ) {
            return array();
        }

        $scopes = array();
        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            if ( HMDIA_Registration_Settings::get( 'captcha_woo_login' ) ) {
                $scopes[] = HMDIA_Registration_WooCommerce::native_captcha_scope( HMDIA_Registration_WooCommerce::CONTEXT_MYACCOUNT, 'login' );
            }
            if ( HMDIA_Registration_Settings::get( 'captcha_woo_registration' ) ) {
                $scopes[] = HMDIA_Registration_WooCommerce::native_captcha_scope( HMDIA_Registration_WooCommerce::CONTEXT_MYACCOUNT, 'registration' );
            }
            if ( HMDIA_Registration_Settings::get( 'captcha_woo_reset' ) ) {
                $scopes[] = HMDIA_Registration_WooCommerce::native_captcha_scope( HMDIA_Registration_WooCommerce::CONTEXT_MYACCOUNT, 'reset' );
            }
        }

        $nonces = array();
        foreach ( $scopes as $scope ) {
            $nonces[ $scope ] = wp_create_nonce( 'sav_woo_captcha_scope_' . $scope );
        }
        return $nonces;
    }

    private function assets() {
        if ( self::$assets_loaded ) {
            return;
        }
        self::$assets_loaded = true;
        $frontend_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/frontend.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-front', HMDIA_REGISTRATION_URL . 'assets/css/frontend.css', array(), $frontend_css_version );
        $design_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/form-design-priority.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-form-design', HMDIA_REGISTRATION_URL . 'assets/css/form-design-priority.css', array(), $design_css_version );
        hmdia_registration_enqueue_password_feedback();
        $fields_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/registration-fields.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-registration-fields', HMDIA_REGISTRATION_URL . 'assets/css/registration-fields.css', array( 'hmdia-registration-front' ), $fields_css_version );
        wp_enqueue_style( 'hmdia-registration-contact-form', HMDIA_REGISTRATION_URL . 'assets/css/contact-form.css', array( 'hmdia-registration-registration-fields' ), HMDIA_Registration_Contact_Form::style_version() );
        $this->captcha_assets();
        hmdia_registration_enqueue_browser_compat();
        HMDIA_Field_Rules::assets();
        HMDIA_Registration_Contact_Form::enqueue_multiselect_assets();
        hmdia_registration_enqueue_date_picker();
        $script_dependencies = array( hmdia_registration_turnstile_layout_handle(), 'hmdia-registration-browser-compat', 'hmdia-registration-contact-multiselect', 'hmdia-registration-date-picker' );
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && ( HMDIA_Registration_Features::pro_class( 'strong-auth' )::passkey_passwordless_enabled() || HMDIA_Registration_Features::pro_class( 'strong-auth' )::passkey_2fa_method_enabled() ) ) {
            if ( '' !== HMDIA_Registration_Features::pro_constant( 'URL' ) ) {
                wp_enqueue_script( HMDIA_Registration_Features::passkey_handle(), HMDIA_Registration_Features::pro_constant( 'URL' ) . 'assets/js/passkeys.js', array( 'hmdia-registration-browser-compat' ), '' !== HMDIA_Registration_Features::pro_constant( 'VERSION' ) ? HMDIA_Registration_Features::pro_constant( 'VERSION' ) : HMDIA_REGISTRATION_VERSION, true );
            }
            $script_dependencies[] = HMDIA_Registration_Features::passkey_handle();
        }
        $fields_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/registration-fields.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-registration-fields', HMDIA_REGISTRATION_URL . 'assets/js/registration-fields.js', array( 'hmdia-registration-browser-compat' ), $fields_js_version, true );
        $script_dependencies[] = 'hmdia-registration-registration-fields';
        $frontend_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/frontend.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-front', HMDIA_REGISTRATION_URL . 'assets/js/frontend.js', $script_dependencies, $frontend_js_version, true );
        $captcha_provider = sanitize_key( (string) HMDIA_Registration_Settings::get( 'captcha_provider' ) );
        $external_captcha_provider = $this->captcha_is_configured( $captcha_provider ) ? $captcha_provider : 'none';
        wp_localize_script(
            'hmdia-registration-front',
            'HMDIA_Login_Frontend',
            array(
                'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
                'directUrl'     => admin_url( 'admin-post.php' ),
                'nonce'         => wp_create_nonce( 'sav_frontend' ),
                'otpLength'     => absint( HMDIA_Registration_Settings::get( 'otp_length' ) ),
                'resendSeconds' => absint( HMDIA_Registration_Settings::get( 'otp_resend_seconds' ) ),
                'captchaProvider'=> $external_captcha_provider,
                'recaptchaV3SiteKey' => 'recaptcha_v3' === $external_captcha_provider ? (string) HMDIA_Registration_Settings::get( 'recaptcha_site_key' ) : '',
                'turnstileSiteKey' => 'turnstile' === $external_captcha_provider ? (string) HMDIA_Registration_Settings::get( 'turnstile_site_key' ) : '',
                'phoneLengthLimits' => HMDIA_Registration_Field_Validation::phone_length_limits(),
                'captchaWooRegistration' => (bool) HMDIA_Registration_Settings::get( 'captcha_woo_registration' ),
                'captchaWooLogin' => (bool) HMDIA_Registration_Settings::get( 'captcha_woo_login' ),
                'captchaWooReset' => (bool) HMDIA_Registration_Settings::get( 'captcha_woo_reset' ),
                'wooCaptchaScopeNonces' => $this->woo_captcha_scope_nonces(),
                'passkeyPasswordless' => version_compare( (string) HMDIA_Registration_Features::pro_constant( 'VERSION' ), '2.0.40', '>=' ) && class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::passkey_passwordless_enabled(),
                'twoFactorPasskey'    => class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::passkey_2fa_method_enabled(),
                'strings'       => array(
                    'working'       => __( 'Please wait…', 'hmdia-login-registration' ),
                    'genericError'  => __( 'Something went wrong. Please try again.', 'hmdia-login-registration' ),
                    'passwordMatch' => __( 'Passwords do not match.', 'hmdia-login-registration' ),
                    'fieldEmail' => __( 'Enter a valid email address, such as name@example.com.', 'hmdia-login-registration' ),
                    'fieldPhoneFormat' => __( 'Enter digits only. Choose the country code separately.', 'hmdia-login-registration' ),
                    'fieldPhonePasteCountry' => __( 'Choose the country that matches the pasted calling code.', 'hmdia-login-registration' ),
                    'fieldUrl' => __( 'Enter a complete website address starting with http:// or https://.', 'hmdia-login-registration' ),
                    'termsRequired' => __( 'Please accept the Terms & Conditions to continue.', 'hmdia-login-registration' ),
                    'showPassword'  => __( 'Show password', 'hmdia-login-registration' ),
                    'hidePassword'  => __( 'Hide password', 'hmdia-login-registration' ),
                    'resend'        => __( 'Resend code', 'hmdia-login-registration' ),
                    'captchaLoading' => __( 'Security verification is still loading. Please wait a moment and try again.', 'hmdia-login-registration' ),
                    'captchaRequired'=> __( 'Please complete the security verification.', 'hmdia-login-registration' ),
                    'newBrowserCheckbox' => __( 'Please tick the checkbox to proceed.', 'hmdia-login-registration' ),
                    'captchaExpired' => __( 'Security verification expired. Please try again.', 'hmdia-login-registration' ),
                    'captchaLoadError' => __( 'Security verification could not load. Please refresh and try again.', 'hmdia-login-registration' ),
                    'captchaUnconfigured' => __( 'Security verification is not configured.', 'hmdia-login-registration' ),
                    'captchaIncomplete' => __( 'Security verification could not be completed. Please try again.', 'hmdia-login-registration' ),
                    'turnstileDomain'=> __( 'Cloudflare Turnstile is not authorized for this website hostname. Add this domain to the widget in Cloudflare Turnstile settings.', 'hmdia-login-registration' ),
                    'turnstileKey'   => __( 'Cloudflare Turnstile rejected the configured site key. Please check the Turnstile site key in Security settings.', 'hmdia-login-registration' ),
                    'turnstileError' => __( 'Cloudflare Turnstile could not complete verification. Please refresh the page and try again.', 'hmdia-login-registration' ),
                    'passkeyWorking' => __( 'Waiting for your passkey…', 'hmdia-login-registration' ),
                    'passkeyUnavailable' => __( 'Passkeys are not supported by this browser or device.', 'hmdia-login-registration' ),
                    'passkeyCancelled' => __( 'Passkey verification was cancelled or unavailable.', 'hmdia-login-registration' ),
                    'passkeyLogin' => __( 'Sign in with a passkey', 'hmdia-login-registration' ),
                    'passkeyEmailRequired' => __( 'Enter a valid email address for your account.', 'hmdia-login-registration' ),
                    'enterEmailOtp' => __( 'Enter Email OTP', 'hmdia-login-registration' ),
                    'enterSmsOtp' => __( 'Enter SMS OTP', 'hmdia-login-registration' ),
                    'emailOtpSentTo' => __( 'Enter the Email OTP sent to', 'hmdia-login-registration' ),
                    'smsOtpSentTo' => __( 'Enter the SMS OTP sent to', 'hmdia-login-registration' ),
                    'emailOtp' => __( 'Email OTP', 'hmdia-login-registration' ),
                    'smsOtp' => __( 'SMS OTP', 'hmdia-login-registration' ),
                    'authenticatorApp' => __( 'Authenticator app', 'hmdia-login-registration' ),
                    'authenticatorCode' => __( 'Authenticator code', 'hmdia-login-registration' ),
                    'passkey' => __( 'Passkey', 'hmdia-login-registration' ),
                    'recoveryCode' => __( 'Recovery code', 'hmdia-login-registration' ),
                    'oneTimeCode' => __( 'One-time code', 'hmdia-login-registration' ),
                    'verificationExpired' => __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ),
                ),
            )
        );

    }

    /** Enqueue before wp_head when a singular page contains a supported form. */
    public function maybe_enqueue_assets() {
        if ( ! is_singular() ) {
            return;
        }
        $post = get_post();
        if ( ! ( $post instanceof WP_Post ) ) {
            return;
        }
        $content = (string) $post->post_content;
        foreach ( array( 'hmdia_registration_register', 'hmdia_registration_login', 'hmdia_registration_auth', 'hmdia_registration_reset_password', 'hmdia_contact_form' ) as $shortcode ) {
            if ( HMDIA_Registration_Compatibility::has_shortcode( $content, $shortcode ) ) {
                $this->assets();
                $this->maybe_enqueue_contact_captcha_assets( $content );
                if ( 'hmdia_contact_form' === $shortcode && class_exists( 'HMDIA_Registration_Contact_Form' ) && HMDIA_Registration_Contact_Form::any_active() ) {
                    wp_enqueue_style( 'hmdia-registration-contact-form', HMDIA_REGISTRATION_URL . 'assets/css/contact-form.css', array( 'hmdia-registration-front' ), HMDIA_Registration_Contact_Form::style_version() );
                }
                return;
            }
        }
    }

    /** Start the provider in the head when the selected form is known from the page content. */
    private function maybe_enqueue_contact_captcha_assets( $content ) {
        $tag = 'hmdia_contact_form';
        if ( ! class_exists( 'HMDIA_Registration_Contact_Form' ) || ! HMDIA_Registration_Contact_Form::available() ) {
            return;
        }
        if ( false === strpos( $content, '[' . $tag ) || ! preg_match_all( '/' . get_shortcode_regex( array( $tag ) ) . '/', $content, $matches, PREG_SET_ORDER ) ) {
            return;
        }
        foreach ( $matches as $match ) {
            if ( '[' === $match[1] && ']' === $match[6] ) {
                continue;
            }
            $attributes = shortcode_atts( array( 'id' => '0' ), shortcode_parse_atts( $match[3] ), $tag );
            $form_id = HMDIA_Registration_Contact_Form::parse_form_id( $attributes['id'] ?? '0' );
            $settings = HMDIA_Registration_Contact_Form::settings( $form_id );
            if ( ! empty( $settings['enabled'] ) && ! empty( $settings['captcha_enabled'] ) ) {
                $this->contact_captcha_assets();
                return;
            }
        }
    }

    public function enqueue_external_assets() {
        $this->assets();
    }

    public function integration_captcha_widget( $scope ) {
        $scope = sanitize_key( (string) $scope );
        if ( 'contact' === $scope && $this->captcha_enabled_for( $scope ) ) {
            $this->contact_captcha_assets();
        }
        return $this->captcha_widget( $scope );
    }

    public function verify_integration_captcha( $scope ) {
        return $this->verify_captcha( sanitize_key( (string) $scope ) );
    }

    /** Render the protections selected in the saved settings of this contact form. */
    public function contact_spam_widget( $settings ) {
        $markup = $this->honeypot_field( ! empty( $settings['honeypot_enabled'] ) );
        if ( ! empty( $settings['captcha_enabled'] ) ) {
            $provider = $this->contact_captcha_assets();
            $markup .= $this->captcha_provider_widget( 'contact', $provider );
        }
        return $markup;
    }

    /** The caller resolves the saved contact form before verifying its submission. */
    public function verify_contact_spam( $settings ) {
        $honeypot = $this->verify_honeypot( ! empty( $settings['honeypot_enabled'] ) );
        if ( is_wp_error( $honeypot ) || empty( $settings['captcha_enabled'] ) ) {
            return $honeypot;
        }
        return $this->verify_provider_captcha( 'contact', sanitize_key( (string) HMDIA_Registration_Settings::get( 'captcha_provider' ) ) );
    }

    /**
     * Share a successful provider-registration CAPTCHA with its sign-in policy.
     * The owning provider validates its credential and request context first.
     * This is not a public request action and never changes native form behavior.
     */
    public function verify_provider_registration_captcha( $scope ) {
        if ( ! is_string( $scope ) || ! in_array( $scope, array( 'registration', 'popup_registration' ), true ) ) {
            return new WP_Error( 'hmdia_provider_registration_scope', __( 'This registration request is invalid. Please start again.', 'hmdia-login-registration' ) );
        }
        $result = $this->verify_captcha( $scope );
        if ( true === $result && 'recaptcha_v3' === HMDIA_Registration_Settings::get( 'captcha_provider' )
            && $this->captcha_enabled_for( $scope ) && $this->captcha_is_configured( 'recaptcha_v3' ) ) {
            $valid = true;
            $token = HMDIA_Registration_Security::post_scalar_status( 'g-recaptcha-response', 8192, $valid );
            $token = $valid && is_string( $token ) ? sanitize_text_field( $token ) : '';
            if ( '' !== $token ) {
                // Cache only actual verification of this exact form/token in this request.
                $this->verified_security_captcha[ 'recaptcha_v3|' . $scope . '|' . hash( 'sha256', $token ) ] = true;
            }
        }
        return $result;
    }

    /**
     * Create a new account after an installed provider verifies its identity.
     *
     * This PHP integration is deliberately not registered as an AJAX/REST action.
     * The provider owns credential verification and must pass trusted server data;
     * browser fields never establish email authority. Core retains its ordinary
     * registration checks, user storage and approval rules. No session is created.
     *
     * @param array $identity Verified email, optional names and email_authoritative.
     * @param array $context  Registration scope, popup marker and provider name.
     * @return WP_User|WP_Error The exact newly created account, or an error.
     */
    public function create_verified_provider_registration( $identity, $context = array() ) {
        $invalid = new WP_Error( 'hmdia_provider_registration_invalid', __( 'This registration request is invalid. Please start again.', 'hmdia-login-registration' ) );
        if ( ! is_array( $identity ) || array_diff( array_keys( $identity ), array( 'email', 'given_name', 'family_name', 'email_authoritative' ) )
            || ! isset( $identity['email'], $identity['email_authoritative'] ) || ! is_string( $identity['email'] )
            || strlen( $identity['email'] ) > 100 || ! is_email( $identity['email'] ) || sanitize_email( $identity['email'] ) !== $identity['email']
            || ! is_bool( $identity['email_authoritative'] ) || ! is_array( $context )
            || array_diff( array_keys( $context ), array( 'scope', 'popup', 'auth_context', 'provider' ) ) ) {
            return $invalid;
        }
        foreach ( array( 'given_name', 'family_name' ) as $key ) {
            if ( array_key_exists( $key, $identity ) && ( ! is_string( $identity[ $key ] ) || strlen( $identity[ $key ] ) > 255 ) ) {
                return $invalid;
            }
        }
        $scope = array_key_exists( 'scope', $context ) ? $context['scope'] : 'registration';
        $provider = array_key_exists( 'provider', $context ) ? $context['provider'] : 'identity';
        if ( ! is_string( $scope ) || ! in_array( $scope, array( 'registration', 'popup_registration' ), true )
            || ( array_key_exists( 'popup', $context ) && ( ! is_bool( $context['popup'] ) || $context['popup'] !== ( 'popup_registration' === $scope ) ) )
            || ( array_key_exists( 'auth_context', $context ) && '' !== $context['auth_context'] )
            || ! is_string( $provider ) || ! preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/D', $provider )
            || 'POST' !== HMDIA_Registration_Security::request_method() ) {
            return $invalid;
        }
        if ( false === wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' ) ) {
            return new WP_Error( 'hmdia_provider_registration_nonce', __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) );
        }
        $this->validate_request_fields();
        if ( is_user_logged_in() ) {
            return new WP_Error( 'hmdia_provider_registration_signed_in', __( 'You are already signed in.', 'hmdia-login-registration' ) );
        }
        if ( ! empty( $this->request_fields['sav_context'] ) || ! empty( $this->request_fields['sav_woo_native'] )
            || ( 'popup_registration' === $scope ) !== (bool) $this->popup_surface_from_request( 'registration' )
            || ( 'registration' === $scope && ! empty( $this->request_fields['sav_popup_form'] ) ) ) {
            return $invalid;
        }
        if ( ! $identity['email_authoritative'] ) {
            return new WP_Error( 'hmdia_provider_email_verification_required', __( 'This email address requires the normal registration email verification before your account can be created.', 'hmdia-login-registration' ) );
        }
        if ( 'sms_code' === HMDIA_Registration_Settings::get( 'registration_method' ) ) {
            return new WP_Error( 'hmdia_provider_sms_verification_required', __( 'Complete the configured phone verification to create your account with this sign-in method.', 'hmdia-login-registration' ) );
        }

        $email = $identity['email'];
        $restriction = HMDIA_Registration_Restrictions::validate( $email );
        if ( is_wp_error( $restriction ) ) { return $restriction; }
        $paused = HMDIA_Registration_Forms::pause_reason( 0 );
        if ( '' !== $paused ) { return new WP_Error( 'hmdia_registration_paused', $paused ); }
        $posted_email = HMDIA_Registration_Security::post_scalar( 'email', 100 );
        if ( null !== $posted_email && '' !== $posted_email && strtolower( sanitize_email( $posted_email ) ) !== strtolower( $email ) ) {
            return new WP_Error( 'hmdia_provider_registration_email_changed', __( 'Use the email address verified by your identity provider, or start identity verification again.', 'hmdia-login-registration' ) );
        }
        $this->track_security_attempt( 'registration' );
        $this->rate_limit( 'register', $email );
        $captcha = $this->verify_provider_registration_captcha( $scope );
        if ( is_wp_error( $captcha ) ) {
            $captcha->add_data( array( 'required_fields' => array( 'captcha' ) ) );
            return $captcha;
        }
        $access = HMDIA_Registration_Registration_Access::validate_registration( $email );
        if ( is_wp_error( $access ) ) {
            return $access;
        }
        if ( email_exists( $email ) ) {
            return new WP_Error( 'hmdia_provider_registration_email_exists', __( 'An account already exists with that email address. Sign in using your existing method before connecting another sign-in method.', 'hmdia-login-registration' ) );
        }

        $active_builtin_fields = HMDIA_Registration_Registration_Fields::active_registration_builtin_fields();
        $show_username = (bool) HMDIA_Registration_Settings::get( 'reg_show_username' ) && in_array( 'username', $active_builtin_fields, true );
        $show_first = (bool) HMDIA_Registration_Settings::get( 'reg_show_first_name' ) && in_array( 'first_name', $active_builtin_fields, true );
        $show_last = (bool) HMDIA_Registration_Settings::get( 'reg_show_last_name' ) && in_array( 'last_name', $active_builtin_fields, true );
        $show_phone = (bool) HMDIA_Registration_Settings::get( 'reg_show_phone' ) && in_array( 'phone', $active_builtin_fields, true );
        $username = $show_username && isset( $_POST['username'] ) ? sanitize_user( wp_unslash( $_POST['username'] ), true ) : '';
        $posted_first = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
        $posted_last = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
        $first_name = $show_first ? ( '' !== trim( $posted_first ) ? $posted_first : sanitize_text_field( $identity['given_name'] ?? '' ) ) : '';
        $last_name = $show_last ? ( '' !== trim( $posted_last ) ? $posted_last : sanitize_text_field( $identity['family_name'] ?? '' ) ) : '';
        $phone_country = $show_phone && class_exists( 'HMDIA_Registration_Registration_Fields' )
            ? HMDIA_Registration_Registration_Fields::normalize_country( isset( $_POST['phone_country'] ) ? wp_unslash( $_POST['phone_country'] ) : HMDIA_Registration_Settings::get( 'reg_phone_default_country' ) ) : '';
        $phone = $show_phone ? HMDIA_Registration_Registration_Fields::validate_phone_field( 'phone', $phone_country ) : '';
        if ( is_wp_error( $phone ) ) {
            $phone->add_data( array( 'required_fields' => array( 'phone' ) ) );
            return $phone;
        }
        $missing = array();
        if ( $show_username && ( strlen( $username ) < 3 || ! validate_username( $username ) ) ) {
            $missing[] = 'username';
        }
        if ( $show_first && HMDIA_Registration_Settings::get( 'reg_required_icon_first_name' ) && '' === trim( $first_name ) ) {
            $missing[] = 'first_name';
        }
        if ( $show_last && HMDIA_Registration_Settings::get( 'reg_required_icon_last_name' ) && '' === trim( $last_name ) ) {
            $missing[] = 'last_name';
        }
        if ( $show_phone && HMDIA_Registration_Settings::get( 'reg_required_icon_phone' ) && '' === trim( $phone ) ) {
            $missing[] = 'phone';
        }
        if ( HMDIA_Registration_Settings::get( 'reg_terms_enabled' ) && ! HMDIA_Registration_Security::post_flag( 'accept_terms' ) ) {
            $missing[] = 'accept_terms';
        }
        if ( $missing ) {
            return new WP_Error( 'hmdia_provider_registration_requirements', __( 'Complete the required registration fields and accept any configured terms to continue.', 'hmdia-login-registration' ), array( 'required_fields' => $missing ) );
        }
        if ( $show_username && username_exists( $username ) ) {
            return new WP_Error( 'hmdia_provider_registration_username_exists', __( 'That username is already in use.', 'hmdia-login-registration' ), array( 'required_fields' => array( 'username' ) ) );
        }
        $definitions = class_exists( 'HMDIA_Registration_Registration_Fields' ) ? HMDIA_Registration_Registration_Fields::definitions() : array();
        if ( $definitions ) { $definitions = HMDIA_Registration_Registration_Fields::active_submission_definitions( $definitions, 'registration' ); }
        $custom = $definitions ? HMDIA_Registration_Registration_Fields::validate_posted_values( $definitions ) : array();
        if ( is_wp_error( $custom ) ) {
            $field_error = $custom->get_error_data();
            $required_custom = array();
            foreach ( $definitions as $definition ) {
                if ( ! empty( $definition['required'] ) ) {
                    $required_custom[] = HMDIA_Registration_Registration_Fields::field_name( $definition['key'] );
                }
            }
            $custom->add_data( array( 'required_fields' => isset( $field_error['field'] ) ? array( $field_error['field'] ) : ( $required_custom ?: array( 'custom_fields' ) ) ) );
            return $custom;
        }
        $username = $show_username ? $username : $this->username_from_email( $email );
        $errors = HMDIA_Registration_Registration_Access::validate_custom_registration( $username, $email );
        if ( ! ( $errors instanceof WP_Error ) || $errors->has_errors() ) {
            return $errors instanceof WP_Error ? $errors : new WP_Error( 'hmdia_provider_registration_rejected', __( 'Registration could not be validated. Please try again.', 'hmdia-login-registration' ) );
        }
        if ( $definitions ) {
            $custom = HMDIA_Registration_Registration_Fields::process_uploaded_files( $custom, $definitions );
            if ( is_wp_error( $custom ) ) {
                return $custom;
            }
        }
        $snapshot = array( 'email' => array( 'label' => __( 'Email address', 'hmdia-login-registration' ), 'type' => 'email', 'value' => $email ) );
        foreach ( array( 'username' => array( $show_username, __( 'Username', 'hmdia-login-registration' ), $username ), 'first_name' => array( $show_first, __( 'First name', 'hmdia-login-registration' ), $first_name ), 'last_name' => array( $show_last, __( 'Last name', 'hmdia-login-registration' ), $last_name ), 'phone' => array( $show_phone, __( 'Phone number', 'hmdia-login-registration' ), $phone ) ) as $key => $field ) {
            if ( $field[0] ) {
                $snapshot[ $key ] = array( 'label' => $field[1], 'type' => 'phone' === $key ? 'phone' : 'text', 'value' => $field[2] );
            }
        }
        $terms = (bool) HMDIA_Registration_Settings::get( 'reg_terms_enabled' );
        $user = $this->create_user_from_pending_registration( array(
            'registration_provider' => $provider,
            'email' => $email, 'email_optional' => 0, 'username' => $username, 'auto_username' => ! $show_username,
            'email_locale' => HMDIA_Registration_Email_Language::registration_locale(),
            'password_hash' => '', 'passwordless_account' => 1, 'woo_native' => 0, 'auth_context' => '',
            'first_name' => $first_name, 'last_name' => $last_name, 'phone' => $phone, 'phone_country' => $phone_country,
            'custom_fields' => $custom, 'custom_field_definitions' => $definitions, 'registration_core_snapshot' => $snapshot,
            'terms_accepted_at' => $terms ? current_time( 'mysql', true ) : '',
            'terms_url' => $terms ? esc_url_raw( (string) HMDIA_Registration_Settings::get( 'reg_terms_url' ) ) : '',
        ), true );
        if ( $user instanceof WP_User ) {
            $this->verified_provider_registrations[ $user->ID ] = array( 'email' => strtolower( $email ), 'notified' => false );
        }
        return $user;
    }

    /** Notify only the fresh provider-created account, without issuing cookies. */
    public function notify_verified_provider_registration( WP_User $user ) {
        $record = $this->verified_provider_registrations[ $user->ID ] ?? null;
        $fresh = get_user_by( 'id', $user->ID );
        if ( ! is_array( $record ) || ! ( $fresh instanceof WP_User ) || strtolower( $fresh->user_email ) !== $record['email'] ) {
            return new WP_Error( 'hmdia_provider_registration_unavailable', __( 'This registration session is no longer valid. Please start again.', 'hmdia-login-registration' ) );
        }
        $pending = HMDIA_Registration_Registration_Access::is_pending( $fresh->ID );
        if ( ! $record['notified'] ) {
            // Set the one-request guard before hooks/mailers can re-enter this API.
            $this->verified_provider_registrations[ $fresh->ID ]['notified'] = true;
            do_action( 'hmdia_before_registration_complete', $fresh );
            $pending = HMDIA_Registration_Registration_Access::is_pending( $fresh->ID );
            if ( $pending ) {
                do_action( 'hmdia_registration_pending_approval', $fresh );
            } else {
                HMDIA_Registration_Mailer::send_user_registration( $fresh );
                HMDIA_Registration_Mailer::notify_admin_registration( $fresh, 'google' );
            }
        }
        return ! HMDIA_Registration_Registration_Access::is_pending( $fresh->ID );
    }

    /** Account destination for this request's newly created provider user. */
    public function verified_provider_account_url( WP_User $user ) {
        if ( ! isset( $this->verified_provider_registrations[ $user->ID ] ) ) {
            return '';
        }
        $account = class_exists( 'HMDIA_Registration_Account' ) ? HMDIA_Registration_Account::page_url() : '';
        return wp_validate_redirect( $account ?: home_url( '/' ), home_url( '/' ) );
    }

    public function verify_login_security_turnstile( $result, $context ) {
        if ( true === $result ) { return $result; }
        // Native POST bodies do not pass through Core's AJAX shape validator.
        if ( isset( $_POST['cf-turnstile-response'] ) && ( ! is_string( $_POST['cf-turnstile-response'] ) || strlen( $_POST['cf-turnstile-response'] ) > 2048 ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw type/length rejection only; verify_captcha() unslashes and sanitizes the token. the token is verified with Cloudflare below.
            return new WP_Error( 'captcha_invalid' );
        }
        return $this->verify_captcha( $context['scope'], true );
    }

    public function render_login_security_challenge() {
        $this->render_security_challenge( 'wp_login' );
    }

    public function verify_login_security_captcha( $result, $context ) {
        if ( true === $result ) { return $result; }
        $captcha = HMDIA_Registration_Login_Security::challenge_configuration();
        if ( ! $captcha['ready'] || 'recaptcha_v3' !== $captcha['type'] ) { return new WP_Error( 'captcha_unavailable' ); }
        // Reject malformed native form input before passing it to the shared validator.
        if ( isset( $_POST['g-recaptcha-response'] ) && ( ! is_string( $_POST['g-recaptcha-response'] ) || strlen( $_POST['g-recaptcha-response'] ) > 8192 ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw type/length rejection only; verify_captcha() unslashes and sanitizes the token. Google validates the token below.
            return new WP_Error( 'captcha_invalid' );
        }
        return $this->verify_captcha( $context['scope'], 'recaptcha_v3' );
    }

    public function render_woo_login_security_challenge() {
        $this->render_security_challenge( 'woo_native_myaccount_login' );
    }

    private function render_security_challenge( $scope ) {
        if ( ! HMDIA_Registration_Login_Security::form_needs_challenge( $scope ) ) { return; }
        $captcha = HMDIA_Registration_Login_Security::challenge_configuration();
        if ( ! $captcha['ready'] ) { return; }
        $this->assets();
        $this->captcha_assets( $captcha['type'] );
        // Reuse the normal CAPTCHA when the same provider already protects this form.
        if ( $captcha['type'] === HMDIA_Registration_Settings::get( 'captcha_provider' ) && $this->captcha_enabled_for( $scope ) ) { return; }
        echo wp_kses( $this->captcha_widget( $scope, $captcha['type'] ), HMDIA_Registration_Security::allowed_ui_html() );
    }

    public function native_login_assets() {
        if ( HMDIA_Registration_Settings::get( 'captcha_wp_registration' ) || HMDIA_Registration_Settings::get( 'captcha_wp_login' ) || HMDIA_Registration_Settings::get( 'captcha_wp_reset' ) || HMDIA_Registration_Login_Security::form_needs_challenge( 'wp_login' ) ) {
            $this->assets();
            if ( HMDIA_Registration_Login_Security::form_needs_challenge( 'wp_login' ) ) {
                $captcha = HMDIA_Registration_Login_Security::challenge_configuration();
                if ( $captcha['ready'] ) {
                    $this->captcha_assets( $captcha['type'] );
                }
            }
        }
    }

    public function render_native_login_captcha() {
        echo wp_kses( $this->captcha_widget( 'wp_login' ), HMDIA_Registration_Security::allowed_ui_html() );
    }

    public function render_native_registration_captcha() {
        echo wp_kses( $this->captcha_widget( 'wp_registration' ), HMDIA_Registration_Security::allowed_ui_html() );
    }

    public function render_native_reset_captcha() {
        echo wp_kses( $this->captcha_widget( 'wp_reset' ), HMDIA_Registration_Security::allowed_ui_html() );
    }

    private function is_native_login_post( $expected_action ) {
        if ( wp_doing_ajax() || 'POST' !== HMDIA_Registration_Security::request_method( '' ) ) {
            return false;
        }

        $pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed basename is compared only with the fixed wp-login.php filename; no output, query or filesystem operation uses it.
        $script  = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
        if ( 'wp-login.php' !== $pagenow && 'wp-login.php' !== $script ) {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only native form detection compares the sanitized action to fixed names; WordPress owns submission authorization.
        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login';
        if ( 'login' === $expected_action ) {
            return '' === $action || 'login' === $action;
        }
        if ( 'register' === $expected_action ) {
            return 'register' === $action;
        }
        if ( 'lostpassword' === $expected_action ) {
            return in_array( $action, array( 'lostpassword', 'retrievepassword' ), true );
        }
        return false;
    }

    private function verify_native_captcha_once( $scope ) {
        if ( array_key_exists( $scope, $this->native_captcha_results ) ) {
            return $this->native_captcha_results[ $scope ];
        }
        $this->native_captcha_results[ $scope ] = $this->verify_captcha( $scope );
        return $this->native_captcha_results[ $scope ];
    }

    public function verify_native_login_captcha( $user, $username, $password ) {
        if ( ! $this->is_native_login_post( 'login' ) || ! $this->captcha_enabled_for( 'wp_login' ) ) {
            return $user;
        }
        $result = $this->verify_native_captcha_once( 'wp_login' );
        return is_wp_error( $result ) ? $result : $user;
    }

    public function verify_native_registration_captcha( $errors, $sanitized_user_login, $user_email ) {
        if ( ! ( $errors instanceof WP_Error ) || ! $this->is_native_login_post( 'register' ) || ! $this->captcha_enabled_for( 'wp_registration' ) ) {
            return $errors;
        }
        $result = $this->verify_native_captcha_once( 'wp_registration' );
        if ( is_wp_error( $result ) ) {
            foreach ( $result->get_error_messages() as $message ) {
                $errors->add( 'sav_native_registration_captcha', $message );
            }
        }
        return $errors;
    }

    public function verify_native_reset_captcha( $errors, $user_data = null ) {
        if ( ! ( $errors instanceof WP_Error ) || ! $this->is_native_login_post( 'lostpassword' ) || ! $this->captcha_enabled_for( 'wp_reset' ) ) {
            return $errors;
        }
        $result = $this->verify_native_captcha_once( 'wp_reset' );
        if ( is_wp_error( $result ) ) {
            foreach ( $result->get_error_messages() as $message ) {
                $errors->add( 'sav_native_reset_captcha', $message );
            }
        }
        return $errors;
    }

    private function captcha_is_configured( $provider = '' ) {
        $provider = $provider ? $provider : sanitize_key( (string) HMDIA_Registration_Settings::get( 'captcha_provider' ) );
        if ( 'recaptcha_v3' === $provider ) {
            return '' !== trim( (string) HMDIA_Registration_Settings::get( 'recaptcha_site_key' ) ) && '' !== trim( (string) HMDIA_Registration_Settings::get( 'recaptcha_secret_key' ) );
        }
        if ( 'turnstile' === $provider ) {
            return '' !== trim( (string) HMDIA_Registration_Settings::get( 'turnstile_site_key' ) ) && '' !== trim( (string) HMDIA_Registration_Settings::get( 'turnstile_secret_key' ) );
        }
        return false;
    }

    private function honeypot_enabled() {
        return (bool) HMDIA_Registration_Settings::get( 'honeypot_enabled' );
    }

    private function honeypot_field( $enabled = null ) {
        if ( ! ( $enabled ?? $this->honeypot_enabled() ) ) {
            return '';
        }
        return '<div class="sav-honeypot-field" aria-hidden="true" style="position:absolute!important;left:0!important;top:0!important;width:1px!important;height:1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;clip-path:inset(50%)!important;" data-sav-honeypot>'
            . '<label>Leave this field empty<input type="text" name="sav_hp_company_website" value="" tabindex="-1" autocomplete="off" inputmode="none" aria-hidden="true"></label>'
            . '</div>';
    }

    private function verify_honeypot( $enabled = null ) {
        if ( ! ( $enabled ?? $this->honeypot_enabled() ) ) {
            return true;
        }
        // Native forms also use this validator without the AJAX shape gate.
        $honeypot_valid = true;
        $honeypot       = HMDIA_Registration_Security::post_scalar_status( 'sav_hp_company_website', 4096, $honeypot_valid );
        if ( ! $honeypot_valid ) {
            return new WP_Error( 'sav_honeypot_failed', __( 'This request could not be verified. Please try again.', 'hmdia-login-registration' ) );
        }
        $value = null === $honeypot ? '' : trim( $honeypot );
        return '' === $value ? true : new WP_Error( 'sav_honeypot_failed', __( 'This request could not be verified. Please try again.', 'hmdia-login-registration' ) );
    }

    private function captcha_assets( $security_provider = '' ) {
        $provider = $security_provider ?: sanitize_key( (string) HMDIA_Registration_Settings::get( 'captcha_provider' ) );
        $has_scope = HMDIA_Registration_Settings::get( 'captcha_registration' ) || HMDIA_Registration_Settings::get( 'captcha_login' ) || HMDIA_Registration_Settings::get( 'captcha_reset' )
            || HMDIA_Registration_Settings::get( 'captcha_popup' )
            || HMDIA_Registration_Settings::get( 'captcha_wp_registration' ) || HMDIA_Registration_Settings::get( 'captcha_wp_login' ) || HMDIA_Registration_Settings::get( 'captcha_wp_reset' )
            || HMDIA_Registration_Settings::get( 'captcha_woo_registration' ) || HMDIA_Registration_Settings::get( 'captcha_woo_login' ) || HMDIA_Registration_Settings::get( 'captcha_woo_reset' );
        if ( ( ! $has_scope && ! $security_provider ) || ! $this->captcha_is_configured( $provider ) ) {
            return;
        }

        if ( 'recaptcha_v3' === $provider ) {
            $handle   = 'hmdia-registration-google-recaptcha-v3';
            $site_key = rawurlencode( trim( (string) HMDIA_Registration_Settings::get( 'recaptcha_site_key' ) ) );
            // Google maintains this service API URL; null avoids adding a local plugin version to it.
            // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Optional vendor-maintained CAPTCHA API; null deliberately avoids adding a local plugin version to the service URL.
            wp_enqueue_script( $handle, 'https://www.google.com/recaptcha/api.js?render=' . $site_key, array(), null, true );
            wp_script_add_data( $handle, 'strategy', 'async' );
        } elseif ( 'turnstile' === $provider ) {
            // Prepare widgets independently of the larger form bundle and its dependencies.
            // Forms first rendered after the head retain the ordinary footer fallback.
            $in_footer = did_action( 'wp_print_scripts' ) || did_action( 'wp_footer' ) || did_action( 'login_footer' );
            $startup_handle = 'hmdia-registration-turnstile-startup';
            $startup_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/turnstile-startup.js' ), 0, 12 );
            wp_enqueue_script( $startup_handle, HMDIA_REGISTRATION_URL . 'assets/js/turnstile-startup.js', array( hmdia_registration_turnstile_layout_handle( $in_footer ) ), $startup_version, $in_footer );
            wp_localize_script( $startup_handle, 'HMDIA_Registration_Turnstile_Settings', array(
                'captchaRequired' => __( 'Please complete the security verification.', 'hmdia-login-registration' ),
                'turnstileDomain' => __( 'Cloudflare Turnstile is not authorized for this website hostname. Add this domain to the widget in Cloudflare Turnstile settings.', 'hmdia-login-registration' ),
                'turnstileKey' => __( 'Cloudflare Turnstile rejected the configured site key. Please check the Turnstile site key in Security settings.', 'hmdia-login-registration' ),
                'turnstileError' => __( 'Cloudflare Turnstile could not complete verification. Please refresh the page and try again.', 'hmdia-login-registration' ),
            ) );
            $handle = 'hmdia-registration-cloudflare-turnstile';
            // Cloudflare maintains this service API URL; null intentionally omits a local version.
            wp_enqueue_script( $handle, 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=HMDIA_Registration_Turnstile_Ready', array( $startup_handle ), null, $in_footer ); // phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent,PluginCheck.CodeAnalysis.Offloading.OffloadedContent,WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Optional vendor-maintained CAPTCHA API; null deliberately avoids adding a local plugin version to the service URL.
            wp_script_add_data( $handle, 'strategy', 'async' );
        }
    }

    private function contact_captcha_assets() {
        $provider = sanitize_key( (string) HMDIA_Registration_Settings::get( 'captcha_provider' ) );
        if ( $this->captcha_is_configured( $provider ) ) {
            $handle = 'recaptcha_v3' === $provider ? 'hmdia-registration-google-recaptcha-v3' : 'hmdia-registration-cloudflare-turnstile';
            if ( ! wp_script_is( $handle, 'enqueued' ) && ! wp_script_is( $handle, 'done' ) ) {
                $this->captcha_assets( $provider );
            }
        }
        return $provider;
    }

    /** Establish the external connection only when this request enqueues Turnstile. */
    public function turnstile_resource_hints( $urls, $relation_type ) {
        if ( 'preconnect' === $relation_type && wp_script_is( 'hmdia-registration-cloudflare-turnstile', 'enqueued' ) ) {
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Connection hint for the opted-in Turnstile API documented in readme.txt. The hint itself loads no asset.
            $urls[] = 'https://challenges.cloudflare.com';
        }
        return $urls;
    }

    private function captcha_enabled_for( $scope ) {
        if ( 'popup_registration' === $scope ) {
            return ( HMDIA_Registration_Settings::get( 'captcha_popup' ) || HMDIA_Registration_Settings::get( 'captcha_registration' ) )
                && ( $this->honeypot_enabled() || $this->captcha_is_configured() );
        }
        if ( 'popup_login' === $scope ) {
            return ( HMDIA_Registration_Settings::get( 'captcha_popup' ) || HMDIA_Registration_Settings::get( 'captcha_login' ) )
                && ( $this->honeypot_enabled() || $this->captcha_is_configured() );
        }
        $map = array(
            'registration'    => 'captcha_registration',
            'login'           => 'captcha_login',
            'reset'           => 'captcha_reset',
            'contact'         => 'captcha_contact',
            'wp_registration'                 => 'captcha_wp_registration',
            'wp_login'                        => 'captcha_wp_login',
            'wp_reset'                        => 'captcha_wp_reset',
            'woo_myaccount_registration'       => 'captcha_woo_registration',
            'woo_myaccount_login'              => 'captcha_woo_login',
            'woo_myaccount_reset'              => 'captcha_woo_reset',
            'woo_native_myaccount_registration'=> 'captcha_woo_registration',
            'woo_native_myaccount_login'       => 'captcha_woo_login',
            'woo_native_myaccount_reset'       => 'captcha_woo_reset',
        );
        if ( ! isset( $map[ $scope ] ) || ! HMDIA_Registration_Settings::get( $map[ $scope ] ) ) {
            return false;
        }
        return $this->honeypot_enabled() || $this->captcha_is_configured();
    }

    private function captcha_widget( $scope, $security_provider = false ) {
        if ( ! $security_provider && ! $this->captcha_enabled_for( $scope ) ) {
            return '';
        }
        $provider = true === $security_provider ? 'turnstile' : ( $security_provider ?: sanitize_key( (string) HMDIA_Registration_Settings::get( 'captcha_provider' ) ) );
        return $this->honeypot_field() . $this->captcha_provider_widget( $scope, $provider );
    }

    private function captcha_provider_widget( $scope, $provider ) {
        $site_key = 'recaptcha_v3' === $provider ? HMDIA_Registration_Settings::get( 'recaptcha_site_key' ) : ( 'turnstile' === $provider ? HMDIA_Registration_Settings::get( 'turnstile_site_key' ) : '' );

        // WordPress and WooCommerce My Account forms use normal browser
        // submissions, so the authentication layer can prepare CAPTCHA and then submit them.
        $is_native = 0 === strpos( (string) $scope, 'wp_' )
            || 0 === strpos( (string) $scope, 'woo_native_myaccount_' );
        $native_attribute = $is_native ? ' data-ui-native-captcha="' . esc_attr( $scope ) . '"' : '';
        $woo_scope_field = '';
        if ( 0 === strpos( (string) $scope, 'woo_native_' ) ) {
            $scope_nonce = wp_create_nonce( 'sav_woo_captcha_scope_' . $scope );
            $woo_scope_field = '<input type="hidden" name="sav_woo_captcha_scope" value="' . esc_attr( $scope ) . '">'
                . '<input type="hidden" name="sav_woo_captcha_scope_nonce" value="' . esc_attr( $scope_nonce ) . '">';
        }
        $status = $is_native ? '<div class="ui-native-captcha-status" aria-live="polite"></div>' : '';

        if ( 'recaptcha_v3' === $provider && $site_key && $this->captcha_is_configured( $provider ) ) {
            return '<div class="ui-captcha ui-captcha-v3"' . $native_attribute . '>' . $woo_scope_field . '<input type="hidden" name="g-recaptcha-response" value="" data-ui-recaptcha-v3 data-action="sav_' . esc_attr( $scope ) . '"></div>' . $status;
        }
        if ( 'turnstile' === $provider && $site_key && $this->captcha_is_configured( $provider ) ) {
            $widget_id = wp_unique_id( 'ui-turnstile-' );
            return '<div class="ui-captcha ui-captcha-turnstile"' . $native_attribute . '>' . $woo_scope_field . '<div id="' . esc_attr( $widget_id ) . '" data-ui-captcha="turnstile" data-sitekey="' . esc_attr( $site_key ) . '" data-action="sav_' . esc_attr( $scope ) . '"></div></div>' . $status;
        }
        return $woo_scope_field;
    }

    private function verify_captcha( $scope, $security_provider = false ) {
        if ( ! $security_provider && ! $this->captcha_enabled_for( $scope ) ) {
            return true;
        }

        $honeypot = $this->verify_honeypot();
        if ( is_wp_error( $honeypot ) ) {
            return $honeypot;
        }

        $provider = true === $security_provider ? 'turnstile' : ( $security_provider ?: sanitize_key( (string) HMDIA_Registration_Settings::get( 'captcha_provider' ) ) );
        return $this->verify_provider_captcha( $scope, $provider, $security_provider );
    }

    private function verify_provider_captcha( $scope, $provider, $security_provider = false ) {
        // Installed identity providers may exempt only a server-verified request.
        // The honeypot above and all other registration/authentication checks remain required.
        if ( 'turnstile' === $provider && true === apply_filters( 'hmdia_registration_skip_turnstile', false, $scope ) ) {
            return true;
        }
        if ( ! $this->captcha_is_configured( $provider ) ) {
            return $security_provider ? new WP_Error( 'captcha_unavailable' ) : true;
        }
        if ( 'recaptcha_v3' === $provider ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shared spam-validation helper only rejects requests; HMDIA verifies its frontend nonce and native integrations retain their own authorization.
            $token    = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : '';
            $secret   = trim( (string) HMDIA_Registration_Settings::get( 'recaptcha_secret_key' ) );
            $endpoint = 'https://www.google.com/recaptcha/api/siteverify';
        } elseif ( 'turnstile' === $provider ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shared spam-validation helper only rejects requests; HMDIA verifies its frontend nonce and native integrations retain their own authorization.
            $token    = isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '';
            $secret   = trim( (string) HMDIA_Registration_Settings::get( 'turnstile_secret_key' ) );
            $endpoint = 'https://challenges.cloudflare.com/turnstile/v0/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent,PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- Optional documented Turnstile service endpoint, enabled and configured by the administrator.
        } else {
            return true;
        }

        if ( '' === $token ) {
            return new WP_Error( 'captcha_required', __( 'Please complete the security verification.', 'hmdia-login-registration' ) );
        }

        $cache_key = $scope . '|' . hash( 'sha256', $token );
        if ( 'turnstile' === $provider && isset( $this->verified_turnstile[ $cache_key ] ) ) { return true; }
        if ( isset( $this->verified_security_captcha[ $provider . '|' . $cache_key ] ) ) { return true; }

        $body = array(
            'secret'   => $secret,
            'response' => $token,
        );
        $remote_ip = HMDIA_Registration_Mailer::client_ip();
        if ( filter_var( $remote_ip, FILTER_VALIDATE_IP ) ) {
            $body['remoteip'] = $remote_ip;
        }
        if ( 'turnstile' === $provider && function_exists( 'wp_generate_uuid4' ) ) {
            $body['idempotency_key'] = wp_generate_uuid4();
        }

        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout' => 10,
                'body'    => $body,
            )
        );
        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'captcha_unavailable', __( 'Security verification could not connect to the verification service. Please try again.', 'hmdia-login-registration' ) );
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) || empty( $data['success'] ) ) {
            $error_codes = is_array( $data ) && ! empty( $data['error-codes'] ) && is_array( $data['error-codes'] ) ? array_map( 'sanitize_key', $data['error-codes'] ) : array();
            if ( 'turnstile' === $provider && in_array( 'timeout-or-duplicate', $error_codes, true ) ) {
                return new WP_Error( 'captcha_expired', __( 'Security verification expired. Please try again.', 'hmdia-login-registration' ) );
            }
            return new WP_Error( 'captcha_failed', __( 'Security verification failed. Please try again.', 'hmdia-login-registration' ) );
        }

        $expected_action = 'sav_' . $scope;
        $actual_action   = isset( $data['action'] ) ? sanitize_key( $data['action'] ) : '';
        if ( $actual_action !== $expected_action ) {
            return new WP_Error( 'captcha_action_failed', __( 'Security verification did not match this form. Please refresh and try again.', 'hmdia-login-registration' ) );
        }

        $hostname = isset( $data['hostname'] ) ? strtolower( trim( (string) $data['hostname'] ) ) : '';
        if ( '' === $hostname || ! $this->captcha_hostname_allowed( $hostname ) ) {
            return new WP_Error( 'captcha_hostname_failed', __( 'Security verification was issued for a different website. Please refresh and try again.', 'hmdia-login-registration' ) );
        }

        if ( 'recaptcha_v3' === $provider ) {
            $score         = isset( $data['score'] ) ? (float) $data['score'] : 0.0;
            $minimum_score = (float) HMDIA_Registration_Settings::get( 'recaptcha_v3_score' );
            if ( $actual_action !== $expected_action || $score < $minimum_score ) {
                return new WP_Error( 'captcha_score_failed', __( 'Security verification could not confirm this request. Please try again.', 'hmdia-login-registration' ) );
            }
        }

        if ( 'turnstile' === $provider ) { $this->verified_turnstile[ $cache_key ] = true; }
        // A conditional check and the normal form check share one single-use token in this request.
        $security_login = 'recaptcha_v3' === $provider && HMDIA_Registration_Login_Security::available()
            && in_array( $scope, array( 'login', 'popup_login', 'wp_login', 'woo_myaccount_login', 'woo_native_myaccount_login' ), true );
        if ( $security_provider || $security_login ) { $this->verified_security_captcha[ $provider . '|' . $cache_key ] = true; }
        return true;
    }

    private function captcha_hostname_allowed( $hostname ) {
        $hostname = strtolower( preg_replace( '/:\\d+$/', '', trim( (string) $hostname ) ) );
        if ( '' === $hostname ) {
            return false;
        }

        $allowed = array();
        foreach ( array( home_url( '/' ), site_url( '/' ) ) as $url ) {
            $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
            if ( '' !== $host ) {
                $allowed[] = $host;
            }
        }
        $allowed = array_values( array_unique( $allowed ) );
        return in_array( $hostname, $allowed, true );
    }

    /**
     * Convert a renderer-neutral form design into the existing frontend CSS
     * variable contract. This is presentation-only and deliberately has no
     * influence on form processing or authentication.
     */
    private function template_style_vars( $design, $surface ) {
        $design = HMDIA_Registration_Form_Design_Templates::sanitize_values( $design );
        $shadow = HMDIA_Registration_Form_Design_Templates::shadow_css( $design );
        $values = array(
            '--ui-primary'             => $design['accent'],
            '--ui-bg'                  => $design['main_background'],
            '--ui-text'                => $design['main_text'],
            '--ui-muted'               => $design['main_muted'],
            '--ui-border'              => $design['main_border_color'],
            '--ui-card-border-width'   => absint( $design['main_border_width'] ) . 'px',
            '--ui-card-border-style'   => $design['main_border_style'],
            '--ui-card-padding-top'    => absint( $design['main_padding_top'] ) . 'px',
            '--ui-card-padding-right'  => absint( $design['main_padding_right'] ) . 'px',
            '--ui-card-padding-bottom' => absint( $design['main_padding_bottom'] ) . 'px',
            '--ui-card-padding-left'   => absint( $design['main_padding_left'] ) . 'px',
            '--ui-title-size'          => absint( $design['title_font_size'] ) . 'px',
            '--ui-title-weight'        => absint( $design['title_font_weight'] ),
            '--ui-title-color'         => $design['title_color'],
            '--ui-subtitle-size'       => absint( $design['subtitle_font_size'] ) . 'px',
            '--ui-subtitle-weight'     => absint( $design['subtitle_font_weight'] ),
            '--ui-subtitle-color'      => $design['subtitle_color'],
            '--ui-heading-align'       => $design['heading_align'],
            '--ui-label-size'          => absint( $design['label_font_size'] ) . 'px',
            '--ui-label-weight'        => absint( $design['label_font_weight'] ),
            '--ui-label-color'         => $design['label_color'],
            '--hmdia-field-description-size' => absint( $design['description_font_size'] ) . 'px',
            '--hmdia-field-description-color' => $design['description_color'],
            '--ui-required-marker-color' => $design['required_color'],
            '--ui-field-bg'            => $design['field_background'],
            '--ui-field-text'          => $design['field_text'],
            '--ui-field-size'          => absint( $design['field_font_size'] ) . 'px',
            '--ui-field-weight'        => absint( $design['field_font_weight'] ),
            '--ui-field-border-style'  => $design['field_border_style'],
            '--ui-field-border'        => $design['field_border_color'],
            '--ui-choice-text-size'    => absint( $design['choice_text_font_size'] ) . 'px',
            '--ui-choice-text-color'   => $design['choice_text_color'],
            '--ui-choice-link-color'   => $design['choice_link_color'],
            '--ui-choice-box-size'     => absint( $design['choice_box_size'] ) . 'px',
            '--ui-choice-box-bg'       => $design['choice_box_background'],
            '--ui-choice-box-border-width' => absint( $design['choice_box_border_width'] ) . 'px',
            '--ui-choice-box-border'   => $design['choice_box_border_color'],
            '--ui-choice-box-radius'   => absint( $design['choice_box_radius'] ) . 'px',
            '--ui-choice-box-checked'  => $design['choice_checked_background'],
            '--ui-choice-check'        => $design['choice_check_color'],
            '--ui-button-bg'           => $design['button_background'],
            '--ui-button-hover-bg'     => $design['button_hover_background'],
            '--ui-button-text'         => $design['button_text'],
            '--ui-button-hover-text'   => $design['button_hover_text'],
            '--ui-button-size'         => absint( $design['button_font_size'] ) . 'px',
            '--ui-button-weight'       => absint( $design['button_font_weight'] ),
            '--ui-button-border-width' => absint( $design['button_border_width'] ) . 'px',
            '--ui-button-border-style' => $design['button_border_style'],
            '--ui-button-border'       => $design['button_border_color'],
            '--ui-link-text-size'      => absint( $design['link_text_font_size'] ) . 'px',
            '--ui-link-text-weight'    => absint( $design['link_text_font_weight'] ),
            '--ui-link-text-color'     => $design['link_text_color'],
            '--ui-link-anchor-size'    => absint( $design['link_anchor_font_size'] ) . 'px',
            '--ui-link-anchor-weight'  => absint( $design['link_anchor_font_weight'] ),
            '--ui-link-anchor-color'   => $design['link_anchor_color'],
            '--ui-message-size'        => absint( $design['message_font_size'] ) . 'px',
            '--ui-message-weight'      => absint( $design['message_font_weight'] ),
            '--ui-message-radius'      => absint( $design['message_radius'] ) . 'px',
            '--ui-success-bg'          => $design['success_background'],
            '--ui-success-text'        => $design['success_text'],
            '--ui-success-border'      => $design['success_border'],
            '--ui-error-bg'            => $design['error_background'],
            '--ui-error-text'          => $design['error_text'],
            '--ui-error-border'        => $design['error_border'],
            '--ui-max'                 => absint( $design['width'] ) . ( '%' === $design['width_unit'] ? '%' : 'px' ),
            '--ui-shadow'              => $shadow,
        );

        foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
            $values[ '--ui-label-margin-' . $side ] = absint( $design[ 'label_margin_' . $side ] ) . 'px';
            $values[ '--ui-field-border-' . $side ] = absint( $design[ 'field_border_width_' . $side ] ) . 'px';
            $values[ '--ui-field-padding-' . $side ] = absint( $design[ 'field_padding_' . $side ] ) . 'px';
            $values[ '--ui-field-margin-' . $side ] = absint( $design[ 'field_margin_' . $side ] ) . 'px';
            $values[ '--ui-choice-margin-' . $side ] = absint( $design[ 'choice_margin_' . $side ] ) . 'px';
            $values[ '--ui-button-padding-' . $side ] = absint( $design[ 'button_padding_' . $side ] ) . 'px';
            $values[ '--ui-button-margin-' . $side ] = absint( $design[ 'button_margin_' . $side ] ) . 'px';
        }
        foreach ( array( 'top_left' => 'tl', 'top_right' => 'tr', 'bottom_right' => 'br', 'bottom_left' => 'bl' ) as $corner => $suffix ) {
            $values[ '--ui-radius-' . $suffix ] = absint( $design[ 'main_radius_' . $corner ] ) . 'px';
            $values[ '--ui-field-radius-' . $suffix ] = absint( $design[ 'field_radius_' . $corner ] ) . 'px';
            $values[ '--ui-button-radius-' . $suffix ] = absint( $design[ 'button_radius_' . $corner ] ) . 'px';
        }

        // Preserve the established Registration Terms and Login Remember-me
        // variable names so their markup and behavior remain untouched.
        foreach ( array( 'terms', 'remember' ) as $choice_prefix ) {
            $values[ '--ui-' . $choice_prefix . '-text-size' ] = $values['--ui-choice-text-size'];
            $values[ '--ui-' . $choice_prefix . '-text-color' ] = $values['--ui-choice-text-color'];
            $values[ '--ui-' . $choice_prefix . '-box-size' ] = $values['--ui-choice-box-size'];
            $values[ '--ui-' . $choice_prefix . '-box-bg' ] = $values['--ui-choice-box-bg'];
            $values[ '--ui-' . $choice_prefix . '-box-border-width' ] = $values['--ui-choice-box-border-width'];
            $values[ '--ui-' . $choice_prefix . '-box-border' ] = $values['--ui-choice-box-border'];
            $values[ '--ui-' . $choice_prefix . '-box-radius' ] = $values['--ui-choice-box-radius'];
            $values[ '--ui-' . $choice_prefix . '-box-checked' ] = $values['--ui-choice-box-checked'];
            $values[ '--ui-' . $choice_prefix . '-check' ] = $values['--ui-choice-check'];
            foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
                $values[ '--ui-' . $choice_prefix . '-margin-' . $side ] = $values[ '--ui-choice-margin-' . $side ];
            }
        }
        $values['--ui-terms-link-color'] = $values['--ui-choice-link-color'];

        // Optional submit controls leave the established layout untouched until edited.
        if ( ! empty( $design['button_hover_border_color'] ) ) {
            $values['--ui-submit-hover-border'] = $design['button_hover_border_color'];
        }
        $alignment = isset( $design['button_alignment'] ) ? $design['button_alignment'] : 'legacy';
        if ( in_array( $alignment, array( 'left', 'center', 'right', 'full' ), true ) ) {
            $values['--ui-submit-align'] = 'full' === $alignment ? 'stretch' : $alignment;
            $values['--ui-submit-width'] = 'full' === $alignment ? '100%' : 'auto';
        }

        if ( 'registration' === $surface ) {
            $values += HMDIA_Registration_Form_Design_Templates::multi_step_style_vars( $design );
        } else {
            $values['--ui-method-icon-size'] = absint( $design['method_icon_size'] ) . 'px';
            $values['--ui-method-icon-color'] = $design['method_icon_color'];
            if ( $design['method_font_size'] ) {
                $values['--ui-method-font-size'] = $design['method_font_size'] . 'px';
            }
            if ( '' !== $design['method_hover_color'] ) {
                $values['--ui-method-hover-color'] = $design['method_hover_color'];
            }
        }

        $style = '';
        foreach ( $values as $property => $value ) {
            $style .= $property . ':' . esc_attr( $value ) . ';';
        }
        return $style;
    }

    private function style_vars( $prefix, $surface = '' ) {
        $prefix = 'reg' === sanitize_key( (string) $prefix ) ? 'reg' : 'login';
        $surface = sanitize_key( (string) $surface );
        if ( ! in_array( $surface, array( 'registration', 'login', 'popup' ), true ) ) {
            $surface = 'reg' === $prefix ? 'registration' : 'login';
        }
        if ( is_callable( array( 'HMDIA_Registration_Form_Design_Templates', 'resolve' ) ) && is_callable( array( 'HMDIA_Registration_Form_Design_Templates', 'sanitize_values' ) ) ) {
            $variant = 'reg' === $prefix ? 'registration' : 'login';
            return $this->template_style_vars( HMDIA_Registration_Form_Design_Templates::resolve( $surface, $variant ), $surface );
        }

        $shadow = HMDIA_Registration_Settings::get( $prefix . '_shadow' ) ? '0 18px 50px rgba(15,23,42,.10)' : 'none';
        $unit   = '%' === HMDIA_Registration_Settings::get( $prefix . '_max_width_unit' ) ? '%' : 'px';
        $width  = absint( HMDIA_Registration_Settings::get( $prefix . '_max_width' ) );
        $width  = '%' === $unit ? min( 100, max( 20, $width ) ) : min( 1200, max( 240, $width ) );
        $max    = $width . $unit;
        $values = array(
            '--ui-primary'             => HMDIA_Registration_Settings::get( $prefix . '_primary' ),
            '--ui-bg'                  => HMDIA_Registration_Settings::get( $prefix . '_background' ),
            '--ui-text'                => HMDIA_Registration_Settings::get( $prefix . '_text' ),
            '--ui-muted'               => HMDIA_Registration_Settings::get( $prefix . '_muted' ),
            '--ui-border'              => HMDIA_Registration_Settings::get( $prefix . '_border' ),
            '--ui-label-size'          => absint( HMDIA_Registration_Settings::get( $prefix . '_label_font_size' ) ) . 'px',
            '--ui-label-weight'        => absint( HMDIA_Registration_Settings::get( $prefix . '_label_font_weight' ) ),
            '--ui-label-color'         => HMDIA_Registration_Settings::get( $prefix . '_label_color' ),
            '--ui-label-margin-top'    => absint( HMDIA_Registration_Settings::get( $prefix . '_label_margin_top' ) ) . 'px',
            '--ui-label-margin-right'  => absint( HMDIA_Registration_Settings::get( $prefix . '_label_margin_right' ) ) . 'px',
            '--ui-label-margin-bottom' => absint( HMDIA_Registration_Settings::get( $prefix . '_label_margin_bottom' ) ) . 'px',
            '--ui-label-margin-left'   => absint( HMDIA_Registration_Settings::get( $prefix . '_label_margin_left' ) ) . 'px',
            '--ui-field-bg'            => HMDIA_Registration_Settings::get( $prefix . '_field_background' ),
            '--ui-field-text'          => HMDIA_Registration_Settings::get( $prefix . '_field_text' ),
            '--ui-field-size'          => absint( HMDIA_Registration_Settings::get( $prefix . '_field_font_size' ) ) . 'px',
            '--ui-field-border'        => HMDIA_Registration_Settings::get( $prefix . '_field_border_color' ),
            '--ui-field-border-top'    => absint( HMDIA_Registration_Settings::get( $prefix . '_field_border_width_top' ) ) . 'px',
            '--ui-field-border-right'  => absint( HMDIA_Registration_Settings::get( $prefix . '_field_border_width_right' ) ) . 'px',
            '--ui-field-border-bottom' => absint( HMDIA_Registration_Settings::get( $prefix . '_field_border_width_bottom' ) ) . 'px',
            '--ui-field-border-left'   => absint( HMDIA_Registration_Settings::get( $prefix . '_field_border_width_left' ) ) . 'px',
            '--ui-field-padding-top'   => absint( HMDIA_Registration_Settings::get( $prefix . '_field_padding_top' ) ) . 'px',
            '--ui-field-padding-right' => absint( HMDIA_Registration_Settings::get( $prefix . '_field_padding_right' ) ) . 'px',
            '--ui-field-padding-bottom'=> absint( HMDIA_Registration_Settings::get( $prefix . '_field_padding_bottom' ) ) . 'px',
            '--ui-field-padding-left'  => absint( HMDIA_Registration_Settings::get( $prefix . '_field_padding_left' ) ) . 'px',
            '--ui-field-margin-top'    => absint( HMDIA_Registration_Settings::get( $prefix . '_field_margin_top' ) ) . 'px',
            '--ui-field-margin-right'  => absint( HMDIA_Registration_Settings::get( $prefix . '_field_margin_right' ) ) . 'px',
            '--ui-field-margin-bottom' => absint( HMDIA_Registration_Settings::get( $prefix . '_field_margin_bottom' ) ) . 'px',
            '--ui-field-margin-left'   => absint( HMDIA_Registration_Settings::get( $prefix . '_field_margin_left' ) ) . 'px',
            '--ui-field-radius-tl'     => absint( HMDIA_Registration_Settings::get( $prefix . '_field_radius_top_left' ) ) . 'px',
            '--ui-field-radius-tr'     => absint( HMDIA_Registration_Settings::get( $prefix . '_field_radius_top_right' ) ) . 'px',
            '--ui-field-radius-br'     => absint( HMDIA_Registration_Settings::get( $prefix . '_field_radius_bottom_right' ) ) . 'px',
            '--ui-field-radius-bl'     => absint( HMDIA_Registration_Settings::get( $prefix . '_field_radius_bottom_left' ) ) . 'px',
            '--ui-button-bg'           => HMDIA_Registration_Settings::get( $prefix . '_button_background' ),
            '--ui-button-hover-bg'     => HMDIA_Registration_Settings::get( $prefix . '_button_hover_background' ),
            '--ui-button-text'         => HMDIA_Registration_Settings::get( $prefix . '_button_text_color' ),
            '--ui-button-hover-text'   => HMDIA_Registration_Settings::get( $prefix . '_button_hover_text_color' ),
            '--ui-button-size'         => absint( HMDIA_Registration_Settings::get( $prefix . '_button_font_size' ) ) . 'px',
            '--ui-button-weight'       => absint( HMDIA_Registration_Settings::get( $prefix . '_button_font_weight' ) ),
            '--ui-button-margin-top'   => absint( HMDIA_Registration_Settings::get( $prefix . '_button_margin_top' ) ) . 'px',
            '--ui-button-margin-bottom'=> absint( HMDIA_Registration_Settings::get( $prefix . '_button_margin_bottom' ) ) . 'px',
            '--ui-link-text-size'     => absint( HMDIA_Registration_Settings::get( $prefix . '_link_text_font_size' ) ) . 'px',
            '--ui-link-text-weight'   => absint( HMDIA_Registration_Settings::get( $prefix . '_link_text_font_weight' ) ),
            '--ui-link-text-color'    => HMDIA_Registration_Settings::get( $prefix . '_link_text_color' ),
            '--ui-link-anchor-size'   => absint( HMDIA_Registration_Settings::get( $prefix . '_link_anchor_font_size' ) ) . 'px',
            '--ui-link-anchor-weight' => absint( HMDIA_Registration_Settings::get( $prefix . '_link_anchor_font_weight' ) ),
            '--ui-link-anchor-color'  => HMDIA_Registration_Settings::get( $prefix . '_link_anchor_color' ),
            '--ui-radius-tl'           => absint( HMDIA_Registration_Settings::get( $prefix . '_radius_top_left' ) ) . 'px',
            '--ui-radius-tr'           => absint( HMDIA_Registration_Settings::get( $prefix . '_radius_top_right' ) ) . 'px',
            '--ui-radius-br'           => absint( HMDIA_Registration_Settings::get( $prefix . '_radius_bottom_right' ) ) . 'px',
            '--ui-radius-bl'           => absint( HMDIA_Registration_Settings::get( $prefix . '_radius_bottom_left' ) ) . 'px',
            '--ui-button-radius-tl'    => absint( HMDIA_Registration_Settings::get( $prefix . '_button_radius_top_left' ) ) . 'px',
            '--ui-button-radius-tr'    => absint( HMDIA_Registration_Settings::get( $prefix . '_button_radius_top_right' ) ) . 'px',
            '--ui-button-radius-br'    => absint( HMDIA_Registration_Settings::get( $prefix . '_button_radius_bottom_right' ) ) . 'px',
            '--ui-button-radius-bl'    => absint( HMDIA_Registration_Settings::get( $prefix . '_button_radius_bottom_left' ) ) . 'px',
            '--ui-max'                 => $max,
            '--ui-shadow'              => $shadow,
        );
        $values['--ui-required-marker-color'] = HMDIA_Registration_Settings::get( 'reg' === $prefix ? 'reg_required_icon_color' : 'login_required_icon_color' );
        if ( 'reg' === $prefix ) {
            $values['--ui-terms-text-size'] = absint( HMDIA_Registration_Settings::get( 'reg_terms_text_font_size' ) ) . 'px';
            $values['--ui-terms-text-color'] = HMDIA_Registration_Settings::get( 'reg_terms_text_color' );
            $values['--ui-terms-link-color'] = HMDIA_Registration_Settings::get( 'reg_terms_link_color' );
            $values['--ui-terms-box-size'] = absint( HMDIA_Registration_Settings::get( 'reg_terms_checkbox_size' ) ) . 'px';
            $values['--ui-terms-box-bg'] = HMDIA_Registration_Settings::get( 'reg_terms_checkbox_background' );
            $values['--ui-terms-box-border'] = HMDIA_Registration_Settings::get( 'reg_terms_checkbox_border_color' );
            $values['--ui-terms-box-border-width'] = absint( HMDIA_Registration_Settings::get( 'reg_terms_checkbox_border_width' ) ) . 'px';
            $values['--ui-terms-box-radius'] = absint( HMDIA_Registration_Settings::get( 'reg_terms_checkbox_radius' ) ) . 'px';
            $values['--ui-terms-box-checked'] = HMDIA_Registration_Settings::get( 'reg_terms_checkbox_checked_background' );
            $values['--ui-terms-check'] = HMDIA_Registration_Settings::get( 'reg_terms_checkbox_check_color' );
            $values['--ui-terms-margin-top'] = absint( HMDIA_Registration_Settings::get( 'reg_terms_margin_top' ) ) . 'px';
            $values['--ui-terms-margin-bottom'] = absint( HMDIA_Registration_Settings::get( 'reg_terms_margin_bottom' ) ) . 'px';
        }
        if ( 'login' === $prefix ) {
            $values['--ui-remember-text-size'] = absint( HMDIA_Registration_Settings::get( 'login_remember_font_size' ) ) . 'px';
            $values['--ui-remember-text-color'] = HMDIA_Registration_Settings::get( 'login_remember_text_color' );
            $values['--ui-remember-box-size'] = absint( HMDIA_Registration_Settings::get( 'login_remember_checkbox_size' ) ) . 'px';
            $values['--ui-remember-box-bg'] = HMDIA_Registration_Settings::get( 'login_remember_checkbox_background' );
            $values['--ui-remember-box-border'] = HMDIA_Registration_Settings::get( 'login_remember_checkbox_border_color' );
            $values['--ui-remember-box-border-width'] = absint( HMDIA_Registration_Settings::get( 'login_remember_checkbox_border_width' ) ) . 'px';
            $values['--ui-remember-box-radius'] = absint( HMDIA_Registration_Settings::get( 'login_remember_checkbox_radius' ) ) . 'px';
            $values['--ui-remember-box-checked'] = HMDIA_Registration_Settings::get( 'login_remember_checkbox_checked_background' );
            $values['--ui-remember-check'] = HMDIA_Registration_Settings::get( 'login_remember_checkbox_check_color' );
            $values['--ui-remember-margin-top'] = absint( HMDIA_Registration_Settings::get( 'login_remember_margin_top' ) ) . 'px';
            $values['--ui-remember-margin-bottom'] = absint( HMDIA_Registration_Settings::get( 'login_remember_margin_bottom' ) ) . 'px';
        }
        $style = '';
        foreach ( $values as $property => $value ) {
            $style .= $property . ':' . esc_attr( $value ) . ';';
        }
        return $style;
    }

    private function registration_terms_field() {
        if ( ! HMDIA_Registration_Settings::get( 'reg_terms_enabled' ) ) {
            return '';
        }

        $id        = wp_unique_id( 'ui-terms-' );
        $text      = trim( (string) HMDIA_Registration_Settings::display_text( 'reg_terms_text' ) );
        $link_text = trim( (string) HMDIA_Registration_Settings::display_text( 'reg_terms_link_text' ) );
        $url       = trim( (string) HMDIA_Registration_Settings::get( 'reg_terms_url' ) );

        ob_start();
        ?>
        <div class="ui-terms-row">
            <label class="ui-terms-control" for="<?php echo esc_attr( $id ); ?>">
                <input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="accept_terms" value="1" aria-required="true" data-ui-terms-required>
                <span class="ui-terms-box" aria-hidden="true"><svg viewBox="0 0 20 20" focusable="false" aria-hidden="true"><path d="M4.5 10.5 8.2 14 15.5 6.5"></path></svg></span>
            </label>
            <div class="ui-terms-copy">
                <?php if ( '' !== $text ) : ?><label for="<?php echo esc_attr( $id ); ?>" class="ui-terms-text"><?php echo esc_html( $text ); ?></label><?php endif; ?>
                <?php if ( '' !== $link_text ) : ?>
                    <?php if ( '' !== $url ) : ?>
                        <a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $link_text ); ?></a>
                    <?php else : ?>
                        <span class="ui-terms-link-text"><?php echo esc_html( $link_text ); ?></span>
                    <?php endif; ?>
                <?php endif; ?>
                <i class="ui-required-marker" aria-hidden="true">*</i>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function auth_context_from_request() {

        $context = $this->request_fields['sav_context'] ?? '';
        if ( ! function_exists( 'wc_get_page_id' ) || ! HMDIA_Registration_WooCommerce::sanitize_context( $context ) ) {
            return '';
        }
        $current_url = $this->local_auth_url( $this->request_fields['current_url'] ?? '' );
        $account_page = (int) wc_get_page_id( 'myaccount' );
        return $current_url && $account_page > 0 && $account_page === (int) url_to_postid( $current_url ) ? HMDIA_Registration_WooCommerce::CONTEXT_MYACCOUNT : '';
    }

    private function requested_native_woo_method( $form_type, $context ) {
        if ( empty( $this->request_fields['sav_woo_native'] ) || ! class_exists( 'HMDIA_Registration_WooCommerce' ) ) {
            return '';
        }
        $context = HMDIA_Registration_WooCommerce::sanitize_context( $context );
        $method  = $this->request_fields['sav_auth_method'] ?? '';
        if ( ! in_array( $method, array( 'otp', 'magic' ), true ) ) {
            return '';
        }
        return HMDIA_Registration_WooCommerce::feature_enabled_for_form( $method, $context, $form_type ) ? $method : '';
    }

    private function native_woo_captcha_scope( $context, $form_type ) {
        return class_exists( 'HMDIA_Registration_WooCommerce' ) ? HMDIA_Registration_WooCommerce::native_captcha_scope( $context, $form_type ) : '';
    }

    private function custom_auth_captcha_scope( $scope, $auth_context ) {
        if ( HMDIA_Registration_WooCommerce::CONTEXT_MYACCOUNT === $auth_context && in_array( $scope, array( 'login', 'registration' ), true ) ) {
            $account_scope = 'woo_myaccount_' . $scope;
            if ( $account_scope === apply_filters( 'hmdia_registration_woo_account_captcha_scope', $scope ) ) {
                return $account_scope;
            }
        }
        return $scope;
    }

    private function verification_enabled( $form_type, $method ) {
        $form_type = 'registration' === $form_type ? 'registration' : 'login';
        $key = $form_type . ( 'magic' === $method ? '_verification_link' : '_verification' );
        return (bool) HMDIA_Registration_Settings::get( $key );
    }

    private function form_show_password( $form_type ) {
        $key = 'registration' === $form_type ? 'reg_show_password' : 'login_show_password';
        return (bool) HMDIA_Registration_Settings::get( $key );
    }

    public function register_passwordless_button_text() {
        foreach ( array( 'reg_passwordless_button', 'login_passwordless_button' ) as $key ) {
            $label = trim( (string) HMDIA_Registration_Settings::get_saved( $key ) );
            if ( '' !== $label && ! in_array( $label, self::STOCK_PASSWORDLESS_BUTTONS, true ) ) {
                HMDIA_Registration_Multilingual::text( $label, $key, true );
            }
        }
    }

    private function passwordless_button_text( $key, $label ) {
        switch ( $label ) {
            case 'Send Email OTP':
                return __( 'Send Email OTP', 'hmdia-login-registration' );
            case 'Send SMS OTP':
                return __( 'Send SMS OTP', 'hmdia-login-registration' );
            case 'Send email code':
                return __( 'Send email code', 'hmdia-login-registration' );
            case 'Send SMS code':
                return __( 'Send SMS code', 'hmdia-login-registration' );
            case 'Send Magic Link':
                return __( 'Send Magic Link', 'hmdia-login-registration' );
        }
        if ( 'reg_passwordless_button' === $key && HMDIA_Registration_Forms::active() ) {
            $key = HMDIA_Registration_Multilingual::registration_context() . ' / ' . $key;
        }
        return HMDIA_Registration_Multilingual::text( $label, $key );
    }

    private function passwordless_form_copy( $form_type ) {
        if ( 'registration' === $form_type ) {
            $registration_method = sanitize_key( (string) HMDIA_Registration_Settings::get( 'registration_method' ) );
            if ( ! in_array( $registration_method, array( 'email_code', 'magic_link', 'sms_code' ), true ) ) {
                return array( 'button' => '', 'note' => '' );
            }
            $method = 'magic_link' === $registration_method ? 'link' : ( 'sms_code' === $registration_method ? 'sms' : 'code' );
        } else {
            if ( ! HMDIA_Registration_Settings::get( 'passwordless_enabled' ) ) {
                return array( 'button' => '', 'note' => '' );
            }
            $method = sanitize_key( (string) HMDIA_Registration_Settings::get( 'passwordless_method' ) );
        }

        $is_registration = 'registration' === $form_type;
        $button_key = $is_registration ? 'reg_passwordless_button' : 'login_passwordless_button';
        $custom_button = trim( (string) HMDIA_Registration_Settings::get( $button_key ) );
        if ( $is_registration && in_array( $custom_button, self::STOCK_PASSWORDLESS_BUTTONS, true ) ) {
            // These are HMDIA's automatic method labels, not a site-specific override.
            // Recalculate them whenever Registration method changes so SMS can never
            // display the stale "Send Email OTP" label from an older saved setting.
            $custom_button = '';
        }
        $custom_button = $this->passwordless_button_text( $button_key, $custom_button );
        if ( 'sms' === $method ) {
            return array(
                'button' => '' !== $custom_button ? $custom_button : __( 'Send SMS OTP', 'hmdia-login-registration' ),
                'note'   => __( 'No password needed. We’ll send an SMS OTP to verify your phone and create your account.', 'hmdia-login-registration' ),
            );
        }
        if ( 'link' === $method ) {
            return array(
                'button' => '' !== $custom_button ? $custom_button : __( 'Send Magic Link', 'hmdia-login-registration' ),
                'note'   => $is_registration
                    ? __( 'No password needed. We’ll send a Magic Link to verify your email and create your account.', 'hmdia-login-registration' )
                    : $this->signin_method_note( 'magic_link' ),
            );
        }

        return array(
            'button' => '' !== $custom_button ? $custom_button : __( 'Send Email OTP', 'hmdia-login-registration' ),
            'note'   => $is_registration
                ? __( 'No password needed. We’ll send an Email OTP to verify your email and create your account.', 'hmdia-login-registration' )
                : $this->signin_method_note( 'email_code' ),
        );
    }

    private function login_identity_mode() {
        $mode = sanitize_key( (string) HMDIA_Registration_Settings::get( 'login_identity' ) );
        if ( ! in_array( $mode, array( 'email', 'username', 'username_email', 'phone' ), true ) ) {
            $mode = HMDIA_Registration_Settings::get( 'login_show_username' ) ? 'username_email' : 'email';
        }
        return $mode;
    }

    private function enabled_signin_methods() {
        $methods = array();

        if ( HMDIA_Registration_Settings::get( 'signin_password_enabled' ) ) {
            $methods[] = 'password';
        }
        if ( HMDIA_Registration_Settings::get( 'signin_email_code_enabled' ) ) {
            $methods[] = 'email_code';
        }
        if ( HMDIA_Registration_Settings::get( 'signin_magic_link_enabled' ) ) {
            $methods[] = 'magic_link';
        }
        if ( HMDIA_Registration_Settings::get( 'signin_sms_enabled' ) ) {
            $methods[] = 'sms_code';
        }
        $preview_passkey = HMDIA_Registration_Settings::preview_primary_passkey_available();
        $passkey_enabled = null !== $preview_passkey ? $preview_passkey : ( version_compare( (string) HMDIA_Registration_Features::pro_constant( 'VERSION' ), '2.0.40', '>=' ) && class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::passkey_passwordless_enabled() );
        if ( $passkey_enabled ) {
            $methods[] = 'passkey';
        }

        // Keep the form usable if an old or partially migrated configuration has
        // no server-side primary method. Settings normalization normally prevents this.
        if ( ! array_intersect( array( 'password', 'email_code', 'magic_link', 'sms_code' ), $methods ) ) {
            array_unshift( $methods, 'password' );
        }

        return array_values( array_unique( $methods ) );
    }

    private function default_signin_method() {
        $enabled = $this->enabled_signin_methods();
        $default = sanitize_key( (string) HMDIA_Registration_Settings::get( 'default_signin_method' ) );
        if ( 'email_otp' === $default ) {
            $default = 'email_code';
        }
        if ( in_array( $default, $enabled, true ) ) {
            return $default;
        }

        foreach ( array( 'password', 'email_code', 'magic_link', 'sms_code' ) as $candidate ) {
            if ( in_array( $candidate, $enabled, true ) ) {
                return $candidate;
            }
        }
        return 'password';
    }

    private function signin_submit_label( $method ) {
        $legacy_passwordless_label = HMDIA_Registration_Settings::get( 'passwordless_enabled' )
            ? $this->passwordless_button_text( 'login_passwordless_button', trim( (string) HMDIA_Registration_Settings::get( 'login_passwordless_button' ) ) )
            : '';

        if ( 'email_code' === $method ) {
            return '' !== $legacy_passwordless_label ? $legacy_passwordless_label : __( 'Send Email OTP', 'hmdia-login-registration' );
        }
        if ( 'magic_link' === $method ) {
            return '' !== $legacy_passwordless_label ? $legacy_passwordless_label : __( 'Send Magic Link', 'hmdia-login-registration' );
        }
        if ( 'sms_code' === $method ) {
            return __( 'Send SMS OTP', 'hmdia-login-registration' );
        }
        if ( 'passkey' === $method ) {
            return __( 'Sign in with a passkey', 'hmdia-login-registration' );
        }
        return (string) HMDIA_Registration_Settings::display_text( 'login_button' );
    }

    private function signin_method_note( $method ) {
        if ( 'email_code' === $method ) {
            return __( 'No password needed. We’ll send you an Email OTP to sign in.', 'hmdia-login-registration' );
        }
        if ( 'magic_link' === $method ) {
            return __( 'No password needed. We’ll email you a magic link to sign in.', 'hmdia-login-registration' );
        }
        if ( 'sms_code' === $method ) {
            return __( 'No password needed. We’ll send you an SMS OTP to sign in.', 'hmdia-login-registration' );
        }
        if ( 'passkey' === $method ) {
            return __( 'Enter your account email, then use your passkey to sign in.', 'hmdia-login-registration' );
        }
        return '';
    }

    /** Decorative icons for the built-in sign-in choices. */
    private function signin_method_icon( $method ) {
        $icons = array(
            'password'   => '<path fill-rule="evenodd" d="M7 9V7a5 5 0 0 1 10 0v2h.5a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-11a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2H7Zm2.5 0h5V7a2.5 2.5 0 0 0-5 0v2Zm2.5 4a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3Z"></path>',
            'email_code' => '<path fill-rule="evenodd" d="M4.5 5h15A2.5 2.5 0 0 1 22 7.5v9a2.5 2.5 0 0 1-2.5 2.5h-15A2.5 2.5 0 0 1 2 16.5v-9A2.5 2.5 0 0 1 4.5 5Zm1 3a.85.85 0 0 1 1.2-.14L12 12l5.3-4.14a.85.85 0 0 1 1.05 1.34l-5.83 4.56a.85.85 0 0 1-1.04 0L5.64 9.2A.85.85 0 0 1 5.5 8Z"></path>',
            'sms_code'   => '<path fill-rule="evenodd" d="M7 4h10a5 5 0 0 1 5 5v4a5 5 0 0 1-5 5H9l-4.8 2.8A.8.8 0 0 1 3 20.1v-3.3A5 5 0 0 1 2 13V9a5 5 0 0 1 5-5Zm.5 5.9a1.1 1.1 0 1 0 0 2.2 1.1 1.1 0 0 0 0-2.2Zm4.5 0a1.1 1.1 0 1 0 0 2.2 1.1 1.1 0 0 0 0-2.2Zm4.5 0a1.1 1.1 0 1 0 0 2.2 1.1 1.1 0 0 0 0-2.2Z"></path>',
            'magic_link' => '<path fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" d="m7.4 11.9-2.5 2.5a3.35 3.35 0 0 0 4.74 4.74l3.4-3.4m3.56-3.64 2.5-2.5a3.35 3.35 0 0 0-4.74-4.74l-3.4 3.4m-1.76 6.54 5.6-5.6"></path>',
            'passkey'    => '<circle cx="8" cy="7.2" r="3.5"></circle><path d="M2 19v-.75A5.25 5.25 0 0 1 7.25 13h1.5c1.5 0 2.91.64 3.9 1.73a5.03 5.03 0 0 0 .12 5.27H3a1 1 0 0 1-1-1Z"></path><path fill-rule="evenodd" d="M16.5 13a3.5 3.5 0 1 0 3.33 4.58h.91v1.37h1.4v-1.37h.7V15.4h-3.01A3.5 3.5 0 0 0 16.5 13Zm0 2.12a1.38 1.38 0 1 1 0 2.76 1.38 1.38 0 0 1 0-2.76Z"></path>',
        );
        if ( ! isset( $icons[ $method ] ) ) {
            return '';
        }
        return '<svg class="ui-auth-method-icon" viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false">' . $icons[ $method ] . '</svg>';
    }

    public function render_admin_preview_form( $prefix, $popup = false ) {
        $prefix = 'reg' === sanitize_key( (string) $prefix ) ? 'reg' : 'login';
        if ( 'reg' === $prefix ) {
            return $this->render_registration( false, '', (bool) $popup, true );
        }
        return $this->render_login( true, false, '', (bool) $popup );
    }

    public function render_admin_preview_reset() {
        return $this->render_reset();
    }

    private function render_registration( $auth_mode = false, $auth_context = '', $popup = false, $preview = false ) {
		$form_id = HMDIA_Registration_Forms::active();
		if ( ! $preview && ( $form_id || ! $auth_context ) ) {
		    $unavailable = HMDIA_Registration_Forms::pause_reason( $form_id );
		    if ( '' !== $unavailable ) {
		        $panel_id = $auth_mode ? ' id="' . esc_attr( is_string( $auth_mode ) ? $auth_mode . '-registration' : 'access-register' ) . '"' : '';
		        return '<div class="ui-wrap ui-registration"' . $panel_id . '><div class="ui-card" role="status">' . esc_html( $unavailable ) . '</div></div>';
		    }
		}
		$password_rules      = HMDIA_Registration_Password_Policy::rules();
		$password_min_length = absint( $password_rules['min_length'] );

        $show_labels        = HMDIA_Registration_Settings::get( 'reg_show_labels' );
        $show_placeholders  = (bool) HMDIA_Registration_Settings::get( 'reg_show_placeholders' );
        $show_username   = HMDIA_Registration_Settings::get( 'reg_show_username' );
        $show_first_name = HMDIA_Registration_Settings::get( 'reg_show_first_name' );
        $show_last_name  = HMDIA_Registration_Settings::get( 'reg_show_last_name' );
        $show_phone      = HMDIA_Registration_Settings::get( 'reg_show_phone' );
        $registration_method = sanitize_key( (string) HMDIA_Registration_Settings::get( 'registration_method' ) );
        $show_email      = 'sms_code' !== $registration_method || (bool) HMDIA_Registration_Settings::get( 'reg_show_email' );
        $auth_context    = class_exists( 'HMDIA_Registration_WooCommerce' ) ? HMDIA_Registration_WooCommerce::sanitize_context( $auth_context ) : '';
        $show_password   = $this->form_show_password( 'registration' );
        $show_confirm    = $show_password && HMDIA_Registration_Settings::get( 'reg_show_password_confirm' );
        $passwordless_copy = $this->passwordless_form_copy( 'registration' );
        $submit_text = $passwordless_copy['button'] ? $passwordless_copy['button'] : HMDIA_Registration_Settings::display_text( 'reg_button' );
        // Core Registration credentials are always required whenever they are visible.
        // First name, last name and phone remain optional fields that administrators
        // may explicitly require from the Registration designer.
        $first_required = $show_first_name && (bool) HMDIA_Registration_Settings::get( 'reg_required_icon_first_name' );
        $last_required  = $show_last_name && (bool) HMDIA_Registration_Settings::get( 'reg_required_icon_last_name' );
        $phone_required = $show_phone && (bool) HMDIA_Registration_Settings::get( 'reg_required_icon_phone' );
        $custom_field_definitions = class_exists( 'HMDIA_Registration_Registration_Fields' ) ? HMDIA_Registration_Registration_Fields::definitions() : array();
        $registration_field_order = class_exists( 'HMDIA_Registration_Registration_Fields' ) ? HMDIA_Registration_Registration_Fields::field_order( $custom_field_definitions ) : array( 'username', 'first_name', 'last_name', 'email', 'phone', 'password', 'password_confirm' );
        $approval_pending = HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_approval_pending', 'sav_approval_pending' ) );
        $approval_login_url = HMDIA_Registration_Settings::auth_page_url( 'login' );
        $approval_login_url = $approval_login_url ? $approval_login_url : home_url( '/' );

        ob_start();
        ?>
        <div class="ui-wrap ui-registration" <?php if ( $auth_mode ) : ?>id="<?php echo esc_attr( is_string( $auth_mode ) ? $auth_mode . '-registration' : 'access-register' ); ?>"<?php endif; ?> style="<?php echo esc_attr( $this->style_vars( 'reg', $popup ? 'popup' : 'registration' ) ); ?>" data-ui-root data-hmdia-form-design>
            <div class="ui-card">
                <div class="ui-view<?php echo $approval_pending ? ' active' : ''; ?> ui-approval-pending-view" data-view="approval-pending">
                    <div class="ui-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9 9 9 0 0 0-9-9Zm0 4v5l3.2 2"></path></svg>
                    </div>
                    <div class="ui-head">
                        <h2 tabindex="-1"><?php esc_html_e( 'Registration complete', 'hmdia-login-registration' ); ?></h2>
                        <p><?php esc_html_e( 'Your account is waiting for administrator approval. You’ll be able to sign in after your account is approved.', 'hmdia-login-registration' ); ?></p>
                    </div>
                    <div class="ui-center ui-approval-back"><a class="ui-link" href="<?php echo esc_url( $approval_login_url ); ?>">&larr; <?php esc_html_e( 'Back to login', 'hmdia-login-registration' ); ?></a></div>
                </div>
                <div class="ui-view <?php echo $approval_pending ? '' : 'active'; ?>" data-view="register">
                    <div class="ui-head"><h2><?php echo esc_html( HMDIA_Registration_Settings::display_text( 'reg_title' ) ); ?></h2><p><?php echo esc_html( HMDIA_Registration_Settings::display_text( 'reg_subtitle' ) ); ?></p></div>
                    <form class="ui-form" method="post" data-hmdia-form-guard data-ui-form="register" novalidate>
                        <?php if ( $form_id ) : ?>
                            <input type="hidden" name="hmdia_reg_id" value="<?php echo esc_attr( (string) $form_id ); ?>">
                            <input type="hidden" name="hmdia_reg_key" value="<?php echo esc_attr( wp_create_nonce( HMDIA_Registration_Forms::form_nonce( $form_id ) ) ); ?>">
                        <?php endif; ?>
                        <?php HMDIA_Registration_Security::render_form_script_notice( 'reset' ); ?>
                        <div class="ui-hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true"></label></div>
                        <?php if ( $popup ) : ?><input type="hidden" name="sav_popup_form" value="registration"><input type="hidden" name="sav_popup_form_nonce" value="<?php echo esc_attr( wp_create_nonce( 'sav_popup_form' ) ); ?>"><?php endif; ?>
                        <?php if ( $auth_context ) : ?><input type="hidden" name="sav_context" value="<?php echo esc_attr( $auth_context ); ?>"><?php endif; ?>
                        <?php foreach ( $registration_field_order as $field_token ) : ?>
                            <?php
                            if ( class_exists( 'HMDIA_Registration_Registration_Fields' ) && ( $visual = HMDIA_Registration_Registration_Fields::visual_block( $field_token ) ) ) {
                                HMDIA_Registration_Registration_Fields::render_visual_block( $visual );
                                continue;
                            }
                            $layout_default = class_exists( 'HMDIA_Registration_Registration_Fields' ) ? HMDIA_Registration_Registration_Fields::layout_markup( $field_token ) : false;
                            $layout_html = apply_filters( 'hmdia_registration_layout_token', $layout_default, $field_token );
                            if ( false !== $layout_html ) {
                                echo wp_kses( $layout_html, array( 'div' => array( 'class' => true ) ) );
                                continue;
                            }
                            $description = (string) HMDIA_Registration_Settings::get( 'reg_description_' . $field_token );
                            if ( 'password' === $field_token && '' === trim( $description ) ) {
                                $description = HMDIA_Registration_Password_Policy::hint();
                            }
                            ?>
                            <?php if ( 'username' === $field_token && $show_username ) : ?>
                                <?php $this->input( 'username', __( 'Username', 'hmdia-login-registration' ), 'text', 'username', $show_labels, 0, true, true, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'reg_placeholder_username' ) : '', '', $description ); ?>
                            <?php elseif ( 'first_name' === $field_token && $show_first_name ) : ?>
                                <?php $this->input( 'first_name', __( 'First name', 'hmdia-login-registration' ), 'text', 'given-name', $show_labels, 0, $first_required, $first_required, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'reg_placeholder_first_name' ) : '', '', $description ); ?>
                            <?php elseif ( 'last_name' === $field_token && $show_last_name ) : ?>
                                <?php $this->input( 'last_name', __( 'Last name', 'hmdia-login-registration' ), 'text', 'family-name', $show_labels, 0, $last_required, $last_required, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'reg_placeholder_last_name' ) : '', '', $description ); ?>
                            <?php elseif ( 'phone' === $field_token && $show_phone ) : ?>
                                <?php if ( class_exists( 'HMDIA_Registration_Registration_Fields' ) ) { HMDIA_Registration_Registration_Fields::render_phone_field( $show_labels, $phone_required, 'phone', __( 'Phone number', 'hmdia-login-registration' ), $show_placeholders ? HMDIA_Registration_Settings::display_text( 'reg_placeholder_phone' ) : '', '', true, $description ); } else { $this->input( 'phone', __( 'Phone number', 'hmdia-login-registration' ), 'tel', 'tel', $show_labels, 0, $phone_required, $phone_required, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'reg_placeholder_phone' ) : '', '', $description ); } ?>
                            <?php elseif ( 'email' === $field_token && $show_email ) : ?>
                                <?php $this->input( 'email', __( 'Email address', 'hmdia-login-registration' ), 'email', 'email', $show_labels, 0, true, true, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'reg_placeholder_email' ) : '', '', $description ); ?>
                            <?php elseif ( 'password' === $field_token && $show_password ) : ?>
                                <?php $this->input( 'password', __( 'Password', 'hmdia-login-registration' ), 'password', 'new-password', $show_labels, $password_min_length, true, true, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'reg_placeholder_password' ) : '', '', $description ); ?>
                            <?php elseif ( 'password_confirm' === $field_token && $show_confirm ) : ?>
                                <?php $this->input( 'password_confirm', __( 'Confirm password', 'hmdia-login-registration' ), 'password', 'new-password', $show_labels, $password_min_length, true, true, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'reg_placeholder_password_confirm' ) : '', '', $description ); ?>
                            <?php elseif ( 0 === strpos( $field_token, 'custom:' ) && ! $auth_context && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) : ?>
                                <?php HMDIA_Registration_Registration_Fields::render_custom_field_by_key( substr( $field_token, 7 ), $show_labels, $custom_field_definitions ); ?>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php
                        /** Presentation-only form-flow configuration; registered providers own escaping their markup. */
                        do_action( 'hmdia_registration_form_flow_markup', 'registration', $custom_field_definitions, is_admin() );
                        ?>
                        <?php echo wp_kses( $this->registration_terms_field(), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                        <?php if ( $passwordless_copy['note'] ) : ?><div class="ui-passwordless-note" role="note"><?php echo esc_html( $passwordless_copy['note'] ); ?></div><?php endif; ?>
                        <?php echo wp_kses( $this->captcha_widget( $this->custom_auth_captcha_scope( $popup ? 'popup_registration' : 'registration', $auth_context ) ), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                        <div class="ui-status" role="status" aria-live="polite"></div>
                        <div class="ui-submit-spacing"><button class="ui-submit" type="submit" disabled data-hmdia-await-handler><span><?php echo esc_html( $submit_text ); ?></span><i class="ui-spinner"></i></button></div>
                    </form>
                    <?php if ( ! $form_id ) : ?>
                    <?php do_action( 'hmdia_registration_registration_provider_controls', array( 'surface' => 'registration', 'auth_context' => $auth_context, 'popup' => (bool) $popup ) ); ?>
                    <?php endif; ?>
                    <?php echo wp_kses( $this->account_prompt( 'registration', $auth_mode ), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                </div>
                <?php echo wp_kses( $this->verification_view(), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                <?php echo wp_kses( $this->link_verification_view( 'registration' ), HMDIA_Registration_Security::allowed_ui_html() ); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_login( $include_reset = false, $auth_mode = false, $auth_context = '', $popup = false ) {
        $show_labels        = HMDIA_Registration_Settings::get( 'login_show_labels' );
        $show_placeholders  = (bool) HMDIA_Registration_Settings::get( 'login_show_placeholders' );
        $identity_mode  = $this->login_identity_mode();
        $auth_context   = class_exists( 'HMDIA_Registration_WooCommerce' ) ? HMDIA_Registration_WooCommerce::sanitize_context( $auth_context ) : '';
        $signin_methods = $this->enabled_signin_methods();
        $default_method = $this->default_signin_method();
        $show_password  = in_array( 'password', $signin_methods, true );
        $has_reset_link = (bool) $this->password_reset_session();
        $initial_2fa    = $this->initial_two_factor_state();
        $has_2fa_flow   = ! empty( $initial_2fa['active'] );

        if ( 'phone' === $identity_mode ) {
            $login_label        = __( 'Phone number', 'hmdia-login-registration' );
            $login_type         = 'tel';
            $login_autocomplete = 'tel';
            $login_placeholder  = HMDIA_Registration_Settings::display_text( 'login_placeholder_phone' );
        } elseif ( 'email' === $identity_mode ) {
            $login_label        = __( 'Email address', 'hmdia-login-registration' );
            $login_type         = 'email';
            $login_autocomplete = 'username';
            $login_placeholder  = HMDIA_Registration_Settings::display_text( 'login_placeholder_email' );
        } elseif ( 'username' === $identity_mode ) {
            $login_label        = __( 'Username', 'hmdia-login-registration' );
            $login_type         = 'text';
            $login_autocomplete = 'username';
            $login_placeholder  = HMDIA_Registration_Settings::display_text( 'login_placeholder_username' );
        } else {
            $login_label        = __( 'Username or email', 'hmdia-login-registration' );
            $login_type         = 'text';
            $login_autocomplete = 'username';
            $login_placeholder  = HMDIA_Registration_Settings::display_text( 'login_placeholder_username_email' );
        }

        $show_passkey_login = in_array( 'passkey', $signin_methods, true );
        if ( $show_passkey_login ) {
            $login_autocomplete .= ' webauthn';
        }

        $login_form_id = wp_unique_id( 'hmdia-login-form-' );

        $submit_text          = $this->signin_submit_label( $default_method );
        $default_method_note  = $this->signin_method_note( $default_method );
        $email_code_note      = $this->signin_method_note( 'email_code' );
        $magic_link_note      = $this->signin_method_note( 'magic_link' );
        $sms_code_note        = $this->signin_method_note( 'sms_code' );
        $passkey_note         = $this->signin_method_note( 'passkey' );
        $method_labels = array(
            'password'   => __( 'Password', 'hmdia-login-registration' ),
            'email_code' => __( 'Email OTP', 'hmdia-login-registration' ),
            'magic_link' => __( 'Magic Link', 'hmdia-login-registration' ),
            'sms_code'   => __( 'SMS OTP', 'hmdia-login-registration' ),
            'passkey'    => __( 'Passkey', 'hmdia-login-registration' ),
        );
        $provider_context = array( 'surface' => 'login', 'auth_context' => $auth_context, 'popup' => (bool) $popup );
        $signin_provider_controls = $this->signin_provider_controls( $provider_context );
        $show_method_switcher = count( $signin_methods ) + count( $signin_provider_controls ) > 1;
        $alternate_methods_label = HMDIA_Registration_Settings::get( 'login_alternate_methods_label' );
        if ( 'or continue with' === $alternate_methods_label ) {
            $alternate_methods_label = __( 'or continue with', 'hmdia-login-registration' );
        }
        if ( ! is_string( $alternate_methods_label ) || '' === trim( $alternate_methods_label ) ) {
            $alternate_methods_label = __( 'or continue with', 'hmdia-login-registration' );
        }
        $alternate_methods_per_row = (int) HMDIA_Registration_Settings::get( 'login_alternate_methods_per_row' );
        $alternate_methods_id = $login_form_id . '-alternate-methods';
        $initial_identity_group = 'password' === $default_method ? 'primary' : ( 'sms_code' === $default_method ? 'phone' : 'email' );
        $needs_email_identity   = 'email' === $identity_mode || in_array( 'email_code', $signin_methods, true ) || in_array( 'magic_link', $signin_methods, true ) || $show_passkey_login;
        $needs_phone_identity   = 'phone' === $identity_mode || in_array( 'sms_code', $signin_methods, true );

        $popup_style = $this->style_vars( 'login', $popup ? 'popup' : 'login' );
        $login_style = $popup ? $this->style_vars( 'login', 'login' ) : $popup_style;
        $root_style  = $popup && $has_reset_link ? $login_style : $popup_style;

        ob_start();
        ?>
        <div class="ui-wrap ui-login" <?php if ( $auth_mode ) : ?>id="<?php echo esc_attr( is_string( $auth_mode ) ? $auth_mode . '-login' : 'access-login' ); ?>"<?php endif; ?> style="<?php echo esc_attr( $root_style ); ?>" data-ui-root data-hmdia-form-design<?php if ( $popup ) : ?> data-ui-popup-form-style="<?php echo esc_attr( $popup_style ); ?>" data-ui-login-form-style="<?php echo esc_attr( $login_style ); ?>"<?php endif; ?>>
            <div class="ui-card">
                <div class="ui-view <?php echo ( $has_reset_link || $has_2fa_flow ) ? '' : 'active'; ?>" data-view="login">
                    <?php if ( HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_approval_pending', 'sav_approval_pending' ) ) ) : ?>
                        <div class="ui-notice ui-notice-info"><?php esc_html_e( 'Your registration is verified and waiting for administrator approval. We will email you when you can sign in.', 'hmdia-login-registration' ); ?></div>
                    <?php endif; ?>
                    <?php if ( ! $popup && HMDIA_Registration_Security::get_flag( 'hmdia_registration_signed_out' ) ) : ?>
                        <div class="ui-notice ui-notice-success hmdia-closable" role="status"><span><?php esc_html_e( 'You are signed out.', 'hmdia-login-registration' ); ?></span><button type="button" class="hmdia-close-message" data-hmdia-close-message aria-label="<?php esc_attr_e( 'Close', 'hmdia-login-registration' ); ?>"><svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m3.5 3.5 9 9m0-9-9 9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button></div>
                    <?php endif; ?>
                    <?php if ( HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_native_auth_redirected', 'sav_native_auth_redirected' ) ) ) : ?>
                        <div class="ui-notice ui-notice-info"><?php esc_html_e( 'For your security, complete authentication on this secure sign-in page.', 'hmdia-login-registration' ); ?></div>
                    <?php endif; ?>
                    <div class="ui-head"><h2><?php echo esc_html( HMDIA_Registration_Settings::display_text( 'login_title' ) ); ?></h2><p><?php echo esc_html( HMDIA_Registration_Settings::display_text( 'login_subtitle' ) ); ?></p></div>
                    <form id="<?php echo esc_attr( $login_form_id ); ?>" name="<?php echo esc_attr( $login_form_id ); ?>" class="ui-form hmdia-login-form" method="post" data-hmdia-form-guard autocomplete="on" aria-label="<?php esc_attr_e( 'Sign in', 'hmdia-login-registration' ); ?>" data-ui-form="login" data-ui-login-identity-mode="<?php echo esc_attr( $identity_mode ); ?>" novalidate>
                        <?php HMDIA_Registration_Security::render_form_script_notice( 'reset' ); ?>
                        <div class="ui-hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true"></label></div>
                        <?php if ( $popup ) : ?><input type="hidden" name="sav_popup_login" value="1"><input type="hidden" name="sav_popup_form" value="login"><input type="hidden" name="sav_popup_form_nonce" value="<?php echo esc_attr( wp_create_nonce( 'sav_popup_form' ) ); ?>"><?php endif; ?>
                        <?php if ( $auth_context ) : ?><input type="hidden" name="sav_context" value="<?php echo esc_attr( $auth_context ); ?>"><?php endif; ?>
                        <input type="hidden" name="auth_method" value="<?php echo esc_attr( $default_method ); ?>" data-ui-auth-method>
                        <?php if ( 'phone' !== $identity_mode ) : ?>
                            <fieldset class="ui-login-identity-group" data-ui-login-identity-group data-ui-login-identity-primary <?php echo 'email' === $identity_mode ? 'data-ui-login-identity-email' : ''; ?> <?php echo 'primary' === $initial_identity_group || ( 'email' === $initial_identity_group && 'email' === $identity_mode ) ? '' : 'hidden disabled'; ?>>
                                <?php $this->input( 'login', $login_label, $login_type, $login_autocomplete, $show_labels, 0, true, true, $show_placeholders ? $login_placeholder : '', $login_form_id . '-username' ); ?>
                            </fieldset>
                        <?php endif; ?>
                        <?php if ( $needs_email_identity && 'email' !== $identity_mode ) : ?>
                            <fieldset class="ui-login-identity-group" data-ui-login-identity-group data-ui-login-identity-email <?php echo 'email' === $initial_identity_group ? '' : 'hidden disabled'; ?>>
                                <?php $this->input( 'login', __( 'Email address', 'hmdia-login-registration' ), 'email', 'username', $show_labels, 0, true, true, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'login_placeholder_email' ) : '', $login_form_id . '-email' ); ?>
                            </fieldset>
                        <?php endif; ?>
                        <?php if ( $needs_phone_identity ) : ?>
                            <fieldset class="ui-login-identity-group" data-ui-login-identity-group data-ui-login-identity-phone <?php echo 'phone' === $identity_mode ? 'data-ui-login-identity-primary' : ''; ?> <?php echo 'phone' === $initial_identity_group || ( 'primary' === $initial_identity_group && 'phone' === $identity_mode ) ? '' : 'hidden disabled'; ?>>
                                <?php if ( class_exists( 'HMDIA_Registration_Registration_Fields' ) ) : ?>
                                    <?php HMDIA_Registration_Registration_Fields::render_phone_field( $show_labels, true, 'login', __( 'Phone number', 'hmdia-login-registration' ), $show_placeholders ? HMDIA_Registration_Settings::display_text( 'login_placeholder_phone' ) : '' ); ?>
                                <?php else : ?>
                                    <?php $this->input( 'login', __( 'Phone number', 'hmdia-login-registration' ), 'tel', 'tel', $show_labels, 0, true, true, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'login_placeholder_phone' ) : '' ); ?>
                                <?php endif; ?>
                            </fieldset>
                        <?php endif; ?>
                        <?php if ( $show_password ) : ?>
                            <div data-ui-password-method-field <?php echo 'password' === $default_method ? '' : 'hidden'; ?>>
                                <?php $this->input( 'password', __( 'Password', 'hmdia-login-registration' ), 'password', 'current-password', $show_labels, 0, true, true, $show_placeholders ? HMDIA_Registration_Settings::display_text( 'login_placeholder_password' ) : '', $login_form_id . '-current-password' ); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ( HMDIA_Registration_Settings::get( 'login_show_remember_me' ) ) : ?>
                            <div class="ui-row ui-remember-row">
                                <label class="ui-remember-control">
                                    <input type="checkbox" name="remember" value="1">
                                    <span class="ui-remember-box" aria-hidden="true"><svg viewBox="0 0 20 20" focusable="false" aria-hidden="true"><path d="M4.5 10.5 8.2 14 15.5 6.5"></path></svg></span>
                                    <span class="ui-remember-text"><?php esc_html_e( 'Remember me', 'hmdia-login-registration' ); ?></span>
                                </label>
                            </div>
                        <?php endif; ?>
                        <div
                            class="ui-passwordless-note"
                            role="note"
                            data-ui-auth-method-note
                            data-ui-note-email-code="<?php echo esc_attr( $email_code_note ); ?>"
                            data-ui-note-magic-link="<?php echo esc_attr( $magic_link_note ); ?>"
                            data-ui-note-sms-code="<?php echo esc_attr( $sms_code_note ); ?>"
                            data-ui-note-passkey="<?php echo esc_attr( $passkey_note ); ?>"
                            <?php echo '' === $default_method_note ? 'hidden' : ''; ?>
                        ><?php echo esc_html( $default_method_note ); ?></div>
                        <?php echo wp_kses( $this->captcha_widget( $this->custom_auth_captcha_scope( $popup ? 'popup_login' : 'login', $auth_context ) ), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                        <div class="ui-status" role="status" aria-live="polite"></div>
                        <div class="ui-submit-spacing">
                            <button
                                class="ui-submit"
                                type="submit"
                                disabled data-hmdia-await-handler
                                data-ui-auth-submit
                                data-ui-label-password="<?php echo esc_attr( $this->signin_submit_label( 'password' ) ); ?>"
                                data-ui-label-email-code="<?php echo esc_attr( $this->signin_submit_label( 'email_code' ) ); ?>"
                                data-ui-label-magic-link="<?php echo esc_attr( $this->signin_submit_label( 'magic_link' ) ); ?>"
                                data-ui-label-sms-code="<?php echo esc_attr( $this->signin_submit_label( 'sms_code' ) ); ?>"
                                data-ui-label-passkey="<?php echo esc_attr( $this->signin_submit_label( 'passkey' ) ); ?>"
                            ><span><?php echo esc_html( $submit_text ); ?></span><i class="ui-spinner"></i></button>
                        </div>
                    </form>

                    <?php if ( $show_method_switcher ) : ?>
                        <div class="ui-signin-method-switcher" data-ui-alternate-methods-display="open" data-ui-alternate-methods-per-row="<?php echo esc_attr( $alternate_methods_per_row ); ?>">
                            <div id="<?php echo esc_attr( $alternate_methods_id . '-heading' ); ?>" class="ui-auth-method-heading" data-ui-auth-method-heading><span><?php echo esc_html( $alternate_methods_label ); ?></span></div>
                            <div id="<?php echo esc_attr( $alternate_methods_id ); ?>" class="ui-auth-method-menu" data-ui-auth-method-menu role="group" aria-labelledby="<?php echo esc_attr( $alternate_methods_id . '-heading' ); ?>">
                                <?php foreach ( array( 'password', 'magic_link', 'email_code', 'sms_code', 'passkey', 'providers' ) as $signin_method ) : ?>
                                    <?php
                                    if ( 'providers' === $signin_method ) {
                                        $this->render_signin_provider_controls( $signin_provider_controls, $provider_context );
                                        continue;
                                    }
                                    if ( ! in_array( $signin_method, $signin_methods, true ) ) {
                                        continue;
                                    }
                                    ?>
                                    <?php if ( 'passkey' === $signin_method ) : ?>
                                        <button type="button" class="ui-auth-method-button" data-ui-passkey-login data-ui-auth-method-choice="passkey" data-ui-auth-method-value="passkey" <?php echo $signin_method === $default_method ? 'hidden' : ''; ?>><?php echo wp_kses( $this->signin_method_icon( $signin_method ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $method_labels['passkey'] ); ?></span></button>
                                    <?php else : ?>
                                        <button type="button" class="ui-auth-method-button" data-ui-auth-method-choice="<?php echo esc_attr( $signin_method ); ?>" data-ui-auth-method-value="<?php echo esc_attr( $signin_method ); ?>" <?php echo $signin_method === $default_method ? 'hidden' : ''; ?>><?php echo wp_kses( $this->signin_method_icon( $signin_method ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $method_labels[ $signin_method ] ); ?></span></button>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <?php if ( $show_passkey_login ) : ?><div class="ui-passkey-status" data-ui-passkey-login-status role="status" aria-live="polite" hidden></div><?php endif; ?>
                        </div>
                    <?php elseif ( $show_passkey_login ) : ?>
                        <div class="ui-passkey-primary">
                            <button type="button" class="ui-passkey-button" data-ui-passkey-login data-ui-auth-method-choice="passkey"><svg class="ui-passkey-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="8" cy="12" r="4"></circle><path d="M12 12h9m-3 0v3m-3-3v2"></path></svg><span><?php esc_html_e( 'Sign in with a passkey', 'hmdia-login-registration' ); ?></span></button>
                            <div class="ui-passkey-status" data-ui-passkey-login-status role="status" aria-live="polite" hidden></div>
                        </div>
                    <?php endif; ?>

                    <?php echo wp_kses( $this->account_prompt( 'login', $auth_mode ), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                    <?php
                    $lost_password_link = $this->lost_password_link( $include_reset, $show_password );
                    if ( HMDIA_Registration_WooCommerce::CONTEXT_MYACCOUNT === $auth_context && $lost_password_link ) {
                        $lost_password_link = apply_filters( 'hmdia_registration_woo_lost_password_link', $lost_password_link );
                    }
                    if ( $lost_password_link ) :
                        ?><div class="ui-lost-password-under"><?php echo wp_kses( $lost_password_link, HMDIA_Registration_Security::allowed_ui_html() ); ?></div><?php
                    endif;
                    ?>
                </div>
                <?php echo wp_kses( $this->verification_view(), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                <?php echo wp_kses( $this->two_factor_view( $initial_2fa ), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                <?php echo wp_kses( $this->link_verification_view(), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                <?php if ( $include_reset ) : echo wp_kses( $this->reset_views(), HMDIA_Registration_Security::allowed_ui_html() ); endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /** Presentation-only provider controls; providers own their authentication handlers. */
    private function signin_provider_controls( $context ) {
        $contributions = apply_filters( 'hmdia_registration_signin_provider_controls', array(), $context );
        $providers = array();
        if ( ! is_array( $contributions ) ) {
            return $providers;
        }
        foreach ( $contributions as $id => $definition ) {
            if ( ! is_string( $id ) || '' === $id || strlen( $id ) > 64 || sanitize_key( $id ) !== $id
                || in_array( $id, array( 'password', 'email_code', 'magic_link', 'sms_code', 'passkey' ), true )
                || ! is_array( $definition ) || empty( $definition['render_callback'] ) || ! is_callable( $definition['render_callback'] ) ) {
                continue;
            }
            $providers[ $id ] = $definition;
        }
        return $providers;
    }

    private function render_signin_provider_controls( $providers, $context ) {
        foreach ( $providers as $provider ) {
            // Trusted extension callbacks own context-appropriate output escaping.
            call_user_func( $provider['render_callback'], $context );
        }
    }

    private function initial_two_factor_state() {
        $state = array( 'active' => false, 'token' => '', 'methods' => array() );
        if ( ! class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) ) {
            return $state;
        }
        // This is an unauthenticated continuation credential, not a CSRF nonce.
        // The Pro flow lookup binds it to one user, purpose, expiry and enrolled methods.
        $token = HMDIA_Registration_Security::get_token_alias( array( 'hmdia_registration_2fa_flow', 'sav_2fa_flow' ), 20, 128, true );
        if ( '' === $token ) {
            return $state;
        }
        $flow = HMDIA_Registration_Features::pro_class( 'strong-auth' )::get_2fa_flow( $token );
        if ( ! is_array( $flow ) || ! isset( $flow['user_id'] ) || ! HMDIA_Registration_Security::positive_id( $flow['user_id'] ) ) {
            return $state;
        }
        $user = get_user_by( 'id', HMDIA_Registration_Security::positive_id( $flow['user_id'] ) );
        if ( ! ( $user instanceof WP_User ) || ! HMDIA_Registration_Features::pro_class( 'strong-auth' )::should_require_2fa( $user ) ) {
            return $state;
        }
        $methods = ! empty( $flow['methods'] ) && is_array( $flow['methods'] ) ? array_values( array_map( 'sanitize_key', $flow['methods'] ) ) : HMDIA_Registration_Features::pro_class( 'strong-auth' )::enrolled_methods( $user );
        if ( empty( $methods ) ) {
            return $state;
        }
        return array( 'active' => true, 'token' => $token, 'methods' => $methods );
    }

    private function two_factor_view( $initial = array() ) {
        $active  = ! empty( $initial['active'] );
        $token   = ! empty( $initial['token'] ) ? (string) $initial['token'] : '';
        $methods = ! empty( $initial['methods'] ) && is_array( $initial['methods'] ) ? array_map( 'sanitize_key', $initial['methods'] ) : array();
        ob_start();
        ?>
        <div class="ui-view <?php echo $active ? 'active' : ''; ?>" data-view="two-factor" data-ui-initial-2fa-token="<?php echo esc_attr( $token ); ?>" data-ui-initial-2fa-methods="<?php echo esc_attr( implode( ',', $methods ) ); ?>">
            <div class="ui-head"><h2><?php esc_html_e( 'Two-factor authentication', 'hmdia-login-registration' ); ?></h2><p><?php esc_html_e( 'Complete one more security step to sign in.', 'hmdia-login-registration' ); ?></p></div>
            <form class="ui-form" method="post" data-hmdia-form-guard data-ui-form="two-factor" novalidate>
                <?php HMDIA_Registration_Security::render_form_script_notice( 'reset' ); ?>
                <input type="hidden" name="flow_token" value="<?php echo esc_attr( $token ); ?>">
                <div class="ui-2fa-method-chooser" data-ui-2fa-method-chooser></div>
                <div data-ui-2fa-code-wrap hidden>
                    <label class="ui-field-front ui-auth-challenge-field">
                        <span data-ui-2fa-code-label><?php esc_html_e( 'Verification code', 'hmdia-login-registration' ); ?></span>
                        <input class="ui-auth-challenge-input" type="text" name="code" inputmode="text" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" placeholder="<?php esc_attr_e( '6-digit code or recovery code', 'hmdia-login-registration' ); ?>">
                    </label>
                    <div class="ui-submit-spacing"><button class="ui-submit" type="submit" disabled data-hmdia-await-handler><span><?php esc_html_e( 'Verify', 'hmdia-login-registration' ); ?></span><i class="ui-spinner"></i></button></div>
                </div>
                    <div class="ui-status" role="status" aria-live="polite"></div>
                    <button type="button" class="ui-link ui-2fa-sms-resend" data-ui-2fa-sms-resend hidden><?php esc_html_e( 'Resend code', 'hmdia-login-registration' ); ?></button>
            </form>
            <div class="ui-2fa-passkey-wrap" data-ui-2fa-passkey-wrap hidden>
                <button type="button" class="ui-passkey-button" data-ui-2fa-passkey><svg class="ui-passkey-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="8" cy="12" r="4"></circle><path d="M12 12h9m-3 0v3m-3-3v2"></path></svg><span><?php esc_html_e( 'Verify with a passkey', 'hmdia-login-registration' ); ?></span></button>
            </div>
            <button type="button" class="ui-link" data-ui-2fa-change-method hidden><?php esc_html_e( 'Choose another method', 'hmdia-login-registration' ); ?></button>
            <button type="button" class="ui-link ui-2fa-back" data-ui-switch="login"><?php esc_html_e( 'Back to sign in', 'hmdia-login-registration' ); ?></button>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_reset() {
        ob_start();
        ?>
        <div class="ui-wrap ui-login" style="<?php echo esc_attr( $this->style_vars( 'login' ) ); ?>" data-ui-root data-hmdia-form-design>
            <div class="ui-card"><?php echo wp_kses( $this->reset_views( true ), HMDIA_Registration_Security::allowed_ui_html() ); ?></div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function password_reset_cookie_name() {
        // Existing browsers and reset-submit budgets share this stable cookie name.
        return 'hmdia_registration_reset_session_' . substr( hash( 'sha256', home_url( '/' ) ), 0, 12 );
    }

    private function password_reset_session_key( $token ) {
        return 'hmdia_registration_reset_session_' . substr( hash( 'sha256', (string) $token ), 0, 40 );
    }

    private function password_reset_session() {
        $cookie_name = $this->password_reset_cookie_name();
        $token = HMDIA_Registration_Security::cookie_token( $cookie_name, 32 );
        if ( strlen( $token ) < 32 ) {
            return false;
        }
        $session = HMDIA_Registration_Compatibility::get_transient( $this->password_reset_session_key( $token ) );
        if ( ! is_array( $session ) || empty( $session['key'] ) || empty( $session['login'] ) ) {
            return false;
        }
        return $session;
    }

    private function clear_password_reset_session() {
        $cookie_name = $this->password_reset_cookie_name();
        $token = HMDIA_Registration_Security::cookie_token( $cookie_name, 32 );
        if ( $token ) {
            HMDIA_Registration_Compatibility::delete_transient( $this->password_reset_session_key( $token ) );
        }
        if ( ! headers_sent() ) {
            setcookie(
                $cookie_name,
                '',
                array(
                    'expires'  => time() - HOUR_IN_SECONDS,
                    'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
                    'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
                    'secure'   => is_ssl(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                )
            );
        }
        unset( $_COOKIE[ $cookie_name ] );
    }

    /**
     * Exchange WordPress' reset key and login from the emailed URL for an
     * HttpOnly, short-lived server-side session, then immediately redirect to a
     * clean URL so the reset secret does not remain in history or referrers.
     */
    public function exchange_password_reset_link() {
        $reset_marker = HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_reset', 'sav_reset' ) );
        $login_raw    = HMDIA_Registration_Security::get_scalar( 'login', 190 );
        if ( ! $reset_marker || null === $login_raw ) {
            return;
        }
        // WordPress's emailed reset key is itself the purpose-bound authorization
        // credential. check_password_reset_key() below validates its account and expiry.
        $key   = HMDIA_Registration_Security::get_token( 'key', 1 );
        $login = $login_raw;
        $base  = remove_query_arg( array( 'hmdia_registration_reset', 'sav_reset', 'key', 'login', 'hmdia_registration_reset_invalid', 'sav_reset_invalid' ) );
        $user  = HMDIA_Registration_Settings::get( 'passwordless_enabled' ) ? new WP_Error( 'sav_passwordless' ) : check_password_reset_key( $key, $login );

        $this->clear_password_reset_session();
        if ( is_wp_error( $user ) ) {
            nocache_headers();
            header( 'Referrer-Policy: no-referrer' );
            wp_safe_redirect( add_query_arg( 'hmdia_registration_reset_invalid', '1', $base ) );
            exit;
        }

        $login = $user->user_login;
        $token = wp_generate_password( 64, false, false );
        HMDIA_Registration_Compatibility::set_transient(
            $this->password_reset_session_key( $token ),
            array( 'key' => $key, 'login' => $login, 'created_at' => time() ),
            20 * MINUTE_IN_SECONDS
        );
        $cookie_name = $this->password_reset_cookie_name();
        setcookie(
            $cookie_name,
            $token,
            array(
                'expires'  => time() + ( 20 * MINUTE_IN_SECONDS ),
                'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
                'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            )
        );
        $_COOKIE[ $cookie_name ] = $token;
        nocache_headers();
        header( 'Referrer-Policy: no-referrer' );
        wp_safe_redirect( $base );
        exit;
    }


    private function lost_password_link( $include_reset, $show_password ) {
        if ( ! $show_password || ! HMDIA_Registration_Settings::get( 'login_show_lost_password' ) ) {
            return '';
        }
        $text = trim( (string) HMDIA_Registration_Settings::display_text( 'login_lost_password_text' ) );
        $text = $text ? $text : __( 'Lost your password?', 'hmdia-login-registration' );
        $url  = trim( (string) HMDIA_Registration_Settings::get( 'login_lost_password_url' ) );
        if ( $url ) {
            return '<a class="ui-link" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
        }
        if ( $include_reset ) {
            return '<button type="button" class="ui-link" data-ui-switch="reset-request">' . esc_html( $text ) . '</button>';
        }
        $reset_page = HMDIA_Registration_Settings::auth_page_url( 'password_reset' );
        return '<a class="ui-link" href="' . esc_url( $reset_page ? $reset_page : wp_lostpassword_url() ) . '">' . esc_html( $text ) . '</a>';
    }

    private function account_prompt( $type, $auth_mode = false ) {
        if ( 'registration' === $type ) {
            if ( ! HMDIA_Registration_Settings::get( 'reg_show_login_prompt' ) ) {
                return '';
            }
            $text      = HMDIA_Registration_Settings::display_text( 'reg_login_prompt_text' );
            $link_text = HMDIA_Registration_Settings::display_text( 'reg_login_prompt_link_text' );
            $url       = trim( (string) HMDIA_Registration_Settings::get( 'reg_login_url' ) );
            if ( ! $url ) {
                $configured_login = HMDIA_Registration_Settings::auth_page_url( 'login' );
                $url = $auth_mode ? ( is_string( $auth_mode ) ? '#' . $auth_mode . '-login' : '#access-login' ) : ( $configured_login ? $configured_login : wp_login_url() );
            }
        } else {
            if ( ! HMDIA_Registration_Settings::get( 'login_show_register_prompt' ) ) {
                return '';
            }
            $text      = HMDIA_Registration_Settings::display_text( 'login_register_prompt_text' );
            $link_text = HMDIA_Registration_Settings::display_text( 'login_register_prompt_link_text' );
            $url       = trim( (string) HMDIA_Registration_Settings::get( 'login_register_url' ) );
            if ( ! $url ) {
                $configured_registration = HMDIA_Registration_Settings::auth_page_url( 'registration' );
                $url = $auth_mode ? ( is_string( $auth_mode ) ? '#' . $auth_mode . '-registration' : '#access-register' ) : ( $configured_registration ? $configured_registration : wp_registration_url() );
            }
        }

        return '<div class="ui-account-prompt"><span>' . esc_html( $text ) . '</span> <a class="ui-link" href="' . esc_url( $url ) . '">' . esc_html( $link_text ) . '</a></div>';
    }

    private function input( $name, $label, $type, $autocomplete, $show_label, $minlength = 0, $required = true, $required_marker = false, $placeholder = null, $input_id = '', $description = '' ) {
        $is_password = 'password' === $type;
        $placeholder = null === $placeholder ? $label : (string) $placeholder;
        $description_id = '' !== $description ? wp_unique_id( 'hmdia-field-description-' ) : '';
        ?>
        <label class="ui-field-front <?php echo $show_label ? '' : 'ui-label-hidden'; ?>"<?php if ( $input_id ) : ?> for="<?php echo esc_attr( $input_id ); ?>"<?php endif; ?>>
            <span><?php echo esc_html( $label ); ?><?php if ( $required_marker ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></span>
            <?php if ( $is_password ) : ?>
                <div class="ui-password-field">
                    <input<?php if ( $input_id ) : ?> id="<?php echo esc_attr( $input_id ); ?>"<?php endif; ?> type="password" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="<?php echo esc_attr( $autocomplete ); ?>" <?php echo $minlength ? 'minlength="' . esc_attr( $minlength ) . '"' : ''; ?> <?php echo $required ? 'required' : ''; ?><?php if ( $description_id ) : ?> aria-describedby="<?php echo esc_attr( $description_id ); ?>"<?php endif; ?>>
                    <button type="button" class="ui-password-toggle" data-ui-password-toggle aria-label="<?php esc_attr_e( 'Show password', 'hmdia-login-registration' ); ?>" aria-pressed="false">
                        <svg class="ui-eye-open" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path><circle cx="12" cy="12" r="2.6"></circle></svg>
                        <svg class="ui-eye-off" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18"></path><path d="M10.6 6.1A9.8 9.8 0 0 1 12 6c6 0 9.5 6 9.5 6a15.7 15.7 0 0 1-3 3.7"></path><path d="M6.1 6.1C3.8 7.7 2.5 12 2.5 12s3.5 6 9.5 6a9.8 9.8 0 0 0 3.1-.5"></path></svg>
                    </button>
                </div>
            <?php else : ?>
                <input<?php if ( $input_id ) : ?> id="<?php echo esc_attr( $input_id ); ?>"<?php endif; ?> type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="<?php echo esc_attr( $autocomplete ); ?>" <?php echo $minlength ? 'minlength="' . esc_attr( $minlength ) . '"' : ''; ?> <?php echo $required ? 'required' : ''; ?><?php if ( $description_id ) : ?> aria-describedby="<?php echo esc_attr( $description_id ); ?>"<?php endif; ?>>
            <?php endif; ?>
            <?php HMDIA_Registration_Settings::render_field_description( $description, $description_id ); ?>
        </label>
        <?php
    }

    private function verification_view() {
        ob_start(); ?>
        <div class="ui-view" data-view="verify">
            <div class="ui-head"><div class="ui-icon">✉</div><h2 data-ui-verification-title><?php esc_html_e( 'Enter Email OTP', 'hmdia-login-registration' ); ?></h2><p><span data-ui-verification-copy><?php esc_html_e( 'Enter the Email OTP sent to', 'hmdia-login-registration' ); ?></span> <strong data-ui-email></strong>.</p></div>
            <form class="ui-form" method="post" data-hmdia-form-guard data-ui-form="verify" novalidate>
                <?php HMDIA_Registration_Security::render_form_script_notice( 'reset' ); ?>
                <input type="hidden" name="flow_token" value="">
                <label class="ui-field-front"><span data-ui-verification-label><?php esc_html_e( 'Email OTP', 'hmdia-login-registration' ); ?></span><input class="ui-code-input" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" maxlength="8" name="code" required></label>
                <div class="ui-status" role="status" aria-live="polite"></div>
                <button class="ui-submit" type="submit" disabled data-hmdia-await-handler><span><?php esc_html_e( 'Verify and continue', 'hmdia-login-registration' ); ?></span><i class="ui-spinner"></i></button>
                <div class="ui-center"><button type="button" class="ui-link" data-ui-resend data-ui-email-label="<?php esc_attr_e( 'Resend Email OTP', 'hmdia-login-registration' ); ?>" data-ui-sms-label="<?php esc_attr_e( 'Resend SMS OTP', 'hmdia-login-registration' ); ?>"><?php esc_html_e( 'Resend Email OTP', 'hmdia-login-registration' ); ?></button></div>
                <div class="ui-center" data-ui-verification-restart-wrap hidden><button type="button" class="ui-link" data-ui-verification-restart><?php esc_html_e( 'Start again', 'hmdia-login-registration' ); ?></button></div>
                <div class="ui-center"><button type="button" class="ui-link" data-ui-verification-back data-ui-login-label="<?php esc_attr_e( '← Back to login', 'hmdia-login-registration' ); ?>" data-ui-registration-label="<?php esc_attr_e( '← Back to registration', 'hmdia-login-registration' ); ?>"><?php esc_html_e( '← Back to login', 'hmdia-login-registration' ); ?></button></div>
            </form>
        </div>
        <?php return ob_get_clean();
    }

    private function link_verification_view( $context = 'login' ) {
        $is_registration = 'registration' === sanitize_key( (string) $context );
        $back_view       = $is_registration ? 'register' : 'login';
        $back_label      = $is_registration ? __( '← Back to registration', 'hmdia-login-registration' ) : __( '← Back to sign in', 'hmdia-login-registration' );
        ob_start(); ?>
        <div class="ui-view" data-view="verify-link">
            <div class="ui-head"><div class="ui-icon" aria-hidden="true">↗</div><h2 data-ui-link-title><?php esc_html_e( 'Check your email', 'hmdia-login-registration' ); ?></h2><p><span data-ui-link-prefix><?php esc_html_e( 'We sent a secure Magic Link to', 'hmdia-login-registration' ); ?></span> <strong data-ui-link-email></strong>. <span data-ui-link-copy><?php esc_html_e( 'Open that email and click the Magic Link to continue.', 'hmdia-login-registration' ); ?></span></p></div>
            <?php if ( $is_registration ) : ?>
                <div class="ui-notice ui-notice-success ui-magic-link-waiting"><?php esc_html_e( 'Already verified your email in another tab or browser? Continue there. You can close this tab without requesting another link.', 'hmdia-login-registration' ); ?></div>
            <?php endif; ?>
            <div class="ui-center" data-ui-link-actions hidden>
                <div class="ui-status" role="status" aria-live="polite"></div>
                <button type="button" class="ui-link" data-ui-resend-link disabled><?php esc_html_e( 'Resend verification link', 'hmdia-login-registration' ); ?></button>
            </div>
            <div class="ui-center"><button type="button" class="ui-link" data-ui-switch="<?php echo esc_attr( $back_view ); ?>"><?php echo esc_html( $back_label ); ?></button></div>
        </div>
        <?php return ob_get_clean();
    }

    private function reset_views( $standalone = false ) {
		$password_rules      = HMDIA_Registration_Password_Policy::rules();
		$password_min_length = absint( $password_rules['min_length'] );

        $session        = $this->password_reset_session();
        $active_request = $standalone && ! $session;
        $active_new     = (bool) $session;
        $reset_login_url = (string) HMDIA_Registration_Settings::auth_page_url( 'login' );
        $reset_login_url = wp_validate_redirect( $reset_login_url ? $reset_login_url : wp_login_url(), wp_login_url() );
        $reset_status_id = wp_unique_id( 'hmdia-reset-result-' );
        ob_start(); ?>
        <?php if ( HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_reset_invalid', 'sav_reset_invalid' ) ) ) : ?><div class="ui-notice ui-notice-error"><?php esc_html_e( 'This password reset link is invalid or has expired. Request a new link.', 'hmdia-login-registration' ); ?></div><?php endif; ?>
        <div class="ui-view <?php echo $active_request ? 'active' : ''; ?>" data-view="reset-request">
            <div class="ui-head"><h2><?php esc_html_e( 'Reset password', 'hmdia-login-registration' ); ?></h2><p><?php esc_html_e( 'Enter your username or email and we will send a secure reset link.', 'hmdia-login-registration' ); ?></p></div>
            <form class="ui-form" method="post" data-hmdia-form-guard data-ui-form="reset-request" novalidate>
                <?php HMDIA_Registration_Security::render_form_script_notice( 'reset' ); ?>
                <?php $this->input( 'login', __( 'Username or email', 'hmdia-login-registration' ), 'text', 'username', 1 ); ?>
                <?php echo wp_kses( $this->captcha_widget( 'reset' ), HMDIA_Registration_Security::allowed_ui_html() ); ?>
                <div class="ui-status" role="status" aria-live="polite"></div>
                <button class="ui-submit" type="submit" disabled data-hmdia-await-handler><span><?php esc_html_e( 'Send reset link', 'hmdia-login-registration' ); ?></span><i class="ui-spinner"></i></button>
                <?php if ( ! $standalone ) : ?><div class="ui-center"><button type="button" class="ui-link" data-ui-switch="login"><?php esc_html_e( 'Back to sign in', 'hmdia-login-registration' ); ?></button></div><?php endif; ?>
            </form>
        </div>
        <div class="ui-view <?php echo $active_new ? 'active' : ''; ?>" data-view="reset-new">
            <div class="ui-head"><h2 data-ui-reset-title data-success-title="<?php esc_attr_e( 'Password updated', 'hmdia-login-registration' ); ?>"><?php esc_html_e( 'Choose a new password', 'hmdia-login-registration' ); ?></h2><p data-ui-reset-instructions><?php printf( /* translators: %d: minimum password length. */ esc_html__( 'Use at least %d characters and avoid reusing an old password.', 'hmdia-login-registration' ), absint( $password_min_length ) ); ?></p></div>
            <form class="ui-form" method="post" data-hmdia-form-guard data-ui-form="reset-new" novalidate>
                <?php HMDIA_Registration_Security::render_form_script_notice( 'reset' ); ?>
                <?php $this->input( 'password', __( 'New password', 'hmdia-login-registration' ), 'password', 'new-password', 1, $password_min_length ); ?>
                <?php $this->input( 'password_confirm', __( 'Confirm new password', 'hmdia-login-registration' ), 'password', 'new-password', 1, $password_min_length ); ?>
                <div id="<?php echo esc_attr( $reset_status_id ); ?>" class="ui-status" role="status" aria-live="polite"></div>
                <button class="ui-submit" type="submit" data-ui-reset-submit disabled data-hmdia-await-handler><span><?php esc_html_e( 'Update password', 'hmdia-login-registration' ); ?></span><i class="ui-spinner"></i></button>
                <a class="ui-submit ui-reset-login" href="<?php echo esc_url( $reset_login_url ); ?>" data-ui-reset-login aria-describedby="<?php echo esc_attr( $reset_status_id ); ?>" <?php echo $standalone ? '' : 'data-ui-switch="login"'; ?> hidden><?php esc_html_e( 'Sign in', 'hmdia-login-registration' ); ?></a>
            </form>
        </div>
        <?php return ob_get_clean();
    }

    private function logged_in_message() {
        $user = wp_get_current_user();
        return '<div class="ui-notice ui-notice-info">' . sprintf( /* translators: 1: user display name. */ esc_html__( 'You are already signed in as %s.', 'hmdia-login-registration' ), esc_html( $user->display_name ?: $user->user_login ) ) . '</div>';
    }

    /**
     * Field validation for the public registration, sign-in, OTP and reset
     * handlers. Each entry point verifies its native nonce before calling this. Passwords
     * are unslashed once by their handler and never passed through text/HTML
     * sanitizers, which would change the credential being verified.
     */
    private function validate_request_fields() {

        HMDIA_Registration_Security::require_post_shape( array( 'nonce', 'website', 'sav_hp_company_website', 'g-recaptcha-response', 'cf-turnstile-response', 'sav_context', 'sav_woo_native', 'hmdia_reg_id', 'hmdia_reg_key', 'sav_auth_method', 'email', 'username', 'first_name', 'last_name', 'phone', 'phone_country', 'password', 'password_confirm', 'accept_terms', 'auth_method', 'login', 'remember', 'current_url', 'flow_token', 'code', 'sav_popup_login', 'sav_popup_form', 'sav_popup_form_nonce' ) );
        $current_url    = HMDIA_Registration_Security::post_scalar( 'current_url' );
        $sav_context    = HMDIA_Registration_Security::post_scalar( 'sav_context', 128 );
        $sav_auth       = HMDIA_Registration_Security::post_scalar( 'sav_auth_method', 128 );
        $sav_popup_form = HMDIA_Registration_Security::post_scalar( 'sav_popup_form', 128 );
        $website        = HMDIA_Registration_Security::post_scalar( 'website', 4096 );
        $this->request_fields = array(
            'current_url' => null === $current_url ? '' : esc_url_raw( $current_url ),
            'sav_context' => null === $sav_context ? '' : sanitize_key( $sav_context ),
            'sav_auth_method' => null === $sav_auth ? '' : sanitize_key( $sav_auth ),
            'sav_woo_native' => HMDIA_Registration_Security::post_flag( 'sav_woo_native' ),
            'sav_popup_login' => HMDIA_Registration_Security::post_flag( 'sav_popup_login' ),
            'sav_popup_form' => null === $sav_popup_form ? '' : sanitize_key( $sav_popup_form ),
            'sav_popup_form_nonce' => HMDIA_Registration_Security::nonce_value( 'sav_popup_form_nonce' ),
        );
        if ( null !== $website && '' !== $website ) {
            wp_send_json_error( array( 'message' => __( 'Request rejected.', 'hmdia-login-registration' ) ), 400 );
        }
    }

    /**
     * Track combined login and registration submissions per remote IP and send
     * one alert when the configured threshold is reached during the monitoring
     * window. The alert flag resets with the next window so a sustained attack
     * can still generate a later notification without emailing on every request.
     */
    private function track_security_attempt( $type ) {
        // Core emits a neutral security-attempt event. Premium alerting lives
        // in the optional Pro provider instead of being hidden implementation
        // code inside the Free package.
        do_action( 'hmdia_security_attempt', sanitize_key( (string) $type ), HMDIA_Registration_Mailer::client_ip() );
    }

    private function rate_limit( $scope, $identity = '' ) {
        $rules = array(
            'register'     => array( 'ip' => 8,  'identity' => 4,  'window' => 15 * MINUTE_IN_SECONDS, 'block' => 15 * MINUTE_IN_SECONDS ),
            'login'        => array( 'ip' => 30, 'identity' => 10, 'window' => 15 * MINUTE_IN_SECONDS, 'block' => 5 * MINUTE_IN_SECONDS ),
            'verify'       => array( 'ip' => 30, 'identity' => 10, 'window' => 15 * MINUTE_IN_SECONDS, 'block' => 15 * MINUTE_IN_SECONDS ),
            'resend'       => array( 'ip' => 12, 'identity' => 5,  'window' => 15 * MINUTE_IN_SECONDS, 'block' => 15 * MINUTE_IN_SECONDS ),
            'reset'        => array( 'ip' => 10, 'identity' => 4,  'window' => 15 * MINUTE_IN_SECONDS, 'block' => 15 * MINUTE_IN_SECONDS ),
            'reset-submit' => array( 'ip' => 12, 'identity' => 6,  'window' => 15 * MINUTE_IN_SECONDS, 'block' => 15 * MINUTE_IN_SECONDS ),
        );
        $rule = isset( $rules[ $scope ] ) ? $rules[ $scope ] : array( 'ip' => 20, 'identity' => 10, 'window' => 15 * MINUTE_IN_SECONDS, 'block' => 10 * MINUTE_IN_SECONDS );

        $ip = HMDIA_Registration_Mailer::client_ip();
        $valid_ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
        if ( ! $valid_ip ) {
            return;
        }
        $limits = array( $this->rate_limit_key( $scope, 'ip', $valid_ip ) => $rule['ip'] );
        $identity = strtolower( trim( (string) $identity ) );
        if ( '' !== $identity ) {
            // Never hard-block an account globally by identity alone: doing so
            // lets an attacker deliberately lock out a known victim. Instead,
            // bind the stricter identity threshold to the requesting IP.
            $limits[ $this->rate_limit_key( $scope, 'identity_ip', $identity . '|' . $valid_ip ) ] = $rule['identity'];
        }
        if ( 'login' === $scope ) {
            // Both counters include the requesting IP. Serialize them under the
            // existing IP lock so a blocked account cannot consume an IP retry.
            $this->rate_limit_buckets( $limits, $rule, true );
            return;
        }
        foreach ( $limits as $key => $limit ) {
            $this->rate_limit_buckets( array( $key => $limit ), $rule, false );
        }
    }

    private function rate_limit_key( $scope, $bucket, $value ) {
        return 'hmdia_registration_rl2_' . substr( hash( 'sha256', sanitize_key( $scope ) . '|' . sanitize_key( $bucket ) . '|' . $value ), 0, 40 );
    }

    private function rate_limit_buckets( $limits, $rule, $login ) {
        $result = HMDIA_Registration_Security::with_lock(
            'rate_limit|' . array_key_first( $limits ),
            function() use ( $limits, $rule, $login ) {
                $now     = time();
                $retry   = 0;
                $pending = array();
                foreach ( $limits as $key => $limit ) {
                    $data = HMDIA_Registration_Compatibility::get_transient( $key );
                    if ( ! is_array( $data ) ) {
                        $data = array( 'count' => 0, 'start' => $now, 'strikes' => 0, 'blocked_until' => 0, 'last' => $now );
                    }
                    $until = absint( $data['blocked_until'] ?? 0 );
                    if ( $until > $now ) {
                        $retry = max( $retry, $until - $now );
                        continue;
                    }
                    if ( $now - absint( $data['start'] ?? $now ) >= $rule['window'] ) {
                        $data['count'] = 0;
                        $data['start'] = $now;
                        if ( isset( $data['last'] ) && $now - absint( $data['last'] ) >= DAY_IN_SECONDS ) {
                            $data['strikes'] = 0;
                        }
                    }
                    $data['count'] = absint( $data['count'] ?? 0 ) + 1;
                    $data['last']  = $now;
                    // An expired login block grants one attempt, not a fresh
                    // allowance. Further excess attempts still escalate.
                    if ( $data['count'] > $limit && ! ( $login && $until ) ) {
                        $data['strikes'] = min( 6, absint( $data['strikes'] ?? 0 ) + 1 );
                        $block = min( HOUR_IN_SECONDS, $rule['block'] * ( 2 ** ( $data['strikes'] - 1 ) ) );
                        $data['blocked_until'] = $now + $block;
                        $retry = max( $retry, $block );
                        HMDIA_Registration_Compatibility::set_transient( $key, $data, DAY_IN_SECONDS );
                    } else {
                        $data['blocked_until'] = 0;
                        $pending[ $key ] = $data;
                    }
                }
                if ( ! $retry ) {
                    foreach ( $pending as $key => $data ) {
                        HMDIA_Registration_Compatibility::set_transient( $key, $data, DAY_IN_SECONDS );
                    }
                }
                return $retry;
            }
        );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => __( 'Security rate limiting is temporarily busy. Please try again.', 'hmdia-login-registration' ) ), 429 );
        }
        if ( $result > 0 ) {
            $retry = absint( $result );
            if ( ! headers_sent() ) {
                header( 'Retry-After: ' . $retry );
            }
            $message = __( 'Too many requests. Please wait a few minutes and try again.', 'hmdia-login-registration' );
            if ( $login ) {
                /* translators: %d: Seconds before the next sign-in attempt is allowed. */
                $message = sprintf( _n( 'Too many sign-in attempts. Try again in %d second.', 'Too many sign-in attempts. Try again in %d seconds.', $retry, 'hmdia-login-registration' ), $retry );
            }
            wp_send_json_error( array( 'message' => $message, 'retry_after' => $retry ), 429 );
        }
    }

    public function ajax_register_start() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        $this->validate_request_fields();
        if ( is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'You are already signed in.', 'hmdia-login-registration' ) ) );
        }

        $auth_context    = $this->auth_context_from_request();
        $woo_customer    = apply_filters( 'hmdia_registration_woo_customer_signup_request', false, $auth_context );
        if ( is_wp_error( $woo_customer ) ) {
            wp_send_json_error( array( 'message' => $woo_customer->get_error_message() ) );
        }
        $woo_customer = HMDIA_Registration_WooCommerce::CONTEXT_MYACCOUNT === $auth_context && true === $woo_customer;
        if ( ! $woo_customer && isset( $_POST['hmdia_wc_customer_signup'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Customer registration is unavailable. Refresh My Account and try again.', 'hmdia-login-registration' ) ) );
        }
        $native_woo_method = $this->requested_native_woo_method( 'registration', $auth_context );
        $native_woo        = '' !== $native_woo_method;
        $form_id = 0;
        if ( ! $native_woo && ! $woo_customer ) {
            $form_id = HMDIA_Registration_Forms::verify_request();
            if ( is_wp_error( $form_id ) ) {
                wp_send_json_error( array( 'message' => $form_id->get_error_message() ) );
            }
            HMDIA_Registration_Forms::activate( $form_id );
        }
        $show_username   = $native_woo ? ( 'no' === get_option( 'woocommerce_registration_generate_username' ) ) : (bool) HMDIA_Registration_Settings::get( 'reg_show_username' );
        $show_first_name = $native_woo ? false : (bool) HMDIA_Registration_Settings::get( 'reg_show_first_name' );
        $show_last_name  = $native_woo ? false : (bool) HMDIA_Registration_Settings::get( 'reg_show_last_name' );
        $show_phone      = $native_woo ? false : (bool) HMDIA_Registration_Settings::get( 'reg_show_phone' );
        $registration_method = sanitize_key( (string) HMDIA_Registration_Settings::get( 'registration_method' ) );
        $show_email      = $native_woo || 'sms_code' !== $registration_method || (bool) HMDIA_Registration_Settings::get( 'reg_show_email' );
        // Respect WooCommerce's own registration-password mode. When WooCommerce
        // asks the customer to choose a password, preserve it (as a hash) through
        // OTP/Magic verification instead of silently replacing it.
        $woo_generates_password = $native_woo && 'yes' === get_option( 'woocommerce_registration_generate_password' );
        $show_password   = $native_woo ? ! $woo_generates_password : $this->form_show_password( 'registration' );
        $show_confirm    = $native_woo ? false : ( $show_password && (bool) HMDIA_Registration_Settings::get( 'reg_show_password_confirm' ) );
        $requested_redirect = $this->requested_redirect_from_current_url( $auth_context );

        $email_raw  = $show_email ? ( HMDIA_Registration_Security::post_scalar( 'email' ) ?? '' ) : '';
        $email      = sanitize_email( $email_raw );
        $username   = $show_username && isset( $_POST['username'] ) ? sanitize_user( wp_unslash( $_POST['username'] ), true ) : '';
        $first_name = $show_first_name && isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
        $last_name  = $show_last_name && isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
        $phone      = $show_phone && isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
        if ( '' !== $phone ) {
            $phone_digits = preg_replace( '/\D+/', '', $phone );
            $phone = $phone_digits ? '+' . $phone_digits : '';
        }
        $phone_country = $show_phone && class_exists( 'HMDIA_Registration_Registration_Fields' )
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The handler verifies its native frontend nonce before reading this field. normalize_country() uppercases and accepts only codes in the countries allowlist.
            ? HMDIA_Registration_Registration_Fields::normalize_country( isset( $_POST['phone_country'] ) ? wp_unslash( $_POST['phone_country'] ) : HMDIA_Registration_Settings::get( 'reg_phone_default_country' ) )
            : '';
        $custom_field_definitions = ( ! $native_woo && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) ? HMDIA_Registration_Registration_Fields::definitions() : array();
        $custom_fields = array();
        $password   = $show_password ? HMDIA_Registration_Security::post_password( 'password' ) : '';
        $confirm    = $show_confirm ? HMDIA_Registration_Security::post_password( 'password_confirm' ) : '';

        $this->track_security_attempt( 'registration' );
        $this->rate_limit( 'register', $email ?: ( $username ?: $phone ) );
        $captcha_scope = $native_woo ? $this->native_woo_captcha_scope( $auth_context, 'registration' ) : $this->custom_auth_captcha_scope( $this->popup_surface_from_request( 'registration' ) ? 'popup_registration' : 'registration', $auth_context );
        $captcha = $this->verify_captcha( $captcha_scope );
        if ( is_wp_error( $captcha ) ) {
            wp_send_json_error( array( 'message' => $captcha->get_error_message() ) );
        }

        if ( ! $native_woo && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
            $active_builtin_fields = HMDIA_Registration_Registration_Fields::active_registration_builtin_fields();
            $show_username = $show_username && in_array( 'username', $active_builtin_fields, true );
            $show_first_name = $show_first_name && in_array( 'first_name', $active_builtin_fields, true );
            $show_last_name = $show_last_name && in_array( 'last_name', $active_builtin_fields, true );
            $show_phone = $show_phone && in_array( 'phone', $active_builtin_fields, true );
            if ( ! $show_username ) { $username = ''; }
            if ( ! $show_first_name ) { $first_name = ''; }
            if ( ! $show_last_name ) { $last_name = ''; }
            if ( ! $show_phone ) { $phone = ''; $phone_country = ''; }
        }

        if ( $custom_field_definitions && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
            $custom_field_definitions = HMDIA_Registration_Registration_Fields::active_submission_definitions( $custom_field_definitions, 'registration' );
            $custom_fields = HMDIA_Registration_Registration_Fields::validate_posted_values( $custom_field_definitions );
            if ( is_wp_error( $custom_fields ) ) {
                $data = $custom_fields->get_error_data();
                wp_send_json_error( array( 'message' => $custom_fields->get_error_message(), 'field' => $data['field'] ?? '' ) );
            }
        }

        if ( $show_email ) {
            $email = HMDIA_Registration_Field_Validation::email( $email_raw );
            if ( is_wp_error( $email ) || '' === $email ) {
                $message = is_wp_error( $email ) ? $email->get_error_message() : __( 'Email address is required.', 'hmdia-login-registration' );
                wp_send_json_error( array( 'message' => $message, 'field' => 'email' ) );
            }
        }
        if ( ! $native_woo && ! $woo_customer ) {
            $restriction = HMDIA_Registration_Restrictions::validate( $email );
            if ( is_wp_error( $restriction ) ) {
                wp_send_json_error( array( 'message' => $restriction->get_error_message(), 'field' => $show_email ? 'email' : '' ) );
            }
        }
        if ( $show_email && class_exists( 'HMDIA_Registration_Registration_Access' ) ) {
            $registration_access = HMDIA_Registration_Registration_Access::validate_registration( $email );
            if ( is_wp_error( $registration_access ) ) {
                wp_send_json_error( array( 'message' => $registration_access->get_error_message() ) );
            }
        }
        if ( $show_username && ( strlen( $username ) < 3 || ! validate_username( $username ) ) ) {
            wp_send_json_error( array( 'message' => __( 'Please enter a valid username with at least 3 characters.', 'hmdia-login-registration' ) ) );
        }
        if ( $show_first_name && HMDIA_Registration_Settings::get( 'reg_required_icon_first_name' ) && '' === trim( $first_name ) ) {
            wp_send_json_error( array( 'message' => __( 'First name is required.', 'hmdia-login-registration' ) ) );
        }
        if ( $show_last_name && HMDIA_Registration_Settings::get( 'reg_required_icon_last_name' ) && '' === trim( $last_name ) ) {
            wp_send_json_error( array( 'message' => __( 'Last name is required.', 'hmdia-login-registration' ) ) );
        }
        if ( $show_phone ) {
            $phone = HMDIA_Registration_Registration_Fields::validate_phone_field( 'phone', $phone_country );
            if ( is_wp_error( $phone ) || ( HMDIA_Registration_Settings::get( 'reg_required_icon_phone' ) && '' === $phone ) ) {
                $message = is_wp_error( $phone ) ? $phone->get_error_message() : __( 'Phone number is required.', 'hmdia-login-registration' );
                wp_send_json_error( array( 'message' => $message, 'field' => 'phone_local' ) );
            }
        }
        if ( 'sms_code' === $registration_method ) {
            $phone = class_exists( 'HMDIA_Registration_SMS' ) ? HMDIA_Registration_SMS::normalize_phone( $phone ) : '';
            if ( ! $phone ) {
                wp_send_json_error( array( 'message' => __( 'Enter a valid phone number including its country code.', 'hmdia-login-registration' ) ) );
            }
        }
        if ( 'sms_code' === $registration_method && HMDIA_Registration_SMS::verified_user_id_by_phone( $phone ) ) {
            wp_send_json_error( array( 'message' => __( 'An account already exists with this phone number. Please sign in instead.', 'hmdia-login-registration' ) ) );
        }
        if ( $show_password ) {
            $password_policy = class_exists( 'HMDIA_Registration_Password_Policy' ) ? HMDIA_Registration_Password_Policy::validate( $password ) : ( strlen( $password ) >= 8 ? true : new WP_Error( 'sav_password_length', __( 'Use a password with at least 8 characters.', 'hmdia-login-registration' ) ) );
            if ( is_wp_error( $password_policy ) ) {
                wp_send_json_error( array( 'message' => $password_policy->get_error_message() ) );
            }
        }
        if ( $show_confirm && ! hash_equals( $password, $confirm ) ) {
            wp_send_json_error( array( 'message' => __( 'Passwords do not match.', 'hmdia-login-registration' ) ) );
        }
        if ( ! $native_woo && HMDIA_Registration_Settings::get( 'reg_terms_enabled' ) && empty( $_POST['accept_terms'] ) ) {
            wp_send_json_error( array( 'message' => __( 'Please accept the terms and conditions to continue.', 'hmdia-login-registration' ) ) );
        }
        if ( $show_email && email_exists( $email ) ) {
            wp_send_json_error( array( 'message' => __( 'An account already exists with that email address.', 'hmdia-login-registration' ), 'field' => 'email' ) );
        }
        if ( $show_username && username_exists( $username ) ) {
            wp_send_json_error( array( 'message' => __( 'That username is already in use.', 'hmdia-login-registration' ) ) );
        }

        $registration_username = $show_username ? $username : ( $email ? $this->username_from_email( $email ) : $this->username_from_phone( $phone ) );
        if ( $woo_customer ) {
            $customer_errors = apply_filters( 'woocommerce_process_registration_errors', new WP_Error(), $registration_username, $password, $email );
            if ( ! $customer_errors instanceof WP_Error || $customer_errors->has_errors() ) {
                wp_send_json_error( array( 'message' => $customer_errors instanceof WP_Error ? $customer_errors->get_error_message() : __( 'Customer registration could not be validated.', 'hmdia-login-registration' ) ) );
            }
        }
        if ( ! $native_woo ) {
            // Run native registration restrictions once while the validated form
            // request is available, before uploads or verification mail are sent.
            $registration_errors = HMDIA_Registration_Registration_Access::validate_custom_registration( $registration_username, $email );
            if ( ! ( $registration_errors instanceof WP_Error ) || $registration_errors->has_errors() ) {
                wp_send_json_error( array( 'message' => $registration_errors instanceof WP_Error ? $registration_errors->get_error_message() : __( 'Registration could not be validated. Please try again.', 'hmdia-login-registration' ) ) );
            }
        }

        // Move uploaded custom files only after every other registration check has
        // succeeded, so validation errors do not create orphan Media Library files.
        if ( $custom_field_definitions && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
            $custom_fields = HMDIA_Registration_Registration_Fields::process_uploaded_files( $custom_fields, $custom_field_definitions );
            if ( is_wp_error( $custom_fields ) ) {
                wp_send_json_error( array( 'message' => $custom_fields->get_error_message() ) );
            }
        }

        // Preserve exactly what the visitor submitted at registration time. Secret
        // authentication values (passwords, codes, passkeys) are intentionally never
        // included in this snapshot or in admin registration emails.
        $registration_core_snapshot = array();
        if ( $show_username ) {
            $registration_core_snapshot['username'] = array( 'label' => __( 'Username', 'hmdia-login-registration' ), 'type' => 'text', 'value' => $username );
        }
        if ( $show_email ) {
            $registration_core_snapshot['email'] = array( 'label' => __( 'Email address', 'hmdia-login-registration' ), 'type' => 'email', 'value' => $email );
        }
        if ( $show_first_name ) {
            $registration_core_snapshot['first_name'] = array( 'label' => __( 'First name', 'hmdia-login-registration' ), 'type' => 'text', 'value' => $first_name );
        }
        if ( $show_last_name ) {
            $registration_core_snapshot['last_name'] = array( 'label' => __( 'Last name', 'hmdia-login-registration' ), 'type' => 'text', 'value' => $last_name );
        }
        if ( $show_phone ) {
            $registration_core_snapshot['phone'] = array( 'label' => __( 'Phone number', 'hmdia-login-registration' ), 'type' => 'phone', 'value' => $phone );
        }

        $pending = array(
            'email'             => $email,
            'email_locale'      => HMDIA_Registration_Email_Language::registration_locale(),
            'email_optional'    => $show_email ? 0 : 1,
            'username'          => $registration_username,
            'auto_username'     => ! $show_username,
            'password_hash'     => $show_password ? wp_hash_password( $password ) : '',
            'passwordless_account' => ( ! $show_password && ! $native_woo ) ? 1 : 0,
            'woo_native'         => $native_woo ? 1 : 0,
            'auth_context'       => $auth_context,
            'first_name'        => $first_name,
            'last_name'         => $last_name,
            'phone'             => $phone,
            'phone_country'     => $phone_country,
            'custom_fields'     => $custom_fields,
            'custom_field_definitions' => $custom_field_definitions,
            'registration_core_snapshot' => $registration_core_snapshot,
            'terms_accepted_at' => ( ! $native_woo && HMDIA_Registration_Settings::get( 'reg_terms_enabled' ) ) ? current_time( 'mysql', true ) : '',
            'terms_url'         => ( ! $native_woo && HMDIA_Registration_Settings::get( 'reg_terms_enabled' ) ) ? esc_url_raw( (string) HMDIA_Registration_Settings::get( 'reg_terms_url' ) ) : '',
        );
        if ( ! $native_woo && ! $woo_customer ) {
            $pending['registration_form_id'] = $form_id;
            $pending['registration_form_revision'] = HMDIA_Registration_Forms::record( $form_id )['revision'] ?? 0;
            $pending['registration_form_role'] = HMDIA_Registration_Forms::role( $form_id );
        }
        if ( $woo_customer ) {
            $pending['woo_customer'] = true;
        }
        $gtranslate_locale = HMDIA_Registration_Email_Language::gtranslate_form_locale();
        if ( $gtranslate_locale ) {
            $pending['gtranslate_fr_email'] = $gtranslate_locale;
        }

        $registration_link = $native_woo ? ( 'magic' === $native_woo_method ) : $this->verification_enabled( 'registration', 'magic' );
        $registration_otp  = $native_woo ? ( 'otp' === $native_woo_method ) : $this->verification_enabled( 'registration', 'otp' );
        $registration_method = sanitize_key( (string) HMDIA_Registration_Settings::get( 'registration_method' ) );
        $registration_sms  = ! $native_woo && 'sms_code' === $registration_method;
        $requires_verification = $registration_otp || $registration_link || $registration_sms || ! $show_password;
        $notification_method = $show_password ? 'password' : ( $registration_sms ? 'sms_code' : ( $registration_link ? 'magic_link' : 'email_code' ) );
        if ( $show_password && $requires_verification ) {
            $notification_method .= $registration_link ? '_magic_link' : ( $registration_sms ? '_sms_code' : '_email_code' );
        }
        $pending['notification_method'] = $notification_method;
        if ( $requires_verification ) {
            if ( $registration_link ) {
                $result = $this->send_pending_registration_verification_link( $pending );
                if ( is_wp_error( $result ) ) {
                    wp_send_json_error( array( 'message' => $result->get_error_message() ) );
                }
                wp_send_json_success( $result );
            }

            $purpose = $registration_sms ? 'registration_pending_sms' : 'registration_pending';
            $token = HMDIA_Registration_OTP::create_flow( 0, $purpose, true, array_filter( array( 'pending_registration' => $pending, 'return_url' => $requested_redirect, 'sav_context' => $auth_context ) ) );
            $sent  = HMDIA_Registration_OTP::send_code( $token, true );
            if ( is_wp_error( $sent ) ) {
                HMDIA_Registration_OTP::delete_flow( $token );
                wp_send_json_error( array( 'message' => $sent->get_error_message(), 'code' => $sent->get_error_code() ) );
            }
            wp_send_json_success(
                array(
                    'verification' => true,
                    'token'        => $token,
                    'email'        => $registration_sms && class_exists( 'HMDIA_Registration_SMS' ) ? HMDIA_Registration_SMS::mask_phone( $phone ) : HMDIA_Registration_OTP::mask_email( $email ),
                    'channel'      => $registration_sms ? 'sms' : 'email',
                    'message'      => $registration_sms ? __( 'We sent an SMS OTP to your phone. Your account will be created after verification.', 'hmdia-login-registration' ) : __( 'We sent an Email OTP. Your account will be created after verification.', 'hmdia-login-registration' ),
                    'restart_view' => 'register',
                )
            );
        }

        $user = $this->create_user_from_pending_registration( $pending );
        if ( is_wp_error( $user ) ) {
            wp_send_json_error( array( 'message' => $user->get_error_message() ) );
        }
        // This request still has the visitor's password. WordPress can check
        // it for immediate auto-login, including the site's login vetoes.
        $registration_ready = $this->complete_registration( $user, $password, $captcha_scope );
        if ( is_wp_error( $registration_ready ) ) {
            $this->send_registration_login_blocked_error();
        }
        $message = $registration_ready ? __( 'Account created successfully.', 'hmdia-login-registration' ) : __( 'Registration received. Your account is waiting for administrator approval.', 'hmdia-login-registration' );
        wp_send_json_success( $this->registration_completion_response( $message, $registration_ready, $requested_redirect, $auth_context ) );
    }

    private function create_user_from_pending_registration( $pending, $email_verified = false, $phone_verified = false ) {
        if ( ! is_array( $pending ) ) {
            return new WP_Error( 'invalid_registration', __( 'This registration session is no longer valid. Please start again.', 'hmdia-login-registration' ) );
        }

        return HMDIA_Registration_Security::with_lock(
            'registration_create|' . get_current_blog_id() . '|' . home_url( '/' ),
            function () use ( $pending, $email_verified, $phone_verified ) {
                $phone = $phone_verified ? HMDIA_Registration_SMS::normalize_phone( $pending['phone'] ?? '' ) : '';
                if ( $phone_verified && ! $phone ) {
                    return new WP_Error( 'registration_phone_invalid', __( 'This registration phone number is no longer valid. Please start registration again.', 'hmdia-login-registration' ) );
                }
                if ( $phone ) {
                    return HMDIA_Registration_Security::with_lock(
                        'registration_phone|' . $phone,
                        function() use ( $pending, $email_verified ) {
                            return $this->create_user_from_pending_registration_unlocked( $pending, $email_verified, true );
                        }
                    );
                }

                return $this->create_user_from_pending_registration_unlocked( $pending, $email_verified );
            },
            5
        );
    }

    private function create_user_from_pending_registration_unlocked( $pending, $email_verified, $phone_verified = false ) {
        $email      = isset( $pending['email'] ) ? sanitize_email( $pending['email'] ) : '';
        $form_id = HMDIA_Registration_Forms::parse_id( $pending['registration_form_id'] ?? 0 );
        $registration_role = '';
        if ( empty( $pending['woo_native'] ) && empty( $pending['woo_customer'] ) ) {
            $reason = HMDIA_Registration_Forms::pause_reason( $form_id );
            if ( '' !== $reason ) { return new WP_Error( 'hmdia_registration_unavailable', $reason ); }
            $restriction = HMDIA_Registration_Restrictions::validate( $email );
            if ( is_wp_error( $restriction ) ) { return $restriction; }
            $record = HMDIA_Registration_Forms::record( $form_id );
            $registration_role = HMDIA_Registration_Forms::role( $form_id );
            if ( ( $form_id && ( $record['revision'] ?? 0 ) !== ( $pending['registration_form_revision'] ?? null ) )
                || ( isset( $pending['registration_form_role'] ) && $pending['registration_form_role'] !== $registration_role ) ) {
                return HMDIA_Registration_Forms::unavailable();
            }
            HMDIA_Registration_Forms::activate( $form_id );
        }
        $username   = isset( $pending['username'] ) ? sanitize_user( $pending['username'], true ) : '';
        $first_name = isset( $pending['first_name'] ) ? sanitize_text_field( $pending['first_name'] ) : '';
        $last_name  = isset( $pending['last_name'] ) ? sanitize_text_field( $pending['last_name'] ) : '';
        $phone      = isset( $pending['phone'] ) ? sanitize_text_field( $pending['phone'] ) : '';
        $phone_country = class_exists( 'HMDIA_Registration_Registration_Fields' ) && isset( $pending['phone_country'] ) ? HMDIA_Registration_Registration_Fields::normalize_country( $pending['phone_country'] ) : '';
        $custom_fields = isset( $pending['custom_fields'] ) && is_array( $pending['custom_fields'] ) ? $pending['custom_fields'] : array();
        $custom_field_definitions = isset( $pending['custom_field_definitions'] ) && is_array( $pending['custom_field_definitions'] ) ? $pending['custom_field_definitions'] : array();
        $auth_context = class_exists( 'HMDIA_Registration_WooCommerce' ) && isset( $pending['auth_context'] ) ? HMDIA_Registration_WooCommerce::sanitize_context( $pending['auth_context'] ) : '';
        $auto_username = ! empty( $pending['auto_username'] );

        if ( '' !== $phone && class_exists( 'HMDIA_Registration_SMS' ) ) {
            $phone = HMDIA_Registration_SMS::normalize_phone( $phone );
            if ( ! $phone ) {
                return new WP_Error( 'registration_phone_invalid', __( 'This registration phone number is no longer valid. Please start registration again.', 'hmdia-login-registration' ) );
            }
            if ( $phone_verified && HMDIA_Registration_SMS::verified_user_id_by_phone( $phone ) ) {
                return new WP_Error( 'registration_phone_unavailable', __( 'An account already exists with this phone number. Please sign in instead.', 'hmdia-login-registration' ) );
            }
        }

        $email_optional = ! empty( $pending['email_optional'] );
        if ( ! $email_optional && ( ! is_email( $email ) || email_exists( $email ) ) ) {
            return new WP_Error( 'registration_email_unavailable', __( 'That email address is no longer available. Please start registration again.', 'hmdia-login-registration' ) );
        }
        if ( $email_optional && '' !== $email && ( ! is_email( $email ) || email_exists( $email ) ) ) {
            return new WP_Error( 'registration_email_unavailable', __( 'That email address is no longer available. Please start registration again.', 'hmdia-login-registration' ) );
        }
        if ( '' !== $email && class_exists( 'HMDIA_Registration_Registration_Access' ) ) {
            $registration_access = HMDIA_Registration_Registration_Access::validate_registration( $email );
            if ( is_wp_error( $registration_access ) ) {
                return $registration_access;
            }
        }
        if ( $auto_username ) {
            $username = $email ? $this->username_from_email( $email ) : $this->username_from_phone( $phone );
        } elseif ( strlen( $username ) < 3 || ! validate_username( $username ) || username_exists( $username ) ) {
            return new WP_Error( 'registration_username_unavailable', __( 'That username is no longer available. Please start registration again.', 'hmdia-login-registration' ) );
        }

        $registration_roles = HMDIA_Registration_Settings::registration_roles();
        if ( ! $registration_roles ) {
            return new WP_Error( 'registration_role_unavailable', __( 'No safe registration role is available. Contact the site administrator.', 'hmdia-login-registration' ) );
        }
        $temporary_password = wp_generate_password( 32, true, true );
        $is_native_woo = ! empty( $pending['woo_native'] ) && $auth_context && function_exists( 'wc_create_new_customer' );
        $woo_customer = ! empty( $pending['woo_customer'] );
        if ( $woo_customer && ( ! $auth_context || ! function_exists( 'wc_create_new_customer' ) || ! is_email( $email ) || true !== apply_filters( 'hmdia_registration_woo_customer_signup_open', false ) ) ) {
            return new WP_Error( 'hmdia_woo_customer_signup_closed', __( 'Customer registration is unavailable. Refresh My Account and try again.', 'hmdia-login-registration' ) );
        }
        if ( ( $is_native_woo || $woo_customer ) && ! isset( $registration_roles['customer'] ) ) {
            return new WP_Error( 'registration_role_unavailable', __( 'The customer role cannot safely be used for public registration.', 'hmdia-login-registration' ) );
        }
        $activity_method = self::pending_registration_activity_method( $pending );
        $previous_activity_context = self::$registration_activity_context;
        self::$registration_activity_context = array( 'method' => $activity_method, 'login' => $username, 'email' => strtolower( $email ) );
        try {
            if ( $woo_customer ) {
                $user_id = apply_filters(
                    'hmdia_registration_create_woo_customer',
                    null,
                    array(
                        'email'              => $email,
                        'username'           => $username,
                        'temporary_password' => $temporary_password,
                        'name'               => array(
                            'first_name'   => $first_name,
                            'last_name'    => $last_name,
                            'display_name' => trim( $first_name . ' ' . $last_name ) ?: $username,
                        ),
                    )
                );
                if ( ! is_wp_error( $user_id ) && ( ! is_int( $user_id ) || $user_id < 1 ) ) {
                    return new WP_Error( 'hmdia_woo_customer_signup_closed', __( 'Customer registration is unavailable. Refresh My Account and try again.', 'hmdia-login-registration' ) );
                }
            } elseif ( $is_native_woo ) {
                $user_id = wc_create_new_customer(
                    $email,
                    $username,
                    '',
                    array(
                        'first_name'   => $first_name,
                        'last_name'    => $last_name,
                        'display_name' => trim( $first_name . ' ' . $last_name ) ?: $username,
                    )
                );
            } else {
                if ( ! empty( $record['role'] ) && ! isset( $registration_roles[ $registration_role ] ) ) {
                    return HMDIA_Registration_Forms::unavailable();
                }
                if ( ! isset( $registration_roles[ $registration_role ] ) ) {
                    $registration_role = HMDIA_Registration_Settings::registration_role_fallback( $registration_roles );
                }
                if ( ! isset( $registration_roles[ $registration_role ] ) ) {
                    return new WP_Error( 'registration_role_unavailable', __( 'No safe registration role is available. Contact the site administrator.', 'hmdia-login-registration' ) );
                }
                // HMDIA is a local WordPress registration plugin: after the requested
                // verification flow succeeds, create the account through WordPress's
                // native user API using only the administrator-approved public roles.
                // This is not a remote/API user bootstrap and does not bypass Core user storage.
                $user_id = wp_insert_user(
                    array(
                        'user_login'   => $username,
                        'user_email'   => $email,
                        'user_pass'    => $temporary_password,
                        'first_name'   => $first_name,
                        'last_name'    => $last_name,
                        'display_name' => trim( $first_name . ' ' . $last_name ) ?: $username,
                        'role'         => $registration_role,
                    )
                );
            }
        } finally {
            self::$registration_activity_context = $previous_activity_context;
        }
        if ( is_wp_error( $user_id ) ) {
            return $user_id;
        }


        if ( '' !== $phone ) {
            if ( $phone_verified ) {
                if ( ! HMDIA_Registration_SMS::save_verified_phone( $user_id, $phone ) ) {
                    require_once ABSPATH . 'wp-admin/includes/user.php';
                    wp_delete_user( $user_id );
                    return new WP_Error( 'registration_phone_save_failed', __( 'The verified phone number could not be saved. Please try again.', 'hmdia-login-registration' ) );
                }
            } else {
                update_user_meta( $user_id, 'hmdia_registration_phone', $phone );
            }
            if ( $phone_country ) {
                update_user_meta( $user_id, 'hmdia_registration_phone_country', $phone_country );
            }
        }
        if ( $custom_field_definitions && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
            HMDIA_Registration_Registration_Fields::save_user_values( $user_id, $custom_fields, $custom_field_definitions );
        }
        if ( class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
            HMDIA_Registration_Registration_Fields::save_registration_snapshot(
                $user_id,
                isset( $pending['registration_core_snapshot'] ) && is_array( $pending['registration_core_snapshot'] ) ? $pending['registration_core_snapshot'] : array()
            );
        }
        if ( $auth_context ) {
            update_user_meta( $user_id, 'billing_email', $email );
            if ( '' !== $first_name ) {
                update_user_meta( $user_id, 'billing_first_name', $first_name );
            }
            if ( '' !== $last_name ) {
                update_user_meta( $user_id, 'billing_last_name', $last_name );
            }
            if ( '' !== $phone ) {
                update_user_meta( $user_id, 'billing_phone', $phone );
            }
        }
        if ( ! empty( $pending['passwordless_account'] ) ) {
            // Passwordless-created accounts receive a random internal WordPress
            // password that the user never sees. Mark them so the Account page
            // does not offer a password-change workflow they cannot complete.
            update_user_meta( $user_id, 'hmdia_registration_passwordless_account', '1' );
        }
        if ( ! empty( $pending['terms_accepted_at'] ) ) {
            update_user_meta( $user_id, 'hmdia_registration_terms_accepted_at', sanitize_text_field( $pending['terms_accepted_at'] ) );
            update_user_meta( $user_id, 'hmdia_registration_terms_url', isset( $pending['terms_url'] ) ? esc_url_raw( $pending['terms_url'] ) : '' );
        }
        if ( $email_verified && '' !== $email ) {
            update_user_meta( $user_id, 'hmdia_registration_email_verified', '1' );
        } else {
            // No email proof was required or the user verified a different channel.
            // A missing flag is allowed. Legacy '0' continues to require verification.
            delete_user_meta( $user_id, 'hmdia_registration_email_verified' );
        }

        HMDIA_Registration_Forms::save_origin( $user_id, $pending, $pending['registration_provider'] ?? $activity_method );
        HMDIA_Registration_Email_Language::save_registration_locale( $user_id, $pending['email_locale'] ?? '' );
        if ( class_exists( 'HMDIA_Registration_Registration_Access' ) ) {
            $access_result = HMDIA_Registration_Registration_Access::finalize_hmdia_registration( $user_id, $pending );
            if ( is_wp_error( $access_result ) ) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                // Roll back only the account created by this failed registration transaction.
                wp_delete_user( $user_id );
                return $access_result;
            }
        }

        $password_hash = isset( $pending['password_hash'] ) ? (string) $pending['password_hash'] : '';
        if ( '' !== $password_hash ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Install the already-derived pending-registration password hash without hashing it again; wpdb formats bind values and clean_user_cache follows.
            $updated = $wpdb->update( $wpdb->users, array( 'user_pass' => $password_hash ), array( 'ID' => $user_id ), array( '%s' ), array( '%d' ) );
            if ( false === $updated ) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                // Roll back only the account created by this failed registration transaction.
                wp_delete_user( $user_id );
                return new WP_Error( 'registration_password_failed', __( 'The account could not be created securely. Please try again.', 'hmdia-login-registration' ) );
            }
            clean_user_cache( $user_id );
        }

        $user = get_user_by( 'id', $user_id );
        if ( $user instanceof WP_User ) {
            if ( $woo_customer ) {
                $this->woo_customer_registrations[ $user->ID ] = true;
            }
            $this->registration_notification_methods[ $user->ID ] = isset( $pending['notification_method'] ) && is_string( $pending['notification_method'] ) ? $pending['notification_method'] : '';
            self::$registration_activity_methods[ $user->ID ] = $activity_method;
        }
        return $user instanceof WP_User ? $user : new WP_Error( 'registration_failed', __( 'The account could not be created. Please try again.', 'hmdia-login-registration' ) );
    }

    private function username_from_email( $email ) {
        $parts = explode( '@', $email, 2 );
        $base  = sanitize_user( $parts[0], true );
        if ( strlen( $base ) < 3 ) {
            $base = 'user_' . strtolower( wp_generate_password( 6, false, false ) );
        }
        $base = substr( $base, 0, 50 );
        $candidate = $base;
        $suffix = 1;
        while ( username_exists( $candidate ) ) {
            $candidate = substr( $base, 0, 50 ) . '_' . $suffix;
            $suffix++;
            if ( $suffix > 9999 ) {
                $candidate = 'user_' . strtolower( wp_generate_password( 12, false, false ) );
                break;
            }
        }
        return $candidate;
    }

    private function username_from_phone( $phone ) {
        $digits = preg_replace( '/\D+/', '', (string) $phone );
        $tail = $digits ? substr( $digits, -10 ) : '';
        $base = $tail ? 'user_' . $tail : 'user_' . strtolower( wp_generate_password( 8, false, false ) );
        $base = substr( sanitize_user( $base, true ), 0, 50 );
        $candidate = $base;
        $suffix = 1;
        while ( username_exists( $candidate ) ) {
            $candidate = substr( $base, 0, 50 ) . '_' . $suffix;
            $suffix++;
            if ( $suffix > 9999 ) {
                $candidate = 'user_' . strtolower( wp_generate_password( 12, false, false ) );
                break;
            }
        }
        return $candidate;
    }

    /**
     * Return only destination information already supplied by the visitor.
     * Resolving a username to the account's private email/phone in the response
     * would reintroduce account enumeration even when success messages are generic.
     */
    private function passwordless_public_destination( $method, $login ) {
        $method = sanitize_key( (string) $method );
        $login  = trim( (string) $login );
        if ( 'sms_code' === $method ) {
            return class_exists( 'HMDIA_Registration_SMS' ) ? HMDIA_Registration_SMS::mask_phone( $login ) : '';
        }
        return is_email( $login ) ? HMDIA_Registration_OTP::mask_email( $login ) : '';
    }

    /**
     * Read only a request-wide local IP restriction before account lookup.
     * Never disclose a provider error, account status or cloud ACL decision.
     */
    private function password_failure_message( $login ) {
        $generic = __( 'The sign-in details are incorrect.', 'hmdia-login-registration' );
        if ( ! class_exists( 'LLAR\\Core\\LimitLoginAttempts', false ) ) {
            return $generic;
        }
        try {
            $provider = \LLAR\Core\LimitLoginAttempts::$instance ?? null;
            if ( ! \LLAR\Core\LimitLoginAttempts::$cloud_app
                && is_callable( array( $provider, 'is_limit_login_ok' ) )
                && is_callable( array( $provider, 'is_lockout_error_suppressed' ) )
                && false === $provider->is_limit_login_ok()
                && false === $provider->is_lockout_error_suppressed( $login ) ) {
                return __( 'Sign-in attempts from your network are temporarily limited. Please wait and try again.', 'hmdia-login-registration' );
            }
        } catch ( Throwable $error ) {
            // A provider without compatible status checks keeps the generic message.
            return $generic;
        }
        return $generic;
    }

    public function ajax_login_start() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        $this->validate_request_fields();
        if ( is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'You are already signed in.', 'hmdia-login-registration' ) ) );
        }

        $auth_context      = $this->auth_context_from_request();
        $native_woo_method = $this->requested_native_woo_method( 'login', $auth_context );
        $native_woo        = '' !== $native_woo_method;
        $enabled_methods   = $this->enabled_signin_methods();
        $default_method    = $this->default_signin_method();

        if ( $native_woo ) {
            $auth_method = 'magic' === $native_woo_method ? 'magic_link' : 'email_code';
        } else {
            $auth_method = isset( $_POST['auth_method'] ) ? sanitize_key( wp_unslash( $_POST['auth_method'] ) ) : '';
            if ( 'email_otp' === $auth_method || 'otp' === $auth_method ) {
                $auth_method = 'email_code';
            } elseif ( 'magic' === $auth_method ) {
                $auth_method = 'magic_link';
            }

            // The browser only requests a presentation method. Authorization is
            // decided again here so a forged auth_method cannot enable a disabled flow.
            if ( ! in_array( $auth_method, array( 'password', 'email_code', 'magic_link', 'sms_code' ), true )
                || ! in_array( $auth_method, $enabled_methods, true ) ) {
                $auth_method = $default_method;
            }
        }

        // Each passwordless method has a fixed destination type. SMS always
        // accepts a phone number; Email OTP and Magic Link always accept email.
        // Password sign-in continues to use the administrator's identity choice.
        if ( $native_woo ) {
            $identity_mode = 'username_email';
        } elseif ( 'sms_code' === $auth_method ) {
            $identity_mode = 'phone';
        } elseif ( in_array( $auth_method, array( 'email_code', 'magic_link' ), true ) ) {
            $identity_mode = 'email';
        } else {
            $identity_mode = $this->login_identity_mode();
        }
        $show_password = 'password' === $auth_method;
        if ( $show_password && ! $this->same_origin_password_post() ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        $login_raw     = trim( (string) HMDIA_Registration_Security::post_scalar( 'login', 320 ) );

        if ( 'phone' === $identity_mode || 'sms_code' === $auth_method ) {
            $login = class_exists( 'HMDIA_Registration_SMS' ) ? HMDIA_Registration_SMS::normalize_phone( $login_raw ) : '';
        } elseif ( 'email' === $identity_mode ) {
            $login = sanitize_email( $login_raw );
        } elseif ( 'username' === $identity_mode ) {
            $login = sanitize_user( $login_raw, true );
        } else {
            $login = $login_raw;
        }

        $password           = $show_password ? HMDIA_Registration_Security::post_password( 'password' ) : '';
        $remember           = ! empty( $_POST['remember'] );
        $requested_redirect = $this->requested_redirect_from_current_url( $auth_context );
        $popup_origin       = $this->popup_login_origin_from_request();

        $this->track_security_attempt( 'login' );
        $this->rate_limit( 'login', $login );

        $captcha_scope = $native_woo ? $this->native_woo_captcha_scope( $auth_context, 'login' ) : $this->custom_auth_captcha_scope( $this->popup_surface_from_request( 'login' ) ? 'popup_login' : 'login', $auth_context );
        $security = HMDIA_Registration_Login_Security::check( HMDIA_Registration_Login_Security::context( $login, $auth_method, $captcha_scope ), true );
        if ( is_wp_error( $security ) ) { HMDIA_Registration_Login_Security::send_error( $security ); }
        $captcha       = $this->verify_captcha( $captcha_scope );
        if ( is_wp_error( $captcha ) ) {
            wp_send_json_error( array( 'message' => $captcha->get_error_message() ) );
        }

        if ( 'phone' === $identity_mode || 'sms_code' === $auth_method ) {
            if ( ! $login ) {
                wp_send_json_error( array( 'message' => __( 'Enter a valid phone number including its country code.', 'hmdia-login-registration' ) ) );
            }
        } elseif ( 'email' === $identity_mode && ! is_email( $login ) ) {
            wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'hmdia-login-registration' ) ) );
        }
        if ( 'username' === $identity_mode && '' === $login ) {
            wp_send_json_error( array( 'message' => __( 'Please enter your username.', 'hmdia-login-registration' ) ) );
        }
        if ( 'username_email' === $identity_mode && '' === $login ) {
            wp_send_json_error( array( 'message' => __( 'Please enter your username or email address.', 'hmdia-login-registration' ) ) );
        }
        if ( $show_password && '' === $password ) {
            wp_send_json_error( array( 'message' => __( 'Please enter your password.', 'hmdia-login-registration' ) ) );
        }

        $password_failure = $show_password ? $this->password_failure_message( $login ) : '';
        if ( 'phone' === $identity_mode || 'sms_code' === $auth_method ) {
            $phone_user_id = HMDIA_Registration_SMS::verified_user_id_by_phone( $login );
            if ( ! $phone_user_id && 'password' === $auth_method ) {
                $phone_user_id = HMDIA_Registration_SMS::user_id_by_phone( $login );
                if ( $phone_user_id && HMDIA_Registration_SMS::user_id_by_phone( $login, $phone_user_id ) ) {
                    $phone_user_id = 0;
                }
            }
            $candidate = $phone_user_id ? get_user_by( 'id', $phone_user_id ) : false;
        } elseif ( 'email' === $identity_mode ) {
            $candidate = get_user_by( 'email', $login );
        } elseif ( 'username' === $identity_mode ) {
            $candidate = get_user_by( 'login', $login );
        } else {
            $candidate = $this->user_from_login_or_email( $login );
        }

        if ( ! $show_password ) {
            if ( 'email_code' === $auth_method && ! $native_woo ) {
                return $this->begin_email_code_signin( $candidate, $login, $remember, $auth_context, $requested_redirect, $popup_origin );
            }
            $this->public_passwordless_begin( $candidate, $auth_method, $remember, $auth_context, $requested_redirect, $popup_origin );
        }

        if ( ! ( $candidate instanceof WP_User ) ) {
            // A pending registration has no WordPress user yet. A matching password
            // can reopen the verification screen, but never grants a login session.
            if ( $show_password ) {
                $waiting = HMDIA_Registration_Verification_Links::resume( $login, $identity_mode, $password );
                if ( $waiting ) {
                    wp_send_json_success( $waiting );
                }
            }
            HMDIA_Registration_Login_Security::failed( $login, new WP_Error( 'invalid_username' ), true );
            wp_send_json_error( array( 'message' => $password_failure ) );
        }

        $registration_access_error = $this->registration_access_login_error( $candidate );
        if ( is_wp_error( $registration_access_error ) ) {
            if ( ! wp_check_password( $password, $candidate->user_pass, $candidate->ID ) ) {
                HMDIA_Registration_Login_Security::failed( $login, new WP_Error( 'incorrect_password' ), true );
                wp_send_json_error( array( 'message' => $password_failure ) );
            }
            wp_send_json_error( array( 'message' => $registration_access_error->get_error_message() ) );
        }

        $is_unverified = '0' === (string) get_user_meta( $candidate->ID, 'hmdia_registration_email_verified', true );
        if ( $is_unverified ) {
            if ( $show_password && ! wp_check_password( $password, $candidate->user_pass, $candidate->ID ) ) {
                HMDIA_Registration_Login_Security::failed( $login, new WP_Error( 'incorrect_password' ), true );
                wp_send_json_error( array( 'message' => $password_failure ) );
            }

            if ( HMDIA_Registration_Settings::get( 'registration_verification_link' ) ) {
                $result = $this->send_registration_verification_link( $candidate, $auth_context );
                if ( is_wp_error( $result ) ) {
                    wp_send_json_error( array( 'message' => $result->get_error_message() ) );
                }
                wp_send_json_success( $result );
            }

            $token = HMDIA_Registration_OTP::create_flow( $candidate->ID, 'registration', $remember, array_filter( array( 'return_url' => $requested_redirect, 'sav_context' => $auth_context, 'popup_origin' => $popup_origin ) ) );
            $sent  = HMDIA_Registration_OTP::send_code( $token, true );
            if ( is_wp_error( $sent ) ) {
                wp_send_json_error( array( 'message' => $sent->get_error_message() ) );
            }
            wp_send_json_success(
                array(
                    'verification' => true,
                    'token'        => $token,
                    'email'        => HMDIA_Registration_OTP::mask_email( $candidate->user_email ),
                    'message'      => __( 'Your account still needs email verification. We sent you a new Email OTP.', 'hmdia-login-registration' ),
                    'restart_view' => 'login',
                )
            );
        }

        if ( $show_password ) {
            // Password sign-in remains on WordPress authentication APIs so native
            // authenticate/wp_authenticate_user integrations (including security
            // plugins) can participate in the primary-factor decision.
            $user = class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) )
                ? HMDIA_Registration_Features::pro_class( 'strong-auth' )::authenticate_primary_factor( $candidate->user_login, $password )
                : wp_authenticate( $candidate->user_login, $password );
            if ( is_wp_error( $user ) ) {
                HMDIA_Registration_Login_Security::failed( $login, $user, true );
                if ( 0 === strpos( $user->get_error_code(), 'hmdia_login_' ) ) { HMDIA_Registration_Login_Security::send_error( $user ); }
                wp_send_json_error( array( 'message' => $password_failure ) );
            }
        } else {
            $user = $candidate;
        }

        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) ) {
            $two_factor = HMDIA_Registration_Features::pro_class( 'strong-auth' )::two_factor_response( $user, $remember, $requested_redirect, $auth_context, 'password', $popup_origin );
            if ( is_wp_error( $two_factor ) ) {
                wp_send_json_error( array( 'message' => $two_factor->get_error_message() ) );
            }
            if ( is_array( $two_factor ) ) {
                wp_send_json_success( $two_factor );
            }
        }

        $this->complete_login( $user, $remember, $show_password );
        wp_send_json_success( $this->login_success_response( __( 'Signed in successfully.', 'hmdia-login-registration' ), $requested_redirect, $auth_context, $popup_origin ) );
    }

    /** Authenticate only on pages sharing the site's origin. */
    private function browser_origin( $url ) {
        if ( ! is_string( $url ) || strlen( $url ) > 4096 || preg_match( '/[\x00-\x20\x7f]/', $url ) ) {
            return '';
        }
        $parts = wp_parse_url( $url );
        $scheme = strtolower( $parts['scheme'] ?? '' );
        if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            return '';
        }
        $port = $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 );
        return $scheme . '://' . strtolower( $parts['host'] ) . ':' . $port;
    }

    private function same_origin_password_post() {
        if ( 'POST' !== HMDIA_Registration_Security::request_method() ) {
            return false;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare the exact browser signal values.
        $fetch_site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) && is_string( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? $_SERVER['HTTP_SEC_FETCH_SITE'] : '';
        if ( 'cross-site' === $fetch_site ) {
            return false;
        }
        $allowed = array( $this->browser_origin( home_url( '/' ) ), $this->browser_origin( site_url( '/' ) ) );
        foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $key ) {
            if ( isset( $_SERVER[ $key ] ) ) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parse and validate scheme, host, and port for exact matching.
                $origin = is_string( $_SERVER[ $key ] ) ? $this->browser_origin( wp_unslash( $_SERVER[ $key ] ) ) : '';
                return '' !== $origin && in_array( $origin, $allowed, true );
            }
        }
        return 'same-origin' === $fetch_site;
    }

    private function local_auth_url( $value ) {
        $url = is_string( $value ) ? wp_validate_redirect( $value, '' ) : '';
        if ( ! $url ) {
            return '';
        }
        $home = home_url( '/' );
        $url = WP_Http::make_absolute_url( $url, $home );
        $site = wp_parse_url( $home );
        $parts = wp_parse_url( $url );
        if ( empty( $site['host'] ) || empty( $parts['host'] )
            || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true )
            || 0 !== strcasecmp( $site['host'], $parts['host'] ) || ( $site['scheme'] ?? '' ) !== $parts['scheme']
            || ( $site['port'] ?? 0 ) !== ( $parts['port'] ?? 0 )
            || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            return '';
        }
        return $url;
    }

    private function published_auth_form_url( $page_id, $shortcodes ) {
        $page = $page_id ? get_post( $page_id ) : null;
        if ( ! ( $page instanceof WP_Post ) || 'publish' !== $page->post_status || '' !== $page->post_password || ! is_post_publicly_viewable( $page ) ) {
            return '';
        }
        foreach ( $shortcodes as $shortcode ) {
            if ( HMDIA_Registration_Auth_Pages::has_shortcode( $page, $shortcode ) ) {
                return $this->local_auth_url( get_permalink( $page ) );
            }
        }
        return '';
    }

    private function public_reset_form_url() {
        $dedicated = $this->published_auth_form_url( absint( HMDIA_Registration_Settings::get( 'password_reset_page_id' ) ), array( 'hmdia_registration_reset_password' ) );
        if ( $dedicated ) {
            return $dedicated;
        }
        $current = $this->local_auth_url( $this->request_fields['current_url'] ?? '' );
        $shortcodes = array( 'hmdia_registration_reset_password', 'hmdia_registration_login', 'hmdia_registration_auth' );
        if ( $current ) {
            $form = $this->published_auth_form_url( url_to_postid( $current ), $shortcodes );
            if ( $form ) {
                return $form;
            }
        }
        return $this->published_auth_form_url( absint( HMDIA_Registration_Settings::get( 'login_page_id' ) ), $shortcodes );
    }

    private function registration_magic_landing_url() {
        $shortcodes = array( 'hmdia_registration_register', 'hmdia_registration_auth' );
        return $this->published_auth_form_url( absint( HMDIA_Registration_Settings::get( 'registration_page_id' ) ), $shortcodes ) ?: home_url( '/' );
    }

    private function user_from_login_or_email( $login ) {
        if ( '' === $login ) {
            return false;
        }
        $user = get_user_by( 'login', $login );
        return $user ?: ( is_email( $login ) ? get_user_by( 'email', $login ) : false );
    }

    private function requested_redirect_from_current_url( $auth_context = '' ) {

        $current_url = $this->local_auth_url( $this->request_fields['current_url'] ?? '' );
        if ( ! $current_url ) {
            return '';
        }

        $query = (string) wp_parse_url( $current_url, PHP_URL_QUERY );
        if ( $query ) {
            $args = array();
            parse_str( $query, $args );
            if ( ! empty( $args['redirect_to'] ) && is_string( $args['redirect_to'] ) ) {
                return $this->local_auth_url( $args['redirect_to'] );
            }
        }

        // A legacy WooCommerce My Account auth context returns to the page where the
        // shopper started instead of dropping them on the site homepage.
        if ( class_exists( 'HMDIA_Registration_WooCommerce' ) && HMDIA_Registration_WooCommerce::sanitize_context( $auth_context ) ) {
            return $current_url;
        }
        return '';
    }

    private function begin_email_code_signin( $candidate, $login, $remember, $context, $redirect, $popup_origin ) {
        $eligible   = $candidate instanceof WP_User && ! is_wp_error( $this->registration_access_login_error( $candidate ) );
        $unverified = $eligible && '0' === (string) get_user_meta( $candidate->ID, 'hmdia_registration_email_verified', true );
        $purpose    = ! $eligible ? 'decoy_login' : ( $unverified ? 'registration' : 'login' );
        $token = HMDIA_Registration_OTP::create_flow( $eligible ? $candidate->ID : 0, $purpose, $remember, array(
            'return_url'         => $redirect,
            'sav_context'        => $context,
            'popup_origin'       => $popup_origin,
            'public_channel'     => 'email',
            'public_destination' => $login,
        ) );
        $sent = HMDIA_Registration_OTP::send_code( $token, true );
        if ( is_wp_error( $sent ) ) {
            HMDIA_Registration_OTP::public_decoy( $token );
        }

        wp_send_json_success( array(
            'verification' => true,
            'token'        => $token,
            'email'        => $this->passwordless_public_destination( 'email_code', $login ),
            'channel'      => 'email',
            'restart_view' => 'login',
            'message'      => __( 'If an account matches that information, an Email OTP will be sent.', 'hmdia-login-registration' ),
        ) );
    }

    public function begin_magic_link_signin( $api, $candidate, $method, $remember, $context, $landing_url ) {
        if ( 'magic_link' !== $method ) {
            return;
        }
        $raw_login = HMDIA_Registration_Security::post_scalar( 'login', 320 );
        $login = null === $raw_login ? '' : sanitize_text_field( $raw_login );
        $eligible = $candidate instanceof WP_User && ! is_wp_error( $this->registration_access_login_error( $candidate ) );
        $limit = HMDIA_Registration_Delivery_Limiter::allow( 'email', $eligible ? $candidate->user_email : $login );
        if ( $eligible && ! is_wp_error( $limit ) && HMDIA_Registration_Settings::get( 'signin_magic_link_enabled' ) ) {
            if ( '0' === (string) get_user_meta( $candidate->ID, 'hmdia_registration_email_verified', true ) ) {
                $this->send_registration_verification_link( $candidate, $context, true );
            } else {
                $this->send_signin_magic_link( $candidate, $remember, $context, $landing_url );
            }
        }

        // Keep the public response independent of eligibility and delivery status.
        wp_send_json_success( array(
            'link_verification' => true,
            'email'             => $this->passwordless_public_destination( 'magic_link', $login ),
            'message'           => __( 'If an account matches that information, a secure sign-in link will be sent.', 'hmdia-login-registration' ),
            'link_title'        => __( 'Check your email', 'hmdia-login-registration' ),
            'link_prefix'       => __( 'If the account exists, we sent a secure sign-in link.', 'hmdia-login-registration' ),
            'link_copy'         => __( 'Open the link in your email. If it opens in another tab or browser, finish signing in there.', 'hmdia-login-registration' ),
        ) );
    }

    private function send_signin_magic_link( WP_User $user, $remember, $auth_context = '', $current_url = '' ) {
        $expiry = min( 30, max( 2, absint( HMDIA_Registration_Settings::get( 'otp_expiry' ) ) ) );
        $current_url = $current_url ? esc_url_raw( $current_url ) : home_url( '/' );
        $base = wp_validate_redirect( $current_url, home_url( '/' ) );
        $base = remove_query_arg( array( 'sav_login_verify', 'sav_token', 'sav_reset', 'key', 'login' ), $base );
        $requested_redirect = $this->requested_redirect_from_current_url( $auth_context );
        $token = HMDIA_Registration_OTP::create_login_link_flow(
            $user,
            $remember,
            array_filter( array(
                'return_url'     => $requested_redirect,
                'login_page_url' => $base,
                'sav_context'    => $auth_context,
                'popup_origin'   => $this->popup_login_origin_from_request(),
            ) ),
            $expiry * MINUTE_IN_SECONDS
        );
        if ( is_wp_error( $token ) ) {
            return $token;
        }
        $verification_link = add_query_arg(
            array(
                'sav_login_verify' => '1',
                'sav_token'        => $token,
            ),
            $base
        );
        $sent = HMDIA_Registration_Mailer::send(
            $user->user_email,
            'login_link',
            HMDIA_Registration_Mailer::user_vars(
                $user,
                array(
                    'verification_link' => $verification_link,
                    'expires_minutes'   => $expiry,
                )
            )
        );
        if ( ! $sent ) {
            HMDIA_Registration_OTP::delete_flow( $token );
            return new WP_Error( 'mail_failed', __( 'The verification-link email could not be sent. Please check the site email configuration.', 'hmdia-login-registration' ) );
        }

        return true;
    }

    private function public_passwordless_begin( $candidate, $method, $remember, $context, $redirect, $popup_origin ) {
        $api = array(
            'registration_access_login_error' => function ( $user ) { return $this->registration_access_login_error( $user ); },
            'send_registration_verification_link' => function ( $user, $ctx ) { return $this->send_registration_verification_link( $user, $ctx, true ); },
            'passwordless_public_destination' => function ( $kind, $login ) { return $this->passwordless_public_destination( $kind, $login ); },
            'requested_redirect_from_current_url' => function ( $ctx ) { return $this->requested_redirect_from_current_url( $ctx ); },
            'popup_login_origin_from_request' => function () { return $this->popup_login_origin_from_request(); },
        );
        if ( 'magic_link' === $method ) {
            // The email landing page is independent of the post-login destination.
            $shortcodes = array( 'hmdia_registration_login', 'hmdia_registration_auth' );
            $current = $this->local_auth_url( $this->request_fields['current_url'] ?? '' );
            $landing = $current ? $this->published_auth_form_url( url_to_postid( $current ), $shortcodes ) : '';
            $redirect = $landing ?: ( $this->published_auth_form_url( absint( HMDIA_Registration_Settings::get( 'login_page_id' ) ), $shortcodes ) ?: home_url( '/' ) );
        }
        do_action( 'hmdia_passwordless_begin', $api, $candidate, $method, $remember, $context, $redirect, $popup_origin );
        wp_send_json_error( array( 'message' => __( 'This sign-in method is unavailable. Please choose another method.', 'hmdia-login-registration' ) ) );
    }

    

    private function send_pending_registration_verification_link( $pending ) {
        if ( 'admin_approval' === HMDIA_Registration_Forms::policy( $pending ) && ! HMDIA_Registration_Settings::auth_page_url( 'registration' ) ) {
            $current = $this->local_auth_url( $this->request_fields['current_url'] ?? '' );
            $pending['approval_form_page_id'] = $current ? url_to_postid( $current ) : 0;
        }
        $context = $pending['auth_context'] ?? '';
        return HMDIA_Registration_Verification_Links::start(
            $this->registration_magic_landing_url(),
            array(
                'return_url'           => $this->requested_redirect_from_current_url( $context ),
                'sav_context'          => $context,
                'pending_registration' => $pending,
            )
        );
    }

    private function send_registration_verification_link( WP_User $user, $auth_context = '', $delivery_reserved = false ) {
        return HMDIA_Registration_Verification_Links::start(
            $this->registration_magic_landing_url(),
            array( 'return_url' => $this->requested_redirect_from_current_url( $auth_context ), 'sav_context' => $auth_context ),
            $user,
            $delivery_reserved
        );
    }

    private function login_link_notice_stylesheet() {
        $handle = 'hmdia-registration-magic-link-notice';
        wp_enqueue_style( $handle, HMDIA_REGISTRATION_URL . 'assets/css/magic-link-notice.css', array(), HMDIA_REGISTRATION_VERSION );

        // The standalone wp_die screen does not call wp_head().
        ob_start();
        wp_print_styles( $handle );
        return ob_get_clean();
    }

    private function show_link_confirmation( $message, $heading, $form ) {
        $allowed = array(
            'form' => array( 'method' => true, 'action' => true ),
            'input' => array( 'id' => true, 'type' => true, 'name' => true, 'value' => true ),
            'button' => array( 'type' => true ),
        );
        wp_die(
            wp_kses( $this->login_link_notice_stylesheet(), self::LOGIN_LINK_STYLESHEET_HTML )
            . '<main class="hmdia-magic-link-notice"><h1>' . esc_html( $heading ) . '</h1>'
            . '<p>' . esc_html( $message ) . '</p>' . wp_kses( $form, $allowed ) . '</main>',
            esc_html( $heading ),
            array( 'response' => 200 )
        );
    }

    public function handle_registration_verification_link() {
        if ( ! HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_verify', 'sav_registration_verify' ) ) ) {
            return;
        }
        nocache_headers();
        if ( ! headers_sent() ) {
            header( 'Referrer-Policy: no-referrer' );
        }
        $purposes = array( 'registration_link', 'registration_link_pending' );
        $method = HMDIA_Registration_Security::request_method();
        $link_token = HMDIA_Registration_Security::get_token_alias( array( 'hmdia_registration_token', 'sav_token' ) );
        if ( 'POST' === $method ) {
            // Let confirmation forms opened before the update finish under their original checks.
            $cookie_name = 'hmdia_registration_registration_confirm_' . substr( hash( 'sha256', home_url( '/' ) ), 0, 12 );
            $browser = HMDIA_Registration_Security::cookie_token( $cookie_name, 32 );
            $token = HMDIA_Registration_Security::post_token( 'token' );
            $nonce = HMDIA_Registration_Security::post_scalar( '_wpnonce', 128 );
            if ( ! $browser || ! $token || ! hash_equals( $link_token, $token )
                || ! $nonce || ! wp_verify_nonce( $nonce, 'hmdia_registration_confirm_' . $token . '|' . $browser ) ) {
                wp_die( esc_html__( 'Open your email link again to confirm your registration.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
            }
        } elseif ( 'GET' !== $method && 'HEAD' !== $method ) {
            wp_die( esc_html__( 'Open your email link again to confirm your registration.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }

        // The expiring, single-use registration token is the email ownership proof.
        if ( 'HEAD' === $method ) {
            $flow = $link_token ? HMDIA_Registration_OTP::get_flow( $link_token ) : false;
            if ( is_array( $flow ) && HMDIA_Registration_OTP::registration_link_is_current( $flow ) ) {
                status_header( 200 );
                exit;
            }
            $flow = false;
        } else {
            $flow = HMDIA_Registration_OTP::consume_link_flow( $link_token, $purposes, array( 'HMDIA_Registration_OTP', 'registration_link_is_current' ) );
        }
        $purpose = is_array( $flow ) && isset( $flow['purpose'] ) ? sanitize_key( $flow['purpose'] ) : '';
        if ( ! is_array( $flow ) || ! in_array( $purpose, $purposes, true ) ) {
            $this->show_registration_link_unavailable();
        }

        HMDIA_Registration_Verification_Links::finish( $flow );
        if ( 'registration_link_pending' === $purpose ) {
            $pending = ! empty( $flow['pending_registration'] ) && is_array( $flow['pending_registration'] ) ? $flow['pending_registration'] : array();
            $user = $this->create_user_from_pending_registration( $pending, true );
            if ( is_wp_error( $user ) ) {
                wp_die( esc_html( $user->get_error_message() ), esc_html__( 'Verification failed', 'hmdia-login-registration' ), array( 'response' => 409 ) );
            }
            HMDIA_Registration_Pending::forget( $flow );
        } else {
            // Backward compatibility for unverified users created by versions prior to 1.9.54.
            $user = get_user_by( 'id', $flow['user_id'] );
            if ( ! ( $user instanceof WP_User ) || ! HMDIA_Registration_OTP::registration_link_is_current( $flow )
                || ! update_user_meta( $user->ID, 'hmdia_registration_email_verified', '1' ) ) {
                wp_die( esc_html__( 'The registration verification could not be completed. Request a fresh link.', 'hmdia-login-registration' ), esc_html__( 'Verification failed', 'hmdia-login-registration' ), array( 'response' => 403 ) );
            }
        }

        $registration_ready = $this->complete_registration( $user );
        if ( is_wp_error( $registration_ready ) ) {
            wp_die(
                esc_html__( 'Your account is ready, but sign-in was blocked by the site security checks. Please sign in using another allowed method or contact the site administrator.', 'hmdia-login-registration' ),
                esc_html__( 'Sign-in unavailable', 'hmdia-login-registration' ),
                array( 'response' => 403 )
            );
        }

        $return_url = $this->local_auth_url( $flow['return_url'] ?? '' ) ?: home_url( '/' );
        $auth_context = class_exists( 'HMDIA_Registration_WooCommerce' ) && ! empty( $flow['sav_context'] ) ? HMDIA_Registration_WooCommerce::sanitize_context( $flow['sav_context'] ) : '';
        $configured = $registration_ready
            ? $this->redirect_url( 'registration', $return_url, $auth_context )
            : $this->pending_approval_redirect( absint( $flow['pending_registration']['approval_form_page_id'] ?? 0 ) );
        if ( ! $registration_ready && ! $configured ) {
            $heading = __( 'Registration complete', 'hmdia-login-registration' );
            $message = __( 'Your account is waiting for administrator approval. You’ll be able to sign in after your account is approved.', 'hmdia-login-registration' );
            wp_die( '<h1>' . esc_html( $heading ) . '</h1><p>' . esc_html( $message ) . '</p>', esc_html( $heading ), array( 'response' => 200 ) );
        }
        $target = $configured ? $configured : $return_url;
        $target = remove_query_arg( array( 'hmdia_registration_verify', 'hmdia_registration_token', 'sav_registration_verify', 'sav_token' ), $target );
        wp_safe_redirect( $target );
        exit;
    }

    public function handle_login_verification_link() {
        if ( ! HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_login_verify', 'sav_login_verify' ) ) ) {
            return;
        }
        nocache_headers();
        if ( ! headers_sent() ) {
            header( 'Referrer-Policy: no-referrer' );
            header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
        }
        $token = HMDIA_Registration_Security::get_token_alias( array( 'hmdia_registration_token', 'sav_token' ) );
        $flow = $token ? HMDIA_Registration_OTP::get_flow( $token ) : false;
        if ( ! is_array( $flow ) || ! HMDIA_Registration_OTP::login_link_is_current( $flow ) ) {
            $this->show_login_link_unavailable();
        }

        $method = HMDIA_Registration_Security::request_method();
        if ( 'HEAD' === $method || ( 'GET' === $method && HMDIA_Registration_Security::is_link_prefetch() ) ) {
            status_header( 200 );
            exit;
        }
        if ( ! in_array( $method, array( 'GET', 'POST' ), true ) ) {
            if ( ! headers_sent() ) {
                header( 'Allow: GET, HEAD, POST' );
            }
            wp_die( esc_html__( 'Open your email link again to confirm sign-in.', 'hmdia-login-registration' ), '', array( 'response' => 405 ) );
        }
        $one_click = 'GET' === $method && ! is_user_logged_in() && HMDIA_Registration_OTP::login_link_matches_request_browser( $flow );
        if ( ! $one_click ) {
            $this->require_login_link_confirmation( $token, $method );
        }
        $flow = HMDIA_Registration_OTP::consume_link_flow( $token, array( 'login_link' ), array( 'HMDIA_Registration_OTP', 'login_link_is_current' ) );
        if ( ! is_array( $flow ) || 'login_link' !== $flow['purpose'] ) {
            $this->show_login_link_unavailable();
        }
        HMDIA_Registration_OTP::clear_login_link_request_browser( $flow );

        $this->finish_login_verification_link( $flow );
    }

    /** Use the same text for every visitor, so the page never confirms that an account exists. */
    private function show_registration_link_unavailable() {
        $login_url = $this->local_auth_url( HMDIA_Registration_Settings::auth_page_url( 'login' ) ) ?: wp_login_url();
        $register_url = $this->local_auth_url( $this->registration_magic_landing_url() ) ?: home_url( '/' );
        $this->show_link_unavailable(
            __( 'This link no longer works', 'hmdia-login-registration' ),
            '<p>' . esc_html__( 'It has expired or was already used. If you confirmed before, you can sign in.', 'hmdia-login-registration' ) . '</p>'
                . '<p><a class="button" href="' . esc_url( $login_url ) . '">' . esc_html__( 'Sign in', 'hmdia-login-registration' ) . '</a></p>'
                . '<p><a href="' . esc_url( $register_url ) . '">' . esc_html__( 'Register again', 'hmdia-login-registration' ) . '</a></p>'
        );
    }

    private function show_login_link_unavailable() {
        $login_url = $this->local_auth_url( HMDIA_Registration_Settings::auth_page_url( 'login' ) ) ?: wp_login_url();
        $this->show_link_unavailable(
            __( 'Sign-in link unavailable', 'hmdia-login-registration' ),
            '<p>' . esc_html__( 'This sign-in link has expired, was already used, or is unavailable.', 'hmdia-login-registration' ) . '</p>'
                . '<p><a class="button" href="' . esc_url( $login_url ) . '">' . esc_html__( 'Request a new sign-in link', 'hmdia-login-registration' ) . '</a></p>'
        );
    }

    private function show_link_unavailable( $heading, $message ) {
        wp_die(
            wp_kses( $this->login_link_notice_stylesheet(), self::LOGIN_LINK_STYLESHEET_HTML )
            . '<main class="hmdia-magic-link-notice"><h1>' . esc_html( $heading ) . '</h1>'
            . wp_kses( $message, self::LOGIN_LINK_NOTICE_HTML ) . '</main>',
            esc_html( $heading ),
            array( 'response' => 403 )
        );
    }

    private function require_login_link_confirmation( $token, $method ) {
        $legacy_cookie = 'hmdia_registration_login_confirm_' . substr( hash( 'sha256', home_url( '/' ) ), 0, 12 );
        $cookie_name = $legacy_cookie . '_' . substr( hash( 'sha256', $token ), 0, 16 );
        $browser = HMDIA_Registration_Security::cookie_token( $cookie_name, 32 );
        if ( 'GET' === $method ) {
            if ( ! $browser ) {
                $browser = wp_generate_password( 48, false, false );
                if ( headers_sent() || ! setcookie( $cookie_name, $browser, array(
                    'expires' => time() + 30 * MINUTE_IN_SECONDS,
                    'path' => '/',
                    'secure' => is_ssl(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ) ) ) {
                    $this->show_login_link_restart( $token );
                }
            }
            // Submit to the exact document URL, including any translated path or page ID.
            $form = '<form method="post">'
                . '<input type="hidden" name="hmdia_registration_login_token" value="' . esc_attr( $token ) . '">'
                . wp_nonce_field( 'hmdia_registration_login_confirm_' . $token . '|' . $browser, '_wpnonce', false, false )
                . '<button type="submit">' . esc_html__( 'Continue to sign in', 'hmdia-login-registration' ) . '</button></form>';
            $this->show_link_confirmation( __( 'Confirm that you want to sign in using this email link.', 'hmdia-login-registration' ), __( 'Confirm sign-in', 'hmdia-login-registration' ), $form );
        }
        // Confirmation pages already open at the upgrade still carry the prior cookie.
        $browser = $browser ?: HMDIA_Registration_Security::cookie_token( $legacy_cookie, 32 );
        $posted_token = HMDIA_Registration_Security::post_token( 'hmdia_registration_login_token' );
        $nonce = HMDIA_Registration_Security::post_scalar( '_wpnonce', 128 );
        if ( ! $browser || ! $posted_token || ! hash_equals( $token, $posted_token )
            || ! $nonce || ! wp_verify_nonce( $nonce, 'hmdia_registration_login_confirm_' . $token . '|' . $browser ) ) {
            $this->show_login_link_restart( $token );
        }
    }

    private function show_login_link_restart( $token ) {
        $current = $this->local_auth_url( HMDIA_Registration_Security::request_uri() ) ?: home_url( '/' );
        $current = remove_query_arg( array( 'sav_login_verify', 'sav_token' ), $current );
        $restart = add_query_arg( array( 'hmdia_registration_login_verify' => '1', 'hmdia_registration_token' => $token ), $current );
        $message = '<p>' . esc_html__( 'Your sign-in confirmation could not be verified. Restart it in a browser with cookies enabled.', 'hmdia-login-registration' ) . '</p>'
            . '<p><a class="button" href="' . esc_url( $restart ) . '">' . esc_html__( 'Restart confirmation', 'hmdia-login-registration' ) . '</a></p>';
        wp_die( wp_kses( $message, self::LOGIN_LINK_NOTICE_HTML ), esc_html__( 'Confirm sign-in', 'hmdia-login-registration' ), array( 'response' => 403 ) );
    }

    private function finish_login_verification_link( array $flow ) {
        $user = get_user_by( 'id', $flow['user_id'] );
        if ( ! ( $user instanceof WP_User ) ) {
            wp_die( esc_html__( 'The account for this Magic Link could not be found.', 'hmdia-login-registration' ), esc_html__( 'Sign-in failed', 'hmdia-login-registration' ), array( 'response' => 403 ) );
        }
        $registration_access_error = $this->registration_access_login_error( $user );
        if ( is_wp_error( $registration_access_error ) ) {
            wp_die( esc_html( $registration_access_error->get_error_message() ), esc_html__( 'Sign-in unavailable', 'hmdia-login-registration' ), array( 'response' => 403 ) );
        }
        if ( '0' === (string) get_user_meta( $user->ID, 'hmdia_registration_email_verified', true ) ) {
            wp_die( esc_html__( 'This account still requires registration email verification before it can sign in.', 'hmdia-login-registration' ), esc_html__( 'Email verification required', 'hmdia-login-registration' ), array( 'response' => 403 ) );
        }
        $return_url = $this->local_auth_url( $flow['return_url'] ?? '' );
        $auth_context = class_exists( 'HMDIA_Registration_WooCommerce' ) && ! empty( $flow['sav_context'] ) ? HMDIA_Registration_WooCommerce::sanitize_context( $flow['sav_context'] ) : '';
        $popup_origin = $this->local_auth_url( $flow['popup_origin'] ?? '' );
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) ) {
            $two_factor = $this->primary_two_factor_response( $user, ! empty( $flow['remember'] ), $return_url, $auth_context, 'magic_link', $popup_origin, $flow['login_email_reference'] );
            if ( is_wp_error( $two_factor ) ) {
                wp_die( esc_html( $two_factor->get_error_message() ), esc_html__( 'Two-factor authentication required', 'hmdia-login-registration' ), array( 'response' => 403 ) );
            }
            if ( is_array( $two_factor ) ) {
                $login_page = $this->local_auth_url( $flow['login_page_url'] ?? '' ) ?: home_url( '/' );
                $login_page = remove_query_arg( array( 'hmdia_registration_login_verify', 'hmdia_registration_token', 'hmdia_registration_2fa_flow', 'sav_login_verify', 'sav_token', 'sav_2fa_flow' ), $login_page );
                wp_safe_redirect( add_query_arg( 'hmdia_registration_2fa_flow', rawurlencode( $two_factor['token'] ), $login_page ) );
                exit;
            }
        }

        $this->complete_login( $user, ! empty( $flow['remember'] ), false, 'magic_link', $flow['login_email_reference'] );


        $popup_result = $popup_origin ? HMDIA_Registration_Settings::popup_login_redirect_result( $popup_origin ) : array( 'handled' => false );
        $target = ! empty( $popup_result['handled'] )
            ? ( ! empty( $popup_result['url'] ) ? $popup_result['url'] : $popup_origin )
            : $this->redirect_url( 'login', $return_url, $auth_context );
        $target = $target ? $target : home_url( '/' );
        $target = remove_query_arg( array( 'hmdia_registration_login_verify', 'hmdia_registration_token', 'sav_login_verify', 'sav_token' ), $target );
        wp_safe_redirect( $target );
        exit;
    }

    public function ajax_verify_code() {
        $nonce = HMDIA_Registration_Security::nonce_value( 'nonce', true );
        $hmdia_nonce_result = wp_verify_nonce( $nonce, 'sav_frontend' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        $this->validate_request_fields();
        $token = HMDIA_Registration_Security::post_token( 'flow_token' );
        $code  = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
        $this->rate_limit( 'verify', $token );

        $flow = HMDIA_Registration_OTP::verify( $token, $code );
        if ( is_wp_error( $flow ) ) {
            wp_send_json_error( array( 'message' => $flow->get_error_message(), 'code' => $flow->get_error_code() ) );
        }

        if ( in_array( $flow['purpose'], array( 'registration_pending', 'registration_pending_sms' ), true ) ) {
            $pending = ! empty( $flow['pending_registration'] ) && is_array( $flow['pending_registration'] ) ? $flow['pending_registration'] : array();
            $user = $this->create_user_from_pending_registration( $pending, 'registration_pending' === $flow['purpose'], 'registration_pending_sms' === $flow['purpose'] );
            if ( is_wp_error( $user ) ) {
                // Keep the flow alive so a failed account-creation step can request a
                // fresh OTP and retry rather than stranding the visitor.
                wp_send_json_error( array( 'message' => $user->get_error_message() ) );
            }
            if ( 'registration_pending' === $flow['purpose'] ) {
                HMDIA_Registration_Pending::forget( $flow );
            }
            $registration_ready = $this->complete_registration( $user );
            if ( is_wp_error( $registration_ready ) ) {
                HMDIA_Registration_OTP::delete_flow( $token );
                $this->send_registration_login_blocked_error();
            }
            $requested_redirect = $this->local_auth_url( $flow['return_url'] ?? '' );
            $auth_context = class_exists( 'HMDIA_Registration_WooCommerce' ) && ! empty( $flow['sav_context'] ) ? HMDIA_Registration_WooCommerce::sanitize_context( $flow['sav_context'] ) : '';
            $verified_message = $registration_ready
                ? ( 'registration_pending_sms' === $flow['purpose'] ? __( 'Phone verified. Your account is ready.', 'hmdia-login-registration' ) : __( 'Email verified. Your account is ready.', 'hmdia-login-registration' ) )
                : __( 'Verification complete. Your account is waiting for administrator approval.', 'hmdia-login-registration' );
            $response = $this->registration_completion_response( $verified_message, $registration_ready, $requested_redirect, $auth_context );
            HMDIA_Registration_OTP::mark_completion( $token, $response );
            HMDIA_Registration_OTP::delete_flow( $token );
            wp_send_json_success( $response );
        }

        $user = get_user_by( 'id', $flow['user_id'] );
        if ( ! $user ) {
            HMDIA_Registration_OTP::delete_flow( $token );
            wp_send_json_error( array( 'message' => __( 'The account could not be found.', 'hmdia-login-registration' ) ) );
        }

        // Backward compatibility for registration flows started by older versions.
        if ( 'registration' === $flow['purpose'] ) {
            if ( ! HMDIA_Registration_OTP::registration_email_proof_is_current( $flow ) ) {
                HMDIA_Registration_OTP::delete_flow( $token );
                wp_send_json_error( array( 'message' => __( 'The Email OTP has expired. Start sign-in again.', 'hmdia-login-registration' ), 'code' => 'expired_code' ) );
            }
            update_user_meta( $user->ID, 'hmdia_registration_email_verified', '1' );
            $registration_ready = $this->complete_registration( $user );
            if ( is_wp_error( $registration_ready ) ) {
                HMDIA_Registration_OTP::delete_flow( $token );
                $this->send_registration_login_blocked_error( false );
            }
            $requested_redirect = $this->local_auth_url( $flow['return_url'] ?? '' );
            $auth_context = class_exists( 'HMDIA_Registration_WooCommerce' ) && ! empty( $flow['sav_context'] ) ? HMDIA_Registration_WooCommerce::sanitize_context( $flow['sav_context'] ) : '';
            $message = $registration_ready ? __( 'Email verified. Your account is ready.', 'hmdia-login-registration' ) : __( 'Email verified. Your account is waiting for administrator approval.', 'hmdia-login-registration' );
            $response = $this->registration_completion_response( $message, $registration_ready, $requested_redirect, $auth_context );
            HMDIA_Registration_OTP::mark_completion( $token, $response );
            HMDIA_Registration_OTP::delete_flow( $token );
            wp_send_json_success( $response );
        }

        if ( in_array( $flow['purpose'], array( 'login', 'login_sms' ), true ) ) {
            $is_sms = 'login_sms' === $flow['purpose'];
            $primary_method = $is_sms ? 'sms_code' : 'email_code';
            $reference = $is_sms ? ( $flow['primary_sms_reference'] ?? '' ) : ( $flow['login_email_reference'] ?? '' );
            if ( ! HMDIA_Registration_OTP::primary_login_proof_is_current( $user->ID, $primary_method, $reference ) ) {
                HMDIA_Registration_OTP::delete_flow( $token );
                wp_send_json_error( array( 'message' => __( 'The verification code has expired. Start sign-in again.', 'hmdia-login-registration' ), 'code' => 'expired_code' ) );
            }
            $registration_access_error = $this->registration_access_login_error( $user );
            if ( is_wp_error( $registration_access_error ) ) {
                HMDIA_Registration_OTP::delete_flow( $token );
                wp_send_json_error( array( 'message' => $registration_access_error->get_error_message() ) );
            }
            if ( $is_sms && true !== HMDIA_Registration_SMS::recover_legacy_signup( $user->ID, $reference ) ) {
                wp_send_json_error( array( 'message' => __( 'The verified phone could not be saved. Start sign-in again.', 'hmdia-login-registration' ) ) );
            }
            $requested_redirect = $this->local_auth_url( $flow['return_url'] ?? '' );
            $auth_context = class_exists( 'HMDIA_Registration_WooCommerce' ) && ! empty( $flow['sav_context'] ) ? HMDIA_Registration_WooCommerce::sanitize_context( $flow['sav_context'] ) : '';
            if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) ) {
                $popup_origin = $this->local_auth_url( $flow['popup_origin'] ?? '' );
                $two_factor = $this->primary_two_factor_response( $user, ! empty( $flow['remember'] ), $requested_redirect, $auth_context, $primary_method, $popup_origin, $reference );
                if ( is_wp_error( $two_factor ) ) {
                    wp_send_json_error( array( 'message' => $two_factor->get_error_message() ) );
                }
                if ( is_array( $two_factor ) ) {
                    HMDIA_Registration_OTP::mark_completion( $token, $two_factor );
                    HMDIA_Registration_OTP::delete_flow( $token );
                    wp_send_json_success( $two_factor );
                }
            }
            $this->complete_login( $user, ! empty( $flow['remember'] ), false, $primary_method, $reference );
            $popup_origin = $this->local_auth_url( $flow['popup_origin'] ?? '' );
            $response = $this->login_success_response( __( 'Verification successful. You are signed in.', 'hmdia-login-registration' ), $requested_redirect, $auth_context, $popup_origin );
            if ( $is_sms ) {
                HMDIA_Registration_OTP::mark_completion( $token, $response );
            } else {
                HMDIA_Registration_OTP::mark_completion(
                    $token,
                    array(
                        'response'   => $response,
                        'user_id'    => (int) $user->ID,
                        'nonce_hash' => hash( 'sha256', $nonce ),
                    ),
                    true
                );
            }
            HMDIA_Registration_OTP::delete_flow( $token );
            wp_send_json_success( $response );
        }

        HMDIA_Registration_OTP::delete_flow( $token );
        wp_send_json_error( array( 'message' => __( 'Invalid verification request.', 'hmdia-login-registration' ) ) );
    }

    public function ajax_verify_status() {
        $nonce = HMDIA_Registration_Security::nonce_value( 'nonce', true );
        $nonce_valid = false !== wp_verify_nonce( $nonce, 'sav_frontend' );
        $token = HMDIA_Registration_Security::post_token( 'flow_token' );
        $current_user_id = get_current_user_id();
        $email_login = $token && ( $nonce_valid || $current_user_id )
            ? HMDIA_Registration_OTP::get_completion( $token, true )
            : false;
        $matching_session = is_array( $email_login ) && $current_user_id > 0 && $current_user_id === $email_login['user_id'];

        // A delivered login cookie changes WordPress's nonce context. Only a matching
        // session may recover this completed response using its original verified nonce.
        if ( ! $nonce_valid && ( ! $matching_session || ! hash_equals( $email_login['nonce_hash'], hash( 'sha256', $nonce ) ) ) ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        $this->validate_request_fields();
        if ( ! $token ) {
            wp_send_json_error( array( 'message' => __( 'This verification request is no longer valid. Please start again.', 'hmdia-login-registration' ), 'code' => 'invalid_flow' ) );
        }

        if ( is_array( $email_login ) ) {
            if ( ! $matching_session ) {
                wp_send_json_error(
                    array(
                        'message' => __( 'Sign-in was interrupted. Request a new code.', 'hmdia-login-registration' ),
                        'code'    => 'email_code_restart_required',
                    )
                );
            }
            wp_send_json_success( array( 'completed' => true, 'response' => $email_login['response'] ) );
        }

        $completed = HMDIA_Registration_OTP::get_completion( $token );
        if ( is_array( $completed ) ) {
            wp_send_json_success( array( 'completed' => true, 'response' => $completed ) );
        }

        if ( HMDIA_Registration_OTP::get_flow( $token ) ) {
            wp_send_json_success( array( 'completed' => false, 'retry' => true ) );
        }

        wp_send_json_error( array( 'message' => __( 'This verification session has expired. Please start again.', 'hmdia-login-registration' ), 'code' => 'invalid_flow' ) );
    }

    public function ajax_resend_link() {
        if ( ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        $this->validate_request_fields();
        $handle = HMDIA_Registration_Security::post_token( 'flow_token', 48, 48 );
        $this->rate_limit( 'resend', $handle );
        $result = HMDIA_Registration_Verification_Links::resend( $handle, $this->registration_magic_landing_url() );
        if ( is_wp_error( $result ) ) {
            $error = array( 'code' => $result->get_error_code(), 'message' => $result->get_error_message() );
            if ( 'cooldown' === $error['code'] ) {
                $error['resend_after'] = absint( $result->get_error_data() );
            } elseif ( 'sav_delivery_limited' === $error['code'] ) {
                $error['retry_after'] = absint( $result->get_error_data()['retry_after'] ?? 0 );
            }
            wp_send_json_error( $error );
        }
        wp_send_json_success( array(
            'message'      => __( 'We sent a new verification link. Use the latest email to verify your address.', 'hmdia-login-registration' ),
            'resend_after' => $result['resend_after'],
        ) );
    }

    public function ajax_resend_code() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        $this->validate_request_fields();
        $token = HMDIA_Registration_Security::post_token( 'flow_token' );
        $this->rate_limit( 'resend', $token );
        $flow = HMDIA_Registration_OTP::get_flow( $token );
        if ( is_array( $flow ) && ! empty( $flow['public_channel'] ) ) {
            $sent = HMDIA_Registration_OTP::send_code( $token, false );
            if ( is_wp_error( $sent ) && 'cooldown' === $sent->get_error_code() ) {
                wp_send_json_error( array( 'message' => $sent->get_error_message() ) );
            }
            // A failed resend leaves any previously delivered code valid.
            wp_send_json_success( array( 'message' => __( 'If the account exists, a new verification code will be sent.', 'hmdia-login-registration' ) ) );
        }
        $sent = HMDIA_Registration_OTP::send_code( $token, false );
        if ( is_wp_error( $sent ) ) {
            wp_send_json_error( array( 'message' => $sent->get_error_message() ) );
        }
        $sms_flow = is_array( $flow ) && isset( $flow['purpose'] ) && in_array( $flow['purpose'], array( 'registration_pending_sms', 'login_sms' ), true );
        wp_send_json_success( array( 'message' => $sms_flow ? __( 'A new SMS OTP was sent.', 'hmdia-login-registration' ) : __( 'A new Email OTP was sent.', 'hmdia-login-registration' ) ) );
    }

    public function ajax_reset_request() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        $this->validate_request_fields();
        if ( HMDIA_Registration_Settings::get( 'passwordless_enabled' ) ) {
            wp_send_json_error( array( 'message' => __( 'Password reset is unavailable while passwordless authentication is enabled.', 'hmdia-login-registration' ) ) );
        }
        $login = trim( (string) HMDIA_Registration_Security::post_scalar( 'login', 320 ) );
        $this->rate_limit( 'reset', $login );
        $captcha = $this->verify_captcha( 'reset' );
        if ( is_wp_error( $captcha ) ) {
            wp_send_json_error( array( 'message' => $captcha->get_error_message() ) );
        }
        $generic = __( 'If an account matches that information, a password reset link has been sent.', 'hmdia-login-registration' );

        $user = $this->user_from_login_or_email( $login );
        if ( $user instanceof WP_User ) {
            $errors = new WP_Error();
            // Preserve the native gates without allowing a different account to
            // replace the exact username-first match selected for this request.
            $candidate = apply_filters( 'lostpassword_user_data', $user, $errors );
            do_action( 'lostpassword_post', $errors, $candidate );
            $errors = apply_filters( 'lostpassword_errors', $errors, $candidate );
            if ( $candidate instanceof WP_User && $candidate->ID === $user->ID
                && $errors instanceof WP_Error && ! $errors->has_errors()
                && apply_filters( 'send_retrieve_password_email', true, $user->user_login, $user )
                && HMDIA_Registration_Mailer::can_send_password_reset( $user->user_email )
                && ! is_wp_error( HMDIA_Registration_Delivery_Limiter::allow( 'email', $user->user_email ) ) ) {
                $this->send_public_password_reset( $user, $this->public_reset_form_url(), HMDIA_Registration_Email_Language::gtranslate_form_locale() );
            }
        }
        wp_send_json_success( array( 'message' => $generic ) );
    }

    private function send_public_password_reset( WP_User $user, $base, $gtranslate_locale ) {
        HMDIA_Registration_Security::with_lock( 'password_reset|' . $user->ID, static function () use ( $user, $base, $gtranslate_locale ) {
            clean_user_cache( $user );
            $current = get_user_by( 'id', $user->ID );
            if ( ! $current instanceof WP_User || $current->user_email !== $user->user_email
                || ! HMDIA_Registration_Mailer::can_send_password_reset( $current->user_email ) ) {
                return;
            }

            $previous_key = (string) $current->user_activation_key;
            $key = get_password_reset_key( $current );
            if ( is_wp_error( $key ) ) {
                return;
            }
            $issued = check_password_reset_key( $key, $current->user_login );
            if ( ! $issued instanceof WP_User || $issued->ID !== $current->ID ) {
                return;
            }

            $args = $base ? array( 'hmdia_registration_reset' => '1' ) : array( 'action' => 'rp' );
            $args['key'] = $key;
            $args['login'] = rawurlencode( $issued->user_login );
            $reset_url = add_query_arg( $args, $base ?: network_site_url( 'wp-login.php', 'login' ) );
            $sent = $issued->user_email === $current->user_email && $issued->user_pass === $current->user_pass
                && HMDIA_Registration_Mailer::send(
                    $issued->user_email,
                    'reset',
                    HMDIA_Registration_Mailer::user_vars( $issued, array(
                        'reset_url'          => $reset_url,
                        'gtranslate_fr_email' => $gtranslate_locale,
                    ) )
                );
            if ( ! $sent ) {
                global $wpdb;
                // Only restore the previous key while this request's key and account details are still current.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare and restore atomically, then clear the user cache.
                $wpdb->query( $wpdb->prepare( 'UPDATE %i SET user_activation_key = %s WHERE ID = %d AND BINARY user_activation_key = BINARY %s AND BINARY user_pass = BINARY %s AND BINARY user_email = BINARY %s', $wpdb->users, $previous_key, $issued->ID, $issued->user_activation_key, $current->user_pass, $current->user_email ) );
                clean_user_cache( $issued );
            }
        } );
    }

    public function ajax_reset_submit() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_frontend' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        $this->validate_request_fields();
        if ( HMDIA_Registration_Settings::get( 'passwordless_enabled' ) ) {
            $this->clear_password_reset_session();
            wp_send_json_error( array( 'message' => __( 'Password reset is unavailable while passwordless authentication is enabled.', 'hmdia-login-registration' ) ) );
        }
        $session  = $this->password_reset_session();
        $key      = is_array( $session ) ? sanitize_text_field( $session['key'] ) : '';
        $login    = is_array( $session ) && isset( $session['login'] ) && is_string( $session['login'] ) && strlen( $session['login'] ) <= 190 ? $session['login'] : '';
        $password = HMDIA_Registration_Security::post_password( 'password' );
        $confirm  = HMDIA_Registration_Security::post_password( 'password_confirm' );
        $this->rate_limit( 'reset-submit', $login . '|' . $this->password_reset_cookie_name() );

        if ( ! $session ) {
            wp_send_json_error( array( 'message' => __( 'This password reset link is invalid or has expired.', 'hmdia-login-registration' ) ) );
        }

        $password_policy = class_exists( 'HMDIA_Registration_Password_Policy' ) ? HMDIA_Registration_Password_Policy::validate( $password ) : ( strlen( $password ) >= 8 ? true : new WP_Error( 'sav_password_length', __( 'Use a password with at least 8 characters.', 'hmdia-login-registration' ) ) );
        if ( is_wp_error( $password_policy ) ) {
            wp_send_json_error( array( 'message' => $password_policy->get_error_message() ) );
        }
        if ( ! hash_equals( $password, $confirm ) ) {
            wp_send_json_error( array( 'message' => __( 'Passwords do not match.', 'hmdia-login-registration' ) ) );
        }
        $invalid = new WP_Error( 'invalid_key', __( 'This password reset link is invalid or has expired.', 'hmdia-login-registration' ) );
        $target = get_user_by( 'login', $login );
        $user = $target instanceof WP_User ? HMDIA_Registration_Security::with_lock(
            'password_reset|' . $target->ID,
            static function () use ( $target, $key, $login, $password, $invalid ) {
                clean_user_cache( $target );
                $user = check_password_reset_key( $key, $login );
                if ( ! ( $user instanceof WP_User ) || $user->ID !== $target->ID ) {
                    return $invalid;
                }
                $errors = new WP_Error();
                do_action( 'validate_password_reset', $errors, $user );
                if ( $errors->has_errors() ) {
                    return $errors;
                }
                reset_password( $user, $password );
                clean_user_cache( $user );
                $fresh = get_user_by( 'id', $user->ID );
                if ( ! ( $fresh instanceof WP_User ) || ! wp_check_password( $password, $fresh->user_pass, $fresh->ID ) || ! is_wp_error( check_password_reset_key( $key, $login ) ) ) {
                    return new WP_Error( 'hmdia_password_reset_failed', __( 'The new password could not be saved. Please try again.', 'hmdia-login-registration' ) );
                }
                delete_user_meta( $fresh->ID, 'hmdia_registration_passwordless_account' );
                return $fresh;
            }
        ) : $invalid;
        if ( is_wp_error( $user ) ) {
            if ( 'invalid_key' === $user->get_error_code() ) {
                $this->clear_password_reset_session();
            }
            wp_send_json_error( array( 'message' => $user->get_error_message() ) );
        }
        if ( class_exists( 'HMDIA_Registration_Mailer' ) && is_email( $user->user_email ) ) {
            HMDIA_Registration_Mailer::send( $user->user_email, 'password_changed', HMDIA_Registration_Mailer::user_vars( $user ) );
        }
        $this->clear_password_reset_session();
        wp_send_json_success( array( 'message' => __( 'Your password has been updated. You can now sign in.', 'hmdia-login-registration' ), 'reset_done' => true ) );
    }

    private function complete_registration( WP_User $user, $registration_password = null, $captcha_scope = 'registration' ) {
        do_action( 'hmdia_before_registration_complete', $user );
        if ( class_exists( 'HMDIA_Registration_Registration_Access' ) && HMDIA_Registration_Registration_Access::is_pending( $user->ID ) ) {
            do_action( 'hmdia_registration_pending_approval', $user );
            return false;
        }
        HMDIA_Registration_Mailer::send_user_registration( $user );
        HMDIA_Registration_Mailer::notify_admin_registration( $user, $this->registration_notification_methods[ $user->ID ] ?? '' );
        if ( isset( $this->woo_customer_registrations[ $user->ID ] ) && ! apply_filters( 'woocommerce_registration_auth_new_customer', true, $user->ID ) ) {
            return new WP_Error( 'hmdia_registration_login_rejected', __( 'Please sign in to your new account.', 'hmdia-login-registration' ) );
        }
        if ( null !== $registration_password ) {
            // Keep the server-selected registration scope so a security challenge
            // can reuse this request's verified CAPTCHA. All policy rules and
            // WordPress password/cookie vetoes still apply to automatic sign-in.
            if ( class_exists( 'HMDIA_Registration_Login_Security' ) && HMDIA_Registration_Login_Security::available() ) {
                $security = HMDIA_Registration_Login_Security::check_registration( $user->user_login, $captcha_scope );
                if ( is_wp_error( $security ) ) {
                    return $security;
                }
            }
            // Immediate registration can run WordPress's password checks.
            // Delayed OTP/Magic registration stores only a password hash.
            $authenticated = wp_authenticate( $user->user_login, $registration_password );
            $auth_result = ( $authenticated instanceof WP_User && $authenticated->ID === $user->ID )
                ? $this->set_auth( $user, true, true, true )
                : new WP_Error( 'hmdia_registration_login_rejected', __( 'Sign-in was blocked by the site security checks. Please use another sign-in method or contact the site administrator.', 'hmdia-login-registration' ) );
        } else {
            $auth_result = $this->set_auth( $user, true, false, true );
        }
        if ( is_wp_error( $auth_result ) ) {
            return $auth_result;
        }
        set_transient( HMDIA_Registration_Account::WELCOME . $user->ID, 1, 10 * MINUTE_IN_SECONDS );
        do_action( 'hmdia_registration_completed', $user );
        return true;
    }

    /** Report the completed registration without implying a session was created. */
    private function send_registration_login_blocked_error( $account_created = true ) {
        $message = $account_created
            ? __( 'Your account was created, but sign-in was blocked by the site security checks. Please sign in using another allowed method or contact the site administrator.', 'hmdia-login-registration' )
            : __( 'Your email was verified, but sign-in was blocked by the site security checks. Please sign in using another allowed method or contact the site administrator.', 'hmdia-login-registration' );
        wp_send_json_error( array(
            'message'         => $message,
            'code'            => 'hmdia_registration_login_rejected',
            'signed_in'       => false,
            'account_created' => (bool) $account_created,
        ), 403 );
    }

    private function registration_completion_response( $message, $ready, $return_url, $auth_context ) {
        $redirect = $ready ? $this->redirect_url( 'registration', $return_url, $auth_context ) : $this->pending_approval_redirect();
        $response = array( 'message' => $message, 'redirect' => $redirect );
        if ( ! $ready && ! $redirect ) {
            $response['approval_pending'] = true;
        }
        return $response;
    }

    private function pending_approval_redirect( $source_page = 0 ) {
        $registration = HMDIA_Registration_Settings::auth_page_url( 'registration' );
        if ( ! $registration && $source_page ) {
            $registration = $this->published_auth_form_url( $source_page, array( 'hmdia_registration_register' ) );
        }
        return $registration ? add_query_arg( 'hmdia_registration_approval_pending', '1', $registration ) : '';
    }

    private function registration_access_login_error( WP_User $user ) {
        return class_exists( 'HMDIA_Registration_Registration_Access' ) ? HMDIA_Registration_Registration_Access::authentication_error( $user ) : null;
    }

    private function primary_two_factor_response( WP_User $user, $remember, $return_url, $auth_context, $method, $popup_origin, $reference ) {
        $provider = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        if ( ! defined( $provider . '::PRIMARY_LOGIN_PROOF_API_VERSION' ) ) {
            return $provider::should_require_2fa( $user )
                ? new WP_Error( 'hmdia_registration_primary_provider_update', __( 'This sign-in method requires the matching HMDIA Pro build. Choose another method or contact the site administrator.', 'hmdia-login-registration' ) )
                : false;
        }
        return $provider::two_factor_response( $user, $remember, $return_url, $auth_context, $method, $popup_origin, $reference );
    }

    private function complete_login( WP_User $user, $remember, $password_authenticated = false, $verified_method = '', $primary_reference = '' ) {
        $this->set_auth( $user, $remember, $password_authenticated, false, $password_authenticated ? 'password' : $verified_method, $primary_reference );
        do_action( 'hmdia_login_completed', $user, (bool) $remember, $password_authenticated ? 'password' : $verified_method );
    }

    /** Run WordPress login vetoes after proof of the chosen credential. */
    private function verified_identity_authentication_error( WP_User $user ) {
        $denied = new WP_Error( 'hmdia_registration_login_rejected', __( 'Sign-in was blocked by the site security checks. Please use another sign-in method or contact the site administrator.', 'hmdia-login-registration' ) );
        // Supplying the verified user prevents Core's password callbacks from
        // treating an empty password as a primary factor. Other authenticate
        // filters can still reject this identity. The second filter normally
        // runs inside Core's password callback; run it after OTP or Magic proof.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Call WordPress's authentication filter by its documented name so installed security plugins can veto sign-in.
        $checked = apply_filters( 'authenticate', $user, $user->user_login, '' );
        if ( ! ( $checked instanceof WP_User ) || $checked->ID !== $user->ID ) {
            return $denied;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Call WordPress's user-authentication filter by its documented name after passwordless proof.
        $checked = apply_filters( 'wp_authenticate_user', $checked, '' );
        if ( ! ( $checked instanceof WP_User ) || $checked->ID !== $user->ID ) {
            return $denied;
        }
        return null;
    }

    private function set_auth( WP_User $user, $remember, $password_authenticated = false, $registration_auto_login = false, $verified_method = '', $primary_reference = '' ) {
        $fresh = get_user_by( 'id', $user->ID );
        $error = null;
        if ( ! ( $fresh instanceof WP_User ) || ! $fresh->exists() || ( is_multisite() && ( ! empty( $fresh->spam ) || ! empty( $fresh->deleted ) ) ) ) {
            $error = new WP_Error( 'hmdia_registration_account_unavailable', __( 'This account is not available for sign-in.', 'hmdia-login-registration' ) );
        } else {
            $error = $this->registration_access_login_error( $fresh );
        }
        if ( is_wp_error( $error ) ) {
            if ( wp_doing_ajax() || 'POST' === HMDIA_Registration_Security::request_method() ) {
                wp_send_json_error( array( 'message' => $error->get_error_message(), 'code' => $error->get_error_code() ), 403 );
            }
            wp_die( esc_html( $error->get_error_message() ), '', array( 'response' => 403 ) );
        }
        $user = $fresh;
        if ( ! $password_authenticated ) {
            $error = $this->verified_identity_authentication_error( $user );
            if ( is_wp_error( $error ) ) {
                // The account has already been created and registration mail sent.
                // Let its caller report that fact without claiming a login succeeded.
                if ( $registration_auto_login ) {
                    return $error;
                }
                if ( wp_doing_ajax() || 'POST' === HMDIA_Registration_Security::request_method() ) {
                    wp_send_json_error( array( 'message' => $error->get_error_message(), 'code' => $error->get_error_code() ), 403 );
                }
                wp_die( esc_html( $error->get_error_message() ), '', array( 'response' => 403 ) );
            }
        }
        if ( ! $registration_auto_login ) {
            do_action( 'hmdia_before_login_complete', $user, (bool) $remember );
        }
        if ( ! HMDIA_Registration_OTP::primary_login_proof_is_current( $user->ID, $verified_method, $primary_reference ) ) {
            $message = __( 'This sign-in request has expired. Start sign-in again.', 'hmdia-login-registration' );
            if ( wp_doing_ajax() || ( 'POST' === HMDIA_Registration_Security::request_method() && 'magic_link' !== $verified_method ) ) {
                wp_send_json_error( array( 'message' => $message, 'code' => 'expired_code' ), 403 );
            }
            wp_die( esc_html( $message ), '', array( 'response' => 403 ) );
        }
        // Establish the local WordPress session only after the native password or
        // purpose-bound passwordless credential (and any required 2FA) succeeds.
        // Observe Core's final cookie decision so a security plugin can prevent
        // sign-in without this request reporting a session that was never sent.
        $cookie_allowed = null;
        $new_token = '';
        $observe_cookie = static function ( $send, $expire = 0, $expiration = 0, $user_id = 0, $scheme = '', $token = '' ) use ( &$cookie_allowed, &$new_token, $user ) {
            if ( func_num_args() < 6 ) {
                return $send;
            }
            if ( (int) $user_id === $user->ID && $expiration > 0 ) {
                $cookie_allowed = (bool) $send;
                $new_token = is_string( $token ) ? $token : '';
            }
            return $send;
        };
        wp_clear_auth_cookie();
        wp_set_current_user( $user->ID );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Observe WordPress's documented cookie filter instead of invoking it twice or replacing Core session logic.
        add_filter( 'send_auth_cookies', $observe_cookie, PHP_INT_MAX, 6 );
        try {
            wp_set_auth_cookie( $user->ID, (bool) $remember, is_ssl() );
        } finally {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Remove the short-lived observer after Core's cookie decision.
            remove_filter( 'send_auth_cookies', $observe_cookie, PHP_INT_MAX );
        }
        if ( true !== $cookie_allowed ) {
            if ( '' !== $new_token ) {
                WP_Session_Tokens::get_instance( $user->ID )->destroy( $new_token );
            }
            wp_set_current_user( 0 );
            $error = new WP_Error( 'hmdia_registration_auth_cookie_rejected', __( 'Sign-in was blocked by the site security checks. Please use another sign-in method or contact the site administrator.', 'hmdia-login-registration' ) );
            if ( $registration_auto_login ) {
                return $error;
            }
            if ( wp_doing_ajax() || 'POST' === HMDIA_Registration_Security::request_method() ) {
                wp_send_json_error( array( 'message' => $error->get_error_message(), 'code' => $error->get_error_code() ), 403 );
            }
            wp_die( esc_html( $error->get_error_message() ), '', array( 'response' => 403 ) );
        }
        // Use Core session APIs and emit Core's wp_login hook for compatibility.
        if ( in_array( $verified_method, array( 'password', 'email_code', 'sms_code', 'magic_link' ), true ) ) {
            // The optional method is supplied by the completed server-side proof,
            // after all account, security and cookie checks have succeeded.
            do_action( 'wp_login', $user->user_login, $user, $verified_method ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented native WordPress login hook.
        } else {
            do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented native WordPress login hook.
        }
    }

    /** An explicit form marker may change navigation only after authentication. */
    private function popup_login_origin_from_request() {

        if ( empty( $this->request_fields['sav_popup_login'] ) ) {
            return '';
        }

        $origin = $this->request_fields['current_url'] ?? '';
        return $this->local_auth_url( $origin );
    }

    /** Verify the narrow popup-rendering marker without trusting URL/referrer state. */
    private function popup_surface_from_request( $expected ) {
        $surface = $this->request_fields['sav_popup_form'] ?? '';
        $nonce = $this->request_fields['sav_popup_form_nonce'] ?? '';
        return $surface === sanitize_key( (string) $expected ) && $nonce && wp_verify_nonce( $nonce, 'sav_popup_form' );
    }

    private function login_success_response( $message, $requested = '', $auth_context = '', $popup_origin = '' ) {
        if ( $popup_origin ) {
            $popup = HMDIA_Registration_Settings::popup_login_redirect_result( $popup_origin );
            if ( ! empty( $popup['handled'] ) ) {
                return array(
                    'message'             => $message,
                    'redirect'            => ! empty( $popup['url'] ) ? (string) $popup['url'] : '',
                    'popup_authenticated' => true,
                    'popup_stay'          => ! empty( $popup['stay'] ),
                );
            }
        }
        return array( 'message' => $message, 'redirect' => $this->redirect_url( 'login', $requested, $auth_context ) );
    }

    private function redirect_url( $type, $requested = '', $auth_context = '' ) {
        $auth_context = class_exists( 'HMDIA_Registration_WooCommerce' ) ? HMDIA_Registration_WooCommerce::sanitize_context( $auth_context ) : '';
        if ( in_array( $type, array( 'login', 'registration' ), true ) && class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) ) {
            $current_user = wp_get_current_user();
            if ( $current_user instanceof WP_User && $current_user->exists() && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_must_enroll( $current_user ) ) {
                return HMDIA_Registration_Features::pro_class( 'strong-auth' )::enrollment_url( $current_user );
            }
        }
        if ( $auth_context && $requested ) {
            return wp_validate_redirect( $requested, home_url( '/' ) );
        }
        if ( 'registration' === $type && ! $auth_context ) {
            $form_redirect = HMDIA_Registration_Forms::record( HMDIA_Registration_Forms::active() )['redirect'] ?? '';
            $destination = wp_validate_redirect( $form_redirect, '' );
            if ( $destination ) { return $destination; }
        }
        if ( in_array( $type, array( 'login', 'registration' ), true ) ) {
            $user = wp_get_current_user();
            if ( $user instanceof WP_User && $user->exists() ) {
                $role_redirect = 'registration' === $type
                    ? HMDIA_Registration_Settings::registration_role_redirect_destination_url( $user, $requested )
                    : HMDIA_Registration_Settings::role_redirect_destination_url( $user, $requested );
                if ( $role_redirect ) {
                    return $role_redirect;
                }
                if ( 'login' === $type ) {
                    $administrator_redirect = HMDIA_Registration_Settings::administrator_login_redirect( $user, $requested );
                    if ( $administrator_redirect ) {
                        return $administrator_redirect;
                    }
                }
            }
        }
        if ( 'login' === $type && $requested && HMDIA_Registration_Settings::is_wordpress_admin_destination( $requested ) ) {
            return wp_validate_redirect( $requested, admin_url() );
        }

        if ( 'login' === $type && $requested && class_exists( 'HMDIA_Registration_Account' ) ) {
            $account_url = HMDIA_Registration_Account::page_url();
            if ( $account_url && untrailingslashit( $account_url ) === untrailingslashit( wp_validate_redirect( $requested, '' ) ) ) {
                return $account_url;
            }
        }

        $key = 'registration' === $type ? 'redirect_after_registration' : 'redirect_after_login';
        $configured = HMDIA_Registration_Settings::redirect_destination_url( $key, $requested );
        if ( $configured ) {
            return (string) apply_filters( 'hmdia_auth_redirect', $configured, $type, $requested, $auth_context );
        }
        if ( $requested && in_array( $type, array( 'login', 'registration' ), true ) ) {
            return (string) apply_filters( 'hmdia_auth_redirect', wp_validate_redirect( $requested, '' ), $type, $requested, $auth_context );
        }
        return (string) apply_filters( 'hmdia_auth_redirect', home_url( '/' ), $type, $requested, $auth_context );
    }
}
