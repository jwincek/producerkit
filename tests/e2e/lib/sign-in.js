/**
 * Before any test: sign in every owner once, for the tests that need to be.
 */

const { request } = require( '@playwright/test' );
const { session, URL } = require( './site.js' );

async function signIn( worker ) {
	const visitor = await request.newContext( { baseURL: URL } );

	// The first visit sets the cookie that WordPress checks for.
	await visitor.get( '/wp-login.php' );
	// The names and the password are in site/install.php.
	const answer = await visitor.post( '/wp-login.php', {
		form: {
			log: `owner-${ worker }`,
			pwd: 'password',
			redirect_to: '/wp-admin/',
		},
	} );

	if ( ! answer.url().includes( '/wp-admin/' ) ) {
		throw new Error(
			`Could not sign in as owner-${ worker }: ended at ${ answer.url() }`
		);
	}

	await visitor.storageState( { path: session( worker ) } );
	await visitor.dispose();
}

module.exports = async ( { workers } ) => {
	await Promise.all(
		Array.from( { length: workers }, ( _, worker ) => signIn( worker ) )
	);
};
