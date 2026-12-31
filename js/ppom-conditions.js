/**
 * Legacy PPOM conditional-logic engine.
 *
 * This version works with the older `ppom_input_vars.conditions` structure.
 * It still emits the same hidden/shown events so the rest of the frontend and
 * the hidden `conditionally_hidden` payload remain compatible with PHP.
 */
/* global ppom_limit_preselected_options */
'use strict';

const ppom_field_matched_rules = {};
const ppom_hidden_fields = [];
jQuery( function ( $ ) {
	// Legacy mode recalculates all conditions after each relevant field change.
	$( '.ppom-wrapper' ).on(
		'change keyup',
		'select, textarea, input:radio, input:checkbox, input:text,' +
			' input[type="number"], input[type="email"], input[type="date"]',
		function ( e ) {
			ppom_check_conditions();
		}
	);

	$( document ).on( 'ppom_field_shown', function ( e ) {
		// Remove from array
		$.each( ppom_hidden_fields, function ( i, item ) {
			if ( item === e.field ) {
				// Set checked/selected again
				ppom_set_default_option( item );

				ppom_hidden_fields.splice( i, 1 );
				$.event.trigger( {
					type: 'ppom_hidden_fields_updated',
					field: e.field,
					time: new Date(),
				} );
			}
		} );

		// Apply FileAPI to DOM
		const field_meta = ppom_get_field_meta_by_id( e.field );
		if ( field_meta.type === 'file' || field_meta.type === 'cropper' ) {
			ppom_setup_file_upload_input( field_meta );
		}

		// Price Matrix
		if ( field_meta.type == 'pricematrix' ) {
			// Resettin
			$( '.ppom_pricematrix' ).removeClass( 'active' );

			// Set Active
			const classname = '.' + field_meta.data_name;
			// console.log(classname);
			$( classname ).find( '.ppom_pricematrix' ).addClass( 'active' );
		}

		//Imageselect (Image dropdown)
		if ( field_meta.type === 'imageselect' ) {
			const dd_selector = 'ppom_imageselect_' + field_meta.data_name;
			const ddData = $( '#' + dd_selector ).data( 'ddslick' );
			const image_replace = $( '#' + dd_selector ).attr(
				'data-enable-rpimg'
			);
			ppom_create_hidden_input( ddData );
			ppom_update_option_prices();
			setTimeout( function () {
				ppom_image_selection( ddData, image_replace );
			}, 100 );
			// $('#'+dd_selector).ddslick('select', {index: 0 });
		}

		// Multiple Select Addon
		if ( field_meta.type === 'multiple_select' ) {
			const selector = jQuery(
				'select[name="ppom[fields][' + field_meta.data_name + '][]"]'
			);
			const selected_value = selector.val();
			const default_value = field_meta.selected;

			if ( selected_value === null && default_value ) {
				const selected_opt_arr = default_value.split( ',' );

				selector.val( selected_opt_arr ).trigger( 'change' );

				const selected_options = selector.find( 'option:selected' );
				jQuery.each(
					selected_options,
					function ( index, default_selected ) {
						const option_id =
							jQuery( default_selected ).attr( 'data-option_id' );
						const option_label =
							jQuery( default_selected ).attr(
								'data-optionlabel'
							);
						const option_price =
							jQuery( default_selected ).attr(
								'data-optionprice'
							);

						ppom_multiple_select_create_hidden_input(
							field_meta.data_name,
							option_id,
							option_price,
							option_label,
							field_meta.title
						);
					}
				);
			}
		}
	} );

	$( document ).on( 'ppom_hidden_fields_updated', function ( e ) {
		$( '#conditionally_hidden' ).val( ppom_hidden_fields );
		ppom_update_option_prices();
	} );

	$( document ).on( 'ppom_field_hidden', function ( e ) {
		const element_type = ppom_get_field_type_by_id( e.field );
		switch ( element_type ) {
			case 'select':
				$( 'select[name="ppom[fields][' + e.field + ']"]' ).val( '' );
				break;

			case 'multiple_select':
				var selector = $(
					'select[name="ppom[fields][' + e.field + '][]"]'
				);
				var selected_value = selector.val();
				var selected_options = selector.find( 'option:selected' );

				jQuery.each(
					selected_options,
					function ( index, default_selected ) {
						const option_id =
							jQuery( default_selected ).attr( 'data-option_id' );
						const the_id =
							'ppom-multipleselect-' + e.field + '-' + option_id;

						$( '#' + the_id ).remove();
					}
				);

				if ( selected_value ) {
					$( 'select[name="ppom[fields][' + e.field + '][]"]' )
						.val( null )
						.trigger( 'change' );
				}

				break;

			case 'checkbox':
				$( 'input[name="ppom[fields][' + e.field + '][]"]' ).prop(
					'checked',
					false
				);
				break;
			case 'radio':
				$( 'input[name="ppom[fields][' + e.field + ']"]' ).prop(
					'checked',
					false
				);
				break;

			case 'file':
				$( '#filelist-' + e.field )
					.find( '.u_i_c_box' )
					.remove();
				break;

			case 'palettes':
			case 'image':
				$( 'input[name="ppom[fields][' + e.field + '][]"]' ).prop(
					'checked',
					false
				);
				break;

			case 'imageselect':
				var the_id = 'ppom-imageselect' + e.field;
				$( '#' + the_id ).remove();
				break;

			default:
				// Reset text/textarea/date/email etc types
				$( '#' + e.field ).val( '' );
				break;
		}

		// The event fires on every recalculation, not only on a change, so the
		// submitted `conditionally_hidden` list must not collect duplicates.
		if ( $.inArray( e.field, ppom_hidden_fields ) === -1 ) {
			ppom_hidden_fields.push( e.field );
		}

		$.event.trigger( {
			type: 'ppom_hidden_fields_updated',
			field: e.field,
			time: new Date(),
		} );
	} );

	setTimeout( function () {
		ppom_check_conditions();
	}, 500 );
} );

