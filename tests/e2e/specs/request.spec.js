/**
 * A client asks for a piece of work, and sends a picture with the request.
 */

const { test, expect, ADMIN, unique } = require( '../lib/test.js' );

// One pixel, which is a real picture to whoever checks.
const picture = {
	name: 'sketch.png',
	mimeType: 'image/png',
	buffer: Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
		'base64'
	),
};

test( 'a client sends a picture that only the owner can open', async ( {
	page,
	somebodyElse,
} ) => {
	const name = `Ash Wood ${ unique() }`;

	await page.goto( '/commission/' );
	await page.getByLabel( /^Your name/ ).fill( name );
	await page.getByLabel( /^Email/ ).fill( 'ash@example.test' );
	await page
		.getByLabel( /^What would you like made/ )
		.fill( 'A poster for our spring fair.' );
	await page.getByLabel( /^Files/ ).setInputFiles( picture );
	await page.getByRole( 'button', { name: 'Send request' } ).click();

	await expect( page.getByRole( 'status' ) ).toContainText(
		'your request is in'
	);
	await expect( page.getByLabel( /^Your name/ ) ).toBeHidden();

	const owner = await somebodyElse( ADMIN );
	const desk = await owner.newPage();
	await desk.goto( '/wp-admin/admin.php?page=producerkit-commissions' );
	const row = desk.getByRole( 'row', { name: new RegExp( name ) } ).first();
	await expect( row ).toContainText( 'A poster for our spring fair.' );

	const link = row.getByRole( 'link', { name: /sketch\.png/ } );
	await expect( link ).toBeVisible();
	const file = await link.getAttribute( 'href' );
	expect( ( await owner.request.get( file ) ).status() ).toBe( 200 );
	expect(
		( await ( await owner.request.get( file ) ).body() ).equals(
			picture.buffer
		)
	).toBe( true );
	expect(
		( await page.request.get( file, { maxRedirects: 0 } ) ).status()
	).not.toBe( 200 );
} );

test( 'a file of the wrong kind is refused before it is sent', async ( {
	page,
} ) => {
	await page.goto( '/commission/' );
	let sent = 0;
	page.on( 'request', ( r ) => {
		sent += 'POST' === r.method() ? 1 : 0;
	} );

	await page.getByLabel( /^Your name/ ).fill( 'Ash Wood' );
	await page.getByLabel( /^Email/ ).fill( 'ash@example.test' );
	await page.getByLabel( /^What would you like made/ ).fill( 'A poster.' );
	await page.getByLabel( /^Files/ ).setInputFiles( {
		name: 'prices.exe',
		mimeType: 'application/octet-stream',
		buffer: Buffer.from( 'MZ' ),
	} );
	await expect( page.getByRole( 'status' ) ).toContainText( 'prices.exe' );

	await page.getByRole( 'button', { name: 'Send request' } ).click();
	await expect( page.getByLabel( /^Files/ ) ).toBeFocused();
	expect( sent ).toBe( 0 );
} );
