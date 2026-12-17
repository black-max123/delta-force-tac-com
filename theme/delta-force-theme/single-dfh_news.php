<?php
/**
 * Mẫu hiển thị trang chi tiết Bản tin Delta Force (CPT: dfh_news).
 */
get_header();

if (! defined('DFH_RENDERED_SINGLE_NEWS')) {
    define('DFH_RENDERED_SINGLE_NEWS', true);
}

while (have_posts()) :
    the_post();
    if (class_exists('DFH_News')) {
        echo DFH_News::render_single_article(get_the_ID(), false);
    } else {
        echo '<div class="max-w-4xl mx-auto px-4 py-10"><h1 class="font-headline-lg uppercase mb-4">' . esc_html(get_the_title()) . '</h1><div class="prose">' . apply_filters('the_content', get_the_content()) . '</div></div>';
    }
endwhile;

get_footer();
