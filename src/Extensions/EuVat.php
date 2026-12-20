<?php
/**
 * EU VAT Number
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

use SugarCommerce\WC\Cart\Form;
use WC_EU_VAT_Number;
use WC_Order;

/**
 * The VAT number a shopper gave, as WooCommerce EU VAT Number keeps it.
 *
 * The block checkout keeps it in the session as `vat_number`. The classic
 * checkout keeps it only for the request that checks it, so
 * {@see Form} keeps it on each refresh under a key of our own -- never the
 * extension's, which its block code reads. An order keeps it as
 * `_billing_vat_number`, or `_vat_number` from older versions.
 *
 * Whether the number checks out is WooCommerce's tax exemption, which the
 * extension sets for a valid number: the Tax exempt condition reads that.
 *
 * @since 1.0.0
 */
final class EuVat {

	/**
	 * Whether EU VAT Number is active.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return class_exists( WC_EU_VAT_Number::class );
	}

	/**
	 * The VAT number given at the checkout.
	 *
	 * @return string '' when none.
	 * @since 1.0.0
	 */
	public static function cart_number(): string {
		if ( ! self::is_active() || ! function_exists( 'WC' ) || null === WC()->session ) {
			return '';
		}

		$number = WC()->session->get( 'vat_number' );

		if ( ! is_string( $number ) || '' === trim( $number ) ) {
			$number = WC()->session->get( Form::VAT_NUMBER );
		}

		return is_string( $number ) ? trim( $number ) : '';
	}

	/**
	 * The VAT number an order was placed with.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return string '' when none.
	 * @since 1.0.0
	 */
	public static function order_number( WC_Order $order ): string {
		if ( ! self::is_active() ) {
			return '';
		}

		$number = $order->get_meta( '_billing_vat_number' ) ?: $order->get_meta( '_vat_number' );

		return is_string( $number ) ? trim( $number ) : '';
	}
}
