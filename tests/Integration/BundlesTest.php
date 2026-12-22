<?php
/**
 * Tests for bundles and composites: a bundle counts as one item, what it
 * holds is found, and what is packed inside weighs with it -- in the cart,
 * on the order and in a cart made up to test rules. The extensions are
 * stand-ins (tests/Stubs/stand-ins.php); the cart lines are set up as the
 * extensions set theirs up.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\WC\Cart\Lines;
use SugarCommerce\WC\Cart\Reader;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Tests\Stubs\Answers;
use WC_Bundled_Item;
use WC_CP_Component;
use WC_Order_Item_Product;
use WC_Product;
use WC_Product_Bundle;
use WC_Product_Composite;

/**
 * Tests for bundles and composites.
 */
final class BundlesTest extends TestCase {

	use Judging;

	/**
	 * Register every condition once.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->register_conditions();
	}

	/**
	 * Two gift boxes, each a bundle of two mugs priced on their own and a
	 * kettle the bundle's price covers: the cart counts two items, the
	 * dearest is a whole box, and every product inside is found.
	 *
	 * @return void
	 */
	public function test_a_bundle_counts_as_one_item(): void {
		[ $box, $mug, $kettle ] = $this->gift_box();

		$cart = $this->bundle_in_cart( $box, 2, [ [ $mug, 2, true, true ], [ $kettle, 1, false, true ] ] );

		$this->assertSame( 2, $cart->quantity(), 'Two boxes, not two boxes and their six products.' );
		$this->assertSame( 2, $cart->largest_quantity(), 'The mugs come four to the cart but two to a box.' );
		$this->assertSame( 1, $cart->distinct_products() );
		$this->assertEqualsWithDelta( 52.0, $cart->subtotal(), 0.001, 'Each line is counted once, as the shop priced it.' );
		$this->assertEqualsWithDelta( 26.0, $cart->dearest_item(), 0.001, 'A box: 10, two mugs at 8 and the kettle at no charge.' );

		$this->assertTrue( $this->judged( $cart, 'wc_cart_quantity', '==', 2 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_products', 'all', [ (string) $mug->get_id(), (string) $kettle->get_id() ] ), 'A product inside a bundle is in the cart.' );
		$this->assertTrue( $this->judged( $cart, 'wc_bundles_has_bundle', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_bundles_has_composite', 'no', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_bundles_contents', 'any', [ (string) $kettle->get_id() ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_bundles_contents', 'none', [ (string) $box->get_id() ] ), 'The bundle itself is not inside one.' );
	}

	/**
	 * A kettle packed inside the box weighs with it, as Bundles weighs it
	 * for shipping; mugs shipped on their own weigh as themselves. The
	 * packed kettle is neither virtual nor missing a weight.
	 *
	 * @return void
	 */
	public function test_what_is_packed_weighs_with_its_bundle(): void {
		[ $box, $mug, $kettle ] = $this->gift_box();

		$cart = $this->bundle_in_cart( $box, 2, [ [ $mug, 2, true, true ], [ $kettle, 1, false, false ] ] );

		// Each box: 0.1 kg, and a kettle of 2 kg packed in; four mugs of 0.5 kg.
		$this->assertEqualsWithDelta( 6.2, $cart->weight(), 0.001 );
		$this->assertFalse( $cart->has_virtual(), 'Bundles makes a packed product virtual in the cart; it is not.' );
		$this->assertFalse( $cart->missing_weight() );
		$this->assertEqualsWithDelta( 2.1, $cart->heaviest_item(), 0.001, 'One box with its kettle.' );

		$kettle_line = array_values( array_filter( $cart->lines, static fn( $line ): bool => $line->product_id === $kettle->get_id() ) )[0];

		$this->assertTrue( $kettle_line->packed );
		$this->assertFalse( $kettle_line->needs_shipping );
		$this->assertSame( 0.0, $kettle_line->volume() );
		$this->assertTrue( $this->judged( $cart, 'wc_items_quantity', '==', $this->picked( [ 'status:no_weight' ], 0 ) ) );
	}

	/**
	 * Picks take a bundle's contents with it, and a product inside a
	 * bundle is picked by its own terms too -- the bundle then counting as
	 * one item picked, so a share never passes 100%.
	 *
	 * @return void
	 */
	public function test_picks_take_a_bundles_contents_with_it(): void {
		$sets = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$mugs = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );

		[ $box, $mug, $kettle ] = $this->gift_box( [ $sets ], [ $mugs ] );

		$cart = $this->bundle_in_cart( $box, 2, [ [ $mug, 2, true, true ], [ $kettle, 1, false, true ] ] );
		$in   = static fn( int $term ): array => [ 'product_cat:' . $term ];

		$this->assertTrue( $this->judged( $cart, 'wc_items_quantity', '==', $this->picked( $in( $sets ), 2 ) ) );
		$this->assertTrue( $this->judged( $cart, 'wc_items_subtotal', '==', $this->picked( $in( $sets ), 52 ) ), 'The whole box is in Gift Sets.' );
		$this->assertTrue( $this->judged( $cart, 'wc_items_quantity', '==', $this->picked( $in( $mugs ), 2 ) ), 'Two boxes holding mugs.' );
		$this->assertTrue( $this->judged( $cart, 'wc_items_subtotal', '==', $this->picked( $in( $mugs ), 32 ) ), 'What the mugs are priced at.' );
		$this->assertTrue( $this->judged( $cart, 'wc_items_share', '==', $this->picked( $in( $mugs ), 100 ) ) );
	}

	/**
	 * A placed order reads as its cart did: the bundle once, the packed
	 * kettle weighed with the bundle as Bundles kept it on the order, not
	 * as the products are now.
	 *
	 * @return void
	 */
	public function test_an_orders_bundle_reads_as_the_cart_did(): void {
		[ $box, $mug, $kettle ] = $this->gift_box();

		$order = $this->order();
		$this->add_item( $order, $box, 2, 20.0, [ '_bundle_cart_key' => 'box', '_bundled_items' => [ 'mug', 'kettle' ], '_bundle_weight' => '2.1' ] );
		$this->add_item( $order, $mug, 4, 32.0, [ '_bundle_cart_key' => 'mug', '_bundled_by' => 'box', '_bundled_item_needs_shipping' => 'yes' ] );
		$this->add_item( $order, $kettle, 2, 0.0, [ '_bundle_cart_key' => 'kettle', '_bundled_by' => 'box', '_bundled_item_needs_shipping' => 'no' ] );
		$order->save();

		$read = Reader::order( wc_get_order( $order->get_id() ) );

		$this->assertSame( 2, $read->quantity() );
		$this->assertEqualsWithDelta( 6.2, $read->weight(), 0.001 );
		$this->assertEqualsWithDelta( 26.0, $read->dearest_item(), 0.001 );
		$this->assertFalse( $read->has_virtual() );
		$this->assertContains( $kettle->get_id(), $read->bundled_product_ids() );
	}

	/**
	 * A composite with a bundle chosen for one component: the bundle's own
	 * products are part of the composite, which counts once.
	 *
	 * @return void
	 */
	public function test_a_bundle_inside_a_composite_is_part_of_it(): void {
		$desk  = $this->product( WC_Product_Composite::class, [ 'regular_price' => '100' ] );
		$lamp  = $this->simple( [ 'regular_price' => '20' ] );
		$set   = $this->product( WC_Product_Bundle::class, [ 'regular_price' => '15' ] );
		$pen   = $this->simple( [ 'regular_price' => '2' ] );
		$items = [
			'desk' => $this->cart_item( $desk, 1, [ 'composite_children' => [ 'lamp', 'set' ] ] ),
			'lamp' => $this->cart_item( $lamp, 1, [ 'composite_parent' => 'desk' ] ),
			'set'  => $this->cart_item( $set, 1, [ 'composite_parent' => 'desk', 'bundled_items' => [ 'pen' ] ] ),
			'pen'  => $this->cart_item( $pen, 3, [ 'bundled_by' => 'set' ] ),
		];

		$lines = Lines::from_cart( $items );
		$cart  = new Snapshot( $lines );

		$this->assertSame( 1, $cart->quantity() );
		$this->assertSame( $lines[0], $lines[3]->part_of, 'The pen is part of the desk, the outermost.' );
		$this->assertSame( $lines[0], $lines[2]->part_of );
		$this->assertTrue( $this->judged( $cart, 'wc_bundles_has_composite', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_bundles_has_bundle', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_bundles_contents', 'all', [ (string) $lamp->get_id(), (string) $set->get_id(), (string) $pen->get_id() ] ) );
	}

	/**
	 * A cart made up to test rules holds what a bundle holds when the
	 * shopper changes nothing: priced, packed and weighed as Bundles would,
	 * optional products left out.
	 *
	 * @return void
	 */
	public function test_a_made_up_cart_holds_a_bundles_contents(): void {
		[ $box, $mug, $kettle ] = $this->gift_box();
		$spoon                  = $this->simple( [ 'regular_price' => '3' ] );

		Answers::$bundled[ $box->get_id() ] = [
			new WC_Bundled_Item( $mug, 2, true, true, discount: 25.0 ),
			new WC_Bundled_Item( $kettle, 1, false, false ),
			new WC_Bundled_Item( $spoon, 1, true, true, optional: true ),
		];

		$cart = new Snapshot( Lines::made_up( [ [ wc_get_product( $box->get_id() ), 2 ] ] ) );

		$this->assertCount( 3, $cart->lines );
		$this->assertSame( 2, $cart->quantity() );
		$this->assertEqualsWithDelta( 20.0 + 4 * 6.0, $cart->subtotal(), 0.001, 'The base price and the mugs at 25% off.' );
		$this->assertEqualsWithDelta( 6.2, $cart->weight(), 0.001 );
		$this->assertNotContains( $spoon->get_id(), $cart->product_ids() );
	}

	/**
	 * A composite made up: each component's default choice.
	 *
	 * @return void
	 */
	public function test_a_made_up_cart_holds_a_composites_choices(): void {
		$desk  = $this->product( WC_Product_Composite::class, [ 'regular_price' => '100' ] );
		$lamp  = $this->simple( [ 'regular_price' => '20' ] );
		$chair = $this->simple( [ 'regular_price' => '50' ] );

		Answers::$components[ $desk->get_id() ] = [
			new WC_CP_Component( $lamp, 2, true, true ),
			new WC_CP_Component( $chair, 1, false, true, optional: true ),
		];

		$cart = new Snapshot( Lines::made_up( [ [ wc_get_product( $desk->get_id() ), 1 ] ] ) );

		$this->assertSame( 1, $cart->quantity() );
		$this->assertEqualsWithDelta( 140.0, $cart->subtotal(), 0.001 );
		$this->assertSame( [ $desk->get_id(), $lamp->get_id() ], $cart->product_ids() );
	}

	/**
	 * Reading a cart with bundles in it costs no more than any cart: the
	 * terms, in one query.
	 *
	 * @return void
	 */
	public function test_a_bundle_costs_no_query_of_its_own(): void {
		global $wpdb;

		[ $box, $mug, $kettle ] = $this->gift_box();

		$this->bundle_in_cart( $box, 1, [ [ $mug, 2, true, true ], [ $kettle, 1, false, false ] ] );

		$ids = [ $box->get_id(), $mug->get_id(), $kettle->get_id() ];

		clean_object_term_cache( $ids, 'product' );
		Reader::cart();
		clean_object_term_cache( $ids, 'product' );

		$before = $wpdb->num_queries;
		Reader::cart();

		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	/**
	 * An items rule's value: its picks and its number.
	 *
	 * @param string[] $scope  The picks.
	 * @param float    $number The number.
	 *
	 * @return array
	 */
	private function picked( array $scope, float $number ): array {
		return [
			'scope'  => $scope,
			'number' => $number,
			'unit'   => '',
		];
	}

	/**
	 * A gift box -- a bundle with a base price of 10 and a weight of
	 * 0.1 kg -- a mug at 8 weighing 0.5 kg and a kettle at 40 weighing 2 kg.
	 *
	 * @param int[] $box_categories The box's categories.
	 * @param int[] $mug_categories The mug's.
	 *
	 * @return array{0: WC_Product, 1: WC_Product, 2: WC_Product}
	 */
	private function gift_box( array $box_categories = [], array $mug_categories = [] ): array {
		return [
			$this->product(
				WC_Product_Bundle::class,
				[
					'regular_price' => '10',
					'weight'        => '0.1',
					'category_ids'  => $box_categories,
				]
			),
			$this->simple(
				[
					'regular_price' => '8',
					'weight'        => '0.5',
					'length'        => '10',
					'width'         => '10',
					'height'        => '10',
					'category_ids'  => $mug_categories,
				]
			),
			$this->simple(
				[
					'regular_price' => '40',
					'weight'        => '2',
					'length'        => '30',
					'width'         => '20',
					'height'        => '20',
				]
			),
		];
	}

	/**
	 * A bundle put in the shopper's cart as Bundles puts one in: the bundle,
	 * then each product with the bundle's key, its quantity the bundle's
	 * times its own, priced 0 unless priced on its own, and one packed
	 * inside made virtual and weightless with its weight set aside.
	 *
	 * @param WC_Product $bundle   The bundle.
	 * @param int        $quantity How many bundles.
	 * @param array      $contents Each [ product, quantity in one bundle, priced on its own, shipped on its own ].
	 *
	 * @return Snapshot The cart, added up.
	 */
	private function bundle_in_cart( WC_Product $bundle, int $quantity, array $contents ): Snapshot {
		$key = WC()->cart->add_to_cart(
			$bundle->get_id(),
			$quantity,
			0,
			[],
			[
				'bundled_items' => [],
				'stamp'         => [ 1 => [ 'product_id' => $bundle->get_id() ] ],
			]
		);

		foreach ( $contents as $index => [ $product, $each, $priced, $shipped ] ) {
			$child = WC()->cart->add_to_cart(
				$product->get_id(),
				$each * $quantity,
				0,
				[],
				[
					'bundled_by'      => $key,
					'bundled_item_id' => $index + 1,
				]
			);

			WC()->cart->cart_contents[ $key ]['bundled_items'][] = $child;

			$data = WC()->cart->cart_contents[ $child ]['data'];

			if ( ! $priced ) {
				$data->set_price( 0 );
			}

			if ( ! $shipped ) {
				WC_PB()->product_data->set( $data, 'bundled_weight', $data->get_weight( 'edit' ) );
				$data->set_virtual( 'yes' );
				$data->set_weight( '' );
			}
		}

		WC()->cart->calculate_totals();

		return Reader::cart();
	}

	/**
	 * A product of a class, saved.
	 *
	 * @param string $type  The product class.
	 * @param array  $props Its properties.
	 *
	 * @return WC_Product
	 */
	private function product( string $type, array $props ): WC_Product {
		$product = new $type();
		$product->set_props( array_merge( [ 'status' => 'publish' ], $props ) );
		$product->save();

		return $product;
	}

	/**
	 * A cart item, added up, for Lines.
	 *
	 * @param WC_Product $product  The product.
	 * @param int        $quantity How many.
	 * @param array      $keys     The extension's keys.
	 *
	 * @return array
	 */
	private function cart_item( WC_Product $product, int $quantity, array $keys ): array {
		$amount = (float) $product->get_price() * $quantity;

		return [
			'data'          => $product,
			'quantity'      => $quantity,
			'line_subtotal' => $amount,
			'line_total'    => $amount,
		] + $keys;
	}

	/**
	 * An order item with the extension's meta.
	 *
	 * @param \WC_Order  $order    The order.
	 * @param WC_Product $product  The product.
	 * @param int        $quantity How many.
	 * @param float      $total    What the line came to.
	 * @param array      $meta     The meta.
	 *
	 * @return void
	 */
	private function add_item( \WC_Order $order, WC_Product $product, int $quantity, float $total, array $meta ): void {
		$item = new WC_Order_Item_Product();
		$item->set_props(
			[
				'product'  => $product,
				'quantity' => $quantity,
				'subtotal' => $total,
				'total'    => $total,
			]
		);

		foreach ( $meta as $key => $value ) {
			$item->add_meta_data( $key, $value, true );
		}

		$order->add_item( $item );
	}
}
