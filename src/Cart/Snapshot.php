<?php
/**
 * Snapshot
 *
 * @package     SugarCommerce\WC\Cart
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Cart;

use SugarCommerce\WC\Units;

/**
 * Everything a rule can ask about a cart, read once.
 *
 * The conditions read this, handed in as the `cart` argument, never
 * WooCommerce's session: so one rule can be judged against the shopper's
 * cart, against one shipping package of it (its own items and address), or
 * against a cart made up to test the rules, and give the same answer for
 * the same cart. {@see Reader} builds one from WooCommerce.
 *
 * Money follows the shop's own choice for the cart: with tax when the cart
 * shows prices with tax, without it otherwise, so a rule is written in the
 * amounts the shopper sees. The items' amounts are the lines' own; the
 * totals for discounts, shipping, fees and the whole order are the cart's
 * as WooCommerce last added it up, the whole cart's even in a package.
 *
 * A bundle or a composite is one item, as the extensions count it in the
 * cart: what it holds is part of it ({@see Line::$part_of}). Counts --
 * items, the most of one, different products -- count the bundle; money
 * is each line's own, so whichever line the shop priced is counted once;
 * what the cart holds -- products, categories, tags -- is everything, the
 * bundle's contents too. Where only some of a bundle's lines are here --
 * the items a rule picked -- the bundle still counts once. A shipping
 * package is read from its own lines: one without the bundle's line (a
 * virtual bundle whose products ship on their own) counts what it ships.
 *
 * A gift card (WooCommerce Gift Cards) pays for the order; it is not a
 * discount: the total is the order's before gift cards, and what they pay
 * is apart.
 *
 * @since 1.0.0
 */
final class Snapshot {

