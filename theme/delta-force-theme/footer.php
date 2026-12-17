<?php
$siteName = trim((string) get_theme_mod('dfh_site_name', 'DELTA FORCE') . ' ' . (string) get_theme_mod('dfh_brand_tag', 'TAC-COM'));
$desc = (string) get_theme_mod('dfh_footer_desc', 'Hệ thống điều phối tổ đội hộ tống độc lập, tuân thủ quy chuẩn chơi sạch.');
$rawCopyright = trim((string) get_theme_mod('dfh_footer_copyright', 'DELTA FORCE TAC-COM'));
$copyright = trim((string) preg_replace('/\s*\/\/\s*OPERATIONAL ESCORT DIVISION|\s*OPERATIONAL ESCORT DIVISION/i', '', $rawCopyright)) ?: 'DELTA FORCE TAC-COM';
$disclaimerTitle = trim((string) get_theme_mod('dfh_footer_disclaimer_title', '')) ?: 'Miễn Trừ Trách Nhiệm';
$disclaimerBody = trim((string) get_theme_mod('dfh_footer_disclaimer_body', '')) ?: 'Sản phẩm này chỉ phục vụ mục đích học tập không mang tính thương mại.';
$showDisclaimer = (bool) get_theme_mod('dfh_footer_show_disclaimer', true);
$showSocial = (bool) get_theme_mod('dfh_footer_show_social', true);
$logoUrl = function_exists('dft_get_brand_logo_url') ? dft_get_brand_logo_url() : (get_template_directory_uri() . '/assets/images/df-logo-shield.svg');
$footerLogoUrl = class_exists('DFT_Image_Manager') ? DFT_Image_Manager::resolve_url('', 'theme:dfh_footer_logo') : trim((string) get_theme_mod('dfh_footer_logo', ''));
$footerLogoFinal = $footerLogoUrl !== '' ? $footerLogoUrl : $logoUrl;
$settings = get_option('dfh_settings', []);
?>
</main>

<footer class="dfh-site-footer w-full bg-surface-container-lowest border-t border-white/10 mt-auto">
    <div class="max-w-[1600px] mx-auto px-4 lg:px-8 pt-10 pb-24 md:pb-10 space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="space-y-2">
                <div class="flex items-center gap-2.5">
                    <?php if (class_exists('DFT_Image_Manager')) : ?>
                        <?php echo DFT_Image_Manager::render_img($footerLogoFinal, 'theme:dfh_footer_logo', ['alt' => $siteName, 'class' => 'w-9 h-9 object-contain shrink-0', 'data-dft-img' => 'dfh_header_logo', 'width' => 36, 'height' => 36]); ?>
                    <?php else : ?>
                        <img src="<?php echo esc_url($footerLogoFinal); ?>" alt="<?php echo esc_attr($siteName); ?>" width="36" height="36" loading="lazy" decoding="async" class="w-9 h-9 object-contain shrink-0" data-dft-img="dfh_header_logo">
                    <?php endif; ?>
                    <div class="font-headline-sm uppercase text-on-surface"><?php echo esc_html($siteName); ?></div>
                </div>
                <p class="font-body-sm text-on-surface-variant" data-dft-edit="dfh_footer_desc"><?php echo esc_html($desc); ?></p>
                <div class="font-label-sm text-primary uppercase">Múi giờ: Việt Nam (GMT+7) · Tiền tệ: VNĐ</div>
                <?php if (! empty($settings['discord_url']) || ! empty($settings['telegram_url']) || ! empty($settings['support_hotline'])) : ?>
                    <div class="flex flex-wrap gap-2 pt-1 font-label-sm" data-dft-toggle="dfh_footer_show_social" style="<?php echo $showSocial ? '' : 'display:none;'; ?>">
                        <?php if (! empty($settings['discord_url'])) : ?><a href="<?php echo esc_url($settings['discord_url']); ?>" target="_blank" rel="noopener noreferrer" class="px-2 py-1 border border-primary/40 text-primary">Discord</a><?php endif; ?>
                        <?php if (! empty($settings['telegram_url'])) : ?><a href="<?php echo esc_url($settings['telegram_url']); ?>" target="_blank" rel="noopener noreferrer" class="px-2 py-1 border border-tertiary/40 text-tertiary">Telegram</a><?php endif; ?>
                        <?php if (! empty($settings['support_hotline'])) : ?><span class="px-2 py-1 border border-secondary/40 text-secondary">Hotline: <?php echo esc_html($settings['support_hotline']); ?></span><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="font-label-lg uppercase text-on-surface mb-3"><span class="text-primary"></span> Chính Sách &amp; Quy Chuẩn</div>
                <?php
                wp_nav_menu([
                    'theme_location' => 'dfh_footer',
                    'container' => false,
                    'fallback_cb' => false,
                    'menu_class' => 'dfh-footer-menu space-y-1.5 font-body-sm text-on-surface-variant',
                ]);
                ?>
            </div>

            <div data-dft-toggle="dfh_footer_show_disclaimer" style="<?php echo $showDisclaimer ? '' : 'display:none;'; ?>">
                <div class="font-label-lg uppercase text-on-surface mb-3"><span class="text-secondary"></span> <span data-dft-edit="dfh_footer_disclaimer_title"><?php echo esc_html($disclaimerTitle); ?></span></div>
                <p class="font-body-sm text-on-surface-variant p-3 bg-surface-container border border-white/10" data-dft-edit="dfh_footer_disclaimer_body">
                    <?php echo esc_html($disclaimerBody); ?>
                </p>
            </div>
        </div>

        <div class="pt-4 border-t border-white/10 flex flex-wrap justify-between gap-2 font-label-sm text-on-surface-variant">
            <span>&copy; <?php echo esc_html(wp_date('Y')); ?> <span data-dft-edit="dfh_footer_copyright"><?php echo esc_html($copyright); ?></span></span>
            <span>HỆ THỐNG DỊCH VỤ DELTA FORCE TAC-COM</span>
        </div>
    </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
