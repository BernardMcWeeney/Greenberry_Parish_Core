<?php
/**
 * Uninstall Parish Core
 *
 * @package ParishCore
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete options.
delete_option( 'parish_core_settings' );
delete_option( 'parish_readings_autoload_migrated' );
delete_option( 'parish_slider_settings' );
delete_option( 'parish_core_db_version' );
delete_option( 'parish_newsletter_default_template' );
delete_option( 'parish_forms_stationery' );
delete_option( 'parish_forms_turnstile' ); // Legacy public forms setting.
delete_option( 'parish_certificates_priest' ); // Retired priest-only access setting.
delete_option( 'parish_certificate_delivery' );
delete_option( 'parish_certificate_starters_installed' );

// Remove endpoint data, diagnostics, locks, and every per-endpoint cron variant.
$endpoints = array(
	'daily_readings', 'sunday_homily', 'saint_of_the_day', 'next_sunday_reading',
	'next_sunday_reading_irish', 'daily_readings_irish', 'mass_reading_details',
	'feast_day_details', 'liturgy_day', 'liturgy_week', 'rosary_days',
);
foreach ( $endpoints as $endpoint ) {
	foreach ( array( 'content', 'last_fetch', 'last_fetch_timestamp', 'last_attempt', 'last_attempt_timestamp', 'last_error', 'source' ) as $suffix ) {
		delete_option( "{$endpoint}_{$suffix}" );
	}
	delete_option( "parish_readings_{$endpoint}_lock" );
	delete_transient( "{$endpoint}_cache" );
	wp_clear_scheduled_hook( 'parish_refresh_reading', array( $endpoint ) );
	foreach ( array( '', '_0', '_1' ) as $suffix ) {
		wp_clear_scheduled_hook( "parish_fetch_{$endpoint}{$suffix}" );
	}
}
foreach ( array( 'parish_readings_schedule_hash', 'parish_mass_time_lifecycle_last_run', 'parish_schedule_templates', 'parish_schedule_overrides' ) as $option ) {
	delete_option( $option );
}
foreach ( array( 'parish_core_activated', 'parish_sc_reflection', 'parish_sc_reflection_v2', 'parish_sc_churches', 'parish_sc_churches_v2' ) as $transient ) {
	delete_transient( $transient );
}
foreach ( array( 'parish_fetch_readings_cron', 'parish_sync_feast_days', 'parish_cleanup_intentions', 'parish_cleanup_overrides', 'parish_cleanup_mass_times' ) as $hook ) {
	wp_clear_scheduled_hook( $hook );
}

// Optionally delete all parish posts (uncomment if desired).
/*
$post_types = array(
	'parish_death_notice',
	'parish_baptism',
	'parish_wedding',
	'parish_church',
	'parish_school',
	'parish_cemetery',
	'parish_group',
	'parish_newsletter',
	'parish_news',
	'parish_gallery',
	'parish_reflection',
);

foreach ( $post_types as $post_type ) {
	$posts = get_posts( array(
		'post_type'      => $post_type,
		'posts_per_page' => -1,
		'post_status'    => 'any',
		'fields'         => 'ids',
	) );

	foreach ( $posts as $post_id ) {
		wp_delete_post( $post_id, true );
	}
}
*/
