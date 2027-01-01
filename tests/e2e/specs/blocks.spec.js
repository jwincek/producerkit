/**
 * Each block, added in the editor, saved, and seen by a visitor.
 *
 * The list comes from the blocks folder, so a new block is tested too.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect, ADMIN, unique } = require( '../lib/test.js' );
const { canvas, openEditor, save, settings } = require( '../lib/editor.js' );

const folder = path.join( __dirname, '../../../blocks' );
const blocks = fs
	.readdirSync( folder )
	.map( ( name ) => path.join( folder, name, 'block.json' ) )
	.filter( ( file ) => fs.existsSync( file ) )
	.map( ( file ) => JSON.parse( fs.readFileSync( file, 'utf8' ) ) );

// What a block is about, where it can't show anything until that is chosen.
const ABOUT = {
	productId: [ 'products', 'foggy-harbor' ],
	eventId: [ 'events', 'linocut-evening' ],
	locationId: [ 'locations', 'the-studio' ],
};

// Only for whoever runs the site, so a visitor sees nothing.
const OWNERS_ONLY = [ 'producerkit/open-closed-switch' ];

test.use( { storageState: ADMIN } );

for ( const { name, title, attributes } of blocks ) {
	test( `${ title } can be added and seen`, async ( {
		page,
		owner,
		somebodyElse,
	} ) => {
		const chosen = {};
		for ( const [ attribute, [ what, slug ] ] of Object.entries( ABOUT ) ) {
			if ( attributes[ attribute ] ) {
				const [ found ] = await owner.get(
					`/producerkit/v1/${ what }?slug=${ slug }`
				);
				chosen[ attribute ] = found.id;
			}
		}

		await openEditor( page, 'page' );
		await page.evaluate(
			( [ block, options, heading ] ) => {
				const { dispatch } = window.wp.data;
				const added = window.wp.blocks.createBlock( block, options );
				dispatch( 'core/editor' ).editPost( { title: heading } );
				// Chosen as well as added, so that its settings are drawn too.
				dispatch( 'core/block-editor' ).insertBlock( added );
				dispatch( 'core/block-editor' ).selectBlock( added.clientId );
			},
			[ name, chosen, `${ title } ${ unique() }` ]
		);

		await expect(
			settings( page ).getByRole( 'heading', {
				name: title,
				exact: true,
			} )
		).toBeVisible();

		const block = ( await canvas( page ) ).locator(
			`[data-type="${ name }"]`
		);
		await expect( block ).toBeVisible();
		// Until the site has drawn its preview.
		await expect( block.locator( '.components-spinner' ) ).toHaveCount( 0 );
		await expect( block ).not.toContainText( /error|unexpected/i );

		const link = await save( page );

		// What the editor does with what was saved, when it is next opened.
		expect(
			await page.evaluate( () =>
				window.wp.blocks
					.parse(
						window.wp.data
							.select( 'core/editor' )
							.getCurrentPostAttribute( 'content' )
					)
					.map( ( b ) => [ b.name, b.isValid, b.attributes ] )
			)
		).toEqual( [ [ name, true, expect.objectContaining( chosen ) ] ] );

		const seen = await ( await somebodyElse() ).newPage();
		await seen.goto( link, { waitUntil: 'load' } );
		await expect(
			seen.locator( `.wp-block-${ name.replace( '/', '-' ) }` )
		).toHaveCount( OWNERS_ONLY.includes( name ) ? 0 : 1 );
	} );
}
