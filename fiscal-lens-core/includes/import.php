<?php
/** Bulk MCQ upload: choose a file, check the preview, then add. */
defined( 'ABSPATH' ) || exit;

define( 'FL_IMPORT_MAX', 300 );

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'fiscal-lens', 'Upload MCQs', 'Upload MCQs', 'manage_options', 'fl-upload', 'fl_upload_page', 1 );
	},
	21
);

function fl_import_columns() {
	return array(
		'type'        => array( 'type', 'questiontype' ),
		'question'    => array( 'question', 'questiontext' ),
		'statements'  => array( 'statements', 'statement' ),
		'assertion'   => array( 'assertion', 'assertiona' ),
		'reason'      => array( 'reason', 'reasonr' ),
		'a'           => array( 'optiona', 'a', 'option1' ),
		'b'           => array( 'optionb', 'b', 'option2' ),
		'c'           => array( 'optionc', 'c', 'option3' ),
		'd'           => array( 'optiond', 'd', 'option4' ),
		'answer'      => array( 'answer', 'correctanswer', 'correct', 'correctoption' ),
		'explanation' => array( 'explanation', 'solution' ),
		'subject'     => array( 'subject' ),
		'topic'       => array( 'topic' ),
	);
}

/** Read the file. Returns [ rows by spreadsheet row number, error message ]. */
function fl_read_csv( $data ) {
	if ( 0 === strpos( $data, 'PK' ) || 0 === strpos( $data, "\xD0\xCF\x11\xE0" ) ) {
		return array( array(), 'This is an Excel file. In Excel choose File, Save As, then "CSV UTF-8". In Google Sheets choose File, Download, then "Comma Separated Values".' );
	}
	if ( 0 === strpos( $data, "\xFF\xFE" ) || 0 === strpos( $data, "\xFE\xFF" ) ) {
		$data = mb_convert_encoding( substr( $data, 2 ), 'UTF-8', "\xFF" === $data[0] ? 'UTF-16LE' : 'UTF-16BE' );
	} elseif ( 0 === strpos( $data, "\xEF\xBB\xBF" ) ) {
		$data = substr( $data, 3 );
	}
	if ( ! mb_check_encoding( $data, 'UTF-8' ) ) {
		$data = mb_convert_encoding( $data, 'UTF-8', 'Windows-1252' ); // Older Excel files.
	}
	if ( false !== strpos( $data, "\0" ) ) {
		return array( array(), 'This does not look like a CSV file.' );
	}
	$data  = str_replace( array( "\r\n", "\r" ), "\n", $data );
	$first = (string) strtok( $data, "\n" );
	$delim = ',';
	foreach ( array( ';', "\t" ) as $try ) {
		$delim = substr_count( $first, $try ) > substr_count( $first, $delim ) ? $try : $delim;
	}
	$file = fopen( 'php://temp', 'r+' ); // phpcs:ignore
	fwrite( $file, $data ); // phpcs:ignore
	rewind( $file );

	$map    = array();
	$header = fgetcsv( $file, 0, $delim, '"', '' );
	foreach ( (array) $header as $i => $name ) {
		$name = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $name ) );
		foreach ( fl_import_columns() as $key => $names ) {
			if ( in_array( $name, $names, true ) && ! isset( $map[ $key ] ) ) {
				$map[ $key ] = $i;
			}
		}
	}
	$need = array_diff( array( 'question', 'a', 'b', 'c', 'd', 'answer' ), array_keys( $map ) );
	if ( $need ) {
		$names = array( 'question' => 'question', 'a' => 'option_a', 'b' => 'option_b', 'c' => 'option_c', 'd' => 'option_d', 'answer' => 'answer' );
		return array( array(), 'The first row must have the column names. Missing: ' . implode( ', ', array_intersect_key( $names, array_flip( $need ) ) ) . '. Use the sample file as a guide.' );
	}

	$rows = array();
	$line = 1;
	while ( false !== ( $cells = fgetcsv( $file, 0, $delim, '"', '' ) ) ) { // phpcs:ignore
		++$line;
		if ( '' === trim( implode( '', array_map( 'strval', $cells ) ) ) ) {
			continue;
		}
		$row = array();
		foreach ( $map as $key => $i ) {
			$row[ $key ] = isset( $cells[ $i ] ) ? (string) $cells[ $i ] : '';
		}
		$row['_extra'] = count( $cells ) > count( $header ) && '' !== trim( implode( '', array_slice( $cells, count( $header ) ) ) );
		$rows[ $line ] = $row;
		if ( count( $rows ) > FL_IMPORT_MAX ) {
			return array( array(), 'One file can have up to ' . FL_IMPORT_MAX . ' questions. Please split it into smaller files.' );
		}
	}
	return $rows ? array( $rows, '' ) : array( array(), 'The file has column names but no questions.' );
}

