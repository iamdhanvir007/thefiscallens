<?php
/** Admin pages: orders and payment settings. */
defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'fiscal-lens', 'Orders', 'Orders', 'manage_options', 'fl-orders', 'fl_orders_page', 4 );
		add_submenu_page( 'fiscal-lens', 'Payments', 'Payments', 'manage_options', 'fl-payments', 'fl_payments_page' );
	},
	24
);

/** Tell you what a Free or Paid item still needs. */
add_action(
	'save_post',
	function ( $id, $post ) {
		if ( 'fl_product' !== $post->post_type || ! isset( $_POST['fl_nonce'], $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== $id || 'publish' !== $post->post_status ) { // phpcs:ignore
			if ( ! empty( $GLOBALS['fl_file_problem'] ) && 'fl_product' === $post->post_type ) {
				fl_flash( array( $GLOBALS['fl_file_problem'] ) );
			}
			return;
		}
		$need = fl_product_state( $id )['need'];
		$text = array_filter( array( isset( $GLOBALS['fl_file_problem'] ) ? $GLOBALS['fl_file_problem'] : '' ) );
		if ( $need ) {
			$text = array_merge( $text, array( 'Students see "Coming Soon" on this item until you do this:' ), $need );
		}
		if ( $text ) {
			fl_flash( $text );
		}
	},
	50,
	2
);

function fl_order_status_name( $status ) {
	return array( 'created' => 'Not paid', 'confirming' => 'Being confirmed', 'paid' => 'Paid', 'refunded' => 'Refunded' )[ $status ] ?? $status;
}

function fl_orders_page() {
	global $wpdb;
	$table  = fl_orders_table();
	$get    = function ( $key ) {
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore
	};
	$status = in_array( $get( 'status' ), array( 'created', 'confirming', 'paid', 'refunded', 'all' ), true ) ? $get( 'status' ) : 'paid';
	$search = trim( $get( 's' ) );
	$page   = max( 1, absint( $get( 'paged' ) ) );
	$where  = array( '1=1' );
	if ( 'all' !== $status ) {
		$where[] = $wpdb->prepare( 'o.status = %s', $status );
	}
	if ( '' !== $search ) {
		$like    = '%' . $wpdb->esc_like( $search ) . '%';
		$where[] = $wpdb->prepare( '(u.user_email LIKE %s OR u.display_name LIKE %s OR o.title LIKE %s OR o.ref = %s OR o.payment = %s)', $like, $like, $like, $search, $search );
	}
	$from  = "FROM $table o LEFT JOIN $wpdb->users u ON u.ID = o.user_id WHERE " . implode( ' AND ', $where );
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) $from" ); // phpcs:ignore
	$rows  = $wpdb->get_results( "SELECT o.*, u.user_email, u.display_name, (SELECT COUNT(*) FROM $table x WHERE x.user_id = o.user_id AND x.user_id > 0 AND x.product_id = o.product_id AND x.mode = o.mode AND x.status = 'paid') AS times $from ORDER BY o.id DESC LIMIT 30 OFFSET " . 30 * ( $page - 1 ) ); // phpcs:ignore
	$sums  = $wpdb->get_results( "SELECT status, COUNT(*) AS n, SUM(amount) AS money FROM $table WHERE mode = 'test' GROUP BY status", OBJECT_K ); // phpcs:ignore

	echo '<div class="wrap fl-wrap"><h1>Orders</h1><div class="notice notice-info inline"><p><strong>Test mode.</strong> These are practice orders. No real money moves.</p></div>';
	echo '<div class="fl-tiles">';
	foreach ( array( 'paid', 'confirming', 'refunded', 'created', 'all' ) as $key ) {
		$n = 'all' === $key ? array_sum( wp_list_pluck( $sums, 'n' ) ) : ( isset( $sums[ $key ] ) ? $sums[ $key ]->n : 0 );
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=fl-orders&status=' . $key ) ) . '"' . ( $key === $status ? ' aria-current="page"' : '' ) . '><b>' . (int) $n . '</b>' . esc_html( 'all' === $key ? 'All orders' : fl_order_status_name( $key ) ) . ( 'paid' === $key && $n ? '<br><small>' . esc_html( fl_rupees( (int) $sums['paid']->money ) ) . ' of test money</small>' : '' ) . '</a>';
	}
	echo '</div><form method="get"><input type="hidden" name="page" value="fl-orders"><input type="hidden" name="status" value="all"><p class="search-box"><label class="screen-reader-text" for="fl-s">Search orders</label><input type="search" id="fl-s" name="s" value="' . esc_attr( $search ) . '" placeholder="Name, email, item or payment ID"><button class="button">Search</button></p></form>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">Date</th><th scope="col">Student</th><th scope="col">Item</th><th scope="col">Amount</th><th scope="col">Status</th><th scope="col">Paid with</th><th scope="col">Actions</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( wp_date( 'j M Y, g:i a', (int) ( $r->paid ? $r->paid : $r->created ) ) ) . '</td><td>' . ( $r->user_email ? esc_html( $r->display_name ) . '<br>' . esc_html( $r->user_email ) : 'Deleted account' ) . '</td><td>' . esc_html( $r->title ) . '</td><td>' . esc_html( fl_rupees( (int) $r->amount ) ) . '</td><td>' . esc_html( fl_order_status_name( $r->status ) ) . ( 'paid' === $r->status && $r->times > 1 ? '<br><strong class="fl-bad">Paid twice. Refund one.</strong>' : '' ) . '</td><td>' . esc_html( fl_gateway_name( $r->gateway ) ) . '<br><code>' . esc_html( $r->payment ? $r->payment : $r->ref ) . '</code></td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="fl_check_order"><input type="hidden" name="order" value="' . (int) $r->id . '">';
		wp_nonce_field( 'fl_check_order', '_wpnonce', false );
		echo '<button class="button">Check again</button>' . ( 'paid' === $r->status ? ' <button class="button-link" name="refunded" value="1" onclick="return confirm(\'Have you already refunded this payment? The student will lose the download.\')">Mark as refunded</button>' : '' ) . '</form></td></tr>';
	}
	if ( ! $rows ) {
		echo '<tr><td colspan="7">No orders here.</td></tr>';
	}
	echo '</tbody></table>';
	$links = paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $page, 'total' => max( 1, (int) ceil( $total / 30 ) ) ) );
	echo $links ? '<div class="tablenav"><div class="tablenav-pages">' . $links . '</div></div>' : ''; // phpcs:ignore
	echo '<p>To give a refund, open the payment in your Razorpay, PhonePe or PayU dashboard and refund the full amount there. Then press "Mark as refunded" here. The student can no longer download the item. This page never moves money.</p></div>';
}

