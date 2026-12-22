<?php
/**
 * Composite Products
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

use WC_CP_Component;
use WC_CP_Product;
use WC_Order_Item_Product;
use WC_Product;
use WC_Product_Composite;

/**
 * How WooCommerce Composite Products keeps a composite: as Product
 * Bundles keeps a bundle ({@see Bundles}), under its own keys. The
 * composite is a line (type `composite`, carrying its base price); the
 * product chosen for each component is another line, naming the
 * composite's cart key under `composite_parent`, and on the order
 * `_composite_parent` pointing at the composite's `_composite_cart_key`.
 * A product packed inside the composite keeps its weight aside in the cart
 * (`composited_weight`); the order keeps the composite's weight with it
 * (`_composite_weight`).
 *
 * A component's choice can be a bundle: that line is part of the
 * composite and holds the bundle's own products, which name only their
 * bundle.
 *
 * @since 1.0.0
 */
final class Composites {

	/**
	 * The product type of a composite.
	 *
	 * @since 1.0.0
	 */
	public const string TYPE = 'composite';

	/**
	 * The cart item key a component's line names its composite's cart key under.
	 *
	 * @since 1.0.0
	 */
	public const string CART_PARENT = 'composite_parent';

	/**
	 * The order item meta a component's item names its composite under.
	 *
	 * @since 1.0.0
	 */
	public const string ORDER_PARENT = '_composite_parent';

	/**
	 * The order item meta every composite line keeps its own cart key under.
	 *
	 * @since 1.0.0
	 */
	public const string ORDER_KEY = '_composite_cart_key';

	/**
	 * The order item meta a shipped composite keeps its weight under: one
	 * composite's, with what is packed inside it.
	 *
	 * @since 1.0.0
	 */
	public const string ORDER_WEIGHT = '_composite_weight';

	/**
	 * The order item meta saying whether a component's item was shipped on
	 * its own: `no` for one packed inside the composite.
	 *
	 * @since 1.0.0
	 */
	public const string ORDER_SHIPS = '_composite_item_needs_shipping';

	/**
	 * Whether Composite Products is active.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return class_exists( WC_Product_Composite::class ) && function_exists( 'WC_CP' );
	}

	/**
	 * What a product packed inside its composite adds to the composite's
	 * weight, for one: its weight when the composite's weight is
	 * aggregated, as Composites set it aside in the cart; 0 otherwise.
	 *
	 * @param WC_Product $product The component line's product.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public static function packed_weight( WC_Product $product ): float {
		return self::is_active() ? (float) WC_CP()->product_data->get( $product, 'composited_weight' ) : 0.0;
	}

	/**
	 * What one composite holds when the shopper changes nothing: each
	 * component's default choice at its least quantity, optional
	 * components left out, for a cart made up to test rules. A bundle
	 * chosen for a component is one line here, without its own products.
	 *
	 * @param WC_Product $product The composite.
	 *
	 * @return array<int, array{product: WC_Product, quantity: int, price: float, packed: bool, weight: float}>
	 *         As {@see Bundles::contents()}.
	 * @since 1.0.0
	 */
	public static function contents( WC_Product $product ): array {
		if ( ! $product instanceof WC_Product_Composite ) {
			return [];
		}

		$contents = [];

		foreach ( (array) $product->get_components() as $component ) {
			if ( ! $component instanceof WC_CP_Component || $component->is_optional() ) {
				continue;
			}

			$option = $component->get_option( (int) $component->get_default_option() );
			$chosen = $option instanceof WC_CP_Product ? $option->get_product() : null;

			if ( ! $chosen instanceof WC_Product ) {
				continue;
			}

			$packed = ! $option->is_shipped_individually() && $chosen->needs_shipping();

			$contents[] = [
				'product'  => $chosen,
				'quantity' => max( 1, (int) $component->get_quantity( 'min' ) ),
				'price'    => $option->is_priced_individually() ? (float) $option->get_raw_price( $chosen, 'cart' ) : 0.0,
				'packed'   => $packed,
				'weight'   => $packed && $option->is_weight_aggregated( $chosen ) ? (float) $chosen->get_weight() : 0.0,
			];
		}

		return $contents;
	}

	/**
	 * Whether an order item was packed inside its composite: Composites
	 * marked it as not shipped on its own, though the product itself ships.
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
