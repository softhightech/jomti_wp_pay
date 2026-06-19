<?php

namespace Jomti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles communication with the private Jomti backend.
 */
class Api {
    /**
     * @var Api|null
     */
    private static $instance = null;

    /**
     * @var string
     */
    private $log_source = 'jomti-zazu-checkout';

    /**
     * @return Api
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * @param array  $payload
     * @param string $api_url
     * @param string $api_key
     * @return array|\WP_Error
     */
    public function create_checkout_session( $payload, $api_url, $api_key ) {
        $api_url = esc_url_raw( trim( (string) $api_url ) );
        $api_key =  (string) $api_key ;

        if ( '' === $api_url ) {
            return new \WP_Error( 'jomti_zazu_missing_api_url', __( 'Jomti API URL is missing.', 'jomti-zazu-checkout' ) );
        }

        if ( '' === $api_key ) {
            $this->log( 'error', 'Checkout blocked because API key is missing.' );
            return new \WP_Error( 'jomti_zazu_missing_api_key', __( 'Jomti API Key is missing.', 'jomti-zazu-checkout' ) );
        }

        $body = wp_json_encode( $payload );


        if ( false === $body ) {
            return new \WP_Error( 'jomti_zazu_invalid_payload', __( 'Unable to encode checkout payload.', 'jomti-zazu-checkout' ) );
        }

        // $this->log(
        //     'info',
        //     'Sending checkout payload.',
        //     array(
        //         'payload' => $payload,
        //     )
        // );
        // echo $body;die;


        $response = wp_remote_post(
            $api_url,
            array(
                'method'      => 'POST',
                'timeout'     => 20,
                'redirection' => 3,
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $api_key,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ),           
                'body'        => $body,
                'data_format' => 'body',
            )
        );

        if ( is_wp_error( $response ) ) {
            $this->log( 'error', 'Checkout API request failed.', array( 'error' => $response->get_error_message() ) );
            return new \WP_Error( 'jomti_zazu_request_failed', __( 'Could not contact Jomti backend. Please try again.', 'jomti-zazu-checkout' ) );
        }

        $code      = (int) wp_remote_retrieve_response_code( $response );
        $raw_body  = (string) wp_remote_retrieve_body( $response );
        $json_body = json_decode( $raw_body, true );

        $this->log( 'info', 'Checkout session response received.', array( 'http_code' => $code ) );

        if ( $code < 200 || $code >= 300 ) {
            $this->log(
                'error',
                'Checkout API returned non-success status code.',
                array(
                    'http_code' => $code,
                    'body'      => wp_trim_words( $raw_body, 40, '...' ),
                )
            );
            return new \WP_Error( 'jomti_zazu_bad_http_status', sprintf( __( 'Jomti backend returned HTTP %d.', 'jomti-zazu-checkout' ), $code ) );
        }

        if ( ! is_array( $json_body ) ) {
            $this->log( 'error', 'Checkout API returned invalid JSON payload.' );
            return new \WP_Error( 'jomti_zazu_invalid_json', __( 'Invalid response from Jomti backend.', 'jomti-zazu-checkout' ) );
        }

        $success      = ! empty( $json_body['success'] );
        $checkout_url = isset( $json_body['checkout_url'] ) ? esc_url_raw( (string) $json_body['checkout_url'] ) : '';

        if ( ! $success || '' === $checkout_url || ! wp_http_validate_url( $checkout_url ) ) {
            $message = isset( $json_body['message'] ) ? sanitize_text_field( (string) $json_body['message'] ) : __( 'Jomti backend did not return a valid checkout URL.', 'jomti-zazu-checkout' );
            $this->log(
                'error',
                'Checkout API returned invalid checkout response.',
                array(
                    'success'      => $success,
                    'checkout_url' => $checkout_url,
                )
            );
            return new \WP_Error( 'jomti_zazu_invalid_checkout_response', $message );
        }

        return array(
            'checkout_url' => $checkout_url,
        );
    }

    /**
     * Verify a payment transaction with the Jomti backend.
     *
     * @param string $transaction_id
     * @param string $api_key
     * @return array|\WP_Error  Array with 'paid' bool on success, WP_Error on failure.
     */
    public function check_payment( $transaction_id, $api_key ) {
        $transaction_id = sanitize_text_field( (string) $transaction_id );
        $api_key        = (string) $api_key;

        if ( '' === $transaction_id ) {
            return new \WP_Error( 'jomti_zazu_missing_transaction_id', __( 'Transaction ID is missing.', 'jomti-zazu-checkout' ) );
        }

        if ( '' === $api_key ) {
            $this->log( 'error', 'check_payment: API key is missing.' );
            return new \WP_Error( 'jomti_zazu_missing_api_key', __( 'Jomti API Key is missing.', 'jomti-zazu-checkout' ) );
        }

        $url = 'https://jomti.com/api/woocommerce/check-payment/' . rawurlencode( $transaction_id );

        $response = wp_remote_get(
            $url,
            array(
                'timeout'     => 20,
                'redirection' => 3,
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $api_key,
                    'Accept'        => 'application/json',
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            $this->log( 'error', 'check_payment: HTTP request failed.', array( 'error' => $response->get_error_message() ) );
            return new \WP_Error( 'jomti_zazu_request_failed', __( 'Could not contact Jomti backend. Please try again.', 'jomti-zazu-checkout' ) );
        }

        $code      = (int) wp_remote_retrieve_response_code( $response );
        $raw_body  = (string) wp_remote_retrieve_body( $response );
        $json_body = json_decode( $raw_body, true );

        $this->log( 'info', 'check_payment: response received.', array( 'http_code' => $code ) );

        if ( $code < 200 || $code >= 300 ) {
            $this->log(
                'error',
                'check_payment: non-success HTTP status.',
                array(
                    'http_code' => $code,
                    'body'      => wp_trim_words( $raw_body, 40, '...' ),
                )
            );
            return new \WP_Error( 'jomti_zazu_bad_http_status', sprintf( __( 'Jomti backend returned HTTP %d.', 'jomti-zazu-checkout' ), $code ) );
        }

        if ( ! is_array( $json_body ) ) {
            $this->log( 'error', 'check_payment: invalid JSON response.' );
            return new \WP_Error( 'jomti_zazu_invalid_json', __( 'Invalid response from Jomti backend.', 'jomti-zazu-checkout' ) );
        }

        return array(
            'paid' => isset( $json_body['paid'] ) && true === $json_body['paid'],
        );
    }

    /**
     * @param string $level
     * @param string $message
     * @param array  $context
     * @return void
     */
    public function log( $level, $message, $context = array() ) {
        if ( ! function_exists( 'wc_get_logger' ) ) {
            return;
        }

        $logger = wc_get_logger();
        if ( method_exists( $logger, $level ) ) {
            $logger->{$level}( $message, array_merge( array( 'source' => $this->log_source ), $context ) );
            return;
        }

        $logger->info( $message, array_merge( array( 'source' => $this->log_source ), $context ) );
    }
}
