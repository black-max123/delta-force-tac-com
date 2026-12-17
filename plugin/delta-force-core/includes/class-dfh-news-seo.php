<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Hệ thống Tối ưu & Kiểm tra Bài viết Chuẩn SEO cho Delta Force TAC-COM.
 *
 * Chức năng chính:
 * - Chuyển đổi Slug tiếng Việt không dấu, ngắn gọn chuẩn SEO.
 * - Kiểm tra toàn diện trước khi đăng (Pre-Publish Audit):
 *   1. Tiêu đề SEO, Từ khóa chính/phụ, Meta Description (140–160 ký tự), Mật độ từ khóa.
 *   2. Cấu trúc H1/H2/H3, Mở bài – Nội dung chính – Kết luận, kiểm tra chính tả & lỗi trình bày tiếng Việt.
 *   3. Liên kết nội bộ (Internal Links), Nguồn tham khảo & phát hiện liên kết hỏng/HTTP.
 *   4. Hình ảnh đại diện, tối ưu WebP, dung lượng, bản quyền nguồn ảnh & văn bản ALT.
 *   5. Kiểm tra trùng lặp tiêu đề, đường dẫn và nội dung (n-gram Jaccard) so với các bài hiện có.
 *   6. Dữ liệu có cấu trúc Schema JSON-LD (NewsArticle / Article / HowTo + BreadcrumbList).
 * - Tối ưu ảnh Media Library sang định dạng WebP 1-click (giữ nguyên bản gốc, không xóa ảnh cũ).
 * - Không bao giờ tự động xuất bản bài khi chưa có Admin xác nhận.
 */
final class DFH_News_SEO
{
    public const ALLOWED_SCHEMAS = ['NewsArticle', 'Article', 'HowTo'];

    public static function init(): void
    {
        add_action('wp_ajax_dfh_news_seo_audit', [self::class, 'ajax_seo_audit']);
        add_action('wp_ajax_dfh_news_optimize_webp', [self::class, 'ajax_optimize_webp']);
        add_action('wp_ajax_dfh_news_make_slug', [self::class, 'ajax_make_slug']);
    }

    /**
     * Chuyển chuỗi tiếng Việt có dấu thành URL Slug không dấu, ngắn gọn chuẩn SEO.
     */
    public static function vietnamese_slug(string $text, int $maxWords = 10): string
    {
        $text = trim(wp_strip_all_tags($text));
        if ($text === '') {
            return '';
        }

        $map = [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
            'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'À' => 'a', 'Á' => 'a', 'Ạ' => 'a', 'Ả' => 'a', 'Ã' => 'a',
            'Â' => 'a', 'Ầ' => 'a', 'Ấ' => 'a', 'Ậ' => 'a', 'Ẩ' => 'a', 'Ẫ' => 'a',
            'Ă' => 'a', 'Ằ' => 'a', 'Ắ' => 'a', 'Ặ' => 'a', 'Ẳ' => 'a', 'Ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'È' => 'e', 'É' => 'e', 'Ẹ' => 'e', 'Ẻ' => 'e', 'Ẽ' => 'e',
            'Ê' => 'e', 'Ề' => 'e', 'Ế' => 'e', 'Ệ' => 'e', 'Ể' => 'e', 'Ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'Ì' => 'i', 'Í' => 'i', 'Ị' => 'i', 'Ỉ' => 'i', 'Ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
            'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'Ò' => 'o', 'Ó' => 'o', 'Ọ' => 'o', 'Ỏ' => 'o', 'Õ' => 'o',
            'Ô' => 'o', 'Ồ' => 'o', 'Ố' => 'o', 'Ộ' => 'o', 'Ổ' => 'o', 'Ỗ' => 'o',
            'Ơ' => 'o', 'Ờ' => 'o', 'Ớ' => 'o', 'Ợ' => 'o', 'Ở' => 'o', 'Ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'Ù' => 'u', 'Ú' => 'u', 'Ụ' => 'u', 'Ủ' => 'u', 'Ũ' => 'u',
            'Ư' => 'u', 'Ừ' => 'u', 'Ứ' => 'u', 'Ự' => 'u', 'Ử' => 'u', 'Ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
            'Ỳ' => 'y', 'Ý' => 'y', 'Ỵ' => 'y', 'Ỷ' => 'y', 'Ỹ' => 'y',
            'đ' => 'd', 'Đ' => 'd', '×' => 'x',
        ];

        $ascii = strtr($text, $map);
        $ascii = strtolower($ascii);
        $ascii = (string) preg_replace('/[^a-z0-9]+/', '-', $ascii);
        $ascii = trim($ascii, '-');
        if ($ascii === '') {
            return '';
        }

        $parts = array_values(array_filter(explode('-', $ascii)));
        if ($maxWords > 0 && count($parts) > $maxWords) {
            $parts = array_slice($parts, 0, $maxWords);
        }
        $slug = implode('-', $parts);
        if (strlen($slug) > 72) {
            $slug = rtrim(substr($slug, 0, 72), '-');
        }

        return $slug;
    }

    /**
     * Lấy văn bản ALT của ảnh đại diện bản tin (ưu tiên meta bài viết -> ALT trong Media Library -> tiêu đề bài).
     */
    public static function get_cover_alt(int $postId): string
    {
        $customAlt = trim((string) get_post_meta($postId, '_dfh_news_cover_alt', true));
        if ($customAlt !== '') {
            return $customAlt;
        }
        $thumbId = (int) get_post_thumbnail_id($postId);
        if ($thumbId > 0) {
            $attAlt = trim((string) get_post_meta($thumbId, '_wp_attachment_image_alt', true));
            if ($attAlt !== '') {
                return $attAlt;
            }
        }

        return trim((string) get_the_title($postId)) ?: 'Hình ảnh minh họa Delta Force TAC-COM';
    }

    /**
     * Lấy loại Schema chuẩn của bài viết (NewsArticle | Article | HowTo).
     */
    public static function get_schema_type(int $postId): string
    {
        $type = trim((string) get_post_meta($postId, '_dfh_news_schema_type', true));
        if (in_array($type, self::ALLOWED_SCHEMAS, true)) {
            return $type;
        }
        $terms = wp_get_post_terms($postId, DFH_News::TAX_CAT, ['fields' => 'slugs']);
        if (! is_wp_error($terms) && is_array($terms)) {
            if (in_array('huong-dan', $terms, true) || in_array('safe-box-nhiem-vu', $terms, true)) {
                return 'HowTo';
            }
            if (in_array('ban-do', $terms, true) || in_array('nhan-vat-operator', $terms, true) || in_array('vat-pham-trang-bi', $terms, true)) {
                return 'Article';
            }
        }

        return 'NewsArticle';
    }

    /**
     * Gợi ý tự động loại Schema theo danh mục.
     */
    public static function recommend_schema_for_category(string $catSlug): string
    {
        return match ($catSlug) {
            'huong-dan', 'safe-box-nhiem-vu' => 'HowTo',
            'ban-do', 'nhan-vat-operator', 'vat-pham-trang-bi' => 'Article',
            default => 'NewsArticle',
        };
    }

