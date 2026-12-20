<?php
/**
 * Location
 *
 * @package     SugarCommerce\WC\Conditions\Data
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Data;

use SugarCommerce\WC\Cart\Address;
use WC_Shipping_Zones;

/**
 * Where an address falls, by WooCommerce's own rules: which shipping zone
 * covers it, and whether its postcode is among a list written the way
 * shipping zones take them (`SW1*`, `90210...90299`).
 *
 * @since 1.0.0
 */
final class Location {

	/**
	 * The shipping zone covering an address, as WooCommerce picks it.
	 *
	 * @param Address $address The address.
	 *
	 * @return int|null The zone; 0 for everywhere else. Null without a country.
	 * @since 1.0.0
	 */
	public static function zone_id( Address $address ): ?int {
		if ( '' === $address->country ) {
			return null;
		}

		$zone = WC_Shipping_Zones::get_zone_matching_package(
			[
				'destination' => [
					'country'  => $address->country,
					'state'    => $address->state,
					'postcode' => $address->postcode,
				],
			]
		);

		return (int) $zone->get_id();
	}

	/**
	 * Which of a list of postcodes an address's postcode matches.
	 *
	 * Gives the first entry that matches, as it was written, so "is any of"
	 * finds it in the list; and the postcode itself when none does, so "is
	 * none of" passes.
	 *
	 * @param Address $address  The address.
	 * @param mixed   $patterns The postcodes, wildcards and ranges written in the rule.
	 *
	 * @return string|null Null without a postcode.
	 * @since 1.0.0
	 */
	public static function postcode( Address $address, mixed $patterns ): ?string {
		$postcode = trim( $address->postcode );

		if ( '' === $postcode ) {
			return null;
		}

		$written = array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) $patterns ) ) ) );
		$objects = [];

		foreach ( $written as $index => $pattern ) {
			$objects[] = (object) [
				'id'    => $index,
				'value' => implode( '...', array_map( 'wc_normalize_postcode', explode( '...', $pattern ) ) ),
			];
		}

		$matches = wc_postcode_location_matcher( $postcode, $objects, 'id', 'value', $address->country );

		if ( [] !== $matches ) {
			return $written[ (int) array_key_first( $matches ) ];
		}

		return $postcode;
	}
}
