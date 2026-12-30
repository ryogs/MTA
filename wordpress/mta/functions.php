<?php
/**
 * META ERECTION theme.
 *
 * How it works
 * - The home page is the opening animation (app/opening.html). It loads the shop (app/shop.html) in a frame.
 * - The shop gets its data from WordPress in one go: window.MTA_DATA (products, categories, MTA posts, pages).
 * - "Go to checkout" sends the bag to /?mta_cart=ID,ID — this fills the WooCommerce cart and opens the
 *   WooCommerce checkout page, where KOMOJU and PayPal take the payment.
 * - Computers see app/gate.html ("Open on your phone").
 * - Coming-soon mode (on by default): visitors only see app/soon.html.
 *
 * - The shop owner works in /studio/ (inc/studio.php + app/studio.html).
 *
 * The same data can also be edited in the normal WordPress admin:
 * - Products (WooCommerce): title, price, images, description. Stock 1 = one-of-one.
 *   Tag "archive" = shown in Archive. Out of stock = shown as SOLD.
 * - Posts: the MTA page. A post with a video = the film at the top; posts with a featured image = photo posts.
 * - Pages: contact, shipping, returns, privacy-policy, legal.
 * - Appearance > Customize > MTA: shipping note shown in every product's info,
 *   coming-soon mode on/off, and the passphrase for the preview link.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MTA_VERSION', '1.3.7' );

require get_template_directory() . '/inc/trim.php';
require get_template_directory() . '/inc/world.php';
require get_template_directory() . '/inc/studio.php';
require get_template_directory() . '/inc/shopinfo.php';

/* ---------- theme setup ---------- */

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'woocommerce' );
} );

/* Styles for the WooCommerce pages (checkout, order received) and other normal pages. */
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'mta-fonts', 'https://fonts.googleapis.com/css2?family=Geist:wght@300;400;500;600&display=swap', array(), null );
	wp_enqueue_style( 'mta-pages', get_template_directory_uri() . '/assets/pages.css', array(), MTA_VERSION );
} );

/* Appearance > Customize > MTA */
add_action( 'customize_register', function ( $c ) {
	$c->add_section( 'mta', array( 'title' => 'MTA', 'priority' => 30 ) );
	$c->add_setting( 'mta_shipping', array( 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ) );
	$c->add_control( 'mta_shipping', array(
		'section'     => 'mta',
		'label'       => 'Shipping note (shown in every product\'s info)',
		'description' => '例：国内送料 ¥000 / ご注文から3営業日以内に発送',
		'type'        => 'textarea',
	) );
	$c->add_setting( 'mta_soon', array( 'default' => true, 'sanitize_callback' => 'wp_validate_boolean' ) );
	$c->add_control( 'mta_soon', array(
		'section'     => 'mta',
		'label'       => '公開前モード（Under construction だけを表示）',
		'description' => 'ONの間、ログインしていない人には Under construction のページだけが出ます。公開するときはチェックを外して「公開」を押します。',
		'type'        => 'checkbox',
	) );
	$c->add_setting( 'mta_preview', array( 'default' => '', 'sanitize_callback' => 'sanitize_key' ) );
	$c->add_control( 'mta_preview', array(
		'section'     => 'mta',
		'label'       => '確認用の合言葉（半角英数字）',
		'description' => 'クライアントや決済審査の担当者に見せるときのリンク：https://あなたのドメイン/?mta_preview=合言葉　空欄ならリンクは無効です。',
		'type'        => 'text',
	) );
} );

/* ---------- helpers ---------- */

/** HTML to plain text with line breaks kept. */
function mta_text( $html ) {
	$html = preg_replace( '/<br\s*\/?>\n?/i', "\n", (string) $html );
	$html = preg_replace( '/<\/(p|div|h[1-6]|li)>/i', "\n\n", $html );
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	$text = preg_replace( "/[ \t]+\n/", "\n", $text );
	$text = preg_replace( "/\n{3,}/", "\n\n", $text );
	return trim( $text );
}

