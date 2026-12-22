<?php
/**
 * Tests for gift cards: a gift card pays for an order, so the total is
 * the one before it; buying gift cards; and giving one away. Gift Cards
 * itself is a stand-in (tests/Stubs/stand-ins.php).
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

namespace SugarCommerce\WC\Tests\Integration;

use SugarCommerce\WC\Cart\Reader;
use SugarCommerce\WC\Extensions\GiftCards;
use SugarCommerce\WC\Tests\Stubs\Answers;
use WC_GC_Order_Item_Gift_Card;
use WP_Error;

/**
 * Tests for gift cards.
 */
final class GiftCardsTest extends TestCase {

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
	 * A cart of 50 a gift card pays 30 of: Gift Cards left 20 to pay; the
	 * order total is still 50.
	 *
	 * @return void
	 */
	public function test_a_carts_total_is_before_gift_cards(): void {
		WC()->cart->add_to_cart( $this->simple( [ 'regular_price' => '50' ] )->get_id() );
		WC()->cart->calculate_totals();

		// As Gift Cards does once WooCommerce has added the cart up.
		WC()->cart->set_total( 20 );
		Answers::$session_cards = [
			[
				'giftcard' => null,
				'amount'   => 30.0,
			],
		];

		$cart = Reader::cart();

		$this->assertEqualsWithDelta( 50.0, $cart->total, 0.001 );
		$this->assertTrue( $this->judged( $cart, 'wc_cart_total', '==', 50 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_gift_cards_used', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_gift_cards_amount', '==', 30 ) );
	}

	/**
	 * While WooCommerce adds the cart up its total is back to 0, and the
	 * session still holds what a gift card paid last time: a fee sees what
	 * the cart comes to before it, not the card's share.
	 *
	 * @return void
	 */
	public function test_the_total_while_the_cart_is_added_up(): void {
		$totals = [];
		$read   = static function ( $cart ) use ( &$totals ): void {
			$totals[] = Reader::cart( $cart )->total;
			$cart->add_fee( 'Handling', 5 );
		};

		add_action( 'woocommerce_cart_calculate_fees', $read );

		WC()->cart->add_to_cart( $this->simple( [ 'regular_price' => '50' ] )->get_id() );

		$totals = [];
		WC()->cart->calculate_totals();

		Answers::$session_cards = [
			[
				'giftcard' => null,
				'amount'   => 30.0,
			],
		];
		WC()->cart->calculate_totals();

		remove_action( 'woocommerce_cart_calculate_fees', $read );

		$this->assertEqualsWithDelta( [ 50.0, 50.0 ], $totals, 0.001 );
	}

	/**
	 * On the classic cart page Gift Cards leaves the total alone and the
	 * share it saved at the checkout where it was. The checkout then reads
	 * that cart before adding it up again: the share was not taken off, so
	 * it is not put back.
	 *
	 * @return void
	 */
	public function test_a_share_not_taken_off_is_not_put_back(): void {
		WC()->cart->add_to_cart( $this->simple( [ 'regular_price' => '50' ] )->get_id() );
		Answers::$session_cards = [
			[
				'giftcard' => null,
				'amount'   => 30.0,
			],
		];
		WC()->cart->calculate_totals();

		$this->assertEqualsWithDelta( 50.0, Reader::cart()->total, 0.001 );

		WC()->cart->set_total( 20 );
		$this->assertEqualsWithDelta( 50.0, Reader::cart()->total, 0.001 );

		// Another plugin's few pence on the total are kept either way.
		WC()->cart->set_total( 50.4 );
		$this->assertEqualsWithDelta( 50.4, Reader::cart()->total, 0.001 );
		WC()->cart->set_total( 20.4 );
		$this->assertEqualsWithDelta( 50.4, Reader::cart()->total, 0.001 );
	}

	/**
	 * Where Gift Cards takes nothing off -- the classic cart page with its
	 * cart features off -- nothing is paid with gift cards, whatever the
	 * session still holds from the checkout.
	 *
	 * @return void
	 */
	public function test_nothing_is_paid_where_gift_cards_take_nothing_off(): void {
		WC()->cart->add_to_cart( $this->simple( [ 'regular_price' => '50' ] )->get_id() );
		WC()->cart->calculate_totals();

		Answers::$gift_card_features = false;
		Answers::$session_cards      = [
			[
				'giftcard' => null,
				'amount'   => 30.0,
			],
		];

		$cart = Reader::cart();

		$this->assertEqualsWithDelta( 50.0, $cart->total, 0.001 );
		$this->assertTrue( $this->judged( $cart, 'wc_gift_cards_used', 'no', null ) );
	}

	/**
	 * An order gift cards paid 30 of keeps 20 as its total; read, it is 50.
	 * One paid all by gift card, total 0, reads as what it cost.
	 *
	 * @return void
	 */
	public function test_an_orders_total_is_before_gift_cards(): void {
		$product = $this->simple( [ 'regular_price' => '50' ] );
		$partly  = $this->paid_by_card( $this->order( [], [ $product ] ), 30.0 );
		$wholly  = $this->paid_by_card( $this->order( [], [ $product ] ), 50.0 );

		$read = Reader::order( $partly );

		$this->assertEqualsWithDelta( 50.0, $read->total, 0.001 );
		$this->assertEqualsWithDelta( 30.0, $read->paid_with_gift_cards(), 0.001 );
		$this->assertTrue( $this->judged( Reader::order( $wholly ), 'wc_cart_total', '==', 50 ) );
		$this->assertTrue( $this->judged( Reader::order( $wholly ), 'wc_gift_cards_amount', '==', 50 ) );
	}

