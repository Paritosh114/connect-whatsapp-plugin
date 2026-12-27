<?php
/**
 * Abandoned-cart recovery over WhatsApp (via the Connect API).
 *
 * Flow: capture the shopper's phone + a cart snapshot at checkout → if no order is
 * placed within the configured delay(s), send timed WhatsApp reminders (optionally with
 * a one-time coupon + a one-click recovery link) → stop the moment they purchase, and
 * record the recovered order + revenue.
 *
 * Storage: {$prefix}cwa_abandoned_carts, one row per WooCommerce session.
 */
if (!defined('ABSPATH')) { exit; }

class CWA_Abandoned {

    const CRON_HOOK = 'cwa_abandoned_scan';
    const RECOVER_QV = 'cwa_recover';

    public function __construct() {
        // Always-on: recovery link handler + recovered-order detection (so links keep working
        // even if new reminders are paused), but only when WooCommerce is present.
        if (!class_exists('WooCommerce')) { return; }

        add_action('init', array($this, 'maybe_recover'));
        add_action('woocommerce_before_checkout_form', array($this, 'apply_pending_coupon'), 5);
        add_action('woocommerce_checkout_order_processed', array($this, 'mark_recovered'), 20, 1);
        add_action('woocommerce_payment_complete', array($this, 'mark_recovered_by_order'), 20, 1);

        // The custom interval + scan handler are ALWAYS registered while the plugin is active,
        // so the 'cwa_5min' schedule always resolves (otherwise a lingering event logs
        // "invalid_schedule" every cron tick after the feature is turned off).
        add_filter('cron_schedules', array($this, 'cron_interval'));
        add_action(self::CRON_HOOK, array($this, 'scan'));

        if (cwa_get('ac_enabled')) {
            // Capture at checkout.
            add_action('wp_enqueue_scripts', array($this, 'enqueue_capture'));
            add_action('wp_ajax_cwa_track_cart', array($this, 'ajax_track'));
            add_action('wp_ajax_nopriv_cwa_track_cart', array($this, 'ajax_track'));
            if (!wp_next_scheduled(self::CRON_HOOK)) {
                wp_schedule_event(time() + 300, 'cwa_5min', self::CRON_HOOK);
            }
        } elseif (wp_next_scheduled(self::CRON_HOOK)) {
            // Disabled → stop the scan cron so it doesn't linger (scan() also no-ops when off).
            self::unschedule();
        }
    }

    /* ------------------------------------------------------------------ table */

