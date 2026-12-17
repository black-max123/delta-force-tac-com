<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Core Domain Engine (InnoDB Transactions + Row Locks):
 * - Availability & Multi-Escort Booking Engine + Anti-Double-Booking (Lazy Expiration + FOR UPDATE).
 * - Payment Sandbox (SVG mock QR, no real money), Order Lifecycle, Private Evidence.
 * - Earnings Release, Payout Sandbox, Chat, Tickets, Notifications & 1-5★ Reviews.
 */
class DFH_Engine
{
    public static function init(): void
    {
        add_action('init', [self::class, 'handle_frontend_actions']);
    }

    /**
     * Thời gian giữ lịch thanh toán (phút), Admin tùy chỉnh trong Cài đặt hệ thống — mặc định 5 phút (300 giây).
     */
    public static function get_hold_minutes(): int
    {
        $settings = get_option('dfh_settings', []);
        $default = defined('DFH_DEFAULT_HOLD_MINUTES') ? (int) DFH_DEFAULT_HOLD_MINUTES : 5;
        $raw = is_array($settings) && isset($settings['hold_minutes']) ? (int) $settings['hold_minutes'] : $default;

        return max(1, min(60, $raw > 0 ? $raw : $default));
    }

    public static function get_hold_seconds(): int
    {
        return self::get_hold_minutes() * 60;
    }

    /**
     * Bảng ánh xạ trạng thái đơn hàng Việt hóa chuẩn 5 màu đồng bộ Customer / Escort / Admin:
     * - Đơn mới: Cam (#F97316)
     * - Chưa thực hiện: Vàng (#EAB308)
     * - Đang thực hiện: Xanh dương (#3B82F6)
     * - Hoàn thành: Xanh lá (#22C55E)
     * - Đã hủy: Đỏ (#DC4040)
     *
     * @return array{bucket: string, label: string, hex: string, fg_dark: string, bg_dark: string, border_dark: string, fg_admin: string, bg_admin: string}
     */
    public static function status_meta(string $service_status, string $assignment_status = ''): array
    {
        $st = strtolower(trim($service_status));
        $ast = strtolower(trim($assignment_status));

        if ($st === 'cancelled') {
            return [
                'bucket' => 'cancelled',
                'label' => 'Đã hủy',
                'hex' => '#DC4040',
                'fg_dark' => '#FCA5A5',
                'bg_dark' => 'rgba(220, 64, 64, 0.18)',
                'border_dark' => 'rgba(220, 64, 64, 0.6)',
                'fg_admin' => '#B91C1C',
                'bg_admin' => '#FEE2E2',
            ];
        }

        if ($st === 'completed') {
            return [
                'bucket' => 'completed',
                'label' => 'Hoàn thành',
                'hex' => '#22C55E',
                'fg_dark' => '#86EFAC',
                'bg_dark' => 'rgba(34, 197, 94, 0.16)',
                'border_dark' => 'rgba(34, 197, 94, 0.55)',
                'fg_admin' => '#15803D',
                'bg_admin' => '#DCFCE7',
            ];
        }

        if (in_array($st, ['in_progress', 'paused', 'disputed', 'awaiting_confirm'], true)) {
            $lbl = match ($st) {
                'paused' => 'Đang thực hiện (Tạm nghỉ)',
                'disputed' => 'Đang xử lý tranh chấp',
                'awaiting_confirm' => 'Chờ xác nhận hoàn thành',
                default => 'Đang thực hiện',
            };

            return [
                'bucket' => 'in_progress',
                'label' => $lbl,
                'hex' => '#3B82F6',
                'fg_dark' => '#93C5FD',
                'bg_dark' => 'rgba(59, 130, 246, 0.18)',
                'border_dark' => 'rgba(59, 130, 246, 0.6)',
                'fg_admin' => '#1D4ED8',
                'bg_admin' => '#DBEAFE',
            ];
        }

        if ($st === 'awaiting_assignment' || $st === 'pending_payment' || ($st === 'assigned' && $ast === 'pending_accept')) {
            $lbl = $st === 'pending_payment' ? 'Chờ thanh toán' : 'Đơn mới';

            return [
                'bucket' => 'new',
                'label' => $lbl,
                'hex' => '#F97316',
                'fg_dark' => '#FDBA74',
                'bg_dark' => 'rgba(249, 115, 22, 0.18)',
                'border_dark' => 'rgba(249, 115, 22, 0.6)',
                'fg_admin' => '#C2410C',
                'bg_admin' => '#FFEDD5',
            ];
        }

        // assigned / vip_pending -> Chưa thực hiện (Vàng)
        return [
            'bucket' => 'not_started',
            'label' => 'Chưa thực hiện',
            'hex' => '#EAB308',
            'fg_dark' => '#FDE047',
            'bg_dark' => 'rgba(234, 179, 8, 0.18)',
            'border_dark' => 'rgba(234, 179, 8, 0.6)',
            'fg_admin' => '#A16207',
            'bg_admin' => '#FEF9C3',
        ];
    }

    public static function status_label(string $service_status, string $assignment_status = ''): string
    {
        return self::status_meta($service_status, $assignment_status)['label'];
    }

    /**
     * Bảng ánh xạ tiếng Việt thống nhất cho mọi mã trạng thái nội bộ (không thay đổi dữ liệu Database).
     */
    public static function generic_status_label(string $status): string
    {
        $key = strtolower(trim($status));

        return match ($key) {
            'pending_payment' => 'Chờ thanh toán',
            'unpaid' => 'Chưa thanh toán',
            'pending' => 'Đang chờ xử lý',
            'processing' => 'Đang xác minh',
            'paid' => 'Đã thanh toán',
            'assigned', 'vip_pending' => 'Chưa thực hiện',
            'awaiting_assignment' => 'Đơn mới',
            'in_progress' => 'Đang thực hiện',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
            'expired' => 'Hết hạn',
            'failed' => 'Thất bại',
            'refunded' => 'Đã hoàn tiền',
            'refund_pending' => 'Chờ hoàn tiền',
            'partially_refunded' => 'Hoàn tiền một phần',
            'available' => 'Còn trống',
            'booked' => 'Đã đặt',
            'hold', 'held' => 'Đang giữ lịch',
            'active' => 'Đang giữ lịch',
            'converted' => 'Đã chuyển thành đơn',
            'approved' => 'Đã duyệt',
            'rejected' => 'Từ chối',
            'reversed' => 'Đã thu hồi',
            'open' => 'Đang mở',
            'in_review' => 'Đang xử lý',
            'waiting_user' => 'Chờ phản hồi',
            'resolved' => 'Đã giải quyết',
            'closed' => 'Đã đóng',
            'matched' => 'Đã khớp',
            'mismatch' => 'Lệch số tiền',
            'manual_resolved' => 'Đã đối soát thủ công',
            'processed' => 'Đã xử lý',
            'ignored' => 'Đã bỏ qua',
            'duplicate' => 'Trùng lặp',
            'error' => 'Lỗi xử lý',
            'sandbox' => 'Chế độ thử nghiệm',
            'bank_transfer' => 'Chuyển khoản ngân hàng',
            'vietqr' => 'VietQR',
            'payos' => 'PayOS',
            'vnpay' => 'VNPay',
            'momo' => 'MoMo',
            'zalopay' => 'ZaloPay',
            default => strtoupper($status),
        };
    }

    public static function status_badge_html(string $service_status, string $assignment_status = ''): string
    {
        $m = self::status_meta($service_status, $assignment_status);

        return sprintf(
            '<span class="dfh-status-pill" style="display:inline-flex;align-items:center;gap:5px;padding:3px 9px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.03em;white-space:nowrap;color:%s;background:%s;border:1px solid %s;"><span style="width:7px;height:7px;border-radius:999px;background:%s;display:inline-block;flex-shrink:0;"></span>%s</span>',
            esc_attr($m['fg_dark']),
            esc_attr($m['bg_dark']),
            esc_attr($m['border_dark']),
            esc_attr($m['hex']),
            esc_html($m['label'])
        );
    }

    public static function status_badge_admin_html(string $service_status, string $assignment_status = ''): string
    {
        $m = self::status_meta($service_status, $assignment_status);

        return sprintf(
            '<span style="display:inline-flex;align-items:center;gap:5px;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:700;white-space:nowrap;color:%s;background:%s;border:1px solid %s;"><span style="width:7px;height:7px;border-radius:999px;background:%s;display:inline-block;"></span>%s</span>',
            esc_attr($m['fg_admin']),
            esc_attr($m['bg_admin']),
            esc_attr($m['hex']),
            esc_attr($m['hex']),
            esc_html($m['label'])
        );
    }

    /**
     * Kiểm tra điều kiện cho phép bấm nút BẮT ĐẦU:
     * - Đơn phải đã xác nhận thanh toán (paid)
     * - Đơn phải ở trạng thái Chưa thực hiện (assigned)
     * - Phải đã đến giờ đặt lịch theo múi giờ Việt Nam (Asia/Ho_Chi_Minh)
     *
     * @return array{allowed: bool, reason: string, starts_at_label: string}
     */
    public static function can_start_order_now(object $order): array
    {
        $startsAtLabel = '';
        if (! empty($order->work_date) && $order->start_minute !== null) {
            $startsAtLabel = (string) $order->work_date . ' ' . DFH_Calendar::format_minute((int) $order->start_minute);
        }

        if ((string) ($order->payment_status ?? '') !== 'paid') {
            return [
                'allowed' => false,
                'reason' => 'Không thể bắt đầu đơn chưa xác nhận thanh toán.',
                'starts_at_label' => $startsAtLabel,
            ];
        }

        if ((string) ($order->service_status ?? '') !== 'assigned') {
            return [
                'allowed' => false,
                'reason' => 'Chỉ có thể bắt đầu đơn đang ở trạng thái Chưa thực hiện.',
                'starts_at_label' => $startsAtLabel,
            ];
        }

        if (! empty($order->work_date) && $order->start_minute !== null) {
            $todayVn = DFH_Calendar::today_vn();
            $nowMinVn = DFH_Calendar::now_minute_vn();
            $workDate = (string) $order->work_date;
            $startMin = (int) $order->start_minute;

            if ($workDate > $todayVn || ($workDate === $todayVn && $nowMinVn < $startMin)) {
                return [
                    'allowed' => false,
                    'reason' => 'Chưa đến giờ đặt lịch (' . $startsAtLabel . ' — Asia/Ho_Chi_Minh). Chỉ được bắt đầu khi đến giờ hẹn.',
                    'starts_at_label' => $startsAtLabel,
                ];
            }
        }

        return [
            'allowed' => true,
            'reason' => '',
            'starts_at_label' => $startsAtLabel,
        ];
    }

