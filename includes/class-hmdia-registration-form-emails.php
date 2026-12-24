<?php
defined( 'ABSPATH' ) || exit;

/** Form-specific registration messages use the shared sender, design and delivery rules. */
final class HMDIA_Registration_Form_Emails {
    const TYPES = array(
        'registration_otp', 'registration_link', 'registration', 'admin_registration',
        'approval_pending_user', 'approval_user', 'approval_rejected_user', 'approval_admin',
    );

    public static function selected() {
        $id = HMDIA_Registration_Forms::parse_id( HMDIA_Registration_Security::get_scalar( 'hmdia_registration_email_form', 10 ) );
        // Existing overrides for form zero remain editable until inheritance is restored.
        if ( 0 === $id && empty( HMDIA_Registration_Forms::record( 0 )['emails']['custom'] ) ) {
            return null;
        }
        return isset( HMDIA_Registration_Forms::choices()[ $id ] ) ? $id : null;
    }

    public static function supports( $type ) {
        return in_array( $type, self::TYPES, true );
    }

    public static function overrides( $type, $vars ) {
        if ( ! self::supports( $type ) ) {
            return array();
        }
        if ( isset( $vars['_registration_email_form'] ) ) {
            $id = $vars['_registration_email_form'];
        } else {
            $user_id = absint( $vars['user_id'] ?? 0 );
            if ( ! $user_id || ! metadata_exists( 'user', $user_id, HMDIA_Registration_Forms::meta_key( 'form_id' ) ) ) {
                return array();
            }
            $id = HMDIA_Registration_Forms::user_form( $user_id );
        }
        $mail = HMDIA_Registration_Forms::record( $id )['emails'] ?? array();
        return ! empty( $mail['custom'] ) ? array( '_context' => self::context( $id ) ) + ( $mail['templates'] ?? array() ) : array();
    }

    public static function context( $id ) {
        return 'registration_form_' . (int) $id . '_';
    }

    public static function input_keys() {
        $keys = array( 'form_mail_id', 'form_mail_revision', 'form_mail_default' );
        foreach ( self::TYPES as $type ) {
            $keys[] = 'form_mail_' . $type . '_subject';
            $keys[] = 'form_mail_' . $type . '_body';
        }
        return $keys;
    }

    /** Keep the global templates intact when the form editor is open. */
    public static function collect( &$out, $input, $stored, $defaults ) {
        if ( ! isset( $input['form_mail_id'] ) ) {
            return true;
        }
        $id = HMDIA_Registration_Forms::parse_id( $input['form_mail_id'] );
        $old = $stored[ HMDIA_Registration_Forms::KEY ]['items'][ $id ]['emails'] ?? array();
        if ( ( 0 === $id && empty( $old['custom'] ) )
            || ! isset( HMDIA_Registration_Forms::choices()[ $id ] )
            || (string) ( $old['revision'] ?? 0 ) !== ( $input['form_mail_revision'] ?? '' ) ) {
            return HMDIA_Registration_Forms::unavailable();
        }
        $mail = $old;
        $custom = empty( $input['form_mail_default'] );
        $required = array( 'registration_otp' => '{code}', 'registration_link' => '{verification_link}' );
        foreach ( self::TYPES as $type ) {
            foreach ( array( '_subject', '_body' ) as $suffix ) {
                $key = $type . $suffix;
                $out[ $key ] = $stored[ $key ] ?? $defaults[ $key ];
                if ( ! $custom ) {
                    continue;
                }
                $value = $input[ 'form_mail_' . $key ] ?? '';
                $value = '_subject' === $suffix ? sanitize_text_field( $value ) : wp_kses_post( $value );
                if ( ! trim( $value ) ) {
                    return new WP_Error( 'form_email_empty', __( 'Enter a subject and message for each registration email.', 'hmdia-login-registration' ) );
                }
                if ( '_body' === $suffix && isset( $required[ $type ] ) && false === strpos( $value, $required[ $type ] ) ) {
                    return new WP_Error( 'form_email_variable', sprintf(
                        /* translators: %s: required email placeholder. */
                        __( 'Keep %s in the registration verification message.', 'hmdia-login-registration' ), $required[ $type ]
                    ) );
                }
                $mail['templates'][ $key ] = $value;
            }
        }
        if ( $custom || $old ) {
            $mail['custom'] = $custom;
            if ( $mail !== $old ) {
                $mail['revision'] = 1 + (int) ( $old['revision'] ?? 0 );
                $out[ HMDIA_Registration_Forms::KEY ]['items'][ $id ]['emails'] = $mail;
            }
        }
        return true;
    }

    public static function toolbar( $id ) {
        $mail = null === $id ? array() : ( HMDIA_Registration_Forms::record( $id )['emails'] ?? array() );
        ?>
        <div class="sav-card hmdia-contact-forms-toolbar hmdia-registration-email-toolbar" data-hmdia-registration-emails hidden>
            <label class="hmdia-contact-forms-picker">
                <span><?php esc_html_e( 'Registration form', 'hmdia-login-registration' ); ?></span>
                <select data-hmdia-email-picker data-discard="<?php esc_attr_e( 'Discard unsaved changes and continue?', 'hmdia-login-registration' ); ?>">
                    <?php foreach ( HMDIA_Registration_Forms::choices() as $key => $label ) : ?>
                        <option value="<?php echo esc_attr( (string) $key ); ?>" <?php selected( (int) $id === $key ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if ( ! $id && ! empty( HMDIA_Registration_Forms::record( 0 )['emails']['custom'] ) ) : ?>
                <button type="button" class="button-link" data-hmdia-mail-legacy="<?php echo null === $id ? '0' : 'shared'; ?>">
                    <?php echo null === $id ? esc_html__( 'Edit existing form override', 'hmdia-login-registration' ) : esc_html__( 'Edit shared templates', 'hmdia-login-registration' ); ?>
                </button>
            <?php endif; ?>
            <?php if ( null !== $id ) : ?>
                <input type="hidden" name="sav[form_mail_id]" value="<?php echo esc_attr( (string) $id ); ?>">
                <input type="hidden" name="sav[form_mail_revision]" value="<?php echo esc_attr( (string) ( $mail['revision'] ?? 0 ) ); ?>">
                <label class="sav-toggle-row">
                    <span><?php esc_html_e( 'Use default emails', 'hmdia-login-registration' ); ?></span>
                    <span class="sav-switch"><input type="checkbox" name="sav[form_mail_default]" value="1" <?php checked( empty( $mail['custom'] ) ); ?>><i></i></span>
                </label>
            <?php endif; ?>
        </div>
        <?php
    }
}
