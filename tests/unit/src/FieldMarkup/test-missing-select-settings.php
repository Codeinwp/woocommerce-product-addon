<?php
/**
 * Fields saved without a dropdown setting render the option their settings show.
 *
 * @package ppom-pro
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\FieldMarkup\FormAttributeContext;
use PPOM\FieldMarkup\InputRendererRegistry;
use PPOM\Support\Helpers;

/**
 * Covers the divider renderers.
 */
class Test_Missing_Select_Settings extends PPOM_Test_Case {

	/**
	 * Stored divider settings and the rule they render.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string}>
	 */
	public function divider_provider(): array {
		return array(
			'missing settings' => array( array(), '<hr class="ppom-divider-solid">' ),
			'empty settings'   => array(
				array(
					'divider_styles' => '',
					'style1_border'  => '',
				),
				'<hr class="ppom-divider-solid">',
			),
			'stored border'    => array(
				array(
					'divider_styles' => 'style1',
					'style1_border'  => 'dashed',
				),
				'<hr class="ppom-divider-dashed">',
			),
			'stored style'     => array( array( 'divider_styles' => 'style5' ), '<div class="ppom-divider-fancy-line">' ),
		);
	}

	/**
	 * The divider template renders the stored style, or a solid style 1.
	 *
	 * @dataProvider divider_provider
	 *
	 * @param array<string, string> $settings Stored divider settings.
	 * @param string                $expected Expected markup.
	 *
	 * @return void
	 */
	public function test_divider_template_renders_stored_or_shown_style( array $settings, string $expected ): void {
		ob_start();
		Helpers::load_input_templates(
			'frontend/inputs/divider.php',
			array(
				'field_meta' => $this->divider_field( $settings ),
			)
		);
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( $expected, $html );
	}

	/**
	 * The divider renderer renders the stored style, or a solid style 1.
	 *
	 * @dataProvider divider_provider
	 *
	 * @param array<string, string> $settings Stored divider settings.
	 * @param string                $expected Expected markup.
	 *
	 * @return void
	 */
	public function test_divider_renderer_renders_stored_or_shown_style( array $settings, string $expected ): void {
		$registry = new InputRendererRegistry( new FormAttributeContext() );

		$html = (string) $registry->getDividerRenderer()->render( $this->divider_field( $settings ), '' );

		$this->assertStringContainsString( $expected, $html );
	}

	/**
	 * Build an unlabelled divider, so style 1 renders its border.
	 *
	 * @param array<string, string> $settings Stored divider settings.
	 *
	 * @return array<string, string>
	 */
	private function divider_field( array $settings ): array {
		return array(
			'type'      => 'divider',
			'id'        => 'line',
			'data_name' => 'line',
			'title'     => '',
		) + $settings;
	}
}
