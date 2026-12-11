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

const IMAGE_URL = '/wp-includes/images/w-logo-blue.png';

/**
 * Creates a product with one Popup-enabled Images field.
 *
 * @param {import('@wordpress/e2e-test-utils-playwright').RequestUtils} requestUtils
 * @param {string}                                                      dataName
 * @return {Promise<number>} Product ID.
 */
async function createPopupImageProduct( requestUtils, dataName ) {
	const product = await createSimpleProduct( requestUtils );
	const { ppomId } = await createPpomGroup( requestUtils, {
		groupName: `Image popup ${ dataName }`,
		fields: [
			buildImageField( {
				title: 'Pick an image',
				dataName,
				show_popup: 'on',
				images: [
					{
						title: 'Logo',
						raw: 'Logo',
						label: 'Logo',
						price: '',
						link: IMAGE_URL,
						image_id: '',
					},
				],
			} ),
		],
	} );

	await attachPpomGroupToProducts( requestUtils, {
		ppomId,
		productIds: [ product.id ],
	} );

	return product.id;
}

/**
 * Serves product page HTML rendered for another device, as a shared page
 * cache would, then hovers the image choice.
 *
 * @param {import('@playwright/test').Page} page
 * @param {number}                          productId
 * @param {string}                          dataName
 * @param {'mobile'|'desktop'}              renderedFor
 * @return {Promise<import('@playwright/test').Locator>} Hover preview locator.
 */
async function hoverImageOnCachedPage(
	page,
	productId,
	dataName,
	renderedFor
) {
	const path = `/?p=${ productId }`;
	// wp_is_mobile() reads this client hint before the user agent.
	const cachedResponse = await page.request.get( path, {
		headers: {
			'sec-ch-ua-mobile': 'mobile' === renderedFor ? '?1' : '?0',
		},
	} );

	await page.route( `**${ path }`, ( route ) =>
		route.fulfill( { response: cachedResponse } )
	);
	await page.goto( path, { waitUntil: 'load' } );
	await page.locator( `.ppom-zoom-${ dataName }` ).first().hover();

	return page.locator( 'body > p:has(img[alt="Image Not Available"])' );
}

test.describe( 'Image field hover preview on a shared cached page', () => {
	test( 'desktop visitor gets the preview on a page rendered for a phone', async ( {
		page,
		requestUtils,
	} ) => {
		const dataName = 'popup_image_desktop';
		const productId = await createPopupImageProduct(
			requestUtils,
			dataName
		);

		const preview = await hoverImageOnCachedPage(
			page,
			productId,
			dataName,
			'mobile'
		);

		await expect( preview ).toBeVisible();
	} );

	test.describe( 'touch device', () => {
		test.use( { hasTouch: true, isMobile: true } );

		test( 'gets no preview on a page rendered for a desktop', async ( {
			page,
			requestUtils,
		} ) => {
			const dataName = 'popup_image_touch';
			const productId = await createPopupImageProduct(
				requestUtils,
				dataName
			);

			const preview = await hoverImageOnCachedPage(
				page,
				productId,
				dataName,
				'desktop'
			);

			expect(
				await page.evaluate(
					() => window.matchMedia( '(hover: none)' ).matches
				)
			).toBe( true );
			await expect( preview ).toHaveCount( 0 );
		} );
	} );
} );
