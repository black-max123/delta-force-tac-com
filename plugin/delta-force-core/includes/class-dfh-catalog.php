<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Quản lý Danh mục Gói dịch vụ, Vật phẩm Mua Đồ (Tồn kho + Đặt chỗ an toàn), Chương Safe Box 3×3 & Gói Nạp Game.
 * - Không sử dụng giỏ hàng, không thay đổi giá đơn đã xác nhận, kiểm tra giá & tồn kho 100% ở Backend.
 * - Tự động chuyển đổi "Tìm Đồ Đỏ" (/tim-do-do/) → "Mua Đồ" (/mua-do/) kèm 301 Redirect chống lỗi 404.
 */
final class DFH_Catalog
{
    public static function init(): void
    {
        add_action('template_redirect', [self::class, 'redirect_legacy_tim_do_do'], 1);
    }

    /**
     * Chuyển hướng 301 từ URL cũ /tim-do-do sang /mua-do/ để tránh lỗi 404.
     */
    public static function redirect_legacy_tim_do_do(): void
    {
        $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $path = trim((string) parse_url($reqUri, PHP_URL_PATH), '/');
        if ($path === 'tim-do-do' || str_starts_with($path, 'tim-do-do/')) {
            $target = DFH_Roles_Auth::page_url('mua-do');
            wp_safe_redirect($target, 301);
            exit;
        }
        if ($path === 'safe-box-3x3' || str_starts_with($path, 'safe-box-3x3/')) {
            $target = DFH_Roles_Auth::page_url('safe-box');
            wp_safe_redirect($target, 301);
            exit;
        }
    }

    /**
     * @return array<string, array{label: string, badge_class: string, admin_color: string}>
     */
    public static function rarities(): array
    {
        return [
            'mythic' => ['label' => 'Đỏ · Cực Hiếm (Mythic)', 'badge_class' => 'bg-error-container/40 text-error border border-error/60', 'admin_color' => '#dc2626'],
            'legendary' => ['label' => 'Vàng · Huyền Thoại', 'badge_class' => 'bg-secondary/20 text-secondary border border-secondary/50', 'admin_color' => '#d97706'],
            'epic' => ['label' => 'Tím · Sử Thi', 'badge_class' => 'bg-purple-500/20 text-purple-300 border border-purple-400/50', 'admin_color' => '#7c3aed'],
            'rare' => ['label' => 'Xanh · Hiếm', 'badge_class' => 'bg-blue-500/20 text-blue-300 border border-blue-400/50', 'admin_color' => '#2563eb'],
            'common' => ['label' => 'Tiêu Chuẩn', 'badge_class' => 'bg-surface-container-high text-on-surface-variant border border-white/15', 'admin_color' => '#64748b'],
        ];
    }

    public static function rarity_label(string $rarity): string
    {
        $all = self::rarities();

        return $all[$rarity]['label'] ?? strtoupper($rarity);
    }

    public static function rarity_badge_html(string $rarity): string
    {
        $all = self::rarities();
        $meta = $all[$rarity] ?? $all['common'];

        return '<span class="inline-block text-[11px] uppercase px-2 py-0.5 font-label-sm ' . esc_attr($meta['badge_class']) . '">' . esc_html($meta['label']) . '</span>';
    }

