/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	attachPpomGroupToProducts,
	buildCheckboxField,
	buildSelectField,
	createPpomGroup,
	createSimpleProduct,
	setLegacyConditionsScript,
} from '../fixtures/index.js';

const CHECKBOX_OPTIONS = {
	CHECKED_OPTION_1: 'yes',
	CHECKED_OPTION_2: 'no',
	UNCHECKED_OPTION_1: 'maybe',
};

test.describe( 'Checkbox', () => {
	/***
	 * Create a simple checkbox with 3 options. Two will be marked as checked by default. Check if the selection is respected on rendering.
	 */
	test( 'check default selected options', async ( {
		page,
		requestUtils,
	} ) => {
		const fieldId = 'checkbox_test';
		const product = await createSimpleProduct( requestUtils );
		const { ppomId } = await createPpomGroup( requestUtils, {
			groupName: 'Default Value for Checkbox',
			fields: [
				buildCheckboxField( {
					title: 'Checkbox Default values',
					dataName: fieldId,
					checked: [
						CHECKBOX_OPTIONS.CHECKED_OPTION_1,
						CHECKBOX_OPTIONS.CHECKED_OPTION_2,
					],
					options: [
						{
							label: CHECKBOX_OPTIONS.CHECKED_OPTION_1,
							value: CHECKBOX_OPTIONS.CHECKED_OPTION_1,
						},
						{
							label: CHECKBOX_OPTIONS.CHECKED_OPTION_2,
							value: CHECKBOX_OPTIONS.CHECKED_OPTION_2,
						},
						{
							label: CHECKBOX_OPTIONS.UNCHECKED_OPTION_1,
							value: CHECKBOX_OPTIONS.UNCHECKED_OPTION_1,
						},
					],
				} ),
			],
		} );

		await attachPpomGroupToProducts( requestUtils, {
			ppomId,
			productIds: [ product.id ],
		} );

		await page.goto( `/?ppom_e2e_product_page=${ product.id }` );

		await expect(
			page.locator(
				`input[name="ppom[fields][${ fieldId }][]"][value="${ CHECKBOX_OPTIONS.CHECKED_OPTION_1 }"]`
			)
		).toBeChecked();
		await expect(
			page.locator(
				`input[name="ppom[fields][${ fieldId }][]"][value="${ CHECKBOX_OPTIONS.CHECKED_OPTION_2 }"]`
			)
		).toBeChecked();
		await expect(
			page.locator(
				`input[name="ppom[fields][${ fieldId }][]"][value="${ CHECKBOX_OPTIONS.UNCHECKED_OPTION_1 }"]`
			)
		).not.toBeChecked();
	} );
} );

test.describe( 'Checkbox defaults under conditions', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await setLegacyConditionsScript( requestUtils, false );
	} );

	for ( const legacy of [ false, true ] ) {
		/**
		 * WordPress 7.2 saves the Checked option(s) list with `\n` line breaks.
		 * The defaults must come back after the field is hidden and shown again.
		 */
		test( `${
			legacy ? 'legacy' : 'new'
		} conditions: a revealed checkbox restores defaults saved with \\n`, async ( {
			page,
			requestUtils,
		} ) => {
			await setLegacyConditionsScript( requestUtils, legacy );

			const token = `${ Date.now() }_${ legacy ? 'legacy' : 'new' }`;
			const controllingId = `cb_toggle_${ token }`;
			const fieldId = `cb_defaults_${ token }`;
			const product = await createSimpleProduct( requestUtils );
			const { ppomId } = await createPpomGroup( requestUtils, {
				groupName: `Checkbox Conditions ${ token }`,
				fields: [
					buildSelectField( {
						title: `Toggle ${ token }`,
						dataName: controllingId,
						options: [
							{ label: 'Hide', value: 'hide' },
							{ label: 'Show', value: 'show' },
						],
					} ),
					{
						...buildCheckboxField( {
							title: `Defaults ${ token }`,
							dataName: fieldId,
							options: Object.values(
								CHECKBOX_OPTIONS
							).map( ( option ) => ( {
								label: option,
								value: option,
							} ) ),
							logic: 'on',
							conditions: {
								visibility: 'Show',
								bound: 'All',
								rules: [
									{
										elements: controllingId,
										operators: 'is',
										element_values: 'Show',
									},
								],
							},
						} ),
						checked: `${ CHECKBOX_OPTIONS.CHECKED_OPTION_1 }\n${ CHECKBOX_OPTIONS.CHECKED_OPTION_2 }`,
					},
				],
			} );

			await attachPpomGroupToProducts( requestUtils, {
				ppomId,
				productIds: [ product.id ],
			} );

			await page.goto( `/?p=${ product.id }` );

			const toggle = page.locator(
				`select[name="ppom[fields][${ controllingId }]"]`
			);
			const option = ( value ) =>
				page.locator(
					`input[name="ppom[fields][${ fieldId }][]"][value="${ value }"]`
				);

			await toggle.selectOption( { label: 'Show' } );
			await expect(
				option( CHECKBOX_OPTIONS.CHECKED_OPTION_1 )
			).toBeVisible();
			await toggle.selectOption( { label: 'Hide' } );
			await expect(
				option( CHECKBOX_OPTIONS.CHECKED_OPTION_1 )
			).toBeHidden();
			await toggle.selectOption( { label: 'Show' } );

			await expect(
				option( CHECKBOX_OPTIONS.CHECKED_OPTION_1 )
			).toBeChecked();
			await expect(
				option( CHECKBOX_OPTIONS.CHECKED_OPTION_2 )
			).toBeChecked();
			await expect(
				option( CHECKBOX_OPTIONS.UNCHECKED_OPTION_1 )
			).not.toBeChecked();
		} );
	}
} );
