<?php
/**
 * Form
 *
 * @package     SugarCommerce\WC\Cart
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Cart;

use WC_Customer;

/**
 * What the shopper typed in the classic checkout, kept on each refresh.
 *
 * The classic checkout's refresh saves only the address. The email, the
 * names, the company and the phone wait until the order is placed, so a
 * rule on any of them has no answer while the shopper can still see what
 * it does. This keeps them in WooCommerce's session as each refresh
 * arrives, as the block checkout does when they are typed.
 *
 * @since 1.0.0
 */
final class Form {

	/**
	 * The fields kept, beside the address WooCommerce keeps itself.
	 *
	 * @since 1.0.0
	 */
	public const array FIELDS = [
		'billing_email',
		'billing_first_name',
		'billing_last_name',
		'billing_company',
		'billing_phone',
		'shipping_first_name',
		'shipping_last_name',
		'shipping_company',
		'shipping_phone',
	];

	/**
	 * Keep what was typed on each classic checkout refresh.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function hooks(): void {
		if ( false === has_action( 'woocommerce_checkout_update_order_review', [ self::class, 'remember' ] ) ) {
			add_action( 'woocommerce_checkout_update_order_review', [ self::class, 'remember' ] );
		}
	}

	/**
	 * Keep the fields of the posted checkout form. Shipping to the billing
	 * address, the shipping name, company and phone are the billing ones,
	 * as WooCommerce makes them when the order is placed.
	 *
	 * @param mixed $posted The form, as the checkout posts it.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function remember( mixed $posted ): void {
		if ( ! is_string( $posted ) || ! WC()->customer instanceof WC_Customer ) {
			return;
		}

		parse_str( $posted, $form );

		$props = [];

		foreach ( self::FIELDS as $field ) {
			$from = str_starts_with( $field, 'shipping_' ) && empty( $form['ship_to_different_address'] )
				? 'billing_' . substr( $field, 9 )
				: $field;

			if ( isset( $form[ $from ] ) && is_string( $form[ $from ] ) ) {
				$props[ $field ] = 'billing_email' === $field ? sanitize_email( $form[ $from ] ) : wc_clean( $form[ $from ] );
			}
		}

		WC()->customer->set_props( $props );
	}
}
