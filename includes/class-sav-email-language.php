<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Selects language only for the duration of rendering and sending a message. */
final class HMDIA_Registration_Email_Language {
    const DOMAIN = 'HMDIA Login & Registration emails';
    const USER_META = 'hmdia_registration_email_locale';

    private static $delivery_locale = '';
    private static $delivery_language = '';
    private static $gtranslate_template_type = '';

    private static function language_map() {
        if ( function_exists( 'pll_languages_list' ) ) {
            $languages = pll_languages_list( array( 'fields' => 'slug', 'hide_empty' => false ) );
            $locales = pll_languages_list( array( 'fields' => 'locale', 'hide_empty' => false ) );
            return count( $locales ) === count( $languages ) ? array_combine( $languages, $locales ) : array();
        }
        $wpml = $GLOBALS['sitepress'] ?? null;
        if ( ! is_object( $wpml ) || ! is_callable( array( $wpml, 'get_active_languages' ) ) || ! is_callable( array( $wpml, 'get_locale' ) ) ) {
            return array();
        }
        $map = array();
        foreach ( array_keys( (array) $wpml->get_active_languages() ) as $language ) {
            $map[ $language ] = $wpml->get_locale( $language );
        }
        return $map;
    }

    private static function locale( $value ) {
        return is_string( $value ) && preg_match( '/^[a-zA-Z]{2,3}(?:_[a-zA-Z0-9]+)*$/D', $value ) ? $value : '';
    }

    private static function uses_gtranslate() {
        return defined( 'GTRANSLATE_VERSION' ) && class_exists( 'GTranslate', false )
            && ! function_exists( 'pll_current_language' ) && ! function_exists( 'trp_translate' )
            && ! has_filter( 'wpml_current_language' ) && ! isset( $GLOBALS['sitepress'] );
    }

    /** This optional form preference can only select the bundled French email copy. */
    public static function gtranslate_form_locale() {
        if ( ! self::uses_gtranslate() ) {
            return '';
        }
        $valid = true;
        $locale = HMDIA_Registration_Security::post_scalar_status( 'hmdia_gtranslate_locale', 5, $valid );
        return $valid && 'fr_FR' === $locale ? $locale : '';
    }

    public static function registration_locale() {
        $referer = function_exists( 'pll_get_post_language' ) || has_filter( 'wpml_post_language_details' ) ? wp_get_referer() : false;
        $post_id = $referer ? url_to_postid( $referer ) : 0;
        if ( $post_id && 'publish' === get_post_status( $post_id ) ) {
            if ( function_exists( 'pll_get_post_language' ) ) {
                $locale = self::locale( pll_get_post_language( $post_id, 'locale' ) );
            } else {
                $details = apply_filters( 'wpml_post_language_details', null, $post_id );
                $locale = self::locale( $details['locale'] ?? '' );
            }
            if ( $locale ) {
                return $locale;
            }
        }
        if ( function_exists( 'pll_current_language' ) ) {
            $locale = self::locale( pll_current_language( 'locale' ) );
        } elseif ( function_exists( 'trp_translate' ) ) {
            $locale = self::locale( $GLOBALS['TRP_LANGUAGE'] ?? '' );
        } else {
            $language = apply_filters( 'wpml_current_language', null );
            $locale = is_string( $language ) ? self::locale( self::language_map()[ $language ] ?? '' ) : '';
        }
        return $locale ?: self::locale( determine_locale() );
    }

    public static function save_registration_locale( $user_id, $locale ) {
        $locale = self::locale( $locale );
        if ( $locale && ! metadata_exists( 'user', $user_id, self::USER_META ) ) {
            add_user_meta( $user_id, self::USER_META, $locale, true );
        }
    }

    public static function recipient_locale( WP_User $user ) {
        $profile = self::locale( $user->locale );
        if ( function_exists( 'trp_get_user_language' ) && get_user_meta( $user->ID, 'trp_language', true ) ) {
            $trp_locale = self::locale( trp_get_user_language( $user->ID ) );
            if ( $trp_locale ) {
                return $trp_locale;
            }
        }
        $wpml_language = has_filter( 'wpml_current_language' ) ? get_user_meta( $user->ID, 'icl_admin_language', true ) : '';
        if ( is_string( $wpml_language ) && '' !== $wpml_language ) {
            $wpml_locale = self::locale( self::language_map()[ $wpml_language ] ?? '' );
            if ( $wpml_locale ) {
                return $wpml_locale;
            }
        }
        return $profile ?: self::locale( get_user_meta( $user->ID, self::USER_META, true ) );
    }

