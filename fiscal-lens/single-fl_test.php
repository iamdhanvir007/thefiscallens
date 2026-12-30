<?php
get_header();
the_post();
fl_page_head( fl_title(), get_the_excerpt(), '<a class="back" href="' . esc_url( home_url( '/tests/' ) ) . '">All mock tests</a>' );
$facts = array_filter( array( 'Papers' => fl_meta( 'fl_papers' ), 'MCQs in each paper' => fl_meta( 'fl_questions' ), 'For' => fl_terms( 'fl_exam' ), 'Subject' => fl_terms( 'fl_subject' ) ) );
?>
<div class="wrap section narrow">
	<dl class="fact-table"><?php foreach ( $facts as $k => $v ) : ?><div><dt><?php echo esc_html( $k ); ?></dt><dd><?php echo esc_html( $v ); ?></dd></div><?php endforeach; ?></dl>
	<div class="prose"><?php the_content(); ?></div>
	<?php $papers = function_exists( 'fl_test_papers' ) ? fl_test_papers( get_the_ID() ) : array(); ?>
	<?php if ( $papers ) : ?>
		<h2>Papers</h2>
		<ul class="lesson-list papers">
			<?php foreach ( $papers as $paper ) : ?>
				<?php $cut = (float) fl_meta( 'fl_negative', $paper->ID ); ?>
				<li><span class="lesson-name"><?php echo esc_html( get_the_title( $paper ) ); ?></span><span class="meta"><?php echo count( fl_get_question_ids( $paper->ID ) ); ?> MCQs, <?php echo (int) fl_meta( 'fl_minutes', $paper->ID ); ?> minutes, <?php echo $cut ? esc_html( "$cut marks cut for a wrong answer" ) : 'no negative marking'; ?></span></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php fl_empty( 'This test opens soon', 'You will be able to take it here with a timer, and see your score and explanations.', '/tests/', 'See all tests' ); ?>
</div>
<?php get_footer();
