<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Định nghĩa danh mục chuyên mục chuẩn cho hệ thống Bản tin Delta Force.
 * Chỉ khởi tạo taxonomy danh mục, không tạo bản tin mẫu và không tự động tìm kiếm tin tức.
 */
final class DFH_News_Seed
{
    /**
     * Danh mục chuyên mục chuẩn của Bản tin Delta Force.
     *
     * @return array<string, array{name: string, desc: string}>
     */
    public static function categories(): array
    {
        return [
            'tin-tuc-cap-nhat' => [
                'name' => 'Cập nhật phiên bản',
                'desc' => 'Tổng hợp thông tin chính thức, định hướng cập nhật theo mùa và thay đổi lối chơi trong Delta Force.',
            ],
            'ban-va' => [
                'name' => 'Bản vá (Patch Notes)',
                'desc' => 'Chi tiết các bản vá cân bằng vũ khí, Operator, sửa lỗi và tối ưu hiệu năng Delta Force.',
            ],
            'su-kien' => [
                'name' => 'Sự kiện trong game',
                'desc' => 'Thông tin sự kiện theo mùa, nhiệm vụ giới hạn thời gian và hoạt động cộng đồng Delta Force.',
            ],
            'huong-dan' => [
                'name' => 'Hướng dẫn chơi game',
                'desc' => 'Cẩm nang về Operations, Warfare, kho đồ và kinh tế trong Delta Force.',
            ],
            'safe-box-nhiem-vu' => [
                'name' => 'Hướng dẫn Safe Box',
                'desc' => 'Thông tin hệ thống Safe Box 3×3 và chuỗi nhiệm vụ theo mùa.',
            ],
            'vat-pham-trang-bi' => [
                'name' => 'Vật phẩm & Vũ khí',
                'desc' => 'Tin tức vũ khí mới, phụ kiện Gunsmith, độ hiếm vật phẩm và trang bị trong Delta Force.',
            ],
            'ban-do' => [
                'name' => 'Bản đồ',
                'desc' => 'Thông tin bản đồ Zero Dam, Layali Grove, Space City, Brakkesh và khu vực chiến đấu mới.',
            ],
            'nhan-vat-operator' => [
                'name' => 'Nhân vật Operator',
                'desc' => 'Tin tức nhân vật Operator mới, kỹ năng và cân bằng lớp nhân vật.',
            ],
            'cong-dong' => [
                'name' => 'Tin tức Cộng đồng',
                'desc' => 'Thông báo cộng đồng, giải đấu và hoạt động chính thức của Delta Force.',
            ],
        ];
    }

    /**
     * Chỉ khởi tạo danh mục chuẩn (KHÔNG tạo bất kỳ bản tin mẫu nào).
     */
    public static function ensure_categories(): void
    {
        if (! taxonomy_exists(DFH_News::TAX_CAT)) {
            DFH_News::register_post_type_and_taxonomies();
        }
        foreach (self::categories() as $slug => $meta) {
            if (! term_exists($slug, DFH_News::TAX_CAT)) {
                wp_insert_term($meta['name'], DFH_News::TAX_CAT, [
                    'slug' => $slug,
                    'description' => $meta['desc'],
                ]);
            }
        }
    }
}
