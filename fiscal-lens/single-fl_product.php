<?php
get_header();
the_post();
fl_page_head( fl_title(), fl_meta( 'fl_kind' ), '<a class="back" href="' . esc_url( home_url( '/store/' ) ) . '">Store</a>' );
?>
<div class="wrap section product-page">
	<div class="product-top"><?php if ( has_post_thumbnail() ) { the_post_thumbnail( 'large' ); } else { echo '<span class="cover-empty">Cover image<br>to be added</span>'; } ?></div>
	<div>
		<p class="tags"><?php echo fl_access_tag(); // phpcs:ignore ?></p>
		<div class="prose"><?php if ( get_the_content() ) { the_content(); } else { echo '<p>Details about this item will be added soon.</p>'; } ?></div>
		<a class="btn btn-navy" href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">Ask about this item</a>
	</div>
</div>
<?php get_footer();
