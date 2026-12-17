<?php get_header(); ?>
<div class="w-full min-h-[60vh]">
    <?php
    while (have_posts()) {
        the_post();
        the_content();
    }
    ?>
</div>
<?php get_footer(); ?>
