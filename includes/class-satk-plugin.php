<?php
/**
 * Plugin bootstrap, requirement checks and the settings screen.
 *
 * @package StoreAgentToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class SATK_Plugin {

	const OPTION = 'satk_enabled_abilities';

	/**
	 * Wire everything up.
	 */
	public static function init() {
		SATK_Abilities::init();

		add_action( 'admin_notices', array( __CLASS__, 'requirement_notices' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 99 );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SATK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Abilities the site owner has turned on. All of them by default.
	 *
	 * @return string[]
	 */
	public static function enabled_abilities() {
		$all    = array_keys( SATK_Abilities::definitions() );
		$stored = get_option( self::OPTION, null );

		if ( ! is_array( $stored ) ) {
			return $all;
		}

		return array_values( array_intersect( $all, $stored ) );
	}

	/**
	 * Show a notice when WordPress is too old for the Abilities API.
	 */
	public static function requirement_notices() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		if ( ! function_exists( 'wp_register_ability' ) ) {
			echo '<div class="notice notice-error"><p>';
			esc_html_e( 'Store Agent Toolkit needs WordPress 6.9 or newer (the Abilities API). Please update WordPress.', 'store-agent-toolkit' );
			echo '</p></div>';
		}
	}

	/**
	 * Add the settings page under WooCommerce.
	 */
	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Store Agent Toolkit', 'store-agent-toolkit' ),
			__( 'Store Agent Toolkit', 'store-agent-toolkit' ),
			'manage_woocommerce',
			'store-agent-toolkit',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register the option.
	 */
	public static function register_setting() {
		register_setting(
			'satk_settings',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_enabled' ),
				'default'           => array_keys( SATK_Abilities::definitions() ),
			)
		);
	}

	/**
	 * Keep only known ability names.
	 *
	 * @param mixed $value Submitted value.
	 * @return string[]
	 */
	public static function sanitize_enabled( $value ) {
		$value = is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : array();
		return array_values( array_intersect( array_keys( SATK_Abilities::definitions() ), $value ) );
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=store-agent-toolkit' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'store-agent-toolkit' ) . '</a>' );
		return $links;
	}

	/**
	 * Render the settings and setup page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$enabled      = self::enabled_abilities();
		$has_api      = function_exists( 'wp_register_ability' );
		$has_adapter  = class_exists( '\WP\MCP\Core\McpAdapter' ) || defined( 'WP_MCP_DIR' ) || self::plugin_active( 'mcp-adapter/mcp-adapter.php' );
		$endpoint     = rest_url( 'mcp/mcp-adapter-default-server' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Store Agent Toolkit', 'store-agent-toolkit' ); ?></h1>
			<p><?php esc_html_e( 'Let AI assistants such as Claude or ChatGPT answer questions about your store: how sales are going, what will run out of stock, what sells best, what is not selling, and which orders need attention. Every ability only reads data; nothing in your store is changed.', 'store-agent-toolkit' ); ?></p>

			<h2><?php esc_html_e( 'Status', 'store-agent-toolkit' ); ?></h2>
			<ul>
				<li><?php echo $has_api ? '&#9989; ' : '&#10060; '; esc_html_e( 'WordPress Abilities API (WordPress 6.9+)', 'store-agent-toolkit' ); ?></li>
				<li><?php echo $has_adapter ? '&#9989; ' : '&#9888;&#65039; '; esc_html_e( 'MCP Adapter plugin (needed to connect AI clients over MCP)', 'store-agent-toolkit' ); ?></li>
			</ul>

			<form method="post" action="options.php">
				<?php settings_fields( 'satk_settings' ); ?>
				<h2><?php esc_html_e( 'Abilities', 'store-agent-toolkit' ); ?></h2>
				<p><?php esc_html_e( 'Turn off anything you do not want AI assistants to see. Only users who can view WooCommerce reports can run these abilities.', 'store-agent-toolkit' ); ?></p>
				<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[]" value="" />
				<table class="widefat striped" style="max-width:900px">
					<tbody>
					<?php foreach ( SATK_Abilities::definitions() as $name => $def ) : ?>
						<tr>
							<td style="width:30px">
								<input type="checkbox" id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( self::OPTION ); ?>[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $enabled, true ) ); ?> />
							</td>
							<td>
								<label for="<?php echo esc_attr( $name ); ?>"><strong><?php echo esc_html( $def['label'] ); ?></strong></label><br />
								<code><?php echo esc_html( $name ); ?></code>
								<p class="description"><?php echo esc_html( $def['description'] ); ?></p>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Connect an AI assistant', 'store-agent-toolkit' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Install and activate the free MCP Adapter plugin.', 'store-agent-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Create an application password for a user who can view WooCommerce reports (Users > Profile > Application Passwords).', 'store-agent-toolkit' ); ?></li>
				<li>
					<?php esc_html_e( 'Point your MCP client at this endpoint:', 'store-agent-toolkit' ); ?>
					<br /><code><?php echo esc_html( $endpoint ); ?></code>
				</li>
				<li><?php esc_html_e( 'Or, on a server with WP-CLI, run:', 'store-agent-toolkit' ); ?> <code>wp mcp-adapter serve --server=mcp-adapter-default-server --user=YOUR_ADMIN</code></li>
				<li><?php esc_html_e( 'Ask things like "How were sales this week compared with last week?" or "Which products will run out in the next two weeks?".', 'store-agent-toolkit' ); ?></li>
			</ol>
		</div>
		<?php
	}

	/**
	 * Check if a plugin is active.
	 *
	 * @param string $plugin Plugin basename.
	 * @return bool
	 */
	private static function plugin_active( $plugin ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( $plugin );
	}
}
