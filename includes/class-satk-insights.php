<?php
/**
 * Read-only store insight queries.
 *
 * Sales numbers come from the WooCommerce Analytics lookup tables
 * (wc_order_stats and wc_order_product_lookup), which WooCommerce keeps
 * up to date in the background. They are fast to query even on large stores.
 *
 * @package StoreAgentToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Computes insights. Every method only reads data.
 */
class SATK_Insights {

	const MAX_LIMIT = 100;

	/**
	 * Periods accepted by the period-based abilities.
	 *
	 * @return string[]
	 */
	public static function periods() {
		return array( 'today', 'yesterday', 'last_7_days', 'last_30_days', 'this_month', 'last_month', 'custom' );
	}

	/**
	 * Sales summary for a period, compared with the period just before it.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function sales_summary( $input ) {
		$check = self::check_analytics_tables();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$range = self::resolve_period( $input );
		if ( is_wp_error( $range ) ) {
			return $range;
		}

		$current  = self::sales_totals( $range['start'], $range['end'] );
		$previous = self::sales_totals( $range['previous_start'], $range['previous_end'] );

		return array(
			'period'          => array(
				'start' => $range['start'],
				'end'   => $range['end'],
			),
			'previous_period' => array(
				'start' => $range['previous_start'],
				'end'   => $range['previous_end'],
			),
			'currency'        => get_woocommerce_currency(),
			'current'         => $current,
			'previous'        => $previous,
			'change_percent'  => array(
				'orders'          => self::percent_change( $previous['orders'], $current['orders'] ),
				'net_sales'       => self::percent_change( $previous['net_sales'], $current['net_sales'] ),
				'items_sold'      => self::percent_change( $previous['items_sold'], $current['items_sold'] ),
				'avg_order_value' => self::percent_change( $previous['avg_order_value'], $current['avg_order_value'] ),
			),
		);
	}

	/**
	 * Products that will run out of stock soon, based on recent sales speed.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function stock_forecast( $input ) {
		$check = self::check_analytics_tables();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$input          = is_array( $input ) ? $input : array();
		$window_days    = self::int_between( $input, 'sales_window_days', 30, 7, 365 );
		$threshold_days = self::int_between( $input, 'alert_within_days', 14, 1, 365 );
		$limit          = self::int_between( $input, 'limit', 20, 1, self::MAX_LIMIT );

		$end   = current_time( 'mysql' );
		$start = gmdate( 'Y-m-d H:i:s', strtotime( $end ) - $window_days * DAY_IN_SECONDS );
		$sold  = self::quantities_sold( $start, $end );

		$products = wc_get_products(
			array(
				'status'       => 'publish',
				'type'         => array( 'simple', 'variation' ),
				'manage_stock' => true,
				'limit'        => 500,
				'return'       => 'objects',
			)
		);

		$rows = array();
		foreach ( $products as $product ) {
			$stock = (float) $product->get_stock_quantity();
			$id    = $product->get_id();
			$qty   = isset( $sold[ $id ] ) ? (float) $sold[ $id ] : 0.0;
			$daily = $qty / $window_days;

			if ( $stock <= 0 ) {
				$days_left = 0.0;
			} elseif ( $daily > 0 ) {
				$days_left = $stock / $daily;
			} else {
				continue; // In stock and not selling: never runs out at this speed.
			}

			if ( $days_left > $threshold_days ) {
				continue;
			}

			$rows[] = array(
				'product_id'          => $id,
				'name'                => $product->get_name(),
				'sku'                 => (string) $product->get_sku(),
				'stock_quantity'      => $stock,
				'sold_in_window'      => $qty,
				'avg_daily_sales'     => round( $daily, 2 ),
				'days_of_stock_left'  => round( $days_left, 1 ),
				'estimated_stock_out' => $stock <= 0 ? 'now' : wp_date( 'Y-m-d', time() + (int) round( $days_left * DAY_IN_SECONDS ) ),
				'suggested_reorder'   => (int) max( 0, ceil( $daily * $window_days - $stock ) ),
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['days_of_stock_left'] <=> $b['days_of_stock_left'];
			}
		);

		return array(
			'sales_window_days' => $window_days,
			'alert_within_days' => $threshold_days,
			'products_checked'  => count( $products ),
			'products'          => array_slice( $rows, 0, $limit ),
		);
	}

	/**
	 * Best-selling products for a period.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function top_products( $input ) {
		global $wpdb;

		$check = self::check_analytics_tables();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$range = self::resolve_period( $input );
		if ( is_wp_error( $range ) ) {
			return $range;
		}

		$input    = is_array( $input ) ? $input : array();
		$limit    = self::int_between( $input, 'limit', 10, 1, self::MAX_LIMIT );
		$order_by = ( isset( $input['order_by'] ) && 'revenue' === $input['order_by'] ) ? 'revenue' : 'quantity';
		$order    = 'revenue' === $order_by ? 'revenue DESC' : 'quantity DESC';

		$statuses     = self::paid_statuses();
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$lookup       = $wpdb->prefix . 'wc_order_product_lookup';
		$stats        = $wpdb->prefix . 'wc_order_stats';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from $wpdb->prefix; all values are placeholders.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT IF(l.variation_id > 0, l.variation_id, l.product_id) AS item_id,
					SUM(l.product_qty) AS quantity,
					SUM(l.product_net_revenue) AS revenue,
					COUNT(DISTINCT l.order_id) AS orders
				FROM {$lookup} l
				INNER JOIN {$stats} s ON s.order_id = l.order_id
				WHERE s.status IN ({$placeholders})
					AND l.date_created >= %s AND l.date_created <= %s
				GROUP BY item_id
				ORDER BY {$order}
				LIMIT %d",
				array_merge( $statuses, array( $range['start'], $range['end'], $limit ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		$products = array();
		foreach ( (array) $results as $row ) {
			$product    = wc_get_product( (int) $row['item_id'] );
			$products[] = array(
				'product_id'  => (int) $row['item_id'],
				'name'        => $product ? $product->get_name() : __( '(deleted product)', 'store-agent-toolkit' ),
				'sku'         => $product ? (string) $product->get_sku() : '',
				'quantity'    => (float) $row['quantity'],
				'net_revenue' => round( (float) $row['revenue'], 2 ),
				'orders'      => (int) $row['orders'],
			);
		}

		return array(
			'period'   => array(
				'start' => $range['start'],
				'end'   => $range['end'],
			),
			'order_by' => $order_by,
			'currency' => get_woocommerce_currency(),
			'products' => $products,
		);
	}

	/**
	 * In-stock products with no sales in the last N days.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function slow_movers( $input ) {
		$check = self::check_analytics_tables();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$input = is_array( $input ) ? $input : array();
		$days  = self::int_between( $input, 'days_without_sales', 60, 7, 730 );
		$limit = self::int_between( $input, 'limit', 20, 1, self::MAX_LIMIT );

		$end   = current_time( 'mysql' );
		$start = gmdate( 'Y-m-d H:i:s', strtotime( $end ) - $days * DAY_IN_SECONDS );
		$sold  = self::quantities_sold( $start, $end, true );

		$candidates = wc_get_products(
			array(
				'status'       => 'publish',
				'stock_status' => 'instock',
				'limit'        => 500,
				'orderby'      => 'date',
				'order'        => 'ASC',
				'return'       => 'objects',
			)
		);

		$rows = array();
		foreach ( $candidates as $product ) {
			$id = $product->get_id();
			if ( isset( $sold[ $id ] ) ) {
				continue;
			}
			$created = $product->get_date_created();
			if ( $created && $created->getTimestamp() > time() - $days * DAY_IN_SECONDS ) {
				continue; // Too new to judge.
			}
			$rows[] = array(
				'product_id'     => $id,
				'name'           => $product->get_name(),
				'sku'            => (string) $product->get_sku(),
				'type'           => $product->get_type(),
				'price'          => (string) $product->get_price(),
				'stock_quantity' => $product->managing_stock() ? (float) $product->get_stock_quantity() : null,
				'created'        => $created ? $created->date( 'Y-m-d' ) : null,
			);
			if ( count( $rows ) >= $limit ) {
				break;
			}
		}

		return array(
			'days_without_sales' => $days,
			'currency'           => get_woocommerce_currency(),
			'products'           => $rows,
		);
	}

	/**
	 * Orders a store owner should look at: stuck payments, failures,
	 * on-hold orders and processing orders that are getting old.
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public static function orders_needing_attention( $input ) {
		$input           = is_array( $input ) ? $input : array();
		$pending_hours   = self::int_between( $input, 'pending_older_than_hours', 24, 1, 720 );
		$processing_days = self::int_between( $input, 'processing_older_than_days', 3, 1, 90 );
		$failed_days     = self::int_between( $input, 'failed_in_last_days', 7, 1, 90 );
		$limit           = self::int_between( $input, 'limit_per_group', 10, 1, 50 );
		$now             = time();

		$groups = array(
			'pending_payment' => array(
				'status' => array( 'pending' ),
				'date'   => '<' . ( $now - $pending_hours * HOUR_IN_SECONDS ),
				'reason' => sprintf( 'Waiting for payment for more than %d hours.', $pending_hours ),
			),
			'failed'          => array(
				'status' => array( 'failed' ),
				'date'   => '>' . ( $now - $failed_days * DAY_IN_SECONDS ),
				'reason' => sprintf( 'Payment failed in the last %d days.', $failed_days ),
			),
			'on_hold'         => array(
				'status' => array( 'on-hold' ),
				'date'   => null,
				'reason' => 'On hold: usually needs manual payment confirmation.',
			),
			'slow_processing' => array(
				'status' => array( 'processing' ),
				'date'   => '<' . ( $now - $processing_days * DAY_IN_SECONDS ),
				'reason' => sprintf( 'Paid but still processing after %d days.', $processing_days ),
			),
		);

		$result = array(
			'currency' => get_woocommerce_currency(),
			'groups'   => array(),
		);

		foreach ( $groups as $key => $group ) {
			$args = array(
				'status'   => $group['status'],
				'type'     => 'shop_order',
				'limit'    => $limit,
				'orderby'  => 'date',
				'order'    => 'ASC',
				'paginate' => true,
			);
			if ( $group['date'] ) {
				$args['date_created'] = $group['date'];
			}

			$found  = wc_get_orders( $args );
			$orders = array();
			foreach ( $found->orders as $order ) {
				$created  = $order->get_date_created();
				$orders[] = array(
					'order_id'       => $order->get_id(),
					'order_number'   => (string) $order->get_order_number(),
					'status'         => $order->get_status(),
					'total'          => (float) $order->get_total(),
					'created'        => $created ? $created->date( 'Y-m-d H:i' ) : null,
					'age_hours'      => $created ? (int) floor( ( $now - $created->getTimestamp() ) / HOUR_IN_SECONDS ) : null,
					'customer_name'  => trim( $order->get_billing_first_name() ),
					'payment_method' => (string) $order->get_payment_method_title(),
					'edit_url'       => $order->get_edit_order_url(),
				);
			}

			$result['groups'][ $key ] = array(
				'reason' => $group['reason'],
				'total'  => (int) $found->total,
				'orders' => $orders,
			);
		}

		return $result;
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Order statuses counted as sales, with the wc- prefix used in the lookup tables.
	 *
	 * @return string[]
	 */
	public static function paid_statuses() {
		$statuses = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
		/**
		 * Filter the order statuses counted as sales.
		 *
		 * @param string[] $statuses Statuses without the wc- prefix.
		 */
		$statuses = (array) apply_filters( 'satk_sales_statuses', $statuses );

		return array_values(
			array_map(
				static function ( $status ) {
					return 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;
				},
				$statuses
			)
		);
	}

