<?php
/** Exercise certificate action authorization and CSRF checks on a disposable site. */
if ( PHP_SAPI !== 'cli' ) { exit; }
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( $root . '/wp-config.php' ) || ! str_contains( file_get_contents( $root . '/wp-config.php' ), 'PARISH_REVIEW_TEST_SITE' ) ) { exit( 1 ); }
require $root . '/wp-load.php';
if ( ! defined( 'PARISH_REVIEW_TEST_SITE' ) || ! PARISH_REVIEW_TEST_SITE ) { exit( 1 ); }
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-certificate-document.php';
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-certificate-delivery.php';
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-forms-admin.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
class Certificate_Action_Denied extends RuntimeException {}
function action_check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } echo "PASS: $message\n"; }
function expect_denial( $callback, $message ) {
	$denied = false; ob_start();
	try { $callback(); } catch ( Certificate_Action_Denied $error ) { $denied = true; } finally { ob_end_clean(); }
	action_check( $denied, $message );
}
$handler = static fn() => static function ( $message = '', $title = '', $args = array() ) { throw new Certificate_Action_Denied( 'Action denied' ); };
$users = array();
$old_request = $_REQUEST; $old_post = $_POST; $old_get = $_GET; $old_method = $_SERVER['REQUEST_METHOD'] ?? null;
add_filter( 'wp_die_handler', $handler );
try {
	foreach ( array( 'contributor', 'author', 'subscriber' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'cert_security_' . $role . '_' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password( 24 ), 'role' => $role ) );
		if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
		$users[ $role ] = $id;
	}
	$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = array(); $_GET = array(); $_REQUEST = array( '_wpnonce' => 'invalid' );
	foreach ( array( 0, $users['author'], $users['subscriber'] ) as $id ) {
		wp_set_current_user( $id );
		foreach ( array( 'create_starter', 'issue_certificate', 'save_settings', 'email_certificate', 'serve_pdf' ) as $method ) {
			expect_denial( static fn() => Parish_Forms_Admin::$method(), "Unauthorized user $id cannot call $method" );
		}
		action_check( is_wp_error( Parish_Certificate_Delivery::send( 1 ) ), "Unauthorized user $id cannot invoke delivery service" );
	}
	wp_set_current_user( $users['contributor'] );
	foreach ( array( 'create_starter', 'issue_certificate', 'save_settings', 'email_certificate', 'serve_pdf' ) as $method ) {
		expect_denial( static fn() => Parish_Forms_Admin::$method(), "Staff request with an invalid nonce is rejected by $method" );
	}
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_REQUEST = array( '_wpnonce' => wp_create_nonce( 'parish_office_settings' ) );
	expect_denial( static fn() => Parish_Forms_Admin::save_settings(), 'GET cannot save settings even with a valid nonce' );
	echo "Certificate authorization and CSRF checks passed. No certificate actions executed.\n";
} finally {
	remove_filter( 'wp_die_handler', $handler );
	wp_set_current_user( 0 ); foreach ( $users as $id ) { wp_delete_user( $id ); }
	$_REQUEST = $old_request; $_POST = $old_post; $_GET = $old_get;
	if ( null === $old_method ) { unset( $_SERVER['REQUEST_METHOD'] ); } else { $_SERVER['REQUEST_METHOD'] = $old_method; }
}
