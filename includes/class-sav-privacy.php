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

    private static function registration_meta() {
        return array(
            HMDIA_Registration_Forms::meta_key( 'form_id' ) => __( 'Registration form ID', 'hmdia-login-registration' ),
            HMDIA_Registration_Forms::meta_key( 'method' )  => __( 'Registration method', 'hmdia-login-registration' ),
        );
    }

    const CUSTOM_FIELDS = 'hmdia_registration_registration_custom_fields';
    const SNAPSHOT = 'hmdia_registration_registration_fields_snapshot';

    /** Combine the original answers with later profile edits without repeating unchanged values. */
    private static function registration_items( $user_id ) {
        $entries = get_user_meta( $user_id, self::SNAPSHOT, true );
        $entries = is_array( $entries ) ? $entries : array();
        $custom = get_user_meta( $user_id, self::CUSTOM_FIELDS, true );
        $custom = is_array( $custom ) ? $custom : array();
        $rows = array();
        foreach ( $custom as $key => $entry ) {
            $rows[] = array( 'custom:' . $key, $entry, false );
        }
        foreach ( $entries as $key => $entry ) {
            $rows[] = array( $key, $entry, false );
        }
        foreach ( HMDIA_Registration_Field_Storage::personal_values( $user_id ) as $key => $value ) {
            $entry = $entries[ 'custom:' . $key ] ?? $custom[ $key ] ?? array();
            $entry = is_array( $entry ) ? $entry : array();
            $entry['value'] = $value;
            $rows[] = array( 'custom:' . $key, $entry, true );
        }

        $documents = HMDIA_Registration_Private_Files::registration_documents( $user_id );
        if ( is_wp_error( $documents ) ) {
            return $documents;
        }
        $seen = array();
        $items = array();
        foreach ( $rows as list( $name, $entry, $current ) ) {
            if ( ! is_array( $entry ) || ! isset( $entry['value'] ) || ! preg_match( '/\A(?:core|custom):([a-z0-9_-]+)\z/', $name, $match ) ) {
                continue;
            }
            $key = $match[1];
            $type = $entry['type'] ?? 'text';
            if ( preg_match( '/(?:^|[_-])(?:pass(?:word|wd|key|phrase|code)|otp|totp|nonce|secret|token|reset_key|recovery_code|api_key|verification_code)(?:[_-]|$)/i', $key )
                || 'code' === $key || ! in_array( $type, array( 'text', 'textarea', 'date', 'datetime', 'number', 'url', 'email', 'tel', 'phone', 'select', 'multiselect', 'radio', 'checkbox', 'hidden', 'address', 'country', 'file' ), true ) ) {
                continue;
            }
            $label = sanitize_text_field( $entry['label'] ?? '' ) ?: $key;
            $value = $entry['value'];
            if ( 'file' === $type || ( is_array( $value ) && isset( $value['attachment_id'] ) ) ) {
                // The attachment's owner record is authoritative. Never export stored URLs or paths.
                foreach ( isset( $value['attachment_id'] ) ? array( $value ) : (array) $value as $file ) {
                    $id = absint( $file['attachment_id'] ?? 0 );
                    if ( isset( $documents[ $id ] ) ) {
                        $items[] = array( 'name' => $label, 'value' => $documents[ $id ] . ' (#' . $id . ')' );
                        unset( $documents[ $id ] );
                    }
                }
                continue;
            }
            if ( is_array( $value ) ) {
                // Lists and address parts are the only structured non-file answers.
                $value = array_filter( $value, static function ( $part, $index ) {
                    return is_scalar( $part ) && ( is_int( $index ) || in_array( $index, array( 'line1', 'line2', 'city', 'state', 'postal', 'country' ), true ) );
                }, ARRAY_FILTER_USE_BOTH );
                $value = implode( ', ', array_map( 'sanitize_text_field', $value ) );
            }
            $value = is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
            if ( '' === $value || in_array( $value, $seen[ $name ] ?? array(), true ) ) {
                continue;
            }
            if ( $current && isset( $seen[ $name ] ) ) {
                /* translators: %s: Registration field label. */
                $label = sprintf( __( '%s (current value)', 'hmdia-login-registration' ), $label );
            }
            $seen[ $name ][] = $value;
            $items[] = array( 'name' => $label, 'value' => $value );
        }
        foreach ( $documents as $id => $filename ) {
            $items[] = array( 'name' => __( 'Uploaded file', 'hmdia-login-registration' ), 'value' => $filename . ' (#' . $id . ')' );
        }
        return $items;
    }

    private static function erase_registration( $user_id, &$retained ) {
        $removed = HMDIA_Registration_Private_Files::erase_registration_documents( $user_id, $retained );
        $removed = HMDIA_Registration_Field_Storage::erase_personal_values( $user_id, $retained ) || $removed;
        foreach ( array( self::CUSTOM_FIELDS, self::SNAPSHOT ) as $name ) {
            $removed = delete_user_meta( $user_id, $name ) || $removed;
            if ( metadata_exists( 'user', $user_id, $name ) ) {
                $retained = true;
            }
        }
        return $removed;
    }

    public static function export( $email, $page = 1 ) {
        $page = max( 1, absint( $page ) );
        $user = 1 === $page ? get_user_by( 'email', sanitize_email( $email ) ) : false;
        $data = array();
        if ( $user instanceof WP_User ) {
            $meta_keys = array( 'hmdia_registration_phone', 'hmdia_registration_email_verified', 'hmdia_registration_last_login', 'hmdia_registration_last_activity', 'sav_2fa_enabled', 'sav_2fa_totp_enabled', 'sav_2fa_passkey_enabled', 'sav_2fa_sms_enabled', 'sav_2fa_email_enabled' );
            $registration_meta = self::registration_meta();
            $items = array();
            foreach ( array_merge( $meta_keys, array_keys( $registration_meta ) ) as $key ) {
                $value = get_user_meta( $user->ID, $key, true );
                if ( '' !== $value && null !== $value ) {
                    $items[] = array( 'name' => $registration_meta[ $key ] ?? $key, 'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) );
                }
            }
            if ( class_exists( 'HMDIA_Registration_Profile_Image' ) && HMDIA_Registration_Profile_Image::has_custom( $user->ID ) ) {
                $items[] = array( 'name' => __( 'Profile image', 'hmdia-login-registration' ), 'value' => HMDIA_Registration_Profile_Image::url( $user->ID ) );
            }
            if ( $items ) {
                $data[] = array( 'group_id' => 'hmdia-account-security', 'group_label' => __( 'HMDIA account and security data', 'hmdia-login-registration' ), 'item_id' => 'hmdia-user-' . $user->ID, 'data' => $items );
            }
            $registration = self::registration_items( $user->ID );
            if ( is_wp_error( $registration ) ) {
                return $registration;
            }
            if ( $registration ) {
                $data[] = array( 'group_id' => 'hmdia-registration', 'group_label' => __( 'Registration details', 'hmdia-login-registration' ), 'item_id' => 'hmdia-registration-' . $user->ID, 'data' => $registration );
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
            $registration_retained = false;
            $removed = self::erase_registration( $user->ID, $registration_retained );
            if ( $registration_retained ) {
                $retained = true;
                $messages[] = __( 'Some registration answers or documents could not be removed. Please retry the erasure request.', 'hmdia-login-registration' );
            }
            $meta_keys = array( 'hmdia_registration_phone', 'sav_phone', 'hmdia_registration_sms_verified_phone', 'hmdia_registration_last_activity' );
            foreach ( array_merge( $meta_keys, array_keys( self::registration_meta() ) ) as $key ) {
                if ( metadata_exists( 'user', $user->ID, $key ) ) {
                    if ( delete_user_meta( $user->ID, $key ) ) {
                        $removed = true;
                    } else {
                        $retained = true;
                    }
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
                wp_kses_post( __( '<p>HMDIA Login & Registration may store authentication, registration, account-security, session, anti-abuse, and Contact Form submission data required to provide the features enabled by the site administrator. Registration records may include the form ID, registration method, custom answers and private documents. Personal data exports include saved answers and file references. Verified erasure requests remove those answers and documents. Private registration documents are also removed when the account is deleted. Contact submissions may include the visitor-provided name, email address, subject, message, custom fields, and submission time. Contact uploads are stored as encrypted private files with filename, type and size metadata; downloads require administrator access. Files follow the configured Contact retention period and verified privacy-erasure requests. Authentication activity may include a masked IP address, a one-way IP hash, browser/user-agent information, timestamps, and authentication event details.</p><p>Profile images uploaded from the Account page are stored locally as resized images. They remain until replaced, removed, or erased with the account. HMDIA displays them on its Account pages.</p>', 'hmdia-login-registration' ) )
            );
        }
    }
}
