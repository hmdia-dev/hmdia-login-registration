<?php
/**
 * Registration custom fields and international phone helpers.
 *
 * @package Site_Access
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-hmdia-registration-field-storage.php';

class HMDIA_Registration_Registration_Fields {
    private static $email_only = array();
    const MAX_FIELDS = 20;
    const MAX_VISUAL_BLOCKS = 12;

    /** Core provides Registration column layouts in the builder and public form. */
    const LAYOUT_API_VERSION = 1;
    const FREE_FIELD_TYPES_API_VERSION = 1;

    public static function countries( $localize = false ) {
        $countries = array(
            'AF' => array( 'name' => 'Afghanistan', 'dial' => '+93' ),
            'AL' => array( 'name' => 'Albania', 'dial' => '+355' ),
            'DZ' => array( 'name' => 'Algeria', 'dial' => '+213' ),
            'AS' => array( 'name' => 'American Samoa', 'dial' => '+1684' ),
            'AO' => array( 'name' => 'Angola', 'dial' => '+244' ),
            'AI' => array( 'name' => 'Anguilla', 'dial' => '+1264' ),
            'AG' => array( 'name' => 'Antigua and Barbuda', 'dial' => '+1268' ),
            'AR' => array( 'name' => 'Argentina', 'dial' => '+54' ),
            'AM' => array( 'name' => 'Armenia', 'dial' => '+374' ),
            'AW' => array( 'name' => 'Aruba', 'dial' => '+297' ),
            'AU' => array( 'name' => 'Australia', 'dial' => '+61' ),
            'AT' => array( 'name' => 'Austria', 'dial' => '+43' ),
            'AZ' => array( 'name' => 'Azerbaijan', 'dial' => '+994' ),
            'BH' => array( 'name' => 'Bahrain', 'dial' => '+973' ),
            'BD' => array( 'name' => 'Bangladesh', 'dial' => '+880' ),
            'BB' => array( 'name' => 'Barbados', 'dial' => '+1246' ),
            'BY' => array( 'name' => 'Belarus', 'dial' => '+375' ),
            'BE' => array( 'name' => 'Belgium', 'dial' => '+32' ),
            'BZ' => array( 'name' => 'Belize', 'dial' => '+501' ),
            'BJ' => array( 'name' => 'Benin', 'dial' => '+229' ),
            'BM' => array( 'name' => 'Bermuda', 'dial' => '+1441' ),
            'BT' => array( 'name' => 'Bhutan', 'dial' => '+975' ),
            'BO' => array( 'name' => 'Bolivia', 'dial' => '+591' ),
            'BA' => array( 'name' => 'Bosnia and Herzegovina', 'dial' => '+387' ),
            'BW' => array( 'name' => 'Botswana', 'dial' => '+267' ),
            'BR' => array( 'name' => 'Brazil', 'dial' => '+55' ),
            'IO' => array( 'name' => 'British Indian Ocean Territory', 'dial' => '+246' ),
            'BN' => array( 'name' => 'Brunei', 'dial' => '+673' ),
            'BG' => array( 'name' => 'Bulgaria', 'dial' => '+359' ),
            'BF' => array( 'name' => 'Burkina Faso', 'dial' => '+226' ),
            'BI' => array( 'name' => 'Burundi', 'dial' => '+257' ),
            'KH' => array( 'name' => 'Cambodia', 'dial' => '+855' ),
            'CM' => array( 'name' => 'Cameroon', 'dial' => '+237' ),
            'CA' => array( 'name' => 'Canada', 'dial' => '+1' ),
            'CV' => array( 'name' => 'Cape Verde', 'dial' => '+238' ),
            'KY' => array( 'name' => 'Cayman Islands', 'dial' => '+1345' ),
            'CF' => array( 'name' => 'Central African Republic', 'dial' => '+236' ),
            'TD' => array( 'name' => 'Chad', 'dial' => '+235' ),
            'CL' => array( 'name' => 'Chile', 'dial' => '+56' ),
            'CN' => array( 'name' => 'China', 'dial' => '+86' ),
            'CX' => array( 'name' => 'Christmas Island', 'dial' => '+61' ),
            'CC' => array( 'name' => 'Cocos (Keeling) Islands', 'dial' => '+61' ),
            'CO' => array( 'name' => 'Colombia', 'dial' => '+57' ),
            'KM' => array( 'name' => 'Comoros', 'dial' => '+269' ),
            'CK' => array( 'name' => 'Cook Islands', 'dial' => '+682' ),
            'CR' => array( 'name' => 'Costa Rica', 'dial' => '+506' ),
            'HR' => array( 'name' => 'Croatia', 'dial' => '+385' ),
            'CU' => array( 'name' => 'Cuba', 'dial' => '+53' ),
            'CY' => array( 'name' => 'Cyprus', 'dial' => '+357' ),
            'CZ' => array( 'name' => 'Czech Republic', 'dial' => '+420' ),
            'CD' => array( 'name' => 'Democratic Republic of the Congo', 'dial' => '+243' ),
            'DK' => array( 'name' => 'Denmark', 'dial' => '+45' ),
            'DJ' => array( 'name' => 'Djibouti', 'dial' => '+253' ),
            'DM' => array( 'name' => 'Dominica', 'dial' => '+1767' ),
            'DO' => array( 'name' => 'Dominican Republic', 'dial' => '+1809' ),
            'TL' => array( 'name' => 'East Timor', 'dial' => '+670' ),
            'EC' => array( 'name' => 'Ecuador', 'dial' => '+593' ),
            'EG' => array( 'name' => 'Egypt', 'dial' => '+20' ),
            'SV' => array( 'name' => 'El Salvador', 'dial' => '+503' ),
            'GQ' => array( 'name' => 'Equatorial Guinea', 'dial' => '+240' ),
            'ER' => array( 'name' => 'Eritrea', 'dial' => '+291' ),
            'EE' => array( 'name' => 'Estonia', 'dial' => '+372' ),
            'ET' => array( 'name' => 'Ethiopia', 'dial' => '+251' ),
            'FK' => array( 'name' => 'Falkland Islands', 'dial' => '+500' ),
            'FO' => array( 'name' => 'Faroe Islands', 'dial' => '+298' ),
            'FM' => array( 'name' => 'Federated States of Micronesia', 'dial' => '+691' ),
            'FJ' => array( 'name' => 'Fiji', 'dial' => '+679' ),
            'FI' => array( 'name' => 'Finland', 'dial' => '+358' ),
            'FR' => array( 'name' => 'France', 'dial' => '+33' ),
            'GF' => array( 'name' => 'French Guiana', 'dial' => '+594' ),
            'PF' => array( 'name' => 'French Polynesia', 'dial' => '+689' ),
            'GA' => array( 'name' => 'Gabon', 'dial' => '+241' ),
            'GE' => array( 'name' => 'Georgia', 'dial' => '+995' ),
            'DE' => array( 'name' => 'Germany', 'dial' => '+49' ),
            'GH' => array( 'name' => 'Ghana', 'dial' => '+233' ),
            'GI' => array( 'name' => 'Gibraltar', 'dial' => '+350' ),
            'GR' => array( 'name' => 'Greece', 'dial' => '+30' ),
            'GL' => array( 'name' => 'Greenland', 'dial' => '+299' ),
            'GD' => array( 'name' => 'Grenada', 'dial' => '+1473' ),
            'GP' => array( 'name' => 'Guadeloupe', 'dial' => '+590' ),
            'GU' => array( 'name' => 'Guam', 'dial' => '+1671' ),
            'GT' => array( 'name' => 'Guatemala', 'dial' => '+502' ),
            'GG' => array( 'name' => 'Guernsey', 'dial' => '+44' ),
            'GN' => array( 'name' => 'Guinea', 'dial' => '+224' ),
            'GW' => array( 'name' => 'Guinea-Bissau', 'dial' => '+245' ),
            'GY' => array( 'name' => 'Guyana', 'dial' => '+592' ),
            'HT' => array( 'name' => 'Haiti', 'dial' => '+509' ),
            'HN' => array( 'name' => 'Honduras', 'dial' => '+504' ),
            'HK' => array( 'name' => 'Hong Kong', 'dial' => '+852' ),
            'HU' => array( 'name' => 'Hungary', 'dial' => '+36' ),
            'IS' => array( 'name' => 'Iceland', 'dial' => '+354' ),
            'IN' => array( 'name' => 'India', 'dial' => '+91' ),
            'ID' => array( 'name' => 'Indonesia', 'dial' => '+62' ),
            'IR' => array( 'name' => 'Iran', 'dial' => '+98' ),
            'IQ' => array( 'name' => 'Iraq', 'dial' => '+964' ),
            'IE' => array( 'name' => 'Ireland', 'dial' => '+353' ),
            'IM' => array( 'name' => 'Isle of Man', 'dial' => '+44' ),
            'IL' => array( 'name' => 'Israel', 'dial' => '+972' ),
            'IT' => array( 'name' => 'Italy', 'dial' => '+39' ),
            'CI' => array( 'name' => 'Ivory Coast', 'dial' => '+225' ),
            'JM' => array( 'name' => 'Jamaica', 'dial' => '+1876' ),
            'JP' => array( 'name' => 'Japan', 'dial' => '+81' ),
            'JE' => array( 'name' => 'Jersey', 'dial' => '+44' ),
            'JO' => array( 'name' => 'Jordan', 'dial' => '+962' ),
            'KZ' => array( 'name' => 'Kazakhstan', 'dial' => '+76' ),
            'KE' => array( 'name' => 'Kenya', 'dial' => '+254' ),
            'KI' => array( 'name' => 'Kiribati', 'dial' => '+686' ),
            'KW' => array( 'name' => 'Kuwait', 'dial' => '+965' ),
            'KG' => array( 'name' => 'Kyrgyzstan', 'dial' => '+996' ),
            'LA' => array( 'name' => 'Laos', 'dial' => '+856' ),
            'LV' => array( 'name' => 'Latvia', 'dial' => '+371' ),
            'LB' => array( 'name' => 'Lebanon', 'dial' => '+961' ),
            'LS' => array( 'name' => 'Lesotho', 'dial' => '+266' ),
            'LR' => array( 'name' => 'Liberia', 'dial' => '+231' ),
            'LY' => array( 'name' => 'Libya', 'dial' => '+218' ),
            'LI' => array( 'name' => 'Liechtenstein', 'dial' => '+423' ),
            'LT' => array( 'name' => 'Lithuania', 'dial' => '+370' ),
            'LU' => array( 'name' => 'Luxembourg', 'dial' => '+352' ),
            'MO' => array( 'name' => 'Macau', 'dial' => '+853' ),
            'MG' => array( 'name' => 'Madagascar', 'dial' => '+261' ),
            'MW' => array( 'name' => 'Malawi', 'dial' => '+265' ),
            'MY' => array( 'name' => 'Malaysia', 'dial' => '+60' ),
            'MV' => array( 'name' => 'Maldives', 'dial' => '+960' ),
            'ML' => array( 'name' => 'Mali', 'dial' => '+223' ),
            'MT' => array( 'name' => 'Malta', 'dial' => '+356' ),
            'MH' => array( 'name' => 'Marshall Islands', 'dial' => '+692' ),
            'MQ' => array( 'name' => 'Martinique', 'dial' => '+596' ),
            'MR' => array( 'name' => 'Mauritania', 'dial' => '+222' ),
            'MU' => array( 'name' => 'Mauritius', 'dial' => '+230' ),
            'YT' => array( 'name' => 'Mayotte', 'dial' => '+262' ),
            'MX' => array( 'name' => 'Mexico', 'dial' => '+52' ),
            'MD' => array( 'name' => 'Moldova', 'dial' => '+373' ),
            'MC' => array( 'name' => 'Monaco', 'dial' => '+377' ),
            'MN' => array( 'name' => 'Mongolia', 'dial' => '+976' ),
            'MS' => array( 'name' => 'Montserrat', 'dial' => '+1664' ),
            'MA' => array( 'name' => 'Morocco', 'dial' => '+212' ),
            'MZ' => array( 'name' => 'Mozambique', 'dial' => '+258' ),
            'NA' => array( 'name' => 'Namibia', 'dial' => '+264' ),
            'NR' => array( 'name' => 'Nauru', 'dial' => '+674' ),
            'NP' => array( 'name' => 'Nepal', 'dial' => '+977' ),
            'NL' => array( 'name' => 'Netherlands', 'dial' => '+31' ),
            'NC' => array( 'name' => 'New Caledonia', 'dial' => '+687' ),
            'NZ' => array( 'name' => 'New Zealand', 'dial' => '+64' ),
            'NI' => array( 'name' => 'Nicaragua', 'dial' => '+505' ),
            'NE' => array( 'name' => 'Niger', 'dial' => '+227' ),
            'NG' => array( 'name' => 'Nigeria', 'dial' => '+234' ),
            'NU' => array( 'name' => 'Niue', 'dial' => '+683' ),
            'NF' => array( 'name' => 'Norfolk Island', 'dial' => '+672' ),
            'KP' => array( 'name' => 'North Korea', 'dial' => '+850' ),
            'MP' => array( 'name' => 'Northern Mariana Islands', 'dial' => '+1670' ),
            'NO' => array( 'name' => 'Norway', 'dial' => '+47' ),
            'OM' => array( 'name' => 'Oman', 'dial' => '+968' ),
            'PK' => array( 'name' => 'Pakistan', 'dial' => '+92' ),
            'PW' => array( 'name' => 'Palau', 'dial' => '+680' ),
            'PA' => array( 'name' => 'Panama', 'dial' => '+507' ),
            'PG' => array( 'name' => 'Papua New Guinea', 'dial' => '+675' ),
            'PY' => array( 'name' => 'Paraguay', 'dial' => '+595' ),
            'PE' => array( 'name' => 'Peru', 'dial' => '+51' ),
            'PH' => array( 'name' => 'Philippines', 'dial' => '+63' ),
            'PN' => array( 'name' => 'Pitcairn Islands', 'dial' => '+64' ),
            'PL' => array( 'name' => 'Poland', 'dial' => '+48' ),
            'PT' => array( 'name' => 'Portugal', 'dial' => '+351' ),
            'PR' => array( 'name' => 'Puerto Rico', 'dial' => '+1787' ),
            'QA' => array( 'name' => 'Qatar', 'dial' => '+974' ),
            'MK' => array( 'name' => 'Republic of Macedonia', 'dial' => '+389' ),
            'CG' => array( 'name' => 'Republic of the Congo', 'dial' => '+242' ),
            'RO' => array( 'name' => 'Romania', 'dial' => '+40' ),
            'RU' => array( 'name' => 'Russia', 'dial' => '+7' ),
            'RW' => array( 'name' => 'Rwanda', 'dial' => '+250' ),
            'RE' => array( 'name' => 'Réunion', 'dial' => '+262' ),
            'SH' => array( 'name' => 'Saint Helena', 'dial' => '+290' ),
            'KN' => array( 'name' => 'Saint Kitts and Nevis', 'dial' => '+1869' ),
            'LC' => array( 'name' => 'Saint Lucia', 'dial' => '+1758' ),
            'PM' => array( 'name' => 'Saint Pierre and Miquelon', 'dial' => '+508' ),
            'VC' => array( 'name' => 'Saint Vincent and the Grenadines', 'dial' => '+1784' ),
            'WS' => array( 'name' => 'Samoa', 'dial' => '+685' ),
            'SM' => array( 'name' => 'San Marino', 'dial' => '+378' ),
            'SA' => array( 'name' => 'Saudi Arabia', 'dial' => '+966' ),
            'SN' => array( 'name' => 'Senegal', 'dial' => '+221' ),
            'RS' => array( 'name' => 'Serbia', 'dial' => '+381' ),
            'SC' => array( 'name' => 'Seychelles', 'dial' => '+248' ),
            'SL' => array( 'name' => 'Sierra Leone', 'dial' => '+232' ),
            'SG' => array( 'name' => 'Singapore', 'dial' => '+65' ),
            'SK' => array( 'name' => 'Slovakia', 'dial' => '+421' ),
            'SI' => array( 'name' => 'Slovenia', 'dial' => '+386' ),
            'SB' => array( 'name' => 'Solomon Islands', 'dial' => '+677' ),
            'SO' => array( 'name' => 'Somalia', 'dial' => '+252' ),
            'ZA' => array( 'name' => 'South Africa', 'dial' => '+27' ),
            'GS' => array( 'name' => 'South Georgia', 'dial' => '+500' ),
            'KR' => array( 'name' => 'South Korea', 'dial' => '+82' ),
            'SS' => array( 'name' => 'South Sudan', 'dial' => '+211' ),
            'ES' => array( 'name' => 'Spain', 'dial' => '+34' ),
            'LK' => array( 'name' => 'Sri Lanka', 'dial' => '+94' ),
            'SD' => array( 'name' => 'Sudan', 'dial' => '+249' ),
            'SR' => array( 'name' => 'Suriname', 'dial' => '+597' ),
            'SJ' => array( 'name' => 'Svalbard and Jan Mayen', 'dial' => '+4779' ),
            'SZ' => array( 'name' => 'Swaziland', 'dial' => '+268' ),
            'SE' => array( 'name' => 'Sweden', 'dial' => '+46' ),
            'CH' => array( 'name' => 'Switzerland', 'dial' => '+41' ),
            'SY' => array( 'name' => 'Syria', 'dial' => '+963' ),
            'ST' => array( 'name' => 'São Tomé and Príncipe', 'dial' => '+239' ),
            'TW' => array( 'name' => 'Taiwan', 'dial' => '+886' ),
            'TJ' => array( 'name' => 'Tajikistan', 'dial' => '+992' ),
            'TZ' => array( 'name' => 'Tanzania', 'dial' => '+255' ),
            'TH' => array( 'name' => 'Thailand', 'dial' => '+66' ),
            'BS' => array( 'name' => 'The Bahamas', 'dial' => '+1242' ),
            'GM' => array( 'name' => 'The Gambia', 'dial' => '+220' ),
            'TG' => array( 'name' => 'Togo', 'dial' => '+228' ),
            'TK' => array( 'name' => 'Tokelau', 'dial' => '+690' ),
            'TO' => array( 'name' => 'Tonga', 'dial' => '+676' ),
            'TT' => array( 'name' => 'Trinidad and Tobago', 'dial' => '+1868' ),
            'TN' => array( 'name' => 'Tunisia', 'dial' => '+216' ),
            'TR' => array( 'name' => 'Turkey', 'dial' => '+90' ),
            'TM' => array( 'name' => 'Turkmenistan', 'dial' => '+993' ),
            'TV' => array( 'name' => 'Tuvalu', 'dial' => '+688' ),
            'UG' => array( 'name' => 'Uganda', 'dial' => '+256' ),
            'UA' => array( 'name' => 'Ukraine', 'dial' => '+380' ),
            'AE' => array( 'name' => 'United Arab Emirates', 'dial' => '+971' ),
            'GB' => array( 'name' => 'United Kingdom', 'dial' => '+44' ),
            'US' => array( 'name' => 'United States', 'dial' => '+1' ),
            'UY' => array( 'name' => 'Uruguay', 'dial' => '+598' ),
            'UZ' => array( 'name' => 'Uzbekistan', 'dial' => '+998' ),
            'VU' => array( 'name' => 'Vanuatu', 'dial' => '+678' ),
            'VE' => array( 'name' => 'Venezuela', 'dial' => '+58' ),
            'VN' => array( 'name' => 'Vietnam', 'dial' => '+84' ),
            'WF' => array( 'name' => 'Wallis and Futuna', 'dial' => '+681' ),
            'EH' => array( 'name' => 'Western Sahara', 'dial' => '+212' ),
            'YE' => array( 'name' => 'Yemen', 'dial' => '+967' ),
            'ZM' => array( 'name' => 'Zambia', 'dial' => '+260' ),
            'ZW' => array( 'name' => 'Zimbabwe', 'dial' => '+263' ),
        );
        if ( $localize ) {
            foreach ( $countries as $iso => $country ) {
                $countries[ $iso ]['name'] = HMDIA_Registration_Multilingual::stock_text( $country['name'] );
            }
        }
        return $countries;
    }

    public static function flag( $iso ) {
        $iso = strtoupper( sanitize_key( (string) $iso ) );
        if ( 2 !== strlen( $iso ) ) {
            return '🌐';
        }
        $first  = ord( $iso[0] ) - 65 + 0x1F1E6;
        $second = ord( $iso[1] ) - 65 + 0x1F1E6;
        if ( function_exists( 'mb_chr' ) ) {
            return mb_chr( $first, 'UTF-8' ) . mb_chr( $second, 'UTF-8' );
        }
        return html_entity_decode( '&#' . $first . ';&#' . $second . ';', ENT_NOQUOTES, 'UTF-8' );
    }

    public static function default_country() {
        $candidate = '';
        if ( function_exists( 'get_option' ) ) {
            $woo_country = (string) get_option( 'woocommerce_default_country', '' );
            if ( $woo_country ) {
                $parts = explode( ':', $woo_country );
                $candidate = strtoupper( sanitize_key( $parts[0] ) );
            }
        }
        if ( ! $candidate && function_exists( 'get_locale' ) ) {
            $locale = (string) get_locale();
            if ( preg_match( '/[_-]([A-Za-z]{2})$/', $locale, $m ) ) {
                $candidate = strtoupper( $m[1] );
            }
        }
        return self::normalize_country( $candidate ?: 'US' );
    }

    public static function normalize_country( $iso ) {
        $iso = strtoupper( sanitize_key( (string) $iso ) );
        $countries = self::countries();
        return isset( $countries[ $iso ] ) ? $iso : 'US';
    }

    /** Address controls share the same saved visibility map in both form builders. */
    public static function address_part_labels() {
        return array(
            'line1'   => __( 'Address line 1', 'hmdia-login-registration' ),
            'line2'   => __( 'Address line 2', 'hmdia-login-registration' ),
            'city'    => __( 'City', 'hmdia-login-registration' ),
            'state'   => __( 'State / Province', 'hmdia-login-registration' ),
            'postal'  => __( 'Postal / ZIP code', 'hmdia-login-registration' ),
            'country' => __( 'Country', 'hmdia-login-registration' ),
        );
    }

    public static function address_parts( $field ) {
        $parts = array_fill_keys( array_keys( self::address_part_labels() ), 1 );
        if ( ! is_array( $field ) || ! array_key_exists( 'address_parts', $field ) || ! is_array( $field['address_parts'] ) ) {
            return $parts;
        }
        foreach ( $parts as $part => $enabled ) {
            $parts[ $part ] = isset( $field['address_parts'][ $part ] ) && in_array( $field['address_parts'][ $part ], array( 1, '1', true ), true ) ? 1 : 0;
        }
        return $parts;
    }

    /** An unset address default stays empty, preserving existing address forms. */
    public static function address_default_country( $field ) {
        if ( ! is_array( $field ) || ! isset( $field['address_default_country'] ) || ! is_string( $field['address_default_country'] ) ) {
            return '';
        }
        $country = strtoupper( trim( $field['address_default_country'] ) );
        return isset( self::countries()[ $country ] ) ? $country : '';
    }

    public static function country_options() {
        $options = array();
        foreach ( self::countries( true ) as $iso => $country ) {
            $options[ $iso ] = self::flag( $iso ) . ' ' . $country['name'] . ' (' . $country['dial'] . ')';
        }
        return $options;
    }

    public static function allowed_types() {
        return array(
            'text', 'email', 'phone', 'number', 'url', 'date', 'datetime', 'textarea',
            'select', 'multiselect', 'checkbox', 'radio', 'country', 'address', 'file', 'hidden',
        );
    }

    public static function pro_types() {
        return array();
    }

    public static function is_pro() {
        return class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::available( 'advanced-registration-fields' );
    }

    public static function type_requires_pro( $type ) {
        return in_array( sanitize_key( (string) $type ), self::pro_types(), true );
    }

    private static function effective_definitions( $definitions ) {
        $definitions = self::sanitize_definitions( $definitions );
        $types = apply_filters( 'hmdia_registration_field_types', self::allowed_types() );
        return array_values( array_filter( $definitions, static function ( $field ) use ( $types ) { return in_array( $field['type'], $types, true ); } ) );
    }

    public static function type_labels() {
        return array(
            'text'        => __( 'Input', 'hmdia-login-registration' ),
            'email'       => __( 'Email', 'hmdia-login-registration' ),
            'phone'       => __( 'Phone', 'hmdia-login-registration' ),
            'number'      => __( 'Number', 'hmdia-login-registration' ),
            'url'         => __( 'Website / URL', 'hmdia-login-registration' ),
            'date'        => __( 'Date', 'hmdia-login-registration' ),
            'datetime'    => __( 'Date & time', 'hmdia-login-registration' ),
            'textarea'    => __( 'Textarea', 'hmdia-login-registration' ),
            'select'      => __( 'Select', 'hmdia-login-registration' ),
            'multiselect' => __( 'Multi-select', 'hmdia-login-registration' ),
            'checkbox'    => __( 'Checkbox', 'hmdia-login-registration' ),
            'radio'       => __( 'Radio', 'hmdia-login-registration' ),
            'country'     => __( 'Country', 'hmdia-login-registration' ),
            'address'     => __( 'Address', 'hmdia-login-registration' ),
            'file'        => __( 'File upload', 'hmdia-login-registration' ),
            'hidden'      => __( 'Hidden', 'hmdia-login-registration' ),
        );
    }

    private static function limit_text( $value, $length ) {
        $value = (string) $value;
        return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
    }

    public static function allowed_upload_mimes() {
        return array(
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'webp'         => 'image/webp',
            'pdf'          => 'application/pdf',
            'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt'          => 'text/plain',
        );
    }

    public static function max_upload_bytes() {
        return 5 * MB_IN_BYTES;
    }

    public static function sanitize_definitions( $raw ) {
        if ( ! is_array( $raw ) ) {
            return array();
        }
        $allowed = self::allowed_types();
        $clean = array();
        $used_keys = array();
        foreach ( array_slice( array_values( $raw ), 0, self::MAX_FIELDS ) as $index => $field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }
            $type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : 'text';
            if ( ! in_array( $type, $allowed, true ) ) {
                $type = 'text';
            }
            $label = isset( $field['label'] ) ? self::limit_text( sanitize_text_field( $field['label'] ), 80 ) : '';
            if ( '' === $label ) {
                continue;
            }
            $key = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
            if ( '' === $key ) {
                $key = sanitize_key( $label );
            }
            if ( '' === $key ) {
                $key = 'field_' . ( $index + 1 );
            }
            $base_key = self::limit_text( $key, 45 );
            $key = $base_key;
            $suffix = 2;
            while ( isset( $used_keys[ $key ] ) ) {
                $key = self::limit_text( $base_key, 40 ) . '_' . $suffix;
                $suffix++;
            }
            $used_keys[ $key ] = true;

            $placeholder = isset( $field['placeholder'] ) ? self::limit_text( sanitize_text_field( $field['placeholder'] ), 120 ) : '';
            $options_raw = isset( $field['options'] ) ? $field['options'] : array();
            if ( is_string( $options_raw ) ) {
                $options_raw = preg_split( '/
|
|
/', $options_raw );
            }
            $options = array();
            if ( in_array( $type, array( 'select', 'multiselect', 'checkbox', 'radio' ), true ) ) {
                foreach ( array_slice( (array) $options_raw, 0, 30 ) as $option ) {
                    if ( ! is_scalar( $option ) ) {
                        continue;
                    }
                    $option = self::limit_text( sanitize_text_field( $option ), 80 );
                    if ( '' !== $option && ! in_array( $option, $options, true ) ) {
                        $options[] = $option;
                    }
                }
                if ( empty( $options ) && 'checkbox' !== $type ) {
                    $options = array( __( 'Option 1', 'hmdia-login-registration' ), __( 'Option 2', 'hmdia-login-registration' ) );
                }
            }

            $number = HMDIA_Registration_Field_Validation::number_settings( 'number' === $type ? $field : array() );
            $default_value = 'hidden' === $type && isset( $field['default_value'] )
                ? self::limit_text( sanitize_text_field( $field['default_value'] ), 500 )
                : '';
            $default_country = in_array( $type, array( 'phone', 'country' ), true )
                ? self::normalize_country( isset( $field['default_country'] ) ? $field['default_country'] : self::default_country() )
                : '';

            $clean[] = array(
                'key'           => $key,
                'type'          => $type,
                'label'         => $label,
                'placeholder'   => $placeholder,
                'description'   => HMDIA_Registration_Settings::sanitize_field_description( $field['description'] ?? '' ),
                'required'      => ( 'hidden' !== $type && ! empty( $field['required'] ) ) ? 1 : 0,
                'options'       => $options,
                'options_layout' => isset( $field['options_layout'] ) && is_string( $field['options_layout'] ) && 'horizontal' === $field['options_layout'] ? 'horizontal' : 'vertical',
                'min'           => $number['min'],
                'max'           => $number['max'],
                'default_value'   => $default_value,
                'default_country' => $default_country,
                'address_parts' => self::address_parts( $field ),
                'address_default_country' => self::address_default_country( $field ),
            ) + HMDIA_Registration_Field_Keys::metadata( $field, $key, 'registration' )
                + HMDIA_Registration_Field_Storage::metadata( $field )
                + HMDIA_Field_Rules::metadata( $field, $type, $options );
            $mode = self::profile_visibility( $field, $type, $key );
            if ( 'hidden' !== $mode ) {
                $clean[ count( $clean ) - 1 ]['profile_visibility'] = $mode;
            }
        }
        return HMDIA_Registration_Field_Keys::suggest_existing( $clean, 'registration' );
    }

    public static function definitions() {
        if ( ! class_exists( 'HMDIA_Registration_Settings' ) ) {
            return array();
        }
        return self::effective_definitions( HMDIA_Registration_Settings::get( 'reg_custom_fields' ) );
    }

    public static function default_field_order() {
        return array( 'username', 'first_name', 'last_name', 'email', 'phone', 'password', 'password_confirm' );
    }

    public static function sanitize_field_order( $raw, $definitions = null ) {
        $definitions = null === $definitions ? self::definitions() : self::sanitize_definitions( $definitions );
        $allowed = self::default_field_order();
        foreach ( $definitions as $field ) {
            $allowed[] = 'custom:' . $field['key'];
        }

        $clean       = array();
        $seen_fields = array();
        $layout_ids  = array();
        $visual_ids  = array();
        $pending     = null;
        $max_layouts = 20;

        $normalize_field = static function ( $value ) use ( $allowed ) {
            if ( ! is_scalar( $value ) ) {
                return '';
            }
            $value = sanitize_text_field( (string) $value );
            if ( 0 === strpos( $value, 'custom:' ) ) {
                $value = 'custom:' . sanitize_key( substr( $value, 7 ) );
            } else {
                $value = sanitize_key( $value );
            }
            return in_array( $value, $allowed, true ) ? $value : '';
        };

        foreach ( is_array( $raw ) ? $raw : array() as $raw_token ) {
            if ( ! is_scalar( $raw_token ) ) {
                continue;
            }
            $raw_token = sanitize_text_field( (string) $raw_token );

            if ( preg_match( '/^layout2:start:([A-Za-z0-9_-]{1,48})$/', $raw_token, $matches ) ) {
                if ( null === $pending ) {
                    $layout_id = sanitize_key( $matches[1] );
                    if ( '' !== $layout_id ) {
                        $pending = array(
                            'id'       => $layout_id,
                            'fields'   => array(),
                            'overflow' => array(),
                        );
                    }
                }
                continue;
            }

            if ( preg_match( '/^layout2:end:([A-Za-z0-9_-]{1,48})$/', $raw_token, $matches ) ) {
                if ( null !== $pending && sanitize_key( $matches[1] ) === $pending['id'] ) {
                    $keep_layout = count( $layout_ids ) < $max_layouts && ! in_array( $pending['id'], $layout_ids, true );
                    if ( $keep_layout ) {
                        $clean[] = 'layout2:start:' . $pending['id'];
                        foreach ( $pending['fields'] as $field_token ) {
                            $clean[] = $field_token;
                        }
                        $clean[]      = 'layout2:end:' . $pending['id'];
                        $layout_ids[] = $pending['id'];
                    } else {
                        foreach ( $pending['fields'] as $field_token ) {
                            $clean[] = $field_token;
                        }
                    }
                    foreach ( $pending['overflow'] as $field_token ) {
                        $clean[] = $field_token;
                    }
                    $pending = null;
                }
                continue;
            }

            $visual = self::visual_block( $raw_token );
            if ( $visual ) {
                if ( count( $visual_ids ) >= self::MAX_VISUAL_BLOCKS || isset( $visual_ids[ $visual['key'] ] ) ) {
                    continue;
                }
                $visual_ids[ $visual['key'] ] = true;
                if ( null === $pending ) {
                    $clean[] = $visual['token'];
                } else {
                    $pending['overflow'][] = $visual['token'];
                }
                continue;
            }

            $token = $normalize_field( $raw_token );
            if ( '' === $token || isset( $seen_fields[ $token ] ) ) {
                continue;
            }
            $seen_fields[ $token ] = true;

            if ( null !== $pending ) {
                if ( count( $pending['fields'] ) < 2 ) {
                    $pending['fields'][] = $token;
                } else {
                    $pending['overflow'][] = $token;
                }
            } else {
                $clean[] = $token;
            }
        }

        // A malformed/unclosed layout must never swallow fields. Keep its fields
        // in their original order and simply discard the invalid layout marker.
        if ( null !== $pending ) {
            foreach ( array_merge( $pending['fields'], $pending['overflow'] ) as $field_token ) {
                $clean[] = $field_token;
            }
        }

        $field_is_present = static function ( $needle ) use ( &$clean ) {
            return in_array( $needle, $clean, true );
        };
        $top_level_password_index = static function () use ( &$clean ) {
            $layout_start = null;
            foreach ( $clean as $index => $token ) {
                if ( 0 === strpos( $token, 'layout2:start:' ) ) {
                    $layout_start = $index;
                    continue;
                }
                if ( 0 === strpos( $token, 'layout2:end:' ) ) {
                    $layout_start = null;
                    continue;
                }
                if ( 'password' === $token ) {
                    return null === $layout_start ? $index : $layout_start;
                }
            }
            return false;
        };

        // Preserve the legacy Registration layout for existing sites that have
        // custom fields but no saved field-order setting yet: custom fields sat
        // after Email and before Password/Confirm password.
        foreach ( $definitions as $field ) {
            $token = 'custom:' . $field['key'];
            if ( $field_is_present( $token ) ) {
                continue;
            }
            $insert_at = $top_level_password_index();
            if ( false === $insert_at ) {
                $clean[] = $token;
            } else {
                array_splice( $clean, (int) $insert_at, 0, array( $token ) );
            }
        }
        foreach ( self::default_field_order() as $token ) {
            if ( ! $field_is_present( $token ) ) {
                $clean[] = $token;
            }
        }
        return $clean;
    }

    public static function field_order( $definitions = null ) {
        $definitions = null === $definitions ? self::definitions() : self::sanitize_definitions( $definitions );
        if ( ! class_exists( 'HMDIA_Registration_Settings' ) ) {
            $order = self::sanitize_field_order( array(), $definitions );
        } else {
            $order = self::sanitize_field_order( HMDIA_Registration_Settings::get( 'reg_field_order' ), $definitions );
        }
        return apply_filters( 'hmdia_registration_field_order', $order, $order );
    }

    /** Visual blocks live in field order and do not have submission definitions. */
    public static function visual_block( $token ) {
        if ( ! is_string( $token ) || ! preg_match( '/\Avis:(separator|spacer):(rv-[a-z0-9-]{1,44}):([0-9]{1,3})(?::(#[a-f0-9]{6}(?:[a-f0-9]{2})?))?\z/iD', $token, $parts ) ) {
            return null;
        }
        $type = strtolower( $parts[1] );
        $key = strtolower( $parts[2] );
        $size = max( 1, min( 'separator' === $type ? 40 : 200, (int) $parts[3] ) );
        $color = 'separator' === $type ? HMDIA_Registration_Security::sanitize_design_color( $parts[4] ?? '' ) : '';
        return array(
            'type'  => $type,
            'key'   => $key,
            'size'  => $size,
            'color' => $color,
            'token' => 'vis:' . $type . ':' . $key . ':' . $size . ( $color ? ':' . $color : '' ),
        );
    }

    public static function visual_block_label( $type ) {
        return 'separator' === $type ? __( 'Separator', 'hmdia-login-registration' ) : __( 'Spacer', 'hmdia-login-registration' );
    }

    public static function render_visual_block( $block ) {
        $style = '--hmdia-reg-block-size:' . $block['size'] . 'px';
        if ( $block['color'] ) {
            $style .= ';--hmdia-reg-block-color:' . $block['color'];
        }
        printf(
            '<div class="hmdia-reg-visual-block hmdia-reg-visual-%s" data-hmdia-form-field-key="%s" aria-hidden="true" style="%s"></div>',
            esc_attr( $block['type'] ),
            esc_attr( $block['key'] ),
            esc_attr( $style )
        );
    }

    /** Provide the default presentation markup for saved layout markers. */
    public static function layout_markup( $token ) {
        if ( 0 === strpos( $token, 'layout2:start:' ) ) {
            return '<div class="ui-registration-field-columns ui-registration-field-columns-2">';
        }
        if ( 0 === strpos( $token, 'layout2:end:' ) ) {
            return '</div>';
        }
        return false;
    }

    public static function render_custom_field_by_key( $key, $show_labels, $definitions = null ) {
        $key = sanitize_key( (string) $key );
        $definitions = null === $definitions ? self::definitions() : self::sanitize_definitions( $definitions );
        foreach ( $definitions as $field ) {
            if ( $key === $field['key'] ) {
                self::render_custom_field( $field, $show_labels );
                return true;
            }
        }
        return false;
    }

    public static function field_name( $key ) {
        return 'sav_cf_' . sanitize_key( (string) $key );
    }

    /** Select an original field subset once for an authorized form submission. */
    public static function active_submission_definitions( $definitions, $surface, $contact_form_id = 0 ) {
        if ( ! is_array( $definitions ) || ! in_array( $surface, array( 'registration', 'contact' ), true ) ) { return array(); }
        $additional_contact = 'contact' === $surface && $contact_form_id > 0;
        $hook = $additional_contact ? 'hmdia_registration_active_additional_contact_fields' : 'hmdia_registration_active_form_fields';
        if ( ! has_filter( $hook ) ) { return $definitions; }
        if ( 'registration' === $surface ) {
            $scalar = array();
            $multiple = array();
            foreach ( $definitions as $field ) {
                $name = self::field_name( $field['key'] );
                if ( in_array( $field['type'], array( 'multiselect', 'address' ), true ) || ( 'checkbox' === $field['type'] && ! empty( $field['options'] ) ) ) { $multiple[] = $name; }
                else { $scalar[] = $name; }
            }
            // Keep the complete request shape boundary before any visibility rule.
            HMDIA_Registration_Security::require_post_shape( $scalar, $multiple );
        }
        $active = apply_filters( $hook, $definitions, $additional_contact ? $contact_form_id : $surface );
        if ( ! is_array( $active ) ) { return $definitions; }
        $original = array();
        foreach ( $definitions as $field ) { $original[ $field['key'] ] = $field; }
        $keys = array();
        foreach ( $active as $field ) {
            if ( ! is_array( $field ) || ! isset( $field['key'] ) || ! is_string( $field['key'] ) || ! isset( $original[ $field['key'] ] ) || $original[ $field['key'] ] !== $field ) { return $definitions; }
            $keys[ $field['key'] ] = true;
        }
        // An extension can select fields, but cannot replace their definitions.
        return array_values( array_filter( $definitions, static function ( $field ) use ( $keys, $surface ) {
            return isset( $keys[ $field['key'] ] );
        } ) );
    }

    /** Select public, non-credential registration controls before validation and snapshots. */
    public static function active_registration_builtin_fields() {
        $definitions = array();
        foreach ( array( 'username', 'first_name', 'last_name', 'phone' ) as $key ) {
            $definitions[] = array( 'key' => $key, 'type' => 'phone' === $key ? 'phone' : 'text' );
        }
        $active = apply_filters( 'hmdia_registration_active_form_fields', $definitions, 'registration_core' );
        $keys = array();
        if ( ! is_array( $active ) ) { return array_column( $definitions, 'key' ); }
        foreach ( $active as $field ) {
            if ( ! in_array( $field, $definitions, true ) ) { return array_column( $definitions, 'key' ); }
            $keys[] = $field['key'];
        }
        // Phone is an identity/verification credential in these configured modes.
        if ( 'sms_code' === HMDIA_Registration_Settings::get( 'registration_method' ) || 'sms_otp' === HMDIA_Registration_Settings::get( 'registration_verification_method' ) ) {
            $keys[] = 'phone';
        }
        return array_values( array_unique( $keys ) );
    }

    /** Called by the registration handlers after request verification. */
    public static function validate_phone_field( $name, $default_country ) {
        $local_name = $name . '_local';
        $local = HMDIA_Registration_Security::post_scalar_status( $local_name, 120, $valid );
        $raw = null === $local && $valid ? HMDIA_Registration_Security::post_scalar_status( $name, 120, $valid ) : $local;
        $country = HMDIA_Registration_Security::post_scalar_status( $name . '_country', 2, $valid_country );
        if ( ! $valid || ! $valid_country ) {
            return new WP_Error( 'hmdia_field_phone_format', __( 'Enter a valid phone number and select its country.', 'hmdia-login-registration' ) );
        }
        $raw = $raw ?? '';
        if ( null === $country && ( null !== $local || '+' !== substr( ltrim( $raw ), 0, 1 ) ) ) {
            $country = $default_country;
        }
        return HMDIA_Registration_Field_Validation::phone( $raw, null === $country ? null : strtoupper( $country ) );
    }

    public static function validate_posted_values( $definitions = null ) {
        $definitions = null === $definitions ? self::definitions() : self::sanitize_definitions( $definitions );
        $values = array();
        $countries = self::countries();

        foreach ( $definitions as $field ) {
            $name = self::field_name( $field['key'] );
            $label = HMDIA_Registration_Multilingual::text( $field['label'], HMDIA_Registration_Multilingual::registration_context() . ' / ' . $field['key'] . ' / label' );
            $checkbox_group = 'checkbox' === $field['type'] && ! empty( $field['options'] );
            $uses_array = $checkbox_group || in_array( $field['type'], array( 'multiselect', 'address' ), true );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The caller verifies the registration nonce before field validation.
            $raw = ! in_array( $field['type'], array( 'file', 'hidden' ), true ) && isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : ( $uses_array ? array() : '' );
            $value = '';

            if ( $uses_array ? ! is_array( $raw ) : ! is_scalar( $raw ) ) {
                return new WP_Error( 'sav_custom_format', __( 'A registration field has an invalid format. Please check the form and try again.', 'hmdia-login-registration' ) );
            }
            switch ( $field['type'] ) {
                case 'email':
                    $value = HMDIA_Registration_Field_Validation::email( (string) $raw );
                    break;

                case 'phone':
                    $value = self::validate_phone_field( $name, $field['default_country'] );
                    break;

                case 'number':
                    $value = HMDIA_Registration_Field_Validation::number( (string) $raw, $field );
                    break;

                case 'url':
                    $value = HMDIA_Registration_Field_Validation::url( (string) $raw );
                    break;

                case 'textarea':
                    $value = sanitize_textarea_field( (string) $raw );
                    break;

                case 'date':
                    $value = HMDIA_Registration_Field_Validation::date( (string) $raw );
                    break;

                case 'datetime':
                    $value = sanitize_text_field( (string) $raw );
                    if ( '' !== $value ) {
                        $date = DateTime::createFromFormat( 'Y-m-d\\TH:i', $value );
                        $valid = $date && $date->format( 'Y-m-d\\TH:i' ) === $value;
                        if ( ! $valid ) {
                            /* translators: %s: Registration field label. */
                            return new WP_Error( 'sav_custom_datetime', sprintf( __( 'Please enter a valid date and time for %s.', 'hmdia-login-registration' ), $label ) );
                        }
                    }
                    break;

                case 'multiselect':
                case 'checkbox':
                    if ( $uses_array ) {
                        if ( ! is_array( $raw ) || count( $raw ) > 30 ) {
                            return new WP_Error( 'sav_custom_format', __( 'A registration field has an invalid format. Please check the form and try again.', 'hmdia-login-registration' ) );
                        }
                        $value = array();
                        foreach ( $raw as $item ) {
                            if ( ! is_string( $item ) || ! in_array( $item, $field['options'], true ) ) {
                                return new WP_Error( 'sav_custom_choice', sprintf( /* translators: %s: Field label. */ __( 'Please choose valid options for %s.', 'hmdia-login-registration' ), $label ) );
                            }
                            if ( ! in_array( $item, $value, true ) ) {
                                $value[] = $item;
                            }
                        }
                    } else {
                        $value = ! empty( $raw ) ? '1' : '';
                    }
                    break;

                case 'country':
                    $value = strtoupper( sanitize_key( (string) $raw ) );
                    if ( '' !== $value && ! isset( $countries[ $value ] ) ) {
                        /* translators: %s: Registration field label. */
                        return new WP_Error( 'sav_custom_country', sprintf( __( 'Please choose a valid country for %s.', 'hmdia-login-registration' ), $label ) );
                    }
                    break;

                case 'address':
                    $address_raw = $raw;
                    $parts = self::address_parts( $field );
                    $bounds = array( 'line1' => 160, 'line2' => 160, 'city' => 100, 'state' => 100, 'postal' => 30, 'country' => 2 );
                    if ( array_diff( array_keys( $address_raw ), array_keys( $bounds ) ) ) {
                        return new WP_Error( 'sav_custom_address_format', __( 'The address field format is invalid.', 'hmdia-login-registration' ) );
                    }
                    $value = array();
                    foreach ( $bounds as $part => $limit ) {
                        $value[ $part ] = '';
                        if ( empty( $parts[ $part ] ) ) { continue; }
                        $part_raw = isset( $address_raw[ $part ] ) ? $address_raw[ $part ] : '';
                        if ( ! is_string( $part_raw ) ) {
                            return new WP_Error( 'sav_custom_address_format', __( 'The address field format is invalid.', 'hmdia-login-registration' ) );
                        }
                        $part_value = sanitize_text_field( $part_raw );
                        if ( self::limit_text( $part_value, $limit ) !== $part_value ) {
                            return new WP_Error( 'sav_custom_address_format', __( 'The address field format is invalid.', 'hmdia-login-registration' ) );
                        }
                        $value[ $part ] = $part_value;
                    }
                    $country = strtoupper( $value['country'] );
                    if ( '' !== $country && ! isset( $countries[ $country ] ) ) {
                        /* translators: %s: Registration field label. */
                        return new WP_Error( 'sav_custom_address_country', sprintf( __( 'Please choose a valid country for %s.', 'hmdia-login-registration' ), $label ) );
                    }
                    $value['country'] = $country;
                    $has_address = '' !== $value['line1'] || '' !== $value['line2'] || '' !== $value['city'] || '' !== $value['state'] || '' !== $value['postal'] || '' !== $value['country'];
                    if ( empty( $field['rules']['parts'] ) && ! empty( $field['required'] ) && ( ( ! empty( $parts['line1'] ) && '' === $value['line1'] ) || ( ! empty( $parts['city'] ) && '' === $value['city'] ) || ( ! empty( $parts['country'] ) && '' === $value['country'] ) ) ) {
                        /* translators: %s: Registration field label. */
                        return new WP_Error( 'sav_custom_address_required', sprintf( __( 'Complete the required address details for %s.', 'hmdia-login-registration' ), $label ) );
                    }
                    if ( ! $has_address ) {
                        $value = array();
                    }
                    break;

                case 'file':
                    $files = self::request_files( $name, $field );
                    if ( is_wp_error( $files ) ) {
                        $value = $files;
                        break;
                    }
                    $value = $files ? '__sav_file_pending__' : '';
                    break;

                case 'hidden':

                    $value = HMDIA_Field_Rules::hidden( $field );
                    break;

                case 'select':
                case 'radio':
                    $value = self::limit_text( sanitize_text_field( (string) $raw ), 80 );
                    if ( '' !== $value && ! in_array( $value, $field['options'], true ) ) {
                        return new WP_Error( 'sav_custom_choice', sprintf( /* translators: 1: field label. */ __( 'Please choose a valid option for %s.', 'hmdia-login-registration' ), $label ) );
                    }
                    break;

                case 'text':
                default:
                    $value = sanitize_text_field( (string) $raw );
                    break;
            }

            $field_name = 'phone' === $field['type'] ? $name . '_local' : $name;
            if ( ! empty( $field['rules'] ) || in_array( $field['type'], array( 'text', 'textarea' ), true ) ) {
                $region = 'phone' === $field['type'] ? HMDIA_Registration_Security::post_scalar_status( $name . '_country', 2, $region_valid ) : '';
                $value = HMDIA_Field_Rules::validate( $field, $value, $region );
            }
            if ( is_wp_error( $value ) ) {
                $value->add_data( array( 'field' => $field_name ) );
                return $value;
            }

            if ( ! empty( $field['required'] ) && 'address' !== $field['type'] ) {
                $empty = is_array( $value ) ? empty( $value ) : '' === (string) $value;
                if ( $empty ) {
                    return new WP_Error( 'sav_custom_required', sprintf( /* translators: 1: field label. */ __( '%s is required.', 'hmdia-login-registration' ), $label ), array( 'field' => $field_name ) );
                }
            }
            $values[ $field['key'] ] = $value;
        }
        return $values;
    }

    private static function request_files( $name, $field ) {
        if ( ! is_string( $name ) || '' === $name ) {
            return array();
        }

        if ( ! isset( $_FILES[ $name ] ) ) {
            return array();
        }

        $nonce = HMDIA_Registration_Security::nonce_value( 'nonce', true );
        if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'sav_frontend' ) ) {
            return new WP_Error( 'upload_security', __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File records are checked against the PHP upload and field rules.
        $files = HMDIA_Registration_Contact_Uploads::validate_files( $_FILES[ $name ], $field );
        if ( ! is_wp_error( $files ) ) {
            foreach ( $files as $file ) {
                if ( empty( $file['size'] ) ) {
                    return new WP_Error( 'sav_custom_file_upload', __( 'Please choose a non-empty file.', 'hmdia-login-registration' ) );
                }
            }
        }
        return $files;
    }

    public static function process_uploaded_files( $values, $definitions = null ) {
        $definitions = null === $definitions ? self::definitions() : self::sanitize_definitions( $definitions );
        $values = is_array( $values ) ? $values : array();
        $created = array();
        $pending = array();
        $total = 0;
        $multiple = false;
        foreach ( $definitions as $field ) {
            $key = $field['key'];
            if ( 'file' !== $field['type'] || '__sav_file_pending__' !== ( $values[ $key ] ?? '' ) ) {
                continue;
            }
            $files = self::request_files( self::field_name( $key ), $field );
            if ( is_wp_error( $files ) ) { return $files; }
            if ( ! $files ) {
                return new WP_Error( 'sav_custom_file_upload', __( 'Please choose a valid file.', 'hmdia-login-registration' ) );
            }
            $pending[ $key ] = $files;
            $total += array_sum( array_column( $files, 'size' ) );
            $multiple = $multiple || ! empty( $field['upload_rules']['multiple'] );
        }
        if ( $multiple && $total > HMDIA_Registration_Contact_Uploads::MAX_TOTAL_BYTES ) {
            return new WP_Error( 'sav_custom_file_size', __( 'The combined documents must be 20 MB or smaller.', 'hmdia-login-registration' ) );
        }
        foreach ( $definitions as $field ) {
            $key = $field['key'];
            if ( empty( $pending[ $key ] ) ) { continue; }
            $records = array();
            foreach ( $pending[ $key ] as $file ) {
                $record = HMDIA_Registration_Private_Files::store_upload( $file );
                if ( is_wp_error( $record ) ) {
                    foreach ( $created as $attachment_id ) {
                        self::cleanup_pending_upload( $attachment_id );
                    }
                    return $record;
                }
                $created[] = $record['attachment_id'];
                $records[] = $record;
            }
            $values[ $key ] = ! empty( $field['upload_rules']['multiple'] ) ? $records : $records[0];
        }

        $values = apply_filters( 'hmdia_registration_uploaded_values', $values, $definitions );
        if ( ! is_wp_error( $values ) && ( ! is_array( $values ) || in_array( '__sav_file_pending__', $values, true ) ) ) {
            $values = new WP_Error( 'upload_provider_missing', __( 'The registration upload provider is unavailable.', 'hmdia-login-registration' ) );
        }
        if ( is_wp_error( $values ) ) {
            foreach ( $created as $attachment_id ) {
                self::cleanup_pending_upload( $attachment_id );
            }
        }
        return $values;
    }

    public static function cleanup_pending_upload( $attachment_id ) {
        $attachment_id = absint( $attachment_id );
        if ( ! $attachment_id || ! get_post_meta( $attachment_id, '_hmdia_registration_pending_registration_upload', true ) || get_post_meta( $attachment_id, '_hmdia_registration_registration_user_id', true ) ) {
            return;
        }
        if ( function_exists( 'wp_delete_attachment' ) ) {
            HMDIA_Registration_Compatibility::wp_clear_scheduled_hook( 'hmdia_registration_cleanup_pending_registration_upload', array( $attachment_id ) );
            wp_delete_attachment( $attachment_id, true );
        }
    }

    public static function clear_pending_upload_events( $delete_files = false ) {
        if ( ! function_exists( '_get_cron_array' ) || ! function_exists( 'wp_unschedule_event' ) ) {
            return;
        }
        foreach ( (array) HMDIA_Registration_Compatibility::_get_cron_array() as $timestamp => $hooks ) {
            if ( empty( $hooks['hmdia_registration_cleanup_pending_registration_upload'] ) || ! is_array( $hooks['hmdia_registration_cleanup_pending_registration_upload'] ) ) {
                continue;
            }
            foreach ( $hooks['hmdia_registration_cleanup_pending_registration_upload'] as $event ) {
                $args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
                if ( $delete_files && ! empty( $args[0] ) ) {
                    self::cleanup_pending_upload( absint( $args[0] ) );
                }
                HMDIA_Registration_Compatibility::wp_unschedule_event( (int) $timestamp, 'hmdia_registration_cleanup_pending_registration_upload', $args );
            }
        }
    }

    private static function finalize_file_value( $user_id, $value ) {
        if ( ! is_array( $value ) || ! $value ) { return $value; }
        if ( empty( $value['attachment_id'] ) ) {
            $records = array();
            foreach ( $value as $record ) {
                if ( ! is_array( $record ) || empty( $record['attachment_id'] ) ) { continue; }
                $record = self::finalize_file_value( $user_id, $record );
                if ( $record ) { $records[] = $record; }
            }
            return $records;
        }
        $attachment_id = absint( $value['attachment_id'] );
        $owner = absint( get_post_meta( $attachment_id, '_hmdia_registration_registration_user_id', true ) );
        if ( get_post_meta( $attachment_id, HMDIA_Registration_Contact_Uploads::META, true ) ) { return array(); }
        if ( $owner ) { return $owner === absint( $user_id ) ? $value : array(); }
        if ( ! get_post_meta( $attachment_id, '_hmdia_registration_pending_registration_upload', true ) ) { return array(); }
        if ( ! add_post_meta( $attachment_id, '_hmdia_registration_registration_user_id', absint( $user_id ), true ) ) { return array(); }
        delete_post_meta( $attachment_id, '_hmdia_registration_pending_registration_upload' );
        if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
            HMDIA_Registration_Compatibility::wp_clear_scheduled_hook( 'hmdia_registration_cleanup_pending_registration_upload', array( $attachment_id ) );
        }
        $url = wp_get_attachment_url( $attachment_id );
        if ( $url ) {
            $value['url'] = esc_url_raw( $url );
        }
        return $value;
    }

    public static function save_user_values( $user_id, $values, $definitions = null ) {
        $user_id = absint( $user_id );
        if ( ! $user_id || ! is_array( $values ) ) {
            return;
        }
        $definitions = null === $definitions ? self::definitions() : self::sanitize_definitions( $definitions );
        self::$email_only[ $user_id ] = array();
        $snapshot = array();
        foreach ( $definitions as $field ) {
            $key = $field['key'];
            $value = array_key_exists( $key, $values ) ? $values[ $key ] : '';
            if ( 'hidden' === $field['type'] && 0 === ( $field['rules']['save'] ?? 1 ) ) {
                if ( ! isset( $field['rules']['email'] ) ) {
                    self::$email_only[ $user_id ][ 'custom:' . $key ] = array( 'type' => 'hidden', 'label' => $field['label'], 'value' => $value );
                }
                continue;
            }
            if ( 'file' === $field['type'] ) {
                $value = self::finalize_file_value( $user_id, $value );
            }
            // Even if a third party claimed a short key in the meantime, retain the answer in the snapshot.
            HMDIA_Registration_Field_Storage::write( $user_id, $field, $value );
            $snapshot[ $key ] = array(
                'label' => $field['label'],
                'type'  => $field['type'],
                'value' => $value,
            );
            if ( 0 === ( $field['rules']['email'] ?? 1 ) ) {
                $snapshot[ $key ]['exclude_email'] = 1;
            }
        }
        update_user_meta( $user_id, 'hmdia_registration_registration_custom_fields', $snapshot );
        do_action( 'hmdia_registration_registration_custom_fields_saved', $user_id, $snapshot );
    }

    public static function save_registration_snapshot( $user_id, $core_snapshot = array() ) {
        $user_id = absint( $user_id );
        if ( ! $user_id ) {
            return;
        }
        $combined = array();
        foreach ( is_array( $core_snapshot ) ? $core_snapshot : array() as $key => $entry ) {
            if ( ! is_array( $entry ) || empty( $entry['label'] ) || in_array( sanitize_key( (string) $key ), array( 'password', 'password_confirm', 'passkey', 'otp', 'code' ), true ) ) {
                continue;
            }
            $combined[ 'core:' . sanitize_key( (string) $key ) ] = array(
                'label' => self::limit_text( sanitize_text_field( $entry['label'] ), 80 ),
                'type'  => isset( $entry['type'] ) ? sanitize_key( $entry['type'] ) : 'text',
                'value' => isset( $entry['value'] ) ? $entry['value'] : '',
            );
        }
        $custom = get_user_meta( $user_id, 'hmdia_registration_registration_custom_fields', true );
        foreach ( is_array( $custom ) ? $custom : array() as $key => $entry ) {
            if ( ! is_array( $entry ) || empty( $entry['label'] ) ) {
                continue;
            }
            $combined[ 'custom:' . sanitize_key( (string) $key ) ] = array(
                'label' => self::limit_text( sanitize_text_field( $entry['label'] ), 80 ),
                'type'  => isset( $entry['type'] ) ? sanitize_key( $entry['type'] ) : 'text',
                'value' => isset( $entry['value'] ) ? $entry['value'] : '',
            );
            if ( ! empty( $entry['exclude_email'] ) ) {
                $combined[ 'custom:' . sanitize_key( (string) $key ) ]['exclude_email'] = 1;
            }
        }
        update_user_meta( $user_id, 'hmdia_registration_registration_fields_snapshot', $combined );
    }

    private static function profile_visibility( $field, $type, $key ) {
        $mode = $field['profile_visibility'] ?? 'hidden';
        if ( ! in_array( $mode, array( 'view', 'edit' ), true )
            || ! in_array( $type, array( 'text', 'textarea', 'email', 'url', 'number', 'date', 'datetime', 'select', 'radio', 'checkbox', 'multiselect', 'country', 'phone', 'address' ), true )
            || in_array( $key, array( 'password', 'password_confirm', 'passkey', 'otp', 'code', 'reset_key', 'verification_token', 'recovery_code' ), true ) ) {
            return 'hidden';
        }
        return $mode;
    }

    private static function profile_value( $user_id, $field, $snapshot ) {
        $stored = $snapshot[ 'custom:' . $field['key'] ] ?? array();
        $original = $stored['value'] ?? '';
        $value = HMDIA_Registration_Field_Storage::read( $user_id, $field, $original );
        if ( isset( $stored['type'] ) && $field['type'] !== $stored['type'] && $value === $original ) {
            return '';
        }
        return $value;
    }

    /** Resolve the account owner's fields independently of any form on the current page. */
    public static function profile_setting( $user_id, $key ) {
        $form_id = HMDIA_Registration_Forms::user_form( $user_id );
        if ( $form_id ) {
            // A deleted form must not expose fields with matching keys from the default form.
            $form = HMDIA_Registration_Forms::record( $form_id );
            return empty( $form['deleted'] ) ? ( $form['settings'][ $key ] ?? null ) : null;
        }
        if ( 'reg_phone_profile_visibility' === $key || HMDIA_Registration_Forms::active() ) {
            return HMDIA_Registration_Settings::get_saved( $key );
        }
        return HMDIA_Registration_Settings::get( $key );
    }

    private static function profile_definitions( $user_id ) {
        return self::effective_definitions( self::profile_setting( $user_id, 'reg_custom_fields' ) ?? array() );
    }

    public static function profile_updates() {
        // The Account handler has already checked the nonce and signed-in owner.
        $keys = isset( $_POST['hmdia_account_custom_fields'] ) && is_array( $_POST['hmdia_account_custom_fields'] ) ? wp_unslash( $_POST['hmdia_account_custom_fields'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Match the submitted markers against current field definitions before accepting changes.
        if ( ! $keys ) {
            return array();
        }
        $editable = array();
        $addresses = array();
        $user_id = get_current_user_id();
        foreach ( self::profile_definitions( $user_id ) as $field ) {
            if ( 'edit' === ( $field['profile_visibility'] ?? '' ) && in_array( $field['key'], $keys, true ) ) {
                $name = self::field_name( $field['key'] );
                if ( 'address' === $field['type'] ) {
                    $parts = array_filter( self::address_parts( $field ) );
                    if ( ! $parts ) {
                        continue;
                    }
                    // Never clear saved address components on an incomplete or stale submission.
                    $posted = isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Shape only after Account authorization. validate_posted_values() validates each component.
                    if ( array_diff_key( $parts, $posted ) ) {
                        return new WP_Error( 'sav_custom_address_format', __( 'Refresh the page and check your address details.', 'hmdia-login-registration' ) );
                    }
                    $addresses[] = $field;
                } elseif ( 'phone' === $field['type'] && ! isset( $_POST[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Presence check only after Account authorization.
                    continue;
                }
                // Required controls the initial registration. An older account may have no answer yet.
                $field['required'] = 0;
                // Account edits keep their existing validation and do not render registration-only controls.
                unset( $field['rules'] );
                $editable[] = $field;
            }
        }
        $values = $editable ? self::validate_posted_values( $editable ) : array();
        if ( ! $addresses || is_wp_error( $values ) ) {
            return $values;
        }
        $snapshot = self::registration_snapshot( $user_id );
        foreach ( $addresses as $field ) {
            $current = self::profile_value( $user_id, $field, $snapshot );
            foreach ( self::address_parts( $field ) as $part => $enabled ) {
                if ( ! $enabled && is_array( $current ) && isset( $current[ $part ] ) && is_string( $current[ $part ] ) && '' !== $current[ $part ] ) {
                    $values[ $field['key'] ][ $part ] = $current[ $part ];
                }
            }
        }
        return $values;
    }

    public static function save_profile_updates( $user_id, $values ) {
        $definitions = array_column( self::profile_definitions( $user_id ), null, 'key' );
        foreach ( $values as $key => $value ) {
            // The per-field value is current. The registration snapshot remains the original submission.
            if ( 'edit' !== ( $definitions[ $key ]['profile_visibility'] ?? '' )
                || ! HMDIA_Registration_Field_Storage::write( $user_id, $definitions[ $key ], $value, true ) ) {
                return false;
            }
        }
        return true;
    }

    public static function visible_profile_fields( $user_id = 0 ) {
        return array_filter( self::profile_definitions( $user_id ?: get_current_user_id() ), static function ( $field ) {
            return in_array( $field['profile_visibility'] ?? '', array( 'view', 'edit' ), true )
                && ( 'address' !== $field['type'] || array_filter( self::address_parts( $field ) ) );
        } );
    }

    public static function render_profile_fields( $user_id, $fields = null, $inline = false ) {
        $fields = null === $fields ? self::visible_profile_fields( $user_id ) : $fields;
        if ( ! $fields ) {
            return;
        }
        $snapshot = self::registration_snapshot( $user_id );
        ?>
        <?php if ( $inline ) : ?>
            <div class="ui-account-registration-fields hmdia-profile-inline">
        <?php else : ?>
            <fieldset class="ui-account-registration-fields">
                <legend><?php esc_html_e( 'Additional profile details', 'hmdia-login-registration' ); ?></legend>
        <?php endif; ?>
            <?php foreach ( $fields as $field ) : ?>
                <?php
                $key = $field['key'];
                $type = $field['type'];
                $value = self::profile_value( $user_id, $field, $snapshot );
                $label = HMDIA_Registration_Multilingual::text( $field['label'], HMDIA_Registration_Multilingual::registration_context( HMDIA_Registration_Forms::user_form( $user_id ) ) . ' / ' . $key . ' / label' );
                $name = self::field_name( $key );
                $id = wp_unique_id( 'hmdia-profile-field-' );
                ?>
                <?php if ( 'view' === $field['profile_visibility'] ) : ?>
                    <?php $text = self::format_registration_value( $type, $value )['text']; ?>
                    <label for="<?php echo esc_attr( $id ); ?>"><span><?php echo esc_html( $label ); ?></span><input id="<?php echo esc_attr( $id ); ?>" type="text" value="<?php echo esc_attr( $text ); ?>" readonly></label>
                <?php else : ?>
                    <input type="hidden" name="hmdia_account_custom_fields[]" value="<?php echo esc_attr( $key ); ?>">
                    <?php self::render_profile_input( $field, $name, $id, $label, $value ); ?>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php if ( $inline ) : ?>
            </div>
        <?php else : ?>
            </fieldset>
        <?php endif; ?>
        <?php
    }

    private static function render_profile_input( $field, $name, $id, $label, $value ) {
        $type = $field['type'];
        $scalar = is_scalar( $value ) ? (string) $value : '';
        $choice = in_array( $type, array( 'select', 'radio', 'multiselect', 'country' ), true );
        $multiple = 'multiselect' === $type;
        ?>
        <?php if ( 'address' === $type ) : ?>
            <?php
            $parts = self::address_parts( $field );
            $limits = array( 'line1' => 160, 'line2' => 160, 'city' => 100, 'state' => 100, 'postal' => 30 );
            ?>
            <fieldset class="ui-account-profile-choices">
                <legend><?php echo esc_html( $label ); ?></legend>
                <?php foreach ( self::address_part_labels() as $part => $title ) : ?>
                    <?php
                    if ( empty( $parts[ $part ] ) ) {
                        continue;
                    }
                    $part_value = is_array( $value ) && isset( $value[ $part ] ) && is_string( $value[ $part ] ) ? $value[ $part ] : '';
                    $part_name = $name . '[' . $part . ']';
                    $part_id = $id . '-' . $part;
                    ?>
                    <label for="<?php echo esc_attr( $part_id ); ?>">
                        <span><?php echo esc_html( $title ); ?></span>
                        <?php if ( 'country' === $part ) : ?>
                            <select id="<?php echo esc_attr( $part_id ); ?>" name="<?php echo esc_attr( $part_name ); ?>">
                                <option value=""><?php esc_html_e( 'Select an option', 'hmdia-login-registration' ); ?></option>
                                <?php foreach ( self::countries( true ) as $iso => $country ) : ?>
                                    <option value="<?php echo esc_attr( $iso ); ?>" <?php selected( $iso, $part_value ); ?>><?php echo esc_html( $country['name'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else : ?>
                            <input id="<?php echo esc_attr( $part_id ); ?>" type="text" name="<?php echo esc_attr( $part_name ); ?>" value="<?php echo esc_attr( $part_value ); ?>" maxlength="<?php echo esc_attr( $limits[ $part ] ); ?>">
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </fieldset>
        <?php elseif ( 'checkbox' === $type ) : ?>
            <?php if ( $field['options'] ) : ?>
                <fieldset class="ui-account-profile-choices">
                    <legend><?php echo esc_html( $label ); ?></legend>
                    <?php foreach ( $field['options'] as $option ) : ?>
                        <label class="ui-account-profile-choice"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $option ); ?>" <?php checked( is_array( $value ) && in_array( $option, $value, true ) ); ?>><span><?php echo esc_html( $option ); ?></span></label>
                    <?php endforeach; ?>
                </fieldset>
            <?php else : ?>
                <label class="ui-account-profile-choice"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( '1', $scalar ); ?>><span><?php echo esc_html( $label ); ?></span></label>
            <?php endif; ?>
        <?php else : ?>
            <label for="<?php echo esc_attr( $id ); ?>">
                <span><?php echo esc_html( $label ); ?></span>
                <?php if ( 'phone' === $type ) : ?>
                    <input id="<?php echo esc_attr( $id ); ?>" type="tel" dir="ltr" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $scalar ); ?>" maxlength="120" placeholder="<?php esc_attr_e( 'Include the country code, e.g. +1', 'hmdia-login-registration' ); ?>">
                <?php elseif ( $choice ) : ?>
                    <?php $options = 'country' === $type ? self::country_options() : array_combine( $field['options'], $field['options'] ); ?>
                    <select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name . ( $multiple ? '[]' : '' ) ); ?>" <?php echo $multiple ? 'multiple' : ''; ?>>
                        <?php if ( ! $multiple ) : ?><option value=""><?php esc_html_e( 'Select an option', 'hmdia-login-registration' ); ?></option><?php endif; ?>
                        <?php foreach ( $options as $option => $text ) : ?>
                            <option value="<?php echo esc_attr( (string) $option ); ?>" <?php selected( $multiple ? is_array( $value ) && in_array( (string) $option, $value, true ) : $scalar === (string) $option ); ?>><?php echo esc_html( $text ); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php elseif ( 'textarea' === $type ) : ?>
                    <textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="3" maxlength="5000"><?php echo esc_textarea( $scalar ); ?></textarea>
                <?php else : ?>
                    <input id="<?php echo esc_attr( $id ); ?>" type="<?php echo esc_attr( 'datetime' === $type ? 'datetime-local' : $type ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $scalar ); ?>" <?php if ( 'number' === $type ) : ?>step="any" data-hmdia-number<?php endif; ?><?php if ( 'text' === $type ) : ?> maxlength="500"<?php endif; ?>>
                <?php endif; ?>
            </label>
        <?php endif; ?>
        <?php
    }

    public static function registration_snapshot( $user_id ) {
        $snapshot = get_user_meta( absint( $user_id ), 'hmdia_registration_registration_fields_snapshot', true );
        if ( is_array( $snapshot ) && ! empty( $snapshot ) ) {
            return $snapshot;
        }
        $custom = get_user_meta( absint( $user_id ), 'hmdia_registration_registration_custom_fields', true );
        $fallback = array();
        foreach ( is_array( $custom ) ? $custom : array() as $key => $entry ) {
            if ( is_array( $entry ) && ! empty( $entry['label'] ) ) {
                $fallback[ 'custom:' . sanitize_key( (string) $key ) ] = $entry;
            }
        }
        return $fallback;
    }

    private static function country_name( $iso ) {
        $iso = strtoupper( sanitize_key( (string) $iso ) );
        $countries = self::countries();
        return isset( $countries[ $iso ]['name'] ) ? $countries[ $iso ]['name'] : $iso;
    }

    public static function format_registration_value( $type, $value ) {
        $type = sanitize_key( (string) $type );
        $text = '';
        $html = '';

        if ( 'address' === $type && is_array( $value ) ) {
            $lines = array();
            foreach ( array( 'line1', 'line2' ) as $part ) {
                if ( ! empty( $value[ $part ] ) ) {
                    $lines[] = sanitize_text_field( $value[ $part ] );
                }
            }
            $locality = array_filter( array(
                isset( $value['city'] ) ? sanitize_text_field( $value['city'] ) : '',
                isset( $value['state'] ) ? sanitize_text_field( $value['state'] ) : '',
                isset( $value['postal'] ) ? sanitize_text_field( $value['postal'] ) : '',
            ) );
            if ( $locality ) {
                $lines[] = implode( ', ', $locality );
            }
            if ( ! empty( $value['country'] ) ) {
                $lines[] = self::country_name( $value['country'] );
            }
            $text = implode( ', ', $lines );
            $html = implode( '<br>', array_map( 'esc_html', $lines ) );
        } elseif ( 'country' === $type ) {
            $text = self::country_name( $value );
            $html = esc_html( $text );
        } elseif ( 'checkbox' === $type && ! is_array( $value ) ) {
            $text = ! empty( $value ) ? __( 'Yes', 'hmdia-login-registration' ) : __( 'No', 'hmdia-login-registration' );
            $html = esc_html( $text );
        } elseif ( 'file' === $type && is_array( $value ) && ! isset( $value['attachment_id'] ) ) {
            $files = array();
            foreach ( $value as $record ) {
                if ( is_array( $record ) && ! empty( $record['attachment_id'] ) ) {
                    $files[] = self::format_registration_value( 'file', $record );
                }
            }
            $text = implode( ', ', array_column( $files, 'text' ) );
            $html = implode( '<br>', array_column( $files, 'html' ) );
        } elseif ( 'multiselect' === $type || is_array( $value ) && ! isset( $value['attachment_id'] ) ) {
            $items = array_map( 'sanitize_text_field', array_values( array_filter( (array) $value, 'is_scalar' ) ) );
            $text = implode( ', ', $items );
            $html = esc_html( $text );
        } elseif ( 'file' === $type && is_array( $value ) ) {
            $name = ! empty( $value['name'] ) ? sanitize_file_name( $value['name'] ) : __( 'Uploaded file', 'hmdia-login-registration' );
            $url = ! empty( $value['attachment_id'] ) ? wp_get_attachment_url( absint( $value['attachment_id'] ) ) : '';
            if ( ! $url && ! empty( $value['url'] ) ) {
                $url = esc_url_raw( $value['url'] );
            }
            $text = $name;
            $html = $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $name ) . '</a>' : esc_html( $name );
        } else {
            $text = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
            $html = esc_html( $text );
        }

        if ( '' === trim( $text ) ) {
            $text = '—';
            $html = '&mdash;';
        }
        return array( 'text' => $text, 'html' => $html );
    }

    public static function email_field_labels( $fields ) {
        $labels = array();
        if ( HMDIA_Registration_Settings::get( 'reg_show_username' ) ) {
            $labels['username'] = __( 'Username', 'hmdia-login-registration' );
        }
        foreach ( $fields as $field ) {
            $labels[ 'registration_field_' . HMDIA_Registration_Field_Keys::public_key( $field ) ] = $field['label'];
        }
        return $labels;
    }

    public static function email_fields( $user_id = 0 ) {
        return array_filter( $user_id ? self::profile_definitions( $user_id ) : self::definitions(), static function ( $field ) {
            return ! in_array( $field['type'], array( 'hidden', 'divider', 'space' ), true )
                && ! in_array( $field['key'], array( 'password', 'password_confirm', 'passkey', 'otp', 'code', 'reset_key', 'verification_token', 'recovery_code' ), true );
        } );
    }

    /**
     * Variable values for post-registration email templates. An absent entry
     * stays empty, including conditionally omitted fields and native accounts.
     */
    public static function email_field_variables( $fields, $user_id = 0, $preview = false ) {
        $variables = array();
        $snapshot = $user_id ? self::registration_snapshot( $user_id ) : array();
        if ( $user_id ? self::profile_setting( $user_id, 'reg_show_username' ) : HMDIA_Registration_Settings::get( 'reg_show_username' ) ) {
            $username = $snapshot['core:username']['value'] ?? '';
            $variables['username'] = $preview ? 'alexmorgan' : ( is_string( $username ) ? sanitize_user( $username ) : '' );
        }
        foreach ( $fields as $field ) {
            $key = $field['key'];
            $type = $field['type'];
            $entry = $snapshot[ 'custom:' . $key ] ?? array();
            $value = '';
            if ( $preview ) {
                $value = self::email_field_sample( $field );
            } elseif ( is_array( $entry ) && $type === ( $entry['type'] ?? '' ) && isset( $entry['value'] ) && '' !== $entry['value'] && array() !== $entry['value'] ) {
                $formatted = self::format_registration_value( $type, $entry['value'] );
                // File tokens contain the filename only.
                $value = $formatted['text'];
            }
            foreach ( HMDIA_Registration_Field_Keys::tokens( $field ) as $token ) {
                $variables[ 'registration_field_' . $token ] = $value;
            }
        }

        return $variables;
    }

    private static function email_field_sample( $field ) {
        $samples = array(
            'email' => 'alex@example.com',
            'phone' => '+1 555 010 2026',
            'url' => 'https://example.com/',
            'number' => '42',
            'date' => wp_date( 'Y-m-d' ),
            'datetime' => wp_date( 'Y-m-d H:i' ),
            'address' => '123 Main Street, Toronto, ON, Canada',
            'file' => 'example.pdf',
        );
        if ( 'country' === $field['type'] ) {
            return self::country_name( $field['default_country'] ?? 'CA' );
        }
        if ( ! empty( $field['options'] ) ) {
            return $field['options'][0];
        }
        if ( 'checkbox' === $field['type'] ) {
            return __( 'Yes', 'hmdia-login-registration' );
        }
        return $samples[ $field['type'] ] ?? sprintf( /* translators: %s: registration field label. */ __( 'Sample %s', 'hmdia-login-registration' ), $field['label'] );
    }

    public static function registration_rows( $user_id, $email = false ) {
        $rows = array();
        $snapshot = self::registration_snapshot( $user_id );
        if ( $email ) {
            $snapshot += self::$email_only[ $user_id ] ?? array();
            foreach ( self::profile_definitions( $user_id ) as $field ) {
                if ( 'hidden' === $field['type'] && 0 === ( $field['rules']['email'] ?? 1 ) ) {
                    unset( $snapshot[ 'custom:' . $field['key'] ] );
                }
            }
        }
        foreach ( $snapshot as $entry ) {
            if ( ! is_array( $entry ) || empty( $entry['label'] ) || ( $email && ! empty( $entry['exclude_email'] ) ) ) {
                continue;
            }
            $type = isset( $entry['type'] ) ? sanitize_key( $entry['type'] ) : 'text';
            $formatted = self::format_registration_value( $type, isset( $entry['value'] ) ? $entry['value'] : '' );
            $rows[] = array(
                'label' => self::limit_text( sanitize_text_field( $entry['label'] ), 80 ),
                'type'  => $type,
                'text'  => $formatted['text'],
                'html'  => $formatted['html'],
            );
        }
        return $rows;
    }

    public static function registration_fields_email_html( $user_id ) {
        return self::registration_email_rows_html( self::registration_rows( $user_id, true ) );
    }

    /** Format the same registration details in live emails and their previews. */
    public static function registration_email_rows_html( $rows ) {
        if ( empty( $rows ) ) {
            return '<p>' . esc_html__( 'No additional registration data was submitted.', 'hmdia-login-registration' ) . '</p>';
        }
        $html = '';
        foreach ( $rows as $row ) {
            $label = rtrim( $row['label'], ': ' );
            /* translators: %s: registration field label. */
            $label = sprintf( esc_html__( '%s:', 'hmdia-login-registration' ), esc_html( $label ) );
            $html .= '<p><strong>' . $label . '</strong> ' . wp_kses_post( $row['html'] ) . '</p>';
        }
        return $html;
    }

    public static function render_admin_builder( $definitions = null, $order = null, $core_renderer = null ) {
        $definitions = null === $definitions ? self::definitions() : self::sanitize_definitions( $definitions );
        $order = null === $order ? self::field_order( $definitions ) : self::sanitize_field_order( $order, $definitions );
        $types = self::type_labels();
        if ( apply_filters( 'hmdia_registration_admin_builder', false, $definitions, $order, $core_renderer ) ) {
            do_action( 'hmdia_registration_form_flow_editor', 'registration', $definitions );
            return;
        }
        $custom_by_key = array();
        foreach ( $definitions as $index => $field ) {
            $custom_by_key[ $field['key'] ] = array( 'index' => $index, 'field' => $field );
        }
        ?>
        <div class="ui-custom-fields-builder ui-registration-fields-builder" data-ui-custom-fields-builder data-ui-registration-fields-builder data-ui-visual-limit="<?php echo esc_attr( self::MAX_VISUAL_BLOCKS ); ?>">
            <div class="ui-custom-fields-list ui-registration-fields-list" data-ui-custom-fields-list data-ui-registration-fields-list>
                <?php
                $order_count = count( $order );
                for ( $i = 0; $i < $order_count; $i++ ) {
                    $token = $order[ $i ];
                    if ( 0 === strpos( $token, 'layout2:start:' ) ) {
                        $layout_id = sanitize_key( substr( $token, strlen( 'layout2:start:' ) ) );
                        $layout_fields = array();
                        $end_token = 'layout2:end:' . $layout_id;
                        for ( $j = $i + 1; $j < $order_count; $j++ ) {
                            if ( $end_token === $order[ $j ] ) {
                                $i = $j;
                                break;
                            }
                            if ( 0 !== strpos( $order[ $j ], 'layout2:' ) && count( $layout_fields ) < 2 ) {
                                $layout_fields[] = $order[ $j ];
                            }
                        }
                        self::render_admin_layout_row( $layout_id, $layout_fields, $custom_by_key, $types, $core_renderer );
                        continue;
                    }
                    if ( 0 === strpos( $token, 'layout2:end:' ) ) {
                        continue;
                    }
                    self::render_admin_order_field( $token, $custom_by_key, $types, $core_renderer );
                }
                ?>
            </div>
            <?php HMDIA_Registration_Settings::render_builder_add_menu( 'registration' ); ?>
            <template data-ui-custom-field-template><?php self::render_admin_row( '__INDEX__', array( 'key' => '__KEY__', 'type' => 'text', 'label' => '', 'placeholder' => '', 'required' => 0, 'options' => array(), 'min' => '', 'max' => '', 'default_value' => '', 'default_country' => '' ), $types ); ?></template>
            <template data-ui-two-column-template><?php self::render_admin_layout_row( '__LAYOUT_ID__', array(), array(), $types, null ); ?></template>
            <?php foreach ( array( 'separator', 'spacer' ) as $kind ) : ?>
                <template data-ui-visual-template="<?php echo esc_attr( $kind ); ?>"><?php self::render_admin_visual_block( array( 'type' => $kind, 'key' => '__VISUAL_KEY__', 'size' => 'separator' === $kind ? 1 : 24, 'color' => '', 'token' => '' ) ); ?></template>
            <?php endforeach; ?>
        </div>
        <?php
        do_action( 'hmdia_registration_form_flow_editor', 'registration', $definitions );
    }

    private static function render_admin_order_field( $token, $custom_by_key, $types, $core_renderer ) {
        $visual = self::visual_block( $token );
        if ( $visual ) {
            self::render_admin_visual_block( $visual );
            return;
        }
        if ( 0 === strpos( $token, 'custom:' ) ) {
            $key = sanitize_key( substr( $token, 7 ) );
            if ( isset( $custom_by_key[ $key ] ) ) {
                self::render_admin_row( $custom_by_key[ $key ]['index'], $custom_by_key[ $key ]['field'], $types );
            }
            return;
        }
        if ( is_callable( $core_renderer ) ) {
            call_user_func( $core_renderer, $token );
        }
    }

    private static function render_admin_visual_block( $block ) {
        $type = $block['type'];
        $separator = 'separator' === $type;
        $label = self::visual_block_label( $type );
        ?>
        <div class="ui-custom-field-row ui-registration-field-row hmdia-reg-visual-editor" data-ui-registration-field-row data-ui-visual-row="<?php echo esc_attr( $type ); ?>" data-ui-visual-key="<?php echo esc_attr( $block['key'] ); ?>">
            <input type="hidden" name="sav[reg_field_order][]" value="<?php echo esc_attr( $block['token'] ); ?>" data-ui-field-order>
            <div class="ui-custom-field-row-top">
                <span class="ui-registration-drag-handle" draggable="true" data-ui-field-drag-handle role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Drag to reorder field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></span>
                <span class="ui-custom-field-type-badge"><span class="dashicons <?php echo $separator ? 'dashicons-minus' : 'dashicons-leftright'; ?>" aria-hidden="true"></span><?php echo esc_html( $label ); ?></span>
                <strong data-ui-cf-summary><?php echo esc_html( $label ); ?></strong>
                <div class="ui-custom-field-actions">
                    <button type="button" class="button-link ui-custom-field-delete ui-danger-action" data-ui-cf-remove aria-label="<?php esc_attr_e( 'Remove field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
                    <button type="button" class="button-link ui-custom-field-edit" data-ui-cf-toggle aria-expanded="false" aria-label="<?php esc_attr_e( 'Edit field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
                </div>
            </div>
            <div class="ui-custom-field-body" data-ui-cf-body hidden>
                <?php if ( $separator ) : ?>
                    <div class="sav-grid two compact sav-control-grid">
                        <label class="sav-field"><span><?php esc_html_e( 'Thickness (px)', 'hmdia-login-registration' ); ?></span><input type="number" min="1" max="40" step="1" value="<?php echo esc_attr( $block['size'] ); ?>" data-ui-visual-size></label>
                        <?php
                        $design = HMDIA_Registration_Form_Design_Templates::resolve( 'registration' );
                        HMDIA_Registration_Contact_Form::render_separator_color_control( '', $block['color'], $design['field_border_color'] ?? '#dbe4ff', false, true );
                        ?>
                    </div>
                <?php else : ?>
                    <label class="ui-field hmdia-reg-spacer-height"><span><?php esc_html_e( 'Height (px)', 'hmdia-login-registration' ); ?></span><input type="number" min="1" max="200" step="1" value="<?php echo esc_attr( $block['size'] ); ?>" data-ui-visual-size></label>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    private static function render_admin_layout_row( $layout_id, $field_tokens, $custom_by_key, $types, $core_renderer ) {
        $layout_id = '__LAYOUT_ID__' === (string) $layout_id ? '__LAYOUT_ID__' : sanitize_key( (string) $layout_id );
        if ( '' === $layout_id ) {
            return;
        }
        $field_tokens = array_slice( is_array( $field_tokens ) ? $field_tokens : array(), 0, 2 );
        ?>
        <div class="ui-registration-layout-row" draggable="false" data-ui-registration-layout-row data-layout-id="<?php echo esc_attr( $layout_id ); ?>">
            <input type="hidden" name="sav[reg_field_order][]" value="<?php echo esc_attr( 'layout2:start:' . $layout_id ); ?>" data-ui-layout-order-start>
            <div class="ui-registration-layout-row-top">
                <span class="ui-registration-drag-handle" draggable="true" data-ui-layout-drag-handle role="button" tabindex="0" title="<?php esc_attr_e( 'Drag to reorder', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Drag to reorder 2-column layout', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></span>
                <span class="ui-registration-layout-badge"><?php esc_html_e( 'Layout', 'hmdia-login-registration' ); ?></span>
                <strong><?php esc_html_e( '2 Columns', 'hmdia-login-registration' ); ?></strong>
                <button type="button" class="button-link ui-registration-layout-remove ui-danger-action" data-ui-layout-remove title="<?php esc_attr_e( 'Remove layout', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Remove 2-column layout', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
            </div>
            <div class="ui-registration-layout-slots">
                <?php for ( $slot = 0; $slot < 2; $slot++ ) : ?>
                    <div class="ui-registration-layout-slot<?php echo isset( $field_tokens[ $slot ] ) ? '' : ' is-empty'; ?>" data-ui-layout-slot="<?php echo esc_attr( (string) ( $slot + 1 ) ); ?>">
                        <div class="ui-registration-layout-placeholder" data-ui-layout-placeholder><span class="dashicons dashicons-move" aria-hidden="true"></span><span><?php esc_html_e( 'Drop field here', 'hmdia-login-registration' ); ?></span></div>
                        <?php if ( isset( $field_tokens[ $slot ] ) ) { self::render_admin_order_field( $field_tokens[ $slot ], $custom_by_key, $types, $core_renderer ); } ?>
                    </div>
                <?php endfor; ?>
            </div>
            <input type="hidden" name="sav[reg_field_order][]" value="<?php echo esc_attr( 'layout2:end:' . $layout_id ); ?>" data-ui-layout-order-end>
        </div>
        <?php
    }

    public static function render_admin_row( $index, $field, $types = null ) {
        $types = is_array( $types ) ? $types : self::type_labels();
        $options_text = ! empty( $field['options'] ) ? implode( "\n", $field['options'] ) : '';
        $index_attr = esc_attr( (string) $index );
        $order_token = '__KEY__' === (string) $field['key'] ? 'custom:__KEY__' : 'custom:' . sanitize_key( (string) $field['key'] );
        $min = isset( $field['min'] ) ? $field['min'] : '';
        $max = isset( $field['max'] ) ? $field['max'] : '';
        $default_value = isset( $field['default_value'] ) ? $field['default_value'] : '';
        $default_country = self::normalize_country( isset( $field['default_country'] ) && $field['default_country'] ? $field['default_country'] : self::default_country() );
        $address_parts = self::address_parts( $field );
        $address_default_country = self::address_default_country( $field );
        ?>
        <div class="ui-custom-field-row ui-registration-field-row" draggable="false" data-ui-custom-field-row data-ui-registration-field-row data-index="<?php echo esc_attr( $index_attr ); ?>" <?php if ( '__KEY__' === $field['key'] ) : ?>data-hmdia-field-key-new<?php endif; ?>>
            <input type="hidden" name="sav[reg_field_order][]" value="<?php echo esc_attr( $order_token ); ?>" data-ui-field-order>
            <input type="hidden" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][key]" value="<?php echo esc_attr( $field['key'] ); ?>" data-ui-cf-key>
            <div class="ui-custom-field-row-top">
                <span class="ui-registration-drag-handle" draggable="true" data-ui-field-drag-handle role="button" tabindex="0" title="<?php esc_attr_e( 'Drag to reorder', 'hmdia-login-registration' ); ?>" aria-label="<?php esc_attr_e( 'Drag to reorder field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></span>
                <span class="ui-custom-field-type-badge" data-ui-cf-type-badge><?php echo esc_html( isset( $types[ $field['type'] ] ) ? $types[ $field['type'] ] : __( 'Input', 'hmdia-login-registration' ) ); ?></span>
                <strong data-ui-cf-summary><?php echo esc_html( $field['label'] ?: __( 'New field', 'hmdia-login-registration' ) ); ?></strong>
                <span class="ui-custom-field-required-badge" data-ui-cf-required-badge <?php echo ! empty( $field['required'] ) ? '' : 'hidden'; ?>><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span>
                <div class="ui-custom-field-actions">
                    <button type="button" class="button-link ui-custom-field-delete ui-danger-action" data-ui-cf-remove title="<?php esc_attr_e( 'Remove field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
                    <button type="button" class="button-link ui-custom-field-edit" data-ui-cf-toggle aria-expanded="false" title="<?php esc_attr_e( 'Edit field', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
                </div>
            </div>
            <div class="ui-custom-field-body" data-ui-cf-body hidden>
                <div class="ui-custom-field-grid">
                    <label class="ui-field ui-custom-type-field"><span><?php esc_html_e( 'Type', 'hmdia-login-registration' ); ?></span><select name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][type]" data-ui-cf-type data-sav-field-type-select><?php foreach ( $types as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $field['type'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
                    <label class="ui-field"><span><?php esc_html_e( 'Label', 'hmdia-login-registration' ); ?></span><input type="text" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][label]" value="<?php echo esc_attr( $field['label'] ); ?>" maxlength="80" placeholder="<?php esc_attr_e( 'e.g. Company name', 'hmdia-login-registration' ); ?>" data-ui-cf-label></label>
                    <?php HMDIA_Registration_Field_Keys::render_control( 'sav[reg_custom_fields][' . $index . '][public_key]', $field, 'registration' ); ?>
                    <?php $profile_mode = self::profile_visibility( $field, $field['type'], $field['key'] ); ?>
                    <div class="ui-field" data-hmdia-profile-visibility<?php echo in_array( $field['type'], array( 'hidden', 'file' ), true ) ? ' hidden' : ''; ?>>
                        <div class="sav-option-label-line"><label for="hmdia-profile-visibility-<?php echo esc_attr( $field['key'] ); ?>"><?php esc_html_e( 'Profile visibility', 'hmdia-login-registration' ); ?></label><?php HMDIA_Registration_Settings::render_info_help( 'profile-' . $field['key'], __( 'Profile visibility', 'hmdia-login-registration' ), array( __( 'Choose whether this field appears in My Account → Profile and whether users can edit it.', 'hmdia-login-registration' ) ), true ); ?></div>
                        <select id="hmdia-profile-visibility-<?php echo esc_attr( $field['key'] ); ?>" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][profile_visibility]">
                            <option value="hidden" <?php selected( $profile_mode, 'hidden' ); ?>><?php esc_html_e( 'Hidden', 'hmdia-login-registration' ); ?></option>
                            <option value="view" <?php selected( $profile_mode, 'view' ); ?>><?php esc_html_e( 'Show as read-only', 'hmdia-login-registration' ); ?></option>
                            <option value="edit" <?php selected( $profile_mode, 'edit' ); ?>><?php esc_html_e( 'Show and allow editing', 'hmdia-login-registration' ); ?></option>
                        </select>
                    </div>
                    <label class="ui-field ui-cf-placeholder"><span><?php esc_html_e( 'Placeholder', 'hmdia-login-registration' ); ?></span><input type="text" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][placeholder]" value="<?php echo esc_attr( $field['placeholder'] ); ?>" maxlength="120" placeholder="<?php esc_attr_e( 'Optional', 'hmdia-login-registration' ); ?>" data-ui-cf-placeholder></label>
                    <label class="ui-field ui-custom-required-field"><span><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span><span class="ui-custom-required-control"><span class="sav-switch"><input type="checkbox" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][required]" value="1" <?php checked( ! empty( $field['required'] ) ); ?> data-ui-cf-required><i></i></span></span></label>
                </div>
                <?php HMDIA_Registration_Settings::render_field_description_control( 'sav[reg_custom_fields][' . $index . '][description]', $field['description'] ?? '' ); ?>
                <label class="ui-field ui-custom-field-options" data-ui-cf-options-wrap <?php echo in_array( $field['type'], array( 'select', 'multiselect', 'checkbox', 'radio' ), true ) ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Options', 'hmdia-login-registration' ); ?></span><textarea name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][options]" rows="3" placeholder="<?php esc_attr_e( "One option per line\nExample 1\nExample 2", 'hmdia-login-registration' ); ?>" data-ui-cf-options><?php echo esc_textarea( $options_text ); ?></textarea></label>
                <label class="ui-field ui-custom-options-layout" data-ui-cf-options-layout-wrap <?php echo in_array( $field['type'], array( 'checkbox', 'radio' ), true ) ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Options layout', 'hmdia-login-registration' ); ?></span><select name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][options_layout]" data-ui-cf-options-layout><option value="vertical" <?php selected( isset( $field['options_layout'] ) ? $field['options_layout'] : 'vertical', 'vertical' ); ?>><?php esc_html_e( 'Vertical', 'hmdia-login-registration' ); ?></option><option value="horizontal" <?php selected( isset( $field['options_layout'] ) ? $field['options_layout'] : 'vertical', 'horizontal' ); ?>><?php esc_html_e( 'Horizontal', 'hmdia-login-registration' ); ?></option></select></label>
                <div class="ui-custom-number-settings" data-ui-cf-number-settings <?php echo 'number' === $field['type'] ? '' : 'hidden'; ?>>
                    <label class="ui-field"><span><?php esc_html_e( 'Minimum', 'hmdia-login-registration' ); ?></span><input type="number" step="any" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][min]" value="<?php echo esc_attr( $min ); ?>" data-ui-cf-min></label>
                    <label class="ui-field"><span><?php esc_html_e( 'Maximum', 'hmdia-login-registration' ); ?></span><input type="number" step="any" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][max]" value="<?php echo esc_attr( $max ); ?>" data-ui-cf-max></label>
                </div>
                <?php HMDIA_Field_Rules::editor( $field, 'sav[reg_custom_fields][' . $index . ']' ); ?>
                <label class="ui-field ui-custom-hidden-settings" data-ui-cf-hidden-settings <?php echo 'hidden' === $field['type'] ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Default value', 'hmdia-login-registration' ); ?></span><input type="text" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][default_value]" value="<?php echo esc_attr( $default_value ); ?>" maxlength="500" placeholder="<?php esc_attr_e( 'Stored with the registration', 'hmdia-login-registration' ); ?>" data-ui-cf-default></label>
                <label class="ui-field ui-custom-country-default" data-ui-cf-country-default <?php echo in_array( $field['type'], array( 'phone', 'country' ), true ) ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Default country', 'hmdia-login-registration' ); ?></span><select name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][default_country]" data-ui-cf-default-country><?php foreach ( self::countries() as $country_iso => $country_item ) : ?><option value="<?php echo esc_attr( $country_iso ); ?>" <?php selected( $default_country, $country_iso ); ?>><?php echo esc_html( self::flag( $country_iso ) . ' ' . $country_item['name'] . ' (' . $country_item['dial'] . ')' ); ?></option><?php endforeach; ?></select></label>

                <div class="ui-custom-address-settings" data-ui-cf-address-settings <?php echo 'address' === $field['type'] ? '' : 'hidden'; ?>>
                    <div class="ui-custom-field-grid">
                        <?php foreach ( self::address_part_labels() as $part => $part_label ) : ?>
                            <label class="ui-field ui-custom-required-field"><span><?php echo esc_html( $part_label ); ?></span><span class="ui-custom-required-control"><input type="hidden" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][address_parts][<?php echo esc_attr( $part ); ?>]" value="0"><span class="sav-switch"><input type="checkbox" name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][address_parts][<?php echo esc_attr( $part ); ?>]" value="1" <?php checked( ! empty( $address_parts[ $part ] ) ); ?> data-ui-cf-address-part="<?php echo esc_attr( $part ); ?>" data-ui-cf-address-label="<?php echo esc_attr( $part_label ); ?>"><i></i></span></span></label>
                        <?php endforeach; ?>
                    </div>
                    <label class="ui-field ui-custom-country-default" data-ui-cf-address-country-default <?php echo ! empty( $address_parts['country'] ) ? '' : 'hidden'; ?>><span><?php esc_html_e( 'Default country', 'hmdia-login-registration' ); ?></span><select name="sav[reg_custom_fields][<?php echo esc_attr( $index_attr ); ?>][address_default_country]" data-ui-cf-address-default-country data-sav-country-searchable data-sav-search-placeholder="<?php esc_attr_e( 'Search country or calling code', 'hmdia-login-registration' ); ?>" data-sav-search-empty="<?php esc_attr_e( 'No countries found.', 'hmdia-login-registration' ); ?>"><option value=""><?php esc_html_e( 'Select a country', 'hmdia-login-registration' ); ?></option><?php foreach ( self::countries() as $country_iso => $country_item ) : ?><option value="<?php echo esc_attr( $country_iso ); ?>" data-country-flag="<?php echo esc_attr( self::flag( $country_iso ) ); ?>" data-country-dial="<?php echo esc_attr( $country_item['dial'] ); ?>" data-country-name="<?php echo esc_attr( $country_item['name'] ); ?>" <?php selected( $address_default_country, $country_iso ); ?>><?php echo esc_html( self::flag( $country_iso ) . ' ' . $country_item['name'] . ' (' . $country_item['dial'] . ')' ); ?></option><?php endforeach; ?></select></label>
                </div>
            </div>
        </div>
        <?php
    }

    public static function render_admin_preview_fields() {
        foreach ( self::definitions() as $field ) {
            self::render_admin_preview_field( $field );
        }
    }

    private static function render_admin_preview_field( $field ) {
        if ( 'hidden' === $field['type'] ) {
            return;
        }
        if ( 'address' === $field['type'] ) {
            self::render_address_preview( $field );
            return;
        }
        if ( in_array( $field['type'], array( 'select', 'multiselect', 'checkbox', 'radio' ), true ) ) {
            self::render_choice_field( $field, true, true );
            return;
        }
        $label = $field['label'];
        $required = ! empty( $field['required'] );
        $placeholder = $field['placeholder'] ?: $field['label'];
        $options = ! empty( $field['options'] ) ? $field['options'] : array( __( 'Option 1', 'hmdia-login-registration' ), __( 'Option 2', 'hmdia-login-registration' ) );
        ?>
        <div class="ui-preview-custom-field ui-preview-custom-type-<?php echo esc_attr( $field['type'] ); ?>" data-preview-custom-key="<?php echo esc_attr( $field['key'] ); ?>">
            <?php if ( 'checkbox' === $field['type'] ) : ?>
                <div class="ui-preview-custom-choice"><i class="ui-preview-choice-box" aria-hidden="true"></i><span><?php echo esc_html( $label ); ?><?php if ( $required ) : ?><i class="ui-required-marker">*</i><?php endif; ?></span></div>
            <?php elseif ( 'radio' === $field['type'] ) : ?>
                <span class="ui-preview-custom-label"><?php echo esc_html( $label ); ?><?php if ( $required ) : ?><i class="ui-required-marker">*</i><?php endif; ?></span>
                <div class="ui-preview-radio-options"><?php foreach ( array_slice( $options, 0, 3 ) as $option ) : ?><span><i aria-hidden="true"></i><?php echo esc_html( $option ); ?></span><?php endforeach; ?></div>
            <?php else : ?>
                <span class="ui-preview-custom-label"><?php echo esc_html( $label ); ?><?php if ( $required ) : ?><i class="ui-required-marker">*</i><?php endif; ?></span>
                <?php if ( 'textarea' === $field['type'] ) : ?>
                    <div class="ui-preview-custom-control is-textarea"><?php echo esc_html( $placeholder ); ?></div>
                <?php elseif ( 'select' === $field['type'] || 'country' === $field['type'] ) : ?>
                    <div class="ui-preview-custom-control is-select"><span><?php echo esc_html( 'country' === $field['type'] ? __( 'Select a country', 'hmdia-login-registration' ) : ( $field['placeholder'] ?: $options[0] ) ); ?></span><i aria-hidden="true"></i></div>
                <?php elseif ( 'multiselect' === $field['type'] ) : ?>
                    <div class="ui-preview-custom-control is-multiselect"><span><?php echo esc_html( $options[0] ); ?></span><?php if ( isset( $options[1] ) ) : ?><span><?php echo esc_html( $options[1] ); ?></span><?php endif; ?><i aria-hidden="true"></i></div>
                <?php elseif ( 'date' === $field['type'] || 'datetime' === $field['type'] ) : ?>
                    <div class="ui-preview-custom-control is-date"><span><?php echo esc_html( $field['placeholder'] ?: ( 'datetime' === $field['type'] ? 'YYYY-MM-DD HH:MM' : 'YYYY-MM-DD' ) ); ?></span><b aria-hidden="true">▦</b></div>
                <?php elseif ( 'address' === $field['type'] ) : ?>
                    <div class="ui-preview-address-grid"><div class="ui-preview-custom-control"><?php esc_html_e( 'Address line 1', 'hmdia-login-registration' ); ?></div><div class="ui-preview-custom-control"><?php esc_html_e( 'City', 'hmdia-login-registration' ); ?></div><div class="ui-preview-custom-control is-select"><span><?php esc_html_e( 'Country', 'hmdia-login-registration' ); ?></span><i aria-hidden="true"></i></div></div>
                <?php elseif ( 'file' === $field['type'] ) : ?>
                    <?php HMDIA_Field_Uploads::render( $field, '', false, wp_unique_id( 'hmdia-upload-preview-' ), true ); ?>
                <?php elseif ( 'phone' === $field['type'] ) : ?>
                    <div class="ui-preview-custom-control">+1 <?php esc_html_e( 'Phone number', 'hmdia-login-registration' ); ?></div>
                <?php else : ?>
                    <div class="ui-preview-custom-control"><?php echo esc_html( 'email' === $field['type'] ? ( $field['placeholder'] ?: 'name@example.com' ) : ( 'url' === $field['type'] ? ( $field['placeholder'] ?: 'https://example.com' ) : $placeholder ) ); ?></div>
                <?php endif; ?>
            <?php endif; ?>
            <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
        </div>
        <?php
    }

    public static function render_address_preview( $field ) {
        $parts = self::address_parts( $field );
        if ( ! array_filter( $parts ) ) {
            return;
        }
        $countries = self::countries( true );
        $country = self::address_default_country( $field );
        ?>
        <div class="ui-preview-custom-field ui-preview-custom-type-address" data-preview-custom-key="<?php echo esc_attr( $field['key'] ); ?>">
            <span class="ui-preview-custom-label"><?php echo esc_html( $field['label'] ); ?><?php if ( ! empty( $field['required'] ) ) : ?><i class="ui-required-marker">*</i><?php endif; ?></span>
            <div class="ui-preview-address-grid">
                <?php foreach ( self::address_part_labels() as $part => $part_label ) : if ( empty( $parts[ $part ] ) ) { continue; } ?>
                    <div class="ui-preview-custom-control<?php echo in_array( $part, array( 'line1', 'line2' ), true ) ? ' is-full' : ''; ?><?php echo 'country' === $part ? ' is-select' : ''; ?>"><?php if ( 'country' === $part ) : ?><span><?php echo esc_html( $country ? $countries[ $country ]['name'] : __( 'Select a country', 'hmdia-login-registration' ) ); ?></span><i aria-hidden="true"></i><?php else : echo esc_html( $part_label ); endif; ?></div>
                <?php endforeach; ?>
            </div>
            <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
        </div>
        <?php
    }

    public static function render_phone_field( $show_label, $required, $field_name = 'phone', $field_label = '', $placeholder = null, $default_country = '', $formatted = false, $description = '' ) {
        $countries = self::countries( true );
        $default = $default_country
            ? self::normalize_country( $default_country )
            : ( class_exists( 'HMDIA_Registration_Settings' ) ? self::normalize_country( HMDIA_Registration_Settings::get( 'reg_phone_default_country' ) ) : self::default_country() );
        $country = $countries[ $default ];
        $field_name = sanitize_key( (string) $field_name );
        if ( '' === $field_name ) {
            $field_name = 'phone';
        }
        $local_id     = wp_unique_id( 'hmdia-phone-local-' );
        $local_name   = 'phone' === $field_name ? 'phone_local' : $field_name . '_local';
        $country_name = 'phone' === $field_name ? 'phone_country' : $field_name . '_country';
        $field_label  = '' !== trim( (string) $field_label ) ? sanitize_text_field( $field_label ) : __( 'Phone number', 'hmdia-login-registration' );
        $placeholder  = null === $placeholder ? __( 'Phone number', 'hmdia-login-registration' ) : sanitize_text_field( (string) $placeholder );
        $use_example  = $formatted && in_array( $placeholder, array( 'Phone number', __( 'Phone number', 'hmdia-login-registration' ) ), true );
        if ( $use_example ) {
            $placeholder = HMDIA_Registration_Field_Validation::phone_example( $default ) ?: $placeholder;
        }
        if ( $formatted ) {
            HMDIA_Registration_Field_Validation::enqueue_phone_display_formats();
        }
        /* translators: 1: country name, 2: calling code. */
        $country_label = __( 'Choose country calling code: %1$s (%2$s)', 'hmdia-login-registration' );
        $description_id = '' !== $description ? wp_unique_id( 'hmdia-field-description-' ) : '';
        ?>
        <label for="<?php echo esc_attr( $local_id ); ?>" class="ui-field-front ui-phone-field<?php echo $formatted ? ' ui-phone-field-formatted' : ''; ?><?php echo $show_label ? '' : ' ui-label-hidden'; ?>" data-ui-phone-field>
            <span><?php echo esc_html( $field_label ); ?><?php if ( $required ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></span>
            <div class="ui-phone-control">
                <button type="button" class="ui-phone-country" data-ui-phone-country aria-haspopup="listbox" aria-expanded="false"<?php if ( $formatted ) : ?> data-ui-phone-country-label="<?php echo esc_attr( $country_label ); ?>" aria-label="<?php echo esc_attr( sprintf( $country_label, $country['name'], $country['dial'] ) ); ?>"<?php else : ?> aria-label="<?php esc_attr_e( 'Choose country calling code', 'hmdia-login-registration' ); ?>"<?php endif; ?>>
                    <b data-ui-phone-flag><?php echo esc_html( self::flag( $default ) ); ?></b><span data-ui-phone-dial><?php echo esc_html( $country['dial'] ); ?></span><i aria-hidden="true"></i>
                </button>
                <input type="tel" id="<?php echo esc_attr( $local_id ); ?>" aria-label="<?php echo esc_attr( $field_label ); ?>" name="<?php echo esc_attr( $local_name ); ?>" data-ui-phone-local<?php if ( $use_example ) : ?> data-ui-phone-example<?php endif; ?> placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="tel-national" inputmode="tel" maxlength="30" <?php echo $required ? 'required' : ''; ?><?php if ( $description_id ) : ?> aria-describedby="<?php echo esc_attr( $description_id ); ?>"<?php endif; ?>>
                <input type="hidden" name="<?php echo esc_attr( $field_name ); ?>" value="" data-ui-phone-full>
                <input type="hidden" name="<?php echo esc_attr( $country_name ); ?>" value="<?php echo esc_attr( $default ); ?>" data-ui-phone-country-value>
                <div class="ui-phone-menu" data-ui-phone-menu hidden>
                    <div class="ui-phone-search-wrap"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" class="ui-phone-search" data-ui-phone-search placeholder="<?php esc_attr_e( 'Search country or code', 'hmdia-login-registration' ); ?>" autocomplete="off"></div>
                    <div class="ui-phone-options" role="listbox" data-ui-phone-options>
                        <?php foreach ( $countries as $iso => $item ) : ?>
                            <button type="button" class="ui-phone-option<?php echo $iso === $default ? ' is-selected' : ''; ?>" role="option" aria-selected="<?php echo $iso === $default ? 'true' : 'false'; ?>" data-country="<?php echo esc_attr( $iso ); ?>" data-country-name="<?php echo esc_attr( $item['name'] ); ?>" data-dial="<?php echo esc_attr( $item['dial'] ); ?>" data-search="<?php echo esc_attr( strtolower( $item['name'] . ' ' . $iso . ' ' . $item['dial'] ) ); ?>"><span class="ui-phone-option-flag"><?php echo esc_html( self::flag( $iso ) ); ?></span><span class="ui-phone-option-name"><?php echo esc_html( $item['name'] ); ?></span><span class="ui-phone-option-dial"><?php echo esc_html( $item['dial'] ); ?></span></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php HMDIA_Registration_Settings::render_field_description( $description, $description_id ); ?>
        </label>
        <?php
    }

    public static function render_custom_fields( $show_labels ) {
        foreach ( self::definitions() as $field ) {
            self::render_custom_field( $field, $show_labels );
        }
    }

    /** Render choice controls without changing their existing submitted values. */
    public static function render_choice_field( $field, $show_labels = true, $preview = false ) {
        $type = $field['type'];
        $name = $preview ? '' : self::field_name( $field['key'] );
        $required = ! empty( $field['required'] );
        $layout = isset( $field['options_layout'] ) && 'horizontal' === $field['options_layout'] ? 'horizontal' : 'vertical';
        $label_id = wp_unique_id( 'hmdia-registration-choice-label-' );
        $show_placeholders = ! class_exists( 'HMDIA_Registration_Settings' ) || (bool) HMDIA_Registration_Settings::get( 'reg_show_placeholders' );
        if ( 'checkbox' === $type ) {
            if ( ! empty( $field['options'] ) ) {
                ?>
                <fieldset class="ui-field-front ui-choice-scope ui-registration-checkbox-field <?php echo $show_labels ? '' : 'ui-label-hidden'; ?>" data-ui-checkbox-group<?php if ( $required ) : ?> data-ui-checkbox-group-required<?php endif; ?> data-ui-options-layout="<?php echo esc_attr( $layout ); ?>">
                    <legend id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></legend>
                    <div class="ui-contact-checkbox-options">
                        <?php foreach ( $field['options'] as $option_index => $option ) : ?><label class="ui-contact-checkbox"><input type="checkbox" name="<?php echo esc_attr( $preview ? '' : $name . '[]' ); ?>" value="<?php echo esc_attr( $option ); ?>"<?php if ( 0 === $option_index ) : ?> data-ui-checkbox-group-validator<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php endif; ?><?php disabled( $preview ); ?>><i aria-hidden="true"></i><b><?php echo esc_html( $field['option_labels'][ $option ] ?? $option ); ?></b></label><?php endforeach; ?>
                    </div>
                    <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
                </fieldset>
                <?php
                return;
            }
            ?>
            <div class="ui-field-front ui-choice-scope ui-registration-checkbox-field <?php echo $show_labels ? '' : 'ui-label-hidden'; ?>" data-ui-options-layout="<?php echo esc_attr( $layout ); ?>">
                <span id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></span>
                <div class="ui-contact-checkbox-options"><label class="ui-contact-checkbox"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>><i aria-hidden="true"></i><b><?php echo esc_html( $field['label'] ); ?></b></label></div>
                <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
            </div>
            <?php
            return;
        }
        if ( 'radio' === $type ) {
            ?>
            <fieldset class="ui-field-front ui-choice-scope ui-contact-field-radio <?php echo $show_labels ? '' : 'ui-label-hidden'; ?>" data-ui-options-layout="<?php echo esc_attr( $layout ); ?>">
                <legend id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></legend>
                <div class="ui-contact-radio-options">
                    <?php foreach ( $field['options'] as $option ) : ?><label class="ui-contact-radio-option"><input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $option ); ?>"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>><span><?php echo esc_html( $field['option_labels'][ $option ] ?? $option ); ?></span></label><?php endforeach; ?>
                </div>
                <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
            </fieldset>
            <?php
            return;
        }
        $multiple = 'multiselect' === $type;
        $placeholder = $show_placeholders ? ( $field['placeholder'] ?: ( $multiple ? __( 'Select options', 'hmdia-login-registration' ) : __( 'Select an option', 'hmdia-login-registration' ) ) ) : '';
        /* translators: %s: Selected option label. */
        $remove_label = __( 'Remove %s', 'hmdia-login-registration' );
        /* translators: %d: Number of selected options. */
        $selected_label = __( '%d options selected', 'hmdia-login-registration' );
        ?>
        <div class="ui-field-front ui-custom-field-front ui-choice-scope <?php echo $show_labels ? '' : 'ui-label-hidden'; ?>" data-ui-choice-select>
            <span id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></span>
            <select name="<?php echo esc_attr( $name . ( ! $preview && $multiple ? '[]' : '' ) ); ?>"<?php if ( $multiple ) : ?> multiple size="<?php echo esc_attr( (string) max( 2, min( 5, count( $field['options'] ) ) ) ); ?>"<?php endif; ?> aria-labelledby="<?php echo esc_attr( $label_id ); ?>" data-ui-contact-multi-native data-sav-native-select data-placeholder="<?php echo esc_attr( $placeholder ); ?>" data-remove-label="<?php echo esc_attr( $remove_label ); ?>" data-selected-label="<?php echo esc_attr( $selected_label ); ?>" data-empty-label="<?php esc_attr_e( 'No options available', 'hmdia-login-registration' ); ?>"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php disabled( $preview ); ?>>
                <?php if ( ! $multiple ) : ?><option value=""></option><?php endif; ?>
                <?php foreach ( $field['options'] as $option ) : ?><option value="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $field['option_labels'][ $option ] ?? $option ); ?></option><?php endforeach; ?>
            </select>
            <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
        </div>
        <?php
    }

    private static function render_enhanced_select( $name, $options, $selected = array(), $placeholder = '', $required = false, $multiple = false, $country_mode = false, $label_id = '' ) {
        $selected = array_map( 'strval', (array) $selected );
        $options  = is_array( $options ) ? $options : array();
        $list_id  = 'sav-select-' . substr( md5( $name . wp_rand() ), 0, 12 );
        $selected_labels = array();
        foreach ( $options as $value => $option_label ) {
            $value = (string) $value;
            if ( in_array( $value, $selected, true ) ) {
                $selected_labels[] = (string) $option_label;
            }
        }
        ?>
        <div class="ui-enhanced-select<?php echo $multiple ? ' is-multiple' : ''; ?><?php echo $country_mode ? ' is-country' : ''; ?>" data-ui-enhanced-select data-multiple="<?php echo $multiple ? '1' : '0'; ?>">
            <select class="ui-enhanced-select-native" name="<?php echo esc_attr( $name . ( $multiple ? '[]' : '' ) ); ?>" <?php echo $multiple ? 'multiple' : ''; ?> <?php echo $required ? 'required' : ''; ?> tabindex="-1" aria-hidden="true" data-ui-enhanced-native>
                <?php if ( ! $multiple ) : ?><option value="" <?php selected( empty( $selected ) ); ?>></option><?php endif; ?>
                <?php foreach ( $options as $value => $option_label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php echo in_array( (string) $value, $selected, true ) ? 'selected' : ''; ?>><?php echo esc_html( $option_label ); ?></option><?php endforeach; ?>
            </select>
            <button type="button" class="ui-enhanced-select-trigger" data-ui-enhanced-trigger<?php if ( $label_id ) : ?> aria-labelledby="<?php echo esc_attr( $label_id . ' ' . $list_id . '-value' ); ?>"<?php endif; ?> aria-haspopup="listbox" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>">
                <span id="<?php echo esc_attr( $list_id . '-value' ); ?>" class="ui-enhanced-select-value<?php echo empty( $selected_labels ) ? ' is-placeholder' : ''; ?>" data-ui-enhanced-value><?php echo esc_html( ! empty( $selected_labels ) ? implode( ', ', $selected_labels ) : $placeholder ); ?></span>
                <span class="ui-enhanced-select-chevron" aria-hidden="true"></span>
            </button>
            <div class="ui-enhanced-select-menu" data-ui-enhanced-menu hidden>
                <?php if ( $country_mode ) : ?><label class="ui-enhanced-select-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" data-ui-enhanced-search placeholder="<?php esc_attr_e( 'Search country', 'hmdia-login-registration' ); ?>" autocomplete="off"></label><?php endif; ?>
                <div class="ui-enhanced-select-options" id="<?php echo esc_attr( $list_id ); ?>" role="listbox" <?php echo $multiple ? 'aria-multiselectable="true"' : ''; ?> data-ui-enhanced-options>
                    <?php foreach ( $options as $value => $option_label ) :
                        $value = (string) $value;
                        $is_selected = in_array( $value, $selected, true );
                        $search_text = strtolower( wp_strip_all_tags( (string) $option_label . ' ' . $value ) );
                        $flag = $country_mode && isset( self::countries()[ $value ] ) ? self::flag( $value ) : '';
                        ?>
                        <button type="button" class="ui-enhanced-select-option<?php echo $is_selected ? ' is-selected' : ''; ?>" role="option" aria-selected="<?php echo $is_selected ? 'true' : 'false'; ?>" data-ui-enhanced-option data-value="<?php echo esc_attr( $value ); ?>" data-label="<?php echo esc_attr( $option_label ); ?>" data-search="<?php echo esc_attr( $search_text ); ?>">
                            <?php if ( $multiple ) : ?><span class="ui-enhanced-select-check" aria-hidden="true">✓</span><?php endif; ?>
                            <?php if ( $flag ) : ?><span class="ui-enhanced-select-flag" aria-hidden="true"><?php echo esc_html( $flag ); ?></span><?php endif; ?>
                            <span class="ui-enhanced-select-option-label"><?php echo esc_html( $option_label ); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_custom_field( $field, $show_labels ) {
        $field = HMDIA_Registration_Multilingual::field_text( $field, HMDIA_Registration_Multilingual::registration_context() );
        $name = self::field_name( $field['key'] );
        $required = ! empty( $field['required'] );
        $show_placeholders = ! class_exists( 'HMDIA_Registration_Settings' ) || (bool) HMDIA_Registration_Settings::get( 'reg_show_placeholders' );
        HMDIA_Field_Rules::marker( $field, is_admin() && ! wp_doing_ajax() );
        $placeholder = $show_placeholders ? ( $field['placeholder'] ? $field['placeholder'] : $field['label'] ) : '';
        $default_country = isset( $field['default_country'] ) && $field['default_country'] ? self::normalize_country( $field['default_country'] ) : self::default_country();

        if ( 'hidden' === $field['type'] ) {
            ?><input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( empty( $field['rules']['source'] ) ? $field['default_value'] : '' ); ?>"><?php
            return;
        }
        if ( 'phone' === $field['type'] ) {
            $phone_placeholder = $show_placeholders && '' === $field['placeholder'] ? null : $placeholder;
            self::render_phone_field( $show_labels, $required, $name, $field['label'], $phone_placeholder, $default_country, true, $field['description'] ?? '' );
            return;
        }
        if ( in_array( $field['type'], array( 'select', 'multiselect', 'checkbox', 'radio' ), true ) ) {
            self::render_choice_field( $field, $show_labels );
            return;
        }
        if ( 'address' === $field['type'] ) {
            $parts = self::address_parts( $field );
            if ( ! array_filter( $parts ) ) { return; }
            $countries = array();
            foreach ( self::countries( true ) as $iso => $country ) {
                $countries[ $iso ] = $country['name'];
            }
            ?>
            <fieldset class="ui-field-front ui-custom-address-field <?php echo $show_labels ? '' : 'ui-label-hidden'; ?>">
                <legend><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></legend>
                <div class="ui-custom-address-grid">
                    <?php $address_controls = array(
                        'line1' => array( __( 'Address line 1', 'hmdia-login-registration' ), 'address-line1', 160, true, true ),
                        'line2' => array( __( 'Address line 2 (optional)', 'hmdia-login-registration' ), 'address-line2', 160, false, true ),
                        'city' => array( __( 'City', 'hmdia-login-registration' ), 'address-level2', 100, true, false ),
                        'state' => array( __( 'State / Province', 'hmdia-login-registration' ), 'address-level1', 100, false, false ),
                        'postal' => array( __( 'Postal / ZIP code', 'hmdia-login-registration' ), 'postal-code', 30, false, false ),
                    );
                    foreach ( $address_controls as $part => $control ) : if ( empty( $parts[ $part ] ) ) { continue; } ?>
                        <input<?php echo $control[4] ? ' class="is-full"' : ''; ?> type="text" name="<?php echo esc_attr( $name . '[' . $part . ']' ); ?>" placeholder="<?php echo esc_attr( $show_placeholders ? $control[0] : '' ); ?>" aria-label="<?php echo esc_attr( $control[0] ); ?>" autocomplete="<?php echo esc_attr( $control[1] ); ?>" maxlength="<?php echo esc_attr( (string) $control[2] ); ?>" <?php echo $required && $control[3] ? 'required' : ''; ?>>
                    <?php endforeach; ?>
                    <?php if ( ! empty( $parts['country'] ) ) : $address_country = self::address_default_country( $field ); ?>
                        <div class="ui-address-country"><?php self::render_enhanced_select( $name . '[country]', $countries, $address_country ? array( $address_country ) : array(), $show_placeholders ? __( 'Select a country', 'hmdia-login-registration' ) : '', $required, false, true ); ?></div>
                    <?php endif; ?>
                </div>
                <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
            </fieldset>
            <?php
            return;
        }
        if ( in_array( $field['type'], array( 'country', 'file' ), true ) ) {
            $label_id = wp_unique_id( 'hmdia-registration-field-' );
            ?>
            <div class="ui-field-front ui-custom-field-front <?php echo $show_labels ? '' : 'ui-label-hidden'; ?>">
                <span id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></span>
                <?php if ( 'country' === $field['type'] ) :
                    $country_options = array();
                    foreach ( self::countries( true ) as $iso => $country ) {
                        $country_options[ $iso ] = $country['name'];
                    }
                    self::render_enhanced_select( $name, $country_options, array( $default_country ), $show_placeholders ? ( $field['placeholder'] ?: __( 'Select a country', 'hmdia-login-registration' ) ) : '', $required, false, true, $label_id );
                else : ?>
                    <?php HMDIA_Field_Uploads::render( $field, $name, $required, $label_id ); ?>
                <?php endif; ?>
                <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
            </div>
            <?php
            return;
        }
        ?>
        <label class="ui-field-front ui-custom-field-front <?php echo $show_labels ? '' : 'ui-label-hidden'; ?>">
            <span><?php echo esc_html( $field['label'] ); ?><?php if ( $required ) : ?><i class="ui-required-marker" aria-hidden="true">*</i><?php endif; ?></span>
            <?php if ( 'textarea' === $field['type'] ) : ?>
                <textarea name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" rows="4" <?php echo $required ? 'required' : ''; ?>></textarea>
            <?php elseif ( 'number' === $field['type'] ) : ?>
                <input type="number" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php echo '' !== $field['min'] ? 'min="' . esc_attr( $field['min'] ) . '"' : ''; ?> <?php echo '' !== $field['max'] ? 'max="' . esc_attr( $field['max'] ) . '"' : ''; ?> step="any" data-hmdia-number <?php echo $required ? 'required' : ''; ?>>
            <?php elseif ( 'url' === $field['type'] ) : ?>
                <input type="url" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $show_placeholders ? ( $field['placeholder'] ?: 'https://example.com' ) : '' ); ?>" autocomplete="url" <?php echo $required ? 'required' : ''; ?>>
            <?php else : ?>
                <input type="<?php echo esc_attr( 'email' === $field['type'] ? 'email' : ( 'date' === $field['type'] ? 'date' : ( 'datetime' === $field['type'] ? 'datetime-local' : 'text' ) ) ); ?>" name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php echo 'email' === $field['type'] ? 'autocomplete="email"' : ''; ?> <?php echo $required ? 'required' : ''; ?>>
            <?php endif; ?>
            <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
        </label>
        <?php
    }

}

if ( function_exists( 'add_action' ) ) {
    add_action( 'hmdia_registration_cleanup_pending_registration_upload', array( 'HMDIA_Registration_Registration_Fields', 'cleanup_pending_upload' ) );
}