/** One image: large + thumbnail URL. PNG counts as a cut-out (floats with a shadow). */
function mta_img( $attachment_id ) {
	mta_trim_later( $attachment_id );
	$src = wp_get_attachment_image_url( $attachment_id, 'large' );
	if ( ! $src ) {
		return null;
	}
	$thumb = wp_get_attachment_image_url( $attachment_id, 'medium_large' );
	return array(
		'src'   => $src,
		'thumb' => $thumb ? $thumb : $src,
		'cut'   => 'image/png' === get_post_mime_type( $attachment_id ),
	);
}

function mta_is_archive( $product_id ) {
	return has_term( 'archive', 'product_tag', $product_id ) || has_term( 'archive', 'product_cat', $product_id );
}

/** Category shown in the shop: the first category that is not "Uncategorized" / "Archive". */
function mta_cat( $product_id ) {
	$terms = get_the_terms( $product_id, 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	foreach ( $terms as $t ) {
		if ( in_array( $t->slug, array( 'uncategorized', 'archive' ), true ) ) {
			continue;
		}
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $t->name ) : strtoupper( $t->name );
	}
	return '';
}

/* ---------- data for the shop ---------- */

function mta_products() {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	$now  = array();
	$arch = array();
	$list = wc_get_products( array(
		'status'  => 'publish',
		'limit'   => -1,
		'orderby' => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
	) );
	foreach ( $list as $p ) {
		$id   = $p->get_id();
		$imgs = array();
		foreach ( array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() ) as $aid ) {
			if ( $aid && ( $img = mta_img( $aid ) ) ) {
				$imgs[] = $img;
			}
		}
		$item = array(
			'id'      => 'P' . $id,
			'wid'     => $id,
			'name'    => html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ),
			'price'   => (int) round( (float) $p->get_price() ),
			'cat'     => mta_cat( $id ),
			'size'    => '',
			'imgs'    => $imgs,
			'info'    => mta_text( $p->get_description() ), // free text, shown as it was typed
			'sold'    => ! $p->is_in_stock(),
			'archive' => mta_is_archive( $id ),
		);
		if ( $item['archive'] ) {
			$item['_t'] = (int) get_post_modified_time( 'U', true, $id );
			$arch[]     = $item;
		} else {
			$now[] = $item;
		}
	}
	// Archive: the piece that went into the archive most recently comes first.
	usort( $arch, function ( $a, $b ) {
		return $b['_t'] - $a['_t'];
	} );
	foreach ( $arch as &$a ) {
		unset( $a['_t'] );
	}
	return array_merge( $now, $arch );
}

/** URL of the video in a post, or ''. */
function mta_post_video( $post ) {
	if ( preg_match( '/<video[^>]+src="([^"]+)"/i', $post->post_content, $m ) ) {
		return $m[1];
	}
	$videos = get_attached_media( 'video', $post->ID );
	return $videos ? (string) wp_get_attachment_url( reset( $videos )->ID ) : '';
}

/** Text of a post without the video. */
function mta_post_text( $post ) {
	return mta_text( strip_shortcodes( preg_replace( '/<!-- wp:video[\s\S]*?<!-- \/wp:video -->|<video[\s\S]*?<\/video>/i', '', $post->post_content ) ) );
}

/** MTA page: newest post with a video = the film; posts with a featured image = photo posts. */
function mta_posts() {
	$film  = null;
	$posts = array();
	$q     = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 40 ) );
	foreach ( $q as $post ) {
		if ( ! $film ) {
			$src = mta_post_video( $post );
			if ( $src ) {
				$film = array( 'src' => $src, 'text' => mta_post_text( $post ) );
				continue;
			}
		}
		$thumb = get_post_thumbnail_id( $post->ID );
		if ( $thumb && ( $url = wp_get_attachment_image_url( $thumb, 'large' ) ) ) {
			$posts[] = array(
				'src'   => $url,
				'alt'   => get_the_title( $post ),
				'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			);
		}
	}
	return array( 'film' => $film, 'posts' => $posts );
}

function mta_page_text( $slug ) {
	$page = get_page_by_path( $slug );
	return $page ? mta_text( apply_filters( 'the_content', $page->post_content ) ) : null;
}

