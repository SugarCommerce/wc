<?php
/**
 * Stand-ins for the WooCommerce extensions the library reads, which the
 * test site does not have: each copies the part of the extension's API
 * the library calls, as the extension's own source has it, with answers a
 * test sets through Stubs\Answers.
 *
 * - WooCommerce Subscriptions: WC_Subscriptions_Product reads the same
 *   product meta; a product counts as a subscription by its period, where
 *   the real one checks the product type, which only it registers.
 *   wcs_get_users_subscriptions() reads the signed-in user for 0, as the
 *   real one does.
 * - EU VAT Number, Product Add-Ons: their classes, which mark them active.
 * - Points and Rewards: the manager's balance.
 * - Product Vendors: its taxonomy, registered on init at 9 as it is.
 * - Memberships: an account's memberships (every status, one read), the
 *   statuses that give access, and the plans.
 * - Product Bundles and Composite Products: their product types, what a
 *   bundle or composite holds by default, and the store of what they work
 *   out for a cart line's product (a packed product's weight).
 * - Gift Cards: its gift card setting, the cards paying for the cart in
 *   the session, its card and activity objects (kept in Answers), its
 *   order item type, and its cart-features switch.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

use SugarCommerce\WC\Tests\Stubs\Answers;

// phpcs:disable Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO

/**
 * WooCommerce Subscriptions' product helper.
 */
class WC_Subscriptions_Product {

	/**
	 * Whether a product is a subscription.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return bool
	 */
	public static function is_subscription( $product ): bool {
		return '' !== self::get_period( $product );
	}

	/**
	 * Its billing period.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return string
	 */
	public static function get_period( $product ): string {
		return (string) $product->get_meta( '_subscription_period' );
	}

	/**
	 * Its trial's length.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return int
	 */
	public static function get_trial_length( $product ): int {
		return (int) $product->get_meta( '_subscription_trial_length' );
	}

	/**
	 * Its sign-up fee.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return float
	 */
	public static function get_sign_up_fee( $product ): float {
		return (float) $product->get_meta( '_subscription_sign_up_fee' );
	}
}

/**
 * A subscription: an order of its own kind, with its own statuses.
 */
class WC_Subscription extends WC_Order {

	/**
	 * Its statuses, as Subscriptions lists them.
	 *
	 * @return string[]
	 */
	public function get_valid_statuses() {
		return [ 'wc-pending', 'wc-active', 'wc-on-hold', 'wc-cancelled', 'wc-switched', 'wc-expired', 'wc-pending-cancel' ];
	}
}

/**
 * An account's subscriptions.
 *
 * @param int $user_id The account; 0 for the signed-in user.
 *
 * @return array
 */
function wcs_get_users_subscriptions( $user_id = 0 ) {
	if ( 0 === $user_id ) {
		$user_id = get_current_user_id();
	}

	return Answers::$subscriptions[ $user_id ] ?? [];
}

/**
 * Whether an order is one of these kinds of subscription order.
 *
 * @param WC_Order        $order      The order.
 * @param string|string[] $order_type The kinds.
 *
 * @return bool
 */
function wcs_order_contains_subscription( $order, $order_type = [ 'parent', 'resubscribe', 'switch' ] ) {
	return [] !== array_intersect( (array) $order_type, Answers::$order_kinds[ $order->get_id() ] ?? [] );
}

/**
 * Whether something is a subscription.
 *
 * @param mixed $subscription The thing.
 *
 * @return bool
 */
function wcs_is_subscription( $subscription ) {
	return $subscription instanceof WC_Subscription;
}

/**
 * WooCommerce EU VAT Number.
 */
class WC_EU_VAT_Number {}

/**
 * WooCommerce Product Add-Ons.
 */
class WC_Product_Addons {}

/**
 * WooCommerce Points and Rewards' manager.
 */
class WC_Points_Rewards_Manager {

