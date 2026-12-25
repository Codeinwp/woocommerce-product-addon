/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	attachPpomGroupToProducts,
	buildImageField,
	buildTextField,
	createPpomGroup,
	createSimpleProduct,
	setPpomSettings,
} from '../fixtures/index.js';

const PIXEL =
	'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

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
	const product = await createSimpleProduct( requestUtils );
	const { ppomId } = await createPpomGroup( requestUtils, {
		groupName: `Image limit ${ fieldArgs.dataName }`,
		fields: [
			buildImageField( {
				title: 'Sticker',
				multiple_allowed: 'on',
				...fieldArgs,
				images: [ 'A', 'B', 'C' ].map( ( title, index ) => ( {
					title,
					price: '',
					link: PIXEL,
					id: String( 9001 + index ),
					image_id: String( 9001 + index ),
				} ) ),
			} ),
			...extraFields,
		],
	} );
	await attachPpomGroupToProducts( requestUtils, {
		ppomId,
		productIds: [ product.id ],
	} );
	await page.goto( `/?p=${ product.id }` );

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

test.describe( 'Images field selection limit', () => {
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
} );
