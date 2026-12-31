<?php
$lesson = isset( $_GET['lesson'] ) ? absint( $_GET['lesson'] ) : 0; // phpcs:ignore
$lesson = in_array( get_post_type( $lesson ), array( 'fl_lesson', 'fl_note' ), true ) && 'publish' === get_post_status( $lesson ) ? $lesson : 0;
get_header();
fl_page_head( 'Ask a doubt', 'Answers come only from The Fiscal Lens notes', $lesson ? '<a class="back" href="' . esc_url( get_permalink( $lesson ) ) . '">' . esc_html( fl_title( $lesson ) ) . '</a>' : '' );
?>
<div class="wrap section narrow">
<?php
if ( ! fl_doubts_open() || ! fl_library_size() ) :
	fl_empty( 'The doubt solver is coming soon', 'You can send your question to your teacher now.', '/contact/', 'Ask your teacher' );
elseif ( ! is_user_logged_in() ) :
	?>
	<div class="empty"><h2>Log in to ask a doubt</h2><p>You can ask <?php echo (int) fl_doubts_daily(); ?> questions each day. It is free for students.</p><a class="btn btn-orange" rel="nofollow" href="<?php echo esc_url( fl_login_url( '', fl_doubts_url( $lesson ) ) ); ?>">Log in or create an account</a></div>
	<?php
elseif ( fl_needs_agreement() ) :
	fl_empty( 'One last step', 'Please finish your account in the dashboard first.', '/dashboard/', 'Open my dashboard' );
else :
	$left = fl_doubts_left();
	?>
	<form class="form js-only" data-ask data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'fl_ask' ) ); ?>" data-lesson="<?php echo (int) $lesson; ?>">
		<label>Your question<textarea name="question" rows="3" minlength="5" maxlength="500" required<?php echo $left ? '' : ' disabled'; ?>></textarea></label>
		<p class="small">You are asking an AI, not a person. Ask one full question at a time. Please do not write your name, phone number or other private details.</p>
		<div class="ask-end"><button class="btn btn-orange"<?php echo $left ? '' : ' disabled'; ?>>Get answer</button><span data-left><?php echo (int) $left; ?> of <?php echo (int) fl_doubts_daily(); ?> questions left today</span></div>
		<p class="notice bad" role="alert" data-note hidden></p>
	</form>
	<p class="no-js-only">Please turn on JavaScript in your browser to ask a doubt.</p>
	<div class="doubts" data-doubts aria-live="polite">
		<?php
		foreach ( fl_doubts() as $d ) {
			echo fl_doubt_html( $d ); // phpcs:ignore -- escaped in the plugin.
		}
		?>
	</div>
<?php endif; ?>
</div>
<?php get_footer();
