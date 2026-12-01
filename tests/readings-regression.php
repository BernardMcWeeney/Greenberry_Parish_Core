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
define( 'PARISH_CORE_PATH', dirname( __DIR__ ) . '/' );
define( 'PARISH_CORE_URL', 'https://example.com/wp-content/plugins/parish-core/' );
define( 'PARISH_CORE_VERSION', 'test' );

require ABSPATH . 'wp-includes/plugin.php';
require ABSPATH . 'wp-includes/class-wp-error.php';
require ABSPATH . 'wp-includes/cron.php';
require ABSPATH . 'wp-includes/shortcodes.php';

function __( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_attr( $text ) { return esc_html( $text ); }
function date_i18n( $format, $timestamp ) { return wp_date( $format ?: 'F j, Y', $timestamp ); }
function wp_kses_post( $text ) { return $text; } // Rendering escaping is not under test.
function sanitize_text_field( $text ) { return is_scalar( $text ) ? trim( strip_tags( (string) $text ) ) : ''; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_timezone_string() { return $GLOBALS['test_timezone'] ?? 'Europe/Dublin'; }
function wp_timezone() { return new DateTimeZone( wp_timezone_string() ); }
function wp_date( $format, $timestamp = null ) { return ( new DateTimeImmutable( '@' . ( $timestamp ?? time() ) ) )->setTimezone( wp_timezone() )->format( $format ); }
function current_time( $format ) { return wp_date( 'mysql' === $format ? 'Y-m-d H:i:s' : $format ); }
function wp_doing_cron() { return $GLOBALS['test_doing_cron'] ?? true; }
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
require dirname( __DIR__ ) . '/includes/class-parish-rosary-data.php';
require dirname( __DIR__ ) . '/includes/class-parish-rosary-schedule.php';
require dirname( __DIR__ ) . '/includes/class-parish-rosary-shortcodes.php';
require dirname( __DIR__ ) . '/includes/class-parish-slider.php';
$readings = Parish_Readings::instance();
$rest = Parish_REST_API::instance();

function response( $data, $code = 200 ) { return array( 'response' => array( 'code' => $code ), 'body' => wp_json_encode( $data ) ); }
function reset_readings(): void {
	$GLOBALS['test_options'] = array();
	$GLOBALS['test_transients'] = array();
	$GLOBALS['test_requests'] = array();
	$GLOBALS['test_timezone'] = 'Europe/Dublin';
	$GLOBALS['test_doing_cron'] = true;
	$GLOBALS['test_scripts'] = array();
	$GLOBALS['test_inline'] = array();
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
$tests['All seven Catholic endpoints can recover old options in a background worker'] = function () use ( $readings ) {
	foreach ( $readings->get_endpoints() as $endpoint => $config ) {
		if ( ! empty( $config['liturgy'] ) || ! empty( $config['calendar'] ) || isset( $config['base_url'] ) ) { continue; }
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
$tests['Fetch All requires a Catholic API key for liturgical endpoints as well as readings'] = function () use ( $readings ) {
	Parish_Core::$settings['readings_api_key'] = '';
	$GLOBALS['test_http'] = fn() => response( array( 'celebrations' => array() ) );
	$result = $readings->fetch_all_readings();
	check( ! $result['success'] );
	check( count( $result['results'] ) === 11 );
	foreach ( array( 'liturgy_day', 'liturgy_week', 'rosary_days', 'feast_day_details' ) as $key ) {
		check( ! $result['results'][ $key ]['success'], $key );
	}
	check( count( $GLOBALS['test_requests'] ) === 0 );
};
$tests['Feast shortcode, dashboard and slider share the authenticated HTTPS Worker data'] = function () use ( $readings, $rest ) {
	$data = array( 'date' => wp_date( 'Y-m-d' ), 'celebrations' => array( array( 'title' => 'Saint Andrew the Apostle', 'colour' => 'red', 'rank' => 'feast' ) ) );
	$GLOBALS['test_http'] = fn() => response( $data );
	check( $readings->fetch_endpoint( 'feast_day_details' )['success'] );
	list( $url, $args ) = $GLOBALS['test_requests'][0];
	check( $url === 'https://catholic-readings-api.greenberry.workers.dev/api/v1/feast-days/' . wp_date( 'Y-m-d' ) . '?api_key=test-key' );
	check( $args['headers']['Authorization'] === 'Bearer test-key' && 0 === $args['redirection'] );
	check( str_contains( $readings->render_shortcode( array(), '', 'feast_day_details' ), 'Saint Andrew the Apostle' ) );
	seed_reading( 'liturgy_day', current_time( 'mysql' ), liturgy_payload() );
	update_option( 'liturgy_day_source', 'catholic-api-v1' );
	$info = ( new ReflectionMethod( $rest, 'get_liturgical_info' ) )->invoke( $rest );
	check( $info['feast_day'] === 'Saint Andrew the Apostle' && $info['color'] === 'red' );
	$slider = ( new ReflectionClass( Parish_Slider::class ) )->newInstanceWithoutConstructor();
	$slide = $slider->get_feast_day_slide_data();
	check( $slide['subtitle'] === 'Saint Andrew the Apostle' && $slide['meta']['colour_name'] === 'red' );
	check( count( $GLOBALS['test_requests'] ) === 1 );
};
$tests['Invalid and previous-date feast payloads cannot overwrite the last successful day'] = function () use ( $readings ) {
	$data = array( 'date' => wp_date( 'Y-m-d' ), 'celebrations' => array( array( 'title' => 'Correct feast', 'colour' => 'red' ) ) );
	$GLOBALS['test_http'] = fn() => response( $data );
	check( $readings->fetch_endpoint( 'feast_day_details' )['success'] );
	foreach ( array( array( 'celebrations' => array() ), array_merge( $data, array( 'date' => '2000-01-01' ) ), array( 'error' => 'Unavailable' ) ) as $bad ) {
		$GLOBALS['test_http'] = fn() => response( $bad );
		check( ! $readings->fetch_endpoint( 'feast_day_details' )['success'] );
		check( get_option( 'feast_day_details_content' ) === $data );
	}
	$GLOBALS['test_doing_cron'] = false;
	update_option( 'feast_day_details_content', array_merge( $data, array( 'date' => '2000-01-01' ) ) );
	delete_transient( 'feast_day_details_cache' );
	check( null === $readings->get_reading( 'feast_day_details' ) );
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

function liturgy_payload( $kind = 'day', $date = null ) {
	$data = array( 'date' => $date ?? wp_date( 'Y-m-d' ), 'season' => 'Advent', 'sunday-cycle' => 'B', 'weekday-cycle' => 'Season', 'loth-volume' => 'I' );
	if ( 'day' === $kind ) { $data['rosary-series'] = 'Joyful'; }
	if ( 'week' === $kind ) { $data['rosary-week'] = array( 'Sunday' => 'Joyful', 'Monday' => 'Joyful', 'Tuesday' => 'Sorrowful', 'Wednesday' => 'Glorious', 'Thursday' => 'Luminous', 'Friday' => 'Sorrowful', 'Saturday' => 'Joyful' ); }
	if ( 'rosary-days' === $kind ) { $data = array( 'date' => $data['date'], 'season' => 'Advent', 'rosary-days' => array( 'Joyful' => array( 'Sunday', 'Monday', 'Saturday' ), 'Sorrowful' => array( 'Tuesday', 'Friday' ), 'Glorious' => array( 'Wednesday' ), 'Luminous' => array( 'Thursday' ) ) ); }
	return $data;
}
$tests['Liturgical shortcodes call only the authenticated Catholic API and replace calculated caches'] = function () use ( $readings ) {
	foreach ( array( 'liturgy_day' => 'day', 'liturgy_week' => 'week', 'rosary_days' => 'rosary-days' ) as $endpoint => $kind ) {
		$old = array( 'date' => wp_date( 'Y-m-d' ), 'season' => 'Ordinary Time', 'sunday-cycle' => 'A', 'weekday-cycle' => 'II', 'loth-volume' => 'III/IV' );
		seed_reading( $endpoint, current_time( 'mysql' ), $old );
		set_transient( $endpoint . '_cache', $old, DAY_IN_SECONDS );
		$GLOBALS['test_http'] = function ( $url, $args ) use ( $kind ) {
			check( parse_url( $url, PHP_URL_HOST ) === 'catholic-readings-api.greenberry.workers.dev' );
			check( parse_url( $url, PHP_URL_PATH ) === '/api/v1/liturgy/' . $kind . '/' . wp_date( 'Y-m-d' ) );
			parse_str( parse_url( $url, PHP_URL_QUERY ), $query );
			check( $query['api_key'] === 'test-key' );
			return response( liturgy_payload( $kind ) );
		};
		$tag = $readings->get_endpoints()[ $endpoint ]['shortcode'];
		$html = $readings->render_shortcode( array(), '', $tag );
		check( str_contains( $html, 'Advent' ), $endpoint . ' did not show API season' );
		check( ! str_contains( $html, 'Ordinary Time' ) && ! str_contains( $html, 'III/IV' ) );
		check( get_option( $endpoint . '_source' ) === 'catholic-api-v1' );
		$readings->render_shortcode( array(), '', $tag );
	}
	check( count( $GLOBALS['test_requests'] ) === 3 );
	$html = $readings->render_shortcode( array(), '', 'liturgical_day' );
	foreach ( array( 'Advent', 'Cycle:</strong> B', 'Cycle:</strong> Season', 'Volume I' ) as $expected ) { check( str_contains( $html, $expected ), $expected ); }
};
$tests['API failure never falls back to legacy calculations and does not hammer upstream'] = function () use ( $readings ) {
	seed_reading( 'liturgy_day', current_time( 'mysql' ), liturgy_payload() );
	$GLOBALS['test_http'] = fn() => response( array( 'error' => 'Unauthorized' ), 401 );
	foreach ( range( 1, 3 ) as $unused ) {
		check( null === $readings->get_reading( 'liturgy_day' ) );
		check( '' === Parish_Rosary_Schedule::get_todays_mystery_set() );
	}
	check( count( $GLOBALS['test_requests'] ) === 1 );
};
$tests['Malformed and wrong-date liturgical JSON never replaces a successful API response'] = function () use ( $readings ) {
	$GLOBALS['test_http'] = fn() => response( liturgy_payload() );
	check( $readings->fetch_endpoint( 'liturgy_day' )['success'] );
	foreach ( array( array( 'content' => 'not a day response' ), liturgy_payload( 'day', '2000-01-01' ), array_merge( liturgy_payload(), array( 'loth-volume' => 'III/IV' ) ) ) as $bad ) {
		$GLOBALS['test_http'] = fn() => response( $bad );
		check( ! $readings->fetch_endpoint( 'liturgy_day' )['success'] );
		check( $readings->get_reading( 'liturgy_day', false ) === liturgy_payload() );
	}
};
$tests['Dedicated rosary shortcodes and Sunday previews use the API schedule'] = function () use ( $readings ) {
	$GLOBALS['test_http'] = function ( $url ) {
		return response( liturgy_payload( str_contains( $url, '/week/' ) ? 'week' : 'day' ) );
	};
	check( str_contains( Parish_Rosary_Shortcodes::rosary_today( array() ), 'Joyful Mysteries' ) );
	check( str_contains( Parish_Rosary_Shortcodes::rosary_today( array( 'force_day' => 'sun' ) ), 'Joyful Mysteries' ) );
	check( Parish_Rosary_Schedule::get_week_schedule()['sunday']['mystery_set'] === 'joyful' );
	check( count( $GLOBALS['test_requests'] ) === 2 );
};
$tests['Dated rosary lookups authenticate with Catholic API and keep current-day options separate'] = function () use ( $readings ) {
	$GLOBALS['test_http'] = function ( $url ) {
		check( parse_url( $url, PHP_URL_PATH ) === '/api/v1/liturgy/day/2026-12-06' );
		return response( liturgy_payload( 'day', '2026-12-06' ) );
	};
	check( Parish_Rosary_Schedule::get_mystery_set_for_date( '2026-12-06' ) === 'joyful' );
	check( Parish_Rosary_Schedule::get_mystery_set_for_date( '2026-12-06' ) === 'joyful' );
	check( null === $readings->get_liturgy_day_for_date( '2026-02-30' ) );
	check( ! get_option( 'liturgy_day_content' ) );
	check( count( $GLOBALS['test_requests'] ) === 1 );
};

$tests['Dashboard and slider use the same API season and cycles as shortcodes'] = function () use ( $rest ) {
	$GLOBALS['test_http'] = fn( $url ) => response( str_contains( $url, '/liturgy/' ) ? liturgy_payload() : array( 'celebrations' => array() ) );
	$info = ( new ReflectionMethod( $rest, 'get_liturgical_info' ) )->invoke( $rest );
	check( 'Advent' === $info['season'] );
	check( null === $info['week'], 'The API does not provide a liturgical week number' );
	$slider = ( new ReflectionClass( Parish_Slider::class ) )->newInstanceWithoutConstructor();
	$slide = $slider->get_liturgical_season_slide_data();
	check( 'Advent' === $slide['title'] && 'B' === $slide['meta']['sunday_cycle'] );
	check( 'Season' === $slide['meta']['weekday_cycle'] && 'I' === $slide['meta']['loth_volume'] );
};
$tests['Missing API data does not manufacture a dashboard season or slider'] = function () use ( $rest ) {
	$GLOBALS['test_http'] = fn() => response( array( 'error' => 'Unavailable' ), 503 );
	$info = ( new ReflectionMethod( $rest, 'get_liturgical_info' ) )->invoke( $rest );
	check( '' === $info['season'] && null === $info['week'] );
	$slider = ( new ReflectionClass( Parish_Slider::class ) )->newInstanceWithoutConstructor();
	check( null === $slider->get_liturgical_season_slide_data() );
};
$tests['Additional rosary status reflects its authenticated API dependency'] = function () use ( $readings ) {
	$status = $readings->get_endpoints_status();
	foreach ( array( 'rosary_today', 'rosary_week', 'rosary_series' ) as $key ) {
		check( $status[ $key ]['requires_key'] && ! $status[ $key ]['has_data'] );
	}
	check( ! $status['rosary_mysteries']['requires_key'] );
};

$tests['Frontend rendering never waits on a slow API and queues only one refresh'] = function () use ( $readings ) {
	$GLOBALS['test_doing_cron'] = false;
	seed_reading( 'daily_readings' );
	$GLOBALS['test_http'] = function () { usleep( 250000 ); return response( array( 'content' => 'Refreshed in background' ) ); };
	$start = microtime( true );
	for ( $i = 0; $i < 10; $i++ ) {
		$html = $readings->render_shortcode( array(), '', 'daily_readings' );
		check( str_contains( $html, 'Old March' ) );
	}
	$elapsed = ( microtime( true ) - $start ) * 1000;
	check( ! $GLOBALS['test_requests'], 'Page rendering performed a blocking HTTP call' );
	check( $elapsed < 200, 'Render should not wait for the simulated 250ms upstream delay' );
	$jobs = 0;
	foreach ( _get_cron_array() as $events ) { foreach ( $events['parish_refresh_reading'] ?? array() as $event ) { if ( $event['args'] === array( 'daily_readings' ) ) { $jobs++; } } }
	check( 1 === $jobs );
	echo sprintf( "  Background refresh benchmark: 10 renders %.1f ms; blocking API calls: 0\n", $elapsed );
	do_action( 'parish_refresh_reading', 'daily_readings' );
	check( count( $GLOBALS['test_requests'] ) === 1 );
	check( str_contains( $readings->render_shortcode( array(), '', 'daily_readings' ), 'Refreshed in background' ) );
};
$tests['Missing liturgical and feast-calendar data queue recovery without guessing or network waits'] = function () use ( $readings ) {
	$GLOBALS['test_doing_cron'] = false;
	foreach ( array( 'liturgy_day', 'liturgy_week', 'rosary_days', 'feast_day_details' ) as $endpoint ) {
		check( null === $readings->get_reading( $endpoint ) );
		check( (bool) wp_next_scheduled( 'parish_refresh_reading', array( $endpoint ) ) );
	}
	check( ! $GLOBALS['test_requests'] );
};
$tests['A background API failure preserves content and prevents repeated refresh attempts'] = function () use ( $readings ) {
	$GLOBALS['test_doing_cron'] = false;
	seed_reading( 'daily_readings' );
	$GLOBALS['test_http'] = fn() => response( array( 'error' => 'Unavailable' ), 503 );
	do_action( 'parish_refresh_reading', 'daily_readings' );
	wp_clear_scheduled_hook( 'parish_refresh_reading', array( 'daily_readings' ) );
	check( str_contains( $readings->get_reading( 'daily_readings' )['content'], 'Old March' ) );
	check( ! wp_next_scheduled( 'parish_refresh_reading', array( 'daily_readings' ) ) );
	check( count( $GLOBALS['test_requests'] ) === 1 );
};

function wp_enqueue_script( $handle, $src = '', $deps = array(), $version = false, $footer = false ) { $GLOBALS['test_scripts'][ $handle ] = compact( 'src', 'deps' ); }
function wp_enqueue_style( ...$args ) {}
function wp_localize_script( ...$args ) {}
function wp_add_inline_script( ...$args ) { $GLOBALS['test_inline'][] = $args; }
function wp_enqueue_media() {}
function rest_url( $path = '' ) { return 'https://example.com/wp-json/' . $path; }
function wp_create_nonce( $action ) { return 'test'; }
function admin_url() { return 'https://example.com/wp-admin/'; }
function home_url() { return 'https://example.com'; }
function current_user_can( ...$args ) { return true; }
require dirname( __DIR__ ) . '/includes/class-parish-assets.php';
$tests['Each admin screen loads only its module and a single bootstrap, without block-editor dependencies'] = function () {
	$assets = ( new ReflectionClass( Parish_Assets::class ) )->newInstanceWithoutConstructor();
	foreach ( array( 'toplevel_page_parish-core' => 'dashboard', 'parish_page_parish-about' => 'about', 'parish_page_parish-events' => 'events', 'parish_page_parish-slider' => 'slider', 'parish_page_parish-mass-times' => 'mass-times', 'parish_page_parish-readings' => 'readings', 'parish_page_parish-settings' => 'settings' ) as $hook => $module ) {
		$GLOBALS['test_scripts'] = array();
		$assets->enqueue_admin_assets( $hook );
		check( array_keys( $GLOBALS['test_scripts'] ) === array( 'parish-admin-utils', 'parish-admin-' . $module, 'parish-admin-app' ), $hook );
		check( $GLOBALS['test_scripts']['parish-admin-app']['deps'] === array( 'parish-admin-utils', 'parish-admin-' . $module ) );
	}
	check( ! $GLOBALS['test_inline'], 'Duplicate inline bootstrap remains' );
	$GLOBALS['test_scripts'] = array();
	$assets->enqueue_admin_assets( 'plugins.php' );
	check( ! $GLOBALS['test_scripts'] );
};

$tests['Overlapping cron jobs fetch once while explicit manual refresh still forces an update'] = function () use ( $readings ) {
	do_action( 'parish_refresh_reading', 'daily_readings' );
	do_action( 'parish_fetch_daily_readings' );
	check( count( $GLOBALS['test_requests'] ) === 1 );
	$readings->fetch_endpoint( 'daily_readings' );
	check( count( $GLOBALS['test_requests'] ) === 2 );
};

require dirname( __DIR__ ) . '/includes/class-parish-feast-days.php';
function parish_is_valid_date( $date ) { $d = DateTimeImmutable::createFromFormat( '!Y-m-d', $date ); return $d && $d->format( 'Y-m-d' ) === $date; }
function absint( $value ) { return abs( (int) $value ); }
$tests['Day and month event calendars use HTTPS with authentication and reuse their caches'] = function () {
	$data = array( 'date' => '2026-11-30', 'season' => 'advent', 'season_week' => 1, 'weekday' => 'monday', 'celebrations' => array( array( 'title' => 'Saint Andrew the Apostle', 'colour' => 'red', 'rank' => 'feast', 'rank_num' => 2.7 ) ) );
	$GLOBALS['test_http'] = function ( $url, $args ) use ( $data ) {
		check( $args['headers']['Authorization'] === 'Bearer test-key' && 0 === $args['redirection'] );
		check( str_starts_with( $url, 'https://catholic-readings-api.greenberry.workers.dev/api/v1/feast-days/' ) );
		return response( str_contains( $url, '/2026-11-30?' ) ? $data : array( $data ) );
	};
	$calendar = Parish_Feast_Days::instance();
	check( $calendar->fetch_month( 2026, 11 )['2026-11-30']['celebrations'][0]['title'] === $data['celebrations'][0]['title'] );
	check( $calendar->fetch_feast_day( '2026-11-30' )['celebrations'][0]['color'] === 'red' );
	$calendar->fetch_month( 2026, 11 );
	$calendar->fetch_feast_day( '2026-11-30' );
	check( count( $GLOBALS['test_requests'] ) === 2 );
};
$tests['Missing calendar key makes no request and network errors cannot log credentials'] = function () {
	$calendar = Parish_Feast_Days::instance();
	Parish_Core::$settings['readings_api_key'] = '';
	check( array() === $calendar->fetch_month( 2026, 11 ) );
	check( ! $GLOBALS['test_requests'] );
	Parish_Core::$settings['readings_api_key'] = 'test-key';
	$GLOBALS['test_http'] = fn( $url ) => new WP_Error( 'request', 'Failed URL: ' . $url );
	$method = new ReflectionMethod( $calendar, 'request_json' );
	$result = $method->invoke( $calendar, 'https://catholic-readings-api.greenberry.workers.dev/api/v1/feast-days/2026-11', 15 );
	check( ! $result['success'] && ! str_contains( $result['error'], 'test-key' ) );
};
$tests['Calendar outages back off instead of repeating every fallback request for each visitor'] = function () {
	$GLOBALS['test_http'] = fn() => new WP_Error( 'timeout', 'Simulated timeout' );
	$calendar = Parish_Feast_Days::instance();
	check( array() === $calendar->fetch_month( 2026, 11 ) );
	$calls = count( $GLOBALS['test_requests'] );
	check( $calls > 0 );
	check( array() === $calendar->fetch_month( 2026, 11 ) && count( $GLOBALS['test_requests'] ) === $calls );
	check( null === $calendar->fetch_feast_day( '2026-11-30' ) );
	$calls = count( $GLOBALS['test_requests'] );
	check( null === $calendar->fetch_feast_day( '2026-11-30' ) && count( $GLOBALS['test_requests'] ) === $calls );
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
