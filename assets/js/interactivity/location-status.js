/**
 * Open or Closed Banner — Interactivity API view module.
 *
 * Asks once a minute whether the location is still open, when the block says to.
 * The server sends the words along with the answer, so nothing here is
 * written in English.
 *
 * Registers into the shared producerkit store; see ../store.js.
 *
 * Context (per-block instance, set via data-wp-context in render.php):
 *   - locationId      (number)  — the location's post ID
 *   - isOpen          (boolean) — current open/closed state
 *   - inSeason        (boolean) — whether within season boundaries
 *   - statusLabel     (string)  — "Open Now" or "Closed"
 *   - statusMessage   (string)  — custom message from the operator
 *   - nextOpen        (string)  — "Next open: …", or nothing
 *   - updated         (string)  — "Updated … ago", or nothing
 *   - restBase        (string)  — REST API base URL
 */

import { store, getContext } from '@wordpress/interactivity';
import { NAMESPACE, request } from '../store.js';

const POLL_INTERVAL = 60000; // 60 seconds

store( NAMESPACE, {
	actions: {
		*refreshStatus() {
			const ctx = getContext();
			if ( ! ctx.locationId ) {
				return;
			}

			const { ok, data } = yield request(
				`/locations/${ ctx.locationId }/info`
			);

			// What the page already says beats an error read as "Closed".
			if ( ! ok ) {
				return;
			}

			ctx.isOpen = !! data.is_open;
			ctx.inSeason = !! data.in_season;
			ctx.statusLabel = data.text.status;
			ctx.statusMessage = data.status_message || '';
			ctx.nextOpen = data.text.next_open;
			ctx.updated = data.text.updated;
		},
	},
} );

// A banner that refreshes listens for this, through data-wp-on-window. Not
// data-wp-init: WordPress 6.9 can set a block up before this file arrives, and
// then it finds no callback and says nothing.
setInterval(
	() => window.dispatchEvent( new Event( 'pkit-location-refresh' ) ),
	POLL_INTERVAL
);
