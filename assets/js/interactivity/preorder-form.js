/**
 * Pre-Order Form — Interactivity API view module.
 */

import { store, getContext, withSyncEvent } from '@wordpress/interactivity';
import { NAMESPACE, formPost } from '../store.js';

const { state } = store( NAMESPACE, {
	state: {
		/**
		 * Where the customer can view or cancel this order.
		 *
		 * Empty until the order comes back, because the token is what makes
		 * the link work — the success panel previously printed that token as
		 * a bare "cancellation code" with nowhere to use it.
		 */
		get orderUrl() {
			const ctx = getContext();

			if ( ! ctx.token || ! ctx.orderUrlTemplate ) {
				return '';
			}

			return ctx.orderUrlTemplate.replace(
				'__TOKEN__',
				encodeURIComponent( ctx.token )
			);
		},

		/**
		 * Whether anything chosen so far is paid for before pickup.
		 */
		get paysUpFront() {
			const ctx = getContext();

			return ( ctx.paidUpFront || [] ).some(
				( productId ) => ctx.items[ productId ] > 0
			);
		},

		// One of three labels shows on the button. A directive can negate a
		// value but not combine two, so each label asks its own question.
		get hidesPlainSubmit() {
			return getContext().submitting || state.paysUpFront;
		},
		get hidesPaySubmit() {
			return getContext().submitting || ! state.paysUpFront;
		},
	},

	actions: {
		updateQty( event ) {
			const ctx = getContext();
			const productId = event.target.dataset.productId;
			const qty = Math.max(
				0,
				Math.min( 99, parseInt( event.target.value, 10 ) || 0 )
			);
			if ( qty > 0 ) {
				ctx.items[ productId ] = qty;
			} else {
				delete ctx.items[ productId ];
			}
		},
		updateField( event ) {
			getContext()[ event.target.dataset.field ] = event.target.value;
		},
		submit: withSyncEvent( function* ( event ) {
			event.preventDefault();
			const ctx = getContext();
			const form = event.target;

			const chosen = Object.entries( ctx.items );

			if ( ! chosen.length ) {
				ctx.error = 'Please choose at least one product.';
				return;
			}
			if ( ! ctx.name.trim() ) {
				ctx.error = 'Please enter your name.';
				return;
			}
			if ( ! ctx.pickupDate ) {
				ctx.error = 'Please choose a pickup date.';
				return;
			}
			if ( Array.isArray( ctx.allowedDays ) && ctx.allowedDays.length ) {
				const weekday = new Date(
					ctx.pickupDate + 'T12:00:00'
				).getDay();
				if ( ctx.allowedDays.indexOf( weekday ) === -1 ) {
					ctx.error =
						"That day isn't a pickup day. Pickup days: " +
						ctx.allowedLabel +
						'.';
					return;
				}
			}
			if (
				Array.isArray( ctx.blackouts ) &&
				ctx.blackouts.indexOf( ctx.pickupDate ) !== -1
			) {
				ctx.error =
					"We're closed that day — please choose another date.";
				return;
			}

			ctx.submitting = true;
			ctx.error = '';
			try {
				const fields = {
					name: ctx.name.trim(),
					email: ctx.email,
					phone: ctx.phone,
					pickup_date: ctx.pickupDate,
					note: ctx.note,
					location_id: ctx.locationId,
				};
				chosen.forEach( ( [ productId, qty ], line ) => {
					fields[ `items[${ line }][product_id]` ] = productId;
					fields[ `items[${ line }][qty]` ] = qty;
				} );

				const response = yield fetch(
					`${ ctx.restBase }/preorders`,
					yield formPost( form, fields )
				);
				const data = yield response.json();
				if ( ! response.ok ) {
					ctx.error =
						data.message ||
						'Something went wrong. Please try again.';
					ctx.submitting = false;
					return;
				}
				ctx.token = data.order?.token || '';
				ctx.payNote = data.payment?.note || ctx.payNote;
				ctx.payUrl = data.payment?.pay_url || '';
				ctx.submitted = true;

				if ( ctx.payUrl ) {
					// The panel stays behind for anyone who comes back.
					window.location.assign( ctx.payUrl );
				}
			} catch ( err ) {
				ctx.error = 'Could not reach the server. Please try again.';
				ctx.submitting = false;
			}
		} ),
	},
} );
