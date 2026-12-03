<?php

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

if (!defined('ABSPATH')) exit;

if (!class_exists('WC_Gateway_Payerurl_Blocks_Support')) {
    final class WC_Gateway_Payerurl_Blocks_Support extends AbstractPaymentMethodType
    {
        private $gateway;
        protected $name = PAYERURL_ID;

        public function initialize()
        {
            $this->settings = get_option('woocommerce_wc_payerurl_gateway_settings', array());
            $this->gateway  = new WC_Payerurl();
        }

        public function is_active()
        {
            return $this->gateway->is_available();
        }

        public function get_payment_method_script_handles()
        {
            $script_asset_path = PAYERURL_DIR . '/assets/build/payerurl.asset.php';
            $script_asset      = file_exists($script_asset_path)
                ? require $script_asset_path
                : array(
                    'dependencies' => array(),
                    'version'      => PAYERURL_VERSION,
                );

            wp_register_script(
                'wc-payerurl-payments-blocks',
                PAYERURL_URL . 'assets/build/payerurl.js',
                $script_asset['dependencies'],
                $script_asset['version'],
                true
            );

            if (function_exists('wp_set_script_translations')) {
                wp_set_script_translations(
                    'wc-payerurl-payments-blocks',
                    'payerurl-crypto-currency-payment-gateway-for-woocommerce',
                    PAYERURL_DIR . '/languages/'
                );
            }

            return array('wc-payerurl-payments-blocks');
        }

        public function get_payment_method_data()
        {
            return [
                'title'       => $this->get_setting('title', __('Crypto Payment via PayerURL', 'payerurl-crypto-currency-payment-gateway-for-woocommerce')),
                'description' => $this->get_setting('description', __('Pay securely with cryptocurrency.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce')),
                'supports'    => array_filter($this->gateway->supports, [$this->gateway, 'supports']),
            ];
        }

        public function get_setting($key, $default = '')
        {
            return isset($this->settings[$key]) ? $this->settings[$key] : $default;
        }
    }
}