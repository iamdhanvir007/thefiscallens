<?php
/** Admin page: AI doubt solver settings, reading PDFs, and checking answers. */
defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'fiscal-lens', 'Doubt solver', 'Doubt solver', 'manage_options', 'fl-doubts', 'fl_doubts_page', 5 );
	},
	25
);

/** Every PDF of a lesson or note, and whether it has been read. */
function fl_pdf_list() {
	$list = array();
	foreach ( get_posts( array( 'post_type' => array( 'fl_lesson', 'fl_note' ), 'post_status' => array( 'publish', 'draft' ), 'numberposts' => 2000, 'orderby' => 'title', 'order' => 'ASC' ) ) as $post ) {
		foreach ( fl_pdf_parts( $post->post_type ) as $part => $label ) {
			$url = (string) get_post_meta( $post->ID, $part, true );
			if ( '' === $url ) {
				continue;
			}
			$read   = get_post_meta( $post->ID, '_fl_read_' . $part, true );
			$list[] = array( 'id' => $post->ID, 'part' => $part, 'label' => $label, 'title' => $post->post_title, 'url' => $url, 'read' => $read && $read['url'] === $url ? $read : null, 'here' => wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
	}
	return $list;
}
function fl_pdf_state( $pdf ) {
	if ( ! $pdf['here'] ) {
		return 'On another website. Upload it to your Media Library to use it';
	}
	if ( ! $pdf['read'] ) {
		return 'Not read yet';
	}
	if ( ! empty( $pdf['read']['bad'] ) && $pdf['read']['bad'] > $pdf['read']['chars'] / 200 ) {
		return 'Some letters could not be read. This is common in Hindi PDFs. Also type the main points in the lesson text';
	}
	return $pdf['read']['chars'] < 30 * max( 1, $pdf['read']['pages'] )
		? 'No text found. This looks like a scan. Type the main points in the lesson text instead'
		: $pdf['read']['pages'] . ( 1 === $pdf['read']['pages'] ? ' page' : ' pages' ) . ' read';
}

/** The first words, so you can see if the PDF was read correctly. */
function fl_pdf_start( $id, $part ) {
	global $wpdb;
	$text = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT content FROM ' . fl_chunks_table() . ' WHERE post_id = %d AND part = %s ORDER BY id LIMIT 1', $id, $part ) ); // phpcs:ignore
	return '' === $text ? '' : wp_html_excerpt( $text, 120, '…' );
}

/** Text of a PDF, sent by your browser a few pages at a time. */
add_action(
	'wp_ajax_fl_pdf_text',
	function () {
		check_ajax_referer( 'fl_pdf_text' );
		$id    = absint( fl_posted( 'id' ) );
		$part  = fl_posted( 'part' );
		$url   = fl_posted( 'url' );
		$pages = json_decode( fl_posted( 'pages' ), true );
		if ( ! current_user_can( 'manage_options' ) || ! isset( fl_pdf_parts( get_post_type( $id ) )[ $part ] ) || '' === $url || $url !== get_post_meta( $id, $part, true ) || ! is_array( $pages ) ) {
			wp_send_json_error( 'This PDF could not be saved. Please reload the page.', 400 );
		}
		$from = absint( fl_posted( 'from' ) );
		if ( 1 === $from ) {
			fl_drop_chunks( $id, $part );
			delete_post_meta( $id, '_fl_read_' . $part );
		}
		foreach ( array_values( $pages ) as $i => $text ) {
			fl_add_chunks( $id, $part, $from + $i, is_string( $text ) ? sanitize_textarea_field( $text ) : '' );
		}
		if ( fl_posted( 'last' ) ) {
			$read = array( 'url' => $url, 'pages' => absint( fl_posted( 'total' ) ), 'chars' => absint( fl_posted( 'chars' ) ), 'bad' => absint( fl_posted( 'bad' ) ), 'at' => time() );
			update_post_meta( $id, '_fl_read_' . $part, $read );
			wp_send_json_success( array( 'state' => fl_pdf_state( array( 'here' => true, 'read' => $read ) ), 'start' => fl_pdf_start( $id, $part ) ) );
		}
		wp_send_json_success( '' );
	}
);

add_action(
	'admin_post_fl_doubts',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fl_doubts' );
		$back = function ( $text, $kind = 'error' ) {
			fl_flash( array( $text ), $kind );
			wp_safe_redirect( admin_url( 'admin.php?page=fl-doubts' ) );
			exit;
		};
		if ( fl_posted( 'checked' ) ) {
			global $wpdb;
			$wpdb->update( fl_doubts_table(), array( 'reported' => 0 ), array( 'id' => absint( fl_posted( 'checked' ) ) ) );
			$back( 'Marked as checked.', 'success' );
		}
		if ( fl_posted( 'remove' ) ) {
			delete_option( 'fl_ai_key' );
			delete_option( 'fl_ai_on' );
			$back( 'The key is removed and the doubt solver is off.', 'success' );
		}
		update_option( 'fl_ai_daily', min( 100, max( 1, absint( fl_posted( 'daily' ) ) ) ), false );
		update_option( 'fl_ai_monthly', min( 100000, max( 1, absint( fl_posted( 'monthly' ) ) ) ), false );
		if ( isset( fl_ai_models()[ fl_posted( 'model' ) ] ) ) {
			update_option( 'fl_ai_model', fl_posted( 'model' ), false );
		}
		$key = sanitize_text_field( fl_posted( 'key' ) );
		$old = (string) get_option( 'fl_ai_key', '' );
		if ( '' !== $key && ! defined( 'FL_ANTHROPIC_API_KEY' ) ) {
			update_option( 'fl_ai_key', $key, false );
		}
		if ( '' === fl_ai_key() ) {
			delete_option( 'fl_ai_on' );
			$back( 'Settings saved. Add your API key to start.', 'success' );
		}
		$try = fl_ai_send( 'GET', 'models/' . fl_ai_model() ); // Free, asks no question.
		if ( is_wp_error( $try ) && 'fl_auth' === $try->get_error_code() ) {
			update_option( 'fl_ai_key', $old, false );
			delete_option( 'fl_ai_on' );
			$back( 'This API key was not accepted, so it was not saved. The doubt solver is off. Please copy the key again.' );
		}
		if ( fl_posted( 'on' ) && ! fl_posted( 'minors' ) ) {
			delete_option( 'fl_ai_on' );
			$back( 'Settings saved, but students cannot use it yet. Please read the rules for students under 18 and tick the box.' );
		}
		update_option( 'fl_ai_on', fl_posted( 'on' ) ? 1 : 0, false );
		if ( is_wp_error( $try ) ) {
			$back( 'Settings saved, but the key could not be tested. ' . $try->get_error_message() );
		}
		delete_option( 'fl_ai_error' );
		$back( fl_posted( 'on' ) ? 'The key works. Students can use the doubt solver now.' : 'The key works. Only you can use the doubt solver until you turn it on.', 'success' );
	}
);

function fl_doubts_page() {
	global $wpdb;
	$table = fl_doubts_table();
	$pdfs  = fl_pdf_list();
	$new   = array_values( array_filter( $pdfs, function ( $p ) { return $p['here'] && ! $p['read']; } ) );
	$cost  = 0;
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT model, SUM(tokens_in) AS i, SUM(tokens_out) AS o FROM $table WHERE day >= %s GROUP BY model", wp_date( 'Y-m-01' ) ) ) as $m ) { // phpcs:ignore
		$price = fl_ai_models()[ $m->model ] ?? array( '', 4, 20 );
		$cost += ( $m->i * $price[1] + $m->o * $price[2] ) / 1000000;
	}
	$on    = get_option( 'fl_ai_on' ) && '' !== fl_ai_key();
	$error = get_option( 'fl_ai_error' );
	echo '<div class="wrap fl-wrap"><h1>Doubt solver</h1><p>Students ask a question. The AI answers only from your published lessons and notes, and shows where the answer is. If your notes do not have it, it says so.</p>';
	echo $error ? '<div class="notice notice-warning inline"><p>Last problem: ' . esc_html( $error ) . '</p></div>' : '';
	echo '<div class="fl-tiles">';
	foreach ( array( array( $on ? 'On' : 'Off', 'for students' ), array( fl_library_size(), 'pieces of notes ready' ), array( fl_doubts_month(), 'questions this month' ), array( '$' . number_format( $cost, 2 ), 'estimated AI cost this month' ) ) as list( $n, $label ) ) {
		echo '<div class="fl-tile"><b>' . esc_html( $n ) . '</b>' . esc_html( $label ) . '</div>';
	}
	echo '</div><h2>1. Let it read your notes</h2><p>Text you type in a lesson or note is added when you publish it. PDFs are read here, in your browser, for free. Paid store files are never used.</p>';
	if ( $pdfs ) {
		echo '<p><button type="button" class="button button-primary" id="fl-read"' . ( $new ? '' : ' disabled' ) . '>' . ( $new ? 'Read ' . count( $new ) . ( 1 === count( $new ) ? ' new PDF' : ' new PDFs' ) : 'All PDFs are read' ) . '</button> <span id="fl-read-note" role="status"></span></p>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">Lesson or note</th><th scope="col">File</th><th scope="col">Status</th><th scope="col">Text begins with</th></tr></thead><tbody>';
		foreach ( $pdfs as $p ) {
			echo '<tr><td><a href="' . esc_url( get_edit_post_link( $p['id'] ) ) . '">' . esc_html( $p['title'] ) . '</a></td><td>' . esc_html( $p['label'] ) . '</td><td data-pdf="' . esc_attr( $p['id'] . $p['part'] ) . '">' . esc_html( fl_pdf_state( $p ) ) . '</td><td>' . esc_html( $p['read'] ? fl_pdf_start( $p['id'], $p['part'] ) : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p><strong>No PDFs yet.</strong> Add them to your lessons and free notes first.</p>';
	}
	if ( $new ) {
		$data = array( 'lib' => plugins_url( 'assets/pdfjs/', __DIR__ ), 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'fl_pdf_text' ), 'list' => $new );
		echo '<script type="application/json" id="fl-read-data">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script><script type="module" src="' . esc_url( plugins_url( 'assets/read-pdf.js', __DIR__ ) . '?ver=' . FL_CORE_VERSION ) . '"></script>'; // phpcs:ignore
	}

	echo '<h2>2. Settings</h2><form class="fl-panel" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" autocomplete="off"><input type="hidden" name="action" value="fl_doubts">';
	wp_nonce_field( 'fl_doubts' );
	echo '<p>The AI is Claude, by Anthropic. It is a paid service: you add money first, and each question uses a little of it.</p><ol class="fl-steps"><li>Make an account at <a href="https://platform.claude.com/" target="_blank" rel="noopener">platform.claude.com</a> and add a small amount of credit.</li><li>Set a monthly spending limit there too. It protects you if something goes wrong.</li><li>Open <strong>API keys</strong>, make a key and copy it here. Never share it with anyone.</li></ol>';
	if ( defined( 'FL_ANTHROPIC_API_KEY' ) ) {
		echo '<p>The API key is set in wp-config.php.</p>';
	} else {
		echo '<p class="fl-field"><label for="ai-key">API key</label><input type="password" class="regular-text code" id="ai-key" name="key" autocomplete="new-password" placeholder="' . ( fl_ai_key() ? 'Saved. Leave empty to keep it.' : '' ) . '"></p>';
	}
	echo '<p class="fl-field"><label for="ai-model">AI model</label><select id="ai-model" name="model">';
	foreach ( fl_ai_models() as $id => $m ) {
		echo '<option value="' . esc_attr( $id ) . '"' . selected( $id, fl_ai_model(), false ) . '>' . esc_html( $m[0] ) . '</option>';
	}
	echo '</select></p><p class="fl-field"><label for="ai-daily">Questions for each student in a day</label><input type="number" min="1" max="100" id="ai-daily" name="daily" value="' . (int) fl_doubts_daily() . '"></p>';
	echo '<p class="fl-field"><label for="ai-monthly">Questions for the whole website in a month</label><input type="number" min="1" max="100000" id="ai-monthly" name="monthly" value="' . (int) fl_doubts_monthly() . '"><br><span class="description">When this number is reached, the doubt solver stops until next month.</span></p>';
	echo '<p><label><input type="checkbox" name="minors" value="1"' . checked( (bool) $on, true, false ) . '> Some of my students are under 18. I have read <a href="https://support.claude.com/en/articles/9307344" target="_blank" rel="noopener">Anthropic’s rules for this</a>, and I will check reported answers.</label></p>';
	echo '<p><label><input type="checkbox" name="on" value="1"' . checked( (bool) $on, true, false ) . '> <strong>Let students use the doubt solver</strong></label></p>';
	echo '<p><button class="button button-primary">Save settings</button> ' . ( get_option( 'fl_ai_key' ) ? '<button class="button" name="remove" value="1">Remove the key</button> ' : '' ) . ( '' !== fl_ai_key() ? '<a class="button" href="' . esc_url( fl_doubts_url() ) . '">Try it yourself</a>' : '' ) . '</p></form>';

	$views = array( 'unknown' => 'Not in your notes', 'reported' => 'Reported', 'all' => 'All' );
	$view  = isset( $_GET['view'] ) && is_string( $_GET['view'] ) && isset( $views[ $_GET['view'] ] ) ? $_GET['view'] : ( $wpdb->get_var( "SELECT id FROM $table WHERE reported = 1 LIMIT 1" ) ? 'reported' : 'unknown' ); // phpcs:ignore
	$where = array( 'unknown' => "status = 'unknown'", 'reported' => 'reported = 1', 'all' => "status NOT IN ('failed', 'asking')" )[ $view ];
	$rows  = $wpdb->get_results( "SELECT * FROM $table WHERE question <> '' AND $where ORDER BY id DESC LIMIT 50" ); // phpcs:ignore
	echo '<h2 id="questions">3. Student questions</h2><p>"Not in your notes" shows what to teach next. Student names are not shown. Questions are deleted after 90 days.</p><ul class="subsubsub">';
	foreach ( $views as $key => $label ) {
		echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=fl-doubts&view=' . $key . '#questions' ) ) . '"' . ( $key === $view ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>' . ( 'all' === $key ? '' : ' | ' ) . '</li>';
	}
	echo '</ul><table class="widefat striped"><thead><tr><th scope="col" style="width:110px">Date</th><th scope="col">Question</th><th scope="col">Answer</th></tr></thead><tbody>';
	$names = array( 'unknown' => 'Not in the notes', 'refused' => 'Not answered (safety check)', 'help' => 'The student was shown helpline numbers' );
	foreach ( $rows as $d ) {
		$a = json_decode( $d->answer, true );
		echo '<tr><td>' . esc_html( wp_date( 'j M Y', (int) $d->created ) ) . '</td><td>' . esc_html( $d->question ) . '</td><td>';
		if ( $a ) {
			echo wp_kses( fl_answer_html( $d->id, $a['parts'] ), array( 'p' => array(), 'ul' => array(), 'li' => array(), 'strong' => array() ) ) . '<p class="description">From: ' . esc_html( implode( '; ', array_map( function ( $s ) { return $s['title'] . ' (' . fl_part_name( (object) $s ) . ')'; }, $a['sources'] ) ) ) . '</p>';
			if ( $d->reported ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fl_doubts"><input type="hidden" name="checked" value="' . (int) $d->id . '">';
				wp_nonce_field( 'fl_doubts', '_wpnonce', false );
				echo '<button class="button">Mark as checked</button></form>';
			}
		} else {
			echo esc_html( $names[ $d->status ] ?? '' );
		}
		echo '</td></tr>';
	}
	echo ( $rows ? '' : '<tr><td colspan="3">Nothing here yet.</td></tr>' ) . '</tbody></table></div>';
}
