/**
 * Frontend field bootstrapper for PPOM inputs.
 *
 * PHP localizes each field definition into `ppom_input_vars.ppom_inputs`; this
 * file hydrates those definitions into live widgets on the product page. It is
 * the bridge between rendered markup and the other frontend subsystems such as
 * pricing, conditional logic, and file uploads.
 *
 * @see ppom_update_option_prices in js/price/ppom-price.js
 * @see ppom_update_option_prices in js/price/ppom-price-v2.js
 * @see ppom_check_conditions in js/ppom-conditions-v2.js
 * @see ppom_setup_file_upload_input in js/file-upload.js
 */

/**
 * Minimal shape of a localized PPOM field as consumed by the frontend scripts.
 *
 * PHP sends richer metadata, but these are the keys repeatedly used across the
 * field bootstrapper, price engines, and condition/upload helpers.
 *
 * @typedef {{
 *   data_name: string,
 *   type: string,
 *   title?: string,
 *   field_type?: string,
 *   input_mask?: string,
 *   discount_type?: string,
 *   options?: Array<Object> | string,
 *   images?: Array<Object>,
 *   audio?: Array<Object>
 * }} PPOMLocalizedFieldMeta
 */

'use strict';

/* global ppom_input_vars */

// Runtime caches shared by bulk quantity and price-matrix widgets.
const ppom_bulkquantity_meta = [];
let ppom_pricematrix_discount_type = '';

// Checkboxes whose field can limit how many stay selected.
const PPOM_LIMITED_INPUTS =
	'.ppom-image-select .pre_upload_image input[type="checkbox"],' +
	' .ppom_upload_image_box .pre_upload_image input[type="checkbox"],' +
	' input[type="checkbox"][data-max-selection]';

/**
 * Click position of each picked option; preselected options have none.
 *
 * @type {WeakMap<HTMLInputElement, number>}
 */
const ppom_option_click_order = new WeakMap();
let ppom_option_click_count = 0;

jQuery( function ( $ ) {
	// Boot the product-form behaviors once WooCommerce and PPOM markup exist.
	// Tooltip Init
	// $('.ppom-tooltip').powerTip({
	//     placement: 'n',
	//     smartPlacement: true,
	//     mouseOnToPopup: true
	// });

	// Remove Emoji from text input
	// $('.ppom-wrapper').on('input keyup', 'input[type="text"]', function(e) {

	//     const input_val = $(this).val();
	//     const new_val = input_val.replace(/([\u2700-\u27BF]|[\uE000-\uF8FF]|\uD83C[\uDC00-\uDFFF]|\uD83D[\uDC00-\uDFFF]|[\u2011-\u26FF]|\uD83E[\uDD10-\uDDFF])/g, '');
	//     $(this).val(new_val);
	// });

	// $('[data-toggle="tooltip"]').tooltip({container:'body', trigger:'hover'});
	const wc_cart_button = jQuery( 'form.cart' ).find(
		'button[name="add-to-cart"]'
	);
	const wc_cart_form = jQuery( 'form.cart' );

	// Measure
	$( '.ppom-measure' )
		.off( 'change.ppom' )
		.on( 'change.ppom', '.ppom-measure-unit', function ( e ) {
			e.preventDefault();
			// console.log($(this).text());

			$( this )
				.closest( '.ppom-measure' )
				.find( '.ppom-measure-input' )
				.trigger( 'change' );
		} );

	// Disable ajax add to cart
	wc_cart_button.removeClass( 'ajax_add_to_cart' );

	// Range slider updated
	$( document )
		.off( 'ppom_range_slider_updated.ppom' )
		.on( 'ppom_range_slider_updated.ppom', function ( e ) {
			// console.log(wc_product_qty);
			$( 'form.cart' ).find( 'input[name="quantity"]' ).val( e.qty );
			// wc_product_qty.val(e.qty);
			ppom_update_option_prices();
		} );

	// Delegated so fields copied by a field repeater are limited too.
	$( document )
		.off( 'click.ppomSelectionLimit' )
		.on( 'click.ppomSelectionLimit', PPOM_LIMITED_INPUTS, function () {
			// Palettes reject the extra click with their own message.
			if ( this.checked && ! this.closest( '.ppom-palettes' ) ) {
				ppom_limit_selected_options( this );
			}
		} );

	// move modals to body bottom
	if ( $( '.ppom-modals' ).length > 0 ) {
		$( '.ppom-modals' ).appendTo( 'body' );
	}

	ppom_init_js_for_ppom_fields( ppom_input_vars.ppom_inputs );

	// Re-init ppom fields.
	$( document ).on( 'ppom_reinit', function ( e, product_id ) {
		if ( typeof product_id !== 'undefined' ) {
			ppom_input_vars = ppom_get_product_data( product_id );
		}

		if (
			null !== ppom_input_vars &&
			typeof 'undefined' !== ppom_input_vars &&
			ppom_input_vars.ppom_inputs
		) {
			ppom_init_js_for_ppom_fields( ppom_input_vars.ppom_inputs );
		}
	} );
} );

