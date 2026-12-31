<?php
/** Useful columns and filters on the admin lists. */
defined( 'ABSPATH' ) || exit;

/** Which papers and lessons use each question: question id => [ post ids ]. */
function fl_question_uses() {
	static $uses = null;
	if ( null === $uses ) {
		global $wpdb;
		$uses = array();
		$rows = $wpdb->get_results( "SELECT m.post_id, m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id AND p.post_status NOT IN ('trash','auto-draft') AND p.post_type IN ('fl_paper','fl_lesson') WHERE m.meta_key = 'fl_qids' AND m.meta_value <> ''" ); // phpcs:ignore
		foreach ( $rows as $row ) {
			foreach ( array_filter( explode( ',', $row->meta_value ) ) as $id ) {
				$uses[ (int) $id ][] = (int) $row->post_id;
			}
		}
	}
	return $uses;
}

function fl_admin_columns( $type ) {
	$all = array(
		'fl_question' => array( 'fl_type' => 'Type', 'fl_answer' => 'Answer', 'fl_used' => 'Used in' ),
		'fl_paper'    => array( 'fl_series' => 'Mock test', 'fl_count' => 'Questions', 'fl_minutes' => 'Minutes', 'fl_negative' => 'Negative marks' ),
		'fl_lesson'   => array( 'fl_course' => 'Course', 'fl_number' => 'Day', 'fl_ready' => 'Added', 'fl_count' => 'MCQs' ),
		'fl_test'     => array( 'fl_papers_ready' => 'Papers published' ),
		'fl_product'  => array( 'fl_access' => 'Access', 'fl_price' => 'Price', 'fl_need' => 'Still needed' ),
		'fl_course'   => array( 'fl_access' => 'Access', 'fl_lessons' => 'Lessons published' ),
	);
	return isset( $all[ $type ] ) ? $all[ $type ] : array();
}

foreach ( array( 'fl_question', 'fl_paper', 'fl_lesson', 'fl_test', 'fl_product', 'fl_course' ) as $fl_type ) {
	add_filter(
		"manage_{$fl_type}_posts_columns",
		function ( $columns ) use ( $fl_type ) {
			$date = isset( $columns['date'] ) ? $columns['date'] : 'Date';
			unset( $columns['date'] );
			if ( 'fl_question' === $fl_type ) {
				$columns['title'] = 'Question';
			}
			return array_merge( $columns, fl_admin_columns( $fl_type ), 'fl_question' === $fl_type ? array() : array( 'date' => $date ) );
		}
	);
	add_action( "manage_{$fl_type}_posts_custom_column", 'fl_admin_column', 10, 2 );
}
unset( $fl_type );

function fl_admin_column( $column, $id ) {
	$links = function ( $ids ) {
		$out = array();
		foreach ( array_slice( $ids, 0, 3 ) as $one ) {
			$series = (int) get_post_meta( $one, 'fl_series', true );
			$out[]  = '<a href="' . esc_url( get_edit_post_link( $one ) ) . '">' . esc_html( ( $series ? html_entity_decode( get_the_title( $series ), ENT_QUOTES, 'UTF-8' ) . ': ' : '' ) . html_entity_decode( get_the_title( $one ), ENT_QUOTES, 'UTF-8' ) ) . '</a>';
		}
		return implode( '<br>', $out ) . ( count( $ids ) > 3 ? '<br>and ' . ( count( $ids ) - 3 ) . ' more' : '' );
	};
	$q      = 'fl_type' === $column || 'fl_answer' === $column ? fl_question_data( $id ) : array();
	switch ( $column ) {
		case 'fl_type':
			echo $q ? esc_html( fl_question_types()[ $q['type'] ] ) : '';
			break;
		case 'fl_answer':
			echo $q && $q['answer'] ? esc_html( strtoupper( $q['answer'] ) . '. ' . $q[ $q['answer'] ] ) : '';
			break;
		case 'fl_used':
			$uses = fl_question_uses();
			echo isset( $uses[ $id ] ) ? $links( $uses[ $id ] ) : 'Not used yet'; // phpcs:ignore -- escaped above.
			break;
		case 'fl_count':
			echo count( fl_get_question_ids( $id ) );
			break;
		case 'fl_series':
		case 'fl_course':
			$parent = (int) get_post_meta( $id, $column, true );
			echo $parent ? esc_html( html_entity_decode( get_the_title( $parent ), ENT_QUOTES, 'UTF-8' ) ) : 'Not chosen';
			break;
		case 'fl_minutes':
		case 'fl_number':
			echo esc_html( get_post_meta( $id, $column, true ) );
			break;
		case 'fl_negative':
			$cut = get_post_meta( $id, $column, true );
			echo esc_html( $cut ? $cut : 'None' );
			break;
		case 'fl_ready':
			$have = array_filter( array( 'Video' => get_post_meta( $id, 'fl_youtube', true ), 'Notes' => get_post_meta( $id, 'fl_notes', true ), 'Slides' => get_post_meta( $id, 'fl_slides', true ) ) );
			echo esc_html( $have ? implode( ', ', array_keys( $have ) ) : 'Nothing yet' );
			break;
		case 'fl_papers_ready':
			$plan = (int) get_post_meta( $id, 'fl_papers', true );
			echo count( fl_test_papers( $id ) ) . ( $plan ? ' of ' . (int) $plan : '' );
			break;
		case 'fl_lessons':
			$plan = (int) get_post_meta( $id, 'fl_planned', true );
			echo count( fl_course_lessons( $id ) ) . ( $plan ? ' of ' . (int) $plan : '' );
			break;
		case 'fl_price':
			echo 'paid' === get_post_meta( $id, 'fl_access', true ) && fl_price( $id ) ? esc_html( fl_rupees( fl_price( $id ) ) ) : 'None';
			break;
		case 'fl_need':
			$need = fl_product_state( $id )['need'];
			echo esc_html( $need ? implode( ' ', $need ) : 'Nothing' );
			break;
		case 'fl_access':
			$names  = array( 'free' => 'Free', 'paid' => 'Paid', 'soon' => 'Coming Soon' );
			$access = get_post_meta( $id, 'fl_access', true );
			echo esc_html( isset( $names[ $access ] ) ? $names[ $access ] : 'Coming Soon' );
			break;
	}
}

