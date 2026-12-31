<?php
defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_menu_page( 'The Fiscal Lens', 'Fiscal Lens', 'manage_options', 'fiscal-lens', 'fl_start_page', 'dashicons-welcome-learn-more', 3 );
		add_submenu_page( 'fiscal-lens', 'Start here', 'Start here', 'manage_options', 'fiscal-lens', 'fl_start_page', 0 );
		add_submenu_page( 'fiscal-lens', 'Exams', 'Exams', 'manage_categories', 'edit-tags.php?taxonomy=fl_exam&post_type=fl_course' );
		add_submenu_page( 'fiscal-lens', 'Topics', 'Topics', 'manage_categories', 'edit-tags.php?taxonomy=fl_topic&post_type=fl_question' );
		add_submenu_page( 'fiscal-lens', 'Subjects', 'Subjects', 'manage_categories', 'edit-tags.php?taxonomy=fl_subject&post_type=fl_course' );
	},
	20
);

function fl_start_page() {
	$done = get_option( 'fl_setup_done' );
	echo '<div class="wrap"><h1>The Fiscal Lens</h1>';
	if ( isset( $_GET['ready'] ) ) { // phpcs:ignore
		echo '<div class="notice notice-success"><p>Your website is ready. <a href="' . esc_url( home_url( '/' ) ) . '">Open the website</a></p></div>';
	}
	if ( ! $done ) {
		echo '<h2>Set up the website</h2><p>This button adds your pages, courses, mock tests and store items.</p><p>It also sets the site title, tagline, home page and web address style. Nothing you already have is deleted.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fl_setup">';
		wp_nonce_field( 'fl_setup' );
		submit_button( 'Set up my website' );
		echo '</form>';
	}
	if ( $done ) {
		fl_overview();
	}
	echo '<h2>Everyday jobs</h2><ul style="list-style:disc;padding-left:20px;font-size:14px;line-height:1.9">';
	$jobs = array(
		'post-new.php?post_type=fl_lesson'       => array( 'Add a lesson', 'choose the course, type the day number and paste the YouTube link' ),
		'post-new.php?post_type=fl_note'         => array( 'Add free notes', 'upload a PDF and choose the exam and subject' ),
		'admin.php?page=fl-upload'               => array( 'Upload MCQs', 'add up to 300 questions from one CSV file' ),
		'post-new.php?post_type=fl_announcement' => array( 'Add an announcement', 'it appears on the home page' ),
		'admin.php?page=fl-students'             => array( 'See your students', 'names, exams and lessons done' ),
		'edit.php?post_type=fl_product'          => array( 'Sell a book or PDF', 'open an item, add the file and price, and choose Paid' ),
		'admin.php?page=fl-orders'               => array( 'See orders', 'who bought what' ),
		'admin.php?page=fl-payments'             => array( 'Set up payments', 'Razorpay, PhonePe and PayU, test mode' ),
		'admin.php?page=fl-doubts'               => array( 'Set up the doubt solver', 'let it read your notes, then see what students ask' ),
		'admin.php?page=fl-results'              => array( 'See test results', 'average scores and the hardest questions' ),
		'admin.php?page=fl-login'                => array( 'Turn on Google login', 'step-by-step guide' ),
		'post-new.php'                           => array( 'Write a blog post', 'it appears on the Blog page' ),
		'edit.php?post_type=fl_message'          => array( 'Read messages', 'from your contact form' ),
		'customize.php'                          => array( 'Change the home page text', 'under Home page text. You can also replace the logo under Site Identity' ),
	);
	foreach ( $jobs as $link => list( $title, $text ) ) {
		echo '<li><a href="' . esc_url( admin_url( $link ) ) . '">' . esc_html( $title ) . '</a>: ' . esc_html( $text ) . '.</li>';
	}
	echo '</ul></div>';
}

/** Counts, and a list of what is still missing. */
function fl_overview() {
	echo '<div class="fl-tiles">';
	foreach ( array( 'fl_course' => 'Courses', 'fl_lesson' => 'Lessons', 'fl_note' => 'Free notes', 'fl_question' => 'Questions', 'fl_paper' => 'Test papers', 'fl_product' => 'Store items', 'fl_message' => 'Messages' ) as $type => $label ) {
		$count = wp_count_posts( $type );
		$live  = (int) ( 'fl_message' === $type ? $count->private : $count->publish );
		echo '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . $type ) ) . '"><b>' . (int) $live . '</b>' . esc_html( $label ) . ( (int) $count->draft ? '<br><small>' . (int) $count->draft . ' in draft</small>' : '' ) . '</a>';
	}
	echo '</div>';

	$todo = fl_todo();
	if ( $todo ) {
		echo '<details class="fl-panel" open><summary><strong>' . count( $todo ) . ' things to finish before launch</strong></summary><ul class="fl-todo">' . implode( '', $todo ) . '</ul></details>'; // phpcs:ignore -- escaped in fl_todo().
	}
	echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=fl-launch' ) ) . '">Open the launch check</a></p>';
}

