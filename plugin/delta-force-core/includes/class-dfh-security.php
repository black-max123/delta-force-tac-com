<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Hệ thống Bảo mật Toàn diện cho Delta Force TAC-COM (ngodinhvan.id.vn):
 * - Giới hạn đăng nhập sai tối đa 5 lần, tự động khóa 30 phút (áp dụng cả /dang-nhap/ lẫn wp-login.php).
 * - CAPTCHA chống bot trên trang đăng nhập & đăng ký (tích hợp sẵn CAPTCHA toán học ký số HMAC-SHA256 dùng ngay + hỗ trợ nâng cấp Cloudflare Turnstile).
 * - Chặn Customer/Escort truy cập trái phép vào /wp-admin/, chặn XML-RPC, chặn liệt kê tài khoản REST /wp/v2/users & ?author=N, tắt chỉnh sửa mã nguồn trực tuyến, thêm HTTP Security Headers.
 * - Chính sách cập nhật an toàn: chặn tự động cập nhật bản lớn WordPress/Theme/Plugin khi chưa sao lưu.
 * - Bảo vệ toàn bộ API Key mã hóa AES-256-CBC ở máy chủ (không bao giờ lộ ra trình duyệt/log).
 */
final class DFH_Security
{
    public const OPTION_SETTINGS = 'dfh_security_settings';
    public const OPTION_LOCKS = 'dfh_security_active_locks';
    public const MAX_LOGIN_ATTEMPTS = 5;
    public const LOCKOUT_SECONDS = 1800; // 30 phút
    public const CAPTCHA_TTL_SECONDS = 300; // 5 phút

