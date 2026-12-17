<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Hệ thống AI Tự Động Tìm Tin, Tổng Hợp Đa Nguồn, Chống Trùng Lặp 5 Tầng & Đăng Bản Tin Delta Force (v3.1.0).
 *
 * Nguyên tắc cốt lõi:
 * - Lịch tự động 2 lượt/ngày vào 08:00 và 16:00 giờ Việt Nam (Asia/Ho_Chi_Minh) qua WP-Cron + Hosting Cron TENTEN (chạy 24/7 không phụ thuộc Antigravity).
 * - Ưu tiên chất lượng và tính mới, KHÔNG chạy theo số lượng 2 tin/ngày: nếu không có tin mới đủ khác biệt thì bỏ qua lượt đăng, tuyệt đối không bịa tin hay tạo bài cho đủ số lượng.
 * - Tự tìm tin xác thực từ Steam Official Announcements (AppID 2507950), trang chủ Delta Force (playdeltaforce.com / Garena) và Google News RSS từ các trang tin game uy tín.
 * - Gom cụm nhiều nguồn cùng nói về 1 sự kiện thành 1 bản tin tổng hợp duy nhất.
 * - Kiểm tra trùng lặp 5 tầng với TOÀN BỘ bản tin cũ trong website (nguồn tin, tiêu đề, dấu vết sự kiện, ngày cập nhật, nội dung n-gram) + lưu dấu vết sự kiện & nguồn đã dùng.
 * - Nếu tin mới chỉ cập nhật tin cũ, chỉ đăng khi có thông tin mới đáng kể (mới hơn >= 48 giờ, có thực thể/sự kiện mới và vượt kiểm định mức độ mới từ AI); nếu không thì bỏ qua.
 * - Tự tối ưu SEO (Tiêu đề, Từ khóa chính/phụ, Meta Description 140–160 ký tự, URL không dấu, H1/H2/H3, Tags, Danh mục, Schema JSON-LD, Ảnh đại diện hợp lệ bản quyền WebP + ALT, Nguồn tin & Ngày đăng) và đăng trực tiếp trạng thái Published.
 * - Giữ nguyên toàn bộ bản tin cũ; không sửa đổi dịch vụ, tài khoản hay đơn hàng; không lộ API Key.
 */
final class DFH_News_Auto_Publisher
{
    public const CRON_HOOK = 'dfh_news_auto_publish_event';
    public const OPTION_SETTINGS = 'dfh_news_auto_publisher_settings';
    public const OPTION_LOGS = 'dfh_news_auto_publisher_logs';
    public const OPTION_CRON_TOKEN = 'dfh_news_auto_cron_token';
    public const OPTION_LAST_RUN = 'dfh_news_auto_last_run';
    public const OPTION_EVENT_REGISTRY = 'dfh_news_auto_event_registry';
    public const OPTION_MIGRATED_310 = 'dfh_news_auto_migrated_v310';
    public const LOCK_TRANSIENT = 'dfh_news_auto_publish_lock';
    public const STEAM_APP_ID = 2507950;

    public static function init(): void
    {
        add_filter('cron_schedules', [self::class, 'register_cron_schedule']);
        add_action('init', [self::class, 'maybe_migrate_settings'], 20);
        add_action('init', [self::class, 'ensure_cron_scheduled'], 30);
        add_action(self::CRON_HOOK, [self::class, 'run_scheduled_tick']);
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
    }

    /**
     * Đồng bộ lịch mặc định mới 08:00 & 16:00 (giờ VN) và chế độ chống trùng lặp nghiêm ngặt (không tạo tin dự phòng cho đủ số lượng) khi nâng cấp lên v3.1.0.
     */
    public static function maybe_migrate_settings(): void
    {
        if (get_option(self::OPTION_MIGRATED_310, '') === '1') {
            return;
        }
        $saved = get_option(self::OPTION_SETTINGS, null);
        if (is_array($saved)) {
            if (($saved['slot_1_time'] ?? '') === '09:00' && ($saved['slot_2_time'] ?? '') === '20:00') {
                $saved['slot_1_time'] = '08:00';
                $saved['slot_2_time'] = '16:00';
            }
            $saved['strict_quality_skip'] = true;
            $saved['fallback_to_guide'] = false;
            update_option(self::OPTION_SETTINGS, $saved, false);
        }
        update_option(self::OPTION_MIGRATED_310, '1', false);
    }

    /**
     * @param  array<string, array{interval: int, display: string}>  $schedules
     * @return array<string, array{interval: int, display: string}>
     */
    public static function register_cron_schedule(array $schedules): array
    {
        if (! isset($schedules['dfh_every_30_minutes'])) {
            $schedules['dfh_every_30_minutes'] = [
                'interval' => 1800,
                'display' => 'Mỗi 30 phút (Delta Force Auto News Publisher)',
            ];
        }

        return $schedules;
    }

    public static function ensure_cron_scheduled(): void
    {
        $cfg = self::get_settings();
        if (! empty($cfg['enabled'])) {
            if (! wp_next_scheduled(self::CRON_HOOK)) {
                wp_schedule_event(time() + 180, 'dfh_every_30_minutes', self::CRON_HOOK);
            }
        } elseif (wp_next_scheduled(self::CRON_HOOK)) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
    }

