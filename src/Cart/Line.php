<?php
/**
 * Line
 *
 * @package     SugarCommerce\WC\Cart
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Cart;

/**
 * One line of a cart, read once: what a rule can ask about it.
 *
 * Amounts are the whole line (every unit), before tax, with the tax beside
 * them, as WooCommerce keeps a cart line. Weight and sizes are for one unit,
 * in the shop's own units. A variation's line carries its product's
 * categories, tags, brands and type, as WooCommerce's own coupon checks
 * read them, and the attribute values the shopper chose.
 *
 * A product bundled in a Product Bundles bundle or a Composite Products
 * composite is a line of its own, as WooCommerce keeps it, and knows the
 * line it is part of: so a rule finds a product inside a bundle, yet counts
 * the bundle as the one item the shopper bought.
 *
 * @since 1.0.0
 */
final class Line {

	/**
	 * Build a line.
	 *
	 * @param int    $product_id        The product; a variation's parent.
	 * @param int    $variation_id      The variation, 0 for a plain product.
	 * @param int    $quantity          How many.
	 * @param float  $subtotal          The line before coupons, before tax.
	 * @param float  $subtotal_tax      The tax on that.
	 * @param float  $total             The line after coupons, before tax.
	 * @param float  $total_tax         The tax on that.
	 * @param float  $weight            One unit's weight, in the shop's unit.
	 * @param float  $length            One unit's length, in the shop's unit.
	 * @param float  $width             One unit's width.
	 * @param float  $height            One unit's height.
	 * @param int    $shipping_class_id The shipping class, 0 for none.
	 * @param int[]  $category_ids      The product's categories.
	 * @param int[]  $tag_ids           The product's tags.
	 * @param string $type              The product's type: `simple`, `variable`…
	 * @param bool   $on_sale           Whether it is on sale.
	 * @param bool   $on_backorder      Whether this quantity is on backorder.
	 * @param bool   $needs_shipping    Whether it has to be shipped.
	 * @param int[]  $brand_ids         The product's brands.
	 * @param int[]  $attribute_ids     The attribute values: a variation's chosen ones.
	 * @param bool   $virtual           Whether it is virtual.
	 * @param bool   $downloadable      Whether it comes with downloads.
	 * @param int[]    $vendor_ids               The sellers it is sold by (Product Vendors).
	 * @param string[] $addons                   The add-ons chosen for it, by name (Product Add-Ons).
	 * @param bool     $subscription             Whether it is a subscription (WooCommerce Subscriptions).
	 * @param string   $subscription_period      How it is billed: `day`, `week`, `month` or `year`; '' for none.
	 * @param bool     $subscription_trial       Whether it starts with a free trial.
	 * @param bool     $subscription_sign_up_fee Whether it has a sign-up fee.
	 * @param string   $subscription_kind        What paying for it is: `renewal`, `resubscribe`, `switch`, `initial_payment`; '' for a purchase.
	 * @param Line|null $part_of                 The bundle or composite it is part of, the outermost; null for an item of its own.
	 * @param bool      $gift_card               Whether it is a gift card being bought (WooCommerce Gift Cards).
	 * @param bool      $packed                  Whether it is packed inside the bundle or composite it is part of: weighed and measured with it, not on its own.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		public readonly int $product_id = 0,
		public readonly int $variation_id = 0,
		public readonly int $quantity = 1,
		public readonly float $subtotal = 0.0,
		public readonly float $subtotal_tax = 0.0,
		public readonly float $total = 0.0,
		public readonly float $total_tax = 0.0,
		public readonly float $weight = 0.0,
		public readonly float $length = 0.0,
		public readonly float $width = 0.0,
		public readonly float $height = 0.0,
		public readonly int $shipping_class_id = 0,
		public readonly array $category_ids = [],
		public readonly array $tag_ids = [],
		public readonly string $type = 'simple',
		public readonly bool $on_sale = false,
		public readonly bool $on_backorder = false,
		public readonly bool $needs_shipping = true,
		public readonly array $brand_ids = [],
		public readonly array $attribute_ids = [],
		public readonly bool $virtual = false,
		public readonly bool $downloadable = false,
		public readonly array $vendor_ids = [],
		public readonly array $addons = [],
		public readonly bool $subscription = false,
		public readonly string $subscription_period = '',
		public readonly bool $subscription_trial = false,
		public readonly bool $subscription_sign_up_fee = false,
		public readonly string $subscription_kind = '',
		public readonly ?Line $part_of = null,
		public readonly bool $gift_card = false,
		public readonly bool $packed = false,
	) {}

	/**
	 * The item this line counts as: itself, or the bundle or composite it
	 * is part of.
	 *
	 * @return Line
	 * @since 1.0.0
	 */
	public function item(): Line {
		return $this->part_of ?? $this;
	}

	/**
	 * One unit's sides, longest first, in the shop's unit: whichever way
	 * round its length, width and height were entered.
	 *
	 * @return float[] Three sides.
	 * @since 1.0.0
	 */
	public function sides(): array {
		$sides = [ $this->length, $this->width, $this->height ];

		rsort( $sides );

		return $sides;
	}

	/**
	 * The line's longest side: one unit's, in the shop's unit.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function longest_side(): float {
		return $this->sides()[0];
	}

	/**
	 * One unit's length plus girth, as carriers measure it: the longest
	 * side, and twice the other two.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function length_and_girth(): float {
		[ $longest, $middle, $shortest ] = $this->sides();

		return $longest + 2 * ( $middle + $shortest );
	}

	/**
	 * Whether the product has a weight entered.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_weight(): bool {
		return $this->weight > 0;
	}

	/**
	 * Whether the product has all three sizes entered.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_size(): bool {
		return min( $this->length, $this->width, $this->height ) > 0;
	}

	/**
	 * The space the whole line takes: every unit's length × width × height,
	 * in the shop's unit cubed.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function volume(): float {
		return $this->length * $this->width * $this->height * $this->quantity;
	}
}
