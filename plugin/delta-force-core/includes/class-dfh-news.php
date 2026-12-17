<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Hệ thống Bản tin Delta Force chuyên biệt (Custom Post Type + Taxonomy + Media Library + SEO + Quản trị Admin).
 *
 * - CPT: dfh_news (rewrite slug: ban-tin, has_archive: false -> /ban-tin/ là trang cổng bản tin, /ban-tin/{slug}/ là trang chi tiết).
 * - Taxonomy: dfh_news_cat (Danh mục bản tin), dfh_news_tag (Thẻ bài viết).
 * - Quản trị tập trung tại: WP Admin -> Delta Force Hub -> Quản lý bản tin (admin.php?page=dfh-news).
 * - 20 bản tin mẫu tạo sẵn ở trạng thái Bản nháp (draft) để Admin kiểm duyệt & xuất bản, chống trùng 100% khi cập nhật plugin.
 */
final class DFH_News
{
    public const CPT = 'dfh_news';
    public const TAX_CAT = 'dfh_news_cat';
    public const TAX_TAG = 'dfh_news_tag';
    public const SEED_VERSION = '1.8.0';

    public static function init(): void
    {
        add_action('init', [self::class, 'register_post_type_and_taxonomies'], 5);
        add_action('init', [self::class, 'maybe_seed_and_sync_menu'], 25);
        add_action('add_meta_boxes', [self::class, 'register_editor_meta_box']);
        add_action('save_post_' . self::CPT, [self::class, 'save_editor_meta_box'], 10, 2);
        add_action('admin_init', [self::class, 'handle_admin_actions']);
        add_action('wp_head', [self::class, 'render_seo_head_tags'], 4);
        add_filter('document_title_parts', [self::class, 'filter_document_title'], 20);
        add_filter('the_content', [self::class, 'fallback_single_content'], 20);
        // Tương thích Rank Math SEO XML Sitemap & WordPress Core XML Sitemap
        add_filter('rank_math/sitemap/exclude_post_type', [self::class, 'include_in_rank_math_sitemap'], 20, 2);
        add_filter('rank_math/sitemap/exclude_taxonomy', [self::class, 'include_tax_in_rank_math_sitemap'], 20, 2);
        add_filter('rank_math/sitemap/entry', [self::class, 'exclude_internal_pages_from_sitemap'], 20, 3);
        add_filter('rank_math/frontend/robots', [self::class, 'noindex_internal_pages_rank_math'], 20);
        add_filter('wp_robots', [self::class, 'noindex_internal_pages_wp'], 20);
        add_shortcode('dfh_news', [self::class, 'render_news_portal']);
    }

    /**
     * Danh sách slug trang nội bộ / tài khoản / WooCommerce cũ cần loại khỏi Sitemap công khai và đánh dấu noindex.
     *
     * @return list<string>
     */
    public static function internal_noindex_slugs(): array
    {
        return [
            'escort-dashboard',
            'customer-dashboard',
            'admin-dashboard',
            'thanh-toan',
            'dang-nhap',
            'dang-ky',
            'trang-mau',
            'shop',
            'cart',
            'checkout',
            'my-account',
        ];
    }

    /**
     * Loại các trang nội bộ / mẫu cũ khỏi Rank Math page-sitemap.xml.
     *
     * @param  array<string, mixed>|false  $url
     * @param  mixed  $object
     * @return array<string, mixed>|false
     */
    public static function exclude_internal_pages_from_sitemap($url, string $type, $object)
    {
        if ($type === 'post' && $object instanceof WP_Post && $object->post_type === 'page') {
            if (in_array((string) $object->post_name, self::internal_noindex_slugs(), true)) {
                return false;
            }
        }

        return $url;
    }

    /**
     * @param  array<string, string>  $robots
     * @return array<string, string>
     */
    public static function noindex_internal_pages_rank_math(array $robots): array
    {
        if (is_page(self::internal_noindex_slugs())) {
            $robots['index'] = 'noindex';
            $robots['follow'] = 'nofollow';
        }

        return $robots;
    }

    /**
     * @param  array<string, bool>  $robots
     * @return array<string, bool>
     */
    public static function noindex_internal_pages_wp(array $robots): array
    {
        if (is_page(self::internal_noindex_slugs())) {
            $robots['noindex'] = true;
            $robots['nofollow'] = true;
        }

        return $robots;
    }

    public static function is_rank_math_active(): bool
    {
        return defined('RANK_MATH_VERSION') || class_exists('RankMath');
    }

    /**
     * Đồng bộ thông tin SEO sang trường meta chuẩn của Rank Math SEO (tương thích 100% Rank Math).
     */
    public static function sync_rank_math_meta(int $post_id, string $seoTitle, string $seoDesc, string $seoKeywords): void
    {
        if ($post_id <= 0) {
            return;
        }
        if ($seoTitle !== '') {
            update_post_meta($post_id, 'rank_math_title', $seoTitle);
        }
        if ($seoDesc !== '') {
            update_post_meta($post_id, 'rank_math_description', mb_substr($seoDesc, 0, 160));
        }
        if ($seoKeywords !== '') {
            $parts = array_values(array_filter(array_map('trim', explode(',', $seoKeywords))));
            if (! empty($parts)) {
                update_post_meta($post_id, 'rank_math_focus_keyword', implode(', ', array_slice($parts, 0, 5)));
            }
        }
    }

    /**
     * Đảm bảo CPT `dfh_news` luôn được đưa vào XML Sitemap của Rank Math SEO.
     */
    public static function include_in_rank_math_sitemap(bool $exclude, string $postType): bool
    {
        if ($postType === self::CPT) {
            return false;
        }

        return $exclude;
    }

    public static function include_tax_in_rank_math_sitemap(bool $exclude, string $taxonomy): bool
    {
        if ($taxonomy === self::TAX_CAT) {
            return false;
        }

        return $exclude;
    }

    public static function register_post_type_and_taxonomies(): void
    {
        register_post_type(self::CPT, [
            'labels' => [
                'name' => 'Bản tin Delta Force',
                'singular_name' => 'Bản tin',
                'add_new' => 'Thêm bản tin',
                'add_new_item' => 'Thêm bản tin mới',
                'edit_item' => 'Chỉnh sửa bản tin',
                'new_item' => 'Bản tin mới',
                'view_item' => 'Xem bản tin',
                'search_items' => 'Tìm kiếm bản tin',
                'not_found' => 'Chưa có bản tin nào',
                'not_found_in_trash' => 'Không có bản tin trong thùng rác',
            ],
            'public' => true,
            'publicly_queryable' => true,
            'show_ui' => true,
            'show_in_menu' => false,
            'show_in_rest' => true,
            'has_archive' => false,
            'hierarchical' => false,
            'rewrite' => [
                'slug' => 'ban-tin',
                'with_front' => false,
            ],
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'author', 'revisions'],
            'capability_type' => 'post',
            'map_meta_cap' => true,
        ]);

        register_taxonomy(self::TAX_CAT, [self::CPT], [
            'labels' => [
                'name' => 'Danh mục bản tin',
                'singular_name' => 'Danh mục',
                'search_items' => 'Tìm danh mục',
                'all_items' => 'Tất cả danh mục',
                'edit_item' => 'Sửa danh mục',
                'update_item' => 'Cập nhật danh mục',
                'add_new_item' => 'Thêm danh mục mới',
                'new_item_name' => 'Tên danh mục mới',
            ],
            'hierarchical' => true,
            'public' => true,
            'show_ui' => true,
            'show_admin_column' => true,
            'show_in_rest' => true,
            'rewrite' => ['slug' => 'chuyen-muc-ban-tin', 'with_front' => false],
        ]);

