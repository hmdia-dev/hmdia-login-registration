<?php
/** Voluntary feedback submitted explicitly from the plugin settings screen. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class HMDIA_Registration_General_Feedback {
    const ACTION = 'hmdia_registration_general_feedback';
    const ENDPOINT = 'https://hmdia.com/wp-json/hmdia-feedback/v1/general';

    public static function bootstrap() {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 40 );
        add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'submit' ) );
        add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'submit' ) );
    }

    public static function assets( $hook ) {
        if ( 'toplevel_page_hmdia-registration-settings' !== $hook || ! current_user_can( 'manage_options' ) ) { return; }
        foreach ( array( 'css', 'js' ) as $kind ) {
            $file = 'assets/' . $kind . '/general-feedback.' . $kind;
            $version = HMDIA_REGISTRATION_VERSION . '.' . substr( md5_file( HMDIA_REGISTRATION_DIR . $file ), 0, 12 );
            if ( 'css' === $kind ) {
                wp_enqueue_style( 'hmdia-registration-general-feedback', HMDIA_REGISTRATION_URL . $file, array( 'hmdia-registration-admin' ), $version );
            } else {
                wp_enqueue_script( 'hmdia-registration-general-feedback', HMDIA_REGISTRATION_URL . $file, array( 'hmdia-registration-admin' ), $version, true );
            }
        }
        wp_localize_script( 'hmdia-registration-general-feedback', 'HMDIA_General_Feedback', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'action' => self::ACTION,
            'sending' => __( 'Sending…', 'hmdia-login-registration' ),
            'success' => __( 'Thank you! Your feedback has been sent.', 'hmdia-login-registration' ),
            'error' => __( 'Your feedback could not be sent. Please try again.', 'hmdia-login-registration' ),
        ) );
    }

    /** This independent form lives outside the main settings form. */
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        ?>
        <section id="feedback" class="sav-tab hmdia-general-feedback" data-panel="feedback" hidden>
            <div class="hmdia-general-feedback__grid">
                <section class="hmdia-general-feedback__card">
                    <h2><?php esc_html_e( 'Help us improve HMDIA', 'hmdia-login-registration' ); ?></h2>
                    <div class="hmdia-general-feedback__body">
                        <p class="hmdia-general-feedback__intro"><?php esc_html_e( 'We appreciate your feedback. Share your ideas or report an issue to help us make HMDIA better for everyone.', 'hmdia-login-registration' ); ?></p>
                        <p class="hmdia-general-feedback__hint"><?php esc_html_e( 'All fields are optional.', 'hmdia-login-registration' ); ?></p>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-hmdia-general-feedback-form>
                            <input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
                            <?php wp_nonce_field( self::ACTION, 'nonce', false ); ?>
                            <label class="sav-field"><span><?php esc_html_e( 'Title', 'hmdia-login-registration' ); ?></span><input type="text" name="title" maxlength="200" placeholder="<?php esc_attr_e( 'What would you like to share?', 'hmdia-login-registration' ); ?>"></label>
                            <div class="hmdia-general-feedback__names">
                                <label class="sav-field"><span><?php esc_html_e( 'Name', 'hmdia-login-registration' ); ?></span><input type="text" name="name" maxlength="100" autocomplete="off" placeholder="<?php esc_attr_e( 'Your name', 'hmdia-login-registration' ); ?>"></label>
                                <label class="sav-field"><span><?php esc_html_e( 'Email', 'hmdia-login-registration' ); ?></span><input type="email" name="email" maxlength="254" autocomplete="off" placeholder="you@example.com"></label>
                            </div>
                            <label class="sav-field"><span><?php esc_html_e( 'Message', 'hmdia-login-registration' ); ?></span><textarea name="message" rows="7" maxlength="2000" placeholder="<?php esc_attr_e( 'Share your feedback…', 'hmdia-login-registration' ); ?>"></textarea></label>
                            <?php
                            $sent = isset( $_GET['hmdia_feedback_sent'] ) && is_string( $_GET['hmdia_feedback_sent'] ) && '1' === $_GET['hmdia_feedback_sent'];
                            $failed = isset( $_GET['hmdia_feedback_error'] ) && is_string( $_GET['hmdia_feedback_error'] ) && '1' === $_GET['hmdia_feedback_error'];
                            ?>
                            <p class="hmdia-general-feedback__status<?php echo $failed ? ' is-error' : ''; ?>" data-hmdia-general-feedback-status role="<?php echo $failed ? 'alert' : 'status'; ?>" aria-live="<?php echo $failed ? 'assertive' : 'polite'; ?>" <?php echo ! $sent && ! $failed ? 'hidden' : ''; ?>><?php echo esc_html( $sent ? __( 'Thank you! Your feedback has been sent.', 'hmdia-login-registration' ) : ( $failed ? __( 'Your feedback could not be sent. Please try again.', 'hmdia-login-registration' ) : '' ) ); ?></p>
                            <div class="hmdia-general-feedback__actions"><button type="submit" class="button button-primary"><span data-hmdia-general-feedback-label><?php esc_html_e( 'Send feedback to HMDIA', 'hmdia-login-registration' ); ?></span></button></div>
                        </form>
                    </div>
                </section>
                <aside class="hmdia-general-feedback__links" aria-label="<?php esc_attr_e( 'Helpful resources', 'hmdia-login-registration' ); ?>">
                    <?php if ( ! class_exists( 'HMDIA_Registration_Features' ) || ! HMDIA_Registration_Features::pro_enabled() ) : ?>
                    <section class="sav-addon-promo hmdia-general-feedback__promo" aria-labelledby="hmdia-feedback-pro-heading">
                        <div class="sav-addon-promo-copy">
                            <p class="hmdia-feedback-product-name"><?php esc_html_e( 'HMDIA Login & Registration Pro', 'hmdia-login-registration' ); ?></p>
                            <h3 id="hmdia-feedback-pro-heading"><?php esc_html_e( 'More Powerful Login & Registration', 'hmdia-login-registration' ); ?></h3>
                            <p><?php esc_html_e( 'Unlock passkey login, Google Sign-In, passwordless email and SMS login, and additional two-factor methods. Build multi-step forms with advanced and conditional fields, manage user sessions, and connect your workflows with webhooks and powerful add-ons.', 'hmdia-login-registration' ); ?></p>
                        </div>
                        <div class="sav-addon-promo-footer">
                            <a class="button sav-addon-promo-action" href="<?php echo esc_url( HMDIA_Registration_Addons_Admin::PRICING_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Explore Pro Features', 'hmdia-login-registration' ); ?><span aria-hidden="true"> →</span><span class="screen-reader-text"><?php esc_html_e( ' (opens in a new tab)', 'hmdia-login-registration' ); ?></span></a>
                        </div>
                    </section>
                    <?php endif; ?>
                    <section class="sav-addon-promo hmdia-general-feedback__promo" aria-labelledby="hmdia-feedback-admin-heading">
                        <div class="sav-addon-promo-copy">
                            <p class="hmdia-feedback-product-name"><?php esc_html_e( 'HMDIA Admin Menu & Access Manager', 'hmdia-login-registration' ); ?></p>
                            <h3 id="hmdia-feedback-admin-heading"><?php esc_html_e( 'A Cleaner Dashboard for Your Clients', 'hmdia-login-registration' ); ?></h3>
                            <p><?php esc_html_e( 'Hide unnecessary menus and plugins, rename and reorder items, and control access by role or user.', 'hmdia-login-registration' ); ?></p>
                        </div>
                        <div class="sav-addon-promo-footer">
                            <p class="sav-addon-promo-coupon"><?php esc_html_e( 'Less clutter. More control.', 'hmdia-login-registration' ); ?></p>
                            <a class="button sav-addon-promo-action" href="<?php echo esc_url( 'https://hmdia.com/wordpress-admin-menu-access-manager/?utm_source=hmdia_login_registration&utm_medium=plugin&utm_campaign=cross_promotion&utm_content=admin_menu_access_manager' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Explore Admin Controls', 'hmdia-login-registration' ); ?><span aria-hidden="true"> →</span><span class="screen-reader-text"><?php esc_html_e( ' (opens in a new tab)', 'hmdia-login-registration' ); ?></span></a>
                        </div>
                    </section>
                    <section class="sav-addon-promo hmdia-general-feedback__promo" aria-labelledby="hmdia-feedback-note-heading">
                        <div class="sav-addon-promo-copy">
                            <p class="hmdia-feedback-product-name"><?php esc_html_e( 'HMDIA Note', 'hmdia-login-registration' ); ?></p>
                            <h3 id="hmdia-feedback-note-heading"><?php esc_html_e( 'Add Notes to Any Website', 'hmdia-login-registration' ); ?></h3>
                            <p><?php esc_html_e( 'Keep notes linked to specific websites or URLs, so your ideas, reminders, and useful details stay connected to the pages they belong to.', 'hmdia-login-registration' ); ?></p>
                        </div>
                        <div class="hmdia-feedback-browser-row">
                            <span class="hmdia-feedback-browser"><img src="<?php echo esc_url( HMDIA_REGISTRATION_URL . 'assets/images/browsers/chrome.svg' ); ?>" width="28" height="28" alt="" />Chrome</span>
                            <span class="hmdia-feedback-browser"><img src="<?php echo esc_url( HMDIA_REGISTRATION_URL . 'assets/images/browsers/firefox.svg' ); ?>" width="28" height="28" alt="" />Firefox</span>
                            <strong class="hmdia-feedback-downloads"><?php esc_html_e( '6,000+ downloads', 'hmdia-login-registration' ); ?></strong>
                        </div>
                        <div class="sav-addon-promo-footer">
                            <a class="button sav-addon-promo-action" href="<?php echo esc_url( 'https://hmdia.com/hmdia-note/?utm_source=hmdia_login_registration&utm_medium=plugin&utm_campaign=cross_promotion&utm_content=hmdia_note' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Explore HMDIA Note', 'hmdia-login-registration' ); ?><span aria-hidden="true"> →</span><span class="screen-reader-text"><?php esc_html_e( ' (opens in a new tab)', 'hmdia-login-registration' ); ?></span></a>
                        </div>
                    </section>
                </aside>
            </div>
        </section>
        <?php
    }

    private static function result( $success, $code, $message, $status ) {
        if ( wp_doing_ajax() ) {
            if ( $success ) { wp_send_json_success( array( 'sent' => true, 'message' => $message ) ); }
            wp_send_json_error( array( 'code' => $code, 'message' => $message ), $status );
        }
        if ( ! current_user_can( 'manage_options' ) || 403 === $status || 405 === $status ) { wp_die( esc_html( $message ), '', array( 'response' => absint( $status ) ) ); }
        wp_safe_redirect( add_query_arg( array( 'page' => 'hmdia-registration-settings', $success ? 'hmdia_feedback_sent' : 'hmdia_feedback_error' => '1' ), admin_url( 'admin.php' ) ) . '#feedback' );
        exit;
    }

    public static function submit() {
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) { self::result( false, 'invalid_request', __( 'Use a POST request to send feedback.', 'hmdia-login-registration' ), 405 ); }
        if ( ! current_user_can( 'manage_options' ) ) { self::result( false, 'not_allowed', __( 'You are not allowed to send plugin feedback.', 'hmdia-login-registration' ), 403 ); }
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce' ), self::ACTION ) ) { self::result( false, 'invalid_nonce', __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), 403 ); }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate each key, type, length and value below.
        $post = wp_unslash( $_POST );
        $limits = array( 'title' => 200, 'name' => 100, 'email' => 254, 'message' => 2000 );
        if ( array_diff( array_keys( $post ), array_merge( array( 'action', 'nonce' ), array_keys( $limits ) ) ) ) { self::result( false, 'invalid_feedback', __( 'The feedback fields are invalid.', 'hmdia-login-registration' ), 400 ); }
        $payload = array( 'schema_version' => 1, 'product' => 'hmdia-login-registration', 'version' => HMDIA_REGISTRATION_VERSION, 'type' => 'general' );
        foreach ( $limits as $key => $limit ) {
            $value = array_key_exists( $key, $post ) ? $post[ $key ] : '';
            if ( ! is_string( $value ) || strlen( $value ) > $limit * 4 ) { self::result( false, 'invalid_feedback', __( 'The feedback fields are invalid or too long.', 'hmdia-login-registration' ), 400 ); }
            if ( 1 !== preg_match( '//u', $value ) || preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value ) ) { self::result( false, 'invalid_feedback', __( 'The feedback fields are invalid.', 'hmdia-login-registration' ), 400 ); }
            $length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : preg_match_all( '/./us', $value );
            if ( false === $length || $length > $limit ) { self::result( false, 'invalid_feedback', __( 'The feedback fields are too long.', 'hmdia-login-registration' ), 400 ); }
            $value = 'message' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
            if ( 'email' === $key && '' !== $value && ! is_email( $value ) ) { self::result( false, 'invalid_email', __( 'Enter a valid email address or leave Email blank.', 'hmdia-login-registration' ), 400 ); }
            $payload[ $key ] = $value;
        }
        $response = wp_safe_remote_post( self::ENDPOINT, array(
            'timeout' => 10, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 2048,
            'user-agent' => 'HMDIA-Feedback/1.0', 'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ), 'body' => wp_json_encode( $payload ),
        ) );
        $body = ! is_wp_error( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) < 200 || wp_remote_retrieve_response_code( $response ) >= 300 || ! is_array( $body ) || ! isset( $body['accepted'] ) || true !== $body['accepted'] ) {
            self::result( false, 'not_sent', __( 'Your feedback could not be sent. Please try again.', 'hmdia-login-registration' ), 502 );
        }
        self::result( true, 'sent', __( 'Thank you! Your feedback has been sent.', 'hmdia-login-registration' ), 200 );
    }
}
