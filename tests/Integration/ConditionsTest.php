<?php
/**
 * The conditions, judged by sugarcommerce/conditions as a plugin judges them.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\Conditions\Conditions as Engine;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\WC\Cart\Address;
use SugarCommerce\WC\Cart\Line;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Conditions;
use WC_Shipping_Zone;

/**
 * Tests for the condition sets.
 */
final class ConditionsTest extends TestCase {

	/**
	 * The set the tests judge with: every condition, and a rule that cannot
	 * read its value fails, as a set that moves money registers.
	 *
	 * @since 1.0.0
	 */
	private const string SET = 'sugarcommerce_wc_tests';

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
	 * Every condition is whole, and waits for what it reads: the cart, the
	 * shopper's email, the order or the product.
	 *
	 * @return void
	 */
	public function test_every_condition_is_whole_and_names_what_it_reads(): void {
		$conditions = Conditions::get_all();
		$reads      = [
			'wc_cart_'     => 'cart',
			'wc_items_'    => 'cart',
			'wc_subscriptions_' => 'cart',
			'wc_eu_vat_'   => 'cart',
			'wc_points_'   => 'cart',
			'wc_addons_'   => 'cart',
			'wc_vendors_'  => 'cart',
			'wc_bundles_'  => 'cart',
			'wc_gift_cards_' => 'cart',
			'wc_memberships_' => 'user_id',
			'wc_shipping_' => 'cart',
			'wc_billing_'  => 'cart',
			'wc_checkout_' => 'cart',
			'wc_customer_' => 'email',
			'wc_order_'    => 'order',
			'wc_product'   => 'product',
		];

		$this->assertNotEmpty( $conditions );

		foreach ( $conditions as $id => $condition ) {
			$prefix = array_key_first( array_filter( $reads, static fn( string $arg, string $prefix ): bool => str_starts_with( $id, $prefix ), ARRAY_FILTER_USE_BOTH ) );

			$this->assertNotNull( $prefix, $id );
			$this->assertNotEmpty( $condition['label'], $id );
			$this->assertNotEmpty( $condition['group'], $id );
			$this->assertNotEmpty( $condition['description'], $id );
			$this->assertIsCallable( $condition['compare_value'], $id );
			$this->assertSame( $reads[ $prefix ], $condition['required_args'][0] ?? null, $id );
		}

		foreach ( [ 'cart', 'items', 'shipping', 'billing', 'checkout', 'customer', 'order', 'product', 'subscriptions', 'eu_vat', 'points', 'addons', 'vendors', 'bundles', 'gift_cards', 'memberships' ] as $group ) {
			$this->assertNotEmpty( Conditions::get_by_category( $group ), $group );
		}

		$this->assertSame( [], Conditions::get_by_category( 'nothing' ) );
	}

	/**
	 * Without a cart a rule is not judged at all: it waits.
	 *
	 * @return void
	 */
	public function test_without_a_cart_a_rule_waits(): void {
		$this->assertNull( Engine::verdict( self::SET, $this->rule_groups( 'wc_cart_quantity', '>', 0 ), [] ) );
	}

