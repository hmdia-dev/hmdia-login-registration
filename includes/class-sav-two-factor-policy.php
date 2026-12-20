<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Current-site two-factor enrollment reporting and guarded policy changes. */
final class HMDIA_Registration_Two_Factor_Policy {
    const API_VERSION     = 1;
    const SETTINGS_OPTION = 'hmdia_registration_settings';
    const CACHE_KEY       = 'hmdia_2fa_method_usage';
    const PAGE_SIZE       = 20;
    const BATCH_SIZE      = 250;

    private static $booted = false;
    private static $last_error = null;
    private static $policy_depth = 0;
    private static $update_lock = '';
    private static $callback_lock = '';
    private static $phone_owners = array();
    private static $policy_original_settings = null;
    private static $restoring_policy_snapshot = false;


    /** Resolve the active provider at call time, after optional Pro has loaded. */
    private static function provider() {
        return HMDIA_Registration_Features::pro_class( 'strong-auth' );
    }

    private static function auth( $method, $args = array() ) {
        $provider = self::provider();
        return is_callable( array( $provider, $method ) ) ? call_user_func_array( array( $provider, $method ), $args ) : false;
    }

    /** Read paid capability only; Core does not implement paid verification. */
    private static function premium_available() {
        $provider = self::provider();
        if ( is_callable( array( $provider, 'premium_feature_available' ) ) ) {
            return (bool) self::auth( 'premium_feature_available' );
        }
        return 'HMDIA_Registration_Email_Two_Factor' !== $provider && HMDIA_Registration_Features::available( 'strong-auth' );
    }


    /** An older Pro build keeps its existing single policy/lock owner. */
    private static function legacy_policy_available() {
        return class_exists( 'HMDIA_Login_Pro_Method_Usage', false )
            && ( ! defined( 'HMDIA_Login_Pro_Method_Usage::SHARED_POLICY_API_VERSION' )
                || HMDIA_Login_Pro_Method_Usage::SHARED_POLICY_API_VERSION < 1 );
    }