    public static function clear_cron(): void
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
        delete_transient(self::LOCK_TRANSIENT);
    }

    /**
     * @return array<string, mixed>
     */
    public static function default_settings(): array
    {
        return [
            'enabled' => true,
            'posts_per_day' => 2,
            'slot_1_time' => '08:00',
            'slot_2_time' => '16:00',
            'freshness_days' => 14,
            'strict_quality_skip' => true,
            'fallback_to_guide' => false,
            'source_steam_official' => true,
            'source_official_site' => true,
            'source_trusted_gaming' => true,
            'auto_purge_cache' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function get_settings(): array
    {
        $saved = get_option(self::OPTION_SETTINGS, []);
        if (! is_array($saved)) {
            $saved = [];
        }

        return array_merge(self::default_settings(), $saved);
    }

    public static function get_cron_token(): string
    {
        $tok = (string) get_option(self::OPTION_CRON_TOKEN, '');
        if (strlen($tok) < 32) {
            $tok = wp_generate_password(48, false, false);
            update_option(self::OPTION_CRON_TOKEN, $tok, false);
        }

        return $tok;
    }

    public static function rotate_cron_token(int $adminId = 0): string
    {
        $tok = wp_generate_password(48, false, false);
        update_option(self::OPTION_CRON_TOKEN, $tok, false);
        if ($adminId > 0 && class_exists('DFH_DB')) {
            DFH_DB::audit($adminId, 'admin.news_auto.rotate_token', 'news_auto', null, 'Tạo lại token bảo mật Hosting Cron đăng bản tin tự động');
        }

        return $tok;
    }

    /**
     * Lưu cấu hình tự động đăng bản tin từ trang Admin.
     *
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, message: string}
     */
    public static function save_settings_from_admin(array $post, int $adminId): array
    {
        $enabled = ! empty($post['auto_enabled']);
        $perDay = max(1, min(4, (int) ($post['auto_posts_per_day'] ?? 2)));
        $slot1 = self::sanitize_hhmm((string) ($post['auto_slot_1'] ?? '08:00'), '08:00');
        $slot2 = self::sanitize_hhmm((string) ($post['auto_slot_2'] ?? '16:00'), '16:00');
        $freshDays = max(3, min(30, (int) ($post['auto_freshness_days'] ?? 14)));

        $updated = [
            'enabled' => $enabled,
            'posts_per_day' => $perDay,
            'slot_1_time' => $slot1,
            'slot_2_time' => $slot2,
            'freshness_days' => $freshDays,
            'strict_quality_skip' => true,
            'fallback_to_guide' => false,
            'source_steam_official' => ! empty($post['auto_src_steam']),
            'source_official_site' => ! empty($post['auto_src_official']),
            'source_trusted_gaming' => ! empty($post['auto_src_gaming']),
            'auto_purge_cache' => ! empty($post['auto_purge_cache']),
        ];

        update_option(self::OPTION_SETTINGS, $updated, false);
        self::ensure_cron_scheduled();

        if ($adminId > 0 && class_exists('DFH_DB')) {
            DFH_DB::audit($adminId, 'admin.news_auto.settings_saved', 'news_auto', null, 'Cập nhật lịch tự động đăng bản tin (' . ($enabled ? 'BẬT' : 'TẮT') . ', tối đa ' . $perDay . ' tin/ngày lúc ' . $slot1 . ' & ' . $slot2 . ' giờ VN)');
        }

        return [
            'ok' => true,
            'message' => 'Đã lưu cấu hình Tự động tạo & đăng bản tin (' . ($enabled ? 'Đang bật — tối đa ' . $perDay . ' tin/ngày lúc ' . $slot1 . ' & ' . $slot2 . ' giờ VN, bỏ qua nếu không có tin mới đủ khác biệt' : 'Đang tạm tắt') . ').',
        ];
    }

    private static function sanitize_hhmm(string $val, string $fallback): string
    {
        $val = trim($val);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $val)) {
            return $val;
        }

        return $fallback;
    }

    /**
     * Endpoint REST dành cho Cron Job trên Hosting TENTEN (hoạt động 24/7 kể cả khi không mở Antigravity / không có lượt truy cập).
     */
    public static function register_rest_routes(): void
    {
        register_rest_route('dfh/v1', '/news-auto-cron', [
            'methods' => ['GET', 'POST'],
            'callback' => [self::class, 'handle_hosting_cron_request'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function handle_hosting_cron_request(WP_REST_Request $req): WP_REST_Response
    {
        $token = trim((string) $req->get_param('token'));
        $expected = self::get_cron_token();
        if ($token === '' || ! hash_equals($expected, $token)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Unauthorized cron token'], 403);
        }

        $force = (string) $req->get_param('force') === '1';
        $res = $force ? self::publish_one_auto_article(true, 'hosting_cron_force') : self::run_scheduled_tick('hosting_cron');

        return new WP_REST_Response($res, 200);
    }

    /**
     * Tính ngày & giờ hiện tại theo múi giờ Việt Nam (Asia/Ho_Chi_Minh).
     *
     * @return array{date: string, hhmm: string, full: string}
     */
    public static function vn_now(): array
    {
        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $dt = new DateTimeImmutable('now', $tz);

        return [
            'date' => $dt->format('Y-m-d'),
            'hhmm' => $dt->format('H:i'),
            'full' => $dt->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Đếm số bản tin đã được tự động đăng trong ngày hôm nay (theo giờ Việt Nam).
     */
    public static function count_published_today(): int
    {
        $today = self::vn_now()['date'];
        $ids = get_posts([
            'post_type' => DFH_News::CPT,
            'post_status' => 'publish',
            'posts_per_page' => 20,
            'fields' => 'ids',
            'meta_query' => [[
                'key' => '_dfh_news_auto_vn_date',
                'value' => $today,
            ]],
        ]);

        return count($ids);
    }

    /**
     * Kiểm tra khung giờ slot hôm nay đã chạy thử (dù đăng hay bỏ qua) chưa, để không lặp lại vô ích mỗi 30 phút khi đã bỏ qua lượt đăng vì không có tin mới.
     */
    private static function get_slot_run_key(string $vnDate, int $slotIndex): string
    {
        return 'dfh_news_auto_slot_done_' . str_replace('-', '', $vnDate) . '_' . $slotIndex;
    }

    /**
     * Khung giờ đăng bản tin theo lịch trong ngày (mặc định 2 mốc: 08:00 và 16:00 giờ VN).
     *
     * @param  array<string, mixed>  $cfg
     * @return list<string>
     */
    public static function get_daily_slots(array $cfg): array
    {
        $perDay = max(1, min(4, (int) ($cfg['posts_per_day'] ?? 2)));
        $s1 = self::sanitize_hhmm((string) ($cfg['slot_1_time'] ?? '08:00'), '08:00');
        $s2 = self::sanitize_hhmm((string) ($cfg['slot_2_time'] ?? '16:00'), '16:00');
        $slots = [$s1];
        if ($perDay >= 2) {
            $slots[] = $s2;
        }
        if ($perDay >= 3) {
            $slots[] = '20:00';
        }
        if ($perDay >= 4) {
            $slots[] = '22:00';
        }
        sort($slots);

        return array_slice($slots, 0, $perDay);
    }

    /**
     * Hàm chạy theo lịch (WP-Cron hoặc Hosting Cron): kiểm tra khung giờ 08:00 & 16:00 (giờ VN).
     * Nếu không có tin mới đủ khác biệt -> bỏ qua lượt đăng, không cố đăng bài rác/trùng lặp cho đủ 2 tin/ngày.
     *
     * @return array<string, mixed>
     */
    public static function run_scheduled_tick(string $trigger = 'wp_cron'): array
    {
        $cfg = self::get_settings();
        if (empty($cfg['enabled'])) {
            return ['ok' => true, 'status' => 'disabled', 'message' => 'Hệ thống tự động đăng bản tin đang tắt.'];
        }

        $vn = self::vn_now();
        $slots = self::get_daily_slots($cfg);
        $publishedToday = self::count_published_today();
        $maxPerDay = count($slots);

        update_option(self::OPTION_LAST_RUN, [
            'time' => $vn['full'],
            'trigger' => $trigger,
            'published_today' => $publishedToday,
        ], false);

        if ($publishedToday >= $maxPerDay) {
            return [
                'ok' => true,
                'status' => 'quota_reached',
                'message' => 'Đã đạt mức tối đa ' . $publishedToday . '/' . $maxPerDay . ' bản tin trong ngày ' . $vn['date'] . '.',
            ];
        }

        // Xác định khung giờ hiện tại đã đến lượt nhưng chưa xử lý hôm nay
        $dueSlotIdx = -1;
        foreach ($slots as $idx => $hhmm) {
            if ($vn['hhmm'] >= $hhmm && ! get_transient(self::get_slot_run_key($vn['date'], $idx))) {
                $dueSlotIdx = $idx;
                break;
            }
        }

        if ($dueSlotIdx === -1) {
            $nextSlot = $slots[$publishedToday] ?? $slots[0];

            return [
                'ok' => true,
                'status' => 'waiting_slot',
                'message' => 'Chưa đến lượt đăng tiếp theo (' . $nextSlot . ' giờ VN, hiện tại ' . $vn['hhmm'] . ').',
            ];
        }

        $res = self::publish_one_auto_article(false, $trigger);
        // Đánh dấu khung giờ này đã xử lý xong (dù đã đăng hay bỏ qua do không có tin mới đủ khác biệt) trong 18 giờ
        if (in_array((string) ($res['status'] ?? ''), ['published', 'skipped_no_unique_news', 'quota_reached'], true)) {
            set_transient(self::get_slot_run_key($vn['date'], $dueSlotIdx), $res['status'], 18 * HOUR_IN_SECONDS);
        }

        return $res;
    }

    /**
     * Thực thi 1 lượt:
     * 1. Tự tìm tin Delta Force xác thực mới nhất (ưu tiên nguồn chính thức).
     * 2. Gom cụm các nguồn cùng nói về 1 sự kiện thành 1 cụm tổng hợp duy nhất.
     * 3. Chạy bộ kiểm tra chống trùng lặp 5 tầng với TOÀN BỘ bản tin cũ trong website & kho dấu vết sự kiện.
     * 4. Nếu không có cụm tin mới đủ khác biệt -> BỎ QUA LƯỢT ĐĂNG (không tạo tin giả, không chạy theo số lượng).
     * 5. Dùng Gemini API tổng hợp đa nguồn thành 1 bản tin tiếng Việt ngắn gọn, chuẩn SEO, ảnh WebP + ALT, nguồn & ngày đăng -> Đăng trực tiếp Published.
     *
     * @return array{ok: bool, status: string, post_id: int, post_url: string, mode: string, seo_score: int, sources_merged: int, message: string}
     */
    public static function publish_one_auto_article(bool $forceManual = false, string $trigger = 'manual', int $adminId = 0): array
    {
        $vn = self::vn_now();

        if (get_transient(self::LOCK_TRANSIENT)) {
            return [
                'ok' => false,
                'status' => 'locked',
                'post_id' => 0,
                'post_url' => '',
                'mode' => 'news',
                'seo_score' => 0,
                'sources_merged' => 0,
                'message' => 'Đang có lượt tự động tổng hợp bản tin khác chạy. Vui lòng thử lại sau 1 phút.',
            ];
        }
        set_transient(self::LOCK_TRANSIENT, $vn['full'], 300);

        try {
            $cfg = self::get_settings();
            if (! $forceManual) {
                $publishedToday = self::count_published_today();
                $limit = max(1, min(4, (int) ($cfg['posts_per_day'] ?? 2)));
                if ($publishedToday >= $limit) {
                    return [
                        'ok' => true,
                        'status' => 'quota_reached',
                        'post_id' => 0,
                        'post_url' => '',
                        'mode' => 'news',
                        'seo_score' => 0,
                        'sources_merged' => 0,
                        'message' => 'Đã đạt giới hạn tối đa ' . $publishedToday . '/' . $limit . ' bản tin hôm nay.',
                    ];
                }
            }

            // Lấy Gemini API Key mã hóa ở phía máy chủ (tuyệt đối không lộ ra ngoài)
            $aiCfg = class_exists('DFH_News_AI_Editor') ? DFH_News_AI_Editor::get_settings() : [];
            $apiKey = ! empty($aiCfg['gemini_api_key_enc']) && class_exists('DFH_TOTP')
                ? DFH_TOTP::decrypt_secret((string) $aiCfg['gemini_api_key_enc'])
                : '';
            $model = (string) ($aiCfg['gemini_model'] ?? 'gemini-2.5-flash');

            if ($apiKey === '') {
                $err = 'Chưa cấu hình Google Gemini API Key. Vui lòng vào tab "Tạo Bài Viết Chuẩn SEO" để lưu Gemini API Key (mã hóa AES-256-CBC ở máy chủ).';
                self::append_log([
                    'time' => $vn['full'],
                    'trigger' => $trigger,
                    'mode' => 'news',
                    'status' => 'error',
                    'post_id' => 0,
                    'seo_score' => 0,
                    'title' => '',
                    'source' => '',
                    'message' => $err,
                ]);

                return ['ok' => false, 'status' => 'missing_api_key', 'post_id' => 0, 'post_url' => '', 'mode' => 'news', 'seo_score' => 0, 'sources_merged' => 0, 'message' => $err];
            }

            if (class_exists('DFH_News_Seed')) {
                DFH_News_Seed::ensure_categories();
            }

            // BƯỚC 1: Tìm tin tức Delta Force xác thực & gom cụm các nguồn cùng 1 sự kiện
            $rawCandidates = self::discover_verified_news($cfg);
            $clusters = self::cluster_news_by_event($rawCandidates);
            $historyIndex = self::build_history_index();

            $selectedCluster = null;
            $updateContext = null;
            $skipReasons = [];

            foreach ($clusters as $cluster) {
                $eval = self::evaluate_cluster_uniqueness($cluster, $historyIndex);
                if ($eval['allowed']) {
                    $selectedCluster = $cluster;
                    $updateContext = $eval['related_existing'];
                    break;
                }
                $skipReasons[] = (string) $eval['reason'];
            }

            // QUY TẮC CHẤT LƯỢNG: Không tìm được tin mới đủ khác biệt -> BỎ QUA LƯỢT ĐĂNG, không tạo tin giả hay nội dung cho đủ 2 tin/ngày
            if (! is_array($selectedCluster)) {
                $summaryReason = empty($rawCandidates)
                    ? 'Không tìm thấy tin tức Delta Force mới có nguồn xác thực trong ' . (int) ($cfg['freshness_days'] ?? 14) . ' ngày gần nhất — bỏ qua lượt đăng (ưu tiên chất lượng & tính mới).'
                    : ('Tất cả ' . count($clusters) . ' sự kiện tìm thấy đều trùng lặp hoặc chưa có thông tin mới đáng kể so với bản tin đã đăng (' . implode(' ; ', array_slice(array_unique($skipReasons), 0, 2)) . ') — bỏ qua lượt đăng.');

                self::append_log([
                    'time' => $vn['full'],
                    'trigger' => $trigger,
                    'mode' => 'news',
                    'status' => 'skipped',
                    'post_id' => 0,
                    'seo_score' => 0,
                    'title' => '',
                    'source' => count($rawCandidates) . ' nguồn đã quét',
                    'message' => $summaryReason,
                ]);

                return [
                    'ok' => true,
                    'status' => 'skipped_no_unique_news',
                    'post_id' => 0,
                    'post_url' => '',
                    'mode' => 'news',
                    'seo_score' => 0,
                    'sources_merged' => 0,
                    'message' => $summaryReason,
                ];
            }

            // BƯỚC 2: Làm giàu nội dung từ các trang nguồn trong cụm (tối đa 3 nguồn giàu thông tin nhất, giữ nguyên URL & ngày đăng)
            $clusterSources = array_slice((array) $selectedCluster['sources'], 0, 4);
            foreach ($clusterSources as $i => $src) {
                if (mb_strlen((string) ($src['excerpt_text'] ?? '')) < 320 && ! empty($src['url']) && ! str_contains((string) $src['url'], 'news.google.com')) {
                    $fetched = DFH_News_AI_Editor::fetch_source_url((string) $src['url']);
                    if ($fetched['ok'] && ! empty($fetched['data']['excerpt_text'])) {
                        $clusterSources[$i]['excerpt_text'] = (string) $fetched['data']['excerpt_text'];
                        if (empty($clusterSources[$i]['image_url']) && ! empty($fetched['data']['image_url'])) {
                            $clusterSources[$i]['image_url'] = (string) $fetched['data']['image_url'];
                        }
                    }
                }
            }

            // BƯỚC 3: Gọi Gemini API tổng hợp đa nguồn thành 1 bản tin tiếng Việt ngắn gọn, độc nhất & thẩm định tính mới nếu liên quan tin cũ
            $prompt = self::build_cluster_news_prompt($clusterSources, $updateContext);
            $gRes = DFH_News_AI_Editor::request_gemini_json_detailed($prompt, $apiKey, $model);
            if (! $gRes['ok'] || ! is_array($gRes['data']) || empty($gRes['data']['title_vi'])) {
                $err = (string) ($gRes['error'] ?? 'Gemini API không trả về dữ liệu JSON hợp lệ.');
                self::append_log([
                    'time' => $vn['full'],
                    'trigger' => $trigger,
                    'mode' => 'news',
                    'status' => 'error',
                    'post_id' => 0,
                    'seo_score' => 0,
                    'title' => (string) ($clusterSources[0]['title'] ?? ''),
                    'source' => (string) ($clusterSources[0]['source_name'] ?? ''),
                    'message' => $err,
                ]);

                return ['ok' => false, 'status' => 'ai_error', 'post_id' => 0, 'post_url' => '', 'mode' => 'news', 'seo_score' => 0, 'sources_merged' => count($clusterSources), 'message' => $err];
            }

            $aiRaw = $gRes['data'];

            // Nếu cụm tin có liên quan tới 1 tin cũ nhưng AI xác định KHÔNG có thông tin mới đáng kể -> BỎ QUA LƯỢT ĐĂNG
            if (is_array($updateContext) && array_key_exists('is_substantially_new', $aiRaw) && ! $aiRaw['is_substantially_new']) {
                $skipReason = 'Bỏ qua lượt đăng: tin mới chỉ lặp lại sự kiện đã đăng ở bài #' . (int) $updateContext['post_id'] . ' (' . trim(sanitize_text_field((string) ($aiRaw['novelty_reason'] ?? 'không có thông tin mới đáng kể'))) . ').';
                self::record_event_fingerprint($selectedCluster, 0, '', $skipReason);
                self::append_log([
                    'time' => $vn['full'],
                    'trigger' => $trigger,
                    'mode' => 'news',
                    'status' => 'skipped',
                    'post_id' => 0,
                    'seo_score' => 0,
                    'title' => (string) ($clusterSources[0]['title'] ?? ''),
                    'source' => (string) ($clusterSources[0]['source_name'] ?? ''),
                    'message' => $skipReason,
                ]);

                return ['ok' => true, 'status' => 'skipped_no_unique_news', 'post_id' => 0, 'post_url' => '', 'mode' => 'news', 'seo_score' => 0, 'sources_merged' => count($clusterSources), 'message' => $skipReason];
            }

            // BƯỚC 4: Chuẩn hóa cấu trúc SEO (Mở bài, H2/H3, liên kết nội bộ, Kết luận, Danh sách nguồn + ngày đăng, Từ khóa, ALT, Schema)
            $allowedCats = ['su-kien', 'tin-tuc-cap-nhat', 'ban-va', 'huong-dan', 'safe-box-nhiem-vu', 'vat-pham-trang-bi', 'ban-do', 'nhan-vat-operator', 'cong-dong'];
            $primarySource = $clusterSources[0];
            $catSlug = in_array((string) ($aiRaw['category_slug'] ?? ''), $allowedCats, true)
                ? (string) $aiRaw['category_slug']
                : DFH_News_AI_Editor::classify_category((string) ($primarySource['title'] ?? ''), (string) ($primarySource['description'] ?? ''));

            $focusKw = trim(sanitize_text_field((string) ($aiRaw['focus_keyword'] ?? '')));
            if ($focusKw === '') {
                $focusKw = mb_substr(trim(sanitize_text_field((string) $aiRaw['title_vi'])), 0, 55);
            }
            $secKw = is_array($aiRaw['secondary_keywords'] ?? null)
                ? implode(', ', array_map('sanitize_text_field', (array) $aiRaw['secondary_keywords']))
                : trim(sanitize_text_field((string) ($aiRaw['secondary_keywords'] ?? '')));
            $schemaType = in_array((string) ($aiRaw['schema_type'] ?? ''), ['NewsArticle', 'Article', 'HowTo'], true)
                ? (string) $aiRaw['schema_type']
                : 'NewsArticle';

            $relSvc = DFH_News_AI_Editor::related_service_for_category($catSlug);
            $svcMap = DFH_News::service_catalog_map();
            $svcMeta = $svcMap[$relSvc] ?? $svcMap['keo-lao-ban'];

            $formatted = DFH_News_AI_Editor::format_ai_seo_payload(
                $aiRaw,
                $catSlug,
                $focusKw,
                $secKw,
                $schemaType,
                $relSvc,
                $svcMeta,
                DFH_Roles_Auth::page_url($svcMeta['page_slug']),
                DFH_News::news_portal_url(),
                $clusterSources
            );

            // Bổ sung thông tin ngày đăng gốc & tên nguồn rõ ràng ở cuối nội dung nếu chỉ có 1 nguồn
            if (count($clusterSources) === 1 && ! empty($primarySource['url'])) {
                $pubDisplay = ! empty($primarySource['pub_ts']) ? wp_date('d/m/Y H:i', (int) $primarySource['pub_ts']) : (string) ($primarySource['pub_date'] ?? '');
                $formatted['content_html'] .= '<p><em>Nguồn tin tham khảo: <a href="' . esc_url((string) $primarySource['url']) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html((string) $primarySource['source_name']) . '</a>' . ($pubDisplay !== '' ? ' (đăng ngày ' . esc_html($pubDisplay) . ')' : '') . '.</em></p>';
            }

            // BƯỚC 5: Kiểm tra trùng lặp lần cuối trên toàn bộ bài viết tiếng Việt đã tổng hợp (chống đổi tiêu đề / viết lại cùng 1 tin)
            $postGenDup = self::check_generated_article_against_history(
                (string) $formatted['title_vi'],
                (string) $formatted['slug_ascii'],
                (string) $formatted['content_html'],
                $historyIndex
            );
            if (! $postGenDup['unique']) {
                $dupMsg = 'Đã chặn đăng tự động: ' . (string) $postGenDup['reason'];
                self::record_event_fingerprint($selectedCluster, 0, (string) $formatted['title_vi'], $dupMsg);
                self::append_log([
                    'time' => $vn['full'],
                    'trigger' => $trigger,
                    'mode' => 'news',
                    'status' => 'skipped',
                    'post_id' => 0,
                    'seo_score' => 0,
                    'title' => (string) $formatted['title_vi'],
                    'source' => (string) ($primarySource['source_name'] ?? ''),
                    'message' => $dupMsg,
                ]);

                return ['ok' => true, 'status' => 'skipped_no_unique_news', 'post_id' => 0, 'post_url' => '', 'mode' => 'news', 'seo_score' => 0, 'sources_merged' => count($clusterSources), 'message' => $dupMsg];
            }

            $plainLenWords = count(preg_split('/\s+/u', trim(wp_strip_all_tags((string) $formatted['content_html']))) ?: []);
            if ($plainLenWords < 160) {
                $shortMsg = 'Nội dung tổng hợp quá ngắn (' . $plainLenWords . ' từ) — bỏ qua lượt đăng để đảm bảo chất lượng bản tin.';
                self::append_log([
                    'time' => $vn['full'],
                    'trigger' => $trigger,
                    'mode' => 'news',
                    'status' => 'error',
                    'post_id' => 0,
                    'seo_score' => 0,
                    'title' => (string) $formatted['title_vi'],
                    'source' => (string) ($primarySource['source_name'] ?? ''),
                    'message' => $shortMsg,
                ]);

                return ['ok' => false, 'status' => 'content_too_short', 'post_id' => 0, 'post_url' => '', 'mode' => 'news', 'seo_score' => 0, 'sources_merged' => count($clusterSources), 'message' => $shortMsg];
            }

            // BƯỚC 6: Tự động đăng trực tiếp vào Delta Force Hub -> Quản lý bản tin với trạng thái Published
            $authorId = $adminId > 0 ? $adminId : self::resolve_editorial_author_id();
            $cleanSlug = DFH_News_SEO::vietnamese_slug((string) ($formatted['slug_ascii'] ?: $formatted['title_vi']), 10);
            if ($cleanSlug === '') {
                $cleanSlug = 'ban-tin-delta-force-' . wp_date('Ymd-His');
            }

            $postId = wp_insert_post([
                'post_type' => DFH_News::CPT,
                'post_status' => 'publish',
                'post_author' => $authorId,
                'post_title' => (string) $formatted['title_vi'],
                'post_name' => $cleanSlug,
                'post_excerpt' => (string) $formatted['excerpt_vi'],
                'post_content' => (string) $formatted['content_html'],
            ], true);

            if (is_wp_error($postId) || ! $postId) {
                $err = is_wp_error($postId) ? $postId->get_error_message() : 'Lỗi không xác định khi tạo bài viết WordPress.';
                self::append_log([
                    'time' => $vn['full'],
                    'trigger' => $trigger,
                    'mode' => 'news',
                    'status' => 'error',
                    'post_id' => 0,
                    'seo_score' => 0,
                    'title' => (string) $formatted['title_vi'],
                    'source' => (string) ($primarySource['source_name'] ?? ''),
                    'message' => 'Lỗi đăng bài WordPress: ' . $err,
                ]);

                return ['ok' => false, 'status' => 'insert_error', 'post_id' => 0, 'post_url' => '', 'mode' => 'news', 'seo_score' => 0, 'sources_merged' => count($clusterSources), 'message' => $err];
            }
            $postId = (int) $postId;

            // Gắn Danh mục & Thẻ Tags
            $term = get_term_by('slug', $catSlug, DFH_News::TAX_CAT);
            if ($term && ! is_wp_error($term)) {
                wp_set_post_terms($postId, [(int) $term->term_id], DFH_News::TAX_CAT, false);
            }
            if (! empty($formatted['tags'])) {
                wp_set_post_terms($postId, (array) $formatted['tags'], DFH_News::TAX_TAG, false);
            }

            // Ảnh đại diện có quyền sử dụng (ưu tiên ảnh báo chí chính thức từ cụm nguồn nén WebP -> kho ảnh chính thức Steam Delta Force WebP không trùng lặp -> dự phòng ảnh chủ đề nội bộ) + ALT chuẩn SEO
            $coverAlt = (string) ($formatted['cover_alt'] ?: $formatted['title_vi']);
            $matchedCover = DFH_News_AI_Editor::select_matching_topic_cover(
                (string) $formatted['title_vi'] . ' ' . (string) ($primarySource['title'] ?? ''),
                (string) $formatted['excerpt_vi'],
                $catSlug
            );
            update_post_meta($postId, '_dfh_news_cover_asset', $matchedCover);
            update_post_meta($postId, '_dfh_news_cover_alt', $coverAlt);

            $preferredImgUrls = [];
            foreach ($clusterSources as $cs) {
                if (! empty($cs['image_url']) && DFH_News_AI_Editor::is_allowed_press_image_url((string) $cs['image_url'])) {
                    $preferredImgUrls[] = (string) $cs['image_url'];
                }
            }
            $usedUrls = self::collect_used_cover_source_urls();
            $attachedImgId = self::assign_unique_official_cover_webp(
                $postId,
                (string) $formatted['title_vi'] . ' ' . (string) ($primarySource['title'] ?? ''),
                $coverAlt,
                $preferredImgUrls,
                $usedUrls
            );

            // Lưu dấu vết đầy đủ sự kiện, tất cả nguồn đã gộp, ngày xuất bản gốc & Meta SEO
            $allSourceHashes = array_values(array_unique(array_filter(array_map(static fn (array $s): string => (string) ($s['source_hash'] ?? ''), $clusterSources))));
            $sourceNamesLabel = implode(', ', array_values(array_unique(array_filter(array_map(static fn (array $s): string => (string) ($s['source_name'] ?? ''), $clusterSources)))));

            update_post_meta($postId, '_dfh_news_origin_type', 'auto_seo');
            update_post_meta($postId, '_dfh_news_auto_mode', count($clusterSources) > 1 ? 'multi_source_news' : 'news');
            update_post_meta($postId, '_dfh_news_auto_vn_date', $vn['date']);
            update_post_meta($postId, '_dfh_news_ai_provider', 'gemini');
            update_post_meta($postId, '_dfh_news_image_license', $attachedImgId > 0 ? 'official_press_webp' : 'internal_tactical_asset');
            update_post_meta($postId, '_dfh_news_featured', '0');
            update_post_meta($postId, '_dfh_news_views', 0);
            update_post_meta($postId, '_dfh_news_source_name', sanitize_text_field(mb_substr($sourceNamesLabel, 0, 180)));
            update_post_meta($postId, '_dfh_news_source_url', esc_url_raw((string) ($primarySource['url'] ?? '')));
            update_post_meta($postId, '_dfh_news_source_hash', sanitize_text_field((string) ($primarySource['source_hash'] ?? '')));
            update_post_meta($postId, '_dfh_news_source_hashes', wp_json_encode($allSourceHashes));
            update_post_meta($postId, '_dfh_news_event_fingerprint', sanitize_text_field((string) ($selectedCluster['fingerprint'] ?? '')));
            update_post_meta($postId, '_dfh_news_event_tokens', wp_json_encode((array) ($selectedCluster['tokens'] ?? [])));
            update_post_meta($postId, '_dfh_news_event_source_pub_ts', (int) ($selectedCluster['latest_pub_ts'] ?? time()));
            update_post_meta($postId, '_dfh_news_related_service', sanitize_key((string) $formatted['related_service']));
            update_post_meta($postId, '_dfh_news_focus_keyword', (string) $formatted['focus_keyword']);
            update_post_meta($postId, '_dfh_news_secondary_keywords', (string) $formatted['secondary_keywords']);
            update_post_meta($postId, '_dfh_news_schema_type', (string) $formatted['schema_type']);
            update_post_meta($postId, '_dfh_news_seo_title', (string) $formatted['seo_title']);
            update_post_meta($postId, '_dfh_news_seo_desc', (string) $formatted['seo_desc']);
            $allKw = trim((string) $formatted['focus_keyword'] . ((string) $formatted['secondary_keywords'] !== '' ? ', ' . (string) $formatted['secondary_keywords'] : ''), ', ');
            update_post_meta($postId, '_dfh_news_seo_keywords', $allKw);
            DFH_News::sync_rank_math_meta($postId, (string) $formatted['seo_title'], (string) $formatted['seo_desc'], $allKw);

            // Lưu vào sổ đăng ký dấu vết sự kiện vĩnh viễn để chống lặp ở mọi lượt chạy sau
            self::record_event_fingerprint($selectedCluster, $postId, (string) $formatted['title_vi'], 'published');

            $finalAudit = DFH_News_SEO::analyze_post($postId);
            $finalScore = (int) ($finalAudit['score'] ?? 0);
            update_post_meta($postId, '_dfh_news_seo_score', $finalScore);

            if (! empty($cfg['auto_purge_cache'])) {
                DFH_News_AI_Editor::purge_cache_for_news([$postId]);
            }

            $postUrl = (string) get_permalink($postId);
            $mergedInfo = count($clusterSources) > 1 ? ('Tổng hợp ' . count($clusterSources) . ' nguồn cùng sự kiện') : ('Nguồn: ' . (string) ($primarySource['source_name'] ?? ''));
            $okMsg = 'Đã tự động tạo & đăng bản tin #' . $postId . ' (Published · SEO ' . $finalScore . '/100 · ' . $mergedInfo . '): "' . (string) $formatted['title_vi'] . '".';

            self::append_log([
                'time' => $vn['full'],
                'trigger' => $trigger,
                'mode' => count($clusterSources) > 1 ? 'multi_source_news' : 'news',
                'status' => 'published',
                'post_id' => $postId,
                'seo_score' => $finalScore,
                'title' => (string) $formatted['title_vi'],
                'source' => $sourceNamesLabel,
                'message' => $okMsg,
            ]);

            if (class_exists('DFH_DB')) {
                DFH_DB::audit($authorId, 'news_auto.published', 'news', $postId, $okMsg, ['sources_merged' => count($clusterSources), 'trigger' => $trigger, 'seo_score' => $finalScore]);
            }

            return [
                'ok' => true,
                'status' => 'published',
                'post_id' => $postId,
                'post_url' => $postUrl,
                'mode' => count($clusterSources) > 1 ? 'multi_source_news' : 'news',
                'seo_score' => $finalScore,
                'sources_merged' => count($clusterSources),
                'message' => $okMsg,
            ];
        } finally {
            delete_transient(self::LOCK_TRANSIENT);
        }
    }

    // =========================================================================
    // 1. TỰ TÌM & XÁC MINH NGUỒN TIN DELTA FORCE MỚI NHẤT
    // =========================================================================

    /**
     * Thu thập, xác minh ngày đăng và lọc tin tức Delta Force mới nhất theo thứ tự ưu tiên trang chủ & nguồn chính thức.
     *
     * @param  array<string, mixed>  $cfg
     * @return list<array<string, mixed>>
     */
    public static function discover_verified_news(array $cfg): array
    {
        $freshDays = max(3, min(30, (int) ($cfg['freshness_days'] ?? 14)));
        $cutoffTs = time() - ($freshDays * DAY_IN_SECONDS);
        $maxFutureTs = time() + DAY_IN_SECONDS;
        $items = [];
        $seenHash = [];

        // Ưu tiên #1: Steam Official Announcements API (Delta Force AppID 2507950 — thông báo chính thức Team Jade)
        if (! empty($cfg['source_steam_official'])) {
            foreach (self::fetch_steam_official_news($cutoffTs, $maxFutureTs) as $it) {
                $h = (string) $it['source_hash'];
                if (! isset($seenHash[$h])) {
                    $seenHash[$h] = true;
                    $items[] = $it;
                }
            }
        }

        // Ưu tiên #2: Trang chủ chính thức Delta Force (playdeltaforce.com / deltaforce.garena.com)
        if (! empty($cfg['source_official_site'])) {
            $officialFeed = 'https://news.google.com/rss/search?q=site%3Aplaydeltaforce.com+OR+site%3Adeltaforce.garena.com&hl=en-US&gl=US&ceid=US:en';
            foreach (self::fetch_rss_candidates($officialFeed, $cutoffTs, $maxFutureTs, 1) as $it) {
                $h = (string) $it['source_hash'];
                if (! isset($seenHash[$h])) {
                    $seenHash[$h] = true;
                    $items[] = $it;
                }
            }
        }

        // Ưu tiên #3: Google News RSS & nguồn tin game xác thực (cập nhật, sự kiện, bản đồ, vũ khí, chế độ chơi, giải đấu)
        if (! empty($cfg['source_trusted_gaming'])) {
            $feeds = [
                'https://news.google.com/rss/search?q=%22Delta+Force%22+(update+OR+patch+OR+event+OR+season+OR+operator+OR+weapon+OR+map+OR+operations+OR+warfare+OR+tournament+OR+esports)&hl=en-US&gl=US&ceid=US:en',
                'https://news.google.com/rss/search?q=%22Delta+Force%22+(Garena+OR+%22c%E1%BA%ADp+nh%E1%BA%ADt%22+OR+%22s%E1%BB%B1+ki%E1%BB%87n%22+OR+%22gi%E1%BA%A3i+%C4%91%E1%BA%A5u%22+OR+Operations+OR+Warfare)&hl=vi&gl=VN&ceid=VN:vi',
                'https://news.google.com/rss/search?q=%22Delta+Force%22+game+(Aurora+OR+Brakkesh+OR+Zenith+OR+Zero+Dam+OR+Space+City+OR+Safe+Box+OR+Black+Hawk+Down)&hl=en-US&gl=US&ceid=US:en',
            ];
            foreach ($feeds as $fUrl) {
                foreach (self::fetch_rss_candidates($fUrl, $cutoffTs, $maxFutureTs, 2) as $it) {
                    $h = (string) $it['source_hash'];
                    if (! isset($seenHash[$h])) {
                        $seenHash[$h] = true;
                        $items[] = $it;
                    }
                }
            }
        }

        usort($items, static function (array $a, array $b): int {
            $pa = (int) ($a['priority'] ?? 9);
            $pb = (int) ($b['priority'] ?? 9);
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return (int) ($b['pub_ts'] ?? 0) <=> (int) ($a['pub_ts'] ?? 0);
        });

        return array_slice($items, 0, 30);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function fetch_steam_official_news(int $cutoffTs, int $maxFutureTs): array
    {
        $apiUrl = 'https://api.steampowered.com/ISteamNews/GetNewsForApp/v2/?appid=' . self::STEAM_APP_ID . '&count=20&maxlength=4500&format=json';
        $resp = wp_safe_remote_get($apiUrl, [
            'timeout' => 15,
            'sslverify' => true,
            'headers' => ['User-Agent' => 'DeltaForceTacCom-AutoNews/3.1 (+WordPress)'],
        ]);

        if (is_wp_error($resp) || (int) wp_remote_retrieve_response_code($resp) !== 200) {
            return [];
        }
        $json = json_decode((string) wp_remote_retrieve_body($resp), true);
        $newsItems = $json['appnews']['newsitems'] ?? [];
        if (! is_array($newsItems)) {
            return [];
        }

        $out = [];
        foreach ($newsItems as $ni) {
            if (! is_array($ni)) {
                continue;
            }
            $feedName = (string) ($ni['feedname'] ?? '');
            $isOfficial = ($feedName === 'steam_community_announcements' || empty($ni['is_external_url']));
            if (! $isOfficial && ! self::is_trusted_gaming_domain((string) ($ni['url'] ?? ''))) {
                continue;
            }

            $pubTs = (int) ($ni['date'] ?? 0);
            if ($pubTs < $cutoffTs || $pubTs > $maxFutureTs) {
                continue;
            }

            $title = trim(sanitize_text_field((string) ($ni['title'] ?? '')));
            $rawContents = (string) ($ni['contents'] ?? '');
            $url = esc_url_raw((string) ($ni['url'] ?? ''));
            if ($title === '' || $url === '') {
                continue;
            }

            $imgUrl = '';
            if (preg_match('/\{STEAM_CLAN_IMAGE\}(\/[^\s\]"\'<]+)/i', $rawContents, $im)) {
                $imgUrl = 'https://clan.fastly.steamstatic.com/images' . $im[1];
            } elseif (preg_match('#https://[a-z0-9.-]*(?:steamstatic|playdeltaforce|garena|garenanow)\.com/[^\s\]"\'<>]+\.(?:jpg|jpeg|png|webp)#i', $rawContents, $im2)) {
                $imgUrl = $im2[0];
            }

            $plain = self::clean_steam_bbcode($rawContents);
            if (mb_strlen($plain) < 60) {
                continue;
            }

            $gid = (string) ($ni['gid'] ?? $url);
            $out[] = [
                'priority' => $feedName === 'steam_community_announcements' ? 0 : 1,
                'url' => $url,
                'source_name' => $feedName === 'steam_community_announcements' ? 'Delta Force Official (Steam Announcements)' : sanitize_text_field((string) ($ni['feedlabel'] ?? 'Steam News')),
                'title' => mb_substr($title, 0, 220),
                'description' => mb_substr($plain, 0, 420),
                'excerpt_text' => mb_substr($plain, 0, 4500),
                'image_url' => DFH_News_AI_Editor::is_allowed_press_image_url($imgUrl) ? $imgUrl : '',
                'pub_ts' => $pubTs,
                'pub_date' => wp_date('Y-m-d H:i:s', $pubTs),
                'source_hash' => hash('sha256', 'steam:' . $gid),
            ];
        }

        return $out;
    }

    private static function clean_steam_bbcode(string $raw): string
    {
        $s = (string) preg_replace('/\[img\].*?\[\/img\]/is', ' ', $raw);
        $s = (string) preg_replace('/\[url=([^\]]+)\](.*?)\[\/url\]/is', '$2', $s);
        $s = (string) preg_replace('/\[\/?[a-z0-9*=_"-]+\]/i', ' ', $s);
        $s = html_entity_decode(wp_strip_all_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function fetch_rss_candidates(string $feedUrl, int $cutoffTs, int $maxFutureTs, int $priority): array
    {
        $resp = wp_safe_remote_get($feedUrl, [
            'timeout' => 15,
            'sslverify' => true,
            'headers' => ['User-Agent' => 'DeltaForceTacCom-AutoNews/3.1 (+WordPress)'],
        ]);
        if (is_wp_error($resp) || (int) wp_remote_retrieve_response_code($resp) !== 200) {
            return [];
        }
        $xmlRaw = (string) wp_remote_retrieve_body($resp);
        if ($xmlRaw === '' || ! str_contains($xmlRaw, '<item')) {
            return [];
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlRaw, 'SimpleXMLElement', LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (! $xml instanceof SimpleXMLElement || empty($xml->channel->item)) {
            return [];
        }

        $out = [];
        foreach ($xml->channel->item as $item) {
            $title = trim(html_entity_decode(wp_strip_all_tags((string) $item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $link = esc_url_raw(trim((string) $item->link));
            $pubRaw = trim((string) $item->pubDate);
            $pubTs = $pubRaw !== '' ? (int) strtotime($pubRaw) : 0;
            if ($title === '' || $link === '' || $pubTs < $cutoffTs || $pubTs > $maxFutureTs) {
                continue;
            }

            $sourceEl = $item->source;
            $sourceName = $sourceEl ? trim((string) $sourceEl) : '';
            $sourceDomainUrl = ($sourceEl && isset($sourceEl['url'])) ? (string) $sourceEl['url'] : $link;
            if (! self::is_trusted_gaming_domain($sourceDomainUrl) && ! self::is_trusted_gaming_domain($link)) {
                continue;
            }

            if ($sourceName !== '' && str_ends_with($title, ' - ' . $sourceName)) {
                $title = trim(substr($title, 0, -strlen(' - ' . $sourceName)));
            }

            $desc = trim(html_entity_decode(wp_strip_all_tags((string) $item->description), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $desc = trim((string) preg_replace('/\s+/u', ' ', $desc));
            if (! self::is_delta_force_game_news($title, $desc)) {
                continue;
            }

            $normUrl = strtolower(preg_replace('/\?.*$/', '', $link) ?: $link);
            $out[] = [
                'priority' => $priority,
                'url' => $link,
                'source_name' => $sourceName !== '' ? sanitize_text_field($sourceName) : (string) wp_parse_url($sourceDomainUrl, PHP_URL_HOST),
                'title' => mb_substr($title, 0, 220),
                'description' => mb_substr($desc, 0, 420),
                'excerpt_text' => mb_substr($desc, 0, 3500),
                'image_url' => '',
                'pub_ts' => $pubTs,
                'pub_date' => wp_date('Y-m-d H:i:s', $pubTs),
                'source_hash' => hash('sha256', 'rss:' . $normUrl . '|' . mb_strtolower($title, 'UTF-8')),
            ];
        }

        return $out;
    }

    public static function is_trusted_gaming_domain(string $url): bool
    {
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?: $host;
        if ($host === '') {
            return false;
        }
        $trusted = [
            'playdeltaforce.com',
            'garena.com',
            'garenanow.com',
            'steampowered.com',
            'steamcommunity.com',
            'ign.com',
            'pcgamer.com',
            'gamesradar.com',
            'eurogamer.net',
            'gamespot.com',
            'polygon.com',
            'dexerto.com',
            'charlieintel.com',
            'dotesports.com',
            'thegamer.com',
            'vg247.com',
            'dualshockers.com',
            'game8.co',
            'pockettactics.com',
            'sportskeeda.com',
            'win.gg',
            'esportsinsider.com',
            'liquipedia.net',
            'pcgamesn.com',
            'rockpapershotgun.com',
            'insider-gaming.com',
            'wccftech.com',
            'mp1st.com',
            'techradar.com',
            'screenrant.com',
            'gamerant.com',
            'gamek.vn',
            'motgame.vn',
            'thanhnien.vn',
            'sforum.vn',
            '2game.vn',
            'lag.vn',
            'genk.vn',
        ];
        foreach ($trusted as $dom) {
            if ($host === $dom || str_ends_with($host, '.' . $dom)) {
                return true;
            }
        }

        return false;
    }

    public static function is_delta_force_game_news(string $title, string $desc): bool
    {
        $hay = mb_strtolower($title . ' ' . $desc, 'UTF-8');
        if (! str_contains($hay, 'delta force')) {
            return false;
        }
        if (preg_match('/delta\s+air\s*lines|chuck\s+norris|1986\s+film|u\.s\.\s+army\s+delta\s+force|pentagon|special\s+forces\s+raid/i', $hay)) {
            return false;
        }

        return (bool) preg_match('/team\s+jade|garena|steam|operations|warfare|operator|patch|season|update|event|weapon|gunsmith|map|zero\s+dam|layali|space\s+city|brakkesh|safe\s+box|extraction|shooter|fps|black\s+hawk\s+down|mobile|pc|console|skin|bundle|tournament|esports|nerf|buff|cập\s*nhật|sự\s*kiện|bản\s*đồ|vũ\s*khí|giải\s*đấu/iu', $hay);
    }

    // =========================================================================
    // 2. GOM CỤM SỰ KIỆN ĐA NGUỒN & BỘ CHỐNG TRÙNG LẶP 5 TẦNG
    // =========================================================================

    /**
     * Trích xuất danh sách từ khóa sự kiện đặc trưng (phiên bản, mùa, bản đồ, nhân vật, vũ khí, sự kiện, giải đấu).
     * Loại bỏ từ chung chung ("delta", "force", "game", "new", "update"...) để nhận diện chính xác 2 tin có nói về CÙNG 1 SỰ KIỆN hay không.
     *
     * @return list<string>
     */
    public static function extract_event_tokens(string $title, string $snippet = ''): array
    {
        $raw = mb_strtolower($title . ' ' . mb_substr($snippet, 0, 260), 'UTF-8');
        $ascii = class_exists('DFH_News_SEO') ? DFH_News_SEO::vietnamese_slug($raw, 0) : sanitize_title($raw);
        $parts = array_values(array_filter(explode('-', $ascii)));

        $stop = [
            'delta' => 1, 'force' => 1, 'game' => 1, 'games' => 1, 'gaming' => 1, 'news' => 1,
            'new' => 1, 'latest' => 1, 'official' => 1, 'update' => 1, 'updates' => 1, 'patch' => 1,
            'notes' => 1, 'event' => 1, 'events' => 1, 'guide' => 1, 'how' => 1, 'best' => 1,
            'the' => 1, 'and' => 1, 'for' => 1, 'with' => 1, 'from' => 1, 'that' => 1, 'this' => 1,
            'into' => 1, 'your' => 1, 'more' => 1, 'all' => 1, 'are' => 1, 'now' => 1, 'out' => 1,
            'live' => 1, 'here' => 1, 'what' => 1, 'need' => 1, 'know' => 1, 'about' => 1, 'gets' => 1,
            'coming' => 1, 'soon' => 1, 'today' => 1, 'launch' => 1, 'launches' => 1, 'revealed' => 1,
            'announces' => 1, 'announced' => 1, 'release' => 1, 'date' => 1, 'time' => 1,
            'ban' => 1, 'tin' => 1, 'cap' => 1, 'nhat' => 1, 'moi' => 1, 'nhat' => 1, 'su' => 1,
            'kien' => 1, 'trong' => 1, 'cho' => 1, 'nguoi' => 1, 'choi' => 1, 'huong' => 1, 'dan' => 1,
            'cua' => 1, 'voi' => 1, 'cac' => 1, 'nhung' => 1, 'thong' => 1, 'bao' => 1, 'chinh' => 1,
            'thuc' => 1, 'chi' => 1, 'tiet' => 1, 'tong' => 1, 'hop' => 1, 'tac' => 1, 'com' => 1,
            '2024' => 1, '2025' => 1, '2026' => 1, '2027' => 1, 'steam' => 1, 'pc' => 1,
        ];

        $tokens = [];
        foreach ($parts as $p) {
            if (strlen($p) < 3 || isset($stop[$p])) {
                continue;
            }
            $tokens[$p] = true;
        }

        // Bắt thêm cụm nhận diện quan trọng dạng ghép (VD: season-4, patch-1-2, zero-dam, black-hawk-down)
        if (preg_match_all('/\b(?:season|mua|patch|v|ver)\s*[-.]?\s*(\d+(?:\.\d+)*)\b/i', $raw, $vm, PREG_SET_ORDER)) {
            foreach ($vm as $m) {
                $tokens['ver-' . str_replace('.', '-', $m[1])] = true;
            }
        }
        $namedEntities = [
            'zero dam' => 'entity-zero-dam',
            'layali grove' => 'entity-layali-grove',
            'space city' => 'entity-space-city',
            'brakkesh' => 'entity-brakkesh',
            'black hawk down' => 'entity-black-hawk-down',
            'safe box' => 'entity-safe-box',
            'twitch drops' => 'entity-twitch-drops',
            'eclipse vigil' => 'entity-eclipse-vigil',
            'starfall' => 'entity-starfall',
            'hawk ops' => 'entity-hawk-ops',
            'garena' => 'entity-garena',
            'mobile' => 'entity-mobile',
            'console' => 'entity-console',
            'tournament' => 'entity-tournament',
            'esports' => 'entity-esports',
        ];
        foreach ($namedEntities as $needle => $tag) {
            if (str_contains($raw, $needle)) {
                $tokens[$tag] = true;
            }
        }

        $list = array_keys($tokens);
        sort($list);

        return array_slice($list, 0, 24);
    }

    /**
     * Tính hệ số trùng lặp Jaccard giữa 2 tập token sự kiện (0.0 -> 1.0).
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    public static function token_jaccard(array $a, array $b): float
    {
        if (empty($a) || empty($b)) {
            return 0.0;
        }
        $setA = array_fill_keys($a, true);
        $setB = array_fill_keys($b, true);
        $inter = count(array_intersect_key($setA, $setB));
        $union = count($setA) + count($setB) - $inter;

        return $union > 0 ? ($inter / $union) : 0.0;
    }

    /**
     * Gom cụm các nguồn tin cùng nói về MỘT SỰ KIỆN thành 1 cụm duy nhất để AI tổng hợp thành 1 bản tin.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function cluster_news_by_event(array $items): array
    {
        $clusters = [];
        foreach ($items as $it) {
            $itTokens = self::extract_event_tokens((string) ($it['title'] ?? ''), (string) ($it['description'] ?? ''));
            $itTitleNorm = mb_strtolower(trim((string) ($it['title'] ?? '')), 'UTF-8');
            $itTs = (int) ($it['pub_ts'] ?? time());
            $matchedIdx = -1;

            foreach ($clusters as $idx => $cl) {
                $clTitleNorm = mb_strtolower(trim((string) ($cl['primary_title'] ?? '')), 'UTF-8');
                $sim = 0.0;
                if ($itTitleNorm !== '' && $clTitleNorm !== '') {
                    similar_text($itTitleNorm, $clTitleNorm, $sim);
                }
                $sharedTokens = count(array_intersect($itTokens, (array) $cl['tokens']));
                $jacc = self::token_jaccard($itTokens, (array) $cl['tokens']);
                $daysDiff = abs($itTs - (int) $cl['latest_pub_ts']) / DAY_IN_SECONDS;

                if ($sim >= 62.0 || $jacc >= 0.42 || ($sharedTokens >= 2 && $daysDiff <= 4.0)) {
                    $matchedIdx = $idx;
                    break;
                }
            }

            if ($matchedIdx >= 0) {
                $clusters[$matchedIdx]['sources'][] = $it;
                $mergedTokens = array_values(array_unique(array_merge((array) $clusters[$matchedIdx]['tokens'], $itTokens)));
                sort($mergedTokens);
                $clusters[$matchedIdx]['tokens'] = array_slice($mergedTokens, 0, 28);
                $clusters[$matchedIdx]['latest_pub_ts'] = max((int) $clusters[$matchedIdx]['latest_pub_ts'], $itTs);
                $clusters[$matchedIdx]['min_priority'] = min((int) $clusters[$matchedIdx]['min_priority'], (int) ($it['priority'] ?? 9));
            } else {
                $clusters[] = [
                    'primary_title' => (string) ($it['title'] ?? ''),
                    'sources' => [$it],
                    'tokens' => $itTokens,
                    'latest_pub_ts' => $itTs,
                    'min_priority' => (int) ($it['priority'] ?? 9),
                    'fingerprint' => hash('sha256', implode('|', array_slice($itTokens, 0, 10)) . '|' . wp_date('Y-W', $itTs)),
                ];
            }
        }

        // Sắp xếp nguồn trong mỗi cụm theo độ ưu tiên (nguồn chính thức trước), và sắp xếp cụm theo độ ưu tiên + ngày mới nhất
        foreach ($clusters as $idx => $cl) {
            usort($clusters[$idx]['sources'], static function (array $a, array $b): int {
                $pa = (int) ($a['priority'] ?? 9);
                $pb = (int) ($b['priority'] ?? 9);
                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }

                return (int) ($b['pub_ts'] ?? 0) <=> (int) ($a['pub_ts'] ?? 0);
            });
            $clusters[$idx]['primary_title'] = (string) ($clusters[$idx]['sources'][0]['title'] ?? $cl['primary_title']);
        }

        usort($clusters, static function (array $a, array $b): int {
            $pa = (int) $a['min_priority'];
            $pb = (int) $b['min_priority'];
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return (int) $b['latest_pub_ts'] <=> (int) $a['latest_pub_ts'];
        });

        return $clusters;
    }

    /**
     * Xây dựng chỉ mục toàn bộ bản tin cũ trong website + kho dấu vết sự kiện đã lưu để đối chiếu trùng lặp.
     *
     * @return array{posts: list<array<string, mixed>>, registry: list<array<string, mixed>>, used_hashes: array<string, int>}
     */
    public static function build_history_index(): array
    {
        $allPosts = get_posts([
            'post_type' => DFH_News::CPT,
            'post_status' => ['publish', 'draft', 'future', 'private'],
            'posts_per_page' => -1,
            'orderby' => 'date',
            'order' => 'DESC',
        ]);

        $postsIndex = [];
        $usedHashes = [];

        foreach ($allPosts as $p) {
            if (! $p instanceof WP_Post) {
                continue;
            }
            $pid = (int) $p->ID;
            $title = trim((string) $p->post_title);
            $plain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags((string) $p->post_content), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $savedTokensJson = (string) get_post_meta($pid, '_dfh_news_event_tokens', true);
            $savedTokens = json_decode($savedTokensJson, true);
            $tokens = is_array($savedTokens) && ! empty($savedTokens)
                ? array_values(array_unique(array_merge($savedTokens, self::extract_event_tokens($title, $plain))))
                : self::extract_event_tokens($title, $plain);

            $singleHash = trim((string) get_post_meta($pid, '_dfh_news_source_hash', true));
            if ($singleHash !== '') {
                $usedHashes[$singleHash] = $pid;
            }
            $multiHashes = json_decode((string) get_post_meta($pid, '_dfh_news_source_hashes', true), true);
            if (is_array($multiHashes)) {
                foreach ($multiHashes as $mh) {
                    if (is_string($mh) && $mh !== '') {
                        $usedHashes[$mh] = $pid;
                    }
                }
            }
            $srcUrl = trim((string) get_post_meta($pid, '_dfh_news_source_url', true));
            $srcPubTs = (int) get_post_meta($pid, '_dfh_news_event_source_pub_ts', true);
            if ($srcPubTs <= 0) {
                $srcPubTs = (int) strtotime((string) $p->post_date);
            }

            $postsIndex[] = [
                'post_id' => $pid,
                'title' => $title,
                'title_norm' => mb_strtolower($title, 'UTF-8'),
                'slug' => (string) $p->post_name,
                'excerpt' => trim((string) $p->post_excerpt),
                'plain' => $plain,
                'tokens' => $tokens,
                'source_url' => strtolower(preg_replace('/\?.*$/', '', $srcUrl) ?: $srcUrl),
                'source_pub_ts' => $srcPubTs,
                'fingerprint' => (string) get_post_meta($pid, '_dfh_news_event_fingerprint', true),
            ];
        }

        $registry = get_option(self::OPTION_EVENT_REGISTRY, []);
        if (! is_array($registry)) {
            $registry = [];
        }
        foreach ($registry as $reg) {
            if (! is_array($reg)) {
                continue;
            }
            foreach ((array) ($reg['source_hashes'] ?? []) as $rh) {
                if (is_string($rh) && $rh !== '' && ! isset($usedHashes[$rh])) {
                    $usedHashes[$rh] = (int) ($reg['post_id'] ?? 0);
                }
            }
        }

        return [
            'posts' => $postsIndex,
            'registry' => $registry,
            'used_hashes' => $usedHashes,
        ];
    }

    /**
     * Đánh giá 1 cụm tin theo đủ 5 tiêu chí chống trùng lặp (nguồn tin, tiêu đề, sự kiện, ngày cập nhật, thông tin mới đáng kể).
     *
     * @param  array<string, mixed>  $cluster
     * @param  array<string, mixed>  $history
     * @return array{allowed: bool, reason: string, related_existing: array<string, mixed>|null}
     */
    public static function evaluate_cluster_uniqueness(array $cluster, array $history): array
    {
        $sources = (array) ($cluster['sources'] ?? []);
        $clusterTokens = (array) ($cluster['tokens'] ?? []);
        $clusterTitle = trim((string) ($cluster['primary_title'] ?? ''));
        $clusterTitleNorm = mb_strtolower($clusterTitle, 'UTF-8');
        $clusterPubTs = (int) ($cluster['latest_pub_ts'] ?? time());
        $usedHashes = (array) ($history['used_hashes'] ?? []);

        // Tầng 1: Kiểm tra nguồn tin (source hash & URL) đã sử dụng chưa
        $unusedSources = 0;
        foreach ($sources as $s) {
            $sh = (string) ($s['source_hash'] ?? '');
            $sUrlNorm = strtolower(preg_replace('/\?.*$/', '', (string) ($s['url'] ?? '')) ?: '');
            $isUsed = ($sh !== '' && isset($usedHashes[$sh]));
            if (! $isUsed && $sUrlNorm !== '') {
                foreach ((array) ($history['posts'] ?? []) as $hp) {
                    if (! empty($hp['source_url']) && $hp['source_url'] === $sUrlNorm) {
                        $isUsed = true;
                        break;
                    }
                }
            }
            if (! $isUsed) {
                $unusedSources++;
            }
        }
        if ($unusedSources === 0) {
            return ['allowed' => false, 'reason' => 'Trùng nguồn tin đã đăng: "' . mb_substr($clusterTitle, 0, 55) . '"', 'related_existing' => null];
        }

        // Tầng 2 & 3: Đối chiếu tiêu đề, dấu vết sự kiện và ngày cập nhật với toàn bộ bản tin cũ + kho dấu vết
        $relatedExisting = null;
        foreach ((array) ($history['posts'] ?? []) as $hp) {
            $simTitle = 0.0;
            if ($clusterTitleNorm !== '' && ! empty($hp['title_norm'])) {
                similar_text($clusterTitleNorm, (string) $hp['title_norm'], $simTitle);
            }
            if ($simTitle >= 62.0) {
                return ['allowed' => false, 'reason' => 'Trùng tiêu đề (' . (int) round($simTitle) . '%) với bài #' . (int) $hp['post_id'], 'related_existing' => null];
            }

            $oldTokens = (array) ($hp['tokens'] ?? []);
            $shared = array_intersect($clusterTokens, $oldTokens);
            $newDistinctTokens = array_diff($clusterTokens, $oldTokens);
            $jacc = self::token_jaccard($clusterTokens, $oldTokens);
            $daysApart = abs($clusterPubTs - (int) ($hp['source_pub_ts'] ?? 0)) / DAY_IN_SECONDS;
            $hoursNewer = ($clusterPubTs - (int) ($hp['source_pub_ts'] ?? 0)) / HOUR_IN_SECONDS;

            $isSameEvent = (
                (! empty($hp['fingerprint']) && $hp['fingerprint'] === (string) ($cluster['fingerprint'] ?? ''))
                || $jacc >= 0.42
                || (count($shared) >= 2 && $daysApart <= 14.0)
            );

            if ($isSameEvent) {
                // Nếu chỉ cập nhật nhẹ cho tin cũ (< 48 giờ hoặc < 4 chi tiết sự kiện mới) -> BỎ QUA NGAY
                if ($hoursNewer < 48.0 || count($newDistinctTokens) < 4) {
                    return [
                        'allowed' => false,
                        'reason' => 'Cùng sự kiện đã đăng ở bài #' . (int) $hp['post_id'] . ' (trùng ' . count($shared) . ' từ khóa sự kiện, chưa có diễn biến mới đáng kể)',
                        'related_existing' => null,
                    ];
                }
                // Có thể là diễn biến mới đáng kể sau >= 48h -> chuyển ngữ cảnh cho AI thẩm định bắt buộc trước khi đăng
                $relatedExisting = [
                    'post_id' => (int) $hp['post_id'],
                    'title' => (string) $hp['title'],
                    'excerpt' => (string) $hp['excerpt'],
                ];
            }
        }

        // Kiểm tra thêm kho dấu vết sự kiện đã lưu (kể cả khi bài cũ bị sửa tiêu đề)
        foreach ((array) ($history['registry'] ?? []) as $reg) {
            if (! is_array($reg)) {
                continue;
            }
            $regTokens = (array) ($reg['tokens'] ?? []);
            $regTs = (int) ($reg['pub_ts'] ?? 0);
            $sharedR = count(array_intersect($clusterTokens, $regTokens));
            $jaccR = self::token_jaccard($clusterTokens, $regTokens);
            $hoursNewerR = ($clusterPubTs - $regTs) / HOUR_IN_SECONDS;
            if ((($reg['fingerprint'] ?? '') === ($cluster['fingerprint'] ?? '') || $jaccR >= 0.45 || ($sharedR >= 2 && abs($clusterPubTs - $regTs) <= 14 * DAY_IN_SECONDS)) && $hoursNewerR < 48.0) {
                return ['allowed' => false, 'reason' => 'Sự kiện đã lưu dấu vết trước đó (' . mb_substr((string) ($reg['title_orig'] ?? ''), 0, 50) . ')', 'related_existing' => null];
            }
        }

        return ['allowed' => true, 'reason' => 'Tin mới xác thực & khác biệt', 'related_existing' => $relatedExisting];
    }

    /**
     * Tầng 4: Kiểm tra lại bài tiếng Việt vừa viết so với TOÀN BỘ bản tin cũ (tiêu đề, slug và n-gram nội dung 3-gram/4-gram).
     *
     * @param  array<string, mixed>  $history
     * @return array{unique: bool, reason: string}
     */
    private static function check_generated_article_against_history(string $titleVi, string $slug, string $contentHtml, array $history): array
    {
        $titleNorm = mb_strtolower(trim($titleVi), 'UTF-8');
        $plain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($contentHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $shingles3 = self::build_ngrams($plain, 3);
        $titleTokens = self::extract_event_tokens($titleVi);

        foreach ((array) ($history['posts'] ?? []) as $hp) {
            if ($slug !== '' && $slug === (string) ($hp['slug'] ?? '')) {
                return ['unique' => false, 'reason' => 'Trùng URL slug với bản tin #' . (int) $hp['post_id']];
            }
            $simT = 0.0;
            if ($titleNorm !== '' && ! empty($hp['title_norm'])) {
                similar_text($titleNorm, (string) $hp['title_norm'], $simT);
            }
            $tJacc = self::token_jaccard($titleTokens, self::extract_event_tokens((string) ($hp['title'] ?? '')));
            if ($simT >= 65.0 || $tJacc >= 0.55) {
                return ['unique' => false, 'reason' => 'Tiêu đề bản tin tiếng Việt quá giống bài #' . (int) $hp['post_id'] . ' ("' . mb_substr((string) $hp['title'], 0, 50) . '")'];
            }
            if (! empty($shingles3) && ! empty($hp['plain'])) {
                $other3 = self::build_ngrams((string) $hp['plain'], 3);
                if (! empty($other3)) {
                    $inter = count(array_intersect_key($shingles3, $other3));
                    $union = count($shingles3) + count($other3) - $inter;
                    $pct = $union > 0 ? ($inter / $union) * 100.0 : 0.0;
                    if ($pct >= 28.0) {
                        return ['unique' => false, 'reason' => 'Nội dung trùng lặp ' . (int) round($pct) . '% với bản tin #' . (int) $hp['post_id']];
                    }
                }
            }
        }

        return ['unique' => true, 'reason' => ''];
    }

    /**
     * @return array<string, bool>
     */
    private static function build_ngrams(string $plainText, int $n = 3): array
    {
        $clean = mb_strtolower($plainText, 'UTF-8');
        $clean = (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $clean);
        $words = array_values(array_filter(preg_split('/\s+/u', trim($clean)) ?: []));
        $cnt = count($words);
        if ($cnt < $n) {
            return [];
        }
        $set = [];
        $limit = min($cnt - $n + 1, 600);
        for ($i = 0; $i < $limit; $i++) {
            $set[implode(' ', array_slice($words, $i, $n))] = true;
        }

        return $set;
    }

    /**
     * Lưu dấu vết sự kiện & nguồn đã dùng vào kho đăng ký vĩnh viễn để chống đăng lại ở các lượt chạy sau.
     *
     * @param  array<string, mixed>  $cluster
     */
    private static function record_event_fingerprint(array $cluster, int $postId, string $titleVi, string $outcome): void
    {
        $registry = get_option(self::OPTION_EVENT_REGISTRY, []);
        if (! is_array($registry)) {
            $registry = [];
        }
        $hashes = array_values(array_unique(array_filter(array_map(static fn (array $s): string => (string) ($s['source_hash'] ?? ''), (array) ($cluster['sources'] ?? [])))));
        array_unshift($registry, [
            'post_id' => $postId,
            'fingerprint' => (string) ($cluster['fingerprint'] ?? ''),
            'tokens' => array_slice((array) ($cluster['tokens'] ?? []), 0, 20),
            'source_hashes' => $hashes,
            'title_orig' => mb_substr((string) ($cluster['primary_title'] ?? ''), 0, 140),
            'title_vi' => mb_substr($titleVi, 0, 140),
            'pub_ts' => (int) ($cluster['latest_pub_ts'] ?? time()),
            'outcome' => $outcome,
            'recorded_at' => self::vn_now()['full'],
        ]);
        update_option(self::OPTION_EVENT_REGISTRY, array_slice($registry, 0, 300), false);
    }

    // =========================================================================
    // 3. PROMPT GEMINI TỔNG HỢP ĐA NGUỒN THÀNH 1 BẢN TIN TIẾNG VIỆT DUY NHẤT
    // =========================================================================

    /**
     * @param  list<array<string, mixed>>  $sources
     * @param  array<string, mixed>|null  $updateContext
     */
    private static function build_cluster_news_prompt(array $sources, ?array $updateContext = null): string
    {
        $blocks = [];
        foreach ($sources as $idx => $s) {
            $n = $idx + 1;
            $blocks[] = "=== NGUỒN XÁC THỰC #{$n} ===\n"
                . 'Tên nguồn: ' . (string) ($s['source_name'] ?? '') . "\n"
                . 'Ngày đăng gốc: ' . (string) ($s['pub_date'] ?? '') . "\n"
                . 'URL gốc: ' . (string) ($s['url'] ?? '') . "\n"
                . 'Tiêu đề gốc: ' . (string) ($s['title'] ?? '') . "\n"
                . 'Nội dung gốc: ' . mb_substr((string) ($s['excerpt_text'] ?? $s['description'] ?? ''), 0, count($sources) > 1 ? 2200 : 4200);
        }

        $noveltyInstruction = '';
        if (is_array($updateContext)) {
            $noveltyInstruction = "\n=== KIỂM ĐỊNH THÔNG TIN MỚI SO VỚI BẢN TIN CŨ ===\n"
                . 'Website ĐÃ TỪNG đăng bản tin liên quan: "' . (string) ($updateContext['title'] ?? '') . "\"\n"
                . 'Tóm tắt bản tin cũ: "' . (string) ($updateContext['excerpt'] ?? '') . "\"\n"
                . "Hãy đánh giá khách quan: nguồn mới dưới đây có chứa THÔNG TIN MỚI ĐÁNG KỂ (bản vá mới, thay đổi cụ thể, ngày giờ/kết quả/phần thưởng mới hoàn toàn chưa có ở bài cũ) hay không?\n"
                . "- Nếu KHÔNG có thông tin mới đáng kể, đặt \"is_substantially_new\": false và giải thích ngắn trong \"novelty_reason\".\n"
                . "- Nếu CÓ thông tin mới đáng kể, đặt \"is_substantially_new\": true và tập trung làm nổi bật thông tin mới.\n";
        }

        return "Bạn là biên tập viên bản tin game tiếng Việt của website Delta Force TAC-COM (ngodinhvan.id.vn).\n"
            . "Hãy đọc và TỔNG HỢP " . count($sources) . " nguồn tin xác thực dưới đây thành DUY NHẤT MỘT bản tin tiếng Việt ngắn gọn, rõ ràng, dễ đọc, chuẩn SEO (khoảng 450–700 từ).\n"
            . "QUY TẮC BẮT BUỘC:\n"
            . "- CHỈ dùng thông tin có thật từ các nguồn dưới đây; TUYỆT ĐỐI không tự bịa số liệu, sự kiện, ngày phát hành hay phần thưởng.\n"
            . "- KHÔNG sao chép nguyên văn; diễn đạt lại tự nhiên bằng tiếng Việt dễ hiểu.\n"
            . "- Nêu rõ các mốc thời gian, thay đổi quan trọng, bản đồ/vũ khí/chế độ chơi/giải đấu đúng theo nguồn.\n"
            . "- Tiêu đề (title_vi) hấp dẫn, chứa từ khóa chính (<= 90 ký tự). Meta Title (seo_title) 50–64 ký tự. Meta Description (seo_desc) 140–158 ký tự chứa từ khóa chính.\n"
            . "- URL không dấu ngắn gọn (slug_ascii), bố cục Mở bài -> các mục H2/H3 kèm gạch đầu dòng tóm tắt -> Kết luận, cùng ALT mô tả ảnh đại diện (cover_alt_vi) chứa từ khóa chính.\n"
            . $noveltyInstruction . "\n"
            . implode("\n\n", $blocks) . "\n\n"
            . "Trả về DUY NHẤT một JSON hợp lệ theo đúng cấu trúc:\n"
            . "{\n"
            . "  \"is_substantially_new\": true,\n"
            . "  \"novelty_reason\": \"Lý do ngắn gọn về tính mới của tin\",\n"
            . "  \"title_vi\": \"Tiêu đề bản tin tiếng Việt hấp dẫn chứa từ khóa chính\",\n"
            . "  \"slug_ascii\": \"duong-dan-ngan-gon-khong-dau\",\n"
            . "  \"focus_keyword\": \"từ khóa chính ngắn gọn chuẩn SEO\",\n"
            . "  \"secondary_keywords\": [\"từ khóa phụ 1\", \"từ khóa phụ 2\", \"từ khóa phụ 3\"],\n"
            . "  \"seo_title\": \"Tiêu đề SEO chứa từ khóa chính (50–64 ký tự)\",\n"
            . "  \"seo_desc\": \"Meta Description hấp dẫn chứa từ khóa chính (140–158 ký tự)\",\n"
            . "  \"cover_alt_vi\": \"Mô tả ALT hình ảnh chứa từ khóa chính\",\n"
            . "  \"excerpt_vi\": \"Tóm tắt bản tin ngắn gọn 140–200 ký tự\",\n"
            . "  \"intro_vi\": \"Đoạn mở bài 2–3 câu tóm lược điểm mới quan trọng nhất\",\n"
            . "  \"sections\": [\n"
            . "    {\n"
            . "      \"heading\": \"Tiêu đề H2 rõ ràng\",\n"
            . "      \"paragraphs\": [\"Đoạn nội dung tổng hợp 1\"],\n"
            . "      \"subsections\": [\n"
            . "        {\"subheading\": \"Tiêu đề H3 chi tiết\", \"paragraphs\": [\"Thông tin cụ thể\"]}\n"
            . "      ],\n"
            . "      \"bullets\": [\"Thông tin quan trọng 1\", \"Thông tin quan trọng 2\"]\n"
            . "    }\n"
            . "  ],\n"
            . "  \"conclusion_vi\": \"Đoạn kết luận ngắn gọn về tác động/lưu ý cho người chơi Delta Force\",\n"
            . "  \"internal_link_anchor\": \"cụm từ liên kết nội bộ tự nhiên đến dịch vụ liên quan\",\n"
            . "  \"schema_type\": \"NewsArticle\",\n"
            . "  \"category_slug\": \"chọn 1 trong: su-kien, tin-tuc-cap-nhat, ban-va, huong-dan, safe-box-nhiem-vu, vat-pham-trang-bi, ban-do, nhan-vat-operator, cong-dong\",\n"
            . "  \"tags\": [\"Delta Force\", \"tag2\", \"tag3\", \"tag4\"]\n"
            . '}';
    }

    private static function resolve_editorial_author_id(): int
    {
        $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
        if (! empty($admins)) {
            return (int) $admins[0];
        }

        return 1;
    }

    // =========================================================================
    // 4. NHẬT KÝ HOẠT ĐỘNG & TRẠNG THÁI (ADMIN & MCP)
    // =========================================================================

    /**
     * @param  array<string, mixed>  $entry
     */
    private static function append_log(array $entry): void
    {
        $logs = get_option(self::OPTION_LOGS, []);
        if (! is_array($logs)) {
            $logs = [];
        }
        array_unshift($logs, $entry);
        update_option(self::OPTION_LOGS, array_slice($logs, 0, 40), false);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function get_logs(): array
    {
        $logs = get_option(self::OPTION_LOGS, []);

        return is_array($logs) ? $logs : [];
    }

    /**
     * Tóm tắt trạng thái hệ thống tự động đăng bản tin (tuyệt đối không lộ API Key hoặc Cron Token).
     *
     * @return array<string, mixed>
     */
    public static function get_status_summary(): array
    {
        $cfg = self::get_settings();
        $aiCfg = class_exists('DFH_News_AI_Editor') ? DFH_News_AI_Editor::get_settings() : [];
        $nextCron = wp_next_scheduled(self::CRON_HOOK);
        $vn = self::vn_now();
        $logs = self::get_logs();
        $registry = get_option(self::OPTION_EVENT_REGISTRY, []);

        return [
            'enabled' => ! empty($cfg['enabled']),
            'gemini_key_configured' => ! empty($aiCfg['gemini_api_key_enc']),
            'gemini_model' => (string) ($aiCfg['gemini_model'] ?? 'gemini-2.5-flash'),
            'posts_per_day_max' => (int) ($cfg['posts_per_day'] ?? 2),
            'slots_vn' => self::get_daily_slots($cfg),
            'strict_quality_skip' => true,
            'vn_now' => $vn['full'],
            'published_today' => self::count_published_today(),
            'freshness_days' => (int) ($cfg['freshness_days'] ?? 14),
            'tracked_events_count' => is_array($registry) ? count($registry) : 0,
            'wp_cron_next_run' => $nextCron ? wp_date('Y-m-d H:i:s', (int) $nextCron) : null,
            'last_tick' => get_option(self::OPTION_LAST_RUN, null),
            'recent_logs' => array_slice($logs, 0, 10),
        ];
    }

    // =========================================================================
    // 4B. KHO ẢNH BÁO CHÍ CHÍNH THỨC DELTA FORCE (STEAM STORE & ANNOUNCEMENTS -> WEBP + ALT)
    // =========================================================================

    /**
     * Lấy kho ảnh báo chí chính thức hợp lệ bản quyền của Delta Force (AppID 2507950) từ Steam Announcements + Steam Store API.
     *
     * @return list<array{url: string, label: string}>
     */
    public static function fetch_official_press_image_pool(bool $bypassCache = false): array
    {
        $cacheKey = 'dfh_official_press_img_pool_v1';
        if (! $bypassCache) {
            $cached = get_transient($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        }

        $pool = [];
        $seen = [];
        $pushImg = static function (string $url, string $label) use (&$pool, &$seen): void {
            $u = esc_url_raw(trim($url));
            if ($u === '' || isset($seen[$u]) || ! DFH_News_AI_Editor::is_allowed_press_image_url($u)) {
                return;
            }
            $seen[$u] = true;
            $pool[] = ['url' => $u, 'label' => mb_substr(sanitize_text_field($label), 0, 180)];
        };

        // 1. Ảnh từ 40 thông báo chính thức gần nhất của Delta Force trên Steam Announcements
        $newsUrl = 'https://api.steampowered.com/ISteamNews/GetNewsForApp/v2/?appid=' . self::STEAM_APP_ID . '&count=40&maxlength=6000&format=json';
        $nResp = wp_safe_remote_get($newsUrl, [
            'timeout' => 15,
            'sslverify' => true,
            'headers' => ['User-Agent' => 'DeltaForceTacCom-PressMedia/3.1 (+WordPress)'],
        ]);
        if (! is_wp_error($nResp) && (int) wp_remote_retrieve_response_code($nResp) === 200) {
            $nJson = json_decode((string) wp_remote_retrieve_body($nResp), true);
            foreach ((array) ($nJson['appnews']['newsitems'] ?? []) as $ni) {
                if (! is_array($ni)) {
                    continue;
                }
                $label = (string) ($ni['title'] ?? 'Delta Force Official');
                $raw = (string) ($ni['contents'] ?? '');
                if (preg_match_all('/\{STEAM_CLAN_IMAGE\}(\/[^\s\]"\'<]+)/i', $raw, $m1)) {
                    foreach (array_slice((array) ($m1[1] ?? []), 0, 2) as $rel) {
                        $pushImg('https://clan.fastly.steamstatic.com/images' . $rel, $label);
                    }
                }
                if (preg_match_all('#https://[a-z0-9.-]*(?:steamstatic|playdeltaforce|garena|garenanow)\.com/[^\s\]"\'<>]+\.(?:jpg|jpeg|png|webp)#i', $raw, $m2)) {
                    foreach (array_slice((array) ($m2[0] ?? []), 0, 2) as $direct) {
                        $pushImg($direct, $label);
                    }
                }
            }
        }

        // 2. Ảnh chụp màn hình chính thức (1920x1080) & ảnh bìa từ Steam Store API AppID 2507950
        $storeUrl = 'https://store.steampowered.com/api/appdetails?appids=' . self::STEAM_APP_ID . '&l=english';
        $sResp = wp_safe_remote_get($storeUrl, [
            'timeout' => 15,
            'sslverify' => true,
            'headers' => ['User-Agent' => 'DeltaForceTacCom-PressMedia/3.1 (+WordPress)'],
        ]);
        if (! is_wp_error($sResp) && (int) wp_remote_retrieve_response_code($sResp) === 200) {
            $sJson = json_decode((string) wp_remote_retrieve_body($sResp), true);
            $appData = $sJson[(string) self::STEAM_APP_ID]['data'] ?? [];
            if (is_array($appData)) {
                foreach ((array) ($appData['screenshots'] ?? []) as $idx => $shot) {
                    if (is_array($shot) && ! empty($shot['path_full'])) {
                        $cleanShot = preg_replace('/\?.*$/', '', (string) $shot['path_full']) ?: (string) $shot['path_full'];
                        $pushImg($cleanShot, 'Delta Force Official Gameplay Screenshot #' . ((int) $idx + 1));
                    }
                }
                if (! empty($appData['header_image'])) {
                    $cleanHdr = preg_replace('/\?.*$/', '', (string) $appData['header_image']) ?: (string) $appData['header_image'];
                    $pushImg($cleanHdr, 'Delta Force Official Key Art');
                }
            }
        }

        if (! empty($pool)) {
            set_transient($cacheKey, $pool, 6 * HOUR_IN_SECONDS);
        }

        return $pool;
    }

    /**
     * Thu thập danh sách URL ảnh nguồn đã dùng trên các bản tin hiện có để tránh 2 bản tin dùng trùng cùng 1 ảnh bìa.
     *
     * @return array<string, bool>
     */
    public static function collect_used_cover_source_urls(): array
    {
        $used = [];
        $ids = get_posts([
            'post_type' => DFH_News::CPT,
            'post_status' => ['publish', 'draft', 'future', 'private'],
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);
        foreach ($ids as $pid) {
            $u = trim((string) get_post_meta((int) $pid, '_dfh_news_cover_source_url', true));
            if ($u !== '') {
                $used[$u] = true;
            }
        }

        return $used;
    }

    /**
     * Chọn ảnh chính thức Delta Force phù hợp nhất & chưa bị trùng, tải về, nén WebP (<=1200px, quality 82) và gắn ALT chuẩn SEO làm ảnh đại diện.
     *
     * @param  list<string>  $preferredUrls
     * @param  array<string, bool>  $usedSourceUrls
     */
    public static function assign_unique_official_cover_webp(
        int $postId,
        string $titleHint,
        string $altText,
        array $preferredUrls,
        array &$usedSourceUrls
    ): int {
        $tryUrls = [];
        foreach ($preferredUrls as $pu) {
            $puClean = esc_url_raw(trim($pu));
            if ($puClean !== '' && DFH_News_AI_Editor::is_allowed_press_image_url($puClean)) {
                $tryUrls[] = $puClean;
            }
        }

        $pool = self::fetch_official_press_image_pool();
        if (! empty($pool)) {
            $hintTokens = self::extract_event_tokens($titleHint);
            $scored = [];
            foreach ($pool as $idx => $item) {
                $url = (string) $item['url'];
                $isUsed = isset($usedSourceUrls[$url]);
                $itemTokens = self::extract_event_tokens((string) $item['label']);
                $overlap = count(array_intersect($hintTokens, $itemTokens));
                $scored[] = [
                    'url' => $url,
                    'used' => $isUsed ? 1 : 0,
                    'overlap' => $overlap,
                    'idx' => $idx,
                ];
            }
            usort($scored, static function (array $a, array $b): int {
                if ($a['used'] !== $b['used']) {
                    return $a['used'] <=> $b['used'];
                }
                if ($a['overlap'] !== $b['overlap']) {
                    return $b['overlap'] <=> $a['overlap'];
                }

                return $a['idx'] <=> $b['idx'];
            });
            foreach (array_slice($scored, 0, 8) as $sc) {
                if (! in_array($sc['url'], $tryUrls, true)) {
                    $tryUrls[] = $sc['url'];
                }
            }
        }

        foreach ($tryUrls as $candUrl) {
            $attId = DFH_News_AI_Editor::sideload_and_optimize_webp_image($candUrl, $postId, $altText);
            if ($attId > 0) {
                update_post_meta($postId, '_dfh_news_cover_source_url', $candUrl);
                update_post_meta($postId, '_dfh_news_image_license', 'official_press_webp');
                update_post_meta($postId, '_dfh_news_cover_alt', sanitize_text_field($altText));
                $usedSourceUrls[$candUrl] = true;

                return $attId;
            }
        }

        return 0;
    }

    /**
     * Cập nhật hàng loạt ảnh đại diện WebP chính thức không trùng lặp cho các bản tin chưa có ảnh thật (hoặc toàn bộ nếu forceAll = true).
     *
     * @return array{ok: bool, pool_size: int, updated: int, skipped: int, failed: int, details: list<array<string, mixed>>, message: string}
     */
    public static function refresh_missing_covers_from_official(bool $forceAll = false, int $limit = 30): array
    {
        $pool = self::fetch_official_press_image_pool(true);
        if (empty($pool)) {
            return [
                'ok' => false,
                'pool_size' => 0,
                'updated' => 0,
                'skipped' => 0,
                'failed' => 0,
                'details' => [],
                'message' => 'Không tải được kho ảnh chính thức Delta Force từ Steam API. Vui lòng thử lại sau.',
            ];
        }

        $posts = get_posts([
            'post_type' => DFH_News::CPT,
            'post_status' => ['publish', 'draft', 'future', 'private'],
            'posts_per_page' => max(1, min(50, $limit)),
            'orderby' => 'date',
            'order' => 'DESC',
        ]);

        $usedUrls = self::collect_used_cover_source_urls();
        $updated = 0;
        $skipped = 0;
        $failed = 0;
        $updatedIds = [];
        $details = [];

        foreach ($posts as $p) {
            if (! $p instanceof WP_Post) {
                continue;
            }
            $pid = (int) $p->ID;
            if (! $forceAll && has_post_thumbnail($pid)) {
                $skipped++;
                continue;
            }
            $title = get_the_title($pid);
            $alt = class_exists('DFH_News_SEO') ? DFH_News_SEO::get_cover_alt($pid) : $title;
            if ($alt === '') {
                $alt = $title;
            }
            $attId = self::assign_unique_official_cover_webp($pid, $title, $alt, [], $usedUrls);
            if ($attId > 0) {
                $updated++;
                $updatedIds[] = $pid;
                if (class_exists('DFH_News_SEO')) {
                    $audit = DFH_News_SEO::analyze_post($pid);
                    update_post_meta($pid, '_dfh_news_seo_score', (int) ($audit['score'] ?? 0));
                }
                $details[] = [
                    'post_id' => $pid,
                    'title' => $title,
                    'attachment_id' => $attId,
                    'cover_url' => (string) wp_get_attachment_image_url($attId, 'large'),
                ];
            } else {
                $failed++;
            }
        }

        if (! empty($updatedIds)) {
            DFH_News_AI_Editor::purge_cache_for_news($updatedIds);
        }

        return [
            'ok' => true,
            'pool_size' => count($pool),
            'updated' => $updated,
            'skipped' => $skipped,
            'failed' => $failed,
            'details' => $details,
            'message' => 'Đã cập nhật ' . $updated . ' ảnh đại diện thật chuẩn WebP (không trùng lặp, lấy từ kho ' . count($pool) . ' ảnh chính thức Delta Force). Bỏ qua ' . $skipped . ' bài đã có ảnh thật.',
        ];
    }

    // =========================================================================
    // 5. GIAO DIỆN QUẢN TRỊ: TAB "🤖 TỰ ĐỘNG ĐĂNG BẢN TIN" TRONG QUẢN LÝ BẢN TIN
    // =========================================================================

    public static function render_admin_auto_tab(string $baseUrl): void
    {
        $cfg = self::get_settings();
        $aiCfg = class_exists('DFH_News_AI_Editor') ? DFH_News_AI_Editor::get_settings() : [];
        $hasGeminiKey = ! empty($aiCfg['gemini_api_key_enc']);
        $vn = self::vn_now();
        $slots = self::get_daily_slots($cfg);
        $pubToday = self::count_published_today();
        $nextTs = wp_next_scheduled(self::CRON_HOOK);
        $lastRun = get_option(self::OPTION_LAST_RUN, null);
        $logs = self::get_logs();
        $registry = get_option(self::OPTION_EVENT_REGISTRY, []);
        $trackedEvents = is_array($registry) ? count($registry) : 0;
        $cronToken = self::get_cron_token();
        $cronUrl = rest_url('dfh/v1/news-auto-cron?token=' . $cronToken);
        $uid = get_current_user_id();
        $previewSources = get_transient('dfh_news_auto_preview_sources_' . $uid);

        // Thẻ trạng thái tổng quan
        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:10px;margin:14px 0;max-width:1180px;">';
        $cards = [
            ['Trạng Thái Tự Động', ! empty($cfg['enabled']) ? 'ĐANG BẬT (24/7)' : 'ĐANG TẠM TẮT', ! empty($cfg['enabled']) ? '#15803d' : '#64748b'],
            ['Đã Đăng Hôm Nay (VN)', $pubToday . ' / tối đa ' . count($slots) . ' tin', '#0284c7'],
            ['Khung Giờ Quét (VN)', implode(' & ', $slots), '#7c3aed'],
            ['Dấu Vết Chống Trùng', $trackedEvents . ' sự kiện đã lưu', '#0f766e'],
            ['Google Gemini API', $hasGeminiKey ? 'Đã kết nối (' . (string) ($aiCfg['gemini_model'] ?? 'gemini-2.5-flash') . ')' : 'Chưa nhập API Key', $hasGeminiKey ? '#15803d' : '#dc2626'],
            ['WP-Cron Kế Tiếp', $nextTs ? wp_date('H:i d/m/Y', (int) $nextTs) : 'Chưa đặt lịch', '#d97706'],
        ];
        foreach ($cards as $c) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid ' . esc_attr($c[2]) . ';padding:12px;">'
                . '<div style="font-size:11px;color:#646970;text-transform:uppercase;">' . esc_html($c[0]) . '</div>'
                . '<div style="font-size:15px;font-weight:700;margin-top:4px;color:' . esc_attr($c[2]) . ';">' . esc_html($c[1]) . '</div>'
                . '</div>';
        }
        echo '</div>';

        if (! $hasGeminiKey) {
            echo '<div class="notice notice-warning" style="max-width:1160px;margin-left:0;"><p><strong>Chú ý:</strong> Bạn chưa lưu <strong>Google Gemini API Key</strong>. Hãy vào tab <a href="' . esc_url(add_query_arg('news_tab', 'ai_editor', $baseUrl)) . '">✨ Tạo Bài Viết Chuẩn SEO</a> để nhập &amp; mã hóa Gemini API Key trước khi chạy tự động đăng bản tin.</p></div>';
        }

        // Khối quy tắc chống trùng lặp & nút chạy thử nghiệm thực tế
        echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #15803d;padding:16px;margin:14px 0;max-width:1180px;">';
        echo '<h2 style="margin:0 0 8px;">Tự Động Tổng Hợp &amp; Đăng Bản Tin Delta Force (Chống Trùng Lặp 5 Tầng)</h2>';
        echo '<p style="color:#475569;margin-top:0;">Hệ thống tự quét nguồn tin xác thực (ưu tiên <strong>Steam Announcements AppID 2507950</strong>, trang chủ <strong>playdeltaforce.com / Garena</strong> và các trang tin game uy tín), <strong>gom cụm nhiều nguồn cùng sự kiện thành 1 bản tin duy nhất</strong>, kiểm tra trùng lặp với <strong>toàn bộ bản tin cũ</strong> (tiêu đề, nội dung, sự kiện, ngày cập nhật, nguồn tin). <strong>Ưu tiên chất lượng và tính mới:</strong> nếu không có tin mới đủ khác biệt, hệ thống sẽ tự bỏ qua lượt đăng — tuyệt đối không tạo tin giả hay viết bài cho đủ 2 tin/ngày.</p>';
        echo '<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">';

        echo '<form method="POST" style="margin:0;" onsubmit="return confirm(\'Chạy AI quét nguồn tin Delta Force mới, kiểm tra trùng lặp 5 tầng và tự động ĐĂNG NGAY 1 bản tin (nếu có tin mới đủ khác biệt)?\');">';
        wp_nonce_field('dfh_news_admin_auto_run_now', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="auto_run_now">';
        echo '<button type="submit" class="button button-primary button-large" style="background:#15803d;border-color:#15803d;">▶ Chạy Tự Động Ngay (Quét &amp; Đăng 1 Bản Tin)</button>';
        echo '</form>';

        echo '<form method="POST" style="margin:0;">';
        wp_nonce_field('dfh_news_admin_auto_scan_sources', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="auto_scan_sources">';
        echo '<button type="submit" class="button button-large">🔎 Quét &amp; Kiểm Tra Cụm Tin Mới (Không Đăng)</button>';
        echo '</form>';

        echo '<form method="POST" style="margin:0;" onsubmit="return confirm(\'Tự động tải ảnh báo chí chính thức Delta Force (Steam Store & Announcements), chuyển sang WebP + gắn ALT riêng cho các bản tin chưa có ảnh đại diện thật?\');">';
        wp_nonce_field('dfh_news_admin_auto_refresh_covers', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="auto_refresh_covers">';
        echo '<button type="submit" class="button button-large" style="border-color:#0284c7;color:#0284c7;">🖼 Cập Nhật Ảnh Thật WebP (Chính Thức Delta Force)</button>';
        echo '</form>';

        echo '<span style="font-size:12px;color:#64748b;">Giờ Việt Nam: <strong>' . esc_html($vn['full']) . '</strong>' . (is_array($lastRun) && ! empty($lastRun['time']) ? ' · Lần quét gần nhất: <strong>' . esc_html((string) $lastRun['time']) . '</strong> (' . esc_html((string) ($lastRun['trigger'] ?? '')) . ')' : '') . '</span>';
        echo '</div>';

        if (is_array($previewSources)) {
            delete_transient('dfh_news_auto_preview_sources_' . $uid);
            $clusters = self::cluster_news_by_event($previewSources);
            $history = self::build_history_index();
            echo '<div style="margin-top:14px;border-top:1px solid #e2e8f0;padding-top:12px;">';
            echo '<h3 style="margin:0 0 8px;">Kết Quả Quét &amp; Gom Cụm Sự Kiện (' . count($previewSources) . ' nguồn xác thực → ' . count($clusters) . ' sự kiện độc lập)</h3>';
            if (empty($clusters)) {
                echo '<p style="color:#475569;">Hiện chưa có tin mới nào trong ' . (int) ($cfg['freshness_days'] ?? 14) . ' ngày gần nhất — lượt chạy tự động sẽ <strong>bỏ qua</strong> để đảm bảo chất lượng.</p>';
            } else {
                echo '<table class="widefat striped"><thead><tr><th>Ưu Tiên</th><th>Sự Kiện / Tiêu Đề Gốc</th><th>Số Nguồn Gộp</th><th>Ngày Mới Nhất</th><th>Kiểm Định Chống Trùng</th></tr></thead><tbody>';
                foreach (array_slice($clusters, 0, 12) as $cl) {
                    $ev = self::evaluate_cluster_uniqueness($cl, $history);
                    $srcs = (array) ($cl['sources'] ?? []);
                    $firstSrc = $srcs[0] ?? [];
                    echo '<tr>';
                    echo '<td>' . ((int) ($cl['min_priority'] ?? 2) <= 1 ? '<strong style="color:#15803d;">Chính thức</strong>' : 'Tin game uy tín') . '</td>';
                    echo '<td><a href="' . esc_url((string) ($firstSrc['url'] ?? '')) . '" target="_blank" rel="noopener noreferrer"><strong>' . esc_html((string) ($cl['primary_title'] ?? '')) . ' ↗</strong></a><br><small style="color:#64748b;">' . esc_html(implode(', ', array_unique(array_map(static fn (array $s): string => (string) ($s['source_name'] ?? ''), $srcs)))) . '</small></td>';
                    echo '<td><strong>' . count($srcs) . ' nguồn</strong></td>';
                    echo '<td>' . esc_html(wp_date('d/m/Y H:i', (int) ($cl['latest_pub_ts'] ?? time()))) . '</td>';
                    echo '<td>' . ($ev['allowed'] ? '<span style="color:#15803d;font-weight:700;">✔ Đủ điều kiện đăng mới</span>' : '<span style="color:#d97706;">⏭ Bỏ qua: ' . esc_html((string) $ev['reason']) . '</span>') . '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
            }
            echo '</div>';
        }
        echo '</div>';

        // Form cấu hình lịch 08:00 & 16:00 giờ VN
        echo '<form method="POST" style="background:#fff;border:1px solid #dcdcde;padding:20px;margin:14px 0;max-width:1180px;">';
        wp_nonce_field('dfh_news_admin_auto_save_settings', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="auto_save_settings">';
        echo '<h2 style="margin-top:0;">Cấu Hình Lịch Tự Động Đăng Bản Tin (08:00 &amp; 16:00 Giờ Việt Nam)</h2>';
        echo '<table class="form-table">';
        echo '<tr><th>Kích hoạt tự động</th><td><label><input type="checkbox" name="auto_enabled" value="1" ' . checked(! empty($cfg['enabled']), true, false) . '> <strong>Bật tự động tìm tin, tổng hợp bằng AI và đăng trực tiếp trạng thái Published</strong></label></td></tr>';
        echo '<tr><th>Giới hạn tối đa mỗi ngày</th><td><input type="number" name="auto_posts_per_day" min="1" max="4" value="' . (int) ($cfg['posts_per_day'] ?? 2) . '" style="width:80px;"> bản tin/ngày <span class="description">(Mặc định: tối đa <strong>2 bản tin/ngày</strong> — tự bỏ qua nếu không có tin mới đủ khác biệt)</span></td></tr>';
        echo '<tr><th>Khung giờ quét &amp; đăng (Giờ VN)</th><td>';
        echo 'Lượt 1 (Sáng): <input type="time" name="auto_slot_1" value="' . esc_attr((string) ($cfg['slot_1_time'] ?? '08:00')) . '" style="margin-right:16px;">';
        echo 'Lượt 2 (Chiều): <input type="time" name="auto_slot_2" value="' . esc_attr((string) ($cfg['slot_2_time'] ?? '16:00')) . '">';
        echo '<p class="description">Mặc định <strong>08:00</strong> và <strong>16:00</strong> giờ Việt Nam (UTC+7). Mỗi lượt chỉ đăng 1 sự kiện độc nhất; nếu nhiều nguồn đưa cùng 1 tin sẽ tự tổng hợp thành 1 bài duy nhất.</p>';
        echo '</td></tr>';
        echo '<tr><th>Độ mới của tin tức</th><td>Chỉ nhận tin đăng trong vòng <input type="number" name="auto_freshness_days" min="3" max="30" value="' . (int) ($cfg['freshness_days'] ?? 14) . '" style="width:70px;"> ngày gần nhất <span class="description">(Tuyệt đối không đăng tin cũ dưới dạng tin mới)</span></td></tr>';
        echo '<tr><th>Quy tắc chống trùng lặp</th><td><span style="color:#15803d;font-weight:700;">✔ Bắt buộc bật (5 tầng):</span> Kiểm tra toàn bộ bản tin cũ (nguồn tin, tiêu đề, dấu vết sự kiện, ngày cập nhật &amp; n-gram nội dung). Nếu không có tin mới đủ khác biệt sẽ <strong>bỏ qua lượt đăng</strong>, không tạo tin giả hay nội dung cho đủ số lượng.</td></tr>';
        echo '<tr><th>Nguồn tin xác thực</th><td>';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="auto_src_steam" value="1" ' . checked(! empty($cfg['source_steam_official']), true, false) . '> <strong>Ưu tiên #1:</strong> Steam Official Announcements API — Delta Force (AppID 2507950)</label>';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="auto_src_official" value="1" ' . checked(! empty($cfg['source_official_site']), true, false) . '> <strong>Ưu tiên #2:</strong> Trang chủ chính thức Delta Force (<code>playdeltaforce.com</code> &amp; <code>deltaforce.garena.com</code>)</label>';
        echo '<label style="display:block;"><input type="checkbox" name="auto_src_gaming" value="1" ' . checked(! empty($cfg['source_trusted_gaming']), true, false) . '> <strong>Ưu tiên #3:</strong> Google News RSS từ các trang tin game uy tín (cập nhật, sự kiện, bản đồ, vũ khí, chế độ chơi, giải đấu)</label>';
        echo '</td></tr>';
        echo '<tr><th>Cache &amp; SEO Sitemap</th><td><label><input type="checkbox" name="auto_purge_cache" value="1" ' . checked(! empty($cfg['auto_purge_cache']), true, false) . '> Tự động xóa LiteSpeed Cache &amp; làm mới Rank Math XML Sitemap ngay sau khi đăng bản tin</label></td></tr>';
        echo '</table>';
        echo '<p class="submit"><button type="submit" class="button button-primary">💾 Lưu Cấu Hình Tự Động</button></p>';
        echo '</form>';

        // Hướng dẫn Cron Job trên Hosting TENTEN
        echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #0284c7;padding:18px;margin:14px 0;max-width:1180px;">';
        echo '<h2 style="margin-top:0;">Cron Job Hosting TENTEN (Tự Chạy Đúng 08:00 &amp; 16:00 Không Cần Mở Antigravity)</h2>';
        echo '<p style="color:#475569;margin-top:0;">WP-Cron đã được đặt lịch mỗi 30 phút. Để đảm bảo chạy chính xác kể cả khi website ít lượt truy cập, thêm dòng sau vào <strong>cPanel / DirectAdmin → Cron Jobs</strong> trên Hosting TENTEN (chu kỳ <code>*/30 * * * *</code>):</p>';
        echo '<input type="text" readonly class="large-text code" style="padding:8px;background:#0f172a;color:#84cc16;" value="' . esc_attr('*/30 * * * * curl -fsS "' . $cronUrl . '" > /dev/null 2>&1') . '" onclick="this.select();">';
        echo '<form method="POST" style="margin-top:10px;" onsubmit="return confirm(\'Tạo lại token mới sẽ vô hiệu hóa lệnh Cron cũ cho tới khi bạn cập nhật lại trên Hosting. Tiếp tục?\');">';
        wp_nonce_field('dfh_news_admin_auto_rotate_token', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="auto_rotate_token">';
        echo '<button type="submit" class="button button-small">🔄 Tạo Lại Token Bảo Mật Cron</button>';
        echo '</form>';
        echo '</div>';

        // Nhật ký bản tin đã đăng & lỗi xảy ra
        echo '<h2>Nhật Ký Tự Động Đăng Bản Tin &amp; Chống Trùng Lặp (40 lượt gần nhất)</h2>';
        echo '<table class="widefat striped" style="max-width:1180px;"><thead><tr><th style="width:145px;">Thời Gian (VN)</th><th style="width:105px;">Nguồn Chạy</th><th style="width:120px;">Loại Tổng Hợp</th><th style="width:90px;">Trạng Thái</th><th style="width:72px;">SEO</th><th>Bản Tin / Nguồn / Chi Tiết</th></tr></thead><tbody>';
        if (empty($logs)) {
            echo '<tr><td colspan="6">Chưa có nhật ký nào. Bạn có thể bấm <strong>🔎 Quét &amp; Kiểm Tra Cụm Tin Mới</strong> hoặc <strong>▶ Chạy Tự Động Ngay</strong> để kiểm thử thực tế.</td></tr>';
        } else {
            foreach ($logs as $lg) {
                $st = (string) ($lg['status'] ?? '');
                $stColor = match ($st) {
                    'published' => '#15803d',
                    'skipped' => '#d97706',
                    default => '#dc2626',
                };
                $stLabel = match ($st) {
                    'published' => 'Đã đăng',
                    'skipped' => 'Bỏ qua',
                    default => 'Lỗi',
                };
                $modeText = match ((string) ($lg['mode'] ?? '')) {
                    'multi_source_news' => 'Tổng hợp đa nguồn',
                    'news' => 'Tin xác thực',
                    default => '—',
                };
                $pid = (int) ($lg['post_id'] ?? 0);
                echo '<tr>';
                echo '<td>' . esc_html((string) ($lg['time'] ?? '')) . '</td>';
                echo '<td><code>' . esc_html((string) ($lg['trigger'] ?? '')) . '</code></td>';
                echo '<td>' . esc_html($modeText) . '</td>';
                echo '<td><span style="display:inline-block;padding:2px 7px;border-radius:3px;color:#fff;font-size:11px;font-weight:700;background:' . esc_attr($stColor) . ';">' . esc_html($stLabel) . '</span></td>';
                echo '<td><strong>' . ((int) ($lg['seo_score'] ?? 0) > 0 ? ((int) $lg['seo_score'] . '/100') : '—') . '</strong></td>';
                echo '<td>';
                if ($pid > 0 && get_post($pid)) {
                    echo '<strong><a href="' . esc_url((string) get_permalink($pid)) . '" target="_blank">' . esc_html((string) ($lg['title'] ?? get_the_title($pid))) . ' ↗</a></strong> ';
                    echo '<a href="' . esc_url(add_query_arg('edit_news', $pid, $baseUrl)) . '" class="button button-small">Sửa</a><br>';
                }
                echo '<small style="color:#475569;">' . esc_html((string) ($lg['message'] ?? '')) . '</small>';
                echo '</td>';
                echo '</tr>';
            }
        }
        echo '</tbody></table>';
    }
}
