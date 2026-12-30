<?php
get_header();
the_post();
fl_page_head( get_the_title() );
?>
<div class="wrap section narrow prose"><?php the_content(); ?></div>
<?php get_footer();