function ppom_set_default_option( field_id ) {
	// get product id
	const product_id = ppom_input_vars.product_id;

	const field = ppom_get_field_meta_by_id( field_id );
	switch ( field.type ) {
		// Check if field is
		case 'radio':
			jQuery.each( field.options, function ( label, options ) {
				const opt_id =
					product_id + '-' + field.data_name + '-' + options.id;

				if ( options.option == field.selected ) {
					jQuery( '#' + opt_id ).prop( 'checked', true );
				}
			} );

			break;

		case 'select':
			jQuery( '#' + field.data_name ).val( field.selected );
			break;

		case 'image':
			jQuery.each( field.images, function ( index, img ) {
				if ( img.title == field.selected ) {
					jQuery( '#' + field.data_name + '-' + img.id ).prop(
						'checked',
						true
					);
				}
			} );
			break;

		case 'checkbox':
			jQuery.each( field.options, function ( label, options ) {
				const opt_id =
					product_id + '-' + field.data_name + '-' + options.id;

				// Imported metas can lack the `checked` key entirely.
				const default_checked = ( field.checked || '' ).split(
					/\r?\n/
				);
				if ( jQuery.inArray( options.option, default_checked ) > -1 ) {
					jQuery( '#' + opt_id ).prop( 'checked', true );
				}
			} );
			break;

		case 'text':
		case 'date':
		case 'number':
			jQuery( '#' + field.data_name ).val( field.default_value );
			break;
	}

	ppom_limit_preselected_options();
}

// Hiding or showing a field clears or restores its value, which can change the
// result of a field evaluated earlier, so repeat until a pass changes nothing.
function ppom_check_conditions() {
	// Circular conditions never settle, so the number of passes is limited.
	const max_passes = Object.keys( ppom_input_vars.conditions ).length + 1;

	for ( let pass = 0; pass < max_passes; pass++ ) {
		if ( ! ppom_evaluate_conditions() ) {
			return;
		}
	}
}

/**
 * Evaluate every configured field condition and toggle the target wrappers.
 *
 * @return {boolean} Whether any field was shown or hidden.
 */
function ppom_evaluate_conditions() {
	let changed = false;

	jQuery.each( ppom_input_vars.conditions, function ( field, condition ) {
		// It will return rules array with True or False
		ppom_field_matched_rules[ field ] =
			ppom_get_field_rule_status( condition );

		// get length of condition
		const obj_length = Object.keys( condition.rules ).length;

		// Now check if all rules are valid
		const matched =
			( condition.bound === 'Any' &&
				ppom_field_matched_rules[ field ] > 0 ) ||
			( condition.bound === 'All' &&
				ppom_field_matched_rules[ field ] == obj_length );
		const toggled = matched
			? ppom_unlock_field_from_condition( field, condition.visibility )
			: ppom_lock_field_from_condition( field, condition.visibility );

		changed = toggled || changed;
	} );

	return changed;
}

function ppom_toggle_condition_visibility( $fields, visible ) {
	if ( visible ) {
		return $fields
			.removeClass( 'ppom-c-hide' )
			.addClass( 'ppom-c-show' )
			.show();
	}

	return $fields
		.hide()
		.removeClass( 'ppom-c-show' )
		.addClass( 'ppom-c-hide' );
}

