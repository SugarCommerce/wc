<?php
/**
 * Units
 *
 * @package     SugarCommerce\WC
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC;

/**
 * Weights and lengths from the shop's units into the one a rule was written
 * in, by WooCommerce's own conversions.
 *
 * The rule builder's unit pickers (sugarcommerce/conditions) spell a pound
 * `lb` where WooCommerce says `lbs`, and offer feet, which WooCommerce does
 * not convert: both are put right here.
 *
 * @since 1.0.0
 */
final class Units {

	/**
	 * Inches in a foot.
	 *
	 * @since 1.0.0
	 */
	private const int INCHES_PER_FOOT = 12;

	/**
	 * A weight in another unit.
	 *
	 * @param float  $weight The weight.
	 * @param string $to     The unit wanted: `kg`, `g`, `lb` or `lbs`, `oz`.
	 * @param string $from   The unit it is in, the same spellings.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public static function weight( float $weight, string $to, string $from ): float {
		return (float) wc_get_weight( $weight, self::woocommerce_weight( $to ), self::woocommerce_weight( $from ) );
	}

	/**
	 * A length in another unit.
	 *
	 * @param float  $length The length.
	 * @param string $to     The unit wanted: `mm`, `cm`, `m`, `in`, `ft`, `yd`.
	 * @param string $from   The unit it is in, the same spellings.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public static function length( float $length, string $to, string $from ): float {
		$to   = strtolower( $to );
		$from = strtolower( $from );

		if ( 'ft' === $from ) {
			$length *= self::INCHES_PER_FOOT;
			$from    = 'in';
		}

		if ( 'ft' === $to ) {
			return self::length( $length, 'in', $from ) / self::INCHES_PER_FOOT;
		}

		return (float) wc_get_dimension( $length, $to, $from );
	}

	/**
	 * A weight unit as WooCommerce spells it.
	 *
	 * @param string $unit The unit.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function woocommerce_weight( string $unit ): string {
		$unit = strtolower( $unit );

		return 'lb' === $unit ? 'lbs' : $unit;
	}
}
