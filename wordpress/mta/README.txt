META ERECTION — WordPress theme

Needs: WordPress 6.4+, WooCommerce, PHP 7.4+.
Payments: install "KOMOJU" and "WooCommerce PayPal Payments" plugins; they appear on the checkout page.

Where things come from
- Shop pieces  = WooCommerce products (title, price, images, description). Stock 1 per piece.
  · Tag "archive"  → shown in Archive
  · Out of stock   → shown as SOLD (happens by itself after a sale)
  · PNG images with a transparent background float with a shadow; JPG photos are shown as they are.
  · Description lines like "MATERIAL: Cotton 100%" become their own row in the info card.
- MTA page     = Posts. The newest post with a video is the film; posts with a featured image are photo posts.
- Contact / Policies = Pages with these slugs: contact, shipping, returns, privacy-policy, legal
- Shipping note in every info card = Appearance > Customize > MTA

Files
- functions.php  — reads WordPress data, serves the app, sends the bag to WooCommerce checkout
- index.php / page.php — layout for checkout and normal pages
- assets/pages.css — checkout styling
- app/ — the built shop, opening and "open on your phone" page (do not edit by hand; rebuilt from the design source)
