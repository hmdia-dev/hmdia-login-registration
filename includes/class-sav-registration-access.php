<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registration administrator-approval controls.
 */
final class HMDIA_Registration_Registration_Access {
    const META_STATUS = 'hmdia_registration_registration_approval_status';
    // The original completion flag was written when the administrator's mail succeeded.
    const META_PENDING_NOTIFIED = 'hmdia_registration_registration_pending_notified';
    const META_PENDING_USER_NOTIFIED = 'hmdia_registration_registration_pending_user_notified';
    const META_PENDING_NOTIFY_LOCK = 'hmdia_registration_registration_pending_notify_lock';
    const META_PENDING_ATTEMPTS = 'hmdia_registration_registration_pending_attempts';
    const PENDING_RETRY_DELAYS = array( 300, 1800, 7200, 43200, 86400 );
    private static $native_validation_email = '';
    private static $custom_validation_active = false;

    public function __construct() {
        // Keep administrator approval scoped to actual front-end WordPress /
        // WooCommerce registrations instead of every programmatic user insert.
        add_filter( 'registration_errors', array( $this, 'validate_wordpress_registration' ), 20, 3 );
        add_filter( 'woocommerce_registration_errors', array( $this, 'validate_woocommerce_registration' ), 20, 3 );
        add_action( 'user_register', array( $this, 'finalize_native_registration' ), 20, 1 );
        add_filter( 'wp_authenticate_user', array( $this, 'block_unapproved_login' ), 30, 2 );
        add_filter( 'send_auth_cookies', array( $this, 'block_unapproved_auth_cookies' ), 98, 6 );
        add_action( 'admin_post_hmdia_registration_registration_decision', array( $this, 'handle_decision' ) );
        add_action( 'hmdia_registration_registration_pending_notify', array( __CLASS__, 'send_pending_notification_event' ), 10, 1 );
        add_action( 'admin_post_nopriv_hmdia_registration_registration_pending_notify_async', array( __CLASS__, 'handle_async_pending_notification' ) );
        add_action( 'admin_post_hmdia_registration_registration_pending_notify_async', array( __CLASS__, 'handle_async_pending_notification' ) );
    }

    public static function recovery_mode() {
        return function_exists( 'hmdia_registration_emergency_recovery_mode' ) && hmdia_registration_emergency_recovery_mode();
    }

    public static function mode() {
        if ( self::recovery_mode() ) {
            return 'open';
        }
        $mode = class_exists( 'HMDIA_Registration_Settings' ) ? sanitize_key( (string) HMDIA_Registration_Settings::get_saved( 'registration_access_mode' ) ) : 'open';
        return in_array( $mode, array( 'open', 'admin_approval' ), true ) ? $mode : 'open';
    }

    public static function validate_registration( $email ) {
        if ( self::recovery_mode() ) {
            return true;
        }
        $email = sanitize_email( $email );
        if ( ! is_email( $email ) ) {
            return new WP_Error( 'sav_registration_email', __( 'Please enter a valid email address.', 'hmdia-login-registration' ) );
        }
        return true;
    }

    public static function finalize_hmdia_registration( $user_id, $pending = array() ) {
        return self::apply_approval_state( $user_id, HMDIA_Registration_Forms::policy( $pending ) );
    }

    private static function apply_approval_state( $user_id, $mode = null ) {
        $user_id = absint( $user_id );
        if ( ! $user_id ) {
            return new WP_Error( 'hmdia_registration_approval_user', __( 'The registration could not be saved. Please try again.', 'hmdia-login-registration' ) );
        }
        if ( 'admin_approval' === ( $mode ?? self::mode() ) ) {
            if ( self::is_pending( $user_id ) ) {
                if ( ! self::pending_notifications_finished( $user_id ) ) {
                    self::schedule_pending_notification( $user_id, 300 );
                }
                return true;
            }
            if ( ! update_user_meta( $user_id, self::META_STATUS, 'pending' ) && ! self::is_pending( $user_id ) ) {
                return new WP_Error( 'hmdia_registration_approval_save', __( 'The registration approval state could not be saved. Please try again.', 'hmdia-login-registration' ) );
            }
            self::clear_pending_notification( $user_id );

            // Do not send approval emails from inside registration/OTP requests.
            // SMTP/security plugins can terminate or corrupt the JSON response, which
            // leaves the visitor on the verification screen even though the account
            // was created successfully. Queue the notification for a separate request.
            self::queue_pending_notification( $user_id );
        } else {
            delete_user_meta( $user_id, self::META_STATUS );
            self::clear_pending_notification( $user_id );
        }
        return true;
    }


