<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Trình Biên Tập Bản Tin AI (Gemini API) từ đường dẫn nguồn do Admin cung cấp.
 *
 * Nguyên tắc hoạt động:
 * - KHÔNG tự động tìm kiếm tin tức trên Google, KHÔNG dùng Google Search Grounding, KHÔNG dùng Google Custom Search API, KHÔNG chạy Cron tự động hằng ngày.
 * - Chỉ đọc một hoặc nhiều đường dẫn nguồn tin (HTTPS) do Admin trực tiếp nhập vào.
 * - Dùng Google Gemini API (API Key mã hóa AES-256-CBC ở máy chủ) để tổng hợp, dịch và biên tập bài tiếng Việt kèm tiêu đề, mô tả, chuyên mục, thẻ và SEO chuẩn Rank Math.
 * - Chỉ sử dụng hình ảnh có quyền sử dụng hợp lệ (ảnh báo chí chính thức từ tên miền phát hành Delta Force được nén WebP, hoặc ảnh chủ đề chiến thuật nội bộ — Admin có thể đổi bằng Media Library).
 * - Luôn lưu bài ở trạng thái Bản nháp (draft) để Admin xem trước, chỉnh sửa và chủ động xuất bản.
 * - Không bao giờ xóa bản tin thật đã xuất bản.
 */
final class DFH_News_AI_Editor
{
    public const LEGACY_CRON_HOOK = 'dfh_news_rss_sync_event';
    public const OPTION_SETTINGS = 'dfh_news_ai_editor_settings';
    public const OPTION_LEGACY_RSS_SETTINGS = 'dfh_news_rss_settings';
    public const OPTION_CRON_CLEARED = 'dfh_news_auto_cron_cleared_v240';
    public const OPTION_LOGS = 'dfh_news_ai_editor_logs';

    public static function init(): void
    {
        add_action('init', [self::class, 'maybe_clear_legacy_auto_cron'], 25);
    }

    /**
     * Hủy hoàn toàn mọi lịch tự động tìm kiếm bản tin hằng ngày còn sót lại từ phiên bản cũ (không xóa bản tin thật đã xuất bản).
     */
    public static function clear_legacy_auto_cron(): void
    {
        wp_clear_scheduled_hook(self::LEGACY_CRON_HOOK);
        delete_option('dfh_news_cron_secret_token');
        delete_option('dfh_news_hosting_cron_last_ping');
        delete_transient('dfh_news_rss_sync_lock');
    }

    public static function maybe_clear_legacy_auto_cron(): void
    {
        if (get_option(self::OPTION_CRON_CLEARED, '') === '1') {
            return;
        }
        self::clear_legacy_auto_cron();

        // Kế thừa an toàn Gemini API Key đã mã hóa từ cấu hình cũ (nếu Admin đã nhập trước đó) và loại bỏ hoàn toàn các cấu hình Google Search/RSS dư thừa
        $existing = get_option(self::OPTION_SETTINGS, null);
        if (! is_array($existing)) {
            $legacy = get_option(self::OPTION_LEGACY_RSS_SETTINGS, []);
            $migrated = self::default_settings();
            if (is_array($legacy)) {
                if (! empty($legacy['gemini_api_key_enc'])) {
                    $migrated['gemini_api_key_enc'] = (string) $legacy['gemini_api_key_enc'];
                }
                if (! empty($legacy['gemini_model'])) {
                    $migrated['gemini_model'] = sanitize_text_field((string) $legacy['gemini_model']);
                }
            }
            update_option(self::OPTION_SETTINGS, $migrated, false);
        }

        update_option(self::OPTION_CRON_CLEARED, '1', false);
    }

