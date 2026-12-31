/**
 * Commission Request Form — front end.
 *
 * Sends the form to producerkit/v1/commissions as a form, not as JSON. Onsite
 * Spam Guard hides a box in it for bots to fill in, under a name only it knows,
 * and finds it again in a form-encoded body and nowhere else.
 *
 * No nonce: the route is public by design, and the server applies the honeypot,
 * the spam guard and a per-IP rate limit.
 */
( function () {
	'use strict';

	function ready( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	function setUp( root ) {
		const form = root.querySelector( '.pkit-commission-form__form' );
		const endpoint = root.getAttribute( 'data-endpoint' );

		if ( ! form || ! endpoint ) {
			return;
		}

		const words = JSON.parse( root.getAttribute( 'data-messages' ) );
		const message = root.querySelector( '.pkit-commission-form__message' );
		const submit = root.querySelector( '.pkit-commission-form__submit' );

		function say( text, kind ) {
			message.textContent = text;
			message.className = 'pkit-commission-form__message is-' + kind;
		}

		function refuse( text ) {
			submit.disabled = false;
			say( text, 'error' );
		}

		function send() {
			fetch( endpoint, { method: 'POST', body: new FormData( form ) } )
				.then( function ( response ) {
					return response
						.json()
						.catch( function () {
							// A page from the web server, not an answer.
							return {};
						} )
						.then( function ( data ) {
							if ( ! response.ok ) {
								refuse( data.message || words.failed );
								return;
							}

							// Replace the form outright: a second submission
							// would only trip the rate limiter. Focus goes to
							// what replaces it, since the button that had it
							// has gone.
							form.hidden = true;
							say( words.thanks, 'success' );
							message.focus();
						} );
				} )
				.catch( function () {
					refuse( words.offline );
				} );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			// Let the browser surface its own validation first.
			if ( ! form.checkValidity() ) {
				form.reportValidity();
				return;
			}

			submit.disabled = true;
			say( words.sending, 'pending' );

			// Once everybody else listening for this has had their turn. Spam
			// plugins fill in a hidden field at this moment, and reading the
			// form any sooner sent it off blank.
			setTimeout( send, 0 );
		} );
	}

	ready( function () {
		document
			.querySelectorAll( '[data-pkit-commission-form]' )
			.forEach( setUp );
	} );
} )();
