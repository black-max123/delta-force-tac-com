<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Công cụ Đặt Lại Dữ Liệu Website An Toàn (WP Admin → Delta Force Hub → Cài đặt hệ thống → Đặt lại dữ liệu).
 *
 * Bảo vệ & Toàn vẹn dữ liệu:
 * - Bắt buộc quyền Quản trị viên (`manage_options`), WordPress Nonce, xác thực 2FA (nếu đang bật) và nhập chính xác chữ "RESET".
 * - Bắt buộc sao lưu SQL trước khi xóa vào `wp-content/uploads/dfh-backups/` (bảo vệ bằng `.htaccess` + `index.php`).
 * - Xử lý đúng thứ tự bảng con → bảng cha trong InnoDB Transaction (`START TRANSACTION` / `COMMIT` / `ROLLBACK`) và kiểm tra lỗi mọi truy vấn SQL.
 * - TUYỆT ĐỐI KHÔNG XÓA: tài khoản Admin, Theme/Plugin, cấu trúc Database, danh mục dịch vụ, gói & giá, vật phẩm & hình ảnh,
 *   cấu hình thanh toán, API Key AI, giao dịch thật (`is_sandbox = 0`), chứng từ tài chính cần lưu giữ và Nhật ký kiểm toán (`audit_logs`).
 * - KHÔNG bao giờ tự động chạy khi kích hoạt hoặc cập nhật Plugin.
 */
final class DFH_Reset
{
    /**
     * Danh sách 13 tùy chọn đặt lại dữ liệu chia 2 nhóm:
     * - group = 'test_data': Dữ liệu thử nghiệm (được chọn bởi nút "CHỌN TẤT CẢ DỮ LIỆU THỬ NGHIỆM").
     * - group = 'optional': Tùy chọn nâng cao (tài khoản khách hàng, tài khoản hộ tống, lịch làm việc hộ tống).
     *
     * @return array<string, array{label: string, description: string, group: string}>
     */
    public static function scopes(): array
    {
        return [
            'orders' => [
                'label' => 'Xóa toàn bộ đơn hàng thử nghiệm',
                'description' => 'Xóa đơn hàng thử nghiệm cùng tiến độ nhiệm vụ Safe Box 3×3, vật phẩm đơn thử nghiệm và minh chứng liên quan (bảo vệ 100% đơn có giao dịch thật).',
                'group' => 'test_data',
            ],
            'invoices_txns' => [
                'label' => 'Xóa hóa đơn và giao dịch thử nghiệm',
                'description' => 'Xóa hóa đơn thanh toán thử nghiệm (is_sandbox = 1), giao dịch con, hoàn tiền thử nghiệm, đối soát và nhật ký trạng thái thử nghiệm. Giữ nguyên giao dịch thật.',
                'group' => 'test_data',
            ],
            'schedules_holds' => [
                'label' => 'Xóa lịch đặt và lịch đang giữ',
                'description' => 'Xóa toàn bộ lịch đang giữ tạm thời, giải phóng khung giờ đang bị khóa từ đơn thử nghiệm và đặt lại số lượng giữ kho vật phẩm.',
                'group' => 'test_data',
            ],
            'escort_assignments' => [
                'label' => 'Xóa phân công hộ tống',
                'description' => 'Xóa bản ghi phân công hộ tống của các đơn hàng thử nghiệm (bảo vệ 100% phân công thuộc đơn giao dịch thật).',
                'group' => 'test_data',
            ],
            'earnings_balances' => [
                'label' => 'Reset thu nhập và hoa hồng thử nghiệm về 0đ',
                'description' => 'Xóa sổ thu nhập thử nghiệm và đặt lại ví khả dụng, ví chờ duyệt, số đơn hoàn thành thử nghiệm của hộ tống về 0đ.',
                'group' => 'test_data',
            ],
            'payouts' => [
                'label' => 'Xóa lịch sử rút tiền thử nghiệm',
                'description' => 'Xóa toàn bộ yêu cầu và lịch sử rút tiền thử nghiệm của hộ tống (giữ nguyên chứng từ giải ngân thật nếu có).',
                'group' => 'test_data',
            ],
            'notifications' => [
                'label' => 'Xóa thông báo',
                'description' => 'Xóa toàn bộ thông báo nội bộ đã gửi cho khách hàng, hộ tống và quản trị viên.',
                'group' => 'test_data',
            ],
            'chat_history' => [
                'label' => 'Xóa lịch sử trò chuyện',
                'description' => 'Xóa tin nhắn đơn hàng thử nghiệm và lịch sử trò chuyện Trợ lý AI (giữ nguyên kho FAQ và API Key AI).',
                'group' => 'test_data',
            ],
            'support_tickets' => [
                'label' => 'Xóa yêu cầu hỗ trợ thử nghiệm',
                'description' => 'Xóa yêu cầu hỗ trợ thử nghiệm, phản hồi và lịch sử chuyển nhân viên hỗ trợ (giữ nguyên yêu cầu gắn với đơn giao dịch thật).',
                'group' => 'test_data',
            ],
            'reviews' => [
                'label' => 'Xóa đánh giá thử nghiệm',
                'description' => 'Xóa đánh giá của các đơn thử nghiệm và cập nhật lại điểm đánh giá hộ tống theo dữ liệu thực tế còn lại.',
                'group' => 'test_data',
            ],
            'customer_accounts' => [
                'label' => 'Xóa tài khoản khách hàng (tùy chọn)',
                'description' => 'Xóa các tài khoản khách hàng thử nghiệm không gắn với giao dịch thật. Tuyệt đối KHÔNG xóa tài khoản Admin hoặc tài khoản Hộ tống.',
                'group' => 'optional',
            ],
            'escort_accounts' => [
                'label' => 'Xóa tài khoản hộ tống (tùy chọn)',
                'description' => 'Xóa hồ sơ và tài khoản hộ tống thử nghiệm chưa phát sinh giao dịch thật. Tuyệt đối KHÔNG xóa tài khoản Admin.',
                'group' => 'optional',
            ],
            'escort_schedules' => [
                'label' => 'Reset lịch làm việc hộ tống (tùy chọn)',
                'description' => 'Xóa khung giờ làm việc và ngày nghỉ đã đăng ký của hộ tống (giữ lại khung giờ đang phục vụ đơn giao dịch thật).',
                'group' => 'optional',
            ],
        ];
    }

