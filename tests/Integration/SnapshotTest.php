<?php
/**
 * What a snapshot works out from its lines.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use SugarCommerce\WC\Cart\Address;
use SugarCommerce\WC\Cart\Line;
use SugarCommerce\WC\Cart\Snapshot;

/**
 * Tests for Snapshot.
 */
final class SnapshotTest extends TestCase {

	/**
	 * Amounts are read with tax only when the cart shows prices with tax.
	 *
	 * @return void
	 */
	public function test_amounts_follow_how_the_cart_shows_tax(): void {
		$lines = [
			new Line( subtotal: 100.0, subtotal_tax: 20.0, total: 90.0, total_tax: 18.0 ),
			new Line( subtotal: 50.0, subtotal_tax: 10.0, total: 50.0, total_tax: 10.0 ),
		];

		$without = new Snapshot( $lines );
		$with    = new Snapshot( $lines, true );

		$this->assertSame( 150.0, $without->subtotal() );
		$this->assertSame( 140.0, $without->net() );
		$this->assertSame( 180.0, $with->subtotal() );
		$this->assertSame( 168.0, $with->net() );
	}

	/**
	 * Only items to be shipped have a shipping class; one without counts
	 * as "No shipping class", 0.
	 *
	 * @return void
	 */
	public function test_shipping_classes_are_those_of_items_to_ship(): void {
		$cart = new Snapshot(
			[
				new Line( shipping_class_id: 7 ),
				new Line( shipping_class_id: 0 ),
				new Line( shipping_class_id: 9, needs_shipping: false ),
			]
		);

		$this->assertSame( [ 7, 0 ], $cart->shipping_class_ids() );
	}

	/**
	 * Each variation counts as its own product; a rule naming either it or
	 * its product finds it.
	 *
	 * @return void
	 */
	public function test_variations_count_as_products_of_their_own(): void {
		$cart = new Snapshot(
			[
				new Line( product_id: 5, variation_id: 6, quantity: 2 ),
				new Line( product_id: 5, variation_id: 7 ),
				new Line( product_id: 8 ),
			]
		);

		$this->assertSame( 3, $cart->distinct_products() );
		$this->assertSame( 4, $cart->quantity() );
		$this->assertSame( [ 5, 6, 7, 8 ], $cart->product_ids() );
	}

	/**
	 * Weights in any unit the rule builder offers.
	 *
	 * @param string $unit     The unit asked for.
	 * @param float  $expected The weight in it.
	 *
	 * @return void
	 */
	#[DataProvider( 'weights' )]
	public function test_the_weight_comes_in_the_unit_asked( string $unit, float $expected ): void {
		$cart = new Snapshot( [ new Line( quantity: 2, weight: 1.0 ) ], weight_unit: 'kg' );

		$this->assertEqualsWithDelta( $expected, $cart->weight( $unit ), 0.001 );
	}

	/**
	 * Two kilograms in each unit.
	 *
	 * @return array<string, array{string, float}>
	 */
	public static function weights(): array {
		return [
			'the shop\'s own' => [ '', 2.0 ],
			'grams'           => [ 'g', 2000.0 ],
			'pounds, lb'      => [ 'lb', 4.40924 ],
			'pounds, lbs'     => [ 'lbs', 4.40924 ],
			'ounces'          => [ 'oz', 70.548 ],
		];
	}

	/**
	 * Lengths in any unit the rule builder offers, feet included, which
	 * WooCommerce does not convert itself.
	 *
	 * @param string $unit     The unit asked for.
	 * @param float  $expected The length in it.
	 *
	 * @return void
	 */
	#[DataProvider( 'lengths' )]
	public function test_the_longest_side_comes_in_the_unit_asked( string $unit, float $expected ): void {
		$cart = new Snapshot(
			[
				new Line( length: 10.0, width: 30.48, height: 5.0 ),
				new Line( length: 20.0 ),
			],
			dimension_unit: 'cm'
		);

		$this->assertEqualsWithDelta( $expected, $cart->longest_side( $unit ), 0.001 );
	}

	/**
	 * 30.48 cm in each unit.
	 *
	 * @return array<string, array{string, float}>
	 */
	public static function lengths(): array {
		return [
			'the shop\'s own' => [ '', 30.48 ],
			'millimetres'     => [ 'mm', 304.8 ],
			'inches'          => [ 'in', 12.0 ],
			'feet'            => [ 'ft', 1.0 ],
		];
	}

	/**
	 * The arguments carry the cart, who is buying and what velocity and
	 * location rules read; what is unknown is left out.
	 *
	 * @return void
	 */
	public function test_the_arguments_leave_out_what_is_unknown(): void {
		$guest = new Snapshot();
		$known = new Snapshot(
			[ new Line( product_id: 5, variation_id: 6 ) ],
			billing: new Address( 'GB' ),
			email: 'a@example.com',
			user_id: 4,
			ip: '203.0.113.5',
			ip_country: 'FR'
		);

		$this->assertSame( [ 'cart', 'user_id', 'cart_product_ids' ], array_keys( $guest->args() ) );
		$this->assertSame( $known, $known->args()['cart'] );
		$this->assertSame( 4, $known->args()['user_id'] );
		$this->assertSame( [ 5, 6 ], $known->args()['cart_product_ids'] );
		$this->assertSame( 'a@example.com', $known->args()['email'] );
		$this->assertSame( '203.0.113.5', $known->args()['ip'] );
		$this->assertSame( 'FR', $known->args()['ip_country'] );
		$this->assertSame( 'GB', $known->args()['billing_country'] );
	}
}
