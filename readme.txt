=== eShopLogistic Shipping Calculator ===
Contributors: eshoplogistic
Tags: shipping,eshoplogistic,delivery,woocommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.2.25
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Integration with delivery carriers through the eShopLogistic service: shipping calculation and order export to carrier dashboards.

== Description ==

This plugin integrates WordPress (WooCommerce) with delivery carriers through the eShopLogistic integration service. Detailed information about platform features and pricing is available at [eshoplogistic.ru](http://eshoplogistic.ru/).

One solution, integrated with all major delivery services: CDEK, DPD, Yandex Delivery, 5Post, Delovye Linii, PEC, Russian Post, KIT, Baikal Service, Zheldorexpeditsiya, Vozovoz, Energiya, Magnit Post, Grastin, Logsis, Integral. Other carriers can be connected on request.

To use the plugin, you need to register an eShopLogistic account and complete the basic integration setup for each delivery service you need in your eShopLogistic personal dashboard. In WooCommerce, you only configure what relates to the plugin's own operation with the connected carriers — shipping calculation in WooCommerce works across all carriers connected through eShopLogistic. Order export to carrier systems is currently available for CDEK, DPD, Yandex Delivery, 5Post, Russian Post, Delovye Linii, PEC, and Baikal Service; support for the remaining carriers will be added gradually as the plugin evolves and based on user requests.

**Key features:**

* Shipping cost calculation in the cart, on the product page, or on any other page, across all the carriers you need
* All delivery services and their pickup points (PVZ) shown in a single widget, or separate shipping methods per carrier
* Product weight and dimensions taken from product cards or default values
* Flexible rules for adjusting shipping cost and delivery time
* Order export to carrier dashboards from the WooCommerce admin, through a single unified interface
* Tracking number retrieval
* Printing shipping labels from the WooCommerce admin
* Sync of WooCommerce order statuses with carrier delivery statuses
* Orders can be created in carrier dashboards as prepaid or cash-on-delivery
* Manual correction of parcel/package parameters when exporting orders to carriers
* Deleting an order from a carrier's dashboard

The plugin works correctly only on themes with standard, non-customized WooCommerce checkout logic. If your checkout has been customized, the module will need to be adapted accordingly.

If something isn't working, reach us via [Telegram](https://t.me/eShopLogisticBot), [Max](https://max.ru/id690303528611_bot), live chat, or the "Support" section in your dashboard — we're happy to help!

**Requirements:**
- WordPress 6.0+
- WooCommerce 4.0+
- PHP 7.4+

**Checkout Mode Support:**
Compatible with both traditional shortcode checkout (`[woocommerce_checkout]`) and WooCommerce Block Checkout.

For detailed documentation and demo: [wp.eshoplogistic.ru](https://wp.eshoplogistic.ru/)

== Installation ==

1. After activating the plugin, go to "WC eShopLogistic" in the WordPress admin menu.
2. Enter your API key from your eShopLogistic account ([my.eshoplogistic.ru](https://my.eshoplogistic.ru/)).
3. Map your WooCommerce payment methods to eShopLogistic payment methods in the plugin settings.
4. Set up shipping methods in WooCommerce (WooCommerce → Settings → Shipping → Shipping zones).
5. Complete the plugin setup following the [documentation](https://eshoplogistic.ru/moduli-dlja-cms/wordpress.html).

== Frequently Asked Questions ==

= Does this plugin require an eShopLogistic account? =

Yes. The plugin is a front-end/checkout integration for the eShopLogistic shipping service. You need an account and API key from [my.eshoplogistic.ru](https://my.eshoplogistic.ru/) to calculate rates, show pickup points and export orders.

= Which carriers are supported? =

CDEK, DPD, Yandex Delivery, 5Post, Delovye Linii, PEC, Russian Post, KIT, Baikal Service, Zheldorexpeditsiya, Vozovoz, Energiya, Magnit Post, Grastin, Logsis, Integral and others — the exact list of available carriers depends on what is enabled in your eShopLogistic account.

= Does it work with WooCommerce Blocks (Gutenberg) checkout? =

Yes. Both the classic shortcode checkout (`[woocommerce_checkout]`) and the block-based checkout are supported side by side.

= Do I need a Yandex Maps API key? =

No. The pickup-point (PVZ) map works out of the box without a key. Providing your own Yandex Maps API key in the plugin settings is optional and only enables the in-map street/metro search control.

== Screenshots ==

1. Checkout with the eShopLogistic widget: city selection and a single "choose delivery method and pickup point" button
2. Widget window: delivery services and rates, pickup point (PVZ) selection on an interactive map
3. Checkout with each carrier shown as a separate shipping method, including pickup point selection
4. Order edit screen in the admin: delivery data and the export panel
5. Order export: recipient data
6. Order export: sender data
7. Order export: packages and items
8. Order information: status, tracking number and label/waybill printing

== External Services ==

This plugin connects to the eShopLogistic service to calculate shipping costs and export orders to delivery carriers. It communicates with the following third-party services:

1. **eShopLogistic API** (`api.eshoplogistic.ru`, `api.esplc.ru`) — this is the backend of the eShopLogistic shipping service itself (the service this plugin integrates with). The plugin's PHP code (server-side, via `Http/WpHttpClient.php`) sends it: the account API key, the shopping cart/order contents needed to calculate a rate (article, name, quantity, price, weight, dimensions), origin/destination city, chosen payment method, and — when an order is placed — the customer's shipping address and order line items, so the order can be created/exported/tracked in the carrier's system. This happens whenever a customer views the cart/checkout/product page with shipping calculation enabled, and when an order is placed. See the eShopLogistic [Terms of Service (offer agreement)](https://eshoplogistic.ru/dokumenty/dogovor-oferta.html) and [Privacy Policy](https://eshoplogistic.ru/dokumenty/politika-konfidencialnosti.html).
2. **eShopLogistic embeddable widget bundle** (`https://api.esplc.ru/widgets/{cart,modal,block}/app.js`, which in turn loads a versioned, content-hashed JS/CSS bundle from the same `api.esplc.ru` domain) — this is a live, self-updating cart/product/checkout shipping-calculator UI, analogous to an embeddable live-chat widget: the eShopLogistic team ships UI updates to this bundle independently of plugin releases, and the asset filenames change with every such release, so they cannot be bundled statically inside the plugin without going stale. It is only loaded on pages where a shipping widget is displayed (product page, cart, checkout), and once loaded it talks to the same eShopLogistic API above (sending cart contents and the visitor's IP address to determine their city) to render rates and pickup points. Governed by the same [Terms of Service](https://eshoplogistic.ru/dokumenty/dogovor-oferta.html) and [Privacy Policy](https://eshoplogistic.ru/dokumenty/politika-konfidencialnosti.html) linked above. A second, older widget UI (used for the product-tab "static" and "modal" display modes) is bundled locally inside the plugin (`assets/css/widget-*.css`, `assets/js/widget-*.js`) and is not loaded remotely.
3. **Yandex Maps API** (`api-maps.yandex.ru`) — loaded whenever the pickup-point (PVZ) selection modal is opened, so the visitor's browser can render pickup-point markers on an interactive map. Providing your own Yandex Maps API key in the plugin settings is optional: without a key the map and pickup-point markers still work, only the in-map street/metro search control is disabled; if a key is provided, it is appended to the API request. See [Yandex Terms of Use](https://yandex.ru/legal/) and [Yandex Privacy Policy](https://yandex.ru/legal/confidential/).
4. **DaData address suggestions** (`suggestions.dadata.ru`) — the locally-bundled product-tab/modal widget UI (see item 2) uses this service to suggest matching Russian addresses as the customer types their delivery address, so the visitor's browser sends the partial address text they are typing, together with an eShopLogistic-issued API token, directly to `suggestions.dadata.ru`. This only runs while the customer is actively typing in the delivery-address field of that widget. See [DaData Terms of Service](https://dadata.ru/terms/) and [DaData Privacy Policy](https://dadata.ru/privacy/).
5. **Google Fonts** (`fonts.googleapis.com`) — the same widget UI loads the "Roboto" web font (SIL Open Font License) from Google Fonts for its own styling. See [Google Fonts FAQ](https://developers.google.com/fonts/faq) and [Google Privacy Policy](https://policies.google.com/privacy).

== Changelog ==

= 3.2.25 =
* Order auto-export: orders are exported to the carrier automatically on selected order statuses (carriers, paid-only, delay and error status settings), with the auto-export state, log and a "Retry" button in the order screen.
* Order export: the export form fields are now validated before sending; manual and automatic export use the same form data.
* Order export: an order that is already exported is not sent again; a carrier response without an order number is shown as an error for all carriers; the order is not sent if its shipping line is missing.
* Order export: CDEK no longer receives the sender company name; API error texts are shown to the manager instead of a generic message.
* Print forms are only requested for orders exported to the carrier.
* Tracking number: when the carrier returns a tracking number, it is saved to the order, added as an order note, and shown to the customer on the order page and in order emails (filter wc_esl_show_tracking_to_customer).
* Checkout: the delivery price selected in the cart widget is verified on the server; the sender city of the shipping method is passed to the rate calculation; "Free" is no longer shown before a delivery service is selected.
* Classic checkout: a loading placeholder is shown while delivery services are being calculated; on page load the widget receives the customer's city once, without a false "invalid settlement code" error, a hidden button and a second full recalculation.
* Checkout (block and classic): if the city, payment or cart changes while the widget is still calculating, the delivery is recalculated for the new data instead of showing the result for the previous city.
* Block checkout: the widget no longer recalculates all delivery services several times in a row after the page loads or each time the delivery selection window is opened (only when the city, payment, cart or sender city changed), a short-lived "No delivery options" result during loading is no longer shown, and a loading placeholder is shown while services are being calculated.
* Checkout: the street / building / room fields are saved to the order meta, so with HPOS they are stored in the orders tables; values of earlier orders are copied there once, in the background.
* Checkout: a warning is shown in settings and the widget delivery is hidden when the widget key is empty or rejected by the API; the receiver city and FIAS code are taken from the delivery calculation.
* Checkout: when the widget key is rejected by the API, "ESL delivery calculator" disappears right away even if the delivery options were already calculated for the cart, when the rejection mark expires, the server checks the key again by itself and shows the method only if the key is accepted (previously the method came back with the old price, e.g. after changing the payment method); while the key is rejected, the widget button and its text are hidden in the block checkout as well, also after changing the payment method, and the server no longer sends a delivery calculation to the API for a method that is not shown.
* Widget key checks by the server (on saving the key, after a rejected widget request, when the rejection mark expires) and the server check of the delivery price send the key in the same form as the widget does (key with the site suffix): the API rejects a bare key even when it is valid, so a valid key was reported as rejected and the delivery price was accepted from the browser without the server check.
* Settings page: the cart widget key is checked with the eShopLogistic API when it is saved; the message says whether the key was accepted, rejected or could not be checked, and the warning about the widget key is updated without reloading the page.
* Checkout: clicking the "City" field label in the block checkout opens the city selection.
* Block checkout: the "City selection hint" setting is now shown to the customer (previously a fixed text was shown); when the city is picked from the suggestions under the "City" field, the next click (e.g. choosing a delivery rate) is no longer lost; the same city passed to the widget in a different form is no longer treated as a changed city, so a "No delivery options" result is not discarded and the widget does not recalculate all services once more.
* Checkout: developer hints in the browser console ("ESL: ...") explain why the delivery widget did not start: missing block or fields on the page, a widget key rejected for the domain, the widget script blocked, or no requests to the plugin.
* Status polling is not scheduled while the plugin is disabled; fixed PHP warnings in status polling and status mapping.
* Settings page: fields are checked in the browser before saving (API and widget keys without spaces, required API key and widget key, sender phone, e-mail, INN, KPP, pickup time interval, status polling interval); errors are shown under the field and in a list above the "Save" button, and a warning is shown when the after-export status is not tracked by the status scheduler.
* Settings page: the "Status update scheduler" block has moved from "Additional settings" to the "Order export" tab; its values are saved as before.
* Saving the status mapping now shows a confirmation message.
* Added an option to delete plugin data when the plugin is deleted; plugin cron tasks are removed on deactivation and deletion.
* Removed the obsolete GTD shipping methods, debug console output, and added direct access protection to all PHP files.
* Tested up to WooCommerce 11.0.

= 3.2.15 =
* Order export: added and updated sender/recipient fields for DPD, PEC, Delovye Linii, Baikal Service (including recipient KPP), Magnit and Russian Post.
* Order export: simplified handling of merged cargo places and improved DPD rate and error handling.
* Increased the timeout for order creation requests to 30 seconds.
* Tested up to WordPress 7.2.

= 3.2.03 =
* Added delivery recalculation and delivery service selection in the order admin screen.
* Added shipment package merging, terminal selection, and weight and dimension validation for order export.
* Improved 5Post and Yandex Delivery export settings, payment handling, declared value, VAT, and tracking numbers.
* Added a link to the order in the carrier dashboard and support for recalculating expired delivery quotes.
* Updated the admin interface with city and terminal search, payment selection, additional service dialogs, and clearer field hints.
* Added the cargo type field to sender settings and improved weight and dimension labels and export form validation.
* Improved export request error handling and messages.

= 3.1.68 =
* Added sender city management and selection for shipping calculations and order export, including classic and block checkout.
* Improved sender city form handling: JSON is decoded before sanitization and submitted data is validated.
* Updated sender city labels: the default option is now "Main warehouse", and a warning is shown when a saved city has been removed.

= 3.1.64 =
* Order export: the "Collect delivery payment from the recipient" option is now passed.

= 3.1.63 =
* Classic checkout without the widget: the "Select pickup point" button now works for guest customers (it previously did nothing until the customer logged in, e.g. when a caching/optimization plugin delayed scripts for guests).

= 3.1.62 =
* Block checkout: when WooCommerce is set to hide shipping costs until an address is entered, the delivery button is now disabled and the "select a city" hint is shown while no city is chosen, instead of opening an empty delivery window.
* Block checkout: the postal code is no longer erased when a saved or typed city is confirmed automatically, so shipping rates no longer disappear for customers whose address is already filled in.
* Classic checkout: when WooCommerce hides shipping costs until an address is entered, the city picker is available again on the city field, and the JavaScript error on page load is fixed.

= 3.1.61 =
* City search results now show the sub-region (district) next to the city name, so settlements with the same name in one region can be told apart.
* Block checkout: when a pickup-point delivery service is selected in the widget without choosing a specific point, the pickup point field stays visible and empty, and the point chosen earlier for another service is cleared, so the order cannot be placed with the wrong pickup point.

= 3.1.59 =
* Block checkout: an order without a selected delivery service or pickup point is now rejected before it leaves the draft status, so incomplete orders no longer appear in the admin panel (WooCommerce 9.9+).

= 3.1.58 =
* Updated plugin description, carrier list, installation steps, screenshots and icon.

= 3.1.57 =
* The "Choose delivery service" button is now hidden when no shipping options are available for the selected city, and the "no delivery options" message is shown instead of the service count.
* When the delivery widget reports that no services deliver to the selected city, the previously selected service and price are cleared, and the order cannot be placed without a valid choice.
* Changing the city in the delivery widget now resets the previously selected shipping service, so the old service and price are no longer shown for the new city.

= 3.1.54 =
* The shipping rate selected by the customer is now saved in the order more reliably, including when delivery was calculated earlier in the delivery widget.
* Improved how the pickup point address is determined.
* Refined when the VAT rate is applied to shipping.
* Fixed the payment type name in exported orders.
* Label print format now depends on the order type, and the paper size updates when you change the print selection.
* Tracking numbers are now read from the carrier's response, improving order status updates.
* Updated column names and widths in the order export table.
* The "mixed" shipping method on checkout now requires a delivery option to be chosen before the order can be placed.
* Fixed errors in the delivery widget when a city search returns no results.

= 3.1.42 =
* Fixed CDEK orders being registered as coming from a third party instead of from the sender: the "Company name" setting is now configured per carrier (on each carrier's own settings tab) instead of one shared value for all carriers, and is no longer available for CDEK, since sending it there caused this misclassification.
* Added the ability for developers to fine-tune delivery calculation and order export for stores with special requirements.
* Improved the plugin's documentation: clearer description of features, requirements and setup steps.
* On the checkout page, the delivery calculator now appears after the list of shipping rates instead of before it.
* Added new options for printing orders and improved the print buttons.
* Improved the admin screen so page elements no longer overlap incorrectly.
* Improved combining several items into a single shipment package for CDEK and DPD.
* Removed unnecessary checks that could get in the way when setting up additional shipping services.
* Improved the settings screen for combining shipment packages, with better spacing around the "add" button.
* Improved package combining for CDEK and DPD: the full order contents can now be sent for insurance purposes.
* The delivery type can no longer be changed once a fixed shipping rate is selected.
* Added support for the "cash on delivery" option for CDEK.
* Order data sent to carriers now includes an extra recipient identifier, as required by some carriers.
* The tracking number field now shows a clear message when the carrier hasn't issued a number yet, instead of staying empty.
* Clarified the message shown when dragging and dropping order statuses.
* Renamed a settings tab for clarity: "Payment & Widget" is now "Payment Types".
* Refreshed the look of tooltips and form fields in the settings.
* Added support for displaying paid delivery days in account settings.
* The delivery calculator button now enables or disables itself automatically based on the selected city and delivery method.
* Fixed the wording of the message about available shipping options.
* Added shortcodes to display the tracking link and delivery code on the site.
* Added a loading indicator while searching for a city on the pickup-point map.

= 2.2.26 =
* Removed the Boxberry carrier (discontinued): the settings tab, its shipping methods, and its order-export field mapping. Already-exported orders that used Boxberry are still displayed correctly in the order history.

= 2.2.25 =
* Bundled the product-tab widget's CSS/JS locally instead of loading it from a remote domain at runtime.
* Replaced direct cURL calls with the WordPress HTTP API (`wp_remote_post()`) in the widget-data proxy and the SSL-retry fallback.
* Added per-IP rate limiting to the order-creation REST endpoint as an additional layer of protection alongside the optional widget secret.
* Sanitized the widget-data REST endpoint's POST payload (all fields except the raw `offers` JSON, which is sanitized downstream).
* Corrected the External Services disclosure to accurately describe the live, self-updating cart/checkout widget bundle.
* Renamed an unused, non-prefixed legacy AJAX action; removed a dead reference to a third-party plugin's global variable.

= 2.2.24 =
* Fixed invalid Author URI.
* Updated bundled Bootstrap to 4.6.2 (latest 4.x release).
* Expanded the External Services disclosure with specific data-sent details and direct links to the eShopLogistic Terms of Service and Privacy Policy.
* Restricted the public widget-data REST endpoint to the `widget/*` API method namespace so it can no longer be used to reach account/order-management API methods.
* Re-enabled the widget secret-key check on the order-creation REST endpoint (enforced only when a secret is configured in settings).
* Removed the raw API key from shipping-rate transient cache key names.
* Added a capability check to the admin order-export panel to prevent unauthorized order data disclosure.
* Sanitized the widget-data REST endpoint's POST payload before use.
* Escaped remaining unescaped shortcode output attributes.
* Renamed internal PHP callback function names to use the plugin's `wc_esl_` prefix consistently.

= 2.2.23 =
* Shortened plugin display name to comply with WordPress.org directory guidelines (keyword stuffing removal).
* Fixed WooCommerce-dependency notice to use admin_notices and proper translation strings instead of a direct echo.

= 2.2.22 =
* Public release preparation for the WordPress.org plugin directory.

== Upgrade Notice ==

= 2.2.25 =
Further security hardening and guideline compliance fixes required for WordPress.org re-review.

= 2.2.24 =
Security hardening and guideline compliance fixes required for WordPress.org re-review.

= 2.2.23 =
Guideline compliance fixes required for WordPress.org re-review.

== Credits ==

This plugin bundles the following third-party libraries:

* [Bootstrap](https://getbootstrap.com/) 4.6.0 — MIT License
* [Font Awesome Free](https://fontawesome.com/) 5.15.3 — Icons: CC BY 4.0, Fonts: SIL OFL 1.1, Code: MIT License