    public static function init(): void
    {
        // 1. Giới hạn đăng nhập sai 5 lần / khóa 30 phút & CAPTCHA cho wp-login.php
        add_filter('authenticate', [self::class, 'filter_authenticate_security'], 20, 3);
        add_action('wp_login_failed', [self::class, 'on_login_failed'], 10, 2);
        add_action('wp_login', [self::class, 'on_login_success'], 10, 2);
        add_action('login_form', [self::class, 'render_wp_login_captcha']);
        add_action('login_enqueue_scripts', [self::class, 'enqueue_turnstile_script_if_needed']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_frontend_turnstile_if_needed']);

        // 2. Bảo vệ trang quản trị & phân quyền vai trò (Admin / Escort / Customer)
        add_action('admin_init', [self::class, 'block_non_admin_wp_admin'], 1);
        add_filter('map_meta_cap', [self::class, 'block_online_file_editor'], 10, 2);

        // 3. Tăng cường bảo mật WordPress Core (XML-RPC, REST Users, Author enum, Version, Security Headers)
        add_filter('xmlrpc_enabled', [self::class, 'filter_xmlrpc_enabled']);
        add_filter('wp_headers', [self::class, 'filter_security_headers']);
        add_action('send_headers', [self::class, 'send_extra_security_headers']);
        add_filter('the_generator', '__return_empty_string');
        add_filter('rest_endpoints', [self::class, 'protect_rest_user_endpoints']);
        add_action('template_redirect', [self::class, 'block_author_enumeration'], 1);

        // 4. Chính sách cập nhật an toàn — KHÔNG tự động cập nhật bản lớn khi chưa sao lưu
        add_filter('allow_major_auto_core_updates', [self::class, 'filter_major_core_auto_update']);
        add_filter('auto_update_plugin', [self::class, 'filter_auto_update_plugin_theme'], 10, 2);
        add_filter('auto_update_theme', [self::class, 'filter_auto_update_plugin_theme'], 10, 2);
    }

    /**
     * @return array<string, mixed>
     */
    public static function default_settings(): array
    {
        return [
            'max_login_attempts' => self::MAX_LOGIN_ATTEMPTS,
            'lockout_minutes' => 30,
            'captcha_enabled' => true,
            'captcha_provider' => 'math_hmac', // 'math_hmac' hoặc 'turnstile'
            'turnstile_site_key' => '',
            'turnstile_secret_key_enc' => '',
            'disable_xmlrpc' => true,
            'block_user_enum' => true,
            'block_file_editor' => true,
            'security_headers' => true,
            'block_major_auto_updates' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function get_settings(): array
    {
        $saved = get_option(self::OPTION_SETTINGS, []);
        if (! is_array($saved)) {
            $saved = [];
        }

        return array_merge(self::default_settings(), $saved);
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, message: string}
     */
    public static function save_settings_from_admin(array $post, int $admin_id): array
    {
        $cur = self::get_settings();
        $provider = sanitize_key((string) ($post['sec_captcha_provider'] ?? 'math_hmac'));
        if (! in_array($provider, ['math_hmac', 'turnstile'], true)) {
            $provider = 'math_hmac';
        }
        $siteKey = trim(sanitize_text_field(wp_unslash((string) ($post['sec_turnstile_site_key'] ?? ''))));
        $secretEnc = (string) ($cur['turnstile_secret_key_enc'] ?? '');
        $newSecret = trim((string) wp_unslash((string) ($post['sec_turnstile_secret_key'] ?? '')));
        if ($newSecret !== '') {
            $secretEnc = DFH_TOTP::encrypt_secret($newSecret);
        } elseif (! empty($post['sec_clear_turnstile_secret'])) {
            $secretEnc = '';
        }

        // Mặc định luôn tuân thủ giới hạn tối đa 5 lần sai, khóa 30 phút (cho phép siết chặt hơn nhưng không vượt quá 5 lần hay dưới 30 phút)
        $maxAttempts = max(3, min(5, (int) ($post['sec_max_login_attempts'] ?? self::MAX_LOGIN_ATTEMPTS)));
        $lockoutMinutes = max(30, min(120, (int) ($post['sec_lockout_minutes'] ?? 30)));

        $updated = [
            'max_login_attempts' => $maxAttempts,
            'lockout_minutes' => $lockoutMinutes,
            'captcha_enabled' => ! empty($post['sec_captcha_enabled']),
            'captcha_provider' => $provider,
            'turnstile_site_key' => $siteKey,
            'turnstile_secret_key_enc' => $secretEnc,
            'disable_xmlrpc' => ! empty($post['sec_disable_xmlrpc']),
            'block_user_enum' => ! empty($post['sec_block_user_enum']),
            'block_file_editor' => ! empty($post['sec_block_file_editor']),
            'security_headers' => ! empty($post['sec_security_headers']),
            'block_major_auto_updates' => ! empty($post['sec_block_major_auto_updates']),
        ];

        update_option(self::OPTION_SETTINGS, $updated, false);
        if ($admin_id > 0 && class_exists('DFH_DB')) {
            DFH_DB::audit($admin_id, 'admin.security.settings_saved', 'security', null, 'Cập nhật cấu hình bảo mật (Giới hạn: ' . $maxAttempts . ' lần / ' . $lockoutMinutes . ' phút, CAPTCHA: ' . $provider . ')');
        }

        return ['ok' => true, 'message' => 'Đã lưu cấu hình bảo mật thành công.'];
    }

    // =========================================================================
    // 1. GIỚI HẠN ĐĂNG NHẬP SAI TỐI ĐA 5 LẦN — KHÓA 30 PHÚT
    // =========================================================================

    public static function get_client_ip(): string
    {
        $candidates = [
            (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''),
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
        ];
        foreach ($candidates as $raw) {
            $ip = trim(explode(',', $raw)[0] ?? '');
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return '0.0.0.0';
    }

    private static function ip_hash(string $ip): string
    {
        return substr(hash_hmac('sha256', 'ip:' . $ip, wp_salt('auth')), 0, 24);
    }

    private static function acct_hash(string $ip, string $identifier): string
    {
        $norm = strtolower(trim($identifier));

        return substr(hash_hmac('sha256', 'acct:' . $ip . '|' . $norm, wp_salt('auth')), 0, 24);
    }

    /**
     * Kiểm tra IP hoặc (IP + tên đăng nhập) có đang bị khóa hay không.
     *
     * @return array{locked: bool, remaining_seconds: int, attempts: int, max_attempts: int}
     */
    public static function get_lockout_status(string $identifier = '', ?string $ipOverride = null): array
    {
        $cfg = self::get_settings();
        $maxAttempts = max(3, min(5, (int) ($cfg['max_login_attempts'] ?? self::MAX_LOGIN_ATTEMPTS)));
        $ip = $ipOverride ?? self::get_client_ip();
        $ipKey = 'dfh_lfail_ip_' . self::ip_hash($ip);
        $ipState = get_transient($ipKey);

        $now = time();
        $maxRemaining = 0;
        $attempts = 0;

        if (is_array($ipState)) {
            $attempts = max($attempts, (int) ($ipState['attempts'] ?? 0));
            $lockedUntil = (int) ($ipState['locked_until'] ?? 0);
            if ($lockedUntil > $now) {
                $maxRemaining = max($maxRemaining, $lockedUntil - $now);
            }
        }

        if ($identifier !== '') {
            $acctKey = 'dfh_lfail_acct_' . self::acct_hash($ip, $identifier);
            $acctState = get_transient($acctKey);
            if (is_array($acctState)) {
                $attempts = max($attempts, (int) ($acctState['attempts'] ?? 0));
                $lockedUntil = (int) ($acctState['locked_until'] ?? 0);
                if ($lockedUntil > $now) {
                    $maxRemaining = max($maxRemaining, $lockedUntil - $now);
                }
            }
        }

        return [
            'locked' => $maxRemaining > 0,
            'remaining_seconds' => $maxRemaining,
            'attempts' => $attempts,
            'max_attempts' => $maxAttempts,
        ];
    }

    /**
     * Ghi nhận 1 lần đăng nhập sai; nếu đạt 5 lần thì khóa ngay 30 phút (1800 giây).
     *
     * @return array{locked: bool, attempts: int, max_attempts: int, lockout_seconds: int}
     */
    public static function record_failed_login(string $identifier = '', ?string $ipOverride = null): array
    {
        $cfg = self::get_settings();
        $maxAttempts = max(3, min(5, (int) ($cfg['max_login_attempts'] ?? self::MAX_LOGIN_ATTEMPTS)));
        $lockoutSec = max(self::LOCKOUT_SECONDS, (int) ($cfg['lockout_minutes'] ?? 30) * 60);
        $ip = $ipOverride ?? self::get_client_ip();
        $now = time();

        $keys = ['ip' => 'dfh_lfail_ip_' . self::ip_hash($ip)];
        if (trim($identifier) !== '') {
            $keys['acct'] = 'dfh_lfail_acct_' . self::acct_hash($ip, $identifier);
        }

        $highestAttempts = 0;
        $nowLocked = false;

        foreach ($keys as $tKey) {
            $state = get_transient($tKey);
            if (! is_array($state)) {
                $state = ['attempts' => 0, 'locked_until' => 0, 'first_at' => $now];
            }
            if ((int) ($state['locked_until'] ?? 0) > $now) {
                $nowLocked = true;
                $highestAttempts = max($highestAttempts, (int) $state['attempts']);
                continue;
            }
            $state['attempts'] = (int) ($state['attempts'] ?? 0) + 1;
            $state['last_at'] = $now;
            if ($state['attempts'] >= $maxAttempts) {
                $state['locked_until'] = $now + $lockoutSec;
                $nowLocked = true;
            }
            $highestAttempts = max($highestAttempts, (int) $state['attempts']);
            set_transient($tKey, $state, $lockoutSec + 300);
        }

        if ($nowLocked) {
            self::register_active_lock($ip, $identifier, $now + $lockoutSec, $highestAttempts);
            if (class_exists('DFH_DB')) {
                DFH_DB::audit(null, 'security.login_locked', 'auth', null, 'Khóa đăng nhập ' . (int) ($lockoutSec / 60) . ' phút do sai mật khẩu ' . $highestAttempts . ' lần (tài khoản: ' . sanitize_text_field($identifier ?: 'unknown') . ')');
            }
        }

        return [
            'locked' => $nowLocked,
            'attempts' => $highestAttempts,
            'max_attempts' => $maxAttempts,
            'lockout_seconds' => $lockoutSec,
        ];
    }

    public static function clear_failed_logins(string $identifier = '', ?string $ipOverride = null): void
    {
        $ip = $ipOverride ?? self::get_client_ip();
        delete_transient('dfh_lfail_ip_' . self::ip_hash($ip));
        if (trim($identifier) !== '') {
            delete_transient('dfh_lfail_acct_' . self::acct_hash($ip, $identifier));
        }
    }

    private static function register_active_lock(string $ip, string $identifier, int $lockedUntil, int $attempts): void
    {
        $locks = get_option(self::OPTION_LOCKS, []);
        if (! is_array($locks)) {
            $locks = [];
        }
        $now = time();
        foreach ($locks as $k => $row) {
            if (! is_array($row) || (int) ($row['locked_until'] ?? 0) <= $now) {
                unset($locks[$k]);
            }
        }
        $idKey = self::ip_hash($ip);
        $locks[$idKey] = [
            'id' => $idKey,
            'ip_masked' => self::mask_ip($ip),
            'ip_hash' => $idKey,
            'acct_hash' => $identifier !== '' ? self::acct_hash($ip, $identifier) : '',
            'identifier' => sanitize_text_field(mb_substr($identifier, 0, 60)),
            'attempts' => $attempts,
            'locked_at' => current_time('mysql'),
            'locked_until' => $lockedUntil,
        ];
        update_option(self::OPTION_LOCKS, array_slice($locks, -50, 50, true), false);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function get_active_locks(): array
    {
        $locks = get_option(self::OPTION_LOCKS, []);
        if (! is_array($locks)) {
            return [];
        }
        $now = time();
        $active = [];
        foreach ($locks as $row) {
            if (is_array($row) && (int) ($row['locked_until'] ?? 0) > $now) {
                $active[] = $row;
            }
        }

        return $active;
    }

    public static function unlock_by_id(string $lockId, int $admin_id): bool
    {
        $locks = get_option(self::OPTION_LOCKS, []);
        if (! is_array($locks) || empty($locks[$lockId])) {
            return false;
        }
        $row = $locks[$lockId];
        if (! empty($row['ip_hash'])) {
            delete_transient('dfh_lfail_ip_' . (string) $row['ip_hash']);
        }
        if (! empty($row['acct_hash'])) {
            delete_transient('dfh_lfail_acct_' . (string) $row['acct_hash']);
        }
        unset($locks[$lockId]);
        update_option(self::OPTION_LOCKS, $locks, false);
        if ($admin_id > 0 && class_exists('DFH_DB')) {
            DFH_DB::audit($admin_id, 'admin.security.unlock_login', 'security', null, 'Admin mở khóa đăng nhập thủ công (' . (string) ($row['ip_masked'] ?? $lockId) . ')');
        }

        return true;
    }

    private static function mask_ip(string $ip): string
    {
        if (str_contains($ip, '.')) {
            $parts = explode('.', $ip);
            if (count($parts) === 4) {
                return $parts[0] . '.' . $parts[1] . '.*.' . $parts[3];
            }
        }

        return substr($ip, 0, 10) . '***';
    }

    public static function format_lockout_message(int $remainingSeconds): string
    {
        $mins = max(1, (int) ceil($remainingSeconds / 60));

        return 'Bạn đã đăng nhập sai quá 5 lần. Tài khoản/IP tạm khóa để bảo vệ hệ thống — vui lòng thử lại sau khoảng ' . $mins . ' phút.';
    }

    /**
     * Hook `authenticate` của WordPress (chạy cho cả /dang-nhap/ và wp-login.php).
     *
     * @param  WP_User|WP_Error|null  $user
     * @return WP_User|WP_Error|null
     */
    public static function filter_authenticate_security($user, string $username, string $password)
    {
        if ($username === '' && $password === '') {
            return $user;
        }

        // 1. Kiểm tra khóa 30 phút trước khi xác thực mật khẩu
        $lock = self::get_lockout_status($username);
        if ($lock['locked']) {
            return new WP_Error('dfh_login_locked', self::format_lockout_message($lock['remaining_seconds']));
        }

        // 2. Xác thực CAPTCHA cho form wp-login.php (nếu không đi qua cổng /dang-nhap/ đã kiểm tra sẵn)
        $isCustomPortal = ! empty($_POST['dfh_auth_action']) && sanitize_key((string) $_POST['dfh_auth_action']) === 'login';
        $isWpLoginPost = ! $isCustomPortal && isset($_POST['wp-submit']);
        if ($isWpLoginPost) {
            $cap = self::verify_captcha_submission($_POST, 'wp_login');
            if (! $cap['ok']) {
                return new WP_Error('dfh_captcha_failed', $cap['message']);
            }
        }

        return $user;
    }

    public static function on_login_failed(string $username, $error = null): void
    {
        if ($error instanceof WP_Error && in_array($error->get_error_code(), ['dfh_login_locked', 'dfh_captcha_failed'], true)) {
            return;
        }
        self::record_failed_login($username);
    }

    public static function on_login_success(string $userLogin, WP_User $user): void
    {
        self::clear_failed_logins($userLogin);
        if ($user->user_email) {
            self::clear_failed_logins((string) $user->user_email);
        }
    }

    // =========================================================================
    // 2. HỆ THỐNG CAPTCHA (MATH HMAC-SHA256 TÍCH HỢP SẴN + CLOUDFLARE TURNSTILE)
    // =========================================================================

    public static function is_turnstile_ready(): bool
    {
        $cfg = self::get_settings();

        return ! empty($cfg['captcha_enabled'])
            && ($cfg['captcha_provider'] ?? 'math_hmac') === 'turnstile'
            && ! empty($cfg['turnstile_site_key'])
            && ! empty($cfg['turnstile_secret_key_enc']);
    }

    public static function enqueue_turnstile_script_if_needed(): void
    {
        if (self::is_turnstile_ready()) {
            wp_enqueue_script('dfh-cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', [], null, true);
        }
    }

    public static function enqueue_frontend_turnstile_if_needed(): void
    {
        if (! self::is_turnstile_ready() || is_user_logged_in()) {
            return;
        }
        global $post;
        if ($post instanceof WP_Post) {
            $c = (string) $post->post_content;
            if (str_contains($c, '[dfh_login') || str_contains($c, '[dfh_register') || in_array($post->post_name, ['dang-nhap', 'dang-ky'], true)) {
                wp_enqueue_script('dfh-cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', [], null, true);
            }
        }
    }

    /**
     * Sinh bài toán xác thực CAPTCHA ký số HMAC-SHA256 phía máy chủ (hết hạn 5 phút, chống replay).
     *
     * @return array{question: string, token: string}
     */
    public static function generate_math_captcha(string $context = 'login'): array
    {
        $a = random_int(3, 14);
        $b = random_int(1, 9);
        $useSub = random_int(0, 1) === 1 && $a > $b;
        $ans = $useSub ? ($a - $b) : ($a + $b);
        $op = $useSub ? '−' : '+';

        $payload = [
            'cid' => bin2hex(random_bytes(8)),
            'ctx' => sanitize_key($context),
            'exp' => time() + self::CAPTCHA_TTL_SECONDS,
            'ans_hash' => hash_hmac('sha256', (string) $ans . '|' . sanitize_key($context), wp_salt('auth')),
        ];
        $encoded = rtrim(strtr(base64_encode((string) wp_json_encode($payload)), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $encoded, wp_salt('auth'));

        return [
            'question' => sprintf('%d %s %d = ?', $a, $op, $b),
            'token' => $encoded . '.' . $sig,
        ];
    }

    /**
     * Hiển thị khối CAPTCHA trong form đăng nhập/đăng ký (giao diện Tactical Gaming).
     */
    public static function render_captcha_field(string $context = 'login'): string
    {
        $cfg = self::get_settings();
        if (empty($cfg['captcha_enabled'])) {
            return '';
        }

        if (self::is_turnstile_ready()) {
            $siteKey = (string) $cfg['turnstile_site_key'];

            return '<div class="dfh-captcha-box my-2">'
                . '<div class="cf-turnstile" data-sitekey="' . esc_attr($siteKey) . '" data-theme="dark"></div>'
                . '</div>';
        }

        $cap = self::generate_math_captcha($context);

        return '<div class="dfh-captcha-box p-3 border border-white/15 bg-black/25 space-y-1.5">'
            . '<label class="block font-label-sm uppercase text-primary">Xác Thực Chống Bot (CAPTCHA) *</label>'
            . '<div class="flex items-center gap-2">'
            . '<span class="px-3 py-2 bg-surface-container-highest border border-primary/40 font-mono font-bold text-primary select-none whitespace-nowrap">' . esc_html($cap['question']) . '</span>'
            . '<input type="number" name="dfh_captcha_answer" inputmode="numeric" required autocomplete="off" placeholder="Nhập kết quả..." class="w-full p-2 tactical-input">'
            . '</div>'
            . '<input type="hidden" name="dfh_captcha_token" value="' . esc_attr($cap['token']) . '">'
            . '</div>';
    }

    public static function render_wp_login_captcha(): void
    {
        $cfg = self::get_settings();
        if (empty($cfg['captcha_enabled'])) {
            return;
        }
        if (self::is_turnstile_ready()) {
            echo '<div style="margin:0 0 16px;"><div class="cf-turnstile" data-sitekey="' . esc_attr((string) $cfg['turnstile_site_key']) . '"></div></div>';

            return;
        }
        $cap = self::generate_math_captcha('wp_login');
        echo '<p style="margin-bottom:14px;">';
        echo '<label for="dfh_wp_captcha">Xác thực bảo mật (CAPTCHA): <strong style="color:#0f172a;background:#e2e8f0;padding:2px 8px;border-radius:3px;">' . esc_html($cap['question']) . '</strong></label>';
        echo '<input type="number" name="dfh_captcha_answer" id="dfh_wp_captcha" class="input" required autocomplete="off" placeholder="Nhập kết quả phép tính">';
        echo '<input type="hidden" name="dfh_captcha_token" value="' . esc_attr($cap['token']) . '">';
        echo '</p>';
    }

    /**
     * Xác minh CAPTCHA ở máy chủ (hỗ trợ cả Cloudflare Turnstile lẫn Math HMAC-SHA256).
     *
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, message: string}
     */
    public static function verify_captcha_submission(array $post, string $context = 'login'): array
    {
        $cfg = self::get_settings();
        if (empty($cfg['captcha_enabled'])) {
            return ['ok' => true, 'message' => ''];
        }

        if (self::is_turnstile_ready()) {
            $token = trim(sanitize_text_field((string) ($post['cf-turnstile-response'] ?? '')));
            if ($token === '') {
                return ['ok' => false, 'message' => 'Vui lòng hoàn thành xác thực bảo mật CAPTCHA (Cloudflare Turnstile).'];
            }
            $secret = DFH_TOTP::decrypt_secret((string) $cfg['turnstile_secret_key_enc']);
            $resp = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'timeout' => 12,
                'sslverify' => true,
                'body' => [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => self::get_client_ip(),
                ],
            ]);
            if (is_wp_error($resp)) {
                return ['ok' => false, 'message' => 'Không thể xác minh CAPTCHA máy chủ. Vui lòng thử lại.'];
            }
            $data = json_decode((string) wp_remote_retrieve_body($resp), true);
            if (is_array($data) && ! empty($data['success'])) {
                return ['ok' => true, 'message' => ''];
            }

            return ['ok' => false, 'message' => 'Xác thực CAPTCHA không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.'];
        }

        // Xác minh Math HMAC-SHA256 phía máy chủ
        $token = trim((string) ($post['dfh_captcha_token'] ?? ''));
        $answer = trim((string) ($post['dfh_captcha_answer'] ?? ''));
        if ($token === '' || $answer === '' || ! str_contains($token, '.')) {
            return ['ok' => false, 'message' => 'Vui lòng nhập kết quả xác thực bảo mật (CAPTCHA).'];
        }

        [$encoded, $sig] = explode('.', $token, 2);
        $expectedSig = hash_hmac('sha256', $encoded, wp_salt('auth'));
        if (! hash_equals($expectedSig, $sig)) {
            return ['ok' => false, 'message' => 'Mã xác thực CAPTCHA không hợp lệ. Vui lòng tải lại trang và thử lại.'];
        }

        $b64 = strtr($encoded, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $payload = json_decode((string) base64_decode($b64, true), true);
        if (! is_array($payload)) {
            return ['ok' => false, 'message' => 'Dữ liệu CAPTCHA không hợp lệ.'];
        }
        if ((int) ($payload['exp'] ?? 0) < time()) {
            return ['ok' => false, 'message' => 'Mã CAPTCHA đã hết hạn (quá 5 phút). Vui lòng tải lại trang và thử lại.'];
        }
        if ((string) ($payload['ctx'] ?? '') !== sanitize_key($context)) {
            return ['ok' => false, 'message' => 'Ngữ cảnh CAPTCHA không khớp.'];
        }

        $cid = sanitize_key((string) ($payload['cid'] ?? ''));
        if ($cid === '' || get_transient('dfh_cap_used_' . $cid)) {
            return ['ok' => false, 'message' => 'Mã CAPTCHA đã được sử dụng. Vui lòng nhập mã mới.'];
        }

        $ansHash = hash_hmac('sha256', $answer . '|' . sanitize_key($context), wp_salt('auth'));
        if (! hash_equals((string) ($payload['ans_hash'] ?? ''), $ansHash)) {
            return ['ok' => false, 'message' => 'Kết quả xác thực CAPTCHA chưa chính xác. Vui lòng kiểm tra lại.'];
        }

        set_transient('dfh_cap_used_' . $cid, '1', self::CAPTCHA_TTL_SECONDS + 60);

        return ['ok' => true, 'message' => ''];
    }

    // =========================================================================
    // 3. BẢO VỆ TRANG QUẢN TRỊ, PHÂN QUYỀN & WORDPRESS HARDENING
    // =========================================================================

    /**
     * Chặn Customer và Escort truy cập trái phép vào /wp-admin/ (chỉ cho phép Admin).
     */
    public static function block_non_admin_wp_admin(): void
    {
        if (! is_user_logged_in() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        $script = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
        if (in_array($script, ['admin-ajax.php', 'admin-post.php'], true)) {
            return;
        }
        if (current_user_can('manage_options') || current_user_can('dfh_manage_hub')) {
            return;
        }

        $user = wp_get_current_user();
        if (class_exists('DFH_DB')) {
            DFH_DB::audit((int) $user->ID, 'security.unauthorized_admin_access', 'security', (int) $user->ID, 'Chặn tài khoản không phải Admin truy cập /wp-admin/' . $script);
        }
        wp_safe_redirect(DFH_Roles_Auth::dashboard_url_for_user($user));
        exit;
    }

    /**
     * Vô hiệu hóa trình sửa mã nguồn Theme/Plugin trực tiếp trong WP Admin để giảm rủi ro nếu lộ phiên đăng nhập.
     *
     * @param  list<string>  $caps
     * @return list<string>
     */
    public static function block_online_file_editor(array $caps, string $cap): array
    {
        if (defined('DFH_ALLOW_FILE_EDIT') && DFH_ALLOW_FILE_EDIT === true) {
            return $caps;
        }
        $cfg = self::get_settings();
        if (! empty($cfg['block_file_editor']) && in_array($cap, ['edit_themes', 'edit_plugins', 'edit_files'], true)) {
            return ['do_not_allow'];
        }

        return $caps;
    }

    public static function filter_xmlrpc_enabled(bool $enabled): bool
    {
        $cfg = self::get_settings();

        return ! empty($cfg['disable_xmlrpc']) ? false : $enabled;
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    public static function filter_security_headers(array $headers): array
    {
        $cfg = self::get_settings();
        if (! empty($cfg['disable_xmlrpc'])) {
            unset($headers['X-Pingback']);
        }
        if (! empty($cfg['security_headers'])) {
            $headers['X-Frame-Options'] = 'SAMEORIGIN';
            $headers['X-Content-Type-Options'] = 'nosniff';
            $headers['Referrer-Policy'] = 'strict-origin-when-cross-origin';
            $headers['Permissions-Policy'] = 'camera=(), microphone=(), geolocation=()';
            if (is_ssl()) {
                $headers['Strict-Transport-Security'] = 'max-age=15552000; includeSubDomains';
            }
        }

        return $headers;
    }

    public static function send_extra_security_headers(): void
    {
        if (headers_sent()) {
            return;
        }
        $cfg = self::get_settings();
        if (! empty($cfg['security_headers'])) {
            header('X-Frame-Options: SAMEORIGIN');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        }
    }

    /**
     * Chặn người chưa đăng nhập (hoặc không phải Admin) dò danh sách username qua /wp-json/wp/v2/users.
     *
     * @param  array<string, mixed>  $endpoints
     * @return array<string, mixed>
     */
    public static function protect_rest_user_endpoints(array $endpoints): array
    {
        $cfg = self::get_settings();
        if (empty($cfg['block_user_enum']) || current_user_can('list_users')) {
            return $endpoints;
        }
        unset($endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)']);

        return $endpoints;
    }

    public static function block_author_enumeration(): void
    {
        $cfg = self::get_settings();
        if (empty($cfg['block_user_enum']) || is_admin() || current_user_can('list_users')) {
            return;
        }
        if (isset($_GET['author']) && is_numeric((string) $_GET['author'])) {
            wp_safe_redirect(home_url('/'), 301);
            exit;
        }
    }

    // =========================================================================
    // 4. CHÍNH SÁCH CẬP NHẬT AN TOÀN (KHÔNG TỰ ĐỘNG CẬP NHẬT BẢN LỚN KHI CHƯA SAO LƯU)
    // =========================================================================

    public static function filter_major_core_auto_update(bool $update): bool
    {
        $cfg = self::get_settings();

        return ! empty($cfg['block_major_auto_updates']) ? false : $update;
    }

    public static function filter_auto_update_plugin_theme($update, $item)
    {
        $cfg = self::get_settings();
        if (! empty($cfg['block_major_auto_updates'])) {
            return false;
        }

        return $update;
    }

    /**
     * Báo cáo trạng thái bảo mật & cập nhật WordPress/Theme/Plugin hiện tại cho trang Admin.
     *
     * @return array<string, mixed>
     */
    public static function get_security_audit_summary(): array
    {
        global $wp_version;
        $cfg = self::get_settings();
        $coreUpdates = get_site_transient('update_core');
        $pluginUpdates = get_site_transient('update_plugins');
        $themeUpdates = get_site_transient('update_themes');

        $pendingCore = 0;
        if (is_object($coreUpdates) && ! empty($coreUpdates->updates) && is_array($coreUpdates->updates)) {
            foreach ($coreUpdates->updates as $u) {
                if (is_object($u) && ($u->response ?? '') === 'upgrade') {
                    $pendingCore++;
                }
            }
        }
        $pendingPlugins = (is_object($pluginUpdates) && ! empty($pluginUpdates->response) && is_array($pluginUpdates->response))
            ? count($pluginUpdates->response)
            : 0;
        $pendingThemes = (is_object($themeUpdates) && ! empty($themeUpdates->response) && is_array($themeUpdates->response))
            ? count($themeUpdates->response)
            : 0;

        $uid = get_current_user_id();
        $hasRecentBackup = class_exists('DFH_Updraft_Bridge') ? DFH_Updraft_Bridge::has_recent_backup(24) : false;
        $offsiteReady = class_exists('DFH_Updraft_Bridge') ? DFH_Updraft_Bridge::is_offsite_ready() : false;

        return [
            'wp_version' => (string) ($wp_version ?? 'unknown'),
            'php_version' => PHP_VERSION,
            'is_ssl' => is_ssl(),
            'wp_debug' => defined('WP_DEBUG') && WP_DEBUG,
            'admin_2fa_enabled' => $uid > 0 && DFH_Roles_Auth::is_admin_2fa_enabled($uid),
            'xmlrpc_disabled' => ! empty($cfg['disable_xmlrpc']),
            'file_editor_blocked' => ! empty($cfg['block_file_editor']),
            'user_enum_blocked' => ! empty($cfg['block_user_enum']),
            'headers_enabled' => ! empty($cfg['security_headers']),
            'captcha_enabled' => ! empty($cfg['captcha_enabled']),
            'captcha_provider' => (string) ($cfg['captcha_provider'] ?? 'math_hmac'),
            'lockout_rule' => (int) ($cfg['max_login_attempts'] ?? 5) . ' lần sai / khóa ' . (int) ($cfg['lockout_minutes'] ?? 30) . ' phút',
            'major_auto_updates_blocked' => ! empty($cfg['block_major_auto_updates']),
            'pending_core_updates' => $pendingCore,
            'pending_plugin_updates' => $pendingPlugins,
            'pending_theme_updates' => $pendingThemes,
            'has_recent_backup_24h' => $hasRecentBackup,
            'offsite_backup_ready' => $offsiteReady,
        ];
    }
}
