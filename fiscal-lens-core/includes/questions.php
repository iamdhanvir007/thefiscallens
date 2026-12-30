<?php
/**
 * Question bank. The question, options and answer live in one hidden setting
 * (_fl_q) as plain text. They are never public and always escaped when shown,
 * so questions about HTML such as "What does <br> do?" are kept exactly.
 */
defined( 'ABSPATH' ) || exit;

function fl_question_types() {
	return array( 'mcq' => 'Simple MCQ', 'statement' => 'Statement-based', 'assertion' => 'Assertion-Reason' );
}

/** Standard options, used when an Assertion-Reason question has none. */
function fl_assertion_options() {
	return array(
		'a' => 'Both A and R are true, and R is the correct explanation of A',
		'b' => 'Both A and R are true, but R is not the correct explanation of A',
		'c' => 'A is true, but R is false',
		'd' => 'A is false, but R is true',
	);
}

/** Tidy text without removing symbols such as < and >. */
function fl_clean_text( $text ) {
	$text = wp_check_invalid_utf8( (string) $text, true );
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	$text = preg_replace( '/[^\P{C}\n\t]+/u', '', $text );
	return trim( preg_replace( '/[ \t\x{00A0}]+/u', ' ', (string) $text ) );
}

/**
 * Check one question. Used by both the form and the CSV upload.
 * Returns [ clean question, errors, warnings ].
 */
function fl_check_question( $raw ) {
	$q      = array();
	$errors = array();
	$warn   = array();
	foreach ( array( 'question', 'statements', 'assertion', 'reason', 'a', 'b', 'c', 'd', 'explanation' ) as $key ) {
		$q[ $key ] = fl_clean_text( isset( $raw[ $key ] ) ? $raw[ $key ] : '' );
	}

	$type = strtolower( fl_clean_text( isset( $raw['type'] ) ? $raw['type'] : '' ) );
	if ( '' === $type ) {
		$type = '' !== $q['assertion'] || '' !== $q['reason'] ? 'assertion' : ( '' !== $q['statements'] ? 'statement' : 'mcq' );
	} elseif ( preg_match( '/assert/', $type ) ) {
		$type = 'assertion';
	} elseif ( preg_match( '/statement/', $type ) ) {
		$type = 'statement';
	} elseif ( preg_match( '/mcq|simple/', $type ) ) {
		$type = 'mcq';
	} else {
		$errors[] = "The type \"$type\" is not known. Use mcq, statement or assertion.";
		$type     = 'mcq';
	}
	$q['type'] = $type;

	if ( 'assertion' === $type ) {
		if ( '' === $q['assertion'] || '' === $q['reason'] ) {
			$errors[] = 'The assertion or the reason is missing.';
		}
		if ( '' === $q['a'] . $q['b'] . $q['c'] . $q['d'] ) {
			$q      = array_merge( $q, fl_assertion_options() );
			$warn[] = 'Options were empty, so the four standard ones are used. Check that the answer letter matches.';
		}
		$q['statements'] = '';
	} else {
		if ( '' !== $q['assertion'] || '' !== $q['reason'] ) {
			$errors[] = 'Assertion and reason are filled in, but the type is not assertion.';
		}
		if ( '' === $q['question'] ) {
			$errors[] = 'The question is empty.';
		}
		$q['assertion'] = '';
		$q['reason']    = '';
	}
	// Statements: one per line, or separated with |
	$list            = array_values( array_filter( array_map( 'trim', preg_split( '/[|\n]/', $q['statements'] ) ), 'strlen' ) );
	$q['statements'] = $list;
	if ( 'statement' === $type && count( $list ) < 2 ) {
		$errors[] = 'Write at least two statements, with | between them.';
	} elseif ( 'mcq' === $type && $list ) {
		$errors[] = 'Statements are filled in, but the type is mcq.';
	}

	$missing = array();
	$seen    = array();
	foreach ( array( 'a', 'b', 'c', 'd' ) as $key ) {
		if ( '' === $q[ $key ] ) {
			$missing[] = strtoupper( $key );
			continue;
		}
		$same = array_search( $q[ $key ], $seen, true );
		if ( false !== $same ) {
			$errors[] = 'Options ' . strtoupper( $same ) . ' and ' . strtoupper( $key ) . ' are the same.';
		}
		$seen[ $key ] = $q[ $key ];
	}
	if ( $missing ) {
		$errors[] = 'Option ' . implode( ', ', $missing ) . ' is empty.';
	}

	$answer = fl_clean_text( isset( $raw['answer'] ) ? $raw['answer'] : '' );
	if ( preg_match( '/^(?:option\s*)?[\(\[]?\s*([a-d])\s*[\)\].]?$/i', $answer, $m ) ) {
		$q['answer'] = strtolower( $m[1] );
	} else {
		$q['answer'] = '';
		$errors[]    = '' === $answer ? 'The answer is empty.' : 'The answer must be A, B, C or D. It is "' . mb_substr( $answer, 0, 40 ) . '".';
	}

	foreach ( array( 'question' => 3000, 'assertion' => 1500, 'reason' => 1500, 'a' => 600, 'b' => 600, 'c' => 600, 'd' => 600, 'explanation' => 5000 ) as $key => $max ) {
		if ( mb_strlen( $q[ $key ] ) > $max ) {
			$errors[] = ( 1 === strlen( $key ) ? 'Option ' . strtoupper( $key ) : 'The ' . $key ) . " is too long (more than $max letters).";
		}
	}
	if ( '' === $q['explanation'] ) {
		$warn[] = 'There is no explanation.';
	}
	return array( $q, $errors, $warn );
}

