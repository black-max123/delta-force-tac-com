<?php

if (! defined('ABSPATH')) {
    exit;
}

define('DFT_VERSION', '1.8.6');

function dft_get_brand_logo_url(): string
{
    if (class_exists('DFT_Image_Manager')) {
        $resolved = DFT_Image_Manager::resolve_url('images/df-logo-shield.svg', 'theme:dfh_header_logo');
        if ($resolved !== '') {
            return $resolved;
        }
    }
    $customHeader = trim((string) get_theme_mod('dfh_header_logo', ''));
    if ($customHeader !== '') {
        return $customHeader;
    }
    $customLogoId = (int) get_theme_mod('custom_logo', 0);
    if ($customLogoId > 0) {
        $img = wp_get_attachment_image_url($customLogoId, 'medium');
        if (is_string($img) && $img !== '') {
            return $img;
        }
    }

    return get_template_directory_uri() . '/assets/images/df-logo-shield.svg';
}

// Đồng bộ Favicon tùy chỉnh qua Global Image Manager (ưu tiên dfh_favicon -> dfh_header_logo -> df-favicon.svg)
add_action('wp_head', static function (): void {
    $customFav = class_exists('DFT_Image_Manager')
        ? DFT_Image_Manager::resolve_url('', 'theme:dfh_favicon')
        : trim((string) get_theme_mod('dfh_favicon', ''));
    if ($customFav !== '') {
        $type = str_ends_with(strtolower($customFav), '.svg') ? 'image/svg+xml' : 'image/png';
        echo '<link rel="icon" href="' . esc_url($customFav) . '" type="' . esc_attr($type) . '">' . "\n";

        return;
    }
    if (! has_site_icon()) {
        $fav = trim((string) get_theme_mod('dfh_header_logo', ''));
        if ($fav === '') {
            $fav = class_exists('DFT_Image_Manager')
                ? DFT_Image_Manager::resolve_url('images/df-favicon.svg', 'theme:dfh_favicon')
                : (get_template_directory_uri() . '/assets/images/df-favicon.svg');
        }
        $type = str_ends_with(strtolower($fav), '.svg') ? 'image/svg+xml' : 'image/png';
        echo '<link rel="icon" href="' . esc_url($fav) . '" type="' . esc_attr($type) . '">' . "\n";
    }
}, 5);

// Tắt wpautop & shortcode_unautop trên các trang chứa shortcode [dfh_*] để WordPress không tự chèn thẻ <p>/<br> làm vỡ lưới Stitch
add_filter('the_content', static function (string $content): string {
    if (str_contains($content, '[dfh_')) {
        remove_filter('the_content', 'wpautop');
        remove_filter('the_content', 'shortcode_unautop');
    }

    return $content;
}, 8);

require_once get_template_directory() . '/inc/customizer.php';
require_once get_template_directory() . '/inc/class-dft-image-manager.php';
require_once get_template_directory() . '/inc/class-dft-appearance.php';
DFT_Image_Manager::init();
DFT_Appearance::init();

add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('custom-logo', ['height' => 80, 'width' => 240, 'flex-height' => true, 'flex-width' => true]);
    add_theme_support('html5', ['search-form', 'comment-form', 'gallery', 'caption', 'style', 'script']);

    register_nav_menus([
        'dfh_primary' => 'Menu Đầu Trang Delta Force',
        'dfh_footer' => 'Menu Chân Trang Chính Sách',
    ]);
});

/**
 * Kiểm tra trang hiện tại có cần nạp bộ Lịch đặt (dfh-calendar.js / dfh-calendar.css) hay không.
 */
function dft_page_needs_calendar(): bool
{
    if (is_admin()) {
        return false;
    }
    if (class_exists('DFT_Appearance') && DFT_Appearance::is_preview_request()) {
        return true;
    }
    global $post;
    if ($post instanceof WP_Post) {
        $content = (string) $post->post_content;
        foreach (['[dfh_booking', '[dfh_escort_dashboard', '[dfh_customer_dashboard'] as $sc) {
            if (str_contains($content, $sc)) {
                return true;
            }
        }
        $slug = (string) $post->post_name;
        if (in_array($slug, ['dat-lich', 'escort-dashboard', 'customer-dashboard', 'ho-tong'], true)) {
            return true;
        }
    }

    return false;
}

