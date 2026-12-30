<article class="card row">
	<div class="card-body">
		<h3><a class="cover" href="<?php the_permalink(); ?>"><?php echo esc_html( fl_title() ); ?></a></h3>
		<p class="meta"><?php echo esc_html( implode( ' / ', array_filter( array( fl_terms( 'fl_subject' ), fl_terms( 'fl_exam' ) ) ) ) ); ?></p>
	</div>
	<p class="tags"><?php echo fl_placeholder_tag(); // phpcs:ignore ?><span class="tag tag-free">PDF</span></p>
</article>
