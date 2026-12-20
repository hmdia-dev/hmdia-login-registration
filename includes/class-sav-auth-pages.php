<?php
/**
 * Page usage labels and independently recorded creation ownership.
 *
 * @package SecureAccessVerification
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HMDIA_Registration_Auth_Pages {
    const OWNER_META = '_hmdia_registration_created_auth_page';

    public static function bootstrap() {
        add_filter( 'display_post_states', array( __CLASS__, 'page_states' ), 10, 2 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'admin_init', array( __CLASS__, 'maybe_repair_assignments' ) );
    }

    private static function definitions() {
        return array(
            'login'          => array( 'setting' => 'login_page_id', 'shortcode' => 'hmdia_registration_login', 'label' => __( 'Login Page', 'hmdia-login-registration' ) ),
            'register'       => array( 'setting' => 'registration_page_id', 'shortcode' => 'hmdia_registration_register', 'label' => __( 'Registration Page', 'hmdia-login-registration' ) ),
            'password_reset' => array( 'setting' => 'password_reset_page_id', 'shortcode' => 'hmdia_registration_reset_password', 'label' => __( 'Password Reset Page', 'hmdia-login-registration' ) ),
            'account'        => array( 'setting' => 'account_page_id', 'shortcode' => 'hmdia_registration_account', 'label' => __( 'Account Page', 'hmdia-login-registration' ) ),
        );
    }

    /** A known different HMDIA form is evidence of a crossed assignment. */
    private static function is_mismatched_assignment( $page, $expected ) {
        if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type || self::has_shortcode( $page, $expected ) ) {
            return false;
        }
        foreach ( self::definitions() as $definition ) {
            if ( $definition['shortcode'] !== $expected && self::has_shortcode( $page, $definition['shortcode'] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Plan repairs from actual form content, never titles, order or old markers.
     * Valid assignments, custom pages and ambiguous matches are left alone.
     * This method is read-only; its callers own persistence and authorization.
     */
    public static function repair_assignment_values( $settings, $only = null ) {
        $result = array( 'settings' => $settings, 'changes' => array() );
        if ( ! is_array( $settings ) ) {
            return $result;
        }
        $definitions = self::definitions();
        $mismatches = array();
        foreach ( $definitions as $kind => $definition ) {
            if ( is_array( $only ) && ! in_array( $kind, $only, true ) ) {
                continue;
            }
            $old_id = isset( $settings[ $definition['setting'] ] ) ? absint( $settings[ $definition['setting'] ] ) : 0;
            $page = $old_id ? get_post( $old_id ) : null;
            if ( self::is_mismatched_assignment( $page, $definition['shortcode'] ) ) {
                $mismatches[ $kind ] = $old_id;
            }
        }
        if ( ! $mismatches ) {
            return $result;
        }
        $candidates = HMDIA_Registration_Compatibility::get_posts( array(
            'post_type' => 'page', 'post_status' => 'publish',
            'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true,
        ) );
        $matches = array();
        foreach ( $candidates as $candidate ) {
            $purposes = array();
            foreach ( $definitions as $kind => $definition ) {
                if ( self::has_shortcode( $candidate, $definition['shortcode'] ) ) {
                    $purposes[] = $kind;
                }
            }
            if ( 1 === count( $purposes ) ) {
                $matches[ $purposes[0] ][] = (int) $candidate->ID;
            }
        }
        foreach ( $mismatches as $kind => $old_id ) {
            if ( empty( $matches[ $kind ] ) || 1 !== count( $matches[ $kind ] ) ) {
                continue;
            }
            $new_id = $matches[ $kind ][0];
            $key = $definitions[ $kind ]['setting'];
            $result['settings'][ $key ] = $new_id;
            $result['changes'][ $key ] = array( 'from' => $old_id, 'to' => $new_id );

            // Follow only a form link that still points to the replaced page.
            // Independent WordPress/role redirects and custom URLs stay intact.
            $links = array( 'login' => 'reg_login_url', 'register' => 'login_register_url', 'password_reset' => 'login_lost_password_url' );
            $link = isset( $links[ $kind ] ) ? $links[ $kind ] : '';
            $old_url = $link ? get_permalink( $old_id ) : '';
            $new_url = $link ? get_permalink( $new_id ) : '';
            if ( $link && $old_url && $new_url && isset( $settings[ $link ] ) && $settings[ $link ] === $old_url ) {
                $result['settings'][ $link ] = $new_url;
            }
        }
        return $result;
    }

    /** One-time, administrator-only repair for existing crossed page choices. */
    public static function maybe_repair_assignments() {
        if ( ! is_admin() || wp_doing_ajax() || ! current_user_can( 'manage_options' )
            || get_option( 'hmdia_registration_page_assignment_repair_2056', false ) ) {
            return;
        }
        $settings = get_option( 'hmdia_registration_settings', array() );
        if ( ! is_array( $settings ) ) {
            return;
        }
        $repair = self::repair_assignment_values( $settings );
        if ( $repair['changes'] ) {
            global $wpdb;
            // Atomically replace only the exact snapshot that was inspected.
            // Another administrator's simultaneous save wins; retry next visit.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic option compare-and-swap has no Options API equivalent; invalidate option caches immediately after success.
            $written = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s', $wpdb->options, maybe_serialize( $repair['settings'] ), 'hmdia_registration_settings', maybe_serialize( $settings ) ) );
            if ( 1 !== $written ) {
                return;
            }
            wp_cache_delete( 'hmdia_registration_settings', 'options' );
            wp_cache_delete( 'alloptions', 'options' );
            HMDIA_Registration_Settings::clear_cache();
        }
        update_option( 'hmdia_registration_page_assignment_repair_2056', array( 'time' => time(), 'changes' => $repair['changes'] ), false );
    }

    /** Reject newly selected crossed choices while allowing pages still in setup. */
    public static function changed_assignment_mismatch( $settings, $previous ) {
        foreach ( self::definitions() as $kind => $definition ) {
            $key = $definition['setting'];
            $new_id = isset( $settings[ $key ] ) ? absint( $settings[ $key ] ) : 0;
            $old_id = isset( $previous[ $key ] ) ? absint( $previous[ $key ] ) : 0;
            if ( $new_id && $new_id !== $old_id && self::is_mismatched_assignment( get_post( $new_id ), $definition['shortcode'] ) ) {
                return $kind;
            }
        }
        return '';
    }

    /** Called only after HMDIA inserts a NEW page, never when reusing one. */
    public static function record_creation( $page_id, $kind ) {
        $definitions = self::definitions();
        $page_id     = absint( $page_id );
        if ( ! isset( $definitions[ $kind ] ) || 'page' !== get_post_type( $page_id ) ) {
            return;
        }
        // Bind the record to this post and site. Copying page metadata (for
        // example with a page duplicator) must not copy cleanup eligibility.
        add_post_meta( $page_id, self::OWNER_META, array(
            'page_id' => $page_id,
            'blog_id' => get_current_blog_id(),
            'kind'    => $kind,
        ), true );
    }

    private static function is_pages_screen() {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        return $screen && 'edit' === $screen->base && 'page' === $screen->post_type;
    }

    public static function assets( $hook ) {
        if ( 'edit.php' === $hook && self::is_pages_screen() ) {
            wp_enqueue_style( 'hmdia-registration-page-states', HMDIA_REGISTRATION_URL . 'assets/css/page-states.css', array(), HMDIA_REGISTRATION_VERSION );
        }
    }

    public static function page_states( $states, $post ) {
        // Other consumers of this filter, such as the Customizer, expect plain
        // text. Add decorative HTML only to the actual WordPress Pages list.
        if ( ! self::is_pages_screen() || ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type ) {
            return $states;
        }
        $settings = (array) get_option( 'hmdia_registration_settings', array() );
        foreach ( self::definitions() as $kind => $definition ) {
            if ( empty( $settings[ $definition['setting'] ] ) || absint( $settings[ $definition['setting'] ] ) !== (int) $post->ID ) {
                continue;
            }
            $states[ 'sav_auth_page_' . $kind ] = '<span class="sav-page-state"><img class="sav-page-state-icon" src="' . esc_url( HMDIA_REGISTRATION_URL . 'assets/images/plugin-simple-icon.svg' ) . '" width="16" height="16" alt="" aria-hidden="true"><span class="screen-reader-text">HMDIA </span>' . esc_html( $definition['label'] ) . '</span>';
        }
        return $states;
    }

    /** Whether Elementor owns this document's editable content. */
    public static function is_elementor_page( $page ) {
        $page = get_post( $page );
        return $page instanceof WP_Post && 'builder' === get_post_meta( $page->ID, '_elementor_edit_mode', true );
    }

    /**
     * Inspect stored form shortcodes for Page Setup only. Never render a widget
     * or execute a shortcode while checking pages in the administration area.
     * Active Elementor data takes precedence over its stale post_content copy.
     */
    public static function has_shortcode( $page, $tag ) {
        $tag = HMDIA_Registration_Compatibility::canonical_shortcode( $tag );
        $page = get_post( $page );
        if ( ! ( $page instanceof WP_Post ) || ! in_array( $tag, array( 'hmdia_registration_login', 'hmdia_registration_register', 'hmdia_registration_reset_password', 'hmdia_registration_account' ), true ) ) {
            return false;
        }
        if ( ! self::is_elementor_page( $page ) ) {
            return HMDIA_Registration_Compatibility::has_shortcode( (string) $page->post_content, $tag );
        }
        $remaining = 5000;
        return self::elementor_document_has_shortcode( $page, $tag, array(), $remaining );
    }

    private static function elementor_document_has_shortcode( $page, $tag, $visited, &$remaining ) {
        if ( count( $visited ) >= 8 || in_array( (int) $page->ID, $visited, true ) || $remaining <= 0 ) {
            return false;
        }
        $visited[] = (int) $page->ID;
        $data = get_post_meta( $page->ID, '_elementor_data', true );
        if ( is_string( $data ) ) {
            if ( strlen( $data ) > 2 * MB_IN_BYTES ) {
                return false;
            }
            // Metadata is already unslashed by WordPress. Unslashing again can
            // corrupt JSON containing quotes, backslashes or Unicode escapes.
            $data = json_decode( $data, true, 128 );
        }
        return is_array( $data ) && self::elementor_elements_have_shortcode( $data, $tag, $visited, $remaining, 0 );
    }

    private static function elementor_elements_have_shortcode( $elements, $tag, $visited, &$remaining, $depth ) {
        if ( $depth > 32 ) {
            return false;
        }
        foreach ( $elements as $element ) {
            if ( --$remaining < 0 ) {
                return false;
            }
            if ( ! is_array( $element ) ) {
                continue;
            }
            $settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
            $widget = isset( $element['widgetType'] ) && is_string( $element['widgetType'] ) ? $element['widgetType'] : '';
            if ( isset( $element['elType'] ) && 'widget' === $element['elType'] ) {
                // Match actual shortcode-bearing controls, not arbitrary JSON
                // strings such as CSS, tooltips, labels or dynamic-tag settings.
                $fields = array( 'shortcode' => 'shortcode', 'text-editor' => 'editor' );
                if ( isset( $fields[ $widget ], $settings[ $fields[ $widget ] ] )
                    && is_string( $settings[ $fields[ $widget ] ] )
                    && self::contains_auth_shortcode( $settings[ $fields[ $widget ] ], $tag ) ) {
                    return true;
                }
                // Follow only published Elementor Template widgets, with cycle
                // and total-work limits shared by every referenced document.
                if ( 'template' === $widget && isset( $settings['template_id'] ) && is_scalar( $settings['template_id'] ) ) {
                    $template_id = absint( $settings['template_id'] );
                    $template = $template_id ? get_post( $template_id ) : null;
                    if ( $template instanceof WP_Post && 'elementor_library' === $template->post_type
                        && 'publish' === $template->post_status
                        && self::elementor_document_has_shortcode( $template, $tag, $visited, $remaining ) ) {
                        return true;
                    }
                }
            }
            if ( isset( $element['elements'] ) && is_array( $element['elements'] )
                && self::elementor_elements_have_shortcode( $element['elements'], $tag, $visited, $remaining, $depth + 1 ) ) {
                return true;
            }
        }
        return false;
    }

    private static function contains_auth_shortcode( $content, $tag ) {
        // During uninstall Core is inactive, so HMDIA_Registration_Compatibility::has_shortcode() cannot be used:
        // it requires the shortcode handler to have been registered first.
        preg_match_all( '/' . get_shortcode_regex( HMDIA_Registration_Compatibility::shortcode_names( $tag ) ) . '/s', $content, $matches, PREG_SET_ORDER );
        foreach ( $matches as $match ) {
            if ( '[' !== $match[1] || ']' !== $match[6] ) {
                return true;
            }
        }
        return false;
    }

    /** Called by uninstall.php only after BOTH cleanup choices are enabled. */
    public static function trash_created_pages() {
        // wp_trash_post() permanently deletes when Trash is disabled. Never
        // allow the optional page cleanup to take that irreversible path.
        if ( ! defined( 'EMPTY_TRASH_DAYS' ) || (int) EMPTY_TRASH_DAYS <= 0 ) {
            return;
        }
        $definitions = self::definitions();
        $protected   = array_map( 'absint', array( get_option( 'page_on_front' ), get_option( 'page_for_posts' ), get_option( 'wp_page_for_privacy_policy' ) ) );
        $page_ids    = HMDIA_Registration_Compatibility::get_posts( array(
            'post_type'      => 'page',
            'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_key'       => self::OWNER_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'no_found_rows'  => true,
        ) );
        foreach ( $page_ids as $page_id ) {
            $owner = get_post_meta( $page_id, self::OWNER_META, true );
            if ( ! is_array( $owner ) || ! isset( $owner['page_id'], $owner['blog_id'], $owner['kind'] )
                || (int) $owner['page_id'] !== (int) $page_id || (int) $owner['blog_id'] !== get_current_blog_id()
                || ! is_string( $owner['kind'] ) || ! isset( $definitions[ $owner['kind'] ] )
                || in_array( (int) $page_id, $protected, true ) ) {
                continue;
            }
            $page = get_post( $page_id );
            // Preserve pages repurposed for unrelated content. The old
            // _sav_default_auth_page usage marker is never ownership evidence.
            if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type || 'trash' === $page->post_status
                || ! self::contains_auth_shortcode( (string) $page->post_content, $definitions[ $owner['kind'] ]['shortcode'] ) ) {
                continue;
            }
            wp_trash_post( $page_id );
        }
    }
}
