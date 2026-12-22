# WooCommerce Conditions

WooCommerce conditions on a cart snapshot, for rule-building plugins: what
is in the cart, where it is going, who is buying and what they bought
before, for sugarcommerce/conditions.

## What it does

A WooCommerce plugin whose shop owner builds rules -- hide a shipping
method, add a fee, block a checkout, show a badge -- needs the same
questions each time: the cart's weight and size, the shipping address and
zone, the payment chosen, the shopper's past orders, the product being
shown. This is that catalogue, ready to register with
sugarcommerce/conditions, and the readers that give it something to read.

A rule never reads WooCommerce's session. The plugin reads the cart once
into a snapshot and hands it in, so the same rule judges the shopper's
cart, one shipping package of it, a cart made up to test the rules, or an
order already placed, and gives the same answer for the same cart. What
the shopper has not told the shop yet -- a guest's email, a payment method
not chosen -- has no value, so a rule asking about it waits instead of
reading a blank.

Amounts are read as the shop's cart shows them, with tax or without.
Postcodes are matched as WooCommerce's shipping zones match them, and the
zone is the one WooCommerce picks. Weights and sizes are converted with
WooCommerce's own units. Orders are read from WooCommerce's order tables or
from posts, whichever the shop uses.

## Features

* Ask about the cart's money: subtotal, after coupons, total, discount, shipping, fees, tax and the dearest item
* Ask about coupons by name or as written ("starts with STAFF"); points redeemed with Points and Rewards are not a coupon
* Ask about its items: quantities and the most of one item, products, categories (a sub-category counts for its parent), tags, brands, attribute values, shipping classes, types, sale and backorder items, virtual items and downloads
* Measure part of the cart: the quantity, spend, weight, share and different products of the items picked by category, tag, brand, attribute value, shipping class, seller, product, type or status -- "weight of the items in Bulky", "every item is a download"
* Ask about sizes as carriers measure them: total and heaviest weight, chargeable weight with the courier's divisor, volume, each side of the biggest item (so "fits in a box" is three rules), and length plus girth
* Spot products with no weight or size entered
* Ask about the shipping and billing addresses: country, continent, state, postcode with wildcards and ranges, city, shipping zone, PO box, a different shipping address, a company, a house number, and whether it is in the shop's own country or state, the EU or the EU VAT area
* Ask about the checkout: the payment and shipping methods chosen, tax exemption, the currency, and how long since the first item went in
* Ask about the shopper's email as typed, or the signed-in account's, which typing cannot change
* Ask about the shopper's history: orders, paid orders, spend, average order, time since the last order, recent orders and spend, products and categories bought, refunds and failed payments
* Ask about a placed order (status, paid, where it was placed, currency, note, refunds, age) and judge every cart condition against it
* Ask about one product: price, stock, sale, weight, featured, sales, rating, reviews, age and its terms
* With WooCommerce Subscriptions: subscriptions in the cart, their billing period, trial and sign-up fee, what paying for them is (new, renewal, resubscribe, switch), a cart working out a future payment, the shopper's active subscriptions, and what an order is to its subscription
* With EU VAT Number, Points and Rewards, Product Add-Ons and Product Vendors: a VAT number given, the points balance and what points paid, the add-ons chosen, and the sellers in the cart -- each only while its extension is active
* With Product Bundles and Composite Products: a bundle counts as one item, the products inside it are found, and what is packed inside weighs with it -- in the cart, on the order and in a cart made up to test rules
* With Gift Cards: paying with gift cards (a payment, so the order total stays the one before them) and buying them; give a gift card away and switch it off again
* With Memberships: the shopper's active plans and how long they have been a member
* Answer sugarcommerce/conditions' velocity conditions from WooCommerce's orders, and give its email, IP and country conditions their arguments
* Read every product's terms in one query, and the shopper's history in one more

## Installation

```bash
composer require sugarcommerce/wc
```

## Quick start

Register the conditions a plugin's rules can use, in a set that fails a
rule it cannot read:

```php
use SugarCommerce\Conditions\Conditions;
use SugarCommerce\WC\Conditions\Conditions as WooCommerce;

Conditions::register(
	'myplugin_shipping',
	[
		'post_type'     => false,
		'unknown_fails' => true,
		'conditions'    => array_merge(
			WooCommerce::get_by_category( 'cart' ),
			WooCommerce::get_by_category( 'shipping' ),
			WooCommerce::get_by_category( 'customer' )
		),
	]
);
```

Judge a rule against each shipping package, with that package's own items
and address:

```php
use SugarCommerce\WC\Cart\Reader;

add_filter(
	'woocommerce_package_rates',
	function ( array $rates, array $package ): array {
		$args = Reader::package( $package, Reader::cart() )->args();

		if ( Conditions::matches( 'myplugin_shipping', $rule_conditions, $args ) ) {
			unset( $rates['flat_rate:3'] );
		}

		return $rates;
	},
	10,
	2
);
```

Judge the same rule against a placed order, or a product:

```php
Conditions::matches( 'myplugin_shipping', $rule_conditions, Reader::order_args( $order ) );
Conditions::matches( 'myplugin_badges', $rule_conditions, [ 'product' => $product ] );
```

Three things a plugin switches on once, if its rules use them: keeping
the email, names, company, phone and VAT number typed in the classic
checkout (whose refresh saves only the address), the cart's clock, for "time since the
first item went in", and the answers to the velocity conditions:

```php
SugarCommerce\WC\Cart\Form::hooks();
SugarCommerce\WC\Cart\Clock::hooks();
SugarCommerce\WC\Orders\Velocity::register();
```

## Documentation

* `Conditions\Conditions::get_all()` and `get_by_category()`: `cart`, `items`, `shipping`, `billing`, `checkout`, `customer`, `order` and `product`; while their extension is active, `subscriptions`, `eu_vat`, `points`, `addons`, `vendors`, `bundles`, `gift_cards` and `memberships`
* `Extensions\*`: how each extension keeps its data, read through its own functions where it has them
* `Cart\Scope`: which items an `items` rule picked; picks of one kind are alternatives, different kinds narrow it. `Snapshot::within()` keeps only those items
* `Cart\Reader`: `cart()`, `package()`, `order()` and `order_args()` make a `Cart\Snapshot`; its `args()` are what the conditions read
* `Cart\Lines::made_up()`: the lines of a cart made up to test rules, a bundle or composite with what it holds by default; `Cart\Parts` links a bundle's lines
* `Extensions\GiftCards::issue()`, `void()` and `balance()`: give a gift card away with Gift Cards' own email, switch it off unless partly spent, and read what is left
* `Cart\Form`: keeps what the shopper typed in the classic checkout on each refresh
* `Orders\History`: a shopper's orders, counted and added up; `forget()` after placing one
* `Conditions\Data\Options`: the lists a rule's value is picked from; `Conditions\Data\ItemPicks` the picks of an `items` rule

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later
* WooCommerce, with sugarcommerce/conditions

## License

GPL-2.0-or-later
