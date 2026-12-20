<?php
/**
 * History
 *
 * @package     SugarCommerce\WC\Orders
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Orders;

use WC_Order;

/**
 * What a shopper has ordered before: an account's orders by the account, a
 * guest's by their billing email. Read from the rule's arguments --
 * `user_id`, `email`, and an `order` being judged, which is never counted
 * as one of its own earlier orders.
 *
 * Everything about the shopper comes in one query, and the products they
 * bought in one more; each is kept for the request, as a checkout adds the
 * cart up several times a request.
 *
 * @since 1.0.0
 */
final class History {

	/**
	 * Answers worked out this request.
	 *
	 * @var array<string, mixed>
	 * @since 1.0.0
	 */
	private static array $answers = [];

	/**
	 * The shopper's orders, counted and added up.
	 *
	 * `orders` is every order whatever became of it; `paid`, `spent` and
	 * `last_paid` are WooCommerce's paid orders (processing and completed,
	 * unless the shop says otherwise); `refunded` the orders refunded in
	 * full; `failed` those whose payment failed.
	 *
	 * @param array $args  The rule's arguments.
	 * @param int   $since Only orders placed since this Unix time; 0 for all.
	 *
	 * @return array{orders: int, paid: int, spent: float, last_paid: int, refunded: int, failed: int}|null Null while the shopper is unknown.
	 * @since 1.0.0
	 */
	public static function summary( array $args, int $since = 0 ): ?array {
		$shopper = self::shopper( $args );

		if ( null === $shopper ) {
			return null;
		}

		$key = 'summary|' . implode( '|', $shopper ) . '|' . $since;

		if ( ! array_key_exists( $key, self::$answers ) ) {
			self::$answers[ $key ] = self::count( $shopper, $since );
		}

		return self::$answers[ $key ];
	}

	/**
	 * The products the shopper bought on paid orders: each product, and
	 * each variation as well as its product.
	 *
	 * @param array $args The rule's arguments.
	 *
	 * @return int[]|null Null while the shopper is unknown.
	 * @since 1.0.0
	 */
	public static function product_ids( array $args ): ?array {
		global $wpdb;

		$shopper = self::shopper( $args );

		if ( null === $shopper ) {
			return null;
		}

		$key = 'products|' . implode( '|', $shopper );

		if ( ! array_key_exists( $key, self::$answers ) ) {
			$o                  = Tables::orders();
			[ $who, $params ]   = self::who( $o, $shopper );
			$items              = $wpdb->prefix . 'woocommerce_order_items';
			$meta               = $wpdb->prefix . 'woocommerce_order_itemmeta';
			$paid               = Tables::in( Tables::paid() );
			$sql                = "SELECT DISTINCT CAST(im.meta_value AS UNSIGNED)
				FROM {$items} i
				INNER JOIN {$meta} im ON im.order_item_id = i.order_item_id AND im.meta_key IN ('_product_id', '_variation_id')
				WHERE i.order_item_type = 'line_item'
				AND i.order_id IN (
					SELECT {$o['id']} FROM {$o['from']}
					WHERE {$o['type']} = 'shop_order' AND {$o['status']} IN ({$paid}) AND {$o['id']} <> %d AND {$who}
				)";
			self::$answers[ $key ] = array_values(
				array_filter(
					array_map(
						'intval',
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the tables and statuses are WooCommerce's own, escaped; the shopper is a placeholder.
						$wpdb->get_col( $wpdb->prepare( $sql, $shopper['exclude'], ...$params ) )
					)
				)
			);
		}

		return self::$answers[ $key ];
	}

