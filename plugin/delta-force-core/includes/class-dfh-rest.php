<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * REST API cho AJAX Polling (tương thích Shared Hosting TENTEN, không cần WebSocket),
 * Private Evidence Proxy, Payment Webhook Receiver (ký số), Payment Status Polling, Receipt & AI Guide.
 */
class DFH_Rest
{
    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    public static function register_routes(): void
    {
        register_rest_route('dfh/v1', '/availability', [
            'methods' => 'GET',
            'callback' => [self::class, 'availability'],
            'permission_callback' => '__return_true',
        ]);

        // Real-Time Tactical Calendar: danh sách khung giờ 00:00-24:00 theo ngày/gói/hộ tống (không lộ PII khách khác)
        register_rest_route('dfh/v1', '/calendar/slots', [
            'methods' => 'GET',
            'callback' => [self::class, 'calendar_slots'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('dfh/v1', '/calendar/month-summary', [
            'methods' => 'GET',
            'callback' => [self::class, 'calendar_month_summary'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('dfh/v1', '/escort/calendar', [
            'methods' => 'GET',
            'callback' => [self::class, 'escort_calendar'],
            'permission_callback' => 'is_user_logged_in',
        ]);

        register_rest_route('dfh/v1', '/orders/(?P<id>\d+)/live', [
            'methods' => 'GET',
            'callback' => [self::class, 'order_live'],
            'permission_callback' => [self::class, 'can_view_order'],
        ]);

        register_rest_route('dfh/v1', '/orders/(?P<id>\d+)/messages', [
            'methods' => 'GET',
            'callback' => [self::class, 'order_messages'],
            'permission_callback' => [self::class, 'can_view_order'],
        ]);

        register_rest_route('dfh/v1', '/evidence/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [self::class, 'stream_evidence'],
            'permission_callback' => 'is_user_logged_in',
        ]);

        // Webhook chính thức từ nhà cung cấp thanh toán (xác minh chữ ký mật mã trong DFH_Payment_Service)
        register_rest_route('dfh/v1', '/payments/webhook/(?P<gateway>[a-z0-9_]+)', [
            'methods' => ['POST', 'GET'],
            'callback' => [self::class, 'payment_webhook'],
            'permission_callback' => '__return_true',
        ]);

        // Polling trạng thái thanh toán & thời gian giữ lịch còn lại cho Checkout / Customer Dashboard
        register_rest_route('dfh/v1', '/payments/status/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [self::class, 'payment_status'],
            'permission_callback' => [self::class, 'can_view_order'],
        ]);

        // Tải / xem biên nhận thanh toán (chỉ chủ giao dịch hoặc Admin)
        register_rest_route('dfh/v1', '/payments/(?P<id>\d+)/receipt', [
            'methods' => 'GET',
            'callback' => [self::class, 'payment_receipt'],
            'permission_callback' => 'is_user_logged_in',
        ]);

        // Hướng dẫn phương thức thanh toán chỉ-đọc (công khai, tuyệt đối không lộ Secret Key)
        register_rest_route('dfh/v1', '/payments/guide', [
            'methods' => 'GET',
            'callback' => [self::class, 'payment_guide'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function can_view_order(WP_REST_Request $req): bool
    {
        if (! is_user_logged_in()) {
            return false;
        }
        $uid = get_current_user_id();
        if (current_user_can('dfh_manage_orders')) {
            return true;
        }
        global $wpdb;
        $orderId = (int) $req['id'];
        $isCust = (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . DFH_DB::table('orders') . ' WHERE id = %d AND customer_id = %d', $orderId, $uid));
        if ($isCust) {
            return true;
        }

        return (bool) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . DFH_DB::table('order_escorts') . ' WHERE order_id = %d AND escort_id = %d', $orderId, $uid));
    }

    public static function availability(WP_REST_Request $req): WP_REST_Response
    {
        $date = sanitize_text_field((string) ($req->get_param('date') ?: wp_date('Y-m-d')));
        $duration = max(1, min(8, (int) ($req->get_param('duration') ?: 2)));
        $required = max(1, min(3, (int) ($req->get_param('required') ?: 1)));

        $slots = [];
        for ($hour = 8; $hour <= 22 - $duration; $hour++) {
            $start = $hour * 60;
            $end = ($hour + $duration) * 60;
            $avail = DFH_Engine::find_available_escorts($date, $start, $end);
            if (count($avail) >= $required) {
                $slots[] = [
                    'start_minute' => $start,
                    'label' => sprintf('%02d:00 - %02d:00', $hour, $hour + $duration),
                    'available_escorts' => count($avail),
                ];
            }
        }

        return new WP_REST_Response(['date' => $date, 'duration_hours' => $duration, 'slots' => $slots], 200);
    }

    public static function order_live(WP_REST_Request $req): WP_REST_Response
    {
        global $wpdb;
        $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d', (int) $req['id']));
        if (! $order) {
            return new WP_REST_Response(['message' => 'Không tìm thấy đơn hàng'], 404);
        }

        $elapsed = 0;
        if ($order->started_at) {
            $ref = $order->completed_at ?: ($order->paused_at ?: current_time('mysql'));
            $elapsed = max(0, (strtotime((string) $ref) - strtotime((string) $order->started_at)) - (int) $order->paused_seconds);
        }

        $statusMeta = DFH_Engine::status_meta((string) $order->service_status);

        return new WP_REST_Response([
            'order_id' => (int) $order->id,
            'order_code' => $order->order_code,
            'service_status' => $order->service_status,
            'service_status_label' => $statusMeta['label'],
            'service_status_color' => $statusMeta['hex'],
            'payment_status' => $order->payment_status,
            'payment_status_label' => DFH_Payment_State::label((string) $order->payment_status),
            'progress_percent' => (int) $order->progress_percent,
            'elapsed_seconds' => $elapsed,
            'paused_seconds' => (int) $order->paused_seconds,
        ], 200);
    }

    public static function order_messages(WP_REST_Request $req): WP_REST_Response
    {
        global $wpdb;
        $orderId = (int) $req['id'];
        $afterId = max(0, (int) $req->get_param('after_id'));
        $isAdmin = current_user_can('dfh_manage_orders');

        $sql = 'SELECT m.*, u.display_name FROM ' . DFH_DB::table('messages') . " m
                LEFT JOIN {$wpdb->users} u ON u.ID = m.sender_id
                WHERE m.order_id = %d AND m.id > %d " . ($isAdmin ? '' : 'AND m.is_internal_note = 0 ') . 'ORDER BY m.id ASC LIMIT 100';
        $rows = $wpdb->get_results($wpdb->prepare($sql, $orderId, $afterId));

        return new WP_REST_Response(['messages' => $rows], 200);
    }

    public static function stream_evidence(WP_REST_Request $req): WP_REST_Response
    {
        global $wpdb;
        $ev = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('order_evidence') . ' WHERE id = %d', (int) $req['id']));
        if (! $ev) {
            return new WP_REST_Response(['message' => 'Không tìm thấy minh chứng'], 404);
        }

        $checkReq = new WP_REST_Request('GET');
        $checkReq->set_param('id', (int) $ev->order_id);
        if (! self::can_view_order($checkReq)) {
            return new WP_REST_Response(['message' => 'Không có quyền truy cập'], 403);
        }

        $uploadDir = wp_upload_dir();
        $fullPath = trailingslashit($uploadDir['basedir']) . 'dfh-private-evidence/' . basename((string) $ev->file_path);
        if (! is_file($fullPath)) {
            return new WP_REST_Response(['message' => 'Không tìm thấy tệp tin'], 404);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($fullPath) ?: 'image/jpeg';
        header('Content-Type: ' . $mime);
        header('Cache-Control: private, max-age=300');
        header('X-Content-Type-Options: nosniff');
        readfile($fullPath);
        exit;
    }

    public static function payment_webhook(WP_REST_Request $req): WP_REST_Response
    {
        $gateway = sanitize_key((string) $req['gateway']);
        $rawBody = (string) $req->get_body();
        $jsonParams = $req->get_json_params();
        $payload = is_array($jsonParams) && ! empty($jsonParams) ? $jsonParams : $req->get_params();
        if (! is_array($payload)) {
            $payload = [];
        }
        unset($payload['gateway']);
        if ($rawBody === '' && ! empty($payload)) {
            $rawBody = (string) wp_json_encode($payload);
        }

        $headers = [];
        foreach ($req->get_headers() as $k => $vals) {
            $headers[str_replace('_', '-', strtolower((string) $k))] = is_array($vals) ? (string) ($vals[0] ?? '') : (string) $vals;
        }

        $res = DFH_Payment_Service::process_webhook($gateway, $headers, $rawBody, $payload);

        return new WP_REST_Response([
            'ok' => $res['ok'],
            'code' => $res['code'],
            'message' => $res['message'],
            'duplicate' => ! empty($res['duplicate']),
            'late_payment' => ! empty($res['late_payment']),
        ], (int) $res['http_status']);
    }

    public static function payment_status(WP_REST_Request $req): WP_REST_Response
    {
        DFH_Payment_Service::expire_overdue_orders();

        global $wpdb;
        $orderId = (int) $req['id'];
        $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d', $orderId));
        if (! $order) {
            return new WP_REST_Response(['ok' => false, 'message' => 'Không tìm thấy đơn hàng'], 404);
        }
        $pay = $wpdb->get_row($wpdb->prepare('SELECT id, payment_code, reference_code, gateway, amount_vnd, refunded_amount_vnd, status, is_sandbox, transfer_content, paid_at, expires_at, late_payment, anomaly_flag FROM ' . DFH_DB::table('payments') . ' WHERE order_id = %d ORDER BY id DESC LIMIT 1', $orderId));
        $timing = DFH_Payment_Service::get_order_hold_timing($order);

        return new WP_REST_Response([
            'ok' => true,
            'order_id' => (int) $order->id,
            'order_code' => (string) $order->order_code,
            'total_vnd' => (int) $order->total_vnd,
            'payment_status' => (string) $order->payment_status,
            'payment_status_code' => DFH_Payment_State::code((string) $order->payment_status),
            'payment_status_label' => DFH_Payment_State::label((string) $order->payment_status),
            'service_status' => (string) $order->service_status,
            'hold_minutes' => $timing['hold_minutes'],
            'hold_expires_at' => $timing['hold_expires_at'],
            'expires_at_unix' => $timing['expires_at_unix'],
            'server_now_unix' => $timing['server_now_unix'],
            'remaining_seconds' => $timing['remaining_seconds'],
            'is_expired' => $timing['is_expired'],
            'payment' => $pay ? [
                'id' => (int) $pay->id,
                'payment_code' => (string) $pay->payment_code,
                'reference_code' => (string) ($pay->reference_code ?? ''),
                'gateway' => (string) $pay->gateway,
                'status' => (string) $pay->status,
                'is_sandbox' => (bool) $pay->is_sandbox,
                'paid_at' => $pay->paid_at,
                'late_payment' => (bool) $pay->late_payment,
                'anomaly_flag' => $pay->anomaly_flag,
            ] : null,
        ], 200);
    }

    public static function payment_receipt(WP_REST_Request $req): WP_REST_Response
    {
        $html = DFH_Payment_Service::render_receipt_html((int) $req['id'], get_current_user_id());
        if ($html === null) {
            return new WP_REST_Response(['ok' => false, 'message' => 'Không có quyền xem biên nhận này (403).'], 403);
        }
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $html;
        exit;
    }

    public static function payment_guide(): WP_REST_Response
    {
        return new WP_REST_Response(DFH_Payment_Service::get_ai_payment_guide(), 200);
    }

    public static function calendar_slots(WP_REST_Request $req): WP_REST_Response
    {
        if (! DFH_Payment_Service::check_rate_limit('cal_slots', 90)) {
            return new WP_REST_Response(['ok' => false, 'message' => 'Quá giới hạn yêu cầu tải lịch (429).'], 429);
        }

        $date = sanitize_text_field((string) ($req->get_param('date') ?: DFH_Calendar::today_vn()));
        $pkgId = max(0, (int) ($req->get_param('package_id') ?: 0));
        $duration = max(1, min(8, (int) ($req->get_param('duration') ?: 2)));
        $itemQty = max(1, min(20, (int) ($req->get_param('item_qty') ?: 1)));
        $coupon = sanitize_text_field((string) ($req->get_param('coupon') ?: ''));
        $rawDesig = (string) ($req->get_param('designated') ?: '');
        $designated = [];
        if ($rawDesig !== '') {
            foreach (explode(',', $rawDesig) as $part) {
                $id = (int) trim($part);
                if ($id > 0) {
                    $designated[] = $id;
                }
            }
        }

        $data = DFH_Calendar::get_day_slots($date, $pkgId, $designated, $duration, $itemQty, $coupon);

        return new WP_REST_Response($data, 200);
    }

    public static function calendar_month_summary(WP_REST_Request $req): WP_REST_Response
    {
        $year = (int) ($req->get_param('year') ?: (int) wp_date('Y'));
        $month = (int) ($req->get_param('month') ?: (int) wp_date('m'));
        $pkgId = max(0, (int) ($req->get_param('package_id') ?: 0));
        $rawDesig = (string) ($req->get_param('designated') ?: '');
        $designated = [];
        if ($rawDesig !== '') {
            foreach (explode(',', $rawDesig) as $part) {
                $id = (int) trim($part);
                if ($id > 0) {
                    $designated[] = $id;
                }
            }
        }

        return new WP_REST_Response(DFH_Calendar::get_month_summary($year, $month, $pkgId, $designated), 200);
    }

    public static function escort_calendar(WP_REST_Request $req): WP_REST_Response
    {
        $uid = get_current_user_id();
        $curUser = wp_get_current_user();
        $isAdmin = current_user_can('dfh_manage_hub') || current_user_can('manage_options');
        $isEscort = current_user_can('dfh_execute_mission') || in_array('dfh_escort', (array) $curUser->roles, true);
        if (! $isAdmin && ! $isEscort) {
            return new WP_REST_Response(['ok' => false, 'message' => 'Chỉ tài khoản Hộ tống hoặc Quản trị viên được xem lịch làm việc Hộ tống (403).'], 403);
        }
        $targetEscort = (int) ($req->get_param('escort_id') ?: $uid);
        if ($targetEscort !== $uid && ! $isAdmin) {
            return new WP_REST_Response(['ok' => false, 'message' => 'Forbidden'], 403);
        }
        $date = sanitize_text_field((string) ($req->get_param('date') ?: DFH_Calendar::today_vn()));

        return new WP_REST_Response(DFH_Calendar::get_escort_day_timeline($targetEscort, $date), 200);
    }
}
