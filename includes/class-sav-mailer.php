<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/class-sav-email-language.php';

class HMDIA_Registration_Mailer {
    const CONTACT_TABLE_VARIABLES = '.hmdia_contact_table_variables';

    private static $booted = false;

    public static function bootstrap() {
        if ( self::$booted ) {
            return;
        }
        self::$booted = true;
        add_action( 'admin_init', array( 'HMDIA_Registration_Email_Language', 'register_templates' ), 30 );
        add_filter( 'wp_password_change_notification_email', array( __CLASS__, 'format_password_changed_admin_email' ), 10, 3 );
        add_action( 'after_password_reset', array( __CLASS__, 'maybe_disable_password_changed_admin_email' ), 9, 0 );
    }

    /** Skip only the native administrator notification for this reset. */
    public static function maybe_disable_password_changed_admin_email() {
        if ( self::template_is_active( 'password_changed_admin' ) || ! remove_action( 'after_password_reset', 'wp_password_change_notification' ) ) {
            return;
        }

        // Restore WordPress's callback for a subsequent reset in the same request.
        $restore = static function () use ( &$restore ) {
            remove_action( 'after_password_reset', $restore, 11 );
            add_action( 'after_password_reset', 'wp_password_change_notification' );
        };
        add_action( 'after_password_reset', $restore, 11, 0 );
    }

    /**
     * Format the native completed-reset notice without sending a second email.
     * WordPress keeps the recipient, locale and administrator self-notice check.
     */
    public static function format_password_changed_admin_email( $email, $user, $blogname = '' ) {
        if ( ! is_array( $email ) || ! $user instanceof WP_User ) {
            return $email;
        }

        return HMDIA_Registration_Email_Language::with_recipient( $email['to'] ?? '', 'password_changed_admin', array(), static function () use ( $email, $user, $blogname ) {
            return self::format_password_changed_admin_email_in_language( $email, $user, $blogname );
        } );
    }

    private static function format_password_changed_admin_email_in_language( $email, $user, $blogname ) {
        $type    = 'password_changed_admin';
        $subject = self::template_text( $type . '_subject' );
        $body    = self::template_text( $type . '_body' );
        if ( ! $subject || ! $body ) {
            return $email;
        }

        $to   = isset( $email['to'] ) ? $email['to'] : '';
        $vars = wp_parse_args( self::user_vars( $user ), array(
            'site_name'  => $blogname ? (string) $blogname : wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
            'site_url'   => home_url( '/' ),
            'review_url' => add_query_arg( array( 'page' => 'hmdia-registration-settings' ), admin_url( 'admin.php' ) ) . '#users',
            'year'       => wp_date( 'Y' ),
        ) );

        $subject = self::replace_vars( $subject, $vars );
        $body    = self::replace_vars( $body, $vars, true );
        $subject = sanitize_text_field( (string) apply_filters( 'hmdia_email_subject', $subject, $type, $to, $vars ) );
        $body    = (string) apply_filters( 'hmdia_email_body', $body, $type, $to, $vars );
        $html    = self::wrap( $subject, $body, $vars );
        $html    = (string) apply_filters( 'hmdia_email_html', $html, $type, $to, $vars );

        $headers = isset( $email['headers'] ) ? $email['headers'] : array();
        $headers = is_array( $headers ) ? $headers : preg_split( '/\r\n|\r|\n/', (string) $headers );
        $from_name  = HMDIA_Registration_Settings::get( 'email_from_name' );
        $from_email = HMDIA_Registration_Settings::get( 'email_from_email' );
        $use_sender = $from_name && is_email( $from_email );
        $headers = array_values( array_filter( $headers, static function ( $header ) use ( $use_sender ) {
            return is_string( $header ) && '' !== trim( $header )
                && ! preg_match( '/^\s*Content-Type\s*:/i', $header )
                && ( ! $use_sender || ! preg_match( '/^\s*From\s*:/i', $header ) );
        } ) );
        $headers[] = 'Content-Type: text/html; charset=UTF-8';
        if ( $use_sender ) {
            $headers[] = 'From: ' . sanitize_text_field( $from_name ) . ' <' . sanitize_email( $from_email ) . '>';
        }
        $headers = (array) apply_filters( 'hmdia_email_headers', $headers, $type, $to, $vars );

        // The native sender calls sprintf() on this value after the filter.
        $email['subject'] = str_replace( '%', '%%', $subject );
        $email['message'] = $html;
        $email['headers'] = $headers;
        return $email;
    }

    private static function template_is_active( $type, $user_id = 0 ) {
        if ( in_array( $type, array( 'approval_pending_user', 'approval_user', 'approval_rejected_user', 'approval_admin' ), true ) ) {
            if ( $user_id && metadata_exists( 'user', $user_id, HMDIA_Registration_Forms::meta_key( 'form_id' ) ) ) {
                return ! HMDIA_Registration_Registration_Access::recovery_mode() && '' !== HMDIA_Registration_Registration_Access::status( $user_id );
            }
            return $user_id ? 'admin_approval' === HMDIA_Registration_Registration_Access::mode() : HMDIA_Registration_Forms::uses_approval();
        }

        if ( in_array( $type, array( 'login', 'admin_login', 'security_alert', 'temporary_access' ), true ) && ( ! class_exists( 'HMDIA_Registration_Features' ) || ! HMDIA_Registration_Features::available( 'advanced-email' ) ) ) {
            return false;
        }

        $map = array(
            'registration_otp'   => 'email_registration_otp_active',
            'registration_link'  => 'email_registration_link_active',
            'registration'       => 'email_registration_active',
            'otp'                => 'email_otp_active',
            'login_link'         => 'email_login_link_active',
            'login'              => 'email_login_active',
            'reset'              => 'email_reset_active',
            'email_change_confirm'   => 'email_change_confirm_active',
            'email_change_requested' => 'email_change_requested_active',
            'email_change_completed' => 'email_change_completed_active',
            'password_changed'       => 'email_password_changed_active',
            'password_changed_admin' => 'email_password_changed_admin_active',
            'account_deleted_user'   => 'email_account_deleted_user_active',
            'admin_registration' => 'email_admin_registration_active',
            'account_deleted_admin'  => 'email_account_deleted_admin_active',
            'admin_login'        => 'email_admin_login_active',
            'security_alert'     => 'security_alert_enabled',
        );

        if ( ! isset( $map[ $type ] ) ) {
            return true;
        }

        return (bool) HMDIA_Registration_Settings::get( $map[ $type ] );
    }

    private static function registration_email_fields_supported( $type ) {
        $types = array( 'registration', 'admin_registration', 'approval_admin', 'approval_pending_user', 'approval_user', 'approval_rejected_user' );
        return in_array( $type, $types, true ) && class_exists( 'HMDIA_Registration_Registration_Fields' );
    }

    public static function registration_field_labels( $type ) {
        return self::registration_email_fields_supported( $type )
            ? HMDIA_Registration_Registration_Fields::email_field_labels( HMDIA_Registration_Registration_Fields::email_fields() )
            : array();
    }

    private static function registration_field_variables( $type, $user_id = 0, $preview = false ) {
        return self::registration_email_fields_supported( $type )
            ? HMDIA_Registration_Registration_Fields::email_field_variables( HMDIA_Registration_Registration_Fields::email_fields( $preview ? 0 : $user_id ), $user_id, $preview )
            : array();
    }

