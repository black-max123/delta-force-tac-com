<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Payment Gateway Interface chuẩn hóa cho toàn bộ 7 phương thức thanh toán của Delta Force Service Hub:
 * bank_transfer, vietqr, payos, vnpay, momo, zalopay, sandbox.
 */
interface DFH_Payment_Gateway_Interface
{
    public function code(): string;

    public function name(): string;

    public function description(): string;

    public function supports_qr(): bool;

    public function supports_webhook(): bool;

    public function supports_refund(): bool;

    /**
     * Danh sách trường cấu hình công khai (hiển thị trên Admin).
     *
     * @return array<string, array{label: string, placeholder: string, required_live: bool}>
     */
    public function public_config_fields(): array;

    /**
     * Danh sách trường khóa bí mật (chỉ lưu mã hóa AES-256-CBC ở Backend, tuyệt đối không xuất ra HTML/JS/API/Log).
     *
     * @return array<string, array{label: string, required_live: bool}>
     */
    public function secret_config_fields(): array;

    /**
     * Kiểm tra đã cấu hình đủ thông tin hợp lệ để vận hành giao dịch thật hay chưa.
     *
     * @param  array<string, string>  $pub
     * @param  array<string, string>  $sec
     */
    public function is_live_configured(array $pub, array $sec): bool;

    /**
     * Khởi tạo phiên thanh toán / sinh QR / nội dung chuyển khoản riêng cho đơn hàng.
     *
     * @param  array<string, string>  $pub
     * @param  array<string, string>  $sec
     * @return array{ok: bool, qr_payload: string, qr_svg: string, checkout_url: string, transfer_content: string, provider_txn_id: string, instructions: list<string>, error?: string}
     */
    public function create_payment_intent(object $order, object $payment, array $pub, array $sec, bool $sandbox): array;

    /**
     * Xác minh chữ ký và chuẩn hóa dữ liệu Webhook/IPN chính thức từ nhà cung cấp.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $pub
     * @param  array<string, string>  $sec
     * @return array{valid_signature: bool, event_id: string, payment_code: string, order_code: string, provider_txn_id: string, amount_vnd: int, status: string, error?: string}
     */
    public function verify_webhook(array $headers, string $raw_body, array $payload, array $pub, array $sec, bool $sandbox): array;

    /**
     * Kiểm tra kết nối API cổng thanh toán từ WP Admin (không tạo giao dịch thật).
     *
     * @param  array<string, string>  $pub
     * @param  array<string, string>  $sec
     * @return array{ok: bool, message: string}
     */
    public function test_connection(array $pub, array $sec, bool $sandbox): array;

    /**
     * Thực thi hoàn tiền (luôn Sandbox nếu chưa đủ điều kiện Live & chưa được Admin phê duyệt).
     *
     * @param  array<string, string>  $pub
     * @param  array<string, string>  $sec
     * @return array{ok: bool, provider_refund_id: string, message: string}
     */
    public function execute_refund(object $payment, object $refund, array $pub, array $sec, bool $sandbox): array;
}
