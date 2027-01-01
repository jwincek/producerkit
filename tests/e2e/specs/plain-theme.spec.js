/**
 * The blocks in a theme that has no blocks of its own.
 *
 * WordPress loads the Interactivity API for its menu, so in most themes it is
 * there whether or not our blocks ask for it. Here they have to ask.
 */

const { test, expect, inDays, unique } = require( '../lib/test.js' );

const plain = ( link ) => `${ link }${ link.includes( '?' ) ? '&' : '?' }plain`;

test.afterEach( async ( { page } ) => {
	// It really was that theme, and not one with a menu.
	await expect( page.locator( 'body.wp-theme-plain-theme' ) ).toHaveCount(
		1
	);
} );

test( 'a visitor chooses a kind of event', async ( { page } ) => {
	await page.goto( plain( '/calendar/' ) );
	const list = page.locator( '.pkit-event-list' ).first();

	await list.getByRole( 'button', { name: 'Market', exact: true } ).click();

	await expect(
		list.getByRole( 'heading', { name: 'Linocut Evening' } )
	).toBeHidden();
} );

test( 'a visitor asks the board for what is sold out', async ( { page } ) => {
	await page.goto( plain( '/board/' ) );
	const work = page.getByText( 'Night Train', { exact: true } );
	await expect( work ).toBeHidden();

	await page
		.getByRole( 'button', { name: /^Show Sold out again$/i } )
		.click();

	await expect( work ).toBeVisible();
} );

test( 'a customer is told what an order needs', async ( { page } ) => {
	await page.goto( plain( '/pre-order/' ) );
	const form = page.getByRole( 'region', { name: 'Pre-order form' } );
	await form.getByLabel( /^Name/ ).fill( 'Sam Hill' );
	await form.getByLabel( /^Pickup date/ ).fill( inDays( 5 ).slice( 0, 10 ) );

	await form.getByRole( 'button', { name: 'Place Pre-Order' } ).click();

	await expect( page.getByRole( 'alert' ) ).toHaveText(
		'Please choose at least one product.'
	);
} );

test( "a guest books from the event's own page", async ( { page, owner } ) => {
	const { link } = await owner.publish( 'events', {
		title: `Open Studio ${ unique() }`,
		meta: {
			_pkit_start_datetime: inDays( 9 ),
			_pkit_rsvp_enabled: true,
		},
	} );
	await page.goto( plain( link ) );

	const form = page.getByRole( 'form', { name: /^RSVP for/ } );
	await form.getByLabel( 'Your name' ).fill( 'Robin Reed' );
	await form.getByRole( 'button' ).click();

	await expect( page.getByText( '1 person coming' ) ).toBeVisible();
} );

test( 'the banner runs', async ( { page, owner } ) => {
	// A script that can't start is written down, and fails the test.
	const { link } = await owner.publish( 'pages', {
		title: `Banner ${ unique() }`,
		content: '<!-- wp:producerkit/open-closed-banner /-->',
	} );

	await page.goto( plain( link ), { waitUntil: 'load' } );

	await expect( page.locator( '.pkit-open-closed-banner' ) ).toBeVisible();
} );
