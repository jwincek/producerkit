/**
 * The payment buttons beside a request or a pre-order.
 */
( function () {
	'use strict';

	const { root, nonce, failed } = window.pkitAdmin.payments;

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest( '.pkit-payment-action' );
		if ( ! button ) {
			return;
		}

		const question = button.dataset.confirm;
		// eslint-disable-next-line no-alert -- It records money as paid.
		if ( question && ! window.confirm( question ) ) {
			return;
		}

		const actions = button.closest( '.pkit-payment-actions' );
		const message = button
			.closest( 'td' )
			.querySelector( '.pkit-payment-message' );
		button.disabled = true;
		message.textContent = '';

		window
			.fetch( root + actions.dataset.route, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( {
					action: button.dataset.action,
					...JSON.parse( actions.dataset.args ),
				} ),
			} )
			.then( function ( r ) {
				return r.json().then( function ( data ) {
					return { ok: r.ok, data };
				} );
			} )
			.then( function ( result ) {
				if ( result.ok && button.dataset.action === 'in_person' ) {
					window.location.reload();
					return;
				}

				message.textContent = result.data.message || failed;
				if ( result.ok && ! result.data.emailed ) {
					const link = document.createElement( 'a' );
					link.href = result.data.pay_url;
					link.textContent = result.data.pay_url;
					message.append( ' ', link );
				}
				button.disabled = false;
			} )
			.catch( function () {
				message.textContent = failed;
				button.disabled = false;
			} );
	} );
} )();
