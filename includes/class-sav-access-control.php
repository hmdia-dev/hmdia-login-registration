<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Server-side front-end page access rules.
 *
 * Account pages are always private to signed-in users. Administrators may also
 * select other published pages and optionally limit those pages by user role.
 * The guard runs during template_redirect, before a theme or page builder can
 * render protected content.
 */
final class HMDIA_Registration_Access_Control {
    const ACCOUNT_SHORTCODES = array(
        'hmdia_registration_account',
        'hmdia_registration_account_profile',
        'hmdia_registration_account_password',
        'hmdia_registration_account_security',
        'hmdia_registration_account_sessions',
    );

    const PUBLIC_AUTH_SHORTCODES = array(
        'hmdia_registration_login',
        'hmdia_registration_register',
        'hmdia_registration_reset_password',
        'hmdia_registration_auth',
    );

    public function __construct() {
        // Pro's mandatory 2FA-enrollment guard uses priority 0. Access Control
        // follows it and still runs before the historical Account redirect at 2.
        add_action( 'template_redirect', array( $this, 'enforce_frontend_access' ), 1 );
        add_filter( 'rest_request_before_callbacks', array( $this, 'authorize_rest_item' ), 10, 3 );
        add_filter( 'rest_page_query', array( $this, 'filter_collection_args' ) );
        add_filter( 'rest_post_search_query', array( $this, 'filter_collection_args' ) );
        add_filter( 'rest_comment_query', array( $this, 'filter_comment_collection_args' ), 10, 2 );
        add_filter( 'comments_open', array( $this, 'filter_comments_open' ), 99, 2 );
        add_action( 'pre_get_comments', array( $this, 'filter_native_comments' ) );
        add_filter( 'comment_feed_where', array( $this, 'filter_comment_feed' ) );
        add_action( 'pre_get_posts', array( $this, 'filter_public_queries' ) );
        add_filter( 'the_posts', array( $this, 'filter_collection_results' ), 10, 2 );
        add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filter_sitemap_args' ), 10, 2 );
        add_filter( 'oembed_response_data', array( $this, 'filter_embed' ), 10, 2 );
        add_filter( 'the_content', array( $this, 'filter_public_content' ), 5 );
        add_filter( 'get_the_excerpt', array( $this, 'filter_excerpt' ), 5, 2 );
    }

    public function authorize_rest_item( $response, $handler, $request ) {
        $callback = $handler['callback'] ?? null;
        if ( is_wp_error( $response ) || ! is_array( $callback ) || ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ) {
            return $response;
        }

        $controller = $callback[0] ?? null;
        $action = $callback[1] ?? '';
        if ( $controller instanceof WP_REST_Comments_Controller && 'get_item' === $action && ! self::is_comment_moderation_request( $request ) ) {
            $comment = get_comment( (int) $request->get_param( 'id' ) );
            if ( $comment instanceof WP_Comment && ! self::can_read_page( $comment->comment_post_ID ) ) {
                return new WP_Error( 'rest_comment_invalid_id', __( 'Invalid comment ID.', 'hmdia-login-registration' ), array( 'status' => 404 ) );
            }
        }

        // Use the matched controller's effective object parameter.
        $read_item = $controller instanceof WP_REST_Posts_Controller && 'get_item' === $action;
        $read_revision = $controller instanceof WP_REST_Revisions_Controller && in_array( $action, array( 'get_item', 'get_items' ), true );
        if ( $read_item || $read_revision ) {
            $page_id = (int) $request->get_param( $read_revision ? 'parent' : 'id' );
            if ( $page_id > 0 && ! self::can_read_page( $page_id ) ) {
                return new WP_Error( 'rest_post_invalid_id', __( 'Invalid page ID.', 'hmdia-login-registration' ), array( 'status' => 404 ) );
            }
        }
        return $response;
    }

    private static function can_read_page( $page ) {
        $context = self::protected_page_context( $page );
        return '' === $context || self::user_can_access_context( $context );
    }

    public function filter_comments_open( $open, $post_id ) {
        return $open && self::can_read_page( $post_id );
    }

    private static function excluded_page_ids() {
        $settings = (array) HMDIA_Registration_Settings::get();
        $ids = isset( $settings['protected_page_ids'] ) ? (array) $settings['protected_page_ids'] : array();
        $ids[] = self::settings_page_id( $settings, 'account_page_id' );
        $excluded = array();
        foreach ( $ids as $id ) {
            if ( ! is_scalar( $id ) ) {
                continue;
            }
            foreach ( HMDIA_Registration_Multilingual::linked_page_ids( $id ) as $linked_id ) {
                if ( ! self::can_read_page( $linked_id ) ) {
                    $excluded[] = $linked_id;
                }
            }
        }
        return array_values( array_unique( $excluded ) );
    }

