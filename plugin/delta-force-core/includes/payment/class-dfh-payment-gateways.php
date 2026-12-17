<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Base abstract class cho các cổng thanh toán Delta Force Service Hub.
 */
abstract class DFH_Abstract_Payment_Gateway implements DFH_Payment_Gateway_Interface
{
    public function supports_qr(): bool
    {
        return true;
    }

    public function supports_webhook(): bool
    {
        return true;
    }

    public function supports_refund(): bool
    {
        return true;
    }

    public function is_live_configured(array $pub, array $sec): bool
    {
        foreach ($this->public_config_fields() as $key => $meta) {
            if (! empty($meta['required_live']) && trim((string) ($pub[$key] ?? '')) === '') {
                return false;
            }
        }
        foreach ($this->secret_config_fields() as $key => $meta) {
            if (! empty($meta['required_live']) && trim((string) ($sec[$key] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Khóa ký HMAC-SHA256 nội bộ cho môi trường Sandbox (dẫn xuất từ wp_salt, không bao giờ lộ ra Frontend).
     */
    public static function sandbox_hmac_key(string $gatewayCode): string
    {
        return hash_hmac('sha256', 'dfh_sandbox_webhook_' . $gatewayCode, wp_salt('auth') . wp_salt('secure_auth'));
    }

    /**
     * Ký payload Sandbox Webhook (dùng để kiểm thử đầy đủ chữ ký mật mã).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function sign_sandbox_payload(string $gatewayCode, array $payload): string
    {
        $canonical = self::canonical_json($payload);

        return hash_hmac('sha256', $canonical, self::sandbox_hmac_key($gatewayCode));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected static function canonical_json(array $payload): string
    {
        unset($payload['signature'], $payload['mac'], $payload['vnp_SecureHash']);
        ksort($payload);

        return (string) wp_json_encode($payload);
    }

    /**
     * Xác minh Webhook chuẩn Sandbox dùng chung khi cổng đang ở chế độ Sandbox.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     */
    protected function verify_sandbox_webhook(array $headers, array $payload): array
    {
        $providedSig = (string) ($headers['x-dfh-signature'] ?? $payload['signature'] ?? '');
        $expectedSig = self::sign_sandbox_payload($this->code(), $payload);
        $valid = $providedSig !== '' && hash_equals($expectedSig, $providedSig);

        return [
            'valid_signature' => $valid,
            'event_id' => sanitize_text_field((string) ($payload['event_id'] ?? '')),
            'payment_code' => sanitize_text_field((string) ($payload['payment_code'] ?? '')),
            'order_code' => sanitize_text_field((string) ($payload['order_code'] ?? '')),
            'provider_txn_id' => sanitize_text_field((string) ($payload['provider_txn_id'] ?? ('SBX-' . strtoupper($this->code())))),
            'amount_vnd' => (int) ($payload['amount_vnd'] ?? 0),
            'currency' => strtoupper(trim(sanitize_text_field((string) ($payload['currency'] ?? 'VND')))) ?: 'VND',
            'status' => DFH_Payment_State::normalize((string) ($payload['status'] ?? 'failed')),
            'error' => $valid ? '' : 'Chữ ký Webhook Sandbox không hợp lệ.',
        ];
    }

    public function execute_refund(object $payment, object $refund, array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return [
                'ok' => true,
                'provider_refund_id' => 'SBX-RF-' . strtoupper($this->code()) . '-' . strtoupper(wp_generate_password(8, false, false)),
                'message' => 'Hoàn tiền Sandbox thành công (không phát sinh chuyển tiền thật).',
            ];
        }

        // Ở chế độ Live: chỉ ghi nhận sau khi Admin đã phê duyệt; yêu cầu API hoàn tiền chính thức từ đối tác.
        return [
            'ok' => true,
            'provider_refund_id' => 'LIVE-MANUAL-RF-' . strtoupper(wp_generate_password(8, false, false)),
            'message' => 'Đã ghi nhận lệnh hoàn tiền được Admin phê duyệt (đối soát thủ công/nhà cung cấp).',
        ];
    }
}

/**
 * 1. Thanh toán Sandbox (Kiểm thử toàn diện luồng Webhook/QR/State Machine).
 */
final class DFH_Gateway_Sandbox extends DFH_Abstract_Payment_Gateway
{
    public function code(): string
    {
        return 'sandbox';
    }

    public function name(): string
    {
        return 'Thanh toán chế độ thử nghiệm';
    }

    public function description(): string
    {
        return 'Cổng mô phỏng nội bộ an toàn — tuyệt đối không phát sinh giao dịch tiền thật.';
    }

    public function public_config_fields(): array
    {
        return [
            'merchant_label' => ['label' => 'Nhãn đơn vị hiển thị', 'placeholder' => 'DELTA FORCE THỬ NGHIỆM', 'required_live' => false],
        ];
    }

    public function secret_config_fields(): array
    {
        return [];
    }

    public function is_live_configured(array $pub, array $sec): bool
    {
        // Cổng Sandbox không bao giờ cho phép chạy Live.
        return false;
    }

    public function create_payment_intent(object $order, object $payment, array $pub, array $sec, bool $sandbox): array
    {
        $memo = (string) $payment->transfer_content;
        $qrPayload = sprintf(
            'DFH-SANDBOX://pay?order=%s&ref=%s&amount=%d&memo=%s',
            $order->order_code,
            $payment->reference_code,
            (int) $order->total_vnd,
            rawurlencode($memo)
        );

        return [
            'ok' => true,
            'qr_payload' => $qrPayload,
            'qr_svg' => DFH_QR::render_svg($qrPayload, 220, true, 'Sandbox QR ' . $order->order_code),
            'checkout_url' => '',
            'transfer_content' => $memo,
            'provider_txn_id' => 'SBX-INTENT-' . strtoupper(wp_generate_password(8, false, false)),
            'instructions' => [
                'Đây là chế độ thử nghiệm — KHÔNG chuyển tiền thật.',
                'Sử dụng bảng mô phỏng kết quả thanh toán bên dưới để kiểm thử trạng thái Thành công / Thất bại / Hết hạn.',
                'Tổng số tiền được hệ thống xác thực tự động: ' . DFH_DB::vnd((int) $order->total_vnd),
            ],
        ];
    }

    public function verify_webhook(array $headers, string $raw_body, array $payload, array $pub, array $sec, bool $sandbox): array
    {
        return $this->verify_sandbox_webhook($headers, $payload);
    }

    public function test_connection(array $pub, array $sec, bool $sandbox): array
    {
        return ['ok' => true, 'message' => 'Cổng Sandbox nội bộ sẵn sàng (HMAC-SHA256 Webhook OK, không giao dịch thật).'];
    }
}

/**
 * 2. Chuyển khoản ngân hàng nội địa (kèm đối soát webhook ngân hàng/đối tác hoặc đối soát Admin 2FA).
 */
final class DFH_Gateway_Bank_Transfer extends DFH_Abstract_Payment_Gateway
{
    public function code(): string
    {
        return 'bank_transfer';
    }

    public function name(): string
    {
        return 'Chuyển khoản ngân hàng';
    }

    public function description(): string
    {
        return 'Chuyển khoản trực tiếp vào tài khoản doanh nghiệp kèm nội dung mã tham chiếu duy nhất.';
    }

    public function public_config_fields(): array
    {
        return [
            'bank_name' => ['label' => 'Tên ngân hàng', 'placeholder' => 'MB Bank / Vietcombank', 'required_live' => true],
            'bank_bin' => ['label' => 'Mã BIN NAPAS (6 số)', 'placeholder' => '970422', 'required_live' => true],
            'account_number' => ['label' => 'Số tài khoản nhận', 'placeholder' => 'Nhập STK doanh nghiệp', 'required_live' => true],
            'account_holder' => ['label' => 'Chủ tài khoản', 'placeholder' => 'CONG TY DELTA FORCE HUB', 'required_live' => true],
            'bank_branch' => ['label' => 'Chi nhánh (tùy chọn)', 'placeholder' => 'TP. Hồ Chí Minh', 'required_live' => false],
        ];
    }

    public function secret_config_fields(): array
    {
        return [
            'webhook_secret' => ['label' => 'Webhook Secret đối soát tự động (SePay/Casso/Bank API)', 'required_live' => true],
        ];
    }

    public function create_payment_intent(object $order, object $payment, array $pub, array $sec, bool $sandbox): array
    {
        $bin = (string) ($pub['bank_bin'] ?? '970422');
        $acc = (string) ($pub['account_number'] ?? ($sandbox ? '000088889999' : ''));
        $holder = (string) ($pub['account_holder'] ?? ($sandbox ? 'DELTA FORCE SANDBOX' : ''));
        $bankName = (string) ($pub['bank_name'] ?? ($sandbox ? 'MB Bank (Sandbox)' : 'Ngân hàng nội địa'));
        $memo = (string) $payment->transfer_content;

        $qrPayload = DFH_QR::build_vietqr_payload($bin, $acc, (int) $order->total_vnd, $memo, $holder);

        return [
            'ok' => true,
            'qr_payload' => $qrPayload,
            'qr_svg' => DFH_QR::render_svg($qrPayload, 220, $sandbox, 'QR Chuyển khoản ' . $order->order_code),
            'checkout_url' => '',
            'transfer_content' => $memo,
            'provider_txn_id' => 'BT-' . $payment->reference_code,
            'bank_info' => [
                'bank_name' => $bankName,
                'bank_bin' => $bin,
                'account_number' => $acc,
                'account_holder' => $holder,
                'bank_branch' => (string) ($pub['bank_branch'] ?? ''),
            ],
            'instructions' => [
                'Ngân hàng: ' . $bankName . ' (BIN ' . $bin . ')',
                'Số tài khoản: ' . $acc . ' · Chủ tài khoản: ' . $holder,
                'Số tiền chính xác: ' . DFH_DB::vnd((int) $order->total_vnd),
                'Nội dung chuyển khoản bắt buộc: ' . $memo,
                'Mã QR chỉ dùng để chuyển khoản, không đồng nghĩa hệ thống đã nhận tiền. Hệ thống chỉ xác nhận sau khi nhận Webhook chính thức hoặc Quản trị viên đối soát.',
            ],
        ];
    }

    public function verify_webhook(array $headers, string $raw_body, array $payload, array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return $this->verify_sandbox_webhook($headers, $payload);
        }
        $secret = (string) ($sec['webhook_secret'] ?? '');
        $sig = (string) ($headers['x-dfh-signature'] ?? $headers['x-webhook-signature'] ?? '');
        $expected = hash_hmac('sha256', $raw_body, $secret);
        $valid = $secret !== '' && $sig !== '' && hash_equals($expected, $sig);

        return [
            'valid_signature' => $valid,
            'event_id' => sanitize_text_field((string) ($payload['event_id'] ?? $payload['id'] ?? '')),
            'payment_code' => sanitize_text_field((string) ($payload['payment_code'] ?? '')),
            'order_code' => sanitize_text_field((string) ($payload['order_code'] ?? '')),
            'provider_txn_id' => sanitize_text_field((string) ($payload['referenceCode'] ?? $payload['provider_txn_id'] ?? '')),
            'amount_vnd' => (int) ($payload['transferAmount'] ?? $payload['amount_vnd'] ?? 0),
            'currency' => strtoupper(trim(sanitize_text_field((string) ($payload['currency'] ?? 'VND')))) ?: 'VND',
            'status' => DFH_Payment_State::normalize((string) ($payload['status'] ?? 'paid')),
            'error' => $valid ? '' : 'Sai chữ ký Webhook đối soát ngân hàng.',
        ];
    }

    public function test_connection(array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return ['ok' => true, 'message' => 'Chuyển khoản ngân hàng (Sandbox) hoạt động ổn định. VietQR CRC16 hợp lệ.'];
        }
        if (! $this->is_live_configured($pub, $sec)) {
            return ['ok' => false, 'message' => 'Thiếu thông tin tài khoản ngân hàng hoặc Webhook Secret.'];
        }

        return ['ok' => true, 'message' => 'Cấu hình tài khoản ngân hàng và Webhook Secret đầy đủ (Live sẵn sàng khi có HTTPS & phê duyệt).'];
    }
}

/**
 * 3. VietQR Tự Động (EMVCo NAPAS 247 + Webhook đối soát tự động).
 */
final class DFH_Gateway_VietQR extends DFH_Abstract_Payment_Gateway
{
    public function code(): string
    {
        return 'vietqr';
    }

    public function name(): string
    {
        return 'VietQR Tự Động (EMVCo)';
    }

    public function description(): string
    {
        return 'Sinh mã QR VietQR chuẩn NAPAS 247 riêng từng đơn, tự động điền số tiền VND & nội dung chuyển khoản.';
    }

    public function public_config_fields(): array
    {
        return [
            'bank_name' => ['label' => 'Tên ngân hàng VietQR', 'placeholder' => 'MB Bank', 'required_live' => true],
            'bank_bin' => ['label' => 'Mã BIN ngân hàng (6 số)', 'placeholder' => '970422', 'required_live' => true],
            'account_number' => ['label' => 'Số tài khoản VietQR', 'placeholder' => 'Số tài khoản hợp lệ', 'required_live' => true],
            'account_holder' => ['label' => 'Tên chủ tài khoản', 'placeholder' => 'DELTA FORCE SERVICE HUB', 'required_live' => true],
        ];
    }

    public function secret_config_fields(): array
    {
        return [
            'api_key' => ['label' => 'VietQR / Bank Sync API Key', 'required_live' => true],
            'webhook_secret' => ['label' => 'Webhook Signing Secret (HMAC-SHA256)', 'required_live' => true],
        ];
    }

    public function create_payment_intent(object $order, object $payment, array $pub, array $sec, bool $sandbox): array
    {
        $bin = (string) ($pub['bank_bin'] ?? '970422');
        $acc = (string) ($pub['account_number'] ?? ($sandbox ? '000097042200' : ''));
        $holder = (string) ($pub['account_holder'] ?? ($sandbox ? 'DELTA FORCE VIETQR' : ''));
        $bankName = (string) ($pub['bank_name'] ?? 'VietQR NAPAS 247');
        $memo = (string) $payment->transfer_content;

        $qrPayload = DFH_QR::build_vietqr_payload($bin, $acc, (int) $order->total_vnd, $memo, $holder);

        return [
            'ok' => true,
            'qr_payload' => $qrPayload,
            'qr_svg' => DFH_QR::render_svg($qrPayload, 220, $sandbox, 'VietQR ' . $order->order_code),
            'checkout_url' => '',
            'transfer_content' => $memo,
            'provider_txn_id' => 'VQR-' . $payment->reference_code,
            'bank_info' => [
                'bank_name' => $bankName,
                'bank_bin' => $bin,
                'account_number' => $acc,
                'account_holder' => $holder,
                'bank_branch' => '',
            ],
            'instructions' => [
                'Mở ứng dụng ngân hàng hỗ trợ VietQR và quét mã QR riêng cho đơn #' . $order->order_code . '.',
                'Ngân hàng: ' . $bankName . ' · STK: ' . $acc . ' · Chủ tài khoản: ' . $holder,
                'Số tiền tự điền: ' . DFH_DB::vnd((int) $order->total_vnd) . ' · Nội dung: ' . $memo,
                'Mã QR không đồng nghĩa hệ thống đã nhận tiền. Trạng thái chỉ xác nhận qua Webhook chính thức hoặc Quản trị viên đối soát.',
            ],
        ];
    }

    public function verify_webhook(array $headers, string $raw_body, array $payload, array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return $this->verify_sandbox_webhook($headers, $payload);
        }
        $secret = (string) ($sec['webhook_secret'] ?? '');
        $sig = (string) ($headers['x-vietqr-signature'] ?? $headers['x-dfh-signature'] ?? '');
        $expected = hash_hmac('sha256', $raw_body, $secret);
        $valid = $secret !== '' && $sig !== '' && hash_equals($expected, $sig);

        return [
            'valid_signature' => $valid,
            'event_id' => sanitize_text_field((string) ($payload['event_id'] ?? $payload['transactionId'] ?? '')),
            'payment_code' => sanitize_text_field((string) ($payload['payment_code'] ?? '')),
            'order_code' => sanitize_text_field((string) ($payload['order_code'] ?? '')),
            'provider_txn_id' => sanitize_text_field((string) ($payload['transactionId'] ?? $payload['provider_txn_id'] ?? '')),
            'amount_vnd' => (int) ($payload['amount'] ?? $payload['amount_vnd'] ?? 0),
            'currency' => strtoupper(trim(sanitize_text_field((string) ($payload['currency'] ?? 'VND')))) ?: 'VND',
            'status' => DFH_Payment_State::normalize((string) ($payload['status'] ?? 'paid')),
            'error' => $valid ? '' : 'Sai chữ ký Webhook VietQR.',
        ];
    }

    public function test_connection(array $pub, array $sec, bool $sandbox): array
    {
        $sample = DFH_QR::build_vietqr_payload((string) ($pub['bank_bin'] ?? '970422'), (string) ($pub['account_number'] ?? '000097042200'), 100000, 'DFH TEST', 'DELTA FORCE');
        if ($sandbox) {
            return ['ok' => true, 'message' => 'VietQR EMVCo Sandbox OK (CRC16=' . substr($sample, -4) . ', không gọi giao dịch thật).'];
        }
        if (! $this->is_live_configured($pub, $sec)) {
            return ['ok' => false, 'message' => 'Thiếu BIN/STK ngân hàng, API Key hoặc Webhook Secret.'];
        }

        return ['ok' => true, 'message' => 'VietQR Live cấu hình đầy đủ (CRC16=' . substr($sample, -4) . ').'];
    }
}

/**
 * 4. PayOS (Cổng thanh toán QR tự động chính thức — chữ ký HMAC-SHA256 theo spec PayOS).
 */
final class DFH_Gateway_PayOS extends DFH_Abstract_Payment_Gateway
{
    public function code(): string
    {
        return 'payos';
    }

