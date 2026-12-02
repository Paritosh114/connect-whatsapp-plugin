<?php
/**
 * Plugin Name:       Connect by TapCards — WhatsApp
 * Plugin URI:        https://connect.tapcardss.com
 * Description:       Connect your WordPress/WooCommerce site to Connect by TapCards LLC — a floating WhatsApp chat widget, WooCommerce order notifications over WhatsApp, and lead/CRM capture from your forms. Works with any Connect account via its REST API.
 * Version:           1.0.0
 * Author:            TapCards LLC
 * Author URI:        https://tapcards.in
 * License:           GPL-2.0-or-later
 * Text Domain:       connect-whatsapp
 *
 * Multi-tenant: every site enters its own Connect base URL + access token + sender number,
 * so this single plugin works for any Connect by TapCards LLC customer.
 */

if (!defined('ABSPATH')) {
    exit; // No direct access.
}

define('CWA_VERSION', '1.0.0');
define('CWA_FILE', __FILE__);
define('CWA_DIR', plugin_dir_path(__FILE__));
define('CWA_URL', plugin_dir_url(__FILE__));
define('CWA_OPTION', 'cwa_settings');

require_once CWA_DIR . 'includes/class-cwa-api.php';
require_once CWA_DIR . 'includes/class-cwa-leads.php';
require_once CWA_DIR . 'includes/class-cwa-admin.php';
require_once CWA_DIR . 'includes/class-cwa-widget.php';
require_once CWA_DIR . 'includes/class-cwa-woocommerce.php';
require_once CWA_DIR . 'includes/class-cwa-forms.php';
require_once CWA_DIR . 'includes/class-cwa-abandoned.php';
require_once CWA_DIR . 'includes/class-cwa-sync.php';
require_once CWA_DIR . 'includes/class-cwa-rest.php';

/**
 * Default per-event WhatsApp automations, seeded from the WooCommerce event catalog.
 * Returns: [ event_key => ['on' => 0|1, 'tpl' => string] ].
 */
function cwa_default_woo_events() {
    $out = array();
    if (class_exists('CWA_WooCommerce')) {
        foreach (CWA_WooCommerce::events() as $key => $def) {
            $out[$key] = array('on' => (int) $def[2], 'tpl' => $def[1]);
        }
    }
    return $out;
}

/**
 * Default settings (used on activation and as get_option fallback).
 */
function cwa_default_settings() {
    return array(
        'api_base'          => 'https://connect.tapcardss.com',
        'access_token'      => '',
        'instance_id'       => '',
        'admin_number'      => '',
        // Widget
        'widget_enabled'    => 1,
        'widget_number'     => '',
        'widget_message'    => 'Hi! I have a question.',
        'widget_cta'        => 'Chat with us',
        'widget_position'   => 'right',
        'widget_color'      => '#25D366',
        // WooCommerce — per-event automations
        'woo_enabled'       => 0,
        'woo_notify_admin'  => 1,
        'woo_admin_tpl'     => "New order {order_number} — {customer_name} ({customer_phone}) — {order_total}. {items}",
        'woo_events'        => cwa_default_woo_events(),
        // Forms / CRM
        'forms_enabled'     => 1,
        'forms_notify_admin'=> 1,
        'forms_autoreply'   => 0,
        'forms_autoreply_tpl' => "Hi {name}, thanks for reaching out to {site_name}! We've received your message and will reply shortly.",
        // Abandoned-cart recovery
        'ac_enabled'        => 0,
        'ac_delay1'         => 30,    // minutes after cart capture → reminder 1
        'ac_delay2'         => 720,   // 12h → reminder 2
        'ac_delay3'         => 1440,  // 24h → reminder 3
        'ac_msg1'           => "Hi {customer_name}, you left some items in your cart at {site_name} (total {cart_total}). Finish your order here: {recovery_link}",
        'ac_msg2'           => "Still thinking it over, {customer_name}? Your cart at {site_name} is saved — complete it in one tap: {recovery_link}",
        'ac_msg3'           => "Last chance, {customer_name}! Use code {coupon} for a discount on your {site_name} order: {recovery_link}",
        'ac_coupon_enable'  => 1,
        'ac_coupon_type'    => 'percent',  // percent | fixed
        'ac_coupon_amount'  => 10,
        'ac_coupon_days'    => 7,
        'ac_coupon_stage'   => 3,          // which reminder (1-based) carries the coupon
        // Customer → Connect contact sync (for segmentation / targeted campaigns)
        'sync_enabled'      => 0,
        'sync_group'        => 'Shop Customers',
        // Chatbot lookup (store-side REST secret Connect calls back with)
        'lookup_secret'     => '',
    );
}

/**
 * Merged settings accessor.
 */
function cwa_settings() {
    $saved = get_option(CWA_OPTION, array());
    if (!is_array($saved)) {
        $saved = array();
    }
    return wp_parse_args($saved, cwa_default_settings());
}

function cwa_get($key, $fallback = '') {
    $s = cwa_settings();
    return isset($s[$key]) ? $s[$key] : $fallback;
}

/**
 * Activation: seed defaults + create the leads (CRM) table.
 */
function cwa_activate() {
    if (get_option(CWA_OPTION) === false) {
        add_option(CWA_OPTION, cwa_default_settings());
    }
    CWA_Leads::create_table();
    CWA_Abandoned::create_table();
    // Generate the chatbot-lookup secret once, if not already set.
    $s = get_option(CWA_OPTION, array());
    if (is_array($s) && empty($s['lookup_secret'])) {
        $s['lookup_secret'] = function_exists('wp_generate_password') ? wp_generate_password(32, false, false) : bin2hex(random_bytes(16));
        update_option(CWA_OPTION, $s);
    }
}
register_activation_hook(__FILE__, 'cwa_activate');

/**
 * Deactivation: clear the abandoned-cart scan cron.
 */
function cwa_deactivate() {
    CWA_Abandoned::unschedule();
}
register_deactivation_hook(__FILE__, 'cwa_deactivate');

/**
 * Boot the modules.
 */
function cwa_init() {
    load_plugin_textdomain('connect-whatsapp', false, dirname(plugin_basename(__FILE__)) . '/languages');
    new CWA_Admin();
    new CWA_Widget();
    new CWA_WooCommerce();
    new CWA_Forms();
    new CWA_Abandoned();
    new CWA_Sync();
    new CWA_Rest();
}
add_action('plugins_loaded', 'cwa_init');
