<?php
/**
 * Parish office screens and administrator-only actions.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Parish_Forms_Admin {
	private const PAGE = 'parish-forms-certs';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
		add_filter( 'allowed_block_types_all', array( self::class, 'editor_blocks' ), 10, 2 );
		add_filter( 'get_edit_post_link', array( self::class, 'entry_edit_link' ), 10, 3 );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_parish_office_starter', array( self::class, 'create_starter' ) );
		add_action( 'admin_post_parish_office_issue', array( self::class, 'issue_certificate' ) );
		add_action( 'admin_post_parish_office_pdf', array( self::class, 'serve_pdf' ) );
		add_action( 'admin_post_parish_office_email', array( self::class, 'send_certificate' ) );
		add_action( 'admin_post_parish_office_settings', array( self::class, 'save_settings' ) );
	}

	public static function add_menu(): void {
		$hook = add_submenu_page( 'parish-core', __( 'Parish Forms and Certs', 'parish-core' ), __( 'Parish Forms and Certs', 'parish-core' ), 'manage_options', self::PAGE, array( self::class, 'render_page' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, static function (): void {
				nocache_headers();
				wp_enqueue_style( 'parish-office-forms', PARISH_CORE_URL . 'assets/css/parish-office-forms.css', array(), PARISH_CORE_VERSION );
			} );
		}
	}

	private static function page_url( array $args = array() ): string {
		return add_query_arg( $args + array( 'page' => self::PAGE ), admin_url( 'admin.php' ) );
	}

	private static function id( $id ): int {
		return filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ?: 0;
	}

	private static function require_admin(): void {
		if ( ! Parish_Forms_And_Certs::can_manage() ) {
			wp_die( esc_html__( 'Only parish administrators can open this page.', 'parish-core' ), '', array( 'response' => 403 ) );
		}
	}

	private static function require_post( string $nonce ): void {
		self::require_admin();
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Submit this action from the parish office page.', 'parish-core' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( $nonce );
	}

	private static function pdf_url( int $id, string $mode ): string {
		return add_query_arg( array(
			'action'   => 'parish_office_pdf',
			'id'       => $id,
			'mode'     => $mode,
			'_wpnonce' => wp_create_nonce( 'parish_office_pdf_' . $mode . '_' . $id ),
		), admin_url( 'admin-post.php' ) );
	}

	private static function valid_template( int $id ): WP_Post {
		$template = Parish_Forms_And_Certs::get_definition( $id, Parish_Forms_And_Certs::CERT );
		if ( ! $template ) {
			wp_die( esc_html__( 'Certificate template not found.', 'parish-core' ), '', array( 'response' => 404 ) );
		}
		return $template;
	}

	private static function get_entry( int $id, string $kind = '' ): array {
		$entry = Parish_Forms_And_Certs::entry( $id );
		if ( ! $entry || ( $kind && $kind !== $entry['kind'] ) ) {
			wp_die( esc_html__( 'Office entry not found.', 'parish-core' ), '', array( 'response' => 404 ) );
		}
		return $entry;
	}

	public static function render_page(): void {
		self::require_admin();
		$entry_id = self::id( $_GET['entry'] ?? null );
		$template_id = self::id( $_GET['certificate'] ?? null );
		$settings = isset( $_GET['stationery'] );
		?>
		<div class="wrap parish-office">
			<h1><?php esc_html_e( 'Parish Forms and Certs', 'parish-core' ); ?></h1>
			<nav class="parish-office-nav" aria-label="<?php esc_attr_e( 'Parish office navigation', 'parish-core' ); ?>">
				<a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Office', 'parish-core' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Parish_Forms_And_Certs::CERT ) ); ?>"><?php esc_html_e( 'Certificate Templates', 'parish-core' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Parish_Forms_And_Certs::FORM ) ); ?>"><?php esc_html_e( 'Public Forms', 'parish-core' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Parish_Forms_And_Certs::ENTRY ) ); ?>"><?php esc_html_e( 'Office Entries', 'parish-core' ); ?></a>
				<a href="<?php echo esc_url( self::page_url( array( 'stationery' => 1 ) ) ); ?>"><?php esc_html_e( 'Stationery and Turnstile', 'parish-core' ); ?></a>
			</nav>
			<?php
			if ( $entry_id ) {
				self::render_entry( $entry_id );
			} elseif ( $settings ) {
				self::render_settings();
			} elseif ( $template_id ) {
				self::render_issue_form( self::valid_template( $template_id ) );
			} else {
				self::render_office();
			}
			?>
		</div>
		<?php
	}

	private static function render_office(): void {
		$templates = get_posts( array(
			'post_type'      => Parish_Forms_And_Certs::CERT,
			'post_status'    => array( 'draft', 'publish' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
		?>
		<div class="parish-office-grid">
			<section class="parish-office-card">
				<h2><?php esc_html_e( 'Issue a certificate', 'parish-core' ); ?></h2>
				<?php if ( $templates ) : ?>
					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
						<div class="parish-office-field"><label for="parish-issue-template"><?php esc_html_e( 'Certificate template', 'parish-core' ); ?></label>
							<select id="parish-issue-template" name="certificate" required>
								<option value=""><?php esc_html_e( 'Choose a saved template', 'parish-core' ); ?></option>
								<?php foreach ( $templates as $template ) : ?>
									<option value="<?php echo esc_attr( $template->ID ); ?>"><?php echo esc_html( get_the_title( $template ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<button class="button button-primary"><?php esc_html_e( 'Continue to certificate form', 'parish-core' ); ?></button>
					</form>
				<?php else : ?>
					<p><?php esc_html_e( 'Create a certificate template to start issuing certificates.', 'parish-core' ); ?></p>
				<?php endif; ?>
			</section>
			<section class="parish-office-card">
				<h2><?php esc_html_e( 'Start with a parish template', 'parish-core' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="parish_office_starter">
					<?php wp_nonce_field( 'parish_office_starter' ); ?>
					<div class="parish-office-field"><label for="parish-office-starter"><?php esc_html_e( 'Starter template', 'parish-core' ); ?></label>
						<select id="parish-office-starter" name="starter">
							<?php foreach ( self::starters() as $key => $starter ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $starter['title'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<button class="button"><?php esc_html_e( 'Create editable draft', 'parish-core' ); ?></button>
				</form>
			</section>
		</div>
		<?php
	}

	private static function render_issue_form( WP_Post $template ): void {
		$fields = Parish_Forms_And_Certs::fields( $template->ID );
		?>
		<section class="parish-office-card parish-office-narrow">
			<h2><?php echo esc_html( get_the_title( $template ) ); ?></h2>
			<p><a href="<?php echo esc_url( get_edit_post_link( $template ) ); ?>"><?php esc_html_e( 'Edit template', 'parish-core' ); ?></a>
				<span aria-hidden="true"> · </span><a href="<?php echo esc_url( self::pdf_url( $template->ID, 'preview' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview template PDF', 'parish-core' ); ?></a></p>
			<?php if ( $fields ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="parish_office_issue">
					<input type="hidden" name="template" value="<?php echo esc_attr( $template->ID ); ?>">
					<?php wp_nonce_field( 'parish_office_issue_' . $template->ID ); ?>
					<?php Parish_Forms_And_Certs::render_fields( $fields ); ?>
					<button class="button button-primary"><?php esc_html_e( 'Create certificate', 'parish-core' ); ?></button>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'Add fields in the template editor before issuing a certificate.', 'parish-core' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function render_entry( int $id ): void {
		$entry = self::get_entry( $id );
		?>
		<section class="parish-office-card parish-office-narrow">
			<h2><?php echo esc_html( get_the_title( $id ) ); ?></h2>
			<?php if ( 'certificate' === $entry['kind'] ) : ?>
				<?php if ( isset( $_GET['email_sent'] ) ) : ?>
					<div class="notice notice-success inline"><p><?php esc_html_e( 'WordPress accepted the certificate email for delivery.', 'parish-core' ); ?></p></div>
				<?php endif; ?>
				<p class="parish-office-actions">
					<a class="button button-primary" href="<?php echo esc_url( self::pdf_url( $id, 'print' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open PDF to Print', 'parish-core' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::pdf_url( $id, 'download' ) ); ?>"><?php esc_html_e( 'Download PDF', 'parish-core' ); ?></a>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="parish_office_email">
					<input type="hidden" name="entry" value="<?php echo esc_attr( $id ); ?>">
					<?php wp_nonce_field( 'parish_office_email_' . $id ); ?>
					<label class="parish-office-field"><span><?php esc_html_e( 'Recipient email address', 'parish-core' ); ?></span><input type="email" name="recipient" required autocomplete="off" maxlength="254"></label>
					<button class="button"><?php esc_html_e( 'Send Certificate by Email', 'parish-core' ); ?></button>
				</form>
			<?php else : ?>
				<dl class="parish-office-submission">
					<?php foreach ( $entry['fields'] as $field ) : ?>
						<dt><?php echo esc_html( $field['label'] ); ?></dt>
						<dd><?php echo nl2br( esc_html( $field['value'] ), false ); ?></dd>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function render_settings(): void {
		$stationery = Parish_Certificate_Document::stationery();
		$keys = Parish_Forms_And_Certs::turnstile_keys();
		$labels = array(
			'header'    => __( 'Parish heading', 'parish-core' ),
			'subtitle'  => __( 'Diocese or subtitle', 'parish-core' ),
			'footer'    => __( 'Footer or parish office address', 'parish-core' ),
			'signature' => __( 'Signature line label', 'parish-core' ),
			'seal'      => __( 'Seal box label', 'parish-core' ),
		);
		?>
		<?php if ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Office settings saved.', 'parish-core' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="parish_office_settings">
			<?php wp_nonce_field( 'parish_office_settings' ); ?>
			<div class="parish-office-grid">
				<section class="parish-office-card">
					<h2><?php esc_html_e( 'Shared certificate stationery', 'parish-core' ); ?></h2>
					<?php foreach ( $labels as $key => $label ) : ?>
						<label class="parish-office-field"><span><?php echo esc_html( $label ); ?></span>
							<?php if ( 'footer' === $key ) : ?>
								<textarea name="stationery[footer]" rows="3" maxlength="500"><?php echo esc_textarea( $stationery[ $key ] ); ?></textarea>
							<?php else : ?>
								<input type="text" maxlength="160" name="<?php echo esc_attr( 'stationery[' . $key . ']' ); ?>" value="<?php echo esc_attr( $stationery[ $key ] ); ?>">
							<?php endif; ?>
						</label>
					<?php endforeach; ?>
				</section>
				<section class="parish-office-card">
					<h2><?php esc_html_e( 'Turnstile', 'parish-core' ); ?></h2>
					<p><?php esc_html_e( 'Enter the site key and secret for a Cloudflare widget configured for this site’s hostname.', 'parish-core' ); ?></p>
					<label class="parish-office-field"><span><?php esc_html_e( 'Site key', 'parish-core' ); ?></span><input name="turnstile_site" value="<?php echo esc_attr( $keys['site'] ); ?>" maxlength="255" autocomplete="off" <?php disabled( defined( 'PARISH_TURNSTILE_SITE_KEY' ) ); ?>></label>
					<label class="parish-office-field"><span><?php esc_html_e( 'Secret key', 'parish-core' ); ?></span><input type="password" name="turnstile_secret" maxlength="255" autocomplete="new-password" <?php disabled( defined( 'PARISH_TURNSTILE_SECRET_KEY' ) ); ?> placeholder="<?php echo esc_attr( $keys['secret'] ? __( 'A key is configured', 'parish-core' ) : __( 'Enter the widget secret', 'parish-core' ) ); ?>"></label>
					<?php if ( $keys['secret'] && ! defined( 'PARISH_TURNSTILE_SECRET_KEY' ) ) : ?>
						<label><input name="turnstile_clear" type="checkbox" value="1"> <?php esc_html_e( 'Remove the saved secret key', 'parish-core' ); ?></label>
					<?php endif; ?>
				</section>
			</div>
			<p><button class="button button-primary"><?php esc_html_e( 'Save Office Settings', 'parish-core' ); ?></button></p>
		</form>
		<?php
	}

	public static function save_settings(): void {
		self::require_post( 'parish_office_settings' );
		$input = is_array( $_POST['stationery'] ?? null ) ? wp_unslash( $_POST['stationery'] ) : array();
		$stationery = Parish_Certificate_Document::stationery();
		foreach ( $stationery as $key => $previous ) {
			if ( is_string( $input[ $key ] ?? null ) ) {
				$stationery[ $key ] = 'footer' === $key
					? mb_substr( sanitize_textarea_field( $input[ $key ] ), 0, 500 )
					: mb_substr( sanitize_text_field( $input[ $key ] ), 0, 160 );
			}
		}
		update_option( Parish_Forms_And_Certs::DESIGN, $stationery, false );

		$keys = (array) get_option( Parish_Forms_And_Certs::KEYS, array() );
		if ( ! defined( 'PARISH_TURNSTILE_SITE_KEY' ) && is_string( $_POST['turnstile_site'] ?? null ) ) {
			$keys['site'] = mb_substr( sanitize_text_field( wp_unslash( $_POST['turnstile_site'] ) ), 0, 255 );
		}
		if ( ! defined( 'PARISH_TURNSTILE_SECRET_KEY' ) ) {
			$secret = sanitize_text_field( wp_unslash( $_POST['turnstile_secret'] ?? '' ) );
			if ( isset( $_POST['turnstile_clear'] ) ) {
				$keys['secret'] = '';
			} elseif ( '' !== $secret ) {
				$keys['secret'] = mb_substr( $secret, 0, 255 );
			}
		}
		update_option( Parish_Forms_And_Certs::KEYS, $keys, false );
		wp_safe_redirect( self::page_url( array( 'stationery' => 1, 'saved' => 1 ) ) );
		exit;
	}

	public static function issue_certificate(): void {
		$id = self::id( $_POST['template'] ?? null );
		self::require_post( 'parish_office_issue_' . $id );
		$template = self::valid_template( $id );
		$fields = Parish_Forms_And_Certs::fields( $id );
		$values = Parish_Forms_And_Certs::validate_values( $fields, wp_unslash( $_POST['fields'] ?? array() ) );
		if ( is_wp_error( $values ) ) {
			wp_die( esc_html( $values->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$document = Parish_Certificate_Document::build( $template, $fields, $values );
		if ( is_wp_error( $document ) ) {
			wp_die( esc_html( $document->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$entry = Parish_Forms_And_Certs::store_entry( $template->post_title, $document );
		if ( is_wp_error( $entry ) || ! $entry ) {
			wp_die( esc_html__( 'The certificate could not be saved.', 'parish-core' ), '', array( 'response' => 500, 'back_link' => true ) );
		}
		wp_safe_redirect( self::page_url( array( 'entry' => $entry ) ) );
		exit;
	}

	public static function serve_pdf(): void {
		self::require_admin();
		$id = self::id( $_GET['id'] ?? null );
		$mode = sanitize_key( $_GET['mode'] ?? '' );
		check_admin_referer( 'parish_office_pdf_' . $mode . '_' . $id );
		if ( ! in_array( $mode, array( 'preview', 'print', 'download' ), true ) ) {
			wp_die( esc_html__( 'Unknown PDF action.', 'parish-core' ), '', array( 'response' => 400 ) );
		}
		if ( 'preview' === $mode ) {
			$template = self::valid_template( $id );
			$document = Parish_Certificate_Document::build( $template, Parish_Forms_And_Certs::fields( $id ), array(), true );
		} else {
			$document = self::get_entry( $id, 'certificate' );
		}
		$result = Parish_Certificate_Document::pdf( $document );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500, 'back_link' => true ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );
		$disposition = 'download' === $mode ? 'attachment' : 'inline';
		header( 'Content-Disposition: ' . $disposition . '; filename="parish-certificate-' . $id . '.pdf"' );
		echo $result;
		exit;
	}

	public static function send_certificate(): void {
		$id = self::id( $_POST['entry'] ?? null );
		self::require_post( 'parish_office_email_' . $id );
		$entry = self::get_entry( $id, 'certificate' );
		$recipient = is_string( $_POST['recipient'] ?? null ) ? trim( wp_unslash( $_POST['recipient'] ) ) : '';
		if ( strlen( $recipient ) > 254 || ! is_email( $recipient ) ) {
			wp_die( esc_html__( 'Enter one valid recipient email address.', 'parish-core' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$sent = Parish_Certificate_Document::email( $entry, $recipient );
		if ( is_wp_error( $sent ) || ! $sent ) {
			$message = is_wp_error( $sent ) ? $sent->get_error_message() : __( 'WordPress could not send the certificate email.', 'parish-core' );
			wp_die( esc_html( $message ), '', array( 'response' => 500, 'back_link' => true ) );
		}
		wp_safe_redirect( self::page_url( array( 'entry' => $id, 'email_sent' => 1 ) ) );
		exit;
	}

	public static function entry_edit_link( string $link, int $id, string $context ): string {
		if ( Parish_Forms_And_Certs::ENTRY !== get_post_type( $id ) ) {
			return $link;
		}
		$url = self::page_url( array( 'entry' => $id ) );
		return 'display' === $context ? esc_url( $url ) : $url;
	}

	public static function row_actions( array $actions, WP_Post $post ): array {
		if ( ! Parish_Forms_And_Certs::can_manage() || 'trash' === $post->post_status ) {
			return $actions;
		}
		if ( Parish_Forms_And_Certs::CERT === $post->post_type ) {
			$actions['parish_issue'] = sprintf( '<a href="%s">%s</a>', esc_url( self::page_url( array( 'certificate' => $post->ID ) ) ), esc_html__( 'Issue Certificate', 'parish-core' ) );
		}
		if ( Parish_Forms_And_Certs::ENTRY === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
			$actions['edit'] = sprintf( '<a href="%s">%s</a>', esc_url( self::page_url( array( 'entry' => $post->ID ) ) ), esc_html__( 'Open Office Entry', 'parish-core' ) );
		}
		return $actions;
	}

	public static function editor_assets(): void {
		$post = get_post();
		if ( ! $post || ! in_array( $post->post_type, array( Parish_Forms_And_Certs::FORM, Parish_Forms_And_Certs::CERT ), true ) || ! Parish_Forms_And_Certs::can_manage() ) {
			return;
		}
		$handle = 'parish-office-editor';
		wp_enqueue_script( $handle, PARISH_CORE_URL . 'assets/js/parish-office-editor.js', array( 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins' ), PARISH_CORE_VERSION, true );
		wp_set_script_translations( $handle, 'parish-core' );
		wp_add_inline_script( $handle, 'window.parishOfficeEditor = ' . wp_json_encode( array(
			'fieldsKey' => Parish_Forms_And_Certs::FIELDS,
			'paperKey'  => Parish_Forms_And_Certs::PAPER,
			'certificate' => Parish_Forms_And_Certs::CERT === $post->post_type,
			'previewUrl' => self::pdf_url( $post->ID, 'preview' ),
			'shortcode' => '[parish_form id="' . $post->ID . '"]',
		), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}

	public static function editor_blocks( $allowed, WP_Block_Editor_Context $context ) {
		if ( ! isset( $context->post ) || ! in_array( $context->post->post_type, array( Parish_Forms_And_Certs::CERT, Parish_Forms_And_Certs::FORM ), true ) ) {
			return $allowed;
		}
		$compatible = array( 'core/paragraph', 'core/heading', 'core/group', 'core/columns', 'core/column', 'core/list', 'core/list-item', 'core/separator', 'core/spacer', 'core/table', 'core/quote' );
		return is_array( $allowed ) ? array_values( array_intersect( $allowed, $compatible ) ) : ( false === $allowed ? false : $compatible );
	}

	public static function create_starter(): void {
		self::require_post( 'parish_office_starter' );
		$key = sanitize_key( $_POST['starter'] ?? '' );
		$starter = self::starters()[ $key ] ?? null;
		if ( ! $starter ) {
			wp_die( esc_html__( 'Choose a parish starter template.', 'parish-core' ), '', array( 'response' => 400 ) );
		}
		$blocks = array();
		foreach ( $starter['paragraphs'] as $line ) {
			$blocks[] = '<!-- wp:paragraph --><p>' . esc_html( $line ) . '</p><!-- /wp:paragraph -->';
		}
		$fields = array();
		foreach ( $starter['fields'] as $field_key => $definition ) {
			$fields[] = array( 'key' => $field_key, 'label' => $definition[0], 'type' => $definition[1] ?? 'text', 'required' => $definition[2] ?? true );
		}
		$is_cert = isset( $starter['paper'] );
		$meta = array( Parish_Forms_And_Certs::FIELDS => $fields );
		if ( $is_cert ) {
			$meta[ Parish_Forms_And_Certs::PAPER ] = $starter['paper'];
		}
		$id = wp_insert_post( wp_slash( array(
			'post_type'    => $is_cert ? Parish_Forms_And_Certs::CERT : Parish_Forms_And_Certs::FORM,
			'post_status'  => 'draft',
			'post_title'   => $starter['title'],
			'post_content' => implode( "\n\n", $blocks ),
			'meta_input'   => $meta,
		) ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			wp_die( esc_html__( 'The template draft could not be created.', 'parish-core' ), '', array( 'response' => 500 ) );
		}
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
		exit;
	}

	private static function starters(): array {
		return require __DIR__ . '/starters.php';
	}
}
