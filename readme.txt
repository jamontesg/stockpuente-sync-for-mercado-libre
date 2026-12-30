=== StockPuente Sync for Mercado Libre ===
Contributors: jamontes
Donate link: https://paypal.me/jamontes
Tags: mercadolibre, mercado libre, woocommerce, marketplace, stock
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.12
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Publish your WooCommerce products on Mercado Libre and keep stock in sync both ways. Free, with no subscriptions and no intermediary servers.

== Description ==

* Connects directly through your own Mercado Libre app (OAuth). Your credentials and tokens are stored in your WordPress site.
* Publishes simple products with an automatically suggested category and its required attributes.
* When you change the price, stock or images in WooCommerce, the listing is updated.
* When you sell on Mercado Libre, the stock is reduced in WooCommerce (and restored if the sale is cancelled).
* Optional price markup to cover the marketplace fee.
* Works with Mercado Libre's "User Products" model.

Countries: Colombia, Argentina, Mexico, Chile, Peru, Uruguay, Brazil and Ecuador.

The plugin's screens are currently in Spanish.

This is an independent project. It is not affiliated with or endorsed by Mercado Libre or WooCommerce. All trademarks belong to their respective owners.

== External services ==

This plugin connects your store to Mercado Libre, a third-party marketplace, to publish products and sync price, stock and images. It cannot work without this service. It uses the Mercado Libre API (https://api.mercadolibre.com) and the Mercado Libre authorization page for your country (for example, https://auth.mercadolibre.com.co).

What is sent and when. As with any request made by WordPress, your site address and WordPress version are also included.

* When you connect your account: the Client ID, Client Secret and redirect address of your own Mercado Libre app, plus the authorization code. After that, the Client ID, Client Secret and refresh token are sent periodically to renew the connection.
* When you ask for a category suggestion or analyze products in bulk: the product name, even if you do not publish the product afterwards.
* When you publish a product: name, description, price, currency, stock, condition, listing type, category, image addresses and attributes such as SKU, GTIN, brand and the product attributes requested by the category.
* When a synced product changes: price and stock, and the image addresses if the images changed.
* When you analyze products in bulk, or Mercado Libre reports a change in a listing: the listing IDs, to check their status.
* When you look for existing listings to link, or before publishing: your seller ID and product SKUs or listing IDs.

What is received. Mercado Libre notifies your site when an order or a listing changes, and the plugin then requests its details using the order or listing ID. Order details may include buyer data. The plugin only uses the order status, items and quantities to adjust stock, and stores the order ID and whether its stock was deducted or restored. It does not store buyer data.

The plugin author does not receive any of this data.

This service is provided by Mercado Libre. The links below are for Colombia; the terms of your country's site apply to you.

* [Terms of use](https://www.mercadolibre.com.co/ayuda/terminos-y-condiciones-de-uso_991)
* [Privacy policy](https://www.mercadolibre.com.co/privacidad/declaracion-privacidad)
* [Developer terms and conditions](https://developers.mercadolibre.com.ar/en_us/mercado-libre-developer-terms-and-conditions)

== Installation ==

1. Upload the plugin and activate it (WooCommerce and HTTPS are required).
2. Go to WooCommerce > Mercado Libre and follow the steps to create your app in the Mercado Libre DevCenter.
3. Paste the Client ID and Client Secret, save, and click "Conectar con Mercado Libre" (Connect).
4. In each product, check "Publicar y sincronizar en Mercado Libre" (Publish and sync) and choose the category.

== Changelog ==

= 0.2.12 =
* Fixed: unlinking a product with a pending sync could publish it again with the previous category.
* Products are never published if the sync checkbox is not checked.
* Unlinking an ended listing also clears its category, so it has to be chosen again.
* Warning when a category change could not be saved because the product was already published.
* The unlink button is easier to find and explains what it does.

= 0.2.11 =
* Listings are read with the new Mercado Libre bulk endpoint, because the previous one was retired. Fixes outdated statuses, the search for listings to link and the duplicate SKU check.

= 0.2.10 =
* Bulk publishing shows the current status of each listing (active, paused, under review or ended by Mercado Libre) and the reason when available.
* Listing statuses are shown in plain language in the product list and the product screen.

= 0.2.9 =
* Product attributes from WooCommerce are used automatically when their name matches an attribute requested by the Mercado Libre category.

= 0.2.8 =
* Security: the notifications URL now includes a secret key. Copy the new URL from WooCommerce > Mercado Libre into your Mercado Libre app.
* Sales made before the account was connected no longer change the stock, and processed orders are never deducted twice.
* The lost connection notice is only shown on the dashboard, plugins, product and WooCommerce screens.

= 0.2.7 =
* Bulk publishing analyzes products automatically when the page opens if there are saved filters.

= 0.2.6 =
* Bulk publishing remembers the last filters used (minimum price and categories).

= 0.2.5 =
* Titles are cut at the last whole word, based on the maximum length allowed by the Mercado Libre category.

= 0.2.4 =
* The "Name" attribute is filled with the product name when the Mercado Libre category asks for it.
* New setting for categories that are kits: their products are published with "Is kit: Yes".

= 0.2.3 =
* Bulk publishing: several WooCommerce categories can be included or excluded.

= 0.2.2 =
* Images under 500 px block publishing and are listed as missing requirements.
* Non-blocking warning for images under 1200 px, in the product screen and in bulk publishing.

= 0.2.1 =
* If Mercado Libre rejects a listing, the log stores the data sent and the full response.

= 0.2.0 =
* Bulk publishing with filters by minimum price and category.
* Category and attributes suggested by Mercado Libre, also in the product screen.
* The WooCommerce brand is sent as the brand attribute.
* If the product has no GTIN, this is declared when the category asks for it.
* Only required attributes block publishing.

= 0.1.0 =
* First version: OAuth connection, publishing of simple products, stock sync and linking of existing listings (by SKU or manually).
