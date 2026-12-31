<?php
/** Log in, create account, new password, and account settings. */
defined( 'ABSPATH' ) || exit;

/** Messages for the current page. */
function fl_notice( $text = null, $good = false ) {
	static $list = array();
	if ( null !== $text ) {
		$list[] = array( $text, $good );
	}
	return $list;
}
function fl_posted( $key ) {
	return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? trim( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore
}
/** Passwords are used exactly as typed. */
function fl_posted_password( $key ) {
	return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore
}

/** Where to go after login: only pages on this website. */
function fl_after_login( $to = '' ) {
	$to = $to ? $to : ( isset( $_REQUEST['to'] ) && is_string( $_REQUEST['to'] ) ? wp_unslash( $_REQUEST['to'] ) : '' ); // phpcs:ignore
	return '' !== trim( $to ) ? wp_validate_redirect( $to, home_url( '/dashboard/' ) ) : home_url( '/dashboard/' );
}
function fl_login_url( $view = '', $to = '' ) {
	return add_query_arg( array_filter( array( 'view' => $view, 'to' => $to ? rawurlencode( $to ) : '' ) ), home_url( '/login/' ) );
}

/* ---------- Limits on guessing passwords, also for wp-login.php ---------- */

function fl_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
}
/** Stored under a hash, never as a plain email or address. */
function fl_limit_key( $what, $value ) {
	return 'fl_lim_' . substr( wp_hash( $what . '|' . strtolower( $value ) ), 0, 24 );
}
function fl_limit_hit( $what, $value, $max, $seconds ) {
	$key   = fl_limit_key( $what, $value );
	$count = (int) get_transient( $key );
	if ( $count >= $max ) {
		return true;
	}
	set_transient( $key, $count + 1, $seconds );
	return false;
}
/** An email address and a username for the same person share one limit. */
function fl_login_subject( $login ) {
	$user = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
	return ( $user ? 'u' . $user->ID : $login ) . '|' . fl_ip();
}
add_filter(
	'authenticate',
	function ( $user, $login, $password ) {
		if ( '' !== (string) $login && '' !== (string) $password && (int) get_transient( fl_limit_key( 'login', fl_login_subject( $login ) ) ) >= 8 ) {
			return new WP_Error( 'fl_wait', 'Too many wrong tries. Please wait 15 minutes, or choose a new password.' );
		}
		return $user;
	},
	100,
	3
);
add_action(
	'wp_login_failed',
	function ( $login, $error = null ) {
		if ( ! $error || 'fl_wait' !== $error->get_error_code() ) {
			fl_limit_hit( 'login', fl_login_subject( $login ), 8, 15 * MINUTE_IN_SECONDS );
		}
	},
	10,
	2
);

/* ---------- Creating accounts ---------- */

/** The internal username never contains the student's email. */
function fl_create_student( $email, $name, $password = '' ) {
	do {
		$login = 'student-' . strtolower( wp_generate_password( 10, false ) );
	} while ( username_exists( $login ) );
	$data = wp_slash(
		array(
			'user_login'   => $login,
			'user_email'   => $email,
			'display_name' => $name,
			'nickname'     => $name,
			'first_name'   => $name,
			'role'         => 'fl_student',
		)
	);
	// WordPress uses the password exactly as given, so it must not get extra slashes.
	$data['user_pass'] = '' !== $password ? $password : wp_generate_password( 32, true, true );
	$id                = wp_insert_user( $data );
	if ( ! is_wp_error( $id ) && '' !== $password ) {
		update_user_meta( $id, 'fl_has_password', 1 );
	}
	return $id;
}

function fl_clean_name( $name ) {
	return mb_substr( trim( preg_replace( '/[<>\p{C}]+/u', '', sanitize_text_field( $name ) ) ), 0, 60 );
}
function fl_password_problem( $password, $email = '' ) {
	if ( mb_strlen( $password ) < 8 ) {
		return 'The password must have at least 8 letters or numbers.';
	}
	if ( strlen( $password ) > 200 ) {
		return 'The password is too long.';
	}
	if ( $email && false !== stripos( $email, $password ) || preg_match( '/^(.)\1+$/', $password ) || in_array( strtolower( $password ), array( 'password', '12345678', '123456789', '1234567890', 'qwertyuiop', 'password1', 'password123', '11223344', 'india123', 'abcd1234' ), true ) ) {
		return 'This password is too easy to guess. Please choose another.';
	}
	return '';
}

/** Log the student in and leave the page. */
function fl_enter( $user_id, $to = '' ) {
	wp_set_current_user( $user_id );
	wp_set_auth_cookie( $user_id, true, is_ssl() );
	wp_safe_redirect( fl_after_login( $to ) );
	exit;
}

/* ---------- The login page ---------- */

