<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Clean paths for account panels, scoped to pages that render the dashboard. */
final class HMDIA_Registration_Account_Routes {
    private const BUILTIN = array(
        'profile'      => 'my-profile',
        'password'     => 'password',
        'security'     => 'security',
        'sessions'     => 'sessions',
        'hmdia-google' => 'google-sign-in',
    );

    private const RESERVED = array(
        'dashboard', 'profile', 'purchase-history', 'subscriptions', 'licenses', 'downloads', 'reviews',
        'order', 'subscription', 'orders', 'view-order', 'edit-account', 'edit-address',
        'payment-methods', 'add-payment-method', 'delete-payment-method', 'set-default-payment-method',
        'lost-password', 'customer-logout', 'logout', 'order-pay', 'order-received',
        'feed', 'rss', 'rss2', 'rdf', 'atom', 'embed', 'trackback', 'page',
    );

    private static $requested_page = 0;
    private static $requested_section = '';

    public static function register() {
        add_filter( 'request', array( __CLASS__, 'resolve_request' ) );
        add_filter( 'redirect_canonical', array( __CLASS__, 'preserve_account_path' ) );
    }

    private static function valid_slug( $value ) {
        return is_string( $value ) && strlen( $value ) <= 80 && preg_match( '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $value );
    }

    private static function row_id( $row, $index ) {
        $id = isset( $row['id'] ) && is_string( $row['id'] ) ? sanitize_key( $row['id'] ) : '';
        // Match the Pro Account Builder's fallback for older rows without IDs.
        return '' !== $id ? $id : 'nav_' . substr( md5( $index . '|' . wp_json_encode( $row ) ), 0, 10 );
    }

    private static function unique_slug( $base, &$used ) {
        $base = rtrim( substr( $base, 0, 80 ), '-' );
        $slug = $base;
        for ( $suffix = 2; isset( $used[ $slug ] ); ++$suffix ) {
            $slug = rtrim( substr( $base, 0, 79 - strlen( (string) $suffix ) ), '-' ) . '-' . $suffix;
        }
        $used[ $slug ] = true;
        return $slug;
    }

    private static function custom_slugs( $items, $previous = array() ) {
        $used = array_fill_keys( array_merge( self::RESERVED, array_values( self::BUILTIN ) ), true );
        $rows = array();
        $slugs = array();
        foreach ( array_values( (array) $items ) as $index => $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $key = 'custom_' . self::row_id( $row, $index );
            $rows[ $key ] = $row;
        }
        // Claim saved paths before assigning paths to new or migrated rows.
        foreach ( $rows as $key => $row ) {
            $slug = $previous[ $key ] ?? $row['route_slug'] ?? '';
            if ( self::valid_slug( $slug ) && ! isset( $used[ $slug ] ) ) {
                $used[ $slug ] = true;
                $slugs[ $key ] = $slug;
            }
        }
        foreach ( array_diff_key( $rows, $slugs ) as $key => $row ) {
            $label = is_string( $row['label'] ?? null ) ? $row['label'] : '';
            $base = sanitize_title( $label );
            if ( ! self::valid_slug( $base ) ) {
                $base = 'account-tab-' . substr( md5( $key ), 0, 8 );
            } elseif ( in_array( $base, self::RESERVED, true ) || in_array( $base, self::BUILTIN, true ) ) {
                $base = 'hmdia-' . $base;
            }
            $slugs[ $key ] = self::unique_slug( $base, $used );
        }
        return $slugs;
    }

    /** Assign paths after the Account Builder has sanitized and identified its rows. */
    public static function save_custom_slugs( $items, $previous, $imported = array() ) {
        $items = array_values( (array) $items );
        $previous_slugs = self::custom_slugs( $previous ) + self::custom_slugs( $imported );
        $slugs = self::custom_slugs( $items, $previous_slugs );
        foreach ( $items as $index => &$row ) {
            if ( is_array( $row ) ) {
                $row['id'] = self::row_id( $row, $index );
                $row['route_slug'] = $slugs[ 'custom_' . $row['id'] ];
            }
        }
        unset( $row );
        return $items;
    }

    private static function account_page_url( $page, $settings ) {
        if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type || 'publish' !== $page->post_status
            || ! get_option( 'permalink_structure' ) || (int) $page->ID === (int) get_option( 'page_on_front' )
            || (int) $page->ID === (int) get_option( 'page_for_posts' ) ) {
            return '';
        }
        $assigned = absint( $settings['account_page_id'] ?? 0 );
        $has_account = in_array( (int) $page->ID, array( $assigned, HMDIA_Registration_Multilingual::page_id( $assigned ) ), true )
            || HMDIA_Registration_Compatibility::has_shortcode( $page->post_content, 'hmdia_registration_account' );
        if ( ! apply_filters( 'hmdia_account_routes_page', $has_account, $page ) ) {
            return '';
        }
        $url = HMDIA_Registration_Multilingual::localized_url( get_permalink( $page ) );
        return $url && null === wp_parse_url( $url, PHP_URL_QUERY ) && null === wp_parse_url( $url, PHP_URL_FRAGMENT )
            ? trailingslashit( $url ) : '';
    }

