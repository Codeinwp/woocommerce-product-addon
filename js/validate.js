/**
 * PPOM Validate
 * @Since version 24.2
 * By: Najeeb Ahmad
 * Date: January 19, 2022
 */

/*global jQuery ppom_get_element_value ppom_input_vars*/

const PPOM_Validate = {
	field_meta: ppom_input_vars.field_meta.filter(
		( f ) => f.required === 'on' || f.type === 'quantities'
	),
	passed: true,
	$ppom_input: jQuery( '.ppom-input.ppom-required' ),
	$ppom_input_texts: jQuery(
		'.ppom-input.ppom-required.text, .ppom-input.ppom-required.email, .ppom-input.ppom-required.number,.ppom-input.ppom-required.quantityoption,.ppom-measure-input'
	),

	init: async () => {
		jQuery( document ).bind(
			'ppom_uploaded_file_removed',
			async function ( e ) {
				PPOM_Validate.validate_data().then(
					PPOM_Validate.enable_button,
					PPOM_Validate.disable_button
				);
			}
		);

		jQuery( document ).bind( 'ppom_field_shown', async function ( e ) {
			PPOM_Validate.validate_data().then(
				PPOM_Validate.enable_button,
				PPOM_Validate.disable_button
			);
		} );

		jQuery( document ).bind( 'ppom_field_hidden', async function ( e ) {
			PPOM_Validate.validate_data().then(
				PPOM_Validate.enable_button,
				PPOM_Validate.disable_button
			);
		} );

		jQuery( document ).on(
			'change',
			PPOM_Validate.$ppom_input,
			async function ( e ) {
				PPOM_Validate.validate_data().then(
					PPOM_Validate.enable_button,
					PPOM_Validate.disable_button
				);
			}
		);

		// Phone widgets mount after init, so delegate from the PHP-rendered root.
		jQuery( document ).on( 'input', '.ppom-addon-phone', function () {
			PPOM_Validate.validate_data().then(
				PPOM_Validate.enable_button,
				PPOM_Validate.disable_button
			);
		} );

		// keyup events for texts input e.g: text,email,number
		PPOM_Validate.$ppom_input_texts.keyup( async function ( e ) {
			PPOM_Validate.validate_data().then(
				PPOM_Validate.enable_button,
				PPOM_Validate.disable_button
			);
		} );

		PPOM_Validate.validate_data().then(
			PPOM_Validate.enable_button,
			PPOM_Validate.disable_button
		);
	},

	validate_data: () => {
		return new Promise( function ( resolve, reject ) {
			const invalid_fields = PPOM_Validate.field_meta.filter(
				( f ) =>
					! PPOM_Validate.field_has_valid_data( f ) &&
					! PPOM_Validate.is_field_hidden( f.data_name )
			);
			const validate_result = invalid_fields.length > 0 ? false : true;
			//console.log(invalid_fields);

			return validate_result ? resolve() : reject( invalid_fields );
		} );
	},

	is_field_hidden: ( data_name ) => {
		// console.log(data_name, jQuery(`.ppom-field-wrapper.${data_name}.ppom-c-hide`).length > 0);
		return (
			jQuery( `.ppom-field-wrapper.${ data_name }.ppom-c-hide` ).length >
			0
		);
	},

	/**
	 * When a variation is hidden.
	 * @param invalid_fields
	 */
	disable_button: ( invalid_fields ) => {
		const $form = jQuery( 'form.cart' );
		$form
			.find( '.single_add_to_cart_button' )
			.removeClass( 'wc-variation-is-unavailable' )
			.addClass( 'disabled wc-variation-selection-needed' )
			.prop( 'disabled', true );
		$form
			.find( '.woocommerce-variation-add-to-cart' )
			.removeClass( 'woocommerce-variation-add-to-cart-enabled' )
			.addClass( 'woocommerce-variation-add-to-cart-disabled' )
			.prop( 'disabled', true );

		// console.log('disabled', invalid_fields);
		PPOM_Validate.show_errors( invalid_fields );
	},

	enable_button: () => {
		const $form = jQuery( 'form.cart' );
		$form
			.find( '.single_add_to_cart_button' )
			.removeClass(
				'disabled wc-variation-selection-needed wc-variation-is-unavailable'
			)
			.prop( 'disabled', false );
		$form
			.find( '.woocommerce-variation-add-to-cart' )
			.removeClass( 'woocommerce-variation-add-to-cart-disabled' )
			.addClass( 'woocommerce-variation-add-to-cart-enabled' )
			.prop( 'disabled', false );

		//hide error
		jQuery( '#ppom-error-container' ).html( '' );
	},

	show_errors: ( invalid_fields ) => {
		//console.log(invalid_fields);
		const $container = jQuery( '#ppom-error-container' ).html( '' );
		const $ul_container = jQuery( '<ul/>' )
			.addClass( 'woocommerce-error' )
			.appendTo( $container );
		invalid_fields.forEach( ( f ) =>
			$ul_container.append(
				`<li>${ PPOM_Validate.get_message( f ) }</li>`
			)
		);
	},

	get_message( field_meta ) {
		if ( ( field_meta.error_message ?? '' ) !== '' ) {
			return field_meta.error_message;
		}

		const limit_validation =
			PPOM_Validate.get_limit_validation( field_meta );
		return limit_validation?.message
			? `<b>${ field_meta.title }</b>: ${ limit_validation.message }`
			: `<b>${ field_meta.title }</b> ${ ppom_input_vars.validate_msg }`;
	},

	get_limit_validation( field ) {
		if ( [ 'imageselect', 'fonts', 'phone' ].includes( field.type ) ) {
			return null;
		}

		const data_name = field.data_name;
		const ppom_type =
			field.type === 'quantities'
				? field.type
				: PPOM_Validate.get_input_dom_type( data_name );
		let value;
		let minimum = field.min_checked;
		let maximum = field.max_checked;

		switch ( ppom_type ) {
			case 'palettes':
			case 'checkbox':
				maximum =
					( field.type === 'palettes' && field.max_selected ) ||
					maximum;
				value = jQuery(
					`input[name="ppom[fields][${ data_name }][]"]:checked`
				).length;
				break;
			case 'image':
				value = jQuery(
					`.ppom-input[data-data_name="${ data_name }"]:checked`
				).length;
				break;
			case 'quantities':
				minimum = field.min_qty;
				maximum = field.max_qty;
				value = 0;
				jQuery(
					`input.ppom-quantity[data-data_name="${ data_name }"]`
				).each( function () {
					value += Number( jQuery( this ).val() );
				} );
				break;
			default:
				return null;
		}

		if ( minimum && value < Number( minimum ) ) {
			return {
				valid: false,
				message: `${ ppom_input_vars.image_min_msg } ${ Number(
					minimum
				) }`,
			};
		}
		if ( maximum && value > Number( maximum ) ) {
			return {
				valid: false,
				message: `${ ppom_input_vars.image_max_msg } ${ Number(
					maximum
				) }`,
			};
		}

		return {
			valid: ppom_type === 'quantities' || value !== 0,
			message: '',
		};
	},

	field_has_valid_data( field ) {
		const data_name = field.data_name;
		let ppom_type = PPOM_Validate.get_input_dom_type( data_name );
		if (
			field.type === 'imageselect' ||
			field.type === 'quantities' ||
			field.type === 'fonts' ||
			field.type === 'phone'
		) {
			ppom_type = field.type;
		}

		const limit_validation = PPOM_Validate.get_limit_validation( field );
		if ( limit_validation ) {
			return limit_validation.valid;
		}

		let element_value = '';
		// console.log(field, ppom_type);

		switch ( ppom_type ) {
			case 'switcher':
			case 'radio':
				element_value = jQuery(
					`.ppom-input[data-data_name="${ data_name }"]:checked`
				).length;
				return element_value !== 0;
				break;
			case 'imageselect':
				element_value = jQuery(
					`.ppom-input[data-data_name="${ data_name }"]:checked`
				).length;
				// element_value = 0;
				return element_value !== 0;
				break;
			case 'fonts':
				element_value = jQuery(
					`#ppom-font-picker-${ data_name }`
				).data( 'fontfamily' );
				// element_value = 0;
				return element_value !== undefined;
				break;
			case 'fixedprice':
				var render_type = jQuery( `.ppom-input-${ data_name }` ).attr(
					'data-input'
				);
				if ( render_type == 'radio' ) {
					element_value = jQuery(
						`.ppom-input[data-data_name="${ data_name }"]:checked`
					).length;
				} else {
					element_value = jQuery(
						`.ppom-input[data-data_name="${ data_name }"]`
					).val().length;
				}
				return element_value !== 0;
				break;
			case 'phone':
				return PPOM_Validate.phone_has_number( data_name );
			case 'measure':
				element_value =
					jQuery( `#${ data_name }` ).val() != null
						? jQuery( `#${ data_name }` ).val().length
						: 0;
				return element_value !== 0;
				break;

			default:
				element_value =
					jQuery(
						`.ppom-input[data-data_name="${ data_name }"]`
					).val() != null
						? jQuery(
								`.ppom-input[data-data_name="${ data_name }"]`
						  ).val().length
						: 0;
				return element_value !== 0;
				break;
		}
	},

	/**
	 * @param {string} data_name Sanitized field data name.
	 * @return {boolean} Whether digits follow the dial code.
	 */
	phone_has_number( data_name ) {
		// The widget's only named input is the hidden submission field.
		const $submission = jQuery(
			`input[name="ppom[fields][${ data_name }]"]`
		);
		const value = $submission.val() || '';
		// The submission keeps the dial code after the number is deleted; the
		// visible input shows it as the first token.
		const dial_code = (
			$submission
				.closest( '.ppom-addon-phone' )
				.find( 'input[type="tel"]' )
				.val() || ''
		)
			.split( ' ' )[ 0 ]
			.replace( /\D/g, '' );

		return value !== '' && value !== dial_code;
	},

	text_events( e ) {
		console.log( e.target );
	},

	get_input_dom_type( data_name ) {
		// const field_obj = jQuery(`input[name="ppom[fields][${data_name}]"], input[name="ppom[fields][${data_name}[]]"], select[name="ppom[fields][${data_name}]"]`);
		const field_obj = jQuery(
			`.ppom-input[data-data_name="${ data_name }"]`
		);
		const ppom_type = field_obj
			.closest( '.ppom-field-wrapper' )
			.data( 'type' );
		return ppom_type;
	},
};

PPOM_Validate.init();
