<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Authentication-page creation and recovery actions.
 *
 * Kept outside the main Settings controller because page recovery is a critical
 * workflow with its own validation/error-handling surface.
 */
trait HMDIA_Registration_Settings_Pages {
    /** Serialize creation across both admin screens and recheck stored assignments under the lock. */
    private function prepare_requested_auth_pages( $requested, $existing_id = 0 ) {
        $keys = array( 'login', 'registration', 'password_reset', 'account' );
        if ( ! in_array( $requested, $keys, true ) && ( 'all' !== $requested || $existing_id ) ) {
            HMDIA_Registration_Security::reject_input();
        }
        $result = array( 'created' => 0, 'existing' => 0, 'failed' => 0, 'selected' => 0 );
        $forms_were_ready = self::auth_forms_ready();
        $lock = 'hmdia_registration_page_creation_lock';
        $started = (int) get_option( $lock, 0 );
        if ( $started && $started < time() - 300 ) {
            delete_option( $lock );
        }
        if ( ! add_option( $lock, time(), '', false ) ) {
            return array_merge( $result, array( 'failed' => 1, 'busy' => true ) );
        }
        try {
            if ( $existing_id ) {
                $settings = (array) get_option( 'hmdia_registration_settings', array() );
                $field = $requested . '_page_id';
                $settings[ $field ] = $existing_id;
                $pages = self::admin_auth_page_status( $settings );
                $page = $pages[ $requested ];
                if ( empty( $page['published'] ) || ! empty( $page['password_protected'] ) || empty( $page['has_shortcode'] ) || ! current_user_can( 'read_post', $existing_id ) ) {
                    $result['failed'] = 1;
                    return $result;
                }
                $settings = self::connect_auth_page_urls( $settings );
                update_option( 'hmdia_registration_settings', $settings );
                self::clear_cache();
                $saved = get_option( 'hmdia_registration_settings', array() );
                if ( absint( $saved[ $field ] ?? 0 ) !== $existing_id ) {
                    $result['assignments_failed'] = true;
                    $result['failed'] = 1;
                } else {
                    $result['existing'] = 1;
                    if ( ! $forms_were_ready ) {
                        $this->enable_created_auth_page_prompts();
                    }
                }
                $result['selected'] = 1;
                return $result;
            }
            if ( 'all' === $requested ) {
                self::persist_auth_page_defaults_after_authorization();
            }
            $missing = $this->missing_default_auth_page_keys();
            if ( 'all' !== $requested ) {
                $key = 'registration' === $requested ? 'register' : $requested;
                $missing = array_intersect( $missing, array( $key ) );
            }
            if ( $missing ) {
                $result = $this->create_default_auth_pages( $missing, 'publish' );
            }
            $result['selected'] = count( $missing );
            // Leave links alone when an administrator turned them off for a finished pair.
            if ( 'all' === $requested || ! $forms_were_ready ) {
                $this->enable_created_auth_page_prompts();
            }
            return $result;
        } finally {
            delete_option( $lock );
        }
    }

