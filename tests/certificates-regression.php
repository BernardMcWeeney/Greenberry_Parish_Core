<?php
/**
 * Certificate integration checks. Run only against a disposable WordPress site:
 * php tests/certificates-regression.php /path/to/wordpress [/tmp/pdf-review]
 * Its wp-config.php must define PARISH_REVIEW_TEST_SITE as true.
 */
if ( PHP_SAPI !== 'cli' ) { exit; }
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( $root . '/wp-config.php' ) || ! str_contains( file_get_contents( $root . '/wp-config.php' ), 'PARISH_REVIEW_TEST_SITE' ) ) {
	fwrite( STDERR, "A disposable WordPress test site is required.\n" ); exit( 1 );
}
require $root . '/wp-load.php';
if ( ! defined( 'PARISH_REVIEW_TEST_SITE' ) || ! PARISH_REVIEW_TEST_SITE || ! class_exists( 'Parish_Forms_And_Certs' ) || ! post_type_exists( Parish_Forms_And_Certs::CERT ) ) {
	fwrite( STDERR, "Enable Certificates in the disposable site first.\n" ); exit( 1 );
}
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-certificate-document.php';
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-forms-admin.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
$posts = $users = array();
$original = array();
foreach ( array( 'parish_certificates_priest', Parish_Forms_And_Certs::DESIGN ) as $key ) { $original[ $key ] = get_option( $key, null ); }
function certificate_check( bool $ok, string $message ): void {
	if ( ! $ok ) { throw new RuntimeException( $message ); }
	echo "PASS $message\n";
}
function certificate_request( string $method, string $path, array $body = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, $path );
	if ( $body ) { $request->set_header( 'Content-Type', 'application/json' ); $request->set_body( wp_json_encode( $body ) ); }
	return rest_do_request( $request );
}
try {
	foreach ( array( 'administrator', 'editor', 'contributor', 'author', 'subscriber' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'cert_test_' . $role . '_' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => $role ) );
		if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
		$users[ $role ] = $id;
	}
	update_option( 'parish_certificates_priest', 0, false );
	wp_set_current_user( $users['administrator'] );
	certificate_check( Parish_Forms_And_Certs::can_manage(), 'Administrators can perform initial setup' );
	foreach ( array( 'baptism', 'marriage', 'marriage-notice' ) as $key ) {
		$id = Parish_Forms_Admin::insert_starter( $key );
		certificate_check( is_int( $id ) && $id > 0, "$key starter is installed" );
		$posts[] = $id;
		$template = get_post( $id );
		$fields = Parish_Forms_And_Certs::fields( $id );
		$values = array_fill_keys( array_column( $fields, 'key' ), '' );
		foreach ( $fields as $field ) { $values[ $field['key'] ] = 'date' === $field['type'] ? '2000-02-29' : ( 'textarea' === $field['type'] ? "12 Church Street\nSlane, Co. Meath" : "Seán O’Connor & Máire Ní Bhriain" ); }
		$document = Parish_Certificate_Document::build( $template, $fields, $values );
		certificate_check( ! is_wp_error( $document ) && ! str_contains( $document['body'], '{{' ), "$key resolves every template token" );
		certificate_check( 'portrait' === $document['paper'], "$key uses portrait A4" );
		$pdf = Parish_Certificate_Document::pdf( $document );
		certificate_check( is_string( $pdf ) && str_starts_with( $pdf, '%PDF-' ), "$key produces a real PDF" );
		if ( ! empty( $argv[2] ) ) {
			if ( ! is_dir( $argv[2] ) ) { mkdir( $argv[2], 0700, true ); }
			file_put_contents( $argv[2] . '/' . $key . '.pdf', $pdf );
			file_put_contents( $argv[2] . '/' . $key . '-preview.pdf', Parish_Certificate_Document::pdf( Parish_Certificate_Document::build( $template, $fields, array(), true ) ) );
		}
		$blank = array_fill_keys( array_column( $fields, 'key' ), '' );
		certificate_check( is_wp_error( Parish_Forms_And_Certs::validate_values( $fields, $blank ) ), "$key rejects missing required values" );
		foreach ( $fields as $field ) { if ( ! $field['required'] ) { $values[ $field['key'] ] = ''; } }
		certificate_check( ! is_wp_error( Parish_Forms_And_Certs::validate_values( $fields, $values ) ), "$key allows blank optional values" );
	}
	$type = get_post_type_object( Parish_Forms_And_Certs::CERT );
	certificate_check( ! $type->public && ! $type->publicly_queryable && $type->exclude_from_search && ! $type->can_export, 'Certificates are excluded from public views, search and export' );
	certificate_check( ! post_type_exists( 'parish_office_form' ) && ! shortcode_exists( 'parish_form' ), 'Public form post type and shortcode have been removed' );
	certificate_check( 404 === certificate_request( 'POST', '/parish/v1/public-forms/1' )->get_status(), 'Public submission endpoint has been removed' );
	$id = $posts[0];
	$path = '/parish/v1/office-certificates/' . $id;
	$fields = Parish_Forms_And_Certs::fields( $id );
	$values = array();
	foreach ( $fields as $field ) { $values[ $field['key'] ] = 'date' === $field['type'] ? '2000-02-29' : 'Fixture'; }
	$bad = $values; $bad['birth_date'] = '2025-02-29';
	certificate_check( is_wp_error( Parish_Forms_And_Certs::validate_values( $fields, $bad ) ), 'Impossible dates are rejected' );
	$bad = $values; $bad['full_name'] = array( 'malformed' );
	certificate_check( is_wp_error( Parish_Forms_And_Certs::validate_values( $fields, $bad ) ), 'Array values are rejected' );
	$bad = $values; $bad['full_name'] = str_repeat( 'x', 241 );
	certificate_check( is_wp_error( Parish_Forms_And_Certs::validate_values( $fields, $bad ) ), 'Oversized values are rejected' );
	$values['full_name'] = 'Seán O\'Connor <img src="https://example.test/a" onerror="alert(1)">';
	$document = Parish_Certificate_Document::build( get_post( $id ), $fields, $values );
	certificate_check( ! str_contains( $document['body'], '<img' ) && str_contains( $document['body'], '&lt;img' ), 'Certificate values cannot introduce HTML' );
	$entry_id = Parish_Forms_And_Certs::store_entry( "Snapshot O'Connor", $document ); $posts[] = $entry_id;
	certificate_check( 'private' === get_post_status( $entry_id ) && $document === Parish_Forms_And_Certs::entry( $entry_id ), 'Saved certificate retains Unicode, quotes and its private snapshot' );
	wp_update_post( array( 'ID' => $id, 'post_content' => '<!-- wp:paragraph --><p>Changed {{missing_field}}</p><!-- /wp:paragraph -->' ) );
	update_option( Parish_Forms_And_Certs::DESIGN, array( 'header' => 'Changed parish' ), false );
	certificate_check( $document === Parish_Forms_And_Certs::entry( $entry_id ), 'Template and stationery edits do not change issued certificates' );
	certificate_check( is_wp_error( Parish_Certificate_Document::build( get_post( $id ), $fields, $values ) ), 'Unknown merge fields block issuing' );
	update_option( 'parish_certificates_priest', $users['subscriber'], false );
	foreach ( array( 0, $users['author'], $users['subscriber'] ) as $user_id ) {
		wp_set_current_user( $user_id );
		certificate_check( ! Parish_Forms_And_Certs::can_manage() && ! current_user_can( $type->cap->edit_post, $id ) && ! current_user_can( $type->cap->read_post, $id ), "User $user_id cannot access certificate capabilities" );
		foreach ( array( 'GET', 'POST', 'DELETE' ) as $method ) {
			certificate_check( in_array( certificate_request( $method, $path, 'POST' === $method ? array( 'title' => 'Forbidden change' ) : array() )->get_status(), array( 401, 403 ), true ), "$method template request denied to user $user_id" );
		}
		certificate_check( in_array( certificate_request( 'GET', $path . '/revisions' )->get_status(), array( 401, 403 ), true ), "Template revisions denied to user $user_id" );
	}
	foreach ( array( 'administrator', 'editor', 'contributor' ) as $role ) {
		wp_set_current_user( $users[ $role ] );
		certificate_check( Parish_Forms_And_Certs::can_manage(), "$role can access certificates despite retired priest selection" );
		certificate_check( 200 === certificate_request( 'GET', $path )->get_status(), "$role can load Gutenberg template" );
		certificate_check( 200 === certificate_request( 'POST', $path, array( 'title' => 'Staff saved template', 'meta' => array( Parish_Forms_And_Certs::PAPER => 'landscape', Parish_Forms_And_Certs::FIELDS => $fields ) ) )->get_status(), "$role can save template and fields" );
	}
	certificate_check( 'landscape' === Parish_Forms_And_Certs::paper( $id ), 'Template orientation saves correctly' );
	echo "Certificate integration checks passed.\n";
} finally {
	wp_set_current_user( $users['administrator'] ?? 0 );
	foreach ( $posts as $id ) { if ( is_int( $id ) ) { wp_delete_post( $id, true ); } }
	foreach ( $users as $id ) { wp_delete_user( $id ); }
	foreach ( $original as $key => $value ) { null === $value ? delete_option( $key ) : update_option( $key, $value, false ); }
}
