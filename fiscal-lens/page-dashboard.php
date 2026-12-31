<?php
$user  = wp_get_current_user();
$tabs  = array( '' => 'Home', 'saved' => 'Saved', 'tests' => 'Tests', 'purchases' => 'Purchases', 'account' => 'Account' );
$show  = isset( $_GET['show'] ) ? sanitize_key( $_GET['show'] ) : ''; // phpcs:ignore
$show  = isset( $tabs[ $show ] ) ? $show : '';
$first = strtok( $user->display_name, ' ' );
get_header();
fl_page_head( '' === $show ? 'Hello, ' . $first : $tabs[ $show ] );
$form = function ( $name ) use ( $show ) {
	echo '<form class="form" method="post" action="' . esc_url( add_query_arg( 'show', $show ? $show : false, home_url( '/dashboard/' ) ) ) . '" data-busy="Please wait…"><input type="hidden" name="fl_form" value="' . esc_attr( $name ) . '">';
	wp_nonce_field( 'fl_' . $name, 'fl_nonce', false );
};

if ( fl_needs_agreement() ) :
	?>
	<div class="wrap section"><div class="account-box panel">
		<h2>One last step</h2>
		<?php
		fl_show_notices();
		$form( 'agree' );
		fl_exam_field( '' );
		fl_agree_field();
		?>
		<button class="btn btn-orange btn-wide">Continue</button></form>
		<p class="account-links"><a href="<?php echo esc_url( wp_logout_url() ); ?>">Log out</a></p>
	</div></div>
	<?php
	get_footer();
	return;
endif;
?>
<nav class="dash-tabs" aria-label="Dashboard"><div class="wrap">
	<?php foreach ( $tabs as $key => $label ) : ?>
		<a href="<?php echo esc_url( $key ? add_query_arg( 'show', $key, home_url( '/dashboard/' ) ) : home_url( '/dashboard/' ) ); ?>"<?php echo $key === $show ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
	<?php endforeach; ?>
</div></nav>
<div class="wrap section">
<?php
fl_show_notices();
if ( get_transient( 'fl_linked_' . $user->ID ) ) {
	delete_transient( 'fl_linked_' . $user->ID );
	echo '<p class="notice" role="status">Your Google account is linked. For safety, the old password no longer works. Use Google to log in, or choose a new password with "Forgot password".</p>';
}

if ( '' === $show ) :
	$courses = fl_my_courses();
	$next    = null;
	foreach ( $courses as $id => $c ) {
		if ( $c['next'] ) {
			$next = array( $id, $c['next'] );
			break;
		}
	}
	?>
	<div class="panel device" data-device hidden>
		<p><strong data-device-text></strong> Add them to your account?</p>
		<p class="actions"><button class="btn btn-navy btn-small" type="button" data-device-add>Add to my account</button><button class="btn btn-line btn-small" type="button" data-device-no>No, remove them</button></p>
	</div>
	<?php
	foreach ( fl_attempts() as $t ) :
		if ( $t->finished || ! $t->ends ) {
			continue;
		}
		?>
		<section class="continue">
			<div><h2>Your test is running</h2><p class="continue-title"><?php echo esc_html( $t->title ); ?></p><p>Time left: <?php echo esc_html( fl_duration( $t->ends - time() ) ); ?></p></div>
			<a class="btn btn-orange" href="<?php echo esc_url( fl_test_url( $t->id ) ); ?>">Continue test</a>
		</section>
	<?php endforeach; ?>
	<?php if ( $next ) : ?>
		<section class="continue">
			<div><h2>Continue learning</h2>
			<p class="continue-title"><?php echo esc_html( ( fl_meta( 'fl_unit', $next[0] ) ? fl_meta( 'fl_unit', $next[0] ) : 'Lesson' ) . ' ' . $next[1][0] . ': ' . fl_title( $next[1][1]->ID ) ); ?></p>
			<p><?php echo esc_html( fl_title( $next[0] ) ); ?></p></div>
			<a class="btn btn-orange" href="<?php echo esc_url( get_permalink( $next[1][1] ) ); ?>">Continue</a>
		</section>
	<?php endif; ?>
	<section class="dash-part"><h2>My courses</h2>
		<?php if ( $courses ) : ?>
			<div class="grid-3">
			<?php foreach ( $courses as $id => $c ) : ?>
				<article class="card"><div class="card-body"><h3><a class="cover" href="<?php echo esc_url( get_permalink( $id ) ); ?>"><?php echo esc_html( fl_title( $id ) ); ?></a></h3>
				<p class="meta"><?php echo (int) $c['done']; ?> of <?php echo (int) $c['total']; ?> open lessons done</p>
				<progress max="<?php echo (int) $c['total']; ?>" value="<?php echo (int) $c['done']; ?>" aria-label="Lessons done"></progress></div></article>
			<?php endforeach; ?>
			</div>
		<?php else : ?>
			<?php
			$exam = get_user_meta( $user->ID, 'fl_exam', true );
			fl_empty( 'Your courses will appear here', 'Open any lesson to start. We will remember where you stopped.', $exam ? '/courses/?exam=' . $exam : '/courses/', 'Choose a course' );
			?>
		<?php endif; ?>
	</section>
	<?php if ( fl_doubts_open() ) : ?>
	<section class="dash-part"><h2>Have a doubt?</h2>
		<p>Ask the AI doubt solver. It answers only from our notes. You have <?php echo (int) fl_doubts_left(); ?> of <?php echo (int) fl_doubts_daily(); ?> questions left today.</p>
		<p><a class="btn btn-navy" href="<?php echo esc_url( home_url( '/ask/' ) ); ?>">Ask a doubt</a></p>
	</section>
	<?php endif; ?>
	<section class="dash-part"><h2>Weak topics</h2>
		<?php $weak = fl_weak_topics(); ?>
		<?php if ( $weak ) : ?>
			<p>You got less than 60% right in these topics. Read them again, then retake a test.</p>
			<?php fl_topic_list( $weak ); ?>
		<?php elseif ( array_filter( wp_list_pluck( fl_attempts(), 'finished' ) ) ) : ?>
			<p class="none">No weak topics right now. A topic appears here when you get less than 60% right in at least 3 questions.</p>
		<?php else : ?>
			<p class="none">After you take a mock test, the topics you need to practise will appear here.</p>
		<?php endif; ?>
	</section>
	<?php
