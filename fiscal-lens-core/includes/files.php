<?php
/**
 * Store files. They are kept in a private folder and never have a public web address.
 * A download link works for 15 minutes.
 */
defined( 'ABSPATH' ) || exit;

define( 'FL_LINK_SECONDS', 15 * MINUTE_IN_SECONDS );

/** Set FL_PRIVATE_DIR in wp-config.php to use a folder outside the public website. */
function fl_private_dir() {
	if ( defined( 'FL_PRIVATE_DIR' ) && FL_PRIVATE_DIR ) {
		$dir = untrailingslashit( FL_PRIVATE_DIR );
	} else {
		$key = get_option( 'fl_private_key' );
		if ( ! $key ) {
			$key = bin2hex( random_bytes( 12 ) );
			add_option( 'fl_private_key', $key, '', false );
			$key = get_option( 'fl_private_key' );
		}
		$dir = wp_upload_dir( null, false )['basedir'] . '/fl-private-' . $key;
	}
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( is_dir( $dir ) && ! file_exists( $dir . '/.htaccess' ) ) {
		file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore
		file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore
	}
	return $dir;
}

/** The file of a store item: [ path, name, size, type ] or null. */
function fl_product_file( $id ) {
	$file = get_post_meta( $id, '_fl_private', true );
	if ( ! is_array( $file ) || empty( $file['file'] ) ) {
		return null;
	}
	$path = fl_private_dir() . '/' . basename( $file['file'] );
	return is_file( $path ) ? array( 'path' => $path, 'name' => $file['name'], 'size' => filesize( $path ), 'type' => $file['type'] ) : null;
}

function fl_file_types() {
	return array( 'pdf' => 'application/pdf', 'epub' => 'application/epub+zip', 'zip' => 'application/zip' );
}

