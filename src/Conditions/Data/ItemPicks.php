<?php
/**
 * Item Picks
 *
 * @package     SugarCommerce\WC\Conditions\Data
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Data;

use SugarCommerce\Text\Strings;
use SugarCommerce\WC\Cart\Scope;
use SugarCommerce\WC\Extensions\AddOns;
use SugarCommerce\WC\Extensions\GiftCards;
use SugarCommerce\WC\Extensions\Subscriptions;
use SugarCommerce\WC\Extensions\Vendors;
use WC_Data_Store;
use WC_Product;
use WP_Term;

/**
 * What an items rule can pick, for its search: categories, tags, brands,
 * attribute values, shipping classes, sellers, products, types and statuses, each
 * labelled with its kind -- "Category: Clothing", "Shipping Class: Bulky".
 * The values are the picks {@see Scope} reads, such as `product_cat:12`.
 *
 * @since 1.0.0
 */
final class ItemPicks {

	/**
	 * At most this many of each searched kind.
	 *
	 * @since 1.0.0
	 */
	private const int LIMIT = 20;

	/**
	 * Search the picks, or label the ones chosen.
	 *
	 * @param string|null $search What was typed.
	 * @param array|null  $ids    The picks already chosen.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function options( ?string $search, ?array $ids ): array {
		if ( null !== $ids ) {
			return self::chosen( array_map( 'strval', $ids ) );
		}

		$search = trim( wc_clean( (string) $search ) );

		return array_merge(
			self::matching( self::statuses(), $search ),
			self::matching( self::types(), $search ),
			self::terms( [ 'search' => $search ] ),
			'' === $search ? [] : self::products( self::search_products( $search ) )
		);
	}

	/**
	 * Labels for picks already chosen; a pick no longer there is left out.
	 *
	 * @param string[] $picks The picks.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	private static function chosen( array $picks ): array {
		$named    = self::statuses() + self::types();
		$term_ids = [];
		$products = [];
		$options  = [];

		foreach ( $picks as $pick ) {
			[ $kind, $value ] = Strings::split_once( $pick, ':' );

			if ( isset( $named[ $pick ] ) ) {
				$options[] = self::option( $pick, $named[ $pick ] );
			} elseif ( 'class' === $kind && '0' === $value ) {
				$options[] = self::option( $pick, __( 'Shipping Class: None', 'sugarcommerce' ) );
			} elseif ( 'product' === $kind ) {
				$products[] = absint( $value );
			} elseif ( in_array( $kind, Scope::KINDS, true ) ) {
				$term_ids[] = absint( $value );
			}
		}

		$found = array_merge(
			$options,
			[] === array_filter( $term_ids ) ? [] : self::terms( [ 'include' => array_values( array_filter( $term_ids ) ) ] ),
			self::products( array_filter( $products ) )
		);

		// Only what was asked for, in kind: a category id asked as a tag is not one.
		return array_values( array_filter( $found, static fn( array $option ): bool => in_array( $option['value'], $picks, true ) ) );
	}

	/**
	 * The statuses an item can be picked by.
	 *
	 * @return array<string, string> Pick => label.
	 * @since 1.0.0
	 */
	private static function statuses(): array {
		$labels = [
			'on_sale'        => __( 'On Sale', 'sugarcommerce' ),
			'backorder'      => __( 'On Backorder', 'sugarcommerce' ),
			'virtual'        => __( 'Virtual', 'sugarcommerce' ),
			'downloadable'   => __( 'Downloadable', 'sugarcommerce' ),
			'needs_shipping' => __( 'Needs Shipping', 'sugarcommerce' ),
			'no_weight'      => __( 'No Weight Set', 'sugarcommerce' ),
			'no_size'        => __( 'No Size Set', 'sugarcommerce' ),
			'subscription'   => Subscriptions::is_active() ? __( 'Subscriptions', 'sugarcommerce' ) : null,
			'has_addons'     => AddOns::is_active() ? __( 'With Add-Ons', 'sugarcommerce' ) : null,
			'gift_card'      => GiftCards::is_active() ? __( 'Gift Cards', 'sugarcommerce' ) : null,
		];

		$statuses = [];

		// A status only an extension gives is offered while it is active.
		foreach ( Scope::STATUSES as $status ) {
			if ( null !== $labels[ $status ] ) {
				$statuses[ 'status:' . $status ] = $labels[ $status ];
			}
		}

		return $statuses;
	}

