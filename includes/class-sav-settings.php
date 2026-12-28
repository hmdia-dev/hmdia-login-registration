<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! trait_exists( 'HMDIA_Registration_Settings_Wizard' ) ) {
    require_once __DIR__ . '/trait-sav-settings-wizard.php';
}

class HMDIA_Registration_Settings {
    const SCHEMA_VERSION = 20041;
    // A settings value outside the permitted role slug alphabet.
    const WORDPRESS_DEFAULT_ROLE = 'wp:default';
    const LOGIN_LINK_BODY = '<h2>Your Magic Link</h2><p>Hello {user_name},</p><p>Click the secure Magic Link button below to finish signing in.</p><p><a class="sav-button" href="{verification_link}">Sign in with Magic Link</a></p><p>If the button does not work, copy and paste this Magic Link into your browser:</p><p><a href="{verification_link}">{verification_link}</a></p><p>This Magic Link expires in {expires_minutes} minutes and can only be used once.</p>';
    const LOGIN_LINK_BROWSER_HINT = 'For one-click sign-in, open this link in the same browser you used to request it.';
    /** Data-only General settings contributions, including their own save namespace. */
    const GENERAL_SETTINGS_API_VERSION = 1;
    /** Shared save lock, policy validation, and validated final-candidate staging. */
    const GENERAL_SETTINGS_POLICY_API_VERSION = 1;
    /** Display-only placement inside Authentication → Sign-in Methods. */
    const GENERAL_SETTINGS_SIGNIN_SLOT_VERSION = 1;
    /** Shared registry fields participate in Core's own settings dirty tracker. */
    const SETTINGS_DIRTY_SOURCE_API_VERSION = 1;
    /** Display-only webhook panels in the Registration and Contact form designers. */
    const FORM_WEBHOOKS_API_VERSION = 1;
    const BUILDER_STEP_INSERT_API_VERSION = 1;
    private const ACCOUNT_NAVIGATION_SEPARATOR_LIMIT = 12;
    private const TWO_FACTOR_GRACE_OPTIONS = array( 1, 3, 7, 14, 30 );
    const CACHE_NOTICE_DISMISSED_META = 'hmdia_registration_cache_notice_dismissed';
    private const FORM_DESTINATION_FIELDS = array( 'reg_login_url', 'reg_terms_url', 'login_register_url', 'login_lost_password_url' );
    private const REGISTRATION_DESCRIPTION_FIELDS = array( 'reg_description_username', 'reg_description_first_name', 'reg_description_last_name', 'reg_description_phone', 'reg_description_email', 'reg_description_password', 'reg_description_password_confirm' );
    use HMDIA_Registration_Settings_Migrations;
    use HMDIA_Registration_Settings_Pages;
    use HMDIA_Registration_Settings_Wizard;
    private $info_help_index = 0;
    private static $preview_overrides = array();
    private static $preview_passkey_enabled = array();
    private static $admin_page_suggestions = array();
    private static $defaults_cache = null;
    private static $value_cache = array();
    private static $saved_cache = null;
    private $general_addon_sections = null;
    private $two_factor_save_under_lock = false;

    public static function render_form_webhooks( $surface, $form_id = 0 ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( has_action( 'hmdia_registration_form_webhooks_panel' ) ) {
            do_action( 'hmdia_registration_form_webhooks_panel', $surface, $form_id );
            return;
        }
        if ( class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled() ) {
            echo '<p>' . esc_html__( 'Update HMDIA Login & Registration Pro to manage webhooks in this form.', 'hmdia-login-registration' ) . '</p>';
            return;
        }
        ?>
        <div class="sav-webhooks-preview" data-hmdia-independent-settings>
            <p class="sav-option-label-line">
                <span><?php esc_html_e( 'Send selected form data to a public HTTPS receiver.', 'hmdia-login-registration' ); ?></span>
                <span class="sav-pro-badge" role="button" tabindex="0" data-sav-pro-feature="<?php esc_attr_e( 'Webhooks', 'hmdia-login-registration' ); ?>">PRO</span>
            </p>
            <button type="button" class="button" disabled><?php esc_html_e( 'Add webhook', 'hmdia-login-registration' ); ?></button>
        </div>
        <?php
    }

    /**
     * Public integration contract: Core owns navigation, controls, help and saving.
     * Each trusted provider supplies fields and validate/save callbacks; values stay
     * in its own option, never in the Core authentication settings array.
     */
    private function general_addon_sections() {
        if ( null !== $this->general_addon_sections ) {
            return $this->general_addon_sections;
        }
        $this->general_addon_sections = array();
        $sections = apply_filters( 'hmdia_registration_general_settings_sections', array() );
        if ( ! is_array( $sections ) ) {
            return $this->general_addon_sections;
        }
        $native = array( 'setup', 'authentication', 'security', 'access', 'spam', 'sms' );
        foreach ( array_slice( $sections, 0, 16, true ) as $id => $section ) {
            if ( ! is_string( $id ) || ! preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/D', $id ) || in_array( $id, $native, true ) || ! is_array( $section ) || empty( $section['title'] ) || ! is_string( $section['title'] ) || empty( $section['fields'] ) || ! is_array( $section['fields'] ) || count( $section['fields'] ) > 16 || ! isset( $section['validate_callback'], $section['save_callback'] ) || ! is_callable( $section['validate_callback'] ) || ! is_callable( $section['save_callback'] ) ) {
                continue;
            }
            $valid = true;
            foreach ( $section['fields'] as $name => $field ) {
                if ( ! is_string( $name ) || ! preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/D', $name ) || 'settings_present' === $name || ! is_array( $field ) || empty( $field['label'] ) || ! is_string( $field['label'] ) || ! isset( $field['type'], $field['value'] ) || ! in_array( $field['type'], array( 'toggle', 'text' ), true ) || ! is_scalar( $field['value'] ) ) {
                    $valid = false;
                    break;
                }
            }
            if ( ! $valid ) {
                continue;
            }
            $section['after'] = isset( $section['after'] ) && in_array( $section['after'], $native, true ) ? $section['after'] : 'authentication';
            $section['placement'] = isset( $section['placement'] ) && in_array( $section['placement'], array( 'signin_methods', 'account' ), true ) ? $section['placement'] : 'panel';
            $section['icon'] = isset( $section['icon'] ) && is_string( $section['icon'] ) && preg_match( '/\Adashicons-[a-z0-9-]+\z/D', $section['icon'] ) ? $section['icon'] : 'dashicons-admin-generic';
            $this->general_addon_sections[ $id ] = $section;
        }
        return $this->general_addon_sections;
    }

    /** Missing Pro controls are display-only; they never join the save registry. */
    private function general_addon_display_sections() {
        $sections = $this->general_addon_sections();
        if ( ! isset( $sections['google'] ) ) {
            $sections['google'] = array(
                'title' => __( 'Google Sign-In', 'hmdia-login-registration' ),
                'icon' => 'dashicons-google',
                'placement' => 'panel',
                'pro_badge' => true,
                'fields' => array(
                    'enabled' => array(
                        'label' => __( 'Enable Google Sign-In', 'hmdia-login-registration' ),
                        'type' => 'toggle',
                        'value' => false,
                        'help' => array(
                            __( 'Allow users to register or sign in with Google. Requires a Google Web Client ID.', 'hmdia-login-registration' ),
                        ),
                    ),
                    'client_id' => array(
                        'label' => __( 'Google Web client ID', 'hmdia-login-registration' ),
                        'type' => 'text',
                        'value' => '',
                        'maxlength' => 255,
                        'pattern' => '[0-9]+-[A-Za-z0-9_\-]+\.apps\.googleusercontent\.com',
                        // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- This field displays an example client identifier. No asset is loaded.
                        'placeholder' => '123456789-example.apps.googleusercontent.com',
                        'help' => array(
                            __( 'Paste the Client ID from a Google Auth Platform Web application. Add this site’s HTTPS origin to Authorized JavaScript origins. No client secret or redirect URI is needed.', 'hmdia-login-registration' ),
                        ),
                    ),
                ),
            );
        }
        // Keep the Google panel after Captcha whether Core or Pro supplies it.
        $sections['google']['after'] = 'spam';
        if ( ! isset( $sections['passkey_login'] ) ) {
            $sections['passkey_login'] = array(
                'title' => __( 'Passkey', 'hmdia-login-registration' ),
                'icon' => 'dashicons-admin-network',
                'after' => 'authentication',
                'placement' => 'signin_methods',
                'fields' => array(
                    'enabled' => array(
                        'label' => __( 'Passkey', 'hmdia-login-registration' ),
                        'pro_badge' => true,
                        'type' => 'toggle',
                        'value' => false,
                        'help' => array(
                            __( 'Existing users can sign in with a passkey configured in Account → Security.', 'hmdia-login-registration' ),
                        ),
                    ),
                ),
            );
        }
        return $sections;
    }

    private function general_addon_nav( $after ) {
        foreach ( $this->general_addon_display_sections() as $id => $section ) {
            if ( 'panel' !== $section['placement'] || $after !== $section['after'] ) {
                continue;
            }
            ?>
            <button type="button" class="<?php echo $this->requested_general_addon() === $id ? 'active' : ''; ?>" data-general-settings-tab="<?php echo esc_attr( $id ); ?>" aria-selected="<?php echo $this->requested_general_addon() === $id ? 'true' : 'false'; ?>"><span class="dashicons <?php echo esc_attr( $section['icon'] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $section['title'] ); ?></span></button>
            <?php
        }
    }

    private function requested_general_addon() {
        $id = HMDIA_Registration_Security::get_scalar( 'general_section', 64 );
        $sections = $this->general_addon_display_sections();
        return is_string( $id ) && isset( $sections[ $id ] ) && 'panel' === $sections[ $id ]['placement'] ? $id : '';
    }

    private function general_addon_panels() {
        $providers = $this->general_addon_sections();
        foreach ( $this->general_addon_display_sections() as $id => $section ) {
            if ( 'panel' !== $section['placement'] ) { continue; }
            ?>
            <section class="sav-general-settings-panel sav-general-addon-panel<?php echo $this->requested_general_addon() === $id ? ' active' : ''; ?>" data-general-settings-panel="<?php echo esc_attr( $id ); ?>" <?php echo $this->requested_general_addon() === $id ? '' : 'hidden'; ?>>
                <h2 class="sav-option-heading-line"><span><?php echo esc_html( $section['title'] ); ?></span><?php if ( isset( $section['pro_badge'] ) && true === $section['pro_badge'] ) : ?> <span class="sav-pro-badge" data-sav-pro-feature="<?php echo esc_attr( $section['title'] ); ?>">PRO</span><?php endif; ?></h2>
                <div class="sav-general-block">
                    <?php $this->general_addon_fields( $id, $section, false, ! isset( $providers[ $id ] ) ); ?>
                </div>
            </section>
            <?php
        }
    }

    /** Render Account settings contributions through the existing settings registry. */
    private function account_addon_sections() {
        return array_filter(
            $this->general_addon_sections(),
            static function ( $section, $id ) {
                return 'account' === $section['placement'] && ! in_array( $id, array( 'general', 'navigation' ), true );
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function requested_account_addon() {
        $id = HMDIA_Registration_Security::get_scalar( 'account_section', 64 );
        return is_string( $id ) && isset( $this->account_addon_sections()[ $id ] ) ? $id : '';
    }

    private function account_addon_nav() {
        foreach ( $this->account_addon_sections() as $id => $section ) {
            ?>
            <button type="button" data-account-settings-tab="<?php echo esc_attr( $id ); ?>" aria-selected="false"><span class="dashicons <?php echo esc_attr( $section['icon'] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $section['title'] ); ?></span></button>
            <?php
        }
    }

    private function account_addon_panels() {
        foreach ( $this->account_addon_sections() as $id => $section ) {
            ?>
            <section class="sav-account-settings-panel sav-account-addon-panel" data-account-settings-panel="<?php echo esc_attr( $id ); ?>" hidden>
                <h2 aria-labelledby="sav-account-section-<?php echo esc_attr( $id ); ?>"><span id="sav-account-section-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $section['title'] ); ?></span><?php self::render_compact_preview_button(); ?></h2>
                <?php $this->general_addon_fields( $id, $section ); ?>
            </section>
            <?php
        }
    }

    /** Missing-provider previews have disabled controls without a save namespace. */
    private function general_addon_fields( $id, $section, $signin_slot = false, $preview_only = false ) {
        $is_disabled = $preview_only || ( isset( $section['disabled'] ) && true === $section['disabled'] );
        ?>
        <?php if ( ! $preview_only ) : ?><input type="hidden" name="hmdia_general_addons[<?php echo esc_attr( $id ); ?>][settings_present]" value="1" <?php disabled( $is_disabled ); ?>><?php endif; ?>
        <?php foreach ( $section['fields'] as $name => $field ) :
            $input_name = 'hmdia_general_addons[' . $id . '][' . $name . ']';
            $input_id = 'hmdia-general-addon-' . $id . '-' . $name;
            $help = isset( $field['help'] ) && is_array( $field['help'] ) ? array_filter( $field['help'], 'is_string' ) : array();
            ?>
            <?php if ( 'toggle' === $field['type'] ) : ?>
                <div class="sav-toggle-row<?php echo $signin_slot ? ' sav-signin-method-toggle' : ''; ?><?php echo 'google' === $id && 'enabled' === $name ? ' sav-toggle-half-width' : ''; ?>">
                    <?php if ( $signin_slot ) : ?><span><?php endif; ?>
                    <span class="sav-option-label-line"><label for="<?php echo esc_attr( $input_id ); ?>"><strong><?php echo esc_html( $field['label'] ); ?><?php if ( $signin_slot && isset( $field['pro_badge'] ) && true === $field['pro_badge'] ) : ?> <span class="sav-pro-badge sav-pro-inline-badge" data-sav-pro-feature="<?php echo esc_attr( $field['label'] ); ?>">PRO</span><?php endif; ?></strong></label><?php self::render_info_help( $input_id, $field['label'], $help, true ); ?></span>
                    <?php if ( $signin_slot ) : ?></span><?php endif; ?>
                    <span class="sav-switch"><input id="<?php echo esc_attr( $input_id ); ?>" type="checkbox" <?php if ( ! $preview_only ) : ?>name="<?php echo esc_attr( $input_name ); ?>"<?php endif; ?> value="1" <?php checked( ! $preview_only && ! empty( $field['value'] ) ); ?> <?php disabled( $is_disabled ); ?>><i aria-hidden="true"></i></span>
                </div>
            <?php else : ?>
                <div class="sav-field">
                    <span class="sav-option-label-line"><label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $field['label'] ); ?></label><?php self::render_info_help( $input_id, $field['label'], $help, true ); ?></span>
                    <input id="<?php echo esc_attr( $input_id ); ?>" <?php if ( ! $preview_only ) : ?>name="<?php echo esc_attr( $input_name ); ?>"<?php endif; ?> type="text" value="<?php echo esc_attr( $preview_only ? '' : (string) $field['value'] ); ?>" autocomplete="off" spellcheck="false" <?php disabled( $is_disabled ); ?> <?php foreach ( array( 'maxlength', 'pattern', 'placeholder' ) as $attribute ) : if ( isset( $field[ $attribute ] ) && is_scalar( $field[ $attribute ] ) ) : ?><?php echo esc_attr( $attribute ); ?>="<?php echo esc_attr( $field[ $attribute ] ); ?>" <?php endif; endforeach; ?>>
                    <?php if ( isset( $field['guidance'] ) && is_string( $field['guidance'] ) ) : ?><small><?php echo esc_html( $field['guidance'] ); ?></small><?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php foreach ( isset( $section['notices'] ) && is_array( $section['notices'] ) ? $section['notices'] : array() as $notice ) :
            if ( ! is_array( $notice ) || empty( $notice['text'] ) || ! is_string( $notice['text'] ) ) { continue; }
            $state = isset( $notice['state'] ) && in_array( $notice['state'], array( 'success', 'warning', 'error', 'info' ), true ) ? $notice['state'] : 'info';
            ?>
            <p class="sav-inline-notice is-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $notice['text'] ); ?></p>
        <?php endforeach; ?>
        <?php foreach ( isset( $section['guidance'] ) && is_array( $section['guidance'] ) ? $section['guidance'] : array() as $guidance ) : if ( is_string( $guidance ) ) : ?>
            <p class="description"><?php echo esc_html( $guidance ); ?></p>
        <?php endif; endforeach; ?>
        <?php foreach ( isset( $section['links'] ) && is_array( $section['links'] ) ? $section['links'] : array() as $link ) : if ( is_array( $link ) && isset( $link['label'], $link['url'] ) && is_string( $link['label'] ) && is_string( $link['url'] ) && esc_url( $link['url'] ) ) : ?>
            <p><a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $link['label'] ); ?></a></p>
        <?php endif; endforeach; ?>
        <?php
    }

    /** Display only: native sign-in defaults and saving remain independent. */
    private function general_addon_signin_fields() {
        $providers = $this->general_addon_sections();
        foreach ( $this->general_addon_display_sections() as $id => $section ) {
            if ( 'signin_methods' === $section['placement'] ) {
                $this->general_addon_fields( $id, $section, true, ! isset( $providers[ $id ] ) );
            }
        }
    }

    /** Validate every submitted contribution before the Core saver writes anything. */
    private function validate_general_addons() {
        $posted = HMDIA_Registration_Security::post_array( 'hmdia_general_addons' );
        if ( null === $posted ) {
            return array(); // An unrendered/deactivated provider never resets stored data.
        }
        $sections = $this->general_addon_sections();
        if ( ! HMDIA_Registration_Security::validate_data_tree( $posted ) || count( $posted ) > 16 || array_diff( array_keys( $posted ), array_keys( $sections ) ) ) {
            return new WP_Error( 'general_addon_shape', __( 'The add-on settings request is invalid. No settings were changed.', 'hmdia-login-registration' ) );
        }
        $clean = array();
        foreach ( $posted as $id => $input ) {
            if ( ! is_array( $input ) || array_diff( array_keys( $input ), array_merge( array( 'settings_present' ), array_keys( $sections[ $id ]['fields'] ) ) ) ) {
                return new WP_Error( 'general_addon_shape', __( 'The add-on settings request is invalid. No settings were changed.', 'hmdia-login-registration' ) );
            }
            $value = call_user_func( $sections[ $id ]['validate_callback'], $input );
            if ( is_wp_error( $value ) ) { return $value; }
            if ( ! is_array( $value ) || ! HMDIA_Registration_Security::validate_data_tree( $value ) ) {
                return new WP_Error( 'general_addon_shape', __( 'The add-on settings could not be validated. No settings were changed.', 'hmdia-login-registration' ) );
            }
            $clean[ $id ] = $value;
        }
        return $clean;
    }

    private function general_addon_save_error( WP_Error $error ) {
        if ( wp_doing_ajax() ) {
            wp_send_json_error( array( 'message' => $error->get_error_message(), 'code' => $error->get_error_code() ), 400 );
        }
        wp_die( esc_html( $error->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
    }

    private function form_design_save_error( WP_Error $error ) {
        $data = $error->get_error_data();
        $status = is_array( $data ) && isset( $data['status'] ) ? absint( $data['status'] ) : 400;
        $status = in_array( $status, array( 400, 403, 409, 500 ), true ) ? $status : 400;
        if ( wp_doing_ajax() ) {
            wp_send_json_error( array( 'message' => $error->get_error_message(), 'code' => $error->get_error_code() ), $status );
        }
        wp_die( esc_html( $error->get_error_message() ), '', array( 'response' => absint( $status ), 'back_link' => true ) );
    }

    public static function clear_cache() {
        self::$value_cache = array();
        self::$saved_cache = null;
    }

    /** WordPress has already switched its database and option cache at this point. */
    public static function clear_switched_site_cache( $site_id, $previous_site_id ) {
        if ( (int) $site_id !== (int) $previous_site_id ) {
            self::$defaults_cache = null;
            self::clear_cache();
        }
    }

    /** Validate known setting shapes; the existing save/preview sanitizers own values. */
    private static function require_settings_shape( $input ) {
        if ( ! is_array( $input ) || ! HMDIA_Registration_Security::validate_data_tree( $input ) ) {
            HMDIA_Registration_Security::reject_input();
        }
        $scalar_keys = array( 'signin_email_code_enabled_present', 'redirect_wordpress_auth_to_hmdia_present', 'email_password_changed_admin_active_present', 'reg_show_password_strength_present', 'account_allow_email_change_present', 'account_require_current_password_present', 'two_factor_policy', 'two_factor_enrollment_period' );
        $scalar_keys = array_merge( $scalar_keys, HMDIA_Registration_Form_Emails::input_keys() );
        $array_keys = array( 'registration_editor' );
        foreach ( self::defaults() as $key => $default ) {
            if ( is_array( $default ) ) { $array_keys[] = $key; }
            else { $scalar_keys[] = $key; }
        }
        HMDIA_Registration_Security::require_input_shape( $input, $scalar_keys, $array_keys );
    }

    /** Read and clean settings before any preview, storage or extension hook. */
    private static function posted_settings() {
        $posted = HMDIA_Registration_Security::post_array( 'sav' );
        return null === $posted ? array() : self::sanitize_settings_input( $posted );
    }

    /**
     * Clean leaves according to their data type, preserving HTML emails, encoded
     * URLs, multiline lists and credential bytes. Save/preview then apply their
     * specific ranges and allowlists. This is not a substitute for authorization.
     */
    public static function sanitize_settings_input( $input ) {
        self::require_settings_shape( $input );
        $clean = array();
        foreach ( $input as $key => $value ) {
            if ( ! is_string( $key ) || ! preg_match( '/\A[a-zA-Z0-9_-]+\z/D', $key ) ) {
                HMDIA_Registration_Security::reject_input();
            }
            if ( in_array( $key, array( 'custom_css', 'account_custom_css' ), true ) ) {
                continue;
            }
            $clean[ $key ] = self::sanitize_settings_leaf( $value, $key, $key );
        }
        return $clean;
    }

    private static function sanitize_settings_leaf( $value, $key, $root ) {
        if ( is_array( $value ) ) {
            $clean = array();
            foreach ( $value as $child_key => $child ) {
                if ( ! is_int( $child_key ) && ! preg_match( '/\A[a-zA-Z0-9_:-]+\z/D', (string) $child_key ) ) {
                    HMDIA_Registration_Security::reject_input();
                }
                $clean[ $child_key ] = self::sanitize_settings_leaf( $child, (string) $child_key, $root );
            }
            return $clean;
        }
        if ( ! is_scalar( $value ) ) {
            HMDIA_Registration_Security::reject_input();
        }
        if ( 'reg_custom_fields' === $root && 'public_key' === $key ) {
            // The field-key validator checks the exact text entered by the administrator.
            return $value;
        }
        if ( in_array( $root, self::REGISTRATION_DESCRIPTION_FIELDS, true ) || ( 'reg_custom_fields' === $root && 'description' === $key ) ) {
            return self::sanitize_field_description( $value );
        }
        if ( 'login_alternate_methods_display' === $root ) {
            return self::sanitize_alternate_methods_display( $value );
        }
        if ( 'login_alternate_methods_per_row' === $root ) {
            return self::sanitize_alternate_methods_per_row( $value );
        }
        if ( 'login_alternate_methods_label' === $root ) {
            return self::sanitize_alternate_methods_label( $value );
        }
        if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
            return $value;
        }
        if ( in_array( $root, array( 'license_key', 'twilio_account_sid', 'twilio_auth_token', 'twilio_from_number', 'recaptcha_site_key', 'recaptcha_secret_key', 'turnstile_site_key', 'turnstile_secret_key' ), true ) ) {
            if ( strlen( $value ) > 4096 || preg_match( '/[\x00-\x1f\x7f]/', $value ) || wp_check_invalid_utf8( $value ) !== $value ) {
                HMDIA_Registration_Security::reject_input();
            }
            // Secrets are validated opaque strings; text normalization would change them.
            return $value;
        }
        if ( 'email_footer' === $root || preg_match( '/_body$/', $root ) ) {
            return wp_kses_post( $value );
        }
        if ( 'shortcode' === $key ) {
            return wp_strip_all_tags( $value );
        }
        if ( ( 'registration_editor' === $root && 'redirect' === $key ) || 'url' === $key || preg_match( '/_url$/', $key ) || in_array( $root, array( 'email_logo', 'redirect_after_registration', 'redirect_after_login', 'redirect_after_logout', 'login_role_redirects', 'registration_role_redirects' ), true ) ) {
            return esc_url_raw( $value );
        }
        return sanitize_textarea_field( $value );
    }

    private static function sanitize_alternate_methods_display( $value ) {
        if ( 'always' === $value ) {
            return 'open';
        }
        return in_array( $value, array( 'open', 'closed' ), true ) ? $value : 'closed';
    }

    private static function sanitize_alternate_methods_per_row( $value ) {
        return in_array( $value, array( 1, 2, 3, '1', '2', '3' ), true ) ? (int) $value : 1;
    }

    private static function default_alternate_methods_label() {
        // Pro's license lookup reads shared settings before init.
        return did_action( 'init' ) ? __( 'or continue with', 'hmdia-login-registration' ) : 'or continue with';
    }

    private static function sanitize_alternate_methods_label( $value ) {
        $label = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
        $legacy_labels = array( 'Use another sign-in method', 'Or use another sign-in method' );
        if ( did_action( 'init' ) ) {
            $legacy_labels[] = __( 'Use another sign-in method', 'hmdia-login-registration' );
        }
        if ( '' === $label || in_array( $label, $legacy_labels, true ) ) {
            return self::default_alternate_methods_label();
        }
        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $label, 0, 120, 'UTF-8' );
        }
        preg_match( '/\A.{0,120}/us', $label, $matches );
        return isset( $matches[0] ) ? $matches[0] : self::default_alternate_methods_label();
    }

    /** Build the third-party email preview contract from declared, sanitized fields only. */
    private function email_preview_payload( $type ) {
        $payload = array( 'email_type' => sanitize_key( $type ) );
        foreach ( $this->addon_email_sources() as $source ) {
            if ( ! isset( $source['templates'][ $type ] ) ) {
                continue;
            }
            $template = $source['templates'][ $type ];
            $fields = array();
            foreach ( $template['input_names'] as $kind => $name ) {
                $fields[] = array( 'name' => $name, 'type' => $kind );
            }
            $fields = array_merge( $fields, $template['fields'] );
            if ( ! empty( $source['form_selector'] ) ) {
                $fields[] = array( 'name' => $source['form_selector']['name'], 'type' => 'text' );
            }
            if ( $template['inheritance'] ) {
                $fields[] = array( 'name' => $template['inheritance']['override_name'], 'type' => 'active' );
            }
            foreach ( $fields as $field ) {
                if ( ! empty( $field['copy_recipient'] ) ) {
                    continue;
                }
                $present = false;
                $value = HMDIA_Registration_Security::sanitized_email_field( $field['name'], $field['type'], $present );
                if ( ! $present ) {
                    continue;
                }
                preg_match_all( '/[A-Za-z0-9_-]+/', $field['name'], $parts );
                $target =& $payload;
                foreach ( $parts[0] as $part ) {
                    if ( ! isset( $target[ $part ] ) || ! is_array( $target[ $part ] ) ) {
                        $target[ $part ] = array();
                    }
                    $target =& $target[ $part ];
                }
                $target = $value;
                unset( $target );
            }
            break;
        }
        // Existing providers (including Contact) unslash their input. Retain that
        // calling convention, but only after values have actually been sanitized.
        return wp_slash( $payload );
    }

    private static function decrypt_stored_secrets( $settings ) {
        if ( ! is_array( $settings ) || ! class_exists( 'HMDIA_Registration_Secrets' ) ) {
            return is_array( $settings ) ? $settings : array();
        }
        foreach ( array( 'license_key', 'recaptcha_secret_key', 'turnstile_secret_key' ) as $secret_key ) {
            if ( isset( $settings[ $secret_key ] ) && is_string( $settings[ $secret_key ] ) ) {
                $settings[ $secret_key ] = HMDIA_Registration_Secrets::decrypt( $settings[ $secret_key ] );
            }
        }
        return $settings;
    }

    public function __construct() {
        add_action( 'switch_blog', array( __CLASS__, 'clear_switched_site_cache' ), 0, 2 );
        // Older releases checked dozens of one-off migration options on every
        // request. Use one schema version gate so legacy migrations run only
        // during an actual upgrade, then collapse the old marker options.
        self::maybe_run_migrations();
        add_action( 'admin_menu', array( $this, 'menu' ) );
        $this->register_setup_wizard_hooks();
        if ( function_exists( 'add_filter' ) ) {
            $plugin_file = function_exists( 'plugin_basename' ) ? plugin_basename( HMDIA_REGISTRATION_FILE ) : basename( HMDIA_REGISTRATION_FILE );
            add_filter( 'plugin_action_links_' . $plugin_file, array( $this, 'plugin_action_links' ) );
        }
        add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'admin_footer-toplevel_page_hmdia-registration-settings', array( $this, 'render_media_picker_config' ) );
        add_action( 'wp_ajax_hmdia_registration_load_media_picker', array( $this, 'load_media_picker' ) );
        add_action( 'admin_post_hmdia_registration_save_settings', array( $this, 'save' ) );
        add_action( 'wp_ajax_hmdia_registration_save_settings', array( $this, 'save' ) );
        add_action( 'admin_post_hmdia_registration_create_missing_pages', array( $this, 'post_create_missing_pages' ) );
        add_action( 'wp_ajax_hmdia_registration_check_page_status', array( $this, 'check_page_status' ) );
        add_action( 'wp_ajax_hmdia_registration_default_role', array( $this, 'read_default_role' ) );
        add_action( 'wp_ajax_hmdia_registration_email_preview', array( $this, 'preview_email' ) );
        add_action( 'wp_ajax_hmdia_registration_form_preview', array( $this, 'preview_form' ) );
        add_action( 'wp_ajax_hmdia_registration_shortcode_preview', array( $this, 'preview_shortcode' ) );
        add_action( 'wp_ajax_hmdia_registration_account_preview', array( $this, 'preview_account' ) );
        add_action( 'wp_ajax_hmdia_registration_send_test_email', array( $this, 'send_test_email' ) );
        add_action( 'wp_ajax_hmdia_registration_user_directory', array( $this, 'load_user_directory' ) );
        add_action( 'wp_ajax_hmdia_registration_user_details', array( $this, 'user_details' ) );
        add_action( 'wp_ajax_hmdia_registration_user_update', array( $this, 'update_user_details' ) );
        add_action( 'wp_ajax_hmdia_registration_user_password_reset', array( $this, 'send_user_password_reset' ) );
        add_action( 'wp_ajax_hmdia_registration_user_registration_decision', array( $this, 'user_registration_decision' ) );
        add_action( 'wp_ajax_hmdia_registration_user_delete', array( $this, 'delete_user' ) );
        add_action( 'wp_ajax_hmdia_registration_test_captcha', array( $this, 'test_captcha_connection' ) );
        add_action( 'wp_ajax_hmdia_registration_test_sms', array( $this, 'test_sms_connection' ) );
        add_action( 'wp_ajax_hmdia_registration_set_uninstall_cleanup', array( $this, 'set_uninstall_cleanup_preference' ) );
        add_action( 'wp_ajax_hmdia_registration_dismiss_cache_notice', array( $this, 'dismiss_cache_notice' ) );
        add_action( 'wp_ajax_hmdia_registration_dismiss_login_notice', array( $this, 'dismiss_login_notice' ) );
        add_action( 'wp_ajax_hmdia_registration_dismiss_2fa_notice', array( $this, 'dismiss_external_2fa_notice' ) );
    }

    /** Save only the current administrator's cache-guidance dismissal. */
    public function dismiss_cache_notice() {
        $this->save_notice_dismissal( 'hmdia_registration_dismiss_cache_notice', self::CACHE_NOTICE_DISMISSED_META, '1' );
    }

    private static function login_notice_meta_key() {
        return 'hmdia_registration_login_notice_dismissed_' . get_current_blog_id();
    }

    public function dismiss_login_notice() {
        $change = HMDIA_Registration_Diagnostics::login_url_change_key();
        $this->save_notice_dismissal( 'hmdia_registration_dismiss_login_notice_' . $change, self::login_notice_meta_key(), $change );
    }

    private static function external_2fa_notice_meta_key() {
        return 'hmdia_registration_2fa_notice_dismissed_' . get_current_blog_id();
    }

    public function dismiss_external_2fa_notice() {
        $external = HMDIA_Registration_Diagnostics::external_2fa();
        $this->save_notice_dismissal( 'hmdia_registration_dismiss_2fa_notice_' . $external['key'], self::external_2fa_notice_meta_key(), $external['key'] );
    }

    private function save_notice_dismissal( $action, $meta_key, $value ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to dismiss this notice.', 'hmdia-login-registration' ) ), 403 );
        }
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
            wp_send_json_error( array( 'message' => __( 'Use a POST request to dismiss this notice.', 'hmdia-login-registration' ) ), 405 );
        }
        if ( '' === $value || ! wp_verify_nonce( HMDIA_Registration_Security::post_scalar( 'nonce', 128 ), $action ) ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        $user_id = get_current_user_id();
        $saved = update_user_meta( $user_id, $meta_key, $value );
        if ( false === $saved && $value !== get_user_meta( $user_id, $meta_key, true ) ) {
            wp_send_json_error( array( 'message' => __( 'The notice could not be dismissed. Please try again.', 'hmdia-login-registration' ) ), 500 );
        }
        wp_send_json_success();
    }

    /** Informational popup, independent of settings saving and setup onboarding. */
    public function render_cache_notice( $wizard_open = false ) {
        if ( $wizard_open || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $user_id   = get_current_user_id();
        $change    = HMDIA_Registration_Diagnostics::login_url_change_key();
        $dismissed = get_user_meta( $user_id, self::login_notice_meta_key(), true );
        if ( '' === $change && $dismissed ) {
            delete_user_meta( $user_id, self::login_notice_meta_key(), $dismissed );
        }
        $show_login = '' !== $change && $dismissed !== $change;
        $external = HMDIA_Registration_Diagnostics::external_2fa();
        $dismissed_2fa = get_user_meta( $user_id, self::external_2fa_notice_meta_key(), true );
        if ( '' === $external['key'] && $dismissed_2fa ) {
            delete_user_meta( $user_id, self::external_2fa_notice_meta_key(), $dismissed_2fa );
        }
        $show_external = '' !== $external['key'] && $external['key'] !== $dismissed_2fa;
        $show_cache = '1' !== get_user_meta( $user_id, self::CACHE_NOTICE_DISMISSED_META, true );
        if ( ! $show_login && ! $show_external && ! $show_cache ) {
            return;
        }
        ?>
        <div class="hmdia-registration-notices" data-hmdia-notices hidden data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-dismiss-error="<?php esc_attr_e( 'The notice could not be dismissed. Please try again, or refresh the page if your session has expired.', 'hmdia-login-registration' ); ?>">
        <?php if ( $show_login ) : ?>
        <aside class="hmdia-registration-cache-notice" data-hmdia-login-notice role="region" aria-labelledby="hmdia-registration-login-notice-title" aria-live="polite" data-nonce="<?php echo esc_attr( wp_create_nonce( 'hmdia_registration_dismiss_login_notice_' . $change ) ); ?>">
            <header class="hmdia-registration-cache-notice-heading">
                <svg class="hmdia-registration-cache-notice-info" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3 2 21h20L12 3Z M12 10v4 M12 17h.01"/></svg>
                <h2 id="hmdia-registration-login-notice-title"><?php esc_html_e( 'Custom login URL detected', 'hmdia-login-registration' ); ?></h2>
                <button type="button" data-hmdia-login-notice-dismiss aria-label="<?php esc_attr_e( 'Dismiss login URL warning', 'hmdia-login-registration' ); ?>"><span aria-hidden="true">&times;</span></button>
            </header>
            <p><?php esc_html_e( 'Another plugin has changed your WordPress login URL. If users have trouble signing in, check that plugin’s login URL setting.', 'hmdia-login-registration' ); ?></p>
            <a href="#tools-diagnostics" data-hmdia-login-notice-guidance><?php esc_html_e( 'View Diagnostics', 'hmdia-login-registration' ); ?></a>
            <p data-hmdia-cache-notice-error role="alert" hidden></p>
        </aside>
        <?php endif; ?>
        <?php if ( $show_external ) : ?>
        <aside class="hmdia-registration-cache-notice" data-hmdia-2fa-notice role="region" aria-labelledby="hmdia-registration-2fa-notice-title" aria-live="polite" data-nonce="<?php echo esc_attr( wp_create_nonce( 'hmdia_registration_dismiss_2fa_notice_' . $external['key'] ) ); ?>">
            <header class="hmdia-registration-cache-notice-heading">
                <svg class="hmdia-registration-cache-notice-info" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/></svg>
                <h2 id="hmdia-registration-2fa-notice-title"><?php esc_html_e( 'Third-party 2FA detected', 'hmdia-login-registration' ); ?></h2>
                <button type="button" data-hmdia-2fa-notice-dismiss aria-label="<?php esc_attr_e( 'Dismiss two-factor authentication warning', 'hmdia-login-registration' ); ?>"><span aria-hidden="true">&times;</span></button>
            </header>
            <p><?php
                /* translators: %s: security plugin names. */
                echo esc_html( sprintf( __( 'Two-factor authentication is configured in %s. Some users may be unable to complete verification on the HMDIA login form.', 'hmdia-login-registration' ), $external['names'] ) );
            ?></p>
            <a href="#tools-diagnostics" data-hmdia-2fa-notice-guidance><?php esc_html_e( 'View Diagnostics', 'hmdia-login-registration' ); ?></a>
            <p data-hmdia-cache-notice-error role="alert" hidden></p>
        </aside>
        <?php endif; ?>
        <?php if ( $show_cache ) : ?>
        <aside class="hmdia-registration-cache-notice" data-hmdia-cache-notice role="region" aria-labelledby="hmdia-registration-cache-notice-title" aria-live="polite" data-nonce="<?php echo esc_attr( wp_create_nonce( 'hmdia_registration_dismiss_cache_notice' ) ); ?>">
            <header class="hmdia-registration-cache-notice-heading">
                <svg class="hmdia-registration-cache-notice-info" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/></svg>
                <h2 id="hmdia-registration-cache-notice-title"><?php esc_html_e( 'Check your cache settings', 'hmdia-login-registration' ); ?></h2>
                <button type="button" data-hmdia-cache-notice-dismiss aria-label="<?php esc_attr_e( 'Dismiss cache guidance', 'hmdia-login-registration' ); ?>"><span aria-hidden="true">&times;</span></button>
            </header>
            <p><?php echo wp_kses( __( 'Exclude your <strong>login, registration, password reset, account and protected pages</strong> from caching, then clear your cache.', 'hmdia-login-registration' ), array( 'strong' => array() ) ); ?></p>
            <p data-hmdia-cache-notice-error role="alert" hidden></p>
        </aside>
        <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Persist the uninstall-cleanup choice outside the main settings array too.
     * This flag is intentionally tiny and site-scoped so uninstall.php can read
     * the administrator's latest choice even if the main Settings form was not
     * submitted immediately before plugin deletion.
     */
    private static function sync_uninstall_cleanup_preference( $enabled, $pages = false ) {
        update_option( 'hmdia_registration_uninstall_cleanup_enabled', $enabled ? '1' : '0', false );
        update_option( 'hmdia_registration_uninstall_pages_enabled', $enabled && $pages ? '1' : '0', false );
    }

    /**
     * Save the destructive uninstall preference immediately when its toggle is
     * changed. The normal Save settings flow still stores the same value in
     * sav_settings, so both paths remain consistent.
     */
    public function set_uninstall_cleanup_preference() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to change this setting.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_uninstall_cleanup' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'enabled', 'nonce', 'pages' ), array() );

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict equality to the string 1 converts the scalar request into a boolean; raw input is never stored.
        $enabled  = isset( $_POST['enabled'] ) && '1' === wp_unslash( $_POST['enabled'] );
        $settings = wp_parse_args( (array) get_option( 'hmdia_registration_settings', array() ), self::defaults() );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict equality to the string 1 converts the scalar request into a boolean; raw input is never stored.
        $pages    = isset( $_POST['pages'] ) ? '1' === wp_unslash( $_POST['pages'] ) : ! empty( $settings['uninstall_pages'] );
        $settings['uninstall_cleanup'] = $enabled ? 1 : 0;
        $settings['uninstall_pages']   = $enabled && $pages ? 1 : 0;
        update_option( 'hmdia_registration_settings', $settings );
        self::sync_uninstall_cleanup_preference( $enabled, $settings['uninstall_pages'] );
        self::clear_cache();

        wp_send_json_success(
            array(
                'enabled' => $enabled ? 1 : 0,
                'pages'   => $settings['uninstall_pages'],
                'message' => __( 'Uninstall preference saved.', 'hmdia-login-registration' ),
            )
        );
    }

    /**
     * Re-check the currently selected Page Setup records without saving them.
     * This lets administrators verify drafts, publication state, and shortcode
     * changes immediately while the normal settings form remains untouched.
     */
    public function check_page_status() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to check these pages.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_check_page_status' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'login_destination', 'nonce' ), array( 'pages' ) );
        $posted_pages = HMDIA_Registration_Security::post_page_map( 'pages' );

        $settings  = self::get_saved();
        $submitted = $posted_pages;
        $page_map  = array(
            'login'          => 'login_page_id',
            'registration'   => 'registration_page_id',
            'password_reset' => 'password_reset_page_id',
            'account'        => 'account_page_id',
        );
        foreach ( $page_map as $type => $setting_key ) {
            $page_id = isset( $submitted[ $type ] ) ? absint( $submitted[ $type ] ) : 0;
            $settings[ $setting_key ] = $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id ) ? $page_id : 0;
        }
        if ( isset( $_POST['login_destination'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_wordpress_login_redirect_target() validates the selected destination and published page ID.
            $settings['wordpress_login_redirect_target'] = self::sanitize_wordpress_login_redirect_target( wp_unslash( $_POST['login_destination'] ) );
        }

        $settings = self::connect_auth_page_urls( $settings );
        $response = array();
        foreach ( self::admin_auth_page_status( $settings ) as $type => $page ) {
            $page_id = ! empty( $page['page_id'] ) ? absint( $page['page_id'] ) : 0;
            $title   = $page_id ? get_the_title( $page_id ) : '';
            if ( ! is_string( $title ) || '' === trim( $title ) ) {
                $title = $page_id ? sprintf( /* translators: 1: page id. */ __( '(no title) #%d', 'hmdia-login-registration' ), $page_id ) : __( 'Not assigned', 'hmdia-login-registration' );
            }
            $response[ $type ] = array(
                'page_id'       => $page_id,
                'title'         => $title,
                'status'        => isset( $page['status'] ) ? (string) $page['status'] : '',
                'published'     => ! empty( $page['published'] ),
                'password_protected' => ! empty( $page['password_protected'] ),
                'has_shortcode' => ! empty( $page['has_shortcode'] ),
                'ready'         => ! empty( $page['ready'] ),
                'required'      => ! empty( $page['required'] ),
                'view_url'      => self::admin_auth_page_view_url( $page_id ),
                'edit_url'      => self::admin_auth_page_edit_url( $page_id ),
            );
        }

        wp_send_json_success(
            array(
                'pages'            => $response,
                'loginDestination' => self::wordpress_login_redirect_destination_status( $settings ),
                'nativeRedirects'  => self::admin_native_auth_redirect_status(),
            )
        );
    }


    private static function connected_page_url( $settings, $page_key ) {
        $page_id = isset( $settings[ $page_key ] ) ? absint( $settings[ $page_key ] ) : 0;
        if ( ! $page_id || 'page' !== get_post_type( $page_id ) || 'trash' === get_post_status( $page_id ) ) {
            return '';
        }
        // get_permalink() expects WordPress rewrite state. During plugin-file
        // loading (notably update/install screens) $wp_rewrite may not exist yet.
        // Defer URL resolution rather than crashing the entire admin request.
        global $wp_rewrite;
        if ( ! is_object( $wp_rewrite ) ) {
            return '';
        }
        $url = get_permalink( $page_id );
        return $url ? esc_url_raw( $url ) : '';
    }

    private static function seed_internal_redirect( $settings, $key, $page_id ) {
        $page_id = absint( $page_id );
        if ( ! $page_id || 'page' !== get_post_type( $page_id ) || 'trash' === get_post_status( $page_id ) ) {
            return $settings;
        }
        $type_key = $key . '_type';
        $page_key = $key . '_page_id';
        $type     = isset( $settings[ $type_key ] ) ? sanitize_key( (string) $settings[ $type_key ] ) : 'none';
        $has_destination = 'none' !== $type || ! empty( $settings[ $page_key ] ) || ! empty( $settings[ $key ] );
        if ( ! $has_destination ) {
            $settings[ $type_key ] = 'internal';
            $settings[ $page_key ] = $page_id;
            $settings[ $key ]      = '';
        }
        return $settings;
    }

    private static function detected_auth_page_id( $settings, $page_key, $shortcode ) {
        $assigned = isset( $settings[ $page_key ] ) ? absint( $settings[ $page_key ] ) : 0;
        $page = $assigned ? get_post( $assigned ) : null;
        $candidates = array();
        if ( $page instanceof WP_Post ) { $candidates[] = $page; }
        // Elementor keeps widget shortcodes in metadata, so a post-content
        // search would exclude valid pages before the detector can inspect them.
        $candidates = array_merge( $candidates, HMDIA_Registration_Compatibility::get_posts( array(
            'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => -1,
            'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true,
        ) ) );
        foreach ( $candidates as $candidate ) {
            if ( 'page' !== $candidate->post_type || 'publish' !== $candidate->post_status || ! HMDIA_Registration_Auth_Pages::has_shortcode( $candidate, $shortcode ) ) { continue; }
            // Discovery must not choose an Elementor account page as a public
            // login/registration destination merely because it also has a form.
            if ( 'hmdia_registration_account' !== $shortcode && HMDIA_Registration_Auth_Pages::has_shortcode( $candidate, 'hmdia_registration_account' ) ) { continue; }
            if ( class_exists( 'HMDIA_Registration_Access_Control' ) && HMDIA_Registration_Access_Control::is_account_page( $candidate, $settings ) ) { continue; }
            return absint( $candidate->ID );
        }
        return 0;
    }

    /** Call only after a settings/setup action has checked capability and nonce. */
    private static function persist_auth_page_defaults_after_authorization() {
        $raw = get_option( 'hmdia_registration_settings', array() );
        $raw = is_array( $raw ) ? $raw : array();
        $settings = self::connect_auth_page_urls( $raw );
        if ( $settings !== $raw ) { update_option( 'hmdia_registration_settings', $settings ); self::clear_cache(); }
    }

    /** Suggest discovered pages in the admin form without writing during a page view. */
    private static function preview_auth_page_defaults() {
        $site_id = get_current_blog_id();
        if ( isset( self::$admin_page_suggestions[ $site_id ] ) ) {
            unset( self::$admin_page_suggestions[ $site_id ] );
            self::clear_cache();
        }
        $current   = (array) self::get();
        $suggested = self::connect_auth_page_urls( $current );
        $overrides = array();
        foreach ( array( 'wordpress_login_redirect_target', 'reg_login_url', 'login_register_url' ) as $key ) {
            if ( isset( $suggested[ $key ] ) && $suggested[ $key ] !== $current[ $key ] ) {
                $overrides[ $key ] = $suggested[ $key ];
            }
        }
        if ( $overrides ) {
            // Inline form previews clear their own overrides while the settings
            // page renders. Keep these display-only suggestions separate.
            self::$admin_page_suggestions[ $site_id ] = $overrides;
            self::clear_cache();
        }
        return (bool) $overrides;
    }

    private static function connect_auth_page_urls( $settings, $seed_redirects = false ) {
        if ( ! is_array( $settings ) ) {
            return array();
        }
        if ( empty( $settings['wordpress_login_redirect_target'] ) ) {
            $login_id = self::detected_auth_page_id( $settings, 'login_page_id', 'hmdia_registration_login' );
            if ( $login_id ) { $settings['wordpress_login_redirect_target'] = 'page:' . $login_id; }
        }
        if ( empty( $settings['login_register_url'] ) && empty( $settings['registration_page_id'] ) ) {
            $registration_id = self::detected_auth_page_id( $settings, 'registration_page_id', 'hmdia_registration_register' );
            if ( $registration_id ) { $settings['login_register_url'] = self::connected_page_url( array( 'registration_page_id' => $registration_id ), 'registration_page_id' ); }
        }
        $login_url        = self::connected_page_url( $settings, 'login_page_id' );
        $registration_url = self::connected_page_url( $settings, 'registration_page_id' );
        if ( $seed_redirects ) {
            $settings = self::seed_internal_redirect( $settings, 'redirect_after_registration', isset( $settings['account_page_id'] ) ? $settings['account_page_id'] : 0 );
            $settings = self::seed_internal_redirect( $settings, 'redirect_after_login', isset( $settings['account_page_id'] ) ? $settings['account_page_id'] : 0 );
            $settings = self::seed_internal_redirect( $settings, 'redirect_after_logout', isset( $settings['login_page_id'] ) ? $settings['login_page_id'] : 0 );
        }
        $defaults = array(
            'reg_login_url'      => $login_url,
            'login_register_url' => $registration_url,
        );
        foreach ( $defaults as $key => $url ) {
            if ( $url && empty( $settings[ $key ] ) ) {
                $settings[ $key ] = $url;
            }
        }
        return $settings;
    }

    /**
     * Return the front-end pages required to replace WordPress authentication
     * screens. Password reset is intentionally optional in global passwordless
     * mode because no password-reset flow is available in that mode.
     */
    public static function hmdia_auth_redirect_page_status( $settings = null ) {
        $settings = is_array( $settings ) ? $settings : (array) self::get();
        $passwordless = ! empty( $settings['passwordless_enabled'] )
            || ( isset( $settings['primary_authentication'] ) && 'password' !== sanitize_key( (string) $settings['primary_authentication'] ) );
        $definitions = array(
            'login' => array(
                'label'       => __( 'Login page', 'hmdia-login-registration' ),
                'setting_key' => 'login_page_id',
                'shortcode'   => 'hmdia_registration_login',
                'required'    => true,
            ),
            'registration' => array(
                'label'       => __( 'Registration page', 'hmdia-login-registration' ),
                'setting_key' => 'registration_page_id',
                'shortcode'   => 'hmdia_registration_register',
                'required'    => true,
            ),
            'password_reset' => array(
                'label'       => __( 'Password reset page', 'hmdia-login-registration' ),
                'setting_key' => 'password_reset_page_id',
                'shortcode'   => 'hmdia_registration_reset_password',
                'required'    => ! $passwordless,
            ),
            'account' => array(
                'label'       => __( 'Account page', 'hmdia-login-registration' ),
                'setting_key' => 'account_page_id',
                'shortcode'   => 'hmdia_registration_account',
                'required'    => true,
            ),
        );

        foreach ( $definitions as $type => $definition ) {
            $page_id = isset( $settings[ $definition['setting_key'] ] ) ? absint( $settings[ $definition['setting_key'] ] ) : 0;
            $page = $page_id ? get_post( $page_id ) : null;
            $is_page = $page instanceof WP_Post && 'page' === $page->post_type;
            $is_published = $is_page && 'publish' === get_post_status( $page );
            $has_shortcode = $is_page && HMDIA_Registration_Auth_Pages::has_shortcode( $page, $definition['shortcode'] );
            $definitions[ $type ]['page_id']       = $page_id;
            $definitions[ $type ]['status']        = $is_page ? (string) get_post_status( $page ) : '';
            $definitions[ $type ]['published']     = $is_published;
            $definitions[ $type ]['has_shortcode'] = $has_shortcode;
            $definitions[ $type ]['ready']         = ! $definition['required'] || ( $is_published && $has_shortcode );
        }

        return $definitions;
    }

    public static function hmdia_auth_redirect_pages_ready( $settings = null ) {
        foreach ( self::hmdia_auth_redirect_page_status( $settings ) as $page ) {
            if ( ! empty( $page['required'] ) && empty( $page['ready'] ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Accept only the site Home URL or a currently published WordPress page as
     * the destination for ordinary wp-login.php requests.
     */
    public static function sanitize_wordpress_login_redirect_target( $target ) {
        if ( ! is_scalar( $target ) ) {
            return '';
        }
        $target = trim( sanitize_text_field( (string) $target ) );
        if ( 'home' === $target ) {
            return 'home';
        }
        if ( preg_match( '/^page:([1-9][0-9]*)$/', $target, $matches ) ) {
            $page_id = absint( $matches[1] );
            if ( $page_id && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id ) ) {
                return 'page:' . $page_id;
            }
        }
        return '';
    }

    /**
     * Resolve and inspect the independently selected WordPress-login target.
     * A missing HMDIA shortcode is advisory only because a theme, block, or
     * another plugin may provide the sign-in experience at that destination.
     */
    public static function wordpress_login_redirect_destination_status( $settings = null ) {
        $settings = is_array( $settings ) ? $settings : (array) self::get();
        $target   = self::sanitize_wordpress_login_redirect_target( isset( $settings['wordpress_login_redirect_target'] ) ? $settings['wordpress_login_redirect_target'] : '' );
        $status   = array(
            'target'              => $target,
            'ready'               => false,
            'url'                 => '',
            'page_id'             => 0,
            'title'               => '',
            'has_login_shortcode' => false,
            'account_page'        => false,
        );

        if ( 'home' === $target ) {
            $front_page_id = 'page' === get_option( 'show_on_front' ) ? absint( get_option( 'page_on_front' ) ) : 0;
            $front_page    = $front_page_id ? get_post( $front_page_id ) : null;
            $status['url']   = home_url( '/' );
            $status['ready'] = ! empty( $status['url'] );
            $status['title'] = __( 'Home page', 'hmdia-login-registration' );
            if ( $front_page instanceof WP_Post && 'page' === $front_page->post_type && 'publish' === get_post_status( $front_page ) ) {
                $status['page_id']             = $front_page_id;
                $status['has_login_shortcode'] = HMDIA_Registration_Auth_Pages::has_shortcode( $front_page, 'hmdia_registration_login' );
                if ( class_exists( 'HMDIA_Registration_Access_Control' ) && HMDIA_Registration_Access_Control::is_account_page( $front_page, $settings ) ) {
                    $status['ready']        = false;
                    $status['account_page'] = true;
                }
            }
            return $status;
        }

        if ( 0 === strpos( $target, 'page:' ) ) {
            $page_id = absint( substr( $target, 5 ) );
            $page    = $page_id ? get_post( $page_id ) : null;
            if ( $page instanceof WP_Post && 'page' === $page->post_type && 'publish' === get_post_status( $page ) ) {
                $url = get_permalink( $page_id );
                if ( $url ) {
                    $status['url']                   = $url;
                    $status['ready']                 = true;
                    $status['page_id']               = $page_id;
                    $status['title']                 = $page->post_title ? $page->post_title : sprintf( /* translators: 1: page id. */ __( '(no title) #%d', 'hmdia-login-registration' ), $page_id );
                    $status['has_login_shortcode']   = HMDIA_Registration_Auth_Pages::has_shortcode( $page, 'hmdia_registration_login' );
                    if ( class_exists( 'HMDIA_Registration_Access_Control' ) && HMDIA_Registration_Access_Control::is_account_page( $page, $settings ) ) {
                        $status['ready']        = false;
                        $status['account_page'] = true;
                    }
                }
            }
        }

        return $status;
    }

    public static function wordpress_login_redirect_url( $settings = null ) {
        $status = self::wordpress_login_redirect_destination_status( $settings );
        return ! empty( $status['ready'] ) ? (string) $status['url'] : '';
    }

    public static function wordpress_login_redirect_choices() {
        $choices = array();
        $choice_settings = (array) self::get();
        $home_status = self::wordpress_login_redirect_destination_status( array_replace( $choice_settings, array( 'wordpress_login_redirect_target' => 'home' ) ) );
        $choices['home'] = array(
            'label'               => ! empty( $home_status['account_page'] ) ? __( 'Home page — Account page cannot be a login destination', 'hmdia-login-registration' ) : __( 'Home page', 'hmdia-login-registration' ),
            'has_login_shortcode' => ! empty( $home_status['has_login_shortcode'] ),
            'available'           => ! empty( $home_status['ready'] ),
        );
        $pages = HMDIA_Registration_Compatibility::get_posts(
            array(
                'post_type'      => 'page',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'title',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            )
        );
        foreach ( (array) $pages as $page ) {
            if ( ! ( $page instanceof WP_Post ) ) {
                continue;
            }
            $is_account_page = class_exists( 'HMDIA_Registration_Access_Control' ) && HMDIA_Registration_Access_Control::is_account_page( $page, $choice_settings );
            $choices[ 'page:' . $page->ID ] = array(
                'label'               => ( $page->post_title ? $page->post_title : sprintf( /* translators: 1: page->ID. */ __( '(no title) #%d', 'hmdia-login-registration' ), $page->ID ) ) . ( $is_account_page ? __( ' — Account page cannot be a login destination', 'hmdia-login-registration' ) : '' ),
                'has_login_shortcode' => HMDIA_Registration_Auth_Pages::has_shortcode( $page, 'hmdia_registration_login' ),
                'available'           => ! $is_account_page,
            );
        }
        return $choices;
    }

    /**
     * Report whether ordinary WordPress sign-in has a usable redirect destination.
     */
    public static function wordpress_auth_redirects_enabled() {
        return (bool) self::get( 'redirect_wordpress_auth_to_hmdia' ) && '' !== self::wordpress_login_redirect_url();
    }

    /**
     * Determine whether a safe URL points into this site's WordPress
     * administration area, including multisite network/user admin.
     */
    public static function is_wordpress_admin_destination( $url ) {
        $url = wp_validate_redirect( (string) $url, '' );
        if ( ! $url ) {
            return false;
        }

        $target = wp_parse_url( $url );
        if ( ! is_array( $target ) || empty( $target['path'] ) ) {
            return false;
        }
        $target_host = isset( $target['host'] ) ? strtolower( (string) $target['host'] ) : '';
        $target_path = '/' . ltrim( preg_replace( '#/+#', '/', (string) $target['path'] ), '/' );

        $admin_urls = array_unique( array( admin_url(), network_admin_url(), user_admin_url() ) );
        foreach ( $admin_urls as $admin_url ) {
            $admin = wp_parse_url( $admin_url );
            if ( ! is_array( $admin ) || empty( $admin['path'] ) ) {
                continue;
            }
            $admin_host = isset( $admin['host'] ) ? strtolower( (string) $admin['host'] ) : '';
            if ( $target_host && $admin_host && $target_host !== $admin_host ) {
                continue;
            }
            $admin_path = trailingslashit( '/' . ltrim( preg_replace( '#/+#', '/', (string) $admin['path'] ), '/' ) );
            if ( untrailingslashit( $target_path ) === untrailingslashit( $admin_path ) || 0 === strpos( trailingslashit( $target_path ), $admin_path ) ) {
                return true;
            }
        }

        return false;
    }



    private static function woocommerce_available() {
        if ( class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' ) || function_exists( 'WC' ) ) {
            return true;
        }

        // This settings class can be constructed before WooCommerce's main file
        // has loaded, depending on plugin load order. Check active plugin records
        // as well to preserve the Customer choice during legacy migration.
        $active_plugins = (array) get_option( 'active_plugins', array() );
        if ( in_array( 'woocommerce/woocommerce.php', $active_plugins, true ) ) {
            return true;
        }
        $network_plugins = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
        return isset( $network_plugins['woocommerce/woocommerce.php'] );
    }

    private static function default_registration_role() {
        return self::woocommerce_available() && get_role( 'customer' ) ? 'customer' : 'subscriber';
    }

    private static function default_hidden_admin_bar_roles() {
        $roles = wp_roles();
        $role_keys = $roles ? array_keys( $roles->roles ) : array( 'editor', 'author', 'contributor', 'subscriber' );
        return array_values(
            array_filter(
                array_map( 'sanitize_key', $role_keys ),
                static function ( $role_key ) {
                    return 'administrator' !== $role_key;
                }
            )
        );
    }

    public static function login_link_browser_hint_markup() {
        return '<p><strong style="color:#FC4D00;font-weight:700;">' . self::LOGIN_LINK_BROWSER_HINT . '</strong></p>';
    }

    public static function defaults() {
        if ( is_array( self::$defaults_cache ) ) {
            return self::$defaults_cache;
        }

        self::$defaults_cache = array(
            'registration_verification'    => 0,
            'registration_verification_link'=> 0,
            'registration_verification_sms'=> 0,
            'login_verification'           => 0,
            'login_verification_link'      => 0,
            'passwordless_enabled'         => 0,
            'passwordless_method'          => '',
            'primary_authentication'       => 'password',
            'signin_password_enabled'      => 1,
            'signin_email_code_enabled'    => 1,
            'signin_email_code_free_configured' => 0,
            'signin_magic_link_free_configured' => 0,
            'signin_magic_link_enabled'    => 1,
            'signin_sms_enabled'           => 0,
            'default_signin_method'        => 'password',
            'login_alternate_methods_display' => 'open',
            'login_alternate_methods_per_row' => 1,
            'login_alternate_methods_label' => self::default_alternate_methods_label(),
            'registration_method'           => 'password',
            'registration_verification_method' => 'none',

            // Core supports Email OTP and Authenticator app. Preserve these
            // legacy defaults for sites with older settings; activation seeds new sites.
            'two_factor_enabled'           => 0,
            'two_factor_totp_enabled'      => 0,
            'two_factor_passkey_enabled'   => 0,
            'two_factor_sms_enabled'       => 0,
            'two_factor_email_enabled'     => 0,
            'two_factor_required_roles'    => array(),
            'two_factor_grace_enabled'     => 1,
            'two_factor_grace_days'        => 30,
            'two_factor_no_enrollment_deadline' => 0,
            'passkey_passwordless_enabled' => 0,

            // Twilio credentials used only for SMS two-factor codes. The auth
            // token is encrypted before it is written to the options table.
            'twilio_account_sid'           => '',
            'twilio_auth_token'            => '',
            'twilio_from_number'           => '',

            // Role assigned by the public HMDIA registration form. This never
            // changes WordPress' site-wide default role.
            'registration_role'            => self::WORDPRESS_DEFAULT_ROLE,

            // Data is preserved by default. The administrator must explicitly
            // opt in before uninstall.php removes plugin options and user meta.
            'uninstall_cleanup'             => 0,
            'uninstall_pages'               => 0,

            // Optional HMDIA Login/Registration popup. It appears only on
            // explicitly selected WordPress pages and uses the normal HMDIA forms.
            'auth_default_tab'               => 'login',
            'auth_login_tab_label'           => 'Login',
            'auth_registration_tab_label'    => 'Registration',
            'woo_popup_form_mode'            => 'legacy',
            'woo_popup_default_tab'          => 'login',
            'woo_popup_enabled'              => 0,
            'woo_popup_pages'                => array(),
            'woo_popup_background'           => '#0F172A',
            'woo_popup_background_opacity'   => 48,
            'woo_popup_blur'                 => 10,
            'woo_popup_force_open'           => 0,
            // Popup sign-ins inherit the established global resolver unless an
            // administrator explicitly chooses an isolated popup destination.
            'woo_popup_login_redirect_type'   => 'global',
            'woo_popup_login_redirect_page_id'=> 0,
            'woo_popup_login_redirect_url'    => '',
            'woo_popup_button_enabled'       => 1,
            'woo_popup_button_label'         => 'Home page',
            'woo_popup_button_url'           => home_url( '/' ),
            'woo_popup_button_background'    => '#4F46E5',
            'woo_popup_button_font_size'     => 14,
            'woo_popup_button_font_weight'   => 600,
            'woo_popup_button_color'         => '#FFFFFF',
            'woo_popup_button_border_width'  => 0,
            'woo_popup_button_border_color'  => '#D1D5DB',
            'woo_popup_button_radius'        => 10,
            'woo_popup_button_padding'       => 12,
            'woo_popup_button_margin_top'    => 0,
            'woo_popup_button_margin_right'  => 0,
            'woo_popup_button_margin_bottom' => 0,
            'woo_popup_button_margin_left'   => 0,

            'otp_length'                   => 6,
            'otp_expiry'                   => 10,
            'otp_attempts'                 => 5,
            'otp_resend_seconds'           => 60,
            'sms_otp_message'              => 'Your {site_name} security code is {code}. It expires in {expires_minutes} minutes.',
            'admin_registration_notify'    => 1,
            'admin_login_notify'           => 1,
            'admin_notify_email'           => get_option( 'admin_email' ),
            'user_registration_email'      => 1,
            'user_login_email'             => 0,
            'redirect_after_registration'  => '',
            'redirect_after_registration_type' => 'none',
            'redirect_after_registration_page_id' => 0,
            'redirect_after_login'         => '',
            'redirect_after_login_type'    => 'none',
            'redirect_after_login_page_id' => 0,
            'redirect_after_logout'        => '',
            'redirect_after_logout_type'   => 'none',
            'redirect_after_logout_page_id'=> 0,
            'login_role_redirects_enabled' => 0,
            'login_role_redirects'         => array(),
            'login_role_redirect_types'    => array( 'administrator' => 'dashboard' ),
            'login_role_redirect_page_ids' => array(),
            'registration_role_redirects_enabled' => 0,
            'registration_role_redirects'         => array(),
            'registration_role_redirect_types'    => array( 'administrator' => 'dashboard' ),
            'registration_role_redirect_page_ids' => array(),
            // Ordinary wp-login.php requests may be sent to Home or one
            // published page. Registration/reset screens stay native.
            'redirect_wordpress_auth_to_hmdia' => 0,
            'wordpress_login_redirect_target'  => '',

            // Human verification / anti-bot protection.
            'captcha_provider'               => 'none',
            'honeypot_enabled'               => 1,
            'captcha_registration'           => 1,
            'captcha_login'                  => 1,
            'captcha_reset'                  => 1,
            'captcha_popup'                  => 0,
            'captcha_contact'                => 1,
            // Optional protection for WordPress' own wp-login.php forms.
            'captcha_wp_registration'        => 0,
            'captcha_wp_login'               => 0,
            'captcha_wp_reset'               => 0,
            'captcha_woo_registration'       => 0,
            'captcha_woo_login'              => 0,
            'captcha_woo_reset'              => 0,
            'recaptcha_site_key'             => '',
            'recaptcha_secret_key'           => '',
            'recaptcha_v3_score'              => 0.5,
            'turnstile_site_key'             => '',
            'turnstile_secret_key'           => '',

            // Suspicious authentication activity alerts. Attempts are counted per
            // remote IP across the login and registration forms.
            'security_alert_enabled'          => 0,
            'security_alert_email'            => '',
            'security_alert_max_attempts'     => 20,
            'security_alert_period_minutes'   => 10,

            // Bounded authentication activity. IP addresses are masked in the
            // log and the table is capped independently of the retention window.
            'activity_logging_enabled'        => 1,
            'activity_retention_days'         => 7,
            'online_status_tracking_interval' => 5,

            // Registration is either approved automatically or held for administrator approval.
            'registration_restrictions'       => HMDIA_Registration_Restrictions::defaults(),
            'registration_access_mode'        => 'open',

            // Password requirements always use one selected preset. Basic keeps
            // the historical HMDIA eight-character baseline.
            'password_policy_enabled'           => 1,
            'password_policy_preset'            => 'basic',
            'password_policy_min_length'        => 10,
            'password_policy_require_uppercase' => 1,
            'password_policy_require_lowercase' => 1,
            'password_policy_require_number'    => 1,
            'password_policy_require_special'   => 0,
            'password_policy_block_repeated'    => 0,

            // Session timeout. A zero duration keeps the normal WordPress expiration.
            'admin_session_duration'          => 0,
            'admin_session_unit'              => 'hours',
            'user_session_duration'           => 0,
            'user_session_unit'               => 'hours',
            'session_expiry_warning_enabled'  => 1,
            'session_expiry_warning_seconds'  => 120,

            // Keep the front-end Admin bar visible only for Administrators by default.
            'hide_admin_bar_roles'             => self::default_hidden_admin_bar_roles(),

            // Server-side front-end access control. HMDIA Account shortcode
            // pages are protected automatically; these settings cover any
            // additional published pages selected by an administrator.
            'protected_page_ids'                => array(),
            'protected_page_access_mode'        => 'logged_in',
            'protected_page_roles'              => array(),
            'protected_page_unauthorized_action'=> 'redirect',
            'protected_page_return_after_login' => 1,
            'protected_page_message'            => 'You must be signed in and permitted to access this page.',

            // Email canvas and sender.
            'email_logo_enabled'             => 1,
            'email_footer_enabled'           => 1,
            'email_from_name'               => '',
            'email_from_email'              => '',
            'email_background'              => '#f4f6fb',
            'email_card_width'              => 620,
            'email_card_gap'                => 1,
            'email_preview_shadow'          => 0,
            'email_preview_shadow_color'    => '#0f172a',
            'email_preview_shadow_opacity'  => 10,
            'email_preview_shadow_x'        => 0,
            'email_preview_shadow_y'        => 12,
            'email_preview_shadow_blur'     => 24,

            // Shared email button styling.
            'email_button_background'       => '#4f46e5',
            'email_button_text'             => '#ffffff',
            'email_button_padding_top'      => 8,
            'email_button_padding_right'    => 20,
            'email_button_padding_bottom'   => 8,
            'email_button_padding_left'     => 20,
            'email_button_radius'           => 9,
            'email_button_radius_top_left'  => 9,
            'email_button_radius_top_right' => 9,
            'email_button_radius_bottom_right' => 9,
            'email_button_radius_bottom_left'  => 9,

            // Shared verification-code styling.
            'email_code_background'         => '#f4f6fb',
            'email_code_text'               => '#4f46e5',
            'email_code_padding_top'        => 18,
            'email_code_padding_right'      => 20,
            'email_code_padding_bottom'     => 18,
            'email_code_padding_left'       => 20,
            'email_code_radius_top_left'    => 12,
            'email_code_radius_top_right'   => 12,
            'email_code_radius_bottom_right'=> 12,
            'email_code_radius_bottom_left' => 12,

            // Logo card.
            'email_logo'                    => '',
            'email_logo_width'              => 60,
            'email_logo_align'              => 'left',
            'email_logo_card_width'         => 620,
            'email_logo_card_background'    => '#ffffff',
            'email_logo_card_text'          => '#000000',
            'email_logo_card_padding'       => 15,
            'email_logo_card_padding_top'    => 15,
            'email_logo_card_padding_right'  => 30,
            'email_logo_card_padding_bottom' => 15,
            'email_logo_card_padding_left'   => 30,
            'email_logo_card_shadow'        => 0,
            'email_logo_card_border_width'  => 0,
            'email_logo_card_border_top_width'    => 0,
            'email_logo_card_border_right_width'  => 0,
            'email_logo_card_border_bottom_width' => 0,
            'email_logo_card_border_left_width'   => 0,
            'email_logo_card_border_color'  => '#dbe4ff',
            'email_logo_card_radius'        => 15,
            'email_logo_card_radius_top_left'     => 15,
            'email_logo_card_radius_top_right'    => 15,
            'email_logo_card_radius_bottom_right' => 0,
            'email_logo_card_radius_bottom_left'  => 0,


            // Content card.
            'email_content_card_width'         => 620,
            'email_content_card_background'    => '#ffffff',
            'email_content_card_text'          => '#1f2937',
            'email_content_card_padding'       => 30,
            'email_content_card_padding_top'    => 30,
            'email_content_card_padding_right'  => 30,
            'email_content_card_padding_bottom' => 30,
            'email_content_card_padding_left'   => 30,
            'email_content_card_shadow'        => 0,
            'email_content_card_border_width'  => 0,
            'email_content_card_border_top_width'    => 0,
            'email_content_card_border_right_width'  => 0,
            'email_content_card_border_bottom_width' => 0,
            'email_content_card_border_left_width'   => 0,
            'email_content_card_border_color'  => '#dbe4ff',
            'email_content_card_radius'        => 0,
            'email_content_card_radius_top_left'     => 0,
            'email_content_card_radius_top_right'    => 0,
            'email_content_card_radius_bottom_right' => 0,
            'email_content_card_radius_bottom_left'  => 0,
            'email_content_card_align'         => 'left',
            'email_content_card_font_size'     => 15,
            'email_content_card_font_weight'   => 400,

            // Footer card.
            'email_footer'                     => "Thank you!\n{site_name}.\n{site_url}",
            'email_footer_card_width'          => 620,
            'email_footer_card_background'     => '#ffffff',
            'email_footer_card_text'           => '#6b7280',
            'email_footer_card_padding'        => 15,
            'email_footer_card_padding_top'    => 15,
            'email_footer_card_padding_right'  => 30,
            'email_footer_card_padding_bottom' => 15,
            'email_footer_card_padding_left'   => 30,
            'email_footer_card_shadow'         => 0,
            'email_footer_card_border_width'   => 0,
            'email_footer_card_border_top_width'    => 0,
            'email_footer_card_border_right_width'  => 0,
            'email_footer_card_border_bottom_width' => 0,
            'email_footer_card_border_left_width'   => 0,
            'email_footer_card_border_color'   => '#dbe4ff',
            'email_footer_card_radius'         => 15,
            'email_footer_card_radius_top_left'     => 0,
            'email_footer_card_radius_top_right'    => 0,
            'email_footer_card_radius_bottom_right' => 15,
            'email_footer_card_radius_bottom_left'  => 15,
            'email_footer_card_align'          => 'left',
            'email_footer_card_font_size'      => 12,
            'email_footer_card_font_weight'    => 400,

            // Email delivery state. Every template remains editable in the Emails tab,
            // while these switches control whether that specific message is sent.
            'email_registration_otp_active'    => 0,
            'email_registration_link_active'   => 0,
            'email_registration_active'        => 1,
            'email_otp_active'                 => 0,
            'email_login_link_active'          => 0,
            'email_login_active'               => 0,
            'email_reset_active'               => 1,
            'email_admin_registration_active'  => 1,
            'email_admin_login_active'         => 1,
            'email_change_confirm_active'      => 1,
            'email_change_requested_active'    => 1,
            'email_change_completed_active'    => 1,
            'email_password_changed_active'    => 1,
            'email_password_changed_admin_active' => 1,
            'email_account_deleted_user_active'=> 0,
            'email_account_deleted_admin_active'=> 1,

            // Email templates.
            'otp_subject'                   => 'Your Email OTP for {site_name}',
            'otp_body'                      => '<h2>Your Email OTP</h2><p>Hello {user_name},</p><p>Use the Email OTP below to finish signing in:</p><div class="sav-code">{code}</div><p>This Email OTP expires in {expires_minutes} minutes.</p>',
            'registration_otp_subject'      => 'Verify your email with an Email OTP for {site_name}',
            'registration_otp_body'         => '<h2>Verify your email with an Email OTP</h2><p>Hello {user_name},</p><p>Use the Email OTP below to activate your account:</p><div class="sav-code">{code}</div><p>This Email OTP expires in {expires_minutes} minutes.</p>',
            'registration_link_subject'     => 'Verify your email with a Magic Link for {site_name}',
            'registration_link_body'        => '<h2>Verify your email with a Magic Link</h2><p>Hello {user_name},</p><p>Click the secure Magic Link button below to activate your account.</p><p><a class="sav-button" href="{verification_link}">Verify email with Magic Link</a></p><p>If the button does not work, copy and paste this Magic Link into your browser:</p><p><a href="{verification_link}">{verification_link}</a></p><p>This Magic Link expires in {expires_minutes} minutes and can only be used once.</p>',
            'login_link_subject'            => 'Your Magic Link for {site_name}',
            'login_link_body'               => self::LOGIN_LINK_BODY . "\n\n" . self::login_link_browser_hint_markup(),
            'registration_subject'          => 'Welcome to {site_name}',
            'registration_body'             => '<h2>Welcome, {user_name}!</h2><p>Your account has been created successfully.</p><p><a class="sav-button" href="{login_url}">Sign in</a></p>',
            'login_subject'                 => 'New sign-in to {site_name}',
            'login_body'                    => '<h2>New sign-in</h2><p>Hello {user_name},</p><p>Your account was accessed on {time} from IP address {ip}.</p>',
            'reset_subject'                 => 'Reset your {site_name} password',
            'reset_body'                    => '<h2>Reset your password</h2><p>Hello {user_name},</p><p>We received a request to reset your password.</p><p><a class="sav-button" href="{reset_url}">Reset password</a></p><p>If you did not request this, you can ignore this email.</p>',
            'admin_registration_subject'    => 'New registration on {site_name}: {user_name}',
            'admin_registration_body'       => '<h2>New user registration</h2><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><h3>Registration details</h3>{registration_fields}<p><strong>Registration method:</strong> {registration_method}</p><p><strong>Time:</strong> {time}</p><p><strong>IP:</strong> {ip}</p>',
            'admin_login_subject'           => 'User sign-in on {site_name}: {user_name}',
            'admin_login_body'              => '<h2>User signed in</h2><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><p><strong>Sign-in method:</strong> {signin_method}</p><p><strong>Time:</strong> {time}</p><p><strong>IP:</strong> {ip}</p>',
            'security_alert_subject'        => 'Security alert: unusual sign-in/registration activity on {site_name}',
            'security_alert_body'           => '<h2>Suspicious authentication activity detected</h2><p>{attempts} sign-in or registration attempts were detected from the same IP address within {period_minutes} minutes.</p><p><strong>IP address:</strong> {ip}<br><strong>Sign-in attempts:</strong> {login_attempts}<br><strong>Registration attempts:</strong> {registration_attempts}<br><strong>Monitoring window started:</strong> {window_started}</p><p>HMDIA Login & Registration rate limiting and any configured CAPTCHA protection continue to apply automatically.</p>',
            'email_change_confirm_subject'  => 'Confirm your new email address for {site_name}',
            'email_change_confirm_body'     => '<h2>Confirm your new email address</h2><p>Hello {user_name},</p><p>Use the secure button below to confirm this address for your account.</p><p><a class="sav-button" href="{verification_link}">Confirm new email</a></p><p>This link expires in 30 minutes and can be used once.</p>',
            'email_change_requested_subject'=> 'Email change requested for {site_name}',
            'email_change_requested_body'   => '<h2>Email change requested</h2><p>Hello {user_name},</p><p>A request was made to change your account email address. Your current email remains active until the new address is confirmed.</p><p>If you did not request this, change your password and review your active sessions.</p>',
            'email_change_completed_subject'=> 'Your email address was changed on {site_name}',
            'email_change_completed_body'   => '<h2>Email address changed</h2><p>Hello {user_name},</p><p>Your account email address was changed from <strong>{old_email}</strong> to <strong>{new_email}</strong>. All existing sessions were signed out for security.</p><p>If you did not make this change, contact the site administrator immediately.</p>',
            'password_changed_subject'      => 'Your password was changed on {site_name}',
            'password_changed_body'         => '<h2>Password changed</h2><p>Hello {user_name},</p><p>Your account password was changed successfully on {time}.</p><p>If you did not make this change, contact the site administrator immediately.</p>',
            'password_changed_admin_subject'=> 'Password changed on {site_name}: {user_name}',
            'password_changed_admin_body'   => '<h2>User password changed</h2><p>A user has successfully reset their password.</p><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><p><strong>Time:</strong> {time}</p>',
            'approval_pending_user_subject' => 'Registration received for {site_name}',
            'approval_pending_user_body'    => '<h2>Registration received</h2><p>Hello {user_name},</p><p>Your account has been created and is waiting for administrator approval. We will email you when a decision is made.</p>',
            'approval_user_subject'         => 'Your {site_name} account has been approved',
            'approval_user_body'            => '<h2>Your account is approved</h2><p>Hello {user_name},</p><p>Your registration has been approved. You can now sign in to your account.</p><p><a class="sav-button" href="{login_url}">Sign in</a></p>',
            'approval_rejected_user_subject'=> 'Your registration for {site_name} was not approved',
            'approval_rejected_user_body'   => '<h2>Registration not approved</h2><p>Hello {user_name},</p><p>Your registration request was reviewed and was not approved.</p><p>If you believe this was a mistake, contact the site administrator.</p>',
            'account_deleted_user_subject'  => 'Your {site_name} account was deleted',
            'account_deleted_user_body'     => '<h2>Account deleted</h2><p>Hello {user_name},</p><p>Your account on {site_name} was deleted on {time}.</p><p>If you did not expect this, contact the site administrator.</p>',
            'account_deleted_admin_subject' => 'Account deleted on {site_name}: {user_name}',
            'account_deleted_admin_body'    => '<h2>User account deleted</h2><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><p><strong>User ID:</strong> {user_id}</p><p><strong>Role:</strong> {roles}</p><p><strong>Deleted by:</strong> {deleted_by}</p><p><strong>Time:</strong> {time}</p>',
            'approval_admin_subject'        => 'Registration approval required on {site_name}: {user_name}',
            'approval_admin_body'           => '<h2>Registration approval required</h2><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><p><strong>Time:</strong> {time}</p><p><strong>IP:</strong> {ip}</p><p>This registration is waiting for approval. Open <strong>HMDIA → Users → All Users</strong> to approve or reject the account.</p><p><a class="sav-button" href="{review_url}">Open All Users</a></p>',
            'temporary_access_subject'        => 'Your temporary access link for {site_name}',
            'temporary_access_body'           => '<h2>Your temporary access link</h2><p>You have been granted temporary access to {site_name}. No registration or password is required.</p><p><a class="sav-button" href="{access_link}">Open temporary access</a></p><p>If the button does not work, copy and paste this link into your browser:</p><p><a href="{access_link}">{access_link}</a></p><p>This access expires on {expires_at}. {usage_limit}</p><p>If you were not expecting this email, you can ignore it.</p>',

            // Registration form.
            'reg_title'                     => 'Create your account',
            'reg_subtitle'                  => 'Join us in just a few seconds.',
            'reg_button'                    => 'Create account',
            'reg_passwordless_button'       => 'Send Email OTP',
            'reg_step_style'                => 'progress',
            'reg_max_width'                 => 460,
            'reg_max_width_unit'            => 'px',
            'reg_primary'                   => '#4f46e5',
            'reg_background'                => '#ffffff',
            'reg_text'                      => '#111827',
            'reg_muted'                     => '#6b7280',
            'reg_border'                    => '#dbe4ff',
            'reg_label_font_size'            => 13,
            'reg_label_font_weight'          => 650,
            'reg_label_color'                => '#111827',
            'reg_label_margin_top'           => 0,
            'reg_label_margin_right'         => 0,
            'reg_label_margin_bottom'        => 0,
            'reg_label_margin_left'          => 0,
            'reg_field_background'           => '#ffffff',
            'reg_field_text'                 => '#111827',
            'reg_field_font_size'            => 15,
            'reg_field_border_color'         => '#dbe4ff',
            'reg_field_border_width_top'     => 1,
            'reg_field_border_width_right'   => 1,
            'reg_field_border_width_bottom'  => 1,
            'reg_field_border_width_left'    => 1,
            'reg_field_padding_top'          => 11,
            'reg_field_padding_right'        => 13,
            'reg_field_padding_bottom'       => 11,
            'reg_field_padding_left'         => 13,
            'reg_field_margin_top'           => 0,
            'reg_field_margin_right'         => 0,
            'reg_field_margin_bottom'        => 0,
            'reg_field_margin_left'          => 0,
            'reg_field_radius_top_left'      => 10,
            'reg_field_radius_top_right'     => 10,
            'reg_field_radius_bottom_right'  => 10,
            'reg_field_radius_bottom_left'   => 10,
            'reg_button_background'          => '#4f46e5',
            'reg_button_hover_background'    => '#4338ca',
            'reg_button_text_color'          => '#ffffff',
            'reg_button_hover_text_color'    => '#ffffff',
            'reg_button_font_size'           => 15,
            'reg_button_font_weight'         => 600,
            'reg_button_margin_top'           => 0,
            'reg_button_margin_bottom'        => 0,
            'reg_radius'                    => 18,
            'reg_radius_top_left'           => 18,
            'reg_radius_top_right'          => 18,
            'reg_radius_bottom_right'       => 18,
            'reg_radius_bottom_left'        => 18,
            'reg_button_radius'             => 10,
            'reg_button_radius_top_left'    => 10,
            'reg_button_radius_top_right'   => 10,
            'reg_button_radius_bottom_right'=> 10,
            'reg_button_radius_bottom_left' => 10,
            'reg_shadow'                    => 1,
            'reg_show_labels'               => 1,
            'reg_show_placeholders'         => 1,
            'reg_show_password_strength'    => 1,
            'reg_placeholder_username'      => 'Username',
            'reg_placeholder_first_name'    => 'First name',
            'reg_placeholder_last_name'     => 'Last name',
            'reg_placeholder_phone'         => 'Phone number',
            'reg_placeholder_email'         => 'Email address',
            'reg_placeholder_password'      => 'Password',
            'reg_placeholder_password_confirm' => 'Confirm password',
            'reg_description_username'       => '',
            'reg_description_first_name'     => '',
            'reg_description_last_name'      => '',
            'reg_description_phone'          => '',
            'reg_description_email'          => '',
            'reg_description_password'       => '',
            'reg_description_password_confirm' => '',
            'reg_show_username'             => 0,
            'reg_show_first_name'           => 0,
            'reg_show_last_name'            => 0,
            'reg_show_phone'                => 0,
            'reg_phone_profile_visibility'  => 'hidden',
            'reg_show_email'                => 1,
            'reg_phone_default_country'      => class_exists( 'HMDIA_Registration_Registration_Fields' ) ? HMDIA_Registration_Registration_Fields::default_country() : 'US',
            'reg_custom_fields'              => array(),
            'reg_field_order'                 => array( 'username', 'first_name', 'last_name', 'email', 'phone', 'password', 'password_confirm' ),
            'reg_show_password'             => 1,
            'reg_show_password_confirm'     => 0,
            'reg_required_icon_enabled'      => 1,
            'reg_required_icon_username'     => 1,
            'reg_required_icon_first_name'   => 0,
            'reg_required_icon_last_name'    => 0,
            'reg_required_icon_phone'        => 0,
            'reg_required_icon_email'        => 1,
            'reg_required_icon_password'     => 1,
            'reg_required_icon_password_confirm' => 1,
            'reg_required_icon_color'        => '#ff0000',
            'reg_show_login_prompt'          => 0,
            'reg_login_prompt_text'          => 'Already have an account?',
            'reg_login_prompt_link_text'     => 'Sign in',
            'reg_login_url'                  => '',
            'reg_link_text_font_size'         => 14,
            'reg_link_text_font_weight'       => 400,
            'reg_link_text_color'              => '#000000',
            'reg_link_anchor_font_size'        => 14,
            'reg_link_anchor_font_weight'      => 650,
            'reg_link_anchor_color'            => '#4f46e5',

            // Registration terms acceptance.
            'reg_terms_enabled'                 => 0,
            'reg_terms_text'                    => 'I agree to the',
            'reg_terms_link_text'               => 'Terms & Conditions',
            'reg_terms_url'                     => '',
            'reg_terms_text_font_size'          => 14,
            'reg_terms_text_color'              => '#000000',
            'reg_terms_link_color'              => '#4f46e5',
            'reg_terms_checkbox_size'           => 15,
            'reg_terms_checkbox_background'     => '#ffffff',
            'reg_terms_checkbox_border_color'   => '#b7bfc9',
            'reg_terms_checkbox_border_width'   => 1,
            'reg_terms_checkbox_radius'         => 3,
            'reg_terms_checkbox_checked_background' => '#4f46e5',
            'reg_terms_checkbox_check_color'    => '#ffffff',
            'reg_terms_margin_top'              => 0,
            'reg_terms_margin_bottom'           => 0,

            // Login form.
            'login_title'                   => 'Welcome back',
            'login_subtitle'                => 'Sign in to continue to your account.',
            'login_button'                  => 'Sign in',
            'login_passwordless_button'     => 'Send Email OTP',
            'login_max_width'               => 460,
            'login_max_width_unit'          => 'px',
            'login_primary'                 => '#4f46e5',
            'login_background'              => '#ffffff',
            'login_text'                    => '#111827',
            'login_muted'                   => '#6b7280',
            'login_border'                  => '#dbe4ff',
            'login_label_font_size'          => 13,
            'login_label_font_weight'        => 650,
            'login_label_color'              => '#111827',
            'login_label_margin_top'         => 0,
            'login_label_margin_right'       => 0,
            'login_label_margin_bottom'      => 0,
            'login_label_margin_left'        => 0,
            'login_field_background'         => '#ffffff',
            'login_field_text'               => '#111827',
            'login_field_font_size'          => 15,
            'login_field_border_color'       => '#dbe4ff',
            'login_field_border_width_top'   => 1,
            'login_field_border_width_right' => 1,
            'login_field_border_width_bottom'=> 1,
            'login_field_border_width_left'  => 1,
            'login_field_padding_top'        => 11,
            'login_field_padding_right'      => 13,
            'login_field_padding_bottom'     => 11,
            'login_field_padding_left'       => 13,
            'login_field_margin_top'         => 0,
            'login_field_margin_right'       => 0,
            'login_field_margin_bottom'      => 0,
            'login_field_margin_left'        => 0,
            'login_field_radius_top_left'    => 10,
            'login_field_radius_top_right'   => 10,
            'login_field_radius_bottom_right'=> 10,
            'login_field_radius_bottom_left' => 10,
            'login_button_background'        => '#4f46e5',
            'login_button_hover_background'  => '#4338ca',
            'login_button_text_color'        => '#ffffff',
            'login_button_hover_text_color'  => '#ffffff',
            'login_button_font_size'         => 15,
            'login_button_font_weight'       => 600,
            'login_button_margin_top'         => 0,
            'login_button_margin_bottom'      => 0,
            'login_radius'                  => 18,
            'login_radius_top_left'         => 18,
            'login_radius_top_right'        => 18,
            'login_radius_bottom_right'     => 18,
            'login_radius_bottom_left'      => 18,
            'login_button_radius'           => 10,
            'login_button_radius_top_left'  => 10,
            'login_button_radius_top_right' => 10,
            'login_button_radius_bottom_right'=> 10,
            'login_button_radius_bottom_left'=> 10,
            'login_shadow'                  => 1,
            'login_show_labels'             => 1,
            'login_show_placeholders'       => 1,
            'login_placeholder_email'       => 'Email address',
            'login_placeholder_username'    => 'Username',
            'login_placeholder_username_email' => 'Username or email',
            'login_placeholder_phone'       => 'Phone number',
            'login_placeholder_password'    => 'Password',
            // Login identity selector. login_show_username is retained internally
            // for backwards compatibility with older saved settings/integrations.
            'login_identity'                => 'email',
            'login_show_username'           => 0,
            'login_show_password'           => 1,
            'login_show_password_confirm'   => 0,
            'login_required_icon_enabled'    => 1,
            'login_required_icon_identity'   => 1,
            'login_required_icon_password'   => 1,
            'login_required_icon_password_confirm' => 1,
            'login_required_icon_color'      => '#fd0000',
            'login_show_register_prompt'     => 0,
            'login_register_prompt_text'     => "Don't have an account?",
            'login_register_prompt_link_text'=> 'Create an account',
            'login_register_url'             => '',
            'login_show_lost_password'       => 1,
            'login_lost_password_text'       => 'Lost your password?',
            'login_lost_password_url'        => '',
            'login_show_remember_me'          => 1,
            'login_remember_font_size'        => 14,
            'login_remember_text_color'       => '#000000',
            'login_remember_checkbox_size'    => 16,
            'login_remember_checkbox_background' => '#ffffff',
            'login_remember_checkbox_border_color' => '#cbd5e1',
            'login_remember_checkbox_border_width' => 1,
            'login_remember_checkbox_radius'  => 4,
            'login_remember_checkbox_checked_background' => '#4f46e5',
            'login_remember_checkbox_check_color' => '#ffffff',
            'login_remember_margin_top'           => 0,
            'login_remember_margin_bottom'        => 0,
            'login_link_text_font_size'       => 14,
            'login_link_text_font_weight'      => 400,
            'login_link_text_color'            => '#000000',
            'login_link_anchor_font_size'      => 14,
            'login_link_anchor_font_weight'    => 650,
            'login_link_anchor_color'          => '#4f46e5',

            // Front-end authentication pages and Account designer.
            'login_page_id'                      => 0,
            'registration_page_id'               => 0,
            'password_reset_page_id'             => 0,
            'account_page_id'                    => 0,
            'account_show_profile'               => 1,
            'account_show_password'              => 1,
            'account_show_security'              => 1,
            'account_show_2fa'                   => 1,
            'account_show_passkeys'              => 1,
            'account_show_recovery'              => 1,
            'account_show_sessions'              => 0,
            'account_show_logout'                => 1,
            'account_title'                      => 'My Account',
            /* translators: %s: literal {display_name} placeholder, replaced with the signed-in user's name. */
            'account_subtitle'                   => '{display_name}',
            'account_title_font_size'            => 27,
            'account_title_color'                => '#111827',
            'account_show_headings'              => 1,
            'account_allow_email_change'         => 1,
            'account_require_current_password'   => 1,
            'account_heading_font_size'          => 21,
            'account_profile_label'              => 'Profile',
            'account_password_label'             => 'Password',
            'account_security_label'             => 'Security',
            'account_sessions_label'             => 'Sessions',
            'account_logout_label'               => 'Log out',
            'account_profile_icon'               => 'user',
            'account_password_icon'              => 'lock',
            'account_security_icon'              => 'shield',
            'account_sessions_icon'              => 'monitor',
            'account_logout_icon'                => 'log-out',
            'account_update_profile_label'       => 'Update profile',
            'account_change_password_label'      => 'Change password',
            'account_add_passkey_label'          => 'Add passkey',
            'account_navigation_layout'          => 'vertical',
            'account_mobile_navigation'           => 'wrapped',
            'account_max_width'                  => 100,
            'account_max_width_unit'             => '%',
            'account_nav_width'                  => 220,
            'account_nav_font_size'                => 14,
            'account_nav_font_weight'              => 600,
            'account_builtin_nav_order'           => array( 'profile', 'password', 'security', 'sessions' ),
            'account_navigation_order'            => array( 'profile', 'password', 'security', 'sessions', 'logout' ),
            'account_navigation_visibility'       => array(),
            'account_custom_nav_items'           => array(),
            'account_custom_buttons'             => array(),
            'account_padding'                    => 24,
            'account_gap'                        => 20,
            'account_radius'                     => 16,
            'account_field_radius'               => 9,
            'account_button_radius'              => 8,
            'account_background'                 => '#ffffff',
            'account_card_background'            => '#ffffff',
            'account_text'                       => '#111827',
            'account_muted'                      => '#64748b',
            'account_border'                     => '#dbe4ff',
            'account_nav_background'             => '#ffffff',
            'account_nav_text'                   => '#374151',
            'account_nav_active_background'      => '#4f46e5',
            'account_nav_active_text'            => '#ffffff',
            'account_field_label_font_size'       => 13,
            'account_field_label_font_weight'     => 600,
            'account_field_label_color'           => '#111827',
            'account_field_font_size'             => 13,
            'account_field_font_weight'           => 400,
            'account_field_background'           => '#ffffff',
            'account_field_text'                 => '#111827',
            'account_field_border_width'         => 1,
            'account_field_border'               => '#d1d5db',
            'account_primary'                    => '#4f46e5',
            'account_primary_hover'              => '#4338ca',
            'account_primary_text'               => '#ffffff',
            'account_secondary_background'       => '#ffffff',
            'account_secondary_text'             => '#374151',
            'account_danger'                     => '#dc2626',
            'account_button_font_size'            => 13,
            'account_button_font_weight'          => 650,
            'account_button_border_width'         => 0,
            'account_button_border_color'         => '#d1d5db',

            // License details. Activation can be connected to a licensing service later.
            'license_key'                    => '',
        );
        foreach ( HMDIA_Registration_Delivery_Limiter::EMAIL_LIMITS as $key => $rule ) {
            self::$defaults_cache[ 'verification_' . $key ] = $rule['default'];
        }

        return self::$defaults_cache;
    }

    /**
     * Only actual assignable roles belong here, including when resolving the
     * site default. Registration settings also offer a separate Default choice.
     */
    public static function registration_roles() {
        $roles = wp_roles();
        if ( ! $roles ) {
            return array();
        }

        $disallowed_caps = array(
            'manage_options', 'edit_users', 'promote_users', 'create_users', 'delete_users', 'list_users',
            'add_users', 'remove_users', 'delete_site', 'customize', 'edit_css',
            'manage_privacy_options', 'setup_network', 'upgrade_network', 'create_sites', 'delete_sites',
            'manage_network', 'manage_sites', 'manage_network_users', 'manage_network_plugins',
            'manage_network_themes', 'manage_network_options', 'install_plugins', 'activate_plugins',
            'update_plugins', 'delete_plugins', 'edit_plugins', 'install_themes', 'update_themes',
            'delete_themes', 'edit_themes', 'update_core', 'edit_files', 'edit_theme_options',
            'switch_themes', 'edit_dashboard', 'edit_others_posts', 'delete_others_posts',
            'edit_pages', 'publish_pages', 'manage_categories', 'moderate_comments', 'unfiltered_html',
            'unfiltered_upload', 'edit_others_pages', 'delete_others_pages', 'import', 'export',
            'manage_woocommerce', 'view_woocommerce_reports', 'edit_others_products',
            'delete_others_products', 'edit_shop_orders', 'read_private_shop_orders',
        );
        // The Editor exception covers content permissions only.
        $editor_content_caps = array(
            'edit_others_posts', 'delete_others_posts', 'edit_pages', 'publish_pages',
            'manage_categories', 'moderate_comments', 'unfiltered_html',
            'edit_others_pages', 'delete_others_pages',
        );
        $editor_blocked_caps = array_diff( $disallowed_caps, $editor_content_caps );
        $safe = array();
        foreach ( $roles->roles as $role_key => $role_data ) {
            if ( empty( $role_key ) || (string) $role_key !== sanitize_key( (string) $role_key ) || 'administrator' === (string) $role_key ) {
                continue;
            }
            $caps = ! empty( $role_data['capabilities'] ) && is_array( $role_data['capabilities'] ) ? $role_data['capabilities'] : array();
            $blocked_caps = 'editor' === $role_key ? $editor_blocked_caps : $disallowed_caps;
            $unsafe = false;
            foreach ( $blocked_caps as $cap ) {
                if ( ! empty( $caps[ $cap ] ) ) {
                    $unsafe = true;
                    break;
                }
            }
            if ( $unsafe ) {
                continue;
            }
            $safe[ sanitize_key( $role_key ) ] = translate_user_role( $role_data['name'] );
        }

        return $safe;
    }

    public static function registration_role_options() {
        return array( self::WORDPRESS_DEFAULT_ROLE => __( 'Default', 'hmdia-login-registration' ) ) + self::registration_roles();
    }

    public static function wordpress_default_role() {
        $role = get_option( 'default_role', 'subscriber' );
        return is_string( $role ) ? $role : '';
    }

    /** Refresh the comparison when returning from the WordPress settings screen. */
    public function read_default_role() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'hmdia_registration_default_role', 'nonce', false ) ) {
            wp_send_json_error( null, 403 );
        }
        wp_send_json_success( array( 'role' => self::wordpress_default_role() ) );
    }

    /** Preserve the site-default selection so future changes in WordPress take effect. */
    private static function sanitize_registration_role( $choice ) {
        if ( self::WORDPRESS_DEFAULT_ROLE === $choice ) {
            return $choice;
        }
        $roles = self::registration_roles();
        return is_string( $choice ) && isset( $roles[ $choice ] ) ? $choice : self::registration_role_fallback( $roles );
    }

    /** Never substitute the first listed role if Subscriber is unavailable. */
    public static function registration_role_fallback( array $roles ) {
        return isset( $roles['subscriber'] ) ? 'subscriber' : '';
    }

    public static function set_preview_overrides( $overrides = array() ) {
        self::$preview_overrides[ get_current_blog_id() ] = is_array( $overrides ) ? $overrides : array();
        self::clear_cache();
    }

    public static function clear_preview_overrides() {
        $site_id = get_current_blog_id();
        unset( self::$preview_overrides[ $site_id ], self::$preview_passkey_enabled[ $site_id ] );
        self::clear_cache();
    }

    /**
     * Normalize enabled primary sign-in methods independently from Registration.
     * Registration controls account creation only; these flags control how existing
     * users may authenticate after the account exists.
     */
    private static function normalize_signin_policy( $password, $email_code, $magic_link, $sms, $requested_default, $passkey_available = false ) {
        $enabled = array(
            'password'   => (bool) $password,
            'email_code' => (bool) $email_code,
            'magic_link' => (bool) $magic_link,
            'sms_code'   => (bool) $sms,
        );

        // Never save a login configuration with no usable primary method.
        if ( ! in_array( true, $enabled, true ) ) {
            $enabled['password'] = true;
        }
        $enabled['passkey'] = (bool) $passkey_available;

        $default = sanitize_key( (string) $requested_default );
        if ( 'email_otp' === $default ) {
            $default = 'email_code';
        } elseif ( 'sms_otp' === $default ) {
            $default = 'sms_code';
        }
        if ( empty( $enabled[ $default ] ) ) {
            foreach ( array( 'password', 'email_code', 'magic_link', 'sms_code' ) as $candidate ) {
                if ( ! empty( $enabled[ $candidate ] ) ) {
                    $default = $candidate;
                    break;
                }
            }
        }

        return array(
            'signin_password_enabled'   => $enabled['password'] ? 1 : 0,
            'signin_email_code_enabled' => $enabled['email_code'] ? 1 : 0,
            'signin_magic_link_enabled' => $enabled['magic_link'] ? 1 : 0,
            'signin_sms_enabled'        => $enabled['sms_code'] ? 1 : 0,
            'default_signin_method'     => $default,
        );
    }

    /** The optional provider owns primary-passkey settings and availability. */
    public static function primary_passkey_available_for_default( $pending_enabled = null ) {
        return is_callable( array( 'HMDIA_Login_Pro_Passkey_Admin', 'primary_available_for_default' ) )
            && HMDIA_Login_Pro_Passkey_Admin::primary_available_for_default( $pending_enabled );
    }

    private static function primary_passkey_selected_in_admin() {
        if ( ! class_exists( 'HMDIA_Registration_Features' ) || ! HMDIA_Registration_Features::pro_enabled()
            || ! HMDIA_Registration_Features::module_active( 'strong-auth' )
            || ! is_callable( array( 'HMDIA_Login_Pro_Passkey_Admin', 'settings' ) ) ) { return false; }
        $settings = HMDIA_Login_Pro_Passkey_Admin::settings();
        return ! empty( $settings['enabled'] ) && empty( self::get_saved( 'two_factor_passkey_enabled' ) );
    }

    /** A request-local, administrator-authorized preview never activates a provider. */
    public static function preview_primary_passkey_available() {
        return self::$preview_passkey_enabled[ get_current_blog_id() ] ?? null;
    }

    private static function current_primary_passkey_available() {
        $preview_passkey_enabled = self::preview_primary_passkey_available();
        if ( null !== $preview_passkey_enabled ) {
            return $preview_passkey_enabled;
        }
        if ( ! class_exists( 'HMDIA_Registration_Features' ) ) { return false; }
        $provider = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        return is_callable( array( $provider, 'passkey_passwordless_enabled' ) ) && call_user_func( array( $provider, 'passkey_passwordless_enabled' ) );
    }

    /**
     * Read the administrator-saved value without Free-tier presentation gating.
     * Authentication uses this path so an expired license cannot silently turn
     * off security already configured for an account.
     */
    public static function get_saved( $key = null ) {
        if ( ! is_array( self::$saved_cache ) ) {
            $raw = get_option( 'hmdia_registration_settings', array() );
            $raw = is_array( $raw ) ? $raw : array();
            $raw = self::decrypt_stored_secrets( $raw );
            unset( $raw[ HMDIA_Registration_Forms::KEY ] );
            // Match get() for URL-only rules saved before the sign-in switch existed.
            if ( ! array_key_exists( 'login_role_redirects_enabled', $raw ) ) {
                $raw['login_role_redirects_enabled'] = ! empty( $raw['login_role_redirects'] ) ? 1 : 0;
            }
            $legacy_primary = isset( $raw['primary_authentication'] ) ? sanitize_key( (string) $raw['primary_authentication'] ) : 'password';
            if ( ! array_key_exists( 'signin_password_enabled', $raw ) ) {
                $raw['signin_password_enabled'] = 'password' === $legacy_primary ? 1 : 0;
            }
            if ( ! array_key_exists( 'signin_email_code_enabled', $raw ) ) {
                $raw['signin_email_code_enabled'] = 'email_otp' === $legacy_primary ? 1 : 0;
            }
            if ( ! array_key_exists( 'signin_magic_link_enabled', $raw ) ) {
                $raw['signin_magic_link_enabled'] = 'magic_link' === $legacy_primary ? 1 : 0;
            }
            if ( ! array_key_exists( 'signin_sms_enabled', $raw ) ) {
                $raw['signin_sms_enabled'] = 'sms_otp' === $legacy_primary ? 1 : 0;
            }
            if ( ! array_key_exists( 'default_signin_method', $raw ) ) {
                $raw['default_signin_method'] = 'email_otp' === $legacy_primary ? 'email_code' : ( 'magic_link' === $legacy_primary ? 'magic_link' : 'password' );
            }
            if ( ! array_key_exists( 'registration_method', $raw ) ) {
                $legacy_registration_default = isset( $raw['default_signin_method'] ) ? sanitize_key( (string) $raw['default_signin_method'] ) : 'password';
                $raw['registration_method'] = empty( $raw['signin_password_enabled'] )
                    ? ( 'magic_link' === $legacy_registration_default ? 'magic_link' : 'email_code' )
                    : 'password';
            }
            // v1.9.319 splits the old shared Email accent into independent Button/Code colors.
            if ( array_key_exists( 'email_primary', $raw ) ) {
                if ( ! array_key_exists( 'email_button_background', $raw ) ) {
                    $raw['email_button_background'] = $raw['email_primary'];
                }
                if ( ! array_key_exists( 'email_code_text', $raw ) ) {
                    $raw['email_code_text'] = $raw['email_primary'];
                }
                unset( $raw['email_primary'] );
            }
            self::$saved_cache = wp_parse_args( $raw, self::defaults() );
            self::$saved_cache['login_alternate_methods_display'] = self::sanitize_alternate_methods_display( self::$saved_cache['login_alternate_methods_display'] );
            self::$saved_cache['login_alternate_methods_per_row'] = self::sanitize_alternate_methods_per_row( self::$saved_cache['login_alternate_methods_per_row'] );
            self::$saved_cache['login_alternate_methods_label'] = self::sanitize_alternate_methods_label( self::$saved_cache['login_alternate_methods_label'] );
        }
        $settings = self::$saved_cache;
        return null === $key ? $settings : ( array_key_exists( $key, $settings ) ? $settings[ $key ] : null );
    }

    /**
     * Localize stock copy at display time while preserving the saved setting.
     */
    public static function localize_stock_text( $key, $value ) {
        $defaults = self::defaults();
        if ( is_string( $value ) && '' !== $value && isset( $defaults[ $key ] ) && $value === $defaults[ $key ] ) {
            return HMDIA_Registration_Multilingual::stock_text( $value );
        }
        return $value;
    }

    public static function display_text( $key ) {
        $value = self::localize_stock_text( $key, self::get( $key ) );
        if ( HMDIA_Registration_Forms::active() && in_array( $key, array( 'reg_title', 'reg_subtitle', 'reg_button' ), true ) ) {
            return HMDIA_Registration_Multilingual::text( $value, HMDIA_Registration_Multilingual::registration_context() . ' / ' . $key );
        }
        return $value;
    }

    public static function sanitize_field_description( $text ) {
        if ( ! is_string( $text ) ) {
            return '';
        }
        return mb_substr( str_replace( array( "\r\n", "\r" ), "\n", sanitize_textarea_field( $text ) ), 0, 1000, 'UTF-8' );
    }

    public static function render_field_description_control( $name, $text ) {
        ?>
        <label class="sav-field sav-field-full hmdia-field-description-setting">
            <span><?php esc_html_e( 'Description', 'hmdia-login-registration' ); ?></span>
            <textarea name="<?php echo esc_attr( $name ); ?>" rows="2" maxlength="1000" placeholder="<?php esc_attr_e( 'Optional text shown below the field.', 'hmdia-login-registration' ); ?>" data-hmdia-field-description><?php echo esc_textarea( $text ); ?></textarea>
        </label>
        <?php
    }

    public static function render_field_description( $text, $id = '' ) {
        if ( is_string( $text ) && '' !== trim( $text ) ) {
            ?><small class="hmdia-field-description"<?php if ( $id ) : ?> id="<?php echo esc_attr( $id ); ?>"<?php endif; ?>><?php echo esc_html( $text ); ?></small><?php
        }
    }

    public static function get( $key = null ) {
        // Legacy Pro alert providers must not send a second set of security alerts.
        if ( 'security_alert_enabled' === $key ) { return 0; }
        $site_id = get_current_blog_id();
        $preview_overrides = self::$preview_overrides[ $site_id ] ?? array();
        $cache_key = null === $key ? '__raw_all' : (string) $key;
        if ( empty( $preview_overrides ) && array_key_exists( $cache_key, self::$value_cache ) ) {
            return self::$value_cache[ $cache_key ];
        }
        if ( null !== $key && 'license_key' !== $key && empty( $preview_overrides ) && isset( self::$value_cache['__effective_all'] ) && is_array( self::$value_cache['__effective_all'] ) ) {
            return array_key_exists( $key, self::$value_cache['__effective_all'] ) ? self::$value_cache['__effective_all'][ $key ] : null;
        }

        $raw = get_option( 'hmdia_registration_settings', array() );
        if ( ! is_array( $raw ) ) {
            $raw = array();
        }
        $raw = self::decrypt_stored_secrets( $raw );
        unset( $raw[ HMDIA_Registration_Forms::KEY ] );
        $raw = HMDIA_Registration_Forms::overlay( $raw, HMDIA_Registration_Forms::active() );

        if ( ! empty( self::$admin_page_suggestions[ $site_id ] ) ) {
            $raw = array_replace( $raw, self::$admin_page_suggestions[ $site_id ] );
        }

        if ( $preview_overrides ) {
            $raw = array_replace( $raw, $preview_overrides );
        }

        // v1.9.319 splits the old shared Email accent into independent Button/Code colors.
        if ( array_key_exists( 'email_primary', $raw ) ) {
            if ( ! array_key_exists( 'email_button_background', $raw ) ) {
                $raw['email_button_background'] = $raw['email_primary'];
            }
            if ( ! array_key_exists( 'email_code_text', $raw ) ) {
                $raw['email_code_text'] = $raw['email_primary'];
            }
            unset( $raw['email_primary'] );
        }

        // v1.9.136 replaces the temporary blank Passwordless-button sentinel
        // with a visible default for existing installations as well as new ones.
        $legacy_passwordless_button_labels = array( 'Send email code' => 'Send Email OTP', 'Send SMS code' => 'Send SMS OTP' );
        foreach ( array( 'reg_passwordless_button', 'login_passwordless_button' ) as $passwordless_button_key ) {
            if ( array_key_exists( $passwordless_button_key, $raw ) && '' === trim( (string) $raw[ $passwordless_button_key ] ) ) {
                $raw[ $passwordless_button_key ] = 'Send Email OTP';
            } elseif ( isset( $raw[ $passwordless_button_key ], $legacy_passwordless_button_labels[ trim( (string) $raw[ $passwordless_button_key ] ) ] ) ) {
                // Refresh stock display labels without changing customized or stored copy.
                $raw[ $passwordless_button_key ] = $legacy_passwordless_button_labels[ trim( (string) $raw[ $passwordless_button_key ] ) ];
            }
        }

        // Carry forward the v1.2 single-card values into the new content card until the settings are next saved.
        $legacy_map = array(
            'email_card_padding'      => 'email_content_card_padding',
            'email_card_shadow'       => 'email_content_card_shadow',
            'email_card_border_width' => 'email_content_card_border_width',
            'email_card_border_color' => 'email_content_card_border_color',
            'email_card_radius'       => 'email_content_card_radius',
            'email_card'              => 'email_content_card_background',
            'email_text'              => 'email_content_card_text',
            'email_footer_align'      => 'email_footer_card_align',
        );
        foreach ( $legacy_map as $old => $new ) {
            if ( ! array_key_exists( $new, $raw ) && array_key_exists( $old, $raw ) ) {
                $raw[ $new ] = $raw[ $old ];
            }
        }
        $raw = self::inherit_email_card_border_widths( $raw );

        // Upgrade the v1.3 stock login-link email so existing installations get
        // the direct URL fallback without overwriting a customized template.
        // Upgrade the historical stock login-link email so it matches the registration-link email
        // with a visible fallback URL below the verification button. Customized templates are untouched.
        $old_login_link_body = '<h2>Confirm your sign-in</h2><p>Hello {user_name},</p><p>Click the secure button below to finish signing in.</p><p><a class="sav-button" href="{verification_link}">Verify sign-in</a></p><p>This link expires in {expires_minutes} minutes and can only be used once.</p>';
        if ( isset( $raw['login_link_body'] ) && $old_login_link_body === trim( (string) $raw['login_link_body'] ) ) {
            $defaults = self::defaults();
            $raw['login_link_body'] = $defaults['login_link_body'];
        }

        // v1.9.1 uses one shared width for the Logo, Content and Footer cards.
        // Preserve the current content-card width when upgrading older installations.
        if ( ! array_key_exists( 'email_card_width', $raw ) ) {
            if ( array_key_exists( 'email_content_card_width', $raw ) ) {
                $raw['email_card_width'] = $raw['email_content_card_width'];
            } elseif ( array_key_exists( 'email_logo_card_width', $raw ) ) {
                $raw['email_card_width'] = $raw['email_logo_card_width'];
            } elseif ( array_key_exists( 'email_footer_card_width', $raw ) ) {
                $raw['email_card_width'] = $raw['email_footer_card_width'];
            }
        }

        // Preserve existing form colors when upgrading to the expanded Form Designer controls.
        foreach ( array( 'reg', 'login' ) as $form_prefix ) {
            if ( ! array_key_exists( $form_prefix . '_label_color', $raw ) && array_key_exists( $form_prefix . '_text', $raw ) ) {
                $raw[ $form_prefix . '_label_color' ] = $raw[ $form_prefix . '_text' ];
            }
            if ( ! array_key_exists( $form_prefix . '_field_text', $raw ) && array_key_exists( $form_prefix . '_text', $raw ) ) {
                $raw[ $form_prefix . '_field_text' ] = $raw[ $form_prefix . '_text' ];
            }
            if ( ! array_key_exists( $form_prefix . '_field_border_color', $raw ) && array_key_exists( $form_prefix . '_border', $raw ) ) {
                $raw[ $form_prefix . '_field_border_color' ] = $raw[ $form_prefix . '_border' ];
            }
            if ( ! array_key_exists( $form_prefix . '_button_background', $raw ) && array_key_exists( $form_prefix . '_primary', $raw ) ) {
                $raw[ $form_prefix . '_button_background' ] = $raw[ $form_prefix . '_primary' ];
            }
            if ( ! array_key_exists( $form_prefix . '_button_hover_background', $raw ) && array_key_exists( $form_prefix . '_primary', $raw ) ) {
                $raw[ $form_prefix . '_button_hover_background' ] = $raw[ $form_prefix . '_primary' ];
            }
        }

        // Expand legacy one-value spacing/radius settings into the new per-side controls.
        $box_migrations = array(
            'email_button_radius' => array( 'email_button_radius_top_left', 'email_button_radius_top_right', 'email_button_radius_bottom_right', 'email_button_radius_bottom_left' ),
            'reg_radius' => array( 'reg_radius_top_left', 'reg_radius_top_right', 'reg_radius_bottom_right', 'reg_radius_bottom_left' ),
            'reg_button_radius' => array( 'reg_button_radius_top_left', 'reg_button_radius_top_right', 'reg_button_radius_bottom_right', 'reg_button_radius_bottom_left' ),
            'login_radius' => array( 'login_radius_top_left', 'login_radius_top_right', 'login_radius_bottom_right', 'login_radius_bottom_left' ),
            'login_button_radius' => array( 'login_button_radius_top_left', 'login_button_radius_top_right', 'login_button_radius_bottom_right', 'login_button_radius_bottom_left' ),
        );
        foreach ( array( 'email_logo_card', 'email_content_card', 'email_footer_card' ) as $card_prefix ) {
            $box_migrations[ $card_prefix . '_padding' ] = array( $card_prefix . '_padding_top', $card_prefix . '_padding_right', $card_prefix . '_padding_bottom', $card_prefix . '_padding_left' );
            $box_migrations[ $card_prefix . '_radius' ] = array( $card_prefix . '_radius_top_left', $card_prefix . '_radius_top_right', $card_prefix . '_radius_bottom_right', $card_prefix . '_radius_bottom_left' );
        }
        foreach ( $box_migrations as $legacy_key => $expanded_keys ) {
            if ( array_key_exists( $legacy_key, $raw ) ) {
                foreach ( $expanded_keys as $expanded_key ) {
                    if ( ! array_key_exists( $expanded_key, $raw ) ) {
                        $raw[ $expanded_key ] = $raw[ $legacy_key ];
                    }
                }
            }
        }

        // reCAPTCHA v2 was removed in v1.9.32. Older installations that had
        // the v2 provider selected fall back to None while their Google keys stay stored.
        if ( isset( $raw['captcha_provider'] ) && 'recaptcha' === sanitize_key( (string) $raw['captcha_provider'] ) ) {
            $raw['captcha_provider'] = 'none';
        }

        // Preserve existing role-redirect behavior when upgrading from versions
        // before the explicit enable/disable switch was introduced.
        if ( ! array_key_exists( 'login_role_redirects_enabled', $raw ) ) {
            $raw['login_role_redirects_enabled'] = ! empty( $raw['login_role_redirects'] ) ? 1 : 0;
        }

        // v1.9.66 moves email delivery switches out of General and into each
        // individual email template. Carry the four historical notification
        // choices forward so an upgrade never changes which optional emails send.
        $email_active_migrations = array(
            'email_registration_active'       => array( 'legacy' => 'user_registration_email', 'default' => 1 ),
            'email_login_active'              => array( 'legacy' => 'user_login_email', 'default' => 0 ),
            'email_admin_registration_active' => array( 'legacy' => 'admin_registration_notify', 'default' => 1 ),
            'email_admin_login_active'        => array( 'legacy' => 'admin_login_notify', 'default' => 1 ),
        );
        foreach ( $email_active_migrations as $new_key => $migration ) {
            if ( ! array_key_exists( $new_key, $raw ) ) {
                $raw[ $new_key ] = array_key_exists( $migration['legacy'], $raw )
                    ? ( ! empty( $raw[ $migration['legacy'] ] ) ? 1 : 0 )
                    : $migration['default'];
            }
        }
        foreach ( array(
            'email_registration_otp_active',
            'email_registration_link_active',
            'email_otp_active',
            'email_login_link_active',
            'email_reset_active',
            'email_change_confirm_active',
            'email_change_requested_active',
            'email_change_completed_active',
            'email_password_changed_active',
            'email_account_deleted_user_active',
            'email_account_deleted_admin_active'
        ) as $email_active_key ) {
            if ( ! array_key_exists( $email_active_key, $raw ) ) {
                $raw[ $email_active_key ] = isset( self::defaults()[ $email_active_key ] ) ? self::defaults()[ $email_active_key ] : 0;
            }
        }

        // v1.9.90 adds a selectable unit for Account max width. Existing Account
        // designs used pixels, so preserve that behavior on upgrade while new/reset
        // installations use the cleaner 100% default.
        if ( array_key_exists( 'account_max_width', $raw ) && ! array_key_exists( 'account_max_width_unit', $raw ) ) {
            $raw['account_max_width_unit'] = 'px';
        }

        // v1.9.92 replaces the old Login Username on/off switch with an explicit
        // identity mode. Derive it when reading pre-upgrade settings too so the
        // front end behaves correctly even before the migration flag is written.
        if ( ! array_key_exists( 'login_identity', $raw ) ) {
            $raw['login_identity'] = ! empty( $raw['login_show_username'] ) ? 'username_email' : 'email';
        }

        // v1.9.141 replaces the overlapping Registration/Login verification
        // switches with one primary authentication choice and one optional
        // registration-only verification choice. Derive the new values for
        // existing installations without changing their passwordless method.
        if ( ! array_key_exists( 'primary_authentication', $raw ) ) {
            $legacy_passwordless_method = ! empty( $raw['passwordless_enabled'] ) && isset( $raw['passwordless_method'] )
                ? sanitize_key( (string) $raw['passwordless_method'] )
                : '';
            $raw['primary_authentication'] = 'code' === $legacy_passwordless_method
                ? 'email_otp'
                : ( 'link' === $legacy_passwordless_method ? 'magic_link' : 'password' );
        }
        if ( ! array_key_exists( 'registration_verification_method', $raw ) ) {
            $raw['registration_verification_method'] = ! empty( $raw['registration_verification_sms'] )
                ? 'sms_otp'
                : ( ! empty( $raw['registration_verification_link'] )
                ? 'magic_link'
                : ( ! empty( $raw['registration_verification'] ) ? 'email_otp' : 'none' ) );
        }
        $legacy_primary = isset( $raw['primary_authentication'] ) ? sanitize_key( (string) $raw['primary_authentication'] ) : 'password';
        if ( ! array_key_exists( 'signin_password_enabled', $raw ) ) {
            $raw['signin_password_enabled'] = 'password' === $legacy_primary ? 1 : 0;
        }
        if ( ! array_key_exists( 'signin_email_code_enabled', $raw ) ) {
            $raw['signin_email_code_enabled'] = 'email_otp' === $legacy_primary ? 1 : 0;
        }
        if ( ! array_key_exists( 'signin_magic_link_enabled', $raw ) ) {
            $raw['signin_magic_link_enabled'] = 'magic_link' === $legacy_primary ? 1 : 0;
        }
        if ( ! array_key_exists( 'signin_sms_enabled', $raw ) ) {
            $raw['signin_sms_enabled'] = 'sms_otp' === $legacy_primary ? 1 : 0;
        }
        if ( ! array_key_exists( 'default_signin_method', $raw ) ) {
            $raw['default_signin_method'] = 'email_otp' === $legacy_primary ? 'email_code' : ( 'magic_link' === $legacy_primary ? 'magic_link' : 'password' );
        }
        if ( ! array_key_exists( 'registration_method', $raw ) ) {
            $legacy_registration_default = isset( $raw['default_signin_method'] ) ? sanitize_key( (string) $raw['default_signin_method'] ) : 'password';
            $raw['registration_method'] = empty( $raw['signin_password_enabled'] )
                ? ( 'magic_link' === $legacy_registration_default ? 'magic_link' : 'email_code' )
                : 'password';
        }

        $settings = wp_parse_args( $raw, self::defaults() );

        // The public chooser opens on page load. Saved legacy values remain portable.
        $settings['login_alternate_methods_display'] = 'open';
        $settings['login_alternate_methods_per_row'] = self::sanitize_alternate_methods_per_row( $settings['login_alternate_methods_per_row'] );
        $settings['login_alternate_methods_label'] = self::sanitize_alternate_methods_label( $settings['login_alternate_methods_label'] );

        // Pro features are runtime-gated, not just visually disabled. Keep the
        // saved values intact so they return after reactivation, but expose safe
        // Free-tier values to both keyed reads and callers that request the full
        // effective settings array.
        // Avoid checking the license while reading license_key itself because
        // The commercial license key is read only by the optional Pro add-on.
        if ( 'license_key' !== $key && class_exists( 'HMDIA_Registration_Features' ) && ! HMDIA_Registration_Features::pro_enabled() ) {
            foreach ( array(
                'user_login_email', 'admin_login_notify',
                'email_login_active', 'email_admin_login_active',
                'passwordless_enabled', 'login_verification', 'login_verification_link',
                'signin_sms_enabled',
                'passkey_passwordless_enabled',
                'security_alert_enabled',
                'admin_session_duration', 'user_session_duration', 'session_expiry_warning_enabled',
                'two_factor_passkey_enabled', 'two_factor_sms_enabled'
            ) as $pro_flag ) {
                $settings[ $pro_flag ] = 0;
            }
            if ( ! HMDIA_Registration_Features::available( 'email-two-factor' ) ) {
                $settings['two_factor_email_enabled'] = 0;
            }
            if ( ! HMDIA_Registration_Features::available( 'authenticator-two-factor' ) ) {
                $settings['two_factor_totp_enabled'] = 0;
            }
            $settings['security_alert_email'] = '';
            // Earlier Core versions stored Pro defaults even on sites that never enabled link sign-in.
            if ( empty( $settings['signin_magic_link_free_configured'] ) && ! array_key_exists( 'signin_magic_link_enabled', $preview_overrides ) ) {
                $settings['signin_magic_link_enabled'] = 0;
            }
            // Before Email OTP was available in Core, its saved default could be
            // enabled while the Free sign-in form supported only passwords.
            if ( empty( $settings['signin_email_code_free_configured'] ) && ! array_key_exists( 'signin_email_code_enabled', $preview_overrides ) ) {
                $settings['signin_password_enabled']   = 1;
                $settings['signin_email_code_enabled'] = 0;
                $settings['default_signin_method']     = 'password';
            }
            $settings['primary_authentication']    = 'password';
            if ( isset( $settings['registration_method'] ) && 'password' !== sanitize_key( (string) $settings['registration_method'] ) ) {
                $settings['registration_method'] = 'password';
            }
            $settings['registration_verification_sms'] = 0;

        }

        $registration_method = isset( $settings['registration_method'] ) ? sanitize_key( (string) $settings['registration_method'] ) : 'password';
        if ( ! in_array( $registration_method, array( 'password', 'email_code', 'magic_link', 'sms_code' ), true ) ) {
            $registration_method = 'password';
        }

        $registration_verification_method = isset( $settings['registration_verification_method'] ) ? sanitize_key( (string) $settings['registration_verification_method'] ) : 'none';

        // Registration verification follows only the selected account-creation model.
        // Sign-in methods are normalized separately and are no longer changed by it.
        if ( 'password' === $registration_method ) {
            if ( ! in_array( $registration_verification_method, array( 'none', 'email_otp', 'magic_link' ), true ) ) {
                $registration_verification_method = 'none';
            }
        } elseif ( 'sms_code' === $registration_method ) {
            $registration_verification_method = 'sms_otp';
        } else {
            $registration_verification_method = 'magic_link' === $registration_method ? 'magic_link' : 'email_otp';
        }

        $signin_policy = self::normalize_signin_policy(
            ! empty( $settings['signin_password_enabled'] ),
            ! empty( $settings['signin_email_code_enabled'] ),
            ! empty( $settings['signin_magic_link_enabled'] ),
            ! empty( $settings['signin_sms_enabled'] ),
            isset( $settings['default_signin_method'] ) ? $settings['default_signin_method'] : 'password',
            self::current_primary_passkey_available()
        );
        foreach ( $signin_policy as $signin_key => $signin_value ) {
            $settings[ $signin_key ] = $signin_value;
        }
        $default_signin_method = $settings['default_signin_method'];
        $settings['passkey_passwordless_enabled'] = 0;
        $settings['primary_authentication'] = 'sms_code' === $default_signin_method
            ? 'sms_otp'
            : ( 'email_code' === $default_signin_method ? 'email_otp' : ( 'magic_link' === $default_signin_method ? 'magic_link' : 'password' ) );
        $settings['passwordless_enabled'] = empty( $settings['signin_password_enabled'] ) ? 1 : 0;
        $settings['passwordless_method']  = ! empty( $settings['passwordless_enabled'] )
            ? ( 'sms_code' === $default_signin_method ? 'sms' : ( 'magic_link' === $default_signin_method ? 'link' : 'code' ) )
            : '';
        $settings['login_verification']      = ! empty( $settings['signin_email_code_enabled'] ) ? 1 : 0;
        $settings['login_verification_link'] = ! empty( $settings['signin_magic_link_enabled'] ) ? 1 : 0;
        $settings['registration_method']     = $registration_method;
        $settings['registration_verification_method'] = $registration_verification_method;
        $settings['registration_verification']      = 'email_otp' === $registration_verification_method ? 1 : 0;
        $settings['registration_verification_link'] = 'magic_link' === $registration_verification_method ? 1 : 0;
        $settings['registration_verification_sms']  = 'sms_otp' === $registration_verification_method ? 1 : 0;

        // Required Registration credential fields follow the Registration model. Login settings remain independent.
        // Optional profile fields may still be customized later in Forms → Registration.
        if ( 'password' === $registration_method ) {
            $settings['reg_show_email']    = 1;
            $settings['reg_show_password'] = 1;
        } elseif ( 'sms_code' === $registration_method ) {
            $settings['reg_show_email']            = 0;
            $settings['reg_show_password']         = 0;
            $settings['reg_show_password_confirm'] = 0;
            $settings['reg_show_phone']            = 1;
            $settings['reg_required_icon_phone']   = 1;
        } else {
            $settings['reg_show_email']            = 1;
            $settings['reg_show_password']         = 0;
            $settings['reg_show_password_confirm'] = 0;
        }

        // Code and link are alternative registration verification methods.
        if ( ! empty( $settings['registration_verification'] ) && ! empty( $settings['registration_verification_link'] ) ) {
            $settings['registration_verification'] = 0;
        }

        if ( empty( $settings['reg_show_password'] ) ) {
            $settings['reg_show_password_confirm'] = 0;
        }
        if ( empty( $settings['login_show_password'] ) ) {
            $settings['login_show_lost_password'] = 0;
        }
        $settings['login_show_password_confirm'] = 0;
        $settings['email_otp_active'] = ! empty( $settings['login_verification'] ) || ( ! empty( $settings['two_factor_enabled'] ) && ! empty( $settings['two_factor_email_enabled'] ) ) ? 1 : 0;

        // Verification emails are structural dependencies of their matching
        // verification methods. Keep their effective delivery state synchronized
        // on every read as well as on save, so Passwordless method changes can
        // never leave a stale Active/Inactive state behind.
        $settings['email_registration_otp_active']  = ! empty( $settings['registration_verification'] ) ? 1 : 0;
        $settings['email_registration_link_active'] = ! empty( $settings['registration_verification_link'] ) ? 1 : 0;
        $settings['email_otp_active']               = ! empty( $settings['login_verification'] ) || ( ! empty( $settings['two_factor_enabled'] ) && ! empty( $settings['two_factor_email_enabled'] ) ) ? 1 : 0;
        $settings['email_login_link_active']        = ! empty( $settings['login_verification_link'] ) ? 1 : 0;

        // Keep the stock Registration submit copy synchronized with the selected
        // passwordless method. A genuine custom label is preserved unchanged.
        $registration_button = isset( $settings['reg_passwordless_button'] ) ? trim( (string) $settings['reg_passwordless_button'] ) : '';
        if ( in_array( $registration_button, array( 'Send Email OTP', 'Send SMS OTP', 'Send email code', 'Send SMS code', 'Send Magic Link' ), true ) ) {
            if ( 'sms_code' === $registration_method ) {
                $settings['reg_passwordless_button'] = 'Send SMS OTP';
            } elseif ( 'magic_link' === $registration_method ) {
                $settings['reg_passwordless_button'] = 'Send Magic Link';
            } elseif ( 'email_code' === $registration_method ) {
                $settings['reg_passwordless_button'] = 'Send Email OTP';
            }
        }

        $settings['security_alert_enabled'] = 0;
        $result = null === $key ? $settings : ( isset( $settings[ $key ] ) ? $settings[ $key ] : null );
        if ( empty( $preview_overrides ) ) {
            self::$value_cache[ $cache_key ] = $result;
            if ( null !== $key && 'license_key' !== $key ) {
                self::$value_cache['__effective_all'] = $settings;
            }
        }
        return $result;
    }

    /**
     * Return the administrator-selected front-end authentication page URL.
     * The page may be published or still a draft while the site is being built.
     */
    public static function auth_page_url( $type ) {
        $map = array(
            'login'          => 'login_page_id',
            'registration'   => 'registration_page_id',
            'password_reset' => 'password_reset_page_id',
            'account'        => 'account_page_id',
        );
        $type = sanitize_key( (string) $type );
        if ( ! isset( $map[ $type ] ) ) {
            return '';
        }
        $page_id = absint( self::get( $map[ $type ] ) );
        if ( ! $page_id || 'page' !== get_post_type( $page_id ) || 'trash' === get_post_status( $page_id ) ) {
            return '';
        }
        $url = HMDIA_Registration_Multilingual::page_url( $page_id );
        return $url ? $url : '';
    }

    public static function resolve_redirect_destination( $type, $page_id, $external_url, $requested = '' ) {
        $type = sanitize_key( (string) $type );
        if ( 'dashboard' === $type ) {
            return admin_url();
        }
        if ( 'internal' === $type ) {
            $page_id = absint( $page_id );
            if ( $page_id && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id ) ) {
                $url = HMDIA_Registration_Multilingual::page_url( $page_id );
                return $url ? $url : '';
            }
            return '';
        }
        if ( 'external' === $type ) {
            $external_url = esc_url_raw( trim( (string) $external_url ), array( 'http', 'https' ) );
            $scheme = $external_url ? strtolower( (string) wp_parse_url( $external_url, PHP_URL_SCHEME ) ) : '';
            return in_array( $scheme, array( 'http', 'https' ), true ) ? $external_url : '';
        }
        return '';
    }

    /**
     * Resolve the optional popup-only post-login destination.
     *
     * `handled=false` deliberately hands control back to the unchanged global
     * sign-in resolver. Invalid/corrupt settings use the same fail-safe path.
     */
    public static function popup_login_redirect_result( $origin = '' ) {
        $settings = self::get();
        $type = isset( $settings['woo_popup_login_redirect_type'] )
            ? sanitize_key( (string) $settings['woo_popup_login_redirect_type'] )
            : 'global';
        if ( ! in_array( $type, array( 'global', 'reload', 'none', 'previous', 'dashboard', 'internal', 'external' ), true ) || 'global' === $type ) {
            return array( 'handled' => false, 'stay' => false, 'url' => '' );
        }
        if ( in_array( $type, array( 'none', 'previous' ), true ) ) {
            return array( 'handled' => true, 'stay' => true, 'url' => '' );
        }
        if ( 'reload' === $type ) {
            $url = wp_validate_redirect( $origin, '' );
            $source = $url ? wp_parse_url( $url ) : false;
            $site = wp_parse_url( home_url( '/' ) );
            if ( empty( $source['host'] ) || empty( $site['host'] ) || 0 !== strcasecmp( $source['host'], $site['host'] )
                || ( $source['scheme'] ?? '' ) !== ( $site['scheme'] ?? '' ) || ( $source['port'] ?? 0 ) !== ( $site['port'] ?? 0 )
                || isset( $source['user'] ) || isset( $source['pass'] ) ) {
                return array( 'handled' => false, 'stay' => false, 'url' => '' );
            }
            return array( 'handled' => true, 'stay' => false, 'url' => $url );
        }
        $url = self::resolve_redirect_destination(
            $type,
            isset( $settings['woo_popup_login_redirect_page_id'] ) ? $settings['woo_popup_login_redirect_page_id'] : 0,
            isset( $settings['woo_popup_login_redirect_url'] ) ? $settings['woo_popup_login_redirect_url'] : ''
        );
        if ( ! $url ) {
            return array( 'handled' => false, 'stay' => false, 'url' => '' );
        }
        foreach ( array( 'login', 'registration', 'password_reset' ) as $auth_page ) {
            $auth_url = self::auth_page_url( $auth_page );
            if ( $auth_url && untrailingslashit( $auth_url ) === untrailingslashit( $url ) ) {
                return array( 'handled' => false, 'stay' => false, 'url' => '' );
            }
        }
        return array( 'handled' => true, 'stay' => false, 'url' => $url );
    }

    /**
     * Resolve a saved redirect destination into a usable URL. A blank result
     * means WordPress or the calling authentication flow should keep its normal
     * destination.
     */
    public static function redirect_destination_url( $key, $requested = '' ) {
        $allowed = array( 'redirect_after_registration', 'redirect_after_login', 'redirect_after_logout' );
        $key = sanitize_key( (string) $key );
        if ( ! in_array( $key, $allowed, true ) ) {
            return '';
        }
        if ( 'redirect_after_login' === $key
            && $requested
            && class_exists( 'HMDIA_Registration_Access_Control' )
            && HMDIA_Registration_Access_Control::should_preserve_requested_url( $requested ) ) {
            return wp_validate_redirect( (string) $requested, '' );
        }
        $settings = self::get();
        $type = isset( $settings[ $key . '_type' ] ) ? $settings[ $key . '_type' ] : ( ! empty( $settings[ $key ] ) ? 'external' : 'none' );
        return self::resolve_redirect_destination(
            $type,
            isset( $settings[ $key . '_page_id' ] ) ? $settings[ $key . '_page_id' ] : 0,
            isset( $settings[ $key ] ) ? $settings[ $key ] : '',
            $requested
        );
    }

    /**
     * Administrators preserve a safe requested destination or use the native
     * WordPress Dashboard when no role-specific destination takes priority.
     */
    public static function administrator_login_redirect( WP_User $user, $requested = '' ) {
        $roles = array_map( 'sanitize_key', (array) $user->roles );
        if ( ! in_array( 'administrator', $roles, true ) ) {
            return '';
        }
        $requested = $requested ? wp_validate_redirect( (string) $requested, '' ) : '';
        if ( $requested ) {
            return $requested;
        }

        // A deliberately configured global After sign-in destination applies to
        // administrators too. Defer here so the normal redirect resolver can use
        // that choice; keep Dashboard as the safe administrator fallback only
        // when no global destination is configured.
        return self::redirect_destination_url( 'redirect_after_login' ) ? '' : admin_url();
    }

    public static function role_redirect_destination_url( WP_User $user, $requested = '' ) {
        return (string) apply_filters( 'hmdia_role_redirect_destination', '', $user, $requested );
    }

    public static function registration_role_redirect_destination_url( WP_User $user, $requested = '' ) {
        return (string) apply_filters( 'hmdia_registration_role_redirect_destination', '', $user, $requested );
    }

    public static function external_redirect_hosts() {
        $settings = self::get_saved();
        $hosts = array();
        foreach ( array( 'redirect_after_registration', 'redirect_after_login', 'redirect_after_logout' ) as $key ) {
            if ( 'external' !== sanitize_key( isset( $settings[ $key . '_type' ] ) ? (string) $settings[ $key . '_type' ] : '' ) ) {
                continue;
            }
            $host = wp_parse_url( isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '', PHP_URL_HOST );
            if ( $host ) {
                $hosts[] = strtolower( (string) $host );
            }
        }
        if ( 'external' === sanitize_key( isset( $settings['woo_popup_login_redirect_type'] ) ? (string) $settings['woo_popup_login_redirect_type'] : '' ) ) {
            $popup_host = wp_parse_url( isset( $settings['woo_popup_login_redirect_url'] ) ? (string) $settings['woo_popup_login_redirect_url'] : '', PHP_URL_HOST );
            if ( $popup_host ) {
                $hosts[] = strtolower( (string) $popup_host );
            }
        }
        $hosts = array_values( array_unique( array_filter( $hosts ) ) );
        return (array) apply_filters( 'hmdia_external_redirect_hosts', $hosts, $settings );
    }

    /**
     * Add a direct Settings shortcut on the WordPress Plugins screen.
     *
     * @param array $links Existing plugin action links.
     * @return array
     */
    public function plugin_action_links( $links ) {
        $links[] = sprintf(
            '<a href="%1$s">%2$s</a>',
            esc_url( admin_url( 'admin.php?page=hmdia-registration-settings' ) ),
            esc_html__( 'Settings', 'hmdia-login-registration' )
        );

        return $links;
    }

    /** Register the current dashboard route; legacy parents are mapped separately. */
    public function menu() {
        $slug = 'hmdia-registration-settings';
        $page_title = __( 'HMDIA Login & Registration – Passkeys, Magic Link, Email OTP & Email Customization', 'hmdia-login-registration' );
        add_menu_page(
            $page_title,
            __( 'HMDIA', 'hmdia-login-registration' ),
            'manage_options',
            $slug,
            array( $this, 'page' ),
            HMDIA_REGISTRATION_URL . 'assets/images/hmdia-wizard-logo.png',
            58
        );
        // The sidebar links use the existing settings screen and its tab fragments.
        $sections = array(
            'general' => __( 'General', 'hmdia-login-registration' ),
            'forms'   => __( 'Forms', 'hmdia-login-registration' ),
            'emails'  => __( 'Emails', 'hmdia-login-registration' ),
            'users'   => __( 'Users', 'hmdia-login-registration' ),
            'tools'   => __( 'Tools', 'hmdia-login-registration' ),
        );
        foreach ( $sections as $section => $label ) {
            $destination = 'general' === $section ? $slug : 'admin.php?page=' . $slug . '#' . $section;
            add_submenu_page( $slug, $page_title, $label, 'manage_options', $destination );
        }
        $this->register_setup_wizard_page();
    }

    public function render_media_picker_config() {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) {
            return;
        }

        // The footer registry includes handles WordPress already printed in bundles.
        ?>
        <div hidden data-hmdia-media-picker-config
            data-nonce="<?php echo esc_attr( wp_create_nonce( 'hmdia_registration_load_media_picker' ) ); ?>"
            data-scripts="<?php echo esc_attr( implode( ',', wp_scripts()->done ) ); ?>"
            data-styles="<?php echo esc_attr( implode( ',', wp_styles()->done ) ); ?>"
            data-loading="<?php esc_attr_e( 'Loading Media Library…', 'hmdia-login-registration' ); ?>"
            data-error="<?php esc_attr_e( 'The Media Library could not be loaded. Please try again.', 'hmdia-login-registration' ); ?>"></div>
        <?php
    }

    public function load_media_picker() {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ||
            ! check_ajax_referer( 'hmdia_registration_load_media_picker', '_ajax_nonce', false ) ) {
            wp_send_json_error( null, 403 );
        }

        $scripts = wp_scripts();
        $styles = wp_styles();
        $script_queue = $scripts->queue;
        $style_queue = $styles->queue;
        set_current_screen( 'toplevel_page_hmdia-registration-settings' );
        wp_enqueue_media();

        // Include the registered media assets and additions made by media enqueue hooks.
        $media_scripts = array_merge( array( 'media-editor', 'media-audiovideo', 'mce-view' ), array_diff( $scripts->queue, $script_queue ) );
        $media_styles = array_merge( array( 'media-views', 'imgareaselect' ), array_diff( $styles->queue, $style_queue ) );
        $loaded_scripts = isset( $_POST['scripts'] ) && is_string( $_POST['scripts'] ) ? sanitize_text_field( wp_unslash( $_POST['scripts'] ) ) : '';
        $loaded_styles = isset( $_POST['styles'] ) && is_string( $_POST['styles'] ) ? sanitize_text_field( wp_unslash( $_POST['styles'] ) ) : '';
        $scripts->done = array_merge( $scripts->done, wp_parse_list( $loaded_scripts ) );
        $styles->done = array_merge( $styles->done, wp_parse_list( $loaded_styles ) );

        ob_start();
        $styles->do_items( $media_styles );
        wp_print_media_templates();
        $scripts->do_items( $media_scripts );
        wp_send_json_success( array( 'markup' => ob_get_clean() ) );
    }

    private function render_dashboard_editor( $content, $editor_id, $settings ) {
        $priority = has_action( 'media_buttons', 'media_buttons' );
        if ( false === $priority ) {
            wp_editor( $content, $editor_id, $settings );
            return;
        }

        remove_action( 'media_buttons', 'media_buttons', $priority );
        add_action( 'media_buttons', array( $this, 'render_deferred_media_button' ), $priority );
        try {
            wp_editor( $content, $editor_id, $settings );
        } finally {
            remove_action( 'media_buttons', array( $this, 'render_deferred_media_button' ), $priority );
            add_action( 'media_buttons', 'media_buttons', $priority );
        }
    }

    public function render_deferred_media_button( $editor_id ) {
        static $first = true;
        ?>
        <button type="button"<?php if ( $first ) : ?> id="insert-media-button"<?php endif; ?> class="button insert-media add_media" data-editor="<?php echo esc_attr( $editor_id ); ?>" data-hmdia-media-picker aria-haspopup="dialog" aria-controls="wp-media-modal"><span class="wp-media-buttons-icon" aria-hidden="true"></span> <?php esc_html_e( 'Add Media' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress provides this label. ?></button>
        <span role="status" data-hmdia-media-picker-status></span>
        <?php
        $first = false;

        // Preserve the legacy extension point exposed by the standard editor button.
        $legacy_buttons = apply_filters_deprecated( 'media_buttons_context', array( '' ), '3.5.0', 'media_buttons' );
        if ( $legacy_buttons ) {
            if ( 0 === stripos( trim( $legacy_buttons ), '</a>' ) ) {
                $legacy_buttons .= '</a>';
            }
            echo $legacy_buttons; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Same trusted extension markup as WordPress media_buttons().
        }
    }

    public function assets( $hook ) {
        if ( current_user_can( 'manage_options' ) ) {
            wp_add_inline_style( 'admin-menu', '#adminmenu #toplevel_page_hmdia-registration-settings > a .wp-menu-image img { box-sizing: content-box; width: 20px; height: 20px; padding: 7px 0 0; opacity: 1; filter: none; }' );
        }
        HMDIA_Registration_Form_Builder_Admin::enqueue_navigation_for_screen( $hook );
        if ( 'toplevel_page_hmdia-registration-settings' !== $hook ) {
            return;
        }
        // One non-secret UI identifier isolates remembered navigation across
        // sites, administrators and fresh installations. Existing installations
        // may migrate their legacy browser selections once per browser session.
        $view_state = get_option( 'hmdia_registration_admin_view_state', false );
        if ( false === $view_state && current_user_can( 'manage_options' ) ) {
            add_option( 'hmdia_registration_admin_view_state', array( 'id' => wp_generate_uuid4(), 'legacy' => true ), '', false );
            $view_state = get_option( 'hmdia_registration_admin_view_state', false );
        }
        if ( ! is_array( $view_state ) || ! isset( $view_state['id'] ) || ! is_string( $view_state['id'] ) || ! preg_match( '/\A[a-f0-9-]{36}\z/D', $view_state['id'] ) ) {
            $view_state = array( 'id' => wp_generate_uuid4(), 'legacy' => false );
            if ( current_user_can( 'manage_options' ) ) {
                update_option( 'hmdia_registration_admin_view_state', $view_state, false );
            }
        }
        $admin_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/admin.css' ), 0, 12 );
        $components_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/admin-components.css' ), 0, 12 );
        $admin_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/admin.js' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-admin', HMDIA_REGISTRATION_URL . 'assets/css/admin.css', array( 'dashicons' ), $admin_css_version );
        $fields_admin_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/registration-fields-admin.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-registration-fields-admin', HMDIA_REGISTRATION_URL . 'assets/css/registration-fields-admin.css', array( 'hmdia-registration-admin' ), $fields_admin_css_version );
        $fields_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/registration-fields.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-registration-fields-preview', HMDIA_REGISTRATION_URL . 'assets/css/registration-fields.css', array( 'hmdia-registration-registration-fields-admin' ), $fields_css_version );
        // Reuse the real front-end Account stylesheet in the designer preview so
        // the preview and live Account page share the same component classes.
        $account_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/account.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-account-admin-preview', HMDIA_REGISTRATION_URL . 'assets/css/account.css', array( 'hmdia-registration-admin' ), $account_css_version );
        // Keep high-churn Authentication and shared component refinements out of
        // the core admin stylesheet so future UI work does not keep growing one
        // monolithic override file. Components load last because they intentionally
        // refine Registration-field and Account-preview styles.
        $authentication_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/admin-authentication.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-admin-authentication', HMDIA_REGISTRATION_URL . 'assets/css/admin-authentication.css', array( 'hmdia-registration-admin' ), $authentication_css_version );
        wp_enqueue_style( 'hmdia-registration-admin-components', HMDIA_REGISTRATION_URL . 'assets/css/admin-components.css', array( 'hmdia-registration-admin-authentication', 'hmdia-registration-registration-fields-admin', 'hmdia-registration-account-admin-preview' ), $components_css_version );
        $contact_admin_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/contact-form-admin.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-contact-form-admin', HMDIA_REGISTRATION_URL . 'assets/css/contact-form-admin.css', array( 'hmdia-registration-admin-components' ), $contact_admin_css_version );
        HMDIA_Registration_Form_Builder_Admin::enqueue_editor_controls( 'hmdia-registration-contact-form-admin' );
        wp_enqueue_style( 'hmdia-registration-contact-form-preview', HMDIA_REGISTRATION_URL . 'assets/css/contact-form.css', array( 'hmdia-registration-contact-form-admin' ), HMDIA_Registration_Contact_Form::style_version() );
        $settings_save_bar_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/settings-save-bar.css' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-settings-save-bar', HMDIA_REGISTRATION_URL . 'assets/css/settings-save-bar.css', array( 'hmdia-registration-contact-form-preview' ), $settings_save_bar_css_version );
        // Run in the document head, before the default settings panels can paint.
        wp_enqueue_script( 'hmdia-registration-settings-view', HMDIA_REGISTRATION_URL . 'assets/js/settings-view.js', array(), HMDIA_REGISTRATION_VERSION, false );
        if ( function_exists( 'wp_enqueue_editor' ) ) {
            wp_enqueue_editor();
        }
        hmdia_registration_enqueue_browser_compat();
        HMDIA_Field_Rules::assets( true );
        HMDIA_Registration_Contact_Form::enqueue_multiselect_assets();
        hmdia_registration_enqueue_date_picker();
        $fields_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/registration-fields.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-registration-fields', HMDIA_REGISTRATION_URL . 'assets/js/registration-fields.js', array( 'hmdia-registration-browser-compat' ), $fields_js_version, true );
        $sav_admin_dependencies = array( 'hmdia-registration-browser-compat', 'hmdia-registration-contact-multiselect', 'hmdia-registration-registration-fields', 'hmdia-registration-date-picker' );
        wp_enqueue_script( 'hmdia-registration-settings-save-bar', HMDIA_REGISTRATION_URL . 'assets/js/settings-save-bar.js', array( 'hmdia-registration-browser-compat' ), HMDIA_REGISTRATION_VERSION, true );
        $sav_admin_dependencies[] = hmdia_registration_turnstile_layout_handle();
        $sav_admin_dependencies[] = 'hmdia-registration-settings-save-bar';
        $sav_admin_dependencies[] = 'hmdia-registration-settings-view';
        $builder_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/builder-inserter.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-builder-inserter', HMDIA_REGISTRATION_URL . 'assets/js/builder-inserter.js', array(), $builder_js_version, true );
        $sav_admin_dependencies[] = 'hmdia-registration-builder-inserter';
        HMDIA_Registration_Contact_Table::enqueue();
        $sav_admin_dependencies[] = HMDIA_Registration_Contact_Table::SCRIPT;
        HMDIA_Registration_Form_Builder_Admin::register_content_editor();
        HMDIA_Registration_Form_Builder_Admin::register_color_picker();
        $sav_admin_dependencies[] = 'hmdia-registration-admin-color-picker';
        $sav_admin_dependencies[] = 'hmdia-registration-form-content-editor';
        wp_enqueue_script( 'hmdia-registration-admin', HMDIA_REGISTRATION_URL . 'assets/js/admin.js', $sav_admin_dependencies, $admin_js_version, true );
        wp_enqueue_script( 'hmdia-admin-registration-forms', HMDIA_REGISTRATION_URL . 'assets/js/admin-registration-forms.js', array( 'hmdia-registration-admin' ), HMDIA_REGISTRATION_VERSION, true );
        wp_enqueue_style( 'hmdia-admin-registration-forms', HMDIA_REGISTRATION_URL . 'assets/css/admin-registration-forms.css', array(), HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/admin-registration-forms.css' ), 0, 12 ) );
        $cache_notice_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/cache-notice.css' ), 0, 12 );
        $cache_notice_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/cache-notice.js' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-cache-notice', HMDIA_REGISTRATION_URL . 'assets/css/cache-notice.css', array( 'hmdia-registration-admin-components' ), $cache_notice_css_version );
        wp_enqueue_style( 'hmdia-registration-shortcode-preview', HMDIA_REGISTRATION_URL . 'assets/css/shortcode-preview-admin.css', array(), HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/shortcode-preview-admin.css' ), 0, 12 ) );
        wp_enqueue_script( 'hmdia-registration-shortcode-preview', HMDIA_REGISTRATION_URL . 'assets/js/shortcode-preview-admin.js', array( 'hmdia-registration-admin' ), HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/shortcode-preview-admin.js' ), 0, 12 ), true );
        wp_localize_script( 'hmdia-registration-shortcode-preview', 'HMDIA_Shortcode_Preview', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'sav_shortcode_preview' ), 'preview' => __( 'Preview', 'hmdia-login-registration' ), 'close' => __( 'Close preview', 'hmdia-login-registration' ), 'device' => __( 'Preview width', 'hmdia-login-registration' ), 'desktop' => __( 'Desktop', 'hmdia-login-registration' ), 'mobile' => __( 'Mobile', 'hmdia-login-registration' ), 'loading' => __( 'Loading preview…', 'hmdia-login-registration' ), 'error' => __( 'The preview could not be loaded. Please try again.', 'hmdia-login-registration' ) ) );
        wp_enqueue_script( 'hmdia-registration-cache-notice', HMDIA_REGISTRATION_URL . 'assets/js/cache-notice.js', array( 'hmdia-registration-admin' ), $cache_notice_js_version, true );
        $fields_admin_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/registration-fields-admin.js' ), 0, 12 );
        wp_enqueue_script( 'hmdia-registration-registration-fields-admin', apply_filters( 'hmdia_registration_builder_script', HMDIA_REGISTRATION_URL . 'assets/js/registration-fields-admin.js' ), array( 'hmdia-registration-admin' ), $fields_admin_js_version, true );
        HMDIA_Registration_Form_Builder_Admin::enqueue_field_removal( array( 'hmdia-registration-registration-fields-admin' ) );
        wp_enqueue_script( 'hmdia-registration-field-conditions-admin', HMDIA_REGISTRATION_URL . 'assets/js/field-conditions-admin.js', array( 'hmdia-registration-admin' ), HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/field-conditions-admin.js' ), 0, 12 ), true );
        wp_localize_script( 'hmdia-registration-field-conditions-admin', 'HMDIA_Field_Conditions_Admin', array( 'conditions' => __( 'Conditional fields', 'hmdia-login-registration' ), 'pro' => __( 'Available with HMDIA Pro', 'hmdia-login-registration' ) ) );
        $two_factor_usage = $this->two_factor_method_usage();
        if ( $two_factor_usage ) {
            $usage_css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/two-factor-usage-admin.css' ), 0, 12 );
            $usage_js_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/two-factor-usage-admin.js' ), 0, 12 );
            wp_enqueue_style( 'hmdia-registration-two-factor-usage-admin', HMDIA_REGISTRATION_URL . 'assets/css/two-factor-usage-admin.css', array( 'hmdia-registration-admin-components' ), $usage_css_version );
            wp_enqueue_script( 'hmdia-registration-two-factor-usage-admin', HMDIA_REGISTRATION_URL . 'assets/js/two-factor-usage-admin.js', array( 'hmdia-registration-admin' ), $usage_js_version, true );
            wp_localize_script( 'hmdia-registration-two-factor-usage-admin', 'HMDIA_Registration_TwoFactorUsage', array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( 'hmdia_2fa_method_usage' ),
                'methods' => $two_factor_usage['methods'],
                'usageUnavailable' => ! empty( $two_factor_usage['error'] ),
                'strings' => array(
                    /* translators: %d: Number of users with this two-factor authentication method active. */
                    'user' => __( '%d user', 'hmdia-login-registration' ),
                    /* translators: %d: Number of users with this two-factor authentication method active. */
                    'users' => __( '%d users', 'hmdia-login-registration' ),
                    /* translators: %d: Number of users who rely on this as their only usable two-factor authentication method. */
                    'lockedOne' => __( '%d user relies on this as their only usable 2FA method. They must set up another method before you can turn it off.', 'hmdia-login-registration' ),
                    /* translators: %d: Number of users who rely on this as their only usable two-factor authentication method. */
                    'lockedMany' => __( '%d users rely on this as their only usable 2FA method. They must set up another method before you can turn it off.', 'hmdia-login-registration' ),
                    'masterConfirmTitle' => __( 'Turn off two-factor authentication?', 'hmdia-login-registration' ),
                    'masterConfirmMessage' => __( 'Users have active two-factor authentication. Turning this off stops requiring their 2FA methods during sign-in. Their saved methods will be kept. Click Save changes to apply this change.', 'hmdia-login-registration' ),
                    'masterConfirmUnavailable' => __( 'User access could not be checked. Turning this off stops requiring any existing 2FA methods during sign-in. Saved methods will be kept. Click Save changes to apply this change.', 'hmdia-login-registration' ),
                    'masterConfirmCancel' => __( 'Keep enabled', 'hmdia-login-registration' ),
                    'masterConfirmOff' => __( 'Turn off 2FA', 'hmdia-login-registration' ),
                    'checking' => __( 'Checking user access…', 'hmdia-login-registration' ),
                    'error' => __( 'User access could not be checked. Please try again.', 'hmdia-login-registration' ),
                    'loading' => __( 'Loading users…', 'hmdia-login-registration' ),
                    'empty' => __( 'No users have activated this method.', 'hmdia-login-registration' ),
                    'noResults' => __( 'No users match your search.', 'hmdia-login-registration' ),
                    /* translators: %s: Name of the two-factor authentication method. */
                    'title' => __( '%s users', 'hmdia-login-registration' ),
                    'otherMethods' => __( 'Other enabled 2FA methods', 'hmdia-login-registration' ),
                    'none' => __( 'None', 'hmdia-login-registration' ),
                    'dependent' => __( 'Only usable 2FA method', 'hmdia-login-registration' ),
                    /* translators: 1: Current page number, 2: Total number of pages. */
                    'page' => __( 'Page %1$d of %2$d', 'hmdia-login-registration' ),
                ),
            ) );
        }
        wp_localize_script(
            'hmdia-registration-admin',
            'HMDIA_Registration_Admin',
            array(
                'viewState'    => array(
                    'scope' => hash( 'sha256', admin_url() . '|' . get_current_blog_id() . '|' . get_current_user_id() . '|' . $view_state['id'] ),
                    'migrateLegacy' => ! empty( $view_state['legacy'] ),
                ),
                'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
                'phoneExamples' => HMDIA_Registration_Field_Validation::phone_examples(),
                'upgradeUrl'   => HMDIA_Registration_Addons_Admin::purchase_url(),
                'nonce'        => wp_create_nonce( 'sav_email_preview' ),
                'previewDialogText' => array(
                    'title' => __( 'Preview', 'hmdia-login-registration' ),
                    'close' => __( 'Close preview', 'hmdia-login-registration' ),
                ),
                'pageStatusNonce' => wp_create_nonce( 'sav_check_page_status' ),
                'roleSettings' => array(
                    'defaultChoice' => self::WORDPRESS_DEFAULT_ROLE,
                    'siteRole'      => self::wordpress_default_role(),
                    'nonce'         => wp_create_nonce( 'hmdia_registration_default_role' ),
                ),
                'pageStatusCheck' => __( 'Check page status', 'hmdia-login-registration' ),
                'pageStatusChecking' => __( 'Checking…', 'hmdia-login-registration' ),
                'pageStatusError' => __( 'Page status could not be checked. Please try again.', 'hmdia-login-registration' ),
                'twoFactorMethodRequired' => __( 'Enable at least one 2FA method before saving.', 'hmdia-login-registration' ),
                'twoFactorRoleRequired'   => __( 'Select at least one role or choose “Optional for everyone”.', 'hmdia-login-registration' ),
                'pageStatusPasswordProtected' => __( 'Password protected', 'hmdia-login-registration' ),
                'pageNotConfigured' => __( 'Not configured', 'hmdia-login-registration' ),
                'pagesOptional' => __( 'You can add more pages later.', 'hmdia-login-registration' ),
                'pageCopied' => __( 'Copied', 'hmdia-login-registration' ),
                'pageCreating' => __( 'Creating…', 'hmdia-login-registration' ),
                'pageChoose' => __( 'Choose page', 'hmdia-login-registration' ),
                'pageChange' => __( 'Change', 'hmdia-login-registration' ),
                'pageReady' => __( 'Ready', 'hmdia-login-registration' ),
                'pageUnpublished' => __( 'Not published', 'hmdia-login-registration' ),
                'pageNoShortcode' => __( 'Missing shortcode', 'hmdia-login-registration' ),
                'pagesReady' => __( 'All HMDIA pages are ready.', 'hmdia-login-registration' ),
                'pagesWarning' => __( 'Some HMDIA pages still need attention.', 'hmdia-login-registration' ),
                'formPreviewNonce' => wp_create_nonce( 'sav_form_preview' ),
                'accountPreviewNonce' => wp_create_nonce( 'sav_account_preview' ),
                'accountRowText' => array(
                    /* translators: %s: Account navigation item label. */
                    'edit' => __( 'Edit %s', 'hmdia-login-registration' ),
                    /* translators: %s: Account navigation item label. */
                    'done' => __( 'Done editing %s', 'hmdia-login-registration' ),
                    /* translators: %s: Account navigation item label. */
                    'active' => __( 'Active: %s', 'hmdia-login-registration' ),
                    'untitled' => __( 'Untitled', 'hmdia-login-registration' ),
                ),
                'testEmailNonce' => wp_create_nonce( 'sav_send_test_email' ),
                'testEmailSending' => __( 'Sending…', 'hmdia-login-registration' ),
                'savingSettings' => __( 'Saving…', 'hmdia-login-registration' ),
                'settingsInputLimit' => max( 1, (int) ( ini_get( 'max_input_vars' ) ?: 1000 ) ),
                'choiceOptionOne' => __( 'Option 1', 'hmdia-login-registration' ),
                'choiceOptionTwo' => __( 'Option 2', 'hmdia-login-registration' ),
                'contactFieldText' => array(
                    'selectCountry' => __( 'Select a country', 'hmdia-login-registration' ),
                    'searchCountry' => __( 'Search country', 'hmdia-login-registration' ),
                    'addressLine1' => __( 'Address line 1', 'hmdia-login-registration' ),
                    'addressLine2' => __( 'Address line 2 (optional)', 'hmdia-login-registration' ),
                    'city' => __( 'City', 'hmdia-login-registration' ),
                    'state' => __( 'State / Province', 'hmdia-login-registration' ),
                    'postal' => __( 'Postal / ZIP code', 'hmdia-login-registration' ),
                    'chooseFile' => __( 'Choose file', 'hmdia-login-registration' ),
                    'noFile' => __( 'No file selected', 'hmdia-login-registration' ),
                    'fileHelp' => __( 'JPG, PNG, WebP, PDF, DOCX or TXT. Maximum 5 MB.', 'hmdia-login-registration' ),
                ),
                'settingsSaved' => __( 'Saved', 'hmdia-login-registration' ),
                'testEmailSent' => __( 'Test email sent.', 'hmdia-login-registration' ),
                'testEmailError' => __( 'The test email could not be sent. Please check the recipient and your WordPress mail configuration.', 'hmdia-login-registration' ),
                'forceLogoutNonce' => wp_create_nonce( 'sav_force_logout' ),
                'userManagerNonce' => wp_create_nonce( 'sav_user_manager' ),
                'userCreateNonce' => wp_create_nonce( 'sav_user_create' ),
                'userCreateWorking' => __( 'Creating user…', 'hmdia-login-registration' ),
                'userCreateError' => __( 'The user could not be created. Check the details and try again.', 'hmdia-login-registration' ),
                'userCreateShowPassword' => __( 'Show password', 'hmdia-login-registration' ),
                'userCreateHidePassword' => __( 'Hide password', 'hmdia-login-registration' ),
                'userManagerError' => __( 'The user details could not be loaded. Please try again.', 'hmdia-login-registration' ),
                'userManagerSaved' => __( 'User changes saved.', 'hmdia-login-registration' ),
                'userSecurityResetError' => __( 'Security methods could not be reset. Please try again.', 'hmdia-login-registration' ),
                'userSecurityResetDone' => __( 'Security methods reset.', 'hmdia-login-registration' ),
                'userSecurityRefreshError' => __( 'Security methods were reset, but the summary could not be refreshed. Reopen this user to see the current status.', 'hmdia-login-registration' ),
                'userSecurityWorking' => __( 'Please wait…', 'hmdia-login-registration' ),
                'userPasswordResetSent' => __( 'Password reset email sent.', 'hmdia-login-registration' ),
                'userDeleteConfirm' => __( 'Delete this user? Their WordPress content will be reassigned to your account. This cannot be undone.', 'hmdia-login-registration' ),
                'userDeleteError' => __( 'The user could not be deleted. Please try again.', 'hmdia-login-registration' ),
                'paginationPrevious' => __( 'Previous', 'hmdia-login-registration' ),
                'paginationNext' => __( 'Next', 'hmdia-login-registration' ),
                'paginationPage' => __( 'Page', 'hmdia-login-registration' ),
                'paginationOf' => __( 'of', 'hmdia-login-registration' ),
                'paginationPerPage' => __( 'per page', 'hmdia-login-registration' ),
                'temporaryAccessNonce' => wp_create_nonce( 'sav_temporary_access' ),
                'captchaTestNonce' => wp_create_nonce( 'sav_test_captcha' ),
                'smsTestNonce' => wp_create_nonce( 'sav_test_sms' ),
                'uninstallCleanupNonce' => wp_create_nonce( 'sav_uninstall_cleanup' ),
                'licenseNonce' => wp_create_nonce( 'sav_license_action' ),
                'licenseActivating' => __( 'Activating…', 'hmdia-login-registration' ),
                'licenseChecking' => __( 'Checking…', 'hmdia-login-registration' ),
                'licenseDeactivating' => __( 'Deactivating…', 'hmdia-login-registration' ),
                'licenseDeactivateConfirm' => __( 'Deactivate this license on the current website?', 'hmdia-login-registration' ),
                'licenseError' => __( 'The license request could not be completed. Please try again.', 'hmdia-login-registration' ),
                'captchaTestLabel' => __( 'Test connection', 'hmdia-login-registration' ),
                'captchaTestingLabel' => __( 'Testing…', 'hmdia-login-registration' ),
                'captchaConnectedLabel' => __( 'Connected and verified.', 'hmdia-login-registration' ),
                'captchaMissingKeys' => __( 'Enter both the site key and secret key before testing.', 'hmdia-login-registration' ),
                'captchaLoadError' => __( 'The provider script could not be loaded. Check your browser/network restrictions and try again.', 'hmdia-login-registration' ),
                'smsTestLabel' => __( 'Test connection', 'hmdia-login-registration' ),
                'smsTestingLabel' => __( 'Testing…', 'hmdia-login-registration' ),
                'smsConnectedLabel' => __( 'Twilio connection verified.', 'hmdia-login-registration' ),
                'smsMissingFields' => __( 'Enter the Account SID, Auth Token, and From sender before testing.', 'hmdia-login-registration' ),
                'forceLogoutConfirm' => __( 'Force logout this user from all devices and active sessions?', 'hmdia-login-registration' ),
                'forceLogoutError' => __( 'The user could not be logged out. Please try again.', 'hmdia-login-registration' ),
                'resetConfirm' => __( 'Are you sure? This will reset all settings in this tab to their defaults. This cannot be undone.', 'hmdia-login-registration' ),
                'resetAll'     => __( 'Are you sure? This will reset ALL HMDIA Login & Registration settings to their defaults. This cannot be undone.', 'hmdia-login-registration' ),
                'importConfirm' => __( 'Import these settings now? Portable plugin settings will be replaced. License activation, connection credentials, assigned pages, administrator email addresses, uninstall cleanup, and user security data will stay unchanged.', 'hmdia-login-registration' ),
            )
        );

        if ( ! empty( $_GET['sav_setup_wizard'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $this->enqueue_setup_wizard_assets();
        }
    }

    private function option_help( $name ) {
        static $helps = null;
        if ( null === $helps ) {
            $helps = array(
            'admin_notify_email' => array(
                'title' => __( 'Admin notification email', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'This address receives enabled registration and sign-in notifications for administrators. It does not change the main WordPress administration email.', 'hmdia-login-registration' ),
                ),
            ),
            'default_pages' => array(
                'title' => __( 'Create pages', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Select the pages you still need. HMDIA inserts the correct shortcode automatically. Choose Save as Draft to review them first, or Create & Publish to publish them immediately.', 'hmdia-login-registration' ),
                ),
            ),
            'uninstall_pages' => array(
                'title' => __( 'Page cleanup on uninstall', 'hmdia-login-registration' ),
                'body' => array(
                    __( 'With both cleanup options enabled, uninstalling moves eligible HMDIA-created pages to Trash. Deactivation keeps all pages.', 'hmdia-login-registration' ),
                ),
            ),
            'auth_pages_setup' => array(
                'title' => __( 'Using existing pages', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Choose a public page that contains the matching shortcode, or create one page at a time. You can leave any page unconfigured.', 'hmdia-login-registration' ),
                ),
            ),
            'login_page_id' => array(
                'title' => __( 'Login page', 'hmdia-login-registration' ),
                'body'  => array( __( 'Choose the page that contains [hmdia_login]. HMDIA can use it when a front-end login page is needed.', 'hmdia-login-registration' ) ),
            ),
            'registration_page_id' => array(
                'title' => __( 'Registration page', 'hmdia-login-registration' ),
                'body'  => array( __( 'Choose the page that contains [hmdia_register]. HMDIA uses it as the default front-end registration destination.', 'hmdia-login-registration' ) ),
            ),
            'password_reset_page_id' => array(
                'title' => __( 'Password reset page', 'hmdia-login-registration' ),
                'body'  => array( __( 'Choose the page that contains [hmdia_reset_password]. HMDIA can use it for standalone password-reset links.', 'hmdia-login-registration' ) ),
            ),
            'account_page_id' => array(
                'title' => __( 'Account page', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Choose the page that contains [hmdia_account]. HMDIA uses this page for the signed-in Account area.', 'hmdia-login-registration' ),
                ),
            ),
            'passwordless_enabled' => array(
                'title' => __( 'Passwordless authentication', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'When enabled, Registration and Login use the same passwordless method and the password fields are hidden. Choose either Email OTP or Magic Link.', 'hmdia-login-registration' ),
                ),
            ),
            'registration_role' => array(
                'title' => __( 'User Role After Registration', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Choose the role for new HMDIA users. Existing users are unaffected; Administrator is excluded.', 'hmdia-login-registration' ),
                    __( 'Default follows the WordPress New User Default Role. If that role is unavailable or restricted, HMDIA uses Subscriber when available.', 'hmdia-login-registration' ),
                    __( 'Editor can manage other users’ content.', 'hmdia-login-registration' ),
                ),
            ),
            'signin_sms_enabled' => array(
                'title' => __( 'SMS OTP sign-in', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Users sign in with a code sent to their verified phone number. Requires Twilio.', 'hmdia-login-registration' ),
                ),
            ),
            'signin_email_code_enabled' => array(
                'title' => __( 'Email OTP sign-in', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Users sign in with a one-time code sent to their email address.', 'hmdia-login-registration' ),
                ),
            ),
            'signin_magic_link_enabled' => array(
                'title' => __( 'Magic link sign-in', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Send a single-use sign-in link to an existing account’s email address. Magic Link is enabled on new installations. The link expires after the configured period. Required two-factor checks still apply.', 'hmdia-login-registration' ),
                ),
            ),
            'two_factor_enabled' => array(
                'title' => __( 'Two-factor authentication', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Users can configure up to two verification methods in Account → Security.', 'hmdia-login-registration' ),
                ),
            ),
            'two_factor_totp_enabled' => array(
                'title' => __( 'Authenticator app', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Users verify their identity with a six-digit code generated by an authenticator app.', 'hmdia-login-registration' ),
                ),
            ),
            'two_factor_passkey_enabled' => array(
                'title' => __( 'Passkey', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Users confirm their identity using a passkey on a compatible device or security key.', 'hmdia-login-registration' ),
                ),
            ),
            'two_factor_sms_enabled' => array(
                'title' => __( 'SMS as second step', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Sends a verification code to the phone number verified in Account → Security.', 'hmdia-login-registration' ),
                ),
            ),
            'two_factor_email_enabled' => array(
                'title' => __( 'Email OTP as second step', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Sends a code to the verified email address. Email-based sign-ins require another method or a recovery code.', 'hmdia-login-registration' ),
                ),
            ),
            'twilio_settings' => array(
                'title' => __( 'Twilio SMS connection', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Connect Twilio to send SMS verification codes. Twilio fees and country restrictions apply.', 'hmdia-login-registration' ),
                ),
            ),
            'twilio_account_sid' => array(
                'title' => __( 'Account SID', 'hmdia-login-registration' ),
                'body' => array( __( 'Your Twilio account identifier, beginning with AC. Find it in the Twilio Console.', 'hmdia-login-registration' ) ),
            ),
            'twilio_auth_token' => array(
                'title' => __( 'Auth Token', 'hmdia-login-registration' ),
                'body' => array( __( 'Your Twilio secret token. It is stored encrypted; leave blank to keep the saved token.', 'hmdia-login-registration' ) ),
            ),
            'twilio_from_number' => array(
                'title' => __( 'From', 'hmdia-login-registration' ),
                'body' => array( __( 'Your Twilio sender: a phone number with country code, or an approved alphanumeric Sender ID.', 'hmdia-login-registration' ) ),
            ),
            'twilio_test_connection' => array(
                'title' => __( 'Test connection', 'hmdia-login-registration' ),
                'body' => array( __( 'Check your Twilio account connection. No SMS is sent.', 'hmdia-login-registration' ) ),
            ),
            'account_mobile_navigation' => array(
                'title' => __( 'Mobile navigation', 'hmdia-login-registration' ),
                'body' => array( __( 'Choose how Account sections appear on small screens. Desktop navigation stays unchanged.', 'hmdia-login-registration' ) ),
            ),
            'auth_default_tab' => array(
                'title' => __( 'Default shortcode tab', 'hmdia-login-registration' ),
                'body' => array( __( 'Choose the first tab shown by [hmdia_auth]. A shortcode attribute can override it.', 'hmdia-login-registration' ) ),
            ),
            'auth_login_tab_label' => array(
                'title' => __( 'Login tab label', 'hmdia-login-registration' ),
                'body' => array( __( 'Used by the combined shortcode and tabbed popup.', 'hmdia-login-registration' ) ),
            ),
            'auth_registration_tab_label' => array(
                'title' => __( 'Registration tab label', 'hmdia-login-registration' ),
                'body' => array( __( 'Used by the combined shortcode and tabbed popup.', 'hmdia-login-registration' ) ),
            ),
            'woo_popup_form_mode' => array(
                'title' => __( 'Popup content', 'hmdia-login-registration' ),
                'body' => array( __( 'Show one form or both forms with tabs. Current behavior keeps the existing login-first popup and account links.', 'hmdia-login-registration' ) ),
            ),
            'woo_popup_default_tab' => array(
                'title' => __( 'Default popup tab', 'hmdia-login-registration' ),
                'body' => array( __( 'Choose which form opens first when the popup shows both tabs.', 'hmdia-login-registration' ) ),
            ),
            'login_role_redirects_enabled' => array(
                'title' => __( 'Sign-in redirects by role', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Choose where each role goes after sign-in. Overrides the general sign-in redirect.', 'hmdia-login-registration' ),
                    __( 'Administrators go to the Dashboard unless specified.', 'hmdia-login-registration' ),
                ),
            ),
            'registration_role_redirects_enabled' => array(
                'title' => __( 'Registration redirects by role', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Choose where each role goes after successful registration and approval. Overrides the general registration redirect.', 'hmdia-login-registration' ),
                ),
            ),
            'recaptcha_v3_score' => array(
                'title' => __( 'reCAPTCHA minimum score', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'reCAPTCHA v3 gives each request a score. Requests below this value are rejected. A higher value is stricter; 0.5 is a common starting point.', 'hmdia-login-registration' ),
                ),
            ),
            'captcha_provider' => array(
                'title' => __( 'Spam protection provider', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Choose the service used to verify form submissions. reCAPTCHA v3 works invisibly and uses a score; Cloudflare Turnstile uses Cloudflare verification. Choose None to disable provider-based protection.', 'hmdia-login-registration' ),
                ),
            ),
            'honeypot_enabled' => array(
                'title' => __( 'Built-in honeypot', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Adds a hidden field to detect automated submissions. Works alongside CAPTCHA without external requests.', 'hmdia-login-registration' ),
                ),
            ),
            'auth_redirect' => array(
                'title' => __( 'Redirect default WordPress login page', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'This option is available once the Login page is public and contains the login shortcode. Leave it off if another plugin manages login or two-factor authentication.', 'hmdia-login-registration' ),
                ),
            ),
            'redirects_group' => array(
                'title' => __( 'Redirects', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Choose the destination used after each action. Internal pages stay connected by page ID, while External URL reveals a dedicated URL field.', 'hmdia-login-registration' ),
                ),
            ),
            'registration_access_mode' => array(
                'title' => __( 'New user approval', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Approve new accounts automatically after verification or require administrator approval.', 'hmdia-login-registration' ),
                ),
            ),
            'email_code_settings_group' => array(
                'title' => __( 'Email & SMS OTP settings', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Configure code length, expiration, attempts and resend delay for registration and sign-in. 2FA uses separate settings.', 'hmdia-login-registration' ),
                ),
            ),
            'verification_limits_group' => array(
                'title' => __( 'Advanced verification limits', 'hmdia-login-registration' ),
                'body' => array(
                    __( 'Limit verification emails per address and IP. All limits and resend delays apply together.', 'hmdia-login-registration' ),
                ),
            ),
            'otp_length' => array(
                'title' => __( 'Code length', 'hmdia-login-registration' ),
                'body' => array( __( 'Digits per code. Also used by SMS and Email OTP two-factor verification.', 'hmdia-login-registration' ) ),
            ),
            'otp_expiry' => array(
                'title' => __( 'Expires in', 'hmdia-login-registration' ),
                'body' => array( __( 'Minutes until a code expires. Also controls SMS codes, Email OTP two-factor codes, and Magic links.', 'hmdia-login-registration' ) ),
            ),
            'otp_attempts' => array(
                'title' => __( 'Max attempts', 'hmdia-login-registration' ),
                'body' => array( __( 'Wrong-code attempts allowed before a new code is required. SMS shares this limit; Email OTP two-factor has separate limits.', 'hmdia-login-registration' ) ),
            ),
            'otp_resend_seconds' => array(
                'title' => __( 'Resend delay', 'hmdia-login-registration' ),
                'body' => array( __( 'Seconds to wait before requesting another code. SMS shares this delay; Email OTP two-factor has a separate delay.', 'hmdia-login-registration' ) ),
            ),
            'password_policy_group' => array(
                'title' => __( 'Password Requirements', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Choose the password strength used whenever a password is created or changed. Basic keeps the 8-character minimum; Balanced and Strong add character rules; Custom lets you choose the requirements.', 'hmdia-login-registration' ),
                ),
            ),
            'session_timeout_group' => array(
                'title' => __( 'Sign-in session timeout', 'hmdia-login-registration' ),
                'body'  => array(
                    __( 'Set session duration separately for administrators and other users. Enter 0 to use WordPress defaults.', 'hmdia-login-registration' ),
                ),
            ),
        );
        }

        return isset( $helps[ $name ] ) ? $helps[ $name ] : array();
    }

    private function info_help( $name, $custom_title = '', $custom_body = array(), $use_button = false ) {
        $help = '' !== $custom_title ? array( 'title' => $custom_title, 'body' => (array) $custom_body ) : $this->option_help( $name );
        if ( empty( $help['title'] ) || empty( $help['body'] ) ) {
            return;
        }
        self::render_info_help( $name, $help['title'], $help['body'], $use_button );
    }

    private function field_info_help( $name, $label, $description = '', $include_existing = true ) {
        $help = $include_existing ? $this->option_help( $name ) : array();
        $body = isset( $help['body'] ) ? (array) $help['body'] : array();
        if ( '' !== $description && ! in_array( $description, $body, true ) ) {
            $body[] = $description;
        }
        self::render_info_help( $name, $label, $body );
    }

    /** Render presentation-only help shared by the settings designers. */
    public static function render_info_help( $name, $title, $body, $use_button = false, $sections = array(), $footer = '' ) {
        $body = array_values( array_unique( array_filter( (array) $body, 'strlen' ) ) );
        if ( '' === $title || ! $body ) {
            return;
        }
        $help = array( 'title' => $title, 'body' => $body );
        $id = wp_unique_id( 'sav-option-help-' . sanitize_key( $name ) . '-' );
        ?>
        <span class="sav-option-help" data-sav-info-help>
            <?php if ( $use_button ) : ?>
            <button type="button" class="sav-info-icon" data-sav-info-toggle aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: wp strip all tags help title. */ __( 'More information about %s', 'hmdia-login-registration' ), wp_strip_all_tags( $help['title'] ) ) ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></button>
            <?php else : ?>
            <span role="button" tabindex="0" class="sav-info-icon" data-sav-info-toggle aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: wp strip all tags help title. */ __( 'More information about %s', 'hmdia-login-registration' ), wp_strip_all_tags( $help['title'] ) ) ); ?>" title="<?php esc_attr_e( 'More information', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></span>
            <?php endif; ?>
            <span id="<?php echo esc_attr( $id ); ?>" class="sav-info-popover" data-sav-info-popover<?php if ( $sections ) : ?> data-sav-info-sections tabindex="0"<?php endif; ?><?php if ( $use_button ) : ?> role="tooltip" aria-label="<?php echo esc_attr( $title ); ?>"<?php endif; ?> hidden>
                <strong class="sav-info-popover-title"><?php echo esc_html( $help['title'] ); ?></strong>
                <?php foreach ( (array) $help['body'] as $paragraph ) : ?>
                    <span class="sav-info-popover-paragraph"><?php echo esc_html( $paragraph ); ?></span>
                <?php endforeach; ?>
                <?php foreach ( (array) $sections as $section_title => $items ) : ?>
                    <strong class="sav-info-popover-section-title"><?php echo esc_html( $section_title ); ?></strong>
                    <span class="sav-info-popover-list" role="list" aria-label="<?php echo esc_attr( $section_title ); ?>">
                        <?php foreach ( (array) $items as $item ) : ?>
                            <span class="sav-info-popover-list-item" role="listitem"><?php echo esc_html( $item ); ?></span>
                        <?php endforeach; ?>
                    </span>
                <?php endforeach; ?>
                <?php if ( '' !== $footer ) : ?><span class="sav-info-popover-paragraph"><?php echo esc_html( $footer ); ?></span><?php endif; ?>
            </span>
        </span>
        <?php
    }

    /** Render the shared insertion popup for the Registration and contact field lists. */
    public static function render_builder_add_menu( $surface = 'contact', $form_id = 0 ) {
        $field_label = __( 'Custom field', 'hmdia-login-registration' );
        $columns_label = __( '2 Columns', 'hmdia-login-registration' );
        $step_label = __( 'Add step', 'hmdia-login-registration' );
        $full_menu = in_array( $surface, array( 'contact', 'post-submission' ), true );
        $step_available = 'post-submission' === $surface || HMDIA_Registration_Form_Flows::can_add_steps( $surface, $form_id );
        ?>
        <div id="<?php echo esc_attr( wp_unique_id( 'hmdia-builder-add-' ) ); ?>" class="ui-add-field-menu hmdia-builder-add-popup" role="group" tabindex="-1" aria-label="<?php esc_attr_e( 'Add field', 'hmdia-login-registration' ); ?>"
            data-hmdia-builder-menu data-step-available="<?php echo $step_available ? '1' : '0'; ?>" data-step-unavailable="<?php esc_attr_e( 'The step editor is unavailable. Reload the page and try again.', 'hmdia-login-registration' ); ?>" data-add-between="<?php esc_attr_e( 'Add field between rows', 'hmdia-login-registration' ); ?>" data-add-end="<?php esc_attr_e( 'Add field at the end', 'hmdia-login-registration' ); ?>"
            data-field-limit="<?php esc_attr_e( 'The form has reached its field limit.', 'hmdia-login-registration' ); ?>" data-layout-limit="<?php esc_attr_e( 'The form has reached its layout limit.', 'hmdia-login-registration' ); ?>"<?php if ( $full_menu ) : ?> data-add-group-end="<?php esc_attr_e( 'Add field to group', 'hmdia-login-registration' ); ?>"<?php endif; ?> hidden>
            <span class="ui-add-field-menu-label"><?php esc_html_e( 'Fields', 'hmdia-login-registration' ); ?></span>
            <div class="sav-help-menu-option">
                <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="field"><span class="dashicons dashicons-edit" aria-hidden="true"></span><strong><?php echo esc_html( $field_label ); ?></strong></button>
            </div>
            <?php if ( $full_menu ) : ?>
                <div class="sav-help-menu-option">
                    <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="html"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span><strong><?php esc_html_e( 'Heading / HTML', 'hmdia-login-registration' ); ?></strong></button>
                </div>
            <?php endif; ?>
            <span class="ui-add-field-menu-label"><?php esc_html_e( 'Layout', 'hmdia-login-registration' ); ?></span>
            <div class="sav-help-menu-option">
                <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="layout"><span class="dashicons dashicons-screenoptions" aria-hidden="true"></span><strong><?php echo esc_html( $columns_label ); ?></strong></button>
            </div>
            <div class="sav-help-menu-option">
                <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="step"<?php if ( ! $step_available ) : ?> data-requires-pro="<?php esc_attr_e( 'Available with HMDIA Pro.', 'hmdia-login-registration' ); ?>"<?php endif; ?> disabled><span class="dashicons dashicons-editor-insertmore" aria-hidden="true"></span><span><strong><?php echo esc_html( $step_label ); ?></strong><small data-hmdia-insert-step-hint hidden></small></span></button>
                <?php if ( ! $step_available ) : ?><span class="sav-pro-badge" data-sav-pro-feature="<?php esc_attr_e( 'Multi-step forms', 'hmdia-login-registration' ); ?>">PRO</span><?php endif; ?>
            </div>
            <?php if ( $full_menu ) : ?>
                <div class="sav-help-menu-option">
                    <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="group" data-group-limit="<?php esc_attr_e( 'The form has reached its group limit.', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-category" aria-hidden="true"></span><strong><?php esc_html_e( 'Group', 'hmdia-login-registration' ); ?></strong></button>
                </div>
            <?php endif; ?>
            <?php if ( $full_menu || 'registration' === $surface ) : ?>
                <div class="sav-help-menu-option">
                    <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="separator"><span class="dashicons dashicons-minus" aria-hidden="true"></span><strong><?php esc_html_e( 'Separator', 'hmdia-login-registration' ); ?></strong></button>
                </div>
                <div class="sav-help-menu-option">
                    <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="spacer"><span class="dashicons dashicons-leftright" aria-hidden="true"></span><strong><?php esc_html_e( 'Spacer', 'hmdia-login-registration' ); ?></strong></button>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    public function render_registration_core_field_row( $token ) {
        $token = sanitize_key( (string) $token );
        $labels = array(
            'username'         => __( 'Username', 'hmdia-login-registration' ),
            'first_name'       => __( 'First name', 'hmdia-login-registration' ),
            'last_name'        => __( 'Last name', 'hmdia-login-registration' ),
            'phone'            => __( 'Phone number', 'hmdia-login-registration' ),
            'email'            => __( 'Email address', 'hmdia-login-registration' ),
            'password'         => __( 'Password', 'hmdia-login-registration' ),
            'password_confirm' => __( 'Confirm password', 'hmdia-login-registration' ),
        );
        if ( ! isset( $labels[ $token ] ) ) {
            return;
        }

        $password_registration = 'password' === (string) self::get( 'registration_method' );
        $password_field = in_array( $token, array( 'password', 'password_confirm' ), true );
        $hidden = $password_field && ! $password_registration;
        $toggle_names = array(
            'username'         => 'reg_show_username',
            'first_name'       => 'reg_show_first_name',
            'last_name'        => 'reg_show_last_name',
            'phone'            => 'reg_show_phone',
            'password_confirm' => 'reg_show_password_confirm',
        );
        $required_names = array(
            'first_name' => 'reg_required_icon_first_name',
            'last_name'  => 'reg_required_icon_last_name',
            'phone'      => 'reg_required_icon_phone',
        );
        $placeholder_names = array(
            'username'         => 'reg_placeholder_username',
            'first_name'       => 'reg_placeholder_first_name',
            'last_name'        => 'reg_placeholder_last_name',
            'phone'            => 'reg_placeholder_phone',
            'email'            => 'reg_placeholder_email',
            'password'         => 'reg_placeholder_password',
            'password_confirm' => 'reg_placeholder_password_confirm',
        );
        $placeholder_name = $placeholder_names[ $token ];
        $required_name = isset( $required_names[ $token ] ) ? $required_names[ $token ] : '';
        $required_locked = '' === $required_name;
        ?>
        <div class="ui-registration-field-row ui-registration-core-row<?php echo $hidden ? ' is-registration-method-hidden sav-password-option-disabled' : ''; ?>" draggable="false" data-ui-registration-field-row data-ui-core-field="<?php echo esc_attr( $token ); ?>" <?php echo $password_field ? 'data-sav-registration-password-option' : ''; ?> <?php echo $hidden ? 'aria-hidden="true"' : ''; ?>>
            <input type="hidden" name="sav[reg_field_order][]" value="<?php echo esc_attr( $token ); ?>" data-ui-field-order>
            <div class="ui-registration-core-row-main">
                <span class="ui-registration-drag-handle" draggable="true" data-ui-field-drag-handle role="button" tabindex="0" title="<?php esc_attr_e( 'Drag to reorder', 'hmdia-login-registration' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: labels token. */ __( 'Drag to reorder %s', 'hmdia-login-registration' ), $labels[ $token ] ) ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></span>
                <span class="ui-registration-core-badge"><?php esc_html_e( 'Core', 'hmdia-login-registration' ); ?></span>
                <strong class="ui-registration-core-label"><?php echo esc_html( $labels[ $token ] ); ?></strong>
                <span class="ui-registration-core-control">
                    <?php if ( 'email' !== $token && 'password' !== $token ) : ?>
                        <span class="ui-registration-required-pill" data-ui-core-required-badge <?php echo ( $required_locked || self::get( $required_name ) ) ? '' : 'hidden'; ?>><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span>
                    <?php endif; ?>
                    <?php if ( 'email' === $token ) : ?>
                        <?php $sms_registration = 'sms_code' === (string) self::get( 'registration_method' ); ?>
                        <span class="ui-registration-required-pill" data-sav-registration-email-required <?php echo $sms_registration ? 'hidden' : ''; ?>><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span>
                        <span class="sav-switch" data-sav-registration-email-toggle <?php echo $sms_registration ? '' : 'hidden'; ?>><input type="checkbox" name="sav[reg_show_email]" value="1" <?php checked( self::get( 'reg_show_email' ), 1 ); ?>><i></i></span>
                    <?php elseif ( 'password' === $token ) : ?>
                        <span class="ui-registration-required-pill"><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span>
                    <?php elseif ( isset( $toggle_names[ $token ] ) ) : ?>
                        <span class="sav-switch"><input type="checkbox" name="sav[<?php echo esc_attr( $toggle_names[ $token ] ); ?>]" value="1" <?php checked( self::get( $toggle_names[ $token ] ), 1 ); ?>><i></i></span>
                    <?php endif; ?>
                    <?php if ( 'email' === $token || 'password' === $token ) : ?>
                        <span class="sav-switch" data-ui-core-visibility-locked <?php if ( 'email' === $token ) : ?>data-sav-registration-email-locked <?php echo $sms_registration ? 'hidden' : ''; ?><?php endif; ?>>
                            <input type="checkbox" checked disabled aria-label="<?php echo esc_attr( sprintf( /* translators: %s: registration field name. */ __( '%s is always shown for this registration method', 'hmdia-login-registration' ), $labels[ $token ] ) ); ?>"><i aria-hidden="true"></i>
                        </span>
                    <?php endif; ?>
                    <span class="ui-custom-field-actions ui-registration-core-actions">
                        <button type="button" class="button-link ui-custom-field-edit ui-registration-core-edit" data-ui-core-toggle aria-expanded="false" title="<?php echo esc_attr( sprintf( /* translators: 1: labels token. */ __( 'Edit %s', 'hmdia-login-registration' ), $labels[ $token ] ) ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
                    </span>
                </span>
            </div>
            <div class="ui-custom-field-body ui-registration-core-body" data-ui-core-body hidden>
                <div class="ui-custom-field-grid ui-registration-core-field-grid">
                    <label class="ui-field">
                        <span><?php esc_html_e( 'Placeholder', 'hmdia-login-registration' ); ?></span>
                        <input type="text" name="sav[<?php echo esc_attr( $placeholder_name ); ?>]" value="<?php echo esc_attr( self::get( $placeholder_name ) ); ?>" maxlength="120" placeholder="<?php esc_attr_e( 'Optional', 'hmdia-login-registration' ); ?>" data-ui-core-placeholder>
                    </label>
                    <label class="ui-field ui-custom-required-field<?php echo $required_locked ? ' is-locked' : ''; ?>">
                        <span><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span>
                        <span class="ui-custom-required-control">
                            <span class="sav-switch">
                                <?php if ( $required_locked ) : ?>
                                    <input type="checkbox" value="1" checked disabled aria-label="<?php echo esc_attr( sprintf( /* translators: 1: labels token. */ __( '%s is always required when shown', 'hmdia-login-registration' ), $labels[ $token ] ) ); ?>"><i></i>
                                <?php else : ?>
                                    <input type="checkbox" name="sav[<?php echo esc_attr( $required_name ); ?>]" value="1" <?php checked( self::get( $required_name ), 1 ); ?> data-ui-core-required><i></i>
                                <?php endif; ?>
                            </span>
                        </span>
                    </label>
                    <?php HMDIA_Registration_Field_Keys::render_readonly_control( $token, 'registration' ); ?>
                </div>
                <?php self::render_field_description_control( 'sav[reg_description_' . $token . ']', self::get( 'reg_description_' . $token ) ); ?>
                <?php if ( 'phone' === $token && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) : ?>
                    <div class="ui-registration-core-phone-settings">
                        <?php $this->searchable_country_field(); ?>
                        <label class="sav-field">
                            <span><?php esc_html_e( 'Profile visibility', 'hmdia-login-registration' ); ?><?php self::render_info_help( 'hmdia-phone-profile-mode', __( 'Profile visibility', 'hmdia-login-registration' ), array( __( 'Contact numbers can be updated directly. Changing a verified number requires SMS confirmation on both phones. A linked SMS two-factor number changes with it.', 'hmdia-login-registration' ) ), true ); ?></span>
                            <select name="sav[reg_phone_profile_visibility]">
                                <?php foreach ( array( 'hidden' => __( 'Hidden', 'hmdia-login-registration' ), 'view' => __( 'Show as read-only', 'hmdia-login-registration' ), 'edit' => __( 'Show and allow editing', 'hmdia-login-registration' ) ) as $mode => $caption ) : ?>
                                    <option value="<?php echo esc_attr( $mode ); ?>" <?php selected( self::get( 'reg_phone_profile_visibility' ), $mode ); ?>><?php echo esc_html( $caption ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /** Core owns the shared enrollment policy for free and premium providers. */
    private function two_factor_method_usage() {
        static $usage = null;
        if ( ! current_user_can( 'list_users' ) || ! is_callable( array( 'HMDIA_Registration_Two_Factor_Policy', 'summary' ) ) ) {
            return array();
        }
        if ( null === $usage ) {
            $usage = HMDIA_Registration_Two_Factor_Policy::summary( self::get_saved() );
        }
        if ( is_wp_error( $usage ) ) {
            return array( 'methods' => array(), 'error' => __( 'User access could not be checked. Refresh this page before changing 2FA methods.', 'hmdia-login-registration' ) );
        }
        return is_array( $usage ) && isset( $usage['methods'] ) && is_array( $usage['methods'] ) ? $usage : array();
    }

    private function two_factor_method_checkbox( $name, $label, $class = '' ) {
        $keys = array( 'two_factor_totp_enabled' => 'totp', 'two_factor_passkey_enabled' => 'passkey', 'two_factor_sms_enabled' => 'sms', 'two_factor_email_enabled' => 'email' );
        $usage = $this->two_factor_method_usage();
        $method = isset( $keys[ $name ] ) ? $keys[ $name ] : '';
        $is_pro = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled();
        $is_free_method = in_array( $method, array( 'email', 'totp' ), true );
        if ( ! $is_free_method && ! $is_pro ) {
            $this->checkbox( $name, $label, '', $class, true );
            return;
        }
        if ( 'email' === $method && ! $is_pro && ! HMDIA_Registration_Features::available( 'email-two-factor' ) ) {
            $this->checkbox( $name, $label, '', $class, false, true );
            echo '<p class="sav-help">' . esc_html__( 'Update the HMDIA Pro add-on to use free Email OTP two-factor authentication with this Core version.', 'hmdia-login-registration' ) . '</p>';
            return;
        }
        if ( 'totp' === $method && ! HMDIA_Registration_Features::available( 'authenticator-two-factor' ) ) {
            $this->checkbox( $name, $label, '', $class, false, true );
            echo '<p class="sav-help">' . esc_html__( 'Authenticator app is unavailable with the active two-factor provider.', 'hmdia-login-registration' ) . '</p>';
            return;
        }
        $primary_blocked = 'passkey' === $method && self::primary_passkey_selected_in_admin();
        $passkey_provider = 'passkey' === $method && class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled();
        if ( ! $method || ( empty( $usage['methods'][ $method ] ) && ! $passkey_provider ) ) {
            $unavailable_checked = ! empty( $usage['error'] ) && ! empty( self::get_saved( $name ) );
            $this->checkbox( $name, $label, '', $class, ! $is_free_method, $unavailable_checked );
            if ( $unavailable_checked ) {
                echo '<input type="hidden" name="sav[' . esc_attr( $name ) . ']" value="1">';
            }
            return;
        }
        $state = isset( $usage['methods'][ $method ] ) ? $usage['methods'][ $method ] : array( 'count' => 0, 'dependent_count' => 0, 'locked' => ! empty( $usage['error'] ) );
        $count = absint( $state['configured_count'] ?? $state['count'] );
        $dependents = absint( $state['dependent_count'] );
        $checked = ! $primary_blocked && ! empty( self::get_saved( $name ) );
        $locked = $checked && ! empty( $state['locked'] );
        $input_id = 'sav-2fa-method-' . $method;
        $notice_id = $input_id . '-dependents';
        ?>
        <div class="sav-2fa-usage-method" data-sav-2fa-method="<?php echo esc_attr( $method ); ?>"<?php if ( 'passkey' === $method ) : ?> data-sav-passkey-primary-blocked="<?php echo $primary_blocked ? '1' : '0'; ?>"<?php endif; ?>>
            <div class="sav-toggle-row <?php echo esc_attr( $class ); ?>">
                <span class="sav-2fa-method-copy"><span class="sav-option-label-line">
                    <label for="<?php echo esc_attr( $input_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
                    <?php $this->field_info_help( $name, $label, '', true ); ?>
                    <span class="sav-2fa-usage-count" data-sav-2fa-count><?php echo esc_html( sprintf( /* translators: 1: users using this method. */ _n( '%d user', '%d users', $count, 'hmdia-login-registration' ), $count ) ); ?></span>
                    <button type="button" class="sav-2fa-view-users" data-sav-2fa-view="<?php echo esc_attr( $method ); ?>" aria-haspopup="dialog" aria-controls="sav-2fa-users-dialog" <?php echo $count > 0 ? '' : 'hidden'; ?>><?php esc_html_e( 'View users', 'hmdia-login-registration' ); ?></button>
                </span></span>
                <span class="sav-switch"><input id="<?php echo esc_attr( $input_id ); ?>" type="checkbox" name="sav[<?php echo esc_attr( $name ); ?>]" value="1" <?php checked( $checked ); ?> <?php disabled( $locked || $primary_blocked ); ?> aria-describedby="<?php echo esc_attr( $notice_id . ( 'passkey' === $method ? ' ' . $input_id . '-primary' : '' ) ); ?>" data-sav-2fa-toggle><i></i></span>
            </div>
            <p id="<?php echo esc_attr( $notice_id ); ?>" class="sav-2fa-usage-lock" data-sav-2fa-lock <?php echo $locked ? '' : 'hidden'; ?>><?php echo esc_html( sprintf( /* translators: 1: users relying on this method. */ _n( '%d user relies on this as their only usable 2FA method. They must set up another method before you can turn it off.', '%d users rely on this as their only usable 2FA method. They must set up another method before you can turn it off.', $dependents, 'hmdia-login-registration' ), $dependents ) ); ?></p>
            <?php if ( 'passkey' === $method ) : ?><p id="<?php echo esc_attr( $input_id . '-primary' ); ?>" class="sav-2fa-usage-lock" data-sav-passkey-primary-notice <?php echo $primary_blocked ? '' : 'hidden'; ?>><?php esc_html_e( 'Passkey sign-in and Passkey 2FA cannot be enabled at the same time. Turn off Passkey sign-in to enable Passkey 2FA.', 'hmdia-login-registration' ); ?></p><?php endif; ?>
            <input type="hidden" name="sav[<?php echo esc_attr( $name ); ?>]" value="1" data-sav-2fa-retain <?php disabled( ! $locked ); ?>>
        </div>
        <?php
    }

    private function render_two_factor_users_drawer() {
        $usage = $this->two_factor_method_usage();
        if ( empty( $usage['methods'] ) ) { return; }
        ?>
        <div class="sav-user-modal sav-2fa-users-drawer" data-sav-2fa-drawer hidden aria-hidden="true">
            <div class="sav-user-modal-backdrop" data-sav-2fa-close></div>
            <section id="sav-2fa-users-dialog" class="sav-user-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="sav-2fa-users-title" tabindex="-1">
                <div class="sav-2fa-users-toolbar">
                    <h2 id="sav-2fa-users-title" data-sav-2fa-users-title><?php esc_html_e( '2FA method users', 'hmdia-login-registration' ); ?></h2>
                    <button type="button" class="sav-user-modal-close" data-sav-2fa-close aria-label="<?php esc_attr_e( 'Close users panel', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
                </div>
                <div class="sav-user-modal-body">
                    <div class="sav-2fa-users-search">
                        <label for="sav-2fa-users-search"><?php esc_html_e( 'Search users', 'hmdia-login-registration' ); ?></label>
                        <div><input id="sav-2fa-users-search" type="search" maxlength="100" autocomplete="off" placeholder="<?php esc_attr_e( 'Name, username or email', 'hmdia-login-registration' ); ?>" data-sav-2fa-users-search><button type="button" class="button" data-sav-2fa-search><?php esc_html_e( 'Search', 'hmdia-login-registration' ); ?></button></div>
                    </div>
                    <p class="sav-2fa-users-message" data-sav-2fa-users-message role="status" aria-live="polite" hidden></p>
                    <button type="button" class="button sav-2fa-users-retry" data-sav-2fa-retry hidden><?php esc_html_e( 'Try again', 'hmdia-login-registration' ); ?></button>
                    <div class="sav-2fa-users-list" data-sav-2fa-users-list></div>
                    <nav class="sav-2fa-users-pagination" aria-label="<?php esc_attr_e( 'Method users pagination', 'hmdia-login-registration' ); ?>" data-sav-2fa-pagination hidden>
                        <button type="button" class="button" data-sav-2fa-previous><?php esc_html_e( 'Previous', 'hmdia-login-registration' ); ?></button>
                        <span data-sav-2fa-page aria-live="polite"></span>
                        <button type="button" class="button" data-sav-2fa-next><?php esc_html_e( 'Next', 'hmdia-login-registration' ); ?></button>
                    </nav>
                </div>
            </section>
        </div>
        <?php
    }

    /** Stop a save, reset or import before any settings side effect occurs. */
    private function validate_two_factor_method_changes( $out, $current ) {
        $error = apply_filters( 'hmdia_registration_validate_2fa_settings', null, $out, $current );
        if ( is_wp_error( $error ) ) { $this->general_addon_save_error( $error ); }
    }

    /** A guarded option write must not be reported as a successful save. */
    private function check_two_factor_method_write() {
        if ( is_callable( array( 'HMDIA_Registration_Two_Factor_Policy', 'last_error' ) ) ) {
            $error = HMDIA_Registration_Two_Factor_Policy::last_error();
            if ( is_wp_error( $error ) ) { $this->general_addon_save_error( $error ); }
        }
    }

    private function checkbox( $name, $label, $help = '', $class = '', $pro_feature = false, $force_disabled = false, $preview_only = false, $show_info = true ) {
        $v               = self::get( $name );
        $is_pro          = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled();
        $is_locked       = $pro_feature && ! $is_pro;
        $is_preview_only = $preview_only && ! $is_pro && ! $force_disabled;
        $is_disabled     = ( $is_locked && ! $is_preview_only ) || $force_disabled;
        ?>
        <label class="sav-toggle-row <?php echo esc_attr( trim( $class . ( $is_locked ? ' sav-pro-option' : '' ) . ( $is_preview_only ? ' sav-pro-preview-option' : '' ) ) ); ?>">
            <span><span class="sav-option-label-line"><strong><?php echo esc_html( $label ); ?><?php if ( $is_locked ) : ?> <span class="sav-pro-badge sav-pro-inline-badge" data-sav-pro-feature="<?php echo esc_attr( $label ); ?>">PRO</span><?php endif; ?></strong><?php if ( $show_info || $help ) : ?><?php $this->field_info_help( $name, $label, $help, $show_info ); ?><?php endif; ?></span></span>
            <span class="sav-switch"><input type="checkbox" <?php if ( ! $is_preview_only ) : ?>name="sav[<?php echo esc_attr( $name ); ?>]"<?php else : ?>data-sav-pro-preview-setting="<?php echo esc_attr( $name ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: label. */ __( 'Preview %s settings', 'hmdia-login-registration' ), $label ) ); ?>"<?php endif; ?> value="1" <?php checked( $is_preview_only ? 0 : $v, 1 ); ?> <?php disabled( $is_disabled ); ?>><i></i></span>
        </label>
        <?php
    }

    private function field( $name, $label, $type = 'text', $help = '', $attrs = array() ) {
        $v = self::get( $name );
        if ( 'color' === $type ) {
            $color = HMDIA_Registration_Security::sanitize_design_color( $v ) ?: '#000000';
            ?>
            <label class="sav-field sav-field-color"><span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span><?php $this->field_info_help( $name, $label, $help ); ?></span>
                <span class="sav-hex-color-control" data-sav-hex-color>
                    <button class="sav-hex-color-swatch" type="button" style="--sav-swatch-color:<?php echo esc_attr( $color ); ?>" aria-label="<?php echo esc_attr( $label . ' color. Open color picker.' ); ?>" data-sav-color-swatch></button>
                    <input class="sav-hex-color-value" type="text" name="sav[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( strtoupper( $color ) ); ?>" maxlength="9" spellcheck="false" autocomplete="off" inputmode="text" aria-label="<?php echo esc_attr( $label . ' HEX value' ); ?>" data-sav-color-value />
                </span>
                
            </label>
            <?php
            return;
        }
        ?>
        <label class="sav-field sav-field-<?php echo esc_attr( $type ); ?>"><span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span><?php $this->field_info_help( $name, $label, $help ); ?></span>
            <input type="<?php echo esc_attr( $type ); ?>" name="sav[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $v ); ?>" <?php foreach ( array( 'min', 'max', 'step', 'autocomplete', 'spellcheck', 'placeholder', 'disabled', 'data-sav-required-when', 'data-sav-required-message' ) as $attribute ) : if ( isset( $attrs[ $attribute ] ) && false !== $attrs[ $attribute ] && is_scalar( $attrs[ $attribute ] ) ) : ?><?php echo esc_attr( $attribute ); ?>="<?php echo esc_attr( $attrs[ $attribute ] ); ?>" <?php endif; endforeach; ?> />
            
        </label>
        <?php
    }

    private function popup_transparent_color_field() {
        $color   = HMDIA_Registration_Security::sanitize_design_color( self::get( 'woo_popup_background' ) ) ?: '#0F172A';
        $opacity = min( 100, max( 0, absint( self::get( 'woo_popup_background_opacity' ) ) ) );
        ?>
        <div class="sav-field sav-field-color sav-popup-transparent-color-field" data-sav-popup-transparent-color>
            <span><?php esc_html_e( 'Overlay color', 'hmdia-login-registration' ); ?></span>
            <span class="sav-hex-color-control" data-sav-hex-color>
                <button class="sav-hex-color-swatch" type="button" style="--sav-swatch-color:<?php echo esc_attr( $color ); ?>" aria-label="<?php esc_attr_e( 'Overlay color. Open color picker.', 'hmdia-login-registration' ); ?>" data-sav-color-swatch></button>
                <input class="sav-hex-color-value" type="text" name="sav[woo_popup_background]" value="<?php echo esc_attr( strtoupper( $color ) ); ?>" maxlength="9" spellcheck="false" autocomplete="off" inputmode="text" aria-label="<?php esc_attr_e( 'Overlay HEX color', 'hmdia-login-registration' ); ?>" data-sav-color-value>
            </span>
            <label class="sav-popup-opacity-control">
                <span><span class="sav-option-label-line"><span><?php esc_html_e( 'Transparency', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'woo_popup_background_opacity', __( 'Transparency', 'hmdia-login-registration' ), __( '0% is solid; 100% is transparent.', 'hmdia-login-registration' ) ); ?></span><output data-sav-popup-opacity-output><?php echo esc_html( 100 - $opacity ); ?>%</output></span>
                <input type="range" name="sav[woo_popup_background_opacity]" value="<?php echo esc_attr( $opacity ); ?>" min="0" max="100" step="1" aria-label="<?php esc_attr_e( 'Overlay opacity', 'hmdia-login-registration' ); ?>" data-sav-popup-opacity>
                
            </label>
        </div>
        <?php
    }

    private function secret_field( $name, $label, $help = '' ) {
        $v = self::get( $name );
        ?>
        <label class="sav-field sav-field-password sav-secret-key-field"><span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span><?php $this->field_info_help( $name, $label, $help ); ?></span>
            <span class="sav-secret-key-control">
                <input type="password" name="sav[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( $v ); ?>" autocomplete="off" spellcheck="false" data-sav-secret-key-input />
                <button type="button" class="sav-secret-key-toggle" data-sav-secret-key-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Show secret key', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Show secret key', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>
            </span>
            
        </label>
        <?php
    }

    private function select_field( $name, $label, $options, $help = '', $disabled = false ) {
        $v = self::get( $name );
        ?>
        <label class="sav-field<?php echo $disabled ? ' is-disabled' : ''; ?>"><span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span><?php $this->field_info_help( $name, $label, $help ); ?></span>
            <select name="sav[<?php echo esc_attr( $name ); ?>]" aria-label="<?php echo esc_attr( $label ); ?>"<?php if ( 'registration_role' === $name ) : ?> data-sav-user-role-select<?php endif; ?> <?php disabled( $disabled ); ?>>
                <?php if ( 'registration_role' === $name && ! isset( $options[ $v ] ) ) : ?><option value="" selected disabled><?php esc_html_e( 'Select a role', 'hmdia-login-registration' ); ?></option><?php endif; ?>
                <?php foreach ( $options as $value => $text ) : ?>
                    <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $v, $value ); ?>><?php echo esc_html( $text ); ?></option>
                <?php endforeach; ?>
            </select>
            
        </label>
        <?php
    }

    private function form_destination_options() {
        static $options = null;
        if ( null === $options ) {
            $options = array();
            foreach ( $this->redirect_destination_pages() as $page ) {
                if ( 'publish' !== $page->post_status ) {
                    continue;
                }
                $url = esc_url_raw( get_permalink( $page ), array( 'http', 'https' ) );
                if ( $url ) {
                    $options[ $url ] = $page->post_title ?: __( '(no title)', 'hmdia-login-registration' );
                }
            }
        }
        return $options;
    }

    private function form_destination_field( $name, $label, $default_label, $required_message = '' ) {
        $saved   = (string) ( HMDIA_Registration_Forms::settings_for( HMDIA_Registration_Forms::active() )[ $name ] ?? '' );
        $options = $this->form_destination_options();
        if ( '' !== $saved && ! isset( $options[ $saved ] ) ) {
            /* translators: %s: Previously saved form destination URL. */
            $options = array( $saved => sprintf( __( 'Saved destination: %s', 'hmdia-login-registration' ), $saved ) ) + $options;
        }
        ?>
        <label class="sav-field">
            <span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span></span>
            <input type="hidden" name="hmdia_form_destination_original[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( hash( 'sha256', esc_url_raw( $saved ) ) ); ?>">
            <select name="sav[<?php echo esc_attr( $name ); ?>]" aria-label="<?php echo esc_attr( $label ); ?>" data-sav-page-searchable<?php if ( $required_message ) : ?> data-sav-required-message="<?php echo esc_attr( $required_message ); ?>"<?php endif; ?>>
                <option value="" <?php selected( $saved, '' ); ?>><?php echo esc_html( $default_label ); ?></option>
                <?php foreach ( $options as $url => $title ) : ?>
                    <option value="<?php echo esc_attr( $url ); ?>" <?php selected( $saved, $url ); ?>><?php echo esc_html( $title ); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php
    }

    private function redirect_destination_pages() {
        static $pages = null;
        if ( null === $pages ) {
            $pages = HMDIA_Registration_Compatibility::get_posts(
                array(
                    'post_type'      => 'page',
                    'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
                    'posts_per_page' => -1,
                    'orderby'        => 'title',
                    'order'          => 'ASC',
                    'no_found_rows'  => true,
                )
            );
        }
        return is_array( $pages ) ? $pages : array();
    }

    private function redirect_destination_field( $key, $label, $role_key = '' ) {
        $role_key = sanitize_key( (string) $role_key );
        if ( $role_key ) {
            $role_setting_base = preg_replace( '/_redirects$/', '_redirect', $key );
            $types_key = $role_setting_base . '_types';
            $pages_key = $role_setting_base . '_page_ids';
            $types = (array) self::get( $types_key );
            $page_ids = (array) self::get( $pages_key );
            $urls = (array) self::get( $key );
            $type = isset( $types[ $role_key ] ) ? sanitize_key( (string) $types[ $role_key ] ) : ( ! empty( $urls[ $role_key ] ) ? 'external' : 'none' );
            $page_id = isset( $page_ids[ $role_key ] ) ? absint( $page_ids[ $role_key ] ) : 0;
            $url = isset( $urls[ $role_key ] ) ? (string) $urls[ $role_key ] : '';
            $type_name = 'sav[' . $types_key . '][' . $role_key . ']';
            $page_name = 'sav[' . $pages_key . '][' . $role_key . ']';
            $url_name  = 'sav[' . $key . '][' . $role_key . ']';
        } else {
            $type = sanitize_key( (string) self::get( $key . '_type' ) );
            $page_id = absint( self::get( $key . '_page_id' ) );
            $url = (string) self::get( $key );
            $type_name = 'sav[' . $key . '_type]';
            $page_name = 'sav[' . $key . '_page_id]';
            $url_name  = 'sav[' . $key . ']';
        }
        $allowed_types = array( 'none', 'dashboard', 'internal', 'external' );
        $type = in_array( $type, $allowed_types, true ) ? $type : ( $url ? 'external' : 'none' );
        $type_options = array(
            'none'      => __( 'No redirection', 'hmdia-login-registration' ),
            'dashboard' => __( 'WordPress Dashboard', 'hmdia-login-registration' ),
            'internal'  => __( 'Internal page', 'hmdia-login-registration' ),
            'external'  => __( 'External URL', 'hmdia-login-registration' ),
        );
        ?>
        <div class="sav-field sav-redirect-destination-field" data-sav-redirect-destination>
            <span><?php echo esc_html( $label ); ?></span>
            <div class="sav-redirect-destination-controls">
                <select name="<?php echo esc_attr( $type_name ); ?>" data-sav-redirect-destination-type aria-label="<?php echo esc_attr( sprintf( /* translators: 1: label. */ __( '%s destination type', 'hmdia-login-registration' ), $label ) ); ?>">
                    <?php foreach ( $type_options as $option_value => $option_label ) : ?>
                        <option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $type, $option_value ); ?>><?php echo esc_html( $option_label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="sav-redirect-destination-dependent" data-sav-redirect-internal <?php echo 'internal' === $type ? '' : 'hidden'; ?>>
                    <span><?php esc_html_e( 'Choose an internal page', 'hmdia-login-registration' ); ?></span>
                    <select name="<?php echo esc_attr( $page_name ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: label. */ __( '%s internal page', 'hmdia-login-registration' ), $label ) ); ?>">
                        <option value="0"><?php esc_html_e( 'Choose a page', 'hmdia-login-registration' ); ?></option>
                        <?php foreach ( $this->redirect_destination_pages() as $page ) :
                            $status = (string) get_post_status( $page );
                            $page_label = $page->post_title ? $page->post_title : sprintf( /* translators: 1: page->ID. */ __( '(no title) #%d', 'hmdia-login-registration' ), $page->ID );
                            if ( 'publish' !== $status ) {
                                $page_label .= ' — ' . ucfirst( $status ? $status : __( 'Unavailable', 'hmdia-login-registration' ) );
                            }
                        ?>
                            <option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( $page_id, $page->ID ); ?>><?php echo esc_html( $page_label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sav-redirect-destination-dependent" data-sav-redirect-external <?php echo 'external' === $type ? '' : 'hidden'; ?>>
                    <span><?php esc_html_e( 'External URL', 'hmdia-login-registration' ); ?></span>
                    <input type="url" name="<?php echo esc_attr( $url_name ); ?>" value="<?php echo esc_attr( $url ); ?>" placeholder="https://example.com/" inputmode="url" autocomplete="url">
                </div>
            </div>
        </div>
        <?php
    }

    private function searchable_country_field() {
        if ( ! class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
            return;
        }
        $name     = 'reg_phone_default_country';
        $value    = HMDIA_Registration_Registration_Fields::normalize_country( self::get( $name ) );
        $options  = HMDIA_Registration_Registration_Fields::country_options();
        ?>
        <label class="sav-field sav-country-search-field">
            <span><?php esc_html_e( 'Default country', 'hmdia-login-registration' ); ?></span>
            <select name="sav[reg_phone_default_country]" data-sav-country-searchable data-sav-search-placeholder="<?php esc_attr_e( 'Search country or calling code', 'hmdia-login-registration' ); ?>" data-sav-search-empty="<?php esc_attr_e( 'No countries found.', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Default country', 'hmdia-login-registration' ); ?>">
                <?php foreach ( $options as $country_code => $country_label ) : ?>
                    <option value="<?php echo esc_attr( $country_code ); ?>" <?php selected( $value, $country_code ); ?>><?php echo esc_html( $country_label ); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php
    }

    private function popup_login_redirect_field() {
        $type = sanitize_key( (string) self::get( 'woo_popup_login_redirect_type' ) );
        $type = in_array( $type, array( 'global', 'reload', 'none', 'previous', 'dashboard', 'internal', 'external' ), true ) ? $type : 'global';
        $page_id = absint( self::get( 'woo_popup_login_redirect_page_id' ) );
        $url = (string) self::get( 'woo_popup_login_redirect_url' );
        $options = array(
            'global'    => __( 'Use global sign-in redirect', 'hmdia-login-registration' ),
            'reload'    => __( 'Reload current page', 'hmdia-login-registration' ),
            'none'      => __( 'No redirection', 'hmdia-login-registration' ),
            'previous'  => __( 'Previous page', 'hmdia-login-registration' ),
            'dashboard' => __( 'WordPress Dashboard', 'hmdia-login-registration' ),
            'internal'  => __( 'Internal page', 'hmdia-login-registration' ),
            'external'  => __( 'External URL', 'hmdia-login-registration' ),
        );
        ?>
        <div class="sav-field sav-redirect-destination-field sav-popup-login-redirect-field" data-sav-redirect-destination>
            <span class="sav-option-label-line"><span><?php esc_html_e( 'After popup sign-in', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'woo_popup_login_redirect_type', __( 'After popup sign-in', 'hmdia-login-registration' ), __( 'Choose what happens after users sign in through the popup. Reload Current Page updates the page with signed-in content. Use Global Sign-in Redirect follows the standard login form.', 'hmdia-login-registration' ) ); ?></span>
            
            <div class="sav-redirect-destination-controls">
                <select name="sav[woo_popup_login_redirect_type]" data-sav-redirect-destination-type>
                    <?php foreach ( $options as $value => $label ) : ?>
                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="sav-redirect-destination-dependent" data-sav-redirect-internal <?php echo 'internal' === $type ? '' : 'hidden'; ?>>
                    <span><?php esc_html_e( 'Choose an internal page', 'hmdia-login-registration' ); ?></span>
                    <select name="sav[woo_popup_login_redirect_page_id]">
                        <option value="0"><?php esc_html_e( 'Choose a page', 'hmdia-login-registration' ); ?></option>
                        <?php foreach ( $this->redirect_destination_pages() as $page ) : ?>
                            <option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( $page_id, $page->ID ); ?>><?php echo esc_html( $page->post_title ? $page->post_title : sprintf( /* translators: 1: page->ID. */ __( '(no title) #%d', 'hmdia-login-registration' ), $page->ID ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sav-redirect-destination-dependent" data-sav-redirect-external <?php echo 'external' === $type ? '' : 'hidden'; ?>>
                    <span><?php esc_html_e( 'External URL', 'hmdia-login-registration' ); ?></span>
                    <input type="url" name="sav[woo_popup_login_redirect_url]" value="<?php echo esc_attr( $url ); ?>" placeholder="https://example.com/" inputmode="url" autocomplete="url">
                </div>
            </div>
        </div>
        <?php
    }

    private function popup_pages_field() {
        $selected = array_values( array_filter( array_map( 'absint', (array) self::get( 'woo_popup_pages' ) ) ) );
        $pages = get_pages( array( 'sort_column' => 'post_title', 'sort_order' => 'ASC', 'post_status' => array( 'publish', 'private' ) ) );
        $count = count( $selected );
        ?>
        <div class="sav-popup-pages-field" data-sav-page-multiselect data-sav-page-chips-label="<?php esc_attr_e( 'Remove page', 'hmdia-login-registration' ); ?>">
            <div class="sav-popup-pages-label-row">
                <div><strong class="sav-option-label-line"><span><?php esc_html_e( 'Show popup automatically on pages', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'woo_popup_pages', __( 'Show popup automatically on pages', 'hmdia-login-registration' ), __( 'This controls popup visibility only. Use General → Access Control when a page must require sign-in on the server.', 'hmdia-login-registration' ) ); ?></strong></div>
            </div>
            <button type="button" class="sav-page-select-trigger" data-sav-page-select-trigger aria-expanded="false"><span data-sav-page-select-summary><?php echo $count ? esc_html( sprintf( /* translators: 1: count. */ _n( '%d page selected', '%d pages selected', $count, 'hmdia-login-registration' ), $count ) ) : esc_html__( 'Select pages', 'hmdia-login-registration' ); ?></span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
            <div class="sav-page-select-popover" data-sav-page-select-popover hidden>
                <div class="sav-page-select-tools">
                    <label class="sav-page-select-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" placeholder="<?php esc_attr_e( 'Search pages', 'hmdia-login-registration' ); ?>" data-sav-page-search></label>
                    <label class="sav-page-select-all"><input type="checkbox" data-sav-page-select-all><span><?php esc_html_e( 'Select all pages', 'hmdia-login-registration' ); ?></span></label>
                </div>
                <div class="sav-page-select-list" data-sav-page-select-list>
                    <?php if ( $pages ) : foreach ( $pages as $page ) : $page_id = absint( $page->ID ); ?>
                        <label class="sav-page-select-option" data-sav-page-option data-search="<?php echo esc_attr( strtolower( wp_strip_all_tags( $page->post_title ) . ' ' . get_permalink( $page_id ) ) ); ?>"><input type="checkbox" name="sav[woo_popup_pages][]" value="<?php echo esc_attr( $page_id ); ?>" <?php checked( in_array( $page_id, $selected, true ) ); ?>><span><strong><?php echo esc_html( $page->post_title ?: __( '(no title)', 'hmdia-login-registration' ) ); ?></strong><small><?php echo esc_html( wp_make_link_relative( get_permalink( $page_id ) ) ); ?></small></span></label>
                    <?php endforeach; else : ?>
                        <div class="sav-page-select-empty"><?php esc_html_e( 'No pages found.', 'hmdia-login-registration' ); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="sav-role-picker-selected sav-page-picker-selected" data-sav-page-selected>
                <?php foreach ( $pages as $page ) : $page_id = absint( $page->ID ); if ( ! in_array( $page_id, $selected, true ) ) { continue; } ?>
                    <span class="sav-role-chip" data-sav-page-chip="<?php echo esc_attr( $page_id ); ?>"><span><?php echo esc_html( $page->post_title ?: __( '(no title)', 'hmdia-login-registration' ) ); ?></span><button type="button" data-sav-page-remove="<?php echo esc_attr( $page_id ); ?>" aria-label="<?php echo esc_attr( __( 'Remove page', 'hmdia-login-registration' ) . ': ' . $page->post_title ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Searchable selector for pages protected by the server-side Access Control
     * guard. Authentication and Account pages are omitted because their public
     * or automatic behavior must not be overridden here.
     */
    private function protected_pages_field() {
        $selected = array_values( array_filter( array_map( 'absint', array_filter( (array) self::get( 'protected_page_ids' ), 'is_scalar' ) ) ) );
        $pages    = get_pages( array( 'sort_column' => 'post_title', 'sort_order' => 'ASC', 'post_status' => 'publish' ) );
        $eligible = array();
        foreach ( $pages as $page ) {
            if ( ! ( $page instanceof WP_Post ) ) {
                continue;
            }
            if ( class_exists( 'HMDIA_Registration_Access_Control' )
                && ( HMDIA_Registration_Access_Control::is_public_auth_page( $page ) || HMDIA_Registration_Access_Control::is_account_page( $page ) ) ) {
                continue;
            }
            $eligible[] = $page;
        }
        $eligible_ids = array_map( 'absint', wp_list_pluck( $eligible, 'ID' ) );
        $selected     = array_values( array_intersect( $selected, $eligible_ids ) );
        $count        = count( $selected );
        ?>
        <div class="sav-popup-pages-field sav-protected-pages-field" data-sav-page-multiselect data-sav-page-chips-label="<?php esc_attr_e( 'Remove page', 'hmdia-login-registration' ); ?>">
            <div class="sav-popup-pages-label-row">
                <div><strong class="sav-option-label-line"><span><?php esc_html_e( 'Additional protected pages', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'protected_page_ids', __( 'Additional protected pages', 'hmdia-login-registration' ), __( 'Select published pages that visitors must not access before signing in. Login, registration, password-reset, and Account pages are managed automatically.', 'hmdia-login-registration' ) ); ?></strong></div>
            </div>
            <button type="button" class="sav-page-select-trigger" data-sav-page-select-trigger aria-expanded="false"><span data-sav-page-select-summary><?php echo $count ? esc_html( sprintf( /* translators: 1: count. */ _n( '%d page selected', '%d pages selected', $count, 'hmdia-login-registration' ), $count ) ) : esc_html__( 'Select pages', 'hmdia-login-registration' ); ?></span><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
            <div class="sav-page-select-popover" data-sav-page-select-popover hidden>
                <div class="sav-page-select-tools">
                    <label class="sav-page-select-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" placeholder="<?php esc_attr_e( 'Search pages', 'hmdia-login-registration' ); ?>" data-sav-page-search></label>
                    <label class="sav-page-select-all"><input type="checkbox" data-sav-page-select-all><span><?php esc_html_e( 'Select all pages', 'hmdia-login-registration' ); ?></span></label>
                </div>
                <div class="sav-page-select-list" data-sav-page-select-list>
                    <?php if ( $eligible ) : foreach ( $eligible as $page ) : $page_id = absint( $page->ID ); ?>
                        <label class="sav-page-select-option" data-sav-page-option data-search="<?php echo esc_attr( strtolower( wp_strip_all_tags( $page->post_title ) . ' ' . get_permalink( $page_id ) ) ); ?>"><input type="checkbox" name="sav[protected_page_ids][]" value="<?php echo esc_attr( $page_id ); ?>" <?php checked( in_array( $page_id, $selected, true ) ); ?>><span><strong><?php echo esc_html( $page->post_title ?: __( '(no title)', 'hmdia-login-registration' ) ); ?></strong><small><?php echo esc_html( wp_make_link_relative( get_permalink( $page_id ) ) ); ?></small></span></label>
                    <?php endforeach; else : ?>
                        <div class="sav-page-select-empty"><?php esc_html_e( 'No additional published pages found.', 'hmdia-login-registration' ); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="sav-role-picker-selected sav-page-picker-selected" data-sav-page-selected>
                <?php foreach ( $eligible as $page ) : $page_id = absint( $page->ID ); if ( ! in_array( $page_id, $selected, true ) ) { continue; } ?>
                    <span class="sav-role-chip" data-sav-page-chip="<?php echo esc_attr( $page_id ); ?>"><span><?php echo esc_html( $page->post_title ?: __( '(no title)', 'hmdia-login-registration' ) ); ?></span><button type="button" data-sav-page-remove="<?php echo esc_attr( $page_id ); ?>" aria-label="<?php echo esc_attr( __( 'Remove page', 'hmdia-login-registration' ) . ': ' . $page->post_title ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    private function captcha_provider_field() {
        $value = sanitize_key( (string) self::get( 'captcha_provider' ) );
        if ( ! in_array( $value, array( 'none', 'recaptcha_v3', 'turnstile' ), true ) ) {
            $value = 'none';
        }
        $options = array(
            'none'         => 'None',
            'recaptcha_v3' => 'Google reCAPTCHA v3 (invisible)',
            'turnstile'    => 'Cloudflare Turnstile',
        );
        ?>
        <label class="sav-field sav-captcha-provider-field"><span class="sav-option-label-line"><span><?php esc_html_e( 'Provider', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'captcha_provider' ); ?></span>
            <span class="sav-provider-select" data-sav-provider-select data-provider="<?php echo esc_attr( $value ); ?>">
                <span class="sav-provider-mark" aria-hidden="true">
                    <span class="sav-provider-icon sav-provider-icon-none" data-sav-provider-icon="none">—</span>
                    <span class="sav-provider-icon sav-provider-icon-google" data-sav-provider-icon="recaptcha_v3"><img src="<?php echo esc_url( HMDIA_REGISTRATION_URL . 'assets/images/google-recaptcha.png' ); ?>" alt="" width="23" height="23"></span>
                    <span class="sav-provider-icon sav-provider-icon-cloudflare" data-sav-provider-icon="turnstile">☁</span>
                </span>
                <select name="sav[captcha_provider]" data-sav-captcha-provider-select>
                    <?php foreach ( $options as $option_value => $text ) : ?>
                        <option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>><?php echo esc_html( $text ); ?></option>
                    <?php endforeach; ?>
                </select>
            </span>
        </label>
        <?php
    }

    private function role_picker_fields( $setting_key, $empty_message, $help_message, $label ) {
        $setting_key   = sanitize_key( (string) $setting_key );
        $selected_roles = self::get( $setting_key );
        $selected_roles = is_array( $selected_roles ) ? array_values( array_unique( array_map( 'sanitize_key', array_filter( $selected_roles, 'is_scalar' ) ) ) ) : array();
        $roles_object = wp_roles();
        $roles        = $roles_object ? $roles_object->roles : array();
        ?>
        <div class="sav-role-picker" data-sav-role-picker data-sav-role-picker-name="<?php echo esc_attr( 'sav[' . $setting_key . '][]' ); ?>">
            <label class="sav-field sav-role-picker-field">
                <span class="sav-option-label-line">
                    <span><?php echo esc_html( $label ); ?></span>
                    <?php if ( '' !== $help_message ) : ?>
                        <?php self::render_info_help( $setting_key . '_picker', $label, array( $help_message ) ); ?>
                    <?php endif; ?>
                </span>
                <span class="sav-role-picker-add-row">
                    <select data-sav-role-picker-select>
                        <option value=""><?php esc_html_e( 'Select a role', 'hmdia-login-registration' ); ?></option>
                        <?php foreach ( $roles as $role_key => $role_data ) : ?>
                            <?php $role_key = sanitize_key( $role_key ); ?>
                            <option value="<?php echo esc_attr( $role_key ); ?>"><?php echo esc_html( isset( $role_data['name'] ) ? translate_user_role( $role_data['name'] ) : ucwords( str_replace( '_', ' ', $role_key ) ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button sav-role-picker-add" data-sav-role-picker-add><?php esc_html_e( 'Add role', 'hmdia-login-registration' ); ?></button>
                </span>
            </label>
            <div class="sav-role-picker-selected" data-sav-role-picker-selected aria-live="polite">
                <?php foreach ( $selected_roles as $role_key ) : ?>
                    <?php if ( ! isset( $roles[ $role_key ] ) ) { continue; } ?>
                    <span class="sav-role-chip" data-sav-role-chip="<?php echo esc_attr( $role_key ); ?>">
                        <span><?php echo esc_html( translate_user_role( $roles[ $role_key ]['name'] ) ); ?></span>
                        <button type="button" data-sav-role-remove aria-label="<?php echo esc_attr( sprintf( /* translators: 1: translate user role roles role key name. */ __( 'Remove %s', 'hmdia-login-registration' ), translate_user_role( $roles[ $role_key ]['name'] ) ) ); ?>">×</button>
                        <input type="hidden" name="<?php echo esc_attr( 'sav[' . $setting_key . '][]' ); ?>" value="<?php echo esc_attr( $role_key ); ?>">
                    </span>
                <?php endforeach; ?>
            </div>
            <p class="sav-field-note" data-sav-role-picker-empty <?php echo $selected_roles ? 'hidden' : ''; ?>><?php echo esc_html( $empty_message ); ?></p>
            
        </div>
        <?php
    }

    private function admin_bar_role_fields() {
        $this->role_picker_fields(
            'hide_admin_bar_roles',
            __( 'No roles selected. The Admin bar and wp-admin remain available according to normal WordPress permissions.', 'hmdia-login-registration' ),
            '',
            __( 'Select roles to restrict', 'hmdia-login-registration' )
        );
    }

    private function protected_page_role_fields() {
        $this->role_picker_fields(
            'protected_page_roles',
            __( 'Select at least one role before saving role-restricted pages.', 'hmdia-login-registration' ),
            __( 'Administrators and super administrators always retain access.', 'hmdia-login-registration' ),
            __( 'Add user role', 'hmdia-login-registration' )
        );
    }

    private function role_redirect_fields( $context ) {
        $context = 'registration' === sanitize_key( (string) $context ) ? 'registration' : 'login';
        $is_registration = 'registration' === $context;
        $enabled_key = $is_registration ? 'registration_role_redirects_enabled' : 'login_role_redirects_enabled';
        $redirects_key = $is_registration ? 'registration_role_redirects' : 'login_role_redirects';
        $title = $is_registration ? __( 'Registration redirects by role', 'hmdia-login-registration' ) : __( 'Sign-in redirects by role', 'hmdia-login-registration' );
        $enabled   = (bool) self::get( $enabled_key );
        $roles_object = wp_roles();
        $roles        = $roles_object ? $roles_object->roles : array();
        ?>
        <div class="sav-role-redirect-settings" data-sav-role-redirect-group>
            <?php $this->checkbox( $enabled_key, $title ); ?>
            <div data-sav-role-redirect-dependent <?php echo $enabled ? '' : 'hidden'; ?>>
                
                <div class="sav-grid two compact sav-control-grid">
                <?php foreach ( $roles as $role_key => $role_data ) : ?>
                    <?php
                    $role_key   = sanitize_key( $role_key );
                    $role_label = isset( $role_data['name'] ) ? translate_user_role( $role_data['name'] ) : ucwords( str_replace( '_', ' ', $role_key ) );
                    ?>
                    <?php $this->redirect_destination_field( $redirects_key, $role_label, $role_key ); ?>
                <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private function registration_role_redirect_fields() {
        $this->role_redirect_fields( 'registration' );
    }

    private function login_role_redirect_fields() {
        $this->role_redirect_fields( 'login' );
    }

    private function account_width_field() {
        $unit  = '%' === self::get( 'account_max_width_unit' ) ? '%' : 'px';
        $value = absint( self::get( 'account_max_width' ) );
        $value = '%' === $unit ? min( 100, max( 20, $value ) ) : min( 1400, max( 560, $value ) );
        ?>
        <label class="sav-field sav-dimension-field"><span><?php esc_html_e( 'Max width', 'hmdia-login-registration' ); ?></span>
            <span class="sav-dimension-control">
                <input type="number" name="sav[account_max_width]" value="<?php echo esc_attr( $value ); ?>" min="<?php echo '%' === $unit ? '20' : '560'; ?>" max="<?php echo '%' === $unit ? '100' : '1400'; ?>" />
                <select name="sav[account_max_width_unit]" aria-label="<?php esc_attr_e( 'Width unit', 'hmdia-login-registration' ); ?>">
                    <option value="px" <?php selected( $unit, 'px' ); ?>>px</option>
                    <option value="%" <?php selected( $unit, '%' ); ?>>%</option>
                </select>
            </span>
        </label>
        <?php
    }

    /**
     * Render the compact Lucide icon selector used by every Account navigation
     * row. The picker itself is shared once per builder to keep the markup light.
     */
    private function account_icon_picker_field( $name, $value, $fallback = 'link' ) {
        $icon = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( $value, $fallback ) : sanitize_key( (string) $value );
        if ( '' === $icon ) {
            $icon = sanitize_key( (string) $fallback );
        }
        $label = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::label( $icon ) : $icon;
        ?>
        <div class="sav-account-icon-field" data-sav-account-icon-field>
            <span class="sav-account-icon-field-label"><?php esc_html_e( 'Icon', 'hmdia-login-registration' ); ?></span>
            <span class="sav-account-icon-picker" data-sav-account-icon-picker>
                <input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $icon ); ?>" data-sav-account-icon-value>
                <button type="button" class="sav-account-icon-trigger" data-sav-account-icon-trigger aria-haspopup="dialog" aria-expanded="false" title="<?php echo esc_attr( sprintf( /* translators: 1: label. */ __( 'Choose icon: %s', 'hmdia-login-registration' ), $label ) ); ?>">
                    <span class="sav-account-icon-current" data-sav-account-icon-current><?php echo wp_kses( class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::svg( $icon, 'sav-account-lucide' ) : '', HMDIA_Registration_Security::allowed_ui_html() ); ?></span>
                    <span class="dashicons dashicons-arrow-down-alt2 sav-account-icon-chevron" aria-hidden="true"></span>
                    <span class="screen-reader-text"><?php esc_html_e( 'Choose icon', 'hmdia-login-registration' ); ?></span>
                </button>
            </span>
        </div>
        <?php
    }

    /** Shared Lucide picker popover. */
    private function account_icon_picker_popover() {
        if ( ! class_exists( 'HMDIA_Registration_Account_Icons' ) ) {
            return;
        }
        ?>
        <div class="sav-account-icon-popover" data-sav-account-icon-popover hidden aria-hidden="true" role="dialog" aria-label="<?php esc_attr_e( 'Choose navigation icon', 'hmdia-login-registration' ); ?>">
            <div class="sav-account-icon-popover-head">
                <strong><?php esc_html_e( 'Choose icon', 'hmdia-login-registration' ); ?></strong>
                <button type="button" class="sav-account-icon-popover-close" data-sav-account-icon-close aria-label="<?php esc_attr_e( 'Close icon picker', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
            </div>
            <div class="sav-account-icon-grid" role="listbox" aria-label="<?php esc_attr_e( 'Lucide icons', 'hmdia-login-registration' ); ?>">
                <?php foreach ( HMDIA_Registration_Account_Icons::choices() as $icon_name => $icon_data ) : ?>
                    <button type="button" class="sav-account-icon-option" data-sav-account-icon-option data-sav-account-icon-name="<?php echo esc_attr( $icon_name ); ?>" role="option" aria-selected="false" title="<?php echo esc_attr( $icon_data['label'] ); ?>">
                        <span data-sav-account-icon-option-svg><?php echo wp_kses( HMDIA_Registration_Account_Icons::svg( $icon_name, 'sav-account-lucide' ), HMDIA_Registration_Security::allowed_ui_html() ); ?></span>
                        <span class="screen-reader-text"><?php echo esc_html( $icon_data['label'] ); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * One Account navigation builder for built-in sections, custom shortcode
     * sections and action buttons. Every row participates in the same order.
     */
    private function account_navigation_builder_field() {
        $builtin = array(
            'profile'  => array( 'name' => 'account_profile_label',  'show' => 'account_show_profile',  'label' => __( 'Profile', 'hmdia-login-registration' ),  'shortcode' => '[hmdia_account_profile]',  'icon' => 'account_profile_icon',  'default_icon' => 'user' ),
            'password' => array( 'name' => 'account_password_label', 'show' => 'account_show_password', 'label' => __( 'Password', 'hmdia-login-registration' ), 'shortcode' => '[hmdia_account_password]', 'icon' => 'account_password_icon', 'default_icon' => 'lock' ),
            'security' => array( 'name' => 'account_security_label', 'show' => 'account_show_security', 'label' => __( 'Security', 'hmdia-login-registration' ), 'shortcode' => '[hmdia_account_security]', 'icon' => 'account_security_icon', 'default_icon' => 'shield' ),
            'sessions' => array( 'name' => 'account_sessions_label', 'show' => 'account_show_sessions', 'label' => __( 'Sessions', 'hmdia-login-registration' ), 'shortcode' => '[hmdia_account_sessions]', 'icon' => 'account_sessions_icon', 'default_icon' => 'monitor' ),
        );
        $rows = array();
        foreach ( $builtin as $key => $item ) {
            $rows[ $key ] = array( 'kind' => 'builtin', 'key' => $key, 'item' => $item );
        }
        $rows['logout'] = array( 'kind' => 'logout' );

        // Official add-ons may expose their Account navigation in the same
        // builder without changing Core authentication/account runtime logic.
        $filtered_rows = apply_filters( 'hmdia_account_navigation_builder_rows', $rows );
        if ( is_array( $filtered_rows ) ) {
            $rows = $filtered_rows;
        }

        $order = self::get( 'account_navigation_order' );
        $order = is_array( $order ) ? array_values( $order ) : array();
        $separators_enabled = self::account_navigation_separators_enabled();
        if ( $separators_enabled ) {
            foreach ( self::account_navigation_separator_tokens( $order ) as $token ) {
                $rows[ $token ] = array( 'kind' => 'separator' );
            }
        }
        $normalized_order = array();
        foreach ( $order as $token ) {
            $token = sanitize_text_field( (string) $token );
            if ( isset( $rows[ $token ] ) && ! in_array( $token, $normalized_order, true ) ) {
                $normalized_order[] = $token;
            }
        }
        $builtin_order = self::get( 'account_builtin_nav_order' );
        $builtin_order = is_array( $builtin_order ) ? array_values( $builtin_order ) : array_keys( $builtin );
        foreach ( $builtin_order as $key ) {
            $key = sanitize_key( (string) $key );
            if ( isset( $rows[ $key ] ) && ! in_array( $key, $normalized_order, true ) ) {
                $normalized_order[] = $key;
            }
        }
        $trailing_order = array_values( array_intersect( self::account_navigation_trailing_tokens(), array_keys( $rows ) ) );
        foreach ( array_keys( $rows ) as $token ) {
            if ( ! in_array( $token, $normalized_order, true ) ) {
                if ( ! $trailing_order && isset( $rows[ $token ]['kind'] ) && 'addon' === $rows[ $token ]['kind'] ) {
                    $logout_index = array_search( 'logout', $normalized_order, true );
                    if ( false !== $logout_index ) {
                        array_splice( $normalized_order, $logout_index, 0, array( $token ) );
                        continue;
                    }
                }
                $normalized_order[] = $token;
            }
        }
        $normalized_order = self::account_navigation_display_order( $normalized_order );
        if ( $separators_enabled ) {
            foreach ( self::account_navigation_separator_tokens( $normalized_order ) as $token ) {
                $rows[ $token ] = array( 'kind' => 'separator' );
            }
        }
        $normalized_order = array_values( array_intersect( $normalized_order, array_keys( $rows ) ) );
        $normalized_order = array_merge( array_diff( $normalized_order, $trailing_order ), $trailing_order );
        $first_trailing_token = $trailing_order[0] ?? null;
        $advanced_builder = HMDIA_Registration_Features::available( 'advanced-account-builder' );
        $visibility_rules = $advanced_builder ? (array) self::get( 'account_navigation_visibility' ) : array();
        ?>
        <div class="sav-account-navigation-builder" data-sav-account-navigation-builder>
            <div class="sav-account-navigation-rows" data-sav-account-navigation-rows>
                <?php foreach ( $normalized_order as $token ) : $row = $rows[ $token ]; ?>
                    <?php if ( $token === $first_trailing_token ) : ?>
            </div>
            <div class="sav-account-navigation-rows">
                    <?php endif; ?>
                    <?php $fixed_position = in_array( $token, $trailing_order, true ); ?>
                    <?php if ( 'builtin' === $row['kind'] ) : $key = $row['key']; $item = $row['item']; ?>
                        <div class="sav-account-navigation-row sav-account-builtin-nav-row <?php echo 'password' === $key && self::get( 'passwordless_enabled' ) ? 'sav-password-option-disabled' : ''; ?>" draggable="false" data-sav-account-builder-row data-sav-account-kind="builtin" data-sav-account-order-token="<?php echo esc_attr( $key ); ?>" data-sav-account-builtin-nav-row data-sav-account-builtin-key="<?php echo esc_attr( $key ); ?>" <?php echo 'password' === $key ? 'data-sav-password-option' : ''; ?>>
                            <input type="hidden" name="sav[account_navigation_order][]" value="<?php echo esc_attr( $key ); ?>" data-sav-account-order-input>
                            <input type="hidden" name="sav[account_builtin_nav_order][]" value="<?php echo esc_attr( $key ); ?>">
                            <?php if ( $fixed_position ) : ?>
                                <?php $this->render_fixed_account_navigation_position(); ?>
                            <?php else : ?>
                                <span class="sav-account-nav-drag-handle" draggable="true" data-sav-account-nav-drag-handle role="button" tabindex="0" title="<?php esc_attr_e( 'Drag to reorder', 'hmdia-login-registration' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: item label. */ __( 'Drag to reorder %s navigation', 'hmdia-login-registration' ), $item['label'] ) ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></span>
                            <?php endif; ?>
                            <?php $this->account_icon_picker_field( 'sav[' . $item['icon'] . ']', self::get( $item['icon'] ), $item['default_icon'] ); ?>
                            <label class="sav-field"><span><?php echo esc_html( $item['label'] . ' label' ); ?></span><input type="text" maxlength="60" name="sav[<?php echo esc_attr( $item['name'] ); ?>]" value="<?php echo esc_attr( self::get( $item['name'] ) ); ?>"></label>
                            <label class="sav-field sav-account-fixed-shortcode"><span><?php esc_html_e( 'Shortcode', 'hmdia-login-registration' ); ?></span><input type="text" value="<?php echo esc_attr( $item['shortcode'] ); ?>" readonly aria-readonly="true" spellcheck="false"></label>
                            <?php self::render_account_navigation_visibility( 'sav[account_navigation_visibility][' . $key . ']', $visibility_rules[ $key ] ?? array(), ! $advanced_builder ); ?>
                            <label class="sav-account-builder-active"><span><?php esc_html_e( 'Active', 'hmdia-login-registration' ); ?></span><span class="sav-switch"><input type="checkbox" name="sav[<?php echo esc_attr( $item['show'] ); ?>]" value="1" <?php checked( self::get( $item['show'] ), 1 ); ?>><i></i></span></label>
                        </div>
                    <?php elseif ( 'addon' === $row['kind'] ) :
                        $addon_key = isset( $row['addon_key'] ) ? sanitize_key( (string) $row['addon_key'] ) : '';
                        $addon_label = isset( $row['label'] ) ? (string) $row['label'] : '';
                        $addon_shortcode = isset( $row['shortcode'] ) ? (string) $row['shortcode'] : '';
                        $addon_active = ! empty( $row['active'] );
                        $addon_icon = isset( $row['icon'] ) ? $row['icon'] : 'briefcase';
                        $addon_name_label = $addon_label
                            ? sprintf(
                                /* translators: %s: current navigation name. */
                                __( 'Navigation name for %s', 'hmdia-login-registration' ),
                                $addon_label
                            )
                            : __( 'Navigation name', 'hmdia-login-registration' );
                    ?>
                        <div class="sav-account-navigation-row sav-account-addon-nav-row" draggable="false" data-sav-account-builder-row data-sav-account-kind="addon" data-sav-account-order-token="<?php echo esc_attr( $token ); ?>">
                            <input type="hidden" name="sav[account_navigation_order][]" value="<?php echo esc_attr( $token ); ?>" data-sav-account-order-input>
                            <span class="sav-account-nav-drag-handle" draggable="true" data-sav-account-nav-drag-handle role="button" tabindex="0" title="<?php esc_attr_e( 'Drag to reorder', 'hmdia-login-registration' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: addon label. */ __( 'Drag to reorder %s navigation', 'hmdia-login-registration' ), $addon_label ) ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></span>
                            <?php $this->account_icon_picker_field( 'sav[account_addon_nav][' . $addon_key . '][icon]', $addon_icon, 'briefcase' ); ?>
                            <label class="sav-field">
                                <span><?php esc_html_e( 'Label', 'hmdia-login-registration' ); ?></span>
                                <input type="text" maxlength="60" name="sav[account_addon_nav][<?php echo esc_attr( $addon_key ); ?>][label]" value="<?php echo esc_attr( $addon_label ); ?>" aria-label="<?php echo esc_attr( $addon_name_label ); ?>">
                            </label>
                            <label class="sav-field sav-account-fixed-shortcode"><span><?php echo esc_html( $row['destination_label'] ?? __( 'Shortcode', 'hmdia-login-registration' ) ); ?></span><input type="text" value="<?php echo esc_attr( $addon_shortcode ); ?>" readonly aria-readonly="true" spellcheck="false"></label>
                            <?php self::render_account_navigation_visibility( 'sav[account_navigation_visibility][' . $token . ']', $visibility_rules[ $token ] ?? array(), ! $advanced_builder ); ?>
                            <label class="sav-account-builder-active"><span><?php esc_html_e( 'Active', 'hmdia-login-registration' ); ?></span><span class="sav-switch"><input type="checkbox" name="sav[account_addon_nav][<?php echo esc_attr( $addon_key ); ?>][active]" value="1" <?php checked( $addon_active ); ?>><i></i></span></label>
                        </div>
                    <?php elseif ( 'separator' === $row['kind'] && $separators_enabled ) : ?>
                        <?php $this->render_account_navigation_separator( $token ); ?>
                    <?php elseif ( 'logout' === $row['kind'] ) : ?>
                        <div class="sav-account-navigation-row sav-account-logout-row" draggable="false" data-sav-account-builder-row data-sav-account-kind="logout" data-sav-account-order-token="logout">
                            <input type="hidden" name="sav[account_navigation_order][]" value="logout" data-sav-account-order-input>
                            <?php if ( $fixed_position ) : ?>
                                <?php $this->render_fixed_account_navigation_position(); ?>
                            <?php else : ?>
                                <span class="sav-account-nav-drag-handle" draggable="true" data-sav-account-nav-drag-handle role="button" tabindex="0" title="<?php esc_attr_e( 'Drag to reorder', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Drag to reorder Log out button', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></span>
                            <?php endif; ?>
                            <?php $this->account_icon_picker_field( 'sav[account_logout_icon]', self::get( 'account_logout_icon' ), 'log-out' ); ?>
                            <label class="sav-field"><span><?php esc_html_e( 'Log out label', 'hmdia-login-registration' ); ?></span><input type="text" maxlength="60" name="sav[account_logout_label]" value="<?php echo esc_attr( self::get( 'account_logout_label' ) ); ?>"></label>
                            <label class="sav-field sav-account-fixed-shortcode"><span><?php esc_html_e( 'Action', 'hmdia-login-registration' ); ?></span><span class="sav-account-logout-preview"><?php echo wp_kses( class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::svg( self::get( 'account_logout_icon' ), 'sav-account-lucide' ) : '', HMDIA_Registration_Security::allowed_ui_html() ); ?><?php esc_html_e( 'Secure log out', 'hmdia-login-registration' ); ?></span></label>
                            <label class="sav-account-builder-active"><span><?php esc_html_e( 'Active', 'hmdia-login-registration' ); ?></span><span class="sav-switch"><input type="checkbox" name="sav[account_show_logout]" value="1" <?php checked( self::get( 'account_show_logout' ), 1 ); ?>><i></i></span></label>
                        </div>
                    <?php else : do_action( 'hmdia_registration_account_builder_row', $row, function ( $name, $value, $fallback ) { $this->account_icon_picker_field( $name, $value, $fallback ); } ); endif; ?>
                <?php endforeach; ?>
            </div>
            <div class="sav-account-navigation-add-actions">
                <?php do_action( 'hmdia_registration_account_builder_additions', function ( $name, $value, $fallback ) { $this->account_icon_picker_field( $name, $value, $fallback ); } ); ?>
            </div>
            <?php
            $insert_choices = array(
                'nav'    => array( __( 'Add navigation', 'hmdia-login-registration' ), 'list-view' ),
                'button' => array( __( 'Add button', 'hmdia-login-registration' ), 'external' ),
            );
            ?>
            <div id="<?php echo esc_attr( wp_unique_id( 'hmdia-account-add-' ) ); ?>" class="ui-add-field-menu hmdia-builder-add-popup" role="group" tabindex="-1" aria-label="<?php esc_attr_e( 'Add Account navigation item', 'hmdia-login-registration' ); ?>"
                data-sav-account-insert-menu data-add-between="<?php esc_attr_e( 'Add navigation item between rows', 'hmdia-login-registration' ); ?>" data-add-end="<?php esc_attr_e( 'Add navigation item at the end', 'hmdia-login-registration' ); ?>"
                data-add-unavailable="<?php esc_attr_e( 'This option requires an available HMDIA Pro Account builder.', 'hmdia-login-registration' ); ?>"
                data-separator-limit="<?php echo esc_attr( self::ACCOUNT_NAVIGATION_SEPARATOR_LIMIT ); ?>" data-separator-limit-message="<?php esc_attr_e( 'The Account has reached its separator limit.', 'hmdia-login-registration' ); ?>" hidden>
                <?php foreach ( $insert_choices as $type => $choice ) : ?>
                    <div class="sav-help-menu-option">
                        <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="<?php echo esc_attr( $type ); ?>" <?php disabled( ! $advanced_builder ); ?>><span class="dashicons dashicons-<?php echo esc_attr( $choice[1] ); ?>" aria-hidden="true"></span><strong><?php echo esc_html( $choice[0] ); ?></strong></button>
                        <?php if ( ! $advanced_builder ) : ?><span class="sav-pro-badge" data-sav-pro-feature="<?php echo esc_attr( $choice[0] ); ?>">PRO</span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if ( $separators_enabled ) : ?>
                    <div class="sav-help-menu-option">
                        <button type="button" class="ui-add-field-menu-option" data-hmdia-insert-choice="separator"><span class="dashicons dashicons-minus" aria-hidden="true"></span><strong><?php esc_html_e( 'Add separator', 'hmdia-login-registration' ); ?></strong></button>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ( $separators_enabled ) : ?>
                <template data-sav-account-separator-template><?php $this->render_account_navigation_separator( '' ); ?></template>
            <?php endif; ?>
            <?php if ( has_action( 'hmdia_account_builder_additions' ) && ! has_action( 'hmdia_registration_account_builder_additions' ) ) : ?>
                <p class="description"><?php esc_html_e( 'Update HMDIA Pro to edit and display saved custom Account navigation and buttons. Your saved configuration is retained.', 'hmdia-login-registration' ); ?></p>
            <?php endif; ?>
            <?php $this->account_icon_picker_popover(); ?>
            <?php if ( ! $advanced_builder ) : $this->render_account_role_previews(); endif; ?>
        </div>
        <?php
    }

    /** Render the shared role controls for built-in and provider navigation rows. */
    public static function render_account_navigation_visibility( $name, $item = array(), $locked = false ) {
        $limited = ! $locked && 'roles' === ( $item['visibility'] ?? 'all' );
        $roles = (array) ( $item['roles'] ?? array() );
        ?>
        <fieldset class="sav-field sav-account-role-visibility" data-sav-account-visibility <?php disabled( $locked ); ?>>
            <legend><span class="sav-account-role-heading">
                <?php esc_html_e( 'Visible to', 'hmdia-login-registration' ); ?>
                <?php if ( $locked ) : ?><span class="sav-pro-badge" data-sav-pro-feature="<?php esc_attr_e( 'Account navigation role visibility', 'hmdia-login-registration' ); ?>">PRO</span><?php endif; ?>
            </span></legend>
            <div class="sav-account-role-option-line">
                <label class="sav-account-role-option">
                    <input type="radio" value="all" <?php checked( ! $limited ); ?> <?php if ( ! $locked ) : ?>name="<?php echo esc_attr( $name . '[visibility]' ); ?>"<?php endif; ?>>
                    <?php esc_html_e( 'All signed-in users', 'hmdia-login-registration' ); ?>
                </label>
                <label class="sav-account-role-option">
                    <input type="radio" value="roles" <?php checked( $limited ); ?> <?php if ( ! $locked ) : ?>name="<?php echo esc_attr( $name . '[visibility]' ); ?>"<?php endif; ?>>
                    <?php esc_html_e( 'Selected roles', 'hmdia-login-registration' ); ?>
                </label>
            </div>
            <?php if ( ! $locked ) : ?>
                <label class="sav-account-role-picker">
                    <span><?php esc_html_e( 'Roles', 'hmdia-login-registration' ); ?></span>
                    <select name="<?php echo esc_attr( $name . '[roles][]' ); ?>" multiple size="4" data-sav-native-select data-sav-account-visibility-roles>
                        <?php foreach ( wp_roles()->get_names() as $slug => $label ) : ?>
                            <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( in_array( $slug, $roles, true ) ); ?>><?php echo esc_html( translate_user_role( $label ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
        </fieldset>
        <?php
    }

    /** Show disabled examples of the role controls within the Free navigation list. */
    private function render_account_role_previews() {
        $examples = array(
            'nav'    => array(
                'title'       => __( 'Custom navigation preview', 'hmdia-login-registration' ),
                'label'       => __( 'Navigation label', 'hmdia-login-registration' ),
                'name'        => __( 'Member resources', 'hmdia-login-registration' ),
                'destination' => __( 'Shortcode', 'hmdia-login-registration' ),
                'value'       => '[member_resources]',
                'icon'        => 'list-view',
            ),
            'button' => array(
                'title'       => __( 'Custom button preview', 'hmdia-login-registration' ),
                'label'       => __( 'Button label', 'hmdia-login-registration' ),
                'name'        => __( 'Order history', 'hmdia-login-registration' ),
                'destination' => __( 'URL', 'hmdia-login-registration' ),
                'value'       => '/my-account/orders/',
                'icon'        => 'external',
            ),
        );
        ?>
        <div class="sav-account-navigation-rows sav-account-role-previews">
            <?php foreach ( $examples as $kind => $example ) : ?>
                <details class="sav-account-navigation-row sav-account-compact-row sav-account-role-preview" data-sav-account-role-preview="<?php echo esc_attr( $kind ); ?>">
                    <summary class="sav-account-row-header">
                        <span class="sav-account-row-summary-icon" aria-hidden="true"><span class="dashicons dashicons-<?php echo esc_attr( $example['icon'] ); ?>"></span></span>
                        <strong class="sav-account-row-title"><?php echo esc_html( $example['title'] ); ?></strong>
                        <span class="sav-account-row-edit" aria-hidden="true"><span class="dashicons dashicons-arrow-down-alt2"></span></span>
                    </summary>
                    <div class="sav-account-row-editor">
                        <label class="sav-field"><span><?php echo esc_html( $example['label'] ); ?></span><input type="text" value="<?php echo esc_attr( $example['name'] ); ?>" disabled></label>
                        <label class="sav-field"><span><?php echo esc_html( $example['destination'] ); ?></span><input type="text" value="<?php echo esc_attr( $example['value'] ); ?>" disabled></label>
                        <?php self::render_account_navigation_visibility( '', array(), true ); ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /** Let providers supply an initial order while keeping live preview edits authoritative. */
    public static function account_navigation_display_order( $order ) {
        return (array) apply_filters( 'hmdia_account_navigation_builder_order', $order, self::account_navigation_has_preview_order() );
    }

    public static function account_navigation_has_preview_order() {
        return isset( self::$preview_overrides[ get_current_blog_id() ]['account_navigation_order'] );
    }

    /** Existing stores can also have a saved order from before the portal defaults. */
    public static function account_portal_has_saved_order( $settings, $store_prefix ) {
        $order = array_values( array_filter( (array) ( $settings['account_navigation_order'] ?? array() ), 'is_string' ) );
        foreach ( $order as $token ) {
            if ( 0 === strpos( $token, $store_prefix ) || preg_match( '/^(?:nav|button|separator):/', $token ) ) {
                return true;
            }
        }
        $security = array_search( 'security', $order, true );
        $google = array_search( 'addon:google', $order, true );
        if ( false !== $security && false !== $google && $google !== $security + 1 ) {
            return true;
        }
        $builtin = self::defaults()['account_navigation_order'];
        return array_values( array_intersect( $order, $builtin ) ) !== array_values( array_intersect( $builtin, $order ) );
    }

    /** Build the starting order for either storefront from its available tabs. */
    public static function account_portal_default_order( $order, $store_tokens ) {
        $profile = array_intersect( array( 'profile' ), $order );
        $store = array_intersect( $store_tokens, $order );
        $tail = array_intersect( array( 'password', 'security', 'addon:google', 'sessions', 'logout' ), $order );
        $other = array_diff( $order, $profile, $store, $tail, array( 'separator:hmdia_store_start', 'separator:hmdia_store_end' ) );
        $separators = $store && self::account_navigation_separators_enabled();
        return array_merge(
            $profile,
            $separators && $profile ? array( 'separator:hmdia_store_start' ) : array(),
            $other,
            $store,
            $separators && $tail ? array( 'separator:hmdia_store_end' ) : array(),
            $tail
        );
    }

    /** Assemble the same order for storefront requests and the live preview. */
    public static function account_portal_items( $items, $store_items, $settings, $use_default ) {
        $by_token = array();
        foreach ( $items as $item ) {
            $token = 'logout' === $item['type'] ? 'logout' : ( $item['hmdia_builder_token'] ?? $item['order_token'] ?? $item['key'] ?? '' );
            $by_token[ $token ][] = $item;
        }
        foreach ( $store_items as $token => $item ) {
            $item['hmdia_builder_token'] = $token;
            $by_token[ $token ][] = $item;
        }
        $saved = array_filter( (array) ( $settings['account_navigation_order'] ?? array() ), 'is_string' );
        $visible_tokens = array_merge( array_keys( $by_token ), self::account_navigation_separator_tokens( $saved ) );
        $order = array_values( array_intersect( $saved, $visible_tokens ) );
        foreach ( array_diff( array_keys( $by_token ), $order ) as $token ) {
            $logout = array_search( 'logout', $order, true );
            if ( false !== $logout && 0 === strpos( $token, 'addon:' ) ) {
                array_splice( $order, $logout, 0, array( $token ) );
            } else {
                $order[] = $token;
            }
        }
        if ( $use_default ) {
            $order = self::account_portal_default_order( $order, array_keys( $store_items ) );
        }
        if ( self::account_navigation_separators_enabled() ) {
            foreach ( self::account_navigation_separator_tokens( $order ) as $token ) {
                $by_token[ $token ] = array( array( 'type' => 'separator', 'hmdia_builder_token' => $token ) );
            }
        }
        $ordered = array();
        foreach ( array_unique( $order ) as $token ) {
            array_push( $ordered, ...( $by_token[ $token ] ?? array() ) );
        }
        return $ordered;
    }

    private function render_fixed_account_navigation_position() {
        ?>
        <span class="sav-account-nav-drag-handle sav-account-nav-fixed" title="<?php esc_attr_e( 'Fixed position in this account layout', 'hmdia-login-registration' ); ?>">
            <span class="dashicons dashicons-lock" aria-hidden="true"></span>
            <span class="screen-reader-text"><?php esc_html_e( 'Fixed position in this account layout', 'hmdia-login-registration' ); ?></span>
        </span>
        <?php
    }

    private function render_account_navigation_separator( $token ) {
        ?>
        <div class="sav-account-navigation-row sav-account-separator-row" data-sav-account-builder-row data-sav-account-kind="separator" data-sav-account-order-token="<?php echo esc_attr( $token ); ?>">
            <input type="hidden" name="sav[account_navigation_order][]" value="<?php echo esc_attr( $token ); ?>" data-sav-account-order-input>
            <button type="button" class="sav-account-nav-drag-handle" draggable="true" data-sav-account-nav-drag-handle title="<?php esc_attr_e( 'Drag to reorder', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Reorder separator', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></button>
            <span class="sav-account-separator-label"><?php esc_html_e( 'Separator', 'hmdia-login-registration' ); ?></span>
            <button type="button" class="button sav-account-builder-remove sav-danger-action" data-sav-account-row-remove aria-label="<?php esc_attr_e( 'Remove separator', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
        </div>
        <?php
    }

    public static function account_navigation_separators_enabled() {
        return (bool) apply_filters( 'hmdia_account_navigation_separators_enabled', true );
    }

    /** Distinct divider IDs are stored in the shared navigation order. */
    public static function account_navigation_separator_tokens( $order ) {
        $tokens = array();
        foreach ( (array) $order as $token ) {
            if ( ! is_string( $token ) || ! preg_match( '/\Aseparator:[a-z0-9_-]{1,64}\z/', $token ) ) {
                continue;
            }
            $tokens[ $token ] = $token;
            if ( count( $tokens ) >= self::ACCOUNT_NAVIGATION_SEPARATOR_LIMIT ) {
                break;
            }
        }
        return array_values( $tokens );
    }

    private static function account_navigation_trailing_tokens() {
        $tokens = (array) apply_filters( 'hmdia_account_navigation_trailing_tokens', array() );
        return array_values( array_unique( array_intersect( $tokens, self::defaults()['account_navigation_order'] ) ) );
    }

    /** Keep the stored positions of tabs whose editor positions are set by an add-on. */
    private static function preserve_account_navigation_positions( $order, $previous_order ) {
        $trailing_tokens = self::account_navigation_trailing_tokens();
        if ( ! $trailing_tokens ) {
            return $order;
        }

        $next_token = null;
        foreach ( array_reverse( $previous_order ) as $token ) {
            $position = array_search( $token, $order, true );
            if ( false === $position ) {
                continue;
            }
            if ( in_array( $token, $trailing_tokens, true ) ) {
                array_splice( $order, $position, 1 );
                $next_position = null === $next_token ? count( $order ) : array_search( $next_token, $order, true );
                array_splice( $order, $next_position, 0, array( $token ) );
            }
            $next_token = $token;
        }
        return $order;
    }

    private function duration_field( $name, $label, $help = '' ) {
        $value = absint( self::get( $name . '_duration' ) );
        $unit  = self::get( $name . '_unit' );
        ?>
        <label class="sav-field sav-duration-field"><span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span><?php $this->field_info_help( $name, $label, $help ); ?></span>
            <span class="sav-duration-control">
                <input type="number" name="sav[<?php echo esc_attr( $name . '_duration' ); ?>]" value="<?php echo esc_attr( $value ); ?>" min="0" max="10000" />
                <select name="sav[<?php echo esc_attr( $name . '_unit' ); ?>]" aria-label="<?php esc_attr_e( 'Session duration unit', 'hmdia-login-registration' ); ?>">
                    <option value="minutes" <?php selected( $unit, 'minutes' ); ?>>Minutes</option>
                    <option value="hours" <?php selected( $unit, 'hours' ); ?>>Hours</option>
                    <option value="days" <?php selected( $unit, 'days' ); ?>>Days</option>
                </select>
            </span>
            
        </label>
        <?php
    }

    private function textarea( $name, $label, $help = '', $rows = 8, $placeholder = '' ) {
        ?>
        <label class="sav-field sav-field-full"><span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span><?php $this->field_info_help( $name, $label, $help ); ?></span>
            <textarea name="sav[<?php echo esc_attr( $name ); ?>]" rows="<?php echo esc_attr( $rows ); ?>"<?php echo '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : ''; ?>><?php echo esc_textarea( self::get( $name ) ); ?></textarea>
            
        </label>
        <?php
    }

    private function email_editor( $name, $label, $help = '', $rows = 9, $content = null ) {
        $editor_id = 'sav_' . sanitize_key( $name ) . '_editor';
        ?>
        <div class="sav-field sav-field-full sav-email-editor" data-sav-editor-id="<?php echo esc_attr( $editor_id ); ?>">
            <span class="sav-editor-label sav-option-label-line"><span><?php echo esc_html( $label ); ?></span><?php $this->field_info_help( $name, $label, $help ); ?></span>
            <?php
            $this->render_dashboard_editor(
                $content ?? self::get( $name ),
                $editor_id,
                array(
                    'textarea_name' => 'sav[' . $name . ']',
                    'textarea_rows' => max( 4, absint( $rows ) ),
                    'media_buttons' => true,
                    'quicktags'     => array( 'buttons' => '' ),
                    'tinymce'       => array(
                        'toolbar1' => 'formatselect,fontsizeselect,bold,italic,underline,forecolor,link,unlink,bullist,numlist,alignleft,aligncenter,alignright',
                        'toolbar2' => 'strikethrough,blockquote,hr,pastetext,removeformat,outdent,indent,undo,redo,fullscreen,wp_help',
                        'fontsize_formats' => '10px 11px 12px 13px 14px 15px 16px 18px 20px 22px 24px 28px 32px 36px 40px 48px',
                    ),
                )
            );
            ?>
            
        </div>
        <?php
    }

    private function tab_toolbar( $title, $section, $all = false ) {
        // Per-tab titles were intentionally removed in v1.9.13.
    }

    private function tab_reset_footer( $section, $all = false ) {
        $reset_type = $all ? 'all' : 'tab';
        if ( $all ) {
            $label = __( 'Reset all settings', 'hmdia-login-registration' );
        } else {
            $section_labels = array(
                'general' => __( 'General', 'hmdia-login-registration' ),
                'forms'   => __( 'Forms', 'hmdia-login-registration' ),
                'emails'  => __( 'Emails', 'hmdia-login-registration' ),
                'account' => __( 'Account', 'hmdia-login-registration' ),
                'css'     => __( 'CSS', 'hmdia-login-registration' ),
                'license' => __( 'License', 'hmdia-login-registration' ),
            );
            $section_label = isset( $section_labels[ $section ] ) ? $section_labels[ $section ] : ucfirst( (string) $section );
            $label = sprintf( /* translators: 1: section label. */ __( 'Reset %s settings', 'hmdia-login-registration' ), $section_label );
        }
        ?>
        <div class="sav-tab-reset-footer">
            <button type="button" class="button sav-reset-tab sav-tab-bottom-reset sav-danger-action<?php echo $all ? ' sav-reset-all' : ''; ?>" data-sav-reset="<?php echo esc_attr( $reset_type ); ?>" data-sav-reset-section="<?php echo esc_attr( $all ? 'all' : $section ); ?>">
                <span class="dashicons dashicons-update" aria-hidden="true"></span><span><?php echo esc_html( $label ); ?></span>
            </button>
        </div>
        <?php
    }

    private function box_values_field( $base, $label, $items, $max = 80, $help = '' ) {
        $half_width = in_array( strtolower( $label ), array( 'padding', 'margin', 'border size' ), true );
        ?>
        <div class="sav-field sav-field-full sav-box-values-field<?php echo $half_width ? ' sav-box-values-half' : ''; ?>">
            <span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span><?php $this->field_info_help( $base, $label, $help ); ?></span>
            <div class="sav-box-values-control">
                <?php foreach ( $items as $suffix => $item_label ) : ?>
                    <label>
                        <small><?php echo esc_html( $item_label ); ?></small>
                        <input type="number" name="sav[<?php echo esc_attr( $base . '_' . $suffix ); ?>]" value="<?php echo esc_attr( absint( self::get( $base . '_' . $suffix ) ) ); ?>" min="0" max="<?php echo esc_attr( $max ); ?>" />
                    </label>
                <?php endforeach; ?>
            </div>
            
        </div>
        <?php
    }

    private function padding_field( $base, $label = 'Padding', $max = 80 ) {
        $this->box_values_field( $base, $label, array( 'top' => 'Top', 'right' => 'Right', 'bottom' => 'Bottom', 'left' => 'Left' ), $max, '' );
    }

    private function radius_field( $base, $label = 'Border radius', $max = 60 ) {
        $this->box_values_field( $base, $label, array( 'top_left' => 'Top left', 'top_right' => 'Top right', 'bottom_right' => 'Bottom right', 'bottom_left' => 'Bottom left' ), $max, '' );
    }

    /**
     * Keep the retired per-form appearance values in the Settings request.
     *
     * Reusable design templates now own the visible appearance editor, but the
     * historical keys remain valuable rollback data. The main sanitizer starts
     * from defaults on every save, so omitting these inputs would silently
     * replace an existing site's old design even though runtime no longer reads
     * it. Submit the current values invisibly until the rollback window closes.
     */
    private function legacy_form_design_inputs( $prefix ) {
        $prefix = 'reg' === sanitize_key( (string) $prefix ) ? 'reg' : 'login';
        $keys = array(
            'max_width', 'max_width_unit', 'primary', 'background', 'text', 'muted', 'border',
            'radius', 'radius_top_left', 'radius_top_right', 'radius_bottom_right', 'radius_bottom_left',
            'label_font_size', 'label_font_weight', 'label_color',
            'label_margin_top', 'label_margin_right', 'label_margin_bottom', 'label_margin_left',
            'required_icon_color',
            'field_background', 'field_text', 'field_font_size', 'field_border_color',
            'field_border_width_top', 'field_border_width_right', 'field_border_width_bottom', 'field_border_width_left',
            'field_padding_top', 'field_padding_right', 'field_padding_bottom', 'field_padding_left',
            'field_margin_top', 'field_margin_right', 'field_margin_bottom', 'field_margin_left',
            'field_radius_top_left', 'field_radius_top_right', 'field_radius_bottom_right', 'field_radius_bottom_left',
            'button_background', 'button_hover_background', 'button_text_color', 'button_hover_text_color',
            'button_font_size', 'button_font_weight', 'button_margin_top', 'button_margin_bottom',
            'button_radius', 'button_radius_top_left', 'button_radius_top_right', 'button_radius_bottom_right', 'button_radius_bottom_left',
            'link_text_font_size', 'link_text_font_weight', 'link_text_color',
            'link_anchor_font_size', 'link_anchor_font_weight', 'link_anchor_color',
        );
        if ( 'reg' === $prefix ) {
            $keys = array_merge(
                $keys,
                array(
                    'terms_text_font_size', 'terms_text_color', 'terms_link_color',
                    'terms_checkbox_size', 'terms_checkbox_background', 'terms_checkbox_border_color',
                    'terms_checkbox_border_width', 'terms_checkbox_radius', 'terms_checkbox_checked_background',
                    'terms_checkbox_check_color', 'terms_margin_top', 'terms_margin_bottom',
                )
            );
        } else {
            $keys = array_merge(
                $keys,
                array(
                    'remember_font_size', 'remember_text_color', 'remember_checkbox_size',
                    'remember_checkbox_background', 'remember_checkbox_border_color',
                    'remember_checkbox_border_width', 'remember_checkbox_radius',
                    'remember_checkbox_checked_background', 'remember_checkbox_check_color',
                    'remember_margin_top', 'remember_margin_bottom',
                )
            );
        }
        $form_design = HMDIA_Registration_Forms::settings_for( HMDIA_Registration_Forms::active() );
        ?>
        <div hidden aria-hidden="true" data-sav-legacy-form-design="<?php echo esc_attr( $prefix ); ?>">
            <?php foreach ( $keys as $suffix ) : $key = $prefix . '_' . $suffix; ?>
                <input type="hidden" name="sav[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $form_design[ $key ] ?? '' ); ?>">
            <?php endforeach; ?>
            <input type="hidden" name="sav[<?php echo esc_attr( $prefix . '_shadow' ); ?>]" value="<?php echo ! empty( $form_design[ $prefix . '_shadow' ] ) ? '1' : '0'; ?>">
        </div>
        <?php
    }

    private function card_design_fields( $prefix, $include_align = true ) {
        ?>
        <div class="sav-email-design-groups">
            <div class="sav-email-setting-group">
                <h3><?php esc_html_e( 'Appearance', 'hmdia-login-registration' ); ?></h3>
                <div class="sav-grid two compact sav-control-grid">
                    <?php
                    $this->field( $prefix . '_background', __( 'Background', 'hmdia-login-registration' ), 'color' );
                    $this->field( $prefix . '_text', __( 'Text color', 'hmdia-login-registration' ), 'color' );
                    if ( $include_align ) {
                        $this->select_field( $prefix . '_align', __( 'Alignment', 'hmdia-login-registration' ), array( 'left' => 'Left', 'center' => 'Middle', 'right' => 'Right' ) );
                    }
                    ?>
                </div>
            </div>
            <div class="sav-email-setting-group">
                <h3><?php esc_html_e( 'Border', 'hmdia-login-registration' ); ?></h3>
                <input type="hidden" name="sav[<?php echo esc_attr( $prefix . '_border_width' ); ?>]" value="<?php echo esc_attr( self::get( $prefix . '_border_width' ) ); ?>" />
                <div class="sav-email-border-controls">
                    <div class="sav-email-border-widths">
                        <?php
                        $sides = array(
                            'top'    => __( 'Top', 'hmdia-login-registration' ),
                            'right'  => __( 'Right', 'hmdia-login-registration' ),
                            'bottom' => __( 'Bottom', 'hmdia-login-registration' ),
                            'left'   => __( 'Left', 'hmdia-login-registration' ),
                        );
                        foreach ( $sides as $side => $label ) {
                            $this->field( $prefix . '_border_' . $side . '_width', $label, 'number', '', array( 'min' => '0', 'max' => '10' ) );
                        }
                        ?>
                    </div>
                    <?php $this->field( $prefix . '_border_color', __( 'Color', 'hmdia-login-registration' ), 'color' ); ?>
                </div>
            </div>
            <div class="sav-email-setting-group sav-email-setting-group-wide">
                <div class="sav-email-box-pair">
                    <?php $this->radius_field( $prefix . '_radius', __( 'Border Radius', 'hmdia-login-registration' ) ); ?>
                    <?php $this->padding_field( $prefix . '_padding', __( 'Padding', 'hmdia-login-registration' ) ); ?>
                </div>
            </div>
        </div>
        <?php
    }

    /** Keep these controls in the main settings form even while the section is collapsed. */
    private function email_content_component_fields( $prefix, $label ) {
        $id = 'sav-design-' . $prefix;
        ?>
        <div class="sav-settings-fold sav-email-component-fold">
            <h3 class="sav-auth-fold-heading">
                <button type="button" class="sav-auth-fold-trigger" aria-expanded="true" aria-controls="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></button>
                <span class="sav-auth-fold-summary" data-sav-color-summary hidden></span>
                <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
            </h3>
            <div id="<?php echo esc_attr( $id ); ?>" class="sav-auth-fold-body">
                <div class="sav-grid two compact sav-control-grid">
                    <?php
                    $this->field( $prefix . '_background', __( 'Background color', 'hmdia-login-registration' ), 'color' );
                    $this->field( $prefix . '_text', __( 'Text color', 'hmdia-login-registration' ), 'color' );
                    ?>
                </div>
                <div class="sav-email-box-pair">
                    <?php $this->padding_field( $prefix . '_padding', __( 'Padding', 'hmdia-login-registration' ) ); ?>
                    <?php $this->radius_field( $prefix . '_radius', __( 'Border radius', 'hmdia-login-registration' ), 30 ); ?>
                </div>
            </div>
        </div>
        <?php
    }

    private function test_email_editor() {
        $editor_id = 'sav_test_email_body_editor';
        $body = '<h2>Test email</h2><p>This is a test email from {site_name}.</p><p>If you received this message, your WordPress email delivery is working.</p>';
        ?>
        <div class="sav-field sav-field-full sav-email-editor" data-sav-editor-id="<?php echo esc_attr( $editor_id ); ?>">
            <span class="sav-editor-label"><?php esc_html_e( 'Email body', 'hmdia-login-registration' ); ?></span>
            <?php
            $this->render_dashboard_editor(
                $body,
                $editor_id,
                array(
                    'textarea_name' => 'sav_test_email_body',
                    'textarea_rows' => 9,
                    'media_buttons' => true,
                    'quicktags'     => array( 'buttons' => '' ),
                    'tinymce'       => array(
                        'toolbar1' => 'formatselect,fontsizeselect,bold,italic,underline,forecolor,link,unlink,bullist,numlist,alignleft,aligncenter,alignright',
                        'toolbar2' => 'strikethrough,blockquote,hr,pastetext,removeformat,outdent,indent,undo,redo,fullscreen,wp_help',
                        'fontsize_formats' => '10px 11px 12px 13px 14px 15px 16px 18px 20px 22px 24px 28px 32px 36px 40px 48px',
                    ),
                )
            );
            ?>
        </div>
        <?php
    }

    private function email_variable_chips( $variables, $labels = array() ) {
        $variables = array_values( array_unique( array_filter( (array) $variables ) ) );
        if ( empty( $variables ) ) {
            return;
        }
        ?>
        <div class="sav-email-inline-vars" data-sav-email-variables>
            <span class="sav-email-inline-vars-label"><?php esc_html_e( 'Variables', 'hmdia-login-registration' ); ?></span>
            <div class="sav-email-variable-buttons">
                <?php foreach ( $variables as $variable ) : ?>
                    <?php $label = isset( $labels[ $variable ] ) ? $labels[ $variable ] : ''; ?>
                    <button type="button" class="sav-email-variable" data-sav-email-variable="<?php echo esc_attr( $variable ); ?>"<?php if ( $label ) : ?> title="<?php echo esc_attr( $variable ); ?>" aria-label="<?php echo esc_attr( $label . ' ' . $variable ); ?>"<?php endif; ?>><?php echo esc_html( $label ?: $variable ); ?></button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    private function email_live_preview( $type, $label = 'Email preview' ) {
        ?>
        <dialog class="sav-email-live-preview hmdia-preview-drawer" data-sav-email-live-preview aria-label="<?php echo esc_attr( $label ); ?>">
            <header class="sav-email-live-preview-toggle">
                <span class="sav-email-live-preview-toggle-copy">
                    <span><?php esc_html_e( 'Preview', 'hmdia-login-registration' ); ?></span>
                </span>
                <span class="sav-email-preview-toolbar-controls">
                    <span class="sav-preview-device-toggle" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'hmdia-login-registration' ); ?>">
                        <button type="button" class="active" data-sav-email-preview-device="desktop" aria-label="<?php esc_attr_e( 'Desktop preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Desktop', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-desktop" aria-hidden="true"></span></button>
                        <button type="button" data-sav-email-preview-device="mobile" aria-label="<?php esc_attr_e( 'Mobile preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Mobile', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span></button>
                    </span>
                    <button type="button" class="sav-preview-expand" data-sav-preview-expand data-sav-preview-title="<?php echo esc_attr( $label ); ?>" aria-label="<?php esc_attr_e( 'Open full email preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Open full preview', 'hmdia-login-registration' ); ?>"><span class="sav-preview-expand-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5"></path></svg></span></button>
                </span>
                <?php self::render_preview_drawer_close(); ?>
            </header>
            <div class="sav-email-live-preview-content">
                <small class="sav-email-live-preview-subject" data-sav-email-preview-subject></small>
                <div class="sav-email-live-preview-body">
                    <div class="sav-email-live-preview-state" data-sav-email-preview-state aria-live="polite"><?php esc_html_e( 'Loading preview…', 'hmdia-login-registration' ); ?></div>
                    <iframe class="sav-email-live-preview-frame" data-sav-email-preview-frame data-email-type="<?php echo esc_attr( $type ); ?>" title="<?php echo esc_attr( $label ); ?>" sandbox=""></iframe>
                </div>
            </div>
        </dialog>
        <?php
    }

    /**
     * Normalize email templates supplied by active HMDIA add-ons.
     *
     * Add-ons own storage, sanitization and delivery. Core owns only the
     * shared designer markup so every installed add-on follows the same UI.
     */
    private function addon_email_sources() {
        $registered = class_exists( 'HMDIA_Registration_Features' ) ? HMDIA_Registration_Features::email_types( array() ) : apply_filters( 'hmdia_email_types', array() );
        if ( ! is_array( $registered ) ) {
            return array();
        }

        $reserved_types = array(
            'canvas', 'logo', 'content', 'footer', 'test', 'test_email',
            'registration_otp', 'registration_link', 'registration', 'otp', 'login_link', 'login', 'reset',
            'password_changed', 'password_changed_admin', 'email_change_requested', 'email_change_confirm', 'email_change_completed',
            'approval_pending_user', 'approval_user', 'approval_rejected_user', 'account_deleted_user',
            'admin_registration', 'approval_admin', 'account_deleted_admin', 'admin_login', 'security_alert', 'temporary_access',
        );
        $sources = array();
        $source_order = 0;
        $used_input_names = array();
        $shared_field_owners = array();
        foreach ( array_slice( $registered, 0, 100, true ) as $raw_type => $definition ) {
            $type = sanitize_key( (string) $raw_type );
            if ( (string) $raw_type !== $type || '' === $type || in_array( $type, $reserved_types, true ) || ! is_array( $definition ) || empty( $definition['source'] ) || ! is_array( $definition['source'] ) ) {
                continue;
            }

            $raw_source_id = isset( $definition['source']['id'] ) ? (string) $definition['source']['id'] : '';
            $source_id = sanitize_key( $raw_source_id );
            $label     = isset( $definition['label'] ) ? sanitize_text_field( (string) $definition['label'] ) : '';
            $recipient = isset( $definition['recipient'] ) ? sanitize_key( (string) $definition['recipient'] ) : '';
            if ( $raw_source_id !== $source_id || '' === $source_id || in_array( $source_id, array( 'design', 'core' ), true ) || '' === $label || ! in_array( $recipient, array( 'user', 'admin' ), true ) ) {
                continue;
            }

            $source_label = isset( $definition['source']['label'] ) ? sanitize_text_field( (string) $definition['source']['label'] ) : '';
            if ( '' === $source_label ) {
                continue;
            }

            if ( ! isset( $sources[ $source_id ] ) ) {
                $icon = isset( $definition['source']['icon'] ) ? sanitize_html_class( (string) $definition['source']['icon'] ) : 'dashicons-admin-plugins';
                if ( 0 !== strpos( $icon, 'dashicons-' ) ) {
                    $icon = 'dashicons-admin-plugins';
                }
                $sources[ $source_id ] = array(
                    'id'        => $source_id,
                    'label'     => $source_label,
                    'icon'      => $icon,
                    'priority'  => isset( $definition['source']['priority'] ) ? max( -1000, min( 1000, (int) $definition['source']['priority'] ) ) : 50,
                    'order'     => $source_order++,
                    'badge'     => isset( $definition['source']['badge'] ) ? sanitize_text_field( (string) $definition['source']['badge'] ) : __( 'ADD-ON', 'hmdia-login-registration' ),
                    'templates' => array(),
                );
            }

            $input_names = isset( $definition['input_names'] ) && is_array( $definition['input_names'] ) ? $definition['input_names'] : array();
            $input_names_valid = true;
            $definition_input_names = array();
            foreach ( array( 'active', 'subject', 'body' ) as $required_name ) {
                $candidate = isset( $input_names[ $required_name ] ) && is_scalar( $input_names[ $required_name ] ) ? (string) $input_names[ $required_name ] : '';
                $matched = strlen( $candidate ) <= 190 && preg_match( '/^([A-Za-z_][A-Za-z0-9_-]*)(?:\[[A-Za-z0-9_-]+\])+$/', $candidate, $candidate_parts );
                $reserved_root = $matched && in_array( strtolower( $candidate_parts[1] ), array( 'sav', 'action', '_wpnonce', 'nonce', 'sav_active_tab', 'sav_reset_section', 'email_type' ), true );
                if ( ! $matched || $reserved_root || isset( $used_input_names[ $candidate ] ) || isset( $shared_field_owners[ $candidate ] ) || isset( $definition_input_names[ $candidate ] ) ) {
                    $input_names_valid = false;
                    $input_names[ $required_name ] = '';
                } else {
                    $input_names[ $required_name ] = $candidate;
                    $definition_input_names[ $candidate ] = true;
                }
            }
            if ( ! $input_names_valid || '' === $input_names['active'] || '' === $input_names['subject'] || '' === $input_names['body'] ) {
                continue;
            }
            foreach ( array( 'active', 'subject', 'body' ) as $required_name ) {
                $used_input_names[ $input_names[ $required_name ] ] = true;
            }

            if ( empty( $sources[ $source_id ]['form_selector'] ) && ! empty( $definition['source']['form_selector'] ) ) {
                $selector_name = strstr( $input_names['body'], '[', true ) . '[form]';
                if ( ! isset( $used_input_names[ $selector_name ] ) && ! isset( $shared_field_owners[ $selector_name ] ) ) {
                    $selector = $this->normalize_email_form_selector( $definition['source']['form_selector'], $source_id, $selector_name );
                    if ( $selector ) {
                        $sources[ $source_id ]['form_selector'] = $selector;
                        $used_input_names[ $selector_name ] = true;
                    }
                }
            }

            $inheritance = array();
            if ( ! empty( $sources[ $source_id ]['form_selector'] ) && ! empty( $definition['inheritance'] ) && is_array( $definition['inheritance'] ) ) {
                if ( '[body]' === substr( $input_names['body'], -6 ) ) {
                    $override_prefix = substr( $input_names['body'], 0, -6 );
                    $override_name = $override_prefix . '[override]';
                    $revision_name = $override_prefix . '[revision]';
                    if ( ! isset( $used_input_names[ $override_name ] ) && ! isset( $used_input_names[ $revision_name ] )
                        && ! isset( $shared_field_owners[ $override_name ] ) && ! isset( $shared_field_owners[ $revision_name ] ) ) {
                        $used_input_names[ $override_name ] = true;
                        $used_input_names[ $revision_name ] = true;
                        $inheritance = array(
                            'override_name'  => $override_name,
                            'revision_name'  => $revision_name,
                            'revision'       => sanitize_text_field( $definition['inheritance']['revision'] ?? '' ),
                            'customized'     => ! empty( $definition['inheritance']['customized'] ),
                            'default_active' => ! empty( $definition['inheritance']['default_active'] ),
                        );
                    }
                }
            }

            $fields = array();
            if ( ! empty( $definition['fields'] ) && is_array( $definition['fields'] ) ) {
                foreach ( array_slice( $definition['fields'], 0, 8 ) as $field ) {
                    if ( ! is_array( $field ) ) {
                        continue;
                    }
                    $field_name = isset( $field['name'] ) && is_scalar( $field['name'] ) ? (string) $field['name'] : '';
                    $field_type = isset( $field['type'] ) ? sanitize_key( (string) $field['type'] ) : 'text';
                    $field_name_valid = strlen( $field_name ) <= 190 && preg_match( '/^([A-Za-z_][A-Za-z0-9_-]*)(?:\[[A-Za-z0-9_-]+\])+$/', $field_name, $field_name_parts );
                    $field_owner = isset( $shared_field_owners[ $field_name ] ) ? $shared_field_owners[ $field_name ] : null;
                    $field_owner_conflict = is_array( $field_owner ) && ( $field_owner['source'] !== $source_id || $field_owner['type'] !== $field_type );
                    if ( ! $field_name_valid || isset( $used_input_names[ $field_name ] ) || $field_owner_conflict || in_array( strtolower( $field_name_parts[1] ), array( 'sav', 'action', '_wpnonce', 'nonce', 'sav_active_tab', 'sav_reset_section', 'email_type' ), true ) || ! in_array( $field_type, array( 'text', 'email', 'url' ), true ) ) {
                        continue;
                    }
                    if ( ! $field_owner ) {
                        $shared_field_owners[ $field_name ] = array( 'source' => $source_id, 'type' => $field_type );
                    }
                    $copy_recipient = $field['copy_recipient'] ?? '';
                    $is_contact_copy = 'contact_form' === $source_id && 'contact_form_' . $recipient === $type
                        && in_array( $copy_recipient, array( 'cc', 'bcc' ), true ) && 'text' === $field_type
                        && in_array( $field_name, array(
                            'hmdia_contact[email_' . $recipient . '_' . $copy_recipient . ']',
                            'hmdia_contact_email[email_' . $recipient . '_' . $copy_recipient . ']',
                        ), true );
                    $fields[] = array(
                        'type'        => $field_type,
                        'name'        => $field_name,
                        'label'       => isset( $field['label'] ) ? sanitize_text_field( (string) $field['label'] ) : '',
                        'value'       => isset( $field['value'] ) && is_scalar( $field['value'] ) ? (string) $field['value'] : '',
                        'help'        => isset( $field['help'] ) ? sanitize_text_field( (string) $field['help'] ) : '',
                        'placeholder' => isset( $field['placeholder'] ) ? sanitize_text_field( (string) $field['placeholder'] ) : '',
                        'copy_recipient' => $is_contact_copy ? $copy_recipient : '',
                    );
                }
            }

            $variables = array();
            $variable_labels = array();
            foreach ( array_slice( isset( $definition['variables'] ) ? (array) $definition['variables'] : array(), 0, 40 ) as $variable ) {
                if ( is_scalar( $variable ) ) {
                    $variable = sanitize_text_field( (string) $variable );
                    if ( preg_match( '/\A\{[A-Za-z0-9_-]{1,100}\}\z/D', $variable ) ) {
                        $variables[] = $variable;
                        if ( 'contact_form' === $source_id && isset( $definition['variable_labels'][ $variable ] ) && is_string( $definition['variable_labels'][ $variable ] ) ) {
                            $variable_labels[ $variable ] = sanitize_text_field( $definition['variable_labels'][ $variable ] );
                        }
                    }
                }
            }

            $sources[ $source_id ]['templates'][ $type ] = array(
                'id'          => $type,
                'recipient'   => $recipient,
                'label'       => $label,
                'help'        => isset( $definition['help'] ) ? sanitize_text_field( (string) $definition['help'] ) : '',
                'active'      => ! empty( $definition['active'] ),
                'subject'     => isset( $definition['subject'] ) && is_scalar( $definition['subject'] ) ? sanitize_text_field( (string) $definition['subject'] ) : '',
                'body'        => isset( $definition['body'] ) && is_scalar( $definition['body'] ) ? wp_kses_post( (string) $definition['body'] ) : '',
                'variables'   => array_values( array_unique( $variables ) ),
                'variable_labels' => $variable_labels,
                'input_names' => $input_names,
                'fields'      => $fields,
                'inheritance' => $inheritance,
            );
        }

        foreach ( $sources as $source_id => $source ) {
            if ( empty( $source['templates'] ) ) {
                unset( $sources[ $source_id ] );
            }
        }
        uasort( $sources, static function ( $left, $right ) {
            if ( $left['priority'] === $right['priority'] ) {
                return $left['order'] === $right['order'] ? 0 : ( $left['order'] < $right['order'] ? -1 : 1 );
            }
            return $left['priority'] < $right['priority'] ? -1 : 1;
        } );
        return $sources;
    }

    private function normalize_email_form_selector( $selector, $source_id, $input_name ) {
        if ( ! is_array( $selector ) || empty( $selector['choices'] ) || ! is_array( $selector['choices'] ) ) {
            return array();
        }
        $choices = array();
        foreach ( $selector['choices'] as $id => $label ) {
            if ( sanitize_key( (string) $id ) === (string) $id && is_string( $label ) && '' !== trim( $label ) ) {
                $choices[ $id ] = sanitize_text_field( $label );
            }
        }
        $independent = ! empty( $selector['independent'] );
        if ( $independent ) {
            unset( $choices[''] );
        }
        if ( ! $choices || ( ! $independent && ! isset( $choices[''] ) ) ) {
            return array();
        }
        $selected = $selector['selected'] ?? '';
        return array(
            'param'    => 'hmdia_email_form_' . $source_id,
            'name'     => $input_name,
            'choices'  => $choices,
            'selected' => is_string( $selected ) && isset( $choices[ $selected ] ) ? $selected : (string) array_key_first( $choices ),
            'independent' => $independent,
        );
    }

    private function addon_email_nav_groups( $sources ) {
        foreach ( $sources as $source ) {
            $recipient_groups = array();
            foreach ( array( 'admin' => __( 'Admin emails', 'hmdia-login-registration' ), 'user' => __( 'User emails', 'hmdia-login-registration' ) ) as $recipient => $group_label ) {
                $templates = array_filter( $source['templates'], static function ( $template ) use ( $recipient ) {
                    return $recipient === $template['recipient'];
                } );
                if ( ! empty( $templates ) ) {
                    $recipient_groups[ $recipient ] = array(
                        'label'     => $group_label,
                        'templates' => $templates,
                    );
                }
            }
            if ( empty( $recipient_groups ) ) {
                continue;
            }
            ?>
            <div class="sav-email-source-nav sav-email-recipient-navigation" data-email-source-nav="<?php echo esc_attr( $source['id'] ); ?>" hidden>
                <?php foreach ( $recipient_groups as $recipient => $group ) : ?>
                    <?php
                    $heading_id = 'sav-email-recipient-heading-' . sanitize_html_class( $source['id'] . '-' . $recipient );
                    ?>
                    <section class="sav-email-recipient-section sav-email-recipient-section-<?php echo esc_attr( $recipient ); ?>">
                        <h3 id="<?php echo esc_attr( $heading_id ); ?>" class="sav-email-recipient-heading"><span class="dashicons <?php echo 'admin' === $recipient ? 'dashicons-admin-users' : 'dashicons-groups'; ?>" aria-hidden="true"></span><span><?php echo esc_html( $group['label'] ); ?></span><span class="sav-email-recipient-badge <?php echo esc_attr( $recipient ); ?>"><?php echo esc_html( strtoupper( $recipient ) ); ?></span></h3>
                        <nav class="sav-email-nav-items" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>">
                            <?php foreach ( $group['templates'] as $template ) : ?>
                                <div class="sav-email-template-nav-row <?php echo 'admin' === $recipient ? 'sav-email-template-nav-row-admin' : ''; ?>">
                                    <button type="button" class="sav-email-template-nav <?php echo 'admin' === $recipient ? 'sav-email-template-nav-admin' : ''; ?>" data-email-section-tab="<?php echo esc_attr( $template['id'] ); ?>">
                                        <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                                        <span class="sav-email-nav-template-label"><?php echo esc_html( $template['label'] ); ?></span>
                                        <span class="sav-email-nav-status <?php echo $template['active'] ? 'is-active' : 'is-inactive'; ?>" data-addon-email-status="<?php echo esc_attr( $template['id'] ); ?>"><?php echo $template['active'] ? esc_html__( 'Active', 'hmdia-login-registration' ) : esc_html__( 'Inactive', 'hmdia-login-registration' ); ?></span>
                                    </button>
                                    <?php if ( '' !== $template['help'] ) : ?><?php $this->info_help( 'email_nav_' . $template['id'], $template['label'], array( $template['help'] ) ); ?><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </nav>
                    </section>
                <?php endforeach; ?>
            </div>
            <?php
        }
    }

    private function addon_email_panels( $sources ) {
        $contact_form_id = class_exists( 'HMDIA_Registration_Contact_Emails' ) ? HMDIA_Registration_Contact_Emails::selected_form_id() : 0;
        foreach ( $sources as $source ) {
            foreach ( $source['templates'] as $template ) {
                $editor_id = sanitize_key( $template['id'] . '_addon_body_editor' );
                $dirty_fields = array( $template['input_names']['active'], $template['input_names']['subject'], $template['input_names']['body'] );
                $inheritance = array();
                $independent_revision = ! empty( $source['form_selector']['independent'] ) ? $template['inheritance'] : array();
                if ( $contact_form_id && 'contact_form' === $source['id'] ) {
                    $contact_template = 'email_' . $template['recipient'];
                    $inheritance = array(
                        'override_name'  => 'hmdia_contact_email[' . $contact_template . '_override]',
                        'revision_name'  => 'hmdia_contact_email[' . $contact_template . '_revision]',
                        'revision'       => HMDIA_Registration_Contact_Emails::revision( $contact_form_id, $contact_template ),
                        'customized'     => HMDIA_Registration_Contact_Emails::has_override( $contact_form_id, $contact_template ),
                        'default_active' => ! empty( HMDIA_Registration_Contact_Form::settings()[ $contact_template . '_active' ] ),
                        'help'           => __( 'When off, this form uses the email settings from the default contact form.', 'hmdia-login-registration' ),
                    );
                } elseif ( ! $independent_revision && isset( $source['form_selector'] ) && '' !== $source['form_selector']['selected'] && $template['inheritance'] ) {
                    $inheritance = $template['inheritance'];
                    $inheritance['help'] = __( 'When off, this form uses the shared defaults for this email.', 'hmdia-login-registration' );
                }
                if ( $inheritance ) {
                    $dirty_fields[] = $inheritance['override_name'];
                }
                foreach ( $template['fields'] as $field ) {
                    $dirty_fields[] = $field['name'];
                }
                $dirty_fields = array_values( array_unique( $dirty_fields ) );
                ?>
                <section class="sav-email-section sav-email-template-panel" data-email-section-panel="<?php echo esc_attr( $template['id'] ); ?>" data-email-source-panel="<?php echo esc_attr( $source['id'] ); ?>" data-email-preview-type="<?php echo esc_attr( $template['id'] ); ?>" data-sav-settings-dirty-fields="<?php echo esc_attr( wp_json_encode( $dirty_fields ) ); ?>"<?php if ( $inheritance || isset( $source['form_selector'] ) ) : ?> data-sav-email-template-save="<?php echo esc_attr( $independent_revision['revision_name'] ?? $inheritance['revision_name'] ?? '' ); ?>"<?php endif; ?> hidden>
                    <article class="sav-card sav-email-template sav-email-section-card sav-email-split-card" data-sav-preview-workspace data-email-type="<?php echo esc_attr( $template['id'] ); ?>" data-email-label="<?php echo esc_attr( $template['label'] . ' email' ); ?>">
                        <div class="sav-email-edit-pane">
                            <div class="sav-card-heading sav-email-template-heading sav-email-clean-template-heading">
                                <div class="sav-email-template-title-row">
                                    <h2><?php echo esc_html( $template['label'] ); ?> <span class="sav-email-source-inline-badge"><?php echo esc_html( $source['label'] ); ?></span></h2>
                                    <span class="sav-email-recipient-chip <?php echo esc_attr( $template['recipient'] ); ?>"><?php echo esc_html( strtoupper( $template['recipient'] ) ); ?></span>
                                </div>
                                <div class="sav-email-template-actions">
                                    <label class="sav-toggle-row sav-email-active-toggle"<?php if ( $inheritance ) : ?> data-sav-email-template-edit-only <?php echo $inheritance['customized'] ? '' : 'hidden'; ?><?php endif; ?>><span><strong><?php esc_html_e( 'Active', 'hmdia-login-registration' ); ?></strong></span><span class="sav-switch"><input type="checkbox" name="<?php echo esc_attr( $template['input_names']['active'] ); ?>" value="1" data-addon-email-active="<?php echo esc_attr( $template['id'] ); ?>"<?php if ( $inheritance ) : ?> data-sav-email-template-default-active="<?php echo $inheritance['default_active'] ? '1' : '0'; ?>"<?php endif; ?> <?php checked( $template['active'] ); ?>><i aria-hidden="true"></i></span></label>
                                </div>
                                <?php self::render_compact_preview_button(); ?>
                            </div>
                            <?php if ( $independent_revision ) : ?>
                                <input type="hidden" name="<?php echo esc_attr( $independent_revision['revision_name'] ); ?>" value="<?php echo esc_attr( $independent_revision['revision'] ); ?>">
                            <?php endif; ?>
                            <?php if ( $inheritance ) : ?>
                                <input type="hidden" name="<?php echo esc_attr( $inheritance['revision_name'] ); ?>" value="<?php echo esc_attr( $inheritance['revision'] ); ?>">
                                <label class="sav-toggle-row sav-contact-email-inheritance">
                                    <span class="sav-option-label-line"><strong><?php esc_html_e( 'Customize this email', 'hmdia-login-registration' ); ?></strong><?php $this->info_help( 'email_override_' . $template['id'], __( 'Customize this email', 'hmdia-login-registration' ), array( $inheritance['help'] ) ); ?></span>
                                    <span class="sav-switch">
                                        <input type="hidden" name="<?php echo esc_attr( $inheritance['override_name'] ); ?>" value="0">
                                        <input type="checkbox" name="<?php echo esc_attr( $inheritance['override_name'] ); ?>" value="1" data-sav-email-template-override <?php checked( $inheritance['customized'] ); ?>>
                                        <i aria-hidden="true"></i>
                                    </span>
                                </label>
                                <fieldset class="sav-contact-email-editor-fields" data-sav-email-template-edit-only <?php echo $inheritance['customized'] ? '' : 'hidden disabled'; ?>>
                            <?php endif; ?>
                            <?php
                            $copy_recipients = array();
                            foreach ( $template['fields'] as $field ) :
                                if ( $field['copy_recipient'] ) {
                                    $copy_recipients[ $field['copy_recipient'] ] = $field;
                                    continue;
                                }
                                ?>
                                <label class="sav-field sav-field-full"><span class="sav-option-label-line"><span><?php echo esc_html( $field['label'] ); ?></span><?php self::render_info_help( $field['name'], $field['label'], array( $field['help'] ) ); ?></span><input type="<?php echo esc_attr( $field['type'] ); ?>" name="<?php echo esc_attr( $field['name'] ); ?>" value="<?php echo esc_attr( $field['value'] ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>" data-sav-shared-email-field></label>
                            <?php endforeach; ?>
                            <?php if ( $copy_recipients ) : ?>
                                <?php $this->contact_copy_recipient_fields( $template['id'], $copy_recipients ); ?>
                            <?php endif; ?>
                            <label class="sav-field sav-field-full sav-template-subject"><span><?php esc_html_e( 'Subject', 'hmdia-login-registration' ); ?></span><input type="text" name="<?php echo esc_attr( $template['input_names']['subject'] ); ?>" value="<?php echo esc_attr( $template['subject'] ); ?>"></label>
                            <div class="sav-field sav-field-full sav-email-editor" data-sav-editor-id="<?php echo esc_attr( $editor_id ); ?>">
                                <span class="sav-editor-label"><?php esc_html_e( 'Email body', 'hmdia-login-registration' ); ?></span>
                                <?php
                                $this->render_dashboard_editor(
                                    $template['body'],
                                    $editor_id,
                                    array(
                                        'textarea_name' => $template['input_names']['body'],
                                        'textarea_rows' => 9,
                                        'media_buttons' => true,
                                        'quicktags'     => array( 'buttons' => '' ),
                                        'tinymce'       => array(
                                            'toolbar1'        => 'formatselect,fontsizeselect,bold,italic,underline,forecolor,link,unlink,bullist,numlist,alignleft,aligncenter,alignright',
                                            'toolbar2'        => 'strikethrough,blockquote,hr,pastetext,removeformat,outdent,indent,undo,redo,fullscreen,wp_help',
                                            'fontsize_formats' => '10px 11px 12px 13px 14px 15px 16px 18px 20px 22px 24px 28px 32px 36px 40px 48px',
                                        ),
                                    )
                                );
                                ?>
                            </div>
                            <?php $this->email_variable_chips( $template['variables'], $template['variable_labels'] ); ?>
                            <?php if ( $inheritance ) : ?>
                                </fieldset>
                            <?php endif; ?>
                        </div>
                        <?php $this->email_live_preview( $template['id'], $template['label'] ); ?>
                    </article>
                </section>
                <?php
            }
        }
    }

    private function contact_copy_recipient_fields( $template_id, $fields ) {
        ?>
        <div class="hmdia-contact-copy-recipients" data-hmdia-contact-copy-recipients>
            <div class="hmdia-contact-copy-actions">
                <?php foreach ( $fields as $field ) :
                    $input_id = 'hmdia-' . $template_id . '-' . $field['copy_recipient'];
                    ?>
                    <button type="button" class="sav-email-control-link" data-hmdia-contact-copy-toggle aria-expanded="<?php echo '' === $field['value'] ? 'false' : 'true'; ?>" aria-controls="<?php echo esc_attr( $input_id . '-field' ); ?>"><?php echo esc_html( $field['label'] ); ?></button>
                <?php endforeach; ?>
            </div>
            <?php foreach ( $fields as $field ) :
                $input_id = 'hmdia-' . $template_id . '-' . $field['copy_recipient'];
                ?>
                <div class="sav-field sav-field-full" id="<?php echo esc_attr( $input_id . '-field' ); ?>" <?php if ( '' === $field['value'] ) : ?>hidden<?php endif; ?>>
                    <span class="sav-option-label-line">
                        <label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
                        <?php self::render_info_help( $input_id, $field['label'], array( $field['help'] ) ); ?>
                    </span>
                    <input id="<?php echo esc_attr( $input_id ); ?>" type="text" name="<?php echo esc_attr( $field['name'] ); ?>" value="<?php echo esc_attr( $field['value'] ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>" maxlength="4096" autocomplete="off" autocapitalize="none" spellcheck="false">
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    private function contact_email_form_selector( $sources ) {
        if ( ! isset( $sources['contact_form'] ) ) {
            return;
        }
        $forms = HMDIA_Registration_Contact_Form::form_choices();
        $can_switch = HMDIA_Registration_Contact_Form::multiple_available() && class_exists( 'HMDIA_Registration_Contact_Emails' );
        $form_id = $can_switch ? HMDIA_Registration_Contact_Emails::selected_form_id() : 0;
        ?>
        <div class="sav-card hmdia-contact-forms-toolbar" data-sav-contact-email-selector hidden>
            <?php if ( $can_switch ) : ?>
                <input type="hidden" name="<?php echo esc_attr( HMDIA_Registration_Contact_Emails::FORM_PARAM ); ?>" value="<?php echo esc_attr( $form_id ); ?>">
            <?php else : ?>
                <?php HMDIA_Registration_Contact_Form::render_multiple_forms_badge(); ?>
            <?php endif; ?>
            <label class="hmdia-contact-forms-picker" for="sav-contact-email-form-select">
                <span><?php esc_html_e( 'Form', 'hmdia-login-registration' ); ?></span>
                <select id="sav-contact-email-form-select" aria-label="<?php esc_attr_e( 'Contact form', 'hmdia-login-registration' ); ?>" <?php disabled( ! $can_switch ); ?><?php if ( $can_switch ) : ?> data-sav-contact-email-form-select data-discard-message="<?php esc_attr_e( 'Discard unsaved changes and switch contact forms?', 'hmdia-login-registration' ); ?>"<?php endif; ?>>
                    <?php foreach ( $forms as $id => $label ) : ?>
                        <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $form_id, $id ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php
    }

    private function addon_email_form_selectors( $sources ) {
        foreach ( $sources as $source ) {
            if ( empty( $source['form_selector'] ) ) {
                continue;
            }
            $selector = $source['form_selector'];
            ?>
            <div class="sav-card hmdia-contact-forms-toolbar" data-sav-addon-email-selector="<?php echo esc_attr( $source['id'] ); ?>" hidden>
                <input type="hidden" name="<?php echo esc_attr( $selector['name'] ); ?>" value="<?php echo esc_attr( $selector['selected'] ); ?>">
                <label class="hmdia-contact-forms-picker" for="<?php echo esc_attr( $selector['param'] ); ?>">
                    <span><?php esc_html_e( 'Form', 'hmdia-login-registration' ); ?></span>
                    <select id="<?php echo esc_attr( $selector['param'] ); ?>" data-sav-addon-email-form-select="<?php echo esc_attr( $selector['param'] ); ?>" data-discard-message="<?php esc_attr_e( 'Discard unsaved changes and switch forms?', 'hmdia-login-registration' ); ?>">
                        <?php foreach ( $selector['choices'] as $id => $label ) : ?>
                            <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $selector['selected'], $id ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <?php
        }
    }

    private function auth_inline_preview( $prefix ) {
        $prefix          = 'reg' === sanitize_key( (string) $prefix ) ? 'reg' : 'login';
        $initial_preview = $this->form_preview_document( $prefix );
        $label           = 'reg' === $prefix ? __( 'Registration form', 'hmdia-login-registration' ) : __( 'Login form', 'hmdia-login-registration' );
        ?>
        <aside class="sav-auth-inline-preview" data-sav-auth-inline-preview data-preview-prefix="<?php echo esc_attr( $prefix ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
            <div class="sav-auth-inline-preview-stage" data-sav-auth-inline-preview-stage>
                <div class="sav-auth-inline-preview-loading" data-sav-auth-inline-preview-loading hidden><?php esc_html_e( 'Updating…', 'hmdia-login-registration' ); ?></div>
                <iframe class="sav-auth-inline-preview-frame" data-sav-auth-inline-preview-frame title="<?php echo esc_attr( $label ); ?>" sandbox="allow-scripts" srcdoc="<?php echo esc_attr( $initial_preview ); ?>"></iframe>
            </div>
        </aside>
        <?php
    }

    private function form_designer_preview( $prefix ) {
        $is_registration = 'reg' === $prefix;
        $is_reset         = 'reset' === $prefix;
        $initial_preview  = $this->form_preview_document( $prefix );
        $preview_label    = $is_registration ? __( 'Registration form', 'hmdia-login-registration' ) : ( $is_reset ? __( 'Password reset', 'hmdia-login-registration' ) : __( 'Login form', 'hmdia-login-registration' ) );
        $preview_shortcode = $is_registration ? HMDIA_Registration_Forms::shortcode( HMDIA_Registration_Forms::active() ) : ( $is_reset ? '[hmdia_reset_password]' : '[hmdia_login]' );
        ?>
        <dialog class="sav-card sav-form-preview-shell sav-form-live-preview hmdia-preview-drawer" data-sav-form-preview-pane aria-label="<?php esc_attr_e( 'Preview', 'hmdia-login-registration' ); ?>">
            <header class="sav-form-preview-toolbar">
                <span class="sav-form-preview-toolbar-title"><?php esc_html_e( 'Preview', 'hmdia-login-registration' ); ?></span>
                <div class="sav-form-preview-meta">
                    <div class="sav-preview-device-toggle" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'hmdia-login-registration' ); ?>">
                        <button type="button" class="active" data-sav-preview-device="desktop" aria-label="<?php esc_attr_e( 'Desktop preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Desktop', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-desktop" aria-hidden="true"></span></button>
                        <button type="button" data-sav-preview-device="mobile" aria-label="<?php esc_attr_e( 'Mobile preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Mobile', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span></button>
                    </div>
                    <button type="button" class="sav-preview-expand" data-sav-preview-expand data-sav-preview-title="<?php echo esc_attr( $preview_label ); ?>" aria-label="<?php esc_attr_e( 'Open full form preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Open full preview', 'hmdia-login-registration' ); ?>"><span class="sav-preview-expand-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5"></path></svg></span></button>
                    <?php self::render_form_preview_shortcode( $preview_shortcode ); ?>
                </div>
                <?php self::render_preview_drawer_close(); ?>
            </header>
            <div class="sav-form-live-preview-content">
                <div class="sav-form-preview-stage" data-sav-real-preview-stage>
                    <div class="sav-form-preview-loading" data-sav-form-preview-loading<?php echo $is_reset ? ' hidden' : ''; ?>><?php esc_html_e( 'Loading preview…', 'hmdia-login-registration' ); ?></div>
                    <iframe class="sav-form-preview-frame" data-sav-form-preview-frame data-preview-prefix="<?php echo esc_attr( $prefix ); ?>" title="<?php echo esc_attr( $preview_label . ' ' . __( 'preview', 'hmdia-login-registration' ) ); ?>" sandbox="allow-scripts" srcdoc="<?php echo esc_attr( $initial_preview ); ?>"></iframe>
                </div>
            </div>
        </dialog>
        <?php
    }

    public static function render_compact_preview_button() {
        ?>
        <button type="button" class="button sav-compact-preview-trigger" data-sav-preview-compact aria-expanded="false" aria-haspopup="dialog">
            <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
            <span><?php esc_html_e( 'Preview', 'hmdia-login-registration' ); ?></span>
        </button>
        <?php
    }

    public static function render_preview_drawer_close() {
        ?>
        <button type="button" class="button hmdia-preview-drawer-close" data-hmdia-preview-close aria-label="<?php esc_attr_e( 'Close preview', 'hmdia-login-registration' ); ?>" autofocus>
            <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
        </button>
        <?php
    }

    public static function render_form_preview_shortcode( $shortcode ) {
        ?>
        <div class="sav-form-preview-shortcode">
            <code dir="ltr" title="<?php echo esc_attr( $shortcode ); ?>"><?php echo esc_html( $shortcode ); ?></code>
            <button type="button" class="sav-copy sav-icon-copy sav-preview-copy" data-sav-copy-icon aria-label="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button>
        </div>
        <?php
    }

    private function popup_designer_preview() {
        $initial_preview = $this->form_preview_document( 'popup' );
        ?>
        <dialog class="sav-card sav-contact-live-preview sav-popup-preview-shell hmdia-preview-drawer" data-sav-popup-preview aria-label="<?php esc_attr_e( 'Preview', 'hmdia-login-registration' ); ?>">
            <header class="sav-form-preview-toolbar">
                <span class="sav-form-preview-toolbar-title"><?php esc_html_e( 'Preview', 'hmdia-login-registration' ); ?></span>
                <div class="sav-form-preview-meta">
                    <div class="sav-popup-preview-type-toggle" role="group" aria-label="<?php esc_attr_e( 'Popup form', 'hmdia-login-registration' ); ?>">
                        <button type="button" class="active" data-sav-popup-preview-type="login" aria-pressed="true"><?php esc_html_e( 'Login', 'hmdia-login-registration' ); ?></button>
                        <button type="button" data-sav-popup-preview-type="reg" aria-pressed="false"><?php esc_html_e( 'Registration', 'hmdia-login-registration' ); ?></button>
                    </div>
                    <div class="sav-preview-device-toggle" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'hmdia-login-registration' ); ?>">
                        <button type="button" class="active" data-sav-popup-preview-device="desktop" aria-label="<?php esc_attr_e( 'Desktop preview', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-desktop" aria-hidden="true"></span></button>
                        <button type="button" data-sav-popup-preview-device="mobile" aria-label="<?php esc_attr_e( 'Mobile preview', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span></button>
                    </div>
                    <button type="button" class="sav-preview-expand" data-sav-preview-expand data-sav-preview-title="<?php esc_attr_e( 'Popup', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Open full popup preview', 'hmdia-login-registration' ); ?>" title="<?php esc_attr_e( 'Open full preview', 'hmdia-login-registration' ); ?>"><span class="sav-preview-expand-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5"></path></svg></span></button>
                </div>
                <?php self::render_preview_drawer_close(); ?>
            </header>
            <div class="sav-popup-preview-content">
                <div class="sav-popup-preview-overlay" data-sav-popup-preview-overlay>
                    <div class="sav-popup-preview-stage" data-sav-popup-preview-stage>
                        <div class="sav-form-preview-loading" data-sav-popup-preview-loading><?php esc_html_e( 'Loading preview…', 'hmdia-login-registration' ); ?></div>
                        <iframe class="sav-popup-preview-frame" data-sav-popup-preview-frame title="<?php esc_attr_e( 'Popup preview', 'hmdia-login-registration' ); ?>" sandbox="allow-scripts" srcdoc="<?php echo esc_attr( $initial_preview ); ?>"></iframe>
                    </div>
                </div>
            </div>
        </dialog>
        <?php
    }

    public static function user_session_state( $user_id ) {
        $user_id       = absint( $user_id );
        $now           = time();
        $last_activity = absint( get_user_meta( $user_id, 'hmdia_registration_last_activity', true ) );
        $latest_login  = absint( get_user_meta( $user_id, 'hmdia_registration_last_login', true ) );
        $active        = false;

        if ( class_exists( 'WP_Session_Tokens' ) ) {
            $manager  = WP_Session_Tokens::get_instance( $user_id );
            $sessions = $manager->get_all();
            foreach ( $sessions as $session ) {
                $expiration = isset( $session['expiration'] ) ? absint( $session['expiration'] ) : 0;
                if ( $expiration > $now ) {
                    $active = true;
                }
                if ( isset( $session['login'] ) ) {
                    $latest_login = max( $latest_login, absint( $session['login'] ) );
                }
            }
        }

        $tracking_interval = self::user_presence_interval();
        // Allow a small grace window beyond the write throttle so an actively
        // browsing user is not shown Offline just before their next permitted update.
        $online_window = ( max( 5, $tracking_interval + 2 ) * MINUTE_IN_SECONDS );

        return array(
            'online'           => $tracking_interval > 0 && $active && $last_activity && ( $now - $last_activity <= $online_window ),
            'tracking_enabled' => $tracking_interval > 0,
            'last_activity'    => $last_activity,
            'last_login'       => $latest_login,
            'has_session'      => $active,
        );
    }

    private static function user_presence_interval() {
        if ( ! class_exists( 'HMDIA_Registration_Features' ) || ! HMDIA_Registration_Features::available( 'advanced-sessions' ) ) {
            return 0;
        }
        $interval = absint( self::get_saved( 'online_status_tracking_interval' ) );
        return in_array( $interval, array( 0, 1, 5, 10, 15, 30 ), true ) ? $interval : 5;
    }

    private function user_role_label( WP_User $user ) {
        $roles = wp_roles();
        $names = array();
        foreach ( (array) $user->roles as $role ) {
            if ( isset( $roles->roles[ $role ]['name'] ) ) {
                $names[] = translate_user_role( $roles->roles[ $role ]['name'] );
            } else {
                $names[] = ucwords( str_replace( '_', ' ', $role ) );
            }
        }
        return $names ? implode( ', ', $names ) : __( 'No role', 'hmdia-login-registration' );
    }

    private function user_date( $timestamp, $empty = '—' ) {
        $timestamp = absint( $timestamp );
        if ( ! $timestamp ) {
            return $empty;
        }
        return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
    }

    private function render_temporary_access() {
        $is_pro = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::available( 'temporary-access' );
        $rows   = $is_pro && class_exists( HMDIA_Registration_Features::pro_class( 'temporary-access' ) ) ? HMDIA_Registration_Features::pro_class( 'temporary-access' )::recent( 100 ) : array();
        $roles  = function_exists( 'get_editable_roles' ) ? get_editable_roles() : wp_roles()->roles;
        $roles  = is_array( $roles ) ? $roles : array();
        ?>
        <section class="sav-users-view-panel" data-sav-users-view-panel="temporary" hidden>
            <article class="sav-card sav-temp-access-card">
                <div class="sav-temp-access-heading">
                    <div>
                        <div class="sav-pro-title-row">
                            <h2 class="sav-option-heading-line"><span><?php esc_html_e( 'Temporary Login Access', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'users_temporary_access', __( 'Temporary Login Access', 'hmdia-login-registration' ), array( __( 'Grant temporary access without a password. The temporary account is removed when access expires or is revoked.', 'hmdia-login-registration' ) ) ); ?></h2>
                            <?php if ( ! $is_pro ) : ?><span class="sav-pro-badge" data-sav-pro-feature="<?php esc_attr_e( 'Temporary Login Access', 'hmdia-login-registration' ); ?>">PRO</span><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="sav-temp-access-create <?php echo $is_pro ? '' : 'sav-pro-preview-panel'; ?>">
                    <div data-sav-temp-access-form>
                        <div class="sav-temp-access-grid">
                            <label class="sav-field">
                                <span><?php esc_html_e( 'Recipient email', 'hmdia-login-registration' ); ?></span>
                                <input type="email" form="sav-temp-access-form-owner" name="email" autocomplete="off" placeholder="name@example.com" <?php disabled( ! $is_pro ); ?> required>
                            </label>
                            <label class="sav-field">
                                <span><?php esc_html_e( 'Temporary role', 'hmdia-login-registration' ); ?></span>
                                <select form="sav-temp-access-form-owner" name="role" <?php disabled( ! $is_pro ); ?>>
                                    <?php foreach ( $roles as $role_key => $role_data ) :
                                        $role_label = isset( $role_data['name'] ) ? translate_user_role( $role_data['name'] ) : ucwords( str_replace( '_', ' ', $role_key ) );
                                    ?>
                                        <option value="<?php echo esc_attr( $role_key ); ?>" <?php selected( 'subscriber', $role_key ); ?>><?php echo esc_html( $role_label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="sav-field">
                                <span><?php esc_html_e( 'Expires after', 'hmdia-login-registration' ); ?></span>
                                <select form="sav-temp-access-form-owner" name="duration" data-sav-temp-duration <?php disabled( ! $is_pro ); ?>>
                                    <option value="15m"><?php esc_html_e( '15 minutes', 'hmdia-login-registration' ); ?></option>
                                    <option value="1h" selected><?php esc_html_e( '1 hour', 'hmdia-login-registration' ); ?></option>
                                    <option value="6h"><?php esc_html_e( '6 hours', 'hmdia-login-registration' ); ?></option>
                                    <option value="1d"><?php esc_html_e( '1 day', 'hmdia-login-registration' ); ?></option>
                                    <option value="3d"><?php esc_html_e( '3 days', 'hmdia-login-registration' ); ?></option>
                                    <option value="7d"><?php esc_html_e( '7 days', 'hmdia-login-registration' ); ?></option>
                                    <option value="custom"><?php esc_html_e( 'Custom hours', 'hmdia-login-registration' ); ?></option>
                                </select>
                            </label>
                            <label class="sav-field" data-sav-temp-custom-hours hidden>
                                <span><?php esc_html_e( 'Custom hours', 'hmdia-login-registration' ); ?></span>
                                <input type="number" form="sav-temp-access-form-owner" name="custom_hours" value="1" min="1" max="168" <?php disabled( ! $is_pro ); ?>>
                            </label>
                            <label class="sav-field">
                                <span><?php esc_html_e( 'Link usage', 'hmdia-login-registration' ); ?></span>
                                <select form="sav-temp-access-form-owner" name="max_uses" <?php disabled( ! $is_pro ); ?>>
                                    <option value="1" selected><?php esc_html_e( 'One-time link', 'hmdia-login-registration' ); ?></option>
                                    <option value="5"><?php esc_html_e( 'Up to 5 uses', 'hmdia-login-registration' ); ?></option>
                                    <option value="10"><?php esc_html_e( 'Up to 10 uses', 'hmdia-login-registration' ); ?></option>
                                    <option value="0"><?php esc_html_e( 'Unlimited until expiration', 'hmdia-login-registration' ); ?></option>
                                </select>
                            </label>
                            <label class="sav-field">
                                <span><?php esc_html_e( 'Redirect after access', 'hmdia-login-registration' ); ?></span>
                                <select form="sav-temp-access-form-owner" name="redirect_target" data-sav-temp-redirect-target <?php disabled( ! $is_pro ); ?>>
                                    <option value="dashboard" selected><?php esc_html_e( 'WordPress Dashboard', 'hmdia-login-registration' ); ?></option>
                                    <option value="custom"><?php esc_html_e( 'Custom internal URL', 'hmdia-login-registration' ); ?></option>
                                </select>
                            </label>
                            <label class="sav-field sav-temp-custom-redirect" data-sav-temp-custom-redirect hidden>
                                <span><?php esc_html_e( 'Custom internal URL', 'hmdia-login-registration' ); ?></span>
                                <input type="url" form="sav-temp-access-form-owner" name="custom_redirect" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>" <?php disabled( ! $is_pro ); ?>>
                            </label>
                            <label class="sav-field sav-temp-admin-confirm" data-sav-temp-admin-confirm hidden>
                                <span class="sav-option-label-line"><span><?php esc_html_e( 'Confirm your WordPress password', 'hmdia-login-registration' ); ?></span><?php $this->field_info_help( 'temporary_access_confirmation', __( 'Confirm your WordPress password', 'hmdia-login-registration' ), __( 'Required only when granting the Administrator role.', 'hmdia-login-registration' ) ); ?></span>
                                <input type="password" form="sav-temp-access-form-owner" name="confirm_password" autocomplete="current-password" <?php disabled( ! $is_pro ); ?>>
                                
                            </label>
                            <?php if ( $is_pro ) : ?>
                                <div class="sav-inline-notice is-warning sav-temp-admin-warning" data-sav-temp-admin-warning hidden>
                                    <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                                    <span><?php esc_html_e( 'Administrator grants full WordPress control. Actions performed during temporary access cannot necessarily be reversed when the link expires.', 'hmdia-login-registration' ); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="sav-temp-access-actions">
                            <label class="sav-temp-send-email"><input type="checkbox" form="sav-temp-access-form-owner" name="send_email" value="1" checked <?php disabled( ! $is_pro ); ?>> <span><?php esc_html_e( 'Email the link to the recipient', 'hmdia-login-registration' ); ?></span></label>
                            <button type="button" class="button button-primary" data-sav-temp-access-submit <?php disabled( ! $is_pro ); ?>><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><span><?php esc_html_e( 'Generate access link', 'hmdia-login-registration' ); ?></span></button>
                        </div>
                        <?php if ( ! $is_pro ) : ?><p class="sav-temp-pro-note"><?php esc_html_e( 'Activate HMDIA Pro to generate and manage temporary access links.', 'hmdia-login-registration' ); ?></p><?php endif; ?>
                    </div>
                    <div class="sav-temp-access-result" data-sav-temp-access-result hidden>
                        <strong data-sav-temp-access-message></strong>
                        <div data-sav-temp-access-link-content hidden>
                            <label class="sav-field sav-temp-link-field">
                                <span><?php esc_html_e( 'Temporary access link', 'hmdia-login-registration' ); ?></span>
                                <span class="sav-temp-link-row">
                                    <input type="text" readonly data-sav-temp-access-link aria-label="<?php esc_attr_e( 'Generated temporary access link', 'hmdia-login-registration' ); ?>">
                                    <button type="button" class="button" data-sav-temp-access-copy><span class="dashicons dashicons-clipboard" aria-hidden="true"></span><span><?php esc_html_e( 'Copy link', 'hmdia-login-registration' ); ?></span></button>
                                </span>
                            </label>
                            <div class="sav-inline-notice is-warning sav-temp-link-warning">
                                <span><?php esc_html_e( 'For security, HMDIA stores only a hash of this token. This link is shown only once and cannot be recovered later. Copy it now and save it somewhere secure if you may need it again.', 'hmdia-login-registration' ); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="sav-temp-access-list-heading">
                    <h3><?php esc_html_e( 'Access links', 'hmdia-login-registration' ); ?></h3>
                    <span><?php echo esc_html( sprintf( /* translators: 1: count rows. */ _n( '%d record', '%d records', count( $rows ), 'hmdia-login-registration' ), count( $rows ) ) ); ?></span>
                </div>
                <div class="sav-temp-access-table-wrap <?php echo $is_pro ? '' : 'sav-pro-preview-blur'; ?>">
                    <table class="sav-temp-access-table">
                        <thead><tr>
                            <th><?php esc_html_e( 'Recipient', 'hmdia-login-registration' ); ?></th>
                            <th><?php esc_html_e( 'Role', 'hmdia-login-registration' ); ?></th>
                            <th><?php esc_html_e( 'Created', 'hmdia-login-registration' ); ?></th>
                            <th><?php esc_html_e( 'Expires', 'hmdia-login-registration' ); ?></th>
                            <th><?php esc_html_e( 'Usage', 'hmdia-login-registration' ); ?></th>
                            <th><?php esc_html_e( 'Status', 'hmdia-login-registration' ); ?></th>
                            <th><?php esc_html_e( 'Last used', 'hmdia-login-registration' ); ?></th>
                            <th><?php esc_html_e( 'Actions', 'hmdia-login-registration' ); ?></th>
                        </tr></thead>
                        <tbody>
                        <?php if ( $rows ) : foreach ( $rows as $row ) :
                            $status = HMDIA_Registration_Features::pro_class( 'temporary-access' )::display_status( $row );
                            $role_label = isset( $roles[ $row['role'] ]['name'] ) ? translate_user_role( $roles[ $row['role'] ]['name'] ) : ucwords( str_replace( '_', ' ', $row['role'] ) );
                            $created_ts = strtotime( $row['created_at'] . ' UTC' );
                            $expires_ts = strtotime( $row['expires_at'] . ' UTC' );
                            $last_used_ts = ! empty( $row['last_used_at'] ) ? strtotime( $row['last_used_at'] . ' UTC' ) : 0;
                            $max_uses = absint( $row['max_uses'] );
                            $usage = 0 === $max_uses ? sprintf( /* translators: 1: absint row use count. */ __( '%d / unlimited', 'hmdia-login-registration' ), absint( $row['use_count'] ) ) : sprintf( /* translators: 1: absint row use count; 2: max uses. */ __( '%1$d / %2$d', 'hmdia-login-registration' ), absint( $row['use_count'] ), $max_uses );
                        ?>
                            <tr data-sav-temp-access-row="<?php echo esc_attr( absint( $row['id'] ) ); ?>">
                                <td><strong><?php echo esc_html( $row['email'] ); ?></strong><?php if ( ! empty( $row['last_ip_masked'] ) ) : ?><small><?php echo esc_html( $row['last_ip_masked'] ); ?></small><?php endif; ?></td>
                                <td><span class="sav-role-badge"><?php echo esc_html( $role_label ); ?></span></td>
                                <td><?php echo esc_html( $this->user_date( $created_ts ) ); ?></td>
                                <td><?php echo esc_html( $this->user_date( $expires_ts ) ); ?></td>
                                <td><?php echo esc_html( $usage ); ?></td>
                                <td><span class="sav-temp-status is-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span></td>
                                <td><?php echo esc_html( $last_used_ts ? $this->user_date( $last_used_ts ) : '—' ); ?></td>
                                <td>
                                    <div class="sav-temp-row-actions">
                                        <?php if ( 'active' === $status ) : ?><button type="button" class="button" data-sav-temp-action="resend" data-sav-temp-id="<?php echo esc_attr( absint( $row['id'] ) ); ?>"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Send again', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                                        <?php if ( in_array( $status, array( 'active', 'used' ), true ) ) : ?><button type="button" class="button sav-danger-action" data-sav-temp-action="revoke" data-sav-temp-id="<?php echo esc_attr( absint( $row['id'] ) ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Revoke', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                                        <button type="button" class="button sav-danger-action" data-sav-temp-action="delete" data-sav-temp-id="<?php echo esc_attr( absint( $row['id'] ) ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><span><?php esc_html_e( 'Delete', 'hmdia-login-registration' ); ?></span></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; else : ?>
                            <tr class="sav-temp-empty-row"><td colspan="8"><?php esc_html_e( 'No temporary access links have been created yet.', 'hmdia-login-registration' ); ?></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        </section>
        <?php
    }

    public function load_user_directory() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'hmdia_registration_user_directory', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to load this user directory. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        $page = max( 1, (int) HMDIA_Registration_Security::post_scalar( 'page_number', 8 ) );
        // The bounded query is a literal substring, used only in PHP matching.
        $search = self::user_directory_fold( trim( wp_check_invalid_utf8( HMDIA_Registration_Security::post_scalar( 'search', 320 ) ?? '' ) ) );
        $filter = HMDIA_Registration_Security::post_scalar( 'filter', 16 ) ?? 'all';
        $sort = HMDIA_Registration_Security::post_scalar( 'sort', 16 ) ?? 'default';
        $direction = HMDIA_Registration_Security::post_scalar( 'direction', 4 ) ?? 'desc';
        if ( ! in_array( $filter, array( 'all', 'new', 'active', 'online', 'pending', 'verification' ), true ) ||
            ! in_array( $sort, array( 'default', 'role', 'status', 'registered', 'last_login' ), true ) ||
            ! in_array( $direction, array( 'asc', 'desc' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid user directory query.', 'hmdia-login-registration' ) ), 400 );
        }

        $per_page = 50;
        $period_start = time() - ( 30 * DAY_IN_SECONDS );
        $tracking = self::user_presence_interval() > 0;
        $needs_presence = $tracking && ( 'default' === $sort || 'status' === $sort || 'online' === $filter );
        $needs_session = $needs_presence || 'last_login' === $sort || 'active' === $filter;

        // A signup awaiting verification has no account. Keep it out of user queries and approval actions.
        $pending = array();
        if ( in_array( $filter, array( 'all', 'verification' ), true ) ) {
            foreach ( HMDIA_Registration_Pending::entries() as $entry ) {
                if ( '' !== $search && false === strpos( self::user_directory_fold( $entry['name'] . ' ' . $entry['username'] . ' ' . $entry['email'] ), $search ) ) {
                    continue;
                }
                $pending[ 'signup_' . $entry['id'] ] = $entry;
            }
        }

        $offset = 0;
        if ( 'verification' === $filter || ( 'online' === $filter && ! $tracking ) ) {
            $ranked = array();
            $total = count( $pending );
        } elseif ( '' === $search && ! $needs_session && in_array( $sort, array( 'default', 'registered' ), true ) ) {
            // Each signup can displace at most one account. Widen the requested window only by that many.
            $args = $this->user_directory_query_args( $filter, $period_start );
            $args['orderby'] = array( 'registered' => 'default' === $sort ? 'DESC' : strtoupper( $direction ), 'ID' => 'ASC' );
            $args['fields'] = array( 'ID', 'user_registered' );
            $args['number'] = $per_page + count( $pending );
            $args['offset'] = max( 0, ( $page - 1 ) * $per_page - count( $pending ) );
            $query = new WP_User_Query( $args );
            $total = $query->get_total() + count( $pending );
            $last_page = max( 1, (int) ceil( $total / $per_page ) );
            if ( $total && $page > $last_page ) {
                $args['offset'] = max( 0, ( $last_page - 1 ) * $per_page - count( $pending ) );
                $args['count_total'] = false;
                $query = new WP_User_Query( $args );
            }
            $offset = $args['offset'];
            $ranked = array();
            foreach ( $query->get_results() as $account ) {
                $registered = $account->user_registered ? (int) strtotime( $account->user_registered . ' UTC' ) : 0;
                $ranked[] = array( (int) $account->ID, $registered, 'registered' === $sort ? $registered : 0 );
            }
        } else {
            $ranked = $this->user_directory_candidates( $search, $filter, $sort, $period_start, $needs_session );
            $total = count( $ranked ) + count( $pending );
        }

        foreach ( $pending as $key => $entry ) {
            $value = array( 'role' => '', 'status' => -1, 'registered' => $entry['created'] );
            $ranked[] = array( $key, $entry['created'], $value[ $sort ] ?? 0 );
        }
        $this->sort_user_directory( $ranked, $sort, $direction );
        $page = min( $page, max( 1, (int) ceil( $total / $per_page ) ) );
        $keys = array_column( array_slice( $ranked, ( $page - 1 ) * $per_page - $offset, $per_page ), 0 );
        $ids = array_values( array_filter( $keys, 'is_int' ) );
        $users = $ids ? array_column( get_users( array( 'include' => $ids, 'orderby' => 'include' ) ), null, 'ID' ) : array();
        $is_pro = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled();
        ob_start();
        foreach ( $keys as $key ) {
            if ( isset( $pending[ $key ] ) ) {
                $this->render_pending_registration_row( $pending[ $key ] );
            } elseif ( isset( $users[ $key ] ) ) {
                $this->render_user_directory_row( $users[ $key ], $is_pro, $period_start );
            }
        }
        wp_send_json_success( array( 'html' => ob_get_clean(), 'page' => $page, 'total' => $total, 'per_page' => $per_page, 'server_time' => time() ) );
    }

    private function user_directory_query_args( $filter, $period_start ) {
        $args = array( 'blog_id' => get_current_blog_id() );
        if ( 'new' === $filter ) {
            $args['date_query'] = array( array( 'column' => 'user_registered', 'after' => gmdate( 'Y-m-d H:i:s', $period_start ), 'inclusive' => true ) );
        } elseif ( 'pending' === $filter ) {
            $args['meta_query'] = array( array( 'key' => HMDIA_Registration_Registration_Access::META_STATUS, 'value' => 'pending' ) );
        }
        return $args;
    }

    private static function user_directory_fold( $text ) {
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
    }

    /** Read only one ID-ordered page at a time, with no cached copy of each query result. */
    public static function user_directory_batches( $args ) {
        global $wpdb;
        $args['orderby'] = 'ID';
        $args['order'] = 'ASC';
        $args['number'] = 500;
        $args['count_total'] = false;
        $args['cache_results'] = false;
        $after = 0;
        do {
            $query = new WP_User_Query();
            $query->prepare_query( $args );
            $query->query_where .= $wpdb->prepare( ' AND %i.ID > %d', $wpdb->users, $after );
            $query->query();
            $batch = $query->get_results();
            if ( ! $batch ) {
                break;
            }
            $last = (int) end( $batch )->ID;
            if ( $last <= $after ) {
                break;
            }
            $after = $last;
            yield $batch;
        } while ( count( $batch ) === $args['number'] );
    }

    private function user_directory_candidates( $search, $filter, $sort, $period_start, $needs_session ) {
        $args = $this->user_directory_query_args( $filter, $period_start );
        $args['fields'] = '' === $search ? array( 'ID', 'user_registered' ) : array( 'ID', 'user_registered', 'display_name', 'user_login', 'user_email' );
        $needs_role = '' !== $search || 'role' === $sort;
        $approval_order = array( '' => 0, 'approved' => 1, 'rejected' => 2, 'pending' => 3 );
        $ranked = array();

        // Global derived sorts need candidate keys before slicing. Only the selected page is hydrated for display.
        foreach ( $this->user_directory_batches( $args ) as $batch ) {
            $request_cache_ids = array();
            if ( $needs_session || $needs_role || 'status' === $sort ) {
                $user_ids = wp_list_pluck( $batch, 'ID' );
                if ( ! wp_using_ext_object_cache() ) {
                    // The default object cache retains metadata until request end.
                    // After this batch, clear only the entries we added ourselves.
                    $cached = wp_cache_get_multiple( $user_ids, 'user_meta' );
                    $request_cache_ids = array_keys( array_filter( $cached, static function ( $entry ) {
                        return false === $entry;
                    } ) );
                }
                update_meta_cache( 'user', $user_ids );
            }
            foreach ( $batch as $candidate ) {
                $id = (int) $candidate->ID;
                $role = $needs_role ? $this->user_role_label( new WP_User( $candidate ) ) : '';
                if ( '' !== $search ) {
                    $text = self::user_directory_fold( implode( ' ', array( $candidate->display_name, $candidate->user_login, $candidate->user_email, $role ) ) );
                    if ( false === strpos( $text, $search ) ) {
                        continue;
                    }
                }
                $state = $needs_session ? self::user_session_state( $id ) : array( 'last_activity' => 0, 'last_login' => 0, 'online' => false );
                if ( ( 'online' === $filter && ! $state['online'] ) ||
                    ( 'active' === $filter && max( $state['last_activity'], $state['last_login'] ) < $period_start ) ) {
                    continue;
                }
                $registered = $candidate->user_registered ? (int) strtotime( $candidate->user_registered . ' UTC' ) : 0;
                switch ( $sort ) {
                    case 'role':
                        $value = $role;
                        break;
                    case 'status':
                        $approval = HMDIA_Registration_Registration_Access::status( $id );
                        $value = (int) $state['online'] * count( $approval_order ) + ( $approval_order[ $approval ] ?? 0 );
                        break;
                    case 'registered':
                        $value = $registered;
                        break;
                    case 'last_login':
                        $value = $state['last_login'];
                        break;
                    default:
                        $value = (int) $state['online'];
                        break;
                }
                $ranked[] = array( $id, $registered, $value );
            }
            if ( $request_cache_ids ) {
                wp_cache_delete_multiple( $request_cache_ids, 'user_meta' );
            }
        }

        return $ranked;
    }

    private function sort_user_directory( &$ranked, $sort, $direction ) {
        $collator = 'role' === $sort && class_exists( 'Collator' ) ? Collator::create( get_user_locale() ) : null;
        if ( $collator ) {
            $collator->setStrength( Collator::PRIMARY );
        }
        $descending = 'default' === $sort || 'desc' === $direction;
        usort( $ranked, static function ( $left, $right ) use ( $sort, $descending, $collator ) {
            if ( 'role' === $sort ) {
                $order = $collator ? $collator->compare( $left[2], $right[2] ) : strcasecmp( remove_accents( $left[2] ), remove_accents( $right[2] ) );
            } else {
                $order = $left[2] <=> $right[2];
            }
            if ( $order ) {
                return $descending ? -$order : $order;
            }
            return ( $right[1] <=> $left[1] ) ?: ( $left[0] <=> $right[0] );
        } );
    }

    private function render_pending_registration_row( $entry ) {
        $link = 'magic_link' === $entry['method'];
        $label = $link ? __( 'Resend link', 'hmdia-login-registration' ) : __( 'Resend code', 'hmdia-login-registration' );
        $name = $entry['name'] ?: $entry['username'];
        ?>
        <tr data-sav-user-row data-hmdia-pending-registration="<?php echo esc_attr( $entry['id'] ); ?>" data-method="<?php echo esc_attr( $entry['method'] ); ?>" data-expires="<?php echo esc_attr( $entry['expires'] ); ?>">
            <td>
                <div class="sav-user-identity"><div>
                    <?php if ( $name ) : ?><strong><?php echo esc_html( $name ); ?></strong><?php endif; ?>
                    <span><?php echo esc_html( $entry['email'] ); ?></span>
                    <?php if ( $entry['username'] && $entry['username'] !== $name ) : ?><small>@<?php echo esc_html( $entry['username'] ); ?></small><?php endif; ?>
                </div></div>
            </td>
            <td>—</td>
            <td>
                <span class="hmdia-pending-verification"><?php esc_html_e( 'Pending verification', 'hmdia-login-registration' ); ?></span>
                <small class="sav-last-seen"><?php echo esc_html( $link ? __( 'Magic Link', 'hmdia-login-registration' ) : __( 'Email OTP', 'hmdia-login-registration' ) ); ?></small>
            </td>
            <td><?php echo esc_html( $this->user_date( $entry['created'] ) ); ?></td>
            <td>—</td>
            <td class="sav-users-action-col">
                <div class="sav-user-actions">
                    <button type="button" class="button button-primary" data-hmdia-admin-resend value="<?php echo esc_attr( $entry['id'] ); ?>" data-remaining="<?php echo esc_attr( $entry['remaining'] ); ?>" <?php if ( $entry['disabled'] ) : ?>data-method-disabled<?php endif; ?> <?php disabled( $entry['disabled'] || $entry['remaining'] > 0 ); ?>>
                        <span class="dashicons dashicons-email" aria-hidden="true"></span>
                        <span><?php echo esc_html( $label ); ?><span data-hmdia-countdown></span></span>
                        <span class="screen-reader-text"><?php echo esc_html( $entry['email'] ); ?></span>
                    </button>
                </div>
                <small role="status" data-hmdia-resend-status <?php if ( $entry['disabled'] ) : ?>data-method-disabled<?php endif; ?>><?php echo esc_html( $entry['disabled'] ); ?></small>
            </td>
        </tr>
        <?php
    }

    private function render_user_directory_row( WP_User $user, $is_pro, $period_start ) {
        $state = self::user_session_state( $user->ID );
        $approval_status = HMDIA_Registration_Registration_Access::status( $user->ID );
        $registered_ts = $user->user_registered ? strtotime( $user->user_registered . ' UTC' ) : 0;
        $role = $this->user_role_label( $user );
        $search = self::user_directory_fold( implode( ' ', array( $user->display_name, $user->user_login, $user->user_email, $role ) ) );
        $last_touch = max( absint( $state['last_activity'] ), absint( $state['last_login'] ) );
        $is_new_user = $registered_ts && $registered_ts >= $period_start;
        $is_active_user = $last_touch >= $period_start;
        $is_pending_user = 'pending' === $approval_status;
        ?>
        <tr data-sav-user-row data-sav-user-id="<?php echo esc_attr( $user->ID ); ?>" data-sav-user-approval="<?php echo esc_attr( $approval_status ); ?>" data-sav-user-search-text="<?php echo esc_attr( $search ); ?>" data-sav-user-new="<?php echo $is_new_user ? '1' : '0'; ?>" data-sav-user-active="<?php echo $is_active_user ? '1' : '0'; ?>" data-sav-user-online="<?php echo $state['online'] ? '1' : '0'; ?>" data-sav-user-pending="<?php echo $is_pending_user ? '1' : '0'; ?>" data-sav-sort-role="<?php echo esc_attr( strtolower( $role ) ); ?>" data-sav-sort-status="<?php echo $state['online'] ? '1' : '0'; ?>" data-sav-sort-registered="<?php echo esc_attr( $registered_ts ); ?>" data-sav-sort-last-login="<?php echo esc_attr( absint( $state['last_login'] ) ); ?>">
            <td>
                <button type="button" class="sav-user-identity sav-user-identity-button" data-sav-user-open data-user-id="<?php echo esc_attr( $user->ID ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: user display name. */ __( 'View %s', 'hmdia-login-registration' ), $user->display_name ? $user->display_name : $user->user_login ) ); ?>">
                    <?php echo wp_kses_post( get_avatar( $user->ID, 38, '', '', array( 'class' => 'sav-user-avatar' ) ) ); ?>
                    <div><strong data-sav-user-row-name><?php echo esc_html( $user->display_name ? $user->display_name : $user->user_login ); ?></strong><span data-sav-user-row-email><?php echo esc_html( $user->user_email ); ?></span><small>@<?php echo esc_html( $user->user_login ); ?></small></div>
                </button>
            </td>
            <td><span class="sav-role-badge"><?php echo esc_html( $role ); ?></span></td>
            <td >
                <span class="sav-presence <?php echo $state['online'] ? 'is-online' : 'is-offline'; ?>" data-sav-user-status>
                    <i aria-hidden="true"></i><?php echo esc_html( empty( $state['tracking_enabled'] ) ? __( 'Tracking off', 'hmdia-login-registration' ) : ( $state['online'] ? __( 'Online', 'hmdia-login-registration' ) : __( 'Offline', 'hmdia-login-registration' ) ) ); ?>
                </span>
                <?php if ( $state['last_activity'] ) : ?><small class="sav-last-seen"><?php echo esc_html( sprintf( /* translators: 1: this->user date state last activity. */ __( 'Last activity: %s', 'hmdia-login-registration' ), $this->user_date( $state['last_activity'] ) ) ); ?></small><?php endif; ?>
                <?php if ( in_array( $approval_status, array( 'pending', 'approved', 'rejected' ), true ) ) : ?><small class="sav-approval-status is-<?php echo esc_attr( $approval_status ); ?>"><?php echo esc_html( sprintf( /* translators: 1: ucfirst approval status. */ __( 'Registration: %s', 'hmdia-login-registration' ), ucfirst( $approval_status ) ) ); ?></small><?php endif; ?>
            </td>
            <td ><?php echo esc_html( $registered_ts ? $this->user_date( $registered_ts ) : '—' ); ?></td>
            <td ><?php echo esc_html( $this->user_date( $state['last_login'], __( 'Not recorded yet', 'hmdia-login-registration' ) ) ); ?></td>
            <td class="sav-users-action-col">
                <?php
                $force_logout_enabled = $is_pro && $state['has_session'];
                $edit_user_url = current_user_can( 'edit_user', $user->ID ) ? get_edit_user_link( $user->ID ) : '';
                ?>
                <div class="sav-user-actions">
                    <?php if ( in_array( $approval_status, array( 'pending', 'rejected' ), true ) ) :
                        $approve_url = wp_nonce_url( add_query_arg( array( 'action' => 'hmdia_registration_registration_decision', 'decision' => 'approve', 'user_id' => $user->ID ), admin_url( 'admin-post.php' ) ), 'hmdia_registration_registration_decision_' . $user->ID );
                    ?>
                        <a class="button button-primary sav-approve-user" href="<?php echo esc_url( $approve_url ); ?>"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Approve', 'hmdia-login-registration' ); ?></span></a>
                    <?php endif; ?>
                    <?php if ( 'pending' === $approval_status ) :
                        $reject_url = wp_nonce_url( add_query_arg( array( 'action' => 'hmdia_registration_registration_decision', 'decision' => 'reject', 'user_id' => $user->ID ), admin_url( 'admin-post.php' ) ), 'hmdia_registration_registration_decision_' . $user->ID );
                    ?>
                        <a class="button sav-reject-user" href="<?php echo esc_url( $reject_url ); ?>" data-sav-reject-registration><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Reject', 'hmdia-login-registration' ); ?></span></a>
                    <?php endif; ?>
                    <?php if ( $edit_user_url ) : ?>
                        <button type="button" class="button button-primary sav-edit-user" data-sav-user-open data-user-id="<?php echo esc_attr( $user->ID ); ?>">
                            <span class="dashicons dashicons-edit" aria-hidden="true"></span><span><?php esc_html_e( 'View / Edit', 'hmdia-login-registration' ); ?></span>
                        </button>
                    <?php endif; ?>
                    <button type="button" class="button sav-force-logout sav-danger-action<?php echo $force_logout_enabled ? '' : ' is-disabled'; ?>" data-sav-force-logout data-user-id="<?php echo esc_attr( $user->ID ); ?>" data-user-name="<?php echo esc_attr( $user->display_name ? $user->display_name : $user->user_login ); ?>" <?php disabled( ! $force_logout_enabled ); ?> aria-disabled="<?php echo $force_logout_enabled ? 'false' : 'true'; ?>" title="<?php echo esc_attr( ! $is_pro ? __( 'Activate a valid license to manage user sessions.', 'hmdia-login-registration' ) : ( $state['has_session'] ? __( 'Force logout from all devices', 'hmdia-login-registration' ) : __( 'This user has no active WordPress sessions.', 'hmdia-login-registration' ) ) ); ?>">
                        <span class="dashicons dashicons-exit" aria-hidden="true"></span><span><?php esc_html_e( 'Force logout', 'hmdia-login-registration' ); ?></span>
                    </button>
                </div>
            </td>
        </tr>
        <?php
    }

    private function render_users_tab() {
        $is_pro = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled();
        $analytics_url = apply_filters( 'hmdia_registration_user_analytics_url', '' );
        $analytics_url = is_string( $analytics_url ) ? $analytics_url : '';
        ?>
        <div class="sav-users-view-tabs" role="tablist" aria-label="<?php esc_attr_e( 'User management views', 'hmdia-login-registration' ); ?>">
            <button type="button" class="active" data-sav-users-view="directory" role="tab" aria-selected="true"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><span><?php esc_html_e( 'All Users', 'hmdia-login-registration' ); ?></span></button>
            <?php HMDIA_Registration_Analytics::render_tab(); ?>
            <button type="button" data-sav-users-view="temporary" role="tab" aria-selected="false"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><span><?php esc_html_e( 'Temporary Login Access', 'hmdia-login-registration' ); ?></span><?php if ( ! $is_pro ) : ?><span class="sav-pro-badge sav-users-view-pro-badge" data-sav-pro-feature="<?php esc_attr_e( 'Temporary Login Access', 'hmdia-login-registration' ); ?>">PRO</span><?php endif; ?></button>
        </div>
        <section class="sav-users-view-panel active" data-sav-users-view-panel="directory" data-sav-user-directory data-nonce="<?php echo esc_attr( wp_create_nonce( 'hmdia_registration_user_directory' ) ); ?>">
        <article class="sav-card sav-users-card sav-directory-card">
            <div class="sav-activity-toolbar sav-directory-toolbar">
                <div>
                    <div class="sav-pro-title-row">
                        <h2 class="sav-option-heading-line"><span><?php esc_html_e( 'All Users', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'users_user_directory', __( 'All Users', 'hmdia-login-registration' ), array( __( 'Manage WordPress users and registration approvals. Online status reflects active sessions with recent activity; Force logout ends active sessions on every device.', 'hmdia-login-registration' ) ) ); ?></h2>
                        
                    </div>
                </div>
                <?php if ( HMDIA_Registration_User_Create::can_create() && HMDIA_Registration_User_Create::roles() ) : ?>
                    <button type="button" class="button button-primary hmdia-user-create-open" data-hmdia-user-create-open><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span><?php esc_html_e( 'Add new user', 'hmdia-login-registration' ); ?></span></button>
                    <noscript><a href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Add new user in WordPress', 'hmdia-login-registration' ); ?></a></noscript>
                <?php elseif ( is_multisite() && current_user_can( 'manage_options' ) && current_user_can( 'create_users' ) ) : ?>
                    <a class="button button-primary" href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Add new user', 'hmdia-login-registration' ); ?></a>
                <?php endif; ?>
            </div>
            <?php if ( $analytics_url ) : ?>
                <p class="hmdia-registration-analytics-link"><a class="button" href="<?php echo esc_url( $analytics_url ); ?>"><?php esc_html_e( 'View user analytics', 'hmdia-login-registration' ); ?></a></p>
            <?php endif; ?>
                    <div class="sav-user-directory-tracking-setting<?php echo $is_pro ? '' : ' sav-pro-locked'; ?>">
                        <label class="sav-field sav-online-tracking-field">
                            <span class="sav-option-label-line"><strong><?php esc_html_e( 'Online status tracking interval', 'hmdia-login-registration' ); ?></strong><?php if ( ! $is_pro ) : ?><span class="sav-pro-badge sav-pro-inline-badge" data-sav-pro-feature="<?php esc_attr_e( 'Online status tracking', 'hmdia-login-registration' ); ?>"><?php esc_html_e( 'Requires Pro', 'hmdia-login-registration' ); ?></span><?php endif; ?><?php $this->info_help( 'users_online_tracking', __( 'Online status tracking interval', 'hmdia-login-registration' ), array( __( 'Shorter intervals improve accuracy but increase database activity. Five minutes is recommended. Choose Never to disable tracking.', 'hmdia-login-registration' ) ) ); ?></span>
                            <select name="sav[online_status_tracking_interval]" <?php disabled( ! $is_pro ); ?>>
                                <option value="0" <?php selected( 0, absint( self::get( 'online_status_tracking_interval' ) ) ); ?>><?php esc_html_e( 'Never', 'hmdia-login-registration' ); ?></option>
                                <option value="1" <?php selected( 1, absint( self::get( 'online_status_tracking_interval' ) ) ); ?>><?php esc_html_e( 'Every 1 minute — highest database activity', 'hmdia-login-registration' ); ?></option>
                                <option value="5" <?php selected( 5, absint( self::get( 'online_status_tracking_interval' ) ) ); ?>><?php esc_html_e( 'Every 5 minutes — Recommended', 'hmdia-login-registration' ); ?></option>
                                <option value="10" <?php selected( 10, absint( self::get( 'online_status_tracking_interval' ) ) ); ?>><?php esc_html_e( 'Every 10 minutes', 'hmdia-login-registration' ); ?></option>
                                <option value="15" <?php selected( 15, absint( self::get( 'online_status_tracking_interval' ) ) ); ?>><?php esc_html_e( 'Every 15 minutes', 'hmdia-login-registration' ); ?></option>
                                <option value="30" <?php selected( 30, absint( self::get( 'online_status_tracking_interval' ) ) ); ?>><?php esc_html_e( 'Every 30 minutes', 'hmdia-login-registration' ); ?></option>
                            </select>
                        </label>
                    </div>

            <div class="sav-activity-filters sav-directory-filters">
                <span data-sav-users-visible hidden>0</span>
                <label class="sav-users-search">
                    <span class="dashicons dashicons-search" aria-hidden="true"></span>
                    <input type="search" placeholder="<?php esc_attr_e( 'Search users by name, username, email or role…', 'hmdia-login-registration' ); ?>" data-sav-user-search >
                </label>
                <label class="sav-user-filter-field">
                    <span class="screen-reader-text"><?php esc_html_e( 'Filter users', 'hmdia-login-registration' ); ?></span>
                    <select data-sav-user-filter aria-label="<?php esc_attr_e( 'Filter users', 'hmdia-login-registration' ); ?>">
                        <option value="all"><?php esc_html_e( 'All users', 'hmdia-login-registration' ); ?></option>
                        <option value="new"><?php esc_html_e( 'New users', 'hmdia-login-registration' ); ?></option>
                        <option value="active"><?php esc_html_e( 'Active users', 'hmdia-login-registration' ); ?></option>
                        <option value="online"><?php esc_html_e( 'Online users', 'hmdia-login-registration' ); ?></option>
                        <option value="verification"><?php esc_html_e( 'Pending verification', 'hmdia-login-registration' ); ?></option>
                        <option value="pending"><?php esc_html_e( 'Pending approval', 'hmdia-login-registration' ); ?></option>
                    </select>
                </label>
            </div>
            <div class="sav-users-table-wrap">
                <table class="sav-users-table">
                    <thead><tr>
                        <th><?php esc_html_e( 'User', 'hmdia-login-registration' ); ?></th>
                        <th data-sav-sort-heading="role"><button type="button" class="sav-users-sort" data-sav-user-sort="role"><span><?php esc_html_e( 'Role', 'hmdia-login-registration' ); ?></span><i aria-hidden="true">↕</i></button></th>
                        <th data-sav-sort-heading="status"><button type="button" class="sav-users-sort" data-sav-user-sort="status"><span><?php esc_html_e( 'Status', 'hmdia-login-registration' ); ?></span><i aria-hidden="true">↕</i></button></th>
                        <th data-sav-sort-heading="registered"><button type="button" class="sav-users-sort" data-sav-user-sort="registered"><span><?php esc_html_e( 'Registration date', 'hmdia-login-registration' ); ?></span><i aria-hidden="true">↕</i></button></th>
                        <th data-sav-sort-heading="last_login"><button type="button" class="sav-users-sort" data-sav-user-sort="last_login"><span><?php esc_html_e( 'Last sign-in', 'hmdia-login-registration' ); ?></span><i aria-hidden="true">↕</i></button></th>
                        <th class="sav-users-action-col"><?php esc_html_e( 'Action', 'hmdia-login-registration' ); ?></th>
                    </tr></thead>
                    <tbody data-sav-user-directory-rows
                        data-sending="<?php esc_attr_e( 'Sending…', 'hmdia-login-registration' ); ?>"
                        data-resend-error="<?php esc_attr_e( 'Could not resend verification. Please try again.', 'hmdia-login-registration' ); ?>"
                        data-countdown="<?php
                            /* translators: %s: seconds until the registration email can be sent again. */
                            esc_attr_e( ' (%ss)', 'hmdia-login-registration' );
                        ?>"></tbody>
                </table>
            </div>
            <p data-sav-user-directory-status role="status" hidden
                data-loading="<?php esc_attr_e( 'Loading users…', 'hmdia-login-registration' ); ?>"
                data-empty="<?php esc_attr_e( 'No users match your search or filter.', 'hmdia-login-registration' ); ?>"
                data-error="<?php esc_attr_e( 'Could not load users. Please try again.', 'hmdia-login-registration' ); ?>"></p>
            <button type="button" class="button" data-sav-user-directory-retry hidden><?php esc_html_e( 'Retry', 'hmdia-login-registration' ); ?></button>
            <nav class="sav-table-pagination hmdia-pagination" data-sav-user-pagination aria-label="<?php esc_attr_e( 'All Users pagination', 'hmdia-login-registration' ); ?>"></nav>
        </article>
        </section>
        <div class="sav-user-modal" data-sav-user-modal hidden aria-hidden="true">
            <div class="sav-user-modal-backdrop" data-sav-user-modal-close></div>
            <section class="sav-user-modal-dialog" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'User details panel', 'hmdia-login-registration' ); ?>">
                <button type="button" class="sav-user-modal-close" data-sav-user-modal-close aria-label="<?php esc_attr_e( 'Close user details panel', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
                <div class="sav-user-modal-body" data-sav-user-modal-body>
                    <div class="sav-user-modal-loading"><span class="spinner is-active" aria-hidden="true"></span><span><?php esc_html_e( 'Loading user details…', 'hmdia-login-registration' ); ?></span></div>
                </div>
            </section>
        </div>
        <?php HMDIA_Registration_Analytics::render_panel(); ?>
        <?php $this->render_temporary_access(); ?>
        <?php
    }

    /**
     * Render the commercial license controls inside License & Addons.
     *
     * This is presentation only; the optional Pro add-on remains the sole
     * provider of license state and remote license actions.
     */
    private function render_license_addons_section( $license_snapshot, $pro_installed ) {
        $license_key           = $pro_installed && isset( $license_snapshot['key'] ) ? trim( (string) $license_snapshot['key'] ) : '';
        $license_state         = $pro_installed && isset( $license_snapshot['state'] ) && is_array( $license_snapshot['state'] ) ? $license_snapshot['state'] : array();
        $license_status        = $pro_installed && isset( $license_snapshot['status'] ) ? sanitize_key( (string) $license_snapshot['status'] ) : 'pro_missing';
        $license_active        = $pro_installed && ! empty( $license_snapshot['active'] );
        $license_state_matches = $pro_installed && ! empty( $license_snapshot['state_matches'] );
        $upgrade_url           = HMDIA_Registration_Addons_Admin::purchase_url();
        ?>
        <div class="sav-license-addons-section">
            <?php if ( ! $pro_installed ) : ?>
                <?php
                // Local availability only determines which WordPress screen to link to.
                $pro_files_present = defined( 'WP_PLUGIN_DIR' ) && is_file( trailingslashit( WP_PLUGIN_DIR ) . 'hmdia-login-registration-pro/hmdia-login-registration-pro.php' );
                $can_install_pro   = current_user_can( 'install_plugins' ) && current_user_can( 'upload_plugins' );
                $pro_upload_url    = is_multisite() ? network_admin_url( 'plugin-install.php?tab=upload' ) : admin_url( 'plugin-install.php?tab=upload' );
                ?>
                <div class="sav-license-intro-grid">
                    <article class="sav-card sav-license-intro-card">
                        <div class="sav-license-intro-heading">
                            <span class="sav-addon-icon" aria-hidden="true"><span class="dashicons dashicons-awards"></span></span>
                            <div class="sav-license-intro-copy">
                                <h3 class="sav-option-label-line"><span><?php esc_html_e( 'HMDIA Pro', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'pro_overview', __( 'HMDIA Pro', 'hmdia-login-registration' ), array( __( 'Install HMDIA Login & Registration Pro to activate a license and unlock premium features and optional add-ons.', 'hmdia-login-registration' ) ) ); ?></h3>
                                <span class="sav-license-availability"><?php echo esc_html( $pro_files_present ? __( 'Installed, inactive', 'hmdia-login-registration' ) : __( 'Not installed', 'hmdia-login-registration' ) ); ?></span>
                            </div>
                        </div>
                        <div class="sav-license-intro-actions"><a class="button button-primary" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-star-filled" aria-hidden="true"></span><span><?php esc_html_e( 'Get HMDIA Pro', 'hmdia-login-registration' ); ?></span></a></div>
                    </article>
                    <article class="sav-card sav-license-intro-card">
                        <div class="sav-license-intro-heading">
                            <span class="sav-addon-icon" aria-hidden="true"><span class="dashicons dashicons-upload"></span></span>
                            <div class="sav-license-intro-copy">
                                <h3 class="sav-option-label-line"><span><?php esc_html_e( 'Already purchased?', 'hmdia-login-registration' ); ?></span><?php $this->info_help( 'install_pro', __( 'Already purchased?', 'hmdia-login-registration' ), array( __( 'Install and activate the Pro ZIP from your HMDIA account, then enter your license key here.', 'hmdia-login-registration' ) ) ); ?></h3>
                            </div>
                        </div>
                        <div class="sav-license-intro-actions">
                            <?php if ( $pro_files_present ) : ?>
                                <a class="button" href="<?php echo esc_url( self_admin_url( 'plugins.php' ) ); ?>"><span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span><span><?php esc_html_e( 'Open Plugins', 'hmdia-login-registration' ); ?></span></a>
                            <?php elseif ( $can_install_pro ) : ?>
                                <a class="button" href="<?php echo esc_url( $pro_upload_url ); ?>"><span class="dashicons dashicons-upload" aria-hidden="true"></span><span><?php esc_html_e( 'Install Pro ZIP', 'hmdia-login-registration' ); ?></span></a>
                            <?php else : ?>
                                <span class="sav-license-install-unavailable"><?php esc_html_e( 'Plugin installation requires administrator access.', 'hmdia-login-registration' ); ?></span>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            <?php else : ?>
                <div class="sav-grid two sav-license-grid">
                    <article class="sav-card sav-license-card">
                        <div class="sav-card-heading"><div><h2><?php esc_html_e( 'License key', 'hmdia-login-registration' ); ?></h2></div></div>
                        <div class="sav-license-key-row">
                            <label class="sav-field sav-field-text"><span><?php esc_html_e( 'License key', 'hmdia-login-registration' ); ?></span>
                                <span class="sav-license-key-control">
                                    <input type="<?php echo $license_active ? 'password' : 'text'; ?>" value="<?php echo esc_attr( $license_key ); ?>" autocomplete="off" spellcheck="false" data-sav-license-key-input />
                                    <button type="button" class="sav-license-key-toggle" data-sav-license-key-toggle aria-pressed="<?php echo $license_active ? 'false' : 'true'; ?>" aria-label="<?php echo esc_attr( $license_active ? __( 'Show license key', 'hmdia-login-registration' ) : __( 'Hide license key', 'hmdia-login-registration' ) ); ?>" title="<?php echo esc_attr( $license_active ? __( 'Show license key', 'hmdia-login-registration' ) : __( 'Hide license key', 'hmdia-login-registration' ) ); ?>"><span class="dashicons <?php echo $license_active ? 'dashicons-visibility' : 'dashicons-hidden'; ?>" aria-hidden="true"></span></button>
                                </span>
                            </label>
                        </div>
                        <div class="sav-license-actions">
                            <button type="button" class="button button-primary sav-license-action" data-sav-license-action="activate"<?php if ( $license_active ) : ?> hidden<?php endif; ?>><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Activate license', 'hmdia-login-registration' ); ?></span></button>
                            <?php if ( $license_key ) : ?><button type="button" class="button sav-license-action" data-sav-license-action="check"><span class="dashicons dashicons-update" aria-hidden="true"></span><span><?php esc_html_e( 'Check license', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                            <?php if ( $license_key ) : ?><button type="button" class="button sav-license-action sav-license-deactivate sav-danger-action" data-sav-license-action="deactivate"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span><span><?php esc_html_e( 'Deactivate', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                        </div>
                        <div class="sav-license-ajax-status" data-sav-license-status-message aria-live="polite"></div>
                    </article>
                    <article class="sav-card sav-license-status-card">
                        <div class="sav-card-heading"><div><h2 class="sav-option-label-line"><span><?php esc_html_e( 'License status', 'hmdia-login-registration' ); ?></span><?php if ( ! $license_active ) : ?><?php $this->info_help( 'license_activation', __( 'License status', 'hmdia-login-registration' ), array( __( 'Activate a license key to unlock Pro features.', 'hmdia-login-registration' ) ) ); ?><?php endif; ?></h2></div></div>
                        <div class="sav-license-status <?php echo $license_active ? 'is-saved' : 'is-inactive'; ?>">
                            <span class="dashicons <?php echo $license_active ? 'dashicons-awards' : 'dashicons-lock'; ?>" aria-hidden="true"></span>
                            <div><strong><?php echo esc_html( $license_active ? __( 'Pro active', 'hmdia-login-registration' ) : ( $license_key ? ( $license_state_matches ? ucwords( str_replace( '_', ' ', $license_status ) ) : __( 'Not activated', 'hmdia-login-registration' ) ) : __( 'Free', 'hmdia-login-registration' ) ) ); ?></strong>
                            </div>
                        </div>
                        <?php if ( ! empty( $license_state['last_error'] ) ) : ?><p class="sav-license-last-error"><?php echo esc_html( $license_state['last_error'] ); ?></p><?php endif; ?>
                    </article>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    public function page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $auth_page_defaults_previewed = self::preview_auth_page_defaults();
        $show_setup_wizard = ! empty( $_GET['sav_setup_wizard'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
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
        <div class="wrap sav-admin-wrap<?php echo $show_setup_wizard ? ' sav-wizard-background' : ''; ?>"<?php echo $show_setup_wizard ? ' inert aria-hidden="true"' : ''; ?>>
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
                        <?php if ( ! $show_setup_wizard ) { $this->render_sqlite_compatibility_notice(); } ?>
                        <?php $this->render_cache_notice( $show_setup_wizard ); ?>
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
                                            $sav_show_redirect_toggle = self::admin_login_page_ready( $sav_redirect_page_status );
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
                                        <?php if ( $sav_redirect_enabled ) : ?>
                                            <label class="sav-general-block" data-hmdia-redirect-recovery <?php echo $sav_show_redirect_toggle ? 'hidden' : ''; ?>>
                                                <input type="checkbox" name="sav[redirect_wordpress_auth_to_hmdia_present]" value="1" <?php disabled( $sav_show_redirect_toggle ); ?>>
                                                <?php esc_html_e( 'The Login page is unavailable. Turn off the saved WordPress login redirect.', 'hmdia-login-registration' ); ?>
                                            </label>
                                        <?php endif; ?>
                                        <div class="sav-general-block sav-wordpress-auth-redirect-card" data-sav-wordpress-auth-redirect <?php echo $sav_show_redirect_toggle ? '' : 'hidden'; ?>>
                                            <input type="hidden" name="sav[redirect_wordpress_auth_to_hmdia_present]" value="1" <?php disabled( ! $sav_show_redirect_toggle ); ?>>
                                            <label class="sav-toggle-row sav-auth-redirect-toggle-row">
                                                <span class="sav-option-label-line"><span><strong><?php esc_html_e( 'Redirect default WordPress login page', 'hmdia-login-registration' ); ?></strong></span><?php $this->info_help( 'auth_redirect' ); ?></span>
                                                <span class="sav-switch"><input type="checkbox" name="sav[redirect_wordpress_auth_to_hmdia]" value="1" data-sav-auth-redirect-toggle aria-label="<?php esc_attr_e( 'Redirect default WordPress login page', 'hmdia-login-registration' ); ?>" <?php checked( $sav_redirect_enabled ); ?> <?php disabled( ! $sav_show_redirect_toggle ); ?>><i></i></span>
                                            </label>
                                            <?php $this->render_login_redirect_warning( 'setup' ); ?>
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
                                            <h3><?php esc_html_e( 'Restrict WordPress Dashboard Access', 'hmdia-login-registration' ); ?></h3>
                                            <p class="sav-dashboard-restriction-description"><?php esc_html_e( 'Selected roles cannot access the WordPress dashboard or see the admin bar. Administrators are exempt.', 'hmdia-login-registration' ); ?></p>
                                            
                                            <?php $this->admin_bar_role_fields(); ?>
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
        <?php if ( $show_setup_wizard ) : ?>
            <?php $this->setup_wizard_page(); ?>
        <?php endif; ?>
        <?php
        if ( $auth_page_defaults_previewed ) {
            unset( self::$admin_page_suggestions[ get_current_blog_id() ] );
            self::clear_cache();
        }
    }

    /**
     * Enforce object-level user authorization, including Multisite boundaries.
     */
    public static function can_manage_target_user( $user_id ) {
        $user_id = absint( $user_id );
        if ( ! $user_id || ! current_user_can( 'edit_user', $user_id ) ) {
            return false;
        }
        if ( is_multisite() ) {
            if ( is_super_admin( $user_id ) && ! is_super_admin() ) {
                return false;
            }
            if ( ! is_super_admin() && function_exists( 'is_user_member_of_blog' ) && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
                return false;
            }
        }
        return true;
    }


    /**
     * Return the HMDIA User Details drawer for a WordPress user.
     * The modal intentionally exposes only account-management information and
     * never outputs authentication secrets, session tokens, password hashes,
     * passkey credential IDs/public keys, or recovery-code hashes.
     */
    public function user_details() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to view user details.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_user_manager' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'nonce', 'user_id' ), array() );

        $user_id = HMDIA_Registration_Security::post_id( 'user_id' );
        $user    = $user_id ? get_userdata( $user_id ) : false;
        if ( ! ( $user instanceof WP_User ) ) {
            wp_send_json_error( array( 'message' => __( 'User not found.', 'hmdia-login-registration' ) ), 404 );
        }

        if ( ! self::can_manage_target_user( $user_id ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to view this user.', 'hmdia-login-registration' ) ), 403 );
        }

        wp_send_json_success(
            array(
                'html' => $this->render_user_details_modal_content( $user ),
            )
        );
    }

    /**
     * Save the editable Profile and Account fields from the HMDIA user drawer.
     */
    public function update_user_details() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to edit users.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_user_manager' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'display_name', 'email', 'first_name', 'last_name', 'nonce', 'role', 'user_id', 'user_url' ), array() );

        $user_id = HMDIA_Registration_Security::post_id( 'user_id' );
        $user    = $user_id ? get_userdata( $user_id ) : false;
        if ( ! ( $user instanceof WP_User ) ) {
            wp_send_json_error( array( 'message' => __( 'User not found.', 'hmdia-login-registration' ) ), 404 );
        }
        if ( ! self::can_manage_target_user( $user_id ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this user.', 'hmdia-login-registration' ) ), 403 );
        }

        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        if ( ! is_email( $email ) ) {
            wp_send_json_error( array( 'message' => __( 'Enter a valid email address.', 'hmdia-login-registration' ) ), 400 );
        }
        $existing_email_user = email_exists( $email );
        if ( $existing_email_user && absint( $existing_email_user ) !== $user_id ) {
            wp_send_json_error( array( 'message' => __( 'That email address is already used by another WordPress account.', 'hmdia-login-registration' ) ), 409 );
        }

        $display_name = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';
        if ( '' === $display_name ) {
            $display_name = $user->user_login;
        }

        $updated = wp_update_user(
            array(
                'ID'           => $user_id,
                'first_name'   => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
                'last_name'    => isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '',
                'display_name' => $display_name,
                'user_email'   => $email,
                'user_url'     => isset( $_POST['user_url'] ) ? esc_url_raw( wp_unslash( $_POST['user_url'] ) ) : '',
            )
        );
        if ( is_wp_error( $updated ) ) {
            wp_send_json_error( array( 'message' => $updated->get_error_message() ), 400 );
        }

        $requested_role = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : '';
        if ( '' !== $requested_role && $this->can_change_user_role( $user_id ) ) {
            if ( ! function_exists( 'get_editable_roles' ) ) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
            }
            $editable_roles = get_editable_roles();
            if ( ! isset( $editable_roles[ $requested_role ] ) ) {
                wp_send_json_error( array( 'message' => __( 'You are not allowed to assign that role.', 'hmdia-login-registration' ) ), 403 );
            }
            $role_user = new WP_User( $user_id );
            if ( ! in_array( $requested_role, (array) $role_user->roles, true ) || count( (array) $role_user->roles ) !== 1 ) {
                $role_user->set_role( $requested_role );
            }
        }

        $user = get_userdata( $user_id );
        if ( ! ( $user instanceof WP_User ) ) {
            wp_send_json_error( array( 'message' => __( 'The user was updated, but the refreshed profile could not be loaded.', 'hmdia-login-registration' ) ), 500 );
        }
        $role_label = $this->user_role_label( $user );
        $search     = strtolower( implode( ' ', array( $user->display_name, $user->user_login, $user->user_email, $role_label ) ) );

        wp_send_json_success(
            array(
                'message' => __( 'User changes saved.', 'hmdia-login-registration' ),
                'user'    => array(
                    'id'           => $user_id,
                    'display_name' => $user->display_name ? $user->display_name : $user->user_login,
                    'email'        => $user->user_email,
                    'username'     => $user->user_login,
                    'role'         => $role_label,
                    'role_sort'    => strtolower( $role_label ),
                    'search_text'  => $search,
                    'avatar_url'   => get_avatar_url( $user_id, array( 'size' => 76 ) ),
                ),
            )
        );
    }

    /**
     * Send the HMDIA-designed password-reset message from the User Details modal.
     */
    public function send_user_password_reset() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to manage this user.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_user_manager' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'nonce', 'user_id' ), array() );

        $user_id = HMDIA_Registration_Security::post_id( 'user_id' );
        $user    = $user_id ? get_userdata( $user_id ) : false;
        if ( ! ( $user instanceof WP_User ) ) {
            wp_send_json_error( array( 'message' => __( 'User not found.', 'hmdia-login-registration' ) ), 404 );
        }
        if ( ! self::can_manage_target_user( $user_id ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to manage this user.', 'hmdia-login-registration' ) ), 403 );
        }

        $result = HMDIA_Registration_Mailer::send_admin_password_reset( $user );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
        }
        wp_send_json_success( array( 'message' => __( 'Password reset email sent.', 'hmdia-login-registration' ) ) );
    }

    /**
     * Approve/reject a pending registration without leaving the User Directory drawer.
     */
    public function user_registration_decision() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to review registrations.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_user_manager' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'decision', 'nonce', 'user_id' ), array() );

        $user_id  = HMDIA_Registration_Security::post_id( 'user_id' );
        $decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
        if ( ! class_exists( 'HMDIA_Registration_Registration_Access' ) ) {
            wp_send_json_error( array( 'message' => __( 'Registration approval is unavailable.', 'hmdia-login-registration' ) ), 500 );
        }
        $status = HMDIA_Registration_Registration_Access::apply_decision( $user_id, $decision );
        if ( is_wp_error( $status ) ) {
            wp_send_json_error( array( 'message' => $status->get_error_message() ), 400 );
        }

        wp_send_json_success(
            array(
                'message' => 'approved' === $status ? __( 'Registration approved.', 'hmdia-login-registration' ) : __( 'Registration rejected.', 'hmdia-login-registration' ),
                'status'  => $status,
                'label'   => ucfirst( $status ),
            )
        );
    }

    /**
     * Delete a WordPress user from the HMDIA User Details drawer.
     * Content is reassigned to the administrator performing the deletion so
     * this compact action cannot accidentally delete authored site content.
     */
    public function delete_user() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to delete users.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_user_manager' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'nonce', 'user_id' ), array() );

        $user_id = HMDIA_Registration_Security::post_id( 'user_id' );
        $user    = $user_id ? get_userdata( $user_id ) : false;
        if ( ! ( $user instanceof WP_User ) ) {
            wp_send_json_error( array( 'message' => __( 'User not found.', 'hmdia-login-registration' ) ), 404 );
        }
        if ( get_current_user_id() === $user_id ) {
            wp_send_json_error( array( 'message' => __( 'You cannot delete your own account from the All Users view.', 'hmdia-login-registration' ) ), 400 );
        }
        if ( ! current_user_can( 'delete_user', $user_id ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to delete this user.', 'hmdia-login-registration' ) ), 403 );
        }
        if ( is_multisite() && is_super_admin( $user_id ) ) {
            wp_send_json_error( array( 'message' => __( 'A network Super Admin cannot be deleted from this site-level user manager.', 'hmdia-login-registration' ) ), 403 );
        }

        if ( ! function_exists( 'wp_delete_user' ) ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        $approval_status = class_exists( 'HMDIA_Registration_Registration_Access' ) ? HMDIA_Registration_Registration_Access::status( $user_id ) : '';
        $reassign_id     = get_current_user_id();
        $delete_vars     = array();
        $former_email    = sanitize_email( $user->user_email );
        $is_temporary    = class_exists( HMDIA_Registration_Features::pro_class( 'temporary-access' ) ) && HMDIA_Registration_Features::pro_class( 'temporary-access' )::is_temporary_user( $user_id );
        if ( class_exists( 'HMDIA_Registration_Mailer' ) && ! $is_temporary ) {
            $actor = wp_get_current_user();
            $actor_name = $actor instanceof WP_User && $actor->exists()
                ? ( $actor->display_name ? $actor->display_name : $actor->user_login )
                : __( 'Site administrator', 'hmdia-login-registration' );
            $delete_vars = HMDIA_Registration_Mailer::user_vars( $user, array( 'deleted_by' => $actor_name ) );
        }
        $deleted         = wp_delete_user( $user_id, $reassign_id );
        if ( ! $deleted ) {
            wp_send_json_error( array( 'message' => __( 'WordPress could not delete this user.', 'hmdia-login-registration' ) ), 500 );
        }

        if ( $delete_vars ) {
            if ( is_email( $former_email ) ) {
                HMDIA_Registration_Mailer::send( $former_email, 'account_deleted_user', $delete_vars );
            }
            $admin_email = sanitize_email( self::get_saved( 'admin_notify_email' ) );
            if ( ! $admin_email ) {
                $admin_email = sanitize_email( get_option( 'admin_email' ) );
            }
            if ( is_email( $admin_email ) ) {
                HMDIA_Registration_Mailer::send( $admin_email, 'account_deleted_admin', $delete_vars );
            }
        }

        wp_send_json_success(
            array(
                'message'         => __( 'User deleted. Their WordPress content was reassigned to your account.', 'hmdia-login-registration' ),
                'user_id'         => $user_id,
                'approval_status' => $approval_status,
            )
        );
    }

    private function can_change_user_role( $user_id ) {
        $user_id = absint( $user_id );
        if ( ! $user_id || get_current_user_id() === $user_id ) {
            return false;
        }
        if ( is_multisite() && is_super_admin( $user_id ) ) {
            return false;
        }
        return current_user_can( 'promote_user', $user_id );
    }

    /**
     * Convert a WordPress session user-agent string into a short readable label.
     */
    private function user_agent_label( $user_agent ) {
        $user_agent = sanitize_text_field( (string) $user_agent );
        if ( '' === $user_agent ) {
            return __( 'Unknown device', 'hmdia-login-registration' );
        }

        $browser = __( 'Browser', 'hmdia-login-registration' );
        if ( false !== stripos( $user_agent, 'Edg/' ) ) {
            $browser = 'Edge';
        } elseif ( false !== stripos( $user_agent, 'Firefox/' ) ) {
            $browser = 'Firefox';
        } elseif ( false !== stripos( $user_agent, 'Chrome/' ) || false !== stripos( $user_agent, 'CriOS/' ) ) {
            $browser = 'Chrome';
        } elseif ( false !== stripos( $user_agent, 'Safari/' ) ) {
            $browser = 'Safari';
        }

        $platform = '';
        if ( false !== stripos( $user_agent, 'Android' ) ) {
            $platform = 'Android';
        } elseif ( false !== stripos( $user_agent, 'iPhone' ) || false !== stripos( $user_agent, 'iPad' ) ) {
            $platform = 'iOS';
        } elseif ( false !== stripos( $user_agent, 'Windows' ) ) {
            $platform = 'Windows';
        } elseif ( false !== stripos( $user_agent, 'Macintosh' ) || false !== stripos( $user_agent, 'Mac OS X' ) ) {
            $platform = 'macOS';
        } elseif ( false !== stripos( $user_agent, 'Linux' ) ) {
            $platform = 'Linux';
        }

        return $platform ? $browser . ' · ' . $platform : $browser;
    }

    /**
     * Build modal markup server-side so capabilities and Pro visibility are
     * applied before any sensitive account/session information reaches JS.
     */
    private function render_user_details_modal_content( WP_User $user ) {
        $user_id         = absint( $user->ID );
        $is_pro          = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled();
        $can_edit        = current_user_can( 'edit_user', $user_id );
        $can_change_role = $can_edit && $this->can_change_user_role( $user_id );
        $can_delete      = get_current_user_id() !== $user_id && current_user_can( 'delete_user', $user_id ) && ( ! is_multisite() || ! is_super_admin( $user_id ) );
        $approval_status = class_exists( 'HMDIA_Registration_Registration_Access' ) ? HMDIA_Registration_Registration_Access::status( $user_id ) : '';
        $state           = self::user_session_state( $user_id );
        $role_label      = $this->user_role_label( $user );
        $registered_ts   = $user->user_registered ? strtotime( $user->user_registered . ' UTC' ) : 0;
        $advanced_url    = $can_edit ? get_edit_user_link( $user_id ) : '';
        $approval_label  = in_array( $approval_status, array( 'pending', 'approved', 'rejected' ), true ) ? ucfirst( $approval_status ) : __( 'Auto approved', 'hmdia-login-registration' );
        $access_blocked  = in_array( $approval_status, array( 'pending', 'rejected' ), true );

        if ( ! function_exists( 'get_editable_roles' ) ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        $editable_roles = get_editable_roles();
        $current_role   = ! empty( $user->roles ) ? sanitize_key( reset( $user->roles ) ) : '';
        // Do not flatten multi-role/plugin-managed accounts into one role from
        // the compact modal. Those accounts stay editable through WordPress's
        // advanced profile where third-party role integrations can participate.
        if ( count( (array) $user->roles ) > 1 || ( $current_role && ! isset( $editable_roles[ $current_role ] ) ) ) {
            $can_change_role = false;
        }

        $two_factor_enabled = class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_opted_in( $user_id );
        $totp_enabled       = class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_has_totp( $user_id );
        $passkeys           = class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) ? HMDIA_Registration_Features::pro_class( 'strong-auth' )::get_passkeys( $user_id ) : array();
        $recovery_count     = class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) ? HMDIA_Registration_Features::pro_class( 'strong-auth' )::recovery_codes_remaining( $user_id ) : 0;
        $sms_configured     = class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && '' !== HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_sms_phone( $user_id );
        $email_2fa_active   = class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_email_active( $user_id );
        $security_provider = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        $security_reset    = is_callable( array( $security_provider, 'admin_reset_ui_config' ) ) ? $security_provider::admin_reset_ui_config( $user ) : array();

        $sessions = array();
        if ( class_exists( 'WP_Session_Tokens' ) ) {
            $all_sessions = WP_Session_Tokens::get_instance( $user_id )->get_all();
            foreach ( (array) $all_sessions as $session ) {
                $expiration = isset( $session['expiration'] ) ? absint( $session['expiration'] ) : 0;
                if ( $expiration && $expiration <= time() ) {
                    continue;
                }
                $sessions[] = array(
                    'login'      => isset( $session['login'] ) ? absint( $session['login'] ) : 0,
                    'expiration' => $expiration,
                    'ip'         => isset( $session['ip'] ) ? sanitize_text_field( (string) $session['ip'] ) : '',
                    'ua'         => isset( $session['ua'] ) ? sanitize_text_field( (string) $session['ua'] ) : '',
                );
            }
            usort(
                $sessions,
                function ( $a, $b ) {
                    return absint( $b['login'] ) <=> absint( $a['login'] );
                }
            );
        }

        $registration_rows = class_exists( 'HMDIA_Registration_Registration_Fields' ) ? HMDIA_Registration_Registration_Fields::registration_rows( $user_id ) : array();

        ob_start();
        ?>
        <div class="sav-user-modal-summary" data-sav-user-modal-summary>
            <?php echo wp_kses_post( get_avatar( $user_id, 76, '', '', array( 'class' => 'sav-user-modal-avatar' ) ) ); ?>
            <div class="sav-user-modal-summary-copy">
                <div class="sav-user-modal-name-row"><h2 data-sav-user-modal-name><?php echo esc_html( $user->display_name ? $user->display_name : $user->user_login ); ?></h2><span class="sav-role-badge" data-sav-user-modal-role><?php echo esc_html( $role_label ); ?></span></div>
                <p data-sav-user-modal-email><?php echo esc_html( $user->user_email ); ?></p>
                <small>@<?php echo esc_html( $user->user_login ); ?></small>
            </div>
        </div>

        <div class="sav-user-modal-message" data-sav-user-modal-message role="status" aria-live="polite" hidden></div>

        <form class="sav-user-modal-form" method="post" data-hmdia-form-guard data-sav-user-modal-form>
            <?php HMDIA_Registration_Security::render_form_script_notice( 'admin' ); ?>
            <input type="hidden" name="user_id" value="<?php echo esc_attr( $user_id ); ?>">
            <div class="sav-user-modal-tabs" role="tablist" aria-label="<?php esc_attr_e( 'User details sections', 'hmdia-login-registration' ); ?>">
                <button type="button" class="active" data-sav-user-modal-tab="profile" role="tab" aria-selected="true"><span class="dashicons dashicons-id" aria-hidden="true"></span><span><?php esc_html_e( 'Profile', 'hmdia-login-registration' ); ?></span></button>
                <button type="button" data-sav-user-modal-tab="account" role="tab" aria-selected="false"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><span><?php esc_html_e( 'Account', 'hmdia-login-registration' ); ?></span></button>
                <button type="button" data-sav-user-modal-tab="registration" role="tab" aria-selected="false"><span class="dashicons dashicons-feedback" aria-hidden="true"></span><span><?php esc_html_e( 'Registration Data', 'hmdia-login-registration' ); ?></span></button>
                <button type="button" data-sav-user-modal-tab="security" role="tab" aria-selected="false"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Security', 'hmdia-login-registration' ); ?></span></button>
                <button type="button" data-sav-user-modal-tab="sessions" role="tab" aria-selected="false"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span><span><?php esc_html_e( 'Sessions', 'hmdia-login-registration' ); ?></span></button>
            </div>

            <section class="sav-user-modal-panel active" data-sav-user-modal-panel="profile">
                <div class="sav-user-modal-section-heading"><div><h3><?php esc_html_e( 'Profile information', 'hmdia-login-registration' ); ?></h3><p><?php esc_html_e( 'Edit the WordPress profile fields used by HMDIA.', 'hmdia-login-registration' ); ?></p></div></div>
                <div class="sav-user-modal-grid">
                    <label class="sav-field"><span class="sav-option-label-line"><span><?php esc_html_e( 'Username', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'user_profile_username', __( 'Username', 'hmdia-login-registration' ), array( __( 'WordPress usernames cannot be changed here.', 'hmdia-login-registration' ) ) ); ?></span><input type="text" value="<?php echo esc_attr( $user->user_login ); ?>" readonly aria-readonly="true"></label>
                    <label class="sav-field"><span><?php esc_html_e( 'Email', 'hmdia-login-registration' ); ?></span><input type="email" name="email" value="<?php echo esc_attr( $user->user_email ); ?>" <?php disabled( ! $can_edit ); ?> required></label>
                    <label class="sav-field"><span><?php esc_html_e( 'First name', 'hmdia-login-registration' ); ?></span><input type="text" name="first_name" value="<?php echo esc_attr( $user->first_name ); ?>" <?php disabled( ! $can_edit ); ?>></label>
                    <label class="sav-field"><span><?php esc_html_e( 'Last name', 'hmdia-login-registration' ); ?></span><input type="text" name="last_name" value="<?php echo esc_attr( $user->last_name ); ?>" <?php disabled( ! $can_edit ); ?>></label>
                    <label class="sav-field"><span><?php esc_html_e( 'Display name', 'hmdia-login-registration' ); ?></span><input type="text" name="display_name" value="<?php echo esc_attr( $user->display_name ); ?>" <?php disabled( ! $can_edit ); ?> required></label>
                    <label class="sav-field"><span><?php esc_html_e( 'Website', 'hmdia-login-registration' ); ?></span><input type="url" name="user_url" value="<?php echo esc_attr( $user->user_url ); ?>" <?php disabled( ! $can_edit ); ?> placeholder="https://"></label>
                </div>
            </section>

            <section class="sav-user-modal-panel" data-sav-user-modal-panel="account" hidden>
                <div class="sav-user-modal-section-heading"><div><h3><?php esc_html_e( 'Account', 'hmdia-login-registration' ); ?></h3><p><?php esc_html_e( 'Role, registration approval, and account access information.', 'hmdia-login-registration' ); ?></p></div></div>
                <div class="sav-user-modal-grid">
                    <label class="sav-field"><span class="sav-option-label-line"><span><?php esc_html_e( 'Role', 'hmdia-login-registration' ); ?></span>
                        <?php if ( ! $can_change_role ) : ?><?php self::render_info_help( 'user_profile_role', __( 'Role', 'hmdia-login-registration' ), array( get_current_user_id() === $user_id ? __( 'To avoid locking yourself out, change your own role from the advanced WordPress profile.', 'hmdia-login-registration' ) : ( count( (array) $user->roles ) > 1 ? __( 'This account has multiple roles. Use the advanced WordPress profile to preserve plugin-managed roles.', 'hmdia-login-registration' ) : __( 'Your WordPress permissions do not allow this role to be changed here.', 'hmdia-login-registration' ) ) ) ); ?><?php endif; ?>
                        </span>
                        <select name="role" data-sav-user-role-select <?php disabled( ! $can_change_role ); ?>>
                            <?php if ( '' === $current_role ) : ?><option value="" selected><?php esc_html_e( 'No role', 'hmdia-login-registration' ); ?></option><?php endif; ?>
                            <?php foreach ( $editable_roles as $role_key => $role_data ) : ?>
                                <option value="<?php echo esc_attr( $role_key ); ?>" <?php selected( $current_role, $role_key ); ?>><?php echo esc_html( translate_user_role( $role_data['name'] ) ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="sav-user-info-field"><span><?php esc_html_e( 'Registration approval', 'hmdia-login-registration' ); ?></span><strong class="sav-user-account-status is-<?php echo esc_attr( $approval_status ? $approval_status : 'approved' ); ?>" data-sav-user-approval-status><?php echo esc_html( $approval_label ); ?></strong></div>
                    <div class="sav-user-info-field"><span><?php esc_html_e( 'Sign-in access', 'hmdia-login-registration' ); ?></span><strong class="sav-user-account-status <?php echo $access_blocked ? 'is-rejected' : 'is-approved'; ?>" data-sav-user-access-status><?php echo esc_html( $access_blocked ? __( 'Blocked', 'hmdia-login-registration' ) : __( 'Allowed', 'hmdia-login-registration' ) ); ?></strong></div>
                    <div class="sav-user-info-field"><span><?php esc_html_e( 'Registration date', 'hmdia-login-registration' ); ?></span><strong><?php echo esc_html( $registered_ts ? $this->user_date( $registered_ts ) : '—' ); ?></strong></div>
                    <div class="sav-user-info-field"><span><?php esc_html_e( 'Last sign-in', 'hmdia-login-registration' ); ?></span><strong><?php echo esc_html( $this->user_date( $state['last_login'], __( 'Not recorded yet', 'hmdia-login-registration' ) ) ); ?></strong></div>
                    <div class="sav-user-info-field"><span><?php esc_html_e( 'Last activity', 'hmdia-login-registration' ); ?></span><strong><?php echo esc_html( $this->user_date( $state['last_activity'], __( 'Not recorded yet', 'hmdia-login-registration' ) ) ); ?></strong></div>
                </div>
                <div class="sav-user-modal-action-row">
                    <div data-sav-user-approval-actions>
                        <?php if ( in_array( $approval_status, array( 'pending', 'rejected' ), true ) ) : ?><button type="button" class="button button-primary" data-sav-user-approval="approve"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Approve registration', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                        <?php if ( 'pending' === $approval_status ) : ?><button type="button" class="button sav-danger-action" data-sav-user-approval="reject"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Reject registration', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                    </div>
                    <div class="sav-user-modal-account-actions">
                        <?php if ( $can_edit ) : ?><button type="button" class="button" data-sav-user-password-reset><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><span><?php esc_html_e( 'Send password reset email', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="sav-user-modal-panel" data-sav-user-modal-panel="registration" hidden>
                <div class="sav-user-modal-section-heading"><div><h3><?php esc_html_e( 'Registration Data', 'hmdia-login-registration' ); ?></h3><p><?php esc_html_e( 'A historical snapshot of the fields submitted when this account was registered.', 'hmdia-login-registration' ); ?></p></div></div>
                <?php if ( $registration_rows ) : ?>
                    <div class="sav-user-registration-data">
                        <?php foreach ( $registration_rows as $registration_row ) : ?>
                            <div class="sav-user-registration-data-row">
                                <span><?php echo esc_html( $registration_row['label'] ); ?></span>
                                <strong><?php echo wp_kses_post( $registration_row['html'] ); ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else : ?>
                    <div class="sav-user-registration-empty"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span><?php esc_html_e( 'No registration field snapshot is available for this user. Accounts created before this feature may not have historical registration data.', 'hmdia-login-registration' ); ?></span></div>
                <?php endif; ?>
            </section>

            <section class="sav-user-modal-panel" data-sav-user-modal-panel="security" hidden>
                <div class="sav-user-modal-section-heading"><div><h3><?php esc_html_e( 'Security', 'hmdia-login-registration' ); ?></h3><p><?php esc_html_e( 'A safe summary of enrolled authentication protection. Secrets and credential material are never shown.', 'hmdia-login-registration' ); ?></p></div></div>
                <div class="sav-user-security-grid">
                    <div class="sav-user-security-card"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span><div><small><?php esc_html_e( 'Two-factor authentication', 'hmdia-login-registration' ); ?></small><strong class="<?php echo $two_factor_enabled ? 'is-good' : 'is-muted'; ?>"><?php echo esc_html( $two_factor_enabled ? __( 'Enabled', 'hmdia-login-registration' ) : __( 'Disabled', 'hmdia-login-registration' ) ); ?></strong></div></div>
                    <div class="sav-user-security-card"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span><div><small><?php esc_html_e( 'Authenticator app', 'hmdia-login-registration' ); ?></small><strong class="<?php echo $totp_enabled ? 'is-good' : 'is-muted'; ?>"><?php echo esc_html( $totp_enabled ? __( 'Set up', 'hmdia-login-registration' ) : __( 'Not set up', 'hmdia-login-registration' ) ); ?></strong></div></div>
                    <div class="sav-user-security-card"><span class="dashicons dashicons-lock" aria-hidden="true"></span><div><small><?php esc_html_e( 'Passkeys', 'hmdia-login-registration' ); ?></small><strong><?php echo esc_html( sprintf( /* translators: 1: count passkeys. */ _n( '%d passkey', '%d passkeys', count( $passkeys ), 'hmdia-login-registration' ), count( $passkeys ) ) ); ?></strong></div></div>
                    <div class="sav-user-security-card"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><div><small><?php esc_html_e( 'Recovery codes', 'hmdia-login-registration' ); ?></small><strong><?php echo esc_html( sprintf( /* translators: 1: recovery count. */ _n( '%d remaining', '%d remaining', $recovery_count, 'hmdia-login-registration' ), $recovery_count ) ); ?></strong></div></div>
                    <div class="sav-user-security-card"><span class="dashicons dashicons-phone" aria-hidden="true"></span><div><small><?php esc_html_e( 'SMS verification', 'hmdia-login-registration' ); ?></small><strong class="<?php echo $sms_configured ? 'is-good' : 'is-muted'; ?>"><?php echo esc_html( $sms_configured ? __( 'Configured', 'hmdia-login-registration' ) : __( 'Not configured', 'hmdia-login-registration' ) ); ?></strong></div></div>
                    <div class="sav-user-security-card"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><div><small><?php esc_html_e( 'Email 2FA', 'hmdia-login-registration' ); ?></small><strong class="<?php echo $email_2fa_active ? 'is-good' : 'is-muted'; ?>"><?php echo esc_html( $email_2fa_active ? __( 'Active', 'hmdia-login-registration' ) : __( 'Inactive', 'hmdia-login-registration' ) ); ?></strong></div></div>
                </div>
                <?php if ( ! empty( $security_reset['nonce'] ) && ! empty( $security_reset['label'] ) && ! empty( $security_reset['confirm'] ) ) : ?>
                    <div class="sav-user-modal-action-row">
                        <button type="button" class="button sav-danger-action" data-sav-user-security-reset data-user-id="<?php echo esc_attr( $user_id ); ?>" data-nonce="<?php echo esc_attr( $security_reset['nonce'] ); ?>" data-confirm="<?php echo esc_attr( $security_reset['confirm'] ); ?>"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span><span><?php echo esc_html( $security_reset['label'] ); ?></span></button>
                    </div>
                    <div class="sav-user-security-auth" data-sav-user-security-auth role="group" aria-label="<?php esc_attr_e( 'Confirm your identity', 'hmdia-login-registration' ); ?>" hidden>
                        <h4><?php esc_html_e( 'Confirm your identity', 'hmdia-login-registration' ); ?></h4>
                        <p data-sav-user-security-auth-copy></p>
                        <label for="sav-user-security-auth-value"><span data-sav-user-security-auth-label data-password-label="<?php esc_attr_e( 'Current password', 'hmdia-login-registration' ); ?>" data-code-label="<?php esc_attr_e( 'Verification code', 'hmdia-login-registration' ); ?>"><?php esc_html_e( 'Current password', 'hmdia-login-registration' ); ?></span><input id="sav-user-security-auth-value" type="password" autocomplete="current-password" data-sav-user-security-auth-value></label>
                        <div class="sav-user-modal-action-row"><button type="button" class="button button-primary" data-sav-user-security-auth-confirm><?php esc_html_e( 'Confirm and reset', 'hmdia-login-registration' ); ?></button><button type="button" class="button" data-sav-user-security-auth-cancel><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button></div>
                        <p class="sav-user-security-auth-error" data-sav-user-security-auth-error role="alert" hidden></p>
                    </div>
                <?php endif; ?>
            </section>

            <section class="sav-user-modal-panel" data-sav-user-modal-panel="sessions" hidden>
                <div class="sav-user-modal-section-heading"><div><h3><?php esc_html_e( 'Sessions', 'hmdia-login-registration' ); ?></h3><p><?php esc_html_e( 'Review active WordPress sessions without exposing session tokens.', 'hmdia-login-registration' ); ?></p></div></div>
                    <div class="sav-user-session-summary"><strong><?php echo esc_html( sprintf( /* translators: 1: count sessions. */ _n( '%d active session', '%d active sessions', count( $sessions ), 'hmdia-login-registration' ), count( $sessions ) ) ); ?></strong><?php if ( empty( $state['tracking_enabled'] ) ) : ?><span class="sav-presence is-offline"><i aria-hidden="true"></i><?php esc_html_e( 'Tracking off', 'hmdia-login-registration' ); ?></span><?php elseif ( $state['online'] ) : ?><span class="sav-presence is-online"><i aria-hidden="true"></i><?php esc_html_e( 'Online', 'hmdia-login-registration' ); ?></span><?php else : ?><span class="sav-presence is-offline"><i aria-hidden="true"></i><?php esc_html_e( 'Offline', 'hmdia-login-registration' ); ?></span><?php endif; ?></div>
                    <div class="sav-user-session-list">
                        <?php if ( $sessions ) : foreach ( $sessions as $session ) : ?>
                            <div class="sav-user-session-row">
                                <span class="dashicons dashicons-desktop" aria-hidden="true"></span>
                                <div><strong><?php echo esc_html( $this->user_agent_label( $session['ua'] ) ); ?></strong><span><?php echo esc_html( $session['ip'] ? $session['ip'] : __( 'IP not recorded', 'hmdia-login-registration' ) ); ?></span></div>
                                <div><small><?php esc_html_e( 'Signed in', 'hmdia-login-registration' ); ?></small><strong><?php echo esc_html( $this->user_date( $session['login'], '—' ) ); ?></strong></div>
                                <div><small><?php esc_html_e( 'Expires', 'hmdia-login-registration' ); ?></small><strong><?php echo esc_html( $this->user_date( $session['expiration'], '—' ) ); ?></strong></div>
                            </div>
                        <?php endforeach; else : ?>
                            <div class="sav-user-session-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><span><?php esc_html_e( 'No active WordPress sessions were found.', 'hmdia-login-registration' ); ?></span></div>
                        <?php endif; ?>
                    </div>
                <?php if ( $is_pro ) : ?>
                    <div class="sav-user-modal-action-row is-end"><button type="button" class="button sav-danger-action" data-sav-user-modal-force-logout data-user-id="<?php echo esc_attr( $user_id ); ?>" data-user-name="<?php echo esc_attr( $user->display_name ? $user->display_name : $user->user_login ); ?>" <?php disabled( empty( $sessions ) ); ?>><span class="dashicons dashicons-exit" aria-hidden="true"></span><span><?php esc_html_e( 'Force logout all sessions', 'hmdia-login-registration' ); ?></span></button></div>
                <?php endif; ?>
            </section>

            <div class="sav-user-modal-footer">
                <div><?php if ( $advanced_url ) : ?><a class="sav-user-advanced-profile" href="<?php echo esc_url( $advanced_url ); ?>" target="_blank" rel="noopener noreferrer"><span><?php esc_html_e( 'Open advanced WordPress profile', 'hmdia-login-registration' ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a><?php endif; ?></div>
                <div class="sav-user-modal-footer-actions">
                    <?php if ( $can_delete ) : ?><button type="button" class="button sav-danger-action sav-user-modal-remove" data-sav-user-delete data-sav-user-profile-only data-user-id="<?php echo esc_attr( $user_id ); ?>" data-user-name="<?php echo esc_attr( $user->display_name ? $user->display_name : $user->user_login ); ?>" data-user-email="<?php echo esc_attr( $user->user_email ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><span><?php esc_html_e( 'Remove user', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                    <button type="button" class="button" data-sav-user-modal-close><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button>
                    <?php if ( $can_edit ) : ?><button type="submit" class="button button-primary" data-sav-user-modal-save disabled data-hmdia-await-handler><span class="dashicons dashicons-saved" aria-hidden="true"></span><span><?php esc_html_e( 'Save changes', 'hmdia-login-registration' ); ?></span></button><?php endif; ?>
                </div>
            </div>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    public function test_captcha_connection() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to test anti-bot providers.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_test_captcha' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'minimum_score', 'nonce', 'provider', 'secret', 'site_key', 'token' ), array() );


        $provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
        $site_key = trim( sanitize_text_field( HMDIA_Registration_Security::post_scalar( 'site_key', 2048 ) ) );
        $token    = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        $secret   = isset( $_POST['secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['secret'] ) ) ) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Explicit float conversion; the connection-test handler clamps the threshold to 0.1..0.9 before comparing provider scores.
        $score    = isset( $_POST['minimum_score'] ) ? (float) wp_unslash( $_POST['minimum_score'] ) : 0.5;

        if ( ! in_array( $provider, array( 'recaptcha_v3', 'turnstile' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Select Google reCAPTCHA v3 or Cloudflare Turnstile first.', 'hmdia-login-registration' ) ), 400 );
        }
        if ( '' === $secret || '' === $token ) {
            wp_send_json_error( array( 'message' => __( 'The provider did not return a verification token. Check the configured keys and try again.', 'hmdia-login-registration' ) ), 400 );
        }

        $record_test = static function ( $success ) use ( $provider, $secret, $site_key, $score ) {
            HMDIA_Registration_Connection_Status::record_captcha( $provider, $secret, $site_key, $score, $success );
        };

        $endpoint = 'recaptcha_v3' === $provider
            ? 'https://www.google.com/recaptcha/api/siteverify'
            : 'https://challenges.cloudflare.com/turnstile/v0/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent,PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- Optional documented Turnstile service endpoint, enabled and configured by the administrator.

        $body = array(
            'secret'   => $secret,
            'response' => $token,
        );
        if ( 'turnstile' === $provider && function_exists( 'wp_generate_uuid4' ) ) {
            $body['idempotency_key'] = wp_generate_uuid4();
        }

        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout' => 12,
                'body'    => $body,
            )
        );
        if ( is_wp_error( $response ) ) {
            $record_test( false );
            wp_send_json_error(
                array( 'message' => sprintf( /* translators: 1: formatted value; 2: connection error message. */ __( 'Could not connect to %1$s: %2$s', 'hmdia-login-registration' ), 'recaptcha_v3' === $provider ? 'Google reCAPTCHA' : 'Cloudflare Turnstile', $response->get_error_message() ) ),
                502
            );
        }

        $http_code = (int) wp_remote_retrieve_response_code( $response );
        $data      = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) ) {
            $record_test( false );
            wp_send_json_error( array( 'message' => __( 'The provider returned an unreadable response. Please try again.', 'hmdia-login-registration' ) ), 502 );
        }

        if ( empty( $data['success'] ) ) {
            $record_test( false );
            $codes = ! empty( $data['error-codes'] ) && is_array( $data['error-codes'] ) ? array_map( 'sanitize_text_field', $data['error-codes'] ) : array();
            $message = $this->captcha_test_error_message( $provider, $codes );
            if ( $http_code >= 400 ) {
                $message .= ' ' . sprintf( /* translators: 1: http code. */ __( 'Provider HTTP status: %d.', 'hmdia-login-registration' ), $http_code );
            }
            wp_send_json_error( array( 'message' => $message, 'codes' => $codes ), 400 );
        }

        $expected_action = 'sav_admin_test';
        $actual_action   = isset( $data['action'] ) ? sanitize_key( $data['action'] ) : '';
        if ( $expected_action !== $actual_action ) {
            $record_test( false );
            wp_send_json_error( array( 'message' => __( 'The provider responded, but the verification action did not match this connection test.', 'hmdia-login-registration' ) ), 400 );
        }

        $hostname = isset( $data['hostname'] ) ? strtolower( trim( (string) $data['hostname'] ) ) : '';
        if ( '' === $hostname || ! $this->captcha_test_hostname_allowed( $hostname ) ) {
            $record_test( false );
            wp_send_json_error(
                array(
                    'message' => sprintf(
                        /* translators: 1: formatted value. */ __( 'The keys responded, but the token was issued for a different hostname (%s). Add this WordPress hostname to the provider configuration and test again.', 'hmdia-login-registration' ),
                        $hostname ? $hostname : __( 'unknown', 'hmdia-login-registration' )
                    ),
                ),
                400
            );
        }

        $extra = array();
        if ( 'recaptcha_v3' === $provider ) {
            $provider_score = isset( $data['score'] ) ? (float) $data['score'] : 0.0;
            $score          = min( 0.9, max( 0.1, $score ) );
            if ( $provider_score < $score ) {
                $record_test( false );
                wp_send_json_error(
                    array(
                        'message' => sprintf(
                            /* translators: 1: provider score; 2: score. */ __( 'Google reCAPTCHA is connected, but this test received score %1$.2f, below your minimum %2$.2f. The keys and hostname are valid; consider testing again or adjusting the minimum score.', 'hmdia-login-registration' ),
                            $provider_score,
                            $score
                        ),
                        'connected' => true,
                        'score'     => $provider_score,
                    ),
                    400
                );
            }
            $extra['score'] = $provider_score;
        }

        $record_test( true );
        wp_send_json_success(
            array_merge(
                array(
                    'message'  => 'recaptcha_v3' === $provider
                        ? __( 'Google reCAPTCHA v3 is connected and working for this website.', 'hmdia-login-registration' )
                        : __( 'Cloudflare Turnstile is connected and working for this website.', 'hmdia-login-registration' ),
                    'hostname' => $hostname,
                    'action'   => $actual_action,
                ),
                $extra
            )
        );
    }

    public function test_sms_connection() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to test the SMS connection.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_test_sms' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'account_sid', 'auth_token', 'from', 'nonce' ), array() );

        if ( ! class_exists( 'HMDIA_Registration_SMS' ) ) {
            wp_send_json_error( array( 'message' => __( 'SMS support is unavailable.', 'hmdia-login-registration' ) ), 500 );
        }

        $sid  = isset( $_POST['account_sid'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['account_sid'] ) ) ) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalize_sender() applies the supported E.164/alphanumeric sender rules before a connection test.
        $from = isset( $_POST['from'] ) ? HMDIA_Registration_SMS::normalize_sender( wp_unslash( $_POST['from'] ) ) : '';
        $token = isset( $_POST['auth_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['auth_token'] ) ) ) : '';
        if ( '' === $token ) {
            $token = HMDIA_Registration_SMS::decrypt_auth_token( self::get_saved( 'twilio_auth_token' ) );
        }
        if ( '' === $sid ) {
            $sid = (string) self::get_saved( 'twilio_account_sid' );
        }
        if ( '' === $from ) {
            $from = HMDIA_Registration_SMS::normalize_sender( self::get_saved( 'twilio_from_number' ) );
        }

        $result = HMDIA_Registration_SMS::test_connection( $sid, $token, $from );
        HMDIA_Registration_Connection_Status::record_sms( $sid, $token, $from, ! is_wp_error( $result ) );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
        }
        wp_send_json_success( array( 'message' => __( 'Twilio connection verified. The sender format is valid.', 'hmdia-login-registration' ) ) );
    }

    private function captcha_test_hostname_allowed( $hostname ) {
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
        return in_array( $hostname, array_values( array_unique( $allowed ) ), true );
    }

    private function captcha_test_error_message( $provider, $codes ) {
        $codes = array_map( 'strval', (array) $codes );
        if ( in_array( 'invalid-input-secret', $codes, true ) || in_array( 'missing-input-secret', $codes, true ) ) {
            return __( 'The secret key was rejected. Check that the secret belongs to the selected provider and widget/site key.', 'hmdia-login-registration' );
        }
        if ( in_array( 'invalid-input-response', $codes, true ) || in_array( 'missing-input-response', $codes, true ) ) {
            return __( 'The browser verification token was rejected. Check the site key, authorized hostname, and try the test again.', 'hmdia-login-registration' );
        }
        if ( in_array( 'timeout-or-duplicate', $codes, true ) ) {
            return __( 'The verification token expired or was already used. Run the connection test again.', 'hmdia-login-registration' );
        }
        if ( 'turnstile' === $provider && in_array( 'bad-request', $codes, true ) ) {
            return __( 'Cloudflare rejected the verification request. Check the Turnstile site/secret key pair and hostname configuration.', 'hmdia-login-registration' );
        }
        if ( in_array( 'internal-error', $codes, true ) ) {
            return __( 'The provider reported a temporary internal error. Please try again.', 'hmdia-login-registration' );
        }
        if ( ! empty( $codes ) ) {
            return sprintf( /* translators: 1: implode , , codes. */ __( 'The provider rejected the connection test (%s). Check the keys and authorized hostname.', 'hmdia-login-registration' ), implode( ', ', $codes ) );
        }
        return __( 'The provider rejected the connection test. Check the site key, secret key, and authorized hostname.', 'hmdia-login-registration' );
    }

    private static function inherit_email_card_border_widths( $settings ) {
        $legacy = 'email_card_border_width';
        $content = 'email_content_card_border_width';
        if ( ! array_key_exists( $content, $settings ) && array_key_exists( $legacy, $settings ) ) {
            $settings[ $content ] = $settings[ $legacy ];
        }
        foreach ( array( 'email_logo_card', 'email_content_card', 'email_footer_card' ) as $prefix ) {
            $uniform_key = $prefix . '_border_width';
            if ( ! isset( $settings[ $uniform_key ] ) ) {
                continue;
            }
            foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
                $side_key = $prefix . '_border_' . $side . '_width';
                if ( ! array_key_exists( $side_key, $settings ) ) {
                    $settings[ $side_key ] = min( 10, absint( $settings[ $uniform_key ] ) );
                }
            }
        }
        return $settings;
    }

    private static function email_shadow_bounds() {
        return array(
            'email_preview_shadow_x'       => array( -80, 80 ),
            'email_preview_shadow_y'       => array( -80, 80 ),
            'email_preview_shadow_opacity' => array( 0, 100 ),
            'email_preview_shadow_blur'    => array( 0, 100 ),
        );
    }

    private function email_design_overrides_from_input( $in ) {
        $in = is_array( $in ) ? $in : array();
        $overrides = array(
            'email_logo_enabled'   => isset( $in['email_logo_enabled'] ) ? 1 : 0,
            'email_preview_shadow' => ! empty( $in['email_preview_shadow'] ) ? 1 : 0,
            'email_footer_enabled' => isset( $in['email_footer_enabled'] ) ? 1 : 0,
        );
        foreach ( self::email_shadow_bounds() as $key => $range ) {
            if ( isset( $in[ $key ] ) && is_numeric( $in[ $key ] ) ) {
                $overrides[ $key ] = min( $range[1], max( $range[0], (int) $in[ $key ] ) );
            }
        }
        foreach ( array(
            'email_preview_shadow_color','email_background','email_button_background','email_button_text','email_code_background','email_code_text',
            'email_logo_card_background','email_logo_card_text','email_logo_card_border_color',
            'email_content_card_background','email_content_card_text','email_content_card_border_color',
            'email_footer_card_background','email_footer_card_text','email_footer_card_border_color',
        ) as $key ) {
            $color = HMDIA_Registration_Security::sanitize_design_color( $in[ $key ] ?? '' );
            if ( $color ) {
                $overrides[ $key ] = $color;
            }
        }

        foreach ( array(
            'email_card_width','email_card_gap','email_logo_width',
            'email_button_padding_top','email_button_padding_right','email_button_padding_bottom','email_button_padding_left',
            'email_button_radius_top_left','email_button_radius_top_right','email_button_radius_bottom_right','email_button_radius_bottom_left',
            'email_code_padding_top','email_code_padding_right','email_code_padding_bottom','email_code_padding_left',
            'email_code_radius_top_left','email_code_radius_top_right','email_code_radius_bottom_right','email_code_radius_bottom_left',
            'email_logo_card_width','email_logo_card_border_width',
            'email_logo_card_padding_top','email_logo_card_padding_right','email_logo_card_padding_bottom','email_logo_card_padding_left',
            'email_logo_card_radius_top_left','email_logo_card_radius_top_right','email_logo_card_radius_bottom_right','email_logo_card_radius_bottom_left',
            'email_content_card_width','email_content_card_border_width','email_content_card_font_size','email_content_card_font_weight',
            'email_content_card_padding_top','email_content_card_padding_right','email_content_card_padding_bottom','email_content_card_padding_left',
            'email_content_card_radius_top_left','email_content_card_radius_top_right','email_content_card_radius_bottom_right','email_content_card_radius_bottom_left',
            'email_footer_card_width','email_footer_card_border_width','email_footer_card_font_size','email_footer_card_font_weight',
            'email_footer_card_padding_top','email_footer_card_padding_right','email_footer_card_padding_bottom','email_footer_card_padding_left',
            'email_footer_card_radius_top_left','email_footer_card_radius_top_right','email_footer_card_radius_bottom_right','email_footer_card_radius_bottom_left',
        ) as $key ) {
            if ( isset( $in[ $key ] ) ) {
                $overrides[ $key ] = absint( $in[ $key ] );
            }
        }
        $in = self::inherit_email_card_border_widths( $in );
        foreach ( array( 'email_logo_card', 'email_content_card', 'email_footer_card' ) as $prefix ) {
            foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
                $side_key = $prefix . '_border_' . $side . '_width';
                if ( isset( $in[ $side_key ] ) ) {
                    $overrides[ $side_key ] = min( 10, absint( $in[ $side_key ] ) );
                }
            }
        }

        foreach ( array( 'email_logo_align','email_content_card_align','email_footer_card_align' ) as $key ) {
            if ( isset( $in[ $key ] ) ) {
                $overrides[ $key ] = sanitize_key( $in[ $key ] );
            }
        }
        if ( isset( $in['email_logo'] ) ) {
            $overrides['email_logo'] = esc_url_raw( $in['email_logo'] );
        }
        if ( isset( $in['email_footer'] ) ) {
            $overrides['email_footer'] = wp_kses_post( $in['email_footer'] );
        }
        if ( isset( $in['email_from_name'] ) ) {
            $overrides['email_from_name'] = sanitize_text_field( $in['email_from_name'] );
        }
        if ( isset( $in['email_from_email'] ) ) {
            $overrides['email_from_email'] = sanitize_email( $in['email_from_email'] );
        }
        return $overrides;
    }

    public function send_test_email() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to send test emails.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_send_test_email' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'nonce', 'sav_test_email_body', 'sav_test_email_subject', 'sav_test_email_to' ), array( 'sav' ) );


        $to = isset( $_POST['sav_test_email_to'] ) ? sanitize_email( wp_unslash( $_POST['sav_test_email_to'] ) ) : '';
        $subject = isset( $_POST['sav_test_email_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['sav_test_email_subject'] ) ) : '';
        $body = isset( $_POST['sav_test_email_body'] ) ? wp_kses_post( wp_unslash( $_POST['sav_test_email_body'] ) ) : '';
        if ( ! is_email( $to ) ) {
            wp_send_json_error( array( 'message' => __( 'Enter a valid recipient email address.', 'hmdia-login-registration' ) ), 400 );
        }
        if ( '' === trim( $subject ) ) {
            wp_send_json_error( array( 'message' => __( 'Enter a subject for the test email.', 'hmdia-login-registration' ) ), 400 );
        }
        if ( '' === trim( wp_strip_all_tags( $body ) ) ) {
            wp_send_json_error( array( 'message' => __( 'Enter a message for the test email.', 'hmdia-login-registration' ) ), 400 );
        }

        $in = self::posted_settings();
        $vars = array(
            'site_name' => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
            'site_url'  => home_url( '/' ),
            'email'     => $to,
            'user_name' => __( 'Test User', 'hmdia-login-registration' ),
            'year'      => wp_date( 'Y' ),
            'time'      => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
            'ip'        => '203.0.113.42',
            'registration_fields' => HMDIA_Registration_Registration_Fields::registration_email_rows_html( array(
                array( 'label' => __( 'Company', 'hmdia-login-registration' ), 'html' => 'HMDIA' ),
                array( 'label' => __( 'Country', 'hmdia-login-registration' ), 'html' => __( 'Canada', 'hmdia-login-registration' ) ),
            ) ),
        );
        $sent = HMDIA_Registration_Mailer::send_custom( $to, $subject, $body, $vars, $this->email_design_overrides_from_input( $in ) );
        if ( ! $sent ) {
            wp_send_json_error( array( 'message' => __( 'WordPress could not send the test email. Check your mail configuration and try again.', 'hmdia-login-registration' ) ), 500 );
        }

        wp_send_json_success( array( 'message' => sprintf( /* translators: 1: to. */ __( 'Test email sent to %s.', 'hmdia-login-registration' ), $to ) ) );
    }

    private function sanitize_form_preview_overrides( $prefix, $input ) {
        $prefix = 'reg' === $prefix ? 'reg' : 'login';
        $input  = is_array( $input ) ? $input : array();
        $out    = array();

        foreach ( $input as $key => $value ) {
            $key = sanitize_key( (string) $key );
            if ( 0 !== strpos( $key, $prefix . '_' ) ) {
                continue;
            }

            if ( 'reg_custom_fields' === $key && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
                $out[ $key ] = HMDIA_Registration_Registration_Fields::sanitize_definitions( is_array( $value ) ? $value : array() );
                continue;
            }
            if ( 'reg_field_order' === $key && class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
                $definitions = isset( $input['reg_custom_fields'] ) && is_array( $input['reg_custom_fields'] ) ? HMDIA_Registration_Registration_Fields::sanitize_definitions( $input['reg_custom_fields'] ) : HMDIA_Registration_Registration_Fields::definitions();
                $out[ $key ] = HMDIA_Registration_Registration_Fields::sanitize_field_order( is_array( $value ) ? $value : array(), $definitions );
                continue;
            }
            if ( is_array( $value ) ) {
                continue;
            }
            if ( in_array( $key, self::REGISTRATION_DESCRIPTION_FIELDS, true ) ) {
                $out[ $key ] = self::sanitize_field_description( $value );
                continue;
            }
            $out[ $key ] = in_array( $key, self::FORM_DESTINATION_FIELDS, true )
                ? esc_url_raw( (string) $value )
                : sanitize_text_field( (string) $value );
        }

        foreach ( array(
            'default_signin_method', 'signin_password_enabled', 'signin_email_code_enabled', 'signin_magic_link_enabled', 'signin_sms_enabled',
            'login_alternate_methods_label', 'login_alternate_methods_per_row',
            'primary_authentication', 'registration_method', 'registration_verification_method',
            'passwordless_enabled', 'passwordless_method',
            'registration_verification', 'registration_verification_link', 'registration_verification_sms',
            'login_verification', 'login_verification_link',
            'passkey_passwordless_enabled', 'two_factor_enabled', 'two_factor_sms_enabled', 'two_factor_email_enabled',
            'captcha_provider', 'captcha_registration', 'captcha_login',
            'auth_default_tab', 'auth_login_tab_label', 'auth_registration_tab_label', 'woo_popup_form_mode', 'woo_popup_default_tab',
            'recaptcha_site_key', 'turnstile_site_key', 'reg_required_icon_color'
        ) as $global_key ) {
            if ( ! array_key_exists( $global_key, $input ) ) {
                continue;
            }
            if ( is_array( $input[ $global_key ] ) ) {
                continue;
            } else {
                $out[ $global_key ] = sanitize_text_field( (string) $input[ $global_key ] );
            }
        }

        foreach ( array( 'auth_default_tab' => array( 'login', 'registration' ), 'woo_popup_default_tab' => array( 'login', 'registration' ), 'woo_popup_form_mode' => array( 'legacy', 'login', 'registration', 'tabs' ) ) as $key => $allowed ) {
            if ( isset( $out[ $key ] ) ) { $out[ $key ] = in_array( $out[ $key ], $allowed, true ) ? $out[ $key ] : self::defaults()[ $key ]; }
        }
        foreach ( array( 'auth_login_tab_label', 'auth_registration_tab_label' ) as $key ) {
            if ( isset( $out[ $key ] ) ) {
                $out[ $key ] = function_exists( 'mb_substr' ) ? mb_substr( $out[ $key ], 0, 60 ) : substr( $out[ $key ], 0, 60 );
                if ( '' === trim( $out[ $key ] ) ) { $out[ $key ] = self::defaults()[ $key ]; }
            }
        }
        if ( array_key_exists( 'login_alternate_methods_label', $out ) ) {
            $out['login_alternate_methods_label'] = self::sanitize_alternate_methods_label( $out['login_alternate_methods_label'] );
        }
        if ( array_key_exists( 'login_alternate_methods_per_row', $out ) ) {
            $out['login_alternate_methods_per_row'] = self::sanitize_alternate_methods_per_row( $out['login_alternate_methods_per_row'] );
        }

        // The preview must reflect unchecked controls too. Browser serialization
        // sends an explicit "0" for those controls, so normalize the common flags.
        foreach ( array(
            'signin_password_enabled', 'signin_email_code_enabled', 'signin_magic_link_enabled', 'signin_sms_enabled',
            'passwordless_enabled', 'registration_verification', 'registration_verification_link',
            'login_verification', 'login_verification_link', 'registration_verification_sms', 'passkey_passwordless_enabled', 'two_factor_enabled', 'two_factor_sms_enabled', 'two_factor_email_enabled',
            'captcha_registration', 'captcha_login', 'reg_show_password_strength'
        ) as $flag ) {
            if ( array_key_exists( $flag, $out ) ) {
                $out[ $flag ] = ! empty( $out[ $flag ] ) && '0' !== (string) $out[ $flag ] ? 1 : 0;
            }
        }

        if ( array_key_exists( 'default_signin_method', $out )
            || array_key_exists( 'signin_password_enabled', $out )
            || array_key_exists( 'signin_email_code_enabled', $out )
            || array_key_exists( 'signin_magic_link_enabled', $out )
            || array_key_exists( 'signin_sms_enabled', $out )
            || array_key_exists( 'registration_method', $out ) ) {
            $registration_input = isset( $out['registration_method'] ) ? sanitize_key( (string) $out['registration_method'] ) : 'password';
            $verification = isset( $out['registration_verification_method'] ) ? sanitize_key( (string) $out['registration_verification_method'] ) : 'none';
            if ( ! in_array( $verification, array( 'none', 'email_otp', 'magic_link', 'sms_otp' ), true ) ) {
                $verification = 'none';
            }

            if ( 'passwordless' === $registration_input ) {
                if ( ! in_array( $verification, array( 'email_otp', 'magic_link' ), true ) ) {
                    $verification = 'email_otp';
                }
                $registration_choice = 'magic_link' === $verification ? 'magic_link' : 'email_code';
            } elseif ( 'sms_code' === $registration_input ) {
                $registration_choice = 'sms_code';
                $verification = 'sms_otp';
            } elseif ( in_array( $registration_input, array( 'email_code', 'magic_link' ), true ) ) {
                $registration_choice = $registration_input;
                $verification = 'magic_link' === $registration_choice ? 'magic_link' : 'email_otp';
            } else {
                $registration_choice = 'password';
                if ( ! in_array( $verification, array( 'none', 'email_otp', 'magic_link' ), true ) ) {
                    $verification = 'none';
                }
            }

            $signin_policy = self::normalize_signin_policy(
                ! empty( $out['signin_password_enabled'] ),
                ! empty( $out['signin_email_code_enabled'] ),
                ! empty( $out['signin_magic_link_enabled'] ),
                ! empty( $out['signin_sms_enabled'] ),
                isset( $out['default_signin_method'] ) ? $out['default_signin_method'] : 'password',
                self::current_primary_passkey_available()
            );
            foreach ( $signin_policy as $signin_key => $signin_value ) {
                $out[ $signin_key ] = $signin_value;
            }
            $default = $out['default_signin_method'];
            $out['primary_authentication'] = 'sms_code' === $default ? 'sms_otp' : ( 'email_code' === $default ? 'email_otp' : $default );
            $out['passwordless_enabled'] = empty( $out['signin_password_enabled'] ) ? 1 : 0;
            $out['passwordless_method'] = ! empty( $out['passwordless_enabled'] ) ? ( 'sms_code' === $default ? 'sms' : ( 'magic_link' === $default ? 'link' : 'code' ) ) : '';
            $out['login_verification']      = ! empty( $out['signin_email_code_enabled'] ) ? 1 : 0;
            $out['login_verification_link'] = ! empty( $out['signin_magic_link_enabled'] ) ? 1 : 0;

            $out['registration_method'] = $registration_choice;
            $out['registration_verification_method'] = $verification;
            $out['registration_verification']      = 'email_otp' === $verification ? 1 : 0;
            $out['registration_verification_link'] = 'magic_link' === $verification ? 1 : 0;
            $out['registration_verification_sms']  = 'sms_otp' === $verification ? 1 : 0;

            if ( 'password' === $registration_choice ) {
                $out['reg_show_email'] = 1;
                $out['reg_show_password'] = 1;
            } elseif ( 'sms_code' === $registration_choice ) {
                $out['reg_show_email'] = 0;
                $out['reg_show_password'] = 0;
                $out['reg_show_password_confirm'] = 0;
                $out['reg_show_phone'] = 1;
                $out['reg_required_icon_phone'] = 1;
            } else {
                $out['reg_show_email'] = 1;
                $out['reg_show_password'] = 0;
                $out['reg_show_password_confirm'] = 0;
            }
        } elseif ( isset( $out['primary_authentication'] ) ) {
            // Older preview payloads may contain only the historical primary key.
            $primary = sanitize_key( (string) $out['primary_authentication'] );
            $primary = in_array( $primary, array( 'password', 'email_otp', 'magic_link', 'sms_otp' ), true ) ? $primary : 'password';
            $out['primary_authentication'] = $primary;
            $out['default_signin_method'] = 'sms_otp' === $primary ? 'sms_code' : ( 'email_otp' === $primary ? 'email_code' : $primary );
            $out['passwordless_enabled'] = 'password' !== $primary ? 1 : 0;
            $out['passwordless_method'] = 'sms_otp' === $primary ? 'sms' : ( 'email_otp' === $primary ? 'code' : ( 'magic_link' === $primary ? 'link' : '' ) );
            $out['login_verification'] = 'email_otp' === $primary ? 1 : 0;
            $out['login_verification_link'] = 'magic_link' === $primary ? 1 : 0;
        }
        $out['passkey_passwordless_enabled'] = 0;

        foreach ( array_keys( $out ) as $key ) {
            if ( 0 !== strpos( $key, $prefix . '_' ) ) {
                continue;
            }
            // Required-marker color is a color value, not a boolean toggle. Keep it intact
            // in the real-form iframe preview so CSS receives a valid color instead of `1`.
            if ( preg_match( '/_required_icon_color$/', $key ) ) {
                continue;
            }
            if ( preg_match( '/_(?:enabled|shadow|show_[a-z0-9_]+|required_icon_[a-z0-9_]+)$/', $key ) ) {
                $out[ $key ] = ! empty( $out[ $key ] ) && '0' !== (string) $out[ $key ] ? 1 : 0;
            }
        }

        return $out;
    }

    private function popup_preview_overrides( $input ) {
        $out = array();
        foreach ( array( 'woo_popup_background', 'woo_popup_button_background', 'woo_popup_button_color', 'woo_popup_button_border_color' ) as $key ) {
            if ( isset( $input[ $key ] ) ) {
                $color = HMDIA_Registration_Security::sanitize_design_color( $input[ $key ] );
                if ( $color ) {
                    $out[ $key ] = $color;
                }
            }
        }
        if ( isset( $input['woo_popup_background_opacity'] ) && is_numeric( $input['woo_popup_background_opacity'] ) ) {
            $out['woo_popup_background_opacity'] = min( 100, absint( $input['woo_popup_background_opacity'] ) );
        }
        foreach ( array( 'woo_popup_button_enabled', 'woo_popup_force_open' ) as $key ) {
            if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
                $out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
            }
        }
        if ( isset( $input['woo_popup_button_label'] ) && is_string( $input['woo_popup_button_label'] ) ) {
            $out['woo_popup_button_label'] = sanitize_text_field( $input['woo_popup_button_label'] );
        }
        // The preview renderer clamps each size to the range shown in the editor.
        foreach ( array(
            'woo_popup_blur',
            'woo_popup_button_font_size',
            'woo_popup_button_font_weight',
            'woo_popup_button_border_width',
            'woo_popup_button_radius',
            'woo_popup_button_padding',
            'woo_popup_button_margin_top',
            'woo_popup_button_margin_right',
            'woo_popup_button_margin_bottom',
            'woo_popup_button_margin_left',
        ) as $key ) {
            if ( isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ) {
                $out[ $key ] = absint( $input[ $key ] );
            }
        }
        return $out;
    }

    /**
     * Print an asset for a standalone admin preview through WordPress's APIs.
     * A separate registry keeps preview assets out of the parent settings page
     * and prevents one preview from marking another preview's assets as printed.
     */
    private static function preview_asset_markup( $type, $code, $source = false ) {
        static $sequence = 0;
        $registry = 'style' === $type ? 'wp_styles' : 'wp_scripts';
        $had_registry = array_key_exists( $registry, $GLOBALS );
        $previous = $had_registry ? $GLOBALS[ $registry ] : null;
        $buffer_level = ob_get_level();

        try {
            if ( 'style' === $type ) {
                $GLOBALS['wp_styles'] = new WP_Styles();
            } else {
                $GLOBALS['wp_scripts'] = new WP_Scripts();
            }
            $handle = 'hmdia-login-admin-preview-' . $type . '-' . ++$sequence;
            ob_start();
            if ( 'style' === $type ) {
                wp_register_style( $handle, $source, array(), HMDIA_REGISTRATION_VERSION );
                wp_enqueue_style( $handle );
                wp_add_inline_style( $handle, wp_strip_all_tags( $code ) );
            } else {
                $scripts = array(
                    'admin-preview' => HMDIA_REGISTRATION_URL . 'assets/js/admin-preview.js',
                    'password-feedback' => HMDIA_REGISTRATION_URL . 'assets/js/password-feedback.js',
                    'shortcode-preview-document' => HMDIA_REGISTRATION_URL . 'assets/js/shortcode-preview-document.js',
                    'account-mobile-navigation' => HMDIA_REGISTRATION_URL . 'assets/js/account-mobile-navigation.js',
                    'auth-tabs' => HMDIA_REGISTRATION_URL . 'assets/js/auth-tabs.js',
                    'field-rules' => HMDIA_REGISTRATION_URL . 'assets/js/field-rules.js',
                    'registration-fields' => HMDIA_REGISTRATION_URL . 'assets/js/registration-fields.js',
                    'contact-multiselect' => HMDIA_REGISTRATION_URL . 'assets/js/contact-multiselect.js',
                    'date-picker' => HMDIA_REGISTRATION_URL . 'assets/js/date-picker.js',
                );
                if ( ! isset( $scripts[ $code ] ) ) {
                    return '';
                }
                $version = HMDIA_REGISTRATION_VERSION;
                $version .= '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/' . $code . '.js' ), 0, 12 );
                wp_register_script( $handle, $scripts[ $code ], array(), $version, true );
                if ( 'field-rules' === $code ) {
                    wp_localize_script( $handle, 'HMDIA_Field_Rules_Text', HMDIA_Field_Rules::labels() );
                }
                wp_enqueue_script( $handle );
                if ( 'date-picker' === $code ) {
                    wp_localize_script( $handle, 'HMDIA_Date_Picker_Text', hmdia_registration_date_picker_text() );
                }
            }
            $GLOBALS[ $registry ]->do_items( array( $handle ) );
            return ob_get_clean();
        } finally {
            if ( 'script' === $type && isset( $GLOBALS[ $registry ] ) && $GLOBALS[ $registry ] !== $previous ) {
                remove_action( 'init', array( $GLOBALS[ $registry ], 'init' ), 0 );
            }
            while ( ob_get_level() > $buffer_level ) {
                ob_end_clean();
            }
            if ( 'style' === $type ) {
                if ( $had_registry ) { $GLOBALS['wp_styles'] = $previous; }
                else { unset( $GLOBALS['wp_styles'] ); }
            } else {
                if ( $had_registry ) { $GLOBALS['wp_scripts'] = $previous; }
                else { unset( $GLOBALS['wp_scripts'] ); }
            }
        }
    }

    /** The optional message examples belong only to an authorized design preview. */
    private function design_preview_examples_requested() {
        $value = HMDIA_Registration_Security::post_scalar( 'design_examples', 1 );
        if ( null !== $value && '1' !== $value ) {
            HMDIA_Registration_Security::reject_input();
        }
        return '1' === $value;
    }

    /** Add sample messages once, inside the rendered form or Account design root. */
    private function design_preview_message_examples( $markup, $account = false ) {
        $tag = $account ? 'p' : 'div';
        $class = $account ? 'ui-account-message' : 'ui-status';
        $examples = '<div data-hmdia-design-examples><' . $tag . ' class="' . $class . ' is-success">' . esc_html__( 'Success message preview.', 'hmdia-login-registration' ) . '</' . $tag . '><' . $tag . ' class="' . $class . ' is-error">' . esc_html__( 'Error message preview.', 'hmdia-login-registration' ) . '</' . $tag . '></div>';
        $anchor = $account ? '<div class="ui-account-content">' : '<div class="ui-status" role="status" aria-live="polite"></div>';
        $position = strpos( $markup, $anchor );
        if ( false === $position ) {
            return $markup;
        }
        // Both anchors are controlled renderer markup. Keep the real empty
        // status and avoid adding examples to later hidden verification views.
        return substr_replace( $markup, $anchor . $examples, $position, strlen( $anchor ) );
    }

    /** Load bundled add-on presentation assets inside isolated form previews. */
    private static function form_flow_preview_assets( $type ) {
        if ( ! in_array( $type, array( 'style', 'script' ), true ) ) { return ''; }
        $assets = apply_filters( 'hmdia_registration_form_flow_preview_assets', array( 'styles' => array(), 'scripts' => array() ) );
        $key = 'style' === $type ? 'styles' : 'scripts';
        if ( ! is_array( $assets ) || ! isset( $assets[ $key ] ) || ! is_array( $assets[ $key ] ) ) { return ''; }
        $plugin_base = trailingslashit( plugins_url() );
        $registry = 'style' === $type ? 'wp_styles' : 'wp_scripts';
        $had_registry = array_key_exists( $registry, $GLOBALS );
        $previous = $had_registry ? $GLOBALS[ $registry ] : null;
        $buffer_level = ob_get_level();
        try {
            $GLOBALS[ $registry ] = 'style' === $type ? new WP_Styles() : new WP_Scripts();
            ob_start();
            foreach ( array_slice( array_values( array_unique( $assets[ $key ], SORT_REGULAR ) ), 0, 4 ) as $index => $url ) {
                if ( ! is_string( $url ) || strlen( $url ) > 2048 || 0 !== strpos( $url, $plugin_base ) || false !== strpos( rawurldecode( $url ), '..' ) || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || esc_url_raw( $url ) !== $url ) { continue; }
                $handle = 'hmdia-registration-preview-flow-' . $type . '-' . $index;
                if ( 'style' === $type ) {
                    wp_register_style( $handle, esc_url_raw( $url ), array(), null );
                    wp_enqueue_style( $handle );
                } else {
                    wp_register_script( $handle, esc_url_raw( $url ), array(), null, true );
                    wp_enqueue_script( $handle );
                }
            }
            if ( 'style' === $type ) { wp_print_styles(); }
            else { wp_print_scripts(); }
            return ob_get_clean();
        } finally {
            while ( ob_get_level() > $buffer_level ) { ob_end_clean(); }
            if ( $had_registry ) { $GLOBALS[ $registry ] = $previous; }
            else { unset( $GLOBALS[ $registry ] ); }
        }
    }

    /** Use the selected preview device even when the editor narrows the iframe. */
    private static function form_preview_columns_css() {
        return '
body[data-hmdia-preview-device="desktop"] .ui-wrap :is(.ui-registration-field-columns,.ui-contact-layout-two){grid-template-columns:repeat(2,minmax(0,1fr))!important}
body[data-hmdia-preview-device="mobile"] .ui-wrap :is(.ui-registration-field-columns,.ui-contact-layout-two){grid-template-columns:minmax(0,1fr)!important}
';
    }

    private static function preview_canvas_css() {
        // Inline previews default to 80%. The parent sends a 20px inset for full-size popups.
        return 'body:not([data-hmdia-shortcode-preview]) > main[data-hmdia-preview-canvas]{display:flow-root;box-sizing:border-box;padding:var(--hmdia-preview-inset,25px)}';
    }

    private function form_preview_document( $prefix, $input = array(), $pending_passkey_enabled = null, $popup_variant = 'login', $design_examples = false ) {
        $combined = 'auth' === $prefix;
        $popup = 'popup' === $prefix;
        if ( $popup ) {
            $prefix = 'registration' === $popup_variant ? 'reg' : 'login';
        }
        $prefix = in_array( $prefix, array( 'reg', 'login', 'reset' ), true ) ? $prefix : 'login';
        self::clear_preview_overrides();
        if ( null !== $pending_passkey_enabled ) {
            self::$preview_passkey_enabled[ get_current_blog_id() ] = self::primary_passkey_available_for_default( $pending_passkey_enabled );
        }
        if ( 'reset' !== $prefix && ! empty( $input ) ) {
            $preview_values = $this->sanitize_form_preview_overrides( $prefix, $input );
            if ( $popup ) {
                $preview_values = array_merge( $this->sanitize_form_preview_overrides( 'reg', $input ), $this->sanitize_form_preview_overrides( 'login', $input ), $preview_values, $this->popup_preview_overrides( $input ) );
            }
            self::set_preview_overrides( $preview_values );
        }

        $frontend = new HMDIA_Registration_Frontend();
        $popup_mode = $popup ? self::get( 'woo_popup_form_mode' ) : '';
        if ( $combined ) {
            $markup = $frontend->render_admin_preview_auth( self::get( 'auth_default_tab' ) );
        } elseif ( $popup && 'tabs' === $popup_mode ) {
            $markup = $frontend->render_admin_preview_auth( self::get( 'woo_popup_default_tab' ) );
        } elseif ( $popup && in_array( $popup_mode, array( 'login', 'registration' ), true ) ) {
            $prefix = 'registration' === $popup_mode ? 'reg' : 'login';
            $markup = $frontend->render_admin_preview_form( $prefix, true );
        } else {
            $markup = 'reset' === $prefix ? $frontend->render_admin_preview_reset() : $frontend->render_admin_preview_form( $prefix, $popup );
        }
        if ( $design_examples ) {
            $markup = $this->design_preview_message_examples( $markup );
        }
        if ( $popup ) {
            $markup = $this->popup_preview_markup( $markup );
        }
        $front_css = is_readable( HMDIA_REGISTRATION_DIR . 'assets/css/frontend.css' ) ? file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/frontend.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $fields_css = is_readable( HMDIA_REGISTRATION_DIR . 'assets/css/registration-fields.css' ) ? file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/registration-fields.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $strength_preview = 'reg' === $prefix && self::get( 'reg_show_password_strength' );
        self::clear_preview_overrides();

        $title = 'reg' === $prefix ? __( 'Registration form preview', 'hmdia-login-registration' ) : ( 'reset' === $prefix ? __( 'Password reset preview', 'hmdia-login-registration' ) : __( 'Login form preview', 'hmdia-login-registration' ) );
        if ( $popup ) {
            $title = __( 'Popup form preview', 'hmdia-login-registration' );
        }
        $html  = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        $preview_css = 'html,body{margin:0!important;padding:0!important;background:transparent!important;min-height:0}body{overflow:auto;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif}';
        $preview_css .= $front_css . "
" . $fields_css . "
";
        if ( ( 'reg' === $prefix || $combined ) && is_readable( HMDIA_REGISTRATION_DIR . 'assets/css/contact-form.css' ) ) {
            $preview_css .= file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/contact-form.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $preview_css .= HMDIA_Field_Rules::preview_css();
        }
        $preview_css .= file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/date-picker.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( $strength_preview ) {
            $preview_css .= file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/password-feedback.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled preview stylesheet.
        }
        if ( ( $popup || $combined ) && is_readable( HMDIA_REGISTRATION_DIR . 'assets/css/auth-tabs.css' ) ) {
            $preview_css .= file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/auth-tabs.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled presentation-only preview stylesheet.
        }
        if ( 'reg' === $prefix || $popup ) {
            $preview_css .= self::form_preview_columns_css();
        }
        $preview_css .= self::preview_canvas_css();
        $preview_css .= '
[data-ui-root] a,[data-ui-root] button,[data-ui-root] input,[data-ui-root] select,[data-ui-root] textarea{pointer-events:none!important}';
        if ( ! $popup ) {
            $preview_css .= '.ui-wrap{margin-block:0!important}';
        }
        $step_design_preview = $design_examples && ! $popup && 'reg' === $prefix;
        if ( $step_design_preview ) {
            $preview_css .= '[data-hmdia-design-step-preview] [data-ui-root] .hmdia-pro-flow-navigation>button{pointer-events:auto!important}';
        }
        if ( $popup ) {
            // Keep the real popup classes while allowing natural iframe height.
            $preview_css .= '.ui-woo-popup{position:relative;inset:auto;min-height:160px;box-sizing:border-box;padding:24px 12px;border-radius:12px;overflow:hidden}.ui-woo-popup-backdrop{position:absolute}.ui-woo-popup-dialog,.ui-woo-popup-body{max-height:none;overflow:visible}.ui-woo-popup-close{position:absolute;top:0;right:0;left:auto;pointer-events:none!important}.ui-woo-popup-below-form-button{pointer-events:none!important}';
        }
        $html .= self::preview_asset_markup( 'style', $preview_css );
        $html .= self::form_flow_preview_assets( 'style' );
        $html .= '</head><body data-hmdia-preview-prefix="' . esc_attr( $popup ? 'popup' : $prefix ) . '"' . ( $step_design_preview ? ' data-hmdia-design-step-preview' : '' ) . ( $strength_preview ? ' data-hmdia-strength-preview' : '' ) . '>';
        $allowed_html = HMDIA_Registration_Security::allowed_ui_html();
        $preview_markup = wp_kses( $markup, $allowed_html );
        $required_marker = 'login' === $prefix ? 'name="auth_method"' : ( 'reg' === $prefix ? 'data-hmdia-pro-form-flow="registration"' : '' );
        if ( ! $popup && ! $combined && $required_marker && function_exists( 'wp_sanitize_html_kses' )
            && false !== strpos( $markup, $required_marker ) && false === strpos( $preview_markup, $required_marker ) ) {
            // Some HTML API versions truncate these previews before the login controls or registration flow.
            // Keep the same allowlist and retry with WordPress's legacy parser for this fragment.
            $use_legacy_parser = static function () { return true; };
            add_filter( 'wp_kses_force_legacy_parser', $use_legacy_parser, PHP_INT_MAX );
            try {
                $preview_markup = wp_kses( $markup, $allowed_html );
            } finally {
                remove_filter( 'wp_kses_force_legacy_parser', $use_legacy_parser, PHP_INT_MAX );
            }
        }
        $html .= '<main data-hmdia-preview-canvas aria-label="' . esc_attr( $title ) . '">' . $preview_markup . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is sanitized using the plugin's UI allowlist above.
        $html .= self::preview_asset_markup( 'script', 'field-rules' );
        $html .= self::preview_asset_markup( 'script', 'registration-fields' );
        if ( 'reg' === $prefix ) {
            $html .= self::preview_asset_markup( 'script', 'contact-multiselect' );
        }
        $html .= self::preview_asset_markup( 'script', 'date-picker' );
        $html .= self::preview_asset_markup( 'script', 'admin-preview' );
        if ( $strength_preview ) {
            $html .= self::preview_asset_markup( 'script', 'password-feedback' );
        }
        if ( $combined || ( $popup && 'tabs' === $popup_mode ) ) { $html .= self::preview_asset_markup( 'script', 'auth-tabs' ); }
        $html .= self::form_flow_preview_assets( 'script' );
        $html .= '</body></html>';
        return $html;
    }

    /** Presentation-only popup wrapper; links and forms remain sandboxed. */
    private function popup_preview_markup( $form ) {
        $hex     = HMDIA_Registration_Security::sanitize_design_color( self::get( 'woo_popup_background' ) ) ?: '#0F172A';
        $opacity = min( 100, max( 0, absint( self::get( 'woo_popup_background_opacity' ) ) ) );
        $blur    = min( 30, max( 0, absint( self::get( 'woo_popup_blur' ) ) ) );
        $style   = '--ui-woo-popup-bg:' . HMDIA_Registration_Security::design_color_with_opacity( $hex, $opacity / 100 ) . ';--ui-woo-popup-blur:' . $blur . 'px;';
        $html    = '<div class="ui-woo-popup" style="' . esc_attr( $style ) . '"><div class="ui-woo-popup-backdrop"></div><div class="ui-woo-popup-dialog" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Sign in or register', 'hmdia-login-registration' ) . '">';
        if ( ! self::get( 'woo_popup_force_open' ) ) {
            $html .= '<button type="button" class="ui-woo-popup-close" tabindex="-1" aria-label="' . esc_attr__( 'Close', 'hmdia-login-registration' ) . '">×</button>';
        }
        $html .= '<div class="ui-woo-popup-body">' . $form . '</div>';
        if ( self::get( 'woo_popup_button_enabled' ) ) {
            $button_style = '';
            foreach ( array( 'background' => array( 'bg', '#4F46E5' ), 'color' => array( 'color', '#FFFFFF' ), 'border_color' => array( 'border-color', '#D1D5DB' ) ) as $key => $rule ) {
                $button_style .= '--ui-popup-action-' . $rule[0] . ':' . ( HMDIA_Registration_Security::sanitize_design_color( self::get( 'woo_popup_button_' . $key ) ) ?: $rule[1] ) . ';';
            }
            foreach ( array( 'font_size' => array( 'font-size', 10, 32 ), 'font_weight' => array( 'font-weight', 100, 900 ), 'border_width' => array( 'border-width', 0, 10 ), 'radius' => array( 'radius', 0, 40 ), 'padding' => array( 'padding', 0, 40 ) ) as $key => $rule ) {
                $number = min( $rule[2], max( $rule[1], absint( self::get( 'woo_popup_button_' . $key ) ) ) );
                $button_style .= '--ui-popup-action-' . $rule[0] . ':' . $number . ( 'font_weight' === $key ? '' : 'px' ) . ';';
            }
            $margin = '';
            foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
                $margin .= '--ui-popup-action-margin-' . $side . ':' . min( 80, max( 0, absint( self::get( 'woo_popup_button_margin_' . $side ) ) ) ) . 'px;';
            }
            $label = sanitize_text_field( (string) self::get( 'woo_popup_button_label' ) );
            $html .= '<div class="ui-woo-popup-below-form-action" style="' . esc_attr( $margin ) . '"><a class="ui-woo-popup-below-form-button" href="#" tabindex="-1" style="' . esc_attr( $button_style ) . '">' . esc_html( $label ?: __( 'Home page', 'hmdia-login-registration' ) ) . '</a></div>';
        }
        return $html . '</div></div>';
    }

    /**
     * Build an isolated, read-only preview from the saved Contact form.
     *
     * The public Contact preview renderer is authoritative for custom fields,
     * required states and two-column layouts. Keeping it in srcdoc prevents
     * any of those form controls from joining the main Settings submission.
     */
    private function contact_form_preview_document( $device = 'desktop', $design_examples = false, $form_id = 0, $builder_shell = false, $draft = array() ) {
        $device = 'mobile' === sanitize_key( (string) $device ) ? 'mobile' : 'desktop';
        $markup = ! $builder_shell && class_exists( 'HMDIA_Registration_Contact_Form' ) ? HMDIA_Registration_Contact_Form::admin_preview( $form_id, $draft ) : '';
        if ( $design_examples ) {
            $markup = $this->design_preview_message_examples( $markup );
        }
        $front_css = is_readable( HMDIA_REGISTRATION_DIR . 'assets/css/frontend.css' ) ? file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/frontend.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $contact_css = is_readable( HMDIA_REGISTRATION_DIR . 'assets/css/contact-form.css' ) ? file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/contact-form.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

        $direction = $builder_shell && is_rtl() ? ' dir="rtl"' : '';
        $html  = '<!doctype html><html' . $direction . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        $preview_css = 'html,body{margin:0!important;padding:0!important;background:transparent!important;min-height:0}body{overflow:auto;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif}';
        $preview_css .= $front_css . "\n" . file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/registration-fields.css' ) . "\n" . $contact_css . "\n"; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $preview_css .= HMDIA_Field_Rules::preview_css();
        $preview_css .= file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/date-picker.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( $builder_shell ) {
            $preview_css .= '.ui-contact .ui-submit:disabled{opacity:1!important}.ui-contact :is(input,textarea,select):disabled{opacity:1!important;-webkit-text-fill-color:var(--ui-contact-field-text,#111827)!important}';
        }
        if ( $builder_shell || $design_examples ) {
            $preview_css .= self::form_preview_columns_css();
        }
        $preview_css .= self::preview_canvas_css();
        $preview_css .= '[data-ui-contact-root] a,[data-ui-contact-root] button,[data-ui-contact-root] input,[data-ui-contact-root] select,[data-ui-contact-root] textarea{pointer-events:none!important}';
        if ( $design_examples ) {
            $preview_css .= '[data-hmdia-design-step-preview] [data-ui-contact-root] .hmdia-pro-flow-navigation>button{pointer-events:auto!important}';
        }
        $html .= self::preview_asset_markup( 'style', $preview_css );
        $html .= self::form_flow_preview_assets( 'style' );
        $html .= '</head><body data-hmdia-preview-prefix="contact" class="sav-contact-preview-device-' . esc_attr( $device ) . '"' . ( $design_examples ? ' data-hmdia-design-step-preview data-hmdia-preview-device="' . esc_attr( $device ) . '"' : '' ) . '>';
        $html .= '<main data-hmdia-preview-canvas aria-label="' . esc_attr__( 'Contact form preview', 'hmdia-login-registration' ) . '"' . ( $builder_shell ? ' inert' : '' ) . '>' . wp_kses( $markup, HMDIA_Registration_Security::allowed_ui_html() ) . '</main>';
        if ( ! $builder_shell ) {
            $html .= self::preview_asset_markup( 'script', 'field-rules' );
            $html .= self::preview_asset_markup( 'script', 'registration-fields' );
            $html .= self::preview_asset_markup( 'script', 'contact-multiselect' );
            $html .= self::preview_asset_markup( 'script', 'date-picker' );
            $html .= self::preview_asset_markup( 'script', 'admin-preview' );
            $html .= self::form_flow_preview_assets( 'script' );
        }
        $html .= '</body></html>';
        return $html;
    }

    private static function account_navigation_visibility_token( $token ) {
        return is_string( $token ) && 1 === preg_match( '/\A(?:profile|password|security|sessions|addon:[a-z0-9_-]+)\z/D', $token );
    }

    /** Merge rules from rendered rows, retaining saved rules for unavailable add-ons. */
    private static function sanitize_account_navigation_visibility( $input, $previous ) {
        $rules = is_array( $previous ) ? $previous : array();
        $registered_roles = wp_roles()->get_names();
        foreach ( (array) $input as $token => $rule ) {
            if ( ! self::account_navigation_visibility_token( $token ) || ! is_array( $rule ) ) {
                continue;
            }
            if ( 'all' === ( $rule['visibility'] ?? '' ) ) {
                // Keep an explicit All rule so a settings export can clear a restriction on import.
                $rules[ $token ] = array( 'visibility' => 'all', 'roles' => array() );
            } elseif ( 'roles' === ( $rule['visibility'] ?? '' ) ) {
                if ( isset( $rule['roles'] ) && ! is_array( $rule['roles'] ) ) {
                    continue;
                }
                $roles = array();
                foreach ( $rule['roles'] ?? array() as $role ) {
                    if ( is_string( $role ) && isset( $registered_roles[ $role ] ) ) {
                        $roles[] = $role;
                    }
                }
                $rules[ $token ] = array( 'visibility' => 'roles', 'roles' => array_values( array_unique( $roles ) ) );
            }
        }
        return $rules;
    }

    private function sanitize_account_preview_overrides( $input ) {
        $input = is_array( $input ) ? $input : array();
        $out   = array();
        foreach ( $input as $key => $value ) {
            $key = sanitize_key( (string) $key );
            if ( 'account_custom_css' === $key ) {
                continue;
            }
            if ( 'account_allow_email_change' === $key ) {
                $out[ $key ] = in_array( $value, array( 1, '1', true ), true ) ? 1 : 0;
                continue;
            }
            if ( 'passwordless_enabled' === $key || 'account_require_current_password' === $key ) {
                $out[ $key ] = ! empty( $value ) && '0' !== (string) $value ? 1 : 0;
                continue;
            }
            if ( 0 !== strpos( $key, 'account_' ) ) {
                continue;
            }
            if ( 'account_mobile_navigation' === $key ) {
                $out[ $key ] = is_string( $value ) && in_array( $value, array( 'wrapped', 'scrollable', 'dropdown', 'collapsible' ), true ) ? $value : 'wrapped';
                continue;
            }
            if ( 'account_navigation_visibility' === $key ) {
                if ( HMDIA_Registration_Features::available( 'advanced-account-builder' ) ) {
                    $out[ $key ] = self::sanitize_account_navigation_visibility( $value, self::get_saved( $key ) );
                }
                continue;
            }
            if ( 'account_navigation_order' === $key ) {
                $out[ $key ] = array();
                $limit = 40 + ( self::account_navigation_separators_enabled() ? self::ACCOUNT_NAVIGATION_SEPARATOR_LIMIT : 0 );
                $ordered_items = array_slice( (array) $value, 0, $limit );
                $separator_tokens = self::account_navigation_separators_enabled() ? self::account_navigation_separator_tokens( $ordered_items ) : array();
                foreach ( $ordered_items as $token ) {
                    if ( ! is_scalar( $token ) ) {
                        continue;
                    }
                    $token = sanitize_text_field( (string) $token );
                    if ( preg_match( '/^(?:profile|password|security|sessions|logout)$/', $token ) || preg_match( '/^(?:nav|button):[a-z0-9_-]+$/', $token ) || preg_match( '/^addon:[a-z0-9_-]+$/', $token ) || in_array( $token, $separator_tokens, true ) ) {
                        if ( ! in_array( $token, $out[ $key ], true ) ) {
                            $out[ $key ][] = $token;
                        }
                    }
                }
                continue;
            }
            if ( 'account_builtin_nav_order' === $key ) {
                $allowed = array( 'profile', 'password', 'security', 'sessions' );
                $out[ $key ] = array_values( array_unique( array_intersect( $allowed, array_map( 'sanitize_key', (array) $value ) ) ) );
                continue;
            }
            if ( 'account_custom_nav_items' === $key ) {
                $out[ $key ] = array();
                foreach ( array_slice( (array) $value, 0, 12 ) as $item ) {
                    if ( ! is_array( $item ) ) {
                        continue;
                    }
                    $label = isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '';
                    $shortcode = isset( $item['shortcode'] ) ? wp_strip_all_tags( trim( (string) $item['shortcode'] ) ) : '';
                    if ( '' === $label && '' === $shortcode ) {
                        continue;
                    }
                    $id = isset( $item['id'] ) ? sanitize_key( (string) $item['id'] ) : '';
                    if ( '' === $id ) {
                        $id = 'nav_' . substr( md5( $label . '|' . $shortcode . '|' . count( $out[ $key ] ) ), 0, 10 );
                    }
                    $icon = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( isset( $item['icon'] ) ? $item['icon'] : 'link', 'link' ) : sanitize_key( isset( $item['icon'] ) ? $item['icon'] : 'link' );
                    $clean = array( 'id' => $id, 'label' => $label, 'shortcode' => $shortcode, 'active' => ! empty( $item['active'] ) && '0' !== (string) $item['active'] ? 1 : 0, 'icon' => $icon );
                    $out[ $key ][] = apply_filters( 'hmdia_registration_account_preview_custom_item', $clean, $item );
                }
                continue;
            }
            if ( 'account_custom_buttons' === $key ) {
                $out[ $key ] = array();
                foreach ( array_slice( (array) $value, 0, 12 ) as $item ) {
                    if ( ! is_array( $item ) ) {
                        continue;
                    }
                    $label = isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '';
                    $url   = isset( $item['url'] ) ? esc_url_raw( trim( (string) $item['url'] ) ) : '';
                    if ( '' !== $label || '' !== $url ) {
                        $id = isset( $item['id'] ) ? sanitize_key( (string) $item['id'] ) : '';
                        if ( '' === $id ) {
                            $id = 'button_' . substr( md5( $label . '|' . $url . '|' . count( $out[ $key ] ) ), 0, 10 );
                        }
                        $icon = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( isset( $item['icon'] ) ? $item['icon'] : 'external-link', 'external-link' ) : sanitize_key( isset( $item['icon'] ) ? $item['icon'] : 'external-link' );
                        $clean = array( 'id' => $id, 'label' => $label, 'url' => $url, 'icon' => $icon, 'active' => ! array_key_exists( 'active', $item ) || ! empty( $item['active'] ) ? 1 : 0 );
                        $out[ $key ][] = apply_filters( 'hmdia_registration_account_preview_custom_item', $clean, $item );
                    }
                }
                continue;
            }
            if ( 'account_addon_nav' === $key ) {
                $out[ $key ] = array();
                foreach ( array_slice( (array) $value, 0, 24, true ) as $addon_key => $item ) {
                    $addon_key = sanitize_key( (string) $addon_key );
                    if ( '' === $addon_key || ! is_array( $item ) ) {
                        continue;
                    }
                    $label = isset( $item['label'] ) ? sanitize_text_field( (string) $item['label'] ) : '';
                    $icon  = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( isset( $item['icon'] ) ? $item['icon'] : 'briefcase', 'briefcase' ) : sanitize_key( isset( $item['icon'] ) ? $item['icon'] : 'briefcase' );
                    $out[ $key ][ $addon_key ] = array(
                        'label'  => $label,
                        'active' => ! empty( $item['active'] ) && '0' !== (string) $item['active'] ? 1 : 0,
                        'icon'   => $icon,
                    );
                }
                continue;
            }
            if ( is_array( $value ) ) {
                continue;
            }
            if ( in_array( $key, array( 'account_profile_icon', 'account_password_icon', 'account_security_icon', 'account_sessions_icon', 'account_logout_icon' ), true ) ) {
                $fallbacks = array(
                    'account_profile_icon'  => 'user',
                    'account_password_icon' => 'lock',
                    'account_security_icon' => 'shield',
                    'account_sessions_icon' => 'monitor',
                    'account_logout_icon'   => 'log-out',
                );
                $out[ $key ] = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( $value, $fallbacks[ $key ] ) : sanitize_key( (string) $value );

            } elseif ( 0 === strpos( $key, 'account_show_' ) ) {
                $out[ $key ] = ! empty( $value ) && '0' !== (string) $value ? 1 : 0;
            } else {
                $out[ $key ] = sanitize_text_field( (string) $value );
            }
        }
        return $out;
    }

    private function account_preview_document( $input = array(), $device = 'desktop', $design_examples = false, $security_preview = null ) {
        $device = 'mobile' === sanitize_key( (string) $device ) ? 'mobile' : 'desktop';
        self::clear_preview_overrides();
        if ( ! empty( $input ) ) {
            self::set_preview_overrides( $this->sanitize_account_preview_overrides( $input ) );
        }
        $account = new HMDIA_Registration_Account();
        $markup  = $account->render_admin_preview( $security_preview );
        if ( $design_examples ) {
            $markup = $this->design_preview_message_examples( $markup, true );
        }
        $account_css = is_readable( HMDIA_REGISTRATION_DIR . 'assets/css/account.css' ) ? file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/css/account.css' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $security_asset = null === $security_preview ? 'assets/css/strong-auth-profile.css' : 'assets/css/account-security.css';
        $security_css = is_readable( HMDIA_REGISTRATION_DIR . $security_asset ) ? file_get_contents( HMDIA_REGISTRATION_DIR . $security_asset ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        self::clear_preview_overrides();

        $html  = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        $preview_css = 'html,body{margin:0!important;padding:0!important;background:transparent!important;min-height:0}body{overflow:auto;box-sizing:border-box;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif}';
        $preview_css .= $account_css . "\n" . $security_css . "\n";
        $preview_css .= 'body .ui-account-shell{width:100%;max-width:var(--ui-account-max-width,100%)!important;margin:0 auto!important}.ui-account-shell input,.ui-account-shell a,.ui-account-shell .ui-account-button{pointer-events:none!important}' .
            '@media(min-width:560px){body.ui-account-preview-device-desktop .ui-account-layout-vertical .ui-account-workspace{grid-template-columns:min(var(--ui-account-nav-width,220px),38%) minmax(0,1fr)!important}' .
            'body.ui-account-preview-device-desktop .ui-account-layout-vertical .ui-account-nav{grid-column:1!important;grid-row:1!important;flex-direction:column!important;overflow:visible!important}' .
            'body.ui-account-preview-device-desktop .ui-account-layout-vertical .ui-account-nav button{width:100%!important;white-space:normal!important}' .
            'body.ui-account-preview-device-desktop .ui-account-layout-vertical .ui-account-nav .dashicons{display:inline-block!important}' .
            'body.ui-account-preview-device-desktop .ui-account-layout-vertical .ui-account-content{grid-column:2!important;grid-row:1!important;width:auto!important;min-width:0!important}' .
            'body.ui-account-preview-device-desktop .ui-account-layout-horizontal .ui-account-workspace{grid-template-columns:1fr!important}' .
            'body.ui-account-preview-device-desktop .ui-account-layout-horizontal .ui-account-nav{grid-column:1!important;grid-row:1!important;flex-direction:row!important;overflow:auto!important}' .
            'body.ui-account-preview-device-desktop .ui-account-layout-horizontal .ui-account-nav button{width:auto!important;white-space:nowrap!important}' .
            'body.ui-account-preview-device-desktop .ui-account-layout-horizontal .ui-account-content{grid-column:1!important;grid-row:2!important;width:100%!important;min-width:0!important}}' .
            'body.ui-account-preview-device-mobile .ui-account-workspace{grid-template-columns:minmax(0,1fr)!important}' .
            'body.ui-account-preview-device-mobile .ui-account-content{grid-column:1!important;grid-row:2!important;width:100%!important;min-width:0!important}';
        if ( null !== $security_preview ) {
            $preview_css .= '.ui-account-preview-security-list .ui-switch input:disabled+i{opacity:1}' .
                '.ui-account-preview-security-list .ui-passkey-add{display:flex;flex-wrap:wrap;align-items:center}' .
                '.ui-account-preview-security-list .ui-passkey-add input{flex:1 1 12rem;min-width:0;padding:0 12px}' .
                '.ui-account-preview-security-list .ui-passkey-item small{display:block}' .
                '@media(max-width:600px){.ui-account-preview-security-list .ui-passkey-add input{flex-basis:auto}}';
        }
        $html .= self::preview_asset_markup( 'style', $preview_css . self::preview_canvas_css(), includes_url( 'css/dashicons.min.css' ) );
        $html .= '</head><body data-hmdia-preview-prefix="account" class="ui-account-preview-device-' . esc_attr( $device ) . '">';
        $html .= '<main data-hmdia-preview-canvas aria-label="' . esc_attr__( 'Account page preview', 'hmdia-login-registration' ) . '">' . wp_kses( $markup, HMDIA_Registration_Security::allowed_ui_html() ) . '</main>';
        $html .= self::preview_asset_markup( 'script', 'admin-preview' );
        $html .= self::preview_asset_markup( 'script', 'account-mobile-navigation' );
        $html .= '</body></html>';
        return $html;
    }

    /** Resolve the draft's display-only choices against the providers available on this site. */
    private static function security_preview_options( array $draft ) {
        $required = array( 'totp', 'email', 'sms', 'passkey', 'required' );
        $allowed = array_merge( $required, array( 'signin' ) );
        $keys = array_keys( $draft );
        if ( array_diff( $keys, $allowed ) || array_diff( $required, $keys ) || count( array_filter( $draft, 'is_bool' ) ) !== count( $draft ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid Security preview settings.', 'hmdia-login-registration' ) ), 400 );
        }
        $premium = HMDIA_Registration_Features::available( 'strong-auth' );
        $passkey_2fa = $draft['passkey'] && $premium;
        $passkey_signin = ! $passkey_2fa && self::primary_passkey_available_for_default( $draft['signin'] ?? null );
        return array(
            'totp'            => $draft['totp'] && HMDIA_Registration_Features::available( 'authenticator-two-factor' ),
            'email'           => $draft['email'] && HMDIA_Registration_Features::available( 'email-two-factor' ),
            'sms'             => $draft['sms'] && $premium && is_callable( array( 'HMDIA_Registration_SMS', 'configured' ) ) && HMDIA_Registration_SMS::configured(),
            'passkey'         => $passkey_2fa,
            'signin'          => $passkey_signin,
            'required'        => $draft['required'],
            'security_hidden' => ! self::get_saved( 'account_show_security' ),
        );
    }

    /** Previews are allowlisted, isolated and never execute public shortcode callbacks. */
    public function preview_shortcode() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'You are not allowed to preview forms.', 'hmdia-login-registration' ) ), 403 ); }
        if ( ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_shortcode_preview' ) ) { wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 ); }
        HMDIA_Registration_Security::require_post_shape( array( 'nonce', 'shortcode', 'device', 'security_preview' ), array() );
        $key = HMDIA_Registration_Security::post_scalar( 'shortcode', 128 ) ?? '';
        $allowed = array( 'hmdia_registration_register' => 'reg', 'hmdia_registration_login' => 'login', 'hmdia_registration_auth' => 'auth', 'hmdia_contact_form' => 'contact', 'hmdia_registration_reset_password' => 'reset', 'hmdia_registration_account' => 'account', 'hmdia_registration_account_profile' => 'profile', 'hmdia_registration_account_password' => 'password', 'hmdia_registration_account_security' => 'security', 'hmdia_registration_account_sessions' => 'sessions', 'hmdia_registration_logout' => 'logout' );
        $key = HMDIA_Registration_Compatibility::canonical_shortcode( $key );
        if ( ! isset( $allowed[ $key ] ) ) { wp_send_json_error( array( 'message' => __( 'Invalid shortcode preview.', 'hmdia-login-registration' ) ), 400 ); }
        $device = isset( $_POST['device'] ) && is_string( $_POST['device'] ) && 'mobile' === $_POST['device'] ? 'mobile' : 'desktop';
        $kind = $allowed[ $key ];
        $security_preview = 'account' === $kind ? HMDIA_Registration_Security::post_json( 'security_preview', 256, 3 ) : null;
        if ( null !== $security_preview ) {
            $security_preview = self::security_preview_options( $security_preview );
        }
        if ( 'contact' === $kind ) { $html = $this->contact_form_preview_document( $device ); }
        elseif ( in_array( $kind, array( 'reg', 'login', 'auth', 'reset' ), true ) ) { $html = $this->form_preview_document( $kind ); }
        else {
            $overrides = array();
            if ( 'account' !== $kind && 'logout' !== $kind ) { $overrides[ 'account_show_' . $kind ] = 1; $overrides['account_navigation_order'] = array( $kind ); }
            if ( 'password' === $kind ) { $overrides['passwordless_enabled'] = 0; }
            if ( null !== $security_preview ) { $overrides['account_show_security'] = 1; }
            $html = $this->account_preview_document( $overrides, $device, false, $security_preview );
        }
        $policy = "default-src 'none'; style-src 'unsafe-inline' https: http:; script-src 'unsafe-inline' https: http:; img-src data: https: http:; font-src data: https: http:; connect-src 'none'; form-action 'none'; base-uri 'none'; frame-src 'none'";
        $html = str_replace( '<head>', '<head><meta http-equiv="Content-Security-Policy" content="' . esc_attr( $policy ) . '">', $html );
        $device_attribute = 'reg' === $kind ? ' data-hmdia-preview-device="' . esc_attr( $device ) . '"' : '';
        $html = str_replace( '<body ', '<body data-hmdia-shortcode-preview="' . esc_attr( $kind ) . '" data-hmdia-shortcode-device="' . esc_attr( $device ) . '"' . $device_attribute . ' ', $html );
        $safe_css = 'body[data-hmdia-shortcode-preview] main{display:flow-root;box-sizing:border-box}body[data-hmdia-shortcode-preview] [data-hmdia-auth-tab]{pointer-events:auto!important}body[data-hmdia-shortcode-preview] a{pointer-events:none!important}body[data-hmdia-shortcode-preview]:not([data-hmdia-shortcode-preview=account]) .ui-account-workspace{display:block!important}';
        if ( in_array( $kind, array( 'login', 'auth' ), true ) ) {
            // Show the saved default design while the preview keeps the buttons disabled.
            $safe_css .= <<<'CSS'
body[data-hmdia-shortcode-preview] .ui-wrap .ui-auth-method-button:disabled {
    background: var(--ui-card-bg, var(--ui-bg, #fff)) !important;
    border-color: var(--ui-border, #e2e8f0) !important;
    color: var(--ui-text, #0f172a) !important;
    cursor: default;
}
body[data-hmdia-shortcode-preview] .ui-wrap .ui-auth-method-button:disabled .ui-auth-method-icon {
    color: var(--ui-method-icon-color, #2c2c2b);
}
CSS;
        }
        $html = str_replace( '</head>', self::preview_asset_markup( 'style', $safe_css ) . self::preview_asset_markup( 'script', 'shortcode-preview-document' ) . '</head>', $html );
        wp_send_json_success( array( 'html' => $html ) );
    }

    public function preview_form() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to preview forms.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_form_preview' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'design', 'design_examples', 'device', 'hmdia_reg_edit_id', 'hmdia_contact_preview_id', 'nonce', 'prefix', 'settings', 'variant' ), array() );
        $design_examples = $this->design_preview_examples_requested();

        $prefix = isset( $_POST['prefix'] ) ? sanitize_key( wp_unslash( $_POST['prefix'] ) ) : '';
        $post_submission = 'post-submission' === $prefix && has_filter( 'hmdia_registration_post_submission_design_preview' );
        if ( ! $post_submission && ! in_array( $prefix, array( 'reg', 'login', 'contact', 'popup' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid form preview.', 'hmdia-login-registration' ) ), 400 );
        }
        $contact_form_id = 0;
        $contact_preview_id = HMDIA_Registration_Security::post_scalar( 'hmdia_contact_preview_id', 20 );
        if ( null !== $contact_preview_id ) {
            $contact_form_id = HMDIA_Registration_Contact_Form::parse_form_id( $contact_preview_id );
            if ( 'contact' !== $prefix || $contact_form_id <= 0 || ! isset( HMDIA_Registration_Contact_Form::form_choices()[ $contact_form_id ] ) ) {
                wp_send_json_error( array( 'message' => __( 'This contact form is unavailable for preview.', 'hmdia-login-registration' ) ), 404 );
            }
        }
        $popup_variant = isset( $_POST['variant'] ) ? sanitize_key( wp_unslash( $_POST['variant'] ) ) : 'login';
        if ( ! in_array( $popup_variant, array( 'registration', 'login' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid popup preview.', 'hmdia-login-registration' ) ), 400 );
        }

        $parsed = HMDIA_Registration_Security::post_serialized( 'settings' );
        HMDIA_Registration_Security::require_input_shape( $parsed, array(), array( 'sav', 'hmdia_preview' ) );
        $contact_draft = $design_examples && 'contact' === $prefix ? ( $parsed['hmdia_contact'] ?? array() ) : array();
        HMDIA_Registration_Security::require_input_shape( $contact_draft, array( 'title', 'subtitle', 'button', 'fields_present' ), array( 'fields' ) );
        foreach ( $contact_draft['fields'] ?? array() as $row ) {
            if ( ! is_array( $row ) ) {
                HMDIA_Registration_Security::reject_input();
            }
            HMDIA_Registration_Security::require_input_shape( $row, array_diff( array_keys( $row ), array( 'address_parts' ) ), array( 'address_parts' ) );
            if ( isset( $row['address_parts'] ) ) {
                HMDIA_Registration_Security::require_input_shape( $row['address_parts'], array_keys( $row['address_parts'] ) );
            }
        }
        $input = self::sanitize_settings_input( isset( $parsed['sav'] ) ? $parsed['sav'] : array() );
        $pending_passkey_enabled = null;
        if ( isset( $parsed['hmdia_preview'] ) ) {
            HMDIA_Registration_Security::require_input_shape( $parsed['hmdia_preview'], array( 'passkey_login_enabled' ), array() );
            if ( array_key_exists( 'passkey_login_enabled', $parsed['hmdia_preview'] ) ) {
                if ( ! in_array( $parsed['hmdia_preview']['passkey_login_enabled'], array( '0', '1' ), true ) ) { HMDIA_Registration_Security::reject_input(); }
                $pending_passkey_enabled = '1' === $parsed['hmdia_preview']['passkey_login_enabled'];
            }
        }

        // The Design Templates manager may preview unsaved presentation values
        // against the current form structure. This request-local override never
        // writes options and is cleared even if rendering throws.
        $has_design_override = false;
        $design = HMDIA_Registration_Security::post_json( 'design' );
        if ( is_array( $design ) && class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
            $has_design_override = HMDIA_Registration_Form_Design_Templates::set_preview_values( $design );
        }

        $preview_device = isset( $_POST['device'] ) && is_scalar( $_POST['device'] ) && 'mobile' === sanitize_key( (string) wp_unslash( $_POST['device'] ) ) ? 'mobile' : 'desktop'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        try {
            if ( $post_submission ) {
                $preview = apply_filters( 'hmdia_registration_post_submission_design_preview', array() );
                $html = '<!doctype html><html' . ( is_rtl() ? ' dir="rtl"' : '' ) . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
                $html .= self::preview_asset_markup( 'style', 'body{margin:0;padding:12px;font-family:system-ui,sans-serif;background:transparent}' );
                foreach ( $preview['styles'] ?? array() as $source ) {
                    $html .= self::preview_asset_markup( 'style', '', $source );
                }
                $html .= '</head><body>' . ( $preview['markup'] ?? '' ) . '</body></html>';
            } else {
                if ( 'reg' === $prefix ) {
                    $edit_id = HMDIA_Registration_Forms::posted_id();
                    if ( ! isset( HMDIA_Registration_Forms::choices()[ $edit_id ] ) ) {
                        wp_send_json_error( array( 'message' => HMDIA_Registration_Forms::unavailable()->get_error_message() ) );
                    }
                    HMDIA_Registration_Forms::activate( $edit_id );
                }
                $html = 'contact' === $prefix ? $this->contact_form_preview_document( $preview_device, $design_examples, $contact_form_id, false, $contact_draft ) : $this->form_preview_document( $prefix, $input, $pending_passkey_enabled, $popup_variant, $design_examples );
            }
        } finally {
            self::clear_preview_overrides();
            if ( $has_design_override ) {
                HMDIA_Registration_Form_Design_Templates::clear_preview_values();
            }
        }
        wp_send_json_success( array( 'html' => $html ) );
    }

    public function preview_account() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to preview the Account page.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_account_preview' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'design', 'design_examples', 'device', 'nonce', 'settings' ), array() );
        $design_examples = $this->design_preview_examples_requested();
        $parsed = HMDIA_Registration_Security::post_serialized( 'settings' );
        HMDIA_Registration_Security::require_input_shape( $parsed, array(), array( 'sav' ) );
        $input = self::sanitize_settings_input( isset( $parsed['sav'] ) ? $parsed['sav'] : array() );
        $device = isset( $_POST['device'] ) ? sanitize_key( wp_unslash( $_POST['device'] ) ) : 'desktop';

        // A template edit may be previewed against the current Account
        // structure without persisting either the template or Account data.
        $has_design_override = false;
        $design = HMDIA_Registration_Security::post_json( 'design' );
        if ( is_array( $design ) && class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
            $has_design_override = HMDIA_Registration_Form_Design_Templates::set_preview_values( $design );
        }
        try {
            $html = $this->account_preview_document( $input, $device, $design_examples );
        } finally {
            self::clear_preview_overrides();
            if ( $has_design_override ) {
                HMDIA_Registration_Form_Design_Templates::clear_preview_values();
            }
        }
        wp_send_json_success( array( 'html' => $html ) );
    }

    public function preview_email() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to preview emails.', 'hmdia-login-registration' ) ), 403 );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_email_preview' );
        if ( false === $hmdia_nonce_result ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'email_type', 'hmdia_contact_email_form', 'nonce', 'sav_test_email_body', 'sav_test_email_subject', 'sav_test_email_to' ), array( 'hmdia_contact_email', 'sav' ) );


        $type = isset( $_POST['email_type'] ) ? sanitize_key( wp_unslash( $_POST['email_type'] ) ) : '';
        $built_in_types = array( 'otp', 'registration_otp', 'login_link', 'registration_link', 'registration', 'login', 'reset', 'email_change_confirm', 'email_change_requested', 'email_change_completed', 'password_changed', 'password_changed_admin', 'approval_pending_user', 'approval_user', 'approval_rejected_user', 'account_deleted_user', 'admin_registration', 'approval_admin', 'account_deleted_admin', 'admin_login', 'security_alert', 'temporary_access', 'test', 'design_sample' );
        $registry_types = array();
        foreach ( $this->addon_email_sources() as $email_source ) {
            $registry_types = array_merge( $registry_types, array_keys( $email_source['templates'] ) );
        }
        $allowed_types = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) apply_filters( 'hmdia_email_preview_types', array_merge( $built_in_types, $registry_types ) ) ) ) ) );
        if ( ! in_array( $type, $allowed_types, true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid email template.', 'hmdia-login-registration' ) ), 400 );
        }

        $in = self::posted_settings();
        if ( 'design_sample' === $type ) {
            $subject = __( 'Design preview', 'hmdia-login-registration' );
            $body = '<p>' . esc_html__( 'This is a test preview. Use it to customize your email design.', 'hmdia-login-registration' ) . '</p>'
                . '<p><a class="sav-button" href="#hmdia-design-preview">' . esc_html__( 'Sample button', 'hmdia-login-registration' ) . '</a></p>'
                . '<div class="sav-code">{code}</div>';
        } elseif ( 'test' === $type ) {
            $subject = isset( $_POST['sav_test_email_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['sav_test_email_subject'] ) ) : __( 'Test email', 'hmdia-login-registration' );
            $body = isset( $_POST['sav_test_email_body'] ) ? wp_kses_post( wp_unslash( $_POST['sav_test_email_body'] ) ) : '<h2>Test email</h2><p>This is a test email from {site_name}.</p><p>If you received this message, your WordPress email delivery is working.</p>';
        } elseif ( in_array( $type, $built_in_types, true ) ) {
            $mail_id = HMDIA_Registration_Forms::parse_id( $in['form_mail_id'] ?? null );
            $scoped = HMDIA_Registration_Form_Emails::supports( $type ) && isset( HMDIA_Registration_Forms::choices()[ $mail_id ] );
            $prefix = $scoped && empty( $in['form_mail_default'] ) ? 'form_mail_' : '';
            $subject_key = $prefix . $type . '_subject';
            $body_key    = $prefix . $type . '_body';
            $subject     = isset( $in[ $subject_key ] ) ? sanitize_text_field( $in[ $subject_key ] ) : self::get( $subject_key );
            $body        = isset( $in[ $body_key ] ) ? wp_kses_post( $in[ $body_key ] ) : self::get( $body_key );
        } else {
            $external = apply_filters( 'hmdia_email_preview_template', null, $type, $this->email_preview_payload( $type ) );
            if ( ! is_array( $external ) || ! isset( $external['subject'], $external['body'] ) || ! is_string( $external['subject'] ) || ! is_string( $external['body'] ) ) {
                wp_send_json_error( array( 'message' => __( 'Email preview data is unavailable.', 'hmdia-login-registration' ) ), 400 );
            }
            $subject = sanitize_text_field( (string) $external['subject'] );
            $body    = wp_kses_post( (string) $external['body'] );
        }

        $overrides = $this->email_design_overrides_from_input( $in );

        if ( 'registration_link' === $type ) {
            $sample_verification_link = home_url( '/register/?hmdia_registration_verify=1&hmdia_registration_token=sample-secure-token' );
        } elseif ( 'email_change_confirm' === $type ) {
            $sample_verification_link = home_url( '/account/?hmdia_registration_email_change=1&hmdia_registration_token=sample-secure-token' );
        } else {
            $sample_verification_link = home_url( '/login/?hmdia_registration_login_verify=1&hmdia_registration_token=sample-secure-token' );
        }
        $sample_vars = array(
            'site_name'         => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
            'site_url'          => home_url( '/' ),
            'user_name'         => 'Alex Morgan',
            'email'             => 'test' === $type && isset( $_POST['sav_test_email_to'] ) && is_email( sanitize_email( wp_unslash( $_POST['sav_test_email_to'] ) ) ) ? sanitize_email( wp_unslash( $_POST['sav_test_email_to'] ) ) : 'alex@example.com',
            'old_email'         => 'alex@example.com',
            'new_email'         => 'alex.new@example.com',
            'first_name'        => 'Alex',
            'last_name'         => 'Morgan',
            'phone'             => '+1 555 010 2026',
            'code'              => '482913',
            'verification_link' => $sample_verification_link,
            'expires_minutes'   => isset( $in['otp_expiry'] ) ? min( 30, max( 2, absint( $in['otp_expiry'] ) ) ) : self::get( 'otp_expiry' ),
            'login_url'         => self::auth_page_url( 'login' ) ? self::auth_page_url( 'login' ) : wp_login_url(),
            'reset_url'         => home_url( '/reset-password/?key=sample-reset-key&login=alex' ),
            'access_link'       => home_url( '/?sav_temp_access_start=1#sav_temp_access=sample-secure-temporary-token' ),
            'expires_at'        => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), time() + HOUR_IN_SECONDS ),
            'usage_limit'       => __( 'The link can be used once.', 'hmdia-login-registration' ),
            'registration_fields' => HMDIA_Registration_Registration_Fields::registration_email_rows_html( array(
                array( 'label' => __( 'First name', 'hmdia-login-registration' ), 'html' => 'Alex' ),
                array( 'label' => __( 'Last name', 'hmdia-login-registration' ), 'html' => 'Morgan' ),
                array( 'label' => __( 'Country', 'hmdia-login-registration' ), 'html' => __( 'Canada', 'hmdia-login-registration' ) ),
            ) ),
            'user_id'           => '42',
            'roles'             => 'Subscriber',
            'deleted_by'        => 'Site Administrator',
            'ip'                => '203.0.113.42',
            'time'              => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
            'year'              => wp_date( 'Y' ),
        );
        $sample_vars = apply_filters( 'hmdia_email_preview_variables', $sample_vars, $type );
        $sample_vars = is_array( $sample_vars ) ? $sample_vars : array();

        if ( ! empty( $scoped ) ) {
            $previous_form = HMDIA_Registration_Forms::activate( $mail_id );
        }
        $preview = HMDIA_Registration_Mailer::render_preview( $subject, $body, $sample_vars, $overrides, $type );
        if ( ! empty( $scoped ) ) {
            HMDIA_Registration_Forms::activate( $previous_form );
        }
        wp_send_json_success( $preview );
    }

    /**
     * Settings that must stay local to a WordPress installation. These values are
     * deliberately excluded from both exports and imports so a portable settings
     * file can never expose credentials or overwrite site-specific state.
     */
    public static function portable_excluded_settings() {
        return array(
            'registration_restrictions',
            HMDIA_Registration_Forms::KEY,
            'license_key',
            'twilio_account_sid',
            'twilio_auth_token',
            'twilio_from_number',
            'recaptcha_site_key',
            'recaptcha_secret_key',
            'turnstile_site_key',
            'turnstile_secret_key',
            'login_page_id',
            'registration_page_id',
            'password_reset_page_id',
            'account_page_id',
            'redirect_after_registration_page_id',
            'redirect_after_login_page_id',
            'redirect_after_logout_page_id',
            'login_role_redirect_page_ids',
            'registration_role_redirect_page_ids',
            'redirect_wordpress_auth_to_hmdia',
            'wordpress_login_redirect_target',
            'woo_popup_pages',
            'woo_popup_login_redirect_page_id',
            'protected_page_ids',
            'admin_notify_email',
            'security_alert_email',
            'email_from_email',
            'uninstall_cleanup',
            'uninstall_pages',
        );
    }

    public static function portable_settings() {
        $settings = array_intersect_key( self::get_saved(), self::defaults() );
        foreach ( self::portable_excluded_settings() as $key ) {
            unset( $settings[ $key ] );
        }
        return $settings;
    }

    private static function valid_portable_import_value( $key, $value, $default ) {
        if ( ! is_array( $default ) ) {
            return is_scalar( $value );
        }
        if ( ! is_array( $value ) ) {
            return false;
        }

        if ( 'account_navigation_visibility' === $key ) {
            foreach ( $value as $token => $rule ) {
                if ( ! self::account_navigation_visibility_token( $token ) || ! is_array( $rule )
                    || ! in_array( $rule['visibility'] ?? '', array( 'all', 'roles' ), true )
                    || array_diff( array_keys( $rule ), array( 'visibility', 'roles' ) )
                    || ( isset( $rule['roles'] ) && ( ! is_array( $rule['roles'] ) || array_filter( $rule['roles'], 'is_string' ) !== $rule['roles'] ) ) ) {
                    return false;
                }
            }
            return true;
        }

        $flat_array_keys = array( 'two_factor_required_roles', 'woo_popup_pages', 'protected_page_ids', 'hide_admin_bar_roles', 'protected_page_roles', 'account_builtin_nav_order', 'account_navigation_order' );
        if ( in_array( $key, $flat_array_keys, true ) ) {
            foreach ( $value as $item ) {
                if ( ! is_scalar( $item ) ) {
                    return false;
                }
            }
            return true;
        }

        if ( in_array( $key, array( 'login_role_redirects', 'login_role_redirect_types', 'login_role_redirect_page_ids', 'registration_role_redirects', 'registration_role_redirect_types', 'registration_role_redirect_page_ids' ), true ) ) {
            foreach ( $value as $role => $url ) {
                if ( ! is_scalar( $role ) || ! is_scalar( $url ) ) {
                    return false;
                }
            }
            return true;
        }

        if ( 'reg_field_order' === $key ) {
            foreach ( $value as $item ) {
                if ( ! is_scalar( $item ) ) {
                    return false;
                }
            }
            return true;
        }

        if ( in_array( $key, array( 'reg_custom_fields', 'account_custom_nav_items', 'account_custom_buttons' ), true ) ) {
            foreach ( $value as $item ) {
                if ( ! is_array( $item ) ) {
                    return false;
                }
                foreach ( $item as $property => $property_value ) {
                    if ( 'reg_custom_fields' !== $key && 'roles' === $property ) {
                        if ( ! is_array( $property_value ) || array_filter( $property_value, 'is_string' ) !== $property_value ) {
                            return false;
                        }
                        continue;
                    }
                    if ( 'reg_custom_fields' === $key && 'address_parts' === (string) $property ) {
                        $address_keys = array( 'line1', 'line2', 'city', 'state', 'postal', 'country' );
                        if ( ! is_array( $property_value ) || array_diff( array_keys( $property_value ), $address_keys ) ) {
                            return false;
                        }
                        foreach ( $property_value as $part_visible ) {
                            if ( ! in_array( $part_visible, array( 0, '0', false, 1, '1', true ), true ) ) {
                                return false;
                            }
                        }
                        continue;
                    }
                    if ( is_array( $property_value ) ) {
                        if ( 'reg_custom_fields' !== $key || ! in_array( (string) $property, array( 'options', 'key_aliases' ), true ) ) {
                            return false;
                        }
                        foreach ( $property_value as $option ) {
                            if ( ! is_scalar( $option ) ) {
                                return false;
                            }
                        }
                    } elseif ( ! is_scalar( $property_value ) ) {
                        return false;
                    }
                }
            }
            return true;
        }

        return false;
    }

    public static function decode_import_settings( $raw ) {
        $payload = json_decode( (string) $raw, true, 32 );
        if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $payload ) ) {
            return new WP_Error( 'invalid_json', __( 'The settings file does not contain valid JSON.', 'hmdia-login-registration' ) );
        }
        if ( ! isset( $payload['format'] ) || 'hmdia-login-registration-settings' !== $payload['format'] || ! isset( $payload['settings'] ) || ! is_array( $payload['settings'] ) ) {
            return new WP_Error( 'invalid_format', __( 'This is not an HMDIA Login & Registration settings export.', 'hmdia-login-registration' ) );
        }
        $schema_version = isset( $payload['schema_version'] ) ? absint( $payload['schema_version'] ) : 0;
        if ( 1 !== $schema_version ) {
            return new WP_Error( 'unsupported_version', __( 'This settings export uses an unsupported format version.', 'hmdia-login-registration' ) );
        }

        $defaults  = self::defaults();
        $excluded  = array_fill_keys( self::portable_excluded_settings(), true );
        $portable  = array();
        foreach ( $payload['settings'] as $key => $value ) {
            $key = sanitize_key( (string) $key );
            if ( ! array_key_exists( $key, $defaults ) || isset( $excluded[ $key ] ) ) {
                continue;
            }
            if ( ! self::valid_portable_import_value( $key, $value, $defaults[ $key ] ) ) {
                return new WP_Error( 'invalid_settings', __( 'The settings export contains an invalid value.', 'hmdia-login-registration' ) );
            }
            $portable[ $key ] = $value;
        }
        if ( empty( $portable ) ) {
            return new WP_Error( 'empty_settings', __( 'The settings export does not contain supported settings.', 'hmdia-login-registration' ) );
        }

        // Start from the saved configuration so excluded values remain untouched.
        // Secret fields that have dedicated preserve-on-absence logic stay absent
        // here, preventing an encrypted Twilio token from being encrypted twice.
        if ( ! array_key_exists( 'two_factor_no_enrollment_deadline', $portable ) && ( array_key_exists( 'two_factor_grace_enabled', $portable ) || array_key_exists( 'two_factor_grace_days', $portable ) ) ) {
            $portable['two_factor_no_enrollment_deadline'] = 0;
        }
        $prepared = array_replace( self::get_saved(), self::inherit_email_card_border_widths( $portable ) );
        foreach ( array( 'twilio_auth_token', 'recaptcha_site_key', 'recaptcha_secret_key', 'turnstile_site_key', 'turnstile_secret_key' ) as $secret_key ) {
            unset( $prepared[ $secret_key ] );
        }
        // Optional add-on data is validated before the import can mutate settings.
        return apply_filters( 'hmdia_registration_import_extensions', $prepared, $payload );
    }


    private function reset_section( $section ) {
        if ( class_exists( 'HMDIA_Registration_Form_Design_Templates' ) && in_array( $section, array( 'forms', 'account', 'all' ), true ) ) {
            $design_backup = HMDIA_Registration_Form_Design_Templates::preserve_before_reset( $section );
            if ( is_wp_error( $design_backup ) ) {
                $this->form_design_save_error( $design_backup );
            }
        }
        $defaults = self::defaults();
        $stored_settings = (array) get_option( 'hmdia_registration_settings', array() );
        $legacy_activity_retention = array_key_exists( 'activity_retention_days', $stored_settings )
            ? absint( $stored_settings['activity_retention_days'] )
            : absint( $defaults['activity_retention_days'] );
        if ( ! in_array( $legacy_activity_retention, array( 0, 7, 30, 90, 180, 365 ), true ) ) {
            $legacy_activity_retention = absint( $defaults['activity_retention_days'] );
        }
        $legacy_activity_logging = array_key_exists( 'activity_logging_enabled', $stored_settings )
            ? ( ! empty( $stored_settings['activity_logging_enabled'] ) ? 1 : 0 )
            : ( $legacy_activity_retention > 0 ? 1 : 0 );

        // Sign-in Activity is now owned by Traffic & IP Security. Retain the
        // legacy compatibility keys exactly so a Core reset cannot change the
        // migrated policy or erase the fallback needed by mixed-version sites.
        $defaults['activity_retention_days']  = $legacy_activity_retention;
        $defaults['activity_logging_enabled'] = $legacy_activity_logging;
        if ( 'all' === $section ) {
            // A license activation should only be released through the explicit
            // Deactivate action so the license server can free the site's activation slot.
            // Resetting plugin settings therefore preserves the currently entered key.
            $current = self::get();
            if ( isset( $current['license_key'] ) ) {
                $defaults['license_key'] = $current['license_key'];
            }
            $this->validate_two_factor_method_changes( $defaults, wp_parse_args( $stored_settings, self::defaults() ) );
            update_option( 'hmdia_registration_settings', $defaults );
            $this->check_two_factor_method_write();
            self::sync_uninstall_cleanup_preference( ! empty( $defaults['uninstall_cleanup'] ), ! empty( $defaults['uninstall_pages'] ) );
            do_action( 'hmdia_settings_section_reset', $section );
            return;
        }

        $current = self::get();
        $current['activity_retention_days']  = $legacy_activity_retention;
        $current['activity_logging_enabled'] = $legacy_activity_logging;
        $keys = array();
        if ( 'general' === $section ) {
            $keys = array(
                'registration_verification','registration_verification_link','registration_verification_sms','login_verification','login_verification_link','passwordless_enabled','passwordless_method','primary_authentication','signin_password_enabled','signin_email_code_enabled','signin_email_code_free_configured','signin_magic_link_free_configured','signin_magic_link_enabled','signin_sms_enabled','default_signin_method','login_alternate_methods_display','login_alternate_methods_label','login_alternate_methods_per_row','registration_method','registration_verification_method',
                'two_factor_enabled','two_factor_totp_enabled','two_factor_passkey_enabled','two_factor_sms_enabled','two_factor_email_enabled','two_factor_required_roles','two_factor_grace_enabled','two_factor_grace_days','two_factor_no_enrollment_deadline','passkey_passwordless_enabled',
                'twilio_account_sid','twilio_auth_token','twilio_from_number',
                'registration_role',
                'admin_notify_email','login_page_id','registration_page_id','password_reset_page_id','account_page_id',
                'redirect_after_registration','redirect_after_registration_type','redirect_after_registration_page_id',
                'redirect_after_login','redirect_after_login_type','redirect_after_login_page_id',
                'redirect_after_logout','redirect_after_logout_type','redirect_after_logout_page_id',
                'registration_role_redirects_enabled','registration_role_redirects','registration_role_redirect_types','registration_role_redirect_page_ids',
                'login_role_redirects_enabled','login_role_redirects','login_role_redirect_types','login_role_redirect_page_ids',
                'otp_length','otp_expiry','otp_attempts','otp_resend_seconds',
                'verification_email_destination_short','verification_email_destination_hour','verification_email_ip_hour',
                'redirect_wordpress_auth_to_hmdia','wordpress_login_redirect_target',
                'captcha_provider','captcha_registration','captcha_login','captcha_reset','captcha_popup','captcha_wp_registration','captcha_wp_login','captcha_wp_reset','captcha_woo_registration','captcha_woo_login','captcha_woo_reset',
                'recaptcha_site_key','recaptcha_secret_key','recaptcha_v3_score','turnstile_site_key','turnstile_secret_key',
                'security_alert_enabled','security_alert_email','security_alert_max_attempts','security_alert_period_minutes',
                'online_status_tracking_interval',
                'registration_restrictions',
                'registration_access_mode',
                'password_policy_enabled','password_policy_preset','password_policy_min_length','password_policy_require_uppercase','password_policy_require_lowercase','password_policy_require_number','password_policy_require_special','password_policy_block_repeated',
                'admin_session_duration','admin_session_unit','user_session_duration','user_session_unit','session_expiry_warning_enabled','session_expiry_warning_seconds','hide_admin_bar_roles',
                'protected_page_ids','protected_page_access_mode','protected_page_roles','protected_page_unauthorized_action','protected_page_return_after_login','protected_page_message',
            );
        } elseif ( 'forms' === $section ) {
            foreach ( array_keys( $defaults ) as $key ) {
                if ( 0 === strpos( $key, 'reg_' ) || 0 === strpos( $key, 'login_' ) && ! in_array( $key, array( 'login_verification', 'login_verification_link', 'login_subject', 'login_body', 'login_link_subject', 'login_link_body', 'login_alternate_methods_display', 'login_alternate_methods_label', 'login_alternate_methods_per_row' ), true ) ) {
                    $keys[] = $key;
                }
            }
            $keys = array_merge( $keys, array( 'auth_default_tab','auth_login_tab_label','auth_registration_tab_label','woo_popup_form_mode','woo_popup_default_tab','woo_popup_enabled','woo_popup_pages','woo_popup_background','woo_popup_background_opacity','woo_popup_blur','woo_popup_force_open','woo_popup_login_redirect_type','woo_popup_login_redirect_page_id','woo_popup_login_redirect_url','woo_popup_button_enabled','woo_popup_button_label','woo_popup_button_url','woo_popup_button_background','woo_popup_button_font_size','woo_popup_button_font_weight','woo_popup_button_color','woo_popup_button_border_width','woo_popup_button_border_color','woo_popup_button_radius','woo_popup_button_padding','woo_popup_button_margin_top','woo_popup_button_margin_right','woo_popup_button_margin_bottom','woo_popup_button_margin_left' ) );
        } elseif ( 'account' === $section ) {
            foreach ( array_keys( $defaults ) as $key ) {
                if ( 0 === strpos( $key, 'account_' ) && ! in_array( $key, array( 'account_page_id', 'account_custom_css' ), true ) ) {
                    $keys[] = $key;
                }
            }

        } elseif ( 'emails' === $section ) {
            foreach ( array_keys( $defaults ) as $key ) {
                if ( 0 === strpos( $key, 'email_' ) || preg_match( '/^(otp|registration_otp|login_link|registration_link|registration|login|reset|admin_registration|admin_login|password_changed_admin|temporary_access)_(subject|body)$/', $key ) ) {
                    $keys[] = $key;
                }
            }
        }

        foreach ( array_unique( $keys ) as $key ) {
            if ( array_key_exists( $key, $defaults ) ) {
                $current[ $key ] = $defaults[ $key ];
            }
        }
        $current = self::connect_auth_page_urls( $current );
        $this->validate_two_factor_method_changes( $current, wp_parse_args( $stored_settings, self::defaults() ) );
        update_option( 'hmdia_registration_settings', $current );
        $this->check_two_factor_method_write();
        do_action( 'hmdia_settings_section_reset', $section );
    }

    private function redirect_back( $tab, $arg = 'updated', $value = '1' ) {
        if ( 'license' === $tab ) {
            $tab = 'addons';
        } elseif ( 'account' === $tab ) {
            $tab = 'forms';
        }
        $legacy_tools_tabs = array( 'shortcodes', 'css' );
        if ( in_array( $tab, $legacy_tools_tabs, true ) ) {
            $tab = 'tools';
        }
        $allowed_tabs = array( 'general', 'forms', 'emails', 'users', 'tools', 'addons' );
        $tab = in_array( $tab, $allowed_tabs, true ) ? $tab : 'general';
        $allowed_args = array( 'updated', 'reset', 'imported', 'import_error', 'validation_error' );
        $arg = in_array( $arg, $allowed_args, true ) ? $arg : 'updated';
        $value = sanitize_key( (string) $value );

        // The main Settings form saves through admin-ajax so the administrator
        // stays on the current tab, scroll position, and open settings section.
        // Keep the historical redirect path as a no-JavaScript fallback and for
        // utility forms that still intentionally submit as normal page requests.
        if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
            $validation_messages = array(
                'two_factor_method'       => __( 'Two-factor authentication was not saved. Enable at least one method before saving.', 'hmdia-login-registration' ),
                'two_factor_requirements' => __( 'Two-factor authentication was not saved. Select at least one role or choose “Optional for everyone”.', 'hmdia-login-registration' ),
                'wordpress_login_destination' => __( 'The WordPress login redirect could not be enabled. Make sure the login destination is published.', 'hmdia-login-registration' ),
                'wordpress_login_account' => __( 'The WordPress login redirect could not be enabled. Choose a public login destination other than the private HMDIA Account page.', 'hmdia-login-registration' ),
                'auth_page_login' => __( 'Page Setup was not saved. The selected Login page contains a different HMDIA form. Choose a page containing [hmdia_login].', 'hmdia-login-registration' ),
                'auth_page_register' => __( 'Page Setup was not saved. The selected Registration page contains a different HMDIA form. Choose a page containing [hmdia_register].', 'hmdia-login-registration' ),
                'auth_page_password_reset' => __( 'Page Setup was not saved. The selected Password reset page contains a different HMDIA form. Choose a page containing [hmdia_reset_password].', 'hmdia-login-registration' ),
                'auth_page_account' => __( 'Page Setup was not saved. The selected Account page contains a different HMDIA form. Choose a page containing [hmdia_account].', 'hmdia-login-registration' ),
                'protected_page_roles' => __( 'Access Control was not saved. Select at least one allowed role, or choose “Any logged-in user”.', 'hmdia-login-registration' ),
                'reg_terms_url_required' => __( 'Forms settings were not saved. Select a Terms page while “Show accept terms” is enabled.', 'hmdia-login-registration' ),
                'reg_login_url_required' => __( 'Forms settings were not saved. Select a Login page while “Already have an account?” is enabled.', 'hmdia-login-registration' ),
                'login_register_url_required' => __( 'Forms settings were not saved. Select a Registration page while “Don’t have an account?” is enabled.', 'hmdia-login-registration' ),
                'form_destination_unavailable' => __( 'Forms settings were not saved. Reload the settings and select a published page.', 'hmdia-login-registration' ),
            );
            $import_messages = array(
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

            if ( 'validation_error' === $arg ) {
                wp_send_json_error(
                    array(
                        'code'    => $value,
                        'message' => isset( $validation_messages[ $value ] ) ? $validation_messages[ $value ] : __( 'The settings could not be saved. Review the highlighted fields and try again.', 'hmdia-login-registration' ),
                        'tab'     => $tab,
                    )
                );
            }
            if ( 'import_error' === $arg ) {
                wp_send_json_error(
                    array(
                        'code'    => $value,
                        'message' => isset( $import_messages[ $value ] ) ? $import_messages[ $value ] : __( 'The settings file could not be imported.', 'hmdia-login-registration' ),
                        'tab'     => $tab,
                    )
                );
            }

            $success_message = 'imported' === $arg
                ? __( 'Settings imported successfully. Site-specific and sensitive data was preserved.', 'hmdia-login-registration' )
                : ( 'reset' === $arg ? __( 'Settings reset to defaults.', 'hmdia-login-registration' ) : __( 'Settings saved.', 'hmdia-login-registration' ) );
            $response = array(
                    'status'  => $arg,
                    'message' => $success_message,
                    'tab'     => $tab,
                );
            if ( 'updated' === $arg ) {
                $editor_id = HMDIA_Registration_Forms::posted_id();
                $response['registration_revision'] = HMDIA_Registration_Forms::record( $editor_id )['revision'] ?? 0;
                $response['registration_name'] = HMDIA_Registration_Forms::choices()[ $editor_id ] ?? '';
            }
            if ( class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
                $design_result = HMDIA_Registration_Form_Design_Templates::last_save_result();
                if ( is_array( $design_result ) && isset( $design_result['state'] ) ) {
                    $response['design_state'] = $design_result['state'];
                }
            }
            wp_send_json_success( $response );
        }

        $account_return = 'forms' === $tab ? HMDIA_Registration_Security::post_scalar( 'hmdia_account_return', 64 ) : '';
        if ( ! is_string( $account_return ) || ( ! in_array( $account_return, array( 'general', 'navigation' ), true ) && ! isset( $this->account_addon_sections()[ $account_return ] ) ) ) {
            $account_return = '';
        }
        $query = array( 'page' => 'hmdia-registration-settings', $arg => $value ? $value : '1' );
        if ( 'emails' === $tab ) {
            $mail_id = HMDIA_Registration_Forms::parse_id( self::posted_settings()['form_mail_id'] ?? null );
            if ( isset( HMDIA_Registration_Forms::choices()[ $mail_id ] ) ) {
                $query['hmdia_registration_email_form'] = $mail_id;
            }
        }
        if ( 'emails' === $tab && class_exists( 'HMDIA_Registration_Contact_Emails' ) ) {
            $email_form_id = HMDIA_Registration_Contact_Emails::selected_form_id( true );
            if ( null !== $email_form_id && null !== HMDIA_Registration_Security::post_scalar( HMDIA_Registration_Contact_Emails::FORM_PARAM, 20 ) ) {
                $query[ HMDIA_Registration_Contact_Emails::FORM_PARAM ] = $email_form_id;
            }
        } elseif ( 'forms' === $tab && '' === $account_return ) {
            if ( HMDIA_Registration_Forms::posted_id() > 0 ) {
                $query['hmdia_reg_form'] = HMDIA_Registration_Forms::posted_id();
            }
            $edit_id = HMDIA_Registration_Security::post_scalar( 'hmdia_contact_edit_id', 20 );
            if ( $edit_id && isset( HMDIA_Registration_Contact_Form::form_choices()[ $edit_id ] ) ) {
                $query['hmdia_contact_form'] = $edit_id;
            }
        }
        $url = add_query_arg( $query, admin_url( 'admin.php' ) );
        $fragment = $tab;
        if ( '' !== $account_return ) {
            $fragment = 'account/' . $account_return;
        } elseif ( 'forms' === $tab && 'updated' === $arg ) {
            $design_return = HMDIA_Registration_Security::post_scalar( 'hmdia_design_return', 64 );
            if ( is_string( $design_return ) && preg_match( '/\A[a-z0-9][a-z0-9_-]{0,63}\z/D', $design_return ) ) {
                $fragment = 'forms-design/' . $design_return;
            }
        }
        wp_safe_redirect( $url . '#' . $fragment );
        exit;
    }

    /** Restore oversized AJAX requests before the existing settings schemas run. */
    private function restore_ajax_settings_payload() {
        if ( ! wp_doing_ajax() || ! isset( $_POST['hmdia_settings_payload'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- save() verifies the nonce and capability before calling this helper.
            return;
        }

        $fields = HMDIA_Registration_Security::post_serialized( 'hmdia_settings_payload', 6 * MB_IN_BYTES );
        $reserved = array( 'action', '_wpnonce', '_ajax_nonce', 'nonce', 'hmdia_settings_payload' );
        if ( ! $fields || array_intersect( $reserved, array_keys( $fields ) ) || array_intersect_key( $fields, $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compare names after authorization, before the owning settings schemas validate the values.
            HMDIA_Registration_Security::reject_input();
        }

        // Core and the add-ons read the same slashed shape WordPress supplies
        // for ordinary requests. Uploaded files retain their native transport.
        $fields = wp_slash( $fields );
        unset( $_POST['hmdia_settings_payload'], $_REQUEST['hmdia_settings_payload'] );
        $_POST += $fields;
        $_REQUEST = array_replace( $_REQUEST, $fields );
    }

    private static function resolve_two_factor_enrollment_period( array $input, array $current, $importing, $starting_enforcement ) {
        $period = array_intersect_key( $starting_enforcement ? self::defaults() : $current, array(
            'two_factor_grace_enabled'          => true,
            'two_factor_grace_days'             => true,
            'two_factor_no_enrollment_deadline' => true,
        ) );
        if ( $importing || isset( $input['two_factor_grace_days'] ) || isset( $input['two_factor_grace_enabled'] ) ) {
            $no_deadline = $importing && ! empty( $input['two_factor_no_enrollment_deadline'] );
            $period['two_factor_grace_enabled'] = ( $no_deadline || ! empty( $input['two_factor_grace_enabled'] ) ) ? 1 : 0;
            $period['two_factor_grace_days'] = isset( $input['two_factor_grace_days'] ) ? min( 30, max( 1, absint( $input['two_factor_grace_days'] ) ) ) : 30;
            $period['two_factor_no_enrollment_deadline'] = $no_deadline ? 1 : 0;
            return $period;
        }

        $selection = isset( $input['two_factor_enrollment_period'] ) ? (string) $input['two_factor_enrollment_period'] : '';
        if ( ctype_digit( $selection ) ) {
            $days = (int) $selection;
            $is_saved_period = ! empty( $period['two_factor_grace_enabled'] ) && empty( $period['two_factor_no_enrollment_deadline'] ) && $days === min( 30, max( 1, absint( $period['two_factor_grace_days'] ) ) );
            if ( 0 === $days || in_array( $days, self::TWO_FACTOR_GRACE_OPTIONS, true ) || $is_saved_period ) {
                $period['two_factor_grace_enabled'] = $days > 0 ? 1 : 0;
                $period['two_factor_grace_days'] = $days > 0 ? $days : $period['two_factor_grace_days'];
                $period['two_factor_no_enrollment_deadline'] = 0;
            }
        }
        return $period;
    }

    public function save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'hmdia-login-registration' ) );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_save_settings' );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        $this->restore_ajax_settings_payload();

        // The main form brackets its controls so a truncated request cannot
        // proceed to settings writes. Standalone utility forms have neither marker.
        $form_start = HMDIA_Registration_Security::post_scalar( 'hmdia_settings_begin', 1 );
        $form_end = HMDIA_Registration_Security::post_scalar( 'hmdia_settings_end', 1 );
        if ( ( null !== $form_start || null !== $form_end ) && ( '1' !== $form_start || '1' !== $form_end ) ) {
            $this->general_addon_save_error( new WP_Error( 'hmdia_settings_incomplete', __( 'The settings request was incomplete. No settings were changed. Reload the page and try again.', 'hmdia-login-registration' ) ) );
        }

        if ( is_callable( array( 'HMDIA_Registration_Two_Factor_Policy', 'clear_last_error' ) ) ) {
            HMDIA_Registration_Two_Factor_Policy::clear_last_error();
        }

        HMDIA_Registration_Security::require_post_shape( array( '_wpnonce', 'hmdia_reg_edit_id', 'hmdia_account_return', 'hmdia_contact_edit_id', 'hmdia_contact_form_revision', 'hmdia_contact_email_form', 'hmdia_design_return', 'hmdia_form_design_payload', 'nonce', 'sav_active_tab', 'sav_create_default_pages', 'sav_import_settings', 'sav_reset_section' ), array( 'hmdia_contact', 'hmdia_contact_email', 'hmdia_form_destination_original', 'hmdia_general_addons', 'hmdia_pro_form_flows', 'sav', 'sav_default_pages' ) );

        // Reject malformed design JSON before any settings or proxy option is changed.
        HMDIA_Registration_Security::post_json( 'hmdia_form_design_payload', 524288, 32 );

        // Enrollment and settings commits share one site policy lock. Acquire it
        // before reading existing settings or running any add-on save callback.
        if ( ! $this->two_factor_save_under_lock && is_callable( array( 'HMDIA_Registration_Two_Factor_Policy', 'with_policy_lock' ) ) ) {
            $result = HMDIA_Registration_Two_Factor_Policy::with_policy_lock( function () {
                $this->two_factor_save_under_lock = true;
                try { return $this->save(); }
                finally { $this->two_factor_save_under_lock = false; }
            } );
            if ( is_wp_error( $result ) ) { $this->general_addon_save_error( $result ); }
            return;
        }

        // Extensions validate their own settings before any settings mutation.
        $extension_error = apply_filters( 'hmdia_registration_settings_extension_error', null );
        if ( is_wp_error( $extension_error ) ) { $this->general_addon_save_error( $extension_error ); }

        $active_tab = isset( $_POST['sav_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['sav_active_tab'] ) ) : 'general';
        $contact_email_update = array();
        if ( null !== HMDIA_Registration_Security::post_array( 'hmdia_contact_email' ) ) {
            if ( ! class_exists( 'HMDIA_Registration_Contact_Emails' ) ) {
                $this->general_addon_save_error( new WP_Error( 'hmdia_contact_email_form', __( 'This contact form is unavailable. Reload the page before editing its emails.', 'hmdia-login-registration' ) ) );
            }
            $contact_email_update = HMDIA_Registration_Contact_Emails::prepare_update();
            if ( is_wp_error( $contact_email_update ) ) {
                $this->general_addon_save_error( $contact_email_update );
            }
        }
        $importing = ! empty( $_POST['sav_import_settings'] );
        $imported_input = null;
        if ( $importing ) {
            $imported_input = HMDIA_Registration_Import_Export::parse_import();
            if ( is_wp_error( $imported_input ) ) {
                $this->redirect_back( 'tools', 'import_error', $imported_input->get_error_code() );
            }
            $imported_input = apply_filters( 'hmdia_import_settings_payload', $imported_input );
            if ( is_wp_error( $imported_input ) ) {
                $this->redirect_back( 'tools', 'import_error', $imported_input->get_error_code() );
            }
            if ( ! is_array( $imported_input ) ) {
                $this->redirect_back( 'tools', 'import_error', 'invalid_settings' );
            }
            $active_tab = 'tools';
        }
        if ( ! empty( $_POST['sav_reset_section'] ) ) {
            $section = sanitize_key( wp_unslash( $_POST['sav_reset_section'] ) );
            if ( in_array( $section, array( 'general', 'forms', 'account', 'emails', 'css', 'all' ), true ) ) {
                $this->reset_section( $section );
                if ( class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
                    $design_result = HMDIA_Registration_Form_Design_Templates::last_save_result();
                    if ( is_wp_error( $design_result ) ) {
                        $this->form_design_save_error( $design_result );
                    }
                }
            }
            $this->redirect_back( $active_tab, 'reset' );
        }

        if ( ! empty( $_POST['sav_create_default_pages'] ) ) {
            $selected_pages = isset( $_POST['sav_default_pages'] ) && is_array( $_POST['sav_default_pages'] )
                ? array_map( 'sanitize_key', wp_unslash( $_POST['sav_default_pages'] ) )
                : array();
            $page_status = 'publish' === sanitize_key( wp_unslash( $_POST['sav_create_default_pages'] ) ) ? 'publish' : 'draft';
            $result = $this->create_default_auth_pages( $selected_pages, $page_status );
            $url = add_query_arg(
                array(
                    'page'            => 'hmdia-registration-settings',
                    'pages_created'   => absint( $result['created'] ),
                    'pages_existing'  => absint( $result['existing'] ),
                    'pages_failed'    => absint( $result['failed'] ),
                    'pages_selected'  => absint( count( $selected_pages ) ),
                    'pages_status'    => $result['status'],
                ),
                admin_url( 'admin.php' )
            );
            wp_safe_redirect( $url . '#general' );
            exit;
        }

        if ( class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
            $design_validation = HMDIA_Registration_Form_Design_Templates::validate_posted_state();
            if ( is_wp_error( $design_validation ) ) {
                $this->form_design_save_error( $design_validation );
            }
        }

        $general_addon_values = $this->validate_general_addons();
        if ( is_wp_error( $general_addon_values ) ) {
            $this->general_addon_save_error( $general_addon_values );
        }
        $pending_passkey_enabled = isset( $general_addon_values['passkey_login'] ) && array_key_exists( 'enabled', $general_addon_values['passkey_login'] )
            ? (bool) $general_addon_values['passkey_login']['enabled'] : null;
        $passkey_default_available = self::primary_passkey_available_for_default( $pending_passkey_enabled );

        $in = $importing
            ? self::sanitize_settings_input( $imported_input )
            : ( self::posted_settings() );
        $two_factor_policy = '';
        if ( ! $importing && isset( $in['two_factor_policy'] ) ) {
            $two_factor_policy = $in['two_factor_policy'];
            if ( ! in_array( $two_factor_policy, array( 'optional', 'required' ), true ) ) {
                HMDIA_Registration_Security::reject_input();
            }
            unset( $in['two_factor_policy'] );
        }
        $original_form_destinations = $importing ? array() : ( HMDIA_Registration_Security::post_array( 'hmdia_form_destination_original' ) ?? array() );
        HMDIA_Registration_Security::require_input_shape( $original_form_destinations, self::FORM_DESTINATION_FIELDS );
        unset( $in['custom_css'], $in['account_custom_css'], $in['license_key'] );
        $d  = self::defaults();
        $stored = (array) get_option( 'hmdia_registration_settings', array() );
        $current = wp_parse_args( $stored, $d );
        if ( ! $importing ) {
            $current = HMDIA_Registration_Forms::overlay( $current, HMDIA_Registration_Forms::posted_id() );
        }
        $stored_email_borders = self::inherit_email_card_border_widths( $stored );
        $in = self::inherit_email_card_border_widths( $in );
        if ( isset( $in['reg_custom_fields'] ) ) {
            $stored_fields = HMDIA_Registration_Registration_Fields::sanitize_definitions( $current['reg_custom_fields'] );
            $registration_fields = HMDIA_Registration_Field_Keys::resolve(
                $in['reg_custom_fields'],
                $stored_fields,
                'registration',
                $importing
            );
            if ( ! is_wp_error( $registration_fields ) ) {
                $registration_fields = HMDIA_Registration_Field_Storage::bind( $registration_fields, $stored_fields, $importing );
            }
            if ( is_wp_error( $registration_fields ) ) {
                $this->general_addon_save_error( $registration_fields );
            }
            $in['reg_custom_fields'] = $registration_fields;
        }
        $save_email_migrations = array(
            'email_registration_active'       => array( 'legacy' => 'user_registration_email', 'default' => 1 ),
            'email_login_active'              => array( 'legacy' => 'user_login_email', 'default' => 0 ),
            'email_admin_registration_active' => array( 'legacy' => 'admin_registration_notify', 'default' => 1 ),
            'email_admin_login_active'        => array( 'legacy' => 'admin_login_notify', 'default' => 1 ),
        );
        foreach ( $save_email_migrations as $new_key => $migration ) {
            if ( ! array_key_exists( $new_key, $stored ) ) {
                $current[ $new_key ] = array_key_exists( $migration['legacy'], $stored )
                    ? ( ! empty( $stored[ $migration['legacy'] ] ) ? 1 : 0 )
                    : $migration['default'];
            }
        }
        $out = $d;
        // License activation owns this value. Preserve it even if an older form sent a key.
        $out['license_key'] = $current['license_key'];

        $checks = array(
            'registration_verification','registration_verification_link','registration_verification_sms','login_verification','login_verification_link','passwordless_enabled',
            'signin_password_enabled','signin_email_code_enabled','signin_magic_link_enabled','signin_sms_enabled',
            'two_factor_enabled','two_factor_totp_enabled','two_factor_passkey_enabled','two_factor_sms_enabled','two_factor_email_enabled','passkey_passwordless_enabled','uninstall_cleanup','uninstall_pages',
            'woo_popup_enabled','woo_popup_force_open','woo_popup_button_enabled',
            'email_registration_active','email_login_active','email_reset_active','email_admin_registration_active','email_admin_login_active','email_change_confirm_active','email_change_requested_active','email_change_completed_active','email_password_changed_active','email_account_deleted_user_active','email_account_deleted_admin_active',
            'registration_role_redirects_enabled','login_role_redirects_enabled','redirect_wordpress_auth_to_hmdia','protected_page_return_after_login','honeypot_enabled','captcha_registration','captcha_login','captcha_reset','captcha_popup','captcha_contact','captcha_wp_registration','captcha_wp_login','captcha_wp_reset','captcha_woo_registration','captcha_woo_login','captcha_woo_reset','security_alert_enabled','session_expiry_warning_enabled','password_policy_enabled','password_policy_require_uppercase','password_policy_require_lowercase','password_policy_require_number','password_policy_require_special','password_policy_block_repeated','email_logo_enabled','email_footer_enabled','email_preview_shadow',
            'reg_shadow','reg_show_labels','reg_show_placeholders','reg_show_username','reg_show_first_name','reg_show_last_name','reg_show_phone','reg_show_email','reg_show_password','reg_show_password_confirm','reg_required_icon_first_name','reg_required_icon_last_name','reg_required_icon_phone','reg_show_login_prompt','reg_terms_enabled',
            'account_show_profile','account_show_password','account_show_security','account_show_sessions','account_show_logout','account_show_headings',
            'login_shadow','login_show_labels','login_show_placeholders','login_show_password','login_show_password_confirm','login_show_register_prompt','login_show_lost_password','login_show_remember_me',
        );
        $woo_available = class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' ) || function_exists( 'WC' );
        foreach ( $checks as $key ) {
            if ( ! $woo_available && in_array( $key, array( 'captcha_woo_registration', 'captcha_woo_login', 'captcha_woo_reset' ), true ) ) {
                $out[ $key ] = ! empty( $current[ $key ] ) ? 1 : 0;
                continue;
            }
            // Browser checkboxes communicate Off by omitting their key, while
            // imports carry explicit scalar 0/1 values. Preserve both contracts.
            $out[ $key ] = $importing ? ( ! empty( $in[ $key ] ) ? 1 : 0 ) : ( isset( $in[ $key ] ) ? 1 : 0 );
        }
        $out['reg_show_password_strength'] = ! empty( $current['reg_show_password_strength'] ) ? 1 : 0;
        if ( $importing && array_key_exists( 'reg_show_password_strength', $in ) ) {
            $out['reg_show_password_strength'] = ! empty( $in['reg_show_password_strength'] ) ? 1 : 0;
        } elseif ( ! $importing && ! empty( $in['reg_show_password_strength_present'] ) ) {
            $out['reg_show_password_strength'] = isset( $in['reg_show_password_strength'] ) ? 1 : 0;
        }

        $out['account_allow_email_change'] = ! empty( $current['account_allow_email_change'] ) ? 1 : 0;
        $email_change_preference_submitted = $importing
            ? array_key_exists( 'account_allow_email_change', $in )
            : '1' === ( $in['account_allow_email_change_present'] ?? '' );
        if ( $email_change_preference_submitted ) {
            $out['account_allow_email_change'] = in_array( $in['account_allow_email_change'] ?? 0, array( 1, '1', true ), true ) ? 1 : 0;
        }

        // Preserve the password change requirement in existing settings and imports.
        $out['account_require_current_password'] = ! empty( $current['account_require_current_password'] ) ? 1 : 0;
        if ( $importing && array_key_exists( 'account_require_current_password', $in ) ) {
            $out['account_require_current_password'] = ! empty( $in['account_require_current_password'] ) ? 1 : 0;
        } elseif ( ! $importing && ! empty( $in['account_require_current_password_present'] ) ) {
            $out['account_require_current_password'] = isset( $in['account_require_current_password'] ) ? 1 : 0;
        }

        // Keep the administrator notice preference when an older form or import omits the switch.
        $out['email_password_changed_admin_active'] = ! empty( $current['email_password_changed_admin_active'] ) ? 1 : 0;
        if ( $importing && array_key_exists( 'email_password_changed_admin_active', $in ) ) {
            $out['email_password_changed_admin_active'] = ! empty( $in['email_password_changed_admin_active'] ) ? 1 : 0;
        } elseif ( ! $importing && ! empty( $in['email_password_changed_admin_active_present'] ) ) {
            $out['email_password_changed_admin_active'] = isset( $in['email_password_changed_admin_active'] ) ? 1 : 0;
        }

        // Logo and Footer live late in the source-aware Email designer. A
        // malformed/truncated request must never silently switch either one
        // off; explicit presence markers distinguish a real unchecked toggle.
        foreach ( array( 'email_logo_enabled', 'email_footer_enabled' ) as $email_section_toggle ) {
            if ( ! $importing && empty( $in[ $email_section_toggle . '_present' ] ) ) {
                $out[ $email_section_toggle ] = ! empty( $current[ $email_section_toggle ] ) ? 1 : 0;
            }
        }
        // The Popup target is absent from the settings request while inactive.
        if ( ! $importing && empty( $in['captcha_popup_present'] ) ) {
            $out['captcha_popup'] = ! empty( $current['captcha_popup'] ) ? 1 : 0;
        }
        // Retain the legacy value for integrations and settings exports.
        if ( ! $importing ) {
            $out['captcha_contact'] = ! empty( $current['captcha_contact'] ) ? 1 : 0;
        }

        // v1.9.327: the Account designer no longer exposes per-feature
        // Security visibility switches. Keep the Security section complete.
        $out['account_show_2fa']      = 1;
        $out['account_show_passkeys'] = 1;
        $out['account_show_recovery'] = 1;

        $legacy_primary = isset( $in['primary_authentication'] ) ? sanitize_key( $in['primary_authentication'] ) : sanitize_key( (string) $current['primary_authentication'] );
        $has_new_method_input = array_key_exists( 'signin_password_enabled', $in ) || array_key_exists( 'signin_email_code_enabled', $in ) || array_key_exists( 'signin_magic_link_enabled', $in ) || array_key_exists( 'signin_sms_enabled', $in ) || array_key_exists( 'default_signin_method', $in );
        if ( $importing && ! $has_new_method_input ) {
            $out['signin_password_enabled']   = 'password' === $legacy_primary ? 1 : 0;
            $out['signin_email_code_enabled'] = 'email_otp' === $legacy_primary ? 1 : 0;
            $out['signin_magic_link_enabled'] = 'magic_link' === $legacy_primary ? 1 : 0;
            $out['signin_sms_enabled']        = 'sms_otp' === $legacy_primary ? 1 : 0;
        }
        $registration_input = isset( $in['registration_method'] ) ? sanitize_key( $in['registration_method'] ) : sanitize_key( (string) self::get( 'registration_method' ) );
        $registration_verification_method = isset( $in['registration_verification_method'] ) ? sanitize_key( $in['registration_verification_method'] ) : sanitize_key( (string) $current['registration_verification_method'] );
        if ( ! in_array( $registration_verification_method, array( 'none', 'email_otp', 'magic_link', 'sms_otp' ), true ) ) {
            $registration_verification_method = 'none';
        }

        // The Admin UI exposes three Registration models. Keep the historical
        // email_code/magic_link stored values as the runtime Passwordless variants.
        if ( 'passwordless' === $registration_input ) {
            if ( ! in_array( $registration_verification_method, array( 'email_otp', 'magic_link' ), true ) ) {
                $registration_verification_method = 'email_otp';
            }
            $registration_method = 'magic_link' === $registration_verification_method ? 'magic_link' : 'email_code';
        } elseif ( 'sms_code' === $registration_input ) {
            $registration_method = 'sms_code';
            $registration_verification_method = 'sms_otp';
        } elseif ( in_array( $registration_input, array( 'email_code', 'magic_link' ), true ) ) {
            // Imports from 1.9.338 and earlier still use the old Passwordless values.
            $registration_method = $registration_input;
            $registration_verification_method = 'magic_link' === $registration_method ? 'magic_link' : 'email_otp';
        } else {
            $registration_method = 'password';
            if ( ! in_array( $registration_verification_method, array( 'none', 'email_otp', 'magic_link' ), true ) ) {
                $registration_verification_method = 'none';
            }
        }

        $signin_policy = self::normalize_signin_policy(
            ! empty( $out['signin_password_enabled'] ),
            ! empty( $out['signin_email_code_enabled'] ),
            ! empty( $out['signin_magic_link_enabled'] ),
            ! empty( $out['signin_sms_enabled'] ),
            isset( $in['default_signin_method'] ) ? $in['default_signin_method'] : ( isset( $current['default_signin_method'] ) ? $current['default_signin_method'] : 'password' ),
            $passkey_default_available
        );
        foreach ( $signin_policy as $signin_key => $signin_value ) {
            $out[ $signin_key ] = $signin_value;
        }
        $default_signin_method = $out['default_signin_method'];
        $out['passkey_passwordless_enabled'] = 0;
        $out['primary_authentication'] = 'sms_code' === $default_signin_method
            ? 'sms_otp'
            : ( 'email_code' === $default_signin_method ? 'email_otp' : ( 'magic_link' === $default_signin_method ? 'magic_link' : 'password' ) );
        $out['passwordless_enabled'] = empty( $out['signin_password_enabled'] ) ? 1 : 0;
        $out['passwordless_method'] = ! empty( $out['passwordless_enabled'] )
            ? ( 'sms_code' === $default_signin_method ? 'sms' : ( 'magic_link' === $default_signin_method ? 'link' : 'code' ) )
            : '';
        $out['login_verification']      = ! empty( $out['signin_email_code_enabled'] ) ? 1 : 0;
        $out['login_verification_link'] = ! empty( $out['signin_magic_link_enabled'] ) ? 1 : 0;

        $out['registration_method'] = $registration_method;
        $out['registration_verification_method'] = $registration_verification_method;
        $out['registration_verification']      = 'email_otp' === $registration_verification_method ? 1 : 0;
        $out['registration_verification_link'] = 'magic_link' === $registration_verification_method ? 1 : 0;
        $out['registration_verification_sms']  = 'sms_otp' === $registration_verification_method ? 1 : 0;

        $login_identity = isset( $in['login_identity'] ) ? sanitize_key( $in['login_identity'] ) : sanitize_key( (string) $current['login_identity'] );
        if ( ! in_array( $login_identity, array( 'email', 'username', 'username_email', 'phone' ), true ) ) {
            $login_identity = 'username_email';
        }
        $out['login_identity'] = $login_identity;
        $out['login_show_username'] = in_array( $login_identity, array( 'username', 'username_email' ), true ) ? 1 : 0;

        if ( class_exists( 'HMDIA_Registration_Registration_Fields' ) ) {
            $phone_mode = $in['reg_phone_profile_visibility'] ?? ( $current['reg_phone_profile_visibility'] ?? 'hidden' );
            $out['reg_phone_profile_visibility'] = in_array( $phone_mode, array( 'hidden', 'view', 'edit' ), true ) ? $phone_mode : 'hidden';
            $out['reg_phone_default_country'] = HMDIA_Registration_Registration_Fields::normalize_country( isset( $in['reg_phone_default_country'] ) ? $in['reg_phone_default_country'] : $d['reg_phone_default_country'] );
            $out['reg_custom_fields'] = HMDIA_Registration_Registration_Fields::sanitize_definitions( isset( $in['reg_custom_fields'] ) && is_array( $in['reg_custom_fields'] ) ? $in['reg_custom_fields'] : array() );
            $out['reg_field_order'] = HMDIA_Registration_Registration_Fields::sanitize_field_order( isset( $in['reg_field_order'] ) && is_array( $in['reg_field_order'] ) ? $in['reg_field_order'] : array(), $out['reg_custom_fields'] );
        }

        // Registration credential fields follow the selected Registration model. Login settings remain independent.
        // Optional Registration profile fields remain customizable after the model defaults are applied in the Admin UI.
        if ( 'password' === $registration_method ) {
            $out['reg_show_email']      = 1;
            $out['reg_show_password']   = 1;
        } elseif ( 'sms_code' === $registration_method ) {
            $out['reg_show_email']            = 0;
            $out['reg_show_password']         = 0;
            $out['reg_show_password_confirm'] = 0;
            $out['reg_show_phone']            = 1;
            $out['reg_required_icon_phone']   = 1;
        } else {
            $out['reg_show_email']            = 1;
            $out['reg_show_password']         = 0;
            $out['reg_show_password_confirm'] = 0;
        }

        if ( ! $out['reg_show_password'] ) {
            $out['reg_show_password_confirm'] = 0;
        }
        if ( ! $out['login_show_password'] ) {
            $out['login_show_lost_password'] = 0;
        }
        $out['login_show_password_confirm'] = 0;

        $bounds = array(
            'otp_length' => array( 4, 8 ), 'otp_expiry' => array( 2, 30 ), 'otp_attempts' => array( 3, 10 ), 'otp_resend_seconds' => array( 30, 300 ),
            'security_alert_max_attempts' => array( 5, 500 ), 'security_alert_period_minutes' => array( 1, 1440 ),
            'reg_radius' => array( 0, 50 ), 'login_radius' => array( 0, 50 ), 'reg_button_radius' => array( 0, 50 ), 'login_button_radius' => array( 0, 50 ),
            'email_card_width' => array( 320, 900 ), 'email_card_gap' => array( 0, 80 ), 'email_button_radius' => array( 0, 30 ), 'email_logo_width' => array( 20, 400 ),
            'account_nav_width' => array( 160, 360 ), 'account_nav_font_size' => array( 10, 28 ), 'account_nav_font_weight' => array( 100, 900 ), 'account_padding' => array( 0, 80 ), 'account_gap' => array( 0, 60 ),
            'account_title_font_size' => array( 12, 64 ), 'account_heading_font_size' => array( 12, 48 ),
            'account_radius' => array( 0, 60 ), 'account_field_label_font_size' => array( 8, 32 ), 'account_field_label_font_weight' => array( 100, 900 ), 'account_field_font_size' => array( 8, 32 ), 'account_field_font_weight' => array( 100, 900 ), 'account_field_border_width' => array( 0, 10 ), 'account_field_radius' => array( 0, 40 ), 'account_button_font_size' => array( 10, 32 ), 'account_button_font_weight' => array( 100, 900 ), 'account_button_border_width' => array( 0, 10 ), 'account_button_radius' => array( 0, 40 ),
            'woo_popup_blur' => array( 0, 30 ),
            'woo_popup_button_font_size' => array( 10, 32 ),
            'woo_popup_button_font_weight' => array( 100, 900 ),
            'woo_popup_button_border_width' => array( 0, 10 ),
            'woo_popup_button_radius' => array( 0, 40 ),
            'woo_popup_button_padding' => array( 0, 40 ),
            'woo_popup_background_opacity' => array( 0, 100 ),
            'woo_popup_button_margin_top' => array( 0, 80 ),
            'woo_popup_button_margin_right' => array( 0, 80 ),
            'woo_popup_button_margin_bottom' => array( 0, 80 ),
            'woo_popup_button_margin_left' => array( 0, 80 ),
        );
        foreach ( array( 'reg', 'login' ) as $form_prefix ) {
            foreach ( array( 'top_left', 'top_right', 'bottom_right', 'bottom_left' ) as $corner ) {
                $bounds[ $form_prefix . '_radius_' . $corner ] = array( 0, 50 );
                $bounds[ $form_prefix . '_button_radius_' . $corner ] = array( 0, 50 );
                $bounds[ $form_prefix . '_field_radius_' . $corner ] = array( 0, 50 );
            }
            foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
                $bounds[ $form_prefix . '_field_border_width_' . $side ] = array( 0, 10 );
                $bounds[ $form_prefix . '_field_padding_' . $side ] = array( 0, 80 );
                $bounds[ $form_prefix . '_field_margin_' . $side ] = array( 0, 80 );
                $bounds[ $form_prefix . '_label_margin_' . $side ] = array( 0, 80 );
            }
            $bounds[ $form_prefix . '_label_font_size' ] = array( 8, 32 );
            $bounds[ $form_prefix . '_field_font_size' ] = array( 8, 32 );
            $bounds[ $form_prefix . '_label_font_weight' ] = array( 100, 900 );
            $bounds[ $form_prefix . '_button_font_size' ] = array( 10, 32 );
            $bounds[ $form_prefix . '_button_font_weight' ] = array( 100, 900 );
            $bounds[ $form_prefix . '_button_margin_top' ] = array( 0, 80 );
            $bounds[ $form_prefix . '_button_margin_bottom' ] = array( 0, 80 );
            $bounds[ $form_prefix . '_link_text_font_size' ] = array( 8, 32 );
            $bounds[ $form_prefix . '_link_text_font_weight' ] = array( 100, 900 );
            $bounds[ $form_prefix . '_link_anchor_font_size' ] = array( 8, 32 );
            $bounds[ $form_prefix . '_link_anchor_font_weight' ] = array( 100, 900 );
        }
        $bounds['reg_terms_text_font_size'] = array( 8, 32 );
        $bounds['reg_terms_checkbox_size'] = array( 14, 32 );
        $bounds['reg_terms_checkbox_border_width'] = array( 0, 5 );
        $bounds['reg_terms_checkbox_radius'] = array( 0, 16 );
        $bounds['reg_terms_margin_top'] = array( 0, 80 );
        $bounds['reg_terms_margin_bottom'] = array( 0, 80 );
        $bounds['login_remember_font_size'] = array( 8, 32 );
        $bounds['login_remember_checkbox_size'] = array( 14, 32 );
        $bounds['login_remember_checkbox_border_width'] = array( 0, 5 );
        $bounds['login_remember_checkbox_radius'] = array( 0, 16 );
        $bounds['login_remember_margin_top'] = array( 0, 80 );
        $bounds['login_remember_margin_bottom'] = array( 0, 80 );
        foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
            $bounds[ 'email_button_padding_' . $side ] = array( 0, 80 );
            $bounds[ 'email_code_padding_' . $side ] = array( 0, 80 );
        }
        foreach ( array( 'top_left', 'top_right', 'bottom_right', 'bottom_left' ) as $corner ) {
            $bounds[ 'email_button_radius_' . $corner ] = array( 0, 30 );
            $bounds[ 'email_code_radius_' . $corner ] = array( 0, 30 );
        }
        $bounds['email_content_card_font_size'] = array( 8, 48 );
        $bounds['email_content_card_font_weight'] = array( 100, 900 );
        $bounds['email_footer_card_font_size'] = array( 8, 48 );
        $bounds['email_footer_card_font_weight'] = array( 100, 900 );
        foreach ( array( 'email_logo_card','email_content_card','email_footer_card' ) as $prefix ) {
            $bounds[ $prefix . '_width' ] = array( 320, 900 );
            $bounds[ $prefix . '_padding' ] = array( 0, 80 );
            $bounds[ $prefix . '_border_width' ] = array( 0, 10 );
            $bounds[ $prefix . '_radius' ] = array( 0, 60 );
            foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
                $bounds[ $prefix . '_padding_' . $side ] = array( 0, 80 );
            }
            foreach ( array( 'top_left', 'top_right', 'bottom_right', 'bottom_left' ) as $corner ) {
                $bounds[ $prefix . '_radius_' . $corner ] = array( 0, 60 );
            }
        }
        foreach ( $bounds as $key => $range ) {
            $out[ $key ] = isset( $in[ $key ] ) ? min( $range[1], max( $range[0], absint( $in[ $key ] ) ) ) : $d[ $key ];
        }
        foreach ( HMDIA_Registration_Delivery_Limiter::EMAIL_LIMITS as $key => $rule ) {
            $name = 'verification_' . $key;
            $out[ $name ] = HMDIA_Registration_Delivery_Limiter::sanitize_limit( $key, $in[ $name ] ?? $current[ $name ] );
        }
        foreach ( self::email_shadow_bounds() as $key => $range ) {
            $out[ $key ] = min( $range[1], max( $range[0], (int) ( $in[ $key ] ?? $d[ $key ] ) ) );
        }
        foreach ( array( 'email_logo_card', 'email_content_card', 'email_footer_card' ) as $prefix ) {
            foreach ( array( 'width', 'top_width', 'right_width', 'bottom_width', 'left_width' ) as $suffix ) {
                $key = $prefix . '_border_' . $suffix;
                $out[ $key ] = min( 10, absint( $in[ $key ] ?? $stored_email_borders[ $key ] ?? $d[ $key ] ) );
            }
        }

        foreach ( array( 'reg', 'login' ) as $prefix ) {
            $unit_key = $prefix . '_max_width_unit';
            $width_key = $prefix . '_max_width';
            $unit = isset( $in[ $unit_key ] ) && '%' === $in[ $unit_key ] ? '%' : 'px';
            $value = isset( $in[ $width_key ] ) ? absint( $in[ $width_key ] ) : $d[ $width_key ];
            $out[ $unit_key ] = $unit;
            $out[ $width_key ] = '%' === $unit ? min( 100, max( 20, $value ) ) : min( 1200, max( 240, $value ) );
        }

        $account_width_unit = isset( $in['account_max_width_unit'] ) && '%' === $in['account_max_width_unit'] ? '%' : 'px';
        $account_width_value = isset( $in['account_max_width'] ) ? absint( $in['account_max_width'] ) : absint( $d['account_max_width'] );
        $out['account_max_width_unit'] = $account_width_unit;
        $out['account_max_width'] = '%' === $account_width_unit
            ? min( 100, max( 20, $account_width_value ) )
            : min( 1400, max( 560, $account_width_value ) );

        foreach ( array( 'admin_notify_email','security_alert_email','email_from_email' ) as $key ) {
            $out[ $key ] = isset( $in[ $key ] ) ? sanitize_email( $in[ $key ] ) : $d[ $key ];
        }
        if ( $out['security_alert_enabled'] && ! is_email( $out['security_alert_email'] ) ) {
            $out['security_alert_email'] = sanitize_email( get_option( 'admin_email' ) );
        }
        $out['email_logo'] = isset( $in['email_logo'] ) ? esc_url_raw( $in['email_logo'] ) : '';
        $preserved_form_destinations = array();
        $destinations = HMDIA_Registration_Forms::overlay( $stored, $importing ? 0 : HMDIA_Registration_Forms::posted_id() );
        foreach ( self::FORM_DESTINATION_FIELDS as $key ) {
            $submitted = isset( $in[ $key ] ) ? esc_url_raw( $in[ $key ] ) : '';
            $unchanged = isset( $original_form_destinations[ $key ] ) && hash( 'sha256', $submitted ) === $original_form_destinations[ $key ];
            if ( ! $importing && isset( $destinations[ $key ] ) && is_string( $destinations[ $key ] )
                && ( $unchanged || ! isset( $in[ $key ] ) || $submitted === esc_url_raw( $destinations[ $key ] ) ) ) {
                // Preserve the current stored value, even if another admin changed it
                // after this form opened. The hash records the displayed baseline only.
                $preserved_form_destinations[ $key ] = $destinations[ $key ];
                $out[ $key ] = $destinations[ $key ];
                continue;
            }
            if ( ! $importing && '' !== $submitted && ! isset( $this->form_destination_options()[ $submitted ] ) ) {
                $this->redirect_back( 'forms', 'validation_error', 'form_destination_unavailable' );
            }
            $out[ $key ] = $submitted;
        }
        $redirect_types = array( 'none', 'dashboard', 'internal', 'external' );
        foreach ( array( 'redirect_after_registration', 'redirect_after_login', 'redirect_after_logout' ) as $redirect_key ) {
            $type_key = $redirect_key . '_type';
            $page_key = $redirect_key . '_page_id';
            // Each destination is submitted as a group, even if some controls are hidden.
            // An incomplete settings save cannot replace a stored destination.
            if ( ! $importing && ! isset( $in[ $type_key ], $in[ $page_key ], $in[ $redirect_key ] ) ) {
                $out[ $type_key ]     = $current[ $type_key ];
                $out[ $page_key ]     = $current[ $page_key ];
                $out[ $redirect_key ] = $current[ $redirect_key ];
                continue;
            }
            $type = isset( $in[ $type_key ] ) ? sanitize_key( (string) $in[ $type_key ] ) : 'none';
            $out[ $type_key ] = in_array( $type, $redirect_types, true ) ? $type : 'none';
            $page_id = isset( $in[ $page_key ] ) ? absint( $in[ $page_key ] ) : 0;
            $out[ $page_key ] = $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id ) ? $page_id : 0;
            $out[ $redirect_key ] = isset( $in[ $redirect_key ] )
                ? esc_url_raw( trim( (string) $in[ $redirect_key ] ), array( 'http', 'https' ) )
                : '';
        }

        // Popup targets are stored as WordPress page IDs only.
        $popup_page_ids = isset( $in['woo_popup_pages'] ) && is_array( $in['woo_popup_pages'] ) ? $in['woo_popup_pages'] : array();
        $clean_popup_page_ids = array();
        foreach ( array_slice( $popup_page_ids, 0, 500 ) as $popup_page_id ) {
            $popup_page_id = absint( $popup_page_id );
            if ( ! $popup_page_id || 'page' !== get_post_type( $popup_page_id ) || 'trash' === get_post_status( $popup_page_id ) ) {
                continue;
            }
            $clean_popup_page_ids[] = $popup_page_id;
        }
        $out['woo_popup_pages'] = array_values( array_unique( $clean_popup_page_ids ) );

        $popup_redirect_type = isset( $in['woo_popup_login_redirect_type'] ) ? sanitize_key( (string) $in['woo_popup_login_redirect_type'] ) : 'global';
        $out['woo_popup_login_redirect_type'] = in_array( $popup_redirect_type, array( 'global', 'reload', 'none', 'previous', 'dashboard', 'internal', 'external' ), true ) ? $popup_redirect_type : 'global';
        $popup_redirect_page_id = isset( $in['woo_popup_login_redirect_page_id'] ) ? absint( $in['woo_popup_login_redirect_page_id'] ) : 0;
        $out['woo_popup_login_redirect_page_id'] = $popup_redirect_page_id && 'page' === get_post_type( $popup_redirect_page_id ) && 'trash' !== get_post_status( $popup_redirect_page_id ) ? $popup_redirect_page_id : 0;
        $popup_redirect_url = isset( $in['woo_popup_login_redirect_url'] ) ? esc_url_raw( trim( (string) $in['woo_popup_login_redirect_url'] ), array( 'http', 'https' ) ) : '';
        $popup_redirect_scheme = $popup_redirect_url ? strtolower( (string) wp_parse_url( $popup_redirect_url, PHP_URL_SCHEME ) ) : '';
        $out['woo_popup_login_redirect_url'] = in_array( $popup_redirect_scheme, array( 'http', 'https' ), true ) ? $popup_redirect_url : '';

        $protected_page_access_mode = isset( $in['protected_page_access_mode'] ) && is_scalar( $in['protected_page_access_mode'] ) ? sanitize_key( $in['protected_page_access_mode'] ) : $d['protected_page_access_mode'];
        $out['protected_page_access_mode'] = in_array( $protected_page_access_mode, array( 'logged_in', 'roles' ), true ) ? $protected_page_access_mode : 'logged_in';
        $protected_page_action = isset( $in['protected_page_unauthorized_action'] ) && is_scalar( $in['protected_page_unauthorized_action'] ) ? sanitize_key( $in['protected_page_unauthorized_action'] ) : $d['protected_page_unauthorized_action'];
        $out['protected_page_unauthorized_action'] = in_array( $protected_page_action, array( 'redirect', 'message' ), true ) ? $protected_page_action : 'redirect';
        $out['protected_page_message'] = isset( $in['protected_page_message'] ) && is_scalar( $in['protected_page_message'] )
            ? sanitize_textarea_field( $in['protected_page_message'] )
            : $d['protected_page_message'];
        if ( '' === trim( (string) $out['protected_page_message'] ) ) {
            $out['protected_page_message'] = $d['protected_page_message'];
        }

        $popup_button_url = isset( $in['woo_popup_button_url'] ) ? esc_url_raw( $in['woo_popup_button_url'] ) : $d['woo_popup_button_url'];
        if ( ! $popup_button_url ) {
            $popup_button_url = home_url( '/' );
        }
        $out['woo_popup_button_url'] = $popup_button_url;

        $color_keys = array(
            'email_preview_shadow_color','email_background','email_button_background','email_button_text','email_code_background','email_code_text',
            'email_logo_card_background','email_logo_card_text','email_logo_card_border_color',
            'email_content_card_background','email_content_card_text','email_content_card_border_color',
            'email_footer_card_background','email_footer_card_text','email_footer_card_border_color',
            'reg_primary','reg_background','reg_text','reg_muted','reg_border','reg_label_color','reg_required_icon_color','reg_field_background','reg_field_text','reg_field_border_color','reg_button_background','reg_button_hover_background','reg_button_text_color','reg_button_hover_text_color','reg_link_text_color','reg_link_anchor_color','reg_terms_text_color','reg_terms_link_color','reg_terms_checkbox_background','reg_terms_checkbox_border_color','reg_terms_checkbox_checked_background','reg_terms_checkbox_check_color',
            'login_primary','login_background','login_text','login_muted','login_border','login_label_color','login_required_icon_color','login_field_background','login_field_text','login_field_border_color','login_button_background','login_button_hover_background','login_button_text_color','login_button_hover_text_color','login_link_text_color','login_link_anchor_color','login_remember_text_color','login_remember_checkbox_background','login_remember_checkbox_border_color','login_remember_checkbox_checked_background','login_remember_checkbox_check_color',
            'woo_popup_background','woo_popup_button_background','woo_popup_button_color','woo_popup_button_border_color',
            'account_background','account_card_background','account_text','account_muted','account_border','account_title_color','account_nav_background','account_nav_text','account_nav_active_background','account_nav_active_text','account_field_label_color','account_field_background','account_field_text','account_field_border','account_primary','account_primary_hover','account_primary_text','account_secondary_background','account_secondary_text','account_danger','account_button_border_color',
        );
        foreach ( $color_keys as $key ) {
            $out[ $key ] = HMDIA_Registration_Security::sanitize_design_color( $in[ $key ] ?? '' ) ?: $d[ $key ];
        }

        $available_roles = wp_roles();
        $available_roles = $available_roles ? array_keys( $available_roles->roles ) : array();
        $submitted_hidden_roles = isset( $in['hide_admin_bar_roles'] ) && is_array( $in['hide_admin_bar_roles'] ) ? $in['hide_admin_bar_roles'] : array();
        $out['hide_admin_bar_roles'] = array_values( array_intersect( array_map( 'sanitize_key', $submitted_hidden_roles ), array_map( 'sanitize_key', $available_roles ) ) );

        $submitted_protected_roles = isset( $in['protected_page_roles'] ) && is_array( $in['protected_page_roles'] ) ? array_filter( $in['protected_page_roles'], 'is_scalar' ) : array();
        $out['protected_page_roles'] = array_values( array_unique( array_intersect( array_map( 'sanitize_key', $submitted_protected_roles ), array_map( 'sanitize_key', $available_roles ) ) ) );

        // Store the role list as the policy so existing installations and add-ons use the same settings.
        $two_factor_optional = 'optional' === $two_factor_policy;
        if ( $two_factor_optional ) {
            $out['two_factor_required_roles'] = array();
        } elseif ( 'required' === $two_factor_policy || $importing || isset( $in['two_factor_required_roles'] ) ) {
            $submitted_2fa_roles = (array) ( $in['two_factor_required_roles'] ?? array() );
            $out['two_factor_required_roles'] = array_values( array_intersect( array_map( 'sanitize_key', $submitted_2fa_roles ), array_map( 'sanitize_key', $available_roles ) ) );
        } else {
            $out['two_factor_required_roles'] = $current['two_factor_required_roles'];
        }
        $starting_enforcement = ! $importing && empty( $current['two_factor_required_roles'] ) && ! empty( $out['two_factor_required_roles'] );
        $out = array_replace( $out, self::resolve_two_factor_enrollment_period( $two_factor_optional ? array() : $in, $current, $importing, $starting_enforcement ) );

        // These hidden legacy values are owned by Traffic & IP Security now.
        // Core must preserve them on every unrelated settings save, including
        // imports and Free-tier saves, until all mixed-version sites migrate.
        $legacy_activity_retention = array_key_exists( 'activity_retention_days', $stored )
            ? absint( $stored['activity_retention_days'] )
            : absint( $d['activity_retention_days'] );
        if ( ! in_array( $legacy_activity_retention, array( 0, 7, 30, 90, 180, 365 ), true ) ) {
            $legacy_activity_retention = absint( $d['activity_retention_days'] );
        }
        $out['activity_retention_days'] = $legacy_activity_retention;
        $out['activity_logging_enabled'] = array_key_exists( 'activity_logging_enabled', $stored )
            ? ( ! empty( $stored['activity_logging_enabled'] ) ? 1 : 0 )
            : ( $legacy_activity_retention > 0 ? 1 : 0 );

        $online_tracking_interval = isset( $in['online_status_tracking_interval'] ) ? absint( $in['online_status_tracking_interval'] ) : absint( $d['online_status_tracking_interval'] );
        $out['online_status_tracking_interval'] = in_array( $online_tracking_interval, array( 0, 1, 5, 10, 15, 30 ), true ) ? $online_tracking_interval : 5;

        $session_warning_seconds = isset( $in['session_expiry_warning_seconds'] ) ? absint( $in['session_expiry_warning_seconds'] ) : absint( $d['session_expiry_warning_seconds'] );
        $out['session_expiry_warning_seconds'] = in_array( $session_warning_seconds, array( 30, 60, 120, 300 ), true ) ? $session_warning_seconds : 120;

        $registration_access_mode = isset( $in['registration_access_mode'] ) ? sanitize_key( $in['registration_access_mode'] ) : 'open';
        $out['registration_access_mode'] = in_array( $registration_access_mode, array( 'open', 'admin_approval' ), true ) ? $registration_access_mode : 'open';
        $password_policy_preset = isset( $in['password_policy_preset'] ) ? sanitize_key( $in['password_policy_preset'] ) : sanitize_key( (string) $d['password_policy_preset'] );
        $out['password_policy_enabled'] = 1;
        $out['password_policy_preset'] = in_array( $password_policy_preset, array( 'basic', 'balanced', 'strong', 'custom' ), true ) ? $password_policy_preset : 'basic';
        $out['password_policy_min_length'] = isset( $in['password_policy_min_length'] ) ? min( 64, max( 8, absint( $in['password_policy_min_length'] ) ) ) : absint( $d['password_policy_min_length'] );


        $out['registration_role'] = self::sanitize_registration_role( $in['registration_role'] ?? $current['registration_role'] );
        $out['twilio_account_sid'] = isset( $in['twilio_account_sid'] ) && HMDIA_Registration_SMS::valid_account_sid( $in['twilio_account_sid'] )
            ? trim( sanitize_text_field( $in['twilio_account_sid'] ) )
            : '';
        $out['twilio_from_number'] = isset( $in['twilio_from_number'] ) ? HMDIA_Registration_SMS::normalize_sender( $in['twilio_from_number'] ) : '';
        $new_twilio_token = isset( $in['twilio_auth_token'] ) ? trim( sanitize_text_field( $in['twilio_auth_token'] ) ) : '';
        $out['twilio_auth_token'] = '' !== $new_twilio_token
            ? HMDIA_Registration_SMS::encrypt_auth_token( $new_twilio_token )
            : ( isset( $current['twilio_auth_token'] ) ? $current['twilio_auth_token'] : '' );

        if ( '' !== $new_twilio_token && '' === $out['twilio_auth_token'] ) { $this->redirect_back( $active_tab, 'validation_error', 'secret_encryption' ); }

        // Phone-number registration requires a complete Twilio connection. A
        // crafted/imported unavailable SMS mode falls back to the standard email +
        // password model with Email OTP verification instead of saving a dead flow.
        if ( 'sms_code' === $out['registration_method'] && ( ! HMDIA_Registration_SMS::valid_account_sid( $out['twilio_account_sid'] ) || '' === HMDIA_Registration_SMS::decrypt_auth_token( $out['twilio_auth_token'] ) || '' === $out['twilio_from_number'] ) ) {
            $out['registration_method']              = 'password';
            $out['registration_verification_method'] = 'email_otp';
            $out['registration_verification']        = 1;
            $out['registration_verification_link']   = 0;
            $out['registration_verification_sms']    = 0;
            $out['reg_show_email']                   = 1;
            $out['reg_show_password']                = 1;
            $out['reg_show_phone']                   = 0;
            $out['reg_required_icon_phone']          = 0;
            $out['reg_show_password_confirm']        = 0;
        }
        if ( ! empty( $out['signin_sms_enabled'] ) && ( ! HMDIA_Registration_SMS::valid_account_sid( $out['twilio_account_sid'] ) || '' === HMDIA_Registration_SMS::decrypt_auth_token( $out['twilio_auth_token'] ) || '' === $out['twilio_from_number'] ) ) {
            $out['signin_sms_enabled'] = 0;
        }
        if ( $out['two_factor_sms_enabled'] && ( ! HMDIA_Registration_SMS::valid_account_sid( $out['twilio_account_sid'] ) || '' === HMDIA_Registration_SMS::decrypt_auth_token( $out['twilio_auth_token'] ) || '' === $out['twilio_from_number'] ) ) {
            $out['two_factor_sms_enabled'] = 0;
        }
        foreach ( array( 'registration', 'login' ) as $role_redirect_context ) {
            $redirects_key = $role_redirect_context . '_role_redirects';
            $types_key = $role_redirect_context . '_role_redirect_types';
            $pages_key = $role_redirect_context . '_role_redirect_page_ids';
            $enabled_key = $redirects_key . '_enabled';
            // Partial requests may omit the entire group. An unchecked switch on
            // the full form still submits the role destination fields.
            if ( ! isset( $in[ $redirects_key ] ) && ! isset( $in[ $types_key ] ) && ! isset( $in[ $pages_key ] ) ) {
                foreach ( array( $redirects_key, $types_key, $pages_key, $enabled_key ) as $role_setting ) {
                    $out[ $role_setting ] = self::get_saved( $role_setting );
                }
                continue;
            }
            $submitted_role_redirects = array_filter( (array) ( $in[ $redirects_key ] ?? array() ), 'is_scalar' );
            $submitted_role_redirect_types = array_filter( (array) ( $in[ $types_key ] ?? array() ), 'is_scalar' );
            $submitted_role_redirect_pages = array_filter( (array) ( $in[ $pages_key ] ?? array() ), 'is_scalar' );
            $out[ $redirects_key ] = array();
            $out[ $types_key ] = array();
            $out[ $pages_key ] = array();
            foreach ( $available_roles as $role_key ) {
                $role_key = sanitize_key( $role_key );
                $role_type = isset( $submitted_role_redirect_types[ $role_key ] ) ? sanitize_key( (string) $submitted_role_redirect_types[ $role_key ] ) : ( ! empty( $submitted_role_redirects[ $role_key ] ) ? 'external' : 'none' );
                $out[ $types_key ][ $role_key ] = in_array( $role_type, $redirect_types, true ) ? $role_type : 'none';
                $role_page_id = isset( $submitted_role_redirect_pages[ $role_key ] ) ? absint( $submitted_role_redirect_pages[ $role_key ] ) : 0;
                if ( $role_page_id && 'page' === get_post_type( $role_page_id ) && 'trash' !== get_post_status( $role_page_id ) ) {
                    $out[ $pages_key ][ $role_key ] = $role_page_id;
                }
                if ( isset( $submitted_role_redirects[ $role_key ] ) ) {
                    $url = esc_url_raw( trim( (string) $submitted_role_redirects[ $role_key ] ), array( 'http', 'https' ) );
                    if ( '' !== $url ) {
                        $out[ $redirects_key ][ $role_key ] = $url;
                    }
                }
            }
        }

        $provider = isset( $in['captcha_provider'] ) ? sanitize_key( $in['captcha_provider'] ) : $d['captcha_provider'];
        $out['captcha_provider'] = in_array( $provider, array( 'none', 'recaptcha_v3', 'turnstile' ), true ) ? $provider : 'none';
        $score = isset( $in['recaptcha_v3_score'] ) ? (float) $in['recaptcha_v3_score'] : (float) $current['recaptcha_v3_score'];
        $out['recaptcha_v3_score'] = min( 0.9, max( 0.1, round( $score, 1 ) ) );

        foreach ( array( 'admin_session', 'user_session' ) as $session_prefix ) {
            $duration_key = $session_prefix . '_duration';
            $unit_key     = $session_prefix . '_unit';
            $out[ $duration_key ] = isset( $in[ $duration_key ] ) ? min( 10000, absint( $in[ $duration_key ] ) ) : 0;
            $unit = isset( $in[ $unit_key ] ) ? sanitize_key( $in[ $unit_key ] ) : 'hours';
            $out[ $unit_key ] = in_array( $unit, array( 'minutes', 'hours', 'days' ), true ) ? $unit : 'hours';
        }

        foreach ( array( 'email_logo_align','email_content_card_align','email_footer_card_align' ) as $key ) {
            $allowed = array( 'left', 'center', 'right' );
            $value = isset( $in[ $key ] ) ? sanitize_key( $in[ $key ] ) : $d[ $key ];
            $out[ $key ] = in_array( $value, $allowed, true ) ? $value : $d[ $key ];
        }

        foreach ( array(
            'account_mobile_navigation' => array( 'wrapped', 'scrollable', 'dropdown', 'collapsible' ),
            'auth_default_tab' => array( 'login', 'registration' ),
            'woo_popup_form_mode' => array( 'legacy', 'login', 'registration', 'tabs' ),
            'woo_popup_default_tab' => array( 'login', 'registration' ),
        ) as $presentation_key => $allowed_values ) {
            $presentation_value = array_key_exists( $presentation_key, $in ) ? $in[ $presentation_key ] : $current[ $presentation_key ];
            $presentation_value = is_string( $presentation_value ) ? sanitize_key( $presentation_value ) : '';
            $out[ $presentation_key ] = in_array( $presentation_value, $allowed_values, true ) ? $presentation_value : $d[ $presentation_key ];
        }
        foreach ( array( 'auth_login_tab_label', 'auth_registration_tab_label' ) as $presentation_key ) {
            $presentation_value = array_key_exists( $presentation_key, $in ) ? $in[ $presentation_key ] : $current[ $presentation_key ];
            $presentation_value = is_string( $presentation_value ) ? sanitize_text_field( $presentation_value ) : '';
            $presentation_value = function_exists( 'mb_substr' ) ? mb_substr( $presentation_value, 0, 60 ) : substr( $presentation_value, 0, 60 );
            $out[ $presentation_key ] = '' !== trim( $presentation_value ) ? $presentation_value : $d[ $presentation_key ];
        }

        $account_layout = isset( $in['account_navigation_layout'] ) ? sanitize_key( $in['account_navigation_layout'] ) : $d['account_navigation_layout'];
        $out['account_navigation_layout'] = in_array( $account_layout, array( 'vertical', 'horizontal' ), true ) ? $account_layout : 'vertical';
        $account_icon_defaults = array(
            'account_profile_icon'  => 'user',
            'account_password_icon' => 'lock',
            'account_security_icon' => 'shield',
            'account_sessions_icon' => 'monitor',
            'account_logout_icon'   => 'log-out',
        );
        foreach ( $account_icon_defaults as $account_icon_key => $account_icon_default ) {
            $account_icon_value = isset( $in[ $account_icon_key ] ) ? $in[ $account_icon_key ] : ( isset( $current[ $account_icon_key ] ) ? $current[ $account_icon_key ] : $account_icon_default );
            $out[ $account_icon_key ] = class_exists( 'HMDIA_Registration_Account_Icons' ) ? HMDIA_Registration_Account_Icons::sanitize( $account_icon_value, $account_icon_default ) : sanitize_key( (string) $account_icon_value );
        }
        foreach ( array( 'login_page_id', 'registration_page_id', 'password_reset_page_id', 'account_page_id' ) as $page_setting_key ) {
            $page_id = isset( $in[ $page_setting_key ] ) ? absint( $in[ $page_setting_key ] ) : 0;
            $out[ $page_setting_key ] = $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id ) ? $page_id : 0;
        }
        $page_assignment_error = $importing ? '' : HMDIA_Registration_Auth_Pages::changed_assignment_mismatch( $out, $current );
        if ( '' !== $page_assignment_error ) {
            $this->redirect_back( 'general', 'validation_error', 'auth_page_' . $page_assignment_error );
        }
        $out['wordpress_login_redirect_target'] = $current['wordpress_login_redirect_target'];
        if ( ! $importing && isset( $in['wordpress_login_redirect_target'] ) ) {
            $out['wordpress_login_redirect_target'] = self::sanitize_wordpress_login_redirect_target( $in['wordpress_login_redirect_target'] );
        }
        $out = self::connect_auth_page_urls( $out );
        if ( ! $importing && ( empty( $in['redirect_wordpress_auth_to_hmdia_present'] )
            || ( empty( $current['redirect_wordpress_auth_to_hmdia'] ) && ! self::admin_login_page_ready( self::admin_auth_page_status( $out ) ) ) ) ) {
            $out['redirect_wordpress_auth_to_hmdia'] = ! empty( $current['redirect_wordpress_auth_to_hmdia'] ) ? 1 : 0;
        }

        // Use the pending Page Setup values, including an unchecked redirect toggle.
        $protected_page_ids = isset( $in['protected_page_ids'] ) && is_array( $in['protected_page_ids'] ) ? $in['protected_page_ids'] : array();
        $clean_protected_page_ids = array();
        $access_settings = $importing ? $current : $out;
        foreach ( array_slice( $protected_page_ids, 0, 500 ) as $protected_page_id ) {
            if ( ! is_scalar( $protected_page_id ) ) {
                continue;
            }
            $protected_page_id = absint( $protected_page_id );
            $protected_page    = $protected_page_id ? get_post( $protected_page_id ) : null;
            if ( ! ( $protected_page instanceof WP_Post )
                || 'page' !== $protected_page->post_type
                || 'publish' !== get_post_status( $protected_page ) ) {
                continue;
            }
            if ( class_exists( 'HMDIA_Registration_Access_Control' )
                && ( HMDIA_Registration_Access_Control::is_public_auth_page( $protected_page, $access_settings )
                    || HMDIA_Registration_Access_Control::is_account_page( $protected_page, $access_settings ) ) ) {
                continue;
            }
            $clean_protected_page_ids[] = $protected_page_id;
        }
        $out['protected_page_ids'] = array_values( array_unique( $clean_protected_page_ids ) );

        // These links are rendered only when their matching form option is on.
        // Reject incomplete or crafted saves before touching the stored option;
        // assigned Login/Registration pages have already had a chance to seed
        // their matching URLs through connect_auth_page_urls().
        $form_url_validation_error = '';
        $required_form_urls = array(
            array( 'toggle' => 'reg_terms_enabled', 'url' => 'reg_terms_url', 'code' => 'reg_terms_url_required' ),
            array( 'toggle' => 'reg_show_login_prompt', 'url' => 'reg_login_url', 'code' => 'reg_login_url_required' ),
            array( 'toggle' => 'login_show_register_prompt', 'url' => 'login_register_url', 'code' => 'login_register_url_required' ),
        );
        foreach ( $required_form_urls as $required_form_url ) {
            if ( empty( $out[ $required_form_url['toggle'] ] )
                || ( isset( $preserved_form_destinations[ $required_form_url['url'] ] ) && ! empty( $current[ $required_form_url['toggle'] ] ) ) ) {
                continue;
            }
            $required_url = isset( $out[ $required_form_url['url'] ] ) ? trim( (string) $out[ $required_form_url['url'] ] ) : '';
            $required_scheme = $required_url ? strtolower( (string) wp_parse_url( $required_url, PHP_URL_SCHEME ) ) : '';
            $required_host = $required_url ? (string) wp_parse_url( $required_url, PHP_URL_HOST ) : '';
            if ( ! $required_url || ! $required_host || ! in_array( $required_scheme, array( 'http', 'https' ), true ) ) {
                $form_url_validation_error = $required_form_url['code'];
                break;
            }
        }
        // Default-page discovery can seed an unset field, but it must leave a
        // previously saved destination alone when the administrator keeps it.
        $out = array_replace( $out, $preserved_form_destinations );

        $wordpress_login_destination_validation_error = '';
        if ( ! empty( $out['redirect_wordpress_auth_to_hmdia'] ) && (
            $importing || empty( $current['redirect_wordpress_auth_to_hmdia'] )
            || $out['wordpress_login_redirect_target'] !== $current['wordpress_login_redirect_target']
            || $out['account_page_id'] !== absint( $current['account_page_id'] )
        ) ) {
            $wordpress_login_status = self::wordpress_login_redirect_destination_status( $out );
            if ( ! empty( $wordpress_login_status['account_page'] ) ) {
                $wordpress_login_destination_validation_error = 'wordpress_login_account';
            } elseif ( empty( $wordpress_login_status['ready'] ) ) {
                $wordpress_login_destination_validation_error = 'wordpress_login_destination';
            }
        }

        $valid_account_nav = array( 'profile', 'password', 'security', 'sessions' );
        $submitted_builtin_order = isset( $in['account_builtin_nav_order'] ) && is_array( $in['account_builtin_nav_order'] )
            ? $in['account_builtin_nav_order']
            : ( is_array( $current['account_builtin_nav_order'] ) ? $current['account_builtin_nav_order'] : $valid_account_nav );
        $out['account_builtin_nav_order'] = array();
        foreach ( $submitted_builtin_order as $key ) {
            $key = sanitize_key( $key );
            if ( in_array( $key, $valid_account_nav, true ) && ! in_array( $key, $out['account_builtin_nav_order'], true ) ) {
                $out['account_builtin_nav_order'][] = $key;
            }
        }
        foreach ( $valid_account_nav as $key ) {
            if ( ! in_array( $key, $out['account_builtin_nav_order'], true ) ) {
                $out['account_builtin_nav_order'][] = $key;
            }
        }

        // Preserve legacy extension storage when its provider is unavailable or omitted.
        $out['account_navigation_visibility'] = $current['account_navigation_visibility'] ?? array();
        if ( isset( $in['account_navigation_visibility'] ) && HMDIA_Registration_Features::available( 'advanced-account-builder' ) ) {
            $out['account_navigation_visibility'] = self::sanitize_account_navigation_visibility( $in['account_navigation_visibility'], $out['account_navigation_visibility'] );
        }
        foreach ( array( 'account_custom_nav_items', 'account_custom_buttons', 'account_addon_nav' ) as $extension_key ) {
            $out[ $extension_key ] = isset( $current[ $extension_key ] ) && is_array( $current[ $extension_key ] ) ? $current[ $extension_key ] : array();
        }
        $out = apply_filters( 'hmdia_registration_account_settings', $out, $in, $current, $importing );
        $out['account_custom_nav_items'] = HMDIA_Registration_Account_Routes::save_custom_slugs(
            $out['account_custom_nav_items'],
            $current['account_custom_nav_items'] ?? array(),
            $importing ? ( $in['account_custom_nav_items'] ?? array() ) : array()
        );

        if ( ! $importing && ! isset( $in['account_navigation_order'] ) ) {
            // Only a submitted shared order can change the arrangement of Account rows.
            $out['account_navigation_order']  = $current['account_navigation_order'];
            $out['account_builtin_nav_order'] = $current['account_builtin_nav_order'];
        } else {
            $valid_account_order_tokens = array( 'profile', 'password', 'security', 'sessions', 'logout' );
            // Preserve already-saved official add-on positions while an add-on is
            // temporarily inactive. Unregistered rows remain invisible and cannot
            // be introduced through POST; only previously sanitized addon tokens
            // are carried forward.
            $current_account_order = isset( $current['account_navigation_order'] ) && is_array( $current['account_navigation_order'] ) ? array_values( $current['account_navigation_order'] ) : array();
            foreach ( $current_account_order as $current_account_token ) {
                $current_account_token = is_scalar( $current_account_token ) ? sanitize_text_field( (string) $current_account_token ) : '';
                if ( preg_match( '/^(?:addon|nav|button):[a-z0-9_-]+$/', $current_account_token ) && ! in_array( $current_account_token, $valid_account_order_tokens, true ) ) {
                    $valid_account_order_tokens[] = $current_account_token;
                }
            }
            // Official add-ons may keep their own navigation token in the shared
            // Account order while Core continues to sanitize only known values.
            $addon_account_order_tokens = apply_filters( 'hmdia_account_navigation_order_tokens', array(), $out, $current );
            if ( is_array( $addon_account_order_tokens ) ) {
                foreach ( $addon_account_order_tokens as $addon_account_order_token ) {
                    if ( ! is_scalar( $addon_account_order_token ) ) {
                        continue;
                    }
                    $addon_account_order_token = sanitize_text_field( (string) $addon_account_order_token );
                    if ( '' !== $addon_account_order_token && ! in_array( $addon_account_order_token, $valid_account_order_tokens, true ) ) {
                        $valid_account_order_tokens[] = $addon_account_order_token;
                    }
                }
            }
            $submitted_account_order = isset( $in['account_navigation_order'] ) && is_array( $in['account_navigation_order'] ) ? $in['account_navigation_order'] : array();
            $separator_order = self::account_navigation_separators_enabled() ? $submitted_account_order : $current_account_order;
            $valid_account_order_tokens = array_merge( $valid_account_order_tokens, self::account_navigation_separator_tokens( $separator_order ) );
            $out['account_navigation_order'] = array();
            foreach ( $submitted_account_order as $token ) {
                if ( ! is_scalar( $token ) ) {
                    continue;
                }
                $token = sanitize_text_field( (string) $token );
                if ( in_array( $token, $valid_account_order_tokens, true ) && ! in_array( $token, $out['account_navigation_order'], true ) ) {
                    $out['account_navigation_order'][] = $token;
                }
            }
            foreach ( $valid_account_order_tokens as $token ) {
                if ( in_array( $token, $out['account_navigation_order'], true ) ) {
                    continue;
                }
                if ( preg_match( '/^(?:addon|nav|button|separator):/', $token ) ) {
                    $insert_at = false;
                    $old_index = array_search( $token, $current_account_order, true );
                    if ( false !== $old_index ) {
                        for ( $next_index = $old_index + 1, $old_count = count( $current_account_order ); $next_index < $old_count; $next_index++ ) {
                            $next_token = is_scalar( $current_account_order[ $next_index ] ) ? sanitize_text_field( (string) $current_account_order[ $next_index ] ) : '';
                            $next_position = array_search( $next_token, $out['account_navigation_order'], true );
                            if ( false !== $next_position ) {
                                $insert_at = $next_position;
                                break;
                            }
                        }
                    }
                    if ( false === $insert_at ) {
                        $logout_position = array_search( 'logout', $out['account_navigation_order'], true );
                        $insert_at = false === $logout_position ? count( $out['account_navigation_order'] ) : $logout_position;
                    }
                    array_splice( $out['account_navigation_order'], $insert_at, 0, array( $token ) );
                } else {
                    $out['account_navigation_order'][] = $token;
                }
            }
            if ( ! $importing ) {
                $out['account_navigation_order'] = self::preserve_account_navigation_positions( $out['account_navigation_order'], $current_account_order );
            }
            $out['account_builtin_nav_order'] = array_values( array_filter( $out['account_navigation_order'], function ( $token ) use ( $valid_account_nav ) {
                return in_array( $token, $valid_account_nav, true );
            } ) );
        }

        // Verification-message delivery follows the matching verification feature.
        // Enabling a verification method activates its required email automatically;
        // disabling the method deactivates that verification email.
        $out['email_registration_otp_active']  = ! empty( $out['registration_verification'] ) ? 1 : 0;
        $out['email_registration_link_active'] = ! empty( $out['registration_verification_link'] ) ? 1 : 0;
        $out['email_otp_active']               = ! empty( $out['login_verification'] ) || ( ! empty( $out['two_factor_enabled'] ) && ! empty( $out['two_factor_email_enabled'] ) ) ? 1 : 0;
        $out['email_login_link_active']        = ! empty( $out['login_verification_link'] ) ? 1 : 0;

        // Provider credentials are intentionally persistent. Inactive-provider fields
        // may be hidden in the UI, but switching provider must never erase already
        // saved keys. A submitted blank value still clears that specific key.
        foreach ( array( 'recaptcha_site_key', 'recaptcha_secret_key', 'turnstile_site_key', 'turnstile_secret_key' ) as $credential_key ) {
            $out[ $credential_key ] = array_key_exists( $credential_key, $in )
                ? sanitize_text_field( $in[ $credential_key ] )
                : sanitize_text_field( isset( $current[ $credential_key ] ) ? $current[ $credential_key ] : $d[ $credential_key ] );
        }

        $text_keys = array(
            'email_from_name','reg_title','reg_subtitle','reg_button','reg_passwordless_button','reg_login_prompt_text','reg_login_prompt_link_text','reg_terms_text','reg_terms_link_text',
            'reg_placeholder_username','reg_placeholder_first_name','reg_placeholder_last_name','reg_placeholder_phone','reg_placeholder_email','reg_placeholder_password','reg_placeholder_password_confirm',
            'login_title','login_subtitle','login_button','login_passwordless_button','login_register_prompt_text','login_register_prompt_link_text','login_lost_password_text','woo_popup_button_label',
            'login_placeholder_email','login_placeholder_username','login_placeholder_username_email','login_placeholder_phone','login_placeholder_password',
            'account_title','account_subtitle','account_profile_label','account_password_label','account_security_label','account_sessions_label','account_logout_label','account_update_profile_label','account_change_password_label','account_add_passkey_label',
            'otp_subject','registration_otp_subject','login_link_subject','registration_link_subject','registration_subject','login_subject','reset_subject','email_change_confirm_subject','email_change_requested_subject','email_change_completed_subject','password_changed_subject','password_changed_admin_subject','approval_pending_user_subject','approval_user_subject','approval_rejected_user_subject','account_deleted_user_subject','admin_registration_subject','approval_admin_subject','account_deleted_admin_subject','admin_login_subject','security_alert_subject','temporary_access_subject',
        );
        foreach ( $text_keys as $key ) {
            if ( 'password_changed_admin_subject' === $key && ! array_key_exists( $key, $in ) ) {
                $out[ $key ] = isset( $current[ $key ] ) ? sanitize_text_field( $current[ $key ] ) : $d[ $key ];
                continue;
            }
            if ( 'account_subtitle' === $key && ! array_key_exists( $key, $in ) ) {
                $out[ $key ] = isset( $current[ $key ] ) ? sanitize_text_field( $current[ $key ] ) : $d[ $key ];
                continue;
            }
            $out[ $key ] = isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : $d[ $key ];
        }
        foreach ( self::REGISTRATION_DESCRIPTION_FIELDS as $key ) {
            $out[ $key ] = self::sanitize_field_description( $in[ $key ] ?? $current[ $key ] ?? '' );
        }
        $out['reg_step_style'] = 'numbered' === ( $in['reg_step_style'] ?? $current['reg_step_style'] ) ? 'numbered' : 'progress';
        // These General presentation controls can be absent from a partial or
        // older settings form. Preserve the saved choice without changing any
        // enabled sign-in methods or their default.
        $out['login_alternate_methods_display'] = self::sanitize_alternate_methods_display( array_key_exists( 'login_alternate_methods_display', $in ) ? $in['login_alternate_methods_display'] : $current['login_alternate_methods_display'] );
        $out['login_alternate_methods_label'] = self::sanitize_alternate_methods_label( array_key_exists( 'login_alternate_methods_label', $in ) ? $in['login_alternate_methods_label'] : $current['login_alternate_methods_label'] );
        $out['login_alternate_methods_per_row'] = self::sanitize_alternate_methods_per_row( array_key_exists( 'login_alternate_methods_per_row', $in ) ? $in['login_alternate_methods_per_row'] : $current['login_alternate_methods_per_row'] );
        $sms_otp_message = isset( $in['sms_otp_message'] ) ? sanitize_text_field( $in['sms_otp_message'] ) : ( isset( $current['sms_otp_message'] ) ? sanitize_text_field( $current['sms_otp_message'] ) : $d['sms_otp_message'] );
        $sms_otp_message = function_exists( 'mb_substr' ) ? mb_substr( $sms_otp_message, 0, 480 ) : substr( $sms_otp_message, 0, 480 );
        $out['sms_otp_message'] = '' !== $sms_otp_message && false !== strpos( $sms_otp_message, '{code}' ) ? $sms_otp_message : $d['sms_otp_message'];

        // Keep values for Account controls that are intentionally no longer shown
        // in the designer instead of silently resetting an existing site's styling
        // whenever another setting is saved.
        foreach ( array(
            'account_update_profile_label', 'account_change_password_label', 'account_add_passkey_label',
            'account_nav_width',
            'account_title_font_size', 'account_title_color', 'account_heading_font_size', 'account_background', 'account_card_background', 'account_text', 'account_muted', 'account_border', 'account_radius', 'account_padding', 'account_gap', 'account_nav_font_size', 'account_nav_font_weight', 'account_nav_background', 'account_nav_text', 'account_nav_active_background', 'account_nav_active_text',
            'account_field_label_font_size', 'account_field_label_font_weight', 'account_field_label_color',
            'account_field_font_size', 'account_field_font_weight', 'account_field_background', 'account_field_text',
            'account_field_border_width', 'account_field_border', 'account_field_radius',
            'account_primary', 'account_primary_hover', 'account_primary_text',
            'account_button_font_size', 'account_button_font_weight', 'account_button_border_width',
            'account_button_border_color', 'account_button_radius',
            'account_secondary_background', 'account_secondary_text', 'account_danger',
        ) as $hidden_account_key ) {
            $out[ $hidden_account_key ] = array_key_exists( $hidden_account_key, $stored ) ? $stored[ $hidden_account_key ] : $d[ $hidden_account_key ];
        }

        foreach ( array( 'email_footer','otp_body','registration_otp_body','login_link_body','registration_link_body','registration_body','login_body','reset_body','email_change_confirm_body','email_change_requested_body','email_change_completed_body','password_changed_body','password_changed_admin_body','approval_pending_user_body','approval_user_body','approval_rejected_user_body','account_deleted_user_body','admin_registration_body','approval_admin_body','account_deleted_admin_body','admin_login_body','security_alert_body','temporary_access_body' ) as $key ) {
            if ( in_array( $key, array( 'password_changed_admin_body', 'email_footer' ), true ) && ! array_key_exists( $key, $in ) ) {
                $out[ $key ] = isset( $current[ $key ] ) ? wp_kses_post( $current[ $key ] ) : $d[ $key ];
                continue;
            }
            $out[ $key ] = isset( $in[ $key ] ) ? wp_kses_post( $in[ $key ] ) : $d[ $key ];
        }
        // Retain historical CSS for recovery, but never accept new CSS or render it.
        foreach ( array( 'custom_css', 'account_custom_css' ) as $retired_key ) {
            if ( array_key_exists( $retired_key, $stored ) ) {
                $out[ $retired_key ] = $stored[ $retired_key ];
            }
        }

        // Pro-only Security controls must not be altered by a crafted settings
        // request while the installation has no active license.
        $out['signin_email_code_free_configured'] = empty( $current['signin_email_code_free_configured'] ) ? 0 : 1;
        $out['signin_magic_link_free_configured'] = empty( $current['signin_magic_link_free_configured'] ) ? 0 : 1;
        $magic_imported = $importing && ! empty( $in['signin_magic_link_free_configured'] ) && array_key_exists( 'signin_magic_link_enabled', $in );
        $magic_posted = ! $importing && ( '1' === (string) ( $in['signin_email_code_enabled_present'] ?? '' ) || array_key_exists( 'signin_magic_link_enabled', $in ) );
        $preserve_passkey_default = false;
        $requested_signin_default = sanitize_key( (string) ( $in['default_signin_method'] ?? '' ) );
        $signin_choice_imported = $importing && ! empty( $in['signin_email_code_free_configured'] ) && array_key_exists( 'signin_email_code_enabled', $in );
        $signin_choice_posted = ! $importing && ( '1' === (string) ( $in['signin_email_code_enabled_present'] ?? '' ) || array_key_exists( 'signin_email_code_enabled', $in ) );
        if ( class_exists( 'HMDIA_Registration_Features' ) && ! HMDIA_Registration_Features::pro_enabled() ) {
            foreach ( array(
                'security_alert_enabled','security_alert_email','security_alert_max_attempts','security_alert_period_minutes',
                'admin_session_duration','admin_session_unit','user_session_duration','user_session_unit','session_expiry_warning_enabled','session_expiry_warning_seconds',
                'login_verification','login_verification_link','user_login_email','admin_login_notify',
                'email_otp_active','email_login_link_active','email_login_active','email_admin_login_active',
                'admin_login_subject','admin_login_body','temporary_access_subject','temporary_access_body',
                'passwordless_enabled','passwordless_method','primary_authentication','signin_sms_enabled',
                'passkey_passwordless_enabled',
                'twilio_account_sid','twilio_auth_token','twilio_from_number','sms_otp_message','online_status_tracking_interval'
            ) as $pro_key ) {
                $out[ $pro_key ] = array_key_exists( $pro_key, $current ) ? $current[ $pro_key ] : $d[ $pro_key ];
            }
            // Preserve dormant Pro choices until the administrator opts in from Core.
            if ( $magic_imported || ( $magic_posted && ( $out['signin_magic_link_free_configured'] || $out['signin_magic_link_enabled'] ) ) ) {
                $out['signin_magic_link_free_configured'] = 1;
            } else {
                $out['signin_magic_link_enabled'] = $current['signin_magic_link_enabled'];
            }
            $magic_selected = $out['signin_magic_link_free_configured'] && $out['signin_magic_link_enabled'];
            if ( $signin_choice_imported || ( $signin_choice_posted && ( $out['signin_email_code_free_configured'] || $out['signin_email_code_enabled'] || $magic_selected ) ) ) {
                $out['signin_email_code_free_configured'] = 1;
                $current_default = $current['default_signin_method'];
                $retain_paid_default = ( in_array( $current_default, array( 'sms_code', 'passkey' ), true )
                    || ( 'magic_link' === $current_default && ! $out['signin_magic_link_free_configured'] ) )
                    && $requested_signin_default === self::get( 'default_signin_method' );
                $out['default_signin_method'] = in_array( $requested_signin_default, array( 'password', 'email_code', 'magic_link' ), true ) && ! $retain_paid_default
                    ? $requested_signin_default
                    : $current_default;
            } else {
                foreach ( array( 'signin_password_enabled', 'signin_email_code_enabled', 'default_signin_method' ) as $signin_key ) {
                    $out[ $signin_key ] = $current[ $signin_key ];
                }
            }
            $preserve_passkey_default = 'passkey' === $out['default_signin_method'];
            // Keep paid method settings while their controls are unavailable.
            foreach ( array( 'two_factor_passkey_enabled', 'two_factor_sms_enabled' ) as $paid_factor ) {
                $out[ $paid_factor ] = $current[ $paid_factor ];
            }
            $free_email_available = HMDIA_Registration_Features::available( 'email-two-factor' );
            $free_totp_available = HMDIA_Registration_Features::available( 'authenticator-two-factor' );
            if ( ! $free_email_available ) {
                $out['two_factor_email_enabled'] = $current['two_factor_email_enabled'];
            }
            if ( ! $free_totp_available ) {
                $out['two_factor_totp_enabled'] = $current['two_factor_totp_enabled'];
            }
            if ( ! $free_email_available && ! $free_totp_available ) {
                foreach ( array( 'two_factor_required_roles', 'two_factor_grace_enabled', 'two_factor_grace_days', 'two_factor_no_enrollment_deadline' ) as $factor_key ) {
                    $out[ $factor_key ] = $current[ $factor_key ];
                }
            }
        } elseif ( $signin_choice_imported || ( $signin_choice_posted && $out['signin_email_code_enabled']
            && ( empty( $current['signin_email_code_enabled'] ) || ( 'email_code' === $requested_signin_default && 'email_code' !== $current['default_signin_method'] ) ) ) ) {
            $out['signin_email_code_free_configured'] = 1;
        }

        if ( $magic_imported || ( $magic_posted && $out['signin_magic_link_enabled']
            && ( empty( $current['signin_magic_link_enabled'] ) || ( 'magic_link' === $requested_signin_default && 'magic_link' !== $current['default_signin_method'] ) ) ) ) {
            $out['signin_magic_link_free_configured'] = 1;
        }
        // Authentication policy is authoritative after license presentation gates.
        // The legacy Core flag never activates the provider-owned primary method.
        $out['passkey_passwordless_enabled'] = 0;
        $registration_method = isset( $out['registration_method'] ) ? sanitize_key( (string) $out['registration_method'] ) : 'password';
        if ( ! in_array( $registration_method, array( 'password', 'email_code', 'magic_link', 'sms_code' ), true ) ) {
            $registration_method = 'password';
        }
        if ( class_exists( 'HMDIA_Registration_Features' ) && ! HMDIA_Registration_Features::pro_enabled() && 'password' !== $registration_method ) {
            // Passwordless/phone Registration models are Pro-only. Preserve an
            // older paid configuration in storage, but crafted Free-tier saves
            // cannot activate a paid registration model.
            $saved_registration_method = isset( $current['registration_method'] ) ? sanitize_key( (string) $current['registration_method'] ) : 'password';
            $registration_method = in_array( $saved_registration_method, array( 'email_code', 'magic_link', 'sms_code' ), true ) ? $saved_registration_method : 'password';
        }
        $out['registration_method'] = $registration_method;
        if ( 'email_code' === $registration_method ) {
            $out['registration_verification_method'] = 'email_otp';
            $out['registration_verification'] = 1;
            $out['registration_verification_link'] = 0;
            $out['registration_verification_sms'] = 0;
        } elseif ( 'magic_link' === $registration_method ) {
            $out['registration_verification_method'] = 'magic_link';
            $out['registration_verification'] = 0;
            $out['registration_verification_link'] = 1;
            $out['registration_verification_sms'] = 0;
        } elseif ( 'sms_code' === $registration_method ) {
            $out['registration_verification_method'] = 'sms_otp';
            $out['registration_verification'] = 0;
            $out['registration_verification_link'] = 0;
            $out['registration_verification_sms'] = 1;
        }

        $signin_policy = self::normalize_signin_policy(
            ! empty( $out['signin_password_enabled'] ),
            ! empty( $out['signin_email_code_enabled'] ),
            ! empty( $out['signin_magic_link_enabled'] ),
            ! empty( $out['signin_sms_enabled'] ),
            isset( $out['default_signin_method'] ) ? $out['default_signin_method'] : 'password',
            $passkey_default_available
        );
        foreach ( $signin_policy as $signin_key => $signin_value ) {
            $out[ $signin_key ] = $signin_value;
        }

        $out['primary_authentication'] = 'sms_code' === $out['default_signin_method']
            ? 'sms_otp'
            : ( 'email_code' === $out['default_signin_method'] ? 'email_otp' : ( 'magic_link' === $out['default_signin_method'] ? 'magic_link' : 'password' ) );
        $out['passwordless_enabled'] = empty( $out['signin_password_enabled'] ) ? 1 : 0;
        $out['passwordless_method'] = ! empty( $out['passwordless_enabled'] )
            ? ( 'sms_code' === $out['default_signin_method'] ? 'sms' : ( 'magic_link' === $out['default_signin_method'] ? 'link' : 'code' ) )
            : '';
        $out['login_verification']      = ! empty( $out['signin_email_code_enabled'] ) ? 1 : 0;
        $out['login_verification_link'] = ! empty( $out['signin_magic_link_enabled'] ) ? 1 : 0;

        // An inactive provider must not discard an existing paid default during
        // an unrelated Free save. Effective reads still choose a usable fallback.
        if ( $preserve_passkey_default ) {
            $out['default_signin_method'] = 'passkey';
        }

        $general_policy = apply_filters( 'hmdia_registration_general_settings_policy', $out, $general_addon_values, $current );
        if ( is_wp_error( $general_policy ) ) { $this->general_addon_save_error( $general_policy ); }
        if ( ! is_array( $general_policy ) || ! HMDIA_Registration_Security::validate_data_tree( $general_policy ) ) {
            $this->general_addon_save_error( new WP_Error( 'general_addon_policy', __( 'The sign-in settings could not be validated. No settings were changed.', 'hmdia-login-registration' ) ) );
        }
        $out = $general_policy;

        // Enabled two-factor authentication needs a method. Only the required policy needs a role.
        $two_factor_validation_error = '';
        $two_factor_is_pro = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_enabled();
        $two_factor_method_keys = $two_factor_is_pro ? array( 'two_factor_passkey_enabled', 'two_factor_sms_enabled', 'two_factor_email_enabled' ) : array();
        if ( ! $two_factor_is_pro && HMDIA_Registration_Features::available( 'email-two-factor' ) ) {
            $two_factor_method_keys[] = 'two_factor_email_enabled';
        }
        if ( HMDIA_Registration_Features::available( 'authenticator-two-factor' ) ) {
            $two_factor_method_keys[] = 'two_factor_totp_enabled';
        }
        $two_factor_policy_keys = array( 'two_factor_enabled', 'two_factor_email_enabled', 'two_factor_totp_enabled', 'two_factor_required_roles', 'two_factor_grace_enabled', 'two_factor_grace_days', 'two_factor_no_enrollment_deadline' );
        $two_factor_policy_changed = false;
        foreach ( $two_factor_policy_keys as $policy_key ) {
            if ( $out[ $policy_key ] != $current[ $policy_key ] ) { $two_factor_policy_changed = true; break; }
        }
        if ( $two_factor_method_keys && ! empty( $out['two_factor_enabled'] ) && ( $two_factor_is_pro || $two_factor_policy_changed || 'required' === $two_factor_policy ) ) {
            $has_two_factor_method = false;
            foreach ( $two_factor_method_keys as $method_key ) {
                if ( ! empty( $out[ $method_key ] ) ) {
                    $has_two_factor_method = true;
                    break;
                }
            }
            if ( ! $has_two_factor_method ) {
                $two_factor_validation_error = 'two_factor_method';
            } elseif ( 'required' === $two_factor_policy && empty( $out['two_factor_required_roles'] ) ) {
                $two_factor_validation_error = 'two_factor_requirements';
            }
        }
        $protected_page_validation_error = ! empty( $out['protected_page_ids'] )
            && 'roles' === $out['protected_page_access_mode']
            && empty( $out['protected_page_roles'] );
        $out['email_otp_active'] = ! empty( $out['login_verification'] ) || ( ! empty( $out['two_factor_enabled'] ) && ! empty( $out['two_factor_email_enabled'] ) ) ? 1 : 0;

        // Keep the historical delivery flags synchronized for backwards
        // compatibility with integrations that may still read those option keys.
        $out['user_registration_email']   = ! empty( $out['email_registration_active'] ) ? 1 : 0;
        $out['user_login_email']          = ! empty( $out['email_login_active'] ) ? 1 : 0;
        $out['admin_registration_notify'] = ! empty( $out['email_admin_registration_active'] ) ? 1 : 0;
        $out['admin_login_notify']        = ! empty( $out['email_admin_login_active'] ) ? 1 : 0;

        if ( $importing ) {
            foreach ( self::portable_excluded_settings() as $local_key ) {
                if ( array_key_exists( $local_key, $current ) ) {
                    $out[ $local_key ] = $current[ $local_key ];
                }
            }
        }

        if ( $two_factor_validation_error ) {
            $this->redirect_back( 'general', 'validation_error', $two_factor_validation_error );
        }
        if ( $wordpress_login_destination_validation_error ) {
            $this->redirect_back( 'general', 'validation_error', $wordpress_login_destination_validation_error );
        }
        if ( $protected_page_validation_error ) {
            $this->redirect_back( 'general', 'validation_error', 'protected_page_roles' );
        }
        if ( $form_url_validation_error ) {
            $this->redirect_back( 'forms', 'validation_error', $form_url_validation_error );
        }

        $form_result = HMDIA_Registration_Forms::collect( $out, $in, $stored, $importing );
        if ( is_wp_error( $form_result ) ) {
            $this->general_addon_save_error( $form_result );
        }

        if ( ! $importing ) {
            $mail_result = HMDIA_Registration_Form_Emails::collect( $out, $in, $stored, $d );
            if ( is_wp_error( $mail_result ) ) {
                $this->general_addon_save_error( $mail_result );
            }
        }
        $this->validate_two_factor_method_changes( $out, $current );

        $protected_settings = HMDIA_Registration_Secrets::encrypt_settings( $out );
        if ( is_wp_error( $protected_settings ) ) {
            $this->redirect_back( $active_tab, 'validation_error', 'secret_encryption' );
        }
        $out = $protected_settings;
        if ( 'tools' === $active_tab && isset( $in['trusted_proxy_mode'] ) ) {
            $proxy_saved = HMDIA_Registration_Security::set_proxy_config( $in['trusted_proxy_mode'], isset( $in['trusted_proxy_ranges'] ) ? $in['trusted_proxy_ranges'] : '' );
            if ( is_wp_error( $proxy_saved ) ) { $this->redirect_back( $active_tab, 'validation_error', 'trusted_proxy' ); }
        }

        $out['uninstall_pages'] = ! empty( $out['uninstall_cleanup'] ) && ! empty( $out['uninstall_pages'] ) ? 1 : 0;
        do_action( 'hmdia_registration_before_general_addon_save', $out, $general_addon_values, $current );
        foreach ( $general_addon_values as $general_addon_id => $general_addon_value ) {
            $general_addon_sections = $this->general_addon_sections();
            $general_addon_saved = call_user_func( $general_addon_sections[ $general_addon_id ]['save_callback'], $general_addon_value );
            if ( is_wp_error( $general_addon_saved ) ) {
                $this->general_addon_save_error( $general_addon_saved );
            }
        }
        if ( $contact_email_update ) {
            $contact_email_saved = HMDIA_Registration_Contact_Emails::save_update( $contact_email_update );
            if ( is_wp_error( $contact_email_saved ) ) {
                $this->general_addon_save_error( $contact_email_saved );
            }
        }
        if ( $importing ) {
            $import_saved = HMDIA_Registration_Form_Flow_Portability::commit_import( $out );
            $this->check_two_factor_method_write();
            if ( is_wp_error( $import_saved ) ) { $this->general_addon_save_error( $import_saved ); }
        } else {
            update_option( 'hmdia_registration_settings', $out );
            $this->check_two_factor_method_write();
        }
        do_action( 'hmdia_settings_saved', $out, $in, $active_tab );
        $extension_save_error = apply_filters( 'hmdia_registration_settings_extension_save_error', null );
        if ( is_wp_error( $extension_save_error ) ) { $this->general_addon_save_error( $extension_save_error ); }
        if ( class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
            $design_result = HMDIA_Registration_Form_Design_Templates::last_save_result();
            if ( is_wp_error( $design_result ) ) {
                $this->form_design_save_error( $design_result );
            }
        }
        self::sync_uninstall_cleanup_preference( ! empty( $out['uninstall_cleanup'] ), ! empty( $out['uninstall_pages'] ) );
        // Keep the per-user sav_passwordless_account marker until that user
        // actually creates or resets a password. Registration method is now
        // independent from the site's sign-in methods.
        self::clear_cache();
        $this->redirect_back( $active_tab, $importing ? 'imported' : 'updated' );
    }
}