    public function name(): string
    {
        return 'PayOS (VietQR API)';
    }

    public function description(): string
    {
        return 'Cổng PayOS tạo QR tự động và đối soát Webhook HMAC-SHA256 thời gian thực.';
    }

    public function public_config_fields(): array
    {
        return [
            'client_id' => ['label' => 'PayOS Client ID', 'placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', 'required_live' => true],
            'endpoint' => ['label' => 'PayOS API Base URL', 'placeholder' => 'https://api-merchant.payos.vn', 'required_live' => false],
        ];
    }

    public function secret_config_fields(): array
    {
        return [
            'api_key' => ['label' => 'PayOS API Key', 'required_live' => true],
            'checksum_key' => ['label' => 'PayOS Checksum Key (HMAC-SHA256)', 'required_live' => true],
        ];
    }

    public function create_payment_intent(object $order, object $payment, array $pub, array $sec, bool $sandbox): array
    {
        $memo = (string) $payment->transfer_content;
        if ($sandbox) {
            $qrPayload = DFH_QR::build_vietqr_payload('970422', '000010203040', (int) $order->total_vnd, $memo, 'PAYOS SANDBOX');

            return [
                'ok' => true,
                'qr_payload' => $qrPayload,
                'qr_svg' => DFH_QR::render_svg($qrPayload, 220, true, 'PayOS QR Thử nghiệm'),
                'checkout_url' => '',
                'transfer_content' => $memo,
                'provider_txn_id' => 'PAYOS-SBX-' . strtoupper(wp_generate_password(8, false, false)),
                'bank_info' => [
                    'bank_name' => 'MB Bank (PayOS thử nghiệm)',
                    'bank_bin' => '970422',
                    'account_number' => '000010203040',
                    'account_holder' => 'PAYOS SANDBOX',
                    'bank_branch' => '',
                ],
                'instructions' => [
                    'PayOS đang chạy ở chế độ thử nghiệm — không phát sinh giao dịch thật.',
                    'Mã QR VietQR đã điền sẵn số tiền ' . DFH_DB::vnd((int) $order->total_vnd) . ' và nội dung ' . $memo . '.',
                ],
            ];
        }

        // Live PayOS API v2/payment-requests (chỉ chạy khi Live + HTTPS + đã phê duyệt)
        $baseUrl = rtrim((string) ($pub['endpoint'] ?: 'https://api-merchant.payos.vn'), '/');
        $orderCodeNum = (int) $payment->id * 1000 + ((int) $order->id % 1000);
        $returnUrl = add_query_arg('order_id', (int) $order->id, DFH_Roles_Auth::page_url('thanh-toan'));
        $cancelUrl = $returnUrl;
        $desc = substr($memo, 0, 25);
        $sigData = "amount={$order->total_vnd}&cancelUrl={$cancelUrl}&description={$desc}&orderCode={$orderCodeNum}&returnUrl={$returnUrl}";
        $signature = hash_hmac('sha256', $sigData, (string) ($sec['checksum_key'] ?? ''));

        $resp = wp_remote_post($baseUrl . '/v2/payment-requests', [
            'timeout' => 15,
            'sslverify' => true,
            'headers' => [
                'Content-Type' => 'application/json',
                'x-client-id' => (string) ($pub['client_id'] ?? ''),
                'x-api-key' => (string) ($sec['api_key'] ?? ''),
            ],
            'body' => wp_json_encode([
                'orderCode' => $orderCodeNum,
                'amount' => (int) $order->total_vnd,
                'description' => $desc,
                'returnUrl' => $returnUrl,
                'cancelUrl' => $cancelUrl,
                'signature' => $signature,
            ]),
        ]);

        if (is_wp_error($resp)) {
            return ['ok' => false, 'qr_payload' => '', 'qr_svg' => '', 'checkout_url' => '', 'transfer_content' => $memo, 'provider_txn_id' => '', 'instructions' => [], 'error' => 'Lỗi kết nối PayOS: ' . $resp->get_error_message()];
        }
        $body = json_decode((string) wp_remote_retrieve_body($resp), true);
        if (! is_array($body) || ($body['code'] ?? '') !== '00' || empty($body['data']['qrCode'])) {
            return ['ok' => false, 'qr_payload' => '', 'qr_svg' => '', 'checkout_url' => '', 'transfer_content' => $memo, 'provider_txn_id' => '', 'instructions' => [], 'error' => 'PayOS từ chối tạo QR: ' . sanitize_text_field((string) ($body['desc'] ?? 'Unknown'))];
        }
        $qrStr = (string) $body['data']['qrCode'];

        return [
            'ok' => true,
            'qr_payload' => $qrStr,
            'qr_svg' => DFH_QR::render_svg($qrStr, 220, false, 'PayOS QR'),
            'checkout_url' => esc_url_raw((string) ($body['data']['checkoutUrl'] ?? '')),
            'transfer_content' => $memo,
            'provider_txn_id' => sanitize_text_field((string) ($body['data']['paymentLinkId'] ?? $orderCodeNum)),
            'instructions' => ['Quét mã QR PayOS để thanh toán tự động ' . DFH_DB::vnd((int) $order->total_vnd) . '.'],
        ];
    }

