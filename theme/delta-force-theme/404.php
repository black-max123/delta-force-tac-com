<?php get_header(); ?>
<div class="max-w-xl mx-auto px-4 py-16 text-center space-y-4">
    <div class="font-label-lg text-error uppercase">LỖI 404</div>
    <h1 class="font-headline-xl uppercase text-on-surface">Không Tìm Thấy Trang</h1>
    <p class="text-on-surface-variant">Đường dẫn bạn truy cập không tồn tại hoặc đã được di chuyển.</p>
    <a href="<?php echo esc_url(home_url('/')); ?>" class="tactical-btn-primary inline-block px-6 py-2.5 text-label-md">Về Trang Chủ</a>
</div>
<?php get_footer(); ?>
