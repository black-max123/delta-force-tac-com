<?php get_header(); ?>
<div class="max-w-5xl mx-auto px-4 py-10 space-y-6">
    <?php if (have_posts()) : while (have_posts()) : the_post(); ?>
        <article class="bg-surface-container border border-white/10 p-6">
            <h1 class="font-headline-lg uppercase text-on-surface mb-3"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h1>
            <div class="font-body-md text-on-surface-variant"><?php the_content(); ?></div>
        </article>
    <?php endwhile; else : ?>
        <div class="bg-surface-container border border-white/10 p-6 text-on-surface-variant">Chưa có nội dung. Hãy vào <strong>Quản trị WordPress → Delta Force Hub → Khởi tạo nhanh</strong> để khởi tạo toàn bộ website.</div>
    <?php endif; ?>
</div>
<?php get_footer(); ?>