    private function create_default_auth_pages( $selected = array(), $post_status = 'draft' ) {
        $definitions = array(
            'login' => array(
                'title'       => __( 'Login', 'hmdia-login-registration' ),
                'content'     => '[hmdia_login]',
                'setting_key' => 'login_page_id',
            ),
            'register' => array(
                'title'       => __( 'Register', 'hmdia-login-registration' ),
                'content'     => '[hmdia_register]',
                'setting_key' => 'registration_page_id',
            ),
            'password_reset' => array(
                'title'       => __( 'Password Reset', 'hmdia-login-registration' ),
                'content'     => '[hmdia_reset_password]',
                'setting_key' => 'password_reset_page_id',
            ),
            'account' => array(
                'title'       => __( 'My Account', 'hmdia-login-registration' ),
                'slug'        => 'account',
                'content'     => '[hmdia_account]',
                'setting_key' => 'account_page_id',
            ),
        );

        $selected    = array_values( array_intersect( array_keys( $definitions ), array_map( 'sanitize_key', (array) $selected ) ) );
        $post_status = 'publish' === sanitize_key( (string) $post_status ) ? 'publish' : 'draft';
        $publishing  = 'publish' === $post_status;
        $candidate_query = array(
            'post_type'     => 'page',
            'post_status'   => $publishing ? 'publish' : array( 'draft', 'publish', 'private', 'pending', 'future' ),
            'no_found_rows' => true,
        );
        if ( $publishing ) {
            $candidate_query['has_password'] = false;
        }
        $result      = array(
            'created'  => 0,
            'existing' => 0,
            'failed'   => 0,
            'assignments_failed' => false,
            'status'   => $post_status,
            'pages'    => array(),
            'errors'   => array(),
        );
        $settings = wp_parse_args( (array) get_option( 'hmdia_registration_settings', array() ), self::defaults() );
        // Reuse a unique matching form before trying to repair the wrong page.
        $repair = HMDIA_Registration_Auth_Pages::repair_assignment_values( $settings, $selected );
        $settings = $repair['settings'];

        foreach ( $definitions as $key => $page ) {
            if ( ! in_array( $key, $selected, true ) ) {
                continue;
            }

            $page_result = array(
                'key'     => $key,
                'title'   => $page['title'],
                'page_id' => 0,
                'action'  => '',
                'ready'   => false,
                'message' => '',
            );
            $shortcode_tag = trim( $page['content'], '[]' );

            // A public page is needed in publish mode. Leave the visibility and
            // content of any existing nonpublic page alone.
            $assigned_page_id = isset( $settings[ $page['setting_key'] ] ) ? absint( $settings[ $page['setting_key'] ] ) : 0;
            $assigned_page    = $assigned_page_id ? get_post( $assigned_page_id ) : null;
            $assigned_status  = $assigned_page instanceof WP_Post ? get_post_status( $assigned_page ) : '';
            $can_reuse_assigned = $assigned_page instanceof WP_Post
                && 'page' === $assigned_page->post_type
                && 'trash' !== $assigned_status
                && ( ! $publishing || ( 'publish' === $assigned_status && '' === $assigned_page->post_password ) );
            $found = $can_reuse_assigned ? array( $assigned_page_id ) : array();

            if ( ! $found ) {
                $found = HMDIA_Registration_Compatibility::get_posts(
                    $candidate_query + array(
                        'posts_per_page' => 1,
                        'fields'         => 'ids',
                        'meta_key'       => '_hmdia_registration_default_auth_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                        'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                    )
                );
            }

            // Reuse an older/manual page that already contains the matching
            // shortcode instead of creating a duplicate page.
            if ( ! $found ) {
                $candidate_pages = HMDIA_Registration_Compatibility::get_posts(
                    $candidate_query + array(
                        'posts_per_page' => -1,
                        'orderby'        => 'ID',
                        'order'          => 'ASC',
                    )
                );
                foreach ( $candidate_pages as $candidate_page ) {
                    if ( $candidate_page instanceof WP_Post && HMDIA_Registration_Auth_Pages::has_shortcode( $candidate_page, $shortcode_tag ) ) {
                        $found = array( absint( $candidate_page->ID ) );
                        break;
                    }
                }
            }

            $page_id = $found ? absint( $found[0] ) : 0;
            if ( $page_id ) {
                $found_page = get_post( $page_id );
                if ( ! ( $found_page instanceof WP_Post ) || 'page' !== $found_page->post_type ) {
                    $page_result['message'] = __( 'The existing page could not be loaded.', 'hmdia-login-registration' );
                } elseif ( ! current_user_can( 'edit_post', $page_id ) && ! HMDIA_Registration_Auth_Pages::has_shortcode( $found_page, $shortcode_tag ) ) {
                    $page_result['message'] = __( 'You cannot edit this page.', 'hmdia-login-registration' );
                } elseif ( $publishing && ( 'publish' !== get_post_status( $found_page ) || '' !== $found_page->post_password ) ) {
                    $page_result['message'] = __( 'The page is no longer public. Review its visibility or try again to create a new page.', 'hmdia-login-registration' );
                } elseif ( HMDIA_Registration_Auth_Pages::is_elementor_page( $found_page ) && ! HMDIA_Registration_Auth_Pages::has_shortcode( $found_page, $shortcode_tag ) ) {
                    // Appending post_content does not repair an Elementor widget
                    // layout. Keep its content/status intact for the page owner.
                    $page_result['message'] = sprintf(
                        /* translators: %s: required HMDIA form shortcode. */
                        __( 'Add %s using an Elementor Shortcode widget on the assigned page, or choose a matching page in Page Setup.', 'hmdia-login-registration' ),
                        $page['content']
                    );
                } else {
                    $updates      = array( 'ID' => $page_id );
                    $needs_update = false;
                    if ( ! HMDIA_Registration_Auth_Pages::has_shortcode( $found_page, $shortcode_tag ) ) {
                        $existing_content = trim( (string) $found_page->post_content );
                        $updates['post_content'] = $existing_content ? $existing_content . "\n\n" . $page['content'] : $page['content'];
                        $needs_update = true;
                    }
                    if ( $needs_update ) {
                        $updated_id = wp_update_post( $updates, true );
                        if ( is_wp_error( $updated_id ) ) {
                            $page_result['message'] = $updated_id->get_error_message();
                        } elseif ( ! $updated_id ) {
                            $page_result['message'] = __( 'WordPress could not update the existing page.', 'hmdia-login-registration' );
                        }
                    }
                    if ( '' === $page_result['message'] ) {
                        if ( current_user_can( 'edit_post', $page_id ) ) {
                            update_post_meta( $page_id, '_hmdia_registration_default_auth_page', $key );
                        }
                        $verified_page = get_post( $page_id );
                        $has_shortcode = $verified_page instanceof WP_Post && HMDIA_Registration_Auth_Pages::has_shortcode( $verified_page, $shortcode_tag );
                        $published_ok  = ! $publishing || ( $has_shortcode && 'publish' === get_post_status( $verified_page ) && '' === $verified_page->post_password );
                        if ( $has_shortcode && $published_ok ) {
                            $page_result['page_id'] = $page_id;
                            $page_result['action']  = 'existing';
                            $page_result['ready']   = true;
                            $result['existing']++;
                        } else {
                            $page_result['message'] = __( 'The page was found but could not be repaired to the required state.', 'hmdia-login-registration' );
                        }
                    }
                }
            } elseif ( ! current_user_can( 'edit_pages' ) || ( $publishing && ! current_user_can( 'publish_pages' ) ) ) {
                $page_result['message'] = __( 'You cannot create this page.', 'hmdia-login-registration' );
            } else {
                $post_id = wp_insert_post(
                    array(
                        'post_type'    => 'page',
                        'post_status'  => $post_status,
                        'post_title'   => $page['title'],
                        'post_name'    => $page['slug'] ?? '',
                        'post_content' => $page['content'],
                    ),
                    true
                );
                if ( is_wp_error( $post_id ) ) {
                    $page_result['message'] = $post_id->get_error_message();
                } elseif ( ! $post_id ) {
                    $page_result['message'] = __( 'WordPress did not return a page ID.', 'hmdia-login-registration' );
                } else {
                    $page_id = absint( $post_id );
                    HMDIA_Registration_Auth_Pages::record_creation( $page_id, $key );
                    update_post_meta( $page_id, '_hmdia_registration_default_auth_page', $key );
                    $verified_page = get_post( $page_id );
                    $has_shortcode = $verified_page instanceof WP_Post && HMDIA_Registration_Auth_Pages::has_shortcode( $verified_page, $shortcode_tag );
                    $published_ok  = ! $publishing || ( $has_shortcode && 'publish' === get_post_status( $verified_page ) && '' === $verified_page->post_password );
                    if ( $has_shortcode && $published_ok ) {
                        $page_result['page_id'] = $page_id;
                        $page_result['action']  = 'created';
                        $page_result['ready']   = true;
                        $result['created']++;
                    } else {
                        $page_result['message'] = __( 'The page was created but failed the final shortcode/status verification.', 'hmdia-login-registration' );
                    }
                }
            }

            if ( $page_result['ready'] ) {
                $setting_key = sanitize_key( (string) $page['setting_key'] );
                $settings[ $setting_key ] = absint( $page_result['page_id'] );
            } else {
                $result['failed']++;
                if ( '' === $page_result['message'] ) {
                    $page_result['message'] = __( 'Unknown page-creation error.', 'hmdia-login-registration' );
                }
                $result['errors'][] = sprintf( '%1$s: %2$s', $page['title'], $page_result['message'] );
            }
            $result['pages'][ $key ] = $page_result;
        }

        $settings = self::connect_auth_page_urls( $settings, true );
        update_option( 'hmdia_registration_settings', $settings );
        self::clear_cache();

        $saved = (array) get_option( 'hmdia_registration_settings', array() );
        foreach ( $result['pages'] as $key => &$page_result ) {
            $setting_key = $definitions[ $key ]['setting_key'];
            if ( ! $page_result['ready'] || absint( $saved[ $setting_key ] ?? 0 ) === $page_result['page_id'] ) {
                continue;
            }
            $page_result['ready'] = false;
            $page_result['message'] = __( 'The page was prepared, but its assignment could not be saved.', 'hmdia-login-registration' );
            $result[ $page_result['action'] ]--;
            $result['failed']++;
            $result['assignments_failed'] = true;
            $result['errors'][] = sprintf( '%1$s: %2$s', $page_result['title'], $page_result['message'] );
        }
        unset( $page_result );

        return $result;
    }

