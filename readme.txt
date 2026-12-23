=== Gift Cards, Gift Certificates & Store Credit for WooCommerce – BrainlessITC ===
Contributors: brainlessitc
Tags: gift card, gift cards, gift certificates, gift voucher, store credit
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell gift cards, gift certificates and vouchers in WooCommerce. Recipients get the code by email and redeem the balance at checkout. Blocks ready.

== Description ==

**BrainlessITC Gift Cards for WooCommerce** lets you sell digital gift cards, gift certificates and gift vouchers in minutes, for birthdays, holidays or as store credit. Customers choose an amount, write a personal message and the recipient receives a beautiful email with a unique code. The code is redeemed on the cart or checkout page, any remaining balance stays on the card for the next order.

Gift cards work like a payment, not like a coupon: they are applied after taxes and shipping, so your tax reports stay correct.

= Free features =

* **Gift card product type** with as many preset amounts as you like ($25, $50, $100 …)
* Recipient name and email, sender name and personal message — or "This gift card is for me"
* **Live preview** of the gift card on the product page
* **Secure, unique codes** (80-bit random, optional prefix such as GIFT-XXXX-XXXX-XXXX-XXXX)
* Gift card **email to the recipient** when the order is paid — customizable in WooCommerce > Settings > Emails, with live preview and an optional blind copy to the buyer
* **Redeem link**: the "Shop now" button in the email remembers the code and fills it in on the cart and checkout
* Redeem on the **classic cart and checkout and on the Cart and Checkout blocks**
* **Partial use** — the remaining balance stays on the card; combine several gift cards in one order
* Pay the whole order with gift cards (no payment method needed when the total is zero)
* Optionally prevent paying for gift cards with gift cards
* **Gift Card Balance block** and `[bitcgc_balance]` shortcode
* **Gift card manager**: list with search and status filters (active, fully redeemed, disabled), bulk enable/disable/delete
* Gift card screen with the full **usage history**, balance adjustment with a note, enable/disable, edit recipient and message, resend email
* **Create gift cards manually** (giveaways, store credit, replacements) with a generated or custom code
* Cancelled or refunded orders automatically **return the used balance** to the card, and disable gift cards bought with that order
* Balances are updated atomically, so a gift card can never be spent twice at the same time
* Brute force protection for code lookups
* Compatible with **High-Performance Order Storage (HPOS)**, Cart & Checkout blocks and block themes
* GDPR: personal data **export and erasure** through the WordPress privacy tools
* Translation ready, template overrides from your theme, developer friendly hooks
* Your data stays yours: gift cards and settings are never removed unless you choose so

= BrainlessITC Gift Cards Pro =

BrainlessITC Gift Cards Pro is a separate, premium plugin. It is not included in this plugin; it replaces it and keeps all your gift cards and settings. It adds:

* **Custom amounts** chosen by the customer (with minimum and maximum)
* **Scheduled delivery**: the customer picks the date the gift card is sent
* **Gift card designs**: a gallery of card images customers choose from (birthday, thank you, holidays …)
* **PDF gift cards** with **QR code**, attached to the email and downloadable
* **Expiry dates** (per store or per product) with automatic **expiry reminder emails**
* **My Account > Gift Cards**: customers see their gift cards and balances and add cards to their account
* **Multiple recipients** in one purchase
* **Physical gift cards** that are shipped instead of emailed
* **Redemption rules**: minimum order amount, excluded categories, use for shipping or not
* **Bulk generation**, **CSV export and import** of gift cards
* **Refund to a gift card** (store credit) from the order screen
* **Reports**: sold, redeemed, outstanding balance and expired value
* Email notification to the buyer when the gift card was delivered

= How it works =

1. Create a product and choose the product type **Gift card**. Enter the amounts, for example `25, 50, 100`.
2. Customers buy the gift card and enter the recipient's email and a message.
3. When the order is paid, a unique code is created and emailed to the recipient.
4. The recipient enters the code on the cart or checkout page. The balance is used for the order; whatever is left stays on the card.

