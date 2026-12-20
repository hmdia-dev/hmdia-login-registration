<?php
namespace HMDIA\LoginRegistration;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Stable, collision-resistant public API for HMDIA add-ons.
 *
 * Core uses HMDIA_Registration_* class names. First-party and third-party
 * integrations should target this namespace and documented hooks so internal
 * refactors do not require an ecosystem-wide rewrite.
 */
final class Extensions {
    /** Presentation hooks and shared settings transport for form-flow add-ons. */
    const FORM_FLOW_PRESENTATION_API_VERSION = 1;
    const FORM_FLOW_SETTINGS_API_VERSION = 1;
    /** Server-side custom-field selection before validation, uploads and snapshots. */
    const FORM_CONDITIONS_API_VERSION = 2;

    public static function register_module( $id, $module = null, $features = array() ) {
        return \HMDIA_Registration_Features::register_module( $id, $module, $features );
    }

    public static function unregister_module( $id ) {
        return \HMDIA_Registration_Features::unregister_module( $id );
    }

    public static function module( $id ) {
        return \HMDIA_Registration_Features::module( $id );
    }

    public static function module_active( $id ) {
        return \HMDIA_Registration_Features::module_active( $id );
    }

    public static function feature_available( $id ) {
        return \HMDIA_Registration_Features::available( $id );
    }

    /**
     * Ask the installed commercial provider whether a first-party add-on is
     * covered by the site's HMDIA Pro entitlement. Core never inspects a key.
     */
    public static function addon_entitled( $id ) {
        return \HMDIA_Registration_Features::addon_entitled( $id );
    }

    public static function feature_catalog() {
        return \HMDIA_Registration_Features::catalog();
    }

    /**
     * Read account reporting metadata for a site administrator.
     *
     * Returns no credentials and does not change authentication or sessions.
     *
     * @param int $user_id WordPress user ID belonging to this site.
     * @return array Empty when the caller or target is not permitted.
     */
    public static function user_reporting_context( $user_id ) {
        $user_id = \HMDIA_Registration_Security::request_positive_id( array( 'user_id' => $user_id ), 'user_id' );
        if ( ! current_user_can( 'manage_options' ) || ! $user_id || ! get_userdata( $user_id ) ) {
            return array();
        }
        if ( is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
            return array();
        }
        $state = \HMDIA_Registration_Settings::user_session_state( $user_id );
        $provider = \HMDIA_Registration_Features::pro_class( 'strong-auth' );
        return array(
            'last_activity' => absint( $state['last_activity'] ),
            'last_login' => absint( $state['last_login'] ),
            'online' => (bool) $state['online'],
            'tracking_enabled' => (bool) $state['tracking_enabled'],
            'approval_status' => \HMDIA_Registration_Registration_Access::status( $user_id ),
            'two_factor' => is_callable( array( $provider, 'user_opted_in' ) ) ? (bool) $provider::user_opted_in( $user_id ) : null,
            'passkey' => is_callable( array( $provider, 'user_has_passkey' ) ) ? (bool) $provider::user_has_passkey( $user_id ) : null,
        );
    }

    public static function core_version() {
        return defined( 'HMDIA_REGISTRATION_VERSION' ) ? HMDIA_REGISTRATION_VERSION : '';
    }
}
