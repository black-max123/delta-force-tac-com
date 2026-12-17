<?php

if (! defined('ABSPATH')) {
    exit;
}

class DFH_DB
{
    public const DB_VERSION = '1.7.0';

    public static function table(string $name): string
    {
        global $wpdb;

        return $wpdb->prefix . 'dfh_' . $name;
    }

    public static function maybe_migrate(): void
    {
        $installed = (string) get_option('dfh_db_version', '0');
        if (version_compare($installed, self::DB_VERSION, '<')) {
            self::create_tables();
        }
    }

    private static function ensure_column(string $table, string $column, string $definition): void
    {
        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$table}` LIKE %s", $column));
        if (! $exists) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }

    private static function ensure_index(string $table, string $indexName, string $indexSql): void
    {
        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare("SHOW INDEX FROM `{$table}` WHERE Key_name = %s", $indexName));
        if (! $exists) {
            $wpdb->query("ALTER TABLE `{$table}` ADD {$indexSql}");
        }
    }

    public static function create_tables(): array
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $engine = 'ENGINE=InnoDB ' . $charset;

        $tables = [
            'services' => "CREATE TABLE " . self::table('services') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                slug VARCHAR(64) NOT NULL,
                name VARCHAR(150) NOT NULL,
                service_type VARCHAR(40) NOT NULL DEFAULT 'hourly_escort',
                short_description TEXT NULL,
                image_url VARCHAR(255) NULL,
                requires_schedule TINYINT(1) NOT NULL DEFAULT 1,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                meta_json LONGTEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_slug (slug)
            ) {$engine};",

            'packages' => "CREATE TABLE " . self::table('packages') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                service_id BIGINT UNSIGNED NOT NULL,
                code VARCHAR(64) NOT NULL,
                name VARCHAR(160) NOT NULL,
                description TEXT NULL,
                required_escorts TINYINT UNSIGNED NOT NULL DEFAULT 1,
                base_price_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                vip_surcharge_vnd BIGINT UNSIGNED NOT NULL DEFAULT 50000,
                min_hours TINYINT UNSIGNED NOT NULL DEFAULT 1,
                max_hours TINYINT UNSIGNED NOT NULL DEFAULT 8,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                is_sample TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                UNIQUE KEY uq_code (code),
                KEY idx_service (service_id)
            ) {$engine};",

            'escort_profiles' => "CREATE TABLE " . self::table('escort_profiles') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                callsign VARCHAR(80) NOT NULL,
                tier VARCHAR(30) NOT NULL DEFAULT 'pro',
                kd_ratio DECIMAL(5,2) NOT NULL DEFAULT 4.50,
                win_rate DECIMAL(5,2) NOT NULL DEFAULT 88.00,
                completed_missions INT UNSIGNED NOT NULL DEFAULT 0,
                rating_avg DECIMAL(3,2) NOT NULL DEFAULT 5.00,
                rating_count INT UNSIGNED NOT NULL DEFAULT 0,
                vip_hourly_fee_vnd BIGINT UNSIGNED NOT NULL DEFAULT 50000,
                wallet_balance_vnd BIGINT NOT NULL DEFAULT 0,
                wallet_pending_vnd BIGINT NOT NULL DEFAULT 0,
                bank_name VARCHAR(100) NULL,
                bank_account_number VARCHAR(60) NULL,
                bank_account_holder VARCHAR(120) NULL,
                avatar_url VARCHAR(255) NULL,
                is_accepting_orders TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_user (user_id)
            ) {$engine};",

            'escort_schedules' => "CREATE TABLE " . self::table('escort_schedules') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                escort_id BIGINT UNSIGNED NOT NULL,
                work_date DATE NOT NULL,
                start_minute SMALLINT UNSIGNED NOT NULL,
                end_minute SMALLINT UNSIGNED NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'available',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_escort_date (escort_id, work_date)
            ) {$engine};",

            'escort_days_off' => "CREATE TABLE " . self::table('escort_days_off') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                escort_id BIGINT UNSIGNED NOT NULL,
                off_date DATE NOT NULL,
                is_full_day TINYINT(1) NOT NULL DEFAULT 1,
                start_minute SMALLINT UNSIGNED NULL,
                end_minute SMALLINT UNSIGNED NULL,
                reason VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_escort_off (escort_id, off_date)
            ) {$engine};",

            'booking_holds' => "CREATE TABLE " . self::table('booking_holds') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                hold_token VARCHAR(64) NOT NULL,
                idempotency_key VARCHAR(80) NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                package_id BIGINT UNSIGNED NOT NULL,
                work_date DATE NOT NULL,
                start_minute SMALLINT UNSIGNED NOT NULL,
                end_minute SMALLINT UNSIGNED NOT NULL,
                duration_hours TINYINT UNSIGNED NOT NULL DEFAULT 1,
                escort_ids_json TEXT NOT NULL,
                price_snapshot_json TEXT NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'active',
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_hold_token (hold_token),
                KEY idx_customer_status (customer_id, status),
                KEY idx_date_status (work_date, status, expires_at)
            ) {$engine};",

            'orders' => "CREATE TABLE " . self::table('orders') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_code VARCHAR(40) NOT NULL,
                wc_order_id BIGINT UNSIGNED NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                customer_game_uid VARCHAR(80) NOT NULL,
                service_id BIGINT UNSIGNED NOT NULL,
                package_id BIGINT UNSIGNED NULL,
                work_date DATE NULL,
                start_minute SMALLINT UNSIGNED NULL,
                end_minute SMALLINT UNSIGNED NULL,
                duration_hours TINYINT UNSIGNED NOT NULL DEFAULT 1,
                required_escorts TINYINT UNSIGNED NOT NULL DEFAULT 1,
                subtotal_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                surcharge_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                discount_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                total_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                commission_rate DECIMAL(5,2) NOT NULL DEFAULT 15.00,
                platform_fee_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                escort_pool_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                payment_status VARCHAR(24) NOT NULL DEFAULT 'unpaid',
                service_status VARCHAR(32) NOT NULL DEFAULT 'pending_payment',
                progress_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
                started_at DATETIME NULL,
                paused_at DATETIME NULL,
                paused_seconds INT UNSIGNED NOT NULL DEFAULT 0,
                pause_reason VARCHAR(255) NULL,
                awaiting_confirm_at DATETIME NULL,
                completed_at DATETIME NULL,
                confirmed_by BIGINT UNSIGNED NULL,
                topup_status VARCHAR(40) NULL,
                admin_note TEXT NULL,
                meta_json LONGTEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_order_code (order_code),
                UNIQUE KEY uq_wc_order_id (wc_order_id),
                KEY idx_customer (customer_id),
                KEY idx_status (service_status, payment_status)
            ) {$engine};",

            'order_escorts' => "CREATE TABLE " . self::table('order_escorts') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                escort_id BIGINT UNSIGNED NOT NULL,
                role_in_order VARCHAR(20) NOT NULL DEFAULT 'lead',
                is_vip TINYINT(1) NOT NULL DEFAULT 0,
                vip_surcharge_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                earning_share_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                assignment_status VARCHAR(24) NOT NULL DEFAULT 'assigned',
                progress_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
                is_ready_for_confirm TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_order_escort (order_id, escort_id),
                KEY idx_escort (escort_id)
            ) {$engine};",

            'order_evidence' => "CREATE TABLE " . self::table('order_evidence') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                uploaded_by BIGINT UNSIGNED NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                caption VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_order (order_id)
            ) {$engine};",

            'payments' => "CREATE TABLE " . self::table('payments') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                payment_code VARCHAR(48) NOT NULL,
                idempotency_key VARCHAR(80) NULL,
                order_id BIGINT UNSIGNED NOT NULL,
                wc_order_id BIGINT UNSIGNED NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                gateway VARCHAR(32) NOT NULL DEFAULT 'sandbox',
                amount_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                refunded_amount_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                is_sandbox TINYINT(1) NOT NULL DEFAULT 1,
                webhook_event_id VARCHAR(80) NULL,
                paid_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_payment_code (payment_code),
                KEY idx_order (order_id),
                KEY idx_pay_wc_order (wc_order_id)
            ) {$engine};",

            'earnings' => "CREATE TABLE " . self::table('earnings') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                order_escort_id BIGINT UNSIGNED NOT NULL,
                escort_id BIGINT UNSIGNED NOT NULL,
                base_share_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                vip_surcharge_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                platform_fee_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                net_earning_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                payout_id BIGINT UNSIGNED NULL,
                available_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_order_escort_earning (order_escort_id),
                KEY idx_escort_status (escort_id, status)
            ) {$engine};",

            'payouts' => "CREATE TABLE " . self::table('payouts') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                payout_code VARCHAR(40) NOT NULL,
                escort_id BIGINT UNSIGNED NOT NULL,
                amount_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                net_amount_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                bank_snapshot_json TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                transfer_ref VARCHAR(80) NULL,
                reject_reason VARCHAR(255) NULL,
                reviewed_by BIGINT UNSIGNED NULL,
                paid_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_payout_code (payout_code),
                KEY idx_escort (escort_id)
            ) {$engine};",

            'messages' => "CREATE TABLE " . self::table('messages') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                sender_id BIGINT UNSIGNED NOT NULL,
                body TEXT NOT NULL,
                is_internal_note TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_order_id (order_id, id)
            ) {$engine};",

            'tickets' => "CREATE TABLE " . self::table('tickets') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                ticket_code VARCHAR(40) NOT NULL,
                user_id BIGINT UNSIGNED NULL,
                order_id BIGINT UNSIGNED NULL,
                ticket_type VARCHAR(40) NOT NULL DEFAULT 'general_support',
                priority VARCHAR(20) NOT NULL DEFAULT 'normal',
                subject VARCHAR(200) NOT NULL,
                description TEXT NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'open',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_ticket_code (ticket_code),
                KEY idx_user (user_id)
            ) {$engine};",

            'ticket_replies' => "CREATE TABLE " . self::table('ticket_replies') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                ticket_id BIGINT UNSIGNED NOT NULL,
                sender_id BIGINT UNSIGNED NOT NULL,
                sender_type VARCHAR(20) NOT NULL DEFAULT 'customer',
                body TEXT NOT NULL,
                is_internal TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_ticket (ticket_id)
            ) {$engine};",

            'reviews' => "CREATE TABLE " . self::table('reviews') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                escort_id BIGINT UNSIGNED NOT NULL,
                rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
                comment TEXT NULL,
                is_public TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_order_escort_review (order_id, escort_id),
                KEY idx_escort_public (escort_id, is_public)
            ) {$engine};",

            'notifications' => "CREATE TABLE " . self::table('notifications') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(180) NOT NULL,
                body TEXT NOT NULL,
                action_url VARCHAR(255) NULL,
                read_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_user_read (user_id, read_at)
            ) {$engine};",

            'audit_logs' => "CREATE TABLE " . self::table('audit_logs') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                actor_id BIGINT UNSIGNED NULL,
                action VARCHAR(80) NOT NULL,
                target_type VARCHAR(60) NULL,
                target_id BIGINT UNSIGNED NULL,
                reason VARCHAR(255) NULL,
                meta_json LONGTEXT NULL,
                ip_address VARCHAR(45) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_action (action),
                KEY idx_created (created_at)
            ) {$engine};",

            'coupons' => "CREATE TABLE " . self::table('coupons') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                code VARCHAR(40) NOT NULL,
                discount_type VARCHAR(16) NOT NULL DEFAULT 'percent',
                discount_value INT UNSIGNED NOT NULL DEFAULT 10,
                min_order_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                max_uses INT UNSIGNED NOT NULL DEFAULT 100,
                used_count INT UNSIGNED NOT NULL DEFAULT 0,
                expires_at DATETIME NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_coupon_code (code)
            ) {$engine};",

            'safebox_tasks' => "CREATE TABLE " . self::table('safebox_tasks') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                chapter_code VARCHAR(32) NOT NULL,
                title VARCHAR(180) NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                updated_by BIGINT UNSIGNED NULL,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_order_sb (order_id)
            ) {$engine};",

            'red_items' => "CREATE TABLE " . self::table('red_items') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                item_name VARCHAR(160) NOT NULL,
                ordered_qty INT UNSIGNED NOT NULL DEFAULT 1,
                completed_qty INT UNSIGNED NOT NULL DEFAULT 0,
                unit_price_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_order_ri (order_id)
            ) {$engine};",

            'payment_gateways' => "CREATE TABLE " . self::table('payment_gateways') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                gateway_code VARCHAR(32) NOT NULL,
                display_name VARCHAR(120) NOT NULL,
                description VARCHAR(255) NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 0,
                is_sandbox TINYINT(1) NOT NULL DEFAULT 1,
                live_approved TINYINT(1) NOT NULL DEFAULT 0,
                approved_by BIGINT UNSIGNED NULL,
                approved_at DATETIME NULL,
                config_public_json LONGTEXT NULL,
                config_secret_enc LONGTEXT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                last_tested_at DATETIME NULL,
                last_test_ok TINYINT(1) NULL,
                last_test_message VARCHAR(255) NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_gateway_code (gateway_code)
            ) {$engine};",

            'payment_transactions' => "CREATE TABLE " . self::table('payment_transactions') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                txn_code VARCHAR(64) NOT NULL,
                payment_id BIGINT UNSIGNED NULL,
                order_id BIGINT UNSIGNED NOT NULL,
                gateway VARCHAR(32) NOT NULL,
                txn_type VARCHAR(24) NOT NULL DEFAULT 'charge',
                provider_txn_id VARCHAR(120) NULL,
                idempotency_key VARCHAR(96) NULL,
                amount_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                currency VARCHAR(8) NOT NULL DEFAULT 'VND',
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                is_sandbox TINYINT(1) NOT NULL DEFAULT 1,
                raw_summary_json LONGTEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_txn_code (txn_code),
                KEY idx_payment (payment_id),
                KEY idx_order (order_id),
                KEY idx_gateway_status (gateway, status)
            ) {$engine};",

            'payment_webhooks' => "CREATE TABLE " . self::table('payment_webhooks') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                gateway VARCHAR(32) NOT NULL,
                event_id VARCHAR(120) NOT NULL,
                signature_valid TINYINT(1) NOT NULL DEFAULT 0,
                http_status SMALLINT UNSIGNED NOT NULL DEFAULT 200,
                order_code VARCHAR(48) NULL,
                payment_code VARCHAR(64) NULL,
                amount_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                processing_status VARCHAR(32) NOT NULL DEFAULT 'received',
                error_message VARCHAR(255) NULL,
                payload_hash VARCHAR(64) NULL,
                payload_redacted_json LONGTEXT NULL,
                ip_address VARCHAR(45) NULL,
                received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                processed_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_gw_event (gateway, event_id),
                KEY idx_order_code (order_code),
                KEY idx_proc_status (processing_status)
            ) {$engine};",

            'payment_status_logs' => "CREATE TABLE " . self::table('payment_status_logs') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                payment_id BIGINT UNSIGNED NULL,
                order_id BIGINT UNSIGNED NOT NULL,
                from_status VARCHAR(24) NOT NULL,
                to_status VARCHAR(24) NOT NULL,
                actor_id BIGINT UNSIGNED NULL,
                source VARCHAR(32) NOT NULL DEFAULT 'system',
                note VARCHAR(255) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_payment_log (payment_id),
                KEY idx_order_log (order_id)
            ) {$engine};",

            'refunds' => "CREATE TABLE " . self::table('refunds') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                refund_code VARCHAR(48) NOT NULL,
                payment_id BIGINT UNSIGNED NOT NULL,
                order_id BIGINT UNSIGNED NOT NULL,
                customer_id BIGINT UNSIGNED NOT NULL,
                idempotency_key VARCHAR(96) NOT NULL,
                refund_type VARCHAR(16) NOT NULL DEFAULT 'full',
                amount_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(24) NOT NULL DEFAULT 'requested',
                reason TEXT NULL,
                admin_note TEXT NULL,
                is_sandbox TINYINT(1) NOT NULL DEFAULT 1,
                provider_refund_id VARCHAR(120) NULL,
                requested_by BIGINT UNSIGNED NULL,
                reviewed_by BIGINT UNSIGNED NULL,
                approved_at DATETIME NULL,
                completed_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_refund_code (refund_code),
                UNIQUE KEY uq_refund_idem (idempotency_key),
                KEY idx_refund_payment (payment_id),
                KEY idx_refund_order (order_id),
                KEY idx_refund_status (status)
            ) {$engine};",

            'reconciliations' => "CREATE TABLE " . self::table('reconciliations') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                reconcile_code VARCHAR(48) NOT NULL,
                payment_id BIGINT UNSIGNED NULL,
                order_id BIGINT UNSIGNED NOT NULL,
                gateway VARCHAR(32) NOT NULL,
                expected_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                received_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                diff_vnd BIGINT NOT NULL DEFAULT 0,
                status VARCHAR(24) NOT NULL DEFAULT 'matched',
                resolution_note TEXT NULL,
                checked_by BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                resolved_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_reconcile_code (reconcile_code),
                KEY idx_recon_payment (payment_id),
                KEY idx_recon_order (order_id),
                KEY idx_recon_status (status)
            ) {$engine};",

            'items' => "CREATE TABLE " . self::table('items') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                code VARCHAR(64) NOT NULL,
                name VARCHAR(180) NOT NULL,
                description TEXT NULL,
                rarity VARCHAR(24) NOT NULL DEFAULT 'legendary',
                price_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                stock_qty INT UNSIGNED NOT NULL DEFAULT 0,
                reserved_qty INT UNSIGNED NOT NULL DEFAULT 0,
                image_url VARCHAR(255) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                is_archived TINYINT(1) NOT NULL DEFAULT 0,
                is_out_of_stock TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_item_code (code),
                KEY idx_item_active (is_active, is_archived, sort_order)
            ) {$engine};",

            'safebox_chapters' => "CREATE TABLE " . self::table('safebox_chapters') . " (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                chapter_code VARCHAR(32) NOT NULL,
                title VARCHAR(180) NOT NULL,
                description TEXT NULL,
                image_url VARCHAR(255) NULL,
                price_vnd BIGINT UNSIGNED NOT NULL DEFAULT 0,
                tasks_json LONGTEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                is_archived TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_chapter_code (chapter_code),
                KEY idx_chapter_active (is_active, is_archived, sort_order)
            ) {$engine};",
        ];

        $created = [];
        foreach ($tables as $key => $sql) {
            dbDelta($sql);
            $created[] = self::table($key);
        }

        // Migration an toàn cho bảng hiện có (không xóa cột/dữ liệu cũ, chạy lại idempotent)
        $ordersTable = self::table('orders');
        self::ensure_column($ordersTable, 'wc_order_id', 'BIGINT UNSIGNED NULL AFTER `order_code`');
        self::ensure_index($ordersTable, 'uq_wc_order_id', 'UNIQUE KEY `uq_wc_order_id` (`wc_order_id`)');
        self::ensure_column($ordersTable, 'hold_expires_at', 'DATETIME NULL AFTER `end_minute`');
        self::ensure_column($ordersTable, 'payment_gateway', 'VARCHAR(32) NULL AFTER `payment_status`');
        self::ensure_index($ordersTable, 'idx_hold_expires', 'KEY `idx_hold_expires` (`payment_status`, `hold_expires_at`)');

        $payTable = self::table('payments');
        self::ensure_column($payTable, 'wc_order_id', 'BIGINT UNSIGNED NULL AFTER `order_id`');
        self::ensure_index($payTable, 'idx_pay_wc_order', 'KEY `idx_pay_wc_order` (`wc_order_id`)');
        self::ensure_column($payTable, 'reference_code', 'VARCHAR(64) NULL AFTER `payment_code`');
        self::ensure_column($payTable, 'provider_txn_id', 'VARCHAR(120) NULL AFTER `gateway`');
        self::ensure_column($payTable, 'qr_payload', 'TEXT NULL AFTER `status`');
        self::ensure_column($payTable, 'qr_url', 'TEXT NULL AFTER `qr_payload`');
        self::ensure_column($payTable, 'transfer_content', 'VARCHAR(160) NULL AFTER `qr_url`');
        self::ensure_column($payTable, 'expires_at', 'DATETIME NULL AFTER `transfer_content`');
        self::ensure_column($payTable, 'late_payment', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `paid_at`');
        self::ensure_column($payTable, 'anomaly_flag', 'VARCHAR(64) NULL AFTER `late_payment`');
        self::ensure_column($payTable, 'anomaly_note', 'TEXT NULL AFTER `anomaly_flag`');
        self::ensure_column($payTable, 'reconciled_at', 'DATETIME NULL AFTER `anomaly_note`');
        self::ensure_column($payTable, 'reconciled_by', 'BIGINT UNSIGNED NULL AFTER `reconciled_at`');
        self::ensure_column($payTable, 'meta_json', 'LONGTEXT NULL AFTER `reconciled_by`');
        self::ensure_column($payTable, 'updated_at', 'DATETIME NULL AFTER `created_at`');
        self::ensure_index($payTable, 'idx_pay_ref', 'UNIQUE KEY `idx_pay_ref` (`reference_code`)');
        self::ensure_index($payTable, 'idx_pay_status', 'KEY `idx_pay_status` (`status`, `gateway`)');
        self::ensure_index($payTable, 'idx_pay_customer', 'KEY `idx_pay_customer` (`customer_id`, `created_at`)');

        // Migration an toàn cho bảng escort_profiles (Soft Delete, Tạm đình chỉ, Hủy phê duyệt, Khôi phục & Dịch vụ hỗ trợ)
        $escTable = self::table('escort_profiles');
        self::ensure_column($escTable, 'supported_service_ids_json', 'TEXT NULL AFTER `vip_hourly_fee_vnd`');
        self::ensure_column($escTable, 'status', "VARCHAR(24) NOT NULL DEFAULT 'active' AFTER `is_accepting_orders`");
        self::ensure_column($escTable, 'status_reason', 'VARCHAR(255) NULL AFTER `status`');
        self::ensure_column($escTable, 'suspended_at', 'DATETIME NULL AFTER `status_reason`');
        self::ensure_column($escTable, 'revoked_at', 'DATETIME NULL AFTER `suspended_at`');
        self::ensure_column($escTable, 'revoked_by', 'BIGINT UNSIGNED NULL AFTER `revoked_at`');
        self::ensure_column($escTable, 'deleted_at', 'DATETIME NULL AFTER `revoked_by`');
        self::ensure_column($escTable, 'updated_at', 'DATETIME NULL AFTER `created_at`');
        self::ensure_index($escTable, 'idx_escort_status', 'KEY `idx_escort_status` (`status`, `is_accepting_orders`, `deleted_at`)');

        // Migration an toàn cho bảng escort_schedules (lịch lặp lại theo tuần)
        $schedTable = self::table('escort_schedules');
        self::ensure_column($schedTable, 'recurrence_group', 'VARCHAR(40) NULL AFTER `status`');
        self::ensure_column($schedTable, 'updated_at', 'DATETIME NULL AFTER `created_at`');
        self::ensure_index($schedTable, 'idx_sched_recur', 'KEY `idx_sched_recur` (`recurrence_group`)');

        // Migration an toàn cho packages (hình ảnh, delta_coins, min_tier, lưu trữ mềm) & red_items (liên kết tồn kho item_id)
        $pkgTable = self::table('packages');
        self::ensure_column($pkgTable, 'image_url', 'VARCHAR(255) NULL AFTER `description`');
        self::ensure_column($pkgTable, 'delta_coins', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `max_hours`');
        self::ensure_column($pkgTable, 'min_tier', "VARCHAR(20) NOT NULL DEFAULT 'tier_b' AFTER `required_escorts`");
        self::ensure_column($pkgTable, 'is_archived', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`');
        self::ensure_column($pkgTable, 'updated_at', 'DATETIME NULL');

