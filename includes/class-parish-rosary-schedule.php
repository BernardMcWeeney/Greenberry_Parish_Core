<?php
/**
 * Rosary schedules from the authenticated Catholic Readings API.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Parish_Rosary_Schedule {
	/** Get today's mystery set, or no selection when current API data is unavailable. */
	public static function get_todays_mystery_set(): string {
		$data = Parish_Readings::instance()->get_reading( 'liturgy_day' );
		return strtolower( $data['rosary-series'] ?? '' );
	}

	/** Preserve the schedule shape consumed by existing integrations. */
	public static function get_week_schedule(): array {
		$data     = Parish_Readings::instance()->get_reading( 'liturgy_week' );
		$schedule = array();
		foreach ( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ) as $day ) {
			$series = $data['rosary-week'][ $day ] ?? '';
			if ( '' === $series ) {
				continue;
			}
			$set = strtolower( $series );
			$schedule[ strtolower( $day ) ] = array(
				'mystery_set' => $set,
				'data'        => Parish_Rosary_Data::get_mystery_set( $set ),
			);
		}
		return $schedule;
	}

	/** Get a mystery set for a specific date from the Catholic API. */
	public static function get_mystery_set_for_date( string $date ): string {
		$data = Parish_Readings::instance()->get_liturgy_day_for_date( $date );
		return strtolower( $data['rosary-series'] ?? '' );
	}

	/** Select a day from the API's current weekly schedule for shortcode previews. */
	public static function get_mystery_set_for_day( string $day ): string {
		$day = strtolower( $day );
		$map = array( 'mon' => 'monday', 'tue' => 'tuesday', 'wed' => 'wednesday', 'thu' => 'thursday', 'fri' => 'friday', 'sat' => 'saturday', 'sun' => 'sunday' );
		$day = $map[ $day ] ?? $day;
		$schedule = self::get_week_schedule();
		return $schedule[ $day ]['mystery_set'] ?? '';
	}
}
