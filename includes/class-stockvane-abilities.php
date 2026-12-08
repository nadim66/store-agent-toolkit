<?php
/**
 * Registers the store insight abilities with the WordPress Abilities API.
 *
 * @package Stockvane
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ability registration.
 */
class STOCKVANE_Abilities {

	const CATEGORY = 'store-insights';

	/**
	 * Hook into the Abilities API.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the ability category.
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Store Insights', 'stockvane' ),
				'description' => __( 'Read-only WooCommerce insights: sales trends, stock forecasts, best sellers, slow movers and orders that need attention.', 'stockvane' ),
			)
		);
	}

	/**
	 * Ability definitions: name => args (without the shared parts).
	 *
	 * @return array
	 */
	public static function definitions() {
		$period_props = array(
			'period'     => array(
				'type'        => 'string',
				'enum'        => STOCKVANE_Insights::periods(),
				'default'     => 'last_7_days',
				'description' => __( 'Time period. Use "custom" together with start_date and end_date.', 'stockvane' ),
			),
			'start_date' => array(
				'type'        => 'string',
				'format'      => 'date',
				'description' => __( 'Start date (YYYY-MM-DD) for a custom period, in the store timezone.', 'stockvane' ),
			),
			'end_date'   => array(
				'type'        => 'string',
				'format'      => 'date',
				'description' => __( 'End date (YYYY-MM-DD, inclusive) for a custom period, in the store timezone.', 'stockvane' ),
			),
		);

		return array(
			'stockvane/sales-summary'            => array(
				'label'            => __( 'Sales summary', 'stockvane' ),
				'description'      => __( 'Orders, net sales, refunds, items sold, customers and average order value for a period, compared with the previous period of the same length. Use it for questions like "How were sales this week?" or "Are we doing better than last month?".', 'stockvane' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => $period_props,
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'    => array( 'type' => 'object' ),
				'execute_callback' => array( 'STOCKVANE_Insights', 'sales_summary' ),
			),
			'stockvane/stock-forecast'           => array(
				'label'            => __( 'Stock run-out forecast', 'stockvane' ),
				'description'      => __( 'Products that are out of stock or will run out soon, based on how fast they sold recently. Returns days of stock left, the estimated stock-out date and a suggested reorder quantity. Only products with stock management turned on are checked.', 'stockvane' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array(
						'sales_window_days' => array(
							'type'        => 'integer',
							'minimum'     => 7,
							'maximum'     => 365,
							'default'     => 30,
							'description' => __( 'How many past days of sales to use for the sales speed.', 'stockvane' ),
						),
						'alert_within_days' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 365,
							'default'     => 14,
							'description' => __( 'Only list products expected to run out within this many days.', 'stockvane' ),
						),
						'limit'             => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => STOCKVANE_Insights::MAX_LIMIT,
							'default' => 20,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'    => array( 'type' => 'object' ),
				'execute_callback' => array( 'STOCKVANE_Insights', 'stock_forecast' ),
			),
			'stockvane/top-products'             => array(
				'label'            => __( 'Top products', 'stockvane' ),
				'description'      => __( 'Best-selling products for a period, ranked by quantity sold or by net revenue. Variations are listed separately.', 'stockvane' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array_merge(
						$period_props,
						array(
							'order_by' => array(
								'type'    => 'string',
								'enum'    => array( 'quantity', 'revenue' ),
								'default' => 'quantity',
							),
							'limit'    => array(
								'type'    => 'integer',
								'minimum' => 1,
								'maximum' => STOCKVANE_Insights::MAX_LIMIT,
								'default' => 10,
							),
						)
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'    => array( 'type' => 'object' ),
				'execute_callback' => array( 'STOCKVANE_Insights', 'top_products' ),
			),
			'stockvane/slow-movers'              => array(
				'label'            => __( 'Slow-moving products', 'stockvane' ),
				'description'      => __( 'Published, in-stock products that have not sold at all in the last N days (products newer than that are skipped). Useful for deciding on discounts, bundles or clearance.', 'stockvane' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array(
						'days_without_sales' => array(
							'type'    => 'integer',
							'minimum' => 7,
							'maximum' => 730,
							'default' => 60,
						),
						'limit'              => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => STOCKVANE_Insights::MAX_LIMIT,
							'default' => 20,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'    => array( 'type' => 'object' ),
				'execute_callback' => array( 'STOCKVANE_Insights', 'slow_movers' ),
			),
			'stockvane/orders-needing-attention' => array(
				'label'            => __( 'Orders needing attention', 'stockvane' ),
				'description'      => __( 'Groups of orders a store owner should look at: payments pending too long, recent failed payments, orders on hold, and paid orders still processing after several days. Returns only the customer first name, never contact details.', 'stockvane' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array(
						'pending_older_than_hours'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 720,
							'default' => 24,
						),
						'processing_older_than_days' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 90,
							'default' => 3,
						),
						'failed_in_last_days'        => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 90,
							'default' => 7,
						),
						'limit_per_group'            => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
							'default' => 10,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'    => array( 'type' => 'object' ),
				'execute_callback' => array( 'STOCKVANE_Insights', 'orders_needing_attention' ),
			),
		);
	}

	/**
	 * Register all abilities.
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'WC' ) ) {
			return;
		}

		$enabled = STOCKVANE_Plugin::enabled_abilities();

		foreach ( self::definitions() as $name => $args ) {
			if ( ! in_array( $name, $enabled, true ) ) {
				continue;
			}

			$args['category']            = self::CATEGORY;
			$args['permission_callback'] = array( __CLASS__, 'can_view_reports' );
			$args['meta']                = array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
				),
			);

			$callback                 = $args['execute_callback'];
			$args['execute_callback'] = static function ( $input = null ) use ( $callback, $name ) {
				$result = call_user_func( $callback, $input );
				STOCKVANE_Logger::log( $name, $input, ! is_wp_error( $result ) );
				return $result;
			};

			wp_register_ability( $name, $args );
		}
	}

	/**
	 * Only users who can see WooCommerce reports may run these abilities.
	 *
	 * @return bool
	 */
	public static function can_view_reports() {
		return current_user_can( 'view_woocommerce_reports' );
	}
}
