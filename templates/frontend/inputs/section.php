<?php
/**
 * Section|HTML Input Template
 *
 * This template can be overridden by copying it to yourtheme/ppom/frontend/inputs/section.php
 *
 * @version 1.0
 **/

/* 
**========== Block direct access =========== 
*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$fm = new PPOM_InputManager( $field_meta, 'section' );

$content = $fm->get_meta_value( 'html' );
$content = ppom_wpml_translate( $content, 'PPOM' );

// The Section/HTML field renders the admin-supplied markup verbatim. The
// field type intentionally has no `title` setting.
$field_html = $content;

// Another field with this data name submits the shopper's value, which this one must not replace.
$ppom          = new PPOM_Meta( ppom_get_product_id( $product ?? null ) );
$submits_value = ! \PPOM\Support\Helpers::has_input_named( (array) $ppom->fields, $fm->data_name() );

$html_content = apply_filters( 'the_content', $field_html );
$html_content = apply_filters( 'ppom_section_content', $html_content );
?>

<div class="<?php echo esc_attr( $fm->field_inner_wrapper_classes() ); ?>">

	<?php echo stripslashes( $html_content ); ?>

	<div style="clear: both"></div>

	<?php if ( $submits_value ) : ?>
	<input
			type="hidden"
			name="<?php echo esc_attr( $fm->form_name() ); ?>"
			id="<?php echo esc_attr( $fm->data_name() ); ?>"
			value="<?php echo esc_attr( $field_html ); ?>"
	>
	<?php endif; ?>
</div>
