( function ( wp, settings ) {
	'use strict';

	const { Button, Dashicon, ExternalLink, Notice, PanelBody, SelectControl, Spinner } = wp.components;
	const { createElement: el, useEffect, useState } = wp.element;
	const { __ } = wp.i18n;
	const { PluginSidebar, PluginPostStatusInfo } = wp.editor;

	function getCurrentNewsletter() {
		const editor = wp.data.select( 'core/editor' );
		return {
			source: editor.getCurrentPostId(),
			title: editor.getEditedPostAttribute( 'title' ) || '',
			content: editor.getEditedPostContent(),
		};
	}

	function printNewsletter() {
		const { title, content } = getCurrentNewsletter();
		const editor = wp.data.select( 'core/editor' );
		const meta = editor.getEditedPostAttribute( 'meta' ) || {};
		const fields = {
			title,
			content,
			parish_issue_number: meta.parish_issue_number,
			parish_publication_date: meta.parish_publication_date,
			_thumbnail_id: editor.getEditedPostAttribute( 'featured_media' ),
		};
		const form = document.createElement( 'form' );
		form.method = 'POST';
		form.action = settings.printUrl;
		form.target = '_blank';
		form.rel = 'noopener';
		form.hidden = true;
		for ( const [ name, value ] of Object.entries( fields ) ) {
			if ( value === undefined || value === null ) {
				continue;
			}
			const field = document.createElement( 'input' );
			field.type = 'hidden';
			field.name = name;
			field.value = value;
			form.appendChild( field );
		}
		document.body.appendChild( form );
		form.submit();
		form.remove();
	}

	function DefaultTemplatePicker( { latestTemplateId } ) {
		const [ catalog, setCatalog ] = useState( null );
		const [ selection, setSelection ] = useState( 0 );
		const [ saving, setSaving ] = useState( false );
		const [ notice, setNotice ] = useState( null );

		useEffect( () => {
			let active = true;
			wp.apiFetch( { path: settings.defaultTemplatePath } ).then( ( response ) => {
				if ( active ) {
					setCatalog( response );
					setSelection( response.templates.some( ( template ) => template.id === response.defaultId ) ? response.defaultId : 0 );
				}
			} ).catch( ( error ) => {
				if ( active ) {
					setNotice( { status: 'error', message: error.message || __( 'The templates could not be loaded.', 'parish-core' ) } );
				}
			} );
			return () => { active = false; };
		}, [ latestTemplateId ] );

		async function saveDefault() {
			setSaving( true );
			setNotice( null );
			try {
				const { defaultId } = await wp.apiFetch( {
					path: settings.defaultTemplatePath,
					method: 'POST',
					data: { template_id: selection },
				} );
				setCatalog( ( current ) => ( { ...current, defaultId } ) );
				setNotice( { status: 'success', message: __( 'Default template saved.', 'parish-core' ) } );
			} catch ( error ) {
				setNotice( { status: 'error', message: error.message || __( 'The default template could not be saved.', 'parish-core' ) } );
			} finally {
				setSaving( false );
			}
		}

		return el( 'div', { style: { marginBlockStart: '16px' } },
			catalog ? el( SelectControl, {
				label: __( 'Default template for new newsletters', 'parish-core' ),
				value: String( selection ),
				options: [
					{ value: '0', label: __( 'A4 starter layout', 'parish-core' ) },
					...catalog.templates.map( ( template ) => ( { value: String( template.id ), label: template.title } ) ),
				],
				disabled: saving,
				onChange: ( value ) => {
					setSelection( Number( value ) );
					setNotice( null );
				},
			} ) : ! notice && el( Spinner ),
			catalog && el( Button, {
				variant: 'secondary',
				disabled: saving || selection === catalog.defaultId,
				isBusy: saving,
				onClick: saveDefault,
			}, __( 'Save Default Template', 'parish-core' ) ),
			notice && el( Notice, { status: notice.status, isDismissible: false }, notice.message )
		);
	}

	function NewsletterDesigner() {
		const [ pending, setPending ] = useState( null );
		const [ result, setResult ] = useState( null );
		const [ latestTemplateId, setLatestTemplateId ] = useState( null );
		const isTemplate = ! settings.printUrl;

		async function createCopy( destination ) {
			setPending( destination );
			setResult( null );
			try {
				const response = await wp.apiFetch( {
					path: settings.copyPath,
					method: 'POST',
					data: { ...getCurrentNewsletter(), destination },
				} );
				const copiedTemplate = destination === settings.templateType;
				setResult( { url: response.editUrl, isTemplate: copiedTemplate } );
				if ( copiedTemplate ) {
					setLatestTemplateId( response.id );
				}
			} catch ( error ) {
				setResult( { error: error.message || __( 'The copy could not be created.', 'parish-core' ) } );
			} finally {
				setPending( null );
			}
		}

		return el(
			wp.element.Fragment,
			null,
			! isTemplate && el( PluginPostStatusInfo, null,
				el( Button, { variant: 'secondary', onClick: printNewsletter }, __( 'Direct Print', 'parish-core' ) )
			),
			el( PluginSidebar, { name: 'newsletter-designer', title: __( 'Newsletter Designer', 'parish-core' ), icon: el( Dashicon, { icon: 'media-document' } ) },
				! isTemplate && el( PanelBody, { title: __( 'Print', 'parish-core' ) },
					el( 'p', null, __( 'A4 landscape · 297 × 210 mm', 'parish-core' ) ),
					el( Button, { variant: 'primary', onClick: printNewsletter }, __( 'Direct Print', 'parish-core' ) ),
					el( 'p', null, __( 'Print or save a PDF using the current editor content.', 'parish-core' ) )
				),
				el( PanelBody, { title: __( 'Newsletter Templates', 'parish-core' ) },
					el( 'p', null, el( ExternalLink, { href: settings.templatesUrl }, __( 'Open Newsletter Templates', 'parish-core' ) ) ),
					isTemplate && el( 'p', null,
						el( Button, {
							variant: 'primary',
							disabled: pending !== null,
							isBusy: pending === settings.issueType,
							onClick: () => createCopy( settings.issueType ),
						}, __( 'Create Newsletter from Template', 'parish-core' ) )
					),
					el( Button, {
						variant: 'secondary',
						disabled: pending !== null,
						isBusy: pending === settings.templateType,
						onClick: () => createCopy( settings.templateType ),
					}, isTemplate ? __( 'Duplicate Template', 'parish-core' ) : __( 'Save as Template', 'parish-core' ) ),
					result && el( Notice, {
						status: result.error ? 'error' : 'success',
						isDismissible: true,
						onRemove: () => setResult( null ),
					}, result.error || el( ExternalLink, { href: result.url },
						result.isTemplate ? __( 'Open template draft', 'parish-core' ) : __( 'Open newsletter draft', 'parish-core' )
					) ),
					settings.defaultTemplatePath && el( DefaultTemplatePicker, { latestTemplateId } )
				)
			)
		);
	}

	wp.plugins.registerPlugin( 'parish-newsletter-designer', { render: NewsletterDesigner } );
} )( window.wp, window.parishNewsletterDesigner );
