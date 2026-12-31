<?php
/**
 * Selling digital files with Razorpay, PhonePe or PayU.
 * Prices come only from the database. An item opens only after the payment
 * company itself confirms the payment, never because a browser says so.
 * Real payments are locked: only the test systems are used.
 */
defined( 'ABSPATH' ) || exit;

function fl_orders_table() {
	global $wpdb;
	return $wpdb->prefix . 'fl_orders';
}

/** Amounts are in paise. Status: created, confirming, paid, refunded. */
function fl_orders_sql() {
	global $wpdb;
	return 'CREATE TABLE ' . fl_orders_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  title varchar(200) NOT NULL DEFAULT '',
  amount int(10) unsigned NOT NULL,
  mode varchar(4) NOT NULL DEFAULT 'test',
  gateway varchar(10) NOT NULL,
  key_id varchar(100) NOT NULL DEFAULT '',
  ref varchar(64) NOT NULL,
  payment varchar(64) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'created',
  created int(10) unsigned NOT NULL,
  paid int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY ref (ref),
  KEY user_product (user_id,product_id),
  KEY product (product_id)
) {$wpdb->get_charset_collate()};";
}

/* ---------- Settings ---------- */

/** Always "test" until real payments are approved and built in. */
function fl_pay_mode() {
	return 'test';
}
/** Test payments are not real money, so only administrators and chosen test students can buy. */
function fl_pay_tester( $user_id = 0 ) {
	$user = get_userdata( $user_id ? $user_id : get_current_user_id() );
	return $user && ( user_can( $user, 'manage_options' ) || in_array( strtolower( $user->user_email ), (array) get_option( 'fl_testers', array() ), true ) );
}

/** 19900 => "₹199", 19950 => "₹199.50" */
function fl_rupees( $paise ) {
	return '₹' . number_format( $paise / 100, $paise % 100 ? 2 : 0 );
}
/** The price you set, in paise. Items marked "never sell" have none. */
function fl_price( $id ) {
	return '1' === get_post_meta( $id, 'fl_no_price', true ) ? 0 : (int) round( 100 * (float) get_post_meta( $id, 'fl_price', true ) );
}

/** What a visitor can do with an item: free, paid or soon. "need" says what is missing. */
function fl_product_state( $id ) {
	$access = get_post_meta( $id, 'fl_access', true );
	$need   = array();
	if ( 'free' !== $access && 'paid' !== $access ) {
		return array( 'state' => 'soon', 'need' => $need );
	}
	if ( ! fl_product_file( $id ) ) {
		$need[] = 'Add the file.';
	}
	if ( 'paid' === $access ) {
		if ( fl_price( $id ) < 100 ) {
			$need[] = 'Set a price of at least ₹1.';
		}
		if ( ! fl_ready_gateways() ) {
			$need[] = 'Add test keys for Razorpay, PhonePe or PayU in Fiscal Lens > Payments.';
		}
	}
	$open = ! $need && 'publish' === get_post_status( $id ) && ( 'free' === $access || fl_pay_tester() );
	return array( 'state' => $open ? $access : 'soon', 'need' => $need );
}

/* ---------- Orders ---------- */

function fl_get_order( $where, $value ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . fl_orders_table() . ' WHERE ' . ( 'id' === $where ? 'id' : 'ref' ) . ' = %s', $value ) ); // phpcs:ignore
}
function fl_orders( $user_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . fl_orders_table() . ' WHERE user_id = %d AND mode = %s ORDER BY id DESC LIMIT 200', $user_id, fl_pay_mode() ) ); // phpcs:ignore
}
/** Test purchases stop counting when the store changes to real payments. */
function fl_owns( $user_id, $product_id ) {
	global $wpdb;
	return $user_id && (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . fl_orders_table() . " WHERE user_id = %d AND product_id = %d AND mode = %s AND status = 'paid' LIMIT 1", $user_id, $product_id, fl_pay_mode() ) ); // phpcs:ignore
}
function fl_product_sold( $product_id ) {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . fl_orders_table() . " WHERE product_id = %d AND status = 'paid' LIMIT 1", $product_id ) ); // phpcs:ignore
}

/** Payment records stay for your accounts, without the student. */
add_action(
	'deleted_user',
	function ( $id ) {
		global $wpdb;
		$wpdb->delete( fl_orders_table(), array( 'user_id' => $id, 'status' => 'created' ) );
		$wpdb->update( fl_orders_table(), array( 'user_id' => 0 ), array( 'user_id' => $id ) );
	}
);

/* ---------- Checking payments ---------- */

