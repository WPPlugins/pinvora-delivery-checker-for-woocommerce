=== Pinvora – Delivery Checker for WooCommerce ===
Contributors: deliversure
Tags: woocommerce, delivery, pincode, postal code, cash on delivery
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
WC requires at least: 7.1
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Validate delivery availability by PIN code, display estimated delivery times, and show Cash on Delivery (COD) availability for WooCommerce stores.

== Description ==

Pinvora helps WooCommerce store owners provide clear and reliable delivery information directly on their product pages.

Know Before You Order.

Customers can check whether their location is serviceable using a PIN code and view the estimated delivery time before making a purchase. Store owners can manage serviceable PIN codes, configure delivery durations, and control Cash on Delivery availability from a dedicated dashboard.

**Make delivery information clear. Build customer confidence. Reduce uncertainty before checkout.**

= Key Features =

* **PIN Code Serviceability Checker:** Allow customers to check whether delivery is available at their location.
* **Estimated Delivery Information:** Display configured delivery estimates to help customers understand when their orders may arrive.
* **Cash on Delivery Availability:** Inform customers whether COD is available for their PIN code.
* **PIN Code Management:** Add, edit, activate, and deactivate serviceable PIN codes.
* **Delivery Configuration:** Configure minimum and maximum delivery durations and processing times.
* **Customizable Delivery Widget:** Display the delivery checker on WooCommerce product pages.
* **Shortcode Support:** Place the delivery checker in supported locations using the `[pinvora_checker]` shortcode.
* **Translation Ready:** Built with WordPress internationalization support.

= How It Works =

1. Store owners configure their serviceable PIN codes and delivery settings.
2. Customers enter their PIN code using the Pinvora delivery checker.
3. Pinvora checks the configured serviceability and delivery information.
4. Customers see the available delivery estimate and COD eligibility before ordering.

= Why Choose Pinvora? =

* Help customers understand delivery availability before checkout.
* Provide transparent delivery expectations.
* Manage delivery information without manually editing individual product pages.
* Integrate delivery checking into your existing WooCommerce store.

Pinvora is designed to make delivery information simpler for both store owners and customers.

= Privacy =

Pinvora respects user privacy:
* **Cookie & Session Storage:** The plugin stores the customer's entered PIN code in a browser cookie (`pinvora_user_pincode`, stored for 30 days) and within the WooCommerce session so it can be automatically pre-filled across product page visits.
* **Zero External Transmission:** All calculations and lookups occur locally on your WordPress server. No user data, PIN codes, or browsing details are transmitted to external servers.

= Source Code =

The compiled files in `assets/admin/dist/` are built from the human-readable, unminified source included in this plugin in the `admin-ui/` folder.

To rebuild them, use Node.js 18 or newer with npm 9 or newer, then run `npm install` and `npm run build` inside the `admin-ui` folder.

== Installation ==

1. Make sure WooCommerce is installed and activated.
2. Upload the `pinvora-delivery-checker-for-woocommerce` folder to the `/wp-content/plugins/` directory, or install the plugin ZIP through **Plugins → Add New Plugin → Upload Plugin**.
3. Activate Pinvora through the **Plugins** menu in WordPress.
4. Open the Pinvora dashboard in your WordPress admin area.
5. Add your serviceable PIN codes and configure your delivery settings.
6. Visit a WooCommerce product page to test the delivery checker.

== Frequently Asked Questions ==

= Does Pinvora require WooCommerce? =

Yes. WooCommerce must be installed and activated for Pinvora to work.

= How can customers check delivery availability? =

Customers can enter their PIN code in the Pinvora delivery checker displayed on supported product pages.

= Can I manage serviceable PIN codes? =

Yes. You can add, edit, activate, and deactivate PIN codes from the Pinvora dashboard.

= Can I configure estimated delivery durations? =

Yes. You can configure delivery durations and processing times through the plugin settings.

= Does Pinvora support Cash on Delivery? =

Yes. Pinvora can display COD availability based on the configured PIN-code settings.

= Can I use the delivery checker outside product pages? =

Yes. You can use the supported Pinvora shortcode `[pinvora_checker]` to display the checker in other appropriate locations.

= Does Pinvora send customer data to third-party services? =

No. The plugin stores the customer's entered PIN code in a cookie (`pinvora_user_pincode`, 30 days) and the WooCommerce session so it can be pre-filled; no data is sent to external servers.

== Screenshots ==

1. Pinvora admin dashboard.
2. Delivery settings.
3. PIN Code management interface.
4. Customer-facing PIN Code delivery checker.

== Changelog ==

= 1.0.0 =
* Initial release.
* Introduced PIN code-based delivery serviceability checking.
* Added estimated delivery configuration.
* Added PIN-code-based COD availability.
* Added PIN Code management.
* Added WooCommerce product-page delivery checker.
* Added shortcode support.
* Added translation-ready interface.

== Upgrade Notice ==

= 1.0.0 =
Initial release of Pinvora.
