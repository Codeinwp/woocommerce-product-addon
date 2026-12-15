<?php
/**
 * Default-mode input templates re-check only the exact submitted option.
 *
 * @package ppom-pro
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\Support\Helpers;

/**
 * Covers templates/frontend/inputs/*.php and the quantities layouts.
 */
class Test_Template_Retained_Options extends PPOM_Test_Case {

	/**
	 * Renders one default-mode input template.
	 *
	 * @param string               $type          Template name under frontend/inputs/.
	 * @param array<string, mixed> $field_meta    Field definition.
	 * @param mixed                $default_value Retained or default value.
	 *
	 * @return string
	 */
	private function render_template( string $type, array $field_meta, $default_value ): string {
		ob_start();
		Helpers::load_input_templates(
			"frontend/inputs/{$type}.php",
			array(
				'field_meta'    => $field_meta + array( 'id' => $field_meta['data_name'] ),
				'default_value' => $default_value,
				'product'       => $this->create_simple_product( array( 'regular_price' => '10' ) ),
			)
		);

		return (string) ob_get_clean();
	}

	/**
	 * Values of the inputs rendered with a checked attribute.
	 *
	 * @param string $html Rendered markup.
	 *
	 * @return list<string>
	 */
	private function checked_values( string $html ): array {
		preg_match_all( '/<input\b[^>]*>/', $html, $inputs );

		$checked = array();
		foreach ( $inputs[0] as $input ) {
			if ( preg_match( '/\bchecked\b/', $input ) && preg_match( '/\bvalue="([^"]*)"/', $input, $value ) ) {
				$checked[] = $value[1];
			}
		}
		sort( $checked );

		return $checked;
	}

	/**
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public function multi_choice_fields(): array {
		$options = array(
			array( 'option' => '01', 'price' => '', 'id' => 'zero_one' ),
			array( 'option' => '1', 'price' => '', 'id' => 'one' ),
			array( 'option' => '0', 'price' => '', 'id' => 'zero' ),
		);

		return array(
			'checkbox' => array(
				'checkbox',
				array(
					'type'      => 'checkbox',
					'title'     => 'Pick',
					'data_name' => 'pick',
					'options'   => $options,
				),
			),
			'palettes' => array(
				'palettes',
				array(
					'type'             => 'palettes',
					'title'            => 'Pick',
					'data_name'        => 'pick',
					'multiple_allowed' => 'on',
					'options'          => $options,
				),
			),
		);
	}

	/**
	 * @dataProvider multi_choice_fields
	 *
	 * @param string               $type       Template name.
	 * @param array<string, mixed> $field_meta Field definition.
	 *
	 * @return void
	 */
	public function test_multi_choice_template_rechecks_only_the_exact_labels( string $type, array $field_meta ): void {
		$html = $this->render_template( $type, $field_meta, array( '1', '0' ) );

		$this->assertSame( array( '0', '1' ), $this->checked_values( $html ) );
	}

	/**
	 * @return void
	 */
	public function test_radio_template_rechecks_a_zero_label(): void {
		$field = array(
			'type'      => 'radio',
			'title'     => 'Pick',
			'data_name' => 'pick',
			'options'   => array(
				array( 'option' => '1', 'price' => '', 'id' => 'one' ),
				array( 'option' => '0', 'price' => '', 'id' => 'zero' ),
			),
		);

		$this->assertSame( array( '0' ), $this->checked_values( $this->render_template( 'radio', $field, '0' ) ) );
	}

	/**
	 * @return void
	 */
	public function test_image_template_checks_only_the_exact_default_title(): void {
		$field = array(
			'type'      => 'image',
			'title'     => 'Pick',
			'data_name' => 'pick',
			'images'    => array(
				array( 'title' => '01', 'price' => '', 'id' => '11', 'link' => '' ),
				array( 'title' => '1', 'price' => '', 'id' => '12', 'link' => '' ),
			),
		);

		$html = $this->render_template( 'image', $field, '1' );

		$this->assertSame( 1, preg_match_all( '/checked=checked/', $html ) );
		$this->assertMatchesRegularExpression( '/data-label="1"[^>]*checked=checked|checked=checked[^>]*data-label="1"/', $html );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public function quantities_layouts(): array {
		return array(
			'grid'       => array( '' ),
			'horizontal' => array( 'horizontal' ),
			'vertical'   => array( 'simple_view' ),
		);
	}

	/**
	 * @dataProvider quantities_layouts
	 *
	 * @param string $view_control Layout setting.
	 *
	 * @return void
	 */
	public function test_quantities_template_retains_only_the_exact_label( string $view_control ): void {
		$field = $this->build_quantities_field(
			'qty',
			'Quantities',
			array(
				array( 'option' => '01', 'price' => '', 'id' => 'zero_one' ),
				array( 'option' => '1', 'price' => '', 'id' => 'one' ),
			),
			array( 'view_control' => $view_control )
		);

		$html = $this->render_template( 'quantities', $field, array( '1' => '3' ) );

		preg_match_all( '/<input\b[^>]*class="ppom-quantity"[^>]*>/', $html, $inputs );
		$values = array();
		foreach ( $inputs[0] as $input ) {
			preg_match( '/data-label="([^"]*)"/', $input, $label );
			preg_match( '/\bvalue="([^"]*)"/', $input, $value );
			$values[ $label[1] ] = $value[1];
		}

		$this->assertSame( '3', $values['1'] );
		$this->assertNotSame( '3', $values['01'] );
	}
}
