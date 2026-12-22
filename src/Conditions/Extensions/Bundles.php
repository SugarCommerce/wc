<?php
/**
 * Bundles Conditions
 *
 * @package     SugarCommerce\WC\Conditions\Extensions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Extensions;

use SugarCommerce\Conditions\Operators;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Conditions;
use SugarCommerce\WC\Conditions\Data\Options;
use SugarCommerce\WC\Extensions\Bundles as BundlesReader;
use SugarCommerce\WC\Extensions\Composites as CompositesReader;

/**
 * Product Bundles and Composite Products conditions: whether the cart
 * holds a bundle or a composite, and the products inside them. Every
 * other condition already reads a bundle as one item and finds the
 * products in it ({@see Snapshot}); these tell bundled from bought alone.
 *
 * @since 1.0.0
 */
final class Bundles {

	/**
	 * The conditions of whichever of the two extensions is active.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group      = __( 'Bundles', 'sugarcommerce' );
		$conditions = [];

		if ( BundlesReader::is_active() ) {
			$conditions['wc_bundles_has_bundle'] = [
				'label'         => __( 'Has a Bundle', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the cart holds a product bundle.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->has_type( BundlesReader::TYPE ) ),
				'required_args' => [ 'cart' ],
			];
		}

		if ( CompositesReader::is_active() ) {
			$conditions['wc_bundles_has_composite'] = [
				'label'         => __( 'Has a Composite Product', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the cart holds a composite product, put together from its components.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->has_type( CompositesReader::TYPE ) ),
				'required_args' => [ 'cart' ],
			];
		}

		$conditions['wc_bundles_contents'] = [
			'label'         => __( 'Products Inside a Bundle', 'sugarcommerce' ),
			'group'         => $group,
			'type'          => 'ajax',
			'multiple'      => true,
			'placeholder'   => __( 'Search products...', 'sugarcommerce' ),
			'description'   => __( 'The products the cart holds as part of a bundle or a composite, not bought on their own. Products finds them either way.', 'sugarcommerce' ),
			'operators'     => Operators::collection(),
			'ajax'          => static fn( ?string $search, ?array $ids ): array => Options::products( $search, $ids ),
			'compare_value' => Conditions::reading( static fn( Snapshot $cart ): array => $cart->bundled_product_ids() ),
			'required_args' => [ 'cart' ],
		];

		return $conditions;
	}
}
