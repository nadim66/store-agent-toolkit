<?php
/**
 * Tiny dependency-free unit tests for the date and math logic.
 * Run: php tests/run.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );

class WP_Error {
	private $msg;
	public function __construct( $code = '', $msg = '' ) { $this->msg = $msg; }
	public function get_error_message() { return $this->msg; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s ) { return $s; }
function wp_timezone() { return new DateTimeZone( 'Asia/Dhaka' ); }
function apply_filters( $h, $v ) { return $v; }

require dirname( __DIR__ ) . '/includes/class-stockvane-insights.php';

$failures = 0;
$count    = 0;
function check( $label, $cond ) {
	global $failures, $count;
	$count++;
	if ( $cond ) {
		echo "  ok   $label\n";
	} else {
		$failures++;
		echo "  FAIL $label\n";
	}
}

echo "resolve_period\n";
foreach ( STOCKVANE_Insights::periods() as $period ) {
	if ( 'custom' === $period ) {
		continue;
	}
	$r = STOCKVANE_Insights::resolve_period( array( 'period' => $period ) );
	check( "$period returns a range", is_array( $r ) && $r['start'] <= $r['end'] );
	check( "$period previous ends before start", $r['previous_end'] < $r['start'] );
	$len  = strtotime( $r['end'] ) - strtotime( $r['start'] );
	$plen = strtotime( $r['previous_end'] ) - strtotime( $r['previous_start'] );
	check( "$period previous has same length", $len === $plen );
}

$r = STOCKVANE_Insights::resolve_period( array( 'period' => 'custom', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31' ) );
check( 'custom start', '2026-01-01 00:00:00' === $r['start'] );
check( 'custom end is inclusive', '2026-01-31 23:59:59' === $r['end'] );
check( 'custom previous is the 31 days before', '2025-12-01 00:00:00' === $r['previous_start'] && '2025-12-31 23:59:59' === $r['previous_end'] );

check( 'custom without dates is an error', is_wp_error( STOCKVANE_Insights::resolve_period( array( 'period' => 'custom' ) ) ) );
check( 'custom end before start is an error', is_wp_error( STOCKVANE_Insights::resolve_period( array( 'period' => 'custom', 'start_date' => '2026-02-01', 'end_date' => '2026-01-01' ) ) ) );
check( 'bad date format is an error', is_wp_error( STOCKVANE_Insights::resolve_period( array( 'period' => 'custom', 'start_date' => '01/02/2026', 'end_date' => '2026-01-01' ) ) ) );
$r = STOCKVANE_Insights::resolve_period( array( 'period' => 'nonsense' ) );
check( 'unknown period falls back to last_7_days', 'last_7_days' === $r['period'] );

echo "paid_statuses\n";
$s = STOCKVANE_Insights::paid_statuses();
check( 'statuses get the wc- prefix', in_array( 'wc-processing', $s, true ) && in_array( 'wc-completed', $s, true ) );

echo "\n$count checks, $failures failed\n";
exit( $failures ? 1 : 0 );
