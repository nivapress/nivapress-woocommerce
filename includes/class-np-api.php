<?php
if (!defined('ABSPATH')) {
    exit;
}

class NP_WC_API {
    public static function init(): void {
        add_action('rest_api_init', [__CLASS__, 'register_rest']);
        add_action('update_option_' . NP_WC_Config::OPT, [__CLASS__, 'push_settings_sync'], 10, 2);
    }

    public static function send(string $topic, array $payload): void {
        $o = NP_WC_Config::opts();
        if (empty($o['enabled']) || empty($o['url']) || empty($o['secret'])) {
            return;
        }
        $body = wp_json_encode($payload);
        $sig  = base64_encode(hash_hmac('sha256', $body, $o['secret'], true));
        wp_remote_post($o['url'], [
            'timeout'   => 8,
            'blocking'  => false,
            'sslverify' => !str_contains($o['url'], 'waba.com'),
            'headers'   => [
                'Content-Type'           => 'application/json',
                'X-WC-Webhook-Topic'     => $topic,
                'X-WC-Webhook-Signature' => $sig,
                'X-WC-Webhook-Source'    => home_url(),
            ],
            'body' => $body,
        ]);
    }

    public static function send_sync(string $topic, array $payload): array {
        $o = NP_WC_Config::opts();
        if (empty($o['enabled']) || empty($o['url']) || empty($o['secret'])) {
            return ['ok' => false, 'error' => 'Webhook URL or Secret is not configured.'];
        }
        $body = wp_json_encode($payload);
        $sig  = base64_encode(hash_hmac('sha256', $body, $o['secret'], true));
        $res  = wp_remote_post($o['url'], [
            'timeout'   => 15,
            'blocking'  => true,
            'sslverify' => !str_contains($o['url'], 'waba.com'),
            'headers'   => [
                'Content-Type'           => 'application/json',
                'X-WC-Webhook-Topic'     => $topic,
                'X-WC-Webhook-Signature' => $sig,
                'X-WC-Webhook-Source'    => home_url(),
            ],
            'body' => $body,
        ]);
        if (is_wp_error($res)) {
            return ['ok' => false, 'error' => $res->get_error_message()];
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        $json = json_decode(wp_remote_retrieve_body($res), true);
        if ($code >= 200 && $code < 300 && (!is_array($json) || !empty($json['ok']))) {
            return ['ok' => true, 'data' => is_array($json) ? $json : []];
        }
        return [
            'ok'    => false,
            'error' => is_array($json) && !empty($json['error']) ? (string) $json['error'] : ('HTTP ' . $code),
        ];
    }

    public static function v1_get(string $path): array {
        $o   = NP_WC_Config::opts();
        $key = trim((string) ($o['api_key'] ?? ''));
        if ($key === '') {
            return ['ok' => false, 'error' => 'REST API Key (wsk_...) is not configured.'];
        }
        $res = wp_remote_get(NP_WC_Config::app_url() . '/api/v1' . $path, [
            'timeout'   => 12,
            'sslverify' => !str_contains(NP_WC_Config::app_url(), 'waba.com'),
            'headers'   => [
                'Authorization' => 'Bearer ' . $key,
                'Accept'        => 'application/json',
            ],
        ]);
        if (is_wp_error($res)) {
            return ['ok' => false, 'error' => $res->get_error_message()];
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        $json = json_decode(wp_remote_retrieve_body($res), true);
        if ($code >= 200 && $code < 300 && is_array($json)) {
            return ['ok' => true, 'data' => $json['data'] ?? $json];
        }
        return ['ok' => false, 'error' => $json['message'] ?? ('HTTP ' . $code)];
    }

    private static function verify_webhook_sig($req) {
        $o      = NP_WC_Config::opts();
        $secret = (string) ($o['secret'] ?? '');
        if ($secret === '') {
            return new WP_REST_Response(['ok' => false, 'error' => 'Not configured'], 401);
        }
        $raw      = $req->get_body();
        $sig      = (string) $req->get_header('x-wc-webhook-signature');
        $expected = base64_encode(hash_hmac('sha256', $raw, $secret, true));
        if (!hash_equals($expected, $sig)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Bad signature'], 401);
        }
        return json_decode($raw, true) ?: [];
    }

    public static function register_rest(): void {
        register_rest_route('nivapress/v1', '/sync-mode', [
            'methods'             => 'POST',
            'permission_callback' => '__return_true',
            'callback'            => function ($req) {
                $data = self::verify_webhook_sig($req);
                if ($data instanceof WP_REST_Response) {
                    return $data;
                }
                $o    = NP_WC_Config::opts();
                $mode = in_array($data['sender_mode'] ?? 'auto', ['auto', 'baileys', 'waba'], true)
                    ? $data['sender_mode']
                    : 'auto';

                $o['sender_mode'] = $mode;
                if (isset($data['baileys_number'])) {
                    $o['baileys_number'] = sanitize_text_field($data['baileys_number']);
                }
                if (isset($data['waba_number'])) {
                    $o['waba_number'] = sanitize_text_field($data['waba_number']);
                }
                self::save_silently($o);
                return new WP_REST_Response(['ok' => true, 'sender_mode' => $mode], 200);
            },
        ]);

        register_rest_route('nivapress/v1', '/appointment-notify', [
            'methods'             => 'POST',
            'permission_callback' => '__return_true',
            'callback'            => function ($req) {
                $data = self::verify_webhook_sig($req);
                if ($data instanceof WP_REST_Response) {
                    return $data;
                }
                $entry = [
                    'appointment_id' => (int) ($data['appointment_id'] ?? 0),
                    'title'          => sanitize_text_field($data['title'] ?? 'Appointment'),
                    'customer_name'  => sanitize_text_field($data['customer_name'] ?? ''),
                    'customer_phone' => sanitize_text_field($data['customer_phone'] ?? ''),
                    'customer_email' => sanitize_email($data['customer_email'] ?? ''),
                    'when'           => sanitize_text_field($data['when'] ?? ''),
                    'note'           => sanitize_text_field($data['note'] ?? ''),
                    'created_at'     => sanitize_text_field($data['created_at'] ?? current_time('mysql')),
                ];
                $list = get_option('np_wc_recent_bookings', []);
                if (!is_array($list)) {
                    $list = [];
                }
                array_unshift($list, $entry);
                $list = array_slice($list, 0, 30);
                update_option('np_wc_recent_bookings', $list, false);
                $unread = (int) get_option('np_wc_unread_bookings', 0);
                update_option('np_wc_unread_bookings', $unread + 1, false);
                return new WP_REST_Response(['ok' => true], 200);
            },
        ]);
    }

    public static function save_silently(array $o): void {
        remove_action('update_option_' . NP_WC_Config::OPT, [__CLASS__, 'push_settings_sync'], 10);
        NP_WC_Config::update($o);
        add_action('update_option_' . NP_WC_Config::OPT, [__CLASS__, 'push_settings_sync'], 10, 2);
    }

    public static function push_settings_sync($old, $new): void {
        if (!is_array($new) || empty($new['url']) || empty($new['secret'])) {
            return;
        }
        $mode = in_array($new['sender_mode'] ?? 'auto', ['auto', 'baileys', 'waba'], true)
            ? $new['sender_mode']
            : 'auto';
        $res = self::send_sync('plugin.settings_sync', ['sender_mode' => $mode]);
        if (!empty($res['ok']) && !empty($res['data'])) {
            $new['baileys_number'] = sanitize_text_field($res['data']['baileys_number'] ?? ($new['baileys_number'] ?? ''));
            $new['waba_number']    = sanitize_text_field($res['data']['waba_number'] ?? ($new['waba_number'] ?? ''));
            self::save_silently($new);
        }

        // Sync Chat Widget design if widget settings changed.
        $widgetChanged = is_array($old) && (
            ($old['widget_title'] ?? '') !== ($new['widget_title'] ?? '') ||
            ($old['widget_logo'] ?? '') !== ($new['widget_logo'] ?? '') ||
            ($old['widget_welcome'] ?? '') !== ($new['widget_welcome'] ?? '') ||
            ($old['widget_color'] ?? '') !== ($new['widget_color'] ?? '') ||
            ($old['widget_position'] ?? '') !== ($new['widget_position'] ?? '') ||
            ($old['widget_btn_label'] ?? '') !== ($new['widget_btn_label'] ?? '') ||
            ($old['widget_booking_enabled'] ?? 0) !== ($new['widget_booking_enabled'] ?? 0) ||
            ($old['widget_booking_label'] ?? '') !== ($new['widget_booking_label'] ?? '')
        );
        if (($_POST['wcwa_bridge_options']['_tab'] ?? '') === 'widget' || $widgetChanged) {
            $wRes = self::send_sync('plugin.widget_update', [
                'widget_token'    => (string) ($new['widget_token'] ?? ''),
                'header_title'    => (string) ($new['widget_title'] ?? ''),
                'logo_url'        => (string) ($new['widget_logo'] ?? ''),
                'welcome_message' => (string) ($new['widget_welcome'] ?? ''),
                'brand_color'     => (string) ($new['widget_color'] ?? '#075E54'),
                'position'        => (string) ($new['widget_position'] ?? 'bottom-right'),
                'button_label'    => (string) ($new['widget_btn_label'] ?? 'Start chat'),
                'booking_enabled' => !empty($new['widget_booking_enabled']),
                'booking_label'   => (string) ($new['widget_booking_label'] ?? 'Book Appointment'),
            ]);
            if (!empty($wRes['ok']) && !empty($wRes['data']['widget_token'])) {
                $new['widget_token'] = sanitize_text_field($wRes['data']['widget_token']);
                self::save_silently($new);
            }
        }
    }
}
