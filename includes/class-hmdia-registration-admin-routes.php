<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Admin page names and compatibility for previously saved dashboard links. */
final class HMDIA_Registration_Admin_Routes {
    const SETTINGS_PAGE = 'hmdia-registration-settings';
    const SUBMISSIONS_PAGE = 'hmdia-registration-form-submissions';
    const SETUP_PAGE = 'hmdia-registration-setup-wizard';

    const LEGACY_PAGES = array(
        'sav-settings' => self::SETTINGS_PAGE,
        'sav-form-submissions' => self::SUBMISSIONS_PAGE,
        'sav-setup-wizard' => self::SETUP_PAGE,
    );

    public static function bootstrap() {
        add_action( 'admin_menu', array( __CLASS__, 'prepare_menu' ), 0 );
    }

    /** WordPress resolves this parent alias when older add-ons add their menus. */
    public static function prepare_menu() {
        global $_wp_real_parent_file, $pagenow, $plugin_page;
        $_wp_real_parent_file['sav-settings'] = self::SETTINGS_PAGE;

        if ( 'admin.php' !== $pagenow || ! isset( $_GET['page'] ) || ! is_string( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing; normal WordPress page capabilities still apply.
            return;
        }
        $page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page selection.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw comparison only: reject values altered by sanitization; route exclusively through the sanitized key and fixed alias map below.
        if ( wp_unslash( $_GET['page'] ) !== $page || ! isset( self::LEGACY_PAGES[ $page ] ) ) {
            return;
        }

        // Resolve without a redirect so query values, fragments and POST bodies
        // survive. Only the page selector changes; action/nonce fields do not.
        $_GET['page'] = self::LEGACY_PAGES[ $page ];
        if ( $plugin_page === $page ) {
            $plugin_page = self::LEGACY_PAGES[ $page ];
        }
        if ( isset( $_REQUEST['page'] ) && $_REQUEST['page'] === $page ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Exact legacy page selector only; request handlers retain their own authorization.
            $_REQUEST['page'] = self::LEGACY_PAGES[ $page ];
        }
    }


}
