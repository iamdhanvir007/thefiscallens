<?php
/** The ordered questions inside a test paper or a lesson. */
defined( 'ABSPATH' ) || exit;

function fl_get_question_ids( $id ) {
	$ids = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $id, 'fl_qids', true ) ) ) ) ) );
	if ( ! $ids ) {
		return array();
	}
	// Leave out questions that were deleted or are still drafts.
	return array_map( 'intval', get_posts( array( 'post_type' => 'fl_question', 'post_status' => 'publish', 'post__in' => $ids, 'orderby' => 'post__in', 'numberposts' => -1, 'fields' => 'ids' ) ) );
}
function fl_set_question_ids( $id, $ids ) {
	$ids = array_unique( array_filter( array_map( 'absint', $ids ) ) );
	update_post_meta( $id, 'fl_qids', $ids ? ',' . implode( ',', $ids ) . ',' : '' );
}

/** Published papers of a mock test, by paper number. */
function fl_test_papers( $test_id ) {
	$papers = get_posts( array( 'post_type' => 'fl_paper', 'numberposts' => 200, 'meta_key' => 'fl_series', 'meta_value' => (string) $test_id ) ); // phpcs:ignore
	usort(
		$papers,
		function ( $a, $b ) {
			return ( (int) get_post_meta( $a->ID, 'fl_number', true ) <=> (int) get_post_meta( $b->ID, 'fl_number', true ) ) ?: ( $a->ID <=> $b->ID );
		}
	);
	return $papers;
}

add_action(
	'add_meta_boxes',
	function ( $type ) {
		if ( 'fl_paper' === $type || 'fl_lesson' === $type ) {
			add_meta_box( 'fl_qlist', 'fl_paper' === $type ? 'Questions in this paper' : 'Practice MCQs for this lesson', 'fl_question_list_box', $type, 'normal', 'default' );
		}
	}
);

function fl_question_list_row( $id ) {
	$q = fl_question_data( $id );
	return $q ? array( 'id' => (int) $id, 'text' => fl_question_name( $q ), 'type' => fl_question_types()[ $q['type'] ] ) : null;
}

function fl_question_list_box( $post ) {
	$ids  = fl_get_question_ids( $post->ID );
	$rows = array_values( array_filter( array_map( 'fl_question_list_row', $ids ) ) );
	echo '<div class="fl-list" data-list="' . esc_attr( wp_json_encode( $rows ) ) . '">';
	echo '<input type="hidden" name="fl_qids" value="' . esc_attr( implode( ',', $ids ) ) . '">';
	echo '<p><strong class="fl-count" aria-live="polite">' . count( $rows ) . ' questions</strong> ';
	if ( 'auto-draft' === $post->post_status ) {
		echo '<span class="description">Save this page first if you want to upload a CSV file into it.</span>';
	} else {
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=fl-upload&to=' . $post->ID ) ) . '">Upload MCQs from CSV</a>';
	}
	echo '</p><ol class="fl-rows"></ol>';
	echo '<div class="fl-picker"><h3>Add from the question bank</h3><div class="fl-search"><input type="search" class="fl-find" placeholder="Word in the question" aria-label="Word in the question">';
	foreach ( array( 'fl_subject' => 'All subjects', 'fl_topic' => 'All topics' ) as $tax => $all ) {
		wp_dropdown_categories( array( 'taxonomy' => $tax, 'show_option_all' => $all, 'hide_empty' => false, 'name' => '', 'id' => 'pick_' . $tax, 'class' => 'fl-' . $tax, 'orderby' => 'name' ) );
	}
	echo '<button type="button" class="button fl-go">Find questions</button></div><div class="fl-results" aria-live="polite"></div></div>';
	echo '<p class="description">Press Publish or Update to save changes to this list.</p></div>';
}

add_action(
	'wp_ajax_fl_find_questions',
	function () {
		check_ajax_referer( 'fl_find' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$args = array( 'post_type' => 'fl_question', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'ID', 'order' => 'ASC', 'tax_query' => array() ); // phpcs:ignore
		if ( ! empty( $_GET['s'] ) && is_string( $_GET['s'] ) ) {
			$args['s'] = esc_html( sanitize_text_field( wp_unslash( $_GET['s'] ) ) );
		}
		foreach ( array( 'fl_subject', 'fl_topic' ) as $tax ) {
			if ( ! empty( $_GET[ $tax ] ) ) {
				$args['tax_query'][] = array( 'taxonomy' => $tax, 'terms' => absint( $_GET[ $tax ] ) );
			}
		}
		if ( ! empty( $_GET['skip'] ) && is_string( $_GET['skip'] ) ) {
			$args['post__not_in'] = array_slice( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['skip'] ) ) ) ) ), 0, 500 ); // phpcs:ignore
		}
		$query = new WP_Query( $args );
		wp_send_json_success(
			array(
				'total' => (int) $query->found_posts,
				'rows'  => array_values( array_filter( array_map( 'fl_question_list_row', wp_list_pluck( $query->posts, 'ID' ) ) ) ),
			)
		);
	}
);

add_action(
	'save_post',
	function ( $id, $post ) {
		if ( ! in_array( $post->post_type, array( 'fl_paper', 'fl_lesson' ), true ) || ! isset( $_POST['fl_nonce'], $_POST['fl_qids'], $_POST['post_ID'] )
			|| (int) $_POST['post_ID'] !== $id || ! is_string( $_POST['fl_qids'] )
			|| ! wp_verify_nonce( sanitize_key( $_POST['fl_nonce'] ), 'fl_save' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		fl_set_question_ids( $id, explode( ',', sanitize_text_field( wp_unslash( $_POST['fl_qids'] ) ) ) );
	},
	11,
	2
);

/** A paper goes live only when students could really take it. */
add_action(
	'save_post', // Not save_post_fl_paper: that one runs before the details are saved.
	function ( $id, $post ) {
		static $busy = false;
		if ( $busy || 'fl_paper' !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
			return;
		}
		$need = array();
		if ( ! get_post_meta( $id, 'fl_series', true ) ) {
			$need[] = 'Choose the mock test it belongs to.';
		}
		if ( ! (int) get_post_meta( $id, 'fl_minutes', true ) ) {
			$need[] = 'Set the time in minutes.';
		}
		if ( ! fl_get_question_ids( $id ) ) {
			$need[] = 'Add at least one question.';
		}
		if ( $need ) {
			$busy = true;
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
			$busy = false;
			fl_flash( array_merge( array( 'Saved as a draft. Before this paper can be published:' ), $need ) );
		}
	},
	50,
	2
);
