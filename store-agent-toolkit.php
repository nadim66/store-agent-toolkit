<?php
/**
 * Plugin Name:       Store Agent Toolkit for WooCommerce
 * Plugin URI:        https://github.com/nadim66/store-agent-toolkit
 * Description:       Read-only store insights for AI agents: sales summaries, stock run-out forecasts, top sellers, slow movers and orders that need attention, exposed through the WordPress Abilities API so Claude, ChatGPT and other MCP clients can answer questions about your store.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Nadim Hossen
 * Author URI:        https://nadim66.github.io/portfolio/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       store-agent-toolkit
 *
 * WC requires at least: 8.0
 *
 * @package StoreAgentToolkit
 */

defined( 'ABSPATH' ) || exit;

define( 'SATK_VERSION', '1.0.0' );
define( 'SATK_FILE', __FILE__ );
define( 'SATK_DIR', plugin_dir_path( __FILE__ ) );

require_once SATK_DIR . 'includes/class-satk-insights.php';
require_once SATK_DIR . 'includes/class-satk-abilities.php';
require_once SATK_DIR . 'includes/class-satk-plugin.php';

// Declare compatibility with WooCommerce High-Performance Order Storage.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

SATK_Plugin::init();