	/**
	 * Build a snapshot.
	 *
	 * @param Line[]   $lines                The cart's lines.
	 * @param bool     $tax_inclusive        Whether amounts are read with tax.
	 * @param string   $weight_unit          The shop's weight unit: `kg`, `g`, `lbs`, `oz`.
	 * @param string   $dimension_unit       The shop's length unit: `cm`, `m`, `mm`, `in`, `yd`.
	 * @param Address  $shipping             Where it is going.
	 * @param Address  $billing              The billing address.
	 * @param string[] $coupons              The coupon codes applied, as WooCommerce formats them.
	 * @param string[] $shipping_methods     The shipping chosen: each rate's id (`flat_rate:3`) and its method (`flat_rate`).
	 * @param string   $payment_method       The payment method chosen, e.g. `cod`; '' while none is.
	 * @param string   $email                The shopper's email, '' while unknown.
	 * @param int      $user_id              The shopper's account, 0 for a guest.
	 * @param float    $total                The order total, everything in, tax too: before gift cards pay any of it.
	 * @param float    $discount_total       The coupons' discount, before tax.
	 * @param float    $discount_tax         The tax on that.
	 * @param float    $shipping_total       Shipping, before tax.
	 * @param float    $shipping_tax         The tax on that.
	 * @param float    $fee_total            Fees, before tax.
	 * @param float    $fee_tax              The tax on that.
	 * @param float    $tax_total            All the tax.
	 * @param bool     $free_shipping_coupon Whether a coupon applied grants free shipping.
	 * @param int      $started              When the first item went in, a Unix time; 0 when not known.
	 * @param string   $ip                   The shopper's IP address, as WooCommerce records it on an order.
	 * @param string   $ip_country           The country of that address, two letters; '' when not known.
	 * @param string   $account_email        The signed-in account's email, which typing cannot change; '' for a guest.
	 * @param bool     $vat_exempt           Whether the shopper pays no tax, as WooCommerce marks them.
	 * @param string   $currency             The currency the cart or order is in; '' when not known.
	 * @param bool     $recurring            Whether this is a WooCommerce Subscriptions cart working out a future payment.
	 * @param float    $points_redeemed      What points redeemed with Points and Rewards took off, before tax.
	 * @param float    $points_redeemed_tax  The tax on that.
	 * @param string   $vat_number           The VAT number given, for WooCommerce EU VAT Number; '' for none.
	 * @param float    $gift_cards           What gift cards pay of the total (WooCommerce Gift Cards), tax in.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		public readonly array $lines = [],
		public readonly bool $tax_inclusive = false,
		public readonly string $weight_unit = 'kg',
		public readonly string $dimension_unit = 'cm',
		public readonly Address $shipping = new Address(),
		public readonly Address $billing = new Address(),
		public readonly array $coupons = [],
		public readonly array $shipping_methods = [],
		public readonly string $payment_method = '',
		public readonly string $email = '',
		public readonly int $user_id = 0,
		public readonly float $total = 0.0,
		public readonly float $discount_total = 0.0,
		public readonly float $discount_tax = 0.0,
		public readonly float $shipping_total = 0.0,
		public readonly float $shipping_tax = 0.0,
		public readonly float $fee_total = 0.0,
		public readonly float $fee_tax = 0.0,
		public readonly float $tax_total = 0.0,
		public readonly bool $free_shipping_coupon = false,
		public readonly int $started = 0,
		public readonly string $ip = '',
		public readonly string $ip_country = '',
		public readonly string $account_email = '',
		public readonly bool $vat_exempt = false,
		public readonly string $currency = '',
		public readonly bool $recurring = false,
		public readonly float $points_redeemed = 0.0,
		public readonly float $points_redeemed_tax = 0.0,
		public readonly string $vat_number = '',
		public readonly float $gift_cards = 0.0,
	) {}

	/**
	 * The same cart with only the items a rule picked: what "quantity of
	 * the items in…" measures.
	 *
	 * @param Scope $scope The picks.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public function within( Scope $scope ): self {
		return new self(
			...array_merge(
				get_object_vars( $this ),
				[ 'lines' => array_values( array_filter( $this->lines, [ $scope, 'matches' ] ) ) ]
			)
		);
	}

	/**
	 * The same cart with other lines going to another address: one
	 * shipping package of it.
	 *
	 * @param Line[]  $lines    The package's lines.
	 * @param Address $shipping The package's destination.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public function with_lines( array $lines, Address $shipping ): self {
		return new self(
			...array_merge(
				get_object_vars( $this ),
				[
					'lines'    => $lines,
					'shipping' => $shipping,
				]
			)
		);
	}

	/**
	 * The arguments to judge a rule with: this cart; who is buying, for the
	 * customer conditions and sugarcommerce/conditions' user and email ones;
	 * the IP address and products its velocity ones count by; and the
	 * billing and IP countries its location ones compare. What is unknown --
	 * a guest's email before it is typed -- is left out, so a rule asking
	 * about it waits rather than reading a blank.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public function args(): array {
		$args = [
			'cart'             => $this,
			'user_id'          => $this->user_id,
			'cart_product_ids' => $this->product_ids(),
		];

		$known = [
			'email'           => $this->email,
			'ip'              => $this->ip,
			'ip_country'      => $this->ip_country,
			'billing_country' => $this->billing->country,
		];

		return $args + array_filter( $known, static fn( string $value ): bool => '' !== $value );
	}

	/**
	 * Whether there is nothing in it.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function is_empty(): bool {
		return [] === $this->lines;
	}

	/**
	 * How many items, every quantity counted: a bundle as one, not again
	 * for what it holds.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function quantity(): int {
		return array_sum( array_map( static fn( array $item ): int => $item[0]->quantity, $this->items() ) );
	}

	/**
	 * What the items come to before coupons.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function subtotal(): float {
		return array_sum( array_map( fn( Line $line ): float => $this->taxed( $line->subtotal, $line->subtotal_tax ), $this->lines ) );
	}

	/**
	 * What the items come to after coupons.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function net(): float {
		return array_sum( array_map( fn( Line $line ): float => $this->taxed( $line->total, $line->total_tax ), $this->lines ) );
	}

	/**
	 * What the coupons take off.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function discount(): float {
		return $this->taxed( $this->discount_total, $this->discount_tax );
	}

	/**
	 * What gift cards pay of the order.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function paid_with_gift_cards(): float {
		return $this->gift_cards;
	}

	/**
	 * What points redeemed took off.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function paid_with_points(): float {
		return $this->taxed( $this->points_redeemed, $this->points_redeemed_tax );
	}

	/**
	 * The sellers of the items.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function vendor_ids(): array {
		return self::flat( array_map( static fn( Line $line ): array => $line->vendor_ids, $this->lines ) );
	}

	/**
	 * Whether an item has no seller: the shop's own.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_shop_items(): bool {
		return $this->any( static fn( Line $line ): bool => [] === $line->vendor_ids );
	}

	/**
	 * The add-ons chosen, by name.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public function addons(): array {
		return self::words( array_map( static fn( Line $line ): array => $line->addons, $this->lines ) );
	}

	/**
	 * How the subscriptions are billed.
	 *
	 * @return string[] `day`, `week`, `month`, `year`.
	 * @since 1.0.0
	 */
	public function subscription_periods(): array {
		return self::words( array_map( static fn( Line $line ): array => $line->subscription && '' !== $line->subscription_period ? [ $line->subscription_period ] : [], $this->lines ) );
	}

