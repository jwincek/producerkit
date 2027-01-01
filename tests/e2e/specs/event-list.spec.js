/**
 * Choosing what kind of event to see.
 *
 * The Calendar page has two lists. The first also shows what is over.
 */

const { test, expect } = require( '../lib/test.js' );

test( 'a visitor sees one kind of event, and then all of them', async ( {
	page,
} ) => {
	await page.goto( '/calendar/' );
	const list = page.locator( '.pkit-event-list' ).first();
	const event = ( name ) => list.getByRole( 'heading', { name } );
	const choose = ( name ) =>
		list.getByRole( 'button', { name, exact: true } );

	await expect( event( 'Linocut Evening' ) ).toBeVisible();
	await expect( event( 'Winter Market' ) ).toBeVisible();

	await choose( 'Market' ).click();
	await expect( choose( 'Market' ) ).toHaveAttribute(
		'aria-pressed',
		'true'
	);
	await expect( event( 'Winter Market' ) ).toBeVisible();
	await expect( event( 'Linocut Evening' ) ).toBeHidden();
	// Nothing in it is a market, so its heading goes too.
	await expect( event( 'Past Events' ) ).toBeHidden();

	await choose( 'Workshop' ).click();
	await expect( event( 'Linocut Evening' ) ).toBeVisible();
	await expect( event( 'Winter Market' ) ).toBeHidden();
	await expect( event( 'Autumn Workshop' ) ).toBeVisible();

	await choose( 'All Events' ).click();
	await expect( event( 'Winter Market' ) ).toBeVisible();
	await expect( event( 'Linocut Evening' ) ).toBeVisible();
} );

test( 'a choice in one list leaves the other alone', async ( { page } ) => {
	await page.goto( '/calendar/' );
	const [ first, second ] = await page.locator( '.pkit-event-list' ).all();

	await first.getByRole( 'button', { name: 'Market', exact: true } ).click();

	await expect(
		first.getByRole( 'heading', { name: 'Linocut Evening' } )
	).toBeHidden();
	await expect(
		second.getByRole( 'heading', { name: 'Linocut Evening' } )
	).toBeVisible();
} );
