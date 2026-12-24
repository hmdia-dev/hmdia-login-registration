<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Site-local registration reports derived from current accounts. */
final class HMDIA_Registration_Analytics {
    const ACTION = 'hmdia_registration_analytics';

    public static function init() {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
        add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax_report' ) );
    }

    public static function assets( $hook ) {
        if ( 'toplevel_page_hmdia-registration-settings' !== $hook || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        wp_enqueue_style( 'hmdia-registration-analytics', HMDIA_REGISTRATION_URL . 'assets/css/admin-registration-analytics.css', array( 'hmdia-registration-admin-components' ), HMDIA_REGISTRATION_VERSION );
        wp_enqueue_script( 'hmdia-registration-analytics', HMDIA_REGISTRATION_URL . 'assets/js/admin-registration-analytics.js', array( 'hmdia-registration-admin' ), HMDIA_REGISTRATION_VERSION, true );
        // Date filters are independent of the surrounding settings form and its validation.
        add_action( 'admin_footer', array( __CLASS__, 'filter_form' ) );
    }

    public static function filter_form() {
        echo '<form id="hmdia-analytics-filter" hidden></form>';
    }

    public static function render_tab() {
        ?>
        <button type="button" id="hmdia-analytics-tab" data-sav-users-view="analytics" role="tab" aria-controls="hmdia-analytics-panel" aria-selected="false"><span class="dashicons dashicons-chart-area" aria-hidden="true"></span><span><?php esc_html_e( 'Analytics', 'hmdia-login-registration' ); ?></span></button>
        <?php
    }

    private static function periods() {
        return array(
            '1'      => __( 'Today', 'hmdia-login-registration' ),
            '7'      => __( 'Last 7 days', 'hmdia-login-registration' ),
            '30'     => __( 'Last 30 days', 'hmdia-login-registration' ),
            '90'     => __( 'Last 90 days', 'hmdia-login-registration' ),
            'custom' => __( 'Custom range', 'hmdia-login-registration' ),
        );
    }

    public static function render_panel() {
        $today = current_datetime();
        $cards = array(
            'total'    => array( 'groups', __( 'New registrations', 'hmdia-login-registration' ) ),
            'approved' => array( 'yes-alt', __( 'Approved', 'hmdia-login-registration' ) ),
            'pending'  => array( 'clock', __( 'Pending approval', 'hmdia-login-registration' ) ),
            'rejected' => array( 'dismiss', __( 'Rejected', 'hmdia-login-registration' ) ),
        );
        $groups = array(
            'forms'   => __( 'Registration forms', 'hmdia-login-registration' ),
            'roles'   => __( 'User roles', 'hmdia-login-registration' ),
            'methods' => __( 'Registration methods', 'hmdia-login-registration' ),
            'status'  => __( 'Approval status', 'hmdia-login-registration' ),
        );
        ?>
        <section id="hmdia-analytics-panel" class="sav-users-view-panel hmdia-reg-stats" role="tabpanel" aria-labelledby="hmdia-analytics-tab" data-sav-users-view-panel="analytics" hidden
            data-action="<?php echo esc_attr( self::ACTION ); ?>"
            data-nonce="<?php echo esc_attr( wp_create_nonce( self::ACTION ) ); ?>"
            data-loading="<?php esc_attr_e( 'Loading registration analytics…', 'hmdia-login-registration' ); ?>"
            data-error="<?php esc_attr_e( 'Could not load registration analytics. Please try again.', 'hmdia-login-registration' ); ?>"
            data-date-error="<?php esc_attr_e( 'Choose valid start and end dates up to today.', 'hmdia-login-registration' ); ?>">
            <header class="sav-card hmdia-reg-stats-header">
                <div>
                    <h2><?php esc_html_e( 'Registration analytics', 'hmdia-login-registration' ); ?></h2>
                    <span data-stats-range></span>
                </div>
                <div class="hmdia-reg-stats-filters">
                    <div class="hmdia-reg-stats-period">
                        <select data-stats-period aria-label="<?php esc_attr_e( 'Date range', 'hmdia-login-registration' ); ?>" form="hmdia-analytics-filter">
                            <?php foreach ( self::periods() as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, '30' ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div data-stats-dates hidden>
                        <label><?php esc_html_e( 'From', 'hmdia-login-registration' ); ?>
                            <input type="date" form="hmdia-analytics-filter" data-stats-start value="<?php echo esc_attr( $today->modify( '-29 days' )->format( 'Y-m-d' ) ); ?>" min="1900-01-01" max="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>">
                        </label>
                        <label><?php esc_html_e( 'To', 'hmdia-login-registration' ); ?>
                            <input type="date" form="hmdia-analytics-filter" data-stats-end value="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>" min="1900-01-01" max="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>">
                        </label>
                        <button type="button" class="button button-primary" data-stats-apply><?php esc_html_e( 'Apply', 'hmdia-login-registration' ); ?></button>
                    </div>
                </div>
            </header>
            <div class="hmdia-reg-stats-status">
                <span role="status" data-stats-message></span>
                <button type="button" class="button" data-stats-retry hidden><?php esc_html_e( 'Retry', 'hmdia-login-registration' ); ?></button>
            </div>
            <div data-stats-results hidden>
                <div class="sav-user-directory-metrics">
                    <?php foreach ( $cards as $key => $card ) : ?>
                        <div class="sav-user-metric">
                            <span class="dashicons dashicons-<?php echo esc_attr( $card[0] ); ?>" aria-hidden="true"></span>
                            <div><strong data-stats-count="<?php echo esc_attr( $key ); ?>"></strong><span><?php echo esc_html( $card[1] ); ?></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="hmdia-reg-stats-note"><?php esc_html_e( 'Counts include current site users registered during this period. Roles and approval status reflect their current values. Approved includes automatic approvals.', 'hmdia-login-registration' ); ?></p>
                <p class="sav-card hmdia-reg-stats-empty" data-stats-empty hidden><?php esc_html_e( 'No registrations in this date range.', 'hmdia-login-registration' ); ?></p>
                <div data-stats-charts>
                    <article class="sav-card hmdia-reg-trend">
                        <header>
                            <h3><?php esc_html_e( 'Registrations over time', 'hmdia-login-registration' ); ?></h3>
                            <div>
                                <?php foreach ( array( 'line' => __( 'Line chart', 'hmdia-login-registration' ), 'bar' => __( 'Bar chart', 'hmdia-login-registration' ) ) as $type => $label ) : ?>
                                    <button type="button" data-stats-type="<?php echo esc_attr( $type ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" aria-pressed="<?php echo 'line' === $type ? 'true' : 'false'; ?>">
                                        <span class="dashicons dashicons-chart-<?php echo esc_attr( $type ); ?>" aria-hidden="true"></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </header>
                        <div data-stats-plot aria-hidden="true"></div>
                        <details>
                            <summary><?php esc_html_e( 'View chart data', 'hmdia-login-registration' ); ?></summary>
                            <div class="hmdia-reg-data" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Registration trend data', 'hmdia-login-registration' ); ?>">
                                <table>
                                    <thead><tr><th scope="col"><?php esc_html_e( 'Period', 'hmdia-login-registration' ); ?></th><th scope="col"><?php esc_html_e( 'Registrations', 'hmdia-login-registration' ); ?></th></tr></thead>
                                    <tbody data-stats-table></tbody>
                                </table>
                            </div>
                        </details>
                    </article>
                    <div class="hmdia-reg-groups">
                        <?php foreach ( $groups as $key => $heading ) : ?>
                            <article class="sav-card">
                                <h3><?php echo esc_html( $heading ); ?></h3>
                                <ul data-stats-group="<?php echo esc_attr( $key ); ?>"></ul>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <p class="hmdia-reg-stats-note"><?php esc_html_e( 'Each user is counted once under their primary role. Older accounts and accounts created outside HMDIA may have unrecorded details.', 'hmdia-login-registration' ); ?></p>
                </div>
            </div>
        </section>
        <?php
    }

    private static function date_range() {
        $today  = current_datetime()->setTime( 0, 0 );
        $period = HMDIA_Registration_Security::post_scalar( 'period', 8 );
        if ( ! isset( self::periods()[ $period ] ) ) {
            return false;
        }
        if ( 'custom' !== $period ) {
            return array( $today->modify( '-' . ( (int) $period - 1 ) . ' days' ), $today );
        }

        $range = array();
        foreach ( array( 'start', 'end' ) as $key ) {
            $value = HMDIA_Registration_Security::post_scalar( $key, 10 );
            if ( ! is_string( $value ) || ! preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value ) || $value < '1900-01-01' ) {
                return false;
            }
            $date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $today->getTimezone() );
            if ( ! $date || $date->format( 'Y-m-d' ) !== $value || $date > $today ) {
                return false;
            }
            $range[] = $date;
        }
        return $range[0] <= $range[1] ? $range : false;
    }

