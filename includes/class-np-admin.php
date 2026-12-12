<?php
if (!defined('ABSPATH')) {
    exit;
}

class NP_WC_Admin {
    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('admin_notices', [__CLASS__, 'booking_admin_notice']);
        add_action('admin_notices', [__CLASS__, 'remote_plugin_notices']);
        add_action('admin_post_np_wc_dismiss_notice', [__CLASS__, 'handle_dismiss_notice']);
        add_filter('plugin_action_links_' . plugin_basename(NP_WC_FILE), [__CLASS__, 'action_links']);
    }

    public static function handle_dismiss_notice(): void {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Forbidden', 403);
        }
        check_admin_referer('np_wc_dismiss_notice');
        $kind = sanitize_key($_GET['kind'] ?? '');
        $id   = sanitize_text_field($_GET['nid'] ?? '');
        if ($kind === 'expiry' && $id !== '') {
            update_option('np_wc_dismissed_expiry_id', $id, false);
        } elseif ($kind === 'broadcast' && $id !== '') {
            update_option('np_wc_dismissed_plugin_notice_id', $id, false);
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=nivapress-wc'));
        exit;
    }

    private static function fetch_remote_notices(bool $force = false): array {
        if (!NP_WC_Config::is_connected()) {
            return [];
        }
        if (!$force) {
            $cached = get_transient('np_wc_remote_notices');
            if (is_array($cached)) {
                return $cached;
            }
        }
        $st = NP_WC_API::send_sync('plugin.status', []);
        if (empty($st['ok']) || empty($st['data'])) {
            set_transient('np_wc_remote_notices', [], 5 * MINUTE_IN_SECONDS);
            return [];
        }
        $notices = [
            'expiry_notice' => is_array($st['data']['expiry_notice'] ?? null) ? $st['data']['expiry_notice'] : null,
            'plugin_notice' => is_array($st['data']['plugin_notice'] ?? null) ? $st['data']['plugin_notice'] : null,
        ];
        set_transient('np_wc_remote_notices', $notices, 15 * MINUTE_IN_SECONDS);
        return $notices;
    }

    public static function remote_plugin_notices(): void {
        if (!current_user_can('manage_woocommerce') || !NP_WC_Config::is_connected()) {
            return;
        }
        $notices = self::fetch_remote_notices(false);
        $brand   = NP_WC_Config::brand();

        $exp = $notices['expiry_notice'] ?? null;
        if (is_array($exp) && !empty($exp['id'])) {
            if (get_option('np_wc_dismissed_expiry_id', '') !== $exp['id']) {
                $days = (int) ($exp['days_left'] ?? 0);
                $when = $days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : "in {$days} days");
                $dismissUrl = wp_nonce_url(
                    admin_url('admin-post.php?action=np_wc_dismiss_notice&kind=expiry&nid=' . rawurlencode((string) $exp['id'])),
                    'np_wc_dismiss_notice'
                );
                echo '<div class="notice notice-warning"><p><strong>' . esc_html($brand) . ' Billing Reminder:</strong> '
                    . sprintf(
                        'Your <strong>%s</strong> plan expires %s (%s). ',
                        esc_html($exp['plan_name'] ?? 'Starter'),
                        esc_html($when),
                        esc_html($exp['valid_until'] ?? '')
                    )
                    . (!empty($exp['renew_url']) ? '<a href="' . esc_url($exp['renew_url']) . '" target="_blank" class="button button-primary button-small" style="margin-left:6px;">Renew Plan &rarr;</a> ' : '')
                    . '<a href="' . esc_url($dismissUrl) . '" style="margin-left:10px;color:#666;text-decoration:none;">Dismiss</a>'
                    . '</p></div>';
            }
        }

        $pn = $notices['plugin_notice'] ?? null;
        if (is_array($pn) && !empty($pn['id']) && !empty($pn['message'])) {
            if (get_option('np_wc_dismissed_plugin_notice_id', '') !== $pn['id']) {
                $tone = in_array($pn['tone'] ?? 'info', ['info', 'warning', 'success'], true) ? $pn['tone'] : 'info';
                $dismissUrl = wp_nonce_url(
                    admin_url('admin-post.php?action=np_wc_dismiss_notice&kind=broadcast&nid=' . rawurlencode((string) $pn['id'])),
                    'np_wc_dismiss_notice'
                );
                echo '<div class="notice notice-' . esc_attr($tone) . '"><p>'
                    . (!empty($pn['title']) ? '<strong>' . esc_html($brand) . ' — ' . esc_html($pn['title']) . ':</strong> ' : '<strong>' . esc_html($brand) . ':</strong> ')
                    . esc_html($pn['message'])
                    . (!empty($pn['cta_url']) ? ' <a href="' . esc_url($pn['cta_url']) . '" target="_blank" class="button button-secondary button-small" style="margin-left:6px;">' . esc_html(!empty($pn['cta_label']) ? $pn['cta_label'] : 'Learn More') . ' &rarr;</a>' : '')
                    . ' <a href="' . esc_url($dismissUrl) . '" style="margin-left:10px;color:#666;text-decoration:none;">Dismiss</a>'
                    . '</p></div>';
            }
        }
    }

    public static function booking_admin_notice(): void {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $unread = (int) get_option('np_wc_unread_bookings', 0);
        if ($unread <= 0) {
            return;
        }
        if (($_GET['page'] ?? '') === 'nivapress-wc' && ($_GET['tab'] ?? '') === 'bookings') {
            return;
        }
        $list   = get_option('np_wc_recent_bookings', []);
        $latest = is_array($list) && !empty($list[0]) ? $list[0] : null;
        $url    = admin_url('admin.php?page=nivapress-wc&tab=bookings');
        $detail = $latest
            ? sprintf(' Latest: %s (%s) — %s.', esc_html($latest['customer_name'] ?? ''), esc_html($latest['customer_phone'] ?? ''), esc_html($latest['when'] ?? ''))
            : '';
        echo '<div class="notice notice-info is-dismissible"><p><strong>' . esc_html(NP_WC_Config::brand()) . ' WhatsApp:</strong> '
            . sprintf('%d new appointment booking%s received from Chat Widget.', $unread, $unread > 1 ? 's' : '')
            . $detail
            . ' <a href="' . esc_url($url) . '"><strong>View Bookings &rarr;</strong></a></p></div>';
    }

    public static function action_links(array $links): array {
        $url = admin_url('admin.php?page=nivapress-wc');
        array_unshift($links, '<a href="' . esc_url($url) . '">Dashboard</a>');
        return $links;
    }

    public static function menu(): void {
        $brand = NP_WC_Config::brand();
        add_submenu_page('woocommerce', $brand . ' WhatsApp', $brand . ' WhatsApp', 'manage_woocommerce', 'nivapress-wc', [__CLASS__, 'page']);
        add_options_page($brand . ' WhatsApp', $brand . ' WhatsApp', 'manage_options', 'wcwa-bridge', [__CLASS__, 'page']);
    }

    public static function enqueue_assets($hook): void {
        if (!str_contains((string) $hook, 'nivapress-wc') && !str_contains((string) $hook, 'wcwa-bridge')) {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_style('np-wc-admin', NP_WC_URL . 'assets/css/admin.css', [], NP_WC_VERSION);
        wp_enqueue_script('np-wc-admin', NP_WC_URL . 'assets/js/admin.js', [], NP_WC_VERSION, true);
    }

    public static function settings(): void {
        register_setting('wcwa_bridge', NP_WC_Config::OPT, [__CLASS__, 'sanitize']);
    }

    public static function sanitize($in): array {
        $prev = NP_WC_Config::opts();
        $tab  = sanitize_key($in['_tab'] ?? 'connection');

        if ($tab === 'connection') {
            $prev['app_url']     = esc_url_raw($in['app_url'] ?? $prev['app_url']);
            $prev['url']         = esc_url_raw($in['url'] ?? $prev['url']);
            $prev['secret']      = sanitize_text_field($in['secret'] ?? $prev['secret']);
            $prev['api_key']     = sanitize_text_field($in['api_key'] ?? $prev['api_key']);
            $prev['enabled']     = empty($in['enabled']) ? 0 : 1;
            $prev['sender_mode'] = in_array($in['sender_mode'] ?? 'auto', ['auto', 'baileys', 'waba'], true) ? $in['sender_mode'] : 'auto';
        } elseif ($tab === 'otp') {
            $prev['otp_checkout'] = in_array($in['otp_checkout'] ?? 'off', ['off', 'cod', 'all'], true) ? $in['otp_checkout'] : 'off';
            $prev['otp_login']    = empty($in['otp_login']) ? 0 : 1;
            $prev['otp_cc']       = preg_replace('/\D+/', '', (string) ($in['otp_cc'] ?? '91')) ?: '91';
            $prev['otp_ttl']      = max(2, min(60, (int) ($in['otp_ttl'] ?? 10)));
        } elseif ($tab === 'cart') {
            $prev['delay_min'] = max(5, (int) ($in['delay_min'] ?? 30));
        } elseif ($tab === 'channel') {
            $prev['channel_enabled']   = empty($in['channel_enabled']) ? 0 : 1;
            $prev['channel_link']      = esc_url_raw($in['channel_link'] ?? '');
            $prev['channel_daily_cap'] = max(1, min(200, (int) ($in['channel_daily_cap'] ?? 20)));
            $prev['channel_gap_sec']   = max(15, min(600, (int) ($in['channel_gap_sec'] ?? 30)));
        } elseif ($tab === 'widget') {
            $prev['widget_enabled']   = empty($in['widget_enabled']) ? 0 : 1;
            $prev['widget_token']     = sanitize_text_field($in['widget_token'] ?? '');
            $prev['widget_title']     = sanitize_text_field($in['widget_title'] ?? get_bloginfo('name'));
            $prev['widget_logo']      = esc_url_raw($in['widget_logo'] ?? '');
            $prev['widget_welcome']   = sanitize_text_field($in['widget_welcome'] ?? 'Hi! How can we help you today?');
            $prev['widget_color']     = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($in['widget_color'] ?? '')) ? $in['widget_color'] : '#075E54';
            $prev['widget_position']        = in_array($in['widget_position'] ?? 'bottom-right', ['bottom-right', 'bottom-left'], true) ? $in['widget_position'] : 'bottom-right';
            $prev['widget_btn_label']       = sanitize_text_field($in['widget_btn_label'] ?? 'Start chat');
            $prev['widget_booking_enabled'] = empty($in['widget_booking_enabled']) ? 0 : 1;
            $prev['widget_booking_label']   = sanitize_text_field($in['widget_booking_label'] ?? 'Book Appointment') ?: 'Book Appointment';
        }

        return $prev;
    }

    public static function page(): void {
        $o         = NP_WC_Config::opts();
        $brand     = NP_WC_Config::brand();
        $connected = NP_WC_Config::is_connected();
        $tab       = sanitize_key($_GET['tab'] ?? 'connection');
        $tabs      = [
            'connection' => ['Connection & Mode', '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6.5 9.5l3-3M5 7L3.5 8.5a2.1 2.1 0 003 3L8 10m3-1l1.5-1.5a2.1 2.1 0 00-3-3L8 6"/></svg>'],
            'otp'        => ['OTP Verification', '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M8 1.5l5 2v4c0 3.5-2.2 6-5 7-2.8-1-5-3.5-5-7v-4l5-2z"/><path d="M6 8l1.5 1.5L10.5 6.5"/></svg>'],
            'cart'       => ['Abandoned Cart', '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2 2.5h2l1.4 7h7.2l1.2-5H4.5"/><circle cx="6.5" cy="12.5" r="1"/><circle cx="11.5" cy="12.5" r="1"/></svg>'],
            'channel'    => ['Channel Auto-Post', '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2.5 9.5V6.5l8-3v9l-8-3z"/><path d="M10.5 6.5l2.5-.8v4.6l-2.5-.8M5 10.5l.8 3"/></svg>'],
            'widget'     => ['Chat Widget', '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2.5 3.5h11v8H6l-3.5 2.5v-10.5z"/></svg>'],
            'bookings'   => ['Bookings', '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2" y="3" width="12" height="11" rx="2"/><path d="M2 6.5h12M5.5 1.5v3M10.5 1.5v3"/></svg>'],
            'account'    => ['Plan & Usage', '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2" y="3" width="12" height="10" rx="2"/><path d="M2 6.5h12"/></svg>'],
        ];
        if (!isset($tabs[$tab])) {
            $tab = 'connection';
        }
        $unreadBookings = (int) get_option('np_wc_unread_bookings', 0);
        if ($tab === 'bookings' && $unreadBookings > 0) {
            update_option('np_wc_unread_bookings', 0, false);
            $unreadBookings = 0;
        }

        if ($connected && in_array($tab, ['connection', 'widget'], true)) {
            $st = NP_WC_API::send_sync('plugin.status', []);
            if (!empty($st['ok']) && !empty($st['data'])) {
                $d = $st['data'];
                if (in_array($d['sender_mode'] ?? '', ['auto', 'baileys', 'waba'], true)) {
                    $o['sender_mode'] = $d['sender_mode'];
                }
                $o['baileys_number'] = sanitize_text_field($d['baileys_number'] ?? '');
                $o['waba_number']    = sanitize_text_field($d['waba_number'] ?? '');
                if (empty($o['widget_token']) && !empty($d['widget_token'])) {
                    $o['widget_token'] = sanitize_text_field($d['widget_token']);
                }
                NP_WC_API::save_silently($o);
                set_transient('np_wc_remote_notices', [
                    'expiry_notice' => is_array($d['expiry_notice'] ?? null) ? $d['expiry_notice'] : null,
                    'plugin_notice' => is_array($d['plugin_notice'] ?? null) ? $d['plugin_notice'] : null,
                ], 15 * MINUTE_IN_SECONDS);
            }
        }

        $pageSlug = sanitize_key($_GET['page'] ?? 'nivapress-wc');
        $baseUrl  = admin_url('admin.php?page=' . $pageSlug);
        $authUrl  = admin_url('admin-post.php?action=wcwa_authorize_start');
        $tabTitle = $tabs[$tab][0];
        ?>
        <div class="np-wc-shell">
            <div class="np-wc-grid">
                <!-- LEFT RAIL -->
                <aside class="np-wc-rail">
                    <div class="np-wc-panel">
                        <div class="np-wc-brand-icon" style="padding:0;overflow:hidden;background:transparent;">
                            <img src="<?php echo esc_url(NP_WC_URL . 'assets/icon.png'); ?>" alt="<?php echo esc_attr($brand); ?>" style="width:44px;height:44px;border-radius:12px;display:block;object-fit:cover;">
                        </div>
                        <div class="np-wc-brand-title"><?php echo esc_html($brand); ?> WhatsApp</div>
                        <div class="np-wc-eyebrow" style="margin-top:4px;">WooCommerce v<?php echo esc_html(NP_WC_VERSION); ?></div>
                        <div class="np-wc-pill <?php echo $connected ? 'is-ok' : ''; ?>">
                            <span class="np-wc-dot"></span>
                            <?php echo $connected ? 'Connected' : 'Not connected'; ?>
                        </div>
                    </div>

                    <nav class="np-wc-nav">
                        <div class="np-wc-eyebrow np-wc-nav-label">Menu</div>
                        <?php foreach ($tabs as $k => [$label, $icon]) : ?>
                            <a href="<?php echo esc_url($baseUrl . '&tab=' . $k); ?>" class="<?php echo $tab === $k ? 'is-active' : ''; ?>">
                                <?php echo $icon; ?>
                                <span><?php echo esc_html($label); ?></span>
                                <?php if ($k === 'bookings' && $unreadBookings > 0) : ?>
                                    <span style="margin-left:auto;background:#10b981;color:#fff;font-size:10px;font-weight:700;padding:1px 6px;border-radius:999px;"><?php echo (int) $unreadBookings; ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>

                    <div class="np-wc-help">
                        <strong><span class="np-wc-dot" style="background:var(--np-wa-green);"></span> Need help?</strong>
                        Manage templates, order automations &amp; WhatsApp QR devices in your <a href="<?php echo esc_url(NP_WC_Config::app_url() . '/woocommerce'); ?>" target="_blank"><?php echo esc_html($brand); ?> Dashboard</a>.
                    </div>
                </aside>

                <!-- MAIN CANVAS -->
                <main class="np-wc-main">
                    <div class="np-wc-top">
                        <div>
                            <div class="np-wc-eyebrow"><?php echo esc_html(strtoupper($brand)); ?> &bull; WOOCOMMERCE / <?php echo esc_html(strtoupper($tabTitle)); ?></div>
                            <h1 class="np-wc-h1"><?php echo esc_html($tabTitle); ?> <em>Suite</em></h1>
                            <p class="np-wc-sub">WhatsApp QR &amp; Meta Cloud API automation — 1-click store link, checkout/login OTPs, abandoned carts &amp; channel posting.</p>
                        </div>
                        <div class="np-wc-actions">
                            <a href="<?php echo esc_url($authUrl); ?>" class="np-btn np-btn-primary">
                                <?php echo $connected ? 'Re-authorize Store' : 'Connect &amp; Authorize'; ?>
                            </a>
                            <a href="<?php echo esc_url(NP_WC_Config::app_url() . '/woocommerce'); ?>" target="_blank" class="np-btn">Open CRM</a>
                        </div>
                    </div>

                    <?php if (!empty($_GET['wcwa_connected'])) : ?>
                        <div class="np-wc-notice is-ok"><strong>Connected!</strong> Store, Webhook, WooCommerce REST API keys, and <?php echo esc_html($brand); ?> REST API key are now linked.</div>
                    <?php elseif (!empty($_GET['wcwa_widget_ok'])) : ?>
                        <div class="np-wc-notice is-ok"><strong>Chat Widget Ready!</strong> Widget token created &amp; connected to your WooCommerce storefront.</div>
                    <?php elseif (!empty($_GET['wcwa_error'])) : ?>
                        <div class="np-wc-notice is-err"><strong>Authorization error:</strong> <?php echo esc_html($_GET['wcwa_error']); ?></div>
                    <?php endif; ?>

                    <div class="np-wc-card">
                        <?php
                        if ($tab === 'connection') {
                            self::render_connection_tab($o, $brand, $connected, $authUrl);
                        } elseif ($tab === 'otp') {
                            self::render_otp_tab($o);
                        } elseif ($tab === 'cart') {
                            self::render_cart_tab($o);
                        } elseif ($tab === 'channel') {
                            self::render_channel_tab($o);
                        } elseif ($tab === 'widget') {
                            self::render_widget_tab($o, $brand);
                        } elseif ($tab === 'bookings') {
                            self::render_bookings_tab($brand);
                        } elseif ($tab === 'account') {
                            self::render_account_tab($o, $brand);
                        }
                        ?>
                    </div>
                </main>
            </div>
        </div>
        <?php
    }

    private static function render_connection_tab(array $o, string $brand, bool $connected, string $authUrl): void {
        $n = NP_WC_Config::OPT;
        ?>
        <div class="np-wc-banner <?php echo $connected ? 'is-ok' : ''; ?>">
            <div>
                <strong><?php echo $connected ? 'Store Linked to ' . esc_html($brand) : '1-Click Automatic Authorize'; ?></strong>
                <p><?php echo $connected ? 'Webhook, WooCommerce REST API keys, and REST API Key are active.' : 'Automatically creates WooCommerce REST API keys, Webhook URL/Secret, and ' . esc_html($brand) . ' REST API key.'; ?></p>
            </div>
            <a href="<?php echo esc_url($authUrl); ?>" class="np-btn <?php echo $connected ? '' : 'np-btn-primary'; ?>">
                <?php echo $connected ? 'Re-authorize' : 'Authorize Now'; ?>
            </a>
        </div>

        <form method="post" action="options.php">
            <?php settings_fields('wcwa_bridge'); ?>
            <input type="hidden" name="<?php echo esc_attr($n); ?>[_tab]" value="connection">
            <div class="np-wc-form-grid">
                <div class="np-wc-field is-full">
                    <label class="np-wc-check">
                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[enabled]" value="1" <?php checked(1, $o['enabled']); ?>>
                        <span>Enable WooCommerce events, OTPs &amp; automations via <?php echo esc_html($brand); ?></span>
                    </label>
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl" for="wcwa_sender_mode">WhatsApp Mode</label>
                    <select id="wcwa_sender_mode" name="<?php echo esc_attr($n); ?>[sender_mode]"
                        data-baileys="<?php echo esc_attr($o['baileys_number']); ?>"
                        data-waba="<?php echo esc_attr($o['waba_number']); ?>"
                        data-brand="<?php echo esc_attr($brand); ?>">
                        <option value="auto" <?php selected('auto', $o['sender_mode']); ?>>Auto (Sync with <?php echo esc_html($brand); ?> Dashboard)</option>
                        <option value="baileys" <?php selected('baileys', $o['sender_mode']); ?>>WhatsApp QR Only (Free / Linked Device)</option>
                        <option value="waba" <?php selected('waba', $o['sender_mode']); ?>>Meta Cloud API Only (WABA)</option>
                    </select>
                    <div id="wcwa-mode-number" class="np-wc-mode-num"></div>
                    <p class="np-wc-hint">2-way synced with your <?php echo esc_html($brand); ?> dashboard.</p>
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl"><?php echo esc_html($brand); ?> App URL</label>
                    <input type="url" name="<?php echo esc_attr($n); ?>[app_url]" value="<?php echo esc_attr($o['app_url']); ?>" placeholder="https://waba.com">
                </div>
                <div class="np-wc-field is-full">
                    <label class="np-lbl">Webhook URL</label>
                    <input type="url" name="<?php echo esc_attr($n); ?>[url]" value="<?php echo esc_attr($o['url']); ?>" placeholder="Auto-filled on Authorize">
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Webhook Secret</label>
                    <input type="text" name="<?php echo esc_attr($n); ?>[secret]" value="<?php echo esc_attr($o['secret']); ?>" placeholder="Auto-filled on Authorize">
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">REST API Key (wsk_...)</label>
                    <input type="password" name="<?php echo esc_attr($n); ?>[api_key]" value="<?php echo esc_attr($o['api_key']); ?>" placeholder="Auto-created on Authorize">
                </div>
            </div>
            <div class="np-wc-footer">
                <button type="submit" class="np-btn np-btn-primary">Save Connection Settings</button>
            </div>
        </form>
        <?php
    }

    private static function render_otp_tab(array $o): void {
        $n = NP_WC_Config::OPT;
        ?>
        <div class="np-wc-card-head"><h2 class="np-wc-card-title">WhatsApp OTP Verification</h2></div>
        <form method="post" action="options.php">
            <?php settings_fields('wcwa_bridge'); ?>
            <input type="hidden" name="<?php echo esc_attr($n); ?>[_tab]" value="otp">
            <div class="np-wc-form-grid">
                <div class="np-wc-field">
                    <label class="np-lbl">Checkout OTP</label>
                    <select name="<?php echo esc_attr($n); ?>[otp_checkout]">
                        <option value="off" <?php selected('off', $o['otp_checkout']); ?>>Off</option>
                        <option value="cod" <?php selected('cod', $o['otp_checkout']); ?>>COD orders only (Recommended)</option>
                        <option value="all" <?php selected('all', $o['otp_checkout']); ?>>All checkout orders</option>
                    </select>
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Default Country Code</label>
                    <input type="text" name="<?php echo esc_attr($n); ?>[otp_cc]" value="<?php echo esc_attr($o['otp_cc']); ?>">
                    <p class="np-wc-hint">Auto-added to 10-digit numbers (e.g. 91).</p>
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">OTP Expiry (minutes)</label>
                    <input type="number" min="2" max="60" name="<?php echo esc_attr($n); ?>[otp_ttl]" value="<?php echo esc_attr($o['otp_ttl']); ?>">
                </div>
                <div class="np-wc-field" style="justify-content:flex-end;">
                    <label class="np-wc-check">
                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[otp_login]" value="1" <?php checked(1, $o['otp_login']); ?>>
                        <span>Show "Login with WhatsApp OTP" on My Account</span>
                    </label>
                </div>
            </div>
            <div class="np-wc-footer">
                <button type="submit" class="np-btn np-btn-primary">Save OTP Settings</button>
            </div>
        </form>
        <?php
    }

    private static function render_cart_tab(array $o): void {
        global $wpdb;
        $n     = NP_WC_Config::OPT;
        $t     = $wpdb->prefix . NP_WC_Cart::TABLE;
        $stats = ['pending' => 0, 'notified' => 0, 'converted' => 0];
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) === $t) {
            foreach ($wpdb->get_results("SELECT status, COUNT(*) AS c FROM $t GROUP BY status") ?: [] as $r) {
                $stats[$r->status] = (int) $r->c;
            }
        }
        ?>
        <div class="np-wc-stats">
            <div class="np-wc-stat"><span>Pending Carts</span><strong><?php echo (int) $stats['pending']; ?></strong><small>Waiting for sweep</small></div>
            <div class="np-wc-stat"><span>Notified</span><strong><?php echo (int) $stats['notified']; ?></strong><small>Sent to WhatsApp</small></div>
            <div class="np-wc-stat"><span>Recovered Orders</span><strong><?php echo (int) $stats['converted']; ?></strong><small>Converted at checkout</small></div>
        </div>
        <form method="post" action="options.php">
            <?php settings_fields('wcwa_bridge'); ?>
            <input type="hidden" name="<?php echo esc_attr($n); ?>[_tab]" value="cart">
            <div class="np-wc-form-grid">
                <div class="np-wc-field">
                    <label class="np-lbl">Abandoned After (minutes)</label>
                    <input type="number" min="5" name="<?php echo esc_attr($n); ?>[delay_min]" value="<?php echo esc_attr($o['delay_min']); ?>">
                    <p class="np-wc-hint">Minimum 5 minutes before triggering follow-up.</p>
                </div>
            </div>
            <div class="np-wc-footer">
                <button type="submit" class="np-btn np-btn-primary">Save Cart Settings</button>
            </div>
        </form>
        <?php
    }

    private static function render_channel_tab(array $o): void {
        $n    = NP_WC_Config::OPT;
        $rows = NP_WC_Channel::recent_queue(15);
        ?>
        <div class="np-wc-card-head"><h2 class="np-wc-card-title">WhatsApp Channel Auto-Post Queue</h2></div>
        <form method="post" action="options.php">
            <?php settings_fields('wcwa_bridge'); ?>
            <input type="hidden" name="<?php echo esc_attr($n); ?>[_tab]" value="channel">
            <div class="np-wc-form-grid">
                <div class="np-wc-field is-full">
                    <label class="np-wc-check">
                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[channel_enabled]" value="1" <?php checked(1, $o['channel_enabled']); ?>>
                        <span>Automatically queue newly published WooCommerce products to WhatsApp Channel (WhatsApp QR only)</span>
                    </label>
                </div>
                <div class="np-wc-field is-full">
                    <label class="np-lbl">WhatsApp Channel Invite Link</label>
                    <input type="url" name="<?php echo esc_attr($n); ?>[channel_link]" value="<?php echo esc_attr($o['channel_link']); ?>" placeholder="https://whatsapp.com/channel/...">
                    <p class="np-wc-hint">Connected WhatsApp QR number must be an Admin of this Channel.</p>
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Daily Post Limit</label>
                    <input type="number" min="1" max="200" name="<?php echo esc_attr($n); ?>[channel_daily_cap]" value="<?php echo esc_attr($o['channel_daily_cap']); ?>">
                    <p class="np-wc-hint">Safe cap: ≤ 150/day.</p>
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Minimum Gap (seconds)</label>
                    <input type="number" min="15" max="600" name="<?php echo esc_attr($n); ?>[channel_gap_sec]" value="<?php echo esc_attr($o['channel_gap_sec']); ?>">
                    <p class="np-wc-hint">Recommended: 30s+ (plus 5–20s random jitter).</p>
                </div>
            </div>
            <div class="np-wc-footer">
                <button type="submit" class="np-btn np-btn-primary">Save Channel Settings</button>
            </div>
        </form>

        <h3 style="margin:22px 0 8px;font-size:15px;">Recent Channel Queue</h3>
        <?php if (empty($rows)) : ?>
            <p class="np-wc-hint">No queued products yet. Publish a WooCommerce product to enqueue it automatically.</p>
        <?php else : ?>
            <table class="np-wc-table">
                <thead><tr><th>Product</th><th>Price</th><th>Status</th><th>Scheduled (UTC)</th><th>Sent (UTC)</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $r) : ?>
                        <tr>
                            <td><?php echo esc_html($r->product_name); ?></td>
                            <td><?php echo esc_html($r->price); ?></td>
                            <td><strong><?php echo esc_html($r->status); ?></strong><?php echo $r->error_msg ? ' — ' . esc_html($r->error_msg) : ''; ?></td>
                            <td><?php echo esc_html($r->scheduled_at); ?></td>
                            <td><?php echo esc_html($r->sent_at ?: '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif;
    }

    private static function render_widget_tab(array $o, string $brand): void {
        $n         = NP_WC_Config::OPT;
        $widgetUrl = NP_WC_Config::app_url() . '/chatbot-widgets';
        $createUrl = admin_url('admin-post.php?action=wcwa_create_widget');
        ?>
        <div class="np-wc-card-head">
            <h2 class="np-wc-card-title">Storefront Chat Widget</h2>
            <div class="np-wc-actions">
                <a href="<?php echo esc_url($createUrl); ?>" class="np-btn">Create &amp; Auto-Connect Widget</a>
                <a href="<?php echo esc_url($widgetUrl); ?>" target="_blank" class="np-btn">Open <?php echo esc_html($brand); ?> Chat Widgets &rarr;</a>
            </div>
        </div>
        <form method="post" action="options.php">
            <?php settings_fields('wcwa_bridge'); ?>
            <input type="hidden" name="<?php echo esc_attr($n); ?>[_tab]" value="widget">
            <div class="np-wc-form-grid">
                <div class="np-wc-field is-full">
                    <label class="np-wc-check">
                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[widget_enabled]" value="1" <?php checked(1, $o['widget_enabled']); ?>>
                        <span>Enable <?php echo esc_html($brand); ?> floating Chat Widget on WooCommerce Storefront</span>
                    </label>
                </div>
                <div class="np-wc-field is-full">
                    <label class="np-lbl">Widget Token or Embed URL</label>
                    <input type="text" name="<?php echo esc_attr($n); ?>[widget_token]" value="<?php echo esc_attr($o['widget_token']); ?>" placeholder="Auto-filled from your active <?php echo esc_attr($brand); ?> Chat Widget (or click Create &amp; Auto-Connect above)">
                    <p class="np-wc-hint">Create or customize your widget in <a href="<?php echo esc_url($widgetUrl); ?>" target="_blank" style="color:var(--np-wa-deep);font-weight:600;"><?php echo esc_html($brand); ?> &rarr; Chat Widget</a>, or click <strong>Create &amp; Auto-Connect Widget</strong> above.</p>
                </div>

                <div class="np-wc-field">
                    <label class="np-lbl">Company / Header Name</label>
                    <input type="text" name="<?php echo esc_attr($n); ?>[widget_title]" value="<?php echo esc_attr($o['widget_title']); ?>" placeholder="Your Company Name">
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Brand Color</label>
                    <input type="color" name="<?php echo esc_attr($n); ?>[widget_color]" value="<?php echo esc_attr($o['widget_color']); ?>" style="height:40px;padding:3px 6px;width:90px;">
                </div>
                <div class="np-wc-field is-full">
                    <label class="np-lbl">Company Logo / Bubble Icon URL</label>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="url" id="np_widget_logo" name="<?php echo esc_attr($n); ?>[widget_logo]" value="<?php echo esc_attr($o['widget_logo']); ?>" placeholder="https://your-store.com/logo.png">
                        <button type="button" id="np_pick_logo" class="np-btn" style="white-space:nowrap;">Choose Logo</button>
                    </div>
                    <p class="np-wc-hint">Shows as your floating chat bubble icon on the storefront.</p>
                </div>
                <div class="np-wc-field is-full">
                    <label class="np-lbl">Welcome Message</label>
                    <input type="text" name="<?php echo esc_attr($n); ?>[widget_welcome]" value="<?php echo esc_attr($o['widget_welcome']); ?>" placeholder="Hi! How can we help you today?">
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Widget Position</label>
                    <select name="<?php echo esc_attr($n); ?>[widget_position]">
                        <option value="bottom-right" <?php selected('bottom-right', $o['widget_position']); ?>>Bottom Right</option>
                        <option value="bottom-left" <?php selected('bottom-left', $o['widget_position']); ?>>Bottom Left</option>
                    </select>
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Action Button Label</label>
                    <input type="text" name="<?php echo esc_attr($n); ?>[widget_btn_label]" value="<?php echo esc_attr($o['widget_btn_label']); ?>" placeholder="Start chat">
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Appointment Booking in Widget</label>
                    <label class="np-wc-check">
                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[widget_booking_enabled]" value="1" <?php checked(1, $o['widget_booking_enabled']); ?>>
                        <span>Show "Book Appointment" button inside Chat Widget</span>
                    </label>
                </div>
                <div class="np-wc-field">
                    <label class="np-lbl">Appointment Button Label</label>
                    <input type="text" name="<?php echo esc_attr($n); ?>[widget_booking_label]" value="<?php echo esc_attr($o['widget_booking_label']); ?>" placeholder="Book Appointment">
                </div>
            </div>
            <div class="np-wc-footer">
                <button type="submit" class="np-btn np-btn-primary">Save &amp; Sync Widget Design</button>
            </div>
        </form>
        <?php
    }

    private static function render_bookings_tab(string $brand): void {
        $list = get_option('np_wc_recent_bookings', []);
        if (!is_array($list) || empty($list)) {
            echo '<p class="np-wc-hint">No appointments booked from the Chat Widget yet. When a visitor books an appointment, it will appear here and trigger a WooCommerce admin notification.</p>';
            echo '<a href="' . esc_url(NP_WC_Config::app_url() . '/appointments') . '" target="_blank" class="np-btn">Open Appointments in ' . esc_html($brand) . '</a>';
            return;
        }
        ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <p class="np-wc-hint" style="margin:0;">Recent appointments booked through your storefront Chat Widget.</p>
            <a href="<?php echo esc_url(NP_WC_Config::app_url() . '/appointments'); ?>" target="_blank" class="np-btn">Manage in <?php echo esc_html($brand); ?></a>
        </div>
        <table class="widefat striped" style="border-radius:8px;overflow:hidden;">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>WhatsApp / Phone</th>
                    <th>When</th>
                    <th>Note</th>
                    <th>ID</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($list as $b) : ?>
                    <tr>
                        <td><strong><?php echo esc_html($b['customer_name'] ?? '—'); ?></strong><?php if (!empty($b['customer_email'])) : ?><br><small><?php echo esc_html($b['customer_email']); ?></small><?php endif; ?></td>
                        <td><?php echo esc_html($b['customer_phone'] ?? '—'); ?></td>
                        <td><?php echo esc_html($b['when'] ?? '—'); ?></td>
                        <td><?php echo esc_html($b['note'] ?? '—'); ?></td>
                        <td>#<?php echo (int) ($b['appointment_id'] ?? 0); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    private static function render_account_tab(array $o, string $brand): void {
        if (empty($o['api_key'])) {
            echo '<p class="np-wc-hint">Authorize your store on the <strong>Connection &amp; Mode</strong> tab to auto-generate your REST API Key and view Plan &amp; Usage.</p>';
            return;
        }
        $me    = NP_WC_API::v1_get('/me');
        $usage = NP_WC_API::v1_get('/usage');
        if (empty($me['ok']) || empty($usage['ok'])) {
            echo '<div class="np-wc-notice is-err">Could not load plan/usage: ' . esc_html($me['error'] ?? $usage['error'] ?? 'Unknown error') . '</div>';
            return;
        }
        $m = $me['data'];
        $u = $usage['data'];
        ?>
        <div class="np-wc-stats">
            <div class="np-wc-stat">
                <span>Active Plan</span>
                <strong><?php echo esc_html($m['plan']['name'] ?? 'Starter'); ?></strong>
                <small><?php echo !empty($u['plan']['valid_until']) ? 'Valid until ' . esc_html($u['plan']['valid_until']) : 'Free Forever / No expiry'; ?></small>
            </div>
            <div class="np-wc-stat">
                <span>Monthly Messages</span>
                <strong><?php echo (int) ($u['messages']['used'] ?? 0); ?> / <?php echo !empty($u['messages']['unlimited']) ? '∞' : (int) ($u['messages']['limit'] ?? 0); ?></strong>
                <small><?php echo esc_html($u['period']['label'] ?? ''); ?></small>
            </div>
            <div class="np-wc-stat">
                <span>Wallet Credits</span>
                <strong><?php echo (int) ($u['credits'] ?? 0); ?></strong>
                <small>Workspace: <?php echo esc_html($m['workspace']['name'] ?? ''); ?></small>
            </div>
        </div>
        <a href="<?php echo esc_url(NP_WC_Config::app_url() . '/account?tab=wallet'); ?>" target="_blank" class="np-btn np-btn-primary">Open Wallet &amp; Plan in <?php echo esc_html($brand); ?></a>
        <?php
    }
}
