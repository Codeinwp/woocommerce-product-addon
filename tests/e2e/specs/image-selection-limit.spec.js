/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	attachPpomGroupToProducts,
	buildCheckboxField,
	buildImageField,
	buildPalettesField,
	buildSelectField,
	buildTextField,
	createPpomGroup,
	createSimpleProduct,
	setLegacyConditionsScript,
	setPpomSettings,
} from '../fixtures/index.js';

const PIXEL =
	'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

/**
 * Creates a product with the given fields and opens it.
 *
 * @param {import('@playwright/test').Page}                             page
 * @param {import('@wordpress/e2e-test-utils-playwright').RequestUtils} requestUtils
 * @param {Object[]}                                                    fields
 * @param {Record<string, string>}                                      [query]      Extra URL parameters.
 * @return {Promise<void>}
 */
async function openProduct( page, requestUtils, fields, query = {} ) {
	const product = await createSimpleProduct( requestUtils );
	const { ppomId } = await createPpomGroup( requestUtils, {
		groupName: 'Selection limit',
		fields,
	} );
	await attachPpomGroupToProducts( requestUtils, {
		ppomId,
		productIds: [ product.id ],
	} );
	await page.goto(
		`/?${ new URLSearchParams( { p: String( product.id ), ...query } ) }`
	);
}

/**
 * Builds a multiple-selection Images field.
 *
 * @param {Record<string, string>} fieldArgs
 * @param {string[]}               [titles]
 * @return {Object} Field definition.
 */
function buildImages( fieldArgs, titles = [ 'A', 'B', 'C' ] ) {
	return buildImageField( {
		title: 'Sticker',
		multiple_allowed: 'on',
		...fieldArgs,
		images: titles.map( ( title, index ) => ( {
			title,
			price: '',
			link: PIXEL,
			id: String( 9001 + index ),
			image_id: String( 9001 + index ),
		} ) ),
	} );
}

/**
 * Creates a product with one multiple-selection Images field and opens it.
 *
 * @param {import('@playwright/test').Page}                             page
 * @param {import('@wordpress/e2e-test-utils-playwright').RequestUtils} requestUtils
 * @param {Record<string, string>}                                      fieldArgs
 * @param {Object[]}                                                    [extraFields]
 * @return {Promise<(title: string) => import('@playwright/test').Locator>} Finds an image input by title.
 */
async function openImageProduct(
	page,
	requestUtils,
	fieldArgs,
	extraFields = []
) {
	await openProduct( page, requestUtils, [
		buildImages( fieldArgs ),
		...extraFields,
	] );

	return ( title ) =>
		page.locator(
			`input[data-data_name="${ fieldArgs.dataName }"][data-label="${ title }"]`
		);
}

/**
 * Clicks an image input the way a shopper toggles it, even if CSS hides it.
 *
 * @param {import('@playwright/test').Locator} input
 * @return {Promise<void>}
 */
async function toggle( input ) {
	await input.evaluate( ( el ) => el.click() );
}

