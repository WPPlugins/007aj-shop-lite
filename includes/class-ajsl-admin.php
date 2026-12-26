<?php
/**
 * Admin: product box, orders list, settings.
 *
 * @package AJSL
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class.
 */
class AJSL_Admin {

	/**
	 * Hook everything up.
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_notices', array( __CLASS__, 'upload_notice' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . AJSL_Core::PRODUCT, array( __CLASS__, 'save_box' ), 10, 2 );
		add_action( 'post_edit_form_tag', array( __CLASS__, 'form_tag' ) );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'classic_editor' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AJSL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . AJSL_Core::PRODUCT . '&page=ajsl-settings' ) ) . '">' . esc_html__( 'Settings', '007aj-shop-lite' ) . '</a>' );
		return $links;
	}

	/**
	 * Small admin stylesheet on our screens only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false !== strpos( (string) $hook, 'ajsl-' ) ) {
			wp_enqueue_style( 'ajsl-admin', AJSL_URL . 'assets/admin.css', array(), AJSL_VERSION );
		}
	}

	/**
	 * Submenus.
	 */
	public static function menu() {
		$parent = 'edit.php?post_type=' . AJSL_Core::PRODUCT;
		add_submenu_page( $parent, __( 'Orders', '007aj-shop-lite' ), __( 'Orders', '007aj-shop-lite' ), 'manage_options', 'ajsl-orders', array( __CLASS__, 'page_orders' ) );
		add_submenu_page( $parent, __( 'Settings', '007aj-shop-lite' ), __( 'Settings', '007aj-shop-lite' ), 'manage_options', 'ajsl-settings', array( __CLASS__, 'page_settings' ) );
	}

