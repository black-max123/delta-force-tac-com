<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Quản lý & đồng bộ hình ảnh WebP 16:9 cho 5 Danh Mục Dịch Vụ vào Thư viện Media WordPress.
 *
 * - Tự động nhập đúng 1 lần 5 ảnh WebP chuẩn 16:9 (1200×675) vào WordPress Media Library khi nâng cấp lên v3.1.3.
 * - Đồng bộ đầy đủ giữa bảng dfh_services.image_url, theme_mod (dfh_svc_*_image) và Global Image Manager (slot overrides).
 * - Không ghi đè các ảnh khác (Hero, Banner, Bản tin, Vật phẩm...) và không ghi đè lại nếu Admin thay ảnh thủ công sau đó.
 */
final class DFH_Service_Media
{
    public const OPTION_SYNCED = 'dfh_service_cards_v313_synced';
    public const OPTION_RESULT = 'dfh_service_cards_v313_result';
    private const LOCK_TRANSIENT = 'dfh_service_cards_v313_lock';

    public static function init(): void
    {
        add_action('init', [self::class, 'maybe_sync_bundled_v313'], 25);
    }

    /**
     * Bản đồ 5 danh mục dịch vụ chuẩn trên Trang chủ.
     *
     * @return array<string, array{mod_key: string, bundled: string, filename: string, title: string, alt: string}>
     */
    public static function service_map(): array
    {
        return [
            'keo-lao-ban' => [
                'mod_key' => 'dfh_svc_keo_lao_ban_image',
                'bundled' => 'svc-keo-lao-ban.webp',
                'filename' => 'dfh-svc-keo-lao-ban.webp',
                'title' => 'Dịch vụ Kéo Lão Bản Delta Force',
                'alt' => 'Đội đặc nhiệm Delta Force đang tác chiến hộ tống đồng đội - Kéo Lão Bản',
            ],
            'safe-box-3x3' => [
                'mod_key' => 'dfh_svc_safe_box_image',
                'bundled' => 'svc-safe-box-3x3.webp',
                'filename' => 'dfh-svc-safe-box-3x3.webp',
                'title' => 'Dịch vụ Safe Box 3×3 Delta Force',
                'alt' => 'Hòm Safe Box 3×3 trong game Delta Force',
            ],
            'mua-do' => [
                'mod_key' => 'dfh_svc_mua_do_image',
                'bundled' => 'svc-mua-do.webp',
                'filename' => 'dfh-svc-mua-do.webp',
                'title' => 'Dịch vụ Mua Đồ Vật Phẩm Quý Hiếm Delta Force',
                'alt' => 'Vật phẩm quý hiếm Heart of Africa trong game Delta Force - Mua Đồ',
            ],
            'nap-game' => [
                'mod_key' => 'dfh_svc_nap_game_image',
                'bundled' => 'svc-nap-game.webp',
                'filename' => 'dfh-svc-nap-game.webp',
                'title' => 'Dịch vụ Nạp Game Delta Force',
                'alt' => 'Tiền tệ chính thức trong game Delta Force - Nạp Game',
            ],
            'ho-tro' => [
                'mod_key' => 'dfh_svc_ho_tro_image',
                'bundled' => 'svc-ho-tro.webp',
                'filename' => 'dfh-svc-ho-tro.webp',
                'title' => 'Trung Tâm Hỗ Trợ 24/7 Delta Force TAC-COM',
                'alt' => 'Đặc nhiệm Delta Force cùng bộ đàm hỗ trợ 24/7 chuyên nghiệp',
            ],
        ];
    }

