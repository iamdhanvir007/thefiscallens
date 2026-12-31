<?php
/** Admin page: checks to finish before the website goes public. */
defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'fiscal-lens', 'Launch check', 'Launch check', 'manage_options', 'fl-launch', 'fl_launch_page', 1 );
	},
	26
);

/** Each check: state (ok, fix, look), title, what to do, link. */
function fl_launch_checks() {
	global $wp_version;
	require_once ABSPATH . 'wp-admin/includes/update.php';
	$checks = array();
	$add    = function ( $state, $title, $text = '', $link = '' ) use ( &$checks ) {
		$checks[] = array( true === $state ? 'ok' : ( false === $state ? 'fix' : $state ), $title, $text, $link );
	};
	$https = 0 === strpos( home_url(), 'https://' ) && 0 === strpos( site_url(), 'https://' );
	$add( $https, 'Safe connection (https)', 'Turn on the free SSL certificate in your hosting. Then change both addresses in Settings, General to start with https://. Students must not log in before this is done.', 'options-general.php' );
	if ( $https ) {
		$reply = wp_remote_get( set_url_scheme( home_url( '/' ), 'http' ), array( 'redirection' => 0, 'timeout' => 8 ) );
		$moved = ! is_wp_error( $reply ) && 0 === strpos( (string) wp_remote_retrieve_header( $reply, 'location' ), 'https://' );
		$add( $moved ? true : 'look', 'Old http address moves to https', 'Type your address with http:// in the browser. It must change to https:// by itself. If not, turn on "Force HTTPS" in your hosting.' );
	}

	$todo = count( fl_todo() );
	$add( 0 === $todo, 'Placeholders and drafts replaced', "$todo things are not finished. They are listed on Start here. Until then, those pages stay out of Google.", 'admin.php?page=fiscal-lens' );

	$legal = array();
	foreach ( array( 'privacy' => 'Privacy Policy', 'terms' => 'Terms of Use', 'refund-policy' => 'Refund Policy' ) as $slug => $name ) {
		$page = get_page_by_path( $slug );
		if ( ! $page || 'publish' !== $page->post_status || fl_unfinished( $page ) ) {
			$legal[] = $name;
		}
	}
	$add( ! $legal, 'Legal pages checked', implode( ', ', $legal ) . ': ask someone who knows Indian law to check them, above all the part about students under 18. Then remove the [DRAFT] and [TO CONFIRM] marks.', 'edit.php?post_type=page' );

	$samples = array_filter( array( get_page_by_path( 'hello-world', OBJECT, 'post' ), get_page_by_path( 'sample-page' ) ), function ( $p ) { return $p && 'publish' === $p->post_status; } );
	$add( ! $samples, 'WordPress sample pages removed', 'Move "Hello world!" and "Sample Page" to the trash.', $samples && 'page' === reset( $samples )->post_type ? 'edit.php?post_type=page' : 'edit.php' );

	$admins = get_users( array( 'role' => 'administrator' ) );
	$easy   = array_filter( $admins, function ( $u ) { return in_array( strtolower( $u->user_login ), array( 'admin', 'administrator', 'root', 'test' ), true ); } );
	$add( ! $easy, 'Admin name is hard to guess', 'Your username is easy to guess. Add a new user with the Administrator role and a different username (it needs a different email address too), log in with it, then delete the old one and give its content to the new user.', 'user-new.php' );
	$add( 1 === count( $admins ) ? true : 'look', 1 === count( $admins ) ? 'You are the only admin' : count( $admins ) . ' people are admins', 'Admins can see all student details. Remove anyone you do not know.', 'users.php?role=administrator' );
	$add( ! get_option( 'users_can_register' ), 'WordPress sign-up is closed', 'Untick "Anyone can register" in Settings, General. Students join on your own Login page instead.', 'options-general.php' );

	$core    = get_core_updates();
	$old     = $core && ! is_wp_error( $core ) && isset( $core[0]->response ) && 'upgrade' === $core[0]->response;
	$plugins = get_site_transient( 'update_plugins' );
	$themes  = get_site_transient( 'update_themes' );
	$waiting = ( $old ? 1 : 0 ) + ( ! empty( $plugins->response ) ? count( $plugins->response ) : 0 ) + ( ! empty( $themes->response ) ? count( $themes->response ) : 0 );
	$seen    = get_site_transient( 'update_core' );
	$known   = $seen && ! empty( $seen->updates ) && $seen->last_checked > time() - 3 * DAY_IN_SECONDS;
	$add( $waiting ? false : ( $known ? true : 'look' ), $waiting ? 'Updates are waiting' : ( $known ? "WordPress is up to date ($wp_version)" : 'Updates' ), $waiting ? 'Install them. Old versions are a common way websites get hacked.' : 'WordPress could not look for updates lately. Open the Updates page and press "Check again".', 'update-core.php' );
	$add( version_compare( PHP_VERSION, '8.2', '>=' ) ? true : 'look', 'PHP version ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'Choose PHP 8.2 or newer in your hosting panel. Older versions may no longer get safety fixes.' );
	$add( ! ( WP_DEBUG && WP_DEBUG_DISPLAY ), 'Error messages are hidden', 'Set WP_DEBUG to false in wp-config.php.' );

	$open = fl_private_is_open();
	$add( null === $open ? 'look' : ! $open, 'Paid files are private', $open ? 'Anyone with the address could open your paid files. Do not add paid files yet. Ask your hosting to turn on .htaccess, or set FL_PRIVATE_DIR to a folder outside the website.' : 'This could not be checked from here. Ask your hosting if .htaccess files work.' );
	$add( '' !== (string) get_option( 'permalink_structure' ), 'Clear web addresses', 'Choose "Post name" in Settings, Permalinks.', 'options-permalink.php' );

	$mail = get_option( 'fl_mail_test' );
	$add( $mail ? 'look' : false, 'Email works', $mail ? 'A test email was sent on ' . wp_date( 'j M Y', (int) $mail ) . '. Did it reach your inbox, not spam? If not, students cannot reset their passwords. Ask your hosting how to send email from WordPress.' : 'Press "Send me a test email" below.' );
	$add( 'look', 'Payments are in test mode', 'No real money can move. Real payments are a separate step after you approve them.', 'admin.php?page=fl-payments' );
	$add( 'look', 'Backup', 'Turn on automatic backups in your hosting. Check that they include the database, which holds students, tests and orders.' );
	$add( (bool) get_option( 'blog_public' ), 'Google may show your website', 'Do this last. Untick "Discourage search engines" in Settings, Reading.', 'options-reading.php' );
	return $checks;
}

add_action(
	'admin_post_fl_launch',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fl_launch' );
		if ( fl_posted( 'mail' ) ) {
			$to   = wp_get_current_user()->user_email;
			$sent = wp_mail( $to, 'The Fiscal Lens: test email', "Your website can send email.\n\nIf this is in your spam folder, ask your hosting how to fix it before launch." );
			if ( $sent ) {
				update_option( 'fl_mail_test', time(), false );
			}
			fl_flash( array( $sent ? "Test email sent to $to. Check your inbox and spam folder." : 'The email could not be sent. Ask your hosting how to send email from WordPress.' ), $sent ? 'success' : 'error' );
		} else {
			$code = fl_posted( 'verify' );
			$code = preg_match( '/content=["\']([^"\']+)/', $code, $m ) ? $m[1] : $code;
			$good = '' === $code || preg_match( '/^[\w-]{20,100}$/', $code );
			if ( $good ) {
				update_option( 'fl_google_verify', $code );
			}
			fl_flash( array( $good ? 'Saved. Now press Verify in Google Search Console.' : 'This does not look like the Google code. Copy the whole "HTML tag" line.' ), $good ? 'success' : 'error' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=fl-launch' ) );
		exit;
	}
);

function fl_launch_page() {
	$checks = fl_launch_checks();
	$names  = array( 'fix' => 'To do', 'look' => 'Check yourself', 'ok' => 'Done' );
	$count  = array_count_values( wp_list_pluck( $checks, 0 ) );
	$fix    = $count['fix'] ?? 0;
	echo '<div class="wrap fl-wrap"><h1>Launch check</h1><p>' . ( $fix ? '<strong>' . (int) $fix . ( 1 === $fix ? ' thing is' : ' things are' ) . ' left to do</strong> before you share the website.' : '<strong>Everything that can be checked here is done.</strong> Read the "Check yourself" lines once more.' ) . '</p>';
	foreach ( $names as $state => $name ) {
		if ( empty( $count[ $state ] ) ) {
			continue;
		}
		echo '<h2>' . esc_html( $name ) . '</h2><ul class="fl-checks">';
		foreach ( $checks as list( $s, $title, $text, $link ) ) {
			if ( $s === $state ) {
				echo '<li class="is-' . esc_attr( $s ) . '"><strong>' . esc_html( $title ) . '</strong>' . ( 'ok' !== $s && $text ? '<p>' . esc_html( $text ) . ( $link ? ' <a href="' . esc_url( admin_url( $link ) ) . '">Open</a>' : '' ) . '</p>' : '' ) . '</li>';
			}
		}
		echo '</ul>';
	}
	$form = function () {
		echo '<form class="fl-panel" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fl_launch">';
		wp_nonce_field( 'fl_launch', '_wpnonce', false );
	};
	echo '<h2>Test your email</h2>';
	$form();
	echo '<p>Students need email to reset their password. The test goes to ' . esc_html( wp_get_current_user()->user_email ) . '.</p><p><button class="button" name="mail" value="1">Send me a test email</button></p></form>';
	echo '<h2>Get found on Google</h2>';
	$form();
	echo '<ol class="fl-steps"><li>Open <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console</a> and choose "URL prefix". Type <code>' . esc_html( home_url( '/' ) ) . '</code></li><li>Choose "HTML tag", copy the line and paste it here.</li><li>Save, then press Verify in Google.</li><li>In Google, open Sitemaps and add <code>wp-sitemap.xml</code></li></ol><p>New websites can take days or weeks to appear in Google.</p>';
	echo '<p class="fl-field"><label for="fl-verify">Google code</label><input type="text" class="regular-text code" id="fl-verify" name="verify" value="' . esc_attr( get_option( 'fl_google_verify', '' ) ) . '"></p><p><button class="button button-primary">Save</button></p></form></div>';
}
