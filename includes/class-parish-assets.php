<?php
/**
 * Assets - Scripts and Styles.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parish_Assets class.
 */
class Parish_Assets {

	/**
	 * Singleton instance.
	 *
	 * @var Parish_Assets|null
	 */
	private static ?Parish_Assets $instance = null;

	/**
	 * Get singleton instance.
	 */
	public static function instance(): Parish_Assets {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// Admin assets.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// Front-end assets.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_front_assets' ) );
	}

	/**
	 * Enqueue admin assets for Parish Core pages.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( string $hook ): void {
		// Only load on Parish Core pages.
		if ( ! $this->is_parish_page( $hook ) ) {
			return;
		}

		// WordPress script dependencies for the shared utils file.
		$deps = array(
			'wp-element',
			'wp-components',
			'wp-api-fetch',
			'wp-i18n',
			'wp-date',
		);

		/**
		 * 1) Shared utilities (creates window.ParishCoreAdmin and uses window.parishCore)
		 */
		wp_enqueue_script(
			'parish-admin-utils',
			PARISH_CORE_URL . 'assets/js/parish-core-admin-utils.js',
			$deps,
			PARISH_CORE_VERSION,
			true
		);

		// Localized data for the app (attached to the utils handle so it's available before modules run).
		wp_localize_script(
			'parish-admin-utils',
			'parishCore',
			array(
				'apiUrl'   => rest_url( 'parish/v1/' ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'adminUrl' => admin_url(),
				'siteUrl'  => home_url(),
				'page'     => $this->get_current_page( $hook ),
				'isAdmin'  => current_user_can( 'manage_options' ),
				'version'  => PARISH_CORE_VERSION,
			)
		);

		// The router renders a single screen; load only that screen's component.
		$page = $this->get_current_page( $hook );
		$modules = array(
			'dashboard' => 'dashboard', 'about' => 'about', 'events' => 'events',
			'slider' => 'slider', 'mass-times' => 'mass-times',
			'readings' => 'readings', 'settings' => 'settings',
		);
		$dependencies = array( 'parish-admin-utils' );
		if ( isset( $modules[ $page ] ) ) {
			$module = $modules[ $page ];
			$handle = 'parish-admin-' . $module;
			wp_enqueue_script( $handle, PARISH_CORE_URL . 'assets/js/parish-core-admin-' . $module . '.js', array( 'parish-admin-utils' ), PARISH_CORE_VERSION, true );
			$dependencies[] = $handle;
		}
		// Block bindings belong to the block editor and are enqueued there already.
		// App owns the only bootstrap; a second render remounts screens and repeats effects.
		wp_enqueue_script( 'parish-admin-app', PARISH_CORE_URL . 'assets/js/parish-core-admin-app.js', $dependencies, PARISH_CORE_VERSION, true );

		// WordPress components styles.
		wp_enqueue_style( 'wp-components' );

		// Admin CSS.
		wp_enqueue_style(
			'parish-admin',
			PARISH_CORE_URL . 'assets/css/admin.css',
			array( 'wp-components' ),
			PARISH_CORE_VERSION
		);

		// Media uploader for About Parish and Slider pages.
		$media_hooks = array(
			'parish_page_parish-about',
			'parish_page_parish-slider',
			'toplevel_page_parish-about',
			'toplevel_page_parish-slider',
		);

		if ( in_array( $hook, $media_hooks, true ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Check if current admin page is a Parish Core page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	private function is_parish_page( string $hook ): bool {
		$parish_pages = array(
			'toplevel_page_parish-core',
			'toplevel_page_parish-about',
			'toplevel_page_parish-events',
			'toplevel_page_parish-slider',
			'toplevel_page_parish-mass-times',
			'parish_page_parish-about',
			'parish_page_parish-events',
			'parish_page_parish-slider',
			'parish_page_parish-mass-times',
			'parish_page_parish-readings',
			'parish_page_parish-settings',
		);

		return in_array( $hook, $parish_pages, true );
	}

	/**
	 * Get current page identifier for the React app.
	 *
	 * @param string $hook Current admin page hook.
	 */
	private function get_current_page( string $hook ): string {
		$map = array(
			'toplevel_page_parish-core'      => 'dashboard',
			'toplevel_page_parish-about'     => 'about',
			'toplevel_page_parish-events'    => 'events',
			'toplevel_page_parish-slider'    => 'slider',
			'toplevel_page_parish-mass-times' => 'mass-times',
			'parish_page_parish-about'       => 'about',
			'parish_page_parish-events'      => 'events',
			'parish_page_parish-slider'      => 'slider',
			'parish_page_parish-mass-times'  => 'mass-times',
			'parish_page_parish-readings'    => 'readings',
			'parish_page_parish-settings'    => 'settings',
		);

		return $map[ $hook ] ?? 'unknown';
	}

	/**
	 * Enqueue front-end assets.
	 */
	public function enqueue_front_assets(): void {
		// Main front-end styles.
		wp_enqueue_style(
			'parish-front',
			PARISH_CORE_URL . 'assets/css/front.css',
			array(),
			PARISH_CORE_VERSION
		);

		// Slider styles - always load on front page or if shortcode detected.
		global $post;
		$should_load_slider = false;

		if ( is_front_page() || is_home() ) {
			$should_load_slider = true;
		}

		if ( is_a( $post, 'WP_Post' ) ) {
			if ( has_shortcode( $post->post_content, 'parish_slider' ) ) {
				$should_load_slider = true;
			}
			if ( function_exists( 'has_block' ) && has_block( 'parish-core/slider', $post ) ) {
				$should_load_slider = true;
			}
		}

		if ( $should_load_slider ) {
			wp_enqueue_style(
				'parish-slider',
				PARISH_CORE_URL . 'assets/css/slider.css',
				array(),
				PARISH_CORE_VERSION
			);

			wp_enqueue_script(
				'parish-slider',
				PARISH_CORE_URL . 'assets/js/parish-slider.js',
				array(),
				PARISH_CORE_VERSION,
				true
			);
		}

		// Rosary styles - load if rosary shortcodes or blocks detected.
		$should_load_rosary = false;

		if ( is_a( $post, 'WP_Post' ) ) {
			if ( has_shortcode( $post->post_content, 'rosary_today' ) || has_shortcode( $post->post_content, 'rosary_full' ) ) {
				$should_load_rosary = true;
			}
			if ( function_exists( 'has_block' ) && ( has_block( 'parish/rosary-today', $post ) || has_block( 'parish/rosary-full', $post ) ) ) {
				$should_load_rosary = true;
			}
		}

		if ( $should_load_rosary ) {
			wp_enqueue_style(
				'parish-rosary',
				PARISH_CORE_URL . 'assets/css/parish-rosary.css',
				array(),
				PARISH_CORE_VERSION
			);
		}
	}
}
