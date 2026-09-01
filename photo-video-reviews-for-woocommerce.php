<?php
/**
 * Plugin Name: Photo & Video Reviews for WooCommerce — PVR Media Reviews
 * Plugin URI: https://wordpress.org/plugins/pvr-media-reviews-for-woocommerce/
 * Description: Photo and video reviews for WooCommerce with client-side compression.
 * Version: 1.0.3
 * Author: Lebedgor
 * Author URI: https://demo.pv-reviews.site/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pvr-media-reviews-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.1
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 */
defined( 'ABSPATH' ) || exit;

define( 'PVREV_VERSION', '1.0.3' );
define( 'PVREV_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PVREV_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PVREV_PLUGIN_FILE', __FILE__ );

/**
 * Safely parse a JSON array of integer IDs from a raw input string.
 *
 * Handles JSON arrays, comma-separated lists, and single values.
 * All returned values are guaranteed to be positive integers.
 *
 * @param string $raw  Raw input (JSON array, CSV, or single value).
 * @return int[]
 */
function pvrev_ids_list( string $raw ): array {
	$raw = trim( $raw );
	if ( '' === $raw ) {
		return [];
	}

	// Try JSON first.
	if ( in_array( $raw[0], [ '[', '{' ], true ) ) {
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			return array_map( 'absint', $decoded );
		}
	}

	// Fall back to comma-separated.
	$parts = explode( ',', $raw );
	return array_map( 'absint', array_filter( array_map( 'trim', $parts ), 'is_numeric' ) );
}

add_action(
	'plugins_loaded',
	function() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function() {
					echo '<div class="notice notice-error"><p>';
					echo esc_html__(
						'PVR Media Reviews requires WooCommerce to be installed and active.',
						'pvr-media-reviews-for-woocommerce'
					);
					echo '</p></div>';
				}
			);
			return;
		}

		// Load Pro version if available
		if ( file_exists( PVREV_PLUGIN_DIR . 'pro/class-pvr-pro-loader.php' ) ) {
			require_once PVREV_PLUGIN_DIR . 'pro/class-pvr-pro-loader.php';
			if ( class_exists( 'PVREV_Pro_Loader' ) ) {
				PVREV_Pro_Loader::init();
			}
		}

		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-plugin.php';
		PVREV_Plugin::init();
	}
);

register_activation_hook( __FILE__, function() {
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-pvr-installer.php';
    PVREV_Installer::install();
} );

register_deactivation_hook(
	__FILE__,
	function() {
		wp_clear_scheduled_hook( 'pvrev_cleanup_orphans' );
		wp_clear_scheduled_hook( 'pvrev_license_check' );
		wp_clear_scheduled_hook( 'pvrev_cron_send_reminders' );
		wp_clear_scheduled_hook( 'pvrev_cron_cleanup_reminder_queue' );
	}
);
