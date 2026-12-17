=== Rede Itaú Checkout for WooCommerce — Payment PIX, Credit Card and Debit ===

Contributors: linknacional  
Donate link: https://www.linknacional.com/wordpress/plugins/  
Tags: rede, pix, cartao credito, itau, pagamento  
Requires at least: 6.0
Tested up to: 7.1  
Stable tag: 5.6.11
Requires PHP: 8.2
License: GPL-3.0+  
License URI: http://www.gnu.org/licenses/gpl-3.0.txt

Payment Gateway for Rede Itaú Checkout for WooCommerce - PIX, Credit Card and Debit Cards.

== Transform Your WooCommerce Store with Seamless Payments with PIX and Debit and credit card ==

[WordPress](https://www.linknacional.com.br/wordpress/)  Integration [Rede for WooCommerce plugin](https://www.linknacional.com.br/wordpress/woocommerce/rede/) is the ultimate solution for enabling secure and efficient payment options in your online store with [Rede](https://www.userede.com.br/). With support for credit cards, debit cards, and PIX payments, this plugin empowers your business to offer a seamless checkout experience. Whether you want to enable installment payments, tokenized card storage for returning customers, or 3DS authentication, this plugin has you covered.

### Why Choose Rede Itaú Checkout for WooCommerce — Payment PIX, Credit Card and Debit?

- Multiple Payment Options: Accept payments via credit cards, debit cards, and PIX.
- Installments: Offer flexible installment plans to your customers.
- Secure Transactions: Includes 3DS authentication and advanced fraud prevention.
- Tokenization: Save card details securely for returning customers.
- Easy Integration: Works seamlessly with [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) and [WordPress](https://www.linknacional.com.br/wordpress/).
- Customizable: Configure payment settings to match your business needs.
- Sandbox Mode: Test transactions in a secure environment before going live.

== Features at a Glance ==

- Credit and Debit Card Payments: Accept payments from major card brands like Visa, Mastercard, Elo, and more.
- PIX Payments: Enable instant bank transfers with PIX.
- Installment Plans: Allow customers to split payments into manageable installments.
- 3DS Authentication: Ensure secure transactions with strong customer authentication.
- Webhooks: Stay updated with real-time payment notifications.
- Refunds and Captures: Manage refunds and payment captures directly from your [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) dashboard.
- Detailed Logs: Debug and troubleshoot with comprehensive logging.
- Google Pay: Accept quick and secure payments with Google Pay.
- Tokenization: Save card details securely for returning customers.
- Compact & Modern Layouts: Choose between basic, modern and compact checkout templates.
- Visual Fields Editor: Preview and customize each field label/placeholder per layout (PRO).

[youtube https://www.youtube.com/watch?v=g8IA3QUiV8o]

** Recommended Plugins **
* [Link Invoice Payment for WooCommerce](https://wordpress.org/plugins/invoice-payment-for-woocommerce/) - Integrate custom payment methods and offer invoice-based payments in your [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) store.
* [Shipping Calculator for Brazil](https://wordpress.org/plugins/woo-better-shipping-calculator-for-brazil/) - Provide accurate freight calculation for Brazilian addresses directly in your [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) checkout.


== Installation ==

### 1. Using the WordPress Admin Dashboard (Recommended)
1. Navigate to Plugins → Add New.
2. Click Upload Plugin and select the `integration-rede-for-woocommerce-master.zip` file.
3. Click Install Now and then Activate.
4. Go to [WooCommerce plugin](https://www.linknacional.com.br/wordpress/woocommerce/)  → Settings → Payments to configure the plugin.

### 2. Manual Installation via FTP
1. Extract the plugin ZIP file.
2. Upload the extracted folder to `wp-content/plugins/`.
3. Activate the plugin in the [WordPress](https://www.linknacional.com.br/wordpress/) admin dashboard under Plugins.

### 3. WP-CLI Installation
1. Upload the plugin folder to `wp-content/plugins/`.
2. Run:
    ```bash
    wp plugin activate integration-rede-for-woocommerce
    ```

---

== Configuration ==

Go to [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) → Settings → Payments.  
Select Rede as your payment gateway and enter the required credentials:

- Rede: PV and Token

Configure additional options like installments, 3DS authentication, and logging. Save your settings.

Note: Do not hardcode credentials in source files. Use the plugin settings or environment-safe methods.

---

== External Libraries ==

This plugin utilizes the following external libraries/services:

- **Google Pay API**: Integrates Google Pay as a payment method, allowing customers to pay quickly and securely. For more information, visit the [Google Pay API documentation](https://developers.google.com/pay/api/web) and the [Terms of Service](https://payments.developers.google.com/terms/sellertos).
- **Rede API**: Used to process credit, debit, and PIX payments through the Rede gateway. For details, see the [Rede API documentation](https://developer.userede.com.br/e-rede).

The external libraries and APIs used by this plugin (Google Pay, Rede) are provided by trusted and established payment platforms. These services handle sensitive payment data in accordance with industry security standards and privacy regulations. For more information about data handling and privacy, please refer to the documentation of each service or contact plugin support.

== Frequently Asked Questions ==

Q: What is the license of the plugin?  
A: This plugin is released under the GPLv3 license.

Q: What do I need to use this plugin?  
A: You need to have the [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) plugin installed and activated.

Q: Does the plugin support installment payments?  
A: Yes, you can configure installment options directly in the plugin settings.

Q: Can I test the plugin before going live?  
A: Yes — the plugin includes a Sandbox Mode for testing transactions.

Q: Is 3DS authentication supported?  
A: Yes, the plugin supports 3DS authentication for secure transactions.

Q: Can I process refunds through the plugin?  
A: Yes, refunds can be processed directly from the [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) admin dashboard.

Q: Does the plugin support tokenization?  
A: Yes, the plugin allows you to save card details securely for returning customers.

Q: What payment methods are supported?  
A: Credit cards, debit cards, and PIX payments.

Q: How do I enable logging for debugging?  
A: Enable logging in the plugin settings under the Advanced tab.

Q: Is the plugin compatible with the latest [WordPress](https://www.linknacional.com.br/wordpress/) version?  
A: Yes — tested up to [WordPress](https://www.linknacional.com.br/wordpress/) 6.8.

---

== Changelog ==

### 5.6.11 - 2026-12-17
* Fix: the 3D Secure failure callback arrives from Rede without a TID (returnCode 64, threeDSecure.returnCode 202) and was rejected by the security validation, leaving the order without the real failure reason. The failure callback without a TID is now accepted by validating the persisted reference and the charge-time signature, and the order records `_wc_rede_transaction_status = failed` with the Rede response.
* Fix: the `return_code` field in `lkn_rede_transaction_data` repeated the same message as `return_message`; it now carries only the code.

### 5.6.10 - 2026-12-15
* Security: the 3D Secure success and failure callbacks now only act on orders whose status is pending or failed. Previously the failure callback moved a refunded, cancelled or completed order back to pending, and a refunded order paid outside the 3DS callback was accepted again by the success callback.

### 5.6.9 - 2026-12-15
* Security: the PIX webhook (PRO listener and legacy listener) now validates the transaction directly at the Rede API (TID and `Approved` status) before marking the order as paid. Previously the listener trusted only the payload.
* Fix: the PIX webhook responded with an empty 404 for an unknown TID; Rede treated it as a failure and retried every ~2 minutes for up to 14 days, causing a request storm. It now acknowledges with 200 and keeps a 6-hour negative cache per unknown TID.
* Fix: the order lookup in the webhook used `limit => -1`; it now uses `limit => 1`, and the TID from the payload is sanitized.

### 5.6.8 - 2026-12-11
* Security: the public 3D Secure success webhook now requires the transaction to be approved at Rede and compares the authorized amount with the amount charged at checkout. The previous validation accepted authorization states that should not complete the order as paid.
* Security: the reference generated at checkout is now persisted and checked with `hash_equals` on the return, and an HMAC signature binds the reference to the charged amount. Any tampering with those metadata fields invalidates the callback.
* Security: the success webhook rejects an already paid order (replay) and an order whose payment method is not a card.

### 5.6.7 - 2026-12-10
* Fix: the pt_BR plugin name showed "Integração da Rede para WooCommerce" instead of the official name "Rede Itaú Checkout para WooCommerce — Pagamento PIX, Cartão de Crédito e Débito".
* Fix: the WooCommerce dependency notice in pt_BR ended with "…Debit Disabilitado"; the plugin name now follows the official one and the notice ends with "Débito desativado".
* Fix: the critical PRO update notice in pt_BR said "Integração Rede para WooCommerce Pro" and now uses the official plugin name.
* Fix: the pt_BR readme was realigned with README.txt — msgids that no longer exist are gone, the 5.6.x changelog blocks were added and the CTAs were translated (two of them printed a backslash because of double escaping).

### 5.6.6 - 2026-12-08
* Fix: an expired OAuth token in the cache is no longer reused when the token request fails with a credential error (401 `invalid_client`). Reusing it hid the real cause and let the charge request run with a dead token, which wrote a second transaction record on the same order.
* Fix: changing the environment (sandbox <-> production) now clears the cached OAuth token for the gateway, just like changing the PV or the token already did. A token from one environment was staying alive and being reused after the switch.
* Fix: the OAuth failure record now reports the real environment instead of always showing "Sandbox".
* Fix: the Rede transactions report no longer lists the same order twice when it has more than one transaction record (duplicated rows and inflated total count).
* Fix: the "Validate License" button in the free plugin's PRO block was rendered disabled and with no handler, so the merchant saw the license field unlocked but could not validate the key. The button now stays grey and without click while the field is empty, enables as soon as the license is typed, and validates in place through the existing `redePRO/validateLicense` route.
* Fix: that same button had no help tooltip, unlike the one shown when a license is already saved. The tooltip now explains what the button does.
* Fix: with the PRO plugin active but no license yet, the free plugin built an inert "fake" validate button that could never validate anything. The PRO now always provides the real button, and it is enabled as soon as a license key is typed.
* Fix: the "Validate License" button card rendered without its subtitle. The PRO script removes the `for` attribute from that button's label (so clicking the text does not trigger validation), and the layout read the title description from that very `for`; without it the card came out with no description. When the label has no `for`, the description is now read from the input in the same row.
* Fix: with the license field empty, the validate button went back to blue with faded text after a page reload. wp-admin paints `.components-button.is-primary:disabled` blue, and WooCommerce's `settings.js` removes `disabled` from every `.woocommerce-save-button` on each form mutation — the validate button carries that class. The button now stays grey with a blocked cursor, and the state is reapplied after form mutations.
* Tweak: the "Validate License" button height is now standardized at 36px in both enabled and disabled states, with the same padding, so it does not resize when the license is typed.
* Tweak: the "Be pro" link in the plugin row is no longer rendered when the PRO license is active.

### 5.6.5 - 2026-12-08
* Tweak: the MCC information block below the PV field was rewritten and is now genuinely informational. The text defines what the MCC is, explains that some activities have their own rules for part of the brands and that Rede may decline the transaction with that brand — the others keep working normally. The sentence "that is not a failure of this plugin" is gone, since it led the store owner to conclude the problem was theirs. The details summary now describes the content ("Details: MCC, activity type and brands") and the card moved from the warning yellow to the informational blue (#72aee6 / #f0f6fc).

### 5.6.4 - 2026-12-03
* Fix: the PIX screen after checkout broke with `wpApiSettings is not defined` — the timer stayed at 0s and the "I have already paid the PIX" button never enabled. The script now depends on `wp-api-request` and has its own fallback for the REST URL.
* Fix: on mobile the PIX QR Code looked small (about 30% of the screen) and the payment card was flush against the edges. The QR now fills the available width and the card has side margin and padding, without overflowing the screen.

### 5.6.3 - 2026-12-01
* Tweak: the plugin is now called "Rede Itaú Checkout for WooCommerce — Payment PIX, Credit Card and Debit", following the migration from e.Rede to Itaú Checkout. The slug (`woo-rede`), the text domain and the wp.org tags stay the same, so translations and updates keep working.
* Tweak: the PRO plugin follows the new name ("Rede Itaú Checkout for WooCommerce PRO").

### 5.6.3 - 2026-12-01
* Renames the plugin to Rede Itaú Checkout for WooCommerce, following the e.Rede to Itaú Checkout migration. Settings, slug, text domain and gateway behavior stay the same.

### 5.6.2 - 2026-11-30
* Tweak: the maximum installments setting is now a free `number` field (1 to 99) on the Rede Credit and Rede Debit gateways, instead of a fixed list (12x on credit and 24x on debit). The plugin no longer imposes its own cap; the installment ceiling is enforced by the Rede affiliation (PV) at transaction time. A saved value is clamped to 99 even if the option holds more.
* Tweak: the description below the field warns that the ceiling comes from the PV (affiliation) and may vary according to the account settings on Rede.
* Fix: the Blocks checkout (credit and debit) now honors the same 1-to-99 ceiling as the shortcode checkout, instead of passing the raw option through.

### 5.6.1 - 2026-11-25
* Fixed: installment interest was locked to the 1x rate on the Rede Credit and Rede Debit gateways, regardless of the installment chosen. Removing MaxiPago in 5.6.0 also removed the closing `}` of `resetInstallmentSelects()` and the `lknRedeDebitCardRender()` declaration in `wooRedeDebit.js` (and `lknRedeCreditCardRender()` in `wooRedeCredit.js`), so the script died before registering the installment listener and the session was never updated. Switching installments now updates the session again and checkout applies the correct 1x to 12x rate.
* New: test coverage for installments on both gateways, plus the workflow that runs the suite on push and pull request.

### 5.6.0 - 2026-11-23
* Removed: the MaxiPago gateways (credit and debit) were removed from the plugin. Rede discontinued the MaxiPago platform on 2026-10-15, so only the Rede gateways (credit, debit, PIX, Google Pay and Apple Pay) remain supported. Stores that still used MaxiPago must migrate to the Rede gateways.
* Removed: the MaxiPago deprecation notice, its settings screens, checkout scripts, styles, webhook endpoint and translations are gone along with the gateways.

### 5.5.7 - 2026-11-19
* Fix: the Apple Pay gateway (`rede_apple_pay`, shipped by the PRO plugin) is now part of the FREE plugin lists — the gateway settings screen layout, the order note prefix, the MCC information block below the PV field, and the two JavaScript section lists used by the admin (the Link Nacional card and the PRO fields notice). Without it the new gateway screen was missing the card and the MCC block.

### 5.5.6 - 2026-11-18
* New: admin notice about the MaxiPago shutdown. Rede discontinued the MaxiPago platform on 2026-10-15 and only the Rede gateways (credit, debit, PIX and Google Pay) keep receiving support and updates, so the plugin's maxiPago gateways will be removed on 2026-11-23. The warning is shown once, only for stores with maxiPago credentials saved, and can be dismissed.
* New: informational block about the card brand monitoring programs (MCC) below the PV field description, in the credit, debit, PIX and Google Pay gateways. Activities such as pharmacies, tobacco stores, lotteries, skill games, cyberlockers, financial trading platforms and P2P transactions require registration with Visa, Mastercard and/or Amex; without it Rede declines the transaction and the problem is not in the plugin.

### 5.5.5 - 2026-10-20
* Fix: the payment was not sent to Rede when the customer created an account during checkout (guest checkout disabled). WooCommerce logs the customer in mid-request, which invalidated the gateway form nonce, so the gateway aborted silently — the order stayed pending and the page only reloaded. The nonce is now accepted in both contexts, and a genuinely expired session shows a message to the customer.
* Fix: same nonce failure in the Rede Debit and maxiPago Credit/Debit gateways.

### 5.5.4 - 2026-10-13
* New: "Show animated card" option in the Rede Credit gateway, allowing the animated card to be toggled on/off at checkout (previously it was always displayed).
* Fix: the checkout animated card no longer throws a console error when the `jquery.card` library is loaded by another gateway (e.g. Cielo) while the Rede animation is disabled.

### 5.5.3 - 2026-10-09
* Security: the maxiPago debit webhook now validates the transaction server-to-server against the maxiPago Reports API before changing an order status (it previously trusted the unsigned notification body).
* Security: the 3D Secure failure webhook no longer skips its authenticity check when the `tid` parameter is missing; the request is rejected unless the transaction is validated server-to-server against the Rede API.

### 5.5.2 - 2026-10-05
* Fix: infinite redirect loop (ERR_TOO_MANY_REDIRECTS) when another LKN plugin also opens its onboarding screen in the same request.
* Fix: the close button (✕) of the PRO update screen now permanently dismisses the follow-up notice.
* Fix: the "Update PRO plugin" button no longer interferes with another LKN gateway when both are active (JS global and click handler isolated per plugin).
* Fix: the card gateways (Rede Credit, Maxipago Credit and Maxipago Debit) no longer reject cards with a valid future expiration date (MM/YY was parsed as day/month by the legacy strtotime check; now they use the same month/year rule already applied to Debit).

### 5.5.1 - 2026-10-01
* Fix: debit card expiration date (MM/YY) is now validated correctly, avoiding false "expired" errors for future dates.
* Tweak: success/error card on the PRO plugin update screen and removal of third-party notices.
* Tweak: updated WhatsApp support group link and PRO notification metadata cleanup on uninstall.

### 5.5.0 - 2026-09-29
* Adjustment: Gateway logs updated to comply with ABECS standards.
* Tweak: Analytics texts adjusted for translation.
* Added: PRO features replicated as demonstration fields (PRO badge) on the free plan, with notice and without saving to the real options.
* Adjustment: card type restriction is now a PRO feature (without a license, accepts credit and debit).
* Adjustment: dynamic display of interest/discount and installment limit (real and demonstration fields).
* Adjustment: WhatsApp support and license validation buttons also shown on the free plan (decorative).
* Added: compact debit layout (shortcode and Blocks) and compact template option (basic/modern/compact).
* Added: "Fields" visual editor with checkout preview per type (Blocks/Shortcode) and per-layout label/placeholder editing (PRO).
* Added: layout images per checkout type, with gallery enlargement (WordPress lightbox).
* Adjustment: standardized fields and finish-order button; gray input placeholders.

### 5.4.10 - 2026-08-26
* Fix: 3D Secure challenge cancellation/timeout now declines the transaction (onFailure always "decline").
* Adjustment: Cards not enrolled in 3D Secure (returnCode 204) are retried without 3DS when "Continue without 3DS" is enabled.
* Fix: 3DS webhook security validation failure now redirects to checkout and adds an order note.

### 5.4.9 - 2026-08-17
* Tweak: Webhook route validation.

### 5.4.8 - 2026-08-14
* Adjustment: Updated the notification text when detecting a frictionless 3DS payment.

### 5.4.7 - 2026-08-10
* Security: Server-to-server validation added to PIX FREE webhook (redePixListenerLegacy) to prevent unauthenticated webhook forgery.

### 5.4.6 - 2026-07-28
* Component sanitization adjustment.

### 5.4.5 - 2026-07-28
* Fix for duplicate payment attempt.

### 5.4.4 - 2026/06/03
- Fix in custom order notes logic.
- Fix in order status update logic.

### 5.4.3 - 2026/05/28
- Fix in error log logic for 3DS transactions.

### 5.4.2 - 2026/05/21
- Migrating order cancellation hook to PRO version.

### 5.4.1 - 2026/04/24
- Fix in installments with coupon.
- Change in Order ID field type: Text -> Link.

### 5.4.0 - 2026/03/27
- New spreadsheet export system (PRO).
- Fixed antifraud plugin notification.

### 5.3.3 - 2026/03/16
- Fixed undefined variables $order_currency and $orderId in the Rede credit payment method.

### 5.3.2 - 2026/03/16
- Fixed required field detection on configuration page.

### 5.3.1 - 2026/03/09
- Addition of the network icon.

### 5.3.0 - 2026/02/24
- Addition of the new Google Pay payment method.

### 5.2.0 - 2026/02/12
- NEW Rede transactions table.
- NEW Credentials submission system for support.

### 5.1.7 - 2026/01/30
- Addition of reference field to order notes.

### 5.1.6 - 2026/01/28
- Fixed security vulnerability in logs deletion endpoint.
- Added changelog link to plugin page.

### 5.1.5 - 2026/01/26
- Fix in card brand retrieval in order notes.

### 5.1.4 - 2026/01/19
- Fix order reference variable size.

### 5.1.3 - 2026/01/16
- Fix for errors found by WordPress.

### 5.1.2 - 2025/12/07
- New cron system linked to the PRO version of the plugin.

### 5.1.1 - 2025/12/30
- 3DS launch.

### 5.1.0 - 2025/12/04
- New 3DS request system for Rede debit transactions.

### 5.0.0 - 2025/11/26
- New Rede API request system (V2).
- Improvement in installment labels.
- Cron system for automatic PIX payment verification.
- JavaScript script optimization for better performance.
- Automatic installment reset on cart changes.

### 4.1.9 - 2025/11/25
* Fixed installment display when payment is cash/upfront.

### 4.1.8 - 2025/11/24
* Fixed minimum installment value.

### 4.1.7 - 2025/11/24
* Fix in installment select generation.

### 4.1.6 - 2025/11/24
- Fixed installment select when choosing a new shipping option.
- Fixed minimum installment value calculation.

### 4.1.5 - 2025/11/14
- Fix plugin images.

### 4.1.4 - 2025/11/07
- Adjustment in product installment limit.
- Adjustment in final payment installment calculation.

### 4.1.3 - 2025/11/05
- Fix in tax calculation for installments.

### 4.1.2 - 2025/10/08
- New custom configuration attributes.

### 4.1.1 - 2025/11/04
* Fix installment calculation in shortcode form.

### 4.1.0 - 2025/10/08
- New style for gateway settings.
- More detailed descriptions in the settings.

### 4.0.9 - 2025/10/09
- Fix in icons display.

### 4.0.8 - 2025/09/22
- Fix in tax calculation for installments.

### 4.0.7 - 2025/09/19
- Fix in version release.

### 4.0.6 - 2025/09/15
- Fix in the PIX route.

### 4.0.5 - 2025/09/15
- Fix in the PIX route.

### 4.0.4 - 2025/09/15
- Fix installment values update.
- Fixed payment refunds.
- Fixed the endpoint for the PIX verification route.

### 4.0.3 - 2025/09/12
- Fix refund function.

### 4.0.2 - 2025/09/05
- Update to the sales links.
- Fix in the plugin's textdomain.
- Plugin icon in the gateway settings.

... (previous changelog entries retained) ...

---

== Screenshots ==

1. Payment methods list  
2. Rede Credit settings page  
3. Rede Credit front inputs page  
4. Rede Credit front page (legacy) with installments  
5. Rede Debit settings page  
6. Rede payment list

---

== Upgrade Notice ==

### 5.6.11 - 2026-12-17
* Fixes the 3D Secure failure callback: requests without a TID are validated by reference and signature instead of being rejected, so the order records the real failure reason.

### 5.6.10 - 2026-12-15
* Restricts the 3D Secure success and failure callbacks to orders that are still pending or failed, blocking state regressions (such as a refunded order moving back to pending) and replay on refunded orders.

### 5.6.9 - 2026-12-15
* Hardens the PIX webhook: validates the transaction at Rede before marking the order as paid, acknowledges unknown TIDs with 200 instead of 404 (stops the retry storm), limits the lookup to 1 order and sanitizes the TID.

### 5.6.8 - 2026-12-11
* Tightens the 3D Secure success webhook: it now requires an approved transaction at Rede, binds the authorized amount to the checkout value, checks the reference with `hash_equals`, signs the charged amount with an HMAC, and blocks replay.

### 5.6.7 - 2026-12-10
* Fixes the pt_BR plugin name, the dependency and PRO update notices, and realigns the pt_BR readme with the current README.txt (missing 5.6.x changelog entries and two CTAs with an extra escape).

### 5.6.6 - 2026-12-08
* Stops reusing an expired OAuth token when the credential fails, clears the token cache when the environment changes, fixes duplicated rows in the transactions report, makes the PRO "Validate License" button work from an empty field, keeps it grey and correctly sized while disabled, and hides the "Be pro" link once the license is active.

### 5.6.5 - 2026-12-08
* Rewrites the MCC information block: it now explains the MCC and the per-brand rules without blaming the plugin, and turns the admin card blue.

### 5.6.4 - 2026-12-03
* Fixes the PIX screen freezing after checkout (timer stuck at 0s, payment check never ran) and the small QR Code on mobile.

### 5.6.2 - 2026-11-30
* Lets you set the maximum installments freely (1 to 99) on the Rede Credit and Debit gateways, with the real ceiling enforced by your Rede PV.

### 5.6.1 - 2026-11-25
* Fixes installments being charged at the 1x interest rate on the Rede Credit and Rede Debit gateways. Update to restore the correct rate for every installment.

### 5.6.0 - 2026-11-23
* The MaxiPago gateways were removed. Migrate any store still using MaxiPago credit/debit to the Rede gateways before updating.

### 5.5.7 - 2026-11-19
* Preparing the FREE plugin for the new Apple Pay gateway of the PRO plugin (settings layout, order notes and MCC block on its screen).

### 5.5.6 - 2026-11-18
* MaxiPago was discontinued by Rede on 2026-10-15 and its gateways will be removed from the plugin on 2026-11-23 — migrate your store to the Rede gateways. The dashboard now shows a warning about it.

### 5.5.5 - 2026-10-20
* Fix: payments are no longer lost when the customer creates an account while placing the order (guest checkout disabled) — the card form nonce is now accepted after the mid-checkout login, in the Rede Credit/Debit and maxiPago Credit/Debit gateways.

### 5.5.4 - 2026-10-13
* New: "Show animated card" option in the Rede Credit gateway (previously always displayed) and a fix that prevents a console error when the `jquery.card` library is loaded by another gateway with the Rede animation disabled.

### 5.5.3 - 2026-10-09
* Security fix: authenticates the maxiPago debit and 3D Secure webhooks server-to-server, preventing forged requests from changing order statuses.

### 5.5.2 - 2026-10-05
* Fix: prevents a redirect loop between LKN onboarding screens, makes the update screen close button dismiss the notice, and fixes the card gateways (Rede/Maxipago Credit and Debit) rejecting cards with a valid future expiration date.

### 5.5.1 - 2026-10-01
* Fix: debit card expiration date (MM/YY) is now validated correctly.

### 5.5.0 - 2026-09-29
* ABECS-compliant gateway logs; analytics texts adjusted for translation.
* New compact debit layout (shortcode and Blocks) and template option.
* "Fields" visual editor with checkout preview and per-layout editing (PRO).

### 5.4.10 - 2026-08-26
* Fix: 3DS challenge cancel/timeout now declines the transaction.
* Adjustment: Non-3DS cards (returnCode 204) retried without 3DS when enabled.
* Fix: 3DS webhook validation failure redirects to checkout with an order note.

### 5.4.9 - 2026-08-17
* Tweak: Webhook route validation.

### 5.4.8 - 2026-08-14
* Adjustment: Updated the notification text when detecting a frictionless 3DS payment.

### 5.4.7 - 2026-08-10
* Security: Server-to-server validation added to PIX FREE webhook (redePixListenerLegacy) to prevent unauthenticated webhook forgery.

---

== Support ==

For any issues or questions, visit our support page or open a ticket on the [WordPress](https://www.linknacional.com.br/wordpress/) plugin repository.

---

Try Integration Rede Itaú for [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) — Payment PIX, Credit Card and Debit Today!  
Enhance your [WooCommerce](https://www.linknacional.com.br/wordpress/woocommerce/) store with a reliable, secure, and feature-rich payment gateway. Start accepting payments with credit cards, debit cards, and PIX today!