elseif ( 'saved' === $show ) :
	$ids   = array_keys( fl_items( 'saved' ) );
	$query = $ids ? new WP_Query( array( 'post_type' => array( 'fl_lesson', 'fl_note' ), 'post__in' => $ids, 'orderby' => 'post__in', 'posts_per_page' => 200, 'no_found_rows' => true ) ) : null;
	if ( $query && $query->have_posts() ) {
		echo '<div class="stack">';
		while ( $query->have_posts() ) {
			$query->the_post();
			get_template_part( 'template-parts/card-' . ( 'fl_note' === get_post_type() ? 'note' : 'lesson' ) );
		}
		echo '</div>';
		wp_reset_postdata();
	} else {
		fl_empty( 'Nothing saved yet', 'Press "Save for later" on a lesson or note, and it will appear here.', '/notes/', 'See free notes' );
	}
elseif ( 'tests' === $show ) :
	$tests = fl_attempts( 0, 100 );
	if ( $tests ) {
		echo '<ul class="lesson-list history">';
		foreach ( $tests as $t ) {
			echo '<li><a href="' . esc_url( fl_test_url( $t->id ) ) . '"><span class="lesson-name">' . esc_html( $t->title ) . '<span class="meta">' . esc_html( wp_date( 'j M Y, g:i a', $t->started ) ) . '</span></span>';
			echo $t->finished ? '<b class="history-score">' . esc_html( fl_points( $t->score ) . ' / ' . fl_number( $t->max_score ) ) . '</b>' : '<span class="btn btn-orange btn-small">Continue</span>';
			echo '</a></li>';
		}
		echo '</ul>';
	} else {
		fl_empty( 'No tests taken yet', 'Your scores and past tests will appear here.', '/tests/', 'See mock tests' );
	}