/**
 * Whether the datepicker's current minDate resolves to a date before today.
 *
 * @param {Object} input_selector jQuery object wrapping the datepicker input.
 * @return {boolean} True when there is no minDate or it resolves to a past date.
 */
function ppom_datepicker_min_date_is_past( input_selector ) {
	const picker = jQuery.datepicker;

	if (
		! picker ||
		typeof picker._getInst !== 'function' ||
		typeof picker._getMinMaxDate !== 'function'
	) {
		return true;
	}

	let min_date = null;

	try {
		min_date = picker._getMinMaxDate(
			picker._getInst( input_selector.get( 0 ) ),
			'min'
		);
	} catch ( e ) {
		return true;
	}

	if ( ! min_date ) {
		return true;
	}

	const today = new Date();
	today.setHours( 0, 0, 0, 0 );
	min_date.setHours( 0, 0, 0, 0 );

	return min_date < today;
}

/**
 * Get how many options can stay selected together with the given one.
 *
 * @param {HTMLInputElement} input
 * @return {number} Selection limit; zero or less means unlimited.
 */
function ppom_get_selection_limit( input ) {
	const { allowMultiple, maxSelection, maxSelected } = input.dataset;

	// The legacy view uses radio inputs for single selection.
	if ( input.closest( '.ppom-image-select' ) && ! allowMultiple ) {
		return 1;
	}

	return parseInt( maxSelection ?? maxSelected ) || 0;
}

/**
 * Get the selected options that share a limit with the given one.
 *
 * @param {HTMLInputElement} input
 * @return {HTMLInputElement[]} Selected inputs in page order.
 */
function ppom_get_selected_options( input ) {
	const container =
		input.closest(
			'.ppom-image-select, .ppom_upload_image_box, .ppom-field-wrapper'
		) ?? document;

	return Array.from(
		container.querySelectorAll( PPOM_LIMITED_INPUTS )
	).filter(
		( option ) =>
			option.checked &&
			option.dataset.data_name === input.dataset.data_name
	);
}

/**
 * Uncheck the oldest selected options until the field's limit is respected.
 *
 * @param {HTMLInputElement} input The option that was just selected.
 * @return {void}
 */
function ppom_limit_selected_options( input ) {
	ppom_option_click_order.set( input, ++ppom_option_click_count );

	const limit = ppom_get_selection_limit( input );
	if ( limit < 1 ) {
		return;
	}

	const clickOrder = ( option ) => ppom_option_click_order.get( option ) ?? 0;
	const others = ppom_get_selected_options( input )
		.filter( ( option ) => option !== input )
		.sort( ( a, b ) => clickOrder( a ) - clickOrder( b ) );

	others
		.slice( 0, Math.max( 0, others.length + 1 - limit ) )
		.forEach( ( option ) => {
			option.checked = false;
		} );
}

/**
 * Keep only the first allowed options of every field selected without a click.
 *
 * @return {HTMLInputElement[]} The options that were unchecked.
 */