	/**
	 * Weight in the unit the rule was written in.
	 *
	 * @return void
	 */
	public function test_weight_is_compared_in_the_rule_s_unit(): void {
		$cart = new Snapshot( [ new Line( quantity: 3, weight: 0.5 ) ] );

		$this->assertTrue( $this->judged( $cart, 'wc_cart_weight', '>=', [ 'number' => 1500, 'unit' => 'g' ] ) );
		$this->assertFalse( $this->judged( $cart, 'wc_cart_weight', '<', [ 'number' => 1, 'unit' => 'kg' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_longest_side', '==', [ 'number' => 0, 'unit' => 'cm' ] ) );
	}

	/**
	 * A money condition's field steps by the shop's smallest amount, so a
	 * shop in dinars can write 12.345 and a shop in yen writes whole yen;
	 * sizes and shares keep their hundredths.
	 *
	 * @return void
	 */
	public function test_money_fields_step_by_the_shops_decimals(): void {
		$step = static fn( string $id ): float => (float) Conditions::get_all()[ $id ]['step'];

		update_option( 'woocommerce_price_num_decimals', 3 );

		$this->assertSame( 0.001, $step( 'wc_cart_subtotal' ) );
		$this->assertSame( 0.001, $step( 'wc_customer_average_order' ) );
		$this->assertSame( 0.001, $step( 'wc_product_price' ) );
		$this->assertSame( 0.01, $step( 'wc_cart_longest_side' ) );

		update_option( 'woocommerce_price_num_decimals', 0 );

		$this->assertSame( 1.0, $step( 'wc_cart_subtotal' ) );
	}

	/**
	 * Postcodes are matched as shipping zones match them: wildcards and
	 * ranges, spaces and case ignored.
	 *
	 * @return void
	 */
	public function test_postcodes_match_as_shipping_zones_match_them(): void {
		$london = $this->going_to( new Address( 'GB', '', 'sw1a 1aa', 'London' ) );
		$zip    = $this->going_to( new Address( 'US', 'CA', '90250', 'Hawthorne' ) );

		$this->assertTrue( $this->judged( $london, 'wc_shipping_postcode', 'any_exact', [ 'E1*', 'SW1*' ] ) );
		$this->assertFalse( $this->judged( $london, 'wc_shipping_postcode', 'none_exact', [ 'SW1*' ] ) );
		$this->assertTrue( $this->judged( $london, 'wc_shipping_postcode', 'none_exact', [ 'E1*' ] ) );
		$this->assertTrue( $this->judged( $zip, 'wc_shipping_postcode', 'any_exact', [ '90210...90299' ] ) );
		$this->assertFalse( $this->judged( $zip, 'wc_shipping_postcode', 'any_exact', [ '90300...90399' ] ) );

		// A range typed with the one-character ellipsis, as a phone or a
		// word processor writes "...": WooCommerce's zones read it as "...".
		$this->assertTrue( $this->judged( $zip, 'wc_shipping_postcode', 'any_exact', [ "90210\u{2026}90299" ] ) );
		$this->assertFalse( $this->judged( $zip, 'wc_shipping_postcode', 'any_exact', [ "90300\u{2026}90399" ] ) );
	}

	/**
	 * An address with nothing to read fails a rule about it, whichever way
	 * the rule is put: it never applies on a value it could not read.
	 *
	 * @return void
	 */
	public function test_a_missing_address_fails_either_way(): void {
		$nowhere = new Snapshot( [ new Line() ] );

		$this->assertFalse( $this->judged( $nowhere, 'wc_shipping_postcode', 'none_exact', [ 'SW1*' ] ) );
		$this->assertFalse( $this->judged( $nowhere, 'wc_shipping_country', 'none', [ 'GB' ] ) );
		$this->assertFalse( $this->judged( $nowhere, 'wc_billing_state', 'none', [ 'US:CA' ] ) );
	}

	/**
	 * Country, state and city.
	 *
	 * @return void
	 */
	public function test_countries_states_and_cities(): void {
		$cart = $this->going_to( new Address( 'US', 'CA', '90210', 'Beverly Hills' ) );

		$this->assertTrue( $this->judged( $cart, 'wc_shipping_country', 'any', [ 'US', 'CA' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_shipping_state', 'any', [ 'US:CA' ] ) );
		$this->assertFalse( $this->judged( $cart, 'wc_shipping_state', 'any', [ 'US:NY' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_shipping_city', 'any_exact', [ 'Beverly Hills' ] ) );
	}

	/**
	 * The zone is the one WooCommerce picks for the address.
	 *
	 * @return void
	 */
	public function test_the_zone_is_the_one_woocommerce_picks(): void {
		$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( 'United Kingdom' );
		$zone->add_location( 'GB', 'country' );
		$zone->save();

		$uk     = $this->going_to( new Address( 'GB', '', 'SW1A 1AA' ) );
		$france = $this->going_to( new Address( 'FR', '', '75001' ) );

		$this->assertTrue( $this->judged( $uk, 'wc_shipping_zone', 'any', [ (string) $zone->get_id() ] ) );
		$this->assertTrue( $this->judged( $france, 'wc_shipping_zone', 'any', [ '0' ] ) );
		$this->assertFalse( $this->judged( $france, 'wc_shipping_zone', 'any', [ (string) $zone->get_id() ] ) );
	}

	/**
	 * A payment method not yet chosen fails a rule about it; a chosen one
	 * is matched.
	 *
	 * @return void
	 */
	public function test_the_payment_method_once_chosen(): void {
		$undecided = new Snapshot( [ new Line() ] );
		$chosen    = new Snapshot( [ new Line() ], payment_method: 'cod' );

		$this->assertFalse( $this->judged( $undecided, 'wc_checkout_payment_method', 'none', [ 'cod' ] ) );
		$this->assertTrue( $this->judged( $chosen, 'wc_checkout_payment_method', 'any', [ 'cod', 'bacs' ] ) );
		$this->assertFalse( $this->judged( $chosen, 'wc_checkout_payment_method', 'none', [ 'cod' ] ) );
	}

	/**
	 * Shipping is matched by its kind or by one zone's method.
	 *
	 * @return void
	 */
	public function test_shipping_by_its_kind_or_one_zone_s_method(): void {
		$cart = new Snapshot( [ new Line() ], shipping_methods: [ 'flat_rate:3', 'flat_rate' ] );

		$this->assertTrue( $this->judged( $cart, 'wc_checkout_shipping_method', 'any', [ 'flat_rate' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_checkout_shipping_method', 'any', [ 'flat_rate:3' ] ) );
		$this->assertFalse( $this->judged( $cart, 'wc_checkout_shipping_method', 'any', [ 'flat_rate:4', 'free_shipping' ] ) );
	}

	/**
	 * Items: products, categories, classes, types and coupons.
	 *
	 * @return void
	 */
	public function test_what_is_in_the_cart(): void {
		$cart = new Snapshot(
			[
				new Line( product_id: 5, variation_id: 6, category_ids: [ 11 ], tag_ids: [ 21 ], type: 'variable', shipping_class_id: 31 ),
				new Line( product_id: 8, category_ids: [ 12 ], on_sale: true, needs_shipping: false ),
			],
			coupons: [ 'save5' ]
		);

		$this->assertTrue( $this->judged( $cart, 'wc_cart_products', 'any', [ '6' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_products', 'all', [ '5', '8' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_categories', 'all', [ '11', '12' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_tags', 'none', [ '22' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_shipping_classes', 'any', [ '31' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_product_types', 'any', [ 'variable' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_coupons', 'any', [ 'save5' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_has_coupon', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_has_sale_items', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_has_backorders', 'no', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_needs_shipping', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_distinct_products', '==', 2 ) );
	}

	/**
	 * The money: totals, discounts, shipping, fees and tax, with tax when
	 * the cart shows prices with tax.
	 *
	 * @return void
	 */
	public function test_the_money(): void {
		$lines = [ new Line( subtotal: 100, subtotal_tax: 20, total: 90, total_tax: 18 ) ];
		$money = [
			'total'          => 125.0,
			'discount_total' => 10.0,
			'discount_tax'   => 2.0,
			'shipping_total' => 5.0,
			'shipping_tax'   => 1.0,
			'fee_total'      => 2.5,
			'fee_tax'        => 0.5,
			'tax_total'      => 19.5,
		];
		$net   = new Snapshot( $lines, ...$money );
		$gross = new Snapshot( $lines, true, ...$money );

		$this->assertTrue( $this->judged( $net, 'wc_cart_subtotal', '==', 100 ) );
		$this->assertTrue( $this->judged( $gross, 'wc_cart_subtotal', '==', 120 ) );
		$this->assertTrue( $this->judged( $gross, 'wc_cart_net', '==', 108 ) );
		$this->assertTrue( $this->judged( $net, 'wc_cart_total', '==', 125 ) );
		$this->assertTrue( $this->judged( $net, 'wc_cart_discount', '==', 10 ) );
		$this->assertTrue( $this->judged( $gross, 'wc_cart_discount', '==', 12 ) );
		$this->assertTrue( $this->judged( $gross, 'wc_cart_shipping_cost', '==', 6 ) );
		$this->assertTrue( $this->judged( $net, 'wc_cart_fees', '==', 2.5 ) );
		$this->assertTrue( $this->judged( $gross, 'wc_cart_fees', '==', 3 ) );
		$this->assertTrue( $this->judged( $net, 'wc_cart_tax', '==', 19.5 ) );
	}

	/**
	 * Sizes as carriers measure them: the sides of the biggest item, sorted,
	 * so a box fit is three rules; length plus girth; the heaviest item; the
	 * chargeable weight; the volume.
	 *
	 * @return void
	 */
	public function test_sizes_as_carriers_measure_them(): void {
		// 10 × 40 × 20 cm, entered any way round, and 30 × 5 × 5 cm.
		$cart = new Snapshot(
			[
				new Line( quantity: 2, weight: 1.5, length: 10, width: 40, height: 20 ),
				new Line( weight: 4, length: 30, width: 5, height: 5 ),
			]
		);

		$this->assertTrue( $this->judged( $cart, 'wc_cart_longest_side', '==', [ 'number' => 40, 'unit' => 'cm' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_middle_side', '==', [ 'number' => 20, 'unit' => 'cm' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_shortest_side', '==', [ 'number' => 10, 'unit' => 'cm' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_shortest_side', '<=', [ 'number' => 100, 'unit' => 'mm' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_length_and_girth', '==', [ 'number' => 100, 'unit' => 'cm' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_heaviest_item', '==', [ 'number' => 4000, 'unit' => 'g' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_volume', '==', [ 'number' => 16750, 'unit' => 'cm' ] ) );

		// 7 kg of goods in 16,750 cm³: 3.35 kg by size at 5000, so the
		// weight is charged; a light, bulky parcel is charged by its size.
		$this->assertTrue( $this->judged( $cart, 'wc_cart_chargeable_weight', '==', [ 'number' => 7, 'unit' => 'kg:5000' ] ) );

		$bulky = new Snapshot( [ new Line( weight: 0.5, length: 50, width: 40, height: 30 ) ] );

		$this->assertTrue( $this->judged( $bulky, 'wc_cart_chargeable_weight', '==', [ 'number' => 12, 'unit' => 'kg:5000' ] ) );
		$this->assertTrue( $this->judged( $bulky, 'wc_cart_chargeable_weight', '==', [ 'number' => 10, 'unit' => 'kg:6000' ] ) );
		$this->assertTrue( $this->judged( $bulky, 'wc_cart_chargeable_weight', '>', [ 'number' => 26, 'unit' => 'lb:139' ] ) );
	}

	/**
	 * A product without a weight or a size shows, if it has to be shipped.
	 *
	 * @return void
	 */
	public function test_items_missing_a_weight_or_size(): void {
		$whole   = new Snapshot( [ new Line( weight: 1, length: 1, width: 1, height: 1 ) ] );
		$unsized = new Snapshot( [ new Line( weight: 1, length: 1 ), new Line( needs_shipping: false ) ] );

		$this->assertTrue( $this->judged( $whole, 'wc_cart_missing_weight', 'no', null ) );
		$this->assertTrue( $this->judged( $whole, 'wc_cart_missing_size', 'no', null ) );
		$this->assertTrue( $this->judged( $unsized, 'wc_cart_missing_weight', 'no', null ), 'A line not shipped needs no weight.' );
		$this->assertTrue( $this->judged( $unsized, 'wc_cart_missing_size', 'yes', null ) );
	}

	/**
	 * Brands, attribute values, a free shipping coupon, virtual items and
	 * downloads.
	 *
	 * @return void
	 */
	public function test_brands_attributes_and_kinds_of_item(): void {
		$cart = new Snapshot(
			[
				new Line( brand_ids: [ 41 ], attribute_ids: [ 51, 52 ], virtual: true ),
				new Line( downloadable: true ),
			],
			free_shipping_coupon: true
		);

		$this->assertTrue( $this->judged( $cart, 'wc_cart_brands', 'any', [ '41' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_attributes', 'all', [ '51', '52' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_free_shipping_coupon', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_has_virtual', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_has_downloads', 'yes', null ) );
	}

	/**
	 * The address checks: a PO box, a different shipping address, a
	 * company, a door number, and the name against the email.
	 *
	 * @return void
	 */
	public function test_the_address_checks(): void {
		$billing = new Address( 'GB', '', 'LS1 1AA', 'Leeds', '12 Park Row', '', 'Test', 'test', 'Acme Ltd' );
		$box     = new Address( 'GB', '', 'LS1 1AA', 'Leeds', 'PO Box 99' );
		$cart    = new Snapshot( [ new Line() ], shipping: $box, billing: $billing, email: 'xk29@example.com' );
		$same    = new Snapshot( [ new Line() ], shipping: new Address( 'gb', '', 'ls11aa', 'LEEDS', '12 Park Row', '', 'Someone' ), billing: $billing );

		$this->assertTrue( $this->judged( $cart, 'wc_shipping_po_box', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_billing_po_box', 'no', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_shipping_differs_from_billing', 'yes', null ) );
		$this->assertTrue( $this->judged( $same, 'wc_shipping_differs_from_billing', 'no', null ), 'Case, spaces and names aside, the same place.' );
		$this->assertTrue( $this->judged( $cart, 'wc_billing_has_company', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_billing_has_street_number', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_billing_names_identical', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_billing_name_matches_email', 'no', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_billing_postcode', 'any_exact', [ 'LS1*' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_billing_city', 'any_exact', [ 'Leeds' ] ) );
		$this->assertNull( Engine::verdict( self::SET, $this->rule_groups( 'wc_billing_name_matches_email', 'no', null ), $same->args() ), 'Without an email it waits.' );
		$this->assertFalse( $this->judged( new Snapshot( [ new Line() ] ), 'wc_shipping_po_box', 'no', null ), 'No street, no answer.' );
	}

	/**
	 * How long since the first item went in, in the rule's unit; a cart
	 * with no start time is not judged.
	 *
	 * @return void
	 */
	public function test_the_time_since_the_first_item(): void {
		$quick  = new Snapshot( [ new Line() ], started: time() - 20 );
		$slow   = new Snapshot( [ new Line() ], started: time() - 3 * HOUR_IN_SECONDS );
		$before = new Snapshot( [ new Line() ] );

		$this->assertTrue( $this->judged( $quick, 'wc_checkout_cart_age', '<', [ 'number' => 1, 'unit' => 'minute' ] ) );
		$this->assertTrue( $this->judged( $slow, 'wc_checkout_cart_age', '>=', [ 'number' => 3, 'unit' => 'hour' ] ) );
		$this->assertFalse( $this->judged( $before, 'wc_checkout_cart_age', '>=', [ 'number' => 0, 'unit' => 'minute' ] ) );
	}

	/**
	 * Shipping not yet chosen is not judged while there is something to
	 * ship; with nothing to ship there is no shipping, and that is known.
	 *
	 * @return void
	 */
	public function test_shipping_not_yet_chosen(): void {
		$waiting = new Snapshot( [ new Line() ] );
		$virtual = new Snapshot( [ new Line( needs_shipping: false ) ] );

		$this->assertFalse( $this->judged( $waiting, 'wc_checkout_shipping_method', 'none', [ 'local_pickup' ] ) );
		$this->assertTrue( $this->judged( $virtual, 'wc_checkout_shipping_method', 'none', [ 'local_pickup' ] ) );
	}

	/**
	 * Continents and regions: the shop's own country and state, the EU and
	 * the EU VAT area, which adds Monaco.
	 *
	 * @return void
	 */
	public function test_continents_and_regions(): void {
		update_option( 'woocommerce_default_country', 'US:CA' );

		$france    = $this->going_to( new Address( 'FR' ) );
		$monaco    = $this->going_to( new Address( 'MC' ) );
		$texas     = $this->going_to( new Address( 'US', 'TX' ) );
		$home      = $this->going_to( new Address( 'US', 'CA' ) );
		$no_where  = new Snapshot( [ new Line() ] );

		$this->assertTrue( $this->judged( $france, 'wc_shipping_continent', 'any', [ 'EU' ] ) );
		$this->assertTrue( $this->judged( $texas, 'wc_billing_continent', 'any', [ 'NA' ] ) );
		$this->assertTrue( $this->judged( $france, 'wc_shipping_region', 'any', [ 'eu' ] ) );
		$this->assertTrue( $this->judged( $monaco, 'wc_shipping_region', 'none', [ 'eu' ] ) );
		$this->assertTrue( $this->judged( $monaco, 'wc_shipping_region', 'any', [ 'eu_vat' ] ) );
		$this->assertTrue( $this->judged( $texas, 'wc_shipping_region', 'any', [ 'base_country' ] ) );
		$this->assertTrue( $this->judged( $texas, 'wc_shipping_region', 'none', [ 'base_state' ] ) );
		$this->assertTrue( $this->judged( $home, 'wc_shipping_region', 'any', [ 'base_state' ] ) );
		$this->assertFalse( $this->judged( $no_where, 'wc_shipping_region', 'none', [ 'eu' ] ), 'No country yet: not judged either way.' );
	}

	/**
	 * The most of one item, the dearest item, coupon codes matched as
	 * written, tax exemption and the currency.
	 *
	 * @return void
	 */
	public function test_items_codes_tax_and_currency(): void {
		$cart = new Snapshot(
			[
				new Line( quantity: 10, subtotal: 50, subtotal_tax: 10 ),
				new Line( quantity: 2, subtotal: 300, subtotal_tax: 60 ),
			],
			tax_inclusive: true,
			coupons: [ 'staff-anna', 'summer' ],
			vat_exempt: true,
			currency: 'EUR'
		);

		$this->assertTrue( $this->judged( $cart, 'wc_cart_largest_quantity', '==', 10 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_dearest_item', '==', 180 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_coupon_codes', 'any_starts', [ 'STAFF' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_coupon_codes', 'none_starts', [ 'VIP' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_checkout_vat_exempt', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_checkout_currency', 'any', [ 'EUR' ] ) );
		$this->assertFalse( $this->judged( new Snapshot( [ new Line() ] ), 'wc_checkout_currency', 'none', [ 'EUR' ] ), 'No currency known.' );
	}

	/**
	 * The email typed and the account's own: only a signed-in account
	 * has one, and a guest's matches nothing.
	 *
	 * @return void
	 */
	public function test_the_email_typed_and_the_accounts(): void {
		$member = new Snapshot( [ new Line() ], email: 'typed@staff.example', user_id: 7, account_email: 'anna@staff.example' );
		$guest  = new Snapshot( [ new Line() ], email: 'boss@staff.example' );

		$this->assertTrue( $this->judged( $guest, 'wc_customer_email', 'email_match', [ '@staff.example' ] ) );
		$this->assertTrue( $this->judged( $member, 'wc_customer_account_email', 'email_match', [ '@staff.example' ] ) );
		$this->assertFalse( $this->judged( $guest, 'wc_customer_account_email', 'email_match', [ '@staff.example' ] ), 'Typing an address is not signing in.' );
		$this->assertTrue( $this->judged( $guest, 'wc_customer_account_email', 'email_not_match', [ '@staff.example' ] ) );
	}

	/**
	 * A cart going somewhere.
	 *
	 * @param Address $address Where.
	 *
	 * @return Snapshot
	 */
	private function going_to( Address $address ): Snapshot {
		return new Snapshot( [ new Line() ], shipping: $address, billing: $address );
	}

	/**
	 * Whether one rule matches a cart.
	 *
	 * @param Snapshot $cart      The cart.
	 * @param string   $condition The condition.
	 * @param string   $operator  The operator.
	 * @param mixed    $value     The rule's value.
	 *
	 * @return bool
	 */
	private function judged( Snapshot $cart, string $condition, string $operator, mixed $value ): bool {
		return Engine::matches( self::SET, $this->rule_groups( $condition, $operator, $value ), $cart->args() );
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
	private function rule_groups( string $condition, string $operator, mixed $value ): array {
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
