<?php

if (! defined('ABSPATH')) {
    exit;
}

class DFH_Roles_Auth
{
    public static function init(): void
    {
        add_action('init', [self::class, 'handle_auth_post']);
        add_action('admin_init', [self::class, 'enforce_admin_2fa']);
        add_filter('login_redirect', [self::class, 'role_login_redirect'], 10, 3);
        add_filter('show_admin_bar', static fn (bool $show): bool => current_user_can('manage_options') ? $show : false);
    }

    public static function register_roles_and_caps(): void
    {
        add_role('dfh_customer', 'Khách Hàng (Delta Force)', [
            'read' => true,
            'dfh_book_service' => true,
        ]);

        add_role('dfh_escort', 'Hộ Tống (Delta Force)', [
            'read' => true,
            'dfh_execute_mission' => true,
            'dfh_manage_schedule' => true,
        ]);

        $admin = get_role('administrator');
        if ($admin) {
            foreach (['dfh_manage_hub', 'dfh_manage_orders', 'dfh_approve_payouts', 'dfh_manage_appearance'] as $cap) {
                $admin->add_cap($cap);
            }
        }
    }

    public static function get_user_dfh_role(?WP_User $user = null): string
    {
        $user = $user ?: wp_get_current_user();
        if (! $user || ! $user->exists()) {
            return 'guest';
        }
        if (user_can($user, 'manage_options') || user_can($user, 'dfh_manage_hub')) {
            return 'admin';
        }
        if (in_array('dfh_escort', (array) $user->roles, true)) {
            return 'escort';
        }

        return 'customer';
    }

    public static function dashboard_url_for_user(WP_User $user): string
    {
        $role = self::get_user_dfh_role($user);
        if ($role === 'admin') {
            return admin_url('admin.php?page=dfh-overview');
        }
        if ($role === 'escort') {
            return self::page_url('escort-dashboard');
        }

        return self::page_url('customer-dashboard');
    }

    public static function page_url(string $slug): string
    {
        $pages = get_option('dfh_page_ids', []);
        if (is_array($pages) && ! empty($pages[$slug])) {
            $url = get_permalink((int) $pages[$slug]);
            if ($url) {
                return $url;
            }
        }

        return home_url('/' . ltrim($slug, '/') . '/');
    }

    public static function role_login_redirect(string $redirect_to, string $requested, $user): string
    {
        if ($user instanceof WP_User) {
            return self::dashboard_url_for_user($user);
        }

        return $redirect_to;
    }

    public static function is_admin_2fa_enabled(int $user_id): bool
    {
        return (bool) get_user_meta($user_id, 'dfh_2fa_enabled', true);
    }

    public static function is_admin_2fa_verified(int $user_id): bool
    {
        if (! self::is_admin_2fa_enabled($user_id)) {
            return true;
        }
        $token = isset($_COOKIE['dfh_2fa_session']) ? sanitize_text_field((string) $_COOKIE['dfh_2fa_session']) : '';
        if ($token === '') {
            return false;
        }
        $expected = (string) get_transient('dfh_2fa_ok_' . $user_id);

        return $expected !== '' && hash_equals($expected, $token);
    }

