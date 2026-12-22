<?php
/**
 * Judging one rule against a cart with every condition registered.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\Conditions\Conditions as Engine;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Conditions;

/**
 * Every WooCommerce condition in one set, failing what it cannot read, and
 * one rule judged with it.
 */
trait Judging {

	/**
	 * The set the tests judge with.
	 *
	 * @var string
	 */
	private static string $judging_set = 'wc_judging_test';

	/**
	 * Register every condition once.
	 *
	 * @return void
	 */
	private function register_conditions(): void {
		if ( null === Registry::get_set( self::$judging_set ) ) {
			Engine::register(
				self::$judging_set,
				[
					'post_type'     => false,
					'unknown_fails' => true,
					'conditions'    => Conditions::get_all(),
				]
			);
		}
	}

	/**
	 * Whether one rule matches a cart.
	 *
	 * @param Snapshot $cart      The cart.
	 * @param string   $condition The condition.
	 * @param string   $operator  The operator.
	 * @param mixed    $value     The rule's value.
	 * @param array    $extra     More arguments: the order, the rule's `_unit`…
	 *
	 * @return bool
	 */
	private function judged( Snapshot $cart, string $condition, string $operator, mixed $value, array $extra = [] ): bool {
		return Engine::matches( self::$judging_set, $this->rule( $condition, $operator, $value ), $extra + $cart->args() );
	}

	/**
	 * One group of one rule.
	 *
	 * @param string $condition The condition.
	 * @param string $operator  The operator.
	 * @param mixed  $value     The rule's value.
	 *
	 * @return array
	 */
	private function rule( string $condition, string $operator, mixed $value ): array {
		return [
			[
				'rules' => [
					[
						'condition' => $condition,
						'operator'  => $operator,
						'value'     => $value,
					],
				],
			],
		];
	}
}
