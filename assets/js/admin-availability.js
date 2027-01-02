/**
 * The Update Availability screen: what was changed, and saving all of it.
 */
( function () {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const { root, nonce, lastWeek } = window.pkitAdmin.availability;
	const saveBtn = document.getElementById( 'pkit-qe-save-all' );
	const copyBtn = document.getElementById( 'pkit-qe-copy-last' );
	const statusEl = document.getElementById( 'pkit-qe-status' );
	const rows = document.querySelectorAll( '.pkit-qe-row' );

	function fields( row ) {
		return {
			select: row.querySelector( '.pkit-qe-status-select' ),
			input: row.querySelector( '.pkit-qe-note-input' ),
		};
	}

	function say( words, isError ) {
		statusEl.textContent = words;
		statusEl.classList.toggle( 'error', !! isError );
	}

	// Yellow for changed, until it is saved or fails.
	function mark( row ) {
		const { select, input } = fields( row );
		row.classList.toggle(
			'pkit-qe-changed',
			select.value !== select.dataset.original ||
				input.value !== input.dataset.original
		);
		row.classList.remove( 'pkit-qe-saved', 'pkit-qe-error' );
	}

	function updateSaveBtn() {
		const changed = document.querySelectorAll( '.pkit-qe-changed' ).length;
		saveBtn.disabled = changed === 0;
		saveBtn.textContent =
			changed > 0
				? sprintf(
						/* translators: %d: number of products changed on the screen. */
						_n(
							'Save %d Change',
							'Save %d Changes',
							changed,
							'producerkit'
						),
						changed
				  )
				: __( 'Save All Changes', 'producerkit' );
	}

	rows.forEach( function ( row ) {
		function changed() {
			mark( row );
			updateSaveBtn();
		}

		const { select, input } = fields( row );
		select.addEventListener( 'change', changed );
		input.addEventListener( 'input', changed );
	} );

	copyBtn.addEventListener( 'click', function () {
		let filled = 0;

		rows.forEach( function ( row ) {
			const prev = lastWeek[ row.dataset.productId ];
			if ( ! prev ) {
				return;
			}

			const { select, input } = fields( row );
			if ( select.value !== prev.status || input.value !== prev.note ) {
				select.value = prev.status;
				input.value = prev.note;
				filled++;
			}

			mark( row );
		} );

		updateSaveBtn();
		say(
			filled > 0
				? sprintf(
						/* translators: %d: number of products. */
						_n(
							'Copied %d item from current availability. Review and save.',
							'Copied %d items from current availability. Review and save.',
							filled,
							'producerkit'
						),
						filled
				  )
				: __(
						'No changes — already matches current availability.',
						'producerkit'
				  )
		);
	} );

	// Resolves to whether it was saved.
	function save( row, locationId, effectiveDate ) {
		const { select, input } = fields( row );

		function finish( saved ) {
			row.classList.remove( 'pkit-qe-changed' );
			row.classList.add( saved ? 'pkit-qe-saved' : 'pkit-qe-error' );
			return saved;
		}

		// "Not listed" is nothing to send.
		if ( ! select.value ) {
			return Promise.resolve( finish( true ) );
		}

		return window
			.fetch( root + 'availability', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( {
					product_id: parseInt( row.dataset.productId, 10 ),
					location_id: locationId,
					status: select.value,
					quantity_note: input.value,
					effective_date: effectiveDate,
				} ),
			} )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'Failed' );
				}
				return r.json();
			} )
			.then( function () {
				// What it is compared with from now on.
				select.dataset.original = select.value;
				input.dataset.original = input.value;
				return finish( true );
			} )
			.catch( function () {
				return finish( false );
			} );
	}

	saveBtn.addEventListener( 'click', function () {
		const locationId =
			parseInt(
				document.getElementById( 'pkit-qe-location' ).value,
				10
			) || 0;
		const date = document.getElementById( 'pkit-qe-date' ).value;
		const changed = document.querySelectorAll( '.pkit-qe-changed' );

		saveBtn.disabled = true;
		say( __( 'Saving…', 'producerkit' ) );

		Promise.all(
			Array.from( changed, ( row ) => save( row, locationId, date ) )
		).then( function ( results ) {
			const errors = results.filter( ( saved ) => ! saved ).length;
			updateSaveBtn();

			if ( errors > 0 ) {
				say(
					sprintf(
						/* translators: %d: number of products that were not saved. */
						_n(
							'%d error. Some items may not have saved.',
							'%d errors. Some items may not have saved.',
							errors,
							'producerkit'
						),
						errors
					),
					true
				);
				return;
			}

			say( __( 'All changes saved.', 'producerkit' ) );
			setTimeout( function () {
				statusEl.textContent = '';
			}, 4000 );
		} );
	} );
} )();
