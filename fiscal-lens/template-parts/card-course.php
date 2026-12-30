<?php $length = fl_course_length(); ?>
<article class="card course">
	<div class="course-top">
		<?php if ( has_post_thumbnail() ) : ?>
			<?php the_post_thumbnail( 'medium_large', array( 'alt' => '' ) ); ?>
		<?php elseif ( $length ) : ?>
			<?php list( $n, $unit ) = explode( ' ', $length ); ?>
			<p class="figure"><b><?php echo esc_html( $n ); ?></b> <?php echo esc_html( $unit ); ?></p>
		<?php else : ?>
			<p class="figure figure-text"><?php echo esc_html( fl_terms( 'fl_exam' ) ); ?></p>
		<?php endif; ?>
	</div>
	<div class="card-body">
		<h3><a class="cover" href="<?php the_permalink(); ?>"><?php echo esc_html( fl_title() ); ?></a></h3>
		<p class="meta"><?php echo esc_html( fl_terms( 'fl_exam' ) ); ?></p>
		<?php if ( fl_meta( 'fl_bonus' ) ) : ?>
			<p class="meta">Bonus: <?php echo esc_html( fl_meta( 'fl_bonus' ) ); ?></p>
		<?php endif; ?>
		<p class="tags"><?php echo fl_access_tag(); // phpcs:ignore ?></p>
	</div>
</article>