add_action(
	'template_redirect',
	function () {
		$login = is_page( 'login' );
		if ( ! $login && ! is_page( 'dashboard' ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // Asks caching plugins to leave these pages alone.
		}
		nocache_headers();
		header( 'Referrer-Policy: same-origin' );
		if ( ! $login ) {
			if ( ! is_user_logged_in() ) {
				$show = isset( $_GET['show'] ) ? sanitize_key( $_GET['show'] ) : ''; // phpcs:ignore
				wp_safe_redirect( fl_login_url( '', $show ? add_query_arg( 'show', $show, home_url( '/dashboard/' ) ) : '' ) );
				exit;
			}
			fl_handle_dashboard_forms();
			return;
		}
		if ( isset( $_GET['state'] ) ) { // phpcs:ignore -- WordPress removes Google's "error" value, so only this one is checked.
			fl_google_return();
		}
		if ( is_user_logged_in() ) {
			wp_safe_redirect( fl_after_login() );
			exit;
		}
		$form = fl_posted( 'fl_form' );
		if ( ! $form ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( fl_posted( 'fl_nonce' ) ), 'fl_' . $form ) ) {
			fl_notice( 'This page was open for too long. Please try again.' );
			return;
		}
		$handlers = array( 'login' => 'fl_do_login', 'join' => 'fl_do_join', 'forgot' => 'fl_do_forgot', 'set' => 'fl_do_set' );
		if ( isset( $handlers[ $form ] ) ) {
			call_user_func( $handlers[ $form ] );
		}
	},
	5
);

function fl_do_login() {
	$login = fl_posted( 'fl_email' );
	if ( '' === $login || '' === fl_posted_password( 'fl_password' ) ) {
		fl_notice( 'Please type your email address and password.' );
		return;
	}
	$user = wp_signon( array( 'user_login' => $login, 'user_password' => fl_posted_password( 'fl_password' ), 'remember' => true ), is_ssl() );
	if ( is_wp_error( $user ) ) {
		fl_notice( 'fl_wait' === $user->get_error_code() ? $user->get_error_message() : 'The email address or password is not correct.' );
		return;
	}
	wp_safe_redirect( fl_after_login() );
	exit;
}

function fl_do_join() {
	$name     = fl_clean_name( fl_posted( 'fl_name' ) );
	$email    = sanitize_email( fl_posted( 'fl_email' ) );
	$password = fl_posted_password( 'fl_password' );
	if ( '' !== fl_posted( 'website' ) ) {
		return; // Hidden field: only spam robots fill it in.
	}
	$problems = array();
	if ( '' === $name ) {
		$problems[] = 'Please type your name.';
	}
	if ( ! is_email( $email ) || strlen( $email ) > 100 ) {
		$problems[] = 'Please type a correct email address.';
	}
	$weak = fl_password_problem( $password, $email );
	if ( $weak ) {
		$problems[] = $weak;
	}
	if ( ! fl_posted( 'fl_agree' ) ) {
		$problems[] = 'Please tick the box about age and permission.';
	}
	if ( ! $problems && email_exists( $email ) ) {
		$problems[] = 'There is already an account with this email address. Log in, or choose "Forgot password".';
	}
	if ( ! $problems && fl_limit_hit( 'join', fl_ip(), 40, HOUR_IN_SECONDS ) ) {
		$problems[] = 'Too many accounts were made from this connection. Please try again in an hour.';
	}
	if ( ! $problems ) {
		$id = fl_create_student( $email, $name, $password );
		if ( ! is_wp_error( $id ) ) {
			update_user_meta( $id, 'fl_agreed', current_time( 'mysql', true ) );
			fl_save_exam( $id );
			fl_enter( $id );
		}
		$problems[] = 'The account could not be made. Please try again.';
	}
	array_map( 'fl_notice', $problems );
}

function fl_do_forgot() {
	$email = sanitize_email( fl_posted( 'fl_email' ) );
	if ( ! is_email( $email ) ) {
		fl_notice( 'Please type a correct email address.' );
		return;
	}
	if ( fl_limit_hit( 'forgot', $email, 3, HOUR_IN_SECONDS ) || fl_limit_hit( 'forgot-ip', fl_ip(), 30, HOUR_IN_SECONDS ) ) {
		fl_notice( 'Too many requests. Please try again in an hour.' );
		return;
	}
	if ( email_exists( $email ) ) {
		retrieve_password( $email );
	}
	// The same answer either way, so nobody can test which emails have accounts here.
	fl_notice( 'If there is an account for this email address, a link is on its way. Check your spam folder too. If nothing arrives in 10 minutes, contact us.', true );
}

/** Students set their new password on our own page. */
add_filter(
	'retrieve_password_message',
	function ( $message, $key, $login, $user ) {
		if ( fl_is_staff( $user ) ) {
			return $message;
		}
		$url = add_query_arg( array( 'view' => 'set', 'key' => rawurlencode( $key ), 'who' => rawurlencode( $login ) ), home_url( '/login/' ) );
		return 'Hello ' . $user->display_name . ",\r\n\r\nUse this link to choose a new password for The Fiscal Lens:\r\n\r\n$url\r\n\r\nThe link works for one day. If you did not ask for this, you can ignore this email.\r\n";
	},
	10,
	4
);

