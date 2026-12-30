<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Decide which roles can open wp-admin. The saved setting lists the roles kept out. */
final class HMDIA_Registration_Dashboard_Roles {
    const OPTION = 'hmdia_registration_dashboard_roles';
    const ACTION = 'hmdia_registration_dashboard_roles';

    const STAFF_CAPABILITIES = array(
        'edit_posts',
        'edit_pages',
        'edit_others_posts',
        'publish_posts',
        'upload_files',
        'moderate_comments',
        'manage_categories',
        'list_users',
        'create_users',
        'edit_users',
        'edit_theme_options',
        'activate_plugins',
        'manage_options',
        'manage_woocommerce',
        'view_admin_dashboard',
        'view_woocommerce_reports',
        'edit_products',
        'edit_shop_orders',
    );

    public static function bootstrap() {
        add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
        add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save_choice' ) );
    }

    /** Role names by key, without Administrator. */
    public static function roles() {
        $roles  = wp_roles();
        $labels = array();
        foreach ( $roles ? $roles->roles : array() as $key => $role ) {
            $key = sanitize_key( $key );
            if ( '' !== $key && 'administrator' !== $key ) {
                $labels[ $key ] = translate_user_role( $role['name'] ?? $key );
            }
        }
        return $labels;
    }

    /** Group a role as staff, member (can only read) or unknown. */
    public static function type( $key ) {
        if ( in_array( $key, array( 'subscriber', 'customer' ), true ) ) {
            return 'member';
        }
        $role = get_role( $key );
        $capabilities = $role ? array_keys( array_filter( (array) $role->capabilities ) ) : array();
        if ( array_intersect( self::STAFF_CAPABILITIES, $capabilities ) ) {
            return 'staff';
        }
        return array_diff( $capabilities, array( 'read', 'level_0', $key ) ) ? 'unknown' : 'member';
    }

    public static function default_restricted() {
        return array_values( array_filter( array_keys( self::roles() ), static function ( $key ) {
            return 'staff' !== self::type( $key );
        } ) );
    }

    private static function state() {
        $state = get_option( self::OPTION, array() );
        return is_array( $state ) ? $state : array();
    }

    /** Remember the current roles, so roles added later can be recognized. */
    public static function remember_roles( $reviewed ) {
        update_option( self::OPTION, array( 'known' => array_keys( self::roles() ), 'reviewed' => (bool) $reviewed ) );
    }

    private static function saved_restricted() {
        $saved = HMDIA_Registration_Settings::get( 'hide_admin_bar_roles' );
        return is_array( $saved ) ? array_map( 'sanitize_key', array_filter( $saved, 'is_scalar' ) ) : array();
    }

    /** Roles added after the list was saved. An empty list keeps the dashboard open to everyone. */
    private static function new_roles() {
        $state = self::state();
        if ( ! isset( $state['known'] ) || ! is_array( $state['known'] ) || ! self::saved_restricted() ) {
            return array();
        }
        return array_values( array_diff( array_keys( self::roles() ), $state['known'] ) );
    }

    public static function restricted() {
        return array_values( array_intersect( array_keys( self::roles() ), array_merge( self::saved_restricted(), self::new_roles() ) ) );
    }

    public static function allowed() {
        return array_values( array_diff( array_keys( self::roles() ), self::restricted() ) );
    }

    public static function user_is_restricted( WP_User $user ) {
        $roles = array_intersect( array_map( 'sanitize_key', (array) $user->roles ), array_keys( self::roles() ) );
        if ( ! $roles ) {
            return false;
        }
        // Until the list is reviewed, sites updated from the old list keep its rule for users with several roles.
        if ( empty( self::state()['reviewed'] ) && array_intersect( $roles, self::saved_restricted() ) ) {
            return true;
        }
        return ! array_diff( $roles, self::restricted() );
    }

    /** Convert the selected roles from a settings form into the saved list. */
    public static function restricted_from_input( $selected ) {
        $roles    = array_keys( self::roles() );
        $selected = is_array( $selected ) ? array_intersect( $roles, array_map( 'sanitize_key', array_filter( $selected, 'is_scalar' ) ) ) : array();
        return array_values( array_diff( $roles, $selected ) );
    }