// Visibility this engine last announced per field. Undefined until the first
// evaluation, which therefore always emits so listeners that set widgets up run
// for fields already visible on page load.
const ppom_field_visibility = {};

// Showing/hiding a field also needs to broadcast the same lifecycle events
// used by uploads, pricing, and validation to keep their state consistent.
// Returns whether an event was sent.
function ppom_apply_field_visibility(
	field,
	visible,
	remove_class,
	add_class
) {
	const $fields = jQuery( '.ppom-input-' + field );

	// Classes are idempotent, so they stay in sync on every recalculation.
	ppom_toggle_condition_visibility( $fields, visible )
		.removeClass( remove_class )
		.addClass( add_class );

	// Two states have to agree before an event can be skipped, because both can
	// be moved by something other than this recalculation:
	// - what this engine last announced, which a real condition flip changes;
	// - `ppom_hidden_fields`, the submitted payload, which the lifecycle events
	//   maintain and which js/ppom-variation-rules.js also emits into.
	// Skipping on either alone drops a genuine transition or leaves the payload
	// disagreeing with what the customer can see.
	const announced_visible = ppom_field_visibility[ field ];
	const tracked_visible = jQuery.inArray( field, ppom_hidden_fields ) === -1;

	if ( announced_visible === visible && tracked_visible === visible ) {
		return false;
	}

	ppom_field_visibility[ field ] = visible;

	$fields.trigger( {
		type: visible ? 'ppom_field_shown' : 'ppom_field_hidden',
		field,
		time: new Date(),
	} );

	return $fields.length > 0;
}

function ppom_unlock_field_from_condition( field, unlock ) {
	return ppom_apply_field_visibility(
		field,
		unlock === 'Show',
		'ppom-locked',
		'ppom-unlocked'
	);
}

function ppom_lock_field_from_condition( field, lock ) {
	const toggled = ppom_apply_field_visibility(
		field,
		lock !== 'Show',
		'ppom-unlocked',
		'ppom-locked'
	);

	jQuery.event.trigger( {
		type: 'ppom_field_locked',
		field,
		lock,
		time: new Date(),
	} );

	return toggled;
}

// Count how many rules match for a target field in the legacy condition format.
function ppom_get_field_rule_status( condition ) {
	let ppom_rules_matched = 0;

	jQuery.each( condition.rules, function ( i, rule ) {
		// A rule contributes at most one match so `All` can compare the match
		// count against the rule count.
		if ( ppom_rule_matches( rule ) ) {
			ppom_rules_matched++;
		}
	} );

	return ppom_rules_matched;
}

// Operators the conditions UI marks as Pro. Some of them ('even-number',
// 'odd-number') need no rule data at all, so the payload cannot gate them and
// the server has to state whether Pro is active.
const ppom_pro_only_operators = [
	'contains',
	'not-contains',
	'regex',
	'between',
	'number-multiplier',
	'even-number',
	'odd-number',
];

function ppom_operator_is_available( operator ) {
	if ( jQuery.inArray( operator, ppom_pro_only_operators ) === -1 ) {
		return true;
	}

	return ppom_input_vars.conditions_pro_enabled === 'yes';
}

// Evaluate one rule against the current value of its source field.
function ppom_rule_matches( rule ) {
	const operator = rule.operators;

	if ( ! ppom_operator_is_available( operator ) ) {
		return false;
	}

	const element_value = ppom_get_element_value( rule.elements );

	if ( operator === 'any' || operator === 'empty' ) {
		return operator === 'empty'
			? ppom_element_value_is_empty( element_value )
			: ! ppom_element_value_is_empty( element_value );
	}

	// Multi-value sources (checkbox, palettes, image) compare against the whole
	// selection for equality and against each selected value for the rest.
	if ( Array.isArray( element_value ) ) {
		if ( operator === 'is' ) {
			return jQuery.inArray( rule.element_values, element_value ) > -1;
		}

		if ( operator === 'not' ) {
			return jQuery.inArray( rule.element_values, element_value ) === -1;
		}

		const matched = jQuery.grep( element_value, function ( item ) {
			return ppom_compare_rule_value( item, rule );
		} );

		if ( operator === 'not-contains' ) {
			return matched.length === element_value.length;
		}

		return matched.length > 0;
	}

	return ppom_compare_rule_value( element_value, rule );
}

function ppom_element_value_is_empty( element_value ) {
	if ( Array.isArray( element_value ) ) {
		return element_value.length === 0;
	}

	return (
		element_value === undefined ||
		element_value === null ||
		element_value === ''
	);
}

