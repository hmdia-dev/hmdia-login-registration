<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * One-time settings migrations kept outside the main Settings controller.
 * The unified schema-version gate means this code is touched only on upgrades.
 */
trait HMDIA_Registration_Settings_Migrations {
    private static function maybe_run_migrations() {
        $current = absint( get_option( 'hmdia_registration_schema_version', 0 ) );
        if ( $current >= self::SCHEMA_VERSION ) {
            return;
        }

        // A truly fresh activation includes the plugin file before WordPress
        // fires its registered activation callbacks. Running legacy migrations
        // at that moment can create sav_settings too early, which makes the
        // activation callback misclassify the install as an upgrade and skip
        // the first-run Setup Wizard. When neither the settings option nor a
        // schema marker exists, leave the database untouched until activate().
        // Fresh installs already receive current defaults, so they do not need
        // historical migrations at all.
        if ( 0 === $current && false === get_option( 'hmdia_registration_settings', false ) ) {
            return;
        }

        // Run only migrations newer than the schema already installed. Legacy
        // marker options are intentionally deleted after an upgrade, so using
        // those markers alone would cause old migrations to run again on every
        // future release. Some of those old migrations resolve page URLs and
        // are not safe during active-plugin file loading.
        if ( $current < 19374 ) { self::maybe_upgrade_19374(); }
        if ( $current < 19339 ) { self::maybe_upgrade_19339(); }
        if ( $current < 19327 ) { self::maybe_upgrade_19327(); }
        if ( $current < 19323 ) { self::maybe_upgrade_19323(); }
        if ( $current < 19322 ) { self::maybe_upgrade_19322(); }
        if ( $current < 19303 ) { self::maybe_upgrade_19303(); }
        if ( $current < 19319 ) { self::maybe_upgrade_19319(); }
        if ( $current < 19312 ) { self::maybe_upgrade_19312(); }
        if ( $current < 19309 ) { self::maybe_upgrade_19309(); }
        if ( $current < 19299 ) { self::maybe_upgrade_19299(); }
        if ( $current < 19272 ) { self::maybe_upgrade_19272(); }
        if ( $current < 19267 ) { self::maybe_upgrade_19267(); }
        if ( $current < 19266 ) { self::maybe_upgrade_19266(); }
        if ( $current < 19207 ) { self::maybe_upgrade_19207(); }
        if ( $current < 19178 ) { self::maybe_upgrade_19178(); }
        if ( $current < 19167 ) { self::maybe_upgrade_19167(); }
        if ( $current < 19166 ) { self::maybe_upgrade_19166(); }
        if ( $current < 19164 ) { self::maybe_upgrade_19164(); }
        if ( $current < 19123 ) { self::maybe_upgrade_19123(); }
        if ( $current < 19121 ) { self::maybe_upgrade_19121(); }
        if ( $current < 19120 ) { self::maybe_upgrade_19120(); }
        if ( $current < 19113 ) { self::maybe_upgrade_19113(); }
        if ( $current < 1993 )  { self::maybe_upgrade_1993(); }
        if ( $current < 1992 )  { self::maybe_upgrade_1992(); }
        if ( $current < 1991 )  { self::maybe_upgrade_1991(); }
        if ( $current < 19146 ) { self::maybe_upgrade_19146(); }

        // Migrations that resolve page URLs must wait until init, after the
        // WordPress rewrite globals exist. This prevents get_permalink() /
        // url_to_postid() from touching a null $wp_rewrite during plugin load.
        add_action( 'init', array( __CLASS__, 'finish_schema_migration' ), 1 );
    }