add_action(
	'admin_post_fl_check_order',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fl_check_order' );
		$order  = fl_get_order( 'id', absint( fl_posted( 'order' ) ) );
		if ( $order && 'paid' === $order->status && fl_posted( 'refunded' ) ) {
			$status = fl_apply( $order, array( 'status' => 'refunded', 'payment' => $order->payment, 'amount' => (int) $order->amount ) );
		} else {
			$status = $order ? fl_sync_order( $order ) : new WP_Error( 'x', 'This order was not found.' );
		}
		fl_flash( array( is_wp_error( $status ) ? $status->get_error_message() : 'This order is now: ' . fl_order_status_name( $status ) . '.' ), is_wp_error( $status ) ? 'error' : 'success' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=fl-orders' ) );
		exit;
	}
);

add_action(
	'admin_post_fl_payments',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fl_payments' );
		$back = function ( $lines, $kind = 'error' ) {
			fl_flash( $lines, $kind );
			wp_safe_redirect( admin_url( 'admin.php?page=fl-payments' ) );
			exit;
		};
		if ( 'testers' === fl_posted( 'part' ) ) {
			$bad  = array();
			$good = array();
			foreach ( preg_split( '/[\s,;]+/', strtolower( fl_posted( 'testers' ) ), -1, PREG_SPLIT_NO_EMPTY ) as $email ) {
				is_email( $email ) ? $good[] = $email : $bad[] = $email;
			}
			update_option( 'fl_testers', array_slice( array_values( array_unique( $good ) ), 0, 20 ), false );
			$bad ? $back( array( 'These are not correct email addresses: ' . implode( ', ', $bad ) ) ) : $back( array( 'Test students are saved.' ), 'success' );
		}
		$gateway = fl_posted( 'part' );
		$all     = fl_gateways();
		if ( ! isset( $all[ $gateway ] ) || fl_gateway_fixed( $gateway ) ) {
			$back( array( 'These keys cannot be changed here.' ) );
		}
		$name = $all[ $gateway ]['name'];
		$old  = array();
		foreach ( $all[ $gateway ]['keys'] as $key => $about ) {
			$old[ $key ] = (string) get_option( "fl_pay_{$gateway}_$key", '' );
		}
		$put = function ( $values ) use ( $gateway ) {
			foreach ( $values as $key => $value ) {
				update_option( "fl_pay_{$gateway}_$key", $value, false );
			}
			if ( 'phonepe' === $gateway ) {
				delete_transient( 'fl_phonepe_token' );
			}
		};
		if ( fl_posted( 'remove' ) ) {
			$put( array_map( '__return_empty_string', $old ) );
			$back( array( "The $name keys are removed." ), 'success' );
		}
		$new = array();
		foreach ( $all[ $gateway ]['keys'] as $key => $about ) {
			$new[ $key ] = sanitize_text_field( fl_posted( 'key_' . $key ) );
			if ( 'secret' === $key && '' === $new[ $key ] && $new['id'] === $old['id'] ) {
				$new[ $key ] = $old[ $key ];
			}
			if ( '' === $new[ $key ] ) {
				$back( array( 'Please add the ' . $about[0] . '.' ) );
			}
		}
		if ( 'razorpay' === $gateway && ! preg_match( '/^rzp_test_[A-Za-z0-9]+$/', $new['id'] ) ) {
			$back( array( 0 === strpos( $new['id'], 'rzp_live_' ) ? 'This is a live key. Real payments are locked until you approve going live. Please use the test key, which starts with rzp_test_.' : 'The Key ID is not correct. It starts with rzp_test_' ) );
		}
		$put( $new );
		$try = fl_gateway_try( $gateway );
		if ( is_wp_error( $try ) && 'fl_auth' === $try->get_error_code() ) {
			$put( $old );
			$back( array( "$name did not accept these keys, so they were not saved. Please copy the test keys again." ) );
		}
		if ( is_wp_error( $try ) ) {
			$back( array( 'The keys are saved, but they could not be tested. ' . $try->get_error_message() ) );
		}
		delete_option( 'fl_pay_error' );
		$back( array( "The $name test keys work." ), 'success' );
	}
);

