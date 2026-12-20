<?php
/**
 * Address Conditions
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
use SugarCommerce\Conditions\Operators;
use SugarCommerce\WC\Cart\Address;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Data\Location;
use SugarCommerce\WC\Conditions\Data\Options;

/**
 * The conditions a billing address and a shipping address share: country,
 * state, postcode, city and a PO box, each worded for its address.
 *
 * A part the shopper has not given yet has no value, so a rule asking
 * about it is not judged rather than read as blank.
 *
 * @since 1.0.0
 */
final class Addresses {

	/**
	 * One address's shared conditions.
	 *
	 * @param string $type  `shipping` or `billing`.
	 * @param string $group The group to show them in.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all( string $type, string $group ): array {
		$type     = 'billing' === $type ? 'billing' : 'shipping';
		$words    = self::words( $type );
		$address  = static fn( Snapshot $cart ): Address => $cart->{$type};
		$known    = static fn( Address $address ): bool => '' !== $address->country;
		$required = [ 'cart' ];

		return [
			"wc_{$type}_country"  => [
				'label'         => __( 'Country', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select countries...', 'sugarcommerce' ),
				'description'   => $words['country'],
				'options'       => static fn(): array => Options::countries(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?string => $known( $address( $cart ) ) ? $address( $cart )->country : null ),
				'required_args' => $required,
			],
			"wc_{$type}_continent" => [
				'label'         => __( 'Continent', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select continents...', 'sugarcommerce' ),
				'description'   => $words['continent'],
				'options'       => static fn(): array => Options::continents(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?string => $known( $address( $cart ) ) ? WC()->countries->get_continent_code_for_country( $address( $cart )->country ) : null ),
				'required_args' => $required,
			],
			"wc_{$type}_region"   => [
				'label'         => __( 'Region', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select regions...', 'sugarcommerce' ),
				'description'   => $words['region'],
				'options'       => static fn(): array => Options::regions(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?array => $known( $address( $cart ) ) ? Location::regions( $address( $cart ) ) : null ),
				'required_args' => $required,
			],
			"wc_{$type}_state"    => [
				'label'         => __( 'State or County', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'ajax',
				'multiple'      => true,
				'placeholder'   => __( 'Search states...', 'sugarcommerce' ),
				'description'   => $words['state'],
				'operators'     => Operators::collection_any_none(),
				'ajax'          => static fn( ?string $search, ?array $ids ): array => Options::states( $search, $ids ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?string => $known( $address( $cart ) ) ? $address( $cart )->state_key() : null ),
				'required_args' => $required,
			],
			"wc_{$type}_postcode" => [
				'label'         => __( 'Postcode', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'tags',
				'placeholder'   => __( 'e.g. SW1*, 90210...90299', 'sugarcommerce' ),
				'description'   => $words['postcode'],
				'operators'     => Operators::tags_exact(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart, mixed $value ): ?string => Location::postcode( $address( $cart ), $value ) ),
				'required_args' => $required,
			],
			"wc_{$type}_city"     => [
				'label'         => __( 'City', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'tags',
				'placeholder'   => __( 'e.g. London, Leeds', 'sugarcommerce' ),
				'description'   => $words['city'],
				'operators'     => Operators::tags_exact(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?string => '' === trim( $address( $cart )->city ) ? null : trim( $address( $cart )->city ) ),
				'required_args' => $required,
			],
			"wc_{$type}_po_box"   => [
				'label'         => __( 'Is a PO Box', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => $words['po_box'],
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?bool => '' === $address( $cart )->street() ? null : Checks::is_po_box( $address( $cart )->street() ) ),
				'required_args' => $required,
			],
		];
	}

	/**
	 * The descriptions, worded for each address.
	 *
	 * @param string $type `shipping` or `billing`.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	private static function words( string $type ): array {
		if ( 'billing' === $type ) {
			return [
				'country'   => __( 'The billing address\'s country.', 'sugarcommerce' ),
				'continent' => __( 'The continent of the billing address\'s country, as WooCommerce groups them.', 'sugarcommerce' ),
				'region'    => __( 'Whether the billing address is in your shop\'s own country or state, the EU, or the EU VAT area (the EU and Monaco).', 'sugarcommerce' ),
				'state'    => __( 'The billing address\'s state, county or region, for countries WooCommerce lists them for.', 'sugarcommerce' ),
				'postcode' => __( 'The billing address\'s postcode. Write them as shipping zones take them: * for any ending (SW1*), and ... between two for a range (90210...90299).', 'sugarcommerce' ),
				'city'     => __( 'The billing address\'s town or city, as the shopper typed it.', 'sugarcommerce' ),
				'po_box'   => __( 'Whether the billing address is a PO box (PO Box, Postfach, Apartado and the like).', 'sugarcommerce' ),
			];
		}

		return [
			'country'   => __( 'The country the order is shipped to.', 'sugarcommerce' ),
			'continent' => __( 'The continent the order is shipped to, as WooCommerce groups countries.', 'sugarcommerce' ),
			'region'    => __( 'Whether the order is shipped within your shop\'s own country or state, the EU, or the EU VAT area (the EU and Monaco).', 'sugarcommerce' ),
			'state'    => __( 'The state, county or region the order is shipped to, for countries WooCommerce lists them for.', 'sugarcommerce' ),
			'postcode' => __( 'The postcode the order is shipped to. Write them as shipping zones take them: * for any ending (SW1*), and ... between two for a range (90210...90299).', 'sugarcommerce' ),
			'city'     => __( 'The town or city the order is shipped to, as the shopper typed it.', 'sugarcommerce' ),
			'po_box'   => __( 'Whether the order is shipped to a PO box (PO Box, Postfach, Apartado and the like), which some carriers do not deliver to.', 'sugarcommerce' ),
		];
	}
}
