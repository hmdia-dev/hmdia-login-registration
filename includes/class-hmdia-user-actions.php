<?php
/**
 * Registered account exports and bulk review for the user directory.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class HMDIA_Registration_User_Actions {
    private const EXPORT = 'hmdia_registration_export_users';
    private const REVIEW = 'hmdia_registration_review_users';
    private const REVIEW_BATCH = 5;

    public static function init() {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
        add_action( 'admin_post_' . self::EXPORT, array( __CLASS__, 'export_csv' ) );
        add_action( 'wp_ajax_' . self::REVIEW, array( __CLASS__, 'review' ) );
    }

    private static function can_export() {
        return current_user_can( 'manage_options' ) && current_user_can( 'list_users' ) && current_user_can( 'export' );
    }

    private static function can_review() {
        return current_user_can( 'manage_options' ) && current_user_can( 'edit_users' );
    }

    public static function assets( $hook ) {
        if ( 'toplevel_page_hmdia-registration-settings' !== $hook || ( ! self::can_export() && ! self::can_review() ) ) {
            return;
        }

        $handle = 'hmdia-registration-user-actions';
        wp_enqueue_style( $handle, HMDIA_REGISTRATION_URL . 'assets/css/admin-user-actions.css', array( 'hmdia-registration-admin-components' ), HMDIA_REGISTRATION_VERSION );
        wp_enqueue_script( $handle, HMDIA_REGISTRATION_URL . 'assets/js/admin-user-actions.js', array( 'hmdia-registration-admin' ), HMDIA_REGISTRATION_VERSION, true );
        wp_localize_script( $handle, 'HMDIA_User_Actions', array(
            'action'       => self::REVIEW,
            'nonce'        => self::can_review() ? wp_create_nonce( self::REVIEW ) : '',
            'batch'        => self::REVIEW_BATCH,
            'selectPage'   => __( 'Select all registered users on this page', 'hmdia-login-registration' ),
            /* translators: %s: username. */
            'selectUser'   => __( 'Select %s', 'hmdia-login-registration' ),
            /* translators: %d: number of selected accounts. */
            'selected'     => __( 'Selected users (%d)', 'hmdia-login-registration' ),
            /* translators: %d: pending registrations selected. */
            'approve'      => __( 'Approve pending registrations (%d)?', 'hmdia-login-registration' ),
            /* translators: %d: pending registrations selected. */
            'reject'       => __( 'Reject pending registrations (%d)?', 'hmdia-login-registration' ),
            'approveNote'  => __( 'These users will be able to sign in. Approval emails will be sent according to your email settings.', 'hmdia-login-registration' ),
            'rejectNote'   => __( 'These accounts will remain saved and unable to sign in. Rejection emails will be sent according to your email settings.', 'hmdia-login-registration' ),
            /* translators: 1: processed count, 2: total count. */
            'progress'     => __( 'Reviewing registrations (%1$d of %2$d)…', 'hmdia-login-registration' ),
            /* translators: 1: approval count, 2: skipped count. */
            'approved'     => __( 'Approved %1$d. Skipped %2$d.', 'hmdia-login-registration' ),
            /* translators: 1: rejection count, 2: skipped count. */
            'rejected'     => __( 'Rejected %1$d. Skipped %2$d.', 'hmdia-login-registration' ),
            'error'        => __( 'Review interrupted. Check the updated user list before trying again.', 'hmdia-login-registration' ),
            'columnsError' => __( 'Select at least one column.', 'hmdia-login-registration' ),
            'dateError'    => __( 'Choose an end date on or after the start date.', 'hmdia-login-registration' ),
            'verification' => __( 'Choose another filter. Unverified signups do not have registered accounts.', 'hmdia-login-registration' ),
        ) );
        add_action( 'admin_footer', array( __CLASS__, 'render' ) );
    }

    private static function statuses() {
        return array(
            'approved' => __( 'Approved by admin', 'hmdia-login-registration' ),
            'auto'     => __( 'Auto-approved', 'hmdia-login-registration' ),
            'pending'  => __( 'Pending approval', 'hmdia-login-registration' ),
            'rejected' => __( 'Rejected', 'hmdia-login-registration' ),
            'unknown'  => __( 'Not recorded', 'hmdia-login-registration' ),
        );
    }

    private static function columns() {
        return array(
            'username'   => __( 'Username', 'hmdia-login-registration' ),
            'first_name' => __( 'First name', 'hmdia-login-registration' ),
            'last_name'  => __( 'Last name', 'hmdia-login-registration' ),
            'email'      => __( 'Email address', 'hmdia-login-registration' ),
            'phone'      => __( 'Phone number', 'hmdia-login-registration' ),
            'role'       => __( 'User role', 'hmdia-login-registration' ),
            'date'       => __( 'Registration date', 'hmdia-login-registration' ),
            'form'       => __( 'Registration form', 'hmdia-login-registration' ),
            'status'     => __( 'Approval status', 'hmdia-login-registration' ),
        );
    }

    /** Only expose named, visible field definitions. Values come from registration snapshots. */
    private static function custom_columns( $forms ) {
        $columns = array();
        foreach ( $forms as $form_id => $name ) {
            $settings = HMDIA_Registration_Forms::settings_for( $form_id );
            foreach ( $settings['reg_custom_fields'] ?? array() as $field ) {
                $key = $field['key'] ?? '';
                $label = $field['label'] ?? '';
                $type = $field['type'] ?? '';
                if ( ! $key || ! $label || ! in_array( $type, HMDIA_Registration_Registration_Fields::allowed_types(), true ) || 'hidden' === $type
                    || in_array( $key, HMDIA_Registration_Field_Keys::reserved( 'registration' ), true )
                    || preg_match( '/password|passkey|secret|token|(?:^|[\W_])(?:otp|totp|2fa|recovery|verification.code)(?:$|[\W_])/i', $key . ' ' . $label . ' ' . ( $field['public_key'] ?? '' ) ) ) {
                    continue;
                }
                $columns[ 'custom_' . $form_id . '_' . $key ] = array(
                    'form'   => (string) $form_id,
                    'key'    => 'custom:' . $key,
                    'type'   => $type,
                    'label'  => $label,
                    'header' => $name . ' / ' . $label,
                );
            }
        }
        return $columns;
    }

    /** Keep transient selections and export filters outside the settings form. */
    public static function render() {
        ?>
        <div id="hmdia-user-tools" hidden>
            <?php if ( self::can_export() ) : ?>
                <button type="button" class="button" data-hmdia-export-open><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Export CSV', 'hmdia-login-registration' ); ?></button>
            <?php endif; ?>
            <div class="hmdia-user-bulk" hidden>
                <strong data-hmdia-user-count aria-live="polite"></strong>
                <?php if ( self::can_review() ) : ?>
                    <button type="button" class="button button-primary" data-hmdia-review="approve"><?php esc_html_e( 'Approve', 'hmdia-login-registration' ); ?></button>
                    <button type="button" class="button hmdia-user-reject" data-hmdia-review="reject"><?php esc_html_e( 'Reject', 'hmdia-login-registration' ); ?></button>
                <?php endif; ?>
                <button type="button" class="button" data-hmdia-clear-users><?php esc_html_e( 'Clear selection', 'hmdia-login-registration' ); ?></button>
            </div>
            <p class="hmdia-user-result" role="status" tabindex="-1" hidden></p>
        </div>
        <?php if ( self::can_review() ) : ?>
            <dialog id="hmdia-registration-review" class="hmdia-user-dialog" aria-labelledby="hmdia-review-title" aria-describedby="hmdia-review-text">
                <h2 id="hmdia-review-title"></h2>
                <p id="hmdia-review-text"></p>
                <div class="hmdia-user-footer">
                    <button type="button" class="button" data-hmdia-close autofocus><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button>
                    <button type="button" class="button button-primary" data-hmdia-confirm-review></button>
                </div>
            </dialog>
        <?php endif;
        if ( self::can_export() ) {
            self::export_dialog();
        }
    }

    private static function export_dialog() {
        $forms  = HMDIA_Registration_Forms::choices();
        $custom = self::custom_columns( $forms );
        $roles  = array_map( 'translate_user_role', wp_roles()->get_names() );
        $filters = array(
            'form_id' => array( __( 'Registration form', 'hmdia-login-registration' ), $forms + array(
                'unknown' => __( 'Not recorded', 'hmdia-login-registration' ),
                'deleted' => __( 'Deleted form', 'hmdia-login-registration' ),
            ) ),
            'role'    => array( __( 'User role', 'hmdia-login-registration' ), $roles ),
            'status'  => array( __( 'Approval status', 'hmdia-login-registration' ), self::statuses() ),
        );
        ?>
        <dialog id="hmdia-user-export" class="hmdia-user-dialog" aria-labelledby="hmdia-export-title">
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT ); ?>">
                <?php wp_nonce_field( self::EXPORT, 'hmdia_export_nonce', false ); ?>
                <input type="hidden" name="ids">
                <input type="hidden" name="columns">
                <h2 id="hmdia-export-title"><?php esc_html_e( 'Export registered users', 'hmdia-login-registration' ); ?></h2>
                <div class="hmdia-user-options">
                    <label><?php esc_html_e( 'Users', 'hmdia-login-registration' ); ?>
                        <select name="scope" autofocus>
                            <option value="all"><?php esc_html_e( 'All registered users', 'hmdia-login-registration' ); ?></option>
                            <option value="selected"><?php esc_html_e( 'Selected users', 'hmdia-login-registration' ); ?></option>
                            <option value="filtered"><?php esc_html_e( 'Filtered users', 'hmdia-login-registration' ); ?></option>
                        </select>
                    </label>
                    <p><?php esc_html_e( 'Signups awaiting verification have no registered account and are excluded.', 'hmdia-login-registration' ); ?></p>
                    <fieldset class="hmdia-export-filters" hidden disabled>
                        <label><?php esc_html_e( 'Search users', 'hmdia-login-registration' ); ?><input type="search" name="search" maxlength="80"></label>
                        <label><?php esc_html_e( 'Directory filter', 'hmdia-login-registration' ); ?><select name="filter"></select></label>
                        <?php foreach ( $filters as $field => $options ) : ?>
                            <label><?php echo esc_html( $options[0] ); ?>
                                <select name="<?php echo esc_attr( $field ); ?>">
                                    <option value=""><?php esc_html_e( 'All', 'hmdia-login-registration' ); ?></option>
                                    <?php foreach ( $options[1] as $id => $title ) : ?>
                                        <option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endforeach; ?>
                        <label><?php esc_html_e( 'Registered from', 'hmdia-login-registration' ); ?><input type="date" name="start"></label>
                        <label><?php esc_html_e( 'Registered through', 'hmdia-login-registration' ); ?><input type="date" name="end"></label>
                    </fieldset>
                    <fieldset>
                        <legend><?php esc_html_e( 'Columns', 'hmdia-login-registration' ); ?></legend>
                        <div class="hmdia-export-columns">
                            <?php foreach ( self::columns() as $id => $title ) : ?>
                                <label><input type="checkbox" value="<?php echo esc_attr( $id ); ?>" <?php checked( 'phone' !== $id ); ?>><?php echo esc_html( $title ); ?></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <?php if ( $custom ) : ?>
                        <details>
                            <summary><?php esc_html_e( 'Custom registration fields', 'hmdia-login-registration' ); ?></summary>
                            <?php $previous = null; foreach ( $custom as $id => $column ) : ?>
                                <?php if ( $previous !== $column['form'] ) : ?>
                                    <strong><?php echo esc_html( $forms[ $column['form'] ] ); ?></strong>
                                    <?php $previous = $column['form']; ?>
                                <?php endif; ?>
                                <label><input type="checkbox" value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $column['label'] ); ?></label>
                            <?php endforeach; ?>
                        </details>
                    <?php endif; ?>
                </div>
                <div class="hmdia-user-footer">
                    <span role="alert"></span>
                    <button type="button" class="button" data-hmdia-close><?php esc_html_e( 'Cancel', 'hmdia-login-registration' ); ?></button>
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Export CSV', 'hmdia-login-registration' ); ?></button>
                </div>
            </form>
        </dialog>
        <?php
    }

    private static function selected_ids( $limit ) {
        $ids = explode( ',', HMDIA_Registration_Security::post_scalar( 'ids', 21 * $limit ) ?? '' );
        $ids = array_map( array( 'HMDIA_Registration_Security', 'positive_id' ), $ids );
        if ( count( $ids ) > $limit || in_array( 0, $ids, true ) || count( array_unique( $ids ) ) !== count( $ids ) ) {
            HMDIA_Registration_Security::reject_input();
        }
        return $ids;
    }

    public static function review() {
        if ( ! self::can_review() || ! wp_verify_nonce( HMDIA_Registration_Security::post_scalar( 'nonce', 128 ) ?? '', self::REVIEW ) ) {
            wp_send_json_error( null, 403 );
        }
        $decision = HMDIA_Registration_Security::post_scalar( 'decision', 8 );
        if ( ! in_array( $decision, array( 'approve', 'reject' ), true ) ) {
            HMDIA_Registration_Security::reject_input();
        }
        $changed = 0;
        foreach ( self::selected_ids( self::REVIEW_BATCH ) as $id ) {
            if ( ! HMDIA_Registration_Settings::can_manage_target_user( $id )
                || ( is_multisite() && ! is_user_member_of_blog( $id, get_current_blog_id() ) )
                || ! HMDIA_Registration_Registration_Access::is_pending( $id ) ) {
                continue;
            }
            $result = HMDIA_Registration_Registration_Access::apply_decision( $id, $decision, true );
            if ( ! is_wp_error( $result ) ) {
                ++$changed;
            }
        }
        wp_send_json_success( array( 'changed' => $changed ) );
    }

    private static function filters( $forms, $roles, $statuses ) {
        $scope = HMDIA_Registration_Security::post_scalar( 'scope', 10 );
        if ( ! in_array( $scope, array( 'all', 'selected', 'filtered' ), true ) ) {
            HMDIA_Registration_Security::reject_input();
        }
        $filters = array_fill_keys( array( 'search', 'start', 'end', 'role', 'status', 'form_id' ), '' );
        $filters['filter'] = 'all';
        $filters['ids']    = 'selected' === $scope ? self::selected_ids( 10000 ) : array();
        if ( 'filtered' !== $scope ) {
            return $filters;
        }

        $filters['search'] = trim( wp_check_invalid_utf8( HMDIA_Registration_Security::post_scalar( 'search', 320 ) ?? '' ) );
        $choices = array(
            'form_id' => array_keys( $forms + array( 'unknown' => '', 'deleted' => '' ) ),
            'role'    => array_keys( $roles ),
            'status'  => array_keys( $statuses ),
            'filter'  => array( 'all', 'new', 'online', 'active', 'pending' ),
        );
        foreach ( $choices as $field => $options ) {
            $value = HMDIA_Registration_Security::post_scalar( $field, 190 );
            if ( null === $value || ( '' === $value ? 'filter' === $field : ! in_array( $value, array_map( 'strval', $options ), true ) ) ) {
                HMDIA_Registration_Security::reject_input();
            }
            $filters[ $field ] = $value;
        }
        foreach ( array( 'start', 'end' ) as $name ) {
            $date = HMDIA_Registration_Security::post_scalar( $name, 10 ) ?? '';
            if ( '' !== $date ) {
                if ( ! preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $date ) ) {
                    HMDIA_Registration_Security::reject_input();
                }
                $day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
                if ( ! $day || $day->format( 'Y-m-d' ) !== $date ) {
                    HMDIA_Registration_Security::reject_input();
                }
                $filters[ $name ] = $date;
            }
        }
        if ( '' !== $filters['end'] && $filters['end'] < $filters['start'] ) {
            HMDIA_Registration_Security::reject_input();
        }
        return $filters;
    }

    private static function fold( $text ) {
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
    }

    private static function row( $account, $filters, $forms, $roles, $statuses, $custom ) {
        $id = (int) $account->ID;
        $form = get_user_meta( $id, HMDIA_Registration_Forms::meta_key( 'form_id' ), true );
        $form = is_scalar( $form ) && preg_match( '/\A[0-9]+\z/', (string) $form ) ? (string) $form : 'unknown';
        if ( 'unknown' !== $form && ! isset( $forms[ $form ] ) ) {
            $form = 'deleted';
        }
        $status = HMDIA_Registration_Registration_Access::status( $id );
        if ( '' === $status ) {
            $status = 'unknown' === $form ? 'unknown' : 'auto';
        } elseif ( ! in_array( $status, array( 'approved', 'pending', 'rejected' ), true ) ) {
            $status = 'unknown';
        }
        if ( ( '' !== $filters['form_id'] && $form !== $filters['form_id'] )
            || ( '' !== $filters['status'] && $status !== $filters['status'] )
            || ( 'pending' === $filters['filter'] && 'pending' !== $status ) ) {
            return null;
        }

        $registered = strtotime( $account->user_registered . ' UTC' );
        $date = $registered ? wp_date( 'Y-m-d H:i:s', $registered ) : '';
        $day  = substr( $date, 0, 10 );
        if ( $day < $filters['start'] || ( '' !== $filters['end'] && ( '' === $day || $day > $filters['end'] ) ) ) {
            return null;
        }
        $recent = time() - 30 * DAY_IN_SECONDS;
        if ( 'new' === $filters['filter'] && $registered < $recent ) {
            return null;
        }
        if ( in_array( $filters['filter'], array( 'active', 'online' ), true ) ) {
            $state = HMDIA_Registration_Settings::user_session_state( $id );
            if ( 'online' === $filters['filter'] ? ! $state['online'] : max( $state['last_activity'], $state['last_login'] ) < $recent ) {
                return null;
            }
        }

        $user = new WP_User( $account );
        if ( '' !== $filters['role'] && ! in_array( $filters['role'], $user->roles, true ) ) {
            return null;
        }
        $names = array();
        foreach ( $user->roles as $role ) {
            $names[] = $roles[ $role ] ?? ucwords( str_replace( '_', ' ', $role ) );
        }
        $role_label = $names ? implode( ', ', $names ) : __( 'No role', 'hmdia-login-registration' );
        $text = implode( ' ', array( $account->display_name, $account->user_login, $account->user_email, $role_label ) );
        if ( '' !== $filters['search'] && false === strpos( self::fold( $text ), self::fold( $filters['search'] ) ) ) {
            return null;
        }
        $row = array(
            'username'   => $account->user_login,
            'first_name' => get_user_meta( $id, 'first_name', true ),
            'last_name'  => get_user_meta( $id, 'last_name', true ),
            'email'      => $account->user_email,
            'phone'      => get_user_meta( $id, 'hmdia_registration_phone', true ),
            'role'       => $role_label,
            'date'       => $date,
            'form'       => $forms[ $form ] ?? ( 'unknown' === $form ? $statuses['unknown'] : __( 'Deleted form', 'hmdia-login-registration' ) ),
            'status'     => $statuses[ $status ] ?? $statuses['unknown'],
        );
        if ( $custom && ( 'unknown' !== $form || ! is_multisite() ) ) {
            $snapshot = HMDIA_Registration_Registration_Fields::registration_snapshot( $id );
            foreach ( $custom as $key => $column ) {
                // Snapshots from before multiple forms belong to the original registration fields.
                if ( $column['form'] !== ( 'unknown' === $form ? '0' : $form ) ) {
                    continue;
                }
                $entry = $snapshot[ $column['key'] ] ?? null;
                if ( ! is_array( $entry ) || ( $entry['type'] ?? '' ) !== $column['type'] || ! isset( $entry['value'] ) || '' === $entry['value'] ) {
                    continue;
                }
                if ( 'file' === $column['type'] ) {
                    $row[ $key ] = sanitize_file_name( $entry['value']['name'] ?? '' );
                    continue;
                }
                $formatted   = HMDIA_Registration_Registration_Fields::format_registration_value( $column['type'], $entry['value'] );
                $row[ $key ] = $formatted['text'];
            }
        }
        return $row;
    }

    /** Apply the same spreadsheet protection to column labels and user data. */
    private static function csv_cell( $value ) {
        $text = is_scalar( $value ) ? wp_check_invalid_utf8( (string) $value ) : '';
        $text = str_replace( "\0", '', $text );
        if ( preg_match( '/\A(?:[\t\r\n]|[\s\x00-\x1f\p{Z}\p{Cf}]*[=+@\-\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}])/u', $text ) ) {
            return "'" . $text;
        }
        return $text;
    }

    public static function export_csv() {
        if ( ! self::can_export() || ! wp_verify_nonce( HMDIA_Registration_Security::post_scalar( 'hmdia_export_nonce', 128 ) ?? '', self::EXPORT ) ) {
            wp_die( esc_html__( 'You cannot export users. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        $forms    = HMDIA_Registration_Forms::choices();
        $roles    = array_map( 'translate_user_role', wp_roles()->get_names() );
        $statuses = self::statuses();
        $filters  = self::filters( $forms, $roles, $statuses );
        $custom   = self::custom_columns( $forms );
        $all      = self::columns() + wp_list_pluck( $custom, 'header' );
        $keys     = explode( ',', HMDIA_Registration_Security::post_scalar( 'columns', 80 * count( $all ) ) ?? '', count( $all ) + 1 );
        $columns  = array_intersect_key( $all, array_flip( $keys ) );
        if ( ! $columns || count( $columns ) !== count( $keys ) ) {
            HMDIA_Registration_Security::reject_input();
        }
        $custom = array_intersect_key( $custom, $columns );
        $args = array(
            'blog_id' => get_current_blog_id(),
            'fields'  => array( 'ID', 'user_registered', 'user_login', 'user_email', 'display_name' ),
        );
        if ( $filters['ids'] ) {
            $args['include'] = $filters['ids'];
        }

        $output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        if ( ! $output ) {
            wp_die( esc_html__( 'Could not open the CSV download.', 'hmdia-login-registration' ) );
        }
        nocache_headers();
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="hmdia-users-' . gmdate( 'Y-m-d' ) . '.csv"' );
        fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        fputcsv( $output, array_map( array( __CLASS__, 'csv_cell' ), $columns ), ',', '"', '' );

        foreach ( HMDIA_Registration_Settings::user_directory_batches( $args ) as $batch ) {
            $ids = wp_list_pluck( $batch, 'ID' );
            $added = array();
            if ( ! wp_using_ext_object_cache() ) {
                $added = array_keys( wp_cache_get_multiple( $ids, 'user_meta' ), false, true );
            }
            update_meta_cache( 'user', $ids );
            foreach ( $batch as $account ) {
                $row = self::row( $account, $filters, $forms, $roles, $statuses, $custom );
                if ( null !== $row ) {
                    $cells = array();
                    foreach ( $columns as $key => $label ) {
                        $cells[] = self::csv_cell( $row[ $key ] ?? '' );
                    }
                    fputcsv( $output, $cells, ',', '"', '' );
                }
            }
            if ( $added ) {
                wp_cache_delete_multiple( $added, 'user_meta' );
            }
        }
        fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }
}
