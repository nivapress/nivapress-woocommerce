<?php
if (!defined('ABSPATH')) {
    exit;
}

class NP_WC_Config {
    const OPT = 'wcwa_bridge_options';

    public static function init(): void {
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_frontend_assets']);
        add_action('wp_footer', [__CLASS__, 'render_chat_widget']);
    }

    public static function brand(): string {
        return 'NivaPress';
    }

    public static function app_url(): string {
        $o   = self::opts();
        $app = trim((string) ($o['app_url'] ?? ''));
        if ($app !== '') {
            return rtrim($app, '/');
        }
        if (!empty($o['url'])) {
            $p = wp_parse_url($o['url']);
            if (!empty($p['scheme']) && !empty($p['host'])) {
                return $p['scheme'] . '://' . $p['host'] . (!empty($p['port']) ? ':' . $p['port'] : '');
            }
        }
        $baked = 'https://chat.nivapress.com';
        return !str_starts_with($baked, '__') && $baked !== '' ? rtrim($baked, '/') : 'https://chat.nivapress.com';
    }

    public static function opts(): array {
        $bakedApp    = 'https://chat.nivapress.com';
        $bakedUrl    = '';
        $bakedSecret = '';
        $bakedKey    = '';
        $saved = get_option(self::OPT, []);
        return wp_parse_args(is_array($saved) ? $saved : [], [
            'app_url'           => !str_starts_with($bakedApp, '__') && $bakedApp !== '' ? rtrim($bakedApp, '/') : 'https://chat.nivapress.com',
            'url'               => !str_starts_with($bakedUrl, '__') ? $bakedUrl : '',
            'secret'            => !str_starts_with($bakedSecret, '__') ? $bakedSecret : '',
            'api_key'           => !str_starts_with($bakedKey, '__') ? $bakedKey : '',
            'delay_min'         => 30,
            'enabled'           => 1,
            'sender_mode'       => 'auto', // auto | baileys | waba
            'baileys_number'    => '',
            'waba_number'       => '',
            'otp_checkout'      => 'off',  // off | cod | all
            'otp_login'         => 0,
            'otp_cc'            => '91',
            'otp_ttl'           => 10,
            'channel_enabled'   => 0,
            'channel_link'      => '',
            'channel_daily_cap' => 20,
            'channel_gap_sec'   => 30,
            'widget_enabled'    => 0,
            'widget_token'      => '',
            'widget_title'      => get_bloginfo('name'),
            'widget_logo'       => '',
            'widget_welcome'    => 'Hi! How can we help you today?',
            'widget_color'      => '#075E54',
            'widget_position'         => 'bottom-right',
            'widget_btn_label'        => 'Start chat',
            'widget_booking_enabled'  => 0,
            'widget_booking_label'    => 'Book Appointment',
        ]);
    }

    public static function update(array $new): void {
        update_option(self::OPT, $new);
    }

    public static function is_connected(): bool {
        $o = self::opts();
        return !empty($o['url']) && !empty($o['secret']);
    }

    public static function normalize_phone($raw): string {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '') {
            return '';
        }
        $o  = self::opts();
        $cc = preg_replace('/\D+/', '', (string) ($o['otp_cc'] ?? '91'));
        if (strlen($digits) === 10 && $cc !== '') {
            $digits = $cc . $digits;
        }
        return $digits;
    }

    public static function enqueue_frontend_assets(): void {
        $isCheckout = function_exists('is_checkout') && is_checkout();
        $isAccount  = function_exists('is_account_page') && is_account_page();
        if (!$isCheckout && !$isAccount) {
            return;
        }
        $o = self::opts();
        wp_enqueue_style('np-wc-frontend', NP_WC_URL . 'assets/css/frontend.css', [], NP_WC_VERSION);
        wp_enqueue_script('np-wc-frontend', NP_WC_URL . 'assets/js/frontend.js', [], NP_WC_VERSION, true);
        wp_localize_script('np-wc-frontend', 'NivaPressWC', [
            'ajaxUrl'     => admin_url('admin-ajax.php'),
            'isCheckout'  => $isCheckout,
            'otpCheckout' => $o['otp_checkout'] ?? 'off',
        ]);
    }

    public static function render_chat_widget(): void {
        if (is_admin()) {
            return;
        }
        $o = self::opts();
        if (empty($o['enabled']) || empty($o['widget_enabled'])) {
            return;
        }
        $raw = trim((string) ($o['widget_token'] ?? ''));
        if ($raw === '') {
            return;
        }
        $src = str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')
            ? $raw
            : self::app_url() . '/widget/' . rawurlencode($raw) . '/embed.js';
        echo "\n<script src=\"" . esc_url($src) . "\" async></script>\n";
    }
}