    public static function ajax_report() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( self::ACTION, 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Could not load registration analytics. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        $range = self::date_range();
        if ( ! $range ) {
            wp_send_json_error( array( 'message' => __( 'Choose valid start and end dates up to today.', 'hmdia-login-registration' ) ), 400 );
        }
        wp_send_json_success( self::report( $range[0], $range[1] ) );
    }

    /** WordPress stores user_registered in UTC. Keep exact seconds across clock changes. */
    private static function utc_parts( $stamp ) {
        return array_combine(
            array( 'year', 'month', 'day', 'hour', 'minute', 'second' ),
            explode( '-', gmdate( 'Y-m-d-H-i-s', $stamp ) )
        );
    }

    /** Keep the chart bounded for multi-year ranges and include empty intervals. */
    private static function timeline( $start, $end ) {
        $days = $start->diff( $end )->days;
        $points = array();
        if ( 0 === $days ) {
            // Both occurrences of a repeated local hour belong to the same clock label.
            $today = current_datetime();
            $last = $today->format( 'Y-m-d' ) === $end->format( 'Y-m-d' ) ? (int) $today->format( 'G' ) : 23;
            for ( $hour = 0; $hour <= $last; $hour++ ) {
                $points[ $hour ] = array( 'label' => sprintf( '%02d:00', $hour ), 'count' => 0 );
            }
            return array( 'G', $points );
        }

        $cursor = $start;
        $key = 'Y-m-d';
        $label = 'M j';
        $step = '+1 day';
        if ( $days > 3650 ) {
            $cursor = $start->setDate( (int) $start->format( 'Y' ), 1, 1 );
            $key = 'Y';
            $label = 'Y';
            $step = '+1 year';
        } elseif ( $days > 120 ) {
            $cursor = $start->modify( 'first day of this month' );
            $key = 'Y-m';
            $label = 'M Y';
            $step = '+1 month';
        }
        for ( ; $cursor->format( 'Y-m-d' ) <= $end->format( 'Y-m-d' ); $cursor = $cursor->modify( $step ) ) {
            $points[ $cursor->format( $key ) ] = array(
                'label' => wp_date( $label, $cursor->getTimestamp(), $cursor->getTimezone() ),
                'count' => 0,
            );
        }
        return array( $key, $points );
    }

