<?php
/** Small locks for WordPress. Account, payment and file checks are in their own files. */
defined( 'ABSPATH' ) || exit;

// Nobody can change plugin or theme code from inside WordPress, even with a stolen admin password.
if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

// Old remote-login door that attackers use to guess passwords. This website does not need it.
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'xmlrpc_methods', '__return_empty_array' );
add_filter( 'pings_open', '__return_false', 20 );
add_filter(
	'wp_headers',
	function ( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}
);
add_filter(
	'wp_is_application_passwords_available_for_user',
	function ( $on, $user ) {
		return $on && user_can( $user, 'manage_options' );
	},
	10,
	2
);

// This website shows no comments, so it does not accept any. Otherwise robots fill it with spam.
add_filter( 'comments_open', '__return_false', 20 );
add_filter( 'feed_links_show_comments_feed', '__return_false' );
add_action(
	'admin_menu',
	function () {
		remove_menu_page( 'edit-comments.php' );
	},
	99
);

// The WordPress version and extra links are not shown.
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'wp_shortlink_wp_head' );
remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
add_filter( 'the_generator', '__return_empty_string' );

/* ---------- Login names stay private ---------- */

add_filter(
	'rest_pre_dispatch',
	function ( $result, $server, $request ) {
		if ( 0 === stripos( $request->get_route(), '/wp/v2/users' ) && ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'rest_forbidden', 'Not available.', array( 'status' => is_user_logged_in() ? 403 : 401 ) );
		}
		return $result;
	},
	10,
	3
);
add_action(
	'template_redirect',
	function () {
		if ( is_author() || isset( $_GET['author'] ) ) { // phpcs:ignore
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			remove_action( 'template_redirect', 'redirect_canonical' );
		}
	},
	0
);
add_filter(
	'oembed_response_data',
	function ( $data ) {
		unset( $data['author_url'] );
		$data['author_name'] = 'The Fiscal Lens';
		return $data;
	}
);
add_filter(
	'the_author',
	function ( $name ) {
		return is_admin() ? $name : 'The Fiscal Lens';
	}
);
/** wp-login.php does not say which part was wrong. */
add_filter(
	'authenticate',
	function ( $user ) {
		if ( is_wp_error( $user ) && in_array( $user->get_error_code(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ), true ) ) {
			return new WP_Error( 'incorrect_password', 'The email address or password is not correct.' );
		}
		return $user;
	},
	101
);

/* ---------- Rules for the browser ---------- */

add_action(
	'send_headers',
	function () {
		if ( headers_sent() ) {
			return;
		}
		header_remove( 'X-Powered-By' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' ); // Other websites cannot put this one inside a frame to trick students.
		header( "Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'" );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
	}
);