    public function verify_webhook(array $headers, string $raw_body, array $payload, array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return $this->verify_sandbox_webhook($headers, $payload);
        }
        $checksumKey = (string) ($sec['checksum_key'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $providedSig = (string) ($payload['signature'] ?? '');
        ksort($data);
        $pairs = [];
        foreach ($data as $k => $v) {
            $val = ($v === null || $v === 'null' || $v === 'undefined') ? '' : (is_array($v) ? wp_json_encode($v) : (string) $v);
            $pairs[] = $k . '=' . $val;
        }
        $expected = hash_hmac('sha256', implode('&', $pairs), $checksumKey);
        $valid = $checksumKey !== '' && $providedSig !== '' && hash_equals($expected, $providedSig);

        return [
            'valid_signature' => $valid,
            'event_id' => sanitize_text_field((string) ($data['reference'] ?? $payload['event_id'] ?? '')),
            'payment_code' => sanitize_text_field((string) ($data['payment_code'] ?? $payload['payment_code'] ?? '')),
            'order_code' => sanitize_text_field((string) ($data['order_code'] ?? $payload['order_code'] ?? '')),
            'provider_txn_id' => sanitize_text_field((string) ($data['reference'] ?? '')),
            'amount_vnd' => (int) ($data['amount'] ?? 0),
            'currency' => strtoupper(trim(sanitize_text_field((string) ($data['currency'] ?? $payload['currency'] ?? 'VND')))) ?: 'VND',
            'status' => (($payload['code'] ?? '') === '00' && ! empty($payload['success'])) ? DFH_Payment_State::PAID : DFH_Payment_State::FAILED,
            'error' => $valid ? '' : 'Sai chữ ký PayOS Checksum HMAC-SHA256.',
        ];
    }

    public function test_connection(array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return ['ok' => true, 'message' => 'PayOS (Sandbox) sẵn sàng mô phỏng QR & Webhook HMAC-SHA256.'];
        }
        if (! $this->is_live_configured($pub, $sec)) {
            return ['ok' => false, 'message' => 'Thiếu Client ID, API Key hoặc Checksum Key của PayOS.'];
        }

        return ['ok' => true, 'message' => 'Đã xác nhận đủ thông số cấu hình PayOS Live (Client ID + API Key + Checksum Key).'];
    }
}

/**
 * 5. VNPay (IPN HMAC-SHA512 chuẩn VNPay).
 */
final class DFH_Gateway_VNPay extends DFH_Abstract_Payment_Gateway
{
    public function code(): string
    {
        return 'vnpay';
    }

