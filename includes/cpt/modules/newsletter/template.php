<?php
/**
 * Block template: Newsletter
 *
 * Uses WordPress 6.5+ Block Bindings API to bind core blocks to post meta.
 * The newsletter content itself remains fully editable with normal Gutenberg blocks.
 * Includes a file block for the PDF attachment at the end.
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

	// Issue Number
	array(
		'core/paragraph',
		array(
			'placeholder' => __( 'Issue number (e.g., Vol. 5 Issue 12)', 'parish-core' ),
			'metadata'    => array(
				'bindings' => array(
					'content' => array(
						'source' => 'parish/post-meta',
						'args'   => array(
							'key' => 'parish_issue_number',
						),
					),
				),
			),
			'style'       => array(
				'spacing' => array(
					'margin' => array(
						'top'    => '0',
						'bottom' => '0',
					),
				),
			),
			'textColor'   => 'contrast-2',
			'fontSize'    => 'small',
		),
	),

	// Post Title
	array(
		'core/post-title',
		array(
			'level'    => 1,
			'fontSize' => 'x-large',
		),
	),

	// Opening Section - Publication Date
	array(
		'core/group',
		array(
			'metadata' => array(
				'name' => 'Opening Section',
			),
			'layout'   => array(
				'type' => 'constrained',
			),
		),
		array(
			array(
				'core/paragraph',
				array(
					'placeholder' => __( 'Publication date (e.g., September 2026)', 'parish-core' ),
					'metadata'    => array(
						'bindings' => array(
							'content' => array(
								'source' => 'parish/post-meta',
								'args'   => array(
									'key' => 'parish_publication_date',
								),
							),
						),
					),
					'style'       => array(
						'elements' => array(
							'link' => array(
								'color' => array(
									'text' => 'var:preset|color|contrast-2',
								),
							),
						),
						'spacing' => array(
							'margin' => array(
								'top'    => '0',
								'bottom' => '0',
							),
						),
					),
					'textColor'  => 'contrast-2',
					'fontFamily' => 'system-serif',
				),
			),

			array(
				'core/separator',
				array(
					'className' => 'is-style-wide',
					'style'     => array(
						'spacing' => array(
							'margin' => array(
								'top'    => 'var:preset|spacing|30',
								'bottom' => 'var:preset|spacing|10',
							),
						),
					),
					'backgroundColor' => 'contrast-3',
				),
			),
		),
	),

	// Spacer
	array(
		'core/spacer',
		array(
			'height' => 'var:preset|spacing|20',
		),
	),

	// Featured Image
	array(
		'core/post-featured-image',
		array(
			'aspectRatio' => '16/9',
			'width'       => '100%',
			'height'      => '25vh',
			'style'       => array(
				'spacing' => array(
					'margin' => array(
						'bottom' => 'var:preset|spacing|30',
					),
				),
				'border' => array(
					'radius' => '0px',
				),
			),
		),
	),

	/*
	 * In This Issue
	 *
	 * IMPORTANT:
	 * Content below the heading is normal Gutenberg content.
	 * It is NOT bound to post meta.
	 *
	 * Editors can:
	 * - add paragraphs
	 * - add headings
	 * - add lists
	 * - add images
	 * - add buttons
	 * - add links
	 * - move blocks
	 * - delete blocks
	 */
	array(
		'core/group',
		array(
			'metadata' => array(
				'name' => 'In This Issue',
			),
			'style' => array(
				'spacing' => array(
					'margin' => array(
						'top'    => '0',
						'bottom' => 'var:preset|spacing|40',
					),
				),
			),
			'layout' => array(
				'type' => 'constrained',
			),
		),
		array(

			// Section Heading
			array(
				'core/heading',
				array(
					'level'     => 3,
					'textAlign' => 'left',
					'content'   => '<strong>' . __( 'In This Issue', 'parish-core' ) . '</strong>',
					'style'     => array(
						'spacing' => array(
							'margin' => array(
								'top'    => '0',
								'bottom' => '0',
							),
						),
						'typography' => array(
							'fontStyle'  => 'normal',
							'fontWeight' => '500',
						),
						'elements' => array(
							'link' => array(
								'color' => array(
									'text' => '#323232',
								),
								':hover' => array(
									'color' => array(
										'text' => 'var:preset|color|accent',
									),
								),
							),
						),
						'color' => array(
							'text' => '#323232',
						),
					),
					'fontSize' => 'large',
				),
			),

			// Divider
			array(
				'core/separator',
				array(
					'className'       => 'is-style-wide',
					'backgroundColor' => 'contrast-3',
				),
			),

			/*
			 * Starter content block.
			 *
			 * This can be deleted, replaced, duplicated or moved.
			 * Additional Gutenberg blocks can be inserted anywhere here.
			 */
			array(
				'core/paragraph',
				array(
					'placeholder' => __(
						'Start adding this week’s newsletter content here…',
						'parish-core'
					),
				),
			),
		),
	),

	/*
	 * Download Newsletter
	 *
	 * Kept at the end of the default newsletter layout.
	 */
	array(
		'core/group',
		array(
			'metadata' => array(
				'name' => 'Download Newsletter',
			),
			'style' => array(
				'spacing' => array(
					'margin' => array(
						'top'    => 'var:preset|spacing|40',
						'bottom' => 'var:preset|spacing|30',
					),
				),
			),
			'layout' => array(
				'type' => 'constrained',
			),
		),
		array(

			// Download Heading
			array(
				'core/heading',
				array(
					'level'     => 3,
					'textAlign' => 'left',
					'content'   => '<strong>' . __( 'Download Newsletter', 'parish-core' ) . '</strong>',
					'style'     => array(
						'spacing' => array(
							'margin' => array(
								'top'    => '0',
								'bottom' => '0',
							),
						),
						'typography' => array(
							'fontStyle'  => 'normal',
							'fontWeight' => '500',
						),
						'elements' => array(
							'link' => array(
								'color' => array(
									'text' => '#323232',
								),
								':hover' => array(
									'color' => array(
										'text' => 'var:preset|color|accent',
									),
								),
							),
						),
						'color' => array(
							'text' => '#323232',
						),
					),
					'fontSize' => 'large',
				),
			),

			// Divider
			array(
				'core/separator',
				array(
					'className'       => 'is-style-wide',
					'backgroundColor' => 'contrast-3',
				),
			),

			// PDF file
			array(
				'core/file',
				array(
					'showDownloadButton' => true,
					'displayPreview'     => true,
				),
			),
		),
	),
);