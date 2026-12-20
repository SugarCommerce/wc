<?php
/**
 * Reading WooCommerce's cart into a snapshot.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\WC\Cart\Clock;
use SugarCommerce\WC\Cart\Line;
use SugarCommerce\WC\Cart\Reader;
use WC_Cart;
use WC_Coupon;
use WC_Customer;
use WC_Order_Item_Fee;
use WC_Order_Item_Shipping;
use WC_Tax;

/**
 * Tests for Reader.
 */
final class ReaderTest extends TestCase {

	/**
	 * Each line carries its amounts, size, class and terms; a variation its
	 * product's terms and type.
	 *
	 * @return void
	 */
	public function test_a_cart_is_read_line_by_line(): void {
		$category = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$tag      = self::factory()->term->create( [ 'taxonomy' => 'product_tag' ] );
		$class    = self::factory()->term->create( [ 'taxonomy' => 'product_shipping_class' ] );

		$simple = $this->simple(
			[
				'weight'            => '1.5',
				'length'            => '10',
				'width'             => '20',
				'height'            => '30',
				'shipping_class_id' => $class,
				'category_ids'      => [ $category ],
				'tag_ids'           => [ $tag ],
			]
		);

		$variation = $this->variation( [ 'category_ids' => [ $category ] ], [ 'weight' => '0.5' ] );

		WC()->cart->add_to_cart( $simple->get_id(), 2 );
		WC()->cart->add_to_cart( $variation->get_parent_id(), 1, $variation->get_id() );
		WC()->cart->calculate_totals();

		$cart = Reader::cart();

		$this->assertCount( 2, $cart->lines );

		[ $first, $second ] = array_values( $cart->lines );

		$this->assertInstanceOf( Line::class, $first );
		$this->assertSame( $simple->get_id(), $first->product_id );
		$this->assertSame( 0, $first->variation_id );
		$this->assertSame( 2, $first->quantity );
		$this->assertSame( 20.0, $first->subtotal );
		$this->assertSame( 20.0, $first->total );
		$this->assertSame( 1.5, $first->weight );
		$this->assertSame( 30.0, $first->longest_side() );
		$this->assertSame( $class, $first->shipping_class_id );
		$this->assertSame( [ $category ], $first->category_ids );
		$this->assertSame( [ $tag ], $first->tag_ids );
		$this->assertSame( 'simple', $first->type );
		$this->assertTrue( $first->needs_shipping );

		$this->assertSame( $variation->get_parent_id(), $second->product_id );
		$this->assertSame( $variation->get_id(), $second->variation_id );
		$this->assertSame( [ $category ], $second->category_ids, 'A variation carries its product\'s categories.' );
		$this->assertSame( 'variable', $second->type );

		$this->assertSame( 3, $cart->quantity() );
		$this->assertSame( 40.0, $cart->subtotal() );
		$this->assertSame( 3.5, $cart->weight() );
		$this->assertEqualsCanonicalizing( [ $simple->get_id(), $variation->get_parent_id(), $variation->get_id() ], $cart->product_ids() );
	}

	/**
	 * The addresses, coupons, email and the shopper's choices are read.
	 *
	 * @return void
	 */
	public function test_the_addresses_coupons_and_choices_are_read(): void {
		$coupon = new WC_Coupon();
		$coupon->set_props(
			[
				'code'          => 'Save5',
				'discount_type' => 'fixed_cart',
				'amount'        => '5',
			]
		);
		$coupon->save();

		WC()->cart->add_to_cart( $this->simple()->get_id() );
		WC()->cart->apply_coupon( 'Save5' );

		WC()->customer->set_props(
			[
				'shipping_country'  => 'GB',
				'shipping_state'    => '',
				'shipping_postcode' => 'SW1A 1AA',
				'shipping_city'     => 'London',
				'billing_country'   => 'US',
				'billing_state'     => 'CA',
				'billing_email'     => 'Shopper@Example.com',
			]
		);

		WC()->session->set( 'chosen_payment_method', 'cod' );
		WC()->session->set( 'chosen_shipping_methods', [ 'flat_rate:7' ] );

		$cart = Reader::cart();

		$this->assertSame( 'GB', $cart->shipping->country );
		$this->assertSame( 'SW1A 1AA', $cart->shipping->postcode );
		$this->assertSame( 'London', $cart->shipping->city );
		$this->assertSame( 'US:CA', $cart->billing->state_key() );
		$this->assertSame( [ 'save5' ], $cart->coupons );
		$this->assertSame( 'cod', $cart->payment_method );
		$this->assertSame( [ 'flat_rate:7', 'flat_rate' ], $cart->shipping_methods );
		$this->assertSame( 'shopper@example.com', $cart->email );
		$this->assertSame( 0, $cart->user_id );
	}

