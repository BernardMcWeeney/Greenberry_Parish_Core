<?php
/**
 * Private certificate templates and issued certificates.
 * Legacy storage identifiers are retained so existing certificates still open.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Parish_Forms_And_Certs {
	public const CERT       = 'parish_cert_template';
	public const ENTRY      = 'parish_form_entry';
	public const FIELDS     = '_parish_office_fields';
	public const PAPER      = '_parish_cert_paper';
	public const SIGNOFF    = '_parish_cert_signoff';
	public const DESIGN     = 'parish_forms_stationery';
	public const CAPABILITY = 'manage_parish_certificates';
	public const DELIVERY   = 'parish_certificate_delivery';

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_types' ) );
		add_filter( 'user_has_cap', array( self::class, 'certificate_capability' ), 10, 4 );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'restrict_rest' ), 10, 3 );

		if ( is_admin() ) {
			require_once __DIR__ . '/class-parish-certificate-document.php';
			require_once __DIR__ . '/class-parish-certificate-delivery.php';
			require_once __DIR__ . '/class-parish-forms-admin.php';
			Parish_Forms_Admin::register();
		}
	}

	public static function can_manage(): bool {
		return current_user_can( self::CAPABILITY );
	}

	/** Certificate access is shared by administrators, editors and contributors. */
	public static function certificate_capability( array $allcaps, array $caps, array $args, WP_User $user ): array {
		if ( in_array( self::CAPABILITY, $caps, true ) ) {
			$allcaps[ self::CAPABILITY ] = ! empty( $allcaps['manage_options'] ) || (bool) array_intersect( array( 'administrator', 'editor', 'contributor' ), $user->roles );
		}
		return $allcaps;
	}

	/** Gutenberg needs REST, but templates must never be readable anonymously. */
	public static function restrict_rest( $response, array $handler, WP_REST_Request $request ) {
		if ( preg_match( '#^/parish/v1/office-certificates(?:/|$)#i', $request->get_route() ) ) {
			if ( ! self::can_manage() ) {
				return new WP_Error( 'parish_certificate_forbidden', __( 'Certificate access requires an administrator, editor or contributor account.', 'parish-core' ), array( 'status' => rest_authorization_required_code() ) );
			}
			nocache_headers();
		}
		return $response;
	}

	public static function register_types(): void {
		$types = array(
			self::CERT => array( __( 'Certificate Templates', 'parish-core' ), __( 'Certificate Template', 'parish-core' ), 'office-certificates' ),
			self::ENTRY => array( __( 'Issued Certificates', 'parish-core' ), __( 'Issued Certificate', 'parish-core' ), '' ),
		);
		$capabilities = array_fill_keys(
			array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'edit_private_posts', 'edit_published_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'read' ),
			self::CAPABILITY
		);

		foreach ( $types as $type => list( $name, $singular, $rest_base ) ) {
			$is_entry = self::ENTRY === $type;
			$caps = $capabilities;
			$caps['create_posts'] = $is_entry ? 'do_not_allow' : self::CAPABILITY;
			register_post_type( $type, array(
				'labels'          => array( 'name' => $name, 'singular_name' => $singular ),
				'public'          => false,
				'publicly_queryable' => false,
				'exclude_from_search' => true,
				'show_in_nav_menus' => false,
				'show_ui'         => true,
				'show_in_menu'    => false,
				'can_export'      => false,
				'query_var'       => false,
				'rewrite'         => false,
				'capabilities'    => $caps,
				'map_meta_cap'    => false,
				'show_in_rest'    => ! $is_entry,
				'rest_namespace'  => 'parish/v1',
				'rest_base'       => $rest_base,
				'supports'        => $is_entry ? array( 'title' ) : array( 'title', 'editor', 'revisions', 'custom-fields' ),
			) );
			if ( $is_entry ) {
				continue;
			}

			register_post_meta( $type, self::FIELDS, array(
				'type'              => 'array',
				'single'            => true,
				'default'           => array(),
				'auth_callback'     => array( self::class, 'can_manage' ),
				'sanitize_callback' => array( self::class, 'sanitize_fields' ),
				'show_in_rest'      => array(
					'schema' => array(
						'maxItems' => 30,
						'items'    => array(
							'type'       => 'object',
							'properties' => array(
								'key'      => array( 'type' => 'string', 'maxLength' => 40 ),
								'label'    => array( 'type' => 'string', 'maxLength' => 120 ),
								'type'     => array( 'type' => 'string', 'enum' => array( 'text', 'textarea', 'date', 'email' ) ),
								'required' => array( 'type' => 'boolean' ),
							),
						),
					),
				),
			) );
		}

		register_post_meta( self::CERT, self::SIGNOFF, array(
			'type' => 'boolean', 'single' => true, 'default' => true,
			'auth_callback' => array( self::class, 'can_manage' ), 'show_in_rest' => true,
		) );

		register_post_meta( self::CERT, self::PAPER, array(
			'type'          => 'string',
			'single'        => true,
			'default'       => 'portrait',
			'auth_callback' => array( self::class, 'can_manage' ),
			'show_in_rest'  => array( 'schema' => array( 'enum' => array( 'portrait', 'landscape' ) ) ),
		) );
	}

	public static function sanitize_fields( $fields ): array {
		$clean = array();
		foreach ( array_slice( (array) $fields, 0, 30 ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$key = sanitize_key( $field['key'] ?? '' );
			$label = sanitize_text_field( $field['label'] ?? '' );
			if ( ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $key ) || '' === $label || isset( $clean[ $key ] ) ) {
				continue;
			}
			$clean[ $key ] = array(
				'key'      => $key,
				'label'    => mb_substr( $label, 0, 120 ),
				'type'     => in_array( $field['type'] ?? '', array( 'text', 'textarea', 'date', 'email' ), true ) ? $field['type'] : 'text',
				'required' => rest_sanitize_boolean( $field['required'] ?? false ),
			);
		}
		return array_values( $clean );
	}

	public static function fields( int $id ): array {
		return self::sanitize_fields( get_post_meta( $id, self::FIELDS, true ) );
	}

	public static function paper( int $id ): string {
		return 'landscape' === get_post_meta( $id, self::PAPER, true ) ? 'landscape' : 'portrait';
	}

	public static function get_definition( int $id, string $type ): ?WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && $post->post_type === $type && in_array( $post->post_status, array( 'publish', 'draft', 'private' ), true ) ? $post : null;
	}

	public static function validate_values( array $fields, $input ): array|WP_Error {
		if ( ! $fields || ! is_array( $input ) ) {
			return new WP_Error( 'parish_invalid_fields', __( 'Add certificate fields to the template before creating a certificate.', 'parish-core' ), array( 'status' => 400 ) );
		}
		$values = array();
		foreach ( $fields as $field ) {
			$value = $input[ $field['key'] ] ?? '';
			$limit = 'textarea' === $field['type'] ? 2000 : 240;
			if ( ! is_string( $value ) || mb_strlen( $value ) > $limit ) {
				return self::invalid_value( $field['label'] );
			}
			$value = 'textarea' === $field['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			if ( ( $field['required'] && '' === $value )
				|| ( 'date' === $field['type'] && '' !== $value && ! parish_is_valid_date( $value ) )
				|| ( 'email' === $field['type'] && '' !== $value && ! is_email( $value ) ) ) {
				return self::invalid_value( $field['label'] );
			}
			$values[ $field['key'] ] = $value;
		}
		return $values;
	}

	private static function invalid_value( string $label ): WP_Error {
		return new WP_Error( 'parish_invalid_value', sprintf( __( 'Enter a valid value for %s.', 'parish-core' ), $label ), array( 'status' => 400 ) );
	}

	public static function render_fields( array $fields, array $values = array() ): void {
		foreach ( $fields as $field ) {
			$name = 'fields[' . $field['key'] . ']';
			$value = $values[ $field['key'] ] ?? ( 'issued_on' === $field['key'] ? current_time( 'Y-m-d' ) : '' );
			?>
			<label class="parish-office-field">
				<span><?php echo esc_html( $field['label'] ); ?><?php if ( $field['required'] ) { echo ' *'; } ?></span>
				<?php if ( 'textarea' === $field['type'] ) : ?>
					<textarea name="<?php echo esc_attr( $name ); ?>" rows="4" maxlength="2000" <?php echo $field['required'] ? 'required' : ''; ?>><?php echo esc_textarea( $value ); ?></textarea>
				<?php else : ?>
					<input type="<?php echo esc_attr( $field['type'] ); ?>" name="<?php echo esc_attr( $name ); ?>" maxlength="240" value="<?php echo esc_attr( $value ); ?>" <?php echo $field['required'] ? 'required' : ''; ?>>
				<?php endif; ?>
			</label>
			<?php
		}
	}

	public static function store_entry( string $title, array $entry ): int|WP_Error {
		$id = wp_insert_post( wp_slash( array(
			'post_type'   => self::ENTRY,
			'post_status' => 'private',
			'post_title'  => $title,
		) ), true );
		if ( ! is_wp_error( $id ) && $id && ! add_post_meta( $id, '_parish_office_entry', wp_slash( $entry ), true ) ) {
			wp_delete_post( $id, true );
			return new WP_Error( 'parish_office_entry_failed', __( 'The office entry could not be saved.', 'parish-core' ) );
		}
		if ( ! is_wp_error( $id ) && $id ) {
			update_post_meta( $id, '_parish_certificate_record', 1 );
		}
		return $id;
	}

	public static function entry( int $id ): ?array {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || self::ENTRY !== $post->post_type || 'private' !== $post->post_status ) {
			return null;
		}
		$entry = get_post_meta( $id, '_parish_office_entry', true );
		return is_array( $entry ) ? $entry : null;
	}

}
