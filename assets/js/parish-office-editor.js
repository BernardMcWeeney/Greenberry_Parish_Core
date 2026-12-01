( function ( wp, settings ) {
	'use strict';

	const { Button, Dashicon, ExternalLink, Notice, PanelBody, SelectControl, TextControl, ToggleControl } = wp.components;
	const { createElement: el, useEffect } = wp.element;
	const { __, sprintf } = wp.i18n;

	function CertificateFields() {
		const meta = wp.data.useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}, [] );
		const { editPost, lockPostSaving, unlockPostSaving } = wp.data.useDispatch( 'core/editor' );
		const fields = meta[ settings.fieldsKey ] || [];
		const content = wp.data.useSelect( ( select ) => select( 'core/editor' ).getEditedPostContent(), [] );
		const usedKeys = Array.from( content.matchAll( /\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/gi ), ( match ) => match[ 1 ].toLowerCase() );
		const unknownKeys = [ ...new Set( usedKeys.filter( ( key ) => ! fields.some( ( field ) => field.key === key ) ) ) ];
		const invalid = unknownKeys.length > 0 || fields.some( ( field ) => ! /^[a-z][a-z0-9_]{0,39}$/.test( field.key ) || ! field.label.trim() )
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
			title: __( 'Certificate fields', 'parish-core' ),
			icon: el( Dashicon, { icon: 'media-document' } ),
		},
		el( PanelBody, { title: __( 'Certificate layout', 'parish-core' ) },
			el( 'p', null, __( 'Edit the wording and layout with blocks. Parish heading, colours, signature and seal are added when printing.', 'parish-core' ) ),
			el( SelectControl, { label: __( 'A4 orientation', 'parish-core' ), value: meta[ settings.paperKey ] || 'portrait',
				options: [
					{ value: 'portrait', label: __( 'Portrait', 'parish-core' ) },
					{ value: 'landscape', label: __( 'Landscape', 'parish-core' ) },
				], onChange: ( value ) => setMeta( settings.paperKey, value ) } ),
			el( ToggleControl, { label: __( 'Add signature line and parish seal below the document', 'parish-core' ), checked: meta[ settings.signoffKey ] !== false,
				onChange: ( value ) => setMeta( settings.signoffKey, value ) } ),
			el( 'p', null, __( 'Save your changes before opening the PDF preview.', 'parish-core' ) ),
			el( ExternalLink, { href: settings.previewUrl }, __( 'Preview saved template PDF', 'parish-core' ) ),
			el( 'p', null, el( 'a', { href: settings.officeUrl }, __( 'Back to certificates', 'parish-core' ) ) )
		),
		el( PanelBody, { title: __( 'Details the priest will fill in', 'parish-core' ) },
			el( 'p', null, __( 'Each field becomes an input on the private certificate form. Copy its token into a paragraph or table cell where the value should appear.', 'parish-core' ) ),
			unknownKeys.length > 0 && el( Notice, { status: 'error', isDismissible: false }, sprintf( __( 'Add or correct fields for these tokens: %s', 'parish-core' ), unknownKeys.join( ', ' ) ) ),
			invalid && el( Notice, { status: 'error', isDismissible: false }, __( 'Give each field a label and a unique key starting with a letter. Use lowercase letters, digits and underscores.', 'parish-core' ) ),
			fields.map( ( field, index ) => el( PanelBody, {
				key: index,
				title: field.label || sprintf( __( 'Field %d', 'parish-core' ), index + 1 ),
				initialOpen: false,
			},
				el( TextControl, { label: __( 'Label', 'parish-core' ), value: field.label, maxLength: 120, onChange: ( label ) => setField( index, { label } ) } ),
				el( TextControl, { label: __( 'Field key', 'parish-core' ), value: field.key, maxLength: 40, onChange: ( key ) => setField( index, { key: key.toLowerCase().replace( /[^a-z0-9_]/g, '' ) } ) } ),
				el( TextControl, { label: __( 'Token for certificate blocks', 'parish-core' ), value: '{{' + field.key + '}}', readOnly: true } ),
				el( SelectControl, { label: __( 'Type', 'parish-core' ), value: field.type, options: fieldTypes, onChange: ( type ) => setField( index, { type } ) } ),
				el( ToggleControl, { label: __( 'Required', 'parish-core' ), checked: field.required, onChange: ( required ) => setField( index, { required } ) } ),
				el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => setFields( fields.filter( ( _, position ) => position !== index ) ) }, __( 'Remove field', 'parish-core' ) )
			) ),
			el( Button, { variant: 'secondary', onClick: addField, disabled: fields.length >= 30 }, __( 'Add field', 'parish-core' ) )
		) );
	}

	wp.plugins.registerPlugin( 'parish-office-editor', { render: CertificateFields } );
} )( window.wp, window.parishOfficeEditor );
