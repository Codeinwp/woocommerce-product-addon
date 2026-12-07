/**
 * External dependencies
 */
import { writeFile } from 'fs/promises';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	attachPpomGroupToProducts,
	buildImageField,
	createPpomGroup,
	createSimpleProduct,
} from '../fixtures/index.js';

/**
 * Creates a product whose Images field uses one media-library image larger
 * than the thumbnail size, so the page shows a separate thumbnail file.
 *
 * @param {import('@playwright/test').Page}                             page
 * @param {import('@wordpress/e2e-test-utils-playwright').RequestUtils} requestUtils
 * @param {import('@playwright/test').TestInfo}                         testInfo
 * @param {Record<string, string>}                                      fieldArgs
 * @return {Promise<{productId: number, fullSizePath: string}>} Product ID and full-size image path.
 */
async function createImageProduct( page, requestUtils, testInfo, fieldArgs ) {
	const base64 = await page.evaluate( () => {
		const canvas = document.createElement( 'canvas' );
		canvas.width = 400;
		canvas.height = 400;
		const context = canvas.getContext( '2d' );
		context.fillStyle = '#336699';
		context.fillRect( 0, 0, 400, 400 );

		return canvas.toDataURL( 'image/png' ).split( ',' )[ 1 ];
	} );
	const filePath = testInfo.outputPath( 'popup-preview.png' );
	await writeFile( filePath, Buffer.from( base64, 'base64' ) );
	const media = await requestUtils.uploadMedia( filePath );

	const product = await createSimpleProduct( requestUtils );
	const { ppomId } = await createPpomGroup( requestUtils, {
		groupName: `Image preview ${ fieldArgs.dataName }`,
		fields: [
			buildImageField( {
				title: 'Pick an image',
				...fieldArgs,
				images: [
					{
						title: 'Swatch',
						raw: 'Swatch',
						label: 'Swatch',
						price: '',
						link: media.source_url,
						id: String( media.id ),
						image_id: String( media.id ),
					},
				],
			} ),
		],
	} );
	await attachPpomGroupToProducts( requestUtils, {
		ppomId,
		productIds: [ product.id ],
	} );

	return {
		productId: product.id,
		fullSizePath: new URL( media.source_url ).pathname,
	};
}

/**
 * Opens the product page and returns the image paths requested while it loaded.
 *
 * @param {import('@playwright/test').Page} page
 * @param {number}                          productId
 * @return {Promise<string[]>} Requested image paths.
 */
async function openProductPage( page, productId ) {
	/** @type {string[]} */
	const imageRequests = [];
	page.on( 'request', ( request ) => {
		if ( 'image' === request.resourceType() ) {
			imageRequests.push( new URL( request.url() ).pathname );
		}
	} );

	await page.goto( `/?p=${ productId }`, { waitUntil: 'networkidle' } );

	return imageRequests;
}

test.describe( 'Image field full-size previews', () => {
	test( 'loads the hover preview image only when an option is hovered', async ( {
		page,
		requestUtils,
	}, testInfo ) => {
		const dataName = 'popup_image_lazy';
		const { productId, fullSizePath } = await createImageProduct(
			page,
			requestUtils,
			testInfo,
			{ dataName, show_popup: 'on' }
		);

		const imageRequests = await openProductPage( page, productId );

		const option = page.locator( `.ppom-zoom-${ dataName }` ).first();
		await expect( option ).toBeVisible();
		expect( imageRequests ).not.toContain( fullSizePath );

		const fullSizeRequest = page.waitForRequest(
			( request ) => new URL( request.url() ).pathname === fullSizePath
		);
		await option.hover();
		await fullSizeRequest;

		await expect(
			page.locator( 'body > p > img[alt="Image Not Available"]' )
		).toBeVisible();
	} );

	test( 'legacy view loads the full-size image only when its popup opens', async ( {
		page,
		requestUtils,
	}, testInfo ) => {
		const { productId, fullSizePath } = await createImageProduct(
			page,
			requestUtils,
			testInfo,
			{ dataName: 'legacy_image_lazy', legacy_view: 'on' }
		);

		const imageRequests = await openProductPage( page, productId );

		const thumbnail = page.locator( 'img[data-model-id]' ).first();
		await expect( thumbnail ).toBeVisible();
		expect( imageRequests ).not.toContain( fullSizePath );

		await thumbnail.click();

		const fullSizeImage = page.locator(
			`.ppom-popup-wrapper img[src$="${ fullSizePath }"]`
		);
		await expect( fullSizeImage ).toBeVisible();
		await expect
			.poll( () => fullSizeImage.evaluate( ( img ) => img.naturalWidth ) )
			.toBe( 400 );
	} );
} );
