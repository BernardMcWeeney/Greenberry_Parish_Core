<?php
/**
 * Editable A4 certificate starters based on the three parish examples.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$paragraph = static function ( string $text, string $class = '' ): string {
	$attributes = $class ? ' ' . wp_json_encode( array( 'className' => $class ) ) : '';
	return '<!-- wp:paragraph' . $attributes . ' --><p' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->';
};
$table = static function ( array $rows ): string {
	$html = '<!-- wp:table {"className":"certificate-details"} --><figure class="wp-block-table certificate-details"><table class="has-fixed-layout"><tbody>';
	foreach ( $rows as $row ) {
		$html .= '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td></tr>';
	}
	return $html . '</tbody></table></figure><!-- /wp:table -->';
};

$signoff = static function ( array $rows, string $stamp ) use ( $table, $paragraph ): string {
	return '<!-- wp:columns {"className":"certificate-signoff"} --><div class="wp-block-columns certificate-signoff">'
		. '<!-- wp:column --><div class="wp-block-column">' . $table( $rows ) . '</div><!-- /wp:column -->'
		. '<!-- wp:column --><div class="wp-block-column">' . $paragraph( $stamp, 'certificate-stamp' ) . '</div><!-- /wp:column -->'
		. '</div><!-- /wp:columns -->';
};

return array(
	'baptism' => array(
		'title' => __( 'Birth and Baptismal Certificate', 'parish-core' ),
		'paper' => 'portrait',
		'content' => $paragraph( __( 'Extract from the Register of Baptisms', 'parish-core' ), 'certificate-subheading' )
			. $paragraph( __( 'On examination of the Register of Baptisms of this Parish, I certify that the person named below was born on the date shown and was baptised according to the Rites of the Catholic Church.', 'parish-core' ) )
			. $table( array(
				array( __( 'Full name', 'parish-core' ), '{{full_name}}' ),
				array( __( 'Date of birth', 'parish-core' ), '{{birth_date}}' ),
				array( __( 'Date of baptism', 'parish-core' ), '{{baptism_date}}' ),
				array( __( 'Church of baptism', 'parish-core' ), '{{church}}' ),
				array( __( 'Baptised by (priest)', 'parish-core' ), '{{minister}}' ),
				array( __( 'Father’s name', 'parish-core' ), '{{father_name}}' ),
				array( __( 'Father’s date of birth', 'parish-core' ), '{{father_birth_date}}' ),
				array( __( 'Mother’s maiden name', 'parish-core' ), '{{mother_maiden_name}}' ),
				array( __( 'Mother’s date of birth', 'parish-core' ), '{{mother_birth_date}}' ),
				array( __( 'Address', 'parish-core' ), '{{address}}' ),
				array( __( 'Sponsors / godparents', 'parish-core' ), '{{sponsors}}' ),
				array( __( 'Confirmation', 'parish-core' ), '{{confirmation}}' ),
				array( __( 'Marriage', 'parish-core' ), '{{marriage}}' ),
				array( __( 'Priest’s name / title', 'parish-core' ), '{{priest_name}}' ),
				array( __( 'Date of issue', 'parish-core' ), '{{issued_on}}' ),
			) ),
		'fields' => array(
			'full_name'         => array( __( 'Full name', 'parish-core' ) ),
			'birth_date'        => array( __( 'Date of birth', 'parish-core' ), 'date' ),
			'baptism_date'      => array( __( 'Date of baptism', 'parish-core' ), 'date' ),
			'church'            => array( __( 'Church of baptism', 'parish-core' ) ),
			'minister'          => array( __( 'Baptised by (priest)', 'parish-core' ), 'text', false ),
			'father_name'       => array( __( 'Father’s name', 'parish-core' ), 'text', false ),
			'father_birth_date' => array( __( 'Father’s date of birth', 'parish-core' ), 'date', false ),
			'mother_maiden_name'=> array( __( 'Mother’s maiden name', 'parish-core' ), 'text', false ),
			'mother_birth_date' => array( __( 'Mother’s date of birth', 'parish-core' ), 'date', false ),
			'address'           => array( __( 'Address', 'parish-core' ), 'textarea', false ),
			'sponsors'          => array( __( 'Sponsors / godparents', 'parish-core' ), 'text', false ),
			'confirmation'      => array( __( 'Confirmation details', 'parish-core' ), 'text', false ),
			'marriage'          => array( __( 'Marriage details', 'parish-core' ), 'text', false ),
			'priest_name'       => array( __( 'Priest’s name / title', 'parish-core' ) ),
			'issued_on'         => array( __( 'Date of issue', 'parish-core' ), 'date' ),
		),
	),
	'marriage' => array(
		'title' => __( 'Certificate of Marriage', 'parish-core' ),
		'paper' => 'portrait',
		'content' => $paragraph( __( 'Extract from the Marriage Register', 'parish-core' ), 'certificate-subheading' )
			. $paragraph( __( 'On examination of the Marriage Register of this Parish, I certify that the persons named below were married according to the Rite of the Catholic Church, as recorded below.', 'parish-core' ) )
			. $table( array(
				array( __( 'Name of spouse 1', 'parish-core' ), '{{first_spouse}}' ),
				array( __( 'Name of spouse 2', 'parish-core' ), '{{second_spouse}}' ),
				array( __( 'Church of marriage', 'parish-core' ), '{{church}}' ),
				array( __( 'Date of marriage', 'parish-core' ), '{{marriage_date}}' ),
				array( __( 'Witness 1', 'parish-core' ), '{{witness_1}}' ),
				array( __( 'Witness 2', 'parish-core' ), '{{witness_2}}' ),
			) )
			. $paragraph( __( 'Certified to be a true extract from the Marriage Register of this Parish.', 'parish-core' ) )
			. $table( array(
				array( __( 'Priest’s name / title', 'parish-core' ), '{{priest_name}}' ),
				array( __( 'Date of issue', 'parish-core' ), '{{issued_on}}' ),
			) ),
		'fields' => array(
			'first_spouse'  => array( __( 'Name of spouse 1', 'parish-core' ) ),
			'second_spouse' => array( __( 'Name of spouse 2', 'parish-core' ) ),
			'church'       => array( __( 'Church of marriage', 'parish-core' ) ),
			'marriage_date' => array( __( 'Date of marriage', 'parish-core' ), 'date' ),
			'witness_1'    => array( __( 'Witness 1', 'parish-core' ), 'text', false ),
			'witness_2'    => array( __( 'Witness 2', 'parish-core' ), 'text', false ),
			'priest_name'  => array( __( 'Priest’s name / title', 'parish-core' ) ),
			'issued_on'    => array( __( 'Date of issue', 'parish-core' ), 'date' ),
		),
	),
	'marriage-notice' => array(
		'title' => __( 'Notification of Marriage', 'parish-core' ),
		'paper' => 'portrait',
		'signoff' => false,
		'content' => '<!-- wp:group {"className":"certificate-compact"} --><div class="wp-block-group certificate-compact">'
			. $paragraph( __( 'To the Parish Priest of the Place of Baptism', 'parish-core' ), 'certificate-subheading' )
			. $table( array(
				array( __( 'From church', 'parish-core' ), '{{sending_church}}' ),
				array( __( 'Diocese', 'parish-core' ), '{{diocese}}' ),
				array( __( 'Postal address', 'parish-core' ), '{{postal_address}}' ),
			) )
			. $paragraph( __( 'Please inscribe in the Baptismal Register of the Parish named below the following marriage details.', 'parish-core' ) )
			. $table( array(
				array( __( 'Parish of baptism', 'parish-core' ), '{{baptism_parish}}' ),
				array( __( 'Name of baptised person', 'parish-core' ), '{{full_name}}' ),
				array( __( 'Son / daughter of', 'parish-core' ), '{{parent_1}}' ),
				array( __( 'And', 'parish-core' ), '{{parent_2}}' ),
				array( __( 'Date of baptism', 'parish-core' ), '{{baptism_date}}' ),
				array( __( 'Date of marriage', 'parish-core' ), '{{marriage_date}}' ),
				array( __( 'Married in this church to', 'parish-core' ), '{{spouse}}' ),
			) )
			. $paragraph( __( 'Please sign the acknowledgement below and return this form to the sending parish.', 'parish-core' ) )
			. $signoff( array(
				array( __( 'Priest’s name / title', 'parish-core' ), '{{priest_name}}' ),
				array( __( 'Signature', 'parish-core' ), '________________________' ),
				array( __( 'Date of notification', 'parish-core' ), '{{issued_on}}' ),
			), __( 'Parish stamp / seal', 'parish-core' ) )
			. '<!-- wp:group {"className":"certificate-acknowledgement"} --><div class="wp-block-group certificate-acknowledgement">'
			. $paragraph( __( 'Acknowledgement', 'parish-core' ), 'certificate-subheading' )
			. $paragraph( __( 'The above details have been duly noted in the Baptismal Register of this Parish.', 'parish-core' ) )
			. $signoff( array(
				array( __( 'Priest’s name / title', 'parish-core' ), '________________________' ),
				array( __( 'Signature', 'parish-core' ), '________________________' ),
				array( __( 'Date', 'parish-core' ), '________________________' ),
			), __( 'Receiving parish stamp', 'parish-core' ) )
			. '</div><!-- /wp:group --></div><!-- /wp:group -->',
		'fields' => array(
			'sending_church' => array( __( 'From church', 'parish-core' ) ),
			'diocese'        => array( __( 'Diocese', 'parish-core' ), 'text', false ),
			'postal_address' => array( __( 'Sending parish postal address', 'parish-core' ), 'textarea' ),
			'baptism_parish' => array( __( 'Parish of baptism', 'parish-core' ) ),
			'full_name'      => array( __( 'Name of baptised person', 'parish-core' ) ),
			'parent_1'       => array( __( 'Son / daughter of', 'parish-core' ), 'text', false ),
			'parent_2'       => array( __( 'And (second parent)', 'parish-core' ), 'text', false ),
			'baptism_date'   => array( __( 'Date of baptism', 'parish-core' ), 'date' ),
			'marriage_date'  => array( __( 'Date of marriage', 'parish-core' ), 'date' ),
			'spouse'         => array( __( 'Spouse’s full name', 'parish-core' ) ),
			'priest_name'    => array( __( 'Priest’s name / title', 'parish-core' ) ),
			'issued_on'      => array( __( 'Date of notification', 'parish-core' ), 'date' ),
		),
	),
);
