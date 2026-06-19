<?php
/**
 * Plugin Name: Jomti Pay
 * Plugin URI: https://example.com/
 * Description: WooCommerce payment gateway for secure Jomti-hosted checkout sessions.
 * Version: 1.2.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Jomti
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: jomti-zazu-checkout
 * WC requires at least: 8.0
 * WC tested up to: 10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'JOMTI_ZAZU_CHECKOUT_VERSION', '1.2.0' );
define( 'JOMTI_ZAZU_CHECKOUT_FILE', __FILE__ );
define( 'JOMTI_ZAZU_CHECKOUT_PATH', plugin_dir_path( __FILE__ ) );
define( 'JOMTI_ZAZU_CHECKOUT_URL', plugin_dir_url( __FILE__ ) );

require_once JOMTI_ZAZU_CHECKOUT_PATH . 'includes/class-settings.php';
require_once JOMTI_ZAZU_CHECKOUT_PATH . 'includes/class-api.php';

use Jomti\Checkout\Settings;

add_action( 'before_woocommerce_init', 'jomti_zazu_checkout_declare_wc_compatibility' );
add_action( 'plugins_loaded', 'jomti_zazu_checkout_bootstrap', 20 );
add_action( 'admin_menu', 'jomti_zazu_checkout_register_admin_shortcut' );

/**
 * Declare WooCommerce feature compatibility.
 *
 * @return void
 */
function jomti_zazu_checkout_declare_wc_compatibility() {
    if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', JOMTI_ZAZU_CHECKOUT_FILE, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', JOMTI_ZAZU_CHECKOUT_FILE, true );
    }
}

/**
 * Bootstrap plugin services and payment gateway.
 *
 * @return void
 */
function jomti_zazu_checkout_bootstrap() {
    $settings = Settings::instance();
    $settings->hooks();

    if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) {
        add_action( 'admin_notices', 'jomti_zazu_checkout_missing_woocommerce_notice' );
        return;
    }

    require_once JOMTI_ZAZU_CHECKOUT_PATH . 'includes/class-gateway.php';

    add_filter(
        'woocommerce_payment_gateways',
        static function( $gateways ) {
            $gateways[] = '\\Jomti\\Checkout\\Gateway';
            return $gateways;
        }
    );

    add_action( 'woocommerce_blocks_payment_method_type_registration', 'jomti_zazu_checkout_register_blocks_gateway' );
}

/**
 * Register the payment method for WooCommerce Checkout Blocks.
 *
 * @param object $payment_method_registry Blocks payment method registry instance.
 * @return void
 */
function jomti_zazu_checkout_register_blocks_gateway( $payment_method_registry ) {
    if ( ! class_exists( '\\Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType' ) ) {
        return;
    }

    require_once JOMTI_ZAZU_CHECKOUT_PATH . 'includes/class-blocks-support.php';

    if ( ! class_exists( '\\Jomti\\Checkout\\Blocks_Support' ) ) {
        return;
    }

    $payment_method_registry->register( new \Jomti\Checkout\Blocks_Support() );
}

/**
 * Display an admin notice when WooCommerce is unavailable.
 *
 * @return void
 */
function jomti_zazu_checkout_missing_woocommerce_notice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    echo '<div class="notice notice-error"><p>' . esc_html__( 'Jomti Pay requires WooCommerce to be installed and active.', 'jomti-zazu-checkout' ) . '</p></div>';
}

/**
 * Register a WooCommerce submenu shortcut to the gateway settings.
 *
 * @return void
 */
function jomti_zazu_checkout_register_admin_shortcut() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return;
    }

    add_submenu_page(
        'woocommerce',
        __( 'Jomti Pay', 'jomti-zazu-checkout' ),
        __( 'Jomti Pay', 'jomti-zazu-checkout' ),
        'manage_woocommerce',
        'jomti-zazu-checkout-settings',
        'jomti_zazu_checkout_render_admin_shortcut'
    );
}

/**
 * Redirect the submenu page to the gateway settings section.
 *
 * @return void
 */
function jomti_zazu_checkout_render_admin_shortcut() {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die( esc_html__( 'You do not have permission to access this page.', 'jomti-zazu-checkout' ) );
    }

    wp_safe_redirect(
        admin_url( 'admin.php?page=wc-settings&tab=checkout&section=jomti_zazu' )
    );
    exit;
}
