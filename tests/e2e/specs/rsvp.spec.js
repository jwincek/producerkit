/**
 * A guest says they are coming, and then that they are not.
 */

const { test, expect, inDays, linkIn, unique } = require( '../lib/test.js' );

const open = ( meta = {} ) => ( {
	title: `Open Studio ${ unique() }`,
	meta: {
		_pkit_start_datetime: inDays( 20 ),
		_pkit_rsvp_enabled: true,
		...meta,
	},
} );

const form = ( page ) => page.getByRole( 'form', { name: /^RSVP for/ } );

test( 'a guest books two places and cancels from the email', async ( {
	page,
	owner,
	emailTo,
} ) => {
	const event = await owner.publish( 'events', open() );
	const guest = `robin-${ unique() }@example.test`;

	await page.goto( event.link );
	await form( page ).getByLabel( 'Your name' ).fill( 'Robin Reed' );
	await form( page )
		.getByLabel( /^Email/ )
		.fill( guest );
	await form( page ).getByLabel( 'How many' ).fill( '2' );
	await form( page ).getByRole( 'button' ).click();

	await expect( page.getByText( '2 people coming' ) ).toBeVisible();
	await expect( form( page ) ).toBeHidden();

	await page.goto( linkIn( await emailTo( guest ), 'pkit_rsvp=' ) );
	await expect( page.getByText( 'Robin Reed' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Cancel my RSVP' } ).click();
	await expect(
		page.getByText( 'Your RSVP is cancelled' ).first()
	).toBeVisible();

	await page.goto( event.link );
	await expect( form( page ) ).toBeVisible();
	await expect( page.getByText( '0 people coming' ) ).toBeVisible();
} );

test( 'a guest changes their mind before leaving the page', async ( {
	page,
	owner,
} ) => {
	await page.goto( ( await owner.publish( 'events', open() ) ).link );
	await form( page ).getByLabel( 'Your name' ).fill( 'Sam Hill' );
	await form( page ).getByRole( 'button' ).click();
	await expect( page.getByText( '1 person coming' ) ).toBeVisible();

	await page.getByRole( 'button', { name: 'Cancel my RSVP' } ).click();

	await expect( form( page ) ).toBeVisible();
	await expect( form( page ).getByLabel( 'Your name' ) ).toHaveValue( '' );
	await expect( page.getByText( '1 person coming' ) ).toBeHidden();
} );

test( 'an event that asks for an email gets one', async ( { page, owner } ) => {
	const event = await owner.publish(
		'events',
		open( { _pkit_rsvp_email_required: true } )
	);

	await page.goto( event.link );
	await form( page ).getByLabel( 'Your name' ).fill( 'Ash Wood' );
	await form( page ).getByRole( 'button' ).click();

	await expect( form( page ).getByLabel( 'Email' ) ).toBeFocused();
	await expect( page.getByText( '1 person coming' ) ).toBeHidden();
} );

test( 'the last place goes to one guest', async ( {
	page,
	owner,
	somebodyElse,
} ) => {
	const event = await owner.publish(
		'events',
		open( { _pkit_rsvp_cap: 1 } )
	);
	const late = await ( await somebodyElse() ).newPage();

	// Both have the form open.
	await late.goto( event.link );
	await page.goto( event.link );

	await form( page ).getByLabel( 'Your name' ).fill( 'First Guest' );
	await form( page ).getByRole( 'button' ).click();
	await expect( page.getByText( '1 person coming' ) ).toBeVisible();

	await form( late ).getByLabel( 'Your name' ).fill( 'Second Guest' );
	await form( late ).getByRole( 'button' ).click();
	await expect( late.getByRole( 'alert' ) ).toHaveText( /./ );
	await expect( form( late ) ).toBeVisible();
} );
