<?php
/**
 * Email reports: a weekly store summary and a daily stock run-out alert.
 *
 * @package StoreAgentToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scheduled emails.
 */
class SATK_Notifications {

	const WEEKLY_HOOK = 'satk_weekly_report';
	const DAILY_HOOK  = 'satk_daily_stock_alert';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::WEEKLY_HOOK, array( __CLASS__, 'send_weekly_report' ) );
		add_action( self::DAILY_HOOK, array( __CLASS__, 'send_stock_alert' ) );
	}

	/**
	 * Schedule or remove events to match the settings.
	 *
	 * Uses WooCommerce's Action Scheduler when available: it runs in the
	 * background on normal site traffic, so no server cron job is needed.
	 */
	public static function reschedule() {
		self::unschedule();

		if ( SATK_Plugin::get_setting( 'weekly_email' ) ) {
			self::schedule( self::next_local( 'next monday 09:00' ), WEEK_IN_SECONDS, 'weekly', self::WEEKLY_HOOK );
		}
		if ( SATK_Plugin::get_setting( 'stock_alert_email' ) ) {
			self::schedule( self::next_local( 'tomorrow 09:00' ), DAY_IN_SECONDS, 'daily', self::DAILY_HOOK );
		}
	}

	/**
	 * Schedule one recurring event.
	 *
	 * @param int    $timestamp First run.
	 * @param int    $interval  Seconds between runs.
	 * @param string $recurrence WP-Cron recurrence name (fallback).
	 * @param string $hook      Hook.
	 */
	private static function schedule( $timestamp, $interval, $recurrence, $hook ) {
		if ( function_exists( 'as_schedule_recurring_action' ) ) {
			as_schedule_recurring_action( $timestamp, $interval, $hook, array(), 'store-agent-toolkit' );
			return;
		}
		wp_schedule_event( $timestamp, $recurrence, $hook );
	}

	/**
	 * Remove all scheduled events.
	 */
	public static function unschedule() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::WEEKLY_HOOK, array(), 'store-agent-toolkit' );
			as_unschedule_all_actions( self::DAILY_HOOK, array(), 'store-agent-toolkit' );
		}
		wp_clear_scheduled_hook( self::WEEKLY_HOOK );
		wp_clear_scheduled_hook( self::DAILY_HOOK );
	}

	/**
	 * Next run time of a report, or null.
	 *
	 * @param string $hook Hook.
	 * @return int|null
	 */
	public static function next_run( $hook ) {
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			$next = as_next_scheduled_action( $hook, array(), 'store-agent-toolkit' );
			if ( is_int( $next ) ) {
				return $next;
			}
		}
		$next = wp_next_scheduled( $hook );
		return $next ? (int) $next : null;
	}

	/**
	 * Unix time for a relative local time such as "tomorrow 09:00".
	 *
	 * @param string $when Relative time.
	 * @return int
	 */
	private static function next_local( $when ) {
		$date = new DateTimeImmutable( $when, wp_timezone() );
		return $date->getTimestamp();
	}

	/**
	 * Weekly summary email.
	 *
	 * @param bool $force Send even when the setting is off (used by "Send test").
	 * @return bool
	 */
	public static function send_weekly_report( $force = false ) {
		if ( ! $force && ! SATK_Plugin::get_setting( 'weekly_email' ) ) {
			return false;
		}

		$summary = SATK_Insights::sales_summary( array( 'period' => 'last_7_days' ) );
		$top     = SATK_Insights::top_products( array( 'period' => 'last_7_days', 'limit' => 5 ) );
		$stock   = SATK_Insights::stock_forecast(
			array(
				'alert_within_days' => (int) SATK_Plugin::get_setting( 'alert_days' ),
				'sales_window_days' => (int) SATK_Plugin::get_setting( 'sales_window_days' ),
				'limit'             => 10,
			)
		);
		$attn    = SATK_Insights::orders_needing_attention( array( 'limit_per_group' => 5 ) );

		ob_start();
		self::email_header( __( 'Your weekly store summary', 'store-agent-toolkit' ) );

		if ( is_wp_error( $summary ) ) {
			echo '<p>' . esc_html( $summary->get_error_message() ) . '</p>';
		} else {
			$cur = $summary['current'];
			self::kpi_table(
				array(
					__( 'Orders', 'store-agent-toolkit' )          => array( $cur['orders'], $summary['change_percent']['orders'] ),
					__( 'Net sales', 'store-agent-toolkit' )       => array( self::money( $cur['net_sales'] ), $summary['change_percent']['net_sales'] ),
					__( 'Items sold', 'store-agent-toolkit' )      => array( $cur['items_sold'], $summary['change_percent']['items_sold'] ),
					__( 'Avg. order value', 'store-agent-toolkit' ) => array( self::money( $cur['avg_order_value'] ), $summary['change_percent']['avg_order_value'] ),
				)
			);
		}

		if ( ! is_wp_error( $top ) && $top['products'] ) {
			echo '<h3>' . esc_html__( 'Top products this week', 'store-agent-toolkit' ) . '</h3>';
			$rows = array();
			foreach ( $top['products'] as $p ) {
				$rows[] = array( $p['name'], $p['quantity'], self::money( $p['net_revenue'] ) );
			}
			self::table( array( __( 'Product', 'store-agent-toolkit' ), __( 'Sold', 'store-agent-toolkit' ), __( 'Revenue', 'store-agent-toolkit' ) ), $rows );
		}

		if ( ! is_wp_error( $stock ) && $stock['products'] ) {
			echo '<h3>' . esc_html__( 'Running out soon', 'store-agent-toolkit' ) . '</h3>';
			self::stock_rows( $stock['products'] );
		}

		$attention = 0;
		foreach ( $attn['groups'] as $group ) {
			$attention += $group['total'];
		}
		if ( $attention ) {
			echo '<h3>' . esc_html__( 'Orders that need attention', 'store-agent-toolkit' ) . '</h3>';
			echo '<p>' . esc_html( sprintf( /* translators: %d: number of orders */ _n( '%d order needs a look.', '%d orders need a look.', $attention, 'store-agent-toolkit' ), $attention ) ) . '</p>';
		}

		self::email_footer();
		$body = ob_get_clean();

		return self::send(
			/* translators: %s: site name */
			sprintf( __( '[%s] Weekly store summary', 'store-agent-toolkit' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			$body
		);
	}

	/**
	 * Daily stock alert. Sends nothing when no product is running out.
	 *
	 * @param bool $force Send even when the setting is off.
	 * @return bool
	 */
	public static function send_stock_alert( $force = false ) {
		if ( ! $force && ! SATK_Plugin::get_setting( 'stock_alert_email' ) ) {
			return false;
		}

		$days  = (int) SATK_Plugin::get_setting( 'alert_days' );
		$stock = SATK_Insights::stock_forecast(
			array(
				'alert_within_days' => $days,
				'sales_window_days' => (int) SATK_Plugin::get_setting( 'sales_window_days' ),
				'limit'             => 50,
			)
		);

		if ( is_wp_error( $stock ) || ( ! $stock['products'] && ! $force ) ) {
			return false;
		}

		ob_start();
		/* translators: %d: number of days */
		self::email_header( sprintf( __( 'Products running out within %d days', 'store-agent-toolkit' ), $days ) );
		if ( $stock['products'] ) {
			self::stock_rows( $stock['products'] );
		} else {
			echo '<p>' . esc_html__( 'Good news: nothing is running out soon.', 'store-agent-toolkit' ) . '</p>';
		}
		self::email_footer();
		$body = ob_get_clean();

		return self::send(
			/* translators: 1: site name, 2: number of products */
			sprintf( __( '[%1$s] %2$d products running out soon', 'store-agent-toolkit' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), count( $stock['products'] ) ),
			$body
		);
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Send an HTML email.
	 *
	 * @param string $subject Subject.
	 * @param string $body    HTML body.
	 * @return bool
	 */
	private static function send( $subject, $body ) {
		$to = SATK_Plugin::get_setting( 'email_to' );
		if ( ! is_email( $to ) ) {
			return false;
		}
		return wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Format money for emails.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function money( $amount ) {
		return wp_strip_all_tags( html_entity_decode( wc_price( $amount ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Email header.
	 *
	 * @param string $title Title.
	 */
	private static function email_header( $title ) {
		echo '<div style="font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;max-width:640px;margin:0 auto;color:#1d2327">';
		echo '<h2 style="margin:0 0 4px">' . esc_html( $title ) . '</h2>';
		echo '<p style="color:#646970;margin:0 0 16px">' . esc_html( get_bloginfo( 'name' ) ) . '</p>';
	}

	/**
	 * Email footer.
	 */
	private static function email_footer() {
		echo '<p style="margin-top:24px"><a href="' . esc_url( SATK_Admin::url() ) . '">' . esc_html__( 'Open the full dashboard', 'store-agent-toolkit' ) . '</a></p>';
		echo '<p style="color:#8c8f94;font-size:12px">' . esc_html__( 'Sent by Store Agent Toolkit. Turn these emails off under WooCommerce > Store Insights > Settings.', 'store-agent-toolkit' ) . '</p></div>';
	}

	/**
	 * KPI table with change percentages.
	 *
	 * @param array $kpis label => [value, change].
	 */
	private static function kpi_table( $kpis ) {
		echo '<table style="width:100%;border-collapse:collapse"><tr>';
		foreach ( $kpis as $label => $data ) {
			$change = $data[1];
			$color  = null === $change ? '#646970' : ( $change >= 0 ? '#008a20' : '#d63638' );
			$text   = null === $change ? '—' : ( $change >= 0 ? '+' : '' ) . $change . '%';
			echo '<td style="border:1px solid #dcdcde;padding:10px;text-align:center">';
			echo '<div style="font-size:12px;color:#646970">' . esc_html( $label ) . '</div>';
			echo '<div style="font-size:20px;font-weight:600">' . esc_html( (string) $data[0] ) . '</div>';
			echo '<div style="font-size:12px;color:' . esc_attr( $color ) . '">' . esc_html( $text ) . '</div></td>';
		}
		echo '</tr></table>';
		echo '<p style="font-size:12px;color:#646970">' . esc_html__( 'Compared with the 7 days before.', 'store-agent-toolkit' ) . '</p>';
	}

	/**
	 * Stock rows.
	 *
	 * @param array $products Forecast rows.
	 */
	private static function stock_rows( $products ) {
		$rows = array();
		foreach ( $products as $p ) {
			$rows[] = array( $p['name'], $p['stock_quantity'], $p['days_of_stock_left'], $p['estimated_stock_out'], $p['suggested_reorder'] );
		}
		self::table(
			array(
				__( 'Product', 'store-agent-toolkit' ),
				__( 'In stock', 'store-agent-toolkit' ),
				__( 'Days left', 'store-agent-toolkit' ),
				__( 'Runs out', 'store-agent-toolkit' ),
				__( 'Reorder', 'store-agent-toolkit' ),
			),
			$rows
		);
	}

	/**
	 * Simple HTML table.
	 *
	 * @param string[] $head Header cells.
	 * @param array    $rows Rows.
	 */
	private static function table( $head, $rows ) {
		echo '<table style="width:100%;border-collapse:collapse;font-size:14px"><tr>';
		foreach ( $head as $cell ) {
			echo '<th style="text-align:left;border-bottom:2px solid #dcdcde;padding:6px">' . esc_html( $cell ) . '</th>';
		}
		echo '</tr>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td style="border-bottom:1px solid #f0f0f1;padding:6px">' . esc_html( (string) $cell ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</table>';
	}
}