/** Check every row, including repeats inside the file and in the question bank. */
function fl_check_rows( $rows ) {
	$out  = array();
	$seen = array();
	foreach ( $rows as $line => $row ) {
		list( $q, $errors, $warn ) = fl_check_question( $row );
		if ( $row['_extra'] ) {
			$errors[] = 'This row has too many columns. Text that contains a comma must be inside "double quotes".';
		}
		$hash = fl_question_hash( $q );
		if ( ! $errors && isset( $seen[ $hash ] ) ) {
			$errors[] = 'This repeats row ' . $seen[ $hash ] . '.';
		}
		if ( ! $errors ) {
			$seen[ $hash ] = $line;
		}
		$item = array( 'q' => $q, 'hash' => $hash, 'errors' => $errors, 'warn' => $warn, 'existing' => 0 );
		foreach ( array( 'subject', 'topic' ) as $key ) {
			$item[ $key ] = mb_substr( sanitize_text_field( fl_clean_text( isset( $row[ $key ] ) ? $row[ $key ] : '' ) ), 0, 100 );
		}
		if ( '' === $item['topic'] ) {
			$item['warn'][] = 'There is no topic. Topics are used to show students their weak areas.';
		}
		$out[ $line ] = $item;
	}
	$known = fl_find_hashes( wp_list_pluck( $out, 'hash' ) );
	foreach ( $out as $line => $item ) {
		if ( $item['errors'] || ! isset( $known[ $item['hash'] ] ) ) {
			continue;
		}
		$old = fl_question_data( $known[ $item['hash'] ] );
		if ( $old && $old['answer'] !== $item['q']['answer'] ) {
			$out[ $line ]['errors'][] = 'This question is already saved with answer ' . strtoupper( $old['answer'] ) . ', but the file says ' . strtoupper( $item['q']['answer'] ) . '.';
		} else {
			$out[ $line ]['existing'] = $known[ $item['hash'] ];
			$out[ $line ]['warn']     = array( 'Already in the question bank. The saved one will be used.' );
		}
	}
	return $out;
}

/** Where the questions go: "bank", "new-<mock test>" or "<paper or lesson>". Returns [ kind, id ] or null. */
function fl_import_target( $value ) {
	if ( 'bank' === $value ) {
		return array( 'bank', 0 );
	}
	$new  = 0 === strpos( (string) $value, 'new-' );
	$id   = absint( $new ? substr( $value, 4 ) : $value );
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'trash' === $post->post_status || ! in_array( $post->post_type, $new ? array( 'fl_test' ) : array( 'fl_paper', 'fl_lesson' ), true ) ) {
		return null;
	}
	return array( $new ? 'new' : 'add', $id );
}

function fl_target_name( $target ) {
	if ( 'bank' === $target[0] ) {
		return 'the question bank';
	}
	$title = html_entity_decode( get_the_title( $target[1] ), ENT_QUOTES, 'UTF-8' );
	return 'new' === $target[0] ? "a new paper in \"$title\"" : "\"$title\"";
}

