<?php
/** What Google, WhatsApp and other websites see. Steps aside if you install an SEO plugin. */
defined( 'ABSPATH' ) || exit;

function fl_other_seo() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
}

/** Unfinished content stays out of Google until you replace it. */
function fl_unfinished( $post ) {
	$text = $post->post_title . $post->post_content;
	return get_post_meta( $post->ID, 'fl_placeholder', true ) || false !== strpos( $text, '[PLACEHOLDER]' ) || false !== strpos( $text, '[DRAFT]' ) || false !== strpos( $text, '[TO CONFIRM]' );
}
function fl_private_pages() {
	return array( 'login', 'dashboard', 'my-test', 'ask' );
}
function fl_hide_from_google() {
	if ( is_search() || is_404() || is_attachment() || is_page( fl_private_pages() ) || is_category() || is_tag() || is_date() ) {
		return true;
	}
	if ( is_front_page() || is_home() ) {
		return false;
	}
	if ( is_singular() ) {
		return post_password_required() || fl_unfinished( get_queried_object() );
	}
	foreach ( array( 'exam', 'subject', 'q' ) as $key ) { // Filtered lists repeat the full list.
		if ( ! empty( $_GET[ $key ] ) ) { // phpcs:ignore
			return true;
		}
	}
	return false;
}
add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( ! fl_other_seo() && fl_hide_from_google() ) {
			unset( $robots['max-image-preview'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);

/* ---------- Sitemap: the list of pages for Google ---------- */

add_filter(
	'wp_sitemaps_add_provider',
	function ( $provider, $name ) {
		return in_array( $name, array( 'users', 'taxonomies' ), true ) ? false : $provider;
	},
	10,
	2
);
add_filter(
	'wp_sitemaps_posts_query_args',
	function ( $args, $type ) {
		$skip = array();
		foreach ( get_posts( array( 'post_type' => $type, 'numberposts' => -1 ) ) as $post ) {
			if ( fl_unfinished( $post ) || '' !== $post->post_password || ( 'page' === $type && in_array( $post->post_name, fl_private_pages(), true ) ) ) {
				$skip[] = $post->ID;
			}
		}
		$args['post__not_in'] = array_diff( $skip, array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) );
		return $args;
	},
	10,
	2
);
add_filter(
	'wp_sitemaps_posts_entry',
	function ( $entry, $post ) {
		$entry['lastmod'] = get_post_modified_time( DATE_W3C, true, $post );
		return $entry;
	},
	10,
	2
);
/** WordPress leaves the list pages (Courses, Free Notes, Mock Tests, Store) out, so they are added here. */
add_action(
	'init',
	function () {
		if ( ! class_exists( 'WP_Sitemaps_Provider' ) ) {
			return;
		}
		wp_register_sitemap_provider(
			'lists',
			new class() extends WP_Sitemaps_Provider {
				public function __construct() {
					$this->name        = 'lists';
					$this->object_type = 'lists';
				}
				public function get_url_list( $page_num, $object_subtype = '' ) {
					$list = array();
					foreach ( array( 'fl_course', 'fl_note', 'fl_test', 'fl_product' ) as $type ) {
						$list[] = array( 'loc' => get_post_type_archive_link( $type ) );
					}
					return $list;
				}
				public function get_max_num_pages( $object_subtype = '' ) {
					return 1;
				}
			}
		);
	},
	20
);

/* ---------- Description, sharing picture and structured data ---------- */

function fl_list_texts() {
	return array(
		'fl_course'  => 'Day-wise economics and exam courses in simple English for Class 9–12, JKSSB and UGC NET students.',
		'fl_note'    => 'Free economics and exam notes to read online or save as PDF.',
		'fl_test'    => 'Mock tests with a timer, scores and explanations for JKSSB and other exams.',
		'fl_product' => 'Books, PDF notes and study material from The Fiscal Lens.',
	);
}
function fl_short_text( $html, $length = 155 ) {
	$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( preg_replace( '#</(p|h[1-6]|li)>#i', ' ', $html ) ) ), ENT_QUOTES, 'UTF-8' ) ) );
	if ( mb_strlen( $text ) <= $length ) {
		return $text;
	}
	return rtrim( preg_replace( '/\s+\S*$/u', '', mb_substr( $text, 0, $length ) ), ' ,;:.' ) . '…';
}
function fl_page_description() {
	if ( is_front_page() ) {
		return fl_short_text( function_exists( 'fl_text' ) ? fl_text( 'fl_hero_text' ) : get_bloginfo( 'description' ) );
	}
	if ( is_home() ) {
		return 'Simple articles on economics, the economy and policy from The Fiscal Lens.';
	}
	if ( is_post_type_archive() ) {
		$lists = fl_list_texts();
		return $lists[ get_queried_object()->name ] ?? '';
	}
	if ( ! is_singular() ) {
		return '';
	}
	$post = get_queried_object();
	$text = fl_short_text( $post->post_excerpt ? $post->post_excerpt : $post->post_content );
	if ( '' !== $text ) {
		return $text;
	}
	$kinds = array( 'fl_course' => 'Course', 'fl_lesson' => 'Lesson', 'fl_note' => 'Free notes', 'fl_test' => 'Mock test', 'fl_product' => 'Study material' );
	return ( isset( $kinds[ $post->post_type ] ) ? $kinds[ $post->post_type ] . ': ' : '' ) . html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) . '. The Fiscal Lens teaches economics, the economy and policy in simple English.';
}
function fl_page_address() {
	if ( is_singular() ) {
		return wp_get_canonical_url();
	}
	$url = is_home() ? get_permalink( get_option( 'page_for_posts' ) ) : ( is_post_type_archive() ? get_post_type_archive_link( get_queried_object()->name ) : '' );
	return $url && is_paged() ? get_pagenum_link( get_query_var( 'paged' ), false ) : $url;
}
/** Picture, width and height. Your own cover first, then the video picture, then the logo picture. */
function fl_share_picture() {
	if ( is_singular() ) {
		$id    = get_queried_object_id();
		$image = has_post_thumbnail( $id ) ? wp_get_attachment_image_src( get_post_thumbnail_id( $id ), 'large' ) : null;
		if ( $image ) {
			return array( $image[0], $image[1], $image[2] );
		}
		if ( 'fl_lesson' === get_post_type( $id ) && function_exists( 'fl_youtube_id' ) && fl_youtube_id( get_post_meta( $id, 'fl_youtube', true ) ) ) {
			return array( 'https://i.ytimg.com/vi/' . fl_youtube_id( get_post_meta( $id, 'fl_youtube', true ) ) . '/hqdefault.jpg', 480, 360 );
		}
	}
	return array( plugins_url( 'assets/share.png', __DIR__ ), 1200, 630 );
}

