<?php
/**
 * Clock
 *
 * @package     SugarCommerce\WC\Cart
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Cart;

/**
 * When the shopper's cart was started: the time the first item went in,
 * kept in WooCommerce's session until the cart is emptied. A checkout a
 * few seconds after the first item is a script's, not a person's.
 *
 * Two plugins bundling this library keep the same session key, which is
 * the same answer: the first to hear the add-to-cart writes it.
 *
 * @since 1.0.0
 */
final class Clock {

	/**
	 * The session key.
	 *
	 * @since 1.0.0
	 */
	public const string KEY = 'sugarcommerce_wc_cart_started';

	/**
	 * Start the clock with the first item, stop it when the cart empties.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function hooks(): void {
		if ( false === has_action( 'woocommerce_add_to_cart', [ self::class, 'start' ] ) ) {
			add_action( 'woocommerce_add_to_cart', [ self::class, 'start' ] );
			add_action( 'woocommerce_cart_emptied', [ self::class, 'stop' ] );
		}
	}

	/**
	 * Note the time, unless the cart was started already.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function start(): void {
		if ( null !== WC()->session && self::started() <= 0 ) {
			WC()->session->set( self::KEY, time() );
		}
	}

	/**
	 * Forget it: the next item starts a new cart.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function stop(): void {
		if ( null !== WC()->session ) {
			WC()->session->set( self::KEY, null );
		}
	}

	/**
	 * When the cart was started.
	 *
	 * @return int A Unix time; 0 when not known.
	 * @since 1.0.0
	 */
	public static function started(): int {
		return null === WC()->session ? 0 : (int) WC()->session->get( self::KEY, 0 );
	}
}
