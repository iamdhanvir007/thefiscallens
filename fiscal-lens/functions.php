<?php
defined( 'ABSPATH' ) || exit;

define( 'FL_THEME_VERSION', '1.6.0' );

add_action(
	'after_setup_theme',
	function () {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'custom-logo', array( 'flex-width' => true, 'flex-height' => true ) );
		register_nav_menus( array( 'primary' => 'Top menu' ) );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		$url = get_template_directory_uri() . '/assets/';
		wp_enqueue_style( 'fiscal-lens', $url . 'main.css', array(), FL_THEME_VERSION );
		wp_enqueue_script( 'fiscal-lens', $url . 'main.js', array(), FL_THEME_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		if ( is_singular( 'fl_product' ) && is_user_logged_in() ) {
			wp_enqueue_script( 'fl-store', $url . 'store.js', array(), FL_THEME_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		}
		if ( is_page( 'ask' ) && is_user_logged_in() ) {
			wp_enqueue_script( 'fl-ask', $url . 'ask.js', array(), FL_THEME_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		}
		if ( is_page( 'my-test' ) ) {
			wp_enqueue_script( 'fl-test', $url . 'test.js', array(), FL_THEME_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
			if ( fl_core_ok() && fl_current_attempt() && ! fl_current_attempt()->finished ) {
				wp_dequeue_script( 'fiscal-lens' ); // The test page has no menu.
				return;
			}
		}
		if ( is_user_logged_in() && function_exists( 'fl_items' ) ) {
			wp_localize_script( 'fiscal-lens', 'flUser', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'fl_save_item' ), 'done' => array_map( 'strval', array_keys( fl_items( 'done' ) ) ) ) );
		}
	}
);

add_action(
	'wp_head',
	function () {
		foreach ( array( 400, 700 ) as $font ) {
			printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( get_template_directory_uri() . "/assets/fonts/poppins-latin-$font-normal.woff2" ) );
		}
		echo '<meta name="theme-color" content="#1F406D">' . "\n";
		if ( ! has_site_icon() ) {
			printf( '<link rel="icon" type="image/png" href="%s">' . "\n", esc_url( get_template_directory_uri() . '/assets/img/icon.png' ) );
		}
	},
	1
);

// Emoji script is not used on this site; removing it saves a download.
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );

add_action(
	'admin_notices',
	function () {
		if ( ! fl_core_ok() ) {
			echo '<div class="notice notice-error"><p><strong>One more step:</strong> The Fiscal Lens theme needs the newest "Fiscal Lens Core" plugin. Go to Plugins, then Add Plugin, then Upload Plugin.</p></div>';
		}
	}
);
// Without the plugin, visitors see a plain message instead of an error.
add_action(
	'template_redirect',
	function () {
		if ( ! fl_core_ok() ) {
			wp_die( 'This website is being set up. Please come back soon.', 'Coming soon', array( 'response' => 503 ) );
		}
	}
);

add_action(
	'customize_register',
	function ( $wp ) {
		$wp->add_section( 'fl_home', array( 'title' => 'Home page text', 'priority' => 25 ) );
		foreach ( fl_text_defaults() as $key => list( $label, $default, $type ) ) {
			$wp->add_setting( $key, array( 'default' => $default, 'sanitize_callback' => 'textarea' === $type ? 'sanitize_textarea_field' : 'sanitize_text_field' ) );
			$wp->add_control( $key, array( 'label' => $label, 'section' => 'fl_home', 'type' => $type ) );
		}
	}
);

function fl_text_defaults() {
	return array(
		'fl_hero_title' => array( 'Main heading', 'Economics made clear, one day at a time', 'text' ),
		'fl_hero_text'  => array( 'Text under the heading', 'Day-wise lessons, free notes and mock tests for Class 9–12, JKSSB and UGC NET students.', 'textarea' ),
	);
}
function fl_text( $key ) {
	return get_theme_mod( $key, fl_text_defaults()[ $key ][1] );
}

/** The theme and plugin are updated together, plugin first. */
function fl_core_ok() {
	return defined( 'FL_CORE_VERSION' ) && version_compare( FL_CORE_VERSION, '1.6.0', '>=' );
}

