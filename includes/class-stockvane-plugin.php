<?php
/**
 * Plugin bootstrap and settings storage.
 *
 * @package Stockvane
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class STOCKVANE_Plugin {

	const OPTION = 'stockvane_settings';

	/**
	 * Read-only role for AI assistant connections.
	 */
	const VIEWER_ROLE = 'stockvane_insights_viewer';

	/**
	 * Wire everything up.
	 */
	public static function init() {
		self::ensure_viewer_role();
		STOCKVANE_Abilities::init();
		STOCKVANE_Notifications::init();

		STOCKVANE_Server_Cron::init();

		if ( is_admin() ) {
			STOCKVANE_Admin::init();
		}

		add_action( 'admin_notices', array( __CLASS__, 'requirement_notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( STOCKVANE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'abilities'         => array_keys( STOCKVANE_Abilities::definitions() ),
			'log_enabled'       => true,
			'weekly_email'      => false,
			'stock_alert_email' => false,
			'email_to'          => get_option( 'admin_email' ),
			'alert_days'        => 7,
			'sales_window_days' => 30,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$stored = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get_setting( $key ) {
		$settings = self::settings();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Save settings after sanitizing them.
	 *
	 * @param array $values Raw values.
	 */
	public static function save_settings( $values ) {
		$all      = array_keys( STOCKVANE_Abilities::definitions() );
		$current  = self::settings();
		$email    = isset( $values['email_to'] ) ? sanitize_email( $values['email_to'] ) : '';
		$settings = array(
			'abilities'         => isset( $values['abilities'] ) && is_array( $values['abilities'] )
				? array_values( array_intersect( $all, array_map( 'sanitize_text_field', $values['abilities'] ) ) )
				: array(),
			'log_enabled'       => ! empty( $values['log_enabled'] ),
			'weekly_email'      => ! empty( $values['weekly_email'] ),
			'stock_alert_email' => ! empty( $values['stock_alert_email'] ),
			'email_to'          => is_email( $email ) ? $email : $current['email_to'],
			'alert_days'        => isset( $values['alert_days'] ) ? max( 1, min( 60, absint( $values['alert_days'] ) ) ) : $current['alert_days'],
			'sales_window_days' => isset( $values['sales_window_days'] ) ? max( 7, min( 365, absint( $values['sales_window_days'] ) ) ) : $current['sales_window_days'],
		);

		update_option( self::OPTION, $settings, false );
		STOCKVANE_Notifications::reschedule();
	}

	/**
	 * Abilities the site owner has turned on. All of them by default.
	 *
	 * @return string[]
	 */
	public static function enabled_abilities() {
		$enabled = self::get_setting( 'abilities' );
		return is_array( $enabled ) ? $enabled : array();
	}

	/**
	 * Show a notice when WordPress is too old for the Abilities API.
	 */
	public static function requirement_notices() {
		if ( ! current_user_can( 'activate_plugins' ) || function_exists( 'wp_register_ability' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		esc_html_e( 'Stockvane: the reports work, but connecting AI assistants needs WordPress 6.9 or newer. Please update WordPress to use that part.', 'stockvane' );
		echo '</p></div>';
	}

	/**
	 * Links on the plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( STOCKVANE_Admin::url() ) . '">' . esc_html__( 'Open dashboard', 'stockvane' ) . '</a>',
			'<a href="' . esc_url( STOCKVANE_Admin::url( 'connect' ) ) . '">' . esc_html__( 'Connect AI', 'stockvane' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Activation: schedule emails with the saved settings.
	 */
	public static function activate() {
		self::ensure_viewer_role();
		STOCKVANE_Notifications::reschedule();
	}

	/**
	 * Add the read-only role used for AI assistant connections.
	 *
	 * It can log in and view WooCommerce reports, nothing else. The plugin
	 * never creates users with it; the site owner does that if they want to.
	 */
	public static function ensure_viewer_role() {
		if ( get_role( self::VIEWER_ROLE ) ) {
			return;
		}
		add_role(
			self::VIEWER_ROLE,
			__( 'Stockvane Insights Viewer', 'stockvane' ),
			array(
				'read'                     => true,
				'view_woocommerce_reports' => true,
			)
		);
	}

	/**
	 * Deactivation: remove scheduled events.
	 */
	public static function deactivate() {
		STOCKVANE_Notifications::unschedule();
	}
}