/**
 * Kiểm tra trang hiện tại có cần nạp CSS Bản tin (dfh-news.css) hay không.
 */
function dft_page_needs_news_css(): bool
{
    if (is_front_page() || is_home() || is_singular('dfh_news') || is_post_type_archive('dfh_news')) {
        return true;
    }
    global $post;
    if ($post instanceof WP_Post) {
        $content = (string) $post->post_content;
        if (str_contains($content, '[dfh_home') || str_contains($content, '[dfh_news')) {
            return true;
        }
        if ($post->post_name === 'ban-tin') {
            return true;
        }
    }

    return false;
}

/**
 * Tối ưu hiệu suất PageSpeed Mobile & LCP (tương thích LiteSpeed Cache & Rank Math SEO):
 * - Preconnect Google Fonts (giảm DNS/TLS latency).
 * - Preload động ảnh Hero LCP hiện tại (`dfh_hero_image`, không cố định tên tệp) với fetchpriority="high".
 * - In CSS tối giản cho phần đầu trang (Critical Above-The-Fold) tránh CLS & chặn hiển thị.
 */
add_action('wp_head', static function (): void {
    // 1. Preconnect tới máy chủ font WOFF2 (chỉ khi không dùng hoàn toàn font cục bộ)
    $localFontDir = get_template_directory() . '/assets/fonts/';
    $hasLocalFonts = is_file($localFontDir . 'be-vietnam-pro-400.woff2') && is_file($localFontDir . 'space-grotesk-700.woff2');
    if (! $hasLocalFonts) {
        echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
        echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
    }

    // 2. Preload động ảnh Hero LCP trên Trang chủ (tự đồng bộ khi Admin đổi ảnh Hero trong Global Image Manager)
    $isHome = is_front_page() || is_home();
    if (! $isHome) {
        global $post;
        if ($post instanceof WP_Post && str_contains((string) $post->post_content, '[dfh_home')) {
            $isHome = true;
        }
    }
    if ($isHome) {
        $heroMeta = class_exists('DFT_Image_Manager')
            ? DFT_Image_Manager::resolve_meta('images/stitch/hero-extraction.jpg', 'theme:dfh_hero_image')
            : ['url' => trim((string) get_theme_mod('dfh_hero_image', '')) ?: (get_template_directory_uri() . '/assets/images/stitch/hero-extraction.jpg'), 'srcset' => '', 'sizes' => ''];
        if (! empty($heroMeta['url'])) {
            $preload = '<link rel="preload" as="image" href="' . esc_url((string) $heroMeta['url']) . '" fetchpriority="high"';
            if (! empty($heroMeta['srcset'])) {
                $preload .= ' imagesrcset="' . esc_attr((string) $heroMeta['srcset']) . '" imagesizes="(max-width: 1024px) 100vw, 42vw"';
            }
            $preload .= '>' . "\n";
            echo $preload;
        }
    }

    // 3. Font cục bộ WOFF2 (nếu có trong /assets/fonts/) với font-display: swap & hỗ trợ tiếng Việt
    if ($hasLocalFonts) {
        $fUri = trailingslashit(get_template_directory_uri()) . 'assets/fonts/';
        echo '<style id="dft-local-fonts">'
            . "@font-face{font-family:'Be Vietnam Pro';font-style:normal;font-weight:400;font-display:swap;src:url('{$fUri}be-vietnam-pro-400.woff2') format('woff2');}"
            . "@font-face{font-family:'Be Vietnam Pro';font-style:normal;font-weight:600;font-display:swap;src:url('{$fUri}be-vietnam-pro-600.woff2') format('woff2');}"
            . "@font-face{font-family:'Be Vietnam Pro';font-style:normal;font-weight:700;font-display:swap;src:url('{$fUri}be-vietnam-pro-700.woff2') format('woff2');}"
            . "@font-face{font-family:'Space Grotesk';font-style:normal;font-weight:700;font-display:swap;src:url('{$fUri}space-grotesk-700.woff2') format('woff2');}"
            . '</style>' . "\n";
    }

    // 4. Critical CSS nội tuyến siêu nhẹ cho màn hình đầu tiên (Header + Hero) giảm CLS và FCP
    echo '<style id="dft-critical-css">html{background:#0b0e14;color:#e1e2eb}body{margin:0;min-height:100vh;font-family:"Be Vietnam Pro",system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}.dfh-site-header{position:fixed;top:0;left:0;right:0;z-index:35;border-bottom:1px solid rgba(255,255,255,.1)}[x-cloak]{display:none!important}</style>' . "\n";
}, 1);

