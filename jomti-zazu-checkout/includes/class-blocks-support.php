<?php

namespace Jomti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( '\\Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType' ) ) {
    return;
}

/**
 * Checkout Blocks support for Jomti Zazu gateway.
 */
class Blocks_Support extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
    /**
     * @var string
     */
    protected $name = 'jomti_zazu';

    /**
     * @var array
     */
    protected $settings = array();

    /**
     * Initialize settings for Blocks integration.
     *
     * @return void
     */
    public function initialize() {
        $this->settings = get_option( 'woocommerce_jomti_zazu_settings', array() );
    }

    /**
     * Return whether this payment method is active.
     *
     * @return bool
     */
    public function is_active() {
        return isset( $this->settings['enabled'] ) && 'yes' === $this->settings['enabled'];
    }

    /**
     * Register script handles for Blocks checkout.
     *
     * @return array
     */
    public function get_payment_method_script_handles() {
        wp_register_script(
            'jomti-zazu-blocks',
            JOMTI_ZAZU_CHECKOUT_URL . 'assets/js/blocks.js',
            array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
            JOMTI_ZAZU_CHECKOUT_VERSION,
            true
        );

        wp_add_inline_script(
            'jomti-zazu-blocks',
            'window.JomtiZazuStoreApiNonce = ' . wp_json_encode( wp_create_nonce( 'wc_store_api' ) ) . ';',
            'before'
        );

        wp_enqueue_style(
            'jomti-zazu-checkout',
            JOMTI_ZAZU_CHECKOUT_URL . 'assets/css/checkout.css',
            array(),
            JOMTI_ZAZU_CHECKOUT_VERSION
        );

        return array( 'jomti-zazu-blocks' );
    }

    /**
     * Data passed to checkout blocks frontend.
     *
     * @return array
     */
    public function get_payment_method_data() {
        return array(
            'title'       => 'Pay with credit & debit cards',
            'description' => 'Secure payment powered by Jomti',
            'supports'    => array( 'products' ),
        );
    }
}
