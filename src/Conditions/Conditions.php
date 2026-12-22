<?php
/**
 * WooCommerce Conditions
 *
 * @package     SugarCommerce\WC\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions;

use Closure;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Extensions as Reader;
use WC_Order;
use WC_Product;

/**
 * Every WooCommerce condition for sugarcommerce/conditions, by group. Each
 * group's `get_all()` is an `id => configuration` map to pass to
 * `Conditions::register()`, whole or picked from.
 *
 * The cart, address and checkout ones read the cart snapshot handed in as
 * the `cart` argument ({@see Snapshot::args()}), never WooCommerce's
 * session, and need it: without one a rule asking about the cart is not
 * judged. A placed order gives one too ({@see \SugarCommerce\WC\Cart\Reader::order_args()}),
 * so they judge orders as well. The customer ones read who is buying; the
 * order ones the `order`, the product ones the `product`.
 *
 * The shop's extensions add their own while they are active: WooCommerce
 * Subscriptions, EU VAT Number, Points and Rewards, Product Add-Ons,
 * Product Vendors, Product Bundles and Composite Products, Gift Cards and
 * Memberships, each read as the extension keeps its data.
 *
 * @since 1.0.0
 */
final class Conditions {

	/**
	 * Every WooCommerce condition.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		return array_merge(
			Cart::get_all(),
			Items::get_all(),
			Shipping::get_all(),
			Billing::get_all(),
			Checkout::get_all(),
			Customer::get_all(),
			Order::get_all(),
			Product::get_all(),
			...array_values( array_map( static fn( callable $set ): array => $set(), self::extensions() ) )
		);
	}

	/**
	 * One group's conditions.
	 *
	 * @param string $category `cart`, `items`, `shipping`, `billing`, `checkout`, `customer`, `order` or `product`;
	 *                         for an active extension `subscriptions`, `eu_vat`, `points`, `addons`, `vendors`,
	 *                         `bundles` (Product Bundles or Composite Products), `gift_cards` or `memberships`.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_by_category( string $category ): array {
		return match ( strtolower( $category ) ) {
			'cart'     => Cart::get_all(),
			'items'    => Items::get_all(),
			'shipping' => Shipping::get_all(),
			'billing'  => Billing::get_all(),
			'checkout' => Checkout::get_all(),
			'customer' => Customer::get_all(),
			'order'    => Order::get_all(),
			'product'  => Product::get_all(),
			default    => isset( self::extensions()[ strtolower( $category ) ] ) ? self::extensions()[ strtolower( $category ) ]() : [],
		};
	}

	/**
	 * The conditions of the shop's active extensions, by category: each
	 * set only while its extension is active.
	 *
	 * @return array<string, callable> Category => `fn(): array` giving its conditions.
	 * @since 1.0.0
	 */
	private static function extensions(): array {
		$sets = [
			'subscriptions' => [ Reader\Subscriptions::is_active(), [ Extensions\Subscriptions::class, 'get_all' ] ],
			'eu_vat'        => [ Reader\EuVat::is_active(), [ Extensions\EuVat::class, 'get_all' ] ],
			'points'        => [ Reader\Points::is_active(), [ Extensions\Points::class, 'get_all' ] ],
			'addons'        => [ Reader\AddOns::is_active(), [ Extensions\AddOns::class, 'get_all' ] ],
			'vendors'       => [ Reader\Vendors::is_active(), [ Extensions\Vendors::class, 'get_all' ] ],
			'bundles'       => [ Reader\Bundles::is_active() || Reader\Composites::is_active(), [ Extensions\Bundles::class, 'get_all' ] ],
			'gift_cards'    => [ Reader\GiftCards::is_active(), [ Extensions\GiftCards::class, 'get_all' ] ],
			'memberships'   => [ Reader\Memberships::is_active(), [ Extensions\Memberships::class, 'get_all' ] ],
		];

		return array_map( static fn( array $set ): callable => $set[1], array_filter( $sets, static fn( array $set ): bool => $set[0] ) );
	}

	/**
	 * A `compare_value` that reads the snapshot: the reader gets the cart,
	 * the rule's own value and the arguments; without a cart the answer is
	 * null, "no value".
	 *
	 * @param callable $read `fn( Snapshot $cart, mixed $value, array $args ): mixed`.
	 *
	 * @return Closure
	 * @since 1.0.0
	 */
	public static function reading( callable $read ): Closure {
		return static function ( array $args, mixed $value = null ) use ( $read ): mixed {
			$cart = $args['cart'] ?? null;

			return $cart instanceof Snapshot ? $read( $cart, $value, $args ) : null;
		};
	}

	/**
	 * A `compare_value` that reads the order being judged, handed in as the
	 * `order` argument; without one the answer is null, "no value".
	 *
	 * @param callable $read `fn( WC_Order $order, mixed $value, array $args ): mixed`.
	 *
	 * @return Closure
	 * @since 1.0.0
	 */
	public static function reading_order( callable $read ): Closure {
		return static function ( array $args, mixed $value = null ) use ( $read ): mixed {
			$order = $args['order'] ?? null;

			return $order instanceof WC_Order ? $read( $order, $value, $args ) : null;
		};
	}

	/**
	 * A `compare_value` that reads the product being judged, handed in as
	 * the `product` argument; without one the answer is null, "no value".
	 *
	 * @param callable $read `fn( WC_Product $product, mixed $value, array $args ): mixed`.
	 *
	 * @return Closure
	 * @since 1.0.0
	 */
	public static function reading_product( callable $read ): Closure {
		return static function ( array $args, mixed $value = null ) use ( $read ): mixed {
			$product = $args['product'] ?? null;

			return $product instanceof WC_Product ? $read( $product, $value, $args ) : null;
		};
	}
}
