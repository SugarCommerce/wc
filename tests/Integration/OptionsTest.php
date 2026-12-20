<?php
/**
 * The lists a rule's value is picked from, as WooCommerce names things.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\WC\Conditions\Data\Options;
use WC_Coupon;
use WC_Shipping_Zone;

/**
 * Tests for Options.
 */
final class OptionsTest extends TestCase {

	/**
	 * States are searched by name and kept as `US:CA`; chosen ones come
	 * back by that value.
	 *
	 * @return void
	 */
	public function test_states_are_searched_and_found_again(): void {
		$found = $this->values( Options::states( 'califor', null ) );

		$this->assertContains( 'US:CA', $found );
		$this->assertSame( [ 'US:CA' ], $this->values( Options::states( null, [ 'US:CA', 'XX:NOPE' ] ) ), 'A state WooCommerce does not know is dropped.' );
	}

	/**
	 * Attribute values are labelled with their attribute.
	 *
	 * @return void
	 */
	public function test_attribute_values_name_their_attribute(): void {
		$colour = $this->attribute( 'Colour', [ 'Red', 'Blue' ] );
		$found  = Options::attributes( 'red', null );

		$this->assertSame( [ (string) $colour['terms']['red'] ], $this->values( $found ) );
		$this->assertSame( 'Colour: Red', $found[0]['label'] );
		$this->assertSame( [ (string) $colour['terms']['blue'] ], $this->values( Options::attributes( null, [ $colour['terms']['blue'] ] ) ) );
		$this->assertSame( [], Options::attributes( null, [] ) );
	}

	/**
	 * Products and coupons are searched; coupons by their code, lowercase
	 * as a cart holds them.
	 *
	 * @return void
	 */
	public function test_products_and_coupons_are_searched(): void {
		$product = $this->simple( [ 'name' => 'Walnut Desk' ] );
		$coupon  = new WC_Coupon();
		$coupon->set_code( 'SUMMER10' );
		$coupon->save();

		$this->assertSame( [ (string) $product->get_id() ], $this->values( Options::products( 'walnut', null ) ) );
		$this->assertSame( [ (string) $product->get_id() ], $this->values( Options::products( null, [ $product->get_id() ] ) ) );
		$this->assertSame( [ 'summer10' ], $this->values( Options::coupons( 'summ', null ) ) );
	}

	/**
	 * Shipping: zones with the "not covered" zone, every method by kind and
	 * each zone's own, classes with "No Shipping Class".
	 *
	 * @return void
	 */
	/**
	 * A saved id that is not one -- "-7", "7abc" -- names nothing. absint()
	 * read both as 7: a product or value nobody picked.
	 *
	 * @return void
	 */
	public function test_a_saved_id_that_is_not_one_names_nothing(): void {
		$id   = $this->simple()->get_id();
		$size = $this->attribute( 'Size', [ 'Small' ] );
		$term = $size['terms']['small'];

		$this->assertSame( [], Options::products( null, [ "-{$id}", "{$id}abc" ] ) );
		$this->assertSame( [], Options::attributes( null, [ "-{$term}", "{$term}abc" ] ) );
		$this->assertCount( 1, Options::attributes( null, [ (string) $term ] ), 'A real id still names its value.' );
	}

	public function test_shipping_zones_methods_and_classes(): void {
		$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( 'Europe' );
		$zone->add_location( 'FR', 'country' );
		$instance = $zone->add_shipping_method( 'flat_rate' );
		$zone->save();

		$zones   = $this->values( Options::shipping_zones() );
		$methods = $this->values( Options::shipping_methods() );

		$this->assertContains( (string) $zone->get_id(), $zones );
		$this->assertContains( '0', $zones );
		$this->assertContains( 'flat_rate', $methods );
		$this->assertContains( 'flat_rate:' . $instance, $methods );
		$this->assertContains( '0', $this->values( Options::shipping_classes() ) );
	}

	/**
	 * Order statuses without the `wc-` prefix and without the checkout
	 * draft; where an order came from; currencies; units.
	 *
	 * @return void
	 */
	public function test_order_and_unit_lists(): void {
		$statuses = $this->values( Options::order_statuses() );

		$this->assertContains( 'processing', $statuses );
		$this->assertNotContains( 'checkout-draft', $statuses );
		$this->assertNotContains( 'wc-processing', $statuses );
		$this->assertSame( [ 'checkout', 'store-api', 'admin', 'rest-api', 'subscription' ], $this->values( Options::created_via() ), 'Renewals while Subscriptions is active.' );
		$this->assertContains( 'GBP', $this->values( Options::currencies() ) );
		$this->assertSame( [ 'cm', 'm', 'in', 'ft' ], $this->values( Options::volume_units() ) );
		$this->assertSame( [ 'kg:5000', 'kg:4000', 'kg:6000', 'lb:139', 'lb:166' ], $this->values( Options::chargeable_units() ) );
		$this->assertSame( [ 'instock', 'outofstock', 'onbackorder' ], $this->values( Options::stock_statuses() ) );
		$this->assertContains( '', $this->values( Options::tax_classes() ) );
		$this->assertContains( 'variable', $this->values( Options::product_types() ) );
		$this->assertContains( 'GB', $this->values( Options::countries() ) );
	}

	/**
	 * The values of a list.
	 *
	 * @param array<int, array{value: string, label: string}> $options The list.
	 *
	 * @return string[]
	 */
	private function values( array $options ): array {
		return array_column( $options, 'value' );
	}
}
