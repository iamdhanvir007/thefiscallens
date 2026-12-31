<?php
$facts = array();
if ( fl_meta( 'fl_papers' ) ) {
	$facts['Papers'] = fl_meta( 'fl_papers' );
}
if ( fl_meta( 'fl_questions' ) ) {
	$facts['MCQs each'] = fl_meta( 'fl_questions' );
}
?>
<article class="card">
	<div class="card-body">
		<h3><a class="cover" href="<?php the_permalink(); ?>"><?php echo esc_html( fl_title() ); ?></a></h3>
		<p><?php echo esc_html( get_the_excerpt() ); ?></p>
		<?php if ( $facts ) : ?>
			<dl class="facts"><?php foreach ( $facts as $k => $v ) : ?><div><dt><?php echo esc_html( $k ); ?></dt><dd><?php echo esc_html( $v ); ?></dd></div><?php endforeach; ?></dl>
		<?php endif; ?>
		<p class="tags"><?php $open = count( fl_test_papers( get_the_ID() ) ); ?><?php echo $open ? '<span class="tag tag-free">' . esc_html( 1 === $open ? '1 paper open' : "$open papers open" ) . '</span>' : '<span class="tag tag-soon">Coming Soon</span>'; ?></p>
	</div>
</article>
