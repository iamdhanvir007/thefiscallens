<?php
/** "Continue with Google". Needs a Client ID and Client Secret from Google. */
defined( 'ABSPATH' ) || exit;

/** Keys can be in wp-config.php (safest) or in Fiscal Lens > Login settings. */
function fl_google_key( $which ) {
	$const = 'id' === $which ? 'FL_GOOGLE_CLIENT_ID' : 'FL_GOOGLE_CLIENT_SECRET';
	return defined( $const ) ? (string) constant( $const ) : (string) get_option( 'fl_google_' . $which, '' );
}
function fl_google_ready() {
	return fl_google_key( 'id' ) && fl_google_key( 'secret' );
}
function fl_google_callback() {
	return home_url( '/login/' );
}
function fl_google_start_url( $to = '' ) {
	return add_query_arg( array_filter( array( 'action' => 'fl_google', 'to' => $to ? rawurlencode( $to ) : '' ) ), admin_url( 'admin-post.php' ) );
}
function fl_google_cookie( $value ) {
	setcookie( 'fl_google', $value, array( 'expires' => $value ? time() + 600 : 1, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => (string) COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
}
/** Two one-time values made from the state, so nothing has to be stored. */
function fl_google_value( $use, $state ) {
	return hash_hmac( 'sha256', "fl-google-$use|$state", wp_salt( 'auth' ) );
}

function fl_google_start() {
	if ( ! fl_google_ready() ) {
		wp_safe_redirect( home_url( '/login/' ) );
		exit;
	}
	$state = bin2hex( random_bytes( 24 ) );
	nocache_headers();
	fl_google_cookie( $state . '|' . rawurlencode( fl_after_login() ) );
	wp_redirect( // phpcs:ignore -- goes to Google on purpose.
		'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
			array(
				'client_id'             => fl_google_key( 'id' ),
				'redirect_uri'          => fl_google_callback(),
				'response_type'         => 'code',
				'scope'                 => 'openid email profile',
				'state'                 => $state,
				'nonce'                 => fl_google_value( 'nonce', $state ),
				'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', fl_google_value( 'verifier', $state ), true ) ), '+/', '-_' ), '=' ), // phpcs:ignore
				'code_challenge_method' => 'S256',
				'prompt'                => 'select_account',
			),
			'',
			'&'
		)
	);
	exit;
}
add_action( 'admin_post_nopriv_fl_google', 'fl_google_start' );
add_action(
	'admin_post_fl_google',
	function () {
		wp_safe_redirect( fl_after_login() );
		exit;
	}
);

/** Google sends the student back to /login/ with a one-time code. */
function fl_google_return() {
	$get    = function ( $key ) {
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? wp_unslash( $_GET[ $key ] ) : ''; // phpcs:ignore
	};
	$cookie = isset( $_COOKIE['fl_google'] ) && is_string( $_COOKIE['fl_google'] ) ? explode( '|', wp_unslash( $_COOKIE['fl_google'] ), 2 ) : array( '' ); // phpcs:ignore
	fl_google_cookie( '' );
	if ( is_user_logged_in() ) {
		return;
	}
	if ( ! fl_google_ready() || 48 !== strlen( $cookie[0] ) || ! hash_equals( $cookie[0], $get( 'state' ) ) ) {
		fl_notice( 'Google login was not finished. Please try again.' );
		return;
	}
	if ( '' === $get( 'code' ) ) {
		fl_notice( 'Google login was cancelled.' );
		return;
	}
	$person = fl_google_person( $get( 'code' ), $cookie[0] );
	if ( is_wp_error( $person ) ) {
		update_option( 'fl_google_error', wp_date( 'j M Y, H:i' ) . ': ' . $person->get_error_message(), false );
		fl_notice( 'Google login did not work. Please try again, or use your email address.' );
		return;
	}
	$user = fl_google_user( $person );
	if ( is_wp_error( $user ) ) {
		fl_notice( $user->get_error_message() );
		return;
	}
	fl_enter( $user, isset( $cookie[1] ) ? rawurldecode( $cookie[1] ) : '' );
}

