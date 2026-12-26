<?php
/**
 * Checkout: Stripe Checkout Session, webhook, receipt page, file delivery.
 *
 * @package AJSL
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout class.
 */
class AJSL_Checkout {

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'admin_post_nopriv_ajsl_checkout', array( __CLASS__, 'handle_checkout' ) );
		add_action( 'admin_post_ajsl_checkout', array( __CLASS__, 'handle_checkout' ) );
		add_action( 'admin_post_nopriv_ajsl_download', array( __CLASS__, 'handle_download' ) );
		add_action( 'admin_post_ajsl_download', array( __CLASS__, 'handle_download' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Short tag that ties Stripe sessions to this site.
	 *
	 * @return string
	 */
	public static function site_tag() {
		return substr( md5( home_url() ), 0, 12 );
	}

	/**
	 * Webhook URL to paste into the Stripe dashboard.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return rest_url( 'ajsl/v1/webhook' );
	}

	/**
	 * Call the Stripe API (user-configured key, only when a buyer checks out or an order is verified).
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path after /v1/.
	 * @param array  $body   POST fields.
	 * @return array|WP_Error Decoded JSON.
	 */
	private static function stripe( $method, $path, $body = array() ) {
		$settings = AJSL_Core::settings();
		if ( '' === $settings['secret_key'] ) {
			return new WP_Error( 'ajsl_nokey', __( 'Stripe is not configured.', '007aj-shop-lite' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 25,
			'headers' => array(
				'Authorization' => 'Bearer ' . $settings['secret_key'],
			),
		);
		if ( 'POST' === $method ) {
			$args['body'] = $body;
		}
		$res = wp_remote_request( 'https://api.stripe.com/v1/' . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'ajsl_bad', __( 'Unexpected answer from Stripe.', '007aj-shop-lite' ) );
		}
		if ( isset( $data['error'] ) ) {
			$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : __( 'Stripe error.', '007aj-shop-lite' );
			return new WP_Error( 'ajsl_stripe', $msg );
		}
		return $data;
	}

	/**
	 * Receipt URL for an order.
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function receipt_url( $order_id ) {
		$page = AJSL_Core::ensure_receipt_page();
		$base = $page ? get_permalink( $page ) : home_url( '/' );
		return add_query_arg(
			array(
				'ajsl_order' => (int) $order_id,
				'ajsl_key'   => (string) get_post_meta( $order_id, '_ajsl_key', true ),
			),
			$base
		);
	}

	/**
	 * Buyer clicked Buy: create a pending order and send them to Stripe.
	 */
	public static function handle_checkout() {
		$product_id = isset( $_POST['ajsl_product'] ) ? absint( $_POST['ajsl_product'] ) : 0;
		$nonce      = isset( $_POST['ajsl_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ajsl_nonce'] ) ) : '';
		$back       = $product_id ? get_permalink( $product_id ) : home_url( '/' );
		if ( ! $product_id || ! wp_verify_nonce( $nonce, 'ajsl_checkout_' . $product_id ) ) {
			wp_die(
				wp_kses_post(
					sprintf(
						/* translators: %s: link to the product page. */
						__( 'This page was open for too long. Please <a href="%s">go back and reload it</a>, then press the button again.', '007aj-shop-lite' ),
						esc_url( $back ? $back : home_url( '/' ) )
					)
				),
				esc_html__( 'Please reload', '007aj-shop-lite' ),
				array( 'response' => 403 )
			);
		}
		if ( AJSL_Core::PRODUCT !== get_post_type( $product_id ) || 'publish' !== get_post_status( $product_id ) ) {
			wp_die( esc_html__( 'This product is not available.', '007aj-shop-lite' ), '', array( 'response' => 404 ) );
		}
		$cents    = AJSL_Core::price_cents( $product_id );
		$settings = AJSL_Core::settings();
		if ( $cents < 50 ) {
			wp_die( esc_html__( 'This product has no valid price yet.', '007aj-shop-lite' ), '', array( 'response' => 400 ) );
		}
		if ( '' === $settings['secret_key'] ) {
			wp_die(
				esc_html( current_user_can( 'manage_options' ) ? __( 'Add your Stripe secret key under 007AJ Shop > Settings first.', '007aj-shop-lite' ) : __( 'Checkout is not available right now. Please try again later.', '007aj-shop-lite' ) ),
				'',
				array( 'response' => 503 )
			);
		}

		$key      = wp_generate_password( 24, false );
		$order_id = wp_insert_post(
			array(
				'post_type'   => AJSL_Core::ORDER,
				'post_status' => 'publish',
				'post_title'  => sprintf( /* translators: %s: product title. */ __( 'Order for %s', '007aj-shop-lite' ), get_the_title( $product_id ) ),
			)
		);
		if ( ! $order_id || is_wp_error( $order_id ) ) {
			wp_die( esc_html__( 'Could not start the order. Please try again.', '007aj-shop-lite' ), '', array( 'response' => 500 ) );
		}
		update_post_meta( $order_id, '_ajsl_product', $product_id );
		update_post_meta( $order_id, '_ajsl_amount', $cents );
		update_post_meta( $order_id, '_ajsl_currency', $settings['currency'] );
		update_post_meta( $order_id, '_ajsl_status', 'pending' );
		update_post_meta( $order_id, '_ajsl_key', $key );

		$meta    = array(
			'ajsl_order' => (string) $order_id,
			'ajsl_site'  => self::site_tag(),
		);
		$session = self::stripe(
			'POST',
			'checkout/sessions',
			array(
				'mode'                => 'payment',
				'client_reference_id' => (string) $order_id,
				'success_url'         => self::receipt_url( $order_id ),
				'cancel_url'          => $back,
				'line_items'          => array(
					array(
						'quantity'   => 1,
						'price_data' => array(
							'currency'     => $settings['currency'],
							'unit_amount'  => $cents,
							'product_data' => array(
								'name' => wp_strip_all_tags( get_the_title( $product_id ) ),
							),
						),
					),
				),
				'metadata'            => $meta,
				'payment_intent_data' => array( 'metadata' => $meta ),
			)
		);
		if ( is_wp_error( $session ) || empty( $session['url'] ) || empty( $session['id'] ) ) {
			wp_delete_post( $order_id, true );
			wp_die(
				esc_html( current_user_can( 'manage_options' ) && is_wp_error( $session ) ? $session->get_error_message() : __( 'Could not reach the payment page. Please try again.', '007aj-shop-lite' ) ),
				'',
				array( 'response' => 502 )
			);
		}
		$host = wp_parse_url( (string) $session['url'], PHP_URL_HOST );
		if ( ! is_string( $host ) || ! preg_match( '/(^|\.)stripe\.com$/', $host ) ) {
			wp_delete_post( $order_id, true );
			wp_die( esc_html__( 'Unexpected payment page address.', '007aj-shop-lite' ), '', array( 'response' => 502 ) );
		}
		update_post_meta( $order_id, '_ajsl_session', sanitize_text_field( (string) $session['id'] ) );
		wp_redirect( esc_url_raw( (string) $session['url'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe-hosted checkout, host verified above.
		exit;
	}

	/**
	 * Register the webhook route.
	 */
	public static function register_routes() {
		register_rest_route(
			'ajsl/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_webhook' ),
				'permission_callback' => '__return_true', // Public endpoint; authenticated by the Stripe signature below.
			)
		);
	}

	/**
	 * Verify a Stripe signature header.
	 *
	 * @param string $payload Raw body.
	 * @param string $header  Stripe-Signature header.
	 * @param string $secret  Signing secret.
	 * @return bool
	 */
	public static function verify_signature( $payload, $header, $secret ) {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$time = 0;
		$sigs = array();
		foreach ( explode( ',', $header ) as $part ) {
			$bits = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $bits ) ) {
				continue;
			}
			if ( 't' === $bits[0] ) {
				$time = (int) $bits[1];
			} elseif ( 'v1' === $bits[0] ) {
				$sigs[] = $bits[1];
			}
		}
		if ( ! $time || abs( time() - $time ) > 300 || ! $sigs ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $time . '.' . $payload, $secret );
		foreach ( $sigs as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Webhook handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_webhook( $request ) {
		$settings = AJSL_Core::settings();
		$payload  = (string) $request->get_body();
		$header   = (string) $request->get_header( 'stripe-signature' );
		if ( ! self::verify_signature( $payload, $header, (string) $settings['webhook_secret'] ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || empty( $event['type'] ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		if ( in_array( $event['type'], array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) && isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ) {
			self::fulfill( $event['data']['object'] );
		}
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Mark an order paid when a Stripe session proves it.
	 *
	 * @param array $session Stripe Checkout Session object.
	 * @return bool True when the order is (now) paid.
	 */
	public static function fulfill( $session ) {
		$meta     = isset( $session['metadata'] ) && is_array( $session['metadata'] ) ? $session['metadata'] : array();
		$order_id = isset( $meta['ajsl_order'] ) ? absint( $meta['ajsl_order'] ) : 0;
		if ( ! $order_id || AJSL_Core::ORDER !== get_post_type( $order_id ) ) {
			return false;
		}
		if ( ! isset( $meta['ajsl_site'] ) || ! hash_equals( self::site_tag(), (string) $meta['ajsl_site'] ) ) {
			return false;
		}
		if ( 'paid' === get_post_meta( $order_id, '_ajsl_status', true ) ) {
			return true;
		}
		if ( ! isset( $session['payment_status'] ) || 'paid' !== $session['payment_status'] ) {
			return false;
		}
		$amount   = (int) get_post_meta( $order_id, '_ajsl_amount', true );
		$currency = strtolower( (string) get_post_meta( $order_id, '_ajsl_currency', true ) );
		if ( ! isset( $session['amount_total'] ) || (int) $session['amount_total'] !== $amount || strtolower( (string) ( $session['currency'] ?? '' ) ) !== $currency ) {
			return false;
		}
		$email = '';
		$name  = '';
		if ( isset( $session['customer_details'] ) && is_array( $session['customer_details'] ) ) {
			$email = sanitize_email( (string) ( $session['customer_details']['email'] ?? '' ) );
			$name  = sanitize_text_field( (string) ( $session['customer_details']['name'] ?? '' ) );
		}
		update_post_meta( $order_id, '_ajsl_status', 'paid' );
		update_post_meta( $order_id, '_ajsl_email', $email );
		update_post_meta( $order_id, '_ajsl_name', $name );
		update_post_meta( $order_id, '_ajsl_paid_at', time() );
		self::send_emails( $order_id );
		/**
		 * Fires when an order has been paid.
		 *
		 * @param int $order_id Order id.
		 */
		do_action( 'ajsl_order_paid', $order_id );
		return true;
	}

	/**
	 * Receipt email to the buyer and a notice to the site owner.
	 *
	 * @param int $order_id Order id.
	 */
	private static function send_emails( $order_id ) {
		$settings = AJSL_Core::settings();
		$product  = (int) get_post_meta( $order_id, '_ajsl_product', true );
		$title    = wp_strip_all_tags( get_the_title( $product ) );
		$total    = AJSL_Core::money( (int) get_post_meta( $order_id, '_ajsl_amount', true ), (string) get_post_meta( $order_id, '_ajsl_currency', true ) );
		$email    = (string) get_post_meta( $order_id, '_ajsl_email', true );
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( is_email( $email ) ) {
			$lines = array(
				/* translators: %s: site name. */
				sprintf( __( 'Thank you for your order at %s.', '007aj-shop-lite' ), $site ),
				'',
				/* translators: %s: product title. */
				sprintf( __( 'Product: %s', '007aj-shop-lite' ), $title ),
				/* translators: %s: amount. */
				sprintf( __( 'Total: %s', '007aj-shop-lite' ), $total ),
				'',
				__( 'Your receipt and download:', '007aj-shop-lite' ),
				self::receipt_url( $order_id ),
			);
			/* translators: %s: product title. */
			wp_mail( $email, sprintf( __( 'Your receipt: %s', '007aj-shop-lite' ), $title ), implode( "\n", $lines ) );
		}
		$owner = is_email( $settings['notify_email'] ) ? $settings['notify_email'] : get_option( 'admin_email' );
		$body  = sprintf( /* translators: %s: buyer email. */ __( 'Buyer: %s', '007aj-shop-lite' ), $email ? $email : '-' ) . "\n" . sprintf( /* translators: %s: product title. */ __( 'Product: %s', '007aj-shop-lite' ), $title );
		/* translators: 1: product title, 2: amount. */
		wp_mail( $owner, sprintf( __( 'New order: %1$s (%2$s)', '007aj-shop-lite' ), $title, $total ), $body );
	}

	/**
	 * Nonce action for the receipt page "Check payment status" form, tied to one order.
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	private static function check_nonce_action( $order_id ) {
		return 'ajsl_check_payment_' . (int) $order_id;
	}

	/**
	 * [ajsl_receipt] shortcode.
	 *
	 * Opening the receipt link only displays the order. It never asks Stripe and never changes
	 * the order. An unpaid order is only checked with Stripe when the buyer presses the
	 * "Check payment status" button, which sends a POST with a nonce tied to the order and
	 * the order's secret key.
	 *
	 * @return string
	 */
	public static function shortcode_receipt() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant that cache plugins read.
		}
		// Display only: the key in the link decides which receipt is shown; viewing changes nothing.
		$order_id = isset( $_GET['ajsl_order'] ) ? absint( $_GET['ajsl_order'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, no state change.
		$key      = isset( $_GET['ajsl_key'] ) ? sanitize_text_field( wp_unslash( $_GET['ajsl_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, no state change.
		wp_enqueue_style( 'ajsl-front' );
		if ( ! $order_id || AJSL_Core::ORDER !== get_post_type( $order_id ) || '' === $key || ! hash_equals( (string) get_post_meta( $order_id, '_ajsl_key', true ), $key ) ) {
			return '<p class="ajsl-note">' . esc_html__( 'Open the receipt link from your confirmation email to see your order.', '007aj-shop-lite' ) . '</p>';
		}
		$status = (string) get_post_meta( $order_id, '_ajsl_status', true );
		$note   = '';
		if ( 'paid' !== $status && 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' ) ) {
			$note = self::handle_check_payment( $order_id );
			$status = (string) get_post_meta( $order_id, '_ajsl_status', true );
		}
		$product = (int) get_post_meta( $order_id, '_ajsl_product', true );
		$total   = AJSL_Core::money( (int) get_post_meta( $order_id, '_ajsl_amount', true ), (string) get_post_meta( $order_id, '_ajsl_currency', true ) );
		$html    = '<div class="ajsl-receipt">';
		if ( 'paid' !== $status ) {
			$settings = AJSL_Core::settings();
			$sid      = (string) get_post_meta( $order_id, '_ajsl_session', true );
			$can_ask  = '' !== $settings['secret_key'] && '' !== $sid && preg_match( '/^cs_[A-Za-z0-9_]+$/', $sid );
			if ( '' !== $note ) {
				$html .= '<p class="ajsl-note">' . esc_html( $note ) . '</p>';
			}
			$html .= '<p>' . esc_html__( 'We have not received your payment confirmation yet. Your receipt will also be emailed.', '007aj-shop-lite' ) . '</p>';
			if ( $can_ask ) {
				$html .= '<p>' . esc_html__( 'If you have just paid on Stripe, press the button to check your payment.', '007aj-shop-lite' ) . '</p>';
				$html .= '<form method="post" action="' . esc_url( self::receipt_url( $order_id ) ) . '">';
				$html .= '<input type="hidden" name="ajsl_check_payment" value="1" />';
				$html .= '<input type="hidden" name="ajsl_order" value="' . esc_attr( (string) $order_id ) . '" />';
				$html .= '<input type="hidden" name="ajsl_key" value="' . esc_attr( $key ) . '" />';
				$html .= wp_nonce_field( self::check_nonce_action( $order_id ), 'ajsl_check_nonce', true, false );
				$html .= '<p><button type="submit" class="ajsl-button">' . esc_html__( 'Check payment status', '007aj-shop-lite' ) . '</button></p>';
				$html .= '</form>';
			}
			return $html . '</div>';
		}
		$html .= '<h3>' . esc_html__( 'Thank you for your order', '007aj-shop-lite' ) . '</h3>';
		$html .= '<p><strong>' . esc_html( get_the_title( $product ) ) . '</strong> &ndash; ' . esc_html( $total ) . '</p>';
		if ( self::has_file( $product ) ) {
			$url   = add_query_arg(
				array(
					'action'     => 'ajsl_download',
					'ajsl_order' => $order_id,
					'ajsl_key'   => $key,
				),
				admin_url( 'admin-post.php' )
			);
			$html .= '<p><a class="ajsl-button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download your file', '007aj-shop-lite' ) . '</a></p>';
		} else {
			$html .= '<p>' . esc_html__( 'Your order is confirmed. We will be in touch by email.', '007aj-shop-lite' ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * Handle the receipt page "Check payment status" POST.
	 *
	 * Buyers are usually logged out, so there is no capability to check: the order's secret key
	 * together with a nonce tied to that order authorizes the check. Stripe is only contacted,
	 * and the order only fulfilled, after both are verified.
	 *
	 * @param int $order_id Order id whose receipt link was opened (its key already matched).
	 * @return string Message to show when the check could not be verified, otherwise empty.
	 */
	private static function handle_check_payment( $order_id ) {
		if ( ! isset( $_POST['ajsl_check_payment'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only detects our button; the nonce is verified next.
			return '';
		}
		$expired = __( 'This page was open for too long. Please press the button again.', '007aj-shop-lite' );
		$nonce   = isset( $_POST['ajsl_check_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ajsl_check_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::check_nonce_action( $order_id ) ) ) {
			return $expired;
		}
		// Nonce verified above.
		$posted_order = isset( $_POST['ajsl_order'] ) ? absint( $_POST['ajsl_order'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		$posted_key   = isset( $_POST['ajsl_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ajsl_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		if ( $posted_order !== (int) $order_id || '' === $posted_key || ! hash_equals( (string) get_post_meta( $order_id, '_ajsl_key', true ), $posted_key ) ) {
			return $expired;
		}
		$sid = (string) get_post_meta( $order_id, '_ajsl_session', true );
		if ( '' !== $sid && preg_match( '/^cs_[A-Za-z0-9_]+$/', $sid ) ) {
			$session = self::stripe( 'GET', 'checkout/sessions/' . $sid );
			if ( ! is_wp_error( $session ) ) {
				self::fulfill( $session );
			}
		}
		return '';
	}

	/**
	 * Private folder for uploaded product files.
	 *
	 * @return string Absolute path, no trailing slash.
	 */
	public static function private_dir() {
		$up = wp_upload_dir();
		return untrailingslashit( $up['basedir'] ) . '/ajsl-private';
	}

	/**
	 * Does the product have something to download?
	 *
	 * @param int $product_id Product id.
	 * @return bool
	 */
	public static function has_file( $product_id ) {
		return '' !== (string) get_post_meta( $product_id, '_ajsl_file_name', true ) || '' !== (string) get_post_meta( $product_id, '_ajsl_file_url', true );
	}

	/**
	 * Deliver the file for a paid order.
	 */
	public static function handle_download() {
		// The key in the link is the credential for this read-only download.
		$order_id = isset( $_GET['ajsl_order'] ) ? absint( $_GET['ajsl_order'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key      = isset( $_GET['ajsl_key'] ) ? sanitize_text_field( wp_unslash( $_GET['ajsl_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $order_id || AJSL_Core::ORDER !== get_post_type( $order_id ) || '' === $key
			|| ! hash_equals( (string) get_post_meta( $order_id, '_ajsl_key', true ), $key )
			|| 'paid' !== get_post_meta( $order_id, '_ajsl_status', true ) ) {
			wp_die( esc_html__( 'This download link is not valid.', '007aj-shop-lite' ), '', array( 'response' => 403 ) );
		}
		$product = (int) get_post_meta( $order_id, '_ajsl_product', true );
		$name    = (string) get_post_meta( $product, '_ajsl_file_name', true );
		if ( '' !== $name ) {
			$dir  = realpath( self::private_dir() );
			$path = $dir ? realpath( $dir . '/' . basename( $name ) ) : false;
			if ( ! $path || 0 !== strpos( $path, $dir . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
				wp_die( esc_html__( 'The file is missing. Please contact the site owner.', '007aj-shop-lite' ), '', array( 'response' => 404 ) );
			}
			$shown = (string) get_post_meta( $product, '_ajsl_file_label', true );
			$shown = '' !== $shown ? sanitize_file_name( $shown ) : basename( $path );
			nocache_headers();
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $shown ) . '"' );
			header( 'Content-Length: ' . (string) filesize( $path ) );
			header( 'X-Content-Type-Options: nosniff' );
			while ( ob_get_level() ) {
				ob_end_clean();
			}
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streaming a private file to a verified buyer.
			exit;
		}
		$url = (string) get_post_meta( $product, '_ajsl_file_url', true );
		if ( '' !== $url ) {
			nocache_headers();
			wp_redirect( esc_url_raw( $url ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- owner-supplied external file link, shown only after payment.
			exit;
		}
		wp_die( esc_html__( 'There is nothing to download for this order.', '007aj-shop-lite' ), '', array( 'response' => 404 ) );
	}
}
