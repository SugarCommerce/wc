<?php
/**
 * Shipping Address Conditions
 *
 * @package     SugarCommerce\WC\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions;

use SugarCommerce\Conditions\Operators;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Data\Location;
use SugarCommerce\WC\Conditions\Data\Options;

/**
 * Where the order is going: the shipping address, and the shipping zone
 * that covers it. Read for one shipping package, its own address.
 *
 * Until the shopper gives an address WooCommerce uses the shop's default
 * customer location, so these have something to read from the first page.
 * With "Ship to a different address" left unticked, WooCommerce copies the
 * billing address here.
 *
 * @since 1.0.0
 */
final class Shipping {

	/**
	 * The shipping address conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group = __( 'Shipping Address', 'sugarcommerce' );

		return Addresses::get_all( 'shipping', $group ) + [
			'wc_shipping_zone'             => [
				'label'         => __( 'Shipping Zone', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select shipping zones...', 'sugarcommerce' ),
				'description'   => __( 'The shipping zone that covers the address, as WooCommerce picks it.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::shipping_zones(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading(
					static function ( Snapshot $cart ): ?string {
						$zone = Location::zone_id( $cart->shipping );

						return null === $zone ? null : (string) $zone;
					}
				),
				'required_args' => [ 'cart' ],
			],
			'wc_shipping_differs_from_billing' => [
				'label'         => __( 'Ships Somewhere Other than the Billing Address', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the order goes to a different street, town, postcode or country than the billing address. The names on them do not count.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?bool => '' === $cart->shipping->country || '' === $cart->billing->country ? null : ! $cart->shipping->same_place( $cart->billing ) ),
				'required_args' => [ 'cart' ],
			],
		];
	}
}
