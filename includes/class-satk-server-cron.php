<?php
/**
 * One-click server cron setup through the cPanel API.
 *
 * WP-Cron and Action Scheduler only run when someone visits the site. On
 * quiet sites that can delay the email reports. A real server cron job that
 * calls wp-cron.php every 15 minutes fixes that. This class adds that job
 * through the site owner's own cPanel account when they click a button.
 *
 * The cPanel password or API token is used for this single request only.
 * It is never saved, logged or sent anywhere except the cPanel address the
 * site owner typed in.
 *
 * @package StoreAgentToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Server cron helper.
 */
class SATK_Server_Cron {

	const OPTION = 'satk_server_cron';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_satk_server_cron', array( __CLASS__, 'handle' ) );
	}

	/**
	 * The command the cron job runs.
	 *
	 * @return string
	 */
	public static function command() {
		$url = add_query_arg( 'doing_wp_cron', '', site_url( 'wp-cron.php' ) );
		return 'wget -q -O - "' . esc_url_raw( $url ) . '" >/dev/null 2>&1';
	}

	/**
	 * Best guess for the cPanel address.
	 *
	 * @return string
	 */
	public static function default_url() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return 'https://' . $host . ':2083';
	}

	/**
	 * Saved status (no credentials), or null.
	 *
	 * @return array|null
	 */
	public static function status() {
		$status = get_option( self::OPTION );
		return is_array( $status ) ? $status : null;
	}

	/**
	 * Handle the form.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only site administrators can do this.', 'store-agent-toolkit' ) );
		}
		check_admin_referer( 'satk_server_cron' );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The secret is used as-is for one request and never stored.
		$url      = isset( $_POST['cpanel_url'] ) ? esc_url_raw( wp_unslash( $_POST['cpanel_url'] ) ) : '';
		$username = isset( $_POST['cpanel_user'] ) ? sanitize_user( wp_unslash( $_POST['cpanel_user'] ), true ) : '';
		$secret   = isset( $_POST['cpanel_secret'] ) ? trim( (string) wp_unslash( $_POST['cpanel_secret'] ) ) : '';
		$type     = isset( $_POST['cpanel_auth'] ) && 'token' === $_POST['cpanel_auth'] ? 'token' : 'password';
		// phpcs:enable

		$result = self::add_job( $url, $username, $secret, $type );
		$secret = ''; // Forget it right away.

		if ( is_wp_error( $result ) ) {
			set_transient( 'satk_server_cron_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( SATK_Admin::url( 'settings', array( 'satk_msg' => 'cron_fail' ) ) . '#server-cron' );
			exit;
		}

		update_option(
			self::OPTION,
			array(
				'time'    => time(),
				'host'    => wp_parse_url( $url, PHP_URL_HOST ),
				'user'    => $username,
				'existed' => 'exists' === $result,
			),
			false
		);
		wp_safe_redirect( SATK_Admin::url( 'settings', array( 'satk_msg' => 'cron_ok' ) ) . '#server-cron' );
		exit;
	}

	/**
	 * Add the cron job, unless it is already there.
	 *
	 * @param string $url      cPanel base URL, e.g. https://example.com:2083.
	 * @param string $username cPanel username.
	 * @param string $secret   cPanel password or API token.
	 * @param string $type     password|token.
	 * @return string|WP_Error "added", "exists" or an error.
	 */
	public static function add_job( $url, $username, $secret, $type ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || 'https' !== $parts['scheme'] ) {
			return new WP_Error( 'satk_cpanel_url', __( 'Please enter your cPanel address starting with https://, for example https://yourdomain.com:2083', 'store-agent-toolkit' ) );
		}
		if ( '' === $username || '' === $secret ) {
			return new WP_Error( 'satk_cpanel_login', __( 'Please enter your cPanel username and password (or API token).', 'store-agent-toolkit' ) );
		}

		$base = 'https://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : ':2083' );
		$auth = 'token' === $type
			? 'cpanel ' . $username . ':' . $secret
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
			: 'Basic ' . base64_encode( $username . ':' . $secret );

		// 1. Is the job already there?
		$list = self::call( $base, $auth, 'fetchcron', array() );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		$command = self::command();
		foreach ( (array) $list as $row ) {
			if ( is_array( $row ) && isset( $row['command'] ) && false !== strpos( (string) $row['command'], 'wp-cron.php' ) && false !== strpos( (string) $row['command'], (string) wp_parse_url( site_url(), PHP_URL_HOST ) ) ) {
				return 'exists';
			}
		}

		// 2. Add it: every 15 minutes.
		$added = self::call(
			$base,
			$auth,
			'add_line',
			array(
				'command' => $command,
				'minute'  => '*/15',
				'hour'    => '*',
				'day'     => '*',
				'month'   => '*',
				'weekday' => '*',
			)
		);

		return is_wp_error( $added ) ? $added : 'added';
	}

	/**
	 * Call a cPanel API 2 Cron function.
	 *
	 * @param string $base     Base URL.
	 * @param string $auth     Authorization header.
	 * @param string $func     Function name.
	 * @param array  $args     Arguments.
	 * @return array|WP_Error Data array.
	 */
	private static function call( $base, $auth, $func, $args ) {
		$query = array_merge(
			array(
				'cpanel_jsonapi_apiversion' => 2,
				'cpanel_jsonapi_module'     => 'Cron',
				'cpanel_jsonapi_func'       => $func,
			),
			$args
		);

		$response = wp_remote_get(
			$base . '/json-api/cpanel?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ),
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array( 'Authorization' => $auth ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'satk_cpanel_connect',
				sprintf(
					/* translators: %s: technical error */
					__( 'Could not reach cPanel at that address. Check the address and port (usually 2083). Technical details: %s', 'store-agent-toolkit' ),
					$response->get_error_message()
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'satk_cpanel_auth', __( 'cPanel did not accept the username or password/token. Please check them and try again.', 'store-agent-toolkit' ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) || ! isset( $body['cpanelresult'] ) ) {
			return new WP_Error( 'satk_cpanel_response', __( 'cPanel sent an unexpected answer. Your host may not allow this; you can add the cron job by hand with the command shown below.', 'store-agent-toolkit' ) );
		}

		$result = $body['cpanelresult'];
		if ( ! empty( $result['error'] ) ) {
			return new WP_Error( 'satk_cpanel_error', sanitize_text_field( (string) $result['error'] ) );
		}

		return isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
	}
}
