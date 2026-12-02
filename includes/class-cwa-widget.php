<?php
/**
 * Front-end floating WhatsApp chat widget (client-side click-to-chat; no API needed).
 */
if (!defined('ABSPATH')) { exit; }

class CWA_Widget {

    public function __construct() {
        add_action('wp_footer', array($this, 'render'));
    }

    public function render() {
        if (!cwa_get('widget_enabled')) { return; }
        $number = CWA_API::clean_number(cwa_get('widget_number'));
        if (empty($number)) {
            // Fall back to the sender number if the widget number is blank.
            $number = CWA_API::clean_number(cwa_get('widget_number') ?: cwa_get('admin_number'));
        }
        if (empty($number)) { return; }

        $msg   = rawurlencode(cwa_get('widget_message', ''));
        $href  = 'https://wa.me/' . $number . ($msg ? '?text=' . $msg : '');
        $pos   = cwa_get('widget_position', 'right') === 'left' ? 'left' : 'right';
        $color = cwa_get('widget_color', '#25D366');
        $cta   = cwa_get('widget_cta', '');
        ?>
        <a class="cwa-fab cwa-<?php echo esc_attr($pos); ?>" href="<?php echo esc_url($href); ?>"
           target="_blank" rel="noopener nofollow" aria-label="<?php echo esc_attr__('Chat on WhatsApp', 'connect-whatsapp'); ?>">
            <svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true" focusable="false">
                <path fill="#fff" d="M16 3C9 3 3.5 8.5 3.5 15.5c0 2.4.7 4.7 1.9 6.7L3 29l7-1.8c1.9 1 4 1.6 6 1.6 7 0 12.5-5.5 12.5-12.5S23 3 16 3zm0 22.8c-1.8 0-3.6-.5-5.1-1.4l-.4-.2-4.1 1.1 1.1-4-.3-.4a10.2 10.2 0 01-1.6-5.4C5.5 9.7 10.2 5 16 5s10.5 4.7 10.5 10.5S21.8 25.8 16 25.8zm5.8-7.7c-.3-.2-1.9-.9-2.1-1-.3-.1-.5-.2-.7.2-.2.3-.8 1-1 1.2-.2.2-.4.2-.7.1-1.8-.9-3-1.6-4.2-3.6-.3-.5.3-.5.9-1.6.1-.2 0-.4 0-.6l-1-2.3c-.3-.6-.5-.5-.7-.5h-.6c-.2 0-.6.1-.9.4-.3.3-1.2 1.2-1.2 2.9s1.2 3.3 1.4 3.6c.2.2 2.4 3.7 5.9 5.1 2.2.9 3 1 4.1.9.7-.1 1.9-.8 2.2-1.5.3-.8.3-1.4.2-1.5-.1-.2-.3-.2-.6-.4z"/>
            </svg>
            <?php if (!empty($cta)) : ?><span class="cwa-fab-cta"><?php echo esc_html($cta); ?></span><?php endif; ?>
        </a>
        <style>
            .cwa-fab{position:fixed;bottom:22px;z-index:99998;display:inline-flex;align-items:center;gap:10px;
                background:<?php echo esc_attr($color); ?>;color:#fff;border-radius:999px;padding:14px;
                box-shadow:0 10px 30px rgba(0,0,0,.22);text-decoration:none;transition:transform .15s ease}
            .cwa-fab:hover{transform:translateY(-2px)}
            .cwa-right{right:22px}.cwa-left{left:22px}
            .cwa-fab-cta{font:600 14px/1 -apple-system,Segoe UI,Roboto,sans-serif;padding-right:6px;white-space:nowrap}
            @media(max-width:600px){.cwa-fab-cta{display:none}.cwa-fab{padding:16px}}
        </style>
        <?php
    }
}
