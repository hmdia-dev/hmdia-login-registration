<?php
defined( 'ABSPATH' ) || exit;

/** A profile edit never grants a sign-in session or enables a new second factor. */
final class HMDIA_Registration_Profile_Phone {
    private const PHONE    = 'hmdia_registration_phone';
    private const COUNTRY  = 'hmdia_registration_phone_country';
    private const VERIFIED = 'hmdia_registration_sms_verified_phone';
    private const FACTOR   = 'sav_2fa_sms_phone';
    private const REVISION = 'hmdia_registration_sms_phone_revision';

    private static function mode( $id ) {
        return HMDIA_Registration_Registration_Fields::profile_setting( $id, 'reg_phone_profile_visibility' );
    }

    private static function identity( $id ) {
        $phone = HMDIA_Registration_SMS::normalize_phone( get_user_meta( $id, self::PHONE, true ) );
        $factor = HMDIA_Registration_SMS::normalize_phone( get_user_meta( $id, self::FACTOR, true ) );
        $verified = HMDIA_Registration_SMS::verified_phone( $id );
        $linked = '' !== $factor && $phone === $factor;
        $protected = $linked || $verified || 'phone' === HMDIA_Registration_Settings::get_saved( 'login_identity' )
            || HMDIA_Registration_Settings::get_saved( 'signin_sms_enabled' );
        return array(
            'phone' => $phone,
            'protected' => (bool) $protected,
            'proof' => $linked ? $factor : $verified,
            'linked' => $linked,
            'factor' => $factor,
            'revision' => get_user_meta( $id, self::REVISION, true ),
        );
    }

    public static function visible( $id = 0 ) {
        return in_array( self::mode( $id ?: get_current_user_id() ), array( 'view', 'edit' ), true );
    }

