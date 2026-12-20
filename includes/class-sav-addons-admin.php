<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Read-only add-on catalog for the HMDIA settings dashboard.
 *
 * This class contains presentation/link logic only. It does not alter login,
 * registration, passwordless, authentication, or security runtime behavior.
 */
final class HMDIA_Registration_Addons_Admin {
    const PURCHASE_URL = 'https://hmdia.com/wp-login-registration/?utm_source=hmdia_login_registration&utm_medium=plugin&utm_campaign=login_registration&utm_content=product_page';
    const PRICING_URL = 'https://hmdia.com/wp-login-registration/pricing/?utm_source=hmdia_login_registration&utm_medium=plugin&utm_campaign=login_registration&utm_content=pricing_page';

    public static function purchase_url() {
        return self::PURCHASE_URL;
    }

    /** Recognize either package while sites move to the new add-on slugs. */
    private static function account_addon( $packages ) {
        $details = array( 'file' => array_values( $packages ) );
        foreach ( array_keys( $packages ) as $class ) {
            if ( ! class_exists( $class, false ) ) {
                continue;
            }
            $details['loaded']             = true;
            $details['active']             = $class::active();
            $details['dependencies_ready'] = $class::dependencies_ready();
            $details['settings']           = $class::settings_url();
            break;
        }
        return $details;
    }

