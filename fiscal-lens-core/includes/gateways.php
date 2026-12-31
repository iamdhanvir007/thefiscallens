<?php
/**
 * Razorpay, PhonePe and PayU. Only their test systems are used here.
 * Each fl_{company}_check() asks the company about an order and returns:
 * status (paid, pending, failed, refunded or open), payment (their ID) and amount in paise.
 */
defined( 'ABSPATH' ) || exit;

function fl_gateways() {
	return array(
		'razorpay' => array(
			'name' => 'Razorpay',
			'keys' => array( 'id' => array( 'Key ID', 'FL_RAZORPAY_KEY_ID' ), 'secret' => array( 'Key Secret', 'FL_RAZORPAY_KEY_SECRET' ) ),
		),
		'phonepe'  => array(
			'name' => 'PhonePe',
			'keys' => array( 'id' => array( 'Client ID', 'FL_PHONEPE_CLIENT_ID' ), 'secret' => array( 'Client Secret', 'FL_PHONEPE_CLIENT_SECRET' ), 'version' => array( 'Client Version', 'FL_PHONEPE_CLIENT_VERSION' ) ),
		),
		'payu'     => array(
			'name' => 'PayU',
			'keys' => array( 'id' => array( 'Merchant Key', 'FL_PAYU_KEY' ), 'secret' => array( 'Merchant Salt', 'FL_PAYU_SALT' ) ),
		),
	);
}
function fl_gateway_name( $gateway ) {
	return fl_gateways()[ $gateway ]['name'] ?? $gateway;
}
/** Keys can be in wp-config.php (safest) or in Fiscal Lens > Payments. */
function fl_gateway_key( $gateway, $key ) {
	$const = fl_gateways()[ $gateway ]['keys'][ $key ][1] ?? '';
	return $const && defined( $const ) ? (string) constant( $const ) : (string) get_option( "fl_pay_{$gateway}_$key", '' );
}
function fl_gateway_fixed( $gateway ) {
	foreach ( fl_gateways()[ $gateway ]['keys'] as $key ) {
		if ( defined( $key[1] ) ) {
			return true;
		}
	}
	return false;
}
/** Webhook passwords are made by this website, so nobody has to invent them. */
function fl_hook_secret( $what ) {
	$value = (string) get_option( "fl_hook_$what", '' );
	if ( '' === $value ) {
		// PhonePe wants short names and passwords made of letters and numbers.
		$value = array( 'razorpay' => bin2hex( random_bytes( 20 ) ), 'phonepe_user' => 'fiscal' . bin2hex( random_bytes( 4 ) ), 'phonepe_pass' => 'fL7' . bin2hex( random_bytes( 8 ) ) )[ $what ];
		add_option( "fl_hook_$what", $value, '', false );
		$value = (string) get_option( "fl_hook_$what" );
	}
	return $value;
}
function fl_gateway_ready( $gateway ) {
	foreach ( array_keys( fl_gateways()[ $gateway ]['keys'] ) as $key ) {
		if ( '' === fl_gateway_key( $gateway, $key ) ) {
			return false;
		}
	}
	return 'razorpay' !== $gateway || 1 === preg_match( '/^rzp_test_[A-Za-z0-9]+$/', fl_gateway_key( 'razorpay', 'id' ) );
}
/** The companies a student can pay with now. */
function fl_ready_gateways() {
	return array_values( array_filter( array_keys( fl_gateways() ), 'fl_gateway_ready' ) );
}

/** Send a request. The last problem is kept for the Payments page. */
function fl_gateway_call( $gateway, $method, $url, $headers = array(), $body = null ) {
	$reply = wp_remote_request( $url, array( 'method' => $method, 'timeout' => 15, 'redirection' => 0, 'headers' => $headers, 'body' => $body ) );
	$name  = fl_gateway_name( $gateway );
	if ( is_wp_error( $reply ) ) {
		$error = new WP_Error( 'fl_net', "Your hosting could not reach $name (" . $reply->get_error_message() . ').' );
	} else {
		$code = (int) wp_remote_retrieve_response_code( $reply );
		$data = json_decode( wp_remote_retrieve_body( $reply ), true );
		if ( $code >= 200 && $code < 300 && is_array( $data ) ) {
			return $data;
		}
		$why   = $data['error']['description'] ?? $data['message'] ?? $data['msg'] ?? '';
		$error = new WP_Error( in_array( $code, array( 400, 401, 403 ), true ) ? 'fl_auth' : 'fl_api', "$name refused the request ($code). " . ( is_string( $why ) ? sanitize_text_field( $why ) : '' ) );
	}
	fl_gateway_problem( $error );
	return $error;
}
function fl_gateway_problem( $error ) {
	update_option( 'fl_pay_error', wp_date( 'j M Y, g:i a' ) . ': ' . trim( $error->get_error_message() ), false );
	return $error;
}