    /** 2.0: encrypt commercial/CAPTCHA credentials already stored by 1.x. */
    private static function maybe_upgrade_20000() {
        if ( ! class_exists( 'HMDIA_Registration_Secrets' ) ) {
            return;
        }
        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            // Fresh 2.0 installs enable the built-in honeypot by default. An
            // upgraded 1.x site keeps its previous behavior until the admin
            // explicitly enables this new layer.
            if ( ! array_key_exists( 'honeypot_enabled', $settings ) ) {
                $settings['honeypot_enabled'] = 0;
            }
            foreach ( array( 'license_key', 'recaptcha_secret_key', 'turnstile_secret_key' ) as $secret_key ) {
                if ( ! empty( $settings[ $secret_key ] ) ) {
                    $encrypted = HMDIA_Registration_Secrets::encrypt( (string) $settings[ $secret_key ] );
                    if ( ! is_wp_error( $encrypted ) ) { $settings[ $secret_key ] = $encrypted; }
                }
            }
            update_option( 'hmdia_registration_settings', $settings );
        }
        $license_state = HMDIA_Registration_Compatibility::get_option( 'hmdia_registration_license_state', array() );
        if ( is_array( $license_state ) && ! empty( $license_state['license_key'] ) ) {
            $encrypted = HMDIA_Registration_Secrets::encrypt( (string) $license_state['license_key'] );
            if ( ! is_wp_error( $encrypted ) ) { $license_state['license_key'] = $encrypted; }
            update_option( 'hmdia_registration_license_state', $license_state, false );
        }
        self::clear_cache();
    }

    /**
     * 2.0.2 separates wp-login.php redirection from the four optional HMDIA
     * pages. Preserve an enabled existing setup by using its published Login
     * page as the new dedicated destination when possible.
     */
    private static function maybe_upgrade_20002() {
        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        if ( array_key_exists( 'wordpress_login_redirect_target', $settings ) ) {
            return;
        }

        $target = '';
        if ( ! empty( $settings['redirect_wordpress_auth_to_hmdia'] ) ) {
            $login_page_id = isset( $settings['login_page_id'] ) ? absint( $settings['login_page_id'] ) : 0;
            if ( $login_page_id && 'page' === get_post_type( $login_page_id ) && 'publish' === get_post_status( $login_page_id ) ) {
                $target = 'page:' . $login_page_id;
            }
        }
        $settings['wordpress_login_redirect_target'] = $target;
        update_option( 'hmdia_registration_settings', $settings );
        self::clear_cache();
    }

    /** 2.0.25 adds Pro registration redirects by role and retires Previous page destinations. */
    private static function maybe_upgrade_20025() {
        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $defaults = self::defaults();
        $changed  = false;

        foreach ( array( 'redirect_after_registration_type', 'redirect_after_login_type', 'redirect_after_logout_type' ) as $type_key ) {
            if ( isset( $settings[ $type_key ] ) && 'previous' === sanitize_key( (string) $settings[ $type_key ] ) ) {
                $settings[ $type_key ] = 'none';
                $changed = true;
            }
        }

        foreach ( array( 'registration_role_redirect_types', 'login_role_redirect_types' ) as $role_types_key ) {
            if ( isset( $settings[ $role_types_key ] ) && is_array( $settings[ $role_types_key ] ) ) {
                foreach ( $settings[ $role_types_key ] as $role_key => $type ) {
                    if ( 'previous' === sanitize_key( (string) $type ) ) {
                        $settings[ $role_types_key ][ $role_key ] = 'none';
                        $changed = true;
                    }
                }
            }
        }

        foreach ( array( 'registration_role_redirects_enabled', 'registration_role_redirects', 'registration_role_redirect_types', 'registration_role_redirect_page_ids' ) as $setting_key ) {
            if ( ! array_key_exists( $setting_key, $settings ) ) {
                $settings[ $setting_key ] = $defaults[ $setting_key ];
                $changed = true;
            }
        }

        if ( $changed ) {
            update_option( 'hmdia_registration_settings', $settings );
            self::clear_cache();
        }
    }

    /** 2.0.26 adds an opt-in popup-only redirect layer with global fallback. */
    private static function maybe_upgrade_20026() {
        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $changed = false;
        foreach ( array(
            'woo_popup_login_redirect_type'    => 'global',
            'woo_popup_login_redirect_page_id' => 0,
            'woo_popup_login_redirect_url'     => '',
        ) as $key => $value ) {
            if ( ! array_key_exists( $key, $settings ) ) {
                $settings[ $key ] = $value;
                $changed = true;
            }
        }
        if ( $changed ) {
            update_option( 'hmdia_registration_settings', $settings );
            self::clear_cache();
        }
    }

    /**
     * 2.0.29 repairs the narrow 2.0.28 Email-designer save regression.
     *
     * The Contact admin preview accidentally closed the surrounding Settings
     * form in browser-parsed HTML. A 2.0.28 save therefore submitted neither
     * Logo nor Footer and the generic checkbox sanitizer stored both as off.
     * Limit recovery to installations that demonstrably saved the new Contact
     * settings and lost both sections together in that exact schema release.
     */
    private static function maybe_upgrade_20029() {
        $contact_settings = get_option( 'hmdia_registration_contact_form_settings', false );
        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( ! is_array( $contact_settings ) || ! is_array( $settings ) || ! array_key_exists( 'captcha_contact', $settings ) ) {
            return;
        }
        if ( array_key_exists( 'email_logo_enabled', $settings ) && array_key_exists( 'email_footer_enabled', $settings ) && empty( $settings['email_logo_enabled'] ) && empty( $settings['email_footer_enabled'] ) ) {
            $settings['email_logo_enabled']   = 1;
            $settings['email_footer_enabled'] = 1;
            update_option( 'hmdia_registration_settings', $settings );
            self::clear_cache();
        }
    }

    public static function finish_schema_migration() {
        if ( absint( get_option( 'hmdia_registration_schema_version', 0 ) ) >= self::SCHEMA_VERSION ) {
            return;
        }
        $current = absint( get_option( 'hmdia_registration_schema_version', 0 ) );
        if ( 20028 === $current ) {
            self::maybe_upgrade_20029();
        }
        if ( $current < 20026 ) {
            self::maybe_upgrade_20026();
        }
        if ( $current < 20025 ) {
            self::maybe_upgrade_20025();
        }
        if ( $current < 20002 ) {
            self::maybe_upgrade_20002();
        }
        if ( $current < 20000 ) {
            self::maybe_upgrade_20000();
        }
        if ( $current < 19398 ) {
            self::maybe_upgrade_19398();
        }
        if ( $current < 19397 ) {
            self::maybe_upgrade_19397();
        }
        if ( $current < 19145 ) {
            self::maybe_upgrade_19145();
        }
        if ( $current < 19172 ) {
            self::maybe_upgrade_19172();
        }

        // Remove settings from retired Registration Access experiments so old
        // installations do not carry dead invitation/domain configuration forever.
        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $retired_keys = array(
                'registration_allowed_domains',
                'registration_blocked_domains',
                'registration_block_disposable',
                'registration_invite_codes',
            );
            $changed = false;
            foreach ( $retired_keys as $retired_key ) {
                if ( array_key_exists( $retired_key, $settings ) ) {
                    unset( $settings[ $retired_key ] );
                    $changed = true;
                }
            }
            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
            }
        }

        // 2.0.33 centralizes form appearance in reusable templates. Capture
        // each existing design only after every older design migration has
        // finished, and never overwrite an already-created template library.
        if ( $current < 20033 && class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
            // Do not advance the schema marker if WordPress could not persist
            // the captured designs. A later request can safely retry because
            // migrate_existing() is idempotent and never overwrites a library.
            if ( ! HMDIA_Registration_Form_Design_Templates::migrate_existing() ) {
                return;
            }
        }

        // 2.0.35 lets Account Fields & Buttons share the same presentation-
        // only template library. Capture the currently rendered Account style
        // without changing any existing form assignment or Account behavior.
        if ( $current < 20035 && class_exists( 'HMDIA_Registration_Form_Design_Templates' ) ) {
            if ( ! HMDIA_Registration_Form_Design_Templates::migrate_account_assignment() ) {
                return;
            }
        }

        // 2.0.40 repairs the narrowly identified Contact Form field-key
        // corruption without changing custom fields or any authentication data.
        if ( $current < 20040 ) {
            if ( ! class_exists( 'HMDIA_Registration_Contact_Form' ) || ! HMDIA_Registration_Contact_Form::migrate_corrupted_field_keys_20040() ) {
                return;
            }
        }

        if ( $current < 20042 && ! self::maybe_upgrade_20042() ) {
            return;
        }

        update_option( 'hmdia_registration_schema_version', self::SCHEMA_VERSION, false );

        // The unified schema version replaces historical one-off marker rows.
        foreach ( array(
            'hmdia_registration_migrated_1_9_374','hmdia_registration_migrated_1_9_339','hmdia_registration_migrated_1_9_327','hmdia_registration_migrated_1_9_323','hmdia_registration_migrated_1_9_322',
            'hmdia_registration_migrated_1_9_303','hmdia_registration_migrated_1_9_319','hmdia_registration_migrated_1_9_312','hmdia_registration_migrated_1_9_309',
            'hmdia_registration_migrated_1_9_299','hmdia_registration_migrated_1_9_272','hmdia_registration_migrated_1_9_267','hmdia_registration_migrated_1_9_266',
            'hmdia_registration_migrated_1_9_207','hmdia_registration_migrated_1_9_178','hmdia_registration_migrated_1_9_172','hmdia_registration_migrated_1_9_171',
            'hmdia_registration_migrated_1_9_167','hmdia_registration_migrated_1_9_166','hmdia_registration_migrated_1_9_164','hmdia_registration_migrated_1_9_145',
            'hmdia_registration_migrated_1_9_146','hmdia_registration_migrated_1_9_123','hmdia_registration_migrated_1_9_121','hmdia_registration_migrated_1_9_120',
            'hmdia_registration_migrated_1_9_113','hmdia_registration_migrated_1_9_93','hmdia_registration_migrated_1_9_92','hmdia_registration_migrated_1_9_91'
        ) as $legacy_marker ) {
            delete_option( $legacy_marker );
        }
    }

    /**
     * Accept usernames at sign-in, remove the browser sentence from the Magic Link
     * email and keep the dashboard access of every existing role.
     */
    private static function maybe_upgrade_20042() {
        $stored   = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $stored ) ? $stored : array();

        if ( 'sms_code' !== ( $settings['registration_method'] ?? '' ) && 'email' === ( $settings['login_identity'] ?? 'email' ) ) {
            $settings['login_identity']      = 'username_email';
            $settings['login_show_username'] = 1;
        }
        if ( isset( $settings['login_link_body'] ) && is_string( $settings['login_link_body'] ) ) {
            $settings['login_link_body'] = self::remove_login_link_browser_hint( $settings['login_link_body'] );
        }

        if ( $settings !== $stored && ! update_option( 'hmdia_registration_settings', $settings ) && get_option( 'hmdia_registration_settings' ) !== $settings ) {
            return false;
        }
        self::clear_cache();
        HMDIA_Registration_Dashboard_Roles::remember_roles( false );
        return true;
    }

    private static function remove_login_link_browser_hint( $body ) {
        $hint    = preg_quote( self::LOGIN_LINK_BROWSER_HINT, '~' );
        $cleaned = preg_replace( '~\s*<p\b[^>]*>\s*(?:<(?:strong|b|span|em)\b[^>]*>\s*)*' . $hint . '\s*(?:</(?:strong|b|span|em)>\s*)*</p>~u', '', $body );
        return str_replace( self::LOGIN_LINK_BROWSER_HINT, '', is_string( $cleaned ) ? $cleaned : $body );
    }

    /**
     * v1.9.398 makes Account → Navigation → Background white by default for
     * existing installations as well as new installations.
     */
    private static function maybe_upgrade_19398() {
        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $settings['account_nav_background'] = '#ffffff';
        update_option( 'hmdia_registration_settings', $settings );
    }

    /**
     * v1.9.397 uses white page and field backgrounds in the Account designer
     * for both new and existing installations.
     */
    private static function maybe_upgrade_19397() {
        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $settings['account_background']       = '#ffffff';
        $settings['account_field_background'] = '#ffffff';
        update_option( 'hmdia_registration_settings', $settings );
    }

    /**
     * v1.9.374 adds the registration-fields summary token to the stock admin
     * notification without overwriting administrator-customized email content.
     */
    private static function maybe_upgrade_19374() {
        if ( get_option( 'hmdia_registration_migrated_1_9_374', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $old_body = '<h2>New user registration</h2><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><p><strong>Time:</strong> {time}</p><p><strong>IP:</strong> {ip}</p>';
        $new_body = '<h2>New user registration</h2><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><h3>Registration details</h3>{registration_fields}<p><strong>Time:</strong> {time}</p><p><strong>IP:</strong> {ip}</p>';
        if ( ! isset( $settings['admin_registration_body'] ) || $old_body === $settings['admin_registration_body'] ) {
            $settings['admin_registration_body'] = $new_body;
            update_option( 'hmdia_registration_settings', $settings );
            self::clear_cache();
        }
        update_option( 'hmdia_registration_migrated_1_9_374', 1, false );
    }

    /**
     * v1.9.339 simplifies Registration into three account models and aligns the
     * default login identity/fields with the selected model. Existing stored
     * email_code/magic_link values remain the runtime representation of the new
     * Passwordless choice so older registration flows stay compatible.
     */
    private static function maybe_upgrade_19339() {
        if ( get_option( 'hmdia_registration_migrated_1_9_339', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $registration = isset( $settings['registration_method'] ) ? sanitize_key( (string) $settings['registration_method'] ) : 'password';
        if ( ! in_array( $registration, array( 'password', 'email_code', 'magic_link', 'sms_code' ), true ) ) {
            $registration = 'password';
        }

        // Every Registration model now has an explicit verification path.
        if ( 'password' === $registration ) {
            $verification = isset( $settings['registration_verification_method'] ) ? sanitize_key( (string) $settings['registration_verification_method'] ) : 'none';
            if ( ! in_array( $verification, array( 'none', 'email_otp', 'magic_link' ), true ) ) {
                $verification = 'none';
            }
            $settings['registration_verification_method'] = $verification;
            $settings['registration_verification']      = 'email_otp' === $verification ? 1 : 0;
            $settings['registration_verification_link'] = 'magic_link' === $verification ? 1 : 0;
            $settings['registration_verification_sms']  = 0;
            $settings['signin_password_enabled'] = 1;
            $settings['default_signin_method']   = 'password';
            $settings['primary_authentication']  = 'password';
            $settings['passwordless_enabled']    = 0;
            $settings['passwordless_method']     = '';
            $settings['reg_show_email']          = 1;
            $settings['reg_show_password']       = 1;
            $settings['reg_show_username']       = 0;
            $settings['reg_show_first_name']     = 0;
            $settings['reg_show_last_name']      = 0;
            $settings['reg_show_phone']          = 0;
            $settings['reg_show_password_confirm'] = 0;
            $settings['login_identity']          = 'email';
            $settings['login_show_username']     = 0;
            $settings['login_show_password']     = 1;
        } elseif ( 'sms_code' === $registration ) {
            $settings['registration_verification_method'] = 'sms_otp';
            $settings['registration_verification']      = 0;
            $settings['registration_verification_link'] = 0;
            $settings['registration_verification_sms']  = 1;
            $settings['signin_password_enabled']        = 0;
            $settings['signin_email_code_enabled']      = 0;
            $settings['signin_magic_link_enabled']      = 0;
            $settings['default_signin_method']          = 'sms_code';
            $settings['primary_authentication']         = 'sms_otp';
            $settings['passwordless_enabled']           = 1;
            $settings['passwordless_method']            = 'sms';
            $settings['reg_show_email']                 = 0;
            $settings['reg_show_password']              = 0;
            $settings['reg_show_username']              = 0;
            $settings['reg_show_first_name']            = 0;
            $settings['reg_show_last_name']             = 0;
            $settings['reg_show_phone']                 = 1;
            $settings['reg_required_icon_phone']        = 1;
            $settings['reg_show_password_confirm']      = 0;
            $settings['login_identity']                 = 'phone';
            $settings['login_show_username']            = 0;
            $settings['login_show_password']            = 0;
            $settings['login_show_lost_password']       = 0;
        } else {
            $verification = 'magic_link' === $registration ? 'magic_link' : 'email_otp';
            $settings['registration_verification_method'] = $verification;
            $settings['registration_verification']      = 'email_otp' === $verification ? 1 : 0;
            $settings['registration_verification_link'] = 'magic_link' === $verification ? 1 : 0;
            $settings['registration_verification_sms']  = 0;
            $settings['signin_password_enabled']        = 0;
            if ( 'magic_link' === $registration ) {
                $settings['signin_magic_link_enabled'] = 1;
                $settings['default_signin_method'] = 'magic_link';
            } else {
                $settings['signin_email_code_enabled'] = 1;
                $settings['default_signin_method'] = 'email_code';
            }
            $settings['primary_authentication'] = 'magic_link' === $registration ? 'magic_link' : 'email_otp';
            $settings['passwordless_enabled']   = 1;
            $settings['passwordless_method']    = 'magic_link' === $registration ? 'link' : 'code';
            $settings['reg_show_email']         = 1;
            $settings['reg_show_password']      = 0;
            $settings['reg_show_username']      = 0;
            $settings['reg_show_first_name']    = 0;
            $settings['reg_show_last_name']     = 0;
            $settings['reg_show_phone']         = 0;
            $settings['reg_show_password_confirm'] = 0;
            $settings['login_identity']         = 'email';
            $settings['login_show_username']    = 0;
            $settings['login_show_password']    = 0;
            $settings['login_show_lost_password'] = 0;
        }

        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_339', 1, false );
        self::clear_cache();
    }

    /**
     * v1.9.327 removes the Account designer's per-feature Security visibility
     * controls. Keep the front-end Security area complete by restoring those
     * internal compatibility flags to enabled for every existing installation.
     */
    private static function maybe_upgrade_19327() {
        if ( get_option( 'hmdia_registration_migrated_1_9_327', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $settings['account_show_2fa']      = 1;
        $settings['account_show_passkeys'] = 1;
        $settings['account_show_recovery'] = 1;

        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_327', 1, false );
        self::clear_cache();
    }

    /**
     * v1.9.325 keeps the retired product sidebar removed and unifies Account
     * navigation/actions into one sortable sequence. Existing custom items gain
     * stable IDs so their cross-type order can be saved without changing links.
     */
    private static function maybe_upgrade_19323() {
        if ( get_option( 'hmdia_registration_migrated_1_9_323', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();

        if ( ! array_key_exists( 'account_show_logout', $settings ) ) {
            $settings['account_show_logout'] = 1;
        }
        if ( ! array_key_exists( 'account_logout_label', $settings ) ) {
            $settings['account_logout_label'] = 'Log out';
        }

        // Only change the untouched stock Sessions choice. Customized Account
        // navigation is preserved exactly as configured.
        $stock_builtin_order = array( 'profile', 'password', 'security', 'sessions' );
        if (
            isset( $settings['account_show_sessions'] )
            && 1 === absint( $settings['account_show_sessions'] )
            && ( ! isset( $settings['account_sessions_label'] ) || 'Sessions' === (string) $settings['account_sessions_label'] )
            && ( ! isset( $settings['account_builtin_nav_order'] ) || $stock_builtin_order === array_values( (array) $settings['account_builtin_nav_order'] ) )
        ) {
            $settings['account_show_sessions'] = 0;
        }

        $used_ids = array();
        foreach ( array( 'account_custom_nav_items' => 'nav', 'account_custom_buttons' => 'button' ) as $setting_key => $prefix ) {
            if ( empty( $settings[ $setting_key ] ) || ! is_array( $settings[ $setting_key ] ) ) {
                continue;
            }
            foreach ( $settings[ $setting_key ] as $index => &$item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }
                $id = isset( $item['id'] ) ? sanitize_key( (string) $item['id'] ) : '';
                if ( '' === $id || isset( $used_ids[ $id ] ) ) {
                    $seed = $prefix . '|' . $index . '|' . wp_json_encode( $item );
                    $id = $prefix . '_' . substr( md5( $seed ), 0, 10 );
                    $suffix = 2;
                    while ( isset( $used_ids[ $id ] ) ) {
                        $id = $prefix . '_' . substr( md5( $seed . '|' . $suffix ), 0, 10 );
                        $suffix++;
                    }
                }
                $item['id'] = $id;
                $used_ids[ $id ] = true;
            }
            unset( $item );
        }

        if ( empty( $settings['account_navigation_order'] ) || ! is_array( $settings['account_navigation_order'] ) ) {
            $order = isset( $settings['account_builtin_nav_order'] ) && is_array( $settings['account_builtin_nav_order'] )
                ? array_values( $settings['account_builtin_nav_order'] )
                : $stock_builtin_order;
            foreach ( (array) ( isset( $settings['account_custom_nav_items'] ) ? $settings['account_custom_nav_items'] : array() ) as $item ) {
                if ( is_array( $item ) && ! empty( $item['id'] ) ) {
                    $order[] = 'nav:' . sanitize_key( (string) $item['id'] );
                }
            }
            foreach ( (array) ( isset( $settings['account_custom_buttons'] ) ? $settings['account_custom_buttons'] : array() ) as $item ) {
                if ( is_array( $item ) && ! empty( $item['id'] ) ) {
                    $order[] = 'button:' . sanitize_key( (string) $item['id'] );
                }
            }
            $order[] = 'logout';
            $settings['account_navigation_order'] = $order;
        } elseif ( ! in_array( 'logout', $settings['account_navigation_order'], true ) ) {
            $settings['account_navigation_order'][] = 'logout';
        }

        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_323', 1, false );
        self::clear_cache();
    }

    /**
     * v1.9.322 makes Email optional only for SMS OTP Registration and updates
     * the untouched Registration field order to the new visual default.
     */
    private static function maybe_upgrade_19322() {
        if ( get_option( 'hmdia_registration_migrated_1_9_322', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        if ( ! array_key_exists( 'reg_show_email', $settings ) ) {
            $settings['reg_show_email'] = 1;
        }

        $old_order = array( 'username', 'first_name', 'last_name', 'phone', 'email', 'password', 'password_confirm' );
        $new_order = array( 'username', 'first_name', 'last_name', 'email', 'phone', 'password', 'password_confirm' );
        if ( isset( $settings['reg_field_order'] ) && is_array( $settings['reg_field_order'] ) && array_values( $settings['reg_field_order'] ) === $old_order ) {
            $settings['reg_field_order'] = $new_order;
        }

        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_322', 1, false );
        self::clear_cache();
    }

    /**
     * v1.9.303 removes the Password Requirements enable switch. Preserve
     * previously disabled policies by mapping them to the Basic preset, which
     * matches the historical eight-character baseline, then keep the internal
     * compatibility flag enabled so presets work without an extra toggle.
     */
    private static function maybe_upgrade_19303() {
        if ( get_option( 'hmdia_registration_migrated_1_9_303', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $fresh_install = empty( $settings ) && ! get_option( 'hmdia_registration_migrated_1_9_299', false );
        if ( $fresh_install ) {
            $settings['signin_password_enabled']      = 1;
            $settings['signin_email_code_enabled']    = 1;
            $settings['signin_magic_link_enabled']    = 1;
            $settings['passkey_passwordless_enabled'] = 0;
            $settings['default_signin_method']        = 'password';
            $settings['primary_authentication']       = 'password';
            $settings['registration_method']          = 'password';
            $settings['reg_show_username']            = 0;
            $settings['reg_show_password_confirm']    = 0;
        }
        if ( empty( $settings['password_policy_enabled'] ) ) {
            $settings['password_policy_preset'] = 'basic';
        }
        $settings['password_policy_enabled'] = 1;
        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_303', 1, false );
        self::clear_cache();
    }

    /**
     * v1.9.319 separates the email accent into button and code controls.
     * Refresh the Logo, Content and Footer defaults while preserving
     * customized values.
     */
    private static function maybe_upgrade_19319() {
        if ( get_option( 'hmdia_registration_migrated_1_9_319', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        if ( empty( $settings ) ) {
            update_option( 'hmdia_registration_migrated_1_9_319', 1, false );
            return;
        }

        if ( array_key_exists( 'email_primary', $settings ) ) {
            if ( ! array_key_exists( 'email_button_background', $settings ) ) {
                $settings['email_button_background'] = $settings['email_primary'];
            }
            if ( ! array_key_exists( 'email_code_text', $settings ) ) {
                $settings['email_code_text'] = $settings['email_primary'];
            }
            unset( $settings['email_primary'] );
        }

        $new_defaults = array(
            'email_button_background' => '#4f46e5',
            'email_button_text' => '#ffffff',
            'email_button_padding_top' => 8,
            'email_button_padding_right' => 20,
            'email_button_padding_bottom' => 8,
            'email_button_padding_left' => 20,
            'email_code_background' => '#f4f6fb',
            'email_code_text' => '#4f46e5',
            'email_code_padding_top' => 18,
            'email_code_padding_right' => 20,
            'email_code_padding_bottom' => 18,
            'email_code_padding_left' => 20,
            'email_code_radius_top_left' => 12,
            'email_code_radius_top_right' => 12,
            'email_code_radius_bottom_right' => 12,
            'email_code_radius_bottom_left' => 12,
        );
        foreach ( $new_defaults as $key => $value ) {
            if ( ! array_key_exists( $key, $settings ) ) {
                $settings[ $key ] = $value;
            }
        }

        $stock_changes = array(
            'email_logo_card_text' => array( '#1f2937', '#000000' ),
            'email_logo_card_padding' => array( 30, 15 ),
            'email_logo_card_padding_top' => array( 30, 15 ),
            'email_logo_card_padding_right' => array( 35, 30 ),
            'email_logo_card_padding_bottom' => array( 30, 15 ),
            'email_logo_card_padding_left' => array( 35, 30 ),
            'email_logo_card_radius' => array( 16, 15 ),
            'email_logo_card_radius_top_left' => array( 16, 15 ),
            'email_logo_card_radius_top_right' => array( 16, 15 ),
            'email_content_card_padding' => array( 36, 30 ),
            'email_content_card_padding_top' => array( 36, 30 ),
            'email_content_card_padding_right' => array( 35, 30 ),
            'email_content_card_padding_bottom' => array( 36, 30 ),
            'email_content_card_padding_left' => array( 35, 30 ),
            'email_footer_card_font_size' => array( 14, 12 ),
            'email_footer_card_padding' => array( 18, 15 ),
            'email_footer_card_padding_top' => array( 18, 15 ),
            'email_footer_card_padding_right' => array( 35, 30 ),
            'email_footer_card_padding_bottom' => array( 18, 15 ),
            'email_footer_card_padding_left' => array( 35, 30 ),
            'email_footer_card_radius' => array( 16, 15 ),
            'email_footer_card_radius_bottom_right' => array( 16, 15 ),
            'email_footer_card_radius_bottom_left' => array( 16, 15 ),
        );
        foreach ( $stock_changes as $key => $change ) {
            if ( array_key_exists( $key, $settings ) && $settings[ $key ] == $change[0] ) { // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison -- stored numeric settings may be strings.
                $settings[ $key ] = $change[1];
            }
        }

        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_319', 1, false );
        self::clear_cache();
    }

    /**
     * v1.9.312 removes the API Access Controls feature entirely. Clear legacy
     * policy values so upgrades cannot retain invisible XML-RPC/Application
     * Password restrictions after the dashboard controls are gone.
     */
    private static function maybe_upgrade_19312() {
        if ( get_option( 'hmdia_registration_migrated_1_9_312', false ) ) {
            return;
        }
        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        unset(
            $settings['api_disable_xmlrpc_auth'],
            $settings['api_application_password_policy'],
            $settings['api_application_password_blocked_roles']
        );
        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_312', 1, false );
        self::clear_cache();
    }

    /**
     * v1.9.309 removes primary passkey sign-in and aligns dependent
     * authentication methods with the selected Registration/sign-in policy.
     */
    private static function maybe_upgrade_19309() {
        if ( get_option( 'hmdia_registration_migrated_1_9_309', false ) ) {
            return;
        }
        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $settings['passkey_passwordless_enabled'] = 0;

        $registration = isset( $settings['registration_method'] ) ? sanitize_key( (string) $settings['registration_method'] ) : 'password';
        if ( ! in_array( $registration, array( 'password', 'email_code', 'magic_link', 'sms_code' ), true ) ) {
            $registration = 'password';
        }
        $settings['registration_method'] = $registration;
        $password = ! empty( $settings['signin_password_enabled'] );
        $email    = ! empty( $settings['signin_email_code_enabled'] );
        $magic    = ! empty( $settings['signin_magic_link_enabled'] );
        if ( 'password' !== $registration ) {
            $password = false;
            if ( ! $email && ! $magic ) {
                if ( 'magic_link' === $registration ) {
                    $magic = true;
                } else {
                    $email = true;
                }
            }
        } elseif ( ! $password && ! $email && ! $magic ) {
            $password = true;
        }
        $settings['signin_password_enabled']   = $password ? 1 : 0;
        $settings['signin_email_code_enabled'] = $email ? 1 : 0;
        $settings['signin_magic_link_enabled'] = $magic ? 1 : 0;

        $enabled = array();
        if ( $password ) { $enabled[] = 'password'; }
        if ( $email ) { $enabled[] = 'email_code'; }
        if ( $magic ) { $enabled[] = 'magic_link'; }
        $default = isset( $settings['default_signin_method'] ) ? sanitize_key( (string) $settings['default_signin_method'] ) : 'password';
        if ( ! in_array( $default, $enabled, true ) ) {
            $default = reset( $enabled );
        }
        $settings['default_signin_method']  = $default;
        $settings['primary_authentication'] = 'email_code' === $default ? 'email_otp' : ( 'magic_link' === $default ? 'magic_link' : 'password' );
        $settings['passwordless_enabled']   = $password ? 0 : 1;
        $settings['passwordless_method']    = $password ? '' : ( 'magic_link' === $default ? 'link' : 'code' );
        $settings['login_verification']      = $email ? 1 : 0;
        $settings['login_verification_link'] = $magic ? 1 : 0;
        if ( in_array( $registration, array( 'email_code', 'magic_link' ), true ) ) {
            $settings['two_factor_email_enabled'] = 0;
        }

        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_309', 1, false );
        self::clear_cache();
    }

    /**
     * v1.9.299 separates the single Registration method from the enabled
     * sign-in methods. Preserve the exact v1.9.298 registration behavior on
     * upgrade: Password registration when Password sign-in was enabled, or the
     * previous passwordless default method when Password sign-in was disabled.
     */
    private static function maybe_upgrade_19299() {
        if ( get_option( 'hmdia_registration_migrated_1_9_299', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        if ( ! array_key_exists( 'registration_method', $settings ) ) {
            $legacy_primary = isset( $settings['primary_authentication'] ) ? sanitize_key( (string) $settings['primary_authentication'] ) : 'password';
            $password_enabled = array_key_exists( 'signin_password_enabled', $settings )
                ? ! empty( $settings['signin_password_enabled'] )
                : 'password' === $legacy_primary;
            $default = isset( $settings['default_signin_method'] )
                ? sanitize_key( (string) $settings['default_signin_method'] )
                : ( 'magic_link' === $legacy_primary ? 'magic_link' : ( 'email_otp' === $legacy_primary ? 'email_code' : 'password' ) );

            $settings['registration_method'] = $password_enabled
                ? 'password'
                : ( 'magic_link' === $default ? 'magic_link' : 'email_code' );
            update_option( 'hmdia_registration_settings', $settings );
        }
        update_option( 'hmdia_registration_migrated_1_9_299', 1, false );
        self::clear_cache();
    }

    /**
     * Adopt the 1.9.272 defaults without overwriting explicit administrator
     * choices. Existing sites receive the Dashboard destination only when the
     * Administrator role has never been configured, and activity retention is
     * initialized to seven days only when no retention value exists yet.
     */
    private static function maybe_upgrade_19272() {
        if ( get_option( 'hmdia_registration_migrated_1_9_272', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $changed  = false;

        $types = isset( $settings['login_role_redirect_types'] ) && is_array( $settings['login_role_redirect_types'] )
            ? $settings['login_role_redirect_types']
            : array();
        if ( ! array_key_exists( 'administrator', $types ) ) {
            $types['administrator'] = 'dashboard';
            $settings['login_role_redirect_types'] = $types;
            $changed = true;
        }

        if ( ! array_key_exists( 'activity_retention_days', $settings ) ) {
            $settings['activity_retention_days'] = 7;
            $settings['activity_logging_enabled'] = 1;
            $changed = true;
        }

        if ( $changed ) {
            update_option( 'hmdia_registration_settings', $settings );
            self::clear_cache();
        }

        update_option( 'hmdia_registration_migrated_1_9_272', 1, false );
    }

    /**
     * Refresh older stock administrator-approval email bodies that may have
     * missed the 1.9.266 migration. Keep customized templates untouched while
     * ensuring the factory approval email explains where approvals are managed.
     */
    private static function maybe_upgrade_19267() {
        if ( get_option( 'hmdia_registration_migrated_1_9_267', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) && isset( $settings['approval_admin_body'] ) ) {
            $body = (string) $settings['approval_admin_body'];
            $has_guidance = false !== strpos( $body, 'HMDIA → Users → User Directory' );
            $looks_stock = false !== strpos( $body, '<h2>Registration approval required</h2>' )
                && false !== strpos( $body, '{user_name}' )
                && false !== strpos( $body, '{email}' )
                && false !== strpos( $body, '{review_url}' );

            if ( $looks_stock && ! $has_guidance ) {
                $guidance = '<p>This registration is waiting for approval. Open <strong>HMDIA → Users → User Directory</strong> to approve or reject the account.</p>';
                $button_patterns = array(
                    '<p><a class="sav-button" href="{review_url}">Review registration</a></p>',
                    '<p><a class="sav-button" href="{review_url}">Open User Directory</a></p>',
                );
                $inserted = false;
                foreach ( $button_patterns as $button ) {
                    if ( false !== strpos( $body, $button ) ) {
                        $body = str_replace( $button, $guidance . '<p><a class="sav-button" href="{review_url}">Open User Directory</a></p>', $body );
                        $inserted = true;
                        break;
                    }
                }
                if ( ! $inserted ) {
                    $body .= $guidance . '<p><a class="sav-button" href="{review_url}">Open User Directory</a></p>';
                }
                $settings['approval_admin_body'] = $body;
                update_option( 'hmdia_registration_settings', $settings );
                self::clear_cache();
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_267', 1, false );
    }

    /**
     * Refresh the stock Admin Approval email copy so existing installations
     * receive the User Directory guidance without overwriting customized mail.
     */
    private static function maybe_upgrade_19266() {
        if ( get_option( 'hmdia_registration_migrated_1_9_266', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $old_body = '<h2>Registration approval required</h2><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><p><strong>Time:</strong> {time}</p><p><strong>IP:</strong> {ip}</p><p><a class="sav-button" href="{review_url}">Review registration</a></p>';
            if ( isset( $settings['approval_admin_body'] ) && $old_body === trim( (string) $settings['approval_admin_body'] ) ) {
                $settings['approval_admin_body'] = '<h2>Registration approval required</h2><p><strong>User:</strong> {user_name}</p><p><strong>Email:</strong> {email}</p><p><strong>Time:</strong> {time}</p><p><strong>IP:</strong> {ip}</p><p>This registration is waiting for approval. Open <strong>HMDIA → Users → User Directory</strong> to approve or reject the account.</p><p><a class="sav-button" href="{review_url}">Open User Directory</a></p>';
                update_option( 'hmdia_registration_settings', $settings );
                self::clear_cache();
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_266', 1, false );
    }

    /**
     * Replace the legacy Authentication Activity on/off switch with a single
     * retention policy. Existing sites that explicitly disabled activity
     * logging are migrated to the new "Do not record" retention option.
     */
    private static function maybe_upgrade_19207() {
        if ( get_option( 'hmdia_registration_migrated_1_9_207', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            if ( array_key_exists( 'activity_logging_enabled', $settings ) && empty( $settings['activity_logging_enabled'] ) ) {
                $settings['activity_retention_days'] = 0;
            }
            $retention = isset( $settings['activity_retention_days'] ) ? absint( $settings['activity_retention_days'] ) : 0;
            $settings['activity_logging_enabled'] = $retention > 0 ? 1 : 0;
            update_option( 'hmdia_registration_settings', $settings );
            self::clear_cache();
        }

        update_option( 'hmdia_registration_migrated_1_9_207', 1, false );
    }

    /**
     * Adopt the softer blue section palette without overwriting unrelated
     * custom colors. Values matching the former stock colors are migrated so
     * existing installations receive the same design as new installations.
     */
    private static function maybe_upgrade_19178() {
        if ( get_option( 'hmdia_registration_migrated_1_9_178', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $changed  = false;
        if ( is_array( $settings ) ) {
            foreach ( $settings as $key => $value ) {
                if ( ! is_string( $value ) ) {
                    continue;
                }
                $normalized = strtolower( trim( $value ) );
                if ( '#f8fafc' === $normalized ) {
                    $settings[ $key ] = '#f8faff';
                    $changed = true;
                } elseif ( '#e5e7eb' === $normalized ) {
                    $settings[ $key ] = '#dbe4ff';
                    $changed = true;
                }
            }
            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
                self::clear_cache();
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_178', 1, false );
    }

    /**
     * Move legacy URL-only redirects into the structured destination controls,
     * adopt WooCommerce's Customer role where appropriate, and include every
     * available non-administrator role in the Admin-bar default.
     */
    public static function maybe_upgrade_19172() {
        if ( get_option( 'hmdia_registration_migrated_1_9_172', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();

        foreach ( array( 'registration', 'login', 'logout' ) as $context ) {
            $key      = 'redirect_after_' . $context;
            $type_key = $key . '_type';
            $page_key = $key . '_page_id';
            if ( ! array_key_exists( $type_key, $settings ) ) {
                $legacy_url = isset( $settings[ $key ] ) ? esc_url_raw( (string) $settings[ $key ] ) : '';
                $page_id    = $legacy_url ? absint( url_to_postid( $legacy_url ) ) : 0;
                $is_page    = $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id );
                $settings[ $type_key ] = $is_page ? 'internal' : ( $legacy_url ? 'external' : 'none' );
                $settings[ $page_key ] = $is_page ? $page_id : 0;
                if ( $is_page ) {
                    $settings[ $key ] = '';
                }
            }
        }

        $legacy_role_urls = isset( $settings['login_role_redirects'] ) && is_array( $settings['login_role_redirects'] )
            ? $settings['login_role_redirects']
            : array();
        if ( ! isset( $settings['login_role_redirect_types'] ) || ! is_array( $settings['login_role_redirect_types'] ) ) {
            $settings['login_role_redirect_types'] = array();
        }
        if ( ! isset( $settings['login_role_redirect_page_ids'] ) || ! is_array( $settings['login_role_redirect_page_ids'] ) ) {
            $settings['login_role_redirect_page_ids'] = array();
        }
        foreach ( $legacy_role_urls as $role_key => $legacy_url ) {
            $role_key = sanitize_key( $role_key );
            if ( ! $role_key || isset( $settings['login_role_redirect_types'][ $role_key ] ) ) {
                continue;
            }
            $legacy_url = esc_url_raw( (string) $legacy_url );
            $page_id    = $legacy_url ? absint( url_to_postid( $legacy_url ) ) : 0;
            $is_page    = $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id );
            $settings['login_role_redirect_types'][ $role_key ]   = $is_page ? 'internal' : ( $legacy_url ? 'external' : 'none' );
            $settings['login_role_redirect_page_ids'][ $role_key ] = $is_page ? $page_id : 0;
            if ( $is_page ) {
                unset( $settings['login_role_redirects'][ $role_key ] );
            }
        }

        if ( ! isset( $settings['registration_role'] ) || 'subscriber' === sanitize_key( (string) $settings['registration_role'] ) ) {
            $settings['registration_role'] = self::default_registration_role();
        }

        $old_hidden_roles = array( 'editor', 'author', 'contributor', 'subscriber' );
        $saved_hidden_roles = isset( $settings['hide_admin_bar_roles'] ) && is_array( $settings['hide_admin_bar_roles'] )
            ? array_values( array_unique( array_map( 'sanitize_key', $settings['hide_admin_bar_roles'] ) ) )
            : array();
        $old_comparison = $old_hidden_roles;
        sort( $saved_hidden_roles );
        sort( $old_comparison );
        if ( ! array_key_exists( 'hide_admin_bar_roles', $settings ) || $saved_hidden_roles === $old_comparison ) {
            $settings['hide_admin_bar_roles'] = array_keys( HMDIA_Registration_Dashboard_Roles::roles() );
        }

        update_option( 'hmdia_registration_settings', $settings );
        update_option( 'hmdia_registration_migrated_1_9_171', 1, false );
        update_option( 'hmdia_registration_migrated_1_9_172', 1, false );
        self::clear_cache();
    }

    /**
     * Remove the legacy hidden WordPress login slug. The replacement HMDIA-page
     * redirect stays off until an administrator explicitly reviews the published
     * page requirements and enables it.
     */
    private static function maybe_upgrade_19167() {
        if ( get_option( 'hmdia_registration_migrated_1_9_167', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            if ( ! array_key_exists( 'redirect_wordpress_auth_to_hmdia', $settings ) ) {
                $settings['redirect_wordpress_auth_to_hmdia'] = 0;
            }
            foreach ( array( 'change_login_url', 'custom_login_slug', 'allowed_login_paths', 'default_login_redirect_slug' ) as $legacy_key ) {
                unset( $settings[ $legacy_key ] );
            }
            update_option( 'hmdia_registration_settings', $settings );
            self::clear_cache();
        }

        update_option( 'hmdia_registration_migrated_1_9_167', 1, false );
    }

    /**
     * Adopt the lighter 600 submit-button default without overwriting a custom
     * weight previously selected by the administrator.
     */
    private static function maybe_upgrade_19166() {
        if ( get_option( 'hmdia_registration_migrated_1_9_166', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        $changed  = false;
        if ( is_array( $settings ) ) {
            foreach ( array( 'reg_button_font_weight', 'login_button_font_weight' ) as $key ) {
                if ( array_key_exists( $key, $settings ) && 700 === absint( $settings[ $key ] ) ) {
                    $settings[ $key ] = 600;
                    $changed = true;
                }
            }
            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
                self::clear_cache();
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_166', 1, false );
    }

    /**
     * Normalize the v1.9.164 two-factor policy on existing installations.
     *
     * Two-factor authentication may be offered voluntarily with no required
     * roles. Only incomplete legacy configurations with no usable method are
     * returned to the disabled state during upgrade.
     */
    private static function maybe_upgrade_19164() {
        if ( get_option( 'hmdia_registration_migrated_1_9_164', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $method_keys = array(
                'two_factor_totp_enabled',
                'two_factor_passkey_enabled',
                'two_factor_sms_enabled',
                'two_factor_email_enabled',
            );
            $has_method = false;
            foreach ( $method_keys as $method_key ) {
                if ( ! empty( $settings[ $method_key ] ) ) {
                    $has_method = true;
                    break;
                }
            }

            if ( empty( $settings['two_factor_enabled'] ) || ! $has_method ) {
                $settings['two_factor_enabled']        = 0;
                $settings['two_factor_required_roles'] = array();
                $settings['two_factor_grace_enabled']  = 0;
                foreach ( $method_keys as $method_key ) {
                    $settings[ $method_key ] = 0;
                }
                update_option( 'hmdia_registration_settings', $settings );
                self::clear_cache();
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_164', 1, false );
    }

    private static function maybe_upgrade_19145() {
        if ( get_option( 'hmdia_registration_migrated_1_9_145', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $settings = self::connect_auth_page_urls( $settings );
            update_option( 'hmdia_registration_settings', $settings );
            self::clear_cache();
        }

        update_option( 'hmdia_registration_migrated_1_9_145', 1, false );
    }

    private static function maybe_upgrade_19146() {
        if ( get_option( 'hmdia_registration_migrated_1_9_146', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $changed = false;

            $popup_defaults = array(
                'woo_popup_background_opacity'   => 48,
                'woo_popup_button_margin_top'    => 0,
                'woo_popup_button_margin_right'  => 0,
                'woo_popup_button_margin_bottom' => 0,
                'woo_popup_button_margin_left'   => 0,
            );
            foreach ( $popup_defaults as $key => $value ) {
                if ( ! array_key_exists( $key, $settings ) ) {
                    $settings[ $key ] = $value;
                    $changed = true;
                }
            }

            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
                self::clear_cache();
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_146', 1, false );
    }

    private static function maybe_upgrade_19123() {
        if ( get_option( 'hmdia_registration_migrated_1_9_123', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $changed = false;

            // Popup targeting moved from free-form URLs to a safe page selector.
            // Preserve existing targets when WordPress can resolve those URLs to pages.
            if ( ! array_key_exists( 'woo_popup_pages', $settings ) ) {
                $page_ids = array();
                $legacy_urls = isset( $settings['woo_popup_urls'] ) ? preg_split( '/\r\n|\r|\n/', (string) $settings['woo_popup_urls'] ) : array();
                foreach ( (array) $legacy_urls as $legacy_url ) {
                    $legacy_url = trim( (string) $legacy_url );
                    if ( '' === $legacy_url ) {
                        continue;
                    }
                    if ( 0 === strpos( $legacy_url, '/' ) ) {
                        $legacy_url = home_url( $legacy_url );
                    }
                    $page_id = absint( url_to_postid( $legacy_url ) );
                    if ( $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id ) ) {
                        $page_ids[] = $page_id;
                    }
                }
                $settings['woo_popup_pages'] = array_values( array_unique( array_map( 'absint', $page_ids ) ) );
                $changed = true;
            }
            if ( array_key_exists( 'woo_popup_urls', $settings ) ) {
                unset( $settings['woo_popup_urls'] );
                $changed = true;
            }
            if ( ! array_key_exists( 'woo_popup_background', $settings ) ) {
                $settings['woo_popup_background'] = '#0F172A';
                $changed = true;
            }

            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_123', 1, false );
    }

    private static function maybe_upgrade_19121() {
        if ( get_option( 'hmdia_registration_migrated_1_9_121', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $changed = false;

            // Split the historical combined WooCommerce My Account switch into
            // independent Registration and Login controls. Password reset is new
            // in this release and remains opt-in on upgrade.
            if ( array_key_exists( 'captcha_woo_myaccount', $settings ) ) {
                $legacy = ! empty( $settings['captcha_woo_myaccount'] ) ? 1 : 0;
                if ( ! array_key_exists( 'captcha_woo_registration', $settings ) ) {
                    $settings['captcha_woo_registration'] = $legacy;
                }
                if ( ! array_key_exists( 'captcha_woo_login', $settings ) ) {
                    $settings['captcha_woo_login'] = $legacy;
                }
                if ( ! array_key_exists( 'captcha_woo_reset', $settings ) ) {
                    $settings['captcha_woo_reset'] = 0;
                }
                unset( $settings['captcha_woo_myaccount'] );
                $changed = true;
            }

            // The popup is now URL-targeted only. Remove the old implicit
            // WooCommerce My Account target so enabling Popup never changes where
            // it appears unless the administrator explicitly adds that page URL.
            if ( array_key_exists( 'woo_popup_myaccount', $settings ) ) {
                unset( $settings['woo_popup_myaccount'] );
                $changed = true;
            }

            // Seed the optional button shown beneath the popup form without
            // overwriting any values already saved by a pre-release build.
            $popup_button_defaults = array(
                'woo_popup_button_enabled'      => 1,
                'woo_popup_button_label'        => 'Home page',
                'woo_popup_button_url'          => home_url( '/' ),
                'woo_popup_button_background'   => '#4F46E5',
                'woo_popup_button_font_size'    => 14,
                'woo_popup_button_font_weight'  => 600,
                'woo_popup_button_color'        => '#FFFFFF',
                'woo_popup_button_border_width' => 0,
                'woo_popup_button_border_color' => '#D1D5DB',
                'woo_popup_button_radius'       => 10,
                'woo_popup_button_padding'      => 12,
            );
            foreach ( $popup_button_defaults as $key => $value ) {
                if ( ! array_key_exists( $key, $settings ) ) {
                    $settings[ $key ] = $value;
                    $changed = true;
                }
            }

            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_121', 1, false );
    }

    private static function maybe_upgrade_19120() {
        if ( get_option( 'hmdia_registration_migrated_1_9_120', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $changed = false;

            // v1.9.120 removes the native WooCommerce authentication and Checkout
            // integrations. Keep only My Account spam protection plus the standalone
            // HMDIA popup, which uses the normal HMDIA Login/Registration forms.
            foreach ( array(
                'woo_otp_myaccount','woo_otp_checkout','woo_magic_myaccount','woo_magic_checkout',
                'woo_passkey_myaccount','woo_passkey_checkout','captcha_woo_checkout'
            ) as $obsolete_key ) {
                if ( array_key_exists( $obsolete_key, $settings ) ) {
                    unset( $settings[ $obsolete_key ] );
                    $changed = true;
                }
            }

            // The popup originally shipped with a 2px blur. Adopt the new 10px
            // default for untouched installations while preserving custom values.
            if ( ! array_key_exists( 'woo_popup_blur', $settings ) || 2 === absint( $settings['woo_popup_blur'] ) ) {
                $settings['woo_popup_blur'] = 10;
                $changed = true;
            }
            if ( ! array_key_exists( 'woo_popup_force_open', $settings ) ) {
                $settings['woo_popup_force_open'] = 0;
                $changed = true;
            }

            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_120', 1, false );
    }

    private static function maybe_upgrade_19113() {
        if ( get_option( 'hmdia_registration_migrated_1_9_113', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $changed = false;

            // The dedicated "send to Account page" redirect switch was removed.
            // Disable a previously enabled value so no hidden setting keeps changing
            // login behavior after the control disappears from the dashboard.
            if ( array_key_exists( 'redirect_after_login_account', $settings ) ) {
                unset( $settings['redirect_after_login_account'] );
                $changed = true;
            }

            // Adopt the new WordPress-tab defaults for installations that never
            // selected any admin-bar roles. Administrator stays visible; the four
            // standard non-admin roles are hidden by default.
            if ( ! array_key_exists( 'hide_admin_bar_roles', $settings ) || array() === $settings['hide_admin_bar_roles'] ) {
                $settings['hide_admin_bar_roles'] = array( 'editor', 'author', 'contributor', 'subscriber' );
                $changed = true;
            }

            // v1.9.113 lets administrators explicitly connect existing Login,
            // Registration and Password reset pages. If HMDIA created those pages
            // previously, preselect them automatically on upgrade.
            $page_map = array(
                'login'          => 'login_page_id',
                'register'       => 'registration_page_id',
                'password_reset' => 'password_reset_page_id',
                'account'        => 'account_page_id',
            );
            foreach ( $page_map as $page_type => $setting_key ) {
                if ( ! empty( $settings[ $setting_key ] ) ) {
                    continue;
                }
                $found = HMDIA_Registration_Compatibility::get_posts(
                    array(
                        'post_type'      => 'page',
                        'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
                        'posts_per_page' => 1,
                        'fields'         => 'ids',
                        'meta_key'       => '_hmdia_registration_default_auth_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                        'meta_value'     => $page_type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                        'no_found_rows'  => true,
                    )
                );
                if ( $found ) {
                    $settings[ $setting_key ] = absint( $found[0] );
                    $changed = true;
                }
            }

            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
            }
        }

        update_option( 'hmdia_registration_migrated_1_9_113', 1, false );
    }

    private static function maybe_upgrade_1993() {
        if ( get_option( 'hmdia_registration_migrated_1_9_93', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            // Rename only untouched stock email copy. Customized templates are
            // deliberately preserved exactly as the administrator wrote them.
            $stock_updates = array(
                'otp_subject' => array(
                    'old' => 'Your sign-in verification code for {site_name}',
                    'new' => 'Your Email OTP for {site_name}',
                ),
                'otp_body' => array(
                    'old' => '<h2>Sign-in verification code</h2><p>Hello {user_name},</p><p>Use the code below to finish signing in:</p><div class="sav-code">{code}</div><p>This code expires in {expires_minutes} minutes.</p>',
                    'new' => '<h2>Your Email OTP</h2><p>Hello {user_name},</p><p>Use the Email OTP below to finish signing in:</p><div class="sav-code">{code}</div><p>This Email OTP expires in {expires_minutes} minutes.</p>',
                ),
                'registration_otp_subject' => array(
                    'old' => 'Verify your email for {site_name}',
                    'new' => 'Verify your email with an Email OTP for {site_name}',
                ),
                'registration_otp_body' => array(
                    'old' => '<h2>Verify your email address</h2><p>Hello {user_name},</p><p>Use the verification code below to activate your account:</p><div class="sav-code">{code}</div><p>This code expires in {expires_minutes} minutes.</p>',
                    'new' => '<h2>Verify your email with an Email OTP</h2><p>Hello {user_name},</p><p>Use the Email OTP below to activate your account:</p><div class="sav-code">{code}</div><p>This Email OTP expires in {expires_minutes} minutes.</p>',
                ),
                'login_link_subject' => array(
                    'old' => 'Confirm your sign-in to {site_name}',
                    'new' => 'Your Magic Link for {site_name}',
                ),
                'login_link_body' => array(
                    'old' => '<h2>Confirm your sign-in</h2><p>Hello {user_name},</p><p>Click the secure button below to finish signing in.</p><p><a class="sav-button" href="{verification_link}">Verify sign-in</a></p><p>If the button does not work, copy and paste this link into your browser:</p><p><a href="{verification_link}">{verification_link}</a></p><p>This link expires in {expires_minutes} minutes and can only be used once.</p>',
                    'new' => '<h2>Your Magic Link</h2><p>Hello {user_name},</p><p>Click the secure Magic Link button below to finish signing in.</p><p><a class="sav-button" href="{verification_link}">Sign in with Magic Link</a></p><p>If the button does not work, copy and paste this Magic Link into your browser:</p><p><a href="{verification_link}">{verification_link}</a></p><p>This Magic Link expires in {expires_minutes} minutes and can only be used once.</p>',
                ),
                'registration_link_subject' => array(
                    'old' => 'Verify your email for {site_name}',
                    'new' => 'Verify your email with a Magic Link for {site_name}',
                ),
                'registration_link_body' => array(
                    'old' => '<h2>Verify your email address</h2><p>Hello {user_name},</p><p>Click the secure button below to activate your account.</p><p><a class="sav-button" href="{verification_link}">Verify email address</a></p><p>If the button does not work, copy and paste this link into your browser:</p><p><a href="{verification_link}">{verification_link}</a></p><p>This link expires in {expires_minutes} minutes and can only be used once.</p>',
                    'new' => '<h2>Verify your email with a Magic Link</h2><p>Hello {user_name},</p><p>Click the secure Magic Link button below to activate your account.</p><p><a class="sav-button" href="{verification_link}">Verify email with Magic Link</a></p><p>If the button does not work, copy and paste this Magic Link into your browser:</p><p><a href="{verification_link}">{verification_link}</a></p><p>This Magic Link expires in {expires_minutes} minutes and can only be used once.</p>',
                ),
            );
            $changed = false;
            foreach ( $stock_updates as $key => $copy ) {
                if ( isset( $settings[ $key ] ) && $copy['old'] === $settings[ $key ] ) {
                    $settings[ $key ] = $copy['new'];
                    $changed = true;
                }
            }
            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
            }
        }
        update_option( 'hmdia_registration_migrated_1_9_93', 1, false );
    }

    private static function maybe_upgrade_1992() {
        if ( get_option( 'hmdia_registration_migrated_1_9_92', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            $changed = false;
            if ( ! array_key_exists( 'login_identity', $settings ) ) {
                // v1.9.91 used one boolean: ON meant username or email, OFF meant email.
                $settings['login_identity'] = ! empty( $settings['login_show_username'] ) ? 'username_email' : 'email';
                $changed = true;
            }
            // Older Passwordless UI temporarily unchecked Lost password and could
            // erase the preference. Restore the normal default while Passwordless
            // is active; runtime still hides the link until password login returns.
            if ( ! empty( $settings['passwordless_enabled'] ) && empty( $settings['login_show_lost_password'] ) ) {
                $settings['login_show_lost_password'] = 1;
                $changed = true;
            }
            if ( $changed ) {
                update_option( 'hmdia_registration_settings', $settings );
            }
        }
        update_option( 'hmdia_registration_migrated_1_9_92', 1, false );
    }

    private static function maybe_upgrade_1991() {
        if ( get_option( 'hmdia_registration_migrated_1_9_91', false ) ) {
            return;
        }

        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( is_array( $settings ) ) {
            // Restore the Login form's lost-password link for existing installs.
            // Passwordless mode still suppresses it at runtime because no password
            // is being used in that mode.
            $settings['login_show_lost_password'] = 1;
            update_option( 'hmdia_registration_settings', $settings );
        }
        update_option( 'hmdia_registration_migrated_1_9_91', 1, false );
    }

}
