<?php
/**
 * Memberships Conditions
 *
 * @package     SugarCommerce\WC\Conditions\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Extensions;

use SugarCommerce\Conditions\Helpers\DateTime;
use SugarCommerce\Conditions\Operators;
use SugarCommerce\Conditions\Options\Periods;
use SugarCommerce\WC\Conditions\Data\Options;
use SugarCommerce\WC\Extensions\Memberships as Reader;

/**
 * WooCommerce Memberships conditions: the plans the signed-in shopper has
 * access to, and how long they have been a member. They read who is
 * buying, the `user_id` argument, so they judge a cart, an order and a
 * shopper alone alike.
 *
 * @since 1.0.0
 */
final class Memberships {

	/**
	 * The conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group = __( 'Memberships', 'sugarcommerce' );

		return [
			'wc_memberships_plans'        => [
				'label'         => __( 'Active Membership Plan', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select plans...', 'sugarcommerce' ),
				'description'   => __( 'The plans the signed-in shopper has access to now: active, complimentary, in a free trial or pending cancellation. A paused, expired or cancelled membership is not. A guest has none.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::membership_plans(),
				'operators'     => Operators::collection(),
				'compare_value' => static fn( array $args ): array => array_map( 'strval', Reader::customer( (int) ( $args['user_id'] ?? 0 ) )['plans'] ),
				'required_args' => [ 'user_id' ],
			],
			'wc_memberships_member_since' => [
				'label'         => __( 'Time as a Member', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number_unit',
				'units'         => Periods::get_age_units(),
				'placeholder'   => __( 'e.g. 12', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How long ago the signed-in shopper first became a member of any plan, whether or not that membership is still going. Someone who has never been a member has no time, so a rule asking about it does not apply to them.', 'sugarcommerce' ),
				'compare_value' => static function ( array $args ): ?int {
					$since = Reader::customer( (int) ( $args['user_id'] ?? 0 ) )['since'];

					return $since > 0 ? DateTime::get_age_from_timestamp( $since, (string) ( $args['_unit'] ?? 'day' ) ) : null;
				},
				'required_args' => [ 'user_id' ],
			],
		];
	}
}
