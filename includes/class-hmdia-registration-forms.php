<?php
defined( 'ABSPATH' ) || exit;

/**
 * The original registration form keeps its option keys and shortcode. Additional
 * records own only form fields, presentation, flow and explicit overrides.
 */
final class HMDIA_Registration_Forms {
    const KEY = '_registration_forms';
    private static $contexts = array();
    private static $staged_flow;

    public static function meta_key( $field ) {
        global $wpdb;
        return '_' . ( is_multisite() ? $wpdb->get_blog_prefix() : '' ) . 'hmdia_registration_' . $field;
    }

    /** Settings-only operations do not remove additional forms or reuse their IDs. */
    public static function preserve_registry( $value, $old ) {
        if ( is_array( $value ) && ! isset( $value[ self::KEY ] ) && isset( $old[ self::KEY ] ) ) {
            $value[ self::KEY ] = self::registry( $old );
        }
        return $value;
    }

    private static function registry( $settings = null ) {
        $settings = $settings ?? get_option( 'hmdia_registration_settings', array() );
        $forms = $settings[ self::KEY ] ?? array();
        // The default form inherits these settings even when an older record has overrides.
        unset(
            $forms['items'][0]['role'],
            $forms['items'][0]['approval'],
            $forms['items'][0]['design'],
            $forms['items'][0]['redirect']
        );
        return $forms;
    }

    public static function choices() {
        $choices = array( 0 => __( 'Default registration form', 'hmdia-login-registration' ) );
        foreach ( self::registry()['items'] ?? array() as $id => $row ) {
            if ( $id && empty( $row['deleted'] ) ) {
                $choices[ $id ] = $row['name'];
            }
        }
        return $choices;
    }

    public static function record( $id ) {
        return self::registry()['items'][ $id ] ?? array();
    }

    public static function active() {
        return self::$contexts[ get_current_blog_id() ] ?? 0;
    }

    public static function activate( $id ) {
        $prev = self::active();
        self::$contexts[ get_current_blog_id() ] = (int) $id;
        HMDIA_Registration_Settings::clear_cache();
        return $prev;
    }

    public static function parse_id( $id ) {
        return ( is_string( $id ) || is_int( $id ) ) && preg_match( '/\A(?:0|[1-9][0-9]{0,8})\z/D', (string) $id ) ? (int) $id : -1;
    }

    public static function editor_id() {
        $id = self::parse_id( HMDIA_Registration_Security::get_scalar( 'hmdia_reg_form', 10 ) ?? '0' );
        return isset( self::choices()[ $id ] ) ? $id : 0;
    }

    public static function posted_id() {
        return self::parse_id( HMDIA_Registration_Security::post_scalar( 'hmdia_reg_edit_id', 10 ) ?? '0' );
    }

    public static function shortcode( $id ) {
        return $id ? sprintf( '[hmdia_register id="%d"]', $id ) : '[hmdia_register]';
    }

    private static function form_values( $settings ) {
        $values = array();
        foreach ( $settings as $key => $value ) {
            if ( 0 === strpos( $key, 'reg_' ) ) {
                $values[ $key ] = $value;
            }
        }
        return $values;
    }

    public static function settings_for( $id ) {
        $saved = HMDIA_Registration_Settings::get_saved();
        return self::overlay( $saved, (int) $id );
    }

    public static function overlay( $raw, $id ) {
        if ( $id ) {
            $raw = array_replace( $raw, self::record( $id )['settings'] ?? array() );
        }
        return $raw;
    }

    public static function user_form( $user_id ) {
        return $user_id ? absint( get_user_meta( $user_id, self::meta_key( 'form_id' ), true ) ) : 0;
    }

    /** Snapshot the resolved role so a changed site default cannot elevate a pending signup. */
    public static function role( $id ) {
        $role = self::record( $id )['role'] ?? '';
        if ( '' === $role ) {
            $role = HMDIA_Registration_Settings::get( 'registration_role' );
        }
        if ( HMDIA_Registration_Settings::WORDPRESS_DEFAULT_ROLE !== $role ) {
            return is_string( $role ) ? $role : '';
        }
        $default = HMDIA_Registration_Settings::wordpress_default_role();
        $roles   = HMDIA_Registration_Settings::registration_roles();
        return isset( $roles[ $default ] ) ? $default : HMDIA_Registration_Settings::registration_role_fallback( $roles );
    }

