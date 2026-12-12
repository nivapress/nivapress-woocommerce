<?php
if (!defined('ABSPATH')) {
    exit;
}

class NP_WC_Auth {
    public static function init(): void {
        add_action('admin_post_wcwa_authorize_start', [__CLASS__, 'authorize_start']);
        add_action('admin_post_wcwa_authorize_cb', [__CLASS__, 'authorize_cb']);
        add_action('admin_post_wcwa_create_widget', [__CLASS__, 'create_widget']);
    }

    public static function create_widget(): void {
        if (!current_user_can('manage_woocommerce') && !current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        $res = NP_WC_API::send_sync('plugin.widget_create', []);
        if (!empty($res['ok']) && !empty($res['data']['widget_token'])) {
            $o = NP_WC_Config::opts();
            $o['widget_token']   = sanitize_text_field($res['data']['widget_token']);
            $o['widget_enabled'] = 1;
            NP_WC_API::save_silently($o);
            wp_safe_redirect(admin_url('admin.php?page=nivapress-wc&tab=widget&wcwa_widget_ok=1'));
            exit;
        }
        $err = $res['error'] ?? 'Could not create Chat Widget.';
        wp_safe_redirect(admin_url('admin.php?page=nivapress-wc&tab=widget&wcwa_error=' . urlencode($err)));
        exit;
    }

    public static function authorize_start(): void {
        if (!current_user_can('manage_woocommerce') && !current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        $app   = NP_WC_Config::app_url();
        $state = wp_generate_password(24, false, false);
        set_transient('wcwa_auth_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS);

        $target = $app . '/woocommerce/authorize?' . http_build_query([
            'store_url'  => home_url('/'),
            'store_name' => get_bloginfo('name'),
            'return_url' => admin_url('admin-post.php?action=wcwa_authorize_cb'),
            'state'      => $state,
        ]);
        wp_redirect($target);
        exit;
    }

    public static function authorize_cb(): void {
        if (!current_user_can('manage_woocommerce') && !current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        $uid   = get_current_user_id();
        $saved = (string) get_transient('wcwa_auth_state_' . $uid);
        $state = sanitize_text_field($_GET['state'] ?? '');
        delete_transient('wcwa_auth_state_' . $uid);

        if ($saved === '' || !hash_equals($saved, $state)) {
            wp_die('Authorization state mismatch. Please try again from NivaPress WhatsApp settings.');
        }

        $webhookUrl    = esc_url_raw($_GET['webhook_url'] ?? '');
        $webhookSecret = sanitize_text_field($_GET['webhook_secret'] ?? '');
        $apiKey        = sanitize_text_field($_GET['api_key'] ?? '');
        if ($webhookUrl === '' || $webhookSecret === '') {
            wp_die('Missing webhook credentials from ' . esc_html(NP_WC_Config::brand()) . '.');
        }

        $o            = NP_WC_Config::opts();
        $o['url']     = $webhookUrl;
        $o['secret']  = $webhookSecret;
        $o['enabled'] = 1;
        if ($apiKey !== '') {
            $o['api_key'] = $apiKey;
        }
        NP_WC_API::save_silently($o);

        // Auto-create Read/Write WooCommerce REST API key for this store.
        global $wpdb;
        $ck     = 'ck_' . (function_exists('wc_rand_hash') ? wc_rand_hash() : bin2hex(random_bytes(20)));
        $cs     = 'cs_' . (function_exists('wc_rand_hash') ? wc_rand_hash() : bin2hex(random_bytes(20)));
        $ckHash = function_exists('wc_api_hash') ? wc_api_hash($ck) : hash_hmac('sha256', $ck, 'wc-api');

        $wpdb->insert($wpdb->prefix . 'woocommerce_api_keys', [
            'user_id'         => $uid,
            'description'     => NP_WC_Config::brand() . ' WhatsApp Auto-Link',
            'permissions'     => 'read_write',
            'consumer_key'    => $ckHash,
            'consumer_secret' => $cs,
            'truncated_key'   => substr($ck, -7),
        ]);

        $res = NP_WC_API::send_sync('plugin.authorize', [
            'consumer_key'    => $ck,
            'consumer_secret' => $cs,
            'store_name'      => get_bloginfo('name'),
            'store_currency'  => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '',
            'wc_version'      => defined('WC_VERSION') ? WC_VERSION : '',
        ]);

        $flag = !empty($res['ok']) ? 'wcwa_connected=1' : 'wcwa_error=' . urlencode($res['error'] ?? 'Failed');
        wp_safe_redirect(admin_url('admin.php?page=nivapress-wc&' . $flag));
        exit;
    }
}
