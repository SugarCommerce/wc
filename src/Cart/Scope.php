<?php
/**
 * Scope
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
 * Which of the cart's items a rule measures: the picks of a "quantity of
 * the items in…" rule, such as `product_cat:12`, `class:3` or
 * `status:on_sale`.
 *
 * Picks of one kind are alternatives -- Shirts or Hoodies. Different kinds
 * narrow it -- Shirts that are on sale. Each status is a kind of its own,
 * so two statuses must both hold. A pick of a kind it does not know
 * matches nothing.
 *
 * What a bundle or a composite holds is picked with it, as the extensions
 * let a coupon for the bundle discount what is in it: a bundle in Gift
 * Sets picks its contents too. A product inside a bundle is picked by its
 * own picks as well, and the bundle then counts as one item picked.
 *
 * @since 1.0.0
 */
final class Scope {

	/**
	 * The kinds a pick names, beside `status`.
	 *
	 * @since 1.0.0
	 */
	public const array KINDS = [ 'product', 'product_cat', 'product_tag', 'product_brand', 'attribute', 'class', 'type', 'vendor' ];

	/**
	 * The statuses an item can be picked by.
	 *
	 * @since 1.0.0
	 */
	public const array STATUSES = [ 'on_sale', 'backorder', 'virtual', 'downloadable', 'needs_shipping', 'no_weight', 'no_size', 'subscription', 'has_addons', 'gift_card' ];

	/**
	 * The picks, by kind.
	 *
	 * @param array<string, array<int|string>> $kinds Kind => its values; `status:{name}` => [ true ].
	 */
	private function __construct( private readonly array $kinds ) {}

	/**
	 * Read a rule's picks.
	 *
	 * @param array $picks Such as `product_cat:12`.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public static function of( array $picks ): self {
		$kinds = [];

		foreach ( $picks as $pick ) {
			if ( ! is_string( $pick ) || ! str_contains( $pick, ':' ) ) {
				continue;
			}

			[ $kind, $value ] = explode( ':', $pick, 2 );

			if ( 'status' === $kind ) {
				$kinds[ 'status:' . $value ] = [ true ];
			} else {
				$kinds[ $kind ][] = 'type' === $kind ? $value : (int) $value;
			}
		}

		return new self( $kinds );
	}

	/**
	 * Whether nothing was picked.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function is_empty(): bool {
		return [] === $this->kinds;
	}

	/**
	 * Whether a line is one of the items picked.
	 *
	 * @param Line $line The line.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function matches( Line $line ): bool {
		return $this->picks( $line ) || ( null !== $line->part_of && $this->picks( $line->part_of ) );
	}

	/**
	 * Whether a line itself matches every kind picked.
	 *
	 * @param Line $line The line.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function picks( Line $line ): bool {
		if ( $this->is_empty() ) {
			return false;
		}

		foreach ( $this->kinds as $kind => $values ) {
			if ( ! $this->kind_matches( $kind, $values, $line ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a line matches one kind's picks.
	 *
	 * @param string            $kind   The kind.
	 * @param array<int|string> $values Its picks.
	 * @param Line              $line   The line.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function kind_matches( string $kind, array $values, Line $line ): bool {
		return match ( $kind ) {
			'product'          => in_array( $line->product_id, $values, true ) || ( $line->variation_id > 0 && in_array( $line->variation_id, $values, true ) ),
			'product_cat'      => [] !== array_intersect( $line->category_ids, $values ),
			'product_tag'      => [] !== array_intersect( $line->tag_ids, $values ),
			'product_brand'    => [] !== array_intersect( $line->brand_ids, $values ),
			'attribute'        => [] !== array_intersect( $line->attribute_ids, $values ),
			'vendor'           => [] !== array_intersect( $line->vendor_ids, $values ),
			'class'            => in_array( $line->shipping_class_id, $values, true ),
			'type'             => in_array( $line->type, $values, true ),
			'status:on_sale'   => $line->on_sale,
			'status:backorder' => $line->on_backorder,
			'status:virtual'   => $line->virtual,
			'status:downloadable' => $line->downloadable,
			'status:needs_shipping' => $line->needs_shipping,
			'status:no_weight' => ! $line->packed && ! $line->has_weight(),
			'status:no_size'   => ! $line->packed && ! $line->has_size(),
			'status:subscription' => $line->subscription,
			'status:has_addons' => [] !== $line->addons,
			'status:gift_card' => $line->gift_card,
			default            => false,
		};
	}
}