// Gỡ wp-emoji mặc định ở frontend để giảm 1 HTTP request và JS thừa (không ảnh hưởng Admin / Rank Math SEO)
add_action('init', static function (): void {
    if (is_admin()) {
        return;
    }
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_filter('the_content_feed', 'wp_staticize_emoji');
    remove_filter('comment_text_rss', 'wp_staticize_emoji');
});

// Ngăn WordPress Core tự chèn loading="lazy" lên ảnh Hero LCP (`dfh_hero_image`)
add_filter('wp_img_tag_add_loading_attr', static function ($value, string $image, string $context) {
    if (str_contains($image, 'dfh_hero_image')) {
        return 'eager';
    }

    return $value;
}, 20, 3);

add_filter('wp_img_tag_add_fetchpriority_attr', static function ($value, string $image, string $context) {
    if (str_contains($image, 'dfh_hero_image')) {
        return 'high';
    }

    return $value;
}, 20, 3);

add_action('wp_enqueue_scripts', static function (): void {
    $localFontDir = get_template_directory() . '/assets/fonts/';
    $hasLocalFonts = is_file($localFontDir . 'be-vietnam-pro-400.woff2') && is_file($localFontDir . 'space-grotesk-700.woff2');

    // Chỉ nạp các trọng số font tiếng Việt thực sự sử dụng với font-display: swap (đã loại bỏ hoàn toàn Material Symbols 3.94 MB!)
    if (! $hasLocalFonts) {
        $headlineFont = (string) get_theme_mod('dfh_headline_font', 'Space Grotesk');
        $bodyFont = (string) get_theme_mod('dfh_body_font', 'Be Vietnam Pro');
        $fontFamilies = [
            'family=Be+Vietnam+Pro:wght@400;600;700',
            'family=Space+Grotesk:wght@600;700',
        ];
        foreach ([$headlineFont, $bodyFont] as $f) {
            if (in_array($f, ['Inter', 'Roboto', 'Montserrat'], true)) {
                $fontFamilies[] = 'family=' . urlencode($f) . ':wght@400;600;700';
            }
        }
        wp_enqueue_style('dfh-google-fonts', 'https://fonts.googleapis.com/css2?' . implode('&', array_unique($fontFamilies)) . '&display=swap', [], null);
    }

    wp_enqueue_style('dfh-stitch-css', get_template_directory_uri() . '/assets/css/stitch.css', [], DFT_VERSION);
    wp_enqueue_script('dfh-stitch-js', get_template_directory_uri() . '/assets/js/stitch.js', [], DFT_VERSION, true);

    // Chỉ nạp dfh-calendar.css & dfh-calendar.js tại các trang có sử dụng Lịch đặt / Lịch làm việc
    if (dft_page_needs_calendar()) {
        wp_enqueue_style('dfh-calendar-css', get_template_directory_uri() . '/assets/css/dfh-calendar.css', ['dfh-stitch-css'], DFT_VERSION);
        wp_enqueue_script('dfh-calendar-js', get_template_directory_uri() . '/assets/js/dfh-calendar.js', [], DFT_VERSION, true);
    }

    // Chỉ nạp dfh-news.css tại Trang chủ & khu vực Bản tin
    if (dft_page_needs_news_css()) {
        wp_enqueue_style('dfh-news-css', get_template_directory_uri() . '/assets/css/dfh-news.css', ['dfh-stitch-css'], DFT_VERSION);
    }

    $runtimeCss = dft_build_runtime_css();
    if ($runtimeCss !== '') {
        wp_add_inline_style('dfh-stitch-css', $runtimeCss);
    }
});