    /**
     * @return array<string, mixed>
     */
    public static function default_settings(): array
    {
        return [
            'gemini_model' => 'gemini-2.5-flash',
            'gemini_api_key_enc' => '',
            'auto_fetch_official_images' => true,
            'auto_purge_litespeed' => true,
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
        $merged = array_merge(self::default_settings(), $saved);
        $deprecated = ['gemini-2.0-flash', 'gemini-1.5-flash', 'gemini-1.5-pro', 'gemini-pro'];
        if (in_array(strtolower(trim((string) ($merged['gemini_model'] ?? ''))), $deprecated, true)) {
            $merged['gemini_model'] = 'gemini-2.5-flash';
            update_option(self::OPTION_SETTINGS, $merged, false);
        }

        return $merged;
    }

    /**
     * Lưu cấu hình Gemini API từ trang Admin (mã hóa AES-256-CBC ở máy chủ).
     *
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, message: string}
     */
    public static function save_settings_from_admin(array $post, int $admin_id): array
    {
        $cur = self::get_settings();
        $model = sanitize_text_field(wp_unslash((string) ($post['ai_gemini_model'] ?? 'gemini-2.5-flash')));
        if ($model === '') {
            $model = 'gemini-2.5-flash';
        }

        $gemKeyEnc = (string) ($cur['gemini_api_key_enc'] ?? '');
        $newGem = trim((string) wp_unslash((string) ($post['ai_gemini_api_key'] ?? '')));
        if ($newGem !== '') {
            $gemKeyEnc = DFH_TOTP::encrypt_secret($newGem);
        } elseif (! empty($post['ai_clear_gemini_key'])) {
            $gemKeyEnc = '';
        }

        $updated = [
            'gemini_model' => $model,
            'gemini_api_key_enc' => $gemKeyEnc,
            'auto_fetch_official_images' => ! empty($post['ai_auto_fetch_official_images']),
            'auto_purge_litespeed' => ! empty($post['ai_auto_purge_litespeed']),
        ];

        update_option(self::OPTION_SETTINGS, $updated, false);
        self::clear_legacy_auto_cron();

        if ($admin_id > 0 && class_exists('DFH_DB')) {
            DFH_DB::audit($admin_id, 'admin.news_ai.settings_saved', 'news_ai', null, 'Cập nhật cấu hình Gemini API biên tập bản tin (Model: ' . $model . ')');
        }

        return ['ok' => true, 'message' => 'Đã lưu cấu hình Gemini API biên tập bản tin thành công.'];
    }

    /**
     * Làm mới bộ nhớ đệm LiteSpeed Cache & Rank Math XML Sitemap khi Admin xuất bản bản tin.
     *
     * @param  list<int>  $postIds
     */
    public static function purge_cache_for_news(array $postIds = []): bool
    {
        $purged = false;
        foreach ($postIds as $pid) {
            if ($pid > 0) {
                do_action('litespeed_purge_post', (int) $pid);
                $purged = true;
            }
        }
        do_action('litespeed_purge_posttype', DFH_News::CPT);
        do_action('litespeed_purge_url', home_url('/'));
        if (class_exists('DFH_News')) {
            do_action('litespeed_purge_url', DFH_News::news_portal_url());
        }
        if (defined('LSCWP_V') || class_exists('LiteSpeed_Cache_API') || has_action('litespeed_purge_url')) {
            $purged = true;
        }
        if (function_exists('wp_cache_flush_group')) {
            @wp_cache_flush_group('posts');
        }
        do_action('rank_math/sitemap/invalidate');

        return $purged;
    }

    /**
     * Kiểm tra kết nối Google Gemini API từ trang Admin (tuyệt đối không lộ API Key).
     *
     * @return array{ok: bool, message: string}
     */
    public static function test_gemini_connection(): array
    {
        $cfg = self::get_settings();
        if (empty($cfg['gemini_api_key_enc'])) {
            return ['ok' => false, 'message' => 'Chưa nhập Gemini API Key. Vui lòng nhập và lưu cấu hình trước khi kiểm tra.'];
        }
        $apiKey = DFH_TOTP::decrypt_secret((string) $cfg['gemini_api_key_enc']);
        if ($apiKey === '') {
            return ['ok' => false, 'message' => 'Không thể giải mã Gemini API Key. Vui lòng nhập lại khóa API mới.'];
        }
        $model = (string) ($cfg['gemini_model'] ?? 'gemini-2.0-flash');
        $sampleSources = [[
            'url' => 'https://www.playdeltaforce.com/',
            'source_name' => 'playdeltaforce.com',
            'title' => 'Delta Force Season Update Briefing',
            'description' => 'Team Jade announces upcoming Operations map improvements and Operator balance updates.',
            'excerpt_text' => 'Team Jade shares updates for Delta Force Operations mode, Operator gadgets, and Zero Dam tactical routes.',
            'pub_date' => current_time('mysql'),
        ]];

        $res = self::call_gemini_editor($sampleSources, $apiKey, $model, '');
        if (is_array($res) && ! empty($res['title_vi'])) {
            return [
                'ok' => true,
                'message' => 'Kết nối Google Gemini (' . $model . ') thành công! Tiêu đề thử nghiệm: ' . (string) $res['title_vi'],
            ];
        }

        return [
            'ok' => false,
            'message' => 'Không thể kết nối Google Gemini (' . $model . '). Vui lòng kiểm tra lại API Key, tên model hoặc tường lửa outbound của Hosting TENTEN.',
        ];
    }

    /**
     * Đọc một hoặc nhiều đường dẫn nguồn do Admin cung cấp, gọi Gemini tổng hợp/dịch/biên tập và lưu thành Bản nháp (draft) để Admin xem trước, chỉnh sửa và xuất bản.
     *
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, created_ids: list<int>, errors: list<string>, message: string}
     */
    public static function generate_drafts_from_urls(array $post, int $admin_id): array
    {
        $rawUrls = (string) wp_unslash((string) ($post['source_urls'] ?? ''));
        $customNote = trim(sanitize_textarea_field(wp_unslash((string) ($post['editorial_note'] ?? ''))));
        $combineSources = ! empty($post['combine_sources']);
        $forceCatSlug = sanitize_title((string) ($post['preferred_category'] ?? ''));

        $lines = preg_split('/\r\n|\r|\n/', $rawUrls) ?: [];
        $urls = [];
        foreach ($lines as $line) {
            $u = trim($line);
            if ($u === '') {
                continue;
            }
            $u = esc_url_raw($u);
            if ($u !== '' && preg_match('#^https://#i', $u) && ! in_array($u, $urls, true)) {
                $urls[] = $u;
            }
            if (count($urls) >= 10) {
                break;
            }
        }

        if (empty($urls)) {
            return [
                'ok' => false,
                'created_ids' => [],
                'errors' => ['Vui lòng nhập ít nhất 1 đường dẫn nguồn hợp lệ bắt đầu bằng https:// (mỗi dòng 1 đường dẫn).'],
                'message' => 'Vui lòng nhập ít nhất 1 đường dẫn nguồn tin hợp lệ (https://...).',
            ];
        }

        if (class_exists('DFH_News_Seed')) {
            DFH_News_Seed::ensure_categories();
        }

        $cfg = self::get_settings();
        $apiKey = ! empty($cfg['gemini_api_key_enc']) ? DFH_TOTP::decrypt_secret((string) $cfg['gemini_api_key_enc']) : '';
        $model = (string) ($cfg['gemini_model'] ?? 'gemini-2.0-flash');

        $fetchedSources = [];
        $errors = [];
        foreach ($urls as $u) {
            $f = self::fetch_source_url($u);
            if (! $f['ok']) {
                $errors[] = $u . ': ' . $f['error'];
                continue;
            }
            $fetchedSources[] = $f['data'];
        }

        if (empty($fetchedSources)) {
            $errMsg = 'Không thể đọc nội dung từ các đường dẫn đã nhập: ' . implode(' | ', $errors);
            self::append_log([
                'time' => current_time('mysql'),
                'urls_count' => count($urls),
                'created_count' => 0,
                'ai_used' => $apiKey !== '',
                'mode' => $combineSources ? 'combine' : 'per_url',
                'message' => $errMsg,
            ]);

            return ['ok' => false, 'created_ids' => [], 'errors' => $errors, 'message' => $errMsg];
        }

        $createdIds = [];
        $aiSuccessCount = 0;

        if ($combineSources && count($fetchedSources) > 1) {
            $edited = self::synthesize_sources($fetchedSources, $apiKey, $model, $customNote, $forceCatSlug);
            if (! empty($edited['ai_used'])) {
                $aiSuccessCount++;
            }
            $pid = self::save_draft_article($fetchedSources, $edited, $cfg, $admin_id);
            if ($pid > 0) {
                $createdIds[] = $pid;
            } else {
                $errors[] = 'Không thể lưu bản nháp tổng hợp vào cơ sở dữ liệu.';
            }
        } else {
            foreach ($fetchedSources as $src) {
                $edited = self::synthesize_sources([$src], $apiKey, $model, $customNote, $forceCatSlug);
                if (! empty($edited['ai_used'])) {
                    $aiSuccessCount++;
                }
                $pid = self::save_draft_article([$src], $edited, $cfg, $admin_id);
                if ($pid > 0) {
                    $createdIds[] = $pid;
                } else {
                    $errors[] = 'Không thể lưu bản nháp cho nguồn: ' . (string) $src['url'];
                }
            }
        }

        $msg = 'Đã tạo ' . count($createdIds) . ' bản tin nháp từ ' . count($fetchedSources) . ' nguồn do Admin cung cấp';
        if ($apiKey === '') {
            $msg .= ' (đang dùng chế độ trích xuất cơ bản vì chưa nhập Gemini API Key).';
        } elseif ($aiSuccessCount > 0) {
            $msg .= ' bằng Gemini API (' . $model . ') — sẵn sàng xem trước, chỉnh sửa và xuất bản.';
        } else {
            $msg .= ' (Gemini API phản hồi lỗi nên đã lưu bản nháp trích xuất an toàn để Admin chỉnh sửa).';
        }
        if (! empty($errors)) {
            $msg .= ' Lỗi bỏ qua: ' . count($errors) . ' nguồn.';
        }

        self::append_log([
            'time' => current_time('mysql'),
            'urls_count' => count($urls),
            'created_count' => count($createdIds),
            'ai_used' => $aiSuccessCount > 0,
            'mode' => ($combineSources && count($fetchedSources) > 1) ? 'combine' : 'per_url',
            'message' => $msg,
        ]);

        if ($admin_id > 0) {
            set_transient('dfh_news_ai_recent_drafts_' . $admin_id, $createdIds, 3600);
            if (class_exists('DFH_DB')) {
                DFH_DB::audit($admin_id, 'admin.news_ai.generated_drafts', 'news_ai', $createdIds[0] ?? null, $msg, ['created_ids' => $createdIds]);
            }
        }

        return [
            'ok' => ! empty($createdIds),
            'created_ids' => $createdIds,
            'errors' => $errors,
            'message' => $msg,
        ];
    }

    /**
     * Tạo bản nháp bài viết chuẩn SEO theo Chủ đề / Từ khóa / Ghi chú thực tế do Admin cung cấp.
     * Tuyệt đối KHÔNG tự bịa thông tin/số liệu/sự kiện và LUÔN lưu ở trạng thái Bản nháp (draft) để Admin kiểm tra, chỉnh sửa và xác nhận đăng.
     *
     * @param  array<string, mixed>  $post
     * @return array{ok: bool, post_id: int, message: string}
     */
    public static function generate_seo_draft_from_topic(array $post, int $admin_id): array
    {
        $topic = trim(sanitize_text_field(wp_unslash((string) ($post['seo_topic'] ?? ''))));
        $focusKw = trim(sanitize_text_field(wp_unslash((string) ($post['seo_focus_keyword'] ?? ''))));
        $secKw = trim(sanitize_text_field(wp_unslash((string) ($post['seo_secondary_keywords'] ?? ''))));
        $catSlug = sanitize_title((string) ($post['seo_category'] ?? ''));
        $schemaType = trim(sanitize_text_field((string) ($post['seo_schema_type'] ?? '')));
        $factsNote = trim(sanitize_textarea_field(wp_unslash((string) ($post['seo_facts_note'] ?? ''))));
        $refUrl = esc_url_raw(trim(wp_unslash((string) ($post['seo_ref_url'] ?? ''))));
        $refName = trim(sanitize_text_field(wp_unslash((string) ($post['seo_ref_name'] ?? ''))));

        if ($topic === '') {
            return ['ok' => false, 'post_id' => 0, 'message' => 'Vui lòng nhập Chủ đề bài viết Delta Force cần tạo.'];
        }
        if ($focusKw === '') {
            $focusKw = mb_substr($topic, 0, 60);
        }

        if (class_exists('DFH_News_Seed')) {
            DFH_News_Seed::ensure_categories();
        }

        $allowedCats = ['su-kien', 'tin-tuc-cap-nhat', 'ban-va', 'huong-dan', 'safe-box-nhiem-vu', 'vat-pham-trang-bi', 'ban-do', 'nhan-vat-operator', 'cong-dong'];
        if (! in_array($catSlug, $allowedCats, true)) {
            $catSlug = self::classify_category($topic, $focusKw . ' ' . $factsNote);
        }
        if (! in_array($schemaType, ['NewsArticle', 'Article', 'HowTo'], true)) {
            $schemaType = class_exists('DFH_News_SEO') ? DFH_News_SEO::recommend_schema_for_category($catSlug) : 'NewsArticle';
        }

        // Nếu Admin có đính kèm URL nguồn tham khảo hợp lệ (HTTPS), tự đọc thêm dữ liệu nguồn để bám sát sự thật
        $fetchedRef = null;
        if ($refUrl !== '' && preg_match('#^https://#i', $refUrl)) {
            $f = self::fetch_source_url($refUrl);
            if ($f['ok']) {
                $fetchedRef = $f['data'];
                if ($refName === '' && ! empty($fetchedRef['source_name'])) {
                    $refName = (string) $fetchedRef['source_name'];
                }
            }
        }

        $cfg = self::get_settings();
        $apiKey = ! empty($cfg['gemini_api_key_enc']) ? DFH_TOTP::decrypt_secret((string) $cfg['gemini_api_key_enc']) : '';
        $model = (string) ($cfg['gemini_model'] ?? 'gemini-2.0-flash');

        $aiData = null;
        if ($apiKey !== '') {
            $aiData = self::call_gemini_seo_topic($topic, $focusKw, $secKw, $catSlug, $schemaType, $factsNote, $fetchedRef, $apiKey, $model);
        }

        $relSvc = self::related_service_for_category($catSlug);
        $svcMap = DFH_News::service_catalog_map();
        $svcMeta = $svcMap[$relSvc] ?? $svcMap['keo-lao-ban'];
        $svcUrl = DFH_Roles_Auth::page_url($svcMeta['page_slug']);
        $portalUrl = DFH_News::news_portal_url();

        if (is_array($aiData) && ! empty($aiData['title_vi'])) {
            $edited = self::format_ai_seo_payload($aiData, $catSlug, $focusKw, $secKw, $schemaType, $relSvc, $svcMeta, $svcUrl, $portalUrl, $fetchedRef ? [$fetchedRef] : []);
        } else {
            // Khung bài viết chuẩn SEO an toàn khi chưa có Gemini API Key (tuyệt đối không bịa số liệu/sự kiện)
            $cleanTitle = mb_substr($topic, 0, 110);
            $cleanSlug = class_exists('DFH_News_SEO') ? DFH_News_SEO::vietnamese_slug($focusKw . ' ' . $cleanTitle, 9) : sanitize_title($cleanTitle);
            $seoTitle = mb_substr($cleanTitle, 0, 62);
            $seoDesc = mb_substr('Tìm hiểu chi tiết về ' . $focusKw . ' trong game Delta Force: tổng quan, hướng dẫn áp dụng thực chiến và lưu ý quan trọng cho người chơi tại Delta Force TAC-COM.', 0, 156);
            $secList = array_values(array_filter(array_map('trim', explode(',', $secKw))));
            if (count($secList) < 2) {
                $secList = array_values(array_unique(array_merge($secList, ['Delta Force', 'Delta Force TAC-COM', 'mẹo chơi Delta Force'])));
            }
            $factsBlock = $factsNote !== ''
                ? '<p>' . esc_html($factsNote) . '</p>'
                : ($fetchedRef && ! empty($fetchedRef['description'])
                    ? '<p>' . esc_html((string) $fetchedRef['description']) . '</p>'
                    : '<p>[Admin điền thông tin đã kiểm chứng từ nhà phát hành hoặc trải nghiệm thực tế về ' . esc_html($focusKw) . ' tại đây.]</p>');

            $html = '<p><strong>' . esc_html($focusKw) . '</strong> là một trong những nội dung được cộng đồng người chơi Delta Force quan tâm khi tối ưu trải nghiệm thi đấu và quản lý tài nguyên trong game. Bài viết dưới đây tổng hợp các điểm cốt lõi, bố cục rõ ràng và dễ áp dụng.</p>'
                . '<h2>Tổng quan về ' . esc_html($focusKw) . ' trong Delta Force</h2>'
                . $factsBlock
                . '<h3>Những điểm quan trọng cần nắm rõ</h3>'
                . '<ul>'
                . '<li>Kiểm tra kỹ thông báo chính thức trong game trước khi thay đổi trang bị hoặc kế hoạch chơi.</li>'
                . '<li>Chuẩn bị trang bị, bản đồ và phối hợp đội hình phù hợp với mục tiêu từng trận đấu.</li>'
                . '</ul>'
                . '<h2>Hướng dẫn áp dụng thực chiến và mẹo tối ưu</h2>'
                . '<p>Để đạt hiệu quả cao nhất với ' . esc_html($focusKw) . ', người chơi nên tập trung vào kỷ luật di chuyển, kiểm soát tầm nhìn và phân bổ tài nguyên hợp lý theo từng giai đoạn của trận đấu.</p>'
                . '<h3>Lưu ý tránh lỗi thường gặp</h3>'
                . '<p>Nếu bạn muốn tiết kiệm thời gian hoặc cần đồng đội hỗ trợ trực tiếp trong game, có thể tham khảo <a href="' . esc_url($svcUrl) . '">' . esc_html($svcMeta['label']) . '</a> hoặc xem thêm các cẩm nang khác tại <a href="' . esc_url($portalUrl) . '">Bản tin Delta Force</a>.</p>'
                . '<h2>Kết luận</h2>'
                . '<p>Hy vọng nội dung về <strong>' . esc_html($focusKw) . '</strong> sẽ giúp bạn chủ động hơn trong quá trình trải nghiệm Delta Force. Hãy kiểm tra và cập nhật thêm thông tin thực tế trước khi xuất bản bài viết.</p>';

            $edited = [
                'title_vi' => $cleanTitle,
                'slug_ascii' => $cleanSlug,
                'excerpt_vi' => $seoDesc,
                'content_html' => wp_kses_post($html),
                'category_slug' => $catSlug,
                'tags' => array_slice(array_values(array_unique(array_merge(['Delta Force', $focusKw], $secList))), 0, 6),
                'focus_keyword' => $focusKw,
                'secondary_keywords' => implode(', ', array_slice($secList, 0, 5)),
                'seo_title' => $seoTitle,
                'seo_desc' => $seoDesc,
                'cover_alt' => mb_substr($focusKw . ' - Minh họa bài viết Delta Force TAC-COM', 0, 125),
                'schema_type' => $schemaType,
                'related_service' => $relSvc,
                'ai_used' => false,
            ];
        }

        $sources = $fetchedRef ? [$fetchedRef] : [[
            'url' => $refUrl,
            'source_name' => $refName !== '' ? $refName : 'Ban biên tập Delta Force TAC-COM',
            'title' => $topic,
            'description' => $factsNote,
            'excerpt_text' => $factsNote,
            'image_url' => '',
            'pub_date' => current_time('mysql'),
        ]];

        $postId = self::save_draft_article($sources, $edited, $cfg, $admin_id);
        if ($postId <= 0) {
            return ['ok' => false, 'post_id' => 0, 'message' => 'Không thể lưu bản nháp bài viết SEO vào cơ sở dữ liệu.'];
        }

        $msg = ! empty($edited['ai_used'])
            ? 'Đã tạo bản nháp bài viết chuẩn SEO #' . $postId . ' bằng Gemini (' . $model . '). Vui lòng xem trước, kiểm tra bảng đánh giá SEO và xác nhận xuất bản.'
            : 'Đã tạo khung bản nháp bài viết chuẩn SEO #' . $postId . ' (chế độ dàn ý an toàn vì chưa có/không kết nối được Gemini API). Vui lòng hoàn thiện nội dung và kiểm tra trước khi xuất bản.';

        self::append_log([
            'time' => current_time('mysql'),
            'urls_count' => $refUrl !== '' ? 1 : 0,
            'created_count' => 1,
            'ai_used' => ! empty($edited['ai_used']),
            'mode' => 'seo_topic',
            'message' => $msg,
        ]);

        if ($admin_id > 0) {
            set_transient('dfh_news_ai_recent_drafts_' . $admin_id, [$postId], 3600);
            if (class_exists('DFH_DB')) {
                DFH_DB::audit($admin_id, 'admin.news_seo.generated_topic', 'news', $postId, $msg);
            }
        }

        return ['ok' => true, 'post_id' => $postId, 'message' => $msg];
    }

    /**
     * Tải và trích xuất nội dung sạch từ 1 đường dẫn nguồn HTTPS do Admin cung cấp (dùng wp_safe_remote_get chống SSRF).
     *
     * @return array{ok: bool, data: array<string, string>, error: string}
     */
    public static function fetch_source_url(string $url): array
    {
        $url = esc_url_raw(trim($url));
        if ($url === '' || ! preg_match('#^https://#i', $url)) {
            return ['ok' => false, 'data' => [], 'error' => 'Đường dẫn phải bắt đầu bằng https://'];
        }

        $resp = wp_safe_remote_get($url, [
            'timeout' => 20,
            'redirection' => 4,
            'sslverify' => true,
            'headers' => [
                'User-Agent' => 'DeltaForceTacCom-EditorialAssistant/2.4 (+WordPress)',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'vi-VN,vi;q=0.9,en-US;q=0.8,en;q=0.7',
            ],
        ]);

        if (is_wp_error($resp)) {
            return ['ok' => false, 'data' => [], 'error' => $resp->get_error_message()];
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'data' => [], 'error' => 'Máy chủ nguồn trả về mã HTTP ' . $code];
        }

        $body = (string) wp_remote_retrieve_body($resp);
        if ($body === '') {
            return ['ok' => false, 'data' => [], 'error' => 'Nội dung trang nguồn trống.'];
        }
        if (strlen($body) > 2 * 1024 * 1024) {
            $body = substr($body, 0, 2 * 1024 * 1024);
        }

        $host = strtolower((string) (wp_parse_url($url, PHP_URL_HOST) ?: 'Nguồn tin'));
        $hostClean = preg_replace('/^www\./', '', $host) ?: $host;

        $ogTitle = self::extract_meta_content($body, 'property', 'og:title')
            ?: self::extract_meta_content($body, 'name', 'twitter:title');
        $htmlTitle = '';
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $body, $tm)) {
            $htmlTitle = trim(html_entity_decode(wp_strip_all_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        $title = trim($ogTitle !== '' ? $ogTitle : $htmlTitle);
        if ($title === '') {
            $title = 'Bản tin từ ' . $hostClean;
        }

        $desc = self::extract_meta_content($body, 'property', 'og:description')
            ?: self::extract_meta_content($body, 'name', 'description')
            ?: self::extract_meta_content($body, 'name', 'twitter:description');

        $ogImage = self::extract_meta_content($body, 'property', 'og:image')
            ?: self::extract_meta_content($body, 'name', 'twitter:image');
        $ogImage = $ogImage !== '' ? esc_url_raw($ogImage) : '';

        $pubRaw = self::extract_meta_content($body, 'property', 'article:published_time')
            ?: self::extract_meta_content($body, 'name', 'pubdate');
        $pubTs = $pubRaw !== '' ? (int) strtotime($pubRaw) : 0;
        $pubDate = $pubTs > 0 ? wp_date('Y-m-d H:i:s', $pubTs) : current_time('mysql');

        $siteName = self::extract_meta_content($body, 'property', 'og:site_name') ?: $hostClean;

        // Trích xuất đoạn văn bản chính (bỏ script, style, nav, header, footer, aside)
        $cleanHtml = (string) preg_replace('#<(script|style|noscript|svg|iframe|nav|header|footer|aside|form)[^>]*>.*?</\1>#is', ' ', $body);
        if (preg_match('/<article[^>]*>(.*?)<\/article>/is', $cleanHtml, $am) && strlen($am[1]) > 300) {
            $cleanHtml = $am[1];
        } elseif (preg_match('/<main[^>]*>(.*?)<\/main>/is', $cleanHtml, $mm) && strlen($mm[1]) > 300) {
            $cleanHtml = $mm[1];
        }
        $plain = html_entity_decode(wp_strip_all_tags($cleanHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim((string) preg_replace('/\s+/u', ' ', $plain));
        if (mb_strlen($plain) > 6000) {
            $plain = mb_substr($plain, 0, 6000);
        }

        return [
            'ok' => true,
            'error' => '',
            'data' => [
                'url' => $url,
                'source_name' => mb_substr(sanitize_text_field($siteName), 0, 120),
                'title' => mb_substr(sanitize_text_field($title), 0, 220),
                'description' => mb_substr(sanitize_textarea_field($desc), 0, 500),
                'excerpt_text' => $plain,
                'image_url' => self::is_allowed_press_image_url($ogImage) ? $ogImage : '',
                'pub_date' => $pubDate,
            ],
        ];
    }

    private static function extract_meta_content(string $html, string $attr, string $value): string
    {
        $vEsc = preg_quote($value, '/');
        $patterns = [
            '/<meta[^>]+' . $attr . '=["\']' . $vEsc . '["\'][^>]+content=["\']([^"\']+)["\']/i',
            '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+' . $attr . '=["\']' . $vEsc . '["\']/i',
        ];
        foreach ($patterns as $pat) {
            if (preg_match($pat, $html, $m)) {
                return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        return '';
    }

    /**
     * Tổng hợp, dịch và biên tập bài viết tiếng Việt từ các nguồn đã đọc bằng Gemini API (không dùng Google Search).
     *
     * @param  list<array<string, string>>  $sources
     * @return array<string, mixed>
     */
    private static function synthesize_sources(array $sources, string $apiKey, string $model, string $customNote, string $forceCatSlug): array
    {
        $first = $sources[0];
        $fallbackCat = $forceCatSlug !== ''
            ? $forceCatSlug
            : self::classify_category((string) $first['title'], (string) $first['description'] . ' ' . mb_substr((string) $first['excerpt_text'], 0, 600));

        $aiData = null;
        if ($apiKey !== '') {
            $aiData = self::call_gemini_editor($sources, $apiKey, $model, $customNote);
        }

        $allowedCats = ['su-kien', 'tin-tuc-cap-nhat', 'ban-va', 'huong-dan', 'safe-box-nhiem-vu', 'vat-pham-trang-bi', 'ban-do', 'nhan-vat-operator', 'cong-dong'];

        if (is_array($aiData) && ! empty($aiData['title_vi'])) {
            $catSlug = $forceCatSlug !== '' && in_array($forceCatSlug, $allowedCats, true)
                ? $forceCatSlug
                : (in_array((string) ($aiData['category_slug'] ?? ''), $allowedCats, true) ? (string) $aiData['category_slug'] : $fallbackCat);

            $focusKw = trim(sanitize_text_field((string) ($aiData['focus_keyword'] ?? '')));
            if ($focusKw === '') {
                $focusKw = mb_substr(trim(sanitize_text_field((string) $aiData['title_vi'])), 0, 55);
            }
            $secKw = is_array($aiData['secondary_keywords'] ?? null)
                ? implode(', ', array_map('sanitize_text_field', (array) $aiData['secondary_keywords']))
                : trim(sanitize_text_field((string) ($aiData['secondary_keywords'] ?? '')));
            $schemaType = in_array((string) ($aiData['schema_type'] ?? ''), ['NewsArticle', 'Article', 'HowTo'], true)
                ? (string) $aiData['schema_type']
                : (class_exists('DFH_News_SEO') ? DFH_News_SEO::recommend_schema_for_category($catSlug) : 'NewsArticle');
            $relSvc = self::related_service_for_category($catSlug);
            $svcMap = DFH_News::service_catalog_map();
            $svcMeta = $svcMap[$relSvc] ?? $svcMap['keo-lao-ban'];

            return self::format_ai_seo_payload(
                $aiData,
                $catSlug,
                $focusKw,
                $secKw,
                $schemaType,
                $relSvc,
                $svcMeta,
                DFH_Roles_Auth::page_url($svcMeta['page_slug']),
                DFH_News::news_portal_url(),
                $sources
            );
        }

        // Fallback an toàn nếu chưa có Gemini API Key hoặc gọi API lỗi (chỉ trích xuất nội dung sạch, tuyệt đối không chèn ghi chú Admin vào bài viết)
        $fallbackTitle = mb_substr((string) $first['title'], 0, 180);
        $fallbackExcerpt = (string) ($first['description'] !== '' ? $first['description'] : mb_substr((string) $first['excerpt_text'], 0, 240));
        $fallbackSlug = class_exists('DFH_News_SEO') ? DFH_News_SEO::vietnamese_slug($fallbackTitle, 9) : sanitize_title($fallbackTitle);
        $relSvc = self::related_service_for_category($fallbackCat);
        $svcMap = DFH_News::service_catalog_map();
        $svcMeta = $svcMap[$relSvc] ?? $svcMap['keo-lao-ban'];
        $fallbackHtml = '<p>' . esc_html($fallbackExcerpt !== '' ? $fallbackExcerpt : 'Bản tin Delta Force được tổng hợp từ nguồn tham khảo chính thức.') . '</p>'
            . '<h2>Tổng quan từ nguồn tham khảo</h2>'
            . '<p>' . esc_html($fallbackExcerpt !== '' ? $fallbackExcerpt : 'Nội dung chính đang chờ biên tập viên rà soát chi tiết trước khi xuất bản.') . '</p>'
            . '<h2>Kết luận</h2>'
            . '<p>Theo dõi thêm tin tức tại <a href="' . esc_url(DFH_News::news_portal_url()) . '">Bản tin Delta Force</a> hoặc tham khảo <a href="' . esc_url(DFH_Roles_Auth::page_url($svcMeta['page_slug'])) . '">' . esc_html($svcMeta['label']) . '</a>.</p>';

        return [
            'title_vi' => $fallbackTitle,
            'slug_ascii' => $fallbackSlug,
            'excerpt_vi' => mb_substr($fallbackExcerpt, 0, 260),
            'content_html' => wp_kses_post($fallbackHtml),
            'category_slug' => $fallbackCat,
            'tags' => ['Delta Force', sanitize_text_field((string) $first['source_name'])],
            'focus_keyword' => mb_substr($fallbackTitle, 0, 55),
            'secondary_keywords' => 'Delta Force, ' . sanitize_text_field((string) $first['source_name']),
            'seo_title' => mb_substr($fallbackTitle, 0, 65),
            'seo_desc' => mb_substr($fallbackExcerpt, 0, 158),
            'cover_alt' => mb_substr($fallbackTitle . ' - Delta Force TAC-COM', 0, 125),
            'schema_type' => class_exists('DFH_News_SEO') ? DFH_News_SEO::recommend_schema_for_category($fallbackCat) : 'NewsArticle',
            'related_service' => $relSvc,
            'ai_used' => false,
        ];
    }

    /**
     * Chuẩn hóa JSON trả về từ Gemini thành HTML chuẩn SEO (Mở bài, H2/H3, liên kết nội bộ, Kết luận, từ khóa, ALT, Schema).
     *
     * @param  array<string, mixed>  $aiData
     * @param  array{label: string, desc: string, page_slug: string, cta: string}  $svcMeta
     * @param  list<array<string, string>>  $sources
     * @return array<string, mixed>
     */
    public static function format_ai_seo_payload(
        array $aiData,
        string $catSlug,
        string $fallbackFocusKw,
        string $fallbackSecKw,
        string $schemaType,
        string $relSvc,
        array $svcMeta,
        string $svcUrl,
        string $portalUrl,
        array $sources
    ): array {
        $html = '';
        $intro = trim(sanitize_textarea_field((string) ($aiData['intro_vi'] ?? $aiData['excerpt_vi'] ?? '')));
        if ($intro !== '') {
            $html .= '<p>' . esc_html($intro) . '</p>';
        }

        foreach (array_slice((array) ($aiData['sections'] ?? []), 0, 6) as $sec) {
            if (! is_array($sec)) {
                continue;
            }
            $h2 = trim(sanitize_text_field((string) ($sec['heading'] ?? '')));
            if ($h2 !== '') {
                $html .= '<h2>' . esc_html($h2) . '</h2>';
            }
            foreach (array_slice((array) ($sec['paragraphs'] ?? []), 0, 4) as $para) {
                $pClean = trim(sanitize_textarea_field((string) $para));
                if ($pClean !== '') {
                    $html .= '<p>' . esc_html($pClean) . '</p>';
                }
            }
            foreach (array_slice((array) ($sec['subsections'] ?? []), 0, 4) as $sub) {
                if (! is_array($sub)) {
                    continue;
                }
                $h3 = trim(sanitize_text_field((string) ($sub['subheading'] ?? '')));
                if ($h3 !== '') {
                    $html .= '<h3>' . esc_html($h3) . '</h3>';
                }
                foreach (array_slice((array) ($sub['paragraphs'] ?? []), 0, 3) as $sp) {
                    $spClean = trim(sanitize_textarea_field((string) $sp));
                    if ($spClean !== '') {
                        $html .= '<p>' . esc_html($spClean) . '</p>';
                    }
                }
            }
            $bullets = [];
            foreach (array_slice((array) ($sec['bullets'] ?? []), 0, 6) as $b) {
                $bClean = trim(sanitize_text_field((string) $b));
                if ($bClean !== '') {
                    $bullets[] = '<li>' . esc_html($bClean) . '</li>';
                }
            }
            if (! empty($bullets)) {
                $html .= '<ul>' . implode('', $bullets) . '</ul>';
            }
        }

        $conclusion = trim(sanitize_textarea_field((string) ($aiData['conclusion_vi'] ?? $aiData['player_takeaway_vi'] ?? '')));
        $anchorText = trim(sanitize_text_field((string) ($aiData['internal_link_anchor'] ?? $svcMeta['label'])));
        if ($anchorText === '') {
            $anchorText = $svcMeta['label'];
        }
        $html .= '<h2>Kết luận và lưu ý dành cho người chơi Delta Force</h2>';
        if ($conclusion !== '') {
            $html .= '<p>' . esc_html($conclusion) . '</p>';
        }
        $html .= '<p>Để trải nghiệm hiệu quả hơn, bạn có thể tham khảo <a href="' . esc_url($svcUrl) . '">' . esc_html($anchorText) . '</a> hoặc cập nhật thêm cẩm nang mới nhất tại <a href="' . esc_url($portalUrl) . '">Bản tin Delta Force TAC-COM</a>.</p>';

        if (count($sources) > 1) {
            $srcLinks = [];
            foreach ($sources as $s) {
                if (! empty($s['url'])) {
                    $srcLinks[] = '<li><a href="' . esc_url((string) $s['url']) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html((string) $s['source_name'] . ' — ' . (string) $s['title']) . '</a></li>';
                }
            }
            if (! empty($srcLinks)) {
                $html .= '<h2>Nguồn tin tham khảo</h2><ul>' . implode('', $srcLinks) . '</ul>';
            }
        }

        $titleVi = mb_substr(trim(sanitize_text_field((string) $aiData['title_vi'])), 0, 180);
        $focusKw = trim(sanitize_text_field((string) ($aiData['focus_keyword'] ?? $fallbackFocusKw)));
        if ($focusKw === '') {
            $focusKw = mb_substr($titleVi, 0, 55);
        }
        $secList = [];
        if (is_array($aiData['secondary_keywords'] ?? null)) {
            foreach ((array) $aiData['secondary_keywords'] as $sk) {
                $skClean = trim(sanitize_text_field((string) $sk));
                if ($skClean !== '' && mb_strtolower($skClean, 'UTF-8') !== mb_strtolower($focusKw, 'UTF-8')) {
                    $secList[] = $skClean;
                }
            }
        } elseif ($fallbackSecKw !== '') {
            $secList = array_values(array_filter(array_map('trim', explode(',', $fallbackSecKw))));
        }
        $secList = array_slice(array_values(array_unique($secList)), 0, 5);

        $excerptVi = mb_substr(trim(sanitize_textarea_field((string) ($aiData['excerpt_vi'] ?? $intro))), 0, 280);
        $seoTitle = mb_substr(trim(sanitize_text_field((string) ($aiData['seo_title'] ?? $titleVi))), 0, 68);
        $seoDesc = mb_substr(trim(sanitize_textarea_field((string) ($aiData['seo_desc'] ?? $excerptVi))), 0, 160);
        $rawSlug = trim(sanitize_text_field((string) ($aiData['slug_ascii'] ?? '')));
        $slugAscii = class_exists('DFH_News_SEO')
            ? DFH_News_SEO::vietnamese_slug($rawSlug !== '' ? $rawSlug : $titleVi, 10)
            : sanitize_title($rawSlug !== '' ? $rawSlug : $titleVi);
        $coverAlt = mb_substr(trim(sanitize_text_field((string) ($aiData['cover_alt_vi'] ?? ($focusKw . ' - ' . $titleVi)))), 0, 125);
        $finalSchema = in_array((string) ($aiData['schema_type'] ?? ''), ['NewsArticle', 'Article', 'HowTo'], true)
            ? (string) $aiData['schema_type']
            : $schemaType;

        $tags = ['Delta Force'];
        foreach (array_slice((array) ($aiData['tags'] ?? []), 0, 6) as $tg) {
            $tClean = trim(sanitize_text_field((string) $tg));
            if ($tClean !== '' && ! in_array($tClean, $tags, true)) {
                $tags[] = $tClean;
            }
        }

        return [
            'title_vi' => $titleVi,
            'slug_ascii' => $slugAscii,
            'excerpt_vi' => $excerptVi,
            'content_html' => wp_kses_post($html),
            'category_slug' => $catSlug,
            'tags' => $tags,
            'focus_keyword' => $focusKw,
            'secondary_keywords' => implode(', ', $secList),
            'seo_title' => $seoTitle,
            'seo_desc' => $seoDesc,
            'cover_alt' => $coverAlt,
            'schema_type' => $finalSchema,
            'related_service' => $relSvc,
            'ai_used' => true,
        ];
    }

    /**
     * Gọi Google Gemini API biên tập bài viết chuẩn SEO theo Chủ đề / Dàn ý / Dữ kiện thực tế do Admin cung cấp.
     *
     * @param  array<string, string>|null  $fetchedRef
     * @return array<string, mixed>|null
     */
    private static function call_gemini_seo_topic(
        string $topic,
        string $focusKw,
        string $secKw,
        string $catSlug,
        string $schemaType,
        string $factsNote,
        ?array $fetchedRef,
        string $apiKey,
        string $model
    ): ?array {
        $refBlock = '';
        if (is_array($fetchedRef)) {
            $refBlock = "\n=== NGUỒN THAM KHẢO CHÍNH THỨC ADMIN ĐÍNH KÈM ===\n"
                . 'URL: ' . (string) ($fetchedRef['url'] ?? '') . "\n"
                . 'Tên nguồn: ' . (string) ($fetchedRef['source_name'] ?? '') . "\n"
                . 'Tiêu đề gốc: ' . (string) ($fetchedRef['title'] ?? '') . "\n"
                . 'Nội dung trích từ nguồn: ' . mb_substr((string) ($fetchedRef['excerpt_text'] ?? ''), 0, 4500) . "\n";
        }

        $prompt = "Bạn là chuyên gia nội dung SEO game Delta Force tiếng Việt cho website Delta Force TAC-COM (ngodinhvan.id.vn).\n"
            . "Hãy viết một bài viết chuẩn SEO (550–850 từ) bằng tiếng Việt tự nhiên, mạch lạc, dễ hiểu, có đủ Mở bài – Nội dung chính (H2 + H3) – Kết luận.\n"
            . "QUY TẮC BẮT BUỘC:\n"
            . "- TUYỆT ĐỐI KHÔNG tự bịa số liệu cập nhật, ngày phát hành, tỷ lệ nerf/buff, sự kiện hoặc phần thưởng chưa được xác nhận. Chỉ nêu kiến thức tổng quan chính xác về gameplay Delta Force hoặc thông tin có trong ghi chú/nguồn tham khảo dưới đây.\n"
            . "- KHÔNG sao chép nguyên văn từ nguồn khác; viết mới tự nhiên 100%.\n"
            . "- Tiêu đề SEO (seo_title) 50–65 ký tự và PHẢI chứa từ khóa chính.\n"
            . "- Meta Description (seo_desc) dài đúng khoảng 140–158 ký tự và PHẢI chứa từ khóa chính.\n"
            . "- URL slug (slug_ascii) ngắn gọn, không dấu, gạch nối, chứa từ khóa chính không dấu.\n"
            . "- Đoạn mở bài (intro_vi) và ít nhất 1 mục H2 phải nhắc tự nhiên từ khóa chính.\n"
            . "- Tạo văn bản ALT mô tả ảnh đại diện (cover_alt_vi) tự nhiên và chứa từ khóa chính.\n\n"
            . "THÔNG TIN ĐẦU VÀO TỪ ADMIN:\n"
            . "- Chủ đề: {$topic}\n"
            . "- Từ khóa chính: {$focusKw}\n"
            . ($secKw !== '' ? "- Từ khóa phụ gợi ý: {$secKw}\n" : '')
            . "- Chuyên mục: {$catSlug}\n"
            . "- Loại Schema đề xuất: {$schemaType}\n"
            . ($factsNote !== '' ? "- Ghi chú / dữ kiện thực tế Admin cung cấp: {$factsNote}\n" : '')
            . $refBlock . "\n"
            . "Trả về DUY NHẤT một JSON hợp lệ theo đúng mẫu:\n"
            . "{\n"
            . "  \"title_vi\": \"Tiêu đề H1 hấp dẫn chứa từ khóa chính (<= 95 ký tự)\",\n"
            . "  \"slug_ascii\": \"duong-dan-ngan-gon-khong-dau\",\n"
            . "  \"focus_keyword\": \"{$focusKw}\",\n"
            . "  \"secondary_keywords\": [\"từ khóa phụ 1\", \"từ khóa phụ 2\", \"từ khóa phụ 3\"],\n"
            . "  \"seo_title\": \"Tiêu đề SEO chứa từ khóa chính (50–64 ký tự)\",\n"
            . "  \"seo_desc\": \"Meta Description hấp dẫn chứa từ khóa chính (140–158 ký tự)\",\n"
            . "  \"cover_alt_vi\": \"Mô tả ALT ảnh đại diện chứa từ khóa chính\",\n"
            . "  \"excerpt_vi\": \"Đoạn tóm tắt ngắn 140–200 ký tự\",\n"
            . "  \"intro_vi\": \"Đoạn mở bài 2–4 câu tiếng Việt tự nhiên, có chứa từ khóa chính\",\n"
            . "  \"sections\": [\n"
            . "    {\n"
            . "      \"heading\": \"Tiêu đề H2 thứ nhất\",\n"
            . "      \"paragraphs\": [\"Đoạn văn chi tiết 1\"],\n"
            . "      \"subsections\": [\n"
            . "        {\"subheading\": \"Tiêu đề H3 chi tiết\", \"paragraphs\": [\"Đoạn giải thích cụ thể\"]}\n"
            . "      ],\n"
            . "      \"bullets\": [\"Mẹo hoặc ý chính 1\", \"Mẹo hoặc ý chính 2\"]\n"
            . "    }\n"
            . "  ],\n"
            . "  \"conclusion_vi\": \"Đoạn kết luận tổng hợp 2–3 câu rõ ràng cho người chơi Delta Force\",\n"
            . "  \"internal_link_anchor\": \"cụm từ liên kết nội bộ tự nhiên đến dịch vụ liên quan\",\n"
            . "  \"schema_type\": \"NewsArticle hoặc Article hoặc HowTo\",\n"
            . "  \"category_slug\": \"{$catSlug}\",\n"
            . "  \"tags\": [\"Delta Force\", \"tag2\", \"tag3\", \"tag4\"]\n"
            . '}';

        return self::request_gemini_json($prompt, $apiKey, $model);
    }

    /**
     * Gọi Google Gemini API thuần túy (KHÔNG dùng Google Search Grounding) để đọc nội dung nguồn do Admin cung cấp và biên tập bài tiếng Việt chuẩn SEO.
     *
     * @param  list<array<string, string>>  $sources
     * @return array<string, mixed>|null
     */
    private static function call_gemini_editor(array $sources, string $apiKey, string $model, string $customNote): ?array
    {
        $sourceBlocks = [];
        foreach ($sources as $idx => $s) {
            $n = $idx + 1;
            $sourceBlocks[] = "=== NGUỒN #{$n} ===\n"
                . 'URL: ' . (string) ($s['url'] ?? '') . "\n"
                . 'Tên nguồn: ' . (string) ($s['source_name'] ?? '') . "\n"
                . 'Tiêu đề gốc: ' . (string) ($s['title'] ?? '') . "\n"
                . 'Mô tả gốc: ' . (string) ($s['description'] ?? '') . "\n"
                . 'Trích nội dung gốc: ' . mb_substr((string) ($s['excerpt_text'] ?? ''), 0, count($sources) > 1 ? 2500 : 5000);
        }

        $prompt = "Bạn là biên tập viên tin tức game tiếng Việt chuyên nghiệp của website Delta Force TAC-COM.\n"
            . "Hãy đọc kỹ nội dung nguồn do quản trị viên cung cấp dưới đây, sau đó TỔNG HỢP, DỊCH và BIÊN TẬP thành một bản tin tiếng Việt mạch lạc, tự nhiên, giàu thông tin và chuẩn SEO (khoảng 500–800 từ, đủ Mở bài – Thân bài H2/H3 – Kết luận).\n"
            . "Quy tắc bắt buộc:\n"
            . "- CHỈ sử dụng thông tin có trong các nguồn dưới đây; TUYỆT ĐỐI không tự bịa sự kiện, ngày phát hành, chỉ số hay phần thưởng không có trong nguồn.\n"
            . "- KHÔNG sao chép nguyên văn toàn bộ bài viết gốc; hãy diễn đạt lại tự nhiên theo văn phong tin game tiếng Việt.\n"
            . "- Giữ nguyên các thuật ngữ quen thuộc trong game như Delta Force, Operations, Warfare, Safe Box 3x3, Operator, Zero Dam, Layali Grove, Space City, Patch Notes khi cần thiết.\n"
            . "- Tạo đủ Từ khóa chính (focus_keyword), 3–4 Từ khóa phụ (secondary_keywords), URL không dấu (slug_ascii), Meta Title 50–64 ký tự, Meta Description 140–158 ký tự và ALT ảnh đại diện (cover_alt_vi) có chứa từ khóa chính.\n"
            . ($customNote !== '' ? ("- Ghi chú biên tập riêng từ Admin: " . $customNote . "\n") : '')
            . "\n" . implode("\n\n", $sourceBlocks) . "\n\n"
            . "Trả về DUY NHẤT một JSON hợp lệ với đúng cấu trúc sau:\n"
            . "{\n"
            . "  \"title_vi\": \"Tiêu đề tiếng Việt hấp dẫn, rõ ràng, chứa từ khóa chính (tối đa 95 ký tự)\",\n"
            . "  \"slug_ascii\": \"duong-dan-ngan-gon-khong-dau\",\n"
            . "  \"focus_keyword\": \"từ khóa chính chuẩn SEO\",\n"
            . "  \"secondary_keywords\": [\"từ khóa phụ 1\", \"từ khóa phụ 2\", \"từ khóa phụ 3\"],\n"
            . "  \"excerpt_vi\": \"Mô tả ngắn tiếng Việt thu hút người đọc (140–190 ký tự)\",\n"
            . "  \"intro_vi\": \"Đoạn mở bài tổng quan 2–3 câu bằng tiếng Việt có chứa từ khóa chính\",\n"
            . "  \"sections\": [\n"
            . "    {\n"
            . "      \"heading\": \"Tiêu đề mục H2 ngắn gọn\",\n"
            . "      \"paragraphs\": [\"Đoạn văn chi tiết 1\"],\n"
            . "      \"subsections\": [\n"
            . "        {\"subheading\": \"Tiêu đề mục H3 bổ sung\", \"paragraphs\": [\"Nội dung chi tiết mục H3\"]}\n"
            . "      ],\n"
            . "      \"bullets\": [\"Ý nổi bật 1\", \"Ý nổi bật 2\"]\n"
            . "    }\n"
            . "  ],\n"
            . "  \"conclusion_vi\": \"Đoạn kết luận 2–3 câu tổng kết giá trị hoặc lưu ý cho người chơi Delta Force\",\n"
            . "  \"internal_link_anchor\": \"cụm từ liên kết nội bộ đến dịch vụ liên quan\",\n"
            . "  \"cover_alt_vi\": \"Mô tả ảnh đại diện có chứa từ khóa chính\",\n"
            . "  \"schema_type\": \"NewsArticle hoặc Article hoặc HowTo\",\n"
            . "  \"category_slug\": \"chọn 1 trong: su-kien, tin-tuc-cap-nhat, ban-va, huong-dan, safe-box-nhiem-vu, vat-pham-trang-bi, ban-do, nhan-vat-operator, cong-dong\",\n"
            . "  \"tags\": [\"Delta Force\", \"tag2\", \"tag3\", \"tag4\"],\n"
            . "  \"seo_title\": \"Meta Title chuẩn SEO 50–64 ký tự\",\n"
            . "  \"seo_desc\": \"Meta Description chuẩn SEO 140–158 ký tự\"\n"
            . '}';

        return self::request_gemini_json($prompt, $apiKey, $model);
    }

    /**
     * Gọi Google Gemini API kèm cơ chế tự động phát hiện & chuyển sang model Flash đang hoạt động nếu model cũ trả về HTTP 404 (đã ngừng hỗ trợ).
     *
     * @return array{ok: bool, data: array<string, mixed>|null, error: string, used_model?: string}
     */
    public static function request_gemini_json_detailed(string $prompt, string $apiKey, string $model): array
    {
        $first = self::send_gemini_generate_request($prompt, $apiKey, $model);
        if ($first['ok']) {
            return $first;
        }

        // Nếu model trả về HTTP 404 (đã ngừng hỗ trợ trên Gemini API), tự tìm model Flash mới nhất khả dụng và thử lại ngay
        if (($first['http_code'] ?? 0) === 404) {
            $candidates = [];
            if (preg_match_all('/models\/([a-z0-9._-]+)/i', (string) ($first['raw_error'] ?? ''), $rmAll)) {
                foreach (array_reverse((array) ($rmAll[1] ?? [])) as $recRaw) {
                    $rec = rtrim(trim((string) $recRaw), '.,;:');
                    if ($rec !== '' && strtolower($rec) !== strtolower($model) && ! in_array($rec, $candidates, true)) {
                        $candidates[] = $rec;
                    }
                }
            }
            $discovered = self::discover_best_gemini_flash_model($apiKey);
            if ($discovered !== '' && ! in_array($discovered, $candidates, true) && strtolower($discovered) !== strtolower($model)) {
                $candidates[] = $discovered;
            }
            foreach (['gemini-2.5-flash', 'gemini-2.5-flash-lite'] as $fb) {
                if (! in_array($fb, $candidates, true) && strtolower($fb) !== strtolower($model)) {
                    $candidates[] = $fb;
                }
            }

            foreach (array_slice($candidates, 0, 3) as $candModel) {
                $retry = self::send_gemini_generate_request($prompt, $apiKey, $candModel);
                if ($retry['ok']) {
                    // Tự động lưu model hoạt động tốt vào cấu hình để các lượt Cron sau thành công ngay ở lần gọi đầu tiên
                    $cur = get_option(self::OPTION_SETTINGS, []);
                    if (is_array($cur)) {
                        $cur['gemini_model'] = $candModel;
                        update_option(self::OPTION_SETTINGS, $cur, false);
                    }

                    return $retry;
                }
            }
        }

        return [
            'ok' => false,
            'data' => null,
            'error' => (string) ($first['error'] ?? 'Không thể kết nối Gemini API.'),
        ];
    }

    /**
     * @return array{ok: bool, data: array<string, mixed>|null, error: string, http_code: int, raw_error: string, used_model: string}
     */
    private static function send_gemini_generate_request(string $prompt, string $apiKey, string $model): array
    {
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
        $resp = wp_remote_post($endpoint, [
            'timeout' => 45,
            'sslverify' => true,
            'headers' => [
                'Content-Type' => 'application/json',
                'x-goog-api-key' => $apiKey,
            ],
            'body' => wp_json_encode([
                'contents' => [[
                    'parts' => [['text' => $prompt]],
                ]],
                'generationConfig' => [
                    'temperature' => 0.35,
                    'maxOutputTokens' => 3500,
                    'responseMimeType' => 'application/json',
                ],
            ]),
        ]);

        if (is_wp_error($resp)) {
            return ['ok' => false, 'data' => null, 'error' => 'Lỗi kết nối Gemini API: ' . $resp->get_error_message(), 'http_code' => 0, 'raw_error' => '', 'used_model' => $model];
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        $rawBody = (string) wp_remote_retrieve_body($resp);
        if ($code !== 200) {
            $errJson = json_decode($rawBody, true);
            $errMsg = is_array($errJson) ? (string) ($errJson['error']['message'] ?? '') : '';

            return [
                'ok' => false,
                'data' => null,
                'error' => 'Gemini API (' . $model . ') trả về HTTP ' . $code . ($errMsg !== '' ? ': ' . mb_substr($errMsg, 0, 200) : ''),
                'http_code' => $code,
                'raw_error' => $errMsg,
                'used_model' => $model,
            ];
        }
        $json = json_decode($rawBody, true);
        $text = trim((string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        if ($text === '') {
            return ['ok' => false, 'data' => null, 'error' => 'Gemini API trả về nội dung trống.', 'http_code' => 200, 'raw_error' => '', 'used_model' => $model];
        }
        if (str_starts_with($text, '```')) {
            $text = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
        }
        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            return ['ok' => false, 'data' => null, 'error' => 'Phản hồi JSON từ Gemini không hợp lệ.', 'http_code' => 200, 'raw_error' => '', 'used_model' => $model];
        }

        return ['ok' => true, 'data' => $decoded, 'error' => '', 'http_code' => 200, 'raw_error' => '', 'used_model' => $model];
    }

    /**
     * Tự động hỏi danh sách model đang hoạt động của API Key hiện tại (GET /v1beta/models) và chọn model Gemini Flash ổn định mới nhất.
     */
    private static function discover_best_gemini_flash_model(string $apiKey): string
    {
        $resp = wp_remote_get('https://generativelanguage.googleapis.com/v1beta/models?pageSize=100', [
            'timeout' => 15,
            'sslverify' => true,
            'headers' => ['x-goog-api-key' => $apiKey],
        ]);
        if (is_wp_error($resp) || (int) wp_remote_retrieve_response_code($resp) !== 200) {
            return '';
        }
        $json = json_decode((string) wp_remote_retrieve_body($resp), true);
        $models = is_array($json['models'] ?? null) ? $json['models'] : [];
        $flashModels = [];
        foreach ($models as $m) {
            if (! is_array($m)) {
                continue;
            }
            $name = preg_replace('/^models\//', '', (string) ($m['name'] ?? '')) ?: '';
            $methods = (array) ($m['supportedGenerationMethods'] ?? []);
            if ($name === '' || ! in_array('generateContent', $methods, true)) {
                continue;
            }
            if (! preg_match('/^gemini-[0-9.]+-flash/i', $name)) {
                continue;
            }
            if (preg_match('/image|audio|tts|live|exp|thinking|robotics|computer/i', $name)) {
                continue;
            }
            $flashModels[] = $name;
        }
        if (empty($flashModels)) {
            return '';
        }
        // Ưu tiên bản ổn định (không có -preview / -lite) và số phiên bản cao nhất
        usort($flashModels, static function (string $a, string $b): int {
            $aStable = (! str_contains($a, 'preview') && ! str_contains($a, 'lite')) ? 1 : 0;
            $bStable = (! str_contains($b, 'preview') && ! str_contains($b, 'lite')) ? 1 : 0;
            if ($aStable !== $bStable) {
                return $bStable <=> $aStable;
            }

            return version_compare($b, $a);
        });

        return (string) $flashModels[0];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function request_gemini_json(string $prompt, string $apiKey, string $model): ?array
    {
        $res = self::request_gemini_json_detailed($prompt, $apiKey, $model);

        return $res['ok'] ? $res['data'] : null;
    }

    /**
     * Lưu bài do Gemini biên tập ở trạng thái Bản nháp (draft) để Admin xem trước, chỉnh sửa và xác nhận xuất bản.
     *
     * @param  list<array<string, string>>  $sources
     * @param  array<string, mixed>  $edited
     * @param  array<string, mixed>  $cfg
     */
    private static function save_draft_article(array $sources, array $edited, array $cfg, int $authorId): int
    {
        $primary = $sources[0];
        $postSlug = ! empty($edited['slug_ascii'])
            ? sanitize_title((string) $edited['slug_ascii'])
            : (class_exists('DFH_News_SEO') ? DFH_News_SEO::vietnamese_slug((string) $edited['title_vi'], 10) : sanitize_title((string) $edited['title_vi']));

        $postId = wp_insert_post([
            'post_type' => DFH_News::CPT,
            'post_status' => 'draft',
            'post_author' => $authorId > 0 ? $authorId : get_current_user_id(),
            'post_title' => (string) $edited['title_vi'],
            'post_name' => $postSlug,
            'post_excerpt' => (string) $edited['excerpt_vi'],
            'post_content' => (string) $edited['content_html'],
        ], true);

        if (is_wp_error($postId) || ! $postId) {
            return 0;
        }
        $postId = (int) $postId;

        $catSlug = (string) $edited['category_slug'];
        $term = get_term_by('slug', $catSlug, DFH_News::TAX_CAT);
        if ($term && ! is_wp_error($term)) {
            wp_set_post_terms($postId, [(int) $term->term_id], DFH_News::TAX_CAT, false);
        }
        if (! empty($edited['tags'])) {
            wp_set_post_terms($postId, (array) $edited['tags'], DFH_News::TAX_TAG, false);
        }

        // Hình ảnh phù hợp & có quyền sử dụng hợp lệ (ưu tiên ảnh báo chí chính thức tối ưu WebP, dự phòng bằng ảnh chủ đề nội bộ)
        $matchedCover = self::select_matching_topic_cover(
            (string) $edited['title_vi'] . ' ' . (string) $primary['title'],
            (string) $edited['excerpt_vi'],
            $catSlug
        );
        update_post_meta($postId, '_dfh_news_cover_asset', $matchedCover);

        $coverAlt = trim(sanitize_text_field((string) ($edited['cover_alt'] ?? $edited['title_vi'])));
        update_post_meta($postId, '_dfh_news_cover_alt', $coverAlt);

        $attachedImgId = 0;
        if (! empty($cfg['auto_fetch_official_images'])) {
            foreach ($sources as $s) {
                if (! empty($s['image_url'])) {
                    $attachedImgId = self::sideload_and_optimize_webp_image((string) $s['image_url'], $postId, $coverAlt ?: (string) $edited['title_vi']);
                    if ($attachedImgId > 0) {
                        break;
                    }
                }
            }
        }

        update_post_meta($postId, '_dfh_news_origin_type', 'ai_editor');
        update_post_meta($postId, '_dfh_news_ai_provider', ! empty($edited['ai_used']) ? 'gemini' : 'manual_extract');
        update_post_meta($postId, '_dfh_news_image_license', $attachedImgId > 0 ? 'official_press_webp' : 'internal_tactical_asset');
        update_post_meta($postId, '_dfh_news_featured', '0');
        update_post_meta($postId, '_dfh_news_views', 0);
        update_post_meta($postId, '_dfh_news_source_name', sanitize_text_field((string) $primary['source_name']));
        update_post_meta($postId, '_dfh_news_source_url', esc_url_raw((string) $primary['url']));
        update_post_meta($postId, '_dfh_news_related_service', sanitize_key((string) ($edited['related_service'] ?? self::related_service_for_category($catSlug))));

        $focusKw = trim(sanitize_text_field((string) ($edited['focus_keyword'] ?? '')));
        $secKw = trim(sanitize_text_field((string) ($edited['secondary_keywords'] ?? '')));
        $seoTitle = (string) $edited['seo_title'];
        $seoDesc = (string) $edited['seo_desc'];
        $seoKw = implode(', ', array_values(array_filter(array_unique(array_merge(
            $focusKw !== '' ? [$focusKw] : [],
            $secKw !== '' ? array_map('trim', explode(',', $secKw)) : [],
            (array) $edited['tags']
        )))));
        $schemaType = in_array((string) ($edited['schema_type'] ?? ''), ['NewsArticle', 'Article', 'HowTo'], true)
            ? (string) $edited['schema_type']
            : 'NewsArticle';

        update_post_meta($postId, '_dfh_news_focus_keyword', $focusKw);
        update_post_meta($postId, '_dfh_news_secondary_keywords', $secKw);
        update_post_meta($postId, '_dfh_news_schema_type', $schemaType);
        update_post_meta($postId, '_dfh_news_seo_title', $seoTitle);
        update_post_meta($postId, '_dfh_news_seo_desc', $seoDesc);
        update_post_meta($postId, '_dfh_news_seo_keywords', $seoKw);

        if (method_exists('DFH_News', 'sync_rank_math_meta')) {
            DFH_News::sync_rank_math_meta($postId, $seoTitle, $seoDesc, $seoKw);
        }

        if (class_exists('DFH_News_SEO')) {
            $audit = DFH_News_SEO::analyze_post($postId);
            update_post_meta($postId, '_dfh_news_seo_score', (int) ($audit['score'] ?? 0));
        }

        return $postId;
    }

    /**
     * Chỉ cho phép tải ảnh báo chí từ các tên miền phát hành chính thức của Delta Force (bảo đảm quyền sử dụng hình ảnh).
     */
    public static function is_allowed_press_image_url(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || ! str_starts_with(strtolower($url), 'https://')) {
            return false;
        }
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        foreach (['steamstatic.com', 'steampowered.com', 'playdeltaforce.com', 'garena.com', 'garenanow.com'] as $suf) {
            if ($host === $suf || str_ends_with($host, '.' . $suf)) {
                return true;
            }
        }

        return false;
    }

    public static function sideload_and_optimize_webp_image(string $imgUrl, int $postId, string $altTitle): int
    {
        if (! self::is_allowed_press_image_url($imgUrl)) {
            return 0;
        }
        $resp = wp_safe_remote_get($imgUrl, ['timeout' => 15, 'redirection' => 3, 'sslverify' => true]);
        if (is_wp_error($resp) || (int) wp_remote_retrieve_response_code($resp) !== 200) {
            return 0;
        }
        $body = (string) wp_remote_retrieve_body($resp);
        if ($body === '' || strlen($body) > 5 * 1024 * 1024) {
            return 0;
        }
        $ctype = strtolower((string) wp_remote_retrieve_header($resp, 'content-type'));
        $ext = match (true) {
            str_contains($ctype, 'image/webp') => 'webp',
            str_contains($ctype, 'image/png') => 'png',
            str_contains($ctype, 'image/jpeg'), str_contains($ctype, 'image/jpg') => 'jpg',
            default => '',
        };
        if ($ext === '') {
            return 0;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $uploads = wp_upload_dir();
        if (! empty($uploads['error']) || empty($uploads['path'])) {
            return 0;
        }
        $tmpFile = wp_tempnam('dfh-news-img');
        if (! $tmpFile || file_put_contents($tmpFile, $body) === false) {
            return 0;
        }

        $slugBase = sanitize_file_name(mb_substr(sanitize_title($altTitle) ?: 'delta-force-news', 0, 50));
        $destPath = '';
        $destMime = 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext);

        $editor = wp_get_image_editor($tmpFile);
        if (! is_wp_error($editor)) {
            $size = $editor->get_size();
            if (is_array($size) && (int) ($size['width'] ?? 0) > 1200) {
                $editor->resize(1200, 675, false);
            }
            $editor->set_quality(82);
            if ($editor->supports_mime_type('image/webp')) {
                $targetFile = trailingslashit($uploads['path']) . wp_unique_filename($uploads['path'], $slugBase . '.webp');
                $saved = $editor->save($targetFile, 'image/webp');
                if (! is_wp_error($saved) && ! empty($saved['path'])) {
                    $destPath = (string) $saved['path'];
                    $destMime = 'image/webp';
                }
            }
            if ($destPath === '') {
                $targetFile = trailingslashit($uploads['path']) . wp_unique_filename($uploads['path'], $slugBase . '.' . $ext);
                $saved = $editor->save($targetFile);
                if (! is_wp_error($saved) && ! empty($saved['path'])) {
                    $destPath = (string) $saved['path'];
                    $destMime = (string) ($saved['mime-type'] ?? $destMime);
                }
            }
        }
        @unlink($tmpFile);

        if ($destPath === '' || ! file_exists($destPath)) {
            return 0;
        }

        $attId = wp_insert_attachment([
            'post_mime_type' => $destMime,
            'post_title' => sanitize_text_field($altTitle),
            'post_content' => '',
            'post_status' => 'inherit',
        ], $destPath, $postId);

        if (is_wp_error($attId) || ! $attId) {
            return 0;
        }
        $attId = (int) $attId;
        $meta = wp_generate_attachment_metadata($attId, $destPath);
        if (is_array($meta)) {
            wp_update_attachment_metadata($attId, $meta);
        }
        update_post_meta($attId, '_wp_attachment_image_alt', sanitize_text_field($altTitle));
        set_post_thumbnail($postId, $attId);

        return $attId;
    }

    public static function select_matching_topic_cover(string $title, string $snippet, string $catSlug): string
    {
        $hay = mb_strtolower($title . ' ' . $snippet, 'UTF-8');
        if (str_contains($hay, 'zero dam')) {
            return 'images/news/cover-map-zerodam.svg';
        }
        if (str_contains($hay, 'layali')) {
            return 'images/news/cover-map-layali.svg';
        }
        if (str_contains($hay, 'space city')) {
            return 'images/news/cover-map-spacecity.svg';
        }
        if (preg_match('/warfare|32v32|tank|helicopter|vehicle|chiến\s*trường/u', $hay)) {
            return 'images/news/cover-warfare.svg';
        }
        if (preg_match('/operations|extraction|trích\s*xuất|hazard/u', $hay)) {
            return 'images/news/cover-operations.svg';
        }
        if (preg_match('/operator|d-wolf|vyron|stinger|luna|hackclaw|shepherd|uluru|nhân\s*vật/u', $hay)) {
            return 'images/news/cover-operators.svg';
        }
        if (preg_match('/weapon|gun|rifle|smg|sniper|gunsmith|loadout|skin|loot|vũ\s*khí|trang\s*bị|vật\s*phẩm/u', $hay)) {
            return 'images/news/cover-loot.svg';
        }
        if (preg_match('/safe\s*box|3x3|3×3/u', $hay)) {
            return 'images/news/cover-safebox.svg';
        }

        return match ($catSlug) {
            'ban-va', 'su-kien', 'tin-tuc-cap-nhat' => 'images/news/cover-update-event.svg',
            'huong-dan' => 'images/news/cover-guide.svg',
            'safe-box-nhiem-vu' => 'images/news/cover-safebox.svg',
            'vat-pham-trang-bi' => 'images/news/cover-loot.svg',
            'ban-do' => 'images/news/cover-map-zerodam.svg',
            'nhan-vat-operator' => 'images/news/cover-operators.svg',
            default => 'images/news/cover-overview.svg',
        };
    }

    public static function classify_category(string $title, string $snippet): string
    {
        $hay = mb_strtolower($title . ' ' . $snippet, 'UTF-8');
        if (preg_match('/patch\s*notes?|hotfix|bản\s*vá|nerf|buff|bug\s*fix|balance/u', $hay)) {
            return 'ban-va';
        }
        if (preg_match('/event|sự\s*kiện|drops?|giveaway|tournament|collab|reward|phần\s*thưởng/u', $hay)) {
            return 'su-kien';
        }
        if (preg_match('/safe\s*box|nhiệm\s*vụ\s*mùa|seasonal\s*mission/u', $hay)) {
            return 'safe-box-nhiem-vu';
        }
        if (preg_match('/weapon|gunsmith|rifle|smg|sniper|ammo|skin|loot|vũ\s*khí|vật\s*phẩm|trang\s*bị/u', $hay)) {
            return 'vat-pham-trang-bi';
        }
        if (preg_match('/guide|hướng\s*dẫn|tips|tricks|loadout|best\s*build|mẹo|cách\s*chơi/u', $hay)) {
            return 'huong-dan';
        }
        if (preg_match('/zero\s*dam|layali\s*grove|space\s*city|brakkesh|bản\s*đồ|\bmap\b/u', $hay)) {
            return 'ban-do';
        }
        if (preg_match('/operator|nhân\s*vật|d-wolf|stinger|luna|vyron|hackclaw|shepherd|uluru/u', $hay)) {
            return 'nhan-vat-operator';
        }

        return 'tin-tuc-cap-nhat';
    }

    public static function related_service_for_category(string $catSlug): string
    {
        return match ($catSlug) {
            'safe-box-nhiem-vu' => 'safe-box-3x3',
            'vat-pham-trang-bi' => 'mua-do',
            'nhan-vat-operator' => 'ho-tong',
            default => 'keo-lao-ban',
        };
    }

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
        update_option(self::OPTION_LOGS, array_slice($logs, 0, 20), false);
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
     * Giao diện Tab "Tạo Bài Viết Chuẩn SEO (AI & Nguồn Tin)" trong WP Admin -> Delta Force Hub -> Quản lý bản tin.
     */
    public static function render_admin_ai_editor_tab(string $baseUrl): void
    {
        $cfg = self::get_settings();
        $hasGeminiKey = ! empty($cfg['gemini_api_key_enc']);
        $uid = get_current_user_id();
        $recentIds = get_transient('dfh_news_ai_recent_drafts_' . $uid);
        $logs = self::get_logs();
        $cats = get_terms(['taxonomy' => DFH_News::TAX_CAT, 'hide_empty' => false]);
        if (is_wp_error($cats)) {
            $cats = [];
        }

        // 1. Kết quả các bản nháp vừa tạo (hiển thị điểm SEO, Xem trước, Chỉnh sửa & Kiểm tra SEO, Xác nhận xuất bản)
        if (is_array($recentIds) && ! empty($recentIds)) {
            $validPosts = [];
            foreach ($recentIds as $rid) {
                $p = get_post((int) $rid);
                if ($p instanceof WP_Post && $p->post_type === DFH_News::CPT && $p->post_status !== 'trash') {
                    $validPosts[] = $p;
                }
            }
            if (! empty($validPosts)) {
                echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #84cc16;padding:16px;margin:14px 0;max-width:1160px;">';
                echo '<h2 style="margin:0 0 10px;">Bản Nháp Chuẩn SEO Vừa Tạo — Sẵn Sàng Xem Trước, Kiểm Tra &amp; Xuất Bản</h2>';
                echo '<table class="widefat striped"><thead><tr><th style="width:68px;">Ảnh</th><th>Tiêu Đề &amp; Mô Tả SEO</th><th style="width:95px;">Điểm SEO</th><th style="width:105px;">Trạng Thái</th><th style="min-width:290px;">Thao Tác</th></tr></thead><tbody>';
                foreach ($validPosts as $vp) {
                    $vid = (int) $vp->ID;
                    $cover = DFH_News::get_cover_url($vid, 'thumbnail');
                    $editUrl = add_query_arg('edit_news', $vid, $baseUrl);
                    $previewUrl = $vp->post_status === 'publish' ? get_permalink($vid) : get_preview_post_link($vid);
                    $seoScore = class_exists('DFH_News_SEO') ? (int) (DFH_News_SEO::analyze_post($vid)['score'] ?? 0) : (int) get_post_meta($vid, '_dfh_news_seo_score', true);
                    $scoreColor = $seoScore >= 85 ? '#15803d' : ($seoScore >= 65 ? '#d97706' : '#b91c1c');
                    echo '<tr>';
                    echo '<td><img src="' . esc_url($cover) . '" alt="" style="width:60px;height:40px;object-fit:cover;border:1px solid #cbd5e1;"></td>';
                    echo '<td><strong><a href="' . esc_url($editUrl) . '">' . esc_html(get_the_title($vid)) . '</a></strong><br><small style="color:#646970;">/ban-tin/' . esc_html((string) $vp->post_name) . '/ · ' . esc_html(mb_substr((string) $vp->post_excerpt, 0, 120)) . '</small></td>';
                    echo '<td><span style="display:inline-block;padding:3px 8px;border-radius:3px;color:#fff;font-weight:700;font-size:12px;background:' . esc_attr($scoreColor) . ';">' . $seoScore . '/100</span></td>';
                    echo '<td>' . ($vp->post_status === 'publish' ? '<span style="color:#15803d;font-weight:700;">Đã xuất bản</span>' : '<span style="color:#d97706;font-weight:700;">Bản nháp</span>') . '</td>';
                    echo '<td><div style="display:flex;gap:6px;flex-wrap:wrap;">';
                    if ($previewUrl) {
                        echo '<a href="' . esc_url((string) $previewUrl) . '" target="_blank" class="button button-small">👁 Xem trước ↗</a>';
                    }
                    echo '<a href="' . esc_url($editUrl) . '" class="button button-small button-primary">✏ Sửa &amp; Kiểm tra SEO</a>';
                    if ($vp->post_status !== 'publish') {
                        echo '<form method="POST" style="margin:0;" onsubmit="return confirm(\'Xác nhận xuất bản bản tin #' . $vid . ' (Điểm SEO: ' . $seoScore . '/100) lên website ngodinhvan.id.vn?\');">';
                        wp_nonce_field('dfh_news_admin_toggle_status', '_dfh_news_nonce');
                        echo '<input type="hidden" name="dfh_news_admin_action" value="toggle_status">';
                        echo '<input type="hidden" name="post_id" value="' . $vid . '">';
                        echo '<input type="hidden" name="target_status" value="publish">';
                        echo '<input type="hidden" name="return_tab" value="ai_editor">';
                        echo '<button type="submit" class="button button-small" style="color:#15803d;border-color:#15803d;">✔ Xác nhận đăng</button></form>';
                    }
                    echo '</div></td></tr>';
                }
                echo '</tbody></table></div>';
            }
        }

        // 2. FORM A — Tạo Bài Viết Chuẩn SEO Theo Chủ Đề / Từ Khóa / Dàn Ý Delta Force
        echo '<form method="POST" id="dfh-seo-topic-form" style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #15803d;padding:20px;margin:14px 0;max-width:1160px;">';
        wp_nonce_field('dfh_news_admin_ai_generate_seo_topic', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="ai_generate_seo_topic">';
        echo '<h2 style="margin-top:0;">1. Tạo Bài Viết Chuẩn SEO Theo Chủ Đề Delta Force</h2>';
        echo '<p style="color:#475569;margin-top:0;">Nhập chủ đề, từ khóa chính và ghi chú thực tế (nếu có). Hệ thống tự tạo bài tiếng Việt tự nhiên có đủ <strong>Mở bài – Nội dung H2/H3 – Kết luận</strong>, URL không dấu, Meta Description 140–160 ký tự, ALT ảnh, liên kết nội bộ và Schema JSON-LD — <strong>luôn lưu ở trạng thái Bản nháp</strong> để Admin kiểm tra và xác nhận trước khi đăng.</p>';

        // Gợi ý chủ đề nhanh
        echo '<div style="margin:0 0 12px;display:flex;gap:6px;flex-wrap:wrap;align-items:center;">';
        echo '<span style="font-size:12px;color:#64748b;font-weight:600;">Gợi ý nhanh:</span>';
        $presets = [
            ['Hướng dẫn đi Operations Zero Dam an toàn cho người mới Delta Force', 'hướng dẫn Zero Dam Delta Force', 'Zero Dam, Operations Delta Force, trích xuất an toàn', 'huong-dan', 'HowTo'],
            ['Mẹo hoàn thành chuỗi nhiệm vụ Safe Box 3x3 nhanh nhất trong Delta Force', 'nhiệm vụ Safe Box 3x3 Delta Force', 'Safe Box 3x3, cẩm nang Delta Force, nhiệm vụ mùa', 'safe-box-nhiem-vu', 'HowTo'],
            ['Phân tích hệ thống độ hiếm vật phẩm và cách quản lý kho đồ Delta Force', 'độ hiếm vật phẩm Delta Force', 'vật phẩm đỏ Delta Force, quản lý kho đồ, mua đồ Delta Force', 'vat-pham-trang-bi', 'Article'],
            ['Cách chọn Operator phù hợp đội hình 3 người khi đi trích xuất Delta Force', 'chọn Operator Delta Force', 'nhân vật Operator, đội hình Operations, mẹo chơi Delta Force', 'nhan-vat-operator', 'Article'],
        ];
        foreach ($presets as $pr) {
            echo '<button type="button" class="button button-small dfh-seo-preset-btn" data-topic="' . esc_attr($pr[0]) . '" data-kw="' . esc_attr($pr[1]) . '" data-sec="' . esc_attr($pr[2]) . '" data-cat="' . esc_attr($pr[3]) . '" data-schema="' . esc_attr($pr[4]) . '">' . esc_html(mb_substr($pr[1], 0, 32)) . '</button>';
        }
        echo '</div>';

        echo '<table class="form-table">';
        echo '<tr><th>Chủ đề bài viết *</th><td><input type="text" name="seo_topic" id="dfh-seo-topic" required class="large-text" placeholder="VD: Hướng dẫn đi bản đồ Zero Dam chế độ Operations cho người mới chơi Delta Force"></td></tr>';
        echo '<tr><th>Từ khóa chính * &amp; Từ khóa phụ</th><td>';
        echo '<input type="text" name="seo_focus_keyword" id="dfh-seo-kw" required class="regular-text" style="min-width:340px;margin-bottom:6px;display:block;" placeholder="Từ khóa chính (VD: hướng dẫn Zero Dam Delta Force)">';
        echo '<input type="text" name="seo_secondary_keywords" id="dfh-seo-sec-kw" class="large-text" placeholder="Từ khóa phụ phân cách dấu phẩy (VD: bản đồ Zero Dam, Operations Delta Force, mẹo trích xuất)">';
        echo '</td></tr>';
        echo '<tr><th>Chuyên mục &amp; Loại Schema</th><td>';
        echo '<select name="seo_category" id="dfh-seo-cat" style="margin-right:10px;">';
        echo '<option value="">-- Tự động phân loại theo chủ đề --</option>';
        foreach ($cats as $c) {
            echo '<option value="' . esc_attr($c->slug) . '">' . esc_html($c->name) . '</option>';
        }
        echo '</select>';
        echo 'Schema JSON-LD: <select name="seo_schema_type" id="dfh-seo-schema">';
        echo '<option value="NewsArticle">NewsArticle (Tin tức / Cập nhật / Sự kiện)</option>';
        echo '<option value="Article">Article (Phân tích bản đồ / Operator / Vật phẩm)</option>';
        echo '<option value="HowTo">HowTo (Hướng dẫn / Mẹo chơi / Safe Box 3×3)</option>';
        echo '</select>';
        echo '</td></tr>';
        echo '<tr><th>Dữ kiện / Dàn ý thực tế<br><small style="font-weight:400;color:#64748b;">Giúp AI bám sát thông tin thật</small></th><td>';
        echo '<textarea name="seo_facts_note" rows="3" class="large-text" placeholder="Nhập thông tin phiên bản, sự kiện, ngày diễn ra hoặc kinh nghiệm thực tế bạn muốn đưa vào bài (AI tuyệt đối không tự bịa số liệu)..."></textarea>';
        echo '</td></tr>';
        echo '<tr><th>Nguồn tham khảo (tùy chọn)</th><td>';
        echo '<input type="text" name="seo_ref_name" class="regular-text" style="min-width:260px;margin-right:8px;" placeholder="Tên nguồn (VD: PlayDeltaForce.com)">';
        echo '<input type="url" name="seo_ref_url" class="regular-text" style="min-width:360px;" placeholder="https://www.playdeltaforce.com/...">';
        echo '<p class="description">Nếu dán URL nguồn HTTPS chính thức, hệ thống sẽ tự đọc thêm dữ liệu từ nguồn này để tránh sai lệch thông tin.</p>';
        echo '</td></tr>';
        echo '</table>';

        echo '<p class="submit" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">';
        echo '<button type="submit" class="button button-primary button-large" style="background:#15803d;border-color:#15803d;">✨ Tạo Bản Nháp Chuẩn SEO &amp; Mở Kiểm Tra</button>';
        if (! $hasGeminiKey) {
            echo '<span style="color:#b45309;font-size:12.5px;">⚠ Chưa nhập Gemini API Key bên dưới — hệ thống vẫn tạo sẵn khung bài viết chuẩn SEO an toàn để bạn hoàn thiện.</span>';
        }
        echo '</p>';
        echo '</form>';

        // 3. FORM B — Tổng hợp & Biên tập chuẩn SEO từ 1 hoặc nhiều Đường dẫn nguồn tin
        echo '<form method="POST" style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #0284c7;padding:20px;margin:14px 0;max-width:1160px;">';
        wp_nonce_field('dfh_news_admin_ai_generate_from_urls', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="ai_generate_from_urls">';
        echo '<h2 style="margin-top:0;">2. Biên Tập Chuẩn SEO Từ Đường Dẫn Nguồn Tin (HTTPS)</h2>';
        echo '<p style="color:#475569;margin-top:0;">Dán <strong>1 hoặc nhiều đường dẫn nguồn tin (https://...)</strong> do Admin chọn. Gemini AI sẽ đọc nội dung nguồn, tổng hợp, dịch sang tiếng Việt tự nhiên (không sao chép nguyên văn), tự tạo H2/H3, từ khóa chính/phụ, Meta Description 140–160 ký tự, ALT ảnh WebP hợp lệ bản quyền và Schema — lưu thành <strong>Bản nháp</strong> để Admin duyệt trước khi đăng.</p>';

        echo '<table class="form-table">';
        echo '<tr><th>Đường dẫn nguồn tin *<br><small style="font-weight:400;color:#64748b;">Mỗi dòng 1 URL (tối đa 10 URL/lượt)</small></th><td>';
        echo '<textarea name="source_urls" rows="4" required class="large-text" style="font-family:monospace;" placeholder="https://www.playdeltaforce.com/en/detail.html?...&#10;https://store.steampowered.com/news/app/2507950/view/..."></textarea>';
        echo '<p class="description">Hệ thống chỉ đọc đúng các đường dẫn bạn nhập ở đây, không tự động tìm kiếm hay tự động đăng bài.</p>';
        echo '</td></tr>';

        echo '<tr><th>Chế độ tổng hợp &amp; Chuyên mục</th><td>';
        echo '<label style="display:block;margin-bottom:8px;"><input type="checkbox" name="combine_sources" value="1"> <strong>Gộp nhiều đường dẫn thành 1 bản tin tổng hợp duy nhất</strong> (bỏ chọn để tạo riêng 1 bản nháp cho từng đường dẫn)</label>';
        echo 'Chuyên mục ưu tiên: <select name="preferred_category">';
        echo '<option value="">-- Để AI tự phân loại theo nội dung --</option>';
        foreach ($cats as $c) {
            echo '<option value="' . esc_attr($c->slug) . '">' . esc_html($c->name) . '</option>';
        }
        echo '</select>';
        echo '</td></tr>';

        echo '<tr><th>Ghi chú biên tập (tùy chọn)</th><td>';
        echo '<textarea name="editorial_note" rows="2" class="large-text" placeholder="VD: Nhấn mạnh thay đổi vũ khí mùa mới và mẹo áp dụng khi đi Operations Zero Dam..."></textarea>';
        echo '</td></tr>';
        echo '</table>';

        echo '<p class="submit" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">';
        echo '<button type="submit" class="button button-primary button-large">✨ AI Đọc Nguồn &amp; Tạo Bản Nháp SEO</button>';
        echo '</p>';
        echo '</form>';

        // 4. Cấu hình Gemini API (chỉ giữ Gemini để tổng hợp, dịch và biên tập — không có Google Search / Cron tự động)
        echo '<form method="POST" style="background:#fff;border:1px solid #dcdcde;padding:20px;margin:14px 0;max-width:1160px;">';
        wp_nonce_field('dfh_news_admin_ai_save_settings', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="ai_save_settings">';
        echo '<h2 style="margin-top:0;">3. Cấu Hình Google Gemini API (Tổng Hợp, Dịch &amp; Biên Tập SEO)</h2>';
        echo '<table class="form-table">';
        echo '<tr><th>Trạng thái Gemini API</th><td>';
        echo $hasGeminiKey
            ? '<span style="color:#15803d;font-weight:700;">✔ Đã lưu Gemini API Key (mã hóa AES-256-CBC ở máy chủ)</span>'
            : '<span style="color:#d97706;font-weight:700;">⚠ Chưa cấu hình Gemini API Key</span>';
        echo '</td></tr>';
        echo '<tr><th>Model Gemini</th><td><input type="text" name="ai_gemini_model" value="' . esc_attr((string) $cfg['gemini_model']) . '" class="regular-text" placeholder="gemini-2.5-flash"> <span class="description">(Tự động chuyển sang model Flash mới nhất nếu Google ngừng hỗ trợ bản cũ)</span></td></tr>';
        echo '<tr><th>Gemini API Key</th><td>';
        echo '<input type="password" autocomplete="new-password" name="ai_gemini_api_key" value="" placeholder="' . esc_attr($hasGeminiKey ? '•••••••• (Đã lưu — để trống để giữ nguyên)' : 'Nhập Gemini API Key...') . '" class="regular-text" style="min-width:340px;">';
        if ($hasGeminiKey) {
            echo '<label style="display:block;margin-top:6px;"><input type="checkbox" name="ai_clear_gemini_key" value="1"> Xóa Gemini API Key đã lưu</label>';
        }
        echo '<p class="description">API Key được mã hóa ở phía máy chủ và chỉ dùng để biên tập nội dung SEO theo yêu cầu của Admin.</p>';
        echo '</td></tr>';
        echo '<tr><th>Hình ảnh WebP &amp; Bộ nhớ đệm</th><td>';
        echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="ai_auto_fetch_official_images" value="1" ' . checked(! empty($cfg['auto_fetch_official_images']), true, false) . '> Tự động tải &amp; nén WebP ảnh báo chí chính thức (Steam / PlayDeltaForce / Garena) nếu nguồn thuộc tên miền phát hành; nguồn khác dùng ảnh chủ đề nội bộ hợp lệ bản quyền</label>';
        echo '<label style="display:block;"><input type="checkbox" name="ai_auto_purge_litespeed" value="1" ' . checked(! empty($cfg['auto_purge_litespeed']), true, false) . '> Tự động làm mới LiteSpeed Cache &amp; Rank Math XML Sitemap khi Admin xác nhận xuất bản bài viết</label>';
        echo '</td></tr>';
        echo '</table>';
        echo '<p class="submit" style="display:flex;gap:8px;flex-wrap:wrap;">';
        echo '<button type="submit" class="button button-primary">Lưu Cấu Hình Gemini</button>';
        echo '</p>';
        echo '</form>';

        // Nút kiểm tra kết nối Gemini + Xóa Cache bản tin
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;margin:10px 0 18px;max-width:1160px;">';
        echo '<form method="POST" style="margin:0;">';
        wp_nonce_field('dfh_news_admin_ai_test_gemini', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="ai_test_gemini">';
        echo '<button type="submit" class="button">🧪 Kiểm Tra Kết Nối Gemini</button></form>';

        echo '<form method="POST" style="margin:0;">';
        wp_nonce_field('dfh_news_admin_news_purge_cache', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="news_purge_cache">';
        echo '<button type="submit" class="button">🧹 Làm Mới Cache Bản Tin &amp; Sitemap</button></form>';
        echo '</div>';

        echo '<script>document.querySelectorAll(".dfh-seo-preset-btn").forEach(function(b){b.addEventListener("click",function(){var t=document.getElementById("dfh-seo-topic"),k=document.getElementById("dfh-seo-kw"),s=document.getElementById("dfh-seo-sec-kw"),c=document.getElementById("dfh-seo-cat"),sc=document.getElementById("dfh-seo-schema");if(t)t.value=b.getAttribute("data-topic")||"";if(k)k.value=b.getAttribute("data-kw")||"";if(s)s.value=b.getAttribute("data-sec")||"";if(c)c.value=b.getAttribute("data-cat")||"";if(sc)sc.value=b.getAttribute("data-schema")||"NewsArticle";if(t)t.focus();});});</script>';

        // 5. Lịch sử biên tập gần đây
        if (! empty($logs)) {
            echo '<h2>Lịch Sử Tạo &amp; Biên Tập Bản Tin (20 lượt gần nhất)</h2>';
            echo '<table class="widefat striped" style="max-width:1160px;"><thead><tr><th>Thời Gian</th><th>Số Nguồn</th><th>Bản Nháp Tạo</th><th>Chế Độ</th><th>Kết Quả</th></tr></thead><tbody>';
            foreach ($logs as $lg) {
                $modeLabel = match ((string) ($lg['mode'] ?? '')) {
                    'combine' => 'Gộp nguồn URL',
                    'seo_topic' => 'Chủ đề SEO',
                    default => 'Từng nguồn URL',
                };
                echo '<tr>';
                echo '<td>' . esc_html((string) ($lg['time'] ?? '')) . '</td>';
                echo '<td>' . (int) ($lg['urls_count'] ?? 0) . '</td>';
                echo '<td><strong style="color:#15803d;">+' . (int) ($lg['created_count'] ?? 0) . '</strong></td>';
                echo '<td>' . esc_html($modeLabel) . '</td>';
                echo '<td>' . esc_html((string) ($lg['message'] ?? '')) . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
    }
}
