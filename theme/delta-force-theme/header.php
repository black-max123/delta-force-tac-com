<?php
$mode = get_theme_mod('dfh_theme_mode', 'dark') === 'light' ? 'light' : 'dark';
$siteName = (string) get_theme_mod('dfh_site_name', 'DELTA FORCE');
$brandTag = (string) get_theme_mod('dfh_brand_tag', 'TAC-COM');
$rawSlogan = trim((string) get_theme_mod('dfh_slogan', ''));
$slogan = in_array(strtoupper($rawSlogan), ['TACTICAL OPS CENTER', 'TACTICAL COMMAND', 'OPERATIONAL ESCORT DIVISION'], true) ? '' : $rawSlogan;
$showLogo = (bool) get_theme_mod('dfh_show_logo', true);
$showLogin = (bool) get_theme_mod('dfh_show_login_btn', true);
$logoUrl = function_exists('dft_get_brand_logo_url') ? dft_get_brand_logo_url() : (get_template_directory_uri() . '/assets/images/df-logo-shield.svg');

$isLoggedIn = is_user_logged_in();
$currentUser = $isLoggedIn ? wp_get_current_user() : null;
$userRoles = ($currentUser && is_array($currentUser->roles)) ? $currentUser->roles : [];
$isAdmin = $isLoggedIn && (current_user_can('manage_options') || current_user_can('dfh_manage_hub'));
$isEscort = $isLoggedIn && ! $isAdmin && (current_user_can('dfh_execute_mission') || in_array('dfh_escort', $userRoles, true));

$loginUrl = class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('dang-nhap') : wp_login_url();
$registerUrl = class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('dang-ky') : wp_registration_url();
$customerOrdersUrl = class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('customer-dashboard') : home_url('/customer-dashboard/');
$escortPortalUrl = class_exists('DFH_Roles_Auth') ? DFH_Roles_Auth::page_url('escort-dashboard') : home_url('/escort-dashboard/');
$adminOrdersUrl = admin_url('admin.php?page=dfh-orders');
$adminSettingUrl = admin_url('admin.php?page=dfh-overview');
$logoutUrl = wp_logout_url(home_url('/'));
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="<?php echo esc_attr($mode); ?>">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php wp_head(); ?>
</head>
<body <?php body_class('bg-surface-container-lowest text-on-surface font-body-md antialiased min-h-screen flex flex-col hud-grid-bg'); ?> x-data="{ mobileMenuOpen: false }">
<?php wp_body_open(); ?>