function mta_pages() {
	$policies = array();
	foreach ( array( 'shipping', 'returns', 'privacy-policy', 'legal' ) as $slug ) {
		$page = get_page_by_path( $slug );
		$body = $page && 'publish' === $page->post_status ? mta_text( apply_filters( 'the_content', $page->post_content ) ) : '';
		if ( 'shipping' === $slug && '' === $body ) {
			$body = MTA_SHIP_POLICY; // until the owner writes their own
		} elseif ( ! $page || 'publish' !== $page->post_status ) {
			continue;
		}
		$policies[] = array(
			'slug'  => $slug, // the shop adds the list of shipping prices under "shipping"
			'title' => $page ? html_entity_decode( get_the_title( $page ), ENT_QUOTES, 'UTF-8' ) : 'Shipping',
			'body'  => $body,
		);
	}
	return array( 'contact' => mta_page_text( 'contact' ), 'policies' => $policies );
}

/** Visitor's country, when the server knows it (Cloudflare, or WooCommerce geolocation). */
function mta_country() {
	if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) );
	}
	if ( class_exists( 'WC_Geolocation' ) ) {
		$geo = WC_Geolocation::geolocate_ip( '', false, false );
		if ( ! empty( $geo['country'] ) ) {
			return $geo['country'];
		}
	}
	return '';
}

function mta_data() {
	$products = mta_products();
	$cats     = array();
	foreach ( $products as $p ) {
		if ( ! $p['archive'] && $p['cat'] && ! in_array( $p['cat'], $cats, true ) ) {
			$cats[] = $p['cat'];
		}
	}
	$mta = mta_posts();
	return array(
		'live'     => true,
		'products' => $products,
		'cats'     => $cats,
		'film'     => $mta['film'],
		'posts'    => $mta['posts'],
		'pages'    => mta_pages(),
		'shipping' => trim( (string) get_theme_mod( 'mta_shipping', '' ) ) ? trim( (string) get_theme_mod( 'mta_shipping', '' ) ) : MTA_SHIP_NOTE,
		'ship'     => mta_ship_public(),
		'fx'       => mta_fx_rates(),
		'country'  => mta_country(),
		'cartUrl'  => home_url( '/?mta_cart=' ),
	);
}

/* ---------- coming-soon mode ---------- */

function mta_soon_on() {
	return (bool) get_theme_mod( 'mta_soon', true );
}

/** Logged-in shop staff, or someone who opened the preview link. */
function mta_can_preview() {
	if ( current_user_can( 'edit_posts' ) ) {
		return true;
	}
	$key = (string) get_theme_mod( 'mta_preview', '' );
	if ( '' === $key ) {
		return false;
	}
	$token = hash_hmac( 'sha256', $key, wp_salt() );
	if ( isset( $_GET['mta_preview'] ) && hash_equals( $key, sanitize_key( wp_unslash( $_GET['mta_preview'] ) ) ) ) {
		setcookie( 'mta_preview', $token, time() + 14 * 86400, '/', '', is_ssl(), true );
		$_COOKIE['mta_preview'] = $token;
		return true;
	}
	return isset( $_COOKIE['mta_preview'] ) && hash_equals( $token, (string) $_COOKIE['mta_preview'] );
}

/* Runs before everything else, so no shop, product or checkout page leaks while the mode is on. */
add_action( 'template_redirect', function () {
	if ( ! mta_soon_on() || is_robots() || is_favicon() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // keep cache plugins from mixing up the two versions of the site
	}
	nocache_headers();
	if ( ! mta_can_preview() ) {
		mta_render( 'soon' );
	}
}, 0 );

/* Visitors never need the list of WordPress users (it would show login names). */
add_filter( 'rest_pre_dispatch', function ( $result, $server, $request ) {
	if ( null === $result && preg_match( '#^/wp/v2/users#', $request->get_route() ) && ! is_user_logged_in() ) {
		return new WP_Error( 'mta_users', 'Not available', array( 'status' => 401 ) );
	}
	return $result;
}, 9, 3 );

