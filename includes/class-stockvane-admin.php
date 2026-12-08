<?php
/**
 * Admin screens: insights dashboard, AI connection wizard, activity log,
 * settings, CSV export and the WordPress dashboard widget.
 *
 * @package Stockvane
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class STOCKVANE_Admin {

	const PAGE       = 'store-insights';
	const CAPABILITY = 'view_woocommerce_reports';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );

		add_action( 'admin_post_stockvane_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_stockvane_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_stockvane_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_post_stockvane_test_email', array( __CLASS__, 'handle_test_email' ) );
	}

	/**
	 * Page URL.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = 'overview', $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'overview' => __( 'Overview', 'stockvane' ),
			'stock'    => __( 'Stock forecast', 'stockvane' ),
			'top'      => __( 'Top products', 'stockvane' ),
			'slow'     => __( 'Slow movers', 'stockvane' ),
			'orders'   => __( 'Needs attention', 'stockvane' ),
			'activity' => __( 'AI activity log', 'stockvane' ),
			'connect'  => __( 'Connect AI', 'stockvane' ),
			'settings' => __( 'Settings', 'stockvane' ),
		);
	}

	/**
	 * Menu item under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Store Insights', 'stockvane' ),
			__( 'Store Insights', 'stockvane' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * CSS and JS, only on our page and the dashboard.
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		$ours = false !== strpos( $hook, self::PAGE ) || 'index.php' === $hook;
		if ( ! $ours ) {
			return;
		}
		$url = plugin_dir_url( STOCKVANE_FILE );
		// Version + file time, so browsers and caching plugins always load the newest file.
		$css_ver = STOCKVANE_VERSION . '.' . (int) filemtime( STOCKVANE_DIR . 'assets/admin.css' );
		$js_ver  = STOCKVANE_VERSION . '.' . (int) filemtime( STOCKVANE_DIR . 'assets/admin.js' );
		wp_enqueue_style( 'stockvane-admin', $url . 'assets/admin.css', array(), $css_ver );
		wp_enqueue_script( 'stockvane-admin', $url . 'assets/admin.js', array(), $js_ver, true );
		wp_localize_script(
			'stockvane-admin',
			'stockvaneAdmin',
			array(
				'copied' => __( 'Copied!', 'stockvane' ),
				'copy'   => __( 'Copy', 'stockvane' ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab switch.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$tabs = self::tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}

		$icons = array(
			'overview' => 'dashicons-chart-area',
			'stock'    => 'dashicons-archive',
			'top'      => 'dashicons-awards',
			'slow'     => 'dashicons-clock',
			'orders'   => 'dashicons-flag',
			'activity' => 'dashicons-list-view',
			'connect'  => 'dashicons-admin-links',
			'settings' => 'dashicons-admin-generic',
		);

		echo '<div class="wrap stockvane-wrap">';
		echo '<div class="stockvane-header"><div class="stockvane-brand"><span class="stockvane-logo dashicons dashicons-chart-bar"></span><div>';
		echo '<h1 class="stockvane-title">' . esc_html__( 'Store Insights', 'stockvane' ) . '</h1>';
		echo '<p class="stockvane-subtitle">' . esc_html__( 'What sells, what runs out and what needs your attention.', 'stockvane' ) . '</p>';
		echo '</div></div>';
		echo '<div class="stockvane-header-actions"><a class="button" href="' . esc_url( self::url( 'settings' ) ) . '"><span class="dashicons dashicons-email-alt"></span> ' . esc_html__( 'Email reports', 'stockvane' ) . '</a> ';
		echo '<a class="button button-primary" href="' . esc_url( self::url( 'connect' ) ) . '"><span class="dashicons dashicons-format-chat"></span> ' . esc_html__( 'Ask AI', 'stockvane' ) . '</a></div></div>';

		echo '<nav class="stockvane-tabs" aria-label="' . esc_attr__( 'Store Insights sections', 'stockvane' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%1$s" class="stockvane-tab %2$s"%4$s><span class="dashicons %5$s"></span>%3$s</a>',
				esc_url( self::url( $slug ) ),
				$slug === $tab ? 'is-active' : '',
				esc_html( $label ),
				$slug === $tab ? ' aria-current="page"' : '',
				esc_attr( $icons[ $slug ] )
			);
		}
		echo '</nav>';
		self::notices();
		echo '<div class="stockvane-body">';

		switch ( $tab ) {
			case 'stock':
				self::tab_stock();
				break;
			case 'top':
				self::tab_top();
				break;
			case 'slow':
				self::tab_slow();
				break;
			case 'orders':
				self::tab_orders();
				break;
			case 'activity':
				self::tab_activity();
				break;
			case 'connect':
				self::tab_connect();
				break;
			case 'settings':
				self::tab_settings();
				break;
			default:
				self::tab_overview();
		}

		echo '</div></div>';
	}

	/**
	 * Notices after redirects.
	 */
	private static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$msg = isset( $_GET['stockvane_msg'] ) ? sanitize_key( wp_unslash( $_GET['stockvane_msg'] ) ) : '';
		$map = array(
			'saved'     => array( 'success', __( 'Settings saved.', 'stockvane' ) ),
			'cleared'   => array( 'success', __( 'Activity log cleared.', 'stockvane' ) ),
			'mail_ok'   => array( 'success', __( 'Test email sent. Check your inbox (and spam folder).', 'stockvane' ) ),
			'mail_fail' => array( 'error', __( 'The email could not be sent. Your site may need an SMTP plugin to send email.', 'stockvane' ) ),
		);
		if ( isset( $map[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
		}
	}

	/**
	 * Period picker used by overview and top products.
	 *
	 * @param string $tab Current tab.
	 * @return array Period input for the insight methods.
	 */
	private static function period_picker( $tab ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : 'last_7_days';
		$start  = isset( $_GET['start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : '';
		$end    = isset( $_GET['end_date'] ) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) ) : '';
		// phpcs:enable
		if ( ! in_array( $period, STOCKVANE_Insights::periods(), true ) ) {
			$period = 'last_7_days';
		}

		$labels = array(
			'today'        => __( 'Today', 'stockvane' ),
			'yesterday'    => __( 'Yesterday', 'stockvane' ),
			'last_7_days'  => __( 'Last 7 days', 'stockvane' ),
			'last_30_days' => __( 'Last 30 days', 'stockvane' ),
			'this_month'   => __( 'This month', 'stockvane' ),
			'last_month'   => __( 'Last month', 'stockvane' ),
			'custom'       => __( 'Custom dates', 'stockvane' ),
		);

		echo '<form method="get" class="stockvane-filter">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '" />';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		echo '<select name="period" class="stockvane-period">';
		foreach ( $labels as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $period, $value, false ), esc_html( $label ) );
		}
		echo '</select> ';
		printf( '<span class="stockvane-custom-dates"><input type="date" name="start_date" value="%1$s" /> &ndash; <input type="date" name="end_date" value="%2$s" /></span> ', esc_attr( $start ), esc_attr( $end ) );
		submit_button( __( 'Show', 'stockvane' ), 'secondary', '', false );
		echo '</form>';

		return array(
			'period'     => $period,
			'start_date' => $start,
			'end_date'   => $end,
		);
	}

	/**
	 * Overview tab.
	 */
	private static function tab_overview() {
		$input   = self::period_picker( 'overview' );
		$summary = STOCKVANE_Insights::sales_summary( $input );
		if ( is_wp_error( $summary ) ) {
			self::error_box( $summary );
			return;
		}

		$cur  = $summary['current'];
		$chg  = $summary['change_percent'];
		$prev = $summary['previous'];

		echo '<p class="stockvane-muted">' . esc_html(
			sprintf(
				/* translators: 1: start date, 2: end date */
				__( '%1$s – %2$s, compared with the same number of days before.', 'stockvane' ),
				wp_date( 'j M Y', strtotime( $summary['period']['start'] ) ),
				wp_date( 'j M Y', strtotime( $summary['period']['end'] ) )
			)
		) . '</p>';

		echo '<div class="stockvane-cards">';
		self::card( __( 'Net sales', 'stockvane' ), wc_price( $cur['net_sales'] ), $chg['net_sales'], wc_price( $prev['net_sales'] ), 'dashicons-money-alt', 'blue' );
		self::card( __( 'Orders', 'stockvane' ), esc_html( (string) $cur['orders'] ), $chg['orders'], esc_html( (string) $prev['orders'] ), 'dashicons-cart', 'purple' );
		self::card( __( 'Avg. order value', 'stockvane' ), wc_price( $cur['avg_order_value'] ), $chg['avg_order_value'], wc_price( $prev['avg_order_value'] ), 'dashicons-chart-line', 'teal' );
		self::card( __( 'Items sold', 'stockvane' ), esc_html( (string) $cur['items_sold'] ), $chg['items_sold'], esc_html( (string) $prev['items_sold'] ), 'dashicons-products', 'orange' );
		echo '</div>';

		self::sales_chart( $summary, $cur );

		echo '<div class="stockvane-grid">';

		// Stock alerts.
		$stock = STOCKVANE_Insights::stock_forecast( self::stock_input( 5 ) );
		self::panel_open( __( 'Running out soon', 'stockvane' ), 'dashicons-archive', self::url( 'stock' ) );
		if ( ! is_wp_error( $stock ) && $stock['products'] ) {
			$rows = array();
			foreach ( $stock['products'] as $p ) {
				$rows[] = array( self::product_link( $p['product_id'], $p['name'] ), self::days_badge( $p['days_of_stock_left'] ) );
			}
			self::table( array( __( 'Product', 'stockvane' ), __( 'Days left', 'stockvane' ) ), $rows, true );
		} else {
			self::empty_state( 'dashicons-yes-alt', __( 'Nothing is running out soon.', 'stockvane' ) );
		}
		echo '</div>';

		// Top products.
		$top = STOCKVANE_Insights::top_products( array_merge( $input, array( 'limit' => 5 ) ) );
		self::panel_open( __( 'Best sellers', 'stockvane' ), 'dashicons-awards', self::url( 'top' ) );
		if ( ! is_wp_error( $top ) && $top['products'] ) {
			$rows = array();
			foreach ( $top['products'] as $p ) {
				$rows[] = array( self::product_link( $p['product_id'], $p['name'] ), esc_html( (string) $p['quantity'] ), wc_price( $p['net_revenue'] ) );
			}
			self::table( array( __( 'Product', 'stockvane' ), __( 'Sold', 'stockvane' ), __( 'Revenue', 'stockvane' ) ), $rows, true );
		} else {
			self::empty_state( 'dashicons-chart-bar', __( 'No sales in this period.', 'stockvane' ) );
		}
		echo '</div>';

		// Orders needing attention.
		$attn = STOCKVANE_Insights::orders_needing_attention( array( 'limit_per_group' => 1 ) );
		self::panel_open( __( 'Needs attention', 'stockvane' ), 'dashicons-flag', self::url( 'orders' ) );
		echo '<ul class="stockvane-list">';
		foreach ( $attn['groups'] as $key => $group ) {
			printf(
				'<li><span class="stockvane-count %1$s">%2$d</span> %3$s</li>',
				$group['total'] ? 'is-warn' : 'is-ok',
				(int) $group['total'],
				esc_html( $group['reason'] )
			);
		}
		echo '</ul></div>';

		echo '</div>';
	}

	/**
	 * Stock forecast tab.
	 */
	private static function tab_stock() {
		$days   = (int) STOCKVANE_Plugin::get_setting( 'alert_days' );
		$window = (int) STOCKVANE_Plugin::get_setting( 'sales_window_days' );
		$data   = STOCKVANE_Insights::stock_forecast( self::stock_input( STOCKVANE_Insights::MAX_LIMIT, 60 ) );

		self::intro(
			sprintf(
				/* translators: 1: number of days of sales used, 2: alert days */
				__( 'Products that are out of stock or will run out in the next 60 days, based on how fast they sold in the last %1$d days. Your alert threshold is %2$d days (change it under Settings). Only products with "Manage stock" turned on are included.', 'stockvane' ),
				$window,
				$days
			),
			'stock'
		);

		if ( is_wp_error( $data ) ) {
			self::error_box( $data );
			return;
		}
		if ( ! $data['products'] ) {
			echo '<p class="stockvane-good">' . esc_html__( 'Nothing will run out in the next 60 days at the current sales speed.', 'stockvane' ) . '</p>';
			return;
		}

		$rows = array();
		foreach ( $data['products'] as $p ) {
			$rows[] = array(
				self::product_link( $p['product_id'], $p['name'] ),
				esc_html( $p['sku'] ),
				esc_html( (string) $p['stock_quantity'] ),
				esc_html( (string) $p['avg_daily_sales'] ),
				self::days_badge( $p['days_of_stock_left'], $days ),
				esc_html( $p['estimated_stock_out'] ),
				'<strong>' . esc_html( (string) $p['suggested_reorder'] ) . '</strong>',
			);
		}
		self::table(
			array(
				__( 'Product', 'stockvane' ),
				__( 'SKU', 'stockvane' ),
				__( 'In stock', 'stockvane' ),
				__( 'Sold per day', 'stockvane' ),
				__( 'Days left', 'stockvane' ),
				__( 'Runs out on', 'stockvane' ),
				__( 'Suggested reorder', 'stockvane' ),
			),
			$rows,
			true
		);
		echo '<p class="stockvane-muted">' . esc_html__( 'Suggested reorder = enough stock for the same number of days as the sales window, minus what you have.', 'stockvane' ) . '</p>';
	}

	/**
	 * Top products tab.
	 */
	private static function tab_top() {
		self::intro( __( 'Your best-selling products. Variations are listed separately so you can see which size or colour sells.', 'stockvane' ), 'top' );
		$input = self::period_picker( 'top' );

		foreach ( array(
			'quantity' => __( 'By quantity sold', 'stockvane' ),
			'revenue'  => __( 'By revenue', 'stockvane' ),
		) as $order_by => $title ) {
			$data = STOCKVANE_Insights::top_products(
				array_merge(
					$input,
					array(
						'order_by' => $order_by,
						'limit'    => 20,
					)
				)
			);
			echo '<h2>' . esc_html( $title ) . '</h2>';
			if ( is_wp_error( $data ) ) {
				self::error_box( $data );
				return;
			}
			if ( ! $data['products'] ) {
				echo '<p class="stockvane-muted">' . esc_html__( 'No sales in this period.', 'stockvane' ) . '</p>';
				continue;
			}
			$rows = array();
			foreach ( $data['products'] as $i => $p ) {
				$rows[] = array( esc_html( (string) ( $i + 1 ) ), self::product_link( $p['product_id'], $p['name'] ), esc_html( $p['sku'] ), esc_html( (string) $p['quantity'] ), wc_price( $p['net_revenue'] ), esc_html( (string) $p['orders'] ) );
			}
			self::table( array( '#', __( 'Product', 'stockvane' ), __( 'SKU', 'stockvane' ), __( 'Sold', 'stockvane' ), __( 'Net revenue', 'stockvane' ), __( 'Orders', 'stockvane' ) ), $rows, true );
		}
	}

	/**
	 * Slow movers tab.
	 */
	private static function tab_slow() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 60;
		$days = in_array( $days, array( 30, 60, 90, 180 ), true ) ? $days : 60;

		self::intro( __( 'Published, in-stock products that have not sold at all recently. Good candidates for a discount, a bundle, better photos or a clearance sale.', 'stockvane' ), 'slow', array( 'days' => $days ) );

		echo '<p>';
		foreach ( array( 30, 60, 90, 180 ) as $option ) {
			printf(
				'<a class="button %1$s" href="%2$s">%3$s</a> ',
				$option === $days ? 'button-primary' : '',
				esc_url( self::url( 'slow', array( 'days' => $option ) ) ),
				/* translators: %d: number of days */
				esc_html( sprintf( __( 'No sales in %d days', 'stockvane' ), $option ) )
			);
		}
		echo '</p>';

		$data = STOCKVANE_Insights::slow_movers(
			array(
				'days_without_sales' => $days,
				'limit'              => STOCKVANE_Insights::MAX_LIMIT,
			)
		);
		if ( is_wp_error( $data ) ) {
			self::error_box( $data );
			return;
		}
		if ( ! $data['products'] ) {
			echo '<p class="stockvane-good">' . esc_html__( 'Every in-stock product has sold recently.', 'stockvane' ) . '</p>';
			return;
		}
		$rows = array();
		foreach ( $data['products'] as $p ) {
			$rows[] = array( self::product_link( $p['product_id'], $p['name'] ), esc_html( $p['sku'] ), '' !== $p['price'] ? wc_price( (float) $p['price'] ) : '&mdash;', esc_html( null === $p['stock_quantity'] ? '—' : (string) $p['stock_quantity'] ), esc_html( (string) $p['created'] ) );
		}
		self::table( array( __( 'Product', 'stockvane' ), __( 'SKU', 'stockvane' ), __( 'Price', 'stockvane' ), __( 'In stock', 'stockvane' ), __( 'Added', 'stockvane' ) ), $rows, true );
	}

	/**
	 * Orders needing attention tab.
	 */
	private static function tab_orders() {
		self::intro( __( 'Orders that are easy to forget: payments waiting too long, failed payments, orders on hold and paid orders that have not shipped yet.', 'stockvane' ), 'orders' );

		$data   = STOCKVANE_Insights::orders_needing_attention( array( 'limit_per_group' => 25 ) );
		$titles = array(
			'pending_payment' => __( 'Waiting for payment', 'stockvane' ),
			'failed'          => __( 'Failed payments', 'stockvane' ),
			'on_hold'         => __( 'On hold', 'stockvane' ),
			'slow_processing' => __( 'Paid but not shipped', 'stockvane' ),
		);

		foreach ( $data['groups'] as $key => $group ) {
			printf( '<h2>%1$s <span class="stockvane-count %2$s">%3$d</span></h2>', esc_html( $titles[ $key ] ), $group['total'] ? 'is-warn' : 'is-ok', (int) $group['total'] );
			echo '<p class="stockvane-muted">' . esc_html( $group['reason'] ) . '</p>';
			if ( ! $group['orders'] ) {
				echo '<p class="stockvane-good">' . esc_html__( 'None.', 'stockvane' ) . '</p>';
				continue;
			}
			$rows = array();
			foreach ( $group['orders'] as $o ) {
				$rows[] = array(
					'<a href="' . esc_url( $o['edit_url'] ) . '">#' . esc_html( $o['order_number'] ) . '</a>',
					esc_html( $o['customer_name'] ),
					wc_price( $o['total'] ),
					esc_html( (string) $o['created'] ),
					esc_html( self::age( $o['age_hours'] ) ),
					esc_html( $o['payment_method'] ),
				);
			}
			self::table( array( __( 'Order', 'stockvane' ), __( 'Customer', 'stockvane' ), __( 'Total', 'stockvane' ), __( 'Created', 'stockvane' ), __( 'Waiting', 'stockvane' ), __( 'Payment', 'stockvane' ) ), $rows, true );
		}
	}

	/**
	 * Activity log tab.
	 */
	private static function tab_activity() {
		self::intro( __( 'Every time an AI assistant (or anything else) used one of these insights, it is listed here: when, which insight, as which WordPress user, and from where. All insights are read-only, so nothing in your store was changed.', 'stockvane' ), 'activity' );

		if ( ! STOCKVANE_Plugin::get_setting( 'log_enabled' ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Logging is turned off in Settings.', 'stockvane' ) . '</p></div>';
		}

		$rows_data = STOCKVANE_Logger::recent( 200 );
		if ( ! $rows_data ) {
			echo '<p class="stockvane-muted">' . esc_html__( 'No activity yet. After you connect an AI assistant, its requests will show up here.', 'stockvane' ) . '</p>';
			return;
		}

		$labels = self::ability_labels();
		$rows   = array();
		foreach ( $rows_data as $r ) {
			$rows[] = array(
				esc_html( wp_date( 'Y-m-d H:i', (int) $r['time'] ) ),
				esc_html( isset( $labels[ $r['ability'] ] ) ? $labels[ $r['ability'] ] : $r['ability'] ),
				esc_html( $r['user'] ),
				esc_html( $r['source'] ),
				'<code>' . esc_html( $r['input'] ? $r['input'] : '{}' ) . '</code>',
				$r['success'] ? '<span class="stockvane-count is-ok">OK</span>' : '<span class="stockvane-count is-warn">' . esc_html__( 'Error', 'stockvane' ) . '</span>',
			);
		}
		self::table( array( __( 'Time', 'stockvane' ), __( 'Insight', 'stockvane' ), __( 'User', 'stockvane' ), __( 'From', 'stockvane' ), __( 'Options', 'stockvane' ), __( 'Result', 'stockvane' ) ), $rows, true );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'stockvane_clear_log' );
		echo '<input type="hidden" name="action" value="stockvane_clear_log" />';
		submit_button( __( 'Clear log', 'stockvane' ), 'delete', '', false );
		echo '</form>';
	}

	/**
	 * AI connection guide.
	 *
	 * The plugin does not create users, passwords or keys and does not install
	 * other plugins. It only explains the standard WordPress steps and shows
	 * settings templates with placeholders.
	 */
	private static function tab_connect() {
		$has_api   = function_exists( 'wp_register_ability' );
		$adapter   = self::adapter_plugin();
		$endpoint  = rest_url( 'mcp/mcp-adapter-default-server' );
		$role      = get_role( STOCKVANE_Plugin::VIEWER_ROLE );
		$role_name = __( 'Stockvane Insights Viewer', 'stockvane' );
		$viewers   = get_users(
			array(
				'role'   => STOCKVANE_Plugin::VIEWER_ROLE,
				'number' => 1,
				'fields' => 'ID',
			)
		);
		$slug      = sanitize_title( get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'my-store' );

		echo '<div class="stockvane-explain">';
		echo '<div class="stockvane-explain-text">';
		echo '<h2>' . esc_html__( 'Ask your store questions in plain words', 'stockvane' ) . '</h2>';
		echo '<p>' . esc_html__( 'If you use an AI assistant such as Claude, you can connect it to this store. Then, instead of opening reports, you just ask, and the assistant answers using the same read-only insights you see in the other tabs.', 'stockvane' ) . '</p>';
		echo '<ul class="stockvane-explain-list">';
		echo '<li><strong>' . esc_html__( 'Do I need this?', 'stockvane' ) . '</strong> ' . esc_html__( 'No, it is optional. All reports, emails and CSV downloads work without it. Skip this page if you do not use an AI assistant.', 'stockvane' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'What does this plugin do here?', 'stockvane' ) . '</strong> ' . esc_html__( 'It only offers its read-only insights to the WordPress Abilities API. It does not install plugins, create users or create passwords. You do those steps yourself with the normal WordPress screens linked below.', 'stockvane' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'How do I keep it safe?', 'stockvane' ) . '</strong> ' . esc_html__( 'An AI app gets the same permissions as the WordPress user whose application password you give it. Use a separate user with the "Stockvane Insights Viewer" role, which can only view reports. Never give an AI app the password of an administrator.', 'stockvane' ) . '</li>';
		echo '</ul></div>';

		echo '<div class="stockvane-chat" aria-hidden="true">';
		echo '<div class="stockvane-chat-head">' . esc_html__( 'Example in your AI app', 'stockvane' ) . '</div>';
		echo '<div class="stockvane-bubble is-user">' . esc_html__( 'Which products will run out in the next two weeks?', 'stockvane' ) . '</div>';
		echo '<div class="stockvane-bubble is-ai">' . esc_html__( 'Two products need attention: Blue Hoodie has 6 left and sells about 0.7 a day, so it runs out around 12 December. Reorder about 14. Sold Out Mug is already out of stock.', 'stockvane' ) . '</div>';
		echo '</div></div>';

		echo '<ol class="stockvane-steps">';

		// Step 1: WordPress version.
		echo '<li class="' . ( $has_api ? 'is-done' : 'is-todo' ) . '"><h3>' . esc_html__( 'WordPress 6.9 or newer', 'stockvane' ) . '</h3>';
		if ( $has_api ) {
			echo '<p>' . esc_html__( 'Done. Your WordPress has the Abilities API.', 'stockvane' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Your WordPress is too old for AI connections. Update WordPress, then come back here.', 'stockvane' ) . '</p>';
		}
		echo '</li>';

		// Step 2: MCP Adapter (installed by the site owner, not by this plugin).
		$adapter_done = $adapter && $adapter['active'];
		echo '<li class="' . ( $adapter_done ? 'is-done' : 'is-todo' ) . '"><h3>' . esc_html__( 'Install the MCP Adapter plugin', 'stockvane' ) . '</h3>';
		if ( $adapter_done ) {
			echo '<p>' . esc_html__( 'Done. MCP Adapter is active.', 'stockvane' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'AI apps connect through MCP. The free MCP Adapter plugin from the WordPress project adds MCP support to WordPress. Install and activate it yourself from the Plugins screen, then come back here.', 'stockvane' ) . '</p>';
			if ( $adapter ) {
				echo '<p>' . esc_html__( 'It is installed but not active.', 'stockvane' ) . '</p>';
			}
			if ( current_user_can( 'install_plugins' ) ) {
				echo '<a class="button" href="' . esc_url( admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) ) . '">' . esc_html__( 'Find MCP Adapter in Plugins', 'stockvane' ) . '</a>';
			} else {
				echo '<p>' . esc_html__( 'Ask a site administrator to install it.', 'stockvane' ) . '</p>';
			}
		}
		echo '</li>';

		// Step 3: a separate, read-only user.
		echo '<li class="' . ( $viewers ? 'is-done' : 'is-todo' ) . '"><h3>' . esc_html__( 'Add a separate read-only user for the AI app', 'stockvane' ) . '</h3>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: role name */
				__( 'Create a new user with the role "%s". This role can only view WooCommerce reports: it cannot edit products, orders, users, plugins or settings.', 'stockvane' ),
				$role_name
			)
		) . '</p>';
		if ( ! $role ) {
			echo '<p>' . esc_html__( 'The role is missing. Deactivate and activate this plugin to add it again.', 'stockvane' ) . '</p>';
		} elseif ( current_user_can( 'create_users' ) ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'user-new.php' ) ) . '">' . esc_html__( 'Add New User', 'stockvane' ) . '</a>';
		} else {
			echo '<p>' . esc_html__( 'Ask a site administrator to add the user.', 'stockvane' ) . '</p>';
		}
		echo '</li>';

		// Step 4: application password, created by the site owner in core.
		echo '<li class="is-todo"><h3>' . esc_html__( 'Create an application password for that user', 'stockvane' ) . '</h3>';
		echo '<p>' . esc_html__( 'Open the new user\'s profile, scroll to "Application Passwords", enter a name such as "AI assistant" and click "Add New Application Password". Copy it: WordPress shows it only once. You can revoke it there at any time. Application passwords need HTTPS.', 'stockvane' ) . '</p>';
		if ( current_user_can( 'list_users' ) ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'users.php?role=' . STOCKVANE_Plugin::VIEWER_ROLE ) ) . '">' . esc_html__( 'Show read-only users', 'stockvane' ) . '</a>';
		}
		echo '</li>';

		// Step 5: settings templates with placeholders.
		echo '<li class="is-todo"><h3>' . esc_html__( 'Add the store to your AI app', 'stockvane' ) . '</h3>';
		echo '<p>' . esc_html__( 'Replace USERNAME and APPLICATION_PASSWORD with the details from steps 3 and 4. These settings use the open-source @automattic/mcp-wordpress-remote connector, which runs on your own computer and needs Node.js.', 'stockvane' ) . '</p>';
		$desktop = wp_json_encode(
			array(
				'mcpServers' => array(
					$slug => array(
						'command' => 'npx',
						'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
						'env'     => array(
							'WP_API_URL'      => $endpoint,
							'WP_API_USERNAME' => 'USERNAME',
							'WP_API_PASSWORD' => 'APPLICATION_PASSWORD',
						),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		$code    = 'claude mcp add ' . $slug . ' -e WP_API_URL=' . $endpoint . ' -e WP_API_USERNAME=USERNAME -e WP_API_PASSWORD=APPLICATION_PASSWORD -- npx -y @automattic/mcp-wordpress-remote@latest';

		self::copy_block( __( 'Claude Desktop, Cursor and other desktop apps', 'stockvane' ), __( 'Claude Desktop: Settings > Developer > Edit Config. Paste this, fill in the two values, save and restart Claude.', 'stockvane' ), $desktop );
		self::copy_block( __( 'Claude Code', 'stockvane' ), __( 'Fill in the two values, then run this command in your terminal.', 'stockvane' ), $code );

		echo '<h4>' . esc_html__( 'Then just ask:', 'stockvane' ) . '</h4><ul class="stockvane-prompts">';
		$prompts = array(
			__( 'How were sales this week compared with last week?', 'stockvane' ),
			__( 'Which products will run out of stock in the next two weeks, and how many should I reorder?', 'stockvane' ),
			__( 'What were my 10 best sellers last month by revenue?', 'stockvane' ),
			__( 'Which products have not sold in 90 days? Suggest what to do with them.', 'stockvane' ),
			__( 'Are there any orders I should look at today?', 'stockvane' ),
			__( 'Give me a short weekly store review with three things to do.', 'stockvane' ),
		);
		foreach ( $prompts as $prompt ) {
			echo '<li><span>' . esc_html( $prompt ) . '</span> <button type="button" class="button button-small stockvane-copy" data-copy="' . esc_attr( $prompt ) . '">' . esc_html__( 'Copy', 'stockvane' ) . '</button></li>';
		}
		echo '</ul></li></ol>';
	}

	/**
	 * Settings tab.
	 */
	private static function tab_settings() {
		$s       = STOCKVANE_Plugin::settings();
		$enabled = STOCKVANE_Plugin::enabled_abilities();
		$can     = current_user_can( 'manage_woocommerce' );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'stockvane_save_settings' );
		echo '<input type="hidden" name="action" value="stockvane_save_settings" />';

		echo '<h2>' . esc_html__( 'Email reports', 'stockvane' ) . '</h2><table class="form-table" role="presentation">';
		self::toggle_row( 'weekly_email', __( 'Weekly summary', 'stockvane' ), __( 'Every Monday morning: sales vs the week before, best sellers, stock running out and orders needing attention.', 'stockvane' ), $s['weekly_email'] );
		self::toggle_row( 'stock_alert_email', __( 'Daily stock alert', 'stockvane' ), __( 'Every morning, only when something is about to run out.', 'stockvane' ), $s['stock_alert_email'] );
		printf(
			'<tr><th scope="row"><label for="stockvane_email_to">%1$s</label></th><td><input type="email" class="regular-text" id="stockvane_email_to" name="email_to" value="%2$s" /></td></tr>',
			esc_html__( 'Send to', 'stockvane' ),
			esc_attr( $s['email_to'] )
		);
		$schedule = array();
		foreach ( array(
			STOCKVANE_Notifications::WEEKLY_HOOK => __( 'Next weekly summary', 'stockvane' ),
			STOCKVANE_Notifications::DAILY_HOOK  => __( 'Next stock check', 'stockvane' ),
		) as $hook => $label ) {
			$next = STOCKVANE_Notifications::next_run( $hook );
			if ( $next ) {
				$schedule[] = $label . ': ' . wp_date( 'D, j M Y H:i', $next );
			}
		}
		echo '<tr><th scope="row">' . esc_html__( 'Schedule', 'stockvane' ) . '</th><td><p class="description">';
		echo $schedule ? esc_html( implode( ' | ', $schedule ) ) : esc_html__( 'No emails scheduled.', 'stockvane' );
		echo '<br />' . esc_html__( 'Runs automatically in the background with WooCommerce. No server cron job or cPanel setup is needed.', 'stockvane' ) . '</p></td></tr>';
		echo '</table>';

		echo '<h2>' . esc_html__( 'Stock forecast', 'stockvane' ) . '</h2><table class="form-table" role="presentation">';
		self::select_row( 'alert_days', __( 'Warn me when stock lasts less than', 'stockvane' ), array( 3, 7, 14, 21, 30 ), (int) $s['alert_days'], __( 'days', 'stockvane' ) );
		self::select_row( 'sales_window_days', __( 'Measure sales speed over the last', 'stockvane' ), array( 14, 30, 60, 90 ), (int) $s['sales_window_days'], __( 'days', 'stockvane' ) );
		echo '</table>';

		echo '<h2>' . esc_html__( 'What AI assistants may see', 'stockvane' ) . '</h2>';
		echo '<p class="stockvane-muted">' . esc_html__( 'Untick anything you want to keep private. Only users who can view WooCommerce reports can use these, and all of them are read-only.', 'stockvane' ) . '</p><table class="form-table" role="presentation">';
		foreach ( STOCKVANE_Abilities::definitions() as $name => $def ) {
			printf(
				'<tr><th scope="row">%1$s</th><td><label class="stockvane-switch"><input type="checkbox" name="abilities[]" value="%2$s" %3$s /><span></span></label> <span class="description">%4$s</span></td></tr>',
				esc_html( $def['label'] ),
				esc_attr( $name ),
				checked( in_array( $name, $enabled, true ), true, false ),
				esc_html( $def['description'] )
			);
		}
		self::toggle_row( 'log_enabled', __( 'Activity log', 'stockvane' ), __( 'Keep a list of AI requests (last 300).', 'stockvane' ), $s['log_enabled'] );
		echo '</table>';

		if ( $can ) {
			submit_button( __( 'Save settings', 'stockvane' ) );
		} else {
			echo '<p>' . esc_html__( 'Only shop managers can change these settings.', 'stockvane' ) . '</p>';
		}
		echo '</form>';

		self::server_cron_section();

		if ( $can ) {
			echo '<h2>' . esc_html__( 'Try the emails', 'stockvane' ) . '</h2><p>';
			foreach ( array(
				'weekly' => __( 'Send test weekly summary', 'stockvane' ),
				'stock'  => __( 'Send test stock alert', 'stockvane' ),
			) as $type => $label ) {
				printf(
					'<a class="button" href="%1$s">%2$s</a> ',
					esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=stockvane_test_email&type=' . $type ), 'stockvane_test_email' ) ),
					esc_html( $label )
				);
			}
			echo '</p>';
		}
	}

	/**
	 * Server cron guide on the settings tab.
	 */
	private static function server_cron_section() {
		$status = STOCKVANE_Server_Cron::status();
		$last   = STOCKVANE_Server_Cron::last_seen();

		echo '<h2 id="server-cron">' . esc_html__( 'Make email reports always on time (optional, 3 minutes)', 'stockvane' ) . '</h2>';
		echo '<p class="stockvane-muted" style="max-width:820px">' . esc_html__( 'WordPress runs scheduled tasks only when someone visits your site, so on quiet sites an email can arrive late. A "cron job" on your hosting wakes your site every 15 minutes. You add it once in your hosting control panel by copying and pasting. Follow the steps below.', 'stockvane' ) . '</p>';

		if ( 'working' === $status ) {
			/* translators: %s: time ago */
			echo '<div class="stockvane-cron-status is-ok">&#10004; ' . esc_html( sprintf( __( 'Server cron is working. Last run %s ago. Nothing else to do.', 'stockvane' ), human_time_diff( $last ) ) ) . '</div>';
		} elseif ( 'stale' === $status ) {
			/* translators: %s: time ago */
			echo '<div class="stockvane-cron-status is-warn">&#9888; ' . esc_html( sprintf( __( 'Server cron last ran %s ago. Please check that the cron job is still in your hosting panel.', 'stockvane' ), human_time_diff( $last ) ) ) . '</div>';
		} else {
			echo '<div class="stockvane-cron-status">' . esc_html__( 'Not set up yet. When you finish the steps, this box turns green within 15 minutes.', 'stockvane' ) . '</div>';
		}

		$fields = array(
			__( 'Minute', 'stockvane' )  => '*/15',
			__( 'Hour', 'stockvane' )    => '*',
			__( 'Day', 'stockvane' )     => '*',
			__( 'Month', 'stockvane' )   => '*',
			__( 'Weekday', 'stockvane' ) => '*',
		);

		if ( 'working' === $status ) {
			echo '<details><summary>' . esc_html__( 'Show the setup steps again', 'stockvane' ) . '</summary>';
		}
		echo '<ol class="stockvane-steps">';

		// Step 1.
		echo '<li><h3>' . esc_html__( 'Open your hosting control panel (cPanel)', 'stockvane' ) . '</h3>';
		echo '<p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="' . esc_url( STOCKVANE_Server_Cron::cpanel_url() ) . '">' . esc_html__( 'Open cPanel', 'stockvane' ) . ' &#8599;</a> ';
		echo '<code>' . esc_html( STOCKVANE_Server_Cron::cpanel_url() ) . '</code></p>';
		echo '<p class="stockvane-muted">' . esc_html__( 'Log in with the cPanel username and password from your hosting welcome email. If the button does not open a login page, log in to your hosting account and click "cPanel" there.', 'stockvane' ) . '</p></li>';

		// Step 2.
		echo '<li><h3>' . esc_html__( 'Open "Cron Jobs"', 'stockvane' ) . '</h3>';
		echo '<p>' . esc_html__( 'Type "cron" in the search box at the top of cPanel and click "Cron Jobs". It is in the Advanced section.', 'stockvane' ) . '</p>';
		echo '<div class="stockvane-mock" aria-hidden="true"><div class="stockvane-mock-bar"><span class="stockvane-mock-search">&#128269; cron</span></div>';
		echo '<div class="stockvane-mock-tiles"><span class="stockvane-mock-tile">&#9881;<br />Terminal</span><span class="stockvane-mock-tile is-hl">&#9200;<br />Cron Jobs</span><span class="stockvane-mock-tile">&#128202;<br />Track DNS</span></div>';
		echo '<div class="stockvane-mock-arrow">&#11014; ' . esc_html__( 'click this one', 'stockvane' ) . '</div></div></li>';

		// Step 3.
		echo '<li><h3>' . esc_html__( 'Fill in "Add New Cron Job" and click the blue button', 'stockvane' ) . '</h3>';
		echo '<p>' . esc_html__( 'Scroll to "Add New Cron Job". In "Common Settings" choose "Once Per Fifteen Minutes (*/15 * * * *)": that fills the five time boxes for you. Then copy the command below into the "Command" box and click "Add New Cron Job".', 'stockvane' ) . '</p>';
		echo '<div class="stockvane-mock stockvane-mock-form" aria-hidden="true">';
		echo '<div class="stockvane-mock-title">Add New Cron Job</div>';
		echo '<div class="stockvane-mock-row"><label>Common Settings</label><span class="stockvane-mock-input is-hl">Once Per Fifteen Minutes (*/15 * * * *) &#9662;</span></div>';
		foreach ( $fields as $label => $value ) {
			echo '<div class="stockvane-mock-row"><label>' . esc_html( $label ) . '</label><span class="stockvane-mock-input">' . esc_html( $value ) . '</span></div>';
		}
		echo '<div class="stockvane-mock-row"><label>Command</label><span class="stockvane-mock-input is-hl is-wide">' . esc_html( STOCKVANE_Server_Cron::command() ) . '</span></div>';
		echo '<div class="stockvane-mock-row"><label></label><span class="stockvane-mock-btn">Add New Cron Job</span></div></div>';

		self::copy_block( __( 'Command (paste into the "Command" box)', 'stockvane' ), __( 'This is already made for your site. Just copy it.', 'stockvane' ), STOCKVANE_Server_Cron::command() );

		echo '<details><summary>' . esc_html__( 'The time boxes did not fill in? Copy each value', 'stockvane' ) . '</summary><table class="widefat striped stockvane-table" style="max-width:420px"><tbody>';
		foreach ( $fields as $label => $value ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td><code>' . esc_html( $value ) . '</code></td><td><button type="button" class="button button-small stockvane-copy" data-copy="' . esc_attr( $value ) . '">' . esc_html__( 'Copy', 'stockvane' ) . '</button></td></tr>';
		}
		echo '</tbody></table></details></li>';

		// Step 4.
		echo '<li><h3>' . esc_html__( 'Come back here', 'stockvane' ) . '</h3>';
		echo '<p>' . esc_html__( 'Within 15 minutes the box above turns green and says "Server cron is working". Click the button to check.', 'stockvane' ) . '</p>';
		echo '<a class="button" href="' . esc_url( self::url( 'settings' ) . '#server-cron' ) . '">' . esc_html__( 'Check again', 'stockvane' ) . '</a></li>';
		echo '</ol>';
		if ( 'working' === $status ) {
			echo '</details>';
		}

		// Other panels and help.
		echo '<details style="max-width:900px"><summary>' . esc_html__( 'No cPanel? (Hostinger, Plesk, DirectAdmin, others)', 'stockvane' ) . '</summary>';
		echo '<ul class="stockvane-list" style="display:block">';
		echo '<li>' . esc_html__( 'Hostinger (hPanel): Advanced > Cron Jobs. Choose "Custom", type */15 in Minute and * in the rest, paste the command.', 'stockvane' ) . '</li>';
		echo '<li>' . esc_html__( 'Plesk: Websites & Domains > Scheduled Tasks > Add Task > "Run a command". Paste the command and choose every 15 minutes.', 'stockvane' ) . '</li>';
		echo '<li>' . esc_html__( 'DirectAdmin: Advanced Features > Cron Jobs. Minute */15, the rest *, paste the command.', 'stockvane' ) . '</li>';
		echo '</ul>';
		echo '<p>' . esc_html__( 'If wget is not available on your server, use this version instead:', 'stockvane' ) . '</p>';
		self::copy_block( __( 'Command (curl version)', 'stockvane' ), '', STOCKVANE_Server_Cron::command( 'curl' ) );
		echo '</details>';

		$support = sprintf(
			/* translators: 1: command, 2: site URL */
			__( "Hello,\n\nPlease add this cron job to my hosting account so WordPress scheduled tasks run on time. It should run every 15 minutes (*/15 * * * *):\n\n%1\$s\n\nWebsite: %2\$s\n\nThank you!", 'stockvane' ),
			STOCKVANE_Server_Cron::command(),
			home_url()
		);
		echo '<details style="max-width:900px"><summary>' . esc_html__( 'Rather ask your hosting company to do it?', 'stockvane' ) . '</summary>';
		self::copy_block( __( 'Message for your hosting support', 'stockvane' ), __( 'Copy this and send it through your hosting live chat or ticket.', 'stockvane' ), $support );
		echo '</details>';
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Save settings.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stockvane' ) );
		}
		check_admin_referer( 'stockvane_save_settings' );

		$values = array(
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in save_settings().
			'abilities'         => isset( $_POST['abilities'] ) ? (array) wp_unslash( $_POST['abilities'] ) : array(),
			'log_enabled'       => isset( $_POST['log_enabled'] ),
			'weekly_email'      => isset( $_POST['weekly_email'] ),
			'stock_alert_email' => isset( $_POST['stock_alert_email'] ),
			'email_to'          => isset( $_POST['email_to'] ) ? sanitize_email( wp_unslash( $_POST['email_to'] ) ) : '',
			'alert_days'        => isset( $_POST['alert_days'] ) ? absint( $_POST['alert_days'] ) : 7,
			'sales_window_days' => isset( $_POST['sales_window_days'] ) ? absint( $_POST['sales_window_days'] ) : 30,
		);
		STOCKVANE_Plugin::save_settings( $values );

		wp_safe_redirect( self::url( 'settings', array( 'stockvane_msg' => 'saved' ) ) );
		exit;
	}

	/**
	 * Clear the activity log.
	 */
	public static function handle_clear_log() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stockvane' ) );
		}
		check_admin_referer( 'stockvane_clear_log' );
		STOCKVANE_Logger::clear();
		wp_safe_redirect( self::url( 'activity', array( 'stockvane_msg' => 'cleared' ) ) );
		exit;
	}

	/**
	 * Send a test email.
	 */
	public static function handle_test_email() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stockvane' ) );
		}
		check_admin_referer( 'stockvane_test_email' );
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'weekly';
		$sent = 'stock' === $type ? STOCKVANE_Notifications::send_stock_alert( true ) : STOCKVANE_Notifications::send_weekly_report( true );
		wp_safe_redirect( self::url( 'settings', array( 'stockvane_msg' => $sent ? 'mail_ok' : 'mail_fail' ) ) );
		exit;
	}

	/**
	 * CSV export of a report.
	 */
	public static function handle_export() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stockvane' ) );
		}
		check_admin_referer( 'stockvane_export' );

		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$head = array();
		$rows = array();

		switch ( $type ) {
			case 'stock':
				$data = STOCKVANE_Insights::stock_forecast( self::stock_input( STOCKVANE_Insights::MAX_LIMIT, 60 ) );
				$head = array( 'Product ID', 'Product', 'SKU', 'In stock', 'Sold in window', 'Sold per day', 'Days left', 'Runs out on', 'Suggested reorder' );
				foreach ( is_wp_error( $data ) ? array() : $data['products'] as $p ) {
					$rows[] = array( $p['product_id'], $p['name'], $p['sku'], $p['stock_quantity'], $p['sold_in_window'], $p['avg_daily_sales'], $p['days_of_stock_left'], $p['estimated_stock_out'], $p['suggested_reorder'] );
				}
				break;
			case 'top':
				$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : 'last_30_days';
				$data   = STOCKVANE_Insights::top_products(
					array(
						'period'     => $period,
						'start_date' => isset( $_GET['start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : '',
						'end_date'   => isset( $_GET['end_date'] ) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) ) : '',
						'limit'      => STOCKVANE_Insights::MAX_LIMIT,
					)
				);
				$head   = array( 'Product ID', 'Product', 'SKU', 'Quantity', 'Net revenue', 'Orders' );
				foreach ( is_wp_error( $data ) ? array() : $data['products'] as $p ) {
					$rows[] = array( $p['product_id'], $p['name'], $p['sku'], $p['quantity'], $p['net_revenue'], $p['orders'] );
				}
				break;
			case 'slow':
				$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 60;
				$data = STOCKVANE_Insights::slow_movers(
					array(
						'days_without_sales' => $days,
						'limit'              => STOCKVANE_Insights::MAX_LIMIT,
					)
				);
				$head = array( 'Product ID', 'Product', 'SKU', 'Type', 'Price', 'In stock', 'Added' );
				foreach ( is_wp_error( $data ) ? array() : $data['products'] as $p ) {
					$rows[] = array( $p['product_id'], $p['name'], $p['sku'], $p['type'], $p['price'], $p['stock_quantity'], $p['created'] );
				}
				break;
			case 'orders':
				$data = STOCKVANE_Insights::orders_needing_attention( array( 'limit_per_group' => 50 ) );
				$head = array( 'Group', 'Order', 'Status', 'Customer first name', 'Total', 'Created', 'Waiting (hours)', 'Payment method' );
				foreach ( $data['groups'] as $key => $group ) {
					foreach ( $group['orders'] as $o ) {
						$rows[] = array( $key, $o['order_number'], $o['status'], $o['customer_name'], $o['total'], $o['created'], $o['age_hours'], $o['payment_method'] );
					}
				}
				break;
			case 'activity':
				$head = array( 'Time', 'Insight', 'User', 'From', 'Options', 'Success' );
				foreach ( STOCKVANE_Logger::recent( STOCKVANE_Logger::MAX_ROWS ) as $r ) {
					$rows[] = array( wp_date( 'Y-m-d H:i:s', (int) $r['time'] ), $r['ability'], $r['user'], $r['source'], $r['input'], $r['success'] ? 'yes' : 'no' );
				}
				break;
			default:
				wp_die( esc_html__( 'Unknown report.', 'stockvane' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=store-insights-' . $type . '-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $head );
		foreach ( $rows as $row ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $row ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Dashboard widget                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Register the widget.
	 */
	public static function dashboard_widget() {
		if ( current_user_can( self::CAPABILITY ) ) {
			wp_add_dashboard_widget( 'stockvane_dashboard', __( 'Store Insights', 'stockvane' ), array( __CLASS__, 'render_widget' ) );
		}
	}

	/**
	 * Widget content.
	 */
	public static function render_widget() {
		$summary = STOCKVANE_Insights::sales_summary( array( 'period' => 'last_7_days' ) );
		if ( is_wp_error( $summary ) ) {
			echo '<p>' . esc_html( $summary->get_error_message() ) . '</p>';
			return;
		}
		$cur = $summary['current'];
		echo '<div class="stockvane-cards is-compact">';
		self::card( __( 'Net sales (7 days)', 'stockvane' ), wc_price( $cur['net_sales'] ), $summary['change_percent']['net_sales'] );
		self::card( __( 'Orders', 'stockvane' ), esc_html( (string) $cur['orders'] ), $summary['change_percent']['orders'] );
		echo '</div>';

		$stock = STOCKVANE_Insights::stock_forecast( self::stock_input( 3 ) );
		if ( ! is_wp_error( $stock ) && $stock['products'] ) {
			echo '<p><strong>' . esc_html__( 'Running out soon:', 'stockvane' ) . '</strong></p><ul>';
			foreach ( $stock['products'] as $p ) {
				/* translators: 1: product name, 2: days */
				echo '<li>' . esc_html( sprintf( __( '%1$s: %2$s days left', 'stockvane' ), $p['name'], $p['days_of_stock_left'] ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open Store Insights', 'stockvane' ) . '</a></p>';
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Stock forecast input from settings.
	 *
	 * @param int      $limit Limit.
	 * @param int|null $days  Override alert days.
	 * @return array
	 */
	private static function stock_input( $limit, $days = null ) {
		return array(
			'alert_within_days' => null === $days ? (int) STOCKVANE_Plugin::get_setting( 'alert_days' ) : $days,
			'sales_window_days' => (int) STOCKVANE_Plugin::get_setting( 'sales_window_days' ),
			'limit'             => $limit,
		);
	}

	/**
	 * Intro text with an export button.
	 *
	 * @param string $text Text.
	 * @param string $type Export type.
	 * @param array  $args Extra export args.
	 */
	private static function intro( $text, $type, $args = array() ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Pass current filters to the export link.
		foreach ( array( 'period', 'start_date', 'end_date' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		// phpcs:enable
		$url = wp_nonce_url(
			add_query_arg(
				array_merge(
					array(
						'action' => 'stockvane_export',
						'type'   => $type,
					),
					$args
				),
				admin_url( 'admin-post.php' )
			),
			'stockvane_export'
		);
		echo '<div class="stockvane-intro"><p>' . esc_html( $text ) . '</p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download CSV', 'stockvane' ) . '</a></div>';
	}

	/**
	 * KPI card. Value is already escaped HTML.
	 *
	 * @param string     $label    Label.
	 * @param string     $value    Escaped HTML value.
	 * @param float|null $change   Change percent.
	 * @param string     $previous Escaped HTML previous value.
	 * @param string     $icon     Dashicon class.
	 * @param string     $tone     Colour tone.
	 */
	private static function card( $label, $value, $change = null, $previous = '', $icon = '', $tone = 'blue' ) {
		echo '<div class="stockvane-card is-' . esc_attr( $tone ) . '">';
		echo '<div class="stockvane-card-top"><span class="stockvane-card-label">' . esc_html( $label ) . '</span>';
		if ( $icon ) {
			echo '<span class="stockvane-card-icon dashicons ' . esc_attr( $icon ) . '"></span>';
		}
		echo '</div><div class="stockvane-card-value">' . wp_kses_post( $value ) . '</div><div class="stockvane-card-foot">';
		if ( null !== $change ) {
			$class = $change >= 0 ? 'is-up' : 'is-down';
			echo '<span class="stockvane-change ' . esc_attr( $class ) . '">' . esc_html( ( $change >= 0 ? '↑ ' : '↓ ' ) . abs( $change ) . '%' ) . '</span> ';
		}
		if ( '' !== $previous ) {
			/* translators: %s: previous value */
			echo '<span class="stockvane-card-prev">' . wp_kses_post( sprintf( __( 'vs %s before', 'stockvane' ), $previous ) ) . '</span>';
		}
		echo '</div></div>';
	}

	/**
	 * Open a panel with a header and a "View all" link.
	 *
	 * @param string $title Title.
	 * @param string $icon  Dashicon class.
	 * @param string $url   Link.
	 */
	private static function panel_open( $title, $icon, $url ) {
		echo '<div class="stockvane-panel"><div class="stockvane-panel-head"><h2><span class="dashicons ' . esc_attr( $icon ) . '"></span>' . esc_html( $title ) . '</h2>';
		echo '<a class="stockvane-link" href="' . esc_url( $url ) . '">' . esc_html__( 'View all', 'stockvane' ) . ' &rarr;</a></div>';
	}

	/**
	 * Friendly empty state.
	 *
	 * @param string $icon Dashicon class.
	 * @param string $text Text.
	 */
	private static function empty_state( $icon, $text ) {
		echo '<div class="stockvane-empty"><span class="dashicons ' . esc_attr( $icon ) . '"></span><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Daily net sales bar chart for the selected period.
	 *
	 * @param array $summary Sales summary.
	 * @param array $cur     Current totals.
	 */
	private static function sales_chart( $summary, $cur ) {
		$days = STOCKVANE_Insights::daily_sales( $summary['period']['start'], $summary['period']['end'] );
		if ( ! $days ) {
			return;
		}
		$max = max( 1, max( wp_list_pluck( $days, 'net_sales' ) ) );

		echo '<div class="stockvane-panel stockvane-chart-panel"><div class="stockvane-panel-head"><h2><span class="dashicons dashicons-chart-area"></span>' . esc_html__( 'Sales per day', 'stockvane' ) . '</h2>';
		echo '<span class="stockvane-muted">' . esc_html(
			sprintf(
				/* translators: 1: refunds, 2: customers */
				__( 'Refunds: %1$s · Customers: %2$d', 'stockvane' ),
				wp_strip_all_tags( wc_price( $cur['refunds'] ) ),
				$cur['customers']
			)
		) . '</span></div>';
		echo '<div class="stockvane-chart" role="img" aria-label="' . esc_attr__( 'Bar chart of net sales per day', 'stockvane' ) . '">';
		$label_every = count( $days ) > 14 ? (int) ceil( count( $days ) / 10 ) : 1;
		foreach ( array_values( $days ) as $i => $day ) {
			$height = $day['net_sales'] > 0 ? max( 3, round( $day['net_sales'] / $max * 100 ) ) : 0;
			$title  = sprintf(
				/* translators: 1: date, 2: amount, 3: orders */
				__( '%1$s: %2$s from %3$d orders', 'stockvane' ),
				wp_date( 'D j M', strtotime( $day['date'] ) ),
				wp_strip_all_tags( wc_price( $day['net_sales'] ) ),
				$day['orders']
			);
			echo '<div class="stockvane-bar-col" title="' . esc_attr( $title ) . '"><div class="stockvane-bar-track"><div class="stockvane-bar" style="height:' . esc_attr( (string) $height ) . '%">' . ( $day['net_sales'] > 0 && count( $days ) <= 31 ? '<span class="stockvane-bar-value">' . esc_html( (string) round( $day['net_sales'] ) ) . '</span>' : '' ) . '</div></div>';
			echo '<span class="stockvane-bar-label">' . ( 0 === $i % $label_every ? esc_html( wp_date( 'j M', strtotime( $day['date'] ) ) ) : '&nbsp;' ) . '</span></div>';
		}
		echo '</div></div>';
	}

	/**
	 * Table. Cells must already be escaped HTML.
	 *
	 * @param string[] $head    Header labels (plain text).
	 * @param array    $rows    Rows of escaped HTML cells.
	 * @param bool     $escaped Cells are escaped HTML.
	 */
	private static function table( $head, $rows, $escaped = true ) {
		echo '<div class="stockvane-table-wrap"><table class="stockvane-table"><thead><tr>';
		foreach ( $head as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . ( $escaped ? wp_kses_post( $cell ) : esc_html( $cell ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Copyable code block.
	 *
	 * @param string $title Title.
	 * @param string $help  Help text.
	 * @param string $text  Text to copy.
	 */
	private static function copy_block( $title, $help, $text ) {
		echo '<div class="stockvane-copy-block"><div class="stockvane-copy-head"><strong>' . esc_html( $title ) . '</strong>';
		echo '<button type="button" class="button button-primary stockvane-copy" data-copy="' . esc_attr( $text ) . '">' . esc_html__( 'Copy', 'stockvane' ) . '</button></div>';
		echo '<p class="stockvane-muted">' . esc_html( $help ) . '</p><pre>' . esc_html( $text ) . '</pre></div>';
	}

	/**
	 * Toggle row for the settings form.
	 *
	 * @param string $name    Field name.
	 * @param string $label   Label.
	 * @param string $help    Help text.
	 * @param bool   $checked Checked.
	 */
	private static function toggle_row( $name, $label, $help, $checked ) {
		printf(
			'<tr><th scope="row">%1$s</th><td><label class="stockvane-switch"><input type="checkbox" name="%2$s" value="1" %3$s /><span></span></label> <span class="description">%4$s</span></td></tr>',
			esc_html( $label ),
			esc_attr( $name ),
			checked( (bool) $checked, true, false ),
			esc_html( $help )
		);
	}

	/**
	 * Select row for the settings form.
	 *
	 * @param string $name    Field name.
	 * @param string $label   Label.
	 * @param int[]  $options Options.
	 * @param int    $value   Selected value.
	 * @param string $suffix  Unit.
	 */
	private static function select_row( $name, $label, $options, $value, $suffix ) {
		echo '<tr><th scope="row"><label for="stockvane_' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><select id="stockvane_' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $option ) {
			printf( '<option value="%1$d" %2$s>%1$d</option>', (int) $option, selected( $value, $option, false ) );
		}
		echo '</select> ' . esc_html( $suffix ) . '</td></tr>';
	}

	/**
	 * Product edit link.
	 *
	 * @param int    $id   Product or variation ID.
	 * @param string $name Name.
	 * @return string Escaped HTML.
	 */
	private static function product_link( $id, $name ) {
		$product = wc_get_product( $id );
		$edit_id = $product && $product->get_parent_id() ? $product->get_parent_id() : $id;
		$url     = get_edit_post_link( $edit_id );
		return $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
	}

	/**
	 * Coloured badge for days of stock left.
	 *
	 * @param float    $days      Days left.
	 * @param int|null $threshold Alert threshold.
	 * @return string Escaped HTML.
	 */
	private static function days_badge( $days, $threshold = null ) {
		$threshold = null === $threshold ? (int) STOCKVANE_Plugin::get_setting( 'alert_days' ) : $threshold;
		$class     = $days <= 0 ? 'is-out' : ( $days <= $threshold ? 'is-warn' : 'is-ok' );
		$label     = $days <= 0 ? __( 'Out of stock', 'stockvane' ) : (string) $days;
		return '<span class="stockvane-count ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Human age from hours.
	 *
	 * @param int|null $hours Hours.
	 * @return string
	 */
	private static function age( $hours ) {
		if ( null === $hours ) {
			return '';
		}
		if ( $hours < 48 ) {
			/* translators: %d: hours */
			return sprintf( _n( '%d hour', '%d hours', $hours, 'stockvane' ), $hours );
		}
		$days = (int) floor( $hours / 24 );
		/* translators: %d: days */
		return sprintf( _n( '%d day', '%d days', $days, 'stockvane' ), $days );
	}

	/**
	 * Error box.
	 *
	 * @param WP_Error $error Error.
	 */
	private static function error_box( $error ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $error->get_error_message() ) . '</p></div>';
	}

	/**
	 * Ability labels by name.
	 *
	 * @return array
	 */
	private static function ability_labels() {
		$labels = array();
		foreach ( STOCKVANE_Abilities::definitions() as $name => $def ) {
			$labels[ $name ] = $def['label'];
		}
		return $labels;
	}

	/**
	 * Find the MCP Adapter plugin.
	 *
	 * @return array|null file and active flag.
	 */
	private static function adapter_plugin() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( 0 === strpos( $file, 'mcp-adapter/' ) ) {
				return array(
					'file'   => $file,
					'active' => is_plugin_active( $file ),
				);
			}
		}
		return null;
	}

	/**
	 * Stop spreadsheet formula injection in CSV cells.
	 *
	 * @param mixed $value Cell.
	 * @return mixed
	 */
	public static function csv_safe( $value ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
