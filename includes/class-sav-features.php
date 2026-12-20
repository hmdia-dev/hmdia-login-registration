<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * HMDIA extension and feature registry.
 *
 * The Free plugin owns the platform. Pro and future add-ons register modules
 * and feature availability through this API without the core depending on an
 * add-on class or commercial license implementation.
 */
final class HMDIA_Registration_Features {
    const EMAIL_TWO_FACTOR_API_VERSION = 1;
    private static $modules = array();
    private static $features = array();

    /** Resolve the installed provider without defining deprecated class aliases. */
    public static function pro_class( $module ) {
        $providers = array(
            'strong-auth'      => array( 'HMDIA_Login_Pro_Strong_Auth', 'SAV_Strong_Auth', 'HMDIA_Registration_Email_Two_Factor' ),
            'activity'         => array( 'HMDIA_Login_Pro_Activity', 'SAV_Activity' ),
            'temporary-access'=> array( 'HMDIA_Login_Pro_Temporary_Access', 'SAV_Temporary_Access' ),
        );
        if ( ! isset( $providers[ $module ] ) ) {
            return '';
        }
        foreach ( $providers[ $module ] as $provider ) {
            if ( class_exists( $provider ) ) {
                return $provider;
            }
        }
        return $providers[ $module ][0];
    }

    /** Read provider metadata during a sequential Core/add-on upgrade. */
    public static function pro_constant( $key ) {
        if ( ! in_array( $key, array( 'URL', 'VERSION' ), true ) ) {
            return '';
        }
        foreach ( array( 'HMDIA_LOGIN_PRO_' . $key, 'SAV_PRO_' . $key ) as $name ) {
            if ( defined( $name ) ) {
                return (string) constant( $name );
            }
        }
        return '';
    }

    /** Use the provider's own handle so mixed versions do not load it twice. */
    public static function passkey_handle() {
        return defined( 'HMDIA_LOGIN_PRO_VERSION' ) ? 'hmdia-login-pro-passkeys' : 'ui-passkeys';
    }

    public static function bootstrap() {
        self::$features = apply_filters(
            'hmdia_feature_catalog',
            array(
                'strong-auth'                  => array( 'label' => 'Advanced authentication', 'tier' => 'pro' ),
                'email-two-factor'             => array( 'label' => 'Email OTP two-factor authentication', 'tier' => 'free' ),
                'authenticator-two-factor'     => array( 'label' => 'Authenticator app two-factor authentication', 'tier' => 'free' ),
                'activity'                     => array( 'label' => 'Authentication Activity', 'tier' => 'pro' ),
                'temporary-access'             => array( 'label' => 'Temporary Access', 'tier' => 'pro' ),
                'advanced-registration-fields' => array( 'label' => 'Advanced Registration Fields', 'tier' => 'free' ),
                'advanced-registration-layout' => array( 'label' => 'Advanced Registration Layout', 'tier' => 'pro' ),
                'security-alerts'              => array( 'label' => 'Security Alerts', 'tier' => 'pro' ),
                'advanced-sessions'            => array( 'label' => 'Advanced Sessions', 'tier' => 'pro' ),
                'advanced-email'               => array( 'label' => 'Advanced Email Events', 'tier' => 'pro' ),
                'advanced-redirects'           => array( 'label' => 'Advanced Redirects', 'tier' => 'free' ),
                'advanced-account-builder'     => array( 'label' => 'Advanced Account Builder', 'tier' => 'pro' ),
                'contact-form'                 => array( 'label' => 'Contact Form', 'tier' => 'free' ),
                'multiple-contact-forms'       => array( 'label' => 'Multiple Contact Forms', 'tier' => 'pro' ),
                'advanced-users'               => array( 'label' => 'Advanced User Controls', 'tier' => 'pro' ),
                'import-export'                => array( 'label' => 'Import & Export', 'tier' => 'free' ),
            )
        );
        add_action( 'admin_notices', array( __CLASS__, 'legacy_pro_dependency_notice' ) );
        add_action( 'network_admin_notices', array( __CLASS__, 'legacy_pro_dependency_notice' ) );
    }