    public static function can_send_password_reset( $recipient ) {
        return self::template_is_active( 'reset' ) && is_email( $recipient )
            && HMDIA_Registration_Settings::get( 'reset_subject' ) && HMDIA_Registration_Settings::get( 'reset_body' );
    }

    /** Localize built-in email copy at render time, preserving the saved template. */
    private static function template_text( $key ) {
        return self::translate_template_text( $key, HMDIA_Registration_Settings::get( $key ) );
    }

    private static function translate_template_text( $key, $text, $context = '' ) {
        static $defaults;
        if ( ! is_string( $text ) || '' === $text ) {
            return $text;
        }
        $translation = HMDIA_Registration_Email_Language::translate_template( $context . $key, $text );
        if ( $translation !== $text && self::preserves_template_variables( $text, $translation ) ) {
            return $translation;
        }
        if ( null === $defaults ) {
            $defaults = HMDIA_Registration_Settings::defaults();
        }
        $default = $defaults[ $key ] ?? null;
        if ( ! is_string( $default ) ) {
            return $text;
        }
        if ( 'login_link_body' === $key ) {
            return self::translate_login_link_body( $text, $default );
        }
        if ( $default === $text ) {
            $translated = HMDIA_Registration_Multilingual::stock_text( $text );
            if ( $translated !== $text && self::preserves_template_variables( $text, $translated ) ) {
                return $translated;
            }
        }

        $translated = HMDIA_Registration_Email_Language::gtranslate_default_template( $key, $default );
        if ( $translated === $default ) {
            return $text;
        }
        if ( $text !== $default ) {
            // Older saved stock bodies use blank lines instead of paragraph tags.
            $legacy = str_replace( array( '<p>', '</p>' ), ' ', $default );
            if ( '_body' !== substr( $key, -5 ) || preg_replace( '/\s+/', ' ', trim( $text ) ) !== preg_replace( '/\s+/', ' ', trim( $legacy ) ) ) {
                return $text;
            }
        }
        return self::preserves_template_variables( $text, $translated ) ? $translated : $text;
    }

    private static function translate_login_link_body( $text, $default ) {
        $original = HMDIA_Registration_Settings::LOGIN_LINK_BODY;
        if ( $original === $text || $default === $text || wp_kses_post( $default ) === $text ) {
            // Preserve the gettext ID for the stock body used before the hint became editable.
            $translation = HMDIA_Registration_Multilingual::stock_text( $original );
            if ( $original !== $translation && self::preserves_template_variables( $original, $translation ) ) {
                $text = str_replace( $original, $translation, $text );
            }
        }
        $tip = __( 'For one-click sign-in, open this link in the same browser you used to request it.', 'hmdia-login-registration' );
        return str_replace( '>' . HMDIA_Registration_Settings::LOGIN_LINK_BROWSER_HINT . '<', '>' . esc_html( $tip ) . '<', $text );
    }

    /** Keep verification codes and links available even if a translation is incomplete. */
    private static function preserves_template_variables( $original, $translation ) {
        if ( ! is_string( $translation ) || '' === trim( $translation ) ) {
            return false;
        }
        preg_match_all( '/\{[a-z0-9_]+\}/i', $original, $original_variables );
        preg_match_all( '/\{[a-z0-9_]+\}/i', $translation, $translated_variables );
        return ! array_diff( $original_variables[0], $translated_variables[0] )
            && ! array_diff( $translated_variables[0], $original_variables[0] )
            && self::template_variable_attributes( $original ) === self::template_variable_attributes( $translation );
    }

    private static function template_variable_attributes( $html ) {
        $attributes = array();
        $markup = new WP_HTML_Tag_Processor( $html );
        while ( $markup->next_tag() ) {
            foreach ( (array) $markup->get_attribute_names_with_prefix( '' ) as $attribute ) {
                $value = $markup->get_attribute( $attribute );
                if ( is_string( $value ) && preg_match( '/\{[a-z0-9_]+\}/i', $value ) ) {
                    $attributes[] = $markup->get_tag() . ' ' . $attribute . '=' . $value;
                }
            }
        }
        sort( $attributes, SORT_STRING );
        return $attributes;
    }

    public static function send( $to, $type, $vars = array() ) {
        if ( ! self::template_is_active( $type, absint( $vars['user_id'] ?? 0 ) ) ) {
            return false;
        }
        $vars = wp_parse_args( $vars );
        $scope = $vars;
        unset( $vars['email_locale'], $vars['gtranslate_fr_email'] );
        return HMDIA_Registration_Email_Language::with_recipient( $to, $type, $scope, static function () use ( $to, $type, $vars ) {
            return self::send_in_language( $to, $type, $vars );
        } );
    }

    private static function send_in_language( $to, $type, $vars ) {
        $subject_key = $type . '_subject';
        $body_key    = $type . '_body';
        $templates   = HMDIA_Registration_Form_Emails::overrides( $type, $vars );
        $context = $templates['_context'] ?? '';
        unset( $vars['_registration_email_form'] );
        $subject = isset( $templates[ $subject_key ] ) ? self::translate_template_text( $subject_key, $templates[ $subject_key ], $context ) : self::template_text( $subject_key );
        $body    = isset( $templates[ $body_key ] ) ? self::translate_template_text( $body_key, $templates[ $body_key ], $context ) : self::template_text( $body_key );

        if ( ! $subject || ! $body || ! is_email( $to ) ) {
            return false;
        }

        $vars = wp_parse_args(
            $vars,
            array(
                'site_name'         => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
                'site_url'          => home_url( '/' ),
                'user_name'         => '',
                'email'             => $to,
                'old_email'         => '',
                'new_email'         => '',
                'first_name'        => '',
                'last_name'         => '',
                'phone'             => '',
                'registration_fields' => '',
                'registration_method' => __( 'Not recorded', 'hmdia-login-registration' ),
                'signin_method'       => __( 'Not recorded', 'hmdia-login-registration' ),
                'user_id'           => '',
                'roles'             => '',
                'deleted_by'        => '',
                'code'              => '',
                'verification_link' => '',
                'expires_minutes'   => HMDIA_Registration_Settings::get( 'otp_expiry' ),
                'login_url'         => HMDIA_Registration_Settings::auth_page_url( 'login' ) ? HMDIA_Registration_Settings::auth_page_url( 'login' ) : wp_login_url(),
                'review_url'        => add_query_arg( array( 'page' => 'hmdia-registration-settings' ), admin_url( 'admin.php' ) ) . '#users',
                'reset_url'         => '',
                'access_link'       => '',
                'expires_at'        => '',
                'usage_limit'       => '',
                'ip'                => self::client_ip(),
                'time'              => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
                'year'              => wp_date( 'Y' ),
                'attempts'          => 0,
                'login_attempts'    => 0,
                'registration_attempts' => 0,
                'period_minutes'    => 0,
                'window_started'    => '',
            )
        );

        $vars = HMDIA_Registration_Email_Language::localize_links( $vars );
        $body = self::append_template_details( $body, $type );
        $template_vars = $vars + self::registration_field_variables( $type, absint( $vars['user_id'] ) );
        $subject = self::replace_vars( $subject, $template_vars );
        $body    = self::replace_vars( $body, $template_vars, true );
        $subject = sanitize_text_field( (string) apply_filters( 'hmdia_email_subject', $subject, $type, $to, $vars ) );
        $body    = (string) apply_filters( 'hmdia_email_body', $body, $type, $to, $vars );
        $html    = self::wrap( $subject, $body, $vars );
        $html    = (string) apply_filters( 'hmdia_email_html', $html, $type, $to, $vars );

        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        $from_name  = HMDIA_Registration_Settings::get( 'email_from_name' );
        $from_email = HMDIA_Registration_Settings::get( 'email_from_email' );
        if ( $from_name && is_email( $from_email ) ) {
            $headers[] = 'From: ' . sanitize_text_field( $from_name ) . ' <' . sanitize_email( $from_email ) . '>';
        }

        $headers = (array) apply_filters( 'hmdia_email_headers', $headers, $type, $to, $vars );
        $sent = wp_mail( sanitize_email( $to ), $subject, $html, $headers );
        do_action( 'hmdia_email_sent', $sent, $type, sanitize_email( $to ), $vars );
        return $sent;
    }