    /** Page Setup expects published forms that visitors can open without a page password. */
    private static function admin_auth_page_status( $settings = null ) {
        $pages = self::hmdia_auth_redirect_page_status( $settings );
        foreach ( $pages as &$page ) {
            $post = ! empty( $page['published'] ) ? get_post( $page['page_id'] ) : null;
            $page['password_protected'] = $post instanceof WP_Post && '' !== $post->post_password;
            if ( ! empty( $page['required'] ) && $page['password_protected'] ) {
                $page['ready'] = false;
            }
        }
        unset( $page );
        return $pages;
    }

    /** The other account pages do not control the login switch. */
    private static function admin_login_page_ready( $pages ) {
        return ! empty( $pages['login']['published'] ) && empty( $pages['login']['password_protected'] )
            && ! empty( $pages['login']['has_shortcode'] );
    }

    private static function admin_auth_page_edit_url( $page_id ) {
        if ( ! $page_id || 'page' !== get_post_type( $page_id ) || 'trash' === get_post_status( $page_id ) || ! current_user_can( 'edit_post', $page_id ) ) {
            return '';
        }
        return esc_url_raw( get_edit_post_link( $page_id, 'raw' ) ?: '' );
    }

    private static function page_shortcode_control( $shortcode ) {
        ?>
        <span class="hmdia-page-code">
            <code><?php echo esc_html( $shortcode ); ?></code>
            <button type="button" class="hmdia-page-icon" data-hmdia-copy="shortcode" title="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Copy shortcode', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button>
        </span>
        <?php
    }