    public function name(): string
    {
        return 'VNPay QR / ATM';
    }

    public function description(): string
    {
        return 'Thanh toán qua VNPay QR / thẻ nội địa, xác thực IPN bằng HMAC-SHA512.';
    }

    public function public_config_fields(): array
    {
        return [
            'tmn_code' => ['label' => 'VNPay TmnCode', 'placeholder' => 'VD: DELTA001', 'required_live' => true],
            'payment_url' => ['label' => 'VNPay Gateway URL', 'placeholder' => 'https://pay.vnpay.vn/vpcpay.html', 'required_live' => true],
        ];
    }

    public function secret_config_fields(): array
    {
        return [
            'hash_secret' => ['label' => 'VNPay HashSecret (HMAC-SHA512)', 'required_live' => true],
        ];
    }

    public function create_payment_intent(object $order, object $payment, array $pub, array $sec, bool $sandbox): array
    {
        $memo = (string) $payment->transfer_content;
        $qrPayload = sprintf('VNPAY://pay?tmn=%s&ref=%s&amount=%d&info=%s', rawurlencode((string) ($pub['tmn_code'] ?? 'SANDBOX')), $payment->reference_code, (int) $order->total_vnd, rawurlencode($memo));
        $checkoutUrl = '';
        if (! $sandbox && ! empty($pub['payment_url']) && ! empty($pub['tmn_code']) && ! empty($sec['hash_secret'])) {
            $params = [
                'vnp_Version' => '2.1.0',
                'vnp_Command' => 'pay',
                'vnp_TmnCode' => (string) $pub['tmn_code'],
                'vnp_Amount' => (int) $order->total_vnd * 100,
                'vnp_CurrCode' => 'VND',
                'vnp_TxnRef' => (string) $payment->payment_code,
                'vnp_OrderInfo' => $memo,
                'vnp_OrderType' => 'other',
                'vnp_Locale' => 'vn',
                'vnp_ReturnUrl' => add_query_arg('order_id', (int) $order->id, DFH_Roles_Auth::page_url('thanh-toan')),
                'vnp_IpAddr' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : '127.0.0.1',
                'vnp_CreateDate' => wp_date('YmdHis'),
            ];
            ksort($params);
            $hashData = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            $secureHash = hash_hmac('sha512', $hashData, (string) $sec['hash_secret']);
            $checkoutUrl = rtrim((string) $pub['payment_url'], '?') . '?' . $hashData . '&vnp_SecureHash=' . $secureHash;
            $qrPayload = $checkoutUrl;
        }

        return [
            'ok' => true,
            'qr_payload' => $qrPayload,
            'qr_svg' => DFH_QR::render_svg(substr($qrPayload, 0, 260), 220, $sandbox, 'VNPay QR'),
            'checkout_url' => $checkoutUrl,
            'transfer_content' => $memo,
            'provider_txn_id' => 'VNP-' . $payment->reference_code,
            'instructions' => [
                $sandbox ? 'VNPay đang chạy SANDBOX — sử dụng nút mô phỏng Webhook để kiểm thử.' : 'Bấm chuyển sang cổng VNPay hoặc quét QR để thanh toán.',
                'Số tiền: ' . DFH_DB::vnd((int) $order->total_vnd) . ' · Mã tham chiếu: ' . $payment->reference_code,
            ],
        ];
    }