    /**
     * Use the HMDIA reset design for this administrator-requested notification.
     * WordPress still creates the key and runs its reset vetoes and mail hooks.
     */
    public static function send_admin_password_reset( WP_User $user ) {
        if ( HMDIA_Registration_Settings::get( 'passwordless_enabled' ) ) {
            return new WP_Error( 'hmdia_reset_passwordless', __( 'Password reset is unavailable while passwordless authentication is enabled.', 'hmdia-login-registration' ) );
        }
        if ( ! self::template_is_active( 'reset' ) ) {
            return new WP_Error( 'hmdia_reset_email_disabled', __( 'Enable the password reset email in HMDIA Emails before sending it.', 'hmdia-login-registration' ) );
        }
        if ( ! self::can_send_password_reset( $user->user_email ) ) {
            return new WP_Error( 'hmdia_reset_email_incomplete', __( 'Check the user email address and HMDIA password reset email template.', 'hmdia-login-registration' ) );
        }

        $pages = HMDIA_Registration_Settings::hmdia_auth_redirect_page_status();
        $page = isset( $pages['password_reset'] ) ? $pages['password_reset'] : array();
        $base = HMDIA_Registration_Settings::auth_page_url( 'password_reset' );
        $host = $base ? wp_parse_url( $base, PHP_URL_HOST ) : '';
        $home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        if ( empty( $page['published'] ) || empty( $page['has_shortcode'] ) || ! $base || ! is_string( $host ) || ! is_string( $home_host )
            || 0 !== strcasecmp( $host, $home_host ) || ! in_array( wp_parse_url( $base, PHP_URL_SCHEME ), array( 'http', 'https' ), true )
            || wp_parse_url( $base, PHP_URL_USER ) || wp_parse_url( $base, PHP_URL_PASS ) ) {
            return new WP_Error( 'hmdia_reset_page_unavailable', __( 'Assign a published HMDIA password reset page in General → Page Setup before sending this email.', 'hmdia-login-registration' ) );
        }
        $base = explode( '#', $base, 2 )[0];
        $base = remove_query_arg( array( 'hmdia_registration_reset', 'sav_reset', 'key', 'login', 'action', 'wp_lang', 'hmdia_registration_reset_invalid', 'sav_reset_invalid' ), $base );
        $prepared = false;
        $vars = array();
        global $wp_current_filter;
        $filter_depth = is_array( $wp_current_filter ) ? count( $wp_current_filter ) : 0;
        // Nested reset requests made by another hook keep their own notification
        // and cannot mark this outer request as sent.
        $is_current_reset = static function () use ( $filter_depth ) {
            global $wp_current_filter;
            return is_array( $wp_current_filter ) && count( $wp_current_filter ) === $filter_depth + 1;
        };
        $target_guard = static function ( $candidate, $errors ) use ( $user, $is_current_reset ) {
            if ( ! $is_current_reset() ) { return $candidate; }
            if ( ! ( $candidate instanceof WP_User ) || (int) $candidate->ID !== (int) $user->ID ) {
                if ( $errors instanceof WP_Error ) {
                    $errors->add( 'hmdia_reset_target', __( 'Password reset was blocked for this account.', 'hmdia-login-registration' ) );
                }
                return false;
            }
            return $candidate;
        };
        $notification = static function ( $email, $key, $login, $target ) use ( $user, $base, $is_current_reset, &$prepared, &$vars ) {
            if ( ! $is_current_reset() ) { return $email; }
            if ( ! ( $target instanceof WP_User ) || (int) $target->ID !== (int) $user->ID || ! is_string( $key ) || '' === $key ) {
                return $email;
            }
            $reset_url = add_query_arg( array( 'key' => $key, 'login' => rawurlencode( $target->user_login ), 'hmdia_registration_reset' => '1' ), $base );
            $vars = self::user_vars( $target, array( 'reset_url' => $reset_url ) );
            $prepared = true;
            return HMDIA_Registration_Email_Language::with_recipient( $target->user_email, 'reset', $vars, static function () use ( $target, &$vars ) {
                return self::admin_reset_notification( $target->user_email, $vars );
            } );
        };
        add_filter( 'lostpassword_user_data', $target_guard, PHP_INT_MAX, 2 );
        add_filter( 'retrieve_password_notification_email', $notification, PHP_INT_MAX, 4 );
        try {
            // An email lookup avoids confusing a username containing @ with another account's email.
            $result = retrieve_password( $user->user_email );
        } finally {
            remove_filter( 'lostpassword_user_data', $target_guard, PHP_INT_MAX );
            remove_filter( 'retrieve_password_notification_email', $notification, PHP_INT_MAX );
        }
        if ( is_wp_error( $result ) ) {
            if ( $prepared ) { do_action( 'hmdia_email_sent', false, 'reset', sanitize_email( $user->user_email ), $vars ); }
            return $result;
        }
        if ( ! $prepared ) {
            return new WP_Error( 'hmdia_reset_not_sent', __( 'The password reset email was blocked by this site’s email or security settings.', 'hmdia-login-registration' ) );
        }
        do_action( 'hmdia_email_sent', true, 'reset', sanitize_email( $user->user_email ), $vars );
        return true;
    }

    /** Format only the scoped administrator reset; ordinary mail flows keep send(). */
    private static function admin_reset_notification( $to, &$vars ) {
        $vars = wp_parse_args( $vars, array(
            'site_name' => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
            'site_url' => home_url( '/' ), 'user_name' => '', 'email' => $to,
            'old_email' => '', 'new_email' => '', 'first_name' => '', 'last_name' => '', 'phone' => '',
            'registration_fields' => '', 'user_id' => '', 'roles' => '', 'deleted_by' => '', 'code' => '',
            'verification_link' => '', 'expires_minutes' => HMDIA_Registration_Settings::get( 'otp_expiry' ),
            'login_url' => HMDIA_Registration_Settings::auth_page_url( 'login' ) ? HMDIA_Registration_Settings::auth_page_url( 'login' ) : wp_login_url(),
            'review_url' => add_query_arg( array( 'page' => 'hmdia-registration-settings' ), admin_url( 'admin.php' ) ) . '#users',
            'reset_url' => '', 'access_link' => '', 'expires_at' => '', 'usage_limit' => '',
            'ip' => self::client_ip(), 'time' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
            'year' => wp_date( 'Y' ), 'attempts' => 0, 'login_attempts' => 0, 'registration_attempts' => 0,
            'period_minutes' => 0, 'window_started' => '',
        ) );
        $vars = HMDIA_Registration_Email_Language::localize_links( $vars );
        $subject = self::replace_vars( self::template_text( 'reset_subject' ), $vars );
        $body = self::replace_vars( self::template_text( 'reset_body' ), $vars, true );
        $subject = sanitize_text_field( (string) apply_filters( 'hmdia_email_subject', $subject, 'reset', $to, $vars ) );
        $body = (string) apply_filters( 'hmdia_email_body', $body, 'reset', $to, $vars );
        $html = self::wrap( $subject, $body, $vars );
        $html = (string) apply_filters( 'hmdia_email_html', $html, 'reset', $to, $vars );
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        $from_name = HMDIA_Registration_Settings::get( 'email_from_name' );
        $from_email = HMDIA_Registration_Settings::get( 'email_from_email' );
        if ( $from_name && is_email( $from_email ) ) {
            $headers[] = 'From: ' . sanitize_text_field( $from_name ) . ' <' . sanitize_email( $from_email ) . '>';
        }
        $headers = (array) apply_filters( 'hmdia_email_headers', $headers, 'reset', $to, $vars );
        return array( 'to' => sanitize_email( $to ), 'subject' => $subject, 'message' => $html, 'headers' => $headers );
    }

