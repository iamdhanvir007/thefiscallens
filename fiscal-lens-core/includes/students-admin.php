<?php
/** Admin pages: list of students, and login settings. */
defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'fiscal-lens', 'Students', 'Students', 'manage_options', 'fl-students', 'fl_students_page', 2 );
		add_submenu_page( 'fiscal-lens', 'Login settings', 'Login settings', 'manage_options', 'fl-login', 'fl_login_settings_page' );
	},
	22
);

function fl_students_page() {
	global $wpdb;
	$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
	$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore
	$query  = new WP_User_Query(
		array_filter(
			array(
				'role'           => 'fl_student',
				'number'         => 30,
				'paged'          => $page,
				'orderby'        => 'registered',
				'order'          => 'DESC',
				'search'         => $search ? "*$search*" : '',
				'search_columns' => array( 'user_email', 'display_name' ),
			)
		)
	);
	$users  = $query->get_results();
	$stats  = array();
	if ( $users ) {
		$ids = implode( ',', array_map( 'intval', wp_list_pluck( $users, 'ID' ) ) );
		foreach ( $wpdb->get_results( 'SELECT user_id, SUM(kind = "done") AS done, MAX(at) AS last FROM ' . fl_activity_table() . " WHERE user_id IN ($ids) GROUP BY user_id" ) as $row ) { // phpcs:ignore
			$stats[ $row->user_id ] = $row;
		}
	}
	$tests = array();
	if ( $users ) {
		$tests = $wpdb->get_results( 'SELECT user_id, COUNT(*) AS taken, AVG(100 * score / NULLIF(max_score, 0)) AS average FROM ' . fl_attempts_table() . " WHERE finished > 0 AND user_id IN ($ids) GROUP BY user_id", OBJECT_K ); // phpcs:ignore
	}
	$exams = fl_exams();
	$total = (int) $query->get_total();
	echo '<div class="wrap"><h1>Students</h1><p>' . (int) $total . ( $search ? ' found' : ' in total' ) . '. Please keep these details private.</p>';
	echo '<form method="get"><input type="hidden" name="page" value="fl-students"><p class="search-box"><label class="screen-reader-text" for="fl-s">Search students</label><input type="search" id="fl-s" name="s" value="' . esc_attr( $search ) . '" placeholder="Name or email"><button class="button">Search</button></p></form>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Exam</th><th scope="col">Joined</th><th scope="col">Lessons done</th><th scope="col">Tests taken</th><th scope="col">Average score</th><th scope="col">Last study</th><th scope="col">Account</th></tr></thead><tbody>';
	foreach ( $users as $user ) {
		$s    = isset( $stats[ $user->ID ] ) ? $stats[ $user->ID ] : null;
		$exam = get_user_meta( $user->ID, 'fl_exam', true );
		echo '<tr><td>' . esc_html( $user->display_name ) . '</td><td>' . esc_html( $user->user_email ) . '</td><td>' . esc_html( isset( $exams[ $exam ] ) ? $exams[ $exam ] : 'Not chosen' ) . '</td><td>' . esc_html( get_date_from_gmt( $user->user_registered, 'j M Y' ) ) . '</td><td>' . (int) ( $s ? $s->done : 0 ) . '</td><td>' . (int) ( isset( $tests[ $user->ID ] ) ? $tests[ $user->ID ]->taken : 0 ) . '</td><td>' . ( isset( $tests[ $user->ID ] ) ? (int) round( (float) $tests[ $user->ID ]->average ) . '%' : 'No tests' ) . '</td><td>' . esc_html( $s ? get_date_from_gmt( $s->last, 'j M Y' ) : 'Not yet' ) . '</td><td><a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">Edit or set password</a></td></tr>';
	}
	if ( ! $users ) {
		echo '<tr><td colspan="9">' . ( $search ? 'No student matches this search.' : 'No students yet. They will appear here after they create an account.' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	$links = paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $page, 'total' => max( 1, (int) ceil( $total / 30 ) ) ) );
	echo $links ? '<div class="tablenav"><div class="tablenav-pages">' . $links . '</div></div>' : ''; // phpcs:ignore
	echo '</div>';
}

