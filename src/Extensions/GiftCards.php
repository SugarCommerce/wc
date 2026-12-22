<?php
/**
 * Gift Cards
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

use Throwable;
use WC_Cart;
use WC_GC_Activity_Data;
use WC_GC_Gift_Card;
use WC_GC_Gift_Card_Data;
use WC_GC_Gift_Card_Product;
use WC_Order;
use WC_Product;
use WP_Error;

/**
 * What WooCommerce Gift Cards does to a cart and an order, read through
 * its own objects, and the gift cards a plugin gives away.
 *
 * A gift card is a way to pay, not a discount: once WooCommerce has added
 * the cart up, Gift Cards takes what the cards applied (and the account's
 * balance) cover off the cart's total and keeps each card's share in the
 * session. On the order each card is an order item of its own type,
 * `gift_card`, and the order's total is what is left to pay -- 0 when the
 * cards cover it all, so WooCommerce marks it paid. The readers add the
 * cards back, so an order's total means the same with them or without.
 *
 * Gift Cards takes nothing off on the classic cart page unless the shop
 * turned its cart page features on, nor in a Subscriptions cart working
 * out a future payment, nor in a cart buying a gift card (cards cannot buy
 * cards): there nothing is paid with gift cards.
 *
 * A gift card is a product with Gift Cards' own setting on, a simple or
 * variable product.
 *
 * @since 1.0.0
 */
final class GiftCards {

	/**
	 * The order item type of a gift card used.
	 *
	 * @since 1.0.0
	 */
	public const string ITEM_TYPE = 'gift_card';

	/**
	 * The force-send action Gift Cards sends its "gift card received"
	 * email on, for a card with or without an order.
	 *
	 * @since 1.0.0
	 */
	public const string SEND_ACTION = 'woocommerce_gc_force_send_gift_card_to_customer';

	/**
	 * Whether Gift Cards is active.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return function_exists( 'WC_GC' ) && class_exists( WC_GC_Gift_Card_Product::class );
	}

	/**
	 * Whether a product is a gift card: a variation as its product.
	 *
	 * @param WC_Product $product The product or variation.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_product( WC_Product $product ): bool {
		return self::is_active() && (bool) WC_GC_Gift_Card_Product::is_gift_card( $product );
	}

	/**
	 * What gift cards pay of a cart, as Gift Cards last worked it out: the
	 * cards applied by code and the account's balance together.
	 *
	 * @param WC_Cart $cart The cart.
	 *
	 * @return float 0 where Gift Cards takes nothing off.
	 * @since 1.0.0
	 */
	public static function cart_used( WC_Cart $cart ): float {
		// wc_gc_is_ui_disabled() is true when the features are ON (its
		// name reads the other way): only then did Gift Cards take its
		// share off this page's total.
		if ( ! self::is_active() || ! empty( $cart->recurring_cart_key ?? null ) || null === WC()->session || ! wc_gc_is_ui_disabled() ) {
			return 0.0;
		}

		$used = 0.0;

		foreach ( (array) WC_GC()->giftcards->get() as $card ) {
			$used += is_array( $card ) ? (float) ( $card['amount'] ?? 0 ) : 0.0;
		}

		return $used;
	}

