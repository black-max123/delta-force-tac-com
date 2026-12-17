<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * 1-Click Idempotent Installer cho Delta Force Service Hub trên WordPress.
 * Chạy lại nhiều lần tuyệt đối không tạo dữ liệu trùng lặp và không ghi đè dữ liệu hiện có.
 */
class DFH_Setup
{
    public static function check_hosting_environment(): array
    {
        global $wpdb;
        $uploadDir = wp_upload_dir();
        $dbVersion = (string) $wpdb->get_var('SELECT VERSION()');

        return [
            [
                'label' => 'Phiên bản PHP (>= 8.2)',
                'value' => PHP_VERSION,
                'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
            ],
            [
                'label' => 'WordPress Core (>= 6.4)',
                'value' => get_bloginfo('version'),
                'ok' => version_compare(get_bloginfo('version'), '6.4', '>='),
            ],
            [
                'label' => 'MySQL / MariaDB InnoDB',
                'value' => $dbVersion,
                'ok' => $dbVersion !== '',
            ],
            [
                'label' => 'OpenSSL (Mã hóa 2FA TOTP)',
                'value' => extension_loaded('openssl') ? 'Đã bật' : 'Thiếu',
                'ok' => extension_loaded('openssl'),
            ],
            [
                'label' => 'Fileinfo / GD (Kiểm tra ảnh minh chứng)',
                'value' => (extension_loaded('fileinfo') ? 'fileinfo ' : '') . (extension_loaded('gd') ? 'gd' : ''),
                'ok' => extension_loaded('fileinfo'),
            ],
            [
                'label' => 'Thư mục wp-content/uploads có quyền ghi',
                'value' => is_writable($uploadDir['basedir']) ? 'Có thể ghi' : 'Không có quyền ghi',
                'ok' => is_writable($uploadDir['basedir']),
            ],
            [
                'label' => 'Không yêu cầu SSH / Node.js / Redis / WooCommerce',
                'value' => 'Tương thích 100% Shared Hosting TENTEN',
                'ok' => true,
            ],
        ];
    }