/** Use what the payment company told us. The amount must match our order. Returns the order's status now. */
function fl_apply( $order, $facts ) {
	global $wpdb;
	$table  = fl_orders_table();
	$status = $facts['status'];
	if ( in_array( $status, array( 'paid', 'refunded' ), true ) && (int) $facts['amount'] !== (int) $order->amount ) {
		return $order->status;
	}
	if ( 'paid' === $status ) {
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'paid', payment = %s, paid = %d WHERE id = %d AND status IN ('created', 'confirming')", $facts['payment'], time(), $order->id ) ); // phpcs:ignore
	} elseif ( 'refunded' === $status ) { // A refund counts only for the payment that opened the item.
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'refunded', payment = %s WHERE id = %d AND status <> 'refunded' AND payment IN ('', %s)", $facts['payment'], $order->id, $facts['payment'] ) ); // phpcs:ignore
	} elseif ( 'failed' === $status ) {
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'created' WHERE id = %d AND status = 'confirming'", $order->id ) ); // phpcs:ignore
	}
	return fl_get_order( 'id', $order->id )->status;
}
/** The student came back from paying, but the company is not finished yet. */
function fl_confirming( $order ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . fl_orders_table() . " SET status = 'confirming' WHERE id = %d AND status = 'created'", $order->id ) ); // phpcs:ignore
}

/** Ask the payment company about an order. Works even when webhooks are blocked by the hosting. */
function fl_ask( $order ) {
	$check = 'fl_' . $order->gateway . '_check';
	if ( ! function_exists( $check ) || ! fl_gateway_ready( $order->gateway ) || $order->key_id !== fl_gateway_key( $order->gateway, 'id' ) ) {
		return new WP_Error( 'fl_old', 'This order was made with other keys, so it cannot be checked.' );
	}
	return $check( $order );
}
function fl_sync_order( $order ) {
	$facts = fl_ask( $order );
	return is_wp_error( $facts ) ? $facts : fl_apply( $order, $facts );
}

/** Check a student's open orders from the last 3 days, not more than every 20 seconds. */
function fl_sync_user( $user_id, $product_id = 0 ) {
	$left = 3;
	foreach ( fl_orders( $user_id ) as $order ) {
		if ( ! in_array( $order->status, array( 'created', 'confirming' ), true ) || $order->created < time() - 3 * DAY_IN_SECONDS
			|| ( $product_id && (int) $order->product_id !== $product_id ) || $left < 1 || get_transient( 'fl_sync_' . $order->id ) ) {
			continue;
		}
		--$left;
		set_transient( 'fl_sync_' . $order->id, 1, 20 );
		fl_sync_order( $order );
	}
}

/* ---------- Buying ---------- */

function fl_pay_fail( $text, $code = 400 ) {
	wp_send_json_error( $text, $code );
}

/** Step 1: make the order. The browser sends only the item and the company. */
add_action(
	'wp_ajax_fl_buy',
	function () {
		global $wpdb;
		check_ajax_referer( 'fl_buy' );
		$user    = wp_get_current_user();
		$id      = absint( fl_posted( 'item' ) );
		$gateway = fl_posted( 'gateway' );
		$none    = 'The payment page could not be opened. Please try again later, or choose another way to pay. No money was taken.';
		if ( fl_needs_agreement() ) {
			fl_pay_fail( 'Please finish your account in the dashboard first.' );
		}
		if ( 'fl_product' !== get_post_type( $id ) || 'paid' !== fl_product_state( $id )['state'] ) {
			fl_pay_fail( 'This item is not on sale now.' );
		}
		if ( ! in_array( $gateway, fl_ready_gateways(), true ) ) {
			fl_pay_fail( 'Please choose how to pay.' );
		}
		$phone = preg_replace( '/^(?:\+?91|0)(?=[6-9]\d{9}$)/', '', preg_replace( '/[\s-]+/', '', fl_posted( 'phone' ) ) );
		if ( 'payu' === $gateway && ! preg_match( '/^[6-9]\d{9}$/', $phone ) ) {
			fl_pay_fail( 'Please enter your 10-digit mobile number.' );
		}
		fl_sync_user( $user->ID, $id ); // Maybe an earlier payment has arrived.
		if ( fl_owns( $user->ID, $id ) ) {
			wp_send_json_success( array( 'owned' => true ) );
		}
		$amount = fl_price( $id );
		$key    = fl_gateway_key( $gateway, 'id' );
		$title  = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
		$save   = function ( $ref ) use ( $wpdb, $user, $id, $title, $amount, $gateway, $key ) {
			if ( ! $wpdb->insert( fl_orders_table(), array( 'user_id' => $user->ID, 'product_id' => $id, 'title' => mb_substr( $title, 0, 200 ), 'amount' => $amount, 'mode' => fl_pay_mode(), 'gateway' => $gateway, 'key_id' => $key, 'ref' => $ref, 'created' => time() ) ) ) {
				fl_pay_fail( 'The order could not be saved. Please try again. No money was taken.', 500 );
			}
		};
		// Razorpay lets the same order be tried again.
		$ref = 'razorpay' !== $gateway ? null : $wpdb->get_var( $wpdb->prepare( 'SELECT ref FROM ' . fl_orders_table() . " WHERE user_id = %d AND product_id = %d AND amount = %d AND gateway = 'razorpay' AND key_id = %s AND status = 'created' AND created > %d ORDER BY id DESC LIMIT 1", $user->ID, $id, $amount, $key, time() - HOUR_IN_SECONDS ) ); // phpcs:ignore
		if ( ! $ref && fl_limit_hit( 'buy', (string) $user->ID, 20, HOUR_IN_SECONDS ) ) {
			fl_pay_fail( 'Too many tries. Please wait an hour.', 429 );
		}
		if ( 'razorpay' === $gateway ) {
			if ( ! $ref ) {
				$new = fl_razorpay( 'POST', 'orders', array( 'amount' => $amount, 'currency' => 'INR', 'receipt' => 'fl-' . $id . '-' . $user->ID . '-' . time() ) );
				if ( is_wp_error( $new ) || empty( $new['id'] ) || ! is_string( $new['id'] ) || (int) ( $new['amount'] ?? 0 ) !== $amount ) {
					fl_pay_fail( $none, 502 );
				}
				$ref = $new['id'];
				$save( $ref );
			}
			wp_send_json_success( array( 'key' => $key, 'order' => $ref, 'amount' => $amount, 'title' => $title, 'name' => $user->display_name, 'email' => $user->user_email ) );
		}
		$ref = 'FL' . bin2hex( random_bytes( 9 ) );
		$save( $ref );
		if ( 'payu' === $gateway ) {
			wp_send_json_success( array( 'form' => fl_payu_form( $ref, $amount, $title, $user, $phone ) ) );
		}
		$new = fl_phonepe( 'POST', '/checkout/v2/pay', array( 'merchantOrderId' => $ref, 'amount' => $amount, 'expireAfter' => 1200, 'paymentFlow' => array( 'type' => 'PG_CHECKOUT', 'merchantUrls' => array( 'redirectUrl' => fl_return_url( $ref ) ) ) ) );
		$url = is_wp_error( $new ) ? '' : (string) ( $new['redirectUrl'] ?? '' );
		if ( ! preg_match( '#^https://([a-z0-9-]+\.)*phonepe\.com/#', $url ) ) {
			fl_pay_fail( $none, 502 );
		}
		wp_send_json_success( array( 'go' => $url ) );
	}
);

