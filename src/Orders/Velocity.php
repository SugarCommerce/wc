<?php
/**
 * Velocity
 *
 * @package     SugarCommerce\WC\Orders
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Orders;

use SugarCommerce\Conditions\Conditions as Engine;

/**
 * WooCommerce's answers to sugarcommerce/conditions' velocity conditions:
 * how many orders came from an IP address or an email in a recent window,
 * how many different emails one IP used, and so on.
 *
 * The conditions ask through their `velocity_{kind}` filters; these answer
 * from WooCommerce's orders, whichever way the shop stores them. An answer
 * already given by an earlier filter stands. Only orders the shopper placed
 * count: a renewal made on a schedule is no attempt.
 *
 * @since 1.0.0
 */
final class Velocity {

	/**
	 * What each kind counts, and by which column.
	 *
	 * @since 1.0.0
	 */
	public const array KINDS = [
		'orders_by_ip'                 => [ 'orders', 'ip' ],
		'orders_by_email'              => [ 'orders', 'email' ],
		'distinct_emails_by_ip'        => [ 'distinct_email', 'ip' ],
		'distinct_ips_by_email'        => [ 'distinct_ip', 'email' ],
		'failed_orders_by_ip'          => [ 'failed', 'ip' ],
		'failed_orders_by_email'       => [ 'failed', 'email' ],
		'same_product_orders_by_ip'    => [ 'same_product', 'ip' ],
		'same_product_orders_by_email' => [ 'same_product', 'email' ],
	];

	/**
	 * The filter priority the counts answer at.
	 *
	 * @since 1.0.0
	 */
	public const int PRIORITY = 20;

	/**
	 * The windows a count can cover.
	 *
	 * @since 1.0.0
	 */
	private const array UNITS = [ 'minute', 'hour', 'day', 'week', 'month', 'year' ];

	/**
	 * The answers, one for each filter, kept so each is added once.
	 *
	 * @var array<string, \Closure>
	 * @since 1.0.0
	 */
	private static array $answers = [];

	/**
	 * Answer the velocity filters. Safe to call again: an answer already
	 * listening is not added twice.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function register(): void {
		foreach ( self::KINDS as $kind => [ $what, $column ] ) {
			$hook = Engine::hook( 'velocity_' . $kind );

			self::$answers[ $hook ] ??= self::answer( $what, $column );

			if ( false === has_filter( $hook, self::$answers[ $hook ] ) ) {
				add_filter( $hook, self::$answers[ $hook ], self::PRIORITY, 'same_product' === $what ? 5 : 4 );
			}
		}
	}

	/**
	 * The answer to one kind's filter: a count already given by an earlier
	 * filter stands.
	 *
	 * @param string $what   What the kind counts.
	 * @param string $column `ip` or `email`.
	 *
	 * @return \Closure
	 * @since 1.0.0
	 */
	private static function answer( string $what, string $column ): \Closure {
		if ( 'same_product' === $what ) {
			return static function ( $count, $value, $products, $number, $unit ) use ( $column ) {
				return $count ?? self::count_same_product( $column, (string) $value, (array) $products, (int) $number, (string) $unit );
			};
		}

		return static function ( $count, $value, $number, $unit ) use ( $what, $column ) {
			return $count ?? self::count( $what, $column, (string) $value, (int) $number, (string) $unit );
		};
	}

