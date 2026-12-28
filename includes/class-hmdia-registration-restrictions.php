<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Registration policy for public HMDIA sign-ups. */
final class HMDIA_Registration_Restrictions {
    private const KEY = 'registration_restrictions';

    /** Compare locally so no address is sent to a third party. */
    private const DISPOSABLE_DOMAINS = array(
        '10minutemail.com', '10minutemail.net', '10minutemail.org', '20minutemail.com',
        'dispostable.com', 'emailondeck.com', 'fakeinbox.com', 'getairmail.com',
        'getnada.com', 'grr.la', 'guerrillamail.biz', 'guerrillamail.com',
        'guerrillamail.de', 'guerrillamail.info', 'guerrillamail.net', 'guerrillamail.org',
        'guerrillamailblock.com', 'maildrop.cc', 'mailinator.com', 'mailnesia.com',
        'mintemail.com', 'mohmal.com', 'sharklasers.com', 'spam4.me',
        'temp-mail.io', 'temp-mail.org', 'tempmail.com', 'tempmail.net',
        'tempr.email', 'throwawaymail.com', 'trashmail.com', 'trashmail.net',
        'yopmail.com', 'yopmail.fr', 'yopmail.net',
    );

    public static function defaults() {
        return array(
            'paused'           => 0,
            'pause_message'    => '',
            'blocked_emails'   => '',
            'blocked_domains'  => '',
            'allowed_domains'  => '',
            'block_disposable' => 0,
            'message'          => '',
        );
    }

    private static function settings() {
        $saved = HMDIA_Registration_Settings::get( self::KEY );
        return array_replace( self::defaults(), is_array( $saved ) ? $saved : array() );
    }

    private static function lists() {
        return array(
            'blocked_emails'  => __( 'Blocked email addresses', 'hmdia-login-registration' ),
            'blocked_domains' => __( 'Blocked email domains', 'hmdia-login-registration' ),
            'allowed_domains' => __( 'Allowed email domains', 'hmdia-login-registration' ),
        );
    }

    private static function default_message( $key ) {
        return 'pause_message' === $key
            ? __( 'Registration is temporarily unavailable. Please try again later.', 'hmdia-login-registration' )
            : __( 'This email address cannot be used for registration.', 'hmdia-login-registration' );
    }

