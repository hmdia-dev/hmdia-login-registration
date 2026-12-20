<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Shared front-end Authenticator app presentation for Core and Pro. */
final class HMDIA_Registration_Authenticator_Card {
    const SCRIPT = 'hmdia-registration-authenticator-card';
    const QR_SCRIPT = 'hmdia-registration-authenticator-qr';

    public static function register_qr() {
        $file = 'assets/js/qrcode.min.js';
        wp_register_script( self::QR_SCRIPT, HMDIA_REGISTRATION_URL . $file, array(), substr( hash_file( 'sha256', HMDIA_REGISTRATION_DIR . $file ), 0, 12 ), true );
    }

    public static function enqueue() {
        self::register_qr();
        $script = 'assets/js/authenticator-card.js';
        $style  = 'assets/css/authenticator-card.css';
        wp_enqueue_script( self::SCRIPT, HMDIA_REGISTRATION_URL . $script, array( self::QR_SCRIPT ), HMDIA_REGISTRATION_VERSION . '.' . substr( hash_file( 'sha256', HMDIA_REGISTRATION_DIR . $script ), 0, 12 ), true );
        wp_enqueue_style( self::SCRIPT, HMDIA_REGISTRATION_URL . $style, array(), HMDIA_REGISTRATION_VERSION . '.' . substr( hash_file( 'sha256', HMDIA_REGISTRATION_DIR . $style ), 0, 12 ) );
    }

    public static function render( $configured, $active, $pro_controls = false, $security_view = false ) {
        $setup_id = wp_unique_id( 'hmdia-authenticator-setup-' );
        $show_setup = ! $configured || ( $security_view && ! $active && ! $pro_controls );
        ?>
        <div class="ui-security-card hmdia-authenticator-card" data-hmdia-authenticator-card<?php if ( $pro_controls || $security_view ) : ?> data-ui-totp-card<?php endif; ?>>
            <?php if ( $security_view ) : ?>
                <div class="ui-security-card-head">
                    <div>
                        <strong class="ui-security-title"><?php HMDIA_Registration_Account_Security_View::shield_icon(); ?><span><?php esc_html_e( 'Authenticator app', 'hmdia-login-registration' ); ?></span></strong>
                        <p><?php esc_html_e( 'Use a code from your authenticator app after entering your password.', 'hmdia-login-registration' ); ?></p>
                    </div>
                    <div class="ui-security-card-tools">
                        <span class="ui-security-status<?php if ( $active || ! $configured ) : ?> is-on<?php endif; ?>" data-hmdia-totp-status <?php if ( ! $configured ) : ?>hidden<?php endif; ?>><?php echo ( $active || ! $configured ) ? esc_html__( 'Set up', 'hmdia-login-registration' ) : esc_html__( 'Paused', 'hmdia-login-registration' ); ?></span>
                        <?php if ( $pro_controls && $configured && ! $active ) : ?>
                            <?php HMDIA_Registration_Account_Security_View::method_action( 'totp', true, __( 'Resume', 'hmdia-login-registration' ), __( 'Resume Authenticator app for 2FA', 'hmdia-login-registration' ) ); ?>
                        <?php endif; ?>
                        <button type="button" class="button button-primary ui-account-button primary" data-ui-totp-begin data-ui-totp-start aria-label="<?php esc_attr_e( 'Set up Authenticator app', 'hmdia-login-registration' ); ?>" aria-expanded="false" aria-controls="<?php echo esc_attr( $setup_id ); ?>" <?php if ( ! $show_setup ) : ?>hidden<?php endif; ?>><?php esc_html_e( 'Set up', 'hmdia-login-registration' ); ?></button>
                        <button type="button" class="button ui-account-button danger hmdia-security-remove" data-ui-totp-disable data-ui-totp-remove aria-label="<?php esc_attr_e( 'Remove Authenticator app', 'hmdia-login-registration' ); ?>" <?php if ( ! $configured ) : ?>hidden<?php endif; ?>><?php esc_html_e( 'Remove', 'hmdia-login-registration' ); ?></button>
                    </div>
                </div>
            <?php else : ?>
                <strong><?php esc_html_e( 'Authenticator app', 'hmdia-login-registration' ); ?></strong>
                <p class="hmdia-authenticator-card-description"><?php esc_html_e( 'Use a code from your authenticator app when signing in.', 'hmdia-login-registration' ); ?></p>
                <?php if ( $pro_controls && $configured ) : ?>
                    <label class="hmdia-authenticator-card-toggle ui-security-method-switch">
                        <span><?php esc_html_e( 'Active', 'hmdia-login-registration' ); ?></span>
                        <span class="ui-switch"><input type="checkbox" value="1" data-ui-method-toggle data-ui-method="totp" <?php checked( $active ); ?>><i></i></span>
                    </label>
                <?php endif; ?>
                <button type="button" class="button button-primary ui-account-button primary" data-ui-totp-begin data-ui-totp-start aria-expanded="false" aria-controls="<?php echo esc_attr( $setup_id ); ?>" <?php if ( $configured ) : ?>hidden<?php endif; ?>><?php esc_html_e( 'Set up Authenticator app', 'hmdia-login-registration' ); ?></button>
                <button type="button" class="button ui-account-button secondary" data-ui-totp-disable data-ui-totp-remove <?php if ( ! $configured ) : ?>hidden<?php endif; ?>><?php esc_html_e( 'Remove Authenticator app', 'hmdia-login-registration' ); ?></button>
            <?php endif; ?>
            <div id="<?php echo esc_attr( $setup_id ); ?>" class="hmdia-authenticator-setup" data-hmdia-authenticator-setup data-ui-totp-setup hidden>
                <p class="hmdia-authenticator-setup-description"><?php esc_html_e( 'Scan the QR code or enter the setup key in your app. Then enter the six-digit code from the app.', 'hmdia-login-registration' ); ?></p>
                <div class="hmdia-authenticator-setup-content">
                    <div class="hmdia-authenticator-qr" data-ui-totp-qr aria-hidden="true" hidden></div>
                    <div class="hmdia-authenticator-setup-details">
                        <p class="hmdia-authenticator-key"><strong><?php esc_html_e( 'Setup key', 'hmdia-login-registration' ); ?></strong><code data-ui-totp-secret></code></p>
                        <label class="hmdia-authenticator-setup-field">
                            <span><?php esc_html_e( 'Authenticator code', 'hmdia-login-registration' ); ?></span>
                            <input type="text" data-ui-totp-code inputmode="numeric" autocomplete="one-time-code" maxlength="6">
                        </label>
                        <div class="hmdia-authenticator-setup-actions">
                            <button type="button" class="button button-primary ui-account-button primary" data-ui-totp-confirm><?php esc_html_e( 'Confirm', 'hmdia-login-registration' ); ?></button>
                            <button type="button" class="button ui-account-button danger" data-ui-totp-cancel><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button>
                        </div>
                    </div>
                </div>
            </div>
            <p class="hmdia-authenticator-card-message" data-ui-totp-message role="status" aria-live="polite" hidden></p>
        </div>
        <?php
    }
}
