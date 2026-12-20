<?php
/**
 * Tables
 *
 * @package     SugarCommerce\WC\Orders
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Orders;

use Automattic\WooCommerce\Blocks\Domain\Services\DraftOrders;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * Where WooCommerce keeps orders, for the counts it has no function for:
 * its own order tables when the shop uses them (HPOS), posts and their meta
 * when it does not. Each column comes as an expression over the same names,
 * so one query reads either way.
 *
 * Only the facts the counts need: the order's id, type, status, total,
 * account, billing email, IP address, where it was made and when.
 *
 * @since 1.0.0
 */
final class Tables {

	/**
	 * The order statuses that never count: the draft the block checkout
	 * keeps of an order being placed.
	 *
	 * @since 1.0.0
	 */
	public const array UNCOUNTED = [ DraftOrders::DB_STATUS ];

	/**
	 * The status of an order whose payment failed. Not a cancelled one:
	 * that is mostly an unpaid order timing out.
	 *
	 * @since 1.0.0
	 */
	public const array FAILED = [ 'wc-failed' ];

	/**
	 * Where the orders made without the shopper come from: WooCommerce
	 * Subscriptions' renewals, made on a schedule with the subscriber's
	 * email and IP address.
	 *
	 * @since 1.0.0
	 */
	public const array UNATTENDED = [ 'subscription' ];

	/**
	 * The statuses of orders refunded in full.
	 *
	 * @since 1.0.0
	 */
	public const array REFUNDED = [ 'wc-refunded' ];

	/**
	 * The orders, and an expression for each fact.
	 *
	 * @return array{from: string, id: string, type: string, status: string, total: string, customer: string, email: string, ip: string, via: string, date: string}
	 * @since 1.0.0
	 */
	public static function orders(): array {
		global $wpdb;

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return [
				'from'     => OrdersTableDataStore::get_orders_table_name() . ' o LEFT JOIN ' . OrdersTableDataStore::get_operational_data_table_name() . ' od ON od.order_id = o.id',
				'id'       => 'o.id',
				'type'     => 'o.type',
				'status'   => 'o.status',
				'total'    => 'o.total_amount',
				'customer' => 'o.customer_id',
				'email'    => 'o.billing_email',
				'ip'       => 'o.ip_address',
				'via'      => 'od.created_via',
				'date'     => 'o.date_created_gmt',
			];
		}

		$meta = static fn( string $alias, string $key ): string => "LEFT JOIN {$wpdb->postmeta} {$alias} ON {$alias}.post_id = o.ID AND {$alias}.meta_key = '{$key}'";

		return [
			'from'     => implode(
				' ',
				[
					"{$wpdb->posts} o",
					$meta( 'm_customer', '_customer_user' ),
					$meta( 'm_email', '_billing_email' ),
					$meta( 'm_total', '_order_total' ),
					$meta( 'm_ip', '_customer_ip_address' ),
					$meta( 'm_via', '_created_via' ),
				]
			),
			'id'       => 'o.ID',
			'type'     => 'o.post_type',
			'status'   => 'o.post_status',
			'total'    => 'CAST(m_total.meta_value AS DECIMAL(26,8))',
			'customer' => 'CAST(m_customer.meta_value AS UNSIGNED)',
			'email'    => 'm_email.meta_value',
			'ip'       => 'm_ip.meta_value',
			'via'      => 'm_via.meta_value',
			'date'     => 'o.post_date_gmt',
		];
	}

	/**
	 * The statuses an order counts in: every one WooCommerce registers but
	 * the checkout draft.
	 *
	 * @return string[] With the `wc-` WooCommerce stores them with.
	 * @since 1.0.0
	 */
	public static function counted(): array {
		return array_values( array_diff( array_keys( wc_get_order_statuses() ), self::UNCOUNTED ) );
	}

	/**
	 * The statuses of paid orders, as WooCommerce defines them.
	 *
	 * @return string[] With the `wc-` WooCommerce stores them with.
	 * @since 1.0.0
	 */
	public static function paid(): array {
		return array_map( static fn( string $status ): string => 'wc-' . $status, wc_get_is_paid_statuses() );
	}

	/**
	 * A list of strings for an IN ( … ), each escaped.
	 *
	 * @param string[] $values The values.
	 *
	 * @return string `'a','b'`; `''` for none, which matches nothing.
	 * @since 1.0.0
	 */
	public static function in( array $values ): string {
		return [] === $values ? "''" : "'" . implode( "','", array_map( 'esc_sql', $values ) ) . "'";
	}
}