    public static function render( $id, $form_id ) {
        $mode = self::mode( $id );
        if ( ! in_array( $mode, array( 'view', 'edit' ), true ) ) {
            return;
        }
        $current = self::identity( $id );
        $editable = 'edit' === $mode && ( ! $current['protected'] || HMDIA_Registration_SMS::configured() );
        $country = get_user_meta( $id, self::COUNTRY, true ) ?: HMDIA_Registration_Registration_Fields::profile_setting( $id, 'reg_phone_default_country' );
        ?>
        <div class="hmdia-profile-phone" data-hmdia-profile-phone>
            <div class="ui-account-registration-fields">
                <?php if ( $editable ) : ?>
                    <label><span><?php esc_html_e( 'Phone country', 'hmdia-login-registration' ); ?></span>
                        <select form="<?php echo esc_attr( $form_id ); ?>" name="phone_country" autocomplete="tel-country-code">
                            <?php foreach ( HMDIA_Registration_Registration_Fields::country_options() as $iso => $caption ) : ?>
                                <option value="<?php echo esc_attr( $iso ); ?>" <?php selected( $country, $iso ); ?>><?php echo esc_html( $caption ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label><span><?php esc_html_e( 'Phone number', 'hmdia-login-registration' ); ?></span>
                    <input form="<?php echo esc_attr( $form_id ); ?>" type="tel" name="phone" autocomplete="tel" maxlength="120" dir="ltr" value="<?php echo esc_attr( $current['phone'] ); ?>" <?php if ( $editable ) : ?>required<?php else : ?>readonly<?php endif; ?>>
                </label>
            </div>
            <?php if ( $editable ) : ?>
                <?php if ( $current['proof'] ) : ?>
                    <small><?php echo esc_html( $current['linked']
                        ? __( 'Verify your current and new numbers to update your phone and SMS two-factor authentication.', 'hmdia-login-registration' )
                        : __( 'Verify your current and new numbers before the change takes effect.', 'hmdia-login-registration' ) ); ?></small>
                <?php endif; ?>
                <input form="<?php echo esc_attr( $form_id ); ?>" type="hidden" name="step" value="begin">
                <input form="<?php echo esc_attr( $form_id ); ?>" type="hidden" name="challenge" value="">
                <div data-hmdia-phone-confirm hidden>
                    <label><span data-hmdia-code-label></span>
                        <input form="<?php echo esc_attr( $form_id ); ?>" type="text" name="phone_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{4,8}" maxlength="8" disabled>
                    </label>
                </div>
                <p class="ui-account-message" data-hmdia-phone-message role="status" hidden></p>
                <div class="ui-account-form-actions">
                    <button form="<?php echo esc_attr( $form_id ); ?>" type="submit" class="ui-account-button primary" disabled><?php echo esc_html( $current['protected'] ? __( 'Verify phone change', 'hmdia-login-registration' ) : __( 'Update phone number', 'hmdia-login-registration' ) ); ?></button>
                    <button form="<?php echo esc_attr( $form_id ); ?>" type="button" class="ui-account-button" data-hmdia-phone-resend hidden><?php esc_html_e( 'Resend code', 'hmdia-login-registration' ); ?></button>
                    <button form="<?php echo esc_attr( $form_id ); ?>" type="button" class="ui-account-button" data-hmdia-phone-cancel hidden><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button>
                </div>
            <?php elseif ( 'edit' === $mode ) : ?>
                <small><?php esc_html_e( 'SMS verification is unavailable. Contact the site administrator to change your number.', 'hmdia-login-registration' ); ?></small>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function ajax() {
        $id = get_current_user_id();
        if ( ! $id || ! wp_get_session_token() || 'POST' !== HMDIA_Registration_Security::request_method()
            || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_account' )
            || 'edit' !== self::mode( $id ) || ( is_multisite() && ! is_user_member_of_blog( $id ) ) ) {
            wp_send_json_error( array( 'message' => __( 'Phone editing is unavailable. Refresh your profile.', 'hmdia-login-registration' ) ), 403 );
        }
        if ( class_exists( HMDIA_Registration_Features::pro_class( 'strong-auth' ) ) && HMDIA_Registration_Features::pro_class( 'strong-auth' )::user_must_enroll( wp_get_current_user() ) ) {
            wp_send_json_error( array( 'message' => __( 'Set up two-factor authentication before changing profile details.', 'hmdia-login-registration' ) ), 403 );
        }
        HMDIA_Registration_Security::require_post_shape( array( 'nonce', 'step', 'phone', 'phone_country', 'phone_code', 'challenge' ) );
        $step = HMDIA_Registration_Security::post_scalar( 'step', 10 );
        $input = array(
            'phone' => HMDIA_Registration_Security::post_scalar( 'phone', 120 ) ?? '',
            'country' => HMDIA_Registration_Security::post_scalar( 'phone_country', 2 ) ?? '',
            'code' => HMDIA_Registration_Security::post_scalar( 'phone_code', 8 ) ?? '',
            'challenge' => HMDIA_Registration_Security::post_scalar( 'challenge', 64 ) ?? '',
        );
        $result = HMDIA_Registration_Security::with_lock( 'strong-auth-preference:' . $id, static function () use ( $id, $step, $input ) {
            return self::process( $id, $step, $input );
        } );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message(), 'code' => $result->get_error_code() ) );
        }
        wp_send_json_success( $result );
    }

    private static function expired() {
        return new WP_Error( 'phone_restart', __( 'This phone change is no longer valid. Start again.', 'hmdia-login-registration' ) );
    }

    private static function unavailable() {
        return new WP_Error( 'phone_restart', __( 'This phone number cannot be used. Check the number or contact the site administrator.', 'hmdia-login-registration' ) );
    }

    private static function process( $id, $step, $input ) {
        wp_cache_delete( $id, 'user_meta' );
        $current = self::identity( $id );
        $key = 'hmdia_registration_profile_phone_' . $id;
        $session = hash_hmac( 'sha256', wp_get_session_token(), wp_salt( 'auth' ) );
        if ( 'begin' === $step ) {
            $country = $input['country'];
            if ( ! isset( HMDIA_Registration_Registration_Fields::countries()[ $country ] ) ) {
                return self::unavailable();
            }
            $phone = HMDIA_Registration_Field_Validation::phone( $input['phone'], $country );
            if ( is_wp_error( $phone ) ) {
                return $phone;
            }
            if ( ! $phone || HMDIA_Registration_SMS::normalize_phone( $phone ) !== $phone ) {
                return self::unavailable();
            }
            if ( $phone === $current['phone'] ) {
                return new WP_Error( 'unchanged', __( 'Enter a different phone number.', 'hmdia-login-registration' ) );
            }
            $state = array(
                'current' => $current, 'phone' => $phone, 'country' => $country,
                'session' => $session, 'stage' => $current['proof'] ? 'old' : 'new',
            );
            if ( ! $current['protected'] ) {
                return self::commit( $id, $state );
            }
            if ( ! $current['proof'] && ! HMDIA_Registration_Sensitive_Actions::is_recent( $id ) ) {
                return new WP_Error( 'reauth_required', __( 'Confirm your identity before changing your phone number.', 'hmdia-login-registration' ) );
            }
            if ( ! $current['proof'] ) {
                $state['proof_until'] = time() + HMDIA_Registration_Sensitive_Actions::TTL;
            }
            return self::send( $key, $state );
        }
        $state = get_transient( $key );
        if ( ! is_array( $state ) || ! hash_equals( $state['session'], $session )
            || ! hash_equals( $state['challenge'], $input['challenge'] )
            || $state['expires'] <= time() || $state['current'] !== $current ) {
            return self::expired();
        }
        if ( 'cancel' === $step ) {
            delete_transient( $key );
            return array( 'cancelled' => true );
        }
        if ( ! HMDIA_Registration_SMS::configured() || ( ! $current['proof'] && ! HMDIA_Registration_Sensitive_Actions::is_recent( $id ) ) ) {
            delete_transient( $key );
            return self::expired();
        }
        if ( 'resend' === $step ) {
            return self::send( $key, $state );
        }
        if ( 'confirm' !== $step || ! preg_match( '/\A[0-9]{4,8}\z/D', $input['code'] ) ) {
            return new WP_Error( 'phone_code', __( 'Enter the numeric SMS code.', 'hmdia-login-registration' ) );
        }
        if ( ! hash_equals( $state['hash'], self::digest( $state, $input['code'] ) ) ) {
            if ( --$state['attempts'] < 1 || ! set_transient( $key, $state, max( 1, $state['expires'] - time() ) ) ) {
                delete_transient( $key );
                return self::expired();
            }
            return new WP_Error( 'phone_code', __( 'Incorrect SMS code. Try again.', 'hmdia-login-registration' ) );
        }
        if ( 'old' === $state['stage'] ) {
            $state['stage'] = 'new';
            $state['proof_until'] = time() + min( 30, max( 2, (int) HMDIA_Registration_Settings::get( 'otp_expiry' ) ) ) * MINUTE_IN_SECONDS;
            return self::send( $key, $state );
        }
        if ( ! delete_transient( $key ) ) {
            return self::expired();
        }
        return self::commit( $id, $state );
    }

    private static function digest( $state, $code ) {
        return hash_hmac( 'sha256', $state['challenge'] . '|' . $code, wp_salt( 'auth' ) );
    }

    private static function send( $key, $state ) {
        $old = 'old' === $state['stage'];
        $target = $old ? $state['current']['proof'] : $state['phone'];
        if ( $old && ! $target ) {
            return self::expired();
        }
        if ( ! HMDIA_Registration_SMS::configured() ) {
            return new WP_Error( 'sms_off', __( 'SMS verification is unavailable. Your phone number has not changed.', 'hmdia-login-registration' ) );
        }
        $rate = $key . '_' . $state['stage'];
        if ( get_transient( $rate ) ) {
            return new WP_Error( 'phone_wait', __( 'Please wait before requesting another code.', 'hmdia-login-registration' ) );
        }
        $limit = HMDIA_Registration_Delivery_Limiter::allow( 'sms', $target );
        if ( is_wp_error( $limit ) ) {
            return $limit;
        }
        $minutes = min( 30, max( 2, (int) HMDIA_Registration_Settings::get( 'otp_expiry' ) ) );
        $length = min( 8, max( 4, (int) HMDIA_Registration_Settings::get( 'otp_length' ) ) );
        $delay = min( 300, max( 30, (int) HMDIA_Registration_Settings::get( 'otp_resend_seconds' ) ) );
        $state['expires'] = min( time() + $minutes * MINUTE_IN_SECONDS, $state['proof_until'] ?? PHP_INT_MAX );
        if ( $state['expires'] <= time() ) {
            return self::expired();
        }
        $state['attempts'] = min( 10, max( 3, (int) HMDIA_Registration_Settings::get( 'otp_attempts' ) ) );
        $code = (string) random_int( 10 ** ( $length - 1 ), 10 ** $length - 1 );
        $state['challenge'] = wp_generate_password( 40, false );
        $state['hash'] = self::digest( $state, $code );
        $sent = HMDIA_Registration_SMS::send_code( $target, $code, (int) ceil( ( $state['expires'] - time() ) / MINUTE_IN_SECONDS ) );
        if ( true !== $sent ) {
            return new WP_Error( 'sms_failed', __( 'Could not send the SMS code. Your phone number has not changed. Try again.', 'hmdia-login-registration' ) );
        }
        if ( $state['expires'] <= time() || ! set_transient( $rate, 1, $delay )
            || ! set_transient( $key, $state, max( 1, $state['expires'] - time() ) ) ) {
            return self::expired();
        }
        return array(
            'challenge' => $state['challenge'],
            'delay' => $delay,
            'label' => $old ? __( 'Code from your current phone', 'hmdia-login-registration' ) : __( 'Code from your new phone', 'hmdia-login-registration' ),
            'button' => $old ? __( 'Verify and send new code', 'hmdia-login-registration' ) : __( 'Verify and update phone', 'hmdia-login-registration' ),
            /* translators: %s: masked mobile number. */
            'message' => sprintf( __( 'Enter the SMS code sent to %s.', 'hmdia-login-registration' ), HMDIA_Registration_SMS::mask_phone( $target ) ),
        );
    }

    private static function commit( $id, $state ) {
        $phone = $state['phone'];
        // Use the same destination lock as SMS registration and Pro factor enrollment.
        return HMDIA_Registration_Security::with_lock( 'registration_phone|' . $phone, static function () use ( $id, $state, $phone ) {
            wp_cache_delete( $id, 'user_meta' );
            $current = self::identity( $id );
            if ( $state['current'] !== $current || ( $current['protected'] && ( 'new' !== $state['stage'] || empty( $state['expires'] ) || $state['expires'] <= time() ) ) ) {
                return self::expired();
            }
            if ( HMDIA_Registration_SMS::user_id_by_phone( $phone, $id ) || HMDIA_Registration_SMS::verified_user_id_by_phone( $phone, $id ) ) {
                return self::unavailable();
            }
            // Remember exact marker presence, including historical accounts with no marker.
            $before = array();
            foreach ( array( self::PHONE, self::VERIFIED, self::COUNTRY, self::FACTOR ) as $field ) {
                $before[ $field ] = metadata_exists( 'user', $id, $field ) ? get_user_meta( $id, $field, true ) : null;
            }
            if ( $current['protected'] ) {
                $ok = HMDIA_Registration_SMS::save_verified_phone( $id, $phone );
            } else {
                $ok = update_user_meta( $id, self::PHONE, $phone ) && ! HMDIA_Registration_SMS::verified_phone( $id );
            }
            if ( $ok ) {
                update_user_meta( $id, self::COUNTRY, $state['country'] );
                $ok = get_user_meta( $id, self::COUNTRY, true ) === $state['country'];
            }
            if ( $ok && $current['linked'] ) {
                $ok = update_user_meta( $id, self::FACTOR, $phone, $before[ self::FACTOR ] )
                    && get_user_meta( $id, self::FACTOR, true ) === $phone;
            }
            if ( ! $ok || $phone !== get_user_meta( $id, self::PHONE, true ) ) {
                // Restore the phone before restoring verification since the change hook clears proof.
                // Do not revive pending sign-in challenges by restoring a previous revision.
                foreach ( $before as $field => $value ) {
                    if ( self::FACTOR === $field && ! $current['linked'] ) {
                        continue;
                    }
                    if ( null === $value ) {
                        delete_user_meta( $id, $field );
                    } else {
                        update_user_meta( $id, $field, $value );
                    }
                }
                return new WP_Error( 'phone_restart', __( 'Could not save your phone number. Refresh your profile and try again.', 'hmdia-login-registration' ) );
            }
            return array( 'phone' => $phone, 'country' => $state['country'], 'message' => __( 'Phone number updated.', 'hmdia-login-registration' ) );
        } );
    }
}
