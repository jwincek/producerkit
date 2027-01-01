/**
 * Before any test: sign in as the owner once, for every test that needs to be.
 */

const { request } = require( '@playwright/test' );
const { ADMIN, URL } = require( './site.js' );

module.exports = async () => {
	const visitor = await request.newContext( { baseURL: URL } );

	// The first visit sets the cookie that WordPress checks for.
	await visitor.get( '/wp-login.php' );
	// The name and password are in site/install.php.
	const answer = await visitor.post( '/wp-login.php', {
		form: { log: 'admin', pwd: 'password', redirect_to: '/wp-admin/' },
	} );

	if ( ! answer.url().includes( '/wp-admin/' ) ) {
		throw new Error( `Could not sign in: ended at ${ answer.url() }` );
	}

	await visitor.storageState( { path: ADMIN } );
	await visitor.dispose();
};
