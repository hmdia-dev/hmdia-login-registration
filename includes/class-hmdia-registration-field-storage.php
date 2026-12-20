<?php
/**
 * Bind new custom registration fields to short user meta names at settings save.
 *
 * @package Site_Access
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class HMDIA_Registration_Field_Storage {
    const RESERVED_PREFIXES = array(
        'registration_', 'sav_', 'passkey_', 'session_', 'sms_', 'otp_', 'login_',
        'pro_', 'security_', 'auth_', 'secret_', 'hmdia_',
    );
    const OWNERS = 'hmdia_registration_field_storage';

    public static function safe_key( $name ) {
        if ( ! is_string( $name ) || ! preg_match( '/\Ahmdia_([a-z][a-z0-9_]{0,49})\z/D', $name, $match )
            || preg_match( '/_(?:capabilities|user_level)\z/D', $name ) ) {
            return false;
        }
        foreach ( self::RESERVED_PREFIXES as $prefix ) {
            if ( 0 === strpos( $match[1], $prefix ) ) {
                return false;
            }
        }
        return ! in_array( $match[1], HMDIA_Registration_Field_Keys::reserved( 'registration' ), true );
    }

    /** Only canonical, validated names can follow a field into a pending registration. */
    public static function metadata( $field ) {
        $name = $field['storage_key'] ?? '';
        return self::safe_key( $name ) ? array( 'storage_key' => $name ) : array();
    }

    /** A browser cannot change the database key of an existing field. */
    public static function bind( $rows, $stored, $importing ) {
        global $wpdb;
        $previous = array_column( $stored, null, 'key' );
        $assigned = array();
        foreach ( $stored as $field ) {
            if ( isset( $field['storage_key'] ) ) {
                $assigned[ $field['storage_key'] ] = $field['key'];
            }
        }
        foreach ( $rows as &$row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $imported = $row['storage_key'] ?? '';
            unset( $row['storage_key'] );
            $key = isset( $row['key'] ) && is_scalar( $row['key'] ) ? substr( sanitize_key( (string) $row['key'] ), 0, 45 ) : '';
            if ( isset( $previous[ $key ] ) ) {
                $row += self::metadata( $previous[ $key ] );
                continue;
            }
            // Earlier exports and legacy integrations have no short-key contract.
            if ( empty( $row['public_key'] ) || ( $importing && '' === $imported ) ) {
                continue;
            }
            $name = $importing ? $imported : 'hmdia_' . $row['public_key'];
            if ( ! self::safe_key( $name ) || ! in_array( substr( $name, 6 ), HMDIA_Registration_Field_Keys::tokens( $row ), true )
                || isset( $assigned[ $name ] ) || registered_meta_key_exists( 'user', $name ) ) {
                return self::unavailable( $row );
            }
            // Check only at field creation. User meta is shared across a network.
            $existing = $wpdb->get_row( $wpdb->prepare( "SELECT umeta_id, user_id FROM {$wpdb->usermeta} WHERE meta_key = %s ORDER BY umeta_id LIMIT 1", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Avoid claiming a key already in use on any account.
            if ( $wpdb->last_error ) {
                return self::unavailable( $row );
            }
            if ( $existing ) {
                // A reset can leave saved answers behind. Restore an exported binding only
                // with independent local proof of site, field ID, user ID and exact meta row.
                // Every subsequent read and write checks that account's own proof as well.
                $entry = $importing && '' !== $key
                    ? self::owned_entry( (int) $existing->user_id, array( 'key' => $key, 'storage_key' => $name ) )
                    : null;
                if ( ! $entry || (int) $existing->umeta_id !== (int) $entry->umeta_id ) {
                    return self::unavailable( $row );
                }
            }
            $row['storage_key'] = $name;
            $assigned[ $name ] = $key;
        }
        unset( $row );
        return $rows;
    }

    private static function unavailable( $row ) {
        $label = sanitize_text_field( $row['label'] ?? '' );
        /* translators: %s: field label. */
        return new WP_Error( 'hmdia_field_storage_reserved', sprintf( __( 'Choose another field key for “%s”. That name is reserved or already in use.', 'hmdia-login-registration' ), $label ) );
    }

    private static function matching_entry( $user_id, $owner ) {
        $entry = get_metadata_by_mid( 'user', $owner['mid'] ?? 0 );
        return $entry && (int) $entry->user_id === (int) $user_id && $entry->meta_key === $owner['name'] ? $entry : null;
    }

    /** A plugin or another site may have claimed the name after the form was saved. */
    private static function owned_entry( $user_id, $field ) {
        foreach ( get_user_meta( $user_id, self::OWNERS ) as $owner ) {
            if ( is_array( $owner ) && ( $owner['site'] ?? 0 ) === get_current_blog_id()
                && ( $owner['field'] ?? '' ) === $field['key'] && ( $owner['name'] ?? '' ) === $field['storage_key'] ) {
                $entry = self::matching_entry( $user_id, $owner );
                if ( $entry ) {
                    return $entry;
                }
            }
        }
        return null;
    }

    public static function read( $user_id, $field, $original = '' ) {
        if ( isset( $field['storage_key'] ) ) {
            $entry = self::owned_entry( $user_id, $field );
            return $entry ? $entry->meta_value : $original;
        }
        $name = 'hmdia_registration_reg_field_' . $field['key'];
        return metadata_exists( 'user', $user_id, $name ) ? get_user_meta( $user_id, $name, true ) : $original;
    }

    public static function write( $user_id, $field, $value, $profile = false ) {
        if ( ! isset( $field['storage_key'] ) ) {
            $name = 'hmdia_registration_reg_field_' . $field['key'];
            return ( $profile && get_user_meta( $user_id, $name, true ) === $value )
                || update_user_meta( $user_id, $name, $profile ? wp_slash( $value ) : $value );
        }
        $name = $field['storage_key'];
        if ( ! self::safe_key( $name ) || registered_meta_key_exists( 'user', $name ) ) {
            return false;
        }
        if ( metadata_exists( 'user', $user_id, $name ) ) {
            $entry = self::owned_entry( $user_id, $field );
            return $entry && ( $entry->meta_value === $value || update_metadata_by_mid( 'user', $entry->umeta_id, $value ) );
        }
        $mid = add_user_meta( $user_id, $name, wp_slash( $value ), true );
        if ( ! is_int( $mid ) || $mid < 1 ) {
            return false;
        }
        $owner = array( 'site' => get_current_blog_id(), 'field' => $field['key'], 'name' => $name, 'mid' => $mid );
        if ( ! add_user_meta( $user_id, self::OWNERS, $owner ) ) {
            delete_metadata_by_mid( 'user', $mid );
            return false;
        }
        return true;
    }

    /** Called only on opted-in uninstall, before the normal cleanup removes the ownership records. */
    public static function uninstall() {
        if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
            return;
        }
        global $wpdb;
        $after = 0;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only exact ownership records, paged by primary key during uninstall.
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND umeta_id > %d ORDER BY umeta_id LIMIT 200", self::OWNERS, $after ) );
            foreach ( (array) $rows as $row ) {
                $after = (int) $row->umeta_id;
                $owner = maybe_unserialize( $row->meta_value );
                if ( is_array( $owner ) && self::safe_key( $owner['name'] ?? '' ) ) {
                    $entry = self::matching_entry( $row->user_id, $owner );
                    if ( $entry ) {
                        delete_metadata_by_mid( 'user', $entry->umeta_id );
                    }
                }
            }
        } while ( count( (array) $rows ) === 200 );
    }
}
