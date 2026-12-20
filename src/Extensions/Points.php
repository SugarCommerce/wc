<?php
/**
 * Points and Rewards
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

/**
 * What WooCommerce Points and Rewards leaves in a cart: points redeemed go
 * in as a coupon of its own making, `wc_points_redemption_{user}_{time}`.
 * That is paying with points, not a coupon the shop handed out, so the
 * coupon conditions leave it out.
 *
 * @since 1.0.0
 */
final class Points {

	/**
	 * How its coupon codes start.
	 *
	 * @since 1.0.0
	 */
	public const string COUPON_PREFIX = 'wc_points_redemption_';

	/**
	 * Whether a coupon code is points being redeemed.
	 *
	 * @param string $code The code.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_coupon( string $code ): bool {
		return str_starts_with( wc_strtolower( $code ), self::COUPON_PREFIX );
	}
}
