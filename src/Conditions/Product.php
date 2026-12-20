<?php
/**
 * Product Conditions
 *
 * @package     SugarCommerce\WC\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions;

use SugarCommerce\Conditions\Helpers\DateTime;
use SugarCommerce\Conditions\Operators;
use SugarCommerce\Conditions\Options\Periods;
use SugarCommerce\Conditions\Options\Units;
use SugarCommerce\WC\Cart\Lines;
use SugarCommerce\WC\Conditions\Data\Money;
use SugarCommerce\WC\Conditions\Data\Options;
use SugarCommerce\WC\Units as Convert;
use WC_Product;
use WC_Product_Factory;

/**
 * One product, handed in as the `product` argument: for rules about a
 * product rather than a cart -- a badge, a notice, what a product page
 * offers.
 *
 * A variation answers with its own price, stock, weight and so on, and
 * with its product's categories, tags, brands, type, sales and reviews,
 * which WooCommerce keeps on the product.
 *
 * @since 1.0.0
 */
final class Product {

	/**
	 * The product conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group    = __( 'Product', 'sugarcommerce' );
		$required = [ 'product' ];

		return [
			'wc_product'                    => [
				'label'         => __( 'Product', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'ajax',
				'multiple'      => true,
				'placeholder'   => __( 'Search products...', 'sugarcommerce' ),
				'description'   => __( 'Which product it is. A product counts for each of its variations.', 'sugarcommerce' ),
				'operators'     => Operators::collection_any_none(),
				'ajax'          => static fn( ?string $search, ?array $ids ): array => Options::products( $search, $ids ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): array => array_values( array_unique( [ (int) $product->get_id(), self::parent_id( $product ) ] ) ) ),
				'required_args' => $required,
			],
			'wc_product_type'               => [
				'label'         => __( 'Type', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select product types...', 'sugarcommerce' ),
				'description'   => __( 'The product\'s type: simple, variable and so on. A variation is its product\'s type.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::product_types(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): string => $product->is_type( 'variation' ) ? (string) WC_Product_Factory::get_product_type( self::parent_id( $product ) ) : (string) $product->get_type() ),
				'required_args' => $required,
			],
			'wc_product_categories'         => [
				'label'         => __( 'Categories', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'term',
				'taxonomy'      => 'product_cat',
				'multiple'      => true,
				'placeholder'   => __( 'Search categories...', 'sugarcommerce' ),
				'description'   => __( 'The categories the product is in, and their parents.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): array => self::terms( $product, 'product_cat' ) ),
				'required_args' => $required,
			],
			'wc_product_tags'               => [
				'label'         => __( 'Tags', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'term',
				'taxonomy'      => 'product_tag',
				'multiple'      => true,
				'placeholder'   => __( 'Search tags...', 'sugarcommerce' ),
				'description'   => __( 'The tags the product carries.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): array => self::terms( $product, 'product_tag' ) ),
				'required_args' => $required,
			],
			'wc_product_brands'             => [
				'label'         => __( 'Brands', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'term',
				'taxonomy'      => 'product_brand',
				'multiple'      => true,
				'placeholder'   => __( 'Search brands...', 'sugarcommerce' ),
				'description'   => __( 'The product\'s brands.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): array => taxonomy_exists( 'product_brand' ) ? self::terms( $product, 'product_brand' ) : [] ),
				'required_args' => $required,
			],
			'wc_product_attributes'         => [
				'label'         => __( 'Attributes', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'ajax',
				'multiple'      => true,
				'placeholder'   => __( 'Search attributes, e.g. Red...', 'sugarcommerce' ),
				'description'   => __( 'The product\'s attribute values, such as Colour: Red. A variation has the values it is made in.', 'sugarcommerce' ),
				'operators'     => Operators::collection(),
				'ajax'          => static fn( ?string $search, ?array $ids ): array => Options::attributes( $search, $ids ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): array => Lines::attribute_ids_of( $product ) ),
				'required_args' => $required,
			],
			'wc_product_price'              => [
				'label'         => __( 'Price', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 20.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'What the product sells for now, a sale price included, as entered. A variable product\'s is its lowest.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): ?float => '' === (string) $product->get_price() ? null : (float) $product->get_price() ),
				'required_args' => $required,
			],
			'wc_product_regular_price'      => [
				'label'         => __( 'Regular price', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 25.00', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => Money::step(),
				'description'   => __( 'The product\'s price before any sale, as entered.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): ?float => '' === (string) $product->get_regular_price() ? null : (float) $product->get_regular_price() ),
				'required_args' => $required,
			],
			'wc_product_on_sale'            => [
				'label'         => __( 'Is on sale', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the product is on sale now.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): bool => (bool) $product->is_on_sale() ),
				'required_args' => $required,
			],
			'wc_product_stock_status'       => [
				'label'         => __( 'Stock status', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select stock statuses...', 'sugarcommerce' ),
				'description'   => __( 'Whether the product is in stock, out of stock or on backorder.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::stock_statuses(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): string => (string) $product->get_stock_status() ),
				'required_args' => $required,
			],
			'wc_product_stock_quantity'     => [
				'label'         => __( 'Stock quantity', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 5', 'sugarcommerce' ),
				'step'          => 1,
				'description'   => __( 'How many are in stock. A product whose stock is not counted has no quantity, so a rule asking about it does not apply to it.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): ?int => $product->managing_stock() ? (int) $product->get_stock_quantity() : null ),
				'required_args' => $required,
			],
			'wc_product_virtual'            => [
				'label'         => __( 'Is virtual', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the product is virtual: nothing to ship.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): bool => (bool) $product->is_virtual() ),
				'required_args' => $required,
			],
			'wc_product_downloadable'       => [
				'label'         => __( 'Has downloads', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the product comes with files to download.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): bool => (bool) $product->is_downloadable() ),
				'required_args' => $required,
			],
			'wc_product_shipping_class'     => [
				'label'         => __( 'Shipping class', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select shipping classes...', 'sugarcommerce' ),
				'description'   => __( 'The product\'s shipping class. A variation without one of its own has its product\'s.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::shipping_classes(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): string => (string) (int) $product->get_shipping_class_id() ),
				'required_args' => $required,
			],
			'wc_product_weight'             => [
				'label'         => __( 'Weight', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number_unit',
				'units'         => Units::get_weight(),
				'placeholder'   => __( 'e.g. 2', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 0.001,
				'description'   => __( 'What one of the product weighs. A product without a weight has none, so a rule asking about it does not apply to it.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product(
					static function ( WC_Product $product, mixed $value, array $args ): ?float {
						$weight = (string) $product->get_weight();
						$unit   = (string) ( $args['_unit'] ?? '' );

						return '' === $weight ? null : ( '' === $unit ? (float) $weight : Convert::weight( (float) $weight, $unit, strtolower( (string) get_option( 'woocommerce_weight_unit', 'kg' ) ) ) );
					}
				),
				'required_args' => $required,
			],
			'wc_product_featured'           => [
				'label'         => __( 'Is featured', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the product is marked as featured.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): bool => (bool) self::parent( $product )->is_featured() ),
				'required_args' => $required,
			],
			'wc_product_sold_individually'  => [
				'label'         => __( 'Is sold one at a time', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether only one can be bought per order.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): bool => (bool) $product->is_sold_individually() ),
				'required_args' => $required,
			],
			'wc_product_tax_class'          => [
				'label'         => __( 'Tax class', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select tax classes...', 'sugarcommerce' ),
				'description'   => __( 'The product\'s tax class.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::tax_classes(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): string => (string) $product->get_tax_class() ),
				'required_args' => $required,
			],
			'wc_product_total_sales'        => [
				'label'         => __( 'Number sold', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 100', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many have been sold, as WooCommerce counts them. A variation counts its product\'s.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): int => (int) self::parent( $product )->get_total_sales() ),
				'required_args' => $required,
			],
			'wc_product_rating'             => [
				'label'         => __( 'Average rating', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 4.5', 'sugarcommerce' ),
				'min'           => 0,
				'max'           => 5,
				'step'          => 0.1,
				'description'   => __( 'The product\'s average star rating from its reviews. A product without reviews has no rating, so a rule asking about it does not apply to it.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): ?float => self::parent( $product )->get_review_count() > 0 ? (float) self::parent( $product )->get_average_rating() : null ),
				'required_args' => $required,
			],
			'wc_product_review_count'       => [
				'label'         => __( 'Number of reviews', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number',
				'placeholder'   => __( 'e.g. 10', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How many reviews the product has.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product( static fn( WC_Product $product ): int => (int) self::parent( $product )->get_review_count() ),
				'required_args' => $required,
			],
			'wc_product_age'                => [
				'label'         => __( 'Time since it was added', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number_unit',
				'units'         => Periods::get_age_units(),
				'placeholder'   => __( 'e.g. 30', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How long ago the product was added to the shop: for "New" on recent ones.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading_product(
					static function ( WC_Product $product, mixed $value, array $args ): ?int {
						$created = self::parent( $product )->get_date_created();

						return null === $created ? null : DateTime::get_age_from_timestamp( $created->getTimestamp(), (string) ( $args['_unit'] ?? 'day' ) );
					}
				),
				'required_args' => $required,
			],
		];
	}

	/**
	 * The product a variation belongs to; any other product itself.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return WC_Product
	 * @since 1.0.0
	 */
	private static function parent( WC_Product $product ): WC_Product {
		if ( ! $product->is_type( 'variation' ) ) {
			return $product;
		}

		$parent = wc_get_product( self::parent_id( $product ) );

		return $parent instanceof WC_Product ? $parent : $product;
	}

	/**
	 * The id of the product a variation belongs to; any other product's own.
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
	 * A product's terms in one taxonomy: a variation's product's.
	 *
	 * @param WC_Product $product  The product.
	 * @param string     $taxonomy The taxonomy.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	private static function terms( WC_Product $product, string $taxonomy ): array {
		return Lines::terms( self::parent_id( $product ), $taxonomy );
	}
}
