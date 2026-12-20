<?php
/**
 * Money
 *
 * @package     SugarCommerce\WC\Conditions\Data
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Conditions\Data;

/**
 * Amounts of money as the shop writes them.
 *
 * @since 1.0.0
 */
final class Money {

	/**
	 * The step a money field takes: the shop's smallest amount, as its
	 * prices show -- 0.01 for two decimals, 0.001 for dinars, 1 for yen. A
	 * field stepping by 0.01 would have the browser refuse 12.345.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public static function step(): float {
		$decimals = max( 0, wc_get_price_decimals() );

		return round( 10 ** -$decimals, $decimals );
	}
}