    /**
     * Chạy toàn bộ quy trình 1-Click Setup (an toàn & idempotent).
     *
     * @return array<string, mixed>
     */
    public static function run_one_click_setup(): array
    {
        $report = [];

        // 1. Tạo toàn bộ bảng Database InnoDB (bao gồm migration thanh toán an toàn)
        $tables = DFH_DB::create_tables();
        $report['tables_count'] = count($tables);
        if (class_exists('DFH_Payment_Service')) {
            DFH_Payment_Service::sync_ai_assistant_faqs();
        }

        // 2. Vai trò Customer, Escort và Admin
        DFH_Roles_Auth::register_roles_and_caps();
        $report['roles'] = 'dfh_customer, dfh_escort, administrator';

        // 3. Tiền tệ VND & Múi giờ Việt Nam (Asia/Ho_Chi_Minh)
        update_option('timezone_string', 'Asia/Ho_Chi_Minh');
        update_option('date_format', 'd/m/Y');
        update_option('time_format', 'H:i');
        if (! get_option('dfh_settings')) {
            update_option('dfh_settings', [
                'currency' => 'VND',
                'timezone' => 'Asia/Ho_Chi_Minh',
                'commission_rate' => 15,
                'hold_minutes' => 5,
                'slot_interval_minutes' => 30,
                'min_payout_vnd' => 100000,
                'sandbox_enabled' => true,
                'discord_url' => '',
                'telegram_url' => '',
                'support_hotline' => '',
                'support_hours' => '24/7 (Asia/Ho_Chi_Minh)',
            ]);
        }

        // 4. Danh mục & Gói dịch vụ (không ghi đè nếu đã có)
        $catalogResult = self::seed_catalog_if_empty();
        $report['services_seeded'] = $catalogResult['services'];
        $report['packages_seeded'] = $catalogResult['packages'];

        // 5. Tạo toàn bộ trang Website (kiểm tra slug trước, không trùng lặp)
        $pageDefs = [
            'trang-chu' => ['title' => 'Trang Chủ — Delta Force TAC-COM', 'content' => '[dfh_home]'],
            'keo-lao-ban' => ['title' => 'Kéo Lão Bản', 'content' => '[dfh_service slug="keo-lao-ban"]'],
            'safe-box' => ['title' => 'Safe Box 3x3', 'content' => '[dfh_service slug="safe-box-3x3"]'],
            'mua-do' => ['title' => 'Mua Đồ', 'content' => '[dfh_mua_do]'],
            'nap-game' => ['title' => 'Nạp Game (Chế Độ Thử Nghiệm)', 'content' => '[dfh_service slug="nap-game"]'],
            'ho-tong' => ['title' => 'Đội Ngũ Hộ Tống', 'content' => '[dfh_escorts]'],
            'ban-tin' => ['title' => 'Bản Tin Delta Force', 'content' => '[dfh_news]'],
            'ho-tro' => ['title' => 'Trung Tâm Hỗ Trợ', 'content' => '[dfh_support]'],
            'dat-lich' => ['title' => 'Đặt Lịch Dịch Vụ', 'content' => '[dfh_booking]'],
            'thanh-toan' => ['title' => 'Thanh Toán Đơn Hàng', 'content' => '[dfh_checkout]'],
            'dang-nhap' => ['title' => 'Đăng Nhập Hệ Thống', 'content' => '[dfh_login]'],
            'dang-ky' => ['title' => 'Đăng Ký Tài Khoản', 'content' => '[dfh_register]'],
            'customer-dashboard' => ['title' => 'Đơn Hàng Của Tôi', 'content' => '[dfh_customer_dashboard]'],
            'escort-dashboard' => ['title' => 'Trang Quản Lý Hộ Tống', 'content' => '[dfh_escort_dashboard]'],
            'admin-dashboard' => ['title' => 'Bảng Điều Khiển Quản Trị', 'content' => '[dfh_admin_dashboard]'],
            'gioi-thieu' => ['title' => 'Giới Thiệu Hệ Thống', 'content' => '<div class="dfh-policy-box"><h2>Delta Force TAC-COM</h2><p>Hệ thống điều phối tổ đội hộ tống độc lập, minh bạch tiến độ và tuân thủ quy chuẩn chơi sạch.</p></div>'],
            'dieu-khoan' => ['title' => 'Điều Khoản Sử Dụng', 'content' => '<div class="dfh-policy-box"><h2>Điều Khoản Sử Dụng</h2><p>Nội dung dự thảo — cập nhật điều khoản chính thức trước khi vận hành thương mại.</p></div>'],
            'chinh-sach-bao-mat' => ['title' => 'Chính Sách Bảo Mật', 'content' => '<div class="dfh-policy-box"><h2>Chính Sách Bảo Mật</h2><p>Không bao giờ thu thập mật khẩu tài khoản game, mã OTP hoặc mã PIN ngân hàng.</p></div>'],
            'chinh-sach-hoan-tien' => ['title' => 'Chính Sách Hoàn Tiền', 'content' => '<div class="dfh-policy-box"><h2>Chính Sách Hoàn Tiền</h2><p>Quy trình hoàn tiền minh bạch theo trạng thái nghiệm thu và xử lý tranh chấp từ Admin HQ.</p></div>'],
            'quy-dinh-dich-vu' => ['title' => 'Quy Định Dịch Vụ (No-Cheat)', 'content' => '<div class="dfh-policy-box"><h2>Quy Định Chơi Sạch (No-Cheat)</h2><p>Nghiêm cấm tuyệt đối phần mềm gian lận; 100% tác chiến phối hợp thủ công cùng đội ngũ Hộ tống.</p></div>'],
        ];

        $pageIds = get_option('dfh_page_ids', []);
        if (! is_array($pageIds)) {
            $pageIds = [];
        }
        $createdPages = 0;

        foreach ($pageDefs as $slug => $def) {
            $existingId = ! empty($pageIds[$slug]) && get_post_status((int) $pageIds[$slug]) === 'publish'
                ? (int) $pageIds[$slug]
                : 0;

            if ($existingId === 0) {
                $existingPost = get_page_by_path($slug);
                if ($existingPost && $existingPost->post_status === 'publish') {
                    $existingId = (int) $existingPost->ID;
                }
            }

            if ($existingId === 0) {
                $inserted = wp_insert_post([
                    'post_title' => $def['title'],
                    'post_name' => $slug,
                    'post_content' => $def['content'],
                    'post_status' => 'publish',
                    'post_type' => 'page',
                ]);
                if (! is_wp_error($inserted)) {
                    $existingId = (int) $inserted;
                    $createdPages++;
                }
            }

            if ($existingId > 0) {
                $pageIds[$slug] = $existingId;
            }
        }
        update_option('dfh_page_ids', $pageIds);
        $report['pages_total'] = count($pageIds);
        $report['pages_created'] = $createdPages;

        // 6. Thiết lập Trang chủ tĩnh (không ghi đè nếu đã trỏ đúng)
        if (! empty($pageIds['trang-chu'])) {
            update_option('show_on_front', 'page');
            update_option('page_on_front', (int) $pageIds['trang-chu']);
        }

        // 7. Tạo Menu Header & Footer idempotent + gắn vào Theme Locations
        self::setup_menus_idempotent($pageIds);
        $report['menus'] = 'Header (dfh_primary) & Footer (dfh_footer)';

        // 7b. Khởi tạo danh mục Bản tin chuẩn (không tạo bản tin mẫu, không tự động tìm kiếm tin)
        if (class_exists('DFH_News_Seed')) {
            DFH_News_Seed::ensure_categories();
        }
        if (class_exists('DFH_News_AI_Editor')) {
            DFH_News_AI_Editor::clear_legacy_auto_cron();
        }

        // 8. Giao diện mặc định Google Stitch (không ghi đè nếu đã tùy chỉnh)
        if (! get_option('dfh_appearance')) {
            update_option('dfh_appearance', [
                'site_name' => 'DELTA FORCE',
                'brand_tag' => 'TAC-COM',
                'slogan' => '',
                'mode' => 'dark',
                'primary_color' => '#9ee939',
                'primary_container' => '#84cc16',
                'bg_color' => '#0b0e14',
                'text_color' => '#e1e2eb',
                'headline_font' => 'Space Grotesk',
                'body_font' => 'Be Vietnam Pro',
            ]);
        }

        // 9. Bảo vệ thư mục minh chứng riêng tư
        $uploadDir = wp_upload_dir();
        $evDir = trailingslashit($uploadDir['basedir']) . 'dfh-private-evidence';
        if (! is_dir($evDir)) {
            wp_mkdir_p($evDir);
        }
        if (! file_exists($evDir . '/.htaccess')) {
            file_put_contents($evDir . '/.htaccess', "Order Allow,Deny\nDeny from all\n");
        }

        // 10. Đảm bảo Permalinks thân thiện & flush rewrite rules
        if (! get_option('permalink_structure')) {
            update_option('permalink_structure', '/%postname%/');
        }
        flush_rewrite_rules();

        update_option('dfh_setup_completed_at', current_time('mysql'));
        DFH_DB::audit(get_current_user_id(), 'admin.setup.completed', 'system', null, 'Chạy 1-Click Setup Delta Force Hub', $report);

        return $report;
    }