    /**
     * Existing 1.x customers may have Pro security/settings saved in the old
     * all-in-one package. Warn clearly if Core 2.x is active without Pro so an
     * upgrade never silently looks fully protected while premium modules are absent.
     */
    public static function legacy_pro_dependency_notice() {
        if ( self::pro_installed() || ! is_admin() || ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || ! in_array( $screen->id, array( 'toplevel_page_hmdia-registration-settings', 'admin_page_hmdia-registration-setup-wizard' ), true ) ) {
            return;
        }
        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( ! is_array( $settings ) ) {
            return;
        }
        $paid_two_factor = ! empty( $settings['two_factor_enabled'] ) && ( ! empty( $settings['two_factor_passkey_enabled'] ) || ! empty( $settings['two_factor_sms_enabled'] ) );
        $had_pro = ! empty( $settings['license_key'] ) || $paid_two_factor || ! empty( $settings['passkey_login_enabled'] ) || ! empty( $settings['temporary_access_enabled'] ) || ! empty( $settings['activity_enabled'] );
        if ( ! $had_pro ) {
            return;
        }
        echo '<div class="notice notice-warning hmdia-registration-admin-notice"><p><strong>' . esc_html__( 'HMDIA Pro add-on required for previously configured premium features.', 'hmdia-login-registration' ) . '</strong> ' . esc_html__( 'Your saved settings are preserved. Install and activate HMDIA Login & Registration Pro to restore those premium modules.', 'hmdia-login-registration' ) . '</p></div>';
    }

    public static function register_module( $id, $module = null, $features = array() ) {
        $id = sanitize_key( (string) $id );
        if ( ! $id ) {
            return false;
        }
        self::$modules[ $id ] = $module ? $module : true;
        if ( isset( self::$features[ $id ] ) && is_array( self::$features[ $id ] ) ) {
            self::$features[ $id ]['registered'] = true;
            self::$features[ $id ]['module'] = $id;
        }
        foreach ( (array) $features as $feature ) {
            $feature = sanitize_key( (string) $feature );
            if ( $feature ) {
                self::$features[ $feature ] = isset( self::$features[ $feature ] ) && is_array( self::$features[ $feature ] )
                    ? array_merge( self::$features[ $feature ], array( 'registered' => true, 'module' => $id ) )
                    : array( 'label' => $feature, 'tier' => 'addon', 'registered' => true, 'module' => $id );
            }
        }
        do_action( 'hmdia_module_registered', $id, self::$modules[ $id ], $features );
        return true;
    }

    public static function unregister_module( $id ) {
        $id = sanitize_key( (string) $id );
        if ( ! $id || ! isset( self::$modules[ $id ] ) ) {
            return false;
        }
        unset( self::$modules[ $id ] );
        if ( isset( self::$features[ $id ] ) && is_array( self::$features[ $id ] ) ) {
            self::$features[ $id ]['registered'] = false;
            unset( self::$features[ $id ]['module'] );
        }
        do_action( 'hmdia_module_unregistered', $id );
        return true;
    }

    public static function module( $id ) {
        $id = sanitize_key( (string) $id );
        return isset( self::$modules[ $id ] ) ? self::$modules[ $id ] : null;
    }

    public static function module_active( $id ) {
        $id = sanitize_key( (string) $id );
        return $id && isset( self::$modules[ $id ] );
    }

    public static function pro_installed() {
        return (bool) apply_filters( 'hmdia_pro_installed', false );
    }

    public static function pro_enabled() {
        return (bool) apply_filters( 'hmdia_pro_features_enabled', false );
    }