function fl_show_notices() {
	foreach ( fl_notice() as list( $text, $good ) ) {
		echo '<p class="notice ' . ( $good ? 'good' : 'bad' ) . '" role="' . ( $good ? 'status' : 'alert' ) . '">' . esc_html( $text ) . '</p>';
	}
}
function fl_exam_field( $chosen ) {
	echo '<label>Your exam (optional)<select name="fl_exam"><option value="">Choose later</option>';
	foreach ( fl_exams() as $slug => $name ) {
		echo '<option value="' . esc_attr( $slug ) . '"' . selected( $chosen, $slug, false ) . '>' . esc_html( $name ) . '</option>';
	}
	echo '</select></label>';
}
function fl_agree_field() {
	echo '<label class="tick"><input type="checkbox" name="fl_agree" value="1" required><span>I am 18 or older, or my parent or guardian has given permission. I agree to the <a href="' . esc_url( home_url( '/terms/' ) ) . '" target="_blank">Terms</a> and <a href="' . esc_url( home_url( '/privacy/' ) ) . '" target="_blank">Privacy Policy</a>.</span></label>';
}
/** "Save for later" on lessons and notes. */
function fl_save_button() {
	$id = get_the_ID();
	if ( ! is_user_logged_in() ) {
		echo '<a class="btn btn-line" rel="nofollow" href="' . esc_url( fl_login_url( '', get_permalink() ) ) . '">Log in to save</a>';
		return;
	}
	$on = isset( fl_items( 'saved' )[ $id ] );
	echo '<button class="btn btn-line" type="button" data-save="' . (int) $id . '" data-on="' . ( $on ? 1 : 0 ) . '">' . ( $on ? 'Saved. Tap to remove' : 'Save for later' ) . '</button>';
}

/** Link to the AI doubt solver, only when it is open. */
function fl_ask_button() {
	if ( fl_doubts_open() ) {
		echo '<a class="btn btn-line" rel="nofollow" href="' . esc_url( fl_doubts_url( get_the_ID() ) ) . '">Ask a doubt</a>';
	}
}

