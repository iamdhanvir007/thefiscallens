<article class="card">
	<?php if ( has_post_thumbnail() ) { the_post_thumbnail( 'medium_large', array( 'alt' => '' ) ); } ?>
	<div class="card-body">
		<h3><a class="cover" href="<?php the_permalink(); ?>"><?php echo esc_html( fl_title() ); ?></a></h3>
		<p class="meta"><time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date( 'j F Y' ) ); ?></time></p>
		<p class="tags"><?php echo fl_placeholder_tag(); // phpcs:ignore ?></p>
	</div>
</article>