    /**
     * Tự động nhập 5 ảnh WebP 16:9 vào WordPress Media Library đúng 1 lần sau khi nâng cấp lên v3.1.3.
     */
    public static function maybe_sync_bundled_v313(): void
    {
        if ((string) get_option(self::OPTION_SYNCED, '') === '1') {
            return;
        }
        if (get_transient(self::LOCK_TRANSIENT)) {
            return;
        }
        set_transient(self::LOCK_TRANSIENT, 1, 60);

        $results = [];
        $okCount = 0;
        foreach (self::service_map() as $slug => $cfg) {
            $srcPath = DFH_PLUGIN_DIR . 'assets/service-cards/' . $cfg['bundled'];
            if (! is_file($srcPath) || ! is_readable($srcPath)) {
                $results[$slug] = ['ok' => false, 'error' => 'missing_bundled_file'];
                continue;
            }
            $binary = file_get_contents($srcPath);
            if (! is_string($binary) || strlen($binary) < 1024) {
                $results[$slug] = ['ok' => false, 'error' => 'invalid_bundled_bytes'];
                continue;
            }

            $imported = self::import_binary_as_webp_attachment(
                $binary,
                $cfg['filename'],
                'image/webp',
                $cfg['title'],
                $cfg['alt'],
                true
            );
            if (empty($imported['ok'])) {
                $results[$slug] = $imported;
                continue;
            }

            $applied = self::apply_service_image(
                $slug,
                (int) $imported['attachment_id'],
                (string) $imported['url'],
                $cfg['alt']
            );
            $results[$slug] = $applied;
            if (! empty($applied['ok'])) {
                $okCount++;
            }
        }

        if ($okCount === count(self::service_map())) {
            update_option(self::OPTION_SYNCED, '1', false);
        }
        update_option(self::OPTION_RESULT, [
            'synced_at' => current_time('mysql'),
            'ok_count' => $okCount,
            'items' => $results,
        ], false);

        if ($okCount > 0 && class_exists('DFH_News_AI_Editor')) {
            DFH_News_AI_Editor::purge_cache_for_news();
        }
        delete_transient(self::LOCK_TRANSIENT);
    }

    /**
     * Cập nhật hình ảnh cho 1 danh mục dịch vụ từ URL HTTPS hoặc dữ liệu base64 (dùng cho MCP hoặc Admin).
     *
     * @return array<string, mixed>
     */
    public static function update_from_source(
        string $slug,
        string $imageUrl = '',
        string $imageBase64 = '',
        string $altText = '',
        int $actorId = 0
    ): array {
        $map = self::service_map();
        $slug = sanitize_key($slug);
        if (! isset($map[$slug])) {
            return [
                'ok' => false,
                'error' => 'Slug dịch vụ không hợp lệ. Chỉ hỗ trợ: ' . implode(', ', array_keys($map)),
            ];
        }

        $cfg = $map[$slug];
        $alt = trim($altText) !== '' ? sanitize_text_field($altText) : $cfg['alt'];
        $binary = '';
        $mime = 'image/webp';

        if (trim($imageBase64) !== '') {
            $cleanB64 = preg_replace('#^data:image/[a-z0-9.+-]+;base64,#i', '', trim($imageBase64)) ?? '';
            $decoded = base64_decode($cleanB64, true);
            if (! is_string($decoded) || strlen($decoded) < 1024 || strlen($decoded) > 5 * 1024 * 1024) {
                return ['ok' => false, 'error' => 'Dữ liệu image_base64 không hợp lệ hoặc vượt quá 5MB.'];
            }
            $binary = $decoded;
            $mime = self::detect_mime_from_binary($binary);
        } elseif (trim($imageUrl) !== '') {
            $url = esc_url_raw(trim($imageUrl));
            if ($url === '' || ! str_starts_with(strtolower($url), 'https://')) {
                return ['ok' => false, 'error' => 'image_url phải là đường dẫn HTTPS hợp lệ.'];
            }
            $resp = wp_safe_remote_get($url, [
                'timeout' => 25,
                'redirection' => 3,
                'user-agent' => 'DeltaForceTACCOM/3.1 (+https://ngodinhvan.id.vn)',
            ]);
            if (is_wp_error($resp)) {
                return ['ok' => false, 'error' => 'Không tải được ảnh từ URL: ' . $resp->get_error_message()];
            }
            $code = (int) wp_remote_retrieve_response_code($resp);
            $body = (string) wp_remote_retrieve_body($resp);
            if ($code < 200 || $code >= 300 || strlen($body) < 1024 || strlen($body) > 8 * 1024 * 1024) {
                return ['ok' => false, 'error' => 'Ảnh phản hồi không hợp lệ (HTTP ' . $code . ').'];
            }
            $binary = $body;
            $mime = self::detect_mime_from_binary($binary);
        } else {
            // Không truyền URL/base64 -> nạp lại từ ảnh WebP chuẩn đi kèm plugin
            $srcPath = DFH_PLUGIN_DIR . 'assets/service-cards/' . $cfg['bundled'];
            if (! is_file($srcPath)) {
                return ['ok' => false, 'error' => 'Thiếu image_url, image_base64 hoặc tệp ảnh đi kèm.'];
            }
            $binary = (string) file_get_contents($srcPath);
            $mime = 'image/webp';
        }

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return ['ok' => false, 'error' => 'Định dạng ảnh không được hỗ trợ (chỉ nhận JPG, PNG, WebP).'];
        }