/** What to do in each company's dashboard. */
function fl_payment_steps( $gateway ) {
	$steps = array(
		'razorpay' => array( 'Open the <a href="https://dashboard.razorpay.com/" target="_blank" rel="noopener">Razorpay dashboard</a> and make a free account.', 'Turn on <strong>Test Mode</strong>.', 'Open <strong>Account &amp; Settings</strong>, then <strong>API Keys</strong>, and make a test key.' ),
		'phonepe'  => array( 'Make a <a href="https://business.phonepe.com/" target="_blank" rel="noopener">PhonePe Business</a> account and ask for Payment Gateway test (sandbox) access.', 'Open <strong>Developer Settings</strong> in its dashboard.', 'Copy the test Client ID, Client Secret and Client Version.' ),
		'payu'     => array( 'Make a free account on <a href="https://payu.in/" target="_blank" rel="noopener">PayU</a> and open its dashboard.', 'Turn on <strong>Test Mode</strong>.', 'Open the developer settings and copy the test Merchant Key and Salt.' ),
	);
	return '<ol class="fl-steps"><li>' . implode( '</li><li>', $steps[ $gateway ] ) . '</li><li>Paste them below. Never share the secret or salt with anyone.</li></ol>';
}

function fl_payments_page() {
	$form = function ( $part ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" autocomplete="off"><input type="hidden" name="action" value="fl_payments"><input type="hidden" name="part" value="' . esc_attr( $part ) . '">';
		wp_nonce_field( 'fl_payments' );
	};
	$copy = function ( $label, $value ) {
		echo '<input type="text" readonly class="regular-text code" aria-label="' . esc_attr( $label ) . '" value="' . esc_attr( $value ) . '" onfocus="this.select()">';
	};
	$open = fl_private_is_open();
	$last = get_option( 'fl_pay_error' );
	echo '<div class="wrap fl-wrap"><h1>Payments</h1><div class="notice notice-info inline"><p><strong>Test mode.</strong> No real money moves. Real payments are locked until you approve going live. Only you and the test students below can buy.</p></div>';
	if ( $last ) {
		echo '<div class="notice notice-warning inline"><p>Last problem: ' . esc_html( $last ) . '</p></div>';
	}
	if ( true === $open ) {
		echo '<div class="notice notice-error inline"><p><strong>Do not add paid files yet.</strong> The private folder can be opened from the internet on this hosting. Ask your hosting company to block the folder <code>' . esc_html( basename( fl_private_dir() ) ) . '</code>, or set FL_PRIVATE_DIR in wp-config.php.</p></div>';
	}
	echo '<h2>1. Payment companies</h2><p>Add one, two or all three. Students choose from the ones you add.</p>';
	foreach ( fl_gateways() as $gateway => $about ) {
		$ready = fl_gateway_ready( $gateway );
		echo '<details class="fl-panel"' . ( $ready ? '' : ' open' ) . '><summary><strong>' . esc_html( $about['name'] ) . '</strong>: ' . ( $ready ? 'test keys saved' : 'not added yet' ) . '</summary>' . fl_payment_steps( $gateway ); // phpcs:ignore
		if ( fl_gateway_fixed( $gateway ) ) {
			echo '<p>These keys are set in wp-config.php, so they cannot be changed here.</p></details>';
			continue;
		}
		$form( $gateway );
		foreach ( $about['keys'] as $key => $label ) {
			$name  = "{$gateway}_$key";
			$saved = (string) get_option( "fl_pay_$name", '' );
			echo '<p class="fl-field"><label for="' . esc_attr( $name ) . '">' . esc_html( $label[0] ) . '</label><input class="regular-text code" id="' . esc_attr( $name ) . '" name="key_' . esc_attr( $key ) . '" ' . ( 'secret' === $key ? 'type="password" autocomplete="new-password" placeholder="' . ( $saved ? 'Saved. Leave empty to keep it.' : '' ) . '"' : 'type="text" value="' . esc_attr( $saved ) . '"' ) . '></p>';
		}
		echo '<p><button class="button button-primary">Save and test the keys</button> ' . ( $ready ? '<button class="button" name="remove" value="1">Remove the keys</button>' : '' ) . '</p></form></details>';
	}
	echo '<h2>2. Test students</h2>';
	echo '<div class="fl-panel">';
	$form( 'testers' );
	echo '<p class="fl-field"><label for="testers">Email addresses that can buy in test mode, one on each line</label><textarea id="testers" name="testers" rows="3">' . esc_textarea( implode( "\n", (array) get_option( 'fl_testers', array() ) ) ) . '</textarea></p><p class="description">A test student can get your paid files without paying real money, so add only people you trust. Everyone else sees "Coming Soon".</p><p><button class="button button-primary">Save test students</button></p></form></div>';
	echo '<h2>3. Webhooks (you can add these later)</h2><p>A webhook lets a payment company tell your website about a payment, even if the student closes the browser. Free hosting such as InfinityFree blocks webhooks. Your website also asks the company when a student opens Purchases, so buying works without them.</p>';
	$hooks = array(
		'razorpay' => array( 'Secret' => fl_hook_secret( 'razorpay' ), 'Events' => 'payment.authorized, payment.captured, order.paid, refund.processed' ),
		'phonepe'  => array( 'Username' => fl_hook_secret( 'phonepe_user' ), 'Password' => fl_hook_secret( 'phonepe_pass' ), 'Events' => 'checkout.order.completed, checkout.order.failed, pg.refund.completed' ),
		'payu'     => array( 'Events' => 'Successful and failed payments' ),
	);
	foreach ( $hooks as $gateway => $rows ) {
		$seen = (int) get_option( 'fl_hook_seen_' . $gateway );
		$name = fl_gateway_name( $gateway );
		echo '<details class="fl-panel"><summary><strong>' . esc_html( $name ) . '</strong>: ' . ( $seen ? 'last message ' . esc_html( wp_date( 'j M Y, g:i a', $seen ) ) : 'no message yet' ) . '</summary><p>Copy these into the webhook settings of the ' . esc_html( $name ) . ' dashboard, in test mode.</p><table class="form-table fl-hook">';
		foreach ( array( 'URL' => rest_url( 'fiscal-lens/v1/' . $gateway ) ) + $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
			if ( 'Events' === $label ) {
				echo esc_html( $value );
			} else {
				$copy( "$name $label", $value );
			}
			echo '</td></tr>';
		}
		echo '</table></details>';
	}
	echo '<h2>Private files</h2><p>' . ( false === $open ? 'The private folder is closed to the internet.' : ( null === $open ? 'The private folder could not be checked. Please ask your hosting company if .htaccess files work on your plan.' : 'The private folder is open. See the warning above.' ) ) . '</p></div>';
}