// Nạp không chặn hiển thị (non-render-blocking) cho Google Fonts và CSS phụ trợ — tương thích LiteSpeed Cache
add_filter('style_loader_tag', static function (string $html, string $handle, string $href, string $media): string {
    if (is_admin() || is_customize_preview()) {
        return $html;
    }
    $asyncHandles = ['dfh-google-fonts', 'dfh-news-css', 'dfh-calendar-css'];
    if (! in_array($handle, $asyncHandles, true)) {
        return $html;
    }

    return '<link rel="stylesheet" id="' . esc_attr($handle) . '-css" href="' . esc_url($href) . '" media="print" onload="this.media=\'all\'">'
        . '<noscript><link rel="stylesheet" href="' . esc_url($href) . '"></noscript>' . "\n";
}, 15, 4);

// Bổ sung thuộc tính defer cho JS frontend để không chặn phân tích HTML (tương thích Alpine.js & LiteSpeed Cache)
add_filter('script_loader_tag', static function (string $tag, string $handle, string $src): string {
    if (is_admin() || is_customize_preview()) {
        return $tag;
    }
    if (in_array($handle, ['dfh-stitch-js', 'dfh-calendar-js'], true) && ! str_contains($tag, ' defer')) {
        return str_replace('<script ', '<script defer ', $tag);
    }

    return $tag;
}, 15, 3);

function dft_sanitize_hex(string $val, string $fallback): string
{
    $val = trim($val);

    return preg_match('/^#[0-9a-fA-F]{6}$/', $val) ? strtolower($val) : $fallback;
}