	/**
	 * What gift cards paid of an order: its gift card items.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public static function order_used( WC_Order $order ): float {
		if ( ! self::is_active() ) {
			return 0.0;
		}

		$used = 0.0;

		foreach ( $order->get_items( self::ITEM_TYPE ) as $item ) {
			$used += method_exists( $item, 'get_amount' ) ? (float) $item->get_amount() : 0.0;
		}

		return $used;
	}

	/**
	 * Give a gift card away, with no order: made as Gift Cards' own REST
	 * API makes one (its code generated and checked unique, its balance
	 * full, an "issued" entry in its activity), then, when asked, sent with
	 * Gift Cards' own "gift card received" email.
	 *
	 * Saving a card outside a shopper's visit -- a payment webhook, a
	 * scheduled job -- makes Gift Cards forget the codes shoppers have
	 * applied and not yet paid with, as its own admin and REST API do.
	 *
	 * @param array $card {
	 *     The card.
	 *
	 *     @type float  $amount    What it is worth, in the shop's currency (or `currency`).
	 *     @type string $recipient The email it is for.
	 *     @type string $sender    Who it is from, as the email names them.
	 *     @type string $sender_email The sender's email; '' for none.
	 *     @type string $message   A message printed on it; '' for none.
	 *     @type int    $expires   When it expires, a Unix time; 0 for never.
	 *     @type int    $account   An account to add it to, whose balance then pays at the checkout, where the shop allows that; 0 for none.
	 *     @type string $currency  Its currency; the shop's when ''.
	 *     @type bool   $send      Whether to email it now. Default true.
	 * }
	 *
	 * @return int|WP_Error The card's id.
	 * @since 1.0.0
	 */
	public static function issue( array $card ): int|WP_Error {
		if ( ! self::is_active() ) {
			return new WP_Error( 'sugarcommerce_wc_gift_cards_inactive', __( 'WooCommerce Gift Cards is not active.', 'sugarcommerce' ) );
		}

		$amount = round( (float) ( $card['amount'] ?? 0 ), wc_get_price_decimals() );

		if ( $amount <= 0 ) {
			return new WP_Error( 'sugarcommerce_wc_gift_card_amount', __( 'A gift card must be worth more than 0.', 'sugarcommerce' ) );
		}

		foreach ( [ 'recipient', 'sender_email' ] as $field ) {
			$email = trim( (string) ( $card[ $field ] ?? '' ) );

			if ( '' !== $email && ! is_email( $email ) ) {
				/* translators: %s: what was given as an email address */
				return new WP_Error( 'sugarcommerce_wc_gift_card_email', sprintf( __( '%s is not an email address.', 'sugarcommerce' ), $email ) );
			}
		}

		$args = [
			'balance'       => $amount,
			'recipient'     => sanitize_email( (string) ( $card['recipient'] ?? '' ) ),
			'sender'        => sanitize_text_field( (string) ( $card['sender'] ?? '' ) ),
			'sender_email'  => sanitize_email( (string) ( $card['sender_email'] ?? '' ) ),
			'message'       => sanitize_textarea_field( (string) ( $card['message'] ?? '' ) ),
			'expire_date'   => max( 0, (int) ( $card['expires'] ?? 0 ) ),
			'deliver_date'  => 0,
			'order_id'      => 0,
			'order_item_id' => 0,
			'currency'      => (string) ( $card['currency'] ?? '' ) ?: get_woocommerce_currency(),
		];

		try {
			// Gives a new card its code, its full balance and its date.
			WC_GC()->db->giftcards->validate( $args );

			$data = new WC_GC_Gift_Card_Data( $args );
			$data->add_meta( '_currency', $args['currency'] );
			$data->save();
		} catch ( Throwable $error ) {
			return new WP_Error( 'sugarcommerce_wc_gift_card_not_made', $error->getMessage() );
		}

		$id = (int) $data->get_id();

		if ( $id <= 0 ) {
			return new WP_Error( 'sugarcommerce_wc_gift_card_not_made', __( 'The gift card could not be saved.', 'sugarcommerce' ) );
		}

		self::log_issued( $data );

		if ( (int) ( $card['account'] ?? 0 ) > 0 ) {
			self::add_to_account( $data, (int) $card['account'] );
		}

		if ( (bool) ( $card['send'] ?? true ) ) {
			do_action( self::SEND_ACTION, $id );
		}

		return $id;
	}

	/**
	 * Switch off a card given away, unless some of it has been spent: a
	 * card partly used stays, so the shopper keeps what they paid with it.
	 *
	 * @param int $id The card.
	 *
	 * @return bool Whether it was switched off; false when partly spent, already off or not found.
	 * @since 1.0.0
	 */
	public static function void( int $id ): bool {
		$data = self::card( $id );

		if ( null === $data || ! $data->is_active() || (float) $data->get_balance() < (float) $data->get_initial_balance() ) {
			return false;
		}

		$data->set_active( 'off' );
		$data->save();

		return true;
	}

	/**
	 * What is left on a card.
	 *
	 * @param int $id The card.
	 *
	 * @return float|null Null when there is no such card.
	 * @since 1.0.0
	 */
	public static function balance( int $id ): ?float {
		$data = self::card( $id );

		return null === $data ? null : (float) $data->get_balance();
	}

	/**
	 * A card, read through Gift Cards.
	 *
	 * @param int $id The card.
	 *
	 * @return WC_GC_Gift_Card_Data|null
	 * @since 1.0.0
	 */
	private static function card( int $id ): ?WC_GC_Gift_Card_Data {
		if ( $id <= 0 || ! self::is_active() ) {
			return null;
		}

		$data = new WC_GC_Gift_Card_Data( $id );

		return $data->get_id() > 0 ? $data : null;
	}

	/**
	 * Add a card to an account's balance, where the shop allows it. One
	 * Gift Cards refuses to add is still a good card, used by its code: it
	 * is saved by then, so failing here would have it made again.
	 *
	 * @param WC_GC_Gift_Card_Data $data    The card.
	 * @param int                  $user_id The account.
	 *
	 * @return bool Whether it was added.
	 * @since 1.0.0
	 */
	private static function add_to_account( WC_GC_Gift_Card_Data $data, int $user_id ): bool {
		try {
			return (bool) ( new WC_GC_Gift_Card( $data ) )->redeem( $user_id );
		} catch ( Throwable ) {
			return false;
		}
	}

	/**
	 * Write the "issued" entry in Gift Cards' activity, as it writes one for
	 * every card it makes.
	 *
	 * @param WC_GC_Gift_Card_Data $data The card.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function log_issued( WC_GC_Gift_Card_Data $data ): void {
		$activity = new WC_GC_Activity_Data();
		$activity->set_all(
			[
				'type'       => 'issued',
				'user_id'    => 0,
				'user_email' => $data->get_sender_email(),
				'object_id'  => 0,
				'gc_id'      => $data->get_id(),
				'gc_code'    => $data->get_code(),
				'amount'     => $data->get_initial_balance(),
				'date'       => $data->get_date_created(),
			]
		);
		$activity->save();
	}
}