/** Swap the code for the person's details. The answer comes straight from Google over HTTPS. */
function fl_google_person( $code, $state ) {
	$reply = wp_remote_post(
		'https://oauth2.googleapis.com/token',
		array(
			'timeout' => 15,
			'body'    => array(
				'code'          => $code,
				'client_id'     => fl_google_key( 'id' ),
				'client_secret' => fl_google_key( 'secret' ),
				'redirect_uri'  => fl_google_callback(),
				'grant_type'    => 'authorization_code',
				'code_verifier' => fl_google_value( 'verifier', $state ),
			),
		)
	);
	if ( is_wp_error( $reply ) ) {
		return new WP_Error( 'google', 'Your hosting could not reach Google (' . $reply->get_error_message() . ').' );
	}
	$data = json_decode( wp_remote_retrieve_body( $reply ), true );
	if ( 200 !== wp_remote_retrieve_response_code( $reply ) || empty( $data['id_token'] ) || ! is_string( $data['id_token'] ) ) {
		$why = isset( $data['error'] ) && is_string( $data['error'] ) ? sanitize_key( $data['error'] ) : 'no details';
		return new WP_Error( 'google', "Google refused the login ($why). Check the Client ID, Client Secret and redirect address." );
	}
	$parts = explode( '.', $data['id_token'] );
	$c     = 3 === count( $parts ) ? json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true ) : null; // phpcs:ignore
	if ( ! is_array( $c ) || ! isset( $c['iss'], $c['aud'], $c['exp'], $c['sub'], $c['email'], $c['nonce'] )
		|| ! in_array( $c['iss'], array( 'https://accounts.google.com', 'accounts.google.com' ), true )
		|| $c['aud'] !== fl_google_key( 'id' ) || (int) $c['exp'] < time() - 60
		|| ! hash_equals( fl_google_value( 'nonce', $state ), (string) $c['nonce'] ) ) {
		return new WP_Error( 'google', 'The reply from Google did not pass the safety check.' );
	}
	if ( empty( $c['email_verified'] ) || 'false' === $c['email_verified'] || ! is_email( $c['email'] ) ) {
		return new WP_Error( 'google', 'Google has not verified this email address.' );
	}
	return array( 'sub' => (string) $c['sub'], 'email' => sanitize_email( $c['email'] ), 'name' => fl_clean_name( isset( $c['name'] ) ? (string) $c['name'] : '' ) );
}

/** Find or make the student. Returns a user ID. */
function fl_google_user( $person ) {
	$found = get_users( array( 'meta_key' => 'fl_google_sub', 'meta_value' => $person['sub'], 'number' => 1 ) ); // phpcs:ignore
	$user  = $found ? $found[0] : get_user_by( 'email', $person['email'] );
	if ( ! $user ) {
		$id = fl_create_student( $person['email'], '' !== $person['name'] ? $person['name'] : 'Student' );
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'google', 'The account could not be made. Please try again.' );
		}
		update_user_meta( $id, 'fl_google_sub', $person['sub'] );
		update_user_meta( $id, 'fl_email_ok', 1 );
		return $id;
	}
	if ( fl_is_staff( $user ) ) {
		return new WP_Error( 'google', 'This is an administrator account. Please log in with your password.' );
	}
	if ( ! $found ) {
		if ( get_user_meta( $user->ID, 'fl_google_sub', true ) ) {
			return new WP_Error( 'google', 'This email address is linked to a different Google account. Please contact us.' );
		}
		if ( ! get_user_meta( $user->ID, 'fl_email_ok', true ) ) {
			// Nobody has proved that they own this email until now. Someone else may
			// have made the account, so its old password and logins stop working.
			wp_set_password( wp_generate_password( 32, true, true ), $user->ID );
			WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
			delete_user_meta( $user->ID, 'fl_has_password' );
			set_transient( 'fl_linked_' . $user->ID, 1, HOUR_IN_SECONDS );
		}
		update_user_meta( $user->ID, 'fl_google_sub', $person['sub'] );
		update_user_meta( $user->ID, 'fl_email_ok', 1 );
	}
	return $user->ID;
}
