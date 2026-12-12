<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}wcwa_pending_carts");
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}np_wc_channel_queue");
delete_option('wcwa_bridge_options');
delete_option('np_wc_db_ver');
