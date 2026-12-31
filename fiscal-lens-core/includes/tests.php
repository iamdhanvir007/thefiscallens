<?php
/**
 * Test engine: start, save, submit and score.
 * The server keeps the time and the score. Correct answers and explanations
 * are only printed for a test that is already submitted.
 */
defined( 'ABSPATH' ) || exit;

/** Seconds allowed after the time ends, so answers can still arrive on slow internet. */
define( 'FL_TEST_GRACE', 60 );

function fl_attempts_table() {
	global $wpdb;
	return $wpdb->prefix . 'fl_attempts';
}

/** Times are Unix seconds. ends = 0 means practice without a timer. */
function fl_attempts_sql() {
	global $wpdb;
	return 'CREATE TABLE ' . fl_attempts_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  source_id bigint(20) unsigned NOT NULL,
  title varchar(200) NOT NULL DEFAULT '',
  started int(10) unsigned NOT NULL,
  ends int(10) unsigned NOT NULL DEFAULT 0,
  finished int(10) unsigned NOT NULL DEFAULT 0,
  marks decimal(6,2) NOT NULL DEFAULT 1,
  negative decimal(6,2) NOT NULL DEFAULT 0,
  total smallint(5) unsigned NOT NULL DEFAULT 0,
  correct smallint(5) unsigned NOT NULL DEFAULT 0,
  wrong smallint(5) unsigned NOT NULL DEFAULT 0,
  score decimal(9,2) NOT NULL DEFAULT 0,
  max_score decimal(9,2) NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  PRIMARY KEY  (id),
  KEY user_source (user_id,source_id),
  KEY source (source_id),
  KEY open_tests (finished,ends)
) {$wpdb->get_charset_collate()};";
}

add_action(
	'deleted_user',
	function ( $id ) {
		$GLOBALS['wpdb']->delete( fl_attempts_table(), array( 'user_id' => $id ), array( '%d' ) );
	}
);

function fl_test_url( $attempt = 0 ) {
	return $attempt ? add_query_arg( 'attempt', (int) $attempt, home_url( '/my-test/' ) ) : home_url( '/my-test/' );
}

/** "12.5", "50", "-1.25" */
function fl_number( $n ) {
	return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
}

/** For reading: a real minus sign. */
function fl_points( $n ) {
	return str_replace( '-', '−', fl_number( $n ) );
}

/** "1 hour 5 minutes" */
function fl_duration( $seconds ) {
	$seconds = max( 0, (int) $seconds );
	if ( $seconds < 60 ) {
		return $seconds . ( 1 === $seconds ? ' second' : ' seconds' );
	}
	$minutes = (int) round( $seconds / 60 );
	$hours   = intdiv( $minutes, 60 );
	$minutes = $minutes % 60;
	return trim( ( $hours ? $hours . ( 1 === $hours ? ' hour ' : ' hours ' ) : '' ) . ( $minutes || ! $hours ? $minutes . ( 1 === $minutes ? ' minute' : ' minutes' ) : '' ) );
}

/** Settings of a paper or lesson that can be taken now, or null. */
function fl_test_source( $id ) {
	$type = get_post_type( $id );
	if ( 'publish' !== get_post_status( $id ) || ! in_array( $type, array( 'fl_paper', 'fl_lesson' ), true ) ) {
		return null;
	}
	$plain = function ( $post ) {
		return trim( str_replace( '[PLACEHOLDER]', '', html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) ) );
	};
	$ids   = fl_get_question_ids( $id );
	if ( ! $ids ) {
		return null;
	}
	if ( 'fl_lesson' === $type ) {
		return array( 'title' => 'Practice: ' . $plain( $id ), 'minutes' => 0, 'marks' => 1.0, 'negative' => 0.0, 'ids' => $ids );
	}
	$series  = (int) get_post_meta( $id, 'fl_series', true );
	$minutes = (int) get_post_meta( $id, 'fl_minutes', true );
	if ( ! $series || ! $minutes || 'publish' !== get_post_status( $series ) ) {
		return null;
	}
	$marks = (float) get_post_meta( $id, 'fl_marks', true );
	return array( 'title' => $plain( $series ) . ': ' . $plain( $id ), 'minutes' => $minutes, 'marks' => $marks > 0 ? $marks : 1.0, 'negative' => (float) get_post_meta( $id, 'fl_negative', true ), 'ids' => $ids );
}

/* ---------- Attempts ---------- */

