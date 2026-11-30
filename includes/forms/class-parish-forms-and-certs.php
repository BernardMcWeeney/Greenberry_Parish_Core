<?php
/**
 * Private certificate templates, form definitions and entries.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Parish_Forms_And_Certs {
	public const CERT   = 'parish_cert_template';
	public const FORM   = 'parish_office_form';
	public const ENTRY  = 'parish_form_entry';
	public const FIELDS = '_parish_office_fields';
	public const PAPER  = '_parish_cert_paper';
	public const DESIGN = 'parish_forms_stationery';
	public const KEYS   = 'parish_forms_turnstile';

	private const TURNSTILE = 'https://challenges.cloudflare.com/turnstile/v0/';
	private const ACTION    = 'parish-office-form';

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_types' ) );
		add_action( 'rest_api_init', array( self::class, 'register_rest' ) );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'restrict_rest' ), 10, 3 );
		add_shortcode( 'parish_form', array( self::class, 'render_shortcode' ) );

		if ( is_admin() ) {
			require_once __DIR__ . '/class-parish-certificate-document.php';
			require_once __DIR__ . '/class-parish-forms-admin.php';
			Parish_Forms_Admin::register();
		}
	}

	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	public static function register_types(): void {
		$types = array(
			self::CERT => array( __( 'Certificate Templates', 'parish-core' ), __( 'Certificate Template', 'parish-core' ), 'office-certificates' ),
			self::FORM => array( __( 'Public Parish Forms', 'parish-core' ), __( 'Public Parish Form', 'parish-core' ), 'office-forms' ),
			self::ENTRY => array( __( 'Parish Form and Certificate Entries', 'parish-core' ), __( 'Office Entry', 'parish-core' ), '' ),
		);
		$capabilities = array_fill_keys(
			array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts' ),
			'manage_options'
		);

		foreach ( $types as $type => list( $name, $singular, $rest_base ) ) {
			$is_entry = self::ENTRY === $type;
			$caps = $capabilities;
			$caps['create_posts'] = $is_entry ? 'do_not_allow' : 'manage_options';
			register_post_type( $type, array(
				'labels'          => array( 'name' => $name, 'singular_name' => $singular ),
				'public'          => false,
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
		return $post && $post->post_type === $type && in_array( $post->post_status, array( 'publish', 'draft' ), true ) ? $post : null;
	}

	public static function validate_values( array $fields, $input ): array|WP_Error {
		if ( ! $fields || ! is_array( $input ) ) {
			return new WP_Error( 'parish_invalid_fields', __( 'The form has no valid fields to submit.', 'parish-core' ), array( 'status' => 400 ) );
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

	public static function render_fields( array $fields ): void {
		foreach ( $fields as $field ) {
			$name = 'fields[' . $field['key'] . ']';
			?>
			<label class="parish-office-field">
				<span><?php echo esc_html( $field['label'] ); ?><?php if ( $field['required'] ) { echo ' *'; } ?></span>
				<?php if ( 'textarea' === $field['type'] ) : ?>
					<textarea name="<?php echo esc_attr( $name ); ?>" rows="4" maxlength="2000" <?php echo $field['required'] ? 'required' : ''; ?>></textarea>
				<?php else : ?>
					<input type="<?php echo esc_attr( $field['type'] ); ?>" name="<?php echo esc_attr( $name ); ?>" maxlength="240" <?php echo $field['required'] ? 'required' : ''; ?>>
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

	public static function register_rest(): void {
		register_rest_route( 'parish/v1', '/public-forms/(?P<id>[1-9][0-9]*)', array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => array( self::class, 'submit_public_form' ),
		) );
	}

	public static function restrict_rest( $response, array $handler, WP_REST_Request $request ) {
		if ( preg_match( '#^/parish/v1/(?:office-certificates|office-forms)(?:/|$)#i', $request->get_route() ) && ! self::can_manage() ) {
			return new WP_Error( 'parish_office_forbidden', __( 'This area is for parish administrators.', 'parish-core' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return $response;
	}

	public static function turnstile_keys(): array {
		$stored = (array) get_option( self::KEYS, array() );
		return array(
			'site'   => defined( 'PARISH_TURNSTILE_SITE_KEY' ) ? (string) PARISH_TURNSTILE_SITE_KEY : (string) ( $stored['site'] ?? '' ),
			'secret' => defined( 'PARISH_TURNSTILE_SECRET_KEY' ) ? (string) PARISH_TURNSTILE_SECRET_KEY : (string) ( $stored['secret'] ?? '' ),
		);
	}

	private static function public_form( int $id ): ?WP_Post {
		$form = self::get_definition( $id, self::FORM );
		return $form && 'publish' === $form->post_status && '' === $form->post_password ? $form : null;
	}

	public static function render_shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'parish_form' );
		$form = self::public_form( absint( $atts['id'] ) );
		$keys = self::turnstile_keys();
		if ( ! $form || ! $keys['site'] || ! $keys['secret'] || ! self::fields( $form->ID ) ) {
			return '<p>' . esc_html__( 'This parish form is currently unavailable.', 'parish-core' ) . '</p>';
		}

		wp_enqueue_script( 'parish-turnstile', self::TURNSTILE . 'api.js?render=explicit', array(), null, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_enqueue_script( 'parish-public-forms', PARISH_CORE_URL . 'assets/js/parish-public-forms.js', array( 'parish-turnstile', 'wp-i18n' ), PARISH_CORE_VERSION, true );
		wp_set_script_translations( 'parish-public-forms', 'parish-core' );
		wp_enqueue_style( 'parish-office-forms', PARISH_CORE_URL . 'assets/css/parish-office-forms.css', array(), PARISH_CORE_VERSION );

		ob_start();
		?>
		<form class="parish-public-form" method="post" action="<?php echo esc_url( rest_url( 'parish/v1/public-forms/' . $form->ID ) ); ?>">
			<h2><?php echo esc_html( $form->post_title ); ?></h2>
			<?php echo wp_kses_post( do_blocks( $form->post_content ) ); ?>
			<?php self::render_fields( self::fields( $form->ID ) ); ?>
			<div class="parish-turnstile-widget" data-sitekey="<?php echo esc_attr( $keys['site'] ); ?>" data-action="<?php echo esc_attr( self::ACTION ); ?>" data-form="<?php echo esc_attr( $form->ID ); ?>"></div>
			<button type="submit" disabled><?php esc_html_e( 'Submit to the parish office', 'parish-core' ); ?></button>
			<p class="parish-form-status" role="status" aria-live="polite"></p>
			<noscript><p><?php esc_html_e( 'Enable JavaScript to complete the form’s security check.', 'parish-core' ); ?></p></noscript>
		</form>
		<?php
		return ob_get_clean();
	}

	public static function submit_public_form( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request->get_url_params()['id'];
		$form = self::public_form( $id );
		if ( ! $form ) {
			return new WP_Error( 'parish_form_unavailable', __( 'This parish form is unavailable.', 'parish-core' ), array( 'status' => 404 ) );
		}
		$fields = self::fields( $id );
		$body = $request->get_json_params();
		$values = self::validate_values( $fields, $body['fields'] ?? null );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$token = $body['token'] ?? null;
		$keys = self::turnstile_keys();
		if ( ! $keys['site'] || ! $keys['secret'] ) {
			return new WP_Error( 'parish_form_unavailable', __( 'This parish form is unavailable.', 'parish-core' ), array( 'status' => 503 ) );
		}
		if ( ! is_string( $token ) || '' === trim( $token ) || strlen( $token ) > 2048 ) {
			return self::challenge_error();
		}
		$response = wp_remote_post( self::TURNSTILE . 'siteverify', array(
			'timeout'     => 8,
			'redirection' => 0,
			'body'        => array( 'secret' => $keys['secret'], 'response' => $token ),
		) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'parish_form_verification_unavailable', __( 'The security check is temporarily unavailable. Please try again.', 'parish-core' ), array( 'status' => 503 ) );
		}
		$result = json_decode( wp_remote_retrieve_body( $response ), true );
		$hostname = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( true !== ( $result['success'] ?? false ) || self::ACTION !== ( $result['action'] ?? '' )
			|| (string) $id !== ( $result['cdata'] ?? '' ) || $hostname !== strtolower( (string) ( $result['hostname'] ?? '' ) ) ) {
			return self::challenge_error();
		}

		$items = array();
		foreach ( $fields as $field ) {
			$items[] = array( 'label' => $field['label'], 'value' => $values[ $field['key'] ] );
		}
		$entry = self::store_entry( $form->post_title, array( 'kind' => 'submission', 'fields' => $items ) );
		if ( is_wp_error( $entry ) || ! $entry ) {
			return new WP_Error( 'parish_form_save_failed', __( 'The office did not receive your submission. Please try again.', 'parish-core' ), array( 'status' => 500 ) );
		}
		return new WP_REST_Response( array( 'message' => __( 'Thank you. The parish office received your submission.', 'parish-core' ) ), 201 );
	}

	private static function challenge_error(): WP_Error {
		return new WP_Error( 'parish_form_challenge', __( 'The security check needs to be completed again.', 'parish-core' ), array( 'status' => 400 ) );
	}
}