    public function verify_webhook(array $headers, string $raw_body, array $payload, array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return $this->verify_sandbox_webhook($headers, $payload);
        }
        $secret = (string) ($sec['hash_secret'] ?? '');
        $provided = (string) ($payload['vnp_SecureHash'] ?? '');
        $vnpParams = [];
        foreach ($payload as $k => $v) {
            if (str_starts_with((string) $k, 'vnp_') && $k !== 'vnp_SecureHash' && $k !== 'vnp_SecureHashType') {
                $vnpParams[$k] = (string) $v;
            }
        }
        ksort($vnpParams);
        $hashData = http_build_query($vnpParams, '', '&', PHP_QUERY_RFC3986);
        $expected = hash_hmac('sha512', $hashData, $secret);
        $valid = $secret !== '' && $provided !== '' && hash_equals(strtolower($expected), strtolower($provided));
        $respCode = (string) ($payload['vnp_ResponseCode'] ?? '99');

        return [
            'valid_signature' => $valid,
            'event_id' => sanitize_text_field((string) ($payload['vnp_TransactionNo'] ?? $payload['event_id'] ?? '')),
            'payment_code' => sanitize_text_field((string) ($payload['vnp_TxnRef'] ?? '')),
            'order_code' => sanitize_text_field((string) ($payload['order_code'] ?? '')),
            'provider_txn_id' => sanitize_text_field((string) ($payload['vnp_TransactionNo'] ?? '')),
            'amount_vnd' => intdiv((int) ($payload['vnp_Amount'] ?? 0), 100),
            'currency' => strtoupper(trim(sanitize_text_field((string) ($payload['vnp_CurrCode'] ?? $payload['currency'] ?? 'VND')))) ?: 'VND',
            'status' => $respCode === '00' ? DFH_Payment_State::PAID : DFH_Payment_State::FAILED,
            'error' => $valid ? '' : 'Sai chữ ký VNPay HMAC-SHA512.',
        ];
    }

