<?php
/** Abandoned-carts dashboard. $stats = summary; $carts = recent rows. */
if (!defined('ABSPATH')) { exit; }
$currency = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '';
$fmt = function ($amount, $cur) use ($currency) {
    if (function_exists('wc_price')) {
        return html_entity_decode(wp_strip_all_tags(wc_price((float) $amount, $cur ? array('currency' => $cur) : array())));
    }
    return $currency . number_format((float) $amount, 2);
};
$badge = array(
    'pending'   => array('#92610a', '#fff7e6', __('Pending', 'connect-whatsapp')),
    'recovered' => array('#0a6b2f', '#e8f8ee', __('Recovered', 'connect-whatsapp')),
);
?>
<div class="wrap cwa-wrap">
    <h1><span class="dashicons dashicons-cart"></span> <?php esc_html_e('Abandoned Carts', 'connect-whatsapp'); ?></h1>

    <?php if (!cwa_get('ac_enabled')) : ?>
        <div class="notice notice-warning"><p>
            <?php printf(
                wp_kses(__('Abandoned-cart recovery is <strong>off</strong>. Enable it under <a href="%s">Settings → section 5</a>.', 'connect-whatsapp'), array('strong' => array(), 'a' => array('href' => array()))),
                esc_url(admin_url('admin.php?page=connect-whatsapp'))
            ); ?>
        </p></div>
    <?php endif; ?>

    <div style="display:flex;gap:16px;flex-wrap:wrap;margin:18px 0">
        <?php
        $cards = array(
            array(__('Recovered orders', 'connect-whatsapp'), (int) $stats['recovered'], '#0a6b2f'),
            array(__('Recovered revenue', 'connect-whatsapp'), $fmt($stats['revenue'], ''), '#0a6b2f'),
            array(__('Pending carts', 'connect-whatsapp'), (int) $stats['pending'], '#92610a'),
            array(__('Recovery rate', 'connect-whatsapp'), $stats['rate'] . '%', '#1d4ed8'),
        );
        foreach ($cards as $c) : ?>
            <div style="flex:1;min-width:170px;background:#fff;border:1px solid #e2e4e7;border-radius:10px;padding:16px 18px;box-shadow:0 1px 2px rgba(0,0,0,.04)">
                <div style="font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#646970"><?php echo esc_html($c[0]); ?></div>
                <div style="font-size:26px;font-weight:700;color:<?php echo esc_attr($c[2]); ?>;margin-top:4px"><?php echo esc_html($c[1]); ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Customer', 'connect-whatsapp'); ?></th>
                <th><?php esc_html_e('Phone', 'connect-whatsapp'); ?></th>
                <th><?php esc_html_e('Cart total', 'connect-whatsapp'); ?></th>
                <th><?php esc_html_e('Status', 'connect-whatsapp'); ?></th>
                <th><?php esc_html_e('Reminders', 'connect-whatsapp'); ?></th>
                <th><?php esc_html_e('Coupon', 'connect-whatsapp'); ?></th>
                <th><?php esc_html_e('Order', 'connect-whatsapp'); ?></th>
                <th><?php esc_html_e('Captured', 'connect-whatsapp'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($carts)) : ?>
            <tr><td colspan="8"><?php esc_html_e('No carts captured yet. They appear here once shoppers reach checkout and enter a phone number.', 'connect-whatsapp'); ?></td></tr>
        <?php else : foreach ($carts as $row) :
            $b = $badge[$row->status] ?? array('#555', '#f0f0f1', $row->status); ?>
            <tr>
                <td><?php echo esc_html($row->name !== '' ? $row->name : '—'); ?></td>
                <td><?php echo esc_html($row->phone); ?></td>
                <td><?php echo esc_html($fmt($row->total, $row->currency)); ?></td>
                <td><span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;color:<?php echo esc_attr($b[0]); ?>;background:<?php echo esc_attr($b[1]); ?>"><?php echo esc_html($b[2]); ?></span></td>
                <td><?php echo (int) $row->reminders; ?></td>
                <td><?php echo $row->coupon_code ? '<code>' . esc_html($row->coupon_code) . '</code>' : '—'; ?></td>
                <td><?php
                    if ($row->order_id) {
                        $link = admin_url('post.php?post=' . (int) $row->order_id . '&action=edit');
                        echo '<a href="' . esc_url($link) . '">#' . (int) $row->order_id . '</a>';
                    } else { echo '—'; }
                ?></td>
                <td><?php echo esc_html($row->created_at); ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
    <p class="description" style="margin-top:10px">
        <?php esc_html_e('Reminders are sent by a 5-minute background cron via your Connect account. Recovery links restore the cart and (if set) auto-apply the coupon.', 'connect-whatsapp'); ?>
    </p>
</div>
