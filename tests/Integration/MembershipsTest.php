<?php
/**
 * Tests for the Memberships conditions: the plans a shopper has access to
 * and how long they have been a member. Memberships itself is a stand-in
 * (tests/Stubs/stand-ins.php).
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\WC\Cart\Snapshot;
use SugarCommerce\WC\Conditions\Data\Options;
use SugarCommerce\WC\Tests\Stubs\Answers;
use WC_Memberships_User_Membership;

/**
 * Tests for the Memberships conditions.
 */
final class MembershipsTest extends TestCase {

	use Judging;

	/**
	 * Register every condition once.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->register_conditions();
	}

	/**
	 * Access as Memberships gives it: active and pending cancellation
	 * count, paused does not; membership counts from the first one, in
	 * any status. Read once for every condition.
	 *
	 * @return void
	 */
	public function test_a_members_plans_and_time_as_a_member(): void {
		$user_id = self::factory()->user->create();

		Answers::$memberships[ $user_id ] = [
			new WC_Memberships_User_Membership( 5, 'active', strtotime( '-400 days' ) ),
			new WC_Memberships_User_Membership( 6, 'paused', strtotime( '-800 days' ) ),
			new WC_Memberships_User_Membership( 7, 'pending', strtotime( '-10 days' ) ),
		];

		$member = new Snapshot( user_id: $user_id );

		$this->assertTrue( $this->judged( $member, 'wc_memberships_plans', 'any', [ '5' ] ) );
		$this->assertTrue( $this->judged( $member, 'wc_memberships_plans', 'any', [ '7' ] ), 'Pending cancellation still has access.' );
		$this->assertTrue( $this->judged( $member, 'wc_memberships_plans', 'none', [ '6' ] ), 'Paused has none.' );
		$this->assertTrue( $this->judged( $member, 'wc_memberships_member_since', '>=', [ 'number' => 799, 'unit' => 'day' ] ) );
		$this->assertFalse( $this->judged( $member, 'wc_memberships_member_since', '>=', [ 'number' => 801, 'unit' => 'day' ] ) );
		$this->assertSame( 1, Answers::$membership_reads );
	}

	/**
	 * A guest has no plan and no time as a member -- even with someone
	 * signed in, whom Memberships would read for 0.
	 *
	 * @return void
	 */
	public function test_a_guest_is_no_member(): void {
		$signed_in = self::factory()->user->create();

		Answers::$memberships[ $signed_in ] = [ new WC_Memberships_User_Membership( 5, 'active', strtotime( '-1 year' ) ) ];
		wp_set_current_user( $signed_in );

		$guest = new Snapshot();

		$this->assertTrue( $this->judged( $guest, 'wc_memberships_plans', 'none', [ '5' ] ) );
		$this->assertFalse( $this->judged( $guest, 'wc_memberships_member_since', '>=', [ 'number' => 0, 'unit' => 'day' ] ) );
		$this->assertSame( 0, Answers::$membership_reads );
	}

	/**
	 * The plans to pick from, by name.
	 *
	 * @return void
	 */
	public function test_plans_to_pick_from(): void {
		Answers::$plans = [
			5 => 'Gold',
			6 => 'Silver &amp; Bronze',
		];

		$this->assertSame(
			[
				[
					'value' => '5',
					'label' => 'Gold',
				],
				[
					'value' => '6',
					'label' => 'Silver & Bronze',
				],
			],
			Options::membership_plans()
		);
	}
}
