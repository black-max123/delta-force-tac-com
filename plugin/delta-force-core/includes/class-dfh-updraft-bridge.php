<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Cầu nối quản trị Sao lưu UpdraftPlus → Google Drive & Trang Bảo mật cho Delta Force TAC-COM (ngodinhvan.id.vn).
 *
 * Nguyên tắc:
 * - Đã loại bỏ hoàn toàn engine sao lưu/khôi phục tùy biến cũ khỏi delta-force-core để tránh trùng lặp, quá tải Shared Hosting và xung đột.
 * - Sử dụng plugin chính thức UpdraftPlus để sao lưu trực tiếp lên Google Drive:
 *     + Cơ sở dữ liệu: Hằng ngày (daily), giữ 7 bản gần nhất.
 *     + Theme, Plugin & Hình ảnh (uploads): Hằng tuần (weekly), giữ 7 bản gần nhất.
 *     + Không lưu bản sao lưu duy nhất trên hosting (tự xóa bản cục bộ sau khi đẩy thành công lên Google Drive).
 * - KHÔNG tự xóa các bản sao lưu cũ đang có trong wp-content/uploads/dfh-backups/ cho đến khi Admin xác nhận đã có bản sao lưu mới trên Google Drive và kiểm tra khôi phục thành công.
 * - KHÔNG xóa hay sửa dữ liệu website, tài khoản, đơn hàng hoặc cấu hình hiện tại.
 */
final class DFH_Updraft_Bridge
{
    public const LEGACY_CRON_DB = 'dfh_daily_db_backup_event';
    public const LEGACY_CRON_FILES = 'dfh_weekly_files_backup_event';
    public const OPTION_LEGACY_CLEANED = 'dfh_custom_backup_removed_v260';

    public static function init(): void
    {
        add_action('init', [self::class, 'maybe_clear_legacy_backup_crons'], 25);
        add_action('admin_init', [self::class, 'handle_admin_actions']);
    }

    /**
     * Hủy hoàn toàn lịch Cron của engine sao lưu tùy biến cũ (KHÔNG xóa tệp sao lưu cũ đang có).
     */
    public static function clear_legacy_backup_crons(): void
    {
        wp_clear_scheduled_hook(self::LEGACY_CRON_DB);
        wp_clear_scheduled_hook(self::LEGACY_CRON_FILES);
        delete_option('dfh_backup_cron_token');
        self::protect_legacy_backup_dir_if_exists();
    }

    public static function maybe_clear_legacy_backup_crons(): void
    {
        if (get_option(self::OPTION_LEGACY_CLEANED, '') === '1') {
            return;
        }
        self::clear_legacy_backup_crons();
        update_option(self::OPTION_LEGACY_CLEANED, '1', false);
    }

