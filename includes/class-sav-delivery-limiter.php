<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Outbound verification-message budgets, independent of authentication attempts. */
final class HMDIA_Registration_Delivery_Limiter {
    // Keep the existing counter names and windows when an administrator edits the limits.
    const EMAIL_LIMITS = array(
        'email_destination_short' => array( 'default' => 5, 'max' => 30 ),
        'email_destination_hour'  => array( 'default' => 12, 'max' => 120 ),
        'email_ip_hour'           => array( 'default' => 30, 'max' => 1000 ),
    );

    public static function sanitize_limit( $key, $value ) {
        $rule = self::EMAIL_LIMITS[ $key ];
        if ( ! is_scalar( $value ) || ! preg_match( '/^[0-9]+$/D', (string) $value ) ) {
            return $rule['default'];
        }
        return max( 1, min( (int) $value, $rule['max'] ) );
    }

    private static function email_limit( $key ) {
        return self::sanitize_limit( $key, HMDIA_Registration_Settings::get_saved( 'verification_' . $key ) );
    }

    private static function wait_message( $seconds ) {
        $minutes = intdiv( $seconds, MINUTE_IN_SECONDS );
        $seconds %= MINUTE_IN_SECONDS;
        /* translators: %d: Number of minutes until another email can be requested. */
        $mins = sprintf( _n( '%d minute', '%d minutes', $minutes, 'hmdia-login-registration' ), $minutes );
        /* translators: %d: Number of seconds until another email can be requested. */
        $secs = sprintf( _n( '%d second', '%d seconds', $seconds, 'hmdia-login-registration' ), $seconds );
        $wait = $minutes ? $mins : $secs;
        if ( $minutes && $seconds ) {
            /* translators: 1: Minutes, 2: seconds. */
            $wait = sprintf( __( '%1$s and %2$s', 'hmdia-login-registration' ), $mins, $secs );
        }
        /* translators: %s: Time remaining before another verification email can be requested. */
        return sprintf( __( 'Too many verification messages were requested. Please try again in %s.', 'hmdia-login-registration' ), $wait );
    }

    public static function allow( $channel, $destination ) {
        $channel = sanitize_key( (string) $channel );
        $destination = strtolower( trim( (string) $destination ) );
        if ( ! in_array( $channel, array( 'email', 'sms' ), true ) || '' === $destination ) {
            return new WP_Error( 'sav_delivery_invalid', __( 'The verification destination is invalid.', 'hmdia-login-registration' ) );
        }
        $ip = HMDIA_Registration_Security::client_ip();
        $ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
        // Reserve the IP budget first to bound the number of destination records.
        $checks = 'sms' === $channel
            ? array(
                array( 'sms_ip_hour', $ip, 10, HOUR_IN_SECONDS ),
                array( 'sms_ip_day', $ip, 30, DAY_IN_SECONDS ),
                array( 'sms_destination_short', $destination, 3, 10 * MINUTE_IN_SECONDS ),
                array( 'sms_destination_day', $destination, 10, DAY_IN_SECONDS ),
            )
            : array(
                array( 'email_ip_hour', $ip, self::email_limit( 'email_ip_hour' ), HOUR_IN_SECONDS ),
                array( 'email_destination_short', $destination, self::email_limit( 'email_destination_short' ), 15 * MINUTE_IN_SECONDS ),
                array( 'email_destination_hour', $destination, self::email_limit( 'email_destination_hour' ), HOUR_IN_SECONDS ),
            );
        foreach ( $checks as $check ) {
            $result = HMDIA_Registration_Request_Limiter::allow( 'delivery_' . $check[0], $check[1], $check[2], $check[3] );
            if ( is_wp_error( $result ) ) {
                $data = $result->get_error_data();
                if ( 'email' === $channel && ! empty( $data['retry_after'] ) ) {
                    // Earlier reservations can also have reached their cap. Read without consuming another attempt.
                    foreach ( $checks as $other ) {
                        if ( $other[0] !== $check[0] ) {
                            $data['retry_after'] = max( $data['retry_after'], HMDIA_Registration_Request_Limiter::remaining_wait( 'delivery_' . $other[0], $other[1], $other[2] ) );
                        }
                    }
                    return new WP_Error( 'sav_delivery_limited', self::wait_message( $data['retry_after'] ), $data );
                }
                return new WP_Error( 'sav_delivery_limited', __( 'Too many verification messages were requested. Please wait before trying again.', 'hmdia-login-registration' ), $result->get_error_data() );
            }
        }
        return true;
    }
}