    /**
     * Provider-driven first-party add-on entitlement.
     *
     * The default is deliberately false. The optional Pro plugin is the only
     * component that interprets the license and may grant the entitlement.
     */
    public static function addon_entitled( $id ) {
        $id = sanitize_key( (string) $id );
        if ( ! $id ) {
            return false;
        }
        return (bool) apply_filters( 'hmdia_pro_addon_entitled', false, $id );
    }

    /**
     * Return display-only commercial state supplied by the optional Pro add-on.
     * Core deliberately knows nothing about license servers, keys, seats, or
     * entitlement rules; it only renders the provider's sanitized snapshot.
     */
    public static function license_snapshot() {
        $defaults = array(
            'installed'     => self::pro_installed(),
            'key'           => '',
            'state'         => array(),
            'status'        => self::pro_installed() ? 'inactive' : 'pro_missing',
            'active'        => false,
            'state_matches' => false,
        );
        $snapshot = apply_filters( 'hmdia_pro_license_snapshot', $defaults );
        if ( ! is_array( $snapshot ) ) {
            return $defaults;
        }
        $snapshot = wp_parse_args( $snapshot, $defaults );
        $snapshot['installed']     = ! empty( $snapshot['installed'] );
        $snapshot['key']           = is_scalar( $snapshot['key'] ) ? trim( (string) $snapshot['key'] ) : '';
        $snapshot['state']         = is_array( $snapshot['state'] ) ? $snapshot['state'] : array();
        $snapshot['status']        = sanitize_key( (string) $snapshot['status'] );
        $snapshot['active']        = ! empty( $snapshot['active'] );
        $snapshot['state_matches'] = ! empty( $snapshot['state_matches'] );
        return $snapshot;
    }

    /** Recognize the selected runtime during sequential Core/Pro upgrades. */
    public static function email_two_factor_provider_ready() {
        $provider = self::pro_class( 'strong-auth' );
        if ( ! $provider || ! class_exists( $provider ) ) { return false; }
        if ( 'HMDIA_Registration_Email_Two_Factor' === $provider ) {
            return defined( $provider . '::API_VERSION' ) && constant( $provider . '::API_VERSION' ) >= 1;
        }
        return defined( $provider . '::EMAIL_TWO_FACTOR_API_VERSION' ) && constant( $provider . '::EMAIL_TWO_FACTOR_API_VERSION' ) >= 1;
    }

    private static function authenticator_two_factor_provider_ready() {
        $provider = self::pro_class( 'strong-auth' );
        return is_callable( array( $provider, 'totp_method_enabled' ) )
            && ( 'HMDIA_Registration_Email_Two_Factor' === $provider || self::available( 'strong-auth' ) );
    }

    public static function supports_no_enrollment_deadline() {
        return 'HMDIA_Registration_Email_Two_Factor' === self::pro_class( 'strong-auth' );
    }

    public static function available( $id ) {
        $id = sanitize_key( (string) $id );
        if ( ! $id ) {
            return false;
        }
        // Free catalog features are available directly from Core. Premium and
        // add-on features remain provider-driven and must register a module.
        $default = ( isset( self::$features[ $id ]['tier'] ) && 'free' === self::$features[ $id ]['tier'] ) || ! empty( self::$features[ $id ]['registered'] );
        if ( 'email-two-factor' === $id && ! self::email_two_factor_provider_ready() ) { $default = false; }
        if ( 'authenticator-two-factor' === $id && ! self::authenticator_two_factor_provider_ready() ) { $default = false; }
        return (bool) apply_filters( 'hmdia_feature_available', $default, $id, self::$features );
    }

    public static function catalog() {
        return self::$features;
    }

    public static function authentication_methods( $methods ) {
        return apply_filters( 'hmdia_authentication_methods', $methods );
    }

    public static function registration_field_types( $types ) {
        return apply_filters( 'hmdia_registration_field_types', $types );
    }

    public static function email_types( $types ) {
        return apply_filters( 'hmdia_email_types', $types );
    }

    public static function account_sections( $sections ) {
        return apply_filters( 'hmdia_account_sections', $sections );
    }
}
