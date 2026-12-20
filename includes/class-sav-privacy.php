<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** WordPress personal-data integration for HMDIA-owned authentication data. */
final class HMDIA_Registration_Privacy {
    public static function bootstrap() {
        add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
        add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
    }

    public static function exporters( $exporters ) {
        $exporters['hmdia-login-registration'] = array(
            'exporter_friendly_name' => __( 'HMDIA Login & Registration', 'hmdia-login-registration' ),
            'callback'               => array( __CLASS__, 'export' ),
        );
        return $exporters;
    }

    public static function erasers( $erasers ) {
        $erasers['hmdia-login-registration'] = array(
            'eraser_friendly_name' => __( 'HMDIA Login & Registration', 'hmdia-login-registration' ),
            'callback'             => array( __CLASS__, 'erase' ),
        );
        return $erasers;
    }

    public static function export( $email, $page = 1 ) {
        $page = max( 1, absint( $page ) );
        $user = 1 === $page ? get_user_by( 'email', sanitize_email( $email ) ) : false;
        $data = array();
        if ( $user instanceof WP_User ) {
            $meta_keys = array( 'hmdia_registration_phone', 'hmdia_registration_email_verified', 'hmdia_registration_last_login', 'hmdia_registration_last_activity', 'sav_2fa_enabled', 'sav_2fa_totp_enabled', 'sav_2fa_passkey_enabled', 'sav_2fa_sms_enabled', 'sav_2fa_email_enabled' );
            $items = array();
            foreach ( $meta_keys as $key ) {
                $value = get_user_meta( $user->ID, $key, true );
                if ( '' !== $value && null !== $value ) {
                    $items[] = array( 'name' => $key, 'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
                }
            }
            if ( class_exists( 'HMDIA_Registration_Profile_Image' ) && HMDIA_Registration_Profile_Image::has_custom( $user->ID ) ) {
                $items[] = array( 'name' => __( 'Profile image', 'hmdia-login-registration' ), 'value' => HMDIA_Registration_Profile_Image::url( $user->ID ) );
            }
            if ( $items ) {
                $data[] = array( 'group_id' => 'hmdia-account-security', 'group_label' => __( 'HMDIA account and security data', 'hmdia-login-registration' ), 'item_id' => 'hmdia-user-' . $user->ID, 'data' => $items );
            }
        }
        if ( 1 === $page && class_exists( HMDIA_Registration_Features::pro_class( 'activity' ) ) && method_exists( HMDIA_Registration_Features::pro_class( 'activity' ), 'privacy_export_rows' ) ) {
            $data = array_merge( $data, HMDIA_Registration_Features::pro_class( 'activity' )::privacy_export_rows( $email ) );
        }
        if ( class_exists( 'HMDIA_Registration_Form_Submissions' ) ) {
            $submissions = HMDIA_Registration_Form_Submissions::privacy_export_page( $email, $page );
            return array( 'data' => array_merge( $data, $submissions['data'] ), 'done' => $submissions['done'] );
        }
        return array( 'data' => $data, 'done' => true );
    }

    public static function erase( $email, $page = 1 ) {
        $user = get_user_by( 'email', sanitize_email( $email ) );
        $removed = false;
        $retained = false;
        $messages = array();
        if ( $user instanceof WP_User ) {
            foreach ( array( 'hmdia_registration_phone', 'sav_phone', 'hmdia_registration_sms_verified_phone', 'hmdia_registration_last_activity' ) as $key ) {
                if ( metadata_exists( 'user', $user->ID, $key ) ) {
                    delete_user_meta( $user->ID, $key );
                    $removed = true;
                }
            }
            if ( class_exists( 'HMDIA_Registration_Profile_Image' ) ) {
                $image_result = HMDIA_Registration_Profile_Image::erase_user( $user->ID );
                if ( is_wp_error( $image_result ) ) {
                    $retained = true;
                    $messages[] = __( 'The profile image could not be removed. Please retry the erasure request.', 'hmdia-login-registration' );
                } else {
                    $removed = $image_result || $removed;
                }
            }
        }
        if ( 1 === absint( $page ) && class_exists( HMDIA_Registration_Features::pro_class( 'activity' ) ) && method_exists( HMDIA_Registration_Features::pro_class( 'activity' ), 'privacy_erase_rows' ) ) {
            $removed = HMDIA_Registration_Features::pro_class( 'activity' )::privacy_erase_rows( $email ) || $removed;
        }
        if ( 1 === absint( $page ) && class_exists( 'HMDIA_Registration_Form_Submissions' ) ) {
            $removed = HMDIA_Registration_Form_Submissions::privacy_erase_rows( $email ) || $removed;
        }
        return array( 'items_removed' => $removed, 'items_retained' => $retained, 'messages' => $messages, 'done' => true );
    }

    public static function policy_text() {
        if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
            wp_add_privacy_policy_content(
                'HMDIA Login & Registration',
                wp_kses_post( __( '<p>HMDIA Login & Registration may store authentication, registration, account-security, session, anti-abuse, and Contact Form submission data required to provide the features enabled by the site administrator. Contact submissions may include the visitor-provided name, email address, subject, message, custom fields, and submission time. Contact uploads are stored as encrypted private files with filename, type and size metadata; downloads require administrator access. Files follow the configured Contact retention period and verified privacy-erasure requests. Authentication activity may include a masked IP address, a one-way IP hash, browser/user-agent information, timestamps, and authentication event details.</p><p>Profile images uploaded from the Account page are stored locally as resized images. They remain until replaced, removed, or erased with the account. HMDIA displays them on its Account pages.</p>', 'hmdia-login-registration' ) )
            );
        }
    }
}
