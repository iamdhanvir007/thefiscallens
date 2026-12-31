<?php
get_header();
the_post();
fl_page_head( fl_title(), fl_meta( 'fl_kind' ), '<a class="back" href="' . esc_url( home_url( '/store/' ) ) . '">Store</a>' );
?>
<div class="wrap section product-page">
	<div class="product-top"><?php if ( has_post_thumbnail() ) { the_post_thumbnail( 'large' ); } else { echo '<span class="cover-empty">Cover image<br>to be added</span>'; } ?></div>
	<div>
		<?php if ( 'paid' !== fl_product_state( get_the_ID() )['state'] ) { echo '<p class="tags">' . fl_access_tag() . '</p>'; } // phpcs:ignore ?>
		<div class="prose"><?php if ( get_the_content() ) { the_content(); } else { echo '<p>Details about this item will be added soon.</p>'; } ?></div>
		<?php
		$id    = get_the_ID();
		$state = fl_product_state( $id )['state'];
		$file  = fl_product_file( $id );
		$about = $file ? strtoupper( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) . ' file, ' . size_format( $file['size'] ) : '';
		if ( $file && ( 'free' === $state || fl_owns( get_current_user_id(), $id ) ) ) :
			?>
			<div class="buy panel">
				<p><strong><?php echo 'free' === $state ? 'Free download' : 'You bought this item'; ?></strong><br><?php echo esc_html( $about ); ?></p>
				<a class="btn btn-orange" rel="nofollow" href="<?php echo esc_url( fl_get_url( $id ) ); ?>">Download</a>
			</div>
		<?php elseif ( 'paid' === $state ) : ?>
			<div class="buy panel" data-buy="<?php echo (int) $id; ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'fl_buy' ) ); ?>" data-done="<?php echo esc_url( add_query_arg( 'show', 'purchases', home_url( '/dashboard/' ) ) ); ?>">
				<p class="test-note"><strong>Test mode.</strong> No real money is taken. Only test buyers can see this price.</p>
				<p class="price"><?php echo esc_html( fl_rupees( fl_price( $id ) ) ); ?></p>
				<p><?php echo esc_html( $about ); ?>. This is a digital file, not a printed book. After you pay, download it from Purchases in your dashboard.</p>
				<?php $ways = fl_ready_gateways(); ?>
				<fieldset class="ways js-only"><legend>Pay with</legend>
					<?php foreach ( $ways as $i => $way ) : ?>
						<label><input type="radio" name="gateway" value="<?php echo esc_attr( $way ); ?>" <?php checked( 0, $i ); ?>> <?php echo esc_html( fl_gateway_name( $way ) ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<?php if ( in_array( 'payu', $ways, true ) ) : ?>
					<p class="field" data-phone hidden><label for="pay-phone">Mobile number</label><input id="pay-phone" type="tel" inputmode="numeric" autocomplete="tel" maxlength="16"><span class="small">PayU asks for this. We do not save it.</span></p>
				<?php endif; ?>
				<button class="btn btn-orange js-only" type="button">Buy now</button>
				<p class="no-js-only">Please turn on JavaScript in your browser to pay.</p>
				<p class="notice bad" role="alert" data-note hidden></p>
				<p class="small">Your payment is handled by the company you choose. Read the <a href="<?php echo esc_url( home_url( '/refund-policy/' ) ); ?>">Refund Policy</a> and <a href="<?php echo esc_url( home_url( '/terms/' ) ); ?>">Terms</a> before you pay.</p>
			</div>
		<?php endif; ?>
		<a class="btn btn-line" href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">Ask about this item</a>
	</div>
</div>
<?php get_footer();
