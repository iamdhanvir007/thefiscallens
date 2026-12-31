<?php
/** Student role, and what each student has done or saved. */
defined( 'ABSPATH' ) || exit;

function fl_activity_table() {
	global $wpdb;
	return $wpdb->prefix . 'fl_activity';
}

/** Runs once after each update, because WordPress does not re-activate updated plugins. */
add_action(
	'init',
	function () {
		if ( get_option( 'fl_db_version' ) === FL_CORE_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = fl_activity_table();
		dbDelta(
			"CREATE TABLE $table (
  user_id bigint(20) unsigned NOT NULL,
  kind varchar(12) NOT NULL,
  item_id bigint(20) unsigned NOT NULL,
  at datetime NOT NULL,
  PRIMARY KEY  (user_id,kind,item_id),
  KEY item (item_id)
) {$wpdb->get_charset_collate()};"
		);
		dbDelta( fl_attempts_sql() );
		dbDelta( fl_orders_sql() );
		dbDelta( fl_chunks_sql() );
		dbDelta( fl_doubts_sql() );
		add_role( 'fl_student', 'Student', array( 'read' => true ) );
		if ( get_option( 'fl_setup_done' ) ) {
			fl_add( 'page', 'My dashboard', 'dashboard' );
			fl_add( 'page', 'My test', 'my-test' );
			fl_add( 'page', 'Ask a doubt', 'ask' );
			fl_update_privacy_text();
			fl_use_india_time();
		}
		$there = function ( $name ) use ( $wpdb ) {
			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name;
		};
		if ( $there( $table ) && $there( fl_attempts_table() ) && $there( fl_orders_table() ) && $there( fl_chunks_table() ) && $there( fl_doubts_table() ) ) {
			fl_index_all();
			update_option( 'fl_db_version', FL_CORE_VERSION );
		}
	},
	20
);

/** New WordPress sites use London time. Test times should be Indian time. */
function fl_use_india_time() {
	if ( ! get_option( 'timezone_string' ) && ! (float) get_option( 'gmt_offset' ) ) {
		update_option( 'timezone_string', 'Asia/Kolkata' );
	}
}

/** Bring the draft privacy page up to date. Sentences you have rewritten are left alone. */
function fl_update_privacy_text() {
	$page = get_page_by_path( 'privacy' );
	if ( ! $page ) {
		return;
	}
	$new = strtr(
		$page->post_content,
		array(
			'<strong>Student account (when it opens):</strong> your name, email address, lesson progress, bookmarks and test results.' => '<strong>Student account:</strong> your name, email address, the exam you choose, lesson progress, saved items, and your test answers and scores. If you use Google login, Google sends us your name and email address.',
			'lesson progress and saved items. If you use' => 'lesson progress, saved items, and your test answers and scores. If you use',
			'<strong>Purchases (when they open):</strong> your order details. Card and UPI details are handled by the payment company, not by us.' => '<strong>Purchases:</strong> what you bought, the price, the date and the payment ID. Payments are handled by Razorpay, PhonePe or PayU, whichever you choose. We send Razorpay or PayU your name and email address. For PayU we also ask for your mobile number, and we do not save it. We never see your card or UPI details. If you delete your account, we keep the payment record without your name.',
			'Lessons you mark as done are saved in your browser. This stays on your device and is not sent to us.' => 'If you are not logged in, lessons you mark as done are saved in your browser and are not sent to us. If you log in, a cookie keeps you logged in, and your progress is saved in your account.',
			'You can ask us to show, correct or delete your data through the Contact page.' => 'You can change your details or delete your account in your dashboard. You can also ask us to show, correct or delete your data through the Contact page.',
		)
	);
	// Added once, so it stays away if you delete it.
	$next = '<!-- wp:heading --><h2 class="wp-block-heading">Why we collect it';
	if ( ! get_option( 'fl_ai_privacy' ) && false !== strpos( $new, $next ) ) {
		$new = str_replace( $next, '<!-- wp:heading --><h2 class="wp-block-heading">AI doubt solver</h2><!-- /wp:heading -->' . "\n" . '<!-- wp:paragraph --><p>When you ask a doubt, we send your question and matching parts of our notes to Anthropic, the company that makes the Claude AI. We do not send your name, email address or account details. Anthropic may keep the question for a limited time under its own policy. Please do not write private details in a question. We keep your questions and answers for 90 days, and delete them if you delete your account.</p><!-- /wp:paragraph -->' . "\n" . $next, $new );
		update_option( 'fl_ai_privacy', 1, false );
	}
	if ( $new !== $page->post_content ) {
		wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $new ) ) );
	}
}

/** What can be saved, and for which content. */
function fl_activity_kinds() {
	return array( 'done' => array( 'fl_lesson' ), 'seen' => array( 'fl_lesson' ), 'saved' => array( 'fl_lesson', 'fl_note' ) );
}

/** Items of one kind for a student, newest first: item id => time (UTC). */
function fl_items( $kind, $user_id = 0 ) {
	global $wpdb, $fl_items_cache;
	$user_id = $user_id ? $user_id : get_current_user_id();
	if ( ! $user_id ) {
		return array();
	}
	if ( ! isset( $fl_items_cache[ $user_id ] ) ) {
		$fl_items_cache[ $user_id ] = array_fill_keys( array_keys( fl_activity_kinds() ), array() );
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT kind, item_id, at FROM ' . fl_activity_table() . ' WHERE user_id = %d ORDER BY at DESC, item_id DESC', $user_id ) ) as $row ) { // phpcs:ignore
			$fl_items_cache[ $user_id ][ $row->kind ][ (int) $row->item_id ] = $row->at;
		}
	}
	return $fl_items_cache[ $user_id ][ $kind ];
}

