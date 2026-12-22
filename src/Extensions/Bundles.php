<?php
/**
 * Product Bundles
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

use WC_Bundled_Item;
use WC_Order_Item_Product;
use WC_Product;
use WC_Product_Bundle;

/**
 * How WooCommerce Product Bundles keeps a bundle: the bundle is a cart
 * line of its own (type `bundle`, carrying only its base price), and each
 * product in it is another line, its quantity already the bundle's times
 * its own, priced 0 unless the bundle prices it on its own. A bundled line
 * names its bundle's cart key under `bundled_by`; an order item keeps the
 * same keys as meta, `_bundled_by` pointing at the bundle's
 * `_bundle_cart_key`.
 *
 * A product shipped inside the bundle is made virtual and weightless in
 * the cart; Bundles keeps its weight aside (`bundled_weight`) and adds it
 * to the bundle's own when the bundle's weight is aggregated, in the
 * shipping packages and on the order (`_bundle_weight`, for one bundle).
 *
 * Keys are read straight from the cart item and the order item, as
 * Bundles' own `wc_pb_*` helpers read them, so an order placed with a
 * bundle still reads as one after Bundles is switched off.
 *
 * @since 1.0.0
 */
final class Bundles {

	/**
	 * The product type of a bundle.
	 *
	 * @since 1.0.0
	 */
	public const string TYPE = 'bundle';

	/**
	 * The cart item key a bundled line names its bundle's cart key under.
	 *
	 * @since 1.0.0
	 */
	public const string CART_PARENT = 'bundled_by';

	/**
	 * The order item meta a bundled item names its bundle under.
	 *
	 * @since 1.0.0
	 */
	public const string ORDER_PARENT = '_bundled_by';

	/**
	 * The order item meta every bundle line keeps its own cart key under.
	 *
	 * @since 1.0.0
	 */
	public const string ORDER_KEY = '_bundle_cart_key';

	/**
	 * The order item meta a shipped bundle keeps its weight under: one
	 * bundle's, with what is packed inside it.
	 *
	 * @since 1.0.0
	 */
	public const string ORDER_WEIGHT = '_bundle_weight';

	/**
	 * The order item meta saying whether a bundled item was shipped on its
	 * own: `no` for one packed inside the bundle.
	 *
	 * @since 1.0.0
	 */
	public const string ORDER_SHIPS = '_bundled_item_needs_shipping';

	/**
	 * Whether Product Bundles is active.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return class_exists( WC_Product_Bundle::class ) && function_exists( 'WC_PB' );
	}

	/**
	 * What a product packed inside its bundle adds to the bundle's weight,
	 * for one: its weight when the bundle's weight is aggregated, as
	 * Bundles set it aside in the cart; 0 otherwise.
	 *
	 * @param WC_Product $product The bundled line's product.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public static function packed_weight( WC_Product $product ): float {
		return self::is_active() ? (float) WC_PB()->product_data->get( $product, 'bundled_weight' ) : 0.0;
	}

	/**
	 * What one bundle holds when the shopper changes nothing: each product
	 * in it but the optional ones not ticked by default, for a cart made up
	 * to test rules.
	 *
	 * @param WC_Product $product The bundle.
	 *
	 * @return array<int, array{product: WC_Product, quantity: int, price: float, packed: bool, weight: float}>
	 *         Each content for one bundle: its unit price as the bundle charges it, whether it
	 *         ships inside the bundle, and what it adds to the bundle's weight.
	 * @since 1.0.0
	 */
	public static function contents( WC_Product $product ): array {
		if ( ! $product instanceof WC_Product_Bundle ) {
			return [];
		}

		$contents = [];

		foreach ( (array) $product->get_bundled_items() as $item ) {
			$bundled = $item instanceof WC_Bundled_Item ? $item->get_product() : null;

			if ( ! $bundled instanceof WC_Product || ( $item->is_optional() && ! $item->is_optional_checked() ) ) {
				continue;
			}

			$packed = ! $item->is_shipped_individually() && $bundled->needs_shipping();

			$contents[] = [
				'product'  => $bundled,
				'quantity' => max( 1, (int) $item->get_quantity( 'default' ) ),
				'price'    => $item->is_priced_individually() ? (float) $item->get_raw_price( $bundled, 'cart' ) : 0.0,
				'packed'   => $packed,
				'weight'   => $packed && $item->is_weight_aggregated( $bundled ) ? (float) $bundled->get_weight() : 0.0,
			];
		}

		return $contents;
	}

	/**
	 * Whether an order item was packed inside its bundle: Bundles marked it
	 * as not shipped on its own, though the product itself ships.
	 *
	 * @param WC_Order_Item_Product $item    The order item.
	 * @param WC_Product            $product Its product.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function order_packed( WC_Order_Item_Product $item, WC_Product $product ): bool {
		return 'no' === $item->get_meta( self::ORDER_SHIPS, true ) && $product->needs_shipping();
	}
}