function fl_reset_user() {
	$get = function ( $key ) {
		return isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ? wp_unslash( $_REQUEST[ $key ] ) : ''; // phpcs:ignore
	};
	$user = '' !== $get( 'key' ) && '' !== $get( 'who' ) ? check_password_reset_key( $get( 'key' ), $get( 'who' ) ) : null;
	return $user instanceof WP_User ? $user : null;
}
function fl_do_set() {
	$user = fl_reset_user();
	if ( ! $user ) {
		return; // The page explains that the link has expired.
	}
	$weak = fl_password_problem( fl_posted_password( 'fl_password' ), $user->user_email );
	if ( $weak ) {
		fl_notice( $weak );
		return;
	}
	reset_password( $user, fl_posted_password( 'fl_password' ) );
	WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
	delete_transient( fl_limit_key( 'login', 'u' . $user->ID . '|' . fl_ip() ) );
	update_user_meta( $user->ID, 'fl_has_password', 1 );
	update_user_meta( $user->ID, 'fl_email_ok', 1 );
	fl_enter( $user->ID );
}

/* ---------- Dashboard forms ---------- */

function fl_exams() {
	$terms = get_terms( array( 'taxonomy' => 'fl_exam', 'hide_empty' => false ) );
	return is_wp_error( $terms ) ? array() : wp_list_pluck( $terms, 'name', 'slug' );
}
function fl_save_exam( $user_id ) {
	$exam = sanitize_title( fl_posted( 'fl_exam' ) );
	update_user_meta( $user_id, 'fl_exam', isset( fl_exams()[ $exam ] ) ? $exam : '' );
}
/** Accounts made with Google confirm age and permission once. */
function fl_needs_agreement() {
	return ! fl_is_staff() && ! get_user_meta( get_current_user_id(), 'fl_agreed', true );
}

function fl_handle_dashboard_forms() {
	$form = fl_posted( 'fl_form' );
	if ( ! $form ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_key( fl_posted( 'fl_nonce' ) ), 'fl_' . $form ) ) {
		fl_notice( 'This page was open for too long. Please try again.' );
		return;
	}
	$user = wp_get_current_user();
	$has  = (bool) get_user_meta( $user->ID, 'fl_has_password', true );
	if ( 'agree' === $form ) {
		if ( ! fl_posted( 'fl_agree' ) ) {
			fl_notice( 'Please tick the box to continue.' );
			return;
		}
		update_user_meta( $user->ID, 'fl_agreed', current_time( 'mysql', true ) );
		fl_save_exam( $user->ID );
		wp_safe_redirect( home_url( '/dashboard/' ) );
		exit;
	}
	if ( 'details' === $form ) {
		$name = fl_clean_name( fl_posted( 'fl_name' ) );
		if ( '' === $name ) {
			fl_notice( 'Please type your name.' );
			return;
		}
		wp_update_user( wp_slash( array( 'ID' => $user->ID, 'display_name' => $name, 'nickname' => $name, 'first_name' => $name ) ) );
		wp_set_current_user( 0 );
		wp_set_current_user( $user->ID );
		fl_save_exam( $user->ID );
		fl_notice( 'Your details are saved.', true );
		return;
	}
	if ( fl_is_staff() ) {
		return; // Administrators change passwords and accounts in WordPress.
	}
	if ( ( 'password' === $form || 'delete' === $form ) && $has ) {
		if ( fl_limit_hit( 'confirm', (string) $user->ID, 10, 15 * MINUTE_IN_SECONDS ) ) {
			fl_notice( 'Too many tries. Please wait 15 minutes.' );
			return;
		}
		if ( ! wp_check_password( fl_posted_password( 'fl_current' ), $user->user_pass, $user->ID ) ) {
			fl_notice( 'Your current password is not correct.' );
			return;
		}
	}
	if ( 'password' === $form && $has ) {
		$weak = fl_password_problem( fl_posted_password( 'fl_password' ), $user->user_email );
		if ( $weak ) {
			fl_notice( $weak );
			return;
		}
		wp_set_password( fl_posted_password( 'fl_password' ), $user->ID ); // Also logs out other devices.
		WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		wp_safe_redirect( add_query_arg( array( 'show' => 'account', 'changed' => 1 ), home_url( '/dashboard/' ) ) );
		exit;
	}
	if ( 'delete' === $form ) {
		if ( 'DELETE' !== strtoupper( fl_posted( 'fl_word' ) ) ) {
			fl_notice( 'To delete your account, type the word DELETE.' );
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user->ID );
		wp_logout();
		wp_safe_redirect( add_query_arg( 'deleted', 1, home_url( '/login/' ) ) );
		exit;
	}
}

add_filter(
	'logout_redirect',
	function ( $to, $asked, $user ) {
		return $user instanceof WP_User && ! fl_is_staff( $user ) ? home_url( '/login/?out=1' ) : $to;
	},
	10,
	3
);
// The website sends its own reset link, so students need no "password changed" email.
add_filter(
	'wp_send_new_user_notification_to_admin',
	'__return_false'
);
