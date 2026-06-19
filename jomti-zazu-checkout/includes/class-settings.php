<?php

namespace Jomti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Handles plugin settings, sanitization, and admin utility actions.
 */
class Settings {
    /**
     * @var Settings|null
     */
    private static $instance = null;

    /**
     * @var string
     */
    private $option_key = 'woocommerce_jomti_zazu_settings';

    /**
     * @return Settings
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * @return void
     */
    public function hooks() {
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
    }

    /**
     * @return array
     */
    public function get_all() {
        $settings = get_option( $this->option_key, array() );
        return is_array( $settings ) ? $settings : array();
    }

    /**
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    public function get( $key, $default = '' ) {
        $settings = $this->get_all();
        return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
    }

    /**
     * @param string $key
     * @param string $value
     * @return string
     */
    public function sanitize_field( $key, $value ) {
        switch ( $key ) {
            case 'enabled':
                return 'yes' === $value ? 'yes' : 'no';

            case 'api_key':
                return sanitize_text_field( $value );

            default:
                return sanitize_text_field( $value );
        }
    }

    /**
     * @return array
     */
    public function get_gateway_form_fields() {
        return array(
            'enabled'     => array(
                'title'   => __( 'Enable/Disable', 'jomti-zazu-checkout' ),
                'label'   => __( 'Enable Jomti Pay', 'jomti-zazu-checkout' ),
                'type'    => 'checkbox',
                'default' => 'no',
            ),
            'api_key'     => array(
                'title'       => __( 'Jomti API Key', 'jomti-zazu-checkout' ),
                'type'        => 'password',
                'css'         => 'min-width: 420px;',
                'desc_tip'    => true,
                'description' => __( 'Bearer token used only to authenticate this store with your Jomti backend.', 'jomti-zazu-checkout' ),
            ),
        );
    }

    /**
     * @param string $hook_suffix
     * @return void
     */
    public function enqueue_admin_assets( $hook_suffix ) {
        if ( 'woocommerce_page_wc-settings' !== $hook_suffix ) {
            return;
        }

        if ( ! isset( $_GET['section'] ) || 'jomti_zazu' !== sanitize_key( (string) wp_unslash( $_GET['section'] ) ) ) {
            return;
        }

        wp_enqueue_style(
            'jomti-zazu-admin',
            JOMTI_ZAZU_CHECKOUT_URL . 'assets/css/admin.css',
            array(),
            JOMTI_ZAZU_CHECKOUT_VERSION
        );

        wp_enqueue_script(
            'jomti-zazu-admin',
            JOMTI_ZAZU_CHECKOUT_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            JOMTI_ZAZU_CHECKOUT_VERSION,
            true
        );

        wp_localize_script(
            'jomti-zazu-admin',
            'JomtiZazuAdmin',
            array(
                'i18n'    => array(
                    'help' => __( 'Credentials are stored server-side and used only for backend-to-backend requests.', 'jomti-zazu-checkout' ),
                ),
            )
        );
    }
}