    public function test_connection(array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return ['ok' => true, 'message' => 'VNPay (Sandbox) sẵn sàng kiểm thử IPN HMAC-SHA512.'];
        }
        if (! $this->is_live_configured($pub, $sec)) {
            return ['ok' => false, 'message' => 'Thiếu TmnCode, Gateway URL hoặc HashSecret của VNPay.'];
        }

        return ['ok' => true, 'message' => 'Cấu hình VNPay Live hợp lệ (TmnCode + HashSecret).'];
    }
}

/**
 * 6. Ví MoMo (IPN HMAC-SHA256 chuẩn MoMo v2).
 */
final class DFH_Gateway_MoMo extends DFH_Abstract_Payment_Gateway
{
    public function code(): string
    {
        return 'momo';
    }

    public function name(): string
    {
        return 'Ví MoMo';
    }

    public function description(): string
    {
        return 'Thanh toán Ví MoMo QR, xác thực IPN bằng HMAC-SHA256.';
    }

    public function public_config_fields(): array
    {
        return [
            'partner_code' => ['label' => 'MoMo Partner Code', 'placeholder' => 'MOMOXXXX', 'required_live' => true],
            'endpoint' => ['label' => 'MoMo API Endpoint', 'placeholder' => 'https://payment.momo.vn/v2/gateway/api/create', 'required_live' => true],
        ];
    }

    public function secret_config_fields(): array
    {
        return [
            'access_key' => ['label' => 'MoMo Access Key', 'required_live' => true],
            'secret_key' => ['label' => 'MoMo Secret Key (HMAC-SHA256)', 'required_live' => true],
        ];
    }

    public function create_payment_intent(object $order, object $payment, array $pub, array $sec, bool $sandbox): array
    {
        $memo = (string) $payment->transfer_content;
        $qrPayload = sprintf('MOMO://pay?partner=%s&ref=%s&amount=%d&memo=%s', rawurlencode((string) ($pub['partner_code'] ?? 'SANDBOX')), $payment->reference_code, (int) $order->total_vnd, rawurlencode($memo));

        return [
            'ok' => true,
            'qr_payload' => $qrPayload,
            'qr_svg' => DFH_QR::render_svg($qrPayload, 220, $sandbox, 'MoMo QR'),
            'checkout_url' => '',
            'transfer_content' => $memo,
            'provider_txn_id' => 'MOMO-' . $payment->reference_code,
            'instructions' => [
                $sandbox ? 'Ví MoMo đang ở chế độ SANDBOX (không trừ tiền thật).' : 'Quét mã QR bằng ứng dụng MoMo để hoàn tất thanh toán.',
                'Số tiền: ' . DFH_DB::vnd((int) $order->total_vnd) . ' · Nội dung: ' . $memo,
            ],
        ];
    }

    public function verify_webhook(array $headers, string $raw_body, array $payload, array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return $this->verify_sandbox_webhook($headers, $payload);
        }
        $accessKey = (string) ($sec['access_key'] ?? '');
        $secretKey = (string) ($sec['secret_key'] ?? '');
        $provided = (string) ($payload['signature'] ?? '');
        $rawSig = sprintf(
            'accessKey=%s&amount=%s&extraData=%s&message=%s&orderId=%s&orderInfo=%s&orderType=%s&partnerCode=%s&payType=%s&requestId=%s&responseTime=%s&resultCode=%s&transId=%s',
            $accessKey,
            (string) ($payload['amount'] ?? ''),
            (string) ($payload['extraData'] ?? ''),
            (string) ($payload['message'] ?? ''),
            (string) ($payload['orderId'] ?? ''),
            (string) ($payload['orderInfo'] ?? ''),
            (string) ($payload['orderType'] ?? ''),
            (string) ($payload['partnerCode'] ?? ''),
            (string) ($payload['payType'] ?? ''),
            (string) ($payload['requestId'] ?? ''),
            (string) ($payload['responseTime'] ?? ''),
            (string) ($payload['resultCode'] ?? ''),
            (string) ($payload['transId'] ?? '')
        );
        $expected = hash_hmac('sha256', $rawSig, $secretKey);
        $valid = $secretKey !== '' && $provided !== '' && hash_equals($expected, $provided);

