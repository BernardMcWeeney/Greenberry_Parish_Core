<?php
/**
 * Integration checks against a disposable WordPress installation with Parish Core active.
 * Run: php tests/security-regression.php /path/to/disposable/wordpress
 * Its wp-config.php MUST define PARISH_REVIEW_TEST_SITE as true. Never run against a real site.
 * The suite creates and deletes its own fixture users/posts, and restores settings afterward.
 */
if ( PHP_SAPI !== 'cli' ) { exit; }
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( $root . '/wp-config.php' ) || ! str_contains( file_get_contents( $root . '/wp-config.php' ), 'PARISH_REVIEW_TEST_SITE' ) ) {
	fwrite( STDERR, "A disposable WordPress test installation is required.\n" ); exit( 1 );
}
require $root . '/wp-load.php';
if ( ! defined( 'PARISH_REVIEW_TEST_SITE' ) || ! PARISH_REVIEW_TEST_SITE || ! class_exists( 'Parish_Core' ) ) {
	fwrite( STDERR, "Activate Parish Core in a disposable test installation.\n" ); exit( 1 );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

$fixture_posts = array();
$fixture_users = array();
$old_timezone = get_option( 'timezone_string' );
$old_settings = get_option( 'parish_core_settings' );
$old_slider = get_option( 'parish_slider_settings', null );
update_option( 'timezone_string', 'Europe/Dublin' );
Parish_Core::update_settings( array( 'enable_mass_times' => true, 'enable_reflections' => true, 'enable_news' => true ) );
foreach ( array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) as $role ) {
	$id = wp_insert_user( array( 'user_login' => 'parish_review_' . $role . '_' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => $role ) );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	$fixture_users[ $role ] = $id;
}
function review_check( $condition, string $message = 'Assertion failed' ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
function review_request( string $method, string $path, $data = null ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/parish/v1' . $path );
	if ( $data !== null ) { $request->set_header( 'Content-Type', 'application/json' ); $request->set_body( wp_json_encode( $data ) ); }
	return rest_do_request( $request );
}
function review_post( array $args = array() ): int {
	$id = wp_insert_post( array_merge( array( 'post_type' => 'parish_mass_time', 'post_status' => 'publish', 'post_title' => 'Review fixture', 'post_author' => $GLOBALS['fixture_users']['administrator'] ), $args ), true );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	$GLOBALS['fixture_posts'][] = $id;
	return $id;
}
function review_mass( string $start, array $recurrence = array() ): int {
	return review_post( array( 'meta_input' => array(
		'parish_mass_time_start_datetime' => $start,
		'parish_mass_time_is_recurring' => ! empty( $recurrence ),
		'parish_mass_time_recurrence' => $recurrence,
		'parish_mass_time_is_active' => true,
	) ) );
}
function review_occurrences( int $id, string $from, string $to ): array {
	return Parish_Schedule_Generator::instance()->get_occurrences_for_post( get_post( $id ), ( new DateTimeImmutable( $from . ' 00:00:00', wp_timezone() ) )->getTimestamp(), ( new DateTimeImmutable( $to . ' 23:59:59', wp_timezone() ) )->getTimestamp() );
}

$tests = array();
$tests['Saving feature switches preserves the existing readings key and rejects malformed settings'] = function () {
	$settings = Parish_Core::get_settings();
	try {
		Parish_Core::update_settings( array( 'readings_api_key' => 'demo-test-secret-key' ) );
		$payload = review_request( 'GET', '/settings' )->get_data();
		review_check( 'demo-test-secret-key' !== $payload['readings_api_key'] );
		$payload['enable_newsletters'] = true;
		$payload['enable_newsletter_designer'] = true;
		review_check( 200 === review_request( 'POST', '/settings', $payload )->get_status() );
		review_check( Parish_Newsletter_Designer::is_enabled() );
		review_check( 'demo-test-secret-key' === Parish_Core::get_setting( 'readings_api_key' ) );
		review_check( 400 === review_request( 'POST', '/settings', array( 'admin_color_links' => array( 'invalid' ) ) )->get_status() );
		review_check( 200 === review_request( 'POST', '/settings', array( 'enable_newsletters' => 'false' ) )->get_status() );
		review_check( ! Parish_Newsletter_Designer::is_enabled() );
	} finally {
		Parish_Core::update_settings( $settings );
	}
};

$tests['Parish admin pages never serialize the readings API key to browser JavaScript'] = function () {
	$settings = Parish_Core::get_settings();
	try {
		require_once PARISH_CORE_PATH . 'includes/class-parish-assets.php';
		Parish_Core::update_settings( array( 'readings_api_key' => 'security-test-private-api-value' ) );
		foreach ( array( 'administrator', 'editor', 'author', 'contributor' ) as $role ) {
			wp_set_current_user( $GLOBALS['fixture_users'][ $role ] );
			Parish_Assets::instance()->enqueue_admin_assets( 'toplevel_page_parish-core' );
			$data = wp_scripts()->get_data( 'parish-admin-utils', 'data' );
			review_check( is_string( $data ) && ! str_contains( $data, 'security-test-private-api-value' ), $role . ' received raw API key in browser script' );
		}
		review_check( 'security-test-private-api-value' === Parish_Core::get_setting( 'readings_api_key' ), 'Server-side key was altered' );
	} finally {
		Parish_Core::update_settings( $settings );
	}
};
$tests['Contributors cannot publish Mass Times'] = function () {
	wp_set_current_user( $GLOBALS['fixture_users']['contributor'] );
	$r = review_request( 'POST', '/mass-times', array( 'start_datetime' => '2027-06-01T09:00' ) );
	if ( isset( $r->get_data()['mass_time']['id'] ) ) { $GLOBALS['fixture_posts'][] = $r->get_data()['mass_time']['id']; }
	review_check( $r->get_status() === 403 );
};
$tests['Authors cannot update, cancel, restore, or delete another user’s Mass Times'] = function () {
	$id = review_mass( '2027-06-01T09:00', array( 'type' => 'daily' ) );
	wp_set_current_user( $GLOBALS['fixture_users']['author'] );
	foreach ( array( array( 'PUT', "/mass-times/$id" ), array( 'POST', "/mass-times/$id/cancel/2027-06-02" ), array( 'POST', "/mass-times/$id/cancel-series" ), array( 'POST', "/mass-times/$id/restore/2027-06-02" ), array( 'DELETE', "/mass-times/$id" ) ) as $route ) {
		$r = review_request( $route[0], $route[1], (object) array( 'notes' => 'Changed' ) );
		review_check( 403 === $r->get_status(), $route[1] . ' returned ' . $r->get_status() );
	}
};
$tests['Contributors cannot change parish-wide settings or sync published feast events'] = function () {
	wp_set_current_user( $GLOBALS['fixture_users']['contributor'] );
	foreach ( array( '/about', '/events', '/slider/settings', '/schedule/templates', '/schedule/overrides', '/feast-days/sync' ) as $path ) {
		review_check( 403 === review_request( 'POST', $path, (object) array() )->get_status(), $path );
	}
};
$tests['An author can update their own Mass Time without losing its title details'] = function () {
	$id = review_post( array( 'post_author' => $GLOBALS['fixture_users']['author'], 'meta_input' => array( 'parish_mass_time_start_datetime' => '2027-06-01T09:00', 'parish_mass_time_liturgical_type' => 'confession' ) ) );
	wp_set_current_user( $GLOBALS['fixture_users']['author'] );
	$r = review_request( 'PUT', "/mass-times/$id", array( 'notes' => 'Updated notes' ) );
	review_check( 200 === $r->get_status() && $r->get_data()['success'] );
	review_check( str_contains( get_the_title( $id ), 'Confession' ) && str_contains( get_the_title( $id ), '9:00' ), get_the_title( $id ) );
};
$tests['Editors can publish valid Mass Times'] = function () {
	wp_set_current_user( $GLOBALS['fixture_users']['editor'] );
	$r = review_request( 'POST', '/mass-times', array( 'start_datetime' => '2027-06-01T09:00' ) );
	$id = $r->get_data()['mass_time']['id'] ?? 0;
	if ( $id ) { $GLOBALS['fixture_posts'][] = $id; }
	review_check( $id > 0 && $r->get_data()['success'] );
};
$tests['Missing or impossible Mass dates are rejected without publishing'] = function () {
	foreach ( array( (object) array(), array( 'start_datetime' => '2027-02-30T09:00' ), array( 'start_datetime' => 'tomorrow' ) ) as $body ) {
		$r = review_request( 'POST', '/mass-times', $body );
		if ( isset( $r->get_data()['mass_time']['id'] ) ) { $GLOBALS['fixture_posts'][] = $r->get_data()['mass_time']['id']; }
		review_check( 400 === $r->get_status() );
	}
};
$tests['Non-object JSON payloads return validation errors instead of PHP failures'] = function () {
	foreach ( array( 'invalid', array( 'invalid' ), true ) as $body ) {
		review_check( 400 === review_request( 'POST', '/mass-times', $body )->get_status() );
	}
};
$tests['Invalid and reversed public schedule dates return 400'] = function () {
	foreach ( array( array( '2027-02-30', '2027-03-01' ), array( '2027-06-02', '2027-06-01' ) ) as $dates ) {
		$r = new WP_REST_Request( 'GET', '/parish/v1/schedule' );
		$r->set_query_params( array( 'start' => $dates[0], 'end' => $dates[1] ) );
		review_check( 400 === rest_do_request( $r )->get_status() );
	}
};
$tests['Every iframe is checked, including uppercase and unquoted src attributes'] = function () {
	$trusted = '<iframe src="https://www.youtube.com/embed/test"></iframe>';
	review_check( str_contains( parish_sanitize_embed_html( $trusted ), 'youtube.com' ) );
	foreach ( array( $trusted . '<iframe src="https://example.invalid/frame"></iframe>', '<iframe SRC="https://example.invalid/frame"></iframe>', '<iframe src=https://example.invalid/frame></iframe>', '<iframe src="/private"></iframe>', '<iframe src="https://www.youtube.com.example.invalid/frame"></iframe>' ) as $html ) {
		review_check( '' === parish_sanitize_embed_html( $html ), 'Untrusted iframe survived' );
	}
};
$tests['Recurrence sanitisation tolerates malformed fields and excludes impossible dates'] = function () {
	$r = parish_sanitize_recurrence( array( 'ordinal_day' => array( 'invalid' ), 'days' => array( array(), 'monday' ), 'end_date' => '2027-02-30' ) );
	review_check( 'Friday' === $r['ordinal_day'] && array( 'Monday' ) === $r['days'] && '' === $r['end_date'] );
	review_check( array( '2028-02-29' ) === parish_sanitize_exception_dates( array( '2027-02-29', '2028-02-29' ) ) );
};
$tests['Local Mass times retain 09:00 during Irish summer time'] = function () {
	$id = review_mass( '2027-06-01T09:00' );
	$events = review_occurrences( $id, '2027-06-01', '2027-06-01' );
	review_check( 1 === count( $events ) && '09:00' === $events[0]['time'], wp_json_encode( $events ) );
};
$tests['Recurring Masses start on their start date and include their final date'] = function () {
	$id = review_mass( '2027-06-03T09:00', array( 'type' => 'daily', 'end_date' => '2027-06-05' ) );
	$events = review_occurrences( $id, '2027-06-01', '2027-06-07' );
	review_check( array( '2027-06-03', '2027-06-04', '2027-06-05' ) === array_column( $events, 'date' ), wp_json_encode( array_column( $events, 'date' ) ) );
};
$tests['Daily recurrence crosses the autumn clock change without duplicate dates'] = function () {
	$id = review_mass( '2027-10-29T09:00', array( 'type' => 'daily' ) );
	$events = review_occurrences( $id, '2027-10-29', '2027-11-02' );
	review_check( array( '2027-10-29', '2027-10-30', '2027-10-31', '2027-11-01', '2027-11-02' ) === array_column( $events, 'date' ), wp_json_encode( array_column( $events, 'date' ) ) );
	review_check( array( '09:00' ) === array_values( array_unique( array_column( $events, 'time' ) ) ) );
};
$tests['Biweekly recurrence keeps its week parity across the spring clock change'] = function () {
	$id = review_mass( '2027-03-15T09:00', array( 'type' => 'biweekly', 'days' => array( 'Monday' ) ) );
	$events = review_occurrences( $id, '2027-03-15', '2027-04-12' );
	review_check( array( '2027-03-15', '2027-03-29', '2027-04-12' ) === array_column( $events, 'date' ), wp_json_encode( array_column( $events, 'date' ) ) );
};
$tests['Yearly February 29 never rolls into March in non-leap years'] = function () {
	$id = review_mass( '2024-02-29T09:00', array( 'type' => 'yearly', 'month' => 2, 'day_of_month' => 29 ) );
	review_check( array() === review_occurrences( $id, '2027-02-01', '2027-03-05' ) );
};
$tests['Protected reflections and news are excluded from public snippets'] = function () {
	review_post( array( 'post_type' => 'parish_reflection', 'post_password' => 'protected', 'post_content' => 'PRIVATE_REFLECTION_CONTENT' ) );
	review_post( array( 'post_type' => 'post', 'post_password' => 'protected', 'post_content' => 'PRIVATE_NEWS_CONTENT' ) );
	delete_transient( 'parish_sc_reflection' );
	delete_transient( 'parish_sc_reflection_v2' );
	wp_set_current_user( 0 );
	review_check( ! str_contains( do_shortcode( '[parish_reflection]' ), 'PRIVATE_REFLECTION_CONTENT' ) );
	review_check( ! str_contains( wp_json_encode( Parish_Slider::instance()->get_news_slide_data() ), 'PRIVATE_NEWS_CONTENT' ) );
};
$tests['Public slider preview does not disclose disabled slides'] = function () {
	update_option( 'parish_slider_settings', array( 'slides' => array( array( 'type' => 'manual', 'enabled' => false, 'title' => 'UNPUBLISHED_SLIDE' ) ) ) );
	wp_set_current_user( 0 );
	review_check( ! str_contains( wp_json_encode( review_request( 'GET', '/slider/preview' )->get_data() ), 'UNPUBLISHED_SLIDE' ) );
};
$tests['Password-protected Mass Times are excluded from public schedules'] = function () {
	$id = review_mass( '2027-06-01T09:00', array( 'type' => 'daily' ) );
	wp_update_post( array( 'ID' => $id, 'post_password' => 'protected' ) );
	update_post_meta( $id, 'parish_mass_time_notes', 'PRIVATE_MASS_NOTES' );
	wp_set_current_user( 0 );
	$generator = Parish_Schedule_Generator::instance();
	$generator->clear_cache();
	review_check( ! str_contains( wp_json_encode( $generator->generate( '2027-06-01', '2027-06-02' ) ), 'PRIVATE_MASS_NOTES' ) );
	review_check( ! str_contains( wp_json_encode( $generator->get_weekly_schedule() ), 'PRIVATE_MASS_NOTES' ) );
	update_post_meta( $id, 'parish_mass_time_recurrence', array( 'type' => 'yearly', 'month' => 6, 'day_of_month' => 1 ) );
	review_check( ! str_contains( wp_json_encode( $generator->get_special_events() ), 'PRIVATE_MASS_NOTES' ) );
};
$tests['Block bindings cannot read unregistered or private post metadata'] = function () {
	$id = review_post( array( 'post_type' => 'parish_church' ) );
	update_post_meta( $id, 'parish_unregistered_secret', 'PRIVATE_META' );
	$block = (object) array( 'context' => array( 'postId' => $id ) );
	wp_set_current_user( 0 );
	review_check( null === Parish_Block_Bindings::instance()->get_binding_value( array( 'key' => 'parish_unregistered_secret' ), $block, 'content' ) );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'private' ) );
	update_post_meta( $id, 'parish_address', 'PRIVATE_ADDRESS' );
	review_check( null === Parish_Block_Bindings::instance()->get_binding_value( array( 'key' => 'parish_address' ), $block, 'content' ) );
};
$tests['Public feast queries reject impossible dates and out-of-range months'] = function () {
	wp_set_current_user( 0 );
	$r = new WP_REST_Request( 'GET', '/parish/v1/feast-days' );
	$r->set_query_params( array( 'year' => 2027, 'month' => 99 ) );
	$response = rest_do_request( $r );
	review_check( 400 === $response->get_status(), 'Month: ' . wp_json_encode( $response->get_data() ) );
	$response = review_request( 'GET', '/feast-days/2027-02-30' );
	review_check( 400 === $response->get_status(), 'Date: ' . wp_json_encode( $response->get_data() ) );
};

