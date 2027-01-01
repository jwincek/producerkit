/**
 * What a visitor sees of a place: whether it is open, and how to pay there.
 */

const { test, expect, unique } = require( '../lib/test.js' );

const block = ( name, attributes ) =>
	`<!-- wp:producerkit/${ name } ${ JSON.stringify( attributes ) } /-->`;

test( 'a banner left open notices that the place has closed', async ( {
	page,
	owner,
} ) => {
	const place = await owner.publish( 'locations', {
		title: `Ferry Kiosk ${ unique() }`,
		meta: { _pkit_location_type: 'studio', _pkit_is_open: true },
	} );
	const { link } = await owner.publish( 'pages', {
		title: `Find us ${ unique() }`,
		content: block( 'open-closed-banner', {
			locationId: place.id,
			pollingEnabled: true,
		} ),
	} );
	const banner = page.locator( '.pkit-open-closed-banner' );

	// A minute goes by in half a second. Playwright can change the clock too,
	// but WordPress's scripts break without the browser's own.
	await page.addInitScript( () => {
		const { setInterval } = window;
		window.setInterval = ( run, wait, ...rest ) =>
			setInterval( run, 60_000 === wait ? 500 : wait, ...rest );
	} );
	await page.goto( link );
	await expect( banner ).toContainText( 'Open' );

	await owner.change( `locations/${ place.id }/status`, { is_open: false } );
	await expect( banner ).toContainText( 'Closed' );
} );

test( 'a code to pay with is drawn', async ( { page, owner } ) => {
	const place = await owner.publish( 'locations', {
		title: `Market Stall ${ unique() }`,
		meta: {
			_pkit_location_type: 'market',
			_pkit_payment_methods: JSON.stringify( [
				{ type: 'venmo', value: 'mill-street-studio', label: '' },
			] ),
		},
	} );
	const { link } = await owner.publish( 'pages', {
		title: `Pay us ${ unique() }`,
		content: block( 'location-info', {
			locationId: place.id,
			showQR: true,
		} ),
	} );

	await page.goto( link );
	const code = page.locator( '[data-pkit-qr]' );
	await expect( code ).toHaveAttribute(
		'data-pkit-qr',
		/mill-street-studio/
	);
	await expect( code.locator( 'svg path, svg rect' ).first() ).toBeVisible();
} );
