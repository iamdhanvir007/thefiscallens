<!doctype html>
<html <?php language_attributes(); ?> class="no-js">
<head>
<script>document.documentElement.className="js"</script>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main">Skip to content</a>
<header class="site-head">
	<div class="wrap">
		<?php get_template_part( 'template-parts/brand' ); ?>
		<button class="menu-btn" type="button" aria-expanded="false" aria-controls="site-menu"><?php echo fl_icon( 'menu' ); // phpcs:ignore ?><span>Menu</span></button>
		<nav id="site-menu" class="site-menu" aria-label="Main">
			<?php wp_nav_menu( array( 'theme_location' => 'primary', 'container' => false, 'fallback_cb' => 'fl_menu_fallback', 'depth' => 1 ) ); ?>
			<a class="btn btn-orange btn-small" href="<?php echo esc_url( home_url( is_user_logged_in() ? '/dashboard/' : '/login/' ) ); ?>"><?php echo is_user_logged_in() ? 'My dashboard' : 'Student login'; ?></a>
		</nav>
	</div>
</header>
<main id="main">
