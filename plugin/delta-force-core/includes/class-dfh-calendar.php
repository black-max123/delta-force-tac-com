<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Real-Time Tactical Calendar & Availability Slot Engine (00:00–24:00, Asia/Ho_Chi_Minh).
 *
 * Quy định màu sắc chuẩn:
 * - Đỏ (#DC4040): Đã đặt, không còn đủ hộ tống.
 * - Vàng (#EAB308): Đang giữ lịch chờ thanh toán (5 phút), không còn đủ hộ tống.
 * - Xanh lá (#65A30D): Lịch trống, đủ hộ tống.
 * - Xám (#6B7280): Quá giờ hoặc ngoài thời gian làm việc.
 * - Xanh dương (#3B82F6): Khung giờ khách đang chọn (UI).
 */
final class DFH_Calendar
{
    public const COLOR_RED = '#DC4040';
    public const COLOR_YELLOW = '#EAB308';
    public const COLOR_GREEN = '#65A30D';
    public const COLOR_GRAY = '#6B7280';
    public const COLOR_BLUE = '#3B82F6';

    /**
     * Khung chia thời gian (15, 30 hoặc 60 phút), mặc định 30 phút.
     */
    public static function get_slot_interval(): int
    {
        $settings = get_option('dfh_settings', []);
        $val = is_array($settings) && isset($settings['slot_interval_minutes']) ? (int) $settings['slot_interval_minutes'] : 30;

        return in_array($val, [15, 30, 60], true) ? $val : 30;
    }

    public static function format_minute(int $min): string
    {
        $min = max(0, min(1440, $min));
        $h = intdiv($min, 60);
        $m = $min % 60;

        return sprintf('%02d:%02d', $h, $m);
    }

    public static function parse_time_to_minute(string $time): int
    {
        $clean = trim($time);
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $clean, $m)) {
            $h = (int) $m[1];
            $mi = (int) $m[2];
            if ($h === 24 && $mi === 0) {
                return 1440;
            }
            if ($h >= 0 && $h <= 23 && $mi >= 0 && $mi <= 59) {
                return ($h * 60) + $mi;
            }
        }

        return -1;
    }

    public static function today_vn(): string
    {
        return wp_date('Y-m-d', null, new DateTimeZone('Asia/Ho_Chi_Minh'));
    }

    public static function now_minute_vn(): int
    {
        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');

        return ((int) wp_date('H', null, $tz) * 60) + (int) wp_date('i', null, $tz);
    }

    public static function is_valid_date(string $date): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));

        return checkdate($m, $d, $y);
    }

    public static function is_past_slot(string $work_date, int $start_min): bool
    {
        $today = self::today_vn();
        if ($work_date < $today) {
            return true;
        }
        if ($work_date === $today && $start_min <= self::now_minute_vn()) {
            return true;
        }

        return false;
    }

    /**
     * Kiểm tra Hộ tống có hỗ trợ dịch vụ yêu cầu hay không (NULL/rỗng = hỗ trợ mọi dịch vụ).
     */
    public static function escort_supports_service(object $profile, int $service_id): bool
    {
        if ($service_id <= 0) {
            return true;
        }
        $raw = isset($profile->supported_service_ids_json) ? trim((string) $profile->supported_service_ids_json) : '';
        if ($raw === '' || $raw === '[]') {
            return true;
        }
        $ids = json_decode($raw, true);
        if (! is_array($ids) || empty($ids)) {
            return true;
        }

        return in_array($service_id, array_map('intval', $ids), true);
    }

    /**
     * Lấy danh sách toàn bộ khung giờ 00:00–24:00 kèm trạng thái thực tế từ Database (không lộ PII khách khác).
     *
     * @param  list<int>  $designated_ids
     * @return array<string, mixed>
     */
    public static function get_day_slots(
        string $work_date,
        int $package_id,
        array $designated_ids = [],
        int $duration_hours = 1,
        int $item_qty = 1,
        string $coupon_code = ''
    ): array {
        DFH_Payment_Service::expire_overdue_orders();

        global $wpdb;
        $today = self::today_vn();
        if (! self::is_valid_date($work_date)) {
            $work_date = $today;
        }
        $interval = self::get_slot_interval();
        $duration_hours = max(1, min(8, $duration_hours));
        $duration_mins = $duration_hours * 60;
        $designated_ids = array_values(array_unique(array_filter(array_map('intval', $designated_ids))));

        $pkgTable = DFH_DB::table('packages');
        $svcTable = DFH_DB::table('services');
        $profTable = DFH_DB::table('escort_profiles');
        $schedTable = DFH_DB::table('escort_schedules');
        $offTable = DFH_DB::table('escort_days_off');
        $holdsTable = DFH_DB::table('booking_holds');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');

        $pkg = $package_id > 0
            ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pkgTable} WHERE id = %d AND is_active = 1", $package_id))
            : $wpdb->get_row("SELECT * FROM {$pkgTable} WHERE is_active = 1 ORDER BY sort_order ASC LIMIT 1");
        $svc = $pkg ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$svcTable} WHERE id = %d", (int) $pkg->service_id)) : null;

        $service_id = $pkg ? (int) $pkg->service_id : 0;
        $required = $pkg ? (int) $pkg->required_escorts : 1;
        $nowSql = current_time('mysql');
        $nowMin = self::now_minute_vn();

        // 1. Lấy tất cả Hộ tống active, đang nhận đơn, đủ cấp TIER và hỗ trợ dịch vụ này
        $minTierRank = class_exists('DFH_Escorts') ? DFH_Escorts::tier_rank($pkg ? (string) ($pkg->min_tier ?? 'tier_b') : 'tier_b') : 1;
        $allProfs = $wpdb->get_results("SELECT * FROM {$profTable} WHERE status = 'active' AND deleted_at IS NULL AND is_accepting_orders = 1 ORDER BY user_id ASC");
        $eligibleIds = [];
        foreach ((array) $allProfs as $p) {
            if (class_exists('DFH_Escorts') && DFH_Escorts::tier_rank((string) $p->tier) < $minTierRank) {
                continue;
            }
            if (self::escort_supports_service($p, $service_id)) {
                $eligibleIds[] = (int) $p->user_id;
            }
        }

        // Batch load lịch làm việc, ngày nghỉ, đơn đã xác nhận và lịch đang giữ 5 phút cho đúng $work_date
        $schedByEscort = [];
        $offByEscort = [];
        $bookedByEscort = [];
        $heldByEscort = [];

        if (! empty($eligibleIds)) {
            $in = implode(',', $eligibleIds);

            $schedRows = $wpdb->get_results($wpdb->prepare(
                "SELECT escort_id, start_minute, end_minute FROM {$schedTable}
                 WHERE work_date = %s AND status = 'available' AND escort_id IN ({$in})",
                $work_date
            ));
            foreach ((array) $schedRows as $sr) {
                $schedByEscort[(int) $sr->escort_id][] = [(int) $sr->start_minute, (int) $sr->end_minute];
            }

            $offRows = $wpdb->get_results($wpdb->prepare(
                "SELECT escort_id, is_full_day, start_minute, end_minute FROM {$offTable}
                 WHERE off_date = %s AND escort_id IN ({$in})",
                $work_date
            ));
            foreach ((array) $offRows as $or) {
                $offByEscort[(int) $or->escort_id][] = [
                    'full' => (int) $or->is_full_day === 1,
                    'start' => (int) ($or->start_minute ?? 0),
                    'end' => (int) ($or->end_minute ?? 1440),
                ];
            }

            // Đơn đã xác nhận / đang thực hiện -> ĐỎ (#DC4040)
            $confirmedRows = $wpdb->get_results($wpdb->prepare(
                "SELECT oe.escort_id, o.start_minute, o.end_minute
                 FROM {$oeTable} oe
                 INNER JOIN {$ordersTable} o ON o.id = oe.order_id
                 WHERE o.work_date = %s
                   AND oe.escort_id IN ({$in})
                   AND o.service_status IN ('assigned','vip_pending','in_progress','paused','awaiting_confirm')",
                $work_date
            ));
            foreach ((array) $confirmedRows as $cr) {
                $bookedByEscort[(int) $cr->escort_id][] = [(int) $cr->start_minute, (int) $cr->end_minute];
            }

            // Đơn đang giữ lịch chờ thanh toán (5 phút) -> VÀNG (#EAB308)
            $heldOrderRows = $wpdb->get_results($wpdb->prepare(
                "SELECT oe.escort_id, o.start_minute, o.end_minute
                 FROM {$oeTable} oe
                 INNER JOIN {$ordersTable} o ON o.id = oe.order_id
                 WHERE o.work_date = %s
                   AND oe.escort_id IN ({$in})
                   AND o.service_status = 'pending_payment'
                   AND o.payment_status IN ('unpaid','pending','failed')
                   AND (o.hold_expires_at IS NULL OR o.hold_expires_at > %s)",
                $work_date,
                $nowSql
            ));
            foreach ((array) $heldOrderRows as $hr) {
                $heldByEscort[(int) $hr->escort_id][] = [(int) $hr->start_minute, (int) $hr->end_minute];
            }

            $activeHolds = $wpdb->get_results($wpdb->prepare(
                "SELECT escort_ids_json, start_minute, end_minute FROM {$holdsTable}
                 WHERE work_date = %s AND status = 'active' AND expires_at > %s",
                $work_date,
                $nowSql
            ));
            foreach ((array) $activeHolds as $ah) {
                $ids = json_decode((string) $ah->escort_ids_json, true);
                if (is_array($ids)) {
                    foreach ($ids as $eid) {
                        $eidInt = (int) $eid;
                        if (in_array($eidInt, $eligibleIds, true)) {
                            $heldByEscort[$eidInt][] = [(int) $ah->start_minute, (int) $ah->end_minute];
                        }
                    }
                }
            }
        }

        // Helper kiểm tra 1 escort có phủ kín khoảng [a, b) không bị nghỉ / đặt / giữ
        $isScheduled = static function (int $eid, int $a, int $b) use ($schedByEscort, $offByEscort): bool {
            $covered = false;
            foreach ($schedByEscort[$eid] ?? [] as [$sa, $sb]) {
                if ($sa <= $a && $sb >= $b) {
                    $covered = true;
                    break;
                }
            }
            if (! $covered) {
                return false;
            }
            foreach ($offByEscort[$eid] ?? [] as $off) {
                if ($off['full'] || ($off['start'] < $b && $off['end'] > $a)) {
                    return false;
                }
            }

            return true;
        };

        $hasOverlap = static function (array $map, int $eid, int $a, int $b): bool {
            foreach ($map[$eid] ?? [] as [$oa, $ob]) {
                if ($oa < $b && $ob > $a) {
                    return true;
                }
            }

            return false;
        };

        $slots = [];
        for ($s = 0; $s < 1440; $s += $interval) {
            $e = $s + $interval;
            $isPast = ($work_date < $today) || ($work_date === $today && $s <= $nowMin);

            if ($isPast) {
                $slots[] = [
                    'start_minute' => $s,
                    'end_minute' => $e,
                    'start_label' => self::format_minute($s),
                    'end_label' => self::format_minute($e),
                    'label' => self::format_minute($s) . ' - ' . self::format_minute($e),
                    'available_escorts' => 0,
                    'continuous_escorts' => 0,
                    'status' => 'past',
                    'status_label' => 'Quá giờ',
                    'color' => self::COLOR_GRAY,
                    'selectable' => false,
                    'can_start_duration' => false,
                ];
                continue;
            }

            if ($required <= 0) {
                // Gói không yêu cầu Hộ tống (VD: Nạp game)
                $canDur = ($s + $duration_mins) <= 1440;
                $slots[] = [
                    'start_minute' => $s,
                    'end_minute' => $e,
                    'start_label' => self::format_minute($s),
                    'end_label' => self::format_minute($e),
                    'label' => self::format_minute($s) . ' - ' . self::format_minute($e),
                    'available_escorts' => count($eligibleIds),
                    'continuous_escorts' => count($eligibleIds),
                    'status' => 'available',
                    'status_label' => 'Khả dụng',
                    'color' => self::COLOR_GREEN,
                    'selectable' => true,
                    'can_start_duration' => $canDur,
                ];
                continue;
            }

            $scheduled = [];
            $notBooked = [];
            $freeNow = [];
            foreach ($eligibleIds as $eid) {
                if (! $isScheduled($eid, $s, $e)) {
                    continue;
                }
                $scheduled[] = $eid;
                $booked = $hasOverlap($bookedByEscort, $eid, $s, $e);
                $held = $hasOverlap($heldByEscort, $eid, $s, $e);
                if (! $booked) {
                    $notBooked[] = $eid;
                    if (! $held) {
                        $freeNow[] = $eid;
                    }
                }
            }

            // Kiểm tra điều kiện Hộ tống chỉ định (nếu khách chọn cụ thể)
            $desigScheduledOk = true;
            $desigNotBookedOk = true;
            $desigFreeOk = true;
            foreach ($designated_ids as $did) {
                if (! in_array($did, $scheduled, true)) {
                    $desigScheduledOk = false;
                }
                if (! in_array($did, $notBooked, true)) {
                    $desigNotBookedOk = false;
                }
                if (! in_array($did, $freeNow, true)) {
                    $desigFreeOk = false;
                }
            }

            $status = 'off_hours';
            $statusLabel = 'Ngoài giờ làm việc';
            $color = self::COLOR_GRAY;
            $selectable = false;

            if (count($scheduled) >= $required && $desigScheduledOk) {
                if (count($freeNow) >= $required && $desigFreeOk) {
                    $status = 'available';
                    $statusLabel = 'Lịch trống';
                    $color = self::COLOR_GREEN;
                    $selectable = true;
                } elseif (count($notBooked) >= $required && $desigNotBookedOk) {
                    $status = 'held';
                    $statusLabel = 'Đang giữ lịch (5 phút)';
                    $color = self::COLOR_YELLOW;
                } else {
                    $status = 'booked';
                    $statusLabel = 'Đã đặt';
                    $color = self::COLOR_RED;
                }
            }

            // Kiểm tra cùng 1 Hộ tống / nhóm Hộ tống khả dụng xuyên suốt toàn bộ thời lượng [s, s + duration_mins)
            $contFree = [];
            $endDur = $s + $duration_mins;
            $canStartDuration = false;
            if ($selectable && $endDur <= 1440) {
                foreach ($freeNow as $eid) {
                    if (
                        $isScheduled($eid, $s, $endDur)
                        && ! $hasOverlap($bookedByEscort, $eid, $s, $endDur)
                        && ! $hasOverlap($heldByEscort, $eid, $s, $endDur)
                    ) {
                        $contFree[] = $eid;
                    }
                }
                $desigContOk = true;
                foreach ($designated_ids as $did) {
                    if (! in_array($did, $contFree, true)) {
                        $desigContOk = false;
                        break;
                    }
                }
                $canStartDuration = $desigContOk && count($contFree) >= $required;
            }

            $slots[] = [
                'start_minute' => $s,
                'end_minute' => $e,
                'start_label' => self::format_minute($s),
                'end_label' => self::format_minute($e),
                'label' => self::format_minute($s) . ' - ' . self::format_minute($e),
                'available_escorts' => count($freeNow),
                'continuous_escorts' => count($contFree),
                'status' => $status,
                'status_label' => $statusLabel,
                'color' => $color,
                'selectable' => $selectable,
                'can_start_duration' => $canStartDuration,
            ];
        }

        $pricing = self::quote_price($pkg ? (int) $pkg->id : 0, $duration_hours, $designated_ids, $item_qty, $coupon_code);

        return [
            'ok' => true,
            'date' => $work_date,
            'today' => $today,
            'timezone' => 'Asia/Ho_Chi_Minh',
            'server_time' => wp_date('Y-m-d H:i:s', null, new DateTimeZone('Asia/Ho_Chi_Minh')),
            'slot_interval' => $interval,
            'hold_minutes' => DFH_Engine::get_hold_minutes(),
            'package_id' => $pkg ? (int) $pkg->id : 0,
            'service_id' => $service_id,
            'service_type' => $svc ? (string) $svc->service_type : 'hourly_escort',
            'required_escorts' => $required,
            'duration_hours' => $duration_hours,
            'slots' => $slots,
            'pricing' => $pricing,
        ];
    }

    /**
     * Tóm tắt trạng thái theo ngày trong tháng cho Windows 11 Calendar Picker.
     *
     * @param  list<int>  $designated_ids
     * @return array<string, mixed>
     */
    public static function get_month_summary(int $year, int $month, int $package_id, array $designated_ids = []): array
    {
        DFH_Payment_Service::expire_overdue_orders();

        global $wpdb;
        $year = max(2024, min(2035, $year));
        $month = max(1, min(12, $month));
        $today = self::today_vn();
        $firstDay = sprintf('%04d-%02d-01', $year, $month);
        $daysInMonth = (int) date('t', strtotime($firstDay));
        $lastDay = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);

        $profTable = DFH_DB::table('escort_profiles');
        $schedTable = DFH_DB::table('escort_schedules');
        $pkgTable = DFH_DB::table('packages');

        $pkg = $package_id > 0 ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pkgTable} WHERE id = %d", $package_id)) : null;
        $service_id = $pkg ? (int) $pkg->service_id : 0;
        $required = $pkg ? (int) $pkg->required_escorts : 1;
        $designated_ids = array_values(array_unique(array_filter(array_map('intval', $designated_ids))));

        $profs = $wpdb->get_results("SELECT * FROM {$profTable} WHERE status = 'active' AND deleted_at IS NULL AND is_accepting_orders = 1");
        $eligible = [];
        foreach ((array) $profs as $p) {
            if (self::escort_supports_service($p, $service_id)) {
                $eligible[] = (int) $p->user_id;
            }
        }
        if (! empty($designated_ids)) {
            foreach ($designated_ids as $did) {
                if (! in_array($did, $eligible, true)) {
                    $eligible = [];
                    break;
                }
            }
        }

        $dayCounts = [];
        if (! empty($eligible)) {
            $in = implode(',', $eligible);
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT work_date, COUNT(DISTINCT escort_id) AS cnt
                 FROM {$schedTable}
                 WHERE work_date BETWEEN %s AND %s AND status = 'available' AND escort_id IN ({$in})
                 GROUP BY work_date",
                $firstDay,
                $lastDay
            ));
            foreach ((array) $rows as $r) {
                $dayCounts[(string) $r->work_date] = (int) $r->cnt;
            }
        }

        $days = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $ds = sprintf('%04d-%02d-%02d', $year, $month, $d);
            $cnt = $dayCounts[$ds] ?? 0;
            $days[$ds] = [
                'is_past' => $ds < $today,
                'is_today' => $ds === $today,
                'scheduled_escorts' => $cnt,
                'has_availability' => ($ds >= $today) && ($required <= 0 || $cnt >= $required),
            ];
        }

        return [
            'ok' => true,
            'year' => $year,
            'month' => $month,
            'today' => $today,
            'days' => $days,
        ];
    }

    /**
     * Tính báo giá Backend chính xác (gói dịch vụ, thời lượng, phụ phí VIP và xem trước Coupon).
     *
     * @param  list<int>  $designated_ids
     * @return array<string, mixed>
     */
    public static function quote_price(int $package_id, int $duration_hours, array $designated_ids = [], int $item_qty = 1, string $coupon_code = ''): array
    {
        global $wpdb;
        $pkg = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE id = %d AND is_active = 1', $package_id));
        if (! $pkg) {
            return ['subtotal_vnd' => 0, 'surcharge_vnd' => 0, 'discount_vnd' => 0, 'total_vnd' => 0, 'coupon_valid' => false, 'coupon_message' => ''];
        }
        $svc = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('services') . ' WHERE id = %d', (int) $pkg->service_id));
        $svcType = $svc ? (string) $svc->service_type : 'hourly_escort';

        $duration_hours = max(1, min(8, $duration_hours));
        $item_qty = max(1, min(20, $item_qty));
        $required = (int) $pkg->required_escorts;
        $designated_ids = array_values(array_unique(array_filter(array_map('intval', $designated_ids))));
        $vipCount = min($required, count($designated_ids));

        $multiplier = $svcType === 'hourly_escort' ? $duration_hours : ($svcType === 'red_item' ? $item_qty : 1);
        $subtotal = (int) $pkg->base_price_vnd * $multiplier;
        $tierExtra = 0;
        if (! empty($designated_ids) && class_exists('DFH_Escorts')) {
            $inDes = implode(',', array_slice($designated_ids, 0, max(1, $required)));
            $desTiers = (array) $wpdb->get_col('SELECT tier FROM ' . DFH_DB::table('escort_profiles') . " WHERE user_id IN ({$inDes})");
            foreach ($desTiers as $dt) {
                $tierExtra += DFH_Escorts::tier_surcharge_vnd((string) $dt) * ($svcType === 'hourly_escort' ? $duration_hours : 1);
            }
        }
        $surcharge = ($vipCount * (int) $pkg->vip_surcharge_vnd * ($svcType === 'hourly_escort' ? $duration_hours : 1)) + $tierExtra;
        $gross = $subtotal + $surcharge;

        $discount = 0;
        $couponValid = false;
        $couponMsg = '';
        $cleanCode = strtoupper(trim(sanitize_text_field($coupon_code)));
        if ($cleanCode !== '') {
            $c = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('coupons') . ' WHERE code = %s AND is_active = 1', $cleanCode));
            if (! $c) {
                $couponMsg = 'Mã giảm giá không tồn tại hoặc đã tắt.';
            } elseif ($c->expires_at && strtotime((string) $c->expires_at) < current_time('timestamp')) {
                $couponMsg = 'Mã giảm giá đã hết hạn.';
            } elseif ((int) $c->used_count >= (int) $c->max_uses) {
                $couponMsg = 'Mã giảm giá đã hết lượt sử dụng.';
            } elseif ($gross < (int) $c->min_order_vnd) {
                $couponMsg = 'Đơn tối thiểu ' . DFH_DB::vnd((int) $c->min_order_vnd) . ' để dùng mã ' . $cleanCode . '.';
            } else {
                $discount = $c->discount_type === 'percent'
                    ? intdiv($gross * min(90, (int) $c->discount_value) * 100, 10000)
                    : min($gross, (int) $c->discount_value);
                $couponValid = true;
                $couponMsg = 'Áp dụng ' . $cleanCode . ': -' . DFH_DB::vnd($discount);
            }
        }

        $total = max(0, $gross - $discount);

        return [
            'subtotal_vnd' => $subtotal,
            'surcharge_vnd' => $surcharge,
            'discount_vnd' => $discount,
            'total_vnd' => $total,
            'coupon_code' => $couponValid ? $cleanCode : '',
            'coupon_valid' => $couponValid,
            'coupon_message' => $couponMsg,
        ];
    }

    /**
     * Đăng ký lịch rảnh (hỗ trợ lặp lại theo tuần 1..12 tuần & chọn các thứ trong tuần).
     *
     * @param  list<int>  $weekdays  1=Mon .. 7=Sun (ISO-8601)
     * @return array{ok: bool, message: string, added: int}
     */
    public static function register_escort_schedule(
        int $escort_id,
        string $work_date,
        int $start_min,
        int $end_min,
        bool $repeat_weekly = false,
        int $repeat_weeks = 1,
        array $weekdays = []
    ): array {
        if (! self::is_valid_date($work_date)) {
            return ['ok' => false, 'message' => 'Ngày làm việc không hợp lệ.', 'added' => 0];
        }
        if ($work_date < self::today_vn()) {
            return ['ok' => false, 'message' => 'Không thể đăng ký lịch rảnh cho ngày trong quá khứ.', 'added' => 0];
        }
        $start_min = max(0, min(1425, $start_min));
        $end_min = max(15, min(1440, $end_min));
        if ($end_min <= $start_min) {
            return ['ok' => false, 'message' => 'Giờ kết thúc phải lớn hơn giờ bắt đầu.', 'added' => 0];
        }

        global $wpdb;
        $prof = $wpdb->get_row($wpdb->prepare('SELECT status, deleted_at FROM ' . DFH_DB::table('escort_profiles') . ' WHERE user_id = %d', $escort_id));
        if (! $prof || ($prof->status ?? 'active') !== 'active' || ! empty($prof->deleted_at)) {
            return ['ok' => false, 'message' => 'Hồ sơ Hộ tống không ở trạng thái hoạt động, không thể đăng ký lịch.', 'added' => 0];
        }

        $targetDates = [$work_date];
        $groupId = null;
        if ($repeat_weekly) {
            $repeat_weeks = max(1, min(12, $repeat_weeks));
            $groupId = 'REC-' . strtoupper(wp_generate_password(8, false, false));
            $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
            $baseDt = new DateTimeImmutable($work_date, $tz);
            $cleanDays = array_values(array_unique(array_filter(array_map('intval', $weekdays), static fn (int $d): bool => $d >= 1 && $d <= 7)));
            if (empty($cleanDays)) {
                $cleanDays = [(int) $baseDt->format('N')];
            }
            $targetDates = [];
            $today = self::today_vn();
            // Lặp trong khoảng repeat_weeks tuần kể từ ngày bắt đầu
            $endRange = $baseDt->modify('+' . ($repeat_weeks * 7 - 1) . ' days');
            for ($cur = $baseDt; $cur <= $endRange; $cur = $cur->modify('+1 day')) {
                $ds = $cur->format('Y-m-d');
                if ($ds >= $today && in_array((int) $cur->format('N'), $cleanDays, true)) {
                    $targetDates[] = $ds;
                }
            }
        }

        $schedTable = DFH_DB::table('escort_schedules');
        $now = current_time('mysql');
        $added = 0;

        foreach (array_unique($targetDates) as $d) {
            // Tránh chèn trùng hệt khung giờ đã có
            $dup = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$schedTable} WHERE escort_id = %d AND work_date = %s AND start_minute = %d AND end_minute = %d AND status = 'available' LIMIT 1",
                $escort_id,
                $d,
                $start_min,
                $end_min
            ));
            if ($dup === 0) {
                $wpdb->insert($schedTable, [
                    'escort_id' => $escort_id,
                    'work_date' => $d,
                    'start_minute' => $start_min,
                    'end_minute' => $end_min,
                    'status' => 'available',
                    'recurrence_group' => $groupId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $added++;
            }
        }

        return [
            'ok' => true,
            'added' => $added,
            'message' => $repeat_weekly
                ? 'Đã đăng ký lịch rảnh lặp lại theo tuần: ' . $added . ' ngày (' . self::format_minute($start_min) . ' - ' . self::format_minute($end_min) . ').'
                : 'Đã lưu lịch rảnh ngày ' . $work_date . ' (' . self::format_minute($start_min) . ' - ' . self::format_minute($end_min) . ').',
        ];
    }

    /**
     * Xóa lịch rảnh — TUYỆT ĐỐI KHÔNG cho phép xóa lịch đã có khách thanh toán hoặc đơn đang hoạt động.
     *
     * @return array{ok: bool, message: string}
     */
    public static function delete_escort_schedule(int $schedule_id, int $actor_id, bool $is_admin = false): array
    {
        global $wpdb;
        $schedTable = DFH_DB::table('escort_schedules');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');

        $wpdb->query('START TRANSACTION');
        $s = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$schedTable} WHERE id = %d FOR UPDATE", $schedule_id));
        if (! $s) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không tìm thấy khung lịch rảnh.'];
        }
        if (! $is_admin && (int) $s->escort_id !== $actor_id) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Bạn không có quyền xóa lịch của Hộ tống khác (403).'];
        }

        // Kiểm tra đơn đã thanh toán hoặc đang hoạt động chồng lên khung lịch này
        $paidOrActive = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$oeTable} oe
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE oe.escort_id = %d
               AND o.work_date = %s
               AND (o.payment_status IN ('paid','partially_refunded','refund_pending') OR o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm'))
               AND o.start_minute < %d AND o.end_minute > %d",
            (int) $s->escort_id,
            (string) $s->work_date,
            (int) $s->end_minute,
            (int) $s->start_minute
        ));
        if ($paidOrActive > 0) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không thể xóa khung lịch này vì đã có ' . $paidOrActive . ' đơn hàng đã thanh toán hoặc đang giữ lịch.'];
        }

        $wpdb->delete($schedTable, ['id' => $schedule_id]);
        $wpdb->query('COMMIT');
        DFH_DB::audit($actor_id, 'schedule.deleted', 'escort_schedule', $schedule_id, 'Xóa lịch rảnh ngày ' . $s->work_date . ' (' . self::format_minute((int) $s->start_minute) . '-' . self::format_minute((int) $s->end_minute) . ')');

        return ['ok' => true, 'message' => 'Đã xóa lịch rảnh ngày ' . $s->work_date . '.'];
    }

    /**
     * Admin sửa khung lịch rảnh có kiểm tra xung đột với đơn đã đặt / đã thanh toán.
     *
     * @return array{ok: bool, message: string}
     */
    public static function admin_update_schedule(int $schedule_id, int $admin_id, string $work_date, int $start_min, int $end_min): array
    {
        if (! user_can($admin_id, 'manage_options') && ! user_can($admin_id, 'dfh_manage_hub')) {
            return ['ok' => false, 'message' => 'Không có quyền sửa lịch (403).'];
        }
        if (! self::is_valid_date($work_date) || $end_min <= $start_min || $start_min < 0 || $end_min > 1440) {
            return ['ok' => false, 'message' => 'Ngày hoặc khung giờ không hợp lệ.'];
        }

        global $wpdb;
        $schedTable = DFH_DB::table('escort_schedules');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');

        $wpdb->query('START TRANSACTION');
        $s = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$schedTable} WHERE id = %d FOR UPDATE", $schedule_id));
        if (! $s) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không tìm thấy lịch rảnh.'];
        }

        // Kiểm tra nếu đơn đang hoạt động / đã thanh toán trên ngày cũ sẽ bị mất vùng phủ khi sửa
        $affectedOrders = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id, o.order_code, o.start_minute, o.end_minute FROM {$oeTable} oe
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE oe.escort_id = %d AND o.work_date = %s
               AND (o.payment_status = 'paid' OR o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm'))
               AND o.start_minute < %d AND o.end_minute > %d",
            (int) $s->escort_id,
            (string) $s->work_date,
            (int) $s->end_minute,
            (int) $s->start_minute
        ));
        foreach ((array) $affectedOrders as $ao) {
            if ($work_date !== (string) $s->work_date || $start_min > (int) $ao->start_minute || $end_min < (int) $ao->end_minute) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Xung đột lịch: Không thể thu hẹp hoặc đổi ngày vì ảnh hưởng đơn #' . $ao->order_code . ' (' . self::format_minute((int) $ao->start_minute) . '-' . self::format_minute((int) $ao->end_minute) . ').'];
            }
        }

        $wpdb->update($schedTable, [
            'work_date' => $work_date,
            'start_minute' => $start_min,
            'end_minute' => $end_min,
            'updated_at' => current_time('mysql'),
        ], ['id' => $schedule_id]);
        $wpdb->query('COMMIT');

        DFH_DB::audit($admin_id, 'admin.schedule.updated', 'escort_schedule', $schedule_id, 'Cập nhật lịch rảnh sang ' . $work_date . ' ' . self::format_minute($start_min) . '-' . self::format_minute($end_min));

        return ['ok' => true, 'message' => 'Đã cập nhật lịch rảnh thành công.'];
    }

    /**
     * Dữ liệu Calendar cho Dashboard Hộ tống (hiển thị Xanh lá = Rảnh, Vàng = Đang giữ, Đỏ = Đã đặt).
     *
     * @return array<string, mixed>
     */
    public static function get_escort_day_timeline(int $escort_id, string $work_date): array
    {
        DFH_Payment_Service::expire_overdue_orders();

        global $wpdb;
        if (! self::is_valid_date($work_date)) {
            $work_date = self::today_vn();
        }
        $nowSql = current_time('mysql');
        $schedTable = DFH_DB::table('escort_schedules');
        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $holdsTable = DFH_DB::table('booking_holds');

        $scheds = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$schedTable} WHERE escort_id = %d AND work_date = %s AND status = 'available' ORDER BY start_minute ASC",
            $escort_id,
            $work_date
        ));

        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id, o.order_code, o.start_minute, o.end_minute, o.payment_status, o.service_status
             FROM {$oeTable} oe
             INNER JOIN {$ordersTable} o ON o.id = oe.order_id
             WHERE oe.escort_id = %d AND o.work_date = %s
               AND o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm')
             ORDER BY o.start_minute ASC",
            $escort_id,
            $work_date
        ));

        $booked = [];
        $held = [];
        foreach ((array) $orders as $o) {
            if ($o->service_status === 'pending_payment') {
                $held[] = ['order_code' => (string) $o->order_code, 'start' => (int) $o->start_minute, 'end' => (int) $o->end_minute];
            } else {
                $booked[] = ['order_code' => (string) $o->order_code, 'start' => (int) $o->start_minute, 'end' => (int) $o->end_minute, 'status' => (string) $o->service_status];
            }
        }

        // Gắn cờ can_delete cho từng lịch rảnh
        $schedItems = [];
        foreach ((array) $scheds as $s) {
            $locked = false;
            foreach (array_merge($booked, $held) as $ov) {
                if ($ov['start'] < (int) $s->end_minute && $ov['end'] > (int) $s->start_minute) {
                    $locked = true;
                    break;
                }
            }
            $schedItems[] = [
                'id' => (int) $s->id,
                'work_date' => (string) $s->work_date,
                'start_minute' => (int) $s->start_minute,
                'end_minute' => (int) $s->end_minute,
                'label' => self::format_minute((int) $s->start_minute) . ' - ' . self::format_minute((int) $s->end_minute),
                'recurrence_group' => (string) ($s->recurrence_group ?? ''),
                'can_delete' => ! $locked,
            ];
        }

        // Xây lưới theo slot_interval cho ngày được chọn
        $interval = self::get_slot_interval();
        $grid = [];
        for ($m = 0; $m < 1440; $m += $interval) {
            $e = $m + $interval;
            $st = 'off';
            $color = self::COLOR_GRAY;
            $tag = 'Ngoài giờ';
            foreach ($schedItems as $si) {
                if ($si['start_minute'] <= $m && $si['end_minute'] >= $e) {
                    $st = 'free';
                    $color = self::COLOR_GREEN;
                    $tag = 'Rảnh';
                    break;
                }
            }
            foreach ($held as $h) {
                if ($h['start'] < $e && $h['end'] > $m) {
                    $st = 'held';
                    $color = self::COLOR_YELLOW;
                    $tag = 'Đang giữ #' . $h['order_code'];
                    break;
                }
            }
            foreach ($booked as $b) {
                if ($b['start'] < $e && $b['end'] > $m) {
                    $st = 'booked';
                    $color = self::COLOR_RED;
                    $tag = 'Đã đặt #' . $b['order_code'];
                    break;
                }
            }
            $grid[] = [
                'start_minute' => $m,
                'label' => self::format_minute($m) . ' - ' . self::format_minute($e),
                'status' => $st,
                'color' => $color,
                'tag' => $tag,
            ];
        }

        return [
            'ok' => true,
            'date' => $work_date,
            'today' => self::today_vn(),
            'slot_interval' => $interval,
            'schedules' => $schedItems,
            'booked' => $booked,
            'held' => $held,
            'grid' => $grid,
        ];
    }
}
