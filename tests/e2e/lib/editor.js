/**
 * Getting around in the block editor.
 */

const { expect } = require( '@playwright/test' );

/**
 * Start something new, and wait until the editor is ready for it.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                          type Its post type.
 */
async function openEditor( page, type ) {
	await page.goto( `/wp-admin/post-new.php?post_type=${ type }` );
	await page.waitForFunction(
		() =>
			window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() &&
			window.wp.data
				.select( 'core' )
				.hasFinishedResolution( 'getPostType', [
					window.wp.data.select( 'core/editor' ).getCurrentPostType(),
				] )
	);
}

/**
 * Where the content is: a page within the page, or the page itself.
 *
 * @param {import('@playwright/test').Page} page
 */
async function canvas( page ) {
	await page
		.locator( 'iframe[name="editor-canvas"], .editor-styles-wrapper' )
		.first()
		.waitFor();

	return ( await page.locator( 'iframe[name="editor-canvas"]' ).count() )
		? page.frameLocator( 'iframe[name="editor-canvas"]' )
		: page;
}

/**
 * The settings beside the content.
 *
 * @param {import('@playwright/test').Page} page
 */
function settings( page ) {
	return page.getByRole( 'region', { name: 'Editor settings' } );
}

/**
 * Open one of its panels, if it is not open already.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                          name As it is written there.
 */
async function openPanel( page, name ) {
	// The start of its name: an icon after it counts as a letter.
	const button = settings( page )
		.getByRole( 'heading' )
		.getByRole( 'button', { name: new RegExp( `^${ name }` ) } );

	if ( 'true' !== ( await button.getAttribute( 'aria-expanded' ) ) ) {
		await button.click();
	}
	await expect( button ).toHaveAttribute( 'aria-expanded', 'true' );
}

/**
 * Publish what is being edited. Gives its address.
 *
 * @param {import('@playwright/test').Page} page
 */
async function save( page ) {
	const link = await page.evaluate( async () => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/editor' ).editPost( { status: 'publish' } );
		await dispatch( 'core/editor' ).savePost();
		return (
			select( 'core/editor' ).didPostSaveRequestSucceed() &&
			select( 'core/editor' ).getPermalink()
		);
	} );
	expect( link, 'It saves' ).toBeTruthy();

	return link;
}

module.exports = { canvas, openEditor, openPanel, save, settings };