/** Filters above the question, paper and lesson lists. */
add_action(
	'restrict_manage_posts',
	function ( $type ) {
		$get = function ( $key ) {
			return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore
		};
		if ( 'fl_question' === $type ) {
			foreach ( array( 'fl_subject' => 'All subjects', 'fl_topic' => 'All topics' ) as $tax => $all ) {
				wp_dropdown_categories( array( 'taxonomy' => $tax, 'show_option_all' => $all, 'hide_empty' => false, 'name' => 'by_' . $tax, 'selected' => absint( $get( 'by_' . $tax ) ), 'orderby' => 'name' ) );
			}
			echo '<select name="by_type" aria-label="Type"><option value="">All types</option>';
			foreach ( fl_question_types() as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $get( 'by_type' ), $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		}
		$parents = array( 'fl_lesson' => array( 'fl_course', 'All courses' ), 'fl_paper' => array( 'fl_test', 'All mock tests' ) );
		if ( isset( $parents[ $type ] ) ) {
			echo '<select name="by_parent" aria-label="' . esc_attr( $parents[ $type ][1] ) . '"><option value="">' . esc_html( $parents[ $type ][1] ) . '</option>';
			foreach ( get_posts( array( 'post_type' => $parents[ $type ][0], 'numberposts' => 200, 'post_status' => array( 'publish', 'draft' ), 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
				echo '<option value="' . (int) $p->ID . '"' . selected( $get( 'by_parent' ), (string) $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
			}
			echo '</select>';
		}
	}
);

add_action(
	'pre_get_posts',
	function ( $query ) {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() ) {
			return;
		}
		$type = $query->get( 'post_type' );
		$get  = function ( $key ) {
			return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore
		};
		$meta = array();
		if ( 'fl_question' === $type ) {
			if ( ! $get( 'orderby' ) ) {
				$query->set( 'orderby', 'ID' ); // Questions from one file share the same time.
				$query->set( 'order', 'DESC' );
			}
			$tax = array();
			foreach ( array( 'fl_subject', 'fl_topic' ) as $name ) {
				if ( absint( $get( 'by_' . $name ) ) ) {
					$tax[] = array( 'taxonomy' => $name, 'terms' => absint( $get( 'by_' . $name ) ) );
				}
			}
			if ( $tax ) {
				$query->set( 'tax_query', $tax );
			}
			if ( isset( fl_question_types()[ $get( 'by_type' ) ] ) ) {
				$meta[] = array( 'key' => '_fl_type', 'value' => $get( 'by_type' ) );
			}
		} elseif ( in_array( $type, array( 'fl_lesson', 'fl_paper' ), true ) && absint( $get( 'by_parent' ) ) ) {
			$meta[] = array( 'key' => 'fl_lesson' === $type ? 'fl_course' : 'fl_series', 'value' => (string) absint( $get( 'by_parent' ) ) );
			$meta['n'] = array( 'key' => 'fl_number', 'type' => 'NUMERIC', 'compare' => 'EXISTS' );
			if ( ! $get( 'orderby' ) ) {
				$query->set( 'orderby', array( 'n' => 'ASC' ) );
			}
		}
		if ( $meta ) {
			$query->set( 'meta_query', $meta );
		}
	}
);
