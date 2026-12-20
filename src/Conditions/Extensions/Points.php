<?php
/**
 * Points and Rewards Conditions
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
use SugarCommerce\WC\Conditions\Data\Money;
use SugarCommerce\WC\Extensions\Points as Reader;

/**
 * WooCommerce Points and Rewards conditions: the signed-in shopper's
 * points, and what paying with points took off.
 *
 * @since 1.0.0
 */
final class Points {

	/**
	 * The conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group = __( 'Points and Rewards', 'sugarcommerce' );

		return [
			'wc_points_balance'  => [
				'label'         => __( 'Points balance', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 500', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many points the signed-in shopper has. A guest has none.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): int => Reader::balance( $cart->user_id ) ),
				'required_args' => [ 'cart' ],
			],
			'wc_points_redeemed' => [
				'label'         => __( 'Paid with points', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 5.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'What points redeemed take off the order, with tax if your cart shows prices with tax. More than 0 when the shopper pays with points.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): float => $cart->paid_with_points() ),
				'required_args' => [ 'cart' ],
			],
		];
	}
}
