<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Shared security primitives used by authentication and rate-limiting flows.
 */
final class HMDIA_Registration_Security {
    /** SQLite workers using the same database share one reentrant sidecar mutex. */
    private static $sqlite_locks = array();

    /** Allow only CSS hex colors, including an optional eight-digit alpha value. */
    public static function sanitize_design_color( $value ) {
        return is_string( $value ) && preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/iD', $value ) ? $value : '';
    }

    /** Multiply a validated hex color's opacity and return CSS hex with alpha. */
    public static function design_color_with_opacity( $value, $opacity ) {
        $color = self::sanitize_design_color( $value );
        if ( '' === $color ) {
            return '';
        }
        $hex = substr( $color, 1 );
        if ( 3 === strlen( $hex ) ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $alpha = 8 === strlen( $hex ) ? hexdec( substr( $hex, -2 ) ) : 255;
        $alpha = (int) round( $alpha * min( 1, max( 0, $opacity ) ) );
        return sprintf( '#%s%02X', substr( $hex, 0, 6 ), $alpha );
    }

    /**
     * Normalize request transports in one place. These accessors do not authorize
     * an action; owning controllers verify their nonce/capability before mutation.
     */
    private static function post_data() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only transport normalization; authorization belongs to the owning controller.
        return is_array( $_POST ) ? wp_unslash( $_POST ) : array();
    }

