<?php
/**
 * Plugin Name: Delta Force Core
 * Plugin URI: https://deltaforce-hub.local
 * Description: Hệ thống lõi Delta Force Service Hub cho WordPress — Booking Engine chống Double Booking (giữ lịch 5 phút), Lịch Hộ tống, Tự động nhận đơn, Hệ thống Thanh toán riêng độc lập tại /thanh-toan/ (VietQR/Bank/PayOS/VNPay/MoMo/ZaloPay/Sandbox — không dùng WooCommerce), Hệ thống Bản tin Delta Force tích hợp Gemini API tổng hợp/dịch/biên tập từ đường dẫn nguồn do Admin cung cấp & tối ưu Rank Math SEO, Bảo mật đăng nhập 5 lần/30 phút + CAPTCHA + Hardening, Tích hợp quản lý sao lưu UpdraftPlus → Google Drive, MCP Server JSON-RPC 2.0 bảo mật (/wp-json/dfh/v1/mcp), Admin 2FA TOTP, Chat, Ticket, Notification.
 * Version: 3.1.3
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: Delta Force TAC-COM
 * Text Domain: delta-force-core
 */

if (! defined('ABSPATH')) {
    exit;
}

define('DFH_VERSION', '3.1.3');
define('DFH_PLUGIN_FILE', __FILE__);
define('DFH_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DFH_PLUGIN_URL', plugin_dir_url(__FILE__));
define('DFH_DEFAULT_HOLD_MINUTES', 5);

if (! defined('DFH_SANDBOX_ENABLED')) {
    define('DFH_SANDBOX_ENABLED', true);
}

require_once DFH_PLUGIN_DIR . 'includes/class-dfh-db.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-totp.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-security.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-updraft-bridge.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-mcp.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-roles-auth.php';
require_once DFH_PLUGIN_DIR . 'includes/payment/class-dfh-payment-state.php';
require_once DFH_PLUGIN_DIR . 'includes/payment/class-dfh-qr.php';
require_once DFH_PLUGIN_DIR . 'includes/payment/interface-dfh-payment-gateway.php';
require_once DFH_PLUGIN_DIR . 'includes/payment/class-dfh-payment-gateways.php';
require_once DFH_PLUGIN_DIR . 'includes/payment/class-dfh-payment-service.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-escorts.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-calendar.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-catalog.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-service-media.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-reset.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-news-seed.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-news-seo.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-news-ai-editor.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-news-auto-publisher.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-news.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-engine.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-setup.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-rest.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-shortcodes.php';
require_once DFH_PLUGIN_DIR . 'includes/class-dfh-admin.php';

final class Delta_Force_Core
{
    public const CRON_EXPIRE_HOOK = 'dfh_expire_holds_event';

    public static function boot(): void
    {
        register_activation_hook(DFH_PLUGIN_FILE, [self::class, 'activate']);
        register_deactivation_hook(DFH_PLUGIN_FILE, [self::class, 'deactivate']);
        add_action('plugins_loaded', [self::class, 'on_plugins_loaded']);
        add_filter('cron_schedules', [self::class, 'register_cron_schedule']);
        add_action(self::CRON_EXPIRE_HOOK, [self::class, 'run_scheduled_expiration']);
        add_action('init', [self::class, 'ensure_cron_scheduled']);

        DFH_Security::init();
        DFH_Updraft_Bridge::init();
        DFH_MCP_Server::init();
        DFH_Roles_Auth::init();
        DFH_Catalog::init();
        DFH_Service_Media::init();
        DFH_News::init();
        DFH_News_SEO::init();
        DFH_News_AI_Editor::init();
        DFH_News_Auto_Publisher::init();
        DFH_Engine::init();
        DFH_Rest::init();
        DFH_Shortcodes::init();
        DFH_Admin::init();
    }

    /**
     * @param  array<string, array{interval: int, display: string}>  $schedules
     * @return array<string, array{interval: int, display: string}>
     */
    public static function register_cron_schedule(array $schedules): array
    {
        if (! isset($schedules['dfh_every_minute'])) {
            $schedules['dfh_every_minute'] = [
                'interval' => 60,
                'display' => 'Mỗi 1 phút (Delta Force Hold Expiration)',
            ];
        }

        return $schedules;
    }

    public static function ensure_cron_scheduled(): void
    {
        if (! wp_next_scheduled(self::CRON_EXPIRE_HOOK)) {
            wp_schedule_event(time() + 60, 'dfh_every_minute', self::CRON_EXPIRE_HOOK);
        }
    }

    public static function run_scheduled_expiration(): void
    {
        DFH_Payment_Service::expire_overdue_orders();
    }

    public static function activate(): void
    {
        DFH_DB::create_tables();
        DFH_Roles_Auth::register_roles_and_caps();
        DFH_Payment_Service::sync_ai_assistant_faqs();
        DFH_News::register_post_type_and_taxonomies();
        DFH_News::ensure_news_page_and_menu();
        DFH_News_Seed::ensure_categories();
        self::ensure_cron_scheduled();
        DFH_News_AI_Editor::clear_legacy_auto_cron();
        DFH_News_Auto_Publisher::ensure_cron_scheduled();
        DFH_Updraft_Bridge::clear_legacy_backup_crons();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        wp_clear_scheduled_hook(self::CRON_EXPIRE_HOOK);
        DFH_News_AI_Editor::clear_legacy_auto_cron();
        DFH_News_Auto_Publisher::clear_cron();
        DFH_Updraft_Bridge::clear_legacy_backup_crons();
    }

    public static function on_plugins_loaded(): void
    {
        DFH_DB::maybe_migrate();
        DFH_Payment_Service::sync_ai_assistant_faqs();
    }
}

Delta_Force_Core::boot();
