<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Tích hợp đầy đủ menu "Delta Force Hub" trong WordPress Admin:
 * Tổng quan, Setup (1-Click), Quản lý dịch vụ, Đơn hàng, Khách hàng, Hộ tống, Lịch đặt, Thanh toán, Thu nhập & hoa hồng, Hỗ trợ khách hàng, Cài đặt hệ thống & 2FA.
 */
class DFH_Admin
{
    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'register_menus']);
        add_action('admin_init', [self::class, 'handle_admin_actions']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_admin_assets']);
    }

    public static function enqueue_admin_assets(string $hook): void
    {
        if (! str_contains($hook, 'dfh-services') && ! str_contains($hook, 'dfh-items') && ! str_contains($hook, 'dfh-news')) {
            return;
        }
        wp_enqueue_media();
        wp_add_inline_script('jquery', <<<'JS'
jQuery(function($){
    $(document).on('click', '.dfh-media-pick', function(e){
        e.preventDefault();
        var wrap = $(this).closest('.dfh-media-field');
        var input = wrap.find('input.dfh-media-url');
        var prev = wrap.find('img.dfh-media-preview');
        var frame = wp.media({ title: 'Chọn ảnh từ Thư viện Media', button: { text: 'Sử dụng ảnh này' }, multiple: false });
        frame.on('select', function(){
            var att = frame.state().get('selection').first().toJSON();
            if(att && att.url){
                input.val(att.url);
                if(prev.length){ prev.attr('src', att.url).show(); }
            }
        });
        frame.open();
    });
    $(document).on('click', '.dfh-media-clear', function(e){
        e.preventDefault();
        var wrap = $(this).closest('.dfh-media-field');
        wrap.find('input.dfh-media-url').val('');
        wrap.find('img.dfh-media-preview').hide();
    });
    $(document).on('click', '.dfh-news-media-pick', function(e){
        e.preventDefault();
        var wrap = $(this).closest('.dfh-news-thumb-field');
        var idInput = wrap.find('input.dfh-thumb-id');
        var prev = wrap.find('img.dfh-thumb-preview');
        var frame = wp.media({ title: 'Chọn ảnh đại diện Bản tin', button: { text: 'Chọn ảnh đại diện' }, multiple: false });
        frame.on('select', function(){
            var att = frame.state().get('selection').first().toJSON();
            if(att && att.id){
                idInput.val(att.id);
                if(prev.length && att.url){ prev.attr('src', att.url).show(); }
                wrap.find('input[name="clear_thumbnail"]').prop('checked', false);
                var altEl = $('#dfh-ed-cover-alt');
                if(altEl.length && !altEl.val() && (att.alt || att.title)){
                    altEl.val(att.alt || att.title);
                }
                var metaEl = $('#dfh-ed-img-meta');
                if(metaEl.length){
                    var sub = (att.subtype || 'img').toUpperCase();
                    var kb = att.filesizeInBytes ? (Math.round(att.filesizeInBytes / 102.4) / 10) + ' KB' : '';
                    var isOpt = (sub === 'WEBP' || sub === 'SVG+XML' || sub === 'SVG');
                    metaEl.html('Định dạng: <strong>' + sub + '</strong>' + (att.width ? ' · Kích thước: <strong>' + att.width + '×' + att.height + 'px</strong>' : '') + (kb ? ' · Dung lượng: <strong>' + kb + '</strong>' : '') + (isOpt ? ' <span style="color:#15803d;font-weight:700;">✔ Chuẩn WebP/SVG</span>' : ' <span style="color:#d97706;font-weight:700;">⚠ Bấm "Tối ưu ảnh này sang WebP"</span>'));
                }
            }
        });
        frame.open();
    });
});
JS
        );
    }

    public static function register_menus(): void
    {
        $cap = 'manage_options';
        add_menu_page('Delta Force Hub', 'Delta Force Hub', $cap, 'dfh-overview', [self::class, 'page_overview'], 'dashicons-shield', 3);

        add_submenu_page('dfh-overview', 'Tổng quan — Delta Force Hub', 'Tổng quan', $cap, 'dfh-overview', [self::class, 'page_overview']);
        add_submenu_page('dfh-overview', 'Khởi tạo Website nhanh', 'Khởi tạo nhanh', $cap, 'dfh-setup', [self::class, 'page_setup']);
        add_submenu_page('dfh-overview', 'Quản lý dịch vụ', 'Quản lý dịch vụ', $cap, 'dfh-services', [self::class, 'page_services']);
        add_submenu_page('dfh-overview', 'Quản lý vật phẩm (Mua Đồ)', 'Quản lý vật phẩm', $cap, 'dfh-items', [self::class, 'page_items']);
        add_submenu_page('dfh-overview', 'Quản lý đơn hàng', 'Quản lý đơn hàng', $cap, 'dfh-orders', [self::class, 'page_orders']);
        add_submenu_page('dfh-overview', 'Quản lý khách hàng', 'Quản lý khách hàng', $cap, 'dfh-customers', [self::class, 'page_customers']);
        add_submenu_page('dfh-overview', 'Quản lý hộ tống', 'Quản lý hộ tống', $cap, 'dfh-escorts', [self::class, 'page_escorts']);
        add_submenu_page('dfh-overview', 'Quản lý lịch đặt', 'Quản lý lịch đặt', $cap, 'dfh-schedules', [self::class, 'page_schedules']);
        add_submenu_page('dfh-overview', 'Thanh toán — Delta Force Hub', 'Thanh toán', $cap, 'dfh-payments', [self::class, 'page_payments']);
        add_submenu_page('dfh-overview', 'Thu nhập và hoa hồng', 'Thu nhập và hoa hồng', $cap, 'dfh-finance', [self::class, 'page_finance']);
        add_submenu_page('dfh-overview', 'Quản lý bản tin', 'Quản lý bản tin', $cap, 'dfh-news', [DFH_News::class, 'render_admin_page']);
        add_submenu_page('dfh-overview', 'Hỗ trợ khách hàng', 'Hỗ trợ khách hàng', $cap, 'dfh-support', [self::class, 'page_support']);
        add_submenu_page('dfh-overview', 'Bảo mật & Sao lưu', 'Bảo mật & Sao lưu', $cap, 'dfh-security-backup', [DFH_Updraft_Bridge::class, 'render_security_backup_page']);
        add_submenu_page('dfh-overview', 'Cài đặt hệ thống & 2FA', 'Cài đặt hệ thống', $cap, 'dfh-settings', [self::class, 'page_settings']);
        add_submenu_page(null, 'Xác thực 2FA', 'Xác thực 2FA', $cap, 'dfh-2fa', [self::class, 'page_2fa_verify']);
    }

    public static function handle_admin_actions(): void
    {
        // Xuất dữ liệu CSV an toàn (có kiểm tra quyền + Nonce + chống CSV Formula Injection)
        if (! empty($_GET['dfh_export_csv']) && current_user_can('manage_options')) {
            check_admin_referer('dfh_export_csv');
            self::stream_csv(sanitize_key((string) $_GET['dfh_export_csv']));
            exit;
        }

        if (empty($_POST['dfh_admin_action']) || ! current_user_can('manage_options')) {
            return;
        }
        $action = sanitize_key((string) $_POST['dfh_admin_action']);
        check_admin_referer('dfh_admin_' . $action, '_dfh_admin_nonce');

        global $wpdb;
        $uid = get_current_user_id();

        if ($action === 'create_coupon') {
            $code = strtoupper(preg_replace('/[^A-Z0-9_-]/', '', (string) ($_POST['code'] ?? '')));
            if ($code !== '') {
                $wpdb->replace(DFH_DB::table('coupons'), [
                    'code' => $code,
                    'discount_type' => ($_POST['discount_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent',
                    'discount_value' => max(1, (int) ($_POST['discount_value'] ?? 10)),
                    'min_order_vnd' => max(0, (int) ($_POST['min_order_vnd'] ?? 0)),
                    'max_uses' => max(1, (int) ($_POST['max_uses'] ?? 100)),
                    'used_count' => 0,
                    'expires_at' => ! empty($_POST['expires_at']) ? sanitize_text_field((string) $_POST['expires_at']) . ' 23:59:59' : null,
                    'is_active' => 1,
                    'created_at' => current_time('mysql'),
                ]);
                DFH_DB::audit($uid, 'admin.coupon.created', 'coupon', (int) $wpdb->insert_id, 'Tạo mã giảm giá ' . $code);
                set_transient('dfh_admin_notice_' . $uid, 'Đã tạo mã giảm giá ' . $code, 60);
            }
            wp_safe_redirect(admin_url('admin.php?page=dfh-services'));
            exit;
        }

        if ($action === 'toggle_coupon') {
            $cid = (int) ($_POST['coupon_id'] ?? 0);
            $cur = (int) $wpdb->get_var($wpdb->prepare('SELECT is_active FROM ' . DFH_DB::table('coupons') . ' WHERE id = %d', $cid));
            $wpdb->update(DFH_DB::table('coupons'), ['is_active' => $cur ? 0 : 1], ['id' => $cid]);
            DFH_DB::audit($uid, 'admin.coupon.toggled', 'coupon', $cid);
            set_transient('dfh_admin_notice_' . $uid, 'Đã đổi trạng thái mã giảm giá #' . $cid, 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-services'));
            exit;
        }

        if ($action === 'calendar_reassign') {
            $res = DFH_Engine::calendar_reassign_order(
                (int) ($_POST['order_id'] ?? 0),
                $uid,
                (int) ($_POST['target_escort_id'] ?? 0),
                sanitize_text_field((string) ($_POST['new_date'] ?? DFH_Calendar::today_vn())),
                (int) ($_POST['new_start_minute'] ?? 1080)
            );
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(add_query_arg('cal_date', sanitize_text_field((string) ($_POST['new_date'] ?? DFH_Calendar::today_vn())), admin_url('admin.php?page=dfh-schedules')));
            exit;
        }

        if ($action === 'admin_add_schedule') {
            $escId = (int) ($_POST['escort_id'] ?? 0);
            $wDate = sanitize_text_field((string) ($_POST['work_date'] ?? DFH_Calendar::today_vn()));
            $sMin = DFH_Calendar::parse_time_to_minute((string) ($_POST['start_time'] ?? '08:00'));
            $eMin = DFH_Calendar::parse_time_to_minute((string) ($_POST['end_time'] ?? '22:00'));
            $rep = ! empty($_POST['repeat_weekly']);
            $weeks = (int) ($_POST['repeat_weeks'] ?? 4);
            $wds = array_map('intval', (array) ($_POST['weekdays'] ?? []));
            $res = DFH_Calendar::register_escort_schedule($escId, $wDate, $sMin, $eMin, $rep, $weeks, $wds);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(add_query_arg('cal_date', $wDate, admin_url('admin.php?page=dfh-schedules')));
            exit;
        }

        if ($action === 'admin_edit_schedule') {
            $sid = (int) ($_POST['schedule_id'] ?? 0);
            $wDate = sanitize_text_field((string) ($_POST['work_date'] ?? DFH_Calendar::today_vn()));
            $sMin = DFH_Calendar::parse_time_to_minute((string) ($_POST['start_time'] ?? '08:00'));
            $eMin = DFH_Calendar::parse_time_to_minute((string) ($_POST['end_time'] ?? '22:00'));
            $res = DFH_Calendar::admin_update_schedule($sid, $uid, $wDate, $sMin, $eMin);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(add_query_arg('cal_date', $wDate, admin_url('admin.php?page=dfh-schedules')));
            exit;
        }

        if ($action === 'admin_delete_schedule') {
            $sid = (int) ($_POST['schedule_id'] ?? 0);
            $res = DFH_Calendar::delete_escort_schedule($sid, $uid, true);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-schedules'));
            exit;
        }

        if ($action === 'run_setup') {
            $res = DFH_Setup::run_one_click_setup();
            set_transient('dfh_admin_notice_' . $uid, 'Khởi tạo hoàn tất! Bảng DB: ' . $res['tables_count'] . ', Trang: ' . $res['pages_total'] . ' (tạo mới ' . $res['pages_created'] . '), Dịch vụ mới: ' . $res['services_seeded'] . ', Gói mới: ' . $res['packages_seeded'] . '. Có thể chạy lại an toàn không trùng lặp.', 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-setup'));
            exit;
        }

        if ($action === 'save_service') {
            $id = (int) ($_POST['service_id'] ?? 0);
            $wpdb->update(DFH_DB::table('services'), [
                'name' => sanitize_text_field((string) ($_POST['name'] ?? '')),
                'short_description' => sanitize_textarea_field((string) ($_POST['short_description'] ?? '')),
                'sort_order' => (int) ($_POST['sort_order'] ?? 0),
                'is_active' => ! empty($_POST['is_active']) ? 1 : 0,
            ], ['id' => $id]);
            DFH_DB::audit($uid, 'admin.service.updated', 'service', $id);
            set_transient('dfh_admin_notice_' . $uid, 'Đã cập nhật dịch vụ #' . $id, 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-services&tab=coupons'));
            exit;
        }

        if ($action === 'create_package' || $action === 'save_package') {
            $tab = sanitize_key((string) ($_POST['return_tab'] ?? 'keo_lao_ban'));
            $res = self::admin_save_package($uid, $_POST, $action === 'create_package');
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-services&tab=' . $tab));
            exit;
        }

        if (in_array($action, ['archive_package', 'restore_package', 'delete_package'], true)) {
            $tab = sanitize_key((string) ($_POST['return_tab'] ?? 'keo_lao_ban'));
            $mode = str_replace('_package', '', $action);
            $res = self::admin_archive_or_delete_package($uid, (int) ($_POST['package_id'] ?? 0), $mode);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-services&tab=' . $tab));
            exit;
        }

        if ($action === 'create_chapter' || $action === 'save_chapter') {
            $res = self::admin_save_chapter($uid, $_POST, $action === 'create_chapter');
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-services&tab=safe_box'));
            exit;
        }

        if (in_array($action, ['archive_chapter', 'restore_chapter', 'delete_chapter'], true)) {
            $mode = str_replace('_chapter', '', $action);
            $res = self::admin_archive_or_delete_chapter($uid, (int) ($_POST['chapter_id'] ?? 0), $mode);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-services&tab=safe_box'));
            exit;
        }

        if ($action === 'create_item' || $action === 'save_item') {
            $res = self::admin_save_item($uid, $_POST, $action === 'create_item');
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-items'));
            exit;
        }

        if ($action === 'toggle_item_stock') {
            $res = self::admin_toggle_item_stock($uid, (int) ($_POST['item_id'] ?? 0));
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-items'));
            exit;
        }

        if (in_array($action, ['archive_item', 'restore_item', 'delete_item'], true)) {
            $mode = str_replace('_item', '', $action);
            $res = self::admin_archive_or_delete_item($uid, (int) ($_POST['item_id'] ?? 0), $mode);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-items'));
            exit;
        }

        if ($action === 'create_escort_profile') {
            $res = DFH_Escorts::approve_profile(
                (int) ($_POST['user_id'] ?? 0),
                $uid,
                (string) ($_POST['callsign'] ?? 'OPERATIVE'),
                (string) ($_POST['tier'] ?? 'pro'),
                (int) ($_POST['vip_hourly_fee_vnd'] ?? 50000)
            );
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'update_escort_profile') {
            $res = DFH_Escorts::update_profile((int) ($_POST['profile_id'] ?? 0), $uid, [
                'callsign' => $_POST['callsign'] ?? '',
                'tier' => $_POST['tier'] ?? 'tier_a',
                'vip_hourly_fee_vnd' => (int) ($_POST['vip_hourly_fee_vnd'] ?? 0),
                'is_accepting_orders' => ! empty($_POST['is_accepting_orders']) ? 1 : 0,
                'auto_accept' => ! empty($_POST['auto_accept']) ? 1 : 0,
            ]);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'toggle_escort_auto_accept') {
            $targetUserId = (int) ($_POST['escort_user_id'] ?? 0);
            $res = DFH_Escorts::toggle_auto_accept($targetUserId, $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'adjust_escort_tier') {
            $res = DFH_Escorts::adjust_tier((int) ($_POST['profile_id'] ?? 0), $uid, sanitize_key((string) ($_POST['direction'] ?? 'up')));
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'toggle_escort_accepting') {
            $res = DFH_Escorts::toggle_accepting((int) ($_POST['profile_id'] ?? 0), $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'suspend_escort_profile') {
            $res = DFH_Escorts::suspend_profile(
                (int) ($_POST['profile_id'] ?? 0),
                $uid,
                (string) ($_POST['reason'] ?? '')
            );
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'revoke_escort_profile') {
            $res = DFH_Escorts::revoke_profile(
                (int) ($_POST['profile_id'] ?? 0),
                $uid,
                (string) ($_POST['reason'] ?? ''),
                ! empty($_POST['ack_active_orders'])
            );
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'restore_escort_profile') {
            $res = DFH_Escorts::restore_profile(
                (int) ($_POST['profile_id'] ?? 0),
                $uid,
                (string) ($_POST['reason'] ?? 'Khôi phục từ WP Admin')
            );
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'hard_delete_escort_profile') {
            $res = DFH_Escorts::delete_permanently(
                (int) ($_POST['profile_id'] ?? 0),
                $uid,
                (string) ($_POST['reason'] ?? 'Xóa vĩnh viễn từ WP Admin')
            );
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-escorts'));
            exit;
        }

        if ($action === 'order_exception') {
            $res = DFH_Engine::transition_order((int) ($_POST['order_id'] ?? 0), $uid, sanitize_key((string) ($_POST['transition'] ?? '')), ['reason' => sanitize_text_field((string) ($_POST['reason'] ?? ''))]);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-orders'));
            exit;
        }

        if ($action === 'release_earning') {
            $res = DFH_Engine::release_earning((int) ($_POST['earning_id'] ?? 0), $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-finance'));
            exit;
        }

        if ($action === 'decide_payout') {
            $res = DFH_Engine::decide_payout((int) ($_POST['payout_id'] ?? 0), $uid, sanitize_key((string) ($_POST['decision'] ?? '')), sanitize_text_field((string) ($_POST['reason'] ?? '')));
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-finance'));
            exit;
        }

        if ($action === 'refund_sandbox' || $action === 'admin_create_refund') {
            $payId = (int) ($_POST['payment_id'] ?? 0);
            $pay = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('payments') . ' WHERE id = %d', $payId));
            if ($pay) {
                $rType = sanitize_key((string) ($_POST['refund_type'] ?? 'full'));
                $rAmt = (int) ($_POST['refund_amount_vnd'] ?? ((int) $pay->amount_vnd - (int) $pay->refunded_amount_vnd));
                $reason = sanitize_textarea_field((string) ($_POST['reason'] ?? 'Admin tạo lệnh hoàn tiền'));
                $reqRes = DFH_Payment_Service::request_refund((int) $pay->order_id, $uid, $rType, $rAmt, $reason);
                if ($reqRes['ok'] && ! empty($reqRes['refund_id'])) {
                    $revRes = DFH_Payment_Service::review_refund((int) $reqRes['refund_id'], $uid, 'approve', $reason);
                    set_transient('dfh_admin_notice_' . $uid, $revRes['message'], 60);
                } else {
                    set_transient('dfh_admin_notice_' . $uid, $reqRes['message'], 60);
                }
            }
            wp_safe_redirect(admin_url('admin.php?page=dfh-payments&tab=refunds'));
            exit;
        }

        if ($action === 'review_refund') {
            $res = DFH_Payment_Service::review_refund(
                (int) ($_POST['refund_id'] ?? 0),
                $uid,
                sanitize_key((string) ($_POST['decision'] ?? '')),
                (string) ($_POST['admin_note'] ?? '')
            );
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-payments&tab=refunds'));
            exit;
        }

        if ($action === 'reconcile_payment') {
            $payId = (int) ($_POST['payment_id'] ?? 0);
            $res = DFH_Payment_Service::admin_reconcile_payment(
                $payId,
                $uid,
                sanitize_key((string) ($_POST['reconcile_action'] ?? 'mark_reconciled')),
                (string) ($_POST['note'] ?? '')
            );
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-payments&tab=detail&payment_id=' . $payId));
            exit;
        }

        if ($action === 'manual_confirm_payment' || $action === 'manual_reject_payment') {
            $payId = (int) ($_POST['payment_id'] ?? 0);
            $refCode = (string) ($_POST['reference_code'] ?? '');
            $reason = (string) ($_POST['reason'] ?? '');
            $res = $action === 'manual_confirm_payment'
                ? DFH_Payment_Service::admin_confirm_manual_payment($payId, $uid, $refCode, $reason)
                : DFH_Payment_Service::admin_reject_manual_payment($payId, $uid, $refCode, $reason);
            set_transient('dfh_admin_notice_' . $uid, ($res['ok'] ? '✔ ' : '✖ ') . $res['message'], 60);
            $returnTab = sanitize_key((string) ($_POST['return_tab'] ?? 'pending_confirm'));
            $dest = $returnTab === 'detail'
                ? admin_url('admin.php?page=dfh-payments&tab=detail&payment_id=' . $payId)
                : admin_url('admin.php?page=dfh-payments&tab=pending_confirm');
            wp_safe_redirect($dest);
            exit;
        }

        if ($action === 'save_gateway') {
            $gwCode = sanitize_key((string) ($_POST['gateway_code'] ?? ''));
            $res = DFH_Payment_Service::save_gateway_config($gwCode, $uid, $_POST);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-payments&tab=gateways'));
            exit;
        }

        if ($action === 'test_gateway') {
            $gwCode = sanitize_key((string) ($_POST['gateway_code'] ?? ''));
            $res = DFH_Payment_Service::test_gateway_connection($gwCode, $uid);
            set_transient('dfh_admin_notice_' . $uid, ($res['ok'] ? '✔ ' : '✖ ') . $res['message'], 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-payments&tab=gateways'));
            exit;
        }

        if ($action === 'reply_ticket') {
            $tid = (int) ($_POST['ticket_id'] ?? 0);
            $body = sanitize_textarea_field((string) ($_POST['body'] ?? ''));
            $isInt = ! empty($_POST['is_internal']) ? 1 : 0;
            if ($tid > 0 && $body !== '') {
                $wpdb->insert(DFH_DB::table('ticket_replies'), [
                    'ticket_id' => $tid,
                    'sender_id' => $uid,
                    'sender_type' => 'admin',
                    'body' => $body,
                    'is_internal' => $isInt,
                    'created_at' => current_time('mysql'),
                ]);
                $wpdb->update(DFH_DB::table('tickets'), ['status' => sanitize_key((string) ($_POST['status'] ?? 'in_review'))], ['id' => $tid]);
                DFH_DB::audit($uid, 'admin.ticket.replied', 'ticket', $tid);
                set_transient('dfh_admin_notice_' . $uid, 'Đã phản hồi yêu cầu hỗ trợ #' . $tid, 60);
            }
            wp_safe_redirect(admin_url('admin.php?page=dfh-support'));
            exit;
        }

        if ($action === 'save_settings') {
            $settings = [
                'currency' => 'VND',
                'timezone' => 'Asia/Ho_Chi_Minh',
                'commission_rate' => max(0, min(50, (float) ($_POST['commission_rate'] ?? 15))),
                'hold_minutes' => max(1, min(60, (int) ($_POST['hold_minutes'] ?? 5))),
                'slot_interval_minutes' => in_array((int) ($_POST['slot_interval_minutes'] ?? 30), [15, 30, 60], true) ? (int) $_POST['slot_interval_minutes'] : 30,
                'min_payout_vnd' => max(50000, (int) ($_POST['min_payout_vnd'] ?? 100000)),
                'sandbox_enabled' => ! empty($_POST['sandbox_enabled']),
                'auto_accept_enabled' => ! empty($_POST['auto_accept_enabled']) ? 1 : 0,
                'tier_surcharges' => [
                    DFH_Escorts::TIER_S => max(0, (int) ($_POST['tier_s_surcharge_vnd'] ?? 0)),
                    DFH_Escorts::TIER_A => max(0, (int) ($_POST['tier_a_surcharge_vnd'] ?? 0)),
                    DFH_Escorts::TIER_B => max(0, (int) ($_POST['tier_b_surcharge_vnd'] ?? 0)),
                ],
                'discord_url' => esc_url_raw((string) ($_POST['discord_url'] ?? '')),
                'telegram_url' => esc_url_raw((string) ($_POST['telegram_url'] ?? '')),
                'support_hotline' => sanitize_text_field((string) ($_POST['support_hotline'] ?? '')),
                'support_hours' => sanitize_text_field((string) ($_POST['support_hours'] ?? '24/7 (Asia/Ho_Chi_Minh)')),
            ];
            update_option('dfh_settings', $settings);
            DFH_DB::audit($uid, 'admin.settings.updated', 'system', null, 'Cập nhật cấu hình hệ thống, TIER & Auto Accept');
            set_transient('dfh_admin_notice_' . $uid, 'Đã lưu cài đặt hệ thống và ghi Audit Log.', 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-settings'));
            exit;
        }

        if ($action === 'execute_reset_data') {
            $scopes = array_map('sanitize_key', (array) ($_POST['reset_scopes'] ?? []));
            $confirmWord = (string) ($_POST['confirm_reset_word'] ?? '');
            $backupOk = ! empty($_POST['confirm_backup']);
            $res = DFH_Reset::execute_reset($uid, $scopes, $confirmWord, $backupOk);
            set_transient('dfh_admin_notice_' . $uid, ($res['ok'] ? '✔ ' : '✖ ') . $res['message'], 90);
            wp_safe_redirect(admin_url('admin.php?page=dfh-settings&tab=reset'));
            exit;
        }

        if ($action === 'enable_2fa') {
            $pendingSecret = (string) get_user_meta($uid, 'dfh_2fa_pending_secret', true);
            $code = (string) ($_POST['totp_code'] ?? '');
            if ($pendingSecret !== '' && DFH_TOTP::verify($pendingSecret, $code, $uid)) {
                $recovery = DFH_TOTP::generate_recovery_codes(8);
                update_user_meta($uid, 'dfh_2fa_secret_enc', DFH_TOTP::encrypt_secret($pendingSecret));
                update_user_meta($uid, 'dfh_2fa_recovery_hashes', $recovery['hashed']);
                update_user_meta($uid, 'dfh_2fa_enabled', 1);
                delete_user_meta($uid, 'dfh_2fa_pending_secret');
                DFH_Roles_Auth::mark_admin_2fa_verified($uid);
                set_transient('dfh_2fa_recovery_once_' . $uid, $recovery['plain'], 120);
                DFH_DB::audit($uid, 'admin.2fa.enabled', 'user', $uid, 'Kích hoạt TOTP 2FA RFC 6238');
                set_transient('dfh_admin_notice_' . $uid, 'Đã kích hoạt bảo mật Admin 2FA TOTP thành công! Hãy lưu lại 8 Recovery Keys hiển thị một lần bên dưới.', 60);
            } else {
                set_transient('dfh_admin_notice_' . $uid, 'Mã TOTP 6 chữ số không hợp lệ. Vui lòng thử lại.', 60);
            }
            wp_safe_redirect(admin_url('admin.php?page=dfh-settings'));
            exit;
        }

        if ($action === 'verify_2fa') {
            $enc = (string) get_user_meta($uid, 'dfh_2fa_secret_enc', true);
            $secret = DFH_TOTP::decrypt_secret($enc);
            $code = trim((string) ($_POST['totp_code'] ?? ''));
            if (($secret !== '' && DFH_TOTP::verify($secret, $code, $uid)) || DFH_TOTP::verify_recovery_code($uid, $code)) {
                DFH_Roles_Auth::mark_admin_2fa_verified($uid);
                wp_safe_redirect(admin_url('admin.php?page=dfh-overview'));
                exit;
            }
            set_transient('dfh_admin_notice_' . $uid, 'Mã 2FA TOTP hoặc Recovery Key không đúng.', 60);
            wp_safe_redirect(admin_url('admin.php?page=dfh-2fa'));
            exit;
        }
    }

    private static function csv_safe(string $v): string
    {
        return preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
    }

    private static function stream_csv(string $type): void
    {
        global $wpdb;
        $filename = 'delta-force-' . $type . '-' . wp_date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');

        if ($type === 'payments') {
            fputcsv($out, ['Payment Code', 'Reference Code', 'Order Code', 'Customer ID', 'Gateway', 'Amount VND', 'Refunded VND', 'Status', 'Sandbox', 'Late Payment', 'Anomaly', 'Paid At', 'Created At']);
            $payTable = DFH_DB::table('payments');
            $ordTable = DFH_DB::table('orders');
            $where = ['1=1'];
            $params = [];
            if (! empty($_GET['f_gateway'])) {
                $where[] = 'p.gateway = %s';
                $params[] = sanitize_key((string) $_GET['f_gateway']);
            }
            if (! empty($_GET['f_status'])) {
                $where[] = 'p.status = %s';
                $params[] = DFH_Payment_State::normalize((string) $_GET['f_status']);
            }
            if (! empty($_GET['f_from'])) {
                $where[] = 'p.created_at >= %s';
                $params[] = sanitize_text_field((string) $_GET['f_from']) . ' 00:00:00';
            }
            if (! empty($_GET['f_to'])) {
                $where[] = 'p.created_at <= %s';
                $params[] = sanitize_text_field((string) $_GET['f_to']) . ' 23:59:59';
            }
            $sql = "SELECT p.*, o.order_code FROM {$payTable} p LEFT JOIN {$ordTable} o ON o.id = p.order_id WHERE " . implode(' AND ', $where) . ' ORDER BY p.id DESC LIMIT 2000';
            $rows = ! empty($params) ? $wpdb->get_results($wpdb->prepare($sql, ...$params)) : $wpdb->get_results($sql);
            foreach ((array) $rows as $r) {
                fputcsv($out, [
                    self::csv_safe((string) $r->payment_code),
                    self::csv_safe((string) ($r->reference_code ?? '')),
                    self::csv_safe((string) ($r->order_code ?? ('#' . $r->order_id))),
                    (int) $r->customer_id,
                    (string) $r->gateway,
                    (int) $r->amount_vnd,
                    (int) $r->refunded_amount_vnd,
                    (string) $r->status,
                    $r->is_sandbox ? 'YES' : 'NO',
                    ! empty($r->late_payment) ? 'YES' : 'NO',
                    self::csv_safe((string) ($r->anomaly_flag ?? '')),
                    (string) ($r->paid_at ?? ''),
                    (string) $r->created_at,
                ]);
            }
        } elseif ($type === 'earnings') {
            fputcsv($out, ['ID', 'Order ID', 'Escort ID', 'Base Share VND', 'VIP VND', 'Platform Fee VND', 'Net Earning VND', 'Status', 'Available At']);
            $rows = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('earnings') . ' ORDER BY id DESC LIMIT 1000');
            foreach ($rows as $r) {
                fputcsv($out, [$r->id, $r->order_id, $r->escort_id, $r->base_share_vnd, $r->vip_surcharge_vnd, $r->platform_fee_vnd, $r->net_earning_vnd, $r->status, $r->available_at]);
            }
        } else {
            fputcsv($out, ['Order Code', 'Customer ID', 'UID Game', 'Work Date', 'Subtotal VND', 'VIP VND', 'Discount VND', 'Total VND', 'Payment Status', 'Service Status', 'Progress %', 'Created At']);
            $rows = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('orders') . ' ORDER BY id DESC LIMIT 1000');
            foreach ($rows as $r) {
                fputcsv($out, [self::csv_safe((string) $r->order_code), $r->customer_id, self::csv_safe((string) $r->customer_game_uid), $r->work_date, $r->subtotal_vnd, $r->surcharge_vnd, $r->discount_vnd, $r->total_vnd, $r->payment_status, $r->service_status, $r->progress_percent, $r->created_at]);
            }
        }
        fclose($out);
        DFH_DB::audit(get_current_user_id(), 'admin.csv.exported', 'export', null, 'Xuất CSV ' . $type);
    }

    private static function render_notice(): void
    {
        $key = 'dfh_admin_notice_' . get_current_user_id();
        $msg = get_transient($key);
        if ($msg) {
            delete_transient($key);
            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html((string) $msg) . '</strong></p></div>';
        }
    }

    public static function page_overview(): void
    {
        global $wpdb;
        $ordersCnt = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . DFH_DB::table('orders'));
        $paidRev = (int) $wpdb->get_var("SELECT COALESCE(SUM(amount_vnd),0) FROM " . DFH_DB::table('payments') . " WHERE status = 'paid'");
        $escortsCnt = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . DFH_DB::table('escort_profiles'));
        $pendingPayouts = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . DFH_DB::table('payouts') . " WHERE status = 'pending'");
        $openTickets = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . DFH_DB::table('tickets') . " WHERE status IN ('open','in_review')");

        echo '<div class="wrap"><h1>Delta Force Hub — Tổng Quan Điều Phối</h1>';
        self::render_notice();
        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin:16px 0;">';
        foreach ([
            ['Tổng Đơn Dịch Vụ', $ordersCnt],
            ['Doanh Thu Đã Xác Nhận', DFH_DB::vnd($paidRev)],
            ['Hồ Sơ Hộ Tống', $escortsCnt],
            ['Yêu Cầu Rút Tiền Chờ Duyệt', $pendingPayouts],
            ['Yêu Cầu Hỗ Trợ Đang Mở', $openTickets],
        ] as $card) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #84cc16;padding:14px;"><div style="font-size:12px;color:#646970;text-transform:uppercase;">' . esc_html($card[0]) . '</div><div style="font-size:22px;font-weight:700;margin-top:4px;">' . esc_html((string) $card[1]) . '</div></div>';
        }
        echo '</div>';
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=dfh-setup')) . '" class="button button-primary">Khởi Tạo Nhanh Website</a> ';
        echo '<a href="' . esc_url(admin_url('customize.php')) . '" class="button">Tùy Chỉnh Giao Diện</a> ';
        echo '<a href="' . esc_url(home_url('/')) . '" target="_blank" class="button">Xem Website Công Khai ↗</a></p></div>';
    }

    public static function page_setup(): void
    {
        $checks = DFH_Setup::check_hosting_environment();
        $lastRun = (string) get_option('dfh_setup_completed_at', '');
        echo '<div class="wrap"><h1>Delta Force Hub — Khởi Tạo Website Nhanh</h1>';
        self::render_notice();
        echo '<p>Nhấn nút bên dưới để tự động tạo toàn bộ bảng cơ sở dữ liệu, các trang website, Menu đầu/chân trang, Trang chủ tĩnh, Vai trò (Khách hàng / Hộ tống / Quản trị viên), Danh mục &amp; Gói dịch vụ, giao diện mặc định, tiền tệ <strong>VNĐ</strong> và múi giờ <strong>Việt Nam (GMT+7)</strong>. Có thể chạy lại an toàn mà không trùng lặp dữ liệu.</p>';
        if ($lastRun !== '') {
            echo '<div class="notice notice-info"><p>Lần khởi tạo gần nhất: <strong>' . esc_html($lastRun) . '</strong></p></div>';
        }
        echo '<form method="POST" style="margin:16px 0;">';
        wp_nonce_field('dfh_admin_run_setup', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="run_setup">';
        echo '<button type="submit" class="button button-primary button-hero">🚀 Khởi tạo toàn bộ website Delta Force</button>';
        echo '</form>';

        echo '<h2>Kiểm Tra Môi Trường Hosting (TENTEN Compatible)</h2><table class="widefat striped"><thead><tr><th>Hạng mục</th><th>Giá trị</th><th>Trạng thái</th></tr></thead><tbody>';
        foreach ($checks as $c) {
            echo '<tr><td>' . esc_html($c['label']) . '</td><td><code>' . esc_html($c['value']) . '</code></td><td>' . ($c['ok'] ? '<span style="color:#15803d;font-weight:700;">✔ ĐẠT</span>' : '<span style="color:#b91c1c;font-weight:700;">✖ CẦN KIỂM TRA</span>') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    /**
     * CRUD Gói dịch vụ (Kéo Lão Bản / Safe Box Full / Nạp Game) — KHÔNG bao giờ thay đổi giá đơn đã xác nhận.
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, message: string, id?: int}
     */
    public static function admin_save_package(int $admin_id, array $data, bool $is_create = false): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền quản lý gói dịch vụ (403).'];
        }
        global $wpdb;
        $pkgTable = DFH_DB::table('packages');
        $name = sanitize_text_field(wp_unslash((string) ($data['name'] ?? '')));
        if ($name === '') {
            return ['ok' => false, 'message' => 'Tên gói dịch vụ không được để trống.'];
        }
        $minH = max(0, min(24, (int) ($data['min_hours'] ?? 1)));
        $maxH = max($minH, min(24, (int) ($data['max_hours'] ?? 8)));
        $row = [
            'name' => $name,
            'description' => sanitize_textarea_field(wp_unslash((string) ($data['description'] ?? ''))),
            'image_url' => sanitize_text_field(wp_unslash((string) ($data['image_url'] ?? ''))),
            'base_price_vnd' => max(0, (int) ($data['base_price_vnd'] ?? 0)),
            'required_escorts' => max(0, min(5, (int) ($data['required_escorts'] ?? 0))),
            'min_tier' => class_exists('DFH_Escorts') ? DFH_Escorts::normalize_tier((string) ($data['min_tier'] ?? 'tier_b')) : 'tier_b',
            'min_hours' => $minH,
            'max_hours' => $maxH,
            'vip_surcharge_vnd' => max(0, (int) ($data['vip_surcharge_vnd'] ?? 0)),
            'delta_coins' => max(0, (int) ($data['delta_coins'] ?? 0)),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => ! empty($data['is_active']) ? 1 : 0,
            'updated_at' => current_time('mysql'),
        ];

        if ($is_create) {
            $svcId = (int) ($data['service_id'] ?? 0);
            if ($svcId <= 0) {
                return ['ok' => false, 'message' => 'Thiếu danh mục dịch vụ cho gói mới.'];
            }
            $code = sanitize_title(wp_unslash((string) ($data['code'] ?? '')));
            if ($code === '') {
                $code = sanitize_title($name) . '-' . strtolower(wp_generate_password(4, false, false));
            }
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$pkgTable} WHERE code = %s", $code));
            if ($exists > 0) {
                $code .= '-' . strtolower(wp_generate_password(3, false, false));
            }
            $row['service_id'] = $svcId;
            $row['code'] = $code;
            $row['is_archived'] = 0;
            $inserted = $wpdb->insert($pkgTable, $row);
            $newId = (int) $wpdb->insert_id;
            if (! $inserted || $newId <= 0) {
                return ['ok' => false, 'message' => 'Không thể lưu gói dịch vụ vào cơ sở dữ liệu: ' . (string) $wpdb->last_error];
            }
            DFH_DB::audit($admin_id, 'admin.package.created', 'package', $newId, 'Tạo gói ' . $name . ' (' . DFH_DB::vnd($row['base_price_vnd']) . ')');

            return ['ok' => true, 'message' => 'Đã thêm gói dịch vụ "' . $name . '" thành công!', 'id' => $newId];
        }

        $id = (int) ($data['package_id'] ?? 0);
        if ($id <= 0) {
            return ['ok' => false, 'message' => 'Không tìm thấy gói dịch vụ cần lưu.'];
        }
        $wpdb->update($pkgTable, $row, ['id' => $id]);
        DFH_DB::audit($admin_id, 'admin.package.updated', 'package', $id, 'Cập nhật gói ' . $name . ' (' . DFH_DB::vnd($row['base_price_vnd']) . ')');

        return ['ok' => true, 'message' => 'Đã cập nhật gói "' . $name . '" (giá đơn đã xác nhận trước đó không bị ảnh hưởng).', 'id' => $id];
    }

    /**
     * Lưu trữ / Khôi phục / Xóa gói (chỉ cho xóa vĩnh viễn nếu chưa phát sinh đơn hàng).
     *
     * @return array{ok: bool, message: string}
     */
    public static function admin_archive_or_delete_package(int $admin_id, int $package_id, string $mode): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền thao tác gói dịch vụ (403).'];
        }
        global $wpdb;
        $pkgTable = DFH_DB::table('packages');
        $ordTable = DFH_DB::table('orders');
        $pkg = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pkgTable} WHERE id = %d", $package_id));
        if (! $pkg) {
            return ['ok' => false, 'message' => 'Không tìm thấy gói dịch vụ.'];
        }
        if ($mode === 'archive') {
            $wpdb->update($pkgTable, ['is_archived' => 1, 'is_active' => 0, 'updated_at' => current_time('mysql')], ['id' => $package_id]);
            DFH_DB::audit($admin_id, 'admin.package.archived', 'package', $package_id, 'Lưu trữ gói ' . $pkg->name);

            return ['ok' => true, 'message' => 'Đã lưu trữ gói "' . $pkg->name . '" (đã ẩn khỏi website, giữ nguyên dữ liệu đơn cũ).'];
        }
        if ($mode === 'restore') {
            $wpdb->update($pkgTable, ['is_archived' => 0, 'is_active' => 1, 'updated_at' => current_time('mysql')], ['id' => $package_id]);
            DFH_DB::audit($admin_id, 'admin.package.restored', 'package', $package_id, 'Khôi phục gói ' . $pkg->name);

            return ['ok' => true, 'message' => 'Đã khôi phục gói "' . $pkg->name . '".'];
        }
        if ($mode === 'delete') {
            $ordCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ordTable} WHERE package_id = %d", $package_id));
            if ($ordCnt > 0) {
                return ['ok' => false, 'message' => 'Không thể xóa vĩnh viễn gói "' . $pkg->name . '" vì đã có ' . $ordCnt . ' đơn hàng liên quan. Vui lòng dùng nút Lưu trữ!'];
            }
            $wpdb->delete($pkgTable, ['id' => $package_id]);
            DFH_DB::audit($admin_id, 'admin.package.deleted', 'package', $package_id, 'Xóa vĩnh viễn gói ' . $pkg->name);

            return ['ok' => true, 'message' => 'Đã xóa vĩnh viễn gói "' . $pkg->name . '".'];
        }

        return ['ok' => false, 'message' => 'Thao tác không hợp lệ.'];
    }

    /**
     * CRUD Chương Safe Box 3×3.
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, message: string, id?: int}
     */
    public static function admin_save_chapter(int $admin_id, array $data, bool $is_create = false): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền quản lý Safe Box (403).'];
        }
        global $wpdb;
        $chapTable = DFH_DB::table('safebox_chapters');
        $title = sanitize_text_field(wp_unslash((string) ($data['title'] ?? '')));
        $code = strtoupper(preg_replace('/[^A-Z0-9_-]/', '', (string) ($data['chapter_code'] ?? '')));
        if ($title === '' || $code === '') {
            return ['ok' => false, 'message' => 'Mã chương và tiêu đề chương không được để trống.'];
        }
        $tasksRaw = (string) wp_unslash((string) ($data['tasks_text'] ?? ''));
        $tasks = array_values(array_filter(array_map(static fn (string $line): string => trim(sanitize_text_field($line)), preg_split('/\r\n|\r|\n/', $tasksRaw) ?: [])));
        if (empty($tasks)) {
            $tasks = [$title];
        }
        $row = [
            'chapter_code' => $code,
            'title' => $title,
            'description' => sanitize_textarea_field(wp_unslash((string) ($data['description'] ?? ''))),
            'image_url' => sanitize_text_field(wp_unslash((string) ($data['image_url'] ?? ''))),
            'price_vnd' => max(0, (int) ($data['price_vnd'] ?? 0)),
            'tasks_json' => wp_json_encode($tasks),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => ! empty($data['is_active']) ? 1 : 0,
            'updated_at' => current_time('mysql'),
        ];

        if ($is_create) {
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$chapTable} WHERE chapter_code = %s", $code));
            if ($exists > 0) {
                return ['ok' => false, 'message' => 'Mã chương ' . $code . ' đã tồn tại.'];
            }
            $row['is_archived'] = 0;
            $row['created_at'] = current_time('mysql');
            $wpdb->insert($chapTable, $row);
            $newId = (int) $wpdb->insert_id;
            DFH_DB::audit($admin_id, 'admin.safebox_chapter.created', 'safebox_chapter', $newId, 'Tạo chương ' . $code);

            return ['ok' => true, 'message' => 'Đã thêm chương Safe Box "' . $title . '" (' . count($tasks) . ' nhiệm vụ).', 'id' => $newId];
        }

        $id = (int) ($data['chapter_id'] ?? 0);
        $wpdb->update($chapTable, $row, ['id' => $id]);
        DFH_DB::audit($admin_id, 'admin.safebox_chapter.updated', 'safebox_chapter', $id, 'Cập nhật chương ' . $code);

        return ['ok' => true, 'message' => 'Đã lưu chương Safe Box "' . $title . '".', 'id' => $id];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function admin_archive_or_delete_chapter(int $admin_id, int $chapter_id, string $mode): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền thao tác chương Safe Box (403).'];
        }
        global $wpdb;
        $chapTable = DFH_DB::table('safebox_chapters');
        $ch = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$chapTable} WHERE id = %d", $chapter_id));
        if (! $ch) {
            return ['ok' => false, 'message' => 'Không tìm thấy chương Safe Box.'];
        }
        if ($mode === 'archive') {
            $wpdb->update($chapTable, ['is_archived' => 1, 'is_active' => 0, 'updated_at' => current_time('mysql')], ['id' => $chapter_id]);
            DFH_DB::audit($admin_id, 'admin.safebox_chapter.archived', 'safebox_chapter', $chapter_id);

            return ['ok' => true, 'message' => 'Đã lưu trữ chương "' . $ch->title . '".'];
        }
        if ($mode === 'restore') {
            $wpdb->update($chapTable, ['is_archived' => 0, 'is_active' => 1, 'updated_at' => current_time('mysql')], ['id' => $chapter_id]);
            DFH_DB::audit($admin_id, 'admin.safebox_chapter.restored', 'safebox_chapter', $chapter_id);

            return ['ok' => true, 'message' => 'Đã khôi phục chương "' . $ch->title . '".'];
        }
        if ($mode === 'delete') {
            $usedCnt = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . DFH_DB::table('safebox_tasks') . ' WHERE chapter_code = %s', (string) $ch->chapter_code));
            if ($usedCnt > 0) {
                return ['ok' => false, 'message' => 'Không thể xóa vĩnh viễn chương "' . $ch->title . '" vì đã có ' . $usedCnt . ' nhiệm vụ đơn hàng. Vui lòng dùng Lưu trữ!'];
            }
            $wpdb->delete($chapTable, ['id' => $chapter_id]);
            DFH_DB::audit($admin_id, 'admin.safebox_chapter.deleted', 'safebox_chapter', $chapter_id);

            return ['ok' => true, 'message' => 'Đã xóa vĩnh viễn chương "' . $ch->title . '".'];
        }

        return ['ok' => false, 'message' => 'Thao tác không hợp lệ.'];
    }

    /**
     * CRUD Vật phẩm Mua Đồ (wp_dfh_items).
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, message: string, id?: int}
     */
    public static function admin_save_item(int $admin_id, array $data, bool $is_create = false): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền quản lý vật phẩm (403).'];
        }
        global $wpdb;
        $itemTable = DFH_DB::table('items');
        $name = sanitize_text_field(wp_unslash((string) ($data['name'] ?? '')));
        if ($name === '') {
            return ['ok' => false, 'message' => 'Tên vật phẩm không được để trống.'];
        }
        $rarity = sanitize_key((string) ($data['rarity'] ?? 'rare'));
        if (! array_key_exists($rarity, DFH_Catalog::rarities())) {
            $rarity = 'rare';
        }
        $stockQty = max(0, (int) ($data['stock_qty'] ?? 0));
        $row = [
            'name' => $name,
            'description' => sanitize_textarea_field(wp_unslash((string) ($data['description'] ?? ''))),
            'rarity' => $rarity,
            'price_vnd' => max(0, (int) ($data['price_vnd'] ?? 0)),
            'stock_qty' => $stockQty,
            'image_url' => sanitize_text_field(wp_unslash((string) ($data['image_url'] ?? ''))),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => ! empty($data['is_active']) ? 1 : 0,
            'is_out_of_stock' => ($stockQty === 0 || ! empty($data['is_out_of_stock'])) ? 1 : 0,
            'updated_at' => current_time('mysql'),
        ];

        if ($is_create) {
            $code = strtoupper(preg_replace('/[^A-Z0-9_-]/', '', (string) ($data['code'] ?? '')));
            if ($code === '') {
                $code = 'ITEM-' . strtoupper(wp_generate_password(6, false, false));
            }
            $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$itemTable} WHERE code = %s", $code));
            if ($exists > 0) {
                $code .= '-' . strtoupper(wp_generate_password(3, false, false));
            }
            $row['code'] = $code;
            $row['reserved_qty'] = 0;
            $row['is_archived'] = 0;
            $row['created_at'] = current_time('mysql');
            $wpdb->insert($itemTable, $row);
            $newId = (int) $wpdb->insert_id;
            DFH_DB::audit($admin_id, 'admin.item.created', 'item', $newId, 'Thêm vật phẩm ' . $name . ' (' . DFH_DB::vnd($row['price_vnd']) . ', kho ' . $stockQty . ')');

            return ['ok' => true, 'message' => 'Đã thêm vật phẩm "' . $name . '" thành công!', 'id' => $newId];
        }

        $id = (int) ($data['item_id'] ?? 0);
        $wpdb->update($itemTable, $row, ['id' => $id]);
        DFH_DB::audit($admin_id, 'admin.item.updated', 'item', $id, 'Cập nhật vật phẩm ' . $name . ' (' . DFH_DB::vnd($row['price_vnd']) . ', kho ' . $stockQty . ')');

        return ['ok' => true, 'message' => 'Đã cập nhật vật phẩm "' . $name . '".', 'id' => $id];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function admin_toggle_item_stock(int $admin_id, int $item_id): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền thao tác vật phẩm (403).'];
        }
        global $wpdb;
        $itemTable = DFH_DB::table('items');
        $it = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$itemTable} WHERE id = %d", $item_id));
        if (! $it) {
            return ['ok' => false, 'message' => 'Không tìm thấy vật phẩm.'];
        }
        $nextOut = (int) $it->is_out_of_stock === 1 ? 0 : 1;
        $upd = ['is_out_of_stock' => $nextOut, 'updated_at' => current_time('mysql')];
        if ($nextOut === 0 && (int) $it->stock_qty === 0) {
            $upd['stock_qty'] = 1;
        }
        $wpdb->update($itemTable, $upd, ['id' => $item_id]);
        DFH_DB::audit($admin_id, 'admin.item.stock_toggled', 'item', $item_id, $nextOut ? 'Đánh dấu hết hàng' : 'Mở bán lại');

        return ['ok' => true, 'message' => $nextOut ? ('Đã đánh dấu HẾT HÀNG cho "' . $it->name . '".') : ('Đã mở bán lại "' . $it->name . '".')];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function admin_archive_or_delete_item(int $admin_id, int $item_id, string $mode): array
    {
        if (! user_can($admin_id, 'manage_options')) {
            return ['ok' => false, 'message' => 'Không có quyền thao tác vật phẩm (403).'];
        }
        global $wpdb;
        $itemTable = DFH_DB::table('items');
        $riTable = DFH_DB::table('red_items');
        $it = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$itemTable} WHERE id = %d", $item_id));
        if (! $it) {
            return ['ok' => false, 'message' => 'Không tìm thấy vật phẩm.'];
        }
        if ($mode === 'archive') {
            $wpdb->update($itemTable, ['is_archived' => 1, 'is_active' => 0, 'updated_at' => current_time('mysql')], ['id' => $item_id]);
            DFH_DB::audit($admin_id, 'admin.item.archived', 'item', $item_id, 'Lưu trữ vật phẩm ' . $it->name);

            return ['ok' => true, 'message' => 'Đã lưu trữ vật phẩm "' . $it->name . '".'];
        }
        if ($mode === 'restore') {
            $wpdb->update($itemTable, ['is_archived' => 0, 'is_active' => 1, 'updated_at' => current_time('mysql')], ['id' => $item_id]);
            DFH_DB::audit($admin_id, 'admin.item.restored', 'item', $item_id, 'Khôi phục vật phẩm ' . $it->name);

            return ['ok' => true, 'message' => 'Đã khôi phục vật phẩm "' . $it->name . '".'];
        }
        if ($mode === 'delete') {
            $usedCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$riTable} WHERE item_id = %d", $item_id));
            if ($usedCnt > 0) {
                return ['ok' => false, 'message' => 'Không thể xóa vĩnh viễn vật phẩm "' . $it->name . '" vì đã có ' . $usedCnt . ' đơn hàng liên quan. Vui lòng dùng Lưu trữ!'];
            }
            $wpdb->delete($itemTable, ['id' => $item_id]);
            DFH_DB::audit($admin_id, 'admin.item.deleted', 'item', $item_id, 'Xóa vĩnh viễn vật phẩm ' . $it->name);

            return ['ok' => true, 'message' => 'Đã xóa vĩnh viễn vật phẩm "' . $it->name . '".'];
        }

        return ['ok' => false, 'message' => 'Thao tác không hợp lệ.'];
    }

    private static function admin_img_preview_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (str_starts_with($path, 'http')) {
            return $path;
        }

        return get_template_directory_uri() . '/assets/' . ltrim($path, '/');
    }

    public static function page_services(): void
    {
        global $wpdb;
        $tab = sanitize_key((string) ($_GET['tab'] ?? 'keo_lao_ban'));
        if (! in_array($tab, ['keo_lao_ban', 'safe_box', 'nap_game', 'coupons'], true)) {
            $tab = 'keo_lao_ban';
        }
        $baseUrl = admin_url('admin.php?page=dfh-services');
        $services = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('services') . ' ORDER BY sort_order ASC');
        $svcBySlug = [];
        foreach ((array) $services as $s) {
            $svcBySlug[$s->slug] = $s;
        }
        $ordTable = DFH_DB::table('orders');

        echo '<div class="wrap"><h1>Quản Lý Dịch Vụ &amp; Gói Dịch Vụ (Đồng Bộ Toàn Website)</h1>';
        self::render_notice();
        echo '<p style="color:#50575e;">Mọi thay đổi tại đây đồng bộ ngay với Trang chủ, Trang dịch vụ, Trang đặt lịch và Checkout. Giá của các đơn hàng đã xác nhận trước đó sẽ <strong>không bị thay đổi</strong>. Quản lý vật phẩm Mua Đồ tại <a href="' . esc_url(admin_url('admin.php?page=dfh-items')) . '"><strong>Quản lý vật phẩm</strong></a>.</p>';

        echo '<h2 class="nav-tab-wrapper">';
        foreach ([
            'keo_lao_ban' => 'Kéo Lão Bản (Theo Giờ)',
            'safe_box' => 'Safe Box 3×3 (Chương & Trọn Bộ)',
            'nap_game' => 'Nạp Game (Delta Coins · Thử Nghiệm)',
            'coupons' => 'Danh Mục & Mã Giảm Giá',
        ] as $k => $lbl) {
            echo '<a href="' . esc_url(add_query_arg('tab', $k, $baseUrl)) . '" class="nav-tab ' . ($tab === $k ? 'nav-tab-active' : '') . '">' . esc_html($lbl) . '</a>';
        }
        echo '</h2>';

        if ($tab === 'keo_lao_ban') {
            $keoSvc = $svcBySlug['keo-lao-ban'] ?? null;
            $keoSvcId = $keoSvc ? (int) $keoSvc->id : 1;
            $pkgs = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE service_id = %d ORDER BY is_archived ASC, sort_order ASC, id ASC', $keoSvcId));

            echo '<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin:16px 0;">';
            echo '<h2 style="margin-top:0;">+ Thêm Gói Kéo Lão Bản Mới</h2>';
            echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;align-items:end;">';
            wp_nonce_field('dfh_admin_create_package', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="create_package"><input type="hidden" name="return_tab" value="keo_lao_ban"><input type="hidden" name="service_id" value="' . $keoSvcId . '"><input type="hidden" name="pricing_unit" value="hour">';
            echo '<label>Tên gói *<br><input type="text" name="name" required class="regular-text" style="width:100%;" placeholder="VD: Kéo 2vs1 VIP Pro"></label>';
            echo '<label>Mã gói (slug)<br><input type="text" name="code" style="width:100%;" placeholder="keo-2vs1-vip"></label>';
            echo '<label>Giá VNĐ / giờ *<br><input type="number" name="base_price_vnd" min="0" step="10000" value="250000" required style="width:100%;"></label>';
            echo '<label>Số Hộ tống *<br><input type="number" name="required_escorts" min="1" max="5" value="2" required style="width:100%;"></label>';
            echo '<label>Yêu cầu TIER tối thiểu<br><select name="min_tier" style="width:100%;"><option value="tier_b">TIER-B trở lên (Tất cả)</option><option value="tier_a">TIER-A trở lên</option><option value="tier_s">Chỉ TIER-S</option></select></label>';
            echo '<label>Giờ tối thiểu<br><input type="number" name="min_hours" min="1" max="24" value="1" style="width:100%;"></label>';
            echo '<label>Giờ tối đa<br><input type="number" name="max_hours" min="1" max="24" value="8" style="width:100%;"></label>';
            echo '<label>Phụ phí VIP (VNĐ)<br><input type="number" name="vip_surcharge_vnd" min="0" step="10000" value="50000" style="width:100%;"></label>';
            echo '<label>Thứ tự hiển thị<br><input type="number" name="sort_order" value="10" style="width:100%;"></label>';
            echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Ảnh đại diện gói<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="" style="display:none;width:48px;height:36px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" style="flex:1;" placeholder="URL ảnh hoặc chọn từ Thư viện Media"><button type="button" class="button dfh-media-pick">Chọn Ảnh Media</button><button type="button" class="button dfh-media-clear">Xóa</button></div></label></div>';
            echo '<label style="grid-column:1/-1;">Mô tả chi tiết<br><textarea name="description" rows="2" style="width:100%;" placeholder="Mô tả quyền lợi, chiến thuật, đội hình hộ tống..."></textarea></label>';
            echo '<label><input type="checkbox" name="is_active" value="1" checked> Hiển thị gói ngay</label>';
            echo '<div><button class="button button-primary">+ Thêm Gói Kéo Lão Bản</button></div></form></div>';

            echo '<h2>Danh Sách Gói Kéo Lão Bản (' . count($pkgs) . ')</h2>';
            foreach ((array) $pkgs as $p) {
                $ordCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ordTable} WHERE package_id = %d", (int) $p->id));
                $prevUrl = self::admin_img_preview_url($p->image_url);
                $archStyle = ! empty($p->is_archived) ? 'opacity:0.7;background:#f8fafc;' : 'background:#fff;';
                echo '<div style="border:1px solid #dcdcde;padding:14px;margin-bottom:12px;' . $archStyle . '">';
                echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;align-items:end;">';
                wp_nonce_field('dfh_admin_save_package', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="save_package"><input type="hidden" name="return_tab" value="keo_lao_ban"><input type="hidden" name="package_id" value="' . (int) $p->id . '">';
                echo '<div><strong><code>' . esc_html($p->code) . '</code></strong>' . (! empty($p->is_archived) ? ' <span style="color:#b91c1c;font-weight:700;">[ĐÃ LƯU TRỮ]</span>' : '') . '<br><small>Đơn phát sinh: ' . $ordCnt . '</small></div>';
                echo '<label>Tên gói<br><input type="text" name="name" value="' . esc_attr($p->name) . '" required style="width:100%;"></label>';
                echo '<label>Giá VNĐ/giờ<br><input type="number" name="base_price_vnd" value="' . (int) $p->base_price_vnd . '" min="0" step="10000" style="width:100%;"></label>';
                echo '<label>Số Hộ tống<br><input type="number" name="required_escorts" value="' . (int) $p->required_escorts . '" min="1" max="5" style="width:100%;"></label>';
                $curMinTier = DFH_Escorts::normalize_tier((string) ($p->min_tier ?? 'tier_b'));
                echo '<label>TIER tối thiểu<br><select name="min_tier" style="width:100%;"><option value="tier_b" ' . selected($curMinTier, 'tier_b', false) . '>TIER-B trở lên</option><option value="tier_a" ' . selected($curMinTier, 'tier_a', false) . '>TIER-A trở lên</option><option value="tier_s" ' . selected($curMinTier, 'tier_s', false) . '>Chỉ TIER-S</option></select></label>';
                echo '<label>Min / Max giờ<br><div style="display:flex;gap:4px;"><input type="number" name="min_hours" value="' . (int) $p->min_hours . '" min="1" max="24" style="width:50%;"><input type="number" name="max_hours" value="' . (int) $p->max_hours . '" min="1" max="24" style="width:50%;"></div></label>';
                echo '<label>Phụ phí VIP<br><input type="number" name="vip_surcharge_vnd" value="' . (int) $p->vip_surcharge_vnd . '" min="0" step="10000" style="width:100%;"></label>';
                echo '<label>Thứ tự<br><input type="number" name="sort_order" value="' . (int) $p->sort_order . '" style="width:100%;"></label>';
                echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Hình ảnh đại diện<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="' . esc_url($prevUrl) . '" style="' . ($prevUrl ? '' : 'display:none;') . 'width:56px;height:40px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" value="' . esc_attr((string) $p->image_url) . '" style="flex:1;"><button type="button" class="button dfh-media-pick">Chọn Ảnh</button><button type="button" class="button dfh-media-clear">Xóa</button></div></label></div>';
                echo '<label style="grid-column:1/-1;">Mô tả chi tiết<br><textarea name="description" rows="2" style="width:100%;">' . esc_textarea((string) $p->description) . '</textarea></label>';
                echo '<label><input type="checkbox" name="is_active" value="1" ' . checked(1, (int) $p->is_active, false) . '> Đang bật</label>';
                echo '<div><button class="button button-primary">Lưu Thay Đổi</button></div></form>';

                echo '<div style="display:flex;gap:8px;margin-top:10px;padding-top:8px;border-top:1px solid #eee;">';
                if (empty($p->is_archived)) {
                    echo '<form method="POST">' . wp_nonce_field('dfh_admin_archive_package', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="archive_package"><input type="hidden" name="return_tab" value="keo_lao_ban"><input type="hidden" name="package_id" value="' . (int) $p->id . '"><button class="button">Lưu Trữ (Ẩn)</button></form>';
                } else {
                    echo '<form method="POST">' . wp_nonce_field('dfh_admin_restore_package', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="restore_package"><input type="hidden" name="return_tab" value="keo_lao_ban"><input type="hidden" name="package_id" value="' . (int) $p->id . '"><button class="button">Khôi Phục</button></form>';
                }
                if ($ordCnt === 0) {
                    echo '<form method="POST" onsubmit="return confirm(\'Xóa vĩnh viễn gói chưa phát sinh đơn hàng này?\');">' . wp_nonce_field('dfh_admin_delete_package', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="delete_package"><input type="hidden" name="return_tab" value="keo_lao_ban"><input type="hidden" name="package_id" value="' . (int) $p->id . '"><button class="button" style="color:#b91c1c;border-color:#dc2626;">Xóa Vĩnh Viễn</button></form>';
                } else {
                    echo '<span style="color:#64748b;font-size:12px;align-self:center;">Đã phát sinh ' . $ordCnt . ' đơn — chỉ cho phép Lưu trữ (không xóa vĩnh viễn).</span>';
                }
                echo '</div></div>';
            }
        } elseif ($tab === 'safe_box') {
            $fullPkg = $wpdb->get_row("SELECT * FROM " . DFH_DB::table('packages') . " WHERE code = 'safebox-full' LIMIT 1");
            if ($fullPkg) {
                $prevUrl = self::admin_img_preview_url($fullPkg->image_url);
                echo '<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin:16px 0;"><h2 style="margin-top:0;">Gói Trọn Bộ Full Safe Box 3×3</h2>';
                echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;align-items:end;">';
                wp_nonce_field('dfh_admin_save_package', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="save_package"><input type="hidden" name="return_tab" value="safe_box"><input type="hidden" name="package_id" value="' . (int) $fullPkg->id . '"><input type="hidden" name="required_escorts" value="0"><input type="hidden" name="min_hours" value="0"><input type="hidden" name="max_hours" value="0">';
                echo '<label>Tên gói Full<br><input type="text" name="name" value="' . esc_attr($fullPkg->name) . '" required style="width:100%;"></label>';
                echo '<label>Giá gói Full (VNĐ)<br><input type="number" name="base_price_vnd" value="' . (int) $fullPkg->base_price_vnd . '" min="0" step="10000" style="width:100%;"></label>';
                echo '<label><input type="checkbox" name="is_active" value="1" ' . checked(1, (int) $fullPkg->is_active, false) . '> Đang bật</label>';
                echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Ảnh gói Full<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="' . esc_url($prevUrl) . '" style="' . ($prevUrl ? '' : 'display:none;') . 'width:56px;height:40px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" value="' . esc_attr((string) $fullPkg->image_url) . '" style="flex:1;"><button type="button" class="button dfh-media-pick">Chọn Ảnh</button></div></label></div>';
                echo '<label style="grid-column:1/-1;">Mô tả<br><textarea name="description" rows="2" style="width:100%;">' . esc_textarea((string) $fullPkg->description) . '</textarea></label>';
                echo '<div><button class="button button-primary">Lưu Gói Full</button></div></form></div>';
            }

            echo '<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin:16px 0;"><h2 style="margin-top:0;">+ Thêm Chương Safe Box 3×3 Mới</h2>';
            echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;align-items:end;">';
            wp_nonce_field('dfh_admin_create_chapter', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="create_chapter">';
            echo '<label>Mã chương * (VD: CH5)<br><input type="text" name="chapter_code" required style="width:100%;text-transform:uppercase;"></label>';
            echo '<label>Tiêu đề chương *<br><input type="text" name="title" required style="width:100%;"></label>';
            echo '<label>Giá chương (VNĐ) *<br><input type="number" name="price_vnd" min="0" step="10000" value="180000" required style="width:100%;"></label>';
            echo '<label>Thứ tự<br><input type="number" name="sort_order" value="5" style="width:100%;"></label>';
            echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Ảnh minh họa chương<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="" style="display:none;width:48px;height:36px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" style="flex:1;"><button type="button" class="button dfh-media-pick">Chọn Ảnh</button></div></label></div>';
            echo '<label style="grid-column:1/-1;">Mô tả chương<br><textarea name="description" rows="2" style="width:100%;"></textarea></label>';
            echo '<label style="grid-column:1/-1;">Danh sách nhiệm vụ (mỗi dòng 1 nhiệm vụ, tự đồng bộ Checklist đơn hàng)<br><textarea name="tasks_text" rows="3" style="width:100%;" placeholder="Nhiệm vụ 1&#10;Nhiệm vụ 2"></textarea></label>';
            echo '<label><input type="checkbox" name="is_active" value="1" checked> Hiển thị chương</label>';
            echo '<div><button class="button button-primary">+ Thêm Chương</button></div></form></div>';

            $chapters = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('safebox_chapters') . ' ORDER BY is_archived ASC, sort_order ASC, id ASC');
            echo '<h2>Danh Sách Các Chương Safe Box 3×3 (' . count($chapters) . ')</h2>';
            foreach ((array) $chapters as $ch) {
                $tasks = json_decode((string) $ch->tasks_json, true);
                $tasksText = is_array($tasks) ? implode("\n", $tasks) : '';
                $prevUrl = self::admin_img_preview_url($ch->image_url);
                echo '<div style="background:#fff;border:1px solid #dcdcde;padding:14px;margin-bottom:12px;">';
                echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;align-items:end;">';
                wp_nonce_field('dfh_admin_save_chapter', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="save_chapter"><input type="hidden" name="chapter_id" value="' . (int) $ch->id . '">';
                echo '<label>Mã chương<br><input type="text" name="chapter_code" value="' . esc_attr($ch->chapter_code) . '" required style="width:100%;"></label>';
                echo '<label>Tiêu đề<br><input type="text" name="title" value="' . esc_attr($ch->title) . '" required style="width:100%;"></label>';
                echo '<label>Giá VNĐ<br><input type="number" name="price_vnd" value="' . (int) $ch->price_vnd . '" min="0" step="10000" style="width:100%;"></label>';
                echo '<label>Thứ tự<br><input type="number" name="sort_order" value="' . (int) $ch->sort_order . '" style="width:100%;"></label>';
                echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Ảnh chương<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="' . esc_url($prevUrl) . '" style="' . ($prevUrl ? '' : 'display:none;') . 'width:56px;height:40px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" value="' . esc_attr((string) $ch->image_url) . '" style="flex:1;"><button type="button" class="button dfh-media-pick">Chọn Ảnh</button></div></label></div>';
                echo '<label style="grid-column:1/-1;">Mô tả<br><textarea name="description" rows="2" style="width:100%;">' . esc_textarea((string) $ch->description) . '</textarea></label>';
                echo '<label style="grid-column:1/-1;">Nhiệm vụ (mỗi dòng 1 nhiệm vụ)<br><textarea name="tasks_text" rows="3" style="width:100%;">' . esc_textarea($tasksText) . '</textarea></label>';
                echo '<label><input type="checkbox" name="is_active" value="1" ' . checked(1, (int) $ch->is_active, false) . '> Đang bật</label>';
                echo '<div><button class="button button-primary">Lưu Chương</button></div></form>';
                echo '<div style="display:flex;gap:8px;margin-top:8px;">';
                if (empty($ch->is_archived)) {
                    echo '<form method="POST">' . wp_nonce_field('dfh_admin_archive_chapter', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="archive_chapter"><input type="hidden" name="chapter_id" value="' . (int) $ch->id . '"><button class="button">Lưu Trữ</button></form>';
                } else {
                    echo '<form method="POST">' . wp_nonce_field('dfh_admin_restore_chapter', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="restore_chapter"><input type="hidden" name="chapter_id" value="' . (int) $ch->id . '"><button class="button">Khôi Phục</button></form>';
                }
                echo '<form method="POST" onsubmit="return confirm(\'Xóa vĩnh viễn chương này (chỉ xóa được khi chưa có nhiệm vụ đơn hàng)?\');">' . wp_nonce_field('dfh_admin_delete_chapter', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="delete_chapter"><input type="hidden" name="chapter_id" value="' . (int) $ch->id . '"><button class="button" style="color:#b91c1c;">Xóa</button></form></div></div>';
            }
        } elseif ($tab === 'nap_game') {
            $topupSvc = $svcBySlug['nap-game'] ?? null;
            $topupSvcId = $topupSvc ? (int) $topupSvc->id : 4;
            $pkgs = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE service_id = %d ORDER BY is_archived ASC, sort_order ASC, id ASC', $topupSvcId));
            echo '<div class="notice notice-warning inline" style="margin:14px 0;"><p><strong>Chế độ thử nghiệm:</strong> Gói Nạp Game chỉ thu thập UID công khai (tuyệt đối không mật khẩu/OTP) và chỉ bật giao dịch thật khi có nhà cung cấp được ủy quyền.</p></div>';

            echo '<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin:14px 0;"><h2 style="margin-top:0;">+ Thêm Gói Nạp Game Mới</h2>';
            echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;align-items:end;">';
            wp_nonce_field('dfh_admin_create_package', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="create_package"><input type="hidden" name="return_tab" value="nap_game"><input type="hidden" name="service_id" value="' . $topupSvcId . '"><input type="hidden" name="pricing_unit" value="package"><input type="hidden" name="required_escorts" value="0"><input type="hidden" name="min_hours" value="0"><input type="hidden" name="max_hours" value="0">';
            echo '<label>Tên gói nạp *<br><input type="text" name="name" required style="width:100%;" placeholder="VD: Gói Nạp 500K Delta Coins"></label>';
            echo '<label>Mã gói<br><input type="text" name="code" style="width:100%;" placeholder="topup-500k"></label>';
            echo '<label>Số Delta Coins *<br><input type="number" name="delta_coins" min="1" value="3280" required style="width:100%;"></label>';
            echo '<label>Giá VNĐ *<br><input type="number" name="base_price_vnd" min="0" step="10000" value="500000" required style="width:100%;"></label>';
            echo '<label>Thứ tự<br><input type="number" name="sort_order" value="10" style="width:100%;"></label>';
            echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Ảnh gói nạp<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="" style="display:none;width:48px;height:36px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" style="flex:1;"><button type="button" class="button dfh-media-pick">Chọn Ảnh</button></div></label></div>';
            echo '<label style="grid-column:1/-1;">Mô tả<br><textarea name="description" rows="2" style="width:100%;"></textarea></label>';
            echo '<label><input type="checkbox" name="is_active" value="1" checked> Đang bật</label>';
            echo '<div><button class="button button-primary">+ Thêm Gói Nạp</button></div></form></div>';

            echo '<h2>Danh Sách Gói Nạp Game (' . count($pkgs) . ')</h2>';
            foreach ((array) $pkgs as $p) {
                $ordCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ordTable} WHERE package_id = %d", (int) $p->id));
                $prevUrl = self::admin_img_preview_url($p->image_url);
                echo '<div style="background:#fff;border:1px solid #dcdcde;padding:14px;margin-bottom:12px;">';
                echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;align-items:end;">';
                wp_nonce_field('dfh_admin_save_package', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="save_package"><input type="hidden" name="return_tab" value="nap_game"><input type="hidden" name="package_id" value="' . (int) $p->id . '"><input type="hidden" name="required_escorts" value="0"><input type="hidden" name="min_hours" value="0"><input type="hidden" name="max_hours" value="0">';
                echo '<div><strong><code>' . esc_html($p->code) . '</code></strong><br><small>Đơn phát sinh: ' . $ordCnt . '</small></div>';
                echo '<label>Tên gói<br><input type="text" name="name" value="' . esc_attr($p->name) . '" required style="width:100%;"></label>';
                echo '<label>Delta Coins<br><input type="number" name="delta_coins" value="' . (int) $p->delta_coins . '" min="0" style="width:100%;"></label>';
                echo '<label>Giá VNĐ<br><input type="number" name="base_price_vnd" value="' . (int) $p->base_price_vnd . '" min="0" step="10000" style="width:100%;"></label>';
                echo '<label>Thứ tự<br><input type="number" name="sort_order" value="' . (int) $p->sort_order . '" style="width:100%;"></label>';
                echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Ảnh gói nạp<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="' . esc_url($prevUrl) . '" style="' . ($prevUrl ? '' : 'display:none;') . 'width:56px;height:40px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" value="' . esc_attr((string) $p->image_url) . '" style="flex:1;"><button type="button" class="button dfh-media-pick">Chọn Ảnh</button></div></label></div>';
                echo '<label style="grid-column:1/-1;">Mô tả<br><textarea name="description" rows="2" style="width:100%;">' . esc_textarea((string) $p->description) . '</textarea></label>';
                echo '<label><input type="checkbox" name="is_active" value="1" ' . checked(1, (int) $p->is_active, false) . '> Đang bật</label>';
                echo '<div><button class="button button-primary">Lưu Gói Nạp</button></div></form>';
                echo '<div style="display:flex;gap:8px;margin-top:8px;">';
                if (empty($p->is_archived)) {
                    echo '<form method="POST">' . wp_nonce_field('dfh_admin_archive_package', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="archive_package"><input type="hidden" name="return_tab" value="nap_game"><input type="hidden" name="package_id" value="' . (int) $p->id . '"><button class="button">Ẩn / Lưu Trữ</button></form>';
                } else {
                    echo '<form method="POST">' . wp_nonce_field('dfh_admin_restore_package', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="restore_package"><input type="hidden" name="return_tab" value="nap_game"><input type="hidden" name="package_id" value="' . (int) $p->id . '"><button class="button">Khôi Phục</button></form>';
                }
                if ($ordCnt === 0) {
                    echo '<form method="POST" onsubmit="return confirm(\'Xóa vĩnh viễn gói Nạp Game này?\');">' . wp_nonce_field('dfh_admin_delete_package', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="delete_package"><input type="hidden" name="return_tab" value="nap_game"><input type="hidden" name="package_id" value="' . (int) $p->id . '"><button class="button" style="color:#b91c1c;">Xóa Vĩnh Viễn</button></form>';
                }
                echo '</div></div>';
            }
        } else {
            echo '<h2 style="margin-top:16px;">Danh Mục Dịch Vụ Chính</h2><table class="widefat striped"><thead><tr><th>ID</th><th>Slug</th><th>Tên dịch vụ</th><th>Mô tả ngắn</th><th>Thứ tự</th><th>Hiển thị</th><th>Lưu</th></tr></thead><tbody>';
            foreach ((array) $services as $s) {
                echo '<tr><form method="POST">';
                wp_nonce_field('dfh_admin_save_service', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="save_service"><input type="hidden" name="service_id" value="' . (int) $s->id . '">';
                echo '<td>' . (int) $s->id . '</td><td><code>' . esc_html($s->slug) . '</code></td><td><input type="text" name="name" value="' . esc_attr($s->name) . '"></td><td><input type="text" name="short_description" value="' . esc_attr((string) $s->short_description) . '" style="width:100%;"></td><td><input type="number" name="sort_order" value="' . (int) $s->sort_order . '" style="width:70px;"></td><td><input type="checkbox" name="is_active" value="1" ' . checked(1, (int) $s->is_active, false) . '></td><td><button class="button button-small button-primary">Lưu</button></td></form></tr>';
            }
            echo '</tbody></table>';

            $coupons = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('coupons') . ' ORDER BY id DESC');
            echo '<h2 style="margin-top:24px;">Quản Lý Mã Giảm Giá</h2>';
            echo '<form method="POST" style="background:#fff;padding:12px;border:1px solid #dcdcde;margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
            wp_nonce_field('dfh_admin_create_coupon', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="create_coupon">';
            echo '<input type="text" name="code" placeholder="Mã (VD: VIP20)" required style="width:120px;text-transform:uppercase;">';
            echo '<select name="discount_type"><option value="percent">Phần trăm (%)</option><option value="fixed">Số tiền cố định (VNĐ)</option></select>';
            echo '<input type="number" name="discount_value" value="10" min="1" style="width:90px;" title="Giá trị giảm">';
            echo '<input type="number" name="min_order_vnd" value="100000" min="0" style="width:120px;" title="Đơn tối thiểu VNĐ">';
            echo '<input type="number" name="max_uses" value="100" min="1" style="width:80px;" title="Lượt tối đa">';
            echo '<input type="date" name="expires_at" title="Hạn sử dụng">';
            echo '<button class="button button-primary">+ Tạo Mã Giảm Giá</button></form>';

            echo '<table class="widefat striped"><thead><tr><th>Mã Giảm Giá</th><th>Loại &amp; Giá Trị</th><th>Đơn Tối Thiểu</th><th>Đã Dùng / Tối Đa</th><th>Trạng Thái</th><th>Thao Tác</th></tr></thead><tbody>';
            foreach ((array) $coupons as $c) {
                $valTxt = $c->discount_type === 'percent' ? ((int) $c->discount_value . '%') : DFH_DB::vnd((int) $c->discount_value);
                echo '<tr><td><code><strong>' . esc_html($c->code) . '</strong></code></td><td>' . esc_html($valTxt) . '</td><td>' . esc_html(DFH_DB::vnd((int) $c->min_order_vnd)) . '</td><td>' . (int) $c->used_count . ' / ' . (int) $c->max_uses . '</td><td>' . ($c->is_active ? 'Đang bật' : 'Đã tắt') . '</td><td><form method="POST">';
                wp_nonce_field('dfh_admin_toggle_coupon', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="toggle_coupon"><input type="hidden" name="coupon_id" value="' . (int) $c->id . '"><button class="button button-small">' . ($c->is_active ? 'Tắt' : 'Bật') . '</button></form></td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }

    /**
     * Trang WP Admin → Delta Force Hub → Quản lý vật phẩm (Mua Đồ).
     */
    public static function page_items(): void
    {
        DFH_Payment_Service::expire_overdue_orders();
        global $wpdb;
        $itemTable = DFH_DB::table('items');
        $riTable = DFH_DB::table('red_items');
        $filter = sanitize_key((string) ($_GET['item_filter'] ?? 'all'));
        $allItems = (array) $wpdb->get_results("SELECT * FROM {$itemTable} ORDER BY is_archived ASC, sort_order ASC, id DESC");

        $inStockCnt = 0;
        $outStockCnt = 0;
        $archivedCnt = 0;
        $filtered = [];
        foreach ($allItems as $it) {
            $avail = DFH_Catalog::available_stock($it);
            if (! empty($it->is_archived)) {
                $archivedCnt++;
            } elseif ($avail > 0) {
                $inStockCnt++;
            } else {
                $outStockCnt++;
            }
            if ($filter === 'in_stock' && ($avail <= 0 || ! empty($it->is_archived))) {
                continue;
            }
            if ($filter === 'out_of_stock' && ($avail > 0 || ! empty($it->is_archived))) {
                continue;
            }
            if ($filter === 'archived' && empty($it->is_archived)) {
                continue;
            }
            $filtered[] = $it;
        }

        echo '<div class="wrap"><h1>Quản Lý Vật Phẩm · Mua Đồ (Đồng Bộ Tồn Kho Thực Tế)</h1>';
        self::render_notice();
        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin:12px 0;">';
        foreach ([
            ['Tổng Vật Phẩm', count($allItems), '#334155'],
            ['Đang Còn Hàng', $inStockCnt, '#15803d'],
            ['Hết Hàng / Tạm Ẩn', $outStockCnt, '#d97706'],
            ['Đã Lưu Trữ', $archivedCnt, '#dc2626'],
        ] as $card) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid ' . esc_attr($card[2]) . ';padding:12px;"><div style="font-size:11px;color:#646970;text-transform:uppercase;">' . esc_html($card[0]) . '</div><div style="font-size:20px;font-weight:700;">' . (int) $card[1] . '</div></div>';
        }
        echo '</div>';

        echo '<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin:14px 0;"><h2 style="margin-top:0;">+ Thêm Vật Phẩm Mới</h2>';
        echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;align-items:end;">';
        wp_nonce_field('dfh_admin_create_item', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="create_item">';
        echo '<label>Tên vật phẩm *<br><input type="text" name="name" required style="width:100%;" placeholder="VD: Tim Châu Phi"></label>';
        echo '<label>Mã vật phẩm<br><input type="text" name="code" style="width:100%;text-transform:uppercase;" placeholder="ITEM-HOA-01"></label>';
        echo '<label>Độ hiếm<br><select name="rarity" style="width:100%;">';
        foreach (DFH_Catalog::rarities() as $rk => $rm) {
            echo '<option value="' . esc_attr($rk) . '">' . esc_html($rm['label']) . '</option>';
        }
        echo '</select></label>';
        echo '<label>Giá bán (VNĐ) *<br><input type="number" name="price_vnd" min="0" step="10000" value="150000" required style="width:100%;"></label>';
        echo '<label>Số lượng tồn kho *<br><input type="number" name="stock_qty" min="0" value="10" required style="width:100%;"></label>';
        echo '<label>Thứ tự hiển thị<br><input type="number" name="sort_order" value="10" style="width:100%;"></label>';
        echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Hình ảnh vật phẩm<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="" style="display:none;width:48px;height:36px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" style="flex:1;" placeholder="URL ảnh hoặc chọn từ Thư viện Media"><button type="button" class="button dfh-media-pick">Chọn Ảnh Media</button><button type="button" class="button dfh-media-clear">Xóa</button></div></label></div>';
        echo '<label style="grid-column:1/-1;">Mô tả chi tiết<br><textarea name="description" rows="2" style="width:100%;" placeholder="Mô tả vật phẩm, cách bàn giao trong trận..."></textarea></label>';
        echo '<label><input type="checkbox" name="is_active" value="1" checked> Bật hiển thị trên trang Mua Đồ</label>';
        echo '<div><button class="button button-primary">+ Thêm Vật Phẩm</button></div></form></div>';

        $baseUrl = admin_url('admin.php?page=dfh-items');
        echo '<p class="subsubsub" style="float:none;margin-bottom:12px;">';
        foreach (['all' => 'Tất cả (' . count($allItems) . ')', 'in_stock' => 'Còn hàng (' . $inStockCnt . ')', 'out_of_stock' => 'Hết hàng (' . $outStockCnt . ')', 'archived' => 'Đã lưu trữ (' . $archivedCnt . ')'] as $fk => $fl) {
            echo '<a href="' . esc_url(add_query_arg('item_filter', $fk, $baseUrl)) . '" class="' . ($filter === $fk ? 'current' : '') . '" style="margin-right:12px;">' . esc_html($fl) . '</a>';
        }
        echo '</p>';

        foreach ($filtered as $it) {
            $avail = DFH_Catalog::available_stock($it);
            $usedCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$riTable} WHERE item_id = %d", (int) $it->id));
            $prevUrl = self::admin_img_preview_url($it->image_url);
            echo '<div style="background:#fff;border:1px solid #dcdcde;padding:14px;margin-bottom:12px;' . (! empty($it->is_archived) ? 'opacity:0.7;' : '') . '">';
            echo '<form method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;align-items:end;">';
            wp_nonce_field('dfh_admin_save_item', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="save_item"><input type="hidden" name="item_id" value="' . (int) $it->id . '">';
            echo '<div><strong><code>' . esc_html($it->code) . '</code></strong><br><small>Khả dụng: <strong style="color:' . ($avail > 0 ? '#15803d' : '#dc2626') . ';">' . $avail . '</strong> (Đang giữ: ' . (int) $it->reserved_qty . ' · Đơn: ' . $usedCnt . ')</small></div>';
            echo '<label>Tên vật phẩm<br><input type="text" name="name" value="' . esc_attr($it->name) . '" required style="width:100%;"></label>';
            echo '<label>Độ hiếm<br><select name="rarity" style="width:100%;">';
            foreach (DFH_Catalog::rarities() as $rk => $rm) {
                echo '<option value="' . esc_attr($rk) . '" ' . selected($it->rarity, $rk, false) . '>' . esc_html($rm['label']) . '</option>';
            }
            echo '</select></label>';
            echo '<label>Giá VNĐ<br><input type="number" name="price_vnd" value="' . (int) $it->price_vnd . '" min="0" step="10000" style="width:100%;"></label>';
            echo '<label>Tồn kho tổng<br><input type="number" name="stock_qty" value="' . (int) $it->stock_qty . '" min="0" style="width:100%;"></label>';
            echo '<label>Thứ tự<br><input type="number" name="sort_order" value="' . (int) $it->sort_order . '" style="width:100%;"></label>';
            echo '<div class="dfh-media-field" style="grid-column:1/-1;"><label>Hình ảnh<br><div style="display:flex;gap:8px;align-items:center;"><img class="dfh-media-preview" src="' . esc_url($prevUrl) . '" style="' . ($prevUrl ? '' : 'display:none;') . 'width:56px;height:40px;object-fit:cover;border:1px solid #ccc;"><input type="text" name="image_url" class="dfh-media-url" value="' . esc_attr((string) $it->image_url) . '" style="flex:1;"><button type="button" class="button dfh-media-pick">Chọn Ảnh</button><button type="button" class="button dfh-media-clear">Xóa</button></div></label></div>';
            echo '<label style="grid-column:1/-1;">Mô tả<br><textarea name="description" rows="2" style="width:100%;">' . esc_textarea((string) $it->description) . '</textarea></label>';
            echo '<label><input type="checkbox" name="is_active" value="1" ' . checked(1, (int) $it->is_active, false) . '> Đang bật</label>';
            echo '<label><input type="checkbox" name="is_out_of_stock" value="1" ' . checked(1, (int) $it->is_out_of_stock, false) . '> Đánh dấu hết hàng</label>';
            echo '<div><button class="button button-primary">Lưu Vật Phẩm</button></div></form>';

            echo '<div style="display:flex;gap:8px;margin-top:10px;padding-top:8px;border-top:1px solid #eee;">';
            echo '<form method="POST">' . wp_nonce_field('dfh_admin_toggle_item_stock', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="toggle_item_stock"><input type="hidden" name="item_id" value="' . (int) $it->id . '"><button class="button">' . ((int) $it->is_out_of_stock === 1 ? 'Mở Bán Lại' : 'Đánh Dấu Hết Hàng') . '</button></form>';
            if (empty($it->is_archived)) {
                echo '<form method="POST">' . wp_nonce_field('dfh_admin_archive_item', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="archive_item"><input type="hidden" name="item_id" value="' . (int) $it->id . '"><button class="button">Lưu Trữ</button></form>';
            } else {
                echo '<form method="POST">' . wp_nonce_field('dfh_admin_restore_item', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="restore_item"><input type="hidden" name="item_id" value="' . (int) $it->id . '"><button class="button">Khôi Phục</button></form>';
            }
            if ($usedCnt === 0) {
                echo '<form method="POST" onsubmit="return confirm(\'Xóa vĩnh viễn vật phẩm chưa có đơn hàng này?\');">' . wp_nonce_field('dfh_admin_delete_item', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="delete_item"><input type="hidden" name="item_id" value="' . (int) $it->id . '"><button class="button" style="color:#b91c1c;border-color:#dc2626;">Xóa Vĩnh Viễn</button></form>';
            } else {
                echo '<span style="color:#64748b;font-size:12px;align-self:center;">Đã có ' . $usedCnt . ' đơn — chỉ cho phép Lưu trữ.</span>';
            }
            echo '</div></div>';
        }
        echo '</div>';
    }

    public static function page_orders(): void
    {
        global $wpdb;
        $ordTable = DFH_DB::table('orders');
        $svcTable = DFH_DB::table('services');
        $pkgTable = DFH_DB::table('packages');
        $orders = $wpdb->get_results(
            "SELECT o.*, s.service_type, s.name AS service_name, p.name AS package_name
             FROM {$ordTable} o
             LEFT JOIN {$svcTable} s ON s.id = o.service_id
             LEFT JOIN {$pkgTable} p ON p.id = o.package_id
             ORDER BY o.id DESC LIMIT 50"
        );
        $exportUrl = wp_nonce_url(admin_url('admin.php?page=dfh-orders&dfh_export_csv=orders'), 'dfh_export_csv');
        echo '<div class="wrap"><h1 style="display:flex;justify-content:space-between;align-items:center;"><span>Quản Lý Đơn Hàng &amp; Xử Lý Ngoại Lệ</span><a href="' . esc_url($exportUrl) . '" class="button button-secondary">⬇ Xuất CSV Đơn Hàng</a></h1>';
        self::render_notice();
        echo '<table class="widefat striped"><thead><tr><th>Mã Đơn / Dịch Vụ</th><th>UID Game</th><th>Tổng Tiền</th><th>Thanh Toán</th><th>Trạng Thái Đơn</th><th>Tiến Độ</th><th>Xử Lý Ngoại Lệ</th></tr></thead><tbody>';
        foreach ($orders as $o) {
            $isHourly = ((string) ($o->service_type ?? '') === 'hourly_escort');
            $svcLabel = (string) ($o->package_name ?: ($o->service_name ?: 'Dịch vụ'));
            $slotInfo = (! empty($o->work_date) && $o->start_minute !== null && $o->end_minute !== null)
                ? ('<br><small style="color:#646970;">' . esc_html($o->work_date . ' ' . DFH_Calendar::format_minute((int) $o->start_minute) . '–' . DFH_Calendar::format_minute((int) $o->end_minute)) . '</small>')
                : '';
            echo '<tr><td><strong>#' . esc_html($o->order_code) . '</strong><br><small>' . esc_html($svcLabel) . '</small>' . $slotInfo . '</td><td>' . esc_html($o->customer_game_uid) . '</td><td>' . esc_html(DFH_DB::vnd((int) $o->total_vnd)) . '</td><td>' . DFH_Payment_State::admin_badge_html((string) $o->payment_status) . '</td><td>' . DFH_Engine::status_badge_admin_html((string) $o->service_status) . '</td><td>' . ($isHourly ? '<span style="color:#646970;">—</span>' : ((int) $o->progress_percent . '%')) . '</td><td>';
            echo '<form method="POST" style="display:flex;gap:4px;flex-wrap:wrap;">';
            wp_nonce_field('dfh_admin_order_exception', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="order_exception"><input type="hidden" name="order_id" value="' . (int) $o->id . '">';
            echo '<select name="transition"><option value="admin_force_complete">Duyệt Hoàn Thành (Paid)</option><option value="resume">Khôi Phục Thực Hiện</option><option value="admin_cancel">Hủy Ngoại Lệ</option></select>';
            echo '<input type="text" name="reason" placeholder="Lý do..." required style="width:140px;"><button class="button button-small">Thực Thi</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function page_customers(): void
    {
        $users = get_users(['role' => 'dfh_customer', 'number' => 100]);
        echo '<div class="wrap"><h1>Quản Lý Khách Hàng (' . count($users) . ')</h1><table class="widefat striped"><thead><tr><th>ID</th><th>Username</th><th>Họ tên</th><th>Email</th><th>Ngày đăng ký</th></tr></thead><tbody>';
        foreach ($users as $u) {
            echo '<tr><td>' . (int) $u->ID . '</td><td>' . esc_html($u->user_login) . '</td><td>' . esc_html($u->display_name) . '</td><td>' . esc_html($u->user_email) . '</td><td>' . esc_html($u->user_registered) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function page_escorts(): void
    {
        global $wpdb;
        $profTable = DFH_DB::table('escort_profiles');
        $filter = sanitize_key((string) ($_GET['escort_status'] ?? 'all'));
        $tierFilter = sanitize_key((string) ($_GET['f_tier'] ?? 'all'));
        $searchQ = trim(sanitize_text_field(wp_unslash((string) ($_GET['q'] ?? ''))));
        $baseUrl = admin_url('admin.php?page=dfh-escorts');

        $allEscorts = $wpdb->get_results("SELECT p.*, u.user_login, u.display_name, u.user_email FROM {$profTable} p LEFT JOIN {$wpdb->users} u ON u.ID = p.user_id ORDER BY p.id DESC");
        $counts = ['all' => 0, 'active' => 0, 'suspended' => 0, 'revoked' => 0];
        $escorts = [];
        foreach ((array) $allEscorts as $e) {
            $st = (string) ($e->status ?: 'active');
            $normTier = DFH_Escorts::normalize_tier((string) $e->tier);
            $counts['all']++;
            if (isset($counts[$st])) {
                $counts[$st]++;
            }
            if ($filter !== 'all' && $filter !== $st) {
                continue;
            }
            if ($tierFilter !== 'all' && $tierFilter !== $normTier) {
                continue;
            }
            if ($searchQ !== '') {
                $hay = strtolower((string) $e->callsign . ' ' . (string) $e->user_login . ' ' . (string) $e->display_name . ' ' . (string) $e->user_email);
                if (! str_contains($hay, strtolower($searchQ))) {
                    continue;
                }
            }
            $escorts[] = $e;
        }
        $allUsers = get_users(['number' => 200]);

        echo '<div class="wrap"><h1>Quản Lý Đội Ngũ Hộ Tống · TIER-S/A/B &amp; Tự Động Nhận Đơn</h1>';
        self::render_notice();

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin:12px 0;">';
        foreach ([
            ['Tổng Hồ Sơ', $counts['all'], '#334155'],
            ['Đang Hoạt Động', $counts['active'], '#15803d'],
            ['Tạm Đình Chỉ', $counts['suspended'], '#d97706'],
            ['Đã Hủy (Soft Delete)', $counts['revoked'], '#dc2626'],
        ] as $card) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid ' . esc_attr($card[2]) . ';padding:12px;"><div style="font-size:11px;color:#646970;text-transform:uppercase;">' . esc_html($card[0]) . '</div><div style="font-size:20px;font-weight:700;margin-top:4px;">' . (int) $card[1] . '</div></div>';
        }
        echo '</div>';

        echo '<form method="POST" style="background:#fff;padding:12px;border:1px solid #dcdcde;margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        wp_nonce_field('dfh_admin_create_escort_profile', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="create_escort_profile"><strong>Phê Duyệt / Cấp Hồ Sơ Hộ Tống:</strong> ';
        echo '<select name="user_id">';
        foreach ($allUsers as $u) {
            echo '<option value="' . (int) $u->ID . '">' . esc_html($u->user_login . ' (' . $u->display_name . ')') . '</option>';
        }
        echo '</select><input type="text" name="callsign" placeholder="Callsign (VD: VANGUARD-GHOST)" required><select name="tier"><option value="tier_s">TIER-S · Hộ tống cao cấp</option><option value="tier_a" selected>TIER-A · Hộ tống chuyên nghiệp</option><option value="tier_b">TIER-B · Hộ tống tiêu chuẩn</option></select><input type="number" name="vip_hourly_fee_vnd" value="50000" min="0" step="10000" style="width:110px;" title="Phụ phí VIP VNĐ/giờ"><button class="button button-primary">Phê Duyệt Hộ Tống</button></form>';

        // Bộ lọc Tìm kiếm & Lọc theo TIER-S / TIER-A / TIER-B
        echo '<form method="GET" style="background:#fff;padding:10px 12px;border:1px solid #dcdcde;margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        echo '<input type="hidden" name="page" value="dfh-escorts"><input type="hidden" name="escort_status" value="' . esc_attr($filter) . '">';
        echo '<input type="text" name="q" value="' . esc_attr($searchQ) . '" placeholder="Tìm Callsign / Username / Email..." style="min-width:220px;">';
        echo '<select name="f_tier"><option value="all" ' . selected($tierFilter, 'all', false) . '>-- Tất cả TIER --</option><option value="tier_s" ' . selected($tierFilter, 'tier_s', false) . '>TIER-S (Vàng kim · Cao cấp)</option><option value="tier_a" ' . selected($tierFilter, 'tier_a', false) . '>TIER-A (Tím · Chuyên nghiệp)</option><option value="tier_b" ' . selected($tierFilter, 'tier_b', false) . '>TIER-B (Xanh dương · Tiêu chuẩn)</option></select>';
        echo '<button class="button">Lọc / Tìm kiếm</button> <a href="' . esc_url($baseUrl) . '" class="button">Đặt lại</a>';
        echo '<span style="margin-left:auto;font-size:12px;color:#50575e;">Tự động nhận đơn toàn hệ thống: <strong style="color:' . (DFH_Escorts::is_global_auto_accept_enabled() ? '#15803d' : '#dc2626') . ';">' . (DFH_Escorts::is_global_auto_accept_enabled() ? 'ĐANG BẬT' : 'ĐANG TẮT') . '</strong> (<a href="' . esc_url(admin_url('admin.php?page=dfh-settings')) . '">Cấu hình</a>)</span>';
        echo '</form>';

        echo '<h2 class="nav-tab-wrapper" style="margin-bottom:12px;">';
        foreach (['all' => 'Tất cả (' . $counts['all'] . ')', 'active' => 'Đang hoạt động (' . $counts['active'] . ')', 'suspended' => 'Tạm đình chỉ (' . $counts['suspended'] . ')', 'revoked' => 'Đã hủy (' . $counts['revoked'] . ')'] as $k => $lbl) {
            $cls = $filter === $k ? 'nav-tab nav-tab-active' : 'nav-tab';
            echo '<a href="' . esc_url(add_query_arg(['escort_status' => $k, 'f_tier' => $tierFilter, 'q' => $searchQ], $baseUrl)) . '" class="' . esc_attr($cls) . '">' . esc_html($lbl) . '</a>';
        }
        echo '</h2>';

        echo '<table class="widefat striped"><thead><tr><th>Biệt Danh / Tài Khoản</th><th>Cấp Độ TIER &amp; Phụ Phí</th><th>Đánh Giá &amp; Đơn Hàng</th><th>Ví Khả Dụng / Chờ</th><th>Trạng Thái &amp; Nhận Đơn</th><th style="min-width:340px;">Thao Tác</th></tr></thead><tbody>';
        foreach ($escorts as $e) {
            $pid = (int) $e->id;
            $st = (string) ($e->status ?: 'active');
            $normTier = DFH_Escorts::normalize_tier((string) $e->tier);
            $autoOn = (int) ($e->auto_accept ?? 1) === 1;
            $tierSurcharge = DFH_Escorts::tier_surcharge_vnd($normTier);
            $sum = DFH_Escorts::related_data_summary((int) $e->user_id);
            $userLabel = $e->user_login ? ($e->user_login . ' · ' . $e->display_name) : ('User #' . (int) $e->user_id);

            echo '<tr>';
            echo '<td><strong>' . esc_html($e->callsign) . '</strong><br><small style="color:#646970;">' . esc_html($userLabel) . '</small></td>';
            echo '<td>' . DFH_Escorts::tier_badge_admin($normTier) . ' <small style="color:#646970;">' . esc_html(DFH_Escorts::tiers()[$normTier]['desc']) . '</small><br><small>VIP: +' . esc_html(DFH_DB::vnd((int) $e->vip_hourly_fee_vnd)) . '/h' . ($tierSurcharge > 0 ? ' · Phụ phí TIER: +' . esc_html(DFH_DB::vnd($tierSurcharge)) . '/h' : '') . '</small></td>';
            echo '<td>★ ' . esc_html((string) $e->rating_avg) . ' (' . (int) $e->rating_count . ')<br><small>Tổng đơn: ' . $sum['total_orders'] . ($sum['active_orders'] > 0 ? ' · <strong style="color:#b45309;">Đang thực hiện: ' . $sum['active_orders'] . '</strong>' : '') . '</small></td>';
            echo '<td>Khả dụng: <strong>' . esc_html(DFH_DB::vnd((int) $e->wallet_balance_vnd)) . '</strong><br><small>Chờ duyệt: ' . esc_html(DFH_DB::vnd((int) $e->wallet_pending_vnd)) . '</small></td>';
            echo '<td>' . DFH_Escorts::status_badge_admin($st) . '<br><small>Nhận đơn: <strong>' . ((int) $e->is_accepting_orders === 1 ? 'Bật' : 'Tắt') . '</strong> · Tự động nhận: <strong style="color:' . ($autoOn ? '#15803d' : '#64748b') . ';">' . ($autoOn ? 'BẬT' : 'TẮT') . '</strong></small>';
            if (! empty($e->status_reason)) {
                echo '<br><small style="color:#991b1b;">Lý do: ' . esc_html((string) $e->status_reason) . '</small>';
            }
            echo '</td>';

            // CỘT THAO TÁC
            echo '<td><div style="display:flex;gap:5px;flex-wrap:wrap;align-items:center;">';
            echo '<button type="button" class="button button-small dfh-esc-edit-btn" data-id="' . $pid . '" data-callsign="' . esc_attr($e->callsign) . '" data-tier="' . esc_attr($normTier) . '" data-vip="' . (int) $e->vip_hourly_fee_vnd . '" data-accept="' . (int) $e->is_accepting_orders . '" data-auto="' . ($autoOn ? '1' : '0') . '" data-status="' . esc_attr($st) . '">Sửa</button>';

            if ($normTier !== DFH_Escorts::TIER_S) {
                echo '<form method="POST" style="display:inline;">' . wp_nonce_field('dfh_admin_adjust_escort_tier', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="adjust_escort_tier"><input type="hidden" name="profile_id" value="' . $pid . '"><input type="hidden" name="direction" value="up"><button type="submit" class="button button-small" title="Nâng cấp TIER">▲ Nâng TIER</button></form>';
            }
            if ($normTier !== DFH_Escorts::TIER_B) {
                echo '<form method="POST" style="display:inline;">' . wp_nonce_field('dfh_admin_adjust_escort_tier', '_dfh_admin_nonce', true, false) . '<input type="hidden" name="dfh_admin_action" value="adjust_escort_tier"><input type="hidden" name="profile_id" value="' . $pid . '"><input type="hidden" name="direction" value="down"><button type="submit" class="button button-small" title="Hạ cấp TIER">▼ Hạ TIER</button></form>';
            }

            if ($st === DFH_Escorts::STATUS_ACTIVE) {
                echo '<form method="POST" style="display:inline;">';
                wp_nonce_field('dfh_admin_toggle_escort_auto_accept', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="toggle_escort_auto_accept"><input type="hidden" name="escort_user_id" value="' . (int) $e->user_id . '">';
                echo '<button type="submit" class="button button-small">' . ($autoOn ? 'Tắt Auto' : 'Bật Auto') . '</button></form>';

                echo '<form method="POST" style="display:inline;">';
                wp_nonce_field('dfh_admin_toggle_escort_accepting', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="toggle_escort_accepting"><input type="hidden" name="profile_id" value="' . $pid . '">';
                echo '<button type="submit" class="button button-small">' . ((int) $e->is_accepting_orders === 1 ? 'Tắt nhận đơn' : 'Bật nhận đơn') . '</button></form>';

                echo '<button type="button" class="button button-small dfh-esc-suspend-btn" style="color:#b45309;border-color:#d97706;" data-id="' . $pid . '" data-callsign="' . esc_attr($e->callsign) . '">Tạm đình chỉ</button>';
            }

            if ($st !== DFH_Escorts::STATUS_REVOKED) {
                echo '<button type="button" class="button button-small dfh-esc-revoke-btn" style="color:#b91c1c;border-color:#dc2626;" data-id="' . $pid . '" data-callsign="' . esc_attr($e->callsign) . '" data-user="' . esc_attr($userLabel) . '" data-active-orders="' . (int) $sum['active_orders'] . '" data-paid-orders="' . (int) $sum['paid_orders'] . '">Hủy hồ sơ</button>';
            } else {
                echo '<form method="POST" style="display:inline;">';
                wp_nonce_field('dfh_admin_restore_escort_profile', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="restore_escort_profile"><input type="hidden" name="profile_id" value="' . $pid . '"><input type="hidden" name="reason" value="Khôi phục hồ sơ đã hủy">';
                echo '<button type="submit" class="button button-small button-primary">Khôi phục</button></form>';
            }

            if ($st === DFH_Escorts::STATUS_SUSPENDED) {
                echo '<form method="POST" style="display:inline;">';
                wp_nonce_field('dfh_admin_restore_escort_profile', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="restore_escort_profile"><input type="hidden" name="profile_id" value="' . $pid . '"><input type="hidden" name="reason" value="Gỡ tạm đình chỉ">';
                echo '<button type="submit" class="button button-small button-primary">Mở lại</button></form>';
            }

            if ($sum['can_hard_delete']) {
                echo '<form method="POST" style="display:inline;" onsubmit="return confirm(\'Xác nhận XÓA VĨNH VIỄN hồ sơ ' . esc_js($e->callsign) . '? (Tài khoản WordPress vẫn giữ nguyên)\');">';
                wp_nonce_field('dfh_admin_hard_delete_escort_profile', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="hard_delete_escort_profile"><input type="hidden" name="profile_id" value="' . $pid . '">';
                echo '<button type="submit" class="button button-small" style="background:#991b1b;color:#fff;border-color:#7f1d1d;">Xóa vĩnh viễn</button></form>';
            } else {
                echo '<button type="button" class="button button-small" disabled title="Không thể xóa vĩnh viễn vì còn dữ liệu lưu giữ: ' . esc_attr(implode(', ', $sum['blocking_reasons'])) . '. Hãy dùng Hủy hồ sơ (Soft Delete).">Xóa vĩnh viễn</button>';
            }
            echo '</div></td></tr>';
        }
        if (empty($escorts)) {
            echo '<tr><td colspan="6">Không có hồ sơ Hộ tống nào trong bộ lọc này.</td></tr>';
        }
        echo '</tbody></table>';

        // MODAL 1: CHỈNH SỬA HỒ SƠ HỘ TỐNG
        echo '<div id="dfh-esc-edit-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100000;align-items:center;justify-content:center;">';
        echo '<div style="background:#fff;padding:20px;max-width:460px;width:92%;border:1px solid #dcdcde;box-shadow:0 10px 30px rgba(0,0,0,.25);">';
        echo '<h2 style="margin-top:0;">Chỉnh Sửa Hồ Sơ Hộ Tống</h2><form method="POST">';
        wp_nonce_field('dfh_admin_update_escort_profile', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="update_escort_profile"><input type="hidden" name="profile_id" id="dfh_edit_pid">';
        echo '<p><label><strong>Callsign</strong><br><input type="text" name="callsign" id="dfh_edit_callsign" required style="width:100%;"></label></p>';
        echo '<p><label><strong>Cấp độ (TIER)</strong><br><select name="tier" id="dfh_edit_tier" style="width:100%;"><option value="tier_s">TIER-S · Hộ tống cao cấp (Vàng kim)</option><option value="tier_a">TIER-A · Hộ tống chuyên nghiệp (Tím)</option><option value="tier_b">TIER-B · Hộ tống tiêu chuẩn (Xanh dương)</option></select></label></p>';
        echo '<p><label><strong>Phụ phí VIP (VNĐ/giờ)</strong><br><input type="number" name="vip_hourly_fee_vnd" id="dfh_edit_vip" min="0" step="10000" required style="width:100%;"></label></p>';
        echo '<p><label><input type="checkbox" name="is_accepting_orders" id="dfh_edit_accept" value="1"> Cho phép nhận đơn mới</label></p>';
        echo '<p><label><input type="checkbox" name="auto_accept" id="dfh_edit_auto" value="1"> Bật tự động nhận đơn</label></p>';
        echo '<p style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="button dfh-modal-close">Đóng</button><button type="submit" class="button button-primary">Lưu Thay Đổi</button></p>';
        echo '</form></div></div>';

        // MODAL 2: TẠM ĐÌNH CHỈ HỘ TỐNG
        echo '<div id="dfh-esc-suspend-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100000;align-items:center;justify-content:center;">';
        echo '<div style="background:#fff;padding:20px;max-width:460px;width:92%;border:1px solid #d97706;box-shadow:0 10px 30px rgba(0,0,0,.25);">';
        echo '<h2 style="margin-top:0;color:#b45309;">Tạm Đình Chỉ Hồ Sơ <span id="dfh_susp_cs"></span></h2><form method="POST">';
        wp_nonce_field('dfh_admin_suspend_escort_profile', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="suspend_escort_profile"><input type="hidden" name="profile_id" id="dfh_susp_pid">';
        echo '<p>Hồ sơ sẽ tạm dừng nhận đơn mới và ẩn khỏi trang đặt dịch vụ; đơn hiện có và số dư ví vẫn được giữ nguyên.</p>';
        echo '<p><label><strong>Lý do tạm đình chỉ *</strong><br><textarea name="reason" rows="3" required style="width:100%;" placeholder="Nhập lý do tạm đình chỉ..."></textarea></label></p>';
        echo '<p style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="button dfh-modal-close">Hủy bỏ</button><button type="submit" class="button button-primary" style="background:#d97706;border-color:#b45309;">Xác Nhận Tạm Đình Chỉ</button></p>';
        echo '</form></div></div>';

        // MODAL 3: XÁC NHẬN HỦY PHÊ DUYỆT HỒ SƠ HỘ TỐNG (SOFT DELETE)
        echo '<div id="dfh-esc-revoke-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:100000;align-items:center;justify-content:center;">';
        echo '<div style="background:#fff;padding:22px;max-width:540px;width:94%;border:2px solid #dc2626;box-shadow:0 12px 35px rgba(0,0,0,.3);">';
        echo '<h2 style="margin-top:0;color:#b91c1c;">⚠ Xác Nhận Hủy Hồ Sơ Hộ Tống: <span id="dfh_rev_cs"></span></h2>';
        echo '<p style="margin:0 0 8px;color:#50575e;">Tài khoản WordPress: <strong id="dfh_rev_user"></strong></p>';
        echo '<div id="dfh_rev_active_warn" style="display:none;background:#fef3c7;border-left:4px solid #d97706;padding:10px;margin:10px 0;font-size:13px;"></div>';
        echo '<ul style="margin:8px 0 12px 18px;list-style:disc;font-size:12px;color:#334155;">';
        echo '<li>Ưu tiên <strong>Soft Delete</strong>: thu hồi quyền <code>dfh_escort</code> nhưng <strong>giữ nguyên tài khoản WordPress</strong>.</li>';
        echo '<li>Tắt nhận đơn mới, ẩn khỏi danh sách đặt dịch vụ và <strong>xóa lịch rảnh chưa được đặt</strong>.</li>';
        echo '<li><strong>Không xóa đơn hàng đã thanh toán</strong>; giữ nguyên lịch sử giao dịch, thu nhập và công nợ.</li>';
        echo '<li>Tự động gửi thông báo cho Hộ tống và ghi Audit Log thao tác của Admin.</li></ul>';
        echo '<form method="POST">';
        wp_nonce_field('dfh_admin_revoke_escort_profile', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="revoke_escort_profile"><input type="hidden" name="profile_id" id="dfh_rev_pid">';
        echo '<p><label><strong>Lý do hủy hồ sơ (bắt buộc) *</strong><br><textarea name="reason" id="dfh_rev_reason" rows="3" required style="width:100%;" placeholder="Nhập lý do hủy phê duyệt hồ sơ Hộ tống..."></textarea></label></p>';
        echo '<p id="dfh_rev_ack_wrap" style="display:none;"><label style="color:#991b1b;font-weight:600;"><input type="checkbox" name="ack_active_orders" id="dfh_rev_ack" value="1"> Tôi đã kiểm tra các đơn đang thực hiện và xác nhận hủy hồ sơ (giữ nguyên toàn bộ đơn đã thanh toán).</label></p>';
        echo '<p style="display:flex;gap:8px;justify-content:flex-end;margin-bottom:0;"><button type="button" class="button dfh-modal-close">Đóng</button><button type="submit" class="button" style="background:#dc2626;color:#fff;border-color:#b91c1c;">Xác Nhận Hủy Hồ Sơ (Soft Delete)</button></p>';
        echo '</form></div></div>';

        echo "<script>(function(){
            const editM=document.getElementById('dfh-esc-edit-modal');
            const suspM=document.getElementById('dfh-esc-suspend-modal');
            const revM=document.getElementById('dfh-esc-revoke-modal');
            function closeAll(){[editM,suspM,revM].forEach(m=>{if(m)m.style.display='none';});}
            document.querySelectorAll('.dfh-modal-close').forEach(b=>b.addEventListener('click',closeAll));
            document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});
            document.querySelectorAll('.dfh-esc-edit-btn').forEach(b=>b.addEventListener('click',()=>{
                document.getElementById('dfh_edit_pid').value=b.dataset.id;
                document.getElementById('dfh_edit_callsign').value=b.dataset.callsign;
                document.getElementById('dfh_edit_tier').value=b.dataset.tier;
                document.getElementById('dfh_edit_vip').value=b.dataset.vip;
                const acc=document.getElementById('dfh_edit_accept');
                acc.checked=(b.dataset.accept==='1');
                acc.disabled=(b.dataset.status!=='active');
                const autoCb=document.getElementById('dfh_edit_auto');
                if(autoCb){autoCb.checked=(b.dataset.auto==='1');autoCb.disabled=(b.dataset.status!=='active');}
                editM.style.display='flex';
            }));
            document.querySelectorAll('.dfh-esc-suspend-btn').forEach(b=>b.addEventListener('click',()=>{
                document.getElementById('dfh_susp_pid').value=b.dataset.id;
                document.getElementById('dfh_susp_cs').textContent=b.dataset.callsign;
                suspM.style.display='flex';
            }));
            document.querySelectorAll('.dfh-esc-revoke-btn').forEach(b=>b.addEventListener('click',()=>{
                const act=parseInt(b.dataset.activeOrders||'0',10);
                document.getElementById('dfh_rev_pid').value=b.dataset.id;
                document.getElementById('dfh_rev_cs').textContent=b.dataset.callsign;
                document.getElementById('dfh_rev_user').textContent=b.dataset.user;
                document.getElementById('dfh_rev_reason').value='';
                const warn=document.getElementById('dfh_rev_active_warn');
                const ackWrap=document.getElementById('dfh_rev_ack_wrap');
                const ackCb=document.getElementById('dfh_rev_ack');
                if(act>0){
                    warn.style.display='block';
                    warn.innerHTML='<strong>Cảnh báo:</strong> Hộ tống này hiện có <strong>'+act+' đơn hàng đang thực hiện / chờ xử lý</strong> (và '+b.dataset.paidOrders+' đơn đã thanh toán). Các đơn này sẽ KHÔNG bị xóa.';
                    ackWrap.style.display='block';
                    ackCb.required=true;
                    ackCb.checked=false;
                }else{
                    warn.style.display='none';
                    ackWrap.style.display='none';
                    ackCb.required=false;
                    ackCb.checked=false;
                }
                revM.style.display='flex';
            }));
        })();</script>";

        echo '</div>';
    }

    public static function page_schedules(): void
    {
        global $wpdb;
        DFH_Payment_Service::expire_overdue_orders();

        $calDate = sanitize_text_field((string) ($_GET['cal_date'] ?? DFH_Calendar::today_vn()));
        if (! DFH_Calendar::is_valid_date($calDate)) {
            $calDate = DFH_Calendar::today_vn();
        }
        $calView = in_array((string) ($_GET['cal_view'] ?? 'day'), ['day', 'week', 'month'], true) ? (string) $_GET['cal_view'] : 'day';
        $fEscort = (int) ($_GET['f_escort'] ?? 0);
        $fService = (int) ($_GET['f_service'] ?? 0);
        $fStatus = sanitize_key((string) ($_GET['f_status'] ?? 'all'));

        $allEscorts = $wpdb->get_results("SELECT * FROM " . DFH_DB::table('escort_profiles') . " WHERE status = 'active' AND deleted_at IS NULL ORDER BY callsign ASC");
        $services = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('services') . ' WHERE is_active = 1 ORDER BY sort_order ASC');

        $escorts = [];
        foreach ((array) $allEscorts as $ae) {
            if ($fEscort > 0 && (int) $ae->user_id !== $fEscort) {
                continue;
            }
            if ($fService > 0 && ! DFH_Calendar::escort_supports_service($ae, $fService)) {
                continue;
            }
            $escorts[] = $ae;
        }

        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $schedTable = DFH_DB::table('escort_schedules');
        $holdsTable = DFH_DB::table('booking_holds');
        $baseUrl = admin_url('admin.php?page=dfh-schedules');

        echo '<div class="wrap"><h1>Lịch Làm Việc &amp; Quản Lý Lịch Đặt (Chống Trùng Lịch · ' . (int) DFH_Calendar::get_slot_interval() . ' phút)</h1>';
        self::render_notice();

        // Chú thích màu sắc chuẩn 5 màu
        echo '<div style="display:flex;gap:14px;flex-wrap:wrap;background:#fff;border:1px solid #dcdcde;padding:10px 14px;margin:12px 0;font-size:12px;">';
        foreach ([
            ['#65A30D', 'Xanh lá: Lịch rảnh khả dụng'],
            ['#EAB308', 'Vàng: Đang giữ lịch chờ thanh toán (' . DFH_Engine::get_hold_minutes() . ' phút)'],
            ['#DC4040', 'Đỏ: Đã đặt chính thức'],
            ['#6B7280', 'Xám: Quá giờ / Ngoài giờ làm việc'],
            ['#3B82F6', 'Xanh dương: Khung đang chọn / Tái phân công'],
        ] as $lg) {
            echo '<span style="display:inline-flex;align-items:center;gap:6px;"><span style="width:12px;height:12px;display:inline-block;background:' . esc_attr($lg[0]) . ';border:1px solid rgba(0,0,0,.2);"></span>' . esc_html($lg[1]) . '</span>';
        }
        echo '</div>';

        // Thanh chế độ xem (Ngày / Tuần / Tháng) + Bộ lọc (Hộ tống, Dịch vụ, Trạng thái)
        echo '<form method="GET" style="background:#fff;border:1px solid #dcdcde;padding:12px;margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        echo '<input type="hidden" name="page" value="dfh-schedules">';
        echo '<select name="cal_view"><option value="day" ' . selected($calView, 'day', false) . '>Xem theo Ngày (00:00-24:00)</option><option value="week" ' . selected($calView, 'week', false) . '>Xem theo Tuần (7 ngày)</option><option value="month" ' . selected($calView, 'month', false) . '>Xem theo Tháng</option></select>';
        echo '<input type="date" name="cal_date" value="' . esc_attr($calDate) . '">';
        echo '<select name="f_escort"><option value="0">-- Tất cả Hộ tống --</option>';
        foreach ((array) $allEscorts as $ae) {
            echo '<option value="' . (int) $ae->user_id . '" ' . selected($fEscort, (int) $ae->user_id, false) . '>' . esc_html($ae->callsign) . '</option>';
        }
        echo '</select>';
        echo '<select name="f_service"><option value="0">-- Tất cả Dịch vụ --</option>';
        foreach ((array) $services as $sv) {
            echo '<option value="' . (int) $sv->id . '" ' . selected($fService, (int) $sv->id, false) . '>' . esc_html($sv->name) . '</option>';
        }
        echo '</select>';
        echo '<select name="f_status"><option value="all" ' . selected($fStatus, 'all', false) . '>-- Tất cả Trạng thái --</option><option value="available" ' . selected($fStatus, 'available', false) . '>Lịch rảnh (Xanh)</option><option value="held" ' . selected($fStatus, 'held', false) . '>Đang giữ (Vàng)</option><option value="booked" ' . selected($fStatus, 'booked', false) . '>Đã đặt (Đỏ)</option></select>';
        echo '<button class="button button-primary">Áp Dụng</button> <a href="' . esc_url($baseUrl) . '" class="button">Đặt lại</a></form>';

        // Form ẩn kéo thả tái phân công (FOR UPDATE chống Double Booking)
        echo '<form id="dfh-cal-drop-form" method="POST" style="display:none;">';
        wp_nonce_field('dfh_admin_calendar_reassign', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="calendar_reassign">';
        echo '<input type="hidden" name="order_id" id="dfh_drop_order">';
        echo '<input type="hidden" name="target_escort_id" id="dfh_drop_escort">';
        echo '<input type="hidden" name="new_date" value="' . esc_attr($calDate) . '">';
        echo '<input type="hidden" name="new_start_minute" id="dfh_drop_min"></form>';

        if ($calView === 'day') {
            $svcClause = $fService > 0 ? $wpdb->prepare(' AND o.service_id = %d', $fService) : '';
            $dayOrders = $wpdb->get_results($wpdb->prepare(
                "SELECT o.*, oe.escort_id FROM {$ordersTable} o
                 LEFT JOIN {$oeTable} oe ON oe.order_id = o.id
                 WHERE o.work_date = %s AND o.service_status NOT IN ('cancelled'){$svcClause}
                 ORDER BY o.start_minute ASC",
                $calDate
            ));
            $dayScheds = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$schedTable} WHERE work_date = %s AND status = 'available'", $calDate));

            echo '<p style="color:#50575e;">Kéo thả thẻ đơn sang ô Hộ tống / khung giờ khác để tái phân công (tự kiểm tra xung đột 409). Bảng hiển thị trọn 24 giờ (00:00 – 23:00).</p>';
            echo '<div style="overflow-x:auto;background:#fff;border:1px solid #dcdcde;margin-bottom:18px;"><table class="widefat fixed" style="min-width:1400px;"><thead><tr><th style="width:140px;">Hộ Tống</th>';
            for ($h = 0; $h <= 23; $h++) {
                echo '<th style="text-align:center;font-size:11px;padding:6px 2px;">' . sprintf('%02d:00', $h) . '</th>';
            }
            echo '</tr></thead><tbody>';

            $hourlyFreeStats = array_fill(0, 24, 0);
            foreach ($escorts as $esc) {
                $eid = (int) $esc->user_id;
                echo '<tr><td><strong>' . esc_html($esc->callsign) . '</strong><br><small>#' . $eid . '</small></td>';
                for ($h = 0; $h <= 23; $h++) {
                    $sMin = $h * 60;
                    $eMin = $sMin + 60;
                    $hasSched = false;
                    foreach ((array) $dayScheds as $ds) {
                        if ((int) $ds->escort_id === $eid && (int) $ds->start_minute < $eMin && (int) $ds->end_minute > $sMin) {
                            $hasSched = true;
                            break;
                        }
                    }
                    $cellOrders = [];
                    $hasBooked = false;
                    $hasHeld = false;
                    foreach ((array) $dayOrders as $do) {
                        if ((int) $do->escort_id === $eid && (int) $do->start_minute < $eMin && (int) $do->end_minute > $sMin) {
                            $cellOrders[] = $do;
                            if ($do->service_status === 'pending_payment') {
                                $hasHeld = true;
                            } else {
                                $hasBooked = true;
                            }
                        }
                    }
                    $bg = '#f3f4f6'; // gray
                    $cellState = 'off';
                    if ($hasBooked) {
                        $bg = '#fee2e2';
                        $cellState = 'booked';
                    } elseif ($hasHeld) {
                        $bg = '#fef9c3';
                        $cellState = 'held';
                    } elseif ($hasSched) {
                        $bg = '#ecfccb';
                        $cellState = 'available';
                        $hourlyFreeStats[$h]++;
                    }

                    $dimStyle = ($fStatus !== 'all' && $fStatus !== $cellState) ? 'opacity:0.25;' : '';
                    echo '<td data-escort="' . $eid . '" data-min="' . $sMin . '" class="dfh-cal-cell" style="border:1px solid #e5e7eb;background:' . $bg . ';' . $dimStyle . 'min-height:42px;padding:3px;vertical-align:top;">';
                    foreach ($cellOrders as $co) {
                        if ((int) $co->start_minute >= $sMin && (int) $co->start_minute < $eMin) {
                            $chipBg = $co->service_status === 'pending_payment' ? '#EAB308' : '#DC4040';
                            $chipColor = $co->service_status === 'pending_payment' ? '#0b0e14' : '#ffffff';
                            echo '<div draggable="true" data-order-id="' . (int) $co->id . '" class="dfh-cal-chip" style="background:' . $chipBg . ';color:' . $chipColor . ';padding:2px 4px;font-size:10px;font-weight:700;cursor:move;margin-bottom:2px;border-radius:2px;">#' . esc_html($co->order_code) . ' (' . (int) $co->duration_hours . 'h)</div>';
                        }
                    }
                    echo '</td>';
                }
                echo '</tr>';
            }

            // Hàng thống kê số Hộ tống khả dụng theo từng khung giờ
            echo '<tr style="background:#f8fafc;font-weight:700;"><td>HT Khả Dụng</td>';
            for ($h = 0; $h <= 23; $h++) {
                $cnt = $hourlyFreeStats[$h];
                $cColor = $cnt > 0 ? '#15803d' : '#64748b';
                echo '<td style="text-align:center;color:' . $cColor . ';font-size:11px;">' . $cnt . '</td>';
            }
            echo '</tr></tbody></table></div>';
            echo "<script>(function(){let dragId=null;document.querySelectorAll('.dfh-cal-chip').forEach(el=>{el.addEventListener('dragstart',e=>{dragId=el.dataset.orderId;e.dataTransfer.setData('text/plain',dragId);});});document.querySelectorAll('.dfh-cal-cell').forEach(cell=>{cell.addEventListener('dragover',e=>{e.preventDefault();cell.style.outline='2px solid #3B82F6';});cell.addEventListener('dragleave',()=>{cell.style.outline='';});cell.addEventListener('drop',e=>{e.preventDefault();cell.style.outline='';if(!dragId)return;document.getElementById('dfh_drop_order').value=dragId;document.getElementById('dfh_drop_escort').value=cell.dataset.escort;document.getElementById('dfh_drop_min').value=cell.dataset.min;document.getElementById('dfh-cal-drop-form').submit();});});})();</script>";
        } elseif ($calView === 'week') {
            $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
            $dt = new DateTimeImmutable($calDate, $tz);
            $monday = $dt->modify('-' . (((int) $dt->format('N')) - 1) . ' days');
            $weekDates = [];
            for ($i = 0; $i < 7; $i++) {
                $weekDates[] = $monday->modify('+' . $i . ' days')->format('Y-m-d');
            }
            echo '<h2>Lịch Tuần (' . esc_html($weekDates[0]) . ' → ' . esc_html($weekDates[6]) . ')</h2>';
            echo '<div style="overflow-x:auto;background:#fff;border:1px solid #dcdcde;margin-bottom:18px;"><table class="widefat striped"><thead><tr><th>Hộ Tống</th>';
            foreach ($weekDates as $wd) {
                echo '<th><a href="' . esc_url(add_query_arg(['cal_view' => 'day', 'cal_date' => $wd], $baseUrl)) . '">' . esc_html($wd) . '</a></th>';
            }
            echo '</tr></thead><tbody>';
            foreach ($escorts as $esc) {
                $eid = (int) $esc->user_id;
                echo '<tr><td><strong>' . esc_html($esc->callsign) . '</strong></td>';
                foreach ($weekDates as $wd) {
                    $scCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$schedTable} WHERE escort_id = %d AND work_date = %s AND status = 'available'", $eid, $wd));
                    $bkCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$oeTable} oe INNER JOIN {$ordersTable} o ON o.id = oe.order_id WHERE oe.escort_id = %d AND o.work_date = %s AND o.service_status IN ('assigned','vip_pending','in_progress','paused','awaiting_confirm')", $eid, $wd));
                    $hdCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$oeTable} oe INNER JOIN {$ordersTable} o ON o.id = oe.order_id WHERE oe.escort_id = %d AND o.work_date = %s AND o.service_status = 'pending_payment'", $eid, $wd));
                    echo '<td style="font-size:11px;">';
                    echo $scCnt > 0 ? '<div style="color:#15803d;font-weight:700;">● ' . $scCnt . ' ca rảnh</div>' : '<div style="color:#6B7280;">— Nghỉ</div>';
                    if ($hdCnt > 0) {
                        echo '<div style="color:#b45309;font-weight:700;">● ' . $hdCnt . ' giữ chỗ</div>';
                    }
                    if ($bkCnt > 0) {
                        echo '<div style="color:#DC4040;font-weight:700;">● ' . $bkCnt . ' đã đặt</div>';
                    }
                    echo '</td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        } else {
            // MONTH VIEW
            [$yy, $mm] = array_map('intval', explode('-', $calDate));
            $firstDay = sprintf('%04d-%02d-01', $yy, $mm);
            $daysInMonth = (int) date('t', strtotime($firstDay));
            $firstOffset = ((int) date('N', strtotime($firstDay))) - 1;
            echo '<h2>Lịch Tháng ' . sprintf('%02d/%04d', $mm, $yy) . '</h2>';
            echo '<div style="overflow-x:auto;background:#fff;border:1px solid #dcdcde;margin-bottom:18px;"><table class="widefat fixed"><thead><tr><th>T2</th><th>T3</th><th>T4</th><th>T5</th><th>T6</th><th>T7</th><th>CN</th></tr></thead><tbody><tr>';
            for ($i = 0; $i < $firstOffset; $i++) {
                echo '<td style="background:#f8fafc;"></td>';
            }
            $col = $firstOffset;
            for ($d = 1; $d <= $daysInMonth; $d++) {
                if ($col > 0 && $col % 7 === 0) {
                    echo '</tr><tr>';
                }
                $ds = sprintf('%04d-%02d-%02d', $yy, $mm, $d);
                $availEsc = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT escort_id) FROM {$schedTable} WHERE work_date = %s AND status = 'available'", $ds));
                $bkCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ordersTable} WHERE work_date = %s AND service_status IN ('assigned','vip_pending','in_progress','paused','awaiting_confirm')", $ds));
                $hdCnt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ordersTable} WHERE work_date = %s AND service_status = 'pending_payment'", $ds));
                $dayLink = add_query_arg(['cal_view' => 'day', 'cal_date' => $ds], $baseUrl);
                echo '<td style="border:1px solid #e5e7eb;vertical-align:top;padding:6px;min-height:68px;"><a href="' . esc_url($dayLink) . '" style="font-weight:700;">' . $d . '</a>';
                echo '<div style="font-size:11px;margin-top:4px;color:#15803d;">HT rảnh: ' . $availEsc . '</div>';
                if ($hdCnt > 0) {
                    echo '<div style="font-size:11px;color:#b45309;">Giữ: ' . $hdCnt . '</div>';
                }
                if ($bkCnt > 0) {
                    echo '<div style="font-size:11px;color:#DC4040;">Đặt: ' . $bkCnt . '</div>';
                }
                echo '</td>';
                $col++;
            }
            while ($col % 7 !== 0) {
                echo '<td style="background:#f8fafc;"></td>';
                $col++;
            }
            echo '</tr></tbody></table></div>';
        }

        // Form Admin Thêm Lịch Rảnh (hỗ trợ lặp tuần)
        echo '<h2>Thêm Lịch Rảnh Cho Hộ Tống (Hỗ Trợ Lặp Theo Tuần)</h2>';
        echo '<form method="POST" style="background:#fff;border:1px solid #dcdcde;padding:12px;margin-bottom:16px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        wp_nonce_field('dfh_admin_admin_add_schedule', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="admin_add_schedule">';
        echo '<select name="escort_id" required>';
        foreach ((array) $allEscorts as $ae) {
            echo '<option value="' . (int) $ae->user_id . '">' . esc_html($ae->callsign) . '</option>';
        }
        echo '</select><input type="date" name="work_date" value="' . esc_attr($calDate) . '" min="' . esc_attr(DFH_Calendar::today_vn()) . '" required>';
        echo '<input type="time" name="start_time" value="08:00" required> đến <input type="time" name="end_time" value="22:00" required>';
        echo '<label><input type="checkbox" name="repeat_weekly" value="1"> Lặp tuần</label><input type="number" name="repeat_weeks" value="4" min="1" max="12" style="width:60px;" title="Số tuần lặp">';
        echo '<button class="button button-primary">+ Thêm Lịch Rảnh</button></form>';

        // Bảng Quản lý / Sửa / Xóa Lịch Rảnh (kiểm tra xung đột)
        $scheds = $wpdb->get_results("SELECT s.*, p.callsign FROM {$schedTable} s LEFT JOIN " . DFH_DB::table('escort_profiles') . ' p ON p.user_id = s.escort_id ORDER BY s.work_date DESC, s.start_minute ASC LIMIT 60');
        echo '<h2>Quản Lý Lịch Trực Hộ Tống (Sửa / Xóa Có Kiểm Tra Xung Đột)</h2>';
        echo '<table class="widefat striped"><thead><tr><th>Hộ Tống</th><th>Ngày</th><th>Khung Giờ</th><th>Lặp Tuần</th><th>Sửa Nhanh</th><th>Xóa</th></tr></thead><tbody>';
        foreach ((array) $scheds as $s) {
            echo '<tr><td><strong>' . esc_html($s->callsign ?: '#' . $s->escort_id) . '</strong></td><td>' . esc_html($s->work_date) . '</td><td>' . esc_html(DFH_Calendar::format_minute((int) $s->start_minute) . ' - ' . DFH_Calendar::format_minute((int) $s->end_minute)) . '</td><td><code>' . esc_html((string) ($s->recurrence_group ?: '—')) . '</code></td><td>';
            echo '<form method="POST" style="display:flex;gap:4px;flex-wrap:wrap;">';
            wp_nonce_field('dfh_admin_admin_edit_schedule', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="admin_edit_schedule"><input type="hidden" name="schedule_id" value="' . (int) $s->id . '">';
            echo '<input type="date" name="work_date" value="' . esc_attr($s->work_date) . '" style="width:130px;">';
            echo '<input type="time" name="start_time" value="' . esc_attr(DFH_Calendar::format_minute((int) $s->start_minute)) . '">';
            echo '<input type="time" name="end_time" value="' . esc_attr(DFH_Calendar::format_minute((int) $s->end_minute)) . '">';
            echo '<button class="button button-small">Lưu</button></form></td><td>';
            echo '<form method="POST" onsubmit="return confirm(\'Xóa khung lịch rảnh này?\');">';
            wp_nonce_field('dfh_admin_admin_delete_schedule', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="admin_delete_schedule"><input type="hidden" name="schedule_id" value="' . (int) $s->id . '">';
            echo '<button class="button button-small">Xóa</button></form></td></tr>';
        }
        echo '</tbody></table>';

        $holds = $wpdb->get_results("SELECT * FROM {$holdsTable} ORDER BY id DESC LIMIT 30");
        echo '<h2 style="margin-top:20px;">Lịch Sử Giữ Lịch (' . (int) DFH_Engine::get_hold_minutes() . ' phút)</h2><table class="widefat striped"><thead><tr><th>Mã Giữ Lịch</th><th>Ngày</th><th>Khung Giờ</th><th>Trạng Thái</th><th>Hết Hạn</th></tr></thead><tbody>';
        foreach ((array) $holds as $h) {
            echo '<tr><td><code>' . esc_html($h->hold_token) . '</code></td><td>' . esc_html($h->work_date) . '</td><td>' . esc_html(DFH_Calendar::format_minute((int) $h->start_minute) . ' - ' . DFH_Calendar::format_minute((int) $h->end_minute)) . '</td><td>' . esc_html(DFH_Engine::generic_status_label((string) $h->status)) . '</td><td>' . esc_html($h->expires_at) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function page_payments(): void
    {
        DFH_Payment_Service::expire_overdue_orders();

        global $wpdb;
        $payTable = DFH_DB::table('payments');
        $ordTable = DFH_DB::table('orders');
        $refTable = DFH_DB::table('refunds');
        $reconTable = DFH_DB::table('reconciliations');
        $whTable = DFH_DB::table('payment_webhooks');
        $logTable = DFH_DB::table('payment_status_logs');
        $txnTable = DFH_DB::table('payment_transactions');

        $tab = sanitize_key((string) ($_GET['tab'] ?? 'transactions'));
        $baseUrl = admin_url('admin.php?page=dfh-payments');

        // KPI Tổng quan thanh toán đầy đủ (Doanh thu + Thành công + Chờ xử lý + Thất bại + Hết hạn + Hoàn tiền + Bất thường)
        $grossPaid = (int) $wpdb->get_var("SELECT COALESCE(SUM(amount_vnd),0) FROM {$payTable} WHERE status IN ('paid','partially_refunded','refund_pending','refunded')");
        $totalRefunded = (int) $wpdb->get_var("SELECT COALESCE(SUM(refunded_amount_vnd),0) FROM {$payTable}");
        $netRevenue = max(0, $grossPaid - $totalRefunded);
        $paidCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payTable} WHERE status = 'paid'");
        $pendingCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payTable} WHERE status IN ('unpaid','pending','processing')");
        $failedCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payTable} WHERE status = 'failed'");
        $expiredCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payTable} WHERE status = 'expired'");
        $refundedCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payTable} WHERE status IN ('refunded','partially_refunded')");
        $anomalyCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payTable} WHERE anomaly_flag IS NOT NULL AND anomaly_flag != ''");
        $pendingRefunds = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$refTable} WHERE status = 'requested'");

        echo '<div class="wrap"><h1>Delta Force Hub — Quản Lý Thanh Toán &amp; Đối Soát</h1>';
        self::render_notice();

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:10px;margin:14px 0;">';
        foreach ([
            ['Tổng Doanh Thu Đã Xác Nhận', DFH_DB::vnd($netRevenue), '#15803d'],
            ['Giao Dịch Thành Công', number_format($paidCount, 0, ',', '.'), '#84cc16'],
            ['Giao Dịch Chờ Xử Lý', number_format($pendingCount, 0, ',', '.'), '#d97706'],
            ['Giao Dịch Thất Bại', number_format($failedCount, 0, ',', '.'), '#dc2626'],
            ['Giao Dịch Hết Hạn', number_format($expiredCount, 0, ',', '.'), '#64748b'],
            ['Giao Dịch Đã Hoàn Tiền', number_format($refundedCount, 0, ',', '.') . ' (' . DFH_DB::vnd($totalRefunded) . ')', '#6d28d9'],
            ['Ngoại Lệ / Bất Thường', number_format($anomalyCount, 0, ',', '.'), '#b45309'],
        ] as $card) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid ' . esc_attr($card[2]) . ';padding:12px;"><div style="font-size:11px;color:#646970;text-transform:uppercase;">' . esc_html($card[0]) . '</div><div style="font-size:19px;font-weight:700;margin-top:4px;">' . esc_html($card[1]) . '</div></div>';
        }
        echo '</div>';

        $tabs = [
            'transactions' => 'Giao dịch & Doanh thu',
            'pending_confirm' => 'Chờ xác nhận thủ công (' . $pendingCount . ')',
            'refunds' => 'Yêu cầu hoàn tiền (' . $pendingRefunds . ')',
            'reconciliation' => 'Đối soát & Ngoại lệ (' . $anomalyCount . ')',
            'webhooks' => 'Nhật ký Webhook & Trạng thái',
            'gateways' => 'Cấu hình 7 Cổng & Chế độ thử nghiệm',
        ];
        echo '<h2 class="nav-tab-wrapper">';
        foreach ($tabs as $tKey => $tLabel) {
            $cls = $tab === $tKey ? 'nav-tab nav-tab-active' : 'nav-tab';
            echo '<a href="' . esc_url(add_query_arg('tab', $tKey, $baseUrl)) . '" class="' . esc_attr($cls) . '">' . esc_html($tLabel) . '</a>';
        }
        echo '</h2>';

        // TAB: DANH SÁCH GIAO DỊCH CHỜ XÁC NHẬN THỦ CÔNG (ADMIN ĐỐI SOÁT)
        if ($tab === 'pending_confirm') {
            $pendingRows = $wpdb->get_results(
                "SELECT p.*, o.order_code, o.service_status, u.user_login, u.display_name
                 FROM {$payTable} p
                 LEFT JOIN {$ordTable} o ON o.id = p.order_id
                 LEFT JOIN {$wpdb->users} u ON u.ID = p.customer_id
                 WHERE p.status IN ('unpaid','pending','processing')
                 ORDER BY p.id DESC LIMIT 60"
            );
            $manualLogs = $wpdb->get_results(
                "SELECT * FROM " . DFH_DB::table('audit_logs') . "
                 WHERE action IN ('admin.payment.manual_confirmed','admin.payment.manual_rejected')
                 ORDER BY id DESC LIMIT 20"
            );

            echo '<div class="notice notice-info inline" style="margin:14px 0;"><p><strong>Xác nhận thanh toán thủ công:</strong> Chỉ sử dụng sau khi Quản trị viên đã kiểm tra trực tiếp sao kê ngân hàng / VietQR khớp chính xác mã tham chiếu, số tiền VNĐ và nội dung chuyển khoản. Mọi thao tác đều yêu cầu nhập mã tham chiếu, lý do, xác nhận qua hộp thoại và ghi vào Nhật ký kiểm toán.</p></div>';
            echo '<table class="widefat striped"><thead><tr><th>Mã GD / Tham Chiếu</th><th>Đơn Hàng</th><th>Khách Hàng</th><th>Phương Thức</th><th>Nội Dung CK</th><th>Số Tiền</th><th>Trạng Thái</th><th style="min-width:280px;">Thao Tác Đối Soát</th></tr></thead><tbody>';
            foreach ((array) $pendingRows as $pr) {
                $detailUrl = add_query_arg(['tab' => 'detail', 'payment_id' => (int) $pr->id], $baseUrl);
                $custLbl = $pr->user_login ? ($pr->user_login . ' (' . $pr->display_name . ')') : ('#' . (int) $pr->customer_id);
                echo '<tr>';
                echo '<td><code><strong>' . esc_html($pr->payment_code) . '</strong></code><br><small>' . esc_html((string) ($pr->reference_code ?: '—')) . '</small></td>';
                echo '<td>#' . esc_html((string) ($pr->order_code ?: $pr->order_id)) . '<br><small>' . esc_html(DFH_Engine::status_label((string) ($pr->service_status ?: 'pending_payment'))) . '</small></td>';
                echo '<td>' . esc_html($custLbl) . '</td>';
                echo '<td>' . esc_html(DFH_Engine::generic_status_label((string) $pr->gateway)) . ((int) $pr->is_sandbox === 1 ? ' <small>(Thử nghiệm)</small>' : '') . '</td>';
                echo '<td><code>' . esc_html((string) ($pr->transfer_content ?: '—')) . '</code></td>';
                echo '<td><strong>' . esc_html(DFH_DB::vnd((int) $pr->amount_vnd)) . '</strong>' . (! empty($pr->late_payment) ? '<br><span style="color:#b45309;font-weight:700;font-size:11px;">⚠ ĐẾN MUỘN</span>' : '') . '</td>';
                echo '<td>' . DFH_Payment_State::admin_badge_html((string) $pr->status) . '</td>';
                echo '<td><div style="display:flex;gap:6px;flex-wrap:wrap;">';
                echo '<button type="button" class="button button-primary button-small dfh-pay-manual-btn" data-mode="confirm" data-pid="' . (int) $pr->id . '" data-pcode="' . esc_attr((string) $pr->payment_code) . '" data-ocode="' . esc_attr((string) ($pr->order_code ?: $pr->order_id)) . '" data-amount="' . esc_attr(DFH_DB::vnd((int) $pr->amount_vnd)) . '" data-ref="' . esc_attr((string) ($pr->reference_code ?: '')) . '">✔ Xác Nhận Đã Thanh Toán</button>';
                echo '<button type="button" class="button button-small dfh-pay-manual-btn" style="color:#b91c1c;border-color:#dc2626;" data-mode="reject" data-pid="' . (int) $pr->id . '" data-pcode="' . esc_attr((string) $pr->payment_code) . '" data-ocode="' . esc_attr((string) ($pr->order_code ?: $pr->order_id)) . '" data-amount="' . esc_attr(DFH_DB::vnd((int) $pr->amount_vnd)) . '" data-ref="' . esc_attr((string) ($pr->reference_code ?: '')) . '">✖ Từ Chối Giao Dịch</button>';
                echo '<a href="' . esc_url($detailUrl) . '" class="button button-small">Chi Tiết</a>';
                echo '</div></td></tr>';
            }
            if (empty($pendingRows)) {
                echo '<tr><td colspan="8">Hiện không có giao dịch nào đang chờ xác nhận thủ công.</td></tr>';
            }
            echo '</tbody></table>';

            echo '<h2 style="margin-top:24px;">Nhật Ký Admin Xác Nhận / Từ Chối Thủ Công Gần Đây</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Thời Gian</th><th>Admin</th><th>Thao Tác</th><th>Chi Tiết &amp; Lý Do</th></tr></thead><tbody>';
            foreach ((array) $manualLogs as $ml) {
                $actLbl = $ml->action === 'admin.payment.manual_confirmed' ? '<span style="color:#15803d;font-weight:700;">✔ Xác nhận thanh toán</span>' : '<span style="color:#dc2626;font-weight:700;">✖ Từ chối giao dịch</span>';
                echo '<tr><td>' . esc_html((string) $ml->created_at) . '</td><td>#' . (int) $ml->actor_id . '</td><td>' . $actLbl . '</td><td>' . esc_html((string) $ml->reason) . '</td></tr>';
            }
            if (empty($manualLogs)) {
                echo '<tr><td colspan="4">Chưa có thao tác xác nhận/từ chối thủ công nào.</td></tr>';
            }
            echo '</tbody></table>';

            // Hộp thoại xác nhận trước khi thực hiện Xác nhận / Từ chối thanh toán thủ công
            echo '<div id="dfh-manual-pay-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:100000;align-items:center;justify-content:center;">';
            echo '<div style="background:#fff;padding:22px;max-width:500px;width:94%;border:2px solid #15803d;box-shadow:0 12px 35px rgba(0,0,0,.3);" id="dfh-mpm-box">';
            echo '<h2 style="margin-top:0;" id="dfh-mpm-title">Xác Nhận Thanh Toán Thủ Công</h2>';
            echo '<p style="margin:0 0 10px;color:#334155;" id="dfh-mpm-summary"></p>';
            echo '<form method="POST" id="dfh-mpm-form">';
            echo '<input type="hidden" name="dfh_admin_action" id="dfh-mpm-action" value="manual_confirm_payment">';
            echo '<input type="hidden" name="_dfh_admin_nonce" id="dfh-mpm-nonce" value="' . esc_attr(wp_create_nonce('dfh_admin_manual_confirm_payment')) . '">';
            echo '<input type="hidden" name="payment_id" id="dfh-mpm-pid" value="0">';
            echo '<input type="hidden" name="return_tab" value="pending_confirm">';
            echo '<p><label><strong>Mã tham chiếu giao dịch (Sao kê / Ngân hàng) *</strong><br><input type="text" name="reference_code" id="dfh-mpm-ref" required style="width:100%;" placeholder="VD: FT263370019283"></label></p>';
            echo '<p><label><strong>Lý do xác nhận / từ chối *</strong><br><textarea name="reason" id="dfh-mpm-reason" rows="3" required style="width:100%;" placeholder="Nhập kết quả đối soát sao kê ngân hàng..."></textarea></label></p>';
            echo '<p style="display:flex;gap:8px;justify-content:flex-end;margin-bottom:0;"><button type="button" class="button" id="dfh-mpm-cancel">Hủy</button><button type="submit" class="button button-primary" id="dfh-mpm-submit">Xác Nhận Thực Hiện</button></p>';
            echo '</form></div></div>';
            echo '<script>(function(){
                var modal=document.getElementById("dfh-manual-pay-modal");
                var box=document.getElementById("dfh-mpm-box");
                var title=document.getElementById("dfh-mpm-title");
                var sum=document.getElementById("dfh-mpm-summary");
                var act=document.getElementById("dfh-mpm-action");
                var nonce=document.getElementById("dfh-mpm-nonce");
                var pid=document.getElementById("dfh-mpm-pid");
                var ref=document.getElementById("dfh-mpm-ref");
                var reason=document.getElementById("dfh-mpm-reason");
                var sub=document.getElementById("dfh-mpm-submit");
                var cancel=document.getElementById("dfh-mpm-cancel");
                var nConfirm=' . wp_json_encode(wp_create_nonce('dfh_admin_manual_confirm_payment')) . ';
                var nReject=' . wp_json_encode(wp_create_nonce('dfh_admin_manual_reject_payment')) . ';
                function closeM(){if(modal)modal.style.display="none";}
                if(cancel)cancel.addEventListener("click",closeM);
                document.addEventListener("keydown",function(e){if(e.key==="Escape")closeM();});
                document.querySelectorAll(".dfh-pay-manual-btn").forEach(function(btn){
                    btn.addEventListener("click",function(){
                        var isConfirm=btn.dataset.mode==="confirm";
                        pid.value=btn.dataset.pid;
                        ref.value=btn.dataset.ref||"";
                        ref.required=isConfirm;
                        reason.value="";
                        act.value=isConfirm?"manual_confirm_payment":"manual_reject_payment";
                        nonce.value=isConfirm?nConfirm:nReject;
                        box.style.borderColor=isConfirm?"#15803d":"#dc2626";
                        title.style.color=isConfirm?"#15803d":"#b91c1c";
                        title.textContent=isConfirm?"✔ Xác Nhận Đã Thanh Toán Thủ Công":"✖ Từ Chối Giao Dịch Thanh Toán";
                        sum.textContent="Giao dịch "+btn.dataset.pcode+" · Đơn #"+btn.dataset.ocode+" · Số tiền: "+btn.dataset.amount;
                        sub.textContent=isConfirm?"Xác Nhận Đã Thanh Toán":"Xác Nhận Từ Chối";
                        sub.style.background=isConfirm?"#15803d":"#dc2626";
                        sub.style.borderColor=isConfirm?"#166534":"#b91c1c";
                        modal.style.display="flex";
                    });
                });
            })();</script>';
            echo '</div>';

            return;
        }

        // TAB: CHI TIẾT GIAO DỊCH
        if ($tab === 'detail' && ! empty($_GET['payment_id'])) {
            $pid = (int) $_GET['payment_id'];
            $p = $wpdb->get_row($wpdb->prepare(
                "SELECT p.*, o.order_code, o.subtotal_vnd, o.surcharge_vnd, o.discount_vnd, o.total_vnd, o.service_status
                 FROM {$payTable} p LEFT JOIN {$ordTable} o ON o.id = p.order_id WHERE p.id = %d",
                $pid
            ));
            if (! $p) {
                echo '<div class="notice notice-error"><p>Không tìm thấy giao dịch #' . $pid . '.</p></div></div>';

                return;
            }
            $cust = get_user_by('id', (int) $p->customer_id);
            $txns = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$txnTable} WHERE payment_id = %d ORDER BY id DESC", $pid));
            $logs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$logTable} WHERE payment_id = %d OR order_id = %d ORDER BY id DESC LIMIT 30", $pid, (int) $p->order_id));
            $whs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$whTable} WHERE payment_code = %s OR order_code = %s ORDER BY id DESC LIMIT 20", (string) $p->payment_code, (string) $p->order_code));
            $receiptUrl = add_query_arg('_wpnonce', wp_create_nonce('wp_rest'), rest_url('dfh/v1/payments/' . $pid . '/receipt'));

            echo '<p><a href="' . esc_url($baseUrl) . '" class="button">← Quay lại danh sách</a> <a href="' . esc_url($receiptUrl) . '" target="_blank" class="button">Xem Biên Nhận ↗</a></p>';
            echo '<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin-bottom:16px;">';
            echo '<h2>Chi Tiết Giao Dịch #' . esc_html($p->payment_code) . ' ' . DFH_Payment_State::admin_badge_html((string) $p->status) . '</h2>';
            echo '<table class="widefat striped"><tbody>';
            echo '<tr><th>Mã đơn hàng</th><td><strong>#' . esc_html((string) ($p->order_code ?: $p->order_id)) . '</strong> (Trạng thái đơn: ' . esc_html(DFH_Engine::status_label((string) $p->service_status)) . ')</td><th>Khách hàng</th><td>' . esc_html($cust ? ($cust->user_login . ' (' . $cust->display_name . ')') : ('#' . $p->customer_id)) . '</td></tr>';
            echo '<tr><th>Cổng thanh toán</th><td>' . esc_html(DFH_Engine::generic_status_label((string) $p->gateway)) . ((int) $p->is_sandbox === 1 ? ' [Chế độ thử nghiệm]' : ' [Trực tuyến]') . '</td><th>Mã tham chiếu</th><td><code>' . esc_html((string) ($p->reference_code ?: '—')) . '</code></td></tr>';
            echo '<tr><th>Nội dung CK</th><td><code>' . esc_html((string) ($p->transfer_content ?: '—')) . '</code></td><th>Mã GD nhà cung cấp</th><td><code>' . esc_html((string) ($p->provider_txn_id ?: '—')) . '</code></td></tr>';
            echo '<tr><th>Số tiền GD / Đã hoàn</th><td><strong>' . esc_html(DFH_DB::vnd((int) $p->amount_vnd)) . '</strong> / Hoàn: ' . esc_html(DFH_DB::vnd((int) $p->refunded_amount_vnd)) . '</td><th>Thanh toán muộn / Bất thường</th><td>' . (! empty($p->late_payment) ? '<span style="color:#b45309;font-weight:700;">THANH TOÁN MUỘN</span> ' : '') . esc_html((string) ($p->anomaly_flag ?: 'Bình thường')) . ($p->anomaly_note ? '<br><small>' . esc_html((string) $p->anomaly_note) . '</small>' : '') . '</td></tr>';
            echo '</tbody></table>';

            if (in_array((string) $p->status, [DFH_Payment_State::UNPAID, DFH_Payment_State::PENDING, DFH_Payment_State::PROCESSING], true)) {
                echo '<h3 style="margin-top:16px;color:#15803d;">Xác Nhận / Từ Chối Thanh Toán Thủ Công (Sau Khi Đối Soát Sao Kê)</h3>';
                echo '<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:14px;">';
                echo '<form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;" onsubmit="return confirm(\'Xác nhận đã nhận đủ ' . esc_js(DFH_DB::vnd((int) $p->amount_vnd)) . ' và chuyển đơn #' . esc_js((string) ($p->order_code ?: $p->order_id)) . ' sang ĐÃ THANH TOÁN?\');">';
                wp_nonce_field('dfh_admin_manual_confirm_payment', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="manual_confirm_payment"><input type="hidden" name="payment_id" value="' . $pid . '"><input type="hidden" name="return_tab" value="detail">';
                echo '<input type="text" name="reference_code" required value="' . esc_attr((string) ($p->reference_code ?: '')) . '" placeholder="Mã tham chiếu ngân hàng *" style="width:180px;">';
                echo '<input type="text" name="reason" required placeholder="Lý do xác nhận (VD: Đã đối soát sao kê) *" style="width:260px;">';
                echo '<button class="button button-primary" style="background:#15803d;border-color:#166534;">✔ Xác Nhận Đã Thanh Toán</button></form>';

                echo '<form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;" onsubmit="return confirm(\'Xác nhận TỪ CHỐI giao dịch #' . esc_js((string) $p->payment_code) . ' và giải phóng lịch đặt?\');">';
                wp_nonce_field('dfh_admin_manual_reject_payment', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="manual_reject_payment"><input type="hidden" name="payment_id" value="' . $pid . '"><input type="hidden" name="return_tab" value="detail">';
                echo '<input type="text" name="reference_code" value="' . esc_attr((string) ($p->reference_code ?: '')) . '" placeholder="Mã tham chiếu (nếu có)" style="width:160px;">';
                echo '<input type="text" name="reason" required placeholder="Lý do từ chối *" style="width:240px;">';
                echo '<button class="button" style="color:#b91c1c;border-color:#dc2626;">✖ Từ Chối Giao Dịch</button></form>';
                echo '</div>';
            }

            echo '<h3 style="margin-top:16px;">Đối Soát &amp; Xử Lý Bất Thường (Admin 2FA + Audit Log)</h3>';
            echo '<form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
            wp_nonce_field('dfh_admin_reconcile_payment', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="reconcile_payment"><input type="hidden" name="payment_id" value="' . $pid . '">';
            echo '<select name="reconcile_action"><option value="mark_reconciled">Xác nhận đã đối soát / Gỡ cờ bất thường</option><option value="flag_anomaly">Đánh dấu bất thường cần kiểm tra</option></select>';
            echo '<input type="text" name="note" required placeholder="Ghi chú đối soát bắt buộc..." style="width:320px;">';
            echo '<button class="button button-primary">Thực Thi Đối Soát</button></form>';

            $canRefundHere = (DFH_Payment_State::is_refundable((string) $p->status) || ($p->status === DFH_Payment_State::PROCESSING && ! empty($p->late_payment)))
                && ((int) $p->amount_vnd - (int) $p->refunded_amount_vnd) > 0;
            if ($canRefundHere) {
                $rem = (int) $p->amount_vnd - (int) $p->refunded_amount_vnd;
                echo '<h3 style="margin-top:16px;">Hoàn Tiền Trực Tiếp (Admin 2FA — Không vượt ' . esc_html(DFH_DB::vnd($rem)) . ')</h3>';
                echo '<form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
                wp_nonce_field('dfh_admin_admin_create_refund', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="admin_create_refund"><input type="hidden" name="payment_id" value="' . $pid . '">';
                echo '<select name="refund_type"><option value="full">Hoàn toàn phần</option><option value="partial">Hoàn một phần</option></select>';
                echo '<input type="number" name="refund_amount_vnd" value="' . $rem . '" min="1000" max="' . $rem . '" style="width:130px;">';
                echo '<input type="text" name="reason" required placeholder="Lý do hoàn tiền..." style="width:260px;">';
                echo '<button class="button">Duyệt &amp; Hoàn Tiền (' . ((int) $p->is_sandbox === 1 ? 'Thử nghiệm' : 'Trực tuyến') . ')</button></form>';
            }
            echo '</div>';

            echo '<h3>Sổ Giao Dịch Con</h3><table class="widefat striped"><thead><tr><th>Mã Giao Dịch</th><th>Loại</th><th>Mã Tham Chiếu</th><th>Số Tiền</th><th>Trạng Thái</th><th>Thời Gian</th></tr></thead><tbody>';
            foreach ((array) $txns as $tx) {
                echo '<tr><td><code>' . esc_html($tx->txn_code) . '</code></td><td>' . esc_html($tx->txn_type) . '</td><td><code>' . esc_html((string) $tx->provider_txn_id) . '</code></td><td>' . esc_html(DFH_DB::vnd((int) $tx->amount_vnd)) . '</td><td>' . esc_html(DFH_Engine::generic_status_label((string) $tx->status)) . '</td><td>' . esc_html($tx->created_at) . '</td></tr>';
            }
            echo '</tbody></table>';

            echo '<h3 style="margin-top:16px;">Nhật Ký Thay Đổi Trạng Thái</h3><table class="widefat striped"><thead><tr><th>Thời Gian</th><th>Từ</th><th>Sang</th><th>Nguồn</th><th>Ghi Chú</th></tr></thead><tbody>';
            foreach ((array) $logs as $lg) {
                echo '<tr><td>' . esc_html($lg->created_at) . '</td><td><code>' . esc_html(DFH_Payment_State::label((string) $lg->from_status)) . '</code></td><td><code>' . esc_html(DFH_Payment_State::label((string) $lg->to_status)) . '</code></td><td>' . esc_html($lg->source) . '</td><td>' . esc_html((string) $lg->note) . '</td></tr>';
            }
            echo '</tbody></table>';

            echo '<h3 style="margin-top:16px;">Webhook Liên Quan</h3><table class="widefat striped"><thead><tr><th>Thời Gian</th><th>Mã Sự Kiện</th><th>Chữ Ký</th><th>Số Tiền</th><th>Kết Quả</th><th>Lỗi</th></tr></thead><tbody>';
            foreach ((array) $whs as $w) {
                echo '<tr><td>' . esc_html($w->received_at) . '</td><td><code>' . esc_html($w->event_id) . '</code></td><td>' . ((int) $w->signature_valid === 1 ? '<span style="color:#15803d;">✔ Hợp lệ</span>' : '<span style="color:#dc2626;">✖ Sai chữ ký</span>') . '</td><td>' . esc_html(DFH_DB::vnd((int) $w->amount_vnd)) . '</td><td><code>' . esc_html(DFH_Engine::generic_status_label((string) $w->processing_status)) . '</code></td><td>' . esc_html((string) $w->error_message) . '</td></tr>';
            }
            echo '</tbody></table></div>';

            return;
        }

        // TAB: YÊU CẦU HOÀN TIỀN
        if ($tab === 'refunds') {
            $refunds = $wpdb->get_results("SELECT r.*, o.order_code, p.payment_code FROM {$refTable} r LEFT JOIN {$ordTable} o ON o.id = r.order_id LEFT JOIN {$payTable} p ON p.id = r.payment_id ORDER BY r.id DESC LIMIT 60");
            echo '<h2 style="margin-top:16px;">Quản Lý Yêu Cầu Hoàn Tiền (Chống Hoàn Trùng · Admin 2FA)</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Mã Hoàn</th><th>Đơn / GD</th><th>Loại</th><th>Số Tiền</th><th>Lý Do Khách</th><th>Trạng Thái</th><th>Duyệt / Từ Chối</th></tr></thead><tbody>';
            foreach ((array) $refunds as $rf) {
                echo '<tr><td><code><strong>' . esc_html($rf->refund_code) . '</strong></code></td><td>#' . esc_html((string) ($rf->order_code ?: $rf->order_id)) . '<br><small>' . esc_html((string) $rf->payment_code) . '</small></td><td>' . esc_html($rf->refund_type === 'partial' ? 'Một phần' : 'Toàn phần') . ((int) $rf->is_sandbox === 1 ? ' (Thử nghiệm)' : '') . '</td><td><strong>' . esc_html(DFH_DB::vnd((int) $rf->amount_vnd)) . '</strong></td><td>' . esc_html((string) $rf->reason) . '</td><td><code>' . esc_html(DFH_Engine::generic_status_label((string) $rf->status)) . '</code>' . ($rf->provider_refund_id ? '<br><small>' . esc_html($rf->provider_refund_id) . '</small>' : '') . '</td><td>';
                if ($rf->status === 'requested') {
                    echo '<form method="POST" style="display:flex;gap:4px;flex-wrap:wrap;">';
                    wp_nonce_field('dfh_admin_review_refund', '_dfh_admin_nonce');
                    echo '<input type="hidden" name="dfh_admin_action" value="review_refund"><input type="hidden" name="refund_id" value="' . (int) $rf->id . '">';
                    echo '<input type="text" name="admin_note" placeholder="Ghi chú duyệt/từ chối..." style="width:150px;">';
                    echo '<button name="decision" value="approve" class="button button-small button-primary">Duyệt Hoàn</button>';
                    echo '<button name="decision" value="reject" class="button button-small">Từ Chối</button></form>';
                } else {
                    echo esc_html((string) ($rf->admin_note ?: 'Đã chốt'));
                }
                echo '</td></tr>';
            }
            if (empty($refunds)) {
                echo '<tr><td colspan="7">Chưa có yêu cầu hoàn tiền nào.</td></tr>';
            }
            echo '</tbody></table></div>';

            return;
        }

        // TAB: ĐỐI SOÁT & BẤT THƯỜNG
        if ($tab === 'reconciliation') {
            $recons = $wpdb->get_results("SELECT rc.*, o.order_code, p.payment_code FROM {$reconTable} rc LEFT JOIN {$ordTable} o ON o.id = rc.order_id LEFT JOIN {$payTable} p ON p.id = rc.payment_id ORDER BY rc.id DESC LIMIT 60");
            echo '<h2 style="margin-top:16px;">Lịch Sử Đối Soát &amp; Giao Dịch Bất Thường</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Mã Đối Soát</th><th>Đơn / GD</th><th>Cổng</th><th>Cần Thu</th><th>Thực Nhận</th><th>Chênh Lệch</th><th>Trạng Thái</th><th>Ghi Chú</th><th>Chi Tiết</th></tr></thead><tbody>';
            foreach ((array) $recons as $rc) {
                echo '<tr><td><code>' . esc_html($rc->reconcile_code) . '</code></td><td>#' . esc_html((string) ($rc->order_code ?: $rc->order_id)) . '<br><small>' . esc_html((string) $rc->payment_code) . '</small></td><td>' . esc_html(DFH_Engine::generic_status_label((string) $rc->gateway)) . '</td><td>' . esc_html(DFH_DB::vnd((int) $rc->expected_vnd)) . '</td><td>' . esc_html(DFH_DB::vnd((int) $rc->received_vnd)) . '</td><td>' . esc_html(DFH_DB::vnd((int) $rc->diff_vnd)) . '</td><td><code>' . esc_html(DFH_Engine::generic_status_label((string) $rc->status)) . '</code></td><td>' . esc_html((string) $rc->resolution_note) . '</td><td>' . ($rc->payment_id ? '<a class="button button-small" href="' . esc_url(add_query_arg(['tab' => 'detail', 'payment_id' => (int) $rc->payment_id], $baseUrl)) . '">Xử Lý</a>' : '—') . '</td></tr>';
            }
            if (empty($recons)) {
                echo '<tr><td colspan="9">Chưa có bản ghi đối soát nào.</td></tr>';
            }
            echo '</tbody></table></div>';

            return;
        }

        // TAB: NHẬT KÝ WEBHOOK & TRẠNG THÁI
        if ($tab === 'webhooks') {
            $whs = $wpdb->get_results("SELECT * FROM {$whTable} ORDER BY id DESC LIMIT 50");
            $logs = $wpdb->get_results("SELECT l.*, o.order_code FROM {$logTable} l LEFT JOIN {$ordTable} o ON o.id = l.order_id ORDER BY l.id DESC LIMIT 50");
            echo '<h2 style="margin-top:16px;">Nhật Ký Webhook (Đã Ẩn Dữ Liệu Bí Mật)</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Thời Gian</th><th>Cổng</th><th>Event ID</th><th>Chữ Ký</th><th>Mã Đơn</th><th>Số Tiền</th><th>Trạng Thái Xử Lý</th><th>Thông Báo</th></tr></thead><tbody>';
            foreach ((array) $whs as $w) {
                echo '<tr><td>' . esc_html($w->received_at) . '</td><td><code>' . esc_html(DFH_Engine::generic_status_label((string) $w->gateway)) . '</code></td><td><code>' . esc_html($w->event_id) . '</code></td><td>' . ((int) $w->signature_valid === 1 ? '<span style="color:#15803d;font-weight:700;">✔ Hợp lệ</span>' : '<span style="color:#dc2626;font-weight:700;">✖ Không hợp lệ</span>') . '</td><td>' . esc_html((string) $w->order_code) . '</td><td>' . esc_html(DFH_DB::vnd((int) $w->amount_vnd)) . '</td><td><code>' . esc_html(DFH_Engine::generic_status_label((string) $w->processing_status)) . '</code></td><td>' . esc_html((string) $w->error_message) . '</td></tr>';
            }
            if (empty($whs)) {
                echo '<tr><td colspan="8">Chưa có nhật ký Webhook nào.</td></tr>';
            }
            echo '</tbody></table>';

            echo '<h2 style="margin-top:24px;">Nhật Ký Thay Đổi Trạng Thái Thanh Toán</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Thời Gian</th><th>Đơn</th><th>Từ Trạng Thái</th><th>Sang Trạng Thái</th><th>Nguồn</th><th>Ghi Chú</th></tr></thead><tbody>';
            foreach ((array) $logs as $lg) {
                echo '<tr><td>' . esc_html($lg->created_at) . '</td><td>#' . esc_html((string) ($lg->order_code ?: $lg->order_id)) . '</td><td><code>' . esc_html(DFH_Payment_State::label((string) $lg->from_status)) . '</code></td><td><code>' . esc_html(DFH_Payment_State::label((string) $lg->to_status)) . '</code></td><td>' . esc_html($lg->source) . '</td><td>' . esc_html((string) $lg->note) . '</td></tr>';
            }
            echo '</tbody></table></div>';

            return;
        }

        // TAB: CẤU HÌNH 7 CỔNG THANH TOÁN & SANDBOX
        if ($tab === 'gateways') {
            $gwRows = DFH_Gateway_Registry::list_gateway_rows(false);
            $httpsOk = DFH_Gateway_Registry::is_https_active();
            echo '<div class="notice ' . ($httpsOk ? 'notice-success' : 'notice-warning') . '" style="margin-top:14px;"><p><strong>Trạng thái HTTPS:</strong> ' . ($httpsOk ? '✔ Đang bật SSL/HTTPS.' : '⚠ Chưa bật HTTPS — Toàn bộ cổng thanh toán tự động giữ ở chế độ Sandbox cho đến khi có HTTPS, cấu hình hợp lệ và chủ website phê duyệt.') . ' <strong>Secret Keys</strong> chỉ lưu mã hóa AES-256-CBC ở Backend và tuyệt đối không xuất ra HTML/JS/API/Log.</p></div>';

            foreach ($gwRows as $row) {
                $code = (string) $row->gateway_code;
                $adapter = DFH_Gateway_Registry::get_adapter($code);
                if (! $adapter) {
                    continue;
                }
                $pub = DFH_Gateway_Registry::decode_public_config($row);
                $hasSecret = ! empty($row->config_secret_enc);
                $effSbx = DFH_Gateway_Registry::is_effective_sandbox($code, $row);
                $ready = DFH_Gateway_Registry::live_readiness($code, $row);
                $webhookUrl = rest_url('dfh/v1/payments/webhook/' . $code);

                echo '<div style="background:#fff;border:1px solid #dcdcde;padding:16px;margin:14px 0;">';
                echo '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;border-bottom:1px solid #eee;padding-bottom:8px;margin-bottom:12px;">';
                echo '<div><h3 style="margin:0;">' . esc_html($adapter->name()) . ' <code>(' . esc_html($code) . ')</code></h3><small style="color:#646970;">' . esc_html($adapter->description()) . '</small></div>';
                echo '<div>' . ((int) $row->is_enabled === 1 ? '<span style="color:#15803d;font-weight:700;">● ĐANG BẬT</span>' : '<span style="color:#646970;">○ ĐANG TẮT</span>') . ' · <strong>' . ($effSbx ? '<span style="color:#d97706;">CHẾ ĐỘ THỬ NGHIỆM</span>' : '<span style="color:#15803d;">TRỰC TUYẾN</span>') . '</strong></div></div>';

                echo '<p style="font-size:12px;margin:0 0 10px;"><strong>Webhook URL chính thức:</strong> <code>' . esc_html($webhookUrl) . '</code></p>';
                if ($row->last_tested_at) {
                    echo '<p style="font-size:12px;margin:0 0 10px;">Kiểm tra gần nhất (' . esc_html($row->last_tested_at) . '): <span style="color:' . ((int) $row->last_test_ok === 1 ? '#15803d' : '#dc2626') . ';">' . esc_html((string) $row->last_test_message) . '</span></p>';
                }

                echo '<form method="POST">';
                wp_nonce_field('dfh_admin_save_gateway', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="save_gateway"><input type="hidden" name="gateway_code" value="' . esc_attr($code) . '">';
                echo '<p style="display:flex;gap:18px;flex-wrap:wrap;">';
                echo '<label><input type="checkbox" name="is_enabled" value="1" ' . checked(1, (int) $row->is_enabled, false) . '> <strong>Bật phương thức này trên Checkout</strong></label>';
                if ($code !== 'sandbox') {
                    echo '<label><input type="checkbox" name="is_sandbox" value="1" ' . checked(1, (int) $row->is_sandbox, false) . '> Chế độ Sandbox (khuyến nghị giữ bật khi kiểm thử)</label>';
                    echo '<label><input type="checkbox" name="live_approved" value="1" ' . checked(1, (int) $row->live_approved, false) . '> Chủ website phê duyệt giao dịch thật (yêu cầu HTTPS + đủ API Key)</label>';
                }
                echo '</p>';

                echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;">';
                foreach ($adapter->public_config_fields() as $fKey => $fMeta) {
                    echo '<div><label style="display:block;font-size:12px;font-weight:600;">' . esc_html($fMeta['label']) . '</label><input type="text" name="pub_' . esc_attr($fKey) . '" value="' . esc_attr((string) ($pub[$fKey] ?? '')) . '" placeholder="' . esc_attr($fMeta['placeholder']) . '" class="regular-text" style="width:100%;"></div>';
                }
                foreach ($adapter->secret_config_fields() as $fKey => $fMeta) {
                    // TUYỆT ĐỐI KHÔNG xuất giá trị Secret Key cũ vào thuộc tính value HTML
                    echo '<div><label style="display:block;font-size:12px;font-weight:600;">' . esc_html($fMeta['label']) . ' (Mã hóa Backend)</label><input type="password" autocomplete="new-password" name="sec_' . esc_attr($fKey) . '" value="" placeholder="' . esc_attr($hasSecret ? '•••••••• (Đã lưu — để trống để giữ nguyên)' : 'Nhập khóa bí mật mới...') . '" class="regular-text" style="width:100%;"></div>';
                }
                echo '</div>';

                if (! $ready['ready'] && $code !== 'sandbox') {
                    echo '<p style="font-size:11px;color:#b45309;margin:8px 0 0;">Điều kiện mở Live chưa đủ: ' . esc_html(implode(' ', $ready['reasons'])) . '</p>';
                }
                echo '<p style="margin-top:12px;display:flex;gap:8px;"><button type="submit" class="button button-primary">Lưu Cấu Hình ' . esc_html($adapter->name()) . '</button></p></form>';

                echo '<form method="POST" style="margin-top:4px;">';
                wp_nonce_field('dfh_admin_test_gateway', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="test_gateway"><input type="hidden" name="gateway_code" value="' . esc_attr($code) . '">';
                echo '<button type="submit" class="button">Kiểm Tra Kết Nối API (' . esc_html($code) . ')</button></form></div>';
            }
            echo '</div>';

            return;
        }

        // TAB MẶC ĐỊNH: DANH SÁCH GIAO DỊCH + TÌM KIẾM + LỌC + XUẤT CSV
        $search = sanitize_text_field((string) ($_GET['s_order'] ?? ''));
        $fGateway = sanitize_key((string) ($_GET['f_gateway'] ?? ''));
        $fStatus = sanitize_key((string) ($_GET['f_status'] ?? ''));
        $fCustomer = (int) ($_GET['f_customer'] ?? 0);
        $fFrom = sanitize_text_field((string) ($_GET['f_from'] ?? ''));
        $fTo = sanitize_text_field((string) ($_GET['f_to'] ?? ''));

        $where = ['1=1'];
        $params = [];
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(o.order_code LIKE %s OR p.payment_code LIKE %s OR p.reference_code LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($fGateway !== '') {
            $where[] = 'p.gateway = %s';
            $params[] = $fGateway;
        }
        if ($fStatus !== '' && DFH_Payment_State::is_valid($fStatus)) {
            $where[] = 'p.status = %s';
            $params[] = $fStatus;
        }
        if ($fCustomer > 0) {
            $where[] = 'p.customer_id = %d';
            $params[] = $fCustomer;
        }
        if ($fFrom !== '') {
            $where[] = 'p.created_at >= %s';
            $params[] = $fFrom . ' 00:00:00';
        }
        if ($fTo !== '') {
            $where[] = 'p.created_at <= %s';
            $params[] = $fTo . ' 23:59:59';
        }

        $sql = "SELECT p.*, o.order_code, u.user_login FROM {$payTable} p
                LEFT JOIN {$ordTable} o ON o.id = p.order_id
                LEFT JOIN {$wpdb->users} u ON u.ID = p.customer_id
                WHERE " . implode(' AND ', $where) . ' ORDER BY p.id DESC LIMIT 100';
        $payments = ! empty($params) ? $wpdb->get_results($wpdb->prepare($sql, ...$params)) : $wpdb->get_results($sql);

        $exportArgs = ['page' => 'dfh-payments', 'dfh_export_csv' => 'payments', 'f_gateway' => $fGateway, 'f_status' => $fStatus, 'f_from' => $fFrom, 'f_to' => $fTo];
        $exportUrl = wp_nonce_url(add_query_arg($exportArgs, admin_url('admin.php')), 'dfh_export_csv');
        $customers = get_users(['number' => 100, 'fields' => ['ID', 'user_login', 'display_name']]);

        echo '<form method="GET" style="background:#fff;border:1px solid #dcdcde;padding:12px;margin:14px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        echo '<input type="hidden" name="page" value="dfh-payments"><input type="hidden" name="tab" value="transactions">';
        echo '<input type="text" name="s_order" value="' . esc_attr($search) . '" placeholder="Tìm mã đơn / mã GD / ref..." style="width:200px;">';
        echo '<select name="f_gateway"><option value="">-- Tất cả cổng --</option>';
        foreach (DFH_Gateway_Registry::adapters() as $gCode => $gAd) {
            echo '<option value="' . esc_attr($gCode) . '" ' . selected($fGateway, $gCode, false) . '>' . esc_html($gAd->name()) . '</option>';
        }
        echo '</select>';
        echo '<select name="f_status"><option value="">-- Tất cả trạng thái --</option>';
        foreach (DFH_Payment_State::all() as $sKey => $sMeta) {
            echo '<option value="' . esc_attr($sKey) . '" ' . selected($fStatus, $sKey, false) . '>' . esc_html($sMeta['label']) . '</option>';
        }
        echo '</select>';
        echo '<select name="f_customer"><option value="0">-- Tất cả khách --</option>';
        foreach ($customers as $cu) {
            echo '<option value="' . (int) $cu->ID . '" ' . selected($fCustomer, (int) $cu->ID, false) . '>' . esc_html($cu->user_login) . '</option>';
        }
        echo '</select>';
        echo '<input type="date" name="f_from" value="' . esc_attr($fFrom) . '" title="Từ ngày">';
        echo '<input type="date" name="f_to" value="' . esc_attr($fTo) . '" title="Đến ngày">';
        echo '<button class="button button-primary">Lọc</button>';
        echo '<a href="' . esc_url($baseUrl) . '" class="button">Đặt lại</a>';
        echo '<a href="' . esc_url($exportUrl) . '" class="button button-secondary" style="margin-left:auto;">⬇ Xuất CSV Thanh Toán</a></form>';

        echo '<table class="widefat striped"><thead><tr><th>Mã Giao Dịch / Ref</th><th>Đơn Hàng</th><th>Khách Hàng</th><th>Cổng</th><th>Số Tiền / Hoàn</th><th>Trạng Thái</th><th>Cờ Đối Soát</th><th>Thời Gian</th><th>Chi Tiết</th></tr></thead><tbody>';
        foreach ((array) $payments as $p) {
            $detailUrl = add_query_arg(['tab' => 'detail', 'payment_id' => (int) $p->id], $baseUrl);
            echo '<tr><td><code><strong>' . esc_html($p->payment_code) . '</strong></code><br><small>' . esc_html((string) ($p->reference_code ?: '—')) . '</small></td>';
            echo '<td>#' . esc_html((string) ($p->order_code ?: $p->order_id)) . '</td>';
            echo '<td>' . esc_html((string) ($p->user_login ?: ('#' . $p->customer_id))) . '</td>';
            echo '<td>' . esc_html(DFH_Engine::generic_status_label((string) $p->gateway)) . ((int) $p->is_sandbox === 1 ? ' <small>(Thử nghiệm)</small>' : '') . '</td>';
            echo '<td><strong>' . esc_html(DFH_DB::vnd((int) $p->amount_vnd)) . '</strong>' . ((int) $p->refunded_amount_vnd > 0 ? '<br><small style="color:#6d28d9;">Hoàn: -' . esc_html(DFH_DB::vnd((int) $p->refunded_amount_vnd)) . '</small>' : '') . '</td>';
            echo '<td>' . DFH_Payment_State::admin_badge_html((string) $p->status) . '</td>';
            echo '<td>' . (! empty($p->anomaly_flag) ? '<span style="color:#dc2626;font-weight:700;">⚠ ' . esc_html((string) $p->anomaly_flag) . '</span>' : ($p->reconciled_at ? '<span style="color:#15803d;">✔ Đã đối soát</span>' : '—')) . '</td>';
            echo '<td>' . esc_html((string) ($p->paid_at ?: $p->created_at)) . '</td>';
            echo '<td><a href="' . esc_url($detailUrl) . '" class="button button-small">Chi Tiết / Đối Soát</a></td></tr>';
        }
        if (empty($payments)) {
            echo '<tr><td colspan="9">Không có giao dịch nào khớp điều kiện lọc.</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function page_finance(): void
    {
        global $wpdb;
        $earnings = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('earnings') . ' ORDER BY id DESC LIMIT 40');
        $payouts = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('payouts') . ' ORDER BY id DESC LIMIT 40');
        $exportUrl = wp_nonce_url(admin_url('admin.php?page=dfh-finance&dfh_export_csv=earnings'), 'dfh_export_csv');
        echo '<div class="wrap"><h1 style="display:flex;justify-content:space-between;align-items:center;"><span>Thu Nhập, Hoa Hồng &amp; Rút Tiền (Chế Độ Thử Nghiệm)</span><a href="' . esc_url($exportUrl) . '" class="button button-secondary">⬇ Xuất CSV Thu Nhập</a></h1>';
        self::render_notice();
        echo '<h2>Sổ Cái Thu Nhập Hộ Tống</h2><table class="widefat striped"><thead><tr><th>ID</th><th>Đơn</th><th>Mã Hộ Tống</th><th>Phí Sàn</th><th>Thực Nhận</th><th>Trạng Thái</th><th>Quyết Toán</th></tr></thead><tbody>';
        foreach ($earnings as $e) {
            echo '<tr><td>#' . (int) $e->id . '</td><td>#' . (int) $e->order_id . '</td><td>#' . (int) $e->escort_id . '</td><td>-' . esc_html(DFH_DB::vnd((int) $e->platform_fee_vnd)) . '</td><td><strong>' . esc_html(DFH_DB::vnd((int) $e->net_earning_vnd)) . '</strong></td><td>' . esc_html(DFH_Engine::generic_status_label((string) $e->status)) . '</td><td>';
            if ($e->status === 'pending') {
                echo '<form method="POST">';
                wp_nonce_field('dfh_admin_release_earning', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="release_earning"><input type="hidden" name="earning_id" value="' . (int) $e->id . '"><button class="button button-small button-primary">Duyệt Ví</button></form>';
            } else {
                echo 'Đã duyệt';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><h2 style="margin-top:24px;">Yêu Cầu Rút Tiền (Chế Độ Thử Nghiệm)</h2><table class="widefat striped"><thead><tr><th>Mã Rút Tiền</th><th>Mã Hộ Tống</th><th>Số Tiền</th><th>Trạng Thái / Tham Chiếu</th><th>Thao Tác</th></tr></thead><tbody>';
        foreach ($payouts as $p) {
            echo '<tr><td><code>' . esc_html($p->payout_code) . '</code></td><td>#' . (int) $p->escort_id . '</td><td><strong>' . esc_html(DFH_DB::vnd((int) $p->amount_vnd)) . '</strong></td><td>' . esc_html(DFH_Engine::generic_status_label((string) $p->status)) . ($p->transfer_ref ? ' · ' . esc_html($p->transfer_ref) : '') . '</td><td>';
            if (in_array($p->status, ['pending', 'approved'], true)) {
                echo '<form method="POST" style="display:flex;gap:4px;">';
                wp_nonce_field('dfh_admin_decide_payout', '_dfh_admin_nonce');
                echo '<input type="hidden" name="dfh_admin_action" value="decide_payout"><input type="hidden" name="payout_id" value="' . (int) $p->id . '">';
                echo '<button name="decision" value="paid_sandbox" class="button button-small button-primary">Giải Ngân Thử Nghiệm</button>';
                echo '<button name="decision" value="reject" class="button button-small">Từ Chối Hoàn Ví</button></form>';
            } else {
                echo 'Đã chốt';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function page_support(): void
    {
        global $wpdb;
        $tickets = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('tickets') . ' ORDER BY id DESC LIMIT 40');
        echo '<div class="wrap"><h1>Hỗ Trợ Khách Hàng &amp; Yêu Cầu Hỗ Trợ</h1>';
        self::render_notice();
        echo '<table class="widefat striped"><thead><tr><th>Mã Yêu Cầu</th><th>Chủ Đề</th><th>Trạng Thái</th><th>Phản Hồi / Ghi Chú Nội Bộ</th></tr></thead><tbody>';
        foreach ($tickets as $t) {
            echo '<tr><td><code>' . esc_html($t->ticket_code) . '</code></td><td><strong>' . esc_html($t->subject) . '</strong><br><small>' . esc_html($t->description) . '</small></td><td>' . esc_html(DFH_Engine::generic_status_label((string) $t->status)) . '</td><td>';
            echo '<form method="POST" style="display:flex;gap:4px;flex-wrap:wrap;align-items:center;">';
            wp_nonce_field('dfh_admin_reply_ticket', '_dfh_admin_nonce');
            echo '<input type="hidden" name="dfh_admin_action" value="reply_ticket"><input type="hidden" name="ticket_id" value="' . (int) $t->id . '">';
            echo '<input type="text" name="body" required placeholder="Nhập phản hồi..." style="width:200px;">';
            echo '<select name="status"><option value="in_review">Đang xử lý</option><option value="waiting_user">Chờ khách</option><option value="resolved">Đã giải quyết</option><option value="closed">Đóng</option></select>';
            echo '<label><input type="checkbox" name="is_internal" value="1"> Nội bộ</label><button class="button button-small button-primary">Gửi</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function page_settings(): void
    {
        global $wpdb;
        $uid = get_current_user_id();
        $tab = sanitize_key((string) ($_GET['tab'] ?? 'general'));
        if (! in_array($tab, ['general', 'reset'], true)) {
            $tab = 'general';
        }
        $baseUrl = admin_url('admin.php?page=dfh-settings');
        $s = get_option('dfh_settings', []);
        if (! is_array($s)) {
            $s = [];
        }
        $tierFees = is_array($s['tier_surcharges'] ?? null) ? $s['tier_surcharges'] : [];
        $is2fa = DFH_Roles_Auth::is_admin_2fa_enabled($uid);
        $is2faVerified = DFH_Roles_Auth::is_admin_2fa_verified($uid);

        echo '<div class="wrap"><h1>Cài Đặt Hệ Thống · TIER · Tự Động Nhận Đơn · 2FA &amp; Đặt Lại Dữ Liệu</h1>';
        self::render_notice();

        echo '<h2 class="nav-tab-wrapper" style="margin-bottom:16px;">';
        echo '<a href="' . esc_url(add_query_arg('tab', 'general', $baseUrl)) . '" class="nav-tab ' . ($tab === 'general' ? 'nav-tab-active' : '') . '">Cấu Hình Chung, TIER &amp; 2FA</a>';
        echo '<a href="' . esc_url(add_query_arg('tab', 'reset', $baseUrl)) . '" class="nav-tab ' . ($tab === 'reset' ? 'nav-tab-active' : '') . '" style="color:#b91c1c;">⚠ Đặt Lại Dữ Liệu</a>';
        echo '</h2>';

        if ($tab === 'reset') {
            $scopes = DFH_Reset::scopes();
            $counts = DFH_Reset::preview_counts();
            $liveProtected = count(DFH_Reset::get_live_order_ids());
            $resetLogs = (array) $wpdb->get_results("SELECT * FROM " . DFH_DB::table('audit_logs') . " WHERE action = 'admin.data.reset' ORDER BY id DESC LIMIT 10");
            $testScopes = array_filter($scopes, static fn (array $m): bool => ($m['group'] ?? 'test_data') === 'test_data');
            $optScopes = array_filter($scopes, static fn (array $m): bool => ($m['group'] ?? '') === 'optional');
            ?>
            <div style="background:#fff;border:2px solid #dc2626;padding:20px;max-width:980px;">
                <h2 style="margin-top:0;color:#b91c1c;">⚠ Đặt Lại Dữ Liệu Website (Sao Lưu Tự Động &amp; Giao Dịch InnoDB An Toàn)</h2>
                <p>Chọn các hạng mục dữ liệu cần dọn dẹp. Hệ thống sẽ <strong>tự động sao lưu SQL Database</strong> vào <code>wp-content/uploads/dfh-backups/</code> trước khi xóa và thực thi trong <strong>InnoDB Transaction</strong> (tự động hoàn tác nếu phát sinh lỗi).</p>

                <div style="background:#f0fdf4;border:1px solid #16a34a;padding:12px 14px;margin:14px 0;font-size:13px;">
                    <strong style="color:#15803d;">✔ BẢO VỆ DỮ LIỆU TUYỆT ĐỐI — KHÔNG BAO GIỜ XÓA:</strong>
                    <ul style="margin:6px 0 0 18px;list-style:disc;">
                        <li>Tài khoản <strong>Quản trị viên (Admin)</strong>, Theme, Plugin và toàn bộ cấu trúc bảng Database.</li>
                        <li>Danh mục dịch vụ, gói dịch vụ, bảng giá, vật phẩm <strong>Mua Đồ</strong>, chương Safe Box 3×3 và hình ảnh.</li>
                        <li>Cấu hình 7 cổng thanh toán, khóa bí mật, <strong>API Key AI</strong>, kho câu hỏi FAQ và cấu hình bảo mật 2FA.</li>
                        <li>Toàn bộ <strong>giao dịch thật &amp; chứng từ tài chính</strong> (<code>is_sandbox = 0</code> — hiện có <strong><?php echo (int) $liveProtected; ?></strong> đơn giao dịch thật được bảo vệ) và <strong>Nhật ký thao tác</strong>.</li>
                    </ul>
                </div>

                <?php if ($is2fa && ! $is2faVerified) : ?>
                    <div class="notice notice-error inline"><p><strong>Yêu cầu bảo mật 2FA:</strong> Vui lòng <a href="<?php echo esc_url(admin_url('admin.php?page=dfh-2fa')); ?>">xác thực bảo mật 2FA</a> trước khi đặt lại dữ liệu.</p></div>
                <?php elseif (! $is2fa) : ?>
                    <div class="notice notice-warning inline"><p><strong>Khuyến nghị:</strong> Bạn nên kích hoạt <a href="<?php echo esc_url($baseUrl); ?>">bảo mật 2FA</a> để tăng cường an toàn cho thao tác đặt lại dữ liệu.</p></div>
                <?php endif; ?>

                <form method="POST" id="dfh-reset-form">
                    <?php wp_nonce_field('dfh_admin_execute_reset_data', '_dfh_admin_nonce'); ?>
                    <input type="hidden" name="dfh_admin_action" value="execute_reset_data">

                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px;">
                        <button type="button" id="dfh-btn-select-test" class="button button-secondary" style="font-weight:700;">CHỌN TẤT CẢ DỮ LIỆU THỬ NGHIỆM (<?php echo count($testScopes); ?> mục)</button>
                        <button type="button" id="dfh-btn-deselect-all" class="button">Bỏ chọn tất cả</button>
                        <span style="margin-left:auto;font-size:13px;background:#fff7ed;border:1px solid #fb923c;padding:5px 10px;color:#9a3412;">
                            Đã chọn: <strong id="dfh-reset-sel-count">0</strong> mục · Dự kiến xóa/đặt lại: <strong id="dfh-reset-rec-total">0</strong> bản ghi
                        </span>
                    </div>

                    <h3 style="margin:12px 0 6px;color:#1e293b;">1. Dữ Liệu Thử Nghiệm (An Toàn Khi Chuyển Sang Vận Hành Chính Thức)</h3>
                    <table class="widefat striped" style="margin-bottom:16px;">
                        <thead><tr><th style="width:36px;">Chọn</th><th>Hạng mục dữ liệu thử nghiệm</th><th style="width:160px;text-align:right;">Số bản ghi sẽ xóa</th></tr></thead>
                        <tbody>
                        <?php foreach ($testScopes as $sk => $sm) :
                            $cnt = (int) ($counts[$sk] ?? 0);
                            ?>
                            <tr>
                                <td><input type="checkbox" class="dfh-reset-cb" data-group="test_data" data-count="<?php echo $cnt; ?>" name="reset_scopes[]" value="<?php echo esc_attr($sk); ?>"></td>
                                <td><strong><?php echo esc_html($sm['label']); ?></strong><br><small style="color:#646970;"><?php echo esc_html($sm['description']); ?></small></td>
                                <td style="text-align:right;font-family:monospace;font-weight:700;font-size:14px;"><?php echo number_format($cnt, 0, ',', '.'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <h3 style="margin:12px 0 6px;color:#b91c1c;">2. Tùy Chọn Nâng Cao (Tài Khoản &amp; Lịch Làm Việc Hộ Tống — Không Tự Động Tích)</h3>
                    <table class="widefat striped" style="margin-bottom:16px;border-color:#fca5a5;">
                        <thead><tr><th style="width:36px;">Chọn</th><th>Tùy chọn nâng cao (bảo vệ tuyệt đối tài khoản Admin &amp; tài khoản có giao dịch thật)</th><th style="width:160px;text-align:right;">Số bản ghi sẽ xóa</th></tr></thead>
                        <tbody>
                        <?php foreach ($optScopes as $sk => $sm) :
                            $cnt = (int) ($counts[$sk] ?? 0);
                            ?>
                            <tr>
                                <td><input type="checkbox" class="dfh-reset-cb" data-group="optional" data-count="<?php echo $cnt; ?>" name="reset_scopes[]" value="<?php echo esc_attr($sk); ?>"></td>
                                <td><strong style="color:#991b1b;"><?php echo esc_html($sm['label']); ?></strong><br><small style="color:#646970;"><?php echo esc_html($sm['description']); ?></small></td>
                                <td style="text-align:right;font-family:monospace;font-weight:700;font-size:14px;color:#991b1b;"><?php echo number_format($cnt, 0, ',', '.'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div style="background:#fef2f2;border:1px solid #fca5a5;padding:14px;">
                        <p style="margin-top:0;"><label><input type="checkbox" name="confirm_backup" value="1" required> <strong>Tôi xác nhận hệ thống sẽ tự động sao lưu SQL Database trước khi đặt lại dữ liệu.</strong></label></p>
                        <p><label><strong>Nhập chính xác chữ <code>RESET</code> (viết hoa) để xác nhận *:</strong><br>
                            <input type="text" name="confirm_reset_word" id="dfh-reset-word" required pattern="RESET" placeholder="Nhập RESET" style="width:220px;margin-top:4px;font-weight:700;letter-spacing:1px;">
                        </label></p>
                        <p style="margin-bottom:0;">
                            <button type="submit" class="button button-primary" style="background:#dc2626;border-color:#b91c1c;font-weight:700;padding:4px 18px;" <?php disabled($is2fa && ! $is2faVerified); ?>>ĐẶT LẠI DỮ LIỆU</button>
                        </p>
                    </div>
                </form>

                <?php if (! empty($resetLogs)) : ?>
                    <h3 style="margin-top:22px;">Nhật Ký Thao Tác Đặt Lại Dữ Liệu Gần Đây</h3>
                    <table class="widefat striped">
                        <thead><tr><th>Thời gian</th><th>Quản trị viên</th><th>Chi tiết &amp; Bản sao lưu</th></tr></thead>
                        <tbody>
                        <?php foreach ($resetLogs as $rl) : ?>
                            <tr>
                                <td><?php echo esc_html((string) $rl->created_at); ?></td>
                                <td>#<?php echo (int) $rl->actor_id; ?></td>
                                <td><?php echo esc_html((string) $rl->reason); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <script>
            (function(){
                var cbs = document.querySelectorAll('.dfh-reset-cb');
                var selEl = document.getElementById('dfh-reset-sel-count');
                var totEl = document.getElementById('dfh-reset-rec-total');
                var btnAll = document.getElementById('dfh-btn-select-test');
                var btnNone = document.getElementById('dfh-btn-deselect-all');
                var form = document.getElementById('dfh-reset-form');
                function updateSummary(){
                    var s = 0, t = 0;
                    cbs.forEach(function(cb){
                        if (cb.checked) {
                            s += 1;
                            t += parseInt(cb.getAttribute('data-count') || '0', 10);
                        }
                    });
                    if (selEl) selEl.textContent = String(s);
                    if (totEl) totEl.textContent = t.toLocaleString('vi-VN');
                    return { selected: s, total: t };
                }
                cbs.forEach(function(cb){ cb.addEventListener('change', updateSummary); });
                if (btnAll) {
                    btnAll.addEventListener('click', function(){
                        cbs.forEach(function(cb){
                            if (cb.getAttribute('data-group') === 'test_data') cb.checked = true;
                        });
                        updateSummary();
                    });
                }
                if (btnNone) {
                    btnNone.addEventListener('click', function(){
                        cbs.forEach(function(cb){ cb.checked = false; });
                        updateSummary();
                    });
                }
                if (form) {
                    form.addEventListener('submit', function(e){
                        var st = updateSummary();
                        if (st.selected === 0) {
                            e.preventDefault();
                            alert('Vui lòng chọn ít nhất một hạng mục dữ liệu cần đặt lại.');
                            return;
                        }
                        var word = (document.getElementById('dfh-reset-word') || {}).value || '';
                        if (word.trim() !== 'RESET') {
                            e.preventDefault();
                            alert('Bạn phải nhập chính xác chữ RESET (viết hoa) để xác nhận.');
                            return;
                        }
                        var msg = 'Xác nhận sao lưu Database và ĐẶT LẠI DỮ LIỆU cho ' + st.selected + ' hạng mục (dự kiến ' + st.total.toLocaleString('vi-VN') + ' bản ghi)?\n\nLưu ý: Tài khoản Admin, Theme/Plugin, dịch vụ, bảng giá, vật phẩm, cấu hình thanh toán, API Key AI và giao dịch thật sẽ được bảo vệ tuyệt đối.';
                        if (!window.confirm(msg)) {
                            e.preventDefault();
                        }
                    });
                }
                updateSummary();
            })();
            </script>
            </div>
            <?php
            return;
        }

        $pendingSecret = '';
        if (! $is2fa) {
            $pendingSecret = (string) get_user_meta($uid, 'dfh_2fa_pending_secret', true);
            if ($pendingSecret === '') {
                $pendingSecret = DFH_TOTP::generate_secret();
                update_user_meta($uid, 'dfh_2fa_pending_secret', $pendingSecret);
            }
        }
        $recoveryOnce = get_transient('dfh_2fa_recovery_once_' . $uid);
        if ($recoveryOnce) {
            delete_transient('dfh_2fa_recovery_once_' . $uid);
        }
        $audits = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('audit_logs') . ' ORDER BY id DESC LIMIT 15');

        if (is_array($recoveryOnce)) {
            echo '<div class="notice notice-warning"><p><strong>LƯU NGAY 8 RECOVERY KEYS (CHỈ HIỂN THỊ 1 LẦN):</strong><br><code>' . esc_html(implode(' · ', $recoveryOnce)) . '</code></p></div>';
        }
        ?>
        <form method="POST" style="background:#fff;padding:16px;border:1px solid #dcdcde;max-width:780px;margin-bottom:20px;">
            <?php wp_nonce_field('dfh_admin_save_settings', '_dfh_admin_nonce'); ?>
            <input type="hidden" name="dfh_admin_action" value="save_settings">
            <h2>Cấu Hình Vận Hành, Tự Động Nhận Đơn &amp; Phụ Phí TIER (VNĐ · Giờ Việt Nam)</h2>
            <table class="form-table">
                <tr><th>Hoa hồng sàn (%)</th><td><input type="number" step="0.5" name="commission_rate" value="<?php echo esc_attr((string) ($s['commission_rate'] ?? 15)); ?>"></td></tr>
                <tr><th>Thời gian giữ lịch (phút)</th><td><input type="number" min="1" max="60" name="hold_minutes" value="<?php echo esc_attr((string) DFH_Engine::get_hold_minutes()); ?>"> <span class="description">Mặc định <strong>5 phút (300 giây)</strong>.</span></td></tr>
                <tr><th>Khung chia lịch đặt (phút)</th><td>
                    <?php $curInterval = DFH_Calendar::get_slot_interval(); ?>
                    <select name="slot_interval_minutes">
                        <option value="15" <?php selected($curInterval, 15); ?>>15 phút (96 khung/ngày)</option>
                        <option value="30" <?php selected($curInterval, 30); ?>>30 phút (48 khung/ngày — Mặc định)</option>
                        <option value="60" <?php selected($curInterval, 60); ?>>60 phút (24 khung/ngày)</option>
                    </select>
                </td></tr>
                <tr><th>Tự động nhận đơn</th><td><label><input type="checkbox" name="auto_accept_enabled" value="1" <?php checked(DFH_Escorts::is_global_auto_accept_enabled()); ?>> Bật tự động phân công công bằng cho Hộ tống khi đơn xác nhận thanh toán (nếu tắt hoặc không đủ Hộ tống phù hợp, đơn chuyển sang Chờ phân công và báo Quản trị viên)</label></td></tr>
                <tr><th>Phụ phí TIER-S (VNĐ/giờ)</th><td><input type="number" min="0" step="10000" name="tier_s_surcharge_vnd" value="<?php echo (int) ($tierFees[DFH_Escorts::TIER_S] ?? 0); ?>"> <span class="description">Mặc định <code>0₫</code> — không tự động tăng giá nếu Quản trị viên chưa cấu hình.</span></td></tr>
                <tr><th>Phụ phí TIER-A (VNĐ/giờ)</th><td><input type="number" min="0" step="10000" name="tier_a_surcharge_vnd" value="<?php echo (int) ($tierFees[DFH_Escorts::TIER_A] ?? 0); ?>"></td></tr>
                <tr><th>Phụ phí TIER-B (VNĐ/giờ)</th><td><input type="number" min="0" step="10000" name="tier_b_surcharge_vnd" value="<?php echo (int) ($tierFees[DFH_Escorts::TIER_B] ?? 0); ?>"></td></tr>
                <tr><th>Mức rút tối thiểu (VNĐ)</th><td><input type="number" name="min_payout_vnd" value="<?php echo esc_attr((string) ($s['min_payout_vnd'] ?? 100000)); ?>"></td></tr>
                <tr><th>Chế độ thử nghiệm Thanh toán / Rút tiền</th><td><label><input type="checkbox" name="sandbox_enabled" value="1" <?php checked(! empty($s['sandbox_enabled'])); ?>> Bật chế độ thử nghiệm (không giao dịch tiền thật)</label></td></tr>
                <tr><th>Liên kết Discord</th><td><input type="url" name="discord_url" class="regular-text" value="<?php echo esc_attr((string) ($s['discord_url'] ?? '')); ?>"></td></tr>
                <tr><th>Liên kết Telegram</th><td><input type="url" name="telegram_url" class="regular-text" value="<?php echo esc_attr((string) ($s['telegram_url'] ?? '')); ?>"></td></tr>
                <tr><th>Hotline hỗ trợ</th><td><input type="text" name="support_hotline" value="<?php echo esc_attr((string) ($s['support_hotline'] ?? '')); ?>"></td></tr>
                <tr><th>Giờ hỗ trợ</th><td><input type="text" name="support_hours" value="<?php echo esc_attr((string) ($s['support_hours'] ?? '24/7 (Giờ Việt Nam)')); ?>"></td></tr>
            </table>
            <p><button class="button button-primary">Lưu Cài Đặt</button> <a href="<?php echo esc_url(admin_url('customize.php')); ?>" class="button">Tùy Chỉnh Giao Diện</a> <a href="<?php echo esc_url(add_query_arg('tab', 'reset', $baseUrl)); ?>" class="button" style="color:#b91c1c;border-color:#dc2626;">Mở Công Cụ Đặt Lại Dữ Liệu</a></p>
        </form>

        <div style="background:#fff;padding:16px;border:1px solid #dcdcde;max-width:780px;margin-bottom:20px;">
            <h2>Bảo Mật Admin 2FA TOTP (RFC 6238)</h2>
            <?php if ($is2fa) : ?>
                <p style="color:#15803d;font-weight:700;">✔ Tài khoản Admin của bạn đã bật bảo mật 2FA TOTP (secret mã hóa AES-256-CBC, Recovery Keys băm an toàn).</p>
            <?php else : ?>
                <p>Nhập khóa bí mật vào Google Authenticator / Authy: <code><?php echo esc_html($pendingSecret); ?></code></p>
                <form method="POST">
                    <?php wp_nonce_field('dfh_admin_enable_2fa', '_dfh_admin_nonce'); ?>
                    <input type="hidden" name="dfh_admin_action" value="enable_2fa">
                    <input type="text" name="totp_code" required maxlength="6" placeholder="Nhập mã 6 số để kích hoạt">
                    <button class="button button-primary">Kích Hoạt 2FA TOTP</button>
                </form>
            <?php endif; ?>
        </div>

        <h2>Nhật Ký Audit Log Gần Đây</h2>
        <table class="widefat striped"><thead><tr><th>Thời gian</th><th>Hành động</th><th>Đối tượng</th><th>Lý do</th></tr></thead><tbody>
        <?php foreach ($audits as $a) : ?>
            <tr><td><?php echo esc_html($a->created_at); ?></td><td><code><?php echo esc_html($a->action); ?></code></td><td><?php echo esc_html(($a->target_type ?: '-') . ' #' . ($a->target_id ?: '-')); ?></td><td><?php echo esc_html((string) $a->reason); ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php
    }

    public static function page_2fa_verify(): void
    {
        echo '<div class="wrap"><h1>Xác Thực Bảo Mật Admin 2FA (TOTP)</h1>';
        self::render_notice();
        echo '<form method="POST" style="background:#fff;padding:20px;border:1px solid #dcdcde;max-width:420px;">';
        wp_nonce_field('dfh_admin_verify_2fa', '_dfh_admin_nonce');
        echo '<input type="hidden" name="dfh_admin_action" value="verify_2fa">';
        echo '<p>Nhập mã TOTP 6 chữ số hoặc 1 Recovery Key để truy cập trung tâm quản trị Delta Force Hub:</p>';
        echo '<p><input type="text" name="totp_code" required autofocus style="width:100%;font-size:18px;padding:6px;" placeholder="000000 hoặc XXXX-XXXX"></p>';
        echo '<p><button class="button button-primary">Xác Thực 2FA</button></p></form></div>';
    }
}