    private static function is_comment_moderation_request( $request ) {
        return $request instanceof WP_REST_Request && 'edit' === $request->get_param( 'context' ) && current_user_can( 'moderate_comments' );
    }

    private static function excluded_comment_page_ids() {
        $excluded = self::excluded_page_ids();
        if ( is_user_logged_in() ) {
            return $excluded;
        }

        global $wpdb;
        static $account_candidates = array();
        $cache_key = get_current_blog_id() . '|' . wp_cache_get_last_changed( 'comment' ) . '|' . wp_cache_get_last_changed( 'posts' );
        if ( ! isset( $account_candidates[ $cache_key ] ) ) {
            // Include older Account pages without an assigned ID. Narrow the
            // query to pages with a marker or possible shortcode and comments.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no indexed query API for this parent set. Reuse the candidates in this request.
            $pages = $wpdb->get_results( $wpdb->prepare(
                'SELECT p.ID, p.post_type, p.post_content FROM %i p
                 WHERE p.post_type = %s AND EXISTS (SELECT 1 FROM %i c WHERE c.comment_post_ID = p.ID)
                 AND (p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE %s OR EXISTS (
                      SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = %s))',
                $wpdb->posts,
                'page',
                $wpdb->comments,
                '%' . $wpdb->esc_like( '[hmdia_registration_account' ) . '%',
                '%' . $wpdb->esc_like( '[hmdia_account' ) . '%',
                '%' . $wpdb->esc_like( '[sav_account' ) . '%',
                $wpdb->postmeta,
                '_hmdia_registration_default_auth_page',
                'account'
            ) );
            $account_candidates[ $cache_key ] = array_map( static function ( $page ) { return new WP_Post( $page ); }, (array) $pages );
            update_meta_cache( 'post', wp_list_pluck( $account_candidates[ $cache_key ], 'ID' ) );
        }

        foreach ( $account_candidates[ $cache_key ] as $page ) {
            if ( ! self::can_read_page( $page ) ) {
                $excluded[] = (int) $page->ID;
            }
        }
        return array_values( array_unique( $excluded ) );
    }

    public function filter_comment_collection_args( $args, $request = null ) {
        if ( self::is_comment_moderation_request( $request ) ) {
            return $args;
        }
        $excluded = self::excluded_comment_page_ids();
        if ( $excluded ) {
            $args['post__not_in'] = array_values( array_unique( array_merge( wp_parse_id_list( $args['post__not_in'] ?? array() ), $excluded ) ) );
        }
        return $args;
    }