    /** Email two-factor uses the existing custom sender and its delivery contract. */
    public static function send_two_factor_code( $to, array $vars ) {
        return HMDIA_Registration_Email_Language::with_recipient( $to, 'otp', $vars, static function () use ( $to, $vars ) {
            return self::send_custom( $to, self::template_text( 'otp_subject' ), self::template_text( 'otp_body' ), $vars );
        } );
    }

    public static function send_custom( $to, $subject, $body, $vars = array(), $overrides = array() ) {
        $to = sanitize_email( $to );
        if ( ! is_email( $to ) || '' === trim( (string) $subject ) || '' === trim( wp_strip_all_tags( (string) $body ) ) ) {
            return false;
        }

        $vars = wp_parse_args(
            $vars,
            array(
                'site_name'         => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
                'site_url'          => home_url( '/' ),
                'user_name'         => 'Test User',
                'email'             => $to,
                'old_email'         => '',
                'new_email'         => '',
                'first_name'        => '',
                'last_name'         => '',
                'phone'             => '',
                'registration_fields' => '',
                'registration_method' => __( 'Not recorded', 'hmdia-login-registration' ),
                'signin_method'       => __( 'Not recorded', 'hmdia-login-registration' ),
                'user_id'           => '',
                'roles'             => '',
                'deleted_by'        => '',
                'code'              => '',
                'verification_link' => '',
                'expires_minutes'   => HMDIA_Registration_Settings::get( 'otp_expiry' ),
                'login_url'         => HMDIA_Registration_Settings::auth_page_url( 'login' ) ? HMDIA_Registration_Settings::auth_page_url( 'login' ) : wp_login_url(),
                'review_url'        => add_query_arg( array( 'page' => 'hmdia-registration-settings' ), admin_url( 'admin.php' ) ) . '#users',
                'reset_url'         => '',
                'access_link'       => '',
                'expires_at'        => '',
                'usage_limit'       => '',
                'ip'                => self::client_ip(),
                'time'              => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
                'year'              => wp_date( 'Y' ),
            )
        );

        $subject = self::replace_vars( sanitize_text_field( $subject ), $vars );
        $body    = self::replace_vars( wp_kses_post( $body ), $vars, true );
        $html    = self::wrap( $subject, $body, $vars, $overrides );

        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        $from_name = array_key_exists( 'email_from_name', $overrides ) ? sanitize_text_field( $overrides['email_from_name'] ) : HMDIA_Registration_Settings::get( 'email_from_name' );
        $from_email = array_key_exists( 'email_from_email', $overrides ) ? sanitize_email( $overrides['email_from_email'] ) : HMDIA_Registration_Settings::get( 'email_from_email' );
        if ( $from_name && is_email( $from_email ) ) {
            $headers[] = 'From: ' . $from_name . ' <' . $from_email . '>';
        }

        return wp_mail( $to, $subject, $html, $headers );
    }

