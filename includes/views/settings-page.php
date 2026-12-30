<?php
// Rendered in HMDIA_Registration_Settings::page() after the capability and wizard checks.
if ( ! defined( 'ABSPATH' ) || ! isset( $this ) || ! ( $this instanceof HMDIA_Registration_Settings ) ) {
    exit;
}

        $is_pro = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled();
        // The License section is always part of Core. Pro only supplies its
        // commercial state/actions through the extension API. Keeping this
        // snapshot at page scope lets License & Addons clearly distinguish Free,
        // Pro-installed-awaiting-activation, and Pro-active states.
        $license_snapshot = class_exists( 'HMDIA_Registration_Features' ) ? HMDIA_Registration_Features::license_snapshot() : array();
        $pro_installed = ! empty( $license_snapshot['installed'] );
        $import_error_code = isset( $_GET['import_error'] ) ? sanitize_key( wp_unslash( $_GET['import_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $validation_error_code = isset( $_GET['validation_error'] ) ? sanitize_key( wp_unslash( $_GET['validation_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $import_error_messages = array(
            'missing_file'        => __( 'Choose a JSON settings file to import.', 'hmdia-login-registration' ),
            'upload_failed'       => __( 'The settings file could not be uploaded. Please try again.', 'hmdia-login-registration' ),
            'file_too_large'      => __( 'The settings file is too large. The maximum size is 2 MB.', 'hmdia-login-registration' ),
            'invalid_type'        => __( 'Choose a valid .json settings file exported by HMDIA Login & Registration.', 'hmdia-login-registration' ),
            'read_failed'         => __( 'The settings file could not be read.', 'hmdia-login-registration' ),
            'invalid_json'        => __( 'The settings file does not contain valid JSON.', 'hmdia-login-registration' ),
            'invalid_format'      => __( 'This is not an HMDIA Login & Registration settings export.', 'hmdia-login-registration' ),
            'unsupported_version' => __( 'This settings export uses a newer format and cannot be imported by this plugin version.', 'hmdia-login-registration' ),
            'empty_settings'      => __( 'The settings export does not contain any supported settings.', 'hmdia-login-registration' ),
            'invalid_settings'    => __( 'The settings export contains an invalid value and was not imported.', 'hmdia-login-registration' ),
            'contact_schema_mismatch' => __( 'The Contact Form fields do not match this export. Match its fields before importing form steps and conditions.', 'hmdia-login-registration' ),
            'invalid_form_flow_import' => __( 'The exported form steps or conditions are invalid. No settings were imported.', 'hmdia-login-registration' ),
            'forbidden_form_flow_import' => __( 'You are not allowed to import form steps or conditions.', 'hmdia-login-registration' ),
        );
        $validation_error_messages = array(
            'trusted_proxy' => __( 'Proxy settings were not saved. Enter valid trusted IP addresses or CIDRs.', 'hmdia-login-registration' ),
            'secret_encryption' => __( 'Settings were not saved because secure secret encryption is unavailable. Enable OpenSSL with AES-256-GCM on the server and try again.', 'hmdia-login-registration' ),
            'two_factor_method'       => __( 'Two-factor authentication was not saved. Enable at least one method before saving.', 'hmdia-login-registration' ),
            'two_factor_requirements' => __( 'Two-factor authentication was not saved. Select at least one role or choose “Optional for everyone”.', 'hmdia-login-registration' ),
            'wordpress_login_destination' => __( 'The WordPress login redirect could not be enabled. Make sure the login destination is published.', 'hmdia-login-registration' ),
            'wordpress_login_account' => __( 'The WordPress login redirect could not be enabled. Choose a public login destination other than the private HMDIA Account page.', 'hmdia-login-registration' ),
            'auth_page_login' => __( 'Page Setup was not saved. The selected Login page contains a different HMDIA form. Choose a page containing [hmdia_login].', 'hmdia-login-registration' ),
            'auth_page_register' => __( 'Page Setup was not saved. The selected Registration page contains a different HMDIA form. Choose a page containing [hmdia_register].', 'hmdia-login-registration' ),
            'auth_page_password_reset' => __( 'Page Setup was not saved. The selected Password reset page contains a different HMDIA form. Choose a page containing [hmdia_reset_password].', 'hmdia-login-registration' ),
            'auth_page_account' => __( 'Page Setup was not saved. The selected Account page contains a different HMDIA form. Choose a page containing [hmdia_account].', 'hmdia-login-registration' ),
            'protected_page_roles'    => __( 'Access Control was not saved. Select at least one allowed role, or choose “Any logged-in user”.', 'hmdia-login-registration' ),
            'reg_terms_url_required'  => __( 'Forms settings were not saved. Select a Terms page while “Show accept terms” is enabled.', 'hmdia-login-registration' ),
            'reg_login_url_required'  => __( 'Forms settings were not saved. Select a Login page while “Already have an account?” is enabled.', 'hmdia-login-registration' ),
            'login_register_url_required' => __( 'Forms settings were not saved. Select a Registration page while “Don’t have an account?” is enabled.', 'hmdia-login-registration' ),
            'form_destination_unavailable' => __( 'Forms settings were not saved. Reload the settings and select a published page.', 'hmdia-login-registration' ),
        );
        ?>
        <hr class="wp-header-end" hidden>
        <div class="wrap sav-admin-wrap">
            <div class="sav-admin-layout">
                <main class="sav-admin-main">
                    <?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                        <div class="notice notice-success inline is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'hmdia-login-registration' ); ?></p></div>
                    <?php elseif ( isset( $_GET['imported'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                        <div class="notice notice-success inline is-dismissible"><p><?php esc_html_e( 'Settings imported successfully. Site-specific and sensitive data was preserved.', 'hmdia-login-registration' ); ?></p></div>
                    <?php elseif ( $import_error_code ) : ?>
                        <div class="notice notice-error inline is-dismissible"><p><?php echo esc_html( isset( $import_error_messages[ $import_error_code ] ) ? $import_error_messages[ $import_error_code ] : __( 'The settings file could not be imported.', 'hmdia-login-registration' ) ); ?></p></div>
                    <?php elseif ( $validation_error_code ) : ?>
                        <div class="notice notice-error inline is-dismissible"><p><?php echo esc_html( isset( $validation_error_messages[ $validation_error_code ] ) ? $validation_error_messages[ $validation_error_code ] : __( 'The settings could not be saved. Review the highlighted fields and try again.', 'hmdia-login-registration' ) ); ?></p></div>
                    <?php elseif ( isset( $_GET['reset'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                        <div class="notice notice-success inline is-dismissible"><p><?php esc_html_e( 'Settings reset to defaults.', 'hmdia-login-registration' ); ?></p></div>
                    <?php elseif ( isset( $_GET['emergency_reset'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                        <div class="notice notice-success inline is-dismissible"><p><?php esc_html_e( 'Authentication restrictions were disabled. Users, pages, design settings, activity records, and connection credentials were preserved.', 'hmdia-login-registration' ); ?></p></div>
                    <?php elseif ( isset( $_GET['registration_decision'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                        <div class="notice notice-success inline is-dismissible"><p><?php echo esc_html( 'approved' === sanitize_key( wp_unslash( $_GET['registration_decision'] ) ) ? __( 'The registration was approved and the user was notified.', 'hmdia-login-registration' ) : __( 'The registration was rejected.', 'hmdia-login-registration' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice chooses between fixed translated messages and escapes output; this parameter cannot perform a registration decision. ?></p></div>
                    <?php endif; ?>

                    <form id="sav-import-settings-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="hmdia_registration_save_settings">
                        <input type="hidden" name="sav_active_tab" value="tools">
                        <input type="hidden" name="sav_import_settings" value="1">
                        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'sav_save_settings' ) ); ?>">
                    </form>

                    <form id="sav-emergency-reset-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="hmdia_registration_emergency_reset">
                        <?php wp_nonce_field( 'sav_emergency_reset' ); ?>
                    </form>

                    <form id="sav-temp-access-form-owner" action="#" method="post"></form>

                    <?php // Independent native form: page recovery must keep working even if admin JavaScript fails. ?>
                    <form id="sav-create-missing-pages-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="hmdia_registration_create_missing_pages">
                        <?php wp_nonce_field( 'sav_create_missing_pages' ); ?>
                    </form>

                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sav-settings-form">
                        <input type="hidden" name="action" value="hmdia_registration_save_settings">
                        <input type="hidden" name="sav_active_tab" value="general" data-sav-active-tab>
                        <input type="hidden" name="hmdia_design_return" value="" data-hmdia-design-return>
                        <input type="hidden" name="hmdia_account_return" value="" data-hmdia-account-return>
                        <input type="hidden" name="sav_reset_section" value="" data-sav-reset-section-input>
                        <?php wp_nonce_field( 'sav_save_settings' ); ?>
                        <input type="hidden" name="hmdia_settings_begin" value="1">
                        <?php HMDIA_Registration_Form_Builder_Admin::render_dashboard_tabs(); ?>
                        <?php $this->render_sqlite_compatibility_notice(); ?>
                        <?php $this->render_cache_notice(); ?>
                        <div class="sav-settings-save-bar" data-sav-settings-save-bar hidden style="display:none!important" role="group" aria-label="<?php esc_attr_e( 'Save settings', 'hmdia-login-registration' ); ?>">
                            <button type="button" class="button" data-sav-settings-cancel><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button>
                            <button type="submit" class="button button-primary sav-settings-save" data-sav-save-settings><span data-sav-save-label><?php esc_html_e( 'Save Changes', 'hmdia-login-registration' ); ?></span></button>
                        </div>
                        <noscript><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'hmdia-login-registration' ); ?></button></noscript>

                        <section class="sav-tab active" data-panel="general">
                            <div class="sav-general-settings-workspace" data-general-settings-workspace>
                                <div class="sav-settings-sidebar sav-general-settings-sidebar">
                                <nav class="sav-general-settings-nav" aria-label="General settings sections">
                                    <button type="button" class="<?php echo $this->requested_general_addon() ? '' : 'active'; ?>" data-general-settings-tab="setup" aria-selected="<?php echo $this->requested_general_addon() ? 'false' : 'true'; ?>"><span class="dashicons dashicons-admin-home" aria-hidden="true"></span><span><?php esc_html_e( 'Setup', 'hmdia-login-registration' ); ?></span></button>
                                    <?php $this->general_addon_nav( 'setup' ); ?>
                                    <button type="button" data-general-settings-tab="authentication" aria-selected="false"><span class="dashicons dashicons-lock" aria-hidden="true"></span><span><?php esc_html_e( 'Authentication', 'hmdia-login-registration' ); ?></span></button>
                                    <?php $this->general_addon_nav( 'authentication' ); ?>
                                    <button type="button" data-general-settings-tab="access" aria-selected="false"><span class="dashicons dashicons-privacy" aria-hidden="true"></span><span><?php esc_html_e( 'Access Control', 'hmdia-login-registration' ); ?></span></button>
                                    <?php $this->general_addon_nav( 'access' ); ?>
                                    <button type="button" data-general-settings-tab="spam" aria-selected="false"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Captcha', 'hmdia-login-registration' ); ?></span></button>
                                    <?php $this->general_addon_nav( 'spam' ); ?>
                                    <button type="button" data-general-settings-tab="sms" aria-selected="false"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span><span><?php esc_html_e( 'SMS', 'hmdia-login-registration' ); ?></span></button>
                                    <?php $this->general_addon_nav( 'sms' ); ?>
                                    <button type="button" data-general-settings-tab="security" aria-selected="false"><span class="dashicons dashicons-shield" aria-hidden="true"></span><span><?php esc_html_e( 'Sessions', 'hmdia-login-registration' ); ?></span></button>
                                    <?php $this->general_addon_nav( 'security' ); ?>
                                </nav>
                                </div>

                                <div class="sav-general-settings-content">
                                    <?php
                                    $primary_authentication = (string) self::get( 'primary_authentication' );
                                    $two_factor_available = $is_pro || HMDIA_Registration_Features::available( 'email-two-factor' ) || HMDIA_Registration_Features::available( 'authenticator-two-factor' );
                                    $default_signin_method = (string) self::get( 'default_signin_method' );
                                    $passkey_default_available = self::primary_passkey_available_for_default( true );
                                    $passkey_primary_selected = self::primary_passkey_selected_in_admin() && self::primary_passkey_available_for_default();
                                    if ( $passkey_primary_selected && 'passkey' === self::get_saved( 'default_signin_method' ) ) { $default_signin_method = 'passkey'; }
                                    $signin_password_enabled = (bool) self::get( 'signin_password_enabled' );
                                    $signin_email_code_enabled = (bool) self::get( 'signin_email_code_enabled' );
                                    $signin_magic_link_enabled = (bool) self::get( 'signin_magic_link_enabled' );
                                    $signin_sms_enabled = (bool) self::get( 'signin_sms_enabled' );
                                    $registration_method = (string) self::get( 'registration_method' );
                                    $registration_ui_method = in_array( $registration_method, array( 'email_code', 'magic_link' ), true ) ? 'passwordless' : $registration_method;
                                    $registration_verification_method = (string) self::get( 'registration_verification_method' );
                                    $passwordless_enabled = ! $signin_password_enabled;
                                    $passwordless_method = $passwordless_enabled ? ( 'sms_code' === $default_signin_method ? 'sms' : ( 'magic_link' === $default_signin_method ? 'link' : 'code' ) ) : '';
                                    $password_registration = 'password' === $registration_method;
                                    $show_otp_settings = $signin_email_code_enabled || in_array( $registration_method, array( 'email_code', 'sms_code' ), true ) || ( $password_registration && in_array( $registration_verification_method, array( 'email_otp', 'sms_otp' ), true ) );
                                    $show_registration_sms_message = 'sms_code' === $registration_method || (bool) self::get( 'two_factor_sms_enabled' );
                                    $show_code_delivery_settings = $show_otp_settings || $show_registration_sms_message;
                                    $show_password_code_settings = $show_code_delivery_settings || $password_registration;
                                    $sms_configured = class_exists( 'HMDIA_Registration_SMS' ) && HMDIA_Registration_SMS::configured();
                                    ?>
                                    <section class="sav-general-settings-panel<?php echo $this->requested_general_addon() ? '' : ' active'; ?>" data-general-settings-panel="setup" <?php echo $this->requested_general_addon() ? 'hidden' : ''; ?>>
                                        <h2 class="sav-setup-panel-heading"><span><?php esc_html_e( 'Setup', 'hmdia-login-registration' ); ?></span><a class="sav-run-setup-wizard" href="<?php echo esc_url( $this->setup_wizard_url() ); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><span><?php esc_html_e( 'Run Setup Wizard', 'hmdia-login-registration' ); ?></span><span class="dashicons dashicons-arrow-right-alt2 sav-run-setup-wizard-arrow" aria-hidden="true"></span></a></h2>
                                        <div class="sav-general-block sav-auth-pages-setup">
                                            <div class="sav-auth-pages-intro">
                                                <div>
                                                    <h3 class="sav-option-label-line"><span><?php esc_html_e( 'Page Setup', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'auth_pages_setup', __( 'Page Setup', 'hmdia-login-registration' ), __( 'Use an existing public page with the matching shortcode, create individual pages, or create all missing pages. You can add more pages later.', 'hmdia-login-registration' ) ); ?></h3>
                                                </div>
                                            </div>
                                            <?php
                                            $sav_setup_pages = HMDIA_Registration_Compatibility::get_posts(
                                                array(
                                                    'post_type'      => 'page',
                                                    'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
                                                    'posts_per_page' => -1,
                                                    'orderby'        => 'title',
                                                    'order'          => 'ASC',
                                                    'no_found_rows'  => true,
                                                )
                                            );
                                            $sav_setup_page_ids = array_map( 'absint', wp_list_pluck( $sav_setup_pages, 'ID' ) );
                                            $sav_page_fields = array(
                                                'login_page_id'          => array( __( 'Login', 'hmdia-login-registration' ), '[hmdia_login]', 'hmdia_registration_login', 'login', 'login' ),
                                                'registration_page_id'   => array( __( 'Registration', 'hmdia-login-registration' ), '[hmdia_register]', 'hmdia_registration_register', 'registration', 'register' ),
                                                'password_reset_page_id' => array( __( 'Password reset', 'hmdia-login-registration' ), '[hmdia_reset_password]', 'hmdia_registration_reset_password', 'password_reset', 'password_reset' ),
                                                'account_page_id'        => array( __( 'Account', 'hmdia-login-registration' ), '[hmdia_account]', 'hmdia_registration_account', 'account', 'account' ),
                                            );
                                            $sav_redirect_page_status = self::admin_auth_page_status();
                                            $sav_page_issue = false;
                                            $sav_redirect_enabled = (bool) self::get( 'redirect_wordpress_auth_to_hmdia' );
                                            $sav_login_page_ready = self::admin_login_page_ready( $sav_redirect_page_status );
                                            $sav_show_redirect_toggle = $sav_login_page_ready || $sav_redirect_enabled;
                                            $sav_redirect_destination = self::wordpress_login_redirect_destination_status();
                                            $sav_redirect_uses_login_page = empty( $sav_redirect_destination['ready'] ) || absint( self::get( 'login_page_id' ) ) === $sav_redirect_destination['page_id'];
                                            $sav_missing_auth_pages = array();
                                            ?>
                                            <div class="sav-page-setup-list" data-sav-page-setup-list>
                                                <?php foreach ( $sav_page_fields as $sav_page_setting => $sav_page_config ) :
                                                    $sav_page_type = $sav_page_config[3];
                                                    $sav_page_state = isset( $sav_redirect_page_status[ $sav_page_type ] ) ? $sav_redirect_page_status[ $sav_page_type ] : array();
                                                    $sav_page_required = ! empty( $sav_page_state['required'] );
                                                    $sav_page_ready = ! empty( $sav_page_state['published'] ) && empty( $sav_page_state['password_protected'] ) && ! empty( $sav_page_state['has_shortcode'] );
                                                    $sav_page_id = absint( self::get( $sav_page_setting ) );
                                                    $sav_current_page = $sav_page_id ? get_post( $sav_page_id ) : null;
                                                    $sav_view_url = self::admin_auth_page_view_url( $sav_page_id );
                                                    $sav_current_page_name = $sav_current_page instanceof WP_Post && 'page' === $sav_current_page->post_type
                                                        ? ( $sav_current_page->post_title ? $sav_current_page->post_title : sprintf( /* translators: 1: sav page id. */ __( '(no title) #%d', 'hmdia-login-registration' ), $sav_page_id ) )
                                                        : __( 'Not configured', 'hmdia-login-registration' );
                                                    if ( ! $sav_page_id ) {
                                                        $sav_page_status_label = __( 'Not configured', 'hmdia-login-registration' );
                                                        $sav_page_row_class = 'is-optional';
                                                        $sav_page_status_icon = 'dashicons-minus';
                                                    } elseif ( $sav_page_ready ) {
                                                        $sav_page_status_label = __( 'Ready', 'hmdia-login-registration' );
                                                        $sav_page_row_class = 'is-ready';
                                                        $sav_page_status_icon = 'dashicons-yes-alt';
                                                    } elseif ( empty( $sav_page_state['published'] ) ) {
                                                        $sav_page_status_label = __( 'Not published', 'hmdia-login-registration' );
                                                        $sav_page_row_class = 'is-missing';
                                                        $sav_page_status_icon = 'dashicons-warning';
                                                    } elseif ( ! empty( $sav_page_state['password_protected'] ) ) {
                                                        $sav_page_status_label = __( 'Password protected', 'hmdia-login-registration' );
                                                        $sav_page_row_class = 'is-missing';
                                                        $sav_page_status_icon = 'dashicons-warning';
                                                    } else {
                                                        $sav_page_status_label = __( 'Missing shortcode', 'hmdia-login-registration' );
                                                        $sav_page_row_class = 'is-missing';
                                                        $sav_page_status_icon = 'dashicons-warning';
                                                    }
                                                    if ( ! $sav_page_ready ) {
                                                        $sav_missing_auth_pages[] = $sav_page_config[4];
                                                        $sav_page_issue = $sav_page_issue || $sav_page_id;
                                                    }
                                                ?>
                                                    <div class="sav-page-setup-row <?php echo esc_attr( $sav_page_row_class ); ?>" data-sav-page-setup-row="<?php echo esc_attr( $sav_page_type ); ?>" data-sav-auth-page-requirement="<?php echo esc_attr( $sav_page_type ); ?>" data-sav-required-shortcode="<?php echo esc_attr( $sav_page_config[1] ); ?>" data-sav-page-required="<?php echo $sav_page_required ? '1' : '0'; ?>">
                                                        <div class="sav-page-setup-name">
                                                            <strong><?php echo esc_html( $sav_page_config[0] ); ?></strong>
                                                            <?php self::page_shortcode_control( $sav_page_config[1] ); ?>
                                                        </div>
                                                        <div class="sav-page-setup-assignment">
                                                            <div class="sav-page-setup-selected">
                                                                <span class="sav-page-setup-current" data-sav-page-current-name><?php echo esc_html( $sav_current_page_name ); ?></span>
                                                                <?php self::page_link_controls( $sav_page_config[0], $sav_view_url, self::admin_auth_page_edit_url( $sav_page_id ) ); ?>
                                                            </div>
                                                            <span class="sav-page-setup-status"><span class="dashicons <?php echo esc_attr( $sav_page_status_icon ); ?>" aria-hidden="true"></span><span data-sav-auth-page-message><?php echo esc_html( $sav_page_status_label ); ?></span></span>
                                                        </div>
                                                        <div class="hmdia-page-actions">
                                                            <button type="button" class="button sav-page-setup-change" data-sav-page-change aria-expanded="false"><?php echo esc_html( $sav_page_id ? __( 'Change', 'hmdia-login-registration' ) : __( 'Choose page', 'hmdia-login-registration' ) ); ?></button>
                                                            <button type="submit" form="sav-create-missing-pages-form" class="button button-primary" name="hmdia_create_page" value="<?php echo esc_attr( $sav_page_type ); ?>" data-hmdia-create-one <?php echo $sav_page_id ? 'hidden' : ''; ?>><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Create', 'hmdia-login-registration' ); ?></button>
                                                        </div>
                                                        <div class="sav-page-setup-picker" data-sav-page-picker hidden>
                                                            <label class="sav-field sav-auth-page-select <?php echo 'password_reset_page_id' === $sav_page_setting && self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" <?php echo 'password_reset_page_id' === $sav_page_setting ? 'data-sav-password-option' : ''; ?>>
                                                                <span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: 1: strtolower sav page config 0. */ __( 'Choose the %s page', 'hmdia-login-registration' ), strtolower( $sav_page_config[0] ) ) ); ?></span>
                                                                <select name="sav[<?php echo esc_attr( $sav_page_setting ); ?>]" data-sav-auth-page-select="<?php echo esc_attr( $sav_page_type ); ?>" data-sav-create-page-key="<?php echo esc_attr( $sav_page_config[4] ); ?>">
                                                                    <option value="0"><?php esc_html_e( 'Not configured', 'hmdia-login-registration' ); ?></option>
                                                                    <?php if ( $sav_page_id && ! in_array( $sav_page_id, $sav_setup_page_ids, true ) ) : ?>
                                                                        <option selected value="<?php echo esc_attr( $sav_page_id ); ?>" data-sav-page-ready="0"><?php esc_html_e( 'Unavailable page', 'hmdia-login-registration' ); ?></option>
                                                                    <?php endif; ?>
                                                                    <?php foreach ( $sav_setup_pages as $sav_setup_page ) :
                                                                        $sav_setup_page_status = (string) get_post_status( $sav_setup_page );
                                                                        $sav_setup_page_has_shortcode = HMDIA_Registration_Auth_Pages::has_shortcode( $sav_setup_page, $sav_page_config[2] );
                                                                        $sav_setup_page_password_protected = '' !== $sav_setup_page->post_password;
                                                                        $sav_setup_page_ready = 'publish' === $sav_setup_page_status && ! $sav_setup_page_password_protected && $sav_setup_page_has_shortcode;
                                                                        $sav_setup_page_url = self::admin_auth_page_view_url( $sav_setup_page->ID );
                                                                        $sav_setup_page_label = $sav_setup_page->post_title ? $sav_setup_page->post_title : sprintf( /* translators: 1: sav setup page->ID. */ __( '(no title) #%d', 'hmdia-login-registration' ), $sav_setup_page->ID );
                                                                        if ( 'publish' !== $sav_setup_page_status ) {
                                                                            $sav_setup_page_label .= ' — ' . ucfirst( $sav_setup_page_status ? $sav_setup_page_status : __( 'Unavailable', 'hmdia-login-registration' ) );
                                                                        } elseif ( $sav_setup_page_password_protected ) {
                                                                            $sav_setup_page_label .= ' — ' . __( 'Password protected', 'hmdia-login-registration' );
                                                                        } elseif ( ! $sav_setup_page_has_shortcode ) {
                                                                            $sav_setup_page_label .= ' — ' . sprintf( /* translators: 1: sav page config 1. */ __( 'Missing %s', 'hmdia-login-registration' ), $sav_page_config[1] );
                                                                        }
                                                                    ?>
                                                                        <option value="<?php echo esc_attr( $sav_setup_page->ID ); ?>" data-sav-page-title="<?php echo esc_attr( $sav_setup_page->post_title ); ?>" data-sav-page-edit="<?php echo esc_url( self::admin_auth_page_edit_url( $sav_setup_page->ID ) ); ?>" data-sav-page-status="<?php echo esc_attr( $sav_setup_page_status ); ?>" data-sav-page-shortcode="<?php echo $sav_setup_page_has_shortcode ? '1' : '0'; ?>" data-sav-page-password-protected="<?php echo $sav_setup_page_password_protected ? '1' : '0'; ?>" data-sav-page-ready="<?php echo $sav_setup_page_ready ? '1' : '0'; ?>" data-sav-page-url="<?php echo esc_url( $sav_setup_page_url ); ?>" <?php selected( $sav_page_id, $sav_setup_page->ID ); ?>><?php echo esc_html( $sav_setup_page_label ); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </label>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php $this->render_auth_forms_link_hint( $sav_redirect_page_status ); ?>
                                            <div class="sav-page-setup-footer">
                                                <p class="sav-auth-redirect-message <?php echo $sav_page_issue ? 'is-blocked' : ( $sav_missing_auth_pages ? 'is-optional' : 'is-ready' ); ?>" data-sav-auth-redirect-message aria-live="polite">
                                                    <?php echo $sav_page_issue ? esc_html__( 'Some HMDIA pages still need attention.', 'hmdia-login-registration' ) : ( $sav_missing_auth_pages ? esc_html__( 'You can add more pages later.', 'hmdia-login-registration' ) : esc_html__( 'All HMDIA pages are ready.', 'hmdia-login-registration' ) ); ?>
                                                </p>
                                                <div class="sav-page-setup-actions">
                                                    <button type="button" class="button sav-check-page-status" data-sav-check-page-status><span class="dashicons dashicons-update" aria-hidden="true"></span><span data-sav-check-page-status-label><?php esc_html_e( 'Check page status', 'hmdia-login-registration' ); ?></span></button>
                                                    <button type="submit" form="sav-create-missing-pages-form" class="button button-primary sav-create-missing-pages" data-sav-create-missing-pages data-sav-missing-page-count="<?php echo esc_attr( count( $sav_missing_auth_pages ) ); ?>" <?php echo empty( $sav_missing_auth_pages ) ? 'hidden' : ''; ?>><?php esc_html_e( 'Create all missing pages', 'hmdia-login-registration' ); ?></button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="sav-general-block sav-wordpress-auth-redirect-card" data-sav-wordpress-auth-redirect <?php echo $sav_redirect_enabled ? 'data-redirect-saved' : ''; ?> <?php echo $sav_show_redirect_toggle ? '' : 'hidden'; ?>>
                                            <input type="hidden" name="sav[redirect_wordpress_auth_to_hmdia_present]" value="1" <?php disabled( ! $sav_show_redirect_toggle ); ?>>
                                            <label class="sav-toggle-row sav-auth-redirect-toggle-row">
                                                <span class="sav-option-label-line"><span><strong><?php esc_html_e( 'Redirect default WordPress login page', 'hmdia-login-registration' ); ?></strong></span><?php $this->info_help( 'auth_redirect' ); ?></span>
                                                <span class="sav-switch"><input type="checkbox" name="sav[redirect_wordpress_auth_to_hmdia]" value="1" data-sav-auth-redirect-toggle aria-label="<?php esc_attr_e( 'Redirect default WordPress login page', 'hmdia-login-registration' ); ?>" <?php checked( $sav_redirect_enabled ); ?> <?php disabled( ! $sav_show_redirect_toggle ); ?>><i></i></span>
                                            </label>
                                            <?php $this->render_login_redirect_warning( 'setup' ); ?>
                                            <?php if ( $sav_redirect_enabled && $sav_redirect_uses_login_page ) :
                                                $sav_login_page_missing = __( 'Your login page is missing, so this redirect is not working.', 'hmdia-login-registration' );
                                                $sav_login_page_not_ready = __( 'Your login page is not ready. Fix the page or turn off this redirect.', 'hmdia-login-registration' );
                                            ?>
                                                <p class="hmdia-redirect-note" data-hmdia-redirect-note data-missing="<?php echo esc_attr( $sav_login_page_missing ); ?>" data-not-ready="<?php echo esc_attr( $sav_login_page_not_ready ); ?>" <?php echo $sav_login_page_ready ? 'hidden' : ''; ?>><?php echo esc_html( in_array( $sav_redirect_page_status['login']['status'], array( '', 'trash' ), true ) ? $sav_login_page_missing : $sav_login_page_not_ready ); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="sav-general-block sav-setup-redirects-card">
                                            <h3 class="sav-option-heading-line"><span><?php esc_html_e( 'Redirects', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'redirects_group' ); ?></h3>
                                            <?php
                                            $sav_default_account_page_id = absint( self::get( 'account_page_id' ) );
                                            $sav_default_login_page_id   = absint( self::get( 'login_page_id' ) );
                                            $sav_default_redirects_applied = $sav_default_account_page_id > 0
                                                && $sav_default_login_page_id > 0
                                                && 'internal' === sanitize_key( (string) self::get( 'redirect_after_registration_type' ) )
                                                && $sav_default_account_page_id === absint( self::get( 'redirect_after_registration_page_id' ) )
                                                && 'internal' === sanitize_key( (string) self::get( 'redirect_after_login_type' ) )
                                                && $sav_default_account_page_id === absint( self::get( 'redirect_after_login_page_id' ) )
                                                && 'internal' === sanitize_key( (string) self::get( 'redirect_after_logout_type' ) )
                                                && $sav_default_login_page_id === absint( self::get( 'redirect_after_logout_page_id' ) );
                                            ?>
                                            <div class="sav-grid two compact sav-control-grid sav-redirect-destination-grid"><?php
                                                $this->redirect_destination_field( 'redirect_after_registration', 'After registration' );
                                                $this->redirect_destination_field( 'redirect_after_login', 'After sign-in' );
                                                $this->redirect_destination_field( 'redirect_after_logout', 'After logout' );
                                            ?>
                                                <div class="sav-default-redirect-actions" data-sav-default-redirect-actions <?php echo $sav_default_redirects_applied ? 'hidden' : ''; ?>>
                                                    <button type="button" class="button sav-apply-default-redirects" data-sav-apply-default-redirects><?php esc_html_e( 'Apply HMDIA default redirects', 'hmdia-login-registration' ); ?></button>
                                                </div>
                                            </div>
                                            <div class="sav-inline-notice sav-default-redirect-notice" data-sav-default-redirect-notice hidden aria-live="polite"></div>
                                        </div>
                                        <div class="sav-general-block sav-role-redirects-card">
                                            <div class="sav-settings-fold sav-role-fold">
                                                <h3 class="sav-auth-fold-heading">
                                                    <button type="button" class="sav-auth-fold-trigger" aria-expanded="true" aria-controls="sav-role-redirect-options"><?php esc_html_e( 'Redirects by role', 'hmdia-login-registration' ); ?></button>
                                                    <?php
                                                    $this->info_help(
                                                        'redirects_by_role',
                                                        __( 'Redirects by role', 'hmdia-login-registration' ),
                                                        array( __( 'Choose where users go after registration or sign-in based on their role. Each setting overrides its general redirect.', 'hmdia-login-registration' ) ),
                                                        true
                                                    );
                                                    ?>
                                                    <span class="sav-auth-fold-summary" hidden
                                                        data-both-off="<?php esc_attr_e( 'Both off', 'hmdia-login-registration' ); ?>"
                                                        data-both-on="<?php esc_attr_e( 'Both on', 'hmdia-login-registration' ); ?>"
                                                        data-registration-only="<?php esc_attr_e( 'Registration only', 'hmdia-login-registration' ); ?>"
                                                        data-login-only="<?php esc_attr_e( 'Sign-in only', 'hmdia-login-registration' ); ?>"></span>
                                                    <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                                                </h3>
                                                <div id="sav-role-redirect-options" class="sav-auth-fold-body">
                                                    <?php $this->registration_role_redirect_fields(); ?>
                                                    <?php $this->login_role_redirect_fields(); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </section>

                                    <section class="sav-general-settings-panel" data-general-settings-panel="authentication" hidden>
                                        <h2><?php esc_html_e( 'Authentication', 'hmdia-login-registration' ); ?></h2>
                                        <div class="sav-general-block sav-registration-verification-card sav-auth-method-group" data-sav-simple-auth>
                                            <div class="sav-auth-method-group-head">
                                                <h3 class="sav-option-heading-line">
                                                    <span><?php esc_html_e( 'Registration', 'hmdia-login-registration' ); ?></span>
                                                    <?php $this->info_help(
                                                        'registration_methods_group',
                                                        __( 'Registration', 'hmdia-login-registration' ),
                                                        array(
                                                            __( 'Choose how users register and verify their accounts. Administrator approval can be configured separately.', 'hmdia-login-registration' ),
                                                        )
                                                    ); ?>
                                                </h3>
                                            </div>
                                            <div class="sav-auth-settings-preview-layout sav-auth-registration-preview-layout">
                                                <div class="sav-auth-settings-column">
                                                    <?php HMDIA_Registration_Restrictions::render_pause(); ?>
                                                    <div class="sav-grid three sav-simple-auth-grid sav-registration-method-grid">
                                                        <label class="sav-field">
                                                            <span><?php esc_html_e( 'Registration method', 'hmdia-login-registration' ); ?></span>
                                                            <select name="sav[registration_method]" data-sav-registration-method>
                                                                <option value="password" <?php selected( $registration_ui_method, 'password' ); ?>><?php esc_html_e( 'Email & Password', 'hmdia-login-registration' ); ?></option>
                                                                <option value="passwordless" <?php selected( $registration_ui_method, 'passwordless' ); ?> <?php if ( ! $is_pro ) : ?>data-sav-pro-feature="<?php esc_attr_e( 'Passwordless Registration', 'hmdia-login-registration' ); ?>"<?php endif; ?> <?php disabled( ! $is_pro ); ?>><?php esc_html_e( 'Passwordless', 'hmdia-login-registration' ); ?></option>
                                                                <option value="sms_code" <?php selected( $registration_ui_method, 'sms_code' ); ?> <?php if ( ! $is_pro ) : ?>data-sav-pro-feature="<?php esc_attr_e( 'Phone number', 'hmdia-login-registration' ); ?>"<?php elseif ( ! $sms_configured ) : ?>data-sav-sms-needs-configuration="1"<?php endif; ?> <?php disabled( ! $is_pro ); ?>><?php esc_html_e( 'Phone number', 'hmdia-login-registration' ); ?></option>
                                                            </select>
                                                        </label>
                                                        <div class="sav-registration-role-control">
                                                            <?php $this->select_field( 'registration_role', __( 'User Role After Registration', 'hmdia-login-registration' ), self::registration_role_options() ); ?>
                                                            <?php HMDIA_Registration_Forms::role_notice(); ?>
                                                        </div>
                                                        <div class="sav-field" data-sav-registration-verification-wrap>
                                                            <span class="sav-option-label-line">
                                                                <label for="hmdia-registration-verification-method"><?php esc_html_e( 'New user verification', 'hmdia-login-registration' ); ?></label>
                                                                <?php $this->info_help( 'registration_verification_method', __( 'New user verification', 'hmdia-login-registration' ), array( __( 'Choose how new users verify their email address or phone number during registration.', 'hmdia-login-registration' ) ), true ); ?>
                                                            </span>
                                                            <select id="hmdia-registration-verification-method" name="sav[registration_verification_method]" data-sav-registration-verification-method <?php disabled( 'sms_code' === $registration_ui_method ); ?>>
                                                                <option value="none" data-sav-password-registration-verification <?php selected( $registration_verification_method, 'none' ); ?> <?php echo 'password' === $registration_ui_method ? '' : 'hidden disabled'; ?>><?php esc_html_e( 'None', 'hmdia-login-registration' ); ?></option>
                                                                <option value="email_otp" data-sav-email-registration-verification <?php selected( $registration_verification_method, 'email_otp' ); ?> <?php echo 'sms_code' === $registration_ui_method ? 'hidden disabled' : ''; ?>><?php esc_html_e( 'Email OTP', 'hmdia-login-registration' ); ?></option>
                                                                <option value="magic_link" data-sav-email-registration-verification <?php selected( $registration_verification_method, 'magic_link' ); ?> <?php echo 'sms_code' === $registration_ui_method ? 'hidden disabled' : ''; ?>><?php esc_html_e( 'Magic link', 'hmdia-login-registration' ); ?></option>
                                                                <option value="sms_otp" data-sav-phone-registration-verification <?php selected( $registration_verification_method, 'sms_otp' ); ?> <?php echo 'sms_code' === $registration_ui_method ? '' : 'hidden disabled'; ?>><?php esc_html_e( 'SMS OTP', 'hmdia-login-registration' ); ?></option>
                                                            </select>
                                                        </div>
                                                        <?php $this->select_field( 'registration_access_mode', __( 'New user approval', 'hmdia-login-registration' ), array( 'open' => __( 'Auto approve', 'hmdia-login-registration' ), 'admin_approval' => __( 'Require admin approval', 'hmdia-login-registration' ) ) ); ?>
                                                    </div>
                                                    <div class="sav-inline-notice is-warning sav-registration-approval-note" data-sav-registration-approval-note <?php echo 'admin_approval' === sanitize_key( (string) self::get( 'registration_access_mode' ) ) ? '' : 'hidden'; ?>>
                                                        <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                                                        <span><?php esc_html_e( 'New registrations will remain pending after verification. Approve or reject them in HMDIA → Users → All Users.', 'hmdia-login-registration' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=hmdia-registration-settings#users' ) ); ?>" data-sav-open-user-directory><?php esc_html_e( 'Open All Users', 'hmdia-login-registration' ); ?></a></span>
                                                    </div>
                                                </div>
                                                <?php $this->auth_inline_preview( 'reg' ); ?>
                                            </div>
                                        </div>

                                        <div class="sav-general-block sav-simple-auth-card sav-signin-methods-card sav-auth-method-group" data-sav-simple-auth>
                                            <div class="sav-auth-method-group-head">
                                                <h3 class="sav-option-heading-line">
                                                    <span><?php esc_html_e( 'Sign-in Methods', 'hmdia-login-registration' ); ?></span>
                                                    <?php $this->info_help(
                                                        'signin_methods_group',
                                                        __( 'Sign-in Methods', 'hmdia-login-registration' ),
                                                        array(
                                                            __( 'Choose how users sign in. New installations open with Email & password and offer Magic Link and Email OTP below it.', 'hmdia-login-registration' ),
                                                        )
                                                    ); ?>
                                                </h3>
                                            </div>
                                            <div class="sav-auth-settings-preview-layout sav-auth-signin-preview-layout">
                                                <div class="sav-auth-settings-column">
                                                    <div class="sav-grid two sav-signin-methods-layout">
                                                <div class="sav-general-column sav-signin-methods-enabled" data-sav-signin-methods-enabled>
                                                    <div class="sav-signin-method-toggle-grid">
                                                        <?php $this->checkbox( 'signin_password_enabled', __( 'Email & password', 'hmdia-login-registration' ), '', 'sav-signin-method-toggle sav-signin-password-method', false, false ); ?>
                                                        <input type="hidden" name="sav[signin_email_code_enabled_present]" value="1">
                                                        <?php $this->checkbox( 'signin_magic_link_enabled', __( 'Magic Link', 'hmdia-login-registration' ), '', 'sav-signin-method-toggle sav-signin-magic-link-method' ); ?>
                                                        <?php $this->checkbox( 'signin_email_code_enabled', __( 'Email OTP', 'hmdia-login-registration' ), '', 'sav-signin-method-toggle sav-signin-email-code-method' ); ?>
                                                        <?php $this->checkbox( 'signin_sms_enabled', __( 'SMS OTP', 'hmdia-login-registration' ), '', 'sav-signin-method-toggle sav-signin-sms-method' . ( ! $sms_configured ? ' sav-sms-needs-configuration' : '' ), true, false ); ?>
                                                        <?php $this->general_addon_signin_fields(); ?>
                                                    </div>
                                                </div>
                                                <div class="sav-general-column sav-signin-methods-default-column">
                                                    <label class="sav-field sav-default-signin-method-field">
                                                        <span><?php esc_html_e( 'Default method', 'hmdia-login-registration' ); ?></span>
                                                        <select name="sav[default_signin_method]" data-sav-primary-authentication>
                                                            <option value="password" <?php selected( $default_signin_method, 'password' ); ?> <?php disabled( ! $signin_password_enabled ); ?>><?php esc_html_e( 'Email & password', 'hmdia-login-registration' ); ?></option>
                                                            <option value="magic_link" <?php selected( $default_signin_method, 'magic_link' ); ?> <?php disabled( ! $signin_magic_link_enabled ); ?>><?php esc_html_e( 'Magic Link', 'hmdia-login-registration' ); ?></option>
                                                            <option value="email_code" <?php selected( $default_signin_method, 'email_code' ); ?> <?php disabled( ! $signin_email_code_enabled ); ?>><?php esc_html_e( 'Email OTP', 'hmdia-login-registration' ); ?></option>
                                                            <option value="sms_code" <?php selected( $default_signin_method, 'sms_code' ); ?> <?php disabled( ! $is_pro || ! $signin_sms_enabled || ! $sms_configured ); ?>><?php esc_html_e( 'SMS OTP', 'hmdia-login-registration' ); ?></option>
                                                            <option value="passkey" data-sav-passkey-default-available="<?php echo $passkey_default_available ? '1' : '0'; ?>" <?php selected( $default_signin_method, 'passkey' ); ?> <?php disabled( ! $passkey_primary_selected ); ?>><?php esc_html_e( 'Passkey', 'hmdia-login-registration' ); ?></option>
                                                        </select>
                                                    </label>
                                                    <div class="sav-alternate-signin-methods-settings">
                                                    <label class="sav-field sav-alternate-signin-methods-label">
                                                        <span class="sav-option-label-line"><span><?php esc_html_e( 'Alternative methods heading', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'login_alternate_methods_label', __( 'Alternative methods heading', 'hmdia-login-registration' ), __( 'The text between the two lines above the other sign-in methods. Leave blank to use “or continue with”.', 'hmdia-login-registration' ) ); ?></span>
                                                        <input type="text" name="sav[login_alternate_methods_label]" value="<?php echo esc_attr( self::get( 'login_alternate_methods_label' ) ); ?>" maxlength="120">
                                                    </label>
                                                    <?php $this->select_field(
                                                        'login_alternate_methods_per_row',
                                                        __( 'Methods per row', 'hmdia-login-registration' ),
                                                        array(
                                                            1 => __( 'One per row', 'hmdia-login-registration' ),
                                                            2 => __( 'Two per row', 'hmdia-login-registration' ),
                                                            3 => __( 'Three per row', 'hmdia-login-registration' ),
                                                        ),
                                                        __( 'New installations show two alternative sign-in buttons per row. Narrow forms show fewer buttons to keep the labels readable.', 'hmdia-login-registration' )
                                                    ); ?>
                                                    </div>
                                                </div>
                                                    </div>
                                                </div>
                                                <?php $this->auth_inline_preview( 'login' ); ?>
                                            </div>
                                        </div>

                                        <div class="sav-general-block sav-simple-auth-card sav-two-factor-settings-group sav-two-factor-auth-card sav-auth-method-group sav-strong-auth-settings" data-sav-authentication-security-group data-sav-strong-auth-settings>
                                            <div class="sav-auth-method-group-head">
                                                <div>
                                                    <h3 id="sav-two-factor-heading"><?php esc_html_e( 'Two-factor Authentication', 'hmdia-login-registration' ); ?></h3>
                                                    <p id="sav-two-factor-description" class="sav-two-factor-intro"><?php esc_html_e( 'Select which 2FA methods users can use to protect their accounts', 'hmdia-login-registration' ); ?></p>
                                                </div>
                                                <div class="sav-two-factor-preview-actions">
                                                    <button type="button" class="button hmdia-shortcode-preview-button" data-hmdia-security-preview="<?php esc_attr_e( 'Account', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Preview Account Security', 'hmdia-login-registration' ); ?>" aria-expanded="false" aria-haspopup="dialog"<?php echo self::get( 'two_factor_enabled' ) ? '' : ' hidden'; ?>>
                                                        <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                                                        <span><?php esc_html_e( 'Preview', 'hmdia-login-registration' ); ?></span>
                                                    </button>
                                                    <label class="sav-switch<?php echo ! $two_factor_available ? ' sav-free-two-factor-toggle' : ''; ?>">
                                                        <input type="checkbox" name="sav[two_factor_enabled]" value="1" aria-labelledby="sav-two-factor-heading" aria-describedby="sav-two-factor-description" aria-controls="sav-two-factor-options" <?php checked( self::get( 'two_factor_enabled' ), 1 ); ?>><i></i>
                                                    </label>
                                                </div>
                                            </div>
                                            <div id="sav-two-factor-options" class="sav-strong-auth-options" data-sav-two-factor-options <?php echo self::get_saved( 'two_factor_enabled' ) ? '' : 'hidden'; ?>>
                                                <div class="sav-grid two sav-strong-auth-methods">
                                                    <div class="sav-general-column">
                                                        <?php $this->two_factor_method_checkbox( 'two_factor_totp_enabled', __( 'Authenticator app', 'hmdia-login-registration' ) ); ?>
                                                        <?php $this->two_factor_method_checkbox( 'two_factor_email_enabled', __( 'Email OTP', 'hmdia-login-registration' ), 'sav-two-factor-email-toggle' ); ?>
                                                        <?php $this->two_factor_method_checkbox( 'two_factor_sms_enabled', __( 'SMS OTP', 'hmdia-login-registration' ), 'sav-two-factor-sms-toggle' . ( ! $sms_configured ? ' sav-sms-needs-configuration' : '' ) ); ?>
                                                        <?php $this->two_factor_method_checkbox( 'two_factor_passkey_enabled', __( 'Passkey', 'hmdia-login-registration' ) ); ?>
                                                        <p class="sav-help"><?php esc_html_e( 'Users who sign in with an email or SMS code must use a different channel for the second step.', 'hmdia-login-registration' ); ?></p>
                                                        <?php $method_usage = $this->two_factor_method_usage(); if ( $method_usage ) : ?><p class="sav-2fa-usage-status<?php echo ! empty( $method_usage['error'] ) ? ' is-error' : ''; ?>" data-sav-2fa-usage-status aria-live="polite"<?php echo ! empty( $method_usage['error'] ) ? ' role="alert"' : ' hidden'; ?>><?php echo ! empty( $method_usage['error'] ) ? esc_html( $method_usage['error'] ) : ''; ?></p><?php endif; ?>
                                                        <?php $this->render_two_factor_users_drawer(); ?>
                                                    </div>
                                                    <div class="sav-general-column">
                                                        <?php
                                                        $required_2fa_roles = array_map( 'sanitize_key', (array) self::get( 'two_factor_required_roles' ) );
                                                        $requires_2fa = ! empty( $required_2fa_roles );
                                                        $grace_enabled = (bool) self::get_saved( 'two_factor_grace_enabled' );
                                                        $grace_days = min( 30, max( 1, absint( self::get_saved( 'two_factor_grace_days' ) ) ) );
                                                        $legacy_no_deadline = $requires_2fa && self::get_saved( 'two_factor_no_enrollment_deadline' );
                                                        $grace_options = self::TWO_FACTOR_GRACE_OPTIONS;
                                                        if ( $requires_2fa && $grace_enabled && ! $legacy_no_deadline && ! in_array( $grace_days, $grace_options, true ) ) {
                                                            $grace_options[] = $grace_days;
                                                            sort( $grace_options );
                                                        }
                                                        $enrollment_period = $requires_2fa ? ( $grace_enabled ? $grace_days : 0 ) : self::defaults()['two_factor_grace_days'];
                                                        ?>
                                                        <label class="sav-field sav-2fa-policy-select">
                                                            <span><?php esc_html_e( '2FA policy', 'hmdia-login-registration' ); ?></span>
                                                            <select name="sav[two_factor_policy]" data-sav-two-factor-policy <?php disabled( ! $two_factor_available ); ?>>
                                                                <option value="optional" <?php selected( $requires_2fa, false ); ?>><?php esc_html_e( 'Optional for everyone', 'hmdia-login-registration' ); ?></option>
                                                                <option value="required" <?php selected( $requires_2fa, true ); ?>><?php esc_html_e( 'Required for selected roles', 'hmdia-login-registration' ); ?></option>
                                                            </select>
                                                        </label>
                                                        <p class="sav-help sav-2fa-policy-help" data-sav-two-factor-optional-help <?php echo $requires_2fa ? 'hidden' : ''; ?>><?php esc_html_e( 'Users can set up or remove 2FA at any time.', 'hmdia-login-registration' ); ?></p>
                                                        <div class="sav-2fa-policy-requirements" data-sav-two-factor-requirements <?php echo $requires_2fa ? '' : 'hidden'; ?>>
                                                            <h3 id="sav-two-factor-role-heading"><?php esc_html_e( 'Require 2FA for these roles', 'hmdia-login-registration' ); ?></h3>
                                                            <div class="sav-2fa-role-grid" data-sav-two-factor-role-grid role="group" aria-labelledby="sav-two-factor-role-heading">
                                                                <?php
                                                                $role_object = wp_roles();
                                                                foreach ( $role_object ? $role_object->roles : array() as $role_key => $role_data ) :
                                                                ?>
                                                                    <label class="sav-2fa-role-option"><input type="checkbox" name="sav[two_factor_required_roles][]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( sanitize_key( $role_key ), $required_2fa_roles, true ) ); ?> <?php disabled( ! $two_factor_available ); ?>><span><?php echo esc_html( translate_user_role( $role_data['name'] ) ); ?></span></label>
                                                                <?php endforeach; ?>
                                                            </div>
                                                            <div class="sav-2fa-grace-settings" data-sav-two-factor-grace>
                                                                <label class="sav-field sav-2fa-grace-select">
                                                                    <span class="sav-option-label-line"><span><?php esc_html_e( 'Enrollment deadline', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'two_factor_grace_days', __( 'Enrollment deadline', 'hmdia-login-registration' ), array( __( 'Choose when users in the selected roles must set up two-factor authentication. Once enrolled, they must keep an active method.', 'hmdia-login-registration' ) ) ); ?></span>
                                                                    <select name="sav[two_factor_enrollment_period]" data-sav-two-factor-grace-select <?php disabled( ! $two_factor_available ); ?><?php if ( $legacy_no_deadline ) : ?> aria-describedby="sav-2fa-legacy-grace-notice"<?php endif; ?>>
                                                                        <?php if ( $legacy_no_deadline ) : ?>
                                                                            <option value="" selected disabled><?php esc_html_e( 'Choose a deadline', 'hmdia-login-registration' ); ?></option>
                                                                        <?php endif; ?>
                                                                        <option value="0" <?php selected( ! $legacy_no_deadline && 0 === $enrollment_period ); ?>><?php esc_html_e( 'Require immediately', 'hmdia-login-registration' ); ?></option>
                                                                        <?php foreach ( $grace_options as $grace_option ) : ?>
                                                                            <option value="<?php echo esc_attr( $grace_option ); ?>" <?php selected( ! $legacy_no_deadline && $enrollment_period === $grace_option ); ?>><?php echo esc_html( sprintf( /* translators: 1: grace option. */ _n( '%d day', '%d days', $grace_option, 'hmdia-login-registration' ), $grace_option ) ); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </label>
                                                                <?php if ( $legacy_no_deadline ) : ?>
                                                                    <p id="sav-2fa-legacy-grace-notice" class="sav-help">
                                                                        <?php if ( HMDIA_Registration_Features::supports_no_enrollment_deadline() ) : ?>
                                                                            <?php esc_html_e( 'Your saved policy has no enrollment deadline. Choose a deadline to update it.', 'hmdia-login-registration' ); ?>
                                                                        <?php elseif ( $grace_enabled ) : ?>
                                                                            <?php echo esc_html( sprintf( /* translators: %d: grace period followed by the active Pro add-on. */ __( 'The active Pro add-on uses a %d-day enrollment deadline. Your saved no-deadline policy applies when Core handles two-factor authentication.', 'hmdia-login-registration' ), $grace_days ) ); ?>
                                                                        <?php else : ?>
                                                                            <?php esc_html_e( 'The active Pro add-on requires immediate enrollment. Your saved no-deadline policy applies when Core handles two-factor authentication.', 'hmdia-login-registration' ); ?>
                                                                        <?php endif; ?>
                                                                    </p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="sav-general-block sav-password-code-settings-card sav-auth-method-group" data-sav-password-code-settings>
                                            <div class="sav-password-policy-card sav-registration-password-policy sav-password-code-subgroup" data-sav-password-policy data-sav-registration-password-policy <?php echo $password_registration ? '' : 'hidden'; ?>>
                                            <h3 class="sav-auth-fold-heading">
                                                <button type="button" class="sav-auth-fold-trigger" aria-expanded="true" aria-controls="sav-auth-password"><?php esc_html_e( 'Password Requirements', 'hmdia-login-registration' ); ?></button>
                                                <?php $this->info_help( 'password_policy_group', '', array(), true ); ?>
                                                <span class="sav-auth-fold-summary" hidden></span>
                                                <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                                            </h3>
                                            <div id="sav-auth-password" class="sav-auth-fold-body">
                                                <input type="hidden" name="sav[password_policy_enabled]" value="1">
                                                <div class="sav-password-policy-options" data-sav-password-policy-options>
                                                    <div class="sav-password-policy-main-row">
                                                        <div class="sav-password-policy-preset-column">
                                                            <?php $this->select_field( 'password_policy_preset', __( 'Strength preset', 'hmdia-login-registration' ), array( 'basic' => __( 'Basic', 'hmdia-login-registration' ), 'balanced' => __( 'Balanced', 'hmdia-login-registration' ), 'strong' => __( 'Strong', 'hmdia-login-registration' ), 'custom' => __( 'Custom', 'hmdia-login-registration' ) ) ); ?>
                                                        </div>
                                                        <div class="sav-password-preset-help" aria-label="<?php esc_attr_e( 'Password strength preset explanations', 'hmdia-login-registration' ); ?>">
                                                            <span><strong><?php esc_html_e( 'Basic', 'hmdia-login-registration' ); ?></strong><?php $this->info_help( 'password_policy_basic', __( 'Basic', 'hmdia-login-registration' ), array( __( 'At least 8 characters.', 'hmdia-login-registration' ) ) ); ?></span>
                                                            <span><strong><?php esc_html_e( 'Balanced', 'hmdia-login-registration' ); ?></strong><?php $this->info_help( 'password_policy_balanced', __( 'Balanced', 'hmdia-login-registration' ), array( __( 'At least 10 characters with uppercase, lowercase, and a number.', 'hmdia-login-registration' ) ) ); ?></span>
                                                            <span><strong><?php esc_html_e( 'Strong', 'hmdia-login-registration' ); ?></strong><?php $this->info_help( 'password_policy_strong', __( 'Strong', 'hmdia-login-registration' ), array( __( 'At least 12 characters with uppercase, lowercase, a number, and a special character; repeated characters are restricted.', 'hmdia-login-registration' ) ) ); ?></span>
                                                        </div>
                                                    </div>
                                                    <div class="sav-password-policy-custom" data-sav-password-policy-custom <?php echo 'custom' === self::get( 'password_policy_preset' ) ? '' : 'hidden'; ?>>
                                                        <div class="sav-grid two compact sav-control-grid">
                                                            <?php $this->field( 'password_policy_min_length', __( 'Minimum length', 'hmdia-login-registration' ), 'number', __( 'Characters', 'hmdia-login-registration' ), array( 'min' => '8', 'max' => '64' ) ); ?>
                                                        </div>
                                                        <div class="sav-password-policy-requirements">
                                                            <?php $this->checkbox( 'password_policy_require_uppercase', __( 'Require uppercase letter', 'hmdia-login-registration' ) ); ?>
                                                            <?php $this->checkbox( 'password_policy_require_lowercase', __( 'Require lowercase letter', 'hmdia-login-registration' ) ); ?>
                                                            <?php $this->checkbox( 'password_policy_require_number', __( 'Require number', 'hmdia-login-registration' ) ); ?>
                                                            <?php $this->checkbox( 'password_policy_require_special', __( 'Require special character', 'hmdia-login-registration' ) ); ?>
                                                            <?php $this->checkbox( 'password_policy_block_repeated', __( 'Block 3 repeated characters', 'hmdia-login-registration' ) ); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            </div>
                                            <div class="sav-code-delivery-settings-group" data-sav-code-delivery-settings>
                                                <div class="sav-otp-settings sav-password-code-subgroup" data-sav-email-otp-settings>
                                                    <h3 class="sav-auth-fold-heading">
                                                        <button type="button" class="sav-auth-fold-trigger" aria-expanded="true" aria-controls="sav-auth-otp"><?php esc_html_e( 'Email & SMS OTP settings', 'hmdia-login-registration' ); ?></button>
                                                        <?php $this->info_help( 'email_code_settings_group', '', array(), true ); ?>
                                                        <span class="sav-auth-fold-summary" hidden data-format="<?php
                                                            /* translators: 1: Code length, 2: expiry in minutes, 3: allowed attempts, 4: delay in seconds. */
                                                            echo esc_attr__( '%1$s digits · %2$s min · %3$s attempts · %4$s sec resend delay', 'hmdia-login-registration' );
                                                        ?>"></span>
                                                        <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                                                    </h3>
                                                    <div id="sav-auth-otp" class="sav-auth-fold-body">
                                                        <div class="sav-grid four compact sav-control-grid"><?php
                                                            $this->field( 'otp_length', __( 'Code length', 'hmdia-login-registration' ), 'number', '', array( 'min' => '4', 'max' => '8' ) );
                                                            $this->field( 'otp_expiry', __( 'Expires in', 'hmdia-login-registration' ), 'number', __( 'Minutes', 'hmdia-login-registration' ), array( 'min' => '2', 'max' => '30' ) );
                                                            $this->field( 'otp_attempts', __( 'Max attempts', 'hmdia-login-registration' ), 'number', '', array( 'min' => '3', 'max' => '10' ) );
                                                            $this->field( 'otp_resend_seconds', __( 'Resend delay', 'hmdia-login-registration' ), 'number', __( 'Seconds', 'hmdia-login-registration' ), array( 'min' => '30', 'max' => '300' ) );
                                                        ?></div>
                                                    </div>
                                                </div>
                                                <?php
                                                $email_limits = HMDIA_Registration_Delivery_Limiter::EMAIL_LIMITS;
                                                $limit_labels = array(
                                                    'email_destination_short' => __( 'Emails per address in 15 minutes', 'hmdia-login-registration' ),
                                                    'email_destination_hour'  => __( 'Emails per address per hour', 'hmdia-login-registration' ),
                                                    'email_ip_hour'           => __( 'Emails per IP per hour', 'hmdia-login-registration' ),
                                                );
                                                ?>
                                                <div class="sav-password-code-subgroup" data-sav-verification-limits>
                                                    <h3 class="sav-auth-fold-heading">
                                                        <button type="button" class="sav-auth-fold-trigger" aria-expanded="true" aria-controls="sav-auth-limits"><?php esc_html_e( 'Advanced verification limits', 'hmdia-login-registration' ); ?></button>
                                                        <?php $this->info_help( 'verification_limits_group', '', array(), true ); ?>
                                                        <span class="sav-auth-fold-summary" hidden data-format="<?php
                                                            /* translators: 1: Email limit per address in 15 minutes, 2: hourly limit per address, 3: hourly limit per IP. */
                                                            echo esc_attr__( '%1$s per address in 15 min · %2$s per address per hour · %3$s per IP per hour', 'hmdia-login-registration' );
                                                        ?>"></span>
                                                        <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                                                    </h3>
                                                    <div id="sav-auth-limits" class="sav-auth-fold-body">
                                                        <div class="sav-grid three compact sav-control-grid">
                                                            <?php foreach ( $email_limits as $limit_key => $rule ) :
                                                                $limit_help = 'email_ip_hour' === $limit_key
                                                                    ? __( 'Counts requests from the same IP address across all recipients, including people on a shared network.', 'hmdia-login-registration' )
                                                                    : __( 'Counts requests for the same email address across all IP addresses, including resends.', 'hmdia-login-registration' );
                                                                /* translators: 1: Maximum allowed setting, 2: default number of email requests. */
                                                                $limit_help .= ' ' . sprintf( __( 'Enter a whole number from 1 to %1$d. The default is %2$d.', 'hmdia-login-registration' ), $rule['max'], $rule['default'] );
                                                                $this->field( 'verification_' . $limit_key, $limit_labels[ $limit_key ], 'number', $limit_help, array( 'min' => 1, 'max' => $rule['max'], 'step' => 1 ) );
                                                            endforeach; ?>
                                                        </div>
                                                        <div class="sav-auth-fold-actions">
                                                            <button type="button" class="button" data-sav-restore-verification-limits="<?php echo esc_attr( wp_json_encode( array_column( $email_limits, 'default' ) ) ); ?>"><?php esc_html_e( 'Restore defaults', 'hmdia-login-registration' ); ?></button>
                                                            <span class="sav-help"><?php esc_html_e( 'Restoring defaults keeps current request counts and resend delays in effect.', 'hmdia-login-registration' ); ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="sav-registration-sms-message sav-password-code-subgroup" data-sav-registration-sms-message <?php echo $show_registration_sms_message ? '' : 'hidden'; ?>>
                                                    <div class="sav-registration-sms-message-head">
                                                        <div>
                                                            <h3 class="sav-option-label-line"><span><?php esc_html_e( 'SMS message', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'registration_sms_message', __( 'SMS message', 'hmdia-login-registration' ), array( __( 'Customize the one-time-code message sent for SMS registration verification.', 'hmdia-login-registration' ) ) ); ?></h3>
                                                            
                                                        </div>
                                                        <span class="sav-sms-template-badge"><?php esc_html_e( 'Registration', 'hmdia-login-registration' ); ?></span>
                                                    </div>
                                                    <label class="sav-field sav-field-textarea sav-sms-template-field">
                                                        <span class="sav-option-label-line"><span><?php esc_html_e( 'Message template', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'sms_otp_message', __( 'Message template', 'hmdia-login-registration' ), array( __( 'Available variables: {site_name}, {code}, {expires_minutes}. {code} is required.', 'hmdia-login-registration' ) ) ); ?></span>
                                                        <textarea name="sav[sms_otp_message]" rows="3" maxlength="480" spellcheck="true"><?php echo esc_textarea( (string) self::get( 'sms_otp_message' ) ); ?></textarea>
                                                        
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="sav-simple-auth-compat" hidden aria-hidden="true">
                                            <input type="hidden" name="sav[primary_authentication]" value="<?php echo esc_attr( $primary_authentication ); ?>">
                                            <input type="checkbox" name="sav[passwordless_enabled]" value="1" <?php checked( $passwordless_enabled ); ?>>
                                            <input type="hidden" name="sav[passwordless_method]" value="<?php echo esc_attr( $passwordless_method ); ?>" data-sav-passwordless-method>
                                            <input type="checkbox" name="sav[registration_verification]" value="1" <?php checked( ! empty( self::get( 'registration_verification' ) ) ); ?>>
                                            <input type="checkbox" name="sav[registration_verification_link]" value="1" <?php checked( ! empty( self::get( 'registration_verification_link' ) ) ); ?>>
                                            <input type="checkbox" name="sav[registration_verification_sms]" value="1" <?php checked( 'sms_code' === $registration_method || 'sms_otp' === $registration_verification_method ); ?>>
                                            <input type="checkbox" name="sav[login_verification]" value="1" <?php checked( $signin_email_code_enabled ); ?>>
                                            <input type="checkbox" name="sav[login_verification_link]" value="1" <?php checked( $signin_magic_link_enabled ); ?>>
                                        </div>
                                    </section>

                                    <section class="sav-general-settings-panel<?php echo ! $is_pro ? ' sav-pro-section-locked' : ''; ?>" data-general-settings-panel="sms" hidden>
                                        <h2 class="sav-option-heading-line"><span><?php esc_html_e( 'SMS', 'hmdia-login-registration' ); ?></span><?php if ( ! $is_pro ) : ?><span class="sav-pro-badge" data-sav-pro-feature="<?php esc_attr_e( 'SMS', 'hmdia-login-registration' ); ?>">PRO</span><?php endif; ?><?php $this->info_help( 'twilio_settings' ); ?></h2>
                                        <div class="sav-general-block sav-twilio-settings">
                                            <h3><?php esc_html_e( 'Twilio details', 'hmdia-login-registration' ); ?></h3>
                                            <div class="sav-sms-settings-stack">
                                                <?php $this->field( 'twilio_account_sid', __( 'Account SID', 'hmdia-login-registration' ), 'text', '', array( 'autocomplete' => 'off', 'spellcheck' => 'false', 'placeholder' => 'AC…', 'disabled' => ! $is_pro ? 'disabled' : false ) ); ?>
                                                <label class="sav-field sav-field-password sav-secret-key-field">
                                                    <span class="sav-option-label-line"><span><?php esc_html_e( 'Auth Token', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'twilio_auth_token' ); ?></span>
                                                    <span class="sav-secret-key-control">
                                                        <input type="password" name="sav[twilio_auth_token]" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( self::get_saved( 'twilio_auth_token' ) ? __( 'Saved — enter a new token to replace it', 'hmdia-login-registration' ) : '' ); ?>" data-sav-secret-key-input <?php disabled( ! $is_pro ); ?>>
                                                        <button type="button" class="sav-secret-key-toggle" data-sav-secret-key-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Show Auth Token', 'hmdia-login-registration' ); ?>" <?php disabled( ! $is_pro ); ?>><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>
                                                    </span>
                                                </label>
                                                <?php $this->field( 'twilio_from_number', __( 'From', 'hmdia-login-registration' ), 'text', '', array( 'autocomplete' => 'off', 'spellcheck' => 'false', 'placeholder' => '+12025550123', 'disabled' => ! $is_pro ? 'disabled' : false ) ); ?>
                                                <div class="sav-sms-test-panel" data-sav-sms-test-panel>
                                                    <button type="button" class="button sav-captcha-test-button sav-sms-test-button" data-sav-sms-test <?php disabled( ! $is_pro ); ?>><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span data-sav-sms-test-label><?php esc_html_e( 'Test connection', 'hmdia-login-registration' ); ?></span></button>
                                                    <?php $this->info_help( 'twilio_test_connection', '', array(), true ); ?>
                                                    <div class="sav-captcha-test-status sav-sms-test-status" data-sav-sms-test-status aria-live="polite" hidden></div>
                                                </div>
                                            </div>
                                        </div>
                                    </section>

                                    <section class="sav-general-settings-panel" data-general-settings-panel="spam" hidden>
                                        <h2><?php esc_html_e( 'Captcha', 'hmdia-login-registration' ); ?></h2>
                                        <div class="sav-general-block sav-spam-provider-settings-card">
                                            <div class="sav-captcha-settings-stack">
                                                <div class="sav-captcha-provider-row">
                                                    <?php $this->captcha_provider_field(); ?>
                                                    <div class="sav-captcha-honeypot-row">
                                                        <?php $this->checkbox( 'honeypot_enabled', __( 'Built-in honeypot', 'hmdia-login-registration' ), '', 'honeypot_enabled' ); ?>
                                                    </div>
                                                </div>
                                                <div class="sav-captcha-credentials sav-captcha-key-stack" data-sav-captcha-settings="recaptcha_v3">
                                                    <?php
                                                    $this->field( 'recaptcha_site_key', __( 'Site key', 'hmdia-login-registration' ) );
                                                    $this->secret_field( 'recaptcha_secret_key', __( 'Secret key', 'hmdia-login-registration' ) );
                                                    ?>
                                                </div>
                                                <div class="sav-captcha-credentials sav-captcha-score-row" data-sav-captcha-settings="recaptcha_v3">
                                                    <?php $this->field( 'recaptcha_v3_score', __( 'Minimum score', 'hmdia-login-registration' ), 'number', '', array( 'min' => '0.1', 'max' => '0.9', 'step' => '0.1' ) ); ?>
                                                </div>
                                                <div class="sav-captcha-credentials sav-captcha-key-stack" data-sav-captcha-settings="turnstile">
                                                    <?php
                                                    $this->field( 'turnstile_site_key', __( 'Site key', 'hmdia-login-registration' ) );
                                                    $this->secret_field( 'turnstile_secret_key', __( 'Secret key', 'hmdia-login-registration' ) );
                                                    ?>
                                                </div>
                                                <div class="sav-captcha-test-panel" data-sav-captcha-test-panel hidden>
                                                    <button type="button" class="button sav-captcha-test-button" data-sav-captcha-test><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span data-sav-captcha-test-label><?php esc_html_e( 'Test connection', 'hmdia-login-registration' ); ?></span></button>
                                                    <div class="sav-captcha-test-status" data-sav-captcha-test-status aria-live="polite" hidden></div>
                                                    <div class="sav-captcha-test-widget" data-sav-captcha-test-widget hidden></div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="sav-general-block sav-spam-targets-card">
                                            <h3 class="sav-option-heading-line"><span><?php esc_html_e( 'Protected Forms', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'captcha_protected_forms', __( 'Protected Forms', 'hmdia-login-registration' ), array( __( 'Choose which HMDIA, WordPress, and WooCommerce authentication forms should use the selected spam-protection provider.', 'hmdia-login-registration' ) ) ); ?></h3>
                                            <div class="sav-grid three sav-spam-targets-grid">
                                                <div class="sav-general-column sav-spam-target-card">
                                                <h3 class="sav-spam-target-heading"><span><?php esc_html_e( 'HMDIA forms', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'captcha_hmdia_forms', __( 'HMDIA forms', 'hmdia-login-registration' ), array( __( 'These switches add the selected spam-protection provider to active HMDIA authentication forms. Manage contact form CAPTCHA in Form Builder.', 'hmdia-login-registration' ) ) ); ?></h3>
                                                <?php
                                                $this->checkbox( 'captcha_registration', __( 'Registration', 'hmdia-login-registration' ) );
                                                $this->checkbox( 'captcha_login', __( 'Login', 'hmdia-login-registration' ) );
                                                if ( self::get( 'woo_popup_enabled' ) ) {
                                                    ?><input type="hidden" name="sav[captcha_popup_present]" value="1"><?php
                                                    $this->checkbox( 'captcha_popup', __( 'Popup', 'hmdia-login-registration' ) );
                                                }
                                                ?><div class="<?php echo self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" data-sav-password-option><?php
                                                $this->checkbox( 'captcha_reset', __( 'Password reset', 'hmdia-login-registration' ) );
                                                ?></div><?php
                                                ?>
                                            </div>
                                            <div class="sav-general-column sav-spam-target-card">
                                                <h3 class="sav-spam-target-heading"><span><?php esc_html_e( 'Default WordPress forms', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'captcha_wordpress_forms', __( 'Default WordPress forms', 'hmdia-login-registration' ), array( __( 'These switches add the selected spam-protection provider to WordPress core Registration, Login, and Password reset screens, including wp-login.php.', 'hmdia-login-registration' ) ) ); ?></h3>
                                                <?php
                                                $this->checkbox( 'captcha_wp_registration', __( 'Registration', 'hmdia-login-registration' ) );
                                                $this->checkbox( 'captcha_wp_login', __( 'Login', 'hmdia-login-registration' ) );
                                                ?><div class="<?php echo self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" data-sav-password-option><?php
                                                $this->checkbox( 'captcha_wp_reset', __( 'Password reset', 'hmdia-login-registration' ) );
                                                ?></div><?php
                                                ?>
                                            </div>
                                            <?php $woo_available = class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' ) || function_exists( 'WC' ); ?>
                                            <div class="sav-general-column sav-spam-target-card<?php echo $woo_available ? '' : ' is-unavailable'; ?>">
                                                <h3 class="sav-spam-target-heading"><span><?php esc_html_e( 'WooCommerce', 'hmdia-login-registration' ); ?></span><?php if ( ! $woo_available ) : ?><small class="sav-integration-unavailable"><?php esc_html_e( 'Not installed', 'hmdia-login-registration' ); ?></small><?php endif; ?><?php $this->info_help( 'captcha_woocommerce_forms', __( 'WooCommerce', 'hmdia-login-registration' ), array( __( "These switches add the selected spam-protection provider to WooCommerce's native My Account Registration, Login, and Password reset forms.", 'hmdia-login-registration' ) ) ); ?></h3>
                                                <?php
                                                $this->checkbox( 'captcha_woo_registration', __( 'Registration', 'hmdia-login-registration' ), '', '', false, ! $woo_available );
                                                $this->checkbox( 'captcha_woo_login', __( 'Login', 'hmdia-login-registration' ), '', '', false, ! $woo_available );
                                                ?><div class="<?php echo self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" data-sav-password-option><?php
                                                $this->checkbox( 'captcha_woo_reset', __( 'Password reset', 'hmdia-login-registration' ), '', '', false, ! $woo_available );
                                                ?></div><?php
                                                ?>
                                                </div>
                                            </div>
                                        </div>
                                    </section>

                                    <section class="sav-general-settings-panel" data-general-settings-panel="security" hidden>
                                        <h2><?php esc_html_e( 'Sessions', 'hmdia-login-registration' ); ?></h2>
                                        <div class="sav-general-block sav-session-card<?php echo $is_pro ? '' : ' sav-pro-locked'; ?>">
                                            <div class="sav-pro-title-row"><h3 class="sav-option-heading-line"><span><?php esc_html_e( 'Sign-in session timeout', 'hmdia-login-registration' ); ?></span><?php if ( ! $is_pro ) : ?><span class="sav-pro-badge" data-sav-pro-feature="<?php esc_attr_e( 'Sign-in session timeout', 'hmdia-login-registration' ); ?>">PRO</span><?php endif; ?><?php $this->info_help( 'session_timeout_group' ); ?></h3></div>
                                            <fieldset class="sav-pro-fieldset" <?php disabled( ! $is_pro ); ?>>
                                                <div class="sav-grid two compact sav-control-grid"><?php
                                                    $this->duration_field( 'admin_session', __( 'Administrators', 'hmdia-login-registration' ) );
                                                    $this->duration_field( 'user_session', __( 'Other users', 'hmdia-login-registration' ) );
                                                ?></div>
                                                <div class="sav-session-expiry-warning-settings" style="margin-top:16px;">
                                                    <?php $this->checkbox( 'session_expiry_warning_enabled', __( 'Session expiry warning', 'hmdia-login-registration' ), __( 'Show a countdown popup shortly before the current sign-in session expires.', 'hmdia-login-registration' ), '', false, false, false, false ); ?>
                                                    <p class="sav-help"><?php esc_html_e( 'When the countdown ends, users return to the login page. Staying signed in renews only the current session.', 'hmdia-login-registration' ); ?></p>
                                                    <div class="sav-grid two compact sav-control-grid" style="margin-top:12px;">
                                                        <?php
                                                        $this->select_field(
                                                            'session_expiry_warning_seconds',
                                                            __( 'Show warning before logout', 'hmdia-login-registration' ),
                                                            array(
                                                                30  => __( '30 seconds', 'hmdia-login-registration' ),
                                                                60  => __( '1 minute', 'hmdia-login-registration' ),
                                                                120 => __( '2 minutes', 'hmdia-login-registration' ),
                                                                300 => __( '5 minutes', 'hmdia-login-registration' ),
                                                            ),
                                                            __( 'If the configured session is shorter than the selected warning window, HMDIA automatically uses a shorter warning so the popup does not appear immediately.', 'hmdia-login-registration' )
                                                        );
                                                        ?>
                                                    </div>
                                                </div>
                                            </fieldset>
                                        </div>
                                    </section>

                                    <section class="sav-general-settings-panel" data-general-settings-panel="access" hidden>
                                        <h2><?php esc_html_e( 'Access Control', 'hmdia-login-registration' ); ?></h2>
                                        <div class="sav-general-block sav-admin-bar-card">
                                            <h3><?php esc_html_e( 'Who can use the WordPress dashboard?', 'hmdia-login-registration' ); ?></h3>
                                            <p class="sav-dashboard-restriction-description"><?php esc_html_e( 'Selected roles can open the WordPress dashboard and see the admin bar. Everyone else goes to the account page. Administrators always have access.', 'hmdia-login-registration' ); ?></p>
                                            
                                            <?php $this->dashboard_role_fields(); ?>
                                        </div>
                                        <?php HMDIA_Registration_Restrictions::render_admin(); ?>
                                        <div class="sav-general-block sav-front-end-access-card" data-sav-front-end-access>
                                            <h3 class="sav-option-label-line"><span><?php esc_html_e( 'Front-end page access', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'front_end_page_access', __( 'Front-end page access', 'hmdia-login-registration' ), __( 'HMDIA Account pages are automatically protected. The assigned Account page and pages containing an HMDIA Account shortcode always require sign-in. Login, registration, and password-reset pages always remain public.', 'hmdia-login-registration' ) ); ?></h3>
                                            
                                            <?php $this->protected_pages_field(); ?>
                                            <div class="sav-grid two compact sav-control-grid sav-access-policy-grid">
                                                <?php
                                                $this->select_field(
                                                    'protected_page_access_mode',
                                                    __( 'Who can access additional pages', 'hmdia-login-registration' ),
                                                    array(
                                                        'logged_in' => __( 'Any logged-in user', 'hmdia-login-registration' ),
                                                        'roles'     => __( 'Selected user roles', 'hmdia-login-registration' ),
                                                    ),
                                                    __( 'This role rule applies only to Additional protected pages, not to Account pages.', 'hmdia-login-registration' )
                                                );
                                                $this->select_field(
                                                    'protected_page_unauthorized_action',
                                                    __( 'When a signed-out visitor opens a protected page', 'hmdia-login-registration' ),
                                                    array(
                                                        'redirect' => __( 'Redirect to the login page', 'hmdia-login-registration' ),
                                                        'message'  => __( 'Show an access-denied message', 'hmdia-login-registration' ),
                                                    ),
                                                    __( 'Signed-in users without an allowed role always receive a secure 403 message to prevent redirect loops.', 'hmdia-login-registration' )
                                                );
                                                ?>
                                            </div>
                                            <div class="sav-access-role-settings" data-sav-access-role-settings <?php echo 'roles' === self::get( 'protected_page_access_mode' ) ? '' : 'hidden'; ?>>
                                                <?php $this->protected_page_role_fields(); ?>
                                            </div>
                                            <div class="sav-access-return-setting">
                                                <?php $this->checkbox( 'protected_page_return_after_login', __( 'Return users to the requested page after sign-in', 'hmdia-login-registration' ), __( 'Role-specific sign-in redirects still take priority.', 'hmdia-login-registration' ), 'sav-toggle-half-width', false, false, false, false ); ?>
                                            </div>
                                            <?php $this->textarea( 'protected_page_message', __( 'Access-denied message', 'hmdia-login-registration' ), __( 'Shown when message mode is selected or a signed-in user does not have an allowed role.', 'hmdia-login-registration' ), 3 ); ?>
                                        </div>
                                    </section>
                                    <?php $this->general_addon_panels(); ?>
                                </div>
                            </div>
                        </section>

                        <section class="sav-tab" data-panel="forms">
                            <?php $this->tab_toolbar( 'Forms', 'forms' ); ?>
                            <?php HMDIA_Registration_Form_Builder_Admin::render_form_tabs(); ?>
                            <div class="sav-form-designer-workspace sav-forms-workbench" data-sav-forms-workbench>
                                <aside class="sav-form-designer-tabs sav-form-accordion" aria-label="<?php esc_attr_e( 'Form settings', 'hmdia-login-registration' ); ?>">
                                    <div class="sav-form-accordion-group" data-sav-form-accordion-group="reg">
                                        <nav class="sav-form-accordion-nav" data-sav-form-accordion-nav="reg" aria-label="<?php esc_attr_e( 'Registration form settings', 'hmdia-login-registration' ); ?>">
                                            <div class="sav-form-accordion-section" role="presentation">
                                                <button type="button" class="active" data-sav-form-accordion-setting="general" aria-current="page"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><span><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></span></button>
                                                <button type="button" data-sav-form-accordion-setting="extra-fields"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><span><?php esc_html_e( 'Form fields', 'hmdia-login-registration' ); ?></span></button>
                                                <button type="button" data-sav-form-accordion-setting="terms"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Terms & consent', 'hmdia-login-registration' ); ?></span></button>
                                                <button type="button" data-sav-form-accordion-setting="links"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><span><?php esc_html_e( 'Links & navigation', 'hmdia-login-registration' ); ?></span></button>
                                                <button type="button" data-sav-form-accordion-setting="webhooks"><span class="dashicons dashicons-rest-api" aria-hidden="true"></span><span><?php esc_html_e( 'Webhooks', 'hmdia-login-registration' ); ?></span></button>
                                            </div>
                                        </nav>
                                    </div>

                                    <div class="sav-form-accordion-group" data-sav-form-accordion-group="login" hidden>
                                        <nav class="sav-form-accordion-nav" data-sav-form-accordion-nav="login" aria-label="<?php esc_attr_e( 'Login form settings', 'hmdia-login-registration' ); ?>">
                                            <div class="sav-form-accordion-section" role="presentation">
                                                <button type="button" class="active" data-sav-form-accordion-setting="general" aria-current="page"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><span><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></span></button>
                                                <button type="button" data-sav-form-accordion-setting="checkboxes"><span class="dashicons dashicons-yes" aria-hidden="true"></span><span><?php esc_html_e( 'Remember me', 'hmdia-login-registration' ); ?></span></button>
                                                <button type="button" data-sav-form-accordion-setting="links"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><span><?php esc_html_e( 'Links & navigation', 'hmdia-login-registration' ); ?></span></button>
                                            </div>
                                        </nav>
                                    </div>

                                </aside>
                                <div class="sav-form-designer-panels">
                                    <?php foreach ( array( 'reg' => 'Registration form', 'login' => 'Login form' ) as $prefix => $title ) : ?>
                                        <section class="sav-form-designer-panel <?php echo 'reg' === $prefix ? 'active' : ''; ?>" data-form-designer-panel="<?php echo esc_attr( $prefix ); ?>" <?php echo 'reg' === $prefix ? '' : 'hidden'; ?>>
                                            <?php
                                            if ( 'reg' === $prefix ) {
                                                HMDIA_Registration_Forms::activate( HMDIA_Registration_Forms::editor_id() );
                                                HMDIA_Registration_Forms::toolbar();
                                            }
                                            ?>
                                            <article class="sav-card sav-form-designer" data-prefix="<?php echo esc_attr( $prefix ); ?>" data-sav-preview-workspace>
                                                <div class="sav-form-settings-workspace" data-form-settings-workspace>
                                                    <div class="sav-settings-sidebar sav-form-settings-sidebar">
                                                    <nav class="sav-form-settings-nav" role="tablist" aria-label="<?php echo esc_attr( $title ); ?> settings">
                                                        <div class="sav-form-settings-group" role="presentation">
                                                            <button type="button" class="active" data-form-settings-tab="general" role="tab" aria-selected="true"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><span><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></span></button>
                                                            <?php if ( 'reg' === $prefix ) : ?>
                                                                <button type="button" data-form-settings-tab="extra-fields" role="tab" aria-selected="false"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><span><?php esc_html_e( 'Form fields', 'hmdia-login-registration' ); ?></span></button>
                                                                <button type="button" data-form-settings-tab="terms" role="tab" aria-selected="false"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Terms & consent', 'hmdia-login-registration' ); ?></span></button>
                                                            <?php else : ?>
                                                                <button type="button" data-form-settings-tab="checkboxes" role="tab" aria-selected="false"><span class="dashicons dashicons-yes" aria-hidden="true"></span><span><?php esc_html_e( 'Remember me', 'hmdia-login-registration' ); ?></span></button>
                                                            <?php endif; ?>
                                                            <button type="button" data-form-settings-tab="links" role="tab" aria-selected="false"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><span><?php esc_html_e( 'Links & navigation', 'hmdia-login-registration' ); ?></span></button>
                                                            <?php if ( 'reg' === $prefix ) : ?>
                                                                <button type="button" data-form-settings-tab="webhooks" role="tab" aria-selected="false"><span class="dashicons dashicons-rest-api" aria-hidden="true"></span><span><?php esc_html_e( 'Webhooks', 'hmdia-login-registration' ); ?></span></button>
                                                            <?php endif; ?>
                                                        </div>
                                                    </nav>
                                                    </div>

                                                    <div class="sav-form-settings-content">
                                                        <header class="sav-form-settings-pane-header">
                                                            <strong data-sav-form-settings-title><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></strong>
                                                            <?php self::render_compact_preview_button(); ?>
                                                        </header>
                                                        <section class="sav-form-settings-panel active" data-form-settings-panel="general">
                                                            <div class="sav-grid two compact sav-control-grid sav-form-general-primary-grid">
                                                                <?php
                                                                $this->field( $prefix . '_title', __( 'Heading', 'hmdia-login-registration' ) );
                                                                $this->field( $prefix . '_subtitle', __( 'Subheading', 'hmdia-login-registration' ) );
                                                                $this->field( $prefix . '_button', __( 'Button text', 'hmdia-login-registration' ) );
                                                                ?>
                                                                <?php if ( 'reg' === $prefix ) : ?>
                                                                    <div class="sav-form-passwordless-button-field" data-sav-registration-passwordless-button-setting <?php echo 'password' !== self::get( 'registration_method' ) ? '' : 'hidden'; ?>>
                                                                        <?php $this->field( $prefix . '_passwordless_button', __( 'Passwordless button text', 'hmdia-login-registration' ) ); ?>
                                                                    </div>
                                                                <?php else : ?>
                                                                    <div class="sav-form-passwordless-button-field" data-sav-passwordless-button-setting <?php echo self::get( 'passwordless_enabled' ) ? '' : 'hidden'; ?>>
                                                                        <?php $this->field( $prefix . '_passwordless_button', __( 'Passwordless button text', 'hmdia-login-registration' ) ); ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                                <?php
                                                                if ( 'login' === $prefix ) {
                                                                    $this->select_field(
                                                                        'login_identity',
                                                                        __( 'Sign in with', 'hmdia-login-registration' ),
                                                                        array(
                                                                            'email'          => __( 'Email', 'hmdia-login-registration' ),
                                                                            'username'       => __( 'Username', 'hmdia-login-registration' ),
                                                                            'username_email' => __( 'Username or email', 'hmdia-login-registration' ),
                                                                        )
                                                                    );
                                                                }
                                                                ?>
                                                            </div>

                                                            <?php if ( 'login' === $prefix ) : ?>
                                                                <div hidden aria-hidden="true" class="sav-internal-password-visibility">
                                                                    <?php $this->checkbox( 'login_show_password', __( 'Show Password', 'hmdia-login-registration' ) ); ?>
                                                                </div>
                                                            <?php endif; ?>
                                                            <div class="sav-form-settings-switches sav-compact-toggle-row">
                                                                <?php $this->checkbox( $prefix . '_show_labels', __( 'Show labels', 'hmdia-login-registration' ) ); ?>
                                                                <?php $this->checkbox( $prefix . '_show_placeholders', __( 'Show placeholders', 'hmdia-login-registration' ) ); ?>
                                                                <?php if ( 'reg' === $prefix ) : ?>
                                                                    <input type="hidden" name="sav[reg_show_password_strength_present]" value="1">
                                                                    <?php $this->checkbox( 'reg_show_password_strength', __( 'Show password strength bar', 'hmdia-login-registration' ), __( 'Shows a colored strength bar as users create a password on Registration, Password Reset, and Change Password forms. This setting controls the indicator. Password requirements still apply.', 'hmdia-login-registration' ) ); ?>
                                                                <?php endif; ?>
                                                            </div>
                                                            <?php if ( 'reg' !== $prefix ) : ?>
                                                                <div class="sav-form-placeholder-settings" data-sav-link-dependent="<?php echo esc_attr( $prefix . '_show_placeholders' ); ?>" <?php echo self::get( $prefix . '_show_placeholders' ) ? '' : 'hidden'; ?>>
                                                                    <div class="sav-grid two compact sav-control-grid sav-placeholder-grid">
                                                                        <?php $this->field( 'login_placeholder_email', __( 'Email placeholder', 'hmdia-login-registration' ) ); ?>
                                                                        <?php $this->field( 'login_placeholder_username', __( 'Username placeholder', 'hmdia-login-registration' ) ); ?>
                                                                        <?php $this->field( 'login_placeholder_username_email', __( 'Username or email placeholder', 'hmdia-login-registration' ) ); ?>
                                                                        <?php $this->field( 'login_placeholder_phone', __( 'Phone placeholder', 'hmdia-login-registration' ) ); ?>
                                                                        <?php $this->field( 'login_placeholder_password', __( 'Password placeholder', 'hmdia-login-registration' ) ); ?>
                                                                    </div>
                                                                </div>
                                                            <?php endif; ?>
                                                            <?php if ( 'reg' === $prefix ) { HMDIA_Registration_Forms::fields(); } ?>
                                                        </section>

                                                        <?php if ( 'reg' === $prefix ) : ?>
                                                            <section class="sav-form-settings-panel sav-extra-fields-panel" data-form-settings-panel="extra-fields" hidden>
                                                                <div class="sav-registration-fields-manager">
                                                                    <?php if ( class_exists( 'HMDIA_Registration_Registration_Fields' ) ) { HMDIA_Registration_Registration_Fields::render_admin_builder( self::get( 'reg_custom_fields' ), self::get( 'reg_field_order' ), array( $this, 'render_registration_core_field_row' ) ); } ?>
                                                                    <div hidden aria-hidden="true" class="sav-internal-password-visibility"><?php $this->checkbox( 'reg_show_password', __( 'Show Password', 'hmdia-login-registration' ) ); ?></div>
                                                                </div>
                                                            </section>
                                                        <?php endif; ?>

                                                        <section class="sav-form-settings-panel" data-form-settings-panel="links" hidden>
                                                            <?php if ( 'reg' === $prefix ) : ?>
                                                                <?php $this->checkbox( 'reg_show_login_prompt', __( 'Show “Already have an account?”', 'hmdia-login-registration' ) ); ?>
                                                                <div class="sav-form-dependent-panel" data-sav-link-dependent="reg_show_login_prompt" <?php echo self::get( 'reg_show_login_prompt' ) ? '' : 'hidden'; ?>>
                                                                    <div class="sav-grid two compact sav-control-grid sav-compact-secondary-grid sav-form-link-copy-grid">
                                                                        <?php
                                                                        $this->field( 'reg_login_prompt_text', __( 'Text', 'hmdia-login-registration' ) );
                                                                        $this->field( 'reg_login_prompt_link_text', __( 'Link text', 'hmdia-login-registration' ) );
                                                                        $this->form_destination_field( 'reg_login_url', __( 'Login page', 'hmdia-login-registration' ), __( 'Use default login page', 'hmdia-login-registration' ), __( 'Select a Login page.', 'hmdia-login-registration' ) );
                                                                        ?>
                                                                    </div>
                                                                </div>
                                                            <?php else : ?>
                                                                <div class="sav-login-nav-option">
                                                                    <?php $this->checkbox( 'login_show_register_prompt', __( 'Show “Don’t have an account?”', 'hmdia-login-registration' ) ); ?>
                                                                    <div class="sav-form-dependent-panel" data-sav-link-dependent="login_show_register_prompt" <?php echo self::get( 'login_show_register_prompt' ) ? '' : 'hidden'; ?>>
                                                                        <div class="sav-grid two compact sav-control-grid sav-compact-secondary-grid sav-form-link-copy-grid">
                                                                            <?php
                                                                            $this->field( 'login_register_prompt_text', __( 'Text', 'hmdia-login-registration' ) );
                                                                            $this->field( 'login_register_prompt_link_text', __( 'Link text', 'hmdia-login-registration' ) );
                                                                            $this->form_destination_field( 'login_register_url', __( 'Registration page', 'hmdia-login-registration' ), __( 'Use default registration page', 'hmdia-login-registration' ), __( 'Select a Registration page.', 'hmdia-login-registration' ) );
                                                                            ?>
                                                                        </div>
                                                                    </div>
                                                                </div>

                                                                <div class="sav-login-nav-option <?php echo self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" data-sav-password-option>
                                                                    <?php $this->checkbox( 'login_show_lost_password', __( 'Show “Lost your password?”', 'hmdia-login-registration' ) ); ?>
                                                                    <div class="sav-form-dependent-panel" data-sav-link-dependent="login_show_lost_password" <?php echo self::get( 'login_show_lost_password' ) ? '' : 'hidden'; ?>>
                                                                        <div class="sav-grid two compact sav-control-grid sav-compact-secondary-grid">
                                                                            <?php
                                                                            $this->field( 'login_lost_password_text', __( 'Link text', 'hmdia-login-registration' ) );
                                                                            $this->form_destination_field( 'login_lost_password_url', __( 'Password reset page', 'hmdia-login-registration' ), __( 'Use default password recovery', 'hmdia-login-registration' ) );
                                                                            ?>
                                                                        </div>
                                                                    </div>
                                                                </div>

                                                            <?php endif; ?>
                                                        </section>

                                                        <?php if ( 'login' === $prefix ) : ?>
                                                            <section class="sav-form-settings-panel" data-form-settings-panel="checkboxes" hidden>
                                                                <?php $this->checkbox( 'login_show_remember_me', __( 'Show “Remember me”', 'hmdia-login-registration' ) ); ?>
                                                            </section>
                                                        <?php else : ?>
                                                            <section class="sav-form-settings-panel" data-form-settings-panel="terms" hidden>
                                                                <?php $this->checkbox( 'reg_terms_enabled', __( 'Show accept terms', 'hmdia-login-registration' ) ); ?>
                                                                <div class="sav-terms-settings sav-form-dependent-panel" data-sav-terms-dependent="reg_terms_enabled" <?php echo self::get( 'reg_terms_enabled' ) ? '' : 'hidden'; ?>>
                                                                    <div class="sav-grid two compact sav-control-grid sav-form-link-copy-grid">
                                                                        <?php
                                                                        $this->field( 'reg_terms_text', __( 'Text', 'hmdia-login-registration' ) );
                                                                        $this->field( 'reg_terms_link_text', __( 'Link text', 'hmdia-login-registration' ) );
                                                                        $this->form_destination_field( 'reg_terms_url', __( 'Terms page', 'hmdia-login-registration' ), __( 'Select a page', 'hmdia-login-registration' ), __( 'Select a Terms page.', 'hmdia-login-registration' ) );
                                                                        ?>
                                                                    </div>
                                                                </div>
                                                            </section>
                                                        <?php endif; ?>

                                                        <?php if ( 'reg' === $prefix ) : ?>
                                                            <section class="sav-form-settings-panel" data-form-settings-panel="webhooks" hidden>
                                                                <?php self::render_form_webhooks( 'registration' ); ?>
                                                            </section>
                                                        <?php endif; ?>
                                                        <?php $this->legacy_form_design_inputs( $prefix ); ?>

                                                    </div>
                                                </div>
                                                <?php $this->form_designer_preview( $prefix ); ?>
                                            </article>
                                            <?php if ( 'reg' === $prefix ) { HMDIA_Registration_Forms::activate( 0 ); } ?>
                                        </section>
                                    <?php endforeach; ?>

                        <section class="sav-form-designer-panel sav-account-designer-panel" data-form-designer-panel="account" hidden>
                            <div class="sav-account-designer-workspace" data-sav-account-designer data-sav-preview-workspace data-account-settings-start="<?php echo esc_attr( $this->requested_account_addon() ); ?>">
                                <div class="sav-settings-sidebar sav-account-settings-sidebar">
                                <nav class="sav-account-settings-nav" aria-label="<?php esc_attr_e( 'Account designer sections', 'hmdia-login-registration' ); ?>">
                                    <button type="button" class="active" data-account-settings-tab="general" aria-selected="true"><span class="dashicons dashicons-admin-settings"></span><span><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></span></button>
                                    <button type="button" data-account-settings-tab="navigation" aria-selected="false"><span class="dashicons dashicons-welcome-widgets-menus"></span><span><?php esc_html_e( 'Navigation', 'hmdia-login-registration' ); ?></span></button>
                                    <?php $this->account_addon_nav(); ?>
                                </nav>
                                </div>

                                <div class="sav-account-settings-content">
                                    <?php $initial_account_preview = $this->account_preview_document(); ?>
                                    <div class="sav-account-preview-modal" data-sav-account-preview-modal hidden aria-hidden="true">
                                        <button type="button" class="sav-account-preview-modal-backdrop" data-sav-account-preview-modal-close tabindex="-1" aria-label="<?php esc_attr_e( 'Close full Account preview', 'hmdia-login-registration' ); ?>"></button>
                                        <section class="sav-account-preview-modal-dialog" data-sav-account-preview-modal-dialog role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Full Account preview', 'hmdia-login-registration' ); ?>">
                                            <header class="sav-account-preview-modal-header">
                                                <strong><?php esc_html_e( 'Account Preview', 'hmdia-login-registration' ); ?></strong>
                                                <button type="button" class="sav-account-preview-modal-close" data-sav-account-preview-modal-close aria-label="<?php esc_attr_e( 'Close full Account preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Close', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
                                            </header>
                                            <div class="sav-account-preview-modal-body">
                                                <iframe class="sav-account-preview-modal-frame" data-sav-account-preview-modal-frame title="<?php esc_attr_e( 'Full Account page preview', 'hmdia-login-registration' ); ?>" sandbox="allow-scripts" srcdoc="<?php echo esc_attr( $initial_account_preview ); ?>"></iframe>
                                            </div>
                                        </section>
                                    </div>

                                    <section class="sav-account-settings-panel sav-account-general-panel active" data-account-settings-panel="general">
                                        <h2 aria-labelledby="sav-account-section-general"><span id="sav-account-section-general"><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></span><?php self::render_compact_preview_button(); ?></h2>
                                        <div class="sav-grid two compact sav-control-grid sav-account-heading-fields"><?php
                                            $this->field( 'account_title', __( 'Account title', 'hmdia-login-registration' ) );
                                            $this->field( 'account_subtitle', __( 'Subtitle', 'hmdia-login-registration' ), 'text', __( 'Use {display_name} to show the signed-in user’s display name. Leave this field empty to hide the subtitle.', 'hmdia-login-registration' ) );
                                        ?></div>
                                        <div class="sav-grid two compact sav-control-grid sav-account-layout-fields"><?php
                                            $this->account_width_field();
                                            $this->select_field( 'account_navigation_layout', __( 'Layout', 'hmdia-login-registration' ), array( 'vertical' => 'Vertical', 'horizontal' => 'Horizontal' ) );
                                            $this->select_field( 'account_mobile_navigation', __( 'Mobile navigation', 'hmdia-login-registration' ), array( 'wrapped' => __( 'Wrapped tabs', 'hmdia-login-registration' ), 'scrollable' => __( 'Scrollable tabs', 'hmdia-login-registration' ), 'dropdown' => __( 'Dropdown menu', 'hmdia-login-registration' ), 'collapsible' => __( 'Icon menu', 'hmdia-login-registration' ) ) );
                                        ?></div>
                                        <?php $this->checkbox( 'account_show_headings', __( 'Show section headings', 'hmdia-login-registration' ), __( 'Show or hide headings such as Profile, Password, Security, Sessions, and add-on section headings.', 'hmdia-login-registration' ), '', false, false, false, false ); ?>
                                        <input type="hidden" name="sav[account_allow_email_change_present]" value="1">
                                        <?php $this->checkbox( 'account_allow_email_change', __( 'Allow users to change their email address', 'hmdia-login-registration' ), __( 'When off, the Email field in Profile is read-only. Users can still edit their other profile details. Email changes require the confirmation email to be enabled.', 'hmdia-login-registration' ) ); ?>
                                        <input type="hidden" name="sav[account_require_current_password_present]" value="1">
                                        <?php $this->checkbox( 'account_require_current_password', __( 'Require current password to change password', 'hmdia-login-registration' ), __( 'When enabled, users confirm their current password before changing it. When disabled, signed-in users can set a new password without entering their current password or an email code.', 'hmdia-login-registration' ) ); ?>
                                    </section>

                                    <section class="sav-account-settings-panel" data-account-settings-panel="navigation" hidden>
                                        <h2 aria-labelledby="sav-account-section-navigation"><span id="sav-account-section-navigation"><?php esc_html_e( 'Navigation', 'hmdia-login-registration' ); ?></span><?php self::render_compact_preview_button(); ?></h2>
                                        <?php $this->account_navigation_builder_field(); ?>
                                    </section>

                                    <?php $this->account_addon_panels(); ?>

                                    <dialog class="sav-card sav-account-live-preview sav-account-preview-pane hmdia-preview-drawer" data-sav-account-preview-pane aria-label="<?php esc_attr_e( 'Preview', 'hmdia-login-registration' ); ?>">
                                        <header class="sav-form-preview-toolbar sav-account-preview-toolbar">
                                            <span class="sav-form-preview-toolbar-title"><?php esc_html_e( 'Preview', 'hmdia-login-registration' ); ?></span>
                                            <div class="sav-form-preview-meta">
                                                <div class="sav-preview-device-toggle" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'hmdia-login-registration' ); ?>">
                                                    <button type="button" class="active" data-sav-account-preview-device="desktop" aria-label="<?php esc_attr_e( 'Desktop preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Desktop', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-desktop" aria-hidden="true"></span></button>
                                                    <button type="button" data-sav-account-preview-device="mobile" aria-label="<?php esc_attr_e( 'Mobile preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Mobile', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span></button>
                                                </div>
                                                <button type="button" class="sav-account-preview-expand sav-preview-expand" data-sav-account-preview-expand data-sav-preview-expand data-sav-preview-title="<?php esc_attr_e( 'Account page', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Open full Account preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Open full preview', 'hmdia-login-registration' ); ?>"><span class="sav-preview-expand-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5"></path></svg></span></button>
                                                <?php self::render_form_preview_shortcode( '[hmdia_account]' ); ?>
                                            </div>
                                            <?php self::render_preview_drawer_close(); ?>
                                        </header>
                                        <div class="sav-account-preview-stage" data-sav-account-preview-stage>
                                            <div class="sav-form-preview-loading sav-account-preview-loading" data-sav-account-preview-loading><?php esc_html_e( 'Loading preview…', 'hmdia-login-registration' ); ?></div>
                                            <iframe class="sav-account-preview-frame" data-sav-account-preview-frame title="<?php esc_attr_e( 'Account page preview', 'hmdia-login-registration' ); ?>" sandbox="allow-scripts" srcdoc="<?php echo esc_attr( $initial_account_preview ); ?>"></iframe>
                                        </div>
                                    </dialog>

                                </div>
                            </div>
                        </section>

                                    <section class="sav-form-designer-panel sav-popup-designer-panel" data-form-designer-panel="popup" hidden>
                                        <div class="sav-contact-designer-grid sav-popup-designer-grid" data-sav-popup-settings-designer data-sav-preview-workspace>
                                            <aside class="sav-settings-sidebar sav-contact-settings-sidebar sav-popup-settings-sidebar">
                                                <nav class="sav-form-settings-nav" role="tablist" aria-label="<?php esc_attr_e( 'Popup form settings', 'hmdia-login-registration' ); ?>">
                                                    <div class="sav-form-settings-group" role="presentation">
                                                        <button type="button" class="active" data-sav-popup-settings-tab="general" aria-selected="true"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><span><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></span></button>
                                                    </div>
                                                    <div class="sav-form-settings-group" role="presentation" data-sav-popup-design-navigation <?php echo self::get( 'woo_popup_enabled' ) ? '' : 'hidden'; ?>>
                                                        <span class="sav-form-settings-group-label"><?php esc_html_e( 'Design', 'hmdia-login-registration' ); ?></span>
                                                        <button type="button" data-sav-popup-settings-tab="appearance" aria-selected="false"><span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span><span><?php esc_html_e( 'Popup appearance', 'hmdia-login-registration' ); ?></span></button>
                                                        <button type="button" data-sav-popup-settings-tab="button" aria-selected="false"><span class="dashicons dashicons-button" aria-hidden="true"></span><span><?php esc_html_e( 'Button below form', 'hmdia-login-registration' ); ?></span></button>
                                                    </div>
                                                </nav>
                                            </aside>

                                            <div class="sav-contact-settings-content sav-popup-settings-content">
                                                <header class="sav-form-settings-pane-header">
                                                    <strong data-sav-popup-settings-title><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></strong>
                                                    <?php self::render_compact_preview_button(); ?>
                                                </header>
                                                <section class="sav-contact-settings-panel active" data-sav-popup-settings-panel="general">
                                                    <?php $this->checkbox( 'woo_popup_enabled', __( 'Enable sign-in / registration popup', 'hmdia-login-registration' ), __( 'The popup uses the Login and Registration templates by default. You can attach one reusable popup-specific design without changing either standard form.', 'hmdia-login-registration' ), 'sav-woo-popup-toggle' ); ?>
                                                    <div class="sav-popup-general-options" data-sav-woo-popup-options <?php echo self::get( 'woo_popup_enabled' ) ? '' : 'hidden'; ?>>
                                                        
                                                        <div class="sav-grid two compact sav-control-grid" data-sav-popup-form-controls><?php
                                                            $popup_modes = array( 'login' => __( 'Login only', 'hmdia-login-registration' ), 'registration' => __( 'Registration only', 'hmdia-login-registration' ), 'tabs' => __( 'Both with tabs', 'hmdia-login-registration' ) );
                                                            if ( 'legacy' === self::get( 'woo_popup_form_mode' ) ) {
                                                                $popup_modes = array( 'legacy' => __( 'Current behavior (login first)', 'hmdia-login-registration' ) ) + $popup_modes;
                                                            }
                                                            $this->select_field( 'woo_popup_form_mode', __( 'Popup content', 'hmdia-login-registration' ), $popup_modes );
                                                            echo '<div data-sav-popup-default-tab' . ( 'tabs' === self::get( 'woo_popup_form_mode' ) ? '' : ' hidden' ) . '>';
                                                            $this->select_field( 'woo_popup_default_tab', __( 'Default popup tab', 'hmdia-login-registration' ), array( 'login' => __( 'Login', 'hmdia-login-registration' ), 'registration' => __( 'Registration', 'hmdia-login-registration' ) ) );
                                                            echo '</div>';
                                                        ?></div>
                                                        <div class="sav-popup-toggle-stack"><?php $this->checkbox( 'woo_popup_force_open', __( 'Hide close button and prevent closing', 'hmdia-login-registration' ) ); ?></div>
                                                        <?php $this->popup_pages_field(); ?>
                                                        <?php $this->popup_login_redirect_field(); ?>
                                                    </div>
                                                    <div data-sav-woo-popup-options <?php echo self::get( 'woo_popup_enabled' ) ? '' : 'hidden'; ?>>
                                                        <h3 class="sav-option-heading-line"><span><?php esc_html_e( 'Login & Registration tabs', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'auth_tabs', __( 'Login & Registration tabs', 'hmdia-login-registration' ), array( __( 'Use [hmdia_auth] to show both forms with tabs. These labels also apply to the tabbed popup.', 'hmdia-login-registration' ) ), true ); ?></h3>
                                                        <div class="sav-grid two compact sav-control-grid" data-sav-auth-tab-settings><?php
                                                            $this->select_field( 'auth_default_tab', __( 'Default shortcode tab', 'hmdia-login-registration' ), array( 'login' => __( 'Login', 'hmdia-login-registration' ), 'registration' => __( 'Registration', 'hmdia-login-registration' ) ) );
                                                            $this->field( 'auth_login_tab_label', __( 'Login tab label', 'hmdia-login-registration' ) );
                                                            $this->field( 'auth_registration_tab_label', __( 'Registration tab label', 'hmdia-login-registration' ) );
                                                        ?></div>
                                                    </div>
                                                </section>

                                                <div class="sav-popup-option-panels" data-sav-woo-popup-options <?php echo self::get( 'woo_popup_enabled' ) ? '' : 'hidden'; ?>>
                                                    <section class="sav-contact-settings-panel" data-sav-popup-settings-panel="appearance" hidden>
                                                        <div class="sav-grid two compact sav-control-grid sav-woo-popup-controls">
                                                            <?php $this->popup_transparent_color_field(); ?>
                                                            <?php $this->field( 'woo_popup_blur', __( 'Background blur', 'hmdia-login-registration' ), 'number', '', array( 'min' => '0', 'max' => '30', 'step' => '1' ) ); ?>
                                                        </div>
                                                    </section>

                                                    <section class="sav-contact-settings-panel" data-sav-popup-settings-panel="button" hidden>
                                                        <?php $this->checkbox( 'woo_popup_button_enabled', __( 'Show button below popup form', 'hmdia-login-registration' ), '', 'sav-popup-button-toggle' ); ?>
                                                        <div class="sav-popup-button-options" data-sav-popup-button-options <?php echo self::get( 'woo_popup_button_enabled' ) ? '' : 'hidden'; ?>>
                                                            <div class="sav-grid two compact sav-control-grid">
                                                                <?php $this->field( 'woo_popup_button_label', __( 'Name', 'hmdia-login-registration' ) ); ?>
                                                                <?php $this->field( 'woo_popup_button_url', __( 'Link', 'hmdia-login-registration' ), 'url' ); ?>
                                                            </div>
                                                            <div class="sav-grid four compact sav-control-grid sav-popup-button-design-grid">
                                                                <?php
                                                                $this->field( 'woo_popup_button_background', __( 'Background color', 'hmdia-login-registration' ), 'color' );
                                                                $this->field( 'woo_popup_button_color', __( 'Text color', 'hmdia-login-registration' ), 'color' );
                                                                $this->field( 'woo_popup_button_font_size', __( 'Font size', 'hmdia-login-registration' ), 'number', '', array( 'min' => '10', 'max' => '32', 'step' => '1' ) );
                                                                $this->field( 'woo_popup_button_font_weight', __( 'Font weight', 'hmdia-login-registration' ), 'number', '100–900', array( 'min' => '100', 'max' => '900', 'step' => '50' ) );
                                                                $this->field( 'woo_popup_button_border_width', __( 'Border size', 'hmdia-login-registration' ), 'number', '', array( 'min' => '0', 'max' => '10', 'step' => '1' ) );
                                                                $this->field( 'woo_popup_button_border_color', __( 'Border color', 'hmdia-login-registration' ), 'color' );
                                                                $this->field( 'woo_popup_button_radius', __( 'Border radius', 'hmdia-login-registration' ), 'number', '', array( 'min' => '0', 'max' => '40', 'step' => '1' ) );
                                                                $this->field( 'woo_popup_button_padding', __( 'Padding', 'hmdia-login-registration' ), 'number', '', array( 'min' => '0', 'max' => '40', 'step' => '1' ) );
                                                                ?>
                                                            </div>
                                                            <div class="sav-popup-button-margin-grid"><?php $this->box_values_field( 'woo_popup_button_margin', __( 'Margin', 'hmdia-login-registration' ), array( 'top' => 'Top', 'right' => 'Right', 'bottom' => 'Bottom', 'left' => 'Left' ), 80, '' ); ?></div>
                                                        </div>
                                                    </section>
                                                </div>
                                            </div>
                                            <?php $this->popup_designer_preview(); ?>
                                        </div>
                                    </section>
                                    <?php if ( class_exists( 'HMDIA_Registration_Contact_Form' ) ) { HMDIA_Registration_Contact_Form::render_designer_panel( $this->contact_form_preview_document( 'desktop', false, 0, true ) ); } ?>
                                    <?php
                                    if ( class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
                                        HMDIA_Registration_Form_Design_Templates::render_admin_panel();
                                    }
                                    ?>

                                </div>
                            </div>
                        </section>

                        <section class="sav-tab" data-panel="emails">
                            <?php $this->tab_toolbar( 'Email Designer', 'emails' ); ?>
                            <?php
                            $email_templates = array(
                                'registration_otp'   => 'Registration Email OTP',
                                'registration_link'  => 'Registration Magic Link',
                                'registration'       => 'Welcome email',
                                'otp'                => 'Sign-in Email OTP',
                                'login_link'         => 'Sign-in Magic Link',
                                'login'              => 'Sign-in notification',
                                'reset'              => 'Password reset',
                                'password_changed'        => 'Password changed',
                                'email_change_requested'  => 'Email change requested',
                                'email_change_confirm'    => 'Confirm your new email address',
                                'email_change_completed'  => 'Email address changed',
                                'approval_pending_user'   => 'Registration received',
                                'approval_user'           => 'Account approved',
                                'approval_rejected_user'  => 'Registration rejected',
                                'account_deleted_user'    => 'Account deleted',
                                'admin_registration'      => 'New registration',
                                'approval_admin'           => 'Registration approval required',
                                'account_deleted_admin'   => 'Account deleted',
                                'password_changed_admin'  => __( 'Password changed', 'hmdia-login-registration' ),
                                'admin_login'             => 'Sign-in notification',
                                'temporary_access'        => 'Temporary access',
                            );
                            $email_user_templates  = array( 'registration_otp', 'registration_link', 'registration', 'otp', 'login_link', 'login', 'reset', 'password_changed', 'email_change_requested', 'email_change_confirm', 'email_change_completed', 'approval_pending_user', 'approval_user', 'approval_rejected_user', 'account_deleted_user', 'temporary_access' );
                            $email_admin_templates = array( 'admin_registration', 'admin_login', 'password_changed_admin', 'account_deleted_admin', 'approval_admin' );
                            $email_active_settings = array(
                                'registration_otp'   => 'email_registration_otp_active',
                                'registration_link'  => 'email_registration_link_active',
                                'registration'       => 'email_registration_active',
                                'otp'                => 'email_otp_active',
                                'login_link'         => 'email_login_link_active',
                                'login'              => 'email_login_active',
                                'reset'              => 'email_reset_active',
                                'email_change_confirm'   => 'email_change_confirm_active',
                                'email_change_requested' => 'email_change_requested_active',
                                'email_change_completed' => 'email_change_completed_active',
                                'password_changed'       => 'email_password_changed_active',
                                'password_changed_admin' => 'email_password_changed_admin_active',
                                'account_deleted_user'   => 'email_account_deleted_user_active',
                                'admin_registration' => 'email_admin_registration_active',
                                'account_deleted_admin'  => 'email_account_deleted_admin_active',
                                'admin_login'        => 'email_admin_login_active',
                                'security_alert'     => 'security_alert_enabled',
                            );
                            $email_pro_active_templates = array( 'login', 'admin_login' );
                            $email_always_active_templates = array( 'temporary_access' );
                            $email_visible_pro_templates = array( 'login', 'admin_login', 'temporary_access' );
                            $email_verification_controls = array(
                                'registration_otp'  => array( 'setting' => 'registration_verification', 'label' => 'Registration Email OTP' ),
                                'registration_link' => array( 'setting' => 'registration_verification_link', 'label' => 'Registration Magic Link' ),
                                'otp'               => array( 'setting' => 'email_otp_active', 'label' => 'Email OTP authentication' ),
                                'login_link'        => array( 'setting' => 'login_verification_link', 'label' => 'Sign-in Magic Link' ),
                                'security_alert'    => array( 'setting' => 'security_alert_enabled', 'label' => 'Suspicious activity alerts' ),
                            );
                            $email_common_variables = array( '{site_name}', '{user_name}', '{email}' );
                            if ( self::get( 'reg_show_first_name' ) ) {
                                $email_common_variables[] = '{first_name}';
                            }
                            if ( self::get( 'reg_show_last_name' ) ) {
                                $email_common_variables[] = '{last_name}';
                            }
                            if ( self::get( 'reg_show_phone' ) ) {
                                $email_common_variables[] = '{phone}';
                            }
                            $email_template_variables = array(
                                'registration_otp'   => array_merge( $email_common_variables, array( '{code}', '{expires_minutes}', '{site_url}', '{year}' ) ),
                                'registration_link'  => array_merge( $email_common_variables, array( '{verification_link}', '{expires_minutes}', '{site_url}', '{year}' ) ),
                                'registration'       => array_merge( $email_common_variables, array( '{login_url}', '{site_url}', '{year}' ) ),
                                'otp'                => array_merge( $email_common_variables, array( '{code}', '{expires_minutes}', '{site_url}', '{year}' ) ),
                                'login_link'         => array_merge( $email_common_variables, array( '{verification_link}', '{expires_minutes}', '{site_url}', '{year}' ) ),
                                'login'              => array_merge( $email_common_variables, array( '{ip}', '{time}', '{site_url}', '{year}' ) ),
                                'reset'              => array_merge( $email_common_variables, array( '{reset_url}', '{site_url}', '{year}' ) ),
                                'email_change_confirm'    => array_merge( $email_common_variables, array( '{old_email}', '{new_email}', '{verification_link}', '{site_url}', '{year}' ) ),
                                'email_change_requested'  => array_merge( $email_common_variables, array( '{old_email}', '{new_email}', '{site_url}', '{year}' ) ),
                                'email_change_completed'  => array_merge( $email_common_variables, array( '{old_email}', '{new_email}', '{time}', '{site_url}', '{year}' ) ),
                                'password_changed'        => array_merge( $email_common_variables, array( '{time}', '{site_url}', '{year}' ) ),
                                'approval_pending_user'   => array_merge( $email_common_variables, array( '{site_url}', '{year}' ) ),
                                'approval_user'           => array_merge( $email_common_variables, array( '{login_url}', '{site_url}', '{year}' ) ),
                                'approval_rejected_user'  => array_merge( $email_common_variables, array( '{site_url}', '{year}' ) ),
                                'account_deleted_user'    => array_merge( $email_common_variables, array( '{time}', '{site_url}', '{year}' ) ),
                                'admin_registration'      => array_merge( $email_common_variables, array( '{registration_method}', '{registration_fields}', '{ip}', '{time}', '{site_url}', '{year}' ) ),
                                'approval_admin'           => array_merge( $email_common_variables, array( '{review_url}', '{ip}', '{time}', '{site_url}', '{year}' ) ),
                                'account_deleted_admin'   => array_merge( $email_common_variables, array( '{user_id}', '{roles}', '{deleted_by}', '{time}', '{site_url}', '{year}' ) ),
                                'password_changed_admin'  => array( '{site_name}', '{user_name}', '{email}', '{time}', '{site_url}', '{year}' ),
                                'admin_login'        => array_merge( $email_common_variables, array( '{signin_method}', '{ip}', '{time}', '{site_url}', '{year}' ) ),
                                'security_alert'     => array( '{site_name}', '{site_url}', '{email}', '{ip}', '{attempts}', '{login_attempts}', '{registration_attempts}', '{period_minutes}', '{window_started}', '{time}', '{year}' ),
                                'temporary_access'   => array( '{site_name}', '{site_url}', '{email}', '{access_link}', '{expires_at}', '{usage_limit}', '{year}' ),
                            );
                            $email_explanations = array(
                                'registration_otp'      => __( 'Sent to a new user when Registration Email OTP verification is enabled. It delivers the one-time code required to verify the email address and finish registration.', 'hmdia-login-registration' ),
                                'registration_link'     => __( 'Sent to a new user when Registration Magic Link verification is enabled. The single-use link verifies the email address and finishes registration.', 'hmdia-login-registration' ),
                                'registration'          => __( 'Sent after a user account is created successfully when the Welcome email is active.', 'hmdia-login-registration' ),
                                'otp'                   => __( 'Sent when Email OTP is used for sign-in or as a second factor. It delivers the code needed to finish signing in.', 'hmdia-login-registration' ),
                                'login_link'            => __( 'Sent when Sign-in Magic Link is enabled, including Passwordless Magic Link. The single-use link completes sign-in.', 'hmdia-login-registration' ),
                                'login'                 => __( 'Sent to the user after a successful sign-in when Sign-in notification is active.', 'hmdia-login-registration' ),
                                'reset'                 => __( 'Sent when a user requests a password reset. This email is unavailable while global Passwordless authentication is active.', 'hmdia-login-registration' ),
                                'email_change_confirm'     => __( 'Sent to the new address for confirmation. Disabling this email prevents users from changing their email address.', 'hmdia-login-registration' ),
                                'email_change_requested'   => __( 'Sent to the user’s current email address as a security notice when an Account email change is requested.', 'hmdia-login-registration' ),
                                'email_change_completed'   => __( 'Notifies the previous email address when an account email changes and provides instructions for reporting unauthorized changes.', 'hmdia-login-registration' ),
                                'password_changed'         => __( 'Sent to the user after a successful password change from the HMDIA Account page.', 'hmdia-login-registration' ),
                                'approval_pending_user'    => __( 'Sent to a new user when New user approval is set to Admin approval, confirming that the registration is waiting for review.', 'hmdia-login-registration' ),
                                'approval_user'            => __( 'Sent to the user after an administrator approves a registration that was waiting for approval.', 'hmdia-login-registration' ),
                                'approval_rejected_user'   => __( 'Sent to the user after an administrator rejects a registration that was waiting for approval.', 'hmdia-login-registration' ),
                                'account_deleted_user'     => __( 'Sent to the user after an administrator successfully deletes the account from HMDIA → Users → All Users.', 'hmdia-login-registration' ),
                                'admin_registration'       => __( 'Sent to the configured administrator notification address after a new account is created, when New registration is active.', 'hmdia-login-registration' ),
                                'approval_admin'           => __( 'Notifies administrators when a registration requires approval and includes a direct review link.', 'hmdia-login-registration' ),
                                'account_deleted_admin'    => __( 'Sent to the configured administrator notification address after an account is successfully deleted from HMDIA → Users → All Users.', 'hmdia-login-registration' ),
                                'password_changed_admin'   => __( 'WordPress notifies the site administrator after password resets, except when the account uses the administrator email address.', 'hmdia-login-registration' ),
                                'admin_login'           => __( 'Sent to the configured administrator notification address after a successful user sign-in when Admin sign-in notification is active.', 'hmdia-login-registration' ),
                                'security_alert'        => __( 'Sent to the Suspicious activity alert address when one IP reaches the configured sign-in or registration attempt threshold within the monitoring period.', 'hmdia-login-registration' ),
                                'temporary_access'      => __( 'Sent when an administrator emails a Temporary Access link. The recipient can sign in without registration or a password until the link expires.', 'hmdia-login-registration' ),
                            );
                            $addon_email_sources = $this->addon_email_sources();
                            ?>

                            <nav class="sav-email-source-tabs" data-email-source-tabs aria-label="<?php esc_attr_e( 'Email sources', 'hmdia-login-registration' ); ?>">
                                <button type="button" class="active" data-email-source-tab="design" aria-current="page"><span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span><span><?php esc_html_e( 'Design & Test', 'hmdia-login-registration' ); ?></span></button>
                                <button type="button" data-email-source-tab="core"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Login & Registration', 'hmdia-login-registration' ); ?></span><span class="sav-email-source-badge core"><?php esc_html_e( 'CORE', 'hmdia-login-registration' ); ?></span></button>
                                <?php foreach ( $addon_email_sources as $email_source ) : ?>
                                    <button type="button" data-email-source-tab="<?php echo esc_attr( $email_source['id'] ); ?>"><span class="dashicons <?php echo esc_attr( $email_source['icon'] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $email_source['label'] ); ?></span><?php if ( '' !== $email_source['badge'] ) : ?><span class="sav-email-source-badge addon"><?php echo esc_html( $email_source['badge'] ); ?></span><?php endif; ?></button>
                                <?php endforeach; ?>
                            </nav>

                            <?php
                                $mail_form = HMDIA_Registration_Form_Emails::selected();
                                $form_messages = null === $mail_form ? array() : ( HMDIA_Registration_Forms::record( $mail_form )['emails'] ?? array() );
                                HMDIA_Registration_Form_Emails::toolbar( $mail_form );
                                if ( null !== $mail_form ) {
                                    $email_admin_templates = array_intersect( $email_admin_templates, HMDIA_Registration_Form_Emails::TYPES );
                                    $email_user_templates  = array_intersect( $email_user_templates, HMDIA_Registration_Form_Emails::TYPES );
                                }
                                $this->contact_email_form_selector( $addon_email_sources );
                                ?>
                            <?php $this->addon_email_form_selectors( $addon_email_sources ); ?>
                            <div class="sav-email-workspace sav-email-vertical-workspace sav-email-clean-workspace">
                                <aside class="sav-email-nav-card" aria-label="Email designer navigation">
                                    <div class="sav-email-source-nav sav-email-design-navigation" data-email-source-nav="design">
                                        <nav class="sav-email-nav-items sav-email-design-tabs" aria-label="<?php esc_attr_e( 'Email design and test sections', 'hmdia-login-registration' ); ?>">
                                            <button type="button" class="active" data-email-section-tab="canvas" aria-current="page"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><span><?php esc_html_e( 'General', 'hmdia-login-registration' ); ?></span></button>
                                            <button type="button" data-email-section-tab="logo"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><span><?php esc_html_e( 'Header & Logo', 'hmdia-login-registration' ); ?></span></button>
                                            <button type="button" data-email-section-tab="content"><span class="dashicons dashicons-editor-alignleft" aria-hidden="true"></span><span><?php esc_html_e( 'Content', 'hmdia-login-registration' ); ?></span></button>
                                            <button type="button" data-email-section-tab="footer"><span class="dashicons dashicons-editor-insertmore" aria-hidden="true"></span><span><?php esc_html_e( 'Footer', 'hmdia-login-registration' ); ?></span></button>
                                            <div class="sav-email-template-nav-row sav-email-test-nav-row" role="presentation">
                                                <button type="button" class="sav-email-nav-direct sav-email-test-nav" data-email-section-tab="test_email">
                                                    <span class="dashicons dashicons-email-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Test email', 'hmdia-login-registration' ); ?></span>
                                                </button>
                                                <?php $this->info_help( 'email_nav_test', __( 'Test email', 'hmdia-login-registration' ), array( __( 'It uses the current test content and design to check WordPress email delivery; it is never sent automatically.', 'hmdia-login-registration' ) ) ); ?>
                                            </div>
                                        </nav>
                                    </div>

                                    <div class="sav-email-source-nav sav-email-recipient-navigation" data-email-source-nav="core" hidden>
                                        <section class="sav-email-recipient-section sav-email-recipient-section-admin">
                                            <h3 id="sav-email-recipient-heading-core-admin" class="sav-email-recipient-heading"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><span><?php esc_html_e( 'Admin emails', 'hmdia-login-registration' ); ?></span><span class="sav-email-recipient-badge admin">ADMIN</span></h3>
                                            <nav class="sav-email-nav-items" aria-labelledby="sav-email-recipient-heading-core-admin">
                                            <?php foreach ( $email_admin_templates as $key ) : ?>
                                                <?php
                                                $label = $email_templates[ $key ];
                                                $status_setting = isset( $email_active_settings[ $key ] ) ? $email_active_settings[ $key ] : '';
                                                $verification_control = isset( $email_verification_controls[ $key ] ) ? $email_verification_controls[ $key ] : null;
                                                $status_pro_locked = ( in_array( $key, $email_pro_active_templates, true ) || in_array( $key, $email_visible_pro_templates, true ) ) && ! $is_pro;
                                                $approval_managed = 'approval_admin' === $key;
                                                $status_setting = $approval_managed ? 'registration_access_mode' : $status_setting;
                                                $managed_status = $approval_managed || (bool) $verification_control;
                                                $status_active = 'approval_admin' === $key
                                                    ? HMDIA_Registration_Forms::uses_approval()
                                                    : ( ! $status_pro_locked && in_array( $key, $email_always_active_templates, true )
                                                        ? true
                                                        : ( $status_setting && ! $status_pro_locked && (bool) self::get( $status_setting ) ) );
                                                ?>
                                                <div class="sav-email-template-nav-row sav-email-template-nav-row-admin"<?php echo $managed_status ? ' data-sav-managed-email-setting="' . esc_attr( $status_setting ) . '"' : ''; ?><?php echo $managed_status && ! $status_active ? ' hidden' : ''; ?>>
                                                    <button type="button" class="sav-email-template-nav sav-email-template-nav-admin" data-email-section-tab="<?php echo esc_attr( $key ); ?>">
                                                        <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                                                        <span class="sav-email-nav-template-label"><?php echo esc_html( $label ); ?><?php if ( in_array( $key, $email_visible_pro_templates, true ) && ! $is_pro ) : ?> <span class="sav-pro-badge sav-email-template-pro-badge" data-sav-pro-feature="<?php echo esc_attr( $label ); ?>">PRO</span><?php endif; ?></span>
                                                        <span class="sav-email-nav-status <?php echo $status_active ? 'is-active' : 'is-inactive'; ?>" data-email-status-for="<?php echo esc_attr( $status_setting ); ?>"><?php echo $status_active ? esc_html__( 'Active', 'hmdia-login-registration' ) : esc_html__( 'Inactive', 'hmdia-login-registration' ); ?></span>
                                                    </button>
                                                    <?php $this->info_help( 'email_nav_' . $key, $label, array( $email_explanations[ $key ] ) ); ?>
                                                </div>
                                            <?php endforeach; ?>
                                            <?php do_action( 'hmdia_email_admin_nav_items' ); ?>
                                            </nav>
                                        </section>

                                        <section class="sav-email-recipient-section sav-email-recipient-section-user">
                                            <h3 id="sav-email-recipient-heading-core-user" class="sav-email-recipient-heading"><span class="dashicons dashicons-groups" aria-hidden="true"></span><span><?php esc_html_e( 'User emails', 'hmdia-login-registration' ); ?></span><span class="sav-email-recipient-badge user">USER</span></h3>
                                            <nav class="sav-email-nav-items" aria-labelledby="sav-email-recipient-heading-core-user">
                                            <?php foreach ( $email_user_templates as $key ) : ?>
                                                <?php
                                                $label = $email_templates[ $key ];
                                                $status_setting = isset( $email_active_settings[ $key ] ) ? $email_active_settings[ $key ] : '';
                                                $verification_control = isset( $email_verification_controls[ $key ] ) ? $email_verification_controls[ $key ] : null;
                                                $status_pro_locked = ( in_array( $key, $email_pro_active_templates, true ) || in_array( $key, $email_visible_pro_templates, true ) ) && ! $is_pro;
                                                $approval_managed = in_array( $key, array( 'approval_pending_user', 'approval_user', 'approval_rejected_user' ), true );
                                                if ( $approval_managed ) {
                                                    $status_setting = 'registration_access_mode';
                                                }
                                                $managed_status = $approval_managed || (bool) $verification_control;
                                                $status_active = $approval_managed
                                                    ? HMDIA_Registration_Forms::uses_approval()
                                                    : ( ! $status_pro_locked && in_array( $key, $email_always_active_templates, true )
                                                    ? true
                                                    : ( $verification_control
                                                    ? (bool) self::get( $verification_control['setting'] )
                                                    : ( $status_setting && ! $status_pro_locked && (bool) self::get( $status_setting ) ) ) );
                                                ?>
                                                <div class="sav-email-template-nav-row <?php echo 'reset' === $key && self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" <?php echo 'reset' === $key ? 'data-sav-password-option' : ''; ?><?php echo $managed_status ? ' data-sav-managed-email-setting="' . esc_attr( $status_setting ) . '"' : ''; ?><?php echo $managed_status && ! $status_active ? ' hidden' : ''; ?>>
                                                    <button type="button" class="sav-email-template-nav" data-email-section-tab="<?php echo esc_attr( $key ); ?>">
                                                        <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                                                        <span class="sav-email-nav-template-label"><?php echo esc_html( $label ); ?><?php if ( in_array( $key, $email_visible_pro_templates, true ) && ! $is_pro ) : ?> <span class="sav-pro-badge sav-email-template-pro-badge" data-sav-pro-feature="<?php echo esc_attr( $label ); ?>">PRO</span><?php endif; ?></span>
                                                        <span class="sav-email-nav-status <?php echo $status_active ? 'is-active' : 'is-inactive'; ?>" data-email-status-for="<?php echo esc_attr( $status_setting ); ?>"><?php echo $status_active ? esc_html__( 'Active', 'hmdia-login-registration' ) : esc_html__( 'Inactive', 'hmdia-login-registration' ); ?></span>
                                                    </button>
                                                    <?php $this->info_help( 'email_nav_' . $key, $label, array( $email_explanations[ $key ] ) ); ?>
                                                </div>
                                            <?php endforeach; ?>
                                            <?php do_action( 'hmdia_email_user_nav_items' ); ?>
                                            </nav>
                                        </section>
                                    </div>

                                    <?php $this->addon_email_nav_groups( $addon_email_sources ); ?>
                                </aside>

                                <div class="sav-email-vertical-content sav-email-clean-content">
                                    <section class="sav-email-section active" data-email-section-panel="canvas" data-email-source-panel="design" data-email-preview-type="design_sample">
                                        <article class="sav-card sav-email-section-card sav-email-split-card" data-sav-preview-workspace>
                                            <div class="sav-email-edit-pane">
                                                <div class="sav-card-heading sav-email-template-heading">
                                                    <div><h2>General</h2></div>
                                                    <?php self::render_compact_preview_button(); ?>
                                                </div>
                                                <div class="sav-email-setting-group">
                                                    <h3><?php esc_html_e( 'Sender', 'hmdia-login-registration' ); ?></h3>
                                                    <div class="sav-grid two compact sav-control-grid sav-email-address-grid"><?php
                                                        $sender_suggestion = get_option( 'hmdia_registration_email_sender_suggestion' )
                                                            ? is_email( (string) get_option( 'admin_email', '' ) )
                                                            : false;
                                                        $this->field( 'email_from_name', __( 'From name', 'hmdia-login-registration' ) );
                                                        $this->field(
                                                            'email_from_email',
                                                            __( 'From email', 'hmdia-login-registration' ),
                                                            'email',
                                                            $sender_suggestion ? __( 'The placeholder shows your WordPress administration email. Leave this field blank to use your WordPress or SMTP sender.', 'hmdia-login-registration' ) : '',
                                                            array( 'placeholder' => $sender_suggestion )
                                                        );
                                                    ?></div>
                                                </div>
                                                <div class="sav-email-setting-group">
                                                    <div class="sav-grid two compact sav-control-grid sav-email-address-grid">
                                                        <?php $this->field( 'admin_notify_email', __( 'Admin notification email', 'hmdia-login-registration' ), 'email' ); ?>
                                                    </div>
                                                </div>
                                                <div class="sav-email-setting-group">
                                                    <h3><?php esc_html_e( 'Layout', 'hmdia-login-registration' ); ?></h3>
                                                    <div class="sav-grid two compact sav-control-grid"><?php
                                                        $this->field( 'email_background', __( 'Page background', 'hmdia-login-registration' ), 'color' );
                                                        $this->field( 'email_card_width', __( 'Card width', 'hmdia-login-registration' ), 'number', '', array( 'min' => '320', 'max' => '900' ) );
                                                        $this->field( 'email_card_gap', __( 'Card gap', 'hmdia-login-registration' ), 'number', '', array( 'min' => '0', 'max' => '80' ) );
                                                    ?></div>
                                                </div>
                                                <div class="sav-email-setting-group sav-email-setting-group-wide">
                                                    <h3><?php esc_html_e( 'Card shadow', 'hmdia-login-registration' ); ?></h3>
                                                    <?php $this->checkbox( 'email_preview_shadow', __( 'Enable shadow', 'hmdia-login-registration' ), __( 'Adds a shadow around the email card.', 'hmdia-login-registration' ) ); ?>
                                                    <div data-sav-email-preview-shadow-options <?php echo self::get( 'email_preview_shadow' ) ? '' : 'hidden'; ?>>
                                                        <div class="sav-grid two compact sav-control-grid"><?php
                                                            $this->field( 'email_preview_shadow_color', __( 'Shadow color', 'hmdia-login-registration' ), 'color' );
                                                            $this->field( 'email_preview_shadow_opacity', __( 'Opacity (%)', 'hmdia-login-registration' ), 'number', '', array( 'min' => '0', 'max' => '100' ) );
                                                            $this->field( 'email_preview_shadow_x', __( 'Horizontal offset (px)', 'hmdia-login-registration' ), 'number', '', array( 'min' => '-80', 'max' => '80' ) );
                                                            $this->field( 'email_preview_shadow_y', __( 'Vertical offset (px)', 'hmdia-login-registration' ), 'number', '', array( 'min' => '-80', 'max' => '80' ) );
                                                            $this->field( 'email_preview_shadow_blur', __( 'Blur (px)', 'hmdia-login-registration' ), 'number', '', array( 'min' => '0', 'max' => '100' ) );
                                                        ?></div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php $this->email_live_preview( 'design_sample', __( 'General design', 'hmdia-login-registration' ) ); ?>
                                        </article>
                                    </section>

                                    <section class="sav-email-section" data-email-section-panel="logo" data-email-source-panel="design" data-email-preview-type="registration_otp" hidden>
                                        <article class="sav-card sav-email-section-card sav-email-split-card" data-sav-preview-workspace>
                                            <div class="sav-email-edit-pane">
                                                <div class="sav-card-heading sav-email-template-heading">
                                                    <div><h2><?php esc_html_e( 'Header & Logo', 'hmdia-login-registration' ); ?></h2></div>
                                                    <?php self::render_compact_preview_button(); ?>
                                                </div>
                                                <div class="sav-email-design-section-toggle" data-email-design-toggle="logo">
                                                    <?php $this->checkbox( 'email_logo_enabled', __( 'Show Logo Section on email', 'hmdia-login-registration' ) ); ?>
                                                    <input type="hidden" name="sav[email_logo_enabled_present]" value="1">
                                                </div>
                                                <div class="sav-email-design-dependent" data-email-design-options="logo"<?php echo self::get( 'email_logo_enabled' ) ? '' : ' hidden'; ?>>
                                                    <div class="sav-email-setting-group">
                                                        <h3><?php esc_html_e( 'Logo', 'hmdia-login-registration' ); ?></h3>
                                                        <?php $this->field( 'email_logo', __( 'Image URL', 'hmdia-login-registration' ), 'url' ); ?>
                                                        <?php if ( current_user_can( 'upload_files' ) ) : ?>
                                                            <div class="sav-email-logo-media" data-sav-email-logo-media hidden>
                                                                <span><?php esc_html_e( 'Or', 'hmdia-login-registration' ); ?></span>
                                                                <button type="button" class="button" data-sav-email-logo-choose aria-haspopup="dialog" aria-controls="wp-media-modal" data-media-title="<?php esc_attr_e( 'Choose a logo image', 'hmdia-login-registration' ); ?>" data-media-button="<?php esc_attr_e( 'Use this image', 'hmdia-login-registration' ); ?>"><?php esc_html_e( 'Choose from Media Library', 'hmdia-login-registration' ); ?></button>
                                                                <span role="status" data-hmdia-media-picker-status></span>
                                                            </div>
                                                        <?php endif; ?>
                                                        <div class="sav-grid two compact sav-control-grid"><?php
                                                            $this->field( 'email_logo_width', __( 'Width', 'hmdia-login-registration' ), 'number', '', array( 'min' => '20', 'max' => '400' ) );
                                                            $this->select_field( 'email_logo_align', __( 'Alignment', 'hmdia-login-registration' ), array( 'left' => 'Left', 'center' => 'Middle', 'right' => 'Right' ) );
                                                        ?></div>
                                                    </div>
                                                    <?php $this->card_design_fields( 'email_logo_card', false ); ?>
                                                </div>
                                            </div>
                                            <?php $this->email_live_preview( 'registration_otp', __( 'Header & Logo design', 'hmdia-login-registration' ) ); ?>
                                        </article>
                                    </section>

                                    <section class="sav-email-section" data-email-section-panel="content" data-email-source-panel="design" data-email-preview-type="design_sample" hidden>
                                        <article class="sav-card sav-email-section-card sav-email-split-card" data-sav-preview-workspace>
                                            <div class="sav-email-edit-pane">
                                                <div class="sav-card-heading sav-email-template-heading">
                                                    <div><h2>Content</h2></div>
                                                    <?php self::render_compact_preview_button(); ?>
                                                </div>
                                                <div class="sav-email-setting-group">
                                                    <h3><?php esc_html_e( 'Typography', 'hmdia-login-registration' ); ?></h3>
                                                    <div class="sav-grid two compact sav-control-grid"><?php
                                                        $this->field( 'email_content_card_font_size', __( 'Font size', 'hmdia-login-registration' ), 'number', '', array( 'min' => '8', 'max' => '48' ) );
                                                        $this->field( 'email_content_card_font_weight', __( 'Font weight', 'hmdia-login-registration' ), 'number', '', array( 'min' => '100', 'max' => '900', 'step' => '50' ) );
                                                    ?></div>
                                                </div>
                                                <?php
                                                $this->card_design_fields( 'email_content_card', true );
                                                $this->email_content_component_fields( 'email_button', __( 'Button', 'hmdia-login-registration' ) );
                                                $this->email_content_component_fields( 'email_code', __( 'One-time code', 'hmdia-login-registration' ) );
                                                ?>
                                            </div>
                                            <?php $this->email_live_preview( 'design_sample', __( 'Content design', 'hmdia-login-registration' ) ); ?>
                                        </article>
                                    </section>

                                    <section class="sav-email-section" data-email-section-panel="footer" data-email-source-panel="design" data-email-preview-type="registration_otp" hidden>
                                        <article class="sav-card sav-email-section-card sav-email-split-card" data-sav-preview-workspace>
                                            <div class="sav-email-edit-pane">
                                                <div class="sav-card-heading sav-email-template-heading">
                                                    <div><h2>Footer</h2></div>
                                                    <?php self::render_compact_preview_button(); ?>
                                                </div>
                                                <div class="sav-email-design-section-toggle" data-email-design-toggle="footer">
                                                    <?php $this->checkbox( 'email_footer_enabled', __( 'Show Footer section on email', 'hmdia-login-registration' ) ); ?>
                                                    <input type="hidden" name="sav[email_footer_enabled_present]" value="1">
                                                </div>
                                                <div class="sav-email-design-dependent" data-email-design-options="footer"<?php echo self::get( 'email_footer_enabled' ) ? '' : ' hidden'; ?>>
                                                    <div class="sav-email-setting-group">
                                                        <?php $this->email_editor( 'email_footer', __( 'Footer text', 'hmdia-login-registration' ), '', 5 ); ?>
                                                        <?php $this->email_variable_chips( array( '{site_name}', '{year}', '{site_url}' ) ); ?>
                                                    </div>
                                                    <div class="sav-email-setting-group">
                                                        <h3><?php esc_html_e( 'Typography', 'hmdia-login-registration' ); ?></h3>
                                                        <div class="sav-grid two compact sav-control-grid"><?php
                                                            $this->field( 'email_footer_card_font_size', __( 'Font size', 'hmdia-login-registration' ), 'number', '', array( 'min' => '8', 'max' => '48' ) );
                                                            $this->field( 'email_footer_card_font_weight', __( 'Font weight', 'hmdia-login-registration' ), 'number', '', array( 'min' => '100', 'max' => '900', 'step' => '50' ) );
                                                        ?></div>
                                                    </div>
                                                    <?php $this->card_design_fields( 'email_footer_card', true ); ?>
                                                </div>
                                            </div>
                                            <?php $this->email_live_preview( 'registration_otp', __( 'Footer design', 'hmdia-login-registration' ) ); ?>
                                        </article>
                                    </section>

                                    <section class="sav-email-section sav-email-template-panel" data-email-section-panel="test_email" data-email-source-panel="design" data-email-preview-type="test" hidden>
                                        <article class="sav-card sav-email-template sav-email-section-card sav-email-split-card sav-test-email-card" data-sav-preview-workspace data-email-type="test" data-email-label="Test email">
                                            <div class="sav-email-edit-pane">
                                                <div class="sav-card-heading sav-email-template-heading sav-email-clean-template-heading">
                                                    <div class="sav-email-template-title-row"><h2><?php esc_html_e( 'Test email', 'hmdia-login-registration' ); ?></h2></div>
                                                    <?php self::render_compact_preview_button(); ?>
                                                </div>
                                                <label class="sav-field sav-field-full">
                                                    <span><?php esc_html_e( 'To', 'hmdia-login-registration' ); ?></span>
                                                    <input type="email" name="sav_test_email_to" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" autocomplete="email" />
                                                </label>
                                                <label class="sav-field sav-field-full sav-template-subject sav-test-email-subject">
                                                    <span><?php esc_html_e( 'Subject', 'hmdia-login-registration' ); ?></span>
                                                    <input type="text" name="sav_test_email_subject" value="<?php esc_attr_e( 'Test email', 'hmdia-login-registration' ); ?>" />
                                                </label>
                                                <?php $this->test_email_editor(); ?>
                                                <?php $this->email_variable_chips( array( '{site_name}', '{site_url}', '{email}', '{year}' ) ); ?>
                                                <div class="sav-test-email-actions">
                                                    <button type="button" class="button button-primary sav-send-test-email" data-sav-send-test-email><?php esc_html_e( 'Send test email', 'hmdia-login-registration' ); ?></button>
                                                    <span class="sav-test-email-status" data-sav-test-email-status aria-live="polite"></span>
                                                </div>
                                            </div>
                                            <?php $this->email_live_preview( 'test', __( 'Test email', 'hmdia-login-registration' ) ); ?>
                                        </article>
                                    </section>

                                    <?php foreach ( $email_templates as $key => $label ) : ?>
                                        <?php
                                        $scoped_mail = null !== $mail_form && HMDIA_Registration_Form_Emails::supports( $key );
                                            $recipient_is_admin = in_array( $key, $email_admin_templates, true );
                                        $active_setting = isset( $email_active_settings[ $key ] ) ? $email_active_settings[ $key ] : '';
                                        $active_is_pro  = in_array( $key, $email_pro_active_templates, true );
                                        $template_pro_locked = in_array( $key, $email_visible_pro_templates, true ) && ! $is_pro;
                                        $verification_control = isset( $email_verification_controls[ $key ] ) ? $email_verification_controls[ $key ] : null;
                                        $verification_active = $verification_control ? (bool) self::get( $verification_control['setting'] ) : false;
                                        $approval_managed = in_array( $key, array( 'approval_pending_user', 'approval_user', 'approval_rejected_user', 'approval_admin' ), true );
                                        $approval_active = $approval_managed && HMDIA_Registration_Forms::uses_approval();
                                        $template_variables = isset( $email_template_variables[ $key ] ) ? $email_template_variables[ $key ] : $email_common_variables;
                                        $variable_labels = array();
                                        if ( $scoped_mail ) {
                                                $previous_form = HMDIA_Registration_Forms::activate( $mail_form );
                                            }
                                            $field_labels = HMDIA_Registration_Mailer::registration_field_labels( $key );
                                            if ( $scoped_mail ) {
                                                HMDIA_Registration_Forms::activate( $previous_form );
                                            }
                                            foreach ( $field_labels as $variable_key => $variable_label ) {
                                            $token = '{' . $variable_key . '}';
                                            $template_variables[] = $token;
                                            $variable_labels[ $token ] = $variable_label;
                                        }
                                        ?>
                                        <section class="sav-email-section sav-email-template-panel <?php echo 'reset' === $key && self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?><?php echo $template_pro_locked ? ' sav-email-template-pro-locked' : ''; ?>" data-email-section-panel="<?php echo esc_attr( $key ); ?>" data-email-source-panel="core" data-email-preview-type="<?php echo esc_attr( $key ); ?>" <?php echo 'reset' === $key ? 'data-sav-password-option' : ''; ?> hidden>
                                            <article class="sav-card sav-email-template sav-email-section-card sav-email-split-card" data-sav-preview-workspace data-email-type="<?php echo esc_attr( $key ); ?>" data-email-label="<?php echo esc_attr( $label . ' email' ); ?>">
                                                <div class="sav-email-edit-pane">
                                                    <div class="sav-card-heading sav-email-template-heading sav-email-clean-template-heading">
                                                        <div class="sav-email-template-title-row">
                                                            <h2><?php echo esc_html( $label ); ?><?php if ( in_array( $key, $email_visible_pro_templates, true ) && ! $is_pro ) : ?> <span class="sav-pro-badge sav-email-template-heading-pro" data-sav-pro-feature="<?php echo esc_attr( $label ); ?>">PRO</span><?php endif; ?></h2>
                                                            <span class="sav-email-recipient-chip <?php echo $recipient_is_admin ? 'admin' : 'user'; ?>"><?php echo $recipient_is_admin ? 'ADMIN' : 'USER'; ?></span>
                                                        </div>
                                                        <div class="sav-email-template-actions">
                                                            <?php if ( $approval_managed ) : ?>
                                                                <span class="sav-email-managed-status sav-email-nav-status <?php echo $approval_active ? 'is-active' : 'is-inactive'; ?>" data-email-managed-status-for="registration_access_mode"><?php echo $approval_active ? esc_html__( 'Active', 'hmdia-login-registration' ) : esc_html__( 'Inactive', 'hmdia-login-registration' ); ?></span>
                                                                <button type="button" class="sav-email-control-link" data-sav-email-control-link="authentication" data-sav-focus-setting="registration_access_mode"><?php esc_html_e( 'Controlled by New user approval', 'hmdia-login-registration' ); ?> <span aria-hidden="true">↗</span></button>
                                                            <?php elseif ( $verification_control ) : ?>
                                                                <span class="sav-email-managed-status sav-email-nav-status <?php echo $verification_active ? 'is-active' : 'is-inactive'; ?>" data-email-managed-status-for="<?php echo esc_attr( $verification_control['setting'] ); ?>"><?php echo $verification_active ? esc_html__( 'Active', 'hmdia-login-registration' ) : esc_html__( 'Inactive', 'hmdia-login-registration' ); ?></span>
                                                                <button type="button" class="sav-email-control-link" data-sav-email-control-link="authentication" data-sav-focus-setting="<?php echo esc_attr( $verification_control['setting'] ); ?>"><?php echo esc_html( 'Controlled by ' . $verification_control['label'] ); ?> <span aria-hidden="true">↗</span></button>
                                                            <?php elseif ( $template_pro_locked ) : ?>
                                                                <span class="sav-email-managed-status sav-email-nav-status is-inactive"><?php esc_html_e( 'Pro', 'hmdia-login-registration' ); ?></span>
                                                            <?php elseif ( in_array( $key, $email_always_active_templates, true ) ) : ?>
                                                                <span class="sav-email-managed-status sav-email-nav-status is-active"><?php esc_html_e( 'Always active', 'hmdia-login-registration' ); ?></span>
                                                            <?php elseif ( $active_setting ) : ?>
                                                                <?php if ( 'password_changed_admin' === $key ) : ?>
                                                                    <input type="hidden" name="sav[email_password_changed_admin_active_present]" value="1">
                                                                <?php endif; ?>
                                                                <?php if ( $scoped_mail ) : ?>
                                                                <input type="checkbox" hidden name="sav[<?php echo esc_attr( $active_setting ); ?>]" value="1" <?php checked( (bool) self::get( $active_setting ) ); ?>>
                                                            <?php else : ?>
                                                                <?php $this->checkbox( $active_setting, __( 'Active', 'hmdia-login-registration' ), '', 'sav-email-active-toggle', $active_is_pro ); ?>
                                                            <?php endif; ?>
                                                            <?php endif; ?>
                                                        </div>
                                                        <?php self::render_compact_preview_button(); ?>
                                                    </div>
                                                    <?php if ( $template_pro_locked ) : ?><div class="sav-inline-notice is-pro sav-email-template-pro-notice"><span class="dashicons dashicons-awards" aria-hidden="true"></span><span><?php esc_html_e( 'This email template is available with HMDIA Pro.', 'hmdia-login-registration' ); ?></span></div><?php endif; ?>
                                                    <?php if ( $scoped_mail ) :
                                                        $inherit = empty( $form_messages['custom'] );
                                                        $shared = array( 'subject' => self::get( $key . '_subject' ), 'body' => self::get( $key . '_body' ) );
                                                        $custom = array(
                                                            'subject' => $form_messages['templates'][ $key . '_subject' ] ?? $shared['subject'],
                                                            'body'    => $form_messages['templates'][ $key . '_body' ] ?? $shared['body'],
                                                        );
                                                        $current_mail = $inherit ? $shared : $custom;
                                                        $alternate = wp_json_encode( $inherit ? $custom : $shared, JSON_HEX_AMP | JSON_HEX_TAG );
                                                        ?>
                                                        <div data-hmdia-mail-editor="<?php echo esc_attr( $alternate ); ?>" data-inherited="<?php echo $inherit ? '1' : '0'; ?>">
                                                            <p data-hmdia-mail-shared class="sav-help" <?php echo $inherit ? '' : 'hidden'; ?>><span class="dashicons dashicons-lock" aria-hidden="true"></span> <?php esc_html_e( 'Turn off Use default emails to customize this form’s emails.', 'hmdia-login-registration' ); ?></p>
                                                            <div class="sav-template-subject">
                                                                <label class="sav-field"><span><?php esc_html_e( 'Subject', 'hmdia-login-registration' ); ?></span>
                                                                    <input type="text" name="sav[form_mail_<?php echo esc_attr( $key ); ?>_subject]" value="<?php echo esc_attr( $current_mail['subject'] ); ?>" <?php wp_readonly( $inherit ); ?>>
                                                                </label>
                                                            </div>
                                                            <?php $this->email_editor( 'form_mail_' . $key . '_body', __( 'Email body', 'hmdia-login-registration' ), '', 9, $current_mail['body'] ); ?>
                                                            <div data-hmdia-mail-variables><?php $this->email_variable_chips( $template_variables, $variable_labels ); ?></div>
                                                        </div>
                                                    <?php else : ?>
                                                    <div class="<?php echo $template_pro_locked ? 'sav-email-template-pro-controls' : ''; ?>" <?php echo $template_pro_locked ? 'aria-disabled="true"' : ''; ?>>
                                                        <div class="sav-template-subject"><?php $this->field( $key . '_subject', __( 'Subject', 'hmdia-login-registration' ) ); ?></div>
                                                        <?php $this->email_editor( $key . '_body', __( 'Email body', 'hmdia-login-registration' ), '' ); ?>
                                                        <?php $this->email_variable_chips( $template_variables, $variable_labels ); ?>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                                <?php $this->email_live_preview( $key, $label ); ?>
                                            </article>
                                        </section>
                                    <?php endforeach; ?>
                                    <?php $this->addon_email_panels( $addon_email_sources ); ?>
                                    <?php do_action( 'hmdia_email_template_panels' ); ?>
                                </div>
                            </div>
                        </section>

                        <section class="sav-tab" data-panel="users">
                            <?php $this->render_users_tab(); ?>
                        </section>

                        <section class="sav-tab" data-panel="tools">
                            <div class="sav-general-settings-workspace sav-tools-workspace" data-sav-tools-workspace>
                                <div class="sav-settings-sidebar sav-general-settings-sidebar sav-tools-settings-sidebar">
                                    <nav class="sav-general-settings-nav sav-tools-settings-nav" aria-label="<?php esc_attr_e( 'Tools sections', 'hmdia-login-registration' ); ?>">
                                        <button type="button" class="active" data-tools-settings-tab="shortcodes" aria-selected="true"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span><span><?php esc_html_e( 'Shortcodes', 'hmdia-login-registration' ); ?></span></button>
                                        <button type="button" data-tools-settings-tab="import-export" aria-selected="false"><span class="dashicons dashicons-migrate" aria-hidden="true"></span><span><?php esc_html_e( 'Import & Export', 'hmdia-login-registration' ); ?></span></button>
                                        <button type="button" data-tools-settings-tab="reset-cleanup" aria-selected="false"><span class="dashicons dashicons-update" aria-hidden="true"></span><span><?php esc_html_e( 'Reset & Cleanup', 'hmdia-login-registration' ); ?></span></button>
                                        <button type="button" data-tools-settings-tab="diagnostics" aria-selected="false"><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span><span><?php esc_html_e( 'Diagnostics & Recovery', 'hmdia-login-registration' ); ?></span></button>
                                        <?php do_action( 'hmdia_registration_tools_nav_items' ); ?>
                                    </nav>
                                </div>

                                <div class="sav-general-settings-content sav-tools-settings-content">
                                    <section class="sav-general-settings-panel sav-tools-settings-panel active" data-tools-settings-panel="shortcodes">
                                        <h2 class="sav-option-label-line"><span><?php esc_html_e( 'Shortcodes', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'shortcodes', __( 'Shortcodes', 'hmdia-login-registration' ), array( __( 'Copy a shortcode and place it in any page, post, or compatible builder.', 'hmdia-login-registration' ) ) ); ?></h2>
                                        
                                        <div class="sav-shortcode-grid">
                                <article class="sav-card sav-shortcode-card"><h2 class="sav-option-label-line"><span>Registration</span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_registration', __( 'Registration', 'hmdia-login-registration' ), array( __( 'Displays the custom registration form and verification step.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_register]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy registration shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card"><h2 class="sav-option-label-line"><span>Login</span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_login', __( 'Login', 'hmdia-login-registration' ), array( __( 'Displays login, verification, forgot password and new-password states.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_login]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy login shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card"><h2 class="sav-option-label-line"><span>Combined</span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_combined', __( 'Combined', 'hmdia-login-registration' ), array( __( 'Shows Login and Registration in tabs. Add layout="grid" for side-by-side forms.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_auth]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy combined shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card"><h2 class="sav-option-label-line"><span><?php esc_html_e( 'Contact form', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_contact_form', __( 'Contact form', 'hmdia-login-registration' ), array( __( 'Displays the active HMDIA Contact Form and its custom fields.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_contact_form]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy Contact Form shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card <?php echo self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" data-sav-password-option><h2 class="sav-option-label-line"><span>Password reset</span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_password_reset', __( 'Password reset', 'hmdia-login-registration' ), array( __( 'Standalone password reset request/new password form.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_reset_password]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy password reset shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card"><h2 class="sav-option-label-line"><span><?php esc_html_e( 'Account', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_account', __( 'Account', 'hmdia-login-registration' ), array( __( 'Displays the complete signed-in Account center.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_account]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy account shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card"><h2 class="sav-option-label-line"><span><?php esc_html_e( 'Account Profile', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_account_profile', __( 'Account Profile', 'hmdia-login-registration' ), array( __( 'Displays only the signed-in user’s Profile section.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_account_profile]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy Account Profile shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card <?php echo self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" data-sav-password-option><h2 class="sav-option-label-line"><span><?php esc_html_e( 'Account Password', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_account_password', __( 'Account Password', 'hmdia-login-registration' ), array( __( 'Displays only the Password section when password authentication is enabled.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_account_password]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy Account Password shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card"><h2 class="sav-option-label-line"><span><?php esc_html_e( 'Account Security', 'hmdia-login-registration' ); ?><?php if ( ! $is_pro ) : ?> <span class="sav-pro-badge" data-sav-pro-feature="<?php esc_attr_e( 'Account Security', 'hmdia-login-registration' ); ?>">PRO</span><?php endif; ?></span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_account_security', __( 'Account Security', 'hmdia-login-registration' ), array( __( 'Displays only 2FA, Passkeys and Recovery-code management.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_account_security]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy Account Security shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card"><h2 class="sav-option-label-line"><span><?php esc_html_e( 'Account Sessions', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_account_sessions', __( 'Account Sessions', 'hmdia-login-registration' ), array( __( 'Displays only the signed-in user’s active Sessions section.', 'hmdia-login-registration' ) ) ); ?></h2><div class="sav-shortcode"><code>[hmdia_account_sessions]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy Account Sessions shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div></article>
                                <article class="sav-card sav-shortcode-card sav-shortcode-card-logout">
                                    <h2 class="sav-option-label-line"><span>Logout</span><?php HMDIA_Registration_Settings::render_info_help( 'shortcode_logout', __( 'Logout', 'hmdia-login-registration' ), array( __( 'Secure logout link for signed-in users.', 'hmdia-login-registration' ), __( 'After logout in General → Setup → Redirects controls the destination.', 'hmdia-login-registration' ) ) ); ?></h2>
                                    <div class="sav-shortcode"><code>[hmdia_logout]</code><button type="button" class="sav-copy sav-icon-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy logout shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button></div>
                                    
                                    <details class="sav-logout-shortcode-details">
                                        <summary><?php esc_html_e( 'Usage & options', 'hmdia-login-registration' ); ?></summary>
                                        
                                        <p><strong><?php esc_html_e( 'Custom text:', 'hmdia-login-registration' ); ?></strong> <code>[hmdia_logout text=&quot;Sign out&quot;]</code></p>
                                    </details>
                                </article>
                                        </div>
                                    </section>

                                    <section class="sav-general-settings-panel sav-tools-settings-panel" data-tools-settings-panel="import-export" hidden>
                                        <h2 class="sav-option-heading-line"><span><?php esc_html_e( 'Import & Export', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'settings_transfer', __( 'Import & Export', 'hmdia-login-registration' ), array( __( 'Transfer supported plugin settings between websites. Credentials, user data and site-specific settings are excluded.', 'hmdia-login-registration' ) ) ); ?></h2>
                                        <div class="sav-tools-transfer-grid">
                                            <article class="sav-tools-action-card">
                                                <span class="dashicons dashicons-download" aria-hidden="true"></span>
                                                <div><h3 class="sav-option-label-line"><span><?php esc_html_e( 'Export settings', 'hmdia-login-registration' ); ?></span><?php
                                                    self::render_info_help(
                                                        'export_settings',
                                                        __( 'Export settings', 'hmdia-login-registration' ),
                                                        array( __( 'Download supported settings as a JSON file. This export does not include a complete plugin backup.', 'hmdia-login-registration' ) ),
                                                        true
                                                        ); ?></h3><details class="sav-export-details"><summary><?php esc_html_e( 'What does the export include?', 'hmdia-login-registration' ); ?></summary><?php
                                                            foreach ( array( __( 'Included', 'hmdia-login-registration' ) => array(
                                                                __( 'Login, registration, security and access settings.', 'hmdia-login-registration' ),
                                                                __( 'Registration fields, field order and required settings.', 'hmdia-login-registration' ),
                                                                __( 'Form appearance, account navigation and popup settings.', 'hmdia-login-registration' ),
                                                                __( 'Email templates and design settings.', 'hmdia-login-registration' ),
                                                                __( 'Multi-step settings and Pro conditional-field settings, when available.', 'hmdia-login-registration' ),
                                                                __( 'Default contact form fields when multi-step settings are enabled or Pro conditions are saved.', 'hmdia-login-registration' ),
                                                            ),
                                                            __( 'Not included', 'hmdia-login-registration' ) => array(
                                                                __( 'License activation, Twilio and CAPTCHA credentials.', 'hmdia-login-registration' ),
                                                                __( 'Assigned pages, page-based redirects and protected-page selections.', 'hmdia-login-registration' ),
                                                                __( 'Sender, administrator notification and security-alert email addresses.', 'hmdia-login-registration' ),
                                                                __( 'Users, passwords, sessions, passkeys, 2FA secrets and recovery codes.', 'hmdia-login-registration' ),
                                                                __( 'Other Contact form settings and additional forms.', 'hmdia-login-registration' ),
                                                                __( 'Saved submissions, uploaded files and media.', 'hmdia-login-registration' ),
                                                                __( 'Separately saved custom design templates and uninstall cleanup settings.', 'hmdia-login-registration' ),
                                                            ),
                                                        ) as $group => $items ) : ?>
                                                        <strong><?php echo esc_html( $group ); ?></strong><ul><?php foreach ( $items as $item ) : ?><li><?php echo esc_html( $item ); ?></li><?php endforeach; ?></ul>
                                                    <?php endforeach; ?>
                                                </details></div>
                                                <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sav_export_settings' ), 'sav_export_settings' ) ); ?>"><?php esc_html_e( 'Export settings', 'hmdia-login-registration' ); ?></a>
                                            </article>
                                            <article class="sav-tools-action-card">
                                                <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                                                <div><h3 class="sav-option-label-line"><span><?php esc_html_e( 'Import settings', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'import_settings', __( 'Import settings', 'hmdia-login-registration' ), array( __( 'Choose a JSON file previously exported by this plugin.', 'hmdia-login-registration' ) ) ); ?></h3></div>
                                                <div class="sav-tools-file-field">
                                                    <span class="sav-option-label-line"><span><?php esc_html_e( 'Settings file', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'settings_file', __( 'Settings file', 'hmdia-login-registration' ), array( __( 'JSON format · Maximum file size 2 MB', 'hmdia-login-registration' ) ) ); ?></span>
                                                    <label class="sav-tools-file-picker" for="sav-settings-import-file">
                                                        <input id="sav-settings-import-file" type="file" name="sav_settings_file" accept=".json,application/json" required form="sav-import-settings-form" data-sav-settings-import-file>
                                                        <span class="sav-tools-file-icon dashicons dashicons-media-code" aria-hidden="true"></span>
                                                        <span class="sav-tools-file-copy"><strong><?php esc_html_e( 'Choose a JSON file', 'hmdia-login-registration' ); ?></strong><small data-sav-settings-file-name><?php esc_html_e( 'No file selected', 'hmdia-login-registration' ); ?></small></span>
                                                        <span class="sav-tools-file-browse"><?php esc_html_e( 'Browse', 'hmdia-login-registration' ); ?></span>
                                                    </label>
                                                    
                                                </div>
                                                <button type="submit" class="button button-primary" form="sav-import-settings-form" data-sav-import-settings><?php esc_html_e( 'Import settings', 'hmdia-login-registration' ); ?></button>
                                            </article>
                                        </div>
                                        
                                    </section>

                                    <section class="sav-general-settings-panel sav-tools-settings-panel" data-tools-settings-panel="reset-cleanup" hidden>
                                        <h2><?php esc_html_e( 'Reset & Cleanup', 'hmdia-login-registration' ); ?></h2>
                                        <div class="sav-tools-danger-stack">
                                            <article class="sav-tools-danger-card">
                                                <div><h3 class="sav-option-label-line"><span><?php esc_html_e( 'Reset all settings', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'reset_all_settings', __( 'Reset all settings', 'hmdia-login-registration' ), array( __( 'Restore plugin configuration and connection settings to their defaults. Your Trusted Proxies settings, license activation, WordPress users and pages, and user security enrollments are preserved.', 'hmdia-login-registration' ) ) ); ?></h3></div>
                                                <?php $this->tab_reset_footer( 'all', true ); ?>
                                            </article>
                                            <article class="sav-tools-danger-card sav-uninstall-cleanup-card">
                                                <div><h3 class="sav-option-label-line"><span><?php esc_html_e( 'Uninstall cleanup', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'uninstall_cleanup', __( 'Uninstall cleanup', 'hmdia-login-registration' ), array( __( 'Choose what happens later if the plugin is deleted from WordPress.', 'hmdia-login-registration' ) ) ); ?></h3></div>
                                                <?php $this->checkbox( 'uninstall_cleanup', __( 'Delete HMDIA plugin data when the plugin is uninstalled', 'hmdia-login-registration' ), __( 'Deletes settings, license state, temporary authentication data, and HMDIA user metadata. Regular WordPress users are preserved. Pages are kept unless you enable the separate page-cleanup option.', 'hmdia-login-registration' ), 'sav-toggle-half-width' ); ?>
                                                <div class="sav-uninstall-pages-option" data-sav-uninstall-pages <?php if ( ! self::get( 'uninstall_cleanup' ) ) { echo 'hidden'; } ?>>
                                                    <?php $this->checkbox( 'uninstall_pages', __( 'Also move pages created by HMDIA to Trash', 'hmdia-login-registration' ) ); ?>
                                                    <p class="sav-help"><?php esc_html_e( 'Restore pages before WordPress empties Trash. Turning off data cleanup also turns off page cleanup.', 'hmdia-login-registration' ); ?></p>
                                                    <details><summary><?php esc_html_e( 'Which pages are kept?', 'hmdia-login-registration' ); ?></summary><p><?php esc_html_e( 'HMDIA keeps manually selected or repurposed pages, Home, Posts and Privacy Policy pages, and pages without an HMDIA creation record. Tracking began in version 2.0.46. If Trash is disabled, all pages are kept.', 'hmdia-login-registration' ); ?></p></details>
                                                    
                                                </div>
                                                <p class="sav-login-url-warning"><?php esc_html_e( 'Plugin-data deletion is permanent. Cleanup runs only when the plugin is deleted, not when it is deactivated.', 'hmdia-login-registration' ); ?></p>
                                            </article>
                                        </div>
                                    </section>

                                    <section class="sav-general-settings-panel sav-tools-settings-panel" data-tools-settings-panel="diagnostics" hidden>
                                        <div class="sav-diagnostics-heading">
                                            <div><h2 class="sav-option-label-line"><span><?php esc_html_e( 'Diagnostics', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'diagnostics', __( 'Diagnostics', 'hmdia-login-registration' ), array( __( 'Check the authentication environment and download a redacted support report.', 'hmdia-login-registration' ) ) ); ?></h2></div>
                                            <div class="sav-diagnostics-heading-actions">
                                                <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=hmdia_registration_export_diagnostics' ), 'hmdia_registration_export_diagnostics' ) ); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span><span><?php esc_html_e( 'Download report', 'hmdia-login-registration' ); ?></span></a>
                                                <?php $this->info_help( 'diagnostics_download_report', __( 'Download report', 'hmdia-login-registration' ), array( __( 'Downloads a JSON support report containing plugin versions, connection readiness, and enabled policy states. License keys, passwords, secret keys, OTPs, tokens, and personal authentication data are excluded.', 'hmdia-login-registration' ) ) ); ?>
                                            </div>
                                        </div>
                                        <div data-hmdia-private-document-tools data-nonce="<?php echo esc_attr( wp_create_nonce( 'hmdia_registration_private_document_tools' ) ); ?>">
                                            <p class="sav-section-help" role="status" data-loading="<?php esc_attr_e( 'Checking private registration documents…', 'hmdia-login-registration' ); ?>" data-error="<?php esc_attr_e( 'Could not load private document checks. Select Diagnostics & Recovery to try again.', 'hmdia-login-registration' ); ?>"></p>
                                        </div>
                                        <div class="sav-general-block sav-diagnostics-section sav-diagnostics-checks">
                                            <h3><?php esc_html_e( 'Environment checks', 'hmdia-login-registration' ); ?></h3>
                                        <div class="sav-diagnostics-grid">
                                            <?php foreach ( class_exists( 'HMDIA_Registration_Diagnostics' ) ? HMDIA_Registration_Diagnostics::checks() : array() as $diagnostic ) : ?>
                                                <?php if ( in_array( $diagnostic['key'], array( 'recovery_mode', 'activity' ), true ) ) { continue; } ?>
                                                <article class="sav-diagnostic-card is-<?php echo esc_attr( $diagnostic['status'] ); ?>" data-hmdia-check="<?php echo esc_attr( $diagnostic['key'] ); ?>">
                                                    <span class="dashicons <?php echo 'good' === $diagnostic['status'] ? 'dashicons-yes-alt' : ( 'bad' === $diagnostic['status'] ? 'dashicons-dismiss' : ( 'neutral' === $diagnostic['status'] ? 'dashicons-minus' : 'dashicons-warning' ) ); ?>" aria-hidden="true"></span>
                                                    <div><h3 class="sav-option-heading-line"><span><?php echo esc_html( $diagnostic['label'] ); ?></span><?php $this->info_help( 'diagnostic_' . $diagnostic['key'], $diagnostic['label'], array( isset( $diagnostic['help'] ) ? $diagnostic['help'] : $diagnostic['message'] ) ); ?></h3><p><?php echo esc_html( $diagnostic['message'] ); ?></p></div>
                                                </article>
                                            <?php endforeach; ?>
                                        </div>
                                        </div>
                                        <?php HMDIA_Registration_Diagnostics::render_cache_probe(); ?>
                                        <?php HMDIA_Registration_Security::render_proxy_settings(); ?>
                                    </section>

                                    <?php do_action( 'hmdia_registration_tools_panels' ); ?>
                                </div>
                            </div>
                        </section>

                        <section class="sav-tab sav-addons-tab" data-panel="addons">
                            <section class="sav-license-addons-panel" aria-labelledby="sav-license-addons-heading">
                                <h2 class="sav-option-label-line" aria-labelledby="sav-license-addons-heading"><span id="sav-license-addons-heading"><?php esc_html_e( 'License & Add-ons', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'license_overview', __( 'License & Add-ons', 'hmdia-login-registration' ), array( __( 'Manage the HMDIA Pro license used by Login & Registration and its optional add-ons.', 'hmdia-login-registration' ) ) ); ?></h2>
                                <div class="sav-license-addons-workspace">
                                    <?php $this->render_license_addons_section( $license_snapshot, $pro_installed ); ?>
                                    <?php HMDIA_Registration_Addons_Admin::render(); ?>
                                </div>
                            </section>
                        </section>

                        <input type="hidden" name="hmdia_settings_end" value="1">
                    </form>
                    <?php HMDIA_Registration_General_Feedback::render(); ?>
                </main>
            </div>
        </div>
        <?php
