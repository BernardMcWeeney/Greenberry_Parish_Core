<?php
/**
 * Editable starters for parish certificates and public forms.
 *
 * @package ParishCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'baptism' => array(
		'title' => __( 'Birth and Baptismal Certificate', 'parish-core' ),
		'paper' => 'portrait',
		'paragraphs' => array(
			__( 'Having examined the parish baptismal register, I certify that {{full_name}}, born on {{birth_date}}, was baptised according to the rites of the Catholic Church in {{church}} on {{baptism_date}}.', 'parish-core' ),
			__( 'Parents or guardians · {{parents}}', 'parish-core' ),
			__( 'Sponsors · {{sponsors}}', 'parish-core' ),
			__( 'Minister of baptism · {{minister}}', 'parish-core' ),
			__( 'Register reference · {{register_reference}}', 'parish-core' ),
			__( 'Issued on {{issued_on}}', 'parish-core' ),
		),
		'fields' => array(
			'full_name'          => array( __( 'Full name', 'parish-core' ) ),
			'birth_date'         => array( __( 'Date of birth', 'parish-core' ), 'date' ),
			'church'            => array( __( 'Church of baptism', 'parish-core' ) ),
			'baptism_date'      => array( __( 'Date of baptism', 'parish-core' ), 'date' ),
			'parents'           => array( __( 'Parents or guardians', 'parish-core' ) ),
			'sponsors'          => array( __( 'Sponsors', 'parish-core' ), 'text', false ),
			'minister'          => array( __( 'Minister of baptism', 'parish-core' ), 'text', false ),
			'register_reference' => array( __( 'Register reference', 'parish-core' ), 'text', false ),
			'issued_on'         => array( __( 'Issue date', 'parish-core' ), 'date' ),
		),
	),
	'marriage' => array(
		'title' => __( 'Certificate of Marriage', 'parish-core' ),
		'paper' => 'landscape',
		'paragraphs' => array(
			__( 'Extract from the parish marriage register', 'parish-core' ),
			__( 'I certify that {{first_spouse}} and {{second_spouse}} were married according to the rites of the Catholic Church in {{church}} on {{marriage_date}}.', 'parish-core' ),
			__( 'Witnesses · {{witnesses}}', 'parish-core' ),
			__( 'Celebrant · {{celebrant}}', 'parish-core' ),
			__( 'Register reference · {{register_reference}}', 'parish-core' ),
			__( 'Issued on {{issued_on}}', 'parish-core' ),
		),
		'fields' => array(
			'first_spouse'       => array( __( 'First spouse’s full name', 'parish-core' ) ),
			'second_spouse'      => array( __( 'Second spouse’s full name', 'parish-core' ) ),
			'church'            => array( __( 'Church of marriage', 'parish-core' ) ),
			'marriage_date'      => array( __( 'Date of marriage', 'parish-core' ), 'date' ),
			'witnesses'         => array( __( 'Witnesses', 'parish-core' ), 'text', false ),
			'celebrant'         => array( __( 'Celebrant', 'parish-core' ), 'text', false ),
			'register_reference' => array( __( 'Register reference', 'parish-core' ), 'text', false ),
			'issued_on'         => array( __( 'Issue date', 'parish-core' ), 'date' ),
		),
	),
	'marriage-notice' => array(
		'title' => __( 'Notification of Marriage', 'parish-core' ),
		'paper' => 'landscape',
		'paragraphs' => array(
			__( 'To the parish priest of {{baptism_parish}}', 'parish-core' ),
			__( 'Please record in your baptismal register that {{full_name}}, baptised on {{baptism_date}}, was married to {{spouse}} in {{marriage_church}} on {{marriage_date}}.', 'parish-core' ),
			__( 'Notification issued on {{issued_on}}. Please return an acknowledgement to the parish office.', 'parish-core' ),
			__( 'Acknowledgement · The marriage has been entered in the baptismal register.', 'parish-core' ),
		),
		'fields' => array(
			'baptism_parish'  => array( __( 'Parish of baptism', 'parish-core' ) ),
			'full_name'       => array( __( 'Full name of the person baptised', 'parish-core' ) ),
			'baptism_date'    => array( __( 'Date of baptism', 'parish-core' ), 'date' ),
			'spouse'          => array( __( 'Spouse’s full name', 'parish-core' ) ),
			'marriage_church' => array( __( 'Church of marriage', 'parish-core' ) ),
			'marriage_date'   => array( __( 'Date of marriage', 'parish-core' ), 'date' ),
			'issued_on'      => array( __( 'Issue date', 'parish-core' ), 'date' ),
		),
	),
	'prayer' => array(
		'title'      => __( 'Prayer Intention', 'parish-core' ),
		'paragraphs' => array( __( 'Share a prayer intention with the parish office. Include only the details you wish to share with the office.', 'parish-core' ) ),
		'fields'     => array(
			'intention' => array( __( 'Prayer intention', 'parish-core' ), 'textarea' ),
		),
	),
	'altar-list' => array(
		'title'      => __( 'Altar List of the Dead', 'parish-core' ),
		'paragraphs' => array( __( 'Enter the names of those you wish the parish to remember, one name per line.', 'parish-core' ) ),
		'fields'     => array(
			'names' => array( __( 'Names to be remembered', 'parish-core' ), 'textarea' ),
		),
	),
);