    /**
     * Migration an toàn (idempotent): đổi Tìm Đồ Đỏ -> Mua Đồ, cập nhật menu/trang, seed ảnh mặc định, vật phẩm & chương Safe Box nếu trống.
     */
    public static function migrate_and_seed_defaults(): void
    {
        global $wpdb;
        $svcTable = DFH_DB::table('services');
        $pkgTable = DFH_DB::table('packages');
        $itemTable = DFH_DB::table('items');
        $chapTable = DFH_DB::table('safebox_chapters');

        // 1. Đổi dịch vụ Tìm Đồ Đỏ -> Mua Đồ (giữ nguyên ID & toàn bộ đơn hàng cũ)
        $muaDoExists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$svcTable} WHERE slug = %s", 'mua-do'));
        $oldSvc = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$svcTable} WHERE slug = %s", 'tim-do-do'));
        if ($oldSvc) {
            if ($muaDoExists === 0) {
                $wpdb->update($svcTable, [
                    'slug' => 'mua-do',
                    'name' => 'Mua Đồ',
                    'short_description' => 'Chọn mua vật phẩm hiếm có sẵn tồn kho thực tế, thanh toán minh bạch và bàn giao an toàn trong trận.',
                ], ['id' => (int) $oldSvc->id]);
            } else {
                $wpdb->update($svcTable, ['name' => 'Mua Đồ'], ['id' => $muaDoExists]);
            }
        } elseif ($muaDoExists > 0) {
            $wpdb->update($svcTable, ['name' => 'Mua Đồ'], ['id' => $muaDoExists]);
        }

        // 2. Chuyển trang /tim-do-do/ sang /mua-do/ và cập nhật dfh_page_ids + Menu (không tạo trùng)
        $pageIds = get_option('dfh_page_ids', []);
        if (! is_array($pageIds)) {
            $pageIds = [];
        }
        $muaDoPage = get_page_by_path('mua-do');
        $oldPage = get_page_by_path('tim-do-do');
        if (! $muaDoPage && $oldPage) {
            wp_update_post([
                'ID' => (int) $oldPage->ID,
                'post_title' => 'Mua Đồ',
                'post_name' => 'mua-do',
                'post_content' => '[dfh_mua_do]',
            ]);
            $pageIds['mua-do'] = (int) $oldPage->ID;
            unset($pageIds['tim-do-do']);
            update_option('dfh_page_ids', $pageIds);
        } elseif ($muaDoPage) {
            if (! str_contains((string) $muaDoPage->post_content, '[dfh_mua_do]')) {
                wp_update_post(['ID' => (int) $muaDoPage->ID, 'post_title' => 'Mua Đồ', 'post_content' => '[dfh_mua_do]']);
            }
            $pageIds['mua-do'] = (int) $muaDoPage->ID;
            unset($pageIds['tim-do-do']);
            update_option('dfh_page_ids', $pageIds);
        }

        // Cập nhật tên menu "Tìm đồ đỏ" / "Tìm Đồ Đỏ" -> "Mua Đồ"
        $menuItems = $wpdb->get_results("SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'nav_menu_item' AND (post_title LIKE '%Tìm đồ đỏ%' OR post_title LIKE '%Tìm Đồ Đỏ%')");
        foreach ((array) $menuItems as $mi) {
            wp_update_post(['ID' => (int) $mi->ID, 'post_title' => 'Mua Đồ']);
        }

        // 3. Gắn ảnh mặc định & Delta Coins cho các gói hiện có nếu đang trống (không ghi đè chỉnh sửa của Admin)
        $pkgDefaults = [
            'keo-1vs1' => ['image_url' => 'images/stitch/escort-ghost.jpg', 'delta_coins' => 0],
            'keo-2vs1' => ['image_url' => 'images/stitch/live-mission-01.jpg', 'delta_coins' => 0],
            'keo-3-tam-thai-tu' => ['image_url' => 'images/stitch/live-mission-02.jpg', 'delta_coins' => 0],
            'safebox-full' => ['image_url' => 'images/stitch/safe-box-3x3.jpg', 'delta_coins' => 0],
            'topup-50k' => ['image_url' => 'images/stitch/cust-dash-02.jpg', 'delta_coins' => 300],
            'topup-200k' => ['image_url' => 'images/stitch/cust-dash-03.jpg', 'delta_coins' => 1280],
        ];
        foreach ($pkgDefaults as $code => $meta) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT id, image_url, delta_coins FROM {$pkgTable} WHERE code = %s", $code));
            if ($row) {
                $upd = [];
                if (empty($row->image_url)) {
                    $upd['image_url'] = $meta['image_url'];
                }
                if ((int) $row->delta_coins === 0 && $meta['delta_coins'] > 0) {
                    $upd['delta_coins'] = $meta['delta_coins'];
                }
                if (! empty($upd)) {
                    $wpdb->update($pkgTable, $upd, ['id' => (int) $row->id]);
                }
            }
        }

        // 4. Seed vật phẩm Mua Đồ mặc định nếu bảng items đang trống
        $itemCnt = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$itemTable}");
        if ($itemCnt === 0) {
            $defaultItems = [
                ['code' => 'ITEM-HOA-TIM', 'name' => 'Tim Châu Phi (Heart of Africa)', 'description' => 'Vật phẩm Đỏ siêu hiếm giá trị cao, bàn giao trực tiếp trong trận theo quy định chơi sạch.', 'rarity' => 'mythic', 'price_vnd' => 320000, 'stock_qty' => 12, 'image_url' => 'images/stitch/red-item-matrix.jpg', 'sort_order' => 1],
                ['code' => 'ITEM-KEYCARD-RED', 'name' => 'Thẻ Khóa Phòng Đỏ (Tactical Keycard)', 'description' => 'Thẻ mở kho tài nguyên cao cấp tại Zero Dam & Space City, giao nhanh theo mã đơn.', 'rarity' => 'legendary', 'price_vnd' => 180000, 'stock_qty' => 20, 'image_url' => 'images/stitch/red-item-keycard.jpg', 'sort_order' => 2],
                ['code' => 'ITEM-MICROCHIP', 'name' => 'Vi Mạch Quân Sự Lõi Đỏ', 'description' => 'Linh kiện hiếm phục vụ nâng cấp căn cứ và hoàn thành nhiệm vụ thu thập.', 'rarity' => 'epic', 'price_vnd' => 140000, 'stock_qty' => 25, 'image_url' => 'images/stitch/red-item-microchip.jpg', 'sort_order' => 3],
                ['code' => 'ITEM-POWERCORE', 'name' => 'Lõi Năng Lượng Cao Áp (Power Core)', 'description' => 'Vật phẩm chiến thuật nguồn năng lượng độ hiếm cao, hỗ trợ bàn giao an toàn.', 'rarity' => 'rare', 'price_vnd' => 110000, 'stock_qty' => 30, 'image_url' => 'images/stitch/red-item-powercore.jpg', 'sort_order' => 4],
            ];
            foreach ($defaultItems as $it) {
                $wpdb->insert($itemTable, array_merge($it, ['created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]));
            }
        }

        // 5. Seed 4 Chương Safe Box 3×3 mặc định nếu bảng safebox_chapters đang trống
        $chapCnt = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$chapTable}");
        if ($chapCnt === 0) {
            $defaultChapters = [
                [
                    'chapter_code' => 'CH1',
                    'title' => 'Chương 1 · Trinh Sát Zero Dam',
                    'description' => 'Hoàn thành chuỗi nhiệm vụ khởi đầu tại khu vực Zero Dam và trích xuất tài liệu mật.',
                    'image_url' => 'images/stitch/map-zero-dam.png',
                    'price_vnd' => 160000,
                    'tasks_json' => wp_json_encode([
                        'Trinh sát Zero Dam & trích xuất tài liệu',
                        'Hoàn thành 2 chuỗi mục tiêu không tổn thất',
                    ]),
                    'sort_order' => 1,
                ],
                [
                    'chapter_code' => 'CH2',
                    'title' => 'Chương 2 · Kho Tiếp Vận Layali Grove',
                    'description' => 'Mở khóa kho tiếp vận chiến thuật Layali Grove và bảo vệ hộp mã hóa.',
                    'image_url' => 'images/stitch/live-mission-03.jpg',
                    'price_vnd' => 180000,
                    'tasks_json' => wp_json_encode([
                        'Mở khóa kho tiếp vận Layali Grove',
                        'Trích xuất hộp mã hóa an toàn',
                    ]),
                    'sort_order' => 2,
                ],
                [
                    'chapter_code' => 'CH3',
                    'title' => 'Chương 3 · Chốt Bảo An Brakkesh',
                    'description' => 'Vượt tuyến phòng thủ hạng nặng tại Brakkesh và thu hồi vật phẩm nhiệm vụ.',
                    'image_url' => 'images/stitch/safe-box-3x3.jpg',
                    'price_vnd' => 190000,
                    'tasks_json' => wp_json_encode([
                        'Vượt chốt bảo an Brakkesh',
                        'Bảo toàn trang bị và hoàn thành điểm trích xuất Brakkesh',
                    ]),
                    'sort_order' => 3,
                ],
                [
                    'chapter_code' => 'CH4',
                    'title' => 'Chương 4 · Chiến Dịch Space City',
                    'description' => 'Chinh phục chương cuối tại Space City để chính thức mở khóa Safe Box 3×3.',
                    'image_url' => 'images/stitch/cust-dash-01.jpg',
                    'price_vnd' => 210000,
                    'tasks_json' => wp_json_encode([
                        'Hoàn tất chiến dịch Space City mở Safe Box 3×3',
                        'Xác nhận bàn giao tiến độ mở khóa 3×3',
                    ]),
                    'sort_order' => 4,
                ],
            ];
            foreach ($defaultChapters as $ch) {
                $wpdb->insert($chapTable, array_merge($ch, ['created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]));
            }
        }

        // Cập nhật FAQ Chat AI nếu có
        if (class_exists('DFH_Payment_Service')) {
            DFH_Payment_Service::sync_ai_assistant_faqs();
        }
    }

    /**
     * Số lượng tồn kho khả dụng thực tế của 1 vật phẩm.
     */
    public static function available_stock(object $item): int
    {
        if (! empty($item->is_out_of_stock) || ! empty($item->is_archived) || empty($item->is_active)) {
            return 0;
        }

        return max(0, (int) $item->stock_qty - (int) $item->reserved_qty);
    }

    /**
     * Tạo đơn Mua Đồ (KHÔNG yêu cầu lịch Hộ tống, KHÔNG yêu cầu thời lượng, kiểm tra & khóa tồn kho bằng InnoDB FOR UPDATE).
     *
     * @return array{ok: bool, message: string, order_id?: int, order_code?: string}
     */
    public static function create_item_purchase_order(int $customer_id, int $item_id, int $qty, string $game_uid, string $coupon_code = ''): array
    {
        $qty = max(1, min(99, $qty));
        $cleanUid = trim(sanitize_text_field($game_uid));
        if ($cleanUid === '' || strlen($cleanUid) < 3) {
            return ['ok' => false, 'message' => 'Vui lòng nhập UID Game công khai hợp lệ (tuyệt đối không nhập mật khẩu).'];
        }

        DFH_Payment_Service::expire_overdue_orders();

        global $wpdb;
        $itemTable = DFH_DB::table('items');
        $svcTable = DFH_DB::table('services');
        $ordersTable = DFH_DB::table('orders');
        $riTable = DFH_DB::table('red_items');

        $svcId = (int) $wpdb->get_var("SELECT id FROM {$svcTable} WHERE slug IN ('mua-do','tim-do-do') OR service_type = 'red_item' ORDER BY id ASC LIMIT 1");
        if ($svcId === 0) {
            return ['ok' => false, 'message' => 'Danh mục Mua Đồ chưa được khởi tạo.'];
        }

        $settings = get_option('dfh_settings', []);
        $commissionRate = (float) ($settings['commission_rate'] ?? 15);
        $holdMins = DFH_Engine::get_hold_minutes();
        $expiresAt = wp_date('Y-m-d H:i:s', time() + ($holdMins * 60));
        $now = current_time('mysql');

        $wpdb->query('START TRANSACTION');
        try {
            $item = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$itemTable} WHERE id = %d FOR UPDATE", $item_id));
            if (! $item || (int) $item->is_active !== 1 || (int) $item->is_archived === 1) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => 'Vật phẩm không tồn tại hoặc đang ngừng bán.'];
            }
            $avail = self::available_stock($item);
            if ($avail < $qty) {
                $wpdb->query('ROLLBACK');

                return ['ok' => false, 'message' => $avail === 0 ? 'Vật phẩm này hiện đã hết hàng.' : ('Không đủ tồn kho (chỉ còn ' . $avail . ' vật phẩm khả dụng).')];
            }

            // Giữ tồn kho nguyên tử (chống đặt vượt tồn kho)
            $wpdb->query($wpdb->prepare(
                "UPDATE {$itemTable} SET reserved_qty = reserved_qty + %d, updated_at = %s WHERE id = %d",
                $qty,
                $now,
                $item_id
            ));

            $subtotal = (int) $item->price_vnd * $qty;
            $commissionBps = (int) round($commissionRate * 100);
            $platformFee = intdiv($subtotal * $commissionBps, 10000);
            $orderCode = 'DF-MD-' . strtoupper(wp_generate_password(6, false, false));

            $meta = [
                'order_kind' => 'mua_do',
                'item_id' => (int) $item->id,
                'item_code' => (string) $item->code,
                'item_name' => (string) $item->name,
                'item_qty' => $qty,
                'inventory_reserved' => true,
                'inventory_committed' => false,
                'inventory_released' => false,
            ];

            $wpdb->insert($ordersTable, [
                'order_code' => $orderCode,
                'customer_id' => $customer_id,
                'customer_game_uid' => $cleanUid,
                'service_id' => $svcId,
                'package_id' => null,
                'work_date' => null,
                'start_minute' => null,
                'end_minute' => null,
                'hold_expires_at' => $expiresAt,
                'duration_hours' => 0,
                'required_escorts' => 0,
                'subtotal_vnd' => $subtotal,
                'surcharge_vnd' => 0,
                'discount_vnd' => 0,
                'total_vnd' => $subtotal,
                'commission_rate' => $commissionRate,
                'platform_fee_vnd' => $platformFee,
                'escort_pool_vnd' => max(0, $subtotal - $platformFee),
                'payment_status' => DFH_Payment_State::UNPAID,
                'service_status' => 'pending_payment',
                'progress_percent' => 0,
                'meta_json' => wp_json_encode($meta),
                'created_at' => $now,
            ]);
            $orderId = (int) $wpdb->insert_id;

            $wpdb->insert($riTable, [
                'order_id' => $orderId,
                'item_id' => (int) $item->id,
                'item_name' => (string) $item->name,
                'ordered_qty' => $qty,
                'completed_qty' => 0,
                'unit_price_vnd' => (int) $item->price_vnd,
                'updated_at' => $now,
            ]);

            DFH_Payment_State::log_transition(null, $orderId, DFH_Payment_State::UNPAID, DFH_Payment_State::UNPAID, $customer_id, 'mua_do', 'Tạo đơn Mua Đồ #' . $orderCode . ' (' . $item->name . ' ×' . $qty . ')');
            $wpdb->query('COMMIT');

            $msg = 'Đã giữ ' . $qty . ' vật phẩm "' . $item->name . '" (' . $holdMins . ' phút) — Đơn #' . $orderCode;
            if (trim($coupon_code) !== '') {
                $cRes = DFH_Engine::apply_coupon($orderId, $customer_id, $coupon_code);
                if ($cRes['ok']) {
                    $msg .= ' · ' . $cRes['message'];
                }
            }
            DFH_DB::audit($customer_id, 'mua_do.order_created', 'order', $orderId, $msg, ['item_id' => $item_id, 'qty' => $qty, 'subtotal_vnd' => $subtotal]);

            return ['ok' => true, 'message' => $msg, 'order_id' => $orderId, 'order_code' => $orderCode];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');

            return ['ok' => false, 'message' => 'Lỗi tạo đơn Mua Đồ: ' . $e->getMessage()];
        }
    }

    /**
     * Giải phóng tồn kho đã giữ khi đơn Mua Đồ hết hạn, bị hủy hoặc hoàn lại kho khi hoàn tiền toàn phần (Idempotent).
     */
    public static function release_order_inventory(int $order_id, bool $is_full_refund = false): void
    {
        global $wpdb;
        $ordersTable = DFH_DB::table('orders');
        $itemTable = DFH_DB::table('items');
        $order = $wpdb->get_row($wpdb->prepare("SELECT id, meta_json FROM {$ordersTable} WHERE id = %d", $order_id));
        if (! $order || empty($order->meta_json)) {
            return;
        }
        $meta = json_decode((string) $order->meta_json, true);
        if (! is_array($meta) || ($meta['order_kind'] ?? '') !== 'mua_do') {
            return;
        }
        if (! empty($meta['inventory_released'])) {
            return;
        }
        $itemId = (int) ($meta['item_id'] ?? 0);
        $qty = (int) ($meta['item_qty'] ?? 0);
        $committed = ! empty($meta['inventory_committed']);

        if ($committed) {
            if (! $is_full_refund) {
                return;
            }
            if ($itemId > 0 && $qty > 0) {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$itemTable} SET stock_qty = stock_qty + %d, updated_at = %s WHERE id = %d",
                    $qty,
                    current_time('mysql'),
                    $itemId
                ));
            }
        } else {
            if ($itemId > 0 && $qty > 0) {
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$itemTable} SET reserved_qty = GREATEST(0, reserved_qty - %d), updated_at = %s WHERE id = %d",
                    $qty,
                    current_time('mysql'),
                    $itemId
                ));
            }
        }
        $meta['inventory_released'] = true;
        $wpdb->update($ordersTable, ['meta_json' => wp_json_encode($meta)], ['id' => $order_id]);
    }

    /**
     * Chốt trừ tồn kho thật khi đơn Mua Đồ thanh toán thành công (Idempotent).
     */
    public static function commit_order_inventory(int $order_id): void
    {
        global $wpdb;
        $ordersTable = DFH_DB::table('orders');
        $itemTable = DFH_DB::table('items');
        $order = $wpdb->get_row($wpdb->prepare("SELECT id, meta_json FROM {$ordersTable} WHERE id = %d", $order_id));
        if (! $order || empty($order->meta_json)) {
            return;
        }
        $meta = json_decode((string) $order->meta_json, true);
        if (! is_array($meta) || ($meta['order_kind'] ?? '') !== 'mua_do') {
            return;
        }
        if (! empty($meta['inventory_committed'])) {
            return;
        }
        $itemId = (int) ($meta['item_id'] ?? 0);
        $qty = (int) ($meta['item_qty'] ?? 0);
        if ($itemId > 0 && $qty > 0) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$itemTable}
                 SET stock_qty = GREATEST(0, stock_qty - %d),
                     reserved_qty = GREATEST(0, reserved_qty - %d),
                     updated_at = %s
                 WHERE id = %d",
                $qty,
                $qty,
                current_time('mysql'),
                $itemId
            ));
        }
        $meta['inventory_committed'] = true;
        $wpdb->update($ordersTable, ['meta_json' => wp_json_encode($meta)], ['id' => $order_id]);
    }

    /**
     * Tạo đơn Safe Box 3×3 (chọn gói Full hoặc chọn 1 hoặc nhiều chương cụ thể, đồng bộ Checklist nhiệm vụ).
     *
     * @param  list<int>  $chapter_ids
     * @return array{ok: bool, message: string, order_id?: int, order_code?: string}
     */
    public static function create_safebox_order(int $customer_id, string $mode, array $chapter_ids, string $game_uid, string $coupon_code = ''): array
    {
        $cleanUid = trim(sanitize_text_field($game_uid));
        if ($cleanUid === '' || strlen($cleanUid) < 3) {
            return ['ok' => false, 'message' => 'Vui lòng nhập UID Game công khai hợp lệ (tuyệt đối không nhập mật khẩu).'];
        }

        global $wpdb;
        $svcTable = DFH_DB::table('services');
        $pkgTable = DFH_DB::table('packages');
        $chapTable = DFH_DB::table('safebox_chapters');
        $ordersTable = DFH_DB::table('orders');
        $sbTable = DFH_DB::table('safebox_tasks');

        $svcId = (int) $wpdb->get_var("SELECT id FROM {$svcTable} WHERE slug = 'safe-box-3x3' OR service_type = 'safe_box' ORDER BY id ASC LIMIT 1");
        $fullPkg = $wpdb->get_row("SELECT * FROM {$pkgTable} WHERE code = 'safebox-full' AND is_active = 1 AND is_archived = 0 LIMIT 1");

        $selectedChapters = [];
        $subtotal = 0;
        $pkgId = null;
        if ($mode === 'full' && $fullPkg) {
            $selectedChapters = (array) $wpdb->get_results("SELECT * FROM {$chapTable} WHERE is_active = 1 AND is_archived = 0 ORDER BY sort_order ASC, id ASC");
            $subtotal = (int) $fullPkg->base_price_vnd;
            $pkgId = (int) $fullPkg->id;
        } else {
            $ids = array_values(array_unique(array_filter(array_map('intval', $chapter_ids))));
            if (empty($ids)) {
                return ['ok' => false, 'message' => 'Vui lòng chọn ít nhất 1 chương Safe Box 3×3 hoặc chọn gói Full.'];
            }
            $in = implode(',', $ids);
            $selectedChapters = (array) $wpdb->get_results("SELECT * FROM {$chapTable} WHERE id IN ({$in}) AND is_active = 1 AND is_archived = 0 ORDER BY sort_order ASC, id ASC");
            if (empty($selectedChapters)) {
                return ['ok' => false, 'message' => 'Các chương đã chọn không khả dụng.'];
            }
            foreach ($selectedChapters as $ch) {
                $subtotal += (int) $ch->price_vnd;
            }
            $pkgId = $fullPkg ? (int) $fullPkg->id : null;
        }

        $settings = get_option('dfh_settings', []);
        $commissionRate = (float) ($settings['commission_rate'] ?? 15);
        $holdMins = DFH_Engine::get_hold_minutes();
        $expiresAt = wp_date('Y-m-d H:i:s', time() + ($holdMins * 60));
        $now = current_time('mysql');
        $commissionBps = (int) round($commissionRate * 100);
        $platformFee = intdiv($subtotal * $commissionBps, 10000);
        $orderCode = 'DF-SB-' . strtoupper(wp_generate_password(6, false, false));

        $wpdb->query('START TRANSACTION');
        $wpdb->insert($ordersTable, [
            'order_code' => $orderCode,
            'customer_id' => $customer_id,
            'customer_game_uid' => $cleanUid,
            'service_id' => $svcId,
            'package_id' => $pkgId,
            'hold_expires_at' => $expiresAt,
            'duration_hours' => 0,
            'required_escorts' => 0,
            'subtotal_vnd' => $subtotal,
            'surcharge_vnd' => 0,
            'discount_vnd' => 0,
            'total_vnd' => $subtotal,
            'commission_rate' => $commissionRate,
            'platform_fee_vnd' => $platformFee,
            'escort_pool_vnd' => max(0, $subtotal - $platformFee),
            'payment_status' => DFH_Payment_State::UNPAID,
            'service_status' => 'pending_payment',
            'progress_percent' => 0,
            'meta_json' => wp_json_encode([
                'order_kind' => 'safe_box',
                'safebox_mode' => $mode === 'full' ? 'full' : 'chapters',
                'chapter_codes' => array_map(static fn (object $c): string => (string) $c->chapter_code, $selectedChapters),
            ]),
            'created_at' => $now,
        ]);
        $orderId = (int) $wpdb->insert_id;

        foreach ($selectedChapters as $ch) {
            $tasks = json_decode((string) $ch->tasks_json, true);
            if (! is_array($tasks) || empty($tasks)) {
                $tasks = [$ch->title];
            }
            foreach ($tasks as $tTitle) {
                $wpdb->insert($sbTable, [
                    'order_id' => $orderId,
                    'chapter_code' => (string) $ch->chapter_code,
                    'title' => sanitize_text_field((string) $ch->chapter_code . ' · ' . $tTitle),
                    'status' => 'pending',
                ]);
            }
        }
        DFH_Payment_State::log_transition(null, $orderId, DFH_Payment_State::UNPAID, DFH_Payment_State::UNPAID, $customer_id, 'safe_box', 'Tạo đơn Safe Box 3×3 #' . $orderCode);
        $wpdb->query('COMMIT');

        $msg = 'Đã tạo đơn Safe Box 3×3 #' . $orderCode . ' (' . count($selectedChapters) . ' chương).';
        if (trim($coupon_code) !== '') {
            $cRes = DFH_Engine::apply_coupon($orderId, $customer_id, $coupon_code);
            if ($cRes['ok']) {
                $msg .= ' · ' . $cRes['message'];
            }
        }
        DFH_DB::audit($customer_id, 'safebox.order_created', 'order', $orderId, $msg, ['subtotal_vnd' => $subtotal]);

        return ['ok' => true, 'message' => $msg, 'order_id' => $orderId, 'order_code' => $orderCode];
    }

    /**
     * Tạo đơn Nạp Game (Sandbox / chỉ thu thập UID công khai, tuyệt đối KHÔNG yêu cầu mật khẩu hay OTP).
     *
     * @return array{ok: bool, message: string, order_id?: int, order_code?: string}
     */
    public static function create_topup_order(int $customer_id, int $package_id, string $game_uid, string $coupon_code = ''): array
    {
        $cleanUid = trim(sanitize_text_field($game_uid));
        if (! preg_match('/^[A-Za-z0-9_\-]{3,40}$/', $cleanUid)) {
            return ['ok' => false, 'message' => 'UID Game không hợp lệ (3–40 ký tự chữ, số, gạch ngang; tuyệt đối không nhập mật khẩu hay OTP).'];
        }

        global $wpdb;
        $pkgTable = DFH_DB::table('packages');
        $svcTable = DFH_DB::table('services');
        $ordersTable = DFH_DB::table('orders');

        $pkg = $wpdb->get_row($wpdb->prepare(
            "SELECT p.*, s.service_type FROM {$pkgTable} p INNER JOIN {$svcTable} s ON s.id = p.service_id WHERE p.id = %d AND p.is_active = 1 AND p.is_archived = 0 AND s.service_type = 'topup'",
            $package_id
        ));
        if (! $pkg) {
            return ['ok' => false, 'message' => 'Gói Nạp Game không tồn tại hoặc đã bị ẩn.'];
        }

        $holdMins = DFH_Engine::get_hold_minutes();
        $expiresAt = wp_date('Y-m-d H:i:s', time() + ($holdMins * 60));
        $now = current_time('mysql');
        $subtotal = (int) $pkg->base_price_vnd;
        $orderCode = 'DF-TP-' . strtoupper(wp_generate_password(6, false, false));

        $wpdb->insert($ordersTable, [
            'order_code' => $orderCode,
            'customer_id' => $customer_id,
            'customer_game_uid' => $cleanUid,
            'service_id' => (int) $pkg->service_id,
            'package_id' => (int) $pkg->id,
            'hold_expires_at' => $expiresAt,
            'duration_hours' => 0,
            'required_escorts' => 0,
            'subtotal_vnd' => $subtotal,
            'surcharge_vnd' => 0,
            'discount_vnd' => 0,
            'total_vnd' => $subtotal,
            'commission_rate' => 0,
            'platform_fee_vnd' => 0,
            'escort_pool_vnd' => 0,
            'payment_status' => DFH_Payment_State::UNPAID,
            'service_status' => 'pending_payment',
            'progress_percent' => 0,
            'topup_status' => 'pending',
            'meta_json' => wp_json_encode([
                'order_kind' => 'topup',
                'delta_coins' => (int) $pkg->delta_coins,
                'package_name' => (string) $pkg->name,
                'is_sandbox' => true,
            ]),
            'created_at' => $now,
        ]);
        $orderId = (int) $wpdb->insert_id;

        DFH_Payment_State::log_transition(null, $orderId, DFH_Payment_State::UNPAID, DFH_Payment_State::UNPAID, $customer_id, 'topup', 'Tạo đơn Nạp Game Sandbox #' . $orderCode);
        $msg = 'Đã tạo đơn Nạp Game #' . $orderCode . ' (' . $pkg->name . ').';
        if (trim($coupon_code) !== '') {
            $cRes = DFH_Engine::apply_coupon($orderId, $customer_id, $coupon_code);
            if ($cRes['ok']) {
                $msg .= ' · ' . $cRes['message'];
            }
        }
        DFH_DB::audit($customer_id, 'topup.order_created', 'order', $orderId, $msg, ['package_id' => $package_id, 'delta_coins' => (int) $pkg->delta_coins]);

        return ['ok' => true, 'message' => $msg, 'order_id' => $orderId, 'order_code' => $orderCode];
    }

    /**
     * Đánh giá thực tế của dịch vụ Kéo Lão Bản (chỉ lấy từ wp_dfh_reviews có thật, KHÔNG dữ liệu giả).
     *
     * @return array{count: int, avg: float}
     */
    public static function get_real_package_reviews(int $package_id): array
    {
        global $wpdb;
        $revTable = DFH_DB::table('reviews');
        $ordTable = DFH_DB::table('orders');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS cnt, COALESCE(AVG(r.rating), 0) AS avg_r
             FROM {$revTable} r
             INNER JOIN {$ordTable} o ON o.id = r.order_id
             WHERE o.package_id = %d AND r.is_public = 1",
            $package_id
        ));

        return [
            'count' => $row ? (int) $row->cnt : 0,
            'avg' => $row ? round((float) $row->avg_r, 2) : 0.0,
        ];
    }

    /**
     * Số Hộ tống đang hoạt động & nhận đơn hỗ trợ dịch vụ này (dữ liệu thật từ DB).
     */
    public static function count_available_escorts_for_service(int $service_id): int
    {
        global $wpdb;
        $profs = $wpdb->get_results("SELECT user_id, supported_service_ids_json FROM " . DFH_DB::table('escort_profiles') . " WHERE status = 'active' AND deleted_at IS NULL AND is_accepting_orders = 1");
        $cnt = 0;
        foreach ((array) $profs as $p) {
            if (DFH_Calendar::escort_supports_service($p, $service_id)) {
                $cnt++;
            }
        }

        return $cnt;
    }
}
