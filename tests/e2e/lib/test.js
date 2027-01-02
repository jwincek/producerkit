/**
 * What every browser test starts from.
 *
 * Import `test` and `expect` from here, not from Playwright: this `test` also
 * fails when a script on the page breaks, whether or not the test noticed.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { test: base, expect, request } = require( '@playwright/test' );
const { ADMIN, E2E_DIR, URL } = require( './site.js' );

let count = 0;

/**
 * A word no other test has used, for names and addresses.
 */
function unique() {
	return `${ process.pid }-${ Date.now() }-${ ++count }`;
}

/**
 * A day for an event, as the editor saves it.
 *
 * @param {number} days From today.
 * @param {string} time In 24 hours, such as '18:00'.
 */
function inDays( days, time = '18:00' ) {
	const day = new Date( Date.now() + days * 86_400_000 );

	return `${ day.toLocaleDateString( 'en-CA', {
		timeZone: 'America/New_York',
	} ) }T${ time }:00`;
}

/**
 * Whether WebKit only says that a page was left while it was still asking the
 * site for something, as the editor often is. It blames access control, which
 * never applies to a page's own site.
 *
 * @param {string} said
 */
function onlyLeft( said ) {
	return (
		said.startsWith( `Fetch API cannot load ${ URL }/` ) &&
		said.includes( ' due to access control checks.' )
	);
}

/**
 * Keep a window off the internet, and write down what breaks in it.
 *
 * @param {import('@playwright/test').BrowserContext} context
 * @param {string[]}                                  wrong
 */
async function watch( context, wrong ) {
	// Fonts, pictures and news from elsewhere are not what is tested.
	await context.route(
		( url ) => url.protocol.startsWith( 'http' ) && url.origin !== URL,
		( route ) => route.abort()
	);

	context.on( 'weberror', ( error ) => {
		const said = error.error().stack || String( error.error() );
		if ( ! onlyLeft( said ) ) {
			wrong.push( said );
		}
	} );
	context.on( 'response', async ( response ) => {
		if ( response.status() >= 500 ) {
			const what = `${ response.status() } from ${ response.url() }`;
			const at = wrong.push( what ) - 1;
			// What it said, unless the page is gone by now.
			const said = await response.text().catch( () => '' );
			wrong[ at ] = `${ what }: ${ said.slice( 0, 300 ) }`;
		}
	} );
}

const test = base.extend( {
	// See site/mu-plugin.php.
	extraHTTPHeaders: async ( {}, use ) => {
		await use( { 'X-E2E-Visitor': unique() } );
	},

	// What went wrong in any window of this test.
	wrong: async ( {}, use ) => {
		const wrong = [];
		await use( wrong );
		expect( wrong, 'Nothing breaks on the way' ).toEqual( [] );
	},

	context: async ( { context, wrong }, use ) => {
		await watch( context, wrong );
		await use( context );
	},

	// Somebody else, in a browser of their own. ADMIN is the owner, and
	// nothing is a visitor.
	somebodyElse: async ( { browser, wrong }, use ) => {
		const opened = [];

		await use( async ( storageState = { cookies: [], origins: [] } ) => {
			const context = await browser.newContext( {
				storageState,
				extraHTTPHeaders: { 'X-E2E-Visitor': unique() },
			} );
			opened.push( context );
			await watch( context, wrong );
			return context;
		} );
		for ( const context of opened ) {
			await context.close();
		}
	},

	// The owner, working through the REST API. For setting things up, and not
	// for what a test is about.
	owner: async ( {}, use ) => {
		const api = await request.newContext( {
			baseURL: URL,
			storageState: ADMIN,
		} );
		const nonce = await (
			await api.get( '/wp-admin/admin-ajax.php?action=rest-nonce' )
		).text();

		const ask = async ( method, route, data ) => {
			const answer = await api.fetch( `/wp-json${ route }`, {
				method,
				data,
				headers: { 'X-WP-Nonce': nonce },
			} );
			expect(
				answer.ok(),
				`${ method } ${ route }: ${ await answer.text() }`
			).toBe( true );
			return answer.json();
		};

		await use( {
			get: ( route ) => ask( 'GET', route ),
			/**
			 * Publish something.
			 *
			 * @param {string} what 'events', 'products', 'pages' and so on, as its address has it.
			 * @param {Object} post Its title, meta and so on.
			 */
			publish: ( what, post ) =>
				ask(
					'POST',
					`/${
						'pages' === what ? 'wp/v2' : 'producerkit/v1'
					}/${ what }`,
					{ status: 'publish', ...post }
				),
			/**
			 * Change something, at an address under producerkit/v1.
			 *
			 * @param {string} route
			 * @param {Object} data
			 */
			change: ( route, data ) =>
				ask( 'PATCH', `/producerkit/v1/${ route }`, data ),
		} );
		await api.dispose();
	},

	// Wait for an email to somebody. Gives its subject and its message.
	emailTo: async ( {}, use ) => {
		const folder = path.join( E2E_DIR, 'mail' );
		const sent = ( address ) =>
			( fs.existsSync( folder ) ? fs.readdirSync( folder ) : [] )
				.sort()
				.map( ( file ) =>
					JSON.parse( fs.readFileSync( path.join( folder, file ) ) )
				)
				.filter( ( { to } ) => to.includes( address ) );

		await use( async ( address ) => {
			await expect
				.poll( () => sent( address ).length, `Email to ${ address }` )
				.toBeGreaterThan( 0 );
			return sent( address ).pop();
		} );
	},
} );

/**
 * The address of a link in an email.
 *
 * @param {{message: string}} email
 * @param {string}            part  Something the address contains.
 */
function linkIn( { message }, part ) {
	const found = [ ...message.matchAll( /href="([^"]+)"/g ) ]
		.map( ( [ , href ] ) =>
			href.replaceAll( '&#038;', '&' ).replaceAll( '&amp;', '&' )
		)
		.find( ( href ) => href.includes( part ) );
	expect( found, `A link with ${ part } in the email` ).toBeTruthy();
	return found;
}

// One pixel, which is a real picture to whoever checks.
const picture = {
	name: 'sketch.png',
	mimeType: 'image/png',
	buffer: Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
		'base64'
	),
};

module.exports = { test, expect, ADMIN, inDays, linkIn, picture, unique };
