<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Quản lý vòng đời Hồ sơ Hộ tống (Escort Lifecycle & Soft Delete Manager).
 *
 * Bảo mật & nghiệp vụ:
 * - Chỉ Admin có quyền (`manage_options` / `dfh_manage_hub`) và đã xác thực 2FA TOTP (nếu bật) mới được thao tác.
 * - Ưu tiên Soft Delete (`status = 'revoked'`, `deleted_at = NOW()`), giữ nguyên tài khoản WordPress, đơn đã thanh toán,
 *   lịch sử giao dịch, thu nhập và công nợ.
 * - Khi hủy hồ sơ: thu hồi quyền `dfh_escort`, tắt nhận đơn, ẩn khỏi danh sách đặt dịch vụ, xóa lịch rảnh chưa đặt,
 *   kiểm tra đơn đang thực hiện, gửi thông báo cho Hộ tống và ghi Audit Log đầy đủ.
 * - Chỉ cho phép xóa vĩnh viễn khi hoàn toàn KHÔNG có dữ liệu liên quan cần lưu giữ.
 */
final class DFH_Escorts
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_REVOKED = 'revoked';

    public const TIER_S = 'tier_s';
    public const TIER_A = 'tier_a';
    public const TIER_B = 'tier_b';

    /**
     * Hệ thống cấp độ chuẩn TIER-S / TIER-A / TIER-B.
     *
     * @return array<string, array{code: string, label: string, desc: string, rank: int, color: string, bg_frontend: string}>
     */
    public static function tiers(): array
    {
        return [
            self::TIER_S => [
                'code' => 'TIER-S',
                'label' => 'TIER-S · Hộ tống cao cấp',
                'desc' => 'Hộ tống cao cấp',
                'rank' => 3,
                'color' => '#F59E0B',
                'bg_frontend' => 'background:rgba(245,158,11,0.18);color:#FBBF24;border:1px solid rgba(245,158,11,0.65);',
            ],
            self::TIER_A => [
                'code' => 'TIER-A',
                'label' => 'TIER-A · Hộ tống chuyên nghiệp',
                'desc' => 'Hộ tống chuyên nghiệp',
                'rank' => 2,
                'color' => '#A855F7',
                'bg_frontend' => 'background:rgba(168,85,247,0.18);color:#C084FC;border:1px solid rgba(168,85,247,0.65);',
            ],
            self::TIER_B => [
                'code' => 'TIER-B',
                'label' => 'TIER-B · Hộ tống tiêu chuẩn',
                'desc' => 'Hộ tống tiêu chuẩn',
                'rank' => 1,
                'color' => '#3B82F6',
                'bg_frontend' => 'background:rgba(59,130,246,0.18);color:#60A5FA;border:1px solid rgba(59,130,246,0.65);',
            ],
        ];
    }

    public static function normalize_tier(?string $tier): string
    {
        $k = strtolower(trim((string) $tier));

        return match ($k) {
            'tier_s', 'tier-s', 's', 'elite', 'vip' => self::TIER_S,
            'tier_a', 'tier-a', 'a', 'pro' => self::TIER_A,
            default => self::TIER_B,
        };
    }

    public static function tier_rank(?string $tier): int
    {
        $norm = self::normalize_tier($tier);
        $all = self::tiers();

        return (int) ($all[$norm]['rank'] ?? 1);
    }

    public static function tier_code(?string $tier): string
    {
        $norm = self::normalize_tier($tier);
        $all = self::tiers();

        return (string) ($all[$norm]['code'] ?? 'TIER-B');
    }

    public static function tier_label(?string $tier): string
    {
        $norm = self::normalize_tier($tier);
        $all = self::tiers();

        return (string) ($all[$norm]['label'] ?? 'TIER-B · Hộ tống tiêu chuẩn');
    }

    public static function tier_badge_html(?string $tier, bool $showDesc = false): string
    {
        $norm = self::normalize_tier($tier);
        $meta = self::tiers()[$norm];
        $text = $showDesc ? $meta['label'] : $meta['code'];

        return '<span class="inline-block px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider" style="' . esc_attr($meta['bg_frontend']) . '">' . esc_html($text) . '</span>';
    }

    public static function tier_badge_admin(?string $tier): string
    {
        $norm = self::normalize_tier($tier);
        $meta = self::tiers()[$norm];

        return '<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:700;color:#fff;background:' . esc_attr($meta['color']) . ';">' . esc_html($meta['code']) . '</span>';
    }

    /**
     * Phụ phí riêng theo TIER do Admin cấu hình (mặc định 0₫ — TUYỆT ĐỐI không tự động tăng giá nếu Admin chưa cấu hình).
     */
    public static function tier_surcharge_vnd(?string $tier): int
    {
        $norm = self::normalize_tier($tier);
        $settings = get_option('dfh_settings', []);
        if (! is_array($settings)) {
            return 0;
        }
        $map = is_array($settings['tier_surcharges'] ?? null) ? $settings['tier_surcharges'] : [];

        return max(0, (int) ($map[$norm] ?? 0));
    }

    public static function is_global_auto_accept_enabled(): bool
    {
        $settings = get_option('dfh_settings', []);
        if (! is_array($settings) || ! array_key_exists('auto_accept_enabled', $settings)) {
            return true;
        }

        return ! empty($settings['auto_accept_enabled']);
    }

    /**
     * Bật/tắt Tự động nhận đơn (Auto Accept) cho 1 Hộ tống (Hộ tống tự bật cho chính mình hoặc Admin quản lý).
     *
     * @return array{ok: bool, message: string, auto_accept?: int}
     */
    public static function toggle_auto_accept(int $target_user_id, int $actor_id, ?bool $force_val = null): array
    {
        $isAdmin = user_can($actor_id, 'manage_options') || user_can($actor_id, 'dfh_manage_hub');
        if (! $isAdmin && $actor_id !== $target_user_id) {
            return ['ok' => false, 'message' => 'Không có quyền thay đổi cài đặt tự động nhận đơn của Hộ tống khác (403).'];
        }
        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE user_id = %d", $target_user_id));
        if (! $prof || ($prof->status ?? self::STATUS_ACTIVE) !== self::STATUS_ACTIVE || ! empty($prof->deleted_at)) {
            return ['ok' => false, 'message' => 'Hồ sơ Hộ tống không ở trạng thái hoạt động.'];
        }

        $next = $force_val === null ? ((int) ($prof->auto_accept ?? 0) === 1 ? 0 : 1) : ($force_val ? 1 : 0);
        $wpdb->update($profTable, ['auto_accept' => $next, 'updated_at' => current_time('mysql')], ['id' => (int) $prof->id]);
        DFH_DB::audit($actor_id, 'escort.auto_accept.toggled', 'escort_profile', (int) $prof->id, ($next ? 'Bật' : 'Tắt') . ' Tự động nhận đơn cho ' . $prof->callsign);

        return [
            'ok' => true,
            'message' => $next ? ('Đã BẬT Tự động nhận đơn cho ' . $prof->callsign . '.') : ('Đã TẮT Tự động nhận đơn cho ' . $prof->callsign . '.'),
            'auto_accept' => $next,
        ];
    }

    /**
     * Nâng hoặc hạ cấp độ TIER thủ công bởi Admin (có Audit Log + thông báo Hộ tống).
     *
     * @return array{ok: bool, message: string, tier?: string}
     */
    public static function adjust_tier(int $profile_id, int $admin_id, string $direction): array
    {
        if ($err = self::check_admin_guard($admin_id)) {
            return ['ok' => false, 'message' => $err];
        }
        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE id = %d", $profile_id));
        if (! $prof) {
            return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ Hộ tống.'];
        }
        $order = [self::TIER_B, self::TIER_A, self::TIER_S];
        $cur = self::normalize_tier((string) $prof->tier);
        $idx = array_search($cur, $order, true);
        if ($idx === false) {
            $idx = 0;
        }
        $nextIdx = $direction === 'up' ? min(2, $idx + 1) : max(0, $idx - 1);
        $nextTier = $order[$nextIdx];
        if ($nextTier === $cur) {
            return ['ok' => false, 'message' => 'Hộ tống ' . $prof->callsign . ' đã ở cấp ' . self::tier_code($cur) . '.'];
        }
        $wpdb->update($profTable, ['tier' => $nextTier, 'updated_at' => current_time('mysql')], ['id' => $profile_id]);
        DFH_DB::notify((int) $prof->user_id, 'Cập nhật cấp độ ' . self::tier_code($nextTier), 'Quản trị viên đã cập nhật cấp độ hồ sơ ' . $prof->callsign . ' từ ' . self::tier_code($cur) . ' sang ' . self::tier_label($nextTier) . '.', DFH_Roles_Auth::page_url('escort-dashboard'));
        DFH_DB::audit($admin_id, 'admin.escort.tier_changed', 'escort_profile', $profile_id, self::tier_code($cur) . ' -> ' . self::tier_code($nextTier));

        return ['ok' => true, 'message' => 'Đã cập nhật ' . $prof->callsign . ' sang ' . self::tier_label($nextTier) . '.', 'tier' => $nextTier];
    }

    /**
     * Động cơ Tự Động Nhận Đơn (Auto Accept) chạy bên trong Transaction khi đơn được xác nhận thanh toán (PAID).
     * - Ưu tiên Hộ tống khách chọn riêng; phân bổ công bằng theo last_assigned_at ASC, completed_missions ASC.
     * - Kiểm tra lịch làm việc, đủ thời lượng, không trùng lịch/ngày nghỉ, đúng dịch vụ & cấp độ min_tier gói.
     * - Nếu không đủ Hộ tống Auto Accept phù hợp -> chuyển service_status = 'awaiting_assignment' để Admin điều phối.
     *
     * @return array{assigned: bool, status: string, escort_ids: list<int>, note: string}
     */
    public static function auto_assign_paid_order(int $order_id): array
    {
        global $wpdb;
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $pkgTable = DFH_DB::table('packages');
        $profTable = DFH_DB::table('escort_profiles');
        $schedTable = DFH_DB::table('escort_schedules');
        $offTable = DFH_DB::table('escort_days_off');
        $holdsTable = DFH_DB::table('booking_holds');

        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d", $order_id));
        if (! $order || (int) $order->required_escorts <= 0 || empty($order->work_date) || $order->start_minute === null || $order->end_minute === null) {
            return ['assigned' => true, 'status' => 'assigned', 'escort_ids' => [], 'note' => ''];
        }

        $required = (int) $order->required_escorts;
        $workDate = (string) $order->work_date;
        $startMin = (int) $order->start_minute;
        $endMin = (int) $order->end_minute;
        $serviceId = (int) $order->service_id;
        $now = current_time('mysql');

        $pkg = $order->package_id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pkgTable} WHERE id = %d", (int) $order->package_id)) : null;
        $minTierRank = self::tier_rank($pkg ? (string) ($pkg->min_tier ?? self::TIER_B) : self::TIER_B);

        // Lấy danh sách Hộ tống khách hàng chỉ định riêng (is_vip = 1)
        $existingRows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$oeTable} WHERE order_id = %d ORDER BY id ASC", $order_id));
        $designatedIds = [];
        $vipFeeByEscort = [];
        foreach ($existingRows as $er) {
            if ((int) $er->is_vip === 1) {
                $designatedIds[] = (int) $er->escort_id;
                $vipFeeByEscort[(int) $er->escort_id] = (int) $er->vip_surcharge_vnd;
            }
        }

        if (! self::is_global_auto_accept_enabled()) {
            $wpdb->update($ordersTable, ['service_status' => 'awaiting_assignment'], ['id' => $order_id]);
            $wpdb->update($oeTable, ['assignment_status' => 'pending_accept'], ['order_id' => $order_id]);

            return [
                'assigned' => false,
                'status' => 'awaiting_assignment',
                'escort_ids' => $designatedIds,
                'note' => 'Chức năng Tự động nhận đơn toàn hệ thống đang tắt — chuyển sang chờ phân công.',
            ];
        }

        // Tìm toàn bộ Hộ tống bật Auto Accept, hoạt động, nhận đơn, có lịch phủ kín [startMin, endMin)
        $candRows = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT p.user_id, p.tier, p.supported_service_ids_json, p.last_assigned_at, p.completed_missions
             FROM {$schedTable} s
             INNER JOIN {$profTable} p ON p.user_id = s.escort_id
               AND p.status = 'active' AND p.deleted_at IS NULL
               AND p.is_accepting_orders = 1 AND p.auto_accept = 1
             WHERE s.work_date = %s AND s.status = 'available' AND s.start_minute <= %d AND s.end_minute >= %d
             ORDER BY COALESCE(p.last_assigned_at, '1970-01-01 00:00:00') ASC, p.completed_missions ASC, p.user_id ASC",
            $workDate,
            $startMin,
            $endMin
        ));

        // Loại trừ ngày nghỉ & lịch xung đột với ĐƠN KHÁC / HOLD KHÁC (chống Double Booking)
        $offIds = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT escort_id FROM {$offTable}
             WHERE off_date = %s AND (is_full_day = 1 OR (start_minute < %d AND end_minute > %d))",
            $workDate,
            $endMin,
            $startMin
        )));
        $conflictOrderIds = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT oe.escort_id FROM {$oeTable} oe
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE o.id != %d AND o.work_date = %s
               AND o.service_status IN ('pending_payment','awaiting_assignment','assigned','vip_pending','in_progress','paused','awaiting_confirm')
               AND o.start_minute < %d AND o.end_minute > %d",
            $order_id,
            $workDate,
            $endMin,
            $startMin
        )));
        $conflictHoldIds = [];
        $otherHolds = $wpdb->get_results($wpdb->prepare(
            "SELECT escort_ids_json FROM {$holdsTable}
             WHERE work_date = %s AND status = 'active' AND expires_at > %s
               AND start_minute < %d AND end_minute > %d AND customer_id != %d",
            $workDate,
            $now,
            $endMin,
            $startMin,
            (int) $order->customer_id
        ));
        foreach ((array) $otherHolds as $oh) {
            $ids = json_decode((string) $oh->escort_ids_json, true);
            if (is_array($ids)) {
                foreach ($ids as $hid) {
                    $conflictHoldIds[] = (int) $hid;
                }
            }
        }
        $busy = array_unique(array_merge($offIds, $conflictOrderIds, $conflictHoldIds));

        $eligibleOrdered = [];
        foreach ((array) $candRows as $cr) {
            $eid = (int) $cr->user_id;
            if (in_array($eid, $busy, true)) {
                continue;
            }
            if (self::tier_rank((string) $cr->tier) < $minTierRank) {
                continue;
            }
            if ($serviceId > 0 && ! DFH_Calendar::escort_supports_service($cr, $serviceId)) {
                continue;
            }
            $eligibleOrdered[] = $eid;
        }

        // Ưu tiên Hộ tống khách chỉ định riêng (nếu khách chỉ định nhưng HT đó tắt Auto Accept -> chờ phân công, không tự ý thay)
        $picked = [];
        foreach ($designatedIds as $did) {
            if (! in_array($did, $eligibleOrdered, true)) {
                $wpdb->update($ordersTable, ['service_status' => 'awaiting_assignment'], ['id' => $order_id]);
                $wpdb->update($oeTable, ['assignment_status' => 'pending_accept'], ['order_id' => $order_id]);

                return [
                    'assigned' => false,
                    'status' => 'awaiting_assignment',
                    'escort_ids' => $designatedIds,
                    'note' => 'Hộ tống được khách hàng chọn riêng chưa bật Tự động nhận đơn hoặc không đủ điều kiện — chuyển sang chờ phân công.',
                ];
            }
            $picked[] = $did;
        }

        foreach ($eligibleOrdered as $eid) {
            if (count($picked) >= $required) {
                break;
            }
            if (! in_array($eid, $picked, true)) {
                $picked[] = $eid;
            }
        }

        if (count($picked) < $required) {
            $wpdb->update($ordersTable, ['service_status' => 'awaiting_assignment'], ['id' => $order_id]);
            $wpdb->update($oeTable, ['assignment_status' => 'pending_accept'], ['order_id' => $order_id]);

            return [
                'assigned' => false,
                'status' => 'awaiting_assignment',
                'escort_ids' => $designatedIds,
                'note' => 'Không đủ ' . $required . ' Hộ tống tự động nhận đơn phù hợp cho khung giờ này — đã chuyển sang Chờ phân công và báo Quản trị viên.',
            ];
        }

        // Khóa dòng escort_profiles ASC chống deadlock, phân công & cập nhật last_assigned_at để chia đơn công bằng
        $lockIds = $picked;
        sort($lockIds);
        $inClause = implode(',', array_map('intval', $lockIds));
        $wpdb->get_results("SELECT user_id FROM {$profTable} WHERE user_id IN ({$inClause}) ORDER BY user_id ASC FOR UPDATE");

        $wpdb->delete($oeTable, ['order_id' => $order_id]);
        $share = intdiv((int) $order->escort_pool_vnd, max(1, count($picked)));
        foreach ($picked as $idx => $eid) {
            $isVip = in_array($eid, $designatedIds, true) ? 1 : 0;
            $wpdb->insert($oeTable, [
                'order_id' => $order_id,
                'escort_id' => $eid,
                'role_in_order' => $idx === 0 ? 'lead' : 'wingman',
                'is_vip' => $isVip,
                'vip_surcharge_vnd' => $isVip ? (int) ($vipFeeByEscort[$eid] ?? 0) : 0,
                'earning_share_vnd' => $share,
                'assignment_status' => 'accepted',
                'created_at' => $now,
            ]);
            $wpdb->update($profTable, ['last_assigned_at' => $now, 'updated_at' => $now], ['user_id' => $eid]);
        }

        $wpdb->update($ordersTable, ['service_status' => 'assigned'], ['id' => $order_id]);

        return [
            'assigned' => true,
            'status' => 'assigned',
            'escort_ids' => $picked,
            'note' => 'Đã tự động phân công công bằng cho ' . count($picked) . ' Hộ tống.',
        ];
    }

    private static function check_admin_guard(int $admin_id): ?string
    {
        if (! user_can($admin_id, 'manage_options') && ! user_can($admin_id, 'dfh_manage_hub')) {
            return 'Bạn không có quyền quản lý hồ sơ Hộ tống (403).';
        }
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return 'Bắt buộc xác thực Admin 2FA TOTP trước khi thao tác hồ sơ Hộ tống (403).';
        }

        return null;
    }

    public static function status_label(string $status): string
    {
        return match (strtolower($status)) {
            self::STATUS_ACTIVE => 'Đang hoạt động',
            self::STATUS_SUSPENDED => 'Tạm đình chỉ',
            self::STATUS_REVOKED => 'Đã hủy phê duyệt',
            default => strtoupper($status),
        };
    }

    public static function status_badge_admin(string $status): string
    {
        $map = [
            self::STATUS_ACTIVE => ['#15803d', 'HOẠT ĐỘNG'],
            self::STATUS_SUSPENDED => ['#d97706', 'TẠM ĐÌNH CHỈ'],
            self::STATUS_REVOKED => ['#dc2626', 'ĐÃ HỦY (SOFT DELETE)'],
        ];
        $key = strtolower($status);
        [$color, $text] = $map[$key] ?? ['#475569', strtoupper($status)];

        return '<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:700;color:#fff;background:' . esc_attr($color) . ';">' . esc_html($text) . '</span>';
    }

    /**
     * Đếm tổng dữ liệu liên quan của 1 Hộ tống để bảo vệ toàn vẹn dữ liệu lịch sử & tài chính.
     *
     * @return array{active_orders: int, total_orders: int, paid_orders: int, earnings: int, payouts: int, reviews: int, wallet_balance_vnd: int, wallet_pending_vnd: int, can_hard_delete: bool, blocking_reasons: list<string>}
     */
    public static function related_data_summary(int $escort_user_id): array
    {
        global $wpdb;
        $oeTable = DFH_DB::table('order_escorts');
        $ordersTable = DFH_DB::table('orders');
        $earnTable = DFH_DB::table('earnings');
        $payoutTable = DFH_DB::table('payouts');
        $revTable = DFH_DB::table('reviews');
        $profTable = DFH_DB::table('escort_profiles');

        $activeOrders = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$oeTable} oe
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE oe.escort_id = %d
               AND o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm','disputed')",
            $escort_user_id
        ));

        $totalOrders = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$oeTable} WHERE escort_id = %d",
            $escort_user_id
        ));

        $paidOrders = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$oeTable} oe
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE oe.escort_id = %d
               AND o.payment_status IN ('paid','processing','refund_pending','partially_refunded','refunded')",
            $escort_user_id
        ));

        $earnings = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$earnTable} WHERE escort_id = %d", $escort_user_id));
        $payouts = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$payoutTable} WHERE escort_id = %d", $escort_user_id));
        $reviews = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$revTable} WHERE escort_id = %d", $escort_user_id));
        $prof = $wpdb->get_row($wpdb->prepare("SELECT wallet_balance_vnd, wallet_pending_vnd FROM {$profTable} WHERE user_id = %d", $escort_user_id));
        $bal = $prof ? (int) $prof->wallet_balance_vnd : 0;
        $pend = $prof ? (int) $prof->wallet_pending_vnd : 0;

        $reasons = [];
        if ($totalOrders > 0) {
            $reasons[] = $totalOrders . ' đơn hàng liên quan';
        }
        if ($earnings > 0) {
            $reasons[] = $earnings . ' bản ghi thu nhập';
        }
        if ($payouts > 0) {
            $reasons[] = $payouts . ' lệnh rút tiền/công nợ';
        }
        if ($reviews > 0) {
            $reasons[] = $reviews . ' đánh giá khách hàng';
        }
        if ($bal > 0 || $pend > 0) {
            $reasons[] = 'số dư ví khả dụng/chờ duyệt (' . DFH_DB::vnd($bal + $pend) . ')';
        }

        return [
            'active_orders' => $activeOrders,
            'total_orders' => $totalOrders,
            'paid_orders' => $paidOrders,
            'earnings' => $earnings,
            'payouts' => $payouts,
            'reviews' => $reviews,
            'wallet_balance_vnd' => $bal,
            'wallet_pending_vnd' => $pend,
            'can_hard_delete' => empty($reasons),
            'blocking_reasons' => $reasons,
        ];
    }

    /**
     * Phê duyệt / Cấp hồ sơ Hộ tống mới (hoặc tái kích hoạt nếu user đã có hồ sơ bị hủy).
     *
     * @return array{ok: bool, message: string, profile_id?: int}
     */
    public static function approve_profile(int $user_id, int $admin_id, string $callsign, string $tier, int $vip_hourly_fee_vnd): array
    {
        if ($err = self::check_admin_guard($admin_id)) {
            return ['ok' => false, 'message' => $err];
        }

        $u = get_user_by('id', $user_id);
        if (! $u) {
            return ['ok' => false, 'message' => 'Không tìm thấy tài khoản WordPress #' . $user_id . '.'];
        }
        $cleanCallsign = trim(sanitize_text_field($callsign));
        if ($cleanCallsign === '') {
            return ['ok' => false, 'message' => 'Callsign không được để trống.'];
        }
        $cleanTier = self::normalize_tier($tier);
        $cleanVip = max(0, $vip_hourly_fee_vnd);
        $now = current_time('mysql');

        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE user_id = %d", $user_id));

        $u->add_role('dfh_escort');
        if ($existing) {
            $wpdb->update($profTable, [
                'callsign' => $cleanCallsign,
                'tier' => $cleanTier,
                'vip_hourly_fee_vnd' => $cleanVip,
                'is_accepting_orders' => 1,
                'auto_accept' => 1,
                'status' => self::STATUS_ACTIVE,
                'status_reason' => null,
                'suspended_at' => null,
                'revoked_at' => null,
                'revoked_by' => null,
                'deleted_at' => null,
                'updated_at' => $now,
            ], ['id' => (int) $existing->id]);
            $profileId = (int) $existing->id;
        } else {
            $wpdb->insert($profTable, [
                'user_id' => $user_id,
                'callsign' => $cleanCallsign,
                'tier' => $cleanTier,
                'vip_hourly_fee_vnd' => $cleanVip,
                'is_accepting_orders' => 1,
                'auto_accept' => 1,
                'status' => self::STATUS_ACTIVE,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $profileId = (int) $wpdb->insert_id;
        }

        DFH_DB::notify($user_id, 'Hồ sơ Hộ tống ' . $cleanCallsign . ' đã được phê duyệt', 'Bạn đã được cấp quyền Hộ tống (' . self::tier_label($cleanTier) . ') và có thể đăng ký lịch làm việc trong Escort Dashboard.', DFH_Roles_Auth::page_url('escort-dashboard'));
        DFH_DB::audit($admin_id, 'admin.escort.approved', 'escort_profile', $profileId, 'Phê duyệt hồ sơ Hộ tống ' . $cleanCallsign, ['user_id' => $user_id, 'tier' => $cleanTier, 'vip_hourly_fee_vnd' => $cleanVip]);

        return ['ok' => true, 'message' => 'Đã kích hoạt hồ sơ Hộ tống ' . $cleanCallsign . ' (' . self::tier_code($cleanTier) . ').', 'profile_id' => $profileId];
    }

    /**
     * Chỉnh sửa thông tin hồ sơ Hộ tống (Callsign, cấp độ TIER-S/A/B, phụ phí VIP, bật/tắt nhận đơn & Auto Accept).
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, message: string}
     */
    public static function update_profile(int $profile_id, int $admin_id, array $data): array
    {
        if ($err = self::check_admin_guard($admin_id)) {
            return ['ok' => false, 'message' => $err];
        }

        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE id = %d", $profile_id));
        if (! $prof) {
            return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ Hộ tống #' . $profile_id . '.'];
        }

        $callsign = trim(sanitize_text_field((string) ($data['callsign'] ?? $prof->callsign)));
        if ($callsign === '') {
            return ['ok' => false, 'message' => 'Callsign không được để trống.'];
        }
        $tier = isset($data['tier']) ? self::normalize_tier((string) $data['tier']) : self::normalize_tier((string) $prof->tier);
        $vipFee = max(0, (int) ($data['vip_hourly_fee_vnd'] ?? $prof->vip_hourly_fee_vnd));
        $wantAccept = ! empty($data['is_accepting_orders']) ? 1 : 0;
        $wantAuto = array_key_exists('auto_accept', $data) ? (! empty($data['auto_accept']) ? 1 : 0) : (int) ($prof->auto_accept ?? 1);
        if (($prof->status ?? self::STATUS_ACTIVE) !== self::STATUS_ACTIVE) {
            $wantAccept = 0; // Hồ sơ đang đình chỉ/đã hủy không được bật nhận đơn
            $wantAuto = 0;
        }

        $upd = [
            'callsign' => $callsign,
            'tier' => $tier,
            'vip_hourly_fee_vnd' => $vipFee,
            'is_accepting_orders' => $wantAccept,
            'auto_accept' => $wantAuto,
            'updated_at' => current_time('mysql'),
        ];
        if (isset($data['avatar_url'])) {
            $upd['avatar_url'] = sanitize_text_field((string) $data['avatar_url']);
        }
        $wpdb->update($profTable, $upd, ['id' => $profile_id]);

        DFH_DB::audit($admin_id, 'admin.escort.updated', 'escort_profile', $profile_id, 'Cập nhật hồ sơ Hộ tống ' . $callsign, [
            'user_id' => (int) $prof->user_id,
            'old_callsign' => (string) $prof->callsign,
            'new_callsign' => $callsign,
            'tier' => $tier,
            'vip_hourly_fee_vnd' => $vipFee,
            'is_accepting_orders' => $wantAccept,
            'auto_accept' => $wantAuto,
        ]);

        return ['ok' => true, 'message' => 'Đã cập nhật hồ sơ Hộ tống ' . $callsign . ' (' . self::tier_code($tier) . ', VIP +' . DFH_DB::vnd($vipFee) . '/h).'];
    }

    /**
     * Bật / tắt trạng thái nhận đơn mới.
     *
     * @return array{ok: bool, message: string}
     */
    public static function toggle_accepting(int $profile_id, int $admin_id): array
    {
        if ($err = self::check_admin_guard($admin_id)) {
            return ['ok' => false, 'message' => $err];
        }

        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE id = %d", $profile_id));
        if (! $prof) {
            return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ Hộ tống.'];
        }
        if (($prof->status ?? self::STATUS_ACTIVE) !== self::STATUS_ACTIVE) {
            return ['ok' => false, 'message' => 'Chỉ có thể bật/tắt nhận đơn khi hồ sơ ở trạng thái Đang hoạt động.'];
        }

        $next = (int) $prof->is_accepting_orders === 1 ? 0 : 1;
        $wpdb->update($profTable, ['is_accepting_orders' => $next, 'updated_at' => current_time('mysql')], ['id' => $profile_id]);

        DFH_DB::notify((int) $prof->user_id, 'Cập nhật trạng thái nhận đơn', 'Quản trị viên đã ' . ($next ? 'BẬT' : 'TẠM TẮT') . ' chế độ nhận đơn mới cho hồ sơ ' . $prof->callsign . '.', DFH_Roles_Auth::page_url('escort-dashboard'));
        DFH_DB::audit($admin_id, 'admin.escort.toggle_accepting', 'escort_profile', $profile_id, ($next ? 'Bật' : 'Tắt') . ' nhận đơn cho ' . $prof->callsign, ['is_accepting_orders' => $next]);

        return ['ok' => true, 'message' => 'Đã ' . ($next ? 'bật' : 'tắt') . ' nhận đơn mới cho ' . $prof->callsign . '.'];
    }

    /**
     * Tạm đình chỉ hồ sơ Hộ tống (tắt nhận đơn & ẩn khỏi trang đặt lịch, giữ nguyên đơn hiện có & dữ liệu tài chính).
     *
     * @return array{ok: bool, message: string}
     */
    public static function suspend_profile(int $profile_id, int $admin_id, string $reason): array
    {
        if ($err = self::check_admin_guard($admin_id)) {
            return ['ok' => false, 'message' => $err];
        }
        $cleanReason = trim(sanitize_text_field($reason));
        if ($cleanReason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do tạm đình chỉ hồ sơ Hộ tống.'];
        }

        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $now = current_time('mysql');

        $wpdb->query('START TRANSACTION');
        $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE id = %d FOR UPDATE", $profile_id));
        if (! $prof) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ Hộ tống.'];
        }
        if (($prof->status ?? self::STATUS_ACTIVE) === self::STATUS_REVOKED) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Hồ sơ này đã bị hủy phê duyệt trước đó.'];
        }

        $wpdb->update($profTable, [
            'status' => self::STATUS_SUSPENDED,
            'is_accepting_orders' => 0,
            'status_reason' => mb_substr($cleanReason, 0, 250),
            'suspended_at' => $now,
            'updated_at' => $now,
        ], ['id' => $profile_id]);
        $wpdb->query('COMMIT');

        DFH_DB::notify((int) $prof->user_id, 'Hồ sơ Hộ tống ' . $prof->callsign . ' bị tạm đình chỉ', 'Lý do: ' . $cleanReason . '. Bạn tạm thời không nhận đơn mới; các đơn hiện có và số dư ví vẫn được giữ nguyên.', DFH_Roles_Auth::page_url('escort-dashboard'));
        DFH_DB::audit($admin_id, 'admin.escort.suspended', 'escort_profile', $profile_id, $cleanReason, ['user_id' => (int) $prof->user_id, 'callsign' => (string) $prof->callsign]);

        return ['ok' => true, 'message' => 'Đã tạm đình chỉ hồ sơ Hộ tống ' . $prof->callsign . '.'];
    }

    /**
     * Hủy phê duyệt hồ sơ Hộ tống (Soft Delete):
     * - Thu hồi quyền `dfh_escort` nhưng GIỮ NGUYÊN tài khoản WordPress.
     * - Không cho phép nhận đơn mới & ẩn khỏi danh sách đặt dịch vụ.
     * - Loại bỏ lịch rảnh chưa được đặt (giữ lại mọi khung giờ gắn với đơn đang chạy).
     * - Kiểm tra đơn đang thực hiện; KHÔNG tự động xóa đơn đã thanh toán; GIỮ NGUYÊN giao dịch/thu nhập/công nợ.
     * - Gửi thông báo cho Hộ tống & ghi Audit Log.
     *
     * @return array{ok: bool, message: string, active_orders?: int, removed_schedules?: int}
     */
    public static function revoke_profile(int $profile_id, int $admin_id, string $reason, bool $acknowledge_active_orders = false): array
    {
        if ($err = self::check_admin_guard($admin_id)) {
            return ['ok' => false, 'message' => $err];
        }
        $cleanReason = trim(sanitize_text_field($reason));
        if ($cleanReason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do hủy hồ sơ Hộ tống.'];
        }

        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $schedTable = DFH_DB::table('escort_schedules');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $now = current_time('mysql');

        $wpdb->query('START TRANSACTION');
        try {
            $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE id = %d FOR UPDATE", $profile_id));
            if (! $prof) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ Hộ tống #' . $profile_id . '.'];
            }
            if (($prof->status ?? self::STATUS_ACTIVE) === self::STATUS_REVOKED && ! empty($prof->deleted_at)) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Hồ sơ Hộ tống ' . $prof->callsign . ' đã ở trạng thái Đã hủy trước đó.'];
            }

            $userId = (int) $prof->user_id;
            $summary = self::related_data_summary($userId);

            // Kiểm tra đơn hàng đang thực hiện: yêu cầu Admin xác nhận rõ nếu còn đơn đang mở (không bao giờ xóa đơn đã thanh toán)
            if ($summary['active_orders'] > 0 && ! $acknowledge_active_orders) {
                $wpdb->query('ROLLBACK');

                return [
                    'ok' => false,
                    'active_orders' => $summary['active_orders'],
                    'message' => 'Hộ tống ' . $prof->callsign . ' đang có ' . $summary['active_orders'] . ' đơn hàng đang thực hiện/chờ xử lý. Vui lòng kiểm tra hoặc tích xác nhận hủy (các đơn đã thanh toán sẽ được giữ nguyên, không bị xóa).',
                ];
            }

            // 1. Soft Delete hồ sơ Hộ tống
            $wpdb->update($profTable, [
                'status' => self::STATUS_REVOKED,
                'is_accepting_orders' => 0,
                'status_reason' => mb_substr($cleanReason, 0, 250),
                'revoked_at' => $now,
                'revoked_by' => $admin_id,
                'deleted_at' => $now,
                'updated_at' => $now,
            ], ['id' => $profile_id]);

            // 2. Loại bỏ CHỈ các lịch rảnh chưa được đặt (bảo toàn mọi lịch trùng đơn hàng đang thực hiện)
            $removedSchedules = (int) $wpdb->query($wpdb->prepare(
                "DELETE s FROM {$schedTable} s
                 WHERE s.escort_id = %d
                   AND s.status = 'available'
                   AND NOT EXISTS (
                       SELECT 1 FROM {$oeTable} oe
                       INNER JOIN {$ordersTable} o ON o.id = oe.order_id
                       WHERE oe.escort_id = s.escort_id
                         AND o.work_date = s.work_date
                         AND o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm','disputed')
                         AND o.start_minute < s.end_minute
                         AND o.end_minute > s.start_minute
                   )",
                $userId
            ));

            // 3. Thu hồi quyền `dfh_escort` nhưng GIỮ NGUYÊN tài khoản WordPress
            $u = get_user_by('id', $userId);
            if ($u) {
                $u->remove_role('dfh_escort');
                if (empty($u->roles)) {
                    $u->add_role('dfh_customer');
                }
            }

            $wpdb->query('COMMIT');

            DFH_DB::notify(
                $userId,
                'Hồ sơ Hộ tống ' . $prof->callsign . ' đã bị hủy phê duyệt',
                'Lý do: ' . $cleanReason . '. Tài khoản WordPress, các đơn đã thanh toán, lịch sử thu nhập và công nợ của bạn vẫn được giữ nguyên vẹn. Các lịch rảnh chưa đặt đã được gỡ bỏ.',
                DFH_Roles_Auth::page_url('customer-dashboard')
            );
            DFH_DB::audit($admin_id, 'admin.escort.revoked', 'escort_profile', $profile_id, $cleanReason, [
                'user_id' => $userId,
                'callsign' => (string) $prof->callsign,
                'active_orders_preserved' => $summary['active_orders'],
                'paid_orders_preserved' => $summary['paid_orders'],
                'removed_unbooked_schedules' => $removedSchedules,
                'soft_delete' => true,
            ]);

            return [
                'ok' => true,
                'active_orders' => $summary['active_orders'],
                'removed_schedules' => $removedSchedules,
                'message' => 'Đã hủy phê duyệt (Soft Delete) hồ sơ ' . $prof->callsign . ', thu hồi quyền Hộ tống, xóa ' . $removedSchedules . ' lịch rảnh chưa đặt và giữ nguyên toàn bộ tài khoản/đơn hàng/thu nhập.',
            ];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi hệ thống khi hủy hồ sơ Hộ tống: ' . $e->getMessage()];
        }
    }

    /**
     * Khôi phục hồ sơ Hộ tống đã hủy (Soft Delete) hoặc gỡ tạm đình chỉ.
     *
     * @return array{ok: bool, message: string}
     */
    public static function restore_profile(int $profile_id, int $admin_id, string $reason = ''): array
    {
        if ($err = self::check_admin_guard($admin_id)) {
            return ['ok' => false, 'message' => $err];
        }

        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $now = current_time('mysql');
        $cleanReason = trim(sanitize_text_field($reason ?: 'Admin khôi phục hồ sơ Hộ tống'));

        $wpdb->query('START TRANSACTION');
        $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE id = %d FOR UPDATE", $profile_id));
        if (! $prof) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ Hộ tống.'];
        }

        $userId = (int) $prof->user_id;
        $u = get_user_by('id', $userId);
        if (! $u) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Tài khoản WordPress gắn với hồ sơ không còn tồn tại.'];
        }

        $wpdb->update($profTable, [
            'status' => self::STATUS_ACTIVE,
            'is_accepting_orders' => 1,
            'status_reason' => null,
            'suspended_at' => null,
            'revoked_at' => null,
            'revoked_by' => null,
            'deleted_at' => null,
            'updated_at' => $now,
        ], ['id' => $profile_id]);

        $u->add_role('dfh_escort');
        $wpdb->query('COMMIT');

        DFH_DB::notify($userId, 'Hồ sơ Hộ tống ' . $prof->callsign . ' đã được khôi phục', 'Quản trị viên đã khôi phục quyền Hộ tống của bạn (' . $cleanReason . '). Bạn có thể đăng ký lịch làm việc và nhận đơn trở lại.', DFH_Roles_Auth::page_url('escort-dashboard'));
        DFH_DB::audit($admin_id, 'admin.escort.restored', 'escort_profile', $profile_id, $cleanReason, ['user_id' => $userId, 'callsign' => (string) $prof->callsign]);

        return ['ok' => true, 'message' => 'Đã khôi phục hồ sơ Hộ tống ' . $prof->callsign . ' và cấp lại quyền dfh_escort.'];
    }

    /**
     * Xóa vĩnh viễn hồ sơ Hộ tống CHỈ KHI không có bất kỳ đơn hàng, thu nhập, công nợ, đánh giá hay số dư ví nào liên quan.
     * Giữ nguyên tài khoản WordPress.
     *
     * @return array{ok: bool, message: string}
     */
    public static function delete_permanently(int $profile_id, int $admin_id, string $reason = ''): array
    {
        if ($err = self::check_admin_guard($admin_id)) {
            return ['ok' => false, 'message' => $err];
        }

        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $schedTable = DFH_DB::table('escort_schedules');
        $offTable = DFH_DB::table('escort_days_off');
        $cleanReason = trim(sanitize_text_field($reason ?: 'Xóa vĩnh viễn hồ sơ chưa phát sinh dữ liệu'));

        $wpdb->query('START TRANSACTION');
        $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE id = %d FOR UPDATE", $profile_id));
        if (! $prof) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ Hộ tống.'];
        }

        $userId = (int) $prof->user_id;
        $summary = self::related_data_summary($userId);
        if (! $summary['can_hard_delete']) {
            $wpdb->query('ROLLBACK');

            return [
                'ok' => false,
                'message' => 'KHÔNG THỂ XÓA VĨNH VIỄN hồ sơ ' . $prof->callsign . ' vì đang có dữ liệu lịch sử cần lưu giữ: ' . implode(', ', $summary['blocking_reasons']) . '. Hãy sử dụng chức năng Hủy hồ sơ (Soft Delete).',
            ];
        }

        $wpdb->delete($schedTable, ['escort_id' => $userId]);
        $wpdb->delete($offTable, ['escort_id' => $userId]);
        $wpdb->delete($profTable, ['id' => $profile_id]);

        $u = get_user_by('id', $userId);
        if ($u) {
            $u->remove_role('dfh_escort');
            if (empty($u->roles)) {
                $u->add_role('dfh_customer');
            }
        }

        $wpdb->query('COMMIT');

        DFH_DB::notify($userId, 'Hồ sơ Hộ tống ' . $prof->callsign . ' đã được gỡ bỏ', 'Quản trị viên đã xóa hồ sơ Hộ tống chưa phát sinh giao dịch (' . $cleanReason . '). Tài khoản WordPress của bạn vẫn giữ nguyên.', DFH_Roles_Auth::page_url('customer-dashboard'));
        DFH_DB::audit($admin_id, 'admin.escort.hard_deleted', 'escort_profile', $profile_id, $cleanReason, ['user_id' => $userId, 'callsign' => (string) $prof->callsign]);

        return ['ok' => true, 'message' => 'Đã xóa vĩnh viễn hồ sơ Hộ tống ' . $prof->callsign . ' (không có dữ liệu giao dịch liên quan; tài khoản WordPress được giữ nguyên).'];
    }
}