	/**
	 * What paying for the subscriptions is: `new` for one bought now, or
	 * the kind Subscriptions marked.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public function subscription_kinds(): array {
		return self::words(
			array_map(
				static function ( Line $line ): array {
					if ( '' !== $line->subscription_kind ) {
						return [ $line->subscription_kind ];
					}

					return $line->subscription ? [ 'new' ] : [];
				},
				$this->lines
			)
		);
	}

	/**
	 * Whether an item is a subscription.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_subscription(): bool {
		return $this->any( static fn( Line $line ): bool => $line->subscription );
	}

	/**
	 * Whether a subscription starts with a free trial.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_trial(): bool {
		return $this->any( static fn( Line $line ): bool => $line->subscription_trial );
	}

	/**
	 * Whether a subscription has a sign-up fee.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_sign_up_fee(): bool {
		return $this->any( static fn( Line $line ): bool => $line->subscription_sign_up_fee );
	}

	/**
	 * The most of one item in the cart: a line's quantity, a bundle's for
	 * a bundle.
	 *
	 * @return int 0 without any.
	 * @since 1.0.0
	 */
	public function largest_quantity(): int {
		return (int) max( [ 0, ...array_map( static fn( array $item ): int => $item[0]->quantity, $this->items() ) ] );
	}

	/**
	 * The dearest item's price, for one, before coupons: a bundle's with
	 * what it holds, as the shopper pays for it.
	 *
	 * @return float 0 without any.
	 * @since 1.0.0
	 */
	public function dearest_item(): float {
		$prices = [];

		foreach ( $this->items() as [ $item, $lines ] ) {
			$prices[] = $item->quantity > 0 ? array_sum( array_map( fn( Line $line ): float => $this->taxed( $line->subtotal, $line->subtotal_tax ), $lines ) ) / $item->quantity : 0.0;
		}

		return (float) max( [ 0.0, ...$prices ] );
	}

