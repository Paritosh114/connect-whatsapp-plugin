<?php
/**
 * WooCommerce customer → Connect contact sync.
 *
 * Pushes each customer (keyed by WhatsApp phone) plus their aggregated order stats
 * (order_count, total_spent, first/last order, payment methods, product categories)
 * into Connect's contacts-ingest API, so contacts auto-populate and can be segmented
 * for targeted bulk campaigns. Runs on order events and via a one-click backfill.
 */
if (!defined('ABSPATH')) { exit; }

class CWA_Sync {

    /** Order statuses that count toward spend / order_count. */
    public static function counted_statuses() {
        return apply_filters('cwa_sync_counted_statuses', array('processing', 'completed', 'on-hold'));
    }

    public function __construct() {
        add_action('wp_ajax_cwa_sync_all', array($this, 'ajax_sync_all'));

        if (!cwa_get('sync_enabled') || !class_exists('WooCommerce')) { return; }

        // Re-sync a customer whenever one of their orders is created or changes state.
        add_action('woocommerce_checkout_order_processed', array($this, 'sync_order'), 30, 1);
        add_action('woocommerce_store_api_checkout_order_processed', array($this, 'sync_order'), 30, 1);
        add_action('woocommerce_order_status_changed', array($this, 'sync_order_status'), 30, 4);
        add_action('woocommerce_payment_complete', array($this, 'sync_order'), 30, 1);
    }

    public function sync_order_status($order_id, $from, $to, $order = null) {
        $this->sync_order($order_id);
    }

