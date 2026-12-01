<?php
/** Run only against a disposable WordPress site. */
if ( PHP_SAPI !== 'cli' ) { exit; }
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( $root . '/wp-config.php' ) || ! str_contains( file_get_contents( $root . '/wp-config.php' ), 'PARISH_REVIEW_TEST_SITE' ) ) { exit( 1 ); }
require $root . '/wp-load.php';
if ( ! defined( 'PARISH_REVIEW_TEST_SITE' ) || ! PARISH_REVIEW_TEST_SITE || ! class_exists( 'Parish_Forms_And_Certs' ) ) { exit( 1 ); }
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-forms-admin.php';
require_once PARISH_CORE_PATH . 'includes/class-parish-admin-ui.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
function menu_check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } echo "PASS: $message\n"; }
$users = array();
$original = get_option( 'parish_certificates_priest', null );
$old_user = get_current_user_id();
try {
	foreach ( array( 'administrator', 'editor', 'contributor' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'cert_menu_' . $role . '_' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => $role ) );
		if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
		$users[ $role ] = $id;
	}
	foreach ( array( 'administrator', 'editor', 'contributor' ) as $role ) {
		update_option( 'parish_certificates_priest', 'administrator' === $role ? 0 : $users[ $role ], false );
		wp_set_current_user( $users[ $role ] );
		foreach ( array( 'menu', 'submenu', 'admin_page_hooks', '_registered_pages', '_parent_pages', '_wp_real_parent_file', '_wp_submenu_nopriv' ) as $key ) { $GLOBALS[ $key ] = array(); }
		Parish_Admin_UI::instance()->register_admin_menu();
		Parish_Forms_Admin::add_menu();
		Parish_Admin_UI::instance()->reorder_submenu();
		Parish_Admin_UI::instance()->promote_parish_menus_for_non_admin();
		$certificate_slugs = array( 'parish-forms-certs', 'parish-certificate-access', 'edit.php?post_type=' . Parish_Forms_And_Certs::CERT, 'edit.php?post_type=' . Parish_Forms_And_Certs::ENTRY, 'post-new.php?post_type=' . Parish_Forms_And_Certs::CERT );
		$items = array_values( array_filter( $GLOBALS['submenu']['parish-core'] ?? array(), fn( $item ) => in_array( $item[2], $certificate_slugs, true ) ) );
		menu_check( 1 === count( $items ) && 'parish-forms-certs' === $items[0][2] && 'Certificates' === $items[0][0], "$role sees one Certificates item under Parish" );
		menu_check( ! array_filter( $GLOBALS['menu'], fn( $item ) => in_array( $item[2], $certificate_slugs, true ) ), "$role has no extra top-level certificate pages" );
		menu_check( current_user_can( Parish_Forms_And_Certs::CAPABILITY ), "$role retains authorized certificate access" );
		$GLOBALS['pagenow'] = 'edit.php';
		$GLOBALS['typenow'] = Parish_Forms_And_Certs::CERT;
		$GLOBALS['parent_file'] = '';
		unset( $GLOBALS['plugin_page'] );
		$GLOBALS['_wp_menu_nopriv']['edit.php'] = true;
		menu_check( user_can_access_admin_page(), "$role can open hidden native template pages" );

		unset( $GLOBALS['plugin_page'], $GLOBALS['parent_file'], $GLOBALS['_wp_menu_nopriv']['edit.php'] );

		ob_start();
		( new ReflectionMethod( Parish_Forms_Admin::class, 'navigation' ) )->invoke( null );
		$html = ob_get_clean();
		foreach ( array( 'Create certificate', 'Templates', 'Issued certificates', 'Settings' ) as $label ) { menu_check( str_contains( $html, $label ), "$role can navigate to $label inside Certificates" ); }
		menu_check( ! str_contains( $html, 'Certificate Access' ), "$role gets only permitted access-settings links" );
	}

	echo "Certificate menu checks passed.\n";
} finally {
	wp_set_current_user( $old_user );
	foreach ( $users as $id ) { wp_delete_user( $id ); }
	null === $original ? delete_option( 'parish_certificates_priest' ) : update_option( 'parish_certificates_priest', $original, false );
}
