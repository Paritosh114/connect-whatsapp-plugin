<?php
/**
 * Form capture → WhatsApp admin alert + optional auto-reply + lead/CRM store.
 * Supports Contact Form 7 and WPForms, with a generic normaliser.
 */
if (!defined('ABSPATH')) { exit; }

class CWA_Forms {

    public function __construct() {
        if (!cwa_get('forms_enabled')) { return; }
        add_action('wpcf7_mail_sent', array($this, 'cf7'), 10, 1);
        add_action('wpforms_process_complete', array($this, 'wpforms'), 10, 4);
    }

    /** Contact Form 7. */
    public function cf7($contact_form) {
        if (!class_exists('WPCF7_Submission')) { return; }
        $sub = WPCF7_Submission::get_instance();
        if (!$sub) { return; }
        $this->handle($this->normalise((array) $sub->get_posted_data()), 'contact-form-7');
    }

    /** WPForms. */
    public function wpforms($fields, $entry, $form_data, $entry_id) {
        $flat = array();
        foreach ((array) $fields as $f) {
            if (isset($f['name'], $f['value'])) {
                $flat[sanitize_title($f['name'])] = $f['value'];
            }
        }
        $this->handle($this->normalise($flat), 'wpforms');
    }

    /** Pull name/phone/email/message out of arbitrary field keys. */
    protected function normalise($data) {
        $out = array('name' => '', 'phone' => '', 'email' => '', 'message' => '');
        foreach ($data as $k => $v) {
            if (is_array($v)) { $v = implode(', ', $v); }
            $key = strtolower((string) $k);
            if ($out['email'] === '' && (strpos($key, 'email') !== false || is_email($v))) {
                $out['email'] = is_email($v) ? $v : $out['email'];
            } elseif ($out['phone'] === '' && (strpos($key, 'phone') !== false || strpos($key, 'tel') !== false || strpos($key, 'mobile') !== false || strpos($key, 'whatsapp') !== false)) {
                $out['phone'] = $v;
            } elseif ($out['name'] === '' && (strpos($key, 'name') !== false)) {
                $out['name'] = $v;
            } elseif (strpos($key, 'message') !== false || strpos($key, 'comment') !== false || strpos($key, 'enquiry') !== false || strpos($key, 'inquiry') !== false) {
                $out['message'] = trim($out['message'] . ' ' . $v);
            }
        }
        return $out;
    }

    protected function handle($lead, $source) {
        // 1) Store the lead (CRM).
        CWA_Leads::add(array(
            'name'    => $lead['name'],
            'phone'   => $lead['phone'],
            'email'   => $lead['email'],
            'source'  => $source,
            'message' => $lead['message'],
        ));

        $api = new CWA_API();

        // 2) Notify the site admin over WhatsApp.
        if (cwa_get('forms_notify_admin')) {
            $admin = CWA_API::clean_number(cwa_get('admin_number'));
            if ($admin && $api->is_configured()) {
                $body = sprintf(
                    "New lead from %s via %s\nName: %s\nPhone: %s\nEmail: %s\n%s",
                    get_bloginfo('name'),
                    $source,
                    $lead['name'] ?: '-',
                    $lead['phone'] ?: '-',
                    $lead['email'] ?: '-',
                    $lead['message'] ? "Message: " . $lead['message'] : ''
                );
                $api->send($admin, $body);
            }
        }

        // 3) Optional auto-reply to the lead (needs their phone).
        if (cwa_get('forms_autoreply') && !empty($lead['phone']) && $api->is_configured()) {
            $msg = strtr((string) cwa_get('forms_autoreply_tpl'), array(
                '{name}'      => $lead['name'] ?: 'there',
                '{site_name}' => get_bloginfo('name'),
            ));
            $api->send($lead['phone'], $msg);
        }
    }
}
