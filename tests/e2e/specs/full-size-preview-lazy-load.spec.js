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
	buildFileField,
	buildImageField,
	createPpomGroup,
	createSimpleProduct,
} from '../fixtures/index.js';

/**
 * Draws a 400x400 PNG, larger than every thumbnail size.
 *
 * @param {import('@playwright/test').Page} page
 * @return {Promise<Buffer>} PNG bytes.
 */
async function createLargePng( page ) {
	const base64 = await page.evaluate( () => {
		const canvas = document.createElement( 'canvas' );
		canvas.width = 400;
		canvas.height = 400;
		const context = canvas.getContext( '2d' );
		context.fillStyle = '#336699';
		context.fillRect( 0, 0, 400, 400 );

		return canvas.toDataURL( 'image/png' ).split( ',' )[ 1 ];
	} );

	return Buffer.from( base64, 'base64' );
}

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
	const filePath = testInfo.outputPath( 'popup-preview.png' );
	await writeFile( filePath, await createLargePng( page ) );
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
	const imageRequests = recordImageRequests( page );
	await page.goto( `/?p=${ productId }`, { waitUntil: 'networkidle' } );

	return imageRequests;
}

/**
 * Records the path of every image the page requests from now on.
 *
 * @param {import('@playwright/test').Page} page
 * @return {string[]} Requested image paths, filled as requests start.
 */
function recordImageRequests( page ) {
	/** @type {string[]} */
	const imageRequests = [];
	page.on( 'request', ( request ) => {
		if ( 'image' === request.resourceType() ) {
			imageRequests.push( new URL( request.url() ).pathname );
		}
	} );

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

	test( 'hover preview stays on screen when its image loads after a re-hover', async ( {
		page,
		requestUtils,
	}, testInfo ) => {
		const dataName = 'popup_image_rehover';
		const { productId, fullSizePath } = await createImageProduct(
			page,
			requestUtils,
			testInfo,
			{ dataName, show_popup: 'on' }
		);

		/** @type {() => void} */
		let releaseImage = () => {};
		const imageHeld = new Promise( ( resolve ) => {
			releaseImage = resolve;
		} );
		await page.route( `**${ fullSizePath }`, async ( route ) => {
			await imageHeld;
			await route.continue();
		} );

		await openProductPage( page, productId );

		// At the viewport bottom the loaded preview only fits above the pointer.
		const option = page.locator( `.ppom-zoom-${ dataName }` ).first();
		await option.evaluate( ( el ) =>
			el.scrollIntoView( { block: 'end' } )
		);
		await option.hover();
		await page.mouse.move( 0, 0 );
		await option.hover();
		releaseImage();

		const preview = page.locator(
			'body > p:has(> img[alt="Image Not Available"])'
		);
		await expect
			.poll( () =>
				preview.evaluate( ( el ) => {
					const rect = el.getBoundingClientRect();
					return (
						el.querySelector( 'img' ).naturalWidth > 0 &&
						rect.top >= 0 &&
						rect.bottom <= window.innerHeight
					);
				} )
			)
			.toBe( true );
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

test.describe( 'File field upload preview', () => {
	test( 'loads only the thumbnail of an uploaded image', async ( {
		page,
		requestUtils,
	} ) => {
		const fieldId = 'file_preview_lazy';
		const product = await createSimpleProduct( requestUtils );
		const { ppomId } = await createPpomGroup( requestUtils, {
			groupName: 'File preview lazy load',
			fields: [
				buildFileField( {
					title: 'Upload your design',
					dataName: fieldId,
					// plupload reads this raw: '5' would mean 5 bytes.
					file_size: '5mb',
					file_types: 'png',
				} ),
			],
		} );
		await attachPpomGroupToProducts( requestUtils, {
			ppomId,
			productIds: [ product.id ],
		} );

		const png = await createLargePng( page );
		const imageRequests = await openProductPage( page, product.id );

		const fileInput = page.locator(
			`#ppom-file-container-${ fieldId } input[type=file]`
		);
		await fileInput.waitFor( { state: 'attached', timeout: 10000 } );
		await fileInput.setInputFiles( {
			name: 'design.png',
			mimeType: 'image/png',
			buffer: png,
		} );

		const thumbnail = page.locator(
			`#filelist-${ fieldId } img.img-thumbnail`
		);
		await expect( thumbnail ).toBeVisible( { timeout: 10000 } );
		await page.waitForLoadState( 'networkidle' );

		const fullSizeSrc = await page
			.locator( `#filelist-${ fieldId } [id^="u_i_c_big_"] img` )
			.getAttribute( 'src' );
		const fullSizePath = new URL( fullSizeSrc, page.url() ).pathname;
		const thumbnailPath = new URL(
			await thumbnail.getAttribute( 'src' ),
			page.url()
		).pathname;

		expect( thumbnailPath ).not.toBe( fullSizePath );
		expect( imageRequests ).toContain( thumbnailPath );
		expect( imageRequests ).not.toContain( fullSizePath );
	} );
} );