	/**
	 * An account's points.
	 *
	 * @param int $user_id The account.
	 *
	 * @return int
	 */
	public static function get_users_points( $user_id ) {
		return Answers::$points[ $user_id ] ?? 0;
	}
}

add_action(
	'init',
	static function (): void {
		register_taxonomy( 'wcpv_product_vendors', [ 'product' ], [ 'public' => false ] );
	},
	9
);

/**
 * WooCommerce Memberships: one account's membership of one plan.
 */
class WC_Memberships_User_Membership {

	/**
	 * A membership.
	 *
	 * @param int    $plan_id Its plan.
	 * @param string $status  Its status, without Memberships' `wcm-` prefix.
	 * @param int    $start   When it started, a Unix time (Memberships keeps UTC).
	 */
	public function __construct( private int $plan_id, private string $status, private int $start ) {}

	/**
	 * Its plan.
	 *
	 * @return int
	 */
	public function get_plan_id() {
		return $this->plan_id;
	}

	/**
	 * Whether it is in one of these statuses.
	 *
	 * @param string|string[] $status The statuses.
	 *
	 * @return bool
	 */
	public function has_status( $status ) {
		return in_array( $this->status, (array) $status, true );
	}

	/**
	 * When it started, as Memberships formats it.
	 *
	 * @param string $format `timestamp` or `mysql`.
	 *
	 * @return int|string|null
	 */
	public function get_start_date( $format = 'mysql' ) {
		return 'timestamp' === $format ? $this->start : gmdate( 'Y-m-d H:i:s', $this->start );
	}
}

/**
 * WooCommerce Memberships: a plan.
 */
class WC_Memberships_Membership_Plan {

	/**
	 * A plan.
	 *
	 * @param int    $id   Its id.
	 * @param string $name Its name.
	 */
	public function __construct( private int $id, private string $name ) {}

	/**
	 * Its id.
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Its name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->name;
	}
}

/**
 * WooCommerce Memberships' main instance: only its user memberships
 * handler's list of the statuses that give access, as Memberships has it.
 *
 * @return object
 */
function wc_memberships() {
	return new class() {

		/**
		 * The user memberships handler.
		 *
		 * @return object
		 */
		public function get_user_memberships_instance() {
			return new class() {

				/**
				 * The statuses that give access to a plan.
				 *
				 * @return string[]
				 */
				public function get_active_access_membership_statuses() {
					return [ 'active', 'complimentary', 'free_trial', 'pending' ];
				}
			};
		}
	};
}

/**
 * An account's memberships, every status; any falsy id reads the
 * signed-in user, as Memberships does.
 *
 * @param int|null $user_id The account.
 * @param array    $args    Unused here.
 *
 * @return WC_Memberships_User_Membership[]
 */
function wc_memberships_get_user_memberships( $user_id = null, $args = [] ) {
	unset( $args );

	if ( ! $user_id ) {
		$user_id = get_current_user_id();
	}

	++Answers::$membership_reads;

	return Answers::$memberships[ $user_id ] ?? [];
}

/**
 * The shop's published plans, by id.
 *
 * @param array $args Unused here.
 *
 * @return WC_Memberships_Membership_Plan[]
 */
function wc_memberships_get_membership_plans( array $args = [] ) {
	unset( $args );

	$plans = [];

	foreach ( Answers::$plans as $id => $name ) {
		$plans[ $id ] = new WC_Memberships_Membership_Plan( $id, $name );
	}

	return $plans;
}

/**
 * Product Bundles' and Composite Products' store of what they work out
 * for a cart line's product, such as the weight of one packed inside.
 */
class WC_PB_Product_Data {

	/**
	 * What is kept, by product.
	 *
	 * @var WeakMap<WC_Product, array<string, mixed>>
	 */
	private WeakMap $kept;

	/**
	 * An empty store.
	 */
	public function __construct() {
		$this->kept = new WeakMap();
	}

