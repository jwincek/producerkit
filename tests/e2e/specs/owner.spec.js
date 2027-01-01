/**
 * What an owner does: open and close the studio, and add an event.
 */

const { test, expect, ADMIN, inDays, unique } = require( '../lib/test.js' );
const {
	canvas,
	openEditor,
	openPanel,
	save,
	settings,
} = require( '../lib/editor.js' );

test.use( { storageState: ADMIN } );

test( 'the button in the top bar closes a place, and opens it again', async ( {
	page,
	owner,
	somebodyElse,
} ) => {
	const place = await owner.publish( 'locations', {
		title: `Mill Shop ${ unique() }`,
		meta: { _pkit_location_type: 'studio', _pkit_is_open: true },
	} );
	const seen = await ( await somebodyElse() ).newPage();
	await seen.goto( place.link );
	await expect( seen.getByText( 'Open Now' ) ).toBeVisible();

	await page.goto( '/' );
	const bar = page.locator( '#wpadminbar' );
	const own = bar.locator( `#wp-admin-bar-pkit-location-${ place.id }` );
	const press = async ( name ) => {
		await bar.locator( '#wp-admin-bar-pkit-locations > .ab-item' ).hover();
		await own.locator( '> .ab-item' ).hover();
		await own.getByRole( 'menuitem', { name } ).click();
	};

	await press( 'Mark as closed' );
	await expect( own.getByText( 'Mark as open' ) ).toBeAttached();
	await seen.reload();
	await expect( seen.getByText( 'Closed', { exact: true } ) ).toBeVisible();

	await press( 'Mark as open' );
	await expect( own.getByText( 'Mark as closed' ) ).toBeAttached();
	await seen.reload();
	await expect( seen.getByText( 'Open Now' ) ).toBeVisible();
} );

test( 'an event is added with a date and RSVPs', async ( { page } ) => {
	const title = `Print Fair ${ unique() }`;
	const day = inDays( 30, '14:00' );

	await openEditor( page, 'pkit_event' );
	await ( await canvas( page ) )
		.getByRole( 'textbox', { name: 'Add title' } )
		.fill( title );

	const sidebar = settings( page );

	await openPanel( page, 'Event Details' );
	await sidebar
		.locator( 'input[type="date"]' )
		.first()
		.fill( day.slice( 0, 10 ) );
	await sidebar.locator( 'input[type="time"]' ).first().fill( '14:00' );
	await openPanel( page, 'RSVP Settings' );
	await sidebar.getByLabel( 'Enable RSVPs' ).check();

	const link = await save( page );

	// Still there when it is opened again.
	await page.reload();
	await openPanel( page, 'Event Details' );
	await expect( sidebar.locator( 'input[type="date"]' ).first() ).toHaveValue(
		day.slice( 0, 10 )
	);
	await expect( sidebar.locator( 'input[type="time"]' ).first() ).toHaveValue(
		'14:00'
	);

	await page.goto( link );
	await expect( page.getByText( /2:00\s?pm/i ).first() ).toBeVisible();
	await expect(
		page.getByRole( 'form', { name: /^RSVP for/ } )
	).toBeVisible();
} );

for ( const [ type, panels, label, value ] of [
	[
		'pkit_product',
		[ 'Product Details', 'Sources', 'Trade Details' ],
		'Price',
		'$45',
	],
	[
		'pkit_location',
		[ 'Location Details', 'Schedule & Season', 'Payment Options' ],
		'Address',
		'5 Ferry Road',
	],
	[
		'pkit_source',
		[ 'Source Details', 'Provenance' ],
		'Printer or Supplier',
		'Mill Street Press',
	],
] ) {
	test( `what is typed beside a ${ type } is kept`, async ( { page } ) => {
		await openEditor( page, type );
		await ( await canvas( page ) )
			.getByRole( 'textbox', { name: 'Add title' } )
			.fill( `Something ${ unique() }` );
		// Each of them is drawn, and not only the one that is filled in.
		for ( const name of panels ) {
			await openPanel( page, name );
		}
		await settings( page )
			.getByLabel( label, { exact: true } )
			.fill( value );
		await save( page );

		await page.reload();
		await openPanel( page, panels[ 0 ] );
		await expect(
			settings( page ).getByLabel( label, { exact: true } )
		).toHaveValue( value );
	} );
}
