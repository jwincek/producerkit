/**
 * The top bar's switch for whether a location is open, and its message. Both
 * are saved without a reload, and the bar is brought up to date in place.
 */
( function () {
	'use strict';

	const { root, nonce, places, text } = window.pkitAdmin.bar;
	const ids = Object.keys( places );

	/**
	 * Save a location's status. Rejects when it was refused.
	 *
	 * @param id
	 * @param isOpen
	 * @param message
	 */
	function patchStatus( id, isOpen, message ) {
		return window
			.fetch( root + 'locations/' + id + '/status', {
				method: 'PATCH',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( {
					is_open: !! isOpen,
					status_message: message,
				} ),
			} )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( r.status );
				}
				return r.json();
			} );
	}

	/**
	 * Write a node's label: the dot, then words, then the message if any.
	 *
	 * @param selector
	 * @param isOpen
	 * @param words
	 * @param message  Added as it is, in its own element.
	 * @param dashIn   Whether the dash goes inside that element.
	 */
	function label( selector, isOpen, words, message, dashIn ) {
		const item = document.querySelector( selector );
		if ( ! item ) {
			return;
		}

		const dot = document.createElement( 'span' );
		dot.className =
			'pkit-ab-indicator pkit-ab-indicator--' +
			( isOpen ? 'open' : 'closed' );
		item.replaceChildren( dot, words );

		if ( message ) {
			const note = document.createElement( 'span' );
			note.className = 'pkit-ab-msg';
			note.textContent = ( dashIn ? '\u2014 ' : '' ) + message;
			item.append( dashIn ? ' ' : ' \u2014 ', note );
		}
	}

	/**
	 * Bring everything the bar says about a location up to date.
	 *
	 * @param id
	 */
	function updateBar( id ) {
		const { name, isOpen, message } = places[ id ];
		const top = '#wp-admin-bar-pkit-locations > .ab-item';
		const node = '#wp-admin-bar-pkit-location-' + id;

		const toggle = document.querySelector( node + '-toggle .ab-item' );
		if ( toggle ) {
			toggle.textContent = isOpen ? text.toClose : text.toOpen;
		}

		const input = document.getElementById( 'pkit-ab-msg-' + id );
		if ( input ) {
			input.value = message;
		}

		if ( ids.length === 1 ) {
			const words = ( isOpen ? text.open : text.closed ).replace(
				'%s',
				() => name
			);
			label( top, isOpen, words, message, false );
			return;
		}

		label( node + ' > .ab-item', isOpen, name, message, true );

		const open = ids.filter( ( each ) => places[ each ].isOpen ).length;
		label(
			top,
			open > 0,
			text.count.replace( '%1$d', open ).replace( '%2$d', ids.length )
		);
	}

	document.addEventListener( 'click', function ( e ) {
		const toggle = e.target.closest( '.pkit-ab-toggle' );
		if ( ! toggle ) {
			return;
		}

		e.preventDefault();
		const id = ( /-(\d+)-toggle$/.exec( toggle.id ) || [] )[ 1 ];
		if ( ! id || ! places[ id ] ) {
			return;
		}

		const item = toggle.querySelector( '.ab-item' );
		function say( words ) {
			if ( item ) {
				item.setAttribute( 'aria-live', 'polite' );
				item.textContent = words;
			}
		}

		toggle.classList.add( 'pkit-ab-updating' );
		say( text.updating );

		const wanted = ! places[ id ].isOpen;

		patchStatus( id, wanted, places[ id ].message )
			.then( function ( data ) {
				places[ id ].isOpen = !! data.is_open;
				places[ id ].message = data.status_message;
				updateBar( id );
				if ( places[ id ].isOpen !== wanted ) {
					say( text.overruled );
				}
			} )
			.catch( function () {
				say( text.failed );
			} )
			.finally( function () {
				toggle.classList.remove( 'pkit-ab-updating' );
			} );
	} );

	document.addEventListener( 'click', function ( e ) {
		const saveBtn = e.target.closest( '.pkit-ab-msg-save' );
		if ( ! saveBtn ) {
			return;
		}

		e.preventDefault();
		e.stopPropagation();
		const id = saveBtn.dataset.locationId;
		const input = document.getElementById( 'pkit-ab-msg-' + id );
		if ( ! places[ id ] || ! input ) {
			return;
		}

		saveBtn.disabled = true;
		saveBtn.textContent = '\u2026';

		patchStatus( id, places[ id ].isOpen, input.value.trim() )
			.then( function ( data ) {
				places[ id ].message = data.status_message;
				updateBar( id );
				saveBtn.textContent = text.save;
			} )
			.catch( function () {
				// What was typed stays, to be tried again.
				saveBtn.textContent = text.notSaved;
			} )
			.finally( function () {
				saveBtn.disabled = false;
			} );
	} );

	document.addEventListener( 'keydown', function ( e ) {
		const input = e.target.closest( '.pkit-ab-msg-input' );
		if ( ! input || e.key !== 'Enter' ) {
			return;
		}

		e.preventDefault();
		const saveBtn = document.querySelector(
			'.pkit-ab-msg-save[data-location-id="' +
				input.dataset.locationId +
				'"]'
		);
		if ( saveBtn ) {
			saveBtn.click();
		}
	} );

	// Or the menu would close on somebody about to type.
	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '.pkit-ab-msg-form' ) ) {
			e.stopPropagation();
		}
	} );
} )();