test.describe( 'Selection limit', () => {
	test( 'legacy view keeps one image and updates dependent fields', async ( {
		page,
		requestUtils,
	} ) => {
		const image = await openImageProduct(
			page,
			requestUtils,
			{ dataName: 'legacy_one', legacy_view: 'on', max_checked: '1' },
			[
				buildTextField( {
					title: 'Text for B',
					dataName: 'text_for_b',
					logic: 'on',
					conditions: {
						visibility: 'Show',
						bound: 'All',
						rules: [
							{
								elements: 'legacy_one',
								operators: 'is',
								element_values: 'B',
							},
						],
					},
				} ),
			]
		);
		const dependent = page.locator( '#text_for_b' );

		await toggle( image( 'A' ) );
		await expect( dependent ).toBeHidden();

		await toggle( image( 'B' ) );
		await expect( image( 'A' ) ).not.toBeChecked();
		await expect( image( 'B' ) ).toBeChecked();
		await expect( dependent ).toBeVisible();
	} );

	test( 'legacy view without a limit keeps every image', async ( {
		page,
		requestUtils,
	} ) => {
		const image = await openImageProduct( page, requestUtils, {
			dataName: 'legacy_unlimited',
			legacy_view: 'on',
		} );

		for ( const title of [ 'A', 'B', 'C' ] ) {
			await toggle( image( title ) );
		}
		for ( const title of [ 'A', 'B', 'C' ] ) {
			await expect( image( title ) ).toBeChecked();
		}
	} );

	for ( const [ view, legacyView ] of [
		[ 'legacy', 'on' ],
		[ 'default', '' ],
	] ) {
		test( `${ view } view drops the image picked first`, async ( {
			page,
			requestUtils,
		} ) => {
			const image = await openImageProduct( page, requestUtils, {
				dataName: `${ view }_two`,
				legacy_view: legacyView,
				max_checked: '2',
			} );

			for ( const title of [ 'C', 'A', 'B' ] ) {
				await toggle( image( title ) );
			}
			await expect( image( 'C' ) ).not.toBeChecked();
			await expect( image( 'A' ) ).toBeChecked();
			await expect( image( 'B' ) ).toBeChecked();
		} );

		test( `${ view } view counts the preselected image`, async ( {
			page,
			requestUtils,
		} ) => {
			const image = await openImageProduct( page, requestUtils, {
				dataName: `${ view }_preselected`,
				legacy_view: legacyView,
				max_checked: '1',
				selected: 'A',
			} );
			await expect( image( 'A' ) ).toBeChecked();

			await toggle( image( 'B' ) );
			await expect( image( 'A' ) ).not.toBeChecked();
			await expect( image( 'B' ) ).toBeChecked();
		} );

		test( `${ view } view lets a deselected image be picked again`, async ( {
			page,
			requestUtils,
		} ) => {
			const image = await openImageProduct( page, requestUtils, {
				dataName: `${ view }_again`,
				legacy_view: legacyView,
				max_checked: '1',
			} );

			await toggle( image( 'A' ) );
			await toggle( image( 'A' ) );
			await expect( image( 'A' ) ).not.toBeChecked();
			await toggle( image( 'A' ) );
			await expect( image( 'A' ) ).toBeChecked();
		} );

		test( `${ view } view limits images copied after the page loaded`, async ( {
			page,
			requestUtils,
		} ) => {
			const dataName = `${ view }_copied`;
			await openImageProduct( page, requestUtils, {
				dataName,
				legacy_view: legacyView,
				max_checked: '1',
			} );

			const checked = await page
				.locator( `input[data-data_name="${ dataName }"]` )
				.first()
				.evaluate( ( el ) => {
					const field = el.closest( 'fieldset' );
					const copy = field.cloneNode( true );
					field.after( copy );
					const inputs = [ ...copy.querySelectorAll( 'input' ) ];
					inputs[ 0 ].click();
					inputs[ 1 ].click();

					return inputs.map( ( input ) => input.checked );
				} );
			expect( checked ).toEqual( [ false, true, false ] );
		} );
	}

	test.describe( 'with legacy inputs rendering', () => {
		test.beforeEach( async ( { requestUtils } ) => {
			await setPpomSettings( requestUtils, {
				ppom_enable_legacy_inputs_rendering: 'yes',
			} );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await setPpomSettings( requestUtils, {
				ppom_enable_legacy_inputs_rendering: '',
			} );
		} );

		for ( const [ view, legacyView ] of [
			[ 'legacy', 'on' ],
			[ 'default', '' ],
		] ) {
			test( `${ view } view keeps one image`, async ( {
				page,
				requestUtils,
			} ) => {
				const image = await openImageProduct( page, requestUtils, {
					dataName: `old_${ view }`,
					legacy_view: legacyView,
					max_checked: '1',
				} );

				await toggle( image( 'A' ) );
				await toggle( image( 'B' ) );
				await expect( image( 'A' ) ).not.toBeChecked();
				await expect( image( 'B' ) ).toBeChecked();
			} );
		}
	} );

	for ( const [ renderer, legacyInputs ] of [
		[ 'default', '' ],
		[ 'legacy', 'yes' ],
	] ) {
		test.describe( `every field with ${ renderer } inputs rendering`, () => {
			test.beforeEach( async ( { requestUtils } ) => {
				await setPpomSettings( requestUtils, {
					ppom_enable_legacy_inputs_rendering: legacyInputs,
				} );
			} );

			test.afterEach( async ( { requestUtils } ) => {
				await setPpomSettings( requestUtils, {
					ppom_enable_legacy_inputs_rendering: '',
				} );
			} );

			test( 'a Checkbox field keeps the last ticked option', async ( {
				page,
				requestUtils,
			} ) => {
				await openProduct( page, requestUtils, [
					buildCheckboxField( {
						title: 'Extras',
						dataName: 'extras',
						max_checked: '1',
						options: [
							{ label: 'Red', value: 'red' },
							{ label: 'Blue', value: 'blue' },
						],
					} ),
				] );
				const option = ( value ) =>
					page.locator(
						`input[data-data_name="extras"][value="${ value }"]`
					);

				await toggle( option( 'Red' ) );
				await toggle( option( 'Blue' ) );
				await expect( option( 'Red' ) ).not.toBeChecked();
				await expect( option( 'Blue' ) ).toBeChecked();
			} );

			test( 'extra preselected options are unticked on load', async ( {
				page,
				requestUtils,
			} ) => {
				// Image defaults hold one title; a cart edit link restores several.
				const query = {};
				for ( const name of [ 'images', 'legacy_images' ] ) {
					query[ `${ name }[0][image_id]` ] = '9001';
					query[ `${ name }[1][image_id]` ] = '9002';
				}
				await openProduct(
					page,
					requestUtils,
					[
						buildImages(
							{
								dataName: 'images',
								max_checked: '1',
							},
							[ 'A', 'B' ]
						),
						buildImages(
							{
								dataName: 'legacy_images',
								legacy_view: 'on',
								max_checked: '1',
							},
							[ 'A', 'B' ]
						),
						buildCheckboxField( {
							title: 'Extras',
							dataName: 'extras',
							max_checked: '1',
							checked: [ 'Red', 'Blue' ],
							options: [
								{ label: 'Red', value: 'red' },
								{ label: 'Blue', value: 'blue' },
							],
						} ),
						buildPalettesField( {
							title: 'Colors',
							dataName: 'colors',
							multiple_allowed: 'on',
							max_selected: '1',
							selected: '#ff0000,#0000ff',
							options: [
								{ option: '#ff0000', id: 'red' },
								{ option: '#0000ff', id: 'blue' },
							],
						} ),
					],
					query
				);

				for ( const name of [
					// The old renderer restores no image list.
					...( legacyInputs ? [] : [ 'images', 'legacy_images' ] ),
					'extras',
					'colors',
				] ) {
					const inputs = page.locator(
						`input[data-data_name="${ name }"]`
					);
					await expect( inputs ).toHaveCount( 2 );
					await expect( inputs.first() ).toBeChecked();
					await expect( inputs.last() ).not.toBeChecked();
				}
			} );
		} );
	}

	for ( const legacyScript of [ false, true ] ) {
		test( `defaults of a field shown again respect the limit with the ${
			legacyScript ? 'legacy' : 'default'
		} conditions script`, async ( { page, requestUtils } ) => {
			await setLegacyConditionsScript( requestUtils, legacyScript );
			await openProduct( page, requestUtils, [
				buildSelectField( {
					title: 'Gift',
					dataName: 'gift',
					options: [
						{ label: 'No', value: 'no' },
						{ label: 'Yes', value: 'yes' },
					],
				} ),
				buildCheckboxField( {
					title: 'Extras',
					dataName: 'extras',
					max_checked: '1',
					checked: [ 'Red', 'Blue' ],
					options: [
						{ label: 'Red', value: 'red' },
						{ label: 'Blue', value: 'blue' },
					],
					logic: 'on',
					conditions: {
						visibility: 'Show',
						bound: 'All',
						rules: [
							{
								elements: 'gift',
								operators: 'is',
								element_values: 'Yes',
							},
						],
					},
				} ),
			] );
			const extras = page.locator( 'input[data-data_name="extras"]' );
			await expect( extras.first() ).not.toBeChecked();

			await page
				.locator( 'select[name="ppom[fields][gift]"]' )
				.selectOption( 'Yes' );
			await expect( extras.first() ).toBeChecked();
			await expect( extras.last() ).not.toBeChecked();
			await setLegacyConditionsScript( requestUtils, false );
		} );
	}
} );
