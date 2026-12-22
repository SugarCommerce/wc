<?php
/**
 * WooCommerce Memberships
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

use SugarCommerce\Sanitize\Cast;
use WC_Memberships_Membership_Plan;
use WC_Memberships_User_Membership;

/**
 * What WooCommerce Memberships knows of a shopper, read through its own
 * functions: the plans they have access to now, and when they first
 * became a member of any plan.
 *
 * Access is as Memberships gives it: a membership that is active,
 * complimentary, in a free trial or pending cancellation
 * (`get_active_access_membership_statuses()`, which a shop can filter);
 * not one delayed, paused, expired or cancelled. Every membership of the
 * account is read in one query and sorted here, rather than asked about
 * plan by plan.
 *
 * Member discounts change a product's price where WooCommerce reads it,
 * so a cart's amounts already have them: nothing is read for them here.
 *
 * @since 1.0.0
 */
final class Memberships {

	/**
	 * Each account's memberships, read once a request.
	 *
	 * @var array<int, array{plans: int[], since: int}>
	 */
	private static array $customers = [];

	/**
	 * Whether Memberships is active.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return function_exists( 'wc_memberships_get_user_memberships' ) && function_exists( 'wc_memberships' );
	}

	/**
	 * An account's memberships: the plans it has access to now, and when
	 * its first membership of any plan, in any status, started.
	 *
	 * @param int $user_id The account; a guest has none.
	 *
	 * @return array{plans: int[], since: int} `since` a Unix time, 0 for never a member.
	 * @since 1.0.0
	 */
	public static function customer( int $user_id ): array {
		// Memberships reads 0 as the signed-in user: a guest is never asked.
		if ( $user_id <= 0 || ! self::is_active() ) {
			return [
				'plans' => [],
				'since' => 0,
			];
		}

		if ( isset( self::$customers[ $user_id ] ) ) {
			return self::$customers[ $user_id ];
		}

		$access = (array) wc_memberships()->get_user_memberships_instance()->get_active_access_membership_statuses();
		$plans  = [];
		$starts = [];

		foreach ( (array) wc_memberships_get_user_memberships( $user_id ) as $membership ) {
			if ( ! $membership instanceof WC_Memberships_User_Membership ) {
				continue;
			}

			$start = (int) $membership->get_start_date( 'timestamp' );

			if ( $start > 0 ) {
				$starts[] = $start;
			}

			if ( $membership->has_status( $access ) ) {
				$plans[] = (int) $membership->get_plan_id();
			}
		}

		self::$customers[ $user_id ] = [
			'plans' => Cast::ids( $plans ),
			'since' => [] === $starts ? 0 : min( $starts ),
		];

		return self::$customers[ $user_id ];
	}

	/**
	 * The shop's membership plans, by id: the ones published, as
	 * Memberships lists them.
	 *
	 * @return array<int, string> Plan id => its name.
	 * @since 1.0.0
	 */
	public static function plans(): array {
		if ( ! self::is_active() || ! function_exists( 'wc_memberships_get_membership_plans' ) ) {
			return [];
		}

		$plans = [];

		foreach ( (array) wc_memberships_get_membership_plans() as $plan ) {
			if ( $plan instanceof WC_Memberships_Membership_Plan ) {
				$plans[ (int) $plan->get_id() ] = (string) $plan->get_name();
			}
		}

		return $plans;
	}

	/**
	 * Forget the memberships read, for a request that changes them.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function forget(): void {
		self::$customers = [];
	}
}
