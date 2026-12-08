<?php
/**
 * AI activity log: a short history of every ability call.
 *
 * Stored in one non-autoloaded option as a capped list, so no custom
 * database table is needed.
 *
 * @package Stockvane
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activity logger.
 */
class STOCKVANE_Logger {

	const OPTION   = 'stockvane_activity_log';
	const MAX_ROWS = 300;

	/**
	 * Record one ability call.
	 *
	 * @param string $ability Ability name.
	 * @param mixed  $input   Input passed to the ability.
	 * @param bool   $success Whether it returned data.
	 */
	public static function log( $ability, $input, $success ) {
		if ( ! STOCKVANE_Plugin::get_setting( 'log_enabled' ) ) {
			return;
		}

		$rows   = self::all();
		$user   = wp_get_current_user();
		$rows[] = array(
			'time'    => time(),
			'ability' => (string) $ability,
			'user'    => $user && $user->exists() ? $user->user_login : '',
			'source'  => self::source(),
			'input'   => is_array( $input ) && $input ? wp_json_encode( $input ) : '',
			'success' => (bool) $success,
		);

		if ( count( $rows ) > self::MAX_ROWS ) {
			$rows = array_slice( $rows, -self::MAX_ROWS );
		}

		update_option( self::OPTION, $rows, false );
	}

	/**
	 * All rows, oldest first.
	 *
	 * @return array
	 */
	public static function all() {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Newest rows first.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function recent( $limit = 100 ) {
		return array_slice( array_reverse( self::all() ), 0, $limit );
	}

	/**
	 * Delete the whole log.
	 */
	public static function clear() {
		delete_option( self::OPTION );
	}

	/**
	 * Where the call came from.
	 *
	 * @return string
	 */
	private static function source() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'WP-CLI (MCP)';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			return false !== strpos( $uri, '/mcp/' ) ? 'AI assistant (MCP)' : 'REST API';
		}
		return 'Other';
	}
}