<header class="dfh-site-header fixed top-0 inset-x-0 z-[35] bg-surface-container-lowest/92 backdrop-blur-md border-b border-white/10">
    <div class="h-20 max-w-[1600px] mx-auto px-3 sm:px-4 lg:px-8 flex items-center justify-between gap-2 sm:gap-4">
        <div class="flex items-center gap-3 sm:gap-6 min-w-0">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="flex items-center gap-2 min-w-0 shrink" data-dft-toggle="dfh_show_logo" style="<?php echo $showLogo ? '' : 'display:none;'; ?>">
                <?php if (class_exists('DFT_Image_Manager')) : ?>
                    <?php echo DFT_Image_Manager::render_img('images/df-logo-shield.svg', 'theme:dfh_header_logo', ['alt' => trim($siteName . ' ' . $brandTag), 'class' => 'w-8 h-8 sm:w-10 sm:h-10 object-contain shrink-0', 'data-dft-img' => 'dfh_header_logo', 'priority' => true, 'width' => 40, 'height' => 40]); ?>
                <?php else : ?>
                    <img src="<?php echo esc_url($logoUrl); ?>" alt="<?php echo esc_attr($siteName . ' ' . $brandTag); ?>" width="40" height="40" class="w-8 h-8 sm:w-10 sm:h-10 object-contain shrink-0" data-dft-img="dfh_header_logo">
                <?php endif; ?>
                <div class="flex flex-col min-w-0">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="font-headline-sm text-sm sm:text-base uppercase text-on-surface tracking-wide sm:tracking-wider leading-none truncate" data-dft-edit="dfh_site_name"><?php echo esc_html($siteName); ?></span>
                        <span class="font-label-sm text-primary bg-primary/10 px-1.5 py-0.5 border border-primary/30 hidden sm:inline shrink-0" data-dft-edit="dfh_brand_tag" data-dft-allow-empty="1" style="<?php echo $brandTag !== '' ? '' : 'display:none;'; ?>"><?php echo esc_html($brandTag); ?></span>
                    </div>
                    <span class="font-label-sm text-on-surface-variant uppercase tracking-widest leading-none mt-1 hidden sm:block" data-dft-edit="dfh_slogan" data-dft-allow-empty="1" style="<?php echo $slogan !== '' ? '' : 'display:none;'; ?>"><?php echo esc_html($slogan); ?></span>
                </div>
            </a>

            <nav class="hidden xl:flex items-center gap-1" aria-label="Điều hướng chính">
                <?php
                wp_nav_menu([
                    'theme_location' => 'dfh_primary',
                    'container' => false,
                    'fallback_cb' => 'dft_primary_nav_fallback',
                    'items_wrap' => '<ul class="dfh-nav-list">%3$s</ul>',
                    'depth' => 1,
                    'link_before' => '<span class="font-label-md text-[11px] uppercase tracking-wider px-2.5 py-2 text-on-surface-variant hover:text-primary inline-block">',
                    'link_after' => '</span>',
                ]);
                ?>
            </nav>
        </div>

        <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
            <?php if ($isAdmin) : ?>
                <a href="<?php echo esc_url($adminOrdersUrl); ?>" class="flex items-center gap-1.5 bg-surface-container hover:bg-surface-container-high px-2 sm:px-3 py-1.5 sm:py-2 border border-primary/35 font-label-sm text-[10px] sm:text-xs uppercase text-primary whitespace-nowrap">
                    <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 bg-primary"></span>
                    <span>ĐƠN HÀNG</span>
                </a>
                <a href="<?php echo esc_url($adminSettingUrl); ?>" class="tactical-btn-primary px-2.5 sm:px-3.5 py-1.5 sm:py-2 text-[10px] sm:text-xs uppercase whitespace-nowrap">CÀI ĐẶT</a>
                <a href="<?php echo esc_url($logoutUrl); ?>" class="px-2.5 py-2 border border-error/40 text-error font-label-sm uppercase hidden sm:inline-block whitespace-nowrap">THOÁT</a>
            <?php elseif ($isEscort) : ?>
                <a href="<?php echo esc_url($customerOrdersUrl); ?>" class="flex items-center gap-1.5 bg-surface-container hover:bg-surface-container-high px-2 sm:px-3 py-1.5 sm:py-2 border border-primary/35 font-label-sm text-[10px] sm:text-xs uppercase text-primary whitespace-nowrap">
                    <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 bg-primary"></span>
                    <span>ĐƠN HÀNG</span>
                </a>
                <a href="<?php echo esc_url($escortPortalUrl); ?>" class="tactical-btn-primary px-2.5 sm:px-3.5 py-1.5 sm:py-2 text-[10px] sm:text-xs uppercase whitespace-nowrap">HỘ TỐNG</a>
                <a href="<?php echo esc_url($logoutUrl); ?>" class="px-2.5 py-2 border border-error/40 text-error font-label-sm uppercase hidden sm:inline-block whitespace-nowrap">THOÁT</a>
            <?php elseif ($isLoggedIn) : ?>
                <a href="<?php echo esc_url($customerOrdersUrl); ?>" class="flex items-center gap-1.5 bg-surface-container hover:bg-surface-container-high px-2.5 sm:px-3 py-1.5 sm:py-2 border border-primary/35 font-label-sm text-[10px] sm:text-xs uppercase text-primary whitespace-nowrap">
                    <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 bg-primary"></span>
                    <span>ĐƠN HÀNG</span>
                </a>
                <a href="<?php echo esc_url($logoutUrl); ?>" class="px-2.5 py-2 border border-error/40 text-error font-label-sm uppercase hidden sm:inline-block whitespace-nowrap">THOÁT</a>
            <?php elseif ($showLogin) : ?>
                <a href="<?php echo esc_url($loginUrl); ?>" class="px-2.5 sm:px-3 py-1.5 sm:py-2 border border-white/15 font-label-sm text-[10px] sm:text-xs uppercase text-on-surface-variant hover:text-on-surface whitespace-nowrap">ĐĂNG NHẬP</a>
                <a href="<?php echo esc_url($registerUrl); ?>" class="tactical-btn-primary px-2.5 sm:px-3.5 py-1.5 sm:py-2 text-[10px] sm:text-xs uppercase whitespace-nowrap">ĐĂNG KÝ</a>
            <?php endif; ?>

            <button type="button" @click="mobileMenuOpen = !mobileMenuOpen" class="xl:hidden w-8 h-8 sm:w-9 sm:h-9 bg-surface-container border border-white/15 flex items-center justify-center text-on-surface cursor-pointer shrink-0" aria-label="Menu">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="square" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
        </div>
    </div>