/** Fingerprint of the question and options, used to find repeats. */
function fl_question_hash( $q ) {
	$parts = array( $q['question'], implode( '|', $q['statements'] ), $q['assertion'], $q['reason'], $q['a'], $q['b'], $q['c'], $q['d'] );
	// Capital letters are kept: "MB" and "Mb" are different answers.
	return md5( preg_replace( '/\s+/u', ' ', implode( "\x1f", $parts ) ) );
}

function fl_question_data( $id ) {
	$q = get_post_meta( $id, '_fl_q', true );
	return is_array( $q ) ? $q : array();
}

/** Short one-line name for lists. */
function fl_question_name( $q ) {
	$text = 'assertion' === $q['type'] ? 'Assertion: ' . $q['assertion'] : $q['question'];
	$text = preg_replace( '/\s+/u', ' ', $text );
	return mb_strlen( $text ) > 110 ? mb_substr( $text, 0, 107 ) . '…' : $text;
}

/** The post fields for a question. Text is escaped because WordPress prints titles as they are. */
function fl_question_post( $q ) {
	$name = fl_question_name( $q );
	return array(
		'post_title'   => esc_html( '' === $name ? 'Question without text' : $name ),
		'post_content' => esc_html( implode( "\n", array_merge( array( $q['question'], $q['assertion'], $q['reason'] ), $q['statements'], array( $q['a'], $q['b'], $q['c'], $q['d'] ) ) ) ),
	);
}

function fl_store_question_data( $id, $q ) {
	update_post_meta( $id, '_fl_q', wp_slash( $q ) );
	update_post_meta( $id, '_fl_type', $q['type'] );
	update_post_meta( $id, '_fl_hash', fl_question_hash( $q ) );
}

/** Existing questions for these fingerprints: hash => id. */
function fl_find_hashes( $hashes ) {
	global $wpdb;
	$found = array();
	foreach ( array_chunk( array_unique( $hashes ), 200 ) as $chunk ) {
		$marks = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value AS h, MIN(p.ID) AS id FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id AND p.post_type = 'fl_question' AND p.post_status = 'publish' WHERE m.meta_key = '_fl_hash' AND m.meta_value IN ($marks) GROUP BY m.meta_value", $chunk ) ); // phpcs:ignore
		foreach ( $rows as $row ) {
			$found[ $row->h ] = (int) $row->id;
		}
	}
	return $found;
}

/** Show a question in the admin area, with the correct option marked. */
function fl_question_html( $q ) {
	$out = '';
	foreach ( array( 'question' => '', 'assertion' => '<b>Assertion (A):</b> ', 'reason' => '<b>Reason (R):</b> ' ) as $key => $label ) {
		if ( '' !== $q[ $key ] ) {
			$out .= '<p>' . $label . nl2br( esc_html( $q[ $key ] ) ) . '</p>';
		}
		if ( 'question' === $key && $q['statements'] ) {
			$out .= '<ol>';
			foreach ( $q['statements'] as $s ) {
				$out .= '<li>' . esc_html( $s ) . '</li>';
			}
			$out .= '</ol>';
		}
	}
	$out .= '<ul class="fl-options">';
	foreach ( array( 'a', 'b', 'c', 'd' ) as $key ) {
		$right = $key === $q['answer'];
		$out  .= '<li' . ( $right ? ' class="fl-right"' : '' ) . '>' . strtoupper( $key ) . '. ' . esc_html( $q[ $key ] ) . ( $right ? ' <span>Correct</span>' : '' ) . '</li>';
	}
	$out .= '</ul>';
	return $out . ( '' !== $q['explanation'] ? '<p class="fl-why"><b>Explanation:</b> ' . nl2br( esc_html( $q['explanation'] ) ) . '</p>' : '' );
}

/* ---------- Add / edit form ---------- */

add_action(
	'add_meta_boxes_fl_question',
	function () {
		add_meta_box( 'fl_question', 'Question', 'fl_question_box', 'fl_question', 'normal', 'high' );
	}
);

