<?php
/**
 * Mass Schedule Block
 *
 * Dynamic Gutenberg block that renders liturgical schedules for a church.
 * Outputs native Gutenberg blocks (columns, paragraphs) with Font Awesome icons.
 * Works inside Query Loops by automatically resolving the current post ID
 * from block context.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mass Schedule Block class.
 */
class Parish_Mass_Schedule_Block {

	/**
	 * Register the block with WordPress.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_block_type(
			'parish/mass-schedule',
			array(
				'api_version'     => 3,
				'editor_script'   => 'parish-core-editor-blocks',
				'render_callback' => array( __CLASS__, 'render' ),
				'uses_context'    => array( 'postType', 'postId' ),
				'attributes'      => array(
					'showIcon'       => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'showLivestream' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'showSpecial'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'eventType'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'iconColor'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'timeColor'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'showAllDays'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
				'supports'        => array(
					'html'     => false,
					'align'    => array( 'wide', 'full' ),
					'spacing'  => array(
						'margin'  => true,
						'padding' => true,
					),
				),
			)
		);
	}

	/**
	 * Render the block on the frontend.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block instance with context.
	 * @return string Rendered HTML.
	 */
	public static function render( array $attributes, string $content, WP_Block $block ): string {
		// Feature check.
		if ( ! Parish_Core::is_feature_enabled( 'mass_times' ) ) {
			return '';
		}

		// Get post ID from block context (Query Loop) or current post.
		$post_id = $block->context['postId'] ?? get_the_ID();

		if ( ! $post_id ) {
			return self::render_placeholder( __( 'No post context available.', 'parish-core' ) );
		}

		// Validate post type - only render on church posts.
		$post_type = get_post_type( $post_id );
		if ( 'parish_church' !== $post_type ) {
			return self::render_placeholder( __( 'This block only works on Church posts.', 'parish-core' ) );
		}

		$church_id       = (int) $post_id;
		$filter_type     = sanitize_text_field( $attributes['eventType'] ?? '' );
		$show_icon       = (bool) ( $attributes['showIcon'] ?? true );
		$show_livestream = (bool) ( $attributes['showLivestream'] ?? true );
		$show_special    = (bool) ( $attributes['showSpecial'] ?? true );
		$show_all_days   = (bool) ( $attributes['showAllDays'] ?? true );
		$icon_color      = sanitize_hex_color( $attributes['iconColor'] ?? '' ) ?: 'var(--wp--preset--color--accent,#609fae)';
		$time_color      = sanitize_hex_color( $attributes['timeColor'] ?? '' ) ?: 'var(--wp--preset--color--accent,#609fae)';

		// Generate 10-day schedule window using the schedule generator.
		$tz        = wp_timezone();
		$today     = new \DateTimeImmutable( 'today', $tz );
		$start     = $today->format( 'Y-m-d' );
		$end_date  = $today->modify( '+9 days' )->format( 'Y-m-d' );

		$filters = array(
			'church_id'   => $church_id,
			'active_only' => true,
		);
		if ( ! empty( $filter_type ) ) {
			$filters['type'] = $filter_type;
		}

		$generator   = Parish_Schedule_Generator::instance();
		$occurrences = $generator->generate( $start, $end_date, $filters );

		// Group occurrences by date.
		$days_data = array();
		foreach ( $occurrences as $occ ) {
			$date = $occ['date'] ?? '';
			if ( ! $date ) {
				continue;
			}
			if ( ! isset( $days_data[ $date ] ) ) {
				$days_data[ $date ] = array();
			}
			$days_data[ $date ][] = array(
				'id'              => $occ['post_id'] ?? 0,
				'title'           => $occ['title'] ?? '',
				'time'            => self::format_time( $occ['time'] ?? '' ),
				'notes'           => $occ['notes'] ?? '',
				'side_note'       => '',
				'is_livestreamed' => $occ['is_livestreamed'] ?? false,
				'livestream_url'  => $occ['livestream_url'] ?? '',
			);
		}

		// Sort events within each day by time.
		foreach ( $days_data as $date => $events ) {
			usort( $days_data[ $date ], function ( $a, $b ) {
				return strcmp( $a['time'], $b['time'] );
			} );
		}

		// Build HTML output - 10 days with day name + short date.
		$html = '<div class="parish-mass-schedule-rows">';

		for ( $i = 0; $i < 10; $i++ ) {
			$current = $today->modify( "+{$i} days" );
			$date_key = $current->format( 'Y-m-d' );
			$events   = $days_data[ $date_key ] ?? array();

			if ( empty( $events ) && ! $show_all_days ) {
				continue;
			}

			// Day label: "Monday 7 Apr" style.
			$day_name  = $current->format( 'l' );
			$date_short = $current->format( 'j M' );
			$label = $day_name . ' ' . $date_short;

			$html .= self::render_schedule_row_html( $label, $events, $show_icon, $show_livestream, $icon_color, $time_color );
		}

		$html .= '</div>';

		// Get block wrapper attributes.
		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => 'parish-mass-schedule-block',
			)
		);

		return sprintf(
			'<div %s>%s</div>',
			$wrapper_attributes,
			$html
		);
	}

	/**
	 * Render a single schedule row as HTML.
	 *
	 * @param string $label          Day name or event title.
	 * @param array  $events         Events for this row.
	 * @param bool   $show_icon      Whether to show the clock icon.
	 * @param bool   $show_livestream Whether to show livestream indicators.
	 * @param string $icon_color     Color for icons.
	 * @param string $time_color     Color for times.
	 * @return string HTML output.
	 */
	private static function render_schedule_row_html( string $label, array $events, bool $show_icon, bool $show_livestream, string $icon_color, string $time_color ): string {
		// Use inline styles to force the layout.
		$row_style   = 'display:flex;flex-direction:row;align-items:center;gap:0.75em;padding:0.35em 0;border-bottom:1px solid rgba(0,0,0,0.05);';
		$icon_style  = 'flex:0 0 auto;width:1.2em;display:inline-flex;align-items:center;justify-content:center;';
		$day_style   = 'flex:0 0 160px;font-weight:500;';
		$times_style = 'flex:1 1 auto;display:inline-flex;flex-wrap:wrap;align-items:center;gap:0.25em;';

		$html = sprintf( '<div class="parish-mass-schedule-row" style="%s">', $row_style );

		// Clock icon (optional).
		if ( $show_icon ) {
			$html .= sprintf(
				'<div class="parish-mass-schedule-icon" style="%s"><i class="fa-regular fa-clock" style="color:%s;font-size:1em;"></i></div>',
				$icon_style,
				esc_attr( $icon_color )
			);
		}

		// Day name.
		$html .= sprintf(
			'<div class="parish-mass-schedule-day" style="%s">%s</div>',
			$day_style,
			esc_html( $label )
		);

		// Times.
		$html .= sprintf( '<div class="parish-mass-schedule-times" style="%s">', $times_style );

		if ( empty( $events ) ) {
			$html .= '<span class="parish-mass-schedule-no-mass" style="font-style:italic;opacity:0.5;">' . esc_html__( 'No Mass', 'parish-core' ) . '</span>';
		} else {
			$times_parts = array();

			foreach ( $events as $event ) {
				$time_html = sprintf(
					'<span class="parish-mass-schedule-time" style="color:%s;font-weight:600;">%s</span>',
					esc_attr( $time_color ),
					esc_html( $event['time'] )
				);

				if ( ! empty( $event['notes'] ) ) {
					$time_html .= ' <span class="parish-mass-schedule-note" style="font-size:0.9em;opacity:0.7;">(' . esc_html( wp_strip_all_tags( $event['notes'] ) ) . ')</span>';
				}

				// Add livestream icon right after this time if applicable.
				if ( $show_livestream && ! empty( $event['is_livestreamed'] ) ) {
					$livestream_url = ! empty( $event['livestream_url'] ) ? $event['livestream_url'] : '';
					if ( ! empty( $livestream_url ) ) {
						$time_html .= sprintf(
							' <a href="%s" class="livestream-link" target="_blank" rel="noopener" title="%s" style="text-decoration:none;"><i class="fa-solid fa-video" style="color:%s;font-size:0.9em;" aria-label="%s"></i></a>',
							esc_url( $livestream_url ),
							esc_attr__( 'Watch Live', 'parish-core' ),
							esc_attr( $icon_color ),
							esc_attr__( 'Livestreamed', 'parish-core' )
						);
					} else {
						$time_html .= sprintf(
							' <i class="fa-solid fa-video" style="color:%s;font-size:0.9em;" aria-label="%s"></i>',
							esc_attr( $icon_color ),
							esc_attr__( 'Livestreamed', 'parish-core' )
						);
					}
				}

				$times_parts[] = $time_html;
			}

			$html .= implode( '<span class="parish-mass-schedule-sep" style="opacity:0.5;">, </span>', $times_parts );
		}

		$html .= '</div>';

		// Side note (from first event that has one).
		$side_note = '';
		foreach ( $events as $event ) {
			if ( ! empty( $event['side_note'] ) ) {
				$side_note = $event['side_note'];
				break;
			}
		}
		if ( $side_note ) {
			$html .= '<div class="parish-mass-schedule-sidenote" style="flex:0 0 auto;font-size:0.85em;font-style:italic;opacity:0.6;margin-left:auto;text-align:right;">' . esc_html( $side_note ) . '</div>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Format time from various input formats.
	 *
	 * @param string $datetime DateTime or time string.
	 * @return string Formatted time (e.g., "10:00 AM").
	 */
	private static function format_time( string $datetime ): string {
		if ( empty( $datetime ) ) {
			return '';
		}

		// Handle ISO 8601 format (2026-01-11T10:00).
		if ( strpos( $datetime, 'T' ) !== false ) {
			$parts = explode( 'T', $datetime );
			$time  = $parts[1] ?? '';
			if ( strlen( $time ) > 5 ) {
				$time = substr( $time, 0, 5 );
			}
		} elseif ( strpos( $datetime, ' ' ) !== false ) {
			$parts = explode( ' ', $datetime );
			$time  = $parts[1] ?? '';
			if ( strlen( $time ) > 5 ) {
				$time = substr( $time, 0, 5 );
			}
		} else {
			$time = $datetime;
		}

		$timestamp = strtotime( "2000-01-01 $time" );
		if ( $timestamp === false ) {
			return $time;
		}

		return gmdate( 'g:i A', $timestamp );
	}

	/**
	 * Extract day of week from a datetime string.
	 *
	 * @param string $datetime DateTime string (ISO 8601 or other format).
	 * @return string|null Day name (e.g., "Monday") or null if parsing fails.
	 */
	private static function get_day_from_datetime( string $datetime ): ?string {
		if ( empty( $datetime ) ) {
			return null;
		}

		// Try to parse the datetime.
		$timestamp = strtotime( $datetime );
		if ( $timestamp === false ) {
			return null;
		}

		// Return the full day name (e.g., "Monday", "Tuesday").
		return gmdate( 'l', $timestamp );
	}

	/**
	 * Render placeholder message for editor preview.
	 *
	 * @param string $message Placeholder message.
	 * @return string HTML output.
	 */
	private static function render_placeholder( string $message ): string {
		if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}

		$wrapper_attributes = get_block_wrapper_attributes(
			array( 'class' => 'parish-mass-schedule-placeholder' )
		);

		return sprintf(
			'<div %s><p>%s</p></div>',
			$wrapper_attributes,
			esc_html( $message )
		);
	}
}