        register_taxonomy(self::TAX_TAG, [self::CPT], [
            'labels' => [
                'name' => 'Thẻ bản tin',
                'singular_name' => 'Thẻ',
                'search_items' => 'Tìm thẻ',
                'all_items' => 'Tất cả thẻ',
                'edit_item' => 'Sửa thẻ',
                'add_new_item' => 'Thêm thẻ mới',
            ],
            'hierarchical' => false,
            'public' => true,
            'show_ui' => true,
            'show_admin_column' => true,
            'show_in_rest' => true,
            'rewrite' => ['slug' => 'the-ban-tin', 'with_front' => false],
        ]);
    }

    /**
     * Đảm bảo trang /ban-tin/, thanh menu chính (có Bản tin) và danh mục chuẩn được khởi tạo đúng 1 lần (KHÔNG tạo bản tin mẫu).
     */
    public static function maybe_seed_and_sync_menu(): void
    {
        $doneVer = (string) get_option('dfh_news_seed_version', '');
        if ($doneVer === self::SEED_VERSION) {
            return;
        }
        self::ensure_news_page_and_menu();
        if (class_exists('DFH_News_Seed')) {
            DFH_News_Seed::ensure_categories();
        }
        update_option('dfh_news_seed_version', self::SEED_VERSION);
        flush_rewrite_rules(false);
    }

    /**
     * Tạo trang /ban-tin/ nếu chưa có và đồng bộ thanh menu chính:
     * TRANG CHỦ | KÉO LÃO BẢN | SAFE BOX 3×3 | MUA ĐỒ | NẠP GAME | HỘ TỐNG | BẢN TIN
     */
    public static function ensure_news_page_and_menu(): int
    {
        $pageIds = get_option('dfh_page_ids', []);
        if (! is_array($pageIds)) {
            $pageIds = [];
        }

        $newsPageId = ! empty($pageIds['ban-tin']) && get_post_status((int) $pageIds['ban-tin']) === 'publish'
            ? (int) $pageIds['ban-tin']
            : 0;

        if ($newsPageId === 0) {
            $existing = get_page_by_path('ban-tin');
            if ($existing && $existing->post_status === 'publish') {
                $newsPageId = (int) $existing->ID;
            }
        }

        if ($newsPageId === 0) {
            $inserted = wp_insert_post([
                'post_title' => 'Bản Tin Delta Force',
                'post_name' => 'ban-tin',
                'post_content' => '[dfh_news]',
                'post_status' => 'publish',
                'post_type' => 'page',
            ]);
            if (! is_wp_error($inserted)) {
                $newsPageId = (int) $inserted;
            }
        }

        if ($newsPageId > 0) {
            $pageIds['ban-tin'] = $newsPageId;
            update_option('dfh_page_ids', $pageIds);
        }

        // Đồng bộ thanh menu chính dfh_primary không trùng lặp
        $locations = get_theme_mod('nav_menu_locations', []);
        $menuId = is_array($locations) && ! empty($locations['dfh_primary']) ? (int) $locations['dfh_primary'] : 0;
        if ($menuId === 0) {
            $menuObj = wp_get_nav_menu_object('Delta Force Header Menu');
            if ($menuObj) {
                $menuId = (int) $menuObj->term_id;
            }
        }

        if ($menuId > 0 && $newsPageId > 0) {
            $items = wp_get_nav_menu_items($menuId);
            $hasNews = false;
            $supportItemIds = [];
            foreach ((array) $items as $it) {
                $objId = (int) ($it->object_id ?? 0);
                if ($objId === $newsPageId || str_contains((string) ($it->url ?? ''), '/ban-tin')) {
                    $hasNews = true;
                }
                if (! empty($pageIds['ho-tro']) && $objId === (int) $pageIds['ho-tro']) {
                    $supportItemIds[] = (int) $it->ID;
                }
            }
            // Thay mục Hỗ trợ thừa trên thanh menu chính (nếu còn từ bản cũ) để đúng 7 mục chuẩn:
            // TRANG CHỦ | KÉO LÃO BẢN | SAFE BOX 3×3 | MUA ĐỒ | NẠP GAME | HỘ TỐNG | BẢN TIN
            if (! $hasNews) {
                foreach ($supportItemIds as $sid) {
                    wp_delete_post($sid, true);
                }
                wp_update_nav_menu_item($menuId, 0, [
                    'menu-item-title' => 'Bản tin',
                    'menu-item-object-id' => $newsPageId,
                    'menu-item-object' => 'page',
                    'menu-item-type' => 'post_type',
                    'menu-item-status' => 'publish',
                ]);
            }
        }

        return $newsPageId;
    }

    public static function news_portal_url(array $args = []): string
    {
        $base = DFH_Roles_Auth::page_url('ban-tin');

        return empty($args) ? $base : add_query_arg($args, $base);
    }

    /**
     * Ảnh đại diện của bản tin: ưu tiên WP Media Library Featured Image (_thumbnail_id), dự phòng bằng ảnh Tactical tích hợp sẵn.
     */
    public static function get_cover_url(int $post_id, string $size = 'large'): string
    {
        if (class_exists('DFT_Image_Manager')) {
            $slotResolved = DFT_Image_Manager::resolve_url('', 'post_thumb:' . $post_id);
            if ($slotResolved !== '') {
                return $slotResolved;
            }
        }
        if (has_post_thumbnail($post_id)) {
            $url = get_the_post_thumbnail_url($post_id, $size);
            if (is_string($url) && $url !== '') {
                return class_exists('DFT_Image_Manager') ? DFT_Image_Manager::resolve_url($url, 'post_thumb:' . $post_id) : $url;
            }
        }
        $asset = trim((string) get_post_meta($post_id, '_dfh_news_cover_asset', true));
        if ($asset !== '') {
            if (class_exists('DFT_Image_Manager')) {
                return DFT_Image_Manager::resolve_url($asset, 'post_thumb:' . $post_id);
            }
            if (str_starts_with($asset, 'http://') || str_starts_with($asset, 'https://')) {
                return $asset;
            }

            return trailingslashit(get_template_directory_uri()) . 'assets/' . ltrim($asset, '/');
        }

        if (class_exists('DFT_Image_Manager')) {
            return DFT_Image_Manager::resolve_url('images/news/cover-overview.svg', 'post_thumb:' . $post_id);
        }

        return trailingslashit(get_template_directory_uri()) . 'assets/images/news/cover-overview.svg';
    }

    public static function get_views(int $post_id): int
    {
        return max(0, (int) get_post_meta($post_id, '_dfh_news_views', true));
    }

    public static function track_view(int $post_id): int
    {
        if ($post_id <= 0 || get_post_status($post_id) !== 'publish') {
            return self::get_views($post_id);
        }
        $cookieKey = 'dfh_nv_' . $post_id;
        $views = self::get_views($post_id);
        if (empty($_COOKIE[$cookieKey])) {
            $views++;
            update_post_meta($post_id, '_dfh_news_views', $views);
            if (! headers_sent()) {
                setcookie($cookieKey, '1', time() + 1800, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true);
            }
        }

        return $views;
    }

    public static function estimate_read_minutes(string $content): int
    {
        $words = str_word_count(wp_strip_all_tags($content));

        return max(2, (int) ceil($words / 200));
    }

    /**
     * Danh sách dịch vụ liên quan chuẩn hóa để gắn CTA vào từng bài viết.
     *
     * @return array<string, array{label: string, desc: string, page_slug: string, cta: string}>
     */
    public static function service_catalog_map(): array
    {
        return [
            'keo-lao-ban' => [
                'label' => 'Dịch vụ Kéo Lão Bản (1vs1 / 2vs1 / 3 Tam Thái Tử)',
                'desc' => 'Đội ngũ Hộ tống TIER-S/A/B đi cùng bảo vệ, dọn bãi và trích xuất an toàn tại mọi bản đồ Operations.',
                'page_slug' => 'keo-lao-ban',
                'cta' => 'Xem Gói Kéo Lão Bản',
            ],
            'safe-box-3x3' => [
                'label' => 'Dịch vụ Hỗ trợ Safe Box 3×3',
                'desc' => 'Hỗ trợ hoàn thành từng chương hoặc trọn gói chuỗi nhiệm vụ mở khóa Safe Box 3×3 minh bạch từng đầu việc.',
                'page_slug' => 'safe-box',
                'cta' => 'Xem Gói Safe Box 3×3',
            ],
            'mua-do' => [
                'label' => 'Cửa hàng Mua Đồ & Vật Phẩm Hiếm',
                'desc' => 'Chọn mua nhanh các vật phẩm giá trị cao, kiểm tra tồn kho thực tế và bàn giao minh bạch theo đơn.',
                'page_slug' => 'mua-do',
                'cta' => 'Vào Trang Mua Đồ',
            ],
            'nap-game' => [
                'label' => 'Dịch vụ Nạp Game Delta Force',
                'desc' => 'Hỗ trợ nạp nhanh qua UID công khai, tuyệt đối không thu thập mật khẩu tài khoản game hay mã OTP.',
                'page_slug' => 'nap-game',
                'cta' => 'Xem Gói Nạp Game',
            ],
            'dat-lich' => [
                'label' => 'Đặt Lịch Hộ Tống Theo Khung Giờ',
                'desc' => 'Chọn lịch trống theo thời gian thực (giữ lịch 5 phút chống trùng lịch), chọn riêng Hộ tống hoặc tự động phân công.',
                'page_slug' => 'dat-lich',
                'cta' => 'Đặt Lịch Ngay',
            ],
            'ho-tong' => [
                'label' => 'Đội Ngũ Hộ Tống TIER-S / A / B',
                'desc' => 'Xem hồ sơ, chỉ số K/D, tỷ lệ thắng và lịch làm việc thực tế của các Đặc nhiệm Hộ tống Delta Force.',
                'page_slug' => 'ho-tong',
                'cta' => 'Xem Đội Ngũ Hộ Tống',
            ],
        ];
    }

    /**
     * Tự động tạo Mục lục (Table of Contents) từ các thẻ <h2> / <h3> và gắn ID neo cho nội dung.
     *
     * @return array{toc: array<int, array{id: string, title: string, level: int}>, html: string}
     */
    public static function build_toc_and_content(string $html): array
    {
        $toc = [];
        $counter = 0;
        $processed = (string) preg_replace_callback(
            '/<h([23])([^>]*)>(.*?)<\/h\1>/is',
            static function (array $m) use (&$toc, &$counter): string {
                $level = (int) $m[1];
                $attrs = (string) $m[2];
                $inner = (string) $m[3];
                $plain = trim(wp_strip_all_tags($inner));
                if ($plain === '') {
                    return $m[0];
                }
                $counter++;
                $id = 'muc-' . $counter . '-' . sanitize_title(mb_substr($plain, 0, 48));
                $toc[] = [
                    'id' => $id,
                    'title' => $plain,
                    'level' => $level,
                ];
                if (preg_match('/\bid\s*=/i', $attrs)) {
                    $attrs = (string) preg_replace('/\bid\s*=\s*["\'][^"\']*["\']/i', ' id="' . esc_attr($id) . '"', $attrs);
                } else {
                    $attrs .= ' id="' . esc_attr($id) . '"';
                }

                return '<h' . $level . $attrs . '>' . $inner . '</h' . $level . '>';
            },
            $html
        );

        return ['toc' => $toc, 'html' => $processed];
    }

    /**
     * Thẻ SEO <meta description>, Open Graph, Canonical & JSON-LD NewsArticle Schema (tương thích Rank Math SEO & Google Search Console).
     * Khi Rank Math SEO đang hoạt động, tự động tránh xuất trùng thẻ meta description / OG để Rank Math quản lý thống nhất.
     */
    public static function render_seo_head_tags(): void
    {
        $rankMathOn = self::is_rank_math_active();

        if (is_singular(self::CPT)) {
            $pid = get_queried_object_id();
            $post = get_post($pid);
            $seoTitle = trim((string) get_post_meta($pid, '_dfh_news_seo_title', true)) ?: get_the_title($pid);
            $seoDesc = trim((string) get_post_meta($pid, '_dfh_news_seo_desc', true)) ?: wp_strip_all_tags((string) get_the_excerpt($pid));
            $seoKw = trim((string) get_post_meta($pid, '_dfh_news_seo_keywords', true));
            $cover = self::get_cover_url($pid, 'large');
            $url = (string) get_permalink($pid);
            $sourceUrl = trim((string) get_post_meta($pid, '_dfh_news_source_url', true));

            if (! $rankMathOn) {
                echo '<meta name="description" content="' . esc_attr(mb_substr($seoDesc, 0, 160)) . '">' . "\n";
                if ($seoKw !== '') {
                    echo '<meta name="keywords" content="' . esc_attr($seoKw) . '">' . "\n";
                }
                echo '<link rel="canonical" href="' . esc_url($url) . '">' . "\n";
                echo '<meta property="og:type" content="article">' . "\n";
                echo '<meta property="og:title" content="' . esc_attr($seoTitle) . '">' . "\n";
                echo '<meta property="og:description" content="' . esc_attr(mb_substr($seoDesc, 0, 160)) . '">' . "\n";
                echo '<meta property="og:image" content="' . esc_url($cover) . '">' . "\n";
                echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
                echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
            }

            // Dữ liệu có cấu trúc Schema JSON-LD chuẩn Google (NewsArticle / Article / HowTo + BreadcrumbList)
            if ($post instanceof WP_Post && class_exists('DFH_News_SEO')) {
                $graph = DFH_News_SEO::build_schema_graph($pid);
                if (! $rankMathOn) {
                    echo '<script type="application/ld+json">' . wp_json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
                } else {
                    // Khi Rank Math đang bật, bổ sung riêng khối HowTo nếu bài thuộc loại hướng dẫn (tránh trùng Article/Breadcrumb của Rank Math)
                    foreach ((array) ($graph['@graph'] ?? []) as $node) {
                        if (is_array($node) && (($node['@type'] ?? '') === 'HowTo')) {
                            $howtoOnly = array_merge(['@context' => 'https://schema.org'], $node);
                            echo '<script type="application/ld+json">' . wp_json_encode($howtoOnly, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
                        }
                    }
                }
            } elseif (! $rankMathOn && $post instanceof WP_Post) {
                $schema = [
                    '@context' => 'https://schema.org',
                    '@type' => 'NewsArticle',
                    'headline' => mb_substr($seoTitle, 0, 110),
                    'description' => mb_substr($seoDesc, 0, 160),
                    'image' => [$cover],
                    'datePublished' => get_the_date('c', $pid),
                    'dateModified' => get_the_modified_date('c', $pid),
                    'inLanguage' => 'vi-VN',
                    'author' => [
                        '@type' => 'Person',
                        'name' => get_the_author_meta('display_name', (int) $post->post_author) ?: 'Ban biên tập Delta Force TAC-COM',
                    ],
                    'publisher' => [
                        '@type' => 'Organization',
                        'name' => get_bloginfo('name') ?: 'Delta Force TAC-COM',
                    ],
                    'mainEntityOfPage' => [
                        '@type' => 'WebPage',
                        '@id' => $url,
                    ],
                ];
                if ($sourceUrl !== '') {
                    $schema['isBasedOn'] = $sourceUrl;
                }
                echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
            }
        } elseif (! $rankMathOn && (is_front_page() || is_page())) {
            $pageTitle = wp_get_document_title();
            $pageDesc = is_page('ban-tin')
                ? 'Bản tin Delta Force TAC-COM — Tin tức cập nhật phiên bản, bản vá, sự kiện trong game, hướng dẫn Operations, Warfare, Safe Box 3x3, bản đồ và Operator chính xác nhất.'
                : 'Dịch vụ Delta Force TAC-COM: Kéo Lão Bản, Safe Box 3×3, Mua Đồ, Nạp Game và Hỗ trợ 24/7.';
            $pageUrl = (string) get_permalink() ?: home_url('/');
            echo '<meta name="description" content="' . esc_attr($pageDesc) . '">' . "\n";
            echo '<link rel="canonical" href="' . esc_url($pageUrl) . '">' . "\n";
            echo '<meta property="og:type" content="website">' . "\n";
            echo '<meta property="og:title" content="' . esc_attr($pageTitle) . '">' . "\n";
            echo '<meta property="og:description" content="' . esc_attr($pageDesc) . '">' . "\n";
            echo '<meta property="og:url" content="' . esc_url($pageUrl) . '">' . "\n";
        }
    }

    /**
     * @param  array<string, string>  $parts
     * @return array<string, string>
     */
    public static function filter_document_title(array $parts): array
    {
        if (is_singular(self::CPT) && ! self::is_rank_math_active()) {
            $pid = get_queried_object_id();
            $seoTitle = trim((string) get_post_meta($pid, '_dfh_news_seo_title', true));
            if ($seoTitle !== '') {
                $parts['title'] = $seoTitle;
            }
        }

        return $parts;
    }

    /**
     * Fallback an toàn nếu website chạy một theme khác không có single-dfh_news.php.
     */
    public static function fallback_single_content(string $content): string
    {
        if (! is_singular(self::CPT) || ! in_the_loop() || ! is_main_query()) {
            return $content;
        }
        if (defined('DFH_RENDERED_SINGLE_NEWS')) {
            return $content;
        }

        return self::render_single_article(get_the_ID(), true);
    }

    // =========================================================================
    // SHORTCODE [dfh_news] — TRANG CỔNG BẢN TIN DELTA FORCE (/ban-tin/)
    // =========================================================================

    public static function render_news_portal(): string
    {
        $search = trim(sanitize_text_field(wp_unslash((string) ($_GET['q'] ?? ''))));
        $catSlug = sanitize_title((string) ($_GET['danh_muc'] ?? ''));
        $tagSlug = sanitize_title((string) ($_GET['the'] ?? ''));
        $sort = sanitize_key((string) ($_GET['sap_xep'] ?? 'latest'));
        $paged = max(1, (int) ($_GET['trang'] ?? 1));
        $perPage = 12;

        $categories = get_terms([
            'taxonomy' => self::TAX_CAT,
            'hide_empty' => false,
            'orderby' => 'term_id',
            'order' => 'ASC',
        ]);
        if (is_wp_error($categories)) {
            $categories = [];
        }

        // 1. Bản tin nổi bật (đã xuất bản & được ghim _dfh_news_featured = 1; dự phòng lấy 3 bài mới nhất nếu chưa ghim)
        $featuredPosts = [];
        if ($search === '' && $catSlug === '' && $tagSlug === '' && $paged === 1) {
            $fq = new WP_Query([
                'post_type' => self::CPT,
                'post_status' => 'publish',
                'posts_per_page' => 3,
                'meta_key' => '_dfh_news_featured',
                'meta_value' => '1',
                'orderby' => 'date',
                'order' => 'DESC',
                'no_found_rows' => true,
            ]);
            $featuredPosts = $fq->posts;
            if (empty($featuredPosts)) {
                $fq2 = new WP_Query([
                    'post_type' => self::CPT,
                    'post_status' => 'publish',
                    'posts_per_page' => 3,
                    'orderby' => 'date',
                    'order' => 'DESC',
                    'no_found_rows' => true,
                ]);
                $featuredPosts = $fq2->posts;
            }
        }

        // 2. Danh sách bản tin chính (có tìm kiếm, lọc danh mục, lọc thẻ, sắp xếp, phân trang)
        $queryArgs = [
            'post_type' => self::CPT,
            'post_status' => 'publish',
            'posts_per_page' => $perPage,
            'paged' => $paged,
        ];
        if ($search !== '') {
            $queryArgs['s'] = $search;
        }
        $taxQuery = [];
        if ($catSlug !== '') {
            $taxQuery[] = [
                'taxonomy' => self::TAX_CAT,
                'field' => 'slug',
                'terms' => $catSlug,
            ];
        }
        if ($tagSlug !== '') {
            $taxQuery[] = [
                'taxonomy' => self::TAX_TAG,
                'field' => 'slug',
                'terms' => $tagSlug,
            ];
        }
        if (! empty($taxQuery)) {
            $queryArgs['tax_query'] = $taxQuery;
        }
        if ($sort === 'popular') {
            $queryArgs['meta_key'] = '_dfh_news_views';
            $queryArgs['orderby'] = 'meta_value_num';
            $queryArgs['order'] = 'DESC';
        } else {
            $queryArgs['orderby'] = 'date';
            $queryArgs['order'] = 'DESC';
        }

        $mainQuery = new WP_Query($queryArgs);
        $totalPages = max(1, (int) $mainQuery->max_num_pages);

        // 3. Bản tin được xem nhiều nhất (Sidebar)
        $popularQuery = new WP_Query([
            'post_type' => self::CPT,
            'post_status' => 'publish',
            'posts_per_page' => 6,
            'meta_key' => '_dfh_news_views',
            'orderby' => 'meta_value_num',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        $popularPosts = $popularQuery->posts;
        if (empty($popularPosts)) {
            $popularPosts = $mainQuery->posts ? array_slice($mainQuery->posts, 0, 5) : [];
        }

        $draftCounts = wp_count_posts(self::CPT);
        $draftTotal = (int) ($draftCounts->draft ?? 0);
        $portalBase = self::news_portal_url();

        $newsKicker = trim((string) get_theme_mod('dfh_news_page_kicker', 'TRUNG TÂM THÔNG TIN CHIẾN THUẬT')) ?: 'TRUNG TÂM THÔNG TIN CHIẾN THUẬT';
        $newsTitle = trim((string) get_theme_mod('dfh_news_page_title', 'BẢN TIN DELTA FORCE')) ?: 'BẢN TIN DELTA FORCE';
        $newsSub = trim((string) get_theme_mod('dfh_news_page_subtitle', 'Cập nhật phiên bản, sự kiện trong game, hướng dẫn Operations & Warfare, Safe Box 3×3, phân loại vật phẩm, bản đồ và hệ thống Operator.')) ?: '';
        $newsBanner = class_exists('DFT_Image_Manager')
            ? DFT_Image_Manager::resolve_url('', 'css:dfh_news_page_banner')
            : trim((string) get_theme_mod('dfh_news_page_banner', ''));
        $showFeatured = (bool) get_theme_mod('dfh_news_show_featured', true);
        $showTopics = (bool) get_theme_mod('dfh_news_show_topics', true);

        ob_start();
        ?>
        <div class="dfh-news-portal max-w-7xl mx-auto px-4 lg:px-8 py-8 space-y-10">
            <!-- Header Bản Tin -->
            <section class="dfh-news-hero-bar" style="<?php echo $newsBanner !== '' ? 'background-image:linear-gradient(rgba(11,14,20,0.84),rgba(11,14,20,0.92)),url(' . esc_url($newsBanner) . ');background-size:cover;background-position:center;' : ''; ?>">
                <div class="dfh-news-hero-top">
                    <div>
                        <div class="dfh-news-kicker" data-dft-edit="dfh_news_page_kicker"><?php echo esc_html($newsKicker); ?></div>
                        <h1 class="dfh-news-page-title" data-dft-edit="dfh_news_page_title"><?php echo esc_html($newsTitle); ?></h1>
                        <p class="dfh-news-page-sub" data-dft-edit="dfh_news_page_subtitle"><?php echo esc_html($newsSub); ?></p>
                    </div>
                    <form method="get" action="<?php echo esc_url($portalBase); ?>" class="dfh-news-search-form">
                        <?php if ($catSlug !== '') : ?><input type="hidden" name="danh_muc" value="<?php echo esc_attr($catSlug); ?>"><?php endif; ?>
                        <input type="search" name="q" value="<?php echo esc_attr($search); ?>" placeholder="Tìm kiếm bản tin, bản đồ, Safe Box..." class="dfh-news-search-input">
                        <button type="submit" class="tactical-btn-primary px-4 py-2.5 text-xs uppercase cursor-pointer">Tìm kiếm</button>
                    </form>
                </div>

                <!-- Bộ lọc danh mục & Sắp xếp -->
                <div class="dfh-news-filter-row">
                    <div class="dfh-news-cat-pills">
                        <a href="<?php echo esc_url($portalBase); ?>" class="dfh-news-pill <?php echo $catSlug === '' && $tagSlug === '' ? 'is-active' : ''; ?>">Tất cả</a>
                        <?php foreach ($categories as $cat) : ?>
                            <a href="<?php echo esc_url(self::news_portal_url(['danh_muc' => $cat->slug])); ?>" class="dfh-news-pill <?php echo $catSlug === $cat->slug ? 'is-active' : ''; ?>">
                                <?php echo esc_html($cat->name); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <div class="dfh-news-sort-pills">
                        <a href="<?php echo esc_url(self::news_portal_url(array_filter(['q' => $search, 'danh_muc' => $catSlug, 'the' => $tagSlug, 'sap_xep' => 'latest']))); ?>" class="dfh-news-sort-btn <?php echo $sort !== 'popular' ? 'is-active' : ''; ?>">Mới nhất</a>
                        <a href="<?php echo esc_url(self::news_portal_url(array_filter(['q' => $search, 'danh_muc' => $catSlug, 'the' => $tagSlug, 'sap_xep' => 'popular']))); ?>" class="dfh-news-sort-btn <?php echo $sort === 'popular' ? 'is-active' : ''; ?>">Xem nhiều</a>
                    </div>
                </div>
            </section>

            <?php if (current_user_can('manage_options') && $draftTotal > 0 && empty($mainQuery->posts)) : ?>
                <div class="dfh-news-admin-banner">
                    <div>
                        <strong>Chế độ Quản trị viên:</strong> Hiện có <strong><?php echo (int) $draftTotal; ?> bản tin</strong> đang ở trạng thái <em>Bản nháp</em> chờ bạn kiểm duyệt và xuất bản.
                    </div>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=dfh-news')); ?>" class="tactical-btn-primary px-4 py-2 text-xs uppercase">Mở Quản Lý Bản Tin</a>
                </div>
            <?php endif; ?>

            <?php if (! empty($featuredPosts)) : ?>
                <!-- Tin tức nổi bật -->
                <section class="space-y-4" data-dft-toggle="dfh_news_show_featured" style="<?php echo $showFeatured ? '' : 'display:none;'; ?>">
                    <div class="dfh-news-section-head">
                        <h2 class="dfh-news-section-title">TIN TỨC NỔI BẬT</h2>
                        <span class="dfh-news-section-tag">TIÊU ĐIỂM DELTA FORCE</span>
                    </div>
                    <div class="dfh-news-featured-grid">
                        <?php
                        $leadPost = $featuredPosts[0];
                        $subFeatured = array_slice($featuredPosts, 1, 2);
                        echo self::render_news_card_html($leadPost, true);
                        ?>
                        <div class="dfh-news-featured-side">
                            <?php foreach ($subFeatured as $sf) : ?>
                                <?php echo self::render_news_card_html($sf, false, true); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Khu vực chính: Tin mới nhất + Sidebar Xem nhiều & Danh mục -->
            <div class="dfh-news-main-layout">
                <div class="dfh-news-main-col space-y-6">
                    <div class="dfh-news-section-head">
                        <h2 class="dfh-news-section-title">
                            <?php
                            if ($search !== '') {
                                echo 'KẾT QUẢ TÌM KIẾM: "' . esc_html($search) . '"';
                            } elseif ($catSlug !== '') {
                                $curCat = get_term_by('slug', $catSlug, self::TAX_CAT);
                                echo esc_html($curCat ? mb_strtoupper($curCat->name) : 'DANH MỤC BẢN TIN');
                            } elseif ($tagSlug !== '') {
                                $curTag = get_term_by('slug', $tagSlug, self::TAX_TAG);
                                echo 'THẺ: #' . esc_html($curTag ? $curTag->name : $tagSlug);
                            } else {
                                echo $sort === 'popular' ? 'BẢN TIN ĐƯỢC XEM NHIỀU' : 'TIN TỨC MỚI NHẤT';
                            }
                            ?>
                        </h2>
                        <span class="dfh-news-section-tag"><?php echo (int) $mainQuery->found_posts; ?> bài viết</span>
                    </div>

                    <?php if (! empty($mainQuery->posts)) : ?>
                        <div class="dfh-news-cards-grid">
                            <?php foreach ($mainQuery->posts as $postObj) : ?>
                                <?php echo self::render_news_card_html($postObj); ?>
                            <?php endforeach; ?>
                        </div>

                        <?php if ($totalPages > 1) : ?>
                            <nav class="dfh-news-pagination" aria-label="Phân trang bản tin">
                                <?php
                                for ($i = 1; $i <= $totalPages; $i++) {
                                    $pUrl = self::news_portal_url(array_filter([
                                        'q' => $search,
                                        'danh_muc' => $catSlug,
                                        'the' => $tagSlug,
                                        'sap_xep' => $sort !== 'latest' ? $sort : '',
                                        'trang' => $i > 1 ? $i : '',
                                    ]));
                                    echo '<a href="' . esc_url($pUrl) . '" class="dfh-news-page-num ' . ($i === $paged ? 'is-active' : '') . '">' . $i . '</a>';
                                }
                                ?>
                            </nav>
                        <?php endif; ?>
                    <?php else : ?>
                        <div class="dfh-news-empty">
                            <h3>Chưa có bản tin nào được xuất bản trong mục này</h3>
                            <p>Quản trị viên sẽ sớm cập nhật thêm tin tức mới nhất về Delta Force. Bạn có thể quay lại xem toàn bộ danh mục hoặc trải nghiệm các dịch vụ hỗ trợ của chúng tôi.</p>
                            <div class="dfh-news-empty-actions">
                                <?php if ($search !== '' || $catSlug !== '' || $tagSlug !== '') : ?>
                                    <a href="<?php echo esc_url($portalBase); ?>" class="tactical-btn-primary px-4 py-2 text-xs uppercase">Xem tất cả bản tin</a>
                                <?php endif; ?>
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('keo-lao-ban')); ?>" class="tactical-btn-secondary px-4 py-2 text-xs uppercase">Xem dịch vụ Kéo Lão Bản</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Sidebar Bản Tin -->
                <aside class="dfh-news-sidebar space-y-6">
                    <!-- Bản tin xem nhiều -->
                    <div class="dfh-news-widget">
                        <div class="dfh-news-widget-title">BẢN TIN ĐƯỢC XEM NHIỀU</div>
                        <?php if (! empty($popularPosts)) : ?>
                            <ol class="dfh-news-popular-list">
                                <?php foreach ($popularPosts as $idx => $pp) : ?>
                                    <li>
                                        <span class="dfh-news-rank"><?php echo sprintf('%02d', $idx + 1); ?></span>
                                        <div class="dfh-news-pop-body">
                                            <a href="<?php echo esc_url((string) get_permalink($pp)); ?>" class="dfh-news-pop-link"><?php echo esc_html(get_the_title($pp)); ?></a>
                                            <div class="dfh-news-pop-meta"><?php echo esc_html(get_the_date('d/m/Y', $pp)); ?> · <?php echo number_format(self::get_views((int) $pp->ID)); ?> lượt xem</div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php else : ?>
                            <p class="text-xs text-on-surface-variant">Chưa có bài viết đã xuất bản.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Khám phá theo chuyên mục -->
                    <div class="dfh-news-widget">
                        <div class="dfh-news-widget-title">CHUYÊN MỤC DELTA FORCE</div>
                        <div class="dfh-news-cat-list">
                            <?php foreach ($categories as $cat) : ?>
                                <a href="<?php echo esc_url(self::news_portal_url(['danh_muc' => $cat->slug])); ?>" class="dfh-news-cat-row <?php echo $catSlug === $cat->slug ? 'is-active' : ''; ?>">
                                    <span><?php echo esc_html($cat->name); ?></span>
                                    <span class="dfh-news-cat-count"><?php echo (int) $cat->count; ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Liên kết dịch vụ liên quan -->
                    <div class="dfh-news-widget dfh-news-service-box">
                        <div class="dfh-news-widget-title">DỊCH VỤ DELTA FORCE TAC-COM</div>
                        <p class="text-xs text-on-surface-variant" style="margin-bottom:12px;">Cần đội hình Hộ tống trích xuất Operations, mở khóa Safe Box 3×3 hoặc mua vật phẩm hiếm? Đặt trực tiếp nhanh chóng.</p>
                        <div class="dfh-news-svc-links">
                            <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('keo-lao-ban')); ?>" class="tactical-btn-primary text-center py-2 px-3 text-xs uppercase block">Kéo Lão Bản (1vs1 / 2vs1 / 3)</a>
                            <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('safe-box')); ?>" class="tactical-btn-secondary text-center py-2 px-3 text-xs uppercase block">Hỗ trợ Safe Box 3×3</a>
                            <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('mua-do')); ?>" class="tactical-btn-ghost text-center py-2 px-3 text-xs uppercase block">Mua Đồ Vật Phẩm</a>
                            <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dat-lich')); ?>" class="tactical-btn-ghost text-center py-2 px-3 text-xs uppercase block">Đặt Lịch Hộ Tống</a>
                        </div>
                    </div>
                </aside>
            </div>

            <!-- Khu vực khám phá nhanh 8 chuyên mục game Delta Force -->
            <?php if ($search === '' && $catSlug === '' && $tagSlug === '' && $paged === 1 && ! empty($categories)) : ?>
                <section class="space-y-4 pt-4 border-t border-white/10" data-dft-toggle="dfh_news_show_topics" style="<?php echo $showTopics ? '' : 'display:none;'; ?>">
                    <div class="dfh-news-section-head">
                        <h2 class="dfh-news-section-title">CHỦ ĐỀ TRỌNG TÂM DELTA FORCE</h2>
                        <span class="dfh-news-section-tag"><?php echo count($categories); ?> CHUYÊN MỤC CHUYÊN SÂU</span>
                    </div>
                    <div class="dfh-news-topic-grid">
                        <?php foreach ($categories as $cat) :
                            $catPosts = get_posts([
                                'post_type' => self::CPT,
                                'post_status' => 'publish',
                                'posts_per_page' => 3,
                                'tax_query' => [[
                                    'taxonomy' => self::TAX_CAT,
                                    'field' => 'term_id',
                                    'terms' => (int) $cat->term_id,
                                ]],
                                'orderby' => 'date',
                                'order' => 'DESC',
                            ]);
                            ?>
                            <div class="dfh-news-topic-card">
                                <div class="dfh-news-topic-top">
                                    <a href="<?php echo esc_url(self::news_portal_url(['danh_muc' => $cat->slug])); ?>" class="dfh-news-topic-name"><strong><?php echo esc_html($cat->name); ?></strong></a>
                                    <span class="dfh-news-topic-badge"><?php echo (int) $cat->count; ?> bài</span>
                                </div>
                                <p class="dfh-news-topic-desc"><?php echo esc_html($cat->description ?: 'Tin tức, phân tích và hướng dẫn chi tiết cho người chơi Delta Force.'); ?></p>
                                <?php if (! empty($catPosts)) : ?>
                                    <ul class="dfh-news-topic-links">
                                        <?php foreach ($catPosts as $cp) : ?>
                                            <li><a href="<?php echo esc_url((string) get_permalink($cp)); ?>"><?php echo esc_html(get_the_title($cp)); ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                                <div class="dfh-news-topic-foot">
                                    <a href="<?php echo esc_url(self::news_portal_url(['danh_muc' => $cat->slug])); ?>" class="dfh-news-readmore">Xem chuyên mục →</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Render 1 card bài viết chuẩn Tactical Gaming.
     */
    public static function render_news_card_html(WP_Post $post, bool $isLead = false, bool $isCompact = false): string
    {
        $pid = (int) $post->ID;
        $url = (string) get_permalink($pid);
        $cover = self::get_cover_url($pid, $isLead ? 'large' : 'medium_large');
        $terms = wp_get_post_terms($pid, self::TAX_CAT);
        $catName = (! is_wp_error($terms) && ! empty($terms)) ? (string) $terms[0]->name : 'Bản tin';
        $isPinned = get_post_meta($pid, '_dfh_news_featured', true) === '1';
        $views = self::get_views($pid);
        $excerpt = trim((string) $post->post_excerpt);
        if ($excerpt === '') {
            $excerpt = wp_trim_words(wp_strip_all_tags((string) $post->post_content), 24, '...');
        }

        $cls = 'dfh-news-card';
        if ($isLead) {
            $cls .= ' dfh-news-card-lead';
        } elseif ($isCompact) {
            $cls .= ' dfh-news-card-compact';
        }

        $sourceName = trim((string) get_post_meta($pid, '_dfh_news_source_name', true));
        $sourceUrl = trim((string) get_post_meta($pid, '_dfh_news_source_url', true));
        $coverAlt = class_exists('DFH_News_SEO') ? DFH_News_SEO::get_cover_alt($pid) : get_the_title($pid);
        ob_start();
        ?>
        <article class="<?php echo esc_attr($cls); ?>">
            <a href="<?php echo esc_url($url); ?>" class="dfh-news-card-media">
                <img src="<?php echo esc_url($cover); ?>" alt="<?php echo esc_attr($coverAlt); ?>" width="400" height="225" loading="<?php echo $isLead ? 'eager' : 'lazy'; ?>" decoding="async" data-dft-gim-slot="post_thumb:<?php echo (int) $pid; ?>">
                <span class="dfh-news-card-cat"><?php echo esc_html($catName); ?></span>
                <?php if ($isPinned) : ?><span class="dfh-news-card-pin">Nổi bật</span><?php endif; ?>
            </a>
            <div class="dfh-news-card-body">
                <div class="dfh-news-card-meta">
                    <span><?php echo esc_html(get_the_date('d/m/Y H:i', $pid)); ?></span>
                    <?php if ($sourceName !== '') : ?>
                        <span>·</span>
                        <span class="dfh-news-card-source" title="Nguồn tin"><?php echo esc_html($sourceName); ?></span>
                    <?php endif; ?>
                    <span>·</span>
                    <span><?php echo number_format($views); ?> lượt xem</span>
                </div>
                <h3 class="dfh-news-card-title">
                    <a href="<?php echo esc_url($url); ?>"><?php echo esc_html(get_the_title($pid)); ?></a>
                </h3>
                <?php if (! $isCompact) : ?>
                    <p class="dfh-news-card-excerpt"><?php echo esc_html($excerpt); ?></p>
                <?php endif; ?>
                <div class="dfh-news-card-foot">
                    <a href="<?php echo esc_url($url); ?>" class="dfh-news-readmore">Đọc tóm tắt →</a>
                    <?php if ($sourceUrl !== '' && ! $isCompact) : ?>
                        <a href="<?php echo esc_url($sourceUrl); ?>" target="_blank" rel="noopener noreferrer" class="dfh-news-source-ext">Bài gốc ↗</a>
                    <?php endif; ?>
                </div>
            </div>
        </article>
        <?php
        return (string) ob_get_clean();
    }

    // =========================================================================
    // TRANG CHI TIẾT BẢN TIN (Dùng cho single-dfh_news.php & fallback)
    // =========================================================================

    public static function render_single_article(int $post_id, bool $isContentFilter = false): string
    {
        $post = get_post($post_id);
        if (! $post instanceof WP_Post || $post->post_type !== self::CPT) {
            return '';
        }

        $views = self::track_view($post_id);
        $cover = self::get_cover_url($post_id, 'full');
        $authorName = get_the_author_meta('display_name', (int) $post->post_author) ?: 'Ban biên tập Delta Force TAC-COM';
        $pubDate = get_the_date('d/m/Y H:i', $post_id);
        $modDate = get_the_modified_date('d/m/Y H:i', $post_id);
        $terms = wp_get_post_terms($post_id, self::TAX_CAT);
        $primaryCat = (! is_wp_error($terms) && ! empty($terms)) ? $terms[0] : null;
        $tags = wp_get_post_terms($post_id, self::TAX_TAG);
        if (is_wp_error($tags)) {
            $tags = [];
        }

        $rawHtml = $isContentFilter
            ? wpautop((string) $post->post_content)
            : apply_filters('the_content', (string) $post->post_content);
        $tocRes = self::build_toc_and_content($rawHtml);
        $toc = $tocRes['toc'];
        $bodyHtml = $tocRes['html'];
        $readMins = self::estimate_read_minutes((string) $post->post_content);

        $sourceName = trim((string) get_post_meta($post_id, '_dfh_news_source_name', true));
        $sourceUrl = trim((string) get_post_meta($post_id, '_dfh_news_source_url', true));
        $relSvcKey = sanitize_key((string) get_post_meta($post_id, '_dfh_news_related_service', true));
        $svcMap = self::service_catalog_map();
        $relSvc = $svcMap[$relSvcKey] ?? $svcMap['keo-lao-ban'];

        $permalink = (string) get_permalink($post_id);
        $portalUrl = self::news_portal_url();
        $prevPost = get_adjacent_post(false, '', true);
        $nextPost = get_adjacent_post(false, '', false);

        // Bản tin liên quan cùng danh mục
        $relArgs = [
            'post_type' => self::CPT,
            'post_status' => 'publish',
            'posts_per_page' => 3,
            'post__not_in' => [$post_id],
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
        ];
        if ($primaryCat) {
            $relArgs['tax_query'] = [[
                'taxonomy' => self::TAX_CAT,
                'field' => 'term_id',
                'terms' => (int) $primaryCat->term_id,
            ]];
        }
        $relQuery = new WP_Query($relArgs);
        $relatedPosts = $relQuery->posts;
        if (count($relatedPosts) < 3) {
            $exclude = array_merge([$post_id], array_map(static fn (WP_Post $p): int => (int) $p->ID, $relatedPosts));
            $fillQ = new WP_Query([
                'post_type' => self::CPT,
                'post_status' => 'publish',
                'posts_per_page' => 3 - count($relatedPosts),
                'post__not_in' => $exclude,
                'orderby' => 'date',
                'order' => 'DESC',
                'no_found_rows' => true,
            ]);
            $relatedPosts = array_merge($relatedPosts, $fillQ->posts);
        }

        ob_start();
        ?>
        <article class="dfh-news-single max-w-5xl mx-auto px-4 lg:px-8 py-8 space-y-8">
            <!-- Điều hướng quay lại -->
            <div class="dfh-news-breadcrumb">
                <a href="<?php echo esc_url($portalUrl); ?>" class="dfh-news-back-btn">← Quay lại trang Bản tin</a>
                <?php if ($primaryCat) : ?>
                    <a href="<?php echo esc_url(self::news_portal_url(['danh_muc' => $primaryCat->slug])); ?>" class="dfh-news-pill is-active"><?php echo esc_html($primaryCat->name); ?></a>
                <?php endif; ?>
            </div>

            <!-- Tiêu đề & Thông tin tác giả -->
            <header class="space-y-4">
                <h1 class="dfh-news-single-title"><?php echo esc_html(get_the_title($post_id)); ?></h1>
                <?php if (trim((string) $post->post_excerpt) !== '') : ?>
                    <p class="dfh-news-single-lead"><?php echo esc_html(trim((string) $post->post_excerpt)); ?></p>
                <?php endif; ?>
                <div class="dfh-news-single-meta">
                    <span>Tác giả: <strong><?php echo esc_html($authorName); ?></strong></span>
                    <span>·</span>
                    <span>Đăng ngày: <time datetime="<?php echo esc_attr(get_the_date('c', $post_id)); ?>"><strong><?php echo esc_html($pubDate); ?></strong></time></span>
                    <?php if ($modDate !== $pubDate) : ?>
                        <span>·</span>
                        <span>Cập nhật: <time datetime="<?php echo esc_attr(get_the_modified_date('c', $post_id)); ?>"><strong><?php echo esc_html($modDate); ?></strong></time></span>
                    <?php endif; ?>
                    <span>·</span>
                    <span><strong><?php echo number_format($views); ?></strong> lượt xem</span>
                    <span>·</span>
                    <span>~<?php echo (int) $readMins; ?> phút đọc</span>
                    <?php if (get_post_meta($post_id, '_dfh_news_origin_type', true) === 'google_news_rss') : ?>
                        <span class="dfh-news-origin-badge">Tổng hợp tin quốc tế</span>
                    <?php endif; ?>
                </div>
            </header>

            <!-- Ảnh bìa lớn -->
            <?php $coverAltSingle = class_exists('DFH_News_SEO') ? DFH_News_SEO::get_cover_alt($post_id) : get_the_title($post_id); ?>
            <figure class="dfh-news-single-cover">
                <img src="<?php echo esc_url($cover); ?>" alt="<?php echo esc_attr($coverAltSingle); ?>" width="1200" height="675" loading="eager" fetchpriority="high" decoding="sync" data-dft-gim-slot="post_thumb:<?php echo (int) $post_id; ?>">
                <figcaption><?php echo esc_html($coverAltSingle); ?></figcaption>
            </figure>

            <!-- Mục lục bài viết tự động -->
            <?php if (! empty($toc)) : ?>
                <nav class="dfh-news-toc" aria-label="Mục lục bài viết">
                    <div class="dfh-news-toc-title">MỤC LỤC BÀI VIẾT</div>
                    <ol>
                        <?php foreach ($toc as $item) : ?>
                            <li class="<?php echo $item['level'] === 3 ? 'is-sub' : ''; ?>">
                                <a href="#<?php echo esc_attr($item['id']); ?>"><?php echo esc_html($item['title']); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </nav>
            <?php endif; ?>

            <!-- Nội dung chi tiết -->
            <?php
            $catSlugForIllust = $primaryCat ? (string) $primaryCat->slug : '';
            $illustMap = [
                'safe-box-nhiem-vu' => 'images/stitch/safe-box-3x3.jpg',
                'vat-pham-trang-bi' => 'images/stitch/red-item-matrix.jpg',
                'ban-do' => 'images/stitch/map-zero-dam.png',
                'nhan-vat-operator' => 'images/stitch/escort-ghost.jpg',
                'huong-dan' => 'images/stitch/live-mission-01.jpg',
                'su-kien' => 'images/stitch/live-mission-02.jpg',
                'cong-dong' => 'images/stitch/escort-portal-bg.jpg',
            ];
            $illustRel = $illustMap[$catSlugForIllust] ?? 'images/stitch/hero-extraction.jpg';
            $illustUrl = class_exists('DFT_Image_Manager')
                ? DFT_Image_Manager::resolve_url($illustRel, 'asset:' . $illustRel)
                : (trailingslashit(get_template_directory_uri()) . 'assets/' . $illustRel);
            ?>
            <div class="dfh-news-article-body">
                <?php echo $bodyHtml; ?>
                <figure class="dfh-news-inline-figure">
                    <img src="<?php echo esc_url($illustUrl); ?>" alt="Hình ảnh minh họa — <?php echo esc_attr(get_the_title($post_id)); ?>" width="800" height="450" loading="lazy" decoding="async" data-dft-gim-slot="asset:<?php echo esc_attr($illustRel); ?>" data-dft-gim-src="<?php echo esc_attr($illustRel); ?>">
                    <figcaption>Hình ảnh minh họa chiến thuật · Chuyên mục <?php echo esc_html($primaryCat ? $primaryCat->name : 'Delta Force'); ?>.</figcaption>
                </figure>
            </div>

            <!-- Nguồn tham khảo & Thẻ -->
            <div class="dfh-news-meta-footer">
                <?php if ($sourceName !== '' || $sourceUrl !== '') : ?>
                    <div class="dfh-news-source-box">
                        <span class="dfh-news-source-label">NGUỒN THÔNG TIN THAM KHẢO:</span>
                        <?php if ($sourceUrl !== '') : ?>
                            <a href="<?php echo esc_url($sourceUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($sourceName !== '' ? $sourceName : $sourceUrl); ?> ↗</a>
                        <?php else : ?>
                            <span><?php echo esc_html($sourceName); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (! empty($tags)) : ?>
                    <div class="dfh-news-tags-row">
                        <span class="dfh-news-tags-label">Thẻ bài viết:</span>
                        <?php foreach ($tags as $tg) : ?>
                            <a href="<?php echo esc_url(self::news_portal_url(['the' => $tg->slug])); ?>" class="dfh-news-tag-chip">#<?php echo esc_html($tg->name); ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Nút chia sẻ -->
                <div class="dfh-news-share-row">
                    <span class="dfh-news-tags-label">Chia sẻ bản tin:</span>
                    <button type="button" class="dfh-news-share-btn" id="dfh-share-copy-btn" data-url="<?php echo esc_attr($permalink); ?>">Sao chép liên kết</button>
                    <a href="<?php echo esc_url('https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($permalink)); ?>" target="_blank" rel="noopener noreferrer" class="dfh-news-share-btn">Facebook</a>
                    <a href="<?php echo esc_url('https://twitter.com/intent/tweet?url=' . rawurlencode($permalink) . '&text=' . rawurlencode(get_the_title($post_id))); ?>" target="_blank" rel="noopener noreferrer" class="dfh-news-share-btn">X / Twitter</a>
                    <a href="<?php echo esc_url('https://t.me/share/url?url=' . rawurlencode($permalink) . '&text=' . rawurlencode(get_the_title($post_id))); ?>" target="_blank" rel="noopener noreferrer" class="dfh-news-share-btn">Telegram</a>
                </div>
            </div>

            <!-- Dịch vụ liên quan -->
            <section class="dfh-news-related-service">
                <div>
                    <div class="dfh-news-kicker">DỊCH VỤ LIÊN QUAN DELTA FORCE TAC-COM</div>
                    <h3><?php echo esc_html($relSvc['label']); ?></h3>
                    <p><?php echo esc_html($relSvc['desc']); ?></p>
                </div>
                <div class="dfh-news-related-service-actions">
                    <a href="<?php echo esc_url(DFH_Roles_Auth::page_url($relSvc['page_slug'])); ?>" class="tactical-btn-primary px-5 py-3 text-xs uppercase"><?php echo esc_html($relSvc['cta']); ?></a>
                    <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dat-lich')); ?>" class="tactical-btn-secondary px-4 py-3 text-xs uppercase">Đặt Lịch Trực Tiếp</a>
                </div>
            </section>

            <!-- Bài viết trước & tiếp theo -->
            <nav class="dfh-news-prevnext" aria-label="Điều hướng bài viết">
                <div>
                    <?php if ($prevPost instanceof WP_Post) : ?>
                        <a href="<?php echo esc_url((string) get_permalink($prevPost)); ?>" class="dfh-news-pn-card">
                            <span class="dfh-news-pn-label">← Bài viết trước</span>
                            <strong><?php echo esc_html(get_the_title($prevPost)); ?></strong>
                        </a>
                    <?php endif; ?>
                </div>
                <div>
                    <?php if ($nextPost instanceof WP_Post) : ?>
                        <a href="<?php echo esc_url((string) get_permalink($nextPost)); ?>" class="dfh-news-pn-card is-next">
                            <span class="dfh-news-pn-label">Bài viết tiếp theo →</span>
                            <strong><?php echo esc_html(get_the_title($nextPost)); ?></strong>
                        </a>
                    <?php endif; ?>
                </div>
            </nav>

            <!-- Bản tin liên quan -->
            <?php if (! empty($relatedPosts)) : ?>
                <section class="space-y-4 pt-4 border-t border-white/10">
                    <div class="dfh-news-section-head">
                        <h2 class="dfh-news-section-title">BẢN TIN LIÊN QUAN</h2>
                        <a href="<?php echo esc_url($portalUrl); ?>" class="dfh-news-readmore">Xem tất cả bản tin →</a>
                    </div>
                    <div class="dfh-news-cards-grid">
                        <?php foreach ($relatedPosts as $rp) : ?>
                            <?php echo self::render_news_card_html($rp); ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <div class="pt-2">
                <a href="<?php echo esc_url($portalUrl); ?>" class="tactical-btn-ghost inline-block px-5 py-2.5 text-xs uppercase">← Quay lại trang Bản tin</a>
            </div>
        </article>
        <script>
        (function(){
            var btn = document.getElementById('dfh-share-copy-btn');
            if (!btn) return;
            btn.addEventListener('click', function(){
                var url = btn.getAttribute('data-url') || window.location.href;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(url).then(function(){
                        var old = btn.textContent;
                        btn.textContent = 'Đã sao chép!';
                        setTimeout(function(){ btn.textContent = old; }, 1600);
                    });
                }
            });
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }

    // =========================================================================
    // KHU VỰC TRANG CHỦ: TIN TỨC DELTA FORCE MỚI NHẤT (PHÍA TRÊN FOOTER)
    // =========================================================================

    public static function render_homepage_section(): string
    {
        $q = new WP_Query([
            'post_type' => self::CPT,
            'post_status' => 'publish',
            'posts_per_page' => 6,
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);

        $posts = $q->posts;
        $portalUrl = self::news_portal_url();
        $draftCounts = wp_count_posts(self::CPT);
        $draftTotal = (int) ($draftCounts->draft ?? 0);

        ob_start();
        ?>
        <section class="dfh-home-news-section bg-surface-container-low/60 border-t border-white/10 py-12 px-4 lg:px-10">
            <div class="max-w-7xl mx-auto space-y-6">
                <div class="flex flex-wrap justify-between items-end gap-3">
                    <div>
                        <div class="font-label-sm text-primary uppercase">CẬP NHẬT &amp; CẨM NANG GAME</div>
                        <h2 class="font-headline-lg uppercase text-on-surface">TIN TỨC DELTA FORCE MỚI NHẤT</h2>
                    </div>
                    <a href="<?php echo esc_url($portalUrl); ?>" class="tactical-btn-primary px-5 py-2.5 text-label-sm uppercase">Xem Tất Cả Bản Tin →</a>
                </div>

                <?php if (! empty($posts)) : ?>
                    <div class="dfh-news-cards-grid">
                        <?php foreach ($posts as $p) : ?>
                            <?php echo self::render_news_card_html($p); ?>
                        <?php endforeach; ?>
                    </div>
                <?php else : ?>
                    <div class="bg-surface-container border border-white/10 p-6 flex flex-wrap justify-between items-center gap-4">
                        <div>
                            <strong class="text-on-surface block mb-1">Chuyên mục Bản tin Delta Force đã sẵn sàng</strong>
                            <p class="text-xs text-on-surface-variant">
                                <?php if (current_user_can('manage_options') && $draftTotal > 0) : ?>
                                    Hiện có <strong><?php echo (int) $draftTotal; ?> bản tin</strong> ở trạng thái Bản nháp. Vào <em>Delta Force Hub → Quản lý bản tin</em> để kiểm tra và xuất bản — trang chủ sẽ tự động cập nhật ngay.
                                <?php else : ?>
                                    Các bản tin hướng dẫn Operations, Safe Box 3×3 và cập nhật mới nhất đang được cập nhật.
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            <?php if (current_user_can('manage_options')) : ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=dfh-news')); ?>" class="tactical-btn-primary px-4 py-2 text-xs uppercase">Quản Lý Bản Tin</a>
                            <?php endif; ?>
                            <a href="<?php echo esc_url($portalUrl); ?>" class="tactical-btn-ghost px-4 py-2 text-xs uppercase">Đến Trang Bản Tin</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    // =========================================================================
    // META BOX TRONG TRÌNH SOẠN THẢO WORDPRESS (dfh_news)
    // =========================================================================

    public static function register_editor_meta_box(): void
    {
        add_meta_box(
            'dfh_news_meta_box',
            'Delta Force TAC-COM — Cài đặt Bản tin, SEO & Nguồn tham khảo',
            [self::class, 'render_editor_meta_box'],
            self::CPT,
            'normal',
            'high'
        );
    }

    public static function render_editor_meta_box(WP_Post $post): void
    {
        wp_nonce_field('dfh_news_metabox_save', '_dfh_news_mb_nonce');
        $pid = (int) $post->ID;
        $featured = get_post_meta($pid, '_dfh_news_featured', true) === '1';
        $sourceName = (string) get_post_meta($pid, '_dfh_news_source_name', true);
        $sourceUrl = (string) get_post_meta($pid, '_dfh_news_source_url', true);
        $relSvc = (string) get_post_meta($pid, '_dfh_news_related_service', true);
        $seoTitle = (string) get_post_meta($pid, '_dfh_news_seo_title', true);
        $seoDesc = (string) get_post_meta($pid, '_dfh_news_seo_desc', true);
        $seoKw = (string) get_post_meta($pid, '_dfh_news_seo_keywords', true);
        $focusKw = (string) get_post_meta($pid, '_dfh_news_focus_keyword', true);
        $secKw = (string) get_post_meta($pid, '_dfh_news_secondary_keywords', true);
        $coverAlt = (string) get_post_meta($pid, '_dfh_news_cover_alt', true);
        $schemaType = class_exists('DFH_News_SEO') ? DFH_News_SEO::get_schema_type($pid) : 'NewsArticle';
        $views = self::get_views($pid);
        ?>
        <table class="form-table">
            <tr>
                <th>Ghim bản tin nổi bật</th>
                <td>
                    <label><input type="checkbox" name="dfh_news_featured" value="1" <?php checked($featured); ?>> Hiển thị trong khu vực <strong>Tin tức nổi bật</strong> đầu trang Bản tin</label>
                    <p class="description">Lượt xem hiện tại: <strong><?php echo number_format($views); ?></strong></p>
                </td>
            </tr>
            <tr>
                <th>Dịch vụ liên quan</th>
                <td>
                    <select name="dfh_news_related_service" style="min-width:300px;">
                        <option value="">-- Tự động (Kéo Lão Bản) --</option>
                        <?php foreach (self::service_catalog_map() as $k => $meta) : ?>
                            <option value="<?php echo esc_attr($k); ?>" <?php selected($relSvc, $k); ?>><?php echo esc_html($meta['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th>Nguồn thông tin tham khảo</th>
                <td>
                    <input type="text" name="dfh_news_source_name" value="<?php echo esc_attr($sourceName); ?>" placeholder="VD: Trang chủ chính thức Delta Force (playdeltaforce.com)" class="regular-text" style="margin-bottom:6px;display:block;width:100%;max-width:540px;">
                    <input type="url" name="dfh_news_source_url" value="<?php echo esc_attr($sourceUrl); ?>" placeholder="https://www.playdeltaforce.com/" class="regular-text" style="width:100%;max-width:540px;">
                </td>
            </tr>
            <tr>
                <th>Thông tin SEO &amp; Schema</th>
                <td>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Từ khóa chính (Focus Keyword)</label>
                    <input type="text" name="dfh_news_focus_keyword" value="<?php echo esc_attr($focusKw); ?>" class="regular-text" style="width:100%;max-width:540px;margin-bottom:10px;">
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Từ khóa phụ (phân cách bằng dấu phẩy)</label>
                    <input type="text" name="dfh_news_secondary_keywords" value="<?php echo esc_attr($secKw); ?>" class="regular-text" style="width:100%;max-width:540px;margin-bottom:10px;">
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Tiêu đề SEO (Meta Title — 50–65 ký tự)</label>
                    <input type="text" name="dfh_news_seo_title" value="<?php echo esc_attr($seoTitle); ?>" class="regular-text" style="width:100%;max-width:540px;margin-bottom:10px;">
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Mô tả SEO (Meta Description — 140–160 ký tự)</label>
                    <textarea name="dfh_news_seo_desc" rows="2" style="width:100%;max-width:540px;margin-bottom:10px;"><?php echo esc_textarea($seoDesc); ?></textarea>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Văn bản ALT ảnh đại diện</label>
                    <input type="text" name="dfh_news_cover_alt" value="<?php echo esc_attr($coverAlt); ?>" class="regular-text" style="width:100%;max-width:540px;margin-bottom:10px;">
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Loại dữ liệu Schema JSON-LD</label>
                    <select name="dfh_news_schema_type" style="min-width:260px;margin-bottom:10px;">
                        <option value="NewsArticle" <?php selected($schemaType, 'NewsArticle'); ?>>NewsArticle (Tin tức / Sự kiện / Cập nhật)</option>
                        <option value="Article" <?php selected($schemaType, 'Article'); ?>>Article (Bài viết chuyên sâu / Phân tích)</option>
                        <option value="HowTo" <?php selected($schemaType, 'HowTo'); ?>>HowTo (Hướng dẫn / Mẹo chơi / Safe Box)</option>
                    </select>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Danh sách từ khóa SEO tổng hợp</label>
                    <input type="text" name="dfh_news_seo_keywords" value="<?php echo esc_attr($seoKw); ?>" class="regular-text" style="width:100%;max-width:540px;">
                </td>
            </tr>
        </table>
        <?php
    }

    public static function save_editor_meta_box(int $post_id, WP_Post $post): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (empty($_POST['_dfh_news_mb_nonce']) || ! wp_verify_nonce((string) $_POST['_dfh_news_mb_nonce'], 'dfh_news_metabox_save')) {
            return;
        }
        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        update_post_meta($post_id, '_dfh_news_featured', ! empty($_POST['dfh_news_featured']) ? '1' : '0');
        update_post_meta($post_id, '_dfh_news_source_name', sanitize_text_field(wp_unslash((string) ($_POST['dfh_news_source_name'] ?? ''))));
        update_post_meta($post_id, '_dfh_news_source_url', esc_url_raw(wp_unslash((string) ($_POST['dfh_news_source_url'] ?? ''))));
        update_post_meta($post_id, '_dfh_news_related_service', sanitize_key((string) ($_POST['dfh_news_related_service'] ?? '')));
        $focusKw = sanitize_text_field(wp_unslash((string) ($_POST['dfh_news_focus_keyword'] ?? '')));
        $secKw = sanitize_text_field(wp_unslash((string) ($_POST['dfh_news_secondary_keywords'] ?? '')));
        $coverAlt = sanitize_text_field(wp_unslash((string) ($_POST['dfh_news_cover_alt'] ?? '')));
        $schemaType = sanitize_text_field(wp_unslash((string) ($_POST['dfh_news_schema_type'] ?? 'NewsArticle')));
        if (! in_array($schemaType, ['NewsArticle', 'Article', 'HowTo'], true)) {
            $schemaType = 'NewsArticle';
        }
        $seoTitle = sanitize_text_field(wp_unslash((string) ($_POST['dfh_news_seo_title'] ?? '')));
        $seoDesc = sanitize_textarea_field(wp_unslash((string) ($_POST['dfh_news_seo_desc'] ?? '')));
        $seoKw = sanitize_text_field(wp_unslash((string) ($_POST['dfh_news_seo_keywords'] ?? '')));
        if ($seoKw === '' && ($focusKw !== '' || $secKw !== '')) {
            $seoKw = trim($focusKw . ($secKw !== '' ? ', ' . $secKw : ''), ', ');
        }
        update_post_meta($post_id, '_dfh_news_focus_keyword', $focusKw);
        update_post_meta($post_id, '_dfh_news_secondary_keywords', $secKw);
        update_post_meta($post_id, '_dfh_news_cover_alt', $coverAlt);
        update_post_meta($post_id, '_dfh_news_schema_type', $schemaType);
        update_post_meta($post_id, '_dfh_news_seo_title', $seoTitle);
        update_post_meta($post_id, '_dfh_news_seo_desc', $seoDesc);
        update_post_meta($post_id, '_dfh_news_seo_keywords', $seoKw);
        $thumbId = (int) get_post_thumbnail_id($post_id);
        if ($thumbId > 0 && $coverAlt !== '') {
            update_post_meta($thumbId, '_wp_attachment_image_alt', $coverAlt);
        }
        self::sync_rank_math_meta($post_id, $seoTitle, $seoDesc, $focusKw !== '' ? ($focusKw . ($secKw !== '' ? ', ' . $secKw : '')) : $seoKw);
        if (class_exists('DFH_News_SEO')) {
            $audit = DFH_News_SEO::analyze_post($post_id);
            update_post_meta($post_id, '_dfh_news_seo_score', (int) ($audit['score'] ?? 0));
        }
    }

    // =========================================================================
    // TRANG QUẢN LÝ BẢN TIN TRONG WP ADMIN (Delta Force Hub -> Quản lý bản tin)
    // =========================================================================

    public static function handle_admin_actions(): void
    {
        if (empty($_POST['dfh_news_admin_action'])) {
            return;
        }
        if (! current_user_can('manage_options') && ! current_user_can('dfh_manage_hub')) {
            wp_die('Bạn không có quyền quản lý bản tin (403).', 'Lỗi phân quyền', ['response' => 403]);
        }
        $action = sanitize_key((string) $_POST['dfh_news_admin_action']);
        check_admin_referer('dfh_news_admin_' . $action, '_dfh_news_nonce');

        $uid = get_current_user_id();
        $baseUrl = admin_url('admin.php?page=dfh-news');

        if ($action === 'save_news') {
            $postId = (int) ($_POST['post_id'] ?? 0);
            $title = sanitize_text_field(wp_unslash((string) ($_POST['post_title'] ?? '')));
            $rawSlug = trim(wp_unslash((string) ($_POST['post_name'] ?? '')));
            $slug = class_exists('DFH_News_SEO')
                ? DFH_News_SEO::vietnamese_slug($rawSlug !== '' ? $rawSlug : $title, 10)
                : sanitize_title($rawSlug !== '' ? $rawSlug : $title);
            $excerpt = sanitize_textarea_field(wp_unslash((string) ($_POST['post_excerpt'] ?? '')));
            $content = wp_kses_post(wp_unslash((string) ($_POST['post_content'] ?? '')));
            $status = sanitize_key((string) ($_POST['post_status'] ?? 'draft'));
            if (! in_array($status, ['publish', 'draft', 'future', 'private'], true)) {
                $status = 'draft';
            }

            // Bảo vệ bắt buộc Admin xác nhận trước khi xuất bản bài mới / bài nháp
            $prevStatus = $postId > 0 ? (string) get_post_status($postId) : 'draft';
            $publishGuarded = false;
            if ($status === 'publish' && $prevStatus !== 'publish' && empty($_POST['confirm_publish'])) {
                $status = 'draft';
                $publishGuarded = true;
            }

            if ($title === '') {
                set_transient('dfh_admin_notice_' . $uid, 'Vui lòng nhập tiêu đề bản tin.', 60);
                wp_safe_redirect($baseUrl);
                exit;
            }

            $postData = [
                'post_type' => self::CPT,
                'post_title' => $title,
                'post_excerpt' => $excerpt,
                'post_content' => $content,
                'post_status' => $status,
            ];
            if ($slug !== '') {
                $postData['post_name'] = $slug;
            }
            if ($status === 'future' && ! empty($_POST['schedule_datetime'])) {
                $dtRaw = str_replace('T', ' ', sanitize_text_field((string) $_POST['schedule_datetime']));
                if (strlen($dtRaw) === 16) {
                    $dtRaw .= ':00';
                }
                $postData['post_date'] = $dtRaw;
                $postData['post_date_gmt'] = get_gmt_from_date($dtRaw);
                $postData['edit_date'] = true;
            }

            if ($postId > 0) {
                $postData['ID'] = $postId;
                $savedId = wp_update_post($postData, true);
            } else {
                $postData['post_author'] = $uid;
                $savedId = wp_insert_post($postData, true);
            }

            if (is_wp_error($savedId)) {
                set_transient('dfh_admin_notice_' . $uid, 'Lỗi lưu bản tin: ' . $savedId->get_error_message(), 60);
                wp_safe_redirect($baseUrl);
                exit;
            }
            $savedId = (int) $savedId;

            $catIds = array_map('intval', (array) ($_POST['news_cats'] ?? []));
            wp_set_post_terms($savedId, $catIds, self::TAX_CAT, false);

            $tagsStr = sanitize_text_field(wp_unslash((string) ($_POST['news_tags'] ?? '')));
            $tagList = array_values(array_filter(array_map('trim', explode(',', $tagsStr))));
            wp_set_post_terms($savedId, $tagList, self::TAX_TAG, false);

            $thumbId = (int) ($_POST['thumbnail_id'] ?? 0);
            if ($thumbId > 0) {
                set_post_thumbnail($savedId, $thumbId);
            } elseif (! empty($_POST['clear_thumbnail'])) {
                delete_post_thumbnail($savedId);
            }

            $focusKw = sanitize_text_field(wp_unslash((string) ($_POST['focus_keyword'] ?? '')));
            $secKw = sanitize_text_field(wp_unslash((string) ($_POST['secondary_keywords'] ?? '')));
            $coverAlt = sanitize_text_field(wp_unslash((string) ($_POST['cover_alt'] ?? '')));
            $schemaType = sanitize_text_field(wp_unslash((string) ($_POST['schema_type'] ?? 'NewsArticle')));
            if (! in_array($schemaType, ['NewsArticle', 'Article', 'HowTo'], true)) {
                $schemaType = 'NewsArticle';
            }

            update_post_meta($savedId, '_dfh_news_featured', ! empty($_POST['is_featured']) ? '1' : '0');
            update_post_meta($savedId, '_dfh_news_source_name', sanitize_text_field(wp_unslash((string) ($_POST['source_name'] ?? ''))));
            update_post_meta($savedId, '_dfh_news_source_url', esc_url_raw(wp_unslash((string) ($_POST['source_url'] ?? ''))));
            update_post_meta($savedId, '_dfh_news_related_service', sanitize_key((string) ($_POST['related_service'] ?? '')));
            update_post_meta($savedId, '_dfh_news_focus_keyword', $focusKw);
            update_post_meta($savedId, '_dfh_news_secondary_keywords', $secKw);
            update_post_meta($savedId, '_dfh_news_cover_alt', $coverAlt);
            update_post_meta($savedId, '_dfh_news_schema_type', $schemaType);

            $effectiveThumbId = (int) get_post_thumbnail_id($savedId);
            if ($effectiveThumbId > 0 && $coverAlt !== '') {
                update_post_meta($effectiveThumbId, '_wp_attachment_image_alt', $coverAlt);
            }

            $seoTitle = sanitize_text_field(wp_unslash((string) ($_POST['seo_title'] ?? '')));
            $seoDesc = sanitize_textarea_field(wp_unslash((string) ($_POST['seo_desc'] ?? '')));
            $seoKw = sanitize_text_field(wp_unslash((string) ($_POST['seo_keywords'] ?? '')));
            if ($seoKw === '' && ($focusKw !== '' || $secKw !== '')) {
                $seoKw = trim($focusKw . ($secKw !== '' ? ', ' . $secKw : ''), ', ');
            }
            update_post_meta($savedId, '_dfh_news_seo_title', $seoTitle);
            update_post_meta($savedId, '_dfh_news_seo_desc', $seoDesc);
            update_post_meta($savedId, '_dfh_news_seo_keywords', $seoKw);
            $rankMathKw = $focusKw !== '' ? ($focusKw . ($secKw !== '' ? ', ' . $secKw : '')) : $seoKw;
            self::sync_rank_math_meta($savedId, $seoTitle, $seoDesc, $rankMathKw);

            $seoScore = 0;
            if (class_exists('DFH_News_SEO')) {
                $auditRes = DFH_News_SEO::analyze_post($savedId);
                $seoScore = (int) ($auditRes['score'] ?? 0);
                update_post_meta($savedId, '_dfh_news_seo_score', $seoScore);
            }

            if ($status === 'publish' && class_exists('DFH_News_AI_Editor')) {
                $aiCfg = DFH_News_AI_Editor::get_settings();
                if (! empty($aiCfg['auto_purge_litespeed'])) {
                    DFH_News_AI_Editor::purge_cache_for_news([$savedId]);
                }
            }

            DFH_DB::audit($uid, 'admin.news.saved', 'news', $savedId, 'Lưu bản tin "' . $title . '" (' . $status . ', SEO: ' . $seoScore . '/100)');
            $noticeMsg = $publishGuarded
                ? 'Đã lưu Bản nháp #' . $savedId . ' (Điểm SEO: ' . $seoScore . '/100). Vui lòng xem trước và bấm "Kiểm Tra & Xác Nhận Xuất Bản" để đăng bài.'
                : 'Đã lưu bản tin "' . $title . '" (' . ($status === 'publish' ? 'Đã xuất bản' : 'Bản nháp') . ' · Điểm SEO: ' . $seoScore . '/100) thành công.';
            set_transient('dfh_admin_notice_' . $uid, $noticeMsg, 60);
            if ($publishGuarded || ! empty($_POST['save_and_continue_edit'])) {
                wp_safe_redirect(add_query_arg('edit_news', $savedId, $baseUrl));
            } else {
                wp_safe_redirect($baseUrl);
            }
            exit;
        }

        if ($action === 'toggle_status') {
            $pid = (int) ($_POST['post_id'] ?? 0);
            $target = sanitize_key((string) ($_POST['target_status'] ?? 'publish'));
            if ($pid > 0 && in_array($target, ['publish', 'draft', 'private'], true)) {
                wp_update_post(['ID' => $pid, 'post_status' => $target]);
                if ($target === 'publish' && class_exists('DFH_News_AI_Editor')) {
                    $aiCfg = DFH_News_AI_Editor::get_settings();
                    if (! empty($aiCfg['auto_purge_litespeed'])) {
                        DFH_News_AI_Editor::purge_cache_for_news([$pid]);
                    }
                }
                DFH_DB::audit($uid, 'admin.news.status', 'news', $pid, 'Chuyển trạng thái sang ' . $target);
                set_transient('dfh_admin_notice_' . $uid, 'Đã cập nhật trạng thái bản tin #' . $pid . '.', 60);
            }
            $backTab = sanitize_key((string) ($_POST['return_tab'] ?? 'list'));
            wp_safe_redirect($backTab === 'ai_editor' ? add_query_arg('news_tab', 'ai_editor', $baseUrl) : $baseUrl);
            exit;
        }

        if ($action === 'toggle_featured') {
            $pid = (int) ($_POST['post_id'] ?? 0);
            if ($pid > 0) {
                $cur = get_post_meta($pid, '_dfh_news_featured', true) === '1';
                update_post_meta($pid, '_dfh_news_featured', $cur ? '0' : '1');
                set_transient('dfh_admin_notice_' . $uid, $cur ? 'Đã bỏ ghim bản tin nổi bật.' : 'Đã ghim bản tin nổi bật.', 60);
            }
            wp_safe_redirect($baseUrl);
            exit;
        }

        if ($action === 'delete_news') {
            $pid = (int) ($_POST['post_id'] ?? 0);
            if ($pid > 0 && get_post_type($pid) === self::CPT) {
                wp_trash_post($pid);
                DFH_DB::audit($uid, 'admin.news.deleted', 'news', $pid, 'Chuyển bản tin vào thùng rác');
                set_transient('dfh_admin_notice_' . $uid, 'Đã xóa (chuyển vào thùng rác) bản tin #' . $pid . '.', 60);
            }
            wp_safe_redirect($baseUrl);
            exit;
        }

        if ($action === 'publish_all_drafts') {
            $drafts = get_posts([
                'post_type' => self::CPT,
                'post_status' => 'draft',
                'posts_per_page' => 100,
                'fields' => 'ids',
            ]);
            $cnt = 0;
            $pubIds = [];
            foreach ($drafts as $did) {
                wp_update_post(['ID' => (int) $did, 'post_status' => 'publish']);
                $pubIds[] = (int) $did;
                $cnt++;
            }
            if ($cnt > 0 && class_exists('DFH_News_AI_Editor')) {
                DFH_News_AI_Editor::purge_cache_for_news($pubIds);
            }
            DFH_DB::audit($uid, 'admin.news.publish_all_drafts', 'news', null, 'Xuất bản hàng loạt ' . $cnt . ' bản nháp');
            set_transient('dfh_admin_notice_' . $uid, 'Đã xuất bản ' . $cnt . ' bản tin nháp lên trang /ban-tin/, Trang chủ và làm mới LiteSpeed Cache.', 60);
            wp_safe_redirect($baseUrl);
            exit;
        }

        if ($action === 'ai_generate_seo_topic' && class_exists('DFH_News_AI_Editor')) {
            $res = DFH_News_AI_Editor::generate_seo_draft_from_topic($_POST, $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 90);
            if (! empty($res['post_id'])) {
                wp_safe_redirect(add_query_arg('edit_news', (int) $res['post_id'], $baseUrl));
                exit;
            }
            wp_safe_redirect(add_query_arg('news_tab', 'ai_editor', $baseUrl));
            exit;
        }

        if ($action === 'ai_generate_from_urls' && class_exists('DFH_News_AI_Editor')) {
            $res = DFH_News_AI_Editor::generate_drafts_from_urls($_POST, $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 90);
            if (! empty($res['created_ids']) && count($res['created_ids']) === 1) {
                wp_safe_redirect(add_query_arg('edit_news', (int) $res['created_ids'][0], $baseUrl));
                exit;
            }
            wp_safe_redirect(add_query_arg('news_tab', 'ai_editor', $baseUrl));
            exit;
        }

        if ($action === 'ai_save_settings' && class_exists('DFH_News_AI_Editor')) {
            $res = DFH_News_AI_Editor::save_settings_from_admin($_POST, $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(add_query_arg('news_tab', 'ai_editor', $baseUrl));
            exit;
        }

        if ($action === 'ai_test_gemini' && class_exists('DFH_News_AI_Editor')) {
            $res = DFH_News_AI_Editor::test_gemini_connection();
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(add_query_arg('news_tab', 'ai_editor', $baseUrl));
            exit;
        }

        if ($action === 'news_purge_cache' && class_exists('DFH_News_AI_Editor')) {
            DFH_News_AI_Editor::purge_cache_for_news();
            set_transient('dfh_admin_notice_' . $uid, 'Đã gửi lệnh làm mới bộ nhớ đệm LiteSpeed Cache cho Trang chủ, trang /ban-tin/ và XML Sitemap.', 60);
            wp_safe_redirect(add_query_arg('news_tab', 'ai_editor', $baseUrl));
            exit;
        }

        if ($action === 'auto_save_settings' && class_exists('DFH_News_Auto_Publisher')) {
            $res = DFH_News_Auto_Publisher::save_settings_from_admin($_POST, $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 60);
            wp_safe_redirect(add_query_arg('news_tab', 'auto_seo', $baseUrl));
            exit;
        }

        if ($action === 'auto_run_now' && class_exists('DFH_News_Auto_Publisher')) {
            $res = DFH_News_Auto_Publisher::publish_one_auto_article(true, 'admin_manual_test', $uid);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 90);
            wp_safe_redirect(add_query_arg('news_tab', 'auto_seo', $baseUrl));
            exit;
        }

        if ($action === 'auto_scan_sources' && class_exists('DFH_News_Auto_Publisher')) {
            $found = DFH_News_Auto_Publisher::discover_verified_news(DFH_News_Auto_Publisher::get_settings());
            set_transient('dfh_news_auto_preview_sources_' . $uid, $found, 300);
            set_transient('dfh_admin_notice_' . $uid, 'Đã quét nguồn tin Delta Force xác thực: tìm thấy ' . count($found) . ' tin mới hợp lệ.', 60);
            wp_safe_redirect(add_query_arg('news_tab', 'auto_seo', $baseUrl));
            exit;
        }

        if ($action === 'auto_rotate_token' && class_exists('DFH_News_Auto_Publisher')) {
            DFH_News_Auto_Publisher::rotate_cron_token($uid);
            set_transient('dfh_admin_notice_' . $uid, 'Đã tạo lại token bảo mật mới cho Cron Job Hosting TENTEN. Hãy sao chép lệnh Cron mới ở bên dưới.', 60);
            wp_safe_redirect(add_query_arg('news_tab', 'auto_seo', $baseUrl));
            exit;
        }

        if ($action === 'auto_refresh_covers' && class_exists('DFH_News_Auto_Publisher')) {
            $res = DFH_News_Auto_Publisher::refresh_missing_covers_from_official(false, 40);
            set_transient('dfh_admin_notice_' . $uid, $res['message'], 90);
            wp_safe_redirect(add_query_arg('news_tab', 'auto_seo', $baseUrl));
            exit;
        }
    }

    public static function render_admin_page(): void
    {
        if (! current_user_can('manage_options') && ! current_user_can('dfh_manage_hub')) {
            wp_die('Bạn không có quyền truy cập trang này (403).');
        }

        $baseUrl = admin_url('admin.php?page=dfh-news');
        $editId = (int) ($_GET['edit_news'] ?? 0);
        $isNew = ! empty($_GET['new_news']);
        $newsTab = sanitize_key((string) ($_GET['news_tab'] ?? 'list'));

        echo '<div class="wrap">';
        echo '<h1 style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;"><span>Delta Force Hub — Quản Lý Bản Tin Chuẩn SEO</span><span style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        echo '<a href="' . esc_url(add_query_arg('new_news', '1', $baseUrl)) . '" class="button button-primary">+ Viết Bài Chuẩn SEO</a>';
        echo '<a href="' . esc_url(add_query_arg('news_tab', 'auto_seo', $baseUrl)) . '" class="button" style="border-color:#0284c7;color:#0284c7;">🤖 Tự Động Đăng Bản Tin (08:00 &amp; 16:00)</a>';
        echo '<a href="' . esc_url(add_query_arg('news_tab', 'ai_editor', $baseUrl)) . '" class="button" style="border-color:#15803d;color:#15803d;">✨ Tạo Bài SEO Bằng AI / Nguồn</a>';
        echo '<a href="' . esc_url(admin_url('edit-tags.php?taxonomy=' . self::TAX_CAT . '&post_type=' . self::CPT)) . '" class="button">Quản Lý Danh Mục</a>';
        echo '<a href="' . esc_url(admin_url('edit-tags.php?taxonomy=' . self::TAX_TAG . '&post_type=' . self::CPT)) . '" class="button">Quản Lý Thẻ</a>';
        echo '<a href="' . esc_url(self::news_portal_url()) . '" target="_blank" class="button">Xem Trang /ban-tin/ ↗</a>';
        echo '</span></h1>';

        $uid = get_current_user_id();
        $notice = get_transient('dfh_admin_notice_' . $uid);
        if ($notice) {
            delete_transient('dfh_admin_notice_' . $uid);
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html((string) $notice) . '</p></div>';
        }

        if ($isNew || $editId > 0) {
            self::render_admin_editor_form($editId, $baseUrl);
            echo '</div>';

            return;
        }

        echo '<h2 class="nav-tab-wrapper" style="margin-bottom:14px;">';
        echo '<a href="' . esc_url($baseUrl) . '" class="nav-tab ' . ($newsTab !== 'ai_editor' && $newsTab !== 'auto_seo' ? 'nav-tab-active' : '') . '">Danh Sách Bản Tin</a>';
        echo '<a href="' . esc_url(add_query_arg('news_tab', 'auto_seo', $baseUrl)) . '" class="nav-tab ' . ($newsTab === 'auto_seo' ? 'nav-tab-active' : '') . '">🤖 Tự Động Đăng Bản Tin (08:00 &amp; 16:00)</a>';
        echo '<a href="' . esc_url(add_query_arg('news_tab', 'ai_editor', $baseUrl)) . '" class="nav-tab ' . ($newsTab === 'ai_editor' ? 'nav-tab-active' : '') . '">✨ Tạo Bài Viết Chuẩn SEO (Thủ Công / Nguồn)</a>';
        echo '</h2>';

        if ($newsTab === 'auto_seo' && class_exists('DFH_News_Auto_Publisher')) {
            DFH_News_Auto_Publisher::render_admin_auto_tab($baseUrl);
            echo '</div>';

            return;
        }

        if ($newsTab === 'ai_editor' && class_exists('DFH_News_AI_Editor')) {
            DFH_News_AI_Editor::render_admin_ai_editor_tab($baseUrl);
            echo '</div>';

            return;
        }

        // Thống kê tổng quan bản tin
        $counts = wp_count_posts(self::CPT);
        $pubCnt = (int) ($counts->publish ?? 0);
        $draftCnt = (int) ($counts->draft ?? 0);
        $futureCnt = (int) ($counts->future ?? 0);
        $privCnt = (int) ($counts->private ?? 0);
        $totalCnt = $pubCnt + $draftCnt + $futureCnt + $privCnt;

        global $wpdb;
        $totalViews = (int) $wpdb->get_var(
            "SELECT COALESCE(SUM(CAST(pm.meta_value AS UNSIGNED)), 0)
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE p.post_type = '" . self::CPT . "' AND pm.meta_key = '_dfh_news_views'"
        );
        $featuredCnt = (int) $wpdb->get_var(
            "SELECT COUNT(*)
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE p.post_type = '" . self::CPT . "' AND p.post_status IN ('publish','draft','future','private') AND pm.meta_key = '_dfh_news_featured' AND pm.meta_value = '1'"
        );

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:10px;margin:14px 0;">';
        foreach ([
            ['Tổng Bản Tin', $totalCnt, '#0f172a'],
            ['Đã Xuất Bản', $pubCnt, '#15803d'],
            ['Bản Nháp', $draftCnt, '#d97706'],
            ['Hẹn Giờ Đăng', $futureCnt, '#2563eb'],
            ['Đang Ẩn', $privCnt, '#64748b'],
            ['Ghim Nổi Bật', $featuredCnt, '#84cc16'],
            ['Tổng Lượt Xem', number_format($totalViews), '#7c3aed'],
        ] as $card) {
            echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid ' . esc_attr($card[2]) . ';padding:11px;"><div style="font-size:11px;color:#646970;text-transform:uppercase;">' . esc_html($card[0]) . '</div><div style="font-size:20px;font-weight:700;margin-top:3px;">' . esc_html((string) $card[1]) . '</div></div>';
        }
        echo '</div>';

        // Thanh thao tác nhanh: Tạo bài viết chuẩn SEO (Chủ đề / Đường dẫn nguồn) + kiểm duyệt trước khi đăng
        echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #15803d;padding:12px;margin:12px 0;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">';
        echo '<div><strong>Tạo bài viết chuẩn SEO Delta Force:</strong> Tạo bài theo chủ đề/từ khóa hoặc từ đường dẫn nguồn chính thức — tích hợp kiểm tra chính tả, từ khóa, liên kết, ảnh WebP/ALT, trùng lặp &amp; Schema JSON-LD. Mọi bài đều lưu <strong>Bản nháp</strong> và chỉ đăng khi Admin xác nhận.</div>';
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;">';
        echo '<a href="' . esc_url(add_query_arg('news_tab', 'ai_editor', $baseUrl)) . '" class="button button-primary" style="background:#15803d;border-color:#15803d;">✨ Tạo Bài Chuẩn SEO</a>';
        echo '<a href="' . esc_url(add_query_arg('new_news', '1', $baseUrl)) . '" class="button">+ Tự Viết Bài Mới</a>';
        if ($draftCnt > 0) {
            echo '<form method="POST" style="margin:0;" onsubmit="return confirm(\'Bạn đã kiểm tra kỹ và xác nhận xuất bản toàn bộ ' . (int) $draftCnt . ' bản tin nháp lên trang /ban-tin/?\');">';
            wp_nonce_field('dfh_news_admin_publish_all_drafts', '_dfh_news_nonce');
            echo '<input type="hidden" name="dfh_news_admin_action" value="publish_all_drafts">';
            echo '<button type="submit" class="button">✔ Xuất Bản Nháp (' . (int) $draftCnt . ')</button></form>';
        }
        echo '</div></div>';

        // Bộ lọc & Tìm kiếm
        $fSearch = sanitize_text_field(wp_unslash((string) ($_GET['s_news'] ?? '')));
        $fStatus = sanitize_key((string) ($_GET['f_status'] ?? 'all'));
        $fCat = sanitize_title((string) ($_GET['f_cat'] ?? ''));
        $fFeat = sanitize_key((string) ($_GET['f_feat'] ?? ''));
        $fOrigin = sanitize_key((string) ($_GET['f_origin'] ?? ''));

        $cats = get_terms(['taxonomy' => self::TAX_CAT, 'hide_empty' => false]);
        if (is_wp_error($cats)) {
            $cats = [];
        }

        echo '<form method="GET" style="background:#fff;border:1px solid #dcdcde;padding:12px;margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        echo '<input type="hidden" name="page" value="dfh-news">';
        echo '<input type="text" name="s_news" value="' . esc_attr($fSearch) . '" placeholder="Tìm tiêu đề, nội dung..." style="width:220px;">';
        echo '<select name="f_status"><option value="all">-- Tất cả trạng thái --</option>';
        foreach (['publish' => 'Đã xuất bản', 'draft' => 'Bản nháp', 'future' => 'Hẹn giờ đăng', 'private' => 'Đang ẩn'] as $sk => $sl) {
            echo '<option value="' . esc_attr($sk) . '" ' . selected($fStatus, $sk, false) . '>' . esc_html($sl) . '</option>';
        }
        echo '</select>';
        echo '<select name="f_cat"><option value="">-- Tất cả danh mục --</option>';
        foreach ($cats as $c) {
            echo '<option value="' . esc_attr($c->slug) . '" ' . selected($fCat, $c->slug, false) . '>' . esc_html($c->name) . '</option>';
        }
        echo '</select>';
        echo '<select name="f_origin"><option value="">-- Tất cả nguồn bài --</option><option value="auto_seo" ' . selected($fOrigin, 'auto_seo', false) . '>Tự động viết &amp; đăng SEO AI</option><option value="ai_editor" ' . selected($fOrigin, 'ai_editor', false) . '>Tạo bằng Trợ lý SEO / AI</option><option value="manual" ' . selected($fOrigin, 'manual', false) . '>Biên tập thủ công</option></select>';
        echo '<select name="f_feat"><option value="">-- Nổi bật --</option><option value="1" ' . selected($fFeat, '1', false) . '>Đang ghim nổi bật</option></select>';
        echo '<button class="button button-primary">Lọc</button>';
        echo '<a href="' . esc_url($baseUrl) . '" class="button">Đặt lại</a>';
        echo '</form>';

        $qArgs = [
            'post_type' => self::CPT,
            'post_status' => $fStatus === 'all' ? ['publish', 'draft', 'future', 'private'] : [$fStatus],
            'posts_per_page' => 60,
            'orderby' => 'date',
            'order' => 'DESC',
        ];
        if ($fSearch !== '') {
            $qArgs['s'] = $fSearch;
        }
        if ($fCat !== '') {
            $qArgs['tax_query'] = [[
                'taxonomy' => self::TAX_CAT,
                'field' => 'slug',
                'terms' => $fCat,
            ]];
        }
        $metaQuery = [];
        if ($fFeat === '1') {
            $metaQuery[] = ['key' => '_dfh_news_featured', 'value' => '1'];
        }
        if ($fOrigin === 'auto_seo') {
            $metaQuery[] = ['key' => '_dfh_news_origin_type', 'value' => 'auto_seo'];
        } elseif ($fOrigin === 'ai_editor') {
            $metaQuery[] = ['key' => '_dfh_news_origin_type', 'value' => 'ai_editor'];
        } elseif ($fOrigin === 'manual') {
            $metaQuery[] = ['key' => '_dfh_news_origin_type', 'compare' => 'NOT EXISTS'];
        }
        if (! empty($metaQuery)) {
            $qArgs['meta_query'] = $metaQuery;
        }
        $posts = get_posts($qArgs);

        echo '<table class="widefat striped"><thead><tr><th style="width:68px;">Ảnh</th><th>Tiêu Đề / Từ Khóa / Đường Dẫn SEO</th><th>Danh Mục &amp; Thẻ</th><th style="width:105px;">SEO &amp; Schema</th><th>Trạng Thái</th><th>Lượt Xem</th><th>Ngày Đăng / Cập Nhật</th><th style="min-width:250px;">Thao Tác</th></tr></thead><tbody>';
        foreach ($posts as $p) {
            $pid = (int) $p->ID;
            $cover = self::get_cover_url($pid, 'thumbnail');
            $pCats = wp_get_post_terms($pid, self::TAX_CAT, ['fields' => 'names']);
            $pTags = wp_get_post_terms($pid, self::TAX_TAG, ['fields' => 'names']);
            $isFeat = get_post_meta($pid, '_dfh_news_featured', true) === '1';
            $originType = (string) get_post_meta($pid, '_dfh_news_origin_type', true);
            $originBadge = match ($originType) {
                'auto_seo' => ' <span style="background:#7c3aed;color:#fff;font-size:10px;padding:1px 5px;font-weight:700;">TỰ ĐỘNG AI</span>',
                'ai_editor' => ' <span style="background:#0284c7;color:#fff;font-size:10px;padding:1px 5px;font-weight:700;">SEO AI</span>',
                default => '',
            };
            $srcName = (string) get_post_meta($pid, '_dfh_news_source_name', true);
            $focusKw = trim((string) get_post_meta($pid, '_dfh_news_focus_keyword', true));
            $schemaType = class_exists('DFH_News_SEO') ? DFH_News_SEO::get_schema_type($pid) : 'NewsArticle';
            $savedScore = get_post_meta($pid, '_dfh_news_seo_score', true);
            $seoScore = ($savedScore !== '' && is_numeric($savedScore))
                ? (int) $savedScore
                : (class_exists('DFH_News_SEO') ? (int) (DFH_News_SEO::analyze_post($pid)['score'] ?? 0) : 0);
            $scoreColor = $seoScore >= 85 ? '#15803d' : ($seoScore >= 65 ? '#d97706' : '#b91c1c');
            $views = self::get_views($pid);
            $stMap = [
                'publish' => ['Đã xuất bản', '#15803d'],
                'draft' => ['Bản nháp', '#d97706'],
                'future' => ['Hẹn giờ đăng', '#2563eb'],
                'private' => ['Đang ẩn', '#64748b'],
            ];
            $stInfo = $stMap[(string) $p->post_status] ?? [(string) $p->post_status, '#334155'];
            $editUrl = add_query_arg('edit_news', $pid, $baseUrl);
            $wpEditUrl = get_edit_post_link($pid);
            $viewUrl = $p->post_status === 'publish' ? get_permalink($pid) : get_preview_post_link($pid);

            echo '<tr>';
            echo '<td><img src="' . esc_url($cover) . '" alt="" style="width:60px;height:40px;object-fit:cover;border:1px solid #cbd5e1;"></td>';
            echo '<td><strong><a href="' . esc_url($editUrl) . '">' . esc_html(get_the_title($pid)) . '</a></strong>' . ($isFeat ? ' <span style="background:#84cc16;color:#0b0e14;font-size:10px;padding:1px 5px;font-weight:700;">NỔI BẬT</span>' : '') . $originBadge . '<br><small style="color:#646970;">/ban-tin/' . esc_html((string) $p->post_name) . '/' . ($focusKw !== '' ? ' · KW: <em>' . esc_html($focusKw) . '</em>' : '') . ($srcName !== '' ? ' · Nguồn: ' . esc_html($srcName) : '') . '</small></td>';
            echo '<td><strong>' . esc_html(is_array($pCats) ? implode(', ', $pCats) : '—') . '</strong><br><small style="color:#646970;">' . esc_html(is_array($pTags) && ! empty($pTags) ? ('#' . implode(' #', array_slice($pTags, 0, 4))) : '—') . '</small></td>';
            echo '<td><span style="display:inline-block;padding:2px 7px;border-radius:3px;color:#fff;font-size:11px;font-weight:700;background:' . esc_attr($scoreColor) . ';">' . $seoScore . '/100</span><br><small style="color:#646970;">' . esc_html($schemaType) . '</small></td>';
            echo '<td><span style="display:inline-block;padding:2px 8px;border-radius:3px;color:#fff;font-size:11px;font-weight:700;background:' . esc_attr($stInfo[1]) . ';">' . esc_html($stInfo[0]) . '</span></td>';
            echo '<td><strong>' . number_format($views) . '</strong></td>';
            echo '<td>' . esc_html(get_the_date('d/m/Y H:i', $pid)) . '<br><small style="color:#646970;">Sửa: ' . esc_html(get_the_modified_date('d/m/Y', $pid)) . '</small></td>';
            echo '<td><div style="display:flex;gap:4px;flex-wrap:wrap;align-items:center;">';
            echo '<a href="' . esc_url($editUrl) . '" class="button button-small button-primary">Sửa &amp; SEO</a>';
            if ($wpEditUrl) {
                echo '<a href="' . esc_url($wpEditUrl) . '" class="button button-small" title="Mở trong trình soạn thảo WordPress">WP Editor</a>';
            }
            if ($viewUrl) {
                echo '<a href="' . esc_url((string) $viewUrl) . '" target="_blank" class="button button-small">' . ($p->post_status === 'publish' ? 'Xem' : 'Xem thử') . '</a>';
            }
            // Xuất bản (có hộp thoại xác nhận) / Ẩn nhanh
            $pubConfirmAttr = $p->post_status !== 'publish'
                ? ' onsubmit="return confirm(\'Xác nhận xuất bản bản tin #' . $pid . ' (Điểm SEO: ' . $seoScore . '/100) lên website?\');"'
                : '';
            echo '<form method="POST" style="margin:0;"' . $pubConfirmAttr . '>';
            wp_nonce_field('dfh_news_admin_toggle_status', '_dfh_news_nonce');
            echo '<input type="hidden" name="dfh_news_admin_action" value="toggle_status"><input type="hidden" name="post_id" value="' . $pid . '">';
            if ($p->post_status !== 'publish') {
                echo '<input type="hidden" name="target_status" value="publish"><button class="button button-small" style="color:#15803d;border-color:#15803d;">Xuất bản</button>';
            } else {
                echo '<input type="hidden" name="target_status" value="private"><button class="button button-small">Ẩn</button>';
            }
            echo '</form>';
            // Ghim nổi bật
            echo '<form method="POST" style="margin:0;">';
            wp_nonce_field('dfh_news_admin_toggle_featured', '_dfh_news_nonce');
            echo '<input type="hidden" name="dfh_news_admin_action" value="toggle_featured"><input type="hidden" name="post_id" value="' . $pid . '">';
            echo '<button class="button button-small">' . ($isFeat ? 'Bỏ ghim' : 'Ghim') . '</button></form>';
            // Xóa
            echo '<form method="POST" style="margin:0;" onsubmit="return confirm(\'Xóa bản tin này (chuyển vào thùng rác)?\');">';
            wp_nonce_field('dfh_news_admin_delete_news', '_dfh_news_nonce');
            echo '<input type="hidden" name="dfh_news_admin_action" value="delete_news"><input type="hidden" name="post_id" value="' . $pid . '">';
            echo '<button class="button button-small" style="color:#b91c1c;border-color:#dc2626;">Xóa</button></form>';
            echo '</div></td></tr>';
        }
        if (empty($posts)) {
            echo '<tr><td colspan="8">Không tìm thấy bản tin nào.</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private static function render_admin_editor_form(int $postId, string $baseUrl): void
    {
        $post = $postId > 0 ? get_post($postId) : null;
        $title = $post ? (string) $post->post_title : '';
        $slug = $post ? (string) $post->post_name : '';
        $excerpt = $post ? (string) $post->post_excerpt : '';
        $content = $post ? (string) $post->post_content : '';
        $status = $post ? (string) $post->post_status : 'draft';
        $schedVal = ($post && $post->post_date) ? str_replace(' ', 'T', substr((string) $post->post_date, 0, 16)) : wp_date('Y-m-d\TH:i', time() + 3600);
        $thumbId = $post ? (int) get_post_thumbnail_id($postId) : 0;
        $coverPreview = $post ? self::get_cover_url($postId, 'medium') : '';
        $selCats = $post ? wp_get_post_terms($postId, self::TAX_CAT, ['fields' => 'ids']) : [];
        if (is_wp_error($selCats)) {
            $selCats = [];
        }
        $tagNames = $post ? wp_get_post_terms($postId, self::TAX_TAG, ['fields' => 'names']) : [];
        $tagsStr = is_array($tagNames) ? implode(', ', $tagNames) : '';
        $isFeat = $post && get_post_meta($postId, '_dfh_news_featured', true) === '1';
        $sourceName = $post ? (string) get_post_meta($postId, '_dfh_news_source_name', true) : 'Trang chủ chính thức Delta Force (playdeltaforce.com)';
        $sourceUrl = $post ? (string) get_post_meta($postId, '_dfh_news_source_url', true) : 'https://www.playdeltaforce.com/';
        $relSvc = $post ? (string) get_post_meta($postId, '_dfh_news_related_service', true) : 'keo-lao-ban';
        $focusKw = $post ? (string) get_post_meta($postId, '_dfh_news_focus_keyword', true) : '';
        $secKw = $post ? (string) get_post_meta($postId, '_dfh_news_secondary_keywords', true) : '';
        $coverAlt = $post && class_exists('DFH_News_SEO') ? DFH_News_SEO::get_cover_alt($postId) : '';
        $schemaType = $post && class_exists('DFH_News_SEO') ? DFH_News_SEO::get_schema_type($postId) : 'NewsArticle';
        $seoTitle = $post ? (string) get_post_meta($postId, '_dfh_news_seo_title', true) : '';
        $seoDesc = $post ? (string) get_post_meta($postId, '_dfh_news_seo_desc', true) : '';
        $seoKw = $post ? (string) get_post_meta($postId, '_dfh_news_seo_keywords', true) : '';

        $allCats = get_terms(['taxonomy' => self::TAX_CAT, 'hide_empty' => false]);
        if (is_wp_error($allCats)) {
            $allCats = [];
        }

        $imgDiag = class_exists('DFH_News_SEO') ? DFH_News_SEO::get_image_diagnostics($thumbId, $postId) : null;
        $initialAudit = class_exists('DFH_News_SEO')
            ? DFH_News_SEO::analyze_article([
                'post_id' => $postId,
                'title' => $title,
                'slug' => $slug,
                'excerpt' => $excerpt,
                'content' => $content,
                'seo_title' => $seoTitle,
                'seo_desc' => $seoDesc,
                'focus_keyword' => $focusKw,
                'secondary_keywords' => $secKw,
                'cover_alt' => $coverAlt,
                'thumbnail_id' => $thumbId,
                'source_url' => $sourceUrl,
                'schema_type' => $schemaType,
                'cat_ids' => $selCats,
                'tags' => $tagsStr,
            ])
            : null;
        $internalLinks = class_exists('DFH_News_SEO') ? DFH_News_SEO::get_internal_link_suggestions($postId) : ['services' => [], 'articles' => []];
        $seoAjaxNonce = wp_create_nonce('dfh_news_seo_tools');
        $siteOrigin = untrailingslashit(home_url('/'));

        $previewUrl = ($postId > 0 && $post) ? ($post->post_status === 'publish' ? get_permalink($postId) : get_preview_post_link($postId)) : '';
        echo '<p style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        echo '<a href="' . esc_url($baseUrl) . '" class="button">← Quay lại danh sách Bản tin</a>';
        echo '<a href="' . esc_url(add_query_arg('news_tab', 'ai_editor', $baseUrl)) . '" class="button" style="border-color:#15803d;color:#15803d;">✨ Tạo Bài SEO Bằng AI / Nguồn</a>';
        echo '<button type="button" id="dfh-open-live-preview" class="button" style="border-color:#7c3aed;color:#7c3aed;">👁 Xem Trước Bài Viết Ngay</button>';
        if ($previewUrl) {
            echo '<a href="' . esc_url((string) $previewUrl) . '" target="_blank" class="button" style="border-color:#0284c7;color:#0284c7;">🌐 ' . ($post && $post->post_status === 'publish' ? 'Xem trên Website ↗' : 'Xem thử trên Website ↗') . '</a>';
        }
        echo '</p>';

        echo '<style>
            .dfh-seo-editor-grid{display:grid;grid-template-columns:minmax(0,1fr) 370px;gap:18px;align-items:start;max-width:1420px;}
            @media(max-width:1120px){.dfh-seo-editor-grid{grid-template-columns:1fr;}}
            .dfh-seo-panel{background:#fff;border:1px solid #dcdcde;padding:16px;position:sticky;top:40px;}
            .dfh-seo-check-item{padding:8px 10px;border-left:3px solid #cbd5e1;background:#f8fafc;margin-bottom:7px;font-size:12.5px;line-height:1.45;}
            .dfh-seo-check-item.is-pass{border-left-color:#15803d;background:#f0fdf4;}
            .dfh-seo-check-item.is-warn{border-left-color:#d97706;background:#fffbeb;}
            .dfh-seo-check-item.is-fail{border-left-color:#dc2626;background:#fef2f2;}
            .dfh-serp-box{background:#fff;border:1px solid #e2e8f0;border-radius:6px;padding:12px 14px;margin-top:8px;max-width:640px;}
            .dfh-serp-url{color:#15803d;font-size:12px;margin-bottom:2px;word-break:break-all;}
            .dfh-serp-title{color:#1a0dab;font-size:17px;font-weight:600;line-height:1.3;margin-bottom:4px;}
            .dfh-serp-desc{color:#475569;font-size:13px;line-height:1.45;}
            .dfh-modal-backdrop{display:none;position:fixed;inset:0;background:rgba(15,23,42,.72);z-index:100100;overflow:auto;padding:28px 16px;}
            .dfh-modal-backdrop.is-open{display:block;}
            .dfh-modal-card{background:#fff;max-width:860px;margin:0 auto;border-radius:6px;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,.35);}
            .dfh-modal-head{background:#0f172a;color:#f8fafc;padding:14px 18px;display:flex;justify-content:space-between;align-items:center;}
            .dfh-modal-body{padding:20px;max-height:74vh;overflow:auto;}
            .dfh-modal-foot{background:#f8fafc;border-top:1px solid #e2e8f0;padding:12px 18px;display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;}
        </style>';

        echo '<div class="dfh-seo-editor-grid">';

        // CỘT TRÁI: TRÌNH SOẠN THẢO BÀI VIẾT & CẤU HÌNH SEO
        echo '<form method="POST" id="dfh-news-editor-form" style="background:#fff;border:1px solid #dcdcde;padding:20px;">';
        wp_nonce_field('dfh_news_admin_save_news', '_dfh_news_nonce');
        echo '<input type="hidden" name="dfh_news_admin_action" value="save_news">';
        echo '<input type="hidden" name="post_id" id="dfh-ed-post-id" value="' . (int) $postId . '">';
        echo '<input type="hidden" name="confirm_publish" id="dfh-ed-confirm-publish" value="' . ($status === 'publish' ? '1' : '0') . '">';
        echo '<h2 style="margin-top:0;">' . ($postId > 0 ? 'Chỉnh Sửa &amp; Tối Ưu SEO Bản Tin #' . $postId : 'Viết Bài Chuẩn SEO Delta Force Mới') . '</h2>';

        echo '<table class="form-table">';
        echo '<tr><th>Tiêu đề bài viết (H1) *</th><td><input type="text" name="post_title" id="dfh-ed-title" required value="' . esc_attr($title) . '" class="large-text" placeholder="VD: Hướng dẫn đi Operations Zero Dam an toàn cho người mới Delta Force"></td></tr>';

        echo '<tr><th>Đường dẫn URL (Slug)</th><td>';
        echo '<code>' . esc_html($siteOrigin) . '/ban-tin/</code> ';
        echo '<input type="text" name="post_name" id="dfh-ed-slug" value="' . esc_attr($slug) . '" placeholder="duong-dan-ngan-gon-khong-dau" class="regular-text"> <code>/</code> ';
        echo '<button type="button" id="dfh-btn-make-slug" class="button button-small">Tạo Slug không dấu</button>';
        echo '<p class="description">URL ngắn gọn, không dấu, chứa từ khóa chính (tối ưu dưới 75 ký tự).</p>';
        echo '</td></tr>';

        echo '<tr><th>Từ khóa SEO *</th><td>';
        echo '<label style="display:block;font-weight:600;margin-bottom:3px;">Từ khóa chính (Focus Keyword)</label>';
        echo '<input type="text" name="focus_keyword" id="dfh-ed-focus-kw" value="' . esc_attr($focusKw) . '" class="regular-text" style="min-width:360px;margin-bottom:8px;" placeholder="VD: hướng dẫn Zero Dam Delta Force">';
        echo '<label style="display:block;font-weight:600;margin-bottom:3px;">Từ khóa phụ (phân cách bằng dấu phẩy)</label>';
        echo '<input type="text" name="secondary_keywords" id="dfh-ed-sec-kw" value="' . esc_attr($secKw) . '" class="large-text" placeholder="VD: bản đồ Zero Dam, Operations Delta Force, mẹo trích xuất an toàn">';
        echo '</td></tr>';

        echo '<tr><th>Mô tả ngắn (Excerpt)</th><td><textarea name="post_excerpt" id="dfh-ed-excerpt" rows="2" class="large-text" placeholder="Tóm tắt ngắn gọn nội dung chính hiển thị trên thẻ bài viết...">' . esc_textarea($excerpt) . '</textarea></td></tr>';

        echo '<tr><th>Nội dung chi tiết<br><small style="font-weight:400;color:#64748b;">Mở bài · H2/H3 · Kết luận</small></th><td>';
        // Thanh hỗ trợ chèn nhanh liên kết nội bộ & khung H2/H3
        echo '<div style="background:#f8fafc;border:1px solid #cbd5e1;padding:8px 10px;margin-bottom:8px;display:flex;gap:6px;flex-wrap:wrap;align-items:center;">';
        echo '<strong style="font-size:12px;">Chèn nhanh:</strong>';
        echo '<select id="dfh-internal-link-picker" style="max-width:340px;">';
        echo '<option value="">-- Chọn liên kết nội bộ trên ngodinhvan.id.vn --</option>';
        echo '<optgroup label="Trang dịch vụ Delta Force TAC-COM">';
        foreach ($internalLinks['services'] as $sv) {
            echo '<option value="' . esc_attr($sv['url']) . '" data-anchor="' . esc_attr($sv['anchor']) . '">' . esc_html($sv['label']) . '</option>';
        }
        echo '</optgroup>';
        if (! empty($internalLinks['articles'])) {
            echo '<optgroup label="Bài viết đã xuất bản">';
            foreach ($internalLinks['articles'] as $ar) {
                echo '<option value="' . esc_attr($ar['url']) . '" data-anchor="' . esc_attr($ar['title']) . '">' . esc_html(mb_substr($ar['title'], 0, 68)) . '</option>';
            }
            echo '</optgroup>';
        }
        echo '</select>';
        echo '<button type="button" id="dfh-btn-insert-link" class="button button-small">+ Chèn liên kết nội bộ</button>';
        echo '<button type="button" id="dfh-btn-insert-outline" class="button button-small">+ Chèn khung H2/H3 chuẩn SEO</button>';
        echo '</div>';

        wp_editor($content, 'dfh_news_content_editor', [
            'textarea_name' => 'post_content',
            'textarea_rows' => 15,
            'media_buttons' => true,
        ]);
        echo '<p class="description">Chỉ dùng <strong>Tiêu đề 2 (H2)</strong> và <strong>Tiêu đề 3 (H3)</strong> bên trong nội dung (tiêu đề bài viết đã là H1 duy nhất). Mục lục tự động sinh từ H2/H3.</p></td></tr>';

        // Hình ảnh đại diện + Tối ưu WebP + ALT
        echo '<tr><th>Ảnh đại diện, WebP &amp; ALT</th><td class="dfh-news-thumb-field">';
        echo '<input type="hidden" name="thumbnail_id" id="dfh-ed-thumb-id" class="dfh-thumb-id" value="' . (int) $thumbId . '">';
        echo '<div style="margin-bottom:8px;"><img src="' . esc_url($coverPreview) . '" id="dfh-ed-thumb-preview" class="dfh-thumb-preview" style="max-width:300px;height:auto;border:1px solid #cbd5e1;' . ($coverPreview === '' ? 'display:none;' : '') . '"></div>';
        echo '<div id="dfh-ed-img-meta" style="font-size:12px;color:#475569;margin-bottom:8px;">';
        if (is_array($imgDiag) && $thumbId > 0) {
            echo 'Định dạng: <strong>' . esc_html(strtoupper($imgDiag['ext'] ?: 'IMG')) . '</strong> · Kích thước: <strong>' . (int) $imgDiag['width'] . '×' . (int) $imgDiag['height'] . 'px</strong> · Dung lượng: <strong>' . esc_html((string) $imgDiag['size_kb']) . ' KB</strong>';
            echo $imgDiag['is_webp_or_svg'] ? ' <span style="color:#15803d;font-weight:700;">✔ Chuẩn WebP/SVG</span>' : ' <span style="color:#d97706;font-weight:700;">⚠ Nên chuyển sang WebP</span>';
        } else {
            echo 'Đang dùng ảnh bìa mặc định theo chuyên mục (SVG nhẹ, hợp lệ bản quyền). Bạn có thể chọn ảnh riêng từ Thư viện Media và nén WebP.';
        }
        echo '</div>';
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px;">';
        echo '<button type="button" class="button dfh-news-media-pick">🖼 Chọn ảnh từ Thư viện Media</button>';
        echo '<button type="button" id="dfh-btn-opt-webp" class="button" style="border-color:#0284c7;color:#0284c7;">⚡ Tối ưu ảnh này sang WebP</button>';
        echo '<label><input type="checkbox" name="clear_thumbnail" value="1"> Dùng ảnh bìa mặc định theo chuyên mục</label>';
        echo '</div>';
        echo '<label style="display:block;font-weight:600;margin-bottom:3px;">Văn bản ALT mô tả ảnh đại diện (chứa từ khóa chính) *</label>';
        echo '<input type="text" name="cover_alt" id="dfh-ed-cover-alt" value="' . esc_attr($coverAlt) . '" class="large-text" placeholder="VD: Minh họa bản đồ Zero Dam chế độ Operations trong game Delta Force">';
        echo '<p class="description">Văn bản ALT được đồng bộ trực tiếp vào Media Library và hiển thị trên thẻ ảnh bài viết chuẩn SEO. Chỉ sử dụng ảnh chính thức, ảnh tự chụp hoặc ảnh có quyền sử dụng hợp lệ.</p>';
        echo '</td></tr>';

        echo '<tr><th>Danh mục bản tin *</th><td><div style="display:flex;flex-wrap:wrap;gap:12px;">';
        foreach ($allCats as $c) {
            echo '<label><input type="checkbox" name="news_cats[]" class="dfh-ed-cat-cb" value="' . (int) $c->term_id . '" ' . checked(in_array((int) $c->term_id, $selCats, true), true, false) . '> ' . esc_html($c->name) . '</label>';
        }
        echo '</div></td></tr>';

        echo '<tr><th>Thẻ bài viết (Tags)</th><td><input type="text" name="news_tags" id="dfh-ed-tags" value="' . esc_attr($tagsStr) . '" class="large-text" placeholder="Delta Force, Operations, Safe Box 3x3, Zero Dam"></td></tr>';

        echo '<tr><th>Loại dữ liệu Schema &amp; Dịch vụ</th><td>';
        echo 'Schema JSON-LD: <select name="schema_type" id="dfh-ed-schema" style="margin-right:12px;">';
        echo '<option value="NewsArticle" ' . selected($schemaType, 'NewsArticle', false) . '>NewsArticle (Tin tức / Cập nhật / Sự kiện)</option>';
        echo '<option value="Article" ' . selected($schemaType, 'Article', false) . '>Article (Bài viết chuyên sâu / Bản đồ / Operator)</option>';
        echo '<option value="HowTo" ' . selected($schemaType, 'HowTo', false) . '>HowTo (Hướng dẫn / Mẹo chơi / Safe Box — tự sinh HowToStep)</option>';
        echo '</select> ';
        echo 'Dịch vụ liên quan: <select name="related_service">';
        foreach (self::service_catalog_map() as $sk => $sm) {
            echo '<option value="' . esc_attr($sk) . '" ' . selected($relSvc, $sk, false) . '>' . esc_html($sm['label']) . '</option>';
        }
        echo '</select>';
        echo '</td></tr>';

        echo '<tr><th>Nguồn tham khảo</th><td>';
        echo '<input type="text" name="source_name" id="dfh-ed-source-name" value="' . esc_attr($sourceName) . '" class="large-text" placeholder="Tên nguồn tham khảo chính thức" style="margin-bottom:6px;">';
        echo '<input type="url" name="source_url" id="dfh-ed-source-url" value="' . esc_attr($sourceUrl) . '" class="large-text" placeholder="https://www.playdeltaforce.com/">';
        echo '</td></tr>';

        // Khối Meta SEO + Google SERP Preview
        echo '<tr><th>Tối ưu Meta SEO &amp; Google Preview</th><td>';
        echo '<label style="display:flex;justify-content:space-between;font-weight:600;margin-bottom:3px;max-width:640px;"><span>Tiêu đề SEO (Meta Title — chuẩn 50–65 ký tự)</span><span id="dfh-cnt-seo-title" style="font-weight:700;">0/65</span></label>';
        echo '<input type="text" name="seo_title" id="dfh-ed-seo-title" value="' . esc_attr($seoTitle) . '" class="large-text" placeholder="Tiêu đề SEO hấp dẫn chứa từ khóa chính..." style="margin-bottom:8px;">';
        echo '<label style="display:flex;justify-content:space-between;font-weight:600;margin-bottom:3px;max-width:640px;"><span>Meta Description (chuẩn 140–160 ký tự)</span><span id="dfh-cnt-seo-desc" style="font-weight:700;">0/160</span></label>';
        echo '<textarea name="seo_desc" id="dfh-ed-seo-desc" rows="2" class="large-text" placeholder="Mô tả ngắn gọn, hấp dẫn chứa từ khóa chính khoảng 140–160 ký tự..." style="margin-bottom:8px;">' . esc_textarea($seoDesc) . '</textarea>';
        echo '<input type="hidden" name="seo_keywords" value="' . esc_attr($seoKw) . '">';
        echo '<div class="dfh-serp-box">';
        echo '<div style="font-size:11px;color:#64748b;text-transform:uppercase;margin-bottom:4px;">Mô phỏng hiển thị trên Google Tìm kiếm</div>';
        echo '<div class="dfh-serp-url" id="dfh-serp-url">' . esc_html($siteOrigin . '/ban-tin/' . ($slug ?: 'duong-dan-bai-viet') . '/') . '</div>';
        echo '<div class="dfh-serp-title" id="dfh-serp-title">' . esc_html($seoTitle ?: ($title ?: 'Tiêu đề SEO bài viết Delta Force TAC-COM')) . '</div>';
        echo '<div class="dfh-serp-desc" id="dfh-serp-desc">' . esc_html($seoDesc ?: ($excerpt ?: 'Meta Description khoảng 140–160 ký tự sẽ hiển thị tại đây trên kết quả tìm kiếm Google.')) . '</div>';
        echo '</div>';
        echo '</td></tr>';

        echo '<tr><th>Trạng thái &amp; Hẹn giờ</th><td>';
        echo '<select name="post_status" id="dfh-news-status-sel">';
        foreach (['draft' => 'Lưu bản nháp (chờ duyệt)', 'publish' => 'Đã xuất bản (cần Admin xác nhận)', 'future' => 'Hẹn giờ đăng bài', 'private' => 'Ẩn bản tin (Riêng tư)'] as $sk => $sl) {
            echo '<option value="' . esc_attr($sk) . '" ' . selected($status, $sk, false) . '>' . esc_html($sl) . '</option>';
        }
        echo '</select> ';
        echo '<input type="datetime-local" name="schedule_datetime" value="' . esc_attr($schedVal) . '" style="margin-left:8px;">';
        echo '<p class="description">Bài viết mới/nháp <strong>không tự động đăng</strong> — chỉ xuất bản khi Admin bấm nút <em>Kiểm Tra &amp; Xác Nhận Xuất Bản</em>.</p>';
        echo '<label style="display:inline-block;margin-top:6px;"><input type="checkbox" name="is_featured" value="1" ' . checked($isFeat, true, false) . '> <strong>Ghim làm Bản tin nổi bật</strong></label>';
        echo '</td></tr>';
        echo '</table>';

        echo '<p class="submit" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">';
        echo '<button type="submit" id="dfh-btn-save-draft" class="button button-primary button-large" onclick="var s=document.getElementById(\'dfh-news-status-sel\');if(s && s.value===\'publish\' && document.getElementById(\'dfh-ed-confirm-publish\').value!==\'1\'){s.value=\'draft\';}">💾 ' . ($status === 'publish' ? 'Lưu Cập Nhật' : 'Lưu Bản Nháp') . '</button>';
        if ($status !== 'publish') {
            echo '<button type="button" id="dfh-btn-confirm-publish-flow" class="button button-large" style="background:#15803d;border-color:#15803d;color:#fff;">✔ Kiểm Tra &amp; Xác Nhận Xuất Bản</button>';
        }
        echo '<button type="submit" name="save_and_continue_edit" value="1" class="button button-large">Lưu &amp; Tiếp Tục Sửa</button>';
        echo '<a href="' . esc_url($baseUrl) . '" class="button button-large">Hủy</a>';
        echo '</p>';
        echo '</form>';

        // CỘT PHẢI: BẢNG KIỂM TRA TRƯỚC KHI ĐĂNG (SEO · CHÍNH TẢ · LIÊN KẾT · ẢNH WEBP/ALT · TRÙNG LẶP · SCHEMA)
        $initScore = is_array($initialAudit) ? (int) ($initialAudit['score'] ?? 0) : 0;
        $initGradeLabel = is_array($initialAudit) ? (string) ($initialAudit['grade']['label'] ?? '') : '';
        $initGradeColor = is_array($initialAudit) ? (string) ($initialAudit['grade']['color'] ?? '#64748b') : '#64748b';
        $initCounts = is_array($initialAudit) ? (array) ($initialAudit['counts'] ?? ['pass' => 0, 'warn' => 0, 'fail' => 0]) : ['pass' => 0, 'warn' => 0, 'fail' => 0];
        $initChecks = is_array($initialAudit) ? (array) ($initialAudit['checks'] ?? []) : [];
        $initSchemaJson = is_array($initialAudit) ? (string) ($initialAudit['schema_json'] ?? '{}') : '{}';

        echo '<aside class="dfh-seo-panel">';
        echo '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;">';
        echo '<h3 style="margin:0;font-size:15px;">Kiểm Tra Chuẩn SEO Trước Khi Đăng</h3>';
        echo '<span id="dfh-seo-score-badge" style="padding:4px 10px;border-radius:4px;color:#fff;font-weight:700;font-size:14px;background:' . esc_attr($initGradeColor) . ';">' . $initScore . '/100</span>';
        echo '</div>';
        echo '<div id="dfh-seo-grade-label" style="font-size:12.5px;font-weight:600;color:' . esc_attr($initGradeColor) . ';margin-bottom:8px;">' . esc_html($initGradeLabel) . '</div>';
        echo '<div id="dfh-seo-counts" style="display:flex;gap:10px;font-size:12px;margin-bottom:12px;color:#475569;">';
        echo '<span style="color:#15803d;font-weight:700;">✔ Đạt: ' . (int) ($initCounts['pass'] ?? 0) . '</span>';
        echo '<span style="color:#d97706;font-weight:700;">⚠ Cảnh báo: ' . (int) ($initCounts['warn'] ?? 0) . '</span>';
        echo '<span style="color:#dc2626;font-weight:700;">✖ Cần sửa: ' . (int) ($initCounts['fail'] ?? 0) . '</span>';
        echo '</div>';
        echo '<div style="display:flex;gap:6px;margin-bottom:12px;">';
        echo '<button type="button" id="dfh-btn-run-audit" class="button button-primary" style="flex:1;">🔍 Kiểm Tra Ngay</button>';
        echo '<button type="button" id="dfh-btn-open-preview-side" class="button">👁 Xem Trước</button>';
        echo '</div>';
        echo '<div id="dfh-seo-checklist" style="max-height:540px;overflow:auto;padding-right:2px;">';
        foreach ($initChecks as $chk) {
            $st = (string) ($chk['status'] ?? 'warn');
            $ico = $st === 'pass' ? '✔' : ($st === 'fail' ? '✖' : '⚠');
            echo '<div class="dfh-seo-check-item is-' . esc_attr($st) . '"><strong>' . $ico . ' ' . esc_html((string) ($chk['label'] ?? '')) . ':</strong> ' . esc_html((string) ($chk['detail'] ?? '')) . '</div>';
        }
        echo '</div>';
        echo '<details style="margin-top:12px;"><summary style="cursor:pointer;font-weight:600;font-size:12.5px;color:#0284c7;">Xem dữ liệu Schema JSON-LD</summary>';
        echo '<pre id="dfh-schema-preview-pre" style="background:#0f172a;color:#e2e8f0;padding:10px;font-size:11px;overflow:auto;max-height:220px;margin-top:6px;border-radius:4px;">' . esc_html($initSchemaJson) . '</pre>';
        echo '</details>';
        echo '</aside>';
        echo '</div>';

        // MODAL 1: XEM TRƯỚC BÀI VIẾT TRỰC QUAN
        echo '<div id="dfh-preview-modal" class="dfh-modal-backdrop" role="dialog" aria-modal="true" aria-label="Xem trước bài viết">';
        echo '<div class="dfh-modal-card">';
        echo '<div class="dfh-modal-head"><strong>👁 Xem Trước Bài Viết Chuẩn SEO — Delta Force TAC-COM</strong><button type="button" class="button button-small dfh-modal-close">Đóng ✕</button></div>';
        echo '<div class="dfh-modal-body" id="dfh-preview-modal-body"></div>';
        echo '<div class="dfh-modal-foot"><button type="button" class="button dfh-modal-close">Quay lại chỉnh sửa</button></div>';
        echo '</div></div>';

        // MODAL 2: XÁC NHẬN TRƯỚC KHI ĐĂNG BÀI (BẮT BUỘC ADMIN XÁC NHẬN)
        echo '<div id="dfh-publish-modal" class="dfh-modal-backdrop" role="dialog" aria-modal="true" aria-label="Xác nhận xuất bản">';
        echo '<div class="dfh-modal-card" style="max-width:640px;">';
        echo '<div class="dfh-modal-head" style="background:#15803d;"><strong>✔ Kiểm Tra &amp; Xác Nhận Xuất Bản Bài Viết</strong><button type="button" class="button button-small dfh-modal-close">Đóng ✕</button></div>';
        echo '<div class="dfh-modal-body" id="dfh-publish-modal-body"><p>Đang chạy kiểm tra chính tả, từ khóa SEO, liên kết, hình ảnh và trùng lặp nội dung...</p></div>';
        echo '<div class="dfh-modal-foot">';
        echo '<button type="button" class="button dfh-modal-close">Quay lại chỉnh sửa</button>';
        echo '<button type="button" id="dfh-btn-final-publish" class="button button-primary" style="background:#15803d;border-color:#15803d;">✔ Xác Nhận Đăng Lên ngodinhvan.id.vn</button>';
        echo '</div></div></div>';

        // Script tương tác trực tiếp (SERP preview, bộ đếm ký tự, tạo slug, tối ưu WebP, chèn link nội bộ, kiểm tra SEO AJAX, Xem trước & Xác nhận đăng)
        $ajaxUrl = admin_url('admin-ajax.php');
        echo '<script>
(function($){
    var ajaxUrl = ' . wp_json_encode($ajaxUrl) . ';
    var seoNonce = ' . wp_json_encode($seoAjaxNonce) . ';
    var siteOrigin = ' . wp_json_encode($siteOrigin) . ';

    function getEditorHtml(){
        if (window.tinymce && tinymce.get("dfh_news_content_editor") && !tinymce.get("dfh_news_content_editor").isHidden()) {
            return tinymce.get("dfh_news_content_editor").getContent();
        }
        var ta = document.getElementById("dfh_news_content_editor");
        return ta ? ta.value : "";
    }
    function insertEditorHtml(snippet){
        if (window.tinymce && tinymce.get("dfh_news_content_editor") && !tinymce.get("dfh_news_content_editor").isHidden()) {
            tinymce.get("dfh_news_content_editor").execCommand("mceInsertContent", false, snippet);
        } else {
            var ta = document.getElementById("dfh_news_content_editor");
            if (ta) { ta.value = (ta.value || "") + "\n" + snippet; }
        }
    }
    function esc(s){
        return String(s || "").replace(/[&<>"\x27]/g, function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","\x27":"&#39;"}[c];});
    }
    function updateSerpAndCounters(){
        var title = $("#dfh-ed-title").val() || "";
        var slug = $("#dfh-ed-slug").val() || "duong-dan-bai-viet";
        var excerpt = $("#dfh-ed-excerpt").val() || "";
        var seoT = $("#dfh-ed-seo-title").val() || title;
        var seoD = $("#dfh-ed-seo-desc").val() || excerpt;
        var tLen = seoT.length, dLen = seoD.length;
        $("#dfh-cnt-seo-title").text(tLen + "/65").css("color", (tLen >= 40 && tLen <= 68) ? "#15803d" : (tLen > 68 ? "#dc2626" : "#d97706"));
        $("#dfh-cnt-seo-desc").text(dLen + "/160").css("color", (dLen >= 135 && dLen <= 165) ? "#15803d" : (dLen > 165 ? "#dc2626" : "#d97706"));
        $("#dfh-serp-url").text(siteOrigin + "/ban-tin/" + slug.replace(/^\/+|\/+$/g, "") + "/");
        $("#dfh-serp-title").text(seoT || "Tiêu đề SEO bài viết Delta Force TAC-COM");
        $("#dfh-serp-desc").text(seoD || "Meta Description khoảng 140–160 ký tự sẽ hiển thị tại đây.");
    }
    $("#dfh-ed-title,#dfh-ed-slug,#dfh-ed-excerpt,#dfh-ed-seo-title,#dfh-ed-seo-desc").on("input", updateSerpAndCounters);
    updateSerpAndCounters();

    $("#dfh-btn-make-slug").on("click", function(){
        var src = $("#dfh-ed-title").val() || $("#dfh-ed-focus-kw").val() || "";
        if (!src) { alert("Hãy nhập Tiêu đề bài viết hoặc Từ khóa chính trước."); return; }
        $.post(ajaxUrl, { action: "dfh_news_make_slug", _nonce: seoNonce, text: src }, function(r){
            if (r && r.success && r.data && r.data.slug) {
                $("#dfh-ed-slug").val(r.data.slug);
                updateSerpAndCounters();
            }
        });
    });

    $("#dfh-btn-insert-link").on("click", function(){
        var opt = $("#dfh-internal-link-picker option:selected");
        var url = opt.val();
        if (!url) { alert("Vui lòng chọn 1 trang dịch vụ hoặc bài viết để chèn liên kết nội bộ."); return; }
        var anchor = opt.attr("data-anchor") || opt.text();
        insertEditorHtml(" <a href=\"" + esc(url) + "\">" + esc(anchor) + "</a> ");
    });

    $("#dfh-btn-insert-outline").on("click", function(){
        var kw = $("#dfh-ed-focus-kw").val() || "Delta Force";
        var tpl = "<p><strong>" + esc(kw) + "</strong> là chủ đề quan trọng với người chơi Delta Force. Bài viết này chia sẻ thông tin chính xác và hướng dẫn dễ áp dụng.</p>\n"
            + "<h2>Tổng quan về " + esc(kw) + "</h2>\n<p>Trình bày thông tin chính, bối cảnh cập nhật hoặc đặc điểm nổi bật.</p>\n"
            + "<h3>Điểm cần lưu ý</h3>\n<ul><li>Ý chính 1</li><li>Ý chính 2</li></ul>\n"
            + "<h2>Hướng dẫn áp dụng và mẹo chơi hiệu quả</h2>\n<p>Phân tích kinh nghiệm thực chiến cho người chơi Delta Force.</p>\n"
            + "<h2>Kết luận</h2>\n<p>Tóm tắt những điểm quan trọng nhất về " + esc(kw) + " và gợi ý bước tiếp theo.</p>";
        insertEditorHtml(tpl);
    });

    $("#dfh-btn-opt-webp").on("click", function(){
        var attId = parseInt($("#dfh-ed-thumb-id").val(), 10) || 0;
        if (!attId) { alert("Hãy chọn 1 ảnh từ Thư viện Media trước khi tối ưu sang WebP."); return; }
        var btn = $(this).prop("disabled", true).text("Đang chuyển WebP...");
        $.post(ajaxUrl, {
            action: "dfh_news_optimize_webp",
            _nonce: seoNonce,
            attachment_id: attId,
            cover_alt: $("#dfh-ed-cover-alt").val() || $("#dfh-ed-title").val() || "",
            post_id: $("#dfh-ed-post-id").val() || 0
        }, function(r){
            btn.prop("disabled", false).text("⚡ Tối ưu ảnh này sang WebP");
            if (r && r.success && r.data) {
                $("#dfh-ed-thumb-id").val(r.data.attachment_id);
                if (r.data.url) { $("#dfh-ed-thumb-preview").attr("src", r.data.url).show(); }
                $("#dfh-ed-img-meta").html("Định dạng: <strong>WEBP</strong> · Kích thước: <strong>" + r.data.width + "×" + r.data.height + "px</strong> · Dung lượng: <strong>" + r.data.size_kb + " KB</strong> <span style=\"color:#15803d;font-weight:700;\">✔ Đã tối ưu WebP</span>");
                alert(r.data.message);
                runSeoAudit();
            } else {
                alert((r && r.data && r.data.message) ? r.data.message : "Không thể chuyển ảnh sang WebP.");
            }
        }).fail(function(){
            btn.prop("disabled", false).text("⚡ Tối ưu ảnh này sang WebP");
            alert("Lỗi kết nối máy chủ khi tối ưu ảnh WebP.");
        });
    });

    function collectPayload(){
        var cats = [];
        $(".dfh-ed-cat-cb:checked").each(function(){ cats.push($(this).val()); });
        return {
            action: "dfh_news_seo_audit",
            _nonce: seoNonce,
            post_id: $("#dfh-ed-post-id").val() || 0,
            post_title: $("#dfh-ed-title").val() || "",
            post_name: $("#dfh-ed-slug").val() || "",
            post_excerpt: $("#dfh-ed-excerpt").val() || "",
            post_content: getEditorHtml(),
            seo_title: $("#dfh-ed-seo-title").val() || "",
            seo_desc: $("#dfh-ed-seo-desc").val() || "",
            focus_keyword: $("#dfh-ed-focus-kw").val() || "",
            secondary_keywords: $("#dfh-ed-sec-kw").val() || "",
            cover_alt: $("#dfh-ed-cover-alt").val() || "",
            thumbnail_id: $("#dfh-ed-thumb-id").val() || 0,
            source_url: $("#dfh-ed-source-url").val() || "",
            schema_type: $("#dfh-ed-schema").val() || "NewsArticle",
            news_cats: cats,
            news_tags: $("#dfh-ed-tags").val() || ""
        };
    }

    function renderAuditPanel(d){
        var col = (d.grade && d.grade.color) ? d.grade.color : "#475569";
        $("#dfh-seo-score-badge").text(d.score + "/100").css("background", col);
        $("#dfh-seo-grade-label").text(d.grade ? d.grade.label : "").css("color", col);
        $("#dfh-seo-counts").html(
            "<span style=\"color:#15803d;font-weight:700;\">✔ Đạt: " + (d.counts ? d.counts.pass : 0) + "</span>"
            + "<span style=\"color:#d97706;font-weight:700;\">⚠ Cảnh báo: " + (d.counts ? d.counts.warn : 0) + "</span>"
            + "<span style=\"color:#dc2626;font-weight:700;\">✖ Cần sửa: " + (d.counts ? d.counts.fail : 0) + "</span>"
        );
        var html = "";
        (d.checks || []).forEach(function(c){
            var ico = c.status === "pass" ? "✔" : (c.status === "fail" ? "✖" : "⚠");
            html += "<div class=\"dfh-seo-check-item is-" + esc(c.status) + "\"><strong>" + ico + " " + esc(c.label) + ":</strong> " + esc(c.detail) + "</div>";
        });
        $("#dfh-seo-checklist").html(html);
        if (d.schema_json) { $("#dfh-schema-preview-pre").text(d.schema_json); }
    }

    function runSeoAudit(cb){
        var btn = $("#dfh-btn-run-audit").prop("disabled", true).text("Đang kiểm tra...");
        $.post(ajaxUrl, collectPayload(), function(r){
            btn.prop("disabled", false).text("🔍 Kiểm Tra Ngay");
            if (r && r.success && r.data) {
                renderAuditPanel(r.data);
                if (typeof cb === "function") cb(r.data);
            }
        }).fail(function(){
            btn.prop("disabled", false).text("🔍 Kiểm Tra Ngay");
        });
    }
    $("#dfh-btn-run-audit").on("click", function(){ runSeoAudit(); });

    function openLivePreview(){
        var title = $("#dfh-ed-title").val() || "(Chưa nhập tiêu đề)";
        var excerpt = $("#dfh-ed-excerpt").val() || "";
        var bodyHtml = getEditorHtml() || "<p><em>(Chưa có nội dung)</em></p>";
        var coverSrc = $("#dfh-ed-thumb-preview").attr("src") || "";
        var coverAlt = $("#dfh-ed-cover-alt").val() || title;
        var srcName = $("#dfh-ed-source-name").val() || "";
        var srcUrl = $("#dfh-ed-source-url").val() || "";
        var html = "<article style=\"font-family:system-ui,-apple-system,sans-serif;line-height:1.65;color:#0f172a;\">"
            + "<div style=\"font-size:12px;color:#0284c7;font-weight:700;text-transform:uppercase;\">Xem trước trực quan — " + esc($("#dfh-ed-schema").val()) + "</div>"
            + "<h1 style=\"margin:6px 0 10px;font-size:26px;line-height:1.25;\">" + esc(title) + "</h1>"
            + (excerpt ? "<p style=\"color:#475569;font-size:15px;border-left:3px solid #84cc16;padding-left:12px;\">" + esc(excerpt) + "</p>" : "")
            + (coverSrc ? "<figure style=\"margin:14px 0;\"><img src=\"" + esc(coverSrc) + "\" alt=\"" + esc(coverAlt) + "\" style=\"width:100%;max-height:360px;object-fit:cover;border-radius:4px;\"><figcaption style=\"font-size:12px;color:#64748b;margin-top:4px;\">ALT: " + esc(coverAlt) + "</figcaption></figure>" : "")
            + "<div style=\"margin-top:14px;\">" + bodyHtml + "</div>"
            + (srcName || srcUrl ? "<div style=\"margin-top:18px;padding:10px 12px;background:#f1f5f9;border-radius:4px;font-size:13px;\"><strong>Nguồn tham khảo:</strong> " + esc(srcName || srcUrl) + "</div>" : "")
            + "</article>";
        $("#dfh-preview-modal-body").html(html);
        $("#dfh-preview-modal").addClass("is-open");
    }
    $("#dfh-open-live-preview,#dfh-btn-open-preview-side").on("click", openLivePreview);

    $("#dfh-btn-confirm-publish-flow").on("click", function(){
        $("#dfh-publish-modal-body").html("<p>Đang chạy kiểm tra chính tả, từ khóa SEO, liên kết, hình ảnh WebP/ALT và nội dung trùng lặp...</p>");
        $("#dfh-publish-modal").addClass("is-open");
        runSeoAudit(function(d){
            var fails = (d.checks || []).filter(function(c){ return c.status === "fail"; });
            var warns = (d.checks || []).filter(function(c){ return c.status === "warn"; });
            var col = (d.grade && d.grade.color) ? d.grade.color : "#475569";
            var summary = "<div style=\"display:flex;justify-content:space-between;align-items:center;padding:12px;background:#f8fafc;border:1px solid #cbd5e1;margin-bottom:12px;\">"
                + "<div><strong>Điểm kiểm tra trước khi đăng:</strong><br><span style=\"color:" + col + ";font-weight:700;\">" + esc(d.grade ? d.grade.label : "") + "</span></div>"
                + "<div style=\"font-size:24px;font-weight:800;color:" + col + ";\">" + d.score + "/100</div></div>";
            if (fails.length > 0) {
                summary += "<div style=\"background:#fef2f2;border:1px solid #fecaca;padding:10px 12px;margin-bottom:10px;\"><strong style=\"color:#b91c1c;\">✖ " + fails.length + " lỗi quan trọng cần xem kỹ trước khi đăng:</strong><ul style=\"margin:6px 0 0 18px;list-style:disc;\">";
                fails.forEach(function(f){ summary += "<li><strong>" + esc(f.label) + ":</strong> " + esc(f.detail) + "</li>"; });
                summary += "</ul></div>";
            }
            if (warns.length > 0) {
                summary += "<div style=\"background:#fffbeb;border:1px solid #fde68a;padding:10px 12px;margin-bottom:10px;\"><strong style=\"color:#b45309;\">⚠ " + warns.length + " gợi ý tối ưu thêm:</strong><ul style=\"margin:6px 0 0 18px;list-style:disc;\">";
                warns.slice(0, 5).forEach(function(w){ summary += "<li><strong>" + esc(w.label) + ":</strong> " + esc(w.detail) + "</li>"; });
                summary += "</ul></div>";
            }
            if (fails.length === 0 && warns.length === 0) {
                summary += "<div style=\"background:#f0fdf4;border:1px solid #bbf7d0;padding:12px;color:#15803d;font-weight:600;\">✔ Tất cả 15 tiêu chí SEO, chính tả, liên kết, hình ảnh WebP/ALT, trùng lặp và Schema JSON-LD đều đạt chuẩn!</div>";
            }
            summary += "<p style=\"font-size:12.5px;color:#475569;margin-top:10px;\">Bấm <strong>Xác Nhận Đăng Lên ngodinhvan.id.vn</strong> để xuất bản chính thức và tự động làm mới LiteSpeed Cache + Rank Math Sitemap.</p>";
            $("#dfh-publish-modal-body").html(summary);
        });
    });

    $("#dfh-btn-final-publish").on("click", function(){
        $("#dfh-news-status-sel").val("publish");
        $("#dfh-ed-confirm-publish").val("1");
        $("#dfh-news-editor-form")[0].submit();
    });

    $(".dfh-modal-close").on("click", function(){
        $(this).closest(".dfh-modal-backdrop").removeClass("is-open");
    });
    $(".dfh-modal-backdrop").on("click", function(e){
        if (e.target === this) { $(this).removeClass("is-open"); }
    });
})(jQuery);
</script>';
    }
}
