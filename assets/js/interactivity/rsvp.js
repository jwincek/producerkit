/**
 * Event RSVP — shared by the Event List and Event Card blocks.
 *
 * One implementation, deliberately. These two blocks previously each carried
 * their own copy of this logic while registering into the same store
 * namespace, which had two consequences: the copies drifted (only the list
 * recorded is_full, so an RSVP from a card never learned the event had just
 * filled), and on a page holding both blocks whichever module loaded second
 * overwrote the other's actions for both.
 */

import { store, getContext, withSyncEvent } from '@wordpress/interactivity';
import { NAMESPACE, request, formPost } from '../store.js';

store( NAMESPACE, {
	actions: {
		updateRsvpName( event ) {
			getContext().rsvpName = event.target.value;
		},

		updateRsvpEmail( event ) {
			getContext().rsvpEmail = event.target.value;
		},

		updateRsvpSize( event ) {
			const ctx = getContext();
			ctx.rsvpSize = Math.max(
				1,
				parseInt( event.target.value, 10 ) || 1
			);
		},

		submitRsvp: withSyncEvent( function* ( event ) {
			event.preventDefault();
			const ctx = getContext();
			const form = event.target;

			ctx.submitting = true;
			ctx.rsvpError = '';

			const { ok, data } = yield request(
				`/events/${ ctx.eventId }/rsvp`,
				yield formPost( form, {
					name: ctx.rsvpName.trim(),
					email: ctx.rsvpEmail.trim(),
					party_size: ctx.rsvpSize,
				} )
			);

			if ( ! ok ) {
				ctx.rsvpError = data.message || 'Something went wrong.';
				ctx.submitting = false;
				return;
			}

			ctx.rsvpSubmitted = true;
			ctx.rsvpMessage = data.message || "You're on the list!";
			ctx.rsvpToken = data.rsvp?.token || '';
			ctx.rsvpSummary = data.summary?.text ?? ctx.rsvpSummary;
			ctx.submitting = false;
		} ),

		*cancelRsvp() {
			const ctx = getContext();
			if ( ! ctx.rsvpToken ) {
				return;
			}

			const { ok, data } = yield request( `/rsvp/${ ctx.rsvpToken }`, {
				method: 'DELETE',
			} );

			if ( ! ok ) {
				return;
			}

			ctx.rsvpSummary = data.summary?.text ?? ctx.rsvpSummary;
			ctx.rsvpSubmitted = false;
			ctx.rsvpMessage = '';
			ctx.rsvpToken = '';
			ctx.rsvpName = '';
			ctx.rsvpSize = 1;
		},
	},
} );
