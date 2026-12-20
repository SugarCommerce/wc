<?php
/**
 * Product Add-Ons Conditions
 *
 * @package     SugarCommerce\WC\Conditions\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Extensions;

use SugarCommerce\Conditions\Operators;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Conditions;

/**
 * WooCommerce Product Add-Ons conditions: the add-ons chosen, by name --
 * "Gift wrap chosen hides next-day shipping".
 *
 * @since 1.0.0
 */
final class AddOns {

	/**
	 * The conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		return [
			'wc_addons_chosen' => [
				'label'         => __( 'Add-Ons Chosen', 'sugarcommerce' ),
				'group'         => __( 'Add-Ons', 'sugarcommerce' ),
				'type'          => 'tags',
				'placeholder'   => __( 'e.g. Gift wrap, Engraving', 'sugarcommerce' ),
				'description'   => __( 'The add-ons the shopper filled in or ticked for any item, by the add-on\'s name.', 'sugarcommerce' ),
				'operators'     => Operators::tags(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): array => array_map( 'wc_strtolower', $cart->addons() ) ),
				'required_args' => [ 'cart' ],
			],
		];
	}
}
