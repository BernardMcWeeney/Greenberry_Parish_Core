<?php
/** Disposable-site tests. All outgoing certificate mail is intercepted. */
if ( PHP_SAPI !== 'cli' ) { exit; }
$root = rtrim( $argv[1] ?? '', '/' );
if ( ! is_file( $root . '/wp-config.php' ) || ! str_contains( file_get_contents( $root . '/wp-config.php' ), 'PARISH_REVIEW_TEST_SITE' ) ) { exit( 1 ); }
require $root . '/wp-load.php';
if ( ! defined( 'PARISH_REVIEW_TEST_SITE' ) || ! PARISH_REVIEW_TEST_SITE ) { exit( 1 ); }
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-certificate-document.php';
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-certificate-delivery.php';
require_once PARISH_CORE_PATH . 'includes/forms/class-parish-forms-admin.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
function delivery_check( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } echo "PASS: $message\n"; }
$old_settings = get_option( Parish_Forms_And_Certs::DELIVERY, null );
$old_logo = get_theme_mod( 'custom_logo' );
$user = wp_insert_user( array( 'user_login' => 'cert_delivery_' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => 'contributor' ) );
$posts = array(); $attachment = 0; $paths = array(); $mail_count = 0; $mail_ok = true;
$mock = function ( $result, $args ) use ( &$paths, &$mail_count, &$mail_ok ) {
	++$mail_count;
	delivery_check( 'office@example.test' === $args['to'], 'Attachment addressed only to configured office' );
	$file = $args['attachments'][0] ?? '';
	delivery_check( is_file( $file ) && str_starts_with( file_get_contents( $file ), '%PDF-' ), 'Email contains a real PDF attachment' );
	delivery_check( '.pdf' === substr( $file, -4 ) && 0 === ( fileperms( $file ) & 0077 ), 'Temporary attachment has a PDF extension and private permissions' );
	delivery_check( 0 === ( fileperms( dirname( $file ) ) & 0077 ), 'Attachment directory is private to its owner' );
	$paths[] = $file;
	return $mail_ok;
};
add_filter( 'pre_wp_mail', $mock, 10, 2 );
try {
	wp_set_current_user( $user );
	delete_option( Parish_Forms_And_Certs::DELIVERY );
	delivery_check( Parish_Certificate_Delivery::settings()['email_enabled'] && ! Parish_Certificate_Delivery::settings()['delete_after_email'], 'Email defaults on and automatic deletion defaults off' );
	$upload = wp_upload_bits( 'certificate-test-logo.png', null, file_get_contents( ABSPATH . 'wp-admin/images/w-logo-blue.png' ) );
	$attachment = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'Certificate test logo', 'post_status' => 'inherit' ), $upload['file'] );
	set_theme_mod( 'custom_logo', $attachment );
	foreach ( array( 'baptism', 'marriage', 'marriage-notice' ) as $key ) {
		$id = Parish_Forms_Admin::insert_starter( $key ); $posts[] = $id;
		$fields = Parish_Forms_And_Certs::fields( $id );
		$values = array(); foreach ( $fields as $field ) { $values[ $field['key'] ] = 'date' === $field['type'] ? '2000-02-29' : 'Example parish record'; }
		$document = Parish_Certificate_Document::build( get_post( $id ), $fields, $values );
		delivery_check( ! is_wp_error( $document ) && str_starts_with( $document['logo'], 'data:image/png;base64,' ), "$key snapshots the site logo" );
		$pdf = Parish_Certificate_Document::pdf( $document );
		delivery_check( is_string( $pdf ) && str_starts_with( $pdf, '%PDF-' ), "$key renders with the embedded logo" );
		if ( ! empty( $argv[2] ) ) { if ( ! is_dir( $argv[2] ) ) { mkdir( $argv[2], 0700, true ); } file_put_contents( $argv[2] . '/' . $key . '-logo.pdf', $pdf ); }
	}
	update_option( Parish_Forms_And_Certs::DELIVERY, array( 'email_enabled' => true, 'office_email' => 'office@example.test', 'delete_after_email' => false ), false );
	$result = Parish_Certificate_Delivery::issue( 'Retained test certificate', $document, true ); $posts[] = $result['id'];
	delivery_check( $result['sent'] && ! $result['deleted'] && null !== Parish_Forms_And_Certs::entry( $result['id'] ), 'Successful email preserves the record when deletion is off' );
	$before = $mail_count; Parish_Certificate_Delivery::send( $result['id'] );
	delivery_check( $before === $mail_count, 'Duplicate delivery request does not send twice' );
	update_option( Parish_Forms_And_Certs::DELIVERY, array( 'email_enabled' => true, 'office_email' => 'office@example.test', 'delete_after_email' => true ), false );
	$before_ids = get_posts( array( 'post_type' => Parish_Forms_And_Certs::ENTRY, 'post_status' => 'private', 'fields' => 'ids', 'posts_per_page' => -1 ) );
	$result = Parish_Certificate_Delivery::issue( 'Deleted test certificate', $document, true );
	delivery_check( $result['sent'] && $result['deleted'] && 0 === $result['id'], 'Successful email permanently deletes the new record when selected' );
	$after_ids = get_posts( array( 'post_type' => Parish_Forms_And_Certs::ENTRY, 'post_status' => 'private', 'fields' => 'ids', 'posts_per_page' => -1 ) );
	delivery_check( $before_ids === $after_ids, 'No new issued record or fields remain after email-and-delete' );
	$mail_ok = false;
	$result = Parish_Certificate_Delivery::issue( 'Failed mail certificate', $document, true ); $posts[] = $result['id'];
	delivery_check( ! $result['sent'] && ! $result['deleted'] && null !== Parish_Forms_And_Certs::entry( $result['id'] ), 'Mail failure never deletes the certificate' );
	$lock = 'parish_certificate_mail_' . $result['id']; add_option( $lock, time() + 60, '', false );
	$before = $mail_count;
	delivery_check( is_wp_error( Parish_Certificate_Delivery::send( $result['id'] ) ) && $mail_count === $before, 'Concurrent retry is blocked without sending another attachment' );
	delete_option( $lock );
	$mail_ok = true; $failed_id = $result['id'];
	$result = Parish_Certificate_Delivery::send( $failed_id );
	delivery_check( $result['deleted'] && null === get_post( $failed_id ) && ! get_post_meta( $failed_id ), 'Retry sends successfully and removes the record and metadata' );
	update_option( Parish_Forms_And_Certs::DELIVERY, array( 'email_enabled' => false, 'office_email' => '', 'delete_after_email' => false ), false );
	$before = $mail_count;
	$result = Parish_Certificate_Delivery::issue( 'No email certificate', $document, false ); $posts[] = $result['id'];
	delivery_check( ! $result['sent'] && $before === $mail_count && null !== Parish_Forms_And_Certs::entry( $result['id'] ), 'Email can be switched off while retaining printable certificate' );

	update_option( Parish_Forms_And_Certs::DELIVERY, array( 'email_enabled' => true, 'office_email' => 'office@example.test', 'delete_after_email' => true ), false );
	delivery_check( is_wp_error( Parish_Certificate_Delivery::issue( 'Invalid email-off request', $document, false ) ), 'Delete mode cannot silently skip required emailing' );
	$blocked_id = 0;
	$block_delete = function ( $delete, $post ) use ( &$blocked_id ) { if ( Parish_Forms_And_Certs::ENTRY === $post->post_type ) { $blocked_id = $post->ID; return false; } return $delete; };
	add_filter( 'pre_delete_post', $block_delete, 10, 2 );
	try { $result = Parish_Certificate_Delivery::issue( 'Deletion failure', $document, true ); } finally { remove_filter( 'pre_delete_post', $block_delete, 10 ); }
	$posts[] = $blocked_id;
	delivery_check( is_wp_error( $result ) && get_post( $blocked_id ), 'Deletion failure keeps a recoverable record after sending' );
	$before = $mail_count;
	$result = Parish_Certificate_Delivery::send( $blocked_id );
	delivery_check( $result['deleted'] && $before === $mail_count, 'Deletion retry finishes without sending the email twice' );
	foreach ( $paths as $file ) { delivery_check( ! file_exists( $file ) && ! is_dir( dirname( $file ) ), 'Temporary PDF and its private directory removed after delivery attempt' ); }
	echo "Delivery and logo checks passed. No emails sent.\n";
} finally {
	remove_filter( 'pre_wp_mail', $mock, 10 );
	foreach ( $paths as $file ) { if ( is_file( $file ) ) { unlink( $file ); } }
	foreach ( $posts as $id ) { if ( is_int( $id ) && $id ) { wp_delete_post( $id, true ); } }
	if ( $attachment ) { wp_delete_attachment( $attachment, true ); }
	$old_logo ? set_theme_mod( 'custom_logo', $old_logo ) : remove_theme_mod( 'custom_logo' );
	null === $old_settings ? delete_option( Parish_Forms_And_Certs::DELIVERY ) : update_option( Parish_Forms_And_Certs::DELIVERY, $old_settings, false );
	wp_set_current_user( 0 ); wp_delete_user( $user );
}
