<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Shared reporting calendar. Preset boundaries use WordPress site time. */
final class HMDIA_Registration_Date_Range {
    const HANDLE = 'hmdia-registration-date-range';

    public static function enqueue() {
        wp_enqueue_style( self::HANDLE, HMDIA_REGISTRATION_URL . 'assets/css/admin-date-range.css', array( 'hmdia-registration-admin' ), HMDIA_REGISTRATION_VERSION );
        wp_enqueue_script( self::HANDLE, HMDIA_REGISTRATION_URL . 'assets/js/admin-date-range.js', array(), HMDIA_REGISTRATION_VERSION, true );
        wp_localize_script( self::HANDLE, 'HMDIA_Registration_Date_Text', array(
            'today' => current_datetime()->format( 'Y-m-d' ),
            'week_start' => (int) get_option( 'start_of_week', 0 ),
            'months' => array_map( static function ( $month ) { return wp_date( 'F', gmmktime( 12, 0, 0, $month, 15, 2020 ), new DateTimeZone( 'UTC' ) ); }, range( 1, 12 ) ),
            'weekdays' => array( __( 'Sun', 'hmdia-login-registration' ), __( 'Mon', 'hmdia-login-registration' ), __( 'Tue', 'hmdia-login-registration' ), __( 'Wed', 'hmdia-login-registration' ), __( 'Thu', 'hmdia-login-registration' ), __( 'Fri', 'hmdia-login-registration' ), __( 'Sat', 'hmdia-login-registration' ) ),
            'presets' => self::periods(),
            'apply' => __( 'Apply', 'hmdia-login-registration' ),
            'cancel' => __( 'Cancel', 'hmdia-login-registration' ),
            'from' => __( 'Start date', 'hmdia-login-registration' ),
            'to' => __( 'End date', 'hmdia-login-registration' ),
            'date_range' => __( 'Date range', 'hmdia-login-registration' ),
            'previous_month' => __( 'Previous month', 'hmdia-login-registration' ),
            'next_month' => __( 'Next month', 'hmdia-login-registration' ),
            'select_date' => __( 'Select date', 'hmdia-login-registration' ),
            'range_error' => __( 'Choose a valid date range.', 'hmdia-login-registration' ),
        ) );
    }

    public static function periods() {
        return array(
            'today' => __( 'Today', 'hmdia-login-registration' ), '7' => __( 'Last 7 Days', 'hmdia-login-registration' ), 'this_month' => __( 'This Month', 'hmdia-login-registration' ), '12_months' => __( 'Last 12 Months', 'hmdia-login-registration' ),
            'yesterday' => __( 'Yesterday', 'hmdia-login-registration' ), '30' => __( 'Last 30 Days', 'hmdia-login-registration' ), 'last_month' => __( 'Last Month', 'hmdia-login-registration' ), 'this_year' => __( 'This Year', 'hmdia-login-registration' ),
            'this_week' => __( 'This Week', 'hmdia-login-registration' ), '60' => __( 'Last 60 Days', 'hmdia-login-registration' ), '3_months' => __( 'Last 3 Months', 'hmdia-login-registration' ), 'last_year' => __( 'Last Year', 'hmdia-login-registration' ),
            'last_week' => __( 'Last Week', 'hmdia-login-registration' ), '90' => __( 'Last 90 Days', 'hmdia-login-registration' ), '6_months' => __( 'Last 6 Months', 'hmdia-login-registration' ), 'all' => __( 'All Available', 'hmdia-login-registration' ), 'custom' => __( 'Custom range', 'hmdia-login-registration' ),
        );
    }

    /** Resolve a fixed preset. Each report supplies its own earliest available date. */
    public static function preset( $period, $today ) {
        $first = $today; $last = $today;
        if ( in_array( $period, array( '7', '30', '60', '90' ), true ) ) { $first = $today->modify( '-' . ( (int) $period - 1 ) . ' days' ); }
        elseif ( 'yesterday' === $period ) { $first = $today->modify( '-1 day' ); $last = $first; }
        elseif ( 'this_week' === $period || 'last_week' === $period ) {
            $delta = ( (int) $today->format( 'w' ) - (int) get_option( 'start_of_week', 0 ) + 7 ) % 7;
            $first = $today->modify( '-' . $delta . ' days' );
            if ( 'last_week' === $period ) { $last = $first->modify( '-1 day' ); $first = $first->modify( '-7 days' ); }
        } elseif ( 'this_month' === $period ) { $first = $today->modify( 'first day of this month' ); }
        elseif ( 'last_month' === $period ) { $first = $today->modify( 'first day of last month' ); $last = $today->modify( 'last day of last month' ); }
        elseif ( 'this_year' === $period ) { $first = $today->setDate( (int) $today->format( 'Y' ), 1, 1 ); }
        elseif ( 'last_year' === $period ) { $first = $today->setDate( (int) $today->format( 'Y' ) - 1, 1, 1 ); $last = $first->setDate( (int) $first->format( 'Y' ), 12, 31 ); }
        elseif ( preg_match( '/\A(3|6|12)_months\z/D', $period, $match ) ) { $first = $today->modify( 'first day of this month' )->modify( '-' . ( (int) $match[1] - 1 ) . ' months' ); }
        return array( $first, $last );
    }
}
