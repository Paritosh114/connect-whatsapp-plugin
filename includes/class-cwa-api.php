<?php
/**
 * Connect by TapCards LLC — REST API client.
 * Talks to /api/v1/whatsapp/{accounts,send}. Auth = access_token (the team's secret).
 */
if (!defined('ABSPATH')) { exit; }

class CWA_API {

    protected $base;
    protected $token;
    protected $instance;

    public function __construct($base = null, $token = null, $instance = null) {
        $this->base     = rtrim($base !== null ? $base : cwa_get('api_base'), '/');
        $this->token    = $token !== null ? $token : cwa_get('access_token');
        $this->instance = $instance !== null ? $instance : cwa_get('instance_id');
    }

    public function is_configured() {
        return !empty($this->base) && !empty($this->token) && !empty($this->instance);
    }

    /** Normalise to digits only (country code, no + / spaces / symbols). */
    public static function clean_number($number) {
        return preg_replace('/\D+/', '', (string) $number);
    }

    /** GET the team's connected numbers. Returns array or WP_Error. */
    public function accounts() {
        if (empty($this->base) || empty($this->token)) {
            return new WP_Error('cwa_config', __('API base URL and access token are required.', 'connect-whatsapp'));
        }
        $url = add_query_arg(array('access_token' => $this->token), $this->base . '/api/v1/whatsapp/accounts');
        $res = wp_remote_get($url, array('timeout' => 25));
        return $this->parse($res);
    }

    /**
     * Send a WhatsApp message.
     *
     * @param string $number   Recipient (any format; cleaned here).
     * @param string $message  Text body.
     * @param string $media    Optional public media URL.
     */
    public function send($number, $message, $media = '') {
        if (!$this->is_configured()) {
            return new WP_Error('cwa_config', __('Connect is not fully configured (base URL, token, and number required).', 'connect-whatsapp'));
        }
        $number = self::clean_number($number);
        if (empty($number)) {
            return new WP_Error('cwa_number', __('A valid recipient number is required.', 'connect-whatsapp'));
        }
        $url = add_query_arg(array(
            'access_token' => $this->token,
            'instance_id'  => $this->instance,
        ), $this->base . '/api/v1/whatsapp/send');

        $body = array('number' => $number, 'message' => (string) $message);
        if (!empty($media)) {
            $body['media_url'] = esc_url_raw($media);
        }

        $res = wp_remote_post($url, array(
            'timeout' => 40,
            'body'    => $body,
        ));
        return $this->parse($res);
    }

    /**
     * Upsert ONE customer + order stats into Connect (contacts ingest API).
     *
     * @param array $data phone (required) + name/email/source/order_count/total_spent/
     *                    currency/first_order_at/last_order_at/payment_methods/categories/tags.
     */
    public function contacts_upsert($data) {
        if (empty($this->base) || empty($this->token)) {
            return new WP_Error('cwa_config', __('API base URL and access token are required.', 'connect-whatsapp'));
        }
        $data = is_array($data) ? $data : array();
        $data['access_token'] = $this->token;
        $res = wp_remote_post($this->base . '/api/v1/contacts/upsert', array(
            'timeout' => 30,
            'body'    => $data,
        ));
        return $this->parse($res);
    }

    /**
     * Upsert MANY customers at once (backfill).
     *
     * @param array  $contacts List of per-contact arrays (each with at least phone).
     * @param string $group    Default group name for rows that don't set their own.
     */
    public function contacts_bulk($contacts, $group = 'Shop Customers') {
        if (empty($this->base) || empty($this->token)) {
            return new WP_Error('cwa_config', __('API base URL and access token are required.', 'connect-whatsapp'));
        }
        $res = wp_remote_post($this->base . '/api/v1/contacts/bulk', array(
            'timeout' => 60,
            'body'    => array(
                'access_token' => $this->token,
                'group'        => $group,
                'contacts'     => wp_json_encode(array_values($contacts)),
            ),
        ));
        return $this->parse($res);
    }

    protected function parse($res) {
        if (is_wp_error($res)) {
            return $res;
        }
        $code = wp_remote_retrieve_response_code($res);
        $json = json_decode(wp_remote_retrieve_body($res), true);
        if ($code >= 200 && $code < 300 && is_array($json) && !empty($json['ok'])) {
            return $json;
        }
        $msg = is_array($json) && !empty($json['message']) ? $json['message'] : sprintf(__('Request failed (HTTP %d).', 'connect-whatsapp'), $code);
        return new WP_Error('cwa_api', $msg, $json);
    }
}
