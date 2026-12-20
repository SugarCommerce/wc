<?php
/**
 * Product Vendors
 *
 * @package     SugarCommerce\WC\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Extensions;

/**
 * The sellers of WooCommerce Product Vendors: a taxonomy on products,
 * read on a variation's parent. A product with no seller is the shop's
 * own.
 *
 * @since 1.0.0
 */
final class Vendors {

	/**
	 * The sellers' taxonomy.
	 *
	 * @since 1.0.0
	 */
	public const string TAXONOMY = 'wcpv_product_vendors';

	/**
	 * Whether Product Vendors is active: its taxonomy is registered.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_active(): bool {
		return taxonomy_exists( self::TAXONOMY );
	}
}
