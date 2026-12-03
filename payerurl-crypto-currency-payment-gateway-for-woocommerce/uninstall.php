<?php

/**
 * Uninstall ABC Crypto Checkout: remove the plugin settings.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) exit;

$payerurl_option_name = 'woocommerce_wc_payerurl_gateway_settings';

if (is_multisite()) {
    // Gateway settings are saved per site, so remove them from every site in the network
    $payerurl_site_ids = get_sites(array('fields' => 'ids', 'number' => 0));
    foreach ($payerurl_site_ids as $payerurl_site_id) {
        switch_to_blog($payerurl_site_id);
        delete_option($payerurl_option_name);
        restore_current_blog();
    }
    // Also remove any old network-wide copy
    delete_site_option($payerurl_option_name);
} else {
    delete_option($payerurl_option_name);
}