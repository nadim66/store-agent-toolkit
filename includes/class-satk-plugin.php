<?php
/**
 * Plugin bootstrap and settings storage.
 *
 * @package StoreAgentToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class SATK_Plugin {

	const OPTION = 'satk_settings';

	/**
	 * Wire everything up.
	 */
	public static function init() {
		SATK_Abilities::init();
		SATK_Notifications::init();

		if ( is_admin() ) {
			SATK_Admin::init();
			SATK_Server_Cron::init();
		}

		add_action( 'admin_notices', array( __CLASS__, 'requirement_notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SATK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'abilities'         => array_keys( SATK_Abilities::definitions() ),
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
		$all      = array_keys( SATK_Abilities::definitions() );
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
		SATK_Notifications::reschedule();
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
		esc_html_e( 'Store Agent Toolkit: the reports work, but connecting AI assistants needs WordPress 6.9 or newer. Please update WordPress to use that part.', 'store-agent-toolkit' );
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
			'<a href="' . esc_url( SATK_Admin::url() ) . '">' . esc_html__( 'Open dashboard', 'store-agent-toolkit' ) . '</a>',
			'<a href="' . esc_url( SATK_Admin::url( 'connect' ) ) . '">' . esc_html__( 'Connect AI', 'store-agent-toolkit' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Activation: schedule emails with the saved settings.
	 */
	public static function activate() {
		SATK_Notifications::reschedule();
	}

	/**
	 * Deactivation: remove scheduled events.
	 */
	public static function deactivate() {
		SATK_Notifications::unschedule();
	}
}
