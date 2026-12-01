<?php
/** Email delivery and optional deletion of newly issued certificate records. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class Parish_Certificate_Delivery {
	public static function settings(): array {
		$stored = (array) get_option( Parish_Forms_And_Certs::DELIVERY, array() );
		return array(
			'email_enabled' => (bool) ( $stored['email_enabled'] ?? true ),
			'office_email' => sanitize_email( $stored['office_email'] ?? Parish_Core::get_setting( 'parish_email', '' ) ),
			'delete_after_email' => (bool) ( $stored['delete_after_email'] ?? false ),
		);
	}

	public static function issue( string $title, array $document, bool $email ): array|WP_Error {
		if ( ! Parish_Forms_And_Certs::can_manage() ) { return new WP_Error( 'forbidden', __( 'Certificate access is not permitted.', 'parish-core' ) ); }
		$settings = self::settings();
		if ( $settings['delete_after_email'] && ! $email ) { return new WP_Error( 'email_required', __( 'Email must remain enabled while delete-after-email is selected.', 'parish-core' ) ); }
		$id = Parish_Forms_And_Certs::store_entry( $title, $document );
		if ( is_wp_error( $id ) || ! $id ) { return is_wp_error( $id ) ? $id : new WP_Error( 'save_failed', __( 'The certificate could not be saved.', 'parish-core' ) ); }
		return $email ? self::send( $id ) : array( 'id' => $id, 'sent' => false, 'deleted' => false );
	}

	/** Keep attachments outside web-served directories, in a private per-send folder. */
	private static function private_directory(): string {
		$root = realpath( sys_get_temp_dir() );
		$uploads = wp_upload_dir( null, false );
		if ( ! $root || ! is_writable( $root ) ) { throw new RuntimeException( 'Private temporary directory unavailable' ); }
		foreach ( array( ABSPATH, WP_CONTENT_DIR, $uploads['basedir'], $_SERVER['DOCUMENT_ROOT'] ?? '' ) as $public ) {
			$public = $public ? realpath( $public ) : false;
			if ( $public && DIRECTORY_SEPARATOR !== $public && ( $root === $public || str_starts_with( $root . DIRECTORY_SEPARATOR, rtrim( $public, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ) ) {
				throw new RuntimeException( 'Temporary directory is inside a public document root' );
			}
		}
		$directory = $root . DIRECTORY_SEPARATOR . 'parish-cert-' . bin2hex( random_bytes( 16 ) );
		if ( ! mkdir( $directory, 0700 ) ) { throw new RuntimeException( 'Cannot create private attachment directory' ); }
		if ( ! chmod( $directory, 0700 ) ) { rmdir( $directory ); throw new RuntimeException( 'Cannot protect attachment directory' ); }
		return $directory;
	}

	/** Mail success means accepted by the configured mail transport, not confirmed delivery. */
	public static function send( int $id ): array|WP_Error {
		if ( ! Parish_Forms_And_Certs::can_manage() ) { return new WP_Error( 'forbidden', __( 'Certificate access is not permitted.', 'parish-core' ) ); }
		$entry = Parish_Forms_And_Certs::entry( $id );
		if ( ! $entry || 'certificate' !== ( $entry['kind'] ?? '' ) ) { return new WP_Error( 'not_found', __( 'Certificate not found.', 'parish-core' ) ); }
		$lock = 'parish_certificate_mail_' . $id;
		$until = (int) get_option( $lock, 0 );
		if ( $until && $until < time() ) { delete_option( $lock ); }
		if ( ! add_option( $lock, time() + 5 * MINUTE_IN_SECONDS, '', false ) ) { return new WP_Error( 'busy', __( 'This certificate is already being emailed.', 'parish-core' ) ); }
		$file = '';
		$directory = '';
		try {
			$settings = self::settings();
			if ( 'sent' !== get_post_meta( $id, '_parish_certificate_email', true ) ) {
				if ( ! is_email( $settings['office_email'] ) ) { throw new RuntimeException( 'Missing office email' ); }
				$pdf = Parish_Certificate_Document::pdf( $entry );
				if ( is_wp_error( $pdf ) ) { throw new RuntimeException( 'PDF generation failed' ); }
				$directory = self::private_directory();
				$file = $directory . DIRECTORY_SEPARATOR . 'certificate.pdf';
				$handle = fopen( $file, 'xb' );
				if ( false === $handle ) { throw new RuntimeException( 'Cannot create attachment' ); }
				try {
					if ( ! chmod( $file, 0600 ) || strlen( $pdf ) !== fwrite( $handle, $pdf ) ) { throw new RuntimeException( 'Cannot protect or write attachment' ); }
				} finally { fclose( $handle ); }
				$sent = wp_mail( $settings['office_email'], sanitize_text_field( get_bloginfo( 'name' ) . ' — ' . $entry['title'] ), __( 'Please find the generated parish certificate attached as a PDF.', 'parish-core' ), array( 'Content-Type: text/plain; charset=UTF-8' ), array( $file ) );
				if ( ! $sent ) { throw new RuntimeException( 'Mail transport failed' ); }
				update_post_meta( $id, '_parish_certificate_email', 'sent' );
			}
			if ( $file && is_file( $file ) ) {
				if ( ! unlink( $file ) ) { throw new RuntimeException( 'Cannot remove temporary attachment' ); }
				$file = '';
			}
			if ( $settings['delete_after_email'] ) {
				if ( ! wp_delete_post( $id, true ) ) { return new WP_Error( 'delete_failed', __( 'Email was accepted, but the site record could not be deleted. Retry from the certificate page.', 'parish-core' ) ); }
				return array( 'id' => 0, 'sent' => true, 'deleted' => true );
			}
			return array( 'id' => $id, 'sent' => true, 'deleted' => false );
		} catch ( Throwable $error ) {
			if ( 'sent' !== get_post_meta( $id, '_parish_certificate_email', true ) ) {
				update_post_meta( $id, '_parish_certificate_email', 'failed' );
			}
			return array( 'id' => $id, 'sent' => false, 'deleted' => false, 'failed' => true );
		} finally {
			if ( $file && is_file( $file ) ) { unlink( $file ); }
			if ( $directory && is_dir( $directory ) ) { rmdir( $directory ); }
			delete_option( $lock );
		}
	}
}
