<?php
/**
 * Core: post types, settings helpers, shortcodes, front-end output.
 *
 * @package AJSL
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core class.
 */
class AJSL_Core {

	const PRODUCT = 'ajsl_product';
	const ORDER   = 'ajsl_order';
	const OPTION  = 'ajsl_settings';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_types' ) );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'the_content', array( __CLASS__, 'single_product_content' ) );
		add_action( 'ajsl_daily', array( __CLASS__, 'cleanup' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		AJSL_Checkout::init();
		AJSL_Admin::init();
	}

	/**
	 * Activation: pages, cron, rewrite rules.
	 */
	public static function activate() {
		self::register_types();
		self::ensure_receipt_page();
		if ( ! wp_next_scheduled( 'ajsl_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ajsl_daily' );
		}
		flush_rewrite_rules();
	}

	/**
	 * Deactivation: stop cron, flush rules. Nothing is deleted.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'ajsl_daily' );
		flush_rewrite_rules();
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$defaults = array(
			'secret_key'     => '',
			'webhook_secret' => '',
			'currency'       => 'usd',
			'receipt_page'   => 0,
			'notify_email'   => '',
		);
		$saved    = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Supported currencies (two-decimal currencies only).
	 *
	 * @return array code => symbol.
	 */
	public static function currencies() {
		return array(
			'usd' => '$',
			'eur' => '€',
			'gbp' => '£',
			'cad' => 'CA$',
			'aud' => 'A$',
			'nzd' => 'NZ$',
			'chf' => 'CHF ',
			'sek' => 'SEK ',
			'nok' => 'NOK ',
			'dkk' => 'DKK ',
			'inr' => '₹',
		);
	}

	/**
	 * Format an amount in minor units.
	 *
	 * @param int    $cents    Amount in cents.
	 * @param string $currency Currency code.
	 * @return string
	 */
	public static function money( $cents, $currency ) {
		$list   = self::currencies();
		$code   = strtolower( (string) $currency );
		$symbol = isset( $list[ $code ] ) ? $list[ $code ] : strtoupper( $code ) . ' ';
		return $symbol . number_format_i18n( ( (int) $cents ) / 100, 2 );
	}

	/**
	 * Product price in cents.
	 *
	 * @param int $product_id Product id.
	 * @return int
	 */
	public static function price_cents( $product_id ) {
		$price = (string) get_post_meta( $product_id, '_ajsl_price', true );
		$price = str_replace( ',', '.', $price );
		return (int) round( (float) $price * 100 );
	}

	/**
	 * Register the product and order post types.
	 */
	public static function register_types() {
		register_post_type(
			self::PRODUCT,
			array(
				'labels'       => array(
					'name'          => __( '007AJ Shop', '007aj-shop-lite' ),
					'singular_name' => __( 'Product', '007aj-shop-lite' ),
					'menu_name'     => __( '007AJ Shop', '007aj-shop-lite' ),
					'add_new'       => __( 'Add Product', '007aj-shop-lite' ),
					'add_new_item'  => __( 'Add New Product', '007aj-shop-lite' ),
					'edit_item'     => __( 'Edit Product', '007aj-shop-lite' ),
					'all_items'     => __( 'Products', '007aj-shop-lite' ),
					'search_items'  => __( 'Search Products', '007aj-shop-lite' ),
				),
				'public'       => true,
				'has_archive'  => 'store',
				'rewrite'      => array( 'slug' => 'store' ),
				'menu_icon'    => 'dashicons-cart',
				'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
				'show_in_rest' => true,
			)
		);
		register_post_type(
			self::ORDER,
			array(
				'labels'              => array( 'name' => __( 'Orders', '007aj-shop-lite' ) ),
				'public'              => false,
				'show_ui'             => false,
				'exclude_from_search' => true,
				'supports'            => array( 'title' ),
				'rewrite'             => false,
				'query_var'           => false,
			)
		);
	}

	/**
	 * Register shortcodes.
	 */
	public static function register_shortcodes() {
		add_shortcode( 'ajsl_buy', array( __CLASS__, 'shortcode_buy' ) );
		add_shortcode( 'ajsl_products', array( __CLASS__, 'shortcode_products' ) );
		add_shortcode( 'ajsl_receipt', array( 'AJSL_Checkout', 'shortcode_receipt' ) );
	}

	/**
	 * Register (not enqueue) the small stylesheet.
	 */
	public static function register_assets() {
		wp_register_style( 'ajsl-front', AJSL_URL . 'assets/front.css', array(), AJSL_VERSION );
	}

	/**
	 * Create the receipt page when missing.
	 *
	 * @return int Page id.
	 */
	public static function ensure_receipt_page() {
		$settings = self::settings();
		$id       = (int) $settings['receipt_page'];
		if ( $id && 'publish' === get_post_status( $id ) ) {
			return $id;
		}
		$id = wp_insert_post(
			array(
				'post_title'   => __( 'Thank you', '007aj-shop-lite' ),
				'post_content' => '[ajsl_receipt]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			$settings['receipt_page'] = (int) $id;
			update_option( self::OPTION, $settings );
			return (int) $id;
		}
		return 0;
	}

	/**
	 * Buy form for a product.
	 *
	 * @param int $product_id Product id.
	 * @return string HTML.
	 */
	public static function buy_form( $product_id ) {
		$product_id = (int) $product_id;
		if ( self::PRODUCT !== get_post_type( $product_id ) || 'publish' !== get_post_status( $product_id ) ) {
			return '';
		}
		$cents = self::price_cents( $product_id );
		if ( $cents < 50 ) {
			return '';
		}
		$settings = self::settings();
		$label    = (string) get_post_meta( $product_id, '_ajsl_button', true );
		if ( '' === $label ) {
			$label = __( 'Buy now', '007aj-shop-lite' );
		}
		wp_enqueue_style( 'ajsl-front' );
		ob_start();
		?>
		<form class="ajsl-buy" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ajsl_checkout">
			<input type="hidden" name="ajsl_product" value="<?php echo esc_attr( (string) $product_id ); ?>">
			<?php wp_nonce_field( 'ajsl_checkout_' . $product_id, 'ajsl_nonce' ); ?>
			<span class="ajsl-price"><?php echo esc_html( self::money( $cents, $settings['currency'] ) ); ?></span>
			<button type="submit" class="ajsl-button"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Append the buy form to a single product.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function single_product_content( $content ) {
		if ( is_singular( self::PRODUCT ) && in_the_loop() && is_main_query() ) {
			$content .= self::buy_form( get_the_ID() );
		}
		return $content;
	}

	/**
	 * [ajsl_buy id="123"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_buy( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'ajsl_buy' );
		return self::buy_form( absint( $atts['id'] ) );
	}

	/**
	 * [ajsl_products] simple list.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_products( $atts ) {
		$atts  = shortcode_atts( array( 'limit' => 12 ), $atts, 'ajsl_products' );
		$posts = get_posts(
			array(
				'post_type'      => self::PRODUCT,
				'post_status'    => 'publish',
				'posts_per_page' => min( 50, max( 1, absint( $atts['limit'] ) ) ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		if ( ! $posts ) {
			return '';
		}
		wp_enqueue_style( 'ajsl-front' );
		$settings = self::settings();
		$html     = '<ul class="ajsl-list">';
		foreach ( $posts as $post ) {
			$cents = self::price_cents( $post->ID );
			$html .= '<li><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>';
			if ( $cents >= 50 ) {
				$html .= ' <span class="ajsl-price">' . esc_html( self::money( $cents, $settings['currency'] ) ) . '</span>';
			}
			$html .= '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Daily: remove unpaid orders older than 90 days.
	 */
	public static function cleanup() {
		$old = get_posts(
			array(
				'post_type'      => self::ORDER,
				'post_status'    => 'any',
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- capped batch.
				'fields'         => 'ids',
				'date_query'     => array( array( 'before' => '90 days ago' ) ),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small, daily, capped.
					array(
						'key'   => '_ajsl_status',
						'value' => 'pending',
					),
				),
			)
		);
		foreach ( $old as $id ) {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = __( 'When you buy from this site, your payment is handled by Stripe on its own checkout page. This site stores your order (product, amount, date, the email address and name you gave Stripe) so it can send your receipt and let you download your purchase. Card details never reach this site. See stripe.com/privacy for how Stripe handles your data.', '007aj-shop-lite' );
		wp_add_privacy_policy_content( '007AJ Shop Lite', wp_kses_post( wpautop( $text, false ) ) );
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['007aj-shop-lite'] = array(
			'exporter_friendly_name' => __( '007AJ Shop Lite orders', '007aj-shop-lite' ),
			'callback'               => array( __CLASS__, 'export_orders' ),
		);
		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['007aj-shop-lite'] = array(
			'eraser_friendly_name' => __( '007AJ Shop Lite orders', '007aj-shop-lite' ),
			'callback'             => array( __CLASS__, 'erase_orders' ),
		);
		return $erasers;
	}

	/**
	 * Orders for an email address.
	 *
	 * @param string $email Email.
	 * @return int[] Order ids.
	 */
	private static function orders_for_email( $email ) {
		return get_posts(
			array(
				'post_type'      => self::ORDER,
				'post_status'    => 'any',
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- capped batch.
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- privacy request, capped.
					array(
						'key'   => '_ajsl_email',
						'value' => sanitize_email( $email ),
					),
				),
			)
		);
	}

	/**
	 * Export callback.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export_orders( $email ) {
		$data = array();
		foreach ( self::orders_for_email( $email ) as $id ) {
			$data[] = array(
				'group_id'    => 'ajsl-orders',
				'group_label' => __( 'Shop orders', '007aj-shop-lite' ),
				'item_id'     => 'ajsl-order-' . $id,
				'data'        => array(
					array(
						'name'  => __( 'Product', '007aj-shop-lite' ),
						'value' => get_the_title( (int) get_post_meta( $id, '_ajsl_product', true ) ),
					),
					array(
						'name'  => __( 'Amount', '007aj-shop-lite' ),
						'value' => self::money( (int) get_post_meta( $id, '_ajsl_amount', true ), (string) get_post_meta( $id, '_ajsl_currency', true ) ),
					),
					array(
						'name'  => __( 'Name', '007aj-shop-lite' ),
						'value' => (string) get_post_meta( $id, '_ajsl_name', true ),
					),
					array(
						'name'  => __( 'Email', '007aj-shop-lite' ),
						'value' => (string) get_post_meta( $id, '_ajsl_email', true ),
					),
					array(
						'name'  => __( 'Date', '007aj-shop-lite' ),
						'value' => get_the_date( 'c', $id ),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase callback: keeps the sale (amount, date) but removes the person.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase_orders( $email ) {
		$removed = false;
		foreach ( self::orders_for_email( $email ) as $id ) {
			update_post_meta( $id, '_ajsl_email', '' );
			update_post_meta( $id, '_ajsl_name', '' );
			$removed = true;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
