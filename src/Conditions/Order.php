<?php
/**
 * Order Conditions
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
use SugarCommerce\Conditions\Operators;
use SugarCommerce\Conditions\Options\Periods;
use SugarCommerce\WC\Conditions\Data\Money;
use SugarCommerce\WC\Conditions\Data\Options;
use WC_Order;

/**
 * What only a placed order has: its status, where it came from, its
 * currency, its note, what was refunded, how old it is.
 *
 * Its items, amounts, addresses, coupons and methods are asked about with
 * the cart, address and checkout conditions, judged against the order's
 * own snapshot ({@see \SugarCommerce\WC\Cart\Reader::order_args()}), so one
 * rule means the same at the checkout and after it.
 *
 * @since 1.0.0
 */
final class Order {

	/**
	 * The order conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group    = __( 'Order', 'sugarcommerce' );
		$required = [ 'order' ];

		return [
			'wc_order_status'      => [
				'label'         => __( 'Status', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select statuses...', 'sugarcommerce' ),
				'description'   => __( 'The order\'s status.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::order_statuses(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading_order( static fn( WC_Order $order ): string => (string) $order->get_status() ),
				'required_args' => $required,
			],
			'wc_order_is_paid'     => [
				'label'         => __( 'Is Paid', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the order is paid: processing or completed.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_order( static fn( WC_Order $order ): bool => (bool) $order->is_paid() ),
				'required_args' => $required,
			],
			'wc_order_created_via' => [
				'label'         => __( 'Placed Through', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select where...', 'sugarcommerce' ),
				'description'   => __( 'Where the order was placed: the classic checkout, the block checkout, the admin or the REST API.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::created_via(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading_order( static fn( WC_Order $order ): string => (string) $order->get_created_via() ),
				'required_args' => $required,
			],
			'wc_order_currency'    => [
				'label'         => __( 'Currency', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select currencies...', 'sugarcommerce' ),
				'description'   => __( 'The currency the order was placed in.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::currencies(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading_order( static fn( WC_Order $order ): string => (string) $order->get_currency() ),
				'required_args' => $required,
			],
			'wc_order_has_note'    => [
				'label'         => __( 'Has a Note from the Shopper', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the shopper left a note with the order.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_order( static fn( WC_Order $order ): bool => '' !== trim( (string) $order->get_customer_note() ) ),
				'required_args' => $required,
			],
			'wc_order_refunded'    => [
				'label'         => __( 'Amount Refunded', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 10.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'How much of the order has been refunded so far.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_order( static fn( WC_Order $order ): float => (float) $order->get_total_refunded() ),
				'required_args' => $required,
			],
			'wc_order_age'         => [
				'label'         => __( 'Time Since It Was Placed', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number_unit',
				'units'         => Periods::get_units(),
				'placeholder'   => __( 'e.g. 30', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How long ago the order was placed.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_order(
					static function ( WC_Order $order, mixed $value, array $args ): ?int {
						$created = $order->get_date_created();

						return null === $created ? null : DateTime::get_age_from_timestamp( $created->getTimestamp(), (string) ( $args['_unit'] ?? 'day' ) );
					}
				),
				'required_args' => $required,
			],
		];
	}
}
