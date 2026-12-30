<?php $course = (int) fl_meta( 'fl_course' ); ?>
<article class="card row">
	<span class="day-no"><small><?php echo esc_html( $course && fl_meta( 'fl_unit', $course ) ? fl_meta( 'fl_unit', $course ) : 'Lesson' ); ?></small><?php echo esc_html( fl_meta( 'fl_number' ) ); ?></span>
	<div class="card-body">
		<h3><a class="cover" href="<?php the_permalink(); ?>"><?php echo esc_html( fl_title() ); ?></a></h3>
		<p class="meta"><?php echo $course ? esc_html( fl_title( $course ) ) : ''; ?></p>
	</div>
	<p class="tags"><?php echo fl_placeholder_tag(); // phpcs:ignore ?></p>
</article>
