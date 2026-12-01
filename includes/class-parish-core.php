<?php
/**
 * Main Parish Core class.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parish_Core class - Main plugin controller.
 */
class Parish_Core {

	private static ?Parish_Core $instance = null;

	/**
	 * Cached settings array to prevent repeated database queries.
	 *
	 * @var array|null
	 */
	private static ?array $settings_cache = null;

	public static function instance(): Parish_Core {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->init_components();
	}

	private function init_components(): void {
		// CPT registration (registry-based system).
		if ( class_exists( 'Parish_CPT_Registry' ) ) {
			Parish_CPT_Registry::instance();
		}

		// Meta registration (registry-based system) — replaces Parish_Meta.
		if ( class_exists( 'Parish_Meta_Registry' ) ) {
			Parish_Meta_Registry::instance();
		}

		// Blocks (register dynamic blocks, enqueue editor JS, etc.)
		if ( class_exists( 'Parish_Blocks' ) ) {
			Parish_Blocks::instance();
		}

		// Block Bindings (post-meta editable bindings)
		if ( class_exists( 'Parish_Block_Bindings' ) ) {
			Parish_Block_Bindings::instance();
		}

		if ( Parish_Newsletter_Designer::is_enabled() ) {
			Parish_Newsletter_Designer::register();
		}

		if ( self::is_feature_enabled( 'forms_and_certs' ) ) {
			Parish_Forms_And_Certs::register();
		}

		// Auto-title generation from meta.
		if ( class_exists( 'Parish_Auto_Title' ) ) {
			Parish_Auto_Title::instance();
		}

		if ( class_exists( 'Parish_Slider' ) ) {
			Parish_Slider::instance();
		}

		if ( class_exists( 'Parish_REST_API' ) ) {
			Parish_REST_API::instance();
		}

		if ( class_exists( 'Parish_Admin_UI' ) ) {
			Parish_Admin_UI::instance();
		}

		if ( class_exists( 'Parish_Shortcodes' ) ) {
			Parish_Shortcodes::instance();
		}

		if ( class_exists( 'Parish_Assets' ) ) {
			Parish_Assets::instance();
		}

		if ( class_exists( 'Parish_Admin_Colors' ) ) {
			Parish_Admin_Colors::instance();
		}

		// Readings API module (liturgical features).
		if ( class_exists( 'Parish_Readings' ) && ( self::is_feature_enabled( 'liturgical' ) || self::is_feature_enabled( 'rosary' ) ) ) {
			add_action( 'init', array( 'Parish_Readings', 'instance' ), 0 );
		}

		// Rosary shortcodes.
		if ( class_exists( 'Parish_Rosary_Shortcodes' ) && self::is_feature_enabled( 'rosary' ) ) {
			Parish_Rosary_Shortcodes::register();
		}

		// Rosary blocks.
		if ( class_exists( 'Parish_Rosary_Blocks' ) && self::is_feature_enabled( 'rosary' ) ) {
			Parish_Rosary_Blocks::register();
		}

		// Feast Days integration (liturgical calendar sync).
		if ( class_exists( 'Parish_Feast_Days' ) && self::is_feature_enabled( 'events' ) ) {
			Parish_Feast_Days::instance();
		}

	}

	/**
	 * Get all settings with static caching.
	 * Settings are cached in memory to prevent repeated database queries.
	 *
	 * @return array All settings merged with defaults.
	 */
	public static function get_settings(): array {
		if ( null !== self::$settings_cache ) {
			return self::$settings_cache;
		}

		$defaults = parish_core_get_default_settings();
		$settings = get_option( 'parish_core_settings', array() );
		self::$settings_cache = wp_parse_args( $settings, $defaults );

		return self::$settings_cache;
	}

	/**
	 * Get a single setting value with static caching.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value if not set.
	 * @return mixed Setting value.
	 */
	public static function get_setting( string $key, $default = null ) {
		$settings = self::get_settings();
		return $settings[ $key ] ?? $default;
	}

	/**
	 * Update settings and clear the cache.
	 *
	 * @param array $new_settings Settings to update.
	 * @return bool True on success, false on failure.
	 */
	public static function update_settings( array $new_settings ): bool {
		$current = self::get_settings();
		$merged  = array_merge( $current, $new_settings );
		$result  = update_option( 'parish_core_settings', $merged );

		// Clear the static cache so next call gets fresh data.
		self::$settings_cache = null;

		return $result;
	}

	/**
	 * Clear the settings cache. Call this when settings may have changed externally.
	 *
	 * @return void
	 */
	public static function clear_settings_cache(): void {
		self::$settings_cache = null;
	}

	public static function is_feature_enabled( string $feature ): bool {
		$key = 'enable_' . $feature;
		return (bool) self::get_setting( $key, true );
	}

	public static function get_post_types(): array {
		return array(
			'parish_death_notice',
			'parish_baptism',
			'parish_wedding',
			'parish_church',
			'parish_school',
			'parish_cemetery',
			'parish_group',
			'parish_newsletter',
			'parish_gallery',
			'parish_reflection',
			'parish_prayer',
			'parish_travels',
		);
	}

	public static function get_feature_key( string $post_type ): string {
		$map = array(
			'parish_death_notice' => 'death_notices',
			'parish_baptism'      => 'baptism_notices',
			'parish_wedding'      => 'wedding_notices',
			'parish_church'       => 'churches',
			'parish_school'       => 'schools',
			'parish_cemetery'     => 'cemeteries',
			'parish_group'        => 'groups',
			'parish_newsletter'   => 'newsletters',
			'post'               => 'news',
			'parish_gallery'      => 'gallery',
			'parish_reflection'   => 'reflections',
			'parish_prayer'       => 'prayers',
			'parish_travels'      => 'travels',
		);

		return $map[ $post_type ] ?? '';
	}

	public static function get_modules(): array {
		return array(
			'mass_times' => array(
				'name'        => __( 'Mass Times', 'parish-core' ),
				'description' => __( 'Weekly Mass schedule and special celebrations', 'parish-core' ),
				'icon'        => 'clock',
				'has_page'    => true,
			),
			'rosary' => array(
				'name'        => __( 'Rosary', 'parish-core' ),
				'description' => __( 'Daily rosary mysteries and meditations', 'parish-core' ),
				'icon'        => 'heart',
				'has_page'    => false,
			),
			'events' => array(
				'name'        => __( 'Events Calendar', 'parish-core' ),
				'description' => __( 'Parish events and sacraments', 'parish-core' ),
				'icon'        => 'calendar',
				'has_page'    => true,
			),
			'liturgical' => array(
				'name'        => __( 'Liturgical Calendar', 'parish-core' ),
				'description' => __( 'Catholic readings and feast days', 'parish-core' ),
				'icon'        => 'book',
				'has_page'    => true,
			),
			'admin_colors' => array(
				'name'        => __( 'Admin Colors', 'parish-core' ),
				'description' => __( 'Customize WordPress admin appearance', 'parish-core' ),
				'icon'        => 'admin-appearance',
				'has_page'    => false,
			),
			'newsletter_designer' => array(
				'name'        => __( 'Newsletter Designer', 'parish-core' ),
				'description' => __( 'Design A4 landscape newsletters, print them and save reusable templates.', 'parish-core' ),
				'icon'        => 'media-document',
				'has_page'    => false,
			),
			'forms_and_certs' => array(
				'name'        => __( 'Certificates', 'parish-core' ),
				'description' => __( 'Create and print private parish certificates using editable Gutenberg templates.', 'parish-core' ),
				'icon'        => 'feedback',
				'has_page'    => true,
			),
		);
	}
}