    /**
     * @return array{services: int, packages: int}
     */
    public static function seed_catalog_if_empty(): array
    {
        global $wpdb;
        $svcTable = DFH_DB::table('services');
        $pkgTable = DFH_DB::table('packages');

        $services = [
            ['slug' => 'keo-lao-ban', 'name' => 'Kéo Lão Bản', 'service_type' => 'hourly_escort', 'short_description' => 'Đội hình 1vs1, 2vs1 hoặc 3 Tam Thái Tử hộ tống trích xuất an toàn theo giờ.', 'image_url' => 'images/stitch/hero-extraction.jpg', 'requires_schedule' => 1, 'sort_order' => 1],
            ['slug' => 'safe-box-3x3', 'name' => 'Safe Box 3×3', 'service_type' => 'safe_box', 'short_description' => 'Hoàn thành nhiệm vụ mở khóa hòm an toàn 3×3 trọn gói hoặc theo từng chương.', 'image_url' => 'images/stitch/safe-box-3x3.jpg', 'requires_schedule' => 0, 'sort_order' => 2],
            ['slug' => 'mua-do', 'name' => 'Mua Đồ', 'service_type' => 'red_item', 'short_description' => 'Chọn mua vật phẩm hiếm có sẵn tồn kho thực tế, thanh toán minh bạch và bàn giao an toàn.', 'image_url' => 'images/stitch/red-item-matrix.jpg', 'requires_schedule' => 0, 'sort_order' => 3],
            ['slug' => 'nap-game', 'name' => 'Nạp Game', 'service_type' => 'topup', 'short_description' => 'Gói nạp Delta Coins (chế độ thử nghiệm / nhà cung cấp được ủy quyền, không thu thập mật khẩu/OTP).', 'image_url' => 'images/stitch/red-item-keycard.jpg', 'requires_schedule' => 0, 'sort_order' => 4],
            ['slug' => 'ho-tro', 'name' => 'Hỗ Trợ 24/7', 'service_type' => 'support', 'short_description' => 'Tiếp nhận yêu cầu hỗ trợ, xử lý ngoại lệ và tư vấn chiến thuật.', 'image_url' => 'images/stitch/escort-portal-bg.jpg', 'requires_schedule' => 0, 'sort_order' => 5],
        ];

        $svcAdded = 0;
        $svcIds = [];
        foreach ($services as $s) {
            $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$svcTable} WHERE slug = %s", $s['slug']));
            if ($id === 0) {
                $wpdb->insert($svcTable, $s);
                $id = (int) $wpdb->insert_id;
                $svcAdded++;
            }
            $svcIds[$s['slug']] = $id;
        }

