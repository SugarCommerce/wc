<?php
/**
 * Lines
 *
 * @package     SugarCommerce\WC\Cart
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Cart;

use SugarCommerce\WC\Extensions\AddOns;
use SugarCommerce\WC\Extensions\GiftCards;
use SugarCommerce\WC\Extensions\Subscriptions;
use SugarCommerce\WC\Extensions\Vendors;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

/**
 * {@see Line}s from a cart's items or an order's.
 *
 * Every product's terms are read in one query first (categories, tags,
 * brands, attributes and types), so a rule asking about any of them costs
 * no query per line.
 *
 * @since 1.0.0
 */
final class Lines {

	/**
	 * Lines from cart items. A product in a bundle or a composite knows the
	 * line it is part of, and one packed inside it is weighed with it
	 * ({@see Parts}).
	 *
	 * @param array $items Cart items, by cart key: each with its product as `data`.
	 *
	 * @return Line[]
	 * @since 1.0.0
	 */
	public static function from_cart( array $items ): array {
		$items = array_filter( $items, static fn( $item ): bool => is_array( $item ) && ( $item['data'] ?? null ) instanceof WC_Product );

		self::prime( array_map( static fn( array $item ): WC_Product => $item['data'], $items ) );

		$links  = Parts::cart_links( $items );
		$packed = Parts::cart_packed( $items, $links );
		$added  = Parts::cart_weights( $items, $links, $packed );
		$rows   = [];

		foreach ( $items as $key => $item ) {
			/** @var WC_Product $product */
			$product  = $item['data'];
			$quantity = max( 0, (int) ( $item['quantity'] ?? 1 ) );

			$rows[ $key ] = [
				$product,
				$quantity,
				[
					(float) ( $item['line_subtotal'] ?? 0 ),
					(float) ( $item['line_subtotal_tax'] ?? 0 ),
					(float) ( $item['line_total'] ?? 0 ),
					(float) ( $item['line_tax'] ?? 0 ),
				],
				self::chosen_in_cart( $product, $item ),
				[
					...Subscriptions::cart_item( $item, $product ),
					...AddOns::cart_item( $item ),
					...self::packing( isset( $packed[ $key ] ), isset( $added[ $key ] ) ? (float) $product->get_weight() + $added[ $key ] / max( 1, $quantity ) : null ),
				],
			];
		}

		return self::linked( $rows, $links );
	}

	/**
	 * Lines from an order's items: the amounts as the order keeps them, the
	 * rest -- weight, size, terms -- from the products as they are now,
	 * but packed and weighed as the bundle or composite they were part of
	 * kept it on the order. An item whose product was deleted is left out.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return Line[]
	 * @since 1.0.0
	 */
	public static function from_order( WC_Order $order ): array {
		$items = [];

		foreach ( $order->get_items() as $id => $item ) {
			if ( $item instanceof WC_Order_Item_Product && $item->get_product() instanceof WC_Product ) {
				$items[ (int) $id ] = [ $item, $item->get_product() ];
			}
		}

		self::prime( array_column( $items, 1 ) );

		$links  = Parts::order_links( array_map( static fn( array $pair ): WC_Order_Item_Product => $pair[0], $items ) );
		$packed = Parts::order_packed( $items, $links );
		$rows   = [];

		foreach ( $items as $id => [ $item, $product ] ) {
			$quantity = max( 0, (int) $item->get_quantity() );

			$rows[ $id ] = [
				$product,
				$quantity,
				[
					(float) $item->get_subtotal(),
					(float) $item->get_subtotal_tax(),
					(float) $item->get_total(),
					(float) $item->get_total_tax(),
				],
				self::chosen_in_order( $product, $item ),
				[
					...Subscriptions::product( $product ),
					...AddOns::order_item( $item ),
					...self::packing( isset( $packed[ $id ] ), Parts::order_weight( $item ) ),
				],
			];
		}

		return self::linked( $rows, $links );
	}

	/**
	 * Lines for a cart made up to test rules: each product as the shopper
	 * would put it in, a bundle or a composite with what it holds when the
	 * shopper changes nothing ({@see Parts::made_up()}).
	 *
	 * @param array<int, array{0: WC_Product, 1: int}> $products Each product and how many.
	 *
	 * @return Line[]
	 * @since 1.0.0
	 */
	public static function made_up( array $products ): array {
		$items = [];

		foreach ( array_values( $products ) as $index => [ $product, $quantity ] ) {
			$items += Parts::made_up( $product, max( 1, (int) $quantity ), 'made-up-' . $index );
		}

		return self::from_cart( $items );
	}