= Shortcode =

* `[bitcgc_balance title="Check your gift card balance"]` — gift card balance checker (the "Gift Card Balance" block does the same)

= For developers =

Templates can be copied to `yourtheme/brainlessitc-gift-cards-for-woocommerce/`. Actions and filters include `bitcgc_card_issued`, `bitcgc_card_created`, `bitcgc_issue_card_args`, `bitcgc_validate_card_for_cart`, `bitcgc_cart_eligible_total`, `bitcgc_max_cards_per_order`, `bitcgc_generated_code` and `bitcgc_code_groups`.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin through **Plugins > Add New > Upload Plugin**, or install it from the plugin directory, and activate it.
3. Click **Create a gift card product** in the notice (or create a product and choose the type **Gift card**).
4. Review the options in **WooCommerce > Settings > Gift Cards** and the email in **WooCommerce > Settings > Emails > Gift card**.

== Frequently Asked Questions ==

= When is the gift card created and emailed? =

When the order reaches the status set in **WooCommerce > Settings > Gift Cards** ("Processing" by default, i.e. as soon as it is paid). Orders paid offline (bank transfer, cheque) are issued once you mark them as Processing or Completed.

= Are taxes charged on gift cards? =

New gift card products are set to "Tax status: None", because in most countries taxes are due when the gift card is spent, not when it is sold. You can change the tax status of the product if your country requires it. When a gift card is redeemed it is applied after taxes, like a payment, so the taxes of the order are not reduced.

= Can a gift card be used more than once? =

Yes. Only the amount needed for the order is taken; the rest stays on the card until it is used up.

= Can customers use several gift cards in one order? =

Yes, up to 5 by default (filter `bitcgc_max_cards_per_order`).

= What happens when an order paid with a gift card is cancelled or refunded? =

The amount taken from the gift card is returned to it automatically. If the order is restored, the amount is taken again.

= Does it work with the Cart and Checkout blocks? =

Yes. An "Add a gift card" field is added to the totals of the Cart and Checkout blocks, and to the classic cart and checkout pages.

= Can I create a gift card without an order? =

Yes, in **Gift Cards > Add Gift Card**. You can enter your own code or let the plugin generate one, and email it right away.

= What happens to my gift cards if I switch to the Pro plugin or back? =

Nothing. Both plugins use the same data, so every gift card, balance, history entry and setting is kept.

= Does the plugin send data to external servers? =

Not by default. See "External services" below: data is only shared with Freemius if you opt in.

== Screenshots ==

1. Gift card product page with amount choice, personal message and live preview.
2. The gift card email received by the recipient.
3. Redeeming a gift card in the Checkout block — partial balance, several cards per order.
4. Gift card manager with status filters and search.
5. Gift card screen with balance adjustment and usage history.
6. Settings in WooCommerce > Settings > Gift Cards.

== External services ==

This plugin integrates the Freemius SDK (https://freemius.com) for optional usage insights and the upgrade page of the separate Pro plugin.

* **Opt-in usage data:** after activation you can choose to share basic, non-sensitive data (site URL, WordPress / PHP / plugin versions, admin name and email, plugin events such as activation and deactivation). Nothing is sent unless you opt in, and you can opt out at any time. This helps us improve compatibility and send important security notices.
* **Upgrade / checkout:** when you open the upgrade page, pricing of the Pro plugin is loaded from Freemius, and purchases are processed by Freemius.

Freemius Terms of Service: https://freemius.com/terms/
Freemius Privacy Policy: https://freemius.com/privacy/

The plugin does not use any other external service.

== Changelog ==

= 1.0.2 =
* Fixed: the General tab (with the price fields) was hidden in the product editor for simple, variable and external products while the plugin was active.

= 1.0.1 =
* Changed: the free trial of the Pro version is now 7 days (refund policy unchanged: 14 days).

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.2 =
Fixes missing price fields when editing simple, variable and external products. Update recommended.

= 1.0.1 =
Pro trial is now 7 days. No functional changes.

= 1.0.0 =
Initial release.
