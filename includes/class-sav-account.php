<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Front-end account center for profile, password, strong authentication and sessions.
 */
class HMDIA_Registration_Account {
    /** Provider-owned Account navigation, settings and rendering contract. */
    const EXTENSION_API_VERSION = 1;
    const WELCOME = 'hmdia_registration_welcome_';
    private const LOGOUT_MARKER_COOKIE = 'hmdia_registration_account_logout';
    private static $assets_loaded = false;

    public function __construct() {
        add_action( 'init', array( $this, 'register_shortcode' ) );
        add_action( 'template_redirect', array( $this, 'redirect_logged_out_account' ), 2 );
        add_action( 'template_redirect', array( $this, 'handle_email_change_verification' ), -1 );
        add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
        add_action( 'wp_logout', array( $this, 'signal_browser_logout' ), 0 );

        add_action( 'wp_ajax_hmdia_registration_account_profile_update', array( $this, 'ajax_profile_update' ) );
        add_action( 'wp_ajax_hmdia_registration_profile_phone', array( 'HMDIA_Registration_Profile_Phone', 'ajax' ) );
        add_action( 'wp_ajax_hmdia_registration_account_password_change', array( $this, 'ajax_password_change' ) );
        add_action( 'wp_ajax_hmdia_registration_account_logout_others', array( $this, 'ajax_logout_others' ) );
        add_action( 'wp_ajax_hmdia_registration_account_session_status', array( $this, 'ajax_session_status' ) );
        add_action( 'wp_ajax_nopriv_hmdia_registration_account_session_status', array( $this, 'ajax_session_status' ) );
    }

    /** Let already-open Account pages detect a completed same-browser logout. */
    public function signal_browser_logout( $user_id ) {
        if ( ! $user_id || headers_sent() ) {
            return;
        }
        // This host-only session cookie is a notification. It carries no identity or authentication data.
        setcookie(
            self::LOGOUT_MARKER_COOKIE,
            wp_generate_uuid4(),
            array(
                'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
                'secure'   => is_ssl(),
                'httponly' => false,
                'samesite' => 'Lax',
            )
        );
    }

    private function browser_logout_marker() {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The cookie is accepted only after strict UUID validation below.
        $marker = isset( $_COOKIE[ self::LOGOUT_MARKER_COOKIE ] ) && is_string( $_COOKIE[ self::LOGOUT_MARKER_COOKIE ] )
            ? wp_unslash( $_COOKIE[ self::LOGOUT_MARKER_COOKIE ] )
            : '';
        return wp_is_uuid( $marker, 4 ) ? $marker : '';
    }

    private function account_session_key() {
        $user_id = get_current_user_id();
        $token   = wp_get_session_token();
        return $user_id && $token
            ? hash_hmac( 'sha256', 'hmdia-account-session:' . $user_id . ':' . $token, wp_salt( 'nonce' ) )
            : '';
    }

    public function ajax_session_status() {
        nocache_headers();
        header( 'Cache-Control: no-store, private, max-age=0' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This read-only comparison returns no session or user data.
        $expected = isset( $_POST['account_session'] ) && is_string( $_POST['account_session'] ) ? sanitize_text_field( wp_unslash( $_POST['account_session'] ) ) : '';
        $current  = $this->account_session_key();
        wp_send_json_success( array( 'same_session' => '' !== $current && hash_equals( $current, $expected ) ) );
    }

    public function register_shortcode() {
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_account', array( $this, 'shortcode_account' ) );
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_account_profile', array( $this, 'shortcode_profile' ) );
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_account_password', array( $this, 'shortcode_password' ) );
        // The Pro authentication provider registers this shortcode first. Register it again here so
        // the standalone Security section uses the same Account designer styles.
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_account_security', array( $this, 'shortcode_security' ) );
        HMDIA_Registration_Compatibility::add_shortcode( 'hmdia_registration_account_sessions', array( $this, 'shortcode_sessions' ) );
    }

    public static function page_url() {
        $page_id = absint( HMDIA_Registration_Settings::get( 'account_page_id' ) );
        if ( $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id ) ) {
            return HMDIA_Registration_Multilingual::page_url( $page_id );
        }

        $found = HMDIA_Registration_Compatibility::get_posts(
            array(
                'post_type'      => 'page',
                'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_key'       => '_hmdia_registration_default_auth_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'     => 'account', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'no_found_rows'  => true,
            )
        );
        if ( $found ) {
            return HMDIA_Registration_Multilingual::page_url( $found[0] );
        }
        return '';
    }

    private function is_account_request() {
        if ( ! is_singular() ) {
            return false;
        }
        $post = get_post();
        if ( ! ( $post instanceof WP_Post ) ) {
            return false;
        }
        $page_id = absint( HMDIA_Registration_Settings::get( 'account_page_id' ) );
        return ( $page_id && in_array( $post->ID, array( $page_id, HMDIA_Registration_Multilingual::page_id( $page_id ) ), true ) ) || HMDIA_Registration_Compatibility::has_shortcode( (string) $post->post_content, 'hmdia_registration_account' );
    }

    public function redirect_logged_out_account() {
        if ( is_user_logged_in() || ! $this->is_account_request() || wp_doing_ajax() || ! apply_filters( 'hmdia_registration_account_guest_redirect', true ) ) {
            return;
        }
        $return_url = get_permalink( get_queried_object_id() );
        $login_url  = $this->frontend_login_url( $return_url );
        wp_safe_redirect( $login_url );
        exit;
    }

    /**
     * Prefer the published custom login page so Account visitors stay in the
     * site's front-end experience. Fall back to WordPress' secure login URL.
     */
    private function frontend_login_url( $return_url ) {
        $login_page = HMDIA_Registration_Settings::auth_page_url( 'login' );
        $found = $login_page ? array() : HMDIA_Registration_Compatibility::get_posts(
            array(
                'post_type'      => 'page',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_key'       => '_hmdia_registration_default_auth_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'     => 'login', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'no_found_rows'  => true,
            )
        );
        if ( $found ) {
            $login_page = HMDIA_Registration_Multilingual::page_url( $found[0] );
        }

        // Also support a manually created page containing [hmdia_registration_login]. Limit the
        // fallback scan so this does not turn a front-end redirect into a heavy query.
        if ( ! $login_page ) {
            $pages = HMDIA_Registration_Compatibility::get_posts(
                array(
                    'post_type'      => 'page',
                    'post_status'    => 'publish',
                    'posts_per_page' => 50,
                    'orderby'        => 'ID',
                    'order'          => 'ASC',
                    'no_found_rows'  => true,
                )
            );
            foreach ( $pages as $page ) {
                if ( $page instanceof WP_Post && HMDIA_Registration_Compatibility::has_shortcode( (string) $page->post_content, 'hmdia_registration_login' ) ) {
                    $login_page = HMDIA_Registration_Multilingual::page_url( $page->ID );
                    break;
                }
            }
        }

        if ( $login_page ) {
            return add_query_arg( 'redirect_to', $return_url, $login_page );
        }
        return wp_login_url( $return_url );
    }

    public function maybe_enqueue_assets() {
        if ( $this->is_account_request() || $this->has_standalone_account_shortcode() ) {
            $this->enqueue_assets();
        }
    }

    /**
     * Detect standalone Account section shortcodes in the current singular post
     * early enough to enqueue their styles in the page head.
     */
    private function has_standalone_account_shortcode() {
        if ( ! is_singular() ) {
            return false;
        }
        $post = get_post();
        if ( ! ( $post instanceof WP_Post ) ) {
            return false;
        }
        $content = (string) $post->post_content;
        foreach ( array( 'hmdia_registration_account_profile', 'hmdia_registration_account_password', 'hmdia_registration_account_security', 'hmdia_registration_account_sessions' ) as $tag ) {
            if ( HMDIA_Registration_Compatibility::has_shortcode( $content, $tag ) ) {
                return true;
            }
        }
        return false;
    }