    /** Merge only submitted controls so saving a different panel preserves the policy. */
    public static function sanitize( $in, $current ) {
        $saved = isset( $current[ self::KEY ] ) && is_array( $current[ self::KEY ] ) ? $current[ self::KEY ] : array();
        $values = array_replace( self::defaults(), array_intersect_key( $saved, self::defaults() ) );
        if ( ! array_key_exists( self::KEY, $in ) ) {
            return array( self::KEY => $values );
        }

        $changes = $in[ self::KEY ];
        if ( ! is_array( $changes ) || array_diff_key( $changes, $values ) ) {
            return new WP_Error( 'hmdia_registration_restrictions', __( 'Invalid registration restriction settings.', 'hmdia-login-registration' ) );
        }
        $lists = self::lists();
        foreach ( $changes as $key => $value ) {
            if ( 'paused' === $key || 'block_disposable' === $key ) {
                if ( ! in_array( $value, array( '0', '1', 0, 1, false, true ), true ) ) {
                    return new WP_Error( 'hmdia_registration_toggle', __( 'Invalid registration switch value.', 'hmdia-login-registration' ) );
                }
                $values[ $key ] = (int) $value;
                continue;
            }
            if ( ! is_string( $value ) ) {
                return new WP_Error( 'hmdia_registration_text', __( 'Registration settings must contain plain text.', 'hmdia-login-registration' ) );
            }
            if ( ! isset( $lists[ $key ] ) ) {
                $values[ $key ] = sanitize_text_field( $value );
                continue;
            }
            $entries = array();
            foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $i => $line ) {
                $entry = strtolower( trim( $line ) );
                if ( '' === $entry ) {
                    continue;
                }
                $valid = 'blocked_emails' === $key ? is_email( $entry ) : self::valid_domain( $entry );
                if ( ! $valid ) {
                    return new WP_Error(
                        'hmdia_registration_list',
                        /* translators: 1: Name of the registration list, 2: line number. */
                        sprintf( __( 'Check the entry in %1$s on line %2$d.', 'hmdia-login-registration' ), $lists[ $key ], $i + 1 )
                    );
                }
                $entries[ $entry ] = true;
            }
            $values[ $key ] = implode( "\n", array_keys( $entries ) );
        }
        return array( self::KEY => $values );
    }

    private static function valid_domain( $domain ) {
        return strlen( $domain ) <= 253 && false !== strpos( $domain, '.' ) &&
            preg_match( '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+\z/', $domain );
    }

    public static function paused() {
        return ! empty( self::settings()['paused'] );
    }

    public static function pause_message() {
        $message = self::settings()['pause_message'];
        return '' === $message ? self::default_message( 'pause_message' ) : $message;
    }

    /** Match blocked domains on DNS label boundaries, including their subdomains. */
    private static function domain_blocked( $domain, $settings ) {
        $blocked = explode( "\n", $settings['blocked_domains'] );
        if ( $settings['block_disposable'] ) {
            $blocked = array_merge( $blocked, self::DISPOSABLE_DOMAINS );
        }
        while ( false !== ( $dot = strpos( $domain, '.' ) ) ) {
            if ( in_array( $domain, $blocked, true ) ) {
                return true;
            }
            $domain = substr( $domain, $dot + 1 );
        }
        return false;
    }

    public static function validate( $email ) {
        $settings = self::settings();
        if ( $settings['paused'] ) {
            return new WP_Error( 'hmdia_registration_paused', self::pause_message() );
        }
        if ( '' === $email || ( ! $settings['block_disposable'] && '' === $settings['blocked_emails'] && '' === $settings['blocked_domains'] && '' === $settings['allowed_domains'] ) ) {
            return true;
        }

        $email  = is_string( $email ) ? strtolower( trim( $email ) ) : '';
        $domain = substr( $email, strrpos( $email, '@' ) + 1 );
        if ( ! is_email( $email )
            || in_array( $email, explode( "\n", $settings['blocked_emails'] ), true )
            || ( '' !== $settings['allowed_domains'] && ! in_array( $domain, explode( "\n", $settings['allowed_domains'] ), true ) )
            || self::domain_blocked( $domain, $settings )
        ) {
            $message = '' === $settings['message'] ? self::default_message( 'message' ) : $settings['message'];
            return new WP_Error( 'hmdia_registration_restricted', $message );
        }
        return true;
    }

    private static function toggle( $key, $label, $settings, $help = '' ) {
        ?>
        <input type="hidden" name="sav[registration_restrictions][<?php echo esc_attr( $key ); ?>]" value="0">
        <label class="sav-toggle-row">
            <span>
                <span class="sav-option-label-line"><strong><?php echo esc_html( $label ); ?></strong></span>
                <?php if ( '' !== $help ) : ?><small><?php echo esc_html( $help ); ?></small><?php endif; ?>
            </span>
            <span class="sav-switch"><input type="checkbox" name="sav[registration_restrictions][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $settings[ $key ], 1 ); ?>><i></i></span>
        </label>
        <?php
    }

    private static function message_field( $key, $label, $settings ) {
        ?>
        <label class="sav-field sav-field-full">
            <span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span></span>
            <input type="text" name="sav[registration_restrictions][<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>" placeholder="<?php echo esc_attr( self::default_message( $key ) ); ?>">
        </label>
        <?php
    }

    public static function render_pause() {
        $settings = self::settings();
        ?>
        <div class="sav-registration-pause sav-grid compact">
            <?php
            self::toggle( 'paused', __( 'Pause new registrations', 'hmdia-login-registration' ), $settings );
            self::message_field( 'pause_message', __( 'Pause message', 'hmdia-login-registration' ), $settings );
            ?>
        </div>
        <?php if ( ! HMDIA_Registration_Forms::editor_id() && ! empty( HMDIA_Registration_Forms::record( 0 )['paused'] ) ) : ?>
            <label class="sav-toggle-row">
                <span><?php esc_html_e( 'Clear the existing pause on the default registration form when saving', 'hmdia-login-registration' ); ?></span>
                <span class="sav-switch"><input type="checkbox" name="sav[registration_editor][resume_default]" value="1"><i></i></span>
            </label>
        <?php endif; ?>
        <?php
    }

    public static function render_admin() {
        $settings = self::settings();
        ?>
        <div class="sav-general-block">
            <div class="sav-settings-fold">
                <h3 class="sav-auth-fold-heading">
                    <button type="button" class="sav-auth-fold-trigger" aria-expanded="false" aria-controls="hmdia-registration-restrictions"><?php esc_html_e( 'Registration Restrictions', 'hmdia-login-registration' ); ?></button>
                    <span class="sav-auth-fold-summary" data-format="<?php esc_attr_e( 'All HMDIA registration forms', 'hmdia-login-registration' ); ?>"></span>
                    <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
                </h3>
                <div id="hmdia-registration-restrictions" class="sav-auth-fold-body" hidden>
                    <div class="sav-registration-access-card">
                        <span class="sav-help" id="hmdia-registration-list-help"><?php esc_html_e( 'Enter one item per line. Blocked domains include subdomains. If you list allowed domains, only exact matches can register. Blocked entries take priority.', 'hmdia-login-registration' ); ?></span>
                        <div class="sav-grid three compact sav-control-grid">
                            <?php foreach ( self::lists() as $key => $label ) : ?>
                                <label class="sav-field">
                                    <span class="sav-option-label-line"><span><?php echo esc_html( $label ); ?></span></span>
                                    <textarea name="sav[registration_restrictions][<?php echo esc_attr( $key ); ?>]" rows="5" dir="ltr" spellcheck="false" autocapitalize="off" aria-describedby="hmdia-registration-list-help" placeholder="<?php echo esc_attr( 'blocked_emails' === $key ? 'name@example.com' : 'example.com' ); ?>"><?php echo esc_textarea( $settings[ $key ] ); ?></textarea>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php
                        self::toggle( 'block_disposable', __( 'Block disposable emails', 'hmdia-login-registration' ), $settings, __( 'Checks the domain against a built-in list of temporary email services.', 'hmdia-login-registration' ) );
                        self::message_field( 'message', __( 'Error message', 'hmdia-login-registration' ), $settings );
                        ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}