	/**
	 * Keep something for a product.
	 *
	 * @param WC_Product $product The product.
	 * @param string     $key     What it is.
	 * @param mixed      $value   Its value.
	 *
	 * @return void
	 */
	public function set( $product, $key, $value ) {
		$this->kept[ $product ] = array_merge( $this->kept[ $product ] ?? [], [ $key => $value ] );
	}

	/**
	 * Something kept for a product.
	 *
	 * @param WC_Product $product The product.
	 * @param string     $key     What it is.
	 * @param mixed      $fallback What to give when nothing is kept.
	 *
	 * @return mixed
	 */
	public function get( $product, $key, $fallback = null ) {
		return $this->kept[ $product ][ $key ] ?? $fallback;
	}
}

/**
 * Product Bundles' main instance: only its product data store.
 *
 * @return object
 */
function WC_PB() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	static $instance = null;

	$instance ??= (object) [ 'product_data' => new WC_PB_Product_Data() ];

	return $instance;
}

/**
 * Composite Products' main instance: only its product data store.
 *
 * @return object
 */
function WC_CP() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	static $instance = null;

	$instance ??= (object) [ 'product_data' => new WC_PB_Product_Data() ];

	return $instance;
}

/**
 * A product bundle: its products are what a test set in Answers.
 */
class WC_Product_Bundle extends WC_Product_Simple {

	/**
	 * Its type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'bundle';
	}

	/**
	 * Its bundled items.
	 *
	 * @return WC_Bundled_Item[]
	 */
	public function get_bundled_items() {
		return Answers::$bundled[ $this->get_id() ] ?? [];
	}
}

/**
 * One product in a bundle, with the settings the library reads.
 */
class WC_Bundled_Item {

	/**
	 * A bundled item.
	 *
	 * @param WC_Product $product    The product.
	 * @param int        $quantity   How many in one bundle.
	 * @param bool       $priced     Whether it is priced individually.
	 * @param bool       $shipped    Whether it is shipped individually.
	 * @param bool       $aggregated Whether its weight is added to the bundle's.
	 * @param bool       $optional   Whether it is optional (and not ticked by default).
	 * @param float      $discount   Its discount, a percentage.
	 */
	public function __construct( private WC_Product $product, private int $quantity = 1, private bool $priced = false, private bool $shipped = false, private bool $aggregated = true, private bool $optional = false, private float $discount = 0.0 ) {}

	/**
	 * The product.
	 *
	 * @return WC_Product
	 */
	public function get_product() {
		return $this->product;
	}

	/**
	 * How many in one bundle.
	 *
	 * @param string $type `min`, `max` or `default`.
	 *
	 * @return int
	 */
	public function get_quantity( $type = 'min' ) {
		unset( $type );

		return $this->quantity;
	}

	/**
	 * Whether it is optional.
	 *
	 * @return bool
	 */
	public function is_optional() {
		return $this->optional;
	}

	/**
	 * Whether an optional item is ticked by default.
	 *
	 * @return bool
	 */
	public function is_optional_checked() {
		return false;
	}

	/**
	 * Whether it is priced individually.
	 *
	 * @return bool
	 */
	public function is_priced_individually() {
		return $this->priced;
	}

	/**
	 * Whether it is shipped individually.
	 *
	 * @return bool
	 */
	public function is_shipped_individually() {
		return $this->shipped;
	}

	/**
	 * Whether its weight is added to the bundle's.
	 *
	 * @param WC_Product|false $product The product.
	 *
	 * @return bool
	 */
	public function is_weight_aggregated( $product = false ) {
		unset( $product );

		return $this->aggregated;
	}

	/**
	 * Its price in the bundle, the discount taken off.
	 *
	 * @param WC_Product|false $product The product.
	 * @param string           $context Where.
	 *
	 * @return float
	 */
	public function get_raw_price( $product = false, $context = '' ) {
		unset( $context );

		return (float) ( $product ?: $this->product )->get_price( 'edit' ) * ( 1 - $this->discount / 100 );
	}
}

/**
 * A composite product: its components are what a test set in Answers.
 */
class WC_Product_Composite extends WC_Product_Simple {

