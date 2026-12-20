<?php
/**
 * Product Vendors Conditions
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
use SugarCommerce\WC\Extensions\Vendors as Reader;

/**
 * WooCommerce Product Vendors conditions: the sellers in the cart, how
 * many, and whether it holds the shop's own items. Spend per seller is an
 * items rule: "spend on the items in" a seller.
 *
 * @since 1.0.0
 */
final class Vendors {

	/**
	 * The conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group = __( 'Sellers', 'sugarcommerce' );

		return [
			'wc_vendors_sellers'    => [
				'label'         => __( 'Sellers', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'term',
				'taxonomy'      => Reader::TAXONOMY,
				'multiple'      => true,
				'placeholder'   => __( 'Search sellers...', 'sugarcommerce' ),
				'description'   => __( 'Whether the cart holds items sold by these sellers.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): array => $cart->vendor_ids() ),
				'required_args' => [ 'cart' ],
			],
			'wc_vendors_count'      => [
				'label'         => __( 'Number of Sellers', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 2', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many different sellers the items come from. Your shop\'s own items are not a seller.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): int => count( $cart->vendor_ids() ) ),
				'required_args' => [ 'cart' ],
			],
			'wc_vendors_shop_items' => [
				'label'         => __( 'Has Your Shop\'s Own Items', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether an item in the cart has no seller: your shop sells it itself.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->has_shop_items() ),
				'required_args' => [ 'cart' ],
			],
		];
	}
}
