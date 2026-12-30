<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Target full-page caching without changing authentication or cache settings. */
class HMDIA_Registration_Cache_Compatibility {
    private static $bootstrapped = false;
    private static $skip_page_cache = false;
    const PROTECTED_CHECK = 'hmdia_registration_protected_page_check';
    const LATER_PURGE = 'hmdia_registration_later_page_purge';

    public static function bootstrap() {
        if ( self::$bootstrapped ) {
            return;
        }
        self::$bootstrapped = true;
        add_action( 'init', array( __CLASS__, 'protect_early_request' ), -100 );
        add_action( 'template_redirect', array( __CLASS__, 'protect_request' ), -100 );
        add_action( 'login_init', array( __CLASS__, 'mark_no_cache' ), -100 );
        add_filter( 'rocket_cache_reject_uri', array( __CLASS__, 'rocket_excluded_urls' ) );
        add_filter( 'swcfpc_cache_bypass', array( __CLASS__, 'bypass_page_cache' ) );
        add_filter( 'wpfc_buffer_callback_filter', array( __CLASS__, 'filter_cache_write' ), 99, 2 );
        add_action( 'update_option_hmdia_registration_settings', array( __CLASS__, 'pages_changed' ), 10, 2 );
        add_action( 'add_option_hmdia_registration_settings', array( __CLASS__, 'pages_added' ), 10, 2 );
        add_action( 'admin_init', array( __CLASS__, 'refresh_existing_pages' ) );
    }

    private static function settings() {
        $settings = (array) HMDIA_Registration_Settings::get();
        if ( empty( $settings['redirect_wordpress_auth_to_hmdia'] ) || ! HMDIA_Registration_Settings::get( 'redirect_wordpress_auth_to_hmdia' ) ) {
            $settings['wordpress_login_redirect_target'] = '';
        }
        return $settings;
    }