function ppom_limit_preselected_options() {
	const unchecked = [];

	document.querySelectorAll( PPOM_LIMITED_INPUTS ).forEach( ( input ) => {
		const limit = ppom_get_selection_limit( input );
		if ( ! input.checked || limit < 1 ) {
			return;
		}

		ppom_get_selected_options( input )
			.slice( limit )
			.forEach( ( option ) => {
				option.checked = false;
				unchecked.push( option );
			} );
	} );

	return unchecked;
}

/**
 * Hydrate each localized field definition with the JS behavior its type needs.
 *
 * @param {PPOMLocalizedFieldMeta[]} ppom_fields
 * @return {void}
 */
function ppom_init_js_for_ppom_fields( ppom_fields ) {
	// Prices and conditions may already have read the extra options.
	jQuery( ppom_limit_preselected_options() ).trigger( 'change' );

	if ( ppom_input_vars.sp_force_display_block === 'on' ) {
		// Fixed the form button issue
		if ( ppom_fields && ppom_fields.length > 0 ) {
			const css_type = jQuery( 'form.cart' ).css( 'display' );
			if ( css_type === 'flex' ) {
				jQuery( 'form.cart' ).addClass( 'ppom-flex-controller' );
			}
		}
	}

	jQuery.each( ppom_fields, function ( index, input ) {
		const InputSelector = jQuery( '#' + input.data_name );
		if ( InputSelector.data( 'ppom-initialized' ) === true ) {
			return;
		}

		// Applying JS on inputs
		switch ( input.type ) {
			// masking
			case 'text':
				if ( input.input_mask == undefined || input.input_mask == '' ) {
					break;
				}
				InputSelector.inputmask();
				if (
					input.type === 'text' &&
					input.input_mask !== '' &&
					input.use_regex !== 'on'
				) {
					InputSelector.inputmask( input.input_mask );
				}
				break;

			// only allow numbers and periods in number fields
			case 'number':
				InputSelector.on( 'keydown keyup keypress', function ( event ) {
					if (
						event.key === 'Backspace' ||
						event.key === 'Delete' ||
						event.key === 'Tab' ||
						( event.ctrlKey === true && event.key === 'a' ) ||
						( event.ctrlKey === true && event.key === 'x' ) ||
						( event.ctrlKey === true &&
							event.key === 'Backspace' ) ||
						( event.which >= 48 && event.which <= 57 ) ||
						( event.which >= 96 && event.which <= 105 ) ||
						( event.key === '.' &&
							$( this ).val().indexOf( '.' ) <= 1 )
					) {
						// think happy thoughts :-)
					} else {
						event.preventDefault();
					}
				} )
					.off( 'focus.ppom blur.ppom' )
					.on( 'focus.ppom blur.ppom', function () {
						if (
							typeof InputSelector.attr( 'max' ) !== 'undefined'
						) {
							if (
								parseFloat( InputSelector.val() ) >
								parseFloat( InputSelector.attr( 'max' ) )
							) {
								InputSelector.val(
									InputSelector.attr( 'max' )
								);
							}
						}
					} );
				break;

			case 'date':
				if ( input.jquery_dp === 'on' ) {
					InputSelector.datepicker( 'destroy' );
					InputSelector.datepicker( {
						changeMonth: true,
						changeYear: true,
						dateFormat: (
							input.date_formats || 'mm/dd/yy'
						).ppom_js_stripSlashes(),
						yearRange: input.year_range,
					} );

					if (
						typeof input.min_date !== 'undefined' &&
						input.min_date.trim().length > 0
					) {
						const min_date = input.min_date.trim();
						InputSelector.datepicker(
							'option',
							'minDate',
							min_date
						);
					}

					if (
						typeof input.past_dates !== 'undefined' &&
						input.past_dates === 'on' &&
						ppom_datepicker_min_date_is_past( InputSelector )
					) {
						// Only clamp to today when min_date is unset or already in the past.
						InputSelector.datepicker( 'option', 'minDate', 0 );
					}

					if ( typeof input.max_date !== 'undefined' ) {
						const max_date = input.max_date.trim();
						InputSelector.datepicker(
							'option',
							'maxDate',
							max_date
						);
					}

					if (
						typeof input.no_weekends !== 'undefined' &&
						input.no_weekends === 'on'
					) {
						InputSelector.datepicker(
							'option',
							'beforeShowDay',
							jQuery.datepicker.noWeekends
						);
					}

					if (
						typeof input.default_value !== 'undefined' &&
						input.default_value.trim().length > 0
					) {
						const default_date = input.default_value.trim();
						InputSelector.datepicker(
							'option',
							'defaultDate',
							default_date
						);
						InputSelector.datepicker( 'setDate', default_date );
					}

					if (
						typeof input.first_day_of_week !== 'undefined' &&
						input.first_day_of_week.trim().length > 0
					) {
						const first_day_of_week =
							input.first_day_of_week.trim();
						InputSelector.datepicker(
							'option',
							'firstDay',
							first_day_of_week
						);
					}
				}
				break;

			case 'image':
				var img_id = input.data_name;
				// Image Tooltip; checked in the browser, the page HTML may be cached for another device.
				if (
					input.show_popup === 'on' &&
					! window.matchMedia( '(hover: none)' ).matches
				) {
					jQuery( '.ppom-zoom-' + img_id ).imageTooltip();
				}

				// Data Tooltip
				// $(".pre_upload_image").tooltip({container: 'body'});
				break;
			// date_range
			case 'daterange':
				InputSelector.daterangepicker( {
					autoApply: input.auto_apply == 'on' ? true : false,
					locale: {
						format:
							input.date_formats !== ''
								? input.date_formats
								: 'YYYY-MM-DD',
					},
					showDropdowns: input.drop_down == 'on' ? true : false,
					showWeekNumbers: input.show_weeks == 'on' ? true : false,
					timePicker: input.time_picker == 'on' ? true : false,
					timePickerIncrement:
						input.tp_increment !== ''
							? parseInt( input.tp_increment )
							: '',
					timePicker24Hour: input.tp_24hours == 'on' ? true : false,
					timePickerSeconds: input.tp_seconds == 'on' ? true : false,
					drops: input.open_style !== '' ? input.open_style : 'down',
					startDate:
						input.start_date == '' ? false : input.start_date,
					endDate: input.end_date == '' ? false : input.end_date,
					minDate: input.min_date == '' ? false : input.min_date,
					maxDate: input.max_date == '' ? false : input.max_date,
				} );
				break;

			// color: iris
			case 'color':
				InputSelector.css( 'background-color', input.default_color );
				var iris_options = {
					palettes: ppom_get_palette_setting( input ),
					hide: input.show_onload == 'on' ? false : true,
					color: input.default_color,
					mode:
						input.palettes_mode != '' ? input.palettes_mode : 'hsv',
					width:
						input.palettes_width != '' ? input.palettes_width : 200,
					change( event, ui ) {
						InputSelector.css(
							'background-color',
							ui.color.toString()
						);
						InputSelector.css( 'color', '#fff' );

						// Getting Color Code for update price
						InputSelector.val( ui.color.toString() );
						if ( typeof ppomPrice !== 'undefined' ) {
							ppomPrice.init();
						}
					},
				};

				InputSelector.iris( iris_options );

				// Following script is added to close picker
				// when color is picked
				jQuery( document )
					.off( 'click.ppomColor' )
					.on( 'click.ppomColor', function ( e ) {
						if (
							! jQuery( e.target ).is(
								'.ppom-input.color, .iris-picker, .iris-picker-inner'
							)
						) {
							jQuery( '.ppom-input.color' ).iris( 'hide' );
							return e;
						}
					} );

				jQuery( '.ppom-input.color' )
					.off( 'click.ppomColor' )
					.on( 'click.ppomColor', function ( event ) {
						jQuery( '.ppom-input.color' ).iris( 'hide' );
						jQuery( this ).iris( 'show' );
						return event;
					} );
				break;

			// Palettes
			case 'palettes':
				const max_selected =
					parseInt( input.max_selected ) || undefined;
				if ( ! max_selected ) {
					break;
				}

				jQuery( document )
					.off(
						'click.ppomPalettes' + input.data_name,
						`.ppom-palettes-${ input.data_name } input.ppom-input`
					)
					.on(
						'click.ppomPalettes' + input.data_name,
						`.ppom-palettes-${ input.data_name } input.ppom-input`,
						function ( e ) {
							if (
								jQuery(
									`.ppom-palettes-${ input.data_name } input.ppom-input:checked`
								).length > max_selected
							) {
								alert(
									`You can only select a maximum of ${ max_selected } ${ input.title } colors`
								);
								e.preventDefault();
								//   return false;
							}
						}
					);
				break;
			// Bulk quantity
			case 'bulkquantity':
				setTimeout( function () {
					jQuery( '.quantity.buttons_added' ).hide();
				}, 50 );
				jQuery( 'form.cart' ).find( '.quantity' ).hide();

				// setting formatter
				/*if ($('form.cart').closest('div').find('.price').length > 0){
                	wc_price_DOM = $('form.cart').closest('div').find('.price');
                }*/

				ppom_bulkquantity_meta[ input.data_name ] = input.options;

				var min_quantity_value = jQuery(
					`.ppom-bulkquantity-qty.${ input.data_name }`
				).val();

				// Starting value
				ppom_bulkquantity_price_manager(
					min_quantity_value,
					input.data_name
				);
				break;

			case 'pricematrix':
				ppom_pricematrix_discount_type = input.discount_type;

				if (
					input.show_slider === 'on' &&
					jQuery( '.ppom-range-slide' ).length > 0
				) {
					const slider = new Slider( '.ppom-range-slide', {
						formatter( value ) {
							jQuery.event.trigger( {
								type: 'ppom_range_slider_updated',
								qty: value,
								time: new Date(),
							} );
							return ppom_input_vars.text_quantity + ': ' + value;
						},
					} );
				}

				jQuery( '.ppom-range-bs-slider' )
					.off( 'change.ppom' )
					.on( 'change.ppom', function ( e ) {
						jQuery.event.trigger( {
							type: 'ppom_range_slider_updated',
							qty: jQuery( this ).val(),
							time: new Date(),
						} );
					} );
				break;
			case 'quantities':
				var enable_plusminus = input.enable_plusminus;
				var field_selectot = jQuery( '.ppom-input-' + input.data_name );
				if ( enable_plusminus == 'on' ) {
					jQuery( '.ppom-quantity', field_selectot ).niceNumber();
				}
				break;
		}

		// Mark this field as initialized to prevent duplicate bindings
		InputSelector.data( 'ppom-initialized', true );
	} );
}

