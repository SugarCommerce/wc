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
	 * Each account's memberships (WooCommerce Memberships).
	 *
	 * @var array<int, array>
	 */
	public static array $memberships = [];

	/**
	 * How many times an account's memberships were read.
	 *
	 * @var int
	 */
	public static int $membership_reads = 0;

	/**
	 * The shop's membership plans: id => name.
	 *
	 * @var array<int, string>
	 */
	public static array $plans = [];

	/**
	 * Each bundle's items (Product Bundles), by the bundle's id.
	 *
	 * @var array<int, array>
	 */
	public static array $bundled = [];

	/**
	 * Each composite's components (Composite Products), by its id.
	 *
	 * @var array<int, array>
	 */
	public static array $components = [];

	/**
	 * The gift cards paying for the cart, as Gift Cards keeps them in the session.
	 *
	 * @var array<int, array{giftcard: mixed, amount: float}>
	 */
	public static array $session_cards = [];

	/**
	 * Whether Gift Cards' cart features are on where the cart is read.
	 *
	 * @var bool
	 */
	public static bool $gift_card_features = true;

	/**
	 * The gift cards saved, by id.
	 *
	 * @var array<int, array>
	 */
	public static array $cards = [];

	/**
	 * Each saved card's meta, by id.
	 *
	 * @var array<int, array>
	 */
	public static array $card_meta = [];

	/**
	 * Gift Cards' activity entries written.
	 *
	 * @var array<int, array>
	 */
	public static array $activity = [];

	/**
	 * The cards added to an account: card id => user id.
	 *
	 * @var array<int, int>
	 */
	public static array $redeemed = [];

	/**
	 * Whether the shop does not let cards be added to an account.
	 *
	 * @var bool
	 */
	public static bool $redeeming_off = false;

	/**
	 * Forget every answer.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$subscriptions = [];
		self::$order_kinds   = [];
		self::$points        = [];
		self::$memberships      = [];
		self::$membership_reads = 0;
		self::$plans            = [];
		self::$bundled            = [];
		self::$components         = [];
		self::$session_cards      = [];
		self::$gift_card_features = true;
		self::$cards              = [];
		self::$card_meta          = [];
		self::$activity           = [];
		self::$redeemed           = [];
		self::$redeeming_off      = false;
	}
}
