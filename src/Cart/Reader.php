<?php
/**
 * Reader
 *
 * @package     SugarCommerce\WC\Cart
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Cart;

use SugarCommerce\WC\Extensions\EuVat;
use SugarCommerce\WC\Extensions\GiftCards;
use SugarCommerce\WC\Extensions\Points;
use WC_Cart;
use WC_Coupon;
use WC_Customer;
use WC_Geolocation;
use WC_Order;
use WC_Order_Item_Coupon;
use WC_Order_Item_Fee;
use WC_Order_Item_Shipping;
use WC_Shipping_Rate;

/**
 * Snapshots from WooCommerce: of the shopper's cart, of one shipping
 * package of it, or of a placed order -- so the same rules judge a cart at
 * the checkout and an order after it.
 *
 * @since 1.0.0
 */
final class Reader {

	/**
	 * A snapshot of a cart: the shopper's own unless another is given.
	 *
	 * The amounts are the ones WooCommerce worked out the last time it added
	 * the cart up; the total is before gift cards pay any of it. Read while
	 * it adds up -- from its fees hook, say -- the items' amounts are this
	 * round's, and the total is what has been worked out so far
	 * ({@see cart_total()}).
	 *
	 * @param WC_Cart|null $cart The cart; WooCommerce's when null.
	 *
	 * @return Snapshot An empty one when there is no cart (the admin, a cron job).
	 * @since 1.0.0
	 */
	public static function cart( ?WC_Cart $cart = null ): Snapshot {
		$cart ??= function_exists( 'WC' ) ? WC()->cart : null;

		if ( ! $cart instanceof WC_Cart ) {
			return new Snapshot();
		}

		$customer = $cart->get_customer();

		if ( ! $customer instanceof WC_Customer ) {
			$customer = new WC_Customer();
		}

		[ $points, $points_tax ] = self::points_off( $cart->get_coupon_discount_totals(), $cart->get_coupon_discount_tax_totals() );

		$gift_cards = GiftCards::cart_used( $cart );

		return new Snapshot(
			lines: Lines::from_cart( $cart->get_cart() ),
			tax_inclusive: (bool) $cart->display_prices_including_tax(),
			weight_unit: self::weight_unit(),
			dimension_unit: self::dimension_unit(),
			shipping: self::address( $customer, 'shipping' ),
			billing: self::address( $customer, 'billing' ),
			coupons: self::shop_coupons( $cart->get_applied_coupons() ),
			shipping_methods: self::chosen_shipping(),
			payment_method: self::chosen_payment(),
			email: self::email( (string) $customer->get_billing_email(), $customer->get_id() > 0 ? (string) $customer->get_email() : '' ),
			user_id: (int) $customer->get_id(),
			total: self::cart_total( $cart, $gift_cards ),
			discount_total: (float) $cart->get_discount_total() - $points,
			discount_tax: (float) $cart->get_discount_tax() - $points_tax,
			shipping_total: (float) $cart->get_shipping_total(),
			shipping_tax: (float) $cart->get_shipping_tax(),
			fee_total: (float) $cart->get_fee_total(),
			fee_tax: (float) $cart->get_fee_tax(),
			tax_total: (float) $cart->get_total_tax(),
			free_shipping_coupon: [] !== array_filter( $cart->get_coupons(), static fn( $coupon ): bool => $coupon instanceof WC_Coupon && $coupon->get_free_shipping() ),
			started: Clock::started(),
			ip: (string) WC_Geolocation::get_ip_address(),
			ip_country: self::ip_country(),
			account_email: self::account_email( (int) $customer->get_id() ),
			vat_exempt: (bool) $customer->get_is_vat_exempt(),
			currency: (string) get_woocommerce_currency(),
			recurring: ! empty( $cart->recurring_cart_key ?? null ),
			points_redeemed: $points,
			points_redeemed_tax: $points_tax,
			vat_number: EuVat::cart_number(),
			gift_cards: $gift_cards
		);
	}

