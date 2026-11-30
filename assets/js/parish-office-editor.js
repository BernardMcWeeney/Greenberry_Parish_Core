( function ( wp, settings ) {
	'use strict';

	const { Button, Dashicon, ExternalLink, Notice, PanelBody, SelectControl, TextControl, ToggleControl } = wp.components;
	const { createElement: el, useEffect } = wp.element;
	const { __, sprintf } = wp.i18n;

	function OfficeFields() {
		const meta = wp.data.useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}, [] );
		const { editPost, lockPostSaving, unlockPostSaving } = wp.data.useDispatch( 'core/editor' );
		const fields = meta[ settings.fieldsKey ] || [];
		const invalid = fields.some( ( field ) => ! /^[a-z][a-z0-9_]{0,39}$/.test( field.key ) || ! field.label.trim() )
			|| new Set( fields.map( ( field ) => field.key ) ).size !== fields.length;

		useEffect( () => {
			if ( invalid ) {
				lockPostSaving( 'parish-office-fields' );
			}
			return () => unlockPostSaving( 'parish-office-fields' );
		}, [ invalid, lockPostSaving, unlockPostSaving ] );

		const setMeta = ( key, value ) => editPost( { meta: { [ key ]: value } } );
		const setFields = ( value ) => setMeta( settings.fieldsKey, value );
		const setField = ( index, change ) => setFields( fields.map( ( field, position ) => position === index ? { ...field, ...change } : field ) );
		const addField = () => {
			let count = fields.length + 1;
			while ( fields.some( ( field ) => field.key === 'field_' + count ) ) {
				count++;
			}
			setFields( [ ...fields, { key: 'field_' + count, label: sprintf( __( 'Field %d', 'parish-core' ), count ), type: 'text', required: false } ] );
		};
		const fieldTypes = [
			{ value: 'text', label: __( 'Short text', 'parish-core' ) },
			{ value: 'textarea', label: __( 'Long text', 'parish-core' ) },
			{ value: 'date', label: __( 'Date', 'parish-core' ) },
			{ value: 'email', label: __( 'Email address', 'parish-core' ) },
		];

		return el( wp.editor.PluginSidebar, {
			name: 'parish-office-fields',
			title: __( 'Parish Office Fields', 'parish-core' ),
			icon: el( Dashicon, { icon: 'feedback' } ),
		},
		settings.certificate
			? el( PanelBody, { title: __( 'Certificate', 'parish-core' ) },
				el( SelectControl, { label: __( 'A4 orientation', 'parish-core' ), value: meta[ settings.paperKey ] || 'portrait',
					options: [
						{ value: 'portrait', label: __( 'Portrait', 'parish-core' ) },
						{ value: 'landscape', label: __( 'Landscape', 'parish-core' ) },
					], onChange: ( value ) => setMeta( settings.paperKey, value ) } ),
				el( ExternalLink, { href: settings.previewUrl }, __( 'Preview saved certificate PDF', 'parish-core' ) )
			)
			: el( PanelBody, { title: __( 'Embed this form', 'parish-core' ) },
				el( TextControl, { label: __( 'Shortcode', 'parish-core' ), value: settings.shortcode, readOnly: true } ),
				el( 'p', null, __( 'Publish the form and place its shortcode in a WordPress Shortcode block.', 'parish-core' ) )
			),
		el( PanelBody, { title: __( 'Form fields', 'parish-core' ) },
			settings.certificate && el( 'p', null, __( 'Insert a field token such as {{full_name}} into a certificate block.', 'parish-core' ) ),
			invalid && el( Notice, { status: 'error', isDismissible: false }, __( 'Give each field a label and a unique key starting with a letter. Use lowercase letters, digits and underscores.', 'parish-core' ) ),
			fields.map( ( field, index ) => el( PanelBody, {
				key: index,
				title: field.label || sprintf( __( 'Field %d', 'parish-core' ), index + 1 ),
				initialOpen: false,
			},
				el( TextControl, { label: __( 'Label', 'parish-core' ), value: field.label, maxLength: 120, onChange: ( label ) => setField( index, { label } ) } ),
				el( TextControl, { label: __( 'Field key', 'parish-core' ), value: field.key, maxLength: 40, onChange: ( key ) => setField( index, { key: key.toLowerCase().replace( /[^a-z0-9_]/g, '' ) } ) } ),
				settings.certificate && el( TextControl, { label: __( 'Token for certificate blocks', 'parish-core' ), value: '{{' + field.key + '}}', readOnly: true } ),
				el( SelectControl, { label: __( 'Type', 'parish-core' ), value: field.type, options: fieldTypes, onChange: ( type ) => setField( index, { type } ) } ),
				el( ToggleControl, { label: __( 'Required', 'parish-core' ), checked: field.required, onChange: ( required ) => setField( index, { required } ) } ),
				el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => setFields( fields.filter( ( _, position ) => position !== index ) ) }, __( 'Remove field', 'parish-core' ) )
			) ),
			el( Button, { variant: 'secondary', onClick: addField, disabled: fields.length >= 30 }, __( 'Add field', 'parish-core' ) )
		) );
	}

	wp.plugins.registerPlugin( 'parish-office-editor', { render: OfficeFields } );
} )( window.wp, window.parishOfficeEditor );
