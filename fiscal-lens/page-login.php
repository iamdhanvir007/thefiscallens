<?php
$view = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : ''; // phpcs:ignore
$to   = isset( $_REQUEST['to'] ) && is_string( $_REQUEST['to'] ) ? wp_unslash( $_REQUEST['to'] ) : ''; // phpcs:ignore
$view = in_array( $view, array( 'join', 'forgot', 'set' ), true ) ? $view : 'login';
$head = array( 'login' => 'Log in', 'join' => 'Create your free account', 'forgot' => 'Forgot password', 'set' => 'Choose a new password' );
get_header();
fl_page_head( $head[ $view ] );
$open = function ( $form ) use ( $view, $to ) {
	$url = 'set' === $view ? home_url( '/login/?view=set' ) : fl_login_url( 'login' === $view ? '' : $view );
	echo '<form class="form" method="post" action="' . esc_url( $url ) . '" data-busy="Please wait…"><input type="hidden" name="fl_form" value="' . esc_attr( $form ) . '"><input type="hidden" name="to" value="' . esc_attr( $to ) . '">';
	wp_nonce_field( 'fl_' . $form, 'fl_nonce', false );
};
$email = '<label>Email address<input type="email" name="fl_email" required maxlength="100" autocomplete="email" value="' . esc_attr( fl_posted( 'fl_email' ) ) . '"></label>';
?>
<div class="wrap section"><div class="account-box panel">
	<?php
	if ( isset( $_GET['out'] ) ) { // phpcs:ignore
		echo '<p class="notice" role="status">You are logged out.</p>';
	}
	if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore
		echo '<p class="notice" role="status">Your account and progress are deleted.</p>';
	}
	fl_show_notices();
	if ( ( 'login' === $view || 'join' === $view ) && fl_google_ready() ) :
		?>
		<a class="btn btn-line btn-wide google" href="<?php echo esc_url( fl_google_start_url( $to ) ); ?>" rel="nofollow">
			<svg viewBox="0 0 48 48" width="22" height="22" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.7 1.200 9.200 3.600l6.900-6.900C35.900 2.400 30.500 0 24 0 14.600 0 6.500 5.400 2.600 13.200l8 6.200C12.400 13.700 17.700 9.500 24 9.500z"/><path fill="#4285F4" d="M47 24.500c0-1.600-.2-3.100-.4-4.500H24v9h12.900c-.6 2.900-2.300 5.400-4.800 7.100l7.700 6C44.400 38 47 31.800 47 24.500z"/><path fill="#FBBC05" d="M10.500 28.600a14.500 14.500 0 0 1 0-9.200l-8-6.200a24 24 0 0 0 0 21.600z"/><path fill="#34A853" d="M24 48c6.500 0 11.900-2.100 15.900-5.800l-7.700-6c-2.200 1.400-4.900 2.300-8.200 2.300-6.300 0-11.600-4.200-13.500-9.900l-8 6.200C6.500 42.600 14.600 48 24 48z"/></svg>
			Continue with Google</a>
		<p class="or"><span>or use your email</span></p>
		<?php
	endif;

	if ( 'login' === $view ) :
		$open( 'login' );
		// Administrators may log in with a username, so this box accepts any text.
		?>
			<label>Email address<input type="text" inputmode="email" name="fl_email" required autocomplete="username" autocapitalize="none" value="<?php echo esc_attr( fl_posted( 'fl_email' ) ); ?>"></label>
			<label>Password<input type="password" name="fl_password" required autocomplete="current-password"></label>
			<button class="btn btn-orange btn-wide">Log in</button>
		</form>
		<p class="account-links"><a href="<?php echo esc_url( fl_login_url( 'forgot' ) ); ?>">Forgot password?</a><a href="<?php echo esc_url( fl_login_url( 'join', $to ) ); ?>">Create a free account</a></p>
		<?php
	elseif ( 'join' === $view ) :
		$open( 'join' );
		?>
			<label>Your name<input name="fl_name" required maxlength="60" autocomplete="name" value="<?php echo esc_attr( fl_posted( 'fl_name' ) ); ?>"></label>
			<?php echo $email; // phpcs:ignore ?>
			<label>Password<input type="password" name="fl_password" required minlength="8" autocomplete="new-password" aria-describedby="pw-help"></label>
			<p class="small" id="pw-help">At least 8 letters or numbers.</p>
			<?php fl_exam_field( sanitize_title( fl_posted( 'fl_exam' ) ) ); ?>
			<?php fl_agree_field(); ?>
			<label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
			<button class="btn btn-orange btn-wide">Create account</button>
		</form>
		<p class="account-links"><a href="<?php echo esc_url( fl_login_url( '', $to ) ); ?>">I already have an account</a></p>
		<?php
	elseif ( 'forgot' === $view ) :
		?>
		<p>Type your email address. We will send you a link to choose a new password.</p>
		<?php
		$open( 'forgot' );
		echo $email; // phpcs:ignore
		?>
			<button class="btn btn-orange btn-wide">Send the link</button>
		</form>
		<p class="account-links"><a href="<?php echo esc_url( fl_login_url() ); ?>">Back to login</a><a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">Contact us</a></p>
		<?php
	elseif ( fl_reset_user() ) :
		$open( 'set' );
		?>
			<input type="hidden" name="key" value="<?php echo esc_attr( wp_unslash( $_REQUEST['key'] ) ); // phpcs:ignore ?>">
			<input type="hidden" name="who" value="<?php echo esc_attr( wp_unslash( $_REQUEST['who'] ) ); // phpcs:ignore ?>">
			<label>New password<input type="password" name="fl_password" required minlength="8" autocomplete="new-password" aria-describedby="pw-help"></label>
			<p class="small" id="pw-help">At least 8 letters or numbers.</p>
			<button class="btn btn-orange btn-wide">Save and log in</button>
		</form>
		<?php
	else :
		?>
		<p>This link has expired or was already used.</p>
		<a class="btn btn-orange btn-wide" href="<?php echo esc_url( fl_login_url( 'forgot' ) ); ?>">Get a new link</a>
	<?php endif; ?>
</div>
<p class="account-note">You can watch lessons and read free notes without an account. An account saves your progress on every device.</p>
</div>
<?php
get_footer();
