<?php

namespace Jomti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
    return;
}

/**
 * WooCommerce payment gateway for Jomti Checkout.
 */
class Gateway extends \WC_Payment_Gateway {
    /**
     * Hardcoded Jomti backend API endpoint.
     *
     * @var string
     */
    private const JOMTI_API_URL = 'https://jomti.com/api/woocommerce/zazu-checkout';
    /**
    * @var \Jomti\Checkout\Api
     */
    private $api;

    /**
    * @var \Jomti\Checkout\Settings
     */
    private $settings_service;

    /**
     * @var string
     */
    public $api_key;

    public function __construct() {
        $this->id                 = 'jomti_zazu';
        $this->method_title       = __( 'Jomti Pay', 'jomti-zazu-checkout' );
        $this->method_description = __( 'Redirect customers to your secure Jomti-hosted payment page.', 'jomti-zazu-checkout' );
        $this->has_fields         = true;
        $this->supports           = array( 'products', 'refunds');
        $this->icon               = JOMTI_ZAZU_CHECKOUT_URL . 'assets/images/jomti-mark.svg';

        $this->api              = \Jomti\Checkout\Api::instance();
        $this->settings_service = \Jomti\Checkout\Settings::instance();

        $this->init_form_fields();
        $this->init_settings();

        $this->title       = (string) $this->get_option( 'title', __( 'Pay with Jomti', 'jomti-zazu-checkout' ) );
        $this->description = (string) $this->get_option( 'description', __( 'Secure payment powered by Jomti.', 'jomti-zazu-checkout' ) );
        $this->enabled     = (string) $this->get_option( 'enabled', 'no' );
        $this->api_key     = (string) $this->get_option( 'api_key', '' );

        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_assets' ) );
        add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'verify_return_payment' ) );
    }

    /**
     * @return void
     */
    public function init_form_fields() {
        $this->form_fields = $this->settings_service->get_gateway_form_fields();
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @return string
     */
    public function validate_text_field( $key, $value ) {
        return $this->settings_service->sanitize_field( $key, sanitize_text_field( (string) $value ) );
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @return string
     */
    public function validate_password_field( $key, $value ) {
        return $this->settings_service->sanitize_field( $key, sanitize_text_field( (string) $value ) );
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @return string
     */
    public function validate_api_key_field( $key, $value ) {
        return $this->settings_service->sanitize_field( $key, (string) $value );
    }

    /**
     * Validate checkout input for this payment method.
     *
     * @return bool
     */
    public function validate_fields() {
        if ( '' === trim( $this->api_key ) ) {
            $this->api->log( 'error', 'Checkout blocked because API key is not configured.' );
            wc_add_notice( __( 'This payment method is temporarily unavailable. Please choose another method or contact support.', 'jomti-zazu-checkout' ), 'error' );
            return false;
        }

        return true;
    }

    /**
     * @param int $order_id
     * @return array
     */
    public function process_payment( $order_id ) {
        if ( ! $this->validate_fields() ) {
            return array( 'result' => 'fail' );
        }

        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order ) {
            wc_add_notice( __( 'Invalid order. Please try again.', 'jomti-zazu-checkout' ), 'error' );
            return array( 'result' => 'fail' );
        }

        // Validate currency
        $accepted_currencies = array( 'MAD', 'USD' );
        $order_currency = $order->get_currency();
        if ( ! in_array( $order_currency, $accepted_currencies, true ) ) {
            $this->api->log( 'error', 'Checkout blocked due to unsupported currency.', array( 'currency' => $order_currency ) );
            wc_add_notice( __( 'This currency is not acceptable. Please choose another payment method or contact support.', 'jomti-zazu-checkout' ), 'error' );
            return array( 'result' => 'fail' );
        }

        $payload = $this->build_checkout_payload( $order );
   
        $response = $this->api->create_checkout_session(
            $payload,
            self::JOMTI_API_URL,
            $this->api_key
        );
        
        if ( is_wp_error( $response ) ) {
            $this->api->log(
                'error',
                'Checkout session creation failed.',
                array(
                    'order_id' => $order->get_id(),
                    'code'     => $response->get_error_code(),
                    'message'  => $response->get_error_message(),
                )
            );
            wc_add_notice( __( 'Secure payment could not be started. Please try again.', 'jomti-zazu-checkout' ), 'error' );
            $order->add_order_note( sprintf( 'Jomti checkout error: %s', $response->get_error_message() ) );
            return array( 'result' => 'fail' );
        }

        $checkout_url = esc_url_raw( (string) $response['checkout_url'] );

        if ( '' === $checkout_url ) {
            $this->api->log( 'error', 'Checkout session returned an empty checkout_url.', array( 'order_id' => $order->get_id() ) );
            wc_add_notice( __( 'Secure payment could not be started. Please try again.', 'jomti-zazu-checkout' ), 'error' );
            return array( 'result' => 'fail' );
        }

        $order->update_status( 'pending', __( 'Customer redirected to secure Jomti checkout.', 'jomti-zazu-checkout' ) );
        $order->update_meta_data( '_jomti_checkout_url', $checkout_url );
        $order->save();

        if ( null !== WC()->cart ) {
            WC()->cart->empty_cart();
        }

        return array(
            'result'   => 'success',
            'redirect' => $checkout_url,
        );
    }

    /**
     * Render checkout payment details block.
     *
     * @return void
     */
    public function payment_fields() {
        if ( $this->description ) {
            echo wp_kses_post( wpautop( wptexturize( $this->description ) ) );
        }

        echo '<div class="jomti-checkout-card" role="status" aria-live="polite">';
        echo '<p class="jomti-checkout-card__title">' . esc_html__( 'Secure Redirect Checkout', 'jomti-zazu-checkout' ) . '</p>';
        echo '<p class="jomti-checkout-card__text">' . esc_html__( 'After you place the order, you will be redirected to a protected payment page to complete your payment.', 'jomti-zazu-checkout' ) . '</p>';
        echo '</div>';
    }

    /**
     * Build backend checkout payload from a WooCommerce order.
     *
     * @param \WC_Order $order
     * @return array
     */
    private function build_checkout_payload( \WC_Order $order ) {
       
        $customer = $this->build_customer_payload( $order );

        return array(
            'order_id'         => (string) $order->get_id(),
            'amount'           => (float) $order->get_total(),
            'currency'         => (string) $order->get_currency(),
            'customer_email'            => $customer['email'],
            'description'      => sprintf( 'Order #%d from WooCommerce store', $order->get_id() ),
            'origin_url'       => $this->get_return_url($order),//home_url(),
        );
    }

    /**
     * Build customer payload.
     *
     * @param \WC_Order $order
     * @return array
     */
    private function build_customer_payload( \WC_Order $order ) {
        return array(
            'first_name' => (string) $order->get_billing_first_name(),
            'last_name'  => (string) $order->get_billing_last_name(),
            'email'      => (string) $order->get_billing_email(),
            'phone'      => (string) $order->get_billing_phone(),
        );
    }

    /**
     * Build address payload for billing or shipping context.
     *
     * @param \WC_Order $order
     * @param string    $type
     * @return array
     */
    private function build_address_payload( \WC_Order $order, $type ) {
        $type = 'shipping' === $type ? 'shipping' : 'billing';

        return array(
            'first_name' => (string) $order->{"get_{$type}_first_name"}(),
            'last_name'  => (string) $order->{"get_{$type}_last_name"}(),
            'company'    => (string) $order->{"get_{$type}_company"}(),
            'address_1'  => (string) $order->{"get_{$type}_address_1"}(),
            'address_2'  => (string) $order->{"get_{$type}_address_2"}(),
            'city'       => (string) $order->{"get_{$type}_city"}(),
            'state'      => (string) $order->{"get_{$type}_state"}(),
            'postcode'   => (string) $order->{"get_{$type}_postcode"}(),
            'country'    => (string) $order->{"get_{$type}_country"}(),
        );
    }

    /**
     * Verify payment after customer returns from Jomti payment page.
     *
     * Hooked to woocommerce_thankyou_{gateway_id}.
     *
     * @param int $order_id
     * @return void
     */
    public function verify_return_payment( $order_id ) {
        // Require both URL params to be present.
        if ( ! isset( $_GET['jomti_payment'] ) || ! isset( $_GET['transaction_id'] ) ) {
            return;
        }

        $transaction_id = sanitize_text_field( wp_unslash( $_GET['transaction_id'] ) );

        if ( '' === $transaction_id ) {
            return;
        }

        $order = wc_get_order( $order_id );

        if ( ! $order instanceof \WC_Order ) {
            $this->api->log( 'error', 'verify_return_payment: invalid order.', array( 'order_id' => $order_id ) );
            return;
        }

        // Prevent duplicate verification if order is already paid.
        if ( $order->is_paid() ) {
            $this->api->log( 'info', 'verify_return_payment: order already paid, skipping.', array( 'order_id' => $order_id ) );
            return;
        }

        $result = $this->api->check_payment( $transaction_id, $this->api_key );

        if ( is_wp_error( $result ) ) {
            $this->api->log(
                'error',
                'verify_return_payment: API request failed.',
                array(
                    'order_id'       => $order_id,
                    'transaction_id' => $transaction_id,
                    'code'           => $result->get_error_code(),
                    'message'        => $result->get_error_message(),
                )
            );
            return;
        }

        if ( ! isset( $result['paid'] ) || true !== $result['paid'] ) {
            $this->api->log(
                'warning',
                'verify_return_payment: payment not confirmed by API.',
                array(
                    'order_id'       => $order_id,
                    'transaction_id' => $transaction_id,
                    'response'       => $result,
                )
            );
            return;
        }

        $order->payment_complete( $transaction_id );
        $order->update_status( 'completed' );
        $order->add_order_note( __( 'Jomti payment verified successfully.', 'jomti-zazu-checkout' ) );
        $order->save();

        $this->api->log(
            'info',
            'verify_return_payment: payment verified and order marked as completed.',
            array(
                'order_id'       => $order_id,
                'transaction_id' => $transaction_id,
            )
        );
    }

    /**
     * @return void
     */
    public function enqueue_checkout_assets() {
        if ( ! is_checkout() || is_order_received_page() ) {
            return;
        }

        wp_enqueue_style(
            'jomti-zazu-checkout',
            JOMTI_ZAZU_CHECKOUT_URL . 'assets/css/checkout.css',
            array(),
            JOMTI_ZAZU_CHECKOUT_VERSION
        );

        wp_enqueue_script(
            'jomti-zazu-checkout',
            JOMTI_ZAZU_CHECKOUT_URL . 'assets/js/checkout.js',
            array( 'jquery' ),
            JOMTI_ZAZU_CHECKOUT_VERSION,
            true
        );

        wp_localize_script(
            'jomti-zazu-checkout',
            'JomtiCheckout',
            array(
                'gatewayId' => $this->id,
                'message'   => __( 'Redirecting to secure checkout...', 'jomti-zazu-checkout' ),
                'processingMessage' => __( 'Creating your secure payment session...', 'jomti-zazu-checkout' ),
            )
        );
    }
}