    private static function pending_notification_token_key( $user_id ) {
        return 'hmdia_registration_pending_notify_token_' . absint( $user_id );
    }

    private static function pending_notification_token_hash( $token ) {
        return hash_hmac( 'sha256', (string) $token, wp_salt( 'nonce' ) );
    }

    private static function queue_pending_notification( $user_id ) {
        $user_id = absint( $user_id );
        if ( ! $user_id || ! self::is_pending( $user_id ) ) {
            return;
        }

        // Keep a normal cron event as a fallback, but do not depend on WP-Cron.
        // Sites commonly disable visitor-triggered WP-Cron in favour of a server
        // scheduler, so the approval email must also have an immediate separate
        // request path that cannot corrupt the registration/OTP JSON response.
        self::schedule_pending_notification( $user_id, 300 );

        if ( ! function_exists( 'wp_remote_post' ) ) {
            return;
        }

        $token = wp_generate_password( 40, false, false );
        HMDIA_Registration_Compatibility::set_transient( self::pending_notification_token_key( $user_id ), self::pending_notification_token_hash( $token ), 10 * MINUTE_IN_SECONDS );
        wp_remote_post(
            admin_url( 'admin-post.php' ),
            array(
                'timeout'   => 1,
                'blocking'  => false,
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Invoke the documented WordPress hook under its original name for Core compatibility.
                'sslverify' => apply_filters( 'https_local_ssl_verify', true ),
                'body'      => array(
                    'action'  => 'hmdia_registration_registration_pending_notify_async',
                    'user_id' => $user_id,
                    'token'   => $token,
                ),
            )
        );
    }