    /**
     * Danh sách liên kết nội bộ gợi ý (dịch vụ + bài viết mới nhất) để chèn nhanh trong trình soạn thảo.
     *
     * @return array{services: list<array{label: string, url: string, anchor: string}>, articles: list<array{id: int, title: string, url: string}>}
     */
    public static function get_internal_link_suggestions(int $excludePostId = 0): array
    {
        $services = [
            ['label' => 'Kéo Lão Bản (1vs1 / 2vs1 / 3 Tam Thái Tử)', 'url' => DFH_Roles_Auth::page_url('keo-lao-ban'), 'anchor' => 'dịch vụ Kéo Lão Bản Delta Force'],
            ['label' => 'Hỗ trợ Safe Box 3×3', 'url' => DFH_Roles_Auth::page_url('safe-box'), 'anchor' => 'hỗ trợ nhiệm vụ Safe Box 3×3'],
            ['label' => 'Mua Đồ Vật Phẩm Hiếm', 'url' => DFH_Roles_Auth::page_url('mua-do'), 'anchor' => 'cửa hàng Mua Đồ Delta Force'],
            ['label' => 'Nạp Game Delta Force (qua UID)', 'url' => DFH_Roles_Auth::page_url('nap-game'), 'anchor' => 'dịch vụ Nạp Game Delta Force'],
            ['label' => 'Đội ngũ Hộ tống TIER-S/A/B', 'url' => DFH_Roles_Auth::page_url('ho-tong'), 'anchor' => 'đội ngũ Hộ tống TIER-S/A/B'],
            ['label' => 'Đặt Lịch Hộ Tống Trực Tiếp', 'url' => DFH_Roles_Auth::page_url('dat-lich'), 'anchor' => 'đặt lịch Hộ tống Delta Force'],
            ['label' => 'Cổng Bản Tin Delta Force', 'url' => DFH_News::news_portal_url(), 'anchor' => 'Bản tin Delta Force mới nhất'],
        ];

        $q = get_posts([
            'post_type' => DFH_News::CPT,
            'post_status' => 'publish',
            'posts_per_page' => 8,
            'post__not_in' => $excludePostId > 0 ? [$excludePostId] : [],
            'orderby' => 'date',
            'order' => 'DESC',
        ]);

        $articles = [];
        foreach ($q as $p) {
            if ($p instanceof WP_Post) {
                $articles[] = [
                    'id' => (int) $p->ID,
                    'title' => get_the_title($p),
                    'url' => (string) get_permalink($p),
                ];
            }
        }

        return ['services' => $services, 'articles' => $articles];
    }