function fl_set_item( $user_id, $kind, $id, $on = true ) {
	global $wpdb, $fl_items_cache;
	$kinds = fl_activity_kinds();
	if ( ! $user_id || ! isset( $kinds[ $kind ] ) || ! in_array( get_post_type( $id ), $kinds[ $kind ], true ) || ( $on && 'publish' !== get_post_status( $id ) ) ) {
		return false;
	}
	unset( $fl_items_cache[ $user_id ] );
	if ( $on ) {
		return false !== $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . fl_activity_table() . ' (user_id, kind, item_id, at) VALUES (%d, %s, %d, %s) ON DUPLICATE KEY UPDATE at = VALUES(at)', $user_id, $kind, $id, current_time( 'mysql', true ) ) ); // phpcs:ignore
	}
	return false !== $wpdb->delete( fl_activity_table(), array( 'user_id' => $user_id, 'kind' => $kind, 'item_id' => $id ), array( '%d', '%s', '%d' ) );
}

add_action(
	'deleted_user',
	function ( $id ) {
		$GLOBALS['wpdb']->delete( fl_activity_table(), array( 'user_id' => $id ), array( '%d' ) );
	}
);
add_action(
	'deleted_post',
	function ( $id, $post ) {
		if ( in_array( $post->post_type, array( 'fl_lesson', 'fl_note' ), true ) ) {
			$GLOBALS['wpdb']->delete( fl_activity_table(), array( 'item_id' => $id ), array( '%d' ) );
		}
	},
	10,
	2
);

/** Opening a lesson puts its course in "My courses". */
add_action(
	'template_redirect',
	function () {
		if ( is_user_logged_in() && is_singular( 'fl_lesson' ) && ! is_preview() ) {
			fl_set_item( get_current_user_id(), 'seen', get_queried_object_id() );
		}
	}
);

/** The buttons "Mark as done" and "Save for later". */
add_action(
	'wp_ajax_fl_save',
	function () {
		check_ajax_referer( 'fl_save_item' );
		$kind = isset( $_POST['kind'] ) ? sanitize_key( $_POST['kind'] ) : '';
		$ids  = isset( $_POST['ids'] ) && is_string( $_POST['ids'] ) ? array_slice( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) ), 0, 500 ) : array();
		$on   = ! empty( $_POST['on'] );
		if ( ! in_array( $kind, array( 'done', 'saved' ), true ) || ! $ids ) {
			wp_send_json_error( null, 400 );
		}
		$ok = 0;
		foreach ( $ids as $id ) {
			$ok += fl_set_item( get_current_user_id(), $kind, $id, $on ) ? 1 : 0;
		}
		$ok ? wp_send_json_success( $ok ) : wp_send_json_error( null, 400 );
	}
);

/** Courses the student has opened, latest first, with progress. */
function fl_my_courses( $user_id = 0 ) {
	$done = fl_items( 'done', $user_id );
	$seen = fl_items( 'seen', $user_id );
	$all  = $seen + $done;
	foreach ( $done as $id => $at ) {
		$all[ $id ] = max( $all[ $id ], $at );
	}
	arsort( $all );
	if ( $all ) {
		_prime_post_caches( array_keys( $all ), false, true );
	}
	$courses = array();
	foreach ( array_keys( $all ) as $lesson ) {
		$course = (int) get_post_meta( $lesson, 'fl_course', true );
		if ( ! $course || isset( $courses[ $course ] ) || 'publish' !== get_post_status( $course ) ) {
			continue;
		}
		$lessons = fl_course_lessons( $course );
		if ( ! $lessons ) {
			continue;
		}
		$count = 0;
		$next  = null;
		foreach ( $lessons as $number => $post ) {
			if ( isset( $done[ $post->ID ] ) ) {
				++$count;
			} elseif ( ! $next ) {
				$next = array( $number, $post );
			}
		}
		// Prefer the lesson that was opened last, if it is not finished.
		foreach ( $lessons as $number => $post ) {
			if ( $post->ID === $lesson && ! isset( $done[ $post->ID ] ) ) {
				$next = array( $number, $post );
			}
		}
		$courses[ $course ] = array( 'done' => $count, 'total' => count( $lessons ), 'next' => $next );
	}
	return $courses;
}

/** Students use the website, not the WordPress admin area. */
function fl_is_staff( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	return $user && $user->exists() && user_can( $user, 'edit_posts' );
}
add_action(
	'admin_init',
	function () {
		global $pagenow;
		if ( is_user_logged_in() && ! fl_is_staff() && ! wp_doing_ajax() && 'admin-post.php' !== $pagenow ) {
			wp_safe_redirect( home_url( '/dashboard/' ) );
			exit;
		}
	}
);
add_filter(
	'show_admin_bar',
	function ( $show ) {
		return $show && fl_is_staff();
	}
);
add_filter(
	'wp_is_application_passwords_available_for_user',
	function ( $ok, $user ) {
		return $ok && fl_is_staff( $user );
	},
	10,
	2
);