/** Check and store an uploaded file. Returns an error message, or an empty string. */
function fl_store_file( $id, $upload ) {
	if ( UPLOAD_ERR_OK !== $upload['error'] ) {
		return in_array( $upload['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true )
			? 'The file is too big. Your hosting allows up to ' . size_format( wp_max_upload_size() ) . '.'
			: 'The file did not upload completely. Please try again.';
	}
	$ext   = strtolower( pathinfo( $upload['name'], PATHINFO_EXTENSION ) );
	$types = fl_file_types();
	$start = (string) file_get_contents( $upload['tmp_name'], false, null, 0, 1024 ); // phpcs:ignore
	if ( ! isset( $types[ $ext ] ) || ( 'pdf' === $ext ? false === strpos( $start, '%PDF-' ) : 0 !== strpos( $start, "PK\x03\x04" ) ) ) {
		return 'Only real PDF, EPUB and ZIP files can be used.';
	}
	$name = bin2hex( random_bytes( 16 ) ) . '.dat';
	$to   = fl_private_dir() . '/' . $name;
	if ( ! is_uploaded_file( $upload['tmp_name'] ) || ! move_uploaded_file( $upload['tmp_name'], $to ) ) {
		return 'The file could not be saved. Your hosting may be out of space.';
	}
	chmod( $to, 0640 ); // phpcs:ignore
	$old = fl_product_file( $id );
	update_post_meta( $id, '_fl_private', wp_slash( array( 'file' => $name, 'name' => sanitize_file_name( $upload['name'] ), 'type' => $types[ $ext ] ) ) );
	if ( $old ) {
		wp_delete_file( $old['path'] );
	}
	return '';
}

/* ---------- Upload box on store items ---------- */

add_action(
	'add_meta_boxes_fl_product',
	function () {
		add_meta_box( 'fl_private', 'File for students (private)', 'fl_private_box', 'fl_product', 'normal', 'high' );
	}
);
add_action(
	'post_edit_form_tag',
	function ( $post ) {
		echo 'fl_product' === $post->post_type ? ' enctype="multipart/form-data"' : '';
	}
);

function fl_private_box( $post ) {
	$file = fl_product_file( $post->ID );
	if ( $file ) {
		echo '<p><strong>' . esc_html( $file['name'] ) . '</strong>, ' . esc_html( size_format( $file['size'] ) ) . ' <a class="button" href="' . esc_url( fl_get_url( $post->ID ) ) . '">Download to check</a></p>';
		echo '<p><label><input type="checkbox" name="fl_file_remove" value="1"> Remove this file</label></p>';
	}
	echo '<p class="fl-field"><label for="fl_private_file">' . ( $file ? 'Replace with a new file' : 'Choose the file' ) . '</label><input type="file" id="fl_private_file" name="fl_private_file" accept=".pdf,.epub,.zip"></p>';
	echo '<p class="description">PDF, EPUB or ZIP, up to ' . esc_html( size_format( wp_max_upload_size() ) ) . ' on your hosting. Press Publish or Update to upload it. Do not add paid files to the Media Library, because files there are public.</p>';
}

add_action(
	'save_post_fl_product',
	function ( $id ) {
		if ( ! isset( $_POST['fl_nonce'], $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== $id || ! wp_verify_nonce( sanitize_key( $_POST['fl_nonce'] ), 'fl_save' ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$upload = isset( $_FILES['fl_private_file'] ) && is_array( $_FILES['fl_private_file'] ) && is_string( $_FILES['fl_private_file']['name'] ) ? $_FILES['fl_private_file'] : null; // phpcs:ignore
		if ( $upload && UPLOAD_ERR_NO_FILE !== $upload['error'] ) {
			$problem = fl_store_file( $id, $upload );
			if ( $problem ) {
				$GLOBALS['fl_file_problem'] = $problem;
			}
		} elseif ( ! empty( $_POST['fl_file_remove'] ) ) {
			$old = fl_product_file( $id );
			if ( $old ) {
				wp_delete_file( $old['path'] );
			}
			delete_post_meta( $id, '_fl_private' );
		}
	}
);

/** Sold items stay, so buyers can always download them. Move them to Draft or Trash instead. */
add_filter(
	'pre_delete_post',
	function ( $stop, $post ) {
		return 'fl_product' === $post->post_type && fl_product_sold( $post->ID ) ? false : $stop;
	},
	10,
	2
);
add_action(
	'before_delete_post',
	function ( $id, $post ) {
		$file = 'fl_product' === $post->post_type ? fl_product_file( $id ) : null;
		if ( $file ) {
			wp_delete_file( $file['path'] );
		}
	},
	10,
	2
);

/* ---------- Downloads ---------- */

/** The button's address. It checks the student, then makes a link that expires. */
function fl_get_url( $id ) {
	return add_query_arg( 'fl_get', (int) $id, home_url( '/' ) );
}
function fl_file_sign( $id, $user, $until ) {
	return hash_hmac( 'sha256', "fl-file|$id|$user|$until", wp_salt( 'auth' ) );
}

/** May this person have the file now? User 0 is a visitor who is not logged in. */
function fl_may_download( $id, $user ) {
	if ( 'free' === fl_product_state( $id )['state'] ) {
		return true;
	}
	return $user && ( fl_owns( $user, $id ) || user_can( $user, 'manage_options' ) );
}

add_action(
	'wp_loaded',
	function () {
		$get = function ( $key ) {
			return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? wp_unslash( $_GET[ $key ] ) : ''; // phpcs:ignore
		};
		if ( '' === $get( 'fl_get' ) && '' === $get( 'fl_file' ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		$go = function ( $url ) {
			wp_safe_redirect( $url );
			exit;
		};
		$mine = add_query_arg( 'show', 'purchases', home_url( '/dashboard/' ) );
		if ( '' !== $get( 'fl_get' ) ) {
			$id   = absint( $get( 'fl_get' ) );
			$user = get_current_user_id();
			if ( 'fl_product' !== get_post_type( $id ) || ! fl_product_file( $id ) ) {
				$go( home_url( '/store/' ) );
			}
			if ( ! fl_may_download( $id, $user ) ) {
				$go( $user ? get_permalink( $id ) : fl_login_url( '', $mine ) );
			}
			$until = time() + FL_LINK_SECONDS;
			$go( add_query_arg( array( 'fl_file' => $id, 'u' => $user, 'until' => $until, 'sign' => fl_file_sign( $id, $user, $until ) ), home_url( '/' ) ) );
		}
		$id    = absint( $get( 'fl_file' ) );
		$user  = absint( $get( 'u' ) );
		$until = absint( $get( 'until' ) );
		$file  = fl_product_file( $id );
		if ( ! $file || ! hash_equals( fl_file_sign( $id, $user, $until ), $get( 'sign' ) ) || $until < time() || ! fl_may_download( $id, $user ) ) {
			$go( $user ? add_query_arg( 'link', 'old', $mine ) : home_url( '/store/' ) );
		}
		fl_send_file( $file );
	}
);

/** Send the file in small parts. Supports continuing a broken download. */
function fl_send_file( $file ) {
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 0 ); // phpcs:ignore
	}
	@ini_set( 'zlib.output_compression', '0' ); // phpcs:ignore
	$size  = $file['size'];
	$from  = 0;
	$to    = $size - 1;
	$range = isset( $_SERVER['HTTP_RANGE'] ) ? (string) $_SERVER['HTTP_RANGE'] : ''; // phpcs:ignore
	if ( preg_match( '/^bytes=(\d*)-(\d*)$/', $range, $m ) && '' !== $m[1] . $m[2] ) {
		$from = '' === $m[1] ? max( 0, $size - (int) $m[2] ) : (int) $m[1];
		$to   = '' === $m[1] || '' === $m[2] ? $size - 1 : min( $size - 1, (int) $m[2] );
		if ( $from > $to ) {
			status_header( 416 );
			header( "Content-Range: bytes */$size" );
			exit;
		}
		status_header( 206 );
		header( "Content-Range: bytes $from-$to/$size" );
	}
	header( 'Content-Type: ' . $file['type'] );
	header( 'Content-Length: ' . ( $to - $from + 1 ) );
	header( 'Accept-Ranges: bytes' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex' );
	header( 'Referrer-Policy: no-referrer' );
	header( 'Content-Disposition: attachment; filename="' . preg_replace( '/[^A-Za-z0-9._-]/', '-', $file['name'] ) . '"; filename*=UTF-8\'\'' . rawurlencode( $file['name'] ) );
	if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
		exit;
	}
	$in = fopen( $file['path'], 'rb' ); // phpcs:ignore
	fseek( $in, $from );
	$left = $to - $from + 1;
	while ( $left > 0 && ! feof( $in ) && ! connection_aborted() ) {
		$part  = fread( $in, min( 262144, $left ) ); // phpcs:ignore
		$left -= strlen( $part );
		echo $part; // phpcs:ignore
		flush();
	}
	fclose( $in ); // phpcs:ignore
	exit;
}

/** Can the private folder be opened from the internet? Returns true, false, or null when unknown. */
function fl_private_is_open() {
	$dir  = fl_private_dir();
	$up   = wp_upload_dir( null, false );
	if ( 0 !== strpos( $dir, $up['basedir'] ) ) {
		return false;
	}
	$word = bin2hex( random_bytes( 12 ) );
	if ( ! file_put_contents( "$dir/check.txt", $word ) ) { // phpcs:ignore
		return null;
	}
	$reply = wp_remote_get( $up['baseurl'] . substr( $dir, strlen( $up['basedir'] ) ) . '/check.txt', array( 'timeout' => 8 ) );
	wp_delete_file( "$dir/check.txt" );
	if ( is_wp_error( $reply ) ) {
		return null;
	}
	if ( false !== strpos( wp_remote_retrieve_body( $reply ), $word ) ) {
		return true;
	}
	return in_array( wp_remote_retrieve_response_code( $reply ), array( 401, 403, 404 ), true ) ? false : null;
}
