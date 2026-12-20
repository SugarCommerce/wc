<?php
/**
 * Items Conditions
 *
 * @package     SugarCommerce\WC\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions;

use SugarCommerce\Conditions\Options\Units;
use SugarCommerce\WC\Cart\Scope;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Data\ItemPicks;
use SugarCommerce\WC\Conditions\Data\Money;

/**
 * Measures over part of the cart: the quantity, spend, weight and share
 * of the items a rule picks -- by category, tag, brand, attribute value,
 * shipping class, product, type or status. "Weight of the Items in Bulky",
 * "spend on Shirts", "every item is a download" (a share of 100%).
 *
 * @since 1.0.0
 */
final class Items {

	/**
	 * Every items condition.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$common = [
			'group'         => __( 'Items', 'sugarcommerce' ),
			'type'          => 'scoped_number',
			'ajax'          => [ ItemPicks::class, 'options' ],
			'placeholder'   => __( 'Which items…', 'sugarcommerce' ),
			'min'           => 0,
			'required_args' => [ 'cart' ],
		];

		$picks = __( 'Pick categories, tags, brands, attribute values, shipping classes, products, types or statuses. Picks of one kind are alternatives (Shirts or Hoodies); different kinds narrow it (Shirts on sale).', 'sugarcommerce' );

		return [
			'wc_items_quantity' => $common + [
				'label'         => __( 'Quantity of the Items in', 'sugarcommerce' ),
				'step'          => 1,
				/* translators: %s: how picking items works */
				'description'   => sprintf( __( 'How many of the items picked are in the cart. %s', 'sugarcommerce' ), $picks ),
				'compare_value' => self::measuring( static fn( Snapshot $items ): int => $items->quantity() ),
			],
			'wc_items_subtotal' => $common + [
				'label'         => __( 'Spend on the Items in', 'sugarcommerce' ),
				'step'          => Money::step(),
				/* translators: %s: how picking items works */
				'description'   => sprintf( __( 'What the items picked come to before coupons, with tax if your cart shows prices with tax. %s', 'sugarcommerce' ), $picks ),
				'compare_value' => self::measuring( static fn( Snapshot $items ): float => $items->subtotal() ),
			],
			'wc_items_weight'   => $common + [
				'label'         => __( 'Weight of the Items in', 'sugarcommerce' ),
				'step'          => 0.001,
				'units'         => Units::get_weight(),
				/* translators: %s: how picking items works */
				'description'   => sprintf( __( 'What the items picked weigh together. %s', 'sugarcommerce' ), $picks ),
				'compare_value' => self::measuring( static fn( Snapshot $items, array $args ): float => $items->weight( (string) ( $args['_unit'] ?? '' ) ) ),
			],
			'wc_items_share'    => $common + [
				'label'         => __( 'Share of the Items in (%)', 'sugarcommerce' ),
				'step'          => 0.01,
				'max'           => 100,
				/* translators: %s: how picking items works */
				'description'   => sprintf( __( 'What part of the cart\'s items, by quantity, the items picked are: 100 when every item is, 0 when none is. %s', 'sugarcommerce' ), $picks ),
				'compare_value' => Conditions::reading(
					static function ( Snapshot $cart, mixed $value, array $args ): ?float {
						$all = $cart->quantity();

						return $all > 0 ? $cart->within( self::scope( $args ) )->quantity() / $all * 100 : null;
					}
				),
			],
			'wc_items_products' => $common + [
				'label'         => __( 'Different Products in', 'sugarcommerce' ),
				'step'          => 1,
				/* translators: %s: how picking items works */
				'description'   => sprintf( __( 'How many different products among the items picked: two shirts of one kind count once. %s', 'sugarcommerce' ), $picks ),
				'compare_value' => self::measuring( static fn( Snapshot $items ): int => $items->distinct_products() ),
			],
		];
	}

	/**
	 * A `compare_value` that measures the items picked.
	 *
	 * @param callable $measure `fn( Snapshot $items, array $args ): int|float`.
	 *
	 * @return callable
	 * @since 1.0.0
	 */
	private static function measuring( callable $measure ): callable {
		return Conditions::reading( static fn( Snapshot $cart, mixed $value, array $args ): int|float => $measure( $cart->within( self::scope( $args ) ), $args ) );
	}

	/**
	 * The rule's picks.
	 *
	 * @param array $args The arguments, with `_scope`.
	 *
	 * @return Scope
	 * @since 1.0.0
	 */
	private static function scope( array $args ): Scope {
		return Scope::of( (array) ( $args['_scope'] ?? [] ) );
	}
}
