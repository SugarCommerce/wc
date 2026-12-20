<?php
/**
 * Tests for Form: what the shopper typed in the classic checkout, kept
 * on each refresh.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\WC\Cart\Form;
use SugarCommerce\WC\Cart\Reader;

/**
 * Tests for Form.
 */
final class FormTest extends TestCase {

	/**
	 * The classic checkout's refresh hands over the whole form; the email,
	 * names, company and phone are kept, so the snapshot reads them before
	 * the order is placed.
	 *
	 * @return void
	 */
	public function test_the_refresh_keeps_what_the_shopper_typed(): void {
		Form::hooks();
		Form::hooks();

		do_action( 'woocommerce_checkout_update_order_review', $this->posted() );

		$cart = Reader::cart();
		$this->assertSame( 'sam@example.com', $cart->email );
		$this->assertSame( 'Sam', $cart->billing->first_name );
		$this->assertSame( 'Lee', $cart->billing->last_name );
		$this->assertSame( 'Lee & Co', $cart->billing->company );
		$this->assertSame( '0113 000 0000', $cart->billing->phone );
		$this->assertSame( 1, has_action( 'woocommerce_checkout_update_order_review', [ Form::class, 'remember' ] ) ? 1 : 0 );
	}

	/**
	 * Shipping to the billing address, the parcel goes to the billing
	 * name; shipping elsewhere, to the name typed for it.
	 *
	 * @return void
	 */
	public function test_the_parcel_goes_to_the_name_on_it(): void {
		Form::remember( $this->posted() );
		$this->assertSame( 'Sam', WC()->customer->get_shipping_first_name() );
		$this->assertSame( 'Lee & Co', WC()->customer->get_shipping_company() );
		$this->assertSame( '0113 000 0000', WC()->customer->get_shipping_phone() );

		Form::remember(
			$this->posted(
				[
					'ship_to_different_address' => '1',
					'shipping_first_name'       => 'Alex',
					'shipping_last_name'        => 'Ray',
					'shipping_company'          => '',
				]
			)
		);
		$this->assertSame( 'Alex', WC()->customer->get_shipping_first_name() );
		$this->assertSame( 'Ray', WC()->customer->get_shipping_last_name() );
		$this->assertSame( '', WC()->customer->get_shipping_company() );
	}

	/**
	 * An email still being typed, or cleared, leaves no email; a field
	 * posted as a list, or a form that is not one, changes nothing.
	 *
	 * @return void
	 */
	public function test_only_a_whole_email_is_kept(): void {
		Form::remember( $this->posted() );

		Form::remember( $this->posted( [ 'billing_email' => 'sam@' ] ) );
		$this->assertSame( '', Reader::cart()->email );

		Form::remember( $this->posted() );
		Form::remember( 'billing_email[]=other@example.com&billing_first_name[]=Bo' );
		$this->assertSame( 'sam@example.com', Reader::cart()->email );
		$this->assertSame( 'Sam', WC()->customer->get_billing_first_name() );

		Form::remember( [ 'billing_email' => 'other@example.com' ] );
		$this->assertSame( 'sam@example.com', Reader::cart()->email );
	}

	/**
	 * Markup typed into a name is not kept as markup.
	 *
	 * @return void
	 */
	public function test_typed_markup_is_cleaned(): void {
		Form::remember( $this->posted( [ 'billing_first_name' => '<b>Sam</b>' ] ) );

		$this->assertSame( 'Sam', WC()->customer->get_billing_first_name() );
	}

	/**
	 * The form as the classic checkout posts it.
	 *
	 * @param array<string, string> $fields Fields to change.
	 *
	 * @return string
	 */
	private function posted( array $fields = [] ): string {
		return http_build_query(
			array_merge(
				[
					'billing_first_name' => 'Sam',
					'billing_last_name'  => 'Lee',
					'billing_company'    => 'Lee & Co',
					'billing_country'    => 'GB',
					'billing_address_1'  => '12 Park Row',
					'billing_phone'      => '0113 000 0000',
					'billing_email'      => 'sam@example.com',
					'payment_method'     => 'cod',
					'account_password'   => 'not-kept',
				],
				$fields
			)
		);
	}
}
