<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Advisory only. Never change the host's memory limit. */
final class HMDIA_Registration_Memory_Notice {
    public static function bootstrap() {
        // Sample before WordPress raises the limit for dashboard requests.
        if ( ! function_exists( 'ini_get' ) ) {
            return;
        }
        $limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
        if ( $limit > 0 && $limit < 64 * MB_IN_BYTES ) {
            add_action( 'admin_notices', static function () use ( $limit ) {
                self::render( $limit );
            } );
        }
    }

    private static function render( $limit ) {
        $screen = get_current_screen();
        if ( ! $screen || ! in_array( $screen->id, array( 'toplevel_page_hmdia-registration-settings', 'admin_page_hmdia-registration-setup-wizard' ), true ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $message = sprintf(
            /* translators: %s: PHP memory limit at startup, for example 48 MB. */
            __( 'The PHP memory limit at startup is %s. Some forms may fail to load. Ask your host to raise the limit to at least 64 MB, then check your forms while signed out.', 'hmdia-login-registration' ),
            size_format( $limit, 1 )
        );
        echo '<div class="notice notice-warning hmdia-registration-admin-notice"><p>' . esc_html( $message ) . '</p></div>';
    }
}
