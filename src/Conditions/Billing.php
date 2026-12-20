<?php
/**
 * Billing Address Conditions
 *
 * @package     SugarCommerce\WC\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions;

use SugarCommerce\Conditions\Helpers\Address as Checks;
use SugarCommerce\WC\Cart\Snapshot;

/**
 * Who pays and from where: the billing address, the company, and the
 * cheap checks on the name a card-tester's form gives away -- the same
 * word typed twice, no door number, a name nothing like the email.
 *
 * @since 1.0.0
 */
final class Billing {

	/**
	 * The billing address conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group = __( 'Billing Address', 'sugarcommerce' );

		return Addresses::get_all( 'billing', $group ) + [
			'wc_billing_has_company'          => [
				'label'         => __( 'Has a Company Name', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the shopper gave a company name: a business buying.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => '' !== trim( $cart->billing->company ) ),
				'required_args' => [ 'cart' ],
			],
			'wc_billing_has_street_number'    => [
				'label'         => __( 'Has a House Number', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the billing street has a number in it. Most real addresses do; a made-up one often does not. Some do not, such as a named house, so use it as one signal among others.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?bool => '' === $cart->billing->street() ? null : Checks::has_street_number( $cart->billing->street() ) ),
				'required_args' => [ 'cart' ],
			],
			'wc_billing_names_identical'      => [
				'label'         => __( 'First and Last Name Are the Same', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the first and last name are the same word, such as "Test Test": typed by a script more often than a person.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?bool => '' === $cart->billing->first_name ? null : Checks::names_identical( $cart->billing->first_name, $cart->billing->last_name ) ),
				'required_args' => [ 'cart' ],
			],
			'wc_billing_name_matches_email'   => [
				'label'         => __( 'Name Is in the Email', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the email has the shopper\'s first or last name in it, or their initial and last name. Most people\'s does.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?bool => '' === $cart->billing->first_name || '' === $cart->email ? null : Checks::name_matches_email( $cart->billing->first_name, $cart->billing->last_name, $cart->email ) ),
				'required_args' => [ 'cart', 'email' ],
			],
		];
	}
}
