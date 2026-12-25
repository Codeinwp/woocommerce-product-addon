<?php
/**
 * Selection limit markup of the Images field in the legacy input renderer.
 *
 * @package ppom-pro
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\FieldMarkup\FieldMarkupRenderer;
use PPOM\WooCommerce\Product\ProductHandler;

/**
 * @covers \PPOM\FieldMarkup\Renderers\ImageRenderer
 */
class Test_Image_Selection_Limit extends PPOM_Test_Case {

	/**
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->reset_field_markup_renderer();
		NMForm();
	}

	/**
	 * @return void
	 */
	public function tearDown(): void {
		$this->reset_field_markup_renderer();

		parent::tearDown();
	}

	/**
	 * Clears the FieldMarkupRenderer singleton so no suite inherits this one.
	 *
	 * @return void
	 */
	private function reset_field_markup_renderer(): void {
		$instance = new ReflectionProperty( FieldMarkupRenderer::class, 'instance' );
		$instance->setAccessible( true );
		$instance->setValue( null, null );
	}

	/**
	 * Renders a multiple-selection Images field through the legacy renderer.
	 *
	 * @param array{legacy_view?: string, max_checked?: string} $settings Field settings under test.
	 *
	 * @return string
	 */
	private function render_images( array $settings ): string {
		$product = $this->create_simple_product();
		$field   = array_merge(
			array(
				'type'             => 'image',
				'title'            => 'Sticker',
				'data_name'        => 'sticker',
				'status'           => 'on',
				'multiple_allowed' => 'on',
				'images'           => array(
					array(
						'title'    => 'A',
						'price'    => '',
						'link'     => 'https://example.com/a.png',
						'id'       => '9001',
						'image_id' => '9001',
					),
				),
			),
			$settings
		);

		$this->insert_ppom_meta( array( $field ), $product->get_id() );

		ob_start();
		ProductHandler::show_fields_on_product( $product->get_id() );

		return (string) ob_get_clean();
	}

	/**
	 * Both views tell the page script the configured maximum, or that there is none.
	 *
	 * @return void
	 */
	public function test_both_views_render_the_configured_maximum(): void {
		foreach ( array( 'on', '' ) as $legacy_view ) {
			$settings = array( 'legacy_view' => $legacy_view );

			$this->assertStringContainsString( 'data-max-selection=""', $this->render_images( $settings ) );

			$settings['max_checked'] = '2';
			$this->assertStringContainsString( 'data-max-selection="2"', $this->render_images( $settings ) );
		}
	}
}