	/**
	 * What shipping costs.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function shipping_cost(): float {
		return $this->taxed( $this->shipping_total, $this->shipping_tax );
	}

	/**
	 * What the fees come to.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function fees(): float {
		return $this->taxed( $this->fee_total, $this->fee_tax );
	}

	/**
	 * The products in it: each product, and each variation as well as its
	 * product, so a rule naming either finds it.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function product_ids(): array {
		$ids = [];

		foreach ( $this->lines as $line ) {
			$ids[] = $line->product_id;

			if ( $line->variation_id > 0 ) {
				$ids[] = $line->variation_id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * The products the cart holds as part of a bundle or a composite: each
	 * product, and each variation as well as its product.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function bundled_product_ids(): array {
		$ids = [];

		foreach ( $this->lines as $line ) {
			if ( null !== $line->part_of ) {
				array_push( $ids, $line->product_id, ...( $line->variation_id > 0 ? [ $line->variation_id ] : [] ) );
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * How many different products, whatever their quantities; each
	 * variation counted as its own, a bundle as one.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function distinct_products(): int {
		return count( array_unique( array_map( static fn( array $item ): int => $item[0]->variation_id ?: $item[0]->product_id, $this->items() ) ) );
	}

	/**
	 * The categories its products are in.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function category_ids(): array {
		return self::flat( array_map( static fn( Line $line ): array => $line->category_ids, $this->lines ) );
	}

	/**
	 * The tags its products carry.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function tag_ids(): array {
		return self::flat( array_map( static fn( Line $line ): array => $line->tag_ids, $this->lines ) );
	}

	/**
	 * The brands of its products.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function brand_ids(): array {
		return self::flat( array_map( static fn( Line $line ): array => $line->brand_ids, $this->lines ) );
	}

	/**
	 * The attribute values of its items: what each variation was chosen in.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function attribute_ids(): array {
		return self::flat( array_map( static fn( Line $line ): array => $line->attribute_ids, $this->lines ) );
	}

	/**
	 * The shipping classes of the items to be shipped; 0 for an item without
	 * one, so a rule can name "No Shipping Class".
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function shipping_class_ids(): array {
		return self::flat( array_map( static fn( Line $line ): array => $line->needs_shipping ? [ $line->shipping_class_id ] : [], $this->lines ) );
	}

	/**
	 * The product types in it.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public function product_types(): array {
		return array_values( array_unique( array_map( static fn( Line $line ): string => $line->type, $this->lines ) ) );
	}

	/**
	 * What it weighs, every quantity counted.
	 *
	 * @param string $unit The unit wanted; the shop's own when ''.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function weight( string $unit = '' ): float {
		$weight = array_sum( array_map( static fn( Line $line ): float => $line->weight * $line->quantity, $this->lines ) );

		return '' === $unit ? $weight : Units::weight( $weight, $unit, $this->weight_unit );
	}

	/**
	 * The longest side of the largest item.
	 *
	 * @param string $unit The unit wanted; the shop's own when ''.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function longest_side( string $unit = '' ): float {
		return $this->side( 0, $unit );
	}

	/**
	 * One side of the items, the largest of any item: each item's sides
	 * sorted longest first, then the greatest at that place. Every item fits
	 * a box when its longest, middle and shortest sides are no more than the
	 * box's.
	 *
	 * @param int    $rank 0 for the longest sides, 1 the middle, 2 the shortest.
	 * @param string $unit The unit wanted; the shop's own when ''.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function side( int $rank, string $unit = '' ): float {
		$rank = max( 0, min( 2, $rank ) );
		$side = $this->most( static fn( Line $line ): float => $line->sides()[ $rank ] );

		return '' === $unit ? $side : Units::length( $side, $unit, $this->dimension_unit );
	}

	/**
	 * The greatest length plus girth of any item.
	 *
	 * @param string $unit The unit wanted; the shop's own when ''.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function length_and_girth( string $unit = '' ): float {
		$size = $this->most( static fn( Line $line ): float => $line->length_and_girth() );

		return '' === $unit ? $size : Units::length( $size, $unit, $this->dimension_unit );
	}

	/**
	 * What the heaviest single item weighs.
	 *
	 * @param string $unit The unit wanted; the shop's own when ''.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function heaviest_item( string $unit = '' ): float {
		$weight = $this->most( static fn( Line $line ): float => $line->weight );

		return '' === $unit ? $weight : Units::weight( $weight, $unit, $this->weight_unit );
	}

	/**
	 * What a courier charges for: the weight, or the weight worked out from
	 * the size, whichever is greater. The size-based weight is the items'
	 * volume over the courier's divisor: cubic centimetres per kilogram,
	 * or cubic inches per pound.
	 *
	 * @param string $unit    `kg` or `lb`.
	 * @param float  $divisor The courier's divisor, such as 5000 (cm³ per kg) or 139 (in³ per lb).
	 *
	 * @return float In `$unit`.
	 * @since 1.0.0
	 */
	public function chargeable_weight( string $unit, float $divisor ): float {
		$pounds = in_array( $unit, [ 'lb', 'lbs' ], true );
		$weight = $this->weight( $pounds ? 'lbs' : 'kg' );
		$sized  = $divisor > 0 ? $this->volume( $pounds ? 'in' : 'cm' ) / $divisor : 0.0;

		return max( $weight, $sized );
	}

