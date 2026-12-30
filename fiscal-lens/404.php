<?php
get_header();
fl_page_head( 'We could not find this page', 'The link may be old, or the address may have a typing mistake.' );
?>
<div class="wrap section narrow"><p>Try one of these instead:</p>
<ul class="exams"><li><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a></li><li><a href="<?php echo esc_url( home_url( '/courses/' ) ); ?>">Courses</a></li><li><a href="<?php echo esc_url( home_url( '/notes/' ) ); ?>">Free Notes</a></li><li><a href="<?php echo esc_url( home_url( '/tests/' ) ); ?>">Mock Tests</a></li></ul></div>
<?php get_footer();
