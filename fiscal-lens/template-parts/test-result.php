<?php
/** Score, topics and answers of a submitted test. */
$t       = fl_current_attempt();
$source  = $t->source_id;
$lesson  = 'fl_lesson' === get_post_type( $source );
$parent  = $lesson ? $source : (int) get_post_meta( $source, 'fl_series', true );
$skipped = $t->total - $t->correct - $t->wrong;
$topics  = fl_topic_scores( fl_attempt_results( $t ) );
get_header();
fl_page_head( 'Your result', $t->title, '<a class="back" href="' . esc_url( home_url( '/dashboard/?show=tests' ) ) . '">My tests</a>' );
?>
<div class="wrap section result">
	<section class="score panel" aria-label="Score">
		<p class="score-main"><b><?php echo esc_html( fl_points( $t->score ) ); ?></b> out of <?php echo esc_html( fl_number( $t->max_score ) ); ?></p>
		<div class="bar" aria-hidden="true"><i class="right" style="flex:<?php echo (int) $t->correct; ?>"></i><i class="wrong" style="flex:<?php echo (int) $t->wrong; ?>"></i><i style="flex:<?php echo (int) $skipped; ?>"></i></div>
		<dl class="facts">
			<div><dt><i class="right"></i>Correct</dt><dd><?php echo (int) $t->correct; ?></dd></div>
			<div><dt><i class="wrong"></i>Wrong</dt><dd><?php echo (int) $t->wrong; ?></dd></div>
			<div><dt><i></i>Not answered</dt><dd><?php echo (int) $skipped; ?></dd></div>
		</dl>
		<p class="meta"><?php echo esc_html( 'Time used: ' . fl_duration( $t->finished - $t->started ) . '. ' . ( $t->negative > 0 && $t->wrong ? fl_number( $t->wrong * $t->negative ) . ' marks were cut for wrong answers.' : '' ) ); ?></p>
		<div class="actions">
			<?php fl_start_button( $source, 'Try again', 'btn-orange' ); ?>
			<?php if ( $parent && 'publish' === get_post_status( $parent ) ) : ?><a class="btn btn-line" href="<?php echo esc_url( get_permalink( $parent ) ); ?>"><?php echo $lesson ? 'Back to the lesson' : 'All papers'; ?></a><?php endif; ?>
		</div>
	</section>
	<?php if ( $topics ) : ?>
		<section><h2>Your topics</h2><?php fl_topic_list( $topics ); ?></section>
	<?php endif; ?>
	<section data-review>
		<h2>Answers and explanations</h2>
		<div class="review-filter js-only" role="group" aria-label="Show">
			<?php foreach ( array( 'all' => array( 'All', $t->total ), 'wrong' => array( 'Wrong', $t->wrong ), 'skipped' => array( 'Not answered', $skipped ), 'right' => array( 'Correct', $t->correct ) ) as $key => list( $label, $n ) ) : ?>
				<button type="button" data-show="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo 'all' === $key ? 'true' : 'false'; ?>"<?php echo $n ? '' : ' disabled'; ?>><?php echo esc_html( "$label ($n)" ); ?></button>
			<?php endforeach; ?>
		</div>
		<?php
		foreach ( $t->data['q'] as $i => $id ) :
			$q    = fl_question_data( $id );
			$key  = isset( $t->data['k'][ $id ] ) ? $t->data['k'][ $id ] : '';
			$mine = isset( $t->data['a'][ $id ] ) ? $t->data['a'][ $id ] : '';
			if ( ! $q || ! $key ) {
				echo '<article class="q panel"><h3>Question ' . ( (int) $i + 1 ) . '</h3><p>This question was removed after your test.</p></article>';
				continue;
			}
			$state = '' === $mine ? 'skipped' : ( $mine === $key ? 'right' : 'wrong' );
			?>
			<article class="q panel" data-state="<?php echo esc_attr( $state ); ?>">
				<h3>Question <?php echo (int) $i + 1; ?> <span class="state <?php echo esc_attr( $state ); ?>"><?php echo esc_html( array( 'right' => 'Correct', 'wrong' => 'Wrong', 'skipped' => 'Not answered' )[ $state ] ); ?></span></h3>
				<?php fl_question_text( $q ); ?>
				<ul class="opts">
					<?php
					foreach ( array( 'a', 'b', 'c', 'd' ) as $o ) {
						$notes = array_filter( array( $o === $q['answer'] ? 'Correct answer' : '', $o === $mine ? 'Your answer' : '' ) );
						echo '<li class="opt' . ( $o === $q['answer'] ? ' is-right' : ( $o === $mine ? ' is-wrong' : '' ) ) . '"><b>' . esc_html( strtoupper( $o ) ) . '</b><span>' . nl2br( esc_html( $q[ $o ] ) ) . ( $notes ? '<em>' . esc_html( implode( '. ', $notes ) ) . '</em>' : '' ) . '</span></li>';
					}
					?>
				</ul>
				<?php if ( $q['answer'] !== $key ) : ?><p class="small">The answer to this question was corrected after your test. Your score did not change.</p><?php endif; ?>
				<?php if ( '' !== $q['explanation'] ) : ?><div class="why"><h4>Explanation</h4><p><?php echo nl2br( esc_html( $q['explanation'] ) ); ?></p></div><?php endif; ?>
			</article>
		<?php endforeach; ?>
	</section>
</div>
<?php
get_footer();
