/**
 * The requests screen. Talks to the same REST routes a client would, so the
 * transition table is the single authority on what is allowed.
 */
( function () {
	'use strict';

	const { root, nonce, money: symbol, i18n } = window.pkitAdmin.requests;
	const status = document.getElementById( 'pkit-commission-status' );

	function say( msg, isError ) {
		status.textContent = msg;
		status.style.color = isError ? '#d63638' : '#2271b1';
	}

	function post( url, body, done, method, failed ) {
		say( i18n.saving, false );
		window
			.fetch( url, {
				method: method || 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( body || {} ),
			} )
			.then( function ( r ) {
				return r.json().then( function ( data ) {
					return { ok: r.ok, data };
				} );
			} )
			.then( function ( res ) {
				if ( ! res.ok ) {
					const why =
						res.data && res.data.message ? res.data.message : '';
					say( i18n.failed + ' ' + why, true );
					if ( failed ) {
						failed();
					}
					return;
				}
				say( i18n.saved, false );
				done( res.data );
			} )
			.catch( function () {
				say( i18n.failed, true );
				if ( failed ) {
					failed();
				}
			} );
	}

	function reload() {
		window.location.reload();
	}

	function money( cents ) {
		return (
			symbol +
			( cents / 100 ).toLocaleString( 'en-US', {
				minimumFractionDigits: 2,
			} )
		);
	}

	// What the two boxes come to, so a slip shows before the customer sees it.
	function showSplit( form ) {
		const out = form.querySelector( '.pkit-split' );
		const deposit = form.querySelector( '.pkit-deposit' ).value;
		const percent =
			form.querySelector( '.pkit-deposit-kind' ).value === 'percent';
		const total = Math.round(
			parseFloat( form.querySelector( '.pkit-price' ).value ) * 100
		);
		// In whole cents and in this order, as the server does it, so the two agree.
		let now = total;
		if ( '' !== deposit ) {
			now = Math.round(
				percent ? ( total * deposit ) / 100 : deposit * 100
			);
		}

		if ( ! ( total > 0 ) || ! ( now >= 0 ) ) {
			out.textContent = '';
		} else if ( now > total ) {
			out.textContent = i18n.tooMuch;
		} else if ( now === total ) {
			out.textContent = i18n.allNow.replace( '%s', () => money( total ) );
		} else if ( now === 0 ) {
			out.textContent = i18n.allLater.replace( '%s', () =>
				money( total )
			);
		} else {
			out.textContent = i18n.split
				.replace( '%1$s', () => money( now ) )
				.replace( '%2$s', () => money( total - now ) );
		}
		out.style.color = now > total ? '#d63638' : '';
	}

	function quoteIn( row ) {
		const rounds = row.querySelector( '.pkit-revisions' ).value;
		const quote = {
			price: row.querySelector( '.pkit-price' ).value,
			estimated_date: row.querySelector( '.pkit-date' ).value,
			scope: row.querySelector( '.pkit-scope' ).value,
			revisions: '' === rounds ? null : parseInt( rounds, 10 ),
			usage_rights: row.querySelector( '.pkit-usage' ).value,
			maker_note: row.querySelector( '.pkit-note' ).value,
		};

		// Only there in a shop that charges tax.
		const tax = row.querySelector( '.pkit-charge-tax' );
		if ( tax ) {
			quote.charge_tax = tax.checked;
		}

		const deposit = row.querySelector( '.pkit-deposit' ).value;
		if ( '' !== deposit ) {
			quote.deposit = deposit;
			quote.deposit_kind =
				row.querySelector( '.pkit-deposit-kind' ).value;
		}

		return quote;
	}

	document.querySelectorAll( '.pkit-quote-form' ).forEach( function ( form ) {
		form.addEventListener( 'input', function () {
			showSplit( form );
		} );
		showSplit( form );
	} );

	document.addEventListener( 'click', function ( e ) {
		const row = e.target.closest( '[data-commission]' );
		if ( ! row ) {
			return;
		}

		const button = e.target;
		const url = root + 'commissions/' + row.dataset.commission;

		if ( button.classList.contains( 'pkit-send-quote' ) ) {
			const quote = quoteIn( row );
			if ( ! quote.price || parseFloat( quote.price ) <= 0 ) {
				say( i18n.needPrice, true );
				return;
			}
			post( url + '/quote', quote, reload );
		}

		if (
			button.classList.contains( 'pkit-delete-files' ) &&
			// eslint-disable-next-line no-alert -- They cannot be brought back.
			window.confirm( i18n.noUndo )
		) {
			post( url + '/files', {}, reload, 'DELETE' );
		}

		if ( button.classList.contains( 'pkit-add-work' ) ) {
			// Pressed twice, it would start two drafts.
			button.disabled = true;
			post(
				url + '/product',
				{},
				function ( work ) {
					window.location.href = work.edit_url;
				},
				'POST',
				function () {
					button.disabled = false;
				}
			);
		}

		if ( button.classList.contains( 'pkit-set-status' ) ) {
			post( url + '/status', { status: button.dataset.status }, reload );
		}
	} );
} )();
