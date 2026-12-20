<?php
/**
 * Tests for the measures over part of the cart: quantity, spend, weight,
 * share and products of the items a rule picks.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\Conditions\Conditions as Engine;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\WC\Cart\Address;
use SugarCommerce\WC\Cart\Line;
use SugarCommerce\WC\Cart\Scope;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Conditions;
use SugarCommerce\WC\Conditions\Data\ItemPicks;

/**
 * Tests for Items and Scope.
 */
final class ItemsTest extends TestCase {

	/**
	 * The set the tests judge with.
	 */
	private const string SET = 'wc_items_test';

	/**
	 * Register every condition once.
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
	 * Picks of one kind are alternatives; different kinds narrow it.
	 *
	 * @return void
	 */
	public function test_a_scope_matches_lines(): void {
		[ $shirts, $mugs, $hoodie ] = $this->lines();

		$clothing = Scope::of( [ 'product_cat:10' ] );
		$this->assertTrue( $clothing->matches( $shirts ) );
		$this->assertTrue( $clothing->matches( $hoodie ) );
		$this->assertFalse( $clothing->matches( $mugs ) );

		$this->assertTrue( Scope::of( [ 'product_cat:10', 'product_cat:30' ] )->matches( $mugs ), 'One kind: either.' );
		$this->assertFalse( Scope::of( [ 'product_cat:10', 'status:on_sale' ] )->matches( $hoodie ), 'Two kinds: both.' );
		$this->assertTrue( Scope::of( [ 'product_cat:10', 'status:on_sale' ] )->matches( $shirts ) );
		$this->assertTrue( Scope::of( [ 'class:7' ] )->matches( $mugs ) );
		$this->assertTrue( Scope::of( [ 'class:0' ] )->matches( $hoodie ), 'No Shipping Class is a pick of its own.' );
		$this->assertTrue( Scope::of( [ 'product:102' ] )->matches( $mugs ) );
		$this->assertTrue( Scope::of( [ 'product:301' ] )->matches( $hoodie ), 'A variation by its own id.' );
		$this->assertTrue( Scope::of( [ 'type:variable' ] )->matches( $hoodie ) );
		$this->assertTrue( Scope::of( [ 'attribute:55' ] )->matches( $hoodie ) );
		$this->assertTrue( Scope::of( [ 'product_tag:40' ] )->matches( $mugs ) );
		$this->assertTrue( Scope::of( [ 'product_brand:60' ] )->matches( $shirts ) );
		$this->assertFalse( Scope::of( [ 'colour:red' ] )->matches( $shirts ), 'A pick it does not know matches nothing.' );
		$this->assertTrue( Scope::of( [] )->is_empty() );
	}