function ppom_get_palette_setting( input ) {
	let palettes_setting = false;
	// first check if palettes is on
	if ( input.show_palettes === 'on' ) {
		palettes_setting = true;
	}
	if ( palettes_setting && input.palettes_colors !== '' ) {
		palettes_setting = input.palettes_colors.split( ',' );
	}

	return palettes_setting;
}

/**
 * Shared field lookup used by pricing, conditions, and file upload helpers.
 *
 * Pass product_id on multi-product pages; the flat global holds the last one.
 *
 * @param {string}        field_id
 * @param {number|string} [product_id]
 * @return {string}
 */
function ppom_get_field_type_by_id( field_id, product_id ) {
	const data =
		( product_id && ppom_get_product_data( product_id ) ) ||
		ppom_input_vars;
	let field_type = '';
	jQuery.each( data.ppom_inputs, function ( i, field ) {
		if ( field.data_name === field_id ) {
			field_type = field.field_type;
		}
	} );

	return field_type;
}

/**
 * Return the full localized field definition for a given data_name.
 *
 * @param {string}        field_id
 * @param {number|string} [product_id]
 * @return {PPOMLocalizedFieldMeta|string}
 */
function ppom_get_field_meta_by_id( field_id, product_id ) {
	const data =
		( product_id && ppom_get_product_data( product_id ) ) ||
		ppom_input_vars;
	let field_meta = '';
	jQuery.each( data.ppom_inputs, function ( i, field ) {
		if ( field.data_name === field_id ) {
			field_meta = field;
		}
	} );

	return field_meta;
}

