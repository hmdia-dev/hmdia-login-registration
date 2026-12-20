<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Read-only page discovery for administrator cache guidance. */
final class HMDIA_Registration_Cache_Guidance {
    private static function shortcodes() {
        return array(
            'hmdia_registration_login' => __( 'Login', 'hmdia-login-registration' ),
            'hmdia_registration_register' => __( 'Registration', 'hmdia-login-registration' ),
            'hmdia_registration_reset_password' => __( 'Password reset', 'hmdia-login-registration' ),
            'hmdia_registration_auth' => __( 'Authentication', 'hmdia-login-registration' ),
            'hmdia_registration_account' => __( 'Account', 'hmdia-login-registration' ),
            'hmdia_registration_account_profile' => __( 'Account profile', 'hmdia-login-registration' ),
            'hmdia_registration_account_password' => __( 'Account password', 'hmdia-login-registration' ),
            'hmdia_registration_account_security' => __( 'Account security', 'hmdia-login-registration' ),
            'hmdia_registration_account_sessions' => __( 'Account sessions', 'hmdia-login-registration' ),
        );
    }

    private static function page_url( $page ) {
        $url = get_permalink( $page );
        $parts = is_string( $url ) ? wp_parse_url( $url ) : false;
        $home = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['host'] ) || empty( $home['host'] ) || empty( $parts['scheme'] ) || empty( $home['scheme'] )
            || strtolower( $parts['host'] ) !== strtolower( $home['host'] ) || $parts['scheme'] !== $home['scheme']
            || ( isset( $parts['port'] ) ? (int) $parts['port'] : 0 ) !== ( isset( $home['port'] ) ? (int) $home['port'] : 0 )
            || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
            return '';
        }
        if ( ! empty( $parts['query'] ) ) {
            $query = array();
            wp_parse_str( $parts['query'], $query );
            foreach ( $query as $key => $value ) {
                if ( ! in_array( $key, array( 'page_id', 'p' ), true ) || ! is_scalar( $value ) || ! ctype_digit( (string) $value ) ) {
                    return '';
                }
            }
        }
        return esc_url_raw( $url );
    }

    private static function content_roles( $content ) {
        $roles = array();
        if ( ! is_string( $content ) || strlen( $content ) > 2 * MB_IN_BYTES || false === strpos( $content, '[' ) ) {
            return $roles;
        }
        $names = array();
        foreach ( self::shortcodes() as $tag => $label ) {
            $names = array_merge( $names, HMDIA_Registration_Compatibility::shortcode_names( $tag ) );
        }
        preg_match_all( '/' . get_shortcode_regex( $names ) . '/s', $content, $matches, PREG_SET_ORDER );
        foreach ( $matches as $match ) {
            if ( '[' === $match[1] && ']' === $match[6] ) {
                continue;
            }
            $roles[] = HMDIA_Registration_Compatibility::canonical_shortcode( $match[2] );
        }
        return array_values( array_unique( $roles ) );
    }

    private static function document_roles( $post, $visited, &$remaining ) {
        if ( ! ( $post instanceof WP_Post ) || count( $visited ) >= 8 || in_array( (int) $post->ID, $visited, true ) || $remaining <= 0 ) {
            return array();
        }
        $visited[] = (int) $post->ID;
        if ( HMDIA_Registration_Auth_Pages::is_elementor_page( $post ) ) {
            $data = get_post_meta( $post->ID, '_elementor_data', true );
            if ( is_string( $data ) ) {
                if ( strlen( $data ) > 2 * MB_IN_BYTES ) {
                    return array();
                }
                $data = json_decode( $data, true, 128 );
            }
            return is_array( $data ) ? self::elementor_roles( $data, $visited, $remaining, 0 ) : array();
        }
        if ( strlen( (string) $post->post_content ) > 2 * MB_IN_BYTES ) {
            return array();
        }
        return self::block_roles( parse_blocks( (string) $post->post_content ), $visited, $remaining, 0 );
    }

    private static function block_roles( $blocks, $visited, &$remaining, $depth ) {
        $roles = array();
        if ( $depth > 32 ) {
            return $roles;
        }
        foreach ( $blocks as $block ) {
            if ( --$remaining < 0 ) {
                break;
            }
            $roles = array_merge( $roles, self::content_roles( isset( $block['innerHTML'] ) ? $block['innerHTML'] : '' ) );
            if ( 'core/block' === $block['blockName'] && isset( $block['attrs']['ref'] ) && is_scalar( $block['attrs']['ref'] ) ) {
                $reference = get_post( absint( $block['attrs']['ref'] ) );
                if ( $reference instanceof WP_Post && 'wp_block' === $reference->post_type && 'publish' === $reference->post_status ) {
                    $roles = array_merge( $roles, self::document_roles( $reference, $visited, $remaining ) );
                }
            }
            if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
                $roles = array_merge( $roles, self::block_roles( $block['innerBlocks'], $visited, $remaining, $depth + 1 ) );
            }
        }
        return array_values( array_unique( $roles ) );
    }

    private static function elementor_roles( $elements, $visited, &$remaining, $depth ) {
        $roles = array();
        if ( $depth > 32 ) {
            return $roles;
        }
        foreach ( $elements as $element ) {
            if ( --$remaining < 0 ) {
                break;
            }
            if ( ! is_array( $element ) ) {
                continue;
            }
            $settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
            $widget = isset( $element['widgetType'] ) && is_string( $element['widgetType'] ) ? $element['widgetType'] : '';
            if ( isset( $element['elType'] ) && 'widget' === $element['elType'] ) {
                $fields = array( 'shortcode' => 'shortcode', 'text-editor' => 'editor' );
                if ( isset( $fields[ $widget ], $settings[ $fields[ $widget ] ] ) ) {
                    $roles = array_merge( $roles, self::content_roles( $settings[ $fields[ $widget ] ] ) );
                }
                if ( 'template' === $widget && isset( $settings['template_id'] ) && is_scalar( $settings['template_id'] ) ) {
                    $reference = get_post( absint( $settings['template_id'] ) );
                    if ( $reference instanceof WP_Post && 'elementor_library' === $reference->post_type && 'publish' === $reference->post_status ) {
                        $roles = array_merge( $roles, self::document_roles( $reference, $visited, $remaining ) );
                    }
                }
            }
            if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
                $roles = array_merge( $roles, self::elementor_roles( $element['elements'], $visited, $remaining, $depth + 1 ) );
            }
        }
        return array_values( array_unique( $roles ) );
    }

    /** Never called by frontend cache protection; no network requests or writes. */
    public static function pages() {
        $groups = array( 'forms' => array(), 'protected' => array() );
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return $groups;
        }
        $labels = self::shortcodes();
        $seen = array();
        for ( $offset = 0; ; $offset += 100 ) {
            $pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 100, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true, 'update_post_term_cache' => false ) );
            foreach ( $pages as $page ) {
                $remaining = 5000;
                $roles = self::document_roles( $page, array(), $remaining );
                $url = $roles ? self::page_url( $page ) : '';
                if ( ! $url || isset( $seen[ $url ] ) ) {
                    continue;
                }
                $seen[ $url ] = true;
                $groups['forms'][] = array( 'id' => (int) $page->ID, 'title' => get_the_title( $page ), 'url' => $url, 'label' => implode( ', ', array_intersect_key( $labels, array_flip( $roles ) ) ) );
            }
            if ( count( $pages ) < 100 ) {
                break;
            }
        }
        foreach ( HMDIA_Registration_Cache_Compatibility::configured_pages() as $entry ) {
            if ( 'protected' !== $entry['role'] || isset( $seen[ $entry['url'] ] ) ) {
                continue;
            }
            $page = get_post( $entry['id'] );
            $url = $page instanceof WP_Post && 'publish' === $page->post_status ? self::page_url( $page ) : '';
            if ( $url ) {
                $seen[ $url ] = true;
                $groups['protected'][] = array( 'id' => (int) $page->ID, 'title' => get_the_title( $page ), 'url' => $url, 'label' => '' );
            }
        }
        return $groups;
    }
}
