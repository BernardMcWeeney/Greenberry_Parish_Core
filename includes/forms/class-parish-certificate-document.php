<?php
/**
 * Build identical PDF output for preview, print, download and email.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Parish_Certificate_Document {
	public static function stationery(): array {
		return wp_parse_args( (array) get_option( Parish_Forms_And_Certs::DESIGN, array() ), array(
			'header'    => Parish_Core::get_setting( 'parish_name', '' ) ?: get_bloginfo( 'name' ),
			'subtitle'  => Parish_Core::get_setting( 'parish_diocese_name', '' ),
			'footer'    => Parish_Core::get_setting( 'parish_address', '' ),
			'signature' => __( 'Parish priest or authorised signatory', 'parish-core' ),
			'seal'      => __( 'Parish seal', 'parish-core' ),
		) );
	}

	public static function build( WP_Post $template, array $fields, array $values, bool $preview = false ): array|WP_Error {
		$tokens = array();
		foreach ( $fields as $field ) {
			$key = $field['key'];
			$value = $preview ? '[' . $field['label'] . ']' : $values[ $key ];
			if ( ! $preview && 'date' === $field['type'] && '' !== $value ) {
				$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
				$value = wp_date( get_option( 'date_format' ), $date->getTimestamp() );
			}
			$tokens[ $key ] = nl2br( esc_html( $value ), false );
		}

		$unknown = array();
		$body = preg_replace_callback( '/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/i', static function ( array $token ) use ( $tokens, &$unknown ): string {
			$key = strtolower( $token[1] );
			if ( ! array_key_exists( $key, $tokens ) ) {
				$unknown[] = $key;
				return $token[0];
			}
			return $tokens[ $key ];
		}, do_blocks( $template->post_content ) );
		if ( $unknown && ! $preview ) {
			return new WP_Error( 'parish_unknown_certificate_fields', sprintf(
				__( 'Add these missing fields in the certificate template before issuing it. %s', 'parish-core' ),
				implode( ', ', array_unique( $unknown ) )
			) );
		}

		return array(
			'kind'       => 'certificate',
			'title'      => $template->post_title,
			'body'       => self::sanitize_body( $body ),
			'stationery' => self::stationery(),
			'paper'      => Parish_Forms_And_Certs::paper( $template->ID ),
			'preview'    => $preview,
		);
	}

	private static function sanitize_body( string $html ): string {
		$element = array( 'class' => true, 'style' => true, 'dir' => true );
		$tags = array_fill_keys(
			array( 'p', 'div', 'section', 'header', 'footer', 'span', 'figure', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'strong', 'b', 'em', 'i', 'u', 's', 'small', 'sup', 'sub', 'br', 'hr', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'caption', 'a' ),
			$element
		);
		$tags['td'] = $tags['th'] = $element + array( 'colspan' => true, 'rowspan' => true );
		return wp_kses( $html, $tags );
	}

	public static function pdf( array $entry ): string|WP_Error {
		$autoload = PARISH_CORE_PATH . 'vendor/autoload.php';
		if ( ! is_readable( $autoload ) || ! extension_loaded( 'dom' ) || ! extension_loaded( 'mbstring' ) ) {
			return new WP_Error( 'parish_pdf_unavailable', __( 'PDF generation requires the packaged dependencies and PHP’s DOM and Mbstring extensions.', 'parish-core' ) );
		}
		require_once $autoload;
		try {
			$options = new \Dompdf\Options( array(
				'isRemoteEnabled'      => false,
				'isPhpEnabled'         => false,
				'isJavascriptEnabled'  => false,
				'defaultFont'         => 'DejaVu Serif',
				'isFontSubsettingEnabled' => true,
			) );
			$options->setAllowedProtocols( array() );
			$pdf = new \Dompdf\Dompdf( $options );
			$pdf->setPaper( 'a4', $entry['paper'] );
			$pdf->loadHtml( self::markup( $entry ), 'UTF-8' );
			$pdf->render();
			$pdf->addInfo( 'Title', sanitize_text_field( $entry['title'] ) );
			return $pdf->output();
		} catch ( Throwable $error ) {
			return new WP_Error( 'parish_pdf_failed', __( 'The certificate could not be rendered as a PDF.', 'parish-core' ) );
		}
	}

	private static function markup( array $entry ): string {
		$stationery = $entry['stationery'];
		ob_start();
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="utf-8">
			<title><?php echo esc_html( $entry['title'] ); ?></title>
			<style><?php readfile( PARISH_CORE_PATH . 'assets/css/parish-certificate.css' ); ?></style>
		</head>
		<body>
			<div class="certificate certificate-<?php echo esc_attr( $entry['paper'] ); ?>">
				<div class="certificate-header">
					<div class="certificate-cross" aria-hidden="true">✝</div>
					<div class="certificate-parish"><?php echo esc_html( $stationery['header'] ); ?></div>
					<?php if ( $stationery['subtitle'] ) : ?>
						<div class="certificate-diocese"><?php echo esc_html( $stationery['subtitle'] ); ?></div>
					<?php endif; ?>
				</div>
				<h1><?php echo esc_html( $entry['title'] ); ?></h1>
				<div class="certificate-body"><?php echo self::sanitize_body( $entry['body'] ); ?></div>
				<div class="certificate-footer">
					<?php if ( $stationery['signature'] || $stationery['seal'] ) : ?>
						<table class="certificate-signatures" role="presentation"><tr>
							<td><?php if ( $stationery['signature'] ) : ?><p class="certificate-signature"><?php echo esc_html( $stationery['signature'] ); ?></p><?php endif; ?></td>
							<td><?php if ( $stationery['seal'] ) : ?><div class="certificate-seal"><?php echo esc_html( $stationery['seal'] ); ?></div><?php endif; ?></td>
						</tr></table>
					<?php endif; ?>
					<?php if ( $stationery['footer'] ) : ?>
						<p class="certificate-address"><?php echo nl2br( esc_html( $stationery['footer'] ), false ); ?></p>
					<?php endif; ?>
					<?php if ( $entry['preview'] ) : ?>
						<p class="certificate-preview"><?php esc_html_e( 'Template preview · sample fields', 'parish-core' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		</body>
		</html>
		<?php
		return ob_get_clean();
	}

	public static function email( array $entry, string $recipient ): bool|WP_Error {
		$pdf = self::pdf( $entry );
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}

		$file = wp_tempnam( 'parish-certificate.pdf', sys_get_temp_dir() );
		if ( ! $file ) {
			return new WP_Error( 'parish_pdf_attachment_failed', __( 'The PDF attachment could not be prepared.', 'parish-core' ) );
		}
		try {
			if ( ! chmod( $file, 0600 ) || strlen( $pdf ) !== file_put_contents( $file, $pdf ) ) {
				return new WP_Error( 'parish_pdf_attachment_failed', __( 'The PDF attachment could not be prepared.', 'parish-core' ) );
			}
			return wp_mail(
				$recipient,
				__( 'Your parish certificate', 'parish-core' ),
				__( 'Please find your certificate attached as a PDF from the parish office.', 'parish-core' ),
				array(),
				array( 'parish-certificate.pdf' => $file )
			);
		} finally {
			wp_delete_file( $file );
		}
	}
}
