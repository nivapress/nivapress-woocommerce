<?php
if (!defined('ABSPATH')) {
    exit;
}

class NP_WC_Cart {
    const TABLE = 'wcwa_pending_carts';

    public static function init(): void {
        if (get_option('np_wc_db_ver') !== NP_WC_VERSION) {
            self::activate();
            update_option('np_wc_db_ver', NP_WC_VERSION);
        }

        add_action('wp_ajax_wcwa_capture', [__CLASS__, 'ajax_capture']);
        add_action('wp_ajax_nopriv_wcwa_capture', [__CLASS__, 'ajax_capture']);
        add_action('woocommerce_checkout_order_processed', [__CLASS__, 'cart_converted'], 10, 1);
        add_action('wcwa_sweep_carts', [__CLASS__, 'sweep_carts']);
        add_action('woocommerce_subscription_payment_failed', [__CLASS__, 'sub_failed'], 10, 1);

        add_filter('cron_schedules', function ($s) {
            $s['wcwa_5min'] = ['interval' => 300, 'display' => 'Every 5 minutes'];
            $s['np_1min']   = ['interval' => 60,  'display' => 'Every 1 minute'];
            return $s;
        });

        if (!wp_next_scheduled('wcwa_sweep_carts')) {
            wp_schedule_event(time() + 300, 'wcwa_5min', 'wcwa_sweep_carts');
        }
    }

    public static function activate(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $t1 = $wpdb->prefix . self::TABLE;
        dbDelta("CREATE TABLE $t1 (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            cart_hash VARCHAR(64) NOT NULL,
            phone VARCHAR(32) NULL,
            email VARCHAR(191) NULL,
            total VARCHAR(32) NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY cart_hash (cart_hash),
            KEY status (status)
        ) $charset;");

        $t2 = $wpdb->prefix . NP_WC_Channel::TABLE;
        dbDelta("CREATE TABLE $t2 (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id BIGINT UNSIGNED NOT NULL,
            product_name VARCHAR(255) NOT NULL,
            price VARCHAR(64) NULL,
            image_url TEXT NULL,
            permalink TEXT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            error_msg TEXT NULL,
            scheduled_at DATETIME NOT NULL,
            sent_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY product_id (product_id)
        ) $charset;");

        if (!get_option(NP_WC_Config::OPT)) {
            add_option(NP_WC_Config::OPT, NP_WC_Config::opts());
        }
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook('wcwa_sweep_carts');
        wp_clear_scheduled_hook('np_wc_process_channel_queue');
    }

    public static function ajax_capture(): void {
        global $wpdb;
        $phone = preg_replace('/\D+/', '', isset($_POST['phone']) ? sanitize_text_field($_POST['phone']) : '');
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        if ($phone === '' && $email === '') {
            wp_die('', '', ['response' => 204]);
        }
        $cid   = (function_exists('WC') && WC()->session) ? WC()->session->get_customer_id() : '';
        $hash  = md5(($phone ?: $email) . '|' . $cid);
        $total = (function_exists('WC') && WC()->cart) ? WC()->cart->get_total('edit') : '';
        $t     = $wpdb->prefix . self::TABLE;
        $now   = current_time('mysql');

        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE cart_hash=%s AND status='pending'", $hash));
        if ($exists) {
            $wpdb->update($t, ['phone' => $phone, 'email' => $email, 'total' => $total, 'updated_at' => $now], ['id' => $exists]);
        } else {
            $wpdb->insert($t, ['cart_hash' => $hash, 'phone' => $phone, 'email' => $email, 'total' => $total, 'status' => 'pending', 'updated_at' => $now]);
        }
        wp_die('', '', ['response' => 204]);
    }

    public static function cart_converted($order_id): void {
        global $wpdb;
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }
        $phone = preg_replace('/\D+/', '', $order->get_billing_phone());
        $t     = $wpdb->prefix . self::TABLE;
        if ($phone) {
            $wpdb->query($wpdb->prepare("UPDATE $t SET status='converted' WHERE phone=%s AND status='pending'", $phone));
        }
    }

    public static function sweep_carts(): void {
        global $wpdb;
        $o      = NP_WC_Config::opts();
        $t      = $wpdb->prefix . self::TABLE;
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(5, (int) ($o['delay_min'] ?? 30)) * 60);
        $rows   = $wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE status='pending' AND updated_at < %s LIMIT 50", $cutoff));

        foreach ($rows as $r) {
            NP_WC_API::send('checkout.created', [
                'id'      => $r->id,
                'token'   => $r->cart_hash,
                'total'   => $r->total,
                'email'   => $r->email,
                'billing' => ['phone' => $r->phone, 'email' => $r->email],
            ]);
            $wpdb->update($t, ['status' => 'notified'], ['id' => $r->id]);
        }
    }

    public static function sub_failed($subscription): void {
        if (!is_object($subscription)) {
            return;
        }
        $last  = method_exists($subscription, 'get_last_order') ? $subscription->get_last_order('all') : null;
        $order = $last ?: $subscription;
        NP_WC_API::send('subscription.payment_failed', [
            'id'        => $order->get_id(),
            'number'    => $order->get_order_number(),
            'order_key' => method_exists($order, 'get_order_key') ? $order->get_order_key() : '',
            'total'     => $order->get_total(),
            'currency'  => $order->get_currency(),
            'status'    => 'failed',
            'billing'   => [
                'first_name' => $order->get_billing_first_name(),
                'last_name'  => $order->get_billing_last_name(),
                'phone'      => $order->get_billing_phone(),
                'email'      => $order->get_billing_email(),
            ],
        ]);
    }
}

