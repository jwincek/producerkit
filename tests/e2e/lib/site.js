/**
 * Where the browser tests' site is.
 */

const os = require( 'os' );
const path = require( 'path' );

const E2E_DIR =
	process.env.E2E_DIR || path.join( os.tmpdir(), 'producerkit-e2e' );
const PORT = Number( process.env.E2E_PORT || 8899 );

module.exports = {
	E2E_DIR,
	PORT,
	URL: `http://127.0.0.1:${ PORT }`,
	/** The owner's session, saved by sign-in.js. */
	ADMIN: path.join( E2E_DIR, 'admin.json' ),
};