$tests['Malformed Mass fields return 400 and nested recurrence values are sanitised'] = function () {
	$r = review_request( 'POST', '/mass-times', array( 'start_datetime' => '2027-06-01T09:00', 'livestream_embed' => array( 'invalid' ) ) );
	review_check( 400 === $r->get_status() );
	$r = review_request( 'POST', '/mass-times', array( 'start_datetime' => '2027-06-01T09:00', 'is_recurring' => true, 'recurrence' => array( 'type' => 'weekly', 'days' => array( array( 'invalid' ), 'Monday' ) ) ) );
	$id = $r->get_data()['mass_time']['id'] ?? 0;
	if ( $id ) { $GLOBALS['fixture_posts'][] = $id; }
	review_check( $id > 0 && array( 'Monday' ) === get_post_meta( $id, 'parish_mass_time_recurrence', true )['days'] );
};
$tests['Retired schedule write endpoints respond explicitly instead of calling missing methods'] = function () {
	foreach ( array( '/schedule/templates', '/schedule/overrides' ) as $path ) {
		review_check( 410 === review_request( 'POST', $path, (object) array() )->get_status() );
	}
};
$tests['All registered Parish REST callbacks and permission callbacks are callable'] = function () {
	foreach ( rest_get_server()->get_routes() as $route => $handlers ) {
		if ( ! str_starts_with( $route, '/parish/v1/' ) ) { continue; }
		foreach ( $handlers as $handler ) {
			review_check( is_callable( $handler['callback'] ), $route );
			review_check( is_callable( $handler['permission_callback'] ), $route . ' permission' );
		}
	}
};
$tests['Admin application assets and their WordPress dependencies are registered'] = function () {
	Parish_Assets::instance()->enqueue_admin_assets( 'toplevel_page_parish-core' );
	review_check( wp_script_is( 'parish-admin-app', 'enqueued' ) );
	$scripts = wp_scripts();
	foreach ( $scripts->registered as $handle => $script ) {
		if ( ! str_starts_with( $handle, 'parish-' ) ) { continue; }
		foreach ( $script->deps as $dependency ) {
			review_check( isset( $scripts->registered[ $dependency ] ), $handle . ': missing ' . $dependency );
		}
	}
};
$tests['Uninstall removes reading diagnostics and cron jobs while retaining parish posts'] = function () {
	$id = review_post( array( 'post_type' => 'parish_church' ) );
	$cron = get_option( 'cron' );
	update_option( 'daily_readings_last_error', 'Review fixture error' );
	update_option( 'liturgy_day_content', array( 'date' => '2027-06-01' ) );
	wp_schedule_event( time() + 60, 'daily', 'parish_fetch_daily_readings_0' );
	try {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { define( 'WP_UNINSTALL_PLUGIN', 'parish-core/parish-core.php' ); }
		require dirname( __DIR__ ) . '/uninstall.php';
		review_check( false === get_option( 'daily_readings_last_error' ) );
		review_check( false === get_option( 'liturgy_day_content' ) );
		review_check( false === wp_next_scheduled( 'parish_fetch_daily_readings_0' ) );
		review_check( get_post( $id ) instanceof WP_Post );
	} finally {
		update_option( 'cron', $cron );
	}
};

$failures = 0;
try {
	foreach ( $tests as $name => $test ) {
		wp_set_current_user( $fixture_users['administrator'] );
		Parish_Schedule_Generator::instance()->clear_cache();
		try { $test(); echo "PASS: $name\n"; }
		catch ( Throwable $error ) { ++$failures; echo "FAIL: $name: {$error->getMessage()}\n"; }
	}
} finally {
	wp_set_current_user( $fixture_users['administrator'] );
	foreach ( $fixture_posts as $id ) { wp_delete_post( $id, true ); }
	wp_set_current_user( 0 );
	foreach ( $fixture_users as $id ) { wp_delete_user( $id ); }
	update_option( 'timezone_string', $old_timezone );
	update_option( 'parish_core_settings', $old_settings );
	if ( null === $old_slider ) { delete_option( 'parish_slider_settings' ); } else { update_option( 'parish_slider_settings', $old_slider ); }
	delete_transient( 'parish_sc_reflection' );
	delete_transient( 'parish_sc_reflection_v2' );
}
echo sprintf( "\n%d/%d integration checks passed.\n", count( $tests ) - $failures, count( $tests ) );
exit( $failures ? 1 : 0 );
