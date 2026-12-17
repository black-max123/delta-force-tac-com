<?php

if (! defined('ABSPATH')) {
    exit;
}

class DFH_Shortcodes
{
    public static function init(): void
    {
        $map = [
            'dfh_home' => 'render_home',
            'dfh_service' => 'render_service',
            'dfh_mua_do' => 'render_mua_do',
            'dfh_escorts' => 'render_escorts',
            'dfh_booking' => 'render_booking',
            'dfh_checkout' => 'render_checkout',
            'dfh_login' => 'render_login',
            'dfh_register' => 'render_register',
            'dfh_customer_dashboard' => 'render_customer_dashboard',
            'dfh_escort_dashboard' => 'render_escort_dashboard',
            'dfh_admin_dashboard' => 'render_admin_dashboard',
            'dfh_support' => 'render_support',
        ];
        foreach ($map as $tag => $method) {
            add_shortcode($tag, [self::class, $method]);
        }
    }

    private static function flash_html(): string
    {
        $out = '';
        if (! empty($_GET['dfh_ok'])) {
            $out .= '<div class="p-3 mb-4 border border-primary/50 bg-primary/10 text-primary font-label-md">' . esc_html(sanitize_text_field(wp_unslash((string) $_GET['dfh_ok']))) . '</div>';
        }
        if (! empty($_GET['dfh_err'])) {
            $out .= '<div class="p-3 mb-4 border border-error/60 bg-error-container/30 text-error font-label-md">' . esc_html(sanitize_text_field(wp_unslash((string) $_GET['dfh_err']))) . '</div>';
        }

        return $out;
    }

    private static function asset_url(?string $path, string $slotId = ''): string
    {
        $path = trim((string) $path);
        if (class_exists('DFT_Image_Manager')) {
            $fallback = $path !== '' ? $path : 'images/stitch/hero-extraction.jpg';
            $resolved = DFT_Image_Manager::resolve_url($fallback, $slotId);
            if ($resolved !== '') {
                return $resolved;
            }
        }
        if ($path === '') {
            return get_template_directory_uri() . '/assets/images/stitch/hero-extraction.jpg';
        }
        if (str_starts_with($path, 'http')) {
            return esc_url($path);
        }

        return get_template_directory_uri() . '/assets/' . ltrim($path, '/');
    }

    private static function brand_logo_url(): string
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

    public static function render_home(): string
    {
        global $wpdb;
        $services = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('services') . ' WHERE is_active = 1 ORDER BY sort_order ASC');
        $packages = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE is_active = 1 AND is_archived = 0 AND required_escorts > 0 ORDER BY sort_order ASC, id ASC');
        $escorts = $wpdb->get_results("SELECT * FROM " . DFH_DB::table('escort_profiles') . " WHERE is_accepting_orders = 1 AND status = 'active' AND deleted_at IS NULL ORDER BY rating_avg DESC LIMIT 6");

        $rawHeroBadge = trim((string) get_theme_mod('dfh_hero_badge', ''));
        $decorativeBadges = [
            'TACTICAL COMMAND // ZERO-LOSS ESCORT OPS',
            'TACTICAL COMMAND',
            'ZERO-LOSS ESCORT OPS',
            'TAC-COM LIVE OPERATIONS',
        ];
        $heroBadge = in_array(strtoupper($rawHeroBadge), $decorativeBadges, true) ? '' : $rawHeroBadge;
        $heroTitle = get_theme_mod('dfh_hero_title', 'DỊCH VỤ DELTA FORCE CHUYÊN NGHIỆP');
        $heroSubtitle = get_theme_mod('dfh_hero_subtitle', 'Hệ thống điều phối tổ đội Hộ tống 1vs1, 2vs1, 3 Tam Thái Tử, Safe Box 3×3 và Mua Đồ. Chống trùng lịch và theo dõi đơn hàng minh bạch.');
        $heroImg = class_exists('DFT_Image_Manager')
            ? DFT_Image_Manager::resolve_url('images/stitch/hero-extraction.jpg', 'theme:dfh_hero_image')
            : (get_theme_mod('dfh_hero_image', '') ?: self::asset_url('images/stitch/hero-extraction.jpg'));
        $cta1Text = trim((string) get_theme_mod('dfh_hero_cta1_text', 'Đặt Lịch Ngay')) ?: 'Đặt Lịch Ngay';
        $cta2Text = trim((string) get_theme_mod('dfh_hero_cta2_text', 'Mua Đồ Vật Phẩm')) ?: 'Mua Đồ Vật Phẩm';
        $cta3Text = trim((string) get_theme_mod('dfh_hero_cta3_text', 'Đơn Hàng Của Tôi')) ?: 'Đơn Hàng Của Tôi';
        $panelTitle = trim((string) get_theme_mod('dfh_hero_panel_title', 'ĐIỀU PHỐI HỘ TỐNG TRỰC TIẾP')) ?: 'ĐIỀU PHỐI HỘ TỐNG TRỰC TIẾP';
        $panelDesc = trim((string) get_theme_mod('dfh_hero_panel_desc', 'Đặt lịch trực tiếp, không qua giỏ hàng. Khóa lịch Hộ tống thực tế theo giờ Việt Nam (VNĐ).')) ?: 'Đặt lịch trực tiếp, không qua giỏ hàng. Khóa lịch Hộ tống thực tế theo giờ Việt Nam (VNĐ).';

        $svcImgModMap = [
            'keo-lao-ban' => 'dfh_svc_keo_lao_ban_image',
            'mua-do' => 'dfh_svc_mua_do_image',
            'tim-do-do' => 'dfh_svc_mua_do_image',
            'safe-box-3x3' => 'dfh_svc_safe_box_image',
            'nap-game' => 'dfh_svc_nap_game_image',
            'ho-tro' => 'dfh_svc_ho_tro_image',
        ];
        $keoSvcId = (int) $wpdb->get_var("SELECT id FROM " . DFH_DB::table('services') . " WHERE slug = 'keo-lao-ban' LIMIT 1");
        $availEscortCnt = $keoSvcId > 0 && class_exists('DFH_Catalog') ? DFH_Catalog::count_available_escorts_for_service($keoSvcId) : count($escorts);

        $isPreview = class_exists('DFT_Appearance') && DFT_Appearance::is_preview_request();
        $rawBlocks = get_theme_mod('dfh_home_blocks', null);
        if (class_exists('DFT_Appearance')) {
            $homeBlocks = DFT_Appearance::normalize_home_blocks($rawBlocks);
            if ($rawBlocks === null) {
                $flagMap = [
                    'services' => (bool) get_theme_mod('dfh_show_services', true),
                    'packages' => (bool) get_theme_mod('dfh_show_packages', true),
                    'escorts' => (bool) get_theme_mod('dfh_show_escorts', true),
                    'news' => (bool) get_theme_mod('dfh_show_news', true),
                ];
                foreach ($homeBlocks as &$hb) {
                    if (isset($flagMap[$hb['type']])) {
                        $hb['visible'] = $flagMap[$hb['type']];
                    }
                }
                unset($hb);
            }
        } else {
            $homeBlocks = [
                ['id' => 'hero', 'type' => 'hero', 'visible' => true, 'data' => []],
                ['id' => 'services', 'type' => 'services', 'visible' => (bool) get_theme_mod('dfh_show_services', true), 'data' => []],
                ['id' => 'packages', 'type' => 'packages', 'visible' => (bool) get_theme_mod('dfh_show_packages', true), 'data' => []],
                ['id' => 'escorts', 'type' => 'escorts', 'visible' => (bool) get_theme_mod('dfh_show_escorts', true), 'data' => []],
                ['id' => 'news', 'type' => 'news', 'visible' => (bool) get_theme_mod('dfh_show_news', true), 'data' => []],
            ];
        }

        ob_start();
        echo self::flash_html();
        echo '<div id="dft-home-blocks-root">';
        foreach ($homeBlocks as $block) :
            $bType = (string) ($block['type'] ?? '');
            $bId = sanitize_key((string) ($block['id'] ?? $bType));
            $bVisible = ! isset($block['visible']) || (bool) $block['visible'];
            if (! $bVisible && ! $isPreview) {
                continue;
            }
            $hiddenStyle = $bVisible ? '' : 'display:none;';

