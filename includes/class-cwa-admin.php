<?php
/**
 * Admin settings UI + AJAX (test connection, test send) + leads page.
 */
if (!defined('ABSPATH')) { exit; }

class CWA_Admin {

    public function __construct() {
        add_action('admin_menu', array($this, 'menu'));
        add_action('admin_enqueue_scripts', array($this, 'assets'));
        add_action('admin_post_cwa_save', array($this, 'save'));
        add_action('admin_post_cwa_export_leads', array($this, 'export_leads'));
        add_action('wp_ajax_cwa_test_connection', array($this, 'ajax_test_connection'));
        add_action('wp_ajax_cwa_test_send', array($this, 'ajax_test_send'));
        add_filter('plugin_action_links_' . plugin_basename(CWA_FILE), array($this, 'action_links'));
    }

    public function action_links($links) {
        $url = admin_url('admin.php?page=connect-whatsapp');
        array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'connect-whatsapp') . '</a>');
        return $links;
    }

    public function menu() {
        add_menu_page(
            __('Connect WhatsApp', 'connect-whatsapp'),
            __('Connect WhatsApp', 'connect-whatsapp'),
            'manage_options',
            'connect-whatsapp',
            array($this, 'render_settings'),
            'dashicons-whatsapp',
            58
        );
        add_submenu_page('connect-whatsapp', __('Settings', 'connect-whatsapp'), __('Settings', 'connect-whatsapp'), 'manage_options', 'connect-whatsapp', array($this, 'render_settings'));
        add_submenu_page('connect-whatsapp', __('Leads / CRM', 'connect-whatsapp'), __('Leads / CRM', 'connect-whatsapp'), 'manage_options', 'connect-whatsapp-leads', array($this, 'render_leads'));
        add_submenu_page('connect-whatsapp', __('Abandoned Carts', 'connect-whatsapp'), __('Abandoned Carts', 'connect-whatsapp'), 'manage_options', 'connect-whatsapp-carts', array($this, 'render_abandoned'));
    }

    public function assets($hook) {
        if (strpos($hook, 'connect-whatsapp') === false) { return; }
        wp_enqueue_style('cwa-admin', CWA_URL . 'assets/css/admin.css', array(), CWA_VERSION);
        wp_enqueue_script('cwa-admin', CWA_URL . 'assets/js/admin.js', array('jquery'), CWA_VERSION, true);
        wp_localize_script('cwa-admin', 'CWA', array(
            'ajax'  => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('cwa_ajax'),
        ));
    }

    /** Persist settings. */
    public function save() {
        if (!current_user_can('manage_options') || !check_admin_referer('cwa_save')) {
            wp_die(esc_html__('Permission denied.', 'connect-whatsapp'));
        }
        $in = isset($_POST['cwa']) && is_array($_POST['cwa']) ? wp_unslash($_POST['cwa']) : array();
        $d  = cwa_default_settings();
        $out = array(
            'api_base'            => esc_url_raw(trim($in['api_base'] ?? $d['api_base'])),
            'access_token'        => sanitize_text_field($in['access_token'] ?? ''),
            'instance_id'         => sanitize_text_field($in['instance_id'] ?? ''),
            'admin_number'        => CWA_API::clean_number($in['admin_number'] ?? ''),
            'widget_enabled'      => empty($in['widget_enabled']) ? 0 : 1,
            'widget_number'       => CWA_API::clean_number($in['widget_number'] ?? ''),
            'widget_message'      => sanitize_text_field($in['widget_message'] ?? ''),
            'widget_cta'          => sanitize_text_field($in['widget_cta'] ?? ''),
            'widget_position'     => in_array(($in['widget_position'] ?? 'right'), array('left', 'right'), true) ? $in['widget_position'] : 'right',
            'widget_color'        => sanitize_hex_color($in['widget_color'] ?? '#25D366') ?: '#25D366',
            'woo_enabled'         => empty($in['woo_enabled']) ? 0 : 1,
            'woo_notify_admin'    => empty($in['woo_notify_admin']) ? 0 : 1,
            'woo_admin_tpl'       => sanitize_textarea_field($in['woo_admin_tpl'] ?? $d['woo_admin_tpl']),
            'woo_events'          => $this->sanitize_woo_events($in['woo_ev'] ?? array()),
            'forms_enabled'       => empty($in['forms_enabled']) ? 0 : 1,
            'forms_notify_admin'  => empty($in['forms_notify_admin']) ? 0 : 1,
            'forms_autoreply'     => empty($in['forms_autoreply']) ? 0 : 1,
            'forms_autoreply_tpl' => sanitize_textarea_field($in['forms_autoreply_tpl'] ?? $d['forms_autoreply_tpl']),
            // Abandoned-cart recovery
            'ac_enabled'          => empty($in['ac_enabled']) ? 0 : 1,
            'ac_delay1'           => max(1, (int) ($in['ac_delay1'] ?? $d['ac_delay1'])),
            'ac_delay2'           => max(0, (int) ($in['ac_delay2'] ?? $d['ac_delay2'])),
            'ac_delay3'           => max(0, (int) ($in['ac_delay3'] ?? $d['ac_delay3'])),
            'ac_msg1'             => sanitize_textarea_field($in['ac_msg1'] ?? $d['ac_msg1']),
            'ac_msg2'             => sanitize_textarea_field($in['ac_msg2'] ?? $d['ac_msg2']),
            'ac_msg3'             => sanitize_textarea_field($in['ac_msg3'] ?? $d['ac_msg3']),
            'ac_coupon_enable'    => empty($in['ac_coupon_enable']) ? 0 : 1,
            'ac_coupon_type'      => in_array(($in['ac_coupon_type'] ?? 'percent'), array('percent', 'fixed'), true) ? $in['ac_coupon_type'] : 'percent',
            'ac_coupon_amount'    => max(0, (float) ($in['ac_coupon_amount'] ?? $d['ac_coupon_amount'])),
            'ac_coupon_days'      => max(1, (int) ($in['ac_coupon_days'] ?? $d['ac_coupon_days'])),
            'ac_coupon_stage'     => max(1, min(3, (int) ($in['ac_coupon_stage'] ?? $d['ac_coupon_stage']))),
            // Customer → Connect contact sync
            'sync_enabled'        => empty($in['sync_enabled']) ? 0 : 1,
            'sync_group'          => sanitize_text_field($in['sync_group'] ?? $d['sync_group']),
            // Chatbot lookup secret: keep existing, or regenerate on request, or seed if empty.
            'lookup_secret'       => $this->resolve_lookup_secret($in),
        );
        update_option(CWA_OPTION, $out);
        wp_safe_redirect(add_query_arg(array('page' => 'connect-whatsapp', 'saved' => 1), admin_url('admin.php')));
        exit;
    }

    /** Keep the lookup secret stable; regenerate only when asked; seed if missing. */
    protected function resolve_lookup_secret($in) {
        $current = (string) cwa_get('lookup_secret');
        if (!empty($in['regen_lookup_secret']) || $current === '') {
            return function_exists('wp_generate_password') ? wp_generate_password(32, false, false) : bin2hex(random_bytes(16));
        }
        return $current;
    }

    /** Build the woo_events setting from posted per-event toggles + templates. */
    protected function sanitize_woo_events($posted) {
        $posted = is_array($posted) ? $posted : array();
        $out = array();
        foreach (CWA_WooCommerce::events() as $key => $def) {
            $row = isset($posted[$key]) && is_array($posted[$key]) ? $posted[$key] : array();
            $tpl = isset($row['tpl']) ? sanitize_textarea_field(wp_unslash($row['tpl'])) : $def[1];
            if (trim($tpl) === '') { $tpl = $def[1]; }
            $out[$key] = array(
                'on'  => empty($row['on']) ? 0 : 1,
                'tpl' => $tpl,
            );
        }
        return $out;
    }

    public function ajax_test_connection() {
        check_ajax_referer('cwa_ajax', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => 'Denied')); }
        $api = new CWA_API(esc_url_raw($_POST['base'] ?? ''), sanitize_text_field($_POST['token'] ?? ''), 'x');
        $res = $api->accounts();
        if (is_wp_error($res)) { wp_send_json_error(array('message' => $res->get_error_message())); }
        wp_send_json_success(array('accounts' => isset($res['data']) ? $res['data'] : array()));
    }

    public function ajax_test_send() {
        check_ajax_referer('cwa_ajax', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => 'Denied')); }
        $api = new CWA_API();
        $to  = sanitize_text_field($_POST['to'] ?? '');
        $res = $api->send($to, __('Test message from your WordPress site via Connect by TapCards LLC.', 'connect-whatsapp'));
        if (is_wp_error($res)) { wp_send_json_error(array('message' => $res->get_error_message())); }
        wp_send_json_success(array('message' => __('Sent!', 'connect-whatsapp')));
    }

    public function export_leads() {
        if (!current_user_can('manage_options') || !check_admin_referer('cwa_export')) {
            wp_die(esc_html__('Permission denied.', 'connect-whatsapp'));
        }
        CWA_Leads::export_csv();
    }

    public function render_settings() {
        if (!current_user_can('manage_options')) { return; }
        $s = cwa_settings();
        $woo_statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : array();
        include CWA_DIR . 'views/settings.php';
    }

    public function render_leads() {
        if (!current_user_can('manage_options')) { return; }
        $leads = CWA_Leads::all();
        $count = CWA_Leads::count();
        include CWA_DIR . 'views/leads.php';
    }

    public function render_abandoned() {
        if (!current_user_can('manage_options')) { return; }
        $stats = CWA_Abandoned::stats();
        $carts = CWA_Abandoned::recent();
        include CWA_DIR . 'views/abandoned.php';
    }
}
