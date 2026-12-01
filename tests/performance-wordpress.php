<?php
/** Run only against a disposable site: php tests/performance-wordpress.php /path/to/wordpress */
if ( PHP_SAPI !== 'cli' ) { exit; }
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( $root . '/wp-config.php' ) || ! str_contains( file_get_contents( $root . '/wp-config.php' ), 'PARISH_REVIEW_TEST_SITE' ) ) {
	fwrite( STDERR, "Pass a disposable WordPress installation.\n" ); exit( 1 );
}
if ( ! str_contains( file_get_contents( $root . '/wp-config.php' ), 'DISABLE_WP_CRON' ) ) { define( 'DISABLE_WP_CRON', true ); }
require $root . '/wp-load.php';
if ( ! defined( 'PARISH_REVIEW_TEST_SITE' ) || ! PARISH_REVIEW_TEST_SITE || ! class_exists( 'Parish_Readings' ) ) { exit( 1 ); }
function perf_check( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }
global $wpdb;
$keys = array( 'daily_readings_content', 'daily_readings_last_fetch', 'daily_readings_last_fetch_timestamp', 'daily_readings_last_attempt_timestamp', 'daily_readings_last_attempt', 'daily_readings_last_error', 'parish_readings_autoload_migrated', 'parish_core_settings', 'cron' );
$keys = array_unique( array_merge( $keys, array_map( fn( $key ) => $key . '_content', array_keys( Parish_Readings::instance()->get_endpoints() ) ) ) );
$originals = array();
foreach ( $keys as $key ) { $originals[ $key ] = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $key ), ARRAY_A ); }
$old_cache = get_transient( 'daily_readings_cache' );
$http_calls = 0;
$mock = function ( $result, $args, $url ) use ( &$http_calls ) {
	if ( ! str_contains( $url, 'catholic-readings-api.greenberry.workers.dev' ) ) { return $result; }
	++$http_calls;
	usleep( 250000 );
	return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'content' => '<p>Refreshed by worker</p>' ) ), 'headers' => array() );
};
try {
	$settings = Parish_Core::get_settings();
	$settings['readings_api_key'] = 'performance-test-key';
	Parish_Core::update_settings( $settings );
	delete_option( 'daily_readings_content' );
	add_option( 'daily_readings_content', array( 'content' => '<p>Saved reading</p>' . str_repeat( ' ', 120000 ) ), '', true );
	delete_option( 'parish_readings_autoload_migrated' );
	$readings = Parish_Readings::instance();
	$readings->disable_content_autoload();
	perf_check( ! array_key_exists( 'daily_readings_content', wp_load_alloptions() ), 'Stored response is still autoloaded' );
	echo "PASS: Large saved reading removed from real WordPress alloptions cache.\n";
	update_option( 'daily_readings_last_fetch', '2026-01-01 00:00:00', false );
	update_option( 'daily_readings_last_fetch_timestamp', 1, false );
	delete_option( 'daily_readings_last_attempt_timestamp' );
	delete_transient( 'daily_readings_cache' );
	wp_clear_scheduled_hook( 'parish_refresh_reading', array( 'daily_readings' ) );
	add_filter( 'pre_http_request', $mock, 10, 3 );
	$start = microtime( true );
	$html = $readings->render_shortcode( array(), '', 'daily_readings' );
	$elapsed = ( microtime( true ) - $start ) * 1000;
	perf_check( str_contains( $html, 'Saved reading' ) && 0 === $http_calls, 'Page rendering blocked on the API' );
	perf_check( (bool) wp_next_scheduled( 'parish_refresh_reading', array( 'daily_readings' ) ), 'Recovery was not queued' );
	echo sprintf( "PASS: Real WordPress shortcode %.2f ms; external calls: %d.\n", $elapsed, $http_calls );
	do_action( 'parish_refresh_reading', 'daily_readings' );
	perf_check( 1 === $http_calls, 'Worker did not make the refresh call' );
	perf_check( str_contains( $readings->render_shortcode( array(), '', 'daily_readings' ), 'Refreshed by worker' ), 'New content did not replace the cached HTML' );
	echo "PASS: Background worker refreshed content and invalidated rendered output.\n";
	Parish_Assets::instance()->enqueue_admin_assets( 'parish_page_parish-settings' );
	$scripts = wp_scripts();
	perf_check( wp_script_is( 'parish-admin-settings', 'enqueued' ) && wp_script_is( 'parish-admin-app', 'enqueued' ), 'Settings module or bootstrap missing' );
	foreach ( array( 'dashboard', 'about', 'events', 'slider', 'mass-times', 'readings' ) as $module ) {
		perf_check( ! wp_script_is( 'parish-admin-' . $module, 'enqueued' ), 'An unrelated screen module was loaded' );
	}
	perf_check( ! wp_script_is( 'parish-post-meta-bindings', 'enqueued' ), 'Block-editor script loaded on the settings page' );
	perf_check( $scripts->all_deps( array( 'parish-admin-app' ) ), 'A router script dependency is missing' );
	echo "PASS: Real WordPress script registry resolves settings screen without unrelated modules.\n";

} finally {
	remove_filter( 'pre_http_request', $mock, 10 );
	delete_transient( 'daily_readings_cache' );
	if ( false !== $old_cache ) { set_transient( 'daily_readings_cache', $old_cache, DAY_IN_SECONDS ); }
	foreach ( $originals as $key => $row ) {
		delete_option( $key );
		if ( $row ) { add_option( $key, maybe_unserialize( $row['option_value'] ), '', $row['autoload'] ); }
	}
}