	/**
	 * Quantity, spend, weight, share and different products of the items
	 * picked.
	 *
	 * @return void
	 */
	public function test_the_measures(): void {
		$cart = new Snapshot( $this->lines() );

		$this->assertTrue( $this->judged( $cart, 'wc_items_quantity', '==', [ 'product_cat:10' ], 3 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_items_subtotal', '==', [ 'product_cat:10' ], 70 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_items_weight', '==', [ 'class:7' ], 1500, 'g' ) );
		$this->assertTrue( $this->judged( $cart, 'wc_items_share', '==', [ 'product_cat:10' ], 50 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_items_share', '==', [ 'product_cat:10', 'product_cat:30' ], 100 ), 'Every item.' );
		$this->assertTrue( $this->judged( $cart, 'wc_items_share', '==', [ 'status:backorder' ], 0 ), 'No item.' );
		$this->assertTrue( $this->judged( $cart, 'wc_items_products', '==', [ 'product_cat:10' ], 2 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_items_quantity', '==', [ 'product_cat:10', 'status:on_sale' ], 2 ) );
	}

	/**
	 * A share of nothing matches no rule either way; one shipping package
	 * is measured on its own items.
	 *
	 * @return void
	 */
	public function test_an_empty_cart_and_one_package(): void {
		$empty = new Snapshot( [] );

		$this->assertFalse( $this->judged( $empty, 'wc_items_share', '>=', [ 'product_cat:10' ], 50 ) );
		$this->assertFalse( $this->judged( $empty, 'wc_items_share', '<', [ 'product_cat:10' ], 50 ), 'Neither way.' );

		[ , $mugs ] = $this->lines();
		$package    = ( new Snapshot( $this->lines() ) )->with_lines( [ $mugs ], new Address() );

		$this->assertTrue( $this->judged( $package, 'wc_items_share', '==', [ 'product_cat:30' ], 100 ) );
		$this->assertTrue( $this->judged( $package, 'wc_items_quantity', '==', [ 'product_cat:10' ], 0 ) );
	}

	/**
	 * The picker labels each pick by its kind, and finds categories,
	 * classes, statuses and types by name.
	 *
	 * @return void
	 */
	public function test_the_picker(): void {
		$clothing = self::factory()->term->create(
			[
				'taxonomy' => 'product_cat',
				'name'     => 'Clothing',
			]
		);
		$bulky    = self::factory()->term->create(
			[
				'taxonomy' => 'product_shipping_class',
				'name'     => 'Bulky',
			]
		);
		$product  = $this->simple( [ 'name' => 'Clothes peg' ] );

		$labels = array_column( ItemPicks::options( null, [ "product_cat:{$clothing}", "class:{$bulky}", 'class:0', 'status:on_sale', 'type:simple', 'product:' . $product->get_id(), 'nonsense:1' ] ), 'label', 'value' );

		$this->assertSame( 'Category: Clothing', $labels[ "product_cat:{$clothing}" ] );
		$this->assertSame( 'Shipping Class: Bulky', $labels[ "class:{$bulky}" ] );
		$this->assertSame( 'Shipping Class: None', $labels['class:0'] );
		$this->assertSame( 'On Sale', $labels['status:on_sale'] );
		$this->assertSame( 'Type: Simple product', $labels['type:simple'] );
		$this->assertStringStartsWith( 'Product: Clothes peg', $labels[ 'product:' . $product->get_id() ] );
		$this->assertArrayNotHasKey( 'nonsense:1', $labels );

		$found = array_column( ItemPicks::options( 'cloth', null ), 'value' );

		$this->assertContains( "product_cat:{$clothing}", $found );
		$this->assertContains( 'product:' . $product->get_id(), $found );
		$this->assertContains( 'status:on_sale', array_column( ItemPicks::options( 'sale', null ), 'value' ) );
	}

	/**
	 * Two shirts on sale in Shirts (under Clothing), three mugs in Kitchen
	 * with the Fragile class, one hoodie variation in Clothing.
	 *
	 * @return Line[]
	 */
	private function lines(): array {
		return [
			new Line(
				product_id: 101,
				quantity: 2,
				subtotal: 30,
				total: 30,
				weight: 1,
				category_ids: [ 20, 10 ],
				brand_ids: [ 60 ],
				type: 'simple',
				on_sale: true,
				needs_shipping: true
			),
			new Line(
				product_id: 102,
				quantity: 3,
				subtotal: 30,
				total: 30,
				weight: 0.5,
				shipping_class_id: 7,
				category_ids: [ 30 ],
				tag_ids: [ 40 ],
				type: 'simple',
				needs_shipping: true
			),
			new Line(
				product_id: 300,
				variation_id: 301,
				quantity: 1,
				subtotal: 40,
				total: 40,
				weight: 2,
				category_ids: [ 10 ],
				attribute_ids: [ 55 ],
				type: 'variable',
				needs_shipping: true
			),
		];
	}

	/**
	 * Whether one rule over a scope matches a cart.
	 *
	 * @param Snapshot $cart      The cart.
	 * @param string   $condition The condition.
	 * @param string   $operator  The operator.
	 * @param string[] $scope     The picks.
	 * @param float    $number    The number.
	 * @param string   $unit      The unit, if any.
	 *
	 * @return bool
	 */
	private function judged( Snapshot $cart, string $condition, string $operator, array $scope, float $number, string $unit = '' ): bool {
		return Engine::matches( self::SET, $this->rule( $condition, $operator, $scope, $number, $unit ), $cart->args() );
	}

	/**
	 * One group of one rule over a scope.
	 *
	 * @param string   $condition The condition.
	 * @param string   $operator  The operator.
	 * @param string[] $scope     The picks.
	 * @param float    $number    The number.
	 * @param string   $unit      The unit, if any.
	 *
	 * @return array
	 */
	private function rule( string $condition, string $operator, array $scope, float $number, string $unit = '' ): array {
		return [
			[
				'rules' => [
					[
						'condition' => $condition,
						'operator'  => $operator,
						'value'     => [
							'scope'  => $scope,
							'number' => $number,
							'unit'   => $unit,
						],
					],
				],
			],
		];
	}
}
