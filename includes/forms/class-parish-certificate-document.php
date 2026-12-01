<?php
/**
 * Build private, reproducible certificate PDFs for preview, print and download.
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
			'signature' => __( 'Signature of parish priest', 'parish-core' ),
			'seal'      => __( 'Parish seal', 'parish-core' ),
		) );
	}

	public static function build( WP_Post $template, array $fields, array $values, bool $preview = false ): array|WP_Error {
		$tokens = array();
		foreach ( $fields as $field ) {
			$key = $field['key'];
			$value = $preview ? '[' . $field['label'] . ']' : ( $values[ $key ] ?? '' );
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
			'template_id' => $template->ID,
			'fields'     => $fields,
			'values'     => $values,
			'issued_at'  => current_time( 'mysql', true ),
			'issued_by'  => get_current_user_id(),
			'signoff'    => (bool) get_post_meta( $template->ID, Parish_Forms_And_Certs::SIGNOFF, true ),
			'title'      => $template->post_title,
			'body'       => self::sanitize_body( $body ),
			'block_css'  => self::block_styles(),
			'stationery' => self::stationery(),
			'logo'       => self::site_logo(),
			'paper'      => Parish_Forms_And_Certs::paper( $template->ID ),
			'preview'    => $preview,
		);
	}

	/** Embed a local image snapshot; PDF generation never fetches remote logo URLs. */
	private static function site_logo(): string {
		foreach ( array_unique( array_map( 'absint', array( get_theme_mod( 'custom_logo' ), Parish_Core::get_setting( 'parish_logo_id', 0 ), get_option( 'site_icon', 0 ) ) ) ) as $id ) {
			$image = self::logo_image( $id );
			if ( '' !== $image ) { return $image; }
		}
		return '';
	}

	private static function logo_image( int $id ): string {
		$file = $id ? get_attached_file( $id, true ) : '';
		if ( ! $file || ! is_readable( $file ) || filesize( $file ) > 2 * MB_IN_BYTES ) { return ''; }
		$info = @getimagesize( $file );
		if ( ! $info || $info[0] > 4096 || $info[1] > 4096 ) { return ''; }
		$mime = $info['mime'] ?? '';
		$bytes = file_get_contents( $file );
		if ( 'image/webp' === $mime && function_exists( 'imagecreatefromstring' ) ) {
			$image = @imagecreatefromstring( $bytes );
			if ( ! $image ) { return ''; }
			ob_start(); imagepng( $image ); $bytes = ob_get_clean(); imagedestroy( $image );
			$mime = 'image/png';
		}
		return in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif' ), true ) ? 'data:' . $mime . ';base64,' . base64_encode( $bytes ) : '';
	}

	/** Snapshot the editor palette: Dompdf cannot resolve theme CSS variables. */
	private static function block_styles(): string {
		$css = '';
		foreach ( wp_get_global_settings( array( 'color', 'palette' ) ) as $palette ) {
			foreach ( (array) $palette as $colour ) {
				if ( ! is_array( $colour ) || empty( $colour['slug'] ) || ! preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/iD', $colour['color'] ?? '' ) ) {
					continue;
				}
				$slug = sanitize_html_class( $colour['slug'] );
				$hex = $colour['color'];
				$css .= '.certificate-body .has-' . $slug . '-color{color:' . $hex . ';}';
				$css .= '.certificate-body .has-' . $slug . '-background-color{background-color:' . $hex . ';}';
			}
		}
		return $css;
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
			$options->setAllowedProtocols( array( 'data://' ) );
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
		$logo = $entry['logo'] ?? self::site_logo();
		ob_start();
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="utf-8">
			<title><?php echo esc_html( $entry['title'] ); ?></title>
			<style><?php readfile( PARISH_CORE_PATH . 'assets/css/parish-certificate.css' ); echo $entry['block_css'] ?? ''; ?></style>
		</head>
		<body>
			<div class="certificate certificate-<?php echo esc_attr( $entry['paper'] ); ?>">
				<div class="certificate-header">
					<?php if ( preg_match( '#^data:image/(?:png|jpeg|gif);base64,[A-Za-z0-9+/=]+$#D', $logo ) ) : ?>
						<img class="certificate-logo" src="<?php echo esc_attr( $logo ); ?>" alt="">
					<?php endif; ?>
					<div class="certificate-parish"><?php echo esc_html( $stationery['header'] ); ?></div>
					<?php if ( $stationery['subtitle'] ) : ?>
						<div class="certificate-diocese"><?php echo esc_html( $stationery['subtitle'] ); ?></div>
					<?php endif; ?>
				</div>
				<h1><?php echo esc_html( $entry['title'] ); ?></h1>
				<div class="certificate-body"><?php echo self::sanitize_body( $entry['body'] ); ?></div>
				<div class="certificate-footer">
					<?php if ( ( $entry['signoff'] ?? true ) && ( $stationery['signature'] || $stationery['seal'] ) ) : ?>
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

}
