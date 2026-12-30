<?php
get_header();
fl_page_head( 'Blog', 'Updates and articles from The Fiscal Lens.' );
echo '<div class="wrap section">';
if ( have_posts() ) {
	echo '<div class="grid-3">';
	while ( have_posts() ) {
		the_post();
		get_template_part( 'template-parts/card-post' );
	}
	echo '</div>';
	fl_pagination();
} else {
	fl_empty( 'No posts yet', 'New updates will appear here.', '/courses/', 'See courses' );
}
echo '</div>';
get_footer();
