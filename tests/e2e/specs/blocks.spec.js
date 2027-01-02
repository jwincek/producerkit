/**
 * Each block, added in the editor, saved, and seen by a visitor.
 *
 * The list comes from the blocks folder, so a new block is tested too.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect, ADMIN, inDays, unique } = require( '../lib/test.js' );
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

/**
 * What each event on a page says, and whether there is a form with it.
 *
 * @param {import('@playwright/test').Locator} place
 */
const said = ( place ) =>
	place.locator( '.pkit-event-card' ).evaluateAll( ( events ) =>
		events.map( ( event ) => {
			const words = ( part ) => {
				const found = event
					.querySelector( `.pkit-event-card__${ part }` )
					?.cloneNode( true );
				// Said aloud, and not seen.
				found
					?.querySelectorAll( '.screen-reader-text' )
					.forEach( ( extra ) => extra.remove() );
				// WordPress swaps an icon this computer can't draw for a picture.
				found
					?.querySelectorAll( 'img.emoji' )
					.forEach( ( icon ) => icon.replaceWith( icon.alt ) );
				return found?.textContent.replace( /\s+/g, ' ' ).trim();
			};

			return {
				title: words( 'title' ),
				type: words( 'type-badge' ),
				cancelled: words( 'cancelled-badge' ),
				date: words( 'date' ),
				time: words( 'time' ),
				location: words( 'location' ),
				excerpt: words( 'excerpt' ),
				cost: words( 'cost' ),
				bring: words( 'bring' ),
				pay: words( 'donate-link' ),
				coming: words( 'rsvp-summary' ),
				form: !! event.querySelector( 'input[type="email"]' ),
			};
		} )
	);

test( 'the editor says what the page says about an event', async ( {
	page,
	owner,
	somebodyElse,
} ) => {
	const [ place ] = await owner.get(
		'/producerkit/v1/locations?slug=the-studio'
	);
	const type = await owner.publish( 'event-types', {
		name: `Class ${ unique() }`,
	} );
	const add = ( title, start, meta = {} ) =>
		owner.publish( 'events', {
			title,
			excerpt: 'Tea, and a print each to take home.',
			'event-types': [ type.id ],
			meta: {
				_pkit_start_datetime: start,
				_pkit_event_location_id: place.id,
				_pkit_cost_note: '$25 a person',
				_pkit_what_to_bring: 'An apron',
				_pkit_donation_link: 'https://pay.example/class',
				_pkit_rsvp_enabled: true,
				...meta,
			},
		} );
	const coming = await add( 'Etching Class', inDays( 15 ) );
	await add( 'Woodcut Class', inDays( 16 ), { _pkit_cancelled: true } );
	await add( 'Collage Class', inDays( -15 ) );

	const list = { eventType: type.slug, showPastEvents: true };
	const { id, link } = await owner.publish( 'pages', {
		title: `Classes ${ unique() }`,
		content: [
			`<!-- wp:producerkit/event-card {"eventId":${ coming.id }} /-->`,
			`<!-- wp:producerkit/event-list ${ JSON.stringify( list ) } /-->`,
		].join( '\n\n' ),
	} );

	const visitor = await ( await somebodyElse() ).newPage();
	await visitor.goto( link );
	const seen = await said( visitor.locator( 'main' ) );
	expect( seen.map( ( { title, form } ) => [ title, form ] ) ).toEqual( [
		[ 'Etching Class', true ],
		[ 'Etching Class', true ],
		[ 'Woodcut Class', false ],
		[ 'Collage Class', false ],
	] );
	expect( Object.values( seen[ 0 ] ).filter( Boolean ) ).toHaveLength( 11 );

	await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
	const blocksIn = ( await canvas( page ) ).locator( 'body' );
	await expect( blocksIn.locator( '.pkit-event-card' ) ).toHaveCount( 4 );
	expect( await said( blocksIn ) ).toEqual( seen );
} );