	/**
	 * Its type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'composite';
	}

	/**
	 * Its components.
	 *
	 * @return WC_CP_Component[]
	 */
	public function get_components() {
		return Answers::$components[ $this->get_id() ] ?? [];
	}
}

/**
 * One component of a composite, its default choice given.
 */
class WC_CP_Component {

	/**
	 * A component.
	 *
	 * @param WC_Product $choice   Its default choice.
	 * @param int        $quantity Its least quantity.
	 * @param bool       $priced   Whether it is priced individually.
	 * @param bool       $shipped  Whether it is shipped individually.
	 * @param bool       $optional Whether it is optional.
	 */
	public function __construct( private WC_Product $choice, private int $quantity = 1, private bool $priced = false, private bool $shipped = false, private bool $optional = false ) {}

	/**
	 * Its least or most quantity.
	 *
	 * @param string $min_or_max `min` or `max`.
	 *
	 * @return int
	 */
	public function get_quantity( $min_or_max ) {
		unset( $min_or_max );

		return $this->quantity;
	}

	/**
	 * Whether it is optional.
	 *
	 * @return bool
	 */
	public function is_optional() {
		return $this->optional;
	}

	/**
	 * Its default choice's id.
	 *
	 * @param bool $check_posted Unused here.
	 *
	 * @return int
	 */
	public function get_default_option( $check_posted = false ) {
		unset( $check_posted );

		return $this->choice->get_id();
	}

	/**
	 * A choice wrapped.
	 *
	 * @param int $product_id The choice.
	 *
	 * @return WC_CP_Product|false
	 */
	public function get_option( $product_id ) {
		return (int) $product_id === $this->choice->get_id() ? new WC_CP_Product( $this->choice, $this->priced, $this->shipped ) : false;
	}
}

/**
 * A component's choice.
 */
class WC_CP_Product {

	/**
	 * A choice.
	 *
	 * @param WC_Product $product The product.
	 * @param bool       $priced  Whether it is priced individually.
	 * @param bool       $shipped Whether it is shipped individually.
	 */
	public function __construct( private WC_Product $product, private bool $priced, private bool $shipped ) {}

	/**
	 * The product.
	 *
	 * @return WC_Product
	 */
	public function get_product() {
		return $this->product;
	}

	/**
	 * Whether it is priced individually.
	 *
	 * @return bool
	 */
	public function is_priced_individually() {
		return $this->priced;
	}

	/**
	 * Whether it is shipped individually.
	 *
	 * @return bool
	 */
	public function is_shipped_individually() {
		return $this->shipped;
	}

	/**
	 * Whether its weight is added to the composite's: when packed.
	 *
	 * @param WC_Product|false $product The product.
	 *
	 * @return bool
	 */
	public function is_weight_aggregated( $product = false ) {
		unset( $product );

		return ! $this->shipped;
	}

	/**
	 * Its price.
	 *
	 * @param WC_Product|false $product The product.
	 * @param string           $context Where.
	 *
	 * @return float
	 */
	public function get_raw_price( $product = false, $context = '' ) {
		unset( $context );

		return (float) ( $product ?: $this->product )->get_price( 'edit' );
	}
}

/**
 * WooCommerce Gift Cards: whether a product is a gift card, as the
 * extension reads its setting (a variation's on its product).
 */
class WC_GC_Gift_Card_Product {

	/**
	 * Whether a product is a gift card.
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return bool
	 */
	public static function is_gift_card( $product ) {
		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
		}

		return $product instanceof WC_Product && 'yes' === $product->get_meta( '_gift_card', true );
	}
}

/**
 * A gift card's data, kept in Answers::$cards.
 */
class WC_GC_Gift_Card_Data {

	/**
	 * Its fields.
	 *
	 * @var array<string, mixed>
	 */
	private array $data = [
		'id'          => 0,
		'is_active'   => 'on',
		'code'        => '',
		'recipient'   => '',
		'sender'      => '',
		'sender_email' => '',
		'message'     => '',
		'balance'     => 0,
		'remaining'   => 0,
		'expire_date' => 0,
		'create_date' => 0,
	];

