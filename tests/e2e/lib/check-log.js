/**
 * After every test: PHP should have had nothing to complain about.
 *
 * A warning doesn't stop a page, so a test that reads the page misses it.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { E2E_DIR } = require( './site.js' );

module.exports = async () => {
	const log = path.join( E2E_DIR, 'debug.log' );
	const said = fs.existsSync( log )
		? fs.readFileSync( log, 'utf8' ).trim()
		: '';

	if ( said ) {
		const lines = [
			...new Set( said.replace( /^\[.*?\] /gm, '' ).split( '\n' ) ),
		];
		throw new Error(
			`PHP complained while the tests ran:\n${ lines
				.slice( 0, 20 )
				.join( '\n' ) }`
		);
	}
};