elseif ( 'purchases' === $show ) :
	fl_sync_user( $user->ID );
	$orders = array_filter(
		fl_orders( $user->ID ),
		function ( $o ) {
			return 'created' !== $o->status;
		}
	);
	if ( isset( $_GET['link'] ) ) { // phpcs:ignore
		echo '<p class="notice bad" role="alert">That download link has expired. Press Download to get a new one.</p>';
	}
	$pay = array(
		'done'   => array( 'good', 'Payment received. Your file is ready.' ),
		'failed' => array( 'bad', 'The payment was not finished. You can try again from the Store. If money was taken, open this page again in a few minutes.' ),
		'wait'   => array( '', 'We are checking your payment. If you paid, open this page again in a few minutes.' ),
	);
	$say = isset( $_GET['pay'] ) && is_string( $_GET['pay'] ) && isset( $pay[ $_GET['pay'] ] ) ? $pay[ $_GET['pay'] ] : null; // phpcs:ignore
	if ( $say ) {
		echo '<p class="notice ' . esc_attr( $say[0] ) . '" role="status">' . esc_html( $say[1] ) . '</p>';
	}
	if ( $orders ) {
		echo '<ul class="lesson-list papers bought">';
		foreach ( $orders as $o ) {
			$file = fl_product_file( (int) $o->product_id );
			echo '<li><div><span class="lesson-name">' . esc_html( $o->title ) . '</span><span class="meta">' . esc_html( fl_rupees( (int) $o->amount ) . ', ' . wp_date( 'j M Y', (int) ( $o->paid ? $o->paid : $o->created ) ) ) . ( 'test' === $o->mode ? ', test order' : '' ) . '</span>';
			if ( 'confirming' === $o->status ) {
				echo '<span class="meta">' . esc_html( fl_gateway_name( $o->gateway ) ) . ' is confirming this payment. Open this page again in a few minutes.</span></div>';
			} elseif ( 'refunded' === $o->status ) {
				echo '<span class="meta">Refunded</span></div>';
			} elseif ( $file ) {
				echo '<span class="meta">' . esc_html( strtoupper( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) . ' file, ' . size_format( $file['size'] ) ) . '</span></div><a class="btn btn-orange" rel="nofollow" href="' . esc_url( fl_get_url( (int) $o->product_id ) ) . '">Download<span class="sr"> ' . esc_html( $o->title ) . '</span></a>';
			} else {
				echo '<span class="meta">The file is not available right now. Please contact us.</span></div>';
			}
			echo '</li>';
		}
		echo '</ul><p class="small">A download link works for 15 minutes. Press Download again for a new one. Each file is for your own study, so please do not share it.</p>';
	} else {
		fl_empty( 'No purchases yet', 'Books and PDFs you buy will appear here to download. If you have just paid, open this page again in a few minutes.', '/store/', 'See the store' );
	}
else :
	$has = get_user_meta( $user->ID, 'fl_has_password', true );
	if ( isset( $_GET['changed'] ) ) { // phpcs:ignore
		echo '<p class="notice good" role="status">Your password is changed. Other devices are logged out.</p>';
	}
	?>
	<div class="account-parts">
		<section class="panel"><h2>Your details</h2>
			<?php $form( 'details' ); ?>
				<label>Your name<input name="fl_name" required maxlength="60" autocomplete="name" value="<?php echo esc_attr( $user->display_name ); ?>"></label>
				<p>Email address<br><strong><?php echo esc_html( $user->user_email ); ?></strong></p>
				<?php fl_exam_field( get_user_meta( $user->ID, 'fl_exam', true ) ); ?>
				<button class="btn btn-navy">Save</button>
			</form>
		</section>
		<?php if ( ! fl_is_staff() ) : ?>
		<section class="panel"><h2>Password</h2>
			<?php if ( $has ) : ?>
				<?php $form( 'password' ); ?>
					<label>Current password<input type="password" name="fl_current" required autocomplete="current-password"></label>
					<label>New password<input type="password" name="fl_password" required minlength="8" autocomplete="new-password"></label>
					<button class="btn btn-navy">Change password</button>
				</form>
			<?php else : ?>
				<p>You log in with Google, so you do not need a password here.</p>
			<?php endif; ?>
		</section>
		<section class="panel"><h2>Delete account</h2>
			<details><summary>Delete my account and progress</summary>
			<p>This removes your account, progress and saved items for ever. You also lose the files you bought. We keep payment records without your name. It cannot be undone.</p>
			<?php $form( 'delete' ); ?>
				<?php if ( $has ) : ?><label>Current password<input type="password" name="fl_current" required autocomplete="current-password"></label><?php endif; ?>
				<label>Type DELETE<input name="fl_word" required autocomplete="off"></label>
				<button class="btn btn-line">Delete my account</button>
			</form></details>
		</section>
		<?php endif; ?>
		<p><a class="btn btn-line" href="<?php echo esc_url( wp_logout_url() ); ?>">Log out</a></p>
	</div>
	<?php
endif;
echo '</div>';
get_footer();