	/**
	 * Register the settings option.
	 */
	public static function register_settings() {
		register_setting(
			'ajsl_settings_group',
			AJSL_Core::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize the settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$old   = AJSL_Core::settings();
		$input = is_array( $input ) ? $input : array();
		$out   = $old;

		if ( ! empty( $input['clear_keys'] ) ) {
			$out['secret_key']     = '';
			$out['webhook_secret'] = '';
		} else {
			$sk = isset( $input['secret_key'] ) ? trim( sanitize_text_field( $input['secret_key'] ) ) : '';
			if ( '' !== $sk ) {
				if ( preg_match( '/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/', $sk ) ) {
					$out['secret_key'] = $sk;
				} else {
					add_settings_error( AJSL_Core::OPTION, 'ajsl_sk', __( 'That does not look like a Stripe secret key (it starts with sk_test_ or sk_live_). The old key was kept.', '007aj-shop-lite' ) );
				}
			}
			$wh = isset( $input['webhook_secret'] ) ? trim( sanitize_text_field( $input['webhook_secret'] ) ) : '';
			if ( '' !== $wh ) {
				if ( preg_match( '/^whsec_[A-Za-z0-9]+$/', $wh ) ) {
					$out['webhook_secret'] = $wh;
				} else {
					add_settings_error( AJSL_Core::OPTION, 'ajsl_wh', __( 'That does not look like a webhook signing secret (it starts with whsec_). The old one was kept.', '007aj-shop-lite' ) );
				}
			}
		}

		$currency = isset( $input['currency'] ) ? strtolower( sanitize_text_field( $input['currency'] ) ) : $old['currency'];
		if ( isset( AJSL_Core::currencies()[ $currency ] ) ) {
			$out['currency'] = $currency;
		}
		$page = isset( $input['receipt_page'] ) ? absint( $input['receipt_page'] ) : 0;
		if ( $page && 'page' === get_post_type( $page ) && 'publish' === get_post_status( $page ) ) {
			$out['receipt_page'] = $page;
		}
		$out['notify_email'] = isset( $input['notify_email'] ) ? sanitize_email( $input['notify_email'] ) : '';
		return $out;
	}

	/**
	 * Add the product details box.
	 */
	public static function add_box() {
		add_meta_box( 'ajsl_details', __( 'Product details', '007aj-shop-lite' ), array( __CLASS__, 'render_box' ), AJSL_Core::PRODUCT, 'normal', 'high' );
	}

	/**
	 * Show a failed file upload message once.
	 */
	public static function upload_notice() {
		$key = 'ajsl_upload_err_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( $msg ) {
			delete_transient( $key );
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( /* translators: %s: error message. */ __( 'The product file was not saved: %s', '007aj-shop-lite' ), (string) $msg ) ) . '</p></div>';
		}
	}

	/**
	 * Products use the classic editor so the details and file upload sit right under the description.
	 *
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function classic_editor( $use_block_editor, $post_type ) {
		return AJSL_Core::PRODUCT === $post_type ? false : $use_block_editor;
	}

	/**
	 * Allow file upload on the product form.
	 */
	public static function form_tag() {
		if ( AJSL_Core::PRODUCT === get_post_type() ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	/**
	 * Render the product details box.
	 *
	 * @param WP_Post $post Product.
	 */
	public static function render_box( $post ) {
		wp_nonce_field( 'ajsl_save_product', 'ajsl_product_nonce' );
		$price    = (string) get_post_meta( $post->ID, '_ajsl_price', true );
		$button   = (string) get_post_meta( $post->ID, '_ajsl_button', true );
		$file     = (string) get_post_meta( $post->ID, '_ajsl_file_label', true );
		$url      = (string) get_post_meta( $post->ID, '_ajsl_file_url', true );
		$settings = AJSL_Core::settings();
		?>
		<table class="form-table ajsl-box" role="presentation">
			<tr>
				<th scope="row"><label for="ajsl_price"><?php echo esc_html( sprintf( /* translators: %s: currency code. */ __( 'Price (%s)', '007aj-shop-lite' ), strtoupper( $settings['currency'] ) ) ); ?></label></th>
				<td><input type="text" id="ajsl_price" name="ajsl_price" value="<?php echo esc_attr( $price ); ?>" size="10" inputmode="decimal" placeholder="29.00">
				<p class="description"><?php esc_html_e( 'One-time price. Stripe needs at least 0.50.', '007aj-shop-lite' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="ajsl_button"><?php esc_html_e( 'Button text', '007aj-shop-lite' ); ?></label></th>
				<td><input type="text" id="ajsl_button" name="ajsl_button" value="<?php echo esc_attr( $button ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Buy now', '007aj-shop-lite' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="ajsl_file"><?php esc_html_e( 'File to deliver', '007aj-shop-lite' ); ?></label></th>
				<td>
					<?php if ( '' !== $file ) : ?>
						<p><?php echo esc_html( sprintf( /* translators: %s: file name. */ __( 'Current file: %s', '007aj-shop-lite' ), $file ) ); ?>
						&nbsp;<label><input type="checkbox" name="ajsl_remove_file" value="1"> <?php esc_html_e( 'Remove it', '007aj-shop-lite' ); ?></label></p>
					<?php endif; ?>
					<input type="file" id="ajsl_file" name="ajsl_file">
					<p class="description"><?php esc_html_e( 'Optional. Stored in a private folder and shown only after payment. Leave empty for a service.', '007aj-shop-lite' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ajsl_file_url"><?php esc_html_e( 'Or a download link', '007aj-shop-lite' ); ?></label></th>
				<td><input type="url" id="ajsl_file_url" name="ajsl_file_url" value="<?php echo esc_attr( $url ); ?>" class="large-text" placeholder="https://">
				<p class="description"><?php esc_html_e( 'Optional. A link to a file you host elsewhere. Buyers are sent there after payment. An uploaded file wins over a link.', '007aj-shop-lite' ); ?></p></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save product details.
	 *
	 * @param int     $post_id Product id.
	 * @param WP_Post $post    Product.
	 */
	public static function save_box( $post_id, $post ) {
		$nonce = isset( $_POST['ajsl_product_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ajsl_product_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ajsl_save_product' ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) || AJSL_Core::PRODUCT !== $post->post_type ) {
			return;
		}
		$price = isset( $_POST['ajsl_price'] ) ? sanitize_text_field( wp_unslash( $_POST['ajsl_price'] ) ) : '';
		$price = preg_replace( '/[^0-9.,]/', '', $price );
		update_post_meta( $post_id, '_ajsl_price', $price );
		update_post_meta( $post_id, '_ajsl_button', isset( $_POST['ajsl_button'] ) ? sanitize_text_field( wp_unslash( $_POST['ajsl_button'] ) ) : '' );
		update_post_meta( $post_id, '_ajsl_file_url', isset( $_POST['ajsl_file_url'] ) ? esc_url_raw( wp_unslash( $_POST['ajsl_file_url'] ) ) : '' );

		if ( ! empty( $_POST['ajsl_remove_file'] ) ) {
			self::remove_file( $post_id );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the upload array is validated by wp_handle_upload() below.
		if ( ! empty( $_FILES['ajsl_file']['name'] ) && is_array( $_FILES['ajsl_file'] ) ) {
			self::store_file( $post_id, $_FILES['ajsl_file'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		}
	}

	/**
	 * Delete the stored private file of a product.
	 *
	 * @param int $post_id Product id.
	 */
	private static function remove_file( $post_id ) {
		$name = (string) get_post_meta( $post_id, '_ajsl_file_name', true );
		if ( '' !== $name ) {
			$path = AJSL_Checkout::private_dir() . '/' . basename( $name );
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
		delete_post_meta( $post_id, '_ajsl_file_name' );
		delete_post_meta( $post_id, '_ajsl_file_label' );
	}

	/**
	 * Make the private folder and protect it.
	 */
	private static function prepare_private_dir() {
		$dir = AJSL_Checkout::private_dir();
		wp_mkdir_p( $dir );
		if ( ! is_file( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tiny guard file.
		}
		if ( ! is_file( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tiny guard file.
		}
	}

	/**
	 * Point uploads at the private folder.
	 *
	 * @param array $dirs Upload dirs.
	 * @return array
	 */
	public static function private_upload_dir( $dirs ) {
		$dirs['path']   = untrailingslashit( $dirs['basedir'] ) . '/ajsl-private';
		$dirs['url']    = $dirs['baseurl'] . '/ajsl-private';
		$dirs['subdir'] = '/ajsl-private';
		return $dirs;
	}

	/**
	 * Store an uploaded product file.
	 *
	 * @param int   $post_id Product id.
	 * @param array $file    One entry of the upload array.
	 */
	private static function store_file( $post_id, $file ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		self::prepare_private_dir();
		add_filter( 'upload_dir', array( __CLASS__, 'private_upload_dir' ) );
		$result = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'unique_filename_callback' => array( __CLASS__, 'unique_name' ),
			)
		);
		remove_filter( 'upload_dir', array( __CLASS__, 'private_upload_dir' ) );
		if ( ! is_array( $result ) || isset( $result['error'] ) || empty( $result['file'] ) ) {
			set_transient( 'ajsl_upload_err_' . get_current_user_id(), isset( $result['error'] ) ? (string) $result['error'] : __( 'The upload failed.', '007aj-shop-lite' ), 60 );
			return;
		}
		self::remove_file( $post_id );
		update_post_meta( $post_id, '_ajsl_file_name', basename( $result['file'] ) );
		update_post_meta( $post_id, '_ajsl_file_label', sanitize_file_name( isset( $file['name'] ) ? (string) $file['name'] : basename( $result['file'] ) ) );
	}

	/**
	 * Unguessable file names in the private folder.
	 *
	 * @param string $dir  Directory.
	 * @param string $name Original name.
	 * @param string $ext  Extension with dot.
	 * @return string
	 */
	public static function unique_name( $dir, $name, $ext ) {
		unset( $dir );
		return wp_generate_password( 12, false ) . '-' . sanitize_file_name( wp_basename( $name, $ext ) ) . $ext;
	}

	/**
	 * Orders screen.
	 */
	public static function page_orders() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$status  = 'all';
		$paged   = 1;
		$allowed = array( 'all', 'paid', 'pending' );
		// Read-only list filters, used only when the link carries a valid nonce for this screen.
		$list_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( wp_verify_nonce( $list_nonce, 'ajsl_orders_list' ) ) {
			if ( isset( $_GET['ajsl_status'] ) && in_array( sanitize_key( wp_unslash( $_GET['ajsl_status'] ) ), $allowed, true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified above.
				$status = sanitize_key( wp_unslash( $_GET['ajsl_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified above.
			}
			if ( isset( $_GET['paged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified above.
				$paged = max( 1, absint( $_GET['paged'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified above.
			}
		}

		// Totals (capped at the newest 5000 orders to stay light).
		$all       = get_posts(
			array(
				'post_type'      => AJSL_Core::ORDER,
				'post_status'    => 'any',
				'posts_per_page' => 5000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- admin totals, capped, read only.
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$cut       = time() - 30 * DAY_IN_SECONDS;
		$tot       = array(
			'paid'    => array( 0, 0 ),
			'pending' => array( 0, 0 ),
			'rev'     => array( 0, 0 ),
		);
		$currency  = AJSL_Core::settings()['currency'];
		$list_rows = array();
		foreach ( $all as $order ) {
			$st     = (string) get_post_meta( $order->ID, '_ajsl_status', true );
			$amount = (int) get_post_meta( $order->ID, '_ajsl_amount', true );
			$recent = strtotime( $order->post_date_gmt . ' UTC' ) >= $cut ? 1 : 0;
			foreach ( array( 0, $recent ? 1 : null ) as $i ) {
				if ( null === $i ) {
					continue;
				}
				if ( 'paid' === $st ) {
					++$tot['paid'][ $i ];
					$tot['rev'][ $i ] += $amount;
				} else {
					++$tot['pending'][ $i ];
				}
			}
			if ( 'all' === $status || $status === $st ) {
				$list_rows[] = $order;
			}
		}
		$per     = 20;
		$pages   = max( 1, (int) ceil( count( $list_rows ) / $per ) );
		$paged   = min( $paged, $pages );
		$slice   = array_slice( $list_rows, ( $paged - 1 ) * $per, $per );
		$started = $tot['paid'][0] + $tot['pending'][0];
		$rate    = $started ? round( 100 * $tot['paid'][0] / $started ) : 0;
		$base    = admin_url( 'edit.php?post_type=' . AJSL_Core::PRODUCT . '&page=ajsl-orders' );
		?>
		<div class="wrap ajsl-wrap">
			<h1><?php esc_html_e( 'Orders', '007aj-shop-lite' ); ?></h1>
			<div class="ajsl-cards">
				<div class="ajsl-card"><span><?php esc_html_e( 'Paid orders', '007aj-shop-lite' ); ?></span><strong><?php echo esc_html( number_format_i18n( $tot['paid'][0] ) ); ?></strong><em><?php echo esc_html( sprintf( /* translators: %s: number. */ __( '%s in the last 30 days', '007aj-shop-lite' ), number_format_i18n( $tot['paid'][1] ) ) ); ?></em></div>
				<div class="ajsl-card"><span><?php esc_html_e( 'Revenue', '007aj-shop-lite' ); ?></span><strong><?php echo esc_html( AJSL_Core::money( $tot['rev'][0], $currency ) ); ?></strong><em><?php echo esc_html( sprintf( /* translators: %s: amount. */ __( '%s in the last 30 days', '007aj-shop-lite' ), AJSL_Core::money( $tot['rev'][1], $currency ) ) ); ?></em></div>
				<div class="ajsl-card"><span><?php esc_html_e( 'Started, not paid', '007aj-shop-lite' ); ?></span><strong><?php echo esc_html( number_format_i18n( $tot['pending'][0] ) ); ?></strong><em><?php echo esc_html( sprintf( /* translators: %s: number. */ __( '%s in the last 30 days', '007aj-shop-lite' ), number_format_i18n( $tot['pending'][1] ) ) ); ?></em></div>
				<div class="ajsl-card"><span><?php esc_html_e( 'Completed checkouts', '007aj-shop-lite' ); ?></span><strong><?php echo esc_html( $rate . '%' ); ?></strong><em><?php esc_html_e( 'paid out of all started', '007aj-shop-lite' ); ?></em></div>
			</div>
			<p class="ajsl-filter">
				<?php
				foreach ( array(
					'all'     => __( 'All', '007aj-shop-lite' ),
					'paid'    => __( 'Paid', '007aj-shop-lite' ),
					'pending' => __( 'Started, not paid', '007aj-shop-lite' ),
				) as $key => $label ) {
					printf(
						'<a href="%1$s" class="%2$s">%3$s</a> ',
						esc_url( wp_nonce_url( add_query_arg( 'ajsl_status', $key, $base ), 'ajsl_orders_list' ) ),
						esc_attr( $key === $status ? 'button button-primary' : 'button' ),
						esc_html( $label )
					);
				}
				?>
			</p>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Order', '007aj-shop-lite' ); ?></th>
					<th><?php esc_html_e( 'Date', '007aj-shop-lite' ); ?></th>
					<th><?php esc_html_e( 'Product', '007aj-shop-lite' ); ?></th>
					<th><?php esc_html_e( 'Customer', '007aj-shop-lite' ); ?></th>
					<th><?php esc_html_e( 'Amount', '007aj-shop-lite' ); ?></th>
					<th><?php esc_html_e( 'Status', '007aj-shop-lite' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $slice ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No orders yet.', '007aj-shop-lite' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $slice as $order ) : ?>
					<?php $st = (string) get_post_meta( $order->ID, '_ajsl_status', true ); ?>
					<tr>
						<td>#<?php echo esc_html( (string) $order->ID ); ?></td>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $order->post_date_gmt . ' UTC' ) ) ); ?></td>
						<td><?php echo esc_html( get_the_title( (int) get_post_meta( $order->ID, '_ajsl_product', true ) ) ); ?></td>
						<td><?php echo esc_html( (string) get_post_meta( $order->ID, '_ajsl_email', true ) ); ?></td>
						<td><?php echo esc_html( AJSL_Core::money( (int) get_post_meta( $order->ID, '_ajsl_amount', true ), (string) get_post_meta( $order->ID, '_ajsl_currency', true ) ) ); ?></td>
						<td><?php echo esc_html( 'paid' === $st ? __( 'Paid', '007aj-shop-lite' ) : __( 'Started, not paid', '007aj-shop-lite' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg(
								array(
								'paged'       => '%#%',
								'ajsl_status' => $status,
									'_wpnonce'    => wp_create_nonce( 'ajsl_orders_list' ),
								),
								$base
							), // phpcs:ignore WordPress.Arrays.MultipleStatementAlignment
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						)
					)
				);
				echo '</div></div>';
			}
			?>
		</div>
		<?php
	}

	/**
	 * Settings screen.
	 */
	public static function page_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = AJSL_Core::settings();
		$name = AJSL_Core::OPTION;
		$hint = static function ( $value ) {
			return '' === $value ? __( 'Not set', '007aj-shop-lite' ) : sprintf( /* translators: %s: last four characters. */ __( 'Saved (ends in %s)', '007aj-shop-lite' ), substr( $value, -4 ) );
		};
		?>
		<div class="wrap ajsl-wrap">
			<h1><?php esc_html_e( '007AJ Shop Lite settings', '007aj-shop-lite' ); ?></h1>
			<?php settings_errors( AJSL_Core::OPTION ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'ajsl_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ajsl_sk"><?php esc_html_e( 'Stripe secret key', '007aj-shop-lite' ); ?></label></th>
						<td><input type="password" id="ajsl_sk" name="<?php echo esc_attr( $name ); ?>[secret_key]" value="" class="regular-text" autocomplete="new-password" placeholder="sk_live_... / sk_test_...">
						<p class="description"><?php echo esc_html( $hint( (string) $s['secret_key'] ) ); ?>. <?php esc_html_e( 'Leave empty to keep the saved key. Use a test key (sk_test_) first.', '007aj-shop-lite' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ajsl_wh"><?php esc_html_e( 'Webhook signing secret', '007aj-shop-lite' ); ?></label></th>
						<td><input type="password" id="ajsl_wh" name="<?php echo esc_attr( $name ); ?>[webhook_secret]" value="" class="regular-text" autocomplete="new-password" placeholder="whsec_...">
						<p class="description"><?php echo esc_html( $hint( (string) $s['webhook_secret'] ) ); ?>. <?php esc_html_e( 'In Stripe, add a webhook endpoint with this URL and the events checkout.session.completed and checkout.session.async_payment_succeeded:', '007aj-shop-lite' ); ?>
						<br><code><?php echo esc_html( AJSL_Checkout::webhook_url() ); ?></code></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ajsl_cur"><?php esc_html_e( 'Currency', '007aj-shop-lite' ); ?></label></th>
						<td><select id="ajsl_cur" name="<?php echo esc_attr( $name ); ?>[currency]">
							<?php foreach ( AJSL_Core::currencies() as $code => $symbol ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['currency'], $code ); ?>><?php echo esc_html( strtoupper( $code ) . ' (' . trim( $symbol ) . ')' ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th scope="row"><label for="ajsl_page"><?php esc_html_e( 'Thank-you page', '007aj-shop-lite' ); ?></label></th>
						<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'     => esc_attr( $name ) . '[receipt_page]',
								'id'       => 'ajsl_page',
								'selected' => (int) $s['receipt_page'],
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'The page that contains the [ajsl_receipt] shortcode. It was created for you.', '007aj-shop-lite' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ajsl_mail"><?php esc_html_e( 'Order notification email', '007aj-shop-lite' ); ?></label></th>
						<td><input type="email" id="ajsl_mail" name="<?php echo esc_attr( $name ); ?>[notify_email]" value="<?php echo esc_attr( (string) $s['notify_email'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Remove saved keys', '007aj-shop-lite' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[clear_keys]" value="1"> <?php esc_html_e( 'Delete the saved Stripe keys when I press Save', '007aj-shop-lite' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p class="description"><?php esc_html_e( 'Add a product under 007AJ Shop > Add Product. Shortcodes: [ajsl_buy id="123"] shows a buy button anywhere, [ajsl_products] lists your products.', '007aj-shop-lite' ); ?></p>
			<p class="ajsl-upgrade"><a href="https://007aj.dev/downloads/007aj-shop/" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to 007AJ Shop', '007aj-shop-lite' ); ?></a></p>
		</div>
		<?php
	}
}
