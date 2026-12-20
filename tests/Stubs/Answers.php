<?php
/**
 * What the stand-in extensions answer, set by each test.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Stubs;

/**
 * The answers the stand-ins in stand-ins.php give.
 */
final class Answers {

	/**
	 * Each account's subscriptions.
	 *
	 * @var array<int, array>
	 */
	public static array $subscriptions = [];

	/**
	 * Each order's kinds, as Subscriptions would tell them: parent, renewal…
	 *
	 * @var array<int, string[]>
	 */
	public static array $order_kinds = [];

	/**
	 * Each account's points.
	 *
	 * @var array<int, int>
	 */
	public static array $points = [];

	/**
	 * Forget every answer.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$subscriptions = [];
		self::$order_kinds   = [];
		self::$points        = [];
	}
}
