<?php get_header(); ?>
<?php
if (have_posts()) {
    while (have_posts()) {
        the_post();
        the_content();
    }
} elseif (shortcode_exists('dfh_home')) {
    echo do_shortcode('[dfh_home]');
}
?>
<?php get_footer(); ?>
