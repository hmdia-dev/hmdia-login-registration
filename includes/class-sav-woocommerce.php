<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Minimal WooCommerce compatibility layer.
 *
 * WooCommerce authentication remains native. The only native form
 * integration is optional spam protection for My Account Registration, Login,
 * and Password reset. The optional popup is a standalone overlay that renders
 * the configured Registration/Login forms on explicitly selected WordPress pages.
 */
class HMDIA_Registration_WooCommerce {
    const CONTEXT_MYACCOUNT = 'woo_myaccount';

    private $frontend;

    public function __construct( HMDIA_Registration_Frontend $frontend ) {
        $this->frontend = $frontend;

        add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ), 30 );

        add_action( 'woocommerce_login_form', array( $this, 'render_native_login_captcha' ), 30 );
        add_action( 'woocommerce_register_form', array( $this, 'render_native_registration_captcha' ), 30 );
        add_action( 'woocommerce_lostpassword_form', array( $this, 'render_native_reset_captcha' ), 30 );
        add_filter( 'woocommerce_process_login_errors', array( $this, 'verify_native_login_captcha' ), 5, 3 );
        add_action( 'woocommerce_save_account_details_errors', array( $this, 'protect_two_factor_email' ), 10, 2 );
        add_filter( 'woocommerce_registration_errors', array( $this, 'verify_native_registration_captcha' ), 5, 3 );
        add_action( 'lostpassword_post', array( $this, 'verify_native_reset_captcha' ), 5, 2 );

        add_action( 'wp_footer', array( $this, 'render_popup' ), 40 );
    }

    public static function is_active() {
        return class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' );
    }

    public static function sanitize_context( $context ) {
        $context = sanitize_key( (string) $context );
        return self::CONTEXT_MYACCOUNT === $context ? $context : '';
    }

    // Backward-compatible no-op for requests created by older versions. The integration
    // no longer injects alternate authentication methods into WooCommerce forms.
    public static function integration_enabled( $feature, $context ) {
        return false;
    }

    public static function feature_enabled_for_form( $feature, $context, $form_type ) {
        return false;
    }

    public static function native_captcha_scope( $context = self::CONTEXT_MYACCOUNT, $form_type = 'login' ) {
        $form_type = in_array( $form_type, array( 'registration', 'login', 'reset' ), true ) ? $form_type : 'login';
        return 'woo_native_myaccount_' . $form_type;
    }

    private function request_is_myaccount() {
        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            return true;
        }
        if ( function_exists( 'wc_get_page_permalink' ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parse only the request path for comparison with the WooCommerce account path; no output or persistence of the raw URI.
            $request_uri  = HMDIA_Registration_Security::request_uri();
            $request_path = untrailingslashit( (string) wp_parse_url( $request_uri, PHP_URL_PATH ) );
            $account_path = untrailingslashit( (string) wp_parse_url( wc_get_page_permalink( 'myaccount' ), PHP_URL_PATH ) );
            return $request_path && $account_path && ( $request_path === $account_path || 0 === strpos( $request_path, $account_path . '/' ) );
        }
        return false;
    }

    private function posted_native_scope( $form_type ) {
        HMDIA_Registration_Security::require_post_shape( array( 'sav_woo_captcha_scope', 'sav_woo_captcha_scope_nonce' ) );
        $scope    = isset( $_POST['sav_woo_captcha_scope'] ) ? sanitize_key( wp_unslash( $_POST['sav_woo_captcha_scope'] ) ) : '';
        $nonce    = HMDIA_Registration_Security::nonce_value( 'sav_woo_captcha_scope_nonce' );
        $expected = self::native_captcha_scope( self::CONTEXT_MYACCOUNT, $form_type );
        if ( $scope !== $expected ) {
            return '';
        }
        if ( '' === $nonce ) {
            return '';
        }
        if ( ! wp_verify_nonce( $nonce, 'sav_woo_captcha_scope_' . $expected ) ) {
            return '';
        }
        return $scope;
    }

    private function popup_url_matches() {
        return is_page() && self::guest_popup_enabled_on_page( get_queried_object_id() );
    }

    public static function guest_popup_enabled_on_page( $page_id ) {
        if ( is_user_logged_in() || ! HMDIA_Registration_Settings::get( 'woo_popup_enabled' ) ) {
            return false;
        }

        $selected = array_values( array_filter( array_map( 'absint', (array) HMDIA_Registration_Settings::get( 'woo_popup_pages' ) ) ) );
        return in_array( absint( $page_id ), $selected, true );
    }

    public function maybe_enqueue_assets() {
        $captcha_enabled = HMDIA_Registration_Settings::get( 'captcha_woo_registration' )
            || HMDIA_Registration_Settings::get( 'captcha_woo_login' )
            || HMDIA_Registration_Settings::get( 'captcha_woo_reset' );
        $needs_captcha = self::is_active() && $captcha_enabled && $this->request_is_myaccount();
        $popup_matches = $this->popup_url_matches();
        if ( $needs_captcha || $popup_matches ) {
            $this->frontend->enqueue_external_assets();
        }
        if ( $popup_matches && 'tabs' === HMDIA_Registration_Settings::get( 'woo_popup_form_mode' ) ) {
            HMDIA_Registration_Frontend::enqueue_auth_tabs_assets();
        }
    }

    public function render_native_login_captcha() {
        if ( ! HMDIA_Registration_Settings::get( 'captcha_woo_login' ) ) {
            return;
        }
        $this->frontend->enqueue_external_assets();
        echo wp_kses( $this->frontend->integration_captcha_widget( self::native_captcha_scope( self::CONTEXT_MYACCOUNT, 'login' ) ), HMDIA_Registration_Security::allowed_ui_html() );
    }

    public function render_native_registration_captcha() {
        if ( ! HMDIA_Registration_Settings::get( 'captcha_woo_registration' ) ) {
            return;
        }
        echo wp_kses( $this->frontend->integration_captcha_widget( self::native_captcha_scope( self::CONTEXT_MYACCOUNT, 'registration' ) ), HMDIA_Registration_Security::allowed_ui_html() );
    }

    public function render_native_reset_captcha() {
        if ( ! HMDIA_Registration_Settings::get( 'captcha_woo_reset' ) ) {
            return;
        }
        echo wp_kses( $this->frontend->integration_captcha_widget( self::native_captcha_scope( self::CONTEXT_MYACCOUNT, 'reset' ) ), HMDIA_Registration_Security::allowed_ui_html() );
    }

    private function add_captcha_error( $errors, $scope, $setting_key ) {
        if ( ! HMDIA_Registration_Settings::get( $setting_key ) ) {
            return $errors;
        }
        if ( ! ( $errors instanceof WP_Error ) ) {
            $errors = new WP_Error();
        }
        $result = $this->frontend->verify_integration_captcha( $scope );
        if ( is_wp_error( $result ) ) {
            $errors->add( 'sav_woo_captcha', $result->get_error_message() );
        }
        return $errors;
    }

    public function verify_native_login_captcha( $errors, $username = '', $password = '' ) {
        if ( 'POST' !== HMDIA_Registration_Security::request_method() ) {
            return $errors;
        }
        // WooCommerce processes its login form independently of the page route.
        return $this->add_captcha_error( $errors, self::native_captcha_scope( self::CONTEXT_MYACCOUNT, 'login' ), 'captcha_woo_login' );
    }

    public function protect_two_factor_email( $errors, $proposed ) {
        if ( ! ( $errors instanceof WP_Error ) || ! is_object( $proposed ) || ! isset( $proposed->ID, $proposed->user_email ) ) {
            return;
        }
        $user = wp_get_current_user();
        if ( ! $user->exists() || $user->ID !== (int) $proposed->ID || 0 === strcasecmp( $user->user_email, (string) $proposed->user_email ) ) {
            return;
        }
        $factor = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        if ( '1' === (string) get_user_meta( $user->ID, 'sav_2fa_email_enabled', true )
            || ( is_callable( array( $factor, 'user_must_enroll' ) ) && $factor::user_must_enroll( $user ) ) ) {
            $errors->add(
                'hmdia_verified_email_change_required',
                __( 'Change your email through the HMDIA Account profile so you can verify your new address.', 'hmdia-login-registration' )
            );
        }
    }

    public function verify_native_registration_captcha( $errors, $username = '', $email = '' ) {
        if ( wp_doing_ajax() ) {
            $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( 0 === strpos( $action, 'sav_' ) ) {
                return $errors;
            }
        }
        $scope = $this->posted_native_scope( 'registration' );
        if ( ! $scope && ! $this->request_is_myaccount() ) {
            return $errors;
        }
        if ( ! $scope ) {
            $scope = self::native_captcha_scope( self::CONTEXT_MYACCOUNT, 'registration' );
        }
        return $this->add_captcha_error( $errors, $scope, 'captcha_woo_registration' );
    }

    public function verify_native_reset_captcha( $errors, $user_data = null ) {
        if ( ! HMDIA_Registration_Settings::get( 'captcha_woo_reset' ) || 'POST' !== HMDIA_Registration_Security::request_method() ) {
            return;
        }

        // lostpassword_post also fires for WordPress core. Restrict this handler
        // to WooCommerce's native lost-password submission.
        if ( empty( $_POST['wc_reset_password'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }

        $scope = $this->posted_native_scope( 'reset' );
        if ( ! $scope ) {
            $scope = self::native_captcha_scope( self::CONTEXT_MYACCOUNT, 'reset' );
        }
        $this->add_captcha_error( $errors, $scope, 'captcha_woo_reset' );
    }

    public function render_popup() {
        if ( ! $this->popup_url_matches() ) {
            return;
        }

        // These are the exact configured forms. No WooCommerce auth context is
        // passed, so every Forms-tab option (including passwordless Passkey) applies.
        $form_mode = HMDIA_Registration_Settings::get( 'woo_popup_form_mode' );
        $form_mode = in_array( $form_mode, array( 'legacy', 'login', 'registration', 'tabs' ), true ) ? $form_mode : 'legacy';
        $default_tab = 'registration' === $form_mode ? 'registration' : 'login';
        if ( 'tabs' === $form_mode ) {
            $default_tab = 'registration' === HMDIA_Registration_Settings::get( 'woo_popup_default_tab' ) ? 'registration' : 'login';
            $combined_content = $this->frontend->render_auth_tabs( array( 'default_tab' => $default_tab ), true );
            $default_tab = HMDIA_Registration_Frontend::auth_initial_tab( $combined_content, $default_tab );
        } else {
            $login_content = $this->frontend->shortcode_login( array( 'popup' => 1 ) );
            $register_content = $this->frontend->shortcode_register( array( 'popup' => 1 ) );
            $default_tab = HMDIA_Registration_Frontend::auth_initial_tab( $login_content . $register_content, $default_tab );
        }
        $blur             = min( 30, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_blur' ) ) ) );
        $background_hex   = HMDIA_Registration_Security::sanitize_design_color( HMDIA_Registration_Settings::get( 'woo_popup_background' ) ) ?: '#0F172A';
        $background_opacity = min( 100, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_background_opacity' ) ) ) );
        $background_color = HMDIA_Registration_Security::design_color_with_opacity( $background_hex, $background_opacity / 100 );
        $locked           = (bool) HMDIA_Registration_Settings::get( 'woo_popup_force_open' );
        $button_enabled   = (bool) HMDIA_Registration_Settings::get( 'woo_popup_button_enabled' );
        $button_label     = sanitize_text_field( (string) HMDIA_Registration_Settings::display_text( 'woo_popup_button_label' ) );
        $button_url       = esc_url( (string) HMDIA_Registration_Settings::get( 'woo_popup_button_url' ) );
        if ( '' === $button_label ) {
            $button_label = __( 'Home page', 'hmdia-login-registration' );
        }
        if ( ! $button_url ) {
            $button_url = esc_url( home_url( '/' ) );
        }
        $button_background   = HMDIA_Registration_Security::sanitize_design_color( HMDIA_Registration_Settings::get( 'woo_popup_button_background' ) ) ?: '#4F46E5';
        $button_color        = HMDIA_Registration_Security::sanitize_design_color( HMDIA_Registration_Settings::get( 'woo_popup_button_color' ) ) ?: '#FFFFFF';
        $button_border_color = HMDIA_Registration_Security::sanitize_design_color( HMDIA_Registration_Settings::get( 'woo_popup_button_border_color' ) ) ?: '#D1D5DB';
        $button_font_size    = min( 32, max( 10, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_font_size' ) ) ) );
        $button_font_weight  = min( 900, max( 100, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_font_weight' ) ) ) );
        $button_border_width = min( 10, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_border_width' ) ) ) );
        $button_radius       = min( 40, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_radius' ) ) ) );
        $button_padding      = min( 40, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_padding' ) ) ) );
        $button_margin_top    = min( 80, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_margin_top' ) ) ) );
        $button_margin_right  = min( 80, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_margin_right' ) ) ) );
        $button_margin_bottom = min( 80, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_margin_bottom' ) ) ) );
        $button_margin_left   = min( 80, max( 0, absint( HMDIA_Registration_Settings::get( 'woo_popup_button_margin_left' ) ) ) );
        ?>
        <div class="ui-woo-popup" data-ui-woo-popup data-hmdia-popup-form-mode="<?php echo esc_attr( $form_mode ); ?>" data-hmdia-popup-default-tab="<?php echo esc_attr( $default_tab ); ?>" data-ui-popup-locked="<?php echo $locked ? '1' : '0'; ?>" hidden aria-hidden="true" style="--ui-woo-popup-blur:<?php echo esc_attr( $blur ); ?>px;--ui-woo-popup-bg:<?php echo esc_attr( $background_color ); ?>;">
            <div class="ui-woo-popup-backdrop"<?php echo $locked ? '' : ' data-ui-woo-popup-close'; ?>></div>
            <div class="ui-woo-popup-dialog" role="dialog" tabindex="-1" aria-modal="true" aria-label="<?php esc_attr_e( 'Sign in or register', 'hmdia-login-registration' ); ?>">
                <?php if ( ! $locked ) : ?><button type="button" class="ui-woo-popup-close" data-ui-woo-popup-close aria-label="<?php esc_attr_e( 'Close', 'hmdia-login-registration' ); ?>">×</button><?php endif; ?>
                <div class="ui-woo-popup-body" data-ui-woo-popup-body>
                    <?php if ( 'tabs' === $form_mode ) : ?>
                        <?php echo wp_kses( $combined_content, HMDIA_Registration_Security::allowed_ui_html() ); ?>
                    <?php else : ?>
                        <div class="ui-woo-popup-view<?php echo 'login' === $default_tab ? ' is-active' : ''; ?>" data-ui-woo-popup-view="login"<?php echo 'login' === $default_tab ? '' : ' hidden'; ?>><?php echo wp_kses( $login_content, HMDIA_Registration_Security::allowed_ui_html() ); ?></div>
                        <div class="ui-woo-popup-view<?php echo 'registration' === $default_tab ? ' is-active' : ''; ?>" data-ui-woo-popup-view="registration"<?php echo 'registration' === $default_tab ? '' : ' hidden'; ?>><?php echo wp_kses( $register_content, HMDIA_Registration_Security::allowed_ui_html() ); ?></div>
                    <?php endif; ?>
                </div>
                <?php if ( $button_enabled ) : ?>
                    <div class="ui-woo-popup-below-form-action" style="--ui-popup-action-margin-top:<?php echo esc_attr( $button_margin_top ); ?>px;--ui-popup-action-margin-right:<?php echo esc_attr( $button_margin_right ); ?>px;--ui-popup-action-margin-bottom:<?php echo esc_attr( $button_margin_bottom ); ?>px;--ui-popup-action-margin-left:<?php echo esc_attr( $button_margin_left ); ?>px;">
                        <a class="ui-woo-popup-below-form-button" href="<?php echo esc_url( $button_url ); ?>" style="--ui-popup-action-bg:<?php echo esc_attr( $button_background ); ?>;--ui-popup-action-color:<?php echo esc_attr( $button_color ); ?>;--ui-popup-action-font-size:<?php echo esc_attr( $button_font_size ); ?>px;--ui-popup-action-font-weight:<?php echo esc_attr( $button_font_weight ); ?>;--ui-popup-action-border-width:<?php echo esc_attr( $button_border_width ); ?>px;--ui-popup-action-border-color:<?php echo esc_attr( $button_border_color ); ?>;--ui-popup-action-radius:<?php echo esc_attr( $button_radius ); ?>px;--ui-popup-action-padding:<?php echo esc_attr( $button_padding ); ?>px;"><?php echo esc_html( $button_label ); ?></a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