	/**
	 * The categories of the products the shopper bought on paid orders.
	 *
	 * @param array $args The rule's arguments.
	 *
	 * @return int[]|null Null while the shopper is unknown.
	 * @since 1.0.0
	 */
	public static function category_ids( array $args ): ?array {
		$products = self::product_ids( $args );

		if ( null === $products ) {
			return null;
		}

		if ( [] === $products ) {
			return [];
		}

		// A variation's line names its product too, which holds the terms.
		update_object_term_cache( $products, 'product' );

		$ids = [];

		foreach ( $products as $product ) {
			array_push( $ids, ...array_map( 'intval', wc_get_product_term_ids( $product, 'product_cat' ) ) );
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Forget what was worked out: after an order is placed, say, or
	 * between tests.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function forget(): void {
		self::$answers = [];
	}

	/**
	 * Count and add up a shopper's orders.
	 *
	 * @param array{user: int, email: string, exclude: int} $shopper The shopper.
	 * @param int                                            $since   Only orders placed since this Unix time; 0 for all.
	 *
	 * @return array{orders: int, paid: int, spent: float, last_paid: int, refunded: int, failed: int}
	 * @since 1.0.0
	 */
	private static function count( array $shopper, int $since ): array {
		global $wpdb;

		$o                = Tables::orders();
		[ $who, $params ] = self::who( $o, $shopper );
		$paid             = Tables::in( Tables::paid() );
		$refunded         = Tables::in( Tables::REFUNDED );
		$failed           = Tables::in( Tables::FAILED );
		$counted          = Tables::in( Tables::counted() );
		$window           = '';

		if ( $since > 0 ) {
			$window   = "AND {$o['date']} >= %s";
			$params[] = gmdate( 'Y-m-d H:i:s', $since );
		}

		$sql = "SELECT COUNT(*) AS orders,
				COALESCE(SUM({$o['status']} IN ({$paid})), 0) AS paid,
				COALESCE(SUM(CASE WHEN {$o['status']} IN ({$paid}) THEN {$o['total']} ELSE 0 END), 0) AS spent,
				MAX(CASE WHEN {$o['status']} IN ({$paid}) THEN {$o['date']} END) AS last_paid,
				COALESCE(SUM({$o['status']} IN ({$refunded})), 0) AS refunded,
				COALESCE(SUM({$o['status']} IN ({$failed})), 0) AS failed
			FROM {$o['from']}
			WHERE {$o['type']} = 'shop_order' AND {$o['status']} IN ({$counted}) AND {$o['id']} <> %d AND {$who} {$window}";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the tables and statuses are WooCommerce's own, escaped; the shopper and the date are placeholders.
		$row = (array) $wpdb->get_row( $wpdb->prepare( $sql, $shopper['exclude'], ...$params ), ARRAY_A );

		return [
			'orders'    => (int) ( $row['orders'] ?? 0 ),
			'paid'      => (int) ( $row['paid'] ?? 0 ),
			'spent'     => (float) ( $row['spent'] ?? 0 ),
			'last_paid' => empty( $row['last_paid'] ) ? 0 : (int) strtotime( $row['last_paid'] . ' UTC' ),
			'refunded'  => (int) ( $row['refunded'] ?? 0 ),
			'failed'    => (int) ( $row['failed'] ?? 0 ),
		];
	}

	/**
	 * The shopper a rule asks about.
	 *
	 * @param array $args The rule's arguments.
	 *
	 * @return array{user: int, email: string, exclude: int}|null Null with neither an account nor an email.
	 * @since 1.0.0
	 */
	private static function shopper( array $args ): ?array {
		$user  = max( 0, (int) ( $args['user_id'] ?? 0 ) );
		$email = is_string( $args['email'] ?? null ) ? strtolower( trim( $args['email'] ) ) : '';

		if ( 0 === $user && '' === $email ) {
			return null;
		}

		$order = $args['order'] ?? null;

		return [
			'user'    => $user,
			'email'   => $user > 0 ? '' : $email,
			'exclude' => $order instanceof WC_Order ? (int) $order->get_id() : 0,
		];
	}

	/**
	 * The clause that picks the shopper's orders, and its values.
	 *
	 * @param array                                          $o       The orders' expressions.
	 * @param array{user: int, email: string, exclude: int} $shopper The shopper.
	 *
	 * @return array{0: string, 1: array}
	 * @since 1.0.0
	 */
	private static function who( array $o, array $shopper ): array {
		return $shopper['user'] > 0
			? [ "{$o['customer']} = %d", [ $shopper['user'] ] ]
			: [ "{$o['email']} = %s", [ $shopper['email'] ] ];
	}
}
