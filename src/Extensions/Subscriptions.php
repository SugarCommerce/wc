<?php
/**
 * WooCommerce Subscriptions
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WC_Subscriptions_Product;

/**
 * What WooCommerce Subscriptions knows, read through its own functions --
 * which apply its filters, so a plugin such as All Products for
 * Subscriptions that makes any product a subscription is read too.
 *
 * A cart line says what paying for it is by a key Subscriptions adds to the
 * cart item: a renewal, a resubscribe, a switch, or a first payment left
 * unpaid. A cart that works out a future payment carries
 * `recurring_cart_key`.
 *
 * @since 1.0.0
 */
final class Subscriptions {

	/**
	 * The cart item keys Subscriptions marks a payment with, and what each is.
	 *
	 * @since 1.0.0
	 */
	public const array CART_KINDS = [
		'subscription_renewal'         => 'renewal',
		'subscription_resubscribe'     => 'resubscribe',
		'subscription_switch'          => 'switch',
		'subscription_initial_payment' => 'initial_payment',
	];

	/**
	 * The kinds of subscription order Subscriptions tells apart.
	 *
	 * @since 1.0.0
	 */
	public const array ORDER_KINDS = [ 'parent', 'renewal', 'resubscribe', 'switch' ];

	/**
	 * Each account's live subscriptions, read once a request.
	 *
	 * @var array<int, array{active: int, products: int[]}>
	 */
	private static array $customers = [];

	/**
	 * Whether WooCommerce Subscriptions is active.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return class_exists( WC_Subscriptions_Product::class );
	}

	/**
	 * A cart line's subscription facts.
	 *
	 * @param array      $item    The cart item.
	 * @param WC_Product $product Its product or variation.
	 *
	 * @return array<string, mixed> Line arguments.
	 * @since 1.0.0
	 */
	public static function cart_item( array $item, WC_Product $product ): array {
		$facts = self::product( $product );

		foreach ( self::CART_KINDS as $key => $kind ) {
			if ( ! empty( $item[ $key ] ) ) {
				$facts['subscription_kind'] = $kind;
				break;
			}
		}

		return $facts;
	}

	/**
	 * A product's subscription facts.
	 *
	 * @param WC_Product $product The product or variation.
	 *
	 * @return array<string, mixed> Line arguments.
	 * @since 1.0.0
	 */
	public static function product( WC_Product $product ): array {
		if ( ! self::is_active() || ! WC_Subscriptions_Product::is_subscription( $product ) ) {
			return [];
		}

		return [
			'subscription'             => true,
			'subscription_period'      => (string) WC_Subscriptions_Product::get_period( $product ),
			'subscription_trial'       => (int) WC_Subscriptions_Product::get_trial_length( $product ) > 0,
			'subscription_sign_up_fee' => (float) WC_Subscriptions_Product::get_sign_up_fee( $product ) > 0,
		];
	}

	/**
	 * An account's active subscriptions: how many, and the products and
	 * variations in them. Active as Subscriptions counts it, not one
	 * pending cancellation.
	 *
	 * @param int $user_id The account; a guest has none.
	 *
	 * @return array{active: int, products: int[]}
	 * @since 1.0.0
	 */
	public static function customer( int $user_id ): array {
		// Subscriptions reads 0 as the signed-in user: a guest is never asked.
		if ( $user_id <= 0 || ! function_exists( 'wcs_get_users_subscriptions' ) ) {
			return [
				'active'   => 0,
				'products' => [],
			];
		}

		if ( isset( self::$customers[ $user_id ] ) ) {
			return self::$customers[ $user_id ];
		}

		$active   = 0;
		$products = [];

		foreach ( (array) wcs_get_users_subscriptions( $user_id ) as $subscription ) {
			if ( ! $subscription instanceof WC_Order || ! $subscription->has_status( 'active' ) ) {
				continue;
			}

			++$active;

			foreach ( $subscription->get_items() as $item ) {
				if ( $item instanceof WC_Order_Item_Product ) {
					array_push( $products, (int) $item->get_product_id(), (int) $item->get_variation_id() );
				}
			}
		}

		self::$customers[ $user_id ] = [
			'active'   => $active,
			'products' => array_values( array_unique( array_filter( $products ) ) ),
		];

		return self::$customers[ $user_id ];
	}

	/**
	 * What kind of subscription order an order is.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return string[] `parent`, `renewal`, `resubscribe` or `switch`; none for an ordinary order.
	 * @since 1.0.0
	 */
	public static function order_kinds( WC_Order $order ): array {
		if ( ! function_exists( 'wcs_order_contains_subscription' ) ) {
			return [];
		}

		return array_values( array_filter( self::ORDER_KINDS, static fn( string $kind ): bool => (bool) wcs_order_contains_subscription( $order, $kind ) ) );
	}

	/**
	 * Forget the subscriptions read, for a request that changes them.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function forget(): void {
		self::$customers = [];
	}
}