    private static function page_link_controls( $label, $view, $edit ) {
        ?>
        <span class="hmdia-page-links">
            <a href="<?php echo esc_url( $view ); ?>" data-sav-page-view target="_blank" rel="noopener noreferrer" <?php echo $view ? '' : 'hidden'; ?>>
                <span data-sav-page-view-text><?php echo esc_html( $view ); ?></span><span class="screen-reader-text"> <?php echo esc_html( sprintf( /* translators: %s: type of form page. */ __( '(%s, opens in a new tab)', 'hmdia-login-registration' ), $label ) ); ?></span>
            </a>
            <button type="button" class="hmdia-page-icon" data-hmdia-copy="url" title="<?php esc_attr_e( 'Copy URL', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Copy URL', 'hmdia-login-registration' ); ?>" <?php echo $view ? '' : 'hidden'; ?>><span class="dashicons dashicons-clipboard" aria-hidden="true"></span></button>
            <a href="<?php echo esc_url( $edit ); ?>" class="hmdia-page-icon" data-hmdia-edit-page target="_blank" rel="noopener noreferrer" title="<?php esc_attr_e( 'Edit page', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Edit page in a new tab', 'hmdia-login-registration' ); ?>" <?php echo $edit ? '' : 'hidden'; ?>><span class="dashicons dashicons-edit" aria-hidden="true"></span></a>
        </span>
        <?php
    }