	/**
	 * What a cart comes to, before gift cards pay any of it.
	 *
	 * WooCommerce puts the total back to 0 before it adds the cart up and
	 * sets it last, while the session still holds what gift cards paid the
	 * time before; Gift Cards leaves 0 when the cards cover it all. In both
	 * the total is the items, shipping and fees worked out so far.
	 *
	 * Otherwise what the cards pay goes back on, if it was taken off: a
	 * total from a page where Gift Cards takes nothing off (the classic cart
	 * page) is whole already, though the session holds the cards' share.
	 * Whichever is nearer what the cart's parts come to is the total; it
	 * need not match, as other plugins may change the total themselves.
	 *
	 * @param WC_Cart $cart       The cart.
	 * @param float   $gift_cards What gift cards pay of it.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	private static function cart_total( WC_Cart $cart, float $gift_cards ): float {
		$total = (float) $cart->get_total( 'edit' );
		$parts = max(
			0.0,
			(float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax()
			+ (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax()
			+ (float) $cart->get_fee_total() + (float) $cart->get_fee_tax()
		);

		if ( $total <= 0 ) {
			return $parts;
		}

		return abs( $total + $gift_cards - $parts ) < abs( $total - $parts ) ? $total + $gift_cards : $total;
	}

	/**
	 * A snapshot of one shipping package: its own items, going to its own
	 * address, and the rest of the cart's answers.
	 *
	 * @param array    $package A package, as `woocommerce_package_rates` hands it over.
	 * @param Snapshot $cart    The cart it came from.
	 *
	 * @return Snapshot
	 * @since 1.0.0
	 */
	public static function package( array $package, Snapshot $cart ): Snapshot {
		$to   = (array) ( $package['destination'] ?? [] );
		$read = static fn( string $field ): string => (string) ( $to[ $field ] ?? '' );

		// A package carries the address, not the name on it: that is the
		// shopper's shipping name.
		return $cart->with_lines(
			Lines::from_cart( (array) ( $package['contents'] ?? [] ) ),
			new Address(
				country: $read( 'country' ),
				state: $read( 'state' ),
				postcode: $read( 'postcode' ),
				city: $read( 'city' ),
				address_1: $read( 'address_1' ) ?: $read( 'address' ),
				address_2: $read( 'address_2' ),
				first_name: $cart->shipping->first_name,
				last_name: $cart->shipping->last_name,
				company: $cart->shipping->company
			)
		);
	}

	/**
	 * A snapshot of a placed order. Its amounts, addresses, coupons and
	 * methods are the order's own; each item's weight, size and terms are
	 * its product's as they are now.
	 *
	 * Amounts are read with tax when the shop's cart shows prices with tax,
	 * as a cart's are, so one rule means the same before and after. The
	 * total is before gift cards, which Gift Cards takes off the order's.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return Snapshot
	 * @since 1.0.0
	 */
	public static function order( WC_Order $order ): Snapshot {
		$fees    = array_filter( $order->get_fees(), static fn( $fee ): bool => $fee instanceof WC_Order_Item_Fee );
		$coupons = array_filter( $order->get_coupons(), static fn( $item ): bool => $item instanceof WC_Order_Item_Coupon );

		[ $points, $points_tax ] = self::points_off(
			array_map( static fn( WC_Order_Item_Coupon $item ): float => (float) $item->get_discount(), self::by_code( $coupons ) ),
			array_map( static fn( WC_Order_Item_Coupon $item ): float => (float) $item->get_discount_tax(), self::by_code( $coupons ) )
		);

		$gift_cards = GiftCards::order_used( $order );

		return new Snapshot(
			lines: Lines::from_order( $order ),
			tax_inclusive: 'incl' === get_option( 'woocommerce_tax_display_cart' ),
			weight_unit: self::weight_unit(),
			dimension_unit: self::dimension_unit(),
			shipping: self::address( $order, 'shipping' ),
			billing: self::address( $order, 'billing' ),
			coupons: self::shop_coupons( $order->get_coupon_codes() ),
			shipping_methods: self::order_shipping( $order ),
			payment_method: (string) $order->get_payment_method(),
			email: self::email( (string) $order->get_billing_email() ),
			user_id: (int) $order->get_customer_id(),
			total: (float) $order->get_total( 'edit' ) + $gift_cards,
			discount_total: (float) $order->get_discount_total( 'edit' ) - $points,
			discount_tax: (float) $order->get_discount_tax( 'edit' ) - $points_tax,
			shipping_total: (float) $order->get_shipping_total( 'edit' ),
			shipping_tax: (float) $order->get_shipping_tax( 'edit' ),
			fee_total: (float) array_sum( array_map( static fn( WC_Order_Item_Fee $fee ): float => (float) $fee->get_total(), $fees ) ),
			fee_tax: (float) array_sum( array_map( static fn( WC_Order_Item_Fee $fee ): float => (float) $fee->get_total_tax(), $fees ) ),
			tax_total: (float) $order->get_total_tax( 'edit' ),
			free_shipping_coupon: self::order_free_shipping( $order ),
			ip: (string) $order->get_customer_ip_address( 'edit' ),
			account_email: self::account_email( (int) $order->get_customer_id() ),
			vat_exempt: 'yes' === $order->get_meta( 'is_vat_exempt' ),
			currency: (string) $order->get_currency( 'edit' ),
			points_redeemed: $points,
			points_redeemed_tax: $points_tax,
			vat_number: EuVat::order_number( $order ),
			gift_cards: $gift_cards
		);
	}

