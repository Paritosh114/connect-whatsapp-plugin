<?php
/**
 * WooCommerce → WhatsApp automations (via the Connect API).
 *
 * Per-event: each lifecycle event (new order, processing, completed, cancelled, refunded,
 * on-hold, payment-pending reminder, COD confirmation, payment successful, customer welcome,
 * shipment tracking) has its own on/off toggle + message template. The admin can also get an
 * alert on every new order, and every buyer is captured into the leads/CRM table.
 */
if (!defined('ABSPATH')) { exit; }

class CWA_WooCommerce {

    public function __construct() {
        if (!cwa_get('woo_enabled') || !class_exists('WooCommerce')) { return; }

        // New order (fires once when the order is created at checkout).
        add_action('woocommerce_checkout_order_processed', array($this, 'on_new_order'), 20, 1);
        add_action('woocommerce_store_api_checkout_order_processed', array($this, 'on_new_order'), 20, 1); // Blocks checkout

        // Status transitions → processing / completed / on-hold / cancelled / refunded / pending.
        add_action('woocommerce_order_status_changed', array($this, 'on_status_changed'), 20, 4);

        // Payment successful.
        add_action('woocommerce_payment_complete', array($this, 'on_payment_complete'), 20, 1);

        // Customer registration → welcome (only if a phone is known).
        add_action('woocommerce_created_customer', array($this, 'on_customer_created'), 20, 3);

        // Shipment tracking (Advanced Shipment Tracking plugin), if present.
        add_action('ast_tracking_number_added', array($this, 'on_tracking_added'), 20, 1);
    }

    /* ----------------------------------------------------------- event catalog */

    /** Canonical events: key => [label, default template, default-enabled]. */
    public static function events() {
        return array(
            'new_order'        => array(__('New order (received)', 'connect-whatsapp'),        "Hi {customer_name}, we've received your order {order_number} at {site_name}! Total: {order_total}. We'll keep you updated here. 🧾", 1),
            'processing'       => array(__('Order processing', 'connect-whatsapp'),            "Good news {customer_name} — your order {order_number} is now being processed. 🚀", 1),
            'completed'        => array(__('Order completed / delivered', 'connect-whatsapp'), "Your order {order_number} from {site_name} is complete. Thanks for shopping with us! 🙌", 1),
            'onhold'           => array(__('Order on hold', 'connect-whatsapp'),               "Your order {order_number} is on hold while we confirm a few details. We'll update you shortly.", 0),
            'cancelled'        => array(__('Order cancelled', 'connect-whatsapp'),             "Your order {order_number} at {site_name} has been cancelled. If this wasn't expected, just reply here. ", 1),
            'refunded'         => array(__('Order refunded', 'connect-whatsapp'),              "A refund for order {order_number} ({order_total}) has been processed. It can take a few days to reflect. ", 1),
            'pending'          => array(__('Payment pending (reminder)', 'connect-whatsapp'),  "Hi {customer_name}, your order {order_number} ({order_total}) is awaiting payment. Complete it here: {order_pay_link}", 0),
            'cod'              => array(__('COD order (confirmation)', 'connect-whatsapp'),    "Hi {customer_name}, we've received your Cash-on-Delivery order {order_number} ({order_total}). Reply YES to confirm. ✅", 0),
            'payment_complete' => array(__('Payment successful', 'connect-whatsapp'),          "Payment received for order {order_number} — thank you, {customer_name}! 💳", 0),
            'welcome'          => array(__('Customer registration (welcome)', 'connect-whatsapp'), "Welcome to {site_name}, {customer_name}! 🎉 Thanks for creating an account. Reply here anytime you need help.", 0),
            'tracking'         => array(__('Shipment tracking', 'connect-whatsapp'),           "Your order {order_number} has shipped! 📦 Track it here: {tracking_link}", 0),
        );
    }

    protected function event_enabled($key) {
        $events = (array) cwa_get('woo_events', array());
        if (isset($events[$key]['on'])) { return !empty($events[$key]['on']); }
        $cat = self::events();
        return isset($cat[$key]) ? (bool) $cat[$key][2] : false; // fall back to default-enabled
    }

    protected function event_template($key) {
        $events = (array) cwa_get('woo_events', array());
        if (!empty($events[$key]['tpl'])) { return (string) $events[$key]['tpl']; }
        $cat = self::events();
        return isset($cat[$key]) ? $cat[$key][1] : '';
    }

    /* --------------------------------------------------------------- triggers */

    public function on_new_order($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) { return; }

        // COD gets its own confirmation if enabled; otherwise the generic new-order message.
        $isCod = ($order->get_payment_method() === 'cod');
        if ($isCod && $this->event_enabled('cod')) {
            $this->send_to_customer('cod', $order);
        } elseif ($this->event_enabled('new_order')) {
            $this->send_to_customer('new_order', $order);
        }

