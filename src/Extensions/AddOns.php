<?php
/**
 * Product Add-Ons
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

use WC_Order_Item_Product;
use WC_Product_Addons;

/**
 * The add-ons a shopper chose, as WooCommerce Product Add-Ons keeps them:
 * on the cart item as `addons`, each with its `name`, and on the order
 * item as `_pao_ids`, each with its name as `key`.
 *
 * @since 1.0.0
 */
final class AddOns {

	/**
	 * Whether Product Add-Ons is active.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return class_exists( WC_Product_Addons::class );
	}

	/**
	 * The add-ons chosen for a cart line, by name.
	 *
	 * @param array $item The cart item.
	 *
	 * @return array<string, mixed> Line arguments.
	 * @since 1.0.0
	 */
	public static function cart_item( array $item ): array {
		return self::named( (array) ( $item['addons'] ?? [] ), 'name' );
	}

	/**
	 * The add-ons an order line was bought with, by name.
	 *
	 * @param WC_Order_Item_Product $item The order item.
	 *
	 * @return array<string, mixed> Line arguments.
	 * @since 1.0.0
	 */
	public static function order_item( WC_Order_Item_Product $item ): array {
		return self::named( (array) $item->get_meta( '_pao_ids' ), 'key' );
	}

	/**
	 * The names in a list of add-ons.
	 *
	 * @param array  $addons The add-ons.
	 * @param string $key    Where each keeps its name.
	 *
	 * @return array<string, mixed> Line arguments; none without any.
	 * @since 1.0.0
	 */
	private static function named( array $addons, string $key ): array {
		if ( ! self::is_active() ) {
			return [];
		}

		$names = [];

		foreach ( $addons as $addon ) {
			if ( is_array( $addon ) && is_string( $addon[ $key ] ?? null ) && '' !== trim( $addon[ $key ] ) ) {
				$names[] = trim( $addon[ $key ] );
			}
		}

		return [] === $names ? [] : [ 'addons' => array_values( array_unique( $names ) ) ];
	}
}