</header>

<aside x-show="mobileMenuOpen" x-cloak class="fixed top-20 right-0 bottom-0 w-72 max-w-[85vw] z-[45] bg-surface-container-low border-l border-primary/30 p-4 xl:hidden overflow-y-auto space-y-3">
    <div class="font-label-sm text-primary uppercase tracking-widest pb-2 border-b border-white/10">ĐIỀU HƯỚNG CHÍNH</div>
    <?php
    wp_nav_menu([
        'theme_location' => 'dfh_primary',
        'container' => false,
        'fallback_cb' => 'dft_primary_nav_fallback',
        'menu_class' => 'dfh-mobile-nav space-y-1',
    ]);
    ?>
    <div class="pt-3 border-t border-white/10 space-y-2">
        <?php if ($isAdmin) : ?>
            <a href="<?php echo esc_url($adminOrdersUrl); ?>" class="block text-center py-2 border border-primary/40 text-primary font-label-sm uppercase">ĐƠN HÀNG</a>
            <a href="<?php echo esc_url($adminSettingUrl); ?>" class="tactical-btn-primary block text-center py-2 text-label-sm uppercase">CÀI ĐẶT</a>
            <a href="<?php echo esc_url($logoutUrl); ?>" class="block text-center py-2 border border-error/40 text-error font-label-sm uppercase">THOÁT</a>
        <?php elseif ($isEscort) : ?>
            <a href="<?php echo esc_url($customerOrdersUrl); ?>" class="block text-center py-2 border border-primary/40 text-primary font-label-sm uppercase">ĐƠN HÀNG</a>
            <a href="<?php echo esc_url($escortPortalUrl); ?>" class="tactical-btn-primary block text-center py-2 text-label-sm uppercase">HỘ TỐNG</a>
            <a href="<?php echo esc_url($logoutUrl); ?>" class="block text-center py-2 border border-error/40 text-error font-label-sm uppercase">THOÁT</a>
        <?php elseif ($isLoggedIn) : ?>
            <a href="<?php echo esc_url($customerOrdersUrl); ?>" class="block text-center py-2 border border-primary/40 text-primary font-label-sm uppercase">ĐƠN HÀNG</a>
            <a href="<?php echo esc_url($logoutUrl); ?>" class="block text-center py-2 border border-error/40 text-error font-label-sm uppercase">THOÁT</a>
        <?php elseif ($showLogin) : ?>
            <a href="<?php echo esc_url($loginUrl); ?>" class="block text-center py-2 border border-white/20 text-on-surface font-label-sm uppercase">ĐĂNG NHẬP</a>
            <a href="<?php echo esc_url($registerUrl); ?>" class="tactical-btn-primary block text-center py-2 text-label-sm uppercase">ĐĂNG KÝ</a>
        <?php endif; ?>
    </div>
</aside>

<main class="flex-1 pt-20">
