<?php
/**
 * PayPal Payments cart-order integration tests.
 *
 * Run with phpunit.xml and PPOM_PAYPAL_PLUGIN_PATH pointing to an installed
 * WooCommerce PayPal Payments plugin. This suite is separate from unit tests
 * because PayPal Payments is not a development dependency of PPOM.
 *
 * @package PPOM
 */

use WooCommerce\PayPalCommerce\ApiClient\Entity\Order;
use WooCommerce\PayPalCommerce\ApiClient\Factory\PayerFactory;
use WooCommerce\PayPalCommerce\ApiClient\Factory\ShippingFactory;
use WooCommerce\PayPalCommerce\Button\Helper\Context;
use WooCommerce\PayPalCommerce\Button\Session\CartData;
use WooCommerce\PayPalCommerce\Button\Session\CartDataFactory;
use WooCommerce\PayPalCommerce\OrderEndpoints\Helper\PayNowOrderHandler;
use WooCommerce\PayPalCommerce\OrderEndpoints\Helper\WooCommerceOrderCreator;
use WooCommerce\PayPalCommerce\Session\SessionHandler;
use WooCommerce\PayPalCommerce\Settings\Data\SettingsProvider;
use WooCommerce\PayPalCommerce\WcGateway\FundingSource\FundingSourceRenderer;
use WooCommerce\PayPalCommerce\WcGateway\Gateway\PayPalGateway;
use WooCommerce\PayPalCommerce\WcSubscriptions\Helper\SubscriptionHelper;

$paypal_path = getenv( 'PPOM_PAYPAL_PLUGIN_PATH' );
if ( ! $paypal_path ) {
	throw new RuntimeException( 'Set PPOM_PAYPAL_PLUGIN_PATH to run the PayPal integration suite.' );
}
require_once $paypal_path . '/vendor/autoload.php';

class Test_PayPal_Cart_Orders extends PPOM_Test_Case {
	/**
	 * @dataProvider cart_order_payloads
	 * @return void
	 */
	public function test_cart_order_creation_requires_saved_options( bool $snapshot, ?string $value ) {
		$this->initialize_woocommerce_checkout_context();
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving', array( 'required' => 'on' ) ) ), $product->get_id() );
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'engraving' => 'Hello' ) ) );
		$this->assertIsString( $key );
		$contents = WC()->cart->get_cart();
		unset( $contents[ $key ]['ppom'] );
		if ( null !== $value ) {
			$contents[ $key ]['ppom'] = array( 'fields' => array( 'engraving' => $value ) );
		}
		WC()->cart->set_cart_contents( $contents );
		$factory = new CartDataFactory();
		$cart = WC()->cart;
		if ( $snapshot ) {
			$cart = CartData::from_array( $factory->from_current_cart()->to_array() );
			WC()->cart->empty_cart();
		}
		$_POST['ppom'] = array( 'fields' => array( 'engraving' => 'Request value' ) );
		$accepted = null !== $value && '' !== $value;
		$before = wc_get_orders( array( 'return' => 'ids', 'limit' => -1 ) );
		$creator = new WooCommerceOrderCreator(
			$this->createMock( FundingSourceRenderer::class ),
			$this->createMock( SessionHandler::class ),
			$this->createMock( SubscriptionHelper::class ),
			$factory,
			$this->createMock( ShippingFactory::class ),
			$this->createMock( PayerFactory::class )
		);
		$gateway = $this->createMock( PayPalGateway::class );
		$created_id = 0;
		$gateway->expects( $accepted && ! $snapshot ? $this->once() : $this->never() )
			->method( 'process_payment' )
			->willReturnCallback( static function ( $order_id ) use ( &$created_id ) {
				$created_id = $order_id;
				return array( 'result' => 'success', 'redirect' => 'https://example.org/order-received/' );
			} );
		$failure = null;
		try {
			$paypal_order = $this->createMock( Order::class );
			if ( $snapshot ) {
				$order = $creator->create_from_paypal_order( $paypal_order, $cart );
				$created_id = $order->get_id();
			} else {
				$settings = $this->createMock( SettingsProvider::class );
				$settings->method( 'enable_pay_now' )->willReturn( true );
				$context = $this->createMock( Context::class );
				$context->method( 'is_checkout' )->willReturn( false );
				$handler = new PayNowOrderHandler( $creator, $gateway, $settings, $context );
				$this->assertTrue( $handler->applies( array( 'should_create_wc_order' => true ) ) );
				$handler->pay( $paypal_order );
			}
		} catch ( RuntimeException $exception ) {
			$failure = $exception;
		}

		if ( $accepted ) {
			$this->assertNull( $failure );
			$this->assertGreaterThan( 0, $created_id );
			$item = $this->get_first_order_item( wc_get_order( $created_id ) );
			$this->assertSame( $value, $item->get_meta( '_ppom_fields' )['fields']['engraving'] );
		} else {
			$this->assertInstanceOf( RuntimeException::class, $failure );
			$this->assertStringContainsString( 'Engraving is a required field', $failure->getMessage() );
			$this->assertSame( $before, wc_get_orders( array( 'return' => 'ids', 'limit' => -1 ) ) );
		}
	}

	/**
	 * @return array<string, array{bool, string|null}>
	 */
	public static function cart_order_payloads(): array {
		$cases = array();
		foreach ( array( false, true ) as $snapshot ) {
			foreach ( array( 'absent' => null, 'empty' => '', 'filled' => 'Hello', 'zero' => '0' ) as $name => $value ) {
				$cases[ ( $snapshot ? 'AppSwitch ' : 'Pay Now ' ) . $name ] = array( $snapshot, $value );
			}
		}
		return $cases;
	}
}