    /** Recompute + push the customer behind one order. */
    public function sync_order($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) { return; }
        $phone = CWA_API::clean_number($order->get_billing_phone());
        if (strlen($phone) < 8) { return; } // no usable WhatsApp number
        $payload = $this->build_payload_for_customer($order);
        if (!$payload) { return; }
        $api = new CWA_API();
        $api->contacts_upsert($payload);
    }

    /**
     * Aggregate a customer's full order history (matched by billing email, falling back
     * to the single order) into the Connect contact payload.
     */
    protected function build_payload_for_customer($order) {
        $email = $order->get_billing_email();
        $phone = CWA_API::clean_number($order->get_billing_phone());

        $orders = array();
        if ($email) {
            $ids = wc_get_orders(array(
                'customer' => $email,
                'status'   => self::counted_statuses(),
                'limit'    => -1,
                'return'   => 'ids',
            ));
            foreach ($ids as $id) {
                $o = wc_get_order($id);
                if ($o) { $orders[] = $o; }
            }
        }

        return $this->aggregate($orders, $order, $phone);
    }

    /**
     * Build the payload from a set of counted orders.
     *
     * @param WC_Order[] $orders   Counted orders (may be empty for a brand-new buyer).
     * @param WC_Order   $latest   The triggering order (for name/email/phone + currency).
     * @param string     $phone    Cleaned WhatsApp number.
     */
    protected function aggregate($orders, $latest, $phone) {
        $order_count = count($orders);
        $total_spent = 0.0;
        $first_at = 0; $last_at = 0;
        $payments = array();
        $categories = array();

        foreach ($orders as $o) {
            $total_spent += (float) $o->get_total();
            $ts = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
            if ($ts) {
                if (!$first_at || $ts < $first_at) { $first_at = $ts; }
                if ($ts > $last_at) { $last_at = $ts; }
            }
            $pm = $o->get_payment_method();
            if ($pm) { $payments[$pm] = true; }
            foreach ($o->get_items() as $item) {
                $pid = $item->get_product_id();
                $terms = $pid ? wp_get_post_terms($pid, 'product_cat', array('fields' => 'slugs')) : array();
                if (is_array($terms)) {
                    foreach ($terms as $slug) { $categories[$slug] = true; }
                }
            }
        }

        $name = trim($latest->get_billing_first_name() . ' ' . $latest->get_billing_last_name());

        return array(
            'group'           => cwa_get('sync_group', 'Shop Customers'),
            'phone'           => $phone,
            'name'            => $name !== '' ? $name : '',
            'email'           => $latest->get_billing_email(),
            'source'          => 'woocommerce',
            'order_count'     => $order_count,
            'total_spent'     => round($total_spent, 2),
            'currency'        => $latest->get_currency(),
            'first_order_at'  => $first_at,
            'last_order_at'   => $last_at,
            'payment_methods' => implode(',', array_keys($payments)),
            'categories'      => implode(',', array_keys($categories)),
        );
    }

    /* ---------------------------------------------------------------- backfill */

    /**
     * One-pass backfill: walk every counted order, accumulate per-phone aggregates in
     * memory, then push them to Connect in bulk. Correct regardless of order because each
     * order adds to its phone's running totals. Capped for safety on very large stores.
     *
     * @return array|WP_Error stats or error.
     */
    public function backfill($cap = 5000) {
        if (!class_exists('WooCommerce')) {
            return new WP_Error('cwa_woo', __('WooCommerce is not active.', 'connect-whatsapp'));
        }
        $ids = wc_get_orders(array(
            'status' => self::counted_statuses(),
            'limit'  => $cap,
            'return' => 'ids',
            'orderby'=> 'date',
            'order'  => 'ASC',
        ));

        $map = array(); // phone => aggregate
        foreach ($ids as $id) {
            $o = wc_get_order($id);
            if (!$o) { continue; }
            $phone = CWA_API::clean_number($o->get_billing_phone());
            if (strlen($phone) < 8) { continue; }

            if (!isset($map[$phone])) {
                $map[$phone] = array(
                    'phone' => $phone, 'name' => '', 'email' => '', 'source' => 'woocommerce',
                    'order_count' => 0, 'total_spent' => 0.0, 'currency' => $o->get_currency(),
                    'first_order_at' => 0, 'last_order_at' => 0,
                    '_pm' => array(), '_cat' => array(),
                );
            }
            $a =& $map[$phone];
            $a['order_count']++;
            $a['total_spent'] += (float) $o->get_total();
            $ts = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
            if ($ts) {
                if (!$a['first_order_at'] || $ts < $a['first_order_at']) { $a['first_order_at'] = $ts; }
                if ($ts > $a['last_order_at']) {
                    $a['last_order_at'] = $ts;
                    // newest order wins for identity fields
                    $nm = trim($o->get_billing_first_name() . ' ' . $o->get_billing_last_name());
                    $a['name']  = $nm !== '' ? $nm : $a['name'];
                    $a['email'] = $o->get_billing_email() ?: $a['email'];
                    $a['currency'] = $o->get_currency();
                }
            }
            if ($pm = $o->get_payment_method()) { $a['_pm'][$pm] = true; }
            foreach ($o->get_items() as $item) {
                $pid = $item->get_product_id();
                $terms = $pid ? wp_get_post_terms($pid, 'product_cat', array('fields' => 'slugs')) : array();
                if (is_array($terms)) { foreach ($terms as $slug) { $a['_cat'][$slug] = true; } }
            }
            unset($a);
        }

        // finalise + push in chunks of 100
        $contacts = array();
        foreach ($map as $phone => $a) {
            $a['total_spent']     = round($a['total_spent'], 2);
            $a['payment_methods'] = implode(',', array_keys($a['_pm']));
            $a['categories']      = implode(',', array_keys($a['_cat']));
            unset($a['_pm'], $a['_cat']);
            $contacts[] = $a;
        }

        $group = cwa_get('sync_group', 'Shop Customers');
        $api = new CWA_API();
        $pushed = 0; $created = 0; $updated = 0; $errors = array();
        foreach (array_chunk($contacts, 100) as $chunk) {
            $res = $api->contacts_bulk($chunk, $group);
            if (is_wp_error($res)) {
                $errors[] = $res->get_error_message();
                continue;
            }
            $pushed  += count($chunk);
            $created += (int) ($res['created'] ?? 0);
            $updated += (int) ($res['updated'] ?? 0);
        }

        return array(
            'orders_scanned' => count($ids),
            'customers'      => count($contacts),
            'pushed'         => $pushed,
            'created'        => $created,
            'updated'        => $updated,
            'errors'         => $errors,
        );
    }

    public function ajax_sync_all() {
        check_ajax_referer('cwa_ajax', 'nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => 'Denied')); }
        $res = $this->backfill();
        if (is_wp_error($res)) { wp_send_json_error(array('message' => $res->get_error_message())); }
        wp_send_json_success($res);
    }
}