	/**
	 * Its meta.
	 *
	 * @var array<string, mixed>
	 */
	public array $meta = [];

	/**
	 * A card: a saved one by id, or a new one from its fields.
	 *
	 * @param int|array $card The id or the fields.
	 */
	public function __construct( $card = 0 ) {
		if ( is_array( $card ) ) {
			$this->data = array_merge( $this->data, array_intersect_key( $card, $this->data ) );
		} elseif ( isset( Answers::$cards[ (int) $card ] ) ) {
			$this->data = Answers::$cards[ (int) $card ];
		}
	}

	/**
	 * Its id.
	 *
	 * @return int
	 */
	public function get_id() {
		return (int) $this->data['id'];
	}

	/**
	 * Its code.
	 *
	 * @return string
	 */
	public function get_code() {
		return (string) $this->data['code'];
	}

	/**
	 * What is left on it.
	 *
	 * @return float
	 */
	public function get_balance() {
		return (float) $this->data['remaining'];
	}

	/**
	 * What it was worth.
	 *
	 * @return float
	 */
	public function get_initial_balance() {
		return (float) $this->data['balance'];
	}

	/**
	 * The sender's email.
	 *
	 * @return string
	 */
	public function get_sender_email() {
		return (string) $this->data['sender_email'];
	}

	/**
	 * When it was made.
	 *
	 * @return int
	 */
	public function get_date_created() {
		return (int) $this->data['create_date'];
	}

	/**
	 * Whether it is on.
	 *
	 * @return bool
	 */
	public function is_active() {
		return 'on' === $this->data['is_active'];
	}

	/**
	 * Switch it on or off.
	 *
	 * @param string $value `on` or `off`.
	 *
	 * @return void
	 */
	public function set_active( $value ) {
		$this->data['is_active'] = 'on' === $value ? 'on' : 'off';
	}

	/**
	 * Add meta.
	 *
	 * @param string $key   The key.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 */
	public function add_meta( $key, $value ) {
		$this->meta[ $key ] = $value;
	}

	/**
	 * Save it, a new one under the next id.
	 *
	 * @return int
	 */
	public function save() {
		if ( 0 === $this->get_id() ) {
			$this->data['id'] = count( Answers::$cards ) + 1;
		}

		Answers::$cards[ $this->get_id() ]      = $this->data;
		Answers::$card_meta[ $this->get_id() ] = $this->meta;

		return $this->get_id();
	}

	/**
	 * Its fields, for a test to read.
	 *
	 * @return array<string, mixed>
	 */
	public function get_data() {
		return $this->data;
	}
}

/**
 * A gift card's activity entry, kept in Answers::$activity.
 */
class WC_GC_Activity_Data {

	/**
	 * Its fields.
	 *
	 * @var array<string, mixed>
	 */
	private array $data = [];

	/**
	 * Set every field.
	 *
	 * @param array $data The fields.
	 *
	 * @return void
	 */
	public function set_all( $data ) {
		$this->data = $data;
	}

	/**
	 * Save it.
	 *
	 * @return void
	 */
	public function save() {
		Answers::$activity[] = $this->data;
	}
}

/**
 * A gift card, as Gift Cards acts on it.
 */
class WC_GC_Gift_Card {

	/**
	 * A card.
	 *
	 * @param WC_GC_Gift_Card_Data $data Its data.
	 */
	public function __construct( private $data ) {}

	/**
	 * Add it to an account.
	 *
	 * @param int $user_id The account.
	 *
	 * @return bool
	 */
	public function redeem( $user_id ) {
		if ( Answers::$redeeming_off ) {
			throw new Exception( 'Redeeming is disabled.' );
		}

		Answers::$redeemed[ $this->data->get_id() ] = (int) $user_id;

		return true;
	}
}

/**
 * A gift card used on an order: an order item of its own type, what it
 * paid a prop kept as meta, as Gift Cards keeps it.
 */
