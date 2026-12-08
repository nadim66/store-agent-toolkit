<?php
/**
 * Server cron helper: a guided, copy-paste setup and an automatic check.
 *
 * WP-Cron and Action Scheduler only run when someone visits the site. On
 * quiet sites that can delay the email reports. A real server cron job that
 * calls wp-cron.php every 15 minutes fixes that. This class builds the exact
 * command for this site and notices when the server cron starts calling it,
 * so the settings screen can show "working".
 *
 * Nothing here contacts any outside service.
 *
 * @package Stockvane
 */

defined( 'ABSPATH' ) || exit;

/**
 * Server cron helper.
 */
class STOCKVANE_Server_Cron {

	const OPTION = 'stockvane_server_cron_seen';
	const PARAM  = 'stockvane_ping';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'record_ping' ), 1 );
	}

	/**
	 * The URL the cron job calls.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg(
			array(
				'doing_wp_cron' => '',
				self::PARAM     => '1',
			),
			site_url( 'wp-cron.php' )
		);
	}

	/**
	 * The command the cron job runs.
	 *
	 * @param string $tool wget|curl.
	 * @return string
	 */
	public static function command( $tool = 'wget' ) {
		$url = esc_url_raw( self::url() );
		if ( 'curl' === $tool ) {
			return 'curl -s "' . $url . '" >/dev/null 2>&1';
		}
		return 'wget -q -O - "' . $url . '" >/dev/null 2>&1';
	}

	/**
	 * Likely cPanel address for this site (most hosts redirect /cpanel to it).
	 *
	 * @return string
	 */
	public static function cpanel_url() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return 'https://' . $host . '/cpanel';
	}

	/**
	 * Remember when the server cron last called us.
	 */
	public static function record_ping() {
		if ( ! defined( 'DOING_CRON' ) || ! DOING_CRON ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public cron ping, only stores a timestamp.
		if ( ! isset( $_GET[ self::PARAM ] ) ) {
			return;
		}
		$last = (int) get_option( self::OPTION, 0 );
		if ( time() - $last > 5 * MINUTE_IN_SECONDS ) {
			update_option( self::OPTION, time(), false );
		}
	}

	/**
	 * Status of the server cron.
	 *
	 * @return string working|stale|none
	 */
	public static function status() {
		$last = self::last_seen();
		if ( ! $last ) {
			return 'none';
		}
		return ( time() - $last ) < HOUR_IN_SECONDS ? 'working' : 'stale';
	}

	/**
	 * Last time the server cron called the site.
	 *
	 * @return int
	 */
	public static function last_seen() {
		return (int) get_option( self::OPTION, 0 );
	}
}
