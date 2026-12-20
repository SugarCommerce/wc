<?php
/**
 * EU VAT Number Conditions
 *
 * @package     SugarCommerce\WC\Conditions\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Extensions;

use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Conditions;

/**
 * WooCommerce EU VAT Number conditions. Whether the number checks out is
 * the Tax exempt condition: the extension exempts a valid number.
 *
 * @since 1.0.0
 */
final class EuVat {

	/**
	 * The conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		return [
			'wc_eu_vat_number_given' => [
				'label'         => __( 'Gave a VAT number', 'sugarcommerce' ),
				'group'         => __( 'EU VAT', 'sugarcommerce' ),
				'type'          => 'boolean',
				'description'   => __( 'Whether the shopper typed a VAT number: buying as a business. Whether it checks out is Tax exempt, which EU VAT Number sets for a valid number.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => '' !== $cart->vat_number ),
				'required_args' => [ 'cart' ],
			],
		];
	}
}