    /**
     * Lấy thông tin chi tiết ảnh đại diện (định dạng, dung lượng KB, kích thước px, trạng thái WebP).
     *
     * @return array{thumb_id: int, url: string, ext: string, mime: string, size_kb: float, width: int, height: int, is_webp_or_svg: bool, can_convert_webp: bool, license: string}
     */
    public static function get_image_diagnostics(int $thumbId, int $postId = 0): array
    {
        $info = [
            'thumb_id' => $thumbId,
            'url' => '',
            'ext' => '',
            'mime' => '',
            'size_kb' => 0.0,
            'width' => 0,
            'height' => 0,
            'is_webp_or_svg' => false,
            'can_convert_webp' => false,
            'license' => $postId > 0 ? (string) get_post_meta($postId, '_dfh_news_image_license', true) : '',
        ];

        if ($thumbId > 0) {
            $file = get_attached_file($thumbId);
            $url = (string) wp_get_attachment_image_url($thumbId, 'large');
            $mime = (string) get_post_mime_type($thumbId);
            $meta = wp_get_attachment_metadata($thumbId);
            $ext = is_string($file) && $file !== '' ? strtolower((string) pathinfo($file, PATHINFO_EXTENSION)) : '';

            $info['url'] = $url;
            $info['ext'] = $ext;
            $info['mime'] = $mime;
            if (is_string($file) && $file !== '' && file_exists($file)) {
                $info['size_kb'] = round(((int) filesize($file)) / 1024, 1);
            }
            if (is_array($meta)) {
                $info['width'] = (int) ($meta['width'] ?? 0);
                $info['height'] = (int) ($meta['height'] ?? 0);
            }
            $info['is_webp_or_svg'] = in_array($ext, ['webp', 'svg'], true) || str_contains($mime, 'webp') || str_contains($mime, 'svg');
            $info['can_convert_webp'] = in_array($ext, ['jpg', 'jpeg', 'png'], true);

            return $info;
        }

        if ($postId > 0) {
            $fallbackUrl = DFH_News::get_cover_url($postId, 'large');
            $ext = strtolower((string) pathinfo((string) wp_parse_url($fallbackUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
            $info['url'] = $fallbackUrl;
            $info['ext'] = $ext ?: 'svg';
            $info['is_webp_or_svg'] = in_array($info['ext'], ['webp', 'svg'], true);
            $info['width'] = 1200;
            $info['height'] = 675;
        }

        return $info;
    }

    /**
     * Tối ưu & chuyển đổi 1 ảnh Media Library (JPG/PNG) sang bản WebP gọn nhẹ (<= 1200px, chất lượng 82), giữ nguyên ảnh gốc và gán ALT SEO.
     *
     * @return array{ok: bool, attachment_id: int, url: string, size_kb: float, width: int, height: int, message: string}
     */
    public static function optimize_attachment_to_webp(int $attachmentId, string $altText = '', int $parentPostId = 0): array
    {
        if ($attachmentId <= 0) {
            return ['ok' => false, 'attachment_id' => 0, 'url' => '', 'size_kb' => 0.0, 'width' => 0, 'height' => 0, 'message' => 'Chưa chọn ảnh từ Thư viện Media.'];
        }
        $file = get_attached_file($attachmentId);
        if (! is_string($file) || $file === '' || ! file_exists($file)) {
            return ['ok' => false, 'attachment_id' => $attachmentId, 'url' => '', 'size_kb' => 0.0, 'width' => 0, 'height' => 0, 'message' => 'Không tìm thấy tệp ảnh gốc trên máy chủ.'];
        }
        $ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'webp') {
            if ($altText !== '') {
                update_post_meta($attachmentId, '_wp_attachment_image_alt', sanitize_text_field($altText));
            }
            $diag = self::get_image_diagnostics($attachmentId);

            return [
                'ok' => true,
                'attachment_id' => $attachmentId,
                'url' => $diag['url'],
                'size_kb' => $diag['size_kb'],
                'width' => $diag['width'],
                'height' => $diag['height'],
                'message' => 'Ảnh đã ở định dạng WebP (' . $diag['size_kb'] . ' KB).',
            ];
        }
        if (! in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            return ['ok' => false, 'attachment_id' => $attachmentId, 'url' => '', 'size_kb' => 0.0, 'width' => 0, 'height' => 0, 'message' => 'Chỉ hỗ trợ chuyển đổi ảnh JPG/JPEG/PNG sang WebP.'];
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        $editor = wp_get_image_editor($file);
        if (is_wp_error($editor)) {
            return ['ok' => false, 'attachment_id' => $attachmentId, 'url' => '', 'size_kb' => 0.0, 'width' => 0, 'height' => 0, 'message' => 'Máy chủ không đọc được ảnh: ' . $editor->get_error_message()];
        }
        if (! $editor->supports_mime_type('image/webp')) {
            return ['ok' => false, 'attachment_id' => $attachmentId, 'url' => '', 'size_kb' => 0.0, 'width' => 0, 'height' => 0, 'message' => 'PHP GD/Imagick trên máy chủ chưa hỗ trợ xuất WebP.'];
        }

        $size = $editor->get_size();
        if (is_array($size) && (int) ($size['width'] ?? 0) > 1200) {
            $editor->resize(1200, 675, false);
        }
        $editor->set_quality(82);

        $dir = dirname($file);
        $base = sanitize_file_name(pathinfo($file, PATHINFO_FILENAME));
        $destFile = trailingslashit($dir) . wp_unique_filename($dir, $base . '-seo.webp');
        $saved = $editor->save($destFile, 'image/webp');
        if (is_wp_error($saved) || empty($saved['path']) || ! file_exists((string) $saved['path'])) {
            return ['ok' => false, 'attachment_id' => $attachmentId, 'url' => '', 'size_kb' => 0.0, 'width' => 0, 'height' => 0, 'message' => 'Không thể lưu tệp WebP trên máy chủ.'];
        }

        $savedPath = (string) $saved['path'];
        $finalAlt = trim($altText) !== '' ? sanitize_text_field($altText) : (trim((string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true)) ?: get_the_title($attachmentId));

        $newAttId = wp_insert_attachment([
            'post_mime_type' => 'image/webp',
            'post_title' => $finalAlt ?: $base,
            'post_content' => '',
            'post_status' => 'inherit',
        ], $savedPath, $parentPostId);

        if (is_wp_error($newAttId) || ! $newAttId) {
            return ['ok' => false, 'attachment_id' => $attachmentId, 'url' => '', 'size_kb' => 0.0, 'width' => 0, 'height' => 0, 'message' => 'Không thể đăng ký ảnh WebP vào Thư viện Media.'];
        }
        $newAttId = (int) $newAttId;
        $meta = wp_generate_attachment_metadata($newAttId, $savedPath);
        if (is_array($meta)) {
            wp_update_attachment_metadata($newAttId, $meta);
        }
        update_post_meta($newAttId, '_wp_attachment_image_alt', $finalAlt);

        $newSizeKb = round(((int) filesize($savedPath)) / 1024, 1);
        $oldSizeKb = round(((int) filesize($file)) / 1024, 1);

        return [
            'ok' => true,
            'attachment_id' => $newAttId,
            'url' => (string) wp_get_attachment_image_url($newAttId, 'large'),
            'size_kb' => $newSizeKb,
            'width' => (int) ($saved['width'] ?? 0),
            'height' => (int) ($saved['height'] ?? 0),
            'message' => 'Đã tối ưu ảnh sang WebP thành công: ' . $oldSizeKb . ' KB → ' . $newSizeKb . ' KB (đã giữ nguyên ảnh gốc).',
        ];
    }

    /**
     * Xây dựng dữ liệu Schema JSON-LD chuẩn Google (@graph: NewsArticle/Article/HowTo + BreadcrumbList).
     *
     * @param  array<string, mixed>|null  $override
     * @return array<string, mixed>
     */
    public static function build_schema_graph(int $postId, ?array $override = null): array
    {
        $post = $postId > 0 ? get_post($postId) : null;
        $title = is_array($override) && isset($override['title']) ? trim((string) $override['title']) : ($post ? get_the_title($postId) : '');
        $seoTitle = is_array($override) && ! empty($override['seo_title']) ? trim((string) $override['seo_title']) : (trim((string) get_post_meta($postId, '_dfh_news_seo_title', true)) ?: $title);
        $seoDesc = is_array($override) && ! empty($override['seo_desc']) ? trim((string) $override['seo_desc']) : (trim((string) get_post_meta($postId, '_dfh_news_seo_desc', true)) ?: ($post ? wp_strip_all_tags((string) $post->post_excerpt) : ''));
        $content = is_array($override) && isset($override['content']) ? (string) $override['content'] : ($post ? (string) $post->post_content : '');
        $schemaType = is_array($override) && ! empty($override['schema_type']) && in_array((string) $override['schema_type'], self::ALLOWED_SCHEMAS, true)
            ? (string) $override['schema_type']
            : ($postId > 0 ? self::get_schema_type($postId) : 'NewsArticle');
        $focusKw = is_array($override) && isset($override['focus_keyword']) ? trim((string) $override['focus_keyword']) : trim((string) get_post_meta($postId, '_dfh_news_focus_keyword', true));
        $secKw = is_array($override) && isset($override['secondary_keywords']) ? trim((string) $override['secondary_keywords']) : trim((string) get_post_meta($postId, '_dfh_news_secondary_keywords', true));
        $sourceUrl = is_array($override) && isset($override['source_url']) ? trim((string) $override['source_url']) : trim((string) get_post_meta($postId, '_dfh_news_source_url', true));
        $coverAlt = is_array($override) && ! empty($override['cover_alt']) ? trim((string) $override['cover_alt']) : ($postId > 0 ? self::get_cover_alt($postId) : $title);

        $slug = is_array($override) && ! empty($override['slug']) ? sanitize_title((string) $override['slug']) : ($post ? (string) $post->post_name : self::vietnamese_slug($title));
        $url = ($post instanceof WP_Post && $post->post_status === 'publish')
            ? (string) get_permalink($postId)
            : trailingslashit(home_url('/ban-tin/' . ($slug ?: 'bai-viet-moi')));

        $thumbId = is_array($override) && isset($override['thumbnail_id']) ? (int) $override['thumbnail_id'] : ($postId > 0 ? (int) get_post_thumbnail_id($postId) : 0);
        $imgDiag = self::get_image_diagnostics($thumbId, $postId);
        $coverUrl = $imgDiag['url'] !== '' ? $imgDiag['url'] : (trailingslashit(get_template_directory_uri()) . 'assets/images/news/cover-overview.svg');

        $catName = 'Bản tin Delta Force';
        $catUrl = DFH_News::news_portal_url();
        if ($postId > 0) {
            $terms = wp_get_post_terms($postId, DFH_News::TAX_CAT);
            if (! is_wp_error($terms) && ! empty($terms)) {
                $catName = (string) $terms[0]->name;
                $catUrl = DFH_News::news_portal_url(['danh_muc' => (string) $terms[0]->slug]);
            }
        }

        $plainBody = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: '');
        $wordCount = $plainBody !== '' ? count(preg_split('/\s+/u', $plainBody) ?: []) : 0;

        $kwList = array_values(array_filter(array_unique(array_map('trim', array_merge(
            $focusKw !== '' ? [$focusKw] : [],
            $secKw !== '' ? explode(',', $secKw) : []
        )))));

        $authorName = ($post instanceof WP_Post)
            ? (get_the_author_meta('display_name', (int) $post->post_author) ?: 'Ban biên tập Delta Force TAC-COM')
            : 'Ban biên tập Delta Force TAC-COM';
        $siteName = get_bloginfo('name') ?: 'Delta Force TAC-COM';
        $logoUrl = '';
        $customLogoId = (int) get_theme_mod('custom_logo', 0);
        if ($customLogoId > 0) {
            $logoUrl = (string) wp_get_attachment_image_url($customLogoId, 'full');
        }
        if ($logoUrl === '') {
            $logoUrl = trailingslashit(get_template_directory_uri()) . 'assets/images/logo-df-taccom.svg';
        }

        $imageObject = [
            '@type' => 'ImageObject',
            'url' => $coverUrl,
            'width' => $imgDiag['width'] > 0 ? $imgDiag['width'] : 1200,
            'height' => $imgDiag['height'] > 0 ? $imgDiag['height'] : 675,
            'caption' => $coverAlt,
        ];

        $datePub = $post instanceof WP_Post ? get_the_date('c', $postId) : wp_date('c');
        $dateMod = $post instanceof WP_Post ? get_the_modified_date('c', $postId) : wp_date('c');

        $graph = [];

        $articleNode = [
            '@type' => $schemaType === 'HowTo' ? 'Article' : $schemaType,
            '@id' => $url . '#article',
            'headline' => mb_substr($seoTitle ?: $title, 0, 110),
            'description' => mb_substr($seoDesc, 0, 160),
            'image' => $imageObject,
            'datePublished' => $datePub,
            'dateModified' => $dateMod,
            'inLanguage' => 'vi-VN',
            'articleSection' => $catName,
            'wordCount' => $wordCount,
            'author' => [
                '@type' => 'Person',
                'name' => $authorName,
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => $siteName,
                'url' => home_url('/'),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => $logoUrl,
                ],
            ],
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $url,
            ],
        ];
        if (! empty($kwList)) {
            $articleNode['keywords'] = implode(', ', $kwList);
        }
        if ($sourceUrl !== '' && preg_match('#^https://#i', $sourceUrl)) {
            $articleNode['isBasedOn'] = $sourceUrl;
        }
        $graph[] = $articleNode;

        // Nếu bài viết chọn Schema HowTo (hướng dẫn / mẹo chơi / Safe Box), tự động tạo HowToStep từ H2/H3
        if ($schemaType === 'HowTo') {
            $steps = self::extract_howto_steps($content);
            if (! empty($steps)) {
                $graph[] = [
                    '@type' => 'HowTo',
                    '@id' => $url . '#howto',
                    'name' => mb_substr($seoTitle ?: $title, 0, 110),
                    'description' => mb_substr($seoDesc, 0, 160),
                    'image' => $coverUrl,
                    'inLanguage' => 'vi-VN',
                    'step' => $steps,
                ];
            }
        }

        // BreadcrumbList chuẩn SEO
        $graph[] = [
            '@type' => 'BreadcrumbList',
            '@id' => $url . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Trang chủ', 'item' => home_url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Bản tin Delta Force', 'item' => DFH_News::news_portal_url()],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $catName, 'item' => $catUrl],
                ['@type' => 'ListItem', 'position' => 4, 'name' => $title ?: 'Bài viết', 'item' => $url],
            ],
        ];

        return [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];
    }

    /**
     * Trích xuất các bước HowToStep từ nội dung HTML có H2/H3.
     *
     * @return list<array{ '@type': string, position: int, name: string, text: string }>
     */
    private static function extract_howto_steps(string $html): array
    {
        $steps = [];
        if (preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>(.*?)(?=<h[23][^>]*>|\z)/is', $html, $matches, PREG_SET_ORDER)) {
            $pos = 0;
            foreach ($matches as $m) {
                $heading = trim(html_entity_decode(wp_strip_all_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $body = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: '');
                if ($heading === '' || mb_strlen($body) < 20) {
                    continue;
                }
                if (preg_match('/^(kết\s*luận|tổng\s*kết|nguồn\s*tin)/iu', $heading)) {
                    continue;
                }
                $pos++;
                $steps[] = [
                    '@type' => 'HowToStep',
                    'position' => $pos,
                    'name' => mb_substr($heading, 0, 120),
                    'text' => mb_substr($body, 0, 320),
                ];
                if ($pos >= 8) {
                    break;
                }
            }
        }

        return $steps;
    }

    /**
     * Phân tích & chấm điểm bài viết chuẩn SEO từ 1 WP_Post đã lưu.
     *
     * @return array<string, mixed>
     */
    public static function analyze_post(int $postId): array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return self::analyze_article([]);
        }
        $cats = wp_get_post_terms($postId, DFH_News::TAX_CAT, ['fields' => 'ids']);
        $tags = wp_get_post_terms($postId, DFH_News::TAX_TAG, ['fields' => 'names']);

        return self::analyze_article([
            'post_id' => $postId,
            'title' => (string) $post->post_title,
            'slug' => (string) $post->post_name,
            'excerpt' => (string) $post->post_excerpt,
            'content' => (string) $post->post_content,
            'seo_title' => (string) get_post_meta($postId, '_dfh_news_seo_title', true),
            'seo_desc' => (string) get_post_meta($postId, '_dfh_news_seo_desc', true),
            'focus_keyword' => (string) get_post_meta($postId, '_dfh_news_focus_keyword', true),
            'secondary_keywords' => (string) get_post_meta($postId, '_dfh_news_secondary_keywords', true),
            'cover_alt' => self::get_cover_alt($postId),
            'thumbnail_id' => (int) get_post_thumbnail_id($postId),
            'source_url' => (string) get_post_meta($postId, '_dfh_news_source_url', true),
            'schema_type' => self::get_schema_type($postId),
            'cat_ids' => is_array($cats) ? $cats : [],
            'tags' => is_array($tags) ? implode(', ', $tags) : '',
        ]);
    }

    /**
     * Bộ kiểm tra toàn diện trước khi đăng (SEO, Chính tả, Liên kết, Hình ảnh/WebP/ALT, Trùng lặp, Schema).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function analyze_article(array $data): array
    {
        $postId = (int) ($data['post_id'] ?? 0);
        $title = trim((string) ($data['title'] ?? ''));
        $slug = trim((string) ($data['slug'] ?? ''));
        $excerpt = trim((string) ($data['excerpt'] ?? ''));
        $content = (string) ($data['content'] ?? '');
        $seoTitle = trim((string) ($data['seo_title'] ?? '')) ?: $title;
        $seoDesc = trim((string) ($data['seo_desc'] ?? '')) ?: $excerpt;
        $focusKw = trim((string) ($data['focus_keyword'] ?? ''));
        $secKwRaw = trim((string) ($data['secondary_keywords'] ?? ''));
        $coverAlt = trim((string) ($data['cover_alt'] ?? ''));
        $thumbId = (int) ($data['thumbnail_id'] ?? 0);
        $sourceUrl = trim((string) ($data['source_url'] ?? ''));
        $schemaType = trim((string) ($data['schema_type'] ?? 'NewsArticle'));
        $catIds = array_filter(array_map('intval', (array) ($data['cat_ids'] ?? [])));
        $tagsRaw = trim((string) ($data['tags'] ?? ''));
        $tagsList = array_values(array_filter(array_map('trim', explode(',', $tagsRaw))));
        $secKwList = array_values(array_filter(array_map('trim', explode(',', $secKwRaw))));

        $effectiveSlug = $slug !== '' ? $slug : self::vietnamese_slug($title);
        $plainText = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $words = $plainText !== '' ? (preg_split('/\s+/u', $plainText) ?: []) : [];
        $wordCount = count($words);

        $checks = [];
        $addCheck = static function (string $group, string $code, string $status, string $label, string $detail, int $weight) use (&$checks): void {
            $checks[] = [
                'group' => $group,
                'code' => $code,
                'status' => $status, // pass | warn | fail
                'label' => $label,
                'detail' => $detail,
                'weight' => $weight,
            ];
        };

        $kwLower = mb_strtolower($focusKw, 'UTF-8');
        $kwSlug = self::vietnamese_slug($focusKw, 12);

        // --- 1. TỪ KHÓA & TIÊU ĐỀ SEO ---
        if ($focusKw === '') {
            $addCheck('seo', 'focus_kw', 'fail', 'Từ khóa chính', 'Chưa nhập Từ khóa chính (VD: hướng dẫn Zero Dam Delta Force).', 10);
        } else {
            $inTitle = mb_stripos($title, $focusKw, 0, 'UTF-8') !== false;
            $inSeoTitle = mb_stripos($seoTitle, $focusKw, 0, 'UTF-8') !== false;
            $inDesc = mb_stripos($seoDesc, $focusKw, 0, 'UTF-8') !== false;
            $inSlug = $kwSlug !== '' && str_contains(strtolower($effectiveSlug), $kwSlug);

            $hits = ($inTitle ? 1 : 0) + ($inSeoTitle ? 1 : 0) + ($inDesc ? 1 : 0) + ($inSlug ? 1 : 0);
            $missing = [];
            if (! $inTitle) {
                $missing[] = 'Tiêu đề bài';
            }
            if (! $inSeoTitle) {
                $missing[] = 'Tiêu đề SEO';
            }
            if (! $inDesc) {
                $missing[] = 'Meta Description';
            }
            if (! $inSlug) {
                $missing[] = 'URL (Slug)';
            }
            if ($hits === 4) {
                $addCheck('seo', 'focus_kw', 'pass', 'Phân bổ từ khóa chính', 'Từ khóa "' . $focusKw . '" đã có mặt đầy đủ trong Tiêu đề, Meta Title, Meta Description và URL.', 10);
            } elseif ($hits >= 2) {
                $addCheck('seo', 'focus_kw', 'warn', 'Phân bổ từ khóa chính', 'Từ khóa "' . $focusKw . '" còn thiếu ở: ' . implode(', ', $missing) . '.', 10);
            } else {
                $addCheck('seo', 'focus_kw', 'fail', 'Phân bổ từ khóa chính', 'Từ khóa "' . $focusKw . '" chưa xuất hiện ở: ' . implode(', ', $missing) . '.', 10);
            }

            // Mật độ từ khóa trong nội dung
            $kwCount = $plainText !== '' ? mb_substr_count(mb_strtolower($plainText, 'UTF-8'), $kwLower) : 0;
            $kwWords = max(1, count(preg_split('/\s+/u', $focusKw) ?: []));
            $density = $wordCount > 0 ? round(($kwCount * $kwWords / $wordCount) * 100, 2) : 0.0;
            if ($kwCount === 0) {
                $addCheck('seo', 'kw_density', 'fail', 'Mật độ từ khóa trong bài', 'Từ khóa chính chưa xuất hiện trong nội dung bài viết.', 6);
            } elseif ($density >= 0.4 && $density <= 3.0) {
                $addCheck('seo', 'kw_density', 'pass', 'Mật độ từ khóa trong bài', 'Xuất hiện ' . $kwCount . ' lần (~' . $density . '% — tự nhiên, không nhồi nhét).', 6);
            } elseif ($density > 3.0) {
                $addCheck('seo', 'kw_density', 'warn', 'Mật độ từ khóa trong bài', 'Xuất hiện ' . $kwCount . ' lần (~' . $density . '% — hơi dày, nên giảm dưới 2.8% để tránh nhồi nhét từ khóa).', 6);
            } else {
                $addCheck('seo', 'kw_density', 'warn', 'Mật độ từ khóa trong bài', 'Xuất hiện ' . $kwCount . ' lần (~' . $density . '% — nên nhắc tự nhiên thêm 1–2 lần ở Mở bài/H2/Kết luận).', 6);
            }
        }

        // Độ dài Tiêu đề SEO
        $seoTitleLen = mb_strlen($seoTitle, 'UTF-8');
        if ($seoTitleLen >= 40 && $seoTitleLen <= 68) {
            $addCheck('seo', 'seo_title_len', 'pass', 'Độ dài Tiêu đề SEO', $seoTitleLen . ' ký tự (chuẩn hiển thị Google 45–65 ký tự).', 6);
        } elseif ($seoTitleLen > 0 && $seoTitleLen <= 85) {
            $addCheck('seo', 'seo_title_len', 'warn', 'Độ dài Tiêu đề SEO', $seoTitleLen . ' ký tự (nên điều chỉnh trong khoảng 45–65 ký tự để không bị cắt trên Google).', 6);
        } else {
            $addCheck('seo', 'seo_title_len', 'fail', 'Độ dài Tiêu đề SEO', $seoTitleLen === 0 ? 'Chưa nhập Tiêu đề SEO.' : $seoTitleLen . ' ký tự (quá dài, sẽ bị cắt trên kết quả tìm kiếm).', 6);
        }

        // Độ dài Meta Description (140–160 ký tự)
        $seoDescLen = mb_strlen($seoDesc, 'UTF-8');
        if ($seoDescLen >= 135 && $seoDescLen <= 165) {
            $addCheck('seo', 'seo_desc_len', 'pass', 'Độ dài Meta Description', $seoDescLen . ' ký tự (chuẩn tối ưu 140–160 ký tự).', 6);
        } elseif ($seoDescLen >= 90 && $seoDescLen <= 185) {
            $addCheck('seo', 'seo_desc_len', 'warn', 'Độ dài Meta Description', $seoDescLen . ' ký tự (khuyến nghị viết gọn trong 140–160 ký tự để tối ưu tỷ lệ nhấp CTR).', 6);
        } else {
            $addCheck('seo', 'seo_desc_len', 'fail', 'Độ dài Meta Description', $seoDescLen === 0 ? 'Chưa nhập Meta Description.' : $seoDescLen . ' ký tự (cần điều chỉnh về khoảng 140–160 ký tự).', 6);
        }

        // URL ngắn gọn, không dấu
        $slugOk = $effectiveSlug !== '' && preg_match('/^[a-z0-9-]+$/', $effectiveSlug) && strlen($effectiveSlug) <= 75;
        if ($slugOk) {
            $addCheck('seo', 'slug_clean', 'pass', 'Đường dẫn URL không dấu', '/ban-tin/' . $effectiveSlug . '/ (' . strlen($effectiveSlug) . ' ký tự, sạch chuẩn SEO).', 5);
        } else {
            $addCheck('seo', 'slug_clean', 'warn', 'Đường dẫn URL không dấu', 'URL nên ngắn gọn dưới 75 ký tự và chỉ gồm chữ không dấu + dấu gạch ngang.', 5);
        }

        // Từ khóa phụ
        if (count($secKwList) >= 2) {
            $addCheck('seo', 'secondary_kw', 'pass', 'Từ khóa phụ', 'Đã cấu hình ' . count($secKwList) . ' từ khóa phụ mở rộng ngữ nghĩa.', 4);
        } else {
            $addCheck('seo', 'secondary_kw', 'warn', 'Từ khóa phụ', 'Nên thêm ít nhất 2–4 từ khóa phụ liên quan (phân cách bằng dấu phẩy).', 4);
        }

        // --- 2. CẤU TRÚC NỘI DUNG & CHÍNH TẢ ---
        $h1Count = preg_match_all('/<h1\b[^>]*>/i', $content);
        $h2Count = preg_match_all('/<h2\b[^>]*>/i', $content);
        $h3Count = preg_match_all('/<h3\b[^>]*>/i', $content);

        if ($h1Count > 0) {
            $addCheck('content', 'heading_h1', 'fail', 'Phân cấp thẻ H1 duy nhất', 'Phát hiện ' . $h1Count . ' thẻ <h1> bên trong nội dung. Tiêu đề bài đã là H1, hãy đổi các mục bên trong sang H2/H3.', 6);
        } else {
            $addCheck('content', 'heading_h1', 'pass', 'Phân cấp thẻ H1 duy nhất', 'Tiêu đề bài viết là H1 duy nhất; không bị trùng H1 trong nội dung.', 6);
        }

        if ($h2Count >= 2 && $h3Count >= 1) {
            $addCheck('content', 'heading_h2_h3', 'pass', 'Cấu trúc thẻ H2 & H3', 'Có ' . $h2Count . ' thẻ H2 và ' . $h3Count . ' thẻ H3 — tự động sinh Mục lục rõ ràng.', 7);
        } elseif ($h2Count >= 2) {
            $addCheck('content', 'heading_h2_h3', 'warn', 'Cấu trúc thẻ H2 & H3', 'Đã có ' . $h2Count . ' thẻ H2; nên bổ sung thêm thẻ H3 cho các ý nhỏ để bài sâu hơn.', 7);
        } else {
            $addCheck('content', 'heading_h2_h3', 'fail', 'Cấu trúc thẻ H2 & H3', 'Mới có ' . $h2Count . ' thẻ H2. Cần ít nhất 2 thẻ H2 (nội dung chính + kết luận) để tối ưu SEO.', 7);
        }

        // Mở bài & Kết luận
        $partsByH2 = preg_split('/<h2\b[^>]*>/i', $content, 2) ?: [''];
        $introText = trim(wp_strip_all_tags((string) ($partsByH2[0] ?? '')));
        $hasIntro = mb_strlen($introText, 'UTF-8') >= 60;
        $hasConclusion = (bool) preg_match('/<h[23][^>]*>[^<]*(kết\s*luận|tổng\s*kết|lời\s*kết|lưu\s*ý|tạm\s*kết)/iu', $content);
        if ($hasIntro && $hasConclusion) {
            $addCheck('content', 'structure_3parts', 'pass', 'Bố cục Mở bài – Thân bài – Kết luận', 'Đủ 3 phần: Mở bài dẫn nhập, nội dung chính theo mục H2/H3 và phần Kết luận rõ ràng.', 6);
        } else {
            $missP = [];
            if (! $hasIntro) {
                $missP[] = 'đoạn Mở bài trước H2 đầu tiên';
            }
            if (! $hasConclusion) {
                $missP[] = 'mục Kết luận / Tổng kết ở cuối bài';
            }
            $addCheck('content', 'structure_3parts', 'warn', 'Bố cục Mở bài – Thân bài – Kết luận', 'Nên bổ sung: ' . implode(' và ', $missP) . '.', 6);
        }

        // Độ dài bài viết
        if ($wordCount >= 400) {
            $addCheck('content', 'word_count', 'pass', 'Độ dài nội dung bài viết', $wordCount . ' từ — đủ chiều sâu thông tin chuẩn SEO.', 6);
        } elseif ($wordCount >= 220) {
            $addCheck('content', 'word_count', 'warn', 'Độ dài nội dung bài viết', $wordCount . ' từ (khuyến nghị 450–900 từ để tăng khả năng lên top tìm kiếm).', 6);
        } else {
            $addCheck('content', 'word_count', 'fail', 'Độ dài nội dung bài viết', $wordCount . ' từ — nội dung còn quá ngắn (cần tối thiểu 350+ từ).', 6);
        }

        // Kiểm tra chính tả & lỗi trình bày tiếng Việt
        $spellIssues = self::check_vietnamese_spelling($content, $plainText);
        if (empty($spellIssues)) {
            $addCheck('spelling', 'vn_spelling', 'pass', 'Kiểm tra chính tả & trình bày', 'Không phát hiện lỗi lặp từ, sai thuật ngữ Delta Force, lỗi dấu câu hay dấu giữ chỗ chưa điền.', 6);
        } else {
            $hasPlaceholder = false;
            foreach ($spellIssues as $si) {
                if (str_contains($si, 'giữ chỗ')) {
                    $hasPlaceholder = true;
                }
            }
            $addCheck('spelling', 'vn_spelling', $hasPlaceholder ? 'fail' : 'warn', 'Kiểm tra chính tả & trình bày', 'Phát hiện ' . count($spellIssues) . ' điểm cần rà soát: ' . implode(' ; ', array_slice($spellIssues, 0, 4)), 6);
        }

        // --- 3. LIÊN KẾT NỘI BỘ & NGUỒN THAM KHẢO ---
        $linkAudit = self::audit_links($content, $sourceUrl);
        if ($linkAudit['internal_count'] >= 1) {
            $addCheck('links', 'internal_links', 'pass', 'Liên kết nội bộ (Internal Link)', 'Đã có ' . $linkAudit['internal_count'] . ' liên kết nội bộ đến các trang/bài viết trên website.', 5);
        } else {
            $addCheck('links', 'internal_links', 'warn', 'Liên kết nội bộ (Internal Link)', 'Chưa có liên kết nội bộ trong nội dung. Hãy chèn 1–2 liên kết tự nhiên đến dịch vụ hoặc bài viết liên quan.', 5);
        }

        if (! empty($linkAudit['bad_links'])) {
            $addCheck('links', 'broken_links', 'fail', 'Kiểm tra liên kết hợp lệ', 'Phát hiện liên kết lỗi/không an toàn: ' . implode(', ', array_slice($linkAudit['bad_links'], 0, 3)), 5);
        } else {
            $extInfo = $linkAudit['external_count'] > 0 || $sourceUrl !== ''
                ? 'Đã kiểm tra ' . ($linkAudit['external_count'] + ($sourceUrl !== '' ? 1 : 0)) . ' liên kết ngoài/nguồn tham khảo hợp lệ (HTTPS).'
                : 'Không có liên kết hỏng. Có thể thêm URL nguồn tham khảo chính thức nếu là tin tổng hợp.';
            $addCheck('links', 'broken_links', 'pass', 'Kiểm tra liên kết hợp lệ', $extInfo, 5);
        }

        // --- 4. HÌNH ẢNH, WEBP & ALT ---
        $imgDiag = self::get_image_diagnostics($thumbId, $postId);
        $hasMediaThumb = $thumbId > 0;
        if ($hasMediaThumb && $imgDiag['is_webp_or_svg'] && $imgDiag['size_kb'] <= 320) {
            $addCheck('image', 'cover_webp', 'pass', 'Ảnh đại diện & Định dạng WebP', 'Ảnh đại diện Media Library (' . strtoupper($imgDiag['ext']) . ', ' . $imgDiag['size_kb'] . ' KB) đã tối ưu tốc độ tải.', 6);
        } elseif ($hasMediaThumb) {
            $msg = 'Ảnh đại diện đang là ' . strtoupper($imgDiag['ext'] ?: 'IMG') . ' (' . $imgDiag['size_kb'] . ' KB).';
            if ($imgDiag['can_convert_webp']) {
                $msg .= ' Nên bấm nút "Tối ưu sang WebP" để giảm dung lượng.';
            }
            $addCheck('image', 'cover_webp', 'warn', 'Ảnh đại diện & Định dạng WebP', $msg, 6);
        } else {
            $addCheck('image', 'cover_webp', 'warn', 'Ảnh đại diện & Định dạng WebP', 'Đang dùng ảnh bìa SVG mặc định theo chuyên mục (hợp lệ bản quyền). Bạn có thể chọn thêm ảnh riêng từ Media Library và nén WebP.', 6);
        }

        if ($coverAlt === '') {
            $addCheck('image', 'cover_alt', 'fail', 'Văn bản ALT ảnh đại diện', 'Chưa nhập văn bản ALT mô tả ảnh đại diện.', 5);
        } elseif ($focusKw !== '' && mb_stripos($coverAlt, $focusKw, 0, 'UTF-8') === false) {
            $addCheck('image', 'cover_alt', 'warn', 'Văn bản ALT ảnh đại diện', 'Đã có ALT ("' . mb_substr($coverAlt, 0, 50) . '"), nhưng nên chèn thêm từ khóa chính để tăng điểm SEO hình ảnh.', 5);
        } else {
            $addCheck('image', 'cover_alt', 'pass', 'Văn bản ALT ảnh đại diện', 'ALT mô tả rõ ràng và tối ưu từ khóa: "' . mb_substr($coverAlt, 0, 60) . '".', 5);
        }

        $inlineImgAudit = self::audit_inline_images($content);
        if ($inlineImgAudit['missing_alt'] > 0 || $inlineImgAudit['unverified_external'] > 0) {
            $parts = [];
            if ($inlineImgAudit['missing_alt'] > 0) {
                $parts[] = $inlineImgAudit['missing_alt'] . ' ảnh trong bài thiếu thuộc tính ALT';
            }
            if ($inlineImgAudit['unverified_external'] > 0) {
                $parts[] = $inlineImgAudit['unverified_external'] . ' ảnh hotlink từ tên miền ngoài cần kiểm tra bản quyền';
            }
            $addCheck('image', 'inline_images', 'warn', 'Hình ảnh & Bản quyền trong bài', implode('; ', $parts) . '.', 4);
        } else {
            $addCheck('image', 'inline_images', 'pass', 'Hình ảnh & Bản quyền trong bài', $inlineImgAudit['total'] > 0 ? ('Tất cả ' . $inlineImgAudit['total'] . ' ảnh trong nội dung đều có ALT và nguồn hợp lệ.') : 'Không có ảnh ngoài vi phạm bản quyền trong nội dung.', 4);
        }

        // --- 5. KIỂM TRA NỘI DUNG TRÙNG LẶP ---
        $dupAudit = self::check_duplicates($postId, $title, $effectiveSlug, $plainText);
        if ($dupAudit['status'] === 'fail') {
            $addCheck('duplicate', 'duplicate_content', 'fail', 'Kiểm tra trùng lặp bài viết', $dupAudit['message'], 7);
        } elseif ($dupAudit['status'] === 'warn') {
            $addCheck('duplicate', 'duplicate_content', 'warn', 'Kiểm tra trùng lặp bài viết', $dupAudit['message'], 7);
        } else {
            $addCheck('duplicate', 'duplicate_content', 'pass', 'Kiểm tra trùng lặp bài viết', $dupAudit['message'], 7);
        }

        // --- 6. DANH MỤC, THẺ & SCHEMA ---
        $hasSchema = in_array($schemaType, self::ALLOWED_SCHEMAS, true);
        if (! empty($catIds) && count($tagsList) >= 2 && $hasSchema) {
            $addCheck('meta', 'taxonomy_schema', 'pass', 'Danh mục, Thẻ & Schema JSON-LD', 'Đã chọn ' . count($catIds) . ' danh mục, ' . count($tagsList) . ' thẻ và Schema ' . $schemaType . ' + BreadcrumbList.', 5);
        } else {
            $m = [];
            if (empty($catIds)) {
                $m[] = 'chọn Danh mục';
            }
            if (count($tagsList) < 2) {
                $m[] = 'thêm ít nhất 2 Thẻ (Tags)';
            }
            if (! $hasSchema) {
                $m[] = 'chọn loại Schema';
            }
            $addCheck('meta', 'taxonomy_schema', empty($catIds) ? 'fail' : 'warn', 'Danh mục, Thẻ & Schema JSON-LD', 'Cần bổ sung: ' . implode(', ', $m) . '.', 5);
        }

        // Tính tổng điểm (thang 100)
        $maxScore = 0;
        $earned = 0.0;
        $failCount = 0;
        $warnCount = 0;
        $passCount = 0;
        foreach ($checks as $c) {
            $w = (int) $c['weight'];
            $maxScore += $w;
            if ($c['status'] === 'pass') {
                $earned += $w;
                $passCount++;
            } elseif ($c['status'] === 'warn') {
                $earned += $w * 0.5;
                $warnCount++;
            } else {
                $failCount++;
            }
        }
        $score = $maxScore > 0 ? (int) round(($earned / $maxScore) * 100) : 0;
        $grade = match (true) {
            $score >= 85 && $failCount === 0 => ['label' => 'Chuẩn SEO — Sẵn sàng xuất bản', 'color' => '#15803d'],
            $score >= 65 => ['label' => 'Khá tốt — Nên tối ưu thêm cảnh báo', 'color' => '#d97706'],
            default => ['label' => 'Cần hoàn thiện trước khi đăng', 'color' => '#b91c1c'],
        };

        $schemaPreview = self::build_schema_graph($postId, [
            'title' => $title,
            'slug' => $effectiveSlug,
            'seo_title' => $seoTitle,
            'seo_desc' => $seoDesc,
            'content' => $content,
            'focus_keyword' => $focusKw,
            'secondary_keywords' => $secKwRaw,
            'cover_alt' => $coverAlt,
            'thumbnail_id' => $thumbId,
            'source_url' => $sourceUrl,
            'schema_type' => $schemaType,
        ]);

        return [
            'score' => $score,
            'grade' => $grade,
            'counts' => ['pass' => $passCount, 'warn' => $warnCount, 'fail' => $failCount],
            'stats' => [
                'word_count' => $wordCount,
                'seo_title_len' => $seoTitleLen,
                'seo_desc_len' => $seoDescLen,
                'h1_count' => $h1Count,
                'h2_count' => $h2Count,
                'h3_count' => $h3Count,
                'internal_links' => $linkAudit['internal_count'],
                'external_links' => $linkAudit['external_count'],
                'effective_slug' => $effectiveSlug,
            ],
            'checks' => $checks,
            'duplicates' => $dupAudit['matches'],
            'spelling_issues' => $spellIssues,
            'image' => $imgDiag,
            'schema_json' => wp_json_encode($schemaPreview, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];
    }

    /**
     * Kiểm tra lỗi chính tả tiếng Việt phổ biến, lặp từ, dấu câu & dấu giữ chỗ chưa điền.
     *
     * @return list<string>
     */
    private static function check_vietnamese_spelling(string $html, string $plainText): array
    {
        $issues = [];
        if ($plainText === '') {
            return $issues;
        }

        // 1. Dấu giữ chỗ chưa điền (bắt buộc xử lý trước khi đăng)
        if (preg_match('/\[(?:Admin|điền|cập nhật|TODO|TBD)[^\]]*\]/iu', $plainText, $pm)) {
            $issues[] = 'Còn dấu giữ chỗ chưa điền: ' . mb_substr($pm[0], 0, 50);
        }
        if (preg_match('/lorem\s+ipsum/i', $plainText)) {
            $issues[] = 'Phát hiện văn bản mẫu giữ chỗ "Lorem ipsum"';
        }

        // 2. Lỗi lặp từ tiếng Việt liên tiếp
        if (preg_match_all('/\b(của|và|các|những|là|trong|cho|với|được|khi|tại|người|chơi|bài|game|một|để|trên)\s+\1\b/iu', $plainText, $rm)) {
            $dupWords = array_unique(array_map('mb_strtolower', $rm[0]));
            $issues[] = 'Lỗi gõ lặp từ liên tiếp: "' . implode('", "', array_slice($dupWords, 0, 3)) . '"';
        }

        // 3. Lỗi gõ sai thuật ngữ game Delta Force thường gặp
        $typoMap = [
            '/\bdelat\s+force\b/i' => 'Delat Force → Delta Force',
            '/\bdeta\s+force\b/i' => 'Deta Force → Delta Force',
            '/\bsfae\s*box\b/i' => 'Sfae Box → Safe Box',
            '/\bopereations?\b/i' => 'Opereation → Operations',
            '/\boperater\b/i' => 'Operater → Operator',
            '/\bwarfra\b/i' => 'Warfra → Warfare',
        ];
        foreach ($typoMap as $pat => $hint) {
            if (preg_match($pat, $plainText)) {
                $issues[] = 'Sai chính tả thuật ngữ: ' . $hint;
            }
        }

        // 4. Lỗi khoảng trắng thừa trước dấu câu trong văn bản HTML thuần
        $rawNoTags = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('/\s+[,;.!?]/u', $rawNoTags)) {
            $issues[] = 'Có khoảng trắng thừa đứng trước dấu câu (, . ; ! ?)';
        }
        if (preg_match('/ {3,}/', $rawNoTags)) {
            $issues[] = 'Có nhiều khoảng trắng liên tiếp thừa trong đoạn văn';
        }

        return $issues;
    }

    /**
     * Kiểm tra liên kết nội bộ, liên kết ngoài và phát hiện liên kết hỏng/HTTP không an toàn.
     *
     * @return array{internal_count: int, external_count: int, bad_links: list<string>}
     */
    private static function audit_links(string $html, string $sourceUrl): array
    {
        $siteHost = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $siteHostClean = preg_replace('/^www\./', '', $siteHost) ?: $siteHost;
        $internal = 0;
        $external = 0;
        $bad = [];

        if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*["\']([^"\']*)["\']/i', $html, $matches)) {
            foreach ($matches[1] as $href) {
                $h = trim($href);
                if ($h === '' || $h === '#') {
                    $bad[] = 'href="' . $h . '" (liên kết rỗng)';
                    continue;
                }
                if (str_starts_with($h, '#') || str_starts_with($h, 'mailto:') || str_starts_with($h, 'tel:')) {
                    continue;
                }
                if (str_starts_with($h, '/')) {
                    $internal++;
                    continue;
                }
                if (preg_match('#^http://#i', $h)) {
                    $bad[] = mb_substr($h, 0, 50) . ' (dùng HTTP chưa bảo mật)';
                    continue;
                }
                if (preg_match('#^https://#i', $h)) {
                    $host = strtolower((string) wp_parse_url($h, PHP_URL_HOST));
                    $hostClean = preg_replace('/^www\./', '', $host) ?: $host;
                    if (in_array($hostClean, ['localhost', '127.0.0.1', 'deltaforce-hub.local'], true)) {
                        $bad[] = mb_substr($h, 0, 50) . ' (liên kết nội bộ localhost)';
                    } elseif ($hostClean === $siteHostClean || str_ends_with($hostClean, '.' . $siteHostClean)) {
                        $internal++;
                    } else {
                        $external++;
                    }
                } else {
                    $bad[] = mb_substr($h, 0, 50) . ' (định dạng URL không hợp lệ)';
                }
            }
        }

        if ($sourceUrl !== '' && ! preg_match('#^https://#i', $sourceUrl)) {
            $bad[] = 'URL nguồn tham khảo phải bắt đầu bằng https://';
        }

        return [
            'internal_count' => $internal,
            'external_count' => $external,
            'bad_links' => array_values(array_unique($bad)),
        ];
    }

    /**
     * Kiểm tra thẻ <img> bên trong nội dung: thuộc tính ALT và tên miền ảnh hợp lệ bản quyền.
     *
     * @return array{total: int, missing_alt: int, unverified_external: int}
     */
    private static function audit_inline_images(string $html): array
    {
        $total = 0;
        $missingAlt = 0;
        $unverified = 0;
        $siteHost = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));

        if (preg_match_all('/<img\b[^>]*>/i', $html, $imgs)) {
            foreach ($imgs[0] as $tag) {
                $total++;
                if (! preg_match('/\balt\s*=\s*["\']([^"\']+)["\']/i', $tag, $am) || trim($am[1]) === '') {
                    $missingAlt++;
                }
                if (preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $sm)) {
                    $src = trim($sm[1]);
                    if (preg_match('#^https?://#i', $src)) {
                        $host = strtolower((string) wp_parse_url($src, PHP_URL_HOST));
                        $isOwn = ($siteHost !== '' && ($host === $siteHost || str_ends_with($host, '.' . $siteHost)));
                        $isOfficial = class_exists('DFH_News_AI_Editor') && DFH_News_AI_Editor::is_allowed_press_image_url($src);
                        if (! $isOwn && ! $isOfficial) {
                            $unverified++;
                        }
                    }
                }
            }
        }

        return ['total' => $total, 'missing_alt' => $missingAlt, 'unverified_external' => $unverified];
    }

    /**
     * Kiểm tra trùng lặp tiêu đề, slug và độ tương đồng nội dung (4-gram Jaccard) với toàn bộ bản tin hiện có.
     *
     * @return array{status: string, message: string, matches: list<array{id: int, title: string, title_sim: int, content_sim: int, same_slug: bool}>}
     */
    private static function check_duplicates(int $excludePostId, string $title, string $slug, string $plainText): array
    {
        $existing = get_posts([
            'post_type' => DFH_News::CPT,
            'post_status' => ['publish', 'draft', 'future', 'private'],
            'posts_per_page' => -1,
            'post__not_in' => $excludePostId > 0 ? [$excludePostId] : [],
            'orderby' => 'date',
            'order' => 'DESC',
        ]);

        if (empty($existing)) {
            return ['status' => 'pass', 'message' => 'Chưa phát hiện trùng lặp với các bài viết hiện có.', 'matches' => []];
        }

        $titleNorm = mb_strtolower(trim($title), 'UTF-8');
        $shinglesNew = self::build_word_shingles($plainText, 4);
        $matches = [];
        $highestSeverity = 'pass';

        foreach ($existing as $p) {
            if (! $p instanceof WP_Post) {
                continue;
            }
            $otherTitle = trim((string) $p->post_title);
            $otherTitleNorm = mb_strtolower($otherTitle, 'UTF-8');
            $titleSim = 0.0;
            if ($titleNorm !== '' && $otherTitleNorm !== '') {
                similar_text($titleNorm, $otherTitleNorm, $titleSim);
            }
            $sameSlug = ($slug !== '' && (string) $p->post_name === $slug);

            $otherPlain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags((string) $p->post_content), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $contentSim = 0.0;
            if (! empty($shinglesNew) && $otherPlain !== '') {
                $shinglesOther = self::build_word_shingles($otherPlain, 4);
                if (! empty($shinglesOther)) {
                    $inter = count(array_intersect_key($shinglesNew, $shinglesOther));
                    $union = count($shinglesNew) + count($shinglesOther) - $inter;
                    $contentSim = $union > 0 ? ($inter / $union) * 100.0 : 0.0;
                }
            }

            if ($sameSlug || $titleSim >= 72.0 || $contentSim >= 25.0) {
                $matches[] = [
                    'id' => (int) $p->ID,
                    'title' => $otherTitle,
                    'title_sim' => (int) round($titleSim),
                    'content_sim' => (int) round($contentSim),
                    'same_slug' => $sameSlug,
                ];
                if ($sameSlug || $titleSim >= 85.0 || $contentSim >= 40.0) {
                    $highestSeverity = 'fail';
                } elseif ($highestSeverity !== 'fail') {
                    $highestSeverity = 'warn';
                }
            }
        }

        if (empty($matches)) {
            return ['status' => 'pass', 'message' => 'Nội dung & tiêu đề duy nhất (đã đối chiếu ' . count($existing) . ' bản tin hiện có).', 'matches' => []];
        }

        $top = $matches[0];
        $reason = $top['same_slug']
            ? 'Trùng đường dẫn URL (Slug)'
            : ('Tương đồng tiêu đề ' . $top['title_sim'] . '%, nội dung ' . $top['content_sim'] . '%');

        return [
            'status' => $highestSeverity,
            'message' => $reason . ' với bài #' . $top['id'] . ' ("' . mb_substr($top['title'], 0, 55) . '"). Hãy viết lại khác biệt trước khi đăng.',
            'matches' => array_slice($matches, 0, 3),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private static function build_word_shingles(string $plainText, int $n = 4): array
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
            $key = $words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2] . ' ' . $words[$i + 3];
            $set[$key] = true;
        }

        return $set;
    }

    // =========================================================================
    // AJAX ENDPOINTS CHO TRÌNH TẠO & KIỂM TRA BÀI VIẾT CHUẨN SEO (ADMIN ONLY)
    // =========================================================================

    private static function verify_admin_ajax(): void
    {
        if (! current_user_can('manage_options') && ! current_user_can('dfh_manage_hub')) {
            wp_send_json_error(['message' => 'Bạn không có quyền thực hiện thao tác này (403).'], 403);
        }
        check_ajax_referer('dfh_news_seo_tools', '_nonce');
    }

    public static function ajax_seo_audit(): void
    {
        self::verify_admin_ajax();
        $res = self::analyze_article([
            'post_id' => (int) ($_POST['post_id'] ?? 0),
            'title' => sanitize_text_field(wp_unslash((string) ($_POST['post_title'] ?? ''))),
            'slug' => sanitize_title(wp_unslash((string) ($_POST['post_name'] ?? ''))),
            'excerpt' => sanitize_textarea_field(wp_unslash((string) ($_POST['post_excerpt'] ?? ''))),
            'content' => wp_kses_post(wp_unslash((string) ($_POST['post_content'] ?? ''))),
            'seo_title' => sanitize_text_field(wp_unslash((string) ($_POST['seo_title'] ?? ''))),
            'seo_desc' => sanitize_textarea_field(wp_unslash((string) ($_POST['seo_desc'] ?? ''))),
            'focus_keyword' => sanitize_text_field(wp_unslash((string) ($_POST['focus_keyword'] ?? ''))),
            'secondary_keywords' => sanitize_text_field(wp_unslash((string) ($_POST['secondary_keywords'] ?? ''))),
            'cover_alt' => sanitize_text_field(wp_unslash((string) ($_POST['cover_alt'] ?? ''))),
            'thumbnail_id' => (int) ($_POST['thumbnail_id'] ?? 0),
            'source_url' => esc_url_raw(wp_unslash((string) ($_POST['source_url'] ?? ''))),
            'schema_type' => sanitize_text_field(wp_unslash((string) ($_POST['schema_type'] ?? 'NewsArticle'))),
            'cat_ids' => array_map('intval', (array) ($_POST['news_cats'] ?? [])),
            'tags' => sanitize_text_field(wp_unslash((string) ($_POST['news_tags'] ?? ''))),
        ]);
        wp_send_json_success($res);
    }

    public static function ajax_optimize_webp(): void
    {
        self::verify_admin_ajax();
        $attId = (int) ($_POST['attachment_id'] ?? 0);
        $altText = sanitize_text_field(wp_unslash((string) ($_POST['cover_alt'] ?? '')));
        $postId = (int) ($_POST['post_id'] ?? 0);
        $res = self::optimize_attachment_to_webp($attId, $altText, $postId);
        if ($res['ok']) {
            wp_send_json_success($res);
        }
        wp_send_json_error($res);
    }

    public static function ajax_make_slug(): void
    {
        self::verify_admin_ajax();
        $text = sanitize_text_field(wp_unslash((string) ($_POST['text'] ?? '')));
        wp_send_json_success(['slug' => self::vietnamese_slug($text, 10)]);
    }
}