        $this->notify_admin($order, 'new_order');
        $this->capture_lead($order, 'new_order');
    }

    public function on_status_changed($order_id, $from, $to, $order) {
        if (!$order instanceof WC_Order) { $order = wc_get_order($order_id); }
        if (!$order) { return; }

        $map = array(
            'processing' => 'processing',
            'completed'  => 'completed',
            'on-hold'    => 'onhold',
            'cancelled'  => 'cancelled',
            'refunded'   => 'refunded',
            'pending'    => 'pending',
        );
        if (!isset($map[$to])) { return; }
        $key = $map[$to];
        if ($this->event_enabled($key)) {
            $this->send_to_customer($key, $order);
        }
    }

    public function on_payment_complete($order_id) {
        if (!$this->event_enabled('payment_complete')) { return; }
        $order = wc_get_order($order_id);
        if ($order) { $this->send_to_customer('payment_complete', $order); }
    }

    public function on_customer_created($customer_id, $new_customer_data = array(), $password_generated = false) {
        if (!$this->event_enabled('welcome')) { return; }
        $phone = get_user_meta($customer_id, 'billing_phone', true);
        if (!$phone && is_array($new_customer_data)) {
            $phone = $new_customer_data['billing_phone'] ?? '';
        }
        $phone = CWA_API::clean_number($phone);
        if (!$phone) { return; } // no phone at registration → nothing to send

        $user = get_userdata($customer_id);
        $name = $user ? ($user->first_name ?: $user->display_name) : '';
        $msg = strtr($this->event_template('welcome'), array(
            '{customer_name}' => $name !== '' ? $name : __('there', 'connect-whatsapp'),
            '{site_name}'     => get_bloginfo('name'),
        ));
        (new CWA_API())->send($phone, $msg);
    }

    public function on_tracking_added($order_id) {
        if (!$this->event_enabled('tracking')) { return; }
        $order = wc_get_order($order_id);
        if ($order) { $this->send_to_customer('tracking', $order); }
    }

    /* ----------------------------------------------------------------- senders */

    protected function send_to_customer($key, $order) {
        $phone = CWA_API::clean_number($order->get_billing_phone());
        if (!$phone) { return; }
        $msg = strtr($this->event_template($key), $this->tokens($order));
        (new CWA_API())->send($phone, $msg);
    }

    protected function notify_admin($order, $key) {
        if (!cwa_get('woo_notify_admin')) { return; }
        $admin = CWA_API::clean_number(cwa_get('admin_number'));
        if (!$admin) { return; }
        $msg = strtr(cwa_get('woo_admin_tpl'), $this->tokens($order));
        (new CWA_API())->send($admin, $msg);
    }

    protected function capture_lead($order, $key) {
        CWA_Leads::add(array(
            'name'    => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
            'phone'   => $order->get_billing_phone(),
            'email'   => $order->get_billing_email(),
            'source'  => 'woocommerce',
            'message' => sprintf('Order %s — %s', $order->get_order_number(), $order->get_total()),
            'meta'    => array('order_id' => $order->get_id(), 'event' => $key),
        ));
    }

    /* ------------------------------------------------------------------ tokens */

    protected function tokens($order) {
        return array(
            '{customer_name}'  => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()) ?: __('there', 'connect-whatsapp'),
            '{customer_phone}' => $order->get_billing_phone(),
            '{order_number}'   => $order->get_order_number(),
            '{order_total}'    => html_entity_decode(wp_strip_all_tags(wc_price($order->get_total(), array('currency' => $order->get_currency())))),
            '{order_status}'   => wc_get_order_status_name($order->get_status()),
            '{order_date}'     => $order->get_date_created() ? wc_format_datetime($order->get_date_created()) : '',
            '{payment_method}' => $order->get_payment_method_title(),
            '{order_pay_link}' => method_exists($order, 'get_checkout_payment_url') ? $order->get_checkout_payment_url() : '',
            '{tracking_link}'  => $this->tracking_link($order),
            '{items}'          => $this->items_summary($order),
            '{site_name}'      => get_bloginfo('name'),
        );
    }

    protected function items_summary($order) {
        $parts = array();
        foreach ($order->get_items() as $item) {
            $parts[] = $item->get_quantity() . '× ' . $item->get_name();
        }
        return implode(', ', $parts);
    }

    /** Best-effort tracking link: Advanced Shipment Tracking meta, else order-view URL. */
    protected function tracking_link($order) {
        $items = $order->get_meta('_wc_shipment_tracking_items');
        if (is_array($items) && !empty($items)) {
            $first = reset($items);
            if (!empty($first['custom_tracking_link'])) { return $first['custom_tracking_link']; }
            if (!empty($first['tracking_number'])) { return (string) $first['tracking_number']; }
        }
        return method_exists($order, 'get_view_order_url') ? $order->get_view_order_url() : '';
    }
}