    /** Never expose a verification URL, a token, or a foreign redirect target. */
    private static function safe_page_url( $page_id ) {
        $post = get_post( absint( $page_id ) );
        if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
            return '';
        }
        $url  = get_permalink( $post );
        $home = wp_parse_url( home_url( '/' ) );
        $part = is_string( $url ) ? wp_parse_url( $url ) : false;
        if ( ! is_array( $part ) || ! is_array( $home ) || empty( $part['host'] ) || empty( $home['host'] ) || strtolower( $part['host'] ) !== strtolower( $home['host'] ) || ! in_array( strtolower( isset( $part['scheme'] ) ? $part['scheme'] : '' ), array( 'http', 'https' ), true ) || ( isset( $part['port'] ) ? (int) $part['port'] : 0 ) !== ( isset( $home['port'] ) ? (int) $home['port'] : 0 ) || isset( $part['user'] ) || isset( $part['pass'] ) ) {
            return '';
        }
        return esc_url_raw( $url );
    }

    /** Configured pages only; no database content scan is performed on visits. */
    public static function configured_pages() {
        return self::pages_for_settings( self::settings() );
    }

    private static function pages_for_settings( $settings ) {
        $definitions = array(
            'login_page_id'          => array( 'login', __( 'Login', 'hmdia-login-registration' ) ),
            'registration_page_id'   => array( 'registration', __( 'Registration', 'hmdia-login-registration' ) ),
            'password_reset_page_id' => array( 'password_reset', __( 'Password reset', 'hmdia-login-registration' ) ),
            'account_page_id'        => array( 'account', __( 'Account', 'hmdia-login-registration' ) ),
        );
        $pages = array();
        foreach ( $definitions as $key => $definition ) {
            $id = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? absint( $settings[ $key ] ) : 0;
            $url = $id ? self::safe_page_url( $id ) : '';
            if ( $url ) {
                $pages[] = array( 'id' => $id, 'role' => $definition[0], 'label' => $definition[1], 'url' => $url );
            }
        }
        $target = isset( $settings['wordpress_login_redirect_target'] ) && is_scalar( $settings['wordpress_login_redirect_target'] ) ? HMDIA_Registration_Settings::sanitize_wordpress_login_redirect_target( $settings['wordpress_login_redirect_target'] ) : '';
        $target_id = 'home' === $target && 'page' === get_option( 'show_on_front' ) ? absint( get_option( 'page_on_front' ) ) : ( 0 === strpos( $target, 'page:' ) ? absint( substr( $target, 5 ) ) : 0 );
        if ( $target_id && self::safe_page_url( $target_id ) ) {
            $pages[] = array( 'id' => $target_id, 'role' => 'login_redirect', 'label' => __( 'WordPress login destination', 'hmdia-login-registration' ), 'url' => self::safe_page_url( $target_id ) );
        } elseif ( 'home' === $target && 'page' !== get_option( 'show_on_front' ) ) {
            $pages[] = array( 'id' => 0, 'role' => 'login_redirect', 'label' => __( 'WordPress login destination', 'hmdia-login-registration' ), 'url' => esc_url_raw( home_url( '/' ) ) );
        }
        foreach ( isset( $settings['protected_page_ids'] ) && is_array( $settings['protected_page_ids'] ) ? $settings['protected_page_ids'] : array() as $id ) {
            $id = is_scalar( $id ) ? absint( $id ) : 0;
            $url = $id ? self::safe_page_url( $id ) : '';
            if ( $url ) {
                $pages[] = array( 'id' => $id, 'role' => 'protected', 'label' => __( 'Protected page', 'hmdia-login-registration' ), 'url' => $url );
            }
        }
        return $pages;
    }

    public static function configured_urls() {
        return array_values( array_unique( wp_list_pluck( self::configured_pages(), 'url' ) ) );
    }

    /** These flags only select a cache policy; they never establish identity. */
    private static function has_sensitive_marker() {
        $keys = array(
            'hmdia_registration_verify', 'sav_registration_verify',
            'hmdia_registration_login_verify', 'sav_login_verify',
            'hmdia_registration_reset', 'sav_reset',
            'hmdia_registration_2fa_flow', 'sav_2fa_flow', 'hmdia_registration_native_2fa_flow', 'sav_native_2fa_flow',
            'hmdia_registration_email_change', 'sav_email_change',
            'sav_temp_access_start',
        );
        foreach ( $keys as $key ) {
            // Read-only cache selection. Token values are neither inspected nor retained.
            if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) && '' !== (string) $_GET[ $key ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                return true;
            }
        }
        return isset( $_POST['sav_temp_access_token'] ) && is_scalar( $_POST['sav_temp_access_token'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    private static function is_owned_endpoint() {
        global $pagenow;
        if ( ! wp_doing_ajax() && ! in_array( $pagenow, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
            return false;
        }
        // This is cache policy, not permission to execute the selected callback.
        $value = isset( $_POST['action'] ) ? $_POST['action'] : ( isset( $_GET['action'] ) ? $_GET['action'] : '' ); // phpcs:ignore WordPress.Security.NonceVerification
        if ( ! is_scalar( $value ) ) {
            return false;
        }
        $action = sanitize_key( wp_unslash( (string) $value ) );
        $actions = array(
            'hmdia_registration_register_start', 'hmdia_registration_login_start',
            'hmdia_registration_verify_code', 'hmdia_registration_verify_status',
            'hmdia_registration_resend_code', 'hmdia_registration_resend_link', 'hmdia_registration_reset_request',
            'hmdia_registration_admin_resend',
            'hmdia_registration_reset_submit', 'hmdia_registration_account_profile_update',
            'hmdia_registration_account_password_change', 'hmdia_registration_account_logout_others',
            'sav_2fa_verify', 'sav_2fa_select_method', 'sav_2fa_sms_resend',
            'sav_passkey_auth_options', 'sav_passkey_auth_finish',
            'sav_passkey_register_options', 'sav_passkey_register_finish', 'sav_passkey_remove',
            'sav_totp_begin', 'sav_totp_confirm', 'sav_totp_cancel', 'sav_totp_disable',
            'sav_sms_begin', 'sav_sms_confirm', 'sav_sms_cancel', 'sav_sms_disable',
            'sav_recovery_regenerate', 'sav_2fa_preference', 'sav_2fa_method_preference',
            'hmdia_passkey_login_preference', 'sav_strong_auth_admin_reset',
            'sav_temp_access_create', 'sav_temp_access_revoke', 'sav_temp_access_delete', 'sav_temp_access_resend',
        );
        return in_array( $action, $actions, true );
    }

    /** Match only the configured URL, including page_id on plain permalinks. */
    private static function configured_request_matches() {
        if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
            return false;
        }
        $request = wp_unslash( $_SERVER['REQUEST_URI'] );
        if ( strlen( $request ) > 8192 || '/' !== substr( $request, 0, 1 ) ) {
            return false;
        }
        $path = wp_parse_url( $request, PHP_URL_PATH );
        if ( ! is_string( $path ) ) {
            return false;
        }
        foreach ( self::configured_urls() as $url ) {
            $parts = wp_parse_url( $url );
            if ( rtrim( $path, '/' ) !== rtrim( isset( $parts['path'] ) ? $parts['path'] : '/', '/' ) ) {
                continue;
            }
            $expected = array();
            if ( ! empty( $parts['query'] ) ) {
                wp_parse_str( $parts['query'], $expected );
            }
            if ( ! $expected && rtrim( isset( $parts['path'] ) ? $parts['path'] : '/', '/' ) === rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) ) {
                // A homepage exclusion must not cover other WordPress routes
                // that use the same root path with query-based permalinks.
                $other_route = false;
                foreach ( array( 'page_id', 'p', 'pagename', 'name', 'attachment_id', 'attachment', 's', 'post_type', 'cat', 'category_name', 'tag', 'tag_id', 'author', 'author_name', 'year', 'monthnum', 'day', 'feed' ) as $route_key ) {
                    if ( isset( $_GET[ $route_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                        $other_route = true;
                        break;
                    }
                }
                if ( $other_route ) {
                    continue;
                }
            }
            $matches = true;
            foreach ( $expected as $key => $value ) {
                if ( ! is_scalar( $value ) || ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) || (string) $value !== wp_unslash( (string) $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    $matches = false;
                    break;
                }
            }
            if ( $matches ) {
                return true;
            }
        }
        return false;
    }

    public static function is_sensitive_request() {
        if ( self::has_sensitive_marker() || self::is_owned_endpoint() ) {
            return true;
        }
        if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_doing_cron() ) {
            return false;
        }
        if ( self::configured_request_matches() ) {
            return true;
        }
        global $wp_query;
        $page = $wp_query instanceof WP_Query ? get_queried_object() : null;
        $settings = self::settings();
        if ( ! ( $page instanceof WP_Post ) || ! class_exists( 'HMDIA_Registration_Access_Control' ) ) {
            return false;
        }
        // Frontend content rewrites legacy tags before rendering. Recognize the
        // same tags here without editing the saved post or executing shortcodes.
        $candidate = clone $page;
        $candidate->post_content = HMDIA_Registration_Compatibility::rewrite_legacy_shortcodes( (string) $page->post_content );
        if ( HMDIA_Registration_Access_Control::is_public_auth_page( $candidate, $settings ) || '' !== HMDIA_Registration_Access_Control::protected_page_context( $candidate, $settings ) ) {
            return true;
        }
        if ( class_exists( 'HMDIA_Registration_Auth_Pages' ) && HMDIA_Registration_Auth_Pages::is_elementor_page( $page ) ) {
            foreach ( array( 'hmdia_registration_login', 'hmdia_registration_register', 'hmdia_registration_reset_password', 'hmdia_registration_account' ) as $tag ) {
                if ( HMDIA_Registration_Auth_Pages::has_shortcode( $page, $tag ) ) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function protect_early_request() {
        if ( self::has_sensitive_marker() || self::is_owned_endpoint() || ( ! is_admin() && self::configured_request_matches() ) ) {
            self::mark_no_cache();
        }
    }

    public static function protect_request() {
        if ( self::is_sensitive_request() ) {
            self::mark_no_cache();
            if ( ! is_user_logged_in() ) {
                add_action( 'wp_head', array( __CLASS__, 'cache_render_marker' ), 1 );
            }
        }
    }

    /** An opaque render ID lets diagnostics distinguish repeated HTML from a fresh response. */
    public static function cache_render_marker() {
        echo '<meta name="hmdia-cache-render" content="' . esc_attr( wp_generate_uuid4() ) . '">' . "\n";
    }

    public static function mark_no_cache() {
        self::$skip_page_cache = true;
        if ( class_exists( 'HyperCache', false ) ) {
            $GLOBALS['hyper_cache_stop'] = true;
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        if ( ! headers_sent() ) {
            nocache_headers();
            header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private', true );
        }
        do_action( 'litespeed_control_set_nocache', 'HMDIA authentication or protected page' );
    }

    /** WP Fastest Cache retains the response but skips the disk write on an empty cache buffer. */
    public static function filter_cache_write( $buffer, $phase = '' ) {
        return self::$skip_page_cache && 'cache' === $phase ? '' : $buffer;
    }

    public static function pages_added( $option, $settings ) {
        self::pages_changed( array(), $settings );
    }

    /** Only compare page assignments. Other preferences must not evict cached pages. */
    public static function pages_changed( $before, $after ) {
        $keys = array_flip( array( 'login_page_id', 'registration_page_id', 'password_reset_page_id', 'account_page_id', 'protected_page_ids', 'redirect_wordpress_auth_to_hmdia', 'wordpress_login_redirect_target' ) );
        $before = array_intersect_key( (array) $before, $keys );
        $after  = array_intersect_key( (array) $after, $keys );
        if ( $before === $after ) {
            return;
        }
        $groups = array();
        foreach ( array( $before, $after ) as $settings ) {
            if ( empty( $settings['redirect_wordpress_auth_to_hmdia'] ) ) {
                unset( $settings['wordpress_login_redirect_target'] );
            }
            $pages = array();
            foreach ( self::pages_for_settings( $settings ) as $page ) {
                $pages[ $page['role'] . '|' . $page['url'] ] = $page;
            }
            $groups[] = $pages;
        }
        $changed = array_diff_key( $groups[0], $groups[1] ) + array_diff_key( $groups[1], $groups[0] );
        self::purge_pages( $changed );
        foreach ( array_unique( array_filter( array_column( $changed, 'id' ) ) ) as $id ) {
            self::announce_update( $id );
        }
        $protected = array_column( array_filter( array_diff_key( $groups[1], $groups[0] ), static function ( $page ) {
            return 'protected' === $page['role'];
        } ), 'id' );
        if ( $protected ) {
            set_transient( self::PROTECTED_CHECK, array_values( array_unique( array_merge( (array) get_transient( self::PROTECTED_CHECK ), $protected ) ) ), DAY_IN_SECONDS );
        }
    }

    /** Run the normal page update, so cache plugins and hosts drop their saved copy. */
    private static function announce_update( $id ) {
        // The content does not change and must not be filtered for users without unfiltered_html.
        $filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
        if ( $filtered ) {
            kses_remove_filters();
        }
        wp_update_post( array( 'ID' => $id ) );
        if ( $filtered ) {
            kses_init_filters();
        }
    }

    /** Pages protected in the last day. The settings page checks them as a signed-out visitor. */
    public static function recently_protected_pages() {
        $recent = array_map( 'absint', (array) get_transient( self::PROTECTED_CHECK ) );
        $pages  = array();
        foreach ( self::configured_pages() as $page ) {
            if ( 'protected' === $page['role'] && in_array( $page['id'], $recent, true ) ) {
                $pages[] = array( 'url' => $page['url'], 'title' => self::page_title( $page['id'] ) );
            }
        }
        return $pages;
    }

    public static function page_title( $id ) {
        $title = html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );
        return '' !== trim( $title ) ? $title : sprintf( /* translators: %d: page ID. */ __( '(no title) #%d', 'hmdia-login-registration' ), $id );
    }

    /** Retire pre-existing HTML once after adding support for either disk cache. */
    public static function refresh_existing_pages() {
        if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
            $later = array_filter( (array) get_transient( self::LATER_PURGE ) );
            delete_transient( self::LATER_PURGE );
            array_map( 'sg_cachepress_purge_cache', $later );
        }
        $layers = (int) has_action( 'wpfc_clear_cache_by_url' ) + ( class_exists( 'HyperCache', false ) ? 2 : 0 );
        $key = 'hmdia_registration_cache_layers_v1';
        if ( (int) get_option( $key, 0 ) === $layers ) {
            return;
        }
        if ( $layers ) {
            self::purge_pages( self::configured_pages() );
        }
        update_option( $key, $layers, false );
    }

    /** Use per-page provider APIs. A URL with a query must never purge the whole host. */
    private static function purge_pages( $pages ) {
        foreach ( array_column( $pages, null, 'url' ) as $page ) {
            $url = $page['url'];
            $id  = $page['id'];
            $path = (string) wp_parse_url( $url, PHP_URL_PATH );
            if ( ! wp_parse_url( $url, PHP_URL_QUERY ) && ! preg_match( '~(?:^|/)[.]{1,2}(?:/|$)|[\\\\*?\[\]]~', urldecode( $path ) ) ) {
                do_action( 'wpfc_clear_cache_by_url', $url );
                do_action( 'litespeed_purge_url', $url );
                do_action( 'swcfpc_purge_cache', array( $url ) );
                if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
                    // Speed Optimizer ignores purge requests during AJAX.
                    if ( wp_doing_ajax() ) {
                        set_transient( self::LATER_PURGE, array_unique( array_merge( array_filter( (array) get_transient( self::LATER_PURGE ) ), array( $url ) ) ), HOUR_IN_SECONDS );
                    } else {
                        sg_cachepress_purge_cache( $url );
                    }
                }
                if ( function_exists( 'rocket_clean_files' ) ) {
                    rocket_clean_files( array( $url ) );
                }
                if ( class_exists( 'HyperCache', false ) && isset( HyperCache::$instance ) && function_exists( 'hyper_cache_sanitize_uri' ) && function_exists( 'hyper_cache_sanitize_host' ) ) {
                    $cache = HyperCache::$instance;
                    $host  = hyper_cache_sanitize_host( (string) wp_parse_url( $url, PHP_URL_HOST ) );
                    if ( $host && is_callable( array( $cache, 'remove_page' ) ) && is_callable( array( $cache, 'get_folder' ) ) ) {
                        $cache->remove_page( trailingslashit( $cache->get_folder() ) . $host . hyper_cache_sanitize_uri( $path ) );
                    }
                }
            }
            if ( $id && function_exists( 'wpsc_delete_post_cache' ) ) {
                wpsc_delete_post_cache( $id );
            }
            if ( $id && function_exists( 'w3tc_pgcache_flush_post' ) ) {
                w3tc_pgcache_flush_post( $id );
            }
        }
    }

    /** WP Rocket builds its exclusion configuration from this URL array. */
    public static function rocket_excluded_urls( $urls ) {
        if ( ! is_array( $urls ) ) {
            return $urls;
        }
        foreach ( self::configured_urls() as $url ) {
            // Plain permalink query strings need an explicit cache-layer rule.
            if ( ! wp_parse_url( $url, PHP_URL_QUERY ) && ! in_array( $url, $urls, true ) ) {
                $urls[] = $url;
            }
        }
        return $urls;
    }

    public static function bypass_page_cache( $bypass ) {
        return $bypass ? $bypass : self::is_sensitive_request();
    }

    private static function active_plugin( $file ) {
        $active = (array) get_option( 'active_plugins', array() );
        $network = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
        return in_array( $file, $active, true ) || isset( $network[ $file ] );
    }

    public static function cache_found() {
        return ( defined( 'WP_CACHE' ) && WP_CACHE ) || self::status()['layers'];
    }

    /** Read-only diagnostics; the caller must escape strings and check access. */
    public static function status() {
        $shared_instructions = __( 'HMDIA asks this cache to drop a page when you assign or protect it. Exclude the listed pages in its settings as well, then clear the cache.', 'hmdia-login-registration' );
        $definitions = array(
            'wp-fastest-cache' => array( 'WP Fastest Cache', 'wp-fastest-cache/wpFastestCache.php', true, __( 'Core skips page cache writes for sensitive requests. If a saved page persists, add the listed paths under Exclude and clear the old entries.', 'hmdia-login-registration' ) ),
            'hyper-cache' => array( 'Hyper Cache', 'hyper-cache/plugin.php', true, __( 'Core stops page caching on sensitive requests. If saved pages persist, enable the URL bypass list for the listed paths and purge the old entries.', 'hmdia-login-registration' ) ),
            'breeze' => array( 'Breeze', 'breeze/breeze.php', false, __( 'Add the listed URLs to Breeze Never Cache URL(s), then purge the old page cache.', 'hmdia-login-registration' ) ),
            'rocket' => array( 'WP Rocket', 'wp-rocket/wp-rocket.php', true, __( 'Configured pretty-permalink pages are added through the exclusion filter. Save WP Rocket settings and clear its cache so existing configuration and cached files are refreshed. Verify host-level exclusions separately.', 'hmdia-login-registration' ) ),
            'super-cache' => array( 'WP Super Cache', 'wp-super-cache/wp-cache.php', false, __( 'Add the listed paths to WP Super Cache rejected URL strings and clear existing cached pages. Check any web-server cache rules separately.', 'hmdia-login-registration' ) ),
            'litespeed' => array( 'LiteSpeed Cache', 'litespeed-cache/litespeed-cache.php', true, __( 'HMDIA marks matching PHP responses as non-cacheable through the LiteSpeed API. Purge existing entries and verify Do Not Cache URIs and query rules at the server or CDN.', 'hmdia-login-registration' ) ),
            'super-page-cache' => array( 'Super Page Cache', 'wp-cloudflare-page-cache/wp-cloudflare-super-page-cache.php', true, __( 'HMDIA uses the documented bypass filter for matching PHP requests. Add matching URL and authentication-query bypass rules at Cloudflare when edge rules can serve cached HTML before PHP.', 'hmdia-login-registration' ) ),
            'w3-total-cache' => array( 'W3 Total Cache', 'w3-total-cache/w3-total-cache.php', false, $shared_instructions ),
            'wp-optimize' => array( 'WP-Optimize', 'wp-optimize/wp-optimize.php', false, $shared_instructions ),
            'hummingbird' => array( 'Hummingbird', 'hummingbird-performance/wp-hummingbird.php', false, $shared_instructions ),
            'speed-optimizer' => array( 'Speed Optimizer', 'sg-cachepress/sg-cachepress.php', false, $shared_instructions ),
            'speedycache' => array( 'SpeedyCache', 'speedycache/speedycache.php', false, $shared_instructions ),
            'solid-performance' => array( 'Kadence Performance', 'solid-performance/solid-performance.php', false, $shared_instructions ),
            'surge' => array( 'Surge', 'surge/surge.php', false, $shared_instructions ),
            'cache-enabler' => array( 'Cache Enabler', 'cache-enabler/cache-enabler.php', false, $shared_instructions ),
            'powered-cache' => array( 'Powered Cache', 'powered-cache/powered-cache.php', false, $shared_instructions ),
            'cachify' => array( 'Cachify', 'cachify/cachify.php', false, $shared_instructions ),
        );
        $layers = array();
        foreach ( $definitions as $id => $definition ) {
            if ( self::active_plugin( $definition[1] ) ) {
                $layers[] = array( 'id' => $id, 'name' => $definition[0], 'automatic' => $definition[2], 'instructions' => $definition[3] );
            }
        }
        return array(
            'pages' => self::configured_pages(),
            'urls' => self::configured_urls(),
            'layers' => $layers,
            'origin_signals' => __( 'Matching requests send no-store headers and DONOTCACHEPAGE when WordPress runs. These signals do not remove HTML already cached before PHP.', 'hmdia-login-registration' ),
            'manual_guidance' => array(
                __( 'Exclude the listed pages at every full-page cache layer, including your host and CDN, and purge existing entries. Also exclude any additional page containing an authentication or account shortcode.', 'hmdia-login-registration' ),
                __( 'Bypass authentication, verification, password-reset and temporary-access query strings. Never configure a cache to ignore these parameters or cache authentication POST, AJAX, admin-post or wp-login.php responses.', 'hmdia-login-registration' ),
                __( 'Plain permalinks require page_id-specific rules. Do not exclude the entire site just because several page URLs share the root path.', 'hmdia-login-registration' ),
                __( 'A site-wide login popup does not disable caching on every page. If an optimization delays its scripts or a cached popup has expired nonces, exclude the affected page or HMDIA script from that optimization and verify it in a fresh signed-out session.', 'hmdia-login-registration' ),
            ),
        );
    }
}
