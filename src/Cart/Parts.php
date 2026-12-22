<?php
/**
 * Parts
 *
 * @package     SugarCommerce\WC\Cart
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Cart;

use SugarCommerce\WC\Extensions\Bundles;
use SugarCommerce\WC\Extensions\Composites;
use WC_Order_Item_Product;
use WC_Product;

/**
 * Which lines of a cart or an order are part of another: the products in
 * a Product Bundles bundle or a Composite Products composite, and what is
 * packed inside it.
 *
 * Both extensions keep a container as a line and each product in it as a
 * line naming the container's cart key ({@see Bundles}, {@see Composites}).
 * A product packed inside its container -- shipped with it, not on its own
 * -- is weighed with the container, as the extensions weigh it for
 * shipping: its weight moves onto the container's line when the container
 * aggregates weight, and is dropped otherwise; its size never counts.
 *
 * @since 1.0.0
 */
final class Parts {

	/**
	 * The extensions that put products inside another, in the order a
	 * line is asked which it belongs to.
	 *
	 * @since 1.0.0
	 */
	private const array EXTENSIONS = [ Bundles::class, Composites::class ];

	/**
	 * How far containers nest: a bundle inside a composite is two.
	 *
	 * @since 1.0.0
	 */
	private const int MOST_DEPTH = 4;

	/**
	 * Which cart items are part of another among them.
	 *
	 * @param array $items Cart items, by cart key.
	 *
	 * @return array<string, array{0: string, 1: class-string}> Key => the container's key and the extension that put it there.
	 * @since 1.0.0
	 */
	public static function cart_links( array $items ): array {
		$links = [];

		foreach ( $items as $key => $item ) {
			foreach ( self::EXTENSIONS as $extension ) {
				$parent = $item[ $extension::CART_PARENT ] ?? '';

				if ( is_string( $parent ) && '' !== $parent && isset( $items[ $parent ] ) && $parent !== (string) $key ) {
					$links[ (string) $key ] = [ $parent, $extension ];
					break;
				}
			}
		}

		return $links;
	}

	/**
	 * Which order items are part of another among them, from the cart
	 * keys each extension keeps on the order.
	 *
	 * @param array<int, WC_Order_Item_Product> $items Order items, by id.
	 *
	 * @return array<int, array{0: int, 1: class-string}> Item id => the container's item id and its extension.
	 * @since 1.0.0
	 */
	public static function order_links( array $items ): array {
		$keys = [];

		foreach ( self::EXTENSIONS as $extension ) {
			foreach ( $items as $id => $item ) {
				$key = (string) $item->get_meta( $extension::ORDER_KEY, true );

				if ( '' !== $key ) {
					$keys[ $extension ][ $key ] = (int) $id;
				}
			}
		}

		$links = [];

		foreach ( $items as $id => $item ) {
			foreach ( self::EXTENSIONS as $extension ) {
				$parent = (string) $item->get_meta( $extension::ORDER_PARENT, true );
				$found  = '' !== $parent ? ( $keys[ $extension ][ $parent ] ?? 0 ) : 0;

				if ( $found > 0 && $found !== (int) $id ) {
					$links[ (int) $id ] = [ $found, $extension ];
					break;
				}
			}
		}

		return $links;
	}

	/**
	 * The outermost container of a line: the line itself when it is part
	 * of nothing.
	 *
	 * @param int|string $key   The line's key.
	 * @param array      $links From {@see cart_links()} or {@see order_links()}.
	 *
	 * @return int|string
	 * @since 1.0.0
	 */
	public static function root( int|string $key, array $links ): int|string {
		for ( $depth = 0; isset( $links[ $key ] ) && $depth < self::MOST_DEPTH; $depth++ ) {
			$key = $links[ $key ][0];
		}

		return $key;
	}

	/**
	 * The cart items packed inside their container: part of one, not
	 * shipped now, though the product itself is not virtual -- the
	 * extensions make a packed product virtual in the cart, which its saved
	 * setting (already in memory) does not show.
	 *
	 * @param array $items Cart items, by cart key.
	 * @param array $links From {@see cart_links()}.
	 *
	 * @return array<string, bool> Key => true, for each one packed.
	 * @since 1.0.0
	 */
	public static function cart_packed( array $items, array $links ): array {
		$packed = [];

		foreach ( array_keys( $links ) as $key ) {
			$product = $items[ $key ]['data'] ?? null;

			if ( $product instanceof WC_Product && ! $product->needs_shipping() && 'yes' !== get_post_meta( $product->get_id(), '_virtual', true ) ) {
				$packed[ $key ] = true;
			}
		}

		return $packed;
	}

