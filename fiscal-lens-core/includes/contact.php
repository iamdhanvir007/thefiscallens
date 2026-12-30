<?php
defined( 'ABSPATH' ) || exit;

/** Contact form. Collects only name, email and message. */
function fl_handle_contact() {
	$back = home_url( '/contact/' );
	$go   = function ( $status ) use ( $back ) {
		wp_safe_redirect( add_query_arg( 'sent', $status, $back ) . '#contact-form' );
		exit;
	};
	$get  = function ( $key ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? trim( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore
	};

	if ( ! wp_verify_nonce( sanitize_key( $get( 'fl_nonce' ) ), 'fl_contact' ) ) {
		$go( 'expired' );
	}
	if ( '' !== $get( 'website' ) ) {
		$go( 'yes' ); // Hidden field: only spam robots fill it in.
	}

	$name    = sanitize_text_field( $get( 'fl_name' ) );
	$email   = sanitize_email( $get( 'fl_email' ) );
	$message = sanitize_textarea_field( $get( 'fl_message' ) );
	if ( '' === $name || ! is_email( $email ) || '' === $message || strlen( $name ) > 200 || strlen( $message ) > 5000 ) {
		$go( 'check' );
	}

	// At most 5 messages an hour from one connection. The address is stored only as a hash.
	$key   = 'fl_contact_' . substr( wp_hash( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ), 0, 20 ); // phpcs:ignore
	$count = (int) get_transient( $key );
	if ( $count >= 5 ) {
		$go( 'limit' );
	}
	set_transient( $key, $count + 1, HOUR_IN_SECONDS );

	$saved = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'fl_message',
				'post_status'  => 'private',
				'post_title'   => "$name ($email)",
				'post_content' => $message,
			)
		)
	);
	if ( ! $saved ) {
		$go( 'error' );
	}
	wp_mail( get_option( 'admin_email' ), 'New message from The Fiscal Lens website', "From: $name <$email>\n\n$message", array( "Reply-To: $email" ) );
	$go( 'yes' );
}
add_action( 'admin_post_nopriv_fl_contact', 'fl_handle_contact' );
add_action( 'admin_post_fl_contact', 'fl_handle_contact' );