        $uniqueName = 'dfh-svc-' . $slug . '-' . gmdate('Ymd-His') . '.webp';
        $imported = self::import_binary_as_webp_attachment(
            $binary,
            $uniqueName,
            $mime,
            $cfg['title'],
            $alt,
            $mime === 'image/webp' && trim($imageUrl) === '' && trim($imageBase64) === ''
        );
        if (empty($imported['ok'])) {
            return $imported;
        }

        $applied = self::apply_service_image(
            $slug,
            (int) $imported['attachment_id'],
            (string) $imported['url'],
            $alt
        );

        if (! empty($applied['ok'])) {
            if (class_exists('DFH_News_AI_Editor')) {
                DFH_News_AI_Editor::purge_cache_for_news();
            }
            if (class_exists('DFH_DB')) {
                DFH_DB::audit(
                    $actorId > 0 ? $actorId : null,
                    'service.image.updated',
                    'service',
                    (int) ($applied['service_id'] ?? 0),
                    'Cập nhật ảnh WebP 16:9 cho danh mục ' . $slug . ' (Attachment #' . (int) $imported['attachment_id'] . ')'
                );
            }
        }

        return $applied;
    }

    private static function detect_mime_from_binary(string $binary): string
    {
        if (str_starts_with($binary, "RIFF") && substr($binary, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        if (str_starts_with($binary, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($binary, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }
        if (function_exists('getimagesizefromstring')) {
            $info = @getimagesizefromstring($binary);
            if (is_array($info) && ! empty($info['mime'])) {
                return (string) $info['mime'];
            }
        }

        return '';
    }

    /**
     * Lưu ảnh vào WordPress Media Library ở định dạng WebP chuẩn 16:9 (1200×675).
     *
     * @return array<string, mixed>
     */
    private static function import_binary_as_webp_attachment(
        string $binary,
        string $targetFilename,
        string $mime,
        string $title,
        string $alt,
        bool $alreadyExact16x9Webp = false
    ): array {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => 'webp',
        };
        $baseName = preg_replace('/\.(webp|jpe?g|png)$/i', '', sanitize_file_name($targetFilename)) ?: 'dfh-service';
        $uploadName = $baseName . '.' . $ext;

        $uploaded = wp_upload_bits($uploadName, null, $binary);
        if (! empty($uploaded['error']) || empty($uploaded['file'])) {
            return ['ok' => false, 'error' => 'wp_upload_bits lỗi: ' . (string) ($uploaded['error'] ?? 'unknown')];
        }

        $filePath = (string) $uploaded['file'];
        $finalPath = $filePath;
        $finalMime = $mime;

        if (! $alreadyExact16x9Webp) {
            $editor = wp_get_image_editor($filePath);
            if (! is_wp_error($editor)) {
                $size = $editor->get_size();
                $w = (int) ($size['width'] ?? 0);
                $h = (int) ($size['height'] ?? 0);
                if ($w > 0 && $h > 0) {
                    $targetRatio = 16.0 / 9.0;
                    $curRatio = $w / $h;
                    if (abs($curRatio - $targetRatio) > 0.03) {
                        if ($curRatio > $targetRatio) {
                            $cropW = (int) round($h * $targetRatio);
                            $cropX = max(0, (int) floor(($w - $cropW) / 2));
                            $editor->crop($cropX, 0, $cropW, $h);
                        } else {
                            $cropH = (int) round($w / $targetRatio);
                            $cropY = max(0, (int) floor(($h - $cropH) / 2));
                            $editor->crop(0, $cropY, $w, $cropH);
                        }
                    }
                    $editor->resize(1200, 675, true);
                }
                if ($editor->supports_mime_type('image/webp')) {
                    $editor->set_quality(84);
                    $webpTarget = preg_replace('/\.(jpe?g|png|webp)$/i', '.webp', $filePath);
                    if (is_string($webpTarget) && $webpTarget !== '') {
                        $saved = $editor->save($webpTarget, 'image/webp');
                        if (! is_wp_error($saved) && ! empty($saved['path']) && is_file((string) $saved['path'])) {
                            if ($saved['path'] !== $filePath && is_file($filePath)) {
                                @unlink($filePath);
                            }
                            $finalPath = (string) $saved['path'];
                            $finalMime = 'image/webp';
                        }
                    }
                }
            }
        }

        $uploads = wp_get_upload_dir();
        $relPath = ltrim(str_replace(wp_normalize_path((string) $uploads['basedir']), '', wp_normalize_path($finalPath)), '/');
        $finalUrl = trailingslashit((string) $uploads['baseurl']) . $relPath;

        $attId = wp_insert_attachment([
            'guid' => $finalUrl,
            'post_mime_type' => $finalMime,
            'post_title' => $title,
            'post_content' => '',
            'post_status' => 'inherit',
        ], $finalPath);

        if (is_wp_error($attId) || (int) $attId <= 0) {
            return ['ok' => false, 'error' => 'Không thể đăng ký tệp ảnh vào Thư viện Media WordPress.'];
        }

        $attId = (int) $attId;
        $meta = wp_generate_attachment_metadata($attId, $finalPath);
        if (is_array($meta)) {
            wp_update_attachment_metadata($attId, $meta);
        }
        update_post_meta($attId, '_wp_attachment_image_alt', $alt);

        $attUrl = wp_get_attachment_url($attId);
        $resolvedUrl = is_string($attUrl) && $attUrl !== '' ? $attUrl : $finalUrl;

        return [
            'ok' => true,
            'attachment_id' => $attId,
            'url' => $resolvedUrl,
            'mime' => $finalMime,
        ];
    }

    /**
     * Đồng bộ ảnh Media Library vào DB dfh_services, theme_mod và Global Image Manager slot overrides.
     *
     * @return array<string, mixed>
     */
    public static function apply_service_image(string $slug, int $attId, string $url, string $alt): array
    {
        global $wpdb;
        $map = self::service_map();
        if (! isset($map[$slug])) {
            return ['ok' => false, 'error' => 'unknown_service_slug'];
        }
        $cfg = $map[$slug];
        $table = DFH_DB::table('services');

        $svcId = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $slug));
        if ($svcId > 0) {
            $wpdb->update($table, ['image_url' => $url], ['id' => $svcId]);
        }
        if ($slug === 'mua-do') {
            $wpdb->update($table, ['image_url' => $url], ['slug' => 'tim-do-do']);
        }

        set_theme_mod($cfg['mod_key'], $url);

        // Đồng bộ slot override của Global Image Manager (không chạm vào global_urls để giữ nguyên ảnh Hero & khu vực khác)
        $gimOpt = get_option('dft_gim_overrides', []);
        if (! is_array($gimOpt)) {
            $gimOpt = ['slots' => [], 'global_urls' => []];
        }
        if (! isset($gimOpt['slots']) || ! is_array($gimOpt['slots'])) {
            $gimOpt['slots'] = [];
        }
        if (! isset($gimOpt['global_urls']) || ! is_array($gimOpt['global_urls'])) {
            $gimOpt['global_urls'] = [];
        }
        $slotEntry = [
            'url' => $url,
            'attachment_id' => $attId,
            'alt' => $alt,
            'object_fit' => 'cover',
            'object_position' => '50% 50%',
            'updated_at' => current_time('mysql'),
        ];
        $gimOpt['slots']['theme:' . $cfg['mod_key']] = $slotEntry;
        if ($svcId > 0) {
            $gimOpt['slots']['db:services:' . $svcId] = $slotEntry;
        }
        update_option('dft_gim_overrides', $gimOpt, false);

        return [
            'ok' => true,
            'slug' => $slug,
            'service_id' => $svcId,
            'mod_key' => $cfg['mod_key'],
            'attachment_id' => $attId,
            'url' => $url,
            'alt' => $alt,
        ];
    }
}
