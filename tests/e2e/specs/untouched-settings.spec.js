/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	attachPpomGroupToProducts,
	buildColorField,
	buildDateField,
	buildDividerField,
	buildPriceMatrixField,
	buildSelectField,
	createPpomGroup,
	createSimpleProduct,
} from '../fixtures/index.js';

async function createProductWithFields( requestUtils, groupName, fields ) {
	const product = await createSimpleProduct( requestUtils, {
		regular_price: '100',
	} );
	const { ppomId } = await createPpomGroup( requestUtils, {
		groupName,
		fields,
	} );
	await attachPpomGroupToProducts( requestUtils, {
		ppomId,
		productIds: [ product.id ],
	} );

	return product;
}

async function emptyCart( page ) {
	const cart = await page.request.get( '/?rest_route=/wc/store/v1/cart' );
	await page.request.delete( '/?rest_route=/wc/store/v1/cart/items', {
		headers: { Nonce: cart.headers().nonce },
	} );
}

test.describe( 'Fields saved without their untouched settings', () => {
	test.afterEach( async ( { page } ) => emptyCart( page ) );

	test( 'Divider shows its line', async ( { page, requestUtils } ) => {
		const product = await createProductWithFields(
			requestUtils,
			'Untouched divider',
			[ buildDividerField( { title: 'Extras', dataName: 'extras' } ) ]
		);

		await page.goto( `/?p=${ product.id }` );

		await expect(
			page.locator( '.ppom-divider-line', { hasText: 'Extras' } )
		).toBeVisible();
	} );

	test( 'Price Matrix discounts base and options on the page and in the cart', async ( {
		page,
		requestUtils,
	} ) => {
		// Other specs leave items in the shared admin cart.
		await emptyCart( page );
		const { discount_type: _omitted, ...matrix } = buildPriceMatrixField( {
			title: 'Discounts',
			dataName: 'discounts',
			discount: 'on',
			options: [ { option: '1-10', price: '10%' } ],
		} );
		const product = await createProductWithFields(
			requestUtils,
			'Untouched matrix',
			[
				buildSelectField( {
					title: 'Size',
					dataName: 'size',
					options: [
						{
							label: 'Large',
							value: 'large',
							overrides: { price: '20' },
						},
					],
				} ),
				matrix,
			]
		);

		await page.goto( `/?p=${ product.id }` );
		await page
			.locator( 'select[name="ppom[fields][size]"]' )
			.selectOption( { value: 'Large' } );
		await expect( page.locator( '#ppom-price-container' ) ).toContainText(
			'108.00'
		);
		await page.locator( '.single_add_to_cart_button' ).click();
		await expect(
			page.locator( '.woocommerce-message' ).first()
		).toBeVisible();

		const total = await page.evaluate( async () => {
			const response = await window.fetch(
				'/?rest_route=/wc/store/v1/cart'
			);
			return ( await response.json() ).totals.total_price;
		} );
		expect( total ).toBe( '10800' );
	} );

	test( 'Color shows its palettes and does not block the fields after it', async ( {
		page,
		requestUtils,
	} ) => {
		const product = await createProductWithFields(
			requestUtils,
			'Untouched color',
			[
				buildColorField( {
					title: 'Ink',
					dataName: 'ink',
					show_palettes: 'on',
				} ),
				buildDateField( { title: 'Delivery', dataName: 'delivery' } ),
			]
		);

		await page.goto( `/?p=${ product.id }` );
		await page.locator( 'input[name="ppom[fields][ink]"]' ).click();
		await expect( page.locator( '.iris-palette' ).first() ).toBeVisible();

		await page.locator( 'input[name="ppom[fields][delivery]"]' ).click();
		await expect( page.locator( '#ui-datepicker-div' ) ).toBeVisible();
	} );

	test( 'Date Range keeps the picker\'s own time increment', async ( {
		page,
		requestUtils,
	} ) => {
		const product = await createProductWithFields(
			requestUtils,
			'Untouched date range',
			[ buildDateField( { title: 'Delivery', dataName: 'delivery' } ) ]
		);

		await page.goto( `/?p=${ product.id }` );
		// PPOM Pro ships the picker library, so record what it would receive.
		const increment = await page.evaluate( () => {
			let received;
			window.jQuery.fn.daterangepicker = ( options ) => {
				received = options.timePickerIncrement;
			};
			window.ppom_init_js_for_ppom_fields( [
				{ type: 'daterange', data_name: 'stay', time_picker: 'on' },
			] );
			return received;
		} );
		expect( increment ).toBe( '' );
	} );
} );
