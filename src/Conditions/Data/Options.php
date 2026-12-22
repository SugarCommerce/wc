<?php
/**
 * Options
 *
 * @package     SugarCommerce\WC\Conditions\Data
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Data;

use Automattic\WooCommerce\Utilities\OrderUtil;
use SugarCommerce\Sanitize\Cast;
use SugarCommerce\WC\Extensions\Memberships;
use SugarCommerce\WC\Orders\Tables;
use WC_Data_Store;
use WC_Payment_Gateway;
use WC_Product;
use WC_Shipping_Method;
use WC_Shipping_Zone;
use WC_Shipping_Zones;
use WP_Term;

/**
 * What the conditions' pickers offer, each from WooCommerce's own lists:
 * `[ [ 'value' => …, 'label' => … ], … ]`, as sugarcommerce/conditions
 * draws them. The searched ones (`products`, `coupons`, `states`) take the
 * search typed, or the values already chosen to label them again.
 *
 * @since 1.0.0
 */
final class Options {

	/**
	 * How many a search offers at once, as WooCommerce's own product search.
	 *
	 * @since 1.0.0
	 */
	private const int SEARCH_LIMIT = 30;

	/**
	 * The countries WooCommerce knows.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function countries(): array {
		return self::to_options( WC()->countries->get_countries() );
	}

	/**
	 * States, searched: `US:CA` for California, as WooCommerce's shipping
	 * zones name them.
	 *
	 * @param string|null $search What was typed.
	 * @param array|null  $ids    The states already chosen.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function states( ?string $search, ?array $ids ): array {
		$countries = WC()->countries->get_countries();
		$wanted    = null === $ids ? null : array_map( 'strtoupper', array_map( 'strval', $ids ) );
		$search    = strtolower( trim( (string) $search ) );
		$options   = [];

		foreach ( WC()->countries->get_states() as $country => $states ) {
			foreach ( (array) $states as $code => $name ) {
				$value = strtoupper( $country . ':' . $code );
				/* translators: 1: a state, such as California. 2: its country. */
				$label = sprintf( __( '%1$s (%2$s)', 'sugarcommerce' ), html_entity_decode( (string) $name ), html_entity_decode( (string) ( $countries[ $country ] ?? $country ) ) );

				if ( null !== $wanted ? in_array( $value, $wanted, true ) : ( '' === $search || str_contains( strtolower( $label ), $search ) ) ) {
					$options[] = [
						'value' => $value,
						'label' => $label,
					];
				}