function fl_attempt_row( $row ) {
	if ( ! $row ) {
		return null;
	}
	foreach ( array( 'id', 'user_id', 'source_id', 'started', 'ends', 'finished', 'total', 'correct', 'wrong' ) as $key ) {
		$row->$key = (int) $row->$key;
	}
	if ( isset( $row->data ) ) {
		$row->data = array_merge( array( 'q' => array(), 'a' => array(), 'm' => array(), 'k' => array(), 'n' => 0, 'tab' => '' ), (array) json_decode( $row->data, true ) );
	}
	return $row;
}

function fl_get_attempt( $id, $user_id, $lock = false ) {
	global $wpdb;
	return fl_attempt_row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . fl_attempts_table() . ' WHERE id = %d AND user_id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $id, $user_id ) ) ); // phpcs:ignore
}

/** Attempts of a student, newest first, without the answers. */
function fl_attempts( $user_id = 0, $limit = 200 ) {
	global $wpdb;
	static $cache = array();
	$user_id = $user_id ? $user_id : get_current_user_id();
	if ( ! $user_id ) {
		return array();
	}
	if ( ! isset( $cache[ $user_id ] ) ) {
		fl_close_expired( $user_id );
		$cache[ $user_id ] = array_map( 'fl_attempt_row', $wpdb->get_results( $wpdb->prepare( 'SELECT id, user_id, source_id, title, started, ends, finished, total, correct, wrong, score, max_score FROM ' . fl_attempts_table() . ' WHERE user_id = %d ORDER BY id DESC LIMIT 1000', $user_id ) ) ); // phpcs:ignore
	}
	return array_slice( $cache[ $user_id ], 0, $limit );
}

/** Score tests whose time ended while the student was away. */
function fl_close_expired( $user_id = 0, $limit = 200 ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . fl_attempts_table() . ' WHERE finished = 0 AND ends > 0 AND ends < %d' . ( $user_id ? ' AND user_id = ' . (int) $user_id : '' ) . ' LIMIT %d', time() - FL_TEST_GRACE, $limit ) ); // phpcs:ignore
	foreach ( $rows as $row ) {
		fl_finish_attempt( fl_attempt_row( $row ) );
	}
}

/** Mark the answers. Can happen only once for each attempt. */
function fl_finish_attempt( $row ) {
	global $wpdb;
	$data      = $row->data;
	$data['k'] = array();
	$correct   = 0;
	$wrong     = 0;
	foreach ( $data['q'] as $id ) {
		$q = fl_question_data( $id );
		if ( empty( $q['answer'] ) ) {
			continue; // Deleted by the teacher during the test: not counted.
		}
		$data['k'][ $id ] = $q['answer'];
		if ( isset( $data['a'][ $id ] ) ) {
			$data['a'][ $id ] === $q['answer'] ? ++$correct : ++$wrong;
		}
	}
	unset( $data['tab'], $data['n'] );
	$total = count( $data['k'] );
	$wpdb->update(
		fl_attempts_table(),
		array(
			'finished'  => $row->ends ? min( time(), $row->ends ) : time(),
			'total'     => $total,
			'correct'   => $correct,
			'wrong'     => $wrong,
			'score'     => fl_number( $correct * $row->marks - $wrong * $row->negative ),
			'max_score' => fl_number( $total * $row->marks ),
			'data'      => wp_json_encode( $data ),
		),
		array( 'id' => $row->id, 'finished' => 0 )
	);
}

/** Start a test, or go back to the one that is running. Returns the attempt ID, or an error. */
function fl_start_attempt( $source_id, $user_id ) {
	global $wpdb;
	fl_close_expired( $user_id );
	$table   = fl_attempts_table();
	$running = $wpdb->prepare( "SELECT MIN(id) FROM $table WHERE user_id = %d AND source_id = %d AND finished = 0", $user_id, $source_id ); // phpcs:ignore
	$open    = (int) $wpdb->get_var( $running ); // phpcs:ignore
	if ( $open ) {
		return $open;
	}
	$source = fl_test_source( $source_id );
	if ( ! $source ) {
		return new WP_Error( 'fl_closed', 'This test is not open now.' );
	}
	if ( fl_limit_hit( 'test', (string) $user_id, 40, HOUR_IN_SECONDS ) ) {
		return new WP_Error( 'fl_wait', 'You have started many tests in the last hour. Please take a break and try again later.' );
	}
	$now = time();
	$ok  = $wpdb->insert(
		$table,
		array(
			'user_id'   => $user_id,
			'source_id' => $source_id,
			'title'     => mb_substr( $source['title'], 0, 200 ),
			'started'   => $now,
			'ends'      => $source['minutes'] ? $now + 60 * $source['minutes'] : 0,
			'marks'     => $source['marks'],
			'negative'  => $source['negative'],
			'total'     => count( $source['ids'] ),
			'data'      => wp_json_encode( array( 'q' => $source['ids'] ) ),
		)
	);
	if ( ! $ok ) {
		return new WP_Error( 'fl_db', 'The test could not be started. Please try again.' );
	}
	$mine  = (int) $wpdb->insert_id;
	$first = (int) $wpdb->get_var( $running ); // phpcs:ignore
	if ( $first && $first < $mine ) { // Two quick taps: keep only the first.
		$wpdb->delete( $table, array( 'id' => $mine ) );
		return $first;
	}
	return $mine;
}

