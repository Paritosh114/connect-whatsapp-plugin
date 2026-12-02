<?php
/** Settings screen. $s = merged settings; $woo_statuses = wc statuses map. */
if (!defined('ABSPATH')) { exit; }
$all_statuses = isset($woo_statuses) ? $woo_statuses : array();
$sel_statuses = (array) ($s['woo_statuses'] ?? array());
?>
<div class="wrap cwa-wrap">
    <h1><span class="dashicons dashicons-whatsapp"></span> <?php esc_html_e('Connect by TapCards — WhatsApp', 'connect-whatsapp'); ?></h1>
    <p class="description"><?php esc_html_e('Connect this site to your Connect by TapCards LLC account. Works for any Connect customer — enter your own account details below.', 'connect-whatsapp'); ?></p>

    <?php if (!empty($_GET['saved'])) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Settings saved.', 'connect-whatsapp'); ?></p></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="cwa_save">
        <?php wp_nonce_field('cwa_save'); ?>

        <h2 class="title"><?php esc_html_e('1. Connection', 'connect-whatsapp'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="cwa_api_base"><?php esc_html_e('Connect base URL', 'connect-whatsapp'); ?></label></th>
                <td><input name="cwa[api_base]" id="cwa_api_base" type="url" class="regular-text" value="<?php echo esc_attr($s['api_base']); ?>" placeholder="https://connect.tapcardss.com">
                    <p class="description"><?php esc_html_e('Your Connect installation URL.', 'connect-whatsapp'); ?></p></td>
            </tr>
            <tr>
                <th scope="row"><label for="cwa_access_token"><?php esc_html_e('Access token', 'connect-whatsapp'); ?></label></th>
                <td><input name="cwa[access_token]" id="cwa_access_token" type="text" class="regular-text" value="<?php echo esc_attr($s['access_token']); ?>" autocomplete="off">
                    <p class="description"><?php esc_html_e('Your account/team access token from Connect (keep it private).', 'connect-whatsapp'); ?></p></td>
            </tr>
            <tr>
                <th scope="row"><label for="cwa_instance_id"><?php esc_html_e('Send from number', 'connect-whatsapp'); ?></label></th>
                <td>
                    <input name="cwa[instance_id]" id="cwa_instance_id" type="text" class="regular-text" value="<?php echo esc_attr($s['instance_id']); ?>" placeholder="instance id">
                    <button type="button" class="button" id="cwa-load-accounts"><?php esc_html_e('Test connection & load numbers', 'connect-whatsapp'); ?></button>
                    <span id="cwa-accounts-result" class="cwa-inline"></span>
                    <p class="description"><?php esc_html_e('The connected WhatsApp number (instance) to send from. Click the button to validate and pick from your numbers.', 'connect-whatsapp'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="cwa_admin_number"><?php esc_html_e('Admin alert number', 'connect-whatsapp'); ?></label></th>
                <td><input name="cwa[admin_number]" id="cwa_admin_number" type="text" class="regular-text" value="<?php echo esc_attr($s['admin_number']); ?>" placeholder="919000000000">
                    <button type="button" class="button" id="cwa-send-test"><?php esc_html_e('Send test to this number', 'connect-whatsapp'); ?></button>
                    <span id="cwa-send-result" class="cwa-inline"></span>
                    <p class="description"><?php esc_html_e('Where new-order and new-lead alerts are sent (digits with country code, no +).', 'connect-whatsapp'); ?></p></td>
            </tr>
        </table>

        <h2 class="title"><?php esc_html_e('2. Floating WhatsApp widget', 'connect-whatsapp'); ?></h2>
        <table class="form-table" role="presentation">
            <tr><th scope="row"><?php esc_html_e('Enable widget', 'connect-whatsapp'); ?></th>
                <td><label><input type="checkbox" name="cwa[widget_enabled]" value="1" <?php checked($s['widget_enabled'], 1); ?>> <?php esc_html_e('Show a click-to-chat button on the site', 'connect-whatsapp'); ?></label></td></tr>
            <tr><th scope="row"><label for="cwa_widget_number"><?php esc_html_e('Widget number', 'connect-whatsapp'); ?></label></th>
                <td><input name="cwa[widget_number]" id="cwa_widget_number" type="text" class="regular-text" value="<?php echo esc_attr($s['widget_number']); ?>" placeholder="919000000000">
                    <p class="description"><?php esc_html_e('The number visitors message (defaults to the admin number if blank).', 'connect-whatsapp'); ?></p></td></tr>
            <tr><th scope="row"><label for="cwa_widget_message"><?php esc_html_e('Prefilled message', 'connect-whatsapp'); ?></label></th>
                <td><input name="cwa[widget_message]" id="cwa_widget_message" type="text" class="large-text" value="<?php echo esc_attr($s['widget_message']); ?>"></td></tr>
            <tr><th scope="row"><label for="cwa_widget_cta"><?php esc_html_e('Button label', 'connect-whatsapp'); ?></label></th>
                <td><input name="cwa[widget_cta]" id="cwa_widget_cta" type="text" class="regular-text" value="<?php echo esc_attr($s['widget_cta']); ?>"></td></tr>
            <tr><th scope="row"><?php esc_html_e('Position & colour', 'connect-whatsapp'); ?></th>
                <td>
                    <select name="cwa[widget_position]">
                        <option value="right" <?php selected($s['widget_position'], 'right'); ?>><?php esc_html_e('Bottom right', 'connect-whatsapp'); ?></option>
                        <option value="left" <?php selected($s['widget_position'], 'left'); ?>><?php esc_html_e('Bottom left', 'connect-whatsapp'); ?></option>
                    </select>
                    <input name="cwa[widget_color]" type="text" value="<?php echo esc_attr($s['widget_color']); ?>" class="small-text" placeholder="#25D366">
                </td></tr>
        </table>

        <h2 class="title"><?php esc_html_e('3. WooCommerce order automations', 'connect-whatsapp'); ?></h2>
        <table class="form-table" role="presentation">
            <tr><th scope="row"><?php esc_html_e('Enable', 'connect-whatsapp'); ?></th>
                <td>
                    <label><input type="checkbox" name="cwa[woo_enabled]" value="1" <?php checked($s['woo_enabled'], 1); ?>> <?php esc_html_e('Send WhatsApp messages on order events', 'connect-whatsapp'); ?></label>
                    <?php if (empty($all_statuses)) : ?><p class="description"><?php esc_html_e('WooCommerce not detected — this section activates when WooCommerce is installed.', 'connect-whatsapp'); ?></p><?php endif; ?>
                </td></tr>
            <tr><th scope="row"><?php esc_html_e('Admin alert', 'connect-whatsapp'); ?></th>
                <td>
                    <label><input type="checkbox" name="cwa[woo_notify_admin]" value="1" <?php checked($s['woo_notify_admin'], 1); ?>> <?php esc_html_e('WhatsApp the admin number on every new order', 'connect-whatsapp'); ?></label>
                    <p><textarea name="cwa[woo_admin_tpl]" rows="2" class="large-text"><?php echo esc_textarea($s['woo_admin_tpl']); ?></textarea></p>
                </td></tr>
        </table>

        <p class="description" style="margin:4px 0 10px">
            <?php esc_html_e('Each customer event below has its own on/off switch and message. Placeholders:', 'connect-whatsapp'); ?>
            <code>{customer_name}</code> <code>{order_number}</code> <code>{order_total}</code> <code>{order_status}</code> <code>{payment_method}</code> <code>{items}</code> <code>{order_pay_link}</code> <code>{tracking_link}</code> <code>{site_name}</code>
        </p>
        <table class="form-table cwa-events" role="presentation">
            <?php
            $ev_cat = class_exists('CWA_WooCommerce') ? CWA_WooCommerce::events() : array();
            $ev_cfg = (array) ($s['woo_events'] ?? array());
            foreach ($ev_cat as $ev_key => $ev_def) :
                $ev_on  = isset($ev_cfg[$ev_key]['on']) ? $ev_cfg[$ev_key]['on'] : $ev_def[2];
                $ev_tpl = (isset($ev_cfg[$ev_key]['tpl']) && $ev_cfg[$ev_key]['tpl'] !== '') ? $ev_cfg[$ev_key]['tpl'] : $ev_def[1];
            ?>
            <tr>
                <th scope="row" style="vertical-align:top">
                    <label><input type="checkbox" name="cwa[woo_ev][<?php echo esc_attr($ev_key); ?>][on]" value="1" <?php checked($ev_on, 1); ?>> <?php echo esc_html($ev_def[0]); ?></label>
                </th>
                <td><textarea name="cwa[woo_ev][<?php echo esc_attr($ev_key); ?>][tpl]" rows="2" class="large-text"><?php echo esc_textarea($ev_tpl); ?></textarea></td>
            </tr>
            <?php endforeach; ?>
        </table>

        <h2 class="title"><?php esc_html_e('4. Lead capture (forms → CRM)', 'connect-whatsapp'); ?></h2>
        <table class="form-table" role="presentation">
            <tr><th scope="row"><?php esc_html_e('Enable', 'connect-whatsapp'); ?></th>
                <td><label><input type="checkbox" name="cwa[forms_enabled]" value="1" <?php checked($s['forms_enabled'], 1); ?>> <?php esc_html_e('Capture Contact Form 7 / WPForms submissions as leads', 'connect-whatsapp'); ?></label></td></tr>
            <tr><th scope="row"><?php esc_html_e('Admin alert', 'connect-whatsapp'); ?></th>
                <td><label><input type="checkbox" name="cwa[forms_notify_admin]" value="1" <?php checked($s['forms_notify_admin'], 1); ?>> <?php esc_html_e('WhatsApp the admin number on each new lead', 'connect-whatsapp'); ?></label></td></tr>
            <tr><th scope="row"><?php esc_html_e('Auto-reply', 'connect-whatsapp'); ?></th>
                <td><label><input type="checkbox" name="cwa[forms_autoreply]" value="1" <?php checked($s['forms_autoreply'], 1); ?>> <?php esc_html_e('WhatsApp the lead back automatically (if they left a phone number)', 'connect-whatsapp'); ?></label>
                    <p><textarea name="cwa[forms_autoreply_tpl]" rows="2" class="large-text"><?php echo esc_textarea($s['forms_autoreply_tpl']); ?></textarea></p>
                    <p class="description"><?php esc_html_e('Placeholders: {name} {site_name}', 'connect-whatsapp'); ?></p></td></tr>
        </table>

        <h2 class="title"><?php esc_html_e('5. Abandoned-cart recovery (WooCommerce)', 'connect-whatsapp'); ?></h2>
        <table class="form-table" role="presentation">
            <tr><th scope="row"><?php esc_html_e('Enable', 'connect-whatsapp'); ?></th>
                <td>
                    <label><input type="checkbox" name="cwa[ac_enabled]" value="1" <?php checked($s['ac_enabled'], 1); ?>> <?php esc_html_e('Capture carts at checkout and send WhatsApp reminders if no order is placed', 'connect-whatsapp'); ?></label>
                    <?php if (empty($all_statuses)) : ?><p class="description"><?php esc_html_e('WooCommerce not detected — this section activates when WooCommerce is installed.', 'connect-whatsapp'); ?></p><?php endif; ?>
                </td></tr>
            <tr><th scope="row"><?php esc_html_e('Reminder timing (minutes)', 'connect-whatsapp'); ?></th>
                <td>
                    <label><?php esc_html_e('1st', 'connect-whatsapp'); ?> <input name="cwa[ac_delay1]" type="number" min="1" class="small-text" value="<?php echo esc_attr($s['ac_delay1']); ?>"></label> &nbsp;
                    <label><?php esc_html_e('2nd', 'connect-whatsapp'); ?> <input name="cwa[ac_delay2]" type="number" min="0" class="small-text" value="<?php echo esc_attr($s['ac_delay2']); ?>"></label> &nbsp;
                    <label><?php esc_html_e('3rd', 'connect-whatsapp'); ?> <input name="cwa[ac_delay3]" type="number" min="0" class="small-text" value="<?php echo esc_attr($s['ac_delay3']); ?>"></label>
                    <p class="description"><?php esc_html_e('Minutes after the cart is captured. Set a stage to 0 to skip it. Defaults: 30 / 720 (12h) / 1440 (24h).', 'connect-whatsapp'); ?></p>
                </td></tr>
            <tr><th scope="row"><label for="cwa_ac_msg1"><?php esc_html_e('Reminder 1', 'connect-whatsapp'); ?></label></th>
                <td><textarea name="cwa[ac_msg1]" id="cwa_ac_msg1" rows="2" class="large-text"><?php echo esc_textarea($s['ac_msg1']); ?></textarea></td></tr>
            <tr><th scope="row"><label for="cwa_ac_msg2"><?php esc_html_e('Reminder 2', 'connect-whatsapp'); ?></label></th>
                <td><textarea name="cwa[ac_msg2]" id="cwa_ac_msg2" rows="2" class="large-text"><?php echo esc_textarea($s['ac_msg2']); ?></textarea></td></tr>
            <tr><th scope="row"><label for="cwa_ac_msg3"><?php esc_html_e('Reminder 3', 'connect-whatsapp'); ?></label></th>
                <td><textarea name="cwa[ac_msg3]" id="cwa_ac_msg3" rows="2" class="large-text"><?php echo esc_textarea($s['ac_msg3']); ?></textarea>
                    <p class="description"><?php esc_html_e('Placeholders: {customer_name} {cart_total} {recovery_link} {coupon} {site_name}', 'connect-whatsapp'); ?></p></td></tr>
            <tr><th scope="row"><?php esc_html_e('Recovery coupon', 'connect-whatsapp'); ?></th>
                <td>
                    <label><input type="checkbox" name="cwa[ac_coupon_enable]" value="1" <?php checked($s['ac_coupon_enable'], 1); ?>> <?php esc_html_e('Auto-generate a one-time coupon', 'connect-whatsapp'); ?></label>
                    <div style="margin-top:8px">
                        <select name="cwa[ac_coupon_type]">
                            <option value="percent" <?php selected($s['ac_coupon_type'], 'percent'); ?>><?php esc_html_e('Percentage %', 'connect-whatsapp'); ?></option>
                            <option value="fixed" <?php selected($s['ac_coupon_type'], 'fixed'); ?>><?php esc_html_e('Fixed cart amount', 'connect-whatsapp'); ?></option>
                        </select>
                        <input name="cwa[ac_coupon_amount]" type="number" min="0" step="0.01" class="small-text" value="<?php echo esc_attr($s['ac_coupon_amount']); ?>">
                        <label><?php esc_html_e('valid for', 'connect-whatsapp'); ?> <input name="cwa[ac_coupon_days]" type="number" min="1" class="small-text" value="<?php echo esc_attr($s['ac_coupon_days']); ?>"> <?php esc_html_e('days', 'connect-whatsapp'); ?></label>
                        <label><?php esc_html_e('on reminder #', 'connect-whatsapp'); ?>
                            <select name="cwa[ac_coupon_stage]">
                                <?php for ($i = 1; $i <= 3; $i++) : ?><option value="<?php echo $i; ?>" <?php selected($s['ac_coupon_stage'], $i); ?>><?php echo $i; ?></option><?php endfor; ?>
                            </select>
                        </label>
                    </div>
                    <p class="description"><?php esc_html_e('The coupon code fills {coupon} in that reminder and is auto-applied when the shopper returns via the recovery link.', 'connect-whatsapp'); ?></p>
                </td></tr>
        </table>

        <h2 class="title"><?php esc_html_e('6. Customer sync & segmentation (WooCommerce)', 'connect-whatsapp'); ?></h2>
        <table class="form-table" role="presentation">
            <tr><th scope="row"><?php esc_html_e('Enable', 'connect-whatsapp'); ?></th>
                <td>
                    <label><input type="checkbox" name="cwa[sync_enabled]" value="1" <?php checked($s['sync_enabled'], 1); ?>> <?php esc_html_e('Sync customers + order stats to Connect as orders come in', 'connect-whatsapp'); ?></label>
                    <p class="description"><?php esc_html_e('Each buyer is pushed to Connect with their order count, total spent, last-order date, payment methods and product categories — so you can build segments (new / repeat / VIP / inactive / COD / by-category) and target them with bulk campaigns.', 'connect-whatsapp'); ?></p>
                </td></tr>
            <tr><th scope="row"><label for="cwa_sync_group"><?php esc_html_e('Contact group', 'connect-whatsapp'); ?></label></th>
                <td><input name="cwa[sync_group]" id="cwa_sync_group" type="text" class="regular-text" value="<?php echo esc_attr($s['sync_group']); ?>">
                    <p class="description"><?php esc_html_e('The Connect contact group synced customers are added to (segments read from here).', 'connect-whatsapp'); ?></p></td></tr>
            <tr><th scope="row"><?php esc_html_e('Backfill', 'connect-whatsapp'); ?></th>
                <td>
                    <button type="button" class="button" id="cwa-sync-all"><?php esc_html_e('Sync all existing customers now', 'connect-whatsapp'); ?></button>
                    <span id="cwa-sync-result" style="margin-left:10px"></span>
                    <p class="description"><?php esc_html_e('One-time import of your entire order history into Connect. Safe to re-run — it updates existing contacts.', 'connect-whatsapp'); ?></p>
                </td></tr>
        </table>

        <h2 class="title"><?php esc_html_e('7. Chatbot order & product lookup (WooCommerce)', 'connect-whatsapp'); ?></h2>
        <table class="form-table" role="presentation">
            <tr><th scope="row"><?php esc_html_e('How it works', 'connect-whatsapp'); ?></th>
                <td><p class="description" style="max-width:640px">
                    <?php esc_html_e('Lets your Connect WhatsApp chatbot answer "where is my order 1234?" and "do you stock X?" with live data from this store. In Connect, create a chatbot rule and put [[WC]] in its reply, then paste the URL and secret below into that chatbot\'s store settings.', 'connect-whatsapp'); ?>
                </p></td></tr>
            <tr><th scope="row"><?php esc_html_e('Store REST base URL', 'connect-whatsapp'); ?></th>
                <td><input type="text" class="regular-text code" readonly onclick="this.select()" value="<?php echo esc_attr(rest_url('cwa/v1/')); ?>"></td></tr>
            <tr><th scope="row"><?php esc_html_e('Lookup secret', 'connect-whatsapp'); ?></th>
                <td>
                    <input type="text" class="regular-text code" readonly onclick="this.select()" value="<?php echo esc_attr(cwa_get('lookup_secret')); ?>">
                    <label style="margin-left:10px"><input type="checkbox" name="cwa[regen_lookup_secret]" value="1"> <?php esc_html_e('Regenerate on save', 'connect-whatsapp'); ?></label>
                    <p class="description"><?php esc_html_e('Paste this into Connect so it can securely read orders/products. Read-only lookups; no data is written to your store.', 'connect-whatsapp'); ?></p>
                </td></tr>
        </table>

        <?php submit_button(__('Save settings', 'connect-whatsapp')); ?>
    </form>
</div>
