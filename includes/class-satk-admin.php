<?php
/**
 * Admin screens: insights dashboard, AI connection wizard, activity log,
 * settings, CSV export and the WordPress dashboard widget.
 *
 * @package StoreAgentToolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class SATK_Admin {

	const PAGE       = 'store-insights';
	const CAPABILITY = 'view_woocommerce_reports';
	const KEY_NAME   = 'Store Agent Toolkit (AI assistant)';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );

		add_action( 'admin_post_satk_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_satk_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_satk_create_key', array( __CLASS__, 'handle_create_key' ) );
		add_action( 'admin_post_satk_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_post_satk_test_email', array( __CLASS__, 'handle_test_email' ) );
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
			'overview' => __( 'Overview', 'store-agent-toolkit' ),
			'stock'    => __( 'Stock forecast', 'store-agent-toolkit' ),
			'top'      => __( 'Top products', 'store-agent-toolkit' ),
			'slow'     => __( 'Slow movers', 'store-agent-toolkit' ),
			'orders'   => __( 'Needs attention', 'store-agent-toolkit' ),
			'activity' => __( 'AI activity log', 'store-agent-toolkit' ),
			'connect'  => __( 'Connect AI', 'store-agent-toolkit' ),
			'settings' => __( 'Settings', 'store-agent-toolkit' ),
		);
	}

	/**
	 * Menu item under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Store Insights', 'store-agent-toolkit' ),
			__( 'Store Insights', 'store-agent-toolkit' ),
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
		$url = plugin_dir_url( SATK_FILE );
		// Version + file time, so browsers and caching plugins always load the newest file.
		$css_ver = SATK_VERSION . '.' . (int) filemtime( SATK_DIR . 'assets/admin.css' );
		$js_ver  = SATK_VERSION . '.' . (int) filemtime( SATK_DIR . 'assets/admin.js' );
		wp_enqueue_style( 'satk-admin', $url . 'assets/admin.css', array(), $css_ver );
		wp_enqueue_script( 'satk-admin', $url . 'assets/admin.js', array(), $js_ver, true );
		wp_localize_script(
			'satk-admin',
			'satkAdmin',
			array(
				'copied' => __( 'Copied!', 'store-agent-toolkit' ),
				'copy'   => __( 'Copy', 'store-agent-toolkit' ),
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

		echo '<div class="wrap satk-wrap">';
		echo '<div class="satk-header"><div class="satk-brand"><span class="satk-logo dashicons dashicons-chart-bar"></span><div>';
		echo '<h1 class="satk-title">' . esc_html__( 'Store Insights', 'store-agent-toolkit' ) . '</h1>';
		echo '<p class="satk-subtitle">' . esc_html__( 'What sells, what runs out and what needs your attention.', 'store-agent-toolkit' ) . '</p>';
		echo '</div></div>';
		echo '<div class="satk-header-actions"><a class="button" href="' . esc_url( self::url( 'settings' ) ) . '"><span class="dashicons dashicons-email-alt"></span> ' . esc_html__( 'Email reports', 'store-agent-toolkit' ) . '</a> ';
		echo '<a class="button button-primary" href="' . esc_url( self::url( 'connect' ) ) . '"><span class="dashicons dashicons-format-chat"></span> ' . esc_html__( 'Ask AI', 'store-agent-toolkit' ) . '</a></div></div>';

		echo '<nav class="satk-tabs" aria-label="' . esc_attr__( 'Store Insights sections', 'store-agent-toolkit' ) . '">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%1$s" class="satk-tab %2$s"%4$s><span class="dashicons %5$s"></span>%3$s</a>',
				esc_url( self::url( $slug ) ),
				$slug === $tab ? 'is-active' : '',
				esc_html( $label ),
				$slug === $tab ? ' aria-current="page"' : '',
				esc_attr( $icons[ $slug ] )
			);
		}
		echo '</nav>';
		self::notices();
		echo '<div class="satk-body">';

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
		$msg = isset( $_GET['satk_msg'] ) ? sanitize_key( wp_unslash( $_GET['satk_msg'] ) ) : '';
		$map = array(
			'saved'     => array( 'success', __( 'Settings saved.', 'store-agent-toolkit' ) ),
			'cleared'   => array( 'success', __( 'Activity log cleared.', 'store-agent-toolkit' ) ),
			'mail_ok'   => array( 'success', __( 'Test email sent. Check your inbox (and spam folder).', 'store-agent-toolkit' ) ),
			'mail_fail' => array( 'error', __( 'The email could not be sent. Your site may need an SMTP plugin to send email.', 'store-agent-toolkit' ) ),
			'key_fail'  => array( 'error', __( 'The connection key could not be created. Application passwords may be turned off on this site, or the site is not using HTTPS.', 'store-agent-toolkit' ) ),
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
		if ( ! in_array( $period, SATK_Insights::periods(), true ) ) {
			$period = 'last_7_days';
		}

		$labels = array(
			'today'        => __( 'Today', 'store-agent-toolkit' ),
			'yesterday'    => __( 'Yesterday', 'store-agent-toolkit' ),
			'last_7_days'  => __( 'Last 7 days', 'store-agent-toolkit' ),
			'last_30_days' => __( 'Last 30 days', 'store-agent-toolkit' ),
			'this_month'   => __( 'This month', 'store-agent-toolkit' ),
			'last_month'   => __( 'Last month', 'store-agent-toolkit' ),
			'custom'       => __( 'Custom dates', 'store-agent-toolkit' ),
		);

		echo '<form method="get" class="satk-filter">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '" />';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		echo '<select name="period" class="satk-period">';
		foreach ( $labels as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $period, $value, false ), esc_html( $label ) );
		}
		echo '</select> ';
		printf( '<span class="satk-custom-dates"><input type="date" name="start_date" value="%1$s" /> &ndash; <input type="date" name="end_date" value="%2$s" /></span> ', esc_attr( $start ), esc_attr( $end ) );
		submit_button( __( 'Show', 'store-agent-toolkit' ), 'secondary', '', false );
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
		$summary = SATK_Insights::sales_summary( $input );
		if ( is_wp_error( $summary ) ) {
			self::error_box( $summary );
			return;
		}

		$cur  = $summary['current'];
		$chg  = $summary['change_percent'];
		$prev = $summary['previous'];

		echo '<p class="satk-muted">' . esc_html(
			sprintf(
				/* translators: 1: start date, 2: end date */
				__( '%1$s – %2$s, compared with the same number of days before.', 'store-agent-toolkit' ),
				wp_date( 'j M Y', strtotime( $summary['period']['start'] ) ),
				wp_date( 'j M Y', strtotime( $summary['period']['end'] ) )
			)
		) . '</p>';

		echo '<div class="satk-cards">';
		self::card( __( 'Net sales', 'store-agent-toolkit' ), wc_price( $cur['net_sales'] ), $chg['net_sales'], wc_price( $prev['net_sales'] ), 'dashicons-money-alt', 'blue' );
		self::card( __( 'Orders', 'store-agent-toolkit' ), esc_html( (string) $cur['orders'] ), $chg['orders'], esc_html( (string) $prev['orders'] ), 'dashicons-cart', 'purple' );
		self::card( __( 'Avg. order value', 'store-agent-toolkit' ), wc_price( $cur['avg_order_value'] ), $chg['avg_order_value'], wc_price( $prev['avg_order_value'] ), 'dashicons-chart-line', 'teal' );
		self::card( __( 'Items sold', 'store-agent-toolkit' ), esc_html( (string) $cur['items_sold'] ), $chg['items_sold'], esc_html( (string) $prev['items_sold'] ), 'dashicons-products', 'orange' );
		echo '</div>';

		self::sales_chart( $summary, $cur );

		echo '<div class="satk-grid">';

		// Stock alerts.
		$stock = SATK_Insights::stock_forecast( self::stock_input( 5 ) );
		self::panel_open( __( 'Running out soon', 'store-agent-toolkit' ), 'dashicons-archive', self::url( 'stock' ) );
		if ( ! is_wp_error( $stock ) && $stock['products'] ) {
			$rows = array();
			foreach ( $stock['products'] as $p ) {
				$rows[] = array( self::product_link( $p['product_id'], $p['name'] ), self::days_badge( $p['days_of_stock_left'] ) );
			}
			self::table( array( __( 'Product', 'store-agent-toolkit' ), __( 'Days left', 'store-agent-toolkit' ) ), $rows, true );
		} else {
			self::empty_state( 'dashicons-yes-alt', __( 'Nothing is running out soon.', 'store-agent-toolkit' ) );
		}
		echo '</div>';

		// Top products.
		$top = SATK_Insights::top_products( array_merge( $input, array( 'limit' => 5 ) ) );
		self::panel_open( __( 'Best sellers', 'store-agent-toolkit' ), 'dashicons-awards', self::url( 'top' ) );
		if ( ! is_wp_error( $top ) && $top['products'] ) {
			$rows = array();
			foreach ( $top['products'] as $p ) {
				$rows[] = array( self::product_link( $p['product_id'], $p['name'] ), esc_html( (string) $p['quantity'] ), wc_price( $p['net_revenue'] ) );
			}
			self::table( array( __( 'Product', 'store-agent-toolkit' ), __( 'Sold', 'store-agent-toolkit' ), __( 'Revenue', 'store-agent-toolkit' ) ), $rows, true );
		} else {
			self::empty_state( 'dashicons-chart-bar', __( 'No sales in this period.', 'store-agent-toolkit' ) );
		}
		echo '</div>';

		// Orders needing attention.
		$attn = SATK_Insights::orders_needing_attention( array( 'limit_per_group' => 1 ) );
		self::panel_open( __( 'Needs attention', 'store-agent-toolkit' ), 'dashicons-flag', self::url( 'orders' ) );
		echo '<ul class="satk-list">';
		foreach ( $attn['groups'] as $key => $group ) {
			printf(
				'<li><span class="satk-count %1$s">%2$d</span> %3$s</li>',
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
		$days   = (int) SATK_Plugin::get_setting( 'alert_days' );
		$window = (int) SATK_Plugin::get_setting( 'sales_window_days' );
		$data   = SATK_Insights::stock_forecast( self::stock_input( SATK_Insights::MAX_LIMIT, 60 ) );

		self::intro(
			sprintf(
				/* translators: 1: number of days of sales used, 2: alert days */
				__( 'Products that are out of stock or will run out in the next 60 days, based on how fast they sold in the last %1$d days. Your alert threshold is %2$d days (change it under Settings). Only products with "Manage stock" turned on are included.', 'store-agent-toolkit' ),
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
			echo '<p class="satk-good">' . esc_html__( 'Nothing will run out in the next 60 days at the current sales speed.', 'store-agent-toolkit' ) . '</p>';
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
				__( 'Product', 'store-agent-toolkit' ),
				__( 'SKU', 'store-agent-toolkit' ),
				__( 'In stock', 'store-agent-toolkit' ),
				__( 'Sold per day', 'store-agent-toolkit' ),
				__( 'Days left', 'store-agent-toolkit' ),
				__( 'Runs out on', 'store-agent-toolkit' ),
				__( 'Suggested reorder', 'store-agent-toolkit' ),
			),
			$rows,
			true
		);
		echo '<p class="satk-muted">' . esc_html__( 'Suggested reorder = enough stock for the same number of days as the sales window, minus what you have.', 'store-agent-toolkit' ) . '</p>';
	}

	/**
	 * Top products tab.
	 */
	private static function tab_top() {
		self::intro( __( 'Your best-selling products. Variations are listed separately so you can see which size or colour sells.', 'store-agent-toolkit' ), 'top' );
		$input = self::period_picker( 'top' );

		foreach ( array(
			'quantity' => __( 'By quantity sold', 'store-agent-toolkit' ),
			'revenue'  => __( 'By revenue', 'store-agent-toolkit' ),
		) as $order_by => $title ) {
			$data = SATK_Insights::top_products(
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
				echo '<p class="satk-muted">' . esc_html__( 'No sales in this period.', 'store-agent-toolkit' ) . '</p>';
				continue;
			}
			$rows = array();
			foreach ( $data['products'] as $i => $p ) {
				$rows[] = array( esc_html( (string) ( $i + 1 ) ), self::product_link( $p['product_id'], $p['name'] ), esc_html( $p['sku'] ), esc_html( (string) $p['quantity'] ), wc_price( $p['net_revenue'] ), esc_html( (string) $p['orders'] ) );
			}
			self::table( array( '#', __( 'Product', 'store-agent-toolkit' ), __( 'SKU', 'store-agent-toolkit' ), __( 'Sold', 'store-agent-toolkit' ), __( 'Net revenue', 'store-agent-toolkit' ), __( 'Orders', 'store-agent-toolkit' ) ), $rows, true );
		}
	}

	/**
	 * Slow movers tab.
	 */
	private static function tab_slow() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 60;
		$days = in_array( $days, array( 30, 60, 90, 180 ), true ) ? $days : 60;

		self::intro( __( 'Published, in-stock products that have not sold at all recently. Good candidates for a discount, a bundle, better photos or a clearance sale.', 'store-agent-toolkit' ), 'slow', array( 'days' => $days ) );

		echo '<p>';
		foreach ( array( 30, 60, 90, 180 ) as $option ) {
			printf(
				'<a class="button %1$s" href="%2$s">%3$s</a> ',
				$option === $days ? 'button-primary' : '',
				esc_url( self::url( 'slow', array( 'days' => $option ) ) ),
				/* translators: %d: number of days */
				esc_html( sprintf( __( 'No sales in %d days', 'store-agent-toolkit' ), $option ) )
			);
		}
		echo '</p>';

		$data = SATK_Insights::slow_movers(
			array(
				'days_without_sales' => $days,
				'limit'              => SATK_Insights::MAX_LIMIT,
			)
		);
		if ( is_wp_error( $data ) ) {
			self::error_box( $data );
			return;
		}
		if ( ! $data['products'] ) {
			echo '<p class="satk-good">' . esc_html__( 'Every in-stock product has sold recently.', 'store-agent-toolkit' ) . '</p>';
			return;
		}
		$rows = array();
		foreach ( $data['products'] as $p ) {
			$rows[] = array( self::product_link( $p['product_id'], $p['name'] ), esc_html( $p['sku'] ), '' !== $p['price'] ? wc_price( (float) $p['price'] ) : '&mdash;', esc_html( null === $p['stock_quantity'] ? '—' : (string) $p['stock_quantity'] ), esc_html( (string) $p['created'] ) );
		}
		self::table( array( __( 'Product', 'store-agent-toolkit' ), __( 'SKU', 'store-agent-toolkit' ), __( 'Price', 'store-agent-toolkit' ), __( 'In stock', 'store-agent-toolkit' ), __( 'Added', 'store-agent-toolkit' ) ), $rows, true );
	}

	/**
	 * Orders needing attention tab.
	 */
	private static function tab_orders() {
		self::intro( __( 'Orders that are easy to forget: payments waiting too long, failed payments, orders on hold and paid orders that have not shipped yet.', 'store-agent-toolkit' ), 'orders' );

		$data   = SATK_Insights::orders_needing_attention( array( 'limit_per_group' => 25 ) );
		$titles = array(
			'pending_payment' => __( 'Waiting for payment', 'store-agent-toolkit' ),
			'failed'          => __( 'Failed payments', 'store-agent-toolkit' ),
			'on_hold'         => __( 'On hold', 'store-agent-toolkit' ),
			'slow_processing' => __( 'Paid but not shipped', 'store-agent-toolkit' ),
		);

		foreach ( $data['groups'] as $key => $group ) {
			printf( '<h2>%1$s <span class="satk-count %2$s">%3$d</span></h2>', esc_html( $titles[ $key ] ), $group['total'] ? 'is-warn' : 'is-ok', (int) $group['total'] );
			echo '<p class="satk-muted">' . esc_html( $group['reason'] ) . '</p>';
			if ( ! $group['orders'] ) {
				echo '<p class="satk-good">' . esc_html__( 'None.', 'store-agent-toolkit' ) . '</p>';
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
			self::table( array( __( 'Order', 'store-agent-toolkit' ), __( 'Customer', 'store-agent-toolkit' ), __( 'Total', 'store-agent-toolkit' ), __( 'Created', 'store-agent-toolkit' ), __( 'Waiting', 'store-agent-toolkit' ), __( 'Payment', 'store-agent-toolkit' ) ), $rows, true );
		}
	}

	/**
	 * Activity log tab.
	 */
	private static function tab_activity() {
		self::intro( __( 'Every time an AI assistant (or anything else) used one of these insights, it is listed here: when, which insight, as which WordPress user, and from where. All insights are read-only, so nothing in your store was changed.', 'store-agent-toolkit' ), 'activity' );

		if ( ! SATK_Plugin::get_setting( 'log_enabled' ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Logging is turned off in Settings.', 'store-agent-toolkit' ) . '</p></div>';
		}

		$rows_data = SATK_Logger::recent( 200 );
		if ( ! $rows_data ) {
			echo '<p class="satk-muted">' . esc_html__( 'No activity yet. After you connect an AI assistant, its requests will show up here.', 'store-agent-toolkit' ) . '</p>';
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
				$r['success'] ? '<span class="satk-count is-ok">OK</span>' : '<span class="satk-count is-warn">' . esc_html__( 'Error', 'store-agent-toolkit' ) . '</span>',
			);
		}
		self::table( array( __( 'Time', 'store-agent-toolkit' ), __( 'Insight', 'store-agent-toolkit' ), __( 'User', 'store-agent-toolkit' ), __( 'From', 'store-agent-toolkit' ), __( 'Options', 'store-agent-toolkit' ), __( 'Result', 'store-agent-toolkit' ) ), $rows, true );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'satk_clear_log' );
		echo '<input type="hidden" name="action" value="satk_clear_log" />';
		submit_button( __( 'Clear log', 'store-agent-toolkit' ), 'delete', '', false );
		echo '</form>';
	}

	/**
	 * AI connection wizard.
	 */
	private static function tab_connect() {
		$user     = wp_get_current_user();
		$has_api  = function_exists( 'wp_register_ability' );
		$adapter  = self::adapter_plugin();
		$endpoint = rest_url( 'mcp/mcp-adapter-default-server' );
		$keys_ok  = function_exists( 'wp_is_application_passwords_available_for_user' ) && wp_is_application_passwords_available_for_user( $user );
		$new_key  = get_transient( 'satk_new_key_' . $user->ID );
		if ( $new_key ) {
			delete_transient( 'satk_new_key_' . $user->ID );
		}

		echo '<div class="satk-explain">';
		echo '<div class="satk-explain-text">';
		echo '<h2>' . esc_html__( 'Ask your store questions in plain words', 'store-agent-toolkit' ) . '</h2>';
		echo '<p>' . esc_html__( 'If you use an AI assistant such as Claude, you can connect it to this store. Then, instead of opening reports, you just ask, and the assistant answers using your real store data from the other tabs.', 'store-agent-toolkit' ) . '</p>';
		echo '<ul class="satk-explain-list">';
		echo '<li><strong>' . esc_html__( 'Where do I see the answer?', 'store-agent-toolkit' ) . '</strong> ' . esc_html__( 'In your AI app (for example the Claude desktop app), not inside WordPress. You type a question there and it replies.', 'store-agent-toolkit' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Do I need this?', 'store-agent-toolkit' ) . '</strong> ' . esc_html__( 'No, it is optional. All reports, emails and CSV downloads already work without it. Skip this page if you do not use an AI assistant.', 'store-agent-toolkit' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Does it cost anything?', 'store-agent-toolkit' ) . '</strong> ' . esc_html__( 'This plugin is free. You use the AI app you already have.', 'store-agent-toolkit' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Is it safe?', 'store-agent-toolkit' ) . '</strong> ' . esc_html__( 'The assistant can only read the reports you allow in Settings. It cannot change products, orders or customers. Every request is listed in the AI activity log.', 'store-agent-toolkit' ) . '</li>';
		echo '</ul></div>';

		echo '<div class="satk-chat" aria-hidden="true">';
		echo '<div class="satk-chat-head">' . esc_html__( 'Example in your AI app', 'store-agent-toolkit' ) . '</div>';
		echo '<div class="satk-bubble is-user">' . esc_html__( 'Which products will run out in the next two weeks?', 'store-agent-toolkit' ) . '</div>';
		echo '<div class="satk-bubble is-ai">' . esc_html__( 'Two products need attention: Blue Hoodie has 6 left and sells about 0.7 a day, so it runs out around 12 December. Reorder about 14. Sold Out Mug is already out of stock.', 'store-agent-toolkit' ) . '</div>';
		echo '<div class="satk-bubble is-user">' . esc_html__( 'How were sales this week compared with last week?', 'store-agent-toolkit' ) . '</div>';
		echo '<div class="satk-bubble is-ai">' . esc_html__( 'Net sales were $378 from 7 orders, up 12% on last week. Average order value stayed at $54.', 'store-agent-toolkit' ) . '</div>';
		echo '</div></div>';

		echo '<p class="satk-lead">' . esc_html__( 'Set it up once in four steps. Everything is done with buttons; at the end you copy and paste one block into your AI app.', 'store-agent-toolkit' ) . '</p>';
		echo '<ol class="satk-steps">';

		// Step 1.
		echo '<li class="' . ( $has_api ? 'is-done' : 'is-todo' ) . '"><h3>' . esc_html__( 'WordPress 6.9 or newer', 'store-agent-toolkit' ) . '</h3>';
		if ( $has_api ) {
			echo '<p>' . esc_html__( 'Done. Your WordPress has the Abilities API.', 'store-agent-toolkit' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Your WordPress is too old for AI connections. Update WordPress, then come back here.', 'store-agent-toolkit' ) . '</p>';
			echo '<a class="button button-primary" href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Go to updates', 'store-agent-toolkit' ) . '</a>';
		}
		echo '</li>';

		// Step 2.
		$adapter_done = $adapter && $adapter['active'];
		echo '<li class="' . ( $adapter_done ? 'is-done' : 'is-todo' ) . '"><h3>' . esc_html__( 'Install the free "translator" plugin (MCP Adapter)', 'store-agent-toolkit' ) . '</h3>';
		if ( $adapter_done ) {
			echo '<p>' . esc_html__( 'Done. The translator (MCP Adapter) is active. You never need to open it.', 'store-agent-toolkit' ) . '</p>';
		} elseif ( $adapter ) {
			echo '<p>' . esc_html__( 'It is installed but not active.', 'store-agent-toolkit' ) . '</p>';
			if ( current_user_can( 'activate_plugins' ) ) {
				$url = wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $adapter['file'] ) ), 'activate-plugin_' . $adapter['file'] );
				echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Activate MCP Adapter', 'store-agent-toolkit' ) . '</a>';
			}
		} else {
			echo '<p>' . esc_html__( 'Why is this needed? AI apps talk in a language called MCP. WordPress does not speak it on its own. MCP Adapter is the free, official plugin from the WordPress team that translates between the two. Without it, your AI app cannot reach your store. You install it once and never need to open it.', 'store-agent-toolkit' ) . '</p>';
			if ( current_user_can( 'install_plugins' ) ) {
				$url = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=mcp-adapter' ), 'install-plugin_mcp-adapter' );
				echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Install MCP Adapter', 'store-agent-toolkit' ) . '</a> ';
				echo '<span class="satk-muted">' . esc_html__( 'After it installs, click "Activate Plugin" and come back to this page.', 'store-agent-toolkit' ) . '</span>';
			} else {
				echo '<p>' . esc_html__( 'Ask a site administrator to install it.', 'store-agent-toolkit' ) . '</p>';
			}
		}
		echo '</li>';

		// Step 3.
		echo '<li class="' . ( $new_key ? 'is-done' : 'is-todo' ) . '"><h3>' . esc_html__( 'Create a connection key', 'store-agent-toolkit' ) . '</h3>';
		if ( ! $keys_ok ) {
			echo '<p>' . esc_html__( 'Connection keys (WordPress application passwords) are not available for your account. They need HTTPS, and a security plugin may have turned them off.', 'store-agent-toolkit' ) . '</p>';
		} elseif ( $new_key ) {
			echo '<p><strong>' . esc_html__( 'Your key is ready. Copy one of the blocks below now: for your safety it is shown only once.', 'store-agent-toolkit' ) . '</strong></p>';
		} else {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: user login */
					__( 'This creates a key for your user (%s). The AI assistant will see only what this user can see, and these insights are read-only. You can remove the key any time from your profile.', 'store-agent-toolkit' ),
					$user->user_login
				)
			) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'satk_create_key' );
			echo '<input type="hidden" name="action" value="satk_create_key" />';
			submit_button( __( 'Create connection key', 'store-agent-toolkit' ), 'primary', '', false );
			echo '</form>';
		}
		echo '</li>';

		// Step 4.
		echo '<li id="step-4" class="' . ( $new_key ? 'is-done' : 'is-todo' ) . '"><h3>' . esc_html__( 'Paste into your AI assistant', 'store-agent-toolkit' ) . '</h3>';
		if ( $new_key ) {
			$username = $user->user_login;
			$desktop  = wp_json_encode(
				array(
					'mcpServers' => array(
						sanitize_title( get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'my-store' ) => array(
							'command' => 'npx',
							'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
							'env'     => array(
								'WP_API_URL'      => $endpoint,
								'WP_API_USERNAME' => $username,
								'WP_API_PASSWORD' => $new_key,
							),
						),
					),
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			);
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth header for the user's own MCP client.
			$basic = base64_encode( $username . ':' . $new_key );
			$code  = 'claude mcp add --transport http ' . sanitize_title( get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'my-store' ) . ' ' . $endpoint . ' --header "Authorization: Basic ' . $basic . '"';

			self::copy_block( __( 'Claude Desktop, Cursor and other desktop apps', 'store-agent-toolkit' ), __( 'Claude Desktop: Settings > Developer > Edit Config. Paste this, save, and restart Claude. Needs Node.js installed on your computer.', 'store-agent-toolkit' ), $desktop );
			self::copy_block( __( 'Claude Code', 'store-agent-toolkit' ), __( 'Run this one command in your terminal.', 'store-agent-toolkit' ), $code );
			self::copy_block( __( 'Any other MCP client', 'store-agent-toolkit' ), __( 'Use these details. The password is your connection key.', 'store-agent-toolkit' ), "URL: {$endpoint}\nUsername: {$username}\nPassword: {$new_key}" );
		} else {
			echo '<p class="satk-muted">' . esc_html__( 'Ready-to-paste settings appear here after step 3.', 'store-agent-toolkit' ) . '</p>';
		}

		echo '<h4>' . esc_html__( 'Then just ask:', 'store-agent-toolkit' ) . '</h4><ul class="satk-prompts">';
		$prompts = array(
			__( 'How were sales this week compared with last week?', 'store-agent-toolkit' ),
			__( 'Which products will run out of stock in the next two weeks, and how many should I reorder?', 'store-agent-toolkit' ),
			__( 'What were my 10 best sellers last month by revenue?', 'store-agent-toolkit' ),
			__( 'Which products have not sold in 90 days? Suggest what to do with them.', 'store-agent-toolkit' ),
			__( 'Are there any orders I should look at today?', 'store-agent-toolkit' ),
			__( 'Give me a short weekly store review with three things to do.', 'store-agent-toolkit' ),
		);
		foreach ( $prompts as $prompt ) {
			echo '<li><span>' . esc_html( $prompt ) . '</span> <button type="button" class="button button-small satk-copy" data-copy="' . esc_attr( $prompt ) . '">' . esc_html__( 'Copy', 'store-agent-toolkit' ) . '</button></li>';
		}
		echo '</ul></li></ol>';
	}

	/**
	 * Settings tab.
	 */
	private static function tab_settings() {
		$s       = SATK_Plugin::settings();
		$enabled = SATK_Plugin::enabled_abilities();
		$can     = current_user_can( 'manage_woocommerce' );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'satk_save_settings' );
		echo '<input type="hidden" name="action" value="satk_save_settings" />';

		echo '<h2>' . esc_html__( 'Email reports', 'store-agent-toolkit' ) . '</h2><table class="form-table" role="presentation">';
		self::toggle_row( 'weekly_email', __( 'Weekly summary', 'store-agent-toolkit' ), __( 'Every Monday morning: sales vs the week before, best sellers, stock running out and orders needing attention.', 'store-agent-toolkit' ), $s['weekly_email'] );
		self::toggle_row( 'stock_alert_email', __( 'Daily stock alert', 'store-agent-toolkit' ), __( 'Every morning, only when something is about to run out.', 'store-agent-toolkit' ), $s['stock_alert_email'] );
		printf(
			'<tr><th scope="row"><label for="satk_email_to">%1$s</label></th><td><input type="email" class="regular-text" id="satk_email_to" name="email_to" value="%2$s" /></td></tr>',
			esc_html__( 'Send to', 'store-agent-toolkit' ),
			esc_attr( $s['email_to'] )
		);
		$schedule = array();
		foreach ( array(
			SATK_Notifications::WEEKLY_HOOK => __( 'Next weekly summary', 'store-agent-toolkit' ),
			SATK_Notifications::DAILY_HOOK  => __( 'Next stock check', 'store-agent-toolkit' ),
		) as $hook => $label ) {
			$next = SATK_Notifications::next_run( $hook );
			if ( $next ) {
				$schedule[] = $label . ': ' . wp_date( 'D, j M Y H:i', $next );
			}
		}
		echo '<tr><th scope="row">' . esc_html__( 'Schedule', 'store-agent-toolkit' ) . '</th><td><p class="description">';
		echo $schedule ? esc_html( implode( ' | ', $schedule ) ) : esc_html__( 'No emails scheduled.', 'store-agent-toolkit' );
		echo '<br />' . esc_html__( 'Runs automatically in the background with WooCommerce. No server cron job or cPanel setup is needed.', 'store-agent-toolkit' ) . '</p></td></tr>';
		echo '</table>';

		echo '<h2>' . esc_html__( 'Stock forecast', 'store-agent-toolkit' ) . '</h2><table class="form-table" role="presentation">';
		self::select_row( 'alert_days', __( 'Warn me when stock lasts less than', 'store-agent-toolkit' ), array( 3, 7, 14, 21, 30 ), (int) $s['alert_days'], __( 'days', 'store-agent-toolkit' ) );
		self::select_row( 'sales_window_days', __( 'Measure sales speed over the last', 'store-agent-toolkit' ), array( 14, 30, 60, 90 ), (int) $s['sales_window_days'], __( 'days', 'store-agent-toolkit' ) );
		echo '</table>';

		echo '<h2>' . esc_html__( 'What AI assistants may see', 'store-agent-toolkit' ) . '</h2>';
		echo '<p class="satk-muted">' . esc_html__( 'Untick anything you want to keep private. Only users who can view WooCommerce reports can use these, and all of them are read-only.', 'store-agent-toolkit' ) . '</p><table class="form-table" role="presentation">';
		foreach ( SATK_Abilities::definitions() as $name => $def ) {
			printf(
				'<tr><th scope="row">%1$s</th><td><label class="satk-switch"><input type="checkbox" name="abilities[]" value="%2$s" %3$s /><span></span></label> <span class="description">%4$s</span></td></tr>',
				esc_html( $def['label'] ),
				esc_attr( $name ),
				checked( in_array( $name, $enabled, true ), true, false ),
				esc_html( $def['description'] )
			);
		}
		self::toggle_row( 'log_enabled', __( 'Activity log', 'store-agent-toolkit' ), __( 'Keep a list of AI requests (last 300).', 'store-agent-toolkit' ), $s['log_enabled'] );
		echo '</table>';

		if ( $can ) {
			submit_button( __( 'Save settings', 'store-agent-toolkit' ) );
		} else {
			echo '<p>' . esc_html__( 'Only shop managers can change these settings.', 'store-agent-toolkit' ) . '</p>';
		}
		echo '</form>';

		self::server_cron_section();

		if ( $can ) {
			echo '<h2>' . esc_html__( 'Try the emails', 'store-agent-toolkit' ) . '</h2><p>';
			foreach ( array(
				'weekly' => __( 'Send test weekly summary', 'store-agent-toolkit' ),
				'stock'  => __( 'Send test stock alert', 'store-agent-toolkit' ),
			) as $type => $label ) {
				printf(
					'<a class="button" href="%1$s">%2$s</a> ',
					esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=satk_test_email&type=' . $type ), 'satk_test_email' ) ),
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
		$status = SATK_Server_Cron::status();
		$last   = SATK_Server_Cron::last_seen();

		echo '<h2 id="server-cron">' . esc_html__( 'Make email reports always on time (optional, 3 minutes)', 'store-agent-toolkit' ) . '</h2>';
		echo '<p class="satk-muted" style="max-width:820px">' . esc_html__( 'WordPress runs scheduled tasks only when someone visits your site, so on quiet sites an email can arrive late. A "cron job" on your hosting wakes your site every 15 minutes. You add it once in your hosting control panel by copying and pasting. Follow the steps below.', 'store-agent-toolkit' ) . '</p>';

		if ( 'working' === $status ) {
			/* translators: %s: time ago */
			echo '<div class="satk-cron-status is-ok">&#10004; ' . esc_html( sprintf( __( 'Server cron is working. Last run %s ago. Nothing else to do.', 'store-agent-toolkit' ), human_time_diff( $last ) ) ) . '</div>';
		} elseif ( 'stale' === $status ) {
			/* translators: %s: time ago */
			echo '<div class="satk-cron-status is-warn">&#9888; ' . esc_html( sprintf( __( 'Server cron last ran %s ago. Please check that the cron job is still in your hosting panel.', 'store-agent-toolkit' ), human_time_diff( $last ) ) ) . '</div>';
		} else {
			echo '<div class="satk-cron-status">' . esc_html__( 'Not set up yet. When you finish the steps, this box turns green within 15 minutes.', 'store-agent-toolkit' ) . '</div>';
		}

		$fields = array(
			__( 'Minute', 'store-agent-toolkit' )  => '*/15',
			__( 'Hour', 'store-agent-toolkit' )    => '*',
			__( 'Day', 'store-agent-toolkit' )     => '*',
			__( 'Month', 'store-agent-toolkit' )   => '*',
			__( 'Weekday', 'store-agent-toolkit' ) => '*',
		);

		if ( 'working' === $status ) {
			echo '<details><summary>' . esc_html__( 'Show the setup steps again', 'store-agent-toolkit' ) . '</summary>';
		}
		echo '<ol class="satk-steps">';

		// Step 1.
		echo '<li><h3>' . esc_html__( 'Open your hosting control panel (cPanel)', 'store-agent-toolkit' ) . '</h3>';
		echo '<p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="' . esc_url( SATK_Server_Cron::cpanel_url() ) . '">' . esc_html__( 'Open cPanel', 'store-agent-toolkit' ) . ' &#8599;</a> ';
		echo '<code>' . esc_html( SATK_Server_Cron::cpanel_url() ) . '</code></p>';
		echo '<p class="satk-muted">' . esc_html__( 'Log in with the cPanel username and password from your hosting welcome email. If the button does not open a login page, log in to your hosting account and click "cPanel" there.', 'store-agent-toolkit' ) . '</p></li>';

		// Step 2.
		echo '<li><h3>' . esc_html__( 'Open "Cron Jobs"', 'store-agent-toolkit' ) . '</h3>';
		echo '<p>' . esc_html__( 'Type "cron" in the search box at the top of cPanel and click "Cron Jobs". It is in the Advanced section.', 'store-agent-toolkit' ) . '</p>';
		echo '<div class="satk-mock" aria-hidden="true"><div class="satk-mock-bar"><span class="satk-mock-search">&#128269; cron</span></div>';
		echo '<div class="satk-mock-tiles"><span class="satk-mock-tile">&#9881;<br />Terminal</span><span class="satk-mock-tile is-hl">&#9200;<br />Cron Jobs</span><span class="satk-mock-tile">&#128202;<br />Track DNS</span></div>';
		echo '<div class="satk-mock-arrow">&#11014; ' . esc_html__( 'click this one', 'store-agent-toolkit' ) . '</div></div></li>';

		// Step 3.
		echo '<li><h3>' . esc_html__( 'Fill in "Add New Cron Job" and click the blue button', 'store-agent-toolkit' ) . '</h3>';
		echo '<p>' . esc_html__( 'Scroll to "Add New Cron Job". In "Common Settings" choose "Once Per Fifteen Minutes (*/15 * * * *)": that fills the five time boxes for you. Then copy the command below into the "Command" box and click "Add New Cron Job".', 'store-agent-toolkit' ) . '</p>';
		echo '<div class="satk-mock satk-mock-form" aria-hidden="true">';
		echo '<div class="satk-mock-title">Add New Cron Job</div>';
		echo '<div class="satk-mock-row"><label>Common Settings</label><span class="satk-mock-input is-hl">Once Per Fifteen Minutes (*/15 * * * *) &#9662;</span></div>';
		foreach ( $fields as $label => $value ) {
			echo '<div class="satk-mock-row"><label>' . esc_html( $label ) . '</label><span class="satk-mock-input">' . esc_html( $value ) . '</span></div>';
		}
		echo '<div class="satk-mock-row"><label>Command</label><span class="satk-mock-input is-hl is-wide">' . esc_html( SATK_Server_Cron::command() ) . '</span></div>';
		echo '<div class="satk-mock-row"><label></label><span class="satk-mock-btn">Add New Cron Job</span></div></div>';

		self::copy_block( __( 'Command (paste into the "Command" box)', 'store-agent-toolkit' ), __( 'This is already made for your site. Just copy it.', 'store-agent-toolkit' ), SATK_Server_Cron::command() );

		echo '<details><summary>' . esc_html__( 'The time boxes did not fill in? Copy each value', 'store-agent-toolkit' ) . '</summary><table class="widefat striped satk-table" style="max-width:420px"><tbody>';
		foreach ( $fields as $label => $value ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td><code>' . esc_html( $value ) . '</code></td><td><button type="button" class="button button-small satk-copy" data-copy="' . esc_attr( $value ) . '">' . esc_html__( 'Copy', 'store-agent-toolkit' ) . '</button></td></tr>';
		}
		echo '</tbody></table></details></li>';

		// Step 4.
		echo '<li><h3>' . esc_html__( 'Come back here', 'store-agent-toolkit' ) . '</h3>';
		echo '<p>' . esc_html__( 'Within 15 minutes the box above turns green and says "Server cron is working". Click the button to check.', 'store-agent-toolkit' ) . '</p>';
		echo '<a class="button" href="' . esc_url( self::url( 'settings' ) . '#server-cron' ) . '">' . esc_html__( 'Check again', 'store-agent-toolkit' ) . '</a></li>';
		echo '</ol>';
		if ( 'working' === $status ) {
			echo '</details>';
		}

		// Other panels and help.
		echo '<details style="max-width:900px"><summary>' . esc_html__( 'No cPanel? (Hostinger, Plesk, DirectAdmin, others)', 'store-agent-toolkit' ) . '</summary>';
		echo '<ul class="satk-list" style="display:block">';
		echo '<li>' . esc_html__( 'Hostinger (hPanel): Advanced > Cron Jobs. Choose "Custom", type */15 in Minute and * in the rest, paste the command.', 'store-agent-toolkit' ) . '</li>';
		echo '<li>' . esc_html__( 'Plesk: Websites & Domains > Scheduled Tasks > Add Task > "Run a command". Paste the command and choose every 15 minutes.', 'store-agent-toolkit' ) . '</li>';
		echo '<li>' . esc_html__( 'DirectAdmin: Advanced Features > Cron Jobs. Minute */15, the rest *, paste the command.', 'store-agent-toolkit' ) . '</li>';
		echo '</ul>';
		echo '<p>' . esc_html__( 'If wget is not available on your server, use this version instead:', 'store-agent-toolkit' ) . '</p>';
		self::copy_block( __( 'Command (curl version)', 'store-agent-toolkit' ), '', SATK_Server_Cron::command( 'curl' ) );
		echo '</details>';

		$support = sprintf(
			/* translators: 1: command, 2: site URL */
			__( "Hello,\n\nPlease add this cron job to my hosting account so WordPress scheduled tasks run on time. It should run every 15 minutes (*/15 * * * *):\n\n%1\$s\n\nWebsite: %2\$s\n\nThank you!", 'store-agent-toolkit' ),
			SATK_Server_Cron::command(),
			home_url()
		);
		echo '<details style="max-width:900px"><summary>' . esc_html__( 'Rather ask your hosting company to do it?', 'store-agent-toolkit' ) . '</summary>';
		self::copy_block( __( 'Message for your hosting support', 'store-agent-toolkit' ), __( 'Copy this and send it through your hosting live chat or ticket.', 'store-agent-toolkit' ), $support );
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
			wp_die( esc_html__( 'You are not allowed to do this.', 'store-agent-toolkit' ) );
		}
		check_admin_referer( 'satk_save_settings' );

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
		SATK_Plugin::save_settings( $values );

		wp_safe_redirect( self::url( 'settings', array( 'satk_msg' => 'saved' ) ) );
		exit;
	}

	/**
	 * Create an application password and keep it for one page view.
	 */
	public static function handle_create_key() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'store-agent-toolkit' ) );
		}
		check_admin_referer( 'satk_create_key' );

		$user = wp_get_current_user();
		if ( ! class_exists( 'WP_Application_Passwords' ) || ! wp_is_application_passwords_available_for_user( $user ) ) {
			wp_safe_redirect( self::url( 'connect', array( 'satk_msg' => 'key_fail' ) ) );
			exit;
		}

		$created = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => self::KEY_NAME ) );
		if ( is_wp_error( $created ) ) {
			wp_safe_redirect( self::url( 'connect', array( 'satk_msg' => 'key_fail' ) ) );
			exit;
		}

		set_transient( 'satk_new_key_' . $user->ID, $created[0], 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( 'connect' ) . '#step-4' );
		exit;
	}

	/**
	 * Clear the activity log.
	 */
	public static function handle_clear_log() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'store-agent-toolkit' ) );
		}
		check_admin_referer( 'satk_clear_log' );
		SATK_Logger::clear();
		wp_safe_redirect( self::url( 'activity', array( 'satk_msg' => 'cleared' ) ) );
		exit;
	}

	/**
	 * Send a test email.
	 */
	public static function handle_test_email() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'store-agent-toolkit' ) );
		}
		check_admin_referer( 'satk_test_email' );
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'weekly';
		$sent = 'stock' === $type ? SATK_Notifications::send_stock_alert( true ) : SATK_Notifications::send_weekly_report( true );
		wp_safe_redirect( self::url( 'settings', array( 'satk_msg' => $sent ? 'mail_ok' : 'mail_fail' ) ) );
		exit;
	}

	/**
	 * CSV export of a report.
	 */
	public static function handle_export() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'store-agent-toolkit' ) );
		}
		check_admin_referer( 'satk_export' );

		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$head = array();
		$rows = array();

		switch ( $type ) {
			case 'stock':
				$data = SATK_Insights::stock_forecast( self::stock_input( SATK_Insights::MAX_LIMIT, 60 ) );
				$head = array( 'Product ID', 'Product', 'SKU', 'In stock', 'Sold in window', 'Sold per day', 'Days left', 'Runs out on', 'Suggested reorder' );
				foreach ( is_wp_error( $data ) ? array() : $data['products'] as $p ) {
					$rows[] = array( $p['product_id'], $p['name'], $p['sku'], $p['stock_quantity'], $p['sold_in_window'], $p['avg_daily_sales'], $p['days_of_stock_left'], $p['estimated_stock_out'], $p['suggested_reorder'] );
				}
				break;
			case 'top':
				$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : 'last_30_days';
				$data   = SATK_Insights::top_products(
					array(
						'period'     => $period,
						'start_date' => isset( $_GET['start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : '',
						'end_date'   => isset( $_GET['end_date'] ) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) ) : '',
						'limit'      => SATK_Insights::MAX_LIMIT,
					)
				);
				$head   = array( 'Product ID', 'Product', 'SKU', 'Quantity', 'Net revenue', 'Orders' );
				foreach ( is_wp_error( $data ) ? array() : $data['products'] as $p ) {
					$rows[] = array( $p['product_id'], $p['name'], $p['sku'], $p['quantity'], $p['net_revenue'], $p['orders'] );
				}
				break;
			case 'slow':
				$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 60;
				$data = SATK_Insights::slow_movers(
					array(
						'days_without_sales' => $days,
						'limit'              => SATK_Insights::MAX_LIMIT,
					)
				);
				$head = array( 'Product ID', 'Product', 'SKU', 'Type', 'Price', 'In stock', 'Added' );
				foreach ( is_wp_error( $data ) ? array() : $data['products'] as $p ) {
					$rows[] = array( $p['product_id'], $p['name'], $p['sku'], $p['type'], $p['price'], $p['stock_quantity'], $p['created'] );
				}
				break;
			case 'orders':
				$data = SATK_Insights::orders_needing_attention( array( 'limit_per_group' => 50 ) );
				$head = array( 'Group', 'Order', 'Status', 'Customer first name', 'Total', 'Created', 'Waiting (hours)', 'Payment method' );
				foreach ( $data['groups'] as $key => $group ) {
					foreach ( $group['orders'] as $o ) {
						$rows[] = array( $key, $o['order_number'], $o['status'], $o['customer_name'], $o['total'], $o['created'], $o['age_hours'], $o['payment_method'] );
					}
				}
				break;
			case 'activity':
				$head = array( 'Time', 'Insight', 'User', 'From', 'Options', 'Success' );
				foreach ( SATK_Logger::recent( SATK_Logger::MAX_ROWS ) as $r ) {
					$rows[] = array( wp_date( 'Y-m-d H:i:s', (int) $r['time'] ), $r['ability'], $r['user'], $r['source'], $r['input'], $r['success'] ? 'yes' : 'no' );
				}
				break;
			default:
				wp_die( esc_html__( 'Unknown report.', 'store-agent-toolkit' ) );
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
			wp_add_dashboard_widget( 'satk_dashboard', __( 'Store Insights', 'store-agent-toolkit' ), array( __CLASS__, 'render_widget' ) );
		}
	}

	/**
	 * Widget content.
	 */
	public static function render_widget() {
		$summary = SATK_Insights::sales_summary( array( 'period' => 'last_7_days' ) );
		if ( is_wp_error( $summary ) ) {
			echo '<p>' . esc_html( $summary->get_error_message() ) . '</p>';
			return;
		}
		$cur = $summary['current'];
		echo '<div class="satk-cards is-compact">';
		self::card( __( 'Net sales (7 days)', 'store-agent-toolkit' ), wc_price( $cur['net_sales'] ), $summary['change_percent']['net_sales'] );
		self::card( __( 'Orders', 'store-agent-toolkit' ), esc_html( (string) $cur['orders'] ), $summary['change_percent']['orders'] );
		echo '</div>';

		$stock = SATK_Insights::stock_forecast( self::stock_input( 3 ) );
		if ( ! is_wp_error( $stock ) && $stock['products'] ) {
			echo '<p><strong>' . esc_html__( 'Running out soon:', 'store-agent-toolkit' ) . '</strong></p><ul>';
			foreach ( $stock['products'] as $p ) {
				/* translators: 1: product name, 2: days */
				echo '<li>' . esc_html( sprintf( __( '%1$s: %2$s days left', 'store-agent-toolkit' ), $p['name'], $p['days_of_stock_left'] ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open Store Insights', 'store-agent-toolkit' ) . '</a></p>';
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
			'alert_within_days' => null === $days ? (int) SATK_Plugin::get_setting( 'alert_days' ) : $days,
			'sales_window_days' => (int) SATK_Plugin::get_setting( 'sales_window_days' ),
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
						'action' => 'satk_export',
						'type'   => $type,
					),
					$args
				),
				admin_url( 'admin-post.php' )
			),
			'satk_export'
		);
		echo '<div class="satk-intro"><p>' . esc_html( $text ) . '</p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download CSV', 'store-agent-toolkit' ) . '</a></div>';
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
		echo '<div class="satk-card is-' . esc_attr( $tone ) . '">';
		echo '<div class="satk-card-top"><span class="satk-card-label">' . esc_html( $label ) . '</span>';
		if ( $icon ) {
			echo '<span class="satk-card-icon dashicons ' . esc_attr( $icon ) . '"></span>';
		}
		echo '</div><div class="satk-card-value">' . wp_kses_post( $value ) . '</div><div class="satk-card-foot">';
		if ( null !== $change ) {
			$class = $change >= 0 ? 'is-up' : 'is-down';
			echo '<span class="satk-change ' . esc_attr( $class ) . '">' . esc_html( ( $change >= 0 ? '↑ ' : '↓ ' ) . abs( $change ) . '%' ) . '</span> ';
		}
		if ( '' !== $previous ) {
			/* translators: %s: previous value */
			echo '<span class="satk-card-prev">' . wp_kses_post( sprintf( __( 'vs %s before', 'store-agent-toolkit' ), $previous ) ) . '</span>';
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
		echo '<div class="satk-panel"><div class="satk-panel-head"><h2><span class="dashicons ' . esc_attr( $icon ) . '"></span>' . esc_html( $title ) . '</h2>';
		echo '<a class="satk-link" href="' . esc_url( $url ) . '">' . esc_html__( 'View all', 'store-agent-toolkit' ) . ' &rarr;</a></div>';
	}

	/**
	 * Friendly empty state.
	 *
	 * @param string $icon Dashicon class.
	 * @param string $text Text.
	 */
	private static function empty_state( $icon, $text ) {
		echo '<div class="satk-empty"><span class="dashicons ' . esc_attr( $icon ) . '"></span><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Daily net sales bar chart for the selected period.
	 *
	 * @param array $summary Sales summary.
	 * @param array $cur     Current totals.
	 */
	private static function sales_chart( $summary, $cur ) {
		$days = SATK_Insights::daily_sales( $summary['period']['start'], $summary['period']['end'] );
		if ( ! $days ) {
			return;
		}
		$max = max( 1, max( wp_list_pluck( $days, 'net_sales' ) ) );

		echo '<div class="satk-panel satk-chart-panel"><div class="satk-panel-head"><h2><span class="dashicons dashicons-chart-area"></span>' . esc_html__( 'Sales per day', 'store-agent-toolkit' ) . '</h2>';
		echo '<span class="satk-muted">' . esc_html(
			sprintf(
				/* translators: 1: refunds, 2: customers */
				__( 'Refunds: %1$s · Customers: %2$d', 'store-agent-toolkit' ),
				wp_strip_all_tags( wc_price( $cur['refunds'] ) ),
				$cur['customers']
			)
		) . '</span></div>';
		echo '<div class="satk-chart" role="img" aria-label="' . esc_attr__( 'Bar chart of net sales per day', 'store-agent-toolkit' ) . '">';
		$label_every = count( $days ) > 14 ? (int) ceil( count( $days ) / 10 ) : 1;
		foreach ( array_values( $days ) as $i => $day ) {
			$height = $day['net_sales'] > 0 ? max( 3, round( $day['net_sales'] / $max * 100 ) ) : 0;
			$title  = sprintf(
				/* translators: 1: date, 2: amount, 3: orders */
				__( '%1$s: %2$s from %3$d orders', 'store-agent-toolkit' ),
				wp_date( 'D j M', strtotime( $day['date'] ) ),
				wp_strip_all_tags( wc_price( $day['net_sales'] ) ),
				$day['orders']
			);
			echo '<div class="satk-bar-col" title="' . esc_attr( $title ) . '"><div class="satk-bar-track"><div class="satk-bar" style="height:' . esc_attr( (string) $height ) . '%">' . ( $day['net_sales'] > 0 && count( $days ) <= 31 ? '<span class="satk-bar-value">' . esc_html( (string) round( $day['net_sales'] ) ) . '</span>' : '' ) . '</div></div>';
			echo '<span class="satk-bar-label">' . ( 0 === $i % $label_every ? esc_html( wp_date( 'j M', strtotime( $day['date'] ) ) ) : '&nbsp;' ) . '</span></div>';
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
		echo '<div class="satk-table-wrap"><table class="satk-table"><thead><tr>';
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
		echo '<div class="satk-copy-block"><div class="satk-copy-head"><strong>' . esc_html( $title ) . '</strong>';
		echo '<button type="button" class="button button-primary satk-copy" data-copy="' . esc_attr( $text ) . '">' . esc_html__( 'Copy', 'store-agent-toolkit' ) . '</button></div>';
		echo '<p class="satk-muted">' . esc_html( $help ) . '</p><pre>' . esc_html( $text ) . '</pre></div>';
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
			'<tr><th scope="row">%1$s</th><td><label class="satk-switch"><input type="checkbox" name="%2$s" value="1" %3$s /><span></span></label> <span class="description">%4$s</span></td></tr>',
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
		echo '<tr><th scope="row"><label for="satk_' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><select id="satk_' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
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
		$threshold = null === $threshold ? (int) SATK_Plugin::get_setting( 'alert_days' ) : $threshold;
		$class     = $days <= 0 ? 'is-out' : ( $days <= $threshold ? 'is-warn' : 'is-ok' );
		$label     = $days <= 0 ? __( 'Out of stock', 'store-agent-toolkit' ) : (string) $days;
		return '<span class="satk-count ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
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
			return sprintf( _n( '%d hour', '%d hours', $hours, 'store-agent-toolkit' ), $hours );
		}
		$days = (int) floor( $hours / 24 );
		/* translators: %d: days */
		return sprintf( _n( '%d day', '%d days', $days, 'store-agent-toolkit' ), $days );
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
		foreach ( SATK_Abilities::definitions() as $name => $def ) {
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
