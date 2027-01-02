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

	// The payments between the first and the last, leaving out empty rows.
	function stagesIn( form ) {
		return Array.from( form.querySelectorAll( '.pkit-stage' ) )
			.map( function ( row ) {
				return {
					name: row.querySelector( '.pkit-stage-name' ).value.trim(),
					amount:
						parseFloat(
							row.querySelector( '.pkit-stage-amount' ).value
						) || 0,
				};
			} )
			.filter( function ( stage ) {
				return stage.name || stage.amount;
			} );
	}

	// What the boxes come to, so a slip shows before the customer sees it.
	function showSplit( form ) {
		const out = form.querySelector( '.pkit-split' );
		const deposit = form.querySelector( '.pkit-deposit' ).value;
		const kind = form.querySelector( '.pkit-deposit-kind' );
		const percent = kind.value === 'percent';
		const stages = stagesIn( form );
		const total = Math.round(
			parseFloat( form.querySelector( '.pkit-price' ).value ) * 100
		);

		form.querySelectorAll( '.pkit-stage-kind' ).forEach( function ( unit ) {
			unit.textContent = kind.selectedOptions[ 0 ].textContent;
		} );

		// In whole cents and as a running total, as the server does it, so
		// the two agree.
		let typed = parseFloat( '' === deposit ? 'NaN' : deposit );
		const upTo = function () {
			const sum = Math.round( typed * 1e6 ) / 1e6;
			return Math.round( percent ? ( total * sum ) / 100 : sum * 100 );
		};
		const now = '' === deposit ? total : upTo();
		let soFar = now;
		const lines = stages.map( function ( stage ) {
			typed += stage.amount;
			const amount = ( '' === deposit ? total + 1 : upTo() ) - soFar;
			soFar += amount;
			return i18n.stage
				.replace( '%1$s', () => money( amount ) )
				.replace( '%2$s', () => stage.name || '…' );
		} );

		const split = now > 0 && soFar < total && ! stages.length;
		if ( split ) {
			lines.push(
				i18n.split
					.replace( '%1$s', () => money( now ) )
					.replace( '%2$s', () => money( total - now ) )
			);
		} else {
			if ( now > 0 ) {
				lines.unshift(
					i18n.allNow.replace( '%s', () => money( now ) )
				);
			}
			if ( soFar < total ) {
				lines.push(
					i18n.allLater.replace( '%s', () => money( total - soFar ) )
				);
			}
		}

		if ( ! ( total > 0 ) || ! ( now >= 0 ) ) {
			out.textContent = '';
		} else if ( soFar > total ) {
			out.textContent = i18n.tooMuch;
		} else {
			out.textContent = lines.join( '\n' );
		}
		out.style.color = soFar > total ? '#d63638' : '';
	}

	// A new row starts as the last quote's did, where that one had as many.
	function addStage( form ) {
		const box = form.querySelector( '.pkit-stages' );
		const button = box.querySelector( '.pkit-add-stage' );
		const before = box.querySelectorAll( '.pkit-stage' ).length;
		const usual = JSON.parse( box.dataset.usual )[ before ];

		button.before(
			box.querySelector( 'template' ).content.cloneNode( true )
		);

		const row = box.querySelectorAll( '.pkit-stage' )[ before ];
		if ( usual ) {
			row.querySelector( '.pkit-stage-name' ).value = usual.name;
			if (
				'percent' === form.querySelector( '.pkit-deposit-kind' ).value
			) {
				row.querySelector( '.pkit-stage-amount' ).value = usual.amount;
			}
		}
		row.querySelector( '.pkit-stage-name' ).focus();
		showStages( form );
	}

	// There is a most, and the button goes once it is reached. The admin's own
	// styles for a button are stronger than its hidden attribute.
	function showStages( form ) {
		const box = form.querySelector( '.pkit-stages' );
		const full =
			box.querySelectorAll( '.pkit-stage' ).length >=
			Number( box.dataset.most );
		box.querySelector( '.pkit-add-stage' ).style.display = full
			? 'none'
			: '';
		showSplit( form );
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
		}
		quote.deposit_kind = row.querySelector( '.pkit-deposit-kind' ).value;
		quote.stages = stagesIn( row );

		return quote;
	}

	document.querySelectorAll( '.pkit-quote-form' ).forEach( function ( form ) {
		form.addEventListener( 'input', function () {
			showSplit( form );
		} );
		showStages( form );
	} );

	document.addEventListener( 'click', function ( e ) {
		const row = e.target.closest( '[data-commission]' );
		if ( ! row ) {
			return;
		}

		const button = e.target;
		const url = root + 'commissions/' + row.dataset.commission;

		if ( button.classList.contains( 'pkit-add-stage' ) ) {
			addStage( button.closest( '.pkit-quote-form' ) );
		}

		if ( button.classList.contains( 'pkit-remove-stage' ) ) {
			const form = button.closest( '.pkit-quote-form' );
			button.closest( '.pkit-stage' ).remove();
			showStages( form );
			form.querySelector( '.pkit-add-stage' ).focus();
		}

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
