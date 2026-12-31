<?php
defined( 'ABSPATH' ) || exit;

/** Simple form fields shown under each item: name => [ label, type, help ]. */
function fl_fields( $type ) {
	$sample = array( 'This is placeholder content', 'check', 'Shows a "Placeholder" label to visitors. Untick it when your real content is in.' );
	$all    = array(
		'fl_course'       => array(
			'fl_planned'     => array( 'Planned number of lessons', 'number', 'Example: 30. Leave empty if not decided.' ),
			'fl_unit'        => array( 'Lessons are called', array( 'Day' => 'Day', 'Lecture' => 'Lecture', 'Chapter' => 'Chapter' ), '' ),
			'fl_bonus'       => array( 'Bonus included', 'text', 'Example: J&K Economy and Budget.' ),
			'fl_access'      => array( 'Access', array( 'soon' => 'Coming Soon', 'free' => 'Free' ), '' ),
			'fl_featured'    => array( 'Show on the home page', 'check', '' ),
			'fl_placeholder' => $sample,
		),
		'fl_lesson'       => array(
			'fl_course'      => array( 'Course', 'course', '' ),
			'fl_number'      => array( 'Day / lecture number', 'number', '' ),
			'fl_youtube'     => array( 'YouTube link', 'url', 'Paste the full link of the video.' ),
			'fl_notes'       => array( 'PDF notes', 'file', '' ),
			'fl_slides'      => array( 'Slides', 'file', '' ),
			'fl_placeholder' => $sample,
		),
		'fl_note'         => array(
			'fl_file'        => array( 'PDF file', 'file', '' ),
			'fl_placeholder' => $sample,
		),
		'fl_test'         => array(
			'fl_papers'      => array( 'Number of papers', 'number', '' ),
			'fl_questions'   => array( 'Questions in each paper', 'number', '' ),
			'fl_featured'    => array( 'Use as the free mock test on the home page', 'check', '' ),
			'fl_placeholder' => $sample,
		),
		'fl_paper'        => array(
			'fl_series'   => array( 'Mock test', 'series', 'The mock test this paper belongs to.' ),
			'fl_number'   => array( 'Paper number', 'number', '' ),
			'fl_minutes'  => array( 'Time in minutes', 'number', 'Needed before you can publish.' ),
			'fl_marks'    => array( 'Marks for a correct answer', 'decimal', 'Leave empty for 1.' ),
			'fl_negative' => array( 'Marks cut for a wrong answer', 'decimal', 'Example: 0.25. Leave empty for no negative marking.' ),
		),
		'fl_product'      => array(
			'fl_kind'        => array( 'Type', array( 'Book' => 'Book', 'PDF' => 'PDF', 'Ebook' => 'Ebook' ), '' ),
			'fl_access'      => array( 'Access', array( 'soon' => 'Coming Soon', 'free' => 'Free', 'paid' => 'Paid' ), 'Free items need a file. Paid items need a file and a price.' ),
			'fl_price'       => array( 'Price in rupees', 'price', 'Used only for Paid items. Example: 199. Only you set prices.' ),
			'fl_no_price'    => array( 'Never sell this item', 'check', 'Keep this ticked for the Indian Atlas. It can then never have a price.' ),
			'fl_placeholder' => $sample,
		),
		'fl_announcement' => array(
			'fl_link'  => array( 'Link (optional)', 'url', '' ),
			'fl_until' => array( 'Last day to show (optional)', 'date', '' ),
		),
	);
	return isset( $all[ $type ] ) ? $all[ $type ] : array();
}

add_action(
	'add_meta_boxes',
	function ( $type ) {
		if ( fl_fields( $type ) ) {
			add_meta_box( 'fl_details', 'Details', 'fl_render_fields', $type, 'normal', 'high' );
		}
	}
);