	/**
	 * Whether an item to be shipped has no weight entered.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function missing_weight(): bool {
		return $this->any( static fn( Line $line ): bool => $line->needs_shipping && ! $line->has_weight() );
	}

	/**
	 * Whether an item to be shipped is missing a length, width or height.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function missing_size(): bool {
		return $this->any( static fn( Line $line ): bool => $line->needs_shipping && ! $line->has_size() );
	}

	/**
	 * The space everything takes, every quantity counted.
	 *
	 * @param string $unit The length unit it is cubed in; the shop's own when ''.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function volume( string $unit = '' ): float {
		$volume = array_sum( array_map( static fn( Line $line ): float => $line->volume(), $this->lines ) );

		return '' === $unit ? $volume : $volume * Units::length( 1.0, $unit, $this->dimension_unit ) ** 3;
	}

	/**
	 * Whether any item is on sale.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_sale_items(): bool {
		return $this->any( static fn( Line $line ): bool => $line->on_sale );
	}

	/**
	 * Whether any item is on backorder.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_backorders(): bool {
		return $this->any( static fn( Line $line ): bool => $line->on_backorder );
	}

	/**
	 * Whether anything in it has to be shipped.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function needs_shipping(): bool {
		return $this->any( static fn( Line $line ): bool => $line->needs_shipping );
	}

	/**
	 * Whether any item is virtual.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_virtual(): bool {
		return $this->any( static fn( Line $line ): bool => $line->virtual );
	}

	/**
	 * Whether any item comes with downloads.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_downloads(): bool {
		return $this->any( static fn( Line $line ): bool => $line->downloadable );
	}

	/**
	 * How long ago the first item went in, in seconds.
	 *
	 * @param int $now The time now, a Unix time.
	 *
	 * @return int|null Null when not known.
	 * @since 1.0.0
	 */
	public function age( int $now ): ?int {
		return $this->started > 0 ? max( 0, $now - $this->started ) : null;
	}

	/**
	 * Whether any item is a gift card being bought.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_gift_card_products(): bool {
		return $this->any( static fn( Line $line ): bool => $line->gift_card );
	}

	/**
	 * Whether any item is a bundle (Product Bundles) or a composite
	 * (Composite Products), of this product type.
	 *
	 * @param string $type `bundle` or `composite`.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_type( string $type ): bool {
		return in_array( $type, $this->product_types(), true );
	}

	/**
	 * The items: each line of its own, and each bundle or composite with
	 * the lines here that are part of it -- once, even when the bundle's
	 * own line is not among the items a rule picked.
	 *
	 * @return array<int, array{0: Line, 1: Line[]}> The item, and its lines here.
	 * @since 1.0.0
	 */
	private function items(): array {
		$items = [];

		foreach ( $this->lines as $line ) {
			$item = $line->item();
			$id   = spl_object_id( $item );

			$items[ $id ] ??= [ $item, [] ];
			$items[ $id ][1][] = $line;
		}

		return array_values( $items );
	}

	/**
	 * An amount with its tax, when amounts are read with tax.
	 *
	 * @param float $amount The amount before tax.
	 * @param float $tax    The tax on it.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	private function taxed( float $amount, float $tax ): float {
		return $amount + ( $this->tax_inclusive ? $tax : 0.0 );
	}

	/**
	 * The greatest of a measure across the lines; 0 without any.
	 *
	 * @param callable $measure `fn( Line $line ): float`.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	private function most( callable $measure ): float {
		return (float) max( [ 0.0, ...array_map( $measure, $this->lines ) ] );
	}

	/**
	 * Whether any line passes a test.
	 *
	 * @param callable $test `fn( Line $line ): bool`.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function any( callable $test ): bool {
		return [] !== array_filter( $this->lines, $test );
	}

	/**
	 * Lists of ids as one, each id once.
	 *
	 * @param array<int, int[]> $lists The lists.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	private static function flat( array $lists ): array {
		return array_values( array_unique( array_map( 'intval', array_merge( [], ...$lists ) ) ) );
	}

	/**
	 * Lists of names as one, each once.
	 *
	 * @param array<int, string[]> $lists The lists.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function words( array $lists ): array {
		return array_values( array_unique( array_map( 'strval', array_merge( [], ...$lists ) ) ) );
	}
}
