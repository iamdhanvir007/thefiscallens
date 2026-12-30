<article class="card product">
	<div class="product-top">
		<?php if ( has_post_thumbnail() ) : ?>
			<?php the_post_thumbnail( 'medium', array( 'alt' => '' ) ); ?>
		<?php else : ?>
			<span class="cover-empty">Cover image<br>to be added</span>
		<?php endif; ?>
	</div>
	<div class="card-body">
		<h3><a class="cover" href="<?php the_permalink(); ?>"><?php echo esc_html( fl_title() ); ?></a></h3>
		<p class="meta"><?php echo esc_html( fl_meta( 'fl_kind' ) ); ?></p>
		<p class="tags"><?php echo fl_access_tag(); // phpcs:ignore ?></p>
	</div>
</article>
