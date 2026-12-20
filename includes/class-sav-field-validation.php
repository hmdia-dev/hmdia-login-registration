<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Format validation shared by Registration and Form Builder input fields. */
final class HMDIA_Registration_Field_Validation {
    public static function email( $raw ) {
        $value = trim( $raw, " \t\r\n" );
        if ( '' === $value ) {
            return '';
        }
        if ( strlen( $value ) <= 254 && is_email( $value ) && sanitize_email( $value ) === $value ) {
            // WordPress permits repeated and edge dots in the part before @.
            $local = strstr( $value, '@', true );
            if ( is_string( $local ) && '' !== $local && strlen( $local ) <= 64 && '.' !== $local[0] && '.' !== substr( $local, -1 ) && false === strpos( $local, '..' ) ) {
                return $value;
            }
        }
        return new WP_Error( 'hmdia_field_email', __( 'Enter a valid email address, such as name@example.com.', 'hmdia-login-registration' ) );
    }

    public static function url( $raw ) {
        $value = trim( $raw, " \t\r\n" );
        if ( '' === $value ) {
            return '';
        }
        $parts = strlen( $value ) <= 4096 && preg_match( '~\Ahttps?://[^\x00-\x20\x7f\s<>"\\\\]+\z~iu', $value ) ? wp_parse_url( $value ) : false;
        $host = is_array( $parts ) ? ( $parts['host'] ?? '' ) : '';
        if ( '' !== $host && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && self::website_host( $host ) ) {
            $clean = esc_url_raw( $value, array( 'http', 'https' ) );
            if ( '' !== $clean ) {
                return $clean;
            }
        }
        return new WP_Error( 'hmdia_field_url', __( 'Enter a complete website address starting with http:// or https://.', 'hmdia-login-registration' ) );
    }

    private static function website_host( $host ) {
        if ( 'localhost' === strtolower( $host ) || false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
            return true;
        }
        $label = '[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?';
        return strlen( $host ) <= 254 && ! preg_match( '/\A[0-9.]+\z/', $host ) &&
            1 === preg_match( '/\A' . $label . '(?:\.' . $label . ')+\.?\z/u', $host );
    }