	/**
	 * The product types.
	 *
	 * @return array<string, string> Pick => label.
	 * @since 1.0.0
	 */
	private static function types(): array {
		$types = [];

		foreach ( wc_get_product_types() as $type => $label ) {
			/* translators: %s: a product type, such as Simple product */
			$types[ 'type:' . $type ] = sprintf( __( 'Type: %s', 'sugarcommerce' ), $label );
		}

		return $types;
	}

	/**
	 * Fixed picks whose label holds what was typed; all of them for nothing.
	 *
	 * @param array<string, string> $picks  Pick => label.
	 * @param string                $search What was typed.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	private static function matching( array $picks, string $search ): array {
		$options = [];

		foreach ( $picks as $pick => $label ) {
			if ( '' === $search || false !== mb_stripos( $label, $search ) ) {
				$options[] = self::option( $pick, $label );
			}
		}

		return $options;
	}

	/**
	 * Categories, tags, brands, shipping classes and attribute values, in
	 * one query.
	 *
	 * @param array $query `search` or `include`.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	private static function terms( array $query ): array {
		$kinds = self::taxonomies();

		$terms = get_terms(
			[
				'taxonomy'   => array_keys( $kinds ),
				'hide_empty' => false,
				'number'     => isset( $query['include'] ) ? 0 : self::LIMIT,
				'orderby'    => 'name',
			] + $query
		);

		$options = [];

		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			if ( $term instanceof WP_Term && isset( $kinds[ $term->taxonomy ] ) ) {
				[ $kind, $prefix ] = $kinds[ $term->taxonomy ];
				/* translators: 1: what kind of pick, such as Category, 2: its name */
				$options[] = self::option( $kind . ':' . $term->term_id, sprintf( __( '%1$s: %2$s', 'sugarcommerce' ), $prefix, $term->name ) );
			}
		}

		return $options;
	}

	/**
	 * The taxonomies an item can be picked by.
	 *
	 * @return array<string, array{0: string, 1: string}> Taxonomy => [ kind, label ].
	 * @since 1.0.0
	 */
	private static function taxonomies(): array {
		$taxonomies = [
			'product_cat'            => [ 'product_cat', __( 'Category', 'sugarcommerce' ) ],
			'product_tag'            => [ 'product_tag', __( 'Tag', 'sugarcommerce' ) ],
			'product_shipping_class' => [ 'class', __( 'Shipping Class', 'sugarcommerce' ) ],
		];

		if ( taxonomy_exists( 'product_brand' ) ) {
			$taxonomies['product_brand'] = [ 'product_brand', __( 'Brand', 'sugarcommerce' ) ];
		}

		if ( Vendors::is_active() ) {
			$taxonomies[ Vendors::TAXONOMY ] = [ 'vendor', __( 'Seller', 'sugarcommerce' ) ];
		}

		foreach ( wc_get_attribute_taxonomy_names() as $taxonomy ) {
			$taxonomies[ $taxonomy ] = [ 'attribute', wc_attribute_label( $taxonomy ) ];
		}

		return $taxonomies;
	}

	/**
	 * Products and variations searched as WooCommerce searches them: by
	 * name or SKU.
	 *
	 * @param string $search What was typed.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	private static function search_products( string $search ): array {
		return array_map( 'absint', (array) WC_Data_Store::load( 'product' )->search_products( $search, '', true, false, self::LIMIT ) );
	}

	/**
	 * Products, labelled.
	 *
	 * @param int[] $ids The products.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	private static function products( array $ids ): array {
		$options = [];

		foreach ( array_filter( $ids ) as $id ) {
			$product = wc_get_product( $id );

			if ( $product instanceof WC_Product ) {
				/* translators: %s: a product's name */
				$options[] = self::option( 'product:' . $id, sprintf( __( 'Product: %s', 'sugarcommerce' ), wp_strip_all_tags( $product->get_formatted_name() ) ) );
			}
		}

		return $options;
	}

	/**
	 * One option.
	 *
	 * @param string $value The pick.
	 * @param string $label Its label.
	 *
	 * @return array{value: string, label: string}
	 * @since 1.0.0
	 */
	private static function option( string $value, string $label ): array {
		return [
			'value' => $value,
			'label' => html_entity_decode( $label ),
		];
	}
}
