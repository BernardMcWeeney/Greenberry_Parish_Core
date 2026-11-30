( function ( wp ) {
	'use strict';

	const { __ } = wp.i18n;

	for ( const form of document.querySelectorAll( '.parish-public-form' ) ) {
		const container = form.querySelector( '.parish-turnstile-widget' );
		const status = form.querySelector( '.parish-form-status' );
		const submit = form.querySelector( 'button[type="submit"]' );
		let widget;
		let token = '';
		let sending = false;

		function updateToken( value ) {
			token = value;
			submit.disabled = ! token || sending;
		}

		if ( ! window.turnstile ) {
			status.textContent = __( 'The security check could not load. Please reload the page to try again.', 'parish-core' );
			continue;
		}
		window.turnstile.ready( () => {
			widget = window.turnstile.render( container, {
				sitekey: container.dataset.sitekey,
				action: container.dataset.action,
				cData: container.dataset.form,
				size: 'flexible',
				callback: updateToken,
				'expired-callback': () => updateToken( '' ),
				'error-callback': () => {
					updateToken( '' );
					status.textContent = __( 'The security check could not be completed. Please try again.', 'parish-core' );
				},
			} );
		} );

		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			if ( ! token || sending ) {
				return;
			}
			sending = true;
			submit.disabled = true;
			const fields = {};
			for ( const [ name, value ] of new FormData( form ) ) {
				const field = /^fields\[([a-z][a-z0-9_]*)\]$/.exec( name );
				if ( field ) {
					fields[ field[ 1 ] ] = value;
				}
			}
			status.textContent = __( 'Sending…', 'parish-core' );
			try {
				const response = await fetch( form.action, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( { token, fields } ),
				} );
				const result = await response.json();
				if ( response.ok ) {
					form.reset();
				}
				status.textContent = result.message;
			} catch ( error ) {
				status.textContent = __( 'The form could not be sent. Please try again.', 'parish-core' );
			} finally {
				sending = false;
				updateToken( '' );
				window.turnstile.reset( widget );
			}
		} );
	}
} )( window.wp );
