/**
 * The buttons that move a pre-order on to its next status.
 */
( function () {
	'use strict';

	const { root, nonce, failed } = window.pkitAdmin.preorders;

	function complain( button, why ) {
		// eslint-disable-next-line no-alert -- The list has nowhere else to say so.
		window.alert( why );
		button.disabled = false;
	}

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest( '.pkit-preorder-action' );
		if ( ! button ) {
			return;
		}

		button.disabled = true;
		window
			.fetch( root + 'preorders/' + button.dataset.orderId + '/status', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( { status: button.dataset.nextStatus } ),
			} )
			.then( function ( r ) {
				return r.json().then( function ( data ) {
					return { ok: r.ok, data };
				} );
			} )
			.then( function ( result ) {
				if ( result.ok ) {
					window.location.reload();
				} else {
					complain( button, result.data.message || failed );
				}
			} )
			.catch( function () {
				complain( button, failed );
			} );
	} );
} )();
