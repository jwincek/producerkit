/**
 * Event List — the filtering that belongs to the list block alone.
 *
 * RSVP lives in ./rsvp.js because the Event Card needs it too; type filtering
 * only makes sense where there is a list to filter.
 */

import { store, getContext } from '@wordpress/interactivity';
import { NAMESPACE } from '../store.js';
import './rsvp.js';

// The chosen type is `activeEventType` in the list's own context, set by its
// render.php, so two lists on one page don't filter each other.
const { state } = store( NAMESPACE, {
	state: {
		/** Drives data-wp-class and aria-pressed on each filter button. */
		get isEventTypeActive() {
			const ctx = getContext();
			return ctx.activeEventType === ctx.filterType;
		},

		/** For an event, and for a section with the types of all its events. */
		get isEventHidden() {
			const ctx = getContext();
			// An Event Card on its own has no list around it, so no choice.
			if ( ! ctx.activeEventType ) {
				return false;
			}
			return ! ctx.eventTypes.includes( ctx.activeEventType );
		},
	},

	actions: {
		setEventTypeFilter() {
			const ctx = getContext();
			ctx.activeEventType = ctx.filterType;
		},
	},
} );

export { state };
