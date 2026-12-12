<?php
if (!defined('ABSPATH')) {
    exit;
}

class NP_WC_OTP {
    public static function init(): void {
        add_action('wp_ajax_wcwa_otp_send', [__CLASS__, 'ajax_send']);
        add_action('wp_ajax_nopriv_wcwa_otp_send', [__CLASS__, 'ajax_send']);
        add_action('wp_ajax_wcwa_otp_verify', [__CLASS__, 'ajax_verify']);
        add_action('wp_ajax_nopriv_wcwa_otp_verify', [__CLASS__, 'ajax_verify']);

        add_action('woocommerce_after_checkout_billing_form', [__CLASS__, 'checkout_box']);
        add_action('woocommerce_checkout_process', [__CLASS__, 'validate_checkout']);
        add_action('woocommerce_login_form_end', [__CLASS__, 'login_box']);
    }

    public static function ajax_send(): void {
        $phone   = NP_WC_Config::normalize_phone($_POST['phone'] ?? '');
        $purpose = sanitize_key($_POST['purpose'] ?? 'checkout');
        if (strlen($phone) < 10) {
            wp_send_json_error(['message' => 'Please enter a valid WhatsApp phone number.']);
        }

        $coolKey = 'wcwa_cool_' . md5($phone . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        if (get_transient($coolKey)) {
            wp_send_json_error(['message' => 'Please wait 30 seconds before requesting another OTP.']);
        }

        $o    = NP_WC_Config::opts();
        $ttl  = max(2, (int) ($o['otp_ttl'] ?? 10));
        $code = (string) random_int(100000, 999999);
        $hash = hash_hmac('sha256', $phone . '|' . $code, wp_salt('auth'));

        $res = NP_WC_API::send_sync('otp.send', [
            'phone'       => $phone,
            'code'        => $code,
            'purpose'     => $purpose,
            'sender_mode' => $o['sender_mode'] ?? 'auto',
            'store_name'  => get_bloginfo('name'),
            'ttl_minutes' => $ttl,
        ]);

        if (empty($res['ok'])) {
            wp_send_json_error(['message' => $res['error'] ?? 'Could not send WhatsApp OTP.']);
        }

        set_transient('wcwa_otp_' . md5($phone), [
            'hash'     => $hash,
            'attempts' => 0,
            'verified' => false,
        ], $ttl * MINUTE_IN_SECONDS);
        set_transient($coolKey, 1, 30);

        wp_send_json_success(['message' => 'OTP sent to your WhatsApp!']);
    }

    public static function verify_code($rawPhone, $code): array {
        $phone = NP_WC_Config::normalize_phone($rawPhone);
        $code  = preg_replace('/\D+/', '', (string) $code);
        if (strlen($phone) < 10 || strlen($code) < 4) {
            return [false, 'Invalid phone number or OTP.'];
        }

        $key = 'wcwa_otp_' . md5($phone);
        $row = get_transient($key);
        if (!is_array($row)) {
            return [false, 'OTP expired or not requested.'];
        }
        if (($row['attempts'] ?? 0) >= 5) {
            delete_transient($key);
            return [false, 'Too many wrong attempts. Please request a new OTP.'];
        }

        $expected = hash_hmac('sha256', $phone . '|' . $code, wp_salt('auth'));
        if (!hash_equals((string) $row['hash'], $expected)) {
            $row['attempts'] = (int) ($row['attempts'] ?? 0) + 1;
            set_transient($key, $row, 10 * MINUTE_IN_SECONDS);
            return [false, 'Incorrect OTP code.'];
        }

        $row['verified'] = true;
        set_transient($key, $row, 15 * MINUTE_IN_SECONDS);
        if (function_exists('WC') && WC()->session) {
            WC()->session->set('wcwa_verified_phone', $phone);
        }
        return [true, 'WhatsApp verified!'];
    }

    public static function ajax_verify(): void {
        $phone   = $_POST['phone'] ?? '';
        $code    = $_POST['code'] ?? '';
        $purpose = sanitize_key($_POST['purpose'] ?? 'checkout');

        [$ok, $msg] = self::verify_code($phone, $code);
        if (!$ok) {
            wp_send_json_error(['message' => $msg]);
        }

        if ($purpose === 'login') {
            $norm   = NP_WC_Config::normalize_phone($phone);
            $last10 = substr($norm, -10);
            $users  = get_users([
                'number'     => 1,
                'meta_query' => [
                    'relation' => 'OR',
                    ['key' => 'billing_phone', 'value' => $norm, 'compare' => 'LIKE'],
                    ['key' => 'billing_phone', 'value' => $last10, 'compare' => 'LIKE'],
                ],
            ]);
            if (empty($users)) {
                wp_send_json_error(['message' => 'No account found with this WhatsApp number.']);
            }
            $u = $users[0];
            wp_set_current_user($u->ID);
            wp_set_auth_cookie($u->ID, true);
            wp_send_json_success(['message' => 'Logged in!', 'redirect' => wc_get_page_permalink('myaccount')]);
        }

        wp_send_json_success(['message' => $msg]);
    }

    public static function checkout_box(): void {
        $o    = NP_WC_Config::opts();
        $mode = $o['otp_checkout'] ?? 'off';
        if ($mode === 'off') {
            return;
        }
        ?>
        <div id="wcwa-checkout-otp-box" class="wcwa-otp-box" style="display:<?php echo $mode === 'all' ? 'block' : 'none'; ?>;">
            <p class="wcwa-otp-title"><?php esc_html_e('WhatsApp OTP Verification', 'nivapress-woocommerce'); ?></p>
            <div class="wcwa-otp-row">
                <button type="button" id="wcwa-send-otp-btn" class="button"><?php esc_html_e('Send WhatsApp OTP', 'nivapress-woocommerce'); ?></button>
                <input type="text" id="wcwa_otp_code" name="wcwa_otp_code" placeholder="6-digit OTP" maxlength="8" class="wcwa-otp-input">
                <button type="button" id="wcwa-verify-otp-btn" class="button"><?php esc_html_e('Verify', 'nivapress-woocommerce'); ?></button>
                <span id="wcwa-otp-status" class="wcwa-otp-status"></span>
            </div>
        </div>
        <?php
    }

    public static function validate_checkout(): void {
        $o    = NP_WC_Config::opts();
        $mode = $o['otp_checkout'] ?? 'off';
        if ($mode === 'off') {
            return;
        }
        if ($mode === 'cod' && ($_POST['payment_method'] ?? '') !== 'cod') {
            return;
        }

        $phone    = NP_WC_Config::normalize_phone($_POST['billing_phone'] ?? '');
        $verified = (function_exists('WC') && WC()->session) ? WC()->session->get('wcwa_verified_phone') : '';
        if ($verified !== '' && $verified === $phone) {
            return;
        }

        $code = $_POST['wcwa_otp_code'] ?? '';
        if ($code !== '') {
            [$ok] = self::verify_code($phone, $code);
            if ($ok) {
                return;
            }
        }
        wc_add_notice(__('Please verify your WhatsApp number with OTP before placing the order.', 'nivapress-woocommerce'), 'error');
    }

    public static function login_box(): void {
        $o = NP_WC_Config::opts();
        if (empty($o['otp_login'])) {
            return;
        }
        ?>
        <div class="wcwa-otp-box">
            <p class="wcwa-otp-title"><?php esc_html_e('Or Login with WhatsApp OTP', 'nivapress-woocommerce'); ?></p>
            <div class="wcwa-otp-row">
                <input type="text" id="wcwa_login_phone" placeholder="<?php esc_attr_e('WhatsApp Number', 'nivapress-woocommerce'); ?>" class="wcwa-otp-phone">
                <button type="button" id="wcwa-login-send" class="button"><?php esc_html_e('Send OTP', 'nivapress-woocommerce'); ?></button>
                <input type="text" id="wcwa_login_code" placeholder="OTP" maxlength="8" class="wcwa-otp-input">
                <button type="button" id="wcwa-login-verify" class="button button-primary"><?php esc_html_e('Verify & Login', 'nivapress-woocommerce'); ?></button>
                <span id="wcwa-login-status" class="wcwa-otp-status"></span>
            </div>
        </div>
        <?php
    }
}