    public static function render() {
        $addons = array(
            array(
                'name'        => __( 'Traffic & IP Security', 'hmdia-login-registration' ),
                'details'     => 'https://hmdia.com/wp-login-registration/traffic-and-ip-security/',
                'description' => __( 'See how visitors use your site with traffic analytics. Review sign-ins, site activity, and security events from your WordPress dashboard. Check audit logs to investigate unexpected changes, and set IP rules to allow trusted addresses or block known sources of unwanted traffic.', 'hmdia-login-registration' ),
                'icon'        => 'dashicons-shield',
                'file'        => 'hmdia-security-visitor-logs-pro/hmdia-security-visitor-logs-pro.php',
                'active'      => function_exists( 'hmdia_vsl_entitled' ) && hmdia_vsl_entitled(),
                'loaded'      => defined( 'HMDIA_VSL_VERSION' ),
                'settings'    => admin_url( 'admin.php?page=hmdia-security' ),
            ),
            array(
                'name'        => __( 'Post Submission', 'hmdia-login-registration' ),
                'details'     => 'https://hmdia.com/wp-login-registration/user-post-submission/',
                'description' => __( 'Let signed-in users create posts and edit their own submissions directly from the front end of your WordPress site. You choose which post types are available, including custom post types. Users can find and manage their submissions from the HMDIA Account page.', 'hmdia-login-registration' ),
                'icon'        => 'dashicons-feedback',
                // Keep the historical directory/file for update compatibility.
                'file'        => 'hmdia-frontend-content/hmdia-frontend-content.php',
                'active'      => function_exists( 'hmdia_frontend_content_entitled' ) && hmdia_frontend_content_entitled(),
                'loaded'      => ( defined( 'HMDIA_POST_SUBMISSION_VERSION' ) || defined( 'HFC_VERSION' ) ),
                'settings'    => HMDIA_Registration_Form_Builder_Admin::post_submission_url() ?: admin_url( 'admin.php?page=hmdia-frontend-content' ),
            ),
            array(
                'name'               => __( 'WooCommerce Checkout Fields & Verification', 'hmdia-login-registration' ),
                'details'            => 'https://hmdia.com/wp-login-registration/woocommerce-checkout/',
                'description'        => __( 'Customize which fields appear at WooCommerce checkout and which details customers must provide. Use one-time codes sent by email or SMS to verify the contact information shoppers enter. You can require email verification, phone verification, or both before customers can place an order.', 'hmdia-login-registration' ),
                'icon'               => 'dashicons-cart',
                'file'               => 'hmdia-woocommerce-verification/hmdia-woocommerce-verification.php',
                'active'             => is_callable( array( 'HMDIA\\WooCommerceVerification\\Plugin', 'active' ) ) && \HMDIA\WooCommerceVerification\Plugin::active(),
                'loaded'             => defined( 'HMDIA_WCV_VERSION' ),
                'dependencies_ready' => is_callable( array( 'HMDIA\\WooCommerceVerification\\Plugin', 'dependencies_ready' ) ) && \HMDIA\WooCommerceVerification\Plugin::dependencies_ready(),
                'settings'           => admin_url( 'admin.php?page=hmdia-registration-settings&general_section=woocommerce#general' ),
            ),
            array(
                'name'               => __( 'WooCommerce Registration, Login & My Account Customizer', 'hmdia-login-registration' ),
                'details'            => 'https://hmdia.com/wp-login-registration/woocommerce-addon/',
                'description'        => __( 'Apply your HMDIA Account design to WooCommerce My Account so customers can view orders, access downloads, update addresses, and manage saved payment methods where supported. You can also use HMDIA login and registration forms there, with registration controlled by your WooCommerce My Account setting.', 'hmdia-login-registration' ),
                'icon'               => 'dashicons-admin-users',
            ) + self::account_addon( array(
                'HMDIA\\WooCommerceCustomerAccounts\\Plugin' => 'hmdia-customer-accounts-for-woocommerce/hmdia-customer-accounts-for-woocommerce.php',
                'HMDIA\\WooCommerceRegistrationLoginAccountCustomizer\\Plugin' => 'woocommerce-registration-login-my-account-customizer/woocommerce-registration-login-my-account-customizer.php',
            ) ),
            array(
                'name'               => __( 'FluentCart Login & Customer Portal Customizer', 'hmdia-login-registration' ),
                'details'            => 'https://hmdia.com/wp-login-registration/fluentcart-addon/',
                'description'        => __( 'Use your HMDIA Account design on the FluentCart customer portal. Customers can see their purchase history, downloads, and store profile, along with subscriptions, licenses, and reviews when available. You can customize the store navigation and optionally use the HMDIA login form.', 'hmdia-login-registration' ),
                'icon'               => 'dashicons-admin-users',
            ) + self::account_addon( array(
                'HMDIA\\FluentCartCustomerAccounts\\Plugin' => 'hmdia-customer-accounts-for-fluentcart/hmdia-customer-accounts-for-fluentcart.php',
                'HMDIA\\FluentCartLoginCustomerPortalCustomizer\\Plugin' => 'fluentcart-login-customer-portal-customizer/fluentcart-login-customer-portal-customizer.php',
            ) ),
        );

        $pro_installed = class_exists( 'HMDIA_Registration_Features' ) && HMDIA_Registration_Features::pro_installed();
        ?>
        <section class="sav-addons-workspace" aria-labelledby="sav-addons-catalog-heading">
            <h2 class="sav-addons-catalog-heading" id="sav-addons-catalog-heading"><?php esc_html_e( 'Add-ons', 'hmdia-login-registration' ); ?></h2>
            <div class="sav-addons-grid">
                <?php foreach ( $addons as $addon ) : ?>
                    <?php
                    $installed = ! empty( $addon['loaded'] );
                    if ( ! $installed && defined( 'WP_PLUGIN_DIR' ) ) {
                        foreach ( (array) $addon['file'] as $file ) {
                            if ( file_exists( trailingslashit( WP_PLUGIN_DIR ) . $file ) ) {
                                $installed = true;
                                break;
                            }
                        }
                    }
                    $active    = ! empty( $addon['active'] );
                    $button_class = 'button sav-addon-action';

                    if ( $active ) {
                        $status_class = 'is-active';
                        $status_text  = __( 'Active', 'hmdia-login-registration' );
                        $button_text  = __( 'Open settings', 'hmdia-login-registration' );
                        $button_url   = $addon['settings'];
                        $button_class .= ' button-primary sav-addon-settings-action';
                    } elseif ( ! empty( $addon['loaded'] ) && isset( $addon['dependencies_ready'] ) && ! $addon['dependencies_ready'] ) {
                        $status_class = 'is-installed';
                        $status_text  = __( 'Requirements not met', 'hmdia-login-registration' );
                        $button_text  = __( 'Open Plugins', 'hmdia-login-registration' );
                        $button_url   = admin_url( 'plugins.php' );
                    } elseif ( ! empty( $addon['loaded'] ) && $pro_installed ) {
                        $status_class = 'is-license';
                        $status_text  = __( 'License required', 'hmdia-login-registration' );
                        $button_text  = __( 'Activate license', 'hmdia-login-registration' );
                        $button_url   = admin_url( 'admin.php?page=hmdia-registration-settings#addons' );
                    } elseif ( $installed ) {
                        $status_class = 'is-installed';
                        $status_text  = __( 'Installed', 'hmdia-login-registration' );
                        $button_text  = __( 'Open Plugins', 'hmdia-login-registration' );
                        $button_url   = admin_url( 'plugins.php' );
                    } else {
                        $status_class = 'is-pro';
                        $status_text  = __( 'Included with Pro', 'hmdia-login-registration' );
                        $button_text  = '';
                        $button_url   = '';
                    }
                    ?>
                    <article class="sav-card sav-addon-card sav-addon-promo">
                        <div class="sav-addon-card-main">
                            <div class="sav-addon-icon" aria-hidden="true"><span class="dashicons <?php echo esc_attr( $addon['icon'] ); ?>"></span></div>
                            <div class="sav-addon-copy">
                                <div class="sav-addon-title-row">
                                    <h3><?php echo esc_html( $addon['name'] ); ?></h3>
                                    <span class="sav-addon-pro-badge">PRO</span>
                                </div>
                                <p><?php echo esc_html( $addon['description'] ); ?></p>
                            </div>
                        </div>
                        <div class="sav-addon-card-footer">
                            <span class="sav-addon-status <?php echo esc_attr( $status_class ); ?>"><i aria-hidden="true"></i><?php echo esc_html( $status_text ); ?></span>
                            <div class="sav-addon-card-actions">
                                <?php if ( $button_text ) : ?>
                                    <a class="<?php echo esc_attr( $button_class ); ?>" href="<?php echo esc_url( $button_url ); ?>"><?php echo esc_html( $button_text ); ?></a>
                                <?php endif; ?>
                                <a class="button sav-addon-action" href="<?php echo esc_url( $addon['details'] ); ?>" aria-label="<?php
                                    /* translators: %s: Name of the add-on. */
                                    echo esc_attr( sprintf( __( 'View Details for %s', 'hmdia-login-registration' ), $addon['name'] ) );
                                ?>"><?php esc_html_e( 'View Details', 'hmdia-login-registration' ); ?></a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php
    }
}