add_action(
	'admin_post_fl_sample_csv',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="fiscal-lens-mcq-sample.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore -- lets Excel read ₹ and other symbols.
		$rows = array(
			array( 'type', 'question', 'statements', 'assertion', 'reason', 'option_a', 'option_b', 'option_c', 'option_d', 'answer', 'explanation', 'subject', 'topic' ),
			array( 'mcq', 'SAMPLE: How many bits are there in one byte?', '', '', '', '4', '8', '16', '32', 'B', 'One byte is made of 8 bits.', 'Computer', 'Memory' ),
			array( 'statement', 'SAMPLE: Which of these statements are correct?', 'RAM is volatile memory|ROM keeps its data without power', '', '', 'Only 1', 'Only 2', 'Both 1 and 2', 'Neither 1 nor 2', 'C', 'RAM loses its data when power goes off. ROM does not.', 'Computer', 'Memory' ),
			array( 'assertion', '', '', 'SAMPLE: The demand curve usually slopes downward', 'People usually buy more of a good when its price falls', '', '', '', '', 'A', 'More is bought at a lower price, so the curve slopes downward.', 'Economics', 'Demand' ),
		);
		foreach ( $rows as $row ) {
			fputcsv( $out, $row, ',', '"', '' );
		}
		exit;
	}
);