    public static function with_recipient( $to, $type, array $vars, $send ) {
        $locale = self::locale( $vars['email_locale'] ?? '' );
        $registration = in_array( $type, array( 'registration_otp', 'registration_link' ), true );
        $gtranslate = ( $registration || 'reset' === $type )
            && 'fr_FR' === ( $vars['gtranslate_fr_email'] ?? '' ) && self::uses_gtranslate();
        if ( $gtranslate ) {
            $locale = 'fr_FR';
        }
        if ( ! $registration && ! $locale && is_email( $to ) ) {
            $user = get_user_by( 'email', $to );
            if ( in_array( $type, array( 'email_change_confirm', 'email_change_completed' ), true ) && ! empty( $vars['user_id'] ) ) {
                $user = get_user_by( 'id', absint( $vars['user_id'] ) );
            }
            $locale = $user instanceof WP_User ? self::recipient_locale( $user ) : '';
        }
        if ( ! $locale ) {
            $locale = $registration || ( ! is_admin() || wp_doing_ajax() ) && ! wp_doing_cron()
                ? self::registration_locale()
                : ( self::locale( get_option( 'WPLANG' ) ) ?: 'en_US' );
        }
        $previous_locale = self::$delivery_locale;
        $previous_language = self::$delivery_language;
        $previous_gtranslate_type = self::$gtranslate_template_type;
        self::$delivery_locale = $locale;
        $language = array_search( $locale, self::language_map(), true );
        self::$delivery_language = is_string( $language ) ? $language : '';
        self::$gtranslate_template_type = $gtranslate ? $type : '';
        $switched = $locale && switch_to_locale( $locale );
        try {
            return $send();
        } finally {
            if ( $switched ) {
                restore_previous_locale();
            }
            self::$delivery_locale = $previous_locale;
            self::$delivery_language = $previous_language;
            self::$gtranslate_template_type = $previous_gtranslate_type;
        }
    }

