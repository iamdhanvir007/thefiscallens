</main>
<footer class="site-foot">
	<div class="wrap foot-grid">
		<div>
			<?php get_template_part( 'template-parts/brand' ); ?>
			<p class="foot-social">
				<?php foreach ( fl_social() as list( $name, $url ) ) : ?>
					<a href="<?php echo esc_url( $url ); ?>" rel="noopener" target="_blank"><?php echo esc_html( $name ); ?></a>
				<?php endforeach; ?>
			</p>
		</div>
		<nav aria-label="Learn"><h2>Learn</h2><ul>
			<li><a href="<?php echo esc_url( home_url( '/courses/' ) ); ?>">Courses</a></li>
			<li><a href="<?php echo esc_url( home_url( '/notes/' ) ); ?>">Free Notes</a></li>
			<li><a href="<?php echo esc_url( home_url( '/tests/' ) ); ?>">Mock Tests</a></li>
			<?php if ( fl_doubts_open() ) : ?><li><a href="<?php echo esc_url( home_url( '/ask/' ) ); ?>">Ask a doubt</a></li><?php endif; ?>
			<li><a href="<?php echo esc_url( home_url( '/store/' ) ); ?>">Store</a></li>
		</ul></nav>
		<nav aria-label="Information"><h2>Information</h2><ul>
			<li><a href="<?php echo esc_url( home_url( '/about/' ) ); ?>">About</a></li>
			<li><a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">Contact</a></li>
			<li><a href="<?php echo esc_url( home_url( '/privacy/' ) ); ?>">Privacy Policy</a></li>
			<li><a href="<?php echo esc_url( home_url( '/terms/' ) ); ?>">Terms of Use</a></li>
			<li><a href="<?php echo esc_url( home_url( '/refund-policy/' ) ); ?>">Refund Policy</a></li>
		</ul></nav>
	</div>
	<div class="wrap foot-end"><span>© <?php echo esc_html( wp_date( 'Y' ) ); ?> The Fiscal Lens</span><span>Developed by Dhanvir Singh Thakur</span></div>
</footer>
<nav class="tabs" aria-label="Quick links">
	<?php foreach ( array( '/' => array( 'Home', 'home' ), '/courses/' => array( 'Courses', 'courses' ), '/tests/' => array( 'Tests', 'tests' ), '/notes/' => array( 'Notes', 'notes' ), '/login/' => array( 'Account', 'account' ) ) as $path => list( $label, $icon ) ) : ?>
		<a href="<?php echo esc_url( home_url( '/login/' === $path && is_user_logged_in() ? '/dashboard/' : $path ) ); ?>"<?php echo fl_is_current( $path ) ? ' aria-current="page"' : ''; ?>><?php echo fl_icon( $icon ); // phpcs:ignore ?><?php echo esc_html( $label ); ?></a>
	<?php endforeach; ?>
</nav>
<?php wp_footer(); ?>
</body>
</html>