    public static function bootstrap() {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::bootstrap(); }
        if ( self::$booted ) { return; }
        self::$booted = true;
        add_action( 'wp_ajax_hmdia_2fa_method_usage', array( __CLASS__, 'ajax_usage' ) );
        add_action( 'wp_ajax_hmdia_2fa_method_users', array( __CLASS__, 'ajax_users' ) );
        add_filter( 'hmdia_registration_validate_2fa_settings', array( __CLASS__, 'validate_settings' ), 10, 3 );
        add_filter( 'pre_update_option_' . self::SETTINGS_OPTION, array( __CLASS__, 'guard_update' ), PHP_INT_MAX, 3 );
        add_action( 'update_option_' . self::SETTINGS_OPTION, array( __CLASS__, 'release_update_lock' ), PHP_INT_MAX );
        add_action( 'shutdown', array( __CLASS__, 'release_policy_locks' ), PHP_INT_MAX );
        add_action( 'updated_option', array( __CLASS__, 'option_changed' ), 10, 3 );
        foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta' ) as $hook ) {
            add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 4 );
        }
        foreach ( array( 'user_register', 'profile_update', 'deleted_user', 'add_user_to_blog', 'remove_user_from_blog' ) as $hook ) {
            add_action( $hook, array( __CLASS__, 'invalidate' ) );
        }
    }

    public static function last_error() {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::last_error(); }
        return self::$last_error;
    }
    public static function clear_last_error() {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::clear_last_error(); }
        self::$last_error = null;
    }

    /** Enrollment mutations acquire this lock before their per-user lock. */
    public static function with_policy_lock( $callback ) {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::with_policy_lock( $callback ); }
        if ( ! is_callable( $callback ) ) {
            return new WP_Error( 'hmdia_2fa_policy_callback', __( 'Security settings could not be checked. Please try again.', 'hmdia-login-registration' ) );
        }
        if ( self::$policy_depth || self::$update_lock ) { return call_user_func( $callback ); }
        $lock = HMDIA_Registration_Security::acquire_lock( self::policy_scope() );
        if ( is_wp_error( $lock ) ) { return $lock; }
        self::$policy_depth++;
        // PHP exit bypasses finally; retain the lock for shutdown cleanup.
        self::$callback_lock = $lock;
        try {
            self::refresh_settings_cache();
            self::$policy_original_settings = get_option( self::SETTINGS_OPTION, false );
            return call_user_func( $callback );
        } finally {
            self::$policy_depth--;
            self::$callback_lock = '';
            self::$policy_original_settings = null;
            HMDIA_Registration_Security::release_lock( $lock );
        }
    }

    /** Restore only the exact policy captured before this still-locked transaction. */
    public static function restore_policy_snapshot( $expected_current ) {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::restore_policy_snapshot( $expected_current ); }
        if ( ! self::$policy_depth || null === self::$policy_original_settings || get_option( self::SETTINGS_OPTION, false ) !== $expected_current ) {
            return new WP_Error( 'hmdia_2fa_policy_restore', __( 'The previous security settings could not be restored. Review the site security settings before trying again.', 'hmdia-login-registration' ) );
        }
        self::$restoring_policy_snapshot = true;
        try {
            if ( false === self::$policy_original_settings ) { delete_option( self::SETTINGS_OPTION ); }
            else { update_option( self::SETTINGS_OPTION, self::$policy_original_settings ); }
            $restored = get_option( self::SETTINGS_OPTION, false ) === self::$policy_original_settings;
        } finally {
            self::$restoring_policy_snapshot = false;
            self::refresh_settings_cache();
            self::invalidate();
        }
        return $restored ? true : new WP_Error( 'hmdia_2fa_policy_restore', __( 'The previous security settings could not be restored. Review the site security settings before trying again.', 'hmdia-login-registration' ) );
    }

    private static function policy_scope() { return 'hmdia-2fa-policy:' . get_current_blog_id(); }

    private static function refresh_settings_cache() {
        // Enrollment checks must observe settings committed by the previous lock holder.
        wp_cache_delete( self::SETTINGS_OPTION, 'options' );
        wp_cache_delete( 'hmdia_pro_passkey_login_settings', 'options' );
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        HMDIA_Registration_Settings::clear_cache();
    }

    private static function methods() {
        return array(
            'totp'    => array( 'label' => __( 'Authenticator app', 'hmdia-login-registration' ), 'setting' => 'two_factor_totp_enabled' ),
            'passkey' => array( 'label' => __( 'Passkey', 'hmdia-login-registration' ), 'setting' => 'two_factor_passkey_enabled' ),
            'sms'     => array( 'label' => __( 'SMS OTP', 'hmdia-login-registration' ), 'setting' => 'two_factor_sms_enabled' ),
            'email'   => array( 'label' => __( 'Email OTP', 'hmdia-login-registration' ), 'setting' => 'two_factor_email_enabled' ),
        );
    }

    private static function normalized( $settings ) {
        return wp_parse_args( is_array( $settings ) ? $settings : array(), HMDIA_Registration_Settings::defaults() );
    }

    private static function on( $value ) { return in_array( $value, array( true, 1, '1' ), true ); }

    private static function policy_values( array $settings ) {
        $keys = array( 'two_factor_enabled', 'two_factor_required_roles', 'two_factor_grace_enabled', 'two_factor_grace_days', 'two_factor_no_enrollment_deadline', 'twilio_account_sid', 'twilio_auth_token', 'twilio_from_number', 'signin_email_code_enabled', 'signin_magic_link_enabled', 'signin_sms_enabled' );
        foreach ( self::methods() as $method ) { $keys[] = $method['setting']; }
        return array_intersect_key( $settings, array_fill_keys( $keys, true ) );
    }

    /** Active counts drive locks and confirmations; the Passkey total includes both saved uses. */
    public static function summary( $settings = null ) {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::summary( $settings ); }
        $old = HMDIA_Registration_Settings::get_saved();
        $new = null === $settings ? $old : self::normalized( $settings );
        $cache_hash = hash( 'sha256', wp_json_encode( array(
            self::policy_values( $old ),
            self::policy_values( $new ),
            self::provider(),
            self::auth( 'feature_available' ),
            HMDIA_Registration_Features::available( 'authenticator-two-factor' ),
            HMDIA_Registration_Features::available( 'email-two-factor' ),
            self::premium_available(),
            self::auth( 'passkey_passwordless_enabled' ),
        ) ) );
        $cache = get_transient( self::CACHE_KEY );
        if ( is_array( $cache ) && isset( $cache['hash'], $cache['data']['methods']['passkey']['configured_count'] ) && hash_equals( $cache_hash, $cache['hash'] ) ) { return $cache['data']; }
        $result = array( 'methods' => array() );
        foreach ( self::methods() as $key => $method ) {
            $result['methods'][ $key ] = array_merge( $method, array( 'count' => 0, 'dependent_count' => 0, 'locked' => false ) );
        }
        $result['methods']['passkey']['configured_count'] = 0;
        $method = self::auth( 'two_factor_enabled' ) ? '' : 'passkey';
        $scanned = self::walk_candidates( $method, '', static function ( WP_User $user ) use ( &$result, $old, $new ) {
            if ( self::configured_passkey_modes( $user->ID ) ) {
                $result['methods']['passkey']['configured_count']++;
            }
            $active = self::current_methods( $user );
            foreach ( $active as $key ) {
                $result['methods'][ $key ]['count']++;
                $without = $new;
                $without[ $result['methods'][ $key ]['setting'] ] = 0;
                if ( self::loses_factor( $user, $old, $without, $active ) ) { $result['methods'][ $key ]['dependent_count']++; }
            }
        }, false, true );
        if ( is_wp_error( $scanned ) ) { return $scanned; }
        foreach ( $result['methods'] as &$method ) { $method['locked'] = $method['dependent_count'] > 0; }
        unset( $method );
        set_transient( self::CACHE_KEY, array( 'hash' => $cache_hash, 'data' => $result ), 30 );
        return $result;
    }

    private static function participates( WP_User $user, array $settings ) {
        if ( ! self::on( $settings['two_factor_enabled'] ) ) { return false; }
        if ( self::auth( 'user_opted_in', array( $user->ID ) ) ) { return true; }
        if ( class_exists( 'HMDIA_Login_Pro_Temporary_Access' ) && HMDIA_Login_Pro_Temporary_Access::is_temporary_user( $user->ID ) ) { return false; }
        $roles = is_array( $settings['two_factor_required_roles'] ) ? array_map( 'sanitize_key', $settings['two_factor_required_roles'] ) : array();
        return (bool) array_intersect( (array) $user->roles, $roles );
    }

    private static function current_methods( WP_User $user ) {
        if ( ! self::auth( 'two_factor_enabled' ) || ! ( self::auth( 'user_opted_in', array( $user->ID ) ) || self::auth( 'role_requires_2fa', array( $user ) ) ) ) { return array(); }
        return array_values( array_intersect( self::auth( 'enrolled_methods', array( $user ) ), array_keys( self::methods() ) ) );
    }

    /** Report saved uses without requiring either site-wide passkey mode to be enabled. */
    private static function configured_passkey_modes( $user_id ) {
        $keys = self::auth( 'get_passkeys', array( $user_id ) );
        $rp_id = self::auth( 'passkey_rp_id' );
        if ( ! is_array( $keys ) || ! is_string( $rp_id ) || '' === $rp_id ) { return array(); }
        $has_key = false;
        foreach ( $keys as $key ) {
            if ( ! is_array( $key ) || ! isset( $key['id'], $key['public_key'] ) || ! is_string( $key['id'] ) || '' === $key['id'] || ! is_string( $key['public_key'] ) || '' === $key['public_key'] ) { continue; }
            if ( isset( $key['rp_id'] ) && '' !== $key['rp_id'] && ( ! is_string( $key['rp_id'] ) || ! hash_equals( $rp_id, strtolower( $key['rp_id'] ) ) ) ) { continue; }
            $has_key = true;
            break;
        }
        if ( ! $has_key ) { return array(); }

        $mode = self::auth( 'user_passkey_usage', array( $user_id ) );
        if ( in_array( $mode, array( 'signin', '2fa' ), true ) ) { return array( $mode ); }
        if ( 'off' === $mode ) { return array(); }

        // Older enrollments stored each preference separately. Honor explicit
        // preferences first, then use the runtime/default for implicit choices.
        $signin = get_user_meta( $user_id, 'hmdia_passkey_login_enabled', true );
        $second = get_user_meta( $user_id, 'sav_2fa_passkey_enabled', true );
        $modes = array();
        if ( '1' === $signin ) { $modes[] = 'signin'; }
        if ( '1' === $second ) { $modes[] = '2fa'; }
        if ( $modes ) { return $modes; }
        if ( '' === $signin && ( '0' === $second || self::auth( 'user_passkey_login_active', array( $user_id ) ) ) ) { return array( 'signin' ); }
        return '' === $second ? array( '2fa' ) : array();
    }

    private static function preference( $user_id, $key, $legacy_default = true ) {
        $stored = get_user_meta( $user_id, $key, true );
        return '' === (string) $stored ? $legacy_default : '1' === (string) $stored;
    }

    private static function sms_configured( array $settings ) {
        if ( ! class_exists( 'HMDIA_Login_Pro_SMS_Runtime' ) ) { return false; }
        return HMDIA_Login_Pro_SMS_Runtime::valid_account_sid( $settings['twilio_account_sid'] )
            && '' !== HMDIA_Login_Pro_SMS_Runtime::decrypt_auth_token( $settings['twilio_auth_token'] )
            && '' !== HMDIA_Login_Pro_SMS_Runtime::normalize_sender( $settings['twilio_from_number'] );
    }

    /** Mirror the runtime's two-active-method limit against candidate settings. */
    private static function candidate_methods( WP_User $user, array $settings ) {
        if ( ! self::participates( $user, $settings ) || ! self::auth( 'feature_available' ) ) { return array(); }
        $id = $user->ID;
        $active = array();
        if ( HMDIA_Registration_Features::available( 'authenticator-two-factor' ) && self::on( $settings['two_factor_totp_enabled'] ) && self::auth( 'user_has_totp', array( $id ) ) && self::preference( $id, 'sav_2fa_totp_enabled' ) ) { $active[] = 'totp'; }
        $usage = is_callable( array( self::provider(), 'user_passkey_usage' ) ) ? self::auth( 'user_passkey_usage', array( $id ) ) : '';
        $passkey_choice = '2fa' === $usage || ( '' === $usage && self::preference( $id, 'sav_2fa_passkey_enabled' ) );
        if ( self::premium_available() && self::on( $settings['two_factor_passkey_enabled'] ) && self::auth( 'user_has_passkey', array( $id ) ) && $passkey_choice ) { $active[] = 'passkey'; }
        if ( self::premium_available() && self::on( $settings['two_factor_sms_enabled'] ) && self::sms_configured( $settings ) && self::auth( 'user_sms_phone', array( $id ) ) && self::preference( $id, 'sav_2fa_sms_enabled' ) ) { $active[] = 'sms'; }
        if ( ( self::premium_available() || HMDIA_Registration_Features::available( 'email-two-factor' ) ) && self::on( $settings['two_factor_email_enabled'] ) && is_email( $user->user_email ) && self::preference( $id, 'sav_2fa_email_enabled', false ) ) { $active[] = 'email'; }
        return array_slice( $active, 0, 2 );
    }

    /** Primary email/SMS/passkey proof cannot serve as its own second factor. */
    private static function primary_proofs( WP_User $user, array $settings ) {
        $proofs = array( '' ); // Password/native/other providers do not reuse these proofs.
        if ( ( self::on( $settings['signin_email_code_enabled'] ) || self::on( $settings['signin_magic_link_enabled'] ) ) && is_email( $user->user_email )
            && '0' !== (string) get_user_meta( $user->ID, 'hmdia_registration_email_verified', true ) && '0' !== (string) get_user_meta( $user->ID, 'sav_email_verified', true ) ) { $proofs[] = 'email'; }
        if ( self::premium_available() && self::on( $settings['signin_sms_enabled'] ) && self::sms_configured( $settings ) ) {
            $phone = HMDIA_Registration_SMS::verified_phone( $user->ID );
            if ( $phone ) {
                if ( ! array_key_exists( $phone, self::$phone_owners ) ) { self::$phone_owners[ $phone ] = HMDIA_Registration_SMS::verified_user_id_by_phone( $phone ); }
                if ( self::$phone_owners[ $phone ] === $user->ID ) { $proofs[] = 'sms'; }
            }
        }
        if ( self::auth( 'user_passkey_login_active', array( $user->ID ) ) ) { $proofs[] = 'passkey'; }
        return $proofs;
    }

    private static function loses_factor( WP_User $user, array $old, array $new, $before = null ) {
        // Turning the master off is an intentional policy change, not a lost required factor.
        if ( ! self::participates( $user, $new ) ) { return false; }
        $before = null === $before ? self::current_methods( $user ) : $before;
        if ( ! $before ) { return false; }
        $after = self::candidate_methods( $user, $new );
        if ( ! $after ) { return true; }
        $old_proofs = self::primary_proofs( $user, $old );
        foreach ( self::primary_proofs( $user, $new ) as $proof ) {
            if ( in_array( $proof, $old_proofs, true ) && array_diff( $before, array( $proof ) ) && ! array_diff( $after, array( $proof ) ) ) { return true; }
        }
        return false;
    }

    public static function validate_settings( $error, $new, $old ) {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::validate_settings( $error, $new, $old ); }
        if ( is_wp_error( $error ) ) { return $error; }
        if ( ! is_array( $new ) || ! is_array( $old ) ) {
            return new WP_Error( 'hmdia_2fa_settings_shape', __( 'Security settings are incomplete. No settings were changed.', 'hmdia-login-registration' ) );
        }
        $new = self::normalized( $new );
        $old = self::normalized( $old );
        self::$phone_owners = array();
        if ( ! self::on( $new['two_factor_enabled'] ) || self::policy_values( $new ) === self::policy_values( $old ) ) { return null; }
        $affected = 0;
        $scanned = self::walk_candidates( '', '', static function ( WP_User $user ) use ( &$affected, $old, $new ) {
            if ( self::loses_factor( $user, $old, $new ) ) { $affected++; }
        }, true );
        if ( is_wp_error( $scanned ) ) { return $scanned; }
        if ( ! $affected ) { return null; }
        return new WP_Error( 'hmdia_2fa_method_in_use', sprintf(
            /* translators: %d: number of users relying on the authentication method. */
            _n( '%d user relies on a method you are disabling. They must activate another usable 2FA method before you can save these changes.', '%d users rely on methods you are disabling. They must activate another usable 2FA method before you can save these changes.', $affected, 'hmdia-login-registration' ), $affected
        ), array( 'dependent_count' => $affected, 'status' => 409 ) );
    }

    /** Guard imports/direct option writers and hold the lock until the actual commit. */
    public static function guard_update( $new, $old, $option ) {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::guard_update( $new, $old, $option ); }
        self::clear_last_error();
        // No enrollment can change while this lock is held. Restoring its exact
        // starting snapshot must not be mistaken for a newly requested factor removal.
        if ( self::$restoring_policy_snapshot && self::$policy_depth && $new === self::$policy_original_settings ) { return $new; }
        // The first option creation has no preceding enrollment policy to remove.
        if ( false === $old && is_array( $new ) ) { return $new; }
        if ( is_array( $old ) && self::on( isset( $old['two_factor_enabled'] ) ? $old['two_factor_enabled'] : 0 ) && is_array( $new ) && ! array_key_exists( 'two_factor_enabled', $new ) ) {
            self::$last_error = new WP_Error( 'hmdia_2fa_settings_shape', __( 'Security settings are incomplete. No settings were changed.', 'hmdia-login-registration' ) );
            return $old;
        }
        // Even a design-only replacement can carry stale authentication values.
        // Only a native no-op can bypass the serialized write guard.
        if ( $new === $old ) { return $new; }
        $acquired_here = false;
        if ( ! self::$policy_depth && ! self::$update_lock ) {
            $lock = HMDIA_Registration_Security::acquire_lock( self::policy_scope() );
            if ( is_wp_error( $lock ) ) {
                self::$last_error = new WP_Error( 'hmdia_2fa_policy_busy', __( 'Security settings are being updated. Please try saving again.', 'hmdia-login-registration' ) );
                return $old;
            }
            self::$update_lock = $lock;
            $acquired_here = true;
            self::refresh_settings_cache();
            // A stale writer must not replace a newer policy committed before this lock.
            if ( get_option( self::SETTINGS_OPTION, array() ) !== $old ) {
                self::$last_error = new WP_Error( 'hmdia_2fa_policy_changed', __( 'Security settings changed in another request. Refresh this page before saving again.', 'hmdia-login-registration' ) );
                self::release_update_lock();
                return $old;
            }
        }
        // A direct writer may have sanitized before waiting for another policy
        // transaction. Recheck the freshly committed primary choice under lock.
        if ( is_callable( array( 'HMDIA_Login_Pro_Passkey_Admin', 'normalize_direct_core_policy' ) ) ) {
            $new = HMDIA_Login_Pro_Passkey_Admin::normalize_direct_core_policy( $new );
        }
        if ( $new === $old ) {
            if ( $acquired_here ) { self::release_update_lock(); }
            return $new;
        }
        $error = self::validate_settings( null, $new, $old );
        if ( is_wp_error( $error ) ) {
            self::$last_error = $error;
            self::release_update_lock();
            return $old;
        }
        return $new;
    }

    public static function release_update_lock() {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::release_update_lock(); }
        if ( ! self::$update_lock ) { return; }
        $lock = self::$update_lock;
        self::$update_lock = '';
        HMDIA_Registration_Security::release_lock( $lock );
    }

    public static function release_policy_locks() {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::release_policy_locks(); }
        self::release_update_lock();
        if ( ! self::$callback_lock ) { return; }
        $lock = self::$callback_lock;
        self::$callback_lock = '';
        self::$policy_depth = 0;
        HMDIA_Registration_Security::release_lock( $lock );
    }

    /** SQL limits candidates to enrolled-data holders; each batch is bounded. */
    private static function walk_candidates( $method, $search, $callback, $fresh = false, $include_configured_passkeys = false ) {
        global $wpdb;
        $keys = array(
            'totp' => 'sav_totp_secret',
            'passkey' => 'sav_passkeys' . '_' . substr( hash( 'sha256', self::auth( 'passkey_rp_id' ) ), 0, 16 ),
            'sms' => 'sav_2fa_sms_phone',
            'email' => 'sav_2fa_email_enabled',
        );
        $selected = $method ? array( $method => $keys[ $method ] ) : $keys;
        $clauses = array();
        $args = array();
        foreach ( $selected as $key => $meta_key ) {
            $clauses[] = '(m.meta_key = %s AND ' . ( 'email' === $key ? "m.meta_value = '1'" : "m.meta_value <> ''" ) . ')';
            $args[] = $meta_key;
        }
        $where = 'EXISTS (SELECT 1 FROM ' . $wpdb->usermeta . ' m WHERE m.user_id = u.ID AND (' . implode( ' OR ', $clauses ) . '))';
        if ( ! $include_configured_passkeys || 'passkey' !== $method ) {
            // Policy checks still require account opt-in or a required role.
            $roles = self::auth( 'required_roles' );
            $participation = 'EXISTS (SELECT 1 FROM ' . $wpdb->usermeta . " optin WHERE optin.user_id = u.ID AND optin.meta_key = %s AND optin.meta_value = '1')";
            $args[] = 'sav_2fa_enabled';
            if ( $roles ) {
                $role_clauses = array();
                $role_args = array( $wpdb->get_blog_prefix( get_current_blog_id() ) . 'capabilities' );
                foreach ( $roles as $role ) {
                    $role_clauses[] = 'rolemeta.meta_value LIKE %s';
                    $role_args[] = '%' . $wpdb->esc_like( '"' . $role . '";b:1;' ) . '%';
                }
                $participation .= ' OR EXISTS (SELECT 1 FROM ' . $wpdb->usermeta . ' rolemeta WHERE rolemeta.user_id = u.ID AND rolemeta.meta_key = %s AND (' . implode( ' OR ', $role_clauses ) . '))';
                $args = array_merge( $args, $role_args );
            }
            if ( $include_configured_passkeys ) {
                $participation .= ' OR EXISTS (SELECT 1 FROM ' . $wpdb->usermeta . " passkeys WHERE passkeys.user_id = u.ID AND passkeys.meta_key = %s AND passkeys.meta_value <> '')";
                $args[] = $keys['passkey'];
            }
            $where .= ' AND (' . $participation . ')';
        }
        if ( is_multisite() ) {
            $where .= ' AND u.spam = 0 AND u.deleted = 0 AND EXISTS (SELECT 1 FROM ' . $wpdb->usermeta . ' member WHERE member.user_id = u.ID AND member.meta_key = %s)';
            $args[] = $wpdb->get_blog_prefix( get_current_blog_id() ) . 'capabilities';
        }
        if ( '' !== $search ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            $where .= ' AND (u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s OR EXISTS (SELECT 1 FROM ' . $wpdb->usermeta . " names WHERE names.user_id = u.ID AND names.meta_key IN ('first_name', 'last_name') AND names.meta_value LIKE %s))";
            array_push( $args, $like, $like, $like, $like );
        }
        $cursor = 0;
        do {
            $params = array_merge( $args, array( $cursor, self::BATCH_SIZE ) );
            // Only fixed SQL fragments and WordPress table names form the query.
            // Metadata, roles, search text, cursor and limit remain bound values.
            $query = 'SELECT u.ID FROM ' . $wpdb->users . ' u WHERE ' . $where . ' AND u.ID > %d ORDER BY u.ID ASC LIMIT %d';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed query grammar above; the complete placeholder array is prepared here. Enrollment must be current, and each batch is bounded.
            $ids = $wpdb->get_col( $wpdb->prepare( $query, $params ) );
            if ( ! is_array( $ids ) || $wpdb->last_error ) {
                return new WP_Error( 'hmdia_2fa_usage_query', __( 'Two-factor user information could not be checked. Please try again.', 'hmdia-login-registration' ) );
            }
            $ids = array_map( 'absint', $ids );
            if ( $fresh ) { foreach ( $ids as $id ) { wp_cache_delete( $id, 'user_meta' ); clean_user_cache( $id ); } }
            if ( $ids ) { cache_users( $ids ); update_meta_cache( 'user', $ids ); }
            foreach ( $ids as $id ) {
                $user = new WP_User( $id, '', get_current_blog_id() );
                if ( $user->exists() && ( ! is_multisite() || is_user_member_of_blog( $id, get_current_blog_id() ) ) ) { call_user_func( $callback, $user ); }
                $cursor = $id;
            }
        } while ( count( $ids ) === self::BATCH_SIZE );
        return true;
    }

    private static function ajax_guard() {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'list_users' ) ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to view authentication users.', 'hmdia-login-registration' ) ), 403 );
        }
        $nonce = '';
        if ( isset( $_POST['nonce'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Inspect the raw scalar and length before the existing unslash, sanitization and nonce verification below.
            $nonce_input = $_POST['nonce'];
            if ( is_string( $nonce_input ) && strlen( $nonce_input ) <= 64 ) {
                $nonce = sanitize_text_field( wp_unslash( $nonce_input ) );
            }
        }
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'hmdia_2fa_method_usage' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security verification failed. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        $settings = HMDIA_Registration_Settings::get_saved();
        if ( isset( $_POST['settings'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- The nonce is verified; validate exact keys and raw 0/1 strings below before copying integer settings.
            $settings_input = $_POST['settings'];
            $allowed = array( 'two_factor_enabled' );
            foreach ( self::methods() as $method ) { $allowed[] = $method['setting']; }
            if ( ! is_array( $settings_input ) || array_diff( array_keys( $settings_input ), $allowed ) ) { self::bad_request(); }
            foreach ( $settings_input as $key => $value ) {
                if ( ! is_string( $value ) || ! in_array( $value, array( '0', '1' ), true ) ) { self::bad_request(); }
                $settings[ $key ] = '1' === $value ? 1 : 0;
            }
        }
        return $settings;
    }

    private static function bad_request() {
        wp_send_json_error( array( 'message' => __( 'The user information request is invalid.', 'hmdia-login-registration' ) ), 400 );
    }

    public static function ajax_usage() {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::ajax_usage(); }
        $settings = self::ajax_guard();
        $data = self::summary( $settings );
        if ( is_wp_error( $data ) ) { wp_send_json_error( array( 'message' => $data->get_error_message() ), 503 ); }
        wp_send_json_success( $data );
    }

    public static function ajax_users() {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::ajax_users(); }
        $settings = self::ajax_guard();
        $method = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_guard() has already verified both capabilities and the method-usage nonce.
        if ( isset( $_POST['method'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- ajax_guard() verifies capabilities and nonce; the raw scalar is unslashed and strictly allowlisted below.
            $method_input = $_POST['method'];
            if ( is_string( $method_input ) ) { $method = wp_unslash( $method_input ); }
        }
        if ( ! array_key_exists( $method, self::methods() ) ) { self::bad_request(); }
        $page = 1;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read this optional field only after ajax_guard() verifies the request.
        if ( isset( $_POST['page'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- ajax_guard() has verified the request; accept only the existing unmodified 1-6 digit positive page format before casting.
            $page_input = $_POST['page'];
            if ( ! is_string( $page_input ) || ! preg_match( '/\A[1-9][0-9]{0,5}\z/', $page_input ) ) { self::bad_request(); }
            $page = (int) $page_input;
        }
        $search = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read this optional field only after ajax_guard() verifies the request.
        if ( isset( $_POST['search'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- ajax_guard() verifies the request; retain the raw scalar/length checks before unslashing and sanitizing search text.
            $search_input = $_POST['search'];
            if ( ! is_string( $search_input ) || strlen( $search_input ) > 400 ) { self::bad_request(); }
            $search = sanitize_text_field( wp_unslash( $search_input ) );
        }
        $old = HMDIA_Registration_Settings::get_saved();
        $without = $settings;
        $definitions = self::methods();
        $without[ $definitions[ $method ]['setting'] ] = 0;
        $rows = array();
        $total = 0;
        $offset = ( $page - 1 ) * self::PAGE_SIZE;
        $passkey = 'passkey' === $method;
        $mode_labels = array(
            'signin' => __( 'Passkey sign-in', 'hmdia-login-registration' ),
            '2fa'    => __( 'Passkey 2FA', 'hmdia-login-registration' ),
        );
        $scanned = self::walk_candidates( $method, $search, static function ( WP_User $user ) use ( $method, $definitions, $old, $without, $offset, $passkey, $mode_labels, &$rows, &$total ) {
            $modes = $passkey ? self::configured_passkey_modes( $user->ID ) : array();
            $active = self::current_methods( $user );
            $active_method = in_array( $method, $active, true );
            if ( $passkey ? ! $modes : ! $active_method ) { return; }
            if ( $total >= $offset && count( $rows ) < self::PAGE_SIZE ) {
                $name = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
                $labels = array();
                foreach ( $active as $key ) { if ( $key !== $method ) { $labels[] = $definitions[ $key ]['label']; } }
                $rows[] = array(
                    'id'            => $user->ID,
                    'name'          => $name ? $name : $user->display_name,
                    'username'      => $user->user_login,
                    'email'         => $user->user_email,
                    'methods'       => $labels,
                    'dependent'     => $active_method && self::loses_factor( $user, $old, $without, $active ),
                    'passkey_modes' => array_map( static function ( $mode ) use ( $mode_labels ) { return $mode_labels[ $mode ]; }, $modes ),
                );
            }
            $total++;
        }, false, $passkey );
        if ( is_wp_error( $scanned ) ) { wp_send_json_error( array( 'message' => $scanned->get_error_message() ), 503 ); }
        wp_send_json_success( array( 'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max( 1, (int) ceil( $total / self::PAGE_SIZE ) ) ) );
    }

    public static function invalidate() {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::invalidate(); }
        self::$phone_owners = array();
        delete_transient( self::CACHE_KEY );
    }

    public static function option_changed( $option, $old, $new ) {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::option_changed( $option, $old, $new ); }
        if ( self::SETTINGS_OPTION === $option || 'hmdia_pro_passkey_login_settings' === $option || 'home' === $option || 'siteurl' === $option ) { self::invalidate(); }
    }

    public static function meta_changed( $meta_id, $user_id, $key, $value ) {
        if ( self::legacy_policy_available() ) { return HMDIA_Login_Pro_Method_Usage::meta_changed( $meta_id, $user_id, $key, $value ); }
        if ( in_array( $key, array( 'sav_totp_secret', 'sav_2fa_enabled', 'sav_2fa_totp_enabled', 'sav_2fa_passkey_enabled', 'sav_2fa_sms_phone', 'sav_2fa_sms_enabled', 'sav_2fa_email_enabled', 'hmdia_passkey_usage', 'hmdia_passkey_login_enabled', 'hmdia_registration_phone', 'hmdia_registration_sms_verified_phone', 'hmdia_registration_email_verified', 'sav_email_verified', 'sav_temporary_access' ), true ) || 0 === strpos( $key, 'sav_passkeys_' ) || preg_match( '/_capabilities\z/', $key ) ) { self::invalidate(); }
    }
}