/** Step 1: read the file and keep the checked result for one hour. */
add_action(
	'admin_post_fl_import_check',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fl_import_check' );
		$to     = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$target = fl_import_target( $to );
		$file   = isset( $_FILES['csv'] ) ? $_FILES['csv'] : null; // phpcs:ignore
		$error  = '';
		$rows   = array();
		if ( ! $target ) {
			$error = 'Please choose where the questions should go.';
		} elseif ( ! $file || ! is_string( $file['tmp_name'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$error = 'The file did not arrive. Please choose your CSV file and try again.';
		} elseif ( $file['size'] > 2 * MB_IN_BYTES ) {
			$error = 'The file is larger than 2 MB. Please split it into smaller files.';
		} else {
			list( $rows, $error ) = fl_read_csv( file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore
		}
		if ( $error ) {
			fl_flash( array( $error ) );
			wp_safe_redirect( admin_url( 'admin.php?page=fl-upload&to=' . rawurlencode( $to ) ) );
			exit;
		}
		$key = wp_generate_password( 12, false );
		set_transient( 'fl_import_' . get_current_user_id(), array( 'key' => $key, 'to' => $to, 'name' => sanitize_file_name( $file['name'] ), 'rows' => fl_check_rows( $rows ) ), HOUR_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=fl-upload&preview=' . $key ) );
		exit;
	}
);

/** Step 2: add the good rows. Either all of them are saved or none. */
add_action(
	'admin_post_fl_import_run',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fl_import_run' );
		$slot = 'fl_import_' . get_current_user_id();
		$data = get_transient( $slot );
		$key  = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		// Deleting first means a double click cannot add everything twice.
		if ( ! $data || $data['key'] !== $key || ! delete_transient( $slot ) ) {
			fl_flash( array( 'This upload was already added or has expired. Check the question bank before you upload again.' ) );
			wp_safe_redirect( admin_url( 'admin.php?page=fl-upload' ) );
			exit;
		}
		$target = fl_import_target( $data['to'] );
		$result = $target ? fl_import_rows( $data['rows'], $target ) : new WP_Error( 'gone', 'The paper or lesson no longer exists.' );
		if ( is_wp_error( $result ) ) {
			fl_flash( array( 'Nothing was added. ' . $result->get_error_message() ) );
			wp_safe_redirect( admin_url( 'admin.php?page=fl-upload' ) );
			exit;
		}
		$lines = array( $result['added'] . ' new questions were added' . ( $result['reused'] ? ', and ' . $result['reused'] . ' saved ones were used again' : '' ) . '.' );
		if ( 'new' === $target[0] ) {
			$lines[] = 'Your new paper is a draft. Set the time and marks below, then press Publish.';
		}
		fl_flash( $lines, 'success' );
		wp_safe_redirect( $result['post'] ? admin_url( 'post.php?action=edit&post=' . $result['post'] ) : admin_url( 'edit.php?post_type=fl_question' ) );
		exit;
	}
);

function fl_import_rows( $rows, $target ) {
	global $wpdb;
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore
	}
	$good = array_filter(
		$rows,
		function ( $r ) {
			return ! $r['errors'];
		}
	);
	if ( ! $good ) {
		return new WP_Error( 'none', 'There were no questions without errors.' );
	}
	// Look again: the bank may have changed since the preview.
	$known = fl_find_hashes( wp_list_pluck( $good, 'hash' ) );
	$ids   = array();
	$added = 0;
	$terms = array();
	$made  = array();
	wp_defer_term_counting( true );
	$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore
	try {
		foreach ( $good as $r ) {
			if ( isset( $known[ $r['hash'] ] ) ) {
				$ids[] = $known[ $r['hash'] ];
				continue;
			}
			$id = wp_insert_post( wp_slash( array_merge( array( 'post_type' => 'fl_question', 'post_status' => 'publish' ), fl_question_post( $r['q'] ) ) ), true );
			if ( is_wp_error( $id ) ) {
				throw new Exception( $id->get_error_message() );
			}
			$made[] = $id;
			fl_store_question_data( $id, $r['q'] );
			if ( fl_question_data( $id ) != $r['q'] ) { // phpcs:ignore
				throw new Exception( 'The database did not keep a question correctly.' );
			}
			foreach ( array( 'fl_subject' => $r['subject'], 'fl_topic' => $r['topic'] ) as $tax => $name ) {
				if ( '' === $name ) {
					continue;
				}
				$slot = $tax . strtolower( $name );
				if ( ! isset( $terms[ $slot ] ) ) {
					$term = term_exists( wp_slash( $name ), $tax );
					$term = $term ? $term : wp_insert_term( wp_slash( $name ), $tax );
					if ( is_wp_error( $term ) ) {
						throw new Exception( $term->get_error_message() );
					}
					$terms[ $slot ] = (int) $term['term_id'];
				}
				wp_set_object_terms( $id, $terms[ $slot ], $tax );
			}
			$ids[] = $id;
			++$added;
		}
		$post = 'add' === $target[0] ? $target[1] : 0;
		if ( 'new' === $target[0] ) {
			$number = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(CAST(n.meta_value AS UNSIGNED)) FROM $wpdb->postmeta s JOIN $wpdb->postmeta n ON n.post_id = s.post_id AND n.meta_key = 'fl_number' JOIN $wpdb->posts p ON p.ID = s.post_id AND p.post_type = 'fl_paper' AND p.post_status <> 'trash' WHERE s.meta_key = 'fl_series' AND s.meta_value = %s", $target[1] ) );
			$post   = wp_insert_post( array( 'post_type' => 'fl_paper', 'post_status' => 'draft', 'post_title' => 'Paper ' . $number ), true );
			if ( is_wp_error( $post ) ) {
				throw new Exception( $post->get_error_message() );
			}
			$made[] = $post;
			update_post_meta( $post, 'fl_series', (string) $target[1] );
			update_post_meta( $post, 'fl_number', (string) $number );
		}
		if ( $post ) {
			fl_set_question_ids( $post, array_merge( fl_get_question_ids( $post ), $ids ) );
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore
	} catch ( Exception $e ) {
		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore
		array_map( 'clean_post_cache', $made );
		wp_cache_flush();
		wp_defer_term_counting( false );
		return new WP_Error( 'failed', $e->getMessage() );
	}
	wp_defer_term_counting( false );
	return array( 'added' => $added, 'reused' => count( $ids ) - $added, 'post' => $post );
}

function fl_upload_page() {
	echo '<div class="wrap fl-wrap"><h1>Upload MCQs</h1>';
	$data = isset( $_GET['preview'] ) ? get_transient( 'fl_import_' . get_current_user_id() ) : null; // phpcs:ignore
	if ( isset( $_GET['preview'] ) && ( ! $data || $data['key'] !== $_GET['preview'] ) ) { // phpcs:ignore
		echo '<div class="notice notice-warning"><p>This preview has expired. Please upload the file again.</p></div>';
		$data = null;
	}
	$target = $data ? fl_import_target( $data['to'] ) : null;
	if ( $data && $target ) {
		fl_upload_preview( $data, $target );
	} else {
		fl_upload_form( isset( $_GET['to'] ) && is_string( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '' ); // phpcs:ignore
	}
	echo '</div>';
}

function fl_upload_form( $to ) {
	$option = function ( $value, $label ) use ( $to ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( $to, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
	};
	$list   = function ( $type ) {
		return get_posts( array( 'post_type' => $type, 'numberposts' => 500, 'post_status' => array( 'publish', 'draft', 'future', 'private' ), 'orderby' => 'title', 'order' => 'ASC' ) );
	};
	$name   = function ( $post ) {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	};
	echo '<ol class="fl-steps"><li><a class="button" href="' . esc_url( admin_url( 'admin-post.php?action=fl_sample_csv' ) ) . '">Download the sample file</a> and open it in Excel or Google Sheets.</li><li>Replace the sample rows with your questions. Keep the first row as it is.</li><li>Save it as a CSV file, then choose it below. You will see a preview before anything is added.</li></ol>';
	echo '<form class="fl-panel" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fl_import_check">';
	wp_nonce_field( 'fl_import_check' );
	echo '<p class="fl-field"><label for="fl-to">Put the questions in</label><select id="fl-to" name="to" required><option value="">Choose a place</option>';
	$option( 'bank', 'Question bank only' );
	echo '<optgroup label="Make a new paper in">';
	foreach ( $list( 'fl_test' ) as $p ) {
		$option( 'new-' . $p->ID, $name( $p ) );
	}
	echo '</optgroup><optgroup label="Add to a paper">';
	foreach ( $list( 'fl_paper' ) as $p ) {
		$series = (int) get_post_meta( $p->ID, 'fl_series', true );
		$option( $p->ID, ( $series ? $name( $series ) . ': ' : '' ) . $name( $p ) );
	}
	echo '</optgroup><optgroup label="Add to a lesson">';
	foreach ( $list( 'fl_lesson' ) as $p ) {
		$option( $p->ID, $name( $p ) );
	}
	echo '</optgroup></select></p>';
	echo '<p class="fl-field"><label for="fl-csv">CSV file, up to ' . (int) FL_IMPORT_MAX . ' questions</label><input type="file" id="fl-csv" name="csv" accept=".csv,text/csv" required></p>';
	echo '<p><button class="button button-primary button-hero">Check the file</button></p></form>';
	?>
	<h2>What to write in each column</h2>
	<table class="widefat striped fl-help"><thead><tr><th scope="col">Column</th><th scope="col">What to write</th></tr></thead><tbody>
	<tr><td>type</td><td><code>mcq</code>, <code>statement</code> or <code>assertion</code></td></tr>
	<tr><td>question</td><td>The question. It can be empty for assertion-reason.</td></tr>
	<tr><td>statements</td><td>Only for statement questions. Put <code>|</code> between statements. Do not type 1, 2, 3: numbers are added for you.</td></tr>
	<tr><td>assertion, reason</td><td>Only for assertion-reason questions.</td></tr>
	<tr><td>option_a to option_d</td><td>All four options. For assertion-reason, leave all four empty to use the standard options.</td></tr>
	<tr><td>answer</td><td>A, B, C or D</td></tr>
	<tr><td>explanation</td><td>Shown to students after the test.</td></tr>
	<tr><td>subject, topic</td><td>Example: Computer, Memory. Topics are used to find weak areas.</td></tr>
	</tbody></table>
	<h3>Standard assertion-reason options</h3><ul>
	<?php
	foreach ( fl_assertion_options() as $key => $text ) {
		echo '<li>' . esc_html( strtoupper( $key ) . '. ' . $text ) . '</li>';
	}
	echo '</ul>';
}

function fl_upload_preview( $data, $target ) {
	$rows = $data['rows'];
	$bad  = array_filter( wp_list_pluck( $rows, 'errors' ) );
	$good = count( $rows ) - count( $bad );
	$new  = array();
	foreach ( $rows as $r ) {
		foreach ( array( 'subject' => 'fl_subject', 'topic' => 'fl_topic' ) as $key => $tax ) {
			if ( ! $r['errors'] && '' !== $r[ $key ] && ! term_exists( wp_slash( $r[ $key ] ), $tax ) ) {
				$new[ $key ][ strtolower( $r[ $key ] ) ] = $r[ $key ];
			}
		}
	}
	echo '<p>File: <strong>' . esc_html( $data['name'] ) . '</strong>. Nothing has been added yet.</p>';
	echo '<div class="fl-panel"><p class="fl-sum"><strong>' . (int) $good . '</strong> ready to add' . ( $bad ? ', <strong class="fl-bad">' . count( $bad ) . '</strong> with errors' : '' ) . '</p>';
	if ( $bad ) {
		echo '<p>Rows with errors will not be added:</p><ul class="fl-errors">';
		foreach ( $bad as $line => $errors ) {
			echo '<li><a href="#row-' . (int) $line . '">Row ' . (int) $line . '</a>: ' . esc_html( implode( ' ', $errors ) ) . '</li>';
		}
		echo '</ul>';
	}
	foreach ( $new as $key => $names ) {
		echo '<p>New ' . esc_html( $key ) . 's will be made: <strong>' . esc_html( implode( ', ', $names ) ) . '</strong>. Check the spelling.</p>';
	}
	$series = 'new' === $target[0] ? $target[1] : ( 'add' === $target[0] ? (int) get_post_meta( $target[1], 'fl_series', true ) : 0 );
	$want   = $series ? (int) get_post_meta( $series, 'fl_questions', true ) : 0;
	$have   = 'add' === $target[0] ? fl_get_question_ids( $target[1] ) : array();
	$total  = count( array_unique( array_merge( $have, array_filter( wp_list_pluck( $rows, 'existing' ) ) ) ) ) + $good - count( array_filter( wp_list_pluck( $rows, 'existing' ) ) );
	if ( $want && $total !== $want ) {
		echo '<p>This paper should have <strong>' . (int) $want . '</strong> questions. It will have <strong>' . (int) $total . '</strong>.</p>';
	}
	echo '<div class="fl-actions">';
	if ( $good ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-once><input type="hidden" name="action" value="fl_import_run"><input type="hidden" name="key" value="' . esc_attr( $data['key'] ) . '">';
		wp_nonce_field( 'fl_import_run' );
		echo '<button class="button button-primary button-hero">' . esc_html( "Add $good to " . fl_target_name( $target ) ) . '</button></form>';
	}
	echo '<a class="button button-hero" href="' . esc_url( admin_url( 'admin.php?page=fl-upload&to=' . rawurlencode( $data['to'] ) ) ) . '">Choose another file</a></div></div>';

	echo '<table class="widefat fl-preview"><thead><tr><th scope="col">Row</th><th scope="col">Question</th><th scope="col">Check</th></tr></thead><tbody>';
	foreach ( $rows as $line => $r ) {
		$state = $r['errors'] ? 'bad' : ( $r['warn'] ? 'warn' : 'ok' );
		echo '<tr id="row-' . (int) $line . '" class="fl-' . esc_attr( $state ) . '"><td>' . (int) $line . '</td><td>' . fl_question_html( $r['q'] ) . '<p class="description">' . esc_html( implode( ' / ', array_filter( array( fl_question_types()[ $r['q']['type'] ], $r['subject'], $r['topic'] ) ) ) ) . '</p></td>'; // phpcs:ignore -- escaped inside.
		echo '<td><strong>' . esc_html( array( 'bad' => 'Error', 'warn' => 'OK, please check', 'ok' => 'OK' )[ $state ] ) . '</strong><br>' . implode( '<br>', array_map( 'esc_html', array_merge( $r['errors'], $r['warn'] ) ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
}
