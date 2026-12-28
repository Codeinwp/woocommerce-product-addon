/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	buildCheckboxField,
	buildImageField,
	buildPalettesField,
	buildQuantitiesField,
	buildTextField,
	createPpomGroup,
	createSimpleProduct,
	setPpomSettings,
} from '../fixtures/index.js';

const OPTIONS = [ 'Red', 'Blue', 'Green' ].map( ( label ) => ( {
	label,
	value: label.toLowerCase(),
} ) );

async function openProduct( page, requestUtils, fields ) {
	const product = await createSimpleProduct( requestUtils );
	await createPpomGroup( requestUtils, {
		groupName: 'Validation messages',
		productId: product.id,
		fields,
	} );
	await page.goto( `/?p=${ product.id }` );
}

test.describe( 'Client validation messages', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		const settings = await setPpomSettings( requestUtils, {
			ppom_enable_client_validation: 'yes',
		} );
		expect( settings.applied.ppom_enable_client_validation ).toBe( 'yes' );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await setPpomSettings( requestUtils, {
			ppom_enable_client_validation: '',
		} );
	} );

	test( 'saved fields use default or custom required messages', async ( {
		browser,
		baseURL,
		requestUtils,
	} ) => {
		const fields = [
			buildTextField( {
				title: 'Engraving',
				dataName: 'engraving',
				required: 'on',
			} ),
			buildTextField( {
				title: 'Gift note',
				dataName: 'gift_note',
				required: 'on',
			} ),
			buildTextField( {
				title: 'Recipient',
				dataName: 'recipient',
				required: 'on',
				error_message: 'Please name the recipient.',
			} ),
			buildTextField( {
				title: 'Reference',
				dataName: 'reference',
				required: 'on',
				error_message: '0',
			} ),
		];
		delete fields[ 0 ].error_message;

		const guest = await browser.newPage( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		try {
			await openProduct( guest, requestUtils, fields );
			const savedField = await guest.evaluate( () =>
				window.ppom_input_vars.field_meta.find(
					( field ) => field.data_name === 'engraving'
				)
			);
			expect( savedField ).not.toHaveProperty( 'error_message' );
			const errors = guest.locator( '#ppom-error-container li' );
			await expect( errors ).toHaveText( [
				'Engraving is a required field',
				'Gift note is a required field',
				'Please name the recipient.',
				'0',
			] );
			const button = guest.locator( '.single_add_to_cart_button' );
			await expect( button ).toBeDisabled();

			for ( const field of fields ) {
				await guest
					.locator(
						`input[name="ppom[fields][${ field.data_name }]"]`
					)
					.pressSequentially( 'Test' );
			}
			await expect( errors ).toHaveCount( 0 );
			await expect( button ).toBeEnabled();
		} finally {
			await guest.close();
		}
	} );

	for ( const [ type, build, settings ] of [
		[ 'checkbox', buildCheckboxField, { options: OPTIONS } ],
		[
			'image',
			buildImageField,
			{
				images: OPTIONS.map( ( option, index ) => ( {
					title: option.label,
					raw: option.label,
					price: '',
					link: 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7',
					id: String( 9001 + index ),
				} ) ),
			},
		],
		[
			'palettes',
			buildPalettesField,
			{
				max_selected: '3',
				options: [ '#ff0000', '#0000ff', '#00ff00' ].map(
					( option ) => ( {
						option,
						id: option,
					} )
				),
			},
		],
	] ) {
		test( `${ type } minimum names the failed rule and preserves custom zero`, async ( {
			page,
			requestUtils,
		} ) => {
			const fields = [ 'choices', 'custom' ].map( ( dataName ) =>
				build( {
					title: 'Choices',
					dataName,
					required: 'on',
					multiple_allowed: 'on',
					min_checked: '2',
					max_checked: '3',
					error_message: '0',
					...settings,
				} )
			);
			delete fields[ 0 ].error_message;
			await openProduct( page, requestUtils, fields );

			for ( const field of fields ) {
				await page
					.locator(
						`input.ppom-input[data-data_name="${ field.data_name }"]`
					)
					.first()
					.evaluate( ( input ) => input.click() );
			}
			const errors = page.locator( '#ppom-error-container li' );
			await expect( errors ).toHaveText( [
				'Choices: You can only select a minimum of 2',
				'0',
			] );
			await expect(
				page.locator( '.single_add_to_cart_button' )
			).toBeDisabled();
			for ( const field of fields ) {
				await page
					.locator(
						`input.ppom-input[data-data_name="${ field.data_name }"]`
					)
					.nth( 1 )
					.evaluate( ( input ) => input.click() );
			}
			await expect( errors ).toHaveCount( 0 );
			await expect(
				page.locator( '.single_add_to_cart_button' )
			).toBeEnabled();
		} );
	}

	test( 'preselected checkboxes above the limit report the maximum before normalization', async ( {
		page,
		requestUtils,
	} ) => {
		const field = buildCheckboxField( {
			title: 'Choices',
			dataName: 'choices',
			required: 'on',
			max_checked: '2',
			checked: OPTIONS.map( ( option ) => option.label ),
			options: OPTIONS,
		} );
		delete field.error_message;
		await page.addInitScript( () => {
			window.ppomValidationMessages = [];
			new MutationObserver( () => {
				for ( const item of document.querySelectorAll(
					'#ppom-error-container li'
				) ) {
					window.ppomValidationMessages.push( item.textContent );
				}
			} ).observe( document, { childList: true, subtree: true } );
		} );
		await openProduct( page, requestUtils, [ field ] );
		await expect
			.poll( () => page.evaluate( () => window.ppomValidationMessages ) )
			.toContain( 'Choices: You can only select a maximum of 2' );
		await expect(
			page.locator( 'input[data-data_name="choices"]:checked' )
		).toHaveCount( 2 );
		await expect(
			page.locator( '.single_add_to_cart_button' )
		).toBeEnabled();
	} );

	for ( const [ rule, values, limit ] of [
		[ 'minimum', [ '1', '0' ], '2' ],
		[ 'maximum', [ '2', '2' ], '3' ],
	] ) {
		test( `quantity ${ rule } names the failed rule`, async ( {
			page,
			requestUtils,
		} ) => {
			const field = buildQuantitiesField( {
				title: 'Sizes',
				dataName: 'sizes',
				min_qty: '2',
				max_qty: '3',
				options: values.map( ( value, index ) => ( {
					...OPTIONS[ index ],
					overrides: { default: value },
				} ) ),
			} );
			delete field.error_message;
			await openProduct( page, requestUtils, [ field ] );
			const quantities = page.locator(
				'input.ppom-quantity[data-data_name="sizes"]'
			);
			const errors = page.locator( '#ppom-error-container li' );
			await expect( errors ).toHaveText( [
				`Sizes: You can only select a ${ rule } of ${ limit }`,
			] );
			await expect(
				page.locator( '.single_add_to_cart_button' )
			).toBeDisabled();
			for ( const quantity of await quantities.all() ) {
				await quantity.fill( '1' );
			}
			await quantities.last().dispatchEvent( 'change' );
			await expect( errors ).toHaveCount( 0 );
			await expect(
				page.locator( '.single_add_to_cart_button' )
			).toBeEnabled();
		} );
	}
} );
