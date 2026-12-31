<?php
/**
 * The doubt solver's library: text of your published lessons and notes, in small pieces.
 * PDF text is read in the admin's own browser, so it costs nothing. Paid store files are never added.
 */
defined( 'ABSPATH' ) || exit;

function fl_chunks_table() {
	global $wpdb;
	return $wpdb->prefix . 'fl_chunks';
}
function fl_chunks_sql() {
	global $wpdb;
	return 'CREATE TABLE ' . fl_chunks_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  part varchar(10) NOT NULL,
  page smallint(5) unsigned NOT NULL DEFAULT 0,
  content text NOT NULL,
  PRIMARY KEY  (id),
  KEY post_part (post_id,part)
) {$wpdb->get_charset_collate()};";
}

/** PDF fields of a lesson or note: field => label. */
function fl_pdf_parts( $type ) {
	return 'fl_lesson' === $type ? array( 'fl_notes' => 'PDF notes', 'fl_slides' => 'Slides' ) : ( 'fl_note' === $type ? array( 'fl_file' => 'PDF' ) : array() );
}

/** Cut text into pieces of about 1,200 letters, at the end of a line or sentence. */
function fl_split_text( $text, $size ) {
	$text  = trim( preg_replace( array( '/[^\S\n]+/u', '/\n\s*\n+/u' ), array( ' ', "\n" ), wp_check_invalid_utf8( $text, true ) ) );
	$parts = array();
	$now   = '';
	foreach ( preg_split( '/(?<=\n)|(?<=[.?!।]) /u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $bit ) {
		foreach ( mb_strlen( $bit ) > $size ? mb_str_split( $bit, $size ) : array( $bit ) as $piece ) {
			if ( '' !== $now && mb_strlen( $now ) + mb_strlen( $piece ) > $size ) {
				$parts[] = trim( $now );
				$now     = '';
			}
			$now .= $piece . ( "\n" === substr( $piece, -1 ) ? '' : ' ' );
		}
	}
	$parts[] = trim( $now );
	return array_values( array_filter( $parts, function ( $p ) { return mb_strlen( $p ) > 1; } ) );
}

function fl_drop_chunks( $id, $part = '' ) {
	global $wpdb;
	$wpdb->delete( fl_chunks_table(), $part ? array( 'post_id' => $id, 'part' => $part ) : array( 'post_id' => $id ) );
}
function fl_add_chunks( $id, $part, $page, $text ) {
	global $wpdb;
	foreach ( fl_split_text( $text, 1200 ) as $piece ) {
		$wpdb->insert( fl_chunks_table(), array( 'post_id' => $id, 'part' => $part, 'page' => $page, 'content' => $piece ) );
	}
}

/** Save the text you typed in WordPress, and forget PDFs that were changed or removed. */
function fl_index_post( $id ) {
	$post = get_post( $id );
	if ( ! $post || ! fl_pdf_parts( $post->post_type ) ) {
		return;
	}
	fl_drop_chunks( $id, 'text' );
	$text = preg_replace( '#</(p|li|h[1-6]|tr|div)>|<br\s*/?>#i', "\n", strip_shortcodes( $post->post_content ) );
	$text = trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );
	if ( '' !== $text && false === strpos( $text, '[PLACEHOLDER]' ) ) {
		fl_add_chunks( $id, 'text', 0, $text );
	}
	foreach ( array_keys( fl_pdf_parts( $post->post_type ) ) as $part ) {
		$read = get_post_meta( $id, '_fl_read_' . $part, true );
		if ( $read && $read['url'] !== get_post_meta( $id, $part, true ) ) {
			fl_drop_chunks( $id, $part );
			delete_post_meta( $id, '_fl_read_' . $part );
		}
	}
}
add_action(
	'save_post',
	function ( $id ) {
		if ( ! wp_is_post_revision( $id ) && ! wp_is_post_autosave( $id ) ) {
			fl_index_post( $id );
		}
	},
	60
);
add_action( 'deleted_post', 'fl_drop_chunks_of_post' );
function fl_drop_chunks_of_post( $id ) {
	fl_drop_chunks( $id );
}
function fl_index_all() {
	foreach ( get_posts( array( 'post_type' => array( 'fl_lesson', 'fl_note' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		fl_index_post( $id );
	}
}

/** Only published, real content is ever used. */
function fl_chunks_from() {
	global $wpdb;
	return fl_chunks_table() . " c JOIN $wpdb->posts p ON p.ID = c.post_id AND p.post_status = 'publish' AND p.post_password = '' AND NOT EXISTS (SELECT 1 FROM $wpdb->postmeta m WHERE m.post_id = c.post_id AND m.meta_key = 'fl_placeholder' AND m.meta_value = '1')";
}
function fl_library_size() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . fl_chunks_from() ); // phpcs:ignore
}

/** Search words: small words are left out, and simple plurals are shortened. */
function fl_search_words( $text ) {
	$skip  = array_flip( explode( ' ', 'a an the is are was were be been am do does did has have had of in on at to for from by with and or not no if then than that this these those it its as i we you he she they me my our your what which who whom why how when where can could will would shall should may might must about into explain define meaning mean means tell give write please sir question answer notes note lesson example examples difference between kya hai hain ka ki ke ko se me mein aur kaise kyon kyu batao samjhao' ) );
	$words = array();
	foreach ( preg_split( '/[^\p{L}\p{N}\p{M}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
		if ( isset( $skip[ $word ] ) || ( mb_strlen( $word ) < 2 && ! ctype_digit( $word ) ) ) {
			continue;
		}
		$word           = preg_match( '/^[a-z]{5,}$/', $word ) ? preg_replace( '/(ies|es|s|y)$/', '', $word ) : $word;
		$words[ $word ] = 1;
	}
	return array_slice( array_map( 'strval', array_keys( $words ) ), 0, 12 );
}

/** The best matching pieces. Rare words count more, and the lesson being read counts more. */
function fl_find_notes( $query, $lesson = 0, $limit = 6, $skip = array() ) {
	global $wpdb;
	$words = fl_search_words( $query );
	$found = array();
	if ( $words ) {
		$likes = array();
		foreach ( $words as $word ) {
			$like    = '%' . $wpdb->esc_like( $word ) . '%';
			$likes[] = $wpdb->prepare( '(c.content LIKE %s OR p.post_title LIKE %s)', $like, $like );
		}
		$counts = $wpdb->get_row( 'SELECT COUNT(*), ' . implode( ', ', array_map( function ( $l ) { return "SUM($l)"; }, $likes ) ) . ' FROM ' . fl_chunks_from(), ARRAY_N ); // phpcs:ignore
		$rows   = $wpdb->get_results( 'SELECT c.*, p.post_title FROM ' . fl_chunks_from() . ' WHERE ' . implode( ' OR ', $likes ) . ' ORDER BY ' . implode( ' + ', $likes ) . ' DESC, c.id LIMIT 400' ); // phpcs:ignore
		foreach ( $rows as $row ) {
			$text  = mb_strtolower( $row->content );
			$title = mb_strtolower( $row->post_title );
			$score = 0;
			foreach ( $words as $i => $word ) {
				$times  = substr_count( $text, $word ) + 2 * substr_count( $title, $word );
				$rare   = log( 1 + ( $counts[0] - $counts[ $i + 1 ] + 0.5 ) / ( $counts[ $i + 1 ] + 0.5 ) );
				$score += $rare * $times * 2.2 / ( $times + 1.2 );
			}
			$row->score = $score * ( (int) $row->post_id === $lesson ? 1.6 : 1 );
			$found[]    = $row;
		}
		usort( $found, function ( $a, $b ) { return $b->score <=> $a->score ? $b->score <=> $a->score : $a->id <=> $b->id; } );
	}
	if ( $lesson && count( $found ) < $limit ) { // "Explain this lesson" has no search words.
		$found = array_merge( $found, $wpdb->get_results( $wpdb->prepare( 'SELECT c.*, p.post_title FROM ' . fl_chunks_from() . ' WHERE c.post_id = %d ORDER BY c.id LIMIT %d', $lesson, $limit ) ) ); // phpcs:ignore
	}
	$out = array();
	foreach ( $found as $row ) {
		if ( ! isset( $skip[ $row->id ] ) && count( $out ) < $limit ) {
			$out[ $row->id ] = $row;
		}
	}
	return $out;
}