	/**
	 * Lines from rows read, each knowing the bundle or composite it is part
	 * of: the containers are made first, so each content can point at its
	 * outermost one. In the rows' order.
	 *
	 * @param array<int|string, array> $rows  Key => the arguments of {@see line()}.
	 * @param array                    $links Key => [ container key, extension ].
	 *
	 * @return Line[]
	 * @since 1.0.0
	 */
	private static function linked( array $rows, array $links ): array {
		$lines = [];

		foreach ( $rows as $key => $row ) {
			if ( ! isset( $links[ $key ] ) ) {
				$lines[ $key ] = self::line( ...$row );
			}
		}

		foreach ( $rows as $key => $row ) {
			if ( isset( $links[ $key ] ) ) {
				$row[4]['part_of'] = $lines[ Parts::root( $key, $links ) ] ?? null;
				$lines[ $key ]     = self::line( ...$row );
			}
		}

		return array_values( array_replace( $rows, $lines ) );
	}

	/**
	 * How a line is shipped when it is part of a bundle or a composite: one
	 * packed inside is not shipped on its own and weighs and measures
	 * nothing of its own -- nor is it virtual, whatever the extension made
	 * it in the cart. A container carries its contents' weight.
	 *
	 * @param bool       $packed Whether it is packed inside its container.
	 * @param float|null $weight A container's weight for one, with what is packed in it; null to keep the product's.
	 *
	 * @return array<string, mixed> Line arguments.
	 * @since 1.0.0
	 */
	private static function packing( bool $packed, ?float $weight ): array {
		if ( $packed ) {
			return [
				'weight'         => 0.0,
				'length'         => 0.0,
				'width'          => 0.0,
				'height'         => 0.0,
				'needs_shipping' => false,
				'virtual'        => false,
				'packed'         => true,
			];
		}

		return null === $weight ? [] : [ 'weight' => $weight ];
	}

	/**
	 * One line.
	 *
	 * @param WC_Product            $product  The product or variation.
	 * @param int                   $quantity How many.
	 * @param float[]               $amounts  Subtotal, its tax, total, its tax.
	 * @param array<string, string> $chosen   A variation's attribute values: taxonomy => slug.
	 * @param array<string, mixed>  $extended What the shop's extensions know of it: Line arguments.
	 *
	 * @return Line
	 * @since 1.0.0
	 */
	private static function line( WC_Product $product, int $quantity, array $amounts, array $chosen, array $extended ): Line {
		$parent_id = self::parent_id( $product );
		$variation = $product->is_type( 'variation' );

		return new Line(
			...[
				'product_id'        => $parent_id,
				'variation_id'      => $variation ? (int) $product->get_id() : 0,
				'quantity'          => $quantity,
				'subtotal'          => $amounts[0],
				'subtotal_tax'      => $amounts[1],
				'total'             => $amounts[2],
				'total_tax'         => $amounts[3],
				'weight'            => (float) $product->get_weight(),
				'length'            => (float) $product->get_length(),
				'width'             => (float) $product->get_width(),
				'height'            => (float) $product->get_height(),
				'shipping_class_id' => (int) $product->get_shipping_class_id(),
				'category_ids'      => self::terms( $parent_id, 'product_cat' ),
				'tag_ids'           => self::terms( $parent_id, 'product_tag' ),
				'type'              => $variation ? self::type_of( $parent_id ) : (string) $product->get_type(),
				'on_sale'           => (bool) $product->is_on_sale(),
				'on_backorder'      => (bool) $product->is_on_backorder( $quantity ),
				'needs_shipping'    => (bool) $product->needs_shipping(),
				'brand_ids'         => taxonomy_exists( 'product_brand' ) ? self::terms( $parent_id, 'product_brand' ) : [],
				'attribute_ids'     => self::attribute_ids( $parent_id, $variation ? $chosen : [] ),
				'virtual'           => (bool) $product->is_virtual(),
				'downloadable'      => (bool) $product->is_downloadable(),
				'vendor_ids'        => Vendors::is_active() ? self::terms( $parent_id, Vendors::TAXONOMY ) : [],
				'gift_card'         => GiftCards::is_product( $product ),
				...$extended,
			]
		);
	}

