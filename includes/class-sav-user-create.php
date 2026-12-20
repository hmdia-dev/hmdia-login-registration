<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Administrator-created accounts use WordPress's normal user insertion hooks. */
final class HMDIA_Registration_User_Create {
    private static $booted = false;

    public static function bootstrap() {
        if ( self::$booted ) { return; }
        self::$booted = true;
        add_action( 'wp_ajax_hmdia_registration_user_create', array( __CLASS__, 'ajax_create' ) );
        add_action( 'admin_footer', array( __CLASS__, 'admin_footer' ) );
    }

    public static function admin_footer() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $screen && 'toplevel_page_hmdia-registration-settings' === $screen->id ) {
            self::render_modal();
        }
    }

    public static function can_create() {
        return ! is_multisite() && current_user_can( 'manage_options' ) && current_user_can( 'create_users' );
    }

    public static function roles() {
        if ( ! self::can_create() ) { return array(); }
        if ( ! function_exists( 'get_editable_roles' ) ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        $roles = get_editable_roles();
        if ( ! current_user_can( 'promote_users' ) ) {
            $roles = array_intersect_key( $roles, array( 'subscriber' => true ) );
        }
        return $roles;
    }

    private static function error( $code, $message, $field = '' ) {
        return new WP_Error( $code, $message, array( 'field' => $field ) );
    }

    public static function ajax_create() {
        if ( ! self::can_create() ) {
            wp_send_json_error( array( 'message' => __( 'You are not allowed to create users here. On multisite, use WordPress user management.', 'hmdia-login-registration' ) ), 403 );
        }
        if ( 'POST' !== HMDIA_Registration_Security::request_method() ) {
            wp_send_json_error( array( 'message' => __( 'Use the Add new user form to create an account.', 'hmdia-login-registration' ) ), 405 );
        }
        if ( ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_user_create' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        HMDIA_Registration_Security::require_post_shape( array( 'nonce', 'user_login', 'user_email', 'user_pass', 'first_name', 'last_name', 'display_name', 'user_url', 'role', 'send_user_notification' ) );
        $input = array();
        foreach ( array( 'user_login', 'user_email', 'first_name', 'last_name', 'display_name', 'user_url', 'role' ) as $key ) {
            $input[ $key ] = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
        }
        $input['user_pass'] = HMDIA_Registration_Security::post_password( 'user_pass' );
        $input['send_user_notification'] = isset( $_POST['send_user_notification'] ) ? wp_unslash( $_POST['send_user_notification'] ) : '';
        // Serialize account creation from this controller, including duplicate checks.
        $result = HMDIA_Registration_Security::with_lock( 'hmdia_registration_admin_user_create', static function () use ( $input ) {
            return self::create( $input );
        } );
        if ( is_wp_error( $result ) ) {
            $data = $result->get_error_data();
            wp_send_json_error( array( 'message' => $result->get_error_message(), 'field' => is_array( $data ) && isset( $data['field'] ) ? $data['field'] : '', 'created' => is_array( $data ) && ! empty( $data['created'] ) ), 400 );
        }
        wp_send_json_success( array( 'message' => __( 'User created. Refreshing All Users…', 'hmdia-login-registration' ), 'user_id' => $result ) );
    }

    /** Input is unslashed once by the owning AJAX controller. */
    public static function create( $input ) {
        if ( ! self::can_create() || ! is_array( $input ) ) {
            return self::error( 'hmdia_user_create_forbidden', __( 'You are not allowed to create users.', 'hmdia-login-registration' ) );
        }
        $allowed = array( 'user_login', 'user_email', 'user_pass', 'first_name', 'last_name', 'display_name', 'user_url', 'role' );
        $notification = isset( $input['send_user_notification'] ) ? $input['send_user_notification'] : '';
        if ( ! is_string( $notification ) || ! in_array( $notification, array( '', '0', '1' ), true ) ) {
            return self::error( 'hmdia_user_create_notification', __( 'Choose whether to send the new user an account email.', 'hmdia-login-registration' ), 'send_user_notification' );
        }
        foreach ( $allowed as $key ) {
            if ( isset( $input[ $key ] ) && ! is_string( $input[ $key ] ) ) {
                return self::error( 'hmdia_user_create_shape', __( 'The user details have an invalid format.', 'hmdia-login-registration' ), $key );
            }
        }
        $user = new stdClass();
        $user->ID = 0;
        $user->user_login = trim( isset( $input['user_login'] ) ? $input['user_login'] : '' );
        $user->user_email = sanitize_email( isset( $input['user_email'] ) ? $input['user_email'] : '' );
        $user->user_pass = isset( $input['user_pass'] ) ? $input['user_pass'] : '';
        foreach ( array( 'first_name', 'last_name', 'display_name' ) as $key ) {
            $user->$key = sanitize_text_field( isset( $input[ $key ] ) ? $input[ $key ] : '' );
        }
        $raw_url = isset( $input['user_url'] ) ? trim( $input['user_url'] ) : '';
        $user->user_url = esc_url_raw( $raw_url, array( 'http', 'https' ) );
        if ( '' !== $raw_url && '' === $user->user_url ) {
            return self::error( 'hmdia_user_create_url', __( 'Enter a valid website URL.', 'hmdia-login-registration' ), 'user_url' );
        }
        $user->role = isset( $input['role'] ) && '' !== $input['role'] ? sanitize_key( $input['role'] ) : 'subscriber';
        $pass2 = $user->user_pass;
        do_action_ref_array( 'check_passwords', array( $user->user_login, &$user->user_pass, &$pass2 ) );
        $errors = new WP_Error();
        do_action_ref_array( 'user_profile_update_errors', array( &$errors, false, &$user ) );
        if ( $errors->has_errors() ) { return $errors; }
        if ( ! is_object( $user ) ) {
            return self::error( 'hmdia_user_create_invalid', __( 'The user details could not be validated.', 'hmdia-login-registration' ) );
        }
        foreach ( $allowed as $key ) {
            if ( ! isset( $user->$key ) || ! is_string( $user->$key ) ) {
                return self::error( 'hmdia_user_create_shape', __( 'The user details have an invalid format.', 'hmdia-login-registration' ), $key );
            }
        }
        $roles = self::roles();
        if ( ! isset( $roles[ $user->role ] ) ) {
            return self::error( 'hmdia_user_create_role', __( 'You are not allowed to assign that role.', 'hmdia-login-registration' ), 'role' );
        }
        if ( '' === $user->user_login || strlen( $user->user_login ) > 60 || ! validate_username( $user->user_login ) ) {
            return self::error( 'hmdia_user_create_login', __( 'Enter a valid username using letters, numbers, spaces, underscores, hyphens, periods or @.', 'hmdia-login-registration' ), 'user_login' );
        }
        if ( username_exists( $user->user_login ) ) {
            return self::error( 'existing_user_login', __( 'That username is already in use.', 'hmdia-login-registration' ), 'user_login' );
        }
        if ( ! is_email( $user->user_email ) || strlen( $user->user_email ) > 100 ) {
            return self::error( 'hmdia_user_create_email', __( 'Enter a valid email address.', 'hmdia-login-registration' ), 'user_email' );
        }
        if ( email_exists( $user->user_email ) ) {
            return self::error( 'existing_user_email', __( 'That email address is already in use.', 'hmdia-login-registration' ), 'user_email' );
        }
        if ( ! is_string( $pass2 ) || ! hash_equals( $user->user_pass, $pass2 ) || strlen( $user->user_pass ) > 4096 || false !== strpos( $user->user_pass, "\0" ) ) {
            return self::error( 'hmdia_user_create_password', __( 'The password could not be validated. Enter a new password.', 'hmdia-login-registration' ), 'user_pass' );
        }
        if ( $user->user_pass !== trim( $user->user_pass ) ) {
            return self::error( 'hmdia_user_create_password_whitespace', __( 'Do not start or end the password with whitespace.', 'hmdia-login-registration' ), 'user_pass' );
        }
        $policy = HMDIA_Registration_Password_Policy::validate( $user->user_pass );
        if ( is_wp_error( $policy ) ) {
            return self::error( $policy->get_error_code(), $policy->get_error_message(), 'user_pass' );
        }
        foreach ( array( 'first_name', 'last_name', 'display_name' ) as $key ) {
            if ( strlen( $user->$key ) > 250 ) {
                return self::error( 'hmdia_user_create_name', __( 'Use no more than 250 characters for names.', 'hmdia-login-registration' ), $key );
            }
        }
        if ( '' === $user->display_name ) {
            $user->display_name = trim( $user->first_name . ' ' . $user->last_name );
            if ( '' === $user->display_name ) { $user->display_name = $user->user_login; }
        }
        $data = array();
        foreach ( $allowed as $key ) {
            // WordPress unslashes profile fields, but hashes new passwords first.
            $data[ $key ] = 'user_pass' === $key ? $user->$key : wp_slash( $user->$key );
        }
        // Do not run front-end registration approval, notification or login flows.
        $created = wp_insert_user( $data );
        if ( is_wp_error( $created ) ) { return $created; }
        clean_user_cache( $created );
        $fresh_user = get_user_by( 'id', $created );
        if ( ! ( $fresh_user instanceof WP_User ) ) {
            return self::error( 'hmdia_user_create_removed', __( 'WordPress did not retain the new account. Review the site’s user-management rules.', 'hmdia-login-registration' ) );
        }
        $access_changed = class_exists( 'HMDIA_Registration_Registration_Access' )
            && in_array( HMDIA_Registration_Registration_Access::status( $created ), array( 'pending', 'rejected' ), true );
        if ( 1 !== count( $fresh_user->roles ) || ! in_array( $user->role, $fresh_user->roles, true ) || $access_changed ) {
            return new WP_Error( 'hmdia_user_create_review', __( 'The account was created, but site rules changed its role or sign-in access. Close this popup to refresh All Users and review the account before trying again.', 'hmdia-login-registration' ), array( 'created' => true, 'user_id' => $created ) );
        }
        if ( '1' === $notification ) {
            try {
                $sent = HMDIA_Registration_Mailer::send_admin_created_user( $fresh_user );
            } catch ( Throwable $error ) {
                $sent = false;
            }
            if ( is_wp_error( $sent ) || true !== $sent ) {
                $reason = is_wp_error( $sent ) ? $sent->get_error_message() : __( 'Check your site’s mail settings before sending it again.', 'hmdia-login-registration' );
                $message = __( 'User created, but the account email could not be sent.', 'hmdia-login-registration' ) . ' ' . $reason . ' ' . __( 'Close this popup to refresh All Users. Do not create this account again.', 'hmdia-login-registration' );
                return new WP_Error( 'hmdia_user_create_notification_failed', $message, array( 'field' => 'send_user_notification', 'created' => true, 'user_id' => $created ) );
            }
        }
        return $created;
    }

    public static function render_modal() {
        $roles = self::roles();
        if ( ! self::can_create() || ! $roles ) { return; }
        $rules = HMDIA_Registration_Password_Policy::rules();
        ?>
        <template data-hmdia-user-create-template>
            <div class="hmdia-user-create" data-hmdia-user-create hidden aria-hidden="true">
                <div class="hmdia-user-create-backdrop" data-hmdia-user-create-close></div>
                <section class="hmdia-user-create-dialog" role="dialog" aria-modal="true" aria-labelledby="hmdia-user-create-title" tabindex="-1">
                    <header><h2 id="hmdia-user-create-title"><?php esc_html_e( 'Add new user', 'hmdia-login-registration' ); ?></h2><button type="button" class="hmdia-user-create-close" data-hmdia-user-create-close aria-label="<?php esc_attr_e( 'Close Add new user', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></header>
                    <form data-hmdia-user-create-form method="post" autocomplete="off">
                        <div class="hmdia-user-create-fields">
                            <p class="hmdia-user-create-description"><?php esc_html_e( 'Create a WordPress account. Existing sign-in and two-factor requirements still apply.', 'hmdia-login-registration' ); ?></p>
                            <div class="hmdia-user-create-grid">
                                <label for="hmdia-create-login"><span><?php esc_html_e( 'Username', 'hmdia-login-registration' ); ?> <b aria-hidden="true">*</b></span><input id="hmdia-create-login" name="user_login" type="text" maxlength="60" autocomplete="off" required></label>
                                <label for="hmdia-create-email"><span><?php esc_html_e( 'Email', 'hmdia-login-registration' ); ?> <b aria-hidden="true">*</b></span><input id="hmdia-create-email" name="user_email" type="email" maxlength="100" autocomplete="off" required></label>
                                <label for="hmdia-create-first"><span><?php esc_html_e( 'First name', 'hmdia-login-registration' ); ?></span><input id="hmdia-create-first" name="first_name" type="text" maxlength="250" autocomplete="off"></label>
                                <label for="hmdia-create-last"><span><?php esc_html_e( 'Last name', 'hmdia-login-registration' ); ?></span><input id="hmdia-create-last" name="last_name" type="text" maxlength="250" autocomplete="off"></label>
                                <label for="hmdia-create-display"><span><?php esc_html_e( 'Display name', 'hmdia-login-registration' ); ?></span><input id="hmdia-create-display" name="display_name" type="text" maxlength="250" autocomplete="off"></label>
                                <label for="hmdia-create-role"><span><?php esc_html_e( 'Role', 'hmdia-login-registration' ); ?></span><select id="hmdia-create-role" name="role" data-sav-user-role-select required><?php if ( ! isset( $roles['subscriber'] ) ) : ?><option value="" selected disabled><?php esc_html_e( 'Choose a role', 'hmdia-login-registration' ); ?></option><?php endif; ?><?php foreach ( $roles as $key => $role ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( 'subscriber', $key ); ?>><?php echo esc_html( translate_user_role( $role['name'] ) ); ?></option><?php endforeach; ?></select></label>
                            </div>
                            <label for="hmdia-create-website"><span><?php esc_html_e( 'Website', 'hmdia-login-registration' ); ?></span><input id="hmdia-create-website" name="user_url" type="url" maxlength="100" autocomplete="off" placeholder="https://"></label>
                            <label for="hmdia-create-password"><span><?php esc_html_e( 'Password', 'hmdia-login-registration' ); ?> <b aria-hidden="true">*</b></span><span class="hmdia-user-create-password"><input id="hmdia-create-password" name="user_pass" type="password" minlength="<?php echo esc_attr( absint( $rules['min_length'] ) ); ?>" maxlength="4096" autocomplete="new-password" required><button type="button" data-hmdia-user-create-reveal aria-label="<?php esc_attr_e( 'Show password', 'hmdia-login-registration' ); ?>" aria-pressed="false"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button></span></label>
                            <button type="button" class="button hmdia-user-create-generate" data-hmdia-user-create-generate><?php esc_html_e( 'Generate password', 'hmdia-login-registration' ); ?></button>
                            <div class="hmdia-user-create-notification">
                                <label for="hmdia-create-notification"><input id="hmdia-create-notification" name="send_user_notification" type="checkbox" value="1"><span><?php esc_html_e( 'Send User Notification', 'hmdia-login-registration' ); ?></span></label>
                                <?php HMDIA_Registration_Settings::render_info_help( 'hmdia_create_notification', __( 'Send User Notification', 'hmdia-login-registration' ), array( __( 'Send the new user an email about their account', 'hmdia-login-registration' ) ), true ); ?>
                            </div>
                            <p class="hmdia-user-create-message" data-hmdia-user-create-message role="status" tabindex="-1" aria-live="polite" hidden></p>
                        </div>
                        <footer><button type="button" class="button" data-hmdia-user-create-close><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button><button type="submit" class="button button-primary" data-hmdia-user-create-submit><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span><?php esc_html_e( 'Add new user', 'hmdia-login-registration' ); ?></span></button></footer>
                    </form>
                </section>
            </div>
        </template>
        <?php
    }
}
