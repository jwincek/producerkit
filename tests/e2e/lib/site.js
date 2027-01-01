/**
 * Where the browser tests' site is.
 */

const os = require( 'os' );
const path = require( 'path' );

const E2E_DIR =
	process.env.E2E_DIR || path.join( os.tmpdir(), 'producerkit-e2e' );
const PORT = Number( process.env.E2E_PORT || 8899 );

/**
 * Where an owner's session is saved. Each worker has an owner to itself: the
 * editor saves its preferences to the account, and WordPress answers with a
 * server error when two windows do so at the same moment.
 *
 * @param {number|string} worker
 */
const session = ( worker ) => path.join( E2E_DIR, `owner-${ worker }.json` );

module.exports = {
	E2E_DIR,
	PORT,
	URL: `http://127.0.0.1:${ PORT }`,
	/** The session of the owner this worker tests as, saved by sign-in.js. */
	ADMIN: session( process.env.TEST_PARALLEL_INDEX || 0 ),
	session,
};