	/**
	 * The arguments to judge a rule against a placed order: its snapshot's,
	 * and the order itself for the order conditions -- which also keeps it
	 * out of the shopper's earlier orders.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public static function order_args( WC_Order $order ): array {
		return [ 'order' => $order ] + self::order( $order )->args();
	}

	/**
	 * One of a customer's or an order's addresses: they read alike.
	 *
	 * @param WC_Customer|WC_Order $owner The customer or the order.
	 * @param string               $type  `billing` or `shipping`.
	 *
	 * @return Address
	 * @since 1.0.0
	 */
	private static function address( WC_Customer|WC_Order $owner, string $type ): Address {
		$read = static fn( string $field ): string => (string) $owner->{"get_{$type}_{$field}"}();

		return new Address(
			country: $read( 'country' ),
			state: $read( 'state' ),
			postcode: $read( 'postcode' ),
			city: $read( 'city' ),
			address_1: $read( 'address_1' ),
			address_2: $read( 'address_2' ),
			first_name: $read( 'first_name' ),
			last_name: $read( 'last_name' ),
			company: $read( 'company' ),
			phone: 'billing' === $type ? $read( 'phone' ) : ''
		);
	}

	/**
	 * The shop's weight unit.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function weight_unit(): string {
		return strtolower( (string) get_option( 'woocommerce_weight_unit', 'kg' ) );
	}

	/**
	 * The shop's length unit.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function dimension_unit(): string {
		return strtolower( (string) get_option( 'woocommerce_dimension_unit', 'cm' ) );
	}

	/**
	 * The shipping chosen for each package: the rate's id, its method, and
	 * the method's instance, so a rule can name one zone's Flat rate or every
	 * Flat rate.
	 *
	 * Only the cart's own packages, which WooCommerce numbers: WooCommerce
	 * Subscriptions keeps each renewal shipment's choice in the same list
	 * under a key of its own.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function chosen_shipping(): array {
		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return [];
		}

		$packages = WC()->shipping()->get_packages();
		$ids      = [];

		foreach ( (array) WC()->session->get( 'chosen_shipping_methods', [] ) as $index => $rate_id ) {
			if ( ! is_int( $index ) || ! is_string( $rate_id ) || '' === $rate_id ) {
				continue;
			}

			$rate = $packages[ $index ]['rates'][ $rate_id ] ?? null;

			array_push(
				$ids,
				...( $rate instanceof WC_Shipping_Rate
					? self::method_ids( $rate_id, (string) $rate->get_method_id(), (int) $rate->get_instance_id() )
					: [ $rate_id, explode( ':', $rate_id )[0] ] )
			);
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * The shipping an order went with, named as a cart's choice is.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function order_shipping( WC_Order $order ): array {
		$ids = [];

		foreach ( $order->get_shipping_methods() as $item ) {
			if ( $item instanceof WC_Order_Item_Shipping ) {
				$method   = (string) $item->get_method_id();
				$instance = (int) $item->get_instance_id();

				array_push( $ids, ...self::method_ids( $instance > 0 ? $method . ':' . $instance : $method, $method, $instance ) );
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * A rate's names: its own id, its method, and the method's instance in
	 * a zone. A rate a method makes several of (`table_rate:3:2`) has an id
	 * of its own, apart from the instance's.
	 *
	 * @param string $rate_id  The rate's id.
	 * @param string $method   The method's id.
	 * @param int    $instance The method's instance, 0 for none.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function method_ids( string $rate_id, string $method, int $instance ): array {
		return array_values( array_filter( [ $rate_id, $method, $instance > 0 ? $method . ':' . $instance : '' ] ) );
	}

	/**
	 * Whether a coupon on an order granted free shipping, from what the
	 * order kept of the coupon, so a coupon deleted since still counts.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function order_free_shipping( WC_Order $order ): bool {
		foreach ( $order->get_coupons() as $item ) {
			$info = $item instanceof WC_Order_Item_Coupon ? $item->get_meta( 'coupon_info', true ) : '';

			if ( is_string( $info ) && '' !== $info ) {
				$coupon = new WC_Coupon();
				$coupon->set_short_info( $info );

				if ( $coupon->get_free_shipping() ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The payment method chosen.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function chosen_payment(): string {
		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return '';
		}

		return (string) WC()->session->get( 'chosen_payment_method', '' );
	}

	/**
	 * The country the shopper's IP address is in, as WooCommerce's own
	 * geolocation knows it from the request or the shop's location database:
	 * never by asking an outside service mid-checkout.
	 *
	 * @return string Two letters; '' when not known.
	 * @since 1.0.0
	 */
	private static function ip_country(): string {
		$found = WC_Geolocation::geolocate_ip( '', false, false );

		return is_array( $found ) && is_string( $found['country'] ?? null ) ? strtoupper( $found['country'] ) : '';
	}