    public static function policy( $pending ) {
        if ( ! empty( $pending['woo_native'] ) || ! empty( $pending['woo_customer'] ) || HMDIA_Registration_Registration_Access::recovery_mode() ) {
            return HMDIA_Registration_Registration_Access::mode();
        }
        $row = self::record( $pending['registration_form_id'] ?? 0 );
        return ! empty( $row['approval'] ) ? $row['approval'] : HMDIA_Registration_Registration_Access::mode();
    }

    public static function uses_approval( $exclude = -1 ) {
        if ( $exclude < 0 && 'admin_approval' === HMDIA_Registration_Registration_Access::mode() ) { return true; }
        foreach ( self::registry()['items'] ?? array() as $id => $row ) {
            if ( $exclude !== $id && 'admin_approval' === ( $row['approval'] ?? '' ) ) { return true; }
        }
        return false;
    }

    public static function pause_reason( $id ) {
        if ( ! isset( self::choices()[ $id ] ) ) {
            return __( 'This registration form is unavailable.', 'hmdia-login-registration' );
        }
        if ( HMDIA_Registration_Restrictions::paused() || ! empty( self::record( $id )['paused'] ) ) {
            return HMDIA_Registration_Restrictions::pause_message();
        }
        return '';
    }

    public static function unavailable() {
        return new WP_Error( 'hmdia_registration_form_changed', __( 'This registration form has changed. Refresh the page and try again.', 'hmdia-login-registration' ) );
    }

    public static function form_nonce( $id ) {
        return 'hmdia_registration_form_' . $id . '_' . ( self::record( $id )['revision'] ?? 0 );
    }