    private static function admin_auth_page_view_url( $page_id ) {
        $page = $page_id ? get_post( $page_id ) : null;
        if ( ! ( $page instanceof WP_Post ) || 'page' !== $page->post_type || 'trash' === $page->post_status ) {
            return '';
        }
        return 'publish' === $page->post_status && '' === $page->post_password && is_post_publicly_viewable( $page )
            ? esc_url_raw( get_permalink( $page ) ?: '' ) : '';
    }

    /** Call before applying any unsaved Page Setup suggestions. */
    private static function admin_native_auth_redirect_status() {
        $urls = HMDIA_Registration_Plugin::instance()->admin_native_auth_redirect_urls();
        $login_destination = ! empty( $urls['login'] ) ? self::wordpress_login_redirect_destination_status() : array();
        $labels = array(
            'login'          => __( 'WordPress login', 'hmdia-login-registration' ),
            'registration'   => __( 'WordPress registration', 'hmdia-login-registration' ),
            'password_reset' => __( 'WordPress forgot password', 'hmdia-login-registration' ),
            'account'        => __( 'WordPress redirect', 'hmdia-login-registration' ),
        );
        $status = array();

        foreach ( $labels as $type => $label ) {
            $url   = $urls[ $type ] ?? '';
            $title = '';
            if ( $url ) {
                $title = 'login' === $type
                    ? $login_destination['title']
                    : get_the_title( absint( self::get( $type . '_page_id' ) ) );
            }
            $status[ $type ] = array(
                'label'   => $label,
                'message' => $url ? __( 'Redirects to', 'hmdia-login-registration' ) : __( 'Uses WordPress', 'hmdia-login-registration' ),
                'title'   => $title ?: $url,
                'url'     => $url,
            );
        }
        $status['account']['message'] = __( 'Not applicable', 'hmdia-login-registration' );

        return $status;
    }

    private static function auth_forms_ready( $settings = null ) {
        $pages = self::admin_auth_page_status( $settings ?? wp_parse_args( (array) get_option( 'hmdia_registration_settings', array() ), self::defaults() ) );
        return ! empty( $pages['login']['ready'] ) && ! empty( $pages['registration']['ready'] );
    }