/** The address a payment page sends the student back to. */
function fl_return_url( $ref ) {
	return add_query_arg( 'fl_return', $ref, home_url( '/' ) );
}

/* ---------- Razorpay ---------- */

function fl_razorpay( $method, $path, $body = null ) {
	$auth = base64_encode( fl_gateway_key( 'razorpay', 'id' ) . ':' . fl_gateway_key( 'razorpay', 'secret' ) ); // phpcs:ignore
	return fl_gateway_call( 'razorpay', $method, 'https://api.razorpay.com/v1/' . $path, array( 'Authorization' => 'Basic ' . $auth, 'Content-Type' => 'application/json' ), null === $body ? null : wp_json_encode( $body ) );
}

/** Turn a Razorpay payment into facts. Money that is only held is collected first. */
function fl_razorpay_facts( $order, $payment, $capture = true ) {
	if ( ! is_array( $payment ) || ( $payment['order_id'] ?? '' ) !== $order->ref || 'INR' !== ( $payment['currency'] ?? '' ) ) {
		return array( 'status' => 'open' );
	}
	$status = $payment['status'] ?? '';
	$amount = (int) ( $payment['amount'] ?? 0 );
	if ( 'authorized' === $status && $capture && $amount === (int) $order->amount ) {
		$done = fl_razorpay( 'POST', 'payments/' . rawurlencode( $payment['id'] ) . '/capture', array( 'amount' => $amount, 'currency' => 'INR' ) );
		return is_wp_error( $done ) ? array( 'status' => 'pending' ) : fl_razorpay_facts( $order, $done, false );
	}
	$back = 'refunded' === $status || ( $amount && (int) ( $payment['amount_refunded'] ?? 0 ) >= $amount );
	return array( 'status' => $back ? 'refunded' : ( array( 'captured' => 'paid', 'authorized' => 'pending', 'failed' => 'failed' )[ $status ] ?? 'open' ), 'payment' => (string) ( $payment['id'] ?? '' ), 'amount' => $amount );
}
function fl_razorpay_check( $order ) {
	$list = fl_razorpay( 'GET', 'orders/' . rawurlencode( $order->ref ) . '/payments' );
	if ( is_wp_error( $list ) ) {
		return $list;
	}
	$best = array( 'status' => 'open' );
	$rank = array( 'open' => 0, 'failed' => 1, 'refunded' => 2, 'pending' => 3, 'paid' => 4 );
	foreach ( is_array( $list['items'] ?? null ) ? $list['items'] : array() as $payment ) {
		$facts = fl_razorpay_facts( $order, $payment );
		$best  = $rank[ $facts['status'] ] > $rank[ $best['status'] ] ? $facts : $best;
	}
	return $best;
}

/* ---------- PhonePe ---------- */

function fl_phonepe_token( $fresh = false ) {
	$token = $fresh ? '' : get_transient( 'fl_phonepe_token' );
	if ( $token ) {
		return $token;
	}
	$data = fl_gateway_call(
		'phonepe',
		'POST',
		'https://api-preprod.phonepe.com/apis/pg-sandbox/v1/oauth/token',
		array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
		array( 'client_id' => fl_gateway_key( 'phonepe', 'id' ), 'client_secret' => fl_gateway_key( 'phonepe', 'secret' ), 'client_version' => fl_gateway_key( 'phonepe', 'version' ), 'grant_type' => 'client_credentials' )
	);
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	if ( empty( $data['access_token'] ) || ! is_string( $data['access_token'] ) ) {
		return fl_gateway_problem( new WP_Error( 'fl_api', 'PhonePe did not send a login token.' ) );
	}
	$token = ( $data['token_type'] ?? 'O-Bearer' ) . ' ' . $data['access_token'];
	$left  = (int) ( ( (int) ( $data['expires_at'] ?? 0 ) - time() ) / 2 );
	if ( $left > 60 ) {
		set_transient( 'fl_phonepe_token', $token, min( $left, DAY_IN_SECONDS ) );
	}
	return $token;
}
function fl_phonepe( $method, $path, $body = null ) {
	foreach ( array( false, true ) as $fresh ) {
		$token = fl_phonepe_token( $fresh );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$data = fl_gateway_call( 'phonepe', $method, 'https://api-preprod.phonepe.com/apis/pg-sandbox' . $path, array( 'Authorization' => $token, 'Content-Type' => 'application/json' ), null === $body ? null : wp_json_encode( $body ) );
		if ( ! is_wp_error( $data ) || 'fl_auth' !== $data->get_error_code() ) {
			break; // An old token is replaced once.
		}
	}
	return $data;
}
function fl_phonepe_check( $order ) {
	$data = fl_phonepe( 'GET', '/checkout/v2/order/' . rawurlencode( $order->ref ) . '/status?details=true' );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	if ( isset( $data['merchantOrderId'] ) && $data['merchantOrderId'] !== $order->ref ) {
		return array( 'status' => 'open' );
	}
	$payment = (string) ( $data['orderId'] ?? '' );
	foreach ( is_array( $data['paymentDetails'] ?? null ) ? $data['paymentDetails'] : array() as $try ) {
		if ( 'COMPLETED' === ( $try['state'] ?? '' ) && ! empty( $try['transactionId'] ) ) {
			$payment = (string) $try['transactionId'];
		}
	}
	return array( 'status' => array( 'COMPLETED' => 'paid', 'PENDING' => 'pending', 'FAILED' => 'failed' )[ $data['state'] ?? '' ] ?? 'open', 'payment' => $payment, 'amount' => (int) ( $data['amount'] ?? 0 ) );
}