    private static function get_data() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only transport normalization; public token flows are authorized by purpose-bound credentials.
        return is_array( $_GET ) ? wp_unslash( $_GET ) : array();
    }

    private static function cookie_data() {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only cookie normalization; individual values are validated before use.
        return is_array( $_COOKIE ) ? wp_unslash( $_COOKIE ) : array();
    }

    private static function server_value( $key ) {
        if ( ! is_string( $key ) || '' === $key ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only server transport normalization; caller applies context-specific validation.
        if ( ! isset( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Value is unslashed here and sanitized by the caller for its context.
        return wp_unslash( $_SERVER[ $key ] );
    }

    public static function post_array( $key ) {
        $post = self::post_data();
        if ( ! array_key_exists( $key, $post ) ) {
            return null;
        }
        if ( ! is_array( $post[ $key ] ) ) {
            self::reject_input();
        }
        return $post[ $key ];
    }

    public static function post_scalar_status( $key, $maximum, &$valid ) {
        $valid = true;
        $post  = self::post_data();
        if ( ! array_key_exists( $key, $post ) ) {
            return null;
        }
        if ( ! is_scalar( $post[ $key ] ) ) {
            $valid = false;
            return null;
        }
        $value = (string) $post[ $key ];
        if ( strlen( $value ) > $maximum ) {
            $valid = false;
            return null;
        }
        return $value;
    }

    public static function post_scalar( $key, $maximum = 8192 ) {
        $valid = true;
        $value = self::post_scalar_status( $key, $maximum, $valid );
        if ( ! $valid ) {
            self::reject_input();
        }
        return $value;
    }

    public static function post_flag( $key ) {
        $value = self::post_scalar( $key, 32 );
        return null !== $value && '' !== $value && '0' !== $value;
    }

    /** Read one bounded scalar query value from the normalized GET transport. */
    public static function get_scalar( $key, $maximum = 8192 ) {
        $get = self::get_data();
        if ( ! array_key_exists( $key, $get ) ) {
            return null;
        }
        if ( ! is_scalar( $get[ $key ] ) ) {
            self::reject_input();
        }
        $value = (string) $get[ $key ];
        if ( strlen( $value ) > $maximum ) {
            self::reject_input();
        }
        return $value;
    }

    /** Read a boolean-style query marker without using it as authorization. */
    public static function get_flag( $key ) {
        $value = self::get_scalar( $key, 32 );
        return null !== $value && '' !== $value && '0' !== $value;
    }

    /** Return the first present bounded scalar among current and legacy query names. */
    public static function get_scalar_alias( $keys, $maximum = 8192 ) {
        foreach ( (array) $keys as $key ) {
            $value = self::get_scalar( $key, $maximum );
            if ( null !== $value ) {
                return $value;
            }
        }
        return null;
    }

    /** Return true when either a current or previously issued query marker is present. */
    public static function get_flag_alias( $keys ) {
        foreach ( (array) $keys as $key ) {
            if ( self::get_flag( $key ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Return a strictly validated nonce without rewriting any superglobal.
     * The controller must pass this value to wp_verify_nonce() before acting.
     * Cookie values are deliberately excluded; POST takes precedence over GET.
     */
    public static function nonce_value( $query_arg = '_wpnonce', $ajax = false ) {
        $keys = $ajax ? array_unique( array( $query_arg, '_ajax_nonce', '_wpnonce' ) ) : array( $query_arg );
        $post = self::post_data();
        $get  = self::get_data();
        foreach ( $keys as $key ) {
            if ( ! is_string( $key ) || '' === $key ) {
                continue;
            }
            if ( array_key_exists( $key, $post ) ) {
                $raw = $post[ $key ];
            } elseif ( array_key_exists( $key, $get ) ) {
                $raw = $get[ $key ];
            } else {
                continue;
            }
            if ( null === $raw ) {
                continue; // Native integrations can leave an absent nonce placeholder.
            }
            if ( ! is_string( $raw ) || strlen( $raw ) > 256 ) {
                return '';
            }
            $nonce = sanitize_text_field( $raw );
            if ( ! hash_equals( $raw, $nonce ) ) {
                return '';
            }
            // An invalid supplied primary nonce must not fall through to a valid fallback.
            return strlen( $nonce ) <= 128 && preg_match( '/\A[A-Za-z0-9_-]+\z/D', $nonce ) ? $nonce : '';
        }
        return '';
    }

    /** Reject malformed inputs without reflecting their contents into an error. */
    public static function reject_input() {
        $message = __( 'The request contains an invalid field format. Refresh the page and try again.', 'hmdia-login-registration' );
        if ( wp_doing_ajax() ) {
            wp_send_json_error( array( 'message' => $message, 'code' => 'invalid_input' ), 400 );
        }
        wp_die( esc_html( $message ), '', array( 'response' => 400 ) );
    }

    /** Check selected POST field types, without distributing the raw POST array. */
    public static function require_post_shape( $scalar_keys, $array_keys = array() ) {
        $post = self::post_data();
        foreach ( $scalar_keys as $key ) {
            if ( array_key_exists( $key, $post ) && null === $post[ $key ] && in_array( $key, array( 'nonce', '_wpnonce', '_ajax_nonce' ), true ) ) {
                continue; // Native integrations can leave an absent nonce placeholder.
            }
            if ( array_key_exists( $key, $post ) && ! is_scalar( $post[ $key ] ) ) {
                self::reject_input();
            }
        }
        foreach ( $array_keys as $key ) {
            if ( array_key_exists( $key, $post ) && ! is_array( $post[ $key ] ) ) {
                self::reject_input();
            }
        }
    }

    /** Check selected GET field types before a read-only view or token exchange. */
    public static function require_get_shape( $scalar_keys, $array_keys = array() ) {
        $get = self::get_data();
        foreach ( $scalar_keys as $key ) {
            if ( array_key_exists( $key, $get ) && null === $get[ $key ] && in_array( $key, array( 'nonce', '_wpnonce', '_ajax_nonce' ), true ) ) {
                continue; // Native integrations can leave an absent nonce placeholder.
            }
            if ( array_key_exists( $key, $get ) && ! is_scalar( $get[ $key ] ) ) {
                self::reject_input();
            }
        }
        foreach ( $array_keys as $key ) {
            if ( array_key_exists( $key, $get ) && ! is_array( $get[ $key ] ) ) {
                self::reject_input();
            }
        }
    }

    /**
     * Passwords are credentials, not display text. Reject invalid shapes and
     * excessive sizes, unslash once, and never trim, strip tags or normalize.
     */
    public static function post_password( $key ) {
        $post = self::post_data();
        if ( ! array_key_exists( $key, $post ) ) {
            return '';
        }
        if ( ! is_string( $post[ $key ] ) || strlen( $post[ $key ] ) > 8192 ) {
            self::reject_input();
        }
        $password = $post[ $key ];
        if ( strlen( $password ) > 4096 || false !== strpos( $password, "\0" ) ) {
            self::reject_input();
        }
        return $password;
    }

    /** Positive IDs are validated, not repaired from negative or mixed values. */
    public static function positive_id( $value ) {
        if ( ! is_string( $value ) && ! is_int( $value ) ) {
            return 0;
        }
        $value = (string) $value;
        if ( ! ctype_digit( $value ) || strlen( $value ) > strlen( (string) PHP_INT_MAX ) ) {
            return 0;
        }
        $number = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
        return false === $number ? 0 : absint( $number );
    }

    /** Read one unsigned POST identifier for a target-bound permission check. */
    public static function post_id( $key ) {
        $post = self::post_data();
        if ( ! array_key_exists( $key, $post ) || ( ! is_string( $post[ $key ] ) && ! is_int( $post[ $key ] ) ) ) {
            return 0;
        }
        $raw   = (string) $post[ $key ];
        $clean = sanitize_text_field( $raw );
        return hash_equals( $raw, $clean ) ? self::positive_id( $clean ) : 0;
    }

    /** Read one unsigned GET identifier. This never changes a record. */
    public static function get_id( $key ) {
        $get = self::get_data();
        if ( ! array_key_exists( $key, $get ) || ( ! is_string( $get[ $key ] ) && ! is_int( $get[ $key ] ) ) ) {
            return 0;
        }
        $raw   = (string) $get[ $key ];
        $clean = sanitize_text_field( $raw );
        return hash_equals( $raw, $clean ) ? self::positive_id( $clean ) : 0;
    }

    /** Preserve the original transport when an admin action accepts GET or POST. */
    public static function action_id( $key ) {
        $post = self::post_data();
        return array_key_exists( $key, $post ) ? self::post_id( $key ) : self::get_id( $key );
    }

    /** Bounds apply before recursive decoding/sanitization to prevent oversized payloads. */
    public static function validate_data_tree( $value, $depth = 0, &$count = null ) {
        if ( null === $count ) {
            $count = 0;
        }
        ++$count;
        if ( $depth > 16 || $count > 12000 ) {
            return false;
        }
        if ( is_array( $value ) ) {
            foreach ( $value as $key => $item ) {
                if ( strlen( (string) $key ) > 190 || ! self::validate_data_tree( $item, $depth + 1, $count ) ) {
                    return false;
                }
            }
            return true;
        }
        return is_null( $value ) || is_bool( $value ) || is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) || ( is_string( $value ) && strlen( $value ) <= 524288 );
    }

    /** Decode a bounded JSON object/array; owning schemas validate its properties. */
    public static function post_json( $key, $maximum = 65536, $depth = 16 ) {
        $post = self::post_data();
        if ( ! array_key_exists( $key, $post ) || '' === $post[ $key ] ) {
            return null;
        }
        if ( ! is_string( $post[ $key ] ) || strlen( $post[ $key ] ) > $maximum * 2 ) {
            self::reject_input();
        }
        $json = $post[ $key ];
        if ( strlen( $json ) > $maximum ) {
            self::reject_input();
        }
        $value = json_decode( $json, true, $depth );
        if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $value ) || ! self::validate_data_tree( $value ) ) {
            self::reject_input();
        }
        return $value;
    }

    /** Decode an admin preview's bounded URL-encoded form without silent truncation. */
    public static function post_serialized( $key, $maximum = 524288 ) {
        $post = self::post_data();
        if ( ! array_key_exists( $key, $post ) || '' === $post[ $key ] ) {
            return array();
        }
        if ( ! is_string( $post[ $key ] ) || strlen( $post[ $key ] ) > $maximum * 2 ) {
            self::reject_input();
        }
        $serialized = $post[ $key ];
        if ( strlen( $serialized ) > $maximum || substr_count( $serialized, '&' ) >= 6000 ) {
            self::reject_input();
        }
        $parsed = array();
        foreach ( explode( '&', $serialized ) as $pair ) {
            if ( '' === $pair ) {
                continue;
            }
            $parts = explode( '=', $pair, 2 );
            $name = urldecode( $parts[0] );
            if ( strlen( $name ) > 190 || ! preg_match( '/\A([A-Za-z_][A-Za-z0-9_-]*)((?:\[[A-Za-z0-9_:-]*\])*)\z/D', $name, $match ) ) {
                self::reject_input();
            }
            $path = array( $match[1] );
            preg_match_all( '/\[([A-Za-z0-9_:-]*)\]/', $match[2], $nested );
            $path = array_merge( $path, $nested[1] );
            if ( count( $path ) > 16 ) {
                self::reject_input();
            }
            $value = isset( $parts[1] ) ? urldecode( $parts[1] ) : '';
            $target =& $parsed;
            $last = array_pop( $path );
            foreach ( $path as $part ) {
                if ( '' === $part ) {
                    $target[] = array();
                    end( $target );
                    $part = key( $target );
                } elseif ( ! isset( $target[ $part ] ) || ! is_array( $target[ $part ] ) ) {
                    $target[ $part ] = array();
                }
                $target =& $target[ $part ];
            }
            if ( '' === $last ) {
                $target[] = $value;
            } else {
                $target[ $last ] = $value;
            }
            unset( $target );
        }
        if ( ! self::validate_data_tree( $parsed ) ) {
            self::reject_input();
        }
        // Values are deliberately not text-normalized here: the owning settings
        // schema must distinguish HTML, URLs, lists and opaque credentials.
        return $parsed;
    }

    /**
     * Read one server-registered email input path. No raw request array is sent
     * to an extension callback. Missing fields remain missing for saved fallbacks.
     */
    public static function sanitized_email_field( $name, $kind, &$present ) {
        $present = false;
        if ( ! is_string( $name ) || strlen( $name ) > 190 || ! preg_match( '/\A[A-Za-z_][A-Za-z0-9_-]*(?:\[[A-Za-z0-9_-]+\])+\z/D', $name ) ) {
            return null;
        }
        preg_match_all( '/[A-Za-z0-9_-]+/', $name, $parts );
        $path = $parts[0];
        $root = array_shift( $path );
        $post = self::post_data();
        if ( ! array_key_exists( $root, $post ) ) {
            return null;
        }
        $value = $post[ $root ];
        foreach ( $path as $key ) {
            if ( ! is_array( $value ) ) {
                self::reject_input();
            }
            if ( ! array_key_exists( $key, $value ) ) {
                return null;
            }
            $value = $value[ $key ];
        }
        if ( ! is_string( $value ) || strlen( $value ) > ( 'body' === $kind ? 1048576 : 8192 ) ) {
            self::reject_input();
        }
        $present = true;
        switch ( $kind ) {
            case 'body':
                return wp_kses_post( $value );
            case 'active':
                return in_array( $value, array( '1', 'on', 'true' ), true ) ? '1' : '0';
            case 'email':
                return sanitize_email( $value );
            case 'url':
                return esc_url_raw( $value );
            default:
                return sanitize_text_field( $value );
        }
    }

    /** Render the existing, internally escaped script notice. */
    public static function render_form_script_notice( $surface = 'frontend' ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form_script_notice escapes every attribute and text value and returns fixed markup.
        echo self::form_script_notice( $surface );
    }

    /** Hidden during normal loading, with a JavaScript-disabled fallback. */
    public static function form_script_notice( $surface = 'frontend' ) {
        $classes = array(
            'frontend' => 'ui-notice ui-notice-info',
            'account' => 'ui-account-message is-error',
            'admin' => 'sav-user-modal-message is-error',
        );
        $class = isset( $classes[ $surface ] ) ? $classes[ $surface ] : $classes['frontend'];
        $message = esc_html__( 'If this form stays unavailable, enable JavaScript and reload this page.', 'hmdia-login-registration' );
        $notice = '<div class="hmdia-form-script-notice ' . esc_attr( $class ) . '" data-hmdia-form-script-notice hidden role="status">' . $message . '</div>';
        $fallback = '<div class="hmdia-form-noscript-notice ' . esc_attr( $class ) . '" role="status">' . $message . '</div>';
        // The complete reset view passes through KSES, which stops at an opening noscript tag on WordPress 7.2.
        if ( 'reset' === $surface ) {
            return $notice . $fallback;
        }
        return $notice . '<noscript>' . $fallback . '</noscript>';
    }

    /**
     * HTML permitted in the plugin's own forms and icon renderers. Unlike the
     * post-content allowlist, this preserves controls, nonce fields and SVG icons.
     * Script elements, event handlers, srcdoc and SVG links are not accepted.
     */
    public static function allowed_ui_html() {
        $allowed = wp_kses_allowed_html( 'post' );
        // KSES supports the data-* wildcard, but ARIA names must be explicit.
        $common = array_fill_keys( array(
            'id', 'class', 'title', 'role', 'style', 'hidden', 'tabindex', 'dir', 'lang', 'data-*',
            'aria-activedescendant', 'aria-atomic', 'aria-autocomplete', 'aria-busy', 'aria-checked',
            'aria-colcount', 'aria-colindex', 'aria-colspan', 'aria-controls', 'aria-current',
            'aria-describedby', 'aria-description', 'aria-details', 'aria-disabled', 'aria-errormessage',
            'aria-expanded', 'aria-flowto', 'aria-haspopup', 'aria-hidden', 'aria-invalid',
            'aria-keyshortcuts', 'aria-label', 'aria-labelledby', 'aria-level', 'aria-live',
            'aria-modal', 'aria-multiline', 'aria-multiselectable', 'aria-orientation', 'aria-owns',
            'aria-placeholder', 'aria-posinset', 'aria-pressed', 'aria-readonly', 'aria-relevant',
            'aria-required', 'aria-roledescription', 'aria-rowcount', 'aria-rowindex', 'aria-rowspan',
            'aria-selected', 'aria-setsize', 'aria-sort', 'aria-valuemax', 'aria-valuemin',
            'aria-valuenow', 'aria-valuetext',
        ), true );
        $elements = array(
            'form' => array( 'action', 'method', 'enctype', 'name', 'autocomplete', 'novalidate', 'target' ),
            'input' => array( 'type', 'name', 'value', 'checked', 'disabled', 'readonly', 'required', 'placeholder', 'autocomplete', 'autocapitalize', 'spellcheck', 'inputmode', 'pattern', 'minlength', 'maxlength', 'min', 'max', 'step', 'accept', 'multiple', 'size', 'list', 'form', 'aria-invalid' ),
            'textarea' => array( 'name', 'rows', 'cols', 'disabled', 'readonly', 'required', 'placeholder', 'autocomplete', 'minlength', 'maxlength', 'wrap', 'form' ),
            'select' => array( 'name', 'multiple', 'disabled', 'required', 'size', 'autocomplete', 'form' ),
            'option' => array( 'value', 'selected', 'disabled', 'label' ),
            'optgroup' => array( 'label', 'disabled' ),
            'button' => array( 'type', 'name', 'value', 'disabled', 'form' ),
            'fieldset' => array( 'name', 'disabled', 'form' ),
            'legend' => array(),
            'label' => array( 'for' ),
            'datalist' => array(),
            'output' => array( 'for', 'name', 'form' ),
            'progress' => array( 'value', 'max' ),
            'canvas' => array( 'width', 'height' ),
            'svg' => array( 'xmlns', 'width', 'height', 'viewbox', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'focusable' ),
            'path' => array( 'd', 'fill', 'fill-rule', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin' ),
            'g' => array( 'fill', 'stroke', 'stroke-width', 'transform' ),
            'circle' => array( 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width' ),
            'ellipse' => array( 'cx', 'cy', 'rx', 'ry', 'fill', 'stroke', 'stroke-width' ),
            'rect' => array( 'x', 'y', 'width', 'height', 'rx', 'ry', 'fill', 'stroke', 'stroke-width' ),
            'line' => array( 'x1', 'x2', 'y1', 'y2', 'stroke', 'stroke-width' ),
            'polyline' => array( 'points', 'fill', 'stroke', 'stroke-width' ),
            'polygon' => array( 'points', 'fill', 'stroke', 'stroke-width' ),
        );
        foreach ( $elements as $tag => $attributes ) {
            $allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), $common, array_fill_keys( $attributes, true ) );
        }
        foreach ( array( 'div', 'span', 'main', 'section', 'nav', 'a', 'p', 'ul', 'li' ) as $tag ) {
            $allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), $common );
        }
        $allowed['noscript'] = array();
        // Do not inherit active-content extensions from a post-content filter.
        unset( $allowed['script'], $allowed['style'], $allowed['iframe'], $allowed['object'], $allowed['embed'], $allowed['foreignobject'] );
        foreach ( $allowed as $tag => $attributes ) {
            if ( ! is_array( $attributes ) ) {
                unset( $allowed[ $tag ] );
                continue;
            }
            foreach ( array_keys( $attributes ) as $name ) {
                if ( 0 === stripos( $name, 'on' ) || in_array( strtolower( $name ), array( 'srcdoc', 'xlink:href' ), true ) ) {
                    unset( $allowed[ $tag ][ $name ] );
                }
            }
        }
        return $allowed;
    }

    /** Sanitize and validate an unslashed opaque credential without repairing it. */
    private static function sanitize_token( $raw, $minimum, $maximum, $url_safe ) {
        $pattern = $url_safe ? '/\A[A-Za-z0-9_-]+\z/D' : '/\A[A-Za-z0-9]+\z/D';
        if ( ! is_string( $raw ) || strlen( $raw ) < $minimum || strlen( $raw ) > $maximum || ! preg_match( $pattern, $raw ) ) {
            return '';
        }
        $clean = sanitize_text_field( $raw );
        return hash_equals( $raw, $clean ) ? $clean : '';
    }

    /** Only the named token, never a complete raw request, reaches token processing. */
    public static function post_token( $key, $minimum = 20, $maximum = 128, $url_safe = false ) {
        $post = self::post_data();
        if ( ! array_key_exists( $key, $post ) || ! is_string( $post[ $key ] ) || strlen( $post[ $key ] ) > $maximum * 2 ) {
            return '';
        }
        return self::sanitize_token( $post[ $key ], $minimum, $maximum, $url_safe );
    }

    public static function get_token( $key, $minimum = 20, $maximum = 128, $url_safe = false ) {
        $get = self::get_data();
        if ( ! array_key_exists( $key, $get ) || ! is_string( $get[ $key ] ) || strlen( $get[ $key ] ) > $maximum * 2 ) {
            return '';
        }
        return self::sanitize_token( $get[ $key ], $minimum, $maximum, $url_safe );
    }

    /** Accept the current public token name plus links issued by older builds. */
    public static function get_token_alias( $keys, $minimum = 20, $maximum = 128, $url_safe = false ) {
        foreach ( (array) $keys as $key ) {
            $token = self::get_token( $key, $minimum, $maximum, $url_safe );
            if ( '' !== $token ) {
                return $token;
            }
        }
        return '';
    }

    public static function cookie_token( $key, $minimum = 20, $maximum = 128, $url_safe = false ) {
        $cookie = self::cookie_data();
        if ( ! array_key_exists( $key, $cookie ) || ! is_string( $cookie[ $key ] ) || strlen( $cookie[ $key ] ) > $maximum * 2 ) {
            return '';
        }
        return self::sanitize_token( $cookie[ $key ], $minimum, $maximum, $url_safe );
    }

    /** Read only the fixed page assignments accepted by the admin page-status API. */
    public static function post_page_map( $root ) {
        $out  = array();
        $post = self::post_data();
        if ( ! array_key_exists( $root, $post ) ) {
            return $out;
        }
        if ( ! is_array( $post[ $root ] ) ) {
            self::reject_input();
        }
        foreach ( array( 'login', 'registration', 'password_reset', 'account' ) as $key ) {
            if ( ! array_key_exists( $key, $post[ $root ] ) ) {
                continue;
            }
            if ( ! is_string( $post[ $root ][ $key ] ) && ! is_int( $post[ $root ][ $key ] ) ) {
                self::reject_input();
            }
            $value = (string) $post[ $root ][ $key ];
            $clean = sanitize_text_field( $value );
            if ( ! hash_equals( $value, $clean ) || ! ctype_digit( $clean ) ) {
                self::reject_input();
            }
            $out[ $key ] = self::positive_id( $clean );
        }
        return $out;
    }

    /** Bounded URL/path input for request routing, never an unfiltered header. */
    public static function request_uri() {
        $request_uri = self::server_value( 'REQUEST_URI' );
        if ( '' === $request_uri || strlen( $request_uri ) > 8192 ) {
            return '';
        }
        return esc_url_raw( $request_uri );
    }

    /** Read an opaque token without repairing invalid input; Pro uses base64url. */
    public static function request_token( $input, $key, $minimum = 20, $maximum = 128, $url_safe = false ) {
        if ( ! is_array( $input ) || ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
            return '';
        }
        $raw = wp_unslash( $input[ $key ] );
        $pattern = $url_safe ? '/\A[A-Za-z0-9_-]+\z/D' : '/\A[A-Za-z0-9]+\z/D';
        if ( strlen( $raw ) < $minimum || strlen( $raw ) > $maximum || ! preg_match( $pattern, $raw ) ) {
            return '';
        }
        $token = sanitize_text_field( $raw );
        return hash_equals( $raw, $token ) ? $token : '';
    }

    /** Read a positive object ID without turning negatives or malformed input into IDs. */
    public static function request_positive_id( $input, $key ) {
        if ( ! is_array( $input ) || ! isset( $input[ $key ] ) || ( ! is_string( $input[ $key ] ) && ! is_int( $input[ $key ] ) ) ) {
            return 0;
        }
        $raw = wp_unslash( (string) $input[ $key ] );
        if ( ! ctype_digit( $raw ) || strlen( $raw ) > strlen( (string) PHP_INT_MAX ) ) {
            return 0;
        }
        $value = filter_var( $raw, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
        return false === $value ? 0 : $value;
    }

    /** Read a request method as a fixed HTTP verb, never as arbitrary text. */
    public static function request_method( $fallback = '' ) {
        $method = self::server_header( 'REQUEST_METHOD' );
        $method = '' === $method ? $fallback : $method;
        $method = strtoupper( $method );
        return in_array( $method, array( 'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'CONNECT', 'TRACE' ), true ) ? $method : '';
    }

    /** Bounded plain header text; reject malformed values before IP validation. */
    /** Browser previews must not use one-time sign-in links. */
    public static function is_link_prefetch() {
        foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_MOZ' ) as $header ) {
            if ( preg_match( '/\b(?:prefetch|prerender|preview)\b/i', self::server_header( $header ) ) ) {
                return true;
            }
        }
        return false;
    }

    private static function server_header( $key ) {
        $raw = self::server_value( $key );
        if ( '' === $raw || strlen( $raw ) > 4096 || preg_match( '/[\x00-\x08\x0A-\x1F\x7F]/', $raw ) ) {
            return '';
        }
        $raw   = trim( $raw );
        $clean = sanitize_text_field( $raw );
        return hash_equals( $raw, $clean ) ? $clean : '';
    }

    /**
     * Reject malformed request shapes before casting or decoding values.
     * Values are not modified here: each caller still validates/sanitizes its
     * own fields. In particular, passwords must retain every original byte.
     */
    public static function require_input_shape( $input, $scalar_keys, $array_keys = array() ) {
        $valid = is_array( $input );
        if ( $valid ) {
            foreach ( $scalar_keys as $key ) {
                if ( array_key_exists( $key, $input ) && ! is_scalar( $input[ $key ] ) ) {
                    $valid = false;
                    break;
                }
            }
            foreach ( $array_keys as $key ) {
                if ( array_key_exists( $key, $input ) && ! is_array( $input[ $key ] ) ) {
                    $valid = false;
                    break;
                }
            }
        }
        if ( ! $valid ) {
            $message = __( 'The request contains an invalid field format. Refresh the page and try again.', 'hmdia-login-registration' );
            if ( wp_doing_ajax() ) {
                wp_send_json_error( array( 'message' => $message, 'code' => 'invalid_input' ), 400 );
            }
            wp_die( esc_html( $message ), '', array( 'response' => 400 ) );
        }
    }

    /**
     * Execute a callback while holding a database-level advisory lock.
     *
     * MySQL/MariaDB retains the named advisory lock. SQLite serializes these
     * operations using an independent file without locking the WordPress database.
     *
     * @param string   $name     Logical lock name.
     * @param callable $callback Callback to execute after the lock is acquired.
     * @param int      $timeout  Maximum seconds to wait for the lock.
     * @return mixed|WP_Error
     */
    public static function with_lock( $name, $callback, $timeout = 2 ) {
        if ( ! is_callable( $callback ) ) {
            return self::lock_unavailable();
        }

        $lock = self::acquire_lock( $name, $timeout );
        if ( is_wp_error( $lock ) ) {
            return $lock;
        }

        try {
            return call_user_func( $callback );
        } finally {
            self::release_lock( $lock );
        }
    }

    public static function uses_sqlite() {
        global $wpdb;
        $engine = defined( 'DB_ENGINE' ) ? DB_ENGINE : ( defined( 'DATABASE_TYPE' ) ? DATABASE_TYPE : '' );
        return 'sqlite' === strtolower( (string) $engine ) || is_a( $wpdb, 'WP_SQLite_DB' );
    }

    /** Acquire a lock that an option filter can retain until the database write. */
    public static function acquire_lock( $name, $timeout = 2 ) {
        global $wpdb;
        if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
            return self::lock_unavailable();
        }

        $timeout = min( 5, max( 0, absint( $timeout ) ) );
        if ( self::uses_sqlite() ) {
            return self::acquire_sqlite_lock( $timeout );
        }

        // Keep the lock domain shared with in-flight requests from older versions.
        $name = HMDIA_Registration_Compatibility::legacy_lock_scope( $name );
        $lock_name = 'sav_' . substr( hash( 'sha256', (string) $name ), 0, 52 );
        $acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, $timeout ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return '1' === (string) $acquired ? array( 'backend' => 'mysql', 'name' => $lock_name, 'connection' => $wpdb ) : self::lock_busy();
    }

    public static function release_lock( $lock ) {
        if ( 'mysql' === $lock['backend'] ) {
            $wpdb = $lock['connection'];
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock['name'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            return;
        }

        $path = $lock['name'];
        if ( --self::$sqlite_locks[ $path ]['depth'] > 0 ) {
            return;
        }

        // Closing the independent PDO connection ends its transaction even if
        // execution left a callback through PHP exit instead of its finally block.
        unset( self::$sqlite_locks[ $path ] );
    }

    private static function acquire_sqlite_lock( $timeout ) {
        $configured = defined( 'DB_PATH' ) ? DB_PATH : ( defined( 'FQDB' ) ? FQDB : '' );
        $database = is_string( $configured ) && '' !== $configured ? realpath( $configured ) : false;
        if ( false === $database || ! is_file( $database ) || ! extension_loaded( 'pdo_sqlite' ) ) {
            return self::lock_unavailable();
        }

        $filename = basename( $database );
        if ( '\\' === DIRECTORY_SEPARATOR ) {
            $filename = strtolower( $filename );
        }
        $path = dirname( $database ) . DIRECTORY_SEPARATOR . '.hmdia-registration-' . substr( hash( 'sha256', $filename ), 0, 32 ) . '.lock.sqlite';
        $lock = array( 'backend' => 'sqlite', 'name' => $path );
        if ( isset( self::$sqlite_locks[ $path ] ) ) {
            ++self::$sqlite_locks[ $path ]['depth'];
            return $lock;
        }

        try {
            // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- Lock the empty sidecar without starting a transaction on WordPress's data connection.
            $connection = new PDO( 'sqlite:' . $path, null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ) );
            $connection->exec( 'PRAGMA busy_timeout = 0' );
        } catch ( PDOException $error ) {
            return self::lock_unavailable();
        }

        $deadline = hrtime( true ) + $timeout * 1e9;
        do {
            try {
                // Only the empty sidecar has an open transaction. WordPress and
                // its hooks remain free to use the real database independently.
                $connection->exec( 'BEGIN IMMEDIATE' );
                self::$sqlite_locks[ $path ] = array( 'connection' => $connection, 'depth' => 1 );
                return $lock;
            } catch ( PDOException $error ) {
                $code = (int) ( $error->errorInfo[1] ?? 0 ) & 0xff;
                if ( 5 !== $code && 6 !== $code ) {
                    return self::lock_unavailable();
                }
            }
            $remaining = (int) ( ( $deadline - hrtime( true ) ) / 1000 );
            if ( $remaining > 0 ) {
                usleep( min( 25000, $remaining ) );
            }
        } while ( hrtime( true ) < $deadline );

        return self::lock_busy();
    }

    private static function lock_unavailable() {
        return new WP_Error( 'sav_security_lock_unavailable', __( 'Security verification is temporarily unavailable. Please try again.', 'hmdia-login-registration' ) );
    }

    private static function lock_busy() {
        return new WP_Error( 'sav_security_busy', __( 'Another verification request is already being processed. Please try again.', 'hmdia-login-registration' ) );
    }

    public static function proxy_config() {
        $config = get_option( 'hmdia_security_proxy', false );
        if ( ! is_array( $config ) ) {
            $legacy = get_option( 'hmdia_vsl_settings', array() );
            $config = array(
                'mode' => isset( $legacy['trusted_proxy_mode'] ) ? $legacy['trusted_proxy_mode'] : 'none',
                'ranges' => isset( $legacy['trusted_proxy_ranges'] ) ? $legacy['trusted_proxy_ranges'] : '',
            );
        }
        return array(
            'mode' => isset( $config['mode'] ) && in_array( $config['mode'], array( 'none', 'custom', 'cloudflare' ), true ) ? $config['mode'] : 'none',
            'ranges' => isset( $config['ranges'] ) && is_string( $config['ranges'] ) ? $config['ranges'] : '',
        );
    }

    public static function set_proxy_config( $mode, $ranges ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return new WP_Error( 'proxy_permission', __( 'You cannot change proxy settings.', 'hmdia-login-registration' ) );
        }
        $mode = sanitize_key( $mode );
        if ( ! in_array( $mode, array( 'none', 'custom', 'cloudflare' ), true ) ) {
            return new WP_Error( 'proxy_invalid', __( 'Choose a valid trusted proxy mode.', 'hmdia-login-registration' ) );
        }
        $clean = array();
        foreach ( preg_split( '/[\r\n,]+/', (string) $ranges ) as $range ) {
            $range = trim( $range );
            if ( '' === $range ) { continue; }
            $parts = explode( '/', $range, 2 );
            $max = false !== strpos( $parts[0], ':' ) ? 128 : 32;
            if ( ! filter_var( $parts[0], FILTER_VALIDATE_IP ) || ( isset( $parts[1] ) && ( ! ctype_digit( $parts[1] ) || (int) $parts[1] < 1 || (int) $parts[1] > $max ) ) ) {
                return new WP_Error( 'proxy_invalid', __( 'Enter valid proxy IP addresses or CIDRs. Trusting every address is not allowed.', 'hmdia-login-registration' ) );
            }
            $clean[] = strtolower( $range );
        }
        if ( 'custom' === $mode && ! $clean ) {
            return new WP_Error( 'proxy_invalid', __( 'Enter the addresses of your trusted proxies.', 'hmdia-login-registration' ) );
        }
        update_option( 'hmdia_security_proxy', array( 'mode' => $mode, 'ranges' => implode( "\n", array_unique( $clean ) ) ), false );
        return true;
    }

    public static function trusted_proxy_ranges() {
        $config = self::proxy_config();
        $ranges = array();
        if ( 'custom' === $config['mode'] ) {
            $ranges = preg_split( '/[\r\n,]+/', $config['ranges'] );
        } elseif ( 'cloudflare' === $config['mode'] ) {
            $ranges = array(
                '173.245.48.0/20','103.21.244.0/22','103.22.200.0/22','103.31.4.0/22','141.101.64.0/18',
                '108.162.192.0/18','190.93.240.0/20','188.114.96.0/20','197.234.240.0/22','198.41.128.0/17',
                '162.158.0.0/15','104.16.0.0/13','104.24.0.0/14','172.64.0.0/13','131.0.72.0/22',
                '2400:cb00::/32','2606:4700::/32','2803:f800::/32','2405:b500::/32','2405:8100::/32',
                '2a06:98c0::/29','2c0f:f248::/32',
            );
        }
        $ranges = apply_filters( 'hmdia_vsl_trusted_proxy_ranges', $ranges, $config['mode'] );
        return (array) apply_filters( 'hmdia_registration_trusted_proxy_ips', (array) $ranges );
    }

    public static function trusted_proxy_request() {
        $remote = self::server_header( 'REMOTE_ADDR' );
        foreach ( self::trusted_proxy_ranges() as $range ) {
            if ( is_scalar( $range ) && self::ip_in_range( $remote, trim( (string) $range ) ) ) { return true; }
        }
        return false;
    }

    /** Canonical client IP; forwarded headers are accepted only from explicit peers. */
    public static function client_ip() {
        $remote = self::server_header( 'REMOTE_ADDR' );
        if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) { return 'Unknown'; }
        $remote = inet_ntop( inet_pton( $remote ) );
        if ( ! self::trusted_proxy_request() ) { return $remote; }
        $config = self::proxy_config();
        if ( 'cloudflare' === $config['mode'] ) {
            $candidate = self::server_header( 'HTTP_CF_CONNECTING_IP' );
            return filter_var( $candidate, FILTER_VALIDATE_IP ) ? inet_ntop( inet_pton( $candidate ) ) : $remote;
        }
        $header = self::server_header( 'HTTP_X_FORWARDED_FOR' );
        if ( strlen( $header ) > 4096 || '' === $header ) { return $remote; }
        $parts = array_map( 'trim', explode( ',', $header ) );
        $ranges = self::trusted_proxy_ranges();
        for ( $i = count( $parts ) - 1; $i >= 0; $i-- ) {
            $candidate = $parts[ $i ];
            if ( ! filter_var( $candidate, FILTER_VALIDATE_IP ) ) { return $remote; }
            $trusted = false;
            foreach ( $ranges as $range ) {
                if ( is_scalar( $range ) && self::ip_in_range( $candidate, trim( (string) $range ) ) ) { $trusted = true; break; }
            }
            if ( ! $trusted ) { return inet_ntop( inet_pton( $candidate ) ); }
        }
        return $remote;
    }

    public static function render_proxy_settings() {
        $config = self::proxy_config();
        ?>
        <details class="sav-general-block sav-diagnostics-section sav-trusted-proxy-settings" data-sav-proxy-settings>
            <summary><?php esc_html_e( 'Trusted proxies', 'hmdia-login-registration' ); ?></summary>
            <div class="sav-trusted-proxy-fields">
                <label class="sav-field sav-proxy-mode-field">
                    <span class="sav-option-label-line"><span><?php esc_html_e( 'Proxy mode', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'trusted_proxy_mode', __( 'Proxy mode', 'hmdia-login-registration' ), array( __( 'Identify visitor IP addresses for authentication limits and Traffic & IP Security.', 'hmdia-login-registration' ), __( 'Use Cloudflare only when it connects directly to WordPress. For an additional hosting proxy, choose Custom trusted proxies.', 'hmdia-login-registration' ) ) ); ?></span>
                    <select name="sav[trusted_proxy_mode]" data-sav-proxy-mode aria-controls="sav-trusted-proxy-ranges">
                        <option value="none" <?php selected( $config['mode'], 'none' ); ?>><?php esc_html_e( 'Direct connection', 'hmdia-login-registration' ); ?></option>
                        <option value="cloudflare" <?php selected( $config['mode'], 'cloudflare' ); ?>>Cloudflare</option>
                        <option value="custom" <?php selected( $config['mode'], 'custom' ); ?>><?php esc_html_e( 'Custom trusted proxies', 'hmdia-login-registration' ); ?></option>
                    </select>
                </label>

                <div id="sav-trusted-proxy-ranges" data-sav-proxy-ranges <?php echo 'custom' === $config['mode'] ? '' : 'hidden'; ?>>
                    <label class="sav-field">
                        <span class="sav-option-label-line"><span><?php esc_html_e( 'Trusted IP addresses or CIDRs', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'trusted_proxy_ranges', __( 'Trusted IP addresses or CIDRs', 'hmdia-login-registration' ), array( __( 'Enter only your trusted proxy addresses or networks, one per line. HMDIA reads their X-Forwarded-For header.', 'hmdia-login-registration' ) ) ); ?></span>
                        <textarea name="sav[trusted_proxy_ranges]" rows="4"><?php echo esc_textarea( $config['ranges'] ); ?></textarea>
                    </label>
                </div>
            </div>
        </details>
        <?php
    }

    private static function ip_in_range( $ip, $range ) {
        if ( '' === $range ) {
            return false;
        }
        if ( false === strpos( $range, '/' ) ) {
            return false !== @inet_pton( $range ) && false !== @inet_pton( $ip ) && hash_equals( inet_pton( $range ), inet_pton( $ip ) );
        }

        list( $network, $prefix ) = array_pad( explode( '/', $range, 2 ), 2, '' );
        $ip_bin      = @inet_pton( $ip );
        $network_bin = @inet_pton( $network );
        if ( false === $ip_bin || false === $network_bin || strlen( $ip_bin ) !== strlen( $network_bin ) || ! is_numeric( $prefix ) ) {
            return false;
        }

        $prefix = (int) $prefix;
        $bits   = strlen( $ip_bin ) * 8;
        if ( $prefix < 0 || $prefix > $bits ) {
            return false;
        }
        $bytes = intdiv( $prefix, 8 );
        $rest  = $prefix % 8;
        if ( $bytes && substr( $ip_bin, 0, $bytes ) !== substr( $network_bin, 0, $bytes ) ) {
            return false;
        }
        if ( 0 === $rest ) {
            return true;
        }
        $mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
        return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $network_bin[ $bytes ] ) & $mask );
    }
}
