<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Payment State Machine tách biệt hoàn toàn với Service Status của đơn hàng.
 *
 * 10 trạng thái chuẩn:
 * UNPAID, PENDING, PROCESSING, PAID, FAILED, EXPIRED, CANCELLED,
 * REFUND_PENDING, PARTIALLY_REFUNDED, REFUNDED.
 */
final class DFH_Payment_State
{
    public const UNPAID = 'unpaid';
    public const PENDING = 'pending';
    public const PROCESSING = 'processing';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';
    public const REFUND_PENDING = 'refund_pending';
    public const PARTIALLY_REFUNDED = 'partially_refunded';
    public const REFUNDED = 'refunded';

    /**
     * Danh sách đầy đủ trạng thái kèm nhãn tiếng Việt và màu Stitch.
     *
     * @return array<string, array{code: string, label: string, badge_class: string, admin_color: string}>
     */
    public static function all(): array
    {
        return [
            self::UNPAID => [
                'code' => 'UNPAID',
                'label' => 'Chưa thanh toán',
                'badge_class' => 'bg-surface-container-high text-on-surface-variant border border-white/15',
                'admin_color' => '#64748b',
            ],
            self::PENDING => [
                'code' => 'PENDING',
                'label' => 'Đang chờ xử lý',
                'badge_class' => 'bg-secondary/15 text-secondary border border-secondary/40',
                'admin_color' => '#d97706',
            ],
            self::PROCESSING => [
                'code' => 'PROCESSING',
                'label' => 'Đang xác minh',
                'badge_class' => 'bg-blue-500/15 text-blue-400 border border-blue-400/40',
                'admin_color' => '#2563eb',
            ],
            self::PAID => [
                'code' => 'PAID',
                'label' => 'Đã thanh toán',
                'badge_class' => 'bg-primary/15 text-primary border border-primary/40',
                'admin_color' => '#15803d',
            ],
            self::FAILED => [
                'code' => 'FAILED',
                'label' => 'Thất bại',
                'badge_class' => 'bg-error-container/40 text-error border border-error/50',
                'admin_color' => '#dc2626',
            ],
            self::EXPIRED => [
                'code' => 'EXPIRED',
                'label' => 'Hết hạn',
                'badge_class' => 'bg-surface-container-high text-outline border border-white/10',
                'admin_color' => '#475569',
            ],
            self::CANCELLED => [
                'code' => 'CANCELLED',
                'label' => 'Đã hủy',
                'badge_class' => 'bg-surface-container-high text-error border border-error/30',
                'admin_color' => '#991b1b',
            ],
            self::REFUND_PENDING => [
                'code' => 'REFUND_PENDING',
                'label' => 'Chờ hoàn tiền',
                'badge_class' => 'bg-secondary/20 text-secondary border border-secondary/50',
                'admin_color' => '#b45309',
            ],
            self::PARTIALLY_REFUNDED => [
                'code' => 'PARTIALLY_REFUNDED',
                'label' => 'Hoàn tiền một phần',
                'badge_class' => 'bg-blue-500/20 text-blue-300 border border-blue-400/40',
                'admin_color' => '#0369a1',
            ],
            self::REFUNDED => [
                'code' => 'REFUNDED',
                'label' => 'Đã hoàn tiền',
                'badge_class' => 'bg-purple-500/15 text-purple-300 border border-purple-400/40',
                'admin_color' => '#6d28d9',
            ],
        ];
    }

    /**
     * Ma trận chuyển trạng thái hợp lệ (State Machine).
     *
     * @return array<string, list<string>>
     */
    public static function transitions(): array
    {
        return [
            self::UNPAID => [self::PENDING, self::PROCESSING, self::PAID, self::FAILED, self::EXPIRED, self::CANCELLED],
            self::PENDING => [self::PROCESSING, self::PAID, self::FAILED, self::EXPIRED, self::CANCELLED],
            self::PROCESSING => [self::PAID, self::FAILED, self::EXPIRED, self::CANCELLED, self::REFUND_PENDING],
            self::PAID => [self::REFUND_PENDING, self::PARTIALLY_REFUNDED, self::REFUNDED],
            self::FAILED => [self::PENDING, self::PROCESSING, self::CANCELLED, self::EXPIRED],
            self::EXPIRED => [self::PROCESSING, self::PAID, self::REFUND_PENDING, self::CANCELLED], // Cho phép ghi nhận thanh toán đến muộn để đối soát/hoàn tiền an toàn
            self::CANCELLED => [self::PROCESSING, self::REFUND_PENDING],
            self::REFUND_PENDING => [self::PAID, self::PARTIALLY_REFUNDED, self::REFUNDED],
            self::PARTIALLY_REFUNDED => [self::REFUND_PENDING, self::PARTIALLY_REFUNDED, self::REFUNDED],
            self::REFUNDED => [],
        ];
    }

    public static function is_valid(string $status): bool
    {
        return array_key_exists(strtolower($status), self::all());
    }

    public static function normalize(string $status): string
    {
        $s = strtolower(trim($status));

        return self::is_valid($s) ? $s : self::UNPAID;
    }

    public static function can_transition(string $from, string $to): bool
    {
        $from = self::normalize($from);
        $to = self::normalize($to);
        if ($from === $to) {
            return true;
        }
        $map = self::transitions();

        return in_array($to, $map[$from] ?? [], true);
    }

    public static function label(string $status): string
    {
        $all = self::all();
        $key = self::normalize($status);

        return $all[$key]['label'] ?? strtoupper($key);
    }

    public static function code(string $status): string
    {
        $all = self::all();
        $key = self::normalize($status);

        return $all[$key]['code'] ?? strtoupper($key);
    }

    public static function badge_html(string $status): string
    {
        $all = self::all();
        $key = self::normalize($status);
        $meta = $all[$key];

        return sprintf(
            '<span class="inline-block text-xs uppercase px-2 py-0.5 font-label-sm %s" title="%s">%s</span>',
            esc_attr($meta['badge_class']),
            esc_attr($meta['label']),
            esc_html($meta['label'])
        );
    }

    public static function admin_badge_html(string $status): string
    {
        $all = self::all();
        $key = self::normalize($status);
        $meta = $all[$key];

        return sprintf(
            '<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:700;color:#fff;background:%s;white-space:nowrap;">%s</span>',
            esc_attr($meta['admin_color']),
            esc_html($meta['label'])
        );
    }

    public static function is_payable(string $status): bool
    {
        return in_array(self::normalize($status), [self::UNPAID, self::PENDING, self::FAILED], true);
    }

    public static function is_refundable(string $status): bool
    {
        return in_array(self::normalize($status), [self::PAID, self::PARTIALLY_REFUNDED], true);
    }

    public static function log_transition(
        ?int $payment_id,
        int $order_id,
        string $from_status,
        string $to_status,
        ?int $actor_id,
        string $source,
        string $note = ''
    ): void {
        global $wpdb;
        $table = DFH_DB::table('payment_status_logs');
        $wpdb->insert($table, [
            'payment_id' => $payment_id ?: null,
            'order_id' => $order_id,
            'from_status' => self::normalize($from_status),
            'to_status' => self::normalize($to_status),
            'actor_id' => $actor_id ?: null,
            'source' => sanitize_key($source),
            'note' => sanitize_text_field(mb_substr($note, 0, 250)),
            'created_at' => current_time('mysql'),
        ]);
    }
}
