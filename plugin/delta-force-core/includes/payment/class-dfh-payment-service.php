<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Payment, Webhook, Refund & Reconciliation Engine (InnoDB Transactions + Row Locks).
 *
 * Bảo mật & nghiệp vụ cốt lõi:
 * - Tính toàn bộ số tiền ở Backend (không tin tưởng số tiền từ Frontend).
 * - Tách biệt Payment State Machine (10 trạng thái) và Service Status.
 * - Chỉ xác nhận thanh toán qua Webhook/API ký số chính thức hoặc đối soát Admin 2FA.
 * - Chống Double Processing (Idempotency Key + UNIQUE webhook event_id + FOR UPDATE).
 * - Chống Double Booking & xử lý an toàn thanh toán đến muộn (không bao giờ ghi đè lịch khách khác).
 * - Hoàn tiền toàn phần / một phần chống trùng, không vượt số tiền thực nhận, đồng bộ thu nhập Hộ tống.
 */
final class DFH_Payment_Service
{
    /**
     * Rate Limit nhẹ dùng WP Transients (tương thích 100% Shared Hosting TENTEN, không cần Redis).
     */
    public static function check_rate_limit(string $bucket, int $maxPerMinute = 30): bool
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
        $uid = is_user_logged_in() ? get_current_user_id() : 0;
        $key = 'dfh_rl_' . md5($bucket . '|' . $uid . '|' . $ip);
        $count = (int) get_transient($key);
        if ($count >= $maxPerMinute) {
            return false;
        }
        set_transient($key, $count + 1, MINUTE_IN_SECONDS);