function fl_question_box( $post ) {
	$q = array_merge( array( 'type' => 'mcq', 'question' => '', 'statements' => array(), 'assertion' => '', 'reason' => '', 'a' => '', 'b' => '', 'c' => '', 'd' => '', 'answer' => '', 'explanation' => '' ), fl_question_data( $post->ID ) );
	wp_nonce_field( 'fl_question', 'fl_question_nonce' );
	$area = function ( $key, $label, $value, $for = '', $rows = 3 ) {
		printf( '<p class="fl-field"%s><label for="flq_%s">%s</label><textarea id="flq_%s" name="flq[%s]" rows="%d">%s</textarea></p>', $for ? ' data-types="' . esc_attr( $for ) . '"' : '', esc_attr( $key ), esc_html( $label ), esc_attr( $key ), esc_attr( $key ), (int) $rows, esc_textarea( $value ) );
	};
	echo '<p class="fl-field"><label for="flq_type">Type</label><select id="flq_type" name="flq[type]">';
	foreach ( fl_question_types() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $q['type'], $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></p>';
	$area( 'question', 'Question', $q['question'] );
	$area( 'statements', 'Statements, one on each line', implode( "\n", $q['statements'] ), 'statement', 4 );
	$area( 'assertion', 'Assertion (A)', $q['assertion'], 'assertion', 2 );
	$area( 'reason', 'Reason (R)', $q['reason'], 'assertion', 2 );
	echo '<fieldset class="fl-field"><legend>Options. Select the correct one.</legend><p class="description" data-types="assertion">Leave all four empty to use the standard Assertion-Reason options.</p>';
	foreach ( array( 'a', 'b', 'c', 'd' ) as $key ) {
		$up = strtoupper( $key );
		printf( '<div class="fl-option"><label><input type="radio" name="flq[answer]" value="%1$s"%2$s> %3$s<span class="screen-reader-text"> is correct</span></label><input type="text" name="flq[%1$s]" value="%4$s" aria-label="Option %3$s"></div>', esc_attr( $key ), checked( $q['answer'], $key, false ), esc_html( $up ), esc_attr( $q[ $key ] ) );
	}
	echo '</fieldset>';
	$area( 'explanation', 'Explanation, shown after the test', $q['explanation'] );
}

/** Keep messages for the next screen. */
function fl_flash( $lines, $kind = 'error' ) {
	set_transient( 'fl_flash_' . get_current_user_id(), array( $kind, $lines ), 120 );
}
add_action(
	'admin_notices',
	function () {
		$flash = get_transient( 'fl_flash_' . get_current_user_id() );
		if ( ! $flash ) {
			return;
		}
		delete_transient( 'fl_flash_' . get_current_user_id() );
		echo '<div class="notice notice-' . esc_attr( $flash[0] ) . '"><p>' . implode( '<br>', array_map( 'esc_html', $flash[1] ) ) . '</p></div>';
	}
);

add_action(
	'save_post_fl_question',
	function ( $id, $post ) {
		static $busy = false;
		if ( $busy || ! isset( $_POST['fl_question_nonce'], $_POST['flq'] ) || ! is_array( $_POST['flq'] )
			|| ! isset( $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== $id
			|| ! wp_verify_nonce( sanitize_key( $_POST['fl_question_nonce'] ), 'fl_question' )
			|| ! current_user_can( 'manage_options' ) || 'trash' === $post->post_status ) {
			return;
		}
		$raw = array_filter( wp_unslash( $_POST['flq'] ), 'is_string' ); // phpcs:ignore -- cleaned in fl_check_question.
		// Hidden boxes may still hold text from another type: ignore them.
		$type = isset( $raw['type'] ) ? $raw['type'] : 'mcq';
		if ( 'assertion' !== $type ) {
			unset( $raw['assertion'], $raw['reason'] );
		}
		if ( 'statement' !== $type ) {
			unset( $raw['statements'] );
		}
		list( $q, $errors ) = fl_check_question( $raw );
		$same               = fl_find_hashes( array( fl_question_hash( $q ) ) );
		if ( ! $errors && $same && ! in_array( $id, $same, true ) ) {
			$errors[] = 'This question is already in the question bank.';
		}
		fl_store_question_data( $id, $q );
		$busy   = true;
		$update = array_merge( array( 'ID' => $id ), fl_question_post( $q ) );
		if ( $errors && 'publish' === $post->post_status ) {
			$update['post_status'] = 'draft';
		}
		wp_update_post( wp_slash( $update ) );
		$busy = false;
		if ( $errors ) {
			fl_flash( array_merge( array( 'Saved as a draft. Please fix this, then publish again:' ), $errors ) );
		}
	},
	10,
	2
);

add_action(
	'admin_enqueue_scripts',
	function () {
		$screen = get_current_screen();
		if ( $screen && ( 0 === strpos( (string) $screen->post_type, 'fl_' ) || false !== strpos( $screen->id, 'fiscal-lens' ) || false !== strpos( $screen->id, 'fl-upload' ) ) ) {
			wp_enqueue_style( 'fl-admin', plugins_url( 'assets/admin.css', __DIR__ ), array(), FL_CORE_VERSION );
			wp_enqueue_script( 'fl-admin', plugins_url( 'assets/admin.js', __DIR__ ), array(), FL_CORE_VERSION, true );
			wp_localize_script( 'fl-admin', 'flAdmin', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'fl_find' ) ) );
		}
	}
);