    /**
     * Nếu thư mục sao lưu cũ wp-content/uploads/dfh-backups/ đang tồn tại, giữ nguyên các tệp bên trong và đảm bảo vẫn khóa truy cập công khai bằng .htaccess.
     */
    private static function protect_legacy_backup_dir_if_exists(): void
    {
        $uploads = wp_upload_dir();
        $dir = trailingslashit((string) ($uploads['basedir'] ?? WP_CONTENT_DIR . '/uploads')) . 'dfh-backups';
        if (! is_dir($dir)) {
            return;
        }
        $ht = $dir . '/.htaccess';
        if (! file_exists($ht)) {
            @file_put_contents($ht, "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }
        $idx = $dir . '/index.php';
        if (! file_exists($idx)) {
            @file_put_contents($idx, "<?php\n// Silence is golden.\n");
        }
    }

    // =========================================================================
    // 1. KIỂM TRA TRẠNG THÁI UPDRAFTPLUS, GOOGLE DRIVE & XUNG ĐỘT PLUGIN
    // =========================================================================

    public static function is_updraftplus_active(): bool
    {
        if (class_exists('UpdraftPlus')) {
            return true;
        }
        if (! function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return function_exists('is_plugin_active') && is_plugin_active('updraftplus/updraftplus.php');
    }

    public static function is_updraftplus_installed(): bool
    {
        if (self::is_updraftplus_active()) {
            return true;
        }

        return is_file(WP_PLUGIN_DIR . '/updraftplus/updraftplus.php');
    }

    /**
     * Kiểm tra kết nối OAuth Google Drive trong cấu hình UpdraftPlus (tuyệt đối không xuất token ra giao diện).
     */
    public static function is_google_drive_connected(): bool
    {
        $gd = get_option('updraft_googledrive', []);
        if (! is_array($gd) || empty($gd)) {
            return false;
        }
        // UpdraftPlus 1.16+ lưu dạng ['settings' => ['instance_id' => ['token' => ...]]] hoặc trực tiếp ['token' => ...]
        if (! empty($gd['token']) || ! empty($gd['refresh_token'])) {
            return true;
        }
        if (! empty($gd['settings']) && is_array($gd['settings'])) {
            foreach ($gd['settings'] as $inst) {
                if (is_array($inst) && (! empty($inst['token']) || ! empty($inst['refresh_token']) || ! empty($inst['tmp_access_token']))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public static function get_updraft_status(): array
    {
        $active = self::is_updraftplus_active();
        $installed = self::is_updraftplus_installed();
        $dbInterval = (string) get_option('updraft_interval_database', '');
        $filesInterval = (string) get_option('updraft_interval', '');
        $retainDb = (int) get_option('updraft_retain_db', 0);
        $retainFiles = (int) get_option('updraft_retain', 0);
        $rawService = get_option('updraft_service', []);
        $services = is_array($rawService) ? $rawService : ($rawService !== '' ? [(string) $rawService] : []);
        $usesGdrive = in_array('googledrive', $services, true);
        $deleteLocal = (bool) get_option('updraft_delete_local', false);
        $gdConnected = self::is_google_drive_connected();

        $history = get_option('updraft_backup_history', []);
        if (! is_array($history)) {
            $history = [];
        }
        krsort($history);
        $latestTs = 0;
        $latestHasGdrive = false;
        $totalBackups = count($history);
        foreach ($history as $ts => $meta) {
            $t = (int) $ts;
            if ($t > $latestTs) {
                $latestTs = $t;
                $svcList = is_array($meta) && isset($meta['service']) ? (array) $meta['service'] : [];
                $latestHasGdrive = in_array('googledrive', $svcList, true);
            }
        }

        $isCompliant = $active
            && $dbInterval === 'daily'
            && $filesInterval === 'weekly'
            && $retainDb >= 7
            && $retainFiles >= 7
            && $usesGdrive
            && $deleteLocal
            && $gdConnected;

        return [
            'installed' => $installed,
            'active' => $active,
            'db_interval' => $dbInterval,
            'files_interval' => $filesInterval,
            'retain_db' => $retainDb,
            'retain_files' => $retainFiles,
            'uses_googledrive' => $usesGdrive,
            'delete_local' => $deleteLocal,
            'googledrive_connected' => $gdConnected,
            'total_backups' => $totalBackups,
            'latest_backup_ts' => $latestTs,
            'latest_on_googledrive' => $latestHasGdrive,
            'compliant' => $isCompliant,
        ];
    }

    public static function has_recent_backup(int $hours = 24): bool
    {
        $st = self::get_updraft_status();
        if ((int) $st['latest_backup_ts'] <= 0) {
            return false;
        }

        return (int) $st['latest_backup_ts'] >= (time() - ($hours * HOUR_IN_SECONDS));
    }

    public static function is_offsite_ready(): bool
    {
        $st = self::get_updraft_status();

        return ! empty($st['active']) && ! empty($st['uses_googledrive']) && ! empty($st['googledrive_connected']);
    }

    /**
     * Quét danh sách các plugin sao lưu khác có khả năng gây xung đột với UpdraftPlus (trùng Cron, nghẽn RAM/CPU Hosting TENTEN hoặc sao lưu lồng nhau).
     *
     * @return list<array{slug: string, name: string, active: bool}>
     */
    public static function detect_conflicting_backup_plugins(): array
    {
        if (! function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $all = function_exists('get_plugins') ? get_plugins() : [];
        $activeList = (array) get_option('active_plugins', []);

        $conflictSlugs = [
            'all-in-one-wp-migration' => 'All-in-One WP Migration',
            'duplicator' => 'Duplicator',
            'duplicator-pro' => 'Duplicator Pro',
            'backwpup' => 'BackWPup',
            'wpvivid-backuprestore' => 'WPvivid Backup Plugin',
            'backupwordpress' => 'BackUpWordPress',
            'jetpack-backup' => 'Jetpack VaultPress Backup',
            'vaultpress' => 'VaultPress',
            'xcloner-backup-and-restore' => 'XCloner Backup & Restore',
            'backuply' => 'Backuply',
            'boldgrid-backup' => 'Total Upkeep (BoldGrid Backup)',
            'blogvault-real-time-backup' => 'BlogVault Backup',
        ];

        $found = [];
        foreach ($all as $pluginFile => $data) {
            $dir = strtolower(explode('/', (string) $pluginFile)[0] ?? '');
            if (isset($conflictSlugs[$dir])) {
                $found[] = [
                    'slug' => (string) $pluginFile,
                    'name' => (string) ($data['Name'] ?? $conflictSlugs[$dir]),
                    'active' => in_array($pluginFile, $activeList, true),
                ];
            }
        }

        return $found;
    }

    /**
     * Liệt kê các tệp sao lưu cũ còn lưu trong wp-content/uploads/dfh-backups/ (chỉ đọc, TUYỆT ĐỐI không tự xóa).
     *
     * @return list<array{filename: string, size: int, modified: string}>
     */
    public static function list_legacy_local_backups(): array
    {
        $uploads = wp_upload_dir();
        $dir = trailingslashit((string) ($uploads['basedir'] ?? WP_CONTENT_DIR . '/uploads')) . 'dfh-backups';
        if (! is_dir($dir)) {
            return [];
        }
        $files = [];
        foreach ((array) @scandir($dir) as $fn) {
            $fn = (string) $fn;
            if ($fn === '' || $fn === '.' || $fn === '..' || in_array($fn, ['.htaccess', 'index.php', 'web.config'], true)) {
                continue;
            }
            $full = $dir . '/' . $fn;
            if (is_file($full)) {
                $files[] = [
                    'filename' => $fn,
                    'size' => (int) (@filesize($full) ?: 0),
                    'modified' => wp_date('d/m/Y H:i', (int) (@filemtime($full) ?: time())),
                ];
            }
        }

        return $files;
    }

    /**
     * Áp dụng cấu hình chuẩn cho UpdraftPlus (không ghi đè token Google Drive và không xóa dữ liệu/bản sao lưu cũ):
     * - Database: Hằng ngày (daily), giữ 7 bản gần nhất.
     * - Theme, Plugin & Hình ảnh (uploads): Hằng tuần (weekly), giữ 7 bản gần nhất.
     * - Kho lưu trữ từ xa: Google Drive (tự xóa bản cục bộ sau khi tải thành công lên Google Drive).
     *
     * @return array{ok: bool, message: string}
     */
    public static function apply_recommended_updraft_config(int $admin_id): array
    {
        if (! self::is_updraftplus_active()) {
            return [
                'ok' => false,
                'message' => 'Plugin UpdraftPlus chưa được cài đặt hoặc chưa kích hoạt. Vui lòng cài và kích hoạt UpdraftPlus trước.',
            ];
        }

        update_option('updraft_interval_database', 'daily');
        update_option('updraft_interval', 'weekly');
        update_option('updraft_retain_db', 7);
        update_option('updraft_retain', 7);
        update_option('updraft_service', ['googledrive']);
        update_option('updraft_delete_local', 1);
        update_option('updraft_include_plugins', 1);
        update_option('updraft_include_themes', 1);
        update_option('updraft_include_uploads', 1);
        update_option('updraft_include_others', 1);

        // Loại trừ thư mục dfh-backups cũ khi UpdraftPlus nén uploads để tránh phình dung lượng Google Drive (nhưng KHÔNG xóa tệp cũ trên ổ đĩa)
        $curExcl = trim((string) get_option('updraft_include_uploads_exclude', 'backup*,*backups*,backwpup*,wp-clone,snapshots'));
        if (! str_contains($curExcl, 'dfh-backups')) {
            $curExcl = $curExcl !== '' ? ($curExcl . ',dfh-backups') : 'dfh-backups';
            update_option('updraft_include_uploads_exclude', $curExcl);
        }

        // Yêu cầu UpdraftPlus đồng bộ lại lịch WP-Cron chuẩn của UpdraftPlus (nếu hàm sẵn sàng)
        global $updraftplus;
        if (is_object($updraftplus) && method_exists($updraftplus, 'reschedule')) {
            $updraftplus->reschedule(60);
        }
        if (is_object($updraftplus) && method_exists($updraftplus, 'reschedule_if_needed')) {
            $updraftplus->reschedule_if_needed();
        }

        self::clear_legacy_backup_crons();

        if ($admin_id > 0 && class_exists('DFH_DB')) {
            DFH_DB::audit($admin_id, 'admin.updraftplus.preset_applied', 'backup', null, 'Áp dụng cấu hình chuẩn UpdraftPlus: DB hằng ngày, Theme/Plugin/Ảnh hằng tuần, giữ 7 bản trên Google Drive');
        }

        return [
            'ok' => true,
            'message' => 'Đã áp dụng cấu hình chuẩn cho UpdraftPlus (Database hằng ngày, Theme/Plugin/Hình ảnh hằng tuần, giữ 7 bản trên Google Drive, tự xóa bản tạm trên hosting sau khi đẩy lên Drive). Hãy mở Cài đặt UpdraftPlus để hoàn tất bước đăng nhập xác thực Google Drive nếu chưa kết nối.',
        ];
    }

    // =========================================================================
    // 2. XỬ LÝ HÀNH ĐỘNG ADMIN (BẢO MẬT + CẤU HÌNH UPDRAFTPLUS)
    // =========================================================================

    public static function handle_admin_actions(): void
    {
        if (! current_user_can('manage_options') || empty($_POST['dfh_sec_backup_action'])) {
            return;
        }
        $action = sanitize_key((string) $_POST['dfh_sec_backup_action']);
        check_admin_referer('dfh_sec_backup_' . $action, '_dfh_sb_nonce');

        $uid = get_current_user_id();
        $baseUrl = admin_url('admin.php?page=dfh-security-backup');

        if ($action === 'save_security') {
            $res = DFH_Security::save_settings_from_admin($_POST, $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(add_query_arg('tab', 'security', $baseUrl));
            exit;
        }

        if ($action === 'unlock_login') {
            $lockId = sanitize_key((string) ($_POST['lock_id'] ?? ''));
            $ok = DFH_Security::unlock_by_id($lockId, $uid);
            set_transient('dfh_admin_notice_' . $uid, $ok ? 'Đã mở khóa đăng nhập thành công.' : 'Không tìm thấy bản ghi khóa cần mở.', 60);
            wp_safe_redirect(add_query_arg('tab', 'security', $baseUrl));
            exit;
        }

        if ($action === 'apply_updraft_preset') {
            $res = self::apply_recommended_updraft_config($uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 90);
            wp_safe_redirect(add_query_arg('tab', 'backup', $baseUrl));
            exit;
        }

        if ($action === 'save_mcp_settings' && class_exists('DFH_MCP_Server')) {
            $res = DFH_MCP_Server::save_settings_from_admin($_POST, $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 90);
            wp_safe_redirect(add_query_arg('tab', 'mcp', $baseUrl));
            exit;
        }

        if ($action === 'rotate_mcp_token' && class_exists('DFH_MCP_Server')) {
            DFH_MCP_Server::rotate_token($uid);
            set_transient('dfh_admin_notice_' . $uid, 'Đã tạo mã Bearer Token MCP mới. Hãy sao chép ngay trong khung màu xanh bên dưới (chỉ hiển thị 1 lần).', 90);
            wp_safe_redirect(add_query_arg('tab', 'mcp', $baseUrl));
            exit;
        }
    }

    // =========================================================================
    // 3. GIAO DIỆN QUẢN TRỊ: WP ADMIN -> DELTA FORCE HUB -> BẢO MẬT & SAO LƯU
    // =========================================================================

    public static function render_security_backup_page(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die('Bạn không có quyền truy cập trang Bảo mật & Sao lưu (403).');
        }
        $tab = sanitize_key((string) ($_GET['tab'] ?? 'security'));
        if (! in_array($tab, ['security', 'backup', 'mcp'], true)) {
            $tab = 'security';
        }
        $baseUrl = admin_url('admin.php?page=dfh-security-backup');
        $uid = get_current_user_id();

        echo '<div class="wrap">';
        echo '<h1>Delta Force Hub — Bảo Mật, Sao Lưu Google Drive &amp; MCP Server</h1>';
        $notice = get_transient('dfh_admin_notice_' . $uid);
        if ($notice) {
            delete_transient('dfh_admin_notice_' . $uid);
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html((string) $notice) . '</p></div>';
        }

        echo '<h2 class="nav-tab-wrapper" style="margin-bottom:14px;">';
        echo '<a href="' . esc_url(add_query_arg('tab', 'security', $baseUrl)) . '" class="nav-tab ' . ($tab === 'security' ? 'nav-tab-active' : '') . '">🛡 Bảo Mật, Đăng Nhập &amp; Cập Nhật</a>';
        echo '<a href="' . esc_url(add_query_arg('tab', 'backup', $baseUrl)) . '" class="nav-tab ' . ($tab === 'backup' ? 'nav-tab-active' : '') . '">☁ Sao Lưu &amp; Khôi Phục (UpdraftPlus → Google Drive)</a>';
        echo '<a href="' . esc_url(add_query_arg('tab', 'mcp', $baseUrl)) . '" class="nav-tab ' . ($tab === 'mcp' ? 'nav-tab-active' : '') . '">🔌 Kết Nối MCP Server</a>';
        echo '</h2>';

        if ($tab === 'security') {
            self::render_tab_security();
        } elseif ($tab === 'backup') {
            self::render_tab_updraft_backup();
        } elseif (class_exists('DFH_MCP_Server')) {
            DFH_MCP_Server::render_admin_mcp_tab();
        }
        echo '</div>';
    }

    private static function render_tab_security(): void
    {
        $audit = DFH_Security::get_security_audit_summary();
        $cfg = DFH_Security::get_settings();
        $locks = DFH_Security::get_active_locks();
        $hasTurnstileSecret = ! empty($cfg['turnstile_secret_key_enc']);

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin:12px 0;max-width:1100px;">';
        $cards = [
            ['Giới hạn đăng nhập', '✔ ' . $audit['lockout_rule'], '#15803d'],
            ['CAPTCHA đăng nhập', $audit['captcha_enabled'] ? ('✔ Bật (' . ($audit['captcha_provider'] === 'turnstile' ? 'Cloudflare Turnstile' : 'Math HMAC-SHA256') . ')') : '⚠ Đang tắt', $audit['captcha_enabled'] ? '#15803d' : '#b91c1c'],
            ['HTTPS & PHP', ($audit['is_ssl'] ? '✔ HTTPS' : '⚠ Chưa HTTPS') . ' · PHP ' . $audit['php_version'], $audit['is_ssl'] ? '#15803d' : '#d97706'],
            ['Bảo vệ WP Admin & XML-RPC', ($audit['xmlrpc_disabled'] && $audit['file_editor_blocked'] ? '✔ Đã khóa XML-RPC & File Editor' : '⚠ Chưa khóa đủ'), '#0284c7'],
            ['Cập nhật bản lớn', $audit['major_auto_updates_blocked'] ? '✔ Chặn tự cập nhật khi chưa sao lưu' : '⚠ Cho phép tự cập nhật', $audit['major_auto_updates_blocked'] ? '#15803d' : '#d97706'],
            ['Sao lưu Google Drive (UpdraftPlus)', $audit['offsite_backup_ready'] ? '✔ Đã kết nối Google Drive' : '⚠ Chưa hoàn tất Google Drive', $audit['offsite_backup_ready'] ? '#15803d' : '#d97706'],
        ];
        foreach ($cards as $c) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid ' . esc_attr($c[2]) . ';padding:12px;">'
                . '<div style="font-size:11px;color:#64748b;text-transform:uppercase;font-weight:600;">' . esc_html($c[0]) . '</div>'
                . '<div style="font-size:13px;font-weight:700;margin-top:4px;color:#0f172a;">' . esc_html($c[1]) . '</div>'
                . '</div>';
        }
        echo '</div>';

        if (! $audit['has_recent_backup_24h']) {
            echo '<div style="background:#fffbeb;border:1px solid #f59e0b;border-left:4px solid #d97706;padding:12px 14px;margin:12px 0;max-width:1100px;">';
            echo '<strong>⚠ Khuyến nghị trước khi cập nhật WordPress / Theme / Plugin:</strong> Chưa ghi nhận bản sao lưu UpdraftPlus trong 24 giờ gần nhất (WP chờ: <strong>' . (int) $audit['pending_core_updates'] . '</strong>, Plugin chờ: <strong>' . (int) $audit['pending_plugin_updates'] . '</strong>, Theme chờ: <strong>' . (int) $audit['pending_theme_updates'] . '</strong>). Hãy chạy sao lưu lên <strong>Google Drive</strong> trước khi nâng cấp bản lớn.';
            echo '</div>';
        }

        echo '<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin:14px 0;max-width:1100px;">';
        echo '<h2 style="margin-top:0;">Danh Sách IP / Tài Khoản Đang Bị Khóa 30 Phút (' . count($locks) . ')</h2>';
        if (empty($locks)) {
            echo '<p style="color:#15803d;margin:0;">Hiện không có IP hoặc tài khoản nào đang bị khóa do đăng nhập sai quá 5 lần.</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th>IP (Ẩn 1 phần)</th><th>Tài khoản thử</th><th>Số lần sai</th><th>Thời điểm khóa</th><th>Còn lại</th><th>Thao tác</th></tr></thead><tbody>';
            foreach ($locks as $lk) {
                $remMin = max(1, (int) ceil(((int) ($lk['locked_until'] ?? 0) - time()) / 60));
                echo '<tr>';
                echo '<td><code>' . esc_html((string) ($lk['ip_masked'] ?? '')) . '</code></td>';
                echo '<td>' . esc_html((string) ($lk['identifier'] ?? '—')) . '</td>';
                echo '<td><strong style="color:#b91c1c;">' . (int) ($lk['attempts'] ?? 5) . '</strong></td>';
                echo '<td>' . esc_html((string) ($lk['locked_at'] ?? '')) . '</td>';
                echo '<td>' . $remMin . ' phút</td>';
                echo '<td><form method="POST" style="margin:0;">';
                wp_nonce_field('dfh_sec_backup_unlock_login', '_dfh_sb_nonce');
                echo '<input type="hidden" name="dfh_sec_backup_action" value="unlock_login"><input type="hidden" name="lock_id" value="' . esc_attr((string) ($lk['id'] ?? '')) . '">';
                echo '<button type="submit" class="button button-small">Mở khóa ngay</button></form></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';

        echo '<form method="POST" style="background:#fff;border:1px solid #dcdcde;padding:20px;margin:14px 0;max-width:1100px;">';
        wp_nonce_field('dfh_sec_backup_save_security', '_dfh_sb_nonce');
        echo '<input type="hidden" name="dfh_sec_backup_action" value="save_security">';
        echo '<h2 style="margin-top:0;">Cấu Hình Chống Tấn Công Đăng Nhập, CAPTCHA &amp; Bảo Vệ WordPress</h2>';
        echo '<table class="form-table">';

        echo '<tr><th>Giới hạn đăng nhập sai</th><td>';
        echo 'Số lần sai tối đa: <input type="number" name="sec_max_login_attempts" min="3" max="5" value="' . (int) ($cfg['max_login_attempts'] ?? 5) . '" style="width:64px;"> lần · ';
        echo 'Thời gian khóa: <input type="number" name="sec_lockout_minutes" min="30" max="120" value="' . (int) ($cfg['lockout_minutes'] ?? 30) . '" style="width:74px;"> phút (tối thiểu 30 phút).';
        echo '<p class="description">Áp dụng đồng thời cho cả trang <code>/dang-nhap/</code> và <code>wp-login.php</code>.</p>';
        echo '</td></tr>';

        echo '<tr><th>CAPTCHA trang đăng nhập &amp; đăng ký</th><td>';
        echo '<label style="display:block;margin-bottom:8px;"><input type="checkbox" name="sec_captcha_enabled" value="1" ' . checked(! empty($cfg['captcha_enabled']), true, false) . '> <strong>Bật CAPTCHA bảo vệ đăng nhập (/dang-nhap/, wp-login.php) &amp; đăng ký (/dang-ky/)</strong></label>';
        echo 'Loại CAPTCHA: <select name="sec_captcha_provider">';
        echo '<option value="math_hmac" ' . selected((string) $cfg['captcha_provider'], 'math_hmac', false) . '>CAPTCHA Toán học ký số HMAC-SHA256 tích hợp sẵn (Dùng ngay, không cần key ngoài)</option>';
        echo '<option value="turnstile" ' . selected((string) $cfg['captcha_provider'], 'turnstile', false) . '>Cloudflare Turnstile (Khuyến nghị khi đã có Site Key &amp; Secret Key)</option>';
        echo '</select>';
        echo '<div style="margin-top:10px;padding:12px;background:#f8fafc;border:1px solid #e2e8f0;">';
        echo '<strong>Cấu hình Cloudflare Turnstile (tùy chọn):</strong><br>';
        echo '<label style="display:block;margin:6px 0 3px;font-size:12px;">Turnstile Site Key:</label>';
        echo '<input type="text" name="sec_turnstile_site_key" value="' . esc_attr((string) ($cfg['turnstile_site_key'] ?? '')) . '" class="regular-text" placeholder="0x4AAAAAAA...">';
        echo '<label style="display:block;margin:8px 0 3px;font-size:12px;">Turnstile Secret Key (mã hóa AES-256-CBC ở máy chủ): ' . ($hasTurnstileSecret ? '<span style="color:#15803d;">✔ Đã lưu</span>' : '') . '</label>';
        echo '<input type="password" autocomplete="new-password" name="sec_turnstile_secret_key" value="" class="regular-text" placeholder="' . esc_attr($hasTurnstileSecret ? '•••••••• (Để trống để giữ nguyên)' : 'Nhập Turnstile Secret Key...') . '">';
        if ($hasTurnstileSecret) {
            echo '<label style="display:block;margin-top:4px;font-size:12px;"><input type="checkbox" name="sec_clear_turnstile_secret" value="1"> Xóa Turnstile Secret Key đã lưu</label>';
        }
        echo '</div></td></tr>';

        echo '<tr><th>Bảo vệ WP Admin &amp; Core Hardening</th><td>';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sec_disable_xmlrpc" value="1" ' . checked(! empty($cfg['disable_xmlrpc']), true, false) . '> Tắt hoàn toàn <strong>XML-RPC</strong> (chặn brute-force &amp; DDoS pingback)</label>';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sec_block_user_enum" value="1" ' . checked(! empty($cfg['block_user_enum']), true, false) . '> Chặn dò tìm tên tài khoản qua REST <code>/wp/v2/users</code> và <code>?author=1</code></label>';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sec_block_file_editor" value="1" ' . checked(! empty($cfg['block_file_editor']), true, false) . '> Khóa trình sửa mã nguồn Theme/Plugin trực tiếp trong WP Admin</label>';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="sec_security_headers" value="1" ' . checked(! empty($cfg['security_headers']), true, false) . '> Gửi HTTP Security Headers (<code>X-Frame-Options</code>, <code>X-Content-Type-Options</code>, <code>Referrer-Policy</code>, <code>HSTS</code>)</label>';
        echo '<label style="display:block;"><input type="checkbox" name="sec_block_major_auto_updates" value="1" ' . checked(! empty($cfg['block_major_auto_updates']), true, false) . '> <strong>Chặn tự động cập nhật bản lớn</strong> WordPress, Theme và Plugin khi chưa sao lưu</label>';
        echo '</td></tr>';
        echo '</table>';
        echo '<p class="submit"><button type="submit" class="button button-primary button-large">Lưu Cấu Hình Bảo Mật</button></p>';
        echo '</form>';
    }

    private static function render_tab_updraft_backup(): void
    {
        $st = self::get_updraft_status();
        $conflicts = self::detect_conflicting_backup_plugins();
        $legacyFiles = self::list_legacy_local_backups();
        $installUpdraftUrl = admin_url('plugin-install.php?s=updraftplus&tab=search&type=term');
        $pluginsUrl = admin_url('plugins.php');
        $updraftSettingsUrl = admin_url('options-general.php?page=updraftplus&tab=settings');
        $updraftBackupsUrl = admin_url('options-general.php?page=updraftplus&tab=backups');

        // 1. Thẻ trạng thái UpdraftPlus -> Google Drive
        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin:12px 0;max-width:1100px;">';
        $cards = [
            ['Plugin UpdraftPlus', $st['active'] ? '✔ Đang hoạt động' : ($st['installed'] ? '⚠ Đã cài — Chưa kích hoạt' : '✗ Chưa cài đặt'), $st['active'] ? '#15803d' : '#b91c1c'],
            ['Kết nối Google Drive', $st['googledrive_connected'] ? '✔ Đã xác thực Google Drive' : '⏳ Cần đăng nhập Google Drive', $st['googledrive_connected'] ? '#15803d' : '#d97706'],
            ['Lịch Database / Tệp', 'DB: ' . ($st['db_interval'] ?: '—') . ' · Tệp: ' . ($st['files_interval'] ?: '—'), ($st['db_interval'] === 'daily' && $st['files_interval'] === 'weekly') ? '#15803d' : '#d97706'],
            ['Giữ lại trên Google Drive', 'DB: ' . (int) $st['retain_db'] . ' bản · Tệp: ' . (int) $st['retain_files'] . ' bản', ($st['retain_db'] >= 7 && $st['retain_files'] >= 7) ? '#15803d' : '#d97706'],
            ['Xung đột plugin sao lưu', empty($conflicts) ? '✔ Không phát hiện xung đột' : ('⚠ Phát hiện ' . count($conflicts) . ' plugin'), empty($conflicts) ? '#15803d' : '#b91c1c'],
        ];
        foreach ($cards as $c) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid ' . esc_attr($c[2]) . ';padding:12px;">'
                . '<div style="font-size:11px;color:#64748b;text-transform:uppercase;font-weight:600;">' . esc_html($c[0]) . '</div>'
                . '<div style="font-size:13px;font-weight:700;margin-top:4px;color:#0f172a;">' . esc_html($c[1]) . '</div>'
                . '</div>';
        }
        echo '</div>';

        // 2. Cảnh báo xung đột plugin sao lưu khác
        if (! empty($conflicts)) {
            echo '<div style="background:#fef2f2;border:1px solid #ef4444;border-left:4px solid #b91c1c;padding:14px;margin:12px 0;max-width:1100px;">';
            echo '<strong>⚠ PHÁT HIỆN PLUGIN SAO LƯU KHÁC CÓ THỂ GÂY XUNG ĐỘT VỚI UPDRAFTPLUS:</strong>';
            echo '<ul style="margin:8px 0 10px 18px;">';
            foreach ($conflicts as $cf) {
                echo '<li><strong>' . esc_html($cf['name']) . '</strong> (<code>' . esc_html($cf['slug']) . '</code>) — ' . ($cf['active'] ? '<span style="color:#b91c1c;font-weight:700;">ĐANG KÍCH HOẠT (Nên tắt để tránh trùng Cron/quá tải Hosting TENTEN)</span>' : 'Đã cài nhưng đang tắt') . '</li>';
            }
            echo '</ul>';
            echo '<a href="' . esc_url($pluginsUrl) . '" class="button">Mở danh sách Plugins để tắt plugin xung đột →</a>';
            echo '</div>';
        }

        // 3. Khối hành động nhanh (Cài UpdraftPlus / Áp dụng cấu hình chuẩn / Mở Google Drive & Khôi phục)
        echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #0284c7;padding:18px;margin:14px 0;max-width:1100px;">';
        echo '<h2 style="margin-top:0;">Thiết Lập Sao Lưu UpdraftPlus → Google Drive</h2>';
        echo '<p style="color:#334155;">Chức năng sao lưu tùy biến cũ trong <code>delta-force-core</code> đã được loại bỏ để website dùng duy nhất <strong>UpdraftPlus</strong> (nhẹ, ổn định trên Hosting TENTEN, sao lưu &amp; khôi phục trực tiếp từ Google Drive).</p>';

        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0;">';
        if (! $st['installed']) {
            echo '<a href="' . esc_url($installUpdraftUrl) . '" class="button button-primary button-large">1. Cài Đặt UpdraftPlus Miễn Phí (WordPress.org) →</a>';
        } elseif (! $st['active']) {
            echo '<a href="' . esc_url($pluginsUrl) . '" class="button button-primary button-large">1. Kích Hoạt UpdraftPlus Trong Plugins →</a>';
        } else {
            echo '<form method="POST" style="margin:0;">';
            wp_nonce_field('dfh_sec_backup_apply_updraft_preset', '_dfh_sb_nonce');
            echo '<input type="hidden" name="dfh_sec_backup_action" value="apply_updraft_preset">';
            echo '<button type="submit" class="button button-primary button-large">⚙ Áp Dụng Cấu Hình Chuẩn (DB hằng ngày · Tệp hằng tuần · Giữ 7 bản · Google Drive)</button></form>';

            echo '<a href="' . esc_url($updraftSettingsUrl) . '" class="button button-large">🔗 Kết Nối Google Drive Trong UpdraftPlus →</a>';
            echo '<a href="' . esc_url($updraftBackupsUrl) . '" class="button button-large">♻ Sao Lưu Ngay / Khôi Phục Từ Google Drive →</a>';
        }
        echo '</div>';

        // 4. Quy trình 5 bước hoàn tất kết nối Google Drive & kiểm tra khôi phục
        echo '<ol style="margin:14px 0 4px 20px;line-height:1.7;color:#1e293b;">';
        echo '<li>Cài đặt &amp; kích hoạt <strong>UpdraftPlus</strong> chính thức (và tắt các plugin sao lưu khác nếu có cảnh báo xung đột ở trên).</li>';
        echo '<li>Bấm nút <strong>⚙ Áp Dụng Cấu Hình Chuẩn</strong> ở trên để tự động thiết lập: <strong>Cơ sở dữ liệu hằng ngày</strong>, <strong>Theme/Plugin/Hình ảnh hằng tuần</strong>, <strong>giữ lại 7 bản gần nhất</strong>, <strong>chọn Google Drive</strong> và <strong>tự xóa bản tạm trên hosting sau khi tải xong lên Drive</strong>.</li>';
        echo '<li>Mở <strong>Settings → UpdraftPlus Backups → tab Settings</strong> → kéo xuống cuối trang bấm <strong>Save Changes</strong> → bấm <strong>Sign in with Google</strong> trong khung pop-up → cấp quyền cho UpdraftPlus → bấm <strong>Complete setup</strong>.</li>';
        echo '<li>Chuyển sang tab <strong>Backup / Restore</strong> → bấm <strong>Backup Now</strong> (đánh dấu đủ <em>Database</em>, <em>Files</em> và <em>Send this backup to remote storage</em>) → kiểm tra thư mục <code>UpdraftPlus</code> trên Google Drive đã có đầy đủ tệp <code>db</code>, <code>themes</code>, <code>plugins</code>, <code>uploads</code>.</li>';
        echo '<li><strong>Kiểm tra khôi phục:</strong> Trên môi trường thử nghiệm (staging), vào <strong>Existing Backups → Rescan remote storage</strong> → chọn bản sao lưu trên Google Drive → bấm <strong>Restore</strong> (chọn Database / Themes / Plugins / Uploads) để xác nhận khôi phục thành công.</li>';
        echo '</ol>';
        echo '</div>';

        // 5. Bảo toàn các bản sao lưu cũ (TUYỆT ĐỐI không tự xóa cho đến khi xác nhận trên Google Drive)
        if (! empty($legacyFiles)) {
            echo '<div style="background:#fffbeb;border:1px solid #f59e0b;border-left:4px solid #d97706;padding:16px;margin:14px 0;max-width:1100px;">';
            echo '<h3 style="margin-top:0;color:#92400e;">🛡 Các Bản Sao Lưu Cũ Đang Được Giữ Nguyên (' . count($legacyFiles) . ' tệp trong <code>uploads/dfh-backups/</code>)</h3>';
            echo '<p style="margin-top:0;">Hệ thống <strong>KHÔNG tự xóa</strong> các bản sao lưu hiện có này và vẫn khóa truy cập công khai bằng <code>.htaccess</code>. Chỉ xóa thủ công qua File Manager sau khi bạn đã xác nhận có bản sao lưu mới trên <strong>Google Drive</strong> và đã kiểm tra khả năng khôi phục thành công.</p>';
            echo '<ul style="margin:0 0 0 18px;font-family:monospace;font-size:12px;">';
            foreach (array_slice($legacyFiles, 0, 15) as $lf) {
                echo '<li>' . esc_html($lf['filename']) . ' — ' . esc_html(size_format($lf['size'])) . ' (' . esc_html($lf['modified']) . ')</li>';
            }
            echo '</ul></div>';
        }
    }
}