	/**
	 * The shipping chosen is the cart's own shipments'. WooCommerce
	 * Subscriptions keeps each renewal shipment's choice in the same list,
	 * under its own key, and that choice is not this checkout's.
	 *
	 * @return void
	 */
	public function test_a_renewal_shipments_choice_is_not_the_carts(): void {
		WC()->session->set(
			'chosen_shipping_methods',
			[
				0                      => 'flat_rate:7',
				'1'                    => 'local_pickup:9',
				'2027_01_20_monthly_0' => 'free_shipping:8',
			]
		);

		$this->assertSame( [ 'flat_rate:7', 'flat_rate', 'local_pickup:9', 'local_pickup' ], Reader::cart()->shipping_methods );
	}

	/**
	 * A package has its own items and address, the cart's other answers.
	 *
	 * @return void
	 */
	public function test_a_package_keeps_its_own_items_and_address(): void {
		$kept  = $this->simple( [ 'weight' => '2' ] );
		$other = $this->simple( [ 'weight' => '5' ] );

		WC()->cart->add_to_cart( $kept->get_id() );
		WC()->cart->add_to_cart( $other->get_id() );
		WC()->customer->set_billing_country( 'GB' );
		WC()->session->set( 'chosen_payment_method', 'bacs' );

		$items = array_filter( WC()->cart->get_cart(), static fn( array $item ): bool => $item['product_id'] === $kept->get_id() );

		$package = Reader::package(
			[
				'contents'    => $items,
				'destination' => [
					'country'  => 'FR',
					'state'    => '',
					'postcode' => '75001',
					'city'     => 'Paris',
				],
			],
			Reader::cart()
		);

		$this->assertSame( 2.0, $package->weight() );
		$this->assertSame( 'FR', $package->shipping->country );
		$this->assertSame( 'GB', $package->billing->country );
		$this->assertSame( 'bacs', $package->payment_method );
	}

	/**
	 * No cart at all reads as an empty one.
	 *
	 * @return void
	 */
	public function test_without_a_cart_the_snapshot_is_empty(): void {
		$cart = WC()->cart;
		WC()->cart = null;

		try {
			$this->assertTrue( Reader::cart()->is_empty() );
		} finally {
			WC()->cart = $cart;
		}
	}

