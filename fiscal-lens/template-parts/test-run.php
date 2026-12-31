<?php
/** A running test. No answers or explanations are printed here. */
$t     = fl_current_attempt();
$count = count( $t->data['q'] );
?>
<!doctype html>
<html <?php language_attributes(); ?> class="no-js">
<head>
<script>document.documentElement.className="js"</script>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body class="testing">
<form class="test" id="test" method="post" action="<?php echo esc_url( fl_test_url( $t->id ) ); ?>" data-id="<?php echo (int) $t->id; ?>" data-left="<?php echo $t->ends ? (int) max( 0, $t->ends - time() ) : ''; ?>" data-n="<?php echo (int) $t->data['n']; ?>" data-marked="<?php echo esc_attr( wp_json_encode( array_map( 'intval', $t->data['m'] ) ) ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'fl_test' ) ); ?>">
	<input type="hidden" name="fl_form" value="submit">
	<?php wp_nonce_field( 'fl_test', 'fl_nonce', false ); ?>
	<header class="test-head">
		<div class="wrap">
			<h1><?php echo esc_html( $t->title ); ?></h1>
			<?php if ( $t->ends ) : ?>
				<p class="timer" role="timer"><span class="sr">Time left </span><b data-timer><?php echo esc_html( fl_duration( $t->ends - time() ) ); ?></b></p>
			<?php endif; ?>
		</div>
	</header>
	<p class="sr" aria-live="assertive" data-say></p>
	<div class="wrap test-body">
		<main id="main">
			<p class="notice bad" role="alert" data-problem hidden></p>
			<noscript><p class="notice">Answer all the questions on this page, then press "Submit test" at the end. The timer needs JavaScript.</p></noscript>
			<?php
			foreach ( $t->data['q'] as $i => $id ) :
				$q = fl_question_data( $id );
				?>
				<fieldset class="q panel" data-q="<?php echo (int) $id; ?>">
					<legend tabindex="-1">Question <?php echo (int) $i + 1; ?> <span>of <?php echo (int) $count; ?></span></legend>
					<?php
					if ( ! $q ) {
						echo '<p>This question was removed. It is not counted.</p>';
					} else {
						fl_question_text( $q );
						echo '<div class="opts">';
						foreach ( array( 'a', 'b', 'c', 'd' ) as $key ) {
							echo '<label class="opt"><input type="radio" name="q[' . (int) $id . ']" value="' . esc_attr( $key ) . '"' . checked( isset( $t->data['a'][ $id ] ) ? $t->data['a'][ $id ] : '', $key, false ) . ' autocomplete="off"><b>' . esc_html( strtoupper( $key ) ) . '</b><span>' . nl2br( esc_html( $q[ $key ] ) ) . '</span></label>';
						}
						echo '</div>';
					}
					?>
					<p class="q-tools js-only"><button class="btn btn-line btn-small" type="button" data-mark-q>Mark for review</button><button class="btn btn-text btn-small" type="button" data-clear>Clear answer</button></p>
				</fieldset>
			<?php endforeach; ?>
		</main>
		<aside class="palette panel js-only" id="palette" aria-label="All questions">
			<div class="palette-top"><h2 class="h3">All questions</h2><button class="btn btn-line btn-small" type="button" data-palette-close>Close</button></div>
			<ol class="nums">
				<?php for ( $i = 1; $i <= $count; $i++ ) : ?><li><button type="button" data-go="<?php echo (int) $i - 1; ?>"><?php echo (int) $i; ?></button></li><?php endfor; ?>
			</ol>
			<ul class="legend">
				<li><i class="answered"></i><b data-count="answered">0</b> answered</li>
				<li><i class="seen"></i><b data-count="empty">0</b> not answered</li>
				<li><i class="marked"></i><b data-count="marked">0</b> marked for review</li>
			</ul>
			<p class="small"><?php echo esc_html( 'Correct: +' . fl_number( $t->marks ) . '. Wrong: ' . ( $t->negative > 0 ? '−' . fl_number( $t->negative ) : '0' ) . '. Not answered: 0.' ); ?></p>
			<button class="btn btn-navy btn-wide" type="button" data-finish>Submit test</button>
			<p class="small saved" data-saved role="status"></p>
		</aside>
	</div>
	<div class="test-foot js-only"><div class="wrap">
		<button class="btn btn-line" type="button" data-prev>Previous</button>
		<button class="btn btn-line palette-open" type="button" aria-expanded="false" aria-controls="palette" data-palette-open>All questions</button>
		<button class="btn btn-orange" type="button" data-next>Next</button>
	</div></div>
	<p class="wrap no-js-only"><button class="btn btn-orange">Submit test</button></p>
</form>
<dialog class="ask" id="ask" aria-labelledby="ask-title">
	<h2 id="ask-title">Submit this test?</h2>
	<p data-ask-text></p>
	<p>You cannot change your answers after you submit.</p>
	<p class="actions"><button class="btn btn-orange" type="button" data-submit>Submit test</button><button class="btn btn-line" type="button" data-back>Go back</button></p>
</dialog>
<?php wp_footer(); ?>
</body>
</html>