/** Facts for Google. Only what is really on the page: no ratings, prices or student numbers. */
function fl_structured_data() {
	$home = home_url( '/' );
	$org  = array( '@type' => 'EducationalOrganization', '@id' => $home . '#org', 'name' => 'The Fiscal Lens', 'url' => $home, 'logo' => get_template_directory_uri() . '/assets/img/icon.png' );
	if ( function_exists( 'fl_social' ) ) {
		$org['sameAs'] = array_values( wp_list_pluck( fl_social(), 1 ) );
	}
	if ( is_front_page() ) {
		return array( $org, array( '@type' => 'WebSite', 'name' => 'The Fiscal Lens', 'url' => $home, 'publisher' => array( '@id' => $home . '#org' ) ) );
	}
	if ( ! is_singular() ) {
		return array();
	}
	$post  = get_queried_object();
	$name  = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	$url   = get_permalink( $post );
	$trail = array( array( 'Home', $home ) );
	$data  = array();
	if ( 'fl_lesson' === $post->post_type ) {
		$course = (int) get_post_meta( $post->ID, 'fl_course', true );
		$trail[] = array( 'Courses', get_post_type_archive_link( 'fl_course' ) );
		if ( $course && 'publish' === get_post_status( $course ) ) {
			$trail[] = array( html_entity_decode( get_the_title( $course ), ENT_QUOTES, 'UTF-8' ), get_permalink( $course ) );
		}
		$data[] = array( '@type' => 'LearningResource', 'name' => $name, 'url' => $url, 'description' => fl_page_description(), 'learningResourceType' => 'Lesson', 'provider' => $org );
	} elseif ( get_post_type_archive_link( $post->post_type ) && 'post' !== $post->post_type ) {
		$trail[] = array( get_post_type_object( $post->post_type )->labels->name, get_post_type_archive_link( $post->post_type ) );
		if ( 'fl_course' === $post->post_type ) {
			$data[] = array( '@type' => 'Course', 'name' => $name, 'url' => $url, 'description' => fl_page_description(), 'provider' => $org );
		}
	} elseif ( 'post' === $post->post_type ) {
		$trail[] = array( 'Blog', get_permalink( get_option( 'page_for_posts' ) ) );
		$data[]  = array( '@type' => 'BlogPosting', 'headline' => $name, 'url' => $url, 'datePublished' => get_the_date( DATE_W3C, $post ), 'dateModified' => get_the_modified_date( DATE_W3C, $post ), 'image' => fl_share_picture()[0], 'author' => $org, 'publisher' => $org );
	}
	$trail[] = array( $name, $url );
	$items   = array();
	foreach ( $trail as $i => list( $label, $link ) ) {
		$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $label, 'item' => $link );
	}
	$data[] = array( '@type' => 'BreadcrumbList', 'itemListElement' => $items );
	return $data;
}

add_action(
	'wp_head',
	function () {
		$code = (string) get_option( 'fl_google_verify', '' );
		if ( '' !== $code && is_front_page() ) {
			echo '<meta name="google-site-verification" content="' . esc_attr( $code ) . '">' . "\n";
		}
		if ( fl_other_seo() || is_404() || is_search() || ( is_singular() && post_password_required() ) ) {
			return;
		}
		$text = fl_page_description();
		$url  = fl_page_address();
		if ( ! $url ) {
			return;
		}
		if ( ! is_singular() ) { // WordPress adds this line itself on single pages.
			echo '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
		}
		list( $image, $width, $height ) = fl_share_picture();
		$title = is_front_page() ? 'The Fiscal Lens: ' . html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' ) : trim( str_replace( '[PLACEHOLDER]', '', html_entity_decode( is_singular() ? get_the_title( get_queried_object_id() ) : ( is_home() ? 'Blog' : post_type_archive_title( '', false ) ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' !== $text && ! fl_hide_from_google() ) {
			echo '<meta name="description" content="' . esc_attr( $text ) . '">' . "\n";
		}
		$tags = array( 'og:site_name' => 'The Fiscal Lens', 'og:type' => is_singular( 'post' ) ? 'article' : 'website', 'og:title' => $title, 'og:url' => $url, 'og:image' => $image, 'og:image:width' => $width, 'og:image:height' => $height, 'og:locale' => 'en_IN' );
		if ( ! is_singular() || ! fl_unfinished( get_queried_object() ) ) {
			$tags['og:description'] = $text;
		}
		foreach ( $tags as $key => $value ) {
			echo '<meta property="' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n";
		}
		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
		$data = fl_hide_from_google() ? array() : fl_structured_data();
		if ( $data ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $data ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n"; // phpcs:ignore
		}
	},
	5
);