    public static function create_table() {
        global $wpdb;
        $table = $wpdb->prefix . 'cwa_abandoned_carts';
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            session_key VARCHAR(64) NOT NULL DEFAULT '',
            token VARCHAR(40) NOT NULL DEFAULT '',
            name VARCHAR(190) NOT NULL DEFAULT '',
            phone VARCHAR(32) NOT NULL DEFAULT '',
            email VARCHAR(190) NOT NULL DEFAULT '',
            cart LONGTEXT NULL,
            total DECIMAL(18,2) NOT NULL DEFAULT 0,
            currency VARCHAR(8) NOT NULL DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            reminders TINYINT UNSIGNED NOT NULL DEFAULT 0,
            coupon_code VARCHAR(64) NOT NULL DEFAULT '',
            order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
            updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
            last_reminder_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY session_key (session_key),
            KEY token (token),
            KEY status (status)
        ) {$charset};";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    protected static function table() {
        global $wpdb;
        return $wpdb->prefix . 'cwa_abandoned_carts';
    }

    public static function unschedule() {
        $ts = wp_next_scheduled(self::CRON_HOOK);
        if ($ts) { wp_unschedule_event($ts, self::CRON_HOOK); }
    }

    public function cron_interval($schedules) {
        $schedules['cwa_5min'] = array('interval' => 300, 'display' => __('Every 5 minutes (Connect)', 'connect-whatsapp'));
        return $schedules;
    }

    /* --------------------------------------------------------------- capture */

    public function enqueue_capture() {
        if (!function_exists('is_checkout') || !is_checkout()) { return; }
        // Lightweight inline script: on phone blur, snapshot the cart server-side.
        $handle = 'jquery';
        $ajax = admin_url('admin-ajax.php');
        $nonce = wp_create_nonce('cwa_track');
        $js = "(function($){function cwaTrack(){var p=$('#billing_phone').val()||'';if(p.replace(/\\D/g,'').length<8)return;" .
              "$.post('" . esc_js($ajax) . "',{action:'cwa_track_cart',nonce:'" . esc_js($nonce) . "'," .
              "phone:p,name:($('#billing_first_name').val()||'')+' '+($('#billing_last_name').val()||'')," .
              "email:$('#billing_email').val()||''});}" .
              "$(document).on('blur change','#billing_phone,#billing_email,#billing_first_name,#billing_last_name',cwaTrack);})(jQuery);";
        wp_add_inline_script($handle, $js);
    }

    public function ajax_track() {
        if (!check_ajax_referer('cwa_track', 'nonce', false)) { wp_send_json_error(); }
        if (!function_exists('WC') || !WC()->cart || WC()->cart->is_empty()) { wp_send_json_error(); }

        $phone = CWA_API::clean_number($_POST['phone'] ?? '');
        if (strlen($phone) < 8) { wp_send_json_error(); }

        $name  = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $sess  = $this->session_key();

        $cart = array();
        foreach (WC()->cart->get_cart() as $item) {
            $cart[] = array(
                'product_id'   => (int) ($item['product_id'] ?? 0),
                'variation_id' => (int) ($item['variation_id'] ?? 0),
                'quantity'     => (int) ($item['quantity'] ?? 1),
                'variation'    => isset($item['variation']) && is_array($item['variation']) ? $item['variation'] : array(),
            );
        }

        global $wpdb;
        $table = self::table();
        $now = current_time('mysql');
        $existing = $wpdb->get_row($wpdb->prepare("SELECT id, status FROM {$table} WHERE session_key = %s ORDER BY id DESC LIMIT 1", $sess));

        $data = array(
            'name'       => trim($name),
            'phone'      => $phone,
            'email'      => $email,
            'cart'       => wp_json_encode($cart),
            'total'      => (float) WC()->cart->get_total('edit'),
            'currency'   => get_woocommerce_currency(),
            'updated_at' => $now,
        );

        if ($existing && $existing->status === 'pending') {
            $wpdb->update($table, $data, array('id' => $existing->id));
        } elseif (!$existing) {
            $data['session_key'] = $sess;
            $data['token'] = wp_generate_password(24, false, false);
            $data['status'] = 'pending';
            $data['created_at'] = $now;
            $wpdb->insert($table, $data);
        }
        wp_send_json_success();
    }

    protected function session_key() {
        if (function_exists('WC') && WC()->session) {
            $c = WC()->session->get_customer_id();
            if ($c) { return substr((string) $c, 0, 64); }
        }
        return substr(md5((is_user_logged_in() ? get_current_user_id() : '') . ($_COOKIE['woocommerce_cart_hash'] ?? wp_get_session_token())), 0, 64);
    }

    /* ----------------------------------------------------------------- scan */

    /** Seconds since a stored site-local datetime. Rows are saved in the store's own timezone, time() is UTC. */
    protected static function seconds_since($local) {
        return time() - strtotime(get_gmt_from_date($local) . ' UTC');
    }

    public function scan() {
        if (!cwa_get('ac_enabled')) { return; }
        global $wpdb;
        $table = self::table();

        $delays = $this->delays();          // minutes per stage, e.g. [30, 720, 1440]
        $maxStage = count($delays);
        if ($maxStage === 0) { return; }

        // Pending carts with a phone that still owe at least one reminder.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE status = 'pending' AND phone <> '' AND reminders < %d ORDER BY id ASC LIMIT 50",
            $maxStage
        ));
        if (!$rows) { return; }

        $api = new CWA_API();
        foreach ($rows as $row) {
            $stage = (int) $row->reminders;          // 0-based: next reminder to send
            if (!isset($delays[$stage])) { continue; }

            $ageMin = self::seconds_since($row->created_at) / 60;
            if ($ageMin < $delays[$stage]) { continue; } // not due yet

            // Guard: never two reminders in the same scan window.
            if ($row->last_reminder_at && self::seconds_since($row->last_reminder_at) < 300) { continue; }

            $coupon = '';
            if ($this->coupon_stage() === ($stage + 1)) {
                $coupon = $this->make_coupon($row);
            }

            $msg = $this->fill($this->template($stage), $row, $coupon);
            $res = $api->send($row->phone, $msg);

            $update = array(
                'reminders'        => $stage + 1,
                'last_reminder_at' => current_time('mysql'),
                'updated_at'       => current_time('mysql'),
            );
            if ($coupon) { $update['coupon_code'] = $coupon; }
            // On a hard send error, still advance the stage so one bad number can't wedge the queue,
            // but leave a trace in the row's status note via the log.
            if (is_wp_error($res)) {
                error_log('[CWA abandoned] send failed to ' . $row->phone . ': ' . $res->get_error_message());
            }
            $wpdb->update($table, $update, array('id' => $row->id));
        }
    }

    /* ------------------------------------------------------------- recovery */

    /** ?cwa_recover=TOKEN → restore the cart and bounce to checkout. */
    public function maybe_recover() {
        $token = isset($_GET[self::RECOVER_QV]) ? sanitize_text_field(wp_unslash($_GET[self::RECOVER_QV])) : '';
        if ($token === '' || !function_exists('WC') || !WC()->cart) { return; }

        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE token = %s LIMIT 1", $token));
        if (!$row) { return; }

        $cart = json_decode((string) $row->cart, true);
        if (is_array($cart)) {
            WC()->cart->empty_cart();
            foreach ($cart as $item) {
                $pid = (int) ($item['product_id'] ?? 0);
                if (!$pid) { continue; }
                WC()->cart->add_to_cart(
                    $pid,
                    max(1, (int) ($item['quantity'] ?? 1)),
                    (int) ($item['variation_id'] ?? 0),
                    isset($item['variation']) && is_array($item['variation']) ? $item['variation'] : array()
                );
            }
        }
        // Remember which cart this is, so a completed order maps back even for guests;
        // and stash the coupon to auto-apply when the checkout form loads.
        if (WC()->session) {
            WC()->session->set('cwa_cart_id', (int) $row->id);
            if ($row->coupon_code) { WC()->session->set('cwa_apply_coupon', $row->coupon_code); }
        }

        wp_safe_redirect(wc_get_checkout_url());
        exit;
    }

    /** Auto-apply the recovery coupon stashed by maybe_recover(). */
    public function apply_pending_coupon() {
        if (!function_exists('WC') || !WC()->session || !WC()->cart) { return; }
        $code = WC()->session->get('cwa_apply_coupon');
        if (!$code) { return; }
        if (!WC()->cart->has_discount($code)) { WC()->cart->apply_coupon($code); }
        WC()->session->set('cwa_apply_coupon', null);
    }

    /** Fired when an order is placed from checkout. */
    public function mark_recovered($order_id) {
        global $wpdb;
        $table = self::table();
        $order = wc_get_order($order_id);
        if (!$order) { return; }

        $id = (WC()->session) ? (int) WC()->session->get('cwa_cart_id') : 0;
        $row = null;
        if ($id) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
        }
        if (!$row) {
            $phone = CWA_API::clean_number($order->get_billing_phone());
            if ($phone) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$table} WHERE phone = %s AND status = 'pending' ORDER BY id DESC LIMIT 1",
                    $phone
                ));
            }
        }
        if ($row && $row->status === 'pending') {
            $wpdb->update($table, array(
                'status'     => 'recovered',
                'order_id'   => (int) $order_id,
                'updated_at' => current_time('mysql'),
            ), array('id' => $row->id));
        }
    }

    public function mark_recovered_by_order($order_id) {
        $this->mark_recovered($order_id);
    }

    /* -------------------------------------------------------------- coupons */

    protected function make_coupon($row) {
        if (!cwa_get('ac_coupon_enable') || !class_exists('WC_Coupon')) { return ''; }
        $amount = (float) cwa_get('ac_coupon_amount', 10);
        if ($amount <= 0) { return ''; }
        $type = cwa_get('ac_coupon_type', 'percent') === 'fixed' ? 'fixed_cart' : 'percent';
        $code = 'COMEBACK' . strtoupper(wp_generate_password(5, false, false));

        $coupon = new WC_Coupon();
        $coupon->set_code($code);
        $coupon->set_discount_type($type);
        $coupon->set_amount($amount);
        $coupon->set_individual_use(true);
        $coupon->set_usage_limit(1);
        $days = max(1, (int) cwa_get('ac_coupon_days', 7));
        $coupon->set_date_expires(time() + $days * DAY_IN_SECONDS);
        $coupon->set_description('Auto cart-recovery coupon (Connect)');
        $coupon->save();
        return $code;
    }

    /* ------------------------------------------------------------ templates */

    protected function delays() {
        $out = array();
        foreach (array('ac_delay1', 'ac_delay2', 'ac_delay3') as $k) {
            $v = (int) cwa_get($k, 0);
            if ($v > 0) { $out[] = $v; }
        }
        return $out; // stage index → minutes
    }

    protected function template($stage) {
        $map = array(0 => 'ac_msg1', 1 => 'ac_msg2', 2 => 'ac_msg3');
        return cwa_get($map[$stage] ?? 'ac_msg1');
    }

    protected function coupon_stage() {
        return (int) cwa_get('ac_coupon_stage', 3); // which reminder (1-based) carries the coupon
    }

    protected function fill($tpl, $row, $coupon = '') {
        $link = add_query_arg(self::RECOVER_QV, $row->token, home_url('/'));
        $total = $row->total;
        if (function_exists('wc_price')) {
            $total = html_entity_decode(wp_strip_all_tags(wc_price($row->total, array('currency' => $row->currency))));
        }
        return strtr((string) $tpl, array(
            '{customer_name}' => trim($row->name) !== '' ? trim($row->name) : __('there', 'connect-whatsapp'),
            '{cart_total}'    => $total,
            '{recovery_link}' => $link,
            '{coupon}'        => $coupon,
            '{site_name}'     => get_bloginfo('name'),
        ));
    }

    /* ------------------------------------------------------------- reporting */

    public static function stats() {
        global $wpdb;
        $t = self::table();
        $pending   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE status='pending'");
        $recovered = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE status='recovered'");
        $revenue   = (float) $wpdb->get_var("SELECT COALESCE(SUM(total),0) FROM {$t} WHERE status='recovered'");
        $total     = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t}");
        $rate      = $total > 0 ? round(($recovered / max(1, $total)) * 100, 1) : 0;
        return compact('pending', 'recovered', 'revenue', 'total', 'rate');
    }

    public static function recent($limit = 100) {
        global $wpdb;
        $t = self::table();
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} ORDER BY id DESC LIMIT %d", $limit));
    }
}
