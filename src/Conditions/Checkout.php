<?php
/**
 * Checkout Conditions
 *
 * @package     SugarCommerce\WC\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions;

use SugarCommerce\Conditions\Helpers\DateTime;
use SugarCommerce\Conditions\Operators;
use SugarCommerce\Conditions\Options\Periods;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Data\Options;

/**
 * What the shopper picked at checkout -- how to pay, how it is shipped --
 * and how long they took to get there.
 *
 * @since 1.0.0
 */
final class Checkout {

	/**
	 * The checkout conditions.
	 *
	 * @return array<string, array>
	 * @since 1.0.0
	 */
	public static function get_all(): array {
		$group = __( 'Checkout', 'sugarcommerce' );

		return [
			'wc_checkout_payment_method'  => [
				'label'         => __( 'Payment method', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select payment methods...', 'sugarcommerce' ),
				'description'   => __( 'The payment method chosen at checkout. Not known until the shopper reaches the checkout.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::payment_methods(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?string => '' === $cart->payment_method ? null : $cart->payment_method ),
				'required_args' => [ 'cart' ],
			],
			'wc_checkout_shipping_method' => [
				'label'         => __( 'Shipping method', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select shipping methods...', 'sugarcommerce' ),
				'description'   => __( 'The shipping chosen: a kind of shipping in every zone, such as any Flat rate, or one zone\'s own. An order with nothing to ship has none.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::shipping_methods(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?array => [] === $cart->shipping_methods && $cart->needs_shipping() ? null : $cart->shipping_methods ),
				'required_args' => [ 'cart' ],
			],
			'wc_checkout_vat_exempt'      => [
				'label'         => __( 'Tax exempt', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'boolean',
				'description'   => __( 'Whether the shopper pays no tax on this order, as WooCommerce marks them: the EU VAT Number extension does for a valid VAT number.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): bool => $cart->vat_exempt ),
				'required_args' => [ 'cart' ],
			],
			'wc_checkout_currency'        => [
				'label'         => __( 'Currency', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'select',
				'multiple'      => true,
				'placeholder'   => __( 'Select currencies...', 'sugarcommerce' ),
				'description'   => __( 'The currency the shopper pays in. Only changes with a plugin that lets shoppers pick a currency.', 'sugarcommerce' ),
				'options'       => static fn(): array => Options::currencies(),
				'operators'     => Operators::collection_any_none(),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart ): ?string => '' === $cart->currency ? null : $cart->currency ),
				'required_args' => [ 'cart' ],
			],
			'wc_checkout_cart_age'        => [
				'label'         => __( 'Time since the first item went in', 'sugarcommerce' ),
				'group'         => $group,
				'type'          => 'number_unit',
				'units'         => Periods::get_units(),
				'placeholder'   => __( 'e.g. 1', 'sugarcommerce' ),
				'min'           => 0,
				'step'          => 1,
				'description'   => __( 'How long ago the shopper put the first item in the cart. A checkout seconds after is usually a script, not a person. Carts started before this was switched on have no time, so a rule asking about it does not apply to them.', 'sugarcommerce' ),
				'compare_value' => Conditions::reading( static fn( Snapshot $cart, mixed $value, array $args ): ?int => $cart->started > 0 ? DateTime::get_age_from_timestamp( $cart->started, (string) ( $args['_unit'] ?? 'minute' ) ) : null ),
				'required_args' => [ 'cart' ],
			],
		];
	}
}