/** Unfinished items, as list lines. */
function fl_todo() {
	$todo  = array();
	$posts = get_posts( array( 'post_type' => array( 'page', 'post', 'fl_course', 'fl_lesson', 'fl_note', 'fl_product', 'fl_announcement' ), 'numberposts' => 1000, 'orderby' => 'type', 'order' => 'ASC' ) );
	foreach ( $posts as $post ) {
		$need = array();
		$text = $post->post_title . $post->post_content;
		if ( false !== strpos( $text, '[PLACEHOLDER]' ) ) {
			$need[] = 'replace the placeholder text';
		} elseif ( get_post_meta( $post->ID, 'fl_placeholder', true ) ) {
			$need[] = 'untick "This is placeholder content"';
		}
		if ( false !== strpos( $text, '[TO CONFIRM]' ) || false !== strpos( $text, '[DRAFT]' ) ) {
			$need[] = 'review the draft and confirm the marked lines';
		}
		if ( 'fl_lesson' === $post->post_type && ! get_post_meta( $post->ID, 'fl_youtube', true ) ) {
			$need[] = 'add the YouTube link';
		}
		if ( 'fl_note' === $post->post_type && ! get_post_meta( $post->ID, 'fl_file', true ) ) {
			$need[] = 'add the PDF';
		}
		if ( 'fl_product' === $post->post_type && ! has_post_thumbnail( $post ) ) {
			$need[] = 'add a cover image';
		}
		if ( 'fl_product' === $post->post_type ) {
			$need = array_merge( $need, array_map( function ( $t ) { return lcfirst( rtrim( $t, '.' ) ); }, fl_product_state( $post->ID )['need'] ) );
		}
		if ( $need ) {
			$todo[] = '<li><a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html( trim( str_replace( '[PLACEHOLDER]', '', $post->post_title ) ) ) . '</a>: ' . esc_html( implode( ', ', $need ) ) . '</li>';
		}
	}
	return $todo;
}

add_action(
	'admin_post_fl_setup',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fl_setup' );
		fl_run_setup();
		wp_safe_redirect( admin_url( 'admin.php?page=fiscal-lens&ready=1' ) );
		exit;
	}
);

/** Add an item unless one with the same web address exists. */
function fl_add( $type, $title, $slug, $data = array(), $meta = array(), $terms = array() ) {
	$existing = get_posts( array( 'post_type' => $type, 'name' => $slug, 'post_status' => 'any', 'numberposts' => 1 ) );
	if ( $existing ) {
		return $existing[0]->ID;
	}
	$id = wp_insert_post( wp_slash( array_merge( array( 'post_type' => $type, 'post_title' => $title, 'post_name' => $slug, 'post_status' => 'publish', 'comment_status' => 'closed' ), $data ) ) );
	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, (string) $value );
	}
	foreach ( $terms as $taxonomy => $names ) {
		$ids = array();
		foreach ( (array) $names as $name ) {
			$term  = term_exists( $name, $taxonomy );
			$term  = $term ? $term : wp_insert_term( $name, $taxonomy );
			$ids[] = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
		}
		wp_set_object_terms( $id, array_filter( $ids ), $taxonomy );
	}
	return $id;
}

