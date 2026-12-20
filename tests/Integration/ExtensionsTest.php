<?php
/**
 * Tests for the extension conditions, read as each extension keeps its
 * data; the extensions themselves are stand-ins (tests/Stubs/stand-ins.php).
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\Conditions\Conditions as Engine;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\WC\Cart\Form;
use SugarCommerce\WC\Cart\Line;
use SugarCommerce\WC\Cart\Reader;
use SugarCommerce\WC\Cart\Scope;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Conditions;
use SugarCommerce\WC\Conditions\Data\ItemPicks;
use SugarCommerce\WC\Extensions\Vendors;
use SugarCommerce\WC\Tests\Stubs\Answers;
use WC_Order_Item_Product;
use WC_Subscription;

/**
 * Tests for the extension conditions.
 */
final class ExtensionsTest extends TestCase {

	/**
	 * The set the tests judge with.
	 */
	private const string SET = 'wc_extensions_test';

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
	 * A cart's subscriptions: what they are and what paying for them is,
	 * and a cart working out a future payment.
	 *
	 * @return void
	 */
	public function test_subscriptions_in_the_cart(): void {
		$monthly = $this->simple();
		$monthly->update_meta_data( '_subscription_period', 'month' );
		$monthly->update_meta_data( '_subscription_trial_length', '7' );
		$monthly->update_meta_data( '_subscription_sign_up_fee', '5' );
		$monthly->save();

		$yearly = $this->simple();
		$yearly->update_meta_data( '_subscription_period', 'year' );
		$yearly->save();

		WC()->cart->add_to_cart( $this->simple()->get_id() );
		WC()->cart->add_to_cart( $monthly->get_id() );
		WC()->cart->add_to_cart( $yearly->get_id(), 1, 0, [], [ 'subscription_renewal' => [ 'subscription_id' => 9 ] ] );

		$cart = Reader::cart();

		[ $plain, $new, $renewal ] = array_values( $cart->lines );

		$this->assertFalse( $plain->subscription );
		$this->assertTrue( $new->subscription && $new->subscription_trial && $new->subscription_sign_up_fee );
		$this->assertSame( 'renewal', $renewal->subscription_kind );

		$this->assertTrue( $this->judged( $cart, 'wc_subscriptions_in_cart', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_subscriptions_period', 'all', [ 'month', 'year' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_subscriptions_trial', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_subscriptions_sign_up_fee', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_subscriptions_payment', 'all', [ 'new', 'renewal' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_subscriptions_future', 'no', null ) );

		$future                     = clone WC()->cart;
		$future->recurring_cart_key = '2027_01_20_monthly';

		$this->assertTrue( $this->judged( Reader::cart( $future ), 'wc_subscriptions_future', 'yes', null ) );
	}

	/**
	 * A shopper's active subscriptions, and none for a guest -- even with
	 * someone signed in, which Subscriptions would read for 0.
	 *
	 * @return void
	 */
	public function test_a_shoppers_active_subscriptions(): void {
		$user_id = self::factory()->user->create();
		$kept    = $this->simple();
		$paused  = $this->simple();

		Answers::$subscriptions[ $user_id ] = [
			$this->subscription( 'active', $kept->get_id() ),
			$this->subscription( 'on-hold', $paused->get_id() ),
		];

		$member = new Snapshot( [ new Line() ], user_id: $user_id );
		$guest  = new Snapshot( [ new Line() ] );

		$this->assertTrue( $this->judged( $member, 'wc_subscriptions_active', '==', 1 ) );
		$this->assertTrue( $this->judged( $member, 'wc_subscriptions_subscribed_to', 'any', [ (string) $kept->get_id() ] ) );
		$this->assertTrue( $this->judged( $member, 'wc_subscriptions_subscribed_to', 'none', [ (string) $paused->get_id() ] ), 'On hold is not active.' );

		wp_set_current_user( $user_id );

		$this->assertTrue( $this->judged( $guest, 'wc_subscriptions_active', '==', 0 ), 'A guest is never read as whoever is signed in.' );
	}

	/**
	 * What an order is to its subscription.
	 *
	 * @return void
	 */
	public function test_a_subscription_order(): void {
		$renewal  = $this->order();
		$ordinary = $this->order();

		Answers::$order_kinds[ $renewal->get_id() ] = [ 'renewal' ];

		$this->assertTrue( Engine::matches( self::SET, $this->rule( 'wc_order_subscription', 'any', [ 'renewal' ] ), Reader::order_args( $renewal ) ) );
		$this->assertTrue( Engine::matches( self::SET, $this->rule( 'wc_order_subscription', 'none', [ 'renewal', 'parent' ] ), Reader::order_args( $ordinary ) ) );
	}

	/**
	 * A VAT number given in the block checkout, in the classic one, and
	 * on an order.
	 *
	 * @return void
	 */
	public function test_a_vat_number(): void {
		$this->assertTrue( $this->judged( Reader::cart(), 'wc_eu_vat_number_given', 'no', null ) );

		WC()->session->set( 'vat_number', 'DE123456789' );
		$this->assertTrue( $this->judged( Reader::cart(), 'wc_eu_vat_number_given', 'yes', null ), 'The block checkout\'s.' );

		WC()->session->set( 'vat_number', null );
		Form::remember( 'billing_country=FR&billing_vat_number=FR12345678901' );
		$this->assertSame( 'FR12345678901', Reader::cart()->vat_number, 'The classic checkout\'s.' );

		Form::remember( 'billing_country=FR&billing_vat_number=&shipping_vat_number=IE1234567T&ship_to_different_address=1' );
		$this->assertSame( 'IE1234567T', Reader::cart()->vat_number, 'Shipping elsewhere: the shipping one.' );

		Form::remember( 'billing_country=FR&billing_vat_number=' );
		$this->assertSame( '', Reader::cart()->vat_number, 'Cleared.' );

		$order = $this->order();
		$order->update_meta_data( '_billing_vat_number', 'NL123456789B01' );
		$order->save();

		$this->assertSame( 'NL123456789B01', Reader::order( $order )->vat_number );
	}

	/**
	 * Points: the shopper's balance, none for a guest, and what paying
	 * with points takes off.
	 *
	 * @return void
	 */
	public function test_points(): void {
		$user_id = self::factory()->user->create();

		Answers::$points[ $user_id ] = 500;

		$this->assertTrue( $this->judged( new Snapshot( [ new Line() ], user_id: $user_id ), 'wc_points_balance', '>=', 500 ) );
		$this->assertTrue( $this->judged( new Snapshot( [ new Line() ] ), 'wc_points_balance', '==', 0 ) );

		$paying = new Snapshot( [ new Line() ], tax_inclusive: true, points_redeemed: 5, points_redeemed_tax: 1 );

		$this->assertTrue( $this->judged( $paying, 'wc_points_redeemed', '==', 6 ) );
	}

	/**
	 * The add-ons chosen, in a cart and on an order.
	 *
	 * @return void
	 */
	public function test_addons(): void {
		$product = $this->simple();

		WC()->cart->add_to_cart(
			$product->get_id(),
			1,
			0,
			[],
			[
				'addons' => [
					[
						'name'  => 'Gift wrap',
						'value' => 'Yes',
						'price' => 2,
					],
				],
			]
		);

		$cart = Reader::cart();

		$this->assertTrue( $this->judged( $cart, 'wc_addons_chosen', 'any_exact', [ 'Gift wrap' ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_addons_chosen', 'none_exact', [ 'Engraving' ] ) );
		$this->assertTrue( Scope::of( [ 'status:has_addons' ] )->matches( $cart->lines[ array_key_first( $cart->lines ) ] ) );

		$order = $this->order( [], [ $product ] );

		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product ) {
				$item->add_meta_data( '_pao_ids', [ [ 'key' => 'Engraving', 'value' => 'AB' ] ] );
				$item->save();
			}
		}

		$this->assertSame( [ 'Engraving' ], Reader::order( wc_get_order( $order->get_id() ) )->addons() );
	}

	/**
	 * Sellers: who sells what is in the cart, how many, the shop's own
	 * items, and spend per seller as an items rule.
	 *
	 * @return void
	 */
	public function test_sellers(): void {
		$anna = self::factory()->term->create(
			[
				'taxonomy' => Vendors::TAXONOMY,
				'name'     => 'Anna\'s Prints',
			]
		);
		$ben  = self::factory()->term->create( [ 'taxonomy' => Vendors::TAXONOMY ] );

		$print = $this->simple( [ 'regular_price' => '30' ] );
		$mug   = $this->simple( [ 'regular_price' => '12' ] );
		$own   = $this->simple( [ 'regular_price' => '5' ] );
		wp_set_object_terms( $print->get_id(), [ $anna ], Vendors::TAXONOMY );
		wp_set_object_terms( $mug->get_id(), [ $ben ], Vendors::TAXONOMY );

		WC()->cart->add_to_cart( $print->get_id(), 2 );
		WC()->cart->add_to_cart( $mug->get_id() );
		WC()->cart->add_to_cart( $own->get_id() );
		WC()->cart->calculate_totals();

		$cart = Reader::cart();

		$this->assertTrue( $this->judged( $cart, 'wc_vendors_sellers', 'all', [ (string) $anna, (string) $ben ] ) );
		$this->assertTrue( $this->judged( $cart, 'wc_vendors_count', '==', 2 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_vendors_shop_items', 'yes', null ) );
		$this->assertEqualsWithDelta( 60.0, $cart->within( Scope::of( [ "vendor:{$anna}" ] ) )->subtotal(), 0.001 );

		$labels = array_column( ItemPicks::options( null, [ "vendor:{$anna}", 'status:subscription', 'status:has_addons' ] ), 'label', 'value' );

		$this->assertSame( 'Seller: Anna\'s Prints', $labels[ "vendor:{$anna}" ] );
		$this->assertSame( 'Subscriptions', $labels['status:subscription'] );
		$this->assertSame( 'With Add-Ons', $labels['status:has_addons'] );
	}

	/**
	 * A subscription, unsaved, with one product.
	 *
	 * @param string $status     Its status.
	 * @param int    $product_id The product.
	 *
	 * @return WC_Subscription
	 */
	private function subscription( string $status, int $product_id ): WC_Subscription {
		$subscription = new WC_Subscription();
		$subscription->set_status( $status );

		$item = new WC_Order_Item_Product();
		$item->set_product_id( $product_id );
		$subscription->add_item( $item );

		return $subscription;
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
		return Engine::matches( self::SET, $this->rule( $condition, $operator, $value ), $cart->args() );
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
	private function rule( string $condition, string $operator, mixed $value ): array {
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