    public static function verify_request() {
        $id = self::parse_id( HMDIA_Registration_Security::post_scalar( 'hmdia_reg_id', 10 ) ?? '0' );
        $reason = self::pause_reason( $id );
        if ( '' !== $reason ) {
            return new WP_Error( 'hmdia_registration_unavailable', $reason );
        }
        if ( $id && ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'hmdia_reg_key', true ), self::form_nonce( $id ) ) ) {
            return self::unavailable();
        }
        return $id;
    }

    public static function save_origin( $user_id, $pending, $method ) {
        $native = ! empty( $pending['woo_native'] ) || ! empty( $pending['woo_customer'] );
        if ( ! $native ) {
            update_user_meta( $user_id, self::meta_key( 'form_id' ), (int) ( $pending['registration_form_id'] ?? 0 ) );
        }
        $method = $native ? 'woocommerce' : $method;
        if ( $method ) {
            update_user_meta( $user_id, self::meta_key( 'method' ), $method );
        }
    }

    public static function templates() {
        $options = array( '' => __( 'Use registration design', 'hmdia-login-registration' ) );
        foreach ( HMDIA_Registration_Form_Design_Templates::state()['templates'] as $key => $design ) {
            if ( 'forms' === ( $design['type'] ?? 'forms' ) ) {
                $options[ $key ] = $design['name'];
            }
        }
        return $options;
    }

    public static function stage_flow( $flow ) {
        self::$staged_flow = $flow;
    }

    public static function flow( $id ) {
        return self::record( $id )['flow'] ?? HMDIA_Registration_Form_Flows::defaults();
    }

    private static function copy_name( $name, $except = -1 ) {
        $name = trim( sanitize_text_field( $name ) );
        if ( '' === $name || strlen( $name ) > 320 || wp_html_excerpt( $name, 80 ) !== $name ) {
            return new WP_Error( 'hmdia_registration_name', __( 'Enter a form name of up to 80 characters.', 'hmdia-login-registration' ) );
        }
        foreach ( self::choices() as $id => $label ) {
            if ( $id !== $except && 0 === strcasecmp( $label, $name ) ) {
                return new WP_Error( 'hmdia_registration_duplicate', __( 'A form with this name already exists.', 'hmdia-login-registration' ) );
            }
        }
        return $name;
    }

    private static function update_registry( $op, $id, $revision, $name ) {
        $settings = get_option( 'hmdia_registration_settings', array() );
        $forms = self::registry( $settings );
        $item = $forms['items'][ $id ] ?? array();
        if ( ! isset( self::choices()[ $id ] ) || (string) ( $item['revision'] ?? 0 ) !== $revision ) {
            return self::unavailable();
        }
        if ( 'delete' === $op && $id > 0 ) {
            unset( $forms['items'][ $id ] );
            $next = 0;
        } elseif ( in_array( $op, array( 'create', 'duplicate' ), true ) ) {
            $name = self::copy_name( $name );
            if ( is_wp_error( $name ) ) { return $name; }
            $next = 1 + (int) ( $forms['last_id'] ?? 0 );
            if ( 'create' === $op ) {
                $item = array(
                    'settings' => self::form_values( HMDIA_Registration_Settings::defaults() ),
                    'flow'     => HMDIA_Registration_Form_Flows::defaults(),
                );
            } elseif ( ! $id ) {
                $item['settings'] = self::form_values( HMDIA_Registration_Settings::get_saved() );
                $saved = get_option( HMDIA_Registration_Form_Flows::OPTION, array() );
                $item['flow'] = $saved['registration'] ?? HMDIA_Registration_Form_Flows::defaults();
            }
            unset( $item['emails'] );
            $item['name'] = $name;
            $item['revision'] = 1;
            $forms['last_id'] = $next;
            $forms['items'][ $next ] = $item;
        } else {
            return self::unavailable();
        }
        $settings[ self::KEY ] = $forms;
        if ( ! update_option( 'hmdia_registration_settings', $settings ) ) {
            return new WP_Error( 'hmdia_registration_save', __( 'The form could not be saved.', 'hmdia-login-registration' ) );
        }
        return $next;
    }

    public static function manage() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'hmdia_registration_manage_form', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'You cannot manage registration forms.', 'hmdia-login-registration' ) ), 403 );
        }
        HMDIA_Registration_Security::require_post_shape( array( 'op', 'form_id', 'revision', 'form_name' ) );
        $result = HMDIA_Registration_Two_Factor_Policy::with_policy_lock( static function () {
            return self::update_registry(
                HMDIA_Registration_Security::post_scalar( 'op', 20 ),
                self::parse_id( HMDIA_Registration_Security::post_scalar( 'form_id', 10 ) ),
                HMDIA_Registration_Security::post_scalar( 'revision', 16 ),
                HMDIA_Registration_Security::post_scalar( 'form_name', 320 ) ?? ''
            );
        } );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
        }
        wp_send_json_success( array( 'id' => $result ) );
    }

    /** Merge only the selected form and restore the original default form keys before commit. */
    public static function collect( &$out, $input, $stored, $importing ) {
        $forms = self::registry( $stored );
        if ( $forms ) { $out[ self::KEY ] = $forms; }
        if ( $importing ) {
            $out['registration_restrictions'] = $stored['registration_restrictions'] ?? array();
            return true;
        }
        $restrictions = HMDIA_Registration_Restrictions::sanitize( $input, $stored );
        if ( is_wp_error( $restrictions ) ) { return $restrictions; }
        $out = array_replace( $out, $restrictions );
        $id = self::posted_id();
        if ( ! isset( $input['registration_editor'] ) ) {
            return $id ? self::unavailable() : true;
        }
        $editor = $input['registration_editor'];
        $old = $forms['items'][ $id ] ?? array();
        if ( ! is_array( $editor ) || ! isset( self::choices()[ $id ] ) || array_filter( $editor, 'is_string' ) !== $editor
            || (string) ( $old['revision'] ?? 0 ) !== ( $editor['revision'] ?? '' ) ) {
            return self::unavailable();
        }
        $item = $old;
        if ( $id ) {
            $name = self::copy_name( $editor['name'] ?? '', $id );
            if ( is_wp_error( $name ) ) { return $name; }
            $item['name'] = $name;
            $item['settings'] = self::form_values( $out );
            if ( null !== self::$staged_flow ) { $item['flow'] = self::$staged_flow; }
            $out = array_replace( array_diff_key( $out, $item['settings'] ), self::form_values( wp_parse_args( $stored, HMDIA_Registration_Settings::defaults() ) ) );

            $role = $editor['role'] ?? ( $old['role'] ?? '' );
            // Leave an unconfigured form linked to the global choice on unrelated saves.
            if ( isset( $old['role'] ) || HMDIA_Registration_Settings::WORDPRESS_DEFAULT_ROLE !== $role
                || HMDIA_Registration_Settings::WORDPRESS_DEFAULT_ROLE !== $out['registration_role'] ) {
                $item['role'] = $role;
            }
            $item['approval'] = $editor['approval'] ?? '';
            $item['design'] = $editor['design'] ?? '';
            if ( ( '' !== $role && ! isset( HMDIA_Registration_Settings::registration_role_options()[ $role ] ) )
                || ! in_array( $item['approval'], array( '', 'open', 'admin_approval' ), true )
                || ! isset( self::templates()[ $item['design'] ] ) ) {
                return self::unavailable();
            }
            $target = trim( $editor['redirect'] ?? '' );
            $item['redirect'] = '' === $target ? '' : wp_validate_redirect( esc_url_raw( $target, array( 'https', 'http' ) ), '' );
            if ( '' !== $target && ! $item['redirect'] ) {
                return new WP_Error( 'hmdia_registration_redirect', __( 'Enter a valid registration redirect URL for this site.', 'hmdia-login-registration' ) );
            }
            $item['paused'] = ! empty( $editor['paused'] ) ? 1 : 0;
        } elseif ( ! empty( $old['paused'] ) && '1' === ( $editor['resume_default'] ?? '' ) ) {
            // Preserve a legacy pause until an administrator explicitly clears it.
            unset( $item['paused'] );
        }
        if ( $item !== $old ) {
            $item['revision'] = 1 + (int) ( $old['revision'] ?? 0 );
        }
        $forms['items'][ $id ] = $item;
        $out[ self::KEY ] = $forms;
        return true;
    }

    public static function toolbar() {
        $id = self::active();
        $choices = self::choices();
        $row = self::record( $id );
        ?>
        <div class="sav-card hmdia-contact-forms-toolbar" data-hmdia-reg-toolbar
            data-other-approval="<?php echo self::uses_approval( $id ) ? '1' : '0'; ?>"
            data-nonce="<?php echo esc_attr( wp_create_nonce( 'hmdia_registration_manage_form' ) ); ?>"
            data-discard="<?php esc_attr_e( 'Discard unsaved changes and continue?', 'hmdia-login-registration' ); ?>"
            data-error="<?php esc_attr_e( 'Could not update registration forms. Please try again.', 'hmdia-login-registration' ); ?>"
            data-delete="<?php esc_attr_e( 'Delete this form? Its shortcode will stop accepting registrations. Existing accounts will be kept.', 'hmdia-login-registration' ); ?>"
            data-copy-template="<?php echo /* translators: %s: Original form name. */ esc_attr__( 'Copy of %s', 'hmdia-login-registration' ); ?>"
            data-copy="<?php echo esc_attr( sprintf( /* translators: %s: original form name. */ __( 'Copy of %s', 'hmdia-login-registration' ), $choices[ $id ] ) ); ?>">
            <input type="hidden" name="hmdia_reg_edit_id" value="<?php echo esc_attr( (string) $id ); ?>">
            <input type="hidden" name="sav[registration_editor][revision]" value="<?php echo esc_attr( (string) ( $row['revision'] ?? 0 ) ); ?>">
            <label class="hmdia-contact-forms-picker">
                <span><?php esc_html_e( 'Form', 'hmdia-login-registration' ); ?></span>
                <select data-hmdia-reg-picker aria-label="<?php esc_attr_e( 'Registration form', 'hmdia-login-registration' ); ?>">
                    <?php foreach ( $choices as $key => $label ) : ?>
                        <option value="<?php echo esc_attr( (string) $key ); ?>" <?php selected( $id, $key ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="button" class="button button-primary" data-reg-op="create" aria-expanded="false" aria-controls="hmdia-reg-create"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add New Form', 'hmdia-login-registration' ); ?></button>
            <button type="button" class="button" data-reg-op="duplicate" aria-expanded="false" aria-controls="hmdia-reg-create"><?php esc_html_e( 'Duplicate', 'hmdia-login-registration' ); ?></button>
            <?php if ( $id ) : ?>
                <button type="button" class="button" data-reg-op="delete"><?php esc_html_e( 'Delete', 'hmdia-login-registration' ); ?></button>
            <?php endif; ?>
            <div id="hmdia-reg-create" hidden>
                <label class="sav-field"><span><?php esc_html_e( 'Form name', 'hmdia-login-registration' ); ?></span>
                    <input type="text" maxlength="80" data-reg-new-name autocomplete="off">
                </label>
                <button type="button" class="button button-primary" data-reg-confirm><?php esc_html_e( 'Create form', 'hmdia-login-registration' ); ?></button>
                <button type="button" class="button" data-reg-cancel><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button>
            </div>
            <div data-reg-error role="alert" hidden></div>
        </div>
        <?php
    }

    /** The notice is advisory and never changes the selected role. */
    public static function role_notice() {
        $link = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s <span aria-hidden="true">↗</span></a>',
            esc_url( admin_url( 'options-general.php#default_role' ) ),
            esc_html__( 'WordPress settings', 'hmdia-login-registration' )
        );
        ?>
        <div class="sav-role-mismatch" data-sav-role-mismatch role="status" hidden>
            <p><?php
                printf(
                    /* translators: %s: Link to the WordPress general settings screen. */
                    esc_html__( 'Some security plugins may block registration with this role. If new users can’t register, choose the same role in %s.', 'hmdia-login-registration' ),
                    wp_kses( $link, array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ), 'span' => array( 'aria-hidden' => true ) ) )
                );
            ?></p>
            <button type="button" data-sav-role-mismatch-close aria-label="<?php esc_attr_e( 'Close', 'hmdia-login-registration' ); ?>"><span aria-hidden="true">&times;</span></button>
        </div>
        <?php
    }

    private static function custom_form_options( $row ) {
        $implicit_default = ! isset( $row['role'] ) && HMDIA_Registration_Settings::WORDPRESS_DEFAULT_ROLE === HMDIA_Registration_Settings::get( 'registration_role' );
        if ( $implicit_default ) {
            $row['role'] = HMDIA_Registration_Settings::WORDPRESS_DEFAULT_ROLE;
        }
        $roles = array( '' => __( 'Use global role', 'hmdia-login-registration' ) ) + HMDIA_Registration_Settings::registration_role_options();
        $controls = array(
            'approval' => array( __( 'New user approval', 'hmdia-login-registration' ), array(
                '' => __( 'Use global setting', 'hmdia-login-registration' ),
                'open' => __( 'Auto approve', 'hmdia-login-registration' ),
                'admin_approval' => __( 'Require admin approval', 'hmdia-login-registration' ),
            ) ),
            'design' => array( __( 'Design template', 'hmdia-login-registration' ), self::templates() ),
        );
        ?>
        <div class="sav-grid two compact sav-control-grid hmdia-reg-options">
            <label class="sav-field"><span><?php esc_html_e( 'Form name', 'hmdia-login-registration' ); ?></span>
                <input type="text" name="sav[registration_editor][name]" maxlength="80" value="<?php echo esc_attr( $row['name'] ); ?>">
            </label>
            <div class="sav-registration-role-control">
                <label class="sav-field">
                    <span class="sav-option-label-line">
                        <span><?php esc_html_e( 'User role after registration', 'hmdia-login-registration' ); ?></span>
                        <?php HMDIA_Registration_Settings::render_info_help(
                            'registration_form_role',
                            __( 'User role after registration', 'hmdia-login-registration' ),
                            array(
                                __( 'Choose “Use global role” to follow the HMDIA registration setting or “Default” to follow the WordPress New User Default Role.', 'hmdia-login-registration' ),
                                __( 'Editor can manage other users’ content.', 'hmdia-login-registration' ),
                            )
                        ); ?>
                    </span>
                    <select name="sav[registration_editor][role]" data-reg-option="role" data-sav-user-role-select <?php if ( $implicit_default ) : ?>data-sav-inherit-default<?php endif; ?>>
                        <?php if ( ! empty( $row['role'] ) && ! isset( $roles[ $row['role'] ] ) ) : ?>
                            <option selected value="<?php echo esc_attr( $row['role'] ); ?>"><?php esc_html_e( 'Role unavailable. Choose a new role.', 'hmdia-login-registration' ); ?></option>
                        <?php endif; ?>
                        <?php foreach ( $roles as $value => $label ) : ?>
                            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $row['role'] ?? '', $value ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <?php foreach ( $controls as $key => $control ) : ?>
                <label class="sav-field"><span><?php echo esc_html( $control[0] ); ?></span>
                    <select name="sav[registration_editor][<?php echo esc_attr( $key ); ?>]" data-reg-option="<?php echo esc_attr( $key ); ?>">
                        <?php foreach ( $control[1] as $value => $label ) : ?>
                            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $row[ $key ] ?? '', $value ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endforeach; ?>
            <label class="sav-field"><span><?php esc_html_e( 'Redirect after registration', 'hmdia-login-registration' ); ?></span>
                <input type="url" name="sav[registration_editor][redirect]" value="<?php echo esc_attr( $row['redirect'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Leave blank to use global redirects', 'hmdia-login-registration' ); ?>">
            </label>
        </div>
        <?php
    }

    public static function fields() {
        $id = self::active();
        if ( ! $id ) {
            return;
        }
        $row = self::record( $id );
        self::custom_form_options( $row );
        ?>
        <label class="sav-toggle-row">
            <span><?php esc_html_e( 'Pause this form', 'hmdia-login-registration' ); ?></span>
            <span class="sav-switch"><input type="checkbox" name="sav[registration_editor][paused]" value="1" <?php checked( ! empty( $row['paused'] ) ); ?>><i></i></span>
        </label>
        <?php
    }
}
