<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** The admin navigation shared by the Contact Forms and Post Submission editors. */
final class HMDIA_Registration_Form_Builder_Admin {
    const WORKSPACE_API_VERSION = 7;

    private const SETTINGS_PAGE = 'hmdia-registration-settings';

    private static function post_submission_page() {
        return defined( 'HMDIA_Post_Submission_Admin::PAGE_SLUG' ) ? HMDIA_Post_Submission_Admin::PAGE_SLUG : 'hmdia-frontend-content';
    }

    public static function post_submission_url() {
        if ( ! has_action( 'hmdia_registration_render_post_submission_builder' ) ) {
            return '';
        }
        return add_query_arg( 'page', self::post_submission_page(), admin_url( 'admin.php' ) );
    }

    public static function is_post_submission_screen() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation to a registered admin page.
        $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        return self::post_submission_page() === $page
            && self::owns_workspace()
            && has_action( 'hmdia_registration_render_post_submission_builder' );
    }

    private static function owns_workspace() {
        return true === apply_filters( 'hmdia_registration_post_submission_workspace_v2', false );
    }

    public static function enqueue_navigation_for_screen( $hook ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $core_screen = 'toplevel_page_' . self::SETTINGS_PAGE;
        $addon_screen = get_plugin_page_hookname( self::post_submission_page(), self::SETTINGS_PAGE );
        if ( ( $core_screen === $hook && self::post_submission_url() )
            || ( $addon_screen === $hook && self::is_post_submission_screen() ) ) {
            self::enqueue_navigation();
        }
        if ( $addon_screen === $hook && self::is_post_submission_screen() ) {
            self::enqueue_dashboard_styles();
            add_filter( 'admin_body_class', array( self::class, 'dashboard_body_class' ) );
        }
    }

    /** The dedicated editor renders the Core frame without booting the settings application. */
    private static function enqueue_dashboard_styles() {
        $styles = array(
            'hmdia-registration-admin' => array( 'admin.css', 'dashicons' ),
            'hmdia-registration-admin-components' => array( 'admin-components.css', 'hmdia-registration-admin' ),
            'hmdia-registration-contact-form-admin' => array( 'contact-form-admin.css', 'hmdia-registration-admin-components' ),
        );
        foreach ( $styles as $handle => $style ) {
            $asset = 'assets/css/' . $style[0];
            wp_enqueue_style(
                $handle,
                HMDIA_REGISTRATION_URL . $asset,
                array( $style[1] ),
                HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . $asset ), 0, 12 )
            );
        }
    }

    public static function dashboard_body_class( $class ) {
        return $class . ' hmdia-registration-workspace-shell';
    }

    public static function enqueue_navigation() {
        wp_enqueue_style(
            'hmdia-registration-form-builder-navigation',
            HMDIA_REGISTRATION_URL . 'assets/css/form-builder-navigation.css',
            array( 'dashicons' ),
            HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/form-builder-navigation.css' ), 0, 12 )
        );
    }

    /** Shared presentation for the Contact Forms and Post Submission editors. */
    public static function enqueue_editor_controls( $dependency ) {
        $asset = 'assets/css/form-builder-controls.css';
        wp_enqueue_style(
            'hmdia-registration-form-builder-controls',
            HMDIA_REGISTRATION_URL . $asset,
            array( $dependency ),
            HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . $asset ), 0, 12 )
        );
        self::register_editor_script( 'field-key-copy' );
        wp_enqueue_script( 'hmdia-registration-field-key-copy' );
        wp_localize_script( 'hmdia-registration-field-key-copy', 'HMDIA_Field_Key_Copy', array(
            'copy'   => __( 'Copy field key', 'hmdia-login-registration' ),
            'copied' => __( 'Copied!', 'hmdia-login-registration' ),
            'failed' => __( 'Copy failed. Copy the field key manually.', 'hmdia-login-registration' ),
        ) );
    }

    public static function register_content_editor() {
        self::register_editor_script( 'form-content-editor' );
    }

    public static function enqueue_layout_editor() {
        self::register_content_editor();
        self::register_editor_script( 'builder-inserter' );
        self::register_editor_script( 'step-editor-admin' );
        foreach ( array( 'registration-fields-admin', 'form-flows-admin' ) as $name ) {
            $asset = 'assets/css/' . $name . '.css';
            wp_enqueue_style( 'hmdia-registration-' . $name, HMDIA_REGISTRATION_URL . $asset, array( 'hmdia-registration-admin' ), self::editor_asset_version( $asset ) );
        }
    }

    public static function register_color_picker() {
        self::register_editor_script( 'admin-color-picker' );
        wp_localize_script( 'hmdia-registration-admin-color-picker', 'HMDIA_Registration_Color_Labels', array(
            'colorPickerOpacity'  => __( 'Opacity', 'hmdia-login-registration' ),
            'colorPickerHexValue' => __( 'HEX color value', 'hmdia-login-registration' ),
            'colorPickerChoose'   => __( 'Choose color', 'hmdia-login-registration' ),
        ) );
    }

    public static function enqueue_field_removal( $dependencies = array() ) {
        $style = 'assets/css/field-removal-confirmation.css';
        $script = 'assets/js/field-removal-confirmation.js';
        wp_enqueue_style( 'hmdia-registration-field-removal', HMDIA_REGISTRATION_URL . $style, array( 'hmdia-registration-admin-components' ), self::editor_asset_version( $style ) );
        wp_enqueue_script( 'hmdia-registration-field-removal', HMDIA_REGISTRATION_URL . $script, $dependencies, self::editor_asset_version( $script ), true );
        wp_localize_script( 'hmdia-registration-field-removal', 'HMDIA_Field_Removal_Text', array(
            'title'  => __( 'Remove field?', 'hmdia-login-registration' ),
            /* translators: %s: field label. */
            'copy'   => __( 'Remove “%s” from this form? Save changes to apply.', 'hmdia-login-registration' ),
            'field'  => __( 'this field', 'hmdia-login-registration' ),
            'cancel' => __( 'Cancel', 'hmdia-login-registration' ),
            'remove' => __( 'Remove', 'hmdia-login-registration' ),
        ) );
    }

    private static function register_editor_script( $name ) {
        $asset = 'assets/js/' . $name . '.js';
        wp_register_script( 'hmdia-registration-' . $name, HMDIA_REGISTRATION_URL . $asset, array(), self::editor_asset_version( $asset ), true );
    }

    private static function editor_asset_version( $asset ) {
        return HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . $asset ), 0, 12 );
    }

    public static function render_dashboard_tabs( $link_to_settings = false ) {
        $settings_url = admin_url( 'admin.php?page=' . self::SETTINGS_PAGE );
        $sections = array(
            'general'  => __( 'General', 'hmdia-login-registration' ),
            'forms'    => __( 'Forms', 'hmdia-login-registration' ),
            'emails'   => __( 'Emails', 'hmdia-login-registration' ),
            'users'    => __( 'Users', 'hmdia-login-registration' ),
            'tools'    => __( 'Tools', 'hmdia-login-registration' ),
            'addons'   => __( 'License & Add-ons', 'hmdia-login-registration' ),
        );
        ?>
        <nav class="sav-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'hmdia-login-registration' ); ?>">
            <div class="sav-tabs-list">
                <?php foreach ( $sections as $key => $label ) : ?>
                    <?php if ( $link_to_settings ) : ?>
                        <a href="<?php echo esc_url( $settings_url . ( 'forms' === $key ? '#forms-contact' : '#' . $key ) ); ?>" <?php if ( 'forms' === $key ) : ?>class="active" aria-current="page"<?php endif; ?>><?php echo esc_html( $label ); ?></a>
                    <?php else : ?>
                        <button type="button" data-tab="<?php echo esc_attr( $key ); ?>"<?php echo 'general' === $key ? ' class="active"' : ''; ?>><?php echo esc_html( $label ); ?></button>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ( ! $link_to_settings ) : ?>
                    <button type="button" class="hmdia-registration-header-feedback" data-tab="feedback"><?php esc_html_e( 'Feedback', 'hmdia-login-registration' ); ?></button>
                <?php else : ?>
                    <a class="hmdia-registration-header-feedback" href="<?php echo esc_url( $settings_url . '#feedback' ); ?>"><?php esc_html_e( 'Feedback', 'hmdia-login-registration' ); ?></a>
                <?php endif; ?>
            </div>
            <div class="hmdia-registration-header-meta">
                <a class="hmdia-registration-header-documentation" href="<?php echo esc_url( 'https://hmdia.com/docs/getting-started/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'hmdia-login-registration' ); ?><svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 2.5H3A1.5 1.5 0 0 0 1.5 4v9A1.5 1.5 0 0 0 3 14.5h9a1.5 1.5 0 0 0 1.5-1.5v-3M8 8l6.5-6.5m-5 0h5v5"/></svg><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'hmdia-login-registration' ); ?></span></a>
                <span class="hmdia-registration-header-version"><?php echo esc_html( sprintf( /* translators: %s: plugin version. */ __( 'Version %s', 'hmdia-login-registration' ), HMDIA_REGISTRATION_VERSION ) ); ?></span>
            </div>
        </nav>
        <?php
    }

    public static function render_form_tabs( $link_to_settings = false ) {
        $settings_url = admin_url( 'admin.php?page=' . self::SETTINGS_PAGE );
        $form_types = array(
            'reg'     => array( 'groups', __( 'Registration form', 'hmdia-login-registration' ), 'forms-reg' ),
            'login'   => array( 'lock', __( 'Login form', 'hmdia-login-registration' ), 'forms-login' ),
            'account' => array( 'admin-users', __( 'Account page', 'hmdia-login-registration' ), 'account' ),
            'popup'   => array( 'welcome-widgets-menus', __( 'Popup form', 'hmdia-login-registration' ), 'forms-popup' ),
            'contact' => array( 'email-alt', __( 'Form Builder', 'hmdia-login-registration' ), 'forms-contact' ),
        );
        $post_url = self::post_submission_url();
        if ( $post_url ) {
            $form_types['post-submission'] = array( 'edit-page', __( 'Post Submission', 'hmdia-login-registration' ), '' );
        }
        if ( class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
            $form_types['design-templates'] = array( 'art', __( 'Design', 'hmdia-login-registration' ), 'forms-design' );
        }
        ?>
        <nav class="sav-email-source-tabs sav-form-source-tabs" aria-label="<?php esc_attr_e( 'Form types', 'hmdia-login-registration' ); ?>">
            <?php foreach ( $form_types as $key => $type ) : ?>
                <?php if ( $link_to_settings || 'post-submission' === $key ) : ?>
                    <a href="<?php echo esc_url( 'post-submission' === $key ? $post_url : $settings_url . '#' . $type[2] ); ?>" <?php if ( $link_to_settings && 'post-submission' === $key ) : ?>class="active" aria-current="page"<?php elseif ( ! $link_to_settings ) : ?>data-sav-settings-leave="<?php esc_attr_e( 'Discard unsaved changes and open Post Submission?', 'hmdia-login-registration' ); ?>"<?php endif; ?>><span class="dashicons dashicons-<?php echo esc_attr( $type[0] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $type[1] ); ?></span></a>
                <?php else : ?>
                    <button type="button" data-form-designer-tab="<?php echo esc_attr( $key ); ?>" <?php if ( 'reg' === $key ) : ?>class="active" aria-current="page"<?php endif; ?>><span class="dashicons dashicons-<?php echo esc_attr( $type[0] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $type[1] ); ?></span></button>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <?php
    }

    public static function render_preview_toolbar( callable $controls, callable $close ) {
        ?>
        <header class="sav-form-preview-toolbar">
            <span class="sav-form-preview-toolbar-title"><?php esc_html_e( 'Preview', 'hmdia-login-registration' ); ?></span>
            <div class="sav-form-preview-meta"><?php $controls(); ?></div>
            <?php $close(); ?>
        </header>
        <?php
    }

    public static function render_post_submission_screen() {
        if ( ! current_user_can( 'manage_options' ) || ! self::is_post_submission_screen() ) {
            return;
        }
        ?>
        <hr class="wp-header-end" hidden>
        <div class="wrap sav-admin-wrap hmdia-registration-builder-screen">
            <div class="sav-admin-layout">
                <main class="sav-admin-main">
                    <?php self::render_dashboard_tabs( true ); ?>
                    <section class="sav-tab active" data-panel="forms">
                        <?php self::render_form_tabs( true ); ?>
                        <?php do_action( 'hmdia_registration_render_post_submission_builder' ); ?>
                    </section>
                </main>
            </div>
        </div>
        <?php
    }
}