/** Step 2 for Razorpay: its window says it is paid. Check the signature, then ask Razorpay itself. */
add_action(
	'wp_ajax_fl_paid',
	function () {
		check_ajax_referer( 'fl_buy' );
		$order   = fl_get_order( 'ref', fl_posted( 'order' ) );
		$payment = fl_posted( 'payment' );
		if ( ! $order || 'razorpay' !== $order->gateway || (int) $order->user_id !== get_current_user_id() || ! preg_match( '/^pay_[A-Za-z0-9]+$/', $payment )
			|| ! hash_equals( hash_hmac( 'sha256', $order->ref . '|' . $payment, fl_gateway_key( 'razorpay', 'secret' ) ), fl_posted( 'signature' ) ) ) {
			fl_pay_fail( 'The payment could not be checked.' );
		}
		$data   = fl_razorpay( 'GET', 'payments/' . $payment );
		$status = is_wp_error( $data ) ? $order->status : fl_apply( $order, fl_razorpay_facts( $order, $data ) );
		if ( 'created' === $status ) {
			fl_confirming( $order );
		}
		wp_send_json_success( array( 'status' => $status ) );
	}
);

/** Step 2 for PhonePe and PayU: the student comes back from their page. Nothing in the address is trusted. */
add_action(
	'wp_loaded',
	function () {
		$ref = isset( $_GET['fl_return'] ) && is_string( $_GET['fl_return'] ) ? wp_unslash( $_GET['fl_return'] ) : ''; // phpcs:ignore
		if ( '' === $ref ) {
			return;
		}
		nocache_headers();
		$order = preg_match( '/^FL[a-f0-9]{18}$/', $ref ) ? fl_get_order( 'ref', $ref ) : null;
		$say   = 'wait';
		$bad   = $order && 'payu' === $order->gateway && ! empty( $_POST ) && ( ( $_POST['txnid'] ?? '' ) !== $ref || ! fl_payu_signed( wp_unslash( $_POST ) ) ); // phpcs:ignore
		if ( $order && ! $bad && in_array( $order->status, array( 'created', 'confirming' ), true ) && ! fl_limit_hit( 'return', $ref, 20, HOUR_IN_SECONDS ) ) {
			$facts  = fl_ask( $order );
			$status = is_wp_error( $facts ) ? '' : fl_apply( $order, $facts );
			if ( 'paid' !== $status && ( is_wp_error( $facts ) || in_array( $facts['status'], array( 'pending', 'paid' ), true ) ) ) {
				fl_confirming( $order );
			}
			$say = 'paid' === $status ? 'done' : ( ! is_wp_error( $facts ) && in_array( $facts['status'], array( 'failed', 'open' ), true ) ? 'failed' : 'wait' );
		} elseif ( $order && 'paid' === $order->status ) {
			$say = 'done';
		}
		wp_safe_redirect( add_query_arg( array( 'show' => 'purchases', 'pay' => $say ), home_url( '/dashboard/' ) ), 303 );
		exit;
	}
);