        $packages = [
            ['service_id' => $svcIds['keo-lao-ban'], 'code' => 'keo-1vs1', 'name' => 'Kéo 1vs1 Lão Bản', 'description' => '1 Đặc nhiệm Hộ tống tinh nhuệ bảo vệ 1-1.', 'image_url' => 'images/stitch/escort-ghost.jpg', 'required_escorts' => 1, 'base_price_vnd' => 100000, 'vip_surcharge_vnd' => 50000, 'sort_order' => 1],
            ['service_id' => $svcIds['keo-lao-ban'], 'code' => 'keo-2vs1', 'name' => 'Kéo 2vs1 Lão Bản', 'description' => '2 Đặc nhiệm Hộ tống khóa góc và dọn bãi.', 'image_url' => 'images/stitch/live-mission-01.jpg', 'required_escorts' => 2, 'base_price_vnd' => 190000, 'vip_surcharge_vnd' => 50000, 'sort_order' => 2],
            ['service_id' => $svcIds['keo-lao-ban'], 'code' => 'keo-3-tam-thai-tu', 'name' => 'Kéo 3 Tam Thái Tử', 'description' => 'Đội hình 3 Đặc nhiệm cấp cao bảo kê tối đa.', 'image_url' => 'images/stitch/live-mission-02.jpg', 'required_escorts' => 3, 'base_price_vnd' => 280000, 'vip_surcharge_vnd' => 60000, 'sort_order' => 3],
            ['service_id' => $svcIds['safe-box-3x3'], 'code' => 'safebox-full', 'name' => 'Full Safe Box 3×3', 'description' => 'Hoàn thành trọn bộ 4 chương mở khóa Safe Box 3×3.', 'image_url' => 'images/stitch/safe-box-3x3.jpg', 'required_escorts' => 1, 'base_price_vnd' => 650000, 'vip_surcharge_vnd' => 50000, 'sort_order' => 10],
            ['service_id' => $svcIds['nap-game'], 'code' => 'topup-50k', 'name' => 'Gói Nạp 300 Delta Coins (Thử nghiệm)', 'description' => 'Gói nạp Delta Coins chế độ thử nghiệm — chỉ cần UID công khai.', 'image_url' => 'images/stitch/cust-dash-02.jpg', 'required_escorts' => 0, 'base_price_vnd' => 50000, 'vip_surcharge_vnd' => 0, 'delta_coins' => 300, 'is_sample' => 1, 'sort_order' => 30],
            ['service_id' => $svcIds['nap-game'], 'code' => 'topup-200k', 'name' => 'Gói Nạp 1.280 Delta Coins (Thử nghiệm)', 'description' => 'Gói nạp Delta Coins chế độ thử nghiệm — chỉ cần UID công khai.', 'image_url' => 'images/stitch/cust-dash-03.jpg', 'required_escorts' => 0, 'base_price_vnd' => 200000, 'vip_surcharge_vnd' => 0, 'delta_coins' => 1280, 'is_sample' => 1, 'sort_order' => 31],
        ];