	/**
	 * Net sales and orders per day in a range (days with no sales included).
	 *
	 * @param string $start Local datetime.
	 * @param string $end   Local datetime.
	 * @return array[] Each: date, net_sales, orders.
	 */
	public static function daily_sales( $start, $end ) {
		global $wpdb;

		if ( is_wp_error( self::check_analytics_tables() ) ) {
			return array();
		}

		$statuses     = self::paid_statuses();
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$stats        = $wpdb->prefix . 'wc_order_stats';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from $wpdb->prefix; all values are placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(date_created) AS day, COALESCE(SUM(net_total), 0) AS net_sales, COUNT(*) AS orders
				FROM {$stats}
				WHERE parent_id = 0 AND status IN ({$placeholders})
					AND date_created >= %s AND date_created <= %s
				GROUP BY DATE(date_created)",
				array_merge( $statuses, array( $start, $end ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		$by_day = array();
		foreach ( (array) $rows as $row ) {
			$by_day[ $row['day'] ] = $row;
		}

		$days   = array();
		$cursor = new DateTimeImmutable( substr( $start, 0, 10 ) );
		$last   = new DateTimeImmutable( substr( $end, 0, 10 ) );
		$guard  = 0;
		while ( $cursor <= $last && $guard < 93 ) {
			$key    = $cursor->format( 'Y-m-d' );
			$days[] = array(
				'date'      => $key,
				'net_sales' => isset( $by_day[ $key ] ) ? round( (float) $by_day[ $key ]['net_sales'], 2 ) : 0.0,
				'orders'    => isset( $by_day[ $key ] ) ? (int) $by_day[ $key ]['orders'] : 0,
			);
			$cursor = $cursor->modify( '+1 day' );
			++$guard;
		}

		return $days;
	}

	/**
	 * Totals for one date range.
	 *
	 * @param string $start Local datetime.
	 * @param string $end   Local datetime.
	 * @return array
	 */
	private static function sales_totals( $start, $end ) {
		global $wpdb;

		$statuses     = self::paid_statuses();
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$stats        = $wpdb->prefix . 'wc_order_stats';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from $wpdb->prefix; all values are placeholders.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS orders,
					COALESCE(SUM(net_total), 0) AS net_sales,
					COALESCE(SUM(total_sales), 0) AS gross_sales,
					COALESCE(SUM(num_items_sold), 0) AS items_sold,
					COUNT(DISTINCT customer_id) AS customers
				FROM {$stats}
				WHERE parent_id = 0
					AND status IN ({$placeholders})
					AND date_created >= %s AND date_created <= %s",
				array_merge( $statuses, array( $start, $end ) )
			),
			ARRAY_A
		);

		$refunds = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(total_sales), 0) FROM {$stats}
				WHERE parent_id > 0 AND date_created >= %s AND date_created <= %s",
				$start,
				$end
			)
		);
		// phpcs:enable

		$orders = (int) $row['orders'];
		$net    = (float) $row['net_sales'];

		return array(
			'orders'          => $orders,
			'net_sales'       => round( $net, 2 ),
			'gross_sales'     => round( (float) $row['gross_sales'], 2 ),
			'refunds'         => round( abs( (float) $refunds ), 2 ),
			'items_sold'      => (int) $row['items_sold'],
			'customers'       => (int) $row['customers'],
			'avg_order_value' => $orders > 0 ? round( $net / $orders, 2 ) : 0.0,
		);
	}

	/**
	 * Quantity sold per product (variation ids for variations) in a range.
	 *
	 * @param string $start            Local datetime.
	 * @param string $end              Local datetime.
	 * @param bool   $include_parents  Also mark parent products of sold variations as sold.
	 * @return array<int, float>
	 */
	private static function quantities_sold( $start, $end, $include_parents = false ) {
		global $wpdb;

		$statuses     = self::paid_statuses();
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$lookup       = $wpdb->prefix . 'wc_order_product_lookup';
		$stats        = $wpdb->prefix . 'wc_order_stats';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from $wpdb->prefix; all values are placeholders.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.product_id, l.variation_id, SUM(l.product_qty) AS qty
				FROM {$lookup} l
				INNER JOIN {$stats} s ON s.order_id = l.order_id
				WHERE s.status IN ({$placeholders})
					AND l.date_created >= %s AND l.date_created <= %s
				GROUP BY l.product_id, l.variation_id",
				array_merge( $statuses, array( $start, $end ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		$sold = array();
		foreach ( (array) $results as $row ) {
			$id          = (int) $row['variation_id'] > 0 ? (int) $row['variation_id'] : (int) $row['product_id'];
			$sold[ $id ] = ( isset( $sold[ $id ] ) ? $sold[ $id ] : 0 ) + (float) $row['qty'];
			if ( $include_parents && (int) $row['variation_id'] > 0 ) {
				$parent          = (int) $row['product_id'];
				$sold[ $parent ] = ( isset( $sold[ $parent ] ) ? $sold[ $parent ] : 0 ) + (float) $row['qty'];
			}
		}

		return $sold;
	}

	/**
	 * Turn a period name (or custom dates) into local datetime ranges.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function resolve_period( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$period = isset( $input['period'] ) ? (string) $input['period'] : 'last_7_days';
		$tz     = wp_timezone();
		$today  = new DateTimeImmutable( 'today', $tz );
		$now    = new DateTimeImmutable( 'now', $tz );

		switch ( $period ) {
			case 'today':
				$start = $today;
				$end   = $now;
				break;
			case 'yesterday':
				$start = $today->modify( '-1 day' );
				$end   = $today->modify( '-1 second' );
				break;
			case 'last_30_days':
				$start = $today->modify( '-29 days' );
				$end   = $now;
				break;
			case 'this_month':
				$start = $today->modify( 'first day of this month' );
				$end   = $now;
				break;
			case 'last_month':
				$start = $today->modify( 'first day of last month' );
				$end   = $today->modify( 'first day of this month' )->modify( '-1 second' );
				break;
			case 'custom':
				if ( empty( $input['start_date'] ) || empty( $input['end_date'] ) ) {
					return new WP_Error( 'satk_missing_dates', __( 'A custom period needs start_date and end_date (YYYY-MM-DD).', 'store-agent-toolkit' ) );
				}
				$start = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $input['start_date'], $tz );
				$end   = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $input['end_date'], $tz );
				if ( ! $start || ! $end || $end < $start ) {
					return new WP_Error( 'satk_bad_dates', __( 'Dates must be YYYY-MM-DD and end_date must not be before start_date.', 'store-agent-toolkit' ) );
				}
				$end = $end->modify( '+1 day -1 second' );
				break;
			case 'last_7_days':
			default:
				$period = 'last_7_days';
				$start  = $today->modify( '-6 days' );
				$end    = $now;
				break;
		}

		// The previous period has the same length and ends right before this one starts.
		$length         = $end->getTimestamp() - $start->getTimestamp();
		$previous_end   = $start->modify( '-1 second' );
		$previous_start = $previous_end->modify( '-' . $length . ' seconds' );

		$format = 'Y-m-d H:i:s';
		return array(
			'period'         => $period,
			'start'          => $start->format( $format ),
			'end'            => $end->format( $format ),
			'previous_start' => $previous_start->format( $format ),
			'previous_end'   => $previous_end->format( $format ),
		);
	}

	/**
	 * Make sure the WooCommerce Analytics tables exist.
	 *
	 * @return true|WP_Error
	 */
	private static function check_analytics_tables() {
		global $wpdb;

		static $ok = null;
		if ( null === $ok ) {
			$table = $wpdb->prefix . 'wc_order_product_lookup';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ok = ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) );
		}

		if ( ! $ok ) {
			return new WP_Error(
				'satk_no_analytics',
				__( 'WooCommerce Analytics data is not available on this store, so sales-based insights cannot be calculated. Make sure WooCommerce Analytics is enabled and its data import has finished.', 'store-agent-toolkit' )
			);
		}

		return true;
	}

	/**
	 * Percent change from old to new, or null when old is zero.
	 *
	 * @param float|int $before Previous value.
	 * @param float|int $after  Current value.
	 * @return float|null
	 */
	private static function percent_change( $before, $after ) {
		if ( 0.0 === (float) $before ) {
			return null;
		}
		return round( ( (float) $after - (float) $before ) / abs( (float) $before ) * 100, 1 );
	}

	/**
	 * Read an integer from input, with a default and bounds.
	 *
	 * @param array  $input   Input.
	 * @param string $key     Key.
	 * @param int    $fallback Default value.
	 * @param int    $min     Minimum.
	 * @param int    $max     Maximum.
	 * @return int
	 */
	private static function int_between( $input, $key, $fallback, $min, $max ) {
		$value = isset( $input[ $key ] ) ? (int) $input[ $key ] : $fallback;
		return max( $min, min( $max, $value ) );
	}
}
