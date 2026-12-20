<?php
/**
 * Address
 *
 * @package     SugarCommerce\WC\Cart
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Cart;

/**
 * An address as WooCommerce keeps it: the country as two letters, the
 * state as WooCommerce's code for it (`CA` in the United States), the rest
 * as typed.
 *
 * @since 1.0.0
 */
final class Address {

	/**
	 * Build an address.
	 *
	 * @param string $country    The country, two letters, '' while unknown.
	 * @param string $state      The state's code, '' when there is none.
	 * @param string $postcode   The postcode.
	 * @param string $city       The town or city.
	 * @param string $address_1  The first address line.
	 * @param string $address_2  The second address line.
	 * @param string $first_name The first name.
	 * @param string $last_name  The last name.
	 * @param string $company    The company.
	 * @param string $phone      The phone number; a billing address's only.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		public readonly string $country = '',
		public readonly string $state = '',
		public readonly string $postcode = '',
		public readonly string $city = '',
		public readonly string $address_1 = '',
		public readonly string $address_2 = '',
		public readonly string $first_name = '',
		public readonly string $last_name = '',
		public readonly string $company = '',
		public readonly string $phone = '',
	) {}

	/**
	 * The state as the state picker offers it: `US:CA`.
	 *
	 * @return string '' without a country or a state.
	 * @since 1.0.0
	 */
	public function state_key(): string {
		return '' === $this->country || '' === $this->state ? '' : strtoupper( $this->country . ':' . $this->state );
	}

	/**
	 * Both address lines as one.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function street(): string {
		return trim( $this->address_1 . ' ' . $this->address_2 );
	}

	/**
	 * Whether another address is the same place: the same street, town,
	 * postcode, state and country, case and spacing aside. The names on
	 * them do not matter.
	 *
	 * @param Address $other The other address.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function same_place( Address $other ): bool {
		return $this->place() === $other->place();
	}

	/**
	 * The place, written one way.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function place(): string {
		$parts = [ $this->street(), $this->city, $this->postcode, $this->state, $this->country ];

		return implode( '|', array_map( static fn( string $part ): string => (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', mb_strtolower( $part ) ), $parts ) );
	}
}