function dft_build_runtime_css(): string
{
    $mode = get_theme_mod('dfh_theme_mode', 'dark') === 'light' ? 'light' : 'dark';
    $primary = dft_sanitize_hex((string) get_theme_mod('dfh_primary_color', '#9ee939'), '#9ee939');
    $primaryContainer = dft_sanitize_hex((string) get_theme_mod('dfh_primary_container', '#84cc16'), '#84cc16');
    $bgColor = dft_sanitize_hex((string) get_theme_mod('dfh_bg_color', '#0b0e14'), '#0b0e14');
    $textColor = dft_sanitize_hex((string) get_theme_mod('dfh_text_color', '#e1e2eb'), '#e1e2eb');
    $btnPrimaryBg = dft_sanitize_hex((string) get_theme_mod('dfh_btn_primary_bg', $primaryContainer), $primaryContainer);
    $btnPrimaryText = dft_sanitize_hex((string) get_theme_mod('dfh_btn_primary_text', '#0b0e14'), '#0b0e14');
    $btnSecondaryBg = dft_sanitize_hex((string) get_theme_mod('dfh_btn_secondary_bg', '#1c222b'), '#1c222b');
    $cardGap = max(10, min(40, (int) get_theme_mod('dfh_card_gap', 20)));
    $gridCols = max(2, min(4, (int) get_theme_mod('dfh_grid_cols', 3)));
    $allowedFonts = ['Space Grotesk', 'Be Vietnam Pro', 'Inter', 'JetBrains Mono', 'Roboto', 'Montserrat'];
    $hFont = in_array(get_theme_mod('dfh_headline_font', 'Space Grotesk'), $allowedFonts, true) ? (string) get_theme_mod('dfh_headline_font', 'Space Grotesk') : 'Space Grotesk';
    $bFont = in_array(get_theme_mod('dfh_body_font', 'Be Vietnam Pro'), $allowedFonts, true) ? (string) get_theme_mod('dfh_body_font', 'Be Vietnam Pro') : 'Be Vietnam Pro';

    $btnRadius = (int) get_theme_mod('dfh_btn_radius', 0);
    if (! in_array($btnRadius, [0, 4, 8, 999], true)) {
        $btnRadius = 0;
    }
    $headerHeight = max(64, min(96, (int) get_theme_mod('dfh_header_height', 80)));
    $headerSticky = (bool) get_theme_mod('dfh_header_sticky', true);
    $headerCss = ($headerSticky ? '' : '.dfh-site-header{position:relative!important;}main.pt-20{padding-top:0!important;}') . ".dfh-site-header>div{height:{$headerHeight}px;}";

    $layoutVars = "--df-card-gap:{$cardGap}px;--df-grid-cols:{$gridCols};--df-btn-primary-bg:{$btnPrimaryBg};--df-btn-primary-text:{$btnPrimaryText};--df-btn-secondary-bg:{$btnSecondaryBg};";
    $bgCss = class_exists('DFT_Image_Manager') ? DFT_Image_Manager::build_background_css() : '';
    $cardsGridCss = '.dfh-dynamic-grid{display:grid;grid-template-columns:repeat(var(--df-grid-cols,3),minmax(0,1fr));gap:var(--df-card-gap,20px);align-items:stretch;}'
        . '.dfh-equal-card{display:flex!important;flex-direction:column!important;height:100%!important;transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease;}'
        . '.dfh-equal-card:hover{transform:translateY(-3px);border-color:rgba(158,233,57,.55);box-shadow:0 10px 24px rgba(0,0,0,.35),0 0 0 1px rgba(158,233,57,.2);}'
        . '[data-dft-block="services"]{width:100%;max-width:80rem;margin-left:auto!important;margin-right:auto!important;box-sizing:border-box;}'
        . '[data-dft-block="services"]>.grid{display:grid!important;grid-template-columns:repeat(5,minmax(0,1fr))!important;gap:16px!important;align-items:stretch!important;}'
        . '[data-dft-block="services"] .dfh-equal-card{display:flex!important;flex-direction:column!important;justify-content:space-between!important;height:100%!important;gap:14px!important;}'
        . '[data-dft-block="services"] .dfh-equal-card>*{margin-top:0!important;margin-bottom:0!important;}'
        . '[data-dft-block="services"] .dfh-equal-card>div:first-child{display:flex!important;flex-direction:column!important;flex:1 1 auto!important;gap:10px!important;}'
        . '[data-dft-block="services"] .dfh-equal-card>div:first-child>*{margin-top:0!important;margin-bottom:0!important;}'
        . '[data-dft-block="services"] .dfh-equal-card img{width:100%!important;aspect-ratio:16/9!important;height:auto!important;object-fit:cover!important;display:block!important;flex-shrink:0!important;}'
        . '[data-dft-block="services"] .dfh-equal-card h3{min-height:1.75rem;line-height:1.35;margin:0!important;}'
        . '[data-dft-block="services"] .dfh-equal-card p{flex:1 1 auto!important;line-height:1.55;margin:0!important;}'
        . '[data-dft-block="services"] .dfh-equal-card>a,[data-dft-block="services"] .dfh-equal-card>button{margin-top:auto!important;width:100%!important;display:flex!important;align-items:center!important;justify-content:center!important;min-height:38px!important;box-sizing:border-box!important;}'
        . '@media(max-width:1023px){.dfh-dynamic-grid{grid-template-columns:repeat(2,minmax(0,1fr));}[data-dft-block="services"]>.grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;}}'
        . '@media(max-width:639px){.dfh-dynamic-grid{grid-template-columns:1fr;}[data-dft-block="services"]>.grid{grid-template-columns:1fr!important;}}';
    $btnCss = ".tactical-btn-primary{background-color:{$btnPrimaryBg};color:{$btnPrimaryText};border-radius:{$btnRadius}px;}.tactical-btn-secondary{background-color:{$btnSecondaryBg};border-radius:{$btnRadius}px;}.tactical-btn-ghost{border-radius:{$btnRadius}px;}{$headerCss}{$bgCss}{$cardsGridCss}@media(max-width:768px){.dfh-site-footer>div{padding-bottom:6rem!important;}}";

    if ($mode === 'light') {
        $lightBg = $bgColor === '#0b0e14' ? '#f4f6f9' : $bgColor;
        $lightText = $textColor === '#e1e2eb' ? '#0f172a' : $textColor;

        return ":root, html.light{color-scheme:light;{$layoutVars}--df-primary:{$primary};--df-primary-container:{$primaryContainer};--df-bg-base:{$lightBg};--df-surface-charcoal:#fff;--df-surface-low:#f8fafc;--df-surface-container:#fff;--df-surface-plate:#f1f5f9;--df-text-primary:{$lightText};--color-primary:{$primary};--color-primary-container:{$primaryContainer};--color-background:{$lightBg};--color-surface-container-lowest:{$lightBg};--color-surface-container-low:#f8fafc;--color-surface-container:#fff;--color-surface-container-high:#e2e8f0;--color-on-surface:{$lightText};--color-on-surface-variant:#475569;--font-sans:'{$bFont}',sans-serif;--font-headline-xl:'{$hFont}',sans-serif;--font-headline-lg:'{$hFont}',sans-serif;--font-headline-md:'{$hFont}',sans-serif;--font-headline-sm:'{$hFont}',sans-serif;}html.light body{background:{$lightBg};color:{$lightText};font-family:'{$bFont}',sans-serif;}{$btnCss}";
    }

    return ":root{{$layoutVars}--df-primary:{$primary};--df-primary-container:{$primaryContainer};--df-bg-base:{$bgColor};--df-text-primary:{$textColor};--color-primary:{$primary};--color-primary-container:{$primaryContainer};--color-background:{$bgColor};--color-surface-container-lowest:{$bgColor};--color-on-surface:{$textColor};--font-sans:'{$bFont}',sans-serif;--font-headline-xl:'{$hFont}',sans-serif;--font-headline-lg:'{$hFont}',sans-serif;--font-headline-md:'{$hFont}',sans-serif;--font-headline-sm:'{$hFont}',sans-serif;}body{font-family:'{$bFont}',sans-serif;}{$btnCss}";
}