function fl_render_fields( $post ) {
	wp_nonce_field( 'fl_save', 'fl_nonce' );
	echo '<table class="form-table" role="presentation">';
	foreach ( fl_fields( $post->post_type ) as $name => list( $label, $kind, $help ) ) {
		$value = get_post_meta( $post->ID, $name, true );
		$attr  = sprintf( 'id="%1$s" name="%1$s"', esc_attr( $name ) );
		echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'course' === $kind || 'series' === $kind ) {
			$from = 'course' === $kind ? 'fl_course' : 'fl_test';
			$kind = array( '' => 'course' === $kind ? 'Choose a course' : 'Choose a mock test' );
			foreach ( get_posts( array( 'post_type' => $from, 'numberposts' => 200, 'post_status' => array( 'publish', 'draft', 'private' ), 'orderby' => 'title', 'order' => 'ASC' ) ) as $course ) {
				$kind[ $course->ID ] = $course->post_title;
			}
		}
		if ( is_array( $kind ) ) {
			echo "<select $attr>"; // phpcs:ignore
			foreach ( $kind as $key => $text ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( $text ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'check' === $kind ) {
			echo "<input type='checkbox' value='1' $attr" . checked( $value, '1', false ) . '>'; // phpcs:ignore
		} else {
			$input = 'file' === $kind ? 'url' : ( in_array( $kind, array( 'decimal', 'price' ), true ) ? 'number' : $kind );
			$attr .= 'decimal' === $kind ? ' step="0.01" max="100"' : ( 'price' === $kind ? ' step="0.01" max="500000" style="width:110px"' : '' );
			echo '<input type="' . esc_attr( $input ) . '" class="' . ( in_array( $kind, array( 'number', 'decimal', 'price' ), true ) ? 'small-text' : 'regular-text' ) . '" min="0" value="' . esc_attr( $value ) . '" ' . $attr . '>'; // phpcs:ignore
			if ( 'file' === $kind ) {
				echo ' <button type="button" class="button fl-pick" data-for="' . esc_attr( $name ) . '">Choose or upload file</button>';
			}
		}
		echo $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '';
		echo '</td></tr>';
	}
	echo '</table>';
}

add_action(
	'admin_enqueue_scripts',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || ! fl_fields( $screen->post_type ) ) {
			return;
		}
		wp_enqueue_media();
		wp_add_inline_script(
			'media-editor',
			"jQuery(document).on('click','.fl-pick',function(){var t=document.getElementById(this.dataset.for),f=wp.media({title:'Choose a file',multiple:false});f.on('select',function(){t.value=f.state().get('selection').first().toJSON().url});f.open()});"
		);
	}
);

add_action(
	'save_post',
	function ( $post_id, $post ) {
		$fields = fl_fields( $post->post_type );
		if ( ! $fields || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id )
			|| ! isset( $_POST['fl_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['fl_nonce'] ), 'fl_save' )
			|| ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( $fields as $name => list( , $kind ) ) {
			$raw = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? trim( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore
			if ( is_array( $kind ) ) {
				$value = isset( $kind[ $raw ] ) ? $raw : (string) key( $kind );
			} elseif ( in_array( $kind, array( 'number', 'course', 'series' ), true ) ) {
				$value = '' === $raw ? '' : (string) absint( $raw );
			} elseif ( 'decimal' === $kind ) {
				$value = is_numeric( $raw ) ? (string) min( 100, round( abs( (float) $raw ), 2 ) ) : '';
			} elseif ( 'price' === $kind ) {
				$value = is_numeric( $raw ) && (float) $raw > 0 ? (string) min( 500000, round( (float) $raw, 2 ) ) : '';
			} elseif ( 'check' === $kind ) {
				$value = '1' === $raw ? '1' : '';
			} elseif ( 'url' === $kind || 'file' === $kind ) {
				$value = esc_url_raw( $raw, array( 'http', 'https' ) );
			} elseif ( 'date' === $kind ) {
				$value = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
			} else {
				$value = sanitize_text_field( $raw );
			}
			update_post_meta( $post_id, $name, wp_slash( $value ) );
		}
	},
	10,
	2
);

/**
 * An item marked "never sell" can never become Paid, whichever way it is saved.
 * Runs on every change to either setting, so the order they are saved in does not matter.
 */
function fl_guard_unpriced( $meta_id, $post_id, $key ) {
	if ( in_array( $key, array( 'fl_access', 'fl_no_price' ), true )
		&& '1' === get_post_meta( $post_id, 'fl_no_price', true )
		&& 'paid' === get_post_meta( $post_id, 'fl_access', true ) ) {
		update_post_meta( $post_id, 'fl_access', 'soon' );
	}
	if ( in_array( $key, array( 'fl_price', 'fl_no_price' ), true ) && '1' === get_post_meta( $post_id, 'fl_no_price', true ) && '' !== (string) get_post_meta( $post_id, 'fl_price', true ) ) {
		update_post_meta( $post_id, 'fl_price', '' );
	}
}
add_action( 'added_post_meta', 'fl_guard_unpriced', 10, 3 );
add_action( 'updated_post_meta', 'fl_guard_unpriced', 10, 3 );

// Use the simple one-page form, so the Details box is always in view.
add_filter(
	'use_block_editor_for_post_type',
	function ( $use, $type ) {
		return fl_fields( $type ) || 'fl_question' === $type ? false : $use;
	},
	10,
	2
);
