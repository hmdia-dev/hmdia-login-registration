<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Recent administrator tests, matched to the saved connection details. */
final class HMDIA_Registration_Connection_Status {
    private static function saved_details( $provider ) {
        if ( in_array( $provider, array( 'recaptcha_v3', 'turnstile' ), true ) ) {
            $prefix = 'recaptcha_v3' === $provider ? 'recaptcha' : 'turnstile';
            return array(
                trim( (string) HMDIA_Registration_Settings::get_saved( $prefix . '_site_key' ) ),
                trim( (string) HMDIA_Registration_Settings::get_saved( $prefix . '_secret_key' ) ),
                'recaptcha_v3' === $provider ? (string) min( 0.9, max( 0.1, (float) HMDIA_Registration_Settings::get_saved( 'recaptcha_v3_score' ) ) ) : '',
            );
        }
        if ( 'sms' === $provider && class_exists( 'HMDIA_Registration_SMS' ) ) {
            return array(
                trim( (string) HMDIA_Registration_Settings::get_saved( 'twilio_account_sid' ) ),
                HMDIA_Registration_SMS::decrypt_auth_token( HMDIA_Registration_Settings::get_saved( 'twilio_auth_token' ) ),
                HMDIA_Registration_SMS::normalize_sender( HMDIA_Registration_Settings::get_saved( 'twilio_from_number' ) ),
            );
        }
        return array();
    }

    private static function fingerprint( $provider, $details ) {
        return hash_hmac( 'sha256', wp_json_encode( array( $provider, $details, home_url( '/' ), site_url( '/' ) ) ), wp_salt( 'auth' ) );
    }

    private static function record( $provider, $details, $success ) {
        if ( ! current_user_can( 'manage_options' ) || ! in_array( $provider, array( 'recaptcha_v3', 'turnstile', 'sms' ), true ) || empty( $details[0] ) || empty( $details[1] ) ) {
            return;
        }
        $fingerprint = self::fingerprint( $provider, $details );
        if ( ! hash_equals( self::fingerprint( $provider, self::saved_details( $provider ) ), $fingerprint ) ) {
            return;
        }
        update_option( 'hmdia_registration_connection_test_' . $provider, array(
            'fingerprint' => $fingerprint,
            'success' => (bool) $success,
            'tested_at' => time(),
        ), false );
    }

    public static function record_captcha( $provider, $secret, $site_key, $minimum_score, $success ) {
        if ( ! in_array( $provider, array( 'recaptcha_v3', 'turnstile' ), true ) ) {
            return;
        }
        self::record( $provider, array(
            trim( (string) $site_key ), trim( (string) $secret ),
            'recaptcha_v3' === $provider ? (string) min( 0.9, max( 0.1, (float) $minimum_score ) ) : '',
        ), $success );
    }

    public static function record_sms( $sid, $token, $from, $success ) {
        self::record( 'sms', array( trim( (string) $sid ), (string) $token, HMDIA_Registration_SMS::normalize_sender( $from ) ), $success );
    }

    /** Empty means configured but not recently tested for these saved details. */
    public static function result( $provider ) {
        if ( ! in_array( $provider, array( 'recaptcha_v3', 'turnstile', 'sms' ), true ) ) {
            return '';
        }
        $record = get_option( 'hmdia_registration_connection_test_' . $provider, array() );
        if ( ! is_array( $record ) || ! isset( $record['fingerprint'], $record['tested_at'], $record['success'] ) || ! is_string( $record['fingerprint'] ) || ! is_int( $record['tested_at'] ) || ! is_bool( $record['success'] ) || $record['tested_at'] > time() || $record['tested_at'] < time() - DAY_IN_SECONDS || ! hash_equals( self::fingerprint( $provider, self::saved_details( $provider ) ), $record['fingerprint'] ) ) {
            return '';
        }
        return $record['success'] ? 'passed' : 'failed';
    }
}
