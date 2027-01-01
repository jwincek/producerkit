/**
 * A customer orders something ahead, to pay for when they collect it.
 */

const { test, expect, ADMIN, inDays, unique } = require( '../lib/test.js' );

const form = ( page ) => page.getByRole( 'region', { name: 'Pre-order form' } );

test( 'a customer orders, and the owner sees it', async ( {
	page,
	somebodyElse,
} ) => {
	const name = `Robin Reed ${ unique() }`;

	await page.goto( '/pre-order/' );
	// Sold out, so it can't be ordered.
	await expect( form( page ).getByLabel( /Night Train/ ) ).toHaveCount( 0 );

	await form( page )
		.getByLabel( /Foggy Harbor/ )
		.fill( '2' );
	await form( page ).getByLabel( /^Name/ ).fill( name );
	await form( page ).getByLabel( /Email/ ).fill( 'robin@example.test' );
	await form( page )
		.getByLabel( /^Pickup date/ )
		.fill( inDays( 5 ).slice( 0, 10 ) );
	await form( page )
		.getByRole( 'button', { name: 'Place Pre-Order' } )
		.click();

	await expect(
		page.getByRole( 'heading', { name: 'Pre-order received!' } )
	).toBeVisible();

	// The link they are given works.
	await page.getByRole( 'link', { name: /pkit_preorder/ } ).click();
	await expect( page.getByText( 'Foggy Harbor' ) ).toBeVisible();

	const owner = await somebodyElse( ADMIN );
	const desk = await owner.newPage();
	await desk.goto( '/wp-admin/admin.php?page=producerkit-preorders' );
	await expect(
		desk.getByRole( 'row', { name: new RegExp( name ) } )
	).toContainText( 'Foggy Harbor' );
} );

test( 'an order for nothing is sent back', async ( { page } ) => {
	await page.goto( '/pre-order/' );
	await form( page ).getByLabel( /^Name/ ).fill( 'Sam Hill' );
	await form( page )
		.getByLabel( /^Pickup date/ )
		.fill( inDays( 5 ).slice( 0, 10 ) );
	await form( page )
		.getByRole( 'button', { name: 'Place Pre-Order' } )
		.click();

	await expect( page.getByRole( 'alert' ) ).toHaveText(
		'Please choose at least one product.'
	);
} );
