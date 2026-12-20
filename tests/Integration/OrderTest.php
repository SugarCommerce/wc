<?php
/**
 * Rules judged against a placed order: the order's own conditions, and
 * the cart, address, checkout and customer ones on its snapshot.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SugarCommerce\Conditions\Conditions as Engine;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\WC\Cart\Reader;
use SugarCommerce\WC\Conditions\Conditions;
use WC_Order;

/**
 * Tests for the order conditions.
 */
final class OrderTest extends TestCase {

	/**
	 * The set the tests judge with.
	 *
	 * @since 1.0.0
	 */
	private const string SET = 'sugarcommerce_wc_order_tests';

	/**
	 * Register the set once.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( null === Registry::get_set( self::SET ) ) {
			Engine::register(
				self::SET,
				[
					'post_type'     => false,
					'unknown_fails' => true,
					'conditions'    => Conditions::get_all(),
				]
			);
		}
	}

	/**
	 * What only an order has: its status, whether it is paid, where it came
	 * from, its currency, the shopper's note, refunds and its age.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_the_order_s_own_conditions( bool $hpos ): void {
		$this->store_orders( $hpos );

		$order = $this->order(
			[
				'status'        => 'processing',
				'created_via'   => 'store-api',
				'currency'      => 'EUR',
				'customer_note' => 'Please gift wrap',
			],
			[ $this->simple( [ 'regular_price' => '40' ] ) ],
			'-3 days'
		);

		wc_create_refund(
			[
				'order_id' => $order->get_id(),
				'amount'   => 15,
			]
		);

		$order = wc_get_order( $order->get_id() );

		$this->assertTrue( $this->judged( $order, 'wc_order_status', 'any', [ 'processing' ] ) );
		$this->assertTrue( $this->judged( $order, 'wc_order_is_paid', 'yes', null ) );
		$this->assertTrue( $this->judged( $order, 'wc_order_created_via', 'any', [ 'store-api' ] ) );
		$this->assertTrue( $this->judged( $order, 'wc_order_currency', 'none', [ 'GBP', 'USD' ] ) );
		$this->assertTrue( $this->judged( $order, 'wc_order_has_note', 'yes', null ) );
		$this->assertTrue( $this->judged( $order, 'wc_order_refunded', '==', 15 ) );
		$this->assertTrue( $this->judged( $order, 'wc_order_age', '==', [ 'number' => 3, 'unit' => 'day' ] ) );
		$this->assertNull( Engine::verdict( self::SET, $this->one( 'wc_order_status', 'any', [ 'processing' ] ), [] ), 'Without an order it waits.' );
	}

	/**
	 * The cart, address, checkout and customer conditions judge the order
	 * as they judged its cart; the order is not one of its own earlier
	 * orders.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_cart_conditions_judge_the_order( bool $hpos ): void {
		$this->store_orders( $hpos );

		$product = $this->simple( [ 'regular_price' => '25' ] );
		$order   = $this->order(
			[
				'payment_method'   => 'cod',
				'shipping_country' => 'GB',
				'billing_country'  => 'GB',
			],
			[ $product ]
		);

		$this->assertTrue( $this->judged( $order, 'wc_cart_products', 'any', [ (string) $product->get_id() ] ) );
		$this->assertTrue( $this->judged( $order, 'wc_cart_subtotal', '==', 25 ) );
		$this->assertTrue( $this->judged( $order, 'wc_shipping_country', 'any', [ 'GB' ] ) );
		$this->assertTrue( $this->judged( $order, 'wc_checkout_payment_method', 'any', [ 'cod' ] ) );
		$this->assertTrue( $this->judged( $order, 'wc_customer_order_count', '==', 0 ), 'Its own order is not an earlier one.' );
	}

	/**
	 * Whether one rule matches an order.
	 *
	 * @param WC_Order $order     The order.
	 * @param string   $condition The condition.
	 * @param string   $operator  The operator.
	 * @param mixed    $value     The rule's value.
	 *
	 * @return bool
	 */
	private function judged( WC_Order $order, string $condition, string $operator, mixed $value ): bool {
		return Engine::matches( self::SET, $this->one( $condition, $operator, $value ), Reader::order_args( $order ) );
	}

	/**
	 * One group of one rule.
	 *
	 * @param string $condition The condition.
	 * @param string $operator  The operator.
	 * @param mixed  $value     The rule's value.
	 *
	 * @return array
	 */
	private function one( string $condition, string $operator, mixed $value ): array {
		return [
			[
				'rules' => [
					[
						'condition' => $condition,
						'operator'  => $operator,
						'value'     => $value,
					],
				],
			],
		];
	}
}
