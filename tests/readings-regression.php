<?php
/**
 * Readings regression checks using WordPress's real cron, hooks, and shortcodes.
 * Options, transients, HTTP, and REST transport are isolated in memory: no site or API key is needed.
 *
 * Run:
 *   wp core download --path=/tmp/parish-test-wordpress --skip-content
 *   php tests/readings-regression.php /tmp/parish-test-wordpress
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

$wordpress = $argv[1] ?? '';
if ( ! is_file( $wordpress . '/wp-includes/cron.php' ) ) {
	fwrite( STDERR, "Pass the path to a WordPress core download. See this file's header.\n" );
	exit( 1 );
}

define( 'ABSPATH', rtrim( $wordpress, '/' ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'WP_DEBUG', false );

require ABSPATH . 'wp-includes/plugin.php';
require ABSPATH . 'wp-includes/class-wp-error.php';
require ABSPATH . 'wp-includes/cron.php';
require ABSPATH . 'wp-includes/shortcodes.php';

function __( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function wp_kses_post( $text ) { return $text; } // Rendering escaping is not under test.
function sanitize_text_field( $text ) { return is_scalar( $text ) ? trim( strip_tags( (string) $text ) ) : ''; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_timezone_string() { return $GLOBALS['test_timezone'] ?? 'Europe/Dublin'; }
function wp_timezone() { return new DateTimeZone( wp_timezone_string() ); }
function wp_date( $format, $timestamp = null ) { return ( new DateTimeImmutable( '@' . ( $timestamp ?? time() ) ) )->setTimezone( wp_timezone() )->format( $format ); }
function current_time( $format ) { return wp_date( 'mysql' === $format ? 'Y-m-d H:i:s' : $format ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $key, $default = false ) { return $GLOBALS['test_options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['test_options'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['test_options'][ $key ] ); return true; }
function add_option( $key, $value, $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['test_options'] ) ) { return false; }
	return update_option( $key, $value );
}
function get_transient( $key ) {
	$entry = $GLOBALS['test_transients'][ $key ] ?? null;
	return $entry && $entry[1] > time() ? $entry[0] : false;
}
function set_transient( $key, $value, $expiry ) { $GLOBALS['test_transients'][ $key ] = array( $value, time() + $expiry ); return true; }
function delete_transient( $key ) { unset( $GLOBALS['test_transients'][ $key ] ); return true; }
function add_query_arg( $key, $value, $url ) { return $url . '?' . http_build_query( array( $key => $value ) ); }
function wp_remote_get( $url, $args ) {
	$GLOBALS['test_requests'][] = array( $url, $args );
	return ( $GLOBALS['test_http'] )( $url, $args );
}
function wp_remote_retrieve_response_code( $response ) { return $response['response']['code']; }
function wp_remote_retrieve_body( $response ) { return $response['body']; }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, $args ); }

class Parish_Core {
	public static array $settings = array();
	public static function get_setting( $key, $default = null ) { return self::$settings[ $key ] ?? $default; }
	public static function get_settings() { return self::$settings; }
	public static function update_settings( $settings ) { self::$settings = $settings; }
}
class WP_REST_Response {
	public function __construct( public $data, public $status = 200 ) {}
}
class WP_REST_Request {
	public function __construct( private array $params ) {}
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
	public function get_params() { return $this->params; }
	public function get_json_params() { return $this->params; }
}
function rest_ensure_response( $data ) { return new WP_REST_Response( $data ); }

require getenv( 'PARISH_READINGS_SOURCE' ) ?: dirname( __DIR__ ) . '/includes/class-parish-readings.php';
require dirname( __DIR__ ) . '/includes/class-parish-rest-api.php';
$readings = Parish_Readings::instance();
$rest = Parish_REST_API::instance();

function response( $data, $code = 200 ) { return array( 'response' => array( 'code' => $code ), 'body' => wp_json_encode( $data ) ); }
function reset_readings(): void {
	$GLOBALS['test_options'] = array();
	$GLOBALS['test_transients'] = array();
	$GLOBALS['test_requests'] = array();
	$GLOBALS['test_timezone'] = 'Europe/Dublin';
	$GLOBALS['test_http'] = fn() => response( array( 'content' => '<p>Current reading</p>' ) );
	Parish_Core::$settings = array( 'readings_api_key' => 'test-key', 'readings_schedules' => '{}' );
}
function check( $condition, $message = 'Assertion failed' ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
function seed_reading( $endpoint, $when = '2026-03-05 18:00:03', $data = null ): void {
	update_option( $endpoint . '_content', $data ?? array( 'content' => '<p>Old March reading</p>' ) );
	update_option( $endpoint . '_last_fetch', $when );
}

$tests = array();
$tests['All seven Catholic endpoints recover old options without WP-Cron'] = function () use ( $readings ) {
	foreach ( $readings->get_endpoints() as $endpoint => $config ) {
		if ( ! empty( $config['local'] ) || isset( $config['base_url'] ) ) { continue; }
		seed_reading( $endpoint );
		$html = $readings->render_shortcode( array(), '', $config['shortcode'] );
		check( str_contains( $html, 'Current reading' ), $endpoint . ' served old content' );
		check( substr( $readings->get_last_fetch( $endpoint ), 0, 10 ) === wp_date( 'Y-m-d' ) );
	}
	check( count( $GLOBALS['test_requests'] ) === 7 );
};
$tests['Fresh data is reused and an unknown endpoint makes no request'] = function () use ( $readings ) {
	seed_reading( 'daily_readings', current_time( 'mysql' ) );
	check( $readings->get_reading( 'daily_readings' )['content'] === '<p>Old March reading</p>' );
	check( null === $readings->get_reading( 'not_an_endpoint' ) );
	check( ! $GLOBALS['test_requests'] );
};
$tests['An expired four-hour schedule refreshes even while its data transient exists'] = function () use ( $readings ) {
	Parish_Core::$settings['readings_schedules'] = '{"daily_readings":{"schedule":"every_4_hours"}}';
	seed_reading( 'daily_readings', wp_date( 'Y-m-d H:i:s', time() - 5 * HOUR_IN_SECONDS ) );
	set_transient( 'daily_readings_cache', array( 'content' => 'Cached old content' ), DAY_IN_SECONDS );
	check( str_contains( $readings->get_reading( 'daily_readings' )['content'], 'Current reading' ) );
};
$tests['The site-local date rollover expires a recent daily reading'] = function () use ( $readings ) {
	// Select a valid fixed-offset timezone in which local time is shortly after midnight.
	foreach ( range( -12, 14 ) as $offset ) {
		$GLOBALS['test_timezone'] = sprintf( '%+03d:00', $offset );
		if ( '00' === wp_date( 'H' ) ) { break; }
	}
	seed_reading( 'daily_readings', wp_date( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS ) );
	check( str_contains( $readings->get_reading( 'daily_readings' )['content'], 'Current reading' ) );
};
$tests['Manual fetch immediately replaces every cached shortcode variant'] = function () use ( $readings ) {
	seed_reading( 'daily_readings', current_time( 'mysql' ) );
	foreach ( array( array(), array( 'format' => 'compact' ) ) as $atts ) {
		check( str_contains( $readings->render_shortcode( $atts, '', 'daily_readings' ), 'Old March' ) );
	}
	check( $readings->fetch_endpoint( 'daily_readings' )['success'] );
	foreach ( array( array(), array( 'format' => 'compact' ) ) as $atts ) {
		check( str_contains( $readings->render_shortcode( $atts, '', 'daily_readings' ), 'Current reading' ) );
	}
	$GLOBALS['test_http'] = fn() => response( array( 'content' => 'Another reading in the same second' ) );
	$readings->fetch_endpoint( 'daily_readings' );
	check( str_contains( $readings->render_shortcode( array(), '', 'daily_readings' ), 'Another reading' ) );
};
$tests['Failure preserves successful content/date, records diagnostics, and throttles retries'] = function () use ( $readings ) {
	seed_reading( 'daily_readings' );
	$GLOBALS['test_http'] = fn() => response( array( 'error' => 'Service unavailable' ), 503 );
	foreach ( range( 1, 3 ) as $unused ) {
		check( str_contains( $readings->render_shortcode( array(), '', 'daily_readings' ), 'Old March' ) );
	}
	check( count( $GLOBALS['test_requests'] ) === 1 );
	check( $readings->get_last_fetch( 'daily_readings' ) === '2026-03-05 18:00:03' );
	$status = $readings->get_endpoints_status()['daily_readings'];
	check( $status['is_stale'] && $status['last_attempt'] && str_contains( $status['last_error'], '503' ) );
	check( count( $GLOBALS['test_requests'] ) === 1, 'Status reads must not trigger fetches' );
	update_option( 'daily_readings_last_attempt_timestamp', time() - 301 );
	$GLOBALS['test_http'] = fn() => response( array( 'content' => 'Recovered after retry' ) );
	check( str_contains( $readings->render_shortcode( array(), '', 'daily_readings' ), 'Recovered after retry' ) );
	check( ! get_option( 'daily_readings_last_error' ) );
};
$tests['A missing reading also retries at most once in five minutes'] = function () use ( $readings ) {
	$GLOBALS['test_http'] = fn() => new WP_Error( 'timeout', 'Request timed out' );
	$readings->render_shortcode( array(), '', 'daily_readings' );
	$readings->render_shortcode( array(), '', 'daily_readings' );
	check( count( $GLOBALS['test_requests'] ) === 1 );
};
$tests['Manual fetch bypasses the automatic failure cooldown'] = function () use ( $readings ) {
	$GLOBALS['test_http'] = fn() => response( array( 'error' => 'Unauthorized' ), 401 );
	check( ! $readings->fetch_endpoint( 'daily_readings' )['success'] );
	$GLOBALS['test_http'] = fn() => response( array( 'content' => 'New content' ) );
	check( $readings->fetch_endpoint( 'daily_readings' )['success'] );
	check( count( $GLOBALS['test_requests'] ) === 2 );
};
$tests['Bad JSON, empty/error payloads and scalar responses never replace good data'] = function () use ( $readings ) {
	seed_reading( 'daily_readings' );
	foreach ( array( 'null', '"text"', '[]', '{}', '{', '{"content":""}', '{"content":[]}', '{"error":"No content"}', '{"success":false}' ) as $body ) {
		$GLOBALS['test_http'] = fn() => array( 'response' => array( 'code' => 200 ), 'body' => $body );
		check( ! $readings->fetch_endpoint( 'daily_readings' )['success'], 'Accepted: ' . $body );
		check( $readings->get_last_fetch( 'daily_readings' ) === '2026-03-05 18:00:03' );
		check( str_contains( $readings->get_reading( 'daily_readings', false )['content'], 'Old March' ) );
	}
};
$tests['Mass readings use the documented URL and render structured sections'] = function () use ( $readings ) {
	$GLOBALS['test_http'] = function ( $url ) {
		check( parse_url( $url, PHP_URL_PATH ) === '/api/v1/mass_reading_details' );
		return response( array( 'first_reading' => '1 Corinthians 12', 'psalm' => 'Psalm 32', 'gospel' => 'Luke 7' ) );
	};
	check( $readings->fetch_endpoint( 'mass_reading_details' )['success'] );
	$html = $readings->render_shortcode( array(), '', 'mass_reading_details' );
	check( str_contains( $html, '1 Corinthians 12' ) && str_contains( $html, 'Luke 7' ) );
};
$tests['Text payloads and wrapped Mass sections retain rendering compatibility'] = function () use ( $readings ) {
	foreach ( array( array( 'content' => '', 'text' => 'Text reading' ), array( 'text' => 'Text reading' ) ) as $data ) {
		$GLOBALS['test_http'] = fn() => response( $data );
		check( $readings->fetch_endpoint( 'daily_readings' )['success'] );
		check( str_contains( $readings->render_shortcode( array(), '', 'daily_readings' ), 'Text reading' ) );
		check( $readings->fetch_endpoint( 'mass_reading_details' )['success'] );
		check( str_contains( $readings->render_shortcode( array(), '', 'mass_reading_details' ), 'Text reading' ) );
	}
	$GLOBALS['test_http'] = fn() => response( array( 'content' => array( 'gospel' => 'Wrapped gospel' ), 'text' => 'Fallback text' ) );
	check( $readings->fetch_endpoint( 'mass_reading_details' )['success'] );
	check( str_contains( $readings->render_shortcode( array(), '', 'mass_reading_details' ), 'Wrapped gospel' ) );
};
$tests['Fetch All reports partial failures and still processes free/local endpoints without a key'] = function () use ( $readings ) {
	Parish_Core::$settings['readings_api_key'] = '';
	$GLOBALS['test_http'] = fn() => response( array( 'celebrations' => array() ) );
	$result = $readings->fetch_all_readings();
	check( ! $result['success'] );
	check( count( $result['results'] ) === 11 );
	foreach ( array( 'feast_day_details', 'liturgy_day', 'liturgy_week', 'rosary_days' ) as $key ) {
		check( $result['results'][ $key ]['success'], $key );
	}
	check( count( $GLOBALS['test_requests'] ) === 1 );
};
$tests['The free calendar never receives the Catholic API credential'] = function () use ( $readings ) {
	$readings->fetch_endpoint( 'feast_day_details' );
	list( $url, $args ) = $GLOBALS['test_requests'][0];
	check( ! str_contains( $url, 'test-key' ) && ! isset( $args['headers']['Authorization'] ) );
};
$tests['API keys are trimmed for authentication and redacted from failures'] = function () use ( $readings ) {
	Parish_Core::$settings['readings_api_key'] = ' test-key ';
	$GLOBALS['test_http'] = function ( $url, $args ) {
		check( $args['headers']['Authorization'] === 'Bearer test-key' );
		return new WP_Error( 'request', 'Failed request: ' . $url );
	};
	$result = $readings->fetch_endpoint( 'daily_readings' );
	check( ! str_contains( $result['message'], 'test-key' ) );
	check( ! str_contains( get_option( 'daily_readings_last_error' ), 'test-key' ) );
};
$tests['An active fetch lock prevents duplicate requests; an abandoned lock recovers'] = function () use ( $readings ) {
	update_option( 'parish_readings_daily_readings_lock', time() + 60 );
	check( ! $readings->fetch_endpoint( 'daily_readings' )['success'] );
	check( ! $GLOBALS['test_requests'] );
	update_option( 'parish_readings_daily_readings_lock', time() - 1 );
	check( $readings->fetch_endpoint( 'daily_readings' )['success'] );
	check( ! get_option( 'parish_readings_daily_readings_lock' ) );
};
$tests['Missing endpoint jobs recover while healthy and overdue jobs retain their run times'] = function () use ( $readings ) {
	$readings->schedule_cron();
	$other = wp_next_scheduled( 'parish_fetch_sunday_homily' );
	wp_clear_scheduled_hook( 'parish_fetch_daily_readings' );
	$readings->schedule_cron();
	check( (bool) wp_next_scheduled( 'parish_fetch_daily_readings' ) );
	check( $other === wp_next_scheduled( 'parish_fetch_sunday_homily' ) );
	wp_clear_scheduled_hook( 'parish_fetch_daily_readings' );
	wp_schedule_event( time() - 100, 'daily', 'parish_fetch_daily_readings' );
	$overdue = wp_next_scheduled( 'parish_fetch_daily_readings' );
	$readings->schedule_cron();
	check( wp_next_scheduled( 'parish_fetch_daily_readings' ) === $overdue );
};
$tests['Twice Daily has two daily events, reports correctly, and cleans up when changed'] = function () use ( $readings ) {
	Parish_Core::$settings['readings_schedules'] = '{"daily_readings":{"schedule":"daily_twice"}}';
	$readings->schedule_cron();
	foreach ( array( 0, 1 ) as $slot ) {
		check( wp_get_scheduled_event( 'parish_fetch_daily_readings_' . $slot )->schedule === 'daily' );
	}
	check( ! wp_next_scheduled( 'parish_fetch_daily_readings' ) );
	check( $readings->get_cron_status()['endpoints']['daily_readings']['scheduled'] );
	$slot0 = wp_next_scheduled( 'parish_fetch_daily_readings_0' );
	wp_clear_scheduled_hook( 'parish_fetch_daily_readings_1' );
	$readings->schedule_cron();
	check( wp_next_scheduled( 'parish_fetch_daily_readings_0' ) === $slot0 );
	check( (bool) wp_next_scheduled( 'parish_fetch_daily_readings_1' ) );
	$readings->schedule_endpoint( 'daily_readings', array( 'schedule' => 'daily_once' ) );
	check( ! wp_next_scheduled( 'parish_fetch_daily_readings_0' ) && ! wp_next_scheduled( 'parish_fetch_daily_readings_1' ) );
	check( (bool) wp_next_scheduled( 'parish_fetch_daily_readings' ) );
};
$tests['Four/six-hour schedules start at the next interval instead of waiting until tomorrow'] = function () use ( $readings ) {
	foreach ( array( 4, 6 ) as $hours ) {
		$readings->schedule_endpoint( 'daily_readings', array( 'schedule' => 'every_' . $hours . '_hours' ) );
		$event = wp_get_scheduled_event( 'parish_fetch_daily_readings' );
		check( $event->timestamp > time() && $event->timestamp <= time() + $hours * HOUR_IN_SECONDS );
		check( $event->interval === $hours * HOUR_IN_SECONDS );
	}
};
$tests['Cron callbacks remain registered once after repeated repairs and schedule changes'] = function () use ( $readings ) {
	$readings->schedule_cron();
	$readings->force_reschedule_cron();
	$readings->schedule_endpoint( 'daily_readings', array( 'schedule' => 'daily_twice' ) );
	do_action( 'parish_fetch_daily_readings_1' );
	check( count( $GLOBALS['test_requests'] ) === 1 );
};
$tests['The single-endpoint REST route exposes real fetch failure'] = function () use ( $rest ) {
	$GLOBALS['test_http'] = fn() => response( array( 'error' => 'Unauthorized' ), 401 );
	$result = $rest->fetch_single_reading( new WP_REST_Request( array( 'endpoint' => 'daily_readings' ) ) );
	check( ! $result->data['success'] && str_contains( $result->data['message'], '401' ) );
};
$tests['Invalid schedule input cannot overwrite settings or delete jobs'] = function () use ( $rest, $readings ) {
	$readings->schedule_cron();
	$next_run = wp_next_scheduled( 'parish_fetch_daily_readings' );
	foreach ( array( array( 'schedule' => 'bogus' ), array( 'time' => '25:00' ), array( 'times' => array( '05:00' ) ) ) as $params ) {
		$result = $rest->update_endpoint_schedule( new WP_REST_Request( array_merge( array( 'endpoint' => 'daily_readings' ), $params ) ) );
		check( $result->status === 400 && ! $result->data['success'] );
		check( Parish_Core::$settings['readings_schedules'] === '{}' );
		check( wp_next_scheduled( 'parish_fetch_daily_readings' ) === $next_run );
	}
};
$tests['Reschedule REST route reports when WordPress refuses to schedule a job'] = function () use ( $rest ) {
	$block = fn() => false;
	add_filter( 'pre_schedule_event', $block );
	try {
		check( ! $rest->reschedule_readings_cron()->data['success'] );
	} finally {
		remove_filter( 'pre_schedule_event', $block );
	}
};

$failed = 0;
foreach ( $tests as $name => $test ) {
	reset_readings();
	try {
		$test();
		echo "PASS: {$name}\n";
	} catch ( Throwable $error ) {
		++$failed;
		echo "FAIL: {$name}: {$error->getMessage()}\n";
	}
}
echo sprintf( "\n%d/%d checks passed.\n", count( $tests ) - $failed, count( $tests ) );
exit( $failed ? 1 : 0 );