class WC_GC_Order_Item_Gift_Card extends WC_Order_Item {

	/**
	 * Its own data.
	 *
	 * @var array
	 */
	protected $extra_data = [ 'amount' => 0 ];

	/**
	 * Its type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'gift_card';
	}

	/**
	 * What it paid.
	 *
	 * @param string $context What the value is for.
	 *
	 * @return float
	 */
	public function get_amount( $context = 'view' ) {
		return (float) $this->get_prop( 'amount', $context );
	}

	/**
	 * Set what it paid.
	 *
	 * @param float $value The amount.
	 *
	 * @return void
	 */
	public function set_amount( $value ) {
		$this->set_prop( 'amount', (float) $value );
	}
}

/**
 * Gift Cards' order item data store: what a card paid, in item meta.
 */
class WC_Order_Item_Gift_Card_Data_Store extends Abstract_WC_Order_Item_Type_Data_Store implements WC_Object_Data_Store_Interface, WC_Order_Item_Type_Data_Store_Interface {

	/**
	 * Data stored in meta keys.
	 *
	 * @var string[]
	 */
	protected $internal_meta_keys = [ 'amount' ];

	/**
	 * Read an item.
	 *
	 * @param WC_GC_Order_Item_Gift_Card $item The item.
	 *
	 * @return void
	 */
	public function read( &$item ) {
		parent::read( $item );
		$item->set_props( [ 'amount' => get_metadata( 'order_item', $item->get_id(), 'amount', true ) ] );
		$item->set_object_read( true );
	}

	/**
	 * Save an item's own data.
	 *
	 * @param WC_GC_Order_Item_Gift_Card $item The item.
	 *
	 * @return void
	 */
	public function save_item_data( &$item ) {
		update_metadata( 'order_item', $item->get_id(), 'amount', $item->get_amount( 'edit' ) );
	}
}

/**
 * Gift Cards' main instance: the session's cards and the card validator.
 *
 * @return object
 */
function WC_GC() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	return (object) [
		'giftcards' => new class() {

			/**
			 * The cards paying for the cart, as Gift Cards keeps them in the session.
			 *
			 * @return array
			 */
			public function get() {
				return Answers::$session_cards;
			}
		},
		'db'        => (object) [
			'giftcards' => new class() {

				/**
				 * Fill a new card in, as Gift Cards does: its code, full balance and date.
				 *
				 * @param array $args The card.
				 *
				 * @return void
				 */
				public function validate( &$args ) {
					if ( ! empty( $args['recipient'] ) && ! is_email( $args['recipient'] ) ) {
						throw new Exception( 'Recipient is an invalid email.' );
					}

					$args['code']      = 'TEST-CODE-' . str_pad( (string) ( count( Answers::$cards ) + 1 ), 4, '0', STR_PAD_LEFT );
					$args['remaining'] = $args['balance'];
					$args['create_date'] = time();
				}
			},
		],
	];
}

/**
 * Whether Gift Cards' cart features are on here: true when they are, as
 * its function reads (its name reads the other way).
 *
 * @return bool
 */
function wc_gc_is_ui_disabled() {
	return Answers::$gift_card_features;
}

add_filter(
	'woocommerce_order_type_to_group',
	static fn( array $groups ): array => $groups + [ 'gift_card' => 'gift_cards' ]
);

add_filter(
	'woocommerce_get_order_item_classname',
	static fn( $classname, $type ) => 'gift_card' === $type ? WC_GC_Order_Item_Gift_Card::class : $classname,
	10,
	2
);

add_filter(
	'woocommerce_data_stores',
	static fn( array $stores ): array => $stores + [ 'order-item-gift_card' => WC_Order_Item_Gift_Card_Data_Store::class ]
);

add_filter(
	'woocommerce_get_items_key',
	static fn( $key, $item ) => $item instanceof WC_GC_Order_Item_Gift_Card ? 'gift_cards' : $key,
	10,
	2
);