	/**
	 * A product's attribute values: every value a product has, or the ones
	 * a variation is made in -- every value of one it leaves as "any".
	 *
	 * @param WC_Product $product The product or variation.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public static function attribute_ids_of( WC_Product $product ): array {
		return self::attribute_ids( self::parent_id( $product ), self::chosen( $product, [] ) );
	}

	/**
	 * Read every product's terms in one query.
	 *
	 * @param WC_Product[] $products The products and variations.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function prime( array $products ): void {
		if ( [] !== $products ) {
			update_object_term_cache( array_values( array_unique( array_map( [ self::class, 'parent_id' ], $products ) ) ), 'product' );
		}
	}

	/**
	 * A product's terms in one taxonomy, from memory. In a nested one --
	 * categories, brands -- each term's parents too: a product in Shirts is
	 * in Clothing, as WooCommerce's coupons count it.
	 *
	 * @param int    $product_id The product (not a variation).
	 * @param string $taxonomy   The taxonomy.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public static function terms( int $product_id, string $taxonomy ): array {
		$ids = array_map( 'intval', wc_get_product_term_ids( $product_id, $taxonomy ) );

		if ( [] === $ids || ! is_taxonomy_hierarchical( $taxonomy ) ) {
			return $ids;
		}

		foreach ( $ids as $id ) {
			array_push( $ids, ...array_map( 'intval', get_ancestors( $id, $taxonomy, 'taxonomy' ) ) );
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * The attribute values a variation went into the cart in: its own, and
	 * for one set to "any", the shopper's choice the cart item keeps.
	 *
	 * @param WC_Product $product The product.
	 * @param array      $item    The cart item.
	 *
	 * @return array<string, string> Attribute taxonomy => the value's slug.
	 * @since 1.0.0
	 */
	private static function chosen_in_cart( WC_Product $product, array $item ): array {
		$chosen = [];

		foreach ( (array) ( $item['variation'] ?? [] ) as $key => $value ) {
			if ( str_starts_with( (string) $key, 'attribute_' ) ) {
				$chosen[ substr( (string) $key, 10 ) ] = (string) $value;
			}
		}

		return self::chosen( $product, $chosen );
	}

	/**
	 * The attribute values a variation was ordered in: its own, and for one
	 * set to "any", the value the order item keeps under the attribute's
	 * name.
	 *
	 * @param WC_Product            $product The product.
	 * @param WC_Order_Item_Product $item    The order item.
	 *
	 * @return array<string, string> Attribute taxonomy => the value's slug.
	 * @since 1.0.0
	 */
	private static function chosen_in_order( WC_Product $product, WC_Order_Item_Product $item ): array {
		$chosen = [];

		foreach ( wc_get_attribute_taxonomy_names() as $taxonomy ) {
			$chosen[ $taxonomy ] = (string) $item->get_meta( $taxonomy, true );
		}

		return self::chosen( $product, $chosen );
	}

	/**
	 * A variation's own attribute values, the shopper's choices filling the
	 * ones set to "any".
	 *
	 * @param WC_Product            $product The product.
	 * @param array<string, string> $choices Attribute taxonomy => the slug chosen.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	private static function chosen( WC_Product $product, array $choices ): array {
		if ( ! $product->is_type( 'variation' ) ) {
			return [];
		}

		// "" is "any"; "0" is a value (dress size 0), so not a bare array_filter().
		$given  = static fn( string $slug ): bool => '' !== $slug;
		$chosen = array_filter( array_map( 'strval', (array) $product->get_attributes() ), $given );

		foreach ( array_filter( array_map( 'strval', $choices ), $given ) as $taxonomy => $slug ) {
			$chosen[ $taxonomy ] = '' === ( $chosen[ $taxonomy ] ?? '' ) ? $slug : $chosen[ $taxonomy ];
		}

		return $chosen;
	}

	/**
	 * A product's attribute values, from its terms (already in memory):
	 * every value it has, or for a variation the ones chosen.
	 *
	 * @param int                   $product_id The product.
	 * @param array<string, string> $chosen     Attribute taxonomy => the slug chosen.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	private static function attribute_ids( int $product_id, array $chosen ): array {
		$ids = [];

		foreach ( wc_get_attribute_taxonomy_names() as $taxonomy ) {
			$terms = get_the_terms( $product_id, $taxonomy );

			if ( ! is_array( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				if ( '' === ( $chosen[ $taxonomy ] ?? '' ) || $term->slug === $chosen[ $taxonomy ] ) {
					$ids[] = (int) $term->term_id;
				}
			}
		}

		return $ids;
	}

	/**
	 * The product a line belongs to: a variation's parent, anything else
	 * itself. Its terms live there.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private static function parent_id( WC_Product $product ): int {
		return $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
	}

	/**
	 * A product's type, from its terms (already in memory).
	 *
	 * @param int $product_id The product.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function type_of( int $product_id ): string {
		$terms = get_the_terms( $product_id, 'product_type' );

		return is_array( $terms ) && [] !== $terms ? (string) $terms[0]->name : 'variable';
	}
}