/**
 * Save answers, and submit if asked.
 * $n grows with every change and $tab names the open page, so an old page can never replace newer answers.
 * Returns saved, stale (open somewhere else), finished, or missing.
 */
function fl_save_attempt( $id, $user_id, $answers, $marked, $n, $tab, $submit ) {
	global $wpdb;
	$wpdb->query( 'START TRANSACTION' );
	$row = fl_get_attempt( $id, $user_id, true );
	if ( ! $row || $row->finished ) {
		$wpdb->query( 'COMMIT' );
		return $row ? 'finished' : 'missing';
	}
	if ( $row->ends && time() > $row->ends + FL_TEST_GRACE ) {
		fl_finish_attempt( $row );
		$wpdb->query( 'COMMIT' );
		return 'finished';
	}
	$new_a = array();
	$new_m = array();
	foreach ( $row->data['q'] as $q ) {
		if ( isset( $answers[ $q ] ) && in_array( $answers[ $q ], array( 'a', 'b', 'c', 'd' ), true ) ) {
			$new_a[ $q ] = $answers[ $q ];
		}
		if ( in_array( $q, $marked, true ) ) {
			$new_m[] = $q;
		}
	}
	$older = $n <= (int) $row->data['n'];
	// The same answers can arrive twice, for example when the page is reloaded during a save.
	if ( $older && $tab !== $row->data['tab'] && ( $new_a !== $row->data['a'] || $new_m !== $row->data['m'] ) ) {
		$wpdb->query( 'COMMIT' );
		return 'stale';
	}
	if ( ! $older ) {
		$row->data['a']   = $new_a;
		$row->data['m']   = $new_m;
		$row->data['n']   = $n;
		$row->data['tab'] = $tab;
	}
	$done = true;
	if ( $submit ) {
		fl_finish_attempt( $row );
	} elseif ( ! $older ) {
		$done = false !== $wpdb->update( fl_attempts_table(), array( 'data' => wp_json_encode( $row->data ) ), array( 'id' => $id, 'finished' => 0 ) );
	}
	$wpdb->query( 'COMMIT' );
	return $done ? ( $submit ? 'finished' : 'saved' ) : 'failed';
}

add_action(
	'wp_ajax_fl_test_save',
	function () {
		check_ajax_referer( 'fl_test' );
		$id      = absint( fl_posted( 'attempt' ) );
		$answers = json_decode( fl_posted( 'answers' ), true );
		$marked  = json_decode( fl_posted( 'marked' ), true );
		$n       = absint( fl_posted( 'n' ) );
		if ( ! is_array( $answers ) || ! is_array( $marked ) ) {
			wp_send_json_error( null, 400 );
		}
		$state = fl_save_attempt( $id, get_current_user_id(), $answers, array_map( 'intval', array_filter( $marked, 'is_numeric' ) ), $n, substr( sanitize_key( fl_posted( 'tab' ) ), 0, 20 ), '1' === fl_posted( 'submit' ) );
		if ( 'missing' === $state || 'failed' === $state ) {
			wp_send_json_error( null, 'missing' === $state ? 404 : 500 );
		}
		$row = fl_get_attempt( $id, get_current_user_id() );
		wp_send_json_success( array( 'state' => $state, 'left' => $row->ends ? max( 0, $row->ends - time() ) : null ) );
	}
);

/* ---------- The page /my-test/ ---------- */

/** The attempt being viewed. */
function fl_current_attempt() {
	return isset( $GLOBALS['fl_attempt'] ) ? $GLOBALS['fl_attempt'] : null;
}

