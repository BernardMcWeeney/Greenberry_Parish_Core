<?php
/**
 * Block template: Death Notice
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// Breadcrumbs
	array(
		'gb/breadcrumbs',
		array(),
	),

	// Post Title (Full Name)
	array(
		'core/post-title',
		array(
			'level'    => 1,
			'fontSize' => 'x-large',
		),
	),

	// Main Content - Two Column Layout
	array(
		'core/columns',
		array(
			'style' => array(
				'spacing' => array(
					'margin'   => array(
						'top'    => 'var:preset|spacing|30',
						'bottom' => 'var:preset|spacing|30',
					),
					'blockGap' => array( 'left' => 'var:preset|spacing|40' ),
				),
			),
		),
		array(
			// Left Column - Photo
			array(
				'core/column',
				array( 'width' => '33.33%' ),
				array(
					array(
						'core/post-featured-image',
						array(
							'aspectRatio' => '3/4',
							'width'       => '100%',
							'height'      => 'auto',
							'style'       => array(
								'border' => array( 'radius' => '0px' ),
							),
						),
					),
				),
			),

			// Right Column - Notice Details
			array(
				'core/column',
				array( 'width' => '66.66%' ),
				array(
					// Paste area
					array(
						'core/paragraph',
						array(
							'placeholder' => __( 'Paste RIP.ie death notice here…', 'parish-core' ),
						),
					),

					// View on RIP.ie Button
					array(
						'core/buttons',
						array(
							'style' => array(
								'spacing' => array(
									'margin' => array( 'top' => 'var:preset|spacing|20' ),
								),
							),
						),
						array(
							array(
								'core/button',
								array(
									'text'      => __( 'View on RIP.ie', 'parish-core' ),
									'className' => 'is-style-outline',
									'metadata'  => array(
										'bindings' => array(
											'url' => array(
												'source' => 'parish/post-meta',
												'args'   => array( 'key' => 'parish_rip_ie_url' ),
											),
										),
									),
								),
							),
						),
					),
				),
			),
		),
	),
);
