META ERECTION — WordPress theme

Needs: WordPress 6.4+, WooCommerce, PHP 7.4+.
Payments: install "KOMOJU" and "WooCommerce PayPal Payments" plugins; they appear on the checkout page.

Before launch
- Coming-soon mode is ON by default: visitors only see "Under construction". Logged-in staff see the real site.
- Appearance > Customize > MTA: turn it off to launch; set a passphrase to share https://your-domain/?mta_preview=passphrase

Studio (the shop owner's own admin)
- https://your-domain/studio/ : sales, products, orders, MTA posts, policy pages, shipping, launch switch.
- Give the owner a WordPress user with the role "Shop manager".
- Code: inc/studio.php (data) and app/studio.html (screen).

Selling abroad (inc/world.php)
- Prices are stored and charged in yen. The shop shows them in the visitor's currency, the checkout shows both.
- Optional: charge in the visitor's currency (/studio/ > settings > currency).
- Shipping by region from Tokyo, prepaid US import duty, exchange margin: /studio/ > settings.
- The checkout is English unless the browser is Japanese.

Where things come from
- Shop pieces  = WooCommerce products (title, price, images, description). Stock 1 per piece.
  · Tag "archive"  → shown in Archive
  · Out of stock   → shown as SOLD (happens by itself after a sale)
  · PNG images with a transparent background float with a shadow; JPG photos are shown as they are.
  · The description is free text and is shown in the info card exactly as typed
- MTA page     = Posts. The newest post with a video is the film; posts with a featured image are photo posts.
- Contact / Policies = Pages with these slugs: contact, shipping, returns, privacy-policy, legal
- Shipping note in every info card = Appearance > Customize > MTA

Files
- functions.php  — reads WordPress data, serves the app, sends the bag to WooCommerce checkout
- index.php / page.php — layout for checkout and normal pages
- assets/pages.css — checkout styling
- app/ — the built shop, opening, "open on your phone" and "under construction" pages (do not edit by hand; rebuilt from the design source)
