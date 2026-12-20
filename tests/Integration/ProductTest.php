<?php
/**
 * Rules about one product: a variation answering with its own price and
 * stock and its product's terms, type, sales and reviews.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\Conditions\Conditions as Engine;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\WC\Conditions\Conditions;
use WC_Product;

/**
 * Tests for the product conditions.
 */
final class ProductTest extends TestCase {

	/**
	 * The set the tests judge with.
	 *
	 * @since 1.0.0
	 */
	private const string SET = 'sugarcommerce_wc_product_tests';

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
					'conditions'    => Conditions::get_by_category( 'product' ),
				]
			);
		}
	}

	/**
	 * A simple product's facts.
	 *
	 * @return void
	 */
	public function test_a_simple_product(): void {
		$category = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$class    = self::factory()->term->create( [ 'taxonomy' => 'product_shipping_class' ] );
		$product  = $this->simple(
			[
				'regular_price'     => '30',
				'sale_price'        => '24',
				'category_ids'      => [ $category ],
				'shipping_class_id' => $class,
				'manage_stock'      => true,
				'stock_quantity'    => 3,
				'weight'            => '1.2',
				'virtual'           => false,
				'downloadable'      => true,
				'featured'          => true,
				'sold_individually' => true,
				'total_sales'       => 12,
			]
		);

		$this->assertTrue( $this->judged( $product, 'wc_product', 'any', [ (string) $product->get_id() ] ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_type', 'any', [ 'simple' ] ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_categories', 'any', [ (string) $category ] ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_price', '==', 24 ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_regular_price', '==', 30 ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_on_sale', 'yes', null ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_stock_status', 'any', [ 'instock' ] ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_stock_quantity', '<', 5 ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_shipping_class', 'any', [ (string) $class ] ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_weight', '==', [ 'number' => 1200, 'unit' => 'g' ] ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_virtual', 'no', null ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_downloadable', 'yes', null ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_featured', 'yes', null ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_sold_individually', 'yes', null ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_tax_class', 'any', [ '' ] ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_total_sales', '==', 12 ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_review_count', '==', 0 ) );
		$this->assertTrue( $this->judged( $product, 'wc_product_age', '<', [ 'number' => 1, 'unit' => 'day' ] ) );
	}

	/**
	 * What a product cannot say is not judged: no counted stock, no weight,
	 * no reviews to rate.
	 *
	 * @return void
	 */
	public function test_what_a_product_cannot_say(): void {
		$product = $this->simple();

		$this->assertFalse( $this->judged( $product, 'wc_product_stock_quantity', '>=', 0 ) );
		$this->assertFalse( $this->judged( $product, 'wc_product_weight', '>=', [ 'number' => 0, 'unit' => 'kg' ] ) );
		$this->assertFalse( $this->judged( $product, 'wc_product_rating', '>=', 0 ) );
		$this->assertNull( Engine::verdict( self::SET, $this->one( 'wc_product_price', '>', 0 ), [] ), 'Without a product it waits.' );
	}

	/**
	 * A product in a sub-category answers for the parent category too.
	 *
	 * @return void
	 */
	public function test_a_sub_category_counts_its_parent(): void {
		$clothing = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$shirts   = self::factory()->term->create( [ 'taxonomy' => 'product_cat', 'parent' => $clothing ] );
		$product  = $this->simple();
		wp_set_object_terms( $product->get_id(), [ $shirts ], 'product_cat' );

		$this->assertTrue( $this->judged( wc_get_product( $product->get_id() ), 'wc_product_categories', 'any', [ (string) $clothing ] ) );
	}

	/**
	 * A variation: its own price and attribute values, its product's
	 * categories and type, and found by its product's id.
	 *
	 * @return void
	 */
	public function test_a_variation_answers_with_its_product_s_terms(): void {
		$category  = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$colour    = $this->attribute( 'Colour', [ 'Red', 'Blue' ] );
		$variation = $this->variation(
			[
				'category_ids' => [ $category ],
				'attributes'   => [ $this->listed( $colour ) ],
			],
			[
				'regular_price' => '18',
				'attributes'    => [ $colour['taxonomy'] => 'red' ],
			]
		);

		$variation = wc_get_product( $variation->get_id() );

		$this->assertTrue( $this->judged( $variation, 'wc_product', 'any', [ (string) $variation->get_parent_id() ] ) );
		$this->assertTrue( $this->judged( $variation, 'wc_product_type', 'any', [ 'variable' ] ) );
		$this->assertTrue( $this->judged( $variation, 'wc_product_categories', 'any', [ (string) $category ] ) );
		$this->assertTrue( $this->judged( $variation, 'wc_product_price', '==', 18 ) );
		$this->assertTrue( $this->judged( $variation, 'wc_product_attributes', 'any', [ (string) $colour['terms']['red'] ] ) );
		$this->assertTrue( $this->judged( $variation, 'wc_product_attributes', 'none', [ (string) $colour['terms']['blue'] ] ) );
	}

	/**
	 * Whether one rule matches a product.
	 *
	 * @param WC_Product $product   The product.
	 * @param string     $condition The condition.
	 * @param string     $operator  The operator.
	 * @param mixed      $value     The rule's value.
	 *
	 * @return bool
	 */
	private function judged( WC_Product $product, string $condition, string $operator, mixed $value ): bool {
		return Engine::matches( self::SET, $this->one( $condition, $operator, $value ), [ 'product' => $product ] );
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