/**
 * Some flows need all fields of a given type, for example cropper/file setup.
 *
 * @param {string} type
 * @return {PPOMLocalizedFieldMeta[]}
 */
function ppom_get_field_meta_by_type( type ) {
	const field_meta = Array();
	jQuery.each( ppom_input_vars.ppom_inputs, function ( i, field ) {
		if ( field.type === type ) {
			field_meta.push( field );
		}
	} );

	return field_meta;
}

// Keep the range and number UIs for bulkquantity in sync before recalculating.
function ppom_bq_qty_changed( qty, data_name, context ) {
	if ( context === 'range' ) {
		// update the quantity too.
		jQuery( `.ppom-bulkquantity-qty.${ data_name }` ).val( qty );
	} else if ( context === 'number' ) {
		// update slider too.
		jQuery( `input[type=range].${ data_name }` ).val( qty );
	}

	ppom_bulkquantity_price_manager( qty, data_name );
}

/**
 * Parse one endpoint of a `Quantity Range` the way the server does.
 *
 * @param {*} value Raw endpoint from the stored matrix.
 * @return {number|null} Integer value, or null when the server would skip it.
 */
function ppom_bq_parse_range_endpoint( value ) {
	if ( typeof value !== 'string' && typeof value !== 'number' ) {
		return null;
	}

	const trimmed = String( value ).trim();

	if ( ! /^[0-9]{1,15}$/.test( trimmed ) ) {
		return null;
	}

	return Number( trimmed );
}

