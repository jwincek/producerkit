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

		const type = form.elements.product_type;
		const budget = form.elements.budget_range;

		/**
		 * Ask what goes with the chosen type, and nothing that doesn't.
		 *
		 * What is hidden is disabled too, which is what keeps it out of what
		 * is sent.
		 */
		function fit() {
			const chosen = type.value;

			form.querySelectorAll( '[data-for-type]' ).forEach( ( set ) => {
				set.hidden = set.disabled = set.dataset.forType !== chosen;
			} );

			form.querySelectorAll( '[data-not-for-type]' ).forEach(
				( field ) => {
					const off = field.dataset.notForType
						.split( ' ' )
						.includes( chosen );
					field.hidden = off;
					field.querySelector( 'select' ).disabled = off;
				}
			);

			if ( budget && budget.dataset.ranges ) {
				const ranges = JSON.parse( budget.dataset.ranges );
				const before = budget.value;

				budget.replaceChildren(
					budget.options[ 0 ],
					...( ranges[ chosen ] || ranges[ '' ] ).map(
						( [ value, label ] ) => new Option( label, value )
					)
				);
				budget.value = before;
				if ( -1 === budget.selectedIndex ) {
					budget.selectedIndex = 0;
				}
			}
		}

		if ( type ) {
			type.addEventListener( 'change', fit );
			// A browser can bring back what was chosen before a reload, and
			// does so after this has run.
			window.addEventListener( 'pageshow', fit );
			fit();
		}

		const box = form.querySelector( 'input[type="file"]' );

		/**
		 * What is wrong with the chosen files, or ''.
		 *
		 * The server checks again. This is so that nobody waits for a big file
		 * to go all the way there to be told that it is one.
		 */
		function problemWithFiles() {
			if ( ! box ) {
				return '';
			}

			const rules = JSON.parse( box.getAttribute( 'data-rules' ) );
			const files = Array.from( box.files );

			if ( files.length > rules.count ) {
				return words.tooMany;
			}

			const endings = box.accept.split( ',' );
			let total = 0;

			for ( const file of files ) {
				const name = file.name.toLowerCase();

				if ( ! endings.some( ( ending ) => name.endsWith( ending ) ) ) {
					return words.wrongType.replace( '%s', () => file.name );
				}
				if ( file.size > rules.bytes ) {
					return words.tooBig.replace( '%s', () => file.name );
				}
				total += file.size;
			}

			return rules.total && total > rules.total ? words.tooMuch : '';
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
								refuse(
									// Turned away by the web server, before
									// WordPress was asked.
									413 === response.status
										? words.tooMuch
										: data.message || words.failed
								);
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

		if ( box ) {
			box.addEventListener( 'change', function () {
				say( problemWithFiles(), 'error' );
				// Below the button, which on a phone is out of sight.
				message.scrollIntoView( { block: 'nearest' } );
			} );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			// Let the browser surface its own validation first.
			if ( ! form.checkValidity() ) {
				form.reportValidity();
				return;
			}

			const problem = problemWithFiles();
			if ( problem ) {
				say( problem, 'error' );
				box.focus();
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