// Numeric operators must not treat a blank or non-numeric field as a number,
// otherwise an untouched field reads as "odd" or "not a multiple of".
function ppom_to_number( value ) {
	const number = parseFloat( value );

	return isNaN( number ) ? null : number;
}

// The option dropdown wins; the Pro-only constant input is the fallback.
function ppom_rule_comparison_value( rule ) {
	return rule.element_values || rule.element_constant;
}

// Compare a single source value against one rule.
function ppom_compare_rule_value( element_value, rule ) {
	// PHP also withholds this value from installs without an active Pro
	// license, so the constant-driven operators have nothing to match against.
	const constant = rule.element_constant;

	switch ( rule.operators ) {
		case 'is':
			return element_value === ppom_rule_comparison_value( rule );

		case 'not':
			return element_value !== ppom_rule_comparison_value( rule );

		case 'contains':
			return (
				!! constant && String( element_value ).indexOf( constant ) > -1
			);

		case 'not-contains':
			return (
				!! constant &&
				String( element_value ).indexOf( constant ) === -1
			);

		case 'regex':
			return ppom_regex_matches( element_value, constant );

		case 'greater than':
		case 'less than':
		case 'between':
		case 'number-multiplier':
		case 'even-number':
		case 'odd-number':
			return ppom_compare_numeric_rule_value(
				ppom_to_number( element_value ),
				rule
			);

		default:
			// An operator this build does not know about never matches, the
			// same as the v2 engine.
			return false;
	}
}

// Numeric operators, split out so a blank or non-numeric source value can be
// rejected once instead of per operator.
function ppom_compare_numeric_rule_value( number, rule ) {
	if ( number === null ) {
		return false;
	}

	switch ( rule.operators ) {
		case 'greater than':
			return number > parseFloat( ppom_rule_comparison_value( rule ) );

		case 'less than':
			return number < parseFloat( ppom_rule_comparison_value( rule ) );

		case 'between': {
			const interval = rule[ 'cond-between-interval' ] || {};

			return (
				number >= parseFloat( interval.from ) &&
				number <= parseFloat( interval.to )
			);
		}

		case 'number-multiplier': {
			const multiplier = ppom_to_number( rule.element_constant );

			return (
				multiplier !== null &&
				multiplier !== 0 &&
				number % multiplier === 0
			);
		}

		case 'even-number':
			return number % 2 === 0;

		case 'odd-number':
			return number % 2 !== 0;
	}

	return false;
}

// Accepts both `/pattern/flags` and a bare pattern, and never lets a malformed
// pattern throw out of the condition loop.
function ppom_regex_matches( element_value, pattern ) {
	if ( typeof pattern !== 'string' || pattern === '' ) {
		return false;
	}

	const delimited = pattern.match( /^\/(.*)\/([a-z]*)$/ );

	try {
		const regex = delimited
			? new RegExp( delimited[ 1 ], delimited[ 2 ] )
			: new RegExp( pattern );

		return regex.test( element_value );
	} catch ( error ) {
		return false;
	}
}

// Normalize legacy field values before comparing them against rule operators.
function ppom_get_element_value( field_name ) {
	const element_type = ppom_get_field_type_by_id( field_name );
	let value_found = '';
	const value_found_cb = [];

	switch ( element_type ) {
		case 'select':
			value_found = jQuery(
				'select[name="ppom[fields][' + field_name + ']"]'
			).val();
			break;

		case 'radio':
			value_found = jQuery(
				'input[name="ppom[fields][' + field_name + ']"]:checked'
			).val();
			break;

		case 'palettes':
		case 'checkbox':
			jQuery(
				'input[name="ppom[fields][' + field_name + '][]"]:checked'
			).each( function ( i ) {
				value_found_cb[ i ] = jQuery( this ).val();
			} );
			break;

		case 'image':
			// value_found = jQuery('input[name="ppom[fields]['+field_name+'][]"]:checked').attr('data-label');
			jQuery(
				'input[name="ppom[fields][' + field_name + '][]"]:checked'
			).each( function ( i ) {
				value_found_cb[ i ] = jQuery( this ).attr( 'data-label' );
			} );
			break;

		case 'imageselect':
			value_found = jQuery(
				'input[name="ppom[fields][' + field_name + ']"]:checked'
			).attr( 'data-title' );
			break;

		case 'switcher':
			value_found = jQuery(
				'.ppom-input[data-data_name="' + field_name + '"]:checked'
			).val();
			break;

		default:
			value_found = jQuery(
				'.ppom-input[data-data_name="' + field_name + '"]'
			).val();
			break;
	}

	if (
		element_type === 'checkbox' ||
		element_type === 'palettes' ||
		element_type === 'image'
	) {
		return value_found_cb;
	}

	return value_found;
}
