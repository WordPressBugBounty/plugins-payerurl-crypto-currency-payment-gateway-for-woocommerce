<?php

/**
 * Plugin Name: ABC Crypto Checkout
 * Plugin URI: https://wordpress.org/plugins/payerurl-crypto-currency-payment-gateway-for-woocommerce/
 * Author: payerurl team
 * Author URI: https://payerurl.com
 * Description: ABC Crypto Checkout is a WooCommerce cryptocurrency payment gateway that lets merchants accept Bitcoin (BTC), Ethereum (ETH), USDT TRC20, USDT ERC20, USDT BEP20, USDC ERC20, USDC BEP20, and Binance Pay — directly into their own crypto wallet. No intermediaries, no KYC, instant settlement.
 * Version:1.9.1
 * License: GPLv3
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: payerurl-crypto-currency-payment-gateway-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Requires Plugins: woocommerce
 * WC requires at least: 5.5
 * WC tested up to: 7.0.4
 */


if (!defined('WPINC')) die("Direct Access Not Allowed");
if (!class_exists('Payerurl')) {
    final class Payerurl
    {
        const version = "1.9.1";
        protected static $_instance = NULL;
        private $valid_currencies = [];

        private function __construct()
        {
        }

        public static function getInstance()
        {
            if (is_null(self::$_instance))
                self::$_instance = new self;
            return self::$_instance;
        }

        private function define_constant()
        {
            if (!defined('PAYERURL'))
                define('PAYERURL', 'https://api-v2.payerurl.com/api');
            if (!defined('PAYERURL_VERSION')) define('PAYERURL_VERSION', self::version);
            if (!defined('PAYERURL_FILE')) define('PAYERURL_FILE', __FILE__);
            if (!defined('PAYERURL_DIR')) define('PAYERURL_DIR', __DIR__);
            if (!defined('PAYERURL_URL')) define('PAYERURL_URL', plugin_dir_url(PAYERURL_FILE));
            if (!defined('PAYERURL_ID')) define('PAYERURL_ID', 'wc_payerurl_gateway');
        }

        public function init()
        {
            $this->define_constant();

            if (!count($this->valid_currencies)) {
                $this->valid_currencies = payerurl_get_valid_currencies();
            }

            add_filter(
                'plugin_action_links_' . plugin_basename(PAYERURL_FILE),
                array($this, 'plugin_action_links')
            );
            add_action('plugins_loaded', array($this, "plugins_loaded"));

            // ── Notify admin whenever the API credentials change ──
            // Hooks the option itself, so it fires for the settings form,
            // the WooCommerce REST API, WP-CLI and any update_option() call.
            $option_name = $this->get_settings_option_name();
            add_action('update_option_' . $option_name, array($this, 'on_settings_updated'), 10, 2);
            add_action('add_option_' . $option_name, array($this, 'on_settings_added'), 10, 2);
        }

        /**
         * Name of the option WooCommerce stores the gateway settings in.
         */
        private function get_settings_option_name()
        {
            return 'woocommerce_' . PAYERURL_ID . '_settings';
        }

        /**
         * Fired by update_option_{option} — only runs when the value actually changed.
         */
        public function on_settings_updated($old_value, $new_value)
        {
            $this->maybe_notify_credentials_change($old_value, $new_value);
        }

        /**
         * Fired by add_option_{option} — first time the settings are saved.
         */
        public function on_settings_added($option, $value)
        {
            $this->maybe_notify_credentials_change(array(), $value);
        }

        private function maybe_notify_credentials_change($old_value, $new_value)
        {
            $old_value = is_array($old_value) ? $old_value : array();
            $new_value = is_array($new_value) ? $new_value : array();

            $fields = array(
                'payerurl_public_key' => __('Public key', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                'payerurl_secret_key' => __('Secret key', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
            );

            $changed = array();
            foreach ($fields as $key => $label) {
                $old = isset($old_value[$key]) ? trim((string) $old_value[$key]) : '';
                $new = isset($new_value[$key]) ? trim((string) $new_value[$key]) : '';
                if ($old !== $new) {
                    $changed[$key] = array('label' => $label, 'old' => $old, 'new' => $new);
                }
            }

            if (empty($changed)) return;

            // Merchant to notify at Payerurl:
            // the OLD public key first (the account whose keys were replaced),
            // otherwise the current one (e.g. only the secret key changed).
            $old_public = isset($old_value['payerurl_public_key']) ? trim((string) $old_value['payerurl_public_key']) : '';
            $new_public = isset($new_value['payerurl_public_key']) ? trim((string) $new_value['payerurl_public_key']) : '';
            $notify_key = $old_public !== '' ? $old_public : $new_public;

            $this->send_credentials_change_email($changed, $notify_key);
        }

        /**
         * Show only the last 4 characters of a key.
         */
        private function mask_key($value)
        {
            if ($value === '') {
                return __('(empty)', 'payerurl-crypto-currency-payment-gateway-for-woocommerce');
            }
            if (strlen($value) <= 4) {
                return '****';
            }
            return '****' . substr($value, -4);
        }

        /**
         * Collect all WordPress admin emails automatically:
         * - the site admin email (Settings → General → Administration Email Address)
         * - the email of every user with the Administrator role
         *   (on multisite, super admins too)
         */
        private function get_admin_recipients()
        {
            $emails = array();

            $site_admin_email = get_option('admin_email');
            if (!empty($site_admin_email)) {
                $emails[] = $site_admin_email;
            }

            $admins = get_users(array(
                'role'   => 'administrator',
                'fields' => array('user_email'),
            ));
            foreach ($admins as $admin) {
                if (!empty($admin->user_email)) {
                    $emails[] = $admin->user_email;
                }
            }

            if (is_multisite()) {
                foreach ((array) get_super_admins() as $login) {
                    $super = get_user_by('login', $login);
                    if ($super && !empty($super->user_email)) {
                        $emails[] = $super->user_email;
                    }
                }
            }

            // Remove duplicates (case-insensitive) and invalid addresses
            $emails = array_map('strtolower', array_map('trim', $emails));
            return array_values(array_unique(array_filter($emails, 'is_email')));
        }

        private function send_credentials_change_email(array $changed, $notify_key = '')
        {
            $site_name = wp_specialchars_decode(get_option('blogname'), ENT_QUOTES);
            $site_url  = home_url('/');

            // Who made the change
            $user = wp_get_current_user();
            if ($user && $user->exists()) {
                $changed_by = sprintf(
                    '%s (username: %s, email: %s, user ID: %d)',
                    $user->display_name,
                    $user->user_login,
                    $user->user_email,
                    $user->ID
                );
            } else {
                $changed_by = __('Unknown — no logged-in user (e.g. WP-CLI, cron or a script)', 'payerurl-crypto-currency-payment-gateway-for-woocommerce');
            }

            // From where
            $ip = 'Unknown';
            if (isset($_SERVER['REMOTE_ADDR'])) {
                $remote = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
                if (filter_var($remote, FILTER_VALIDATE_IP)) $ip = $remote;
            }
            $user_agent = isset($_SERVER['HTTP_USER_AGENT'])
                ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))
                : 'Unknown';

            $time = function_exists('wp_date')
                ? wp_date('Y-m-d H:i:s T')
                : current_time('mysql');

            // What changed — the secret key is NEVER included, not even masked
            $change_lines = array();
            foreach ($changed as $key => $item) {
                if ($key === 'payerurl_secret_key') {
                    if ($item['new'] === '') {
                        $state = __('removed', 'payerurl-crypto-currency-payment-gateway-for-woocommerce');
                    } elseif ($item['old'] === '') {
                        $state = __('added', 'payerurl-crypto-currency-payment-gateway-for-woocommerce');
                    } else {
                        $state = __('changed', 'payerurl-crypto-currency-payment-gateway-for-woocommerce');
                    }
                    $change_lines[] = sprintf(
                        '- %s: %s (value hidden for security)',
                        $item['label'],
                        $state
                    );
                } else {
                    $change_lines[] = sprintf(
                        '- %s: %s  ->  %s',
                        $item['label'],
                        $this->mask_key($item['old']),
                        $this->mask_key($item['new'])
                    );
                }
            }

            $settings_url = admin_url('admin.php?page=wc-settings&tab=checkout&section=' . PAYERURL_ID);

            $subject = sprintf(
            /* translators: %s: site name */
                __('[%s] Payerurl API credentials were changed', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                $site_name
            );

            $message  = __('Hello,', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . "\n\n";
            $message .= sprintf(
                /* translators: 1: site name, 2: site URL */
                    __('The Payerurl API credentials on %1$s (%2$s) have been changed.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                    $site_name,
                    $site_url
                ) . "\n\n";
            $message .= __('What changed:', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . "\n";
            $message .= implode("\n", $change_lines) . "\n\n";
            /* translators: %s: name, username, email and ID of the user who changed the keys */
            $message .= sprintf(__('Changed by: %s', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'), $changed_by) . "\n";
            /* translators: %s: IP address of the user who changed the keys */
            $message .= sprintf(__('IP address: %s', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'), $ip) . "\n";
            /* translators: %s: browser (user agent) of the user who changed the keys */
            $message .= sprintf(__('Browser: %s', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'), $user_agent) . "\n";
            /* translators: %s: date and time of the change */
            $message .= sprintf(__('Time: %s', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'), $time) . "\n\n";
            $message .= __('If you made this change, you can ignore this email.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . "\n\n";
            $message .= __('If you did NOT make this change, your crypto payments may be redirected to someone else. Please immediately:', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . "\n";
            $message .= '1. ' . __('Log in and restore your correct keys:', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . ' ' . $settings_url . "\n";
            $message .= '2. ' . __('Regenerate your keys in the Payerurl dashboard: https://dash.payerurl.com', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . "\n";
            $message .= '3. ' . __('Change your WordPress passwords and review your administrator accounts.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce') . "\n\n";
            $message .= '-- ' . "\n" . 'ABC Crypto Checkout';

            // Recipients: collected automatically from WordPress —
            // the site admin email (Settings → General) + every administrator account.
            $recipients = $this->get_admin_recipients();
            $recipients = apply_filters(
                'payerurl_credentials_change_recipients',
                $recipients,
                array_keys($changed),
                $user
            );
            $recipients = array_values(array_unique(array_filter((array) $recipients, 'is_email')));

            $sent = false;
            if (!empty($recipients)) {
                $sent = wp_mail($recipients, $subject, $message);
            }

            // Audit log (never contains key values)
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->warning(
                    sprintf(
                        'API credentials changed (%s) by %s from IP %s. Notification email %s.',
                        implode(', ', array_keys($changed)),
                        $changed_by,
                        $ip,
                        $sent ? 'sent' : 'NOT sent'
                    ),
                    array('source' => 'payerurl')
                );
            }

            // Notify the merchant through Payerurl as well (their dashboard email)
            $this->notify_payerurl_credentials_changed($notify_key, array(
                'site_name'      => $site_name,
                'site_url'       => $site_url,
                'changed_fields' => implode(', ', wp_list_pluck($changed, 'label')),
                'changed_by'     => ($user && $user->exists())
                    ? sprintf('%s (username: %s)', $user->display_name, $user->user_login)
                    : 'Unknown (no logged-in user)',
                'ip'             => $ip !== 'Unknown' ? $ip : '',
                'user_agent'     => $user_agent,
                'changed_at'     => $time,
            ));

            do_action('payerurl_credentials_changed', array_keys($changed), $user);
        }

        /**
         * Tell Payerurl that the API credentials changed, so the merchant also gets an
         * email at the address registered in their Payerurl account.
         *
         * Waits for the reply (max 5 seconds) so the request is really delivered,
         * and logs the result (WooCommerce → Status → Logs → payerurl).
         * Never sends the secret key.
         */
        private function notify_payerurl_credentials_changed($public_key, array $details)
        {
            $public_key = trim((string) $public_key);
            if ($public_key === '') {
                $this->log_notify('skipped: no public key to notify');
                return;
            }

            $cut = function ($value, $length) {
                $value = (string) $value;
                return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length);
            };

            $body = array(
                'public_key'     => $public_key,
                'site_name'      => $cut($details['site_name'] ?? '', 150),
                'site_url'       => esc_url_raw($details['site_url'] ?? ''),
                'changed_fields' => $cut($details['changed_fields'] ?? '', 255),
                'changed_by'     => $cut($details['changed_by'] ?? '', 255),
                'ip'             => filter_var($details['ip'] ?? '', FILTER_VALIDATE_IP) ? $details['ip'] : '',
                'user_agent'     => $cut($details['user_agent'] ?? '', 255),
                'changed_at'     => $cut($details['changed_at'] ?? '', 50),
            );

            $response = wp_remote_post(PAYERURL . '/api-credentials-changed', array(
                'timeout'  => 5,
                'blocking' => true,   // wait for the reply, so the request is really sent
                'body'     => $body,
                'headers'  => array(
                    'Accept' => 'application/json',
                ),
            ));

            if (is_wp_error($response)) {
                $this->log_notify('failed: ' . $response->get_error_message(), 'warning');
                return;
            }

            $code    = (int) wp_remote_retrieve_response_code($response);
            $message = '';
            $json    = json_decode(wp_remote_retrieve_body($response), true);
            if (is_array($json) && isset($json['message'])) {
                $message = (string) $json['message'];
            }

            $this->log_notify(
                sprintf('HTTP %d%s', $code, $message !== '' ? ' — ' . $message : ''),
                $code === 200 ? 'info' : 'warning'
            );
        }

        /**
         * Write to WooCommerce → Status → Logs (source: payerurl). Never contains keys.
         */
        private function log_notify($text, $level = 'info')
        {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->log($level, 'Payerurl credential-change notification ' . $text, array('source' => 'payerurl'));
            }
        }

        public function admin_init()
        {
            $this->show_admin_notices();
        }

        public function plugins_loaded()
        {
            add_action('admin_init', array($this, 'admin_init'));

            if ($this->is_valid_for_use()) {
                $this->payment_gateway_init();
            } else {
                return;
            }

            if (!is_admin()) {
                add_action('init', array($this, 'frontend_init'));
            } else {
                add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));
            }

            if (is_admin() && defined("DOING_AJAX") && DOING_AJAX) {
                add_action('wp_ajax_test_api_creds', array($this, "testApiCreds"));
            }

            add_action('before_woocommerce_init', array($this, 'payerurl_woocommerce_hpos_init'));
        }

        public function woocommerce_add_payerurl_gateway($methods)
        {
            if ($this->is_valid_for_use()) {
                $methods[] = 'WC_Payerurl';
            }
            return $methods;
        }

        public function payerurl_woocommerce_hpos_init()
        {
            if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
            }
        }

        /**
         * Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry
         */
        public static function woocommerce_payerurl_block_support()
        {
            if (function_exists('woocommerce_store_api_register_update_callback')) {
                woocommerce_store_api_register_update_callback([
                    'namespace' => 'payerurl-payment-blocks',
                    'callback' => function ($data) {
                        if (isset($data['payment_method'])) {
                            WC()->session->set('chosen_payment_method', $data['payment_method']);
                        }
                        WC()->cart->calculate_totals();
                    },
                ]);
            }

            if (class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
                add_action(
                    'woocommerce_blocks_payment_method_type_registration',
                    function ($payment_method_registry) {
                        $payment_method_registry->register(new WC_Gateway_Payerurl_Blocks_Support());
                    }
                );
            }
        }

        public function plugin_action_links($links)
        {
            $action_links = array(
                'settings' => sprintf(
                    '<a href="%s" aria-label="%s">%s</a>',
                    admin_url('admin.php?page=wc-settings&tab=checkout&section=wc_payerurl_gateway'),
                    __('View settings', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                    __('Settings', 'payerurl-crypto-currency-payment-gateway-for-woocommerce')
                ),
            );
            return array_merge($action_links, $links);
        }

        public function admin_enqueue_scripts()
        {
            wp_enqueue_media();

            // Read-only check of which admin page is open (only decides whether to load a script).
            // No data is saved or changed here, so a nonce is not needed.
            // phpcs:disable WordPress.Security.NonceVerification.Recommended
            $page    = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
            $section = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : '';
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            if ($page !== 'wc-settings' || $section !== 'wc_payerurl_gateway') return;

            $file = PAYERURL_DIR . '/assets/js/payerurl-admin-payment-settings.js';
            if (!file_exists($file)) return;

            wp_enqueue_script(
                "payerurl-admin-payment-settings-js",
                PAYERURL_URL . "assets/js/payerurl-admin-payment-settings.js",
                array('jquery', 'wp-util'),
                filemtime($file),
                true
            );
            wp_localize_script(
                "payerurl-admin-payment-settings-js",
                "payerur_obj",
                [
                    'nonce' => wp_create_nonce('payerurl-admin-nonce'),
                    'api_url' => PAYERURL . '/save-company-logo',
                    'user' => $this->getGatewayObj()->payerurl_public_key
                ]
            );
        }

        public function testApiCreds()
        {
            // ✅ Also notify Payerurl when "Test Credentials" is clicked.
            //    Runs BEFORE the test, because the gateway's testApiCreds() ends the
            //    request with wp_send_json() — nothing after it would run.
            //    Only for a valid request (nonce + permission), so it can't be triggered by others.
            //    The nonce + permission check is done inside notify_on_test_credentials().
            $this->notify_on_test_credentials();

            $payerurl_gateway = $this->getGatewayObj();
            return $payerurl_gateway->testApiCreds();
        }

        /**
         * "Test Credentials" button → notify Payerurl.
         * Notifies the SAVED public key first (the account that could be replaced),
         * otherwise the public key that is being tested. Never sends the secret key.
         */
        private function notify_on_test_credentials()
        {
            // Only for a valid request (nonce + permission), so it can't be triggered by others
            if (!check_ajax_referer('payerurl-admin-nonce', '_wpnonce', false)) {
                return;
            }
            if (!current_user_can('manage_woocommerce')) {
                return;
            }

            $tested_key = isset($_POST['app_key'])
                ? trim(sanitize_text_field(wp_unslash($_POST['app_key'])))
                : '';

            $saved_key = '';
            $gateway   = $this->getGatewayObj();
            if ($gateway && !empty($gateway->payerurl_public_key)) {
                $saved_key = trim((string) $gateway->payerurl_public_key);
            }

            $notify_key = $saved_key !== '' ? $saved_key : $tested_key;
            if ($notify_key === '') {
                $this->log_notify('skipped (test credentials): no public key');
                return;
            }

            $user = wp_get_current_user();

            $ip = '';
            if (isset($_SERVER['REMOTE_ADDR'])) {
                $remote = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
                if (filter_var($remote, FILTER_VALIDATE_IP)) $ip = $remote;
            }

            $what = ($saved_key !== '' && $tested_key !== '' && $tested_key !== $saved_key)
                ? __('API credentials tested with a DIFFERENT public key (Test Credentials button)', 'payerurl-crypto-currency-payment-gateway-for-woocommerce')
                : __('API credentials tested (Test Credentials button)', 'payerurl-crypto-currency-payment-gateway-for-woocommerce');

            $this->notify_payerurl_credentials_changed($notify_key, array(
                'site_name'      => wp_specialchars_decode(get_option('blogname'), ENT_QUOTES),
                'site_url'       => home_url('/'),
                'changed_fields' => $what,
                'changed_by'     => ($user && $user->exists())
                    ? sprintf('%s (username: %s)', $user->display_name, $user->user_login)
                    : 'Unknown (no logged-in user)',
                'ip'             => $ip,
                'user_agent'     => isset($_SERVER['HTTP_USER_AGENT'])
                    ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))
                    : '',
                'changed_at'     => function_exists('wp_date') ? wp_date('Y-m-d H:i:s T') : current_time('mysql'),
            ));
        }

        public function frontend_init()
        {
            $payerurl = $this->getGatewayObj();
            add_action('woocommerce_cart_calculate_fees', array($payerurl, 'add_payerurl_fee'));
            add_action('woocommerce_cart_calculate_fees', array($payerurl, 'add_payerurl_discount'));

            $file = PAYERURL_DIR . '/assets/js/payerurl-checkout.js';
            if (!file_exists($file)) return;

            wp_enqueue_script(
                "payerurl-checkout-js",
                PAYERURL_URL . "assets/js/payerurl-checkout.js",
                array('jquery'),
                filemtime($file),
                true
            );
        }

        public function is_valid_for_use()
        {
            return $this->is_woocommerce_active() && $this->is_currency_valid();
        }

        public function woocommerce_required_notice()
        {
            printf(
                '<div class="error"><p>%s</p></div>',
                esc_html__(
                    'ABC Crypto Checkout plugin requires WooCommerce. Please make sure it is installed and activated.',
                    'payerurl-crypto-currency-payment-gateway-for-woocommerce'
                )
            );
        }

        public function woocommerce_currency_notice()
        {
            printf(
                '<div class="error"><p>%s</p></div>',
                esc_html(
                    sprintf(
                    /* translators: %s: shop currency code, e.g. USD */
                        __('Your shop currency %s is not supported by the ABC Crypto Checkout plugin.', 'payerurl-crypto-currency-payment-gateway-for-woocommerce'),
                        get_woocommerce_currency()
                    )
                )
            );
        }

        private function getGatewayObj()
        {
            return WC()->payment_gateways->payment_gateways()[PAYERURL_ID];
        }

        private function payment_gateway_init()
        {
            include_once 'class-payerurl-gateway.php';
            include_once 'class-payerurl-gateway-blocks.php';
            add_filter('woocommerce_payment_gateways', array($this, 'woocommerce_add_payerurl_gateway'));
            add_action('woocommerce_blocks_loaded', array($this, 'woocommerce_payerurl_block_support'));
        }

        private function show_admin_notices()
        {
            if (!$this->is_woocommerce_active()) {
                add_action('admin_notices', array($this, 'woocommerce_required_notice'));
                return;
            }

            if (!$this->is_currency_valid()) {
                add_action('admin_notices', array($this, 'woocommerce_currency_notice'));
            }
        }

        private function is_woocommerce_active()
        {
            return class_exists('WC_Payment_Gateway', false);
        }

        private function is_currency_valid()
        {
            return in_array(get_woocommerce_currency(), $this->valid_currencies, true);
        }
    }
}

if (!function_exists('payerurl_get_valid_currencies')) {
    function payerurl_get_valid_currencies()
    {
        return [
            "USD", "AED", "ARS", "AUD", "BHD", "BRL", "CAD", "COP", "CLP", "CNY", "CZK", "EUR", "GBP", "HKD", "IDR", "INR", "JPY", "KRW", "KWD", "LKR", "MMK", "MXN", "MYR", "NGN", "PHP", "PKR", "PLN", "PYG", "RUB", "SAR", "SEK", "SGD", "THB", "TRY", "TWD", "UAH", "VND", "ZAR", "BTC", "ETH", "LTC", "BCH", "BNB", "XRP", "XLM", "DOT", "XDR", "EOS", "LINK", "YFI", "XAG", "XAU", "BITS", "SATS", "USDT", "FJD", "LVL", "SCR", "CDF", "BBD", "HNL", "UGX", "SDG", "IQD", "GMD", "FKP", "XOF", "GNF", "MZN", "QAR", "IRR", "LYD", "ISK", "PAB", "CHF", "HRK", "DJF", "KYD", "SHP", "TJS", "DKK", "BGN", "ZWL", "HTG", "KZT", "AFN", "HUF", "BIF", "NAD", "SKK", "TMM", "GTQ", "TND", "SLL", "DOP", "MAD", "PGK", "ERN", "BMD", "ETB", "SOS", "LAK", "BND", "BOB", "MDL", "AMD", "LBP", "RON", "CRC", "TTD", "NIO", "PNG", "CUC", "BSD", "CUP", "RSD", "UYU", "OMR", "KES", "BTN", "SVC", "UZS", "MKD", "DZD", "LIT", "XAF", "TZS", "KHR", "BWP", "RWF", "NOK", "SYP", "XCD", "SZL", "YER", "NPR", "MNT", "BYR", "BZD", "MOP", "KMF", "GEL", "AZN", "UAH", "MRU", "JMD", "GGP", "VEF", "LRD", "MTL", "VES", "ZMW", "ILS", "ILV", "GHS", "KPW", "JOD", "GUSD", "LSL", "EEK", "MUR", "IMP", "GIP", "LTL", "MVR", "SBD", "MWK", "EGP", "NZD"
        ];
    }
}

if (!function_exists('payerurl')) {
    function payerurl()
    {
        $payerurl = Payerurl::getInstance();
        $payerurl->init();
        return $payerurl;
    }
}

$GLOBALS['payerurl'] = payerurl();