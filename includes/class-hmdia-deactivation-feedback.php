<?php
/**
 * Optional feedback on individual Core deactivation from the Plugins screen.
 *
 * @package HMDIA_Login_Registration
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class HMDIA_Registration_Deactivation_Feedback {
    const ACTION   = 'hmdia_registration_deactivation_feedback';
    const ENDPOINT = 'https://hmdia.com/wp-json/hmdia-feedback/v1/deactivation';

    private static $render_dialog = false;

    public static function bootstrap() {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_action( 'admin_footer', array( __CLASS__, 'render_dialog' ) );
        add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'submit' ) );
    }

    /** Machine values are shared with the feedback service. */
    private static function reasons() {
        return array(
            'temporary'        => __( 'I am temporarily deactivating', 'hmdia-login-registration' ),
            'no_longer_needed' => __( 'I no longer need the plugin', 'hmdia-login-registration' ),
            'setup_difficult'  => __( 'I found it difficult to set up', 'hmdia-login-registration' ),
            'login_problem'    => __( 'I had a login or registration problem', 'hmdia-login-registration' ),
            'missing_feature'  => __( 'I need a feature it does not have', 'hmdia-login-registration' ),
            'other'            => __( 'Other', 'hmdia-login-registration' ),
        );
    }

    public static function enqueue( $hook_suffix ) {
        if ( 'plugins.php' !== $hook_suffix || ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        self::$render_dialog = true;
        $css_version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/css/deactivation-feedback.css' ), 0, 12 );
        $js_version  = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/deactivation-feedback.js' ), 0, 12 );
        wp_enqueue_style( 'hmdia-registration-deactivation-feedback', HMDIA_REGISTRATION_URL . 'assets/css/deactivation-feedback.css', array(), $css_version );
        wp_enqueue_script( 'hmdia-registration-deactivation-feedback', HMDIA_REGISTRATION_URL . 'assets/js/deactivation-feedback.js', array(), $js_version, true );
        wp_localize_script(
            'hmdia-registration-deactivation-feedback',
            'HMDIA_Registration_Deactivation_Feedback',
            array(
                'plugin'        => plugin_basename( HMDIA_REGISTRATION_FILE ),
                'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
                'action'        => self::ACTION,
                'nonce'         => wp_create_nonce( self::ACTION ),
                'sending'       => __( 'Sending feedback…', 'hmdia-login-registration' ),
                'chooseReason'  => __( 'Please choose a reason, or use Skip & Deactivate.', 'hmdia-login-registration' ),
                'continueText'  => __( 'Continue deactivation', 'hmdia-login-registration' ),
                'continueHelp'  => __( 'If the Plugins page has not opened, use Continue deactivation below.', 'hmdia-login-registration' ),
            )
        );
    }

    public static function render_dialog() {
        if ( ! self::$render_dialog || ! current_user_can( 'activate_plugins' ) ) {
            return;
        }
        ?>
        <div id="hmdia-registration-deactivation-feedback" class="hmdia-registration-deactivation-feedback" hidden aria-hidden="true">
            <section class="hmdia-registration-deactivation-feedback__dialog" role="dialog" aria-modal="true" aria-labelledby="hmdia-registration-deactivation-title" aria-describedby="hmdia-registration-deactivation-question" tabindex="-1">
                <header class="hmdia-registration-deactivation-feedback__header">
                    <h2 id="hmdia-registration-deactivation-title"><?php esc_html_e( 'Quick feedback', 'hmdia-login-registration' ); ?></h2>
                    <button type="button" class="hmdia-registration-deactivation-feedback__close" data-hmdia-feedback-cancel aria-label="<?php esc_attr_e( 'Cancel deactivation and close', 'hmdia-login-registration' ); ?>"><span aria-hidden="true">×</span></button>
                </header>
                <form method="post" class="hmdia-registration-deactivation-feedback__form">
                    <div class="hmdia-registration-deactivation-feedback__body">
                        <p id="hmdia-registration-deactivation-question"><?php esc_html_e( 'If you have a moment, please tell us why you are deactivating HMDIA Login & Registration.', 'hmdia-login-registration' ); ?></p>
                        <fieldset>
                            <legend class="hmdia-registration-deactivation-feedback__screen-reader"><?php esc_html_e( 'Reason for deactivating', 'hmdia-login-registration' ); ?></legend>
                            <?php foreach ( self::reasons() as $reason => $label ) : ?>
                                <label class="hmdia-registration-deactivation-feedback__reason"><input type="radio" name="hmdia_feedback_reason" value="<?php echo esc_attr( $reason ); ?>"><span><?php echo esc_html( $label ); ?></span></label>
                            <?php endforeach; ?>
                        </fieldset>
                        <div class="hmdia-registration-deactivation-feedback__details" hidden>
                            <label for="hmdia-registration-deactivation-details"><?php esc_html_e( 'Please share your reason so we can make HMDIA better.', 'hmdia-login-registration' ); ?> <span><?php esc_html_e( '(optional)', 'hmdia-login-registration' ); ?></span></label>
                            <textarea id="hmdia-registration-deactivation-details" name="hmdia_feedback_details" rows="3" maxlength="2000" aria-describedby="hmdia-registration-deactivation-details-help"></textarea>
                            <p id="hmdia-registration-deactivation-details-help"><?php esc_html_e( 'Up to 2,000 characters. Please do not include personal or sensitive information.', 'hmdia-login-registration' ); ?></p>
                        </div>
                        <p class="hmdia-registration-deactivation-feedback__status" role="status" aria-live="polite"></p>
                        <a class="hmdia-registration-deactivation-feedback__continue" hidden></a>
                    </div>
                    <footer class="hmdia-registration-deactivation-feedback__footer">
                        <button type="submit" class="hmdia-registration-deactivation-feedback__button hmdia-registration-deactivation-feedback__button--primary"><?php esc_html_e( 'Send to HMDIA & Deactivate', 'hmdia-login-registration' ); ?></button>
                        <button type="button" class="hmdia-registration-deactivation-feedback__button" data-hmdia-feedback-skip><?php esc_html_e( 'Skip & Deactivate', 'hmdia-login-registration' ); ?></button>
                    </footer>
                </form>
            </section>
        </div>
        <?php
    }

    /** Relay only explicitly submitted, minimal feedback; never deactivate here. */
    public static function submit() {
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
            wp_send_json_error( array( 'code' => 'invalid_request' ), 405 );
        }
        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( array( 'code' => 'not_allowed' ), 403 );
        }
        if ( ! isset( $_POST['nonce'] ) || ! is_string( $_POST['nonce'] ) || ! check_ajax_referer( self::ACTION, 'nonce', false ) ) {
            wp_send_json_error( array( 'code' => 'invalid_nonce' ), 403 );
        }
        if ( ! isset( $_POST['reason'] ) || ! is_string( $_POST['reason'] ) || ( isset( $_POST['details'] ) && ! is_string( $_POST['details'] ) ) ) {
            wp_send_json_error( array( 'code' => 'invalid_feedback' ), 400 );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Require the exact allowed value below.
        $reason = wp_unslash( $_POST['reason'] );
        if ( ! array_key_exists( $reason, self::reasons() ) ) {
            wp_send_json_error( array( 'code' => 'invalid_reason' ), 400 );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate UTF-8 and length before sanitizing below.
        $details = isset( $_POST['details'] ) ? wp_unslash( $_POST['details'] ) : '';
        if ( strlen( $details ) > 8000 || 1 !== preg_match( '//u', $details ) || preg_match_all( '/./us', $details ) > 2000 ) {
            wp_send_json_error( array( 'code' => 'invalid_details' ), 400 );
        }
        $details = sanitize_textarea_field( $details );
        $payload = array(
            'schema_version' => 1,
            'product'        => 'hmdia-login-registration',
            'version'        => HMDIA_REGISTRATION_VERSION,
            'reason'         => $reason,
        );
        if ( '' !== $details ) {
            $payload['details'] = $details;
        }

        $response = wp_safe_remote_post(
            self::ENDPOINT,
            array(
                'timeout'             => 3,
                'redirection'         => 0,
                'sslverify'           => true,
                'limit_response_size' => 1024,
                'user-agent'          => 'HMDIA-Feedback/1.0',
                'headers'             => array( 'Content-Type' => 'application/json; charset=utf-8' ),
                'body'                => wp_json_encode( $payload ),
            )
        );
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) < 200 || wp_remote_retrieve_response_code( $response ) >= 300 ) {
            wp_send_json_error( array( 'code' => 'not_sent' ), 502 );
        }
        wp_send_json_success( array( 'sent' => true ) );
    }
}
