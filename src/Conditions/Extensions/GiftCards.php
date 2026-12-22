<?php
/**
 * Gift Cards Conditions
 *
 * @package     SugarCommerce\WC\Conditions\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Extensions;

use SugarCommerce\WC\Cart\Scope;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Conditions;
use SugarCommerce\WC\Conditions\Data\Money;

/**
 * WooCommerce Gift Cards conditions: paying with gift cards, and buying
 * them. A gift card pays for the order rather than taking money off it,
 * so Order Total stays the total before gift cards.
 *
 * @since 1.0.0
 */
final class GiftCards {

	/**
	 * The conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group = __( 'Gift Cards', 'sugarcommerce' );
		$cards = static fn( Snapshot $cart ): Snapshot => $cart->within( Scope::of( [ 'status:gift_card' ] ) );

		return [
			'wc_gift_cards_used'     => [
				'label'         => __( 'Paid with a Gift Card', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether a gift card, or the gift card balance on the shopper\'s account, pays some of the order. Gift cards are not taken off on the cart page unless your cart page shows them.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->paid_with_gift_cards() > 0 ),
				'required_args' => [ 'cart' ],
			],
			'wc_gift_cards_amount'   => [
				'label'         => __( 'Amount Paid with Gift Cards', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 25.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'How much of the order gift cards pay, tax included. Order Total is the total before they pay it.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): float => $cart->paid_with_gift_cards() ),
				'required_args' => [ 'cart' ],
			],
			'wc_gift_cards_in_cart'  => [
				'label'         => __( 'Buying a Gift Card', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the cart holds a gift card to buy.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->has_gift_card_products() ),
				'required_args' => [ 'cart' ],
			],
			'wc_gift_cards_quantity' => [
				'label'         => __( 'Number of Gift Cards Bought', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 3', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many gift cards the cart holds to buy.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): int => $cards( $cart )->quantity() ),
				'required_args' => [ 'cart' ],
			],
			'wc_gift_cards_value'    => [
				'label'         => __( 'Value of Gift Cards Bought', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 200.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'What the gift cards in the cart come to, with tax if your cart shows prices with tax.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): float => $cards( $cart )->subtotal() ),
				'required_args' => [ 'cart' ],
			],
		];
	}
}