    public static function render_preview( $subject, $body, $vars = array(), $overrides = array(), $type = '' ) {
        if ( in_array( $type, array( 'contact_form_admin', 'contact_form_user' ), true ) ) {
            return self::render_contact( $subject, $body, $vars, $overrides );
        }
        $vars = wp_parse_args(
            $vars,
            array(
                'site_name'         => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
                'site_url'          => home_url( '/' ),
                'user_name'         => 'Alex Morgan',
                'email'             => 'alex@example.com',
                'old_email'         => 'alex@example.com',
                'new_email'         => 'alex.new@example.com',
                'first_name'        => 'Alex',
                'last_name'         => 'Morgan',
                'phone'             => '+1 555 010 2026',
                'registration_method' => self::authentication_method_label( 'password' ),
                'signin_method'       => self::authentication_method_label( 'google' ),
                'registration_fields' => HMDIA_Registration_Registration_Fields::registration_email_rows_html( array(
                    array( 'label' => __( 'Country', 'hmdia-login-registration' ), 'html' => __( 'Canada', 'hmdia-login-registration' ) ),
                ) ),
                'user_id'           => '42',
                'roles'             => 'Subscriber',
                'deleted_by'        => 'Site Administrator',
                'code'              => '482913',
                'verification_link' => home_url( '/login/?hmdia_registration_login_verify=1&hmdia_registration_token=sample-secure-token' ),
                'expires_minutes'   => HMDIA_Registration_Settings::get( 'otp_expiry' ),
                'login_url'         => HMDIA_Registration_Settings::auth_page_url( 'login' ) ? HMDIA_Registration_Settings::auth_page_url( 'login' ) : wp_login_url(),
                'review_url'        => add_query_arg( array( 'page' => 'hmdia-registration-settings' ), admin_url( 'admin.php' ) ) . '#users',
                'reset_url'         => home_url( '/' ),
                'access_link'       => home_url( '/?sav_temp_access=sample-secure-temporary-token' ),
                'expires_at'        => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), time() + HOUR_IN_SECONDS ),
                'usage_limit'       => __( 'The link can be used once.', 'hmdia-login-registration' ),
                'ip'                => '203.0.113.42',
                'time'              => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
                'year'              => wp_date( 'Y' ),
                'attempts'          => 18,
                'login_attempts'    => 12,
                'registration_attempts' => 6,
                'period_minutes'    => 10,
                'window_started'    => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), time() - ( 10 * MINUTE_IN_SECONDS ) ),
            )
        );

        $body = self::append_template_details( $body, $type );
        $template_vars = $vars + self::registration_field_variables( $type, 0, true );
        $subject = self::replace_vars( $subject, $template_vars );
        $body    = self::replace_vars( $body, $template_vars, true );

        return array(
            'subject' => $subject,
            'html'    => self::wrap( $subject, $body, $vars, $overrides ),
        );
    }

    /** Render the contact template once, without substituting sample data into a live message. */
    public static function render_contact( $subject, $body, $vars, $overrides = array() ) {
        $table_variables = $vars[ self::CONTACT_TABLE_VARIABLES ] ?? array();
        $subject = self::replace_vars( $subject, $vars );
        $body = self::replace_vars( $body, $vars, true, true, is_array( $table_variables ) ? $table_variables : array() );
        return array( 'subject' => $subject, 'html' => self::wrap( $subject, $body, $vars, $overrides ) );
    }

    public static function send_user_registration( WP_User $user ) {
        if ( is_email( $user->user_email ) ) {
            self::send( $user->user_email, 'registration', self::user_vars( $user ) );
        }
    }

    /** Send only the optional account email requested in Add new user. */
    public static function send_admin_created_user( WP_User $user ) {
        $type = 'registration';
        if ( ! self::template_is_active( $type ) ) {
            return new WP_Error( 'hmdia_created_email_disabled', __( 'Enable the Welcome email in HMDIA Emails before sending it.', 'hmdia-login-registration' ) );
        }
        if ( ! is_email( $user->user_email ) || ! HMDIA_Registration_Settings::get( 'registration_subject' ) || ! HMDIA_Registration_Settings::get( 'registration_body' ) ) {
            return new WP_Error( 'hmdia_created_email_incomplete', __( 'Check the user email address and the Welcome email subject and message in HMDIA Emails.', 'hmdia-login-registration' ) );
        }
        if ( ! apply_filters( 'wp_send_new_user_notification_to_user', true, $user ) ) {
            return new WP_Error( 'hmdia_created_email_blocked', __( 'Account emails are blocked by this site’s notification rules.', 'hmdia-login-registration' ) );
        }

        $passwordless = (bool) HMDIA_Registration_Settings::get( 'passwordless_enabled' );
        $base = '';
        if ( ! $passwordless ) {
            $pages = HMDIA_Registration_Settings::hmdia_auth_redirect_page_status();
            $page = isset( $pages['password_reset'] ) ? $pages['password_reset'] : array();
            $base = HMDIA_Registration_Settings::auth_page_url( 'password_reset' );
            $host = $base ? wp_parse_url( $base, PHP_URL_HOST ) : '';
            $home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
            if ( empty( $page['published'] ) || empty( $page['has_shortcode'] ) || ! $base || ! is_string( $host ) || ! is_string( $home_host )
                || 0 !== strcasecmp( $host, $home_host ) || ! in_array( wp_parse_url( $base, PHP_URL_SCHEME ), array( 'http', 'https' ), true )
                || wp_parse_url( $base, PHP_URL_USER ) || wp_parse_url( $base, PHP_URL_PASS ) ) {
                return new WP_Error( 'hmdia_created_email_reset_page', __( 'Assign a published HMDIA password reset page in General → Page Setup before sending this email.', 'hmdia-login-registration' ) );
            }
            $base = explode( '#', $base, 2 )[0];
            $base = remove_query_arg( array( 'hmdia_registration_reset', 'sav_reset', 'key', 'login', 'action', 'wp_lang', 'hmdia_registration_reset_invalid', 'sav_reset_invalid' ), $base );
        }

        return HMDIA_Registration_Email_Language::with_recipient( $user->user_email, $type, array(), static function () use ( $user, $type, $passwordless, $base ) {
            $vars = self::user_vars( $user, array(
                'site_name' => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
                'site_url' => home_url( '/' ),
                'year' => wp_date( 'Y' ),
                'account_username' => $user->user_login,
            ) );
            $body = self::template_text( 'registration_body' );
            $body .= '<p><strong>' . esc_html__( 'Username:', 'hmdia-login-registration' ) . '</strong> {account_username}</p>';
            if ( ! $passwordless ) {
                $key = get_password_reset_key( $user );
                if ( is_wp_error( $key ) || ! is_string( $key ) || '' === $key ) {
                    return new WP_Error( 'hmdia_created_email_setup_blocked', __( 'A password setup link could not be created under this site’s password reset rules.', 'hmdia-login-registration' ) );
                }
                $vars['reset_url'] = add_query_arg( array( 'key' => $key, 'login' => rawurlencode( $user->user_login ), 'hmdia_registration_reset' => '1' ), $base );
                $body .= '<p><a class="sav-button" href="{reset_url}">' . esc_html__( 'Set your password', 'hmdia-login-registration' ) . '</a></p>';
            }
            $to = sanitize_email( $user->user_email );
            $vars = HMDIA_Registration_Email_Language::localize_links( $vars );
            $template_vars = $vars + self::registration_field_variables( $type, $user->ID );
            $subject = self::replace_vars( self::template_text( 'registration_subject' ), $template_vars );
            $body = self::replace_vars( $body, $template_vars, true );
            $subject = sanitize_text_field( (string) apply_filters( 'hmdia_email_subject', $subject, $type, $to, $vars ) );
            $body = (string) apply_filters( 'hmdia_email_body', $body, $type, $to, $vars );
            $html = self::wrap( $subject, $body, $vars );
            $html = (string) apply_filters( 'hmdia_email_html', $html, $type, $to, $vars );
            $headers = array( 'Content-Type: text/html; charset=UTF-8' );
            $from_name = HMDIA_Registration_Settings::get( 'email_from_name' );
            $from_email = HMDIA_Registration_Settings::get( 'email_from_email' );
            if ( $from_name && is_email( $from_email ) ) {
                $headers[] = 'From: ' . sanitize_text_field( $from_name ) . ' <' . sanitize_email( $from_email ) . '>';
            }
            $headers = (array) apply_filters( 'hmdia_email_headers', $headers, $type, $to, $vars );
            $email = apply_filters( 'wp_new_user_notification_email', array( 'to' => $to, 'subject' => $subject, 'message' => $html, 'headers' => $headers ), $user, $vars['site_name'] );
            if ( ! is_array( $email ) || ! isset( $email['to'], $email['subject'], $email['message'], $email['headers'] )
                || ! is_string( $email['to'] ) || ! is_email( $email['to'] ) || ! is_string( $email['subject'] ) || '' === trim( $email['subject'] )
                || ! is_string( $email['message'] ) || '' === trim( $email['message'] ) || ( ! is_array( $email['headers'] ) && ! is_string( $email['headers'] ) ) ) {
                return new WP_Error( 'hmdia_created_email_invalid', __( 'The account email was blocked by this site’s email settings.', 'hmdia-login-registration' ) );
            }
            $sent = wp_mail( $email['to'], $email['subject'], $email['message'], $email['headers'] );
            // A registration status hook does not need the private setup link.
            unset( $vars['reset_url'] );
            do_action( 'hmdia_email_sent', $sent, $type, $to, $vars );
            return true === $sent;
        } );
    }

    public static function notify_admin_registration( WP_User $user, $method = '' ) {
        $to = HMDIA_Registration_Settings::get( 'admin_notify_email' );
        if ( is_email( $to ) ) {
            $vars = self::user_vars( $user, array( 'registration_method' => self::authentication_method_label( $method ) ) );
            $vars['registration_fields'] = class_exists( 'HMDIA_Registration_Registration_Fields' )
                ? HMDIA_Registration_Registration_Fields::registration_fields_email_html( $user->ID )
                : '';
            self::send( $to, 'admin_registration', $vars );
        }
    }

    /** Display labels use only the completed flow's server-owned method. */
    public static function authentication_method_label( $method ) {
        $labels = array(
            'password' => __( 'Email & password', 'hmdia-login-registration' ),
            'email_code' => __( 'Email OTP', 'hmdia-login-registration' ),
            'magic_link' => __( 'Magic Link', 'hmdia-login-registration' ),
            'sms_code' => __( 'SMS OTP', 'hmdia-login-registration' ),
            'google' => __( 'Google', 'hmdia-login-registration' ),
            'passkey' => __( 'Passkey', 'hmdia-login-registration' ),
            'temporary_access' => __( 'Temporary login link', 'hmdia-login-registration' ),
            'two-factor' => __( 'Two-factor authentication', 'hmdia-login-registration' ),
            'password_email_code' => __( 'Email & password + Email OTP verification', 'hmdia-login-registration' ),
            'password_magic_link' => __( 'Email & password + Magic Link verification', 'hmdia-login-registration' ),
            'password_sms_code' => __( 'Email & password + SMS OTP verification', 'hmdia-login-registration' ),
        );
        return is_string( $method ) && isset( $labels[ $method ] ) ? $labels[ $method ] : __( 'Not recorded', 'hmdia-login-registration' );
    }

    /** Add notification details to the rendered template. */
    private static function append_template_details( $body, $type ) {
        $variables = array( 'admin_registration' => 'registration_method', 'admin_login' => 'signin_method' );
        if ( ! isset( $variables[ $type ] ) ) { return $body; }
        $variable = '{' . $variables[ $type ] . '}';
        if ( false === strpos( $body, $variable ) ) {
            $label = 'admin_registration' === $type
                ? __( 'Registration method:', 'hmdia-login-registration' )
                : __( 'Sign-in method:', 'hmdia-login-registration' );
            $body .= '<p><strong>' . esc_html( $label ) . '</strong> ' . $variable . '</p>';
        }
        return $body;
    }

    /**
     * Send the administrator-designed security alert when authentication traffic
     * from one remote IP exceeds the configured threshold.
     */

    public static function user_vars( WP_User $user, $extra = array() ) {
        $name       = $user->display_name ? $user->display_name : $user->user_login;
        $first_name = (string) get_user_meta( $user->ID, 'first_name', true );
        $last_name  = (string) get_user_meta( $user->ID, 'last_name', true );
        $phone      = (string) get_user_meta( $user->ID, 'hmdia_registration_phone', true );
        $roles = array();
        if ( ! empty( $user->roles ) ) {
            $wp_roles = wp_roles();
            foreach ( (array) $user->roles as $role_key ) {
                $role_key = sanitize_key( $role_key );
                $roles[] = isset( $wp_roles->roles[ $role_key ]['name'] ) ? translate_user_role( $wp_roles->roles[ $role_key ]['name'] ) : ucwords( str_replace( '_', ' ', $role_key ) );
            }
        }
        return wp_parse_args(
            $extra,
            array(
                'user_name'  => $name,
                'email'      => $user->user_email,
                'first_name' => $first_name,
                'last_name'  => $last_name,
                'phone'      => $phone,
                'user_id'    => $user->ID,
                'roles'      => implode( ', ', $roles ),
                'deleted_by' => '',
                'login_url'  => HMDIA_Registration_Settings::auth_page_url( 'login' ) ? HMDIA_Registration_Settings::auth_page_url( 'login' ) : wp_login_url(),
                'ip'         => self::client_ip(),
                'time'       => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
            )
        );
    }

    /**
     * Build email-template variables for a registration that has not created a
     * WordPress user yet. Keeping pending registrations outside wp_users avoids
     * reserving an email address before the owner proves control of it.
     */
    public static function pending_vars( $pending, $extra = array() ) {
        $pending = is_array( $pending ) ? $pending : array();
        if ( isset( $pending['registration_form_id'] ) && empty( $pending['woo_native'] ) && empty( $pending['woo_customer'] ) ) {
            $extra['_registration_email_form'] = (int) $pending['registration_form_id'];
        }
        $email = isset( $pending['email'] ) ? sanitize_email( $pending['email'] ) : '';
        $first_name = isset( $pending['first_name'] ) ? sanitize_text_field( $pending['first_name'] ) : '';
        $last_name  = isset( $pending['last_name'] ) ? sanitize_text_field( $pending['last_name'] ) : '';
        $phone      = isset( $pending['phone'] ) ? sanitize_text_field( $pending['phone'] ) : '';
        $username   = isset( $pending['username'] ) ? sanitize_user( $pending['username'], true ) : '';
        $name       = trim( $first_name . ' ' . $last_name );
        if ( '' === $name ) {
            $name = $username;
        }
        if ( '' === $name && is_email( $email ) ) {
            $parts = explode( '@', $email, 2 );
            $name = $parts[0];
        }

        return wp_parse_args(
            $extra,
            array(
                'user_name'  => $name,
                'email'      => $email,
                'email_locale' => $pending['email_locale'] ?? '',
                'gtranslate_fr_email' => $pending['gtranslate_fr_email'] ?? '',
                'first_name' => $first_name,
                'last_name'  => $last_name,
                'phone'      => $phone,
                'login_url'  => HMDIA_Registration_Settings::auth_page_url( 'login' ) ? HMDIA_Registration_Settings::auth_page_url( 'login' ) : wp_login_url(),
                'ip'         => self::client_ip(),
                'time'       => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
            )
        );
    }

    private static function replace_vars( $text, $vars, $html = false, $contact = false, $table_variables = array() ) {
        $replacements = array();
        $table_replacements = array();
        $html_keys = array( 'registration_fields', 'all_fields' );
        foreach ( $vars as $key => $value ) {
            if ( ! is_scalar( $value ) ) {
                continue;
            }
            $value = (string) $value;
            if ( $html ) {
                if ( in_array( $key, $html_keys, true ) ) {
                    $value = wp_kses_post( $value );
                } elseif ( 'site_url' === $key || ( ! $contact && 0 !== strpos( (string) $key, 'registration_field_' ) && preg_match( '/(?:_url|_link)$/', (string) $key ) ) ) {
                    $value = esc_url( $value );
                } else {
                    $value = esc_html( $value );
                }
            }
            $token = '{' . $key . '}';
            $replacements[ $token ] = $value;
            if ( is_string( $table_variables[ $key ] ?? null ) ) {
                $table_replacements[ $token ] = wp_kses_post( $table_variables[ $key ] );
            }
        }
        if ( $table_replacements ) {
            // Keep HTML attributes and comments scalar, including quoted attributes containing a greater-than sign.
            $parts = preg_split( '/(<!--.*?-->|<(?:[^<>"\']++|"[^"]*"|\'[^\']*\')*>)/s', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE );
            if ( is_array( $parts ) ) {
                $body_replacements = $table_replacements + $replacements;
                foreach ( $parts as $index => $part ) {
                    $parts[ $index ] = strtr( $part, $index % 2 ? $replacements : $body_replacements );
                }
                return wp_kses_post( implode( '', $parts ) );
            }
        }
        // Replace simultaneously so placeholder-looking user text stays literal.
        $text = strtr( (string) $text, $replacements );
        return $html ? wp_kses_post( $text ) : sanitize_text_field( $text );
    }

    /** Keep alpha in CSS values that also survive WordPress inline-style filtering. */
    private static function email_color( $value, $fallback ) {
        $color = HMDIA_Registration_Security::sanitize_design_color( $value ) ?: $fallback;
        if ( 9 === strlen( $color ) ) {
            $alpha = strtolower( substr( $color, -2 ) );
            if ( '00' === $alpha ) {
                return 'transparent';
            }
            if ( 'ff' === $alpha ) {
                return substr( $color, 0, 7 );
            }
        }
        return $color;
    }

    /** One inline shadow around the visible email sections, shared by delivery and the designer. */
    private static function email_stack_style( $get, $width, $first, $last ) {
        $color   = HMDIA_Registration_Security::sanitize_design_color( $get( 'email_preview_shadow_color' ) ) ?: '#0f172a';
        $hex     = HMDIA_Registration_Security::design_color_with_opacity( $color, 1 );
        $opacity = min( 100, max( 0, (int) $get( 'email_preview_shadow_opacity' ) ) ) / 100;
        $shadow  = sprintf(
            '%dpx %dpx %dpx rgba(%d,%d,%d,%.4F)',
            min( 80, max( -80, (int) $get( 'email_preview_shadow_x' ) ) ),
            min( 80, max( -80, (int) $get( 'email_preview_shadow_y' ) ) ),
            min( 100, max( 0, (int) $get( 'email_preview_shadow_blur' ) ) ),
            hexdec( substr( $hex, 1, 2 ) ),
            hexdec( substr( $hex, 3, 2 ) ),
            hexdec( substr( $hex, 5, 2 ) ),
            $opacity * hexdec( substr( $hex, 7, 2 ) ) / 255
        );
        return sprintf(
            'width:100%%;max-width:%dpx;margin:0 auto;border-radius:%dpx %dpx %dpx %dpx;box-shadow:%s;',
            $width,
            $first['radius_top_left'],
            $first['radius_top_right'],
            $last['radius_bottom_right'],
            $last['radius_bottom_left'],
            $shadow
        );
    }

    private static function wrap( $subject, $body, $vars, $overrides = array() ) {
        $get = static function ( $key ) use ( $overrides ) {
            return array_key_exists( $key, $overrides ) ? $overrides[ $key ] : HMDIA_Registration_Settings::get( $key );
        };

        $page_bg        = self::email_color( $get( 'email_background' ), '#f4f6fb' );
        $button_bg      = self::email_color( $get( 'email_button_background' ), '#4f46e5' );
        $button_text    = self::email_color( $get( 'email_button_text' ), '#ffffff' );
        $code_bg        = self::email_color( $get( 'email_code_background' ), '#f4f6fb' );
        $code_text      = self::email_color( $get( 'email_code_text' ), '#4f46e5' );
        $logo_enabled  = ! empty( $get( 'email_logo_enabled' ) );
        $footer_enabled = ! empty( $get( 'email_footer_enabled' ) );
        $card_width = min( 900, max( 320, absint( $get( 'email_card_width' ) ) ) );
        $gap        = min( 80, absint( $get( 'email_card_gap' ) ) );
        $button_padding = array(
            min( 80, absint( $get( 'email_button_padding_top' ) ) ),
            min( 80, absint( $get( 'email_button_padding_right' ) ) ),
            min( 80, absint( $get( 'email_button_padding_bottom' ) ) ),
            min( 80, absint( $get( 'email_button_padding_left' ) ) ),
        );
        $button_radius = array(
            min( 30, absint( $get( 'email_button_radius_top_left' ) ) ),
            min( 30, absint( $get( 'email_button_radius_top_right' ) ) ),
            min( 30, absint( $get( 'email_button_radius_bottom_right' ) ) ),
            min( 30, absint( $get( 'email_button_radius_bottom_left' ) ) ),
        );
        $code_padding = array(
            min( 80, absint( $get( 'email_code_padding_top' ) ) ),
            min( 80, absint( $get( 'email_code_padding_right' ) ) ),
            min( 80, absint( $get( 'email_code_padding_bottom' ) ) ),
            min( 80, absint( $get( 'email_code_padding_left' ) ) ),
        );
        $code_radius = array(
            min( 30, absint( $get( 'email_code_radius_top_left' ) ) ),
            min( 30, absint( $get( 'email_code_radius_top_right' ) ) ),
            min( 30, absint( $get( 'email_code_radius_bottom_right' ) ) ),
            min( 30, absint( $get( 'email_code_radius_bottom_left' ) ) ),
        );
        $logo       = esc_url( $get( 'email_logo' ) );
        $logo_width = min( 400, max( 20, absint( $get( 'email_logo_width' ) ) ) );
        $logo_align = self::alignment( $get( 'email_logo_align' ) );
        $footer     = self::replace_vars( (string) self::translate_template_text( 'email_footer', $get( 'email_footer' ) ), $vars, true );

        $logo_card    = self::card_settings( 'email_logo_card', $get );
        $content_card = self::card_settings( 'email_content_card', $get );
        $footer_card  = self::card_settings( 'email_footer_card', $get );
        $logo_card['width'] = $card_width;
        $content_card['width'] = $card_width;
        $footer_card['width'] = $card_width;

        $stack_style = '';
        if ( $get( 'email_preview_shadow' ) ) {
            $stack_style = self::email_stack_style(
                $get,
                $card_width,
                $logo_enabled ? $logo_card : $content_card,
                $footer_enabled ? $footer_card : $content_card
            );
            // Avoid stacking legacy per-section effects under the shared shadow.
            $logo_card['shadow']    = false;
            $content_card['shadow'] = false;
            $footer_card['shadow']  = false;
        }

        $logo_content = $logo
            ? '<img src="' . esc_url( $logo ) . '" alt="" style="display:inline-block;width:' . esc_attr( $logo_width ) . 'px;max-width:100%;height:auto;border:0">'
            : '<strong style="font-size:20px;line-height:1.3">' . esc_html( $vars['site_name'] ) . '</strong>';

        $logo_style    = self::card_style( $logo_card, $logo_enabled ? $gap : 0, $logo_align );
        $content_style = self::card_style( $content_card, $footer_enabled ? $gap : 0, $content_card['align'] );
        $footer_style  = self::card_style( $footer_card, 0, $footer_card['align'] );

        $logo_html = $logo_enabled
            ? '<div class="sav-email-card sav-logo-card" style="' . esc_attr( $logo_style ) . '">' . $logo_content . '</div>'
            : '';
        $button_style = 'display:inline-block;background:' . $button_bg . ';color:' . $button_text . '!important;text-decoration:none;padding:' . implode( 'px ', $button_padding ) . 'px;border-radius:' . implode( 'px ', $button_radius ) . 'px;font-weight:700;max-width:100%;box-sizing:border-box';
        $code_style = 'font-size:34px;letter-spacing:8px;font-weight:800;background:' . $code_bg . ';padding:' . implode( 'px ', $code_padding ) . 'px;border-radius:' . implode( 'px ', $code_radius ) . 'px;text-align:center;color:' . $code_text . ';margin:20px 0;overflow-wrap:anywhere;box-sizing:border-box;max-width:100%';
        $body_html = self::inline_message_styles( wp_kses_post( wpautop( $body ) ), $button_style, $code_style, false, $button_bg );
        $footer_html = $footer_enabled
            ? '<div class="sav-email-card sav-footer-card" style="' . esc_attr( $footer_style ) . '">' . self::inline_message_styles( wp_kses_post( wpautop( $footer ) ), $button_style, $code_style, true ) . '</div>'
            : '';
        // Apply a translucent page color only once, on the wrapper that email clients retain.
        $body_bg = 9 === strlen( $page_bg ) ? 'transparent' : $page_bg;
        $page_style = 'margin:0;padding:0;width:100%;background:' . $body_bg . ';font-family:Arial,Helvetica,sans-serif';
        $container_style = 'box-sizing:border-box;width:100%;padding:20px 10px;background:' . $page_bg;

        return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="' . esc_attr( $page_style ) . '">' .
            '<div class="sav-email" style="' . esc_attr( $container_style ) . '">' .
                ( $stack_style ? '<div class="sav-email-stack" style="' . esc_attr( $stack_style ) . '">' : '' ) .
                $logo_html .
                '<div class="sav-email-card sav-content-card" style="' . esc_attr( $content_style ) . '">' . $body_html . '</div>' .
                $footer_html .
                ( $stack_style ? '</div>' : '' ) .
            '</div></body></html>';
    }

    /** Apply the fixed email design to sanitized markup without a stylesheet tag. */
    private static function inline_message_styles( $html, $button_style, $code_style, $footer = false, $contact_label_color = '' ) {
        $processor = new WP_HTML_Tag_Processor( $html );
        while ( $processor->next_tag() ) {
            $tag = $processor->get_tag();
            $style = '';
            if ( in_array( $tag, array( 'H1', 'H2', 'H3' ), true ) ) {
                $style = 'color:inherit;margin-top:0;';
            } elseif ( 'P' === $tag ) {
                $style = $footer ? 'margin:0;line-height:1.55;font-size:inherit;font-weight:inherit;' : 'font-size:inherit;font-weight:inherit;line-height:1.65;';
            } elseif ( 'A' === $tag ) {
                $style = 'word-break:break-word;';
            }
            $class = $processor->get_attribute( 'class' );
            $classes = is_string( $class ) ? preg_split( '/\s+/', trim( $class ) ) : array();
            if ( 'DIV' === $tag && in_array( 'hmdia-contact-email-label', $classes, true ) && '' !== $contact_label_color ) {
                $processor->set_attribute( 'style', 'display:block;margin:0 0 4px;font-weight:700;color:' . $contact_label_color );
            }
            if ( in_array( 'sav-button', $classes, true ) ) {
                $style .= $button_style . ';';
            }
            if ( in_array( 'sav-code', $classes, true ) ) {
                $style .= $code_style . ';';
            }
            if ( '' !== $style ) {
                $existing = $processor->get_attribute( 'style' );
                // Keep the administrator's allowed inline formatting after the defaults.
                $processor->set_attribute( 'style', safecss_filter_attr( $style . ( is_string( $existing ) ? $existing : '' ) ) );
            }
            // Restore only fixed contact-layout rules omitted by WordPress' CSS allowlist.
            $contact_style = '';
            if ( ( 'DIV' === $tag && in_array( 'hmdia-contact-email-body', $classes, true ) ) || ( 'TD' === $tag && in_array( 'hmdia-contact-email-field', $classes, true ) ) ) {
                $contact_style = 'overflow-wrap:anywhere;word-wrap:break-word;word-break:break-word;';
            } elseif ( 'TABLE' === $tag && in_array( 'hmdia-contact-email-fields', $classes, true ) ) {
                $contact_style = 'table-layout:fixed;';
            }
            if ( '' !== $contact_style ) {
                $existing = $processor->get_attribute( 'style' );
                $processor->set_attribute( 'style', ( is_string( $existing ) ? rtrim( $existing, ';' ) . ';' : '' ) . $contact_style );
            }
        }
        return $processor->get_updated_html();
    }

    private static function card_settings( $prefix, $get ) {
        $legacy_border = $get( $prefix . '_border_width' );
        $border_widths = array();
        foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
            $width = $get( $prefix . '_border_' . $side . '_width' );
            $border_widths[] = min( 10, absint( null === $width || '' === $width ? $legacy_border : $width ) );
        }

        return array(
            'padding_top'         => min( 80, absint( $get( $prefix . '_padding_top' ) ) ),
            'padding_right'       => min( 80, absint( $get( $prefix . '_padding_right' ) ) ),
            'padding_bottom'      => min( 80, absint( $get( $prefix . '_padding_bottom' ) ) ),
            'padding_left'        => min( 80, absint( $get( $prefix . '_padding_left' ) ) ),
            'background'          => self::email_color( $get( $prefix . '_background' ), '#ffffff' ),
            'text'                => self::email_color( $get( $prefix . '_text' ), '#1f2937' ),
            'shadow'              => ! empty( $get( $prefix . '_shadow' ) ),
            'border_widths'       => $border_widths,
            'border_color'        => self::email_color( $get( $prefix . '_border_color' ), '#dbe4ff' ),
            'radius_top_left'     => min( 60, absint( $get( $prefix . '_radius_top_left' ) ) ),
            'radius_top_right'    => min( 60, absint( $get( $prefix . '_radius_top_right' ) ) ),
            'radius_bottom_right' => min( 60, absint( $get( $prefix . '_radius_bottom_right' ) ) ),
            'radius_bottom_left'  => min( 60, absint( $get( $prefix . '_radius_bottom_left' ) ) ),
            'align'               => self::alignment( $get( $prefix . '_align' ) ),
            'font_size'           => in_array( $prefix, array( 'email_content_card', 'email_footer_card' ), true ) ? min( 48, max( 8, absint( $get( $prefix . '_font_size' ) ) ) ) : 0,
            'font_weight'         => in_array( $prefix, array( 'email_content_card', 'email_footer_card' ), true ) ? min( 900, max( 100, absint( $get( $prefix . '_font_weight' ) ) ) ) : 0,
        );
    }

    private static function card_style( $card, $bottom_gap, $align ) {
        $shadow = $card['shadow'] ? '0 10px 35px rgba(0,0,0,.07)' : 'none';
        $padding = absint( $card['padding_top'] ) . 'px ' . absint( $card['padding_right'] ) . 'px ' . absint( $card['padding_bottom'] ) . 'px ' . absint( $card['padding_left'] ) . 'px';
        $radius  = absint( $card['radius_top_left'] ) . 'px ' . absint( $card['radius_top_right'] ) . 'px ' . absint( $card['radius_bottom_right'] ) . 'px ' . absint( $card['radius_bottom_left'] ) . 'px';
        $border  = 'border:' . $card['border_widths'][0] . 'px solid ' . $card['border_color'] . ';';
        if ( count( array_unique( $card['border_widths'] ) ) > 1 ) {
            $border .= 'border-width:' . implode( 'px ', $card['border_widths'] ) . 'px;';
        }
        $typography = '';
        if ( ! empty( $card['font_size'] ) ) {
            $typography .= 'font-size:' . absint( $card['font_size'] ) . 'px;';
        }
        if ( ! empty( $card['font_weight'] ) ) {
            $typography .= 'font-weight:' . absint( $card['font_weight'] ) . ';';
        }
        return 'box-sizing:border-box;width:100%;max-width:' . absint( $card['width'] ) . 'px;margin:0 auto ' . absint( $bottom_gap ) . 'px;background:' . $card['background'] . ';color:' . $card['text'] . ';padding:' . $padding . ';' . $border . 'border-radius:' . $radius . ';box-shadow:' . $shadow . ';text-align:' . self::alignment( $align ) . ';' . $typography;
    }

    private static function alignment( $value ) {
        return in_array( $value, array( 'left', 'center', 'right' ), true ) ? $value : 'left';
    }

    public static function client_ip() {
        return class_exists( 'HMDIA_Registration_Security' ) ? HMDIA_Registration_Security::client_ip() : 'Unknown';
    }
}