    private function enqueue_assets() {
        if ( self::$assets_loaded ) {
            return;
        }
        self::$assets_loaded = true;

        hmdia_registration_enqueue_browser_compat();
        wp_enqueue_style( 'dashicons' );
        $account_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/account.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-account', HMDIA_REGISTRATION_URL . 'assets/css/account.css', array(), $account_css_version );
        $design_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/form-design-priority.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-form-design', HMDIA_REGISTRATION_URL . 'assets/css/form-design-priority.css', array(), $design_css_version );
        hmdia_registration_enqueue_password_feedback();
        $account_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/account.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-account', HMDIA_REGISTRATION_URL . 'assets/js/account.js', array( 'hmdia-registration-browser-compat' ), $account_js_version, true );
        $mobile_navigation_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/account-mobile-navigation.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-account-mobile-navigation', HMDIA_REGISTRATION_URL . 'assets/js/account-mobile-navigation.js', array( 'hmdia-registration-account' ), $mobile_navigation_version, true );
        wp_localize_script(
            'hmdia-registration-account',
            'HMDIA_Login_Account',
            array(
                'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
                'nonce'            => wp_create_nonce( 'sav_account' ),
                'logoutCookieName' => self::LOGOUT_MARKER_COOKIE,
                'logoutMarker'     => $this->browser_logout_marker(),
                'strings' => array(
                    'working'          => __( 'Please wait…', 'hmdia-login-registration' ),
                    'saved'            => __( 'Profile updated.', 'hmdia-login-registration' ),
                    'passwordChanged'  => __( 'Password changed.', 'hmdia-login-registration' ),
                    'generic'          => __( 'Something went wrong. Please try again.', 'hmdia-login-registration' ),
                    'sessionChecking'  => __( 'Checking your sign-in session…', 'hmdia-login-registration' ),
                    'sessionRetry'     => __( 'Could not check your sign-in session.', 'hmdia-login-registration' ),
                    'retry'            => __( 'Try again', 'hmdia-login-registration' ),
                    'passwordMismatch' => __( 'New passwords do not match.', 'hmdia-login-registration' ),
                    'logoutOthers'     => __( 'Log out of all other devices?', 'hmdia-login-registration' ),
                    'logoutDone'       => __( 'Other sessions have been logged out.', 'hmdia-login-registration' ),
                    'reauthTitle'      => __( 'Confirm your identity', 'hmdia-login-registration' ),
                    'reauthPassword'   => __( 'Current password', 'hmdia-login-registration' ),
                    'reauthCode'       => __( 'Verification code', 'hmdia-login-registration' ),
                    'reauthConfirm'    => __( 'Confirm', 'hmdia-login-registration' ),
                    'reauthCancel'     => __( 'Cancel', 'hmdia-login-registration' ),
                    'imageSaved'       => __( 'Profile image updated.', 'hmdia-login-registration' ),
                    'imageRemoved'     => __( 'Profile image removed.', 'hmdia-login-registration' ),
                    'imageChoose'      => __( 'Choose a profile image first.', 'hmdia-login-registration' ),
                    'imageType'        => __( 'Choose a JPG, PNG or WebP image.', 'hmdia-login-registration' ),
                    'imageSize'        => __( 'Choose an image no larger than 2 MB.', 'hmdia-login-registration' ),
                ),
            )
        );

        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::feature_available() && ( HMDIA_Registration_Features::pro_class( 'strong-auth' )::two_factor_enabled() || HMDIA_Registration_Features::pro_class( 'strong-auth' )::passkey_passwordless_enabled() ) && method_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' )::instance(), 'enqueue_profile_assets' ) ) {
            HMDIA_Registration_Features::pro_class( 'strong-auth' )::instance()->enqueue_profile_assets();
        }
    }

    /** Visibility classes use the existing settings and the enqueued Account stylesheet. */
    private static function security_visibility_classes( $settings ) {
        $classes = '';
        foreach ( array( '2fa', 'passkeys', 'recovery' ) as $feature ) {
            if ( empty( $settings[ 'account_show_' . $feature ] ) ) {
                $classes .= ' ui-account-hide-' . $feature;
            }
        }
        return $classes;
    }

    private static function css_var( $name, $value ) {
        return '--ui-account-' . $name . ':' . $value . ';';
    }

    private function account_style() {
        $s = HMDIA_Registration_Settings::get();
        $design = array();
        if ( class_exists( 'HMDIA_Registration_Form_Design_Templates' )
            && is_callable( array( 'HMDIA_Registration_Form_Design_Templates', 'resolve' ) )
            && is_callable( array( 'HMDIA_Registration_Form_Design_Templates', 'sanitize_values' ) ) ) {
            $resolved = HMDIA_Registration_Form_Design_Templates::resolve( 'account' );
            if ( is_array( $resolved ) ) {
                $design = HMDIA_Registration_Form_Design_Templates::sanitize_values( $resolved );
            }
        }
        $max_width_unit = isset( $s['account_max_width_unit'] ) && '%' === $s['account_max_width_unit'] ? '%' : 'px';
        $max_width_value = absint( $s['account_max_width'] );
        $max_width_value = '%' === $max_width_unit ? min( 100, max( 20, $max_width_value ) ) : min( 1400, max( 560, $max_width_value ) );
        $style  = self::css_var( 'max-width', $max_width_value . $max_width_unit );
        $style .= self::css_var( 'nav-width', absint( $s['account_nav_width'] ) . 'px' );
        $style .= self::css_var( 'background', HMDIA_Registration_Security::sanitize_design_color( $s['account_background'] ) ?: '#ffffff' );
        $style .= self::css_var( 'card', HMDIA_Registration_Security::sanitize_design_color( $s['account_card_background'] ) ?: '#ffffff' );
        $style .= self::css_var( 'text', HMDIA_Registration_Security::sanitize_design_color( $s['account_text'] ) ?: '#111827' );
        $style .= self::css_var( 'title-font-size', absint( $s['account_title_font_size'] ) . 'px' );
        $style .= self::css_var( 'title-color', HMDIA_Registration_Security::sanitize_design_color( $s['account_title_color'] ) ?: '#111827' );
        $style .= self::css_var( 'heading-font-size', absint( $s['account_heading_font_size'] ) . 'px' );
        $style .= self::css_var( 'heading-display', ! empty( $s['account_show_headings'] ) ? 'block' : 'none' );
        $style .= self::css_var( 'muted', HMDIA_Registration_Security::sanitize_design_color( $s['account_muted'] ) ?: '#64748b' );
        $style .= self::css_var( 'border', HMDIA_Registration_Security::sanitize_design_color( $s['account_border'] ) ?: '#dbe4ff' );
        $style .= self::css_var( 'radius', absint( $s['account_radius'] ) . 'px' );
        $style .= self::css_var( 'padding', absint( $s['account_padding'] ) . 'px' );
        $style .= self::css_var( 'gap', absint( $s['account_gap'] ) . 'px' );
        $style .= self::css_var( 'nav-background', HMDIA_Registration_Security::sanitize_design_color( $s['account_nav_background'] ) ?: '#ffffff' );
        $style .= self::css_var( 'nav-text', HMDIA_Registration_Security::sanitize_design_color( $s['account_nav_text'] ) ?: '#374151' );
        $style .= self::css_var( 'nav-font-size', absint( $s['account_nav_font_size'] ) . 'px' );
        $style .= self::css_var( 'nav-font-weight', absint( $s['account_nav_font_weight'] ) );
        $style .= self::css_var( 'nav-active-background', HMDIA_Registration_Security::sanitize_design_color( $s['account_nav_active_background'] ) ?: '#4f46e5' );
        $style .= self::css_var( 'nav-active-text', HMDIA_Registration_Security::sanitize_design_color( $s['account_nav_active_text'] ) ?: '#ffffff' );
        $style .= self::css_var( 'secondary-background', HMDIA_Registration_Security::sanitize_design_color( $s['account_secondary_background'] ) ?: '#ffffff' );
        $style .= self::css_var( 'secondary-text', HMDIA_Registration_Security::sanitize_design_color( $s['account_secondary_text'] ) ?: '#374151' );
        $style .= self::css_var( 'danger', HMDIA_Registration_Security::sanitize_design_color( $s['account_danger'] ) ?: '#dc2626' );

        if ( $design ) {
            $style .= self::css_var( 'shadow', HMDIA_Registration_Form_Design_Templates::shadow_css( $design, true ) );
            // Account-only template values override legacy appearance settings;
            // older libraries keep their existing settings until captured.
            $account_colors = array(
                'account_background' => 'background', 'account_card_background' => 'card',
                'account_text' => 'text', 'account_muted' => 'muted', 'account_border' => 'border',
                'account_title_color' => 'title-color', 'account_nav_background' => 'nav-background',
                'account_nav_text' => 'nav-text', 'account_nav_active_background' => 'nav-active-background',
                'account_nav_active_text' => 'nav-active-text',
            );
            foreach ( $account_colors as $key => $variable ) {
                if ( array_key_exists( $key, $design ) ) {
                    $color = HMDIA_Registration_Security::sanitize_design_color( $design[ $key ] );
                    if ( $color ) { $style .= self::css_var( $variable, $color ); }
                }
            }
            foreach ( array(
                'account_radius' => 'radius', 'account_padding' => 'padding', 'account_gap' => 'gap',
                'account_title_font_size' => 'title-font-size', 'account_heading_font_size' => 'heading-font-size',
                'account_nav_font_size' => 'nav-font-size', 'account_nav_font_weight' => 'nav-font-weight',
            ) as $key => $variable ) {
                if ( array_key_exists( $key, $design ) ) {
                    $style .= self::css_var( $variable, absint( $design[ $key ] ) . ( 'account_nav_font_weight' === $key ? '' : 'px' ) );
                }
            }
            $style .= self::css_var( 'field-label-font-size', absint( $design['label_font_size'] ) . 'px' );
            $style .= self::css_var( 'field-label-font-weight', absint( $design['label_font_weight'] ) );
            $style .= self::css_var( 'field-label-color', $design['label_color'] );
            $style .= self::css_var( 'field-font-size', absint( $design['field_font_size'] ) . 'px' );
            $style .= self::css_var( 'field-font-weight', absint( $design['field_font_weight'] ) );
            $style .= self::css_var( 'field-background', $design['field_background'] );
            $style .= self::css_var( 'field-text', $design['field_text'] );
            $style .= self::css_var( 'field-border-width', absint( $design['field_border_width_top'] ) . 'px' );
            $style .= self::css_var( 'field-border-style', $design['field_border_style'] );
            $style .= self::css_var( 'field-border', $design['field_border_color'] );
            $style .= self::css_var( 'field-radius', absint( $design['field_radius_top_left'] ) . 'px' );
            $style .= self::css_var( 'primary', $design['accent'] );
            $style .= self::css_var( 'primary-hover', $design['button_hover_background'] );
            $style .= self::css_var( 'primary-text', $design['button_text'] );
            $style .= self::css_var( 'primary-hover-text', $design['button_hover_text'] );
            $style .= self::css_var( 'button-background', $design['button_background'] );
            $style .= self::css_var( 'button-font-size', absint( $design['button_font_size'] ) . 'px' );
            $style .= self::css_var( 'button-font-weight', absint( $design['button_font_weight'] ) );
            $style .= self::css_var( 'button-border-width', absint( $design['button_border_width'] ) . 'px' );
            $style .= self::css_var( 'button-border-style', $design['button_border_style'] );
            $style .= self::css_var( 'button-border-color', $design['button_border_color'] );
            $style .= self::css_var( 'button-radius', absint( $design['button_radius_top_left'] ) . 'px' );
            if ( ! empty( $design['button_hover_border_color'] ) ) {
                $style .= '--ui-submit-hover-border:' . $design['button_hover_border_color'] . ';';
            }
            $alignment = isset( $design['button_alignment'] ) ? $design['button_alignment'] : 'legacy';
            if ( in_array( $alignment, array( 'left', 'center', 'right', 'full' ), true ) ) {
                $style .= '--ui-submit-align:' . ( 'full' === $alignment ? 'stretch' : $alignment ) . ';';
                $style .= '--ui-submit-width:' . ( 'full' === $alignment ? '100%' : 'auto' ) . ';';
            }
            // Ordinary form choices and text links have their own design
            // values. Security switches and Account navigation stay separate.
            foreach ( array(
                'choice_text_color' => 'choice-text', 'choice_link_color' => 'choice-link',
                'choice_box_background' => 'choice-background', 'choice_box_border_color' => 'choice-border',
                'choice_checked_background' => 'choice-checked-background', 'choice_check_color' => 'choice-check',
                'link_text_color' => 'link-text', 'link_anchor_color' => 'link-anchor', 'required_color' => 'required-color',
            ) as $key => $variable ) {
                $style .= self::css_var( $variable, $design[ $key ] );
            }
            foreach ( array(
                'choice_text_font_size' => 'choice-font-size', 'choice_box_size' => 'choice-size',
                'choice_box_border_width' => 'choice-border-width', 'choice_box_radius' => 'choice-radius',
                'link_text_font_size' => 'link-text-size', 'link_text_font_weight' => 'link-text-weight',
                'link_anchor_font_size' => 'link-anchor-size', 'link_anchor_font_weight' => 'link-anchor-weight',
            ) as $key => $variable ) {
                $style .= self::css_var( $variable, absint( $design[ $key ] ) . ( in_array( $key, array( 'link_text_font_weight', 'link_anchor_font_weight' ), true ) ? '' : 'px' ) );
            }
            // Shared presentation values style Account messages and their design examples.
            $style .= self::css_var( 'message-border-width', '1px' );
            foreach ( array( 'message_font_size' => 'message-size', 'message_font_weight' => 'message-weight', 'message_radius' => 'message-radius' ) as $key => $variable ) {
                $style .= self::css_var( $variable, absint( $design[ $key ] ) . ( 'message_font_weight' === $key ? '' : 'px' ) );
            }
            foreach ( array( 'success_background' => 'success-bg', 'success_text' => 'success-text', 'success_border' => 'success-border', 'error_background' => 'error-bg', 'error_text' => 'error-text', 'error_border' => 'error-border' ) as $key => $variable ) {
                $style .= self::css_var( $variable, $design[ $key ] );
            }
            foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
                $style .= self::css_var( 'choice-margin-' . $side, absint( $design[ 'choice_margin_' . $side ] ) . 'px' );
                $style .= self::css_var( 'field-label-margin-' . $side, absint( $design[ 'label_margin_' . $side ] ) . 'px' );
                $style .= self::css_var( 'field-border-width-' . $side, absint( $design[ 'field_border_width_' . $side ] ) . 'px' );
                $style .= self::css_var( 'field-padding-' . $side, absint( $design[ 'field_padding_' . $side ] ) . 'px' );
                $style .= self::css_var( 'field-margin-' . $side, absint( $design[ 'field_margin_' . $side ] ) . 'px' );
                $style .= self::css_var( 'button-padding-' . $side, absint( $design[ 'button_padding_' . $side ] ) . 'px' );
                $style .= self::css_var( 'button-margin-' . $side, absint( $design[ 'button_margin_' . $side ] ) . 'px' );
            }
            foreach ( array( 'top_left' => 'top-left', 'top_right' => 'top-right', 'bottom_right' => 'bottom-right', 'bottom_left' => 'bottom-left' ) as $corner => $suffix ) {
                $style .= self::css_var( 'field-radius-' . $suffix, absint( $design[ 'field_radius_' . $corner ] ) . 'px' );
                $style .= self::css_var( 'button-radius-' . $suffix, absint( $design[ 'button_radius_' . $corner ] ) . 'px' );
            }
        } else {
            // Compatibility fallback for a partial/mixed-version install.
            $style .= self::css_var( 'field-label-font-size', absint( $s['account_field_label_font_size'] ) . 'px' );
            $style .= self::css_var( 'field-label-font-weight', absint( $s['account_field_label_font_weight'] ) );
            $style .= self::css_var( 'field-label-color', HMDIA_Registration_Security::sanitize_design_color( $s['account_field_label_color'] ) ?: '#111827' );
            $style .= self::css_var( 'field-font-size', absint( $s['account_field_font_size'] ) . 'px' );
            $style .= self::css_var( 'field-font-weight', absint( $s['account_field_font_weight'] ) );
            $style .= self::css_var( 'field-background', HMDIA_Registration_Security::sanitize_design_color( $s['account_field_background'] ) ?: '#ffffff' );
            $style .= self::css_var( 'field-text', HMDIA_Registration_Security::sanitize_design_color( $s['account_field_text'] ) ?: '#111827' );
            $style .= self::css_var( 'field-border-width', absint( $s['account_field_border_width'] ) . 'px' );
            $style .= self::css_var( 'field-border-style', 'solid' );
            $style .= self::css_var( 'field-border', HMDIA_Registration_Security::sanitize_design_color( $s['account_field_border'] ) ?: '#d1d5db' );
            $style .= self::css_var( 'field-radius', absint( $s['account_field_radius'] ) . 'px' );
            $style .= self::css_var( 'primary', HMDIA_Registration_Security::sanitize_design_color( $s['account_primary'] ) ?: '#4f46e5' );
            $style .= self::css_var( 'primary-hover', HMDIA_Registration_Security::sanitize_design_color( $s['account_primary_hover'] ) ?: '#4338ca' );
            $style .= self::css_var( 'primary-text', HMDIA_Registration_Security::sanitize_design_color( $s['account_primary_text'] ) ?: '#ffffff' );
            $style .= self::css_var( 'primary-hover-text', HMDIA_Registration_Security::sanitize_design_color( $s['account_primary_text'] ) ?: '#ffffff' );
            $style .= self::css_var( 'button-background', HMDIA_Registration_Security::sanitize_design_color( $s['account_primary'] ) ?: '#4f46e5' );
            $style .= self::css_var( 'button-font-size', absint( $s['account_button_font_size'] ) . 'px' );
            $style .= self::css_var( 'button-font-weight', absint( $s['account_button_font_weight'] ) );
            $style .= self::css_var( 'button-border-width', absint( $s['account_button_border_width'] ) . 'px' );
            $style .= self::css_var( 'button-border-style', 'solid' );
            $style .= self::css_var( 'button-border-color', HMDIA_Registration_Security::sanitize_design_color( $s['account_button_border_color'] ) ?: '#d1d5db' );
            $style .= self::css_var( 'button-radius', absint( $s['account_button_radius'] ) . 'px' );
        }
        return $style;
    }

    /**
     * Render one Account section as a standalone shortcode while keeping the same
     * Account designer variables, button styles, AJAX actions and security UI.
     */
    private function shortcode_section( $section ) {
        if ( ! is_user_logged_in() ) {
            return '';
        }

        $section = sanitize_key( (string) $section );
        if ( ! in_array( $section, array( 'profile', 'password', 'security', 'sessions' ), true ) ) {
            return '';
        }

        $user = wp_get_current_user();
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_must_enroll( $user ) && ! in_array( $section, array( 'security', 'sessions' ), true ) ) {
            return '';
        }
        if ( 'password' === $section && HMDIA_Registration_Settings::get( 'passwordless_enabled' ) ) {
            return '';
        }

        $this->enqueue_assets();
        $settings   = HMDIA_Registration_Settings::get();
        ob_start();
        ?>
        <div class="ui-account-shell ui-account-standalone<?php echo esc_attr( self::security_visibility_classes( $settings ) ); ?>" style="<?php echo esc_attr( $this->account_style() ); ?>" data-ui-account data-ui-account-session="<?php echo esc_attr( $this->account_session_key() ); ?>" data-hmdia-form-design>
            <div class="ui-account-content">
                <section class="ui-account-panel active" data-ui-account-panel="<?php echo esc_attr( $section ); ?>">
                    <?php
                    if ( 'profile' === $section ) {
                        $this->render_profile( $user, $settings );
                    } elseif ( 'password' === $section ) {
                        $this->render_password( $settings );
                    } elseif ( 'security' === $section ) {
                        $this->render_security( $user, $settings );
                    } elseif ( 'sessions' === $section ) {
                        $this->render_sessions( $user, $settings );
                    }
                    ?>
                </section>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_profile() {
        return $this->shortcode_section( 'profile' );
    }

    public function shortcode_password() {
        return $this->shortcode_section( 'password' );
    }

    public function shortcode_security() {
        return $this->shortcode_section( 'security' );
    }

    public function shortcode_sessions() {
        return $this->shortcode_section( 'sessions' );
    }

    /**
     * Build the Account navigation/action sequence from one shared saved order.
     * Sections and action links can therefore be interleaved exactly as the
     * administrator arranged them in the Account designer.
     */
    private function navigation_model( $settings, $mandatory_enrollment = false ) {
        $settings = is_array( $settings ) ? $settings : array();
        $passwordless = ! empty( $settings['passwordless_enabled'] );
        $builtin = array(
            'profile'  => array( 'show' => 'account_show_profile',  'label' => 'account_profile_label',  'icon' => 'account_profile_icon',  'default_icon' => 'user' ),
            'password' => array( 'show' => 'account_show_password', 'label' => 'account_password_label', 'icon' => 'account_password_icon', 'default_icon' => 'lock' ),
            'security' => array( 'show' => 'account_show_security', 'label' => 'account_security_label', 'icon' => 'account_security_icon', 'default_icon' => 'shield' ),
            'sessions' => array( 'show' => 'account_show_sessions', 'label' => 'account_sessions_label', 'icon' => 'account_sessions_icon', 'default_icon' => 'monitor' ),
        );

        $order = isset( $settings['account_navigation_order'] ) && is_array( $settings['account_navigation_order'] )
            ? array_values( $settings['account_navigation_order'] )
            : array();
        if ( empty( $order ) ) {
            $order = isset( $settings['account_builtin_nav_order'] ) && is_array( $settings['account_builtin_nav_order'] )
                ? array_values( $settings['account_builtin_nav_order'] )
                : array_keys( $builtin );
            $order[] = 'logout';
        }

        $separator_tokens = ! $mandatory_enrollment && HMDIA_Registration_Settings::account_navigation_separators_enabled()
            ? HMDIA_Registration_Settings::account_navigation_separator_tokens( $order )
            : array();
        $valid_tokens = array_merge( array_keys( $builtin ), array( 'logout' ), $separator_tokens );
        $normalized = array();
        foreach ( $order as $token ) {
            $token = sanitize_text_field( (string) $token );
            if ( in_array( $token, $valid_tokens, true ) && ! in_array( $token, $normalized, true ) ) {
                $normalized[] = $token;
            }
        }
        foreach ( $valid_tokens as $token ) {
            if ( ! in_array( $token, $normalized, true ) ) {
                $normalized[] = $token;
            }
        }
        if ( $mandatory_enrollment ) {
            $normalized = array_values( array_filter( $normalized, function ( $token ) {
                return 'security' === $token || 'logout' === $token;
            } ) );
            if ( ! in_array( 'security', $normalized, true ) ) {
                array_unshift( $normalized, 'security' );
            }
            if ( ! in_array( 'logout', $normalized, true ) ) {
                $normalized[] = 'logout';
            }
        }

        $items = array();
        $sections = array();
        $custom_sections = array();
        foreach ( $normalized as $token ) {
            if ( in_array( $token, $separator_tokens, true ) ) {
                $items[] = array( 'type' => 'separator', 'hmdia_builder_token' => $token );
                continue;
            }
            if ( isset( $builtin[ $token ] ) ) {
                $definition = $builtin[ $token ];
                if ( empty( $settings[ $definition['show'] ] ) && ! ( $mandatory_enrollment && 'security' === $token ) ) {
                    continue;
                }
                if ( 'password' === $token && $passwordless ) {
                    continue;
                }
                $label = isset( $settings[ $definition['label'] ] ) ? (string) $settings[ $definition['label'] ] : ucfirst( $token );
                $label = HMDIA_Registration_Settings::localize_stock_text( $definition['label'], $label );
                $icon  = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( isset( $settings[ $definition['icon'] ] ) ? $settings[ $definition['icon'] ] : $definition['default_icon'], $definition['default_icon'] ) : $this->section_icon( $token );
                $sections[ $token ] = array( 'label' => $label, 'type' => $token );
                $items[] = array( 'type' => 'section', 'key' => $token, 'label' => $label, 'icon' => $icon );
                continue;
            }
            if ( 'logout' === $token ) {
                if ( ! empty( $settings['account_show_logout'] ) ) {
                    $label = ! empty( $settings['account_logout_label'] ) ? HMDIA_Registration_Settings::localize_stock_text( 'account_logout_label', (string) $settings['account_logout_label'] ) : __( 'Log out', 'hmdia-login-registration' );
                    $icon  = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( isset( $settings['account_logout_icon'] ) ? $settings['account_logout_icon'] : 'log-out', 'log-out' ) : 'dashicons-exit';
                    $items[] = array( 'type' => 'logout', 'label' => $label, 'url' => $this->logout_url(), 'icon' => $icon );
                }
                continue;
            }

        }

        $structure = array(
            'items'                      => $items,
            'sections'                   => $sections,
            'custom_sections'            => $custom_sections,
            'use_saved_navigation_order' => ! empty( $separator_tokens ),
        );
        $structure = (array) apply_filters( 'hmdia_account_structure', $structure, $settings, $mandatory_enrollment );
        $structure['items'] = $this->add_shop_orders_link( (array) $structure['items'], (array) $structure['sections'], $settings );
        // Enrollment restrictions remain authoritative after extension callbacks.
        if ( $mandatory_enrollment ) {
            $structure['items'] = array_values( array_filter( (array) $structure['items'], static function ( $item ) {
                return is_array( $item ) && ( 'logout' === ( $item['type'] ?? '' ) || ( 'section' === ( $item['type'] ?? '' ) && 'security' === ( $item['key'] ?? '' ) ) );
            } ) );
            $structure['sections'] = array_intersect_key( (array) $structure['sections'], array( 'security' => true ) );
            $structure['custom_sections'] = array();
        }
        return $structure;
    }

    /** WooCommerce keeps orders on its own account page. Link to them unless an add-on already shows them. */
    private function add_shop_orders_link( $items, $sections, $settings ) {
        $page_id = HMDIA_Registration_WooCommerce::is_active() && function_exists( 'wc_get_page_id' ) ? absint( max( 0, wc_get_page_id( 'myaccount' ) ) ) : 0;
        if ( ! $page_id || 'publish' !== get_post_status( $page_id ) || absint( $settings['account_page_id'] ?? 0 ) === $page_id ) {
            return $items;
        }
        foreach ( array_keys( $sections ) as $section ) {
            if ( 0 === strpos( (string) $section, 'hmdia_wc_customer_' ) ) {
                return $items;
            }
        }
        $position = count( $items );
        foreach ( $items as $index => $item ) {
            if ( 'logout' === ( $item['type'] ?? '' ) ) {
                $position = $index;
                break;
            }
        }
        array_splice( $items, $position, 0, array( array( 'type' => 'link', 'label' => __( 'Orders', 'hmdia-login-registration' ), 'url' => wc_get_account_endpoint_url( 'orders' ), 'icon' => 'shopping-bag' ) ) );
        return $items;
    }

    /**
     * Match store panels to the editor's navigation tokens even when the
     * provider renders the current panel separately from its link items.
     */
    private function navigation_section_token( $section ) {
        $provider_prefixes = array(
            'hmdia_wc_customer_'         => 'addon:woo-',
            'hmdia_fluentcart_customer_' => 'addon:fluentcart-',
        );
        foreach ( $provider_prefixes as $prefix => $token_prefix ) {
            if ( 0 === strpos( $section, $prefix ) ) {
                return $token_prefix . substr( $section, strlen( $prefix ) );
            }
        }
        return $section;
    }

    /** Remove excluded rows and their Account content from the final model. */
    private function filter_navigation_by_role( $model, $settings ) {
        $rules = $settings['account_navigation_visibility'] ?? array();
        if ( ! is_array( $rules ) || ! $rules || ! HMDIA_Registration_Features::available( 'advanced-account-builder' ) ) {
            return $model;
        }

        $roles = array_intersect( wp_get_current_user()->roles, array_keys( wp_roles()->get_names() ) );
        $excluded_tokens = array();
        foreach ( $rules as $token => $rule ) {
            if ( is_array( $rule ) && 'roles' === ( $rule['visibility'] ?? '' )
                && ! array_intersect( $roles, (array) ( $rule['roles'] ?? array() ) ) ) {
                $excluded_tokens[ $token ] = true;
            }
        }
        if ( ! $excluded_tokens ) {
            return $model;
        }

        $excluded_sections = array();
        foreach ( array_keys( $model['sections'] ) as $section ) {
            if ( isset( $excluded_tokens[ $this->navigation_section_token( $section ) ] ) ) {
                $excluded_sections[ $section ] = true;
            }
        }
        foreach ( $model['items'] as $index => $item ) {
            $type = $item['type'] ?? '';
            if ( 'logout' === $type || 'separator' === $type ) {
                continue;
            }
            $section = 'section' === $type ? ( $item['key'] ?? '' ) : '';
            $token = $item['hmdia_builder_token'] ?? $item['order_token'] ?? $section;
            if ( isset( $excluded_tokens[ $token ] ) || isset( $excluded_sections[ $section ] ) ) {
                unset( $model['items'][ $index ] );
                if ( '' !== $section ) {
                    $excluded_sections[ $section ] = true;
                }
            }
        }
        foreach ( array( 'sections', 'custom_sections', 'account_section_urls' ) as $key ) {
            if ( isset( $model[ $key ] ) ) {
                $model[ $key ] = array_diff_key( $model[ $key ], $excluded_sections );
            }
        }
        $model['items'] = array_values( $model['items'] );
        $model['role_filtered_sections'] = ! empty( $excluded_sections );
        return $model;
    }

    private function account_subtitle( $settings, $display_name ) {
        $template = isset( $settings['account_subtitle'] ) && is_scalar( $settings['account_subtitle'] )
            ? (string) $settings['account_subtitle']
            : '{display_name}';
        $legacy_default = sprintf( /* translators: %s: literal {display_name} placeholder, replaced with the signed-in user's name. */ __( 'Signed in as %s', 'hmdia-login-registration' ), '{display_name}' );
        if ( in_array( trim( $template ), array( '', '{display_name}', 'Signed in as {display_name}', $legacy_default ), true ) ) {
            return '';
        }
        return strtr( $template, array( '{display_name}' => (string) $display_name ) );
    }

    private function profile_image_url( $user_id, $size = 96 ) {
        return class_exists( 'HMDIA_Registration_Profile_Image' )
            ? HMDIA_Registration_Profile_Image::url( $user_id, $size )
            : get_avatar_url( $user_id, array( 'size' => $size ) );
    }

    /** Decorative image: the adjacent name or Profile image label supplies its context. */
    private function render_profile_image( $url = '' ) {
        ?>
        <img class="ui-account-avatar-image" data-ui-account-avatar<?php echo $url ? ' src="' . esc_url( $url ) . '"' : ''; ?> alt="" width="96" height="96" decoding="async"<?php echo $url ? '' : ' hidden'; ?>>
        <span class="ui-account-avatar-placeholder" data-ui-account-avatar-placeholder aria-hidden="true"<?php echo $url ? ' hidden' : ''; ?>><svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><circle cx="12" cy="8" r="3.5"></circle><path d="M4.5 21v-2a7.5 7.5 0 0 1 15 0v2"></path></svg></span>
        <?php
    }

    private function render_profile_image_help( $id ) {
        ?>
        <button type="button" class="ui-account-image-help-toggle" data-ui-account-image-help aria-label="<?php esc_attr_e( 'More information about Profile image', 'hmdia-login-registration' ); ?>" aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>"><svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="7.5"></circle><path d="M10 9v5"></path><circle class="ui-account-image-help-dot" cx="10" cy="6" r=".8"></circle></svg></button>
        <span class="hmdia-account-image-help-popover" id="<?php echo esc_attr( $id ); ?>" data-ui-account-image-help-popover role="tooltip" aria-labelledby="<?php echo esc_attr( $id . '-title' ); ?>" hidden><strong id="<?php echo esc_attr( $id . '-title' ); ?>"><?php esc_html_e( 'Profile image', 'hmdia-login-registration' ); ?></strong><span id="<?php echo esc_attr( $id . '-text' ); ?>"><?php esc_html_e( 'JPG, PNG or WebP · Maximum 2 MB', 'hmdia-login-registration' ); ?></span></span>
        <?php
    }

    private function render_account_identity( $display_name, $subtitle, $avatar_url = '' ) {
        ?>
        <div class="ui-account-identity">
            <span class="ui-account-avatar ui-account-header-avatar"><?php $this->render_profile_image( $avatar_url ); ?></span>
            <div class="ui-account-identity-copy"><span class="ui-account-display-name"><?php echo esc_html( $display_name ); ?></span><?php if ( '' !== trim( $subtitle ) ) : ?><p class="ui-account-custom-subtitle"><?php echo esc_html( $subtitle ); ?></p><?php endif; ?></div>
        </div>
        <?php
    }

    /**
     * Render a safe sample Account page for the admin designer iframe.
     * It reads the same effective settings and CSS variables as the front end,
     * but never executes custom shortcodes or exposes the administrator's data.
     */
    /** Mobile navigation is a presentation choice; section actions retain their original handlers. */
    private function mobile_navigation_mode( $settings ) {
        $mode = isset( $settings['account_mobile_navigation'] ) && is_string( $settings['account_mobile_navigation'] ) ? $settings['account_mobile_navigation'] : 'wrapped';
        return in_array( $mode, array( 'wrapped', 'scrollable', 'dropdown', 'collapsible' ), true ) ? $mode : 'wrapped';
    }

    private function render_mobile_navigation_control( $navigation_id ) {
        ?>
        <div class="ui-account-mobile-navigation-control" data-ui-account-mobile-control hidden>
            <button type="button" class="ui-account-mobile-navigation-toggle" data-ui-account-mobile-toggle aria-expanded="false" aria-controls="<?php echo esc_attr( $navigation_id ); ?>" aria-label="<?php esc_attr_e( 'Account sections', 'hmdia-login-registration' ); ?>" data-ui-account-mobile-label="<?php esc_attr_e( 'Account sections', 'hmdia-login-registration' ); ?>">
                <svg class="ui-account-mobile-navigation-menu-icon" width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
                <span class="ui-account-mobile-navigation-prefix"><?php esc_html_e( 'Menu', 'hmdia-login-registration' ); ?></span>
                <span class="ui-account-mobile-navigation-value" data-ui-account-mobile-value></span>
                <svg class="ui-account-mobile-navigation-chevron" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"></path></svg>
            </button>
        </div>
        <?php
    }

    public function render_admin_preview( $security_preview = null ) {
        $settings = HMDIA_Registration_Settings::get();
        $two_factor_provider = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        $preview_two_factor_methods = array();
        foreach ( array( 'email' => 'email_method_enabled', 'totp' => 'totp_method_enabled', 'passkey' => 'passkey_2fa_method_enabled', 'sms' => 'sms_method_enabled' ) as $method => $getter ) {
            $preview_two_factor_methods[ $method ] = is_callable( array( $two_factor_provider, $getter ) ) && call_user_func( array( $two_factor_provider, $getter ) );
        }
        $preview_email_only = ! empty( $preview_two_factor_methods['email'] ) && 1 === count( array_filter( $preview_two_factor_methods ) );
        $model = apply_filters( 'hmdia_account_admin_preview_structure', $this->navigation_model( $settings, false ), $settings );
        $model = $this->filter_navigation_by_role( $model, $settings );
        $sections = $model['sections'];
        $nav_items = $model['items'];
        if ( ! $sections && empty( $model['role_filtered_sections'] ) ) {
            $sections['profile'] = array( 'label' => HMDIA_Registration_Settings::localize_stock_text( 'account_profile_label', (string) $settings['account_profile_label'] ), 'type' => 'profile' );
            $profile_icon = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( isset( $settings['account_profile_icon'] ) ? $settings['account_profile_icon'] : 'user', 'user' ) : $this->section_icon( 'profile' );
            array_unshift( $nav_items, array( 'type' => 'section', 'key' => 'profile', 'label' => HMDIA_Registration_Settings::localize_stock_text( 'account_profile_label', (string) $settings['account_profile_label'] ), 'icon' => $profile_icon ) );
        }
        $active_section = null !== $security_preview && isset( $sections['security'] ) ? 'security' : array_key_first( $sections );
        $layout = 'horizontal' === $settings['account_navigation_layout'] ? 'horizontal' : 'vertical';
        $subtitle = $this->account_subtitle( $settings, 'Alex Morgan' );
        ob_start();
        ?>
        <div class="ui-account-shell ui-account-layout-<?php echo esc_attr( $layout ); ?> ui-account-admin-preview-shell" style="<?php echo esc_attr( $this->account_style() ); ?>" data-ui-account-preview data-ui-account-mobile-navigation="<?php echo esc_attr( $this->mobile_navigation_mode( $settings ) ); ?>">
            <div class="ui-account-header">
                <h2><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_title', $settings['account_title'] ) ); ?></h2>
                <?php $this->render_account_identity( 'Alex Morgan', $subtitle ); ?>
            </div>
            <div class="ui-account-workspace">
                <?php $mobile_navigation_id = wp_unique_id( 'hmdia-account-navigation-' ); $this->render_mobile_navigation_control( $mobile_navigation_id ); ?>
                <nav id="<?php echo esc_attr( $mobile_navigation_id ); ?>" class="ui-account-nav<?php if ( HMDIA_Registration_Settings::account_navigation_separators_enabled() ) : ?> ui-account-nav-ordered<?php endif; ?>" aria-label="<?php esc_attr_e( 'Account preview sections', 'hmdia-login-registration' ); ?>">
                    <?php foreach ( $nav_items as $nav_item ) : ?>
                        <?php if ( 'section' === $nav_item['type'] ) : $active = $nav_item['key'] === $active_section; ?>
                            <button type="button" class="<?php echo $active ? 'active' : ''; ?>" data-ui-account-preview-tab="<?php echo esc_attr( $nav_item['key'] ); ?>" <?php if ( $active ) { echo 'aria-current="true"'; } ?>>
                                <?php echo wp_kses( $this->navigation_icon_markup( $nav_item['icon'] ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $nav_item['label'] ); ?></span>
                            </button>
                        <?php elseif ( 'logout' === $nav_item['type'] ) : ?>
                            <span class="ui-account-button danger ui-account-nav-action ui-account-logout-action"><?php echo wp_kses( $this->navigation_icon_markup( $nav_item['icon'] ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $nav_item['label'] ); ?></span></span>
                        <?php elseif ( 'separator' === $nav_item['type'] ) : ?>
                            <span class="ui-account-nav-separator" aria-hidden="true"></span>
                        <?php else : ?>
                            <span class="ui-account-nav-link ui-account-nav-action"><?php echo wp_kses( $this->navigation_icon_markup( $nav_item['icon'] ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $nav_item['label'] ); ?></span></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
                <div class="ui-account-content">
                    <?php foreach ( $sections as $key => $section ) : $active = $key === $active_section; ?>
                        <section class="ui-account-panel <?php echo $active ? 'active' : ''; ?>" data-ui-account-preview-panel="<?php echo esc_attr( $key ); ?>" <?php echo $active ? '' : 'hidden'; ?>>
                            <div class="ui-account-section-heading"><h3><?php echo esc_html( $section['label'] ); ?></h3></div>
                            <?php if ( 'profile' === $section['type'] ) : ?>
                                <?php $preview_image_id = wp_unique_id( 'hmdia-profile-image-preview-' ); ?>
                                <div class="ui-account-avatar-form ui-account-avatar-preview-form">
                                    <span class="ui-account-avatar ui-account-profile-avatar"><?php $this->render_profile_image(); ?></span>
                                    <div class="ui-account-avatar-controls"><span class="ui-account-avatar-label-row"><label class="ui-account-avatar-label" for="<?php echo esc_attr( $preview_image_id ); ?>"><?php esc_html_e( 'Profile image', 'hmdia-login-registration' ); ?></label><?php $this->render_profile_image_help( $preview_image_id . '-help' ); ?></span><input class="ui-account-avatar-file" id="<?php echo esc_attr( $preview_image_id ); ?>" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="<?php echo esc_attr( $preview_image_id . '-help-text' ); ?>" disabled><div class="ui-account-avatar-actions"><button type="button" class="ui-account-button primary" disabled><?php esc_html_e( 'Save image', 'hmdia-login-registration' ); ?></button><button type="button" class="ui-account-button danger" disabled><?php esc_html_e( 'Remove image', 'hmdia-login-registration' ); ?></button></div></div>
                                </div>
                                <div class="ui-account-form">
                                    <div class="ui-account-grid two"><label><span><?php esc_html_e( 'First name', 'hmdia-login-registration' ); ?></span><input type="text" value="Alex" readonly></label><label><span><?php esc_html_e( 'Last name', 'hmdia-login-registration' ); ?></span><input type="text" value="Morgan" readonly></label></div>
                                    <label><span><?php esc_html_e( 'Display name', 'hmdia-login-registration' ); ?></span><input type="text" value="Alex Morgan" readonly></label>
                                    <?php $this->render_profile_email_fields( 'alex@example.com', $settings, empty( $settings['passwordless_enabled'] ), true ); ?>
                                    <label><span><?php esc_html_e( 'Username', 'hmdia-login-registration' ); ?></span><input type="text" value="alex" disabled></label>
                                    <div class="ui-account-form-actions"><button type="button" class="ui-account-button primary"><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_update_profile_label', $settings['account_update_profile_label'] ) ); ?></button></div>
                                </div>
                            <?php elseif ( 'password' === $section['type'] ) : ?>
                                <div class="ui-account-form">
                                    <?php if ( ! empty( $settings['account_require_current_password'] ) ) : ?>
                                    <label><span><?php esc_html_e( 'Current password', 'hmdia-login-registration' ); ?></span><?php $this->render_password_field( '', '', 'password', false, 0, false, true ); ?></label>
                                    <?php endif; ?>
                                    <label><span><?php esc_html_e( 'New password', 'hmdia-login-registration' ); ?></span><?php $this->render_password_field( '', '', 'newpassword', false, 0, false, true ); ?></label>
                                    <div class="ui-password-strength is-good"><span></span></div>
                                    <label><span><?php esc_html_e( 'Confirm password', 'hmdia-login-registration' ); ?></span><?php $this->render_password_field( '', '', 'newpassword', false, 0, false, true ); ?></label>
                                    <div class="ui-account-form-actions"><button type="button" class="ui-account-button primary"><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_change_password_label', $settings['account_change_password_label'] ) ); ?></button></div>
                                </div>
                            <?php elseif ( 'security' === $section['type'] && null !== $security_preview ) : ?>
                                <?php HMDIA_Registration_Account_Security_View::render_admin_preview( $security_preview, $settings ); ?>
                            <?php elseif ( 'security' === $section['type'] ) : ?>
                                <div class="ui-profile-security ui-account-preview-security-list">
                                    <?php if ( ! empty( $settings['account_show_2fa'] ) ) : ?><?php if ( ! $preview_email_only ) : ?><div class="ui-security-row ui-security-main-toggle"><div><strong><?php esc_html_e( 'Two-factor authentication', 'hmdia-login-registration' ); ?></strong><p><?php esc_html_e( 'Require a second step after password sign-in.', 'hmdia-login-registration' ); ?></p></div><label class="ui-security-toggle-label"><input type="checkbox" checked disabled> <span><?php esc_html_e( 'Enabled', 'hmdia-login-registration' ); ?></span></label></div><?php endif; ?><div class="ui-security-card"><div class="ui-security-card-head"><div><strong><?php echo esc_html( $preview_two_factor_methods['totp'] ? __( 'Authenticator app', 'hmdia-login-registration' ) : __( 'Email OTP', 'hmdia-login-registration' ) ); ?></strong><p><?php echo esc_html( $preview_two_factor_methods['totp'] ? __( 'Use a 6-digit code from your authenticator app.', 'hmdia-login-registration' ) : __( 'Verify sign-in with a one-time code sent to your account email.', 'hmdia-login-registration' ) ); ?></p></div><span class="ui-security-status is-on"><?php esc_html_e( 'Enabled', 'hmdia-login-registration' ); ?></span></div></div><?php endif; ?>
                                    <?php if ( ! empty( $settings['account_show_passkeys'] ) ) : ?><div class="ui-security-card"><div class="ui-security-card-head"><div><strong><?php esc_html_e( 'Passkeys', 'hmdia-login-registration' ); ?></strong><p><?php esc_html_e( 'Windows Hello, password managers and security keys.', 'hmdia-login-registration' ); ?></p></div><span class="ui-security-status is-on">2</span></div><button type="button" class="ui-account-button primary"><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_add_passkey_label', $settings['account_add_passkey_label'] ) ); ?></button></div><?php endif; ?>
                                    <?php if ( ! empty( $settings['account_show_recovery'] ) ) : ?><div class="ui-security-card"><div class="ui-security-card-head"><div><strong><?php esc_html_e( 'Recovery codes', 'hmdia-login-registration' ); ?></strong><p><?php esc_html_e( 'Use a recovery code if you lose access to your security method.', 'hmdia-login-registration' ); ?></p></div><span class="ui-security-status">8 <?php esc_html_e( 'remaining', 'hmdia-login-registration' ); ?></span></div></div><?php endif; ?>
                                </div>
                            <?php elseif ( 'sessions' === $section['type'] ) : ?>
                                <div class="ui-account-sessions"><article class="ui-session-item is-current"><span class="dashicons dashicons-desktop"></span><div class="ui-session-main"><strong>Chrome · Windows</strong><span>IP 203.0.113.42</span><small><?php esc_html_e( 'Active now', 'hmdia-login-registration' ); ?></small></div><span class="ui-session-current"><?php esc_html_e( 'This device', 'hmdia-login-registration' ); ?></span></article><article class="ui-session-item"><span class="dashicons dashicons-smartphone"></span><div class="ui-session-main"><strong>Safari · iPhone</strong><span>IP 203.0.113.18</span><small><?php esc_html_e( 'Signed in earlier', 'hmdia-login-registration' ); ?></small></div></article></div>
                            <?php elseif ( 'addon_preview' === $section['type'] ) : ?>
                                <div class="ui-account-custom-content"><p class="ui-account-link-row"><?php echo esc_html( $section['preview_text'] ); ?></p></div>
                            <?php else : ?>
                                <div class="ui-account-custom-content ui-account-preview-shortcode-content"><code><?php echo esc_html( $section['shortcode'] ); ?></code></div>
                            <?php endif; ?>
                        </section>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_account() {
        if ( ! is_user_logged_in() ) {
            return '';
        }
        $this->enqueue_assets();
        $user = wp_get_current_user();
        $settings = HMDIA_Registration_Settings::get();

        $mandatory_enrollment = class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_must_enroll( $user );
        $model = $this->navigation_model( $settings, $mandatory_enrollment );
        if ( ! $mandatory_enrollment ) {
            $model = $this->filter_navigation_by_role( $model, $settings );
        }
        $sections = $model['sections'];
        $nav_items = $model['items'];
        $custom_sections = $model['custom_sections'];
        if ( ! $sections && empty( $model['role_filtered_sections'] ) ) {
            return '';
        }

        $page = get_queried_object();
        $section_urls = $mandatory_enrollment ? array() : HMDIA_Registration_Account_Routes::section_urls( $page, $model, $settings );
        $requested_section = HMDIA_Registration_Account_Routes::requested_section( get_queried_object_id() );
        $active_section = isset( $section_urls[ $requested_section ] ) ? $requested_section : (string) array_key_first( $sections );
        $keep_initial_section = '' !== $requested_section || ! empty( $model['use_requested_section'] );
        $layout = 'horizontal' === $settings['account_navigation_layout'] ? 'horizontal' : 'vertical';
        $welcome = (bool) get_transient( self::WELCOME . $user->ID );
        if ( $welcome ) {
            add_action( 'shutdown', static function () use ( $user ) { delete_transient( self::WELCOME . $user->ID ); } );
        }
        $display_name = $user->display_name ? $user->display_name : $user->user_login;
        $subtitle = $this->account_subtitle( $settings, $display_name );
        ob_start();
        ?>
        <div class="ui-account-shell ui-account-layout-<?php echo esc_attr( $layout . self::security_visibility_classes( $settings ) ); ?>" style="<?php echo esc_attr( $this->account_style() ); ?>" data-ui-account data-ui-account-session="<?php echo esc_attr( $this->account_session_key() ); ?>" data-hmdia-form-design data-ui-account-mobile-navigation="<?php echo esc_attr( $this->mobile_navigation_mode( $settings ) ); ?>" <?php if ( $keep_initial_section ) { echo 'data-ui-account-requested-section'; } ?> <?php if ( ! empty( $model['external_tab_router'] ) ) { echo 'data-ui-account-external-router'; } ?>>
            <div class="ui-account-header">
                <h2><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_title', $settings['account_title'] ) ); ?></h2>
                <?php $this->render_account_identity( $display_name, $subtitle, $this->profile_image_url( $user->ID ) ); ?>
            </div>
            <?php if ( $welcome ) : ?><div class="ui-account-welcome hmdia-closable" role="status"><span><?php echo esc_html( sprintf( /* translators: %s: name of the new user. */ __( 'Welcome, %s! Your account is ready.', 'hmdia-login-registration' ), $user->first_name ? $user->first_name : $display_name ) ); ?></span><button type="button" class="hmdia-close-message" data-hmdia-close-message aria-label="<?php esc_attr_e( 'Close', 'hmdia-login-registration' ); ?>"><svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m3.5 3.5 9 9m0-9-9 9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg></button></div><?php endif; ?>
            <?php if ( $mandatory_enrollment ) : ?><div class="ui-account-enrollment-notice" role="alert"><strong><?php esc_html_e( 'Two-factor setup is required.', 'hmdia-login-registration' ); ?></strong> <?php esc_html_e( 'Your grace period has ended. Set up an authenticator app or passkey to restore normal account access.', 'hmdia-login-registration' ); ?></div><?php endif; ?>
            <div class="ui-account-workspace">
                <?php $mobile_navigation_id = wp_unique_id( 'hmdia-account-navigation-' ); $this->render_mobile_navigation_control( $mobile_navigation_id ); ?>
                <nav id="<?php echo esc_attr( $mobile_navigation_id ); ?>" class="ui-account-nav<?php echo ! empty( $model['use_saved_navigation_order'] ) ? ' ui-account-nav-ordered' : ''; ?>" aria-label="<?php esc_attr_e( 'Account sections', 'hmdia-login-registration' ); ?>">
                    <?php foreach ( $nav_items as $nav_item ) : ?>
                        <?php if ( 'section' === $nav_item['type'] ) : ?>
                            <?php $selected = $active_section === $nav_item['key']; ?>
                            <?php if ( ! empty( $section_urls[ $nav_item['key'] ] ) ) : ?>
                                <a class="ui-account-nav-tab<?php echo $selected ? ' active' : ''; ?>" href="<?php echo esc_url( $section_urls[ $nav_item['key'] ] ); ?>" data-ui-account-tab="<?php echo esc_attr( $nav_item['key'] ); ?>" <?php if ( $selected ) { echo 'aria-current="page"'; } ?>>
                                    <?php echo wp_kses( $this->navigation_icon_markup( $nav_item['icon'] ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $nav_item['label'] ); ?></span>
                                </a>
                            <?php else : ?>
                                <button type="button" class="<?php echo $selected ? 'active' : ''; ?>" data-ui-account-tab="<?php echo esc_attr( $nav_item['key'] ); ?>" <?php if ( $selected ) { echo 'aria-current="true"'; } ?>>
                                    <?php echo wp_kses( $this->navigation_icon_markup( $nav_item['icon'] ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $nav_item['label'] ); ?></span>
                                </button>
                            <?php endif; ?>
                        <?php elseif ( 'logout' === $nav_item['type'] ) : ?>
                            <a class="ui-account-button danger ui-account-nav-action ui-account-logout-action ui-danger-action" href="<?php echo esc_url( $nav_item['url'] ); ?>"><?php echo wp_kses( $this->navigation_icon_markup( $nav_item['icon'] ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $nav_item['label'] ); ?></span></a>
                        <?php elseif ( 'separator' === $nav_item['type'] ) : ?>
                            <span class="ui-account-nav-separator" aria-hidden="true"></span>
                        <?php else : ?>
                            <a class="ui-account-nav-link ui-account-nav-action" href="<?php echo esc_url( $nav_item['url'] ); ?>"><?php echo wp_kses( $this->navigation_icon_markup( $nav_item['icon'] ), HMDIA_Registration_Security::allowed_ui_html() ); ?><span><?php echo esc_html( $nav_item['label'] ); ?></span></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
                <div class="ui-account-content">
                    <?php foreach ( array_keys( $sections ) as $key ) : ?>
                        <?php $visible = $active_section === $key; ?>
                        <section class="ui-account-panel <?php echo $visible ? 'active' : ''; ?>" data-ui-account-panel="<?php echo esc_attr( $key ); ?>" <?php echo $visible ? '' : 'hidden'; ?>>
                            <?php
                            if ( 'profile' === $key ) {
                                $this->render_profile( $user, $settings );
                            } elseif ( 'password' === $key ) {
                                $this->render_password( $settings );
                            } elseif ( 'security' === $key ) {
                                $this->render_security( $user, $settings );
                            } elseif ( 'sessions' === $key ) {
                                $this->render_sessions( $user, $settings );
                            } elseif ( isset( $custom_sections[ $key ] ) ) {
                                $this->render_extension_section( $custom_sections[ $key ] );
                            }
                            ?>
                        </section>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /** Render a navigation icon while preserving compatibility with third-party Dashicons. */
    private function navigation_icon_markup( $icon ) {
        $icon = sanitize_key( (string) $icon );
        if ( class_exists( 'HMDIA_Registration_Account_Icons' ) && isset( HMDIA_Registration_Account_Icons::choices()[ $icon ] ) ) {
            return '<span class="ui-account-nav-icon">' . HMDIA_Registration_Account_Icons::svg( $icon, 'ui-account-lucide' ) . '</span>';
        }
        if ( 0 === strpos( $icon, 'dashicons-' ) ) {
            return '<span class="ui-account-nav-icon"><span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span></span>';
        }
        if ( class_exists( 'HMDIA_Registration_Account_Icons' ) ) {
            return '<span class="ui-account-nav-icon">' . HMDIA_Registration_Account_Icons::svg( 'link', 'ui-account-lucide' ) . '</span>';
        }
        return '';
    }

    private function section_icon( $key ) {
        if ( 0 === strpos( (string) $key, 'custom_' ) ) {
            return 'dashicons-editor-code';
        }
        $icons = array(
            'profile'  => 'dashicons-admin-users',
            'password' => 'dashicons-lock',
            'security' => 'dashicons-shield',
            'sessions' => 'dashicons-desktop',
        );
        return isset( $icons[ $key ] ) ? $icons[ $key ] : 'dashicons-admin-generic';
    }

    /**
     * Render a consistent password field with an accessible visibility control.
     */
    private function render_password_field( $name = '', $autocomplete = '', $value = '', $required = false, $minlength = 0, $new_password = false, $readonly = false ) {
        $show_label = __( 'Show password', 'hmdia-login-registration' );
        $hide_label = __( 'Hide password', 'hmdia-login-registration' );
        ?>
        <div class="ui-account-password-field">
            <input type="password"<?php echo $name ? ' name="' . esc_attr( $name ) . '"' : ''; ?><?php echo $autocomplete ? ' autocomplete="' . esc_attr( $autocomplete ) . '"' : ''; ?><?php echo '' !== $value ? ' value="' . esc_attr( $value ) . '"' : ''; ?><?php echo $minlength ? ' minlength="' . esc_attr( $minlength ) . '"' : ''; ?><?php echo $required ? ' required' : ''; ?><?php echo $new_password ? ' data-ui-new-password' : ''; ?><?php echo $readonly ? ' readonly' : ''; ?>>
            <button type="button" class="ui-account-password-toggle" data-ui-account-password-toggle data-ui-show-label="<?php echo esc_attr( $show_label ); ?>" data-ui-hide-label="<?php echo esc_attr( $hide_label ); ?>" aria-label="<?php echo esc_attr( $show_label ); ?>" title="<?php echo esc_attr( $show_label ); ?>" aria-pressed="false">
                <svg class="ui-account-eye-open" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"></path><circle cx="12" cy="12" r="2.75"></circle></svg>
                <svg class="ui-account-eye-off" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 3l18 18"></path><path d="M10.6 6.15A9.9 9.9 0 0 1 12 6c6 0 9.5 6 9.5 6a17.2 17.2 0 0 1-2.2 3"></path><path d="M6.2 6.2C3.75 7.85 2.5 12 2.5 12s3.5 6 9.5 6a9.8 9.8 0 0 0 3.1-.5"></path><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path></svg>
            </button>
        </div>
        <?php
    }

    private static function profile_email_change_available( $settings ) {
        return ! empty( $settings['account_allow_email_change'] ) && ! empty( $settings['email_change_confirm_active'] );
    }

    private function render_profile_email_fields( $email, $settings, $requires_password, $preview = false ) {
        $can_change_email = self::profile_email_change_available( $settings );
        ?>
        <label>
            <span><?php esc_html_e( 'Email', 'hmdia-login-registration' ); ?></span>
            <input type="email" name="user_email" value="<?php echo esc_attr( $email ); ?>" autocomplete="email" <?php echo $can_change_email ? 'required' : 'readonly'; ?><?php echo $preview ? ' tabindex="-1"' : ''; ?>>
        </label>
        <?php if ( $can_change_email && $requires_password ) : ?>
            <label data-ui-password-option>
                <span><?php esc_html_e( 'Current password (required only to change email)', 'hmdia-login-registration' ); ?></span>
                <?php $this->render_password_field( $preview ? '' : 'current_password', 'current-password', '', false, 0, false, $preview ); ?>
            </label>
        <?php endif;
    }

    // Match the saved builder order while using profile visibility, not registration requirements.
    private function profile_rows( $user_id, $custom, $show_phone ) {
        $order = HMDIA_Registration_Registration_Fields::profile_setting( $user_id, 'reg_field_order' );
        if ( ! $show_phone && ( ! $order || ! HMDIA_Registration_Forms::user_form( $user_id ) ) ) {
            // Keep the original account layout for default and legacy registrations.
            $rows = array( array( 'first_name', 'last_name' ), array( 'email' ), array( 'username' ) );
            foreach ( $custom as $field ) {
                $rows[] = array( 'custom:' . $field['key'] );
            }
            return $rows;
        }

        $order = HMDIA_Registration_Registration_Fields::sanitize_field_order( $order, $custom );
        $rows = array();
        $pair = null;
        foreach ( $order as $token ) {
            if ( 0 === strpos( $token, 'layout2:start:' ) ) {
                $pair = array();
            } elseif ( 0 === strpos( $token, 'layout2:end:' ) ) {
                if ( $pair ) {
                    $rows[] = $pair;
                }
                $pair = null;
            } elseif ( ( $show_phone && 'phone' === $token )
                || in_array( $token, array( 'first_name', 'last_name', 'email', 'username' ), true )
                || 0 === strpos( $token, 'custom:' ) ) {
                if ( null !== $pair ) {
                    $pair[] = $token;
                } else {
                    $rows[] = array( $token );
                }
            }
        }
        return $rows;
    }

    private function render_profile_controls( $user, $settings, $requires_password, $phone_form_id ) {
        $custom = array_column( HMDIA_Registration_Registration_Fields::visible_profile_fields( $user->ID ), null, 'key' );
        $rows = $this->profile_rows( $user->ID, $custom, '' !== $phone_form_id );
        $names = array( 'first_name', 'last_name' );
        $pending = array();
        foreach ( $rows as $row ) {
            // Keep adjacent custom fields in their existing fieldset. A mixed row needs individual cells.
            if ( 1 === count( $row ) && 0 === strpos( $row[0], 'custom:' ) ) {
                $pending[] = $custom[ substr( $row[0], 7 ) ];
                continue;
            }
            if ( $pending ) {
                HMDIA_Registration_Registration_Fields::render_profile_fields( $user->ID, $pending, count( $pending ) !== count( $custom ) );
                $pending = array();
            }
            $pair = 2 === count( $row );
            if ( $pair ) {
                echo '<div class="ui-account-grid two">';
            }
            foreach ( $row as $token ) {
                if ( 'first_name' === $token ) {
                    ?>
                    <label><span><?php esc_html_e( 'First name', 'hmdia-login-registration' ); ?></span><input type="text" name="first_name" value="<?php echo esc_attr( $user->first_name ); ?>" autocomplete="given-name"></label>
                    <?php
                } elseif ( 'last_name' === $token ) {
                    ?>
                    <label><span><?php esc_html_e( 'Last name', 'hmdia-login-registration' ); ?></span><input type="text" name="last_name" value="<?php echo esc_attr( $user->last_name ); ?>" autocomplete="family-name"></label>
                    <?php
                } elseif ( 'username' === $token ) {
                    ?>
                    <label><span><?php esc_html_e( 'Username', 'hmdia-login-registration' ); ?></span><input type="text" value="<?php echo esc_attr( $user->user_login ); ?>" disabled></label>
                    <?php
                } elseif ( 'email' === $token ) {
                    echo '<div class="hmdia-profile-email">';
                    $this->render_profile_email_fields( $user->user_email, $settings, $requires_password );
                    echo '</div>';
                } elseif ( 'phone' === $token ) {
                    HMDIA_Registration_Profile_Phone::render( $user->ID, $phone_form_id );
                } else {
                    HMDIA_Registration_Registration_Fields::render_profile_fields( $user->ID, array( $custom[ substr( $token, 7 ) ] ), true );
                }
            }
            if ( $pair ) {
                echo '</div>';
            }
            // Display name is account-only and follows the row that completes the name.
            if ( $names ) {
                $names = array_diff( $names, $row );
                if ( ! $names ) {
                    ?>
                    <label><span><?php esc_html_e( 'Display name', 'hmdia-login-registration' ); ?></span><input type="text" name="display_name" value="<?php echo esc_attr( $user->display_name ); ?>" required></label>
                    <?php
                }
            }
        }
        if ( $pending ) {
            HMDIA_Registration_Registration_Fields::render_profile_fields( $user->ID, $pending, count( $pending ) !== count( $custom ) );
        }
    }

    private function render_profile( WP_User $user, $settings ) {
        $requires_password = empty( $settings['passwordless_enabled'] ) && ! get_user_meta( $user->ID, 'hmdia_registration_passwordless_account', true );
        $image_input_id = wp_unique_id( 'hmdia-profile-image-' );
        $image_help_id = $image_input_id . '-help';
        $has_custom_image = class_exists( 'HMDIA_Registration_Profile_Image' ) && HMDIA_Registration_Profile_Image::has_custom( $user->ID );
        ?>
        <div class="ui-account-section-heading"><h3><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_profile_label', $settings['account_profile_label'] ) ); ?></h3></div>
        <form class="ui-account-avatar-form" method="post" enctype="multipart/form-data" data-hmdia-form-guard data-ui-account-avatar-form data-ui-has-custom-avatar="<?php echo $has_custom_image ? '1' : '0'; ?>">
            <?php HMDIA_Registration_Security::render_form_script_notice( 'account' ); ?>
            <span class="ui-account-avatar ui-account-profile-avatar"><?php $this->render_profile_image( $this->profile_image_url( $user->ID ) ); ?></span>
            <div class="ui-account-avatar-controls">
                <span class="ui-account-avatar-label-row"><label class="ui-account-avatar-label" for="<?php echo esc_attr( $image_input_id ); ?>"><?php esc_html_e( 'Profile image', 'hmdia-login-registration' ); ?></label><?php $this->render_profile_image_help( $image_help_id ); ?></span>
                <input class="ui-account-avatar-file" id="<?php echo esc_attr( $image_input_id ); ?>" type="file" name="profile_image" accept="image/jpeg,image/png,image/webp" aria-describedby="<?php echo esc_attr( $image_help_id . '-text' ); ?>" data-ui-account-avatar-file>
                <div class="ui-account-avatar-actions">
                    <button type="submit" class="ui-account-button primary" disabled data-hmdia-await-handler data-ui-account-avatar-save><?php esc_html_e( 'Save image', 'hmdia-login-registration' ); ?></button>
                    <button type="button" class="ui-account-button danger" data-ui-account-avatar-remove<?php echo $has_custom_image ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove image', 'hmdia-login-registration' ); ?></button>
                </div>
                <p class="ui-account-message" data-ui-account-avatar-message role="status" aria-live="polite" aria-atomic="true" hidden></p>
            </div>
        </form>
        <?php
        // External form ownership keeps phone validation, codes and submissions independent of profile saves.
        $phone_form_id = HMDIA_Registration_Profile_Phone::visible( $user->ID ) ? wp_unique_id( 'hmdia-profile-phone-' ) : '';
        if ( $phone_form_id ) :
            ?>
            <form id="<?php echo esc_attr( $phone_form_id ); ?>" method="post" data-hmdia-form-guard data-hmdia-phone-owner hidden></form>
        <?php endif; ?>
        <form class="ui-account-form" method="post" data-hmdia-form-guard data-ui-account-profile-form>
            <?php HMDIA_Registration_Security::render_form_script_notice( 'account' ); ?>
            <?php $this->render_profile_controls( $user, $settings, $requires_password, $phone_form_id ); ?>
            <div class="ui-account-form-actions"><button type="submit" class="ui-account-button primary" disabled data-hmdia-await-handler data-ui-account-profile-save><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_update_profile_label', $settings['account_update_profile_label'] ) ); ?></button></div>
            <p class="ui-account-message" data-ui-account-profile-message hidden></p>
        </form>
        <?php
    }

    private function render_password( $settings ) {
		$password_rules      = HMDIA_Registration_Password_Policy::rules();
		$password_min_length = absint( $password_rules['min_length'] );

        $setting_initial_password = get_user_meta( get_current_user_id(), 'hmdia_registration_passwordless_account', true );
        ?>
        <div class="ui-account-section-heading"><h3><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_password_label', $settings['account_password_label'] ) ); ?></h3></div>
        <form class="ui-account-form" method="post" data-hmdia-form-guard data-ui-account-password-form>
            <?php HMDIA_Registration_Security::render_form_script_notice( 'account' ); ?>
            <?php if ( ! empty( $settings['account_require_current_password'] ) && ! $setting_initial_password ) : ?>
                <label><span><?php esc_html_e( 'Current password', 'hmdia-login-registration' ); ?></span><?php $this->render_password_field( 'current_password', 'current-password', '', true ); ?></label>
            <?php endif; ?>
            <label><span><?php echo esc_html( $setting_initial_password ? __( 'Create password', 'hmdia-login-registration' ) : __( 'New password', 'hmdia-login-registration' ) ); ?></span><?php $this->render_password_field( 'new_password', 'new-password', '', true, $password_min_length, true ); ?></label>
            <label><span><?php esc_html_e( 'Confirm password', 'hmdia-login-registration' ); ?></span><?php $this->render_password_field( 'confirm_password', 'new-password', '', true, $password_min_length ); ?></label>
            <div class="ui-account-form-actions"><button type="submit" class="ui-account-button primary" disabled data-hmdia-await-handler><?php echo esc_html( $setting_initial_password ? __( 'Set password', 'hmdia-login-registration' ) : HMDIA_Registration_Settings::localize_stock_text( 'account_change_password_label', $settings['account_change_password_label'] ) ); ?></button></div>
            <p class="ui-account-message" data-ui-account-password-message hidden></p>
        </form>
        <?php
    }

    private function render_security( WP_User $user, $settings ) {
        ?>
        <div class="ui-account-section-heading"><h3><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_security_label', $settings['account_security_label'] ) ); ?></h3></div>
        <?php
        if ( ! class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) || ! HMDIA_Registration_Features::pro_class( 'strong-auth' )::feature_available() || ( ! HMDIA_Registration_Features::pro_class( 'strong-auth' )::two_factor_enabled() && ! HMDIA_Registration_Features::pro_class( 'strong-auth' )::passkey_passwordless_enabled() ) ) {
            echo '<p class="ui-account-empty">' . esc_html__( 'Account security methods are not enabled on this site.', 'hmdia-login-registration' ) . '</p>';
            return;
        }

        ob_start();
        HMDIA_Registration_Features::pro_class( 'strong-auth' )::instance()->profile_ui( $user );
        $security = ob_get_clean();
        // profile_ui() is shared with wp-admin, where its heading is useful. The
        // Account page already has its own section heading.
        $security = preg_replace( '#<h2[^>]*>.*?</h2>#is', '', $security, 1 );

        // The shared security UI also appears in wp-admin and therefore uses core
        // WordPress button classes. Add the Account component classes only here so
        // every Account action follows the Account → Buttons designer controls.
        $security = preg_replace_callback(
            '#<button\b([^>]*)class="([^"]*)"([^>]*)>#i',
            function ( $matches ) {
                $classes = preg_split( '/\s+/', trim( $matches[2] ) );
                $classes = array_values( array_filter( $classes ) );
                if ( in_array( 'button-link-delete', $classes, true ) ) {
                    $variant = 'danger';
                } elseif ( in_array( 'button-primary', $classes, true ) ) {
                    $variant = 'primary';
                } else {
                    $variant = 'secondary';
                }
                if ( ! in_array( 'ui-account-button', $classes, true ) ) {
                    $classes[] = 'ui-account-button';
                }
                if ( ! in_array( $variant, $classes, true ) ) {
                    $classes[] = $variant;
                }
                return '<button' . $matches[1] . 'class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $matches[3] . '>';
            },
            $security
        );

        echo wp_kses( $security, HMDIA_Registration_Security::allowed_ui_html() );
        ?>
        <span hidden class="ui-account-security-labels"><?php echo esc_html( wp_json_encode( array( 'addPasskey' => HMDIA_Registration_Settings::localize_stock_text( 'account_add_passkey_label', (string) $settings['account_add_passkey_label'] ) ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?></span>
        <?php
    }

    /** Render provider callbacks; retain ungated shortcode contributions from older add-ons. */
    private function render_extension_section( $item ) {
        if ( isset( $item['render_callback'] ) && is_callable( $item['render_callback'] ) ) {
            call_user_func( $item['render_callback'], $item );
            return;
        }
        $label     = isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '';
        $shortcode = isset( $item['shortcode'] ) ? trim( (string) $item['shortcode'] ) : '';
        ?>
        <div class="ui-account-section-heading"><h3><?php echo esc_html( $label ); ?></h3></div>
        <div class="ui-account-custom-content">
            <?php
            if ( HMDIA_Registration_Compatibility::has_shortcode( $shortcode, 'hmdia_registration_account' ) ) {
                echo '<p class="ui-account-empty">' . esc_html__( 'The Account shortcode cannot be placed inside an Account navigation section.', 'hmdia-login-registration' ) . '</p>';
            } else {
                echo wp_kses( do_shortcode( $shortcode ), HMDIA_Registration_Security::allowed_ui_html() );
            }
            ?>
        </div>
        <?php
    }

    private function render_sessions( WP_User $user, $settings ) {
        $sessions = $this->sessions_for_user( $user->ID );
        ?>
        <div class="ui-account-section-heading"><h3><?php echo esc_html( HMDIA_Registration_Settings::localize_stock_text( 'account_sessions_label', $settings['account_sessions_label'] ) ); ?></h3></div>
        <div class="ui-account-sessions" data-ui-account-sessions>
            <?php if ( ! $sessions ) : ?>
                <p class="ui-account-empty"><?php esc_html_e( 'No active sessions were found.', 'hmdia-login-registration' ); ?></p>
            <?php else : ?>
                <?php foreach ( $sessions as $session ) : ?>
                    <article class="ui-session-item <?php echo $session['current'] ? 'is-current' : ''; ?>">
                        <span class="dashicons <?php echo esc_attr( $session['icon'] ); ?>" aria-hidden="true"></span>
                        <div class="ui-session-main"><strong><?php echo esc_html( $session['device'] ); ?></strong><span><?php echo esc_html( $session['details'] ); ?></span><small><?php echo esc_html( $session['when'] ); ?></small></div>
                        <?php if ( $session['current'] ) : ?><span class="ui-session-current"><?php esc_html_e( 'This device', 'hmdia-login-registration' ); ?></span><?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <div class="ui-account-session-actions">
                    <?php if ( count( $sessions ) > 1 ) : ?><button type="button" class="ui-account-button secondary ui-danger-action" data-ui-account-logout-others><?php esc_html_e( 'Log out of all other devices', 'hmdia-login-registration' ); ?></button><?php endif; ?>
                    <?php if ( empty( $settings['account_show_logout'] ) ) : ?><a class="ui-account-button danger ui-danger-action" href="<?php echo esc_url( $this->logout_url() ); ?>"><?php esc_html_e( 'Log out', 'hmdia-login-registration' ); ?></a><?php endif; ?>
                </div>
                <p class="ui-account-message" data-ui-account-sessions-message hidden></p>
            <?php endif; ?>
        </div>
        <?php
    }

    private function logout_url() {
        $configured = HMDIA_Registration_Settings::redirect_destination_url( 'redirect_after_logout' );
        $redirect   = $configured ? $configured : home_url( '/' );
        return wp_logout_url( $redirect );
    }

    private function sessions_for_user( $user_id ) {
        if ( ! class_exists( 'WP_Session_Tokens' ) ) {
            return array();
        }
        $manager = WP_Session_Tokens::get_instance( $user_id );
        $raw = $manager->get_all();
        if ( ! is_array( $raw ) ) {
            return array();
        }
        $current_token   = (string) wp_get_session_token();
        $current_session = $current_token ? $manager->get( $current_token ) : false;
        // The public session list has no token keys and can contain identical rows.
        $current_index = is_array( $current_session ) ? array_search( $current_session, $raw, true ) : false;
        if ( false !== $current_index ) {
            unset( $raw[ $current_index ] );
            array_unshift( $raw, $current_session );
        }
        $items = array();
        foreach ( $raw as $index => $session ) {
            if ( ! is_array( $session ) ) {
                continue;
            }
            $ua = isset( $session['ua'] ) ? (string) $session['ua'] : '';
            $browser = $this->browser_label( $ua );
            $device  = $this->device_label( $ua );
            $ip      = ! empty( $session['ip'] ) ? sanitize_text_field( $session['ip'] ) : '';
            $login   = ! empty( $session['login'] ) ? absint( $session['login'] ) : 0;
            $expiration = ! empty( $session['expiration'] ) ? absint( $session['expiration'] ) : 0;
            $items[] = array(
                'current' => false !== $current_index && 0 === $index,
                'device'  => trim( $browser . ( $device ? ' · ' . $device : '' ) ),
                'details' => $ip ? sprintf( /* translators: 1: ip. */ __( 'IP %s', 'hmdia-login-registration' ), $ip ) : __( 'Active WordPress session', 'hmdia-login-registration' ),
                'when'    => $login ? sprintf( /* translators: 1: formatted value; 2: formatted value. */ __( 'Signed in %1$s · Expires %2$s', 'hmdia-login-registration' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $login ), $expiration ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $expiration ) : __( 'normally', 'hmdia-login-registration' ) ) : '',
                'icon'    => false !== stripos( $ua, 'Mobile' ) || false !== stripos( $ua, 'Android' ) || false !== stripos( $ua, 'iPhone' ) ? 'dashicons-smartphone' : 'dashicons-desktop',
            );
        }
        return $items;
    }

    private function browser_label( $ua ) {
        if ( false !== stripos( $ua, 'Edg/' ) ) return 'Edge';
        if ( false !== stripos( $ua, 'OPR/' ) || false !== stripos( $ua, 'Opera' ) ) return 'Opera';
        if ( false !== stripos( $ua, 'Chrome/' ) ) return 'Chrome';
        if ( false !== stripos( $ua, 'Firefox/' ) ) return 'Firefox';
        if ( false !== stripos( $ua, 'Safari/' ) ) return 'Safari';
        return __( 'Browser', 'hmdia-login-registration' );
    }

    private function device_label( $ua ) {
        if ( false !== stripos( $ua, 'iPhone' ) ) return 'iPhone';
        if ( false !== stripos( $ua, 'iPad' ) ) return 'iPad';
        if ( false !== stripos( $ua, 'Android' ) ) return 'Android';
        if ( false !== stripos( $ua, 'Windows' ) ) return 'Windows';
        if ( false !== stripos( $ua, 'Mac OS' ) || false !== stripos( $ua, 'Macintosh' ) ) return 'macOS';
        if ( false !== stripos( $ua, 'Linux' ) ) return 'Linux';
        return '';
    }

    private function email_change_flow_key( $token ) {
        return 'hmdia_registration_email_change_' . substr( hash( 'sha256', (string) $token ), 0, 40 );
    }

    private function clear_pending_email_change( $user_id ) {
        $key = HMDIA_Registration_Compatibility::canonical_transient( (string) get_user_meta( $user_id, 'hmdia_registration_pending_email_change_key', true ) );
        if ( $key && 0 === strpos( $key, 'hmdia_registration_email_change_' ) ) {
            HMDIA_Registration_Compatibility::delete_transient( $key );
        }
        delete_user_meta( $user_id, 'hmdia_registration_pending_email_change_key' );
    }

    private function send_email_change_verification( WP_User $user, $new_email ) {
        $this->clear_pending_email_change( $user->ID );
        $token = wp_generate_password( 64, false, false );
        $key   = $this->email_change_flow_key( $token );
        $verification_link = add_query_arg( array( 'hmdia_registration_email_change' => '1', 'hmdia_registration_token' => $token ), home_url( '/' ) );
        $flow = array(
            'user_id'   => $user->ID,
            'old_email' => $user->user_email,
            'new_email' => sanitize_email( $new_email ),
            'created_at'=> time(),
        );
        HMDIA_Registration_Compatibility::set_transient( $key, $flow, 30 * MINUTE_IN_SECONDS );
        update_user_meta( $user->ID, 'hmdia_registration_pending_email_change_key', $key );

        $email_vars = HMDIA_Registration_Mailer::user_vars(
            $user,
            array(
                'verification_link' => $verification_link,
                'email'             => $new_email,
                'old_email'         => $user->user_email,
                'new_email'         => $new_email,
            )
        );
        $sent = HMDIA_Registration_Mailer::send(
            $new_email,
            'email_change_confirm',
            $email_vars
        );
        if ( ! $sent ) {
            $this->clear_pending_email_change( $user->ID );
            return false;
        }

        HMDIA_Registration_Mailer::send(
            $user->user_email,
            'email_change_requested',
            HMDIA_Registration_Mailer::user_vars( $user, array( 'old_email' => $user->user_email, 'new_email' => $new_email ) )
        );
        return true;
    }

    public function handle_email_change_verification() {
        if ( ! HMDIA_Registration_Security::get_flag_alias( array( 'hmdia_registration_email_change', 'sav_email_change' ) ) ) {
            return;
        }
        $method = HMDIA_Registration_Security::request_method();
        $token = 'POST' === $method
            ? HMDIA_Registration_Security::post_token( 'hmdia_registration_token' )
            : HMDIA_Registration_Security::get_token_alias( array( 'hmdia_registration_token', 'sav_token' ) );
        if ( '' === $token || ! in_array( $method, array( 'GET', 'HEAD', 'POST' ), true ) ) {
            return;
        }

        nocache_headers();
        header( 'Referrer-Policy: no-referrer' );
        if ( ! HMDIA_Registration_Settings::get_saved( 'account_allow_email_change' ) ) {
            wp_die( esc_html__( 'Email address changes are currently disabled by the site administrator.', 'hmdia-login-registration' ), esc_html__( 'Email change failed', 'hmdia-login-registration' ), array( 'response' => 403 ) );
        }
        $key = $this->email_change_flow_key( $token );
        $valid_flow = static function ( $value ) {
            return is_array( $value ) && isset( $value['user_id'], $value['new_email'], $value['old_email'] );
        };
        if ( 'POST' !== $method ) {
            if ( ! $valid_flow( HMDIA_Registration_Compatibility::get_transient( $key ) ) ) {
                wp_die( esc_html__( 'This email-change link is invalid or has expired.', 'hmdia-login-registration' ), esc_html__( 'Email change expired', 'hmdia-login-registration' ), array( 'response' => 403 ) );
            }
            // Mail scanners can follow the link without accepting the change.
            $target = add_query_arg( 'hmdia_registration_email_change', '1', home_url( '/' ) );
            $form = '<form method="post" action="' . esc_url( $target ) . '">'
                . '<input type="hidden" name="hmdia_registration_token" value="' . esc_attr( $token ) . '">'
                . wp_nonce_field( $key, '_wpnonce', false, false )
                . '<button type="submit">' . esc_html__( 'Confirm email change', 'hmdia-login-registration' ) . '</button></form>';
            wp_die( $form, esc_html__( 'Confirm email change', 'hmdia-login-registration' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- All form values and attributes are escaped above.
        }
        if ( ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), $key ) ) {
            wp_die( esc_html__( 'Open the email-change link again to confirm the change.', 'hmdia-login-registration' ), esc_html__( 'Email change expired', 'hmdia-login-registration' ), array( 'response' => 403 ) );
        }

        // The emailed credential binds confirmation to the intended change.
        $flow = HMDIA_Registration_Compatibility::consume_transient( $key, $valid_flow );
        if ( ! is_array( $flow ) ) {
            wp_die( esc_html__( 'This email-change link is invalid or has expired.', 'hmdia-login-registration' ), esc_html__( 'Email change expired', 'hmdia-login-registration' ), array( 'response' => 403 ) );
        }
        $user = get_user_by( 'id', absint( $flow['user_id'] ) );
        $new_email = isset( $flow['new_email'] ) ? sanitize_email( $flow['new_email'] ) : '';
        $old_email = isset( $flow['old_email'] ) ? sanitize_email( $flow['old_email'] ) : '';
        $pending_key = $user instanceof WP_User ? (string) get_user_meta( $user->ID, 'hmdia_registration_pending_email_change_key', true ) : '';
        if ( ! ( $user instanceof WP_User ) || ! hash_equals( $key, HMDIA_Registration_Compatibility::canonical_transient( $pending_key ) ) || ! is_email( $new_email ) || ! hash_equals( strtolower( $old_email ), strtolower( $user->user_email ) ) ) {
            wp_die( esc_html__( 'This email-change request is no longer valid.', 'hmdia-login-registration' ), esc_html__( 'Email change failed', 'hmdia-login-registration' ), array( 'response' => 409 ) );
        }
        $owner = email_exists( $new_email );
        if ( $owner && absint( $owner ) !== $user->ID ) {
            $this->clear_pending_email_change( $user->ID );
            wp_die( esc_html__( 'That email address is already in use.', 'hmdia-login-registration' ), esc_html__( 'Email change failed', 'hmdia-login-registration' ), array( 'response' => 409 ) );
        }
        delete_user_meta( $user->ID, 'hmdia_registration_pending_email_change_key' );
        // HMDIA delivers the completion notice for this verified change.
        $native_notice = static function ( $send, $original, $updated ) use ( $user, $new_email ) {
            if ( (int) $original['ID'] === $user->ID && $updated['user_email'] === $new_email ) {
                return false;
            }
            return $send;
        };
        add_filter( 'send_email_change_email', $native_notice, PHP_INT_MAX, 3 );
        try {
            $result = wp_update_user( array( 'ID' => $user->ID, 'user_email' => $new_email ) );
        } finally {
            remove_filter( 'send_email_change_email', $native_notice, PHP_INT_MAX );
        }
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), esc_html__( 'Email change failed', 'hmdia-login-registration' ), array( 'response' => 409 ) );
        }
        update_user_meta( $user->ID, 'hmdia_registration_email_verified', '1' );
        if ( hash_equals( strtolower( $old_email ), strtolower( (string) get_user_meta( $user->ID, 'billing_email', true ) ) ) ) {
            update_user_meta( $user->ID, 'billing_email', $new_email );
        }
        if ( class_exists( 'WP_Session_Tokens' ) ) {
            WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
        }
        HMDIA_Registration_Mailer::send(
            $old_email,
            'email_change_completed',
            HMDIA_Registration_Mailer::user_vars( $user, array( 'old_email' => $old_email, 'new_email' => $new_email ) )
        );
        $target = remove_query_arg( array( 'hmdia_registration_email_change', 'hmdia_registration_token', 'sav_email_change', 'sav_token' ), self::page_url() ? self::page_url() : home_url( '/' ) );
        wp_safe_redirect( add_query_arg( 'hmdia_registration_email_changed', '1', $target ) );
        exit;
    }

    public function ajax_profile_update() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_account' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( 'nonce', 'user_email', 'display_name', 'first_name', 'last_name', 'current_password' ), array( 'hmdia_account_custom_fields' ) );
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'Please sign in again.', 'hmdia-login-registration' ) ), 401 );
        }
        $user_id = get_current_user_id();
        $user = wp_get_current_user();
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_must_enroll( $user ) ) {
            wp_send_json_error( array( 'message' => __( 'Set up two-factor authentication before changing profile details.', 'hmdia-login-registration' ) ), 403 );
        }
        $email = (string) $user->user_email;
        if ( self::profile_email_change_available( HMDIA_Registration_Settings::get_saved() ) ) {
            $email = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
            if ( ! is_email( $email ) ) {
                wp_send_json_error( array( 'message' => __( 'Enter a valid email address.', 'hmdia-login-registration' ) ) );
            }
            $owner = email_exists( $email );
            if ( $owner && absint( $owner ) !== $user_id ) {
                wp_send_json_error( array( 'message' => __( 'That email address is already in use.', 'hmdia-login-registration' ) ) );
            }
        }
        $display = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';
        if ( '' === $display ) {
            wp_send_json_error( array( 'message' => __( 'Display name cannot be empty.', 'hmdia-login-registration' ) ) );
        }
        $custom_updates = HMDIA_Registration_Registration_Fields::profile_updates();
        if ( is_wp_error( $custom_updates ) ) {
            wp_send_json_error( array( 'message' => $custom_updates->get_error_message() ) );
        }
        $email_changed = ! hash_equals( strtolower( (string) $user->user_email ), strtolower( $email ) );
        $passwordless_account = HMDIA_Registration_Settings::get( 'passwordless_enabled' ) || get_user_meta( $user_id, 'hmdia_registration_passwordless_account', true );
        if ( $email_changed && ! $passwordless_account ) {
            $current_password = HMDIA_Registration_Security::post_password( 'current_password' );
            if ( ! HMDIA_Registration_Sensitive_Actions::check_password( $current_password, $user ) ) {
                wp_send_json_error( array( 'message' => __( 'Enter your current password to request an email-address change.', 'hmdia-login-registration' ) ) );
            }
            if ( class_exists( 'HMDIA_Registration_Sensitive_Actions' ) ) {
                HMDIA_Registration_Sensitive_Actions::mark_recent( $user_id );
            }
        } elseif ( $email_changed && class_exists( 'HMDIA_Registration_Sensitive_Actions' ) ) {
            HMDIA_Registration_Sensitive_Actions::require_ajax( __( 'Confirm your identity before changing your email address.', 'hmdia-login-registration' ) );
        }

        // Profile data can update immediately, but the account email remains
        // unchanged until the owner proves control of the new address.
        $result = wp_update_user( array(
            'ID'           => $user_id,
            'first_name'   => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
            'last_name'    => isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '',
            'display_name' => $display,
        ) );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }
        if ( ! HMDIA_Registration_Registration_Fields::save_profile_updates( $user_id, $custom_updates ) ) {
            wp_send_json_error( array( 'message' => __( 'Some profile details could not be saved. Please try again.', 'hmdia-login-registration' ) ) );
        }
        if ( $email_changed ) {
            $fresh_user = get_user_by( 'id', $user_id );
            if ( ! ( $fresh_user instanceof WP_User ) || ! $this->send_email_change_verification( $fresh_user, $email ) ) {
                wp_send_json_error( array( 'message' => __( 'Your profile details were saved, but the email verification message could not be sent. Your current email address was not changed.', 'hmdia-login-registration' ) ) );
            }
            wp_send_json_success(
                array(
                    'message'       => __( 'Profile updated. Check the new email address and use the confirmation link within 30 minutes.', 'hmdia-login-registration' ),
                    'pending_email' => $email,
                    'current_email' => $fresh_user->user_email,
                )
            );
        }
        wp_send_json_success( array( 'message' => __( 'Profile updated.', 'hmdia-login-registration' ), 'current_email' => $user->user_email ) );
    }

    public function ajax_password_change() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_account' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( 'nonce', 'current_password', 'new_password', 'confirm_password' ) );
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'Please sign in again.', 'hmdia-login-registration' ) ), 401 );
        }
        $user = wp_get_current_user();
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_must_enroll( $user ) ) {
            wp_send_json_error( array( 'message' => __( 'Set up two-factor authentication before changing your password.', 'hmdia-login-registration' ) ), 403 );
        }
        if ( HMDIA_Registration_Settings::get( 'passwordless_enabled' ) ) {
            wp_send_json_error( array( 'message' => __( 'This account uses passwordless sign-in and does not have a user-managed password.', 'hmdia-login-registration' ) ) );
        }
        $current = HMDIA_Registration_Security::post_password( 'current_password' );
        $new = HMDIA_Registration_Security::post_password( 'new_password' );
        $confirm = HMDIA_Registration_Security::post_password( 'confirm_password' );
        $setting_initial_password = (bool) get_user_meta( $user->ID, 'hmdia_registration_passwordless_account', true );
        $require_current_password = (bool) HMDIA_Registration_Settings::get( 'account_require_current_password' );
        if ( $require_current_password && ! $setting_initial_password && ! HMDIA_Registration_Sensitive_Actions::check_password( $current, $user ) ) {
            wp_send_json_error( array( 'message' => __( 'Current password is incorrect.', 'hmdia-login-registration' ) ) );
        }
        if ( $require_current_password && class_exists( 'HMDIA_Registration_Sensitive_Actions' ) ) {
            if ( $setting_initial_password ) {
                HMDIA_Registration_Sensitive_Actions::require_ajax( __( 'Confirm your identity before creating a password.', 'hmdia-login-registration' ) );
            } else {
                HMDIA_Registration_Sensitive_Actions::mark_recent( $user->ID );
            }
        }
        $password_policy = class_exists( 'HMDIA_Registration_Password_Policy' ) ? HMDIA_Registration_Password_Policy::validate( $new ) : ( strlen( $new ) >= 8 ? true : new WP_Error( 'sav_password_length', __( 'Use at least 8 characters for the new password.', 'hmdia-login-registration' ) ) );
        if ( is_wp_error( $password_policy ) ) {
            wp_send_json_error( array( 'message' => $password_policy->get_error_message() ) );
        }
        if ( ! hash_equals( $new, $confirm ) ) {
            wp_send_json_error( array( 'message' => __( 'New passwords do not match.', 'hmdia-login-registration' ) ) );
        }
        if ( wp_check_password( $new, $user->user_pass, $user->ID ) ) {
            wp_send_json_error( array( 'message' => __( 'Choose a different new password.', 'hmdia-login-registration' ) ) );
        }
        wp_set_password( $new, $user->ID );
        $saved_user = get_user_by( 'id', $user->ID );
        if ( ! ( $saved_user instanceof WP_User ) || ! wp_check_password( $new, $saved_user->user_pass, $saved_user->ID ) ) {
            wp_send_json_error( array( 'message' => __( 'The new password could not be saved. Please try again.', 'hmdia-login-registration' ) ) );
        }
        delete_user_meta( $user->ID, 'hmdia_registration_passwordless_account' );
        wp_set_current_user( $user->ID );
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) ) {
            HMDIA_Registration_Features::pro_class( 'strong-auth' )::authorize_current_session_cookie( $user->ID );
        }
        // WordPress may refuse the replacement cookie when a security plugin
        // blocks this session. The password has already changed at this point.
        $cookie_allowed = null;
        $new_token      = '';
        $observe_cookie = static function ( $send, $expire = 0, $expiration = 0, $user_id = 0, $scheme = '', $token = '' ) use ( &$cookie_allowed, &$new_token, $user ) {
            if ( func_num_args() < 6 ) {
                return $send;
            }
            if ( (int) $user_id === $user->ID && $expiration > 0 ) {
                $cookie_allowed = (bool) $send;
                $new_token      = is_string( $token ) ? $token : '';
            }
            return $send;
        };
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Observe WordPress's cookie decision without changing its authentication filters.
        add_filter( 'send_auth_cookies', $observe_cookie, PHP_INT_MAX, 6 );
        try {
            wp_set_auth_cookie( $user->ID, false, is_ssl() );
        } finally {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Remove the observer after this password-change request.
            remove_filter( 'send_auth_cookies', $observe_cookie, PHP_INT_MAX );
        }
        if ( true !== $cookie_allowed ) {
            if ( '' !== $new_token ) {
                WP_Session_Tokens::get_instance( $user->ID )->destroy( $new_token );
            }
            wp_set_current_user( 0 );
        }
        if ( class_exists( 'HMDIA_Registration_Mailer' ) && is_email( $user->user_email ) ) {
            HMDIA_Registration_Mailer::send( $user->user_email, 'password_changed', HMDIA_Registration_Mailer::user_vars( $user ) );
        }
        if ( true !== $cookie_allowed ) {
            wp_send_json_success( array(
                'message'   => __( 'Your password changed, but your sign-in session was not renewed. Please sign in again with your new password.', 'hmdia-login-registration' ),
                'signed_in' => false,
            ) );
        }
        wp_send_json_success( array( 'message' => __( 'Password changed.', 'hmdia-login-registration' ), 'signed_in' => true ) );
    }

    public function ajax_logout_others() {
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_account' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        if ( ! is_user_logged_in() || ! class_exists( 'WP_Session_Tokens' ) ) {
            wp_send_json_error( array( 'message' => __( 'Session management is unavailable.', 'hmdia-login-registration' ) ) );
        }
        if ( class_exists( 'HMDIA_Registration_Sensitive_Actions' ) ) {
            HMDIA_Registration_Sensitive_Actions::require_ajax( __( 'Confirm your identity before ending other sessions.', 'hmdia-login-registration' ) );
        }
        $token = wp_get_session_token();
        if ( ! $token ) {
            wp_send_json_error( array( 'message' => __( 'The current session could not be identified.', 'hmdia-login-registration' ) ) );
        }
        WP_Session_Tokens::get_instance( get_current_user_id() )->destroy_others( $token );
        wp_send_json_success( array( 'message' => __( 'Other sessions have been logged out.', 'hmdia-login-registration' ) ) );
    }
}