    /** Increment a labeled bucket without returning any individual account data. */
    private static function increment( &$group, $key, $label ) {
        if ( ! isset( $group[ $key ] ) ) {
            $group[ $key ] = array( 'label' => $label, 'count' => 0 );
        }
        ++$group[ $key ]['count'];
    }

    private static function report( $start, $end ) {
        $zone = $start->getTimezone();
        $args = array(
            'blog_id'    => get_current_blog_id(),
            'fields'     => array( 'ID', 'user_registered' ),
            'date_query' => array(
                array(
                    'column'    => 'user_registered',
                    'after'     => self::utc_parts( $start->getTimestamp() ),
                    'before'    => self::utc_parts( $end->modify( '+1 day' )->setTime( 0, 0 )->getTimestamp() - 1 ),
                    'inclusive' => true,
                ),
            ),
        );
        $forms = HMDIA_Registration_Forms::choices();
        $form_key = HMDIA_Registration_Forms::meta_key( 'form_id' );
        $method_key = HMDIA_Registration_Forms::meta_key( 'method' );
        $roles = array_map( 'translate_user_role', wp_roles()->get_names() );
        $missing = __( 'Not recorded', 'hmdia-login-registration' );
        $methods = array(
            'password'    => __( 'Email & Password', 'hmdia-login-registration' ),
            'email_code'  => __( 'Email OTP', 'hmdia-login-registration' ),
            'magic_link'  => __( 'Magic Link', 'hmdia-login-registration' ),
            'sms_code'    => __( 'SMS OTP', 'hmdia-login-registration' ),
            'google'      => __( 'Google Sign-In', 'hmdia-login-registration' ),
            'wordpress'   => __( 'WordPress', 'hmdia-login-registration' ),
            'woocommerce' => __( 'WooCommerce', 'hmdia-login-registration' ),
        );
        $statuses = array(
            'auto'     => __( 'Auto-approved', 'hmdia-login-registration' ),
            'approved' => __( 'Approved by admin', 'hmdia-login-registration' ),
            'pending'  => __( 'Pending approval', 'hmdia-login-registration' ),
            'rejected' => __( 'Rejected', 'hmdia-login-registration' ),
            'unknown'  => $missing,
        );
        list( $bucket, $points ) = self::timeline( $start, $end );
        $groups = array( 'forms' => array(), 'roles' => array(), 'methods' => array(), 'status' => array() );
        $total = 0;
        $utc = new DateTimeZone( 'UTC' );
        foreach ( HMDIA_Registration_Settings::user_directory_batches( $args ) as $batch ) {
            $ids = wp_list_pluck( $batch, 'ID' );
            $release = array();
            if ( ! wp_using_ext_object_cache() ) {
                // Drop only the local metadata entries primed by this page of results.
                $release = array_keys( wp_cache_get_multiple( $ids, 'user_meta' ), false, true );
            }
            update_meta_cache( 'user', $ids );
            foreach ( $batch as $row ) {
                $date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $row->user_registered, $utc );
                if ( ! $date ) {
                    continue;
                }
                $index = $date->setTimezone( $zone )->format( $bucket );
                if ( ! isset( $points[ $index ] ) ) {
                    continue;
                }
                ++$points[ $index ]['count'];
                ++$total;

                $id = (int) $row->ID;
                $user = new WP_User( $row );
                $role = reset( $user->roles );
                self::increment( $groups['roles'], $role, $roles[ $role ] ?? __( 'No role', 'hmdia-login-registration' ) );

                $form = get_user_meta( $id, $form_key, true );
                $has_form = is_scalar( $form ) && preg_match( '/\A[0-9]+\z/', (string) $form );
                if ( ! $has_form ) {
                    self::increment( $groups['forms'], 'unknown', $missing );
                } elseif ( isset( $forms[ $form ] ) ) {
                    self::increment( $groups['forms'], $form, $forms[ $form ] );
                } else {
                    self::increment( $groups['forms'], 'deleted', __( 'Deleted forms', 'hmdia-login-registration' ) );
                }

                $method = get_user_meta( $id, $method_key, true );
                $method = is_string( $method ) && isset( $methods[ $method ] ) ? $method : 'unknown';
                self::increment( $groups['methods'], $method, $methods[ $method ] ?? $missing );

                $status = HMDIA_Registration_Registration_Access::status( $id );
                if ( '' === $status && $has_form ) {
                    $status = 'auto';
                } elseif ( ! in_array( $status, array( 'approved', 'pending', 'rejected' ), true ) ) {
                    $status = 'unknown';
                }
                self::increment( $groups['status'], $status, $statuses[ $status ] );
            }
            if ( $release ) {
                wp_cache_delete_multiple( $release, 'user_meta' );
            }
        }

        $approval = $groups['status'];
        foreach ( $groups as $key => $group ) {
            usort( $group, static function ( $a, $b ) {
                return $b['count'] <=> $a['count'];
            } );
            $groups[ $key ] = $group;
        }
        $format = get_option( 'date_format' );
        $range = wp_date( $format, $start->getTimestamp(), $zone );
        if ( $start < $end ) {
            $range .= ' – ' . wp_date( $format, $end->getTimestamp(), $zone );
        }

        return array(
            'range'  => $range,
            'status' => sprintf(
                /* translators: 1: Localized account count, 2: Date range. */
                _n( '%1$s registration · %2$s', '%1$s registrations · %2$s', $total, 'hmdia-login-registration' ),
                number_format_i18n( $total ), $range
            ),
            'cards'  => array(
                'total'    => $total,
                'approved' => ( $approval['approved']['count'] ?? 0 ) + ( $approval['auto']['count'] ?? 0 ),
                'pending'  => $approval['pending']['count'] ?? 0,
                'rejected' => $approval['rejected']['count'] ?? 0,
            ),
            'groups' => $groups,
            'trend'  => array_values( $points ),
        );
    }
}
