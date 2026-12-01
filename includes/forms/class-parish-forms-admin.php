<?php
/**
 * Private certificate screens for parish staff.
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
		add_action( 'admin_notices', array( self::class, 'native_navigation' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'native_assets' ) );
		add_filter( 'parent_file', array( self::class, 'parent_menu' ) );
		add_filter( 'submenu_file', array( self::class, 'submenu_item' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
		add_filter( 'allowed_block_types_all', array( self::class, 'editor_blocks' ), 10, 2 );
		add_filter( 'get_edit_post_link', array( self::class, 'entry_edit_link' ), 10, 3 );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_parish_office_starter', array( self::class, 'create_starter' ) );
		add_action( 'admin_post_parish_office_issue', array( self::class, 'issue_certificate' ) );
		add_action( 'admin_post_parish_office_pdf', array( self::class, 'serve_pdf' ) );
		add_action( 'admin_init', array( self::class, 'ensure_starters' ) );
		add_action( 'pre_get_posts', array( self::class, 'certificate_archive' ) );
		add_action( 'admin_post_parish_office_email', array( self::class, 'email_certificate' ) );
		add_action( 'admin_post_parish_office_settings', array( self::class, 'save_settings' ) );
	}

	public static function add_menu(): void {
		$capability = Parish_Forms_And_Certs::CAPABILITY;
		if ( ! current_user_can( 'edit_posts' ) && Parish_Forms_And_Certs::can_manage() ) {
			// Preserve a Parish entry for custom staff roles without the standard posts menu.
			remove_menu_page( 'parish-core' );
			add_menu_page( __( 'Parish', 'parish-core' ), __( 'Parish', 'parish-core' ), Parish_Forms_And_Certs::CAPABILITY, 'parish-core', array( self::class, 'render_page' ), 'dashicons-location-alt', 3 );
		}
		$hook = add_submenu_page( 'parish-core', __( 'Certificates', 'parish-core' ), __( 'Certificates', 'parish-core' ), $capability, self::PAGE, array( self::class, 'render_page' ) );
		// Preserve native WordPress page registration and permissions without extra menu items.
		foreach ( array(
			'edit.php?post_type=' . Parish_Forms_And_Certs::CERT => __( 'Certificate Templates', 'parish-core' ),
			'edit.php?post_type=' . Parish_Forms_And_Certs::ENTRY => __( 'Issued Certificates', 'parish-core' ),
			'post-new.php?post_type=' . Parish_Forms_And_Certs::CERT => __( 'Add Certificate Template', 'parish-core' ),
		) as $slug => $title ) {
			add_submenu_page( 'parish-certificate-pages', $title, $title, Parish_Forms_And_Certs::CAPABILITY, $slug );
		}

		if ( $hook ) {
			add_action( 'load-' . $hook, static function (): void {
				nocache_headers();
				wp_enqueue_style( 'parish-office-forms', PARISH_CORE_URL . 'assets/css/parish-office-forms.css', array(), PARISH_CORE_VERSION );
			} );
		}
	}

	/** Shared navigation lives inside certificate screens, not in the WordPress menu. */
	private static function navigation(): void {
		$links = array();
		if ( Parish_Forms_And_Certs::can_manage() ) {
			$links = array(
				self::page_url() => __( 'Create certificate', 'parish-core' ),
				admin_url( 'edit.php?post_type=' . Parish_Forms_And_Certs::CERT ) => __( 'Templates', 'parish-core' ),
				admin_url( 'edit.php?post_type=' . Parish_Forms_And_Certs::ENTRY ) => __( 'Issued certificates', 'parish-core' ),
				self::page_url( array( 'tab' => 'settings' ) ) => __( 'Settings', 'parish-core' ),
			);
		}

		echo '<nav class="parish-office-nav" aria-label="' . esc_attr__( 'Certificate navigation', 'parish-core' ) . '">';
		$screen = get_current_screen();
		$active = isset( $_GET['stationery'] ) || 'settings' === ( $_GET['tab'] ?? '' ) ? __( 'Settings', 'parish-core' ) : ( self::is_native_screen() ? ( Parish_Forms_And_Certs::CERT === $screen->post_type ? __( 'Templates', 'parish-core' ) : __( 'Issued certificates', 'parish-core' ) ) : __( 'Create certificate', 'parish-core' ) );
		foreach ( $links as $url => $label ) {
			echo '<a class="parish-office-tab"' . ( $active === $label ? ' aria-current="page"' : '' ) . ' href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
		}

		echo '</nav>';
	}

	private static function is_native_screen(): bool {
		$screen = get_current_screen();
		return $screen && in_array( $screen->post_type, array( Parish_Forms_And_Certs::CERT, Parish_Forms_And_Certs::ENTRY ), true );
	}

	public static function native_assets(): void {
		if ( self::is_native_screen() && Parish_Forms_And_Certs::can_manage() ) {
			wp_enqueue_style( 'parish-office-forms', PARISH_CORE_URL . 'assets/css/parish-office-forms.css', array(), PARISH_CORE_VERSION );
		}
	}

	public static function native_navigation(): void {
		if ( self::is_native_screen() && Parish_Forms_And_Certs::can_manage() ) {
			self::navigation();
		}
	}

	public static function parent_menu( $parent ) {
		return self::is_native_screen() ? 'parish-core' : $parent;
	}

	public static function submenu_item( $submenu ) {
		return self::is_native_screen() ? self::PAGE : $submenu;
	}

	private static function page_url( array $args = array() ): string {
		return add_query_arg( $args + array( 'page' => self::PAGE ), admin_url( 'admin.php' ) );
	}

	private static function id( $id ): int {
		return filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ?: 0;
	}

	private static function require_admin(): void {
		if ( ! Parish_Forms_And_Certs::can_manage() ) {
			wp_die( esc_html__( 'Certificate access requires an administrator, editor or contributor account.', 'parish-core' ), '', array( 'response' => 403 ) );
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
			wp_die( esc_html__( 'Certificate not found.', 'parish-core' ), '', array( 'response' => 404 ) );
		}
		return $entry;
	}

	public static function render_page(): void {
		self::require_admin();
		$entry_id = self::id( $_GET['entry'] ?? null );
		$template_id = self::id( $_GET['certificate'] ?? null );
		$settings = isset( $_GET['stationery'] ) || 'settings' === ( $_GET['tab'] ?? '' );
		?>
		<div class="wrap parish-office">
			<h1><?php esc_html_e( 'Certificates', 'parish-core' ); ?></h1>
			<p class="description parish-office-intro"><?php esc_html_e( 'Create, email and manage parish certificates.', 'parish-core' ); ?></p>
			<?php self::navigation(); ?>
			<?php if ( isset( $_GET['emailed_deleted'] ) ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'The email was accepted by WordPress and the site copy was permanently deleted.', 'parish-core' ); ?></p></div><?php endif; ?>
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
			'post_type' => Parish_Forms_And_Certs::CERT, 'post_status' => array( 'draft', 'publish', 'private' ),
			'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC',
		) );
		$recent = get_posts( array(
			'post_type' => Parish_Forms_And_Certs::ENTRY, 'post_status' => 'private', 'posts_per_page' => 10,
			'meta_key' => '_parish_certificate_record', 'meta_value' => '1',
		) );
		?>
		<p class="description"><?php esc_html_e( 'Choose a certificate below to begin. You can review delivery preferences in Settings.', 'parish-core' ); ?></p>

		<div class="parish-office-grid">
			<?php foreach ( $templates as $template ) : ?>
				<section class="parish-office-card">
					<h2><?php echo esc_html( $template->post_title ); ?></h2>
					<p class="parish-office-actions">
						<a class="button button-primary" href="<?php echo esc_url( self::page_url( array( 'certificate' => $template->ID ) ) ); ?>"><?php esc_html_e( 'Create certificate', 'parish-core' ); ?></a>
						<a class="button" href="<?php echo esc_url( get_edit_post_link( $template->ID, 'raw' ) ); ?>"><?php esc_html_e( 'Edit template', 'parish-core' ); ?></a>
					</p>
				</section>
			<?php endforeach; ?>
		</div>
		<section class="parish-office-card parish-office-section">
			<h2><?php esc_html_e( 'Recently issued certificates', 'parish-core' ); ?></h2>
			<?php if ( $recent ) : ?>
				<ul><?php foreach ( $recent as $post ) : ?>
					<li><a href="<?php echo esc_url( self::page_url( array( 'entry' => $post->ID ) ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a> <span class="description"><?php echo esc_html( get_the_date( '', $post ) ); ?></span></li>
				<?php endforeach; ?></ul>
			<?php else : ?>
				<p><?php esc_html_e( 'Your certificates will appear here after you create them.', 'parish-core' ); ?></p>
			<?php endif; ?>
		</section>
		<details class="parish-office-section"><summary><?php esc_html_e( 'Add another template', 'parish-core' ); ?></summary>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . Parish_Forms_And_Certs::CERT ) ); ?>"><?php esc_html_e( 'Create a blank template', 'parish-core' ); ?></a></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="parish_office_starter">
				<?php wp_nonce_field( 'parish_office_starter' ); ?>
				<label for="parish-office-starter"><?php esc_html_e( 'Copy an original starter', 'parish-core' ); ?></label>
				<select id="parish-office-starter" name="starter">
					<?php foreach ( self::starters() as $key => $starter ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $starter['title'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button"><?php esc_html_e( 'Create editable copy', 'parish-core' ); ?></button>
			</form>
		</details>
		<?php
	}

	private static function render_issue_form( WP_Post $template ): void {
		$fields = Parish_Forms_And_Certs::fields( $template->ID );
		$values = array();
		$copy = self::id( $_GET['copy'] ?? null );
		if ( $copy ) {
			$previous = self::get_entry( $copy, 'certificate' );
			if ( ( $previous['template_id'] ?? 0 ) === $template->ID ) {
				$values = $previous['values'] ?? array();
				$values['issued_on'] = current_time( 'Y-m-d' );
			}
		}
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
					<p class="description"><?php esc_html_e( 'Check the details against the parish register before creating the certificate. Optional fields may be left blank.', 'parish-core' ); ?></p>
					<?php Parish_Forms_And_Certs::render_fields( $fields, $values ); ?>
					<?php $delivery = Parish_Certificate_Delivery::settings(); ?>
					<label class="parish-office-toggle"><input type="checkbox" name="email_office" value="1" <?php checked( $delivery['email_enabled'] ); ?> <?php echo $delivery['delete_after_email'] ? 'required' : ''; ?>>
						<span><?php esc_html_e( 'Email a PDF to the parish office', 'parish-core' ); ?></span></label>
					<?php if ( $delivery['delete_after_email'] ) : ?><p class="description"><?php esc_html_e( 'Delete-after-email is enabled: the issued record is removed after WordPress accepts the email. Printing and downloading from this site will no longer be available.', 'parish-core' ); ?></p><?php endif; ?>

					<button class="button button-primary"><?php esc_html_e( 'Create certificate', 'parish-core' ); ?></button>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'Add fields in the template editor before issuing a certificate.', 'parish-core' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function render_entry( int $id ): void {
		$entry = self::get_entry( $id, 'certificate' );
		$email_status = get_post_meta( $id, '_parish_certificate_email', true );
		?>
		<section class="parish-office-card parish-office-narrow">
			<h2><?php echo esc_html( get_the_title( $id ) ); ?></h2>
			<?php if ( 'failed' === $email_status ) : ?><div class="notice notice-error inline"><p><?php esc_html_e( 'The email could not be sent. The certificate has been kept. Check the office email in Settings and your WordPress mail configuration, then retry.', 'parish-core' ); ?></p></div><?php endif; ?>
			<?php if ( 'sent' === $email_status ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'WordPress accepted the certificate email for delivery to the parish office.', 'parish-core' ); ?></p></div><?php endif; ?>
			<?php if ( 'sent' !== $email_status || Parish_Certificate_Delivery::settings()['delete_after_email'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="parish_office_email"><input type="hidden" name="entry" value="<?php echo esc_attr( $id ); ?>">
					<?php wp_nonce_field( 'parish_office_email_' . $id ); ?><button class="button"><?php echo esc_html( Parish_Certificate_Delivery::settings()['delete_after_email'] ? __( 'Email and delete site copy', 'parish-core' ) : __( 'Email to parish office', 'parish-core' ) ); ?></button></form>
			<?php endif; ?>

			<p><?php esc_html_e( 'The certificate is saved privately. Open the PDF, check the details and print it for signature and the parish seal.', 'parish-core' ); ?></p>
			<p class="parish-office-actions">
				<a class="button button-primary" href="<?php echo esc_url( self::pdf_url( $id, 'print' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open PDF to print', 'parish-core' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::pdf_url( $id, 'download' ) ); ?>"><?php esc_html_e( 'Download PDF', 'parish-core' ); ?></a>
			</p>
			<?php if ( ! empty( $entry['fields'] ) && isset( $entry['values'] ) ) : ?>
				<dl class="parish-office-submission">
					<?php foreach ( $entry['fields'] as $field ) : ?>
						<dt><?php echo esc_html( $field['label'] ); ?></dt>
						<dd><?php echo nl2br( esc_html( $entry['values'][ $field['key'] ] ?? '' ), false ); ?></dd>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
			<?php if ( ! empty( $entry['template_id'] ) && Parish_Forms_And_Certs::get_definition( (int) $entry['template_id'], Parish_Forms_And_Certs::CERT ) ) : ?>
				<p><a href="<?php echo esc_url( self::page_url( array( 'certificate' => $entry['template_id'], 'copy' => $id ) ) ); ?>"><?php esc_html_e( 'Create a corrected copy', 'parish-core' ); ?></a></p>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Create another certificate', 'parish-core' ); ?></a></p>
		</section>
		<?php
	}

	private static function render_settings(): void {
		$stationery = Parish_Certificate_Document::stationery();
		$delivery = Parish_Certificate_Delivery::settings();
		$labels = array(
			'header'    => __( 'Parish heading', 'parish-core' ),
			'subtitle'  => __( 'Diocese or subtitle', 'parish-core' ),
			'footer'    => __( 'Footer or parish office address', 'parish-core' ),
			'signature' => __( 'Signature line label', 'parish-core' ),
			'seal'      => __( 'Seal box label', 'parish-core' ),
		);
		?>
		<?php if ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Certificate settings saved.', 'parish-core' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="parish_office_settings">
			<?php wp_nonce_field( 'parish_office_settings' ); ?>
			<div class="parish-office-grid">
				<section class="parish-office-card">
					<h2><?php esc_html_e( 'Email and retention', 'parish-core' ); ?></h2>
					<label class="parish-office-field"><span><?php esc_html_e( 'Parish office email', 'parish-core' ); ?></span><input type="email" name="office_email" value="<?php echo esc_attr( $delivery['office_email'] ); ?>"></label>
					<label class="parish-office-toggle"><input type="checkbox" name="email_enabled" value="1" <?php checked( $delivery['email_enabled'] ); ?>><span><?php esc_html_e( 'Email generated certificates to the parish office by default', 'parish-core' ); ?></span></label>
					<label class="parish-office-toggle"><input type="checkbox" name="delete_after_email" value="1" <?php checked( $delivery['delete_after_email'] ); ?>><span><?php esc_html_e( 'Delete site copy after emailing', 'parish-core' ); ?></span></label>
					<p class="description"><?php esc_html_e( 'Applies to newly emailed certificates, without bulk-deleting existing records. After WordPress accepts an email, the issued record and its fields are permanently deleted and the temporary PDF is removed. If sending fails, the record stays available for retry. This does not delete mailbox copies, mail logs or hosting backups, or guarantee inbox delivery.', 'parish-core' ); ?></p>
					<p class="description"><?php esc_html_e( 'The site logo is used on new certificates. Set a WordPress site logo or Parish logo to include it on the PDF.', 'parish-core' ); ?></p>
				</section>
			</div>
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
			</div>
			<p><button class="button button-primary"><?php esc_html_e( 'Save certificate settings', 'parish-core' ); ?></button></p>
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
		$email_enabled = ! empty( $_POST['email_enabled'] );
		$delete_after = ! empty( $_POST['delete_after_email'] );
		$email = sanitize_email( is_string( $_POST['office_email'] ?? null ) ? wp_unslash( $_POST['office_email'] ) : '' );
		if ( ( $email_enabled && ! is_email( $email ) ) || ( $delete_after && ! $email_enabled ) ) {
			wp_die( esc_html__( 'Enter a valid office email and keep emailing enabled when delete-after-email is selected.', 'parish-core' ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		update_option( Parish_Forms_And_Certs::DELIVERY, array( 'email_enabled' => $email_enabled, 'office_email' => $email, 'delete_after_email' => $delete_after ), false );
		update_option( Parish_Forms_And_Certs::DESIGN, $stationery, false );

		wp_safe_redirect( self::page_url( array( 'tab' => 'settings', 'saved' => 1 ) ) );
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
		$subject = $values['full_name'] ?? trim( ( $values['first_spouse'] ?? '' ) . ' & ' . ( $values['second_spouse'] ?? '' ), ' &' );
		$result = Parish_Certificate_Delivery::issue( $template->post_title . ( $subject ? ' - ' . $subject : '' ), $document, ! empty( $_POST['email_office'] ) );
		self::delivery_redirect( $result );
	}

	public static function email_certificate(): void {
		$id = self::id( $_POST['entry'] ?? null );
		self::require_post( 'parish_office_email_' . $id );
		self::delivery_redirect( Parish_Certificate_Delivery::send( $id ) );
	}

	private static function delivery_redirect( array|WP_Error $result ): void {
		if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) ); }
		wp_safe_redirect( self::page_url( $result['deleted'] ? array( 'emailed_deleted' => 1 ) : array( 'entry' => $result['id'] ) ) );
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

	/** Hide retired public submissions while preserving historical certificates. */
	public static function certificate_archive( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || Parish_Forms_And_Certs::ENTRY !== $query->get( 'post_type' ) ) {
			return;
		}
		$certificate = array( 'key' => '_parish_office_entry', 'value' => '"kind";s:11:"certificate"', 'compare' => 'LIKE' );
		$meta = $query->get( 'meta_query' );
		$query->set( 'meta_query', $meta ? array( 'relation' => 'AND', $meta, $certificate ) : array( $certificate ) );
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
			$actions['edit'] = sprintf( '<a href="%s">%s</a>', esc_url( self::page_url( array( 'entry' => $post->ID ) ) ), esc_html__( 'Open Certificate', 'parish-core' ) );
		}
		return $actions;
	}

	public static function editor_assets(): void {
		$post = get_post();
		if ( ! $post || Parish_Forms_And_Certs::CERT !== $post->post_type || ! Parish_Forms_And_Certs::can_manage() ) {
			return;
		}
		$handle = 'parish-office-editor';
		wp_enqueue_script( $handle, PARISH_CORE_URL . 'assets/js/parish-office-editor.js', array( 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins' ), PARISH_CORE_VERSION, true );
		wp_set_script_translations( $handle, 'parish-core' );
		wp_add_inline_script( $handle, 'window.parishOfficeEditor = ' . wp_json_encode( array(
			'fieldsKey' => Parish_Forms_And_Certs::FIELDS,
			'paperKey'  => Parish_Forms_And_Certs::PAPER,
			'signoffKey' => Parish_Forms_And_Certs::SIGNOFF,
			'officeUrl' => self::page_url(),
			'previewUrl' => self::pdf_url( $post->ID, 'preview' ),
		), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}

	public static function editor_blocks( $allowed, WP_Block_Editor_Context $context ) {
		if ( ! isset( $context->post ) || Parish_Forms_And_Certs::CERT !== $context->post->post_type ) {
			return $allowed;
		}
		$compatible = array( 'core/paragraph', 'core/heading', 'core/group', 'core/columns', 'core/column', 'core/list', 'core/list-item', 'core/separator', 'core/spacer', 'core/table', 'core/quote' );
		return is_array( $allowed ) ? array_values( array_intersect( $allowed, $compatible ) ) : ( false === $allowed ? false : $compatible );
	}

	public static function ensure_starters(): void {
		if ( ! Parish_Forms_And_Certs::can_manage() || get_option( 'parish_certificate_starters_installed' ) ) {
			return;
		}
		foreach ( self::starters() as $key => $starter ) {
			$existing = get_posts( array( 'post_type' => Parish_Forms_And_Certs::CERT, 'post_status' => array( 'draft', 'publish', 'private', 'trash' ), 'meta_key' => '_parish_certificate_starter', 'meta_value' => $key, 'posts_per_page' => 1, 'fields' => 'ids' ) );
			if ( ! $existing && is_wp_error( self::insert_starter( $key ) ) ) {
				return;
			}
		}
		update_option( 'parish_certificate_starters_installed', true, false );
	}

	public static function insert_starter( string $key ): int|WP_Error {
		$starter = self::starters()[ $key ] ?? null;
		if ( ! $starter ) {
			return new WP_Error( 'parish_invalid_starter', __( 'Choose a certificate starter.', 'parish-core' ) );
		}
		$fields = array();
		foreach ( $starter['fields'] as $field_key => $definition ) {
			$fields[] = array( 'key' => $field_key, 'label' => $definition[0], 'type' => $definition[1] ?? 'text', 'required' => $definition[2] ?? true );
		}
		return wp_insert_post( wp_slash( array(
			'post_type' => Parish_Forms_And_Certs::CERT, 'post_status' => 'publish',
			'post_title' => $starter['title'], 'post_content' => $starter['content'],
			'meta_input' => array(
				Parish_Forms_And_Certs::FIELDS => $fields,
				Parish_Forms_And_Certs::PAPER => $starter['paper'],
				Parish_Forms_And_Certs::SIGNOFF => $starter['signoff'] ?? true,
				'_parish_certificate_starter' => $key,
			),
		) ), true );
	}

	public static function create_starter(): void {
		self::require_post( 'parish_office_starter' );
		$key = is_string( $_POST['starter'] ?? null ) ? sanitize_key( wp_unslash( $_POST['starter'] ) ) : '';
		$id = self::insert_starter( $key );
		if ( is_wp_error( $id ) || ! $id ) {
			wp_die( esc_html__( 'The template could not be created.', 'parish-core' ), '', array( 'response' => 400 ) );
		}
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
		exit;
	}

	private static function starters(): array {
		return require __DIR__ . '/starters.php';
	}
}
