/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	attachPpomGroupToProducts,
	createPpomGroup,
	createSimpleProduct,
	createSimpleTextGroup,
} from '../fixtures/index.js';
import { setPpomLicenseFixture } from '../fixtures/license.js';
import { saveFields } from '../utils.js';

const PRO_FIELDS = [
	{ type: 'textcounter', stored: { count_type: 'word' } },
	{
		type: 'divider',
		stored: { divider_styles: 'style1', style1_border: 'solid' },
	},
	{ type: 'superlist', stored: { listoptions: 'countries' } },
	{
		type: 'emojis',
		stored: {
			emojis_display_type: 'textarea',
			filters_position: 'top',
			search_position: 'top',
			picker_position: 'top',
			tones_Style: 'bullet',
		},
	},
	{ type: 'fixedprice', stored: { view_type: 'radio' } },
	{ type: 'pricematrix', stored: { discount_type: 'both' } },
];

async function attachToNewProduct( requestUtils, ppomId ) {
	const product = await createSimpleProduct( requestUtils );
	await attachPpomGroupToProducts( requestUtils, {
		ppomId,
		productIds: [ product.id ],
	} );
	return product;
}

async function visitReactModalGroup( admin, ppomId ) {
	await admin.visitAdminPage(
		`admin.php?page=ppom&productmeta_id=${ ppomId }&do_meta=edit&ppom_react_modal=1`
	);
}

async function saveGroup( page ) {
	page.once( 'dialog', ( browserDialog ) => browserDialog.accept() );
	const reloaded = page.waitForEvent( 'load' );
	await saveFields( page );
	await reloaded;
}

async function getStoredField( page, productId, type ) {
	await page.goto( `/?p=${ productId }` );
	return page.evaluate(
		( fieldType ) =>
			window.ppom_input_vars.field_meta.find(
				( item ) => item.type === fieldType
			),
		type
	);
}

test.describe( 'React field modal — untouched dropdowns', () => {
	test( 'Date stores the format its dropdown shows on the first save', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const { ppomId } = await createSimpleTextGroup( requestUtils, {
			fieldsNumber: 1,
		} );
		const product = await attachToNewProduct( requestUtils, ppomId );

		await visitReactModalGroup( admin, ppomId );
		await page
			.getByRole( 'button', { name: 'Add field', exact: true } )
			.click();
		const dialog = page.getByRole( 'dialog' ).first();
		await dialog.getByRole( 'tab', { name: 'Special Format' } ).click();
		await dialog.locator( 'button[aria-label^="Date."]' ).last().click();
		await dialog.getByRole( 'button', { name: 'Add Field' } ).click();
		await expect( dialog ).toBeHidden();
		await saveGroup( page );

		expect( await getStoredField( page, product.id, 'date' ) ).toMatchObject(
			{ date_formats: 'mm/dd/yy' }
		);
	} );

	test.describe( 'Pro field types', () => {
		test.beforeEach( async ( { requestUtils } ) => {
			await setPpomLicenseFixture( requestUtils, {
				valid: true,
				plan: 3,
				proInstalled: true,
			} );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await setPpomLicenseFixture( requestUtils, { valid: false } );
		} );

		// Adding these needs PPOM Pro's templates; updating a saved field applies the same defaults.
		for ( const { type, stored } of PRO_FIELDS ) {
			test( `${ type } stores the options its dropdowns show on update`, async ( {
				page,
				admin,
				requestUtils,
			} ) => {
				const { ppomId } = await createPpomGroup( requestUtils, {
					groupName: `Untouched ${ type }`,
					fields: [
						{ type, title: 'Untouched', data_name: 'untouched' },
					],
				} );
				const product = await attachToNewProduct( requestUtils, ppomId );

				await visitReactModalGroup( admin, ppomId );
				await page
					.locator( '#ppom_sort_id_1 .ppom-edit-field' )
					.click();
				const dialog = page.getByRole( 'dialog' ).first();
				await dialog
					.getByRole( 'button', { name: 'Update Field' } )
					.click();
				await expect( dialog ).toBeHidden();
				await saveGroup( page );

				expect(
					await getStoredField( page, product.id, type )
				).toMatchObject( stored );
			} );
		}
	} );
} );
