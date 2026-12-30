<?php
get_header();
$title = is_search() ? 'Search results for "' . get_search_query( false ) . '"' : wp_strip_all_tags( get_the_archive_title() );
fl_page_head( $title );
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
	fl_empty( 'Nothing found', 'Try another word, or look through the courses.', '/courses/', 'See courses' );
}
echo '</div>';
get_footer();