    public static function register_templates() {
        $polylang = function_exists( 'pll_register_string' );
        $wpml = has_action( 'wpml_register_single_string' );
        if ( ( ! $polylang && ! $wpml ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        foreach ( HMDIA_Registration_Forms::choices() as $form_id => $label ) {
            $mail = HMDIA_Registration_Forms::record( $form_id )['emails'] ?? array();
            if ( empty( $mail['custom'] ) ) {
                continue;
            }
            foreach ( $mail['templates'] as $key => $text ) {
                $context = HMDIA_Registration_Form_Emails::context( $form_id ) . $key;
                if ( $polylang ) {
                    pll_register_string( $context, $text, self::DOMAIN, true );
                } else {
                    do_action( 'wpml_register_single_string', self::DOMAIN, $context, $text );
                }
            }
        }
        foreach ( HMDIA_Registration_Settings::defaults() as $key => $default ) {
            if ( 'email_footer' !== $key && ! preg_match( '/_(?:subject|body)$/D', $key ) ) {
                continue;
            }
            $text = HMDIA_Registration_Settings::get( $key );
            if ( ! is_string( $default ) || ! is_string( $text ) || '' === trim( $text ) ) {
                continue;
            }
            if ( $polylang ) {
                pll_register_string( $key, $text, self::DOMAIN, true );
            } else {
                do_action( 'wpml_register_single_string', self::DOMAIN, $key, $text );
            }
        }
    }

    public static function translate_template( $key, $text ) {
        if ( ! self::$delivery_locale ) {
            return $text;
        }
        if ( self::$delivery_language && function_exists( 'pll_translate_string' ) ) {
            return pll_translate_string( $text, self::$delivery_language );
        }
        if ( self::$delivery_language && has_filter( 'wpml_translate_single_string' ) ) {
            return apply_filters( 'wpml_translate_single_string', $text, self::DOMAIN, $key, self::$delivery_language );
        }
        if ( function_exists( 'trp_translate' ) ) {
            return trp_translate( $text, self::$delivery_locale, false );
        }
        return $text;
    }

    /** Supply French for stock GTranslate mail if WordPress has no translated template. */
    public static function gtranslate_default_template( $key, $text ) {
        $type = self::$gtranslate_template_type;
        if ( '' === $type || ( $type . '_subject' !== $key && $type . '_body' !== $key ) ) {
            return $text;
        }
        $templates = array(
            'registration_otp_subject'  => 'Vérifiez votre adresse e-mail pour {site_name}',
            'registration_otp_body'     => '<h2>Vérifiez votre adresse e-mail</h2><p>Bonjour {user_name},</p><p>Utilisez le code de vérification ci-dessous pour activer votre compte :</p><div class="sav-code">{code}</div><p>Ce code expire dans {expires_minutes} minutes.</p>',
            'registration_link_subject' => 'Vérifiez votre adresse e-mail avec un lien pour {site_name}',
            'registration_link_body'    => '<h2>Vérifiez votre adresse e-mail</h2><p>Bonjour {user_name},</p><p>Cliquez sur le bouton ci-dessous pour activer votre compte.</p><p><a class="sav-button" href="{verification_link}">Vérifier mon adresse e-mail</a></p><p>Si le bouton ne fonctionne pas, copiez et collez ce lien dans votre navigateur :</p><p><a href="{verification_link}">{verification_link}</a></p><p>Ce lien expire dans {expires_minutes} minutes et ne peut être utilisé qu’une seule fois.</p>',
            'reset_subject'             => 'Réinitialisez votre mot de passe pour {site_name}',
            'reset_body'                => '<h2>Réinitialisez votre mot de passe</h2><p>Bonjour {user_name},</p><p>Nous avons reçu une demande de réinitialisation de votre mot de passe.</p><p><a class="sav-button" href="{reset_url}">Réinitialiser mon mot de passe</a></p><p>Si vous n’avez pas fait cette demande, vous pouvez ignorer cet e-mail.</p>',
        );
        return $templates[ $key ] ?? $text;
    }

    /** Localize the page only. Keep the original verification/reset query bytes. */
    public static function localize_links( array $vars ) {
        if ( ! self::$delivery_language && ! class_exists( 'TRP_Translate_Press' ) ) {
            return $vars;
        }
        foreach ( array( 'login_url', 'reset_url', 'verification_link' ) as $key ) {
            $url = $vars[ $key ] ?? '';
            if ( is_string( $url ) && '' !== $url ) {
                $vars[ $key ] = self::localized_destination( $url );
            }
        }
        return $vars;
    }

    private static function localized_destination( $url ) {
        $source = wp_parse_url( $url );
        $site = wp_parse_url( home_url( '/' ) );
        if ( ! self::same_origin( $source, $site ) ) {
            return $url;
        }
        if ( self::$delivery_language ) {
            $post_id = self::configured_destination_page( $source );
            if ( ! $post_id ) {
                return $url;
            }
            $translation_id = function_exists( 'pll_get_post' )
                ? pll_get_post( $post_id, self::$delivery_language )
                : apply_filters( 'wpml_object_id', $post_id, 'page', false, self::$delivery_language );
            if ( ! $translation_id || (int) $translation_id === $post_id || 'publish' !== get_post_status( $translation_id ) ) {
                return $url;
            }
            $page = get_permalink( $translation_id );
        } else {
            if ( ! is_callable( array( 'TRP_Translate_Press', 'get_trp_instance' ) ) ) {
                return $url;
            }
            $converter = TRP_Translate_Press::get_trp_instance()->get_component( 'url_converter' );
            if ( ! is_object( $converter ) || ! is_callable( array( $converter, 'get_url_for_language' ) ) ) {
                return $url;
            }
            $page = $converter->get_url_for_language( self::$delivery_locale, explode( '#', $url, 2 )[0], '' );
        }
        if ( ! is_string( $page ) || ! self::same_origin( wp_parse_url( $page ), $source ) ) {
            return $url;
        }
        if ( self::$delivery_language && ! empty( $source['query'] ) ) {
            // The destination's permalink supplies its own page ID and language.
            $query = array_filter( explode( '&', $source['query'] ), static function ( $argument ) {
                $name = rawurldecode( explode( '=', $argument, 2 )[0] );
                return ! in_array( $name, array( 'page_id', 'p', 'lang' ), true );
            } );
            if ( $query ) {
                $page .= ( false === strpos( $page, '?' ) ? '?' : '&' ) . implode( '&', $query );
            }
        }
        return isset( $source['fragment'] ) ? $page . '#' . $source['fragment'] : $page;
    }

    /** AJAX and admin can be in a different language from the source permalink. */
    private static function configured_destination_page( array $source ) {
        wp_parse_str( $source['query'] ?? '', $source_query );
        foreach ( array( 'login', 'registration', 'password_reset', 'account' ) as $surface ) {
            $assigned = absint( HMDIA_Registration_Settings::get( $surface . '_page_id' ) );
            foreach ( HMDIA_Registration_Multilingual::linked_page_ids( $assigned ) as $page_id ) {
                $permalink = get_permalink( $page_id );
                $page = $permalink ? wp_parse_url( $permalink ) : false;
                if ( ! self::same_origin( $page, $source ) || untrailingslashit( $page['path'] ?? '/' ) !== untrailingslashit( $source['path'] ?? '/' ) ) {
                    continue;
                }
                wp_parse_str( $page['query'] ?? '', $page_query );
                if ( array_intersect_key( $source_query, $page_query ) === $page_query ) {
                    return $page_id;
                }
            }
        }
        return 0;
    }

    private static function same_origin( $left, $right ) {
        if ( ! is_array( $left ) || ! is_array( $right ) || empty( $left['host'] ) || empty( $right['host'] ) ) {
            return false;
        }
        $scheme = $left['scheme'] ?? '';
        return in_array( $scheme, array( 'http', 'https' ), true )
            && $scheme === ( $right['scheme'] ?? '' )
            && 0 === strcasecmp( $left['host'], $right['host'] )
            && ( $left['port'] ?? null ) === ( $right['port'] ?? null )
            && ! isset( $left['user'] ) && ! isset( $left['pass'] );
    }
}