				if ( null === $wanted && count( $options ) >= self::SEARCH_LIMIT ) {
					return $options;
				}
			}
		}

		return $options;
	}

	/**
	 * The shipping classes, and "No Shipping Class" for items without one.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function shipping_classes(): array {
		$classes = [ '0' => __( 'No Shipping Class', 'sugarcommerce' ) ];

		foreach ( WC()->shipping()->get_shipping_classes() as $class ) {
			$classes[ (string) $class->term_id ] = (string) $class->name;
		}

		return self::to_options( $classes );
	}

	/**
	 * The shipping zones, and the one for everywhere else.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function shipping_zones(): array {
		$zones = [];

		foreach ( self::zones() as $zone ) {
			$zones[ (string) $zone['id'] ] = $zone['name'];
		}

		return self::to_options( $zones );
	}

	/**
	 * Shipping methods: each kind ("Any Flat rate"), then each one set up in
	 * a zone ("United Kingdom: Flat rate"), so a rule can name either.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function shipping_methods(): array {
		$methods = [];

		foreach ( WC()->shipping()->load_shipping_methods() as $id => $method ) {
			if ( $method instanceof WC_Shipping_Method ) {
				/* translators: %s: a kind of shipping, such as Flat rate. */
				$methods[ (string) $id ] = sprintf( __( 'Any %s', 'sugarcommerce' ), $method->get_method_title() );
			}
		}

		foreach ( self::zones() as $zone ) {
			foreach ( $zone['methods'] as $method ) {
				if ( $method instanceof WC_Shipping_Method ) {
					/* translators: 1: a shipping zone. 2: a shipping method's name. */
					$methods[ $method->id . ':' . $method->get_instance_id() ] = sprintf( __( '%1$s: %2$s', 'sugarcommerce' ), $zone['name'], $method->get_title() );
				}
			}
		}

		return self::to_options( $methods );
	}

	/**
	 * The payment methods, by the name the shop gave each.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function payment_methods(): array {
		$methods = [];

		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( ! $gateway instanceof WC_Payment_Gateway ) {
				continue;
			}

			$title = trim( wp_strip_all_tags( (string) $gateway->get_title() ) );
			$name  = trim( wp_strip_all_tags( (string) $gateway->get_method_title() ) );

			/* translators: 1: the name shoppers see, such as Pay by card. 2: the payment method, such as Stripe. */
			$methods[ (string) $id ] = '' === $title || $title === $name ? $name : sprintf( __( '%1$s (%2$s)', 'sugarcommerce' ), $title, $name );
		}

		return self::to_options( $methods );
	}

	/**
	 * The product types.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function product_types(): array {
		return self::to_options( wc_get_product_types() );
	}

	/**
	 * Products and their variations, searched as WooCommerce's own product
	 * search does: by name or SKU.
	 *
	 * @param string|null $search What was typed.
	 * @param array|null  $ids    The products already chosen.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function products( ?string $search, ?array $ids ): array {
		if ( null !== $ids ) {
			$found = Cast::ids( $ids );
		} else {
			$found = (array) WC_Data_Store::load( 'product' )->search_products( wc_clean( (string) $search ), '', true, false, self::SEARCH_LIMIT );
		}

		$options = [];

		foreach ( array_filter( array_map( 'wc_get_product', Cast::ids( $found ) ) ) as $product ) {
			if ( $product instanceof WC_Product ) {
				$options[] = [
					'value' => (string) $product->get_id(),
					'label' => html_entity_decode( wp_strip_all_tags( $product->get_formatted_name() ) ),
				];
			}
		}

		return $options;
	}

	/**
	 * Coupons, searched by code. The value is the code, as a cart holds it.
	 *
	 * @param string|null $search What was typed.
	 * @param array|null  $ids    The codes already chosen.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function coupons( ?string $search, ?array $ids ): array {
		if ( null !== $ids ) {
			$codes = array_map( 'strval', $ids );
		} else {
			$codes = wp_list_pluck(
				get_posts(
					[
						'post_type'              => 'shop_coupon',
						'post_status'            => 'publish',
						's'                      => (string) $search,
						'posts_per_page'         => self::SEARCH_LIMIT,
						'orderby'                => 'title',
						'order'                  => 'ASC',
						'no_found_rows'          => true,
						'update_post_meta_cache' => false,
						'update_post_term_cache' => false,
					]
				),
				'post_title'
			);
		}

		$options = [];

		foreach ( array_unique( array_filter( array_map( 'wc_format_coupon_code', $codes ) ) ) as $code ) {
			$options[] = [
				'value' => wc_strtolower( $code ),
				'label' => $code,
			];
		}

		return $options;
	}

	/**
	 * Attribute values across every product attribute, searched by name:
	 * labelled with their attribute, as "Colour: Red".
	 *
	 * @param string|null $search What was typed.
	 * @param array|null  $ids    The values already chosen.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function attributes( ?string $search, ?array $ids ): array {
		$taxonomies = wc_get_attribute_taxonomy_names();

		if ( [] === $taxonomies ) {
			return [];
		}

		$query = [
			'taxonomy'   => $taxonomies,
			'hide_empty' => false,
			'number'     => self::SEARCH_LIMIT,
		];

		if ( null !== $ids ) {
			$query['include'] = Cast::ids( $ids ) ?: [ 0 ];
		} else {
			$query['search'] = wc_clean( (string) $search );
		}

		$options = [];

		foreach ( (array) get_terms( $query ) as $term ) {
			if ( $term instanceof WP_Term ) {
				$options[] = [
					'value' => (string) $term->term_id,
					/* translators: 1: an attribute, such as Colour, 2: one of its values, such as Red */
					'label' => html_entity_decode( sprintf( __( '%1$s: %2$s', 'sugarcommerce' ), wc_attribute_label( $term->taxonomy ), $term->name ) ),
				];
			}
		}

		return $options;
	}

	/**
	 * The units a volume is given in: a length, cubed.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function volume_units(): array {
		return self::to_options(
			[
				'cm' => __( 'Cubic Centimeters (cm³)', 'sugarcommerce' ),
				'm'  => __( 'Cubic Meters (m³)', 'sugarcommerce' ),
				'in' => __( 'Cubic Inches (in³)', 'sugarcommerce' ),
				'ft' => __( 'Cubic Feet (ft³)', 'sugarcommerce' ),
			]
		);
	}

	/**
	 * The units a chargeable weight is given in: kilograms or pounds, each
	 * with the number a courier divides the size by.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function chargeable_units(): array {
		$units = [];

		foreach ( [ 5000, 4000, 6000 ] as $divisor ) {
			/* translators: %s: the number a courier divides a parcel's size in cubic centimetres by */
			$units[ 'kg:' . $divisor ] = sprintf( __( 'kg (size in cm³ ÷ %s)', 'sugarcommerce' ), number_format_i18n( $divisor ) );
		}

		foreach ( [ 139, 166 ] as $divisor ) {
			/* translators: %s: the number a courier divides a parcel's size in cubic inches by */
			$units[ 'lb:' . $divisor ] = sprintf( __( 'lb (size in in³ ÷ %s)', 'sugarcommerce' ), number_format_i18n( $divisor ) );
		}

		return self::to_options( $units );
	}

	/**
	 * Stock statuses: in stock, out of stock, on backorder.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function stock_statuses(): array {
		return self::to_options( wc_get_product_stock_status_options() );
	}

	/**
	 * Tax classes, the standard one included.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function tax_classes(): array {
		return self::to_options( wc_get_product_tax_class_options() );
	}

	/**
	 * Order statuses, without the `wc-` WooCommerce stores them with, and
	 * without the draft the block checkout keeps of an order being placed.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function order_statuses(): array {
		$statuses = [];

		foreach ( wc_get_order_statuses() as $status => $label ) {
			if ( ! in_array( $status, Tables::UNCOUNTED, true ) ) {
				$statuses[ OrderUtil::remove_status_prefix( $status ) ] = $label;
			}
		}

		return self::to_options( $statuses );
	}

	/**
	 * The continents, as WooCommerce groups countries.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function continents(): array {
		return self::to_options( wp_list_pluck( WC()->countries->get_continents(), 'name' ) );
	}

	/**
	 * The regions an address can be in.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function regions(): array {
		return self::to_options(
			[
				'base_country' => __( 'Your Shop\'s Country', 'sugarcommerce' ),
				'base_state'   => __( 'Your Shop\'s State or County', 'sugarcommerce' ),
				'eu'           => __( 'The EU', 'sugarcommerce' ),
				'eu_vat'       => __( 'The EU VAT Area (EU and Monaco)', 'sugarcommerce' ),
			]
		);
	}

	/**
	 * How a subscription can be billed.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function subscription_periods(): array {
		return self::to_options(
			[
				'day'   => __( 'Daily', 'sugarcommerce' ),
				'week'  => __( 'Weekly', 'sugarcommerce' ),
				'month' => __( 'Monthly', 'sugarcommerce' ),
				'year'  => __( 'Yearly', 'sugarcommerce' ),
			]
		);
	}

	/**
	 * What paying for a subscription can be.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function subscription_payments(): array {
		return self::to_options(
			[
				'new'             => __( 'A New Subscription', 'sugarcommerce' ),
				'renewal'         => __( 'A Renewal', 'sugarcommerce' ),
				'resubscribe'     => __( 'Coming Back to an Ended One', 'sugarcommerce' ),
				'switch'          => __( 'Switching to Another', 'sugarcommerce' ),
				'initial_payment' => __( 'A First Payment Left Unpaid', 'sugarcommerce' ),
			]
		);
	}

	/**
	 * What an order can be to its subscription.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function subscription_orders(): array {
		return self::to_options(
			[
				'parent'      => __( 'Started a Subscription', 'sugarcommerce' ),
				'renewal'     => __( 'A Renewal', 'sugarcommerce' ),
				'resubscribe' => __( 'A Resubscribe', 'sugarcommerce' ),
				'switch'      => __( 'A Switch', 'sugarcommerce' ),
			]
		);
	}

	/**
	 * The shop's membership plans (WooCommerce Memberships).
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function membership_plans(): array {
		return self::to_options( Memberships::plans() );
	}

	/**
	 * Where an order can come from.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function created_via(): array {
		$via = [
			'checkout'  => __( 'Classic Checkout', 'sugarcommerce' ),
			'store-api' => __( 'Block Checkout', 'sugarcommerce' ),
			'admin'     => __( 'Added in the Admin', 'sugarcommerce' ),
			'rest-api'  => __( 'REST API', 'sugarcommerce' ),
		];

		// WooCommerce Subscriptions makes each renewal order itself.
		if ( function_exists( 'wcs_is_subscription' ) ) {
			$via['subscription'] = __( 'A Subscription Renewal', 'sugarcommerce' );
		}

		return self::to_options( $via );
	}

	/**
	 * Currencies.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function currencies(): array {
		$currencies = [];

		foreach ( get_woocommerce_currencies() as $code => $name ) {
			/* translators: 1: a currency's name, 2: its code */
			$currencies[ $code ] = sprintf( __( '%1$s (%2$s)', 'sugarcommerce' ), $name, $code );
		}

		return self::to_options( $currencies );
	}

	/**
	 * Every shipping zone with its name and methods, the one for everywhere
	 * else last, as WooCommerce lists them.
	 *
	 * @return array<int, array{id: int, name: string, methods: array}>
	 * @since 1.0.0
	 */
	private static function zones(): array {
		$zones = [];

		foreach ( WC_Shipping_Zones::get_zones( 'admin' ) as $zone ) {
			$zones[] = [
				'id'      => (int) $zone['zone_id'],
				'name'    => (string) $zone['zone_name'],
				'methods' => (array) $zone['shipping_methods'],
			];
		}

		$zones[] = [
			'id'      => 0,
			'name'    => __( 'Locations not covered by your other zones', 'sugarcommerce' ),
			'methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods( false, 'admin' ),
		];

		return $zones;
	}

	/**
	 * A `value => label` list as picker options, the labels decoded:
	 * WooCommerce keeps entities in names ("Cura&ccedil;ao"), which
	 * sugarcommerce/support's Arr::to_options() would pass through.
	 *
	 * @param array<string|int, string> $items The list.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	private static function to_options( array $items ): array {
		$options = [];

		foreach ( $items as $value => $label ) {
			$options[] = [
				'value' => (string) $value,
				'label' => html_entity_decode( (string) $label ),
			];
		}

		return $options;
	}
}