        return true;
    }

    /**
     * Đồng bộ chính xác thời gian giữ lịch giữa Database (Asia/Ho_Chi_Minh), Backend và Frontend (UTC Unix Epoch).
     *
     * @return array{hold_minutes: int, hold_seconds: int, hold_expires_at: string, expires_at_unix: int, server_now_unix: int, remaining_seconds: int, is_expired: bool}
     */
    public static function get_order_hold_timing(object $order): array
    {
        $holdMins = class_exists('DFH_Engine') ? DFH_Engine::get_hold_minutes() : 5;
        $serverNow = time();
        $expiresStr = (string) ($order->hold_expires_at ?? '');
        $expiresUnix = 0;

        if ($expiresStr !== '') {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $expiresStr, wp_timezone());
            if ($dt instanceof DateTimeImmutable) {
                $expiresUnix = $dt->getTimestamp();
            } else {
                $ts = strtotime($expiresStr);
                $expiresUnix = $ts !== false ? $ts : 0;
            }
        }

        $isPayable = DFH_Payment_State::is_payable((string) $order->payment_status);
        $remaining = ($isPayable && $expiresUnix > 0) ? max(0, $expiresUnix - $serverNow) : 0;
        $isExpired = ($order->payment_status === DFH_Payment_State::EXPIRED) || ($isPayable && $expiresUnix > 0 && $remaining === 0);

        return [
            'hold_minutes' => $holdMins,
            'hold_seconds' => $holdMins * 60,
            'hold_expires_at' => $expiresStr,
            'expires_at_unix' => $expiresUnix,
            'server_now_unix' => $serverNow,
            'remaining_seconds' => $remaining,
            'is_expired' => $isExpired,
        ];
    }

    /**
     * Kiểm tra đơn hàng và lịch đặt có còn hợp lệ để khách hàng thanh toán lại hay không.
     *
     * @return array{allowed: bool, reason: string}
     */
    public static function can_retry_payment(object $order): array
    {
        if (! DFH_Payment_State::is_payable((string) $order->payment_status)) {
            return ['allowed' => false, 'reason' => 'Trạng thái thanh toán hiện tại không cho phép thanh toán lại.'];
        }
        if ((string) $order->service_status !== 'pending_payment') {
            return ['allowed' => false, 'reason' => 'Đơn hàng không còn ở trạng thái chờ thanh toán.'];
        }
        $timing = self::get_order_hold_timing($order);
        if (! empty($timing['is_expired']) || (! empty($order->hold_expires_at) && (int) $timing['remaining_seconds'] <= 0)) {
            return ['allowed' => false, 'reason' => 'Đơn hàng đã hết thời gian giữ lịch 5 phút.'];
        }
        if (! empty($order->work_date) && $order->start_minute !== null && class_exists('DFH_Calendar')) {
            $todayVn = DFH_Calendar::today_vn();
            $nowMin = DFH_Calendar::now_minute_vn();
            if ((string) $order->work_date < $todayVn || ((string) $order->work_date === $todayVn && (int) $order->end_minute <= $nowMin)) {
                return ['allowed' => false, 'reason' => 'Khung giờ đặt lịch của đơn đã qua.'];
            }
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * Lazy Expiration & WP-Cron Task: tự động hủy giữ chỗ và giải phóng lịch Hộ tống khi quá hạn giữ lịch chưa thanh toán.
     */
    public static function expire_overdue_orders(): int
    {
        global $wpdb;
        $now = current_time('mysql');
        $holdsTable = DFH_DB::table('booking_holds');
        $ordersTable = DFH_DB::table('orders');
        $payTable = DFH_DB::table('payments');
        $holdMins = class_exists('DFH_Engine') ? DFH_Engine::get_hold_minutes() : 5;

        // 1. Hết hạn booking_holds active
        $wpdb->query($wpdb->prepare(
            "UPDATE {$holdsTable} SET status = 'expired' WHERE status = 'active' AND expires_at <= %s",
            $now
        ));

        // 2. Tìm các đơn đang giữ lịch nhưng quá hold_expires_at và chưa thanh toán
        $overdue = $wpdb->get_results($wpdb->prepare(
            "SELECT id, order_code, customer_id, payment_status, service_status
             FROM {$ordersTable}
             WHERE payment_status IN ('unpaid','pending','failed')
               AND service_status = 'pending_payment'
               AND hold_expires_at IS NOT NULL
               AND hold_expires_at <= %s
             LIMIT 50",
            $now
        ));

        if (! is_array($overdue) || empty($overdue)) {
            return 0;
        }

        $expiredCount = 0;
        foreach ($overdue as $o) {
            $wpdb->query('START TRANSACTION');
            $locked = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", (int) $o->id));
            if (! $locked || ! in_array($locked->payment_status, ['unpaid', 'pending', 'failed'], true) || $locked->service_status !== 'pending_payment') {
                $wpdb->query('ROLLBACK');
                continue;
            }
            if (empty($locked->hold_expires_at) || (string) $locked->hold_expires_at > $now) {
                $wpdb->query('ROLLBACK');
                continue;
            }

            $oldStatus = (string) $locked->payment_status;
            $wpdb->update($ordersTable, [
                'payment_status' => DFH_Payment_State::EXPIRED,
                'service_status' => 'cancelled',
            ], ['id' => (int) $locked->id]);

            if (class_exists('DFH_Catalog')) {
                DFH_Catalog::release_order_inventory((int) $locked->id);
            }

            if (! empty($locked->work_date) && $locked->start_minute !== null && $locked->end_minute !== null) {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$holdsTable} SET status = 'expired'
                     WHERE customer_id = %d AND work_date = %s AND start_minute = %d AND end_minute = %d AND status IN ('active','converted')",
                    (int) $locked->customer_id,
                    (string) $locked->work_date,
                    (int) $locked->start_minute,
                    (int) $locked->end_minute
                ));
            }

            $pendingPays = $wpdb->get_results($wpdb->prepare(
                "SELECT id, status FROM {$payTable} WHERE order_id = %d AND status IN ('unpaid','pending','processing') FOR UPDATE",
                (int) $locked->id
            ));
            foreach ((array) $pendingPays as $pp) {
                $wpdb->update($payTable, [
                    'status' => DFH_Payment_State::EXPIRED,
                    'updated_at' => $now,
                ], ['id' => (int) $pp->id]);
                DFH_Payment_State::log_transition((int) $pp->id, (int) $locked->id, (string) $pp->status, DFH_Payment_State::EXPIRED, null, 'lazy_expire', 'Hết thời gian giữ lịch (' . $holdMins . ' phút), tự động hủy giữ chỗ và mở lại lịch Hộ tống');
            }
            if (empty($pendingPays)) {
                DFH_Payment_State::log_transition(null, (int) $locked->id, $oldStatus, DFH_Payment_State::EXPIRED, null, 'lazy_expire', 'Đơn hàng quá thời gian giữ lịch (' . $holdMins . ' phút), đã giải phóng lịch Hộ tống');
            }

            $wpdb->query('COMMIT');
            $expiredCount++;

            DFH_DB::notify(
                (int) $locked->customer_id,
                'Đơn hàng #' . $locked->order_code . ' đã hết hạn giữ lịch (' . $holdMins . ' phút)',
                'Thời gian giữ lịch ' . $holdMins . ' phút đã kết thúc khi chưa hoàn tất thanh toán. Lịch Hộ tống đã được tự động mở lại; bạn có thể đặt lịch mới bất cứ lúc nào.',
                DFH_Roles_Auth::page_url('dat-lich')
            );
            DFH_DB::audit(null, 'payment.expired', 'order', (int) $locked->id, 'Hết hạn giữ lịch (' . $holdMins . ' phút) đơn #' . $locked->order_code . ' & mở lại lịch Hộ tống');
        }

        return $expiredCount;
    }

    /**
     * Khởi tạo phiên thanh toán + mã QR riêng + nội dung chuyển khoản duy nhất (tính tiền 100% Backend).
     *
     * @return array{ok: bool, message: string, payment?: object, intent?: array<string, mixed>}
     */
    public static function initiate_payment(int $order_id, int $actor_id, string $gateway_code, string $idempotency_key = ''): array
    {
        if (! self::check_rate_limit('initiate_payment', 30)) {
            return ['ok' => false, 'message' => 'Bạn thao tác quá nhanh, vui lòng thử lại sau ít phút (429).'];
        }

        self::expire_overdue_orders();

        global $wpdb;
        $gateway_code = sanitize_key($gateway_code);
        $adapter = DFH_Gateway_Registry::get_adapter($gateway_code);
        $gwRow = DFH_Gateway_Registry::get_gateway_row($gateway_code);
        if (! $adapter || ! $gwRow || (int) $gwRow->is_enabled !== 1) {
            return ['ok' => false, 'message' => 'Phương thức thanh toán không tồn tại hoặc đang bị tắt bởi Quản trị viên.'];
        }

        $ordersTable = DFH_DB::table('orders');
        $payTable = DFH_DB::table('payments');
        $txnTable = DFH_DB::table('payment_transactions');
        $now = current_time('mysql');

        $wpdb->query('START TRANSACTION');
        try {
            $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", $order_id));
            if (! $order) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy đơn hàng.'];
            }
            $isAdmin = user_can($actor_id, 'dfh_manage_orders');
            if ((int) $order->customer_id !== $actor_id && ! $isAdmin) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Bạn không có quyền thanh toán đơn hàng của người khác (403).'];
            }
            if (! DFH_Payment_State::is_payable((string) $order->payment_status)) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Đơn hàng đang ở trạng thái ' . DFH_Payment_State::label((string) $order->payment_status) . ', không thể tạo phiên thanh toán mới.'];
            }
            if (! empty($order->hold_expires_at) && (string) $order->hold_expires_at <= $now) {
                $wpdb->query('ROLLBACK');
                self::expire_overdue_orders();

                return ['ok' => false, 'message' => 'Đơn hàng đã hết thời gian giữ lịch. Vui lòng đặt lịch mới.'];
            }

            // Số tiền LUÔN lấy từ DB Backend (không bao giờ lấy từ request)
            $expectedAmount = max(0, (int) $order->subtotal_vnd + (int) $order->surcharge_vnd - (int) $order->discount_vnd);
            if ($expectedAmount !== (int) $order->total_vnd) {
                $wpdb->update($ordersTable, ['total_vnd' => $expectedAmount], ['id' => (int) $order->id]);
                $order->total_vnd = $expectedAmount;
            }

            $isSandbox = DFH_Gateway_Registry::is_effective_sandbox($gateway_code, $gwRow);
            $pub = DFH_Gateway_Registry::decode_public_config($gwRow);
            $sec = DFH_Gateway_Registry::decode_secret_config($gwRow);

            // Kiểm tra Idempotency / phiên pending hiện có cùng gateway và cùng số tiền
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$payTable}
                 WHERE order_id = %d AND gateway = %s AND amount_vnd = %d AND status = 'pending' AND is_sandbox = %d
                 ORDER BY id DESC LIMIT 1 FOR UPDATE",
                (int) $order->id,
                $gateway_code,
                $expectedAmount,
                $isSandbox ? 1 : 0
            ));

            if ($existing && (empty($existing->expires_at) || (string) $existing->expires_at > $now)) {
                $intent = $adapter->create_payment_intent($order, $existing, $pub, $sec, $isSandbox);
                $wpdb->query('COMMIT');

                return [
                    'ok' => true,
                    'message' => 'Đã tải lại phiên thanh toán hiện có.',
                    'payment' => $existing,
                    'intent' => $intent,
                ];
            }

            // Đánh dấu hủy các phiên pending cũ của đơn này khi đổi cổng hoặc đổi số tiền sau coupon
            $oldPending = $wpdb->get_results($wpdb->prepare(
                "SELECT id, status FROM {$payTable} WHERE order_id = %d AND status = 'pending' FOR UPDATE",
                (int) $order->id
            ));
            foreach ((array) $oldPending as $op) {
                $wpdb->update($payTable, ['status' => DFH_Payment_State::CANCELLED, 'updated_at' => $now], ['id' => (int) $op->id]);
                DFH_Payment_State::log_transition((int) $op->id, (int) $order->id, (string) $op->status, DFH_Payment_State::CANCELLED, $actor_id, 'checkout', 'Thay thế bằng phiên thanh toán mới (' . $gateway_code . ')');
            }

            $prefix = $isSandbox ? 'PAY-SBX-' : 'PAY-LIVE-';
            $payCode = $prefix . strtoupper(wp_generate_password(10, false, false));
            $refCode = 'DFR' . strtoupper(wp_generate_password(8, false, false));
            $cleanOrderCode = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $order->order_code)) ?: 'ORDER';
            $transferContent = 'DFH ' . $cleanOrderCode . ' ' . substr($refCode, -5);
            $idem = $idempotency_key !== '' ? sanitize_text_field(mb_substr($idempotency_key, 0, 80)) : ('INIT-' . $order->id . '-' . $gateway_code . '-' . wp_generate_password(8, false, false));
            // Luôn kế thừa hold_expires_at gốc từ Database, tuyệt đối KHÔNG reset/gia hạn lại đồng hồ khi tải lại trang hoặc đổi cổng
            if (! empty($order->hold_expires_at)) {
                $expiresAt = (string) $order->hold_expires_at;
            } else {
                $holdSecs = class_exists('DFH_Engine') ? DFH_Engine::get_hold_seconds() : 300;
                $expiresAt = wp_date('Y-m-d H:i:s', time() + $holdSecs);
                $wpdb->update($ordersTable, ['hold_expires_at' => $expiresAt], ['id' => (int) $order->id]);
                $order->hold_expires_at = $expiresAt;
            }

            $wpdb->insert($payTable, [
                'payment_code' => $payCode,
                'reference_code' => $refCode,
                'idempotency_key' => $idem,
                'order_id' => (int) $order->id,
                'customer_id' => (int) $order->customer_id,
                'gateway' => $gateway_code,
                'amount_vnd' => $expectedAmount,
                'refunded_amount_vnd' => 0,
                'status' => DFH_Payment_State::PENDING,
                'transfer_content' => $transferContent,
                'expires_at' => $expiresAt,
                'is_sandbox' => $isSandbox ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $payId = (int) $wpdb->insert_id;
            $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE id = %d", $payId));

            $intent = $adapter->create_payment_intent($order, $payment, $pub, $sec, $isSandbox);
            if (! $intent['ok']) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => (string) ($intent['error'] ?? 'Không thể khởi tạo phiên thanh toán với cổng ' . $adapter->name())];
            }

            $wpdb->update($payTable, [
                'provider_txn_id' => sanitize_text_field((string) $intent['provider_txn_id']),
                'qr_payload' => (string) $intent['qr_payload'],
                'qr_url' => esc_url_raw((string) $intent['checkout_url']),
                'updated_at' => $now,
            ], ['id' => $payId]);
            $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE id = %d", $payId));

            $prevOrderStatus = (string) $order->payment_status;
            $wpdb->update($ordersTable, [
                'payment_status' => DFH_Payment_State::PENDING,
                'payment_gateway' => $gateway_code,
            ], ['id' => (int) $order->id]);

            $wpdb->insert($txnTable, [
                'txn_code' => 'TXN-' . strtoupper(wp_generate_password(10, false, false)),
                'payment_id' => $payId,
                'order_id' => (int) $order->id,
                'gateway' => $gateway_code,
                'txn_type' => 'charge',
                'provider_txn_id' => sanitize_text_field((string) $intent['provider_txn_id']),
                'idempotency_key' => $idem,
                'amount_vnd' => $expectedAmount,
                'currency' => 'VND',
                'status' => DFH_Payment_State::PENDING,
                'is_sandbox' => $isSandbox ? 1 : 0,
                'raw_summary_json' => wp_json_encode(['reference_code' => $refCode, 'transfer_content' => $transferContent]),
                'created_at' => $now,
            ]);

            DFH_Payment_State::log_transition($payId, (int) $order->id, $prevOrderStatus, DFH_Payment_State::PENDING, $actor_id, 'checkout', 'Khởi tạo QR/thanh toán qua ' . $gateway_code . ($isSandbox ? ' (Sandbox)' : ' (Live)'));
            $wpdb->query('COMMIT');

            DFH_DB::audit($actor_id, 'payment.initiated', 'payment', $payId, 'Khởi tạo thanh toán #' . $payCode . ' qua ' . $gateway_code, ['amount_vnd' => $expectedAmount, 'is_sandbox' => $isSandbox]);

            return [
                'ok' => true,
                'message' => 'Đã tạo mã QR & phiên thanh toán #' . $payCode . ' (' . $adapter->name() . ').',
                'payment' => $payment,
                'intent' => $intent,
            ];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi hệ thống khi tạo thanh toán: ' . $e->getMessage()];
        }
    }

    /**
     * Xử lý Webhook / IPN chính thức từ nhà cung cấp (chữ ký mật mã + chống replay + chống trùng + chống sai tiền + xử lý thanh toán muộn).
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, http_status: int, code: string, message: string, duplicate?: bool, late_payment?: bool}
     */
    public static function process_webhook(string $gateway_code, array $headers, string $raw_body, array $payload): array
    {
        if (! self::check_rate_limit('webhook_' . $gateway_code, 120)) {
            return ['ok' => false, 'http_status' => 429, 'code' => 'rate_limited', 'message' => 'Quá giới hạn yêu cầu Webhook (429).'];
        }

        $gateway_code = sanitize_key($gateway_code);
        $adapter = DFH_Gateway_Registry::get_adapter($gateway_code);
        $gwRow = DFH_Gateway_Registry::get_gateway_row($gateway_code);
        if (! $adapter || ! $gwRow) {
            return ['ok' => false, 'http_status' => 404, 'code' => 'unknown_gateway', 'message' => 'Cổng thanh toán không hợp lệ.'];
        }

        // Chuẩn hóa header keys lowercase
        $normHeaders = [];
        foreach ($headers as $k => $v) {
            $normHeaders[strtolower((string) $k)] = is_array($v) ? (string) ($v[0] ?? '') : (string) $v;
        }

        // Chống Replay Attack nếu có timestamp (cửa sổ 5 phút)
        $tsHeader = isset($normHeaders['x-dfh-timestamp']) ? (int) $normHeaders['x-dfh-timestamp'] : (int) ($payload['timestamp'] ?? 0);
        if ($tsHeader > 0 && abs(time() - $tsHeader) > 300) {
            self::log_webhook_row($gateway_code, 'REPLAY-' . hash('sha256', $raw_body . microtime(true)), false, 401, '', '', 0, 'rejected_signature', 'Timestamp quá hạn (chống Replay Attack).', $raw_body, $payload);
            DFH_DB::audit(null, 'payment.webhook.replay_blocked', 'gateway', null, 'Chặn Replay Attack trên ' . $gateway_code);

            return ['ok' => false, 'http_status' => 401, 'code' => 'replay_rejected', 'message' => 'Timestamp Webhook hết hạn (Replay Attack blocked).'];
        }

        $isSandbox = DFH_Gateway_Registry::is_effective_sandbox($gateway_code, $gwRow);
        $pub = DFH_Gateway_Registry::decode_public_config($gwRow);
        $sec = DFH_Gateway_Registry::decode_secret_config($gwRow);
        $verified = $adapter->verify_webhook($normHeaders, $raw_body, $payload, $pub, $sec, $isSandbox);

        $eventId = trim((string) ($verified['event_id'] ?? ''));
        if ($eventId === '') {
            $eventId = 'EVT-' . substr(hash('sha256', $gateway_code . '|' . $raw_body), 0, 24);
        }

        // 1. Kiểm tra chữ ký mật mã trước khi chạm DB nghiệp vụ
        if (empty($verified['valid_signature'])) {
            $err = (string) ($verified['error'] ?? 'Chữ ký Webhook không hợp lệ.');
            self::log_webhook_row($gateway_code, 'BADSIG-' . substr(hash('sha256', $eventId . microtime(true)), 0, 24), false, 401, (string) ($verified['order_code'] ?? ''), (string) ($verified['payment_code'] ?? ''), (int) ($verified['amount_vnd'] ?? 0), 'rejected_signature', $err, $raw_body, $payload);
            DFH_DB::audit(null, 'payment.webhook.invalid_signature', 'gateway', null, $gateway_code . ': ' . $err, ['order_code' => $verified['order_code'] ?? '']);

            return ['ok' => false, 'http_status' => 401, 'code' => 'invalid_signature', 'message' => $err];
        }

        global $wpdb;
        $whTable = DFH_DB::table('payment_webhooks');
        $ordersTable = DFH_DB::table('orders');
        $payTable = DFH_DB::table('payments');
        $txnTable = DFH_DB::table('payment_transactions');
        $reconTable = DFH_DB::table('reconciliations');
        $oeTable = DFH_DB::table('order_escorts');
        $profTable = DFH_DB::table('escort_profiles');
        $holdsTable = DFH_DB::table('booking_holds');
        $now = current_time('mysql');

        // 2. Chống xử lý Webhook trùng lặp bằng UNIQUE (gateway, event_id)
        $insertedWh = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$whTable}
             (gateway, event_id, signature_valid, http_status, order_code, payment_code, amount_vnd, processing_status, payload_hash, payload_redacted_json, ip_address, received_at)
             VALUES (%s, %s, 1, 200, %s, %s, %d, 'received', %s, %s, %s, %s)",
            $gateway_code,
            $eventId,
            (string) ($verified['order_code'] ?? ''),
            (string) ($verified['payment_code'] ?? ''),
            (int) ($verified['amount_vnd'] ?? 0),
            hash('sha256', $raw_body),
            wp_json_encode(DFH_DB::redact_array($payload)),
            isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : null,
            $now
        ));

        if ((int) $insertedWh === 0) {
            DFH_DB::audit(null, 'payment.webhook.duplicate', 'webhook', null, 'Bỏ qua Webhook trùng event_id=' . $eventId . ' (' . $gateway_code . ')');

            return ['ok' => true, 'http_status' => 200, 'code' => 'duplicate', 'duplicate' => true, 'message' => 'Webhook đã được xử lý trước đó (idempotent).'];
        }
        $whId = (int) $wpdb->insert_id;

        // 3. Bắt đầu giao dịch InnoDB khóa dòng Order & Payment
        $wpdb->query('START TRANSACTION');
        try {
            $payment = null;
            if (! empty($verified['payment_code'])) {
                $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE payment_code = %s FOR UPDATE", (string) $verified['payment_code']));
            }
            $order = null;
            if ($payment) {
                $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", (int) $payment->order_id));
            } elseif (! empty($verified['order_code'])) {
                $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE order_code = %s FOR UPDATE", (string) $verified['order_code']));
                if ($order) {
                    $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE order_id = %d ORDER BY id DESC LIMIT 1 FOR UPDATE", (int) $order->id));
                }
            }

            if (! $order) {
                $wpdb->update($whTable, ['processing_status' => 'error', 'http_status' => 404, 'error_message' => 'Không tìm thấy đơn hàng tương ứng.', 'processed_at' => $now], ['id' => $whId]);
                $wpdb->query('COMMIT');

                return ['ok' => false, 'http_status' => 404, 'code' => 'order_not_found', 'message' => 'Không tìm thấy đơn hàng khớp với Webhook.'];
            }

            // Nếu chưa có bản ghi payment (ví dụ webhook từ bank_transfer đẩy trực tiếp bằng order_code), tạo bản ghi payment an toàn
            if (! $payment) {
                $pCode = ($isSandbox ? 'PAY-SBX-' : 'PAY-LIVE-') . strtoupper(wp_generate_password(10, false, false));
                $rCode = 'DFR' . strtoupper(wp_generate_password(8, false, false));
                $wpdb->insert($payTable, [
                    'payment_code' => $pCode,
                    'reference_code' => $rCode,
                    'order_id' => (int) $order->id,
                    'customer_id' => (int) $order->customer_id,
                    'gateway' => $gateway_code,
                    'amount_vnd' => (int) $order->total_vnd,
                    'status' => DFH_Payment_State::PENDING,
                    'is_sandbox' => $isSandbox ? 1 : 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE id = %d FOR UPDATE", (int) $wpdb->insert_id));
            }

            $incomingStatus = DFH_Payment_State::normalize((string) ($verified['status'] ?? 'failed'));
            $receivedAmount = (int) ($verified['amount_vnd'] ?? 0);
            $receivedCurrency = strtoupper(trim((string) ($verified['currency'] ?? 'VND'))) ?: 'VND';
            $expectedAmount = (int) $order->total_vnd;

            // 4a. Kiểm tra loại tiền tệ bắt buộc là VND
            if ($incomingStatus === DFH_Payment_State::PAID && $receivedCurrency !== 'VND') {
                $note = sprintf('Sai loại tiền tệ: yêu cầu VND nhưng Webhook gửi %s.', $receivedCurrency);
                $wpdb->update($payTable, [
                    'anomaly_flag' => 'currency_mismatch',
                    'anomaly_note' => $note,
                    'updated_at' => $now,
                ], ['id' => (int) $payment->id]);

                $wpdb->insert($reconTable, [
                    'reconcile_code' => 'RCN-' . strtoupper(wp_generate_password(8, false, false)),
                    'payment_id' => (int) $payment->id,
                    'order_id' => (int) $order->id,
                    'gateway' => $gateway_code,
                    'expected_vnd' => $expectedAmount,
                    'received_vnd' => $receivedAmount,
                    'diff_vnd' => 0,
                    'status' => 'mismatch',
                    'resolution_note' => $note,
                    'created_at' => $now,
                ]);

                $wpdb->insert($txnTable, [
                    'txn_code' => 'TXN-' . strtoupper(wp_generate_password(10, false, false)),
                    'payment_id' => (int) $payment->id,
                    'order_id' => (int) $order->id,
                    'gateway' => $gateway_code,
                    'txn_type' => 'webhook',
                    'provider_txn_id' => sanitize_text_field((string) ($verified['provider_txn_id'] ?? '')),
                    'idempotency_key' => $eventId,
                    'amount_vnd' => $receivedAmount,
                    'currency' => mb_substr($receivedCurrency, 0, 8),
                    'status' => 'mismatch',
                    'is_sandbox' => $isSandbox ? 1 : 0,
                    'raw_summary_json' => wp_json_encode(['error' => $note, 'currency' => $receivedCurrency]),
                    'created_at' => $now,
                ]);

                $wpdb->update($whTable, ['processing_status' => 'rejected_currency', 'http_status' => 422, 'error_message' => $note, 'processed_at' => $now], ['id' => $whId]);
                $wpdb->query('COMMIT');

                DFH_DB::audit(null, 'payment.webhook.currency_mismatch', 'payment', (int) $payment->id, $note, ['currency' => $receivedCurrency]);

                return ['ok' => false, 'http_status' => 422, 'code' => 'currency_mismatch', 'message' => $note];
            }

            // 4b. Kiểm tra khớp số tiền tuyệt đối khi giao dịch thành công
            if ($incomingStatus === DFH_Payment_State::PAID && ($receivedAmount <= 0 || $receivedAmount !== $expectedAmount)) {
                $diff = $receivedAmount - $expectedAmount;
                $note = sprintf('Sai số tiền: cần %s nhưng nhận %s (chênh %s).', DFH_DB::vnd($expectedAmount), DFH_DB::vnd($receivedAmount), DFH_DB::vnd($diff));
                $wpdb->update($payTable, [
                    'anomaly_flag' => 'amount_mismatch',
                    'anomaly_note' => $note,
                    'updated_at' => $now,
                ], ['id' => (int) $payment->id]);

                $wpdb->insert($reconTable, [
                    'reconcile_code' => 'RCN-' . strtoupper(wp_generate_password(8, false, false)),
                    'payment_id' => (int) $payment->id,
                    'order_id' => (int) $order->id,
                    'gateway' => $gateway_code,
                    'expected_vnd' => $expectedAmount,
                    'received_vnd' => $receivedAmount,
                    'diff_vnd' => $diff,
                    'status' => 'mismatch',
                    'resolution_note' => $note,
                    'created_at' => $now,
                ]);

                $wpdb->insert($txnTable, [
                    'txn_code' => 'TXN-' . strtoupper(wp_generate_password(10, false, false)),
                    'payment_id' => (int) $payment->id,
                    'order_id' => (int) $order->id,
                    'gateway' => $gateway_code,
                    'txn_type' => 'webhook',
                    'provider_txn_id' => sanitize_text_field((string) ($verified['provider_txn_id'] ?? '')),
                    'idempotency_key' => $eventId,
                    'amount_vnd' => $receivedAmount,
                    'currency' => 'VND',
                    'status' => 'mismatch',
                    'is_sandbox' => $isSandbox ? 1 : 0,
                    'raw_summary_json' => wp_json_encode(['error' => $note]),
                    'created_at' => $now,
                ]);

                $wpdb->update($whTable, ['processing_status' => 'rejected_amount', 'http_status' => 422, 'error_message' => $note, 'processed_at' => $now], ['id' => $whId]);
                $wpdb->query('COMMIT');

                DFH_DB::notify((int) $order->customer_id, 'Cảnh báo sai số tiền đơn #' . $order->order_code, $note . ' Vui lòng liên hệ Hỗ trợ 24/7 để đối soát.', DFH_Roles_Auth::page_url('ho-tro'));
                DFH_DB::audit(null, 'payment.webhook.amount_mismatch', 'payment', (int) $payment->id, $note, ['expected_vnd' => $expectedAmount, 'received_vnd' => $receivedAmount]);

                return ['ok' => false, 'http_status' => 422, 'code' => 'amount_mismatch', 'message' => $note];
            }

            // 5. Nếu đơn đã thanh toán trước đó -> bỏ qua trùng lặp
            if ($incomingStatus === DFH_Payment_State::PAID && in_array($order->payment_status, [DFH_Payment_State::PAID, DFH_Payment_State::PARTIALLY_REFUNDED, DFH_Payment_State::REFUNDED], true)) {
                $wpdb->update($whTable, ['processing_status' => 'duplicate', 'http_status' => 200, 'error_message' => 'Đơn đã thanh toán trước đó.', 'processed_at' => $now], ['id' => $whId]);
                $wpdb->query('COMMIT');

                return ['ok' => true, 'http_status' => 200, 'code' => 'already_paid', 'duplicate' => true, 'message' => 'Đơn hàng đã thanh toán trước đó (idempotent).'];
            }

            // 6. Xử lý các trạng thái không phải PAID (failed / cancelled / expired / processing)
            if ($incomingStatus !== DFH_Payment_State::PAID) {
                $oldPayStatus = (string) $payment->status;
                $oldOrdStatus = (string) $order->payment_status;
                if (! DFH_Payment_State::can_transition($oldPayStatus, $incomingStatus)) {
                    $wpdb->update($whTable, ['processing_status' => 'error', 'http_status' => 409, 'error_message' => "Chuyển trạng thái không hợp lệ {$oldPayStatus} -> {$incomingStatus}", 'processed_at' => $now], ['id' => $whId]);
                    $wpdb->query('COMMIT');

                    return ['ok' => false, 'http_status' => 409, 'code' => 'invalid_transition', 'message' => 'Chuyển trạng thái thanh toán không hợp lệ.'];
                }

                $wpdb->update($payTable, [
                    'status' => $incomingStatus,
                    'webhook_event_id' => $eventId,
                    'provider_txn_id' => sanitize_text_field((string) ($verified['provider_txn_id'] ?? $payment->provider_txn_id)),
                    'updated_at' => $now,
                ], ['id' => (int) $payment->id]);

                $orderUpdates = ['payment_status' => $incomingStatus];
                if (in_array($incomingStatus, [DFH_Payment_State::EXPIRED, DFH_Payment_State::CANCELLED], true) && $order->service_status === 'pending_payment') {
                    $orderUpdates['service_status'] = 'cancelled';
                    if (class_exists('DFH_Catalog')) {
                        DFH_Catalog::release_order_inventory((int) $order->id);
                    }
                }
                $wpdb->update($ordersTable, $orderUpdates, ['id' => (int) $order->id]);

                DFH_Payment_State::log_transition((int) $payment->id, (int) $order->id, $oldOrdStatus, $incomingStatus, null, 'webhook', 'Webhook ' . $gateway_code . ' cập nhật ' . strtoupper($incomingStatus));
                $wpdb->insert($txnTable, [
                    'txn_code' => 'TXN-' . strtoupper(wp_generate_password(10, false, false)),
                    'payment_id' => (int) $payment->id,
                    'order_id' => (int) $order->id,
                    'gateway' => $gateway_code,
                    'txn_type' => 'webhook',
                    'provider_txn_id' => sanitize_text_field((string) ($verified['provider_txn_id'] ?? '')),
                    'idempotency_key' => $eventId,
                    'amount_vnd' => $receivedAmount,
                    'currency' => 'VND',
                    'status' => $incomingStatus,
                    'is_sandbox' => $isSandbox ? 1 : 0,
                    'raw_summary_json' => wp_json_encode(['event_id' => $eventId]),
                    'created_at' => $now,
                ]);
                $wpdb->update($whTable, ['processing_status' => 'processed', 'http_status' => 200, 'processed_at' => $now], ['id' => $whId]);
                $wpdb->query('COMMIT');

                $titleMap = [
                    DFH_Payment_State::FAILED => 'Thanh toán thất bại #' . $order->order_code,
                    DFH_Payment_State::EXPIRED => 'Thanh toán hết hạn #' . $order->order_code,
                    DFH_Payment_State::CANCELLED => 'Thanh toán đã hủy #' . $order->order_code,
                    DFH_Payment_State::PROCESSING => 'Đang xác minh thanh toán #' . $order->order_code,
                ];
                $bodyMap = [
                    DFH_Payment_State::FAILED => 'Giao dịch qua ' . $adapter->name() . ' không thành công. Bạn có thể thử thanh toán lại trong thời gian giữ lịch.',
                    DFH_Payment_State::EXPIRED => 'Giao dịch đã hết hạn và lịch Hộ tống đã được giải phóng.',
                    DFH_Payment_State::CANCELLED => 'Giao dịch đã bị hủy và lịch Hộ tống đã được giải phóng.',
                    DFH_Payment_State::PROCESSING => 'Hệ thống đang xác minh giao dịch của bạn.',
                ];
                DFH_DB::notify((int) $order->customer_id, $titleMap[$incomingStatus] ?? ('Cập nhật thanh toán #' . $order->order_code), $bodyMap[$incomingStatus] ?? '', DFH_Roles_Auth::page_url('customer-dashboard'));
                DFH_DB::audit(null, 'payment.webhook.' . $incomingStatus, 'payment', (int) $payment->id, 'Webhook cập nhật ' . strtoupper($incomingStatus));

                return ['ok' => true, 'http_status' => 200, 'code' => $incomingStatus, 'message' => 'Đã cập nhật trạng thái thanh toán: ' . DFH_Payment_State::label($incomingStatus)];
            }

            // 7. Xử lý PAID — kiểm tra trường hợp THANH TOÁN ĐẾN MUỘN sau khi đơn đã hết hạn / bị hủy
            $isLate = in_array($order->payment_status, [DFH_Payment_State::EXPIRED, DFH_Payment_State::CANCELLED], true)
                || $order->service_status === 'cancelled'
                || (! empty($order->hold_expires_at) && (string) $order->hold_expires_at <= $now);

            $assignedEscorts = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT escort_id FROM {$oeTable} WHERE order_id = %d ORDER BY escort_id ASC",
                (int) $order->id
            )));

            if ($isLate) {
                $slotConflict = false;
                if (! empty($assignedEscorts) && ! empty($order->work_date) && $order->start_minute !== null && $order->end_minute !== null) {
                    // Khóa hồ sơ Hộ tống để ghi nhận chính xác có xung đột với khách hàng khác hay không
                    $inClause = implode(',', $assignedEscorts);
                    $wpdb->get_results("SELECT user_id FROM {$profTable} WHERE user_id IN ({$inClause}) ORDER BY user_id ASC FOR UPDATE");

                    $conflictOrders = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$oeTable} oe
                         INNER JOIN {$ordersTable} o ON o.id = oe.order_id
                         WHERE oe.escort_id IN ({$inClause})
                           AND o.id != %d
                           AND o.work_date = %s
                           AND o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm')
                           AND o.start_minute < %d AND o.end_minute > %d",
                        (int) $order->id,
                        (string) $order->work_date,
                        (int) $order->end_minute,
                        (int) $order->start_minute
                    ));
                    $conflictHolds = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$holdsTable}
                         WHERE work_date = %s AND status = 'active' AND expires_at > %s
                           AND start_minute < %d AND end_minute > %d AND customer_id != %d",
                        (string) $order->work_date,
                        $now,
                        (int) $order->end_minute,
                        (int) $order->start_minute,
                        (int) $order->customer_id
                    ));
                    if ($conflictOrders > 0 || $conflictHolds > 0) {
                        $slotConflict = true;
                    }
                }

                // BẢO VỆ TRÁNH TRÙNG LỊCH: Mọi giao dịch đến muộn sau khi hết thời gian giữ chỗ đều chuyển sang trạng thái
                // PROCESSING (Chờ đối soát / Chờ hoàn tiền), tuyệt đối KHÔNG tự động khóa lại hay ghi đè lịch Hộ tống.
                $oldStatus = (string) $order->payment_status;
                $flag = $slotConflict ? 'late_payment_slot_conflict' : 'late_payment_pending_reconcile';
                $lateNote = $slotConflict
                    ? 'Thanh toán đến muộn sau khi hết hạn giữ lịch và khung giờ đã có khách hàng khác đặt. Chuyển trạng thái chờ đối soát/hoàn tiền 100%, không ghi đè lịch.'
                    : 'Thanh toán đến muộn sau khi hết hạn giữ lịch. Chuyển trạng thái chờ đối soát hoặc hoàn tiền để tránh trùng lịch Hộ tống.';

                $wpdb->update($payTable, [
                    'status' => DFH_Payment_State::PROCESSING,
                    'paid_at' => $now,
                    'late_payment' => 1,
                    'anomaly_flag' => $flag,
                    'anomaly_note' => $lateNote,
                    'webhook_event_id' => $eventId,
                    'provider_txn_id' => sanitize_text_field((string) ($verified['provider_txn_id'] ?? '')),
                    'updated_at' => $now,
                ], ['id' => (int) $payment->id]);

                $wpdb->update($ordersTable, [
                    'payment_status' => DFH_Payment_State::PROCESSING,
                    'service_status' => 'cancelled',
                    'admin_note' => $lateNote,
                ], ['id' => (int) $order->id]);

                if (! empty($order->work_date) && $order->start_minute !== null && $order->end_minute !== null) {
                    $wpdb->query($wpdb->prepare(
                        "UPDATE {$holdsTable} SET status = 'expired'
                         WHERE customer_id = %d AND work_date = %s AND start_minute = %d AND end_minute = %d AND status = 'active'",
                        (int) $order->customer_id,
                        (string) $order->work_date,
                        (int) $order->start_minute,
                        (int) $order->end_minute
                    ));
                }

                $wpdb->insert($reconTable, [
                    'reconcile_code' => 'RCN-' . strtoupper(wp_generate_password(8, false, false)),
                    'payment_id' => (int) $payment->id,
                    'order_id' => (int) $order->id,
                    'gateway' => $gateway_code,
                    'expected_vnd' => $expectedAmount,
                    'received_vnd' => $receivedAmount,
                    'diff_vnd' => 0,
                    'status' => 'late_payment',
                    'resolution_note' => $lateNote,
                    'created_at' => $now,
                ]);

                // Tự động mở Ticket Hỗ trợ 24/7 ưu tiên cao để Admin đối soát / hoàn tiền
                $wpdb->insert(DFH_DB::table('tickets'), [
                    'ticket_code' => 'TKT-LATE-' . strtoupper(wp_generate_password(6, false, false)),
                    'user_id' => (int) $order->customer_id,
                    'order_id' => (int) $order->id,
                    'ticket_type' => 'payment_issue',
                    'priority' => 'high',
                    'subject' => 'Giao dịch đến muộn chờ đối soát/hoàn tiền #' . $order->order_code,
                    'description' => $lateNote . ' Mã giao dịch: ' . $payment->payment_code . ' (' . DFH_DB::vnd($receivedAmount) . ').',
                    'status' => 'open',
                    'created_at' => $now,
                ]);

                DFH_Payment_State::log_transition((int) $payment->id, (int) $order->id, $oldStatus, DFH_Payment_State::PROCESSING, null, 'webhook', $lateNote);
                $wpdb->insert($txnTable, [
                    'txn_code' => 'TXN-' . strtoupper(wp_generate_password(10, false, false)),
                    'payment_id' => (int) $payment->id,
                    'order_id' => (int) $order->id,
                    'gateway' => $gateway_code,
                    'txn_type' => 'late_payment',
                    'provider_txn_id' => sanitize_text_field((string) ($verified['provider_txn_id'] ?? '')),
                    'idempotency_key' => $eventId,
                    'amount_vnd' => $receivedAmount,
                    'currency' => 'VND',
                    'status' => DFH_Payment_State::PROCESSING,
                    'is_sandbox' => $isSandbox ? 1 : 0,
                    'raw_summary_json' => wp_json_encode(['late_payment' => true, 'slot_conflict' => $slotConflict, 'action' => 'pending_reconcile_or_refund']),
                    'created_at' => $now,
                ]);
                $wpdb->update($whTable, ['processing_status' => 'late_payment', 'http_status' => 200, 'error_message' => $lateNote, 'processed_at' => $now], ['id' => $whId]);
                $wpdb->query('COMMIT');

                DFH_DB::notify(
                    (int) $order->customer_id,
                    'Thanh toán đến muộn #' . $order->order_code . ' — Chờ đối soát / Hoàn tiền',
                    'Hệ thống đã ghi nhận ' . DFH_DB::vnd($receivedAmount) . ' nhưng đơn đã quá thời gian giữ lịch. Giao dịch đã chuyển sang chờ đối soát để tránh trùng lịch; Yêu cầu hỗ trợ đã tự mở và bạn có thể yêu cầu hoàn tiền 100% trong Bảng điều khiển đơn hàng.',
                    DFH_Roles_Auth::page_url('customer-dashboard')
                );
                DFH_DB::audit(null, 'payment.late_pending_reconcile', 'payment', (int) $payment->id, $lateNote, ['order_id' => (int) $order->id, 'slot_conflict' => $slotConflict]);

                return ['ok' => true, 'http_status' => 200, 'code' => $flag, 'late_payment' => true, 'message' => $lateNote];
            }

            // 8. Thanh toán thành công trong thời gian giữ lịch: xác nhận đơn hàng & chuyển booking_holds -> converted
            $oldStatus = (string) $order->payment_status;
            $wpdb->update($payTable, [
                'status' => DFH_Payment_State::PAID,
                'paid_at' => $now,
                'webhook_event_id' => $eventId,
                'provider_txn_id' => sanitize_text_field((string) ($verified['provider_txn_id'] ?? $payment->provider_txn_id)),
                'updated_at' => $now,
            ], ['id' => (int) $payment->id]);

            $wpdb->update($ordersTable, [
                'payment_status' => DFH_Payment_State::PAID,
                'service_status' => 'assigned',
                'payment_gateway' => $gateway_code,
            ], ['id' => (int) $order->id]);

            $dispatch = ['assigned' => true, 'status' => 'assigned', 'escort_ids' => $assignedEscorts, 'note' => ''];
            if (class_exists('DFH_Escorts') && (int) $order->required_escorts > 0 && ! empty($order->work_date)) {
                $dispatch = DFH_Escorts::auto_assign_paid_order((int) $order->id);
                $assignedEscorts = $dispatch['escort_ids'];
            }

            if (class_exists('DFH_Catalog')) {
                DFH_Catalog::commit_order_inventory((int) $order->id);
            }

            if (! empty($order->work_date) && $order->start_minute !== null && $order->end_minute !== null) {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$holdsTable} SET status = 'converted'
                     WHERE customer_id = %d AND work_date = %s AND start_minute = %d AND end_minute = %d AND status = 'active'",
                    (int) $order->customer_id,
                    (string) $order->work_date,
                    (int) $order->start_minute,
                    (int) $order->end_minute
                ));
            }

            $wpdb->insert($txnTable, [
                'txn_code' => 'TXN-' . strtoupper(wp_generate_password(10, false, false)),
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'gateway' => $gateway_code,
                'txn_type' => 'webhook',
                'provider_txn_id' => sanitize_text_field((string) ($verified['provider_txn_id'] ?? '')),
                'idempotency_key' => $eventId,
                'amount_vnd' => $receivedAmount,
                'currency' => 'VND',
                'status' => DFH_Payment_State::PAID,
                'is_sandbox' => $isSandbox ? 1 : 0,
                'raw_summary_json' => wp_json_encode(['event_id' => $eventId, 'is_sandbox' => $isSandbox]),
                'created_at' => $now,
            ]);

            $wpdb->insert($reconTable, [
                'reconcile_code' => 'RCN-' . strtoupper(wp_generate_password(8, false, false)),
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'gateway' => $gateway_code,
                'expected_vnd' => $expectedAmount,
                'received_vnd' => $receivedAmount,
                'diff_vnd' => 0,
                'status' => 'matched',
                'resolution_note' => 'Khớp tự động qua Webhook ' . $gateway_code,
                'created_at' => $now,
                'resolved_at' => $now,
            ]);

            DFH_Payment_State::log_transition((int) $payment->id, (int) $order->id, $oldStatus, DFH_Payment_State::PAID, null, 'webhook', 'Xác nhận thanh toán qua Webhook ' . $gateway_code . ' (' . $eventId . ')');
            $wpdb->update($whTable, ['processing_status' => 'processed', 'http_status' => 200, 'processed_at' => $now], ['id' => $whId]);
            $wpdb->query('COMMIT');

            DFH_DB::notify(
                (int) $order->customer_id,
                'Thanh toán thành công #' . $order->order_code,
                $dispatch['status'] === 'awaiting_assignment'
                    ? ('Giao dịch ' . DFH_DB::vnd($receivedAmount) . ' (' . $adapter->name() . ') đã được xác nhận. Đơn hàng đang chờ phân công Hộ tống phù hợp.')
                    : ('Giao dịch ' . DFH_DB::vnd($receivedAmount) . ' (' . $adapter->name() . ') đã được xác nhận. Lịch Hộ tống của bạn đã khóa thành công!'),
                DFH_Roles_Auth::page_url('customer-dashboard')
            );
            if ($dispatch['status'] === 'awaiting_assignment') {
                foreach (get_users(['role' => 'administrator', 'fields' => 'ID']) as $admId) {
                    DFH_DB::notify(
                        (int) $admId,
                        'Đơn #' . $order->order_code . ' chờ phân công Hộ tống',
                        $dispatch['note'],
                        admin_url('admin.php?page=dfh-orders')
                    );
                }
                foreach ($assignedEscorts as $eid) {
                    DFH_DB::notify(
                        $eid,
                        'Đơn mới #' . $order->order_code . ' đang chờ xác nhận nhận đơn',
                        'Khách hàng đã hoàn tất thanh toán. Vui lòng vào mục Đơn mới trong Trang quản lý hộ tống để nhận đơn.',
                        DFH_Roles_Auth::page_url('escort-dashboard')
                    );
                }
            } else {
                foreach ($assignedEscorts as $eid) {
                    DFH_DB::notify(
                        $eid,
                        'Tự động nhận đơn mới #' . $order->order_code . ' (Chưa thực hiện)',
                        'Đơn hàng đã xác nhận thanh toán và tự động phân công theo lịch làm việc của bạn. Đơn đã chuyển sang mục Chưa thực hiện và lịch trực đã được khóa.',
                        add_query_arg('esc_tab', 'not_started', DFH_Roles_Auth::page_url('escort-dashboard'))
                    );
                }
            }
            DFH_DB::audit(null, 'payment.paid', 'payment', (int) $payment->id, 'Thanh toán thành công #' . $payment->payment_code . ' (' . $gateway_code . ')', ['amount_vnd' => $receivedAmount, 'is_sandbox' => $isSandbox]);

            return ['ok' => true, 'http_status' => 200, 'code' => 'paid', 'message' => 'Thanh toán thành công #' . $payment->payment_code . '! Đơn hàng đã xác nhận và khóa lịch.'];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            $wpdb->update($whTable, ['processing_status' => 'error', 'http_status' => 500, 'error_message' => mb_substr($e->getMessage(), 0, 240), 'processed_at' => $now], ['id' => $whId]);

            return ['ok' => false, 'http_status' => 500, 'code' => 'internal_error', 'message' => 'Lỗi xử lý Webhook: ' . $e->getMessage()];
        }
    }

    /**
     * Mô phỏng gửi Webhook ký số thật ở chế độ Sandbox (đi qua trọn vẹn verify_webhook + chống trùng + khóa dòng).
     *
     * @return array{ok: bool, http_status: int, code: string, message: string}
     */
    public static function simulate_sandbox_webhook(int $order_id, int $actor_id, string $gateway_code, string $scenario, ?int $override_amount = null, bool $bad_signature = false, string $custom_event_id = ''): array
    {
        $gateway_code = sanitize_key($gateway_code ?: 'sandbox');
        if (! DFH_Gateway_Registry::is_effective_sandbox($gateway_code)) {
            return ['ok' => false, 'http_status' => 403, 'code' => 'sandbox_disabled', 'message' => 'Cổng này không ở chế độ thử nghiệm; không thể mô phỏng.'];
        }
        $isAdmin = user_can($actor_id, 'dfh_manage_orders') || user_can($actor_id, 'manage_options');
        if (! $isAdmin && $gateway_code !== 'sandbox') {
            return ['ok' => false, 'http_status' => 403, 'code' => 'customer_self_confirm_blocked', 'message' => 'Khách hàng không thể tự đánh dấu đã thanh toán cho cổng này. Hệ thống chỉ xác nhận qua Webhook chính thức hoặc Quản trị viên đối soát.'];
        }

        global $wpdb;
        $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d', $order_id));
        if (! $order || ((int) $order->customer_id !== $actor_id && ! $isAdmin)) {
            return ['ok' => false, 'http_status' => 403, 'code' => 'forbidden', 'message' => 'Không tìm thấy đơn hàng hoặc không có quyền thao tác (403).'];
        }

        $payment = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . DFH_DB::table('payments') . ' WHERE order_id = %d AND gateway = %s ORDER BY id DESC LIMIT 1',
            $order_id,
            $gateway_code
        ));
        if (! $payment) {
            $init = self::initiate_payment($order_id, $actor_id, $gateway_code);
            if (! $init['ok'] || empty($init['payment'])) {
                return ['ok' => false, 'http_status' => 422, 'code' => 'init_failed', 'message' => $init['message']];
            }
            $payment = $init['payment'];
        }

        $allowedScenarios = [
            DFH_Payment_State::PAID,
            DFH_Payment_State::FAILED,
            DFH_Payment_State::EXPIRED,
            DFH_Payment_State::CANCELLED,
            DFH_Payment_State::PROCESSING,
        ];
        $status = in_array($scenario, $allowedScenarios, true) ? $scenario : DFH_Payment_State::FAILED;
        $amount = $override_amount !== null ? $override_amount : (int) $order->total_vnd;
        $eventId = $custom_event_id !== '' ? $custom_event_id : ('SBX-WH-' . strtoupper(wp_generate_password(10, false, false)));

        $payload = [
            'event_id' => $eventId,
            'payment_code' => (string) $payment->payment_code,
            'order_code' => (string) $order->order_code,
            'provider_txn_id' => 'SBX-TXN-' . strtoupper(wp_generate_password(8, false, false)),
            'amount_vnd' => $amount,
            'currency' => 'VND',
            'status' => $status,
            'timestamp' => time(),
        ];

        $sig = $bad_signature
            ? 'invalid_signature_' . wp_generate_password(16, false, false)
            : DFH_Abstract_Payment_Gateway::sign_sandbox_payload($gateway_code, $payload);

        $headers = [
            'x-dfh-signature' => $sig,
            'x-dfh-timestamp' => (string) $payload['timestamp'],
        ];
        $rawBody = (string) wp_json_encode($payload);

        return self::process_webhook($gateway_code, $headers, $rawBody, $payload);
    }

    /**
     * Khách hàng (hoặc Admin) gửi yêu cầu hoàn tiền toàn phần / một phần (chống trùng + chống vượt số tiền thực nhận).
     *
     * @return array{ok: bool, message: string, refund_id?: int, refund_code?: string}
     */
    public static function request_refund(
        int $order_id,
        int $actor_id,
        string $refund_type,
        int $requested_amount_vnd,
        string $reason,
        string $idempotency_key = ''
    ): array {
        if (! self::check_rate_limit('request_refund', 15)) {
            return ['ok' => false, 'message' => 'Bạn gửi yêu cầu hoàn tiền quá nhanh (429).'];
        }

        $reason = trim(sanitize_textarea_field($reason));
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do yêu cầu hoàn tiền.'];
        }

        global $wpdb;
        $ordersTable = DFH_DB::table('orders');
        $payTable = DFH_DB::table('payments');
        $refTable = DFH_DB::table('refunds');
        $now = current_time('mysql');

        $idem = $idempotency_key !== ''
            ? sanitize_text_field(mb_substr($idempotency_key, 0, 90))
            : ('RF-' . $order_id . '-' . $actor_id . '-' . md5($refund_type . '|' . $requested_amount_vnd . '|' . $reason));

        $wpdb->query('START TRANSACTION');
        try {
            // Chống gửi yêu cầu hoàn tiền trùng lặp bằng Idempotency Key
            $dup = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$refTable} WHERE idempotency_key = %s FOR UPDATE", $idem));
            if ($dup) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Yêu cầu hoàn tiền trùng lặp (đã tồn tại mã #' . $dup->refund_code . ').'];
            }

            $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", $order_id));
            if (! $order) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy đơn hàng.'];
            }
            $isAdmin = user_can($actor_id, 'dfh_approve_payouts') || user_can($actor_id, 'manage_options');
            if ((int) $order->customer_id !== $actor_id && ! $isAdmin) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Bạn chỉ được gửi yêu cầu hoàn tiền cho đơn hàng của chính mình (403).'];
            }

            $payment = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$payTable}
                 WHERE order_id = %d
                   AND (status IN ('paid','partially_refunded','refund_pending') OR (status = 'processing' AND late_payment = 1))
                 ORDER BY id DESC LIMIT 1 FOR UPDATE",
                $order_id
            ));
            if (! $payment) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Đơn hàng chưa có giao dịch thanh toán hợp lệ để hoàn tiền.'];
            }

            // Kiểm tra tổng tiền đã hoàn + đang chờ duyệt không được vượt số tiền thực nhận
            $pendingSum = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(amount_vnd), 0) FROM {$refTable} WHERE payment_id = %d AND status IN ('requested','approved','processing')",
                (int) $payment->id
            ));
            $remaining = (int) $payment->amount_vnd - (int) $payment->refunded_amount_vnd - $pendingSum;
            if ($remaining <= 0) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Giao dịch này đã hoàn đủ hoặc đang có yêu cầu hoàn toàn bộ số tiền chờ duyệt.'];
            }

            $refundType = $refund_type === 'partial' ? 'partial' : 'full';
            $amount = $refundType === 'full' ? $remaining : $requested_amount_vnd;
            if ($amount <= 0 || $amount > $remaining) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Số tiền hoàn không hợp lệ (tối đa có thể hoàn: ' . DFH_DB::vnd($remaining) . ').'];
            }
            if ($amount === $remaining && (int) $payment->refunded_amount_vnd === 0) {
                $refundType = 'full';
            }

            $refCode = 'RF-' . strtoupper(wp_generate_password(8, false, false));
            $wpdb->insert($refTable, [
                'refund_code' => $refCode,
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'customer_id' => (int) $order->customer_id,
                'idempotency_key' => $idem,
                'refund_type' => $refundType,
                'amount_vnd' => $amount,
                'status' => 'requested',
                'reason' => $reason,
                'is_sandbox' => (int) $payment->is_sandbox,
                'requested_by' => $actor_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $refundId = (int) $wpdb->insert_id;

            $prevStatus = (string) $payment->status;
            $wpdb->update($payTable, ['status' => DFH_Payment_State::REFUND_PENDING, 'updated_at' => $now], ['id' => (int) $payment->id]);
            $wpdb->update($ordersTable, ['payment_status' => DFH_Payment_State::REFUND_PENDING], ['id' => (int) $order->id]);

            DFH_Payment_State::log_transition((int) $payment->id, (int) $order->id, $prevStatus, DFH_Payment_State::REFUND_PENDING, $actor_id, 'refund', 'Tạo yêu cầu hoàn tiền #' . $refCode . ' (' . DFH_DB::vnd($amount) . ')');
            $wpdb->query('COMMIT');

            DFH_DB::notify((int) $order->customer_id, 'Đã tiếp nhận yêu cầu hoàn tiền #' . $refCode, 'Số tiền yêu cầu: ' . DFH_DB::vnd($amount) . '. Admin HQ sẽ kiểm tra và phê duyệt.', DFH_Roles_Auth::page_url('customer-dashboard'));
            DFH_DB::audit($actor_id, 'refund.requested', 'refund', $refundId, 'Yêu cầu hoàn tiền #' . $refCode . ': ' . $reason, ['amount_vnd' => $amount, 'type' => $refundType]);

            return ['ok' => true, 'message' => 'Đã gửi yêu cầu hoàn tiền #' . $refCode . ' (' . DFH_DB::vnd($amount) . '). Chờ Admin phê duyệt.', 'refund_id' => $refundId, 'refund_code' => $refCode];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi tạo yêu cầu hoàn tiền: ' . $e->getMessage()];
        }
    }

    /**
     * Admin (đã xác thực 2FA) duyệt hoặc từ chối hoàn tiền — chống hoàn trùng, không vượt tiền thực nhận, đồng bộ thu nhập/hoa hồng.
     *
     * @return array{ok: bool, message: string}
     */
    public static function review_refund(int $refund_id, int $admin_id, string $decision, string $admin_note = ''): array
    {
        if (! user_can($admin_id, 'dfh_approve_payouts') && ! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Bạn không có quyền duyệt hoàn tiền (403).'];
        }
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return ['ok' => false, 'message' => 'Bắt buộc xác thực Admin 2FA TOTP trước khi duyệt hoàn tiền (403).'];
        }

        $decision = sanitize_key($decision);
        if (! in_array($decision, ['approve', 'reject'], true)) {
            return ['ok' => false, 'message' => 'Quyết định không hợp lệ.'];
        }

        global $wpdb;
        $refTable = DFH_DB::table('refunds');
        $payTable = DFH_DB::table('payments');
        $ordersTable = DFH_DB::table('orders');
        $earnTable = DFH_DB::table('earnings');
        $profTable = DFH_DB::table('escort_profiles');
        $txnTable = DFH_DB::table('payment_transactions');
        $reconTable = DFH_DB::table('reconciliations');
        $now = current_time('mysql');
        $adminNoteClean = sanitize_textarea_field($admin_note);

        $wpdb->query('START TRANSACTION');
        try {
            $ref = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$refTable} WHERE id = %d FOR UPDATE", $refund_id));
            if (! $ref) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy yêu cầu hoàn tiền.'];
            }
            if ($ref->status !== 'requested') {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Yêu cầu hoàn tiền #' . $ref->refund_code . ' đã được xử lý trước đó (' . strtoupper($ref->status) . ') — chống hoàn tiền trùng.'];
            }

            $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE id = %d FOR UPDATE", (int) $ref->payment_id));
            $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", (int) $ref->order_id));
            if (! $payment || ! $order) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy giao dịch hoặc đơn hàng liên quan.'];
            }

            if ($decision === 'reject') {
                $wpdb->update($refTable, [
                    'status' => 'rejected',
                    'admin_note' => $adminNoteClean ?: 'Từ chối theo chính sách đối soát',
                    'reviewed_by' => $admin_id,
                    'updated_at' => $now,
                ], ['id' => $refund_id]);

                $otherPending = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$refTable} WHERE payment_id = %d AND id != %d AND status IN ('requested','approved','processing')",
                    (int) $payment->id,
                    $refund_id
                ));
                $restored = $otherPending > 0
                    ? DFH_Payment_State::REFUND_PENDING
                    : ((int) $payment->refunded_amount_vnd > 0 ? DFH_Payment_State::PARTIALLY_REFUNDED : DFH_Payment_State::PAID);

                $wpdb->update($payTable, ['status' => $restored, 'updated_at' => $now], ['id' => (int) $payment->id]);
                $wpdb->update($ordersTable, ['payment_status' => $restored], ['id' => (int) $order->id]);
                DFH_Payment_State::log_transition((int) $payment->id, (int) $order->id, DFH_Payment_State::REFUND_PENDING, $restored, $admin_id, 'admin', 'Từ chối hoàn tiền #' . $ref->refund_code . ': ' . $adminNoteClean);
                $wpdb->query('COMMIT');

                DFH_DB::notify((int) $order->customer_id, 'Yêu cầu hoàn tiền #' . $ref->refund_code . ' bị từ chối', 'Lý do: ' . ($adminNoteClean ?: 'Không đủ điều kiện hoàn tiền theo quy định.'), DFH_Roles_Auth::page_url('customer-dashboard'));
                DFH_DB::audit($admin_id, 'admin.refund.rejected', 'refund', $refund_id, $adminNoteClean ?: 'Từ chối hoàn tiền #' . $ref->refund_code);

                return ['ok' => true, 'message' => 'Đã từ chối yêu cầu hoàn tiền #' . $ref->refund_code . '.'];
            }

            // APPROVE: kiểm tra tuyệt đối không vượt số tiền thực nhận
            $newRefundedTotal = (int) $payment->refunded_amount_vnd + (int) $ref->amount_vnd;
            if ($newRefundedTotal > (int) $payment->amount_vnd) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Tổng tiền hoàn vượt quá số tiền thực nhận (' . DFH_DB::vnd((int) $payment->amount_vnd) . '). Đã chặn giao dịch!'];
            }

            $adapter = DFH_Gateway_Registry::get_adapter((string) $payment->gateway) ?: DFH_Gateway_Registry::get_adapter('sandbox');
            $gwRow = DFH_Gateway_Registry::get_gateway_row((string) $payment->gateway);
            $isSandbox = (int) $payment->is_sandbox === 1 || DFH_Gateway_Registry::is_effective_sandbox((string) $payment->gateway, $gwRow);
            $pub = DFH_Gateway_Registry::decode_public_config($gwRow);
            $sec = DFH_Gateway_Registry::decode_secret_config($gwRow);
            $execRes = $adapter->execute_refund($payment, $ref, $pub, $sec, $isSandbox);

            if (! $execRes['ok']) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Cổng thanh toán từ chối hoàn tiền: ' . $execRes['message']];
            }

            $isFull = $newRefundedTotal >= (int) $payment->amount_vnd;
            $newPayStatus = $isFull ? DFH_Payment_State::REFUNDED : DFH_Payment_State::PARTIALLY_REFUNDED;

            $wpdb->update($refTable, [
                'status' => 'completed',
                'admin_note' => $adminNoteClean ?: 'Admin đã duyệt hoàn tiền',
                'is_sandbox' => $isSandbox ? 1 : 0,
                'provider_refund_id' => sanitize_text_field((string) $execRes['provider_refund_id']),
                'reviewed_by' => $admin_id,
                'approved_at' => $now,
                'completed_at' => $now,
                'updated_at' => $now,
            ], ['id' => $refund_id]);

            $wpdb->update($payTable, [
                'refunded_amount_vnd' => $newRefundedTotal,
                'status' => $newPayStatus,
                'reconciled_at' => $now,
                'reconciled_by' => $admin_id,
                'updated_at' => $now,
            ], ['id' => (int) $payment->id]);

            $orderUpd = ['payment_status' => $newPayStatus];
            if ($isFull && ! in_array($order->service_status, ['completed', 'cancelled'], true)) {
                $orderUpd['service_status'] = 'cancelled';
            }
            $wpdb->update($ordersTable, $orderUpd, ['id' => (int) $order->id]);
            if ($isFull && class_exists('DFH_Catalog')) {
                DFH_Catalog::release_order_inventory((int) $order->id, true);
            }

            // Đồng bộ thu nhập & hoa hồng: thu hồi/điều chỉnh các khoản thu nhập `pending` của đơn này theo tỷ lệ hoàn tiền
            $pendingEarnings = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$earnTable} WHERE order_id = %d AND status = 'pending' FOR UPDATE",
                (int) $order->id
            ));
            $refundRatio = (int) $payment->amount_vnd > 0 ? min(1.0, ((int) $ref->amount_vnd / (int) $payment->amount_vnd)) : 1.0;
            foreach ((array) $pendingEarnings as $pe) {
                $wpdb->get_row($wpdb->prepare("SELECT id FROM {$profTable} WHERE user_id = %d FOR UPDATE", (int) $pe->escort_id));
                if ($isFull) {
                    $deduct = (int) $pe->net_earning_vnd;
                    $wpdb->update($earnTable, ['status' => 'reversed', 'net_earning_vnd' => 0], ['id' => (int) $pe->id]);
                } else {
                    $deduct = (int) round((int) $pe->net_earning_vnd * $refundRatio);
                    $remainNet = max(0, (int) $pe->net_earning_vnd - $deduct);
                    $wpdb->update($earnTable, ['net_earning_vnd' => $remainNet], ['id' => (int) $pe->id]);
                }
                if ($deduct > 0) {
                    $wpdb->query($wpdb->prepare(
                        "UPDATE {$profTable} SET wallet_pending_vnd = GREATEST(0, wallet_pending_vnd - %d) WHERE user_id = %d",
                        $deduct,
                        (int) $pe->escort_id
                    ));
                }
            }

            // Ghi sổ giao dịch hoàn tiền & lịch sử đối soát
            $wpdb->insert($txnTable, [
                'txn_code' => 'TXN-RF-' . strtoupper(wp_generate_password(8, false, false)),
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'gateway' => (string) $payment->gateway,
                'txn_type' => 'refund',
                'provider_txn_id' => sanitize_text_field((string) $execRes['provider_refund_id']),
                'idempotency_key' => (string) $ref->idempotency_key,
                'amount_vnd' => (int) $ref->amount_vnd,
                'currency' => 'VND',
                'status' => $newPayStatus,
                'is_sandbox' => $isSandbox ? 1 : 0,
                'raw_summary_json' => wp_json_encode(['refund_code' => $ref->refund_code, 'type' => $ref->refund_type]),
                'created_at' => $now,
            ]);

            $wpdb->insert($reconTable, [
                'reconcile_code' => 'RCN-RF-' . strtoupper(wp_generate_password(7, false, false)),
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'gateway' => (string) $payment->gateway,
                'expected_vnd' => (int) $payment->amount_vnd,
                'received_vnd' => max(0, (int) $payment->amount_vnd - $newRefundedTotal),
                'diff_vnd' => -$newRefundedTotal,
                'status' => 'resolved',
                'resolution_note' => 'Hoàn tiền #' . $ref->refund_code . ' (' . DFH_DB::vnd((int) $ref->amount_vnd) . ') — ' . $execRes['message'],
                'checked_by' => $admin_id,
                'created_at' => $now,
                'resolved_at' => $now,
            ]);

            DFH_Payment_State::log_transition((int) $payment->id, (int) $order->id, DFH_Payment_State::REFUND_PENDING, $newPayStatus, $admin_id, 'admin', 'Duyệt hoàn tiền #' . $ref->refund_code . ' (' . DFH_DB::vnd((int) $ref->amount_vnd) . ')');
            $wpdb->query('COMMIT');

            DFH_DB::notify((int) $order->customer_id, 'Đã hoàn tiền #' . $ref->refund_code . ' cho đơn #' . $order->order_code, 'Số tiền hoàn: ' . DFH_DB::vnd((int) $ref->amount_vnd) . ($isSandbox ? ' (Chế độ thử nghiệm)' : '') . '. Trạng thái mới: ' . DFH_Payment_State::label($newPayStatus) . '.', DFH_Roles_Auth::page_url('customer-dashboard'));
            DFH_DB::audit($admin_id, 'admin.refund.approved', 'refund', $refund_id, 'Duyệt hoàn tiền #' . $ref->refund_code . ' (' . DFH_DB::vnd((int) $ref->amount_vnd) . ')', ['provider_refund_id' => $execRes['provider_refund_id'], 'is_sandbox' => $isSandbox]);

            return ['ok' => true, 'message' => 'Đã duyệt hoàn tiền #' . $ref->refund_code . ' (' . DFH_DB::vnd((int) $ref->amount_vnd) . ') — ' . $execRes['message']];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi duyệt hoàn tiền: ' . $e->getMessage()];
        }
    }

    /**
     * Admin đối soát hoặc xử lý giao dịch bất thường (yêu cầu quyền Admin + 2FA + Audit Log).
     *
     * @return array{ok: bool, message: string}
     */
    public static function admin_reconcile_payment(int $payment_id, int $admin_id, string $action, string $note): array
    {
        if (! user_can($admin_id, 'dfh_approve_payouts') && ! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền đối soát tài chính (403).'];
        }
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return ['ok' => false, 'message' => 'Bắt buộc xác thực Admin 2FA TOTP (403).'];
        }

        global $wpdb;
        $payTable = DFH_DB::table('payments');
        $ordersTable = DFH_DB::table('orders');
        $reconTable = DFH_DB::table('reconciliations');
        $now = current_time('mysql');
        $cleanNote = sanitize_textarea_field($note);

        $wpdb->query('START TRANSACTION');
        $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE id = %d FOR UPDATE", $payment_id));
        if (! $payment) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Không tìm thấy giao dịch.'];
        }
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", (int) $payment->order_id));

        if ($action === 'mark_reconciled') {
            $wpdb->update($payTable, [
                'reconciled_at' => $now,
                'reconciled_by' => $admin_id,
                'anomaly_flag' => null,
                'anomaly_note' => $cleanNote ?: $payment->anomaly_note,
                'updated_at' => $now,
            ], ['id' => $payment_id]);
            $wpdb->insert($reconTable, [
                'reconcile_code' => 'RCN-ADM-' . strtoupper(wp_generate_password(7, false, false)),
                'payment_id' => $payment_id,
                'order_id' => (int) $payment->order_id,
                'gateway' => (string) $payment->gateway,
                'expected_vnd' => $order ? (int) $order->total_vnd : (int) $payment->amount_vnd,
                'received_vnd' => (int) $payment->amount_vnd,
                'diff_vnd' => 0,
                'status' => 'resolved',
                'resolution_note' => $cleanNote ?: 'Admin xác nhận đã đối soát',
                'checked_by' => $admin_id,
                'created_at' => $now,
                'resolved_at' => $now,
            ]);
            $wpdb->query('COMMIT');
            DFH_DB::audit($admin_id, 'admin.payment.reconciled', 'payment', $payment_id, $cleanNote ?: 'Xác nhận đối soát #' . $payment->payment_code);

            return ['ok' => true, 'message' => 'Đã đánh dấu đối soát thành công giao dịch #' . $payment->payment_code . '.'];
        }

        if ($action === 'flag_anomaly') {
            $wpdb->update($payTable, [
                'anomaly_flag' => 'admin_flagged',
                'anomaly_note' => $cleanNote ?: 'Admin đánh dấu cần kiểm tra bất thường',
                'updated_at' => $now,
            ], ['id' => $payment_id]);
            $wpdb->query('COMMIT');
            DFH_DB::audit($admin_id, 'admin.payment.flagged', 'payment', $payment_id, $cleanNote);

            return ['ok' => true, 'message' => 'Đã đánh dấu bất thường cho giao dịch #' . $payment->payment_code . '.'];
        }

        $wpdb->query('ROLLBACK');

        return ['ok' => false, 'message' => 'Hành động đối soát không hợp lệ.'];
    }

    /**
     * Admin xác nhận thanh toán thủ công sau khi đối soát sao kê ngân hàng / VietQR (InnoDB Transaction + Row Locks + Anti-Double-Booking + Audit Log).
     *
     * @return array{ok: bool, message: string}
     */
    public static function admin_confirm_manual_payment(int $payment_id, int $admin_id, string $reference_code, string $reason): array
    {
        if (! user_can($admin_id, 'dfh_approve_payouts') && ! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Bạn không có quyền xác nhận thanh toán thủ công (403).'];
        }
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return ['ok' => false, 'message' => 'Bắt buộc xác thực bảo mật 2FA trước khi xác nhận thanh toán thủ công (403).'];
        }

        $cleanRef = trim(sanitize_text_field($reference_code));
        $cleanReason = trim(sanitize_textarea_field($reason));
        if ($cleanRef === '' || $cleanReason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập đầy đủ mã tham chiếu giao dịch và lý do xác nhận.'];
        }

        global $wpdb;
        $payTable = DFH_DB::table('payments');
        $ordersTable = DFH_DB::table('orders');
        $txnTable = DFH_DB::table('payment_transactions');
        $reconTable = DFH_DB::table('reconciliations');
        $oeTable = DFH_DB::table('order_escorts');
        $profTable = DFH_DB::table('escort_profiles');
        $holdsTable = DFH_DB::table('booking_holds');
        $now = current_time('mysql');

        $wpdb->query('START TRANSACTION');
        try {
            $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE id = %d FOR UPDATE", $payment_id));
            if (! $payment) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy giao dịch cần xác nhận.'];
            }
            $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", (int) $payment->order_id));
            if (! $order) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy đơn hàng liên quan.'];
            }

            // Chống xác nhận trùng (tuyệt đối không tạo doanh thu / thu nhập 2 lần)
            if (in_array((string) $order->payment_status, [DFH_Payment_State::PAID, DFH_Payment_State::PARTIALLY_REFUNDED, DFH_Payment_State::REFUNDED], true)
                || (string) $payment->status === DFH_Payment_State::PAID) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Giao dịch #' . $payment->payment_code . ' đã được xác nhận thanh toán trước đó (chống ghi nhận trùng).'];
            }

            // Kiểm tra xung đột lịch nếu đơn đã quá hạn / đã hủy để KHÔNG BAO GIỜ chiếm lại lịch của khách khác
            $assignedEscorts = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT escort_id FROM {$oeTable} WHERE order_id = %d ORDER BY escort_id ASC",
                (int) $order->id
            )));
            $isLate = in_array((string) $order->payment_status, [DFH_Payment_State::EXPIRED, DFH_Payment_State::CANCELLED], true)
                || (string) $order->service_status === 'cancelled'
                || (! empty($order->hold_expires_at) && (string) $order->hold_expires_at <= $now);

            if ($isLate && ! empty($order->work_date) && $order->start_minute !== null && $order->end_minute !== null && ! empty($assignedEscorts)) {
                $inClause = implode(',', $assignedEscorts);
                $wpdb->get_results("SELECT user_id FROM {$profTable} WHERE user_id IN ({$inClause}) ORDER BY user_id ASC FOR UPDATE");
                $conflictOrders = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$oeTable} oe
                     INNER JOIN {$ordersTable} o ON o.id = oe.order_id
                     WHERE oe.escort_id IN ({$inClause})
                       AND o.id != %d
                       AND o.work_date = %s
                       AND o.service_status IN ('pending_payment','assigned','vip_pending','in_progress','paused','awaiting_confirm')
                       AND o.start_minute < %d AND o.end_minute > %d",
                    (int) $order->id,
                    (string) $order->work_date,
                    (int) $order->end_minute,
                    (int) $order->start_minute
                ));
                $conflictHolds = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$holdsTable}
                     WHERE work_date = %s AND status = 'active' AND expires_at > %s
                       AND start_minute < %d AND end_minute > %d AND customer_id != %d",
                    (string) $order->work_date,
                    $now,
                    (int) $order->end_minute,
                    (int) $order->start_minute,
                    (int) $order->customer_id
                ));
                if ($conflictOrders > 0 || $conflictHolds > 0) {
                    $wpdb->query('ROLLBACK');

                    return ['ok' => false, 'message' => 'Không thể xác nhận đơn đến muộn vì khung giờ đã có khách khác đặt/giữ chỗ. Vui lòng giữ ở mục ngoại lệ và hoàn tiền cho khách để chống trùng lịch.'];
                }
            }

            $oldStatus = (string) $order->payment_status;
            $expectedAmount = (int) $order->total_vnd;

            $wpdb->update($payTable, [
                'status' => DFH_Payment_State::PAID,
                'paid_at' => $now,
                'provider_txn_id' => $cleanRef,
                'anomaly_flag' => null,
                'anomaly_note' => 'Admin xác nhận thủ công: ' . $cleanReason,
                'reconciled_at' => $now,
                'reconciled_by' => $admin_id,
                'updated_at' => $now,
            ], ['id' => (int) $payment->id]);

            $wpdb->update($ordersTable, [
                'payment_status' => DFH_Payment_State::PAID,
                'service_status' => 'assigned',
                'payment_gateway' => (string) $payment->gateway,
            ], ['id' => (int) $order->id]);

            $dispatch = ['assigned' => true, 'status' => 'assigned', 'escort_ids' => $assignedEscorts, 'note' => ''];
            if (class_exists('DFH_Escorts') && (int) $order->required_escorts > 0 && ! empty($order->work_date)) {
                $dispatch = DFH_Escorts::auto_assign_paid_order((int) $order->id);
                $assignedEscorts = $dispatch['escort_ids'];
            }

            if (class_exists('DFH_Catalog')) {
                DFH_Catalog::commit_order_inventory((int) $order->id);
            }

            if (! empty($order->work_date) && $order->start_minute !== null && $order->end_minute !== null) {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$holdsTable} SET status = 'converted'
                     WHERE customer_id = %d AND work_date = %s AND start_minute = %d AND end_minute = %d AND status = 'active'",
                    (int) $order->customer_id,
                    (string) $order->work_date,
                    (int) $order->start_minute,
                    (int) $order->end_minute
                ));
            }

            $wpdb->insert($txnTable, [
                'txn_code' => 'TXN-ADM-' . strtoupper(wp_generate_password(8, false, false)),
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'gateway' => (string) $payment->gateway,
                'txn_type' => 'manual_confirm',
                'provider_txn_id' => $cleanRef,
                'idempotency_key' => 'MANUAL-OK-' . $payment->id . '-' . md5($cleanRef),
                'amount_vnd' => $expectedAmount,
                'currency' => 'VND',
                'status' => DFH_Payment_State::PAID,
                'is_sandbox' => (int) $payment->is_sandbox,
                'raw_summary_json' => wp_json_encode(['admin_id' => $admin_id, 'reference' => $cleanRef, 'reason' => $cleanReason]),
                'created_at' => $now,
            ]);

            $wpdb->insert($reconTable, [
                'reconcile_code' => 'RCN-MAN-' . strtoupper(wp_generate_password(7, false, false)),
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'gateway' => (string) $payment->gateway,
                'expected_vnd' => $expectedAmount,
                'received_vnd' => $expectedAmount,
                'diff_vnd' => 0,
                'status' => 'resolved',
                'resolution_note' => 'Admin xác nhận thủ công (Ref: ' . $cleanRef . '): ' . $cleanReason,
                'checked_by' => $admin_id,
                'created_at' => $now,
                'resolved_at' => $now,
            ]);

            DFH_Payment_State::log_transition((int) $payment->id, (int) $order->id, $oldStatus, DFH_Payment_State::PAID, $admin_id, 'admin_manual', 'Admin xác nhận thanh toán thủ công (Ref: ' . $cleanRef . ') — ' . $cleanReason);
            $wpdb->query('COMMIT');

            DFH_DB::notify(
                (int) $order->customer_id,
                'Thanh toán đã được xác nhận #' . $order->order_code,
                $dispatch['status'] === 'awaiting_assignment'
                    ? ('Quản trị viên đã đối soát và xác nhận thanh toán ' . DFH_DB::vnd($expectedAmount) . ' (Ref: ' . $cleanRef . '). Đơn đang chờ phân công Hộ tống phù hợp.')
                    : ('Quản trị viên đã đối soát và xác nhận thanh toán ' . DFH_DB::vnd($expectedAmount) . ' (Ref: ' . $cleanRef . '). Lịch Hộ tống của bạn đã khóa thành công!'),
                DFH_Roles_Auth::page_url('customer-dashboard')
            );
            if ($dispatch['status'] === 'awaiting_assignment') {
                foreach ($assignedEscorts as $eid) {
                    DFH_DB::notify($eid, 'Đơn mới #' . $order->order_code . ' đã thanh toán', 'Đơn hàng đã được xác nhận thanh toán. Vui lòng vào mục Đơn mới trong Trang quản lý hộ tống để nhận đơn.', DFH_Roles_Auth::page_url('escort-dashboard'));
                }
            } else {
                foreach ($assignedEscorts as $eid) {
                    DFH_DB::notify($eid, 'Nhận đơn mới #' . $order->order_code . ' (Chưa thực hiện)', 'Đơn hàng đã xác nhận thanh toán và phân công vào lịch làm việc của bạn. Đơn đang ở mục Chưa thực hiện.', add_query_arg('esc_tab', 'not_started', DFH_Roles_Auth::page_url('escort-dashboard')));
                }
            }
            DFH_DB::audit($admin_id, 'admin.payment.manual_confirmed', 'payment', (int) $payment->id, 'Xác nhận thanh toán thủ công #' . $payment->payment_code . ' (Ref: ' . $cleanRef . '): ' . $cleanReason, ['order_id' => (int) $order->id, 'amount_vnd' => $expectedAmount, 'reference' => $cleanRef]);

            return ['ok' => true, 'message' => 'Đã xác nhận thanh toán thủ công #' . $payment->payment_code . ' (Mã tham chiếu: ' . $cleanRef . ') và đồng bộ lịch Hộ tống thành công.'];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi xác nhận thanh toán thủ công: ' . $e->getMessage()];
        }
    }

    /**
     * Admin từ chối giao dịch chờ xác nhận sau khi đối soát (mở lại lịch Hộ tống an toàn + ghi Audit Log).
     *
     * @return array{ok: bool, message: string}
     */
    public static function admin_reject_manual_payment(int $payment_id, int $admin_id, string $reference_code, string $reason): array
    {
        if (! user_can($admin_id, 'dfh_approve_payouts') && ! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Bạn không có quyền từ chối giao dịch (403).'];
        }
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return ['ok' => false, 'message' => 'Bắt buộc xác thực bảo mật 2FA trước khi từ chối giao dịch (403).'];
        }

        $cleanRef = trim(sanitize_text_field($reference_code));
        $cleanReason = trim(sanitize_textarea_field($reason));
        if ($cleanReason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do từ chối giao dịch.'];
        }

        global $wpdb;
        $payTable = DFH_DB::table('payments');
        $ordersTable = DFH_DB::table('orders');
        $txnTable = DFH_DB::table('payment_transactions');
        $reconTable = DFH_DB::table('reconciliations');
        $holdsTable = DFH_DB::table('booking_holds');
        $now = current_time('mysql');

        $wpdb->query('START TRANSACTION');
        try {
            $payment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$payTable} WHERE id = %d FOR UPDATE", $payment_id));
            if (! $payment) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy giao dịch cần từ chối.'];
            }
            $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ordersTable} WHERE id = %d FOR UPDATE", (int) $payment->order_id));
            if (! $order) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Không tìm thấy đơn hàng liên quan.'];
            }
            if (in_array((string) $payment->status, [DFH_Payment_State::PAID, DFH_Payment_State::PARTIALLY_REFUNDED, DFH_Payment_State::REFUNDED], true)) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Giao dịch đã thanh toán không thể từ chối; vui lòng sử dụng chức năng Hoàn tiền.'];
            }

            $oldStatus = (string) $order->payment_status;
            $wpdb->update($payTable, [
                'status' => DFH_Payment_State::FAILED,
                'provider_txn_id' => $cleanRef !== '' ? $cleanRef : (string) $payment->provider_txn_id,
                'anomaly_flag' => 'admin_rejected',
                'anomaly_note' => 'Admin từ chối giao dịch: ' . $cleanReason,
                'reconciled_at' => $now,
                'reconciled_by' => $admin_id,
                'updated_at' => $now,
            ], ['id' => (int) $payment->id]);

            $wpdb->update($ordersTable, [
                'payment_status' => DFH_Payment_State::FAILED,
                'service_status' => 'cancelled',
                'admin_note' => 'Từ chối thanh toán: ' . $cleanReason,
            ], ['id' => (int) $order->id]);

            if (class_exists('DFH_Catalog')) {
                DFH_Catalog::release_order_inventory((int) $order->id);
            }
            if (! empty($order->work_date) && $order->start_minute !== null && $order->end_minute !== null) {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$holdsTable} SET status = 'cancelled'
                     WHERE customer_id = %d AND work_date = %s AND start_minute = %d AND end_minute = %d AND status = 'active'",
                    (int) $order->customer_id,
                    (string) $order->work_date,
                    (int) $order->start_minute,
                    (int) $order->end_minute
                ));
            }

            $wpdb->insert($txnTable, [
                'txn_code' => 'TXN-REJ-' . strtoupper(wp_generate_password(8, false, false)),
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'gateway' => (string) $payment->gateway,
                'txn_type' => 'manual_reject',
                'provider_txn_id' => $cleanRef,
                'idempotency_key' => 'MANUAL-REJ-' . $payment->id . '-' . wp_generate_password(6, false, false),
                'amount_vnd' => (int) $payment->amount_vnd,
                'currency' => 'VND',
                'status' => DFH_Payment_State::FAILED,
                'is_sandbox' => (int) $payment->is_sandbox,
                'raw_summary_json' => wp_json_encode(['admin_id' => $admin_id, 'reference' => $cleanRef, 'reason' => $cleanReason]),
                'created_at' => $now,
            ]);

            $wpdb->insert($reconTable, [
                'reconcile_code' => 'RCN-REJ-' . strtoupper(wp_generate_password(7, false, false)),
                'payment_id' => (int) $payment->id,
                'order_id' => (int) $order->id,
                'gateway' => (string) $payment->gateway,
                'expected_vnd' => (int) $order->total_vnd,
                'received_vnd' => 0,
                'diff_vnd' => -(int) $order->total_vnd,
                'status' => 'rejected',
                'resolution_note' => 'Admin từ chối giao dịch' . ($cleanRef !== '' ? ' (Ref: ' . $cleanRef . ')' : '') . ': ' . $cleanReason,
                'checked_by' => $admin_id,
                'created_at' => $now,
                'resolved_at' => $now,
            ]);

            DFH_Payment_State::log_transition((int) $payment->id, (int) $order->id, $oldStatus, DFH_Payment_State::FAILED, $admin_id, 'admin_manual', 'Admin từ chối giao dịch: ' . $cleanReason);
            $wpdb->query('COMMIT');

            DFH_DB::notify((int) $order->customer_id, 'Giao dịch bị từ chối #' . $order->order_code, 'Lý do: ' . $cleanReason . '. Lịch đặt đã được giải phóng, bạn có thể liên hệ Hỗ trợ 24/7 nếu cần kiểm tra thêm.', DFH_Roles_Auth::page_url('customer-dashboard'));
            DFH_DB::audit($admin_id, 'admin.payment.manual_rejected', 'payment', (int) $payment->id, 'Từ chối giao dịch #' . $payment->payment_code . ': ' . $cleanReason, ['order_id' => (int) $order->id, 'reference' => $cleanRef]);

            return ['ok' => true, 'message' => 'Đã từ chối giao dịch #' . $payment->payment_code . ' và giải phóng lịch đặt thành công.'];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi từ chối giao dịch: ' . $e->getMessage()];
        }
    }

    /**
     * Lưu cấu hình cổng thanh toán từ WP Admin (mã hóa Secret AES-256-CBC, bắt buộc 2FA + HTTPS cho Live).
     *
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, message: string}
     */
    public static function save_gateway_config(string $gateway_code, int $admin_id, array $post): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền cấu hình cổng thanh toán (403).'];
        }
        if (DFH_Roles_Auth::is_admin_2fa_enabled($admin_id) && ! DFH_Roles_Auth::is_admin_2fa_verified($admin_id)) {
            return ['ok' => false, 'message' => 'Bắt buộc xác thực Admin 2FA TOTP trước khi sửa cổng thanh toán (403).'];
        }

        $adapter = DFH_Gateway_Registry::get_adapter($gateway_code);
        $row = DFH_Gateway_Registry::get_gateway_row($gateway_code);
        if (! $adapter || ! $row) {
            return ['ok' => false, 'message' => 'Cổng thanh toán không tồn tại.'];
        }

        $pub = DFH_Gateway_Registry::decode_public_config($row);
        foreach ($adapter->public_config_fields() as $field => $meta) {
            if (isset($post['pub_' . $field])) {
                $pub[$field] = sanitize_text_field(wp_unslash((string) $post['pub_' . $field]));
            }
        }

        // Chỉ cập nhật Secret khi Admin nhập giá trị mới (giữ nguyên giá trị cũ nếu để trống)
        $sec = DFH_Gateway_Registry::decode_secret_config($row);
        $secretChanged = false;
        foreach ($adapter->secret_config_fields() as $field => $meta) {
            $incoming = isset($post['sec_' . $field]) ? trim((string) wp_unslash((string) $post['sec_' . $field])) : '';
            if ($incoming !== '') {
                $sec[$field] = $incoming;
                $secretChanged = true;
            }
        }

        $isEnabled = ! empty($post['is_enabled']) ? 1 : 0;
        $wantSandbox = ($gateway_code === 'sandbox') ? 1 : (! empty($post['is_sandbox']) ? 1 : 0);
        $wantLiveApproved = ($gateway_code === 'sandbox') ? 0 : (! empty($post['live_approved']) ? 1 : 0);

        $warning = '';
        if ($wantLiveApproved === 1 || $wantSandbox === 0) {
            if (! DFH_Gateway_Registry::is_https_active() || ! $adapter->is_live_configured($pub, $sec)) {
                $wantSandbox = 1;
                $wantLiveApproved = 0;
                $warning = ' (Đã tự giữ ở chế độ Sandbox vì thiếu HTTPS hoặc chưa đủ tài khoản/API Key nhà cung cấp hợp lệ.)';
            }
        }

        global $wpdb;
        $update = [
            'is_enabled' => $isEnabled,
            'is_sandbox' => $wantSandbox,
            'live_approved' => $wantLiveApproved,
            'config_public_json' => wp_json_encode($pub),
            'updated_at' => current_time('mysql'),
        ];
        if ($wantLiveApproved === 1 && (int) $row->live_approved === 0) {
            $update['approved_by'] = $admin_id;
            $update['approved_at'] = current_time('mysql');
        }
        if ($secretChanged) {
            $update['config_secret_enc'] = DFH_TOTP::encrypt_secret((string) wp_json_encode($sec));
        }

        $wpdb->update(DFH_DB::table('payment_gateways'), $update, ['id' => (int) $row->id]);
        DFH_DB::audit($admin_id, 'admin.gateway.updated', 'payment_gateway', (int) $row->id, 'Cập nhật cổng ' . $gateway_code, [
            'is_enabled' => $isEnabled,
            'is_sandbox' => $wantSandbox,
            'live_approved' => $wantLiveApproved,
            'secret_rotated' => $secretChanged,
        ]);

        return ['ok' => true, 'message' => 'Đã lưu cấu hình cổng ' . $adapter->name() . $warning];
    }

    /**
     * Kiểm tra kết nối API của cổng thanh toán (không tạo giao dịch thật).
     *
     * @return array{ok: bool, message: string}
     */
    public static function test_gateway_connection(string $gateway_code, int $admin_id): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền kiểm tra cổng thanh toán (403).'];
        }
        $adapter = DFH_Gateway_Registry::get_adapter($gateway_code);
        $row = DFH_Gateway_Registry::get_gateway_row($gateway_code);
        if (! $adapter || ! $row) {
            return ['ok' => false, 'message' => 'Cổng thanh toán không tồn tại.'];
        }
        $isSandbox = DFH_Gateway_Registry::is_effective_sandbox($gateway_code, $row);
        $pub = DFH_Gateway_Registry::decode_public_config($row);
        $sec = DFH_Gateway_Registry::decode_secret_config($row);
        $res = $adapter->test_connection($pub, $sec, $isSandbox);

        global $wpdb;
        $wpdb->update(DFH_DB::table('payment_gateways'), [
            'last_tested_at' => current_time('mysql'),
            'last_test_ok' => $res['ok'] ? 1 : 0,
            'last_test_message' => sanitize_text_field(mb_substr($res['message'], 0, 240)),
        ], ['id' => (int) $row->id]);

        DFH_DB::audit($admin_id, 'admin.gateway.tested', 'payment_gateway', (int) $row->id, $gateway_code . ': ' . $res['message']);

        return $res;
    }

    /**
     * Xuất biên nhận HTML sạch (chỉ chủ giao dịch hoặc Admin mới được tải, không rò rỉ dữ liệu nhạy cảm).
     */
    public static function render_receipt_html(int $payment_id, int $actor_id): ?string
    {
        global $wpdb;
        $pay = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('payments') . ' WHERE id = %d', $payment_id));
        if (! $pay) {
            return null;
        }
        if ((int) $pay->customer_id !== $actor_id && ! user_can($actor_id, 'dfh_manage_orders')) {
            return null;
        }
        $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d', (int) $pay->order_id));
        $svcName = $order ? (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . DFH_DB::table('services') . ' WHERE id = %d', (int) $order->service_id)) : '';
        $pkgName = ($order && $order->package_id) ? (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . DFH_DB::table('packages') . ' WHERE id = %d', (int) $order->package_id)) : '';
        $user = get_user_by('id', (int) $pay->customer_id);
        $adapter = DFH_Gateway_Registry::get_adapter((string) $pay->gateway);
        $gwName = $adapter ? $adapter->name() : strtoupper((string) $pay->gateway);

        ob_start();
        ?>
        <!DOCTYPE html>
        <html lang="vi">
        <head>
            <meta charset="UTF-8">
            <title>Biên Nhận Thanh Toán <?php echo esc_html($pay->payment_code); ?></title>
            <style>
                body{font-family:Arial,sans-serif;background:#0b0e14;color:#e1e2eb;margin:0;padding:24px;}
                .box{max-width:680px;margin:0 auto;background:#151a21;border:1px solid #84cc16;padding:28px;}
                .head{display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #2a3240;padding-bottom:14px;margin-bottom:18px;}
                .badge{padding:4px 10px;background:#84cc16;color:#0b0e14;font-weight:700;font-size:12px;text-transform:uppercase;}
                .sbx{background:#f59e0b;color:#0b0e14;padding:8px 12px;font-weight:700;font-size:12px;margin-bottom:16px;}
                table{width:100%;border-collapse:collapse;margin-top:12px;}
                td{padding:8px 6px;border-bottom:1px solid #232a36;font-size:14px;}
                td.r{text-align:right;font-family:monospace;font-weight:700;}
                .tot td{border-top:2px solid #84cc16;font-size:16px;color:#9ee939;}
                .print-btn{margin-top:20px;padding:10px 18px;background:#84cc16;color:#0b0e14;border:none;font-weight:700;cursor:pointer;}
                @media print{body{background:#fff;color:#000;} .box{background:#fff;border:1px solid #000;} .print-btn{display:none;}}
            </style>
        </head>
        <body>
            <div class="box">
                <div class="head">
                    <div>
                        <div style="font-size:11px;color:#9ee939;letter-spacing:1px;">DELTA FORCE TAC-COM</div>
                        <h1 style="margin:4px 0 0;font-size:20px;">BIÊN NHẬN GIAO DỊCH</h1>
                    </div>
                    <span class="badge"><?php echo esc_html(DFH_Payment_State::label((string) $pay->status)); ?></span>
                </div>
                <?php if ((int) $pay->is_sandbox === 1) : ?>
                    <div class="sbx">BIÊN NHẬN CHẾ ĐỘ THỬ NGHIỆM — KHÔNG PHẢI CHỨNG TỪ GIAO DỊCH TIỀN THẬT</div>
                <?php endif; ?>
                <table>
                    <tr><td>Mã giao dịch</td><td class="r"><?php echo esc_html($pay->payment_code); ?></td></tr>
                    <tr><td>Mã tham chiếu</td><td class="r"><?php echo esc_html((string) ($pay->reference_code ?: $pay->payment_code)); ?></td></tr>
                    <tr><td>Mã đơn hàng</td><td class="r">#<?php echo esc_html($order ? $order->order_code : (string) $pay->order_id); ?></td></tr>
                    <tr><td>Khách hàng</td><td class="r"><?php echo esc_html($user ? $user->display_name : ('#' . $pay->customer_id)); ?></td></tr>
                    <tr><td>Dịch vụ / Gói</td><td class="r"><?php echo esc_html(trim($svcName . ($pkgName ? ' — ' . $pkgName : ''))); ?></td></tr>
                    <tr><td>Phương thức</td><td class="r"><?php echo esc_html($gwName); ?></td></tr>
                    <tr><td>Nội dung chuyển khoản</td><td class="r"><?php echo esc_html((string) ($pay->transfer_content ?: '—')); ?></td></tr>
                    <?php if ($order) : ?>
                        <tr><td>Giá gốc</td><td class="r"><?php echo esc_html(DFH_DB::vnd((int) $order->subtotal_vnd)); ?></td></tr>
                        <tr><td>Phụ phí VIP</td><td class="r">+<?php echo esc_html(DFH_DB::vnd((int) $order->surcharge_vnd)); ?></td></tr>
                        <tr><td>Mã giảm giá</td><td class="r">-<?php echo esc_html(DFH_DB::vnd((int) $order->discount_vnd)); ?></td></tr>
                    <?php endif; ?>
                    <tr class="tot"><td>TỔNG TIỀN ĐÃ GHI NHẬN</td><td class="r"><?php echo esc_html(DFH_DB::vnd((int) $pay->amount_vnd)); ?></td></tr>
                    <?php if ((int) $pay->refunded_amount_vnd > 0) : ?>
                        <tr><td>Đã hoàn tiền</td><td class="r">-<?php echo esc_html(DFH_DB::vnd((int) $pay->refunded_amount_vnd)); ?></td></tr>
                    <?php endif; ?>
                    <tr><td>Thời gian thanh toán (Giờ Việt Nam)</td><td class="r"><?php echo esc_html((string) ($pay->paid_at ?: $pay->created_at)); ?></td></tr>
                </table>
                <button class="print-btn" onclick="window.print()">In / Lưu PDF Biên Nhận</button>
            </div>
        </body>
        </html>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Dữ liệu CHỈ-ĐỌC cho Delta Force AI Assistant hướng dẫn phương thức thanh toán (tuyệt đối không lộ Secret, không cho AI thay đổi giao dịch).
     *
     * @return array<string, mixed>
     */
    public static function get_ai_payment_guide(): array
    {
        $rows = DFH_Gateway_Registry::list_gateway_rows(true);
        $methods = [];
        foreach ($rows as $r) {
            $methods[] = [
                'code' => (string) $r->gateway_code,
                'name' => (string) $r->display_name,
                'mode' => DFH_Gateway_Registry::is_effective_sandbox((string) $r->gateway_code, $r) ? 'sandbox' : 'live',
                'description' => (string) ($r->description ?? ''),
            ];
        }

        $holdMins = class_exists('DFH_Engine') ? DFH_Engine::get_hold_minutes() : 5;

        return [
            'currency' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
            'hold_minutes' => $holdMins,
            'hold_seconds' => $holdMins * 60,
            'enabled_methods' => $methods,
            'rules' => [
                'Thời gian giữ lịch thanh toán hiện tại là ' . $holdMins . ' phút (' . ($holdMins * 60) . ' giây); quá hạn hệ thống tự động hủy giữ chỗ và mở lại lịch Hộ tống.',
                'Trạng thái thanh toán chỉ cập nhật tự động qua Webhook/API chính thức của nhà cung cấp hoặc đối soát Admin 2FA.',
                'Giao dịch thanh toán đến muộn sau khi hết hạn giữ lịch sẽ chuyển sang trạng thái chờ đối soát hoặc hoàn tiền để tránh trùng lịch.',
                'Không xác nhận thanh toán chỉ dựa vào ảnh chuyển khoản hoặc lời nhắn chat.',
                'Trợ lý AI chỉ hỗ trợ hướng dẫn thanh toán và tra cứu đơn của khách đã đăng nhập; AI không được tự xác nhận thanh toán, hoàn tiền hoặc thay đổi số dư.',
                'Nếu cần hỗ trợ sự cố thanh toán/hoàn tiền, vui lòng gửi Yêu cầu hỗ trợ 24/7.',
            ],
        ];
    }

    /**
     * Đồng bộ FAQ hướng dẫn thanh toán & thời gian giữ chỗ vào bảng wp_dfai_faqs của Delta Force AI Assistant (nếu plugin AI đang cài).
     */
    public static function sync_ai_assistant_faqs(): void
    {
        global $wpdb;
        $aiFaqTable = $wpdb->prefix . 'dfai_faqs';
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $aiFaqTable));
        if ($found !== $aiFaqTable) {
            return;
        }
        $holdMins = class_exists('DFH_Engine') ? DFH_Engine::get_hold_minutes() : 5;
        // Cập nhật FAQ booking cũ nếu còn ghi "10 phút" & đổi tên "Tìm Đồ Đỏ" -> "Mua Đồ"
        $wpdb->query($wpdb->prepare(
            "UPDATE {$aiFaqTable} SET answer = REPLACE(answer, 'khóa lịch 10 phút', %s) WHERE category = 'booking' AND answer LIKE '%khóa lịch 10 phút%'",
            'khóa lịch ' . $holdMins . ' phút'
        ));
        $wpdb->query("UPDATE {$aiFaqTable} SET question = REPLACE(question, 'Tìm Đồ Đỏ', 'Mua Đồ'), answer = REPLACE(answer, 'Tìm Đồ Đỏ', 'Mua Đồ'), keywords = REPLACE(keywords, 'tim do do', 'mua do, tim do do') WHERE question LIKE '%Tìm Đồ Đỏ%' OR answer LIKE '%Tìm Đồ Đỏ%' OR keywords LIKE '%tim do do%'");
        $wpdb->query("UPDATE {$aiFaqTable} SET question = REPLACE(question, 'tìm đồ đỏ', 'mua đồ'), answer = REPLACE(answer, 'tìm đồ đỏ', 'mua đồ') WHERE question LIKE '%tìm đồ đỏ%' OR answer LIKE '%tìm đồ đỏ%'");

        $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$aiFaqTable} WHERE category = %s LIMIT 1", 'payment'));
        if ($exists > 0) {
            return;
        }
        $wpdb->insert($aiFaqTable, [
            'category' => 'payment',
            'question' => 'Website hỗ trợ những phương thức thanh toán nào và xác nhận thanh toán ra sao?',
            'keywords' => 'thanh toan, qr, vietqr, payos, vnpay, momo, zalopay, chuyen khoan, sandbox, hoan tien, bien nhan',
            'answer' => 'Delta Force TAC-COM hỗ trợ thanh toán theo VNĐ qua Chuyển khoản ngân hàng, VietQR, PayOS, VNPay, MoMo, ZaloPay và chế độ thử nghiệm (tùy các cổng Quản trị viên đang bật). Thời gian giữ lịch thanh toán mặc định là ' . $holdMins . ' phút; mỗi đơn có mã QR và nội dung chuyển khoản riêng, trạng thái tự động xác nhận qua phản hồi chính thức từ cổng thanh toán. Trợ lý AI chỉ tra cứu trạng thái đơn của bạn sau khi đăng nhập và KHÔNG thể tự xác nhận thanh toán, hoàn tiền hay thay đổi số dư — vui lòng gửi Yêu cầu hỗ trợ 24/7 khi cần nhân viên đối soát.',
            'sort_order' => 9,
            'is_active' => 1,
            'created_at' => current_time('mysql'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function log_webhook_row(
        string $gateway,
        string $eventId,
        bool $sigValid,
        int $httpStatus,
        string $orderCode,
        string $paymentCode,
        int $amountVnd,
        string $procStatus,
        string $errorMsg,
        string $rawBody,
        array $payload
    ): void {
        global $wpdb;
        $now = current_time('mysql');
        $wpdb->insert(DFH_DB::table('payment_webhooks'), [
            'gateway' => $gateway,
            'event_id' => mb_substr($eventId, 0, 120),
            'signature_valid' => $sigValid ? 1 : 0,
            'http_status' => $httpStatus,
            'order_code' => sanitize_text_field($orderCode),
            'payment_code' => sanitize_text_field($paymentCode),
            'amount_vnd' => max(0, $amountVnd),
            'processing_status' => sanitize_key($procStatus),
            'error_message' => sanitize_text_field(mb_substr($errorMsg, 0, 250)),
            'payload_hash' => hash('sha256', $rawBody),
            'payload_redacted_json' => wp_json_encode(DFH_DB::redact_array($payload)),
            'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : null,
            'received_at' => $now,
            'processed_at' => $now,
        ]);
    }
}
