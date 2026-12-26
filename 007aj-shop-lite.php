<?php
/**
 * Plugin Name:       007AJ Shop Lite – Sell Downloads & Services
 * Plugin URI:        https://007aj.dev/downloads/007aj-shop/
 * Description:       Sell digital downloads and services with Stripe Checkout. Simple products, secure file delivery, email receipts and a basic orders list.
 * Version:           1.0.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            007AJ
 * Author URI:        https://007aj.dev
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       007aj-shop-lite
 * Domain Path:       /languages
 *
 * @package AJSL
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AJSL_VERSION', '1.0.1' );
define( 'AJSL_FILE', __FILE__ );
define( 'AJSL_DIR', plugin_dir_path( __FILE__ ) );
define( 'AJSL_URL', plugin_dir_url( __FILE__ ) );

require_once AJSL_DIR . 'includes/class-ajsl-core.php';
require_once AJSL_DIR . 'includes/class-ajsl-checkout.php';
require_once AJSL_DIR . 'includes/class-ajsl-admin.php';

register_activation_hook( __FILE__, array( 'AJSL_Core', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AJSL_Core', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'AJSL_Core', 'init' ) );