    public function link_auth_forms() {
        if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'hmdia_registration_link_forms' ) ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        $this->enable_created_auth_page_prompts();
        wp_safe_redirect( admin_url( 'admin.php?page=hmdia-registration-settings&updated=1&general_section=setup#general' ) );
        exit;
    }

    /** Point out a missing link between two finished forms. The administrator may have turned it off. */
    private function render_auth_forms_link_hint( $pages ) {
        $login_links = (bool) self::get( 'login_show_register_prompt' );
        if ( empty( $pages['login']['ready'] ) || empty( $pages['registration']['ready'] ) || ( $login_links && self::get( 'reg_show_login_prompt' ) ) ) {
            return;
        }
        ?>
        <p class="hmdia-link-forms-hint" data-hmdia-link-forms><?php echo $login_links ? esc_html__( 'Your registration page has no link to Login.', 'hmdia-login-registration' ) : esc_html__( 'Your login page has no link to Register.', 'hmdia-login-registration' ); ?> <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=hmdia_registration_link_forms' ), 'hmdia_registration_link_forms' ) ); ?>"><?php esc_html_e( 'Turn it on', 'hmdia-login-registration' ); ?></a></p>
        <?php
    }

    /** Link the two forms once both pages have valid destinations. */
    private function enable_created_auth_page_prompts() {
        $settings = get_option( 'hmdia_registration_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $pages    = self::admin_auth_page_status( $settings );
        if ( empty( $pages['login']['ready'] ) || empty( $pages['registration']['ready'] ) ) {
            return;
        }

        $login_url        = self::connected_page_url( $settings, 'login_page_id' );
        $registration_url = self::connected_page_url( $settings, 'registration_page_id' );
        foreach ( array( $login_url, $registration_url ) as $url ) {
            if ( ! $url || ! in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true ) ) {
                return;
            }
        }

        $settings['reg_show_login_prompt']      = 1;
        $settings['login_show_register_prompt'] = 1;
        if ( empty( $settings['reg_login_url'] ) ) {
            $settings['reg_login_url'] = $login_url;
        }
        if ( empty( $settings['login_register_url'] ) ) {
            $settings['login_register_url'] = $registration_url;
        }
        update_option( 'hmdia_registration_settings', $settings );
        self::clear_cache();
    }


    /**
     * Return every HMDIA auth page that is not currently ready. This is decided
     * on the server from saved settings, so the recovery button does not depend
     * on enhanced selects, hidden pickers, JavaScript state, or browser quirks.
     */
    private function missing_default_auth_page_keys() {
        $definitions = array(
            'login'          => array( 'setting_key' => 'login_page_id', 'shortcode' => 'hmdia_registration_login' ),
            'register'       => array( 'setting_key' => 'registration_page_id', 'shortcode' => 'hmdia_registration_register' ),
            'password_reset' => array( 'setting_key' => 'password_reset_page_id', 'shortcode' => 'hmdia_registration_reset_password' ),
            'account'        => array( 'setting_key' => 'account_page_id', 'shortcode' => 'hmdia_registration_account' ),
        );
        $settings = wp_parse_args( (array) get_option( 'hmdia_registration_settings', array() ), self::defaults() );
        $missing  = array();

        foreach ( $definitions as $key => $definition ) {
            $page_id = isset( $settings[ $definition['setting_key'] ] ) ? absint( $settings[ $definition['setting_key'] ] ) : 0;
            $page    = $page_id ? get_post( $page_id ) : null;
            $ready   = $page instanceof WP_Post
                && 'page' === $page->post_type
                && 'publish' === get_post_status( $page_id )
                && '' === $page->post_password
                && HMDIA_Registration_Auth_Pages::has_shortcode( $page, $definition['shortcode'] );
            if ( ! $ready ) {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    /**
     * Native admin-post recovery endpoint. This intentionally does not rely on
     * AJAX: "Create all missing pages" is a critical recovery action and must
     * still work if another admin script errors, fetch is blocked, or a browser
     * has unusual FormData/submit behavior.
     */
    public function post_create_missing_pages() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to create these pages.', 'hmdia-login-registration' ) );
        }
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'sav_create_missing_pages' );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }


        $requested = HMDIA_Registration_Security::post_scalar( 'hmdia_create_page', 32 );
        $result = $this->prepare_requested_auth_pages( $requested ?? 'all' );
        $url = add_query_arg(
            array(
                'page'           => 'hmdia-registration-settings',
                'general_section' => 'setup',
                'pages_created'  => absint( $result['created'] ),
                'pages_existing' => absint( $result['existing'] ),
                'pages_failed'   => absint( $result['failed'] ),
                'pages_selected' => absint( $result['selected'] ),
                'pages_status'   => 'publish',
            ),
            admin_url( 'admin.php' )
        );
        wp_safe_redirect( $url . '#general' );
        exit;
    }


}
