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

use WC_Points_Rewards_Manager;

/**
 * What WooCommerce Points and Rewards leaves in a cart: points redeemed go
 * in as a coupon of its own making, `wc_points_redemption_{user}_{time}`.
 * That is paying with points, not a coupon the shop handed out, so the
 * coupon conditions leave it out. A shopper's balance is the extension's
 * own sum of their points.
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
	 * Each account's points, read once a request.
	 *
	 * @var array<int, int>
	 */
	private static array $balances = [];

	/**
	 * Whether Points and Rewards is active.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return class_exists( WC_Points_Rewards_Manager::class );
	}

	/**
	 * An account's points, as Points and Rewards adds them up.
	 *
	 * @param int $user_id The account; a guest has none.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public static function balance( int $user_id ): int {
		if ( $user_id <= 0 || ! self::is_active() ) {
			return 0;
		}

		return self::$balances[ $user_id ] ??= (int) WC_Points_Rewards_Manager::get_users_points( $user_id );
	}

	/**
	 * Forget the balances read, for a request that changes them.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function forget(): void {
		self::$balances = [];
	}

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