    public function filter_native_comments( WP_Comment_Query $query ) {
        if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'wp_is_rest_endpoint' ) && wp_is_rest_endpoint() ) ) {
            return;
        }
        $query->query_vars = $this->filter_comment_collection_args( $query->query_vars );
    }

    public function filter_comment_feed( $where ) {
        global $wpdb;
        $excluded = self::excluded_comment_page_ids();
        if ( $excluded ) {
            $where .= " AND {$wpdb->comments}.comment_post_ID NOT IN (" . implode( ',', array_map( 'absint', $excluded ) ) . ')';
        }
        return $where;
    }

    public function filter_collection_args( $args ) {
        $excluded = self::excluded_page_ids();
        $args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), $excluded ) ) );
        if ( ! empty( $args['post__in'] ) ) {
            // WP_Query prioritizes post__in over post__not_in.
            $args['post__in'] = array_values( array_diff( (array) $args['post__in'], $excluded ) ) ?: array( 0 );
        }
        $args['hmdia_filter_restricted_pages'] = true;
        return $args;
    }

    public function filter_public_queries( $query ) {
        if ( ! is_admin() && ( $query->is_search() || $query->is_feed() || $query->is_embed() ) ) {
            $args = $this->filter_collection_args( $query->query_vars );
            foreach ( array( 'post__not_in', 'post__in', 'hmdia_filter_restricted_pages' ) as $key ) {
                if ( isset( $args[ $key ] ) ) {
                    $query->set( $key, $args[ $key ] );
                }
            }
        }
    }

    public function filter_collection_results( $posts, $query ) {
        if ( ! $query->get( 'hmdia_filter_restricted_pages' ) ) {
            return $posts;
        }
        // Check older Account pages identified by their marker or shortcode
        // even when their ID is not assigned in the current settings.
        return array_values( array_filter( $posts, array( __CLASS__, 'can_read_page' ) ) );
    }

    public function filter_sitemap_args( $args, $post_type ) {
        return 'page' === $post_type ? $this->filter_collection_args( $args ) : $args;
    }

    public function filter_embed( $data, $post ) {
        return self::can_read_page( $post ) ? $data : false;
    }

    public function filter_public_content( $content ) {
        return ! is_admin() && ! self::can_read_page( get_post() ) ? '' : $content;
    }

    public function filter_excerpt( $excerpt, $post ) {
        return ! is_admin() && ! self::can_read_page( $post ) ? '' : $excerpt;
    }

    private static function settings_page_id( $settings, $key ) {
        return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? absint( $settings[ $key ] ) : 0;
    }

    /**
     * Keep the active WordPress login destination public to avoid a redirect loop.
     */
    private static function is_wordpress_login_page( WP_Post $page, $settings ) {
        if ( empty( $settings['redirect_wordpress_auth_to_hmdia'] ) ) {
            return false;
        }
        $target = HMDIA_Registration_Settings::sanitize_wordpress_login_redirect_target( $settings['wordpress_login_redirect_target'] ?? '' );
        $page_id = absint( $page->ID );
        $matches = 'home' === $target
            ? 'page' === get_option( 'show_on_front' ) && $page_id === absint( get_option( 'page_on_front' ) )
            : 'page:' . $page_id === $target;
        if ( ! $matches ) {
            return false;
        }

        $status = HMDIA_Registration_Settings::wordpress_login_redirect_destination_status( $settings );
        return $status['ready'] && $page_id === $status['page_id'];
    }

    private static function post_has_any_shortcode( WP_Post $post, $shortcodes ) {
        $content = HMDIA_Registration_Compatibility::rewrite_legacy_shortcodes( (string) $post->post_content );
        foreach ( (array) $shortcodes as $shortcode ) {
            if ( HMDIA_Registration_Compatibility::has_shortcode( $content, $shortcode ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Authentication entry pages must remain public even if their ID was once
     * saved in the additional protected-pages list.
     */
    public static function is_public_auth_page( $page, $settings = null ) {
        $page = $page instanceof WP_Post ? $page : get_post( absint( $page ) );
        if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
            return false;
        }

        $settings = is_array( $settings ) ? $settings : (array) HMDIA_Registration_Settings::get();
        $public_ids = array(
            self::settings_page_id( $settings, 'login_page_id' ),
            self::settings_page_id( $settings, 'registration_page_id' ),
            self::settings_page_id( $settings, 'password_reset_page_id' ),
        );
        foreach ( $public_ids as $id ) {
            if ( in_array( absint( $page->ID ), HMDIA_Registration_Multilingual::linked_page_ids( $id ), true ) ) {
                return true;
            }
        }

        $page_type = sanitize_key( (string) get_post_meta( $page->ID, '_hmdia_registration_default_auth_page', true ) );
        if ( in_array( $page_type, array( 'login', 'registration', 'password_reset' ), true ) ) {
            return true;
        }

        return self::post_has_any_shortcode( $page, self::PUBLIC_AUTH_SHORTCODES ) || self::is_wordpress_login_page( $page, $settings );
    }

    /**
     * Recognize both the assigned Account page and standalone Account-section
     * shortcodes. This keeps automatic protection working with page builders.
     */
    public static function is_account_page( $page, $settings = null ) {
        $page = $page instanceof WP_Post ? $page : get_post( absint( $page ) );
        if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
            return false;
        }

        $settings        = is_array( $settings ) ? $settings : (array) HMDIA_Registration_Settings::get();
        $account_page_id = self::settings_page_id( $settings, 'account_page_id' );
        if ( $account_page_id && in_array( absint( $page->ID ), HMDIA_Registration_Multilingual::linked_page_ids( $account_page_id ), true ) ) {
            return true;
        }
        if ( 'account' === sanitize_key( (string) get_post_meta( $page->ID, '_hmdia_registration_default_auth_page', true ) ) ) {
            return true;
        }
        return self::post_has_any_shortcode( $page, self::ACCOUNT_SHORTCODES );
    }

    /**
     * Return account, additional, or an empty string for an unprotected page.
     */
    public static function protected_page_context( $page, $settings = null ) {
        $page = $page instanceof WP_Post ? $page : get_post( absint( $page ) );
        if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type ) {
            return '';
        }
        $settings = is_array( $settings ) ? $settings : (array) HMDIA_Registration_Settings::get();

        // Account protection is absolute. A page cannot safely be both the
        // private Account area and a public authentication entry point.
        if ( self::is_account_page( $page, $settings ) ) {
            return 'account';
        }
        if ( self::is_public_auth_page( $page, $settings ) ) {
            return '';
        }

        $protected_ids = array();
        if ( isset( $settings['protected_page_ids'] ) && is_array( $settings['protected_page_ids'] ) ) {
            foreach ( $settings['protected_page_ids'] as $protected_id ) {
                if ( is_scalar( $protected_id ) ) {
                    $protected_ids = array_merge( $protected_ids, HMDIA_Registration_Multilingual::linked_page_ids( $protected_id ) );
                }
            }
            $protected_ids = array_values( array_unique( $protected_ids ) );
        }
        return in_array( absint( $page->ID ), $protected_ids, true ) ? 'additional' : '';
    }

    private static function protected_administrator( WP_User $user ) {
        $roles = array_map( 'sanitize_key', (array) $user->roles );
        return in_array( 'administrator', $roles, true )
            || user_can( $user, 'manage_options' )
            || ( function_exists( 'is_super_admin' ) && is_super_admin( $user->ID ) );
    }

    private static function user_can_access_context( $context, $settings = null, $user = null ) {
        if ( ! is_user_logged_in() ) {
            return false;
        }
        $user = $user instanceof WP_User ? $user : wp_get_current_user();
        if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
            return false;
        }

        // Account pages belong to every signed-in user. Role limits apply only
        // to pages explicitly selected in the Additional protected pages field.
        if ( 'account' === $context ) {
            return true;
        }
        $factor = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        if ( is_callable( array( $factor, 'user_must_enroll' ) ) && $factor::user_must_enroll( $user ) ) {
            return false;
        }
        if ( self::protected_administrator( $user ) ) {
            return true;
        }

        $settings = is_array( $settings ) ? $settings : (array) HMDIA_Registration_Settings::get();
        $mode     = isset( $settings['protected_page_access_mode'] ) ? sanitize_key( $settings['protected_page_access_mode'] ) : 'logged_in';
        if ( 'roles' !== $mode ) {
            return true;
        }

        $allowed_roles = array();
        if ( isset( $settings['protected_page_roles'] ) && is_array( $settings['protected_page_roles'] ) ) {
            foreach ( $settings['protected_page_roles'] as $allowed_role ) {
                if ( is_scalar( $allowed_role ) ) {
                    $allowed_roles[] = sanitize_key( $allowed_role );
                }
            }
        }
        $user_roles = array_map( 'sanitize_key', (array) $user->roles );
        return ! empty( array_intersect( $user_roles, $allowed_roles ) );
    }

    /**
     * Let all authentication methods (including Pro 2FA) preserve an Access
     * Control destination ahead of the general After sign-in redirect.
     */
    public static function should_preserve_requested_url( $url ) {
        if ( ! HMDIA_Registration_Settings::get( 'protected_page_return_after_login' ) ) {
            return false;
        }
        $url = wp_validate_redirect( (string) $url, '' );
        if ( ! $url ) {
            return false;
        }
        $page_id = url_to_postid( $url );
        if ( ! $page_id
            && 'page' === get_option( 'show_on_front' )
            && untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ) ) {
            $page_id = absint( get_option( 'page_on_front' ) );
        }
        if ( ! $page_id ) {
            return false;
        }
        $context = self::protected_page_context( $page_id );
        return $context && self::user_can_access_context( $context );
    }

    private function current_page_url( $page_id ) {
        $fallback = get_permalink( $page_id );
        $fallback = $fallback ? $fallback : home_url( '/' );
        if ( empty( $_SERVER['REQUEST_URI'] ) ) {
            return $fallback;
        }
        $request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
        $candidate   = $request_uri ? home_url( $request_uri ) : $fallback;
        return wp_validate_redirect( $candidate, $fallback );
    }

    private function published_hmdia_login_url() {
        $login_page_id = absint( HMDIA_Registration_Settings::get( 'login_page_id' ) );
        if ( $login_page_id
            && 'page' === get_post_type( $login_page_id )
            && 'publish' === get_post_status( $login_page_id )
            && ! self::is_account_page( $login_page_id ) ) {
            $localized = HMDIA_Registration_Multilingual::page_id( $login_page_id );
            if ( self::is_account_page( $localized ) ) {
                $localized = $login_page_id;
            }
            return HMDIA_Registration_Multilingual::localized_url( get_permalink( $localized ) );
        }

        $found = HMDIA_Registration_Compatibility::get_posts(
            array(
                'post_type'      => 'page',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_key'       => '_hmdia_registration_default_auth_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'     => 'login', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'no_found_rows'  => true,
            )
        );
        if ( $found && ! self::is_account_page( absint( $found[0] ) ) ) {
            $localized = HMDIA_Registration_Multilingual::page_id( $found[0] );
            return HMDIA_Registration_Multilingual::localized_url( get_permalink( self::is_account_page( $localized ) ? absint( $found[0] ) : $localized ) );
        }

        // Support manually created HMDIA login/auth pages without scanning an
        // unbounded page collection during every blocked request.
        $pages = HMDIA_Registration_Compatibility::get_posts(
            array(
                'post_type'      => 'page',
                'post_status'    => 'publish',
                'posts_per_page' => 100,
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            )
        );
        foreach ( $pages as $page ) {
            if ( $page instanceof WP_Post
                && ! self::is_account_page( $page )
                && self::post_has_any_shortcode( $page, array( 'hmdia_registration_login', 'hmdia_registration_auth' ) ) ) {
                $localized = HMDIA_Registration_Multilingual::page_id( $page->ID );
                return HMDIA_Registration_Multilingual::localized_url( get_permalink( self::is_account_page( $localized ) ? $page : $localized ) );
            }
        }
        return '';
    }

    private function login_url( $return_url = '' ) {
        $login_url = $this->published_hmdia_login_url();
        if ( ! $login_url && HMDIA_Registration_Settings::wordpress_auth_redirects_enabled() ) {
            $login_url = HMDIA_Registration_Settings::wordpress_login_redirect_url();
        }
        if ( $login_url ) {
            return $return_url ? add_query_arg( 'redirect_to', $return_url, $login_url ) : $login_url;
        }
        return wp_login_url( $return_url );
    }

    private function deny_with_message( $signed_in, $return_url ) {
        $message = trim( (string) HMDIA_Registration_Settings::get( 'protected_page_message' ) );
        if ( '' === $message ) {
            $message = __( 'You do not have permission to access this page.', 'hmdia-login-registration' );
        }
        $body = '<p>' . esc_html( $message ) . '</p>';
        if ( ! $signed_in ) {
            $login_return = HMDIA_Registration_Settings::get( 'protected_page_return_after_login' ) ? $return_url : '';
            $body .= '<p><a href="' . esc_url( $this->login_url( $login_return ) ) . '">' . esc_html__( 'Sign in', 'hmdia-login-registration' ) . '</a></p>';
        }
        wp_die(
            wp_kses_post( $body ),
            esc_html__( 'Access denied', 'hmdia-login-registration' ),
            array( 'response' => 403 )
        );
    }

    public function enforce_frontend_access() {
        if ( is_admin()
            || ( function_exists( 'hmdia_registration_emergency_recovery_mode' ) && hmdia_registration_emergency_recovery_mode() )
            || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
            || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
            || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
            || ( defined( 'WP_CLI' ) && WP_CLI )
            || ! is_page() ) {
            return;
        }

        $page_id = absint( get_queried_object_id() );
        $context = self::protected_page_context( $page_id );
        if ( ! $context ) {
            return;
        }
        if ( self::user_can_access_context( $context ) ) {
            nocache_headers();
            return;
        }

        $signed_in  = is_user_logged_in();
        $return_url = $this->current_page_url( $page_id );
        $action     = sanitize_key( (string) HMDIA_Registration_Settings::get( 'protected_page_unauthorized_action' ) );
        nocache_headers();

        // Sending an already signed-in but unauthorized user back to the login
        // page can create a loop, so role denials always render a real 403.
        if ( ! $signed_in && 'redirect' === $action ) {
            wp_safe_redirect( $this->login_url( HMDIA_Registration_Settings::get( 'protected_page_return_after_login' ) ? $return_url : '' ), 302, 'HMDIA' );
            exit;
        }

        $this->deny_with_message( $signed_in, $return_url );
    }
}