    private static function page_slugs( $page, $slugs ) {
        $reserved = (array) apply_filters( 'hmdia_account_reserved_route_slugs', array(), $page );
        // Existing child pages and attachments keep their URLs.
        $children = get_children( array(
            'post_parent' => $page->ID,
            'post_type'   => array( 'page', 'attachment' ),
            'post_status' => array( 'publish', 'private', 'inherit' ),
        ) );
        foreach ( $children as $child ) {
            $reserved[] = $child->post_name;
        }
        $reserved = array_fill_keys( array_filter( $reserved, 'is_string' ), true );
        $used = $reserved + array_fill_keys( array_merge( self::RESERVED, array_values( $slugs ) ), true );
        foreach ( $slugs as $key => $slug ) {
            if ( isset( $reserved[ $slug ] ) ) {
                $slugs[ $key ] = self::unique_slug( 'hmdia-' . $slug, $used );
            }
        }
        return $slugs;
    }

    public static function resolve_request( $query ) {
        global $wp, $wp_rewrite;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check for an explicit read-only attachment request.
        $explicit_attachment = isset( $_GET['attachment'] );
        if ( is_admin() || isset( $query['rest_route'] ) || isset( $query['preview'] ) || isset( $query['feed'] )
            || isset( $query['embed'] ) || $explicit_attachment || isset( $query['attachment_id'] ) ) {
            return $query;
        }
        $path = trim( (string) $wp->request, '/' );
        $is_index = $wp_rewrite->using_index_permalinks();
        if ( $is_index && 0 === strpos( $path, 'index.php/' ) ) {
            $path = substr( $path, strlen( 'index.php/' ) );
        }
        $separator = strrpos( $path, '/' );
        if ( false === $separator ) {
            return $query;
        }
        $slug = substr( $path, $separator + 1 );
        if ( ! self::valid_slug( $slug ) ) {
            return $query;
        }
        $settings = HMDIA_Registration_Settings::get();
        $slugs = self::BUILTIN + self::custom_slugs( $settings['account_custom_nav_items'] ?? array() );
        if ( ! in_array( $slug, $slugs, true ) && 0 !== strpos( $slug, 'hmdia-' ) ) {
            return $query;
        }
        $parent = substr( $path, 0, $separator );
        $page = get_page_by_path( $parent, OBJECT, array( 'page' ) );
        $url = self::account_page_url( $page, $settings );
        if ( ! self::matches_path( $url, $parent, $is_index ) ) {
            // A language prefix is part of the URL, not the page's database path.
            $assigned = absint( $settings['account_page_id'] ?? 0 );
            $localized = HMDIA_Registration_Multilingual::page_id( $assigned );
            if ( ! $localized || ! HMDIA_Registration_Multilingual::uses_translated_pages() ) {
                return $query;
            }
            $page = get_post( $localized );
            $url = self::account_page_url( $page, $settings );
            if ( ! self::matches_path( $url, $parent, $is_index ) ) {
                return $query;
            }
        }
        $section = array_search( $slug, self::page_slugs( $page, $slugs ), true );
        if ( false === $section ) {
            return $query;
        }
        self::$requested_page = $page->ID;
        self::$requested_section = $section;
        // WordPress can match an unclaimed two-segment path as an attachment.
        unset( $query['error'], $query['pagename'], $query['name'], $query['p'], $query['attachment'] );
        $query['page_id'] = $page->ID;
        return $query;
    }

    private static function matches_path( $url, $parent, $is_index ) {
        $url_path = (string) wp_parse_url( $url, PHP_URL_PATH );
        $home_urls = array( home_url( '/' ) );
        if ( HMDIA_Registration_Multilingual::uses_translated_pages() ) {
            $home_urls[] = get_option( 'home' );
        }
        foreach ( array_unique( $home_urls ) as $home ) {
            $home_path = trailingslashit( (string) wp_parse_url( $home, PHP_URL_PATH ) );
            if ( 0 !== strpos( $url_path, $home_path ) ) {
                continue;
            }
            $path = trim( substr( $url_path, strlen( $home_path ) ), '/' );
            if ( $is_index && 0 === strpos( $path, 'index.php/' ) ) {
                $path = substr( $path, strlen( 'index.php/' ) );
            }
            if ( $path === $parent ) {
                return true;
            }
        }
        return false;
    }

    public static function requested_section( $page_id ) {
        return (int) self::$requested_page === (int) $page_id ? self::$requested_section : '';
    }

    public static function preserve_account_path( $redirect ) {
        return self::$requested_page && is_page( self::$requested_page ) ? false : $redirect;
    }

    public static function section_urls( $page, $model, $settings ) {
        $base_url = self::account_page_url( $page, $settings );
        if ( '' === $base_url ) {
            return array();
        }
        $slugs = self::BUILTIN + self::custom_slugs( $settings['account_custom_nav_items'] ?? array() );
        $slugs = self::page_slugs( $page, $slugs );
        $urls = array_intersect_key( (array) ( $model['account_section_urls'] ?? array() ), $model['sections'] );
        foreach ( array_intersect_key( $slugs, $model['sections'] ) as $key => $slug ) {
            $urls[ $key ] = $base_url . $slug;
        }
        return $urls;
    }
}
