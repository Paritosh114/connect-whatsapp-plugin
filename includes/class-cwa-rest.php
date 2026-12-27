<?php
/**
 * Store-side lookup REST API for the Connect chatbot.
 *
 * Exposes read-only WooCommerce lookups that Connect's WhatsApp chatbot calls back to, so a
 * shopper can message "where is my order 1234?" or "do you stock brake pads?" and get a live,
 * accurate answer. Protected by a shared lookup secret (generated on the store, entered into
 * Connect). Namespace: /wp-json/cwa/v1/{order-lookup,product-search}.
 */
if (!defined('ABSPATH')) { exit; }

class CWA_Rest {

    public function __construct() {
        add_action('rest_api_init', array($this, 'routes'));
    }

    public function routes() {
        register_rest_route('cwa/v1', '/order-lookup', array(
            'methods'             => array('GET', 'POST'),
            'callback'            => array($this, 'order_lookup'),
            'permission_callback' => array($this, 'check_secret'),
        ));
        register_rest_route('cwa/v1', '/product-search', array(
            'methods'             => array('GET', 'POST'),
            'callback'            => array($this, 'product_search'),
            'permission_callback' => array($this, 'check_secret'),
        ));
    }

    /** Shared-secret gate (constant-time compare). */
    public function check_secret($request) {
        $want = (string) cwa_get('lookup_secret');
        if ($want === '') { return false; }
        $got = (string) ($request->get_param('secret') ?: $request->get_header('x_cwa_secret'));
        return hash_equals($want, $got);
    }

    /* ------------------------------------------------------------- order lookup */

    public function order_lookup($request) {
        if (!class_exists('WooCommerce')) {
            return new WP_REST_Response(array('ok' => false, 'message' => 'WooCommerce inactive'), 200);
        }
        $number = preg_replace('/[^0-9]/', '', (string) $request->get_param('order'));
        $phone  = CWA_API::clean_number($request->get_param('phone'));

        // An order is only ever shown to the phone number it was placed with.
        if ($phone === '') {
            return new WP_REST_Response(array('ok' => true, 'found' => false, 'message' => 'phone required'), 200);
        }
        if ($number === '') { return $this->latest_order_for_phone($phone); }

        $order = wc_get_order((int) $number);
        // Same answer for "no such order" and "not your order", so order numbers can't be probed.
        // ok:true lets the chatbot say "not found".
        if (!$order instanceof WC_Order || !self::same_phone($order->get_billing_phone(), $phone)) {
            return new WP_REST_Response(array('ok' => true, 'found' => false, 'message' => 'not found'), 200);
        }

        return new WP_REST_Response(array('ok' => true, 'found' => true, 'order' => $this->order_payload($order)), 200);
    }

    /** Same number, allowing one side to lack the country code or carry a leading 0. Never true for blanks. */
    protected static function same_phone($a, $b) {
        $a = ltrim(CWA_API::clean_number($a), '0');
        $b = ltrim(CWA_API::clean_number($b), '0');
        if (strlen($a) > strlen($b)) { list($a, $b) = array($b, $a); }
        return strlen($a) >= 8 && substr($b, -strlen($a)) === $a;
    }

    protected function latest_order_for_phone($phone) {
        $order = null;
        $ids = wc_get_orders(array(
            'type'       => 'shop_order',
            'limit'      => 1,
            'orderby'    => 'date',
            'order'      => 'DESC',
            'return'     => 'ids',
            'billing_phone' => $phone, // supported by some setups
        ));
        // Fallback for numbers saved in another format. Every candidate is re-checked against the phone.
        if (empty($ids)) {
            $ids = wc_get_orders(array('type' => 'shop_order', 'limit' => 30, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids'));
        }
        foreach ($ids as $id) {
            $o = wc_get_order($id);
            if ($o && self::same_phone($o->get_billing_phone(), $phone)) { $order = $o; break; }
        }
        if (!$order) {
            return new WP_REST_Response(array('ok' => true, 'found' => false, 'message' => 'no orders for this number'), 200);
        }
        return new WP_REST_Response(array('ok' => true, 'found' => true, 'order' => $this->order_payload($order)), 200);
    }

    protected function order_payload($order) {
        $items = array();
        foreach ($order->get_items() as $item) {
            $items[] = $item->get_quantity() . '× ' . $item->get_name();
        }
        $tracking = '';
        $meta = $order->get_meta('_wc_shipment_tracking_items');
        if (is_array($meta) && !empty($meta)) {
            $first = reset($meta);
            $tracking = $first['custom_tracking_link'] ?? ($first['tracking_number'] ?? '');
        }
        return array(
            'number'   => $order->get_order_number(),
            'status'   => wc_get_order_status_name($order->get_status()),
            'status_key' => $order->get_status(),
            'total'    => html_entity_decode(wp_strip_all_tags(wc_price($order->get_total(), array('currency' => $order->get_currency())))),
            'date'     => $order->get_date_created() ? wc_format_datetime($order->get_date_created()) : '',
            'items'    => implode(', ', $items),
            'payment'  => $order->get_payment_method_title(),
            'tracking' => $tracking,
            'pay_link' => $order->needs_payment() && method_exists($order, 'get_checkout_payment_url') ? $order->get_checkout_payment_url() : '',
            'view_link'=> method_exists($order, 'get_view_order_url') ? $order->get_view_order_url() : '',
        );
    }

    /* ---------------------------------------------------------- product search */

    public function product_search($request) {
        if (!class_exists('WooCommerce')) {
            return new WP_REST_Response(array('ok' => false, 'message' => 'WooCommerce inactive'), 200);
        }
        $q = trim((string) $request->get_param('q'));
        if ($q === '') {
            return new WP_REST_Response(array('ok' => false, 'message' => 'query required'), 200);
        }
        $limit = min(5, max(1, (int) ($request->get_param('limit') ?: 3)));

        $products = wc_get_products(array(
            'status'   => 'publish',
            'limit'    => $limit,
            's'        => $q,
            'orderby'  => 'relevance',
        ));

        $out = array();
        foreach ($products as $p) {
            $out[] = array(
                'name'    => $p->get_name(),
                'price'   => html_entity_decode(wp_strip_all_tags(wc_price($p->get_price()))),
                'in_stock'=> $p->is_in_stock(),
                'stock'   => $p->is_in_stock() ? __('In stock', 'connect-whatsapp') : __('Out of stock', 'connect-whatsapp'),
                'url'     => get_permalink($p->get_id()),
            );
        }

        return new WP_REST_Response(array('ok' => true, 'count' => count($out), 'products' => $out), 200);
    }
}
