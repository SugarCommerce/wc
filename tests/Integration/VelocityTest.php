<?php
/**
 * WooCommerce's answers to the velocity conditions: orders from one IP
 * address or email in a recent window, either way a shop keeps orders.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SugarCommerce\Conditions\Helpers\Velocity as Counts;
use SugarCommerce\WC\Orders\Velocity;

/**
 * Tests for the velocity answers.
 */
final class VelocityTest extends TestCase {

	/**
	 * Answer the velocity filters.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		Velocity::register();
	}

	/**
	 * Orders by IP and by email, in the window asked about; the checkout
	 * draft never counts.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_orders_in_the_window( bool $hpos ): void {
		$this->store_orders( $hpos );

		$this->order( [ 'customer_ip_address' => '203.0.113.5' ], [], '-10 minutes' );
		$this->order( [ 'customer_ip_address' => '203.0.113.5' ], [], '-30 minutes' );
		$this->order( [ 'customer_ip_address' => '203.0.113.5' ], [], '-3 hours' );
		$this->order(
			[
				'customer_ip_address' => '203.0.113.5',
				'status'              => 'checkout-draft',
			]
		);

		$this->assertSame( 2, $this->counted( 'orders_by_ip', '203.0.113.5', 'hour' ) );
		$this->assertSame( 3, $this->counted( 'orders_by_ip', '203.0.113.5', 'day' ) );
		$this->assertSame( 3, $this->counted( 'orders_by_email', 'Guest@Example.com', 'day' ) );
		$this->assertSame( 0, $this->counted( 'orders_by_ip', '198.51.100.1', 'day' ) );
	}

	/**
	 * Many emails from one IP, many IPs for one email, failed payments.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_distinct_and_failed( bool $hpos ): void {
		$this->store_orders( $hpos );

		foreach ( [ 'a@example.com', 'b@example.com', 'b@example.com' ] as $email ) {
			$this->order(
				[
					'customer_ip_address' => '203.0.113.9',
					'billing_email'       => $email,
					'status'              => 'failed',
				]
			);
		}

		$this->order( [ 'customer_ip_address' => '198.51.100.7', 'billing_email' => 'b@example.com' ] );
		$this->order( [ 'status' => 'cancelled', 'billing_email' => 'b@example.com' ] );

		$this->assertSame( 2, $this->counted( 'distinct_emails_by_ip', '203.0.113.9', 'day' ) );
		$this->assertSame( 2, $this->counted( 'distinct_ips_by_email', 'b@example.com', 'day' ) );
		$this->assertSame( 3, $this->counted( 'failed_orders_by_ip', '203.0.113.9', 'day' ) );
		$this->assertSame( 2, $this->counted( 'failed_orders_by_email', 'b@example.com', 'day' ), 'A cancelled order is not a failed payment.' );
	}

	/**
	 * Renewal orders WooCommerce Subscriptions makes on a schedule carry the
	 * subscriber's email and IP address, but the shopper placed none of
	 * them: they are not attempts, and a failed renewal is not a card
	 * being tested.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_renewals_made_on_a_schedule_are_not_attempts( bool $hpos ): void {
		$this->store_orders( $hpos );

		$card = $this->simple();

		foreach ( [ 'processing', 'failed', 'failed' ] as $status ) {
			$this->order(
				[
					'customer_ip_address' => '203.0.113.30',
					'created_via'         => 'subscription',
					'status'              => $status,
				],
				[ $card ]
			);
		}

		$this->order( [ 'customer_ip_address' => '203.0.113.30' ], [ $card ] );

		$this->assertSame( 1, $this->counted( 'orders_by_ip', '203.0.113.30', 'hour' ) );
		$this->assertSame( 1, $this->counted( 'orders_by_email', 'guest@example.com', 'hour' ) );
		$this->assertSame( 0, $this->counted( 'failed_orders_by_ip', '203.0.113.30', 'hour' ) );
		$this->assertSame( 1, $this->counted( 'same_product_orders_by_ip', '203.0.113.30', 'hour', [ $card->get_id() ] ) );
	}

	/**
	 * The same product bought again and again: the most orders of any one
	 * of the cart's products, a variation found by its own id.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_the_same_product_again_and_again( bool $hpos ): void {
		$this->store_orders( $hpos );

		$card      = $this->simple();
		$other     = $this->simple();
		$variation = $this->variation();

		foreach ( range( 1, 3 ) as $i ) {
			$this->order( [ 'customer_ip_address' => '203.0.113.20' ], [ $card ] );
		}

		$this->order( [ 'customer_ip_address' => '203.0.113.20' ], [ $other, $variation ] );

		$this->assertSame( 3, $this->counted( 'same_product_orders_by_ip', '203.0.113.20', 'day', [ $card->get_id(), $other->get_id() ] ) );
		$this->assertSame( 1, $this->counted( 'same_product_orders_by_ip', '203.0.113.20', 'day', [ $variation->get_id() ] ) );
		$this->assertSame( 1, $this->counted( 'same_product_orders_by_email', 'guest@example.com', 'day', [ $variation->get_parent_id() ] ), 'A variation\'s order names its product too.' );
		$this->assertSame( 3, $this->counted( 'same_product_orders_by_email', 'guest@example.com', 'day', [ $card->get_id(), $variation->get_parent_id() ] ) );
	}

	/**
	 * A count asked as the velocity conditions ask it.
	 *
	 * @param string $kind     The kind.
	 * @param string $value    The IP address or the email.
	 * @param string $window   The window, as a rule's unit.
	 * @param int[]  $products The cart's products, for the same-product kinds.
	 *
	 * @return int|null
	 */
	private function counted( string $kind, string $value, string $window, array $products = [] ): ?int {
		$key = str_ends_with( $kind, '_by_ip' ) ? 'ip' : 'email';

		return Counts::count(
			$kind,
			[
				$key               => $value,
				'_unit'            => $window,
				'cart_product_ids' => $products,
			]
		);
	}
}