	/**
	 * Gift cards being bought: whether, how many and what they come to --
	 * a variation of a gift card is one too.
	 *
	 * @return void
	 */
	public function test_buying_gift_cards(): void {
		$card = $this->simple( [ 'regular_price' => '25' ] );
		$card->update_meta_data( '_gift_card', 'yes' );
		$card->save();

		WC()->cart->add_to_cart( $card->get_id(), 2 );
		WC()->cart->add_to_cart( $this->simple()->get_id() );
		WC()->cart->calculate_totals();

		$cart = Reader::cart();

		$this->assertTrue( $this->judged( $cart, 'wc_gift_cards_in_cart', 'yes', null ) );
		$this->assertTrue( $this->judged( $cart, 'wc_gift_cards_quantity', '==', 2 ) );
		$this->assertTrue( $this->judged( $cart, 'wc_gift_cards_value', '==', 50 ) );
		$this->assertTrue( $this->judged( Reader::cart( new \WC_Cart() ), 'wc_gift_cards_in_cart', 'no', null ) );
	}

	/**
	 * A card given away: made with its code and full balance, its
	 * currency, an "issued" entry, sent by Gift Cards' own email, and added
	 * to an account when asked.
	 *
	 * @return void
	 */
	public function test_giving_a_gift_card_away(): void {
		$user_id = self::factory()->user->create();
		$sent    = did_action( GiftCards::SEND_ACTION );

		$id = GiftCards::issue(
			[
				'amount'    => 15,
				'recipient' => 'anna@example.test',
				'sender'    => 'The Shop',
				'message'   => 'Thank you',
				'expires'   => 2000000000,
				'account'   => $user_id,
			]
		);

		$this->assertIsInt( $id );
		$this->assertSame( 15.0, (float) Answers::$cards[ $id ]['balance'] );
		$this->assertSame( 15.0, (float) Answers::$cards[ $id ]['remaining'] );
		$this->assertSame( 2000000000, Answers::$cards[ $id ]['expire_date'] );
		$this->assertNotSame( '', Answers::$cards[ $id ]['code'] );
		$this->assertSame( get_woocommerce_currency(), Answers::$card_meta[ $id ]['_currency'] );
		$this->assertSame( 'issued', Answers::$activity[0]['type'] );
		$this->assertSame( $user_id, Answers::$redeemed[ $id ] );
		$this->assertSame( $sent + 1, did_action( GiftCards::SEND_ACTION ) );
		$this->assertSame( 15.0, GiftCards::balance( $id ) );
	}

	/**
	 * A shop that does not let cards be added to an account still gives the
	 * card, by email: it is made by then, and an error would have it made
	 * twice.
	 *
	 * @return void
	 */
	public function test_a_card_no_account_can_take_is_still_given(): void {
		Answers::$redeeming_off = true;
		$sent                   = did_action( GiftCards::SEND_ACTION );

		$id = GiftCards::issue(
			[
				'amount'    => 15,
				'recipient' => 'anna@example.test',
				'account'   => self::factory()->user->create(),
			]
		);

		$this->assertIsInt( $id );
		$this->assertSame( 15.0, GiftCards::balance( $id ) );
		$this->assertSame( $sent + 1, did_action( GiftCards::SEND_ACTION ) );
	}

	/**
	 * A card worth nothing, or for an address that is not one, is not made.
	 *
	 * @return void
	 */
	public function test_a_card_that_cannot_be_made(): void {
		$this->assertInstanceOf( WP_Error::class, GiftCards::issue( [ 'amount' => 0 ] ) );
		$this->assertInstanceOf(
			WP_Error::class,
			GiftCards::issue(
				[
					'amount'    => 10,
					'recipient' => 'not an email',
					'send'      => false,
				]
			)
		);
		$this->assertSame( [], Answers::$cards );
	}

	/**
	 * A card given away is switched off -- unless some of it was spent,
	 * which the shopper keeps.
	 *
	 * @return void
	 */
	public function test_voiding_a_card_keeps_one_partly_spent(): void {
		$unused = GiftCards::issue( [ 'amount' => 10, 'send' => false ] );
		$spent  = GiftCards::issue( [ 'amount' => 10, 'send' => false ] );

		Answers::$cards[ $spent ]['remaining'] = 4.0;

		$this->assertTrue( GiftCards::void( $unused ) );
		$this->assertSame( 'off', Answers::$cards[ $unused ]['is_active'] );
		$this->assertFalse( GiftCards::void( $unused ), 'Already off.' );
		$this->assertFalse( GiftCards::void( $spent ) );
		$this->assertSame( 'on', Answers::$cards[ $spent ]['is_active'] );
		$this->assertNull( GiftCards::balance( 999 ) );
	}

	/**
	 * An order gift cards paid some of, as Gift Cards leaves it: a gift
	 * card item, and the total less what the card paid.
	 *
	 * @param \WC_Order $order The order.
	 * @param float     $paid  What the card paid.
	 *
	 * @return \WC_Order The order, read again.
	 */
	private function paid_by_card( \WC_Order $order, float $paid ): \WC_Order {
		$item = new WC_GC_Order_Item_Gift_Card();
		$item->set_amount( $paid );
		$order->add_item( $item );
		$order->set_total( max( 0, (float) $order->get_total() - $paid ) );
		$order->save();

		return wc_get_order( $order->get_id() );
	}
}
