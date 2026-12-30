<?php
defined( 'ABSPATH' ) || exit;

/** Content types: key => [ singular, plural, web address, public?, features ]. */
function fl_types() {
	return array(
		'fl_course'       => array( 'Course', 'Courses', 'courses', true, array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes' ) ),
		'fl_lesson'       => array( 'Lesson', 'Lessons', 'lessons', true, array( 'title', 'editor', 'thumbnail' ) ),
		'fl_note'         => array( 'Note', 'Free Notes', 'notes', true, array( 'title', 'editor', 'excerpt' ) ),
		'fl_test'         => array( 'Mock Test', 'Mock Tests', 'tests', true, array( 'title', 'editor', 'excerpt', 'page-attributes' ) ),
		'fl_paper'        => array( 'Test Paper', 'Test Papers', '', false, array( 'title' ) ),
		'fl_question'     => array( 'Question', 'Question Bank', '', false, false ),
		'fl_product'      => array( 'Store Item', 'Store Items', 'store', true, array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes' ) ),
		'fl_announcement' => array( 'Announcement', 'Announcements', '', false, array( 'title' ) ),
		'fl_message'      => array( 'Message', 'Messages', '', false, array( 'title', 'editor' ) ),
	);
}

function fl_register_content() {
	foreach ( fl_types() as $type => list( $one, $many, $slug, $public, $supports ) ) {
		$args = array(
			'labels'              => array(
				'name'               => $many,
				'singular_name'      => $one,
				'menu_name'          => $many,
				'all_items'          => $many,
				'add_new'            => "Add $one",
				'add_new_item'       => "Add $one",
				'edit_item'          => "Edit $one",
				'new_item'           => "New $one",
				'view_item'          => "View $one",
				'search_items'       => "Search $many",
				'not_found'          => 'Nothing here yet.',
				'not_found_in_trash' => 'Trash is empty.',
			),
			'public'              => $public,
			'publicly_queryable'  => $public,
			'exclude_from_search' => ! $public,
			'show_ui'             => true,
			'show_in_menu'        => 'fiscal-lens',
			'show_in_rest'        => $public,
			'supports'            => $supports,
			// Lessons are reached through their course, so they have no list page.
			'has_archive'         => $public && 'fl_lesson' !== $type ? $slug : false,
			'rewrite'             => $public ? array( 'slug' => $slug, 'with_front' => false ) : false,
		);
		if ( ! $public ) {
			// Messages hold personal details: administrators only.
			$args['capabilities'] = array_fill_keys(
				array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'create_posts' ),
				'manage_options'
			);
			if ( 'fl_message' === $type ) {
				$args['capabilities']['create_posts'] = 'do_not_allow';
			}
			$args['map_meta_cap'] = false;
		}
		register_post_type( $type, $args );
	}

	foreach ( array( 'fl_exam' => array( 'Exam', 'Exams' ), 'fl_subject' => array( 'Subject', 'Subjects' ) ) as $tax => list( $one, $many ) ) {
		register_taxonomy(
			$tax,
			'fl_exam' === $tax ? array( 'fl_course', 'fl_note', 'fl_test', 'fl_product' ) : array( 'fl_course', 'fl_note', 'fl_test', 'fl_product', 'fl_question' ),
			array(
				'labels'            => array(
					'name'          => $many,
					'singular_name' => $one,
					'add_new_item'  => "Add $one",
					'edit_item'     => "Edit $one",
				),
				'hierarchical'      => true,
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
			)
		);
	}
}
add_action( 'init', 'fl_register_content' );

add_action(
	'init',
	function () {
		register_taxonomy(
			'fl_topic',
			'fl_question',
			array(
				'labels'            => array( 'name' => 'Topics', 'singular_name' => 'Topic', 'add_new_item' => 'Add Topic', 'edit_item' => 'Edit Topic' ),
				'hierarchical'      => true,
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => false,
				'show_admin_column' => true,
			)
		);
	}
);

/** Exam, subject and word filters on list pages: ?exam=…&subject=…&q=… */
function fl_filter_value( $key ) {
	$value = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? wp_unslash( $_GET[ $key ] ) : ''; // phpcs:ignore
	return 'q' === $key ? sanitize_text_field( $value ) : sanitize_title( $value );
}

add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( array( 'fl_course', 'fl_note', 'fl_test', 'fl_product' ) ) ) {
			return;
		}
		$tax = array();
		foreach ( array( 'exam' => 'fl_exam', 'subject' => 'fl_subject' ) as $key => $taxonomy ) {
			if ( fl_filter_value( $key ) ) {
				$tax[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => fl_filter_value( $key ) );
			}
		}
		if ( $tax ) {
			$query->set( 'tax_query', $tax );
		}
		if ( fl_filter_value( 'q' ) ) {
			$query->set( 's', fl_filter_value( 'q' ) );
		}
		if ( ! $query->is_post_type_archive( 'fl_note' ) ) {
			$query->set( 'orderby', array( 'menu_order' => 'ASC', 'date' => 'DESC' ) );
		}
		$query->set( 'posts_per_page', 12 );
	}
);

/** Published lessons of a course, by day number: [ 1 => WP_Post, … ]. */
function fl_course_lessons( $course_id ) {
	static $cache = array();
	if ( ! isset( $cache[ $course_id ] ) ) {
		$cache[ $course_id ] = array();
		$lessons             = get_posts(
			array(
				'post_type'     => 'fl_lesson',
				'numberposts'   => 300,
				'meta_key'      => 'fl_course', // phpcs:ignore
				'meta_value'    => (string) $course_id, // phpcs:ignore
				'no_found_rows' => true,
			)
		);
		foreach ( $lessons as $lesson ) {
			$number = (int) get_post_meta( $lesson->ID, 'fl_number', true );
			while ( isset( $cache[ $course_id ][ $number ] ) ) {
				++$number; // Two lessons share a number: keep both visible.
			}
			$cache[ $course_id ][ $number ] = $lesson;
		}
		ksort( $cache[ $course_id ] );
	}
	return $cache[ $course_id ];
}

/** Announcements that have not passed their last day. */
function fl_announcements( $limit = 4 ) {
	return get_posts(
		array(
			'post_type'   => 'fl_announcement',
			'numberposts' => $limit,
			'meta_query'  => array( // phpcs:ignore
				'relation' => 'OR',
				array( 'key' => 'fl_until', 'compare' => 'NOT EXISTS' ),
				array( 'key' => 'fl_until', 'value' => '' ),
				array( 'key' => 'fl_until', 'value' => current_time( 'Y-m-d' ), 'compare' => '>=', 'type' => 'DATE' ),
			),
		)
	);
}