function fl_run_setup() {
	if ( get_option( 'fl_setup_done' ) ) {
		return;
	}
	update_option( 'blogname', 'The Fiscal Lens' );
	update_option( 'blogdescription', 'Economics • Economy • Policy' );

	$pages = require __DIR__ . '/pages.php';
	$ids   = array();
	foreach ( $pages as $slug => list( $title, $content ) ) {
		$ids[ $slug ] = fl_add( 'page', $title, $slug, array( 'post_content' => $content ) );
	}
	fl_update_privacy_text();
	fl_use_india_time();
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $ids['home'] );
	update_option( 'page_for_posts', $ids['blog'] );
	update_option( 'wp_page_for_privacy_policy', $ids['privacy'] );

	$class = 'Class 9–12';
	$faa   = 'JKSSB FAA';
	$mts   = 'JKSSB MTS';
	$other = 'Other JKSSB posts';
	$net   = 'UGC NET';

	// Title, slug, planned lessons, unit, bonus, featured, exams, subjects.
	$courses = array(
		array( 'Economics 30 Days Series', 'economics-30-days', 30, 'Day', '', 1, array( $class, $faa, $other ), 'Economics' ),
		array( 'JKSSB FAA General Economics', 'jkssb-faa-general-economics', 56, 'Lecture', 'J&K Economy and Budget', 1, $faa, 'Economics' ),
		array( 'JKSSB MTS 60-Day General Awareness and Science', 'jkssb-mts-60-day', 60, 'Day', '', 1, $mts, array( 'General Awareness', 'Science' ) ),
		array( '45-Day Computer Course', '45-day-computer-course', 45, 'Day', '', 0, array( $faa, $mts, $other ), 'Computer' ),
		array( 'Know Your District: J&K', 'know-your-district-jk', 21, 'Lecture', '', 0, array( $faa, $mts, $other ), 'J&K General Knowledge' ),
		array( 'Class 9–12 Economics', 'class-9-12-economics', '', 'Chapter', '', 0, $class, 'Economics' ),
		array( 'UGC NET Economics', 'ugc-net-economics', '', 'Lecture', '', 0, $net, 'Economics' ),
	);
	$first = 0;
	foreach ( $courses as $i => list( $title, $slug, $planned, $unit, $bonus, $featured, $exams, $subjects ) ) {
		$id    = fl_add(
			'fl_course',
			$title,
			$slug,
			array(
				'menu_order'   => $i + 1,
				'post_content' => '[PLACEHOLDER] Write the course overview here: who it is for, what students will learn and how to use it.',
			),
			array( 'fl_planned' => $planned, 'fl_unit' => $unit, 'fl_bonus' => $bonus, 'fl_access' => 0 === $i ? 'free' : 'soon', 'fl_featured' => $featured ? 1 : '', 'fl_placeholder' => 1 ),
			array( 'fl_exam' => $exams, 'fl_subject' => $subjects )
		);
		$first = $first ? $first : $id;
	}
	for ( $day = 3; $day >= 1; $day-- ) {
		fl_add(
			'fl_lesson',
			"[PLACEHOLDER] Day $day lesson title",
			"economics-30-days-day-$day",
			array(
				'post_content' => '[PLACEHOLDER] Write a short summary of this lesson here.',
				'post_date'    => wp_date( 'Y-m-d H:i:s', time() - $day * 60 ),
			),
			array( 'fl_course' => $first, 'fl_number' => $day, 'fl_placeholder' => 1 )
		);
	}

	fl_add( 'fl_note', '[PLACEHOLDER] Economics notes title', 'sample-economics-notes', array(), array( 'fl_placeholder' => 1 ), array( 'fl_exam' => array( $class, $faa ), 'fl_subject' => 'Economics' ) );
	fl_add( 'fl_note', '[PLACEHOLDER] Computer notes title', 'sample-computer-notes', array(), array( 'fl_placeholder' => 1 ), array( 'fl_exam' => array( $mts, $other ), 'fl_subject' => 'Computer' ) );

	$tests = array(
		array( 'JKSSB Computer Awareness Mocks', 'jkssb-computer-awareness-mocks', 20, 50, 1, array( $faa, $mts, $other ), 'Computer', 'Full-length Computer Awareness papers for JKSSB exams.' ),
		array( 'MTS Topic-wise Model Papers', 'mts-topic-wise-model-papers', '', 30, 0, $mts, array( 'General Awareness', 'Science' ), 'Practise one topic at a time.' ),
		array( 'Full Mixed Mock Tests', 'full-mixed-mock-tests', '', '', 0, array( $faa, $mts, $other ), array( 'General Awareness', 'Computer' ), 'All subjects together in one paper.' ),
		array( 'Computer Question Bank', 'computer-question-bank', '', '', 0, array( $faa, $mts, $other ), 'Computer', 'Computer questions arranged by topic.' ),
	);
	foreach ( $tests as $i => list( $title, $slug, $papers, $questions, $featured, $exams, $subjects, $text ) ) {
		fl_add( 'fl_test', $title, $slug, array( 'menu_order' => $i + 1, 'post_excerpt' => $text ), array( 'fl_papers' => $papers, 'fl_questions' => $questions, 'fl_featured' => $featured ? 1 : '' ), array( 'fl_exam' => $exams, 'fl_subject' => $subjects ) );
	}

	$products = array(
		array( 'Economics Book', 'economics-book', 'Book', 'Economics' ),
		array( 'Computer Notes', 'computer-notes', 'PDF', 'Computer' ),
		array( 'J&K Polity', 'jk-polity', 'PDF', 'Polity' ),
		array( 'J&K and Ladakh Geography', 'jk-ladakh-geography', 'PDF', 'Geography' ),
		array( 'Indian Geography', 'indian-geography', 'PDF', 'Geography' ),
		array( 'Modern History', 'modern-history', 'PDF', 'History' ),
		array( 'The Mind Trap', 'the-mind-trap', 'Ebook', array() ),
		array( 'Indian Atlas', 'indian-atlas', 'PDF', 'Geography' ),
	);
	foreach ( $products as $i => list( $title, $slug, $kind, $subject ) ) {
		fl_add( 'fl_product', $title, $slug, array( 'menu_order' => $i + 1 ), array( 'fl_kind' => $kind, 'fl_no_price' => 'indian-atlas' === $slug ? 1 : '', 'fl_access' => 'soon' ), array( 'fl_subject' => $subject ) );
	}

	fl_add( 'fl_announcement', '[PLACEHOLDER] Your first announcement', 'sample-announcement' );
	fl_add( 'post', '[PLACEHOLDER] Your first blog post', 'sample-post', array( 'post_content' => '<!-- wp:paragraph --><p>[PLACEHOLDER] Write your update here.</p><!-- /wp:paragraph -->' ) );

	global $wp_rewrite;
	$wp_rewrite->set_permalink_structure( '/blog/%postname%/' );
	fl_register_content();
	flush_rewrite_rules();
	update_option( 'fl_setup_done', 1 );
}