	/**
	 * The coupons the shop handed out: not points being redeemed.
	 *
	 * @param array $codes The codes applied.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function shop_coupons( array $codes ): array {
		return array_values( array_filter( array_map( 'strval', $codes ), static fn( string $code ): bool => ! Points::is_coupon( $code ) ) );
	}

	/**
	 * What points being redeemed took off, and the tax on it: kept out of
	 * the discount, as their coupon is kept out of the coupons.
	 *
	 * @param array<string, float> $amounts Each coupon's discount, by code.
	 * @param array<string, float> $taxes   The tax on each, by code.
	 *
	 * @return array{0: float, 1: float}
	 * @since 1.0.0
	 */
	private static function points_off( array $amounts, array $taxes ): array {
		$points = array_filter( array_map( 'strval', array_keys( $amounts ) ), [ Points::class, 'is_coupon' ] );

		return [
			(float) array_sum( array_map( static fn( string $code ): float => (float) $amounts[ $code ], $points ) ),
			(float) array_sum( array_map( static fn( string $code ): float => (float) ( $taxes[ $code ] ?? 0 ), $points ) ),
		];
	}

	/**
	 * An order's coupon lines, by code.
	 *
	 * @param WC_Order_Item_Coupon[] $items The lines.
	 *
	 * @return array<string, WC_Order_Item_Coupon>
	 * @since 1.0.0
	 */
	private static function by_code( array $items ): array {
		$coded = [];

		foreach ( $items as $item ) {
			$coded[ (string) $item->get_code() ] = $item;
		}

		return $coded;
	}

	/**
	 * A signed-in account's email, as the account holds it.
	 *
	 * @param int $user_id The account.
	 *
	 * @return string '' for a guest.
	 * @since 1.0.0
	 */
	private static function account_email( int $user_id ): string {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;

		return $user && is_email( $user->user_email ) ? strtolower( $user->user_email ) : '';
	}

	/**
	 * The shopper's email: the first valid one given, lowercase.
	 *
	 * @param string ...$emails The emails, most telling first.
	 *
	 * @return string '' when none is valid.
	 * @since 1.0.0
	 */
	private static function email( string ...$emails ): string {
		foreach ( $emails as $email ) {
			if ( is_email( $email ) ) {
				return strtolower( $email );
			}
		}

		return '';
	}
}