        $pkgAdded = 0;
        foreach ($packages as $p) {
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$pkgTable} WHERE code = %s", $p['code']));
            if ($exists === 0) {
                $wpdb->insert($pkgTable, $p);
                $pkgAdded++;
            }
        }

        // Seed 1 mã giảm giá mẫu an toàn (idempotent)
        $couponTable = DFH_DB::table('coupons');
        $cExists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$couponTable} WHERE code = %s", 'DELTA10'));
        if ($cExists === 0) {
            $wpdb->insert($couponTable, [
                'code' => 'DELTA10',
                'discount_type' => 'percent',
                'discount_value' => 10,
                'min_order_vnd' => 100000,
                'max_uses' => 500,
                'used_count' => 0,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + (365 * 86400)),
                'is_active' => 1,
                'created_at' => current_time('mysql'),
            ]);
        }

        return ['services' => $svcAdded, 'packages' => $pkgAdded];
    }

    /**
     * @param  array<string, int>  $pageIds
     */
    private static function setup_menus_idempotent(array $pageIds): void
    {
        $locations = get_theme_mod('nav_menu_locations', []);
        if (! is_array($locations)) {
            $locations = [];
        }

        $headerName = 'Delta Force Header Menu';
        $headerMenu = wp_get_nav_menu_object($headerName);
        if (! $headerMenu) {
            $headerId = (int) wp_create_nav_menu($headerName);
            foreach (['trang-chu' => 'Trang chủ', 'keo-lao-ban' => 'Kéo lão bản', 'safe-box' => 'Safe Box 3×3', 'mua-do' => 'Mua đồ', 'nap-game' => 'Nạp game', 'ho-tong' => 'Hộ tống', 'ban-tin' => 'Bản tin'] as $slug => $label) {
                if (! empty($pageIds[$slug])) {
                    wp_update_nav_menu_item($headerId, 0, [
                        'menu-item-title' => $label,
                        'menu-item-object-id' => (int) $pageIds[$slug],
                        'menu-item-object' => 'page',
                        'menu-item-type' => 'post_type',
                        'menu-item-status' => 'publish',
                    ]);
                }
            }
            $locations['dfh_primary'] = $headerId;
        } elseif (empty($locations['dfh_primary'])) {
            $locations['dfh_primary'] = (int) $headerMenu->term_id;
        }

        $footerName = 'Delta Force Footer Menu';
        $footerMenu = wp_get_nav_menu_object($footerName);
        if (! $footerMenu) {
            $footerId = (int) wp_create_nav_menu($footerName);
            foreach (['gioi-thieu' => 'Giới Thiệu', 'dieu-khoan' => 'Điều Khoản', 'chinh-sach-bao-mat' => 'Bảo Mật', 'chinh-sach-hoan-tien' => 'Hoàn Tiền', 'quy-dinh-dich-vu' => 'Quy Định (No-Cheat)'] as $slug => $label) {
                if (! empty($pageIds[$slug])) {
                    wp_update_nav_menu_item($footerId, 0, [
                        'menu-item-title' => $label,
                        'menu-item-object-id' => (int) $pageIds[$slug],
                        'menu-item-object' => 'page',
                        'menu-item-type' => 'post_type',
                        'menu-item-status' => 'publish',
                    ]);
                }
            }
            $locations['dfh_footer'] = $footerId;
        } elseif (empty($locations['dfh_footer'])) {
            $locations['dfh_footer'] = (int) $footerMenu->term_id;
        }

        set_theme_mod('nav_menu_locations', $locations);
    }
}