	/**
	 * Every line's terms come in one query, however many lines.
	 *
	 * @return void
	 */
	public function test_terms_are_read_in_one_query_whatever_the_lines(): void {
		global $wpdb;

		$ids = [];

		foreach ( range( 1, 4 ) as $n ) {
			$product = $this->simple( [ 'category_ids' => [ self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] ) ] ] );
			WC()->cart->add_to_cart( $product->get_id() );
			$ids[] = $product->get_id();
		}

		// The first read also fills WooCommerce's own cache of term counts
		// (a transient a live shop already has); the second is the one a
		// shopper's request makes.
		clean_object_term_cache( $ids, 'product' );
		Reader::cart();
		clean_object_term_cache( $ids, 'product' );

		$before = $wpdb->num_queries;
		Reader::cart();

		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	/**
	 * Brands and attribute values: every value a product has, and for a
	 * variation left as "any" colour, the colour the shopper chose.
	 *
	 * @return void
	 */
	public function test_brands_and_attribute_values_are_read(): void {
		$colour = $this->attribute( 'Colour', [ 'Red', 'Blue' ] );
		$size   = $this->attribute( 'Size', [ 'Small', 'Large' ] );
		$brand  = self::factory()->term->create( [ 'taxonomy' => 'product_brand' ] );

		$shirt = $this->simple();
		wp_set_object_terms( $shirt->get_id(), [ $colour['terms']['red'], $colour['terms']['blue'] ], $colour['taxonomy'] );
		wp_set_object_terms( $shirt->get_id(), [ $brand ], 'product_brand' );

		$any = $this->variation(
			[ 'attributes' => [ $this->listed( $colour ), $this->listed( $size ) ] ],
			[
				'attributes' => [
					$colour['taxonomy'] => '',
					$size['taxonomy']   => 'large',
				],
			]
		);

		WC()->cart->add_to_cart( $shirt->get_id() );
		WC()->cart->add_to_cart( $any->get_parent_id(), 1, $any->get_id(), [ 'attribute_' . $colour['taxonomy'] => 'blue' ] );

		[ $plain, $chosen ] = array_values( Reader::cart()->lines );

		$this->assertSame( [ $brand ], $plain->brand_ids );
		$this->assertEqualsCanonicalizing( [ $colour['terms']['red'], $colour['terms']['blue'] ], $plain->attribute_ids );
		$this->assertEqualsCanonicalizing( [ $colour['terms']['blue'], $size['terms']['large'] ], $chosen->attribute_ids );
	}

	/**
	 * A value whose slug is "0" -- dress size 0 -- is a value like any
	 * other, set on the variation or chosen by the shopper.
	 *
	 * @return void
	 */
	public function test_an_attribute_value_of_0_is_read(): void {
		$size   = $this->attribute( 'Dress size', [ '0', '2' ] );
		$length = $this->attribute( 'Length', [ '0', 'Long' ] );

		$dress = $this->variation(
			[ 'attributes' => [ $this->listed( $size ), $this->listed( $length ) ] ],
			[
				'attributes' => [
					$size['taxonomy']   => '0',
					$length['taxonomy'] => '',
				],
			]
		);

		WC()->cart->add_to_cart( $dress->get_parent_id(), 1, $dress->get_id(), [ 'attribute_' . $length['taxonomy'] => '0' ] );

		$line = array_values( Reader::cart()->lines )[0];

		$this->assertEqualsCanonicalizing( [ $size['terms']['0'], $length['terms']['0'] ], $line->attribute_ids );
	}

	/**
	 * A product in a sub-category is in its parent too, as WooCommerce's
	 * coupons count it; nested brands the same. A flat taxonomy has no
	 * parents to add.
	 *
	 * @return void
	 */
	public function test_a_sub_category_counts_its_parents(): void {
		$clothing = self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] );
		$tops     = self::factory()->term->create( [ 'taxonomy' => 'product_cat', 'parent' => $clothing ] );
		$shirts   = self::factory()->term->create( [ 'taxonomy' => 'product_cat', 'parent' => $tops ] );
		$maker    = self::factory()->term->create( [ 'taxonomy' => 'product_brand' ] );
		$range    = self::factory()->term->create( [ 'taxonomy' => 'product_brand', 'parent' => $maker ] );
		$tag      = self::factory()->term->create( [ 'taxonomy' => 'product_tag' ] );

		$shirt = $this->simple();
		wp_set_object_terms( $shirt->get_id(), [ $shirts ], 'product_cat' );
		wp_set_object_terms( $shirt->get_id(), [ $range ], 'product_brand' );
		wp_set_object_terms( $shirt->get_id(), [ $tag ], 'product_tag' );

		WC()->cart->add_to_cart( $shirt->get_id() );

		$line = array_values( Reader::cart()->lines )[0];

		$this->assertEqualsCanonicalizing( [ $shirts, $tops, $clothing ], $line->category_ids );
		$this->assertEqualsCanonicalizing( [ $range, $maker ], $line->brand_ids );
		$this->assertSame( [ $tag ], $line->tag_ids );
	}

	/**
	 * The cart's totals as WooCommerce adds them up, read with tax when the
	 * cart shows prices with tax; a free shipping coupon and a fee.
	 *
	 * @return void
	 */
	public function test_the_totals_with_tax_a_coupon_and_a_fee(): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_prices_include_tax', 'no' );
		update_option( 'woocommerce_tax_display_cart', 'incl' );

		WC_Tax::_insert_tax_rate(
			[
				'tax_rate_country'  => '',
				'tax_rate'          => '20.0000',
				'tax_rate_name'     => 'VAT',
				'tax_rate_priority' => '1',
				'tax_rate_compound' => '0',
				'tax_rate_shipping' => '1',
				'tax_rate_order'    => '1',
				'tax_rate_class'    => '',
			]
		);

		$coupon = new WC_Coupon();
		$coupon->set_props(
			[
				'code'          => 'tenoff',
				'discount_type' => 'percent',
				'amount'        => 10,
				'free_shipping' => true,
			]
		);
		$coupon->save();

		$fee = static fn( WC_Cart $cart ) => $cart->add_fee( 'Handling', 5, true );
		add_action( 'woocommerce_cart_calculate_fees', $fee );

		WC()->cart->add_to_cart( $this->simple( [ 'regular_price' => '100' ] )->get_id() );
		WC()->cart->apply_coupon( 'tenoff' );
		WC()->cart->calculate_totals();

		$cart = Reader::cart();

		remove_action( 'woocommerce_cart_calculate_fees', $fee );

		$this->assertTrue( $cart->tax_inclusive );
		$this->assertEqualsWithDelta( 120.0, $cart->subtotal(), 0.001 );
		$this->assertEqualsWithDelta( 108.0, $cart->net(), 0.001 );
		$this->assertEqualsWithDelta( 12.0, $cart->discount(), 0.001 );
		$this->assertEqualsWithDelta( 6.0, $cart->fees(), 0.001 );
		$this->assertEqualsWithDelta( 19.0, $cart->tax_total, 0.001 );
		$this->assertEqualsWithDelta( 114.0, $cart->total, 0.001 );
		$this->assertTrue( $cart->free_shipping_coupon );
	}

	/**
	 * Points redeemed with Points and Rewards go in as a coupon of its own:
	 * paying with points, not a coupon the shop handed out. Neither a cart
	 * nor an order counts it, or what it took off.
	 *
	 * @return void
	 */
	public function test_points_redeemed_are_not_a_coupon(): void {
		foreach ( [ 'save10' => 10, 'wc_points_redemption_1_2026_12_20_10_00' => 5 ] as $code => $amount ) {
			$coupon = new WC_Coupon();
			$coupon->set_props(
				[
					'code'          => $code,
					'discount_type' => 'fixed_cart',
					'amount'        => $amount,
				]
			);
			$coupon->save();
		}

		$product = $this->simple( [ 'regular_price' => '100' ] );

		WC()->cart->add_to_cart( $product->get_id() );
		WC()->cart->apply_coupon( 'save10' );
		WC()->cart->apply_coupon( 'wc_points_redemption_1_2026_12_20_10_00' );
		WC()->cart->calculate_totals();

		$cart = Reader::cart();

		$this->assertEqualsWithDelta( 15.0, (float) WC()->cart->get_discount_total(), 0.001, 'Both took their part off.' );
		$this->assertSame( [ 'save10' ], $cart->coupons );
		$this->assertEqualsWithDelta( 10.0, $cart->discount(), 0.001 );

		$order = $this->order( [], [ $product ] );
		$order->apply_coupon( new WC_Coupon( 'save10' ) );
		$order->apply_coupon( new WC_Coupon( 'wc_points_redemption_1_2026_12_20_10_00' ) );
		$order->save();

		$placed = Reader::order( wc_get_order( $order->get_id() ) );

		$this->assertSame( [ 'save10' ], $placed->coupons );
		$this->assertEqualsWithDelta( 10.0, $placed->discount(), 0.001 );
	}

	/**
	 * Whether the shopper pays tax, the currency and the account's own
	 * email, for a cart and for an order.
	 *
	 * @return void
	 */
	public function test_tax_exemption_currency_and_the_account_email(): void {
		$user_id = self::factory()->user->create( [ 'user_email' => 'Anna@Example.com' ] );

		WC()->customer = new WC_Customer( $user_id, true );
		WC()->customer->set_billing_email( 'typed@example.org' );
		WC()->customer->set_is_vat_exempt( true );

		$currency = static fn(): string => 'EUR';
		add_filter( 'woocommerce_currency', $currency );

		$cart = Reader::cart();

		remove_filter( 'woocommerce_currency', $currency );

		$this->assertTrue( $cart->vat_exempt );
		$this->assertSame( 'EUR', $cart->currency );
		$this->assertSame( 'typed@example.org', $cart->email );
		$this->assertSame( 'anna@example.com', $cart->account_email );

		$order = $this->order(
			[
				'customer_id' => $user_id,
				'currency'    => 'GBP',
			]
		);
		$order->update_meta_data( 'is_vat_exempt', 'yes' );
		$order->save();

		$placed = Reader::order( wc_get_order( $order->get_id() ) );

		$this->assertTrue( $placed->vat_exempt );
		$this->assertSame( 'GBP', $placed->currency );
		$this->assertSame( 'anna@example.com', $placed->account_email );
		$this->assertSame( '', Reader::order( $this->order() )->account_email, 'A guest has no account.' );
		$this->assertFalse( Reader::order( $this->order() )->vat_exempt );
	}

	/**
	 * The cart's clock starts with the first item, keeps that time as
	 * more go in, and stops when the cart is emptied.
	 *
	 * @return void
	 */
	public function test_the_clock_starts_with_the_first_item(): void {
		Clock::hooks();
		Clock::hooks();

		$product = $this->simple();

		WC()->cart->add_to_cart( $product->get_id() );
		$this->assertEqualsWithDelta( time(), Reader::cart()->started, 2 );

		WC()->session->set( Clock::KEY, time() - 600 );
		WC()->cart->add_to_cart( $this->simple()->get_id() );
		$this->assertSame( time() - 600, Reader::cart()->started, 'More items keep the first time.' );

		WC()->cart->empty_cart();
		$this->assertSame( 0, Reader::cart()->started );
		$this->assertSame( 1, has_action( 'woocommerce_add_to_cart', [ Clock::class, 'start' ] ) ? 1 : 0 );
	}

	/**
	 * The shopper's IP address as WooCommerce records it on an order, and
	 * its country as WooCommerce's geolocation answers, never asking an
	 * outside service.
	 *
	 * @return void
	 */
	public function test_the_ip_address_and_its_country(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.5';

		$asked   = [];
		$country = static function ( $found, $ip, $fallback, $api ) use ( &$asked ) {
			$asked[] = $api;

			return 'FR';
		};
		add_filter( 'woocommerce_geolocate_ip', $country, 10, 4 );

		$cart = Reader::cart();

		remove_filter( 'woocommerce_geolocate_ip', $country, 10 );
		unset( $_SERVER['REMOTE_ADDR'] );

		$this->assertSame( '203.0.113.5', $cart->ip );
		$this->assertSame( 'FR', $cart->ip_country );
		$this->assertSame( [ false ], $asked );
	}

	/**
	 * An order is read as its cart was: its items, addresses, coupons,
	 * shipping, payment, totals and IP address. An item whose product was
	 * deleted is left out.
	 *
	 * @return void
	 */
	public function test_an_order_is_read_as_its_cart_was(): void {
		$colour = $this->attribute( 'Colour', [ 'Red', 'Blue' ] );
		$shirt  = $this->simple( [ 'weight' => '0.2' ] );
		$gone   = $this->simple();
		$any    = $this->variation( [ 'attributes' => [ $this->listed( $colour ) ] ], [ 'attributes' => [ $colour['taxonomy'] => '' ] ] );

		$coupon = new WC_Coupon();
		$coupon->set_props(
			[
				'code'          => 'shipfree',
				'discount_type' => 'fixed_cart',
				'amount'        => 1,
				'free_shipping' => true,
			]
		);
		$coupon->save();

		$order = $this->order(
			[
				'status'              => 'processing',
				'customer_ip_address' => '198.51.100.4',
				'payment_method'      => 'bacs',
				'billing_first_name'  => 'Sam',
				'billing_last_name'   => 'Lee',
				'billing_country'     => 'GB',
				'billing_postcode'    => 'LS1 1AA',
				'shipping_country'    => 'IE',
				'shipping_city'       => 'Dublin',
				'shipping_address_1'  => '1 Main Street',
			],
			[ $shirt, $gone, $any ]
		);

		foreach ( $order->get_items() as $item ) {
			if ( $item->get_variation_id() === $any->get_id() ) {
				$item->update_meta_data( $colour['taxonomy'], 'blue' );
				$item->save();
			}
		}

		$shipping = new WC_Order_Item_Shipping();
		$shipping->set_props(
			[
				'method_id'   => 'flat_rate',
				'instance_id' => 3,
				'total'       => 4,
			]
		);
		$order->add_item( $shipping );

		$fee = new WC_Order_Item_Fee();
		$fee->set_props(
			[
				'name'  => 'Handling',
				'total' => 2,
			]
		);
		$order->add_item( $fee );
		$order->apply_coupon( $coupon );
		$order->calculate_totals( false );
		$order->save();

		$gone->delete( true );

		$read = Reader::order( wc_get_order( $order->get_id() ) );

		$this->assertSame( [ $shirt->get_id(), $any->get_parent_id(), $any->get_id() ], $read->product_ids() );
		$this->assertSame( [ $colour['terms']['blue'] ], $read->lines[1]->attribute_ids );
		$this->assertEqualsWithDelta( 0.2, $read->weight(), 0.0001 );
		$this->assertSame( [ 'shipfree' ], $read->coupons );
		$this->assertTrue( $read->free_shipping_coupon );
		$this->assertSame( [ 'flat_rate:3', 'flat_rate' ], $read->shipping_methods );
		$this->assertSame( 'bacs', $read->payment_method );
		$this->assertSame( 'guest@example.com', $read->email );
		$this->assertSame( '198.51.100.4', $read->ip );
		$this->assertSame( 'IE', $read->shipping->country );
		$this->assertSame( '1 Main Street', $read->shipping->street() );
		$this->assertSame( 'Sam', $read->billing->first_name );
		$this->assertEqualsWithDelta( 2.0, $read->fees(), 0.001 );
		$this->assertEqualsWithDelta( (float) $order->get_total(), $read->total, 0.001 );

		$args = Reader::order_args( $order );

		$this->assertSame( $order, $args['order'] );
		$this->assertSame( 'GB', $args['billing_country'] );
	}
}
