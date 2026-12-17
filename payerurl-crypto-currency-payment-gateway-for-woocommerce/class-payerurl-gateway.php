<?php

if (!defined('ABSPATH')) exit;

if (!class_exists("WC_Payerurl")) {

    final class WC_Payerurl extends WC_Payment_Gateway
    {
        public $paymentURL = PAYERURL . '/payment';
        public $apiVerifyURL = PAYERURL . '/api-secret-key-validation';
        public $enable_log = false;
        public $payerurl_public_key = '';
        public $payerurl_secret_key = '';
        public $enable_pay_later = 'no';
        public $enable_fee_cart = 'no';
        public $payerurl_fee_title = '';
        public $payerurl_fee_type = 'percentage';
        public $payerurl_fee_amount = 0;
        public $enable_discount_cart = '';
        public $payerurl_discount_title = '';
        public $payerurl_discount_type = 'percentage';
        public $payerurl_discount_amount = 0;
        public $after_payment_order_status = 'wc-processing';
        public static $logger = null;

        public function __construct()
        {
            $this->id = PAYERURL_ID;
            $this->icon = PAYERURL_URL . 'assets/images/coin_high.png';
            $this->method_title = 'Payerurl';
            $this->method_description = '<span>ABC Crypto Checkout support all fiat currencies<br>Fast, secure and low cost <br><br><span style="color: blue;">Get your public key and Secret key &nbsp;<a href="https://dash.payerurl.com/register" target="_blank">Click here</a></span></span>';
            $this->has_fields = false;
            $this->title = $this->get_option('title');
            $this->description = $this->get_option('description');
            $this->order_button_text = __('Proceed to Payerurl', 'payerurl-crypto-currency-payment-gateway-for-woocommerce');
            $this->supports = array(
                'products',
                'subscriptions',
                'subscription_cancellation',
                'subscription_suspension',
                'subscription_reactivation',
                'subscription_amount_changes',
                'subscription_date_changes',
                'multiple_subscriptions'
            );

            $this->init_form_fields();
            $this->init_settings();

            $this->enable_log                  = $this->get_option('enable_log', false);
            $this->payerurl_public_key         = trim(sanitize_text_field((string) $this->get_option('payerurl_public_key', '')));
            $this->payerurl_secret_key         = trim(sanitize_text_field((string) $this->get_option('payerurl_secret_key', '')));
            $this->enable_pay_later            = $this->get_option('enable_pay_later', 'no');
            $this->enable_fee_cart             = $this->get_option('enable_fee_cart', 'no');
            $this->payerurl_fee_title          = $this->get_option('payerurl_fee_title', '');
            $this->payerurl_fee_type           = $this->get_option('payerurl_fee_type', 'percentage');
            $this->payerurl_fee_amount         = $this->get_option('payerurl_fee_amount', 0);
            $this->enable_discount_cart        = $this->get_option('enable_discount_cart', 'no');
            $this->payerurl_discount_title     = $this->get_option('payerurl_discount_title', '');
            $this->payerurl_discount_type      = $this->get_option('payerurl_discount_type', 'percentage');
            $this->payerurl_discount_amount    = $this->get_option('payerurl_discount_amount', 0);
            $this->after_payment_order_status  = $this->get_option('after_payment_order_status', 'wc-processing');

            if (empty(self::$logger)) self::$logger = wc_get_logger();

            if (is_admin()) {
                add_action(
                    'woocommerce_update_options_payment_gateways_' . $this->id,
                    array($this, 'process_admin_options')
                );
            }

            add_action('woocommerce_api_wc_payerurl', array($this, 'payerurl_response'));
            add_filter('woocommerce_payment_complete_order_status', array($this, 'payment_complete_order_status'), 99, 3);
        }

        /**
         * SECURITY: true only when BOTH API keys are saved.
         * With empty keys anyone could compute a valid HMAC signature,
         * so nothing may be trusted or signed until the merchant saves them.
         */
        private function has_api_credentials()
        {
            return $this->payerurl_public_key !== '' && $this->payerurl_secret_key !== '';
        }

        /**
         * Hide the gateway at checkout until the API keys are configured.
         */
        public function is_available()
        {
            if (!$this->has_api_credentials()) {
                return false;
            }
            return parent::is_available();
        }

        public function init_form_fields()
        {
            $this->form_fields = include 'admin-form-fields.php';
        }

        public function process_admin_options()
        {
            return parent::process_admin_options();
        }

        /**
         * SECURITY FIX: only change the status of orders paid with THIS gateway.
         * Orders from other payment methods (Stripe, PayPal, COD, ...) keep the
         * status WooCommerce or their own gateway chose.
         */
        public function payment_complete_order_status($status, $order_id = 0, $order = null)
        {
            if (!($order instanceof WC_Order)) {
                $order = $order_id ? wc_get_order($order_id) : false;
            }
            if (!$order || $order->get_payment_method() !== $this->id) {
                return $status;
            }

            $wanted = (string) $this->after_payment_order_status;
            if ($wanted === '' || !array_key_exists($wanted, wc_get_order_statuses())) {
                return $status;
            }

            return str_replace('wc-', '', $wanted);
        }

        public function add_payerurl_fee($cart)
        {
            $session = WC()->session->get('chosen_payment_method');
            if (empty($session) || $session != strval(PAYERURL_ID)) return;

            $is_enable_cart = $this->enable_fee_cart;
            if ($is_enable_cart == 'no' && is_cart()) return;

            $amount = (float) $this->payerurl_fee_amount;
            if (empty($amount) || !is_numeric($amount) || $amount <= 0) return;

            $type = $this->payerurl_fee_type;
            switch ($type) {
                case "percentage":
                    $fee = ($cart->get_cart_contents_total() + $cart->get_shipping_total()) * ($amount / 100);
                    break;
                case "fixed":
                    $fee = $amount;
                    break;
                default:
                    return;
            }

            $cart->add_fee($this->payerurl_fee_title, $fee, false);
        }

        public function add_payerurl_discount($cart)
        {
            $session = WC()->session->get('chosen_payment_method');
            if (empty($session) || $session != strval(PAYERURL_ID)) return;

            $is_enable_cart = $this->enable_discount_cart;
            if ($is_enable_cart == 'no' && is_cart()) return;

            $amount = (float) $this->payerurl_discount_amount;
            if (empty($amount) || !is_numeric($amount) || $amount <= 0) return;

            $type = $this->payerurl_discount_type;
            switch ($type) {
                case "percentage":
                    $discount = ($cart->get_cart_contents_total() + $cart->get_shipping_total()) * ($amount / 100);
                    break;
                case "fixed":
                    $discount = $amount;
                    break;
                default:
                    return;
            }

            $cart->add_fee($this->payerurl_discount_title, -$discount, false);
        }

        public function process_payment($order_id)
        {
            // SECURITY: never sign a request with empty credentials
            if (!$this->has_api_credentials()) {
                wc_add_notice(
                    __('This payment method is not configured yet. Please choose another payment method.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                    'error'
                );
                return array('result' => 'error', 'redirect' => wc_get_checkout_url());
            }

            $reqBody   = $this->getRequestBody($order_id);
            $signature = $this->generateSignature($reqBody, $this->payerurl_secret_key);
            $authStr   = $this->getAuthStr($signature, $this->payerurl_public_key);
            $args = [
                'timeout' => 50,
                'body'    => $reqBody,
                'headers' => $this->getRequestHeader($authStr),
            ];


            if (!empty($this->enable_log)) {
                $loggable = $args;
                unset($loggable['headers']);
                $this->log(json_encode($loggable));
            }

            $response = wp_remote_post($this->paymentURL, $args);

            if (!empty($this->enable_log)) {
                $loggable_response = is_wp_error($response) ? $response->get_error_message() : wp_remote_retrieve_body($response);
                $this->log($loggable_response);
            }

            $result = array('result' => 'error', 'redirect' => wc_get_checkout_url());

            if (is_wp_error($response)) {
                wc_add_notice(
                    __('An error occurred, We were unable to process your order, please try again.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                    'error'
                );
                return $result;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);

            if (wp_remote_retrieve_response_code($response) !== 200) {
                wc_add_notice(
                    __('An error occurred, please try again.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                    'error'
                );
                return $result;
            }

            if (isset($body['redirectTO'])) {
                $result = array(
                    'result'   => 'success',
                    'redirect' => esc_url_raw($body['redirectTO']),
                );
                WC()->cart->empty_cart();
            } else {
                wc_add_notice(
                    __('An error occurred, We were unable to process your order, please contact us', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                    'error'
                );
            }

            return $result;
        }

        public function payerurl_response()
        {
            $input   = $this->extractResponseData();


            $headers = $this->getAllHeaders();

            if (!empty($this->enable_log)) $this->log(json_encode(['headers_keys' => array_keys($headers), 'input' => $input]));

            $response = $this->isResponseValid($headers, $input);

            if (!empty($response['status'])) {
                return wp_send_json($response);
            }

            $order = $response['order'];

            // ── Replay protection — reject already-paid orders ──
            if ($order->is_paid()) {
                return wp_send_json(['status' => 2050, 'message' => 'Order already paid']);
            }

            // SECURITY: only act on orders that are still waiting for payment
            if (!$order->has_status(array('pending', 'on-hold', 'failed'))) {
                return wp_send_json(['status' => 2050, 'message' => 'Order is not awaiting payment']);
            }

            // Payment cancelled (moved here from isResponseValid, after every check has passed)
            if ($input['status_code'] === 20000) {
                $order->update_status('cancelled', __('Payment cancelled via Payerurl callback.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'));
                return wp_send_json(['status' => 20000, 'message' => 'Payment cancelled']);
            }

            $api_hash_link = 'https://dash.payerurl.com/payment/' . sanitize_text_field($input['transaction_id']);
            $link          = filter_var($api_hash_link, FILTER_SANITIZE_URL);
            $format_link   = sprintf(
                '<a href="%s" target="_blank" rel="noopener">%s</a>',
                esc_url($link),
                esc_html($input['transaction_id'])
            );

            $order->set_transaction_id($input['transaction_id']);
            $order->add_order_note(
                sprintf(
                    'Txn. ID: %s<br/>Received Coin: %s %s<br/>(%s %s)<br/>Time: %s UTC<br/>Note: %s',
                    $format_link,
                    esc_html($input['coin_rcv_amnt']),
                    esc_html($input['coin_rcv_amnt_curr']),
                    esc_html($input['confirm_rcv_amnt']),
                    esc_html($input['confirm_rcv_amnt_curr']),
                    esc_html($input['txn_time']),
                    esc_html($input['note'])
                ),
                true
            );

            // SECURITY FIX: the paid currency must match the order currency,
            // and the paid amount must be a real positive number.
            $paid_currency  = strtoupper(trim((string) $input['confirm_rcv_amnt_curr']));
            $order_currency = strtoupper((string) $order->get_currency());
            $paid_amount    = is_numeric($input['confirm_rcv_amnt']) ? (float) $input['confirm_rcv_amnt'] : 0.0;
            $coin_amount    = is_numeric($input['coin_rcv_amnt']) ? (float) $input['coin_rcv_amnt'] : 0.0;
            $min_amount     = (float) $order->get_total() * 0.9;

            if ($input['status_code'] === 200 && ($paid_currency === '' || $paid_currency !== $order_currency)) {
                $order->update_status(
                    'on-hold',
                    sprintf(
                        /* translators: 1: currency sent by Payerurl, 2: order currency */
                        __('Payerurl callback currency (%1$s) does not match the order currency (%2$s). Please check the payment manually.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                        $paid_currency !== '' ? $paid_currency : '-',
                        $order_currency
                    )
                );
                return wp_send_json(['status' => 2050, 'message' => 'Currency does not match the order currency']);
            }

            if ($input['status_code'] === 200 && $paid_amount <= 0) {
                $order->update_status(
                    'on-hold',
                    __('Payerurl callback has an invalid paid amount. Please check the payment manually.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce')
                );
                return wp_send_json(['status' => 2050, 'message' => 'Invalid paid amount']);
            }

            // ── FIX: Pay-later path now enforces the same 90% amount threshold ──
            if (($this->enable_pay_later === 'yes' || $this->enable_pay_later == 1) && $input['status_code'] === 200) {
                if ($paid_amount >= $min_amount) {
                    $order->payment_complete($input['transaction_id']);
                    return wp_send_json(['status' => 2040, 'message' => '[Pay later] Order updated successfully']);
                }
            }

            // Allow at least 90% payment
            if (
                $input['status_code'] === 200 &&
                $coin_amount > 0 &&
                $paid_amount >= $min_amount
            ) {
                $order->payment_complete($input['transaction_id']);
                return wp_send_json(['status' => 2040, 'message' => 'Order updated successfully']);
            } else {
                $order->update_status('on-hold');
                return wp_send_json(['status' => 2050, 'message' => 'Order On-Hold due to less amount paid by the customer']);
            }
        }

        /**
         * FIX: All three echo calls now use proper escaping to prevent XSS.
         */
        public function generate_button_html($key, $data)
        {
            $defaults = array(
                'title'       => '',
                'disabled'    => false,
                'class'       => '',
                'css'         => '',
                'desc_tip'    => false,
                'description' => '',
                'name'        => '',
            );
            $data = wp_parse_args($data, $defaults);

            ob_start();
            ?>
            <tr valign="top">
                <th colspan="1" scope="row" class="titledesc">
                    <button type="button" class="button <?php echo esc_attr($data['class']); ?>">
                        <?php echo esc_html($data['name']); ?>
                    </button>
                    <?php if (!empty($data['description'])) : ?>
                        <p class="description">
                            <?php echo wp_kses_post($data['description']); ?>
                        </p>
                    <?php endif; ?>
                </th>
                <td class="forminp"></td>
            </tr>
            <?php
            return ob_get_clean();
        }


        private function isResponseValid($headers, $input)
        {
            // SECURITY FIX: reject every callback while either API key is not configured.
            // An empty secret key would let anyone forge a valid signature.
            if (!$this->has_api_credentials()) {
                return ['status' => 2030, 'message' => 'Payment gateway is not configured'];
            }

            if (!isset($input['order_id']) || empty($input['order_id']))
                return ['status' => 2050, 'message' => 'Order ID not found'];

            if (!isset($input['transaction_id']) || empty($input['transaction_id']))
                return ['status' => 2050, 'message' => 'Transaction ID not found'];

            if ($input['status_code'] === false) {
                return ['status' => 2050, 'message' => 'Invalid or missing status code'];
            }

            $authData = $this->getAuthFromResponse($headers);
            if ($authData === false || count($authData) < 2) {
                return ['status' => 2030, 'message' => 'Authorization header missing or malformed'];
            }
            [$auth, $resSignature] = $authData;

            if ((string) $auth === '' || !hash_equals($this->payerurl_public_key, (string) $auth))
                return ['status' => 2030, 'message' => 'Public key doesn\'t match'];

            $signature = $this->generateSignature($input, $this->payerurl_secret_key);

            if (!hash_equals($signature, (string) $resSignature)) {
                return ['status' => 2030, 'message' => 'Signature doesn\'t match'];
            }

            $order = wc_get_order(absint($input['order_id']));
            if (!$order)
                return ['status' => 2050, 'message' => 'Order not found'];

            // SECURITY FIX: only orders placed with THIS gateway may be changed by its callback
            if ($order->get_payment_method() !== $this->id) {
                return ['status' => 2050, 'message' => 'Order was not placed with this payment method'];
            }

            return ['order' => $order];
        }

        private function getAllHeaders(): array
        {
            if (function_exists('getallheaders')) {
                $headers = getallheaders();
                if (is_array($headers)) return $headers;
            }

            $headers = [];
            foreach ($_SERVER as $key => $value) {
                if (strncmp($key, 'HTTP_', 5) === 0) {
                    $name = str_replace(
                        ' ',
                        '-',
                        ucwords(strtolower(str_replace('_', ' ', substr($key, 5))))
                    );
                    $headers[$name] = $value;
                }
            }
            return $headers;
        }

        private function getAuthFromResponse($headers)
        {
            if (!array_key_exists('Authorization', $headers)) return false;
            $authStr = $headers['Authorization'];
            if (0 !== stripos($authStr, 'Bearer ')) return false;
            $authStr = sanitize_text_field(str_replace('Bearer ', '', $authStr));
            $authStr = base64_decode($authStr);
            if ($authStr === false) return false;
            $parts   = explode(':', $authStr, 2);
            return (count($parts) === 2) ? $parts : false;
        }

        private function getAuthStr($signature, $pubKey)
        {
            return base64_encode(sprintf('%s:%s', $pubKey, $signature));
        }

        private function generateSignature($input, $secret)
        {
            ksort($input);
            $input = array_map(function ($value) {
                return $value !== false && empty($value) ? null : $value;
            }, $input);
            $input = http_build_query($input);
            return hash_hmac('sha256', $input, $secret);
        }

        private function getRequestHeader($authStr)
        {
            return [
                'Content-Type'  => 'application/x-www-form-urlencoded;charset=UTF-8',
                'Authorization' => sprintf('Bearer %s', $authStr),
            ];
        }

        private function getRequestBody($order_id)
        {
            $order = new WC_Order($order_id);
            $args  = array(
                'order_id'      => $order->get_id(),
                'order_key'     => $order->get_order_key(),
                'amount'        => $order->get_total(),
                'currency'      => strtolower(get_woocommerce_currency()),
                'billing_fname' => sanitize_text_field($order->get_billing_first_name()),
                'billing_lname' => sanitize_text_field($order->get_billing_last_name()),
                'billing_email' => sanitize_email($order->get_billing_email()),
                'redirect_to'   => $order->get_checkout_order_received_url(),
                'cancel_url'    => wc_get_checkout_url(),
                'type'          => 'wp',
                'notify_url'    => home_url('/wc-api/wc_payerurl'),
            );

            $items         = $order->get_items();
            $args['items'] = array_reduce($items, function ($carry, $item) {
                array_push($carry, [
                    'name'  => sanitize_text_field($item->get_name()),
                    'qty'   => $item->get_quantity(),
                    'price' => $item->get_total(),
                ]);
                return $carry;
            }, []);

            return $args;
        }

        private function extractResponseData()
        {
            return [
                'ext_transaction_id'    => $this->getDataFromResponse('ext_transaction_id'),
                'transaction_id'        => $this->getDataFromResponse('transaction_id'),
                'status_code'           => filter_var($this->getDataFromResponse('status_code'), FILTER_VALIDATE_INT),
                'note'                  => $this->getDataFromResponse('note'),
                'confirm_rcv_amnt'      => $this->getDataFromResponse('confirm_rcv_amnt', 0),
                'confirm_rcv_amnt_curr' => strtoupper($this->getDataFromResponse('confirm_rcv_amnt_curr')),
                'coin_rcv_amnt'         => $this->getDataFromResponse('coin_rcv_amnt', 0),
                'coin_rcv_amnt_curr'    => strtoupper($this->getDataFromResponse('coin_rcv_amnt_curr')),
                'txn_time'              => $this->getDataFromResponse('txn_time'),
                'order_id'              => $this->getDataFromResponse('order_id'),
            ];
        }

        /**
         * Reads one field of the Payerurl payment callback (webhook).
         *
         * This is a server-to-server request from Payerurl, not a form in the browser,
         * so a WordPress nonce cannot exist here. The request is authenticated instead
         * by the HMAC-SHA256 signature and public key in the Authorization header,
         * checked in isResponseValid() before any order is changed.
         */
        private function getDataFromResponse($key, $default = '')
        {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Webhook from Payerurl; verified by HMAC signature in isResponseValid().
            return isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : $default;
        }

        private function log($message, $level = 'info')
        {
            self::$logger->log($level, $message, ['source' => 'payerurl']);
        }

        public function testApiCreds()
        {
            // ── Verify nonce ───────────────────────────────────────────
            check_ajax_referer('payerurl-admin-nonce', '_wpnonce');

            // ── Verify capability ──────────────────────────────────────
            if (!current_user_can('manage_woocommerce')) {
                return wp_send_json_error([
                    'message' => __('You do not have permission to perform this action.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                ], 403);
            }

            if (empty($_POST['app_key']) || empty($_POST['secret_key'])) {
                return wp_send_json_error([
                    'message' => __('Add the public and secret key', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                ], 400);
            }

            $app_key    = sanitize_text_field(wp_unslash($_POST['app_key']));
            $secret_key = sanitize_text_field(wp_unslash($_POST['secret_key']));

            $body      = ['test' => $app_key];
            $signature = $this->generateSignature($body, $secret_key);
            $authStr   = $this->getAuthStr($signature, $app_key);

            $args = [
                'timeout' => 45,
                'body'    => $body,
                'headers' => $this->getRequestHeader($authStr),
            ];

            if (!empty($this->enable_log)) {
                $loggable = $args;
                unset($loggable['headers']);
                $this->log(json_encode($loggable));
            }

            $response = wp_remote_post($this->apiVerifyURL, $args);

            if (!empty($this->enable_log)) {
                $loggable_response = is_wp_error($response) ? $response->get_error_message() : wp_remote_retrieve_body($response);
                $this->log($loggable_response);
            }

            if (is_wp_error($response)) {
                return wp_send_json_error([
                    'message' => __('Server error', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                ], 500);
            }

            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (wp_remote_retrieve_response_code($response) !== 200) {
                return wp_send_json_error(['message' => $body['message'] ?? 'Unknown error'], 401);
            }

            return wp_send_json_success();
        }
    }
}