/* The public data addresses of WordPress / WooCommerce stay closed too. Payment notifications use other addresses. */
add_filter( 'rest_pre_dispatch', function ( $result, $server, $request ) {
	if ( null === $result && mta_soon_on() && preg_match( '#^/(wc/store|wp/v2/(posts|pages|media|product|search|users))#', $request->get_route() ) ) {
		$user = wp_validate_auth_cookie( '', 'logged_in' ); // staff placing a test order
		if ( ! mta_can_preview() && ! ( $user && user_can( $user, 'edit_posts' ) ) ) {
			return new WP_Error( 'mta_soon', 'Coming soon', array( 'status' => 403 ) );
		}
	}
	return $result;
}, 10, 3 );

add_action( 'admin_notices', function () {
	if ( mta_soon_on() ) {
		echo '<div class="notice notice-warning"><p>MTA：公開前モードがONです。お客さんには Under construction のページだけが表示されています（外観 → カスタマイズ → MTA で切り替え）。</p></div>';
	}
} );

/* ---------- output the app pages ---------- */

function mta_render( $which ) {
	$files = array( 'opening' => 'opening.html', 'shop' => 'shop.html', 'gate' => 'gate.html', 'soon' => 'soon.html' );
	$html  = file_get_contents( get_template_directory() . '/app/' . $files[ $which ] );
	$json  = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;

	$inject = '<base href="' . esc_url( get_template_directory_uri() . '/app/' ) . '">';
	if ( 'opening' === $which ) {
		$inject .= '<script>window.MTA_SHOP_URL=' . wp_json_encode( add_query_arg( 'mta', 'shop', home_url( '/' ) ), $json )
			. ';window.MTA_GATE_URL=' . wp_json_encode( add_query_arg( 'mta', 'gate', home_url( '/' ) ), $json ) . ';</script>';
	} elseif ( 'shop' === $which ) {
		$inject .= '<script>window.MTA_DATA=' . wp_json_encode( mta_data(), $json ) . ';</script>';
	} elseif ( 'gate' === $which ) {
		$inject .= '<script>window.MTA_HOME=' . wp_json_encode( home_url( '/' ), $json ) . ';</script>';
	}
	$html = preg_replace( '/<meta charset="utf-8">/i', '<meta charset="utf-8">' . $inject, $html, 1 );

	nocache_headers(); // stock changes; always show the current state
	header( 'Content-Type: text/html; charset=utf-8' );
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- our own file + JSON encoded data
	exit;
}

add_action( 'template_redirect', function () {
	// Bag → WooCommerce cart → checkout
	if ( isset( $_GET['mta_cart'] ) && function_exists( 'WC' ) && WC()->cart ) {
		$ids = array_unique( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['mta_cart'] ) ) ) ) ) );
		WC()->cart->empty_cart();
		mta_checkout_prepare();
		foreach ( array_slice( $ids, 0, 50 ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product && $product->is_purchasable() && $product->is_in_stock() ) {
				WC()->cart->add_to_cart( $id, 1 );
			}
		}
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}
	if ( isset( $_GET['mta'] ) ) {
		$which = sanitize_key( wp_unslash( $_GET['mta'] ) );
		if ( in_array( $which, array( 'shop', 'gate' ), true ) ) {
			mta_render( $which );
		}
	}
	if ( is_front_page() && ! is_paged() ) {
		mta_render( 'opening' );
	}
	// WooCommerce's own shop / product / cart pages are not used: send them to the home page.
	if ( function_exists( 'is_shop' ) && ( is_shop() || is_product() || is_product_category() || is_product_tag() || is_cart() ) ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
} );

/* One-of-one: never more than 1 of a piece in the cart. */
add_filter( 'woocommerce_add_to_cart_validation', function ( $ok, $product_id ) {
	if ( function_exists( 'WC' ) && WC()->cart ) {
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( (int) $line['product_id'] === (int) $product_id ) {
				return false;
			}
		}
	}
	return $ok;
}, 10, 2 );
add_filter( 'woocommerce_is_sold_individually', '__return_true' );

/* After an order, "Continue shopping" goes back to the shop. */
add_filter( 'woocommerce_return_to_shop_redirect', function () {
	return home_url( '/' );
} );
