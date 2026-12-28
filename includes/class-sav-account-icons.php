<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Small, locally bundled Lucide 0.468.0 icon subset for the Account navigation builder.
 *
 * Icons are rendered as inline SVG so Account navigation has no external CDN,
 * webfont or JavaScript dependency. See assets/vendor/lucide/LICENSE.
 */
final class HMDIA_Registration_Account_Icons {
    /**
     * Curated navigation-friendly Lucide icons.
     *
     * @return array<string,array{label:string,svg:string}>
     */
    public static function choices() {
        static $icons = null;
        if ( null !== $icons ) {
            return $icons;
        }

        $icons = array(
            'user' => array(
                'label' => __( 'User', 'hmdia-login-registration' ),
                'svg'   => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" />',
            ),
            'users' => array(
                'label' => __( 'Users', 'hmdia-login-registration' ),
                'svg'   => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M22 21v-2a4 4 0 0 0-3-3.87" /><path d="M16 3.13a4 4 0 0 1 0 7.75" />',
            ),
            'lock' => array(
                'label' => __( 'Lock', 'hmdia-login-registration' ),
                'svg'   => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" />',
            ),
            'key-round' => array(
                'label' => __( 'Key', 'hmdia-login-registration' ),
                'svg'   => '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z" /><circle cx="16.5" cy="7.5" r=".5" fill="currentColor" />',
            ),
            'shield' => array(
                'label' => __( 'Shield', 'hmdia-login-registration' ),
                'svg'   => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" />',
            ),
            'monitor' => array(
                'label' => __( 'Monitor', 'hmdia-login-registration' ),
                'svg'   => '<rect width="20" height="14" x="2" y="3" rx="2" /><line x1="8" x2="16" y1="21" y2="21" /><line x1="12" x2="12" y1="17" y2="21" />',
            ),
            'log-out' => array(
                'label' => __( 'Log out', 'hmdia-login-registration' ),
                'svg'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><polyline points="16 17 21 12 16 7" /><line x1="21" x2="9" y1="12" y2="12" />',
            ),
            'arrow-left' => array(
                'label' => __( 'Left Arrow', 'hmdia-login-registration' ),
                'svg'   => '<path d="m12 19-7-7 7-7" /><path d="M19 12H5" />',
            ),
            'arrow-right' => array(
                'label' => __( 'Right Arrow', 'hmdia-login-registration' ),
                'svg'   => '<path d="M5 12h14" /><path d="m12 5 7 7-7 7" />',
            ),
            'arrow-up' => array(
                'label' => __( 'Up Arrow', 'hmdia-login-registration' ),
                'svg'   => '<path d="m5 12 7-7 7 7" /><path d="M12 19V5" />',
            ),
            'arrow-down' => array(
                'label' => __( 'Down Arrow', 'hmdia-login-registration' ),
                'svg'   => '<path d="M12 5v14" /><path d="m19 12-7 7-7-7" />',
            ),
            'external-link' => array(
                'label' => __( 'External link', 'hmdia-login-registration' ),
                'svg'   => '<path d="M15 3h6v6" /><path d="M10 14 21 3" /><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />',
            ),
            'link' => array(
                'label' => __( 'Link', 'hmdia-login-registration' ),
                'svg'   => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" /><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" />',
            ),
            'briefcase' => array(
                'label' => __( 'Briefcase', 'hmdia-login-registration' ),
                'svg'   => '<path d="M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16" /><rect width="20" height="14" x="2" y="6" rx="2" />',
            ),
            'building-2' => array(
                'label' => __( 'Building', 'hmdia-login-registration' ),
                'svg'   => '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z" /><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2" /><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2" /><path d="M10 6h4" /><path d="M10 10h4" /><path d="M10 14h4" /><path d="M10 18h4" />',
            ),
            'folder' => array(
                'label' => __( 'Folder', 'hmdia-login-registration' ),
                'svg'   => '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z" />',
            ),
            'package' => array(
                'label' => __( 'Package', 'hmdia-login-registration' ),
                'svg'   => '<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z" /><path d="M12 22V12" /><path d="m3.3 7 7.703 4.734a2 2 0 0 0 1.994 0L20.7 7" /><path d="m7.5 4.27 9 5.15" />',
            ),
            'shopping-bag' => array(
                'label' => __( 'Shopping bag', 'hmdia-login-registration' ),
                'svg'   => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z" /><path d="M3 6h18" /><path d="M16 10a4 4 0 0 1-8 0" />',
            ),
            'download' => array(
                'label' => __( 'Download', 'hmdia-login-registration' ),
                'svg'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" /><polyline points="7 10 12 15 17 10" /><line x1="12" x2="12" y1="15" y2="3" />',
            ),
            'file-text' => array(
                'label' => __( 'Document', 'hmdia-login-registration' ),
                'svg'   => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" /><path d="M14 2v4a2 2 0 0 0 2 2h4" /><path d="M10 9H8" /><path d="M16 13H8" /><path d="M16 17H8" />',
            ),
            'clipboard-list' => array(
                'label' => __( 'List', 'hmdia-login-registration' ),
                'svg'   => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1" /><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" /><path d="M12 11h4" /><path d="M12 16h4" /><path d="M8 11h.01" /><path d="M8 16h.01" />',
            ),
            'home' => array(
                'label' => __( 'Home', 'hmdia-login-registration' ),
                'svg'   => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8" /><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />',
            ),
            'layout-dashboard' => array(
                'label' => __( 'Dashboard', 'hmdia-login-registration' ),
                'svg'   => '<rect width="7" height="9" x="3" y="3" rx="1" /><rect width="7" height="5" x="14" y="3" rx="1" /><rect width="7" height="9" x="14" y="12" rx="1" /><rect width="7" height="5" x="3" y="16" rx="1" />',
            ),
            'settings' => array(
                'label' => __( 'Settings', 'hmdia-login-registration' ),
                'svg'   => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" /><circle cx="12" cy="12" r="3" />',
            ),
            'credit-card' => array(
                'label' => __( 'Credit card', 'hmdia-login-registration' ),
                'svg'   => '<rect width="20" height="14" x="2" y="5" rx="2" /><line x1="2" x2="22" y1="10" y2="10" />',
            ),
            'bell' => array(
                'label' => __( 'Bell', 'hmdia-login-registration' ),
                'svg'   => '<path d="M10.268 21a2 2 0 0 0 3.464 0" /><path d="M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326" />',
            ),
            'mail' => array(
                'label' => __( 'Mail', 'hmdia-login-registration' ),
                'svg'   => '<rect width="20" height="16" x="2" y="4" rx="2" /><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />',
            ),
            'star' => array(
                'label' => __( 'Star', 'hmdia-login-registration' ),
                'svg'   => '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z" />',
            ),
            'heart' => array(
                'label' => __( 'Heart', 'hmdia-login-registration' ),
                'svg'   => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />',
            ),
            'globe-2' => array(
                'label' => __( 'Globe', 'hmdia-login-registration' ),
                'svg'   => '<circle cx="12" cy="12" r="10" /><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20" /><path d="M2 12h20" />',
            ),
            'map-pin' => array(
                'label' => __( 'Map pin', 'hmdia-login-registration' ),
                'svg'   => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0" /><circle cx="12" cy="10" r="3" />',
            ),
            'calendar-days' => array(
                'label' => __( 'Calendar', 'hmdia-login-registration' ),
                'svg'   => '<path d="M8 2v4" /><path d="M16 2v4" /><rect width="18" height="18" x="3" y="4" rx="2" /><path d="M3 10h18" /><path d="M8 14h.01" /><path d="M12 14h.01" /><path d="M16 14h.01" /><path d="M8 18h.01" /><path d="M12 18h.01" /><path d="M16 18h.01" />',
            ),
            'image' => array(
                'label' => __( 'Image', 'hmdia-login-registration' ),
                'svg'   => '<rect width="18" height="18" x="3" y="3" rx="2" ry="2" /><circle cx="9" cy="9" r="2" /><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" />',
            ),
            'tag' => array(
                'label' => __( 'Tag', 'hmdia-login-registration' ),
                'svg'   => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z" /><circle cx="7.5" cy="7.5" r=".5" fill="currentColor" />',
            ),
            'book-open' => array(
                'label' => __( 'Book', 'hmdia-login-registration' ),
                'svg'   => '<path d="M12 7v14" /><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z" />',
            ),
            'wrench' => array(
                'label' => __( 'Tools', 'hmdia-login-registration' ),
                'svg'   => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z" />',
            ),
        );

        return $icons;
    }

    /**
     * Validate an icon name against the bundled Lucide subset.
     */
    public static function sanitize( $name, $fallback = 'link' ) {
        $name     = sanitize_key( (string) $name );
        $fallback = sanitize_key( (string) $fallback );
        $icons    = self::choices();
        if ( isset( $icons[ $name ] ) ) {
            return $name;
        }
        return isset( $icons[ $fallback ] ) ? $fallback : 'link';
    }

    /**
     * Return a label for an icon name.
     */
    public static function label( $name ) {
        $name  = self::sanitize( $name );
        $icons = self::choices();
        return isset( $icons[ $name ]['label'] ) ? $icons[ $name ]['label'] : $name;
    }

    /**
     * Render one bundled Lucide SVG.
     */
    public static function svg( $name, $class = 'sav-lucide-icon' ) {
        $name  = self::sanitize( $name );
        $icons = self::choices();
        $class = trim( (string) $class );
        $size = 'ui-account-lucide' === $class ? 18 : 24;
        return '<svg class="' . esc_attr( $class ) . '" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $name ]['svg'] . '</svg>';
    }
}