        // Migration an toàn v1.5.0 cho escort_profiles: Auto Accept, phân bổ công bằng last_assigned_at, chuẩn hóa TIER-S/A/B
        $profTable = self::table('escort_profiles');
        self::ensure_column($profTable, 'auto_accept', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_accepting_orders`');
        self::ensure_column($profTable, 'last_assigned_at', 'DATETIME NULL AFTER `auto_accept`');
        $wpdb->query("UPDATE {$profTable} SET tier = 'tier_s' WHERE LOWER(tier) IN ('elite','vip','s','tier-s')");
        $wpdb->query("UPDATE {$profTable} SET tier = 'tier_a' WHERE LOWER(tier) IN ('pro','a','tier-a')");
        $wpdb->query("UPDATE {$profTable} SET tier = 'tier_b' WHERE LOWER(tier) IN ('standard','b','tier-b','')");

        $riTable = self::table('red_items');
        self::ensure_column($riTable, 'item_id', 'BIGINT UNSIGNED NULL AFTER `order_id`');
        self::ensure_index($riTable, 'idx_ri_item', 'KEY `idx_ri_item` (`item_id`)');

        self::seed_default_gateways();
        // Chuẩn hóa không phá hủy mã cổng cũ (nếu có) về cổng nội bộ Delta Force Core mà không xóa bất kỳ lịch sử giao dịch nào
        $wpdb->query("UPDATE {$ordersTable} SET payment_gateway = 'sandbox' WHERE payment_gateway = 'dfh_wc_sandbox'");
        $wpdb->query("UPDATE {$ordersTable} SET payment_gateway = 'vietqr' WHERE payment_gateway = 'dfh_wc_vietqr'");
        $wpdb->query("UPDATE {$ordersTable} SET payment_gateway = 'bank_transfer' WHERE payment_gateway = 'bacs'");
        $wpdb->query("UPDATE {$payTable} SET gateway = 'sandbox' WHERE gateway = 'dfh_wc_sandbox'");
        $wpdb->query("UPDATE {$payTable} SET gateway = 'vietqr' WHERE gateway = 'dfh_wc_vietqr'");
        $wpdb->query("UPDATE {$payTable} SET gateway = 'bank_transfer' WHERE gateway = 'bacs'");
        if (class_exists('DFH_Catalog')) {
            DFH_Catalog::migrate_and_seed_defaults();
        }
        // Chuyển cấu hình giữ lịch mặc định cũ (10 phút) sang chuẩn mới 5 phút (300 giây) một lần duy nhất
        if (! get_option('dfh_hold_migrated_5m')) {
            $settings = get_option('dfh_settings', []);
            if (is_array($settings) && (! isset($settings['hold_minutes']) || (int) $settings['hold_minutes'] === 10)) {
                $settings['hold_minutes'] = defined('DFH_DEFAULT_HOLD_MINUTES') ? DFH_DEFAULT_HOLD_MINUTES : 5;
                update_option('dfh_settings', $settings);
            }
            update_option('dfh_hold_migrated_5m', 1);
        }
        update_option('dfh_db_version', self::DB_VERSION);

        return $created;
    }

    public static function seed_default_gateways(): void
    {
        global $wpdb;
        $table = self::table('payment_gateways');
        $defaults = [
            ['gateway_code' => 'sandbox', 'display_name' => 'Thanh toán chế độ thử nghiệm', 'description' => 'Mô phỏng toàn bộ luồng thanh toán, đối soát và hoàn tiền không dùng tiền thật.', 'is_enabled' => 1, 'is_sandbox' => 1, 'sort_order' => 1],
            ['gateway_code' => 'vietqr', 'display_name' => 'VietQR Tự Động (EMVCo)', 'description' => 'Tạo mã QR VietQR chuẩn EMVCo riêng cho từng đơn hàng, tự động điền số tiền và nội dung chuyển khoản.', 'is_enabled' => 1, 'is_sandbox' => 1, 'sort_order' => 2],
            ['gateway_code' => 'bank_transfer', 'display_name' => 'Chuyển khoản ngân hàng', 'description' => 'Chuyển khoản nội địa kèm mã tham chiếu duy nhất và xác nhận đối soát chính thức.', 'is_enabled' => 1, 'is_sandbox' => 1, 'sort_order' => 3],
            ['gateway_code' => 'payos', 'display_name' => 'PayOS (VietQR API)', 'description' => 'Cổng thanh toán QR tự động PayOS hỗ trợ Webhook chữ ký HMAC-SHA256.', 'is_enabled' => 1, 'is_sandbox' => 1, 'sort_order' => 4],
            ['gateway_code' => 'vnpay', 'display_name' => 'VNPay QR / ATM', 'description' => 'Cổng thanh toán VNPay hỗ trợ IPN chữ ký HMAC-SHA512.', 'is_enabled' => 0, 'is_sandbox' => 1, 'sort_order' => 5],
            ['gateway_code' => 'momo', 'display_name' => 'Ví MoMo', 'description' => 'Cổng thanh toán Ví MoMo hỗ trợ QR và IPN chữ ký HMAC-SHA256.', 'is_enabled' => 0, 'is_sandbox' => 1, 'sort_order' => 6],
            ['gateway_code' => 'zalopay', 'display_name' => 'Ví ZaloPay', 'description' => 'Cổng thanh toán ZaloPay hỗ trợ Callback MAC HMAC-SHA256.', 'is_enabled' => 0, 'is_sandbox' => 1, 'sort_order' => 7],
        ];

        foreach ($defaults as $g) {
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE gateway_code = %s", $g['gateway_code']));
            if ($exists === 0) {
                $wpdb->insert($table, [
                    'gateway_code' => $g['gateway_code'],
                    'display_name' => $g['display_name'],
                    'description' => $g['description'],
                    'is_enabled' => $g['is_enabled'],
                    'is_sandbox' => $g['is_sandbox'],
                    'live_approved' => 0,
                    'config_public_json' => wp_json_encode([]),
                    'sort_order' => $g['sort_order'],
                ]);
            }
        }
    }

    /**
     * Lọc đệ quy mọi khóa nhạy cảm trước khi lưu log.
     *
     * @param  array<string|int, mixed>  $data
     * @return array<string|int, mixed>
     */
    public static function redact_array(array $data): array
    {
        $blocked = ['password', 'totp', 'secret', 'recovery', 'otp', 'api_key', 'checksum', 'hash_secret', 'access_key', 'key1', 'key2', 'card', 'cvv', 'pin', 'signature_secret', 'private_key', 'authorization'];
        $clean = [];
        foreach ($data as $k => $v) {
            $kLower = strtolower((string) $k);
            $isSensitive = false;
            foreach ($blocked as $needle) {
                if (str_contains($kLower, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }
            if ($isSensitive) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = self::redact_array($v);
            } else {
                $clean[$k] = $v;
            }
        }

        return $clean;
    }

    public static function audit(?int $actor_id, string $action, ?string $target_type = null, ?int $target_id = null, ?string $reason = null, array $meta = []): void
    {
        global $wpdb;
        $safeMeta = self::redact_array($meta);
        $wpdb->insert(self::table('audit_logs'), [
            'actor_id' => $actor_id,
            'action' => sanitize_text_field($action),
            'target_type' => $target_type ? sanitize_text_field($target_type) : null,
            'target_id' => $target_id,
            'reason' => $reason ? sanitize_text_field(mb_substr($reason, 0, 250)) : null,
            'meta_json' => ! empty($safeMeta) ? wp_json_encode($safeMeta) : null,
            'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : null,
            'created_at' => current_time('mysql'),
        ]);
    }

    public static function notify(int $user_id, string $title, string $body, ?string $url = null): void
    {
        global $wpdb;
        $wpdb->insert(self::table('notifications'), [
            'user_id' => $user_id,
            'title' => sanitize_text_field($title),
            'body' => sanitize_textarea_field($body),
            'action_url' => $url ? esc_url_raw($url) : null,
            'created_at' => current_time('mysql'),
        ]);
    }

    public static function vnd(int $amount): string
    {
        return number_format($amount, 0, ',', '.') . '₫';
    }
}