add_action(
	'admin_post_fl_login_settings',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fl_login_settings' );
		$lines  = array();
		$id     = sanitize_text_field( fl_posted( 'fl_id' ) );
		$secret = sanitize_text_field( fl_posted( 'fl_secret' ) );
		if ( fl_posted( 'fl_remove' ) ) {
			delete_option( 'fl_google_id' );
			delete_option( 'fl_google_secret' );
			delete_option( 'fl_google_error' );
			fl_flash( array( 'Google login is turned off.' ), 'success' );
		} elseif ( ! preg_match( '/^[\w-]+\.apps\.googleusercontent\.com$/', $id ) ) {
			$lines[] = 'The Client ID is not correct. It ends with .apps.googleusercontent.com';
		} elseif ( '' === $secret && '' === get_option( 'fl_google_secret', '' ) ) {
			$lines[] = 'Please paste the Client Secret too.';
		} else {
			update_option( 'fl_google_id', $id, false );
			if ( '' !== $secret ) {
				update_option( 'fl_google_secret', $secret, false );
			}
			delete_option( 'fl_google_error' );
			fl_flash( array( 'Saved. The Google button is now on the login page. Please test it in a private window.' ), 'success' );
		}
		if ( $lines ) {
			fl_flash( $lines );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=fl-login' ) );
		exit;
	}
);

function fl_login_settings_page() {
	$fixed = defined( 'FL_GOOGLE_CLIENT_ID' ) || defined( 'FL_GOOGLE_CLIENT_SECRET' );
	$error = get_option( 'fl_google_error' );
	echo '<div class="wrap fl-wrap"><h1>Login settings</h1><p>Email login works without any setup. Follow these steps to add the "Continue with Google" button.</p>';
	echo '<p>Google login is <strong>' . ( fl_google_ready() ? 'on' : 'off' ) . '</strong>.</p>';
	if ( $error ) {
		echo '<div class="notice notice-warning inline"><p>Last problem: ' . esc_html( $error ) . '</p></div>';
	}
	if ( ! is_ssl() ) {
		echo '<div class="notice notice-warning inline"><p>Your website does not use https yet. Turn on the free SSL certificate in your hosting first, because Google needs it.</p></div>';
	}
	echo '<ol class="fl-steps"><li>Open <a href="https://console.cloud.google.com/auth/overview" target="_blank" rel="noopener">Google Cloud Console</a>, log in, and create a project called "The Fiscal Lens".</li>';
	echo '<li>Fill in the app name and your email. For the audience, choose <strong>External</strong>.</li>';
	echo '<li>Under <strong>Clients</strong>, create a client. For the type, choose <strong>Web application</strong>.</li>';
	echo '<li>Under <strong>Authorised redirect URIs</strong>, paste this address exactly: <input type="text" readonly class="regular-text code" aria-label="Redirect address" value="' . esc_attr( fl_google_callback() ) . '" onfocus="this.select()"></li>';
	echo '<li>Copy the Client ID and Client Secret into the boxes below. Never share the secret with anyone.</li>';
	echo '<li>Under <strong>Audience</strong>, press <strong>Publish app</strong>, so every student can use it.</li></ol>';
	if ( $fixed ) {
		echo '<p>The keys are set in wp-config.php, so they cannot be changed here.</p></div>';
		return;
	}
	echo '<form class="fl-panel" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" autocomplete="off"><input type="hidden" name="action" value="fl_login_settings">';
	wp_nonce_field( 'fl_login_settings' );
	echo '<p class="fl-field"><label for="fl_id">Client ID</label><input class="large-text code" id="fl_id" name="fl_id" value="' . esc_attr( get_option( 'fl_google_id', '' ) ) . '"></p>';
	echo '<p class="fl-field"><label for="fl_secret">Client Secret</label><input type="password" class="large-text code" id="fl_secret" name="fl_secret" autocomplete="new-password" placeholder="' . ( get_option( 'fl_google_secret' ) ? 'Saved. Leave empty to keep it.' : '' ) . '"></p>';
	echo '<p><button class="button button-primary">Save</button> ' . ( fl_google_ready() ? '<button class="button" name="fl_remove" value="1">Turn off Google login</button>' : '' ) . '</p></form></div>';
}