add_action(
	'template_redirect',
	function () {
		if ( ! is_page( 'my-test' ) ) {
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
		$id = isset( $_GET['attempt'] ) ? absint( $_GET['attempt'] ) : 0; // phpcs:ignore
		if ( ! is_user_logged_in() ) {
			$go( fl_login_url( '', $id ? fl_test_url( $id ) : home_url( '/tests/' ) ) );
		}
		if ( fl_needs_agreement() ) {
			$go( home_url( '/dashboard/' ) );
		}
		$user  = get_current_user_id();
		$start = absint( fl_posted( 'fl_start' ) );
		if ( $start ) {
			$page = 'fl_lesson' === get_post_type( $start ) ? $start : (int) get_post_meta( $start, 'fl_series', true );
			$back = $page && 'publish' === get_post_status( $page ) ? get_permalink( $page ) : home_url( '/tests/' );
			if ( ! wp_verify_nonce( sanitize_key( fl_posted( 'fl_nonce' ) ), 'fl_start' ) ) {
				$go( add_query_arg( 'problem', 'old', $back ) );
			}
			$new = fl_start_attempt( $start, $user );
			$go( is_wp_error( $new ) ? add_query_arg( 'problem', substr( $new->get_error_code(), 3 ), $back ) : fl_test_url( $new ) );
		}
		fl_close_expired( $user );
		$row = $id ? fl_get_attempt( $id, $user ) : null;
		if ( ! $row ) {
			$go( add_query_arg( 'show', 'tests', home_url( '/dashboard/' ) ) );
		}
		// Submitted without JavaScript.
		if ( 'submit' === fl_posted( 'fl_form' ) && ! $row->finished && wp_verify_nonce( sanitize_key( fl_posted( 'fl_nonce' ) ), 'fl_test' ) ) {
			$answers = isset( $_POST['q'] ) && is_array( $_POST['q'] ) ? array_map( 'sanitize_key', array_filter( wp_unslash( $_POST['q'] ), 'is_string' ) ) : array(); // phpcs:ignore
			fl_save_attempt( $id, $user, $answers, array(), $row->data['n'] + 1, 'form', true );
			$go( fl_test_url( $id ) );
		}
		$GLOBALS['fl_attempt'] = $row;
		if ( ! $row->finished ) {
			add_filter( 'show_admin_bar', '__return_false', 99 );
		}
	},
	5
);

/** Messages when a test could not start. */
function fl_start_problem() {
	$text = array(
		'old'    => 'This page was open for too long. Please press Start again.',
		'closed' => 'This test is not open now.',
		'wait'   => 'You have started many tests in the last hour. Please take a break and try again later.',
		'db'     => 'The test could not be started. Please try again.',
	);
	$key  = isset( $_GET['problem'] ) ? sanitize_key( $_GET['problem'] ) : ''; // phpcs:ignore
	return isset( $text[ $key ] ) ? $text[ $key ] : '';
}

/* ---------- Results by topic ---------- */

/** Topic (or subject) name of each question. */
function fl_question_topics( $ids ) {
	$out = array();
	if ( ! $ids ) {
		return $out;
	}
	foreach ( array( 'fl_subject', 'fl_topic' ) as $tax ) { // A topic replaces the subject.
		$terms = wp_get_object_terms( $ids, $tax, array( 'fields' => 'all_with_object_id' ) );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$out[ (int) $term->object_id ] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
		}
	}
	return $out;
}

/** From results (question id => right?) to topics: name => [ right, asked ], weakest first. */
function fl_topic_scores( $results ) {
	$topics = array();
	foreach ( fl_question_topics( array_keys( $results ) ) as $id => $name ) {
		$topics += array( $name => array( 0, 0 ) );
		$topics[ $name ][0] += $results[ $id ] ? 1 : 0;
		++$topics[ $name ][1];
	}
	uasort(
		$topics,
		function ( $a, $b ) {
			return ( $a[0] / $a[1] <=> $b[0] / $b[1] ) ?: ( $b[1] <=> $a[1] );
		}
	);
	return $topics;
}

function fl_attempt_results( $row ) {
	$out = array();
	foreach ( $row->data['k'] as $id => $answer ) {
		$out[ (int) $id ] = isset( $row->data['a'][ $id ] ) && $row->data['a'][ $id ] === $answer;
	}
	return $out;
}

/** Topics to practise: latest answer to each question in the last 30 tests, under 60% right, at least 3 questions. */
function fl_weak_topics( $user_id = 0 ) {
	global $wpdb;
	$results = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . fl_attempts_table() . ' WHERE user_id = %d AND finished > 0 ORDER BY id DESC LIMIT 30', $user_id ? $user_id : get_current_user_id() ) ) as $row ) { // phpcs:ignore
		$results += fl_attempt_results( fl_attempt_row( $row ) );
	}
	return array_slice(
		array_filter(
			fl_topic_scores( $results ),
			function ( $t ) {
				return $t[1] >= 3 && $t[0] / $t[1] < 0.6;
			}
		),
		0,
		6,
		true
	);
}
