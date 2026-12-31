<?php
get_header();
the_post();
fl_page_head( fl_title(), implode( ' / ', array_filter( array( fl_terms( 'fl_subject' ), fl_terms( 'fl_exam' ) ) ) ), '<a class="back" href="' . esc_url( home_url( '/notes/' ) ) . '">All free notes</a>' );
?>
<div class="wrap section narrow">
	<div class="lesson-tools"><?php fl_save_button(); ?><?php fl_ask_button(); ?><?php echo fl_placeholder_tag(); // phpcs:ignore ?></div>
	<div class="prose"><?php the_content(); ?></div>
	<?php if ( fl_meta( 'fl_file' ) ) : ?>
		<a class="btn btn-orange" href="<?php echo esc_url( fl_meta( 'fl_file' ) ); ?>" target="_blank" rel="noopener">Open PDF</a>
	<?php else : ?>
		<?php fl_empty( 'This PDF is coming soon', 'The file has not been added yet.', '/notes/', 'See all notes' ); ?>
	<?php endif; ?>
</div>
<?php get_footer();