/* ---------- PayU ---------- */

function fl_payu_hash( $parts ) {
	return hash( 'sha512', implode( '|', $parts ) );
}
/** Letters and numbers only, so the signature is always the same on both sides. */
function fl_payu_text( $text, $max, $empty ) {
	$text = trim( substr( preg_replace( '/[^A-Za-z0-9 .-]+/', ' ', remove_accents( $text ) ), 0, $max ) );
	return '' === $text ? $empty : $text;
}
/** The form that takes the student to PayU. */
function fl_payu_form( $ref, $amount, $title, $user, $phone ) {
	$key  = fl_gateway_key( 'payu', 'id' );
	$sign = array( 'txnid' => $ref, 'amount' => number_format( $amount / 100, 2, '.', '' ), 'productinfo' => fl_payu_text( $title, 100, 'Digital file' ), 'firstname' => fl_payu_text( $user->display_name, 60, 'Student' ), 'email' => $user->user_email );
	$hash = fl_payu_hash( array_merge( array( $key ), array_values( $sign ), array_fill( 0, 10, '' ), array( fl_gateway_key( 'payu', 'secret' ) ) ) );
	return array( 'action' => 'https://test.payu.in/_payment', 'fields' => array( 'key' => $key ) + $sign + array( 'phone' => $phone, 'surl' => fl_return_url( $ref ), 'furl' => fl_return_url( $ref ), 'hash' => $hash ) );
}
/** Did PayU really send this? $data is the form PayU posts back. */
function fl_payu_signed( $data ) {
	$get   = function ( $key ) use ( $data ) {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
	};
	$parts = array( fl_gateway_key( 'payu', 'secret' ), $get( 'status' ), '', '', '', '', '', $get( 'udf5' ), $get( 'udf4' ), $get( 'udf3' ), $get( 'udf2' ), $get( 'udf1' ), $get( 'email' ), $get( 'firstname' ), $get( 'productinfo' ), $get( 'amount' ), $get( 'txnid' ), fl_gateway_key( 'payu', 'id' ) );
	$extra = $get( 'additionalCharges' ) ? $get( 'additionalCharges' ) : $get( 'additional_charges' );
	if ( '' !== $extra ) {
		array_unshift( $parts, $extra );
	}
	return fl_gateway_ready( 'payu' ) && hash_equals( fl_payu_hash( $parts ), strtolower( $get( 'hash' ) ) );
}
function fl_payu( $command, $var ) {
	$key = fl_gateway_key( 'payu', 'id' );
	return fl_gateway_call( 'payu', 'POST', 'https://test.payu.in/merchant/postservice.php?form=2', array(), array( 'key' => $key, 'command' => $command, 'var1' => $var, 'hash' => fl_payu_hash( array( $key, $command, $var, fl_gateway_key( 'payu', 'secret' ) ) ) ) );
}
function fl_payu_check( $order ) {
	$data = fl_payu( 'verify_payment', $order->ref );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$it = $data['transaction_details'][ $order->ref ] ?? null;
	if ( ! is_array( $it ) || ( isset( $it['txnid'] ) && $it['txnid'] !== $order->ref ) ) {
		return array( 'status' => 'open' );
	}
	$status = strtolower( (string) ( $it['status'] ?? '' ) );
	$inside = strtolower( (string) ( $it['unmappedstatus'] ?? '' ) );
	$known  = array( 'success' => in_array( $inside, array( '', 'captured' ), true ) ? 'paid' : 'pending', 'pending' => 'pending', 'failure' => 'failed', 'failed' => 'failed' );
	return array( 'status' => $known[ $status ] ?? 'open', 'payment' => (string) ( $it['mihpayid'] ?? '' ), 'amount' => (int) round( 100 * (float) ( $it['amt'] ?? 0 ) ) );
}