	/**
	 * Count the orders from an IP address or an email in a window.
	 *
	 * @param string $what   `orders`, `failed`, `distinct_email` or `distinct_ip`.
	 * @param string $column `ip` or `email`: what `$value` is.
	 * @param string $value  The IP address or the email.
	 * @param int    $number How many units back.
	 * @param string $unit   `minute`, `hour`, `day`, `week`, `month` or `year`.
	 *
	 * @return int|null Null without a value to count by.
	 * @since 1.0.0
	 */
	public static function count( string $what, string $column, string $value, int $number, string $unit ): ?int {
		global $wpdb;

		$value = 'email' === $column ? strtolower( trim( $value ) ) : trim( $value );

		if ( '' === $value ) {
			return null;
		}

		$o        = Tables::orders();
		$by       = 'email' === $column ? $o['email'] : $o['ip'];
		$statuses = Tables::in( 'failed' === $what ? Tables::FAILED : Tables::counted() );
		$attended = Tables::in( Tables::UNATTENDED );
		$counted  = match ( $what ) {
			'distinct_email' => "COUNT(DISTINCT NULLIF({$o['email']}, ''))",
			'distinct_ip'    => "COUNT(DISTINCT NULLIF({$o['ip']}, ''))",
			default          => 'COUNT(*)',
		};

		$sql = "SELECT {$counted} FROM {$o['from']}
			WHERE {$o['type']} = 'shop_order' AND {$o['status']} IN ({$statuses}) AND COALESCE({$o['via']}, '') NOT IN ({$attended})
			AND {$by} = %s AND {$o['date']} >= %s";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the tables, statuses and sources are WooCommerce's own, escaped; the value and the date are placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $value, self::since( $number, $unit ) ) );
	}

	/**
	 * The most orders of any one of these products from an IP address or an
	 * email in a window: the same item bought again and again.
	 *
	 * @param string $column      `ip` or `email`: what `$value` is.
	 * @param string $value       The IP address or the email.
	 * @param int[]  $product_ids The products: products or variations.
	 * @param int    $number      How many units back.
	 * @param string $unit        `minute`, `hour`, `day`, `week`, `month` or `year`.
	 *
	 * @return int|null Null without a value to count by.
	 * @since 1.0.0
	 */
	public static function count_same_product( string $column, string $value, array $product_ids, int $number, string $unit ): ?int {
		global $wpdb;

		$value       = 'email' === $column ? strtolower( trim( $value ) ) : trim( $value );
		$product_ids = array_values( array_filter( array_map( 'intval', $product_ids ) ) );

		if ( '' === $value ) {
			return null;
		}

		if ( [] === $product_ids ) {
			return 0;
		}

		$o       = Tables::orders();
		$by      = 'email' === $column ? $o['email'] : $o['ip'];
		$counted  = Tables::in( Tables::counted() );
		$attended = Tables::in( Tables::UNATTENDED );
		$ids      = implode( ',', $product_ids );
		$items   = $wpdb->prefix . 'woocommerce_order_items';
		$meta    = $wpdb->prefix . 'woocommerce_order_itemmeta';

		$sql = "SELECT COALESCE(MAX(c), 0) FROM (
				SELECT COUNT(DISTINCT i.order_id) AS c
				FROM {$items} i
				INNER JOIN {$meta} im ON im.order_item_id = i.order_item_id AND im.meta_key IN ('_product_id', '_variation_id')
				WHERE i.order_item_type = 'line_item'
				AND CAST(im.meta_value AS UNSIGNED) IN ({$ids})
				AND i.order_id IN (
					SELECT {$o['id']} FROM {$o['from']}
					WHERE {$o['type']} = 'shop_order' AND {$o['status']} IN ({$counted}) AND COALESCE({$o['via']}, '') NOT IN ({$attended})
					AND {$by} = %s AND {$o['date']} >= %s
				)
				GROUP BY im.meta_value
			) counts";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the tables, statuses and sources are WooCommerce's own, escaped; the ids are integers; the value and the date are placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $value, self::since( $number, $unit ) ) );
	}

	/**
	 * The start of the window, as WooCommerce stores order dates (UTC).
	 *
	 * @param int    $number How many units back.
	 * @param string $unit   The unit.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function since( int $number, string $unit ): string {
		$unit = rtrim( $unit, 's' );
		$unit = in_array( $unit, self::UNITS, true ) ? $unit : 'hour';

		return gmdate( 'Y-m-d H:i:s', (int) strtotime( sprintf( '-%d %s', max( 1, $number ), $unit ), time() ) );
	}
}