    public static function mark_admin_2fa_verified(int $user_id): void
    {
        $token = bin2hex(random_bytes(24));
        set_transient('dfh_2fa_ok_' . $user_id, $token, 12 * HOUR_IN_SECONDS);
        setcookie('dfh_2fa_session', $token, [
            'expires' => time() + (12 * HOUR_IN_SECONDS),
            'path' => COOKIEPATH ?: '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['dfh_2fa_session'] = $token;
    }

    public static function enforce_admin_2fa(): void
    {
        if (! is_user_logged_in() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        $uid = get_current_user_id();
        if (! self::is_admin_2fa_enabled($uid) || self::is_admin_2fa_verified($uid)) {
            return;
        }
        $page = isset($_GET['page']) ? sanitize_key((string) $_GET['page']) : '';
        $action = isset($_GET['action']) ? sanitize_key((string) $_GET['action']) : '';
        if ($page === 'dfh-2fa' || $action === 'logout') {
            return;
        }
        wp_safe_redirect(admin_url('admin.php?page=dfh-2fa'));
        exit;
    }

    public static function handle_auth_post(): void
    {
        if (empty($_POST['dfh_auth_action'])) {
            return;
        }

        $action = sanitize_key((string) $_POST['dfh_auth_action']);
        if ($action === 'login' && isset($_POST['_dfh_nonce']) && wp_verify_nonce((string) $_POST['_dfh_nonce'], 'dfh_login')) {
            $rawIdentifier = trim(sanitize_text_field((string) ($_POST['identifier'] ?? '')));
            $identifier = $rawIdentifier;
            $password = is_string($_POST['password'] ?? null) ? wp_unslash($_POST['password']) : '';

            // 1. Kiểm tra khóa đăng nhập (tối đa 5 lần sai, khóa 30 phút)
            if (class_exists('DFH_Security')) {
                $lock = DFH_Security::get_lockout_status($rawIdentifier);
                if ($lock['locked']) {
                    wp_safe_redirect(add_query_arg('dfh_err', urlencode(DFH_Security::format_lockout_message($lock['remaining_seconds'])), self::page_url('dang-nhap')));
                    exit;
                }

                // 2. Xác thực CAPTCHA trước khi kiểm tra mật khẩu
                $cap = DFH_Security::verify_captcha_submission($_POST, 'login');
                if (! $cap['ok']) {
                    wp_safe_redirect(add_query_arg('dfh_err', urlencode($cap['message']), self::page_url('dang-nhap')));
                    exit;
                }
            }

            if (is_email($identifier)) {
                $byEmail = get_user_by('email', $identifier);
                if ($byEmail) {
                    $identifier = $byEmail->user_login;
                }
            }
            $user = wp_signon([
                'user_login' => $identifier,
                'user_password' => $password,
                'remember' => ! empty($_POST['remember']),
            ], is_ssl());

            if (is_wp_error($user)) {
                $errMsg = 'Sai tên đăng nhập hoặc mật khẩu.';
                if (class_exists('DFH_Security')) {
                    if ($user->get_error_code() === 'dfh_login_locked' || $user->get_error_code() === 'dfh_captcha_failed') {
                        $errMsg = $user->get_error_message();
                    } else {
                        $afterLock = DFH_Security::get_lockout_status($identifier);
                        if ($afterLock['locked']) {
                            $errMsg = DFH_Security::format_lockout_message($afterLock['remaining_seconds']);
                        } elseif ($afterLock['attempts'] > 0) {
                            $left = max(0, $afterLock['max_attempts'] - $afterLock['attempts']);
                            $errMsg = 'Sai tên đăng nhập hoặc mật khẩu. Còn ' . $left . ' lần thử trước khi tạm khóa 30 phút.';
                        }
                    }
                }
                wp_safe_redirect(add_query_arg('dfh_err', urlencode($errMsg), self::page_url('dang-nhap')));
                exit;
            }
            DFH_DB::audit($user->ID, 'auth.login', 'user', $user->ID, 'Đăng nhập cổng chung');
            wp_safe_redirect(self::dashboard_url_for_user($user));
            exit;
        }

        if ($action === 'register' && isset($_POST['_dfh_nonce']) && wp_verify_nonce((string) $_POST['_dfh_nonce'], 'dfh_register')) {
            if (class_exists('DFH_Security')) {
                $cap = DFH_Security::verify_captcha_submission($_POST, 'register');
                if (! $cap['ok']) {
                    wp_safe_redirect(add_query_arg('dfh_err', urlencode($cap['message']), self::page_url('dang-ky')));
                    exit;
                }
            }

            $username = sanitize_user((string) ($_POST['username'] ?? ''), true);
            $email = sanitize_email((string) ($_POST['email'] ?? ''));
            $name = sanitize_text_field((string) ($_POST['display_name'] ?? ''));
            $password = is_string($_POST['password'] ?? null) ? wp_unslash($_POST['password']) : '';

            $confirm = is_string($_POST['password_confirm'] ?? null) ? wp_unslash($_POST['password_confirm']) : '';
            if ($password !== $confirm || ($_POST['accept_terms'] ?? '') !== '1') {
                wp_safe_redirect(add_query_arg('dfh_err', urlencode('Mật khẩu xác nhận không khớp hoặc chưa đồng ý điều khoản.'), self::page_url('dang-ky')));
                exit;
            }

            if (strlen($username) < 3 || ! is_email($email) || strlen($password) < 8) {
                wp_safe_redirect(add_query_arg('dfh_err', urlencode('Vui lòng nhập đầy đủ thông tin (mật khẩu tối thiểu 8 ký tự).'), self::page_url('dang-ky')));
                exit;
            }
            if (username_exists($username) || email_exists($email)) {
                wp_safe_redirect(add_query_arg('dfh_err', urlencode('Tên đăng nhập hoặc email đã tồn tại.'), self::page_url('dang-ky')));
                exit;
            }

            // Luôn gán vai trò Khách hàng (chống leo thang quyền)
            $uid = wp_insert_user([
                'user_login' => $username,
                'user_email' => $email,
                'display_name' => $name ?: $username,
                'user_pass' => $password,
                'role' => 'dfh_customer',
            ]);
            if (is_wp_error($uid)) {
                wp_safe_redirect(add_query_arg('dfh_err', urlencode($uid->get_error_message()), self::page_url('dang-ky')));
                exit;
            }

            wp_set_current_user($uid);
            wp_set_auth_cookie($uid, true);
            DFH_DB::audit($uid, 'auth.register', 'user', $uid, 'Đăng ký tài khoản Khách hàng');
            wp_safe_redirect(self::page_url('customer-dashboard'));
            exit;
        }
    }
}