/* ---------- Are the keys right? ---------- */

/** Returns an empty string when they work, or the reason. "auth" errors mean wrong keys. */
function fl_gateway_try( $gateway ) {
	if ( 'razorpay' === $gateway ) {
		$reply = fl_razorpay( 'GET', 'orders?count=1' );
	} elseif ( 'phonepe' === $gateway ) {
		$reply = fl_phonepe_token( true );
	} else { // PayU answers "hash" problems in the message, and "0 out of 1" when the keys are right.
		$reply = fl_payu( 'verify_payment', 'FLcheck' . time() );
		if ( is_array( $reply ) && ! isset( $reply['transaction_details'] ) ) {
			$reply = fl_gateway_problem( new WP_Error( 'fl_auth', 'PayU did not accept these keys.' ) );
		}
	}
	return is_wp_error( $reply ) ? $reply : true;
}

/* ---------- Messages the companies send to this website ---------- */

add_action(
	'rest_api_init',
	function () {
		$answer = function ( $ok ) {
			return new WP_REST_Response( array( 'ok' => $ok ), $ok ? 200 : 400 );
		};
		$order  = function ( $ref, $gateway ) {
			$order = is_string( $ref ) && '' !== $ref ? fl_get_order( 'ref', $ref ) : null;
			return $order && $gateway === $order->gateway ? $order : null;
		};
		$hooks  = array(
			// Signed: HMAC of the exact text that was sent.
			'razorpay' => function ( $request ) use ( $answer, $order ) {
				if ( ! hash_equals( hash_hmac( 'sha256', $request->get_body(), fl_hook_secret( 'razorpay' ) ), (string) $request->get_header( 'x_razorpay_signature' ) ) ) {
					return $answer( false );
				}
				$payment = json_decode( $request->get_body(), true )['payload']['payment']['entity'] ?? null;
				$mine    = $order( $payment['order_id'] ?? '', 'razorpay' );
				if ( $mine ) {
					fl_apply( $mine, fl_razorpay_facts( $mine, $payment ) );
				}
				return $answer( true );
			},
			// Checked with the name and password; then PhonePe is asked directly.
			'phonepe'  => function ( $request ) use ( $answer, $order ) {
				$given = trim( preg_replace( '/^SHA256\s+/i', '', (string) $request->get_header( 'authorization' ) ) );
				if ( ! hash_equals( hash( 'sha256', fl_hook_secret( 'phonepe_user' ) . ':' . fl_hook_secret( 'phonepe_pass' ) ), strtolower( $given ) ) ) {
					return $answer( false );
				}
				$data   = json_decode( $request->get_body(), true );
				$it     = $data['payload'] ?? array();
				$event  = str_replace( '_', '.', strtolower( (string) ( $data['event'] ?? $data['type'] ?? '' ) ) );
				$refund = false !== strpos( $event, 'refund' );
				$mine   = $order( $refund ? ( $it['originalMerchantOrderId'] ?? '' ) : ( $it['merchantOrderId'] ?? '' ), 'phonepe' );
				if ( $mine && $refund ) {
					if ( 'COMPLETED' === ( $it['state'] ?? '' ) && (int) ( $it['amount'] ?? 0 ) >= (int) $mine->amount ) {
						fl_apply( $mine, array( 'status' => 'refunded', 'payment' => $mine->payment, 'amount' => (int) $mine->amount ) );
					}
				} elseif ( $mine ) {
					fl_sync_order( $mine );
				}
				return $answer( true );
			},
			// Signed with the salt; then PayU is asked directly.
			'payu'     => function ( $request ) use ( $answer, $order ) {
				$data = $request->get_body_params();
				$data = $data ? $data : (array) $request->get_json_params();
				if ( ! fl_payu_signed( $data ) ) {
					return $answer( false );
				}
				$mine = $order( $data['txnid'] ?? '', 'payu' );
				if ( $mine ) {
					fl_sync_order( $mine );
				}
				return $answer( true );
			},
		);
		foreach ( $hooks as $gateway => $hook ) {
			register_rest_route(
				'fiscal-lens/v1',
				'/' . $gateway,
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true', // Each one checks a signature.
					'callback'            => function ( $request ) use ( $gateway, $hook ) {
						$reply = $hook( $request );
						if ( 200 === $reply->get_status() ) {
							update_option( 'fl_hook_seen_' . $gateway, time(), false );
						}
						return $reply;
					},
				)
			);
		}
	}
);
