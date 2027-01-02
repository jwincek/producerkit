/**
 * What an owner does with the work that comes in, on ProducerKit's own screens.
 */

const {
	test,
	expect,
	ADMIN,
	inDays,
	linkIn,
	picture,
	unique,
} = require( '../lib/test.js' );

test.use( { storageState: ADMIN } );

const screen = ( name ) => `/wp-admin/admin.php?page=producerkit-${ name }`;
const rowOf = ( page, name ) =>
	page.getByRole( 'row', { name: new RegExp( name ) } ).first();

/**
 * Send something in, as somebody who isn't signed in.
 *
 * @param {import('@playwright/test').BrowserContext} visitor
 * @param {string}                                    route   Under producerkit/v1.
 * @param {Object}                                    data
 */
async function sendIn( visitor, route, data ) {
	const answer = await visitor.request.post(
		`/wp-json/producerkit/v1/${ route }`,
		{ data }
	);
	expect( answer.ok(), await answer.text() ).toBe( true );
}

test( 'what is for sale this week is filled in and saved', async ( {
	page,
	owner,
} ) => {
	const title = `Tide Table ${ unique() }`;
	await owner.publish( 'products', { title } );
	await page.goto( screen( 'availability' ) );
	const row = rowOf( page, title );
	const status = row.getByRole( 'combobox' );
	const note = row.getByRole( 'textbox' );
	await expect(
		page.getByRole( 'button', { name: 'Save All Changes' } )
	).toBeDisabled();

	await status.selectOption( 'Limited' );
	await note.fill( 'Two left' );
	await page.getByRole( 'button', { name: 'Save 1 Change' } ).click();

	await expect( page.getByText( 'All changes saved.' ) ).toBeVisible();
	await page.reload();
	await expect( status ).toHaveValue( 'limited' );
	await expect( note ).toHaveValue( 'Two left' );

	// What it says now is what this puts back.
	await status.selectOption( 'Sold out' );
	await page.getByRole( 'button', { name: 'Copy Last Week' } ).click();

	await expect( page.getByText( /^Copied 1 item/ ) ).toBeVisible();
	await expect( status ).toHaveValue( 'limited' );
} );

test( 'a quote shows what it comes to, and is sent', async ( {
	page,
	somebodyElse,
	emailTo,
} ) => {
	const name = `Ash Wood ${ unique() }`;
	const email = `ash-${ unique() }@example.test`;
	await sendIn( await somebodyElse(), 'commissions', {
		name,
		email,
		description: 'A poster for our spring fair.',
	} );
	await page.goto( screen( 'commissions' ) );
	const row = rowOf( page, name );

	await row.getByRole( 'button', { name: 'Send quote' } ).click();
	await expect(
		page.getByText( 'Enter a price before sending the quote.' )
	).toBeVisible();

	await row.getByLabel( 'Price ($)' ).fill( '90' );
	await row.getByLabel( 'Up front', { exact: true } ).fill( '50' );
	await expect(
		row.getByText(
			'$45.00 when they accept, $45.00 when the piece is finished'
		)
	).toBeVisible();
	await row.getByLabel( 'Up front', { exact: true } ).fill( '120' );
	await expect(
		row.getByText( 'That is more than the price.' )
	).toBeVisible();
	await row.getByLabel( 'Up front', { exact: true } ).fill( '50' );
	await row.getByRole( 'button', { name: 'Send quote' } ).click();

	await expect(
		row.getByRole( 'button', { name: 'Re-quote' } )
	).toBeVisible();
	await expect( row ).toContainText( '$90.00' );
	expect( ( await emailTo( email ) ).message ).toContain( '$90.00' );
} );

test( 'a quote is split into more than two payments', async ( {
	page,
	somebodyElse,
	emailTo,
} ) => {
	const name = `Ash Wood ${ unique() }`;
	const email = `ash-${ unique() }@example.test`;
	const visitor = await somebodyElse();
	for ( const who of [ `Next ${ name }`, name ] ) {
		await sendIn( visitor, 'commissions', {
			name: who,
			email,
			description: 'A website for our gallery.',
		} );
	}
	await page.goto( screen( 'commissions' ) );
	const row = rowOf( page, `^${ name }` );
	const add = row.getByRole( 'button', { name: 'Add a payment in between' } );
	const between = row.getByRole( 'group', { name: 'Payment in between' } );
	const due = ( stage ) => stage.getByLabel( 'When it is due' );
	const amount = ( stage ) => stage.getByLabel( 'How much' );

	await row.getByLabel( 'Price ($)' ).fill( '1000' );
	await row.getByLabel( 'Up front', { exact: true } ).fill( '50' );
	await add.click();
	await expect( due( between ) ).toBeFocused();
	await due( between ).fill( 'When the design is approved' );
	await amount( between ).fill( '25' );
	const comesTo = row.locator( '.pkit-split' );
	await expect( comesTo ).toHaveText(
		'$500.00 when they accept\n$250.00: When the design is approved\n$250.00 when the piece is finished',
		{ useInnerText: true }
	);

	// Four at most, and too much is said before it is sent.
	await add.click();
	await amount( between.nth( 1 ) ).fill( '30' );
	await expect( comesTo ).toHaveText( 'That is more than the price.' );
	await add.click();
	await add.click();
	await expect( add ).toBeHidden();
	for ( const left of [ 3, 2, 1 ] ) {
		await between
			.nth( left )
			.getByRole( 'button', { name: 'Remove' } )
			.click();
		await expect( between ).toHaveCount( left );
	}
	await expect( add ).toBeFocused();

	// Money instead of percent, for all of them.
	await row.getByLabel( 'Up front, as' ).selectOption( 'fixed' );
	await expect( comesTo ).toContainText( '$925.00 when the piece' );
	await row.getByLabel( 'Up front, as' ).selectOption( 'percent' );

	await Promise.all( [
		page.waitForEvent( 'load' ),
		row.getByRole( 'button', { name: 'Send quote' } ).click(),
	] );
	const said = ( await emailTo( email ) ).message;
	expect( said ).toContain( 'Up front: $500.00' );
	expect( said ).toContain( 'When the design is approved: $250.00' );

	// Quoting again starts from the same, and the next job can have it too.
	await expect( due( between ) ).toHaveValue( 'When the design is approved' );
	await expect( amount( between ) ).toHaveValue( '25' );
	const next = rowOf( page, `^Next ${ name }` );
	await expect( next.getByLabel( 'When it is due' ) ).toHaveCount( 0 );
	await next
		.getByRole( 'button', { name: 'Add a payment in between' } )
		.click();
	await expect( next.getByLabel( 'When it is due' ) ).toHaveValue(
		'When the design is approved'
	);
	await expect( next.getByLabel( 'How much' ) ).toHaveValue( '25' );
} );

