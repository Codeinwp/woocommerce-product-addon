/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	attachPpomGroupToProducts,
	createSimpleProduct,
	createSimpleTextGroup,
} from '../fixtures/index.js';
import { saveFields } from '../utils.js';

test.describe( 'React field modal — untouched dropdowns', () => {
	test( 'Date stores the format shown in its dropdown on the first save', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const { ppomId } = await createSimpleTextGroup( requestUtils, {
			fieldsNumber: 1,
		} );
		const product = await createSimpleProduct( requestUtils );
		await attachPpomGroupToProducts( requestUtils, {
			ppomId,
			productIds: [ product.id ],
		} );

		await admin.visitAdminPage(
			`admin.php?page=ppom&productmeta_id=${ ppomId }&do_meta=edit&ppom_react_modal=1`
		);
		await page
			.getByRole( 'button', { name: 'Add field', exact: true } )
			.click();
		const dialog = page.getByRole( 'dialog' ).first();
		await dialog.getByRole( 'tab', { name: 'Special Format' } ).click();
		await dialog.locator( 'button[aria-label^="Date."]' ).last().click();
		await dialog.getByRole( 'button', { name: 'Add Field' } ).click();
		await expect( dialog ).toBeHidden();

		page.once( 'dialog', ( browserDialog ) => browserDialog.accept() );
		const reloaded = page.waitForEvent( 'load' );
		await saveFields( page );
		await reloaded;

		await page.goto( `/?p=${ product.id }` );
		const field = await page.evaluate( () =>
			window.ppom_input_vars.field_meta.find(
				( item ) => item.data_name === 'date'
			)
		);
		expect( field ).toMatchObject( { date_formats: 'mm/dd/yy' } );
	} );
} );
