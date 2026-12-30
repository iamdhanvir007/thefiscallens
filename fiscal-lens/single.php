<?php
get_header();
the_post();
fl_page_head( fl_title(), get_the_date( 'j F Y' ), '<a class="back" href="' . esc_url( home_url( '/blog/' ) ) . '">Blog</a>' );
?>
<article class="wrap section narrow prose"><?php echo fl_placeholder_tag(); // phpcs:ignore ?><?php the_post_thumbnail( 'large' ); ?><?php the_content(); ?></article>
<?php get_footer();
