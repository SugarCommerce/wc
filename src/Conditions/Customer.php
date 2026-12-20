<?php
/**
 * Customer Conditions
 *
 * @package     SugarCommerce\WC\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions;

use SugarCommerce\Conditions\Helpers\DateTime;
use SugarCommerce\Conditions\Helpers\Velocity as Window;
use SugarCommerce\Conditions\Operators;
use SugarCommerce\Conditions\Options\Periods;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Data\Money;
use SugarCommerce\WC\Conditions\Data\Options;
use SugarCommerce\WC\Orders\History;

/**
 * What the shopper has ordered before: how often, how much, what, and how
 * it went. An account's orders are found by the account, a guest's by
 * their billing email, so a guest's history counts once they type it.
 *
 * These read the `user_id` and `email` arguments, as a cart snapshot and
 * an order both give them ({@see \SugarCommerce\WC\Cart\Snapshot::args()},
 * {@see \SugarCommerce\WC\Cart\Reader::order_args()}); an order being judged
 * is never one of its own earlier orders. sugarcommerce/conditions' own
 * user and email conditions read the same arguments.
 *
 * @since 1.0.0
 */
final class Customer {

	/**
	 * The customer conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group    = __( 'Customer', 'sugarcommerce' );
		$count    = static fn( string $key ): \Closure => static fn( array $args ): ?int => self::fact( $args, $key );
		$required = [ 'email' ];

		return [
			'wc_customer_email'            => [
				'label'         => __( 'Email', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'email',
				'placeholder'   => __( 'e.g. anna@example.com, @example.com, .edu', 'sugarcommerce' ),
				'description'   => __( 'The email the shopper gave: a whole address, @ and a domain for everyone there, or an ending such as .edu. Anyone can type any address, so to give something only to certain people use Account email.', 'sugarcommerce' ),
				'compare_value' => static fn( array $args ): ?string => is_string( $args['email'] ?? null ) ? $args['email'] : null,
				'required_args' => $required,
			],
			'wc_customer_account_email'    => [
				'label'         => __( 'Account email', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'email',
				'placeholder'   => __( 'e.g. anna@example.com, @example.com, .edu', 'sugarcommerce' ),
				'description'   => __( 'The email of the account the shopper is signed in to, which typing at the checkout cannot change. A guest has none, so matches nothing.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): string => $cart->account_email ),
				'required_args' => $required,
			],
			'wc_customer_order_count'      => [
				'label'         => __( 'Orders placed before', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 0', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many orders the shopper has placed before, whatever became of them. 0 is a first order.', 'sugarcommerce' ),
				'compare_value' => $count( 'orders' ),
				'required_args' => $required,
			],
			'wc_customer_paid_orders'      => [
				'label'         => __( 'Paid orders', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 3', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many of the shopper\'s orders were paid: processing or completed.', 'sugarcommerce' ),
				'compare_value' => $count( 'paid' ),
				'required_args' => $required,
			],
			'wc_customer_total_spent'      => [
				'label'         => __( 'Total spent', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 500.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'What the shopper\'s paid orders came to.', 'sugarcommerce' ),
				'compare_value' => static fn( array $args ): ?float => History::summary( $args )['spent'] ?? null,
				'required_args' => $required,
			],
			'wc_customer_average_order'    => [
				'label'         => __( 'Average order', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 40.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'What the shopper\'s paid orders came to on average. A shopper with no paid orders has no average, so a rule asking about it does not apply to them.', 'sugarcommerce' ),
				'compare_value' => static function ( array $args ): ?float {
					$summary = History::summary( $args );

					// To the shop's decimals, as it shows money: three for dinars, none for yen.
					return null === $summary || 0 === $summary['paid'] ? null : round( $summary['spent'] / $summary['paid'], wc_get_price_decimals() );
				},
				'required_args' => $required,
			],
			'wc_customer_last_order'       => [
				'label'         => __( 'Time since the last paid order', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number_unit',
				'units'         => Periods::get_age_units(),
				'placeholder'   => __( 'e.g. 90', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How long ago the shopper last paid for an order: to welcome back someone who has been away. A shopper with no paid orders has no time, so a rule asking about it does not apply to them.', 'sugarcommerce' ),
				'compare_value' => static function ( array $args ): ?int {
					$last = History::summary( $args )['last_paid'] ?? 0;

					return $last > 0 ? DateTime::get_age_from_timestamp( $last, (string) ( $args['_unit'] ?? 'day' ) ) : null;
				},
				'required_args' => $required,
			],
			'wc_customer_recent_orders'    => [
				'label'         => __( 'Orders placed recently', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number_unit',
				'units'         => Periods::get_window_units(),
				'placeholder'   => __( 'e.g. 3', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many orders the shopper placed in the time chosen, whatever became of them.', 'sugarcommerce' ),
				'compare_value' => static fn( array $args ): ?int => History::summary( $args, self::since( $args ) )['orders'] ?? null,
				'required_args' => $required,
			],
			'wc_customer_recent_spend'     => [
				'label'         => __( 'Spent recently', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number_unit',
				'units'         => Periods::get_window_units(),
				'placeholder'   => __( 'e.g. 200.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'What the shopper\'s paid orders came to in the time chosen.', 'sugarcommerce' ),
				'compare_value' => static fn( array $args ): ?float => History::summary( $args, self::since( $args ) )['spent'] ?? null,
				'required_args' => $required,
			],
			'wc_customer_bought'           => [
				'label'         => __( 'Products bought before', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'ajax',
				'multiple'      => true,
				'placeholder'   => __( 'Search products...', 'sugarcommerce' ),
				'description'   => __( 'Whether the shopper has bought these products on a paid order before. A product counts for each of its variations.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'ajax'          => static fn( ?string $search, ?array $ids ): array => Options::products( $search, $ids ),
				'compare_value' => static fn( array $args ): ?array => History::product_ids( $args ),
				'required_args' => $required,
			],
			'wc_customer_bought_categories' => [
				'label'         => __( 'Categories bought from before', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'term',
				'taxonomy'      => 'product_cat',
				'multiple'      => true,
				'placeholder'   => __( 'Search categories...', 'sugarcommerce' ),
				'description'   => __( 'Whether the shopper has bought products from these categories on a paid order before.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => static fn( array $args ): ?array => History::category_ids( $args ),
				'required_args' => $required,
			],
			'wc_customer_refunded_orders'  => [
				'label'         => __( 'Refunded orders', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 2', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many of the shopper\'s orders were refunded in full.', 'sugarcommerce' ),
				'compare_value' => $count( 'refunded' ),
				'required_args' => $required,
			],
			'wc_customer_refund_rate'      => [
				'label'         => __( 'Refund rate (%)', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 25', 'sugarcommerce' ),
				'min'           => 0,
				'max'           => 100,
				'step'          => 1,
				'description'   => __( 'Of the shopper\'s orders that were paid, the share refunded in full. A shopper with none has no rate, so a rule asking about it does not apply to them.', 'sugarcommerce' ),
				'compare_value' => static function ( array $args ): ?float {
					$summary = History::summary( $args );
					$settled = null === $summary ? 0 : $summary['paid'] + $summary['refunded'];

					return 0 === $settled ? null : round( $summary['refunded'] / $settled * 100, 2 );
				},
				'required_args' => $required,
			],
			'wc_customer_failed_orders'    => [
				'label'         => __( 'Failed orders', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 3', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many of the shopper\'s orders failed to take payment.', 'sugarcommerce' ),
				'compare_value' => $count( 'failed' ),
				'required_args' => $required,
			],
		];
	}

	/**
	 * One count from the shopper's history.
	 *
	 * @param array  $args The rule's arguments.
	 * @param string $key  `orders`, `paid`, `refunded` or `failed`.
	 *
	 * @return int|null Null while the shopper is unknown.
	 * @since 1.0.0
	 */
	private static function fact( array $args, string $key ): ?int {
		$summary = History::summary( $args );

		return null === $summary ? null : (int) $summary[ $key ];
	}

	/**
	 * The start of the time a rule chose, as a Unix time.
	 *
	 * @param array $args The rule's arguments: its unit is the window.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private static function since( array $args ): int {
		[ $number, $unit ] = Window::resolve_window( $args );

		return (int) strtotime( sprintf( '-%d %s', $number, $unit ), time() );
	}
}
