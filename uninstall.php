<?php
/**
 * Uninstall: remove the settings and the schedule. Products, orders and uploaded files are kept
 * so that deleting the plugin by accident never destroys sales records.
 *
 * @package AJSL
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ajsl_settings' );
wp_clear_scheduled_hook( 'ajsl_daily' );