    public static function date( $raw ) {
        $value = trim( $raw );
        if ( '' === $value || ( preg_match( '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts ) &&
            checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) ) {
            return $value;
        }
        return new WP_Error( 'hmdia_field_date', __( 'Enter a valid calendar date.', 'hmdia-login-registration' ) );
    }

    public static function number_settings( $field ) {
        $settings = array_fill_keys( array( 'min', 'max', 'step' ), '' );
        foreach ( $settings as $key => $default ) {
            $raw = isset( $field[ $key ] ) && is_scalar( $field[ $key ] ) ? trim( (string) $field[ $key ] ) : '';
            if ( 'step' === $key && 'any' === strtolower( $raw ) ) {
                $settings[ $key ] = 'any';
            } elseif ( self::is_number( $raw ) && ( 'step' !== $key || (float) $raw > 0 ) ) {
                $settings[ $key ] = $raw;
            }
        }
        if ( '' !== $settings['min'] && '' !== $settings['max'] && (float) $settings['min'] > (float) $settings['max'] ) {
            list( $settings['min'], $settings['max'] ) = array( $settings['max'], $settings['min'] );
        }
        return $settings;
    }

    private static function is_number( $value ) {
        return 1 === preg_match( '/\A-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?\z/', $value ) && is_finite( (float) $value );
    }

    public static function number( $raw, $field ) {
        $value = trim( $raw );
        if ( '' === $value ) {
            return '';
        }
        if ( ! self::is_number( $value ) ) {
            return new WP_Error( 'hmdia_field_number', __( 'Enter a valid number.', 'hmdia-login-registration' ) );
        }
        $field += array( 'min' => '', 'max' => '', 'step' => '' );
        $number = (float) $value;
        if ( '' !== $field['min'] && $number < (float) $field['min'] ) {
            /* translators: %s: minimum value. */
            return new WP_Error( 'hmdia_field_number_min', sprintf( __( 'Enter a number greater than or equal to %s.', 'hmdia-login-registration' ), $field['min'] ) );
        }
        if ( '' !== $field['max'] && $number > (float) $field['max'] ) {
            /* translators: %s: maximum value. */
            return new WP_Error( 'hmdia_field_number_max', sprintf( __( 'Enter a number less than or equal to %s.', 'hmdia-login-registration' ), $field['max'] ) );
        }
        if ( '' !== $field['step'] && 'any' !== $field['step'] ) {
            $step = (float) $field['step'];
            $base = (float) $field['min'];
            $increments = ( $number - $base ) / $step;
            $tolerance = min( 1e-7, 4 * PHP_FLOAT_EPSILON * max( 1, abs( $number / $step ), abs( $base / $step ), abs( $increments ) ) );
            if ( ! is_finite( $increments ) || abs( $increments - round( $increments ) ) > $tolerance ) {
                /* translators: %s: allowed number increment. */
                return new WP_Error( 'hmdia_field_number_step', sprintf( __( 'Enter a value in increments of %s.', 'hmdia-login-registration' ), $field['step'] ) );
            }
        }
        return $value;
    }

    private static function phone_plans() {
        static $plans;
        if ( null === $plans ) {
            $json = file_get_contents( HMDIA_REGISTRATION_DIR . 'assets/vendor/phone-numbering-plans/regions.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read bundled, immutable numbering metadata.
            $plans = is_string( $json ) ? ( json_decode( $json, true ) ?: array() ) : array();
        }
        return $plans;
    }

    /** Local number limits for the Registration and Form Builder phone controls. */
    public static function phone_length_limits() {
        $limits = array();
        $by_code = array();
        foreach ( self::phone_plans() as $iso => $plan ) {
            $code = $plan['code'];
            $limit = array(
                'max'     => $plan['max'],
                'display' => $plan['display'],
                'example' => $plan['example'],
            );
            if ( isset( $plan['trunk'] ) ) {
                $limit['trunk'] = $plan['trunk'];
            }
            // The +1 selector already provides the NANP dialing prefix.
            if ( '1' !== $code && '' !== $plan['prefix'] ) {
                $limit['prefix'] = $plan['prefix'];
                if ( '' !== $plan['transform'] ) {
                    $limit['transform'] = $plan['transform'];
                }
            }
            $limits[ $iso ] = $limit;
            if ( ! isset( $by_code[ $code ] ) || $limit['max'] > $by_code[ $code ]['max'] ) {
                $by_code[ $code ] = $limit;
            }
        }
        foreach ( HMDIA_Registration_Registration_Fields::countries() as $iso => $country ) {
            $code = substr( $country['dial'], 1 );
            if ( ! isset( $limits[ $iso ] ) && isset( $by_code[ $code ] ) ) {
                $limits[ $iso ] = $by_code[ $code ];
            }
        }
        return $limits;
    }

    public static function enqueue_phone_display_formats() {
        static $added = false;
        $handle = 'hmdia-registration-registration-fields';
        if ( $added || ! wp_script_is( $handle, 'enqueued' ) ) {
            return;
        }
        $formats = array_column( array_filter( self::phone_plans(), static function ( $plan ) {
            return isset( $plan['formats'] );
        } ), 'formats', 'display' );
        $added = wp_add_inline_script( $handle, 'window.HMDIA_Phone_Display_Formats = ' . wp_json_encode( $formats ) . ';', 'before' );
    }

    public static function phone_example( $region ) {
        return self::phone_plans()[ $region ]['example'] ?? '';
    }

    public static function phone_examples() {
        return array_map( static function ( $plan ) {
            return $plan['example'];
        }, self::phone_plans() );
    }

    /**
     * Normalize national or +international input for a selected region.
     * A null region permits international input from cached forms without a selector.
     */
    public static function phone( $raw, $region ) {
        $value = trim( $raw, " \t\r\n" );
        if ( '' === $value ) {
            return '';
        }
        $error = new WP_Error( 'hmdia_field_phone', __( 'Enter a valid phone number for the selected country, or change the country.', 'hmdia-login-registration' ) );
        if ( strlen( $value ) > 120 || ! preg_match( '/\A\+?[0-9().\h-]+\z/u', $value ) ) {
            return new WP_Error( 'hmdia_field_phone_format', __( 'Use digits, spaces, dashes, periods, or parentheses, with a plus sign only at the start.', 'hmdia-login-registration' ) );
        }
        $plans = self::phone_plans();
        $digits = preg_replace( '/[^0-9]+/', '', $value );
        $international = '+' === $value[0];
        if ( '' === $digits || ( ! $international && null === $region ) ) {
            return $error;
        }
        $candidates = $plans;
        if ( null !== $region ) {
            if ( isset( $plans[ $region ] ) ) {
                $candidates = array( $plans[ $region ] );
            } else {
                // Some territories share another region's plan with no separate metadata.
                $countries = HMDIA_Registration_Registration_Fields::countries();
                $calling_code = substr( $countries[ $region ]['dial'] ?? '', 1 );
                $candidates = array_filter( $plans, static function ( $plan ) use ( $calling_code ) {
                    return $calling_code === $plan['code'];
                } );
            }
        }
        foreach ( $candidates as $plan ) {
            $code = $plan['code'];
            if ( $international && 0 !== strpos( $digits, $code ) ) {
                continue;
            }
            $national = $international ? substr( $digits, strlen( $code ) ) : $digits;
            $variants = array( $national );
            if ( '' !== $plan['prefix'] && preg_match( '~\A(?:' . $plan['prefix'] . ')~D', $national, $captures ) && '' !== $captures[0] ) {
                $replace = '' !== $plan['transform'] && count( $captures ) > 1 && '' !== end( $captures );
                $variants[] = $replace ? preg_replace( '~\A(?:' . $plan['prefix'] . ')~D', $plan['transform'], $national, 1 ) : substr( $national, strlen( $captures[0] ) );
            }
            foreach ( array_unique( $variants ) as $candidate ) {
                if ( strlen( $code . $candidate ) > 15 || ! preg_match( '~\A(?:' . $plan['general'] . ')\z~D', $candidate ) ) {
                    continue;
                }
                foreach ( $plan['patterns'] as $pattern ) {
                    if ( preg_match( '~\A(?:' . $pattern . ')\z~D', $candidate ) ) {
                        return '+' . $code . $candidate;
                    }
                }
            }
        }
        return $error;
    }
}
