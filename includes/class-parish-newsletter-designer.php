<?php
/**
 * Gutenberg layouts, reusable templates, and staff-only print views.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Parish_Newsletter_Designer {
	private const NEWSLETTER     = 'parish_newsletter';
	private const TEMPLATE       = 'parish_news_template';
	private const PRINT          = 'parish_newsletter_print';
	private const COPY_ROUTE     = '/newsletter-designer/copies';
	private const DEFAULT_ROUTE  = '/newsletter-designer/default-template';
	private const DEFAULT_OPTION = 'parish_newsletter_default_template';

	public static function is_enabled(): bool {
		return Parish_Core::is_feature_enabled( 'newsletters' ) && Parish_Core::is_feature_enabled( 'newsletter_designer' );
	}

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_template_post_type' ), 6 );
		add_action( 'rest_api_init', array( self::class, 'register_rest_routes' ) );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'protect_template_rest' ), 10, 3 );

		add_filter( 'default_content', array( self::class, 'fill_new_newsletter' ), 10, 2 );
		add_filter( 'enter_title_here', array( self::class, 'editor_title_placeholder' ), 10, 2 );
		add_action( 'enqueue_block_assets', array( self::class, 'enqueue_editor_canvas' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_editor_controls' ) );
		add_filter( 'post_row_actions', array( self::class, 'add_print_action' ), 10, 2 );
		add_action( 'admin_post_' . self::PRINT, array( self::class, 'print_newsletter' ) );
	}

	public static function get_starter_layout(): array {
		return array(
			array( 'core/group', array( 'className' => 'parish-newsletter-masthead', 'metadata' => array( 'name' => __( 'Parish heading', 'parish-core' ) ) ), array(
				array( 'core/heading', array(
					'level'       => 1,
					'style'       => array( 'typography' => array( 'textAlign' => 'center' ) ),
					'placeholder' => __( 'Parish name', 'parish-core' ),
				) ),
				array( 'core/paragraph', array( 'align' => 'center', 'placeholder' => __( 'Parish office contact details and opening hours', 'parish-core' ) ) ),
			) ),
			array( 'core/columns', array( 'className' => 'parish-newsletter-columns' ), array(
				array( 'core/column', array(), array(
					array( 'core/heading', array( 'placeholder' => __( 'Mass times and intentions', 'parish-core' ) ) ),
					array( 'core/paragraph', array( 'placeholder' => __( 'Add the Mass schedule, intentions or parish collections…', 'parish-core' ) ) ),
				) ),
				array( 'core/column', array(), array(
					array( 'core/heading', array( 'placeholder' => __( 'Parish notices', 'parish-core' ) ) ),
					array( 'core/paragraph', array( 'placeholder' => __( 'Add parish news, notices and upcoming events…', 'parish-core' ) ) ),
				) ),
			) ),
			array( 'core/group', array( 'className' => 'parish-newsletter-footer', 'metadata' => array( 'name' => __( 'Parish footer', 'parish-core' ) ) ), array(
				array( 'core/paragraph', array(
					'align'       => 'center',
					'placeholder' => __( 'Add a reminder across the bottom of the page…', 'parish-core' ),
				) ),
			) ),
		);
	}

	public static function register_template_post_type(): void {
		register_post_type(
			self::TEMPLATE,
			array(
				'labels' => array(
					'name'          => __( 'Newsletter Templates', 'parish-core' ),
					'singular_name' => __( 'Newsletter Template', 'parish-core' ),
					'add_new_item'  => __( 'Add Newsletter Template', 'parish-core' ),
					'edit_item'     => __( 'Edit Newsletter Template', 'parish-core' ),
					'not_found'     => __( 'No newsletter templates found.', 'parish-core' ),
				),
				'public'             => false,
				'show_ui'            => true,
				'show_in_menu'       => false,
				'show_in_admin_bar'  => false,
				'show_in_rest'       => true,
				'rest_namespace'     => 'parish/v1',
				'rest_base'          => 'newsletter-templates',
				'query_var'          => false,
				'rewrite'            => false,
				'map_meta_cap'       => true,
				'supports'           => array( 'title', 'editor', 'revisions' ),
				'template'           => self::get_starter_layout(),
			)
		);
	}

	/** Published templates are shared internally. Core still checks post-level permissions. */
	public static function protect_template_rest( $response, array $handler, WP_REST_Request $request ) {
		if ( preg_match( '#^/parish/v1/newsletter-templates(?:/|$)#i', $request->get_route() ) && ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'parish_template_forbidden', __( 'You do not have access to newsletter templates.', 'parish-core' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return $response;
	}

	public static function register_rest_routes(): void {
		register_rest_route(
			'parish/v1',
			self::COPY_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'create_copy' ),
				'permission_callback' => array( self::class, 'can_create_copy' ),
				'args'                => array(
					'source'      => array( 'type' => 'integer', 'minimum' => 1, 'required' => true ),
					'destination' => array( 'type' => 'string', 'enum' => array( self::NEWSLETTER, self::TEMPLATE ), 'required' => true ),
					'title'       => array( 'type' => 'string', 'required' => true ),
					'content'     => array( 'type' => 'string', 'required' => true ),
				),
			)
		);
		register_rest_route(
			'parish/v1',
			self::DEFAULT_ROUTE,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_default_template_settings' ),
					'permission_callback' => array( self::class, 'can_manage_default_template' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'save_default_template' ),
					'permission_callback' => array( self::class, 'can_manage_default_template' ),
					'args'                => array(
						'template_id' => array( 'type' => 'integer', 'minimum' => 0, 'required' => true ),
					),
				),
			)
		);
	}

	public static function can_manage_default_template(): bool {
		return current_user_can( 'edit_others_posts' );
	}

	private static function is_usable_template( ?WP_Post $template ): bool {
		return $template && self::TEMPLATE === $template->post_type
			&& in_array( $template->post_status, array( 'draft', 'publish' ), true )
			&& '' === $template->post_password && '' !== trim( $template->post_content );
	}

	public static function get_default_template_settings(): WP_REST_Response {
		$templates = get_posts( array(
			'post_type'              => self::TEMPLATE,
			'post_status'            => array( 'draft', 'publish' ),
			'has_password'           => false,
			'posts_per_page'         => -1,
			'orderby'                => array( 'title' => 'ASC', 'ID' => 'ASC' ),
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		) );
		$options = array();
		foreach ( $templates as $template ) {
			if ( self::is_usable_template( $template ) && current_user_can( 'edit_post', $template->ID ) ) {
				$options[] = array(
					'id'    => (int) $template->ID,
					'title' => $template->post_title ?: __( 'Untitled template', 'parish-core' ),
				);
			}
		}
		return rest_ensure_response( array(
			'defaultId' => (int) get_option( self::DEFAULT_OPTION, 0 ),
			'templates' => $options,
		) );
	}

	public static function save_default_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['template_id'];
		if ( $id && ( ! self::is_usable_template( get_post( $id ) ) || ! current_user_can( 'edit_post', $id ) ) ) {
			return new WP_Error( 'parish_invalid_default_template', __( 'Choose a saved newsletter template that contains content.', 'parish-core' ), array( 'status' => 400 ) );
		}
		if ( ! update_option( self::DEFAULT_OPTION, $id, false ) && (int) get_option( self::DEFAULT_OPTION, 0 ) !== $id ) {
			return new WP_Error( 'parish_default_template_failed', __( 'The default template could not be saved.', 'parish-core' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'defaultId' => $id ) );
	}

	public static function fill_new_newsletter( string $content, WP_Post $post ): string {
		if ( self::NEWSLETTER !== $post->post_type || '' !== $content || ! current_user_can( 'edit_posts' ) ) {
			return $content;
		}

		$id = (int) get_option( self::DEFAULT_OPTION, 0 );
		$template = $id ? get_post( $id ) : null;
		if ( ! self::is_usable_template( $template ) ) {
			return $content;
		}

		return current_user_can( 'unfiltered_html' ) ? $template->post_content : wp_kses_post( $template->post_content );
	}

	public static function can_create_copy( WP_REST_Request $request ): bool {
		$source      = get_post( (int) $request['source'] );
		$destination = get_post_type_object( $request['destination'] );

		return $source && $destination && in_array( $source->post_type, array( self::NEWSLETTER, self::TEMPLATE ), true )
			&& 'trash' !== $source->post_status && current_user_can( 'edit_post', $source->ID )
			&& current_user_can( $destination->cap->create_posts );
	}

	public static function create_copy( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$title = sanitize_text_field( $request['title'] );
		if ( self::TEMPLATE === $request['destination'] ) {
			$title = $title ?: __( 'Newsletter Template', 'parish-core' );
			if ( self::TEMPLATE === get_post_type( (int) $request['source'] ) ) {
				$title = sprintf( __( '%s (Copy)', 'parish-core' ), $title );
			}
		} else {
			$title = $title ?: __( 'Newsletter', 'parish-core' );
		}

		$id = wp_insert_post( wp_slash( array(
			'post_type'    => $request['destination'],
			'post_status'  => 'draft',
			'post_title'   => $title,
			'post_content' => $request['content'],
		) ), true );
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'parish_copy_failed', $id->get_error_message(), array( 'status' => 500 ) );
		}
		return new WP_REST_Response( array( 'id' => $id, 'editUrl' => get_edit_post_link( $id, 'raw' ) ), 201 );
	}

	public static function enqueue_editor_canvas(): void {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && 'post' === $screen->base && in_array( $screen->post_type, array( self::NEWSLETTER, self::TEMPLATE ), true ) ) {
			wp_enqueue_style( 'parish-newsletter-editor', PARISH_CORE_URL . 'assets/css/newsletter-editor.css', array(), PARISH_CORE_VERSION );
		}
	}

	public static function editor_title_placeholder( string $placeholder, WP_Post $post ): string {
		return match ( $post->post_type ) {
			self::NEWSLETTER => __( 'Newsletter title', 'parish-core' ),
			self::TEMPLATE   => __( 'Template title', 'parish-core' ),
			default          => $placeholder,
		};
	}

	public static function enqueue_editor_controls(): void {
		$screen = get_current_screen();
		$post   = get_post();
		if ( ! $screen || 'post' !== $screen->base || ! $post || ! in_array( $post->post_type, array( self::NEWSLETTER, self::TEMPLATE ), true ) ) {
			return;
		}

		$handle = 'parish-newsletter-designer';
		wp_enqueue_script(
			$handle,
			PARISH_CORE_URL . 'assets/js/newsletter-designer.js',
			array( 'wp-api-fetch', 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins' ),
			PARISH_CORE_VERSION,
			true
		);
		wp_set_script_translations( $handle, 'parish-core' );
		wp_add_inline_script( $handle, 'window.parishNewsletterDesigner = ' . wp_json_encode( array(
			'templatesUrl'        => admin_url( 'edit.php?post_type=' . self::TEMPLATE ),
			'copyPath'            => '/parish/v1' . self::COPY_ROUTE,
			'defaultTemplatePath' => self::NEWSLETTER === $post->post_type && self::can_manage_default_template() ? '/parish/v1' . self::DEFAULT_ROUTE : '',
			'templateType'        => self::TEMPLATE,
			'issueType'           => self::NEWSLETTER,
			'printUrl'            => self::NEWSLETTER === $post->post_type ? self::get_print_url( $post->ID ) : '',
		), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}

	public static function add_print_action( array $actions, WP_Post $post ): array {
		if ( self::NEWSLETTER === $post->post_type && 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['parish_direct_print'] = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( self::get_print_url( $post->ID ) ), esc_html__( 'Direct Print', 'parish-core' ) );
		}
		return $actions;
	}

	private static function get_print_url( int $id ): string {
		return add_query_arg( array(
			'action'   => self::PRINT,
			'post'     => $id,
			'_wpnonce' => wp_create_nonce( self::PRINT . '_' . $id ),
		), admin_url( 'admin-post.php' ) );
	}

	public static function print_newsletter(): void {
		$id         = filter_var( $_GET['post'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		$newsletter = $id ? get_post( $id ) : null;
		if ( ! $newsletter || self::NEWSLETTER !== $newsletter->post_type || 'trash' === $newsletter->post_status ) {
			wp_die( esc_html__( 'Newsletter not found.', 'parish-core' ), '', array( 'response' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You do not have permission to print this newsletter.', 'parish-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::PRINT . '_' . $id );

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			if ( ! is_string( $_POST['title'] ?? null ) || ! is_string( $_POST['content'] ?? null ) ) {
				wp_die( esc_html__( 'The editor could not send the newsletter to print.', 'parish-core' ), '', array( 'response' => 400 ) );
			}
			$newsletter->post_title   = sanitize_text_field( wp_unslash( $_POST['title'] ) );
			$newsletter->post_content = wp_unslash( $_POST['content'] );
			if ( ! current_user_can( 'unfiltered_html' ) ) {
				$newsletter->post_content = wp_kses_post( $newsletter->post_content );
			}
			add_filter( 'the_title', static function ( $title, $post_id ) use ( $newsletter ) {
				return $newsletter->ID === $post_id ? esc_html( $newsletter->post_title ) : $title;
			}, 10, 2 );

			$preview_meta = array();
			foreach ( array( 'parish_issue_number', 'parish_publication_date', '_thumbnail_id' ) as $key ) {
				if ( is_string( $_POST[ $key ] ?? null ) ) {
					$value = wp_unslash( $_POST[ $key ] );
					$preview_meta[ $key ] = '_thumbnail_id' === $key ? absint( $value ) : sanitize_text_field( $value );
				}
			}
			add_filter( 'get_post_metadata', static function ( $value, $post_id, $key ) use ( $id, $preview_meta ) {
				return $id === $post_id && array_key_exists( $key, $preview_meta ) ? array( $preview_meta[ $key ] ) : $value;
			}, 10, 3 );
		}

		global $post;
		$post = $newsletter;
		setup_postdata( $post );
		add_filter( 'post_password_required', static function ( bool $required, $protected_post ) use ( $id ): bool {
			return $required && $id !== ( $protected_post->ID ?? 0 );
		}, 10, 2 );
		// Office printouts omit the site's breadcrumb navigation.
		add_filter( 'pre_render_block', static function ( $html, $block ) {
			return 'gb/breadcrumbs' === $block['blockName'] ? '' : $html;
		}, 10, 2 );
		add_filter( 'wp_lazy_loading_enabled', '__return_false' );
		wp_enqueue_style( 'wp-block-library' );
		wp_enqueue_global_styles();
		$content = apply_filters( 'the_content', $post->post_content );
		wp_enqueue_style( 'parish-newsletter-print', PARISH_CORE_URL . 'assets/css/newsletter-print.css', array( 'wp-block-library' ), PARISH_CORE_VERSION );

		$nonce = base64_encode( random_bytes( 18 ) );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'Referrer-Policy: no-referrer' );
		header( "Content-Security-Policy: default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'self' 'unsafe-inline'; img-src https: http: data:; font-src 'self' data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'" );
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html( $post->post_title ?: __( 'Newsletter', 'parish-core' ) ); ?></title>
			<?php
			wp_print_styles();
			wp_print_font_faces();
			?>
		</head>
		<body class="parish-print">
			<header class="parish-print-toolbar">
				<div>
					<strong><?php esc_html_e( 'Direct Print', 'parish-core' ); ?></strong>
					<span><?php esc_html_e( 'A4 landscape · 12 mm margins', 'parish-core' ); ?></span>
				</div>
				<button type="button" id="parish-print-button"><?php esc_html_e( 'Print newsletter', 'parish-core' ); ?></button>
			</header>
			<main class="parish-print-paper"><?php echo $content; // Rendered WordPress blocks and shortcodes. Active content is restricted by CSP. ?></main>
			<script nonce="<?php echo esc_attr( $nonce ); ?>">
				document.getElementById('parish-print-button').addEventListener('click', () => window.print());
				document.querySelectorAll('.parish-print-paper img[loading="lazy"]').forEach((image) => {
					image.loading = 'eager';
				});
				window.addEventListener('load', async () => {
					await document.fonts.ready;
					window.print();
				}, { once: true });
			</script>
		</body>
		</html>
		<?php
		exit;
	}
}
