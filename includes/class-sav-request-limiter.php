<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Database-backed attempt budgets shared by Core and add-ons. */
final class HMDIA_Registration_Request_Limiter {
    const PREFIX = 'hmdia_rl_';

    public static function bootstrap() {
        add_action( 'hmdia_rate_limit_cleanup', array( __CLASS__, 'cleanup' ) );
        add_action( 'init', array( __CLASS__, 'schedule_cleanup' ) );
    }

    public static function schedule_cleanup() {
        if ( ! HMDIA_Registration_Compatibility::wp_next_scheduled( 'hmdia_rate_limit_cleanup' ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'hmdia_rate_limit_cleanup' );
        }
    }

    private static function key( $scope, $identity ) {
        return self::PREFIX . hash_hmac( 'sha256', (string) $scope . '|' . (string) $identity, wp_salt( 'nonce' ) );
    }

    /** Reserve an attempt before expensive work. Denials never extend the window. */
    public static function allow( $scope, $identity, $limit, $window ) {
        global $wpdb;
        $key = self::key( $scope, $identity );
        $limit = max( 1, absint( $limit ) );
        $window = min( DAY_IN_SECONDS, max( MINUTE_IN_SECONDS, absint( $window ) ) );
        return HMDIA_Registration_Security::with_lock( $key, static function () use ( $wpdb, $key, $limit, $window ) {
            // Direct reads deliberately bypass per-request and persistent object caches.
            // Every writer for this namespace holds the same database advisory lock.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Security counter namespace deliberately bypasses object caches; allow/reset share a database lock and cleanup has a grace interval.
            $stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
            if ( $wpdb->last_error ) {
                return new WP_Error( 'hmdia_rate_unavailable', __( 'Request protection is temporarily unavailable. Please try again.', 'hmdia-login-registration' ) );
            }
            $parts = explode( ':', (string) $stored, 2 );
            $expires = isset( $parts[0] ) ? absint( $parts[0] ) : 0;
            $count = isset( $parts[1] ) ? absint( $parts[1] ) : 0;
            $now = time();
            if ( $expires <= $now ) {
                $expires = $now + $window;
                $count = 0;
            }
            if ( $count >= $limit ) {
                return new WP_Error( 'hmdia_rate_limited', __( 'Too many requests. Please wait before trying again.', 'hmdia-login-registration' ), array( 'retry_after' => max( 1, $expires - $now ) ) );
            }
            $value = $expires . ':' . ( $count + 1 );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Security counter namespace deliberately bypasses object caches; allow/reset share a database lock and cleanup has a grace interval.
            $written = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), autoload = 'no'", $key, $value ) );
            return false === $written
                ? new WP_Error( 'hmdia_rate_unavailable', __( 'Request protection is temporarily unavailable. Please try again.', 'hmdia-login-registration' ) )
                : true;
        } );
    }

    /** Read-only snapshot for the retry message when several delivery limits overlap. */
    public static function remaining_wait( $scope, $identity, $limit ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Same uncached counters used by allow().
        $stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::key( $scope, $identity ) ) );
        $parts = explode( ':', (string) $stored, 2 );
        return (int) ( $parts[1] ?? 0 ) >= $limit ? max( 0, (int) $parts[0] - time() ) : 0;
    }

    public static function reset( $scope, $identity ) {
        global $wpdb;
        $key = self::key( $scope, $identity );
        return HMDIA_Registration_Security::with_lock( $key, static function () use ( $wpdb, $key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Security counter namespace deliberately bypasses object caches; allow/reset share a database lock and cleanup has a grace interval.
            return $wpdb->delete( $wpdb->options, array( 'option_name' => $key ), array( '%s' ) );
        } );
    }

    public static function cleanup() {
        global $wpdb;
        // A grace interval avoids deleting a row renewed by a concurrent request.
        $prefix = $wpdb->esc_like( self::PREFIX ) . '%';
        $expired_before = time() - HOUR_IN_SECONDS;
        if ( HMDIA_Registration_Security::uses_sqlite() ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Security counter namespace deliberately bypasses object caches.
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(CASE WHEN LOCATE(':', option_value) > 0 THEN SUBSTRING(option_value, 1, LOCATE(':', option_value) - 1) ELSE option_value END AS UNSIGNED) < %d LIMIT 1000", $prefix, $expired_before ) );
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Security counter namespace deliberately bypasses object caches.
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d LIMIT 1000", $prefix, $expired_before ) );
    }
}