    public static function handle_async_pending_notification() {
        if ( 'POST' !== HMDIA_Registration_Security::request_method() ) {
            status_header( 405 );
            header( 'Allow: POST' );
            exit;
        }

        $user_id = HMDIA_Registration_Security::post_id( 'user_id' );
        $token   = HMDIA_Registration_Security::post_token( 'token' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $consumed = $user_id && '' !== $token
            ? HMDIA_Registration_Compatibility::consume_transient(
                self::pending_notification_token_key( $user_id ),
                static function ( $stored ) use ( $token ) {
                    return is_string( $stored ) && hash_equals( $stored, self::pending_notification_token_hash( $token ) );
                }
            )
            : false;

        if ( false === $consumed || is_wp_error( $consumed ) ) {
            status_header( 403 );
            exit;
        }

        self::send_pending_notification_event( $user_id );
        status_header( 204 );
        exit;
    }

    private static function schedule_pending_notification( $user_id, $delay ) {
        $args = array( $user_id );
        if ( ! HMDIA_Registration_Compatibility::wp_next_scheduled( 'hmdia_registration_registration_pending_notify', $args ) ) {
            wp_schedule_single_event( time() + $delay, 'hmdia_registration_registration_pending_notify', $args );
        }
    }

    private static function pending_notifications_finished( $user_id ) {
        return ( get_user_meta( $user_id, self::META_PENDING_NOTIFIED, true ) && get_user_meta( $user_id, self::META_PENDING_USER_NOTIFIED, true ) )
            || absint( get_user_meta( $user_id, self::META_PENDING_ATTEMPTS, true ) ) > count( self::PENDING_RETRY_DELAYS );
    }

    private static function clear_pending_notification( $user_id ) {
        delete_user_meta( $user_id, self::META_PENDING_NOTIFIED );
        delete_user_meta( $user_id, self::META_PENDING_USER_NOTIFIED );
        delete_user_meta( $user_id, self::META_PENDING_ATTEMPTS );
        delete_user_meta( $user_id, self::META_PENDING_NOTIFY_LOCK );
        HMDIA_Registration_Compatibility::delete_transient( self::pending_notification_token_key( $user_id ) );
        HMDIA_Registration_Compatibility::wp_clear_scheduled_hook( 'hmdia_registration_registration_pending_notify', array( $user_id ) );
    }

    public static function send_pending_notification_event( $user_id ) {
        $user_id = absint( $user_id );
        if ( ! $user_id ) {
            return;
        }
        $result = HMDIA_Registration_Security::with_lock(
            'registration_decision|' . $user_id,
            static function () use ( $user_id ) {
                wp_cache_delete( $user_id, 'user_meta' );
                if ( ! self::is_pending( $user_id ) || self::recovery_mode() || ( 'admin_approval' !== self::mode() && ! metadata_exists( 'user', $user_id, HMDIA_Registration_Forms::meta_key( 'form_id' ) ) ) || self::pending_notifications_finished( $user_id ) ) {
                    return;
                }
                $attempts = absint( get_user_meta( $user_id, self::META_PENDING_ATTEMPTS, true ) );
                update_user_meta( $user_id, self::META_PENDING_ATTEMPTS, $attempts + 1 );
                // Arm the retry first so a transport failure cannot lose the remaining notice.
                if ( isset( self::PENDING_RETRY_DELAYS[ $attempts ] ) ) {
                    self::schedule_pending_notification( $user_id, self::PENDING_RETRY_DELAYS[ $attempts ] );
                }
                if ( self::notify_pending( $user_id ) ) {
                    delete_user_meta( $user_id, self::META_PENDING_ATTEMPTS );
                    HMDIA_Registration_Compatibility::wp_clear_scheduled_hook( 'hmdia_registration_registration_pending_notify', array( $user_id ) );
                }
            }
        );
        if ( is_wp_error( $result ) ) {
            self::schedule_pending_notification( $user_id, 300 );
        }
    }

    public static function status( $user_id ) {
        return sanitize_key( (string) get_user_meta( absint( $user_id ), self::META_STATUS, true ) );
    }

    public static function is_pending( $user_id ) {
        return 'pending' === self::status( $user_id );
    }

    public static function is_rejected( $user_id ) {
        return 'rejected' === self::status( $user_id );
    }

    public static function authentication_error( WP_User $user ) {
        if ( self::recovery_mode() ) {
            return null;
        }
        if ( self::is_pending( $user->ID ) ) {
            return new WP_Error( 'sav_registration_pending', __( 'Your account is waiting for administrator approval. You will receive an email when it is approved.', 'hmdia-login-registration' ) );
        }
        if ( self::is_rejected( $user->ID ) ) {
            return new WP_Error( 'sav_registration_rejected', __( 'This registration request was not approved. Contact the site administrator if you need help.', 'hmdia-login-registration' ) );
        }
        return null;
    }

    public function block_unapproved_login( $user, $password ) {
        if ( self::recovery_mode() || ! ( $user instanceof WP_User ) ) {
            return $user;
        }
        $error = self::authentication_error( $user );
        if ( ! is_wp_error( $error ) ) {
            return $user;
        }
        // WordPress runs this filter before checking the password.
        if ( ! is_string( $password ) || '' === $password || ! wp_check_password( $password, $user->user_pass, $user->ID ) ) {
            return new WP_Error( 'incorrect_password', __( 'The sign-in details are incorrect.', 'hmdia-login-registration' ) );
        }
        return $error;
    }

    public function block_unapproved_auth_cookies( $send, $expire = 0, $expiration = 0, $user_id = 0, $scheme = '', $token = '' ) {
        // Third-party probes may omit WordPress's cookie context. They must not
        // grant a session or consume a one-use authorization for the real call.
        if ( func_num_args() < 6 ) {
            return $send;
        }
        if ( self::recovery_mode() ) {
            return $send;
        }
        return self::is_pending( $user_id ) || self::is_rejected( $user_id ) ? false : $send;
    }


    /**
     * Remove every queued pending-approval notification, regardless of user ID.
     * Used during deactivation and uninstall so one-time jobs cannot linger.
     */
    public static function clear_pending_notification_events() {
        if ( ! function_exists( '_get_cron_array' ) || ! function_exists( 'wp_unschedule_event' ) ) {
            return;
        }
        $cron = HMDIA_Registration_Compatibility::_get_cron_array();
        foreach ( (array) $cron as $timestamp => $hooks ) {
            if ( empty( $hooks['hmdia_registration_registration_pending_notify'] ) || ! is_array( $hooks['hmdia_registration_registration_pending_notify'] ) ) {
                continue;
            }
            foreach ( $hooks['hmdia_registration_registration_pending_notify'] as $event ) {
                $args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
                HMDIA_Registration_Compatibility::wp_unschedule_event( absint( $timestamp ), 'hmdia_registration_registration_pending_notify', $args );
            }
        }
    }

    /**
     * Honor WordPress rejection filters without invoking native approval twice.
     * Custom forms already validate their email policy and finalize approval.
     */
    public static function validate_custom_registration( $username, $email ) {
        $previous = self::$custom_validation_active;
        self::$custom_validation_active = true;
        try {
            $errors = new WP_Error();
            // Native registration integrations must keep their WordPress core hook names.
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core registration hook; renaming it would break compatibility.
            do_action( 'register_post', $username, $email, $errors );
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core registration filter; renaming it would break compatibility.
            $result = apply_filters( 'registration_errors', $errors, $username, $email );
            return $result instanceof WP_Error ? $result : new WP_Error( 'hmdia_registration_invalid_validation', __( 'Registration validation could not be completed.', 'hmdia-login-registration' ) );
        } finally {
            self::$custom_validation_active = $previous;
        }
    }

    public function validate_wordpress_registration( $errors, $sanitized_user_login, $user_email ) {
        if ( self::$custom_validation_active ) {
            return $errors;
        }
        $result = self::validate_registration( $user_email );
        if ( is_wp_error( $result ) ) {
            foreach ( $result->get_error_messages() as $message ) {
                $errors->add( $result->get_error_code(), $message );
            }
            return $errors;
        }
        self::$native_validation_email = sanitize_email( $user_email );
        return $errors;
    }

    public function validate_woocommerce_registration( $errors, $username, $email ) {
        $result = self::validate_registration( $email );
        if ( is_wp_error( $result ) ) {
            foreach ( $result->get_error_messages() as $message ) {
                $errors->add( $result->get_error_code(), $message );
            }
            return $errors;
        }
        self::$native_validation_email = sanitize_email( $email );
        return $errors;
    }

    public function finalize_native_registration( $user_id ) {
        if ( '' === self::$native_validation_email ) {
            return;
        }
        $user = get_user_by( 'id', $user_id );
        if ( ! ( $user instanceof WP_User ) || 0 !== strcasecmp( self::$native_validation_email, $user->user_email ) ) {
            return;
        }
        self::$native_validation_email = '';
        $result = self::apply_approval_state( $user_id );
        if ( is_wp_error( $result ) ) {
            // This hook owns only the account just created by native registration.
            if ( is_multisite() ) {
                require_once ABSPATH . 'wp-admin/includes/ms.php';
                wpmu_delete_user( $user_id );
            } else {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user( $user_id );
            }
            wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500 ) );
        }
    }

    private static function notify_pending( $user_id ) {
        $user = get_user_by( 'id', absint( $user_id ) );
        if ( ! ( $user instanceof WP_User ) ) {
            return false;
        }
        $admin_sent = (bool) get_user_meta( $user_id, self::META_PENDING_NOTIFIED, true );
        if ( ! $admin_sent ) {
            $admin_email = sanitize_email( HMDIA_Registration_Settings::get_saved( 'admin_notify_email' ) );
            $admin_email = $admin_email ? $admin_email : sanitize_email( get_option( 'admin_email' ) );
            $review_url  = add_query_arg( array( 'page' => 'hmdia-registration-settings' ), admin_url( 'admin.php' ) ) . '#users';
            $admin_sent  = HMDIA_Registration_Mailer::send( $admin_email, 'approval_admin', HMDIA_Registration_Mailer::user_vars( $user, array( 'review_url' => $review_url ) ) );
            if ( $admin_sent ) {
                update_user_meta( $user_id, self::META_PENDING_NOTIFIED, '1' );
                if ( class_exists( HMDIA_Registration_Features::pro_class( 'activity' ) ) ) {
                    HMDIA_Registration_Features::pro_class( 'activity' )::log( 'registration_pending', 'pending', array( 'user_id' => $user_id, 'user_login' => $user->user_login ) );
                }
            }
        }

        $user_sent = (bool) get_user_meta( $user_id, self::META_PENDING_USER_NOTIFIED, true );
        if ( ! $user_sent ) {
            $user_sent = HMDIA_Registration_Mailer::send( $user->user_email, 'approval_pending_user', HMDIA_Registration_Mailer::user_vars( $user ) );
            if ( $user_sent ) {
                update_user_meta( $user_id, self::META_PENDING_USER_NOTIFIED, '1' );
            }
        }
        return $admin_sent && $user_sent;
    }

    /**
     * Apply an administrator registration decision from either the normal
     * User Directory actions or the HMDIA user-details modal.
     *
     * Keeping the state transition in one method prevents the two interfaces
     * from drifting apart and guarantees that approval mail/activity side
     * effects remain identical.
     *
     * @param int    $user_id  WordPress user ID.
     * @param string $decision approve|reject.
     * @return string|WP_Error The resulting approved|rejected status.
     */
    public static function apply_decision( $user_id, $decision, $pending_only = false ) {
        $user_id = HMDIA_Registration_Security::positive_id( $user_id );
        if ( ! $user_id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $user_id ) ) {
            return new WP_Error( 'hmdia_registration_decision_permission', __( 'You are not allowed to review this user.', 'hmdia-login-registration' ) );
        }
        $decision = sanitize_key( (string) $decision );
        $user     = get_user_by( 'id', $user_id );
        if ( ! ( $user instanceof WP_User ) || ! in_array( $decision, array( 'approve', 'reject' ), true ) ) {
            return new WP_Error( 'hmdia_registration_registration_decision', __( 'The registration decision is invalid.', 'hmdia-login-registration' ) );
        }

        $status = HMDIA_Registration_Security::with_lock(
            'registration_decision|' . $user_id,
            static function () use ( $user_id, $decision, $pending_only ) {
                // Read the current decision after acquiring the shared user lock.
                wp_cache_delete( $user_id, 'user_meta' );
                $current = self::status( $user_id );
                $allowed = 'approve' === $decision && ! $pending_only ? array( 'pending', 'rejected' ) : array( 'pending' );
                if ( ! in_array( $current, $allowed, true ) ) {
                    return new WP_Error( 'hmdia_registration_decision_stale', __( 'This registration has already been reviewed. Refresh the user list before taking another action.', 'hmdia-login-registration' ) );
                }

                $next = 'approve' === $decision ? 'approved' : 'rejected';
                if ( ! update_user_meta( $user_id, self::META_STATUS, $next, $current ) ) {
                    return new WP_Error( 'hmdia_registration_decision_failed', __( 'The registration decision could not be saved. Refresh the user list and try again.', 'hmdia-login-registration' ) );
                }
                if ( 'rejected' === $next ) {
                    // Blocking new logins does not invalidate existing auth cookies.
                    WP_Session_Tokens::get_instance( $user_id )->destroy_all();
                }
                return $next;
            }
        );
        if ( is_wp_error( $status ) ) {
            return $status;
        }
        self::clear_pending_notification( $user_id );

        if ( 'approved' === $status ) {
            $login_url = HMDIA_Registration_Settings::auth_page_url( 'login' );
            $login_url = $login_url ? $login_url : wp_login_url();
            HMDIA_Registration_Mailer::send( $user->user_email, 'approval_user', HMDIA_Registration_Mailer::user_vars( $user, array( 'login_url' => $login_url ) ) );
        } elseif ( 'rejected' === $status ) {
            HMDIA_Registration_Mailer::send( $user->user_email, 'approval_rejected_user', HMDIA_Registration_Mailer::user_vars( $user ) );
        }

        if ( class_exists( HMDIA_Registration_Features::pro_class( 'activity' ) ) ) {
            HMDIA_Registration_Features::pro_class( 'activity' )::log( 'approved' === $status ? 'registration_approved' : 'registration_rejected', 'success', array( 'user_id' => $user_id, 'user_login' => $user->user_login ) );
        }

        return $status;
    }

    public function handle_decision() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to review registrations.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        $user_id = HMDIA_Registration_Security::action_id( 'user_id' );
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'hmdia_registration_registration_decision_' . $user_id );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        if ( array_key_exists( 'decision', $_POST ) ) {
            HMDIA_Registration_Security::require_post_shape( array( 'decision' ) );
            $decision = sanitize_key( wp_unslash( $_POST['decision'] ) );
        } else {
            HMDIA_Registration_Security::require_get_shape( array( 'decision' ) );
            $decision = isset( $_GET['decision'] ) ? sanitize_key( wp_unslash( $_GET['decision'] ) ) : '';
        }
        if ( ! $user_id || ! in_array( $decision, array( 'approve', 'reject' ), true ) ) {
            wp_die( esc_html__( 'The registration decision is invalid.', 'hmdia-login-registration' ), '', array( 'response' => 400 ) );
        }
        $status = self::apply_decision( $user_id, $decision );
        if ( is_wp_error( $status ) ) {
            wp_die( esc_html( $status->get_error_message() ), '', array( 'response' => 400 ) );
        }
        $url = add_query_arg( array( 'page' => 'hmdia-registration-settings', 'registration_decision' => $status ), admin_url( 'admin.php' ) );
        wp_safe_redirect( $url . '#users' );
        exit;
    }
}
