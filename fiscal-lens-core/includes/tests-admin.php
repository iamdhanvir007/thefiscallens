<?php
/** Admin page: how students are doing in tests, and which questions need a check. */
defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'fiscal-lens', 'Test results', 'Test results', 'manage_options', 'fl-results', 'fl_results_page', 3 );
	},
	23
);

/** Your own trial runs are left out of the numbers. */
function fl_not_staff_sql() {
	$ids = array_map( 'intval', get_users( array( 'capability' => 'edit_posts', 'fields' => 'ID' ) ) );
	return $ids ? ' AND user_id NOT IN (' . implode( ',', $ids ) . ')' : '';
}

function fl_results_page() {
	global $wpdb;
	fl_close_expired( 0, 500 );
	$table = fl_attempts_table();
	$staff = fl_not_staff_sql();
	$one   = isset( $_GET['paper'] ) ? absint( $_GET['paper'] ) : 0; // phpcs:ignore
	echo '<div class="wrap fl-wrap"><h1>Test results</h1>';
	if ( $one ) {
		fl_results_one( $one, $table, $staff );
		echo '</div>';
		return;
	}
	$rows = $wpdb->get_results( "SELECT source_id, SUBSTRING_INDEX(GROUP_CONCAT(title ORDER BY id DESC SEPARATOR '\n'), '\n', 1) AS title, COUNT(*) AS taken, COUNT(DISTINCT user_id) AS students, AVG(100 * score / NULLIF(max_score, 0)) AS average, AVG(finished - started) AS seconds, MAX(finished) AS last FROM $table WHERE finished > 0$staff GROUP BY source_id ORDER BY last DESC LIMIT 500" ); // phpcs:ignore
	echo '<p>Only submitted tests by students are counted. Your own trial tests are left out.</p>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">Test</th><th scope="col">Times taken</th><th scope="col">Students</th><th scope="col">Average score</th><th scope="col">Average time</th><th scope="col">Last taken</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td><a href="' . esc_url( admin_url( 'admin.php?page=fl-results&paper=' . (int) $r->source_id ) ) . '"><strong>' . esc_html( $r->title ) . '</strong></a></td><td>' . (int) $r->taken . '</td><td>' . (int) $r->students . '</td><td>' . esc_html( round( (float) $r->average ) ) . '%</td><td>' . esc_html( fl_duration( $r->seconds ) ) . '</td><td>' . esc_html( wp_date( 'j M Y', (int) $r->last ) ) . '</td></tr>';
	}
	if ( ! $rows ) {
		echo '<tr><td colspan="6">No student has taken a test yet.</td></tr>';
	}
	echo '</tbody></table></div>';
}

/** One test: each question, hardest first. Uses the latest 500 results. */
function fl_results_one( $id, $table, $staff ) {
	global $wpdb;
	echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=fl-results' ) ) . '">All tests</a></p>';
	$rows = array_map( 'fl_attempt_row', $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE source_id = %d AND finished > 0$staff ORDER BY id DESC LIMIT 500", $id ) ) ); // phpcs:ignore
	if ( ! $rows ) {
		echo '<p>No student has taken this test yet.</p>';
		return;
	}
	$stats = array();
	foreach ( $rows as $row ) {
		foreach ( $row->data['k'] as $q => $answer ) {
			$stats += array( $q => array( 'asked' => 0, 'right' => 0, 'a' => 0, 'b' => 0, 'c' => 0, 'd' => 0 ) );
			++$stats[ $q ]['asked'];
			if ( isset( $row->data['a'][ $q ] ) ) {
				$pick = $row->data['a'][ $q ];
				++$stats[ $q ][ $pick ];
				$stats[ $q ]['right'] += $pick === $answer ? 1 : 0;
			}
		}
	}
	uasort(
		$stats,
		function ( $a, $b ) {
			return $a['right'] / $a['asked'] <=> $b['right'] / $b['asked'];
		}
	);
	echo '<h2>' . esc_html( $rows[0]->title ) . '</h2><p>From the latest ' . count( $rows ) . ( 1 === count( $rows ) ? ' result' : ' results' ) . '. The hardest questions are first.</p>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">Question</th><th scope="col">Got it right</th><th scope="col">Chose A</th><th scope="col">B</th><th scope="col">C</th><th scope="col">D</th><th scope="col">Left empty</th></tr></thead><tbody>';
	foreach ( $stats as $q => $s ) {
		$data = fl_question_data( $q );
		$name = $data ? '<a href="' . esc_url( get_edit_post_link( $q ) ) . '">' . esc_html( fl_question_name( $data ) ) . '</a>' : 'Deleted question';
		$most = max( $s['a'], $s['b'], $s['c'], $s['d'] );
		if ( $data && $most >= 5 && $s[ $data['answer'] ] < $most ) {
			$name .= '<br><strong>Please check the answer.</strong> Most students chose another option.';
		}
		echo '<tr><td>' . $name . '</td><td>' . esc_html( round( 100 * $s['right'] / $s['asked'] ) ) . '%</td>'; // phpcs:ignore -- escaped above.
		foreach ( array( 'a', 'b', 'c', 'd' ) as $key ) {
			$right = $data && $key === $data['answer'];
			echo '<td>' . ( $right ? '<strong>' : '' ) . (int) $s[ $key ] . ( $right ? ' (correct)</strong>' : '' ) . '</td>';
		}
		echo '<td>' . (int) ( $s['asked'] - $s['a'] - $s['b'] - $s['c'] - $s['d'] ) . '</td></tr>';
	}
	echo '</tbody></table>';
}
