<?php
/**
 * Plugin Name:       Stockvane – Stock Forecast & Sales Insights for WooCommerce
 * Description:       Store insights dashboard for WooCommerce: stock run-out forecast with reorder suggestions, best sellers, slow movers, orders that need attention, weekly email reports and read-only abilities that AI assistants can use to answer questions about your store.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Nadim Hossen
 * Author URI:        https://nadim66.github.io/portfolio/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stockvane
 *
 * WC requires at least: 8.0
 *
 * @package Stockvane
 */

defined( 'ABSPATH' ) || exit;

define( 'STOCKVANE_VERSION', '1.0.0' );
define( 'STOCKVANE_FILE', __FILE__ );
define( 'STOCKVANE_DIR', plugin_dir_path( __FILE__ ) );

require_once STOCKVANE_DIR . 'includes/class-stockvane-insights.php';
require_once STOCKVANE_DIR . 'includes/class-stockvane-logger.php';
require_once STOCKVANE_DIR . 'includes/class-stockvane-abilities.php';
require_once STOCKVANE_DIR . 'includes/class-stockvane-notifications.php';
require_once STOCKVANE_DIR . 'includes/class-stockvane-server-cron.php';
require_once STOCKVANE_DIR . 'includes/class-stockvane-admin.php';
require_once STOCKVANE_DIR . 'includes/class-stockvane-plugin.php';

// Declare compatibility with WooCommerce High-Performance Order Storage.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'STOCKVANE_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'STOCKVANE_Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		STOCKVANE_Plugin::init();
	}
);
