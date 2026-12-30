<section class="community" aria-labelledby="community-title">
	<div class="wrap">
		<div class="community-head">
			<?php echo fl_logo( 'community-logo' ); // phpcs:ignore ?>
			<h2 id="community-title">Join the <span>Fiscal Lens</span> community</h2>
			<p>Scan a code with your phone camera, or tap a button. Learn economics, economy and policy the simple way, together with other students.</p>
		</div>
		<div class="grid-3">
			<?php foreach ( fl_social() as $key => list( $name, $url, $handle, $text, $button ) ) : ?>
				<div class="qr-card">
					<div class="qr-top qr-<?php echo esc_attr( $key ); ?>"><?php echo fl_icon( $key ); // phpcs:ignore ?><div><h3><?php echo esc_html( $name ); ?></h3><p><?php echo esc_html( $handle ); ?></p></div></div>
					<div class="qr-body">
						<img src="<?php echo esc_url( get_template_directory_uri() . "/assets/qr/$key.webp" ); ?>" width="200" height="200" loading="lazy" alt="QR code for The Fiscal Lens on <?php echo esc_attr( $name ); ?>">
						<p><?php echo esc_html( $text ); ?></p>
						<a class="btn btn-orange btn-small" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $button ); ?></a>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</section>