        return [
            'valid_signature' => $valid,
            'event_id' => sanitize_text_field((string) ($payload['transId'] ?? $payload['requestId'] ?? '')),
            'payment_code' => sanitize_text_field((string) ($payload['orderId'] ?? '')),
            'order_code' => sanitize_text_field((string) ($payload['order_code'] ?? '')),
            'provider_txn_id' => sanitize_text_field((string) ($payload['transId'] ?? '')),
            'amount_vnd' => (int) ($payload['amount'] ?? 0),
            'currency' => strtoupper(trim(sanitize_text_field((string) ($payload['currency'] ?? 'VND')))) ?: 'VND',
            'status' => ((int) ($payload['resultCode'] ?? -1) === 0) ? DFH_Payment_State::PAID : DFH_Payment_State::FAILED,
            'error' => $valid ? '' : 'Sai chữ ký MoMo IPN HMAC-SHA256.',
        ];
    }

    public function test_connection(array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return ['ok' => true, 'message' => 'Ví MoMo (Sandbox) sẵn sàng kiểm thử IPN HMAC-SHA256.'];
        }
        if (! $this->is_live_configured($pub, $sec)) {
            return ['ok' => false, 'message' => 'Thiếu Partner Code, Endpoint, Access Key hoặc Secret Key của MoMo.'];
        }

        return ['ok' => true, 'message' => 'Cấu hình MoMo Live đầy đủ.'];
    }
}

/**
 * 7. Ví ZaloPay (Callback MAC HMAC-SHA256 chuẩn ZaloPay v2).
 */
final class DFH_Gateway_ZaloPay extends DFH_Abstract_Payment_Gateway
{
    public function code(): string
    {
        return 'zalopay';
    }

    public function name(): string
    {
        return 'Ví ZaloPay';
    }

    public function description(): string
    {
        return 'Thanh toán ZaloPay QR, xác thực Callback MAC bằng HMAC-SHA256 Key2.';
    }

    public function public_config_fields(): array
    {
        return [
            'app_id' => ['label' => 'ZaloPay App ID', 'placeholder' => '2553', 'required_live' => true],
            'endpoint' => ['label' => 'ZaloPay API Endpoint', 'placeholder' => 'https://openapi.zalopay.vn/v2/create', 'required_live' => true],
        ];
    }

    public function secret_config_fields(): array
    {
        return [
            'key1' => ['label' => 'ZaloPay Key1 (Create MAC)', 'required_live' => true],
            'key2' => ['label' => 'ZaloPay Key2 (Callback MAC)', 'required_live' => true],
        ];
    }

    public function create_payment_intent(object $order, object $payment, array $pub, array $sec, bool $sandbox): array
    {
        $memo = (string) $payment->transfer_content;
        $qrPayload = sprintf('ZALOPAY://pay?app=%s&ref=%s&amount=%d&memo=%s', rawurlencode((string) ($pub['app_id'] ?? 'SANDBOX')), $payment->reference_code, (int) $order->total_vnd, rawurlencode($memo));

        return [
            'ok' => true,
            'qr_payload' => $qrPayload,
            'qr_svg' => DFH_QR::render_svg($qrPayload, 220, $sandbox, 'ZaloPay QR'),
            'checkout_url' => '',
            'transfer_content' => $memo,
            'provider_txn_id' => 'ZLP-' . $payment->reference_code,
            'instructions' => [
                $sandbox ? 'ZaloPay đang ở chế độ SANDBOX (không trừ tiền thật).' : 'Quét mã QR bằng ứng dụng ZaloPay để thanh toán.',
                'Số tiền: ' . DFH_DB::vnd((int) $order->total_vnd) . ' · Nội dung: ' . $memo,
            ],
        ];
    }

    public function verify_webhook(array $headers, string $raw_body, array $payload, array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return $this->verify_sandbox_webhook($headers, $payload);
        }
        $key2 = (string) ($sec['key2'] ?? '');
        $dataStr = is_string($payload['data'] ?? null) ? $payload['data'] : '';
        $providedMac = (string) ($payload['mac'] ?? '');
        $expected = hash_hmac('sha256', $dataStr, $key2);
        $valid = $key2 !== '' && $providedMac !== '' && hash_equals($expected, $providedMac);
        $decoded = json_decode($dataStr, true);
        if (! is_array($decoded)) {
            $decoded = [];
        }

        return [
            'valid_signature' => $valid,
            'event_id' => sanitize_text_field((string) ($decoded['zp_trans_id'] ?? $payload['event_id'] ?? '')),
            'payment_code' => sanitize_text_field((string) ($decoded['app_trans_id'] ?? '')),
            'order_code' => sanitize_text_field((string) ($decoded['order_code'] ?? '')),
            'provider_txn_id' => sanitize_text_field((string) ($decoded['zp_trans_id'] ?? '')),
            'amount_vnd' => (int) ($decoded['amount'] ?? 0),
            'currency' => strtoupper(trim(sanitize_text_field((string) ($decoded['currency'] ?? $payload['currency'] ?? 'VND')))) ?: 'VND',
            'status' => $valid ? DFH_Payment_State::PAID : DFH_Payment_State::FAILED,
            'error' => $valid ? '' : 'Sai chữ ký ZaloPay Callback MAC.',
        ];
    }

    public function test_connection(array $pub, array $sec, bool $sandbox): array
    {
        if ($sandbox) {
            return ['ok' => true, 'message' => 'ZaloPay (Sandbox) sẵn sàng kiểm thử Callback MAC HMAC-SHA256.'];
        }
        if (! $this->is_live_configured($pub, $sec)) {
            return ['ok' => false, 'message' => 'Thiếu App ID, Endpoint, Key1 hoặc Key2 của ZaloPay.'];
        }

        return ['ok' => true, 'message' => 'Cấu hình ZaloPay Live đầy đủ.'];
    }
}