	/**
	 * The order items packed inside their container, as each extension
	 * marked them on the order.
	 *
	 * @param array<int, array{0: WC_Order_Item_Product, 1: WC_Product}> $items Order items with their products, by id.
	 * @param array                                                      $links From {@see order_links()}.
	 *
	 * @return array<int, bool> Item id => true, for each one packed.
	 * @since 1.0.0
	 */
	public static function order_packed( array $items, array $links ): array {
		$packed = [];

		foreach ( $links as $id => [ , $extension ] ) {
			if ( $extension::order_packed( $items[ $id ][0], $items[ $id ][1] ) ) {
				$packed[ $id ] = true;
			}
		}

		return $packed;
	}

	/**
	 * What packed products add to their containers' weight, the whole
	 * line's: each packed line's weight as its extension set it aside,
	 * carried up through a container packed inside another.
	 *
	 * @param array               $items  Cart items, by cart key, in the cart's order.
	 * @param array               $links  From {@see cart_links()}.
	 * @param array<string, bool> $packed From {@see cart_packed()}.
	 *
	 * @return array<string, float> Container key => the weight added, every unit.
	 * @since 1.0.0
	 */
	public static function cart_weights( array $items, array $links, array $packed ): array {
		$added = [];

		// Contents follow their container in the cart, so from the end
		// each line's own additions are known before it passes them on.
		foreach ( array_reverse( array_keys( $items ) ) as $key ) {
			if ( ! isset( $packed[ $key ], $links[ $key ] ) ) {
				continue;
			}

			[ $parent, $extension ] = $links[ $key ];
			$product                = $items[ $key ]['data'];
			$quantity               = max( 0, (int) ( $items[ $key ]['quantity'] ?? 1 ) );

			$added[ $parent ] = ( $added[ $parent ] ?? 0.0 ) + $extension::packed_weight( $product ) * $quantity + ( $added[ $key ] ?? 0.0 );
		}

		return $added;
	}

	/**
	 * A container's weight for one, as its extension kept it on the order
	 * with what was packed inside it.
	 *
	 * @param WC_Order_Item_Product $item The order item.
	 *
	 * @return float|null Null when the item kept none: not a shipped container.
	 * @since 1.0.0
	 */
	public static function order_weight( WC_Order_Item_Product $item ): ?float {
		foreach ( self::EXTENSIONS as $extension ) {
			$weight = $item->get_meta( $extension::ORDER_WEIGHT, true );

			if ( is_numeric( $weight ) ) {
				return (float) $weight;
			}
		}

		return null;
	}

	/**
	 * Cart items for a made-up cart: a product as the shopper would put it
	 * in, and for a bundle or a composite what it holds when the shopper
	 * changes nothing, each linked to it and priced, packed and weighed as
	 * its extension would. Amounts are without tax.
	 *
	 * @param WC_Product $product  The product.
	 * @param int        $quantity How many.
	 * @param string     $key      A key for its line, unique in the cart.
	 *
	 * @return array<string, array> Cart items by key, the product's first.
	 * @since 1.0.0
	 */
	public static function made_up( WC_Product $product, int $quantity, string $key ): array {
		$contents = match ( $product->get_type() ) {
			Bundles::TYPE    => [ Bundles::class, Bundles::contents( $product ) ],
			Composites::TYPE => [ Composites::class, Composites::contents( $product ) ],
			default          => [ null, [] ],
		};

		[ $extension, $parts ] = $contents;
		$items                 = [];
		$added                 = 0.0;

		foreach ( $parts as $index => $part ) {
			$part_product = clone $part['product'];
			$amount       = $part['price'] * $part['quantity'] * $quantity;

			// As the extensions do: a packed product goes in virtual and
			// weightless, its weight added to the container's.
			if ( $part['packed'] ) {
				$part_product->set_virtual( true );
				$part_product->set_weight( '' );
				$added += $part['weight'] * $part['quantity'];
			}

			$items[ $key . '-' . $index ] = self::item( $part_product, $part['quantity'] * $quantity, $amount ) + [ $extension::CART_PARENT => $key ];
		}

		$container = clone $product;

		if ( $added > 0 ) {
			$container->set_weight( (string) ( (float) $container->get_weight() + $added ) );
		}

		return [ $key => self::item( $container, $quantity, (float) $product->get_price( 'edit' ) * $quantity ) ] + $items;
	}

	/**
	 * One made-up cart item.
	 *
	 * @param WC_Product $product  The product or variation.
	 * @param int        $quantity How many.
	 * @param float      $amount   What the line comes to, without tax.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private static function item( WC_Product $product, int $quantity, float $amount ): array {
		return [
			'data'              => $product,
			'product_id'        => $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id(),
			'variation_id'      => $product->get_parent_id() > 0 ? $product->get_id() : 0,
			'quantity'          => $quantity,
			'line_subtotal'     => $amount,
			'line_subtotal_tax' => 0.0,
			'line_total'        => $amount,
			'line_tax'          => 0.0,
		];
	}
}