            if ($bType === 'hero') :
                ?>
                <section class="relative overflow-hidden border-b border-white/10 py-12 px-4 lg:px-10" data-dft-block="hero" style="<?php echo esc_attr($hiddenStyle); ?>">
                    <div class="absolute inset-0 pointer-events-none">
                        <?php if (class_exists('DFT_Image_Manager')) : ?>
                            <?php echo DFT_Image_Manager::render_img('images/stitch/hero-extraction.jpg', 'theme:dfh_hero_image', ['alt' => $heroTitle, 'class' => 'w-full h-full object-cover opacity-20', 'data-dft-img' => 'dfh_hero_image', 'priority' => true, 'loading' => 'eager', 'decoding' => 'sync', 'width' => 1200, 'height' => 675, 'sizes' => '100vw']); ?>
                        <?php else : ?>
                            <img src="<?php echo esc_url($heroImg); ?>" alt="<?php echo esc_attr($heroTitle); ?>" class="w-full h-full object-cover opacity-20" data-dft-img="dfh_hero_image" loading="eager" fetchpriority="high" decoding="sync" width="1200" height="675">
                        <?php endif; ?>
                        <div class="absolute inset-0 bg-gradient-to-r from-surface-container-lowest via-surface-container-lowest/90 to-surface-container-lowest/60"></div>
                    </div>
                    <div class="relative z-10 max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                        <div class="lg:col-span-7 space-y-4">
                            <span class="inline-block px-2.5 py-1 bg-primary/15 border border-primary/40 text-primary font-label-sm uppercase" data-dft-edit="dfh_hero_badge" data-dft-allow-empty="1" style="<?php echo $heroBadge !== '' ? '' : 'display:none;'; ?>"><?php echo esc_html($heroBadge); ?></span>
                            <h1 class="font-headline-xl text-headline-xl-mobile lg:text-headline-xl uppercase text-on-surface" data-dft-edit="dfh_hero_title"><?php echo esc_html($heroTitle); ?></h1>
                            <p class="font-body-lg text-on-surface-variant max-w-2xl" data-dft-edit="dfh_hero_subtitle"><?php echo esc_html($heroSubtitle); ?></p>
                            <div class="flex flex-wrap gap-3 pt-2">
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dat-lich')); ?>" class="tactical-btn-primary px-5 py-3 text-label-md" data-dft-edit="dfh_hero_cta1_text"><?php echo esc_html($cta1Text); ?></a>
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('mua-do')); ?>" class="tactical-btn-secondary px-5 py-3 text-label-md" data-dft-edit="dfh_hero_cta2_text"><?php echo esc_html($cta2Text); ?></a>
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('customer-dashboard')); ?>" class="tactical-btn-ghost px-5 py-3 text-label-md" data-dft-edit="dfh_hero_cta3_text"><?php echo esc_html($cta3Text); ?></a>
                            </div>
                        </div>
                        <div class="lg:col-span-5 bg-surface-container border border-primary/30 p-5 hud-brackets space-y-3">
                            <div class="font-label-sm text-primary uppercase" data-dft-edit="dfh_hero_panel_title"><?php echo esc_html($panelTitle); ?></div>
                            <?php if (class_exists('DFT_Image_Manager')) : ?>
                                <?php echo DFT_Image_Manager::render_img('images/stitch/hero-extraction.jpg', 'theme:dfh_hero_image', ['alt' => 'Delta Force TAC-COM', 'class' => 'w-full h-48 object-cover border border-white/10', 'data-dft-img' => 'dfh_hero_image', 'priority' => true, 'loading' => 'eager', 'decoding' => 'sync', 'width' => 640, 'height' => 360, 'sizes' => '(max-width: 1024px) 100vw, 42vw']); ?>
                            <?php else : ?>
                                <img src="<?php echo esc_url($heroImg); ?>" alt="Delta Force TAC-COM" class="w-full h-48 object-cover border border-white/10" data-dft-img="dfh_hero_image" loading="eager" fetchpriority="high" decoding="sync" width="640" height="360">
                            <?php endif; ?>
                            <p class="font-body-sm text-on-surface-variant" data-dft-edit="dfh_hero_panel_desc"><?php echo esc_html($panelDesc); ?></p>
                        </div>
                    </div>
                </section>
                <?php
            elseif ($bType === 'services') :
                ?>
                <section class="max-w-7xl mx-auto px-4 lg:px-10 py-12 space-y-6" data-dft-block="services" style="<?php echo esc_attr($hiddenStyle); ?>">
                    <div>
                        <h2 class="font-headline-lg uppercase text-on-surface">Danh Mục Dịch Vụ</h2>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-4">
                        <?php foreach ($services as $svc) :
                            $slugMap = ['keo-lao-ban' => 'keo-lao-ban', 'safe-box-3x3' => 'safe-box', 'mua-do' => 'mua-do', 'tim-do-do' => 'mua-do', 'nap-game' => 'nap-game', 'ho-tro' => 'ho-tro'];
                            $href = DFH_Roles_Auth::page_url($slugMap[$svc->slug] ?? 'dat-lich');
                            $modKey = $svcImgModMap[$svc->slug] ?? '';
                            $customImg = $modKey !== '' ? trim((string) get_theme_mod($modKey, '')) : '';
                            $cardImg = $customImg !== '' ? $customImg : self::asset_url($svc->image_url);
                            if ($modKey !== '' && class_exists('DFT_Image_Manager')) {
                                $cardImg = DFT_Image_Manager::resolve_url($cardImg, 'theme:' . $modKey);
                            }
                            $svcDisplayName = in_array($svc->slug, ['mua-do', 'tim-do-do'], true) ? 'Mua Đồ' : $svc->name;
                            $svcAlt = $svcDisplayName;
                            if (class_exists('DFH_Service_Media')) {
                                $svcMediaMap = DFH_Service_Media::service_map();
                                $mapKey = $svc->slug === 'tim-do-do' ? 'mua-do' : (string) $svc->slug;
                                if (! empty($svcMediaMap[$mapKey]['alt'])) {
                                    $svcAlt = (string) $svcMediaMap[$mapKey]['alt'];
                                }
                            }
                            ?>
                            <div class="dfh-equal-card bg-surface-container border border-white/10 p-4 space-y-3">
                                <div class="space-y-2 flex-1">
                                    <img src="<?php echo esc_url($cardImg); ?>" alt="<?php echo esc_attr($svcAlt); ?>" width="400" height="225" loading="lazy" decoding="async" class="w-full h-32 object-cover border border-white/10" <?php echo $modKey !== '' ? 'data-dft-img="' . esc_attr($modKey) . '"' : ''; ?>>
                                    <h3 class="font-headline-sm uppercase text-on-surface"><?php echo esc_html($svcDisplayName); ?></h3>
                                    <p class="font-body-sm text-on-surface-variant"><?php echo esc_html($svc->short_description); ?></p>
                                </div>
                                <a href="<?php echo esc_url($href); ?>" class="tactical-btn-primary text-center py-2 text-label-sm block mt-auto">Xem Chi Tiết</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php
            elseif ($bType === 'packages' && ! empty($packages)) :
                ?>
                <section class="bg-surface-container-low/60 border-y border-white/10 py-12 px-4 lg:px-10" data-dft-block="packages" style="<?php echo esc_attr($hiddenStyle); ?>">
                    <div class="max-w-7xl mx-auto space-y-6">
                        <div class="flex flex-wrap justify-between items-end gap-3">
                            <div>
                                <h2 class="font-headline-lg uppercase text-on-surface">Các Gói Hộ Tống</h2>
                            </div>
                            <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('keo-lao-ban')); ?>" class="tactical-btn-ghost px-4 py-2 text-label-sm">Xem Tất Cả Gói →</a>
                        </div>
                        <div class="dfh-dynamic-grid">
                            <?php foreach ($packages as $pkg) :
                                $pkgImg = self::asset_url(! empty($pkg->image_url) ? $pkg->image_url : 'images/stitch/live-mission-01.jpg');
                                $rev = class_exists('DFH_Catalog') ? DFH_Catalog::get_real_package_reviews((int) $pkg->id) : ['count' => 0, 'avg' => 0.0];
                                ?>
                                <div class="dfh-equal-card bg-surface-container border border-white/10 p-5 hud-brackets">
                                    <img src="<?php echo esc_url($pkgImg); ?>" alt="<?php echo esc_attr($pkg->name); ?>" width="400" height="225" class="w-full h-40 object-cover border border-white/10 mb-3" data-dft-gim-slot="db:packages:<?php echo (int) $pkg->id; ?>" loading="lazy" decoding="async">
                                    <div class="flex items-center justify-between mb-2">
                                        <span class="font-label-sm text-primary uppercase"><?php echo esc_html(strtoupper($pkg->code)); ?></span>
                                        <span class="font-label-sm text-secondary uppercase"><?php echo (int) $pkg->required_escorts; ?> HỘ TỐNG · <?php echo (int) $availEscortCnt; ?> KHẢ DỤNG</span>
                                    </div>
                                    <h3 class="font-headline-md text-on-surface mb-2"><?php echo esc_html($pkg->name); ?></h3>
                                    <p class="font-body-sm text-on-surface-variant flex-1 mb-3"><?php echo esc_html($pkg->description); ?></p>
                                    <div class="text-xs text-on-surface-variant mb-3">
                                        <?php if ($rev['count'] > 0) : ?>
                                            <span class="text-secondary">★ <?php echo esc_html((string) $rev['avg']); ?></span> (<?php echo (int) $rev['count']; ?> đánh giá thực tế)
                                        <?php else : ?>
                                            <span>Chưa có đánh giá</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-auto pt-3 border-t border-white/10 space-y-3">
                                        <div class="text-xl font-bold text-primary tabular-vnd"><?php echo esc_html(DFH_DB::vnd((int) $pkg->base_price_vnd)); ?> <span class="text-xs text-on-surface-variant font-normal">VNĐ/giờ</span></div>
                                        <div class="grid grid-cols-2 gap-2">
                                            <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('keo-lao-ban') . '#pkg-' . (int) $pkg->id); ?>" class="tactical-btn-ghost text-center py-2 text-label-sm block">Xem Chi Tiết</a>
                                            <a href="<?php echo esc_url(add_query_arg('package_id', (int) $pkg->id, DFH_Roles_Auth::page_url('dat-lich'))); ?>" class="tactical-btn-primary text-center py-2 text-label-sm block">Đặt Lịch Ngay</a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
                <?php
            elseif ($bType === 'escorts' && ! empty($escorts)) :
                ?>
                <section class="max-w-7xl mx-auto px-4 lg:px-10 py-12 space-y-6" data-dft-block="escorts" style="<?php echo esc_attr($hiddenStyle); ?>">
                    <div>
                        <h2 class="font-headline-lg uppercase text-on-surface">Đội Ngũ Hộ Tống Nổi Bật</h2>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <?php foreach ($escorts as $esc) : ?>
                            <div class="dfh-equal-card bg-surface-container border border-white/10 p-4 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <strong class="font-headline-sm text-on-surface"><?php echo esc_html($esc->callsign); ?></strong>
                                    <?php echo DFH_Escorts::tier_badge_html((string) $esc->tier); ?>
                                </div>
                                <div class="font-label-sm text-on-surface-variant tabular-vnd">K/D: <?php echo esc_html($esc->kd_ratio); ?> · Tỷ lệ thắng: <?php echo esc_html($esc->win_rate); ?>% · <?php echo (int) $esc->rating_count > 0 ? ('★ ' . esc_html($esc->rating_avg) . ' (' . (int) $esc->rating_count . ')') : 'Chưa có đánh giá'; ?></div>
                                <div class="font-label-sm text-primary tabular-vnd">Phụ phí VIP: +<?php echo esc_html(DFH_DB::vnd((int) $esc->vip_hourly_fee_vnd)); ?>/giờ</div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php
            elseif ($bType === 'news' && class_exists('DFH_News')) :
                echo '<div data-dft-block="news" style="' . esc_attr($hiddenStyle) . '">' . DFH_News::render_homepage_section() . '</div>';
            elseif (str_starts_with($bType, 'custom_') && class_exists('DFT_Appearance')) :
                $customHtml = DFT_Appearance::render_custom_home_block($block);
                if (! $bVisible) {
                    echo '<div data-dft-block="' . esc_attr($bId) . '" style="display:none;">' . $customHtml . '</div>';
                } else {
                    echo $customHtml;
                }
            endif;
        endforeach;
        echo '</div>';

        return (string) ob_get_clean();
    }

    public static function render_service(array $atts): string
    {
        $slug = sanitize_title((string) ($atts['slug'] ?? 'keo-lao-ban'));
        if ($slug === 'keo-lao-ban') {
            return self::render_keo_lao_ban();
        }
        if (in_array($slug, ['mua-do', 'tim-do-do'], true)) {
            return self::render_mua_do();
        }
        if (in_array($slug, ['safe-box-3x3', 'safe-box'], true)) {
            return self::render_safebox();
        }
        if ($slug === 'nap-game') {
            return self::render_topup();
        }

        global $wpdb;
        $svc = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('services') . ' WHERE slug = %s', $slug));
        if (! $svc) {
            return '<div class="max-w-4xl mx-auto p-6">Không tìm thấy dịch vụ. Hãy chạy Khởi tạo nhanh trong Quản trị WordPress → Delta Force Hub → Khởi tạo nhanh.</div>';
        }
        $packages = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE service_id = %d AND is_active = 1 AND is_archived = 0 ORDER BY sort_order ASC', $svc->id));
        ob_start();
        echo '<div class="max-w-6xl mx-auto px-4 py-10 space-y-6">';
        echo self::flash_html();
        echo '<div class="bg-surface-container border border-white/10 p-6"><h1 class="font-headline-lg uppercase text-on-surface mt-1">' . esc_html($svc->name) . '</h1><p class="font-body-md text-on-surface-variant mt-2">' . esc_html($svc->short_description) . '</p></div>';
        echo '<div class="dfh-dynamic-grid">';
        foreach ($packages as $pkg) {
            $bookUrl = add_query_arg('package_id', (int) $pkg->id, DFH_Roles_Auth::page_url('dat-lich'));
            echo '<div class="dfh-equal-card bg-surface-container border border-white/10 p-5 hud-brackets">';
            echo '<h3 class="font-headline-sm text-on-surface mb-2">' . esc_html($pkg->name) . '</h3>';
            echo '<p class="font-body-sm text-on-surface-variant flex-1 mb-3">' . esc_html($pkg->description) . '</p>';
            echo '<div class="mt-auto pt-3 border-t border-white/10 space-y-3"><div class="text-xl font-bold text-primary tabular-vnd">' . esc_html(DFH_DB::vnd((int) $pkg->base_price_vnd)) . '</div>';
            echo '<a href="' . esc_url($bookUrl) . '" class="tactical-btn-primary block text-center py-2 text-label-sm">Chọn &amp; Đặt Ngay</a></div>';
            echo '</div>';
        }
        echo '</div></div>';

        return (string) ob_get_clean();
    }

    /**
     * Trang Kéo Lão Bản — thẻ bằng chiều cao, giá VNĐ/giờ thẳng hàng, số hộ tống khả dụng & đánh giá thực tế từ DB.
     */
    public static function render_keo_lao_ban(): string
    {
        global $wpdb;
        $svc = $wpdb->get_row("SELECT * FROM " . DFH_DB::table('services') . " WHERE slug = 'keo-lao-ban' LIMIT 1");
        $svcId = $svc ? (int) $svc->id : 0;
        $packages = $svcId > 0
            ? $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE service_id = %d AND is_active = 1 AND is_archived = 0 ORDER BY sort_order ASC, id ASC', $svcId))
            : [];
        $availEscorts = $svcId > 0 && class_exists('DFH_Catalog') ? DFH_Catalog::count_available_escorts_for_service($svcId) : 0;

        $pageTitle = trim((string) get_theme_mod('dfh_svc_keo_lao_ban_title', '')) ?: ($svc ? $svc->name : 'Kéo Lão Bản');
        $pageDesc = trim((string) get_theme_mod('dfh_svc_keo_lao_ban_desc', '')) ?: ($svc ? $svc->short_description : 'Điều phối tổ đội Hộ tống 1vs1, 2vs1 và 3 Tam Thái Tử theo giờ thực tế, chống trùng lịch.');
        $bannerImg = trim((string) get_theme_mod('dfh_svc_keo_lao_ban_banner', '')) ?: trim((string) get_theme_mod('dfh_svc_keo_lao_ban_image', '')) ?: self::asset_url($svc ? $svc->image_url : 'images/stitch/live-mission-01.jpg');

        ob_start();
        echo '<div class="max-w-7xl mx-auto px-4 lg:px-10 py-10 space-y-6">';
        echo self::flash_html();
        ?>
        <div class="relative overflow-hidden bg-surface-container border border-primary/35 p-6 lg:p-8 hud-brackets">
            <img src="<?php echo esc_url($bannerImg); ?>" alt="<?php echo esc_attr($pageTitle); ?>" width="1200" height="320" loading="eager" decoding="async" class="absolute inset-0 w-full h-full object-cover opacity-15 pointer-events-none">
            <div class="relative z-10 flex flex-wrap justify-between items-center gap-4">
                <div class="space-y-2 max-w-2xl">
                    <span class="font-label-sm text-primary uppercase">DỊCH VỤ HỘ TỐNG THEO GIỜ</span>
                    <h1 class="font-headline-lg uppercase text-on-surface"><?php echo esc_html($pageTitle); ?></h1>
                    <p class="font-body-md text-on-surface-variant"><?php echo esc_html($pageDesc); ?></p>
                </div>
                <div class="p-4 bg-surface-container-low/90 border border-primary/40 text-right tabular-vnd">
                    <div class="font-label-sm text-on-surface-variant uppercase">Hộ tống đang khả dụng</div>
                    <div class="text-2xl font-bold text-primary"><?php echo (int) $availEscorts; ?> Hộ Tống</div>
                    <div class="text-[11px] text-on-surface-variant">Dữ liệu thực tế từ hệ thống</div>
                </div>
            </div>
        </div>

        <?php if (empty($packages)) : ?>
            <div class="p-6 bg-surface-container border border-white/10 text-on-surface-variant">Hiện chưa có gói Kéo Lão Bản nào đang mở. Quản trị viên có thể thêm tại WP Admin → Delta Force Hub → Quản lý dịch vụ.</div>
        <?php else : ?>
            <div class="dfh-dynamic-grid">
                <?php foreach ($packages as $pkg) :
                    $pkgImg = self::asset_url(! empty($pkg->image_url) ? $pkg->image_url : 'images/stitch/live-mission-01.jpg', 'db:packages:' . (int) $pkg->id);
                    $rev = class_exists('DFH_Catalog') ? DFH_Catalog::get_real_package_reviews((int) $pkg->id) : ['count' => 0, 'avg' => 0.0];
                    $bookUrl = add_query_arg('package_id', (int) $pkg->id, DFH_Roles_Auth::page_url('dat-lich'));
                    $enoughNow = $availEscorts >= (int) $pkg->required_escorts;
                    ?>
                    <article id="pkg-<?php echo (int) $pkg->id; ?>" class="dfh-equal-card bg-surface-container border border-white/15 p-5 hud-brackets">
                        <div class="relative mb-4 overflow-hidden border border-white/10">
                            <img src="<?php echo esc_url($pkgImg); ?>" alt="<?php echo esc_attr($pkg->name); ?>" width="400" height="225" class="w-full h-44 object-cover" data-dft-gim-slot="db:packages:<?php echo (int) $pkg->id; ?>" loading="lazy" decoding="async">
                            <span class="absolute top-2 left-2 px-2 py-0.5 text-[11px] font-label-sm uppercase bg-black/80 text-primary border border-primary/40"><?php echo (int) $pkg->required_escorts; ?> HỘ TỐNG</span>
                            <span class="absolute top-2 right-2 px-2 py-0.5 text-[11px] font-label-sm uppercase <?php echo $enoughNow ? 'bg-primary/20 text-primary border border-primary/50' : 'bg-error-container/60 text-error border border-error/60'; ?>">
                                <?php echo $enoughNow ? ('Đủ lực lượng (' . (int) $availEscorts . ')') : ('Còn ' . (int) $availEscorts . ' HT'); ?>
                            </span>
                        </div>
                        <div class="font-label-sm text-secondary uppercase mb-1"><?php echo esc_html(strtoupper($pkg->code)); ?> · <?php echo (int) $pkg->min_hours; ?>–<?php echo (int) $pkg->max_hours; ?> GIỜ</div>
                        <h2 class="font-headline-md text-on-surface mb-2"><?php echo esc_html($pkg->name); ?></h2>
                        <p class="font-body-sm text-on-surface-variant flex-1 mb-4"><?php echo esc_html($pkg->description); ?></p>
                        <div class="space-y-1.5 text-xs text-on-surface-variant mb-4 p-2.5 bg-surface-container-low border border-white/10">
                            <div class="flex justify-between"><span>Số Hộ tống yêu cầu:</span><strong class="text-on-surface"><?php echo (int) $pkg->required_escorts; ?> người</strong></div>
                            <div class="flex justify-between"><span>Hộ tống đang khả dụng:</span><strong class="<?php echo $enoughNow ? 'text-primary' : 'text-error'; ?>"><?php echo (int) $availEscorts; ?> người</strong></div>
                            <div class="flex justify-between"><span>Phụ phí VIP gói:</span><strong class="text-secondary">+<?php echo esc_html(DFH_DB::vnd((int) $pkg->vip_surcharge_vnd)); ?></strong></div>
                            <div class="flex justify-between"><span>Đánh giá thực tế:</span>
                                <?php if ($rev['count'] > 0) : ?>
                                    <strong class="text-secondary">★ <?php echo esc_html((string) $rev['avg']); ?> (<?php echo (int) $rev['count']; ?>)</strong>
                                <?php else : ?>
                                    <span>Chưa có đánh giá</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mt-auto pt-3 border-t border-white/10 space-y-3">
                            <div class="flex items-baseline justify-between gap-2">
                                <span class="text-xs uppercase text-on-surface-variant">Đơn giá</span>
                                <div class="text-xl font-bold text-primary tabular-vnd"><?php echo esc_html(DFH_DB::vnd((int) $pkg->base_price_vnd)); ?> <span class="text-xs text-on-surface-variant font-normal">VNĐ/giờ</span></div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button"
                                        class="tactical-btn-ghost py-2.5 text-label-sm cursor-pointer"
                                        data-dfh-open-modal="dfh-pkg-modal-<?php echo (int) $pkg->id; ?>">Xem Chi Tiết</button>
                                <a href="<?php echo esc_url($bookUrl); ?>" class="tactical-btn-primary text-center py-2.5 text-label-sm block">Đặt Lịch Ngay</a>
                            </div>
                        </div>
                    </article>

                    <div id="dfh-pkg-modal-<?php echo (int) $pkg->id; ?>" class="hidden fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" data-dfh-modal>
                        <div class="bg-surface-container border border-primary/50 max-w-lg w-full p-6 space-y-4 hud-brackets max-h-[90vh] overflow-y-auto">
                            <div class="flex justify-between items-start gap-2">
                                <div>
                                    <div class="font-label-sm text-primary uppercase">CHI TIẾT GÓI DỊCH VỤ</div>
                                    <h3 class="font-headline-md text-on-surface mt-1"><?php echo esc_html($pkg->name); ?></h3>
                                </div>
                                <button type="button" class="px-2.5 py-1 border border-white/20 text-xs cursor-pointer" data-dfh-close-modal>✕</button>
                            </div>
                            <img src="<?php echo esc_url($pkgImg); ?>" alt="<?php echo esc_attr($pkg->name); ?>" width="480" height="270" loading="lazy" decoding="async" class="w-full h-48 object-cover border border-white/10">
                            <p class="font-body-sm text-on-surface-variant"><?php echo esc_html($pkg->description); ?></p>
                            <div class="p-3 bg-surface-container-low border border-white/10 space-y-1.5 text-xs tabular-vnd">
                                <div class="flex justify-between"><span>Đơn giá theo giờ:</span><strong class="text-primary"><?php echo esc_html(DFH_DB::vnd((int) $pkg->base_price_vnd)); ?> VNĐ/giờ</strong></div>
                                <div class="flex justify-between"><span>Đội hình yêu cầu:</span><strong><?php echo (int) $pkg->required_escorts; ?> Hộ tống</strong></div>
                                <div class="flex justify-between"><span>Thời lượng đặt:</span><strong>Từ <?php echo (int) $pkg->min_hours; ?> đến <?php echo (int) $pkg->max_hours; ?> giờ</strong></div>
                                <div class="flex justify-between"><span>Phụ phí VIP gói:</span><strong class="text-secondary">+<?php echo esc_html(DFH_DB::vnd((int) $pkg->vip_surcharge_vnd)); ?></strong></div>
                                <div class="flex justify-between"><span>Cơ chế giữ chỗ:</span><strong>Giữ lịch <?php echo (int) DFH_Engine::get_hold_minutes(); ?> phút chống trùng lịch</strong></div>
                            </div>
                            <div class="flex justify-end gap-2">
                                <button type="button" class="tactical-btn-ghost px-4 py-2 text-xs cursor-pointer" data-dfh-close-modal>Đóng</button>
                                <a href="<?php echo esc_url($bookUrl); ?>" class="tactical-btn-primary px-5 py-2 text-xs">Đặt Lịch Ngay</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php
        echo self::modal_script_once();
        echo '</div>';

        return (string) ob_get_clean();
    }

    /**
     * Trang Mua Đồ (tách biệt hoàn toàn với Đặt Lịch Hộ Tống, không dùng giỏ hàng, lọc/tìm kiếm/sắp xếp & tồn kho thực tế).
     */
    public static function render_mua_do(): string
    {
        DFH_Payment_Service::expire_overdue_orders();
        global $wpdb;
        $itemTable = DFH_DB::table('items');

        $q = isset($_GET['q']) ? trim(sanitize_text_field(wp_unslash((string) $_GET['q']))) : '';
        $rarity = isset($_GET['rarity']) ? sanitize_key((string) $_GET['rarity']) : '';
        $stockFilter = isset($_GET['stock']) ? sanitize_key((string) $_GET['stock']) : '';
        $minPrice = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? max(0, (int) $_GET['min_price']) : 0;
        $maxPrice = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? max(0, (int) $_GET['max_price']) : 0;
        $sort = isset($_GET['sort']) ? sanitize_key((string) $_GET['sort']) : 'order';

        $where = ['is_active = 1', 'is_archived = 0'];
        $params = [];
        if ($q !== '') {
            $like = '%' . $wpdb->esc_like($q) . '%';
            $where[] = '(name LIKE %s OR description LIKE %s OR code LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($rarity !== '' && array_key_exists($rarity, DFH_Catalog::rarities())) {
            $where[] = 'rarity = %s';
            $params[] = $rarity;
        }
        if ($minPrice > 0) {
            $where[] = 'price_vnd >= %d';
            $params[] = $minPrice;
        }
        if ($maxPrice > 0) {
            $where[] = 'price_vnd <= %d';
            $params[] = $maxPrice;
        }

        $orderBy = match ($sort) {
            'price_asc' => 'price_vnd ASC, id ASC',
            'price_desc' => 'price_vnd DESC, id ASC',
            'newest' => 'id DESC',
            default => 'sort_order ASC, id ASC',
        };

        $sql = "SELECT * FROM {$itemTable} WHERE " . implode(' AND ', $where) . " ORDER BY {$orderBy}";
        $rawItems = ! empty($params) ? $wpdb->get_results($wpdb->prepare($sql, ...$params)) : $wpdb->get_results($sql);

        $items = [];
        foreach ((array) $rawItems as $it) {
            $avail = DFH_Catalog::available_stock($it);
            if ($stockFilter === 'in_stock' && $avail <= 0) {
                continue;
            }
            if ($stockFilter === 'out_of_stock' && $avail > 0) {
                continue;
            }
            $it->_avail = $avail;
            $items[] = $it;
        }

        $pageTitle = trim((string) get_theme_mod('dfh_svc_mua_do_title', '')) ?: 'Mua Đồ · Kho Vật Phẩm Delta Force';
        $pageDesc = trim((string) get_theme_mod('dfh_svc_mua_do_desc', '')) ?: 'Chọn trực tiếp vật phẩm hiếm có tồn kho thực tế, xác nhận số lượng và thanh toán minh bạch. Không sử dụng giỏ hàng.';
        $bannerImg = trim((string) get_theme_mod('dfh_svc_mua_do_banner', '')) ?: trim((string) get_theme_mod('dfh_svc_mua_do_image', '')) ?: self::asset_url('images/stitch/red-item-matrix.jpg');
        $isLoggedIn = is_user_logged_in();

        ob_start();
        echo '<div class="max-w-7xl mx-auto px-4 lg:px-10 py-10 space-y-6">';
        echo self::flash_html();
        ?>
        <div class="relative overflow-hidden bg-surface-container border border-primary/35 p-6 lg:p-8 hud-brackets">
            <img src="<?php echo esc_url($bannerImg); ?>" alt="<?php echo esc_attr($pageTitle); ?>" width="1200" height="320" loading="eager" decoding="async" class="absolute inset-0 w-full h-full object-cover opacity-15 pointer-events-none">
            <div class="relative z-10 flex flex-wrap justify-between items-center gap-4">
                <div class="space-y-2 max-w-2xl">
                    <span class="font-label-sm text-primary uppercase">KHO VẬT PHẨM · MUA TRỰC TIẾP</span>
                    <h1 class="font-headline-lg uppercase text-on-surface"><?php echo esc_html($pageTitle); ?></h1>
                    <p class="font-body-md text-on-surface-variant"><?php echo esc_html($pageDesc); ?></p>
                </div>
                <div class="p-3 bg-surface-container-low/90 border border-secondary/40 text-xs text-secondary max-w-xs">
                    <strong>Luồng mua trực tiếp:</strong> Chọn vật phẩm → Chọn số lượng → Kiểm tra tổng tiền → Thanh toán → Theo dõi bàn giao. Không dùng giỏ hàng.
                </div>
            </div>
        </div>

        <form method="GET" class="bg-surface-container border border-white/10 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end text-xs">
            <div class="lg:col-span-3">
                <label class="block text-on-surface-variant uppercase mb-1">Tìm vật phẩm</label>
                <input type="text" name="q" value="<?php echo esc_attr($q); ?>" placeholder="Tên hoặc mã vật phẩm..." class="w-full p-2 tactical-input">
            </div>
            <div class="lg:col-span-2">
                <label class="block text-on-surface-variant uppercase mb-1">Độ hiếm</label>
                <select name="rarity" class="w-full p-2 tactical-input">
                    <option value="">Tất cả độ hiếm</option>
                    <?php foreach (DFH_Catalog::rarities() as $rk => $rm) : ?>
                        <option value="<?php echo esc_attr($rk); ?>" <?php selected($rarity, $rk); ?>><?php echo esc_html($rm['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="block text-on-surface-variant uppercase mb-1">Trạng thái kho</label>
                <select name="stock" class="w-full p-2 tactical-input">
                    <option value="">Tất cả</option>
                    <option value="in_stock" <?php selected($stockFilter, 'in_stock'); ?>>Còn hàng</option>
                    <option value="out_of_stock" <?php selected($stockFilter, 'out_of_stock'); ?>>Hết hàng</option>
                </select>
            </div>
            <div class="lg:col-span-1">
                <label class="block text-on-surface-variant uppercase mb-1">Giá từ</label>
                <input type="number" name="min_price" min="0" step="10000" value="<?php echo $minPrice > 0 ? (int) $minPrice : ''; ?>" placeholder="0" class="w-full p-2 tactical-input">
            </div>
            <div class="lg:col-span-1">
                <label class="block text-on-surface-variant uppercase mb-1">Giá đến</label>
                <input type="number" name="max_price" min="0" step="10000" value="<?php echo $maxPrice > 0 ? (int) $maxPrice : ''; ?>" placeholder="Tối đa" class="w-full p-2 tactical-input">
            </div>
            <div class="lg:col-span-2">
                <label class="block text-on-surface-variant uppercase mb-1">Sắp xếp</label>
                <select name="sort" class="w-full p-2 tactical-input">
                    <option value="order" <?php selected($sort, 'order'); ?>>Thứ tự ưu tiên</option>
                    <option value="price_asc" <?php selected($sort, 'price_asc'); ?>>Giá thấp → cao</option>
                    <option value="price_desc" <?php selected($sort, 'price_desc'); ?>>Giá cao → thấp</option>
                    <option value="newest" <?php selected($sort, 'newest'); ?>>Mới nhất</option>
                </select>
            </div>
            <div class="lg:col-span-1 flex gap-1">
                <button type="submit" class="tactical-btn-primary w-full py-2 text-xs cursor-pointer">Lọc</button>
            </div>
        </form>

        <?php if (empty($items)) : ?>
            <div class="p-8 bg-surface-container border border-white/10 text-center text-on-surface-variant space-y-2">
                <div>Không tìm thấy vật phẩm nào khớp bộ lọc hiện tại.</div>
                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('mua-do')); ?>" class="tactical-btn-ghost inline-block px-4 py-2 text-xs">Xóa Bộ Lọc</a>
            </div>
        <?php else : ?>
            <div class="dfh-dynamic-grid">
                <?php foreach ($items as $it) :
                    $avail = (int) $it->_avail;
                    $inStock = $avail > 0;
                    $itImg = self::asset_url(! empty($it->image_url) ? $it->image_url : 'images/stitch/red-item-matrix.jpg', 'db:items:' . (int) $it->id);
                    ?>
                    <article class="dfh-equal-card bg-surface-container border border-white/15 p-5 hud-brackets">
                        <div class="relative mb-3 overflow-hidden border border-white/10">
                            <img src="<?php echo esc_url($itImg); ?>" alt="<?php echo esc_attr($it->name); ?>" width="400" height="225" class="w-full h-44 object-cover" data-dft-gim-slot="db:items:<?php echo (int) $it->id; ?>" loading="lazy" decoding="async">
                            <span class="absolute top-2 right-2 px-2 py-0.5 text-[11px] font-label-sm uppercase <?php echo $inStock ? 'bg-primary/20 text-primary border border-primary/50' : 'bg-error-container/70 text-error border border-error/60'; ?>">
                                <?php echo $inStock ? ('Còn hàng: ' . $avail) : 'Hết hàng'; ?>
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <?php echo DFH_Catalog::rarity_badge_html((string) $it->rarity); ?>
                            <span class="text-[11px] font-mono text-on-surface-variant"><?php echo esc_html($it->code); ?></span>
                        </div>
                        <h2 class="font-headline-sm text-on-surface mb-2"><?php echo esc_html($it->name); ?></h2>
                        <p class="font-body-sm text-on-surface-variant flex-1 mb-4"><?php echo esc_html((string) $it->description); ?></p>
                        <div class="mt-auto pt-3 border-t border-white/10 space-y-3">
                            <div class="flex items-baseline justify-between">
                                <span class="text-xs text-on-surface-variant">Tồn kho: <strong class="<?php echo $inStock ? 'text-primary' : 'text-error'; ?>"><?php echo $avail; ?></strong></span>
                                <div class="text-xl font-bold text-primary tabular-vnd"><?php echo esc_html(DFH_DB::vnd((int) $it->price_vnd)); ?></div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" class="tactical-btn-ghost py-2 text-label-sm cursor-pointer" data-dfh-open-modal="dfh-item-detail-<?php echo (int) $it->id; ?>">Xem Chi Tiết</button>
                                <?php if ($inStock) : ?>
                                    <button type="button" class="tactical-btn-primary py-2 text-label-sm cursor-pointer" data-dfh-open-modal="dfh-item-buy-<?php echo (int) $it->id; ?>">Mua Ngay</button>
                                <?php else : ?>
                                    <button type="button" disabled class="py-2 text-label-sm bg-surface-container-high border border-white/10 text-on-surface-variant opacity-60 cursor-not-allowed">Hết Hàng</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>

                    <!-- Modal Xem chi tiết vật phẩm -->
                    <div id="dfh-item-detail-<?php echo (int) $it->id; ?>" class="hidden fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" data-dfh-modal>
                        <div class="bg-surface-container border border-primary/50 max-w-lg w-full p-6 space-y-4 hud-brackets max-h-[90vh] overflow-y-auto">
                            <div class="flex justify-between items-start gap-2">
                                <div>
                                    <?php echo DFH_Catalog::rarity_badge_html((string) $it->rarity); ?>
                                    <h3 class="font-headline-md text-on-surface mt-1"><?php echo esc_html($it->name); ?></h3>
                                </div>
                                <button type="button" class="px-2.5 py-1 border border-white/20 text-xs cursor-pointer" data-dfh-close-modal>✕</button>
                            </div>
                            <img src="<?php echo esc_url($itImg); ?>" alt="<?php echo esc_attr($it->name); ?>" width="480" height="270" loading="lazy" decoding="async" class="w-full h-48 object-cover border border-white/10">
                            <p class="font-body-sm text-on-surface-variant"><?php echo esc_html((string) $it->description); ?></p>
                            <div class="p-3 bg-surface-container-low border border-white/10 space-y-1 text-xs tabular-vnd">
                                <div class="flex justify-between"><span>Mã vật phẩm:</span><code><?php echo esc_html($it->code); ?></code></div>
                                <div class="flex justify-between"><span>Giá bán:</span><strong class="text-primary"><?php echo esc_html(DFH_DB::vnd((int) $it->price_vnd)); ?></strong></div>
                                <div class="flex justify-between"><span>Số lượng còn lại:</span><strong class="<?php echo $inStock ? 'text-primary' : 'text-error'; ?>"><?php echo $avail; ?></strong></div>
                            </div>
                            <div class="flex justify-end gap-2">
                                <button type="button" class="tactical-btn-ghost px-4 py-2 text-xs cursor-pointer" data-dfh-close-modal>Đóng</button>
                                <?php if ($inStock) : ?>
                                    <button type="button" class="tactical-btn-primary px-5 py-2 text-xs cursor-pointer" data-dfh-close-modal data-dfh-open-modal="dfh-item-buy-<?php echo (int) $it->id; ?>">Mua Ngay</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Mua Ngay trực tiếp (KHÔNG giỏ hàng, KHÔNG chọn lịch Hộ tống, KHÔNG thời lượng) -->
                    <?php if ($inStock) : ?>
                    <div id="dfh-item-buy-<?php echo (int) $it->id; ?>" class="hidden fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" data-dfh-modal>
                        <div class="bg-surface-container border border-primary/50 max-w-lg w-full p-6 space-y-4 hud-brackets max-h-[90vh] overflow-y-auto">
                            <div class="flex justify-between items-start gap-2">
                                <div>
                                    <div class="font-label-sm text-primary uppercase">MUA ĐỒ TRỰC TIẾP · KHÔNG CẦN LỊCH HỘ TỐNG</div>
                                    <h3 class="font-headline-md text-on-surface mt-1"><?php echo esc_html($it->name); ?></h3>
                                </div>
                                <button type="button" class="px-2.5 py-1 border border-white/20 text-xs cursor-pointer" data-dfh-close-modal>✕</button>
                            </div>
                            <?php if (! $isLoggedIn) : ?>
                                <div class="p-4 bg-surface-container-low border border-secondary/40 text-sm text-on-surface-variant space-y-3">
                                    <div>Vui lòng đăng nhập để giữ tồn kho và thanh toán đơn Mua Đồ của bạn.</div>
                                    <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dang-nhap')); ?>" class="tactical-btn-primary inline-block px-5 py-2 text-xs">Đăng Nhập Ngay</a>
                                </div>
                            <?php else : ?>
                                <form method="POST" class="space-y-3" data-dfh-item-form data-unit-price="<?php echo (int) $it->price_vnd; ?>">
                                    <?php wp_nonce_field('dfh_buy_item', '_dfh_nonce'); ?>
                                    <input type="hidden" name="dfh_action" value="buy_item">
                                    <input type="hidden" name="item_id" value="<?php echo (int) $it->id; ?>">
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-xs uppercase text-on-surface-variant mb-1">Số lượng (Còn <?php echo $avail; ?>) *</label>
                                            <input type="number" name="item_qty" value="1" min="1" max="<?php echo $avail; ?>" required class="w-full p-2.5 tactical-input" data-dfh-item-qty>
                                        </div>
                                        <div>
                                            <label class="block text-xs uppercase text-on-surface-variant mb-1">UID Game công khai *</label>
                                            <input type="text" name="game_uid" required placeholder="VD: DF-88991234" class="w-full p-2.5 tactical-input">
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-xs uppercase text-on-surface-variant mb-1">Mã giảm giá (Tùy chọn)</label>
                                        <input type="text" name="coupon_code" placeholder="VD: DELTA10" class="w-full p-2.5 tactical-input uppercase">
                                    </div>
                                    <div class="p-3 bg-surface-container-low border border-primary/35 flex justify-between items-center tabular-vnd">
                                        <span class="text-xs text-on-surface-variant">Tổng tạm tính (hệ thống tự xác thực giá):</span>
                                        <strong class="text-lg text-primary" data-dfh-item-total><?php echo esc_html(DFH_DB::vnd((int) $it->price_vnd)); ?></strong>
                                    </div>
                                    <div class="text-[11px] text-secondary">Hệ thống giữ tồn kho trong <?php echo (int) DFH_Engine::get_hold_minutes(); ?> phút để bạn hoàn tất thanh toán. Tuyệt đối không cung cấp mật khẩu tài khoản game.</div>
                                    <button type="submit" class="tactical-btn-primary w-full py-2.5 text-label-md cursor-pointer">Xác Nhận &amp; Chuyển Sang Thanh Toán</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php
        echo self::modal_script_once();
        echo '</div>';

        return (string) ob_get_clean();
    }

    /**
     * Trang Safe Box 3×3 — ảnh từng chương, giá từng chương & giá Full, số lượng nhiệm vụ, chọn nhiều chương & tiến độ thực tế.
     */
    public static function render_safebox(): string
    {
        global $wpdb;
        $chapTable = DFH_DB::table('safebox_chapters');
        $pkgTable = DFH_DB::table('packages');
        $chapters = (array) $wpdb->get_results("SELECT * FROM {$chapTable} WHERE is_active = 1 AND is_archived = 0 ORDER BY sort_order ASC, id ASC");
        $fullPkg = $wpdb->get_row("SELECT * FROM {$pkgTable} WHERE code = 'safebox-full' AND is_active = 1 AND is_archived = 0 LIMIT 1");

        $totalMissions = 0;
        $sumChaptersPrice = 0;
        foreach ($chapters as $ch) {
            $tasks = json_decode((string) $ch->tasks_json, true);
            $ch->_tasks = is_array($tasks) ? $tasks : [];
            $totalMissions += count($ch->_tasks);
            $sumChaptersPrice += (int) $ch->price_vnd;
        }
        $fullPrice = $fullPkg ? (int) $fullPkg->base_price_vnd : $sumChaptersPrice;
        $fullImg = self::asset_url($fullPkg && ! empty($fullPkg->image_url) ? $fullPkg->image_url : 'images/stitch/safe-box-3x3.jpg');

        $pageTitle = trim((string) get_theme_mod('dfh_svc_safe_box_title', '')) ?: 'Mở Khóa Safe Box 3×3 · Theo Chương & Gói Trọn Bộ';
        $pageDesc = trim((string) get_theme_mod('dfh_svc_safe_box_desc', '')) ?: 'Chọn mua trọn gói 3×3 tiết kiệm hoặc chọn lẻ một hay nhiều chương còn thiếu. Tiến độ nhiệm vụ đồng bộ trực tiếp trong Bảng điều khiển đơn hàng.';
        $bannerImg = trim((string) get_theme_mod('dfh_svc_safe_box_banner', '')) ?: trim((string) get_theme_mod('dfh_svc_safe_box_image', '')) ?: $fullImg;

        // Tiến độ hoàn thành Safe Box thực tế của khách đang đăng nhập
        $userProgress = [];
        if (is_user_logged_in()) {
            $uid = get_current_user_id();
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT st.chapter_code, COUNT(*) AS total_cnt, SUM(CASE WHEN st.status = "completed" THEN 1 ELSE 0 END) AS done_cnt
                 FROM ' . DFH_DB::table('safebox_tasks') . ' st
                 INNER JOIN ' . DFH_DB::table('orders') . ' o ON o.id = st.order_id
                 WHERE o.customer_id = %d AND o.service_status != "cancelled"
                 GROUP BY st.chapter_code',
                $uid
            ));
            foreach ((array) $rows as $r) {
                $userProgress[(string) $r->chapter_code] = ['done' => (int) $r->done_cnt, 'total' => (int) $r->total_cnt];
            }
        }

        ob_start();
        echo '<div class="max-w-7xl mx-auto px-4 lg:px-10 py-10 space-y-6">';
        echo self::flash_html();
        ?>
        <div class="relative overflow-hidden bg-surface-container border border-primary/35 p-6 lg:p-8 hud-brackets">
            <img src="<?php echo esc_url($bannerImg); ?>" alt="<?php echo esc_attr($pageTitle); ?>" width="1200" height="320" loading="eager" decoding="async" class="absolute inset-0 w-full h-full object-cover opacity-15 pointer-events-none">
            <div class="relative z-10 flex flex-wrap justify-between items-center gap-4">
                <div class="space-y-2 max-w-2xl">
                    <span class="font-label-sm text-primary uppercase">NHIỆM VỤ SAFE BOX 3×3 · THEO DÕI TIẾN ĐỘ</span>
                    <h1 class="font-headline-lg uppercase text-on-surface"><?php echo esc_html($pageTitle); ?></h1>
                    <p class="font-body-md text-on-surface-variant"><?php echo esc_html($pageDesc); ?></p>
                </div>
                <div class="p-4 bg-surface-container-low/90 border border-primary/40 text-right tabular-vnd">
                    <div class="font-label-sm text-on-surface-variant uppercase">Tổng quy mô chiến dịch</div>
                    <div class="text-xl font-bold text-primary"><?php echo count($chapters); ?> Chương · <?php echo (int) $totalMissions; ?> Nhiệm Vụ</div>
                </div>
            </div>
        </div>

        <?php if (! empty($userProgress)) : ?>
        <div class="p-4 bg-surface-container border border-primary/40 space-y-2">
            <div class="font-label-sm text-primary uppercase">TIẾN ĐỘ SAFE BOX 3×3 HIỆN TẠI CỦA BẠN</div>
            <div class="flex flex-wrap gap-3 text-xs">
                <?php foreach ($userProgress as $cc => $st) :
                    $pct = $st['total'] > 0 ? (int) round(($st['done'] * 100) / $st['total']) : 0;
                    ?>
                    <div class="px-3 py-1.5 bg-surface-container-low border border-white/15">
                        <strong class="text-primary"><?php echo esc_html($cc); ?>:</strong>
                        <span><?php echo $st['done']; ?>/<?php echo $st['total']; ?> nhiệm vụ (<?php echo $pct; ?>%)</span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <form method="POST" class="space-y-6" data-dfh-safebox-form data-full-price="<?php echo (int) $fullPrice; ?>">
            <?php wp_nonce_field('dfh_book_safebox', '_dfh_nonce'); ?>
            <input type="hidden" name="dfh_action" value="book_safebox">

            <!-- Chọn chế độ Gói Full hoặc Chọn Từng Chương -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
                <div class="lg:col-span-5 bg-surface-container border border-secondary/50 p-5 hud-brackets flex flex-col justify-between space-y-4">
                    <div class="space-y-3">
                        <img src="<?php echo esc_url($fullImg); ?>" alt="Safe Box 3x3 Full" width="480" height="270" loading="lazy" decoding="async" class="w-full h-44 object-cover border border-white/10">
                        <div class="flex justify-between items-center">
                            <span class="font-label-sm text-secondary uppercase">GÓI TRỌN BỘ SAFE BOX 3×3</span>
                            <span class="text-xs px-2 py-0.5 bg-secondary/20 text-secondary"><?php echo count($chapters); ?> Chương · <?php echo $totalMissions; ?> NV</span>
                        </div>
                        <h2 class="font-headline-md text-on-surface"><?php echo esc_html($fullPkg ? $fullPkg->name : 'Trọn Bộ Safe Box 3×3'); ?></h2>
                        <p class="font-body-sm text-on-surface-variant"><?php echo esc_html($fullPkg ? $fullPkg->description : 'Mở khóa trọn bộ các chương nhiệm vụ Safe Box 3×3 kèm bảng theo dõi từng mục tiêu.'); ?></p>
                    </div>
                    <div class="pt-3 border-t border-white/10 space-y-2">
                        <div class="flex items-baseline justify-between tabular-vnd">
                            <span class="text-xs text-on-surface-variant">Giá trọn gói:</span>
                            <strong class="text-2xl text-secondary"><?php echo esc_html(DFH_DB::vnd($fullPrice)); ?></strong>
                        </div>
                        <label class="flex items-center gap-2 p-2.5 bg-surface-container-low border border-secondary/40 cursor-pointer text-xs">
                            <input type="radio" name="safebox_mode" value="full" checked data-dfh-sb-mode>
                            <span class="font-bold text-on-surface">Chọn Gói Trọn Bộ Safe Box 3×3 (tất cả <?php echo count($chapters); ?> chương)</span>
                        </label>
                    </div>
                </div>

                <div class="lg:col-span-7 bg-surface-container border border-white/15 p-5 space-y-4">
                    <div class="flex flex-wrap justify-between items-center gap-2">
                        <div>
                            <div class="font-label-sm text-primary uppercase">HOẶC CHỌN LẺ 1 HOẶC NHIỀU CHƯƠNG</div>
                            <h2 class="font-headline-sm text-on-surface">Danh Sách Các Chương Safe Box 3×3</h2>
                        </div>
                        <label class="flex items-center gap-2 px-3 py-1.5 bg-surface-container-low border border-primary/40 cursor-pointer text-xs">
                            <input type="radio" name="safebox_mode" value="chapters" data-dfh-sb-mode>
                            <span class="text-primary font-bold">Chế độ chọn từng chương</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <?php foreach ($chapters as $ch) :
                            $chImg = self::asset_url(! empty($ch->image_url) ? $ch->image_url : 'images/stitch/safe-box-3x3.jpg', 'db:safebox_chapters:' . (int) $ch->id);
                            $prog = $userProgress[$ch->chapter_code] ?? null;
                            ?>
                            <div class="dfh-equal-card bg-surface-container-low border border-white/10 p-4 space-y-2.5">
                                <img src="<?php echo esc_url($chImg); ?>" alt="<?php echo esc_attr($ch->title); ?>" width="400" height="225" class="w-full h-32 object-cover border border-white/10" data-dft-gim-slot="db:safebox_chapters:<?php echo (int) $ch->id; ?>" loading="lazy" decoding="async">
                                <div class="flex justify-between items-center text-[11px]">
                                    <span class="font-mono text-primary font-bold"><?php echo esc_html($ch->chapter_code); ?></span>
                                    <span class="text-on-surface-variant"><?php echo count($ch->_tasks); ?> nhiệm vụ</span>
                                </div>
                                <h3 class="font-headline-sm text-on-surface"><?php echo esc_html($ch->title); ?></h3>
                                <p class="text-xs text-on-surface-variant flex-1"><?php echo esc_html((string) $ch->description); ?></p>
                                <?php if (! empty($ch->_tasks)) : ?>
                                    <ul class="text-[11px] text-on-surface-variant list-disc pl-4 space-y-0.5">
                                        <?php foreach ($ch->_tasks as $t) : ?>
                                            <li><?php echo esc_html((string) $t); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                                <?php if ($prog) : ?>
                                    <div class="text-[11px] text-primary">Tiến độ của bạn: <?php echo $prog['done']; ?>/<?php echo $prog['total']; ?> nhiệm vụ</div>
                                <?php endif; ?>
                                <div class="mt-auto pt-2 border-t border-white/10 flex items-center justify-between">
                                    <strong class="text-primary tabular-vnd"><?php echo esc_html(DFH_DB::vnd((int) $ch->price_vnd)); ?></strong>
                                    <label class="inline-flex items-center gap-1.5 text-xs cursor-pointer">
                                        <input type="checkbox" name="chapter_ids[]" value="<?php echo (int) $ch->id; ?>" data-price="<?php echo (int) $ch->price_vnd; ?>" data-dfh-sb-chap>
                                        <span>Chọn chương</span>
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Thanh xác nhận & chuyển sang Checkout -->
            <div class="bg-surface-container border border-primary/40 p-5 grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
                <?php if (! is_user_logged_in()) : ?>
                    <div class="lg:col-span-12 flex flex-wrap justify-between items-center gap-3">
                        <span class="text-sm text-on-surface-variant">Vui lòng đăng nhập để đặt gói Safe Box 3×3 và theo dõi tiến độ từng nhiệm vụ.</span>
                        <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dang-nhap')); ?>" class="tactical-btn-primary px-5 py-2.5 text-label-sm">Đăng Nhập Ngay</a>
                    </div>
                <?php else : ?>
                    <div class="lg:col-span-4">
                        <label class="block text-xs uppercase text-on-surface-variant mb-1">UID Game công khai *</label>
                        <input type="text" name="game_uid" required placeholder="VD: DF-88991234" class="w-full p-2.5 tactical-input">
                    </div>
                    <div class="lg:col-span-3">
                        <label class="block text-xs uppercase text-on-surface-variant mb-1">Mã giảm giá (Tùy chọn)</label>
                        <input type="text" name="coupon_code" placeholder="VD: DELTA10" class="w-full p-2.5 tactical-input uppercase">
                    </div>
                    <div class="lg:col-span-2 tabular-vnd">
                        <div class="text-xs text-on-surface-variant uppercase">Tổng tạm tính</div>
                        <div class="text-xl font-bold text-primary" data-dfh-sb-total><?php echo esc_html(DFH_DB::vnd($fullPrice)); ?></div>
                    </div>
                    <div class="lg:col-span-3">
                        <button type="submit" class="tactical-btn-primary w-full py-3 text-label-sm cursor-pointer">Đặt Safe Box &amp; Thanh Toán</button>
                    </div>
                <?php endif; ?>
            </div>
        </form>
        <?php
        echo self::modal_script_once();
        echo '</div>';

        return (string) ob_get_clean();
    }

    /**
     * Trang Nạp Game — hình ảnh gói, số Delta Coins, giá VNĐ, kiểm tra UID công khai, TUYỆT ĐỐI KHÔNG mật khẩu/OTP, Sandbox.
     */
    public static function render_topup(): string
    {
        global $wpdb;
        $svc = $wpdb->get_row("SELECT * FROM " . DFH_DB::table('services') . " WHERE slug = 'nap-game' OR service_type = 'topup' LIMIT 1");
        $packages = $svc
            ? $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE service_id = %d AND is_active = 1 AND is_archived = 0 ORDER BY sort_order ASC, id ASC', (int) $svc->id))
            : [];

        $pageTitle = trim((string) get_theme_mod('dfh_svc_nap_game_title', '')) ?: 'Nạp Game · Delta Coins (Chế Độ Thử Nghiệm)';
        $pageDesc = trim((string) get_theme_mod('dfh_svc_nap_game_desc', '')) ?: 'Chọn gói Delta Coins phù hợp, chỉ cần nhập UID Game công khai. Tuyệt đối không thu thập mật khẩu hay mã OTP.';
        $bannerImg = trim((string) get_theme_mod('dfh_svc_nap_game_banner', '')) ?: trim((string) get_theme_mod('dfh_svc_nap_game_image', '')) ?: self::asset_url('images/stitch/cust-dash-02.jpg');

        ob_start();
        echo '<div class="max-w-7xl mx-auto px-4 lg:px-10 py-10 space-y-6">';
        echo self::flash_html();
        ?>
        <div class="relative overflow-hidden bg-surface-container border border-primary/35 p-6 lg:p-8 hud-brackets">
            <img src="<?php echo esc_url($bannerImg); ?>" alt="<?php echo esc_attr($pageTitle); ?>" width="1200" height="320" loading="eager" decoding="async" class="absolute inset-0 w-full h-full object-cover opacity-15 pointer-events-none">
            <div class="relative z-10 space-y-2 max-w-3xl">
                <span class="font-label-sm text-secondary uppercase">NẠP GAME DELTA COINS · CHẾ ĐỘ THỬ NGHIỆM</span>
                <h1 class="font-headline-lg uppercase text-on-surface"><?php echo esc_html($pageTitle); ?></h1>
                <p class="font-body-md text-on-surface-variant"><?php echo esc_html($pageDesc); ?></p>
            </div>
        </div>

        <div class="p-4 bg-secondary/10 border border-secondary/50 text-secondary text-xs sm:text-sm">
            <strong>CAM KẾT AN TOÀN &amp; TUÂN THỦ:</strong> Dịch vụ Nạp Game hiện hoạt động ở <strong>chế độ thử nghiệm</strong> (chỉ kết nối thật khi có nhà cung cấp được ủy quyền). Hệ thống <strong>CHỈ yêu cầu UID công khai</strong> — tuyệt đối không nhập mật khẩu tài khoản game, email đăng nhập hoặc mã OTP.
        </div>

        <?php if (empty($packages)) : ?>
            <div class="p-6 bg-surface-container border border-white/10 text-on-surface-variant">Hiện chưa có gói Nạp Game nào đang mở. Quản trị viên có thể thêm tại Quản trị WordPress → Delta Force Hub → Quản lý dịch vụ → Tab Nạp Game.</div>
        <?php else : ?>
            <div class="dfh-dynamic-grid">
                <?php foreach ($packages as $pkg) :
                    $pkgImg = self::asset_url(! empty($pkg->image_url) ? $pkg->image_url : 'images/stitch/cust-dash-02.jpg', 'db:packages:' . (int) $pkg->id);
                    $coins = (int) ($pkg->delta_coins ?? 0);
                    ?>
                    <article class="dfh-equal-card bg-surface-container border border-white/15 p-5 hud-brackets">
                        <div class="relative mb-3 overflow-hidden border border-white/10">
                            <img src="<?php echo esc_url($pkgImg); ?>" alt="<?php echo esc_attr($pkg->name); ?>" width="400" height="225" class="w-full h-40 object-cover" data-dft-gim-slot="db:packages:<?php echo (int) $pkg->id; ?>" loading="lazy" decoding="async">
                            <?php if ($coins > 0) : ?>
                                <span class="absolute top-2 left-2 px-2.5 py-0.5 text-xs font-bold bg-black/85 text-secondary border border-secondary/60">+<?php echo number_format($coins, 0, ',', '.'); ?> Delta Coins</span>
                            <?php endif; ?>
                            <span class="absolute top-2 right-2 px-2 py-0.5 text-[10px] uppercase bg-black/80 text-primary border border-primary/40">Thử nghiệm</span>
                        </div>
                        <div class="font-label-sm text-on-surface-variant uppercase mb-1"><?php echo esc_html(strtoupper($pkg->code)); ?></div>
                        <h2 class="font-headline-sm text-on-surface mb-2"><?php echo esc_html($pkg->name); ?></h2>
                        <p class="font-body-sm text-on-surface-variant flex-1 mb-4"><?php echo esc_html((string) $pkg->description); ?></p>
                        <div class="mt-auto pt-3 border-t border-white/10 space-y-3">
                            <div class="flex items-baseline justify-between tabular-vnd">
                                <span class="text-xs text-on-surface-variant"><?php echo $coins > 0 ? (number_format($coins, 0, ',', '.') . ' Coins') : 'Gói tiêu chuẩn'; ?></span>
                                <strong class="text-xl text-primary"><?php echo esc_html(DFH_DB::vnd((int) $pkg->base_price_vnd)); ?></strong>
                            </div>
                            <button type="button" class="tactical-btn-primary w-full py-2.5 text-label-sm cursor-pointer" data-dfh-open-modal="dfh-topup-buy-<?php echo (int) $pkg->id; ?>">Chọn Nạp Gói Này</button>
                        </div>
                    </article>

                    <div id="dfh-topup-buy-<?php echo (int) $pkg->id; ?>" class="hidden fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4" data-dfh-modal>
                        <div class="bg-surface-container border border-primary/50 max-w-md w-full p-6 space-y-4 hud-brackets">
                            <div class="flex justify-between items-start gap-2">
                                <div>
                                    <div class="font-label-sm text-secondary uppercase">NẠP GAME THỬ NGHIỆM · CHỈ CẦN UID</div>
                                    <h3 class="font-headline-md text-on-surface mt-1"><?php echo esc_html($pkg->name); ?></h3>
                                </div>
                                <button type="button" class="px-2.5 py-1 border border-white/20 text-xs cursor-pointer" data-dfh-close-modal>✕</button>
                            </div>
                            <?php if (! is_user_logged_in()) : ?>
                                <div class="p-4 bg-surface-container-low border border-secondary/40 text-sm text-on-surface-variant space-y-3">
                                    <div>Vui lòng đăng nhập để tạo đơn Nạp Game (chế độ thử nghiệm).</div>
                                    <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dang-nhap')); ?>" class="tactical-btn-primary inline-block px-5 py-2 text-xs">Đăng Nhập Ngay</a>
                                </div>
                            <?php else : ?>
                                <form method="POST" class="space-y-3">
                                    <?php wp_nonce_field('dfh_buy_topup', '_dfh_nonce'); ?>
                                    <input type="hidden" name="dfh_action" value="buy_topup">
                                    <input type="hidden" name="package_id" value="<?php echo (int) $pkg->id; ?>">
                                    <div class="p-3 bg-surface-container-low border border-white/10 text-xs tabular-vnd space-y-1">
                                        <div class="flex justify-between"><span>Gói chọn:</span><strong><?php echo esc_html($pkg->name); ?></strong></div>
                                        <?php if ($coins > 0) : ?>
                                            <div class="flex justify-between"><span>Số Delta Coins:</span><strong class="text-secondary">+<?php echo number_format($coins, 0, ',', '.'); ?> Coins</strong></div>
                                        <?php endif; ?>
                                        <div class="flex justify-between"><span>Giá thanh toán:</span><strong class="text-primary"><?php echo esc_html(DFH_DB::vnd((int) $pkg->base_price_vnd)); ?></strong></div>
                                    </div>
                                    <div>
                                        <label class="block text-xs uppercase text-on-surface-variant mb-1">UID Game công khai (3–40 ký tự) *</label>
                                        <input type="text" name="game_uid" required pattern="[A-Za-z0-9_\-]{3,40}" placeholder="VD: DF-88991234" class="w-full p-2.5 tactical-input">
                                        <div class="text-[11px] text-secondary mt-1">Chỉ nhập UID công khai. Tuyệt đối KHÔNG nhập mật khẩu hay mã OTP.</div>
                                    </div>
                                    <div>
                                        <label class="block text-xs uppercase text-on-surface-variant mb-1">Mã giảm giá (Tùy chọn)</label>
                                        <input type="text" name="coupon_code" placeholder="VD: DELTA10" class="w-full p-2.5 tactical-input uppercase">
                                    </div>
                                    <button type="submit" class="tactical-btn-primary w-full py-2.5 text-label-md cursor-pointer">Tạo Đơn Nạp &amp; Thanh Toán</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php
        echo self::modal_script_once();
        echo '</div>';

        return (string) ob_get_clean();
    }

    private static function modal_script_once(): string
    {
        static $emitted = false;
        if ($emitted) {
            return '';
        }
        $emitted = true;

        return '<script>(function(){if(window.__dfhModalInit)return;window.__dfhModalInit=true;document.addEventListener("click",function(e){var o=e.target.closest("[data-dfh-open-modal]");if(o){var m=document.getElementById(o.getAttribute("data-dfh-open-modal"));if(m)m.classList.remove("hidden");}var c=e.target.closest("[data-dfh-close-modal]");if(c){var p=c.closest("[data-dfh-modal]");if(p)p.classList.add("hidden");}if(e.target.hasAttribute("data-dfh-modal")){e.target.classList.add("hidden");}});var fmt=function(n){return new Intl.NumberFormat("vi-VN").format(Math.max(0,n||0))+"₫";};document.querySelectorAll("[data-dfh-item-form]").forEach(function(f){var u=parseInt(f.getAttribute("data-unit-price")||"0",10);var q=f.querySelector("[data-dfh-item-qty]");var t=f.querySelector("[data-dfh-item-total]");if(q&&t){var upd=function(){var v=Math.max(1,parseInt(q.value||"1",10));t.textContent=fmt(u*v);};q.addEventListener("input",upd);q.addEventListener("change",upd);}});document.querySelectorAll("[data-dfh-safebox-form]").forEach(function(f){var fullP=parseInt(f.getAttribute("data-full-price")||"0",10);var tot=f.querySelector("[data-dfh-sb-total]");var modes=f.querySelectorAll("[data-dfh-sb-mode]");var chaps=f.querySelectorAll("[data-dfh-sb-chap]");var calc=function(){var selMode="full";modes.forEach(function(m){if(m.checked)selMode=m.value;});if(selMode==="full"){if(tot)tot.textContent=fmt(fullP);return;}var s=0;chaps.forEach(function(cb){if(cb.checked)s+=parseInt(cb.getAttribute("data-price")||"0",10);});if(tot)tot.textContent=fmt(s);};modes.forEach(function(m){m.addEventListener("change",calc);});chaps.forEach(function(cb){cb.addEventListener("change",function(){if(cb.checked){modes.forEach(function(m){if(m.value==="chapters")m.checked=true;});}calc();});});});})();</script>';
    }

    public static function render_escorts(): string
    {
        global $wpdb;
        $tierFilter = sanitize_key((string) ($_GET['tier'] ?? 'all'));
        $escorts = $wpdb->get_results("SELECT * FROM " . DFH_DB::table('escort_profiles') . " WHERE status = 'active' AND deleted_at IS NULL ORDER BY rating_avg DESC");
        $filtered = [];
        foreach ((array) $escorts as $e) {
            $nt = DFH_Escorts::normalize_tier((string) $e->tier);
            if ($tierFilter === 'all' || $tierFilter === $nt) {
                $filtered[] = $e;
            }
        }
        $pageUrl = DFH_Roles_Auth::page_url('ho-tong');
        ob_start();
        echo '<div class="max-w-7xl mx-auto px-4 lg:px-10 py-10 space-y-6">';
        echo '<div class="flex flex-wrap justify-between items-center gap-3"><div><div class="font-label-sm text-primary uppercase">ĐỘI NGŨ HỘ TỐNG ĐÃ XÁC THỰC · TIER-S / TIER-A / TIER-B</div><h1 class="font-headline-lg uppercase text-on-surface">Đội Ngũ Hộ Tống Delta Force</h1></div>';
        echo '<div class="flex flex-wrap gap-2 text-xs">';
        foreach (['all' => 'Tất cả', 'tier_s' => 'TIER-S (Cao cấp)', 'tier_a' => 'TIER-A (Chuyên nghiệp)', 'tier_b' => 'TIER-B (Tiêu chuẩn)'] as $tk => $tl) {
            $cls = $tierFilter === $tk ? 'tactical-btn-primary' : 'tactical-btn-ghost';
            echo '<a href="' . esc_url($tk === 'all' ? $pageUrl : add_query_arg('tier', $tk, $pageUrl)) . '" class="' . $cls . ' px-3 py-1.5">' . esc_html($tl) . '</a>';
        }
        echo '</div></div>';
        if (empty($filtered)) {
            echo '<div class="p-6 bg-surface-container border border-white/10 text-on-surface-variant">Chưa có hồ sơ Hộ tống nào khớp bộ lọc. Quản trị viên có thể thêm tại Quản trị WordPress → Delta Force Hub → Quản lý hộ tống.</div>';
        } else {
            echo '<div class="dfh-dynamic-grid">';
            foreach ($filtered as $esc) {
                $av = ! empty($esc->avatar_url) ? self::asset_url((string) $esc->avatar_url, 'db:escort_profiles:' . (int) $esc->id) : get_avatar_url((int) $esc->user_id, ['size' => 96]);
                $tierExtra = DFH_Escorts::tier_surcharge_vnd((string) $esc->tier);
                echo '<div class="dfh-equal-card bg-surface-container border border-white/10 p-5 space-y-3 hud-brackets">';
                echo '<div class="flex items-center gap-3"><img src="' . esc_url($av) . '" alt="' . esc_attr($esc->callsign) . '" width="48" height="48" class="w-12 h-12 rounded object-cover border border-primary/40" data-dft-gim-slot="db:escort_profiles:' . (int) $esc->id . '" loading="lazy" decoding="async"><div class="min-w-0 flex-1"><div class="flex justify-between items-center gap-2"><strong class="font-headline-sm text-on-surface truncate">' . esc_html($esc->callsign) . '</strong>' . DFH_Escorts::tier_badge_html((string) $esc->tier) . '</div><div class="text-[11px] text-on-surface-variant">' . esc_html(DFH_Escorts::tiers()[DFH_Escorts::normalize_tier((string) $esc->tier)]['desc']) . '</div></div></div>';
                echo '<div class="font-label-sm text-on-surface-variant tabular-vnd">K/D: ' . esc_html($esc->kd_ratio) . ' · Tỷ lệ thắng: ' . esc_html($esc->win_rate) . '% · ' . ((int) $esc->rating_count > 0 ? ('★ ' . esc_html($esc->rating_avg) . ' (' . (int) $esc->rating_count . ')') : 'Chưa có đánh giá') . '</div>';
                echo '<div class="font-label-sm text-primary tabular-vnd">Đơn hoàn thành: ' . (int) $esc->completed_missions . ' · VIP: +' . esc_html(DFH_DB::vnd((int) $esc->vip_hourly_fee_vnd)) . '/giờ' . ($tierExtra > 0 ? ' · Phụ phí TIER: +' . esc_html(DFH_DB::vnd($tierExtra)) . '/giờ' : '') . '</div>';
                echo '<a href="' . esc_url(DFH_Roles_Auth::page_url('dat-lich')) . '" class="tactical-btn-primary text-center py-2 text-label-sm block mt-auto">Đặt Lịch Hộ Tống</a>';
                echo '</div>';
            }
            echo '</div>';
        }
        echo '</div>';

        return (string) ob_get_clean();
    }

    public static function render_booking(): string
    {
        $holdMins = DFH_Engine::get_hold_minutes();
        $slotInterval = DFH_Calendar::get_slot_interval();
        $todayVn = DFH_Calendar::today_vn();
        if (! is_user_logged_in()) {
            return '<div class="max-w-xl mx-auto p-8 my-10 bg-surface-container border border-primary/40 text-center space-y-4"><h1 class="font-headline-md text-on-surface uppercase">Đặt Lịch Dịch Vụ — Yêu Cầu Đăng Nhập</h1><p class="text-on-surface-variant">Vui lòng đăng nhập để giữ chỗ ' . (int) $holdMins . ' phút và đặt dịch vụ chống trùng lịch.</p><a href="' . esc_url(DFH_Roles_Auth::page_url('dang-nhap')) . '" class="tactical-btn-primary inline-block px-6 py-2.5 text-label-md">Đăng Nhập Ngay</a></div>';
        }
        global $wpdb;
        $packages = $wpdb->get_results('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE is_active = 1 AND is_archived = 0 AND required_escorts > 0 ORDER BY sort_order ASC, id ASC');
        $escorts = $wpdb->get_results("SELECT * FROM " . DFH_DB::table('escort_profiles') . " WHERE is_accepting_orders = 1 AND status = 'active' AND deleted_at IS NULL ORDER BY callsign ASC");
        $selectedPkg = (int) ($_GET['package_id'] ?? ($packages[0]->id ?? 0));

        ob_start();
        echo '<div class="max-w-6xl mx-auto px-4 py-8">';
        echo self::flash_html();
        ?>
        <div class="bg-surface-container border border-primary/35 p-5 lg:p-6 hud-brackets space-y-5">
            <div class="flex flex-wrap justify-between items-center gap-3 border-b border-white/10 pb-4">
                <div>
                    <div class="font-label-sm text-primary uppercase">ĐẶT LỊCH DỊCH VỤ · CHỐNG TRÙNG LỊCH (GIỮ LỊCH <?php echo (int) $holdMins; ?> PHÚT)</div>
                    <h1 class="font-headline-lg uppercase text-on-surface mt-1">Đặt Lịch Dịch Vụ Delta Force</h1>
                </div>
                <div class="text-xs font-mono text-on-surface-variant">Múi giờ: <strong class="text-primary">Việt Nam (GMT+7)</strong> · Khung chia: <strong class="text-primary"><?php echo (int) $slotInterval; ?> phút</strong></div>
            </div>

            <form method="POST" class="space-y-5">
                <?php wp_nonce_field('dfh_create_booking', '_dfh_nonce'); ?>
                <input type="hidden" name="dfh_action" value="create_booking">
                <input type="hidden" name="work_date" value="<?php echo esc_attr($todayVn); ?>">
                <input type="hidden" name="start_minute" value="">

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start"
                     data-dfh-booking-calendar
                     data-slots-url="<?php echo esc_url(rest_url('dfh/v1/calendar/slots')); ?>"
                     data-month-url="<?php echo esc_url(rest_url('dfh/v1/calendar/month-summary')); ?>"
                     data-today="<?php echo esc_attr($todayVn); ?>">

                    <!-- Cột trái: Thông tin gói, Windows 11 Calendar Picker, Hộ tống VIP & Tổng tiền -->
                    <div class="lg:col-span-5 space-y-4 min-w-0">
                        <div>
                            <label class="block font-label-sm uppercase text-on-surface-variant mb-1">1. Chọn Gói Dịch Vụ *</label>
                            <select name="package_id" required class="w-full p-2.5 tactical-input">
                                <?php foreach ($packages as $p) : ?>
                                    <option value="<?php echo (int) $p->id; ?>" <?php selected($selectedPkg, (int) $p->id); ?>>
                                        <?php echo esc_html($p->name . ' — ' . DFH_DB::vnd((int) $p->base_price_vnd) . ($p->required_escorts > 0 ? ' / giờ (' . $p->required_escorts . ' Hộ tống)' : '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block font-label-sm uppercase text-on-surface-variant mb-1">2. Thời Lượng (Giờ)</label>
                            <input type="number" name="duration_hours" value="2" min="1" max="8" required class="w-full p-2.5 tactical-input">
                        </div>

                        <div>
                            <label class="block font-label-sm uppercase text-on-surface-variant mb-1">3. Chọn Ngày Tác Chiến (Không chọn ngày quá khứ)</label>
                            <div class="dfh-cal-card" data-dfh-win11-cal></div>
                        </div>

                        <?php if (! empty($escorts)) : ?>
                        <div>
                            <label class="block font-label-sm uppercase text-on-surface-variant mb-1">Chỉ Định Hộ Tống Cụ Thể / VIP (Tùy chọn)</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <?php foreach ($escorts as $e) :
                                    $tierExtra = DFH_Escorts::tier_surcharge_vnd((string) $e->tier);
                                    ?>
                                    <label class="flex items-center justify-between gap-2 p-2 bg-surface-container-low border border-white/10 text-xs cursor-pointer">
                                        <span class="flex items-center gap-2 min-w-0">
                                            <input type="checkbox" name="designated_escorts[]" value="<?php echo (int) $e->user_id; ?>">
                                            <span class="truncate"><?php echo esc_html($e->callsign . ' (+' . DFH_DB::vnd((int) $e->vip_hourly_fee_vnd + $tierExtra) . '/giờ)'); ?></span>
                                        </span>
                                        <?php echo DFH_Escorts::tier_badge_html((string) $e->tier); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block font-label-sm uppercase text-on-surface-variant mb-1">UID Game Công Khai *</label>
                                <input type="text" name="game_uid" required placeholder="VD: DF-88991234" class="w-full p-2.5 tactical-input">
                            </div>
                            <div>
                                <label class="block font-label-sm uppercase text-on-surface-variant mb-1">Mã Giảm Giá (Tùy chọn)</label>
                                <input type="text" name="coupon_code" placeholder="VD: DELTA10" class="w-full p-2.5 tactical-input uppercase">
                                <div data-dfh-coupon-msg class="text-xs mt-1"></div>
                            </div>
                        </div>

                        <div class="p-4 bg-surface-container-low border border-primary/30 space-y-1.5 text-xs sm:text-sm tabular-vnd">
                            <div class="font-label-sm text-primary uppercase mb-1">TẠM TÍNH ĐƠN HÀNG (VNĐ)</div>
                            <div class="flex justify-between"><span>Giá gốc theo thời lượng:</span><strong data-dfh-price-base>—</strong></div>
                            <div class="flex justify-between"><span>Phụ phí VIP:</span><strong class="text-secondary" data-dfh-price-vip>+0₫</strong></div>
                            <div class="flex justify-between"><span>Mã giảm giá:</span><strong class="text-primary" data-dfh-price-disc>-0₫</strong></div>
                            <div class="flex justify-between border-t border-white/15 pt-2 text-base text-primary font-bold"><span>TỔNG THANH TOÁN:</span><span data-dfh-price-total>—</span></div>
                        </div>
                    </div>

                    <!-- Cột phải: Bảng khung giờ 00:00 - 24:00 Real-Time 5s + Chú thích 5 màu -->
                    <div class="lg:col-span-7 space-y-3 min-w-0">
                        <div class="flex flex-wrap justify-between items-center gap-2">
                            <div class="font-label-sm uppercase text-primary">4. Chọn Khung Giờ (00:00 – 24:00)</div>
                            <div class="text-[11px] text-on-surface-variant font-mono" data-dfh-sync-status>Đang tải khung giờ thực tế...</div>
                        </div>

                        <div class="dfh-slot-legend">
                            <span class="dfh-legend-item"><span class="dfh-legend-swatch" style="background:#65A30D;"></span> Còn trống (Đủ hộ tống)</span>
                            <span class="dfh-legend-item"><span class="dfh-legend-swatch" style="background:#EAB308;"></span> Đang giữ lịch (<?php echo (int) $holdMins; ?> phút)</span>
                            <span class="dfh-legend-item"><span class="dfh-legend-swatch" style="background:#DC4040;"></span> Đã đặt</span>
                            <span class="dfh-legend-item"><span class="dfh-legend-swatch" style="background:#6B7280;"></span> Quá giờ / Nghỉ</span>
                            <span class="dfh-legend-item"><span class="dfh-legend-swatch" style="background:#3B82F6;"></span> Đang chọn</span>
                        </div>

                        <div data-dfh-cal-warning class="hidden p-3 border border-error/60 bg-error-container/30 text-error text-xs font-label-md"></div>

                        <div class="dfh-cal-card">
                            <div class="dfh-slot-grid" data-dfh-slot-grid>
                                <div class="text-xs text-on-surface-variant p-3">Đang đồng bộ khung giờ từ hệ thống...</div>
                            </div>
                        </div>

                        <div class="p-3 bg-surface-container-low border border-white/10 flex flex-wrap justify-between items-center gap-2 text-xs">
                            <span class="text-on-surface-variant">Khung giờ đã chọn:</span>
                            <strong class="text-primary font-mono" data-dfh-selected-range>Chưa chọn khung giờ khả dụng</strong>
                        </div>

                        <button type="submit" data-dfh-submit-booking class="tactical-btn-primary w-full py-3 text-label-md cursor-pointer">
                            Khóa Lịch <?php echo (int) $holdMins; ?> Phút &amp; Chuyển Sang Thanh Toán
                        </button>
                    </div>
                </div>
            </form>
        </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public static function render_checkout(): string
    {
        if (! is_user_logged_in()) {
            return '<div class="max-w-xl mx-auto p-8 my-10 bg-surface-container border border-primary/40 text-center space-y-4"><h2 class="font-headline-md text-on-surface uppercase">Yêu Cầu Đăng Nhập</h2><p class="text-on-surface-variant">Vui lòng đăng nhập để thanh toán đơn hàng của bạn.</p><a href="' . esc_url(DFH_Roles_Auth::page_url('dang-nhap')) . '" class="tactical-btn-primary inline-block px-6 py-2.5 text-label-md">Đăng Nhập</a></div>';
        }
        DFH_Payment_Service::expire_overdue_orders();

        global $wpdb;
        $uid = get_current_user_id();
        $orderId = (int) ($_GET['order_id'] ?? 0);
        $isAdmin = current_user_can('dfh_manage_orders');
        $order = $isAdmin
            ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d', $orderId))
            : $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d AND customer_id = %d', $orderId, $uid));
        if (! $order) {
            return '<div class="max-w-xl mx-auto p-8 my-10 bg-surface-container border border-white/10">Không tìm thấy đơn hàng cần thanh toán hoặc bạn không có quyền truy cập (403/404).</div>';
        }

        $svc = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('services') . ' WHERE id = %d', (int) $order->service_id));
        $pkg = $order->package_id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('packages') . ' WHERE id = %d', (int) $order->package_id)) : null;
        $escortRows = $wpdb->get_results($wpdb->prepare(
            'SELECT oe.*, p.callsign, p.tier FROM ' . DFH_DB::table('order_escorts') . ' oe
             LEFT JOIN ' . DFH_DB::table('escort_profiles') . ' p ON p.user_id = oe.escort_id
             WHERE oe.order_id = %d ORDER BY oe.id ASC',
            (int) $order->id
        ));

        $enabledGateways = DFH_Gateway_Registry::list_gateway_rows(true);
        $defaultGw = ! empty($enabledGateways) ? (string) $enabledGateways[0]->gateway_code : 'sandbox';
        $selectedGw = sanitize_key((string) ($_GET['gateway'] ?? ($order->payment_gateway ?: $defaultGw)));
        $validGwCodes = array_map(static fn (object $g): string => (string) $g->gateway_code, $enabledGateways);
        if (! in_array($selectedGw, $validGwCodes, true)) {
            $selectedGw = $defaultGw;
        }

        // Tự khởi tạo phiên thanh toán & mã QR duy nhất nếu đơn còn có thể thanh toán và chưa có phiên pending khớp
        $activePayment = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM ' . DFH_DB::table('payments') . ' WHERE order_id = %d ORDER BY id DESC LIMIT 1',
            (int) $order->id
        ));
        $intent = null;
        if (DFH_Payment_State::is_payable((string) $order->payment_status)) {
            $needInit = ! $activePayment
                || $activePayment->status !== DFH_Payment_State::PENDING
                || (string) $activePayment->gateway !== $selectedGw
                || (int) $activePayment->amount_vnd !== (int) $order->total_vnd;
            if ($needInit) {
                $initRes = DFH_Payment_Service::initiate_payment((int) $order->id, $uid, $selectedGw);
                if ($initRes['ok'] && ! empty($initRes['payment'])) {
                    $activePayment = $initRes['payment'];
                    $intent = $initRes['intent'] ?? null;
                    $order = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('orders') . ' WHERE id = %d', (int) $order->id));
                }
            } else {
                $adapter = DFH_Gateway_Registry::get_adapter($selectedGw);
                $gwRow = DFH_Gateway_Registry::get_gateway_row($selectedGw);
                if ($adapter && $gwRow) {
                    $intent = $adapter->create_payment_intent(
                        $order,
                        $activePayment,
                        DFH_Gateway_Registry::decode_public_config($gwRow),
                        DFH_Gateway_Registry::decode_secret_config($gwRow),
                        DFH_Gateway_Registry::is_effective_sandbox($selectedGw, $gwRow)
                    );
                }
            }
        }

        $isSandboxGw = DFH_Gateway_Registry::is_effective_sandbox($selectedGw);
        $meta = json_decode((string) $order->meta_json, true);
        $appliedCoupon = is_array($meta) ? (string) ($meta['coupon_code'] ?? '') : '';
        $timing = DFH_Payment_Service::get_order_hold_timing($order);
        $remainingSec = (int) $timing['remaining_seconds'];
        $expiresAtUnix = (int) $timing['expires_at_unix'];
        $serverNowUnix = (int) $timing['server_now_unix'];
        $holdMins = (int) $timing['hold_minutes'];
        $scheduleText = (! empty($order->work_date) && $order->start_minute !== null && $order->end_minute !== null)
            ? sprintf('%s · %02d:%02d - %02d:%02d (Giờ Việt Nam)', $order->work_date, intdiv((int) $order->start_minute, 60), (int) $order->start_minute % 60, intdiv((int) $order->end_minute, 60), (int) $order->end_minute % 60)
            : 'Không yêu cầu lịch cố định';
        $statusRestUrl = rest_url('dfh/v1/payments/status/' . (int) $order->id);
        $restNonce = wp_create_nonce('wp_rest');

        ob_start();
        echo '<div class="max-w-5xl mx-auto px-4 py-8 space-y-5">';
        echo self::flash_html();
        ?>
        <div class="bg-surface-container border border-primary/35 p-5 lg:p-6 hud-brackets space-y-5">
            <div class="flex flex-wrap justify-between items-start gap-3 border-b border-white/10 pb-4">
                <div>
                    <div class="font-label-sm text-primary uppercase">THANH TOÁN ĐƠN HÀNG · CHỐNG TRÙNG LỊCH (GIỮ LỊCH <?php echo (int) $holdMins; ?> PHÚT)</div>
                    <h1 class="font-headline-lg uppercase text-on-surface mt-1">Thanh Toán Đơn #<?php echo esc_html($order->order_code); ?></h1>
                </div>
                <div class="text-right space-y-1">
                    <div id="dfh-checkout-status-badge"><?php echo DFH_Payment_State::badge_html((string) $order->payment_status); ?></div>
                    <?php if (DFH_Payment_State::is_payable((string) $order->payment_status) && $remainingSec > 0) : ?>
                        <div class="inline-flex items-center gap-2 px-3 py-1 bg-secondary/15 border border-secondary/50 font-label-sm text-secondary tabular-vnd">
                            <span>Giữ lịch còn lại:</span>
                            <strong id="dfh-hold-timer" class="text-base font-mono" data-seconds="<?php echo (int) $remainingSec; ?>" data-expires-unix="<?php echo (int) $expiresAtUnix; ?>" data-server-now="<?php echo (int) $serverNowUnix; ?>"><?php echo sprintf('%02d:%02d', intdiv($remainingSec, 60), $remainingSec % 60); ?></strong>
                        </div>
                        <div class="text-[11px] text-on-surface-variant">Hết hạn lúc: <?php echo esc_html((string) $timing['hold_expires_at']); ?> (không đặt lại khi tải lại trang)</div>
                    <?php elseif ($order->payment_status === DFH_Payment_State::EXPIRED) : ?>
                        <div class="font-label-sm text-error">00:00 · Đã hết hạn giữ lịch (<?php echo (int) $holdMins; ?> phút) — lịch Hộ tống đã mở lại</div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($isSandboxGw) : ?>
                <div class="p-3 bg-secondary/10 border border-secondary/40 text-secondary font-label-sm uppercase">
                    CHẾ ĐỘ THỬ NGHIỆM – KHÔNG CHUYỂN TIỀN THẬT · KHÔNG THU THẬP MẬT KHẨU NGÂN HÀNG, OTP HOẶC THÔNG TIN THẺ
                </div>
            <?php endif; ?>

            <div id="dfh-checkout-live-alert" class="hidden p-3 border font-label-md"></div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <!-- Cột trái: Thông tin đơn hàng & Bảng giá Backend -->
                <div class="lg:col-span-6 space-y-4 min-w-0">
                    <div class="p-4 bg-surface-container-low border border-white/10 space-y-2 text-xs sm:text-sm">
                        <div class="font-label-sm text-primary uppercase mb-2">CHI TIẾT ĐƠN DỊCH VỤ</div>
                        <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Mã đơn hàng:</span><strong class="text-primary font-mono">#<?php echo esc_html($order->order_code); ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Tên dịch vụ:</span><strong class="text-on-surface text-right"><?php echo esc_html($svc ? $svc->name : 'Dịch vụ Delta Force'); ?></strong></div>
                        <?php
                        $orderKind = is_array($meta) ? (string) ($meta['order_kind'] ?? '') : '';
                        if ($orderKind === 'mua_do') : ?>
                            <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Vật phẩm Mua Đồ:</span><strong class="text-primary text-right"><?php echo esc_html((string) ($meta['item_name'] ?? 'Vật phẩm') . ' × ' . (int) ($meta['item_qty'] ?? 1)); ?></strong></div>
                            <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Hình thức:</span><span class="text-on-surface text-right">Mua Đồ trực tiếp (không cần lịch Hộ tống)</span></div>
                        <?php elseif ($orderKind === 'safe_box') : ?>
                            <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Phạm vi Safe Box 3×3:</span><strong class="text-primary text-right"><?php echo ($meta['safebox_mode'] ?? '') === 'full' ? 'Trọn gói Full 3×3' : ('Theo chương: ' . esc_html(implode(', ', (array) ($meta['chapter_codes'] ?? [])))); ?></strong></div>
                        <?php elseif ($orderKind === 'topup') : ?>
                            <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Gói Nạp Game:</span><strong class="text-secondary text-right"><?php echo esc_html((string) ($meta['package_name'] ?? ($pkg ? $pkg->name : 'Nạp Game'))); ?><?php echo ! empty($meta['delta_coins']) ? (' (+' . number_format((int) $meta['delta_coins'], 0, ',', '.') . ' Delta Coins)') : ''; ?></strong></div>
                        <?php else : ?>
                            <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Gói dịch vụ:</span><strong class="text-on-surface text-right"><?php echo esc_html($pkg ? $pkg->name : 'Tiêu chuẩn'); ?></strong></div>
                            <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Hộ tống đã chọn:</span>
                                <span class="text-on-surface text-right">
                                    <?php if (! empty($escortRows)) : ?>
                                        <?php foreach ($escortRows as $er) : ?>
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-surface-container border border-white/15 ml-1"><?php echo esc_html($er->callsign ?: ('#' . $er->escort_id)); ?><?php echo ! empty($er->tier) ? ' ' . DFH_Escorts::tier_badge_html((string) $er->tier) : ''; ?><?php echo (int) $er->is_vip === 1 ? ' ★VIP' : ''; ?></span>
                                        <?php endforeach; ?>
                                    <?php else : ?>
                                        <span>Tự động / Không yêu cầu</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Ngày giờ đặt lịch:</span><span class="text-on-surface text-right"><?php echo esc_html($scheduleText); ?></span></div>
                            <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Thời lượng:</span><span class="text-on-surface"><?php echo (int) $order->duration_hours; ?> giờ</span></div>
                        <?php endif; ?>
                        <div class="flex justify-between gap-2"><span class="text-on-surface-variant">UID Game:</span><span class="font-mono text-on-surface"><?php echo esc_html($order->customer_game_uid); ?></span></div>
                    </div>

                    <div class="p-4 bg-surface-container-low border border-white/10 space-y-2 font-label-md tabular-vnd">
                        <div class="font-label-sm text-secondary uppercase mb-1">CHI TIẾT THANH TOÁN (VNĐ)</div>
                        <div class="flex justify-between"><span>Giá dịch vụ:</span><span><?php echo esc_html(DFH_DB::vnd((int) $order->subtotal_vnd)); ?></span></div>
                        <div class="flex justify-between"><span>Phụ phí chọn hộ tống:</span><span class="text-secondary">+<?php echo esc_html(DFH_DB::vnd((int) $order->surcharge_vnd)); ?></span></div>
                        <div class="flex justify-between"><span>Mã giảm giá<?php echo $appliedCoupon !== '' ? ' (' . esc_html($appliedCoupon) . ')' : ''; ?>:</span><span class="text-primary">-<?php echo esc_html(DFH_DB::vnd((int) $order->discount_vnd)); ?></span></div>
                        <div class="flex justify-between border-t border-white/15 pt-2 text-lg text-primary font-bold"><span>TỔNG TIỀN:</span><span><?php echo esc_html(DFH_DB::vnd((int) $order->total_vnd)); ?></span></div>
                    </div>

                    <?php if (DFH_Payment_State::is_payable((string) $order->payment_status) && (int) $order->discount_vnd === 0) : ?>
                        <form method="POST" class="flex gap-2">
                            <?php wp_nonce_field('dfh_apply_coupon', '_dfh_nonce'); ?>
                            <input type="hidden" name="dfh_action" value="apply_coupon">
                            <input type="hidden" name="order_id" value="<?php echo (int) $order->id; ?>">
                            <input type="text" name="coupon_code" placeholder="Nhập mã giảm giá (VD: DELTA10)..." class="flex-1 px-3 py-2 text-xs tactical-input uppercase">
                            <button type="submit" class="tactical-btn-secondary px-4 py-2 text-xs cursor-pointer">Áp Dụng Mã</button>
                        </form>
                    <?php endif; ?>

                    <?php if (DFH_Payment_State::is_payable((string) $order->payment_status)) : ?>
                        <div class="space-y-2">
                            <div class="font-label-sm text-on-surface-variant uppercase">Chọn Phương Thức Thanh Toán</div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <?php foreach ($enabledGateways as $gw) :
                                    $isSel = ((string) $gw->gateway_code === $selectedGw);
                                    $gwSbx = DFH_Gateway_Registry::is_effective_sandbox((string) $gw->gateway_code, $gw);
                                    ?>
                                    <form method="POST">
                                        <?php wp_nonce_field('dfh_initiate_payment', '_dfh_nonce'); ?>
                                        <input type="hidden" name="dfh_action" value="initiate_payment">
                                        <input type="hidden" name="order_id" value="<?php echo (int) $order->id; ?>">
                                        <input type="hidden" name="gateway" value="<?php echo esc_attr($gw->gateway_code); ?>">
                                        <button type="submit" class="w-full text-left p-3 border cursor-pointer transition-colors <?php echo $isSel ? 'border-primary bg-primary/10 text-primary' : 'border-white/15 bg-surface-container-low text-on-surface hover:border-primary/50'; ?>">
                                            <div class="font-label-sm font-bold flex justify-between items-center gap-1">
                                                <span><?php echo esc_html($gw->display_name); ?></span>
                                                <span class="text-[10px] uppercase px-1.5 py-0.5 <?php echo $gwSbx ? 'bg-secondary/20 text-secondary' : 'bg-primary/20 text-primary'; ?>"><?php echo $gwSbx ? 'Thử nghiệm' : 'Trực tuyến'; ?></span>
                                            </div>
                                        </button>
                                    </form>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Cột phải: Mã QR tự động, Nội dung chuyển khoản & Trạng thái giao dịch -->
                <div class="lg:col-span-6 space-y-4 min-w-0">
                    <?php if (DFH_Payment_State::is_payable((string) $order->payment_status) && $activePayment) : ?>
                        <div class="p-4 bg-surface-container-low border border-primary/35 space-y-3 text-center">
                            <div class="font-label-sm text-primary uppercase">MÃ QR THANH TOÁN RIÊNG CHO ĐƠN #<?php echo esc_html($order->order_code); ?></div>
                            <div class="flex justify-center">
                                <div class="inline-block border border-primary/40 bg-white p-2">
                                    <?php
                                    if (! empty($intent['qr_svg'])) {
                                        echo $intent['qr_svg']; // Safe SVG rendered internally by DFH_QR
                                    } else {
                                        echo DFH_QR::render_svg((string) ($activePayment->qr_payload ?: $activePayment->payment_code), 220, $isSandboxGw);
                                    }
                                    ?>
                                </div>
                            </div>
                            <?php $bankInfo = is_array($intent['bank_info'] ?? null) ? $intent['bank_info'] : null; ?>
                            <div class="text-left space-y-1.5 text-xs bg-surface-container p-3 border border-white/10">
                                <?php if ($bankInfo) : ?>
                                    <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Tên ngân hàng:</span><strong class="text-on-surface text-right"><?php echo esc_html((string) ($bankInfo['bank_name'] ?? '')); ?><?php echo ! empty($bankInfo['bank_bin']) ? ' (BIN ' . esc_html((string) $bankInfo['bank_bin']) . ')' : ''; ?></strong></div>
                                    <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Chủ tài khoản:</span><strong class="text-on-surface text-right"><?php echo esc_html((string) ($bankInfo['account_holder'] ?? '')); ?></strong></div>
                                    <div class="flex justify-between items-center gap-2">
                                        <span class="text-on-surface-variant">Số tài khoản:</span>
                                        <span class="flex items-center gap-1">
                                            <code class="text-primary font-bold"><?php echo esc_html((string) ($bankInfo['account_number'] ?? '')); ?></code>
                                            <button type="button" class="px-2 py-0.5 border border-primary/40 text-primary text-[11px] cursor-pointer dfh-copy-btn" data-copy="<?php echo esc_attr((string) ($bankInfo['account_number'] ?? '')); ?>">Sao chép</button>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Mã giao dịch:</span><code class="text-primary"><?php echo esc_html($activePayment->payment_code); ?></code></div>
                                <div class="flex justify-between items-center gap-2">
                                    <span class="text-on-surface-variant">Mã tham chiếu riêng:</span>
                                    <span class="flex items-center gap-1">
                                        <code class="text-on-surface"><?php echo esc_html((string) ($activePayment->reference_code ?: $activePayment->payment_code)); ?></code>
                                        <button type="button" class="px-2 py-0.5 border border-white/25 text-on-surface text-[11px] cursor-pointer dfh-copy-btn" data-copy="<?php echo esc_attr((string) ($activePayment->reference_code ?: $activePayment->payment_code)); ?>">Sao chép</button>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center gap-2">
                                    <span class="text-on-surface-variant">Số tiền chính xác:</span>
                                    <span class="flex items-center gap-1">
                                        <strong class="text-primary tabular-vnd"><?php echo esc_html(DFH_DB::vnd((int) $activePayment->amount_vnd)); ?></strong>
                                        <button type="button" class="px-2 py-0.5 border border-primary/40 text-primary text-[11px] cursor-pointer dfh-copy-btn" data-copy="<?php echo esc_attr((string) (int) $activePayment->amount_vnd); ?>">Sao chép</button>
                                    </span>
                                </div>
                                <div class="flex justify-between items-center gap-2">
                                    <span class="text-on-surface-variant">Nội dung chuyển khoản:</span>
                                    <span class="flex items-center gap-1">
                                        <code id="dfh-memo-text" class="text-secondary font-bold"><?php echo esc_html((string) $activePayment->transfer_content); ?></code>
                                        <button type="button" class="px-2 py-0.5 border border-primary/40 text-primary text-[11px] cursor-pointer dfh-copy-btn" data-copy="<?php echo esc_attr((string) $activePayment->transfer_content); ?>">Sao chép</button>
                                    </span>
                                </div>
                            </div>
                            <?php if (! empty($intent['instructions'])) : ?>
                                <ul class="text-left text-xs text-on-surface-variant space-y-1 pl-4 list-disc">
                                    <?php foreach ($intent['instructions'] as $line) : ?>
                                        <li><?php echo esc_html((string) $line); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if (! empty($intent['checkout_url'])) : ?>
                                <a href="<?php echo esc_url((string) $intent['checkout_url']); ?>" class="tactical-btn-primary block py-2.5 text-label-sm">Mở Cổng Thanh Toán Chính Thức ↗</a>
                            <?php endif; ?>
                            <div class="pt-1 flex flex-wrap justify-center gap-2">
                                <button type="button" id="dfh-btn-check-status" class="tactical-btn-secondary px-4 py-2 text-xs font-bold uppercase cursor-pointer">↻ Kiểm Tra Trạng Thái Thanh Toán</button>
                            </div>
                            <p class="text-[11px] text-on-surface-variant">Lưu ý: Mã QR chỉ hỗ trợ điền sẵn thông tin chuyển khoản, không đồng nghĩa hệ thống đã nhận tiền. Trạng thái chỉ được xác nhận qua Webhook chính thức hoặc sau khi Quản trị viên đối soát.</p>
                        </div>

                        <?php if ($isSandboxGw && ($selectedGw === 'sandbox' || $isAdmin)) : ?>
                            <div class="p-4 bg-surface-container-low border border-secondary/40 space-y-2">
                                <div class="font-label-sm text-secondary uppercase">MÔ PHỎNG KẾT QUẢ THANH TOÁN (CHẾ ĐỘ THỬ NGHIỆM<?php echo $selectedGw !== 'sandbox' ? ' · CHỈ DÀNH CHO QUẢN TRỊ VIÊN' : ''; ?>)</div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <?php foreach ([
                                        'paid' => ['label' => 'Thanh Toán Thành Công', 'cls' => 'tactical-btn-primary'],
                                        'failed' => ['label' => 'Thanh Toán Thất Bại', 'cls' => 'tactical-btn-ghost'],
                                        'expired' => ['label' => 'Giao Dịch Hết Hạn', 'cls' => 'tactical-btn-danger'],
                                    ] as $sc => $btn) : ?>
                                        <form method="POST">
                                            <?php wp_nonce_field('dfh_simulate_payment', '_dfh_nonce'); ?>
                                            <input type="hidden" name="dfh_action" value="simulate_payment">
                                            <input type="hidden" name="order_id" value="<?php echo (int) $order->id; ?>">
                                            <input type="hidden" name="gateway" value="<?php echo esc_attr($selectedGw); ?>">
                                            <input type="hidden" name="scenario" value="<?php echo esc_attr($sc); ?>">
                                            <button type="submit" class="<?php echo esc_attr($btn['cls']); ?> w-full py-2 text-xs cursor-pointer"><?php echo esc_html($btn['label']); ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="flex flex-wrap justify-between gap-2 pt-2">
                            <form method="POST">
                                <?php wp_nonce_field('dfh_cancel_unpaid_order', '_dfh_nonce'); ?>
                                <input type="hidden" name="dfh_action" value="cancel_unpaid_order">
                                <input type="hidden" name="order_id" value="<?php echo (int) $order->id; ?>">
                                <button type="submit" class="tactical-btn-danger px-4 py-2 text-xs cursor-pointer" onclick="return confirm('Hủy thanh toán và giải phóng lịch Hộ tống?')">Hủy Thanh Toán &amp; Giải Phóng Lịch</button>
                            </form>
                            <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('ho-tro')); ?>" class="tactical-btn-ghost px-4 py-2 text-xs">Liên Hệ Hỗ Trợ 24/7</a>
                        </div>
                    <?php elseif ($order->payment_status === DFH_Payment_State::PAID) : ?>
                        <div class="p-6 bg-primary/10 border border-primary/50 text-center space-y-3">
                            <div class="font-headline-md text-primary uppercase">✔ Thanh Toán Đã Được Xác Nhận</div>
                            <p class="text-sm text-on-surface">Đơn hàng #<?php echo esc_html($order->order_code); ?> đã khóa lịch Hộ tống thành công.</p>
                            <div class="flex flex-wrap justify-center gap-2">
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('customer-dashboard')); ?>" class="tactical-btn-primary px-5 py-2.5 text-xs">Theo Dõi Tiến Độ Đơn Hàng</a>
                                <?php if ($activePayment) : ?>
                                    <a href="<?php echo esc_url(add_query_arg('_wpnonce', $restNonce, rest_url('dfh/v1/payments/' . (int) $activePayment->id . '/receipt'))); ?>" target="_blank" class="tactical-btn-secondary px-5 py-2.5 text-xs">Tải Biên Nhận</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php elseif ($order->payment_status === DFH_Payment_State::PROCESSING && $activePayment && ! empty($activePayment->late_payment)) : ?>
                        <div class="p-6 bg-secondary/10 border border-secondary/50 text-center space-y-3">
                            <div class="font-headline-md text-secondary uppercase">⚠ Giao Dịch Đến Muộn — Chờ Đối Soát / Hoàn Tiền</div>
                            <p class="text-sm text-on-surface">Hệ thống đã ghi nhận giao dịch <strong><?php echo esc_html($activePayment->payment_code); ?></strong> nhưng đơn hàng đã quá thời gian giữ lịch (<?php echo (int) $holdMins; ?> phút). Để tránh trùng lịch Hộ tống, đơn không tự khóa lịch lại; Yêu cầu hỗ trợ đã được tạo và bạn có thể yêu cầu hoàn tiền 100% trong Bảng điều khiển đơn hàng.</p>
                            <div class="flex flex-wrap justify-center gap-2">
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('customer-dashboard')); ?>" class="tactical-btn-primary px-5 py-2.5 text-xs">Yêu Cầu Hoàn Tiền / Xem Đơn Hàng</a>
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('ho-tro')); ?>" class="tactical-btn-secondary px-5 py-2.5 text-xs">Liên Hệ Hỗ Trợ 24/7</a>
                            </div>
                        </div>
                    <?php else : ?>
                        <div class="p-6 bg-surface-container-low border border-error/40 text-center space-y-3">
                            <div class="font-headline-md text-error uppercase">Giao Dịch <?php echo esc_html(DFH_Payment_State::label((string) $order->payment_status)); ?></div>
                            <p class="text-sm text-on-surface-variant">Đơn hàng không còn trong trạng thái chờ thanh toán. Lịch Hộ tống đã được tự động mở lại an toàn.</p>
                            <div class="flex flex-wrap justify-center gap-2">
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dat-lich')); ?>" class="tactical-btn-primary px-5 py-2.5 text-xs">Đặt Lịch Mới</a>
                                <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('customer-dashboard')); ?>" class="tactical-btn-ghost px-5 py-2.5 text-xs">Về Bảng Điều Khiển Đơn Hàng</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        </div>
        <script>
        (function(){
            const timerEl = document.getElementById('dfh-hold-timer');
            const alertEl = document.getElementById('dfh-checkout-live-alert');
            const pollUrl = <?php echo wp_json_encode($statusRestUrl); ?>;
            const nonce = <?php echo wp_json_encode($restNonce); ?>;
            const initialStatus = <?php echo wp_json_encode((string) $order->payment_status); ?>;
            let expiredTriggered = false;

            function syncFromServer() {
                return fetch(pollUrl, { headers: { 'X-WP-Nonce': nonce }, credentials: 'same-origin' })
                    .then(r => r.ok ? r.json() : null)
                    .catch(function(){ return null; });
            }

            if (timerEl) {
                let expiresUnix = parseInt(timerEl.dataset.expiresUnix || '0', 10);
                let serverNow = parseInt(timerEl.dataset.serverNow || '0', 10);
                let clockOffset = serverNow > 0 ? (serverNow - Math.floor(Date.now() / 1000)) : 0;

                const renderTick = function() {
                    let rem = expiresUnix > 0
                        ? Math.max(0, expiresUnix - (Math.floor(Date.now() / 1000) + clockOffset))
                        : Math.max(0, parseInt(timerEl.dataset.seconds || '0', 10));
                    const m = String(Math.floor(rem / 60)).padStart(2, '0');
                    const s = String(rem % 60).padStart(2, '0');
                    timerEl.textContent = m + ':' + s;
                    if (rem <= 60) {
                        timerEl.classList.add('text-error');
                    }
                    if (rem <= 0 && !expiredTriggered) {
                        expiredTriggered = true;
                        clearInterval(tickIv);
                        syncFromServer().then(function(){ window.location.reload(); });
                    }
                };
                renderTick();
                const tickIv = setInterval(renderTick, 500);

                window._dfhUpdateTimerFromServer = function(d) {
                    if (d && d.expires_at_unix && d.server_now_unix) {
                        expiresUnix = parseInt(d.expires_at_unix, 10);
                        clockOffset = parseInt(d.server_now_unix, 10) - Math.floor(Date.now() / 1000);
                    }
                };
            }

            const checkBtn = document.getElementById('dfh-btn-check-status');
            document.querySelectorAll('.dfh-copy-btn').forEach(function(btn){
                btn.addEventListener('click', function(){
                    const val = btn.getAttribute('data-copy') || '';
                    if (val && navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(val).then(function(){
                            const orig = btn.textContent;
                            btn.textContent = 'Đã chép';
                            setTimeout(function(){ btn.textContent = orig; }, 1500);
                        }).catch(function(){});
                    }
                });
            });

            if (checkBtn) {
                checkBtn.addEventListener('click', function(){
                    const origTxt = checkBtn.textContent;
                    checkBtn.disabled = true;
                    checkBtn.textContent = 'Đang kiểm tra...';
                    syncFromServer().then(function(d){
                        checkBtn.disabled = false;
                        checkBtn.textContent = origTxt;
                        if (!d || !d.ok) {
                            if (alertEl) {
                                alertEl.classList.remove('hidden');
                                alertEl.className = 'p-3 border border-error bg-error-container/30 text-error font-label-md';
                                alertEl.textContent = 'Không thể kết nối máy chủ kiểm tra trạng thái. Vui lòng thử lại.';
                            }
                            return;
                        }
                        if (window._dfhUpdateTimerFromServer) {
                            window._dfhUpdateTimerFromServer(d);
                        }
                        if (d.payment_status && d.payment_status !== initialStatus) {
                            if (alertEl) {
                                alertEl.classList.remove('hidden');
                                alertEl.className = 'p-3 border font-label-md ' + (d.payment_status === 'paid' ? 'border-primary bg-primary/15 text-primary' : 'border-error bg-error-container/30 text-error');
                                alertEl.textContent = 'Trạng thái giao dịch đã cập nhật: ' + (d.payment_status_label || 'Đã cập nhật') + '. Đang tải lại...';
                            }
                            setTimeout(function(){ window.location.reload(); }, 800);
                        } else if (alertEl) {
                            alertEl.classList.remove('hidden');
                            alertEl.className = 'p-3 border border-secondary bg-secondary/10 text-secondary font-label-md';
                            alertEl.textContent = 'Trạng thái hiện tại: ' + (d.payment_status_label || 'Chờ thanh toán') + '. Hệ thống sẽ tự cập nhật ngay khi nhận xác nhận hợp lệ.';
                        }
                    });
                });
            }

            if (['unpaid','pending','processing'].includes(initialStatus)) {
                const poll = setInterval(function(){
                    if (document.hidden) return;
                    syncFromServer().then(function(d){
                        if (!d || !d.ok) return;
                        if (window._dfhUpdateTimerFromServer) {
                            window._dfhUpdateTimerFromServer(d);
                        }
                        if (d.payment_status && d.payment_status !== initialStatus) {
                            clearInterval(poll);
                            if (alertEl) {
                                alertEl.classList.remove('hidden');
                                alertEl.className = 'p-3 border font-label-md ' + (d.payment_status === 'paid' ? 'border-primary bg-primary/15 text-primary' : 'border-error bg-error-container/30 text-error');
                                alertEl.textContent = 'Trạng thái giao dịch vừa cập nhật: ' + (d.payment_status_label || 'Đã cập nhật') + '. Đang tải lại...';
                            }
                            setTimeout(function(){ window.location.reload(); }, 1000);
                        }
                    });
                }, 5000);
            }
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }

    public static function render_login(): string
    {
        $isPreview = class_exists('DFT_Appearance') && DFT_Appearance::is_preview_request();
        if (is_user_logged_in() && ! $isPreview) {
            $url = DFH_Roles_Auth::dashboard_url_for_user(wp_get_current_user());

            return '<div class="max-w-md mx-auto my-12 p-6 bg-surface-container border border-primary/40 text-center space-y-4"><p class="text-on-surface">Bạn đã đăng nhập.</p><a href="' . esc_url($url) . '" class="tactical-btn-primary inline-block px-6 py-2.5 text-label-md">Vào Bảng Điều Khiển</a></div>';
        }
        $loginBadge = trim((string) get_theme_mod('dfh_login_badge', 'CỔNG ĐĂNG NHẬP CHUNG')) ?: 'CỔNG ĐĂNG NHẬP CHUNG';
        $loginTitle = trim((string) get_theme_mod('dfh_login_title', 'Đăng Nhập Hệ Thống')) ?: 'Đăng Nhập Hệ Thống';
        $loginSub = trim((string) get_theme_mod('dfh_login_subtitle', ''));
        $loginBanner = trim((string) get_theme_mod('dfh_login_banner', ''));
        $loginBtn = trim((string) get_theme_mod('dfh_login_btn_text', 'Đăng Nhập')) ?: 'Đăng Nhập';

        ob_start();
        echo '<div class="max-w-md mx-auto px-4 py-12">';
        echo self::flash_html();
        ?>
        <div class="bg-surface-container border border-primary/35 p-6 hud-brackets space-y-4">
            <?php if ($loginBanner !== '' || $isPreview) : ?>
                <img src="<?php echo esc_url($loginBanner); ?>" alt="<?php echo esc_attr($loginTitle); ?>" width="480" height="160" loading="eager" decoding="async" class="w-full h-32 object-cover border border-white/10" data-dft-img="dfh_login_banner" style="<?php echo $loginBanner !== '' ? '' : 'display:none;'; ?>">
            <?php endif; ?>
            <div class="flex items-center gap-3 pb-3 border-b border-white/10">
                <img src="<?php echo esc_url(self::brand_logo_url()); ?>" alt="Delta Force TAC-COM" width="44" height="44" class="w-11 h-11 object-contain" data-dft-img="dfh_header_logo">
                <div>
                    <div class="font-label-sm text-primary uppercase" data-dft-edit="dfh_login_badge"><?php echo esc_html($loginBadge); ?></div>
                    <h1 class="font-headline-lg uppercase text-on-surface" data-dft-edit="dfh_login_title"><?php echo esc_html($loginTitle); ?></h1>
                </div>
            </div>
            <?php if ($loginSub !== '' || $isPreview) : ?>
                <p class="text-xs text-on-surface-variant" data-dft-edit="dfh_login_subtitle" data-dft-allow-empty="1" style="<?php echo $loginSub !== '' ? '' : 'display:none;'; ?>"><?php echo esc_html($loginSub); ?></p>
            <?php endif; ?>
            <form method="POST" class="space-y-3">
                <?php wp_nonce_field('dfh_login', '_dfh_nonce'); ?>
                <input type="hidden" name="dfh_auth_action" value="login">
                <div>
                    <label class="block font-label-sm uppercase text-on-surface-variant mb-1">Tên đăng nhập hoặc Email</label>
                    <input type="text" name="identifier" autocomplete="username" required class="w-full p-2.5 tactical-input">
                </div>
                <div>
                    <label class="block font-label-sm uppercase text-on-surface-variant mb-1">Mật khẩu</label>
                    <input id="dfh-login-password" type="password" name="password" autocomplete="current-password" required class="w-full p-2.5 tactical-input">
                    <button type="button" class="text-primary" onclick="const p=document.getElementById('dfh-login-password'); p.type=p.type==='password'?'text':'password'; this.textContent=p.type==='password'?'Hiện mật khẩu':'Ẩn mật khẩu';">Hiện mật khẩu</button>
                </div>
                <div class="flex flex-wrap justify-between gap-2 text-on-surface-variant">
                    <label><input type="checkbox" name="remember" value="1"> Ghi nhớ đăng nhập</label>
                    <a class="text-primary hover:underline" href="<?php echo esc_url(wp_lostpassword_url(DFH_Roles_Auth::page_url('dang-nhap'))); ?>">Quên mật khẩu?</a>
                </div>
                <?php if (class_exists('DFH_Security')) : ?>
                    <?php
                    $lockInfo = DFH_Security::get_lockout_status();
                    if (! empty($lockInfo['locked'])) :
                        ?>
                        <div class="p-3 border border-error/60 bg-error/15 text-error text-xs font-semibold">
                            <?php echo esc_html(DFH_Security::format_lockout_message((int) $lockInfo['remaining_seconds'])); ?>
                        </div>
                    <?php endif; ?>
                    <?php echo DFH_Security::render_captcha_field('login'); ?>
                <?php endif; ?>
                <button type="submit" class="tactical-btn-primary w-full py-2.5 text-label-md cursor-pointer" data-dft-edit="dfh_login_btn_text"><?php echo esc_html($loginBtn); ?></button>
            </form>
            <div class="text-center text-xs text-on-surface-variant pt-2 border-t border-white/10">
                Chưa có tài khoản? <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dang-ky')); ?>" class="text-primary hover:underline">Đăng ký Khách hàng</a>
            </div>
        </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public static function render_register(): string
    {
        $isPreview = class_exists('DFT_Appearance') && DFT_Appearance::is_preview_request();
        $regBadge = trim((string) get_theme_mod('dfh_register_badge', 'TẠO TÀI KHOẢN MỚI')) ?: 'TẠO TÀI KHOẢN MỚI';
        $regTitle = trim((string) get_theme_mod('dfh_register_title', 'Đăng Ký Khách Hàng')) ?: 'Đăng Ký Khách Hàng';
        $regSub = trim((string) get_theme_mod('dfh_register_subtitle', ''));
        $regBanner = trim((string) get_theme_mod('dfh_register_banner', ''));
        $regBtn = trim((string) get_theme_mod('dfh_register_btn_text', 'Tạo Tài Khoản')) ?: 'Tạo Tài Khoản';

        ob_start();
        echo '<div class="max-w-md mx-auto px-4 py-12">';
        echo self::flash_html();
        ?>
        <div class="bg-surface-container border border-primary/35 p-6 hud-brackets space-y-4">
            <?php if ($regBanner !== '' || $isPreview) : ?>
                <img src="<?php echo esc_url($regBanner); ?>" alt="<?php echo esc_attr($regTitle); ?>" width="480" height="160" loading="eager" decoding="async" class="w-full h-32 object-cover border border-white/10" data-dft-img="dfh_register_banner" style="<?php echo $regBanner !== '' ? '' : 'display:none;'; ?>">
            <?php endif; ?>
            <div class="flex items-center gap-3 pb-3 border-b border-white/10">
                <img src="<?php echo esc_url(self::brand_logo_url()); ?>" alt="Delta Force TAC-COM" width="44" height="44" class="w-11 h-11 object-contain" data-dft-img="dfh_header_logo">
                <div>
                    <div class="font-label-sm text-primary uppercase" data-dft-edit="dfh_register_badge"><?php echo esc_html($regBadge); ?></div>
                    <h1 class="font-headline-lg uppercase text-on-surface" data-dft-edit="dfh_register_title"><?php echo esc_html($regTitle); ?></h1>
                </div>
            </div>
            <?php if ($regSub !== '' || $isPreview) : ?>
                <p class="text-xs text-on-surface-variant" data-dft-edit="dfh_register_subtitle" data-dft-allow-empty="1" style="<?php echo $regSub !== '' ? '' : 'display:none;'; ?>"><?php echo esc_html($regSub); ?></p>
            <?php endif; ?>
            <form method="POST" class="space-y-3">
                <?php wp_nonce_field('dfh_register', '_dfh_nonce'); ?>
                <input type="hidden" name="dfh_auth_action" value="register">
                <input type="text" name="display_name" required placeholder="Họ và tên hiển thị" class="w-full p-2.5 tactical-input">
                <input type="text" name="username" required placeholder="Tên đăng nhập (không dấu)" class="w-full p-2.5 tactical-input">
                <input type="email" name="email" required placeholder="Email hợp lệ" class="w-full p-2.5 tactical-input">
                <input id="dfh-register-password" type="password" name="password" autocomplete="new-password" required minlength="8" placeholder="Mật khẩu (>= 8 ký tự)" class="w-full p-2.5 tactical-input">
                <input id="dfh-register-confirm" type="password" name="password_confirm" autocomplete="new-password" required minlength="8" placeholder="Xác nhận mật khẩu" class="w-full p-2.5 tactical-input">
                <button type="button" class="text-primary" onclick="const p=document.getElementById('dfh-register-password'); const q=document.getElementById('dfh-register-confirm'); p.type=q.type=p.type==='password'?'text':'password'; this.textContent=p.type==='password'?'Hiện mật khẩu':'Ẩn mật khẩu';">Hiện mật khẩu</button>
                <label class="block text-on-surface-variant"><input type="checkbox" name="accept_terms" value="1" required> Tôi đồng ý với <a class="text-primary" href="<?php echo esc_url(DFH_Roles_Auth::page_url('dieu-khoan')); ?>" target="_blank" rel="noopener">Điều khoản</a> và <a class="text-primary" href="<?php echo esc_url(DFH_Roles_Auth::page_url('chinh-sach-bao-mat')); ?>" target="_blank" rel="noopener">Chính sách bảo mật</a>.</label>
                <?php if (class_exists('DFH_Security')) : ?>
                    <?php echo DFH_Security::render_captcha_field('register'); ?>
                <?php endif; ?>
                <button type="submit" class="tactical-btn-primary w-full py-2.5 text-label-md cursor-pointer" data-dft-edit="dfh_register_btn_text"><?php echo esc_html($regBtn); ?></button>
            </form>
        </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public static function render_customer_dashboard(): string
    {
        if (! is_user_logged_in()) {
            return self::render_login();
        }
        DFH_Payment_Service::expire_overdue_orders();

        global $wpdb;
        $uid = get_current_user_id();
        $ordersTable = DFH_DB::table('orders');
        $svcTable = DFH_DB::table('services');
        $pkgTable = DFH_DB::table('packages');
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT o.*, s.service_type, s.name AS service_name, p.name AS package_name
             FROM {$ordersTable} o
             LEFT JOIN {$svcTable} s ON s.id = o.service_id
             LEFT JOIN {$pkgTable} p ON p.id = o.package_id
             WHERE o.customer_id = %d ORDER BY o.id DESC LIMIT 20",
            $uid
        ));
        $payments = $wpdb->get_results($wpdb->prepare(
            'SELECT p.*, o.order_code FROM ' . DFH_DB::table('payments') . ' p
             LEFT JOIN ' . DFH_DB::table('orders') . ' o ON o.id = p.order_id
             WHERE p.customer_id = %d ORDER BY p.id DESC LIMIT 25',
            $uid
        ));
        $refunds = $wpdb->get_results($wpdb->prepare(
            'SELECT r.*, o.order_code FROM ' . DFH_DB::table('refunds') . ' r
             LEFT JOIN ' . DFH_DB::table('orders') . ' o ON o.id = r.order_id
             WHERE r.customer_id = %d ORDER BY r.id DESC LIMIT 15',
            $uid
        ));
        $notifs = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('notifications') . ' WHERE user_id = %d ORDER BY id DESC LIMIT 10', $uid));
        $tickets = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('tickets') . ' WHERE user_id = %d ORDER BY id DESC LIMIT 10', $uid));
        $restNonce = wp_create_nonce('wp_rest');

        ob_start();
        echo '<div class="max-w-7xl mx-auto px-4 py-8 space-y-6">';
        echo '<nav aria-label="Breadcrumb" class="text-xs text-on-surface-variant"><a href="' . esc_url(home_url('/')) . '" class="hover:text-primary">Trang chủ</a> <span class="mx-1">/</span> <strong class="text-primary">Đơn hàng</strong></nav>';
        echo self::flash_html();
        echo '<div class="flex flex-wrap justify-between items-center gap-3"><div><div class="font-label-sm text-primary uppercase">QUẢN LÝ ĐƠN HÀNG &amp; THANH TOÁN</div><h1 class="font-headline-lg uppercase text-on-surface">Đơn Hàng, Thanh Toán &amp; Biên Nhận</h1></div><div class="flex flex-wrap gap-2"><a href="' . esc_url(DFH_Roles_Auth::page_url('ho-tro')) . '" class="tactical-btn-ghost px-4 py-2 text-label-sm">Hỗ Trợ 24/7</a><a href="' . esc_url(DFH_Roles_Auth::page_url('dat-lich')) . '" class="tactical-btn-primary px-4 py-2 text-label-sm">+ Đặt Dịch Vụ Mới</a></div></div>';

        foreach ($orders as $o) {
            $msgs = $wpdb->get_results($wpdb->prepare('SELECT m.*, u.display_name FROM ' . DFH_DB::table('messages') . " m LEFT JOIN {$wpdb->users} u ON u.ID = m.sender_id WHERE m.order_id = %d AND m.is_internal_note = 0 ORDER BY m.id DESC LIMIT 5", $o->id));
            $evs = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('order_evidence') . ' WHERE order_id = %d ORDER BY id DESC', $o->id));
            $sbTasks = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('safebox_tasks') . ' WHERE order_id = %d ORDER BY id ASC', $o->id));
            $redItems = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('red_items') . ' WHERE order_id = %d ORDER BY id ASC', $o->id));
            $orderEscorts = $wpdb->get_results($wpdb->prepare(
                'SELECT oe.escort_id, oe.is_vip, p.callsign, p.tier FROM ' . DFH_DB::table('order_escorts') . ' oe LEFT JOIN ' . DFH_DB::table('escort_profiles') . ' p ON p.user_id = oe.escort_id WHERE oe.order_id = %d ORDER BY oe.id ASC',
                $o->id
            ));
            $firstEscort = ! empty($orderEscorts) ? (int) $orderEscorts[0]->escort_id : 0;
            $orderPay = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('payments') . ' WHERE order_id = %d ORDER BY id DESC LIMIT 1', $o->id));
            $isHourlyOrder = ((string) ($o->service_type ?? '') === 'hourly_escort');
            $custSlotStr = (! empty($o->work_date) && $o->start_minute !== null && $o->end_minute !== null)
                ? ($o->work_date . ' · ' . DFH_Calendar::format_minute((int) $o->start_minute) . '–' . DFH_Calendar::format_minute((int) $o->end_minute))
                : '';
            ?>
            <div class="bg-surface-container border border-white/10 p-5 space-y-4">
                <div class="flex flex-wrap justify-between items-center gap-2 border-b border-white/10 pb-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <strong class="text-primary font-label-lg">#<?php echo esc_html($o->order_code); ?></strong>
                        <?php if (! empty($o->package_name) || ! empty($o->service_name)) : ?>
                            <span class="text-xs text-on-surface font-medium"><?php echo esc_html((string) ($o->package_name ?: $o->service_name)); ?></span>
                        <?php endif; ?>
                        <?php echo DFH_Engine::status_badge_html((string) $o->service_status); ?>
                        <?php echo DFH_Payment_State::badge_html((string) $o->payment_status); ?>
                        <?php foreach ((array) $orderEscorts as $oeRow) : ?>
                            <span class="inline-flex items-center gap-1 text-xs px-2 py-0.5 bg-surface-container-low border border-white/10">
                                <?php echo esc_html($oeRow->callsign ?: ('HT #' . $oeRow->escort_id)); ?>
                                <?php echo ! empty($oeRow->tier) ? DFH_Escorts::tier_badge_html((string) $oeRow->tier) : ''; ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                    <div class="font-label-md text-secondary font-bold tabular-vnd">
                        <?php echo esc_html(DFH_DB::vnd((int) $o->total_vnd)); ?>
                        <?php if (! $isHourlyOrder) : ?>
                            · Tiến độ: <?php echo (int) $o->progress_percent; ?>%
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($custSlotStr !== '') : ?>
                    <div class="text-xs text-on-surface-variant">Lịch đặt: <strong class="text-on-surface font-mono"><?php echo esc_html($custSlotStr); ?></strong></div>
                <?php endif; ?>

                <?php if (! empty($sbTasks)) : ?>
                    <div class="p-3 bg-surface-container-low border border-white/10 space-y-1">
                        <div class="font-label-sm text-primary uppercase">DANH SÁCH NHIỆM VỤ SAFE BOX 3×3 (CHỈ XEM)</div>
                        <?php foreach ($sbTasks as $st) :
                            $stTaskLbl = $st->status === 'completed' ? 'Hoàn thành' : ($st->status === 'in_progress' ? 'Đang thực hiện' : 'Chưa thực hiện');
                            ?>
                            <div class="flex justify-between text-xs"><span class="text-on-surface"><?php echo esc_html($st->title); ?></span><span class="uppercase <?php echo $st->status === 'completed' ? 'text-primary font-bold' : 'text-secondary'; ?>"><?php echo esc_html($stTaskLbl); ?></span></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (! empty($redItems)) : ?>
                    <div class="p-3 bg-surface-container-low border border-white/10 space-y-1">
                        <div class="font-label-sm text-secondary uppercase">TIẾN ĐỘ VẬT PHẨM MUA ĐỒ (CHỈ XEM)</div>
                        <?php foreach ($redItems as $ri) : ?>
                            <div class="flex justify-between text-xs"><span><?php echo esc_html($ri->item_name); ?></span><strong class="text-primary tabular-vnd"><?php echo (int) $ri->completed_qty; ?> / <?php echo (int) $ri->ordered_qty; ?></strong></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php $retryCheck = DFH_Payment_Service::can_retry_payment($o); ?>
                <div class="flex flex-wrap gap-2">
                    <?php if ($retryCheck['allowed']) : ?>
                        <a href="<?php echo esc_url(add_query_arg('order_id', (int) $o->id, DFH_Roles_Auth::page_url('thanh-toan'))); ?>" class="tactical-btn-primary inline-block px-4 py-2 text-label-sm">Thanh Toán / Thanh Toán Lại</a>
                    <?php elseif (DFH_Payment_State::is_payable((string) $o->payment_status)) : ?>
                        <span class="px-3 py-2 text-xs border border-error/40 text-error"><?php echo esc_html($retryCheck['reason']); ?></span>
                    <?php endif; ?>
                    <?php if ($orderPay && in_array($orderPay->status, [DFH_Payment_State::PAID, DFH_Payment_State::PARTIALLY_REFUNDED, DFH_Payment_State::REFUNDED, DFH_Payment_State::REFUND_PENDING], true)) : ?>
                        <a href="<?php echo esc_url(add_query_arg('_wpnonce', $restNonce, rest_url('dfh/v1/payments/' . (int) $orderPay->id . '/receipt'))); ?>" target="_blank" class="tactical-btn-secondary inline-block px-3 py-2 text-xs">Tải Biên Nhận</a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('ho-tro')); ?>" class="tactical-btn-ghost inline-block px-3 py-2 text-xs">Hỗ Trợ 24/7</a>
                </div>

                <?php
                $canCustomerRefund = $orderPay
                    && (DFH_Payment_State::is_refundable((string) $orderPay->status) || ($orderPay->status === DFH_Payment_State::PROCESSING && ! empty($orderPay->late_payment)))
                    && ((int) $orderPay->amount_vnd - (int) $orderPay->refunded_amount_vnd) > 0;
                if ($canCustomerRefund) :
                    $maxRef = (int) $orderPay->amount_vnd - (int) $orderPay->refunded_amount_vnd;
                    ?>
                    <details class="p-3 bg-surface-container-low border border-white/10 text-xs">
                        <summary class="cursor-pointer font-label-sm text-secondary uppercase">Gửi Yêu Cầu Hoàn Tiền (Tối đa <?php echo esc_html(DFH_DB::vnd($maxRef)); ?>)</summary>
                        <form method="POST" class="mt-3 grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                            <?php wp_nonce_field('dfh_request_refund', '_dfh_nonce'); ?>
                            <input type="hidden" name="dfh_action" value="request_refund">
                            <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                            <input type="hidden" name="idempotency_key" value="<?php echo esc_attr('CUST-RF-' . $o->id . '-' . wp_generate_password(8, false, false)); ?>">
                            <select name="refund_type" class="sm:col-span-3 p-2 tactical-input text-xs">
                                <option value="full">Hoàn toàn phần (<?php echo esc_html(DFH_DB::vnd($maxRef)); ?>)</option>
                                <option value="partial">Hoàn một phần</option>
                            </select>
                            <input type="number" name="refund_amount_vnd" min="1000" max="<?php echo (int) $maxRef; ?>" value="<?php echo (int) $maxRef; ?>" class="sm:col-span-3 p-2 tactical-input text-xs tabular-vnd" placeholder="Số tiền VNĐ">
                            <input type="text" name="reason" required placeholder="Lý do hoàn tiền..." class="sm:col-span-4 p-2 tactical-input text-xs">
                            <button type="submit" class="sm:col-span-2 tactical-btn-amber py-2 px-3 text-xs cursor-pointer">Gửi Yêu Cầu</button>
                        </form>
                    </details>
                <?php endif; ?>

                <?php if (! empty($evs) && ! $isHourlyOrder) : ?>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($evs as $ev) : ?>
                            <a href="<?php echo esc_url(add_query_arg('_wpnonce', $restNonce, rest_url('dfh/v1/evidence/' . (int) $ev->id))); ?>" target="_blank" class="px-2.5 py-1 bg-surface-container-low border border-primary/30 text-xs text-primary">Xem Minh Chứng: <?php echo esc_html($ev->caption); ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($o->service_status === 'awaiting_confirm') : ?>
                    <div class="flex flex-wrap gap-2">
                        <form method="POST">
                            <?php wp_nonce_field('dfh_order_transition', '_dfh_nonce'); ?>
                            <input type="hidden" name="dfh_action" value="order_transition">
                            <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                            <input type="hidden" name="transition" value="confirm_complete">
                            <button type="submit" class="tactical-btn-primary px-4 py-2 text-label-sm cursor-pointer">Xác Nhận Hoàn Thành (Nghiệm Thu)</button>
                        </form>
                        <form method="POST" class="flex gap-2">
                            <?php wp_nonce_field('dfh_order_transition', '_dfh_nonce'); ?>
                            <input type="hidden" name="dfh_action" value="order_transition">
                            <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                            <input type="hidden" name="transition" value="reject_dispute">
                            <input type="text" name="reason" required placeholder="Lý do khiếu nại..." class="px-2.5 py-1.5 text-xs tactical-input">
                            <button type="submit" class="tactical-btn-danger px-3 py-1.5 text-label-sm cursor-pointer">Mở Tranh Chấp</button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($o->service_status === 'completed' && $firstEscort > 0) : ?>
                    <form method="POST" class="flex flex-wrap items-center gap-2 pt-2 border-t border-white/10">
                        <?php wp_nonce_field('dfh_submit_review', '_dfh_nonce'); ?>
                        <input type="hidden" name="dfh_action" value="submit_review">
                        <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                        <input type="hidden" name="escort_id" value="<?php echo $firstEscort; ?>">
                        <select name="rating" class="px-2 py-1.5 text-xs tactical-input">
                            <option value="5">5 ★ Xuất sắc</option><option value="4">4 ★ Tốt</option><option value="3">3 ★ Bình thường</option><option value="2">2 ★ Chưa tốt</option><option value="1">1 ★ Kém</option>
                        </select>
                        <input type="text" name="comment" placeholder="Nhận xét (tùy chọn)..." class="flex-1 min-w-[160px] px-2.5 py-1.5 text-xs tactical-input">
                        <button type="submit" class="tactical-btn-amber px-3 py-1.5 text-label-sm cursor-pointer">Gửi Đánh Giá</button>
                    </form>
                <?php endif; ?>

                <div class="pt-2 border-t border-white/10 space-y-2">
                    <div class="font-label-sm text-outline uppercase">Tin Nhắn Đơn Hàng</div>
                    <?php foreach (array_reverse($msgs) as $m) : ?>
                        <div class="text-xs text-on-surface-variant"><strong class="text-on-surface"><?php echo esc_html($m->display_name ?: 'Hệ thống'); ?>:</strong> <?php echo esc_html($m->body); ?></div>
                    <?php endforeach; ?>
                    <form method="POST" class="flex gap-2">
                        <?php wp_nonce_field('dfh_send_message', '_dfh_nonce'); ?>
                        <input type="hidden" name="dfh_action" value="send_message">
                        <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                        <input type="text" name="body" required placeholder="Nhắn tin cho Hộ tống / Quản trị viên..." class="flex-1 px-2.5 py-1.5 text-xs tactical-input">
                        <button type="submit" class="tactical-btn-secondary px-3 py-1.5 text-label-sm cursor-pointer">Gửi</button>
                    </form>
                </div>
            </div>
            <?php
        }

        if (empty($orders)) {
            echo '<div class="p-6 bg-surface-container border border-white/10 text-on-surface-variant">Bạn chưa có đơn dịch vụ nào.</div>';
        }

        // Lịch sử thanh toán & Hoàn tiền (chỉ hiển thị giao dịch của chính khách hàng)
        echo '<div class="bg-surface-container border border-white/10 p-5 space-y-4">';
        echo '<div class="flex flex-wrap justify-between items-center gap-2"><h2 class="font-headline-md uppercase text-primary">Lịch Sử Thanh Toán &amp; Chi Tiết Giao Dịch (' . count($payments) . ')</h2><span class="font-label-sm text-on-surface-variant">Bảo mật cá nhân — chỉ hiển thị giao dịch của bạn</span></div>';
        if (empty($payments)) {
            echo '<p class="text-xs text-on-surface-variant">Chưa có giao dịch thanh toán nào.</p>';
        } else {
            $orderById = [];
            foreach ((array) $orders as $ordRow) {
                $orderById[(int) $ordRow->id] = $ordRow;
            }
            echo '<div class="overflow-x-auto"><table class="w-full text-xs text-left border-collapse"><thead><tr class="border-b border-white/15 text-on-surface-variant uppercase"><th class="py-2 pr-3">Mã GD / Tham Chiếu</th><th class="py-2 pr-3">Đơn Hàng</th><th class="py-2 pr-3">Phương Thức</th><th class="py-2 pr-3">Số Tiền</th><th class="py-2 pr-3">Trạng Thái</th><th class="py-2">Thao Tác</th></tr></thead><tbody>';
            foreach ($payments as $p) {
                $statusLogs = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('payment_status_logs') . ' WHERE payment_id = %d ORDER BY id DESC LIMIT 5', (int) $p->id));
                $receiptUrl = add_query_arg('_wpnonce', $restNonce, rest_url('dfh/v1/payments/' . (int) $p->id . '/receipt'));
                $parentOrd = $orderById[(int) $p->order_id] ?? null;
                $canRetryPay = $parentOrd ? DFH_Payment_Service::can_retry_payment($parentOrd)['allowed'] : false;
                echo '<tr class="border-b border-white/10"><td class="py-2.5 pr-3 font-mono text-primary">' . esc_html($p->payment_code) . '<div class="text-[11px] text-on-surface-variant">Tham chiếu: ' . esc_html((string) ($p->reference_code ?: '—')) . '</div></td>';
                echo '<td class="py-2.5 pr-3">#' . esc_html((string) ($p->order_code ?: $p->order_id)) . '</td>';
                echo '<td class="py-2.5 pr-3">' . esc_html(DFH_Engine::generic_status_label((string) $p->gateway)) . ((int) $p->is_sandbox === 1 ? ' <span class="text-secondary">(Thử nghiệm)</span>' : '') . '</td>';
                echo '<td class="py-2.5 pr-3 tabular-vnd font-bold">' . esc_html(DFH_DB::vnd((int) $p->amount_vnd)) . ((int) $p->refunded_amount_vnd > 0 ? '<div class="text-[11px] text-secondary">Hoàn: -' . esc_html(DFH_DB::vnd((int) $p->refunded_amount_vnd)) . '</div>' : '') . '</td>';
                echo '<td class="py-2.5 pr-3">' . DFH_Payment_State::badge_html((string) $p->status) . '</td>';
                echo '<td class="py-2.5 space-y-1"><div class="flex flex-wrap gap-1.5">';
                if ($canRetryPay && DFH_Payment_State::is_payable((string) $p->status)) {
                    echo '<a href="' . esc_url(add_query_arg('order_id', (int) $p->order_id, DFH_Roles_Auth::page_url('thanh-toan'))) . '" class="px-2 py-1 bg-primary text-black font-bold">Thanh toán lại</a>';
                }
                echo '<a href="' . esc_url($receiptUrl) . '" target="_blank" class="px-2 py-1 border border-primary/40 text-primary">Biên nhận</a>';
                echo '</div>';
                echo '<details class="text-[11px] text-on-surface-variant"><summary class="cursor-pointer text-secondary">Chi tiết &amp; Lịch sử trạng thái</summary><div class="mt-1 space-y-0.5">';
                echo '<div>Nội dung CK: <code>' . esc_html((string) ($p->transfer_content ?: '—')) . '</code></div>';
                echo '<div>Thời gian: ' . esc_html((string) ($p->paid_at ?: $p->created_at)) . '</div>';
                foreach ((array) $statusLogs as $sl) {
                    echo '<div>• ' . esc_html($sl->created_at . ': ' . DFH_Payment_State::label((string) $sl->from_status) . ' → ' . DFH_Payment_State::label((string) $sl->to_status) . ($sl->note ? ' (' . $sl->note . ')' : '')) . '</div>';
                }
                echo '</div></details></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        if (! empty($refunds)) {
            echo '<div class="pt-3 border-t border-white/10 space-y-2"><h3 class="font-headline-sm uppercase text-secondary">Yêu Cầu Hoàn Tiền Của Bạn (' . count($refunds) . ')</h3>';
            foreach ($refunds as $rf) {
                echo '<div class="p-2.5 bg-surface-container-low border border-white/10 text-xs flex flex-wrap justify-between gap-2"><div><strong class="text-primary">#' . esc_html($rf->refund_code) . '</strong> · Đơn #' . esc_html((string) ($rf->order_code ?: $rf->order_id)) . ' · <strong>' . esc_html(DFH_DB::vnd((int) $rf->amount_vnd)) . '</strong> (' . esc_html($rf->refund_type === 'partial' ? 'Một phần' : 'Toàn phần') . ')<div class="text-on-surface-variant">' . esc_html((string) $rf->reason) . ($rf->admin_note ? ' — Quản trị viên: ' . esc_html((string) $rf->admin_note) : '') . '</div></div><span class="uppercase font-bold text-secondary">[' . esc_html(DFH_Engine::generic_status_label((string) $rf->status)) . ']</span></div>';
            }
            echo '</div>';
        }
        echo '</div>';

        echo '<div class="grid grid-cols-1 md:grid-cols-2 gap-4">';
        echo '<div class="bg-surface-container border border-white/10 p-4 space-y-2"><h3 class="font-headline-sm uppercase text-primary">Thông Báo (' . count($notifs) . ')</h3>';
        foreach ($notifs as $n) {
            echo '<div class="p-2 bg-surface-container-low border border-white/10 text-xs"><strong class="text-on-surface">' . esc_html($n->title) . '</strong><div class="text-on-surface-variant">' . esc_html($n->body) . '</div></div>';
        }
        echo '</div><div class="bg-surface-container border border-white/10 p-4 space-y-2"><h3 class="font-headline-sm uppercase text-secondary">Yêu Cầu Hỗ Trợ 24/7 (' . count($tickets) . ')</h3>';
        foreach ($tickets as $t) {
            echo '<div class="p-2 bg-surface-container-low border border-white/10 text-xs"><strong class="text-primary">#' . esc_html($t->ticket_code) . '</strong> — ' . esc_html($t->subject) . ' <span class="uppercase text-secondary">[' . esc_html(DFH_Engine::generic_status_label((string) $t->status)) . ']</span></div>';
        }
        echo '</div></div></div>';

        return (string) ob_get_clean();
    }

    public static function render_escort_dashboard(): string
    {
        if (! is_user_logged_in()) {
            return self::render_login();
        }
        $curUser = wp_get_current_user();
        $isEscortRole = current_user_can('dfh_execute_mission') || in_array('dfh_escort', (array) $curUser->roles, true);
        if (! $isEscortRole && ! current_user_can('dfh_manage_hub') && ! current_user_can('manage_options')) {
            return '<div class="max-w-xl mx-auto p-8 my-10 bg-surface-container border border-error/50 text-error">Khu vực chỉ dành cho tài khoản Hộ tống hoặc Quản trị viên (403).</div>';
        }
        global $wpdb;
        $uid = get_current_user_id();
        $wpUser = wp_get_current_user();
        $todayVn = DFH_Calendar::today_vn();
        $profile = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('escort_profiles') . ' WHERE user_id = %d', $uid));

        $ordersTable = DFH_DB::table('orders');
        $oeTable = DFH_DB::table('order_escorts');
        $pkgTable = DFH_DB::table('packages');
        $svcTable = DFH_DB::table('services');

        // Toàn bộ đơn gắn với Hộ tống này
        $myOrders = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT o.*, oe.assignment_status, oe.is_vip, oe.earning_share_vnd, oe.vip_surcharge_vnd, oe.created_at AS assigned_at,
                    p.name AS package_name, s.name AS service_name, s.service_type
             FROM {$ordersTable} o
             INNER JOIN {$oeTable} oe ON oe.order_id = o.id
             LEFT JOIN {$pkgTable} p ON p.id = o.package_id
             LEFT JOIN {$svcTable} s ON s.id = o.service_id
             WHERE oe.escort_id = %d
             ORDER BY o.id DESC LIMIT 60",
            $uid
        ));

        // Đơn mới đang chờ phân công toàn hệ thống (đã thanh toán, chưa có trong $myOrders)
        $myOrderIds = array_map(static fn (object $r): int => (int) $r->id, $myOrders);
        $openOrders = (array) $wpdb->get_results(
            "SELECT o.*, 'open_pool' AS assignment_status, 0 AS is_vip, o.escort_pool_vnd AS earning_share_vnd, 0 AS vip_surcharge_vnd, o.created_at AS assigned_at,
                    p.name AS package_name, p.min_tier, s.name AS service_name, s.service_type
             FROM {$ordersTable} o
             LEFT JOIN {$pkgTable} p ON p.id = o.package_id
             LEFT JOIN {$svcTable} s ON s.id = o.service_id
             WHERE o.payment_status = 'paid' AND o.service_status = 'awaiting_assignment' AND o.required_escorts > 0
             ORDER BY o.id DESC LIMIT 20"
        );

        $escortTierRank = $profile ? DFH_Escorts::tier_rank((string) $profile->tier) : 1;
        $buckets = [
            'new' => [],
            'not_started' => [],
            'in_progress' => [],
            'completed' => [],
            'cancelled' => [],
        ];

        foreach ($openOrders as $oo) {
            if (in_array((int) $oo->id, $myOrderIds, true)) {
                continue;
            }
            $reqRank = DFH_Escorts::tier_rank((string) ($oo->min_tier ?? DFH_Escorts::TIER_B));
            if ($escortTierRank >= $reqRank) {
                $buckets['new'][] = $oo;
            }
        }

        foreach ($myOrders as $o) {
            $meta = DFH_Engine::status_meta((string) $o->service_status, (string) ($o->assignment_status ?? ''));
            $bKey = $meta['bucket'];
            if (! isset($buckets[$bKey])) {
                $bKey = 'not_started';
            }
            $buckets[$bKey][] = $o;
        }

        $activeTab = sanitize_key((string) ($_GET['esc_tab'] ?? ''));
        if ($activeTab === 'accepted') {
            $activeTab = 'not_started';
        }
        if ($activeTab === 'awaiting_confirm') {
            $activeTab = 'in_progress';
        }
        if (! array_key_exists($activeTab, $buckets)) {
            if (! empty($buckets['in_progress'])) {
                $activeTab = 'in_progress';
            } elseif (! empty($buckets['not_started'])) {
                $activeTab = 'not_started';
            } elseif (! empty($buckets['new'])) {
                $activeTab = 'new';
            } else {
                $activeTab = 'new';
            }
        }
        $currentOrders = $buckets[$activeTab];

        $schedules = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('escort_schedules') . ' WHERE escort_id = %d ORDER BY work_date DESC, start_minute ASC LIMIT 15', $uid));
        $upcomingSchedCount = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . DFH_DB::table('escort_schedules') . " WHERE escort_id = %d AND work_date >= %s AND status = 'available'",
            $uid,
            $todayVn
        ));
        $todaySchedules = array_values(array_filter($schedules, static fn (object $s): bool => (string) $s->work_date === $todayVn));
        $todayOrders = array_values(array_filter($myOrders, static fn (object $o): bool => (string) ($o->work_date ?? '') === $todayVn && (string) $o->service_status !== 'cancelled'));
        $earnings = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT e.*, o.order_code FROM ' . DFH_DB::table('earnings') . ' e
             LEFT JOIN ' . $ordersTable . ' o ON o.id = e.order_id
             WHERE e.escort_id = %d ORDER BY e.id DESC LIMIT 20',
            $uid
        ));
        $payouts = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('payouts') . ' WHERE escort_id = %d ORDER BY id DESC LIMIT 10', $uid));
        $reviews = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT r.*, u.display_name AS customer_name, o.order_code FROM ' . DFH_DB::table('reviews') . " r
             LEFT JOIN {$wpdb->users} u ON u.ID = r.customer_id
             LEFT JOIN {$ordersTable} o ON o.id = r.order_id
             WHERE r.escort_id = %d AND r.is_public = 1 ORDER BY r.id DESC LIMIT 8",
            $uid
        ));
        $notifs = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('notifications') . ' WHERE user_id = %d ORDER BY id DESC LIMIT 8', $uid));

        $avatarUrl = ($profile && ! empty($profile->avatar_url)) ? self::asset_url((string) $profile->avatar_url) : get_avatar_url($uid, ['size' => 128]);
        $isActive = $profile && (($profile->status ?? 'active') === 'active') && empty($profile->deleted_at);
        $autoAcceptOn = $profile && (int) ($profile->auto_accept ?? 1) === 1;
        $globalAutoOn = DFH_Escorts::is_global_auto_accept_enabled();
        $dashBaseUrl = DFH_Roles_Auth::page_url('escort-dashboard');

        ob_start();
        echo '<div class="dfh-esc-shell">';
        echo '<nav aria-label="Breadcrumb" class="text-xs text-on-surface-variant mb-4"><a href="' . esc_url(home_url('/')) . '" class="hover:text-primary">Trang chủ</a> <span class="mx-1">/</span> <strong class="text-primary">Hộ tống</strong></nav>';
        echo self::flash_html();
        ?>
        <!-- HÀNG 1: Avatar, Tên Hộ tống, TIER, Trạng thái, Nút Auto Accept & Đăng ký lịch làm việc -->
        <div class="dfh-esc-header bg-surface-container border border-primary/35 hud-brackets">
            <div class="dfh-esc-identity">
                <img src="<?php echo esc_url($avatarUrl); ?>" alt="<?php echo esc_attr($profile ? $profile->callsign : $wpUser->display_name); ?>" width="64" height="64" class="dfh-esc-avatar">
                <div class="dfh-esc-identity-text">
                    <div class="dfh-esc-title-row">
                        <h1 class="font-headline-lg uppercase text-on-surface leading-tight m-0"><?php echo esc_html($profile ? $profile->callsign : $wpUser->display_name); ?></h1>
                        <?php if ($profile) : ?>
                            <?php echo DFH_Escorts::tier_badge_html((string) $profile->tier, true); ?>
                            <span class="px-2.5 py-1 text-[11px] uppercase font-bold whitespace-nowrap <?php echo $isActive ? 'bg-primary/15 text-primary border border-primary/40' : 'bg-error-container/40 text-error border border-error/50'; ?>">
                                <?php echo esc_html(DFH_Escorts::status_label((string) ($profile->status ?? 'active'))); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="text-xs text-on-surface-variant mt-1">
                        <?php echo esc_html($wpUser->display_name . ' (' . $wpUser->user_email . ')'); ?>
                        <?php if ($profile) : ?>
                            · VIP: <strong class="text-primary">+<?php echo esc_html(DFH_DB::vnd((int) $profile->vip_hourly_fee_vnd)); ?>/giờ</strong>
                            · K/D: <strong><?php echo esc_html((string) $profile->kd_ratio); ?></strong>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($profile && $isActive) : ?>
            <div class="dfh-esc-header-actions">
                <form method="POST" class="m-0">
                    <?php wp_nonce_field('dfh_toggle_auto_accept', '_dfh_nonce'); ?>
                    <input type="hidden" name="dfh_action" value="toggle_auto_accept">
                    <button type="submit" class="dfh-esc-action-btn cursor-pointer border font-bold uppercase text-xs whitespace-nowrap transition-colors <?php echo $autoAcceptOn ? 'bg-primary text-black border-primary' : 'bg-surface-container-low text-on-surface-variant border-white/20 hover:border-primary/50'; ?>">
                        <?php echo $autoAcceptOn ? '● TỰ ĐỘNG NHẬN ĐƠN: ĐANG BẬT' : '○ TỰ ĐỘNG NHẬN ĐƠN: ĐANG TẮT'; ?>
                    </button>
                </form>
                <a href="#dfh-esc-schedule-form" class="tactical-btn-secondary dfh-esc-action-btn text-xs uppercase font-bold whitespace-nowrap">
                    + Đăng Ký Lịch Làm Việc
                </a>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($profile && $isActive && ! $globalAutoOn) : ?>
            <div class="p-3.5 border border-secondary/50 bg-secondary/10 text-secondary text-xs">
                <strong>Thông báo hệ thống:</strong> Quản trị viên hiện đang tạm tắt chức năng Tự động nhận đơn toàn hệ thống.
            </div>
        <?php endif; ?>

        <?php if ($profile && $isActive && $autoAcceptOn && $upcomingSchedCount === 0) : ?>
            <div class="dfh-esc-alert-box border border-secondary/60 bg-secondary/15 text-secondary text-sm">
                <div class="space-y-1">
                    <div class="font-bold uppercase text-xs">⚠ Cảnh Báo Tự Động Nhận Đơn (Chưa Có Lịch Rảnh)</div>
                    <div class="text-xs text-on-surface">Bạn đang bật <strong>Tự động nhận đơn</strong> nhưng chưa đăng ký lịch làm việc rảnh nào từ hôm nay trở đi. Hệ thống sẽ <strong>KHÔNG tự động nhận đơn</strong> cho đến khi bạn đăng ký lịch rảnh.</div>
                </div>
                <a href="#dfh-esc-schedule-form" class="tactical-btn-amber px-4 py-2 text-xs font-bold uppercase whitespace-nowrap shrink-0">Đăng Ký Lịch Làm Việc</a>
            </div>
        <?php endif; ?>

        <?php if ($profile && ! $isActive) : ?>
            <div class="p-4 border border-error/60 bg-error-container/30 text-error text-sm space-y-1">
                <div class="font-label-md uppercase font-bold">⚠ Trạng thái hồ sơ: <?php echo esc_html(DFH_Escorts::status_label((string) ($profile->status ?? 'revoked'))); ?></div>
                <?php if (! empty($profile->status_reason)) : ?>
                    <div>Lý do: <?php echo esc_html((string) $profile->status_reason); ?></div>
                <?php endif; ?>
                <div class="text-xs text-on-surface-variant">Bạn tạm thời không thể nhận đơn mới hay đăng ký lịch rảnh. Toàn bộ lịch sử đơn hàng, thu nhập và công nợ của bạn vẫn được giữ nguyên vẹn.</div>
            </div>
        <?php endif; ?>

        <!-- HÀNG 2: 6 Thẻ Thống Kê Đồng Đều (Padding 16-20px) -->
        <div class="dfh-esc-kpi-grid tabular-vnd">
            <div class="dfh-esc-kpi-card bg-surface-container border" style="border-color:rgba(249,115,22,0.5);">
                <div class="dfh-esc-kpi-label text-on-surface-variant">Đơn mới</div>
                <div class="dfh-esc-kpi-val" style="color:#F97316;"><?php echo count($buckets['new']); ?></div>
            </div>
            <div class="dfh-esc-kpi-card bg-surface-container border" style="border-color:rgba(234,179,8,0.5);">
                <div class="dfh-esc-kpi-label text-on-surface-variant">Chưa thực hiện</div>
                <div class="dfh-esc-kpi-val" style="color:#EAB308;"><?php echo count($buckets['not_started']); ?></div>
            </div>
            <div class="dfh-esc-kpi-card bg-surface-container border" style="border-color:rgba(59,130,246,0.5);">
                <div class="dfh-esc-kpi-label text-on-surface-variant">Đang thực hiện</div>
                <div class="dfh-esc-kpi-val" style="color:#3B82F6;"><?php echo count($buckets['in_progress']); ?></div>
            </div>
            <div class="dfh-esc-kpi-card bg-surface-container border" style="border-color:rgba(34,197,94,0.5);">
                <div class="dfh-esc-kpi-label text-on-surface-variant">Hoàn thành</div>
                <div class="dfh-esc-kpi-val" style="color:#22C55E;"><?php echo count($buckets['completed']); ?></div>
            </div>
            <div class="dfh-esc-kpi-card bg-surface-container border border-primary/40">
                <div class="dfh-esc-kpi-label text-on-surface-variant">Thu nhập khả dụng</div>
                <div class="dfh-esc-kpi-val text-primary"><?php echo esc_html(DFH_DB::vnd($profile ? (int) $profile->wallet_balance_vnd : 0)); ?></div>
            </div>
            <div class="dfh-esc-kpi-card bg-surface-container border border-secondary/40">
                <div class="dfh-esc-kpi-label text-on-surface-variant">Thu nhập chờ duyệt</div>
                <div class="dfh-esc-kpi-val text-secondary"><?php echo esc_html(DFH_DB::vnd($profile ? (int) $profile->wallet_pending_vnd : 0)); ?></div>
            </div>
        </div>

        <!-- HÀNG 3: 2 Cột (Trái 65% Đơn hàng & Lịch sử | Phải 35% Lịch làm việc & Calendar) -->
        <div class="dfh-esc-main-grid">
            <div class="dfh-esc-col-left">
                <div class="bg-surface-container border border-white/10 p-5 space-y-4">
                    <div class="flex flex-wrap justify-between items-center gap-2">
                        <h2 class="font-headline-sm uppercase text-on-surface m-0">Quản Lý Đơn Hàng Hộ Tống</h2>
                        <span class="text-xs text-on-surface-variant">
                            Tổng cộng: <strong class="text-primary"><?php echo count($myOrders); ?></strong> đơn
                            <?php if ($profile && (int) $profile->rating_count > 0) : ?>
                                · Đánh giá: <strong class="text-secondary">★ <?php echo esc_html((string) $profile->rating_avg); ?> (<?php echo (int) $profile->rating_count; ?>)</strong>
                            <?php endif; ?>
                        </span>
                    </div>

                    <div class="dfh-esc-tabs" role="tablist" aria-label="Trạng thái đơn hàng">
                        <?php
                        $tabMeta = [
                            'new' => ['label' => 'Đơn mới', 'count' => count($buckets['new']), 'cls' => 'tab-new', 'dot' => '#F97316'],
                            'not_started' => ['label' => 'Chưa thực hiện', 'count' => count($buckets['not_started']), 'cls' => 'tab-not-started', 'dot' => '#EAB308'],
                            'in_progress' => ['label' => 'Đang thực hiện', 'count' => count($buckets['in_progress']), 'cls' => 'tab-in-progress', 'dot' => '#3B82F6'],
                            'completed' => ['label' => 'Hoàn thành', 'count' => count($buckets['completed']), 'cls' => 'tab-completed', 'dot' => '#22C55E'],
                            'cancelled' => ['label' => 'Đã hủy', 'count' => count($buckets['cancelled']), 'cls' => 'tab-cancelled', 'dot' => '#DC4040'],
                        ];
                        foreach ($tabMeta as $tk => $tm) :
                            $isCur = $activeTab === $tk;
                            ?>
                            <a href="<?php echo esc_url(add_query_arg('esc_tab', $tk, $dashBaseUrl)); ?>"
                               role="tab"
                               aria-selected="<?php echo $isCur ? 'true' : 'false'; ?>"
                               class="dfh-esc-tab-btn <?php echo esc_attr($tm['cls']); ?> <?php echo $isCur ? 'is-active' : ''; ?>">
                                <span class="dfh-esc-tab-dot" style="background:<?php echo esc_attr($tm['dot']); ?>;"></span>
                                <span><?php echo esc_html($tm['label']); ?></span>
                                <span class="dfh-esc-tab-count"><?php echo (int) $tm['count']; ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <?php if (empty($currentOrders)) : ?>
                        <div class="dfh-esc-empty-state">
                            <div class="font-headline-sm uppercase text-on-surface">Chưa có đơn hàng</div>
                            <p class="text-xs text-on-surface-variant max-w-md mx-auto">Hiện chưa có đơn hàng nào trong mục <strong><?php echo esc_html($tabMeta[$activeTab]['label']); ?></strong>. Hãy đăng ký lịch rảnh đầy đủ để hệ thống tự động phân công đơn phù hợp cho bạn.</p>
                            <a href="#dfh-esc-schedule-form" class="tactical-btn-primary inline-block px-5 py-2.5 text-xs uppercase font-bold">Đăng Ký Lịch Làm Việc</a>
                        </div>
                    <?php else : ?>
                        <div class="space-y-3">
                        <?php foreach ($currentOrders as $o) :
                            $sbTasks = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('safebox_tasks') . ' WHERE order_id = %d ORDER BY id ASC', $o->id));
                            $redItems = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . DFH_DB::table('red_items') . ' WHERE order_id = %d ORDER BY id ASC', $o->id));
                            $isHourlyEscort = ((string) ($o->service_type ?? '') === 'hourly_escort') || (empty($sbTasks) && empty($redItems) && (int) ($o->required_escorts ?? 0) > 0);
                            $slotStr = (! empty($o->work_date) && $o->start_minute !== null && $o->end_minute !== null)
                                ? ($o->work_date . ' · ' . DFH_Calendar::format_minute((int) $o->start_minute) . '–' . DFH_Calendar::format_minute((int) $o->end_minute))
                                : 'Không yêu cầu lịch cố định';
                            $orderTitle = (string) ($o->package_name ?: ($o->service_name ?: 'Dịch vụ Delta Force'));
                            $startCheck = ($o->service_status === 'assigned') ? DFH_Engine::can_start_order_now($o) : ['allowed' => false, 'reason' => '', 'starts_at_label' => ''];
                            ?>
                            <div class="bg-surface-container-low border border-white/10 p-4 space-y-3">
                                <div class="flex flex-wrap justify-between items-center gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <strong class="text-primary font-mono">#<?php echo esc_html($o->order_code); ?></strong>
                                        <span class="text-xs text-on-surface font-medium"><?php echo esc_html($orderTitle); ?></span>
                                        <?php if (! empty($o->is_vip)) : ?><span class="text-[10px] px-1.5 py-0.5 bg-secondary/20 text-secondary border border-secondary/40 font-bold">★ KHÁCH CHỌN RIÊNG</span><?php endif; ?>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 text-xs">
                                        <?php echo DFH_Engine::status_badge_html((string) $o->service_status, (string) ($o->assignment_status ?? '')); ?>
                                        <?php if (! $isHourlyEscort && ! empty($sbTasks)) : ?>
                                            <span class="px-2 py-0.5 bg-surface-container border border-white/15 font-mono text-[11px] whitespace-nowrap"><?php echo (int) $o->progress_percent; ?>%</span>
                                        <?php endif; ?>
                                        <strong class="text-primary tabular-vnd whitespace-nowrap"><?php echo esc_html(DFH_DB::vnd((int) $o->total_vnd)); ?></strong>
                                    </div>
                                </div>
                                <div class="text-xs text-on-surface-variant flex flex-wrap gap-x-4 gap-y-1">
                                    <span>Lịch: <strong class="text-on-surface"><?php echo esc_html($slotStr); ?></strong></span>
                                    <span>UID Khách: <code class="text-on-surface"><?php echo esc_html((string) $o->customer_game_uid); ?></code></span>
                                    <span>Thanh toán: <strong class="text-primary"><?php echo esc_html(DFH_Payment_State::label((string) $o->payment_status)); ?></strong></span>
                                </div>

                                <?php if ($activeTab !== 'cancelled' && $activeTab !== 'completed') : ?>
                                <div class="flex flex-wrap items-center gap-2 pt-1">
                                    <?php if ($o->payment_status === 'paid' && ($o->service_status === 'awaiting_assignment' || ($o->service_status === 'assigned' && ($o->assignment_status ?? '') === 'pending_accept'))) : ?>
                                        <form method="POST"><?php wp_nonce_field('dfh_order_transition', '_dfh_nonce'); ?><input type="hidden" name="dfh_action" value="order_transition"><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="transition" value="accept_order"><button class="tactical-btn-primary px-3.5 py-1.5 text-xs cursor-pointer">✔ Nhận Đơn Ngay</button></form>
                                    <?php elseif ($o->service_status === 'assigned' && $o->payment_status === 'paid') : ?>
                                        <?php if ($startCheck['allowed']) : ?>
                                            <form method="POST" class="m-0">
                                                <?php wp_nonce_field('dfh_order_transition', '_dfh_nonce'); ?>
                                                <input type="hidden" name="dfh_action" value="order_transition">
                                                <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                                                <input type="hidden" name="transition" value="start">
                                                <button type="submit" class="px-4 py-2 text-xs font-bold uppercase cursor-pointer border" style="background:#3B82F6;color:#ffffff;border-color:#60A5FA;">▶ Bắt Đầu</button>
                                            </form>
                                        <?php else : ?>
                                            <button type="button" disabled class="px-4 py-2 text-xs font-bold uppercase border opacity-50 cursor-not-allowed" style="background:#1e293b;color:#94a3b8;border-color:rgba(255,255,255,0.18);">▶ Bắt Đầu</button>
                                            <span class="text-[11px]" style="color:#FACC15;">⏳ <?php echo esc_html($startCheck['reason']); ?></span>
                                        <?php endif; ?>
                                    <?php elseif ($o->service_status === 'in_progress') : ?>
                                        <form method="POST" class="m-0 dfh-esc-complete-form" data-order-code="<?php echo esc_attr((string) $o->order_code); ?>" data-order-title="<?php echo esc_attr($orderTitle); ?>">
                                            <?php wp_nonce_field('dfh_order_transition', '_dfh_nonce'); ?>
                                            <input type="hidden" name="dfh_action" value="order_transition">
                                            <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                                            <input type="hidden" name="transition" value="escort_complete">
                                            <input type="hidden" name="confirmed_complete" value="1">
                                            <button type="button" class="dfh-esc-complete-trigger px-4 py-2 text-xs font-bold uppercase cursor-pointer border" style="background:#22C55E;color:#052e16;border-color:#4ADE80;">✔ Hoàn Thành</button>
                                        </form>
                                    <?php elseif ($o->service_status === 'paused') : ?>
                                        <form method="POST" class="m-0"><?php wp_nonce_field('dfh_order_transition', '_dfh_nonce'); ?><input type="hidden" name="dfh_action" value="order_transition"><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="transition" value="resume"><button type="submit" class="px-4 py-2 text-xs font-bold uppercase cursor-pointer border" style="background:#3B82F6;color:#ffffff;border-color:#60A5FA;">▶ Tiếp Tục Thực Hiện</button></form>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>

                                <?php if (! empty($sbTasks) && in_array($o->service_status, ['in_progress', 'paused'], true)) : ?>
                                    <div class="p-3 bg-surface-container border border-white/10 space-y-2">
                                        <div class="font-label-sm text-primary uppercase">DANH SÁCH NHIỆM VỤ SAFE BOX 3×3</div>
                                        <?php foreach ($sbTasks as $st) : ?>
                                            <form method="POST" class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                                <?php wp_nonce_field('dfh_update_safebox_task', '_dfh_nonce'); ?>
                                                <input type="hidden" name="dfh_action" value="update_safebox_task">
                                                <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                                                <input type="hidden" name="task_id" value="<?php echo (int) $st->id; ?>">
                                                <span class="text-on-surface flex-1"><?php echo esc_html($st->title); ?></span>
                                                <select name="task_status" class="px-2 py-1 text-xs tactical-input">
                                                    <option value="pending" <?php selected($st->status, 'pending'); ?>>Chờ thực hiện</option>
                                                    <option value="in_progress" <?php selected($st->status, 'in_progress'); ?>>Đang thực hiện</option>
                                                    <option value="completed" <?php selected($st->status, 'completed'); ?>>Hoàn thành</option>
                                                </select>
                                                <button type="submit" class="tactical-btn-secondary px-2 py-1 text-xs cursor-pointer">Lưu</button>
                                            </form>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (! empty($redItems) && in_array($o->service_status, ['in_progress', 'paused'], true)) : ?>
                                    <div class="p-3 bg-surface-container border border-white/10 space-y-2">
                                        <div class="font-label-sm text-secondary uppercase">THEO DÕI SỐ LƯỢNG VẬT PHẨM MUA ĐỒ</div>
                                        <?php foreach ($redItems as $ri) : ?>
                                            <form method="POST" class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                                <?php wp_nonce_field('dfh_update_red_item_qty', '_dfh_nonce'); ?>
                                                <input type="hidden" name="dfh_action" value="update_red_item_qty">
                                                <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                                                <input type="hidden" name="item_id" value="<?php echo (int) $ri->id; ?>">
                                                <span class="text-on-surface flex-1"><?php echo esc_html($ri->item_name); ?> (Đặt: <?php echo (int) $ri->ordered_qty; ?>)</span>
                                                <input type="number" name="completed_qty" value="<?php echo (int) $ri->completed_qty; ?>" min="0" max="<?php echo (int) $ri->ordered_qty; ?>" class="w-16 px-2 py-1 text-xs tactical-input tabular-vnd">
                                                <button type="submit" class="tactical-btn-secondary px-2 py-1 text-xs cursor-pointer">Cập Nhật</button>
                                            </form>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (! $isHourlyEscort && in_array($o->service_status, ['in_progress', 'paused'], true)) : ?>
                                    <form method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 pt-2 border-t border-white/10">
                                        <?php wp_nonce_field('dfh_upload_evidence', '_dfh_nonce'); ?>
                                        <input type="hidden" name="dfh_action" value="upload_evidence">
                                        <input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
                                        <label class="inline-flex items-center gap-2 px-2.5 py-1 border border-white/20 bg-surface-container text-xs text-on-surface cursor-pointer">
                                            <span class="text-primary font-bold">Chọn ảnh</span>
                                            <span class="text-on-surface-variant" data-dfh-file-name>Chưa chọn tệp</span>
                                            <input type="file" name="evidence_file" accept=".jpg,.jpeg,.png,.webp" required class="hidden" onchange="var s=this.parentNode.querySelector('[data-dfh-file-name]');if(s)s.textContent=this.files&&this.files[0]?this.files[0].name:'Chưa chọn tệp';">
                                        </label>
                                        <input type="text" name="caption" placeholder="Mô tả minh chứng..." class="px-2 py-1 text-xs tactical-input">
                                        <button type="submit" class="tactical-btn-amber px-3 py-1 text-xs cursor-pointer">Tải Minh Chứng</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Lịch sử nhận đơn & Đánh giá khách hàng song song 2 cột -->
                <div class="dfh-esc-subgrid-2">
                    <div class="bg-surface-container border border-white/10 p-5 space-y-3">
                        <h3 class="font-headline-sm uppercase text-primary m-0">Lịch Sử Nhận Đơn Gần Đây</h3>
                        <?php if (empty($myOrders)) : ?>
                            <div class="text-xs text-on-surface-variant">Chưa có lịch sử nhận đơn nào.</div>
                        <?php else : ?>
                            <div class="space-y-1.5 text-xs max-h-60 overflow-y-auto">
                                <?php foreach (array_slice($myOrders, 0, 10) as $ho) : ?>
                                    <div class="p-2 bg-surface-container-low border border-white/10 flex justify-between items-center gap-2">
                                        <div class="min-w-0">
                                            <strong class="text-primary font-mono">#<?php echo esc_html($ho->order_code); ?></strong>
                                            <div class="text-[11px] text-on-surface-variant truncate"><?php echo esc_html((string) ($ho->assigned_at ?: $ho->created_at)); ?></div>
                                        </div>
                                        <?php echo DFH_Engine::status_badge_html((string) $ho->service_status, (string) ($ho->assignment_status ?? '')); ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="bg-surface-container border border-white/10 p-5 space-y-3">
                        <h3 class="font-headline-sm uppercase text-secondary m-0">Đánh Giá Khách Hàng (<?php echo count($reviews); ?>)</h3>
                        <?php if (empty($reviews)) : ?>
                            <div class="text-xs text-on-surface-variant">Chưa có đánh giá thực tế nào từ khách hàng.</div>
                        <?php else : ?>
                            <div class="space-y-2 text-xs max-h-60 overflow-y-auto">
                                <?php foreach ($reviews as $rv) : ?>
                                    <div class="p-2.5 bg-surface-container-low border border-white/10 space-y-1">
                                        <div class="flex justify-between gap-2">
                                            <strong class="text-on-surface"><?php echo esc_html((string) ($rv->customer_name ?: 'Khách hàng')); ?></strong>
                                            <span class="text-secondary font-bold whitespace-nowrap"><?php echo str_repeat('★', (int) $rv->rating); ?></span>
                                        </div>
                                        <?php if (! empty($rv->comment)) : ?>
                                            <p class="text-on-surface-variant"><?php echo esc_html((string) $rv->comment); ?></p>
                                        <?php endif; ?>
                                        <div class="text-[10px] text-on-surface-variant">Đơn #<?php echo esc_html((string) ($rv->order_code ?: $rv->order_id)); ?> · <?php echo esc_html((string) $rv->created_at); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Sổ cái thu nhập & Rút tiền Sandbox 2 cột -->
                <div class="dfh-esc-subgrid-2">
                    <div class="bg-surface-container border border-white/10 p-5 space-y-3">
                        <h3 class="font-headline-sm uppercase text-primary m-0">Sổ Cái Thu Nhập &amp; Hoa Hồng</h3>
                        <p class="text-[11px] text-on-surface-variant">Thu nhập chỉ ghi nhận khi đơn chuyển sang Hoàn thành (không cộng khi Chưa thực hiện hoặc Đang thực hiện), và khả dụng sau khi Quản trị viên quyết toán.</p>
                        <div class="text-xs space-y-1.5 max-h-56 overflow-y-auto">
                            <?php if (empty($earnings)) : ?>
                                <div class="text-on-surface-variant">Chưa có khoản thu nhập nào.</div>
                            <?php else : ?>
                                <?php foreach ($earnings as $er) : ?>
                                    <div class="p-2 bg-surface-container-low border border-white/10 space-y-0.5 tabular-vnd">
                                        <div class="flex justify-between gap-2">
                                            <strong class="text-primary">#<?php echo esc_html((string) ($er->order_code ?: $er->order_id)); ?></strong>
                                            <span class="uppercase <?php echo $er->status === 'available' ? 'text-primary font-bold' : ($er->status === 'reversed' ? 'text-error' : 'text-secondary'); ?>"><?php echo esc_html(DFH_Engine::generic_status_label((string) $er->status)); ?></span>
                                        </div>
                                        <div class="text-[11px] text-on-surface-variant">Chia đội: <?php echo esc_html(DFH_DB::vnd((int) $er->base_share_vnd)); ?> · VIP: +<?php echo esc_html(DFH_DB::vnd((int) $er->vip_surcharge_vnd)); ?> · Phí sàn: -<?php echo esc_html(DFH_DB::vnd((int) $er->platform_fee_vnd)); ?></div>
                                        <div class="font-bold text-on-surface">Thực nhận: <?php echo esc_html(DFH_DB::vnd((int) $er->net_earning_vnd)); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="bg-surface-container border border-white/10 p-5 space-y-3">
                        <h3 class="font-headline-sm uppercase text-secondary m-0">Yêu Cầu Rút Tiền (Chế Độ Thử Nghiệm)</h3>
                        <form method="POST" class="space-y-2">
                            <?php wp_nonce_field('dfh_request_payout', '_dfh_nonce'); ?>
                            <input type="hidden" name="dfh_action" value="request_payout">
                            <input type="number" name="amount_vnd" min="100000" step="10000" placeholder="Số tiền VNĐ (>= 100.000)" required class="w-full p-2 text-xs tactical-input">
                            <button type="submit" class="tactical-btn-amber w-full py-2 text-xs cursor-pointer">Tạo Lệnh Rút Tiền</button>
                        </form>
                        <div class="text-xs space-y-1 max-h-40 overflow-y-auto">
                            <?php foreach ($payouts as $p) : ?>
                                <div class="flex justify-between p-1.5 bg-surface-container-low border border-white/10"><span>#<?php echo esc_html($p->payout_code); ?> (<?php echo esc_html(DFH_DB::vnd((int) $p->amount_vnd)); ?>)</span><span class="uppercase text-primary"><?php echo esc_html(DFH_Engine::generic_status_label((string) $p->status)); ?></span></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Cột phải (35%): Lịch hôm nay + Calendar Real-Time + Đăng ký lịch + Thông báo mới -->
            <div class="dfh-esc-col-right">
                <div class="bg-surface-container border border-primary/35 p-5 space-y-2.5">
                    <div class="flex justify-between items-center gap-2">
                        <h3 class="font-headline-sm uppercase text-primary m-0">Lịch Làm Việc Hôm Nay</h3>
                        <span class="text-[11px] font-mono text-on-surface-variant whitespace-nowrap"><?php echo esc_html($todayVn); ?></span>
                    </div>
                    <?php if (empty($todaySchedules)) : ?>
                        <div class="text-xs text-on-surface-variant">Bạn chưa đăng ký khung giờ rảnh cho hôm nay.</div>
                    <?php else : ?>
                        <div class="space-y-1 text-xs">
                            <?php foreach ($todaySchedules as $ts) : ?>
                                <div class="px-2.5 py-1.5 bg-primary/10 border border-primary/30 text-primary font-mono">
                                    ● Ca rảnh: <?php echo esc_html(DFH_Calendar::format_minute((int) $ts->start_minute) . ' – ' . DFH_Calendar::format_minute((int) $ts->end_minute)); ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (! empty($todayOrders)) : ?>
                        <div class="pt-2 border-t border-white/10 space-y-1 text-xs">
                            <div class="text-[11px] uppercase text-secondary">Đơn có lịch hôm nay (<?php echo count($todayOrders); ?>):</div>
                            <?php foreach ($todayOrders as $to) : ?>
                                <div class="flex justify-between px-2 py-1 bg-surface-container-low border border-white/10">
                                    <span class="font-mono text-primary">#<?php echo esc_html($to->order_code); ?></span>
                                    <span><?php echo ($to->start_minute !== null && $to->end_minute !== null) ? esc_html(DFH_Calendar::format_minute((int) $to->start_minute) . '–' . DFH_Calendar::format_minute((int) $to->end_minute)) : 'Linh hoạt'; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="bg-surface-container border border-white/10 p-5 space-y-3"
                     data-dfh-escort-calendar
                     data-escort-cal-url="<?php echo esc_url(rest_url('dfh/v1/escort/calendar')); ?>"
                     data-rest-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"
                     data-today="<?php echo esc_attr($todayVn); ?>">
                    <h3 class="font-headline-sm uppercase text-primary m-0">Lịch Làm Việc</h3>
                    <div class="dfh-slot-legend">
                        <span class="dfh-legend-item"><span class="dfh-legend-swatch" style="background:#65A30D;"></span> Còn trống</span>
                        <span class="dfh-legend-item"><span class="dfh-legend-swatch" style="background:#EAB308;"></span> Đang giữ lịch</span>
                        <span class="dfh-legend-item"><span class="dfh-legend-swatch" style="background:#DC4040;"></span> Đã đặt</span>
                    </div>
                    <div class="dfh-cal-card" data-dfh-esc-win11-cal></div>
                    <div class="text-xs text-on-surface-variant">Chi tiết ngày: <strong class="text-primary font-mono" data-dfh-esc-date-label><?php echo esc_html($todayVn); ?></strong></div>
                    <div class="dfh-slot-grid" style="max-height:220px;" data-dfh-esc-timeline></div>
                </div>

                <div id="dfh-esc-schedule-form" class="bg-surface-container border border-white/10 p-5 space-y-3">
                    <h3 class="font-headline-sm uppercase text-primary m-0">Đăng Ký Lịch Làm Việc (Lặp Tuần)</h3>
                    <?php if ($isActive) : ?>
                    <form method="POST" class="space-y-2.5">
                        <?php wp_nonce_field('dfh_save_schedule', '_dfh_nonce'); ?>
                        <input type="hidden" name="dfh_action" value="save_schedule">
                        <input type="date" name="work_date" data-dfh-esc-work-date value="<?php echo esc_attr($todayVn); ?>" min="<?php echo esc_attr($todayVn); ?>" required class="w-full p-2 text-xs tactical-input">
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-[11px] text-on-surface-variant mb-0.5">Từ giờ</label>
                                <input type="time" name="start_time" value="08:00" required class="w-full p-2 text-xs tactical-input">
                            </div>
                            <div>
                                <label class="block text-[11px] text-on-surface-variant mb-0.5">Đến giờ</label>
                                <input type="time" name="end_time" value="23:00" required class="w-full p-2 text-xs tactical-input">
                            </div>
                        </div>
                        <label class="flex items-center gap-2 text-xs text-on-surface">
                            <input type="checkbox" name="repeat_weekly" value="1" onchange="document.getElementById('dfh-esc-repeat-box').style.display=this.checked?'block':'none';">
                            <span>Lặp lại hàng tuần</span>
                        </label>
                        <div id="dfh-esc-repeat-box" style="display:none;" class="p-2.5 bg-surface-container-low border border-white/10 space-y-2 text-xs">
                            <div>Số tuần lặp: <input type="number" name="repeat_weeks" value="4" min="1" max="12" class="w-16 px-2 py-1 text-xs tactical-input"></div>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach ([1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'] as $wdNum => $wdLbl) : ?>
                                    <label class="inline-flex items-center gap-1"><input type="checkbox" name="weekdays[]" value="<?php echo $wdNum; ?>"> <?php echo esc_html($wdLbl); ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <button type="submit" class="tactical-btn-primary w-full py-2.5 text-xs uppercase font-bold cursor-pointer">Đăng Ký Lịch Làm Việc</button>
                    </form>
                    <?php else : ?>
                        <div class="text-xs text-error">Chức năng đăng ký lịch làm việc đang bị khóa do trạng thái hồ sơ hiện tại.</div>
                    <?php endif; ?>
                    <div class="text-xs space-y-1.5 text-on-surface-variant max-h-44 overflow-y-auto">
                        <?php foreach ($schedules as $s) :
                            $hasPaidLock = (int) $wpdb->get_var($wpdb->prepare(
                                'SELECT COUNT(*) FROM ' . $oeTable . ' oe INNER JOIN ' . $ordersTable . " o ON o.id = oe.order_id
                                 WHERE oe.escort_id = %d AND o.work_date = %s
                                   AND (o.payment_status = 'paid' OR o.service_status IN ('pending_payment','awaiting_assignment','assigned','vip_pending','in_progress','paused','awaiting_confirm'))
                                   AND o.start_minute < %d AND o.end_minute > %d",
                                $uid,
                                (string) $s->work_date,
                                (int) $s->end_minute,
                                (int) $s->start_minute
                            )) > 0;
                            ?>
                            <div class="flex items-center justify-between gap-2 p-1.5 bg-surface-container-low border border-white/10">
                                <span><?php echo esc_html($s->work_date . ' · ' . DFH_Calendar::format_minute((int) $s->start_minute) . ' - ' . DFH_Calendar::format_minute((int) $s->end_minute)); ?></span>
                                <?php if (! $hasPaidLock) : ?>
                                    <form method="POST" onsubmit="return confirm('Xóa khung lịch rảnh này?');">
                                        <?php wp_nonce_field('dfh_delete_schedule', '_dfh_nonce'); ?>
                                        <input type="hidden" name="dfh_action" value="delete_schedule">
                                        <input type="hidden" name="schedule_id" value="<?php echo (int) $s->id; ?>">
                                        <button type="submit" class="px-2 py-0.5 text-[11px] border border-error/50 text-error cursor-pointer">Xóa</button>
                                    </form>
                                <?php else : ?>
                                    <span class="text-[10px] text-secondary uppercase">Đã có đơn</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="bg-surface-container border border-white/10 p-5 space-y-2.5">
                    <h3 class="font-headline-sm uppercase text-primary m-0">Thông Báo Mới (<?php echo count($notifs); ?>)</h3>
                    <?php if (empty($notifs)) : ?>
                        <div class="text-xs text-on-surface-variant">Chưa có thông báo mới nào.</div>
                    <?php else : ?>
                        <div class="space-y-1.5 max-h-52 overflow-y-auto">
                            <?php foreach ($notifs as $n) : ?>
                                <div class="p-2 bg-surface-container-low border border-white/10 text-xs">
                                    <strong class="text-on-surface"><?php echo esc_html((string) $n->title); ?></strong>
                                    <div class="text-on-surface-variant"><?php echo esc_html((string) $n->body); ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Hộp thoại xác nhận trước khi Hoàn thành đơn & ghi nhận thu nhập -->
        <div id="dfh-esc-complete-modal" class="dfh-esc-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="dfh-esc-cm-title" style="display:none;">
            <div class="dfh-esc-confirm-box bg-surface-container border" style="border-color:rgba(34,197,94,0.65);">
                <div class="font-label-sm uppercase" style="color:#4ADE80;">XÁC NHẬN HOÀN THÀNH ĐƠN HÀNG</div>
                <h3 id="dfh-esc-cm-title" class="font-headline-sm uppercase text-on-surface m-0">Hoàn thành đơn <span id="dfh-esc-cm-code" class="text-primary font-mono"></span>?</h3>
                <p id="dfh-esc-cm-desc" class="text-xs text-on-surface-variant m-0 leading-relaxed">
                    Xác nhận bạn đã hoàn thành đầy đủ dịch vụ cho khách hàng. Hệ thống sẽ chuyển trạng thái đơn sang <strong style="color:#4ADE80;">Hoàn thành</strong> và ghi nhận thu nhập (chỉ cộng 1 lần duy nhất).
                </p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" id="dfh-esc-cm-cancel" class="tactical-btn-ghost px-4 py-2 text-xs uppercase cursor-pointer">Hủy</button>
                    <button type="button" id="dfh-esc-cm-ok" class="px-4 py-2 text-xs font-bold uppercase cursor-pointer border" style="background:#22C55E;color:#052e16;border-color:#4ADE80;">✔ Xác Nhận Hoàn Thành</button>
                </div>
            </div>
        </div>
        <script>
        (function(){
            var modal = document.getElementById('dfh-esc-complete-modal');
            var codeEl = document.getElementById('dfh-esc-cm-code');
            var cancelBtn = document.getElementById('dfh-esc-cm-cancel');
            var okBtn = document.getElementById('dfh-esc-cm-ok');
            var activeForm = null;
            function closeModal(){ if (modal) modal.style.display = 'none'; activeForm = null; }
            document.querySelectorAll('.dfh-esc-complete-trigger').forEach(function(btn){
                btn.addEventListener('click', function(){
                    var f = btn.closest('form.dfh-esc-complete-form');
                    if (!f) return;
                    if (!modal) {
                        if (window.confirm('Xác nhận đã hoàn thành đơn #' + (f.dataset.orderCode || '') + ' và ghi nhận thu nhập?')) f.submit();
                        return;
                    }
                    activeForm = f;
                    if (codeEl) codeEl.textContent = '#' + (f.dataset.orderCode || '') + (f.dataset.orderTitle ? (' · ' + f.dataset.orderTitle) : '');
                    modal.style.display = 'flex';
                });
            });
            if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
            if (modal) modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
            document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeModal(); });
            if (okBtn) okBtn.addEventListener('click', function(){
                if (!activeForm) return;
                okBtn.disabled = true;
                activeForm.submit();
            });
        })();
        </script>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public static function render_admin_dashboard(): string
    {
        if (! current_user_can('dfh_manage_hub')) {
            return '<div class="max-w-xl mx-auto p-8 my-10 bg-surface-container border border-error/50 text-error">Khu vực chỉ dành cho Quản trị viên (403).</div>';
        }

        return '<div class="max-w-2xl mx-auto my-12 p-6 bg-surface-container border border-secondary/40 hud-brackets text-center space-y-4"><h2 class="font-headline-md uppercase text-on-surface">Bảng Điều Khiển Quản Trị</h2><p class="text-on-surface-variant">Toàn bộ công cụ quản trị Delta Force Hub đã tích hợp trực tiếp vào trang quản trị WordPress (hỗ trợ bảo vệ 2FA).</p><div class="flex flex-wrap justify-center gap-3"><a href="' . esc_url(admin_url('admin.php?page=dfh-overview')) . '" class="tactical-btn-primary px-5 py-2.5 text-label-md">Mở Quản Trị · Delta Force Hub</a><a href="' . esc_url(admin_url('customize.php')) . '" class="tactical-btn-secondary px-5 py-2.5 text-label-md">Tùy Chỉnh Giao Diện</a></div></div>';
    }

    public static function render_support(): string
    {
        ob_start();
        echo '<div class="max-w-3xl mx-auto px-4 py-10 space-y-5">';
        echo self::flash_html();
        ?>
        <div class="bg-surface-container border border-primary/35 p-6 hud-brackets space-y-4">
            <div class="font-label-sm text-primary uppercase">TRUNG TÂM HỖ TRỢ 24/7</div>
            <h1 class="font-headline-lg uppercase text-on-surface">Gửi Yêu Cầu Hỗ Trợ</h1>
            <?php if (is_user_logged_in()) : ?>
                <form method="POST" class="space-y-3">
                    <?php wp_nonce_field('dfh_create_ticket', '_dfh_nonce'); ?>
                    <input type="hidden" name="dfh_action" value="create_ticket">
                    <select name="ticket_type" class="w-full p-2.5 tactical-input">
                        <option value="general_support">Hỗ trợ chung / Tư vấn</option>
                        <option value="order_incident">Sự cố đơn dịch vụ</option>
                        <option value="payment_issue">Vấn đề thanh toán / hoàn tiền</option>
                        <option value="dispute_complaint">Khiếu nại tranh chấp</option>
                    </select>
                    <input type="text" name="subject" required placeholder="Chủ đề yêu cầu..." class="w-full p-2.5 tactical-input">
                    <textarea name="description" rows="4" required placeholder="Mô tả chi tiết vấn đề..." class="w-full p-2.5 tactical-input"></textarea>
                    <button type="submit" class="tactical-btn-primary px-6 py-2.5 text-label-md cursor-pointer">Gửi Yêu Cầu Hỗ Trợ</button>
                </form>
            <?php else : ?>
                <p class="text-on-surface-variant">Vui lòng <a href="<?php echo esc_url(DFH_Roles_Auth::page_url('dang-nhap')); ?>" class="text-primary underline">đăng nhập</a> để gửi và theo dõi yêu cầu hỗ trợ.</p>
            <?php endif; ?>
        </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
