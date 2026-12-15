<?php
/**
 * Unit tests for PPOM\FieldMarkup\InputRendererRegistry routing.
 *
 * @package ppom-pro
 */

use PPOM\FieldMarkup\FormAttributeContext;
use PPOM\FieldMarkup\InputRendererRegistry;
use PPOM\FieldMarkup\Renderers\CustomRenderer;
use PPOM\FieldMarkup\Renderers\RegularInputRenderer;
use PPOM\FieldMarkup\Renderers\SelectRenderer;
use PPOM\FieldMarkup\Renderers\TextareaRenderer;

/**
 * @covers \PPOM\FieldMarkup\InputRendererRegistry
 */
class Test_Input_Renderer_Registry extends WP_UnitTestCase {

	/**
	 * @var InputRendererRegistry
	 */
	private $registry;

	/**
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->registry = new InputRendererRegistry( new FormAttributeContext() );
	}

	/**
	 * @return void
	 */
	public function test_render_unknown_type_falls_back_to_custom_renderer() {
		$output = $this->registry->render(
			'nonexistent_type_xyz',
			array(
				'id'   => 'f1',
				'type' => 'nonexistent_type_xyz',
			),
			null
		);

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'form-group', $output );
	}

	/**
	 * @return void
	 */
	public function test_render_custom_type_uses_custom_renderer() {
		$this->assertInstanceOf( CustomRenderer::class, $this->registry->getCustomRenderer() );

		$output = $this->registry->render(
			'custom',
			array(
				'id'   => 'c1',
				'type' => 'custom',
			),
			null
		);

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'form-group', $output );
	}

	/**
	 * @return void
	 */
	public function test_render_hidden_outputs_hidden_input() {
		$output = $this->registry->render(
			'hidden',
			array(
				'id'          => 'h1',
				'type'        => 'hidden',
				'name'        => 'ppom[fields][h1]',
				'field_value' => 'x',
			),
			''
		);

		$this->assertStringContainsString( 'type="hidden"', $output );
		$this->assertStringContainsString( 'name="ppom[fields][h1]"', $output );
		$this->assertStringContainsString( 'value="x"', $output );
	}

	/**
	 * @return void
	 */
	public function test_get_regular_renderer_instance() {
		$this->assertInstanceOf( RegularInputRenderer::class, $this->registry->getRegularRenderer() );
	}

	/**
	 * @return void
	 */
	public function test_get_select_renderer_instance() {
		$this->assertInstanceOf( SelectRenderer::class, $this->registry->getSelectRenderer() );
	}

	/**
	 * @return void
	 */
	public function test_get_textarea_renderer_instance() {
		$this->assertInstanceOf( TextareaRenderer::class, $this->registry->getTextareaRenderer() );
	}

	/**
	 * @return void
	 */
	public function test_render_text_delegates_to_regular_renderer() {
		$output = $this->registry->render(
			'text',
			array(
				'type'      => 'text',
				'id'        => 'note',
				'data_name' => 'note',
				'title'     => 'Note',
			),
			'hello'
		);

		$this->assertIsString( $output );
		$this->assertStringContainsString( 'hello', $output );
	}

	/** @return array<string, array{string, array<string, mixed>}> */
	public function retained_choice_fields(): array {
		return array(
			'checkbox' => array( 'checkbox', array() ),
			'palettes' => array(
				'palettes',
				array(
					'multiple_allowed'        => 'on',
					'color_width'             => '',
					'color_height'            => '',
					'display_circle'          => '',
					'selected_palette_bcolor' => '',
				),
			),
		);
	}

	/**
	 * @dataProvider retained_choice_fields
	 *
	 * @param string               $type  Field type.
	 * @param array<string, mixed> $extra Extra field arguments.
	 * @return void
	 */
	public function test_render_rechecks_only_the_exact_submitted_labels( string $type, array $extra ): void {
		$options = array();
		foreach ( array( '01', '1', '0' ) as $label ) {
			$options[ $label ] = array(
				'label'       => $label,
				'price'       => '',
				'raw'         => $label,
				'without_tax' => '',
				'option_id'   => 'opt_' . $label,
			);
		}

		$html = $this->registry->render(
			$type,
			array(
				'id'      => 'size',
				'type'    => $type,
				'name'    => 'ppom[fields][size]',
				'title'   => 'Size',
				'classes' => 'ppom-input',
				'onetime' => '',
				'taxable' => '',
				'options' => $options,
			) + $extra,
			array( '1', '0' )
		);

		$checked = array();
		foreach ( array( '01', '1', '0' ) as $label ) {
			$this->assertSame( 1, preg_match( '/<input[^>]*value="' . $label . '"[^>]*>/', $html, $input ), $label );
			$checked[ $label ] = false !== strpos( $input[0], 'checked' );
		}

		$this->assertSame(
			array(
				'01' => false,
				'1'  => true,
				'0'  => true,
			),
			$checked
		);
	}
}
