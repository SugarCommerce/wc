<?php
/**
 * A WooCommerce shop to test against: its cart and customer loaded, a
 * guest shopping, and products made to order.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use SugarCommerce\WC\Extensions\Memberships;
use SugarCommerce\WC\Extensions\Points;
use SugarCommerce\WC\Extensions\Subscriptions;
use SugarCommerce\WC\Orders\History;
use SugarCommerce\WC\Tests\Stubs\Answers;
use WC_Cache_Helper;
use WC_Customer;
use WC_DateTime;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Base case for the suite.
 */
abstract class TestCase extends WP_UnitTestCase {

	/**
	 * A guest with an empty cart, in a shop that weighs in kilograms,
	 * measures in centimetres and charges no tax.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( 'woocommerce_weight_unit', 'kg' );
		update_option( 'woocommerce_dimension_unit', 'cm' );
		update_option( 'woocommerce_calc_taxes', 'no' );

		wc_load_cart();
		WC()->customer = new WC_Customer( 0, true );
		WC()->cart->empty_cart();
		WC()->session->set( 'chosen_shipping_methods', [] );
		WC()->session->set( 'chosen_payment_method', '' );

		History::forget();
		Subscriptions::forget();
		Points::forget();
		Memberships::forget();
		Answers::reset();

		// WooCommerce keeps its list of attributes in the object cache,
		// which outlives each test's rollback of the rows it lists.
		WC_Cache_Helper::invalidate_cache_group( 'woocommerce-attributes' );
		delete_transient( 'wc_attribute_taxonomies' );
	}

	/**
	 * A simple product.
	 *
	 * @param array $props Product properties: price, weight, length, shipping_class_id…
	 *
	 * @return WC_Product_Simple
	 */
	protected function simple( array $props = [] ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_props(
			array_merge(
				[
					'name'          => 'Simple',
					'regular_price' => '10',
					'status'        => 'publish',
				],
				$props
			)
		);
		$product->save();

		return $product;
	}

	/**
	 * A variable product with one variation, returned.
	 *
	 * @param array $parent    The product's properties.
	 * @param array $variation The variation's.
	 *
	 * @return WC_Product_Variation
	 */
	protected function variation( array $parent = [], array $variation = [] ): WC_Product_Variation {
		$product = new WC_Product_Variable();
		$product->set_props(
			array_merge(
				[
					'name'   => 'Variable',
					'status' => 'publish',
				],
				$parent
			)
		);
		$product->save();

		$child = new WC_Product_Variation();
		$child->set_props(
			array_merge(
				[
					'parent_id'     => $product->get_id(),
					'regular_price' => '20',
					'status'        => 'publish',
				],
				$variation
			)
		);
		$child->save();

		return $child;
	}

	/**
	 * Keep orders in WooCommerce's own order tables (HPOS), or as posts.
	 *
	 * @param bool $hpos Whether to use the order tables.
	 *
	 * @return void
	 */
	protected function store_orders( bool $hpos ): void {
		update_option( CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION, $hpos ? 'yes' : 'no' );
		update_option( DataSynchronizer::ORDERS_DATA_SYNC_ENABLED_OPTION, 'no' );
		History::forget();
	}

	/**
	 * Both ways a shop keeps orders.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function storages(): array {
		return [
			'order tables' => [ true ],
			'posts'        => [ false ],
		];
	}

	/**
	 * An order, saved.
	 *
	 * @param array                    $props    Order properties: status, customer_id, billing_email, customer_ip_address…
	 * @param array<int, WC_Product>   $products Products, one of each.
	 * @param string                   $placed   When it was placed, as strtotime() reads it.
	 *
	 * @return WC_Order
	 */
	protected function order( array $props = [], array $products = [], string $placed = 'now' ): WC_Order {
		$order = new WC_Order();
		$order->set_props(
			array_merge(
				[
					'status'        => 'completed',
					'billing_email' => 'guest@example.com',
					'created_via'   => 'checkout',
				],
				$props
			)
		);

		foreach ( $products as $product ) {
			$item = new WC_Order_Item_Product();
			$item->set_props(
				[
					'product'  => $product,
					'quantity' => 1,
					'subtotal' => (float) $product->get_price(),
					'total'    => (float) $product->get_price(),
				]
			);
			$order->add_item( $item );
		}

		$order->set_date_created( new WC_DateTime( '@' . strtotime( $placed ) ) );
		$order->calculate_totals( false );

		if ( isset( $props['total'] ) ) {
			$order->set_total( $props['total'] );
		}

		$order->save();

		return $order;
	}

	/**
	 * A product attribute and its values, as a shop sets one up.
	 *
	 * @param string   $name   The attribute, such as Colour.
	 * @param string[] $values Its values, such as Red and Blue.
	 *
	 * @return array{taxonomy: string, terms: array<string, int>} The values' ids by slug.
	 */
	protected function attribute( string $name, array $values ): array {
		$slug     = sanitize_title( $name );
		$taxonomy = wc_attribute_taxonomy_name( $slug );

		// The attribute's row goes with each test's rollback; the taxonomy
		// registered for it stays, and WooCommerce will not make an
		// attribute whose taxonomy is already registered.
		if ( 0 === wc_attribute_taxonomy_id_by_name( $taxonomy ) ) {
			unregister_taxonomy( $taxonomy );
			wc_create_attribute(
				[
					'name' => $name,
					'slug' => $slug,
				]
			);
		}

		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy( $taxonomy, [ 'product', 'product_variation' ] );
		}

		$terms = [];

		foreach ( $values as $value ) {
			$term                              = wp_insert_term( $value, $taxonomy );
			$terms[ sanitize_title( $value ) ] = is_wp_error( $term ) ? (int) $term->get_error_data( 'term_exists' ) : (int) $term['term_id'];
		}

		return [
			'taxonomy' => $taxonomy,
			'terms'    => $terms,
		];
	}

	/**
	 * An attribute as a product lists it: all its values, used for
	 * variations.
	 *
	 * @param array{taxonomy: string, terms: array<string, int>} $attribute From {@see attribute()}.
	 *
	 * @return WC_Product_Attribute
	 */
	protected function listed( array $attribute ): WC_Product_Attribute {
		$listed = new WC_Product_Attribute();
		$listed->set_id( wc_attribute_taxonomy_id_by_name( $attribute['taxonomy'] ) );
		$listed->set_name( $attribute['taxonomy'] );
		$listed->set_options( array_values( $attribute['terms'] ) );
		$listed->set_variation( true );
		$listed->set_visible( true );

		return $listed;
	}
}
