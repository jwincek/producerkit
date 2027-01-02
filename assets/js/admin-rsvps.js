/**
 * The button that cancels a guest's RSVP. It uses the guest's own route, so
 * the cap arithmetic and the pkit_rsvp_cancelled action fire once, in one
 * place, however the cancellation was made.
 */
( function () {
	'use strict';

	const { root, nonce, i18n } = window.pkitAdmin.rsvps;

	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.classList.contains( 'pkit-cancel-rsvp' ) ) {
			return;
		}

		const row = e.target.closest( '[data-token]' );
		// eslint-disable-next-line no-alert -- The guest may be told at once.
		if ( ! row || ! window.confirm( i18n.confirm ) ) {
			return;
		}

		const status = document.getElementById( 'pkit-rsvp-status' );
		status.textContent = i18n.working;

		window
			.fetch( root + 'rsvp/' + encodeURIComponent( row.dataset.token ), {
				method: 'DELETE',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': nonce },
			} )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'failed' );
				}
				window.location.reload();
			} )
			.catch( function () {
				status.textContent = i18n.failed;
				status.style.color = '#d63638';
			} );
	} );
} )();
