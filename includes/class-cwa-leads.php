<?php
/**
 * Lead / CRM store — captured contact details for marketing.
 */
if (!defined('ABSPATH')) { exit; }

class CWA_Leads {

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'cwa_leads';
    }

    public static function create_table() {
        global $wpdb;
        $table   = self::table();
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NULL,
            phone VARCHAR(40) NULL,
            email VARCHAR(190) NULL,
            source VARCHAR(60) NULL,
            message TEXT NULL,
            meta LONGTEXT NULL,
            pushed TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY phone (phone),
            KEY created_at (created_at)
        ) {$charset};";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Insert a lead. $data: name, phone, email, source, message, meta(array).
     */
    public static function add($data) {
        global $wpdb;
        $row = array(
            'name'       => isset($data['name']) ? sanitize_text_field($data['name']) : '',
            'phone'      => isset($data['phone']) ? CWA_API::clean_number($data['phone']) : '',
            'email'      => isset($data['email']) ? sanitize_email($data['email']) : '',
            'source'     => isset($data['source']) ? sanitize_text_field($data['source']) : 'form',
            'message'    => isset($data['message']) ? wp_kses_post($data['message']) : '',
            'meta'       => isset($data['meta']) ? wp_json_encode($data['meta']) : null,
            'pushed'     => 0,
            'created_at' => current_time('mysql'),
        );
        $wpdb->insert(self::table(), $row);
        return $wpdb->insert_id;
    }

    public static function all($limit = 200) {
        global $wpdb;
        $table = self::table();
        $limit = (int) $limit;
        return $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC LIMIT {$limit}");
    }

    public static function count() {
        global $wpdb;
        $table = self::table();
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    public static function export_csv() {
        $rows = self::all(100000);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=connect-leads-' . gmdate('Ymd-His') . '.csv');
        $out = fopen('php://output', 'w');
        fputcsv($out, array('ID', 'Name', 'Phone', 'Email', 'Source', 'Message', 'Created'));
        foreach ($rows as $r) {
            fputcsv($out, array($r->id, $r->name, $r->phone, $r->email, $r->source, $r->message, $r->created_at));
        }
        fclose($out);
        exit;
    }
}
