/**
 * Narrowing down the Availability Board.
 */

const { test, expect } = require( '../lib/test.js' );

test.beforeEach( async ( { page } ) => {
	await page.goto( '/board/' );
} );

const board = ( page ) =>
	page.getByRole( 'region', { name: 'Product Availability' } );
const work = ( page, name ) => board( page ).getByText( name, { exact: true } );

test( 'a visitor asks for what is sold out, and hides the rest', async ( {
	page,
} ) => {
	const status = ( name ) =>
		board( page ).getByRole( 'checkbox', {
			name: new RegExp( `^${ name }` ),
		} );

	// What has gone is left out until somebody asks.
	await expect( work( page, 'Foggy Harbor' ) ).toBeVisible();
	await expect( work( page, 'Night Train' ) ).toBeHidden();
	await expect(
		board( page ).getByText( 'Showing 2 of 3 items' )
	).toBeVisible();

	// The sentence above the board says so, and is a way to see it.
	await board( page )
		.getByRole( 'button', { name: /^Show Sold out again$/i } )
		.click();
	await expect( work( page, 'Night Train' ) ).toBeVisible();

	await board( page ).getByRole( 'button', { name: 'Filter' } ).click();
	await expect( status( 'Sold out' ) ).toBeChecked();
	await status( 'Available' ).click();

	await expect( status( 'Available' ) ).not.toBeChecked();
	await expect( work( page, 'Foggy Harbor' ) ).toBeHidden();
	await expect( work( page, 'Night Train' ) ).toBeVisible();
	await expect(
		board( page ).getByText( 'Showing 2 of 3 items' )
	).toBeVisible();
} );

test( 'a visitor chooses a type from the keyboard', async ( { page } ) => {
	await board( page ).getByRole( 'button', { name: 'Filter' } ).click();
	const type = ( name ) =>
		board( page ).getByRole( 'radio', { name, exact: true } );

	await type( 'All' ).focus();
	await page.keyboard.press( 'ArrowRight' );

	await expect( type( 'Poster' ) ).toBeFocused();
	await expect( type( 'Poster' ) ).toBeChecked();
	await expect( work( page, 'Market Poster' ) ).toBeVisible();
	await expect( work( page, 'Foggy Harbor' ) ).toBeHidden();

	await board( page )
		.getByRole( 'button', { name: 'Show all types' } )
		.first()
		.click();
	await expect( work( page, 'Foggy Harbor' ) ).toBeVisible();
	await expect( type( 'All' ) ).toBeChecked();
} );