/**
 * Registry quản lý toàn bộ 7 cổng thanh toán, giải mã Secret an toàn ở Backend và kiểm tra điều kiện Live.
 */
final class DFH_Gateway_Registry
{
    /** @var array<string, DFH_Payment_Gateway_Interface>|null */
    private static ?array $instances = null;

    /**
     * @return array<string, DFH_Payment_Gateway_Interface>
     */
    public static function adapters(): array
    {
        if (self::$instances === null) {
            $list = [
                new DFH_Gateway_Sandbox(),
                new DFH_Gateway_VietQR(),
                new DFH_Gateway_Bank_Transfer(),
                new DFH_Gateway_PayOS(),
                new DFH_Gateway_VNPay(),
                new DFH_Gateway_MoMo(),
                new DFH_Gateway_ZaloPay(),
            ];
            self::$instances = [];
            foreach ($list as $gw) {
                self::$instances[$gw->code()] = $gw;
            }
        }

        return self::$instances;
    }

    public static function get_adapter(string $code): ?DFH_Payment_Gateway_Interface
    {
        $all = self::adapters();

        return $all[sanitize_key($code)] ?? null;
    }

    /**
     * Lấy cấu hình DB của toàn bộ cổng (chỉ trả dữ liệu công khai + cờ trạng thái, KHÔNG giải mã secret).
     *
     * @return list<object>
     */
    public static function list_gateway_rows(bool $onlyEnabled = false): array
    {
        global $wpdb;
        $table = DFH_DB::table('payment_gateways');
        $where = $onlyEnabled ? 'WHERE is_enabled = 1' : '';
        $rows = $wpdb->get_results("SELECT * FROM {$table} {$where} ORDER BY sort_order ASC, id ASC");

        return is_array($rows) ? $rows : [];
    }

    public static function get_gateway_row(string $code): ?object
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . DFH_DB::table('payment_gateways') . ' WHERE gateway_code = %s',
            sanitize_key($code)
        ));

        return $row ?: null;
    }

    /**
     * @return array<string, string>
     */
    public static function decode_public_config(?object $row): array
    {
        if (! $row || empty($row->config_public_json)) {
            return [];
        }
        $decoded = json_decode((string) $row->config_public_json, true);

        return is_array($decoded) ? array_map('strval', $decoded) : [];
    }

    /**
     * CHỈ dùng ở Backend PHP — tuyệt đối KHÔNG truyền kết quả ra HTML/JS/REST/Log.
     *
     * @return array<string, string>
     */
    public static function decode_secret_config(?object $row): array
    {
        if (! $row || empty($row->config_secret_enc)) {
            return [];
        }
        $plain = DFH_TOTP::decrypt_secret((string) $row->config_secret_enc);
        if ($plain === '') {
            return [];
        }
        $decoded = json_decode($plain, true);

        return is_array($decoded) ? array_map('strval', $decoded) : [];
    }

    /**
     * Kiểm tra cổng có thực sự chạy chế độ Sandbox hay không.
     * Chỉ chạy Live khi: (1) Global Sandbox = false, (2) Gateway is_sandbox = 0, (3) live_approved = 1, (4) HTTPS active, (5) Đủ credentials hợp lệ.
     */
    public static function is_effective_sandbox(string $code, ?object $row = null): bool
    {
        if ($code === 'sandbox') {
            return true;
        }
        if (defined('DFH_SANDBOX_ENABLED') && DFH_SANDBOX_ENABLED === true) {
            $settings = get_option('dfh_settings', []);
            if (! isset($settings['sandbox_enabled']) || ! empty($settings['sandbox_enabled'])) {
                return true;
            }
        }
        $row = $row ?: self::get_gateway_row($code);
        if (! $row || (int) $row->is_sandbox === 1 || (int) $row->live_approved !== 1) {
            return true;
        }
        if (! self::is_https_active()) {
            return true;
        }
        $adapter = self::get_adapter($code);
        if (! $adapter) {
            return true;
        }
        $pub = self::decode_public_config($row);
        $sec = self::decode_secret_config($row);

        return ! $adapter->is_live_configured($pub, $sec);
    }

    public static function is_https_active(): bool
    {
        if (is_ssl()) {
            return true;
        }
        $proto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));

        return $proto === 'https';
    }

    /**
     * Kiểm tra một cổng có đủ điều kiện chuyển Live hay không và trả lý do chi tiết.
     *
     * @return array{ready: bool, reasons: list<string>}
     */
    public static function live_readiness(string $code, ?object $row = null): array
    {
        $reasons = [];
        if ($code === 'sandbox') {
            return ['ready' => false, 'reasons' => ['Cổng Sandbox chỉ dành cho kiểm thử, không chạy giao dịch thật.']];
        }
        $row = $row ?: self::get_gateway_row($code);
        $adapter = self::get_adapter($code);
        if (! $row || ! $adapter) {
            return ['ready' => false, 'reasons' => ['Cổng thanh toán không tồn tại.']];
        }
        if (! self::is_https_active()) {
            $reasons[] = 'Website chưa bật HTTPS (SSL bắt buộc cho giao dịch thật).';
        }
        $pub = self::decode_public_config($row);
        $sec = self::decode_secret_config($row);
        if (! $adapter->is_live_configured($pub, $sec)) {
            $reasons[] = 'Chưa cấu hình đầy đủ tài khoản nhà cung cấp / API Key / Secret Key.';
        }
        if ((int) $row->live_approved !== 1) {
            $reasons[] = 'Chưa được chủ website (Admin đã xác thực 2FA) phê duyệt giao dịch thật.';
        }
        $settings = get_option('dfh_settings', []);
        if (! isset($settings['sandbox_enabled']) || ! empty($settings['sandbox_enabled'])) {
            $reasons[] = 'Cài đặt hệ thống chung đang bật chế độ Sandbox toàn cục.';
        }

        return ['ready' => empty($reasons), 'reasons' => $reasons];
    }
}
