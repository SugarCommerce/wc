<?php
/**
 * Subscriptions Conditions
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
use SugarCommerce\WC\Conditions\Data\Options;
use SugarCommerce\WC\Extensions\Subscriptions as Reader;
use WC_Order;

/**
 * WooCommerce Subscriptions conditions: what is in the cart, what paying
 * for it is, whether the cart works out a future payment, the shopper's
 * active subscriptions, and what kind of subscription order an order is.
 *
 * @since 1.0.0
 */
final class Subscriptions {

	/**
	 * The conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group = __( 'Subscriptions', 'sugarcommerce' );

		return [
			'wc_subscriptions_in_cart'       => [
				'label'         => __( 'Has a Subscription', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether an item in the cart is a subscription.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->has_subscription() ),
				'required_args' => [ 'cart' ],
			],
			'wc_subscriptions_period'        => [
				'label'         => __( 'Billing Period', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select periods...', 'sugarcommerce' ),
				'description'   => __( 'Whether the subscriptions in the cart are billed by the day, week, month or year. Every three months counts as monthly.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::subscription_periods(),
				'operators'     => Operators::collection(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): array => $cart->subscription_periods() ),
				'required_args' => [ 'cart' ],
			],
			'wc_subscriptions_trial'         => [
				'label'         => __( 'Has a Free Trial', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether a subscription in the cart starts with a free trial.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->has_trial() ),
				'required_args' => [ 'cart' ],
			],
			'wc_subscriptions_sign_up_fee'   => [
				'label'         => __( 'Has a Sign-Up Fee', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether a subscription in the cart has a sign-up fee.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->has_sign_up_fee() ),
				'required_args' => [ 'cart' ],
			],
			'wc_subscriptions_payment'       => [
				'label'         => __( 'Paying for', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select payments...', 'sugarcommerce' ),
				'description'   => __( 'What the shopper is paying for: a new subscription, a renewal (early or after a failed payment), coming back to an ended one, switching to another, or a first payment left unpaid.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::subscription_payments(),
				'operators'     => Operators::collection(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): array => $cart->subscription_kinds() ),
				'required_args' => [ 'cart' ],
			],
			'wc_subscriptions_future'        => [
				'label'         => __( 'Working Out a Future Payment', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Subscriptions works out each future payment in a cart of its own. Yes there; no for what is paid today. A fee added where this is yes is charged on every renewal.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->recurring ),
				'required_args' => [ 'cart' ],
			],
			'wc_subscriptions_active'        => [
				'label'         => __( 'Active Subscriptions', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 1', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many active subscriptions the signed-in shopper has. A guest has none.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): int => Reader::customer( $cart->user_id )['active'] ),
				'required_args' => [ 'cart' ],
			],
			'wc_subscriptions_subscribed_to' => [
				'label'         => __( 'Subscribed to', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'ajax',
				'multiple'      => true,
				'placeholder'   => __( 'Search products...', 'sugarcommerce' ),
				'description'   => __( 'The products in the signed-in shopper\'s active subscriptions.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'ajax'          => static fn( ?string $search, ?array $ids ): array => Options::products( $search, $ids ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): array => Reader::customer( $cart->user_id )['products'] ),
				'required_args' => [ 'cart' ],
			],
			'wc_order_subscription'          => [
				'label'         => __( 'Subscription Order', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select kinds...', 'sugarcommerce' ),
				'description'   => __( 'What the order is to its subscription: the one that started it, a renewal, a resubscribe or a switch. An ordinary order is none of them.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::subscription_orders(),
				'operators'     => Operators::collection(),
				'compare_value' => Conditions::reading_order( static fn( WC_Order $order ): array => Reader::order_kinds( $order ) ),
				'required_args' => [ 'order' ],
			],
		];
	}
}
