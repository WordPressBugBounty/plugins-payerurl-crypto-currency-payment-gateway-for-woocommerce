<?php

if (!defined('ABSPATH')) exit;

return array(
    'enable_log' => array(
        'title' => __('Enable Log', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'checkbox',
        'default' => 'yes',
    ),
    'title' => array(
        'title' => __('Title', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'text',
        'default' => __('Crypto and binance payment', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
    ),
    'description' => array(
        'title' => __('Description', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'textarea',
        'default' => '',
    ),
    'section_credentials_title' => array(
        'title' => __('Payerurl API Credentials', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'title',
        'class' => ''
    ),
    'payerurl_public_key' => array(
        'title' => __('Public key', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'password',
    ),
    'payerurl_secret_key' => array(
        'title' => __('Secret key', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        // HTML stays outside the translation; only the text is translatable
        'description' => '<span style="color:red">' . esc_html__('Please test the credentials', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . '</span>',
        'type' => 'password',
    ),
    'payerurl_api_test_button' => array(
        'title' => __('Live API Test', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'class' => 'payerurl_test_api_creds',
        'description' => '<span style="color:red">' . esc_html__('Before using this plugin, we are advising to test your credentials', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . '</span>',
        'type' => 'button',
        'name' => __('Test Credentials', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
    ),
    'after_payment_order_status' => array(
        'title' => __('After payment done I want the order status will', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'select',
        'options' => wc_get_order_statuses(),
        'description' => __('Order status will change automatically to Processing from pending payment, after payment done.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'desc_tip' => true,
    ),
    'enable_pay_later' => array(
        'title' => __('Enable Pay later', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'checkbox',
    ),
    'section_fee_settings_title' => array(
        'title' => __('Fee Settings', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'title',
        'class' => ''
    ),
    'enable_fee_cart' => array(
        'title' => __('Enable fee in cart page', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'checkbox',
    ),
    'payerurl_fee_title' => array(
        'title' => __('Fee title', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'text',
        'description' => __('Title text for checkout page', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'desc_tip' => true,
    ),
    'payerurl_fee_type' => array(
        'title' => __('Fee type', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'select',
        'options' => array(
            'percentage' => __('Percentage', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
            'fixed'      => __('Fixed', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        ),
    ),
    'payerurl_fee_amount' => array(
        'title' => __('Fee:', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'text',
        'description' => __('Do you want to add extra fees with item total e.g: subtotal: $100, fee: $1 , Grand total: $101', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'desc_tip' => true,
    ),
    'section_discount_settings_title' => array(
        'title' => __('Discount Settings', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'title',
        'class' => ''
    ),
    'enable_discount_cart' => array(
        'title' => __('Enable discount in cart page', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'checkbox',
    ),
    'payerurl_discount_title' => array(
        'title' => __('Discount title', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'text',
        'description' => __('Title text for checkout page', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'desc_tip' => true,
    ),
    'payerurl_discount_type' => array(
        'title' => __('Discount type', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'select',
        'options' => array(
            'percentage' => __('Percentage', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
            'fixed'      => __('Fixed', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        ),
    ),
    'payerurl_discount_amount' => array(
        'title' => __('Discount amount:', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
        'type' => 'text',
        'description' => '',
        'desc_tip' => true,
    ),
);