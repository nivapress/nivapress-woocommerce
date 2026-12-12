<?php
if (!defined('ABSPATH')) {
    exit;
}

class NP_WC_Channel {
    const TABLE = 'np_wc_channel_queue';

    public static function init(): void {
        add_action('transition_post_status', [__CLASS__, 'on_product_publish'], 10, 3);
        add_action('np_wc_process_channel_queue', [__CLASS__, 'process_queue']);
        if (!wp_next_scheduled('np_wc_process_channel_queue')) {
            wp_schedule_event(time() + 60, 'np_1min', 'np_wc_process_channel_queue');
        }
    }

    public static function on_product_publish($newStatus, $oldStatus, $post): void {
        if (!is_object($post) || $post->post_type !== 'product') {
            return;
        }
        if ($newStatus !== 'publish' || $oldStatus === 'publish') {
            return;
        }
        $o = NP_WC_Config::opts();
        if (empty($o['channel_enabled']) || empty($o['channel_link'])) {
            return;
        }

        $product = function_exists('wc_get_product') ? wc_get_product($post->ID) : null;
        if (!$product) {
            return;
        }

        global $wpdb;
        $t      = $wpdb->prefix . self::TABLE;
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE product_id=%d AND status IN ('pending','sent')", $post->ID));
        if ($exists) {
            return;
        }

        $priceHtml = $product->get_price() !== ''
            ? html_entity_decode(wp_strip_all_tags(wc_price($product->get_price())))
            : '';
        $imgUrl = wp_get_attachment_image_url($product->get_image_id(), 'large') ?: '';

        // Randomized jitter (min gap + 5..20s) to avoid fixed-interval detection.
        $baseGap = max(15, (int) ($o['channel_gap_sec'] ?? 30));
        $jitter  = random_int(5, 20);
        $lastAt  = $wpdb->get_var("SELECT MAX(scheduled_at) FROM $t WHERE status='pending'");
        $baseTs  = $lastAt ? max(time(), strtotime($lastAt)) : time();

        $wpdb->insert($t, [
            'product_id'   => $post->ID,
            'product_name' => $product->get_name(),
            'price'        => $priceHtml,
            'image_url'    => $imgUrl,
            'permalink'    => get_permalink($post->ID),
            'status'       => 'pending',
            'scheduled_at' => gmdate('Y-m-d H:i:s', $baseTs + $baseGap + $jitter),
        ]);
    }

    public static function process_queue(): void {
        $o = NP_WC_Config::opts();
        if (empty($o['channel_enabled']) || empty($o['channel_link']) || !NP_WC_Config::is_connected()) {
            return;
        }

        global $wpdb;
        $t         = $wpdb->prefix . self::TABLE;
        $dailyCap  = max(1, (int) ($o['channel_daily_cap'] ?? 20));
        $today     = gmdate('Y-m-d 00:00:00');
        $sentToday = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE status='sent' AND sent_at >= %s", $today));
        if ($sentToday >= $dailyCap) {
            return;
        }

        $now = gmdate('Y-m-d H:i:s');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE status='pending' AND scheduled_at <= %s ORDER BY id ASC LIMIT 1", $now));
        if (!$row) {
            return;
        }

        $res = NP_WC_API::send_sync('plugin.channel_post', [
            'channel_link' => $o['channel_link'],
            'product_id'   => (int) $row->product_id,
            'product_name' => $row->product_name,
            'price'        => $row->price,
            'image_url'    => $row->image_url,
            'permalink'    => $row->permalink,
        ]);

        if (!empty($res['ok'])) {
            $wpdb->update($t, ['status' => 'sent', 'sent_at' => $now, 'error_msg' => null], ['id' => $row->id]);
        } else {
            $wpdb->update($t, ['status' => 'failed', 'error_msg' => (string) ($res['error'] ?? 'Failed')], ['id' => $row->id]);
        }
    }

    public static function recent_queue(int $limit = 15): array {
        global $wpdb;
        $t = $wpdb->prefix . self::TABLE;
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            return [];
        }
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM $t ORDER BY id DESC LIMIT %d", $limit)) ?: [];
    }
}
