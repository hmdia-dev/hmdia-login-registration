<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Shared presentation for the customer-facing Security page. */
final class HMDIA_Registration_Account_Security_View {
    public static function enqueue() {
        $file = 'assets/css/account-security.css';
        $version = HMDIA_REGISTRATION_VERSION . '.' . substr( hash_file( 'sha256', HMDIA_REGISTRATION_DIR . $file ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-account-security', HMDIA_REGISTRATION_URL . $file, array(), $version );
    }

    public static function section_header( $id, $title, $description, $two_factor = null ) {
        ?>
        <div class="hmdia-security-section-header<?php if ( null !== $two_factor ) : ?> ui-security-main-toggle<?php endif; ?>">
            <div>
                <h3 id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></h3>
                <p><?php echo esc_html( $description ); ?></p>
            </div>
            <?php if ( null !== $two_factor ) : ?>
                <label class="ui-security-method-switch hmdia-security-section-switch">
                    <span><?php echo $two_factor['required'] ? esc_html__( 'Required', 'hmdia-login-registration' ) : esc_html__( 'Enabled', 'hmdia-login-registration' ); ?></span>
                    <span class="ui-switch"><input type="checkbox" role="switch" aria-label="<?php esc_attr_e( 'Two-factor authentication', 'hmdia-login-registration' ); ?>" data-ui-2fa-preference <?php checked( $two_factor['enabled'] || $two_factor['required'] ); ?> <?php disabled( $two_factor['required'] ); ?>><i></i></span>
                </label>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function two_factor_header( $id, $enabled, $required ) {
        self::section_header(
            $id,
            __( 'Two-factor authentication', 'hmdia-login-registration' ),
            __( 'Require a second step after password sign-in.', 'hmdia-login-registration' ),
            array( 'enabled' => $enabled, 'required' => $required )
        );
    }

    public static function shield_icon() {
        ?>
        <span class="ui-security-title-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M12 2.2c-2.25 1.7-5.02 2.63-8.31 2.8-.22 7.17 1.63 12.29 5.54 15.38C10.22 21.15 11.14 21.69 12 22c.86-.31 1.78-.85 2.77-1.62 3.91-3.09 5.76-8.21 5.54-15.38-3.29-.17-6.06-1.1-8.31-2.8ZM12 7.2a2.42 2.42 0 1 1 0 4.84 2.42 2.42 0 0 1 0-4.84Zm0 6.08c2.5 0 4.58 1.48 5.18 3.46H6.82c.6-1.98 2.68-3.46 5.18-3.46Z" fill="currentColor"/></svg></span>
        <?php
    }

    public static function recovery_icon() {
        ?>
        <span class="ui-security-title-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M14.5 3a6.5 6.5 0 0 0-6.24 8.32L3 16.58V21h4.42l1.73-1.73V17h2.27l1.94-1.94A6.5 6.5 0 1 0 14.5 3Zm2.25 6.5a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3Z" fill="currentColor"/></svg></span>
        <?php
    }

    public static function method_action( $method, $enable, $label, $accessible_label, $disabled = false ) {
        ?>
        <button type="button" class="button ui-account-button <?php echo $enable ? 'primary' : 'danger hmdia-security-remove'; ?>" data-hmdia-2fa-method-action data-ui-method="<?php echo esc_attr( $method ); ?>" data-hmdia-method-enable="<?php echo $enable ? '1' : '0'; ?>" aria-label="<?php echo esc_attr( $accessible_label ); ?>" <?php disabled( $disabled ); ?>><?php echo esc_html( $label ); ?></button>
        <?php
    }

    public static function email_method_action( $active, $can_set_up ) {
        if ( $active ) {
            self::method_action( 'email', false, __( 'Remove', 'hmdia-login-registration' ), __( 'Remove Email OTP', 'hmdia-login-registration' ) );
        } else {
            self::method_action( 'email', true, __( 'Set up', 'hmdia-login-registration' ), __( 'Set up Email OTP', 'hmdia-login-registration' ), ! $can_set_up );
        }
    }

    /** Example states for the admin preview. No account, credentials or security actions are loaded. */
    public static function render_admin_preview( array $methods, array $settings ) {
        $show_2fa = ! empty( $settings['account_show_2fa'] );
        $show_passkeys = ! empty( $settings['account_show_passkeys'] );
        $show_recovery = ! empty( $settings['account_show_recovery'] );
        $section_id = wp_unique_id( 'hmdia-security-preview-' );
        ?>
        <div class="ui-profile-security hmdia-account-security-view ui-account-preview-security-list">
            <?php if ( $methods['security_hidden'] ) : ?>
                <p><?php esc_html_e( 'The Security tab is hidden in your Account settings.', 'hmdia-login-registration' ); ?></p>
            <?php endif; ?>
            <?php if ( $methods['signin'] && $show_passkeys ) : ?>
                <section class="hmdia-security-signin-methods" aria-labelledby="<?php echo esc_attr( $section_id . '-signin' ); ?>">
                    <?php self::section_header( $section_id . '-signin', __( 'Sign-in methods', 'hmdia-login-registration' ), __( 'Choose how you sign in.', 'hmdia-login-registration' ) ); ?>
                    <?php self::render_preview_passkeys( true ); ?>
                </section>
            <?php endif; ?>
            <?php if ( $show_2fa || ( $methods['passkey'] && $show_passkeys ) || $show_recovery ) : ?>
                <section class="hmdia-security-two-factor"<?php if ( $show_2fa ) : ?> aria-labelledby="<?php echo esc_attr( $section_id . '-2fa' ); ?>"<?php endif; ?>>
                    <?php if ( $show_2fa ) : ?>
                        <?php self::two_factor_header( $section_id . '-2fa', true, $methods['required'] ); ?>
                        <?php if ( $methods['email'] ) : ?>
                            <?php self::render_preview_method( __( 'Email OTP', 'hmdia-login-registration' ), __( 'Receive a one-time sign-in code at your verified account email address.', 'hmdia-login-registration' ), ! $methods['totp'] ); ?>
                        <?php endif; ?>
                        <?php if ( $methods['totp'] ) : ?>
                            <?php HMDIA_Registration_Authenticator_Card::render( true, true, false, true ); ?>
                        <?php endif; ?>
                        <?php if ( $methods['sms'] ) : ?>
                            <?php self::render_preview_method( __( 'SMS', 'hmdia-login-registration' ), __( 'Receive a one-time sign-in code at your verified phone number.', 'hmdia-login-registration' ), ! $methods['totp'] && ! $methods['email'] ); ?>
                        <?php endif; ?>
                        <?php if ( ! $methods['totp'] && ! $methods['email'] && ! $methods['sms'] && ! $methods['passkey'] ) : ?>
                            <p class="ui-security-card"><?php esc_html_e( 'Enable a 2FA method to see it here.', 'hmdia-login-registration' ); ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ( $methods['passkey'] && $show_passkeys ) : ?>
                        <?php self::render_preview_passkeys( false ); ?>
                    <?php endif; ?>
                    <?php if ( $show_recovery ) : ?>
                        <div class="ui-security-card">
                            <div class="ui-security-card-head">
                                <div>
                                    <strong class="ui-security-title"><?php self::recovery_icon(); ?><span><?php esc_html_e( 'Recovery codes', 'hmdia-login-registration' ); ?></span></strong>
                                    <p><?php esc_html_e( 'Use a recovery code if you lose access to your verification method.', 'hmdia-login-registration' ); ?></p>
                                </div>
                                <span class="ui-security-status"><?php echo esc_html( sprintf( /* translators: %d: sample number of recovery codes. */ __( '%d remaining', 'hmdia-login-registration' ), 8 ) ); ?></span>
                            </div>
                            <button type="button" class="button ui-account-button success" disabled><?php esc_html_e( 'Regenerate recovery codes', 'hmdia-login-registration' ); ?></button>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function render_preview_method( $title, $description, $configured ) {
        ?>
        <div class="ui-security-card">
            <div class="ui-security-card-head">
                <div>
                    <strong class="ui-security-title"><?php self::shield_icon(); ?><span><?php echo esc_html( $title ); ?></span></strong>
                    <p><?php echo esc_html( $description ); ?></p>
                </div>
                <div class="ui-security-card-tools">
                    <?php if ( $configured ) : ?>
                        <span class="ui-security-status is-on"><?php esc_html_e( 'Set up', 'hmdia-login-registration' ); ?></span>
                        <button type="button" class="button ui-account-button danger hmdia-security-remove" disabled><?php esc_html_e( 'Remove', 'hmdia-login-registration' ); ?></button>
                    <?php else : ?>
                        <button type="button" class="button ui-account-button primary" disabled><?php esc_html_e( 'Set up', 'hmdia-login-registration' ); ?></button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_preview_passkeys( $signin ) {
        ?>
        <div class="ui-security-card">
            <div class="ui-security-card-head">
                <div>
                    <strong class="ui-security-title"><?php self::shield_icon(); ?><span><?php echo $signin ? esc_html__( 'Passkeys', 'hmdia-login-registration' ) : esc_html__( 'Passkey for 2FA', 'hmdia-login-registration' ); ?></span></strong>
                    <p><?php echo $signin ? esc_html__( 'Works through WebAuthn with compatible password managers, Windows Hello, phones, and FIDO2 security keys such as YubiKey.', 'hmdia-login-registration' ) : esc_html__( 'Use a passkey after entering your password.', 'hmdia-login-registration' ); ?></p>
                </div>
                <div class="ui-security-card-tools">
                    <span class="ui-security-status is-on"><?php esc_html_e( '1 passkey', 'hmdia-login-registration' ); ?></span>
                    <?php if ( $signin ) : ?>
                        <label class="ui-security-method-switch">
                            <span><?php esc_html_e( 'Passkey sign-in', 'hmdia-login-registration' ); ?></span>
                            <span class="ui-switch"><input type="checkbox" role="switch" checked disabled><i></i></span>
                        </label>
                    <?php endif; ?>
                </div>
            </div>
            <div class="ui-passkey-add">
                <input type="text" aria-label="<?php esc_attr_e( 'Passkey name', 'hmdia-login-registration' ); ?>" placeholder="<?php esc_attr_e( 'Passkey name, e.g. Windows Hello', 'hmdia-login-registration' ); ?>" disabled>
                <button type="button" class="button ui-account-button primary" disabled><?php esc_html_e( 'Add passkey', 'hmdia-login-registration' ); ?></button>
            </div>
            <div class="ui-passkey-list">
                <div class="ui-passkey-item">
                    <div>
                        <strong>Windows Hello</strong>
                        <small><?php echo esc_html( sprintf( /* translators: %s: sample date the passkey was added. */ __( 'Added %s', 'hmdia-login-registration' ), wp_date( get_option( 'date_format' ), time() - WEEK_IN_SECONDS ) ) ); ?></small>
                    </div>
                    <button type="button" class="button ui-account-button danger hmdia-security-remove" disabled><?php esc_html_e( 'Remove', 'hmdia-login-registration' ); ?></button>
                </div>
            </div>
        </div>
        <?php
    }
}