/** Question, statements, assertion and reason. Never the answer. */
function fl_question_text( $q ) {
	echo '' !== $q['question'] ? '<p class="q-text">' . nl2br( esc_html( $q['question'] ) ) . '</p>' : '';
	if ( $q['statements'] ) {
		echo '<ol class="q-list">';
		foreach ( $q['statements'] as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ol>';
	}
	foreach ( array( 'assertion' => 'Assertion (A)', 'reason' => 'Reason (R)' ) as $key => $label ) {
		echo '' !== $q[ $key ] ? '<p class="q-text"><strong>' . esc_html( $label ) . ':</strong> ' . nl2br( esc_html( $q[ $key ] ) ) . '</p>' : '';
	}
}

/** Start button for a paper or a lesson's MCQs. A running test shows "Continue". */
function fl_start_button( $id, $label = 'Start', $style = 'btn-orange' ) {
	if ( ! fl_test_source( $id ) ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		echo '<a class="btn ' . esc_attr( $style ) . '" rel="nofollow" href="' . esc_url( fl_login_url( '', get_permalink() ) ) . '">Log in to start</a>';
		return;
	}
	foreach ( fl_attempts() as $t ) {
		if ( $t->source_id === (int) $id && ! $t->finished ) {
			echo '<a class="btn ' . esc_attr( $style ) . '" href="' . esc_url( fl_test_url( $t->id ) ) . '">Continue</a>';
			return;
		}
	}
	echo '<form class="start" method="post" action="' . esc_url( fl_test_url() ) . '" data-busy="Please wait…"><input type="hidden" name="fl_start" value="' . (int) $id . '">';
	wp_nonce_field( 'fl_start', 'fl_nonce', false );
	echo '<button class="btn ' . esc_attr( $style ) . '">' . esc_html( $label ) . '</button></form>';
}
/** The student's latest finished attempt of a paper or lesson. */
function fl_last_attempt( $id ) {
	foreach ( fl_attempts() as $t ) {
		if ( $t->source_id === (int) $id && $t->finished ) {
			return $t;
		}
	}
	return null;
}
function fl_last_score( $id ) {
	$t = fl_last_attempt( $id );
	if ( $t ) {
		echo '<a class="last-score" href="' . esc_url( fl_test_url( $t->id ) ) . '">Last score: ' . esc_html( fl_points( $t->score ) . ' out of ' . fl_number( $t->max_score ) ) . '</a>';
	}
}
function fl_topic_list( $topics ) {
	echo '<ul class="topics">';
	foreach ( $topics as $name => list( $right, $asked ) ) {
		echo '<li><span>' . esc_html( $name ) . '</span><b>' . (int) $right . ' of ' . (int) $asked . ' correct</b><progress max="' . (int) $asked . '" value="' . (int) $right . '" aria-hidden="true"></progress></li>';
	}
	echo '</ul>';
}

function fl_social() {
	return array(
		'youtube'   => array( 'YouTube', 'https://youtube.com/@The_FiscalLens', '@the_fiscallens', 'Full video lectures and the 30-day series', 'Open YouTube' ),
		'instagram' => array( 'Instagram', 'https://instagram.com/the_fiscallens', '@the_fiscallens', 'Daily carousels, reels and quick revision', 'Open Instagram' ),
		'telegram'  => array( 'Telegram', 'https://t.me/thefiscallens', '@thefiscallens', 'Free PDFs, notes and updates', 'Open Telegram' ),
	);
}

function fl_menu_items() {
	return array( '/courses/' => 'Courses', '/notes/' => 'Free Notes', '/tests/' => 'Mock Tests', '/store/' => 'Store', '/blog/' => 'Blog', '/about/' => 'About', '/contact/' => 'Contact' );
}

/** Is this web address the page (or section) being viewed? */
function fl_is_current( $path ) {
	$types = array( '/courses/' => array( 'fl_course', 'fl_lesson' ), '/notes/' => array( 'fl_note' ), '/tests/' => array( 'fl_test' ), '/store/' => array( 'fl_product' ) );
	if ( isset( $types[ $path ] ) ) {
		return is_singular( $types[ $path ] ) || is_post_type_archive( $types[ $path ] );
	}
	if ( '/' === $path ) {
		return is_front_page();
	}
	if ( '/login/' === $path ) {
		return is_page( array( 'login', 'dashboard', 'my-test', 'ask' ) );
	}
	return '/blog/' === $path ? ( is_home() || is_singular( 'post' ) ) : is_page( trim( $path, '/' ) );
}

function fl_menu_fallback() {
	echo '<ul class="menu">';
	foreach ( fl_menu_items() as $path => $label ) {
		printf( '<li><a href="%s"%s>%s</a></li>', esc_url( home_url( $path ) ), fl_is_current( $path ) ? ' aria-current="page"' : '', esc_html( $label ) );
	}
	echo '</ul>';
}

function fl_icon( $name ) {
	$paths = array(
		'home'    => '<path d="M4 11 12 4l8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z"/>',
		'courses' => '<path d="M4 5h6a2 2 0 0 1 2 2v13a2 2 0 0 0-2-2H4zM20 5h-6a2 2 0 0 0-2 2v13a2 2 0 0 1 2-2h6z"/>',
		'tests'   => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="m9 13 2 2 4-5M9 4V3h6v1"/>',
		'notes'   => '<path d="M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6"/>',
		'account' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>',
		'menu'    => '<path d="M4 7h16M4 12h16M4 17h16"/>',
		'youtube'   => '<rect x="3" y="3" width="18" height="18" rx="3" fill="currentColor" stroke="none"/><path d="m10 8 6 4-6 4z" fill="#D81F36" stroke="none"/>',
		'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17 7h.01"/>',
		'telegram'  => '<path d="M22 3 2 11l6 2.5L18 7l-7.5 8 6.5 5zM8 13.5V20l3-3.5z" fill="currentColor" stroke="none"/>',
		'play'    => '<path d="M8 5v14l11-7z" fill="currentColor"/>',
	);
	return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $paths[ $name ] . '</svg>';
}

function fl_meta( $key, $id = 0 ) {
	return get_post_meta( $id ? $id : get_the_ID(), $key, true );
}

/** Title without the [PLACEHOLDER] mark, because a label is shown beside it. */
function fl_title( $id = 0 ) {
	return trim( str_replace( '[PLACEHOLDER]', '', get_the_title( $id ) ) );
}
function fl_is_placeholder( $id = 0 ) {
	return fl_meta( 'fl_placeholder', $id ) || false !== strpos( get_the_title( $id ), '[PLACEHOLDER]' );
}
function fl_placeholder_tag( $id = 0 ) {
	return fl_is_placeholder( $id ) ? '<span class="tag tag-placeholder">Placeholder</span>' : '';
}

function fl_access_tag( $id = 0 ) {
	$names  = array( 'free' => 'Free', 'paid' => 'Paid', 'soon' => 'Coming Soon' );
	$id     = $id ? $id : get_the_ID();
	$access = fl_meta( 'fl_access', $id );
	if ( 'fl_product' === get_post_type( $id ) ) {
		$access = fl_product_state( $id )['state'];
		if ( 'paid' === $access ) {
			return '<span class="tag tag-paid">' . esc_html( fl_rupees( fl_price( $id ) ) ) . '</span>';
		}
	} elseif ( 'free' !== $access ) {
		$access = 'soon';
	}
	return '<span class="tag tag-' . $access . '">' . $names[ $access ] . '</span>';
}

function fl_terms( $taxonomy, $id = 0 ) {
	$terms = get_the_terms( $id ? $id : get_the_ID(), $taxonomy );
	return $terms && ! is_wp_error( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
}

/** "30 days", "56 lectures", or an empty string when not decided. */
function fl_course_length( $id = 0 ) {
	$count = (int) fl_meta( 'fl_planned', $id );
	$unit  = strtolower( fl_meta( 'fl_unit', $id ) ? fl_meta( 'fl_unit', $id ) : 'lesson' );
	return $count ? $count . ' ' . $unit . ( 1 === $count ? '' : 's' ) : '';
}

/** Numbered tiles for every planned day. Published lessons are links. */
function fl_day_grid( $course_id ) {
	$lessons = fl_course_lessons( $course_id );
	$total   = max( (int) fl_meta( 'fl_planned', $course_id ), $lessons ? max( array_keys( $lessons ) ) : 0 );
	$unit    = fl_meta( 'fl_unit', $course_id ) ? fl_meta( 'fl_unit', $course_id ) : 'Lesson';
	if ( ! $total ) {
		return;
	}
	echo '<ol class="days">';
	for ( $n = 1; $n <= $total; $n++ ) {
		if ( isset( $lessons[ $n ] ) ) {
			printf( '<li><a href="%s" data-lesson="%d"><span class="sr">%s </span>%d</a></li>', esc_url( get_permalink( $lessons[ $n ] ) ), (int) $lessons[ $n ]->ID, esc_html( $unit ), (int) $n );
		} else {
			printf( '<li><span><span class="sr">%s </span>%d<span class="sr"> coming soon</span></span></li>', esc_html( $unit ), (int) $n );
		}
	}
	echo '</ol>';
}

function fl_youtube_id( $url ) {
	return preg_match( '~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([\w-]{11})~', (string) $url, $m ) ? $m[1] : '';
}

function fl_empty( $title, $text, $link = '', $label = '' ) {
	echo '<div class="empty"><h2 class="h3">' . esc_html( $title ) . '</h2><p>' . esc_html( $text ) . '</p>';
	echo $link ? '<a class="btn btn-line" href="' . esc_url( home_url( $link ) ) . '">' . esc_html( $label ) . '</a>' : '';
	echo '</div>';
}

function fl_page_head( $title, $text = '', $before = '' ) {
	echo '<header class="page-head"><div class="wrap">' . $before . '<h1>' . esc_html( $title ) . '</h1>' . ( $text ? '<p>' . esc_html( $text ) . '</p>' : '' ) . '</div></header>'; // phpcs:ignore
}

/** Search and filter bar. Works without JavaScript. */
function fl_filters( $action, $search = false ) {
	$path = home_url( $action );
	echo '<form class="filters" method="get" action="' . esc_url( $path ) . '" data-filters>';
	if ( $search ) {
		echo '<label class="grow"><span>Search</span><input type="search" name="q" value="' . esc_attr( fl_filter_value( 'q' ) ) . '" placeholder="Topic or title"></label>';
	}
	// Offer only exams and subjects that this list really has.
	$type = array_search( trim( $action, '/' ), array( 'fl_course' => 'courses', 'fl_note' => 'notes', 'fl_test' => 'tests', 'fl_product' => 'store' ), true );
	$ids  = get_posts( array( 'post_type' => $type, 'numberposts' => -1, 'fields' => 'ids' ) );
	foreach ( array( 'exam' => array( 'fl_exam', 'Exam', 'All exams' ), 'subject' => array( 'fl_subject', 'Subject', 'All subjects' ) ) as $key => list( $tax, $label, $all ) ) {
		$terms = $ids ? get_terms( array( 'taxonomy' => $tax, 'object_ids' => $ids ) ) : array();
		if ( ! $terms || is_wp_error( $terms ) ) {
			continue;
		}
		echo '<label><span>' . esc_html( $label ) . '</span><select name="' . esc_attr( $key ) . '"><option value="">' . esc_html( $all ) . '</option>';
		foreach ( $terms as $term ) {
			echo '<option value="' . esc_attr( $term->slug ) . '"' . selected( fl_filter_value( $key ), $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
		echo '</select></label>';
	}
	echo '<button class="btn btn-navy">' . ( $search ? 'Search' : 'Show' ) . '</button>';
	if ( fl_filter_value( 'q' ) || fl_filter_value( 'exam' ) || fl_filter_value( 'subject' ) ) {
		echo '<a class="clear" href="' . esc_url( $path ) . '">Clear filters</a>';
	}
	echo '</form>';
}

function fl_pagination() {
	the_posts_pagination( array( 'mid_size' => 1, 'prev_text' => 'Previous', 'next_text' => 'Next' ) );
}

/** One list page: heading, filters, cards, empty state. */
function fl_archive( $title, $text, $path, $card, $grid, $search = false ) {
	get_header();
	fl_page_head( $title, $text );
	echo '<div class="wrap section">';
	echo fl_start_problem() ? '<p class="notice bad" role="alert">' . esc_html( fl_start_problem() ) . '</p>' : '';
	fl_filters( $path, $search );
	if ( have_posts() ) {
		echo '<div class="' . esc_attr( $grid ) . '">';
		while ( have_posts() ) {
			the_post();
			get_template_part( 'template-parts/' . $card );
		}
		echo '</div>';
		fl_pagination();
	} elseif ( fl_filter_value( 'q' ) || fl_filter_value( 'exam' ) || fl_filter_value( 'subject' ) ) {
		fl_empty( 'Nothing matches these filters', 'Try another exam or subject, or clear the filters.', $path, 'Clear filters' );
	} else {
		fl_empty( 'Nothing here yet', 'New items will appear here as soon as they are published.', '/', 'Go to the home page' );
	}
	echo '</div>';
	get_footer();
}

add_filter(
	'post_type_archive_title',
	function ( $title, $type ) {
		return 'fl_product' === $type ? 'Store' : $title;
	},
	10,
	2
);

/** The logo from Appearance > Customize, or the one that comes with the theme. Never redrawn. */
function fl_logo( $class ) {
	$id = get_theme_mod( 'custom_logo' );
	if ( $id ) {
		return wp_get_attachment_image( $id, 'large', false, array( 'class' => $class, 'alt' => 'The Fiscal Lens', 'loading' => 'eager' ) );
	}
	return '<img class="' . esc_attr( $class ) . '" src="' . esc_url( get_template_directory_uri() . '/assets/img/logo.webp' ) . '" width="720" height="241" alt="The Fiscal Lens">';
}
