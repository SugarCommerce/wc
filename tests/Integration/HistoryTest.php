<?php
/**
 * What a shopper has ordered before, read from WooCommerce's orders kept
 * either way a shop keeps them.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SugarCommerce\Conditions\Conditions as Engine;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\WC\Conditions\Conditions;
use SugarCommerce\WC\Orders\History;

/**
 * Tests for the shopper's history and the customer conditions.
 */
final class HistoryTest extends TestCase {

	/**
	 * The set the tests judge with.
	 *
	 * @since 1.0.0
	 */
	private const string SET = 'sugarcommerce_wc_history_tests';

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
					'conditions'    => Conditions::get_by_category( 'customer' ),
				]
			);
		}
	}

	/**
	 * Every order is counted whatever became of it, but the block checkout's
	 * draft; the paid ones are added up; refunds and failures apart.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_a_guest_s_orders_are_counted_and_added_up( bool $hpos ): void {
		$this->store_orders( $hpos );

		$this->order( [ 'status' => 'completed', 'total' => '30' ], [], '-10 days' );
		$this->order( [ 'status' => 'processing', 'total' => '20' ], [], '-2 days' );
		$this->order( [ 'status' => 'refunded', 'total' => '10' ] );
		$this->order( [ 'status' => 'failed', 'total' => '5' ] );
		$this->order( [ 'status' => 'pending', 'total' => '7' ] );
		$this->order( [ 'status' => 'checkout-draft', 'total' => '9' ] );
		$this->order( [ 'billing_email' => 'someone-else@example.com', 'total' => '99' ] );

		$summary = History::summary( [ 'email' => 'Guest@Example.com' ] );

		$this->assertSame( 5, $summary['orders'] );
		$this->assertSame( 2, $summary['paid'] );
		$this->assertEqualsWithDelta( 50.0, $summary['spent'], 0.001 );
		$this->assertSame( 1, $summary['refunded'] );
		$this->assertSame( 1, $summary['failed'] );
		$this->assertEqualsWithDelta( strtotime( '-2 days' ), $summary['last_paid'], 5 );
	}

	/**
	 * An account's orders are found by the account, whatever email each
	 * used; a guest order with the account's email is not the account's.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_an_account_s_orders_are_found_by_the_account( bool $hpos ): void {
		$this->store_orders( $hpos );

		$user = self::factory()->user->create( [ 'user_email' => 'member@example.com' ] );

		$this->order(
			[
				'customer_id'   => $user,
				'billing_email' => 'work@example.com',
			]
		);
		$this->order( [ 'billing_email' => 'member@example.com' ] );

		$this->assertSame(
			1,
			History::summary(
				[
					'user_id' => $user,
					'email'   => 'member@example.com',
				]
			)['orders']
		);
	}

	/**
	 * The order being judged is not one of its own earlier orders.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_the_order_being_judged_is_left_out( bool $hpos ): void {
		$this->store_orders( $hpos );

		$this->order();
		$order = $this->order();

		$this->assertSame( 2, History::summary( [ 'email' => 'guest@example.com' ] )['orders'] );
		$this->assertSame(
			1,
			History::summary(
				[
					'email' => 'guest@example.com',
					'order' => $order,
				]
			)['orders']
		);
	}

	/**
	 * Counted since a time, the orders before it are left out.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_a_window_leaves_out_older_orders( bool $hpos ): void {
		$this->store_orders( $hpos );

		$this->order( [ 'total' => '40' ], [], '-40 days' );
		$this->order( [ 'total' => '15' ], [], '-3 days' );

		$recent = History::summary( [ 'email' => 'guest@example.com' ], strtotime( '-30 days' ) );

		$this->assertSame( 1, $recent['orders'] );
		$this->assertEqualsWithDelta( 15.0, $recent['spent'], 0.001 );
	}

	/**
	 * Products and categories bought: on paid orders only, a variation as
	 * well as its product.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_what_was_bought_on_paid_orders( bool $hpos ): void {
		$this->store_orders( $hpos );

		$category  = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$paid      = $this->simple( [ 'category_ids' => [ $category ] ] );
		$unpaid    = $this->simple();
		$variation = $this->variation();

		$this->order( [ 'status' => 'completed' ], [ $paid, $variation ] );
		$this->order( [ 'status' => 'pending' ], [ $unpaid ] );

		$bought = History::product_ids( [ 'email' => 'guest@example.com' ] );

		sort( $bought );
		$expected = [ $paid->get_id(), $variation->get_id(), $variation->get_parent_id() ];
		sort( $expected );

		$this->assertSame( $expected, $bought );
		$this->assertContains( $category, History::category_ids( [ 'email' => 'guest@example.com' ] ) );
	}

	/**
	 * Without an account or an email there is no shopper to ask about.
	 *
	 * @return void
	 */
	public function test_an_unknown_shopper_has_no_history(): void {
		$this->assertNull( History::summary( [] ) );
		$this->assertNull( History::summary( [ 'user_id' => 0, 'email' => '' ] ) );
		$this->assertNull( History::product_ids( [] ) );
	}

	/**
	 * Everything about a shopper is one query, asked once a request.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_the_history_is_one_query( bool $hpos ): void {
		global $wpdb;

		$this->store_orders( $hpos );
		$this->order();

		$before = $wpdb->num_queries;
		History::summary( [ 'email' => 'guest@example.com' ] );
		History::summary( [ 'email' => 'guest@example.com' ] );

		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	/**
	 * Why the count is the library's own: WooCommerce's counts the draft
	 * the block checkout keeps of the order being placed, so a first order
	 * would read as a second.
	 *
	 * @return void
	 */
	public function test_woocommerce_s_own_count_includes_the_checkout_draft(): void {
		$this->store_orders( false );

		$user = self::factory()->user->create();

		$this->order(
			[
				'customer_id' => $user,
				'status'      => 'checkout-draft',
			]
		);

		$this->assertSame( 1, (int) wc_get_customer_order_count( $user ) );
		$this->assertSame( 0, History::summary( [ 'user_id' => $user ] )['orders'] );
	}

	/**
	 * The average order to the shop's own decimals: three for a shop in
	 * dinars, none for a shop in yen -- as the shop shows money.
	 *
	 * @return void
	 */
	public function test_the_average_order_is_to_the_shops_decimals(): void {
		update_option( 'woocommerce_price_num_decimals', 3 );

		$this->order( [ 'total' => '10.001' ] );
		$this->order( [ 'total' => '10.002' ] );
		$this->order( [ 'total' => '10.002' ] );

		$guest = [
			'email'   => 'guest@example.com',
			'user_id' => 0,
		];

		$this->assertTrue( $this->judged( $guest, 'wc_customer_average_order', '==', 10.002 ), '30.005 / 3 is 10.002 to three places.' );

		update_option( 'woocommerce_price_num_decimals', 0 );

		$this->assertTrue( $this->judged( $guest, 'wc_customer_average_order', '==', 10 ) );
	}

	/**
	 * The customer conditions, judged as a plugin judges them.
	 *
	 * @param bool $hpos Whether orders are kept in the order tables.
	 *
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_the_customer_conditions( bool $hpos ): void {
		$this->store_orders( $hpos );

		$product = $this->simple();

		$this->order( [ 'total' => '30' ], [ $product ], '-100 days' );
		$this->order( [ 'total' => '10' ], [], '-5 days' );
		$this->order( [ 'status' => 'refunded' ] );
		$this->order( [ 'status' => 'failed' ] );

		$returning = [
			'email'   => 'guest@example.com',
			'user_id' => 0,
		];
		$new       = [
			'email'   => 'new@example.com',
			'user_id' => 0,
		];

		$this->assertTrue( $this->judged( $new, 'wc_customer_order_count', '==', 0 ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_order_count', '==', 4 ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_paid_orders', '==', 2 ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_total_spent', '==', 40 ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_average_order', '==', 20 ) );
		$this->assertFalse( $this->judged( $new, 'wc_customer_average_order', '<', 1 ), 'No paid orders, no average.' );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_last_order', '<=', [ 'number' => 5, 'unit' => 'day' ] ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_recent_orders', '==', [ 'number' => 3, 'unit' => 'month' ] ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_recent_spend', '==', [ 'number' => 10, 'unit' => 'month' ] ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_bought', 'any', [ (string) $product->get_id() ] ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_refunded_orders', '==', 1 ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_failed_orders', '==', 1 ) );
		$this->assertTrue( $this->judged( $returning, 'wc_customer_refund_rate', '>', 33 ) );
		$this->assertNull( Engine::verdict( self::SET, $this->one( 'wc_customer_order_count', '==', 0 ), [ 'user_id' => 0 ] ), 'A guest waits for their email.' );
	}

	/**
	 * Whether one rule matches.
	 *
	 * @param array  $args      The arguments.
	 * @param string $condition The condition.
	 * @param string $operator  The operator.
	 * @param mixed  $value     The rule's value.
	 *
	 * @return bool
	 */
	private function judged( array $args, string $condition, string $operator, mixed $value ): bool {
		return Engine::matches( self::SET, $this->one( $condition, $operator, $value ), $args );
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