    /**
     * Ghi nhận thu nhập `pending` idempotent cho tổ đội Hộ tống khi đơn chuyển sang Hoàn thành.
     * Tuyệt đối không cộng thu nhập khi đơn Chưa thực hiện / Đang thực hiện và không cộng trùng nhiều lần.
     */
    private static function record_order_earnings_idempotent(object $order, string $now): void
    {
        global $wpdb;
        $orderId = (int) $order->id;
        $oeTable = DFH_DB::table('order_escorts');
        $earnTable = DFH_DB::table('earnings');
        $profTable = DFH_DB::table('escort_profiles');

        $squad = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$oeTable} WHERE order_id = %d ORDER BY id ASC", $orderId));
        if (empty($squad)) {
            return;
        }
        $cnt = max(1, count($squad));
        $feeEach = intdiv((int) $order->platform_fee_vnd, $cnt);

        foreach ($squad as $m) {
            $net = (int) $m->earning_share_vnd + (int) $m->vip_surcharge_vnd;
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$earnTable} WHERE order_escort_id = %d FOR UPDATE", (int) $m->id));
            if ($exists === 0) {
                $inserted = $wpdb->insert($earnTable, [
                    'order_id' => $orderId,
                    'order_escort_id' => (int) $m->id,
                    'escort_id' => (int) $m->escort_id,
                    'base_share_vnd' => (int) $m->earning_share_vnd,
                    'vip_surcharge_vnd' => (int) $m->vip_surcharge_vnd,
                    'platform_fee_vnd' => $feeEach,
                    'net_earning_vnd' => $net,
                    'status' => 'pending',
                    'created_at' => $now,
                ]);
                if ($inserted !== false) {
                    $wpdb->query($wpdb->prepare(
                        "UPDATE {$profTable} SET wallet_pending_vnd = wallet_pending_vnd + %d, completed_missions = completed_missions + 1 WHERE user_id = %d",
                        $net,
                        (int) $m->escort_id
                    ));
                    DFH_DB::notify(
                        (int) $m->escort_id,
                        'Đơn #' . $order->order_code . ' đã hoàn thành',
                        'Thu nhập ' . DFH_DB::vnd($net) . ' đã được ghi nhận vào mục chờ duyệt quyết toán.',
                        DFH_Roles_Auth::page_url('escort-dashboard')
                    );
                }
            }
        }
    }

    public static function release_expired_holds(): void
    {
        if (class_exists('DFH_Payment_Service')) {
            DFH_Payment_Service::expire_overdue_orders();

            return;
        }
        global $wpdb;
        $holds = DFH_DB::table('booking_holds');
        $wpdb->query($wpdb->prepare(
            "UPDATE {$holds} SET status = 'expired' WHERE status = 'active' AND expires_at <= %s",
            current_time('mysql')
        ));
    }

    /**
     * Tìm danh sách escort_id khả dụng xuyên suốt toàn bộ khung giờ [start_min, end_min).
     *
     * @param  list<int>  $designated_ids
     * @return list<int>
     */
    public static function find_available_escorts(string $work_date, int $start_min, int $end_min, array $designated_ids = [], int $service_id = 0, string $min_tier = 'tier_b'): array
    {
        global $wpdb;
        self::release_expired_holds();

        if ($start_min < 0 || $end_min > 1440 || $end_min <= $start_min) {
            return [];
        }

        $profTable = DFH_DB::table('escort_profiles');
        $schedTable = DFH_DB::table('escort_schedules');
        $offTable = DFH_DB::table('escort_days_off');
        $holdsTable = DFH_DB::table('booking_holds');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $minRank = class_exists('DFH_Escorts') ? DFH_Escorts::tier_rank($min_tier) : 1;

        // 1. Escorts đang hoạt động (không bị đình chỉ / hủy phê duyệt), đang nhận đơn, đủ cấp TIER và có lịch phủ kín [start_min, end_min)
        $candRows = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT p.user_id, p.tier, p.supported_service_ids_json
             FROM {$schedTable} s
             INNER JOIN {$profTable} p ON p.user_id = s.escort_id AND p.is_accepting_orders = 1 AND p.status = 'active' AND p.deleted_at IS NULL
             WHERE s.work_date = %s AND s.status = 'available' AND s.start_minute <= %d AND s.end_minute >= %d
             ORDER BY COALESCE(p.last_assigned_at, '1970-01-01 00:00:00') ASC, p.user_id ASC",
            $work_date,
            $start_min,
            $end_min
        ));
        $candidates = [];
        foreach ((array) $candRows as $cr) {
            if (class_exists('DFH_Escorts') && DFH_Escorts::tier_rank((string) $cr->tier) < $minRank) {
                continue;
            }
            if ($service_id <= 0 || DFH_Calendar::escort_supports_service($cr, $service_id)) {
                $candidates[] = (int) $cr->user_id;
            }
        }
        if (empty($candidates)) {
            return [];
        }

        // 2. Loại trừ ngày nghỉ
        $offIds = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT escort_id FROM {$offTable}
             WHERE off_date = %s AND (is_full_day = 1 OR (start_minute < %d AND end_minute > %d))",
            $work_date,
            $end_min,
            $start_min
        ));
        $busy = array_map('intval', $offIds);

        // 3. Loại trừ các Booking Hold đang còn hiệu lực giao cắt
        $activeHolds = $wpdb->get_results($wpdb->prepare(
            "SELECT escort_ids_json FROM {$holdsTable}
             WHERE work_date = %s AND status = 'active' AND expires_at > %s AND start_minute < %d AND end_minute > %d",
            $work_date,
            current_time('mysql'),
            $end_min,
            $start_min
        ));
        foreach ($activeHolds as $h) {
            $ids = json_decode((string) $h->escort_ids_json, true);
            if (is_array($ids)) {
                foreach ($ids as $eid) {
                    $busy[] = (int) $eid;
                }
            }
        }

        // 4. Loại trừ đơn đang hoạt động giao cắt
        $bookedIds = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT oe.escort_id
             FROM {$oeTable} oe
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE o.work_date = %s
               AND o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm')
               AND o.start_minute < %d AND o.end_minute > %d",
            $work_date,
            $end_min,
            $start_min
        ));
        foreach ($bookedIds as $bid) {
            $busy[] = (int) $bid;
        }

        $available = array_values(array_diff($candidates, array_unique($busy)));

        // Nếu khách chỉ định VIP, đưa VIP lên đầu và bắt buộc tất cả VIP phải rảnh
        $designated_ids = array_values(array_unique(array_filter(array_map('intval', $designated_ids))));
        foreach ($designated_ids as $did) {
            if (! in_array($did, $available, true)) {
                return [];
            }
        }
        if (! empty($designated_ids)) {
            $others = array_values(array_diff($available, $designated_ids));

            return array_merge($designated_ids, $others);
        }

        return $available;
    }

    /**
     * Tạo Booking Hold + Order nguyên tử trong InnoDB Transaction khóa dòng chống Double Booking.
     *
     * @param  list<int>  $designated_ids
     * @return array{ok: bool, message: string, order_id?: int, order_code?: string, hold_token?: string}
     */
    public static function create_booking_order(
        int $customer_id,
        int $package_id,
        string $game_uid,
        string $work_date,
        int $start_min,
        int $duration_hours,
        array $designated_ids = [],
        int $item_qty = 1,
        string $coupon_code = ''
    ): array {
        global $wpdb;
        $svcTable = DFH_DB::table('services');
        $pkgTable = DFH_DB::table('packages');
        $profTable = DFH_DB::table('escort_profiles');
        $holdsTable = DFH_DB::table('booking_holds');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');

        $pkg = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pkgTable} WHERE id = %d AND is_active = 1", $package_id));
        if (! $pkg) {
            return ['ok' => false, 'message' => 'Gói dịch vụ không tồn tại hoặc đang tạm ngưng.'];
        }
        $svc = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$svcTable} WHERE id = %d", (int) $pkg->service_id));
        $svcType = $svc ? (string) $svc->service_type : 'hourly_escort';

        $duration_hours = max(1, min(8, $duration_hours));
        $item_qty = max(1, min(20, $item_qty));
        $required = (int) $pkg->required_escorts;
        $end_min = $start_min + ($duration_hours * 60);

        if ($required > 0) {
            if (! DFH_Calendar::is_valid_date($work_date)) {
                return ['ok' => false, 'message' => 'Ngày đặt lịch không hợp lệ.'];
            }
            if ($start_min < 0 || $end_min > 1440) {
                return ['ok' => false, 'message' => 'Khung giờ và thời lượng vượt quá 24:00 trong ngày. Vui lòng chọn giờ sớm hơn hoặc giảm thời lượng.'];
            }
            if (DFH_Calendar::is_past_slot($work_date, $start_min)) {
                return ['ok' => false, 'message' => 'Không thể đặt lịch cho ngày hoặc khung giờ trong quá khứ (Asia/Ho_Chi_Minh).'];
            }
        }

        $settings = get_option('dfh_settings', []);
        $commissionRate = (float) ($settings['commission_rate'] ?? 15);
        $holdMins = self::get_hold_minutes();
        $holdSecs = $holdMins * 60;

        self::release_expired_holds();

        $wpdb->query('START TRANSACTION');
        try {
            $selectedEscorts = [];
            $pkgMinTier = (string) ($pkg->min_tier ?? 'tier_b');
            if ($required > 0) {
                $avail = self::find_available_escorts($work_date, $start_min, $end_min, $designated_ids, (int) $pkg->service_id, $pkgMinTier);
                if (count($avail) < $required) {
                    $wpdb->query('ROLLBACK');

                    return ['ok' => false, 'message' => 'Khung giờ đã chọn không còn đủ ' . $required . ' Hộ tống đạt yêu cầu (' . DFH_Escorts::tier_code($pkgMinTier) . '+) khả dụng xuyên suốt ' . $duration_hours . ' giờ (chống đặt trùng lịch 409). Vui lòng chọn giờ khác.'];
                }
                $selectedEscorts = array_slice($avail, 0, $required);
                sort($selectedEscorts);

                // Khóa neo InnoDB theo thứ tự tăng dần user_id ASC (chống Deadlock vòng tròn)
                $inClause = implode(',', array_map('intval', $selectedEscorts));
                $wpdb->get_results("SELECT user_id FROM {$profTable} WHERE user_id IN ({$inClause}) ORDER BY user_id ASC FOR UPDATE");

                // Tái kiểm tra bên trong khóa
                $recheck = self::find_available_escorts($work_date, $start_min, $end_min, $selectedEscorts, (int) $pkg->service_id, $pkgMinTier);
                foreach ($selectedEscorts as $eid) {
                    if (! in_array($eid, $recheck, true)) {
                        $wpdb->query('ROLLBACK');

                        return ['ok' => false, 'message' => 'Lịch Hộ tống vừa được khách khác giữ chỗ. Vui lòng chọn lại khung giờ.'];
                    }
                }
            }

            // Tính giá VND số nguyên chính xác (phụ phí TIER chỉ cộng khi Admin đã cấu hình > 0)
            $multiplier = $svcType === 'hourly_escort' ? $duration_hours : ($svcType === 'red_item' ? $item_qty : 1);
            $subtotal = (int) $pkg->base_price_vnd * $multiplier;
            $designatedSelected = array_values(array_intersect($selectedEscorts, array_map('intval', $designated_ids)));
            $vipCount = count($designatedSelected);
            $tierExtra = 0;
            if (! empty($designatedSelected) && class_exists('DFH_Escorts')) {
                $inDes = implode(',', array_map('intval', $designatedSelected));
                $desTiers = (array) $wpdb->get_col("SELECT tier FROM {$profTable} WHERE user_id IN ({$inDes})");
                foreach ($desTiers as $dt) {
                    $tierExtra += DFH_Escorts::tier_surcharge_vnd((string) $dt) * ($svcType === 'hourly_escort' ? $duration_hours : 1);
                }
            }
            $surcharge = ($vipCount * (int) $pkg->vip_surcharge_vnd * ($svcType === 'hourly_escort' ? $duration_hours : 1)) + $tierExtra;
            $total = $subtotal + $surcharge;
            $commissionBps = (int) round($commissionRate * 100);
            $platformFee = intdiv($subtotal * $commissionBps, 10000);
            $escortPool = max(0, $subtotal - $platformFee);

            $holdToken = 'HLD-' . strtoupper(wp_generate_password(10, false, false));
            $expiresAt = wp_date('Y-m-d H:i:s', time() + $holdSecs);

            if ($required > 0) {
                $wpdb->insert($holdsTable, [
                    'hold_token' => $holdToken,
                    'customer_id' => $customer_id,
                    'package_id' => $pkg->id,
                    'work_date' => $work_date,
                    'start_minute' => $start_min,
                    'end_minute' => $end_min,
                    'duration_hours' => $duration_hours,
                    'escort_ids_json' => wp_json_encode($selectedEscorts),
                    'price_snapshot_json' => wp_json_encode(compact('subtotal', 'surcharge', 'total')),
                    'status' => 'active',
                    'expires_at' => $expiresAt,
                    'created_at' => current_time('mysql'),
                ]);
            }

            $orderCode = 'DF-WP-' . strtoupper(wp_generate_password(6, false, false));
            $wpdb->insert($ordersTable, [
                'order_code' => $orderCode,
                'customer_id' => $customer_id,
                'customer_game_uid' => sanitize_text_field($game_uid),
                'service_id' => (int) $pkg->service_id,
                'package_id' => (int) $pkg->id,
                'work_date' => $required > 0 ? $work_date : null,
                'start_minute' => $required > 0 ? $start_min : null,
                'end_minute' => $required > 0 ? $end_min : null,
                'hold_expires_at' => $expiresAt,
                'duration_hours' => $duration_hours,
                'required_escorts' => $required,
                'subtotal_vnd' => $subtotal,
                'surcharge_vnd' => $surcharge,
                'discount_vnd' => 0,
                'total_vnd' => $total,
                'commission_rate' => $commissionRate,
                'platform_fee_vnd' => $platformFee,
                'escort_pool_vnd' => $escortPool,
                'payment_status' => DFH_Payment_State::UNPAID,
                'service_status' => 'pending_payment',
                'progress_percent' => 0,
                'topup_status' => $required === 0 ? 'pending' : null,
                'created_at' => current_time('mysql'),
            ]);
            $orderId = (int) $wpdb->insert_id;
            DFH_Payment_State::log_transition(null, $orderId, DFH_Payment_State::UNPAID, DFH_Payment_State::UNPAID, $customer_id, 'booking', 'Tạo đơn giữ lịch ' . $holdMins . ' phút (#' . $orderCode . ')');

            $perEscortShare = $required > 0 ? intdiv($escortPool, $required) : 0;
            foreach ($selectedEscorts as $idx => $eid) {
                $isVip = in_array($eid, array_map('intval', $designated_ids), true) ? 1 : 0;
                $wpdb->insert($oeTable, [
                    'order_id' => $orderId,
                    'escort_id' => $eid,
                    'role_in_order' => $idx === 0 ? 'lead' : 'support',
                    'is_vip' => $isVip,
                    'vip_surcharge_vnd' => $isVip ? ((int) $pkg->vip_surcharge_vnd * ($svcType === 'hourly_escort' ? $duration_hours : 1)) : 0,
                    'earning_share_vnd' => $perEscortShare,
                    'assignment_status' => 'assigned',
                    'progress_percent' => 0,
                    'is_ready_for_confirm' => 0,
                    'created_at' => current_time('mysql'),
                ]);
            }

            // Khởi tạo Checklist Safe Box 3x3 đúng phạm vi đơn
            if ($svcType === 'safe_box') {
                $sbTable = DFH_DB::table('safebox_tasks');
                $tasks = [
                    ['CH1', 'Chương 1 · Trinh sát Zero Dam & trích xuất tài liệu'],
                    ['CH1', 'Chương 1 · Hoàn thành 2 chuỗi mục tiêu không tổn thất'],
                    ['CH2', 'Chương 2 · Mở khóa kho tiếp vận Layali Grove'],
                    ['CH2', 'Chương 2 · Trích xuất hộp mã hóa an toàn'],
                    ['CH3', 'Chương 3 · Vượt chốt bảo an Brakkesh'],
                    ['CH4', 'Chương 4 · Hoàn tất chiến dịch Space City mở Safe Box 3×3'],
                ];
                foreach ($tasks as $t) {
                    $wpdb->insert($sbTable, [
                        'order_id' => $orderId,
                        'chapter_code' => $t[0],
                        'title' => $t[1],
                        'status' => 'pending',
                    ]);
                }
            }

            // Khởi tạo bảng theo dõi số lượng vật phẩm Đồ Đỏ
            if ($svcType === 'red_item') {
                $wpdb->insert(DFH_DB::table('red_items'), [
                    'order_id' => $orderId,
                    'item_name' => (string) $pkg->name,
                    'ordered_qty' => $item_qty,
                    'completed_qty' => 0,
                    'unit_price_vnd' => (int) $pkg->base_price_vnd,
                    'updated_at' => current_time('mysql'),
                ]);
            }

            $wpdb->query('COMMIT');
            DFH_DB::audit($customer_id, 'booking.created', 'order', $orderId, 'Tạo đơn #' . $orderCode, ['total_vnd' => $total, 'surcharge_vnd' => $surcharge]);

            $msg = 'Đã giữ chỗ ' . $holdMins . ' phút và tạo đơn #' . $orderCode;
            if (trim($coupon_code) !== '') {
                $cRes = self::apply_coupon($orderId, $customer_id, $coupon_code);
                if ($cRes['ok']) {
                    $msg .= ' · ' . $cRes['message'];
                }
            }

            return ['ok' => true, 'message' => $msg, 'order_id' => $orderId, 'order_code' => $orderCode, 'hold_token' => $holdToken];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi hệ thống khi khóa lịch đặt: ' . $e->getMessage()];
        }
    }

    /**
     * Áp dụng Coupon / Mã giảm giá nguyên tử (FOR UPDATE chống dùng vượt lượt max_uses).
     */
    public static function apply_coupon(int $order_id, int $customer_id, string $raw_code): array
    {
        global $wpdb;
        $code = strtoupper(trim(sanitize_text_field($raw_code)));
        if ($code === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập mã giảm giá.'];
        }

        $ordersTable = DFH_DB::table('orders');
        $couponTable = DFH_DB::table('coupons');

        $wpdb->query('START TRANSACTION');
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", $order_id));
        if (! $order || (int) $order->customer_id !== $customer_id) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không tìm thấy đơn hàng hợp lệ.'];
        }
        if (! DFH_Payment_State::is_payable((string) $order->payment_status)) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không thể áp mã giảm giá cho đơn đã thanh toán, hết hạn hoặc đã hủy.'];
        }
        if ((int) $order->discount_vnd > 0) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Đơn hàng này đã áp dụng mã giảm giá rồi.'];
        }

        $coupon = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$couponTable} WHERE code = %s AND is_active = 1 FOR UPDATE", $code));
        if (! $coupon) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Mã giảm giá không tồn tại hoặc đã bị tắt.'];
        }
        if ($coupon->expires_at && strtotime((string) $coupon->expires_at) < current_time('timestamp')) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Mã giảm giá đã hết hạn sử dụng.'];
        }
        if ((int) $coupon->used_count >= (int) $coupon->max_uses) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Mã giảm giá đã hết lượt sử dụng.'];
        }

        $gross = (int) $order->subtotal_vnd + (int) $order->surcharge_vnd;
        if ($gross < (int) $coupon->min_order_vnd) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Đơn hàng tối thiểu phải đạt ' . DFH_DB::vnd((int) $coupon->min_order_vnd) . ' để dùng mã ' . $code . '.'];
        }

        $discount = $coupon->discount_type === 'percent'
            ? intdiv($gross * min(90, (int) $coupon->discount_value) * 100, 10000)
            : min($gross, (int) $coupon->discount_value);
        $newTotal = max(0, $gross - $discount);

        $meta = json_decode((string) $order->meta_json, true);
        if (! is_array($meta)) {
            $meta = [];
        }
        $meta['coupon_code'] = $code;

        $wpdb->update($ordersTable, [
            'discount_vnd' => $discount,
            'total_vnd' => $newTotal,
            'meta_json' => wp_json_encode($meta),
        ], ['id' => $order->id]);

        // Hủy QR pending cũ có số tiền chưa giảm để Checkout tự tạo mã QR mới khớp số tiền sau giảm giá
        $wpdb->query($wpdb->prepare(
            "UPDATE " . DFH_DB::table('payments') . " SET status = 'cancelled', updated_at = %s WHERE order_id = %d AND status = 'pending'",
            current_time('mysql'),
            (int) $order->id
        ));

        $wpdb->query($wpdb->prepare("UPDATE {$couponTable} SET used_count = used_count + 1 WHERE id = %d", (int) $coupon->id));
        $wpdb->query('COMMIT');

        DFH_DB::audit($customer_id, 'coupon.applied', 'order', (int) $order->id, 'Áp mã ' . $code . ' (-' . DFH_DB::vnd($discount) . ')');

        return ['ok' => true, 'message' => 'Đã áp dụng mã ' . $code . ' — Giảm ' . DFH_DB::vnd($discount) . '! Tổng mới: ' . DFH_DB::vnd($newTotal)];
    }

    /**
     * Cập nhật Checklist từng nhiệm vụ Safe Box 3×3 (khóa phạm vi theo đúng order_id).
     */
    public static function update_safebox_task(int $order_id, int $task_id, int $escort_id, string $status): array
    {
        if (! in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            return ['ok' => false, 'message' => 'Trạng thái nhiệm vụ Safe Box không hợp lệ.'];
        }
        global $wpdb;
        $sbTable = DFH_DB::table('safebox_tasks');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');

        $isAssigned = (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$oeTable} WHERE order_id = %d AND escort_id = %d", $order_id, $escort_id));
        if (! $isAssigned && ! user_can($escort_id, 'dfh_manage_orders')) {
            return ['ok' => false, 'message' => 'Bạn không có quyền cập nhật nhiệm vụ Safe Box của đơn này (403).'];
        }

        $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$sbTable} WHERE id = %d AND order_id = %d", $task_id, $order_id));
        if (! $task) {
            return ['ok' => false, 'message' => 'Nhiệm vụ Safe Box nằm ngoài phạm vi đơn hàng này (422).'];
        }

        $wpdb->update($sbTable, ['status' => $status, 'updated_by' => $escort_id, 'updated_at' => current_time('mysql')], ['id' => $task_id]);

        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$sbTable} WHERE order_id = %d", $order_id));
        $done = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$sbTable} WHERE order_id = %d AND status = 'completed'", $order_id));
        $pct = $total > 0 ? (int) round(($done * 100) / $total) : 0;
        $wpdb->update($ordersTable, ['progress_percent' => $pct], ['id' => $order_id]);

        return ['ok' => true, 'message' => 'Đã cập nhật nhiệm vụ Safe Box (' . $done . '/' . $total . ' — ' . $pct . '%).'];
    }

    /**
     * Cập nhật số lượng vật phẩm Đồ Đỏ (chặn âm và vượt số lượng đặt).
     */
    public static function update_red_item_qty(int $order_id, int $item_id, int $escort_id, int $qty): array
    {
        global $wpdb;
        $riTable = DFH_DB::table('red_items');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');

        $isAssigned = (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$oeTable} WHERE order_id = %d AND escort_id = %d", $order_id, $escort_id));
        if (! $isAssigned && ! user_can($escort_id, 'dfh_manage_orders')) {
            return ['ok' => false, 'message' => 'Không có quyền cập nhật vật phẩm Mua Đồ (403).'];
        }

        $item = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$riTable} WHERE id = %d AND order_id = %d", $item_id, $order_id));
        if (! $item) {
            return ['ok' => false, 'message' => 'Vật phẩm Mua Đồ không thuộc đơn hàng này (422).'];
        }
        if ($qty < 0 || $qty > (int) $item->ordered_qty) {
            return ['ok' => false, 'message' => 'Số lượng phải nằm trong khoảng 0 đến ' . (int) $item->ordered_qty . ' (422).'];
        }

        $wpdb->update($riTable, ['completed_qty' => $qty, 'updated_at' => current_time('mysql')], ['id' => $item_id]);
        $sums = $wpdb->get_row($wpdb->prepare("SELECT SUM(ordered_qty) ord_q, SUM(completed_qty) done_q FROM {$riTable} WHERE order_id = %d", $order_id));
        $pct = ((int) $sums->ord_q > 0) ? (int) round(((int) $sums->done_q * 100) / (int) $sums->ord_q) : 0;
        $wpdb->update($ordersTable, ['progress_percent' => $pct], ['id' => $order_id]);

        return ['ok' => true, 'message' => 'Đã cập nhật tiến độ vật phẩm Mua Đồ: ' . $qty . '/' . (int) $item->ordered_qty . ' (' . $pct . '%).'];
    }

    /**
     * Kéo thả tái phân công / đổi giờ trên Resource Calendar (FOR UPDATE chống Double Booking).
     */
    public static function calendar_reassign_order(int $order_id, int $admin_id, int $target_escort_id, string $new_date, int $new_start_min): array
    {
        global $wpdb;
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $profTable = DFH_DB::table('escort_profiles');

        $wpdb->query('START TRANSACTION');
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", $order_id));
        if (! $order || in_array($order->service_status, ['completed', 'cancelled'], true)) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không thể dời lịch đơn đã hoàn thành hoặc đã hủy.'];
        }

        $durationMins = max(60, ((int) $order->duration_hours) * 60);
        $new_end_min = $new_start_min + $durationMins;

        // Khóa hồ sơ Hộ tống đích & kiểm tra xung đột lịch
        $wpdb->get_row($wpdb->prepare("SELECT user_id FROM {$profTable} WHERE user_id = %d FOR UPDATE", $target_escort_id));
        $conflict = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$oeTable} oe
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE oe.escort_id = %d AND o.id != %d AND o.work_date = %s
               AND o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm')
               AND o.start_minute < %d AND o.end_minute > %d",
            $target_escort_id,
            $order_id,
            $new_date,
            $new_end_min,
            $new_start_min
        ));
        if ($conflict > 0) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Xung đột lịch (409): Hộ tống đích đã có đơn trùng khung giờ ' . $new_date . ' ' . sprintf('%02d:00', intdiv($new_start_min, 60)) . '!'];
        }

        $wpdb->update($ordersTable, ['work_date' => $new_date, 'start_minute' => $new_start_min, 'end_minute' => $new_end_min], ['id' => $order_id]);
        $firstOe = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$oeTable} WHERE order_id = %d ORDER BY id ASC LIMIT 1", $order_id));
        if ($firstOe) {
            $wpdb->update($oeTable, ['escort_id' => $target_escort_id], ['id' => $firstOe->id]);
        } else {
            $wpdb->insert($oeTable, [
                'order_id' => $order_id, 'escort_id' => $target_escort_id, 'role_in_order' => 'lead',
                'earning_share_vnd' => (int) $order->escort_pool_vnd, 'assignment_status' => 'assigned', 'created_at' => current_time('mysql'),
            ]);
        }

        $wpdb->query('COMMIT');
        DFH_DB::audit($admin_id, 'admin.calendar.reassigned', 'order', $order_id, "Dời lịch sang Escort #{$target_escort_id} ({$new_date} " . sprintf('%02d:00', intdiv($new_start_min, 60)) . ')');

        return ['ok' => true, 'message' => 'Đã kéo thả đổi lịch đơn #' . $order->order_code . ' thành công!'];
    }

    /**
     * Payment Sandbox Simulation (đi qua trọn vẹn Webhook ký số HMAC-SHA256 & Payment State Machine, KHÔNG chuyển tiền thật).
     */
    public static function simulate_payment(int $order_id, int $actor_id, string $scenario, string $gateway = 'sandbox', ?int $override_amount = null, bool $bad_signature = false): array
    {
        $res = DFH_Payment_Service::simulate_sandbox_webhook($order_id, $actor_id, $gateway, $scenario, $override_amount, $bad_signature);

        return ['ok' => $res['ok'], 'message' => $res['message'], 'code' => $res['code']];
    }

    /**
     * Chuyển trạng thái thực thi đơn hàng & chuẩn bị thu nhập pending khi hoàn thành.
     */
    public static function transition_order(int $order_id, int $actor_id, string $action, array $data = []): array
    {
        global $wpdb;
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $earnTable = DFH_DB::table('earnings');
        $profTable = DFH_DB::table('escort_profiles');

        $wpdb->query('START TRANSACTION');
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", $order_id));
        if (! $order) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không tìm thấy đơn hàng.'];
        }

        $isAdmin = user_can($actor_id, 'dfh_manage_orders');
        $isCustomer = (int) $order->customer_id === $actor_id;
        $escortRow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$oeTable} WHERE order_id = %d AND escort_id = %d", $order_id, $actor_id));
        $isEscort = (bool) $escortRow;
        $now = current_time('mysql');

        if ($action === 'accept_order') {
            if ($order->payment_status !== 'paid') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Chỉ có thể nhận đơn đã xác nhận thanh toán (422).'];
            }
            if (! in_array($order->service_status, ['awaiting_assignment', 'assigned'], true)) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Đơn không còn ở trạng thái chờ nhận (409).'];
            }
            $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE user_id = %d FOR UPDATE", $actor_id));
            if (! $prof || ($prof->status ?? 'active') !== 'active' || ! empty($prof->deleted_at) || (int) $prof->is_accepting_orders !== 1) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Hồ sơ Hộ tống chưa sẵn sàng nhận đơn (403).'];
            }
            if (! empty($order->package_id) && class_exists('DFH_Escorts')) {
                $pkgMinTier = (string) ($wpdb->get_var($wpdb->prepare('SELECT min_tier FROM ' . DFH_DB::table('packages') . ' WHERE id = %d', (int) $order->package_id)) ?: DFH_Escorts::TIER_B);
                if (DFH_Escorts::tier_rank((string) $prof->tier) < DFH_Escorts::tier_rank($pkgMinTier)) {
                    $wpdb->query('ROLLBACK');

                    return ['ok' => false, 'message' => 'Gói dịch vụ yêu cầu cấp tối thiểu ' . DFH_Escorts::tier_code($pkgMinTier) . ' (403).'];
                }
            }
            if ((int) $order->service_id > 0 && ! DFH_Calendar::escort_supports_service($prof, (int) $order->service_id)) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Hồ sơ của bạn chưa bật hỗ trợ dịch vụ này (403).'];
            }
            if (! empty($order->work_date) && $order->start_minute !== null && $order->end_minute !== null) {
                $hasSched = (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM ' . DFH_DB::table('escort_schedules') . " WHERE escort_id = %d AND work_date = %s AND status = 'available' AND start_minute <= %d AND end_minute >= %d",
                    $actor_id,
                    (string) $order->work_date,
                    (int) $order->start_minute,
                    (int) $order->end_minute
                ));
                $isDayOff = (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM ' . DFH_DB::table('escort_days_off') . ' WHERE escort_id = %d AND off_date = %s AND (is_full_day = 1 OR (start_minute < %d AND end_minute > %d))',
                    $actor_id,
                    (string) $order->work_date,
                    (int) $order->end_minute,
                    (int) $order->start_minute
                ));
                $conflict = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$oeTable} oe INNER JOIN {$ordersTable} o ON o.id = oe.order_id
                     WHERE oe.escort_id = %d AND o.id != %d AND o.work_date = %s
                       AND o.service_status IN ('pending_payment','awaiting_assignment','assigned','vip_pending','in_progress','paused','awaiting_confirm')
                       AND o.start_minute < %d AND o.end_minute > %d",
                    $actor_id,
                    $order_id,
                    (string) $order->work_date,
                    (int) $order->end_minute,
                    (int) $order->start_minute
                ));
                $holdConflict = false;
                $activeHolds = (array) $wpdb->get_results($wpdb->prepare(
                    'SELECT escort_ids_json FROM ' . DFH_DB::table('booking_holds') . " WHERE work_date = %s AND status = 'active' AND expires_at > %s AND start_minute < %d AND end_minute > %d AND customer_id != %d",
                    (string) $order->work_date,
                    $now,
                    (int) $order->end_minute,
                    (int) $order->start_minute,
                    (int) $order->customer_id
                ));
                foreach ($activeHolds as $ah) {
                    $hIds = json_decode((string) $ah->escort_ids_json, true);
                    if (is_array($hIds) && in_array($actor_id, array_map('intval', $hIds), true)) {
                        $holdConflict = true;
                        break;
                    }
                }
                if ($hasSched === 0 || $isDayOff > 0 || $conflict > 0 || $holdConflict) {
                    $wpdb->query('ROLLBACK');

                    return ['ok' => false, 'message' => 'Khung giờ đơn hàng ngoài lịch làm việc, trùng ngày nghỉ hoặc bị trùng lịch của bạn (409).'];
                }
            }
            if ($escortRow) {
                $wpdb->update($oeTable, ['assignment_status' => 'accepted'], ['id' => (int) $escortRow->id]);
            } else {
                $curCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$oeTable} WHERE order_id = %d AND assignment_status = 'accepted'", $order_id));
                if ($curCnt >= max(1, (int) $order->required_escorts)) {
                    $wpdb->query('ROLLBACK');

                    return ['ok' => false, 'message' => 'Đơn hàng này đã đủ Hộ tống nhận (409).'];
                }
                $share = intdiv((int) $order->escort_pool_vnd, max(1, (int) $order->required_escorts));
                $wpdb->insert($oeTable, [
                    'order_id' => $order_id,
                    'escort_id' => $actor_id,
                    'role_in_order' => $curCnt === 0 ? 'lead' : 'wingman',
                    'is_vip' => 0,
                    'vip_surcharge_vnd' => 0,
                    'earning_share_vnd' => $share,
                    'assignment_status' => 'accepted',
                    'created_at' => $now,
                ]);
            }
            $acceptedCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$oeTable} WHERE order_id = %d AND assignment_status = 'accepted'", $order_id));
            if ($acceptedCnt >= max(1, (int) $order->required_escorts)) {
                $wpdb->update($ordersTable, ['service_status' => 'assigned'], ['id' => $order_id]);
                DFH_DB::notify((int) $order->customer_id, 'Đơn #' . $order->order_code . ' đã có Hộ tống nhận (Chưa thực hiện)', 'Hộ tống ' . $prof->callsign . ' đã xác nhận nhận đơn. Dịch vụ sẽ bắt đầu đúng giờ hẹn.', DFH_Roles_Auth::page_url('customer-dashboard'));
            }
            $wpdb->update($profTable, ['last_assigned_at' => $now], ['user_id' => $actor_id]);
        } elseif ($action === 'start') {
            if (! $isEscort) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Bạn không phải Hộ tống được phân công đơn này (403).'];
            }
            $startCheck = self::can_start_order_now($order);
            if (! $startCheck['allowed']) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => $startCheck['reason']];
            }
            $svcType = (string) ($wpdb->get_var($wpdb->prepare('SELECT service_type FROM ' . DFH_DB::table('services') . ' WHERE id = %d', (int) $order->service_id)) ?: '');
            $startUpdate = [
                'service_status' => 'in_progress',
                'started_at' => $now,
            ];
            if ($svcType !== 'hourly_escort') {
                $startUpdate['progress_percent'] = max(5, (int) $order->progress_percent);
            }
            $wpdb->update($ordersTable, $startUpdate, ['id' => $order_id]);
            DFH_DB::notify((int) $order->customer_id, 'Đơn #' . $order->order_code . ' đang thực hiện', 'Hộ tống đã bắt đầu thực hiện dịch vụ của bạn.', DFH_Roles_Auth::page_url('customer-dashboard'));
        } elseif ($action === 'escort_complete') {
            if (! $isEscort) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Bạn không phải Hộ tống được phân công đơn này (403).'];
            }
            if ($order->payment_status !== 'paid') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không thể hoàn thành đơn chưa xác nhận thanh toán (422).'];
            }
            if ($order->service_status === 'completed') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Đơn hàng này đã hoàn thành trước đó (409).'];
            }
            if ($order->service_status !== 'in_progress') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Chỉ có thể hoàn thành đơn đang ở trạng thái Đang thực hiện (409).'];
            }
            if (empty($data['confirmed_complete'])) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Vui lòng xác nhận hoàn thành đơn hàng trước khi ghi nhận (422).'];
            }

            $wpdb->update($ordersTable, [
                'service_status' => 'completed',
                'progress_percent' => 100,
                'completed_at' => $now,
                'confirmed_by' => $actor_id,
            ], ['id' => $order_id]);
            $wpdb->update($oeTable, [
                'progress_percent' => 100,
                'is_ready_for_confirm' => 1,
            ], ['order_id' => $order_id]);

            self::record_order_earnings_idempotent($order, $now);
            DFH_DB::notify(
                (int) $order->customer_id,
                'Đơn #' . $order->order_code . ' đã hoàn thành',
                'Hộ tống đã hoàn thành dịch vụ của bạn. Bạn có thể gửi đánh giá trải nghiệm trong mục Đơn hàng.',
                DFH_Roles_Auth::page_url('customer-dashboard')
            );
        } elseif ($action === 'pause') {
            if (! $isEscort || $order->service_status !== 'in_progress') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không thể tạm dừng ở trạng thái hiện tại.'];
            }
            $reason = sanitize_text_field((string) ($data['reason'] ?? 'Tạm nghỉ thực địa'));
            $wpdb->update($ordersTable, ['service_status' => 'paused', 'paused_at' => $now, 'pause_reason' => $reason], ['id' => $order_id]);
        } elseif ($action === 'resume') {
            if ((! $isEscort && ! $isAdmin) || ! in_array($order->service_status, ['paused', 'disputed'], true)) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không thể tiếp tục ở trạng thái hiện tại.'];
            }
            $extraPaused = $order->paused_at ? max(0, strtotime($now) - strtotime((string) $order->paused_at)) : 0;
            $wpdb->update($ordersTable, [
                'service_status' => 'in_progress',
                'paused_at' => null,
                'paused_seconds' => (int) $order->paused_seconds + $extraPaused,
            ], ['id' => $order_id]);
        } elseif ($action === 'progress') {
            if (! $isEscort || $order->service_status !== 'in_progress') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Chỉ Hộ tống đang thực hiện mới được cập nhật tiến độ.'];
            }
            $pct = max(0, min(100, (int) ($data['progress_percent'] ?? 50)));
            $wpdb->update($oeTable, ['progress_percent' => $pct, 'is_ready_for_confirm' => $pct >= 100 ? 1 : 0], ['id' => $escortRow->id]);
            $avg = (int) round((float) $wpdb->get_var($wpdb->prepare("SELECT AVG(progress_percent) FROM {$oeTable} WHERE order_id = %d", $order_id)));
            $wpdb->update($ordersTable, ['progress_percent' => $avg], ['id' => $order_id]);
        } elseif ($action === 'request_confirm') {
            if (! $isEscort || $order->service_status !== 'in_progress') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Đơn không ở trạng thái đang thực hiện.'];
            }
            $wpdb->update($oeTable, ['progress_percent' => 100, 'is_ready_for_confirm' => 1], ['id' => $escortRow->id]);
            $notReady = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$oeTable} WHERE order_id = %d AND is_ready_for_confirm = 0", $order_id));
            if ($notReady > 0) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Còn ' . $notReady . ' Hộ tống trong đội hình chưa xác nhận sẵn sàng nghiệm thu.'];
            }
            $wpdb->update($ordersTable, ['service_status' => 'awaiting_confirm', 'progress_percent' => 100, 'awaiting_confirm_at' => $now], ['id' => $order_id]);
            DFH_DB::notify((int) $order->customer_id, 'Đơn #' . $order->order_code . ' chờ nghiệm thu', 'Hộ tống đã hoàn thành, vui lòng xác nhận nghiệm thu.', DFH_Roles_Auth::page_url('customer-dashboard'));
        } elseif ($action === 'confirm_complete' || $action === 'admin_force_complete') {
            if ($order->service_status === 'completed') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Đơn hàng này đã hoàn thành trước đó (409).'];
            }
            if ($action === 'confirm_complete' && (! $isCustomer || $order->service_status !== 'awaiting_confirm')) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Chỉ chủ đơn hàng mới được nghiệm thu khi đơn ở trạng thái Chờ nghiệm thu (403/409).'];
            }
            if ($action === 'admin_force_complete' && (! $isAdmin || $order->payment_status !== 'paid')) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Chỉ Admin đã 2FA mới được duyệt hoàn thành ngoại lệ đơn đã thanh toán.'];
            }

            $wpdb->update($ordersTable, [
                'service_status' => 'completed',
                'progress_percent' => 100,
                'completed_at' => $now,
                'confirmed_by' => $actor_id,
            ], ['id' => $order_id]);

            self::record_order_earnings_idempotent($order, $now);
        } elseif ($action === 'reject_dispute') {
            if (! $isCustomer || $order->service_status !== 'awaiting_confirm') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không thể mở tranh chấp ở trạng thái hiện tại.'];
            }
            $wpdb->update($ordersTable, ['service_status' => 'disputed', 'admin_note' => sanitize_textarea_field((string) ($data['reason'] ?? 'Khách hàng từ chối nghiệm thu'))], ['id' => $order_id]);
        } elseif ($action === 'admin_cancel') {
            if (! $isAdmin) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không có quyền hủy ngoại lệ.'];
            }
            $wpdb->update($ordersTable, ['service_status' => 'cancelled', 'admin_note' => sanitize_textarea_field((string) ($data['reason'] ?? 'Admin hủy ngoại lệ'))], ['id' => $order_id]);
            if (class_exists('DFH_Catalog')) {
                DFH_Catalog::release_order_inventory($order_id);
            }
        } else {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Hành động không hợp lệ.'];
        }

        $wpdb->query('COMMIT');
        DFH_DB::audit($actor_id, 'order.' . $action, 'order', $order_id, sanitize_text_field((string) ($data['reason'] ?? '')));

        return ['ok' => true, 'message' => 'Đã cập nhật trạng thái đơn #' . $order->order_code . ' thành công.'];
    }

    /**
     * Admin duyệt thu nhập pending -> available (khóa dòng ví, chỉ duyệt khi đơn đã hoàn thành & không bị hoàn tiền).
     */
    public static function release_earning(int $earning_id, int $admin_id): array
    {
        if (! user_can($admin_id, 'dfh_approve_payouts') && ! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền quyết toán thu nhập (403).'];
        }
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return ['ok' => false, 'message' => 'Bắt buộc xác thực Admin 2FA TOTP trước khi quyết toán thu nhập (403).'];
        }

        global $wpdb;
        $earnTable = DFH_DB::table('earnings');
        $profTable = DFH_DB::table('escort_profiles');
        $ordersTable = DFH_DB::table('orders');

        $wpdb->query('START TRANSACTION');
        $e = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$earnTable} WHERE id = %d FOR UPDATE", $earning_id));
        if (! $e || $e->status !== 'pending') {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Khoản thu nhập không ở trạng thái chờ duyệt.'];
        }

        $order = $wpdb->get_row($wpdb->prepare("SELECT service_status, payment_status FROM {$ordersTable} WHERE id = %d FOR UPDATE", (int) $e->order_id));
        if (! $order || $order->service_status !== 'completed') {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không thể ghi nhận thu nhập khả dụng khi đơn chưa hoàn thành hoặc chưa được nghiệm thu.'];
        }
        if (in_array($order->payment_status, [DFH_Payment_State::REFUNDED, DFH_Payment_State::REFUND_PENDING], true)) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Đơn hàng đang chờ hoàn tiền hoặc đã hoàn tiền toàn phần — không thể quyết toán thu nhập.'];
        }

        $wpdb->get_row($wpdb->prepare("SELECT id FROM {$profTable} WHERE user_id = %d FOR UPDATE", $e->escort_id));
        $wpdb->update($earnTable, ['status' => 'available', 'available_at' => current_time('mysql')], ['id' => $e->id]);
        $wpdb->query($wpdb->prepare(
            "UPDATE {$profTable} SET wallet_balance_vnd = wallet_balance_vnd + %d, wallet_pending_vnd = GREATEST(0, wallet_pending_vnd - %d) WHERE user_id = %d",
            (int) $e->net_earning_vnd,
            (int) $e->net_earning_vnd,
            (int) $e->escort_id
        ));
        $wpdb->query('COMMIT');

        DFH_DB::audit($admin_id, 'admin.earning.released', 'earning', $earning_id, 'Quyết toán thu nhập sang ví khả dụng');
        DFH_DB::notify((int) $e->escort_id, 'Thu nhập đã khả dụng', 'Khoản ' . DFH_DB::vnd((int) $e->net_earning_vnd) . ' đã cộng vào số dư khả dụng.', DFH_Roles_Auth::page_url('escort-dashboard'));

        return ['ok' => true, 'message' => 'Đã quyết toán ' . DFH_DB::vnd((int) $e->net_earning_vnd) . ' vào ví khả dụng.'];
    }

    /**
     * Escort yêu cầu rút tiền Sandbox (khóa dòng ví chống rút quá số dư).
     */
    public static function request_payout(int $escort_id, int $amount_vnd): array
    {
        global $wpdb;
        $settings = get_option('dfh_settings', []);
        $minPayout = (int) ($settings['min_payout_vnd'] ?? 100000);
        if ($amount_vnd < $minPayout) {
            return ['ok' => false, 'message' => 'Số tiền rút tối thiểu là ' . DFH_DB::vnd($minPayout)];
        }

        $profTable = DFH_DB::table('escort_profiles');
        $payoutTable = DFH_DB::table('payouts');

        $wpdb->query('START TRANSACTION');
        $prof = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$profTable} WHERE user_id = %d FOR UPDATE", $escort_id));
        if (! $prof || (int) $prof->wallet_balance_vnd < $amount_vnd) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Số dư khả dụng không đủ để tạo lệnh rút tiền.'];
        }

        $wpdb->query($wpdb->prepare("UPDATE {$profTable} SET wallet_balance_vnd = wallet_balance_vnd - %d WHERE user_id = %d", $amount_vnd, $escort_id));
        $code = 'PO-WP-' . strtoupper(wp_generate_password(6, false, false));
        $wpdb->insert($payoutTable, [
            'payout_code' => $code,
            'escort_id' => $escort_id,
            'amount_vnd' => $amount_vnd,
            'net_amount_vnd' => $amount_vnd,
            'bank_snapshot_json' => wp_json_encode([
                'bank_name' => $prof->bank_name ?: 'Ngân hàng (Sandbox)',
                'account_number' => $prof->bank_account_number ?: '0000009999',
                'account_holder' => $prof->bank_account_holder ?: $prof->callsign,
            ]),
            'status' => 'pending',
            'created_at' => current_time('mysql'),
        ]);
        $pid = (int) $wpdb->insert_id;
        $wpdb->query('COMMIT');

        DFH_DB::audit($escort_id, 'escort.payout.requested', 'payout', $pid, 'Tạo yêu cầu rút tiền Sandbox #' . $code);

        return ['ok' => true, 'message' => 'Đã tạo yêu cầu rút tiền Sandbox #' . $code . ' (' . DFH_DB::vnd($amount_vnd) . ').'];
    }

    /**
     * Admin xử lý Payout Sandbox (approve | paid_sandbox | reject). Giữ ở Sandbox cho đến khi có nhà cung cấp hợp lệ & phê duyệt.
     */
    public static function decide_payout(int $payout_id, int $admin_id, string $decision, string $reason = ''): array
    {
        if (! user_can($admin_id, 'dfh_approve_payouts') && ! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền duyệt rút tiền (403).'];
        }
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return ['ok' => false, 'message' => 'Bắt buộc xác thực Admin 2FA TOTP trước khi xử lý rút tiền (403).'];
        }

        global $wpdb;
        $payoutTable = DFH_DB::table('payouts');
        $profTable = DFH_DB::table('escort_profiles');

        $wpdb->query('START TRANSACTION');
        $p = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payoutTable} WHERE id = %d FOR UPDATE", $payout_id));
        if (! $p || ! in_array($p->status, ['pending', 'approved'], true)) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Yêu cầu rút tiền không thể xử lý ở trạng thái hiện tại.'];
        }

        if ($decision === 'approve') {
            $wpdb->update($payoutTable, ['status' => 'approved', 'reviewed_by' => $admin_id], ['id' => $p->id]);
        } elseif ($decision === 'paid_sandbox') {
            $ref = 'SANDBOX-PO-' . strtoupper(wp_generate_password(8, false, false));
            $wpdb->update($payoutTable, ['status' => 'paid', 'reviewed_by' => $admin_id, 'transfer_ref' => $ref, 'paid_at' => current_time('mysql')], ['id' => $p->id]);
            DFH_DB::notify((int) $p->escort_id, 'Đã giải ngân Sandbox #' . $p->payout_code, 'Mã tham chiếu: ' . $ref, DFH_Roles_Auth::page_url('escort-dashboard'));
        } elseif ($decision === 'reject') {
            $wpdb->update($payoutTable, ['status' => 'rejected', 'reviewed_by' => $admin_id, 'reject_reason' => sanitize_text_field($reason ?: 'Từ chối đối soát')], ['id' => $p->id]);
            $wpdb->query($wpdb->prepare("UPDATE {$profTable} SET wallet_balance_vnd = wallet_balance_vnd + %d WHERE user_id = %d", (int) $p->amount_vnd, (int) $p->escort_id));
            DFH_DB::notify((int) $p->escort_id, 'Từ chối rút tiền #' . $p->payout_code, 'Đã hoàn lại ' . DFH_DB::vnd((int) $p->amount_vnd) . ' vào ví khả dụng.', DFH_Roles_Auth::page_url('escort-dashboard'));
        } else {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Quyết định không hợp lệ.'];
        }

        $wpdb->query('COMMIT');
        DFH_DB::audit($admin_id, 'admin.payout.' . $decision, 'payout', $payout_id, $reason);

        return ['ok' => true, 'message' => 'Đã xử lý lệnh rút tiền #' . $p->payout_code . ' (' . strtoupper($decision) . ').'];
    }

    /**
     * Xử lý toàn bộ form hành động phía Frontend (Booking, Payment, Mission, Chat, Review, Ticket, Schedule, Payout).
     */
    public static function handle_frontend_actions(): void
    {
        if (empty($_POST['dfh_action']) || ! is_user_logged_in()) {
            return;
        }
        $action = sanitize_key((string) $_POST['dfh_action']);
        if (empty($_POST['_dfh_nonce']) || ! wp_verify_nonce((string) $_POST['_dfh_nonce'], 'dfh_' . $action)) {
            wp_die('Phiên làm việc không hợp lệ (CSRF check failed).', 'Lỗi bảo mật', ['response' => 403]);
        }

        global $wpdb;
        $uid = get_current_user_id();
        $role = DFH_Roles_Auth::get_user_dfh_role();
        $defaultDash = $role === 'escort' ? DFH_Roles_Auth::page_url('escort-dashboard') : DFH_Roles_Auth::page_url('customer-dashboard');
        $redirect = wp_get_referer() ?: $defaultDash;

        if ($action === 'create_booking') {
            $res = self::create_booking_order(
                $uid,
                (int) ($_POST['package_id'] ?? 0),
                sanitize_text_field((string) ($_POST['game_uid'] ?? 'UID-PLAYER')),
                sanitize_text_field((string) ($_POST['work_date'] ?? DFH_Calendar::today_vn())),
                (int) ($_POST['start_minute'] ?? 1080),
                (int) ($_POST['duration_hours'] ?? 2),
                array_map('intval', (array) ($_POST['designated_escorts'] ?? [])),
                (int) ($_POST['item_qty'] ?? 1),
                sanitize_text_field((string) ($_POST['coupon_code'] ?? ''))
            );
            if ($res['ok']) {
                $checkout = add_query_arg('order_id', (int) $res['order_id'], DFH_Roles_Auth::page_url('thanh-toan'));
                wp_safe_redirect(add_query_arg('dfh_ok', urlencode($res['message']), $checkout));
                exit;
            }
            wp_safe_redirect(add_query_arg('dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'buy_item') {
            $res = DFH_Catalog::create_item_purchase_order(
                $uid,
                (int) ($_POST['item_id'] ?? 0),
                (int) ($_POST['item_qty'] ?? 1),
                sanitize_text_field((string) ($_POST['game_uid'] ?? '')),
                sanitize_text_field((string) ($_POST['coupon_code'] ?? ''))
            );
            if ($res['ok']) {
                $checkout = add_query_arg('order_id', (int) $res['order_id'], DFH_Roles_Auth::page_url('thanh-toan'));
                wp_safe_redirect(add_query_arg('dfh_ok', urlencode($res['message']), $checkout));
                exit;
            }
            wp_safe_redirect(add_query_arg('dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'book_safebox') {
            $res = DFH_Catalog::create_safebox_order(
                $uid,
                sanitize_key((string) ($_POST['safebox_mode'] ?? 'chapters')),
                array_map('intval', (array) ($_POST['chapter_ids'] ?? [])),
                sanitize_text_field((string) ($_POST['game_uid'] ?? '')),
                sanitize_text_field((string) ($_POST['coupon_code'] ?? ''))
            );
            if ($res['ok']) {
                $checkout = add_query_arg('order_id', (int) $res['order_id'], DFH_Roles_Auth::page_url('thanh-toan'));
                wp_safe_redirect(add_query_arg('dfh_ok', urlencode($res['message']), $checkout));
                exit;
            }
            wp_safe_redirect(add_query_arg('dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'buy_topup') {
            $res = DFH_Catalog::create_topup_order(
                $uid,
                (int) ($_POST['package_id'] ?? 0),
                sanitize_text_field((string) ($_POST['game_uid'] ?? '')),
                sanitize_text_field((string) ($_POST['coupon_code'] ?? ''))
            );
            if ($res['ok']) {
                $checkout = add_query_arg('order_id', (int) $res['order_id'], DFH_Roles_Auth::page_url('thanh-toan'));
                wp_safe_redirect(add_query_arg('dfh_ok', urlencode($res['message']), $checkout));
                exit;
            }
            wp_safe_redirect(add_query_arg('dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'apply_coupon') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $res = self::apply_coupon($orderId, $uid, (string) ($_POST['coupon_code'] ?? ''));
            $checkoutUrl = add_query_arg('order_id', $orderId, DFH_Roles_Auth::page_url('thanh-toan'));
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $checkoutUrl));
            exit;
        }

        if ($action === 'update_safebox_task') {
            $res = self::update_safebox_task((int) ($_POST['order_id'] ?? 0), (int) ($_POST['task_id'] ?? 0), $uid, sanitize_key((string) ($_POST['task_status'] ?? 'pending')));
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'update_red_item_qty') {
            $res = self::update_red_item_qty((int) ($_POST['order_id'] ?? 0), (int) ($_POST['item_id'] ?? 0), $uid, (int) ($_POST['completed_qty'] ?? 0));
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'initiate_payment') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $gateway = sanitize_key((string) ($_POST['gateway'] ?? 'sandbox'));
            $idem = sanitize_text_field((string) ($_POST['idempotency_key'] ?? ''));
            $res = DFH_Payment_Service::initiate_payment($orderId, $uid, $gateway, $idem);
            $checkoutUrl = add_query_arg(['order_id' => $orderId, 'gateway' => $gateway], DFH_Roles_Auth::page_url('thanh-toan'));
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $checkoutUrl));
            exit;
        }

        if ($action === 'simulate_payment') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $gateway = sanitize_key((string) ($_POST['gateway'] ?? 'sandbox'));
            $scenario = sanitize_key((string) ($_POST['scenario'] ?? 'paid'));
            $isAdminActor = current_user_can('dfh_manage_orders') || current_user_can('manage_options');
            $overrideAmount = ($isAdminActor && isset($_POST['override_amount']) && $_POST['override_amount'] !== '') ? (int) $_POST['override_amount'] : null;
            $badSig = $isAdminActor && ! empty($_POST['bad_signature']);
            $res = self::simulate_payment($orderId, $uid, $scenario, $gateway, $overrideAmount, $badSig);
            $target = ($res['ok'] && $scenario === 'paid')
                ? DFH_Roles_Auth::page_url('customer-dashboard')
                : add_query_arg(['order_id' => $orderId, 'gateway' => $gateway], DFH_Roles_Auth::page_url('thanh-toan'));
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $target));
            exit;
        }

        if ($action === 'cancel_unpaid_order') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $ordersTable = DFH_DB::table('orders');
            $payTable = DFH_DB::table('payments');
            $wpdb->query('START TRANSACTION');
            $ord = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d AND customer_id = %d FOR UPDATE", $orderId, $uid));
            if ($ord && DFH_Payment_State::is_payable((string) $ord->payment_status)) {
                $old = (string) $ord->payment_status;
                $wpdb->update($ordersTable, ['payment_status' => DFH_Payment_State::CANCELLED, 'service_status' => 'cancelled'], ['id' => $orderId]);
                $wpdb->query($wpdb->prepare("UPDATE {$payTable} SET status = 'cancelled', updated_at = %s WHERE order_id = %d AND status IN ('unpaid','pending','failed')", current_time('mysql'), $orderId));
                if (class_exists('DFH_Catalog')) {
                    DFH_Catalog::release_order_inventory($orderId);
                }
                if (! empty($ord->work_date) && $ord->start_minute !== null && $ord->end_minute !== null) {
                    $wpdb->query($wpdb->prepare(
                        'UPDATE ' . DFH_DB::table('booking_holds') . " SET status = 'cancelled' WHERE customer_id = %d AND work_date = %s AND start_minute = %d AND end_minute = %d AND status = 'active'",
                        $uid,
                        (string) $ord->work_date,
                        (int) $ord->start_minute,
                        (int) $ord->end_minute
                    ));
                }
                DFH_Payment_State::log_transition(null, $orderId, $old, DFH_Payment_State::CANCELLED, $uid, 'checkout', 'Khách hàng chủ động hủy đơn chưa thanh toán & giải phóng lịch');
                $wpdb->query('COMMIT');
                DFH_DB::audit($uid, 'order.cancelled_by_customer', 'order', $orderId, 'Hủy đơn chưa thanh toán #' . $ord->order_code);
                wp_safe_redirect(add_query_arg('dfh_ok', urlencode('Đã hủy đơn #' . $ord->order_code . ' và giải phóng lịch Hộ tống.'), DFH_Roles_Auth::page_url('customer-dashboard')));
                exit;
            }
            $wpdb->query('ROLLBACK');
            wp_safe_redirect(add_query_arg('dfh_err', urlencode('Không thể hủy đơn ở trạng thái hiện tại.'), $redirect));
            exit;
        }

        if ($action === 'request_refund') {
            $res = DFH_Payment_Service::request_refund(
                (int) ($_POST['order_id'] ?? 0),
                $uid,
                sanitize_key((string) ($_POST['refund_type'] ?? 'full')),
                max(0, (int) ($_POST['refund_amount_vnd'] ?? 0)),
                (string) ($_POST['reason'] ?? ''),
                sanitize_text_field((string) ($_POST['idempotency_key'] ?? ''))
            );
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), DFH_Roles_Auth::page_url('customer-dashboard')));
            exit;
        }

        if ($action === 'order_transition') {
            $transition = sanitize_key((string) ($_POST['transition'] ?? ''));
            $res = self::transition_order(
                (int) ($_POST['order_id'] ?? 0),
                $uid,
                $transition,
                [
                    'progress_percent' => (int) ($_POST['progress_percent'] ?? 50),
                    'reason' => sanitize_text_field((string) ($_POST['reason'] ?? '')),
                    'confirmed_complete' => ! empty($_POST['confirmed_complete']) ? '1' : '',
                ]
            );
            $targetUrl = $redirect;
            if ($res['ok'] && str_contains($redirect, 'escort-dashboard')) {
                $tabAfter = match ($transition) {
                    'accept_order' => 'not_started',
                    'start', 'resume' => 'in_progress',
                    'escort_complete' => 'completed',
                    default => '',
                };
                if ($tabAfter !== '') {
                    $targetUrl = add_query_arg('esc_tab', $tabAfter, remove_query_arg(['dfh_ok', 'dfh_err', 'esc_tab'], $redirect));
                }
            }
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $targetUrl));
            exit;
        }

        if ($action === 'upload_evidence' && ! empty($_FILES['evidence_file']['tmp_name'])) {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $isAssigned = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . DFH_DB::table('order_escorts') . ' WHERE order_id = %d AND escort_id = %d', $orderId, $uid));
            if ($isAssigned === 0 && ! current_user_can('dfh_manage_orders')) {
                wp_safe_redirect(add_query_arg('dfh_err', urlencode('Không có quyền tải minh chứng cho đơn này (403).'), $redirect));
                exit;
            }
            $file = $_FILES['evidence_file'];
            $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($file['tmp_name']);
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || (int) $file['size'] > 5 * 1024 * 1024 || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || @getimagesize($file['tmp_name']) === false) {
                wp_safe_redirect(add_query_arg('dfh_err', urlencode('Ảnh minh chứng không hợp lệ (chỉ JPG/PNG/WEBP <= 5MB).'), $redirect));
                exit;
            }
            $uploadDir = wp_upload_dir();
            $evDir = trailingslashit($uploadDir['basedir']) . 'dfh-private-evidence';
            wp_mkdir_p($evDir);
            $safeName = 'ev-' . $orderId . '-' . wp_generate_password(12, false, false) . '.' . $ext;
            move_uploaded_file($file['tmp_name'], $evDir . '/' . $safeName);
            $wpdb->insert(DFH_DB::table('order_evidence'), [
                'order_id' => $orderId,
                'uploaded_by' => $uid,
                'file_path' => $safeName,
                'caption' => sanitize_text_field((string) ($_POST['caption'] ?? 'Minh chứng hoàn thành')),
                'created_at' => current_time('mysql'),
            ]);
            wp_safe_redirect(add_query_arg('dfh_ok', urlencode('Đã tải ảnh minh chứng vào bộ nhớ riêng tư.'), $redirect));
            exit;
        }

        if ($action === 'send_message') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $body = sanitize_textarea_field((string) ($_POST['body'] ?? ''));
            $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d', $orderId));
            $isEscort = (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . DFH_DB::table('order_escorts') . ' WHERE order_id = %d AND escort_id = %d', $orderId, $uid));
            if ($order && ($isEscort || (int) $order->customer_id === $uid || current_user_can('dfh_manage_orders')) && $body !== '') {
                $isInternal = current_user_can('dfh_manage_orders') && ! empty($_POST['is_internal_note']) ? 1 : 0;
                $wpdb->insert(DFH_DB::table('messages'), [
                    'order_id' => $orderId,
                    'sender_id' => $uid,
                    'body' => $body,
                    'is_internal_note' => $isInternal,
                    'created_at' => current_time('mysql'),
                ]);
                wp_safe_redirect(add_query_arg('dfh_ok', urlencode('Đã gửi tin nhắn.'), $redirect));
                exit;
            }
        }

        if ($action === 'save_schedule') {
            $workDate = sanitize_text_field((string) ($_POST['work_date'] ?? DFH_Calendar::today_vn()));
            $startMin = ! empty($_POST['start_time'])
                ? DFH_Calendar::parse_time_to_minute((string) $_POST['start_time'])
                : (int) ($_POST['start_minute'] ?? 480);
            $endMin = ! empty($_POST['end_time'])
                ? DFH_Calendar::parse_time_to_minute((string) $_POST['end_time'])
                : (int) ($_POST['end_minute'] ?? 1320);
            $repeatWeekly = ! empty($_POST['repeat_weekly']);
            $repeatWeeks = (int) ($_POST['repeat_weeks'] ?? 4);
            $weekdays = array_map('intval', (array) ($_POST['weekdays'] ?? []));

            $res = DFH_Calendar::register_escort_schedule($uid, $workDate, $startMin, $endMin, $repeatWeekly, $repeatWeeks, $weekdays);
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'delete_schedule') {
            $res = DFH_Calendar::delete_escort_schedule((int) ($_POST['schedule_id'] ?? 0), $uid, current_user_can('dfh_manage_hub'));
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'toggle_auto_accept') {
            $res = DFH_Escorts::toggle_auto_accept($uid, $uid);
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'request_payout') {
            $res = self::request_payout($uid, (int) ($_POST['amount_vnd'] ?? 0));
            wp_safe_redirect(add_query_arg($res['ok'] ? 'dfh_ok' : 'dfh_err', urlencode($res['message']), $redirect));
            exit;
        }

        if ($action === 'submit_review') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $escortId = (int) ($_POST['escort_id'] ?? 0);
            $rating = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
            $comment = sanitize_textarea_field((string) ($_POST['comment'] ?? ''));
            $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d AND customer_id = %d AND service_status = %s', $orderId, $uid, 'completed'));
            if ($order) {
                $wpdb->query($wpdb->prepare(
                    'INSERT IGNORE INTO ' . DFH_DB::table('reviews') . ' (order_id, customer_id, escort_id, rating, comment, is_public, created_at) VALUES (%d,%d,%d,%d,%s,1,%s)',
                    $orderId, $uid, $escortId, $rating, $comment, current_time('mysql')
                ));
                $stats = $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) cnt, COALESCE(AVG(rating),5) avg_r FROM ' . DFH_DB::table('reviews') . ' WHERE escort_id = %d AND is_public = 1', $escortId));
                $wpdb->update(DFH_DB::table('escort_profiles'), ['rating_count' => (int) $stats->cnt, 'rating_avg' => round((float) $stats->avg_r, 2)], ['user_id' => $escortId]);
                wp_safe_redirect(add_query_arg('dfh_ok', urlencode('Đã gửi đánh giá ' . $rating . '★ thành công.'), $redirect));
                exit;
            }
        }

        if ($action === 'create_ticket') {
            $code = 'TKT-WP-' . strtoupper(wp_generate_password(6, false, false));
            $wpdb->insert(DFH_DB::table('tickets'), [
                'ticket_code' => $code,
                'user_id' => $uid,
                'order_id' => ! empty($_POST['order_id']) ? (int) $_POST['order_id'] : null,
                'ticket_type' => sanitize_key((string) ($_POST['ticket_type'] ?? 'general_support')),
                'priority' => sanitize_key((string) ($_POST['priority'] ?? 'normal')),
                'subject' => sanitize_text_field((string) ($_POST['subject'] ?? 'Yêu cầu hỗ trợ')),
                'description' => sanitize_textarea_field((string) ($_POST['description'] ?? '')),
                'status' => 'open',
                'created_at' => current_time('mysql'),
            ]);
            wp_safe_redirect(add_query_arg('dfh_ok', urlencode('Đã gửi Ticket #' . $code), $redirect));
            exit;
        }
    }
}