test( 'a finished piece goes in the portfolio, and the files go', async ( {
	page,
	somebodyElse,
	emailTo,
} ) => {
	const name = `Ash Wood ${ unique() }`;
	const email = `ash-${ unique() }@example.test`;
	// Files are only taken from a form that offers to take them.
	const client = await ( await somebodyElse() ).newPage();
	await client.goto( '/commission/' );
	await client.getByLabel( /^Your name/ ).fill( name );
	await client.getByLabel( /^Email/ ).fill( email );
	await client.getByLabel( /^What would you like made/ ).fill( 'A poster.' );
	await client.getByLabel( /^Files/ ).setInputFiles( picture );
	await client.getByRole( 'button', { name: 'Send request' } ).click();
	await expect( client.getByRole( 'status' ) ).toContainText(
		'your request is in'
	);

	await page.goto( screen( 'commissions' ) );
	const row = rowOf( page, name );
	// Each of these loads the page again, and nothing works until it has.
	const press = ( button ) =>
		Promise.all( [ page.waitForEvent( 'load' ), button.click() ] );
	await row.getByLabel( 'Price ($)' ).fill( '90' );
	await press( row.getByRole( 'button', { name: 'Send quote' } ) );

	const link = linkIn( await emailTo( email ), 'pkit_quote=' );
	const token = new URL( link ).searchParams.get( 'pkit_quote' );
	const accepted = await client.request.post(
		`/wp-json/producerkit/v1/commissions/quote/${ token }/accept`
	);
	expect( accepted.ok(), await accepted.text() ).toBe( true );

	// To see that they accepted.
	await page.reload();
	await press( row.getByRole( 'button', { name: 'In progress' } ) );
	await press( row.getByRole( 'button', { name: 'Complete' } ) );

	// Asked first, since they can't be brought back.
	const file = row.getByRole( 'link', { name: /sketch\.png/ } );
	const remove = row.getByRole( 'button', { name: 'Delete files' } );
	page.once( 'dialog', ( question ) => question.dismiss() );
	await remove.click();
	await expect( file ).toBeVisible();
	page.once( 'dialog', ( question ) => question.accept() );
	await press( remove );
	await expect( file ).toBeHidden();

	await row.getByRole( 'button', { name: 'Add to Portfolio' } ).click();
	await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );

	// In a tab of its own. WebKit calls it an error to leave the editor while
	// it is still loading.
	const list = await page.context().newPage();
	await list.goto( screen( 'commissions' ) );
	await expect( rowOf( list, name ) ).toContainText(
		/In your Portfolio:.*\(Draft\)/
	);
} );

test( 'a pre-order is confirmed', async ( { page, owner, somebodyElse } ) => {
	const name = `Robin Reed ${ unique() }`;
	const work = await owner.publish( 'products', {
		title: `Heron ${ unique() }`,
		meta: { _pkit_price: '$25' },
	} );
	await sendIn( await somebodyElse(), 'preorders', {
		name,
		pickup_date: inDays( 5 ).slice( 0, 10 ),
		items: [ { product_id: work.id, qty: 2 } ],
	} );
	await page.goto( screen( 'preorders' ) );

	await rowOf( page, name )
		.getByRole( 'button', { name: 'Confirmed' } )
		.click();

	await expect(
		rowOf( page, name ).getByRole( 'button', { name: 'Ready for pickup' } )
	).toBeVisible();
} );

test( 'an RSVP is cancelled for a guest', async ( {
	page,
	owner,
	somebodyElse,
} ) => {
	const event = await owner.publish( 'events', {
		title: `Open Studio ${ unique() }`,
		meta: {
			_pkit_start_datetime: inDays( 12 ),
			_pkit_rsvp_enabled: true,
		},
	} );
	await sendIn( await somebodyElse(), `events/${ event.id }/rsvp`, {
		name: 'Sam Hill',
	} );
	await page.goto( `${ screen( 'rsvps' ) }&event=${ event.id }` );
	const guest = rowOf( page, 'Sam Hill' );

	page.once( 'dialog', ( question ) => question.dismiss() );
	await guest.getByRole( 'button', { name: 'Cancel' } ).click();
	await expect( guest ).toBeVisible();

	page.once( 'dialog', ( question ) => question.accept() );
	await guest.getByRole( 'button', { name: 'Cancel' } ).click();

	await expect(
		page.getByText( "Nobody has RSVP'd to this event yet." )
	).toBeVisible();
} );
