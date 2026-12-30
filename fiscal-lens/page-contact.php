<?php
get_header();
the_post();
fl_page_head( 'Contact' );
$status = isset( $_GET['sent'] ) ? sanitize_key( $_GET['sent'] ) : ''; // phpcs:ignore
$notes  = array(
	'yes'     => 'Your message has been sent. We will reply by email.',
	'check'   => 'Your message was not sent. Please fill in your name, a correct email address and your message.',
	'expired' => 'Your message was not sent because this page was open for too long. Please try again.',
	'limit'   => 'You have sent several messages already. Please try again in an hour.',
	'error'   => 'Your message could not be saved. Please try again, or message us on Telegram.',
);
?>
<div class="wrap section with-side">
	<div>
		<div class="prose"><?php the_content(); ?></div>
		<form id="contact-form" class="form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-busy="Sending…">
			<?php if ( isset( $notes[ $status ] ) ) : ?>
				<p class="notice <?php echo 'yes' === $status ? 'good' : 'bad'; ?>" role="status"><?php echo esc_html( $notes[ $status ] ); ?></p>
			<?php endif; ?>
			<input type="hidden" name="action" value="fl_contact"><?php wp_nonce_field( 'fl_contact', 'fl_nonce', false ); ?>
			<label>Your name<input name="fl_name" required maxlength="60" autocomplete="name"></label>
			<label>Email address<input type="email" name="fl_email" required maxlength="190" autocomplete="email"></label>
			<label>Message<textarea name="fl_message" rows="6" required maxlength="1500"></textarea></label>
			<label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
			<p class="small">We use your details only to reply. See the <a href="<?php echo esc_url( home_url( '/privacy/' ) ); ?>">Privacy Policy</a>.</p>
			<button class="btn btn-orange">Send message</button>
		</form>
	</div>
	<aside class="side"><div class="panel"><h2 class="h3">Find us online</h2><ul class="files">
		<?php foreach ( fl_social() as list( $name, $url, $handle ) ) : ?>
			<li><span><?php echo esc_html( $name ); ?><br><span class="small"><?php echo esc_html( $handle ); ?></span></span><a class="btn btn-line btn-small" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">Open<span class="sr"> <?php echo esc_html( $name ); ?></span></a></li>
		<?php endforeach; ?>
	</ul></div></aside>
</div>
<?php get_footer();
