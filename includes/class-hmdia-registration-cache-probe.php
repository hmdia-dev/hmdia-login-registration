<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** A signed-out browser check, loaded only by the administrator diagnostics tools. */
final class HMDIA_Registration_Cache_Probe {
    public static function render() {
        $handle = 'hmdia-registration-cache-probe';
        $version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . 'assets/js/cache-probe.js' ), 0, 12 );
        wp_enqueue_script( $handle, HMDIA_REGISTRATION_URL . 'assets/js/cache-probe.js', array(), $version, true );
        wp_localize_script(
            $handle,
            'hmdiaRegistrationCacheProbe',
            array(
                'endpoint' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'hmdia_registration_cache_probe' ),
                'running'  => __( 'Checking signed-out pages…', 'hmdia-login-registration' ),
                'empty'    => __( 'No published account pages are configured for this check.', 'hmdia-login-registration' ),
                'error'    => __( 'Could not start the check. Refresh this screen and try again.', 'hmdia-login-registration' ),
                'unknown'  => __( 'Inconclusive. The page redirected, could not be loaded, or lacked a render marker.', 'hmdia-login-registration' ),
                'cached'   => __( 'Cached HTML detected. Exclude this page, clear cached copies and check again.', 'hmdia-login-registration' ),
                'fresh'    => __( 'Two different page renders observed.', 'hmdia-login-registration' ),
                'private'  => __( 'Signed-out visitors cannot open this page.', 'hmdia-login-registration' ),
                'public'   => __( 'Signed-out visitors can read this page. Clear your cache and check again.', 'hmdia-login-registration' ),
                'complete' => __( 'Check complete. Results cover only these signed-out requests.', 'hmdia-login-registration' ),
            )
        );
        ?>
        <div class="sav-general-block sav-diagnostics-section" data-hmdia-cache-probe>
            <div class="hmdia-cache-probe-heading">
                <h3><?php esc_html_e( 'Page cache check', 'hmdia-login-registration' ); ?></h3>
                <button type="button" class="button"><?php esc_html_e( 'Check page cache', 'hmdia-login-registration' ); ?></button>
            </div>
            <p class="sav-section-help"><?php esc_html_e( 'Check whether visitors get an old saved copy of your login, registration, password reset, account and members-only pages. Your browser requests each page twice without cookies. No forms are submitted.', 'hmdia-login-registration' ); ?></p>
            <p class="sav-section-help" role="status"></p>
            <div class="sav-diagnostics-grid" hidden></div>
            <details hidden>
                <summary><?php esc_html_e( 'Cache exclusions and instructions', 'hmdia-login-registration' ); ?></summary>
                <ul></ul>
            </details>
        </div>
        <?php
    }

    /** Only published, configured page permalinks. Never accept URLs from the request. */
    public static function targets() {
        $status  = HMDIA_Registration_Cache_Compatibility::status();
        $targets = array();
        $home    = wp_parse_url( home_url( '/' ) );
        foreach ( $status['pages'] as $page ) {
            if ( ! in_array( $page['role'], array( 'login', 'registration', 'password_reset', 'account', 'protected' ), true ) || 'publish' !== get_post_status( $page['id'] ) ) {
                continue;
            }
            $parts = wp_parse_url( $page['url'] );
            // configured_pages() validates host and port. Reject credentials, fragments and arbitrary query strings.
            if ( empty( $parts['scheme'] ) || $parts['scheme'] !== ( $home['scheme'] ?? '' ) ||
                isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ||
                ( isset( $parts['query'] ) && 'page_id=' . $page['id'] !== $parts['query'] ) ) {
                continue;
            }
            $targets[ $page['url'] ]['url']      = $page['url'];
            $targets[ $page['url'] ]['labels'][] = 'protected' === $page['role'] ? HMDIA_Registration_Cache_Compatibility::page_title( $page['id'] ) : $page['label'];
            $targets[ $page['url'] ]['role']     = $page['role'];
        }
        $help = array();
        foreach ( $status['layers'] as $layer ) {
            $help[] = $layer['name'] . ' — ' . $layer['instructions'];
        }
        return array(
            'pages' => array_values( $targets ),
            'help'  => array_merge( $help, $status['manual_guidance'] ),
        );
    }
}
