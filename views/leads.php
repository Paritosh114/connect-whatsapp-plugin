<?php
/** Leads / CRM list. $leads = rows; $count = total. */
if (!defined('ABSPATH')) { exit; }
?>
<div class="wrap cwa-wrap">
    <h1>
        <?php esc_html_e('Leads / CRM', 'connect-whatsapp'); ?>
        <span class="title-count"><?php echo esc_html(number_format_i18n($count)); ?></span>
        <a class="page-title-action" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=cwa_export_leads'), 'cwa_export')); ?>"><?php esc_html_e('Export CSV', 'connect-whatsapp'); ?></a>
    </h1>
    <p class="description"><?php esc_html_e('Every WooCommerce buyer and form submission captured on this site. Use the phone numbers for WhatsApp follow-up and marketing in Connect.', 'connect-whatsapp'); ?></p>

    <table class="wp-list-table widefat fixed striped">
        <thead><tr>
            <th><?php esc_html_e('Date', 'connect-whatsapp'); ?></th>
            <th><?php esc_html_e('Name', 'connect-whatsapp'); ?></th>
            <th><?php esc_html_e('Phone', 'connect-whatsapp'); ?></th>
            <th><?php esc_html_e('Email', 'connect-whatsapp'); ?></th>
            <th><?php esc_html_e('Source', 'connect-whatsapp'); ?></th>
            <th><?php esc_html_e('Message', 'connect-whatsapp'); ?></th>
            <th></th>
        </tr></thead>
        <tbody>
        <?php if (empty($leads)) : ?>
            <tr><td colspan="7"><?php esc_html_e('No leads yet. They appear here as orders and form submissions come in.', 'connect-whatsapp'); ?></td></tr>
        <?php else : foreach ($leads as $l) : ?>
            <tr>
                <td><?php echo esc_html(mysql2date(get_option('date_format') . ' H:i', $l->created_at)); ?></td>
                <td><?php echo esc_html($l->name); ?></td>
                <td><?php if ($l->phone) : ?><a href="https://wa.me/<?php echo esc_attr($l->phone); ?>" target="_blank" rel="noopener"><?php echo esc_html($l->phone); ?></a><?php endif; ?></td>
                <td><?php echo esc_html($l->email); ?></td>
                <td><code><?php echo esc_html($l->source); ?></code></td>
                <td><?php echo esc_html(wp_trim_words((string) $l->message, 16)); ?></td>
                <td><?php if ($l->phone) : ?><a class="button button-small" href="https://wa.me/<?php echo esc_attr($l->phone); ?>" target="_blank" rel="noopener"><?php esc_html_e('Message', 'connect-whatsapp'); ?></a><?php endif; ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