/**
 * Menu dự phòng hiển thị đầy đủ 7 mục chuẩn nếu chưa gán menu trong WP Admin:
 * TRANG CHỦ | KÉO LÃO BẢN | SAFE BOX 3×3 | MUA ĐỒ | NẠP GAME | HỘ TỐNG | BẢN TIN
 */
function dft_primary_nav_fallback(array $args = []): void
{
    $isMobile = ! empty($args['menu_class']) && str_contains((string) $args['menu_class'], 'mobile');
    $items = [
        ['slug' => 'trang-chu', 'label' => 'Trang chủ', 'url' => home_url('/')],
        ['slug' => 'keo-lao-ban', 'label' => 'Kéo lão bản', 'url' => class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('keo-lao-ban') : home_url('/keo-lao-ban/')],
        ['slug' => 'safe-box', 'label' => 'Safe Box 3×3', 'url' => class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('safe-box') : home_url('/safe-box/')],
        ['slug' => 'mua-do', 'label' => 'Mua đồ', 'url' => class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('mua-do') : home_url('/mua-do/')],
        ['slug' => 'nap-game', 'label' => 'Nạp game', 'url' => class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('nap-game') : home_url('/nap-game/')],
        ['slug' => 'ho-tong', 'label' => 'Hộ tống', 'url' => class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('ho-tong') : home_url('/ho-tong/')],
        ['slug' => 'ban-tin', 'label' => 'Bản tin', 'url' => class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('ban-tin') : home_url('/ban-tin/')],
    ];
    echo $isMobile ? '<ul class="dfh-mobile-nav space-y-1">' : '<ul class="dfh-nav-list">';
    foreach ($items as $it) {
        if ($isMobile) {
            echo '<li><a href="' . esc_url($it['url']) . '">' . esc_html($it['label']) . '</a></li>';
        } else {
            echo '<li><a href="' . esc_url($it['url']) . '"><span class="font-label-md text-[11px] uppercase tracking-wider px-2.5 py-2 text-on-surface-variant hover:text-primary inline-block">' . esc_html($it['label']) . '</span></a></li>';
        }
    }
    echo '</ul>';
}