    /**
     * Kiểm tra một bảng có tồn tại trong Database hay không.
     */
    private static function table_exists(string $tableName): bool
    {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tableName));

        return $found === $tableName;
    }

    /**
     * Thực thi câu lệnh SQL trong Transaction và ném ngoại lệ ngay nếu MySQL báo lỗi để đảm bảo ROLLBACK.
     */
    private static function exec_sql(string $sql): int
    {
        global $wpdb;
        $res = $wpdb->query($sql);
        if ($res === false) {
            throw new RuntimeException($wpdb->last_error !== '' ? $wpdb->last_error : 'Lỗi thực thi truy vấn SQL.');
        }

        return (int) $res;
    }

    /**
     * Lấy ID các đơn hàng có giao dịch tiền THẬT (`is_sandbox = 0`) để bảo vệ tuyệt đối.
     *
     * @return list<int>
     */
    public static function get_live_order_ids(): array
    {
        global $wpdb;
        $payTable = DFH_DB::table('payments');
        $ids = $wpdb->get_col(
            "SELECT DISTINCT order_id FROM {$payTable}
             WHERE is_sandbox = 0 AND status IN ('paid','partially_refunded','refunded','refund_pending','processing')"
        );

        return array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    }

    /**
     * Lấy mã đơn hàng (order_code) của các đơn giao dịch thật.
     *
     * @param  list<int>  $liveOrderIds
     * @return list<string>
     */
    private static function get_live_order_codes(array $liveOrderIds): array
    {
        if (empty($liveOrderIds)) {
            return [];
        }
        global $wpdb;
        $ordersTable = DFH_DB::table('orders');
        $in = implode(',', array_map('intval', $liveOrderIds));
        $codes = $wpdb->get_col("SELECT DISTINCT order_code FROM {$ordersTable} WHERE id IN ({$in})");

        return array_values(array_filter(array_map('strval', (array) $codes)));
    }

    /**
     * Danh sách User ID được bảo vệ tuyệt đối (Admin + tài khoản gắn với giao dịch thật).
     *
     * @param  list<int>  $liveOrderIds
     * @return list<int>
     */
    public static function get_protected_user_ids(array $liveOrderIds, int $admin_id = 0): array
    {
        global $wpdb;
        $protected = [];
        if ($admin_id > 0) {
            $protected[] = $admin_id;
        }

        // 1. Toàn bộ tài khoản Quản trị viên (Administrator hoặc có quyền manage_options / dfh_manage_hub)
        $admins = get_users(['role__in' => ['administrator'], 'fields' => 'ID']);
        foreach ((array) $admins as $aid) {
            $protected[] = (int) $aid;
        }
        foreach (get_users(['fields' => 'ID']) as $uidRaw) {
            $uid = (int) $uidRaw;
            if ($uid > 0 && (user_can($uid, 'manage_options') || user_can($uid, 'dfh_manage_hub'))) {
                $protected[] = $uid;
            }
        }

        // 2. Khách hàng & Hộ tống gắn với giao dịch thật / chứng từ tài chính thật
        $payTable = DFH_DB::table('payments');
        $liveCustomers = $wpdb->get_col("SELECT DISTINCT customer_id FROM {$payTable} WHERE is_sandbox = 0");
        foreach ((array) $liveCustomers as $cid) {
            $protected[] = (int) $cid;
        }

        if (! empty($liveOrderIds)) {
            $in = implode(',', array_map('intval', $liveOrderIds));
            $ordersTable = DFH_DB::table('orders');
            $oeTable = DFH_DB::table('order_escorts');
            $earnTable = DFH_DB::table('earnings');

            foreach ((array) $wpdb->get_col("SELECT DISTINCT customer_id FROM {$ordersTable} WHERE id IN ({$in})") as $cid) {
                $protected[] = (int) $cid;
            }
            foreach ((array) $wpdb->get_col("SELECT DISTINCT escort_id FROM {$oeTable} WHERE order_id IN ({$in})") as $eid) {
                $protected[] = (int) $eid;
            }
            foreach ((array) $wpdb->get_col("SELECT DISTINCT escort_id FROM {$earnTable} WHERE order_id IN ({$in})") as $eid) {
                $protected[] = (int) $eid;
            }
        }

        $payoutTable = DFH_DB::table('payouts');
        foreach ((array) $wpdb->get_col("SELECT DISTINCT escort_id FROM {$payoutTable} WHERE status = 'paid_live'") as $eid) {
            $protected[] = (int) $eid;
        }

        return array_values(array_unique(array_filter($protected)));
    }

    /**
     * Lấy danh sách User ID Khách hàng đủ điều kiện xóa (không phải Admin, không phải Hộ tống, không có giao dịch thật).
     *
     * @return list<int>
     */
    public static function get_deletable_customer_ids(int $admin_id = 0): array
    {
        global $wpdb;
        $liveOrderIds = self::get_live_order_ids();
        $protected = self::get_protected_user_ids($liveOrderIds, $admin_id);
        $profTable = DFH_DB::table('escort_profiles');
        $escortProfileUserIds = array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT user_id FROM {$profTable}"));

        $candidates = get_users([
            'role__in' => ['dfh_customer', 'subscriber'],
            'fields' => 'ID',
        ]);

        $result = [];
        foreach ((array) $candidates as $uidRaw) {
            $uid = (int) $uidRaw;
            if ($uid <= 0 || in_array($uid, $protected, true) || in_array($uid, $escortProfileUserIds, true)) {
                continue;
            }
            $u = get_userdata($uid);
            if (! $u) {
                continue;
            }
            $roles = (array) $u->roles;
            if (in_array('administrator', $roles, true) || in_array('dfh_escort', $roles, true) || user_can($u, 'manage_options')) {
                continue;
            }
            $result[] = $uid;
        }

        return array_values(array_unique($result));
    }

    /**
     * Lấy danh sách User ID Hộ tống đủ điều kiện xóa (không phải Admin, không gắn giao dịch thật).
     *
     * @return list<int>
     */
    public static function get_deletable_escort_ids(int $admin_id = 0): array
    {
        global $wpdb;
        $liveOrderIds = self::get_live_order_ids();
        $protected = self::get_protected_user_ids($liveOrderIds, $admin_id);
        $profTable = DFH_DB::table('escort_profiles');

        $roleUsers = array_map('intval', (array) get_users([
            'role__in' => ['dfh_escort'],
            'fields' => 'ID',
        ]));
        $profileUsers = array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT user_id FROM {$profTable}"));
        $candidates = array_values(array_unique(array_merge($roleUsers, $profileUsers)));

        $result = [];
        foreach ($candidates as $uid) {
            if ($uid <= 0 || in_array($uid, $protected, true)) {
                continue;
            }
            $u = get_userdata($uid);
            if ($u && (in_array('administrator', (array) $u->roles, true) || user_can($u, 'manage_options'))) {
                continue;
            }
            $result[] = $uid;
        }

        return $result;
    }

    /**
     * Lấy danh sách ID lịch làm việc (`escort_schedules`) đang phục vụ đơn giao dịch thật cần bảo vệ.
     *
     * @param  list<int>  $liveOrderIds
     * @return list<int>
     */
    private static function get_protected_schedule_ids(array $liveOrderIds): array
    {
        if (empty($liveOrderIds)) {
            return [];
        }
        global $wpdb;
        $schedTable = DFH_DB::table('escort_schedules');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $in = implode(',', array_map('intval', $liveOrderIds));

        $ids = $wpdb->get_col(
            "SELECT DISTINCT s.id
             FROM {$schedTable} s
             INNER JOIN {$oeTable} oe ON oe.escort_id = s.escort_id
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE o.id IN ({$in})
               AND o.service_status NOT IN ('completed','cancelled')
               AND o.work_date = s.work_date
               AND o.start_minute IS NOT NULL AND o.end_minute IS NOT NULL
               AND o.start_minute < s.end_minute AND o.end_minute > s.start_minute"
        );

        return array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    }

    /**
     * Đếm số lượng bản ghi dự kiến bị xóa/đặt lại cho từng tùy chọn trước khi Admin xác nhận.
     *
     * @return array<string, int>
     */
    public static function preview_counts(): array
    {
        global $wpdb;
        $adminId = get_current_user_id();
        $liveOrderIds = self::get_live_order_ids();
        $notLiveOrders = empty($liveOrderIds) ? '1=1' : ('id NOT IN (' . implode(',', $liveOrderIds) . ')');
        $notLiveByOrderId = empty($liveOrderIds) ? '1=1' : ('order_id NOT IN (' . implode(',', $liveOrderIds) . ')');
        $notLiveTickets = empty($liveOrderIds) ? '1=1' : ('(order_id IS NULL OR order_id NOT IN (' . implode(',', $liveOrderIds) . '))');

        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $payTable = DFH_DB::table('payments');
        $txnTable = DFH_DB::table('payment_transactions');
        $refTable = DFH_DB::table('refunds');
        $recTable = DFH_DB::table('reconciliations');
        $logTable = DFH_DB::table('payment_status_logs');
        $whTable = DFH_DB::table('payment_webhooks');
        $holdsTable = DFH_DB::table('booking_holds');
        $sbTable = DFH_DB::table('safebox_tasks');
        $riTable = DFH_DB::table('red_items');
        $evTable = DFH_DB::table('order_evidence');
        $earnTable = DFH_DB::table('earnings');
        $payoutTable = DFH_DB::table('payouts');
        $revTable = DFH_DB::table('reviews');
        $msgTable = DFH_DB::table('messages');
        $tktTable = DFH_DB::table('tickets');
        $tktRepTable = DFH_DB::table('ticket_replies');
        $notifTable = DFH_DB::table('notifications');
        $schedTable = DFH_DB::table('escort_schedules');
        $offTable = DFH_DB::table('escort_days_off');

        // Đếm lịch sử trò chuyện AI & yêu cầu chuyển nhân viên AI (nếu plugin AI đang cài)
        $aiChatCnt = 0;
        $aiConvTable = $wpdb->prefix . 'dfai_conversations';
        $aiMsgTable = $wpdb->prefix . 'dfai_messages';
        if (self::table_exists($aiMsgTable)) {
            $aiChatCnt += (int) $wpdb->get_var("SELECT COUNT(*) FROM {$aiMsgTable}");
        }
        if (self::table_exists($aiConvTable)) {
            $aiChatCnt += (int) $wpdb->get_var("SELECT COUNT(*) FROM {$aiConvTable}");
        }

        $aiHandoffCnt = 0;
        $aiHandoffTable = $wpdb->prefix . 'dfai_handoffs';
        if (self::table_exists($aiHandoffTable)) {
            $aiHandoffCnt = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$aiHandoffTable}");
        }

        $liveCodes = self::get_live_order_codes($liveOrderIds);
        $whCountSql = "SELECT COUNT(*) FROM {$whTable}";
        if (! empty($liveCodes)) {
            $placeholders = implode(',', array_fill(0, count($liveCodes), '%s'));
            $whCount = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$whTable} WHERE order_code IS NULL OR order_code = '' OR order_code NOT IN ({$placeholders})",
                ...$liveCodes
            ));
        } else {
            $whCount = (int) $wpdb->get_var($whCountSql);
        }

        $protectedSchedIds = self::get_protected_schedule_ids($liveOrderIds);
        $schedWhere = empty($protectedSchedIds) ? '1=1' : ('id NOT IN (' . implode(',', $protectedSchedIds) . ')');

        $tktIds = (array) $wpdb->get_col("SELECT id FROM {$tktTable} WHERE {$notLiveTickets}");
        $tktRepCnt = ! empty($tktIds)
            ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tktRepTable} WHERE ticket_id IN (" . implode(',', array_map('intval', $tktIds)) . ')')
            : 0;

        $bookedSlotOrdersCnt = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$ordersTable} WHERE work_date IS NOT NULL AND {$notLiveOrders}");

        return [
            'orders' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$ordersTable} WHERE {$notLiveOrders}")
                + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$sbTable} WHERE {$notLiveByOrderId}")
                + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$riTable} WHERE {$notLiveByOrderId}")
                + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$evTable} WHERE {$notLiveByOrderId}"),
            'invoices_txns' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payTable} WHERE is_sandbox = 1")
                + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$txnTable} WHERE is_sandbox = 1")
                + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$refTable} WHERE is_sandbox = 1")
                + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$recTable} WHERE {$notLiveByOrderId}")
                + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$logTable} WHERE {$notLiveByOrderId}")
                + $whCount,
            'schedules_holds' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$holdsTable}") + $bookedSlotOrdersCnt,
            'escort_assignments' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$oeTable} WHERE {$notLiveByOrderId}"),
            'earnings_balances' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$earnTable} WHERE {$notLiveByOrderId}"),
            'payouts' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payoutTable} WHERE status != 'paid_live'"),
            'notifications' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$notifTable}"),
            'chat_history' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$msgTable} WHERE {$notLiveByOrderId}") + $aiChatCnt,
            'support_tickets' => count($tktIds) + $tktRepCnt + $aiHandoffCnt,
            'reviews' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$revTable} WHERE {$notLiveByOrderId}"),
            'customer_accounts' => count(self::get_deletable_customer_ids($adminId)),
            'escort_accounts' => count(self::get_deletable_escort_ids($adminId)),
            'escort_schedules' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$schedTable} WHERE {$schedWhere}")
                + (int) $wpdb->get_var("SELECT COUNT(*) FROM {$offTable}"),
        ];
    }

    /**
     * Tạo bản sao lưu SQL đầy đủ các bảng `wp_dfh_*`, `wp_dfai_*` (nếu có) và các tài khoản WP sắp bị xóa (nếu có).
     *
     * @param  list<int>  $userIdsToBackup
     * @return array{ok: bool, path?: string, filename?: string, bytes?: int, message: string}
     */
    public static function create_sql_backup(array $userIdsToBackup = []): array
    {
        global $wpdb;
        $uploadDir = wp_upload_dir();
        if (! empty($uploadDir['error'])) {
            return ['ok' => false, 'message' => 'Không thể truy cập thư mục uploads để sao lưu cơ sở dữ liệu: ' . $uploadDir['error']];
        }
        $backupDir = trailingslashit($uploadDir['basedir']) . 'dfh-backups';
        if (! wp_mkdir_p($backupDir)) {
            return ['ok' => false, 'message' => 'Không thể tạo thư mục sao lưu dfh-backups.'];
        }
        $htaccess = $backupDir . '/.htaccess';
        if (! file_exists($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }
        $indexPhp = $backupDir . '/index.php';
        if (! file_exists($indexPhp)) {
            @file_put_contents($indexPhp, "<?php // Silence is golden.\n");
        }

        $filename = 'dfh-pre-reset-' . wp_date('Ymd-His') . '-' . strtolower(wp_generate_password(4, false, false)) . '.sql';
        $fullPath = $backupDir . '/' . $filename;

        $dfhTables = (array) $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'dfh_') . '%'));
        $dfaiTables = (array) $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'dfai_') . '%'));
        $tables = array_values(array_unique(array_merge($dfhTables, $dfaiTables)));

        $fh = @fopen($fullPath, 'wb');
        if (! $fh) {
            return ['ok' => false, 'message' => 'Không thể mở tệp sao lưu SQL để ghi dữ liệu.'];
        }
        fwrite($fh, "-- Delta Force TAC-COM Pre-Reset Database Backup\n-- Generated: " . current_time('mysql') . "\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        foreach ($tables as $tbl) {
            $createRow = $wpdb->get_row("SHOW CREATE TABLE `{$tbl}`", ARRAY_N);
            if (! empty($createRow[1])) {
                fwrite($fh, "-- Table: {$tbl}\n{$createRow[1]};\n");
            }
            $rows = $wpdb->get_results("SELECT * FROM `{$tbl}`", ARRAY_A);
            foreach ((array) $rows as $row) {
                $cols = '`' . implode('`,`', array_keys($row)) . '`';
                $vals = [];
                foreach ($row as $v) {
                    $vals[] = $v === null ? 'NULL' : ("'" . $wpdb->_real_escape((string) $v) . "'");
                }
                fwrite($fh, "INSERT INTO `{$tbl}` ({$cols}) VALUES (" . implode(',', $vals) . ");\n");
            }
            fwrite($fh, "\n");
        }

        // Sao lưu thêm các tài khoản WordPress sắp bị xóa (nếu Admin chọn tùy chọn xóa tài khoản)
        $cleanUserIds = array_values(array_unique(array_filter(array_map('intval', $userIdsToBackup))));
        if (! empty($cleanUserIds)) {
            $in = implode(',', $cleanUserIds);
            fwrite($fh, "-- Backup WordPress Users selected for removal\n");
            foreach ((array) $wpdb->get_results("SELECT * FROM `{$wpdb->users}` WHERE ID IN ({$in})", ARRAY_A) as $row) {
                $cols = '`' . implode('`,`', array_keys($row)) . '`';
                $vals = [];
                foreach ($row as $v) {
                    $vals[] = $v === null ? 'NULL' : ("'" . $wpdb->_real_escape((string) $v) . "'");
                }
                fwrite($fh, "INSERT INTO `{$wpdb->users}` ({$cols}) VALUES (" . implode(',', $vals) . ");\n");
            }
            foreach ((array) $wpdb->get_results("SELECT * FROM `{$wpdb->usermeta}` WHERE user_id IN ({$in})", ARRAY_A) as $row) {
                $cols = '`' . implode('`,`', array_keys($row)) . '`';
                $vals = [];
                foreach ($row as $v) {
                    $vals[] = $v === null ? 'NULL' : ("'" . $wpdb->_real_escape((string) $v) . "'");
                }
                fwrite($fh, "INSERT INTO `{$wpdb->usermeta}` ({$cols}) VALUES (" . implode(',', $vals) . ");\n");
            }
            fwrite($fh, "\n");
        }

        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);

        $bytes = file_exists($fullPath) ? (int) filesize($fullPath) : 0;
        if ($bytes <= 0) {
            return ['ok' => false, 'message' => 'Tệp sao lưu SQL trống — đã hủy thao tác đặt lại để bảo vệ dữ liệu.'];
        }

        return [
            'ok' => true,
            'path' => $fullPath,
            'filename' => $filename,
            'bytes' => $bytes,
            'message' => 'Đã tạo bản sao lưu SQL: ' . $filename . ' (' . round($bytes / 1024, 1) . ' KB).',
        ];
    }

    /**
     * Xóa các cache và transient liên quan sau khi đặt lại dữ liệu để đồng bộ mọi trang.
     */
    private static function flush_related_caches(): void
    {
        global $wpdb;
        delete_transient('dfh_revenue_stats_cache');

        // Xóa các transient cache dữ liệu của DFH (giữ nguyên transient thông báo & phiên 2FA đang hoạt động)
        $wpdb->query(
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_dfh_cache_%'
                OR option_name LIKE '_transient_timeout_dfh_cache_%'"
        );

        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
    }

    /**
     * Thực thi Đặt lại dữ liệu theo các tùy chọn Quản trị viên đã chọn (có 4 lớp bảo vệ & InnoDB Transaction).
     *
     * @param  list<string>  $selected_scopes
     * @return array{ok: bool, message: string, backup_file?: string, affected?: array<string, int>, total_deleted?: int}
     */
    public static function execute_reset(int $admin_id, array $selected_scopes, string $confirm_word, bool $backup_confirmed = true): array
    {
        // Lớp bảo vệ 1: Quyền Quản trị viên thực tế
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Chỉ Quản trị viên (Administrator) mới có quyền đặt lại dữ liệu (403).'];
        }

        // Lớp bảo vệ 2: Bắt buộc xác thực 2FA (nếu đang bật 2FA)
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return ['ok' => false, 'message' => 'Bắt buộc xác thực bảo mật 2FA trước khi thực hiện đặt lại dữ liệu (403).'];
        }

        // Lớp bảo vệ 3: Xác nhận nhập chính xác chữ RESET & xác nhận sao lưu & chọn ít nhất 1 mục
        if (trim($confirm_word) !== 'RESET') {
            return ['ok' => false, 'message' => 'Bạn phải nhập chính xác chữ RESET (viết hoa) để xác nhận thao tác.'];
        }
        if (! $backup_confirmed) {
            return ['ok' => false, 'message' => 'Bắt buộc xác nhận sao lưu cơ sở dữ liệu trước khi đặt lại.'];
        }

        $allScopes = self::scopes();
        $validScopes = array_keys($allScopes);
        $scopes = array_values(array_intersect($validScopes, array_map('sanitize_key', $selected_scopes)));
        if (empty($scopes)) {
            return ['ok' => false, 'message' => 'Vui lòng chọn ít nhất một hạng mục dữ liệu cần đặt lại.'];
        }

        $deletableCustomers = in_array('customer_accounts', $scopes, true) ? self::get_deletable_customer_ids($admin_id) : [];
        $deletableEscorts = in_array('escort_accounts', $scopes, true) ? self::get_deletable_escort_ids($admin_id) : [];

        // Lớp bảo vệ 4: Bắt buộc sao lưu SQL thành công trước khi xóa bất kỳ bản ghi nào
        $backup = self::create_sql_backup(array_merge($deletableCustomers, $deletableEscorts));
        if (! $backup['ok']) {
            return ['ok' => false, 'message' => 'Thao tác bị chặn vì sao lưu cơ sở dữ liệu thất bại: ' . $backup['message']];
        }

        global $wpdb;
        $liveOrderIds = self::get_live_order_ids();
        $liveOrderCodes = self::get_live_order_codes($liveOrderIds);
        $notLiveOrders = empty($liveOrderIds) ? '1=1' : ('id NOT IN (' . implode(',', $liveOrderIds) . ')');
        $notLiveByOrderId = empty($liveOrderIds) ? '1=1' : ('order_id NOT IN (' . implode(',', $liveOrderIds) . ')');
        $notLiveTickets = empty($liveOrderIds) ? '1=1' : ('(order_id IS NULL OR order_id NOT IN (' . implode(',', $liveOrderIds) . '))');

        $affected = [];
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $payTable = DFH_DB::table('payments');
        $txnTable = DFH_DB::table('payment_transactions');
        $whTable = DFH_DB::table('payment_webhooks');
        $logTable = DFH_DB::table('payment_status_logs');
        $refTable = DFH_DB::table('refunds');
        $recTable = DFH_DB::table('reconciliations');
        $holdsTable = DFH_DB::table('booking_holds');
        $sbTable = DFH_DB::table('safebox_tasks');
        $riTable = DFH_DB::table('red_items');
        $evTable = DFH_DB::table('order_evidence');
        $earnTable = DFH_DB::table('earnings');
        $payoutTable = DFH_DB::table('payouts');
        $profTable = DFH_DB::table('escort_profiles');
        $schedTable = DFH_DB::table('escort_schedules');
        $offTable = DFH_DB::table('escort_days_off');
        $revTable = DFH_DB::table('reviews');
        $msgTable = DFH_DB::table('messages');
        $tktTable = DFH_DB::table('tickets');
        $tktRepTable = DFH_DB::table('ticket_replies');
        $notifTable = DFH_DB::table('notifications');
        $couponTable = DFH_DB::table('coupons');
        $itemTable = DFH_DB::table('items');

        $aiConvTable = $wpdb->prefix . 'dfai_conversations';
        $aiMsgTable = $wpdb->prefix . 'dfai_messages';
        $aiHandoffTable = $wpdb->prefix . 'dfai_handoffs';

        $protectedSchedIds = self::get_protected_schedule_ids($liveOrderIds);

        // Thực thi xóa đúng thứ tự bảng con → bảng cha trong InnoDB Transaction
        $wpdb->query('START TRANSACTION');
        try {
            $delOrders = in_array('orders', $scopes, true);
            $delInvoices = in_array('invoices_txns', $scopes, true);
            $delHolds = in_array('schedules_holds', $scopes, true);
            $delAssign = in_array('escort_assignments', $scopes, true);
            $delEarnings = in_array('earnings_balances', $scopes, true);
            $delPayouts = in_array('payouts', $scopes, true);
            $delNotifs = in_array('notifications', $scopes, true);
            $delChat = in_array('chat_history', $scopes, true);
            $delTickets = in_array('support_tickets', $scopes, true);
            $delReviews = in_array('reviews', $scopes, true);
            $delEscSched = in_array('escort_schedules', $scopes, true);

            // 1. Dữ liệu con phụ thuộc đơn hàng thử nghiệm (safebox_tasks, red_items, order_evidence)
            $orderChildDeleted = 0;
            if ($delOrders) {
                $orderChildDeleted += self::exec_sql("DELETE FROM {$sbTable} WHERE {$notLiveByOrderId}");
                $orderChildDeleted += self::exec_sql("DELETE FROM {$riTable} WHERE {$notLiveByOrderId}");
                $orderChildDeleted += self::exec_sql("DELETE FROM {$evTable} WHERE {$notLiveByOrderId}");
            }

            // 2. Lịch sử trò chuyện (tin nhắn đơn thử nghiệm + lịch sử chat AI; không xóa FAQ/API Key AI)
            if ($delChat || $delOrders) {
                $chatCnt = self::exec_sql("DELETE FROM {$msgTable} WHERE {$notLiveByOrderId}");
                if ($delChat) {
                    if (self::table_exists($aiMsgTable)) {
                        $chatCnt += self::exec_sql("DELETE FROM {$aiMsgTable}");
                    }
                    if (self::table_exists($aiConvTable)) {
                        $chatCnt += self::exec_sql("DELETE FROM {$aiConvTable}");
                    }
                    $affected['chat_history'] = $chatCnt;
                }
            }

            // 3. Đánh giá thử nghiệm + đồng bộ lại điểm đánh giá hộ tống
            if ($delReviews || $delOrders) {
                $revCnt = self::exec_sql("DELETE FROM {$revTable} WHERE {$notLiveByOrderId}");
                self::exec_sql("UPDATE {$profTable} SET rating_count = 0, rating_avg = 5.00");
                if (! empty($liveOrderIds)) {
                    self::exec_sql(
                        "UPDATE {$profTable} p
                         SET rating_count = COALESCE((SELECT COUNT(*) FROM {$revTable} r WHERE r.escort_id = p.user_id AND r.is_public = 1), 0),
                             rating_avg = COALESCE((SELECT AVG(rating) FROM {$revTable} r WHERE r.escort_id = p.user_id AND r.is_public = 1), 5.00)"
                    );
                }
                if ($delReviews) {
                    $affected['reviews'] = $revCnt;
                }
            }

            // 4. Yêu cầu hỗ trợ thử nghiệm (con: ticket_replies -> cha: tickets + ai handoffs)
            if ($delTickets) {
                $tktIds = array_values(array_filter(array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$tktTable} WHERE {$notLiveTickets}"))));
                $tCnt = 0;
                if (! empty($tktIds)) {
                    $inTkt = implode(',', $tktIds);
                    $tCnt += self::exec_sql("DELETE FROM {$tktRepTable} WHERE ticket_id IN ({$inTkt})");
                    $tCnt += self::exec_sql("DELETE FROM {$tktTable} WHERE id IN ({$inTkt})");
                    if (self::table_exists($aiHandoffTable)) {
                        $tCnt += self::exec_sql("DELETE FROM {$aiHandoffTable} WHERE ticket_id IS NULL OR ticket_id IN ({$inTkt})");
                    }
                } elseif (self::table_exists($aiHandoffTable)) {
                    $tCnt += self::exec_sql("DELETE FROM {$aiHandoffTable} WHERE ticket_id IS NULL");
                }
                $affected['support_tickets'] = $tCnt;
            }

            // 5. Thông báo nội bộ
            if ($delNotifs) {
                $affected['notifications'] = self::exec_sql("DELETE FROM {$notifTable}");
            }

            // 6. Thu nhập & hoa hồng thử nghiệm (cũng dọn khi xóa đơn hoặc xóa phân công để không sinh bản ghi mồ côi)
            if ($delEarnings || $delOrders || $delAssign) {
                $earnDel = self::exec_sql("DELETE FROM {$earnTable} WHERE {$notLiveByOrderId}");
                self::exec_sql("UPDATE {$profTable} SET wallet_balance_vnd = 0, wallet_pending_vnd = 0, completed_missions = 0, last_assigned_at = NULL");
                if (! empty($liveOrderIds)) {
                    self::exec_sql(
                        "UPDATE {$profTable} p
                         SET wallet_balance_vnd = COALESCE((SELECT SUM(net_earning_vnd) FROM {$earnTable} e WHERE e.escort_id = p.user_id AND e.status = 'available'), 0),
                             wallet_pending_vnd = COALESCE((SELECT SUM(net_earning_vnd) FROM {$earnTable} e WHERE e.escort_id = p.user_id AND e.status = 'pending'), 0),
                             completed_missions = COALESCE((SELECT COUNT(DISTINCT oe.order_id) FROM {$oeTable} oe INNER JOIN {$ordersTable} o ON o.id = oe.order_id WHERE oe.escort_id = p.user_id AND o.service_status = 'completed' AND o.id IN (" . implode(',', $liveOrderIds) . ')), 0)'
                    );
                }
                if ($delEarnings) {
                    $affected['earnings_balances'] = $earnDel;
                }
            }

            // 7. Lịch sử rút tiền thử nghiệm
            if ($delPayouts) {
                $affected['payouts'] = self::exec_sql("DELETE FROM {$payoutTable} WHERE status != 'paid_live'");
            }

            // 8. Lịch đặt & lịch đang giữ (booking_holds + giải phóng khung giờ đơn thử nghiệm + reserved_qty)
            if ($delHolds || $delOrders) {
                $hCnt = self::exec_sql("DELETE FROM {$holdsTable}");
                self::exec_sql("UPDATE {$itemTable} SET reserved_qty = 0");
                if ($delHolds && ! $delOrders) {
                    // Nếu giữ lại đơn thử nghiệm nhưng xóa lịch đặt -> giải phóng khung giờ đã khóa trên bảng orders
                    $hCnt += self::exec_sql("UPDATE {$ordersTable} SET work_date = NULL, start_minute = NULL, end_minute = NULL, hold_expires_at = NULL WHERE work_date IS NOT NULL AND {$notLiveOrders}");
                }
                if ($delHolds) {
                    $affected['schedules_holds'] = $hCnt;
                }
            }

            // 9. Phân công hộ tống (order_escorts thuộc đơn thử nghiệm)
            if ($delAssign || $delOrders) {
                $oeCnt = self::exec_sql("DELETE FROM {$oeTable} WHERE {$notLiveByOrderId}");
                if ($delAssign && ! $delOrders) {
                    // Đồng bộ trạng thái đơn thử nghiệm đã thanh toán về chờ phân công để tránh dữ liệu mồ côi
                    self::exec_sql("UPDATE {$ordersTable} SET service_status = 'awaiting_assignment' WHERE payment_status = 'paid' AND service_status IN ('assigned','in_progress','paused') AND {$notLiveOrders}");
                }
                if ($delAssign) {
                    $affected['escort_assignments'] = $oeCnt;
                }
            }

            // 10. Hóa đơn & giao dịch thử nghiệm (bảo vệ 100% is_sandbox = 0 và chứng từ tài chính thật)
            if ($delInvoices || $delOrders) {
                $invCnt = 0;
                $invCnt += self::exec_sql("DELETE FROM {$refTable} WHERE is_sandbox = 1");
                $invCnt += self::exec_sql("DELETE FROM {$txnTable} WHERE is_sandbox = 1");
                $invCnt += self::exec_sql("DELETE FROM {$recTable} WHERE {$notLiveByOrderId}");
                $invCnt += self::exec_sql("DELETE FROM {$logTable} WHERE {$notLiveByOrderId}");
                if (! empty($liveOrderCodes)) {
                    $placeholders = implode(',', array_fill(0, count($liveOrderCodes), '%s'));
                    $whSql = $wpdb->prepare(
                        "DELETE FROM {$whTable} WHERE order_code IS NULL OR order_code = '' OR order_code NOT IN ({$placeholders})",
                        ...$liveOrderCodes
                    );
                    $invCnt += self::exec_sql((string) $whSql);
                } else {
                    $invCnt += self::exec_sql("DELETE FROM {$whTable}");
                }
                $invCnt += self::exec_sql("DELETE FROM {$payTable} WHERE is_sandbox = 1");
                if ($delInvoices && ! $delOrders) {
                    self::exec_sql("UPDATE {$ordersTable} SET payment_status = 'unpaid', service_status = 'pending_payment' WHERE {$notLiveOrders}");
                }
                if ($delInvoices) {
                    $affected['invoices_txns'] = $invCnt;
                }
            }

            // 11. Xóa bảng cha đơn hàng thử nghiệm (orders) & đặt lại lượt dùng mã giảm giá thử nghiệm
            if ($delOrders) {
                $ordDel = self::exec_sql("DELETE FROM {$ordersTable} WHERE {$notLiveOrders}");
                self::exec_sql("UPDATE {$couponTable} SET used_count = 0");
                $affected['orders'] = $ordDel + $orderChildDeleted;
            }

            // 12. Reset lịch làm việc hộ tống (bảo vệ khung giờ đang có đơn giao dịch thật)
            if ($delEscSched) {
                $schedWhere = empty($protectedSchedIds) ? '1=1' : ('id NOT IN (' . implode(',', $protectedSchedIds) . ')');
                $sCnt = self::exec_sql("DELETE FROM {$schedTable} WHERE {$schedWhere}");
                $sCnt += self::exec_sql("DELETE FROM {$offTable}");
                $affected['escort_schedules'] = $sCnt;
            }

            // 13. Dọn dữ liệu con của tài khoản hộ tống / khách hàng sắp xóa (trong cùng Transaction)
            if (! empty($deletableEscorts)) {
                $inEsc = implode(',', array_map('intval', $deletableEscorts));
                self::exec_sql("DELETE FROM {$offTable} WHERE escort_id IN ({$inEsc})");
                self::exec_sql("DELETE FROM {$schedTable} WHERE escort_id IN ({$inEsc})");
                self::exec_sql("DELETE FROM {$oeTable} WHERE escort_id IN ({$inEsc}) AND {$notLiveByOrderId}");
                self::exec_sql("DELETE FROM {$earnTable} WHERE escort_id IN ({$inEsc}) AND {$notLiveByOrderId}");
                self::exec_sql("DELETE FROM {$payoutTable} WHERE escort_id IN ({$inEsc}) AND status != 'paid_live'");
                self::exec_sql("DELETE FROM {$revTable} WHERE escort_id IN ({$inEsc}) AND {$notLiveByOrderId}");
                self::exec_sql("DELETE FROM {$notifTable} WHERE user_id IN ({$inEsc})");
                self::exec_sql("DELETE FROM {$profTable} WHERE user_id IN ({$inEsc})");
            }

            if (! empty($deletableCustomers)) {
                $inCust = implode(',', array_map('intval', $deletableCustomers));
                self::exec_sql("DELETE FROM {$holdsTable} WHERE customer_id IN ({$inCust})");
                self::exec_sql("DELETE FROM {$notifTable} WHERE user_id IN ({$inCust})");
                if (self::table_exists($aiMsgTable) && self::table_exists($aiConvTable)) {
                    $cIds = array_values(array_filter(array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$aiConvTable} WHERE user_id IN ({$inCust})"))));
                    if (! empty($cIds)) {
                        $inConv = implode(',', $cIds);
                        self::exec_sql("DELETE FROM {$aiMsgTable} WHERE conversation_id IN ({$inConv})");
                        self::exec_sql("DELETE FROM {$aiConvTable} WHERE id IN ({$inConv})");
                    }
                }
            }

            $wpdb->query('COMMIT');
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi trong quá trình đặt lại dữ liệu (đã hoàn tác ROLLBACK an toàn): ' . $e->getMessage()];
        }

        // Xóa tài khoản WordPress sau khi transaction các bảng ứng dụng đã commit an toàn (chỉ xóa user đã qua kiểm tra bảo vệ)
        if (! empty($deletableCustomers) || ! empty($deletableEscorts)) {
            if (! function_exists('wp_delete_user')) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
            }
        }

        if (in_array('customer_accounts', $scopes, true)) {
            $deletedCust = 0;
            foreach ($deletableCustomers as $cid) {
                if ($cid === $admin_id || user_can($cid, 'manage_options') || user_can($cid, 'dfh_manage_hub')) {
                    continue;
                }
                if (wp_delete_user($cid)) {
                    $deletedCust++;
                }
            }
            $affected['customer_accounts'] = $deletedCust;
        }

        if (in_array('escort_accounts', $scopes, true)) {
            $deletedEsc = 0;
            foreach ($deletableEscorts as $eid) {
                if ($eid === $admin_id || user_can($eid, 'manage_options') || user_can($eid, 'dfh_manage_hub')) {
                    continue;
                }
                if (wp_delete_user($eid)) {
                    $deletedEsc++;
                }
            }
            $affected['escort_accounts'] = $deletedEsc;
        }

        // Xóa toàn bộ cache liên quan để đồng bộ ngay trang quản trị, khách hàng & hộ tống
        self::flush_related_caches();

        $totalDeleted = array_sum($affected);
        $scopeLabels = array_map(static fn (string $k): string => $allScopes[$k]['label'] ?? $k, $scopes);

        // Nhật ký kiểm toán (audit_logs) LUÔN được giữ nguyên và ghi nhận đầy đủ thao tác đặt lại
        DFH_DB::audit(
            $admin_id,
            'admin.data.reset',
            'system',
            0,
            'Đặt lại dữ liệu (' . count($scopes) . ' mục, ' . $totalDeleted . ' bản ghi) — Sao lưu: ' . $backup['filename'],
            [
                'scopes' => $scopes,
                'affected' => $affected,
                'total_deleted' => $totalDeleted,
                'backup_file' => $backup['filename'],
                'live_orders_protected' => count($liveOrderIds),
            ]
        );

        return [
            'ok' => true,
            'backup_file' => (string) $backup['filename'],
            'affected' => $affected,
            'total_deleted' => $totalDeleted,
            'message' => sprintf(
                'Đã đặt lại dữ liệu thành công %d hạng mục (%d bản ghi đã được xử lý) và xóa bộ nhớ đệm đồng bộ toàn hệ thống. Tệp sao lưu SQL: %s. Đã bảo vệ tuyệt đối tài khoản Quản trị viên, %d đơn giao dịch thật, danh mục dịch vụ/giá/vật phẩm, cấu hình thanh toán, API Key AI và nhật ký kiểm toán.',
                count($scopes),
                $totalDeleted,
                (string) $backup['filename'],
                count($liveOrderIds)
            ),
        ];
    }
}
