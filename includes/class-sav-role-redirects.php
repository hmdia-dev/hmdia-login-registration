<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Apply the saved destination for the first matching WordPress role. */
final class HMDIA_Registration_Role_Redirects {
    public static function bootstrap() {
        // Pro 2.3.3 and earlier register the same filters at plugins_loaded priority 15.
        foreach ( array( 'HMDIA_Login_Pro_Redirects', 'SAV_Pro_Redirects' ) as $legacy ) {
            if ( class_exists( $legacy, false ) ) {
                remove_filter( 'hmdia_role_redirect_destination', array( $legacy, 'role_destination' ), 10 );
                remove_filter( 'hmdia_registration_role_redirect_destination', array( $legacy, 'registration_role_destination' ), 10 );
                remove_filter( 'hmdia_external_redirect_hosts', array( $legacy, 'external_hosts' ), 10 );
            }
        }
        add_filter( 'hmdia_role_redirect_destination', array( __CLASS__, 'login_destination' ), 10, 3 );
        add_filter( 'hmdia_registration_role_redirect_destination', array( __CLASS__, 'registration_destination' ), 10, 3 );
        add_filter( 'hmdia_external_redirect_hosts', array( __CLASS__, 'external_hosts' ), 10, 2 );
    }

    public static function login_destination( $destination, $user, $requested = '' ) {
        return self::destination( 'login', $destination, $user, $requested );
    }

    public static function registration_destination( $destination, $user, $requested = '' ) {
        return self::destination( 'registration', $destination, $user, $requested );
    }

    private static function destination( $context, $destination, $user, $requested ) {
        if ( ! ( $user instanceof WP_User ) || ! $user->exists() || ! HMDIA_Registration_Settings::get( $context . '_role_redirects_enabled' ) ) {
            return $destination;
        }

        $types = (array) HMDIA_Registration_Settings::get( $context . '_role_redirect_types' );
        $pages = (array) HMDIA_Registration_Settings::get( $context . '_role_redirect_page_ids' );
        $urls  = (array) HMDIA_Registration_Settings::get( $context . '_role_redirects' );
        foreach ( (array) $user->roles as $role ) {
            $role = sanitize_key( $role );
            if ( '' === $role ) {
                continue;
            }
            // Legacy settings stored only the URL for each role.
            $type = $types[ $role ] ?? ( ! empty( $urls[ $role ] ) ? 'external' : 'none' );
            $url  = HMDIA_Registration_Settings::resolve_redirect_destination(
                $type,
                $pages[ $role ] ?? 0,
                $urls[ $role ] ?? '',
                $requested
            );
            if ( $url ) {
                return $url;
            }
        }
        return $destination;
    }

    /** Permit only external destinations from enabled role rules. */
    public static function external_hosts( $hosts, $settings ) {
        $hosts = (array) $hosts;
        foreach ( array( 'registration', 'login' ) as $context ) {
            if ( empty( $settings[ $context . '_role_redirects_enabled' ] ) ) {
                continue;
            }
            $types = (array) ( $settings[ $context . '_role_redirect_types' ] ?? array() );
            $urls  = (array) ( $settings[ $context . '_role_redirects' ] ?? array() );
            foreach ( $urls as $role => $url ) {
                if ( 'external' !== ( $types[ $role ] ?? 'external' ) || ! is_string( $url ) ) {
                    continue;
                }
                $url  = HMDIA_Registration_Settings::resolve_redirect_destination( 'external', 0, $url );
                $host = wp_parse_url( $url, PHP_URL_HOST );
                if ( $host ) {
                    $hosts[] = strtolower( $host );
                }
            }
        }
        return array_values( array_unique( $hosts ) );
    }
}
