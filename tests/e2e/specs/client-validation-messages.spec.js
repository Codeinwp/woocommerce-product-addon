/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	buildTextField,
	createPpomGroup,
	createSimpleProduct,
	setPpomSettings,
} from '../fixtures/index.js';

test.describe( 'Client validation messages', () => {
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
		const settings = await setPpomSettings( requestUtils, {
			ppom_enable_client_validation: 'yes',
		} );
		expect( settings.applied.ppom_enable_client_validation ).toBe( 'yes' );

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

		const product = await createSimpleProduct( requestUtils );
		await createPpomGroup( requestUtils, {
			groupName: 'Required messages',
			productId: product.id,
			fields,
		} );

		const guest = await browser.newPage( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		try {
			await guest.goto( `/?p=${ product.id }` );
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
} );
