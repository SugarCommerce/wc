<?php
/**
 * Stand-ins for the WooCommerce extensions the library reads, which the
 * test site does not have: each copies the part of the extension's API
 * the library calls, as the extension's own source has it, with answers a
 * test sets through Stubs\Answers.
 *
 * - WooCommerce Subscriptions: WC_Subscriptions_Product reads the same
 *   product meta; a product counts as a subscription by its period, where
 *   the real one checks the product type, which only it registers.
 *   wcs_get_users_subscriptions() reads the signed-in user for 0, as the
 *   real one does.
 * - EU VAT Number, Product Add-Ons: their classes, which mark them active.
 * - Points and Rewards: the manager's balance.
 * - Product Vendors: its taxonomy, registered on init at 9 as it is.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

use SugarCommerce\WC\Tests\Stubs\Answers;

// phpcs:disable Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO

/**
 * WooCommerce Subscriptions' product helper.
 */
class WC_Subscriptions_Product {

	/**
	 * Whether a product is a subscription.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return bool
	 */
	public static function is_subscription( $product ): bool {
		return '' !== self::get_period( $product );
	}

	/**
	 * Its billing period.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return string
	 */
	public static function get_period( $product ): string {
		return (string) $product->get_meta( '_subscription_period' );
	}

	/**
	 * Its trial's length.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return int
	 */
	public static function get_trial_length( $product ): int {
		return (int) $product->get_meta( '_subscription_trial_length' );
	}

	/**
	 * Its sign-up fee.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return float
	 */
	public static function get_sign_up_fee( $product ): float {
		return (float) $product->get_meta( '_subscription_sign_up_fee' );
	}
}

/**
 * A subscription: an order of its own kind, with its own statuses.
 */
class WC_Subscription extends WC_Order {

	/**
	 * Its statuses, as Subscriptions lists them.
	 *
	 * @return string[]
	 */
	public function get_valid_statuses() {
		return [ 'wc-pending', 'wc-active', 'wc-on-hold', 'wc-cancelled', 'wc-switched', 'wc-expired', 'wc-pending-cancel' ];
	}
}

/**
 * An account's subscriptions.
 *
 * @param int $user_id The account; 0 for the signed-in user.
 *
 * @return array
 */
function wcs_get_users_subscriptions( $user_id = 0 ) {
	if ( 0 === $user_id ) {
		$user_id = get_current_user_id();
	}

	return Answers::$subscriptions[ $user_id ] ?? [];
}

/**
 * Whether an order is one of these kinds of subscription order.
 *
 * @param WC_Order        $order      The order.
 * @param string|string[] $order_type The kinds.
 *
 * @return bool
 */
function wcs_order_contains_subscription( $order, $order_type = [ 'parent', 'resubscribe', 'switch' ] ) {
	return [] !== array_intersect( (array) $order_type, Answers::$order_kinds[ $order->get_id() ] ?? [] );
}

/**
 * Whether something is a subscription.
 *
 * @param mixed $subscription The thing.
 *
 * @return bool
 */
function wcs_is_subscription( $subscription ) {
	return $subscription instanceof WC_Subscription;
}

/**
 * WooCommerce EU VAT Number.
 */
class WC_EU_VAT_Number {}

/**
 * WooCommerce Product Add-Ons.
 */
class WC_Product_Addons {}

/**
 * WooCommerce Points and Rewards' manager.
 */
class WC_Points_Rewards_Manager {

	/**
	 * An account's points.
	 *
	 * @param int $user_id The account.
	 *
	 * @return int
	 */
	public static function get_users_points( $user_id ) {
		return Answers::$points[ $user_id ] ?? 0;
	}
}

add_action(
	'init',
	static function (): void {
		register_taxonomy( 'wcpv_product_vendors', [ 'product' ], [ 'public' => false ] );
	},
	9
);
