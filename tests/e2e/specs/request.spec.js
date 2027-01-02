/**
 * A client asks for a piece of work, and sends a picture with the request.
 */

const { test, expect, ADMIN, picture, unique } = require( '../lib/test.js' );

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

test( 'choosing a website brings out its questions and budgets', async ( {
	page,
	somebodyElse,
} ) => {
	const name = `Rowan Hill ${ unique() }`;

	await page.goto( '/commission/' );
	const type = page.getByLabel( 'Type of project' );
	const pages = page.getByLabel( /^Which pages/ );
	const medium = page.getByLabel( 'Medium' );
	const budget = page.getByLabel( 'Budget' );
	const ranges = () =>
		budget
			.locator( 'option' )
			.evaluateAll( ( all ) => all.map( ( one ) => one.value ) );

	await expect( pages ).toBeHidden();
	expect( await ranges() ).toContain( '500-plus' );
	await budget.selectOption( '200-500' );

	await type.selectOption( 'Website' );
	await expect( pages ).toBeVisible();
	await expect( medium ).toBeHidden();
	expect( await ranges() ).toContain( '1000-2500' );
	expect( await ranges() ).not.toContain( '200-500' );
	await expect( budget ).toHaveValue( '' );

	// Changing your mind takes them away, and what was typed isn't sent.
	await pages.fill( 'Home and About' );
	await type.selectOption( 'Poster' );
	await expect( pages ).toBeHidden();
	await expect( medium ).toBeVisible();
	expect( await ranges() ).toContain( '200-500' );
	expect(
		await page.evaluate( () => [
			...new FormData(
				document.querySelector( '.pkit-commission-form__form' )
			).keys(),
		] )
	).not.toContain( 'answers[pages]' );

	await type.selectOption( 'Website' );
	await expect( pages ).toHaveValue( 'Home and About' );
	await page.getByLabel( /new website, or a redesign/ ).selectOption( 'new' );
	await page.getByLabel( /address of your website/ ).fill( 'rowan.example' );
	await page.getByLabel( /^Who will build it/ ).fill( 'My developer' );
	await page.getByLabel( 'Logo' ).check();
	await page.getByLabel( 'Fonts' ).check();
	await budget.selectOption( '1000-2500' );

	await page.getByLabel( /^Your name/ ).fill( name );
	await page.getByLabel( /^Email/ ).fill( 'rowan@example.test' );
	await page.getByLabel( /^What would you like made/ ).fill( 'A calm site.' );
	await page.getByRole( 'button', { name: 'Send request' } ).click();
	await expect( page.getByRole( 'status' ) ).toContainText(
		'your request is in'
	);

	const desk = await ( await somebodyElse( ADMIN ) ).newPage();
	await desk.goto( '/wp-admin/admin.php?page=producerkit-commissions' );
	const row = desk.getByRole( 'row', { name: new RegExp( name ) } ).first();
	for ( const said of [
		'Home and About',
		'A new website',
		'My developer',
		'Logo, Fonts',
		'$1,000 – $2,500',
	] ) {
		await expect( row ).toContainText( said );
	}
	await expect(
		row.getByRole( 'link', { name: 'https://rowan.example' } )
	).toHaveAttribute( 'href', 'https://rowan.example' );
} );

// The amounts are the whole site's, and other tests are reading them. So these
// are left as they are, and keep the range that the test above chooses.
test( 'the owner changes what budgets a website is offered', async ( {
	page,
	somebodyElse,
} ) => {
	const desk = await ( await somebodyElse( ADMIN ) ).newPage();
	await desk.goto( '/wp-admin/admin.php?page=producerkit-commissions' );
	await desk.getByText( 'Budget choices on your request form' ).click();

	const website = desk.getByRole( 'group', { name: 'Website' } );
	const amounts = website.getByRole( 'spinbutton' );
	for ( let i = 0; i < ( await amounts.count() ); i++ ) {
		await amounts.nth( i ).fill( [ '2500', '1000' ][ i ] || '' );
	}
	await desk.getByRole( 'button', { name: 'Save budget choices' } ).click();

	await expect( desk.getByText( 'Budget choices saved.' ) ).toBeVisible();
	await expect( website ).toContainText(
		'Under $1,000 · $1,000 – $2,500 · $2,500+'
	);

	await page.goto( '/commission/' );
	await page.getByLabel( 'Type of project' ).selectOption( 'Website' );
	await expect( page.getByLabel( 'Budget' ) ).toContainText( '$2,500+' );
} );
