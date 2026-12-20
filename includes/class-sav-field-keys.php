<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class HMDIA_Registration_Field_Keys {
    private const MAX_LENGTH = 50;
    private const CONTACT_KEYS = array( 'name', 'email', 'phone', 'subject', 'message' );

    public static function reserved( $surface ) {
        $common = array(
            'all_fields', 'site_name', 'site_url', 'year', 'submission_date',
            'username', 'first_name', 'last_name', 'email', 'phone', 'password',
            'password_confirm', 'user_login', 'user_email', 'user_pass', 'user_url',
            'user_id', 'user_name', 'display_name', 'nickname', 'passkey', 'otp',
            'code', 'reset_key', 'verification_token', 'recovery_code', 'login_url',
            'registration_url', 'account_url', 'reset_url', 'reset_link',
            'verification_link', 'expires_minutes', 'old_email', 'new_email',
            'ip', 'time', 'registration_method', 'registration_fields', 'review_url',
            'roles', 'deleted_by', 'signin_method',
        );

        return 'contact' === $surface ? array_values( array_unique( array_merge( self::CONTACT_KEYS, $common ) ) ) : $common;
    }

    public static function public_key( $field ) {
        return ! empty( $field['public_key'] ) && self::valid( $field['public_key'] )
            ? $field['public_key']
            : ( $field['key'] ?? '' );
    }

    public static function tokens( $field ) {
        return array_values( array_unique( array_filter( array_merge(
            array( self::public_key( $field ), $field['key'] ?? '' ),
            self::aliases( $field )
        ), array( self::class, 'valid_legacy' ) ) ) );
    }

    private static function valid( $value ) {
        return is_string( $value ) && 1 === preg_match( '/\A[a-z][a-z0-9_]{0,49}\z/D', $value );
    }

    private static function valid_legacy( $value ) {
        return is_string( $value ) && 1 === preg_match( '/\A[a-z0-9_-]{1,50}\z/D', $value );
    }

    private static function aliases( $field ) {
        return isset( $field['key_aliases'] ) && is_array( $field['key_aliases'] )
            ? array_values( array_unique( array_filter( $field['key_aliases'], array( self::class, 'valid_legacy' ) ) ) )
            : array();
    }

    private static function is_builtin( $key, $surface ) {
        return 'contact' === $surface && in_array( $key, self::CONTACT_KEYS, true );
    }

    /** The stored row key stays stable so existing entries and form rules can still look up this field. */
    public static function metadata( $field, $key, $surface ) {
        if ( self::is_builtin( $key, $surface ) ) {
            return array();
        }
        $metadata = array();
        $public = $field['public_key'] ?? '';
        if ( self::valid( $public ) && ! in_array( $public, self::reserved( $surface ), true ) ) {
            $metadata['public_key'] = $public;
        }
        $aliases = array_diff( self::aliases( $field ), array( $public, $key ) );
        if ( $aliases ) {
            $metadata['key_aliases'] = array_values( $aliases );
        }
        return $metadata;
    }

    /** Suggest a readable public name for fields created by the previous builder. */
    public static function suggest_existing( $fields, $surface ) {
        $used = array_fill_keys( self::reserved( $surface ), true );
        foreach ( $fields as $field ) {
            foreach ( self::tokens( $field ) as $token ) {
                $used[ $token ] = true;
            }
        }
        foreach ( $fields as &$field ) {
            if ( isset( $field['public_key'] ) || ! preg_match( '/\A(?:field|contact)_[a-z0-9]{8}_[a-z0-9]{3,7}\z/D', $field['key'] ?? '' ) ) {
                continue;
            }
            $base = strtolower( remove_accents( $field['label'] ?? '' ) );
            $base = trim( preg_replace( '/[^a-z0-9]+/', '_', $base ), '_' );
            $base = '' === $base ? 'field' : $base;
            if ( preg_match( '/\A[0-9]/', $base ) ) {
                $base = 'field_' . $base;
            }
            $candidate = substr( $base, 0, self::MAX_LENGTH );
            for ( $suffix = 2; isset( $used[ $candidate ] ); $suffix++ ) {
                $ending = '_' . $suffix;
                $candidate = rtrim( substr( $base, 0, self::MAX_LENGTH - strlen( $ending ) ), '_' ) . $ending;
            }
            $field['public_key'] = $candidate;
            $used[ $candidate ] = true;
        }
        unset( $field );
        return $fields;
    }

    private static function row_error( $code, $format, $row ) {
        $label = isset( $row['label'] ) && is_string( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
        return new WP_Error( $code, sprintf( $format, $label ?: __( 'Custom field', 'hmdia-login-registration' ) ) );
    }

    /** Accept current names and preserve old names without allowing them to be assigned to another field. */
    public static function resolve( $rows, $stored, $surface, $importing = false ) {
        if ( ! is_array( $rows ) ) {
            return new WP_Error( 'hmdia_field_key_shape', __( 'The custom field settings are invalid.', 'hmdia-login-registration' ) );
        }

        $previous = array();
        $owners = array();
        foreach ( $stored as $field ) {
            $key = $field['key'] ?? '';
            if ( ! self::valid_legacy( $key ) ) {
                continue;
            }
            $previous[ $key ] = $field;
            foreach ( self::tokens( $field ) as $token ) {
                $owners[ $token ] = $key;
            }
        }

        $seen = array();
        $reserved = self::reserved( $surface );
        foreach ( $rows as &$row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $key = isset( $row['key'] ) && is_scalar( $row['key'] ) ? substr( sanitize_key( (string) $row['key'] ), 0, 'registration' === $surface ? 45 : self::MAX_LENGTH ) : '';
            $old = $previous[ $key ] ?? array();
            $old_public = self::public_key( $old );
            $requested = array_key_exists( 'public_key', $row ) ? $row['public_key'] : $old_public;
            $has_public = array_key_exists( 'public_key', $row );
            // The registration editor displays a fixed user meta prefix. Email variables use the suffix.
            $prefixed = 'registration' === $surface && ! $importing && ( ! $old || isset( $old['storage_key'] ) );
            if ( $prefixed && is_string( $requested ) ) {
                $requested = preg_replace( '/\A(?:hmdia_)+/', '', $requested );
            }
            $aliases = self::aliases( $old );
            if ( $importing ) {
                $imported_aliases = self::aliases( $row );
                if ( array_intersect( $imported_aliases, $reserved ) ) {
                    return self::row_error( 'hmdia_field_key_format', /* translators: %s: field label. */ __( 'A previous field key for “%s” is reserved.', 'hmdia-login-registration' ), $row );
                }
                $aliases = array_unique( array_merge( $aliases, $imported_aliases ) );
            }
            unset( $row['public_key'], $row['key_aliases'] );

            if ( self::is_builtin( $key, $surface ) || ( 'registration' === $surface && '' === ( $row['label'] ?? '' ) ) ) {
                continue;
            }
            if ( '' !== $key && ( isset( $seen[ $key ] ) || ( isset( $owners[ $key ] ) && $owners[ $key ] !== $key ) ) ) {
                return self::row_error( 'hmdia_field_key_duplicate', /* translators: %s: field label. */ __( 'Choose a different field key for “%s”. This key is already used by another field.', 'hmdia-login-registration' ), $row );
            }
            if ( ! $has_public && ! $old && ! $aliases ) {
                // Accept the pre-existing settings shape when a caller does not send a public key.
                if ( '' !== $key ) {
                    $seen[ $key ] = $key;
                }
                continue;
            }
            if ( ! $has_public && ! $old ) {
                $requested = $key;
            }
            if ( ( $requested !== $old_public || ! $old ) && ( ! self::valid( $requested ) || in_array( $requested, $reserved, true )
                || ( $prefixed && ! HMDIA_Registration_Field_Storage::safe_key( 'hmdia_' . $requested ) ) ) ) {
                return self::row_error( 'hmdia_field_key_format', /* translators: %s: field label. */ __( 'Enter a valid field key for “%s”. Use lowercase English letters, numbers, and underscores. Start with a letter and choose a key that is not reserved.', 'hmdia-login-registration' ), $row );
            }
            if ( $old_public !== $requested && $old_public !== $key && self::valid_legacy( $old_public ) ) {
                $aliases[] = $old_public;
            }
            $row['public_key'] = $requested;
            $row['key_aliases'] = $aliases;
            $tokens = self::tokens( array( 'key' => $key ) + $row );
            foreach ( $tokens as $token ) {
                if ( ( isset( $owners[ $token ] ) && $owners[ $token ] !== $key ) || isset( $seen[ $token ] ) ) {
                    return self::row_error( 'hmdia_field_key_duplicate', /* translators: %s: field label. */ __( 'Choose a different field key for “%s”. This key is already used by another field.', 'hmdia-login-registration' ), $row );
                }
                $seen[ $token ] = $key;
            }
        }
        unset( $row );
        return $rows;
    }

    public static function render_readonly_control( $key, $surface ) {
        $input_id = wp_unique_id( 'hmdia-readonly-key-' );
        ?>
        <div class="<?php echo 'contact' === $surface ? 'sav-field' : 'ui-field'; ?>">
            <span><label for="<?php echo esc_attr( $input_id ); ?>"><?php esc_html_e( 'Field key', 'hmdia-login-registration' ); ?></label></span>
            <div class="hmdia-key-control" dir="ltr">
                <input id="<?php echo esc_attr( $input_id ); ?>" type="text" value="<?php echo esc_attr( $key ); ?>" readonly>
            </div>
        </div>
        <?php
    }

    public static function render_control( $name, $field, $surface ) {
        $key = self::public_key( $field );
        $key = '__KEY__' === $key ? '' : $key;
        $label = __( 'Field key', 'hmdia-login-registration' );
        $input_id = 'hmdia-public-field-key-' . $surface . '-' . sanitize_html_class( $field['key'] );
        $prefixed = 'registration' === $surface && ( '__KEY__' === $field['key'] || isset( $field['storage_key'] ) );
        $help = array(
            __( 'Use this key in email variables. Start with a lowercase English letter and use up to 50 lowercase letters, numbers or underscores. Choose a unique key that is not reserved.', 'hmdia-login-registration' ),
        );
        if ( $prefixed ) {
            $help[] = __( 'Enter only the part after hmdia_. For example, father_name saves the answer under hmdia_father_name. The fixed prefix does not count toward the limit.', 'hmdia-login-registration' );
            if ( isset( $field['storage_key'] ) ) {
                /* translators: %s: stored user meta key. */
                $help[] = sprintf( __( 'The saved database key is %s. It stays the same if you rename this field key.', 'hmdia-login-registration' ), $field['storage_key'] );
            }
        }
        ?>
        <div class="<?php echo 'contact' === $surface ? 'sav-field' : 'ui-field'; ?>">
            <span class="sav-option-label-line">
                <label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $label ); ?></label>
                <?php HMDIA_Registration_Settings::render_info_help( $input_id, $label, $help, true ); ?>
            </span>
            <div class="hmdia-key-control<?php echo $prefixed ? ' hmdia-prefixed-key' : ''; ?>" dir="ltr">
                <?php if ( $prefixed ) : ?>
                    <span id="<?php echo esc_attr( $input_id . '-prefix' ); ?>">hmdia_</span>
                <?php endif; ?>
                <input id="<?php echo esc_attr( $input_id ); ?>" type="text" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $key ); ?>" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="<?php esc_attr_e( 'e.g. father_name', 'hmdia-login-registration' ); ?>"
                    <?php if ( $prefixed ) : ?>
                        data-hmdia-field-key-prefixes="<?php echo esc_attr( wp_json_encode( HMDIA_Registration_Field_Storage::RESERVED_PREFIXES ) ); ?>"
                    <?php else : ?>
                        maxlength="<?php echo esc_attr( self::MAX_LENGTH ); ?>"
                    <?php endif; ?>
                    data-hmdia-field-public-key
                    data-hmdia-field-key-original="<?php echo esc_attr( $key ); ?>"
                    data-hmdia-field-key-aliases="<?php echo esc_attr( wp_json_encode( self::aliases( $field ) ) ); ?>"
                    data-hmdia-field-key-reserved="<?php echo esc_attr( wp_json_encode( self::reserved( $surface ) ) ); ?>"
                    data-hmdia-field-key-format="<?php esc_attr_e( 'Start with a lowercase letter. Use up to 50 lowercase English letters, numbers or underscores.', 'hmdia-login-registration' ); ?>"
                    data-hmdia-field-key-hyphen="<?php esc_attr_e( 'Use underscores (_) instead of hyphens (-).', 'hmdia-login-registration' ); ?>"
                    data-hmdia-field-key-restricted="<?php esc_attr_e( 'This field key is reserved. Choose a different key.', 'hmdia-login-registration' ); ?>"
                    data-hmdia-field-key-duplicate="<?php esc_attr_e( 'This key is already used by another field.', 'hmdia-login-registration' ); ?>"
                    data-hmdia-field-key-normalize="<?php echo esc_attr( /* translators: %s: proposed normalized field key. */ __( 'Use “%s” as the field key?', 'hmdia-login-registration' ) ); ?>"
                    aria-describedby="<?php echo esc_attr( ( $prefixed ? $input_id . '-prefix ' : '' ) . $input_id . '-status' ); ?>">
            </div>
            <small id="<?php echo esc_attr( $input_id . '-status' ); ?>" data-hmdia-field-key-status hidden aria-live="polite"></small>
        </div>
        <?php
    }
}