// Resolve the active bulkquantity row into price/base-price attributes expected
// by the legacy and modern price preview engines.
function ppom_bulkquantity_price_manager( quantity, data_name ) {
	let ppom_base_price = 0;
	const selected_option = jQuery(
		`.ppom-bulkquantity-options.${ data_name } option:selected`
	);
	selected_option.attr( 'data-baseprice', 0 );
	selected_option.attr( 'data-price', 0 );

	jQuery.each(
		JSON.parse( ppom_bulkquantity_meta[ data_name ] ),
		function ( idx, obj ) {
			if ( typeof obj !== 'object' || obj === null ) {
				return;
			}

			const raw_range = obj[ 'Quantity Range' ];

			if (
				typeof raw_range !== 'string' &&
				typeof raw_range !== 'number' &&
				typeof raw_range !== 'boolean'
			) {
				return;
			}

			const qty_range = String( raw_range ).split( '-' );
			const qty_range_from = ppom_bq_parse_range_endpoint(
				qty_range[ 0 ]
			);
			const qty_range_to = ppom_bq_parse_range_endpoint( qty_range[ 1 ] );

			// A tier the server would skip must be skipped here too, or the
			// preview prices a row checkout ignores.
			if ( qty_range_from === null || qty_range_to === null ) {
				return;
			}

			if ( quantity >= qty_range_from && quantity <= qty_range_to ) {
				// Setting Initial Price to 0 and taking base price
				ppom_base_price =
					obj[ 'Base Price' ] == undefined ||
					obj[ 'Base Price' ] == ''
						? 0
						: obj[ 'Base Price' ];
				selected_option.attr( 'data-baseprice', ppom_base_price );

				// Taking selected variation price
				const variation = jQuery( '.ppom-bulkquantity-options' ).val();
				const var_price = obj[ variation ];
				selected_option.attr( 'data-price', var_price );

				return false;
			}
		}
	);

	ppom_update_option_prices();
}

String.prototype.ppom_js_stripSlashes = function () {
	return this.replace( /\\(.)/gm, '$1' );
};

/**
 * Get the localized data for a specific product.
 * falling back to the single-product structure if needed.
 *
 * @param {number} productId
 * @returns {object|null}
 */
function ppom_get_product_data( productId ) {
	if (
		typeof window[ 'ppom_input_vars_by_product' ] !== 'undefined' &&
		window[ 'ppom_input_vars_by_product' ][ productId ]
	) {
		return window[ 'ppom_input_vars_by_product' ][ productId ];
	}

	// Fallback to single-product data for backward compatibility
	if (
		typeof window[ 'ppom_input_vars' ] !== 'undefined' &&
		window[ 'ppom_input_vars' ].product_id == productId
	) {
		return window[ 'ppom_input_vars' ];
	}

	return null;
}