    /** Update the known roles after the settings page saved a changed list. */
    public static function list_saved( $before, $after ) {
        $state = self::state();
        $known = isset( $state['known'] ) && is_array( $state['known'] ) ? $state['known'] : array_keys( self::roles() );
        sort( $before );
        sort( $after );
        update_option(
            self::OPTION,
            array(
                'known'    => array_values( array_unique( array_merge( $known, array_diff( array_keys( self::roles() ), $after ) ) ) ),
                'reviewed' => ! empty( $state['reviewed'] ) || $before !== $after,
            )
        );
    }

    private static function names( $keys ) {
        return implode( ', ', array_intersect_key( self::roles(), array_flip( $keys ) ) );
    }

    /** Staff roles kept out by the list of an earlier version, or roles added since. */
    private static function pending_question() {
        $new = array_values( array_filter( self::new_roles(), static function ( $key ) {
            return 'member' !== self::type( $key );
        } ) );
        if ( $new ) {
            return array( 'type' => 'new', 'roles' => $new );
        }
        $state = self::state();
        if ( ! isset( $state['known'] ) || ! empty( $state['reviewed'] ) ) {
            return array();
        }
        $staff = array_values( array_filter( self::restricted(), static function ( $key ) {
            return 'staff' === self::type( $key );
        } ) );
        // Sites without staff accounts have nothing to decide yet.
        if ( ! $staff || ! get_users( array( 'role__in' => $staff, 'number' => 1, 'fields' => 'ID' ) ) ) {
            return array();
        }
        return array( 'type' => 'staff', 'roles' => $staff );
    }

    public static function render_notice() {
        $screen = get_current_screen();
        if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'users', 'toplevel_page_hmdia-registration-settings' ), true ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $question = self::pending_question();
        if ( ! $question ) {
            return;
        }
        $names = self::names( $question['roles'] );
        $is_new = 'new' === $question['type'];
        ?>
        <div class="notice notice-warning hmdia-registration-admin-notice" data-hmdia-dashboard-roles-notice>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
                <?php wp_nonce_field( self::ACTION ); ?>
                <p><strong><?php echo $is_new ? esc_html__( 'New user role found', 'hmdia-login-registration' ) : esc_html__( 'Some of your staff cannot open the WordPress dashboard', 'hmdia-login-registration' ); ?></strong></p>
                <p><?php
                echo esc_html(
                    $is_new
                        /* translators: %s: user role names. */
                        ? sprintf( __( 'Users with this role cannot open the WordPress dashboard until you allow it: %s.', 'hmdia-login-registration' ), $names )
                        /* translators: %s: user role names. */
                        : sprintf( __( 'HMDIA Login & Registration sends users with these roles to your website: %s. Do you want to let them in?', 'hmdia-login-registration' ), $names )
                );
                ?></p>
                <p>
                    <button type="submit" class="button button-primary" name="hmdia_choice" value="allow"><?php echo $is_new ? esc_html__( 'Allow dashboard', 'hmdia-login-registration' ) : esc_html__( 'Let staff in', 'hmdia-login-registration' ); ?></button>
                    <button type="submit" class="button" name="hmdia_choice" value="keep"><?php echo $is_new ? esc_html__( 'Keep out', 'hmdia-login-registration' ) : esc_html__( 'Keep it as it is', 'hmdia-login-registration' ); ?></button>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=hmdia-registration-settings&general_section=access#general' ) ); ?>"><?php esc_html_e( 'Choose roles', 'hmdia-login-registration' ); ?></a>
                </p>
            </form>
        </div>
        <?php
    }

    public static function save_choice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to change these settings.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        if ( ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), self::ACTION ) ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        $question = self::pending_question();
        if ( $question ) {
            $restricted = self::restricted();
            if ( 'allow' === HMDIA_Registration_Security::post_scalar( 'hmdia_choice', 10 ) ) {
                $restricted = array_values( array_diff( $restricted, $question['roles'] ) );
            }
            $settings = get_option( 'hmdia_registration_settings', array() );
            $settings = is_array( $settings ) ? $settings : array();
            $settings['hide_admin_bar_roles'] = $restricted;
            update_option( 'hmdia_registration_settings', $settings );
            HMDIA_Registration_Settings::clear_cache();
            self::remember_roles( 'staff' === $question['type'] || ! empty( self::state()['reviewed'] ) );
        }
        wp_safe_redirect( wp_get_referer() ?: admin_url() );
        exit;
    }
}
