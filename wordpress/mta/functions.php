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
 *
 * What the shop owner edits in WordPress (no code):
 * - Products (WooCommerce): title, price, images, description. Stock 1 = one-of-one.
 *   Tag "archive" = shown in Archive. Out of stock = shown as SOLD.
 * - Posts: the MTA page. A post with a video = the film at the top; posts with a featured image = photo posts.
 * - Pages: contact, shipping, returns, privacy-policy, legal.
 * - Appearance > Customize > MTA: shipping note shown in every product's info.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MTA_VERSION', '1.0.0' );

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
} );

/* ---------- helpers ---------- */

/** HTML to plain text with line breaks kept. */
function mta_text( $html ) {
	$html = preg_replace( '/<br\s*\/?>/i', "\n", (string) $html );
	$html = preg_replace( '/<\/(p|div|h[1-6]|li)>/i', "\n\n", $html );
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	$text = preg_replace( "/[ \t]+\n/", "\n", $text );
	$text = preg_replace( "/\n{3,}/", "\n\n", $text );
	return trim( $text );
}

/** One image: large + thumbnail URL. PNG counts as a cut-out (floats with a shadow). */
function mta_img( $attachment_id ) {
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

/**
 * Product description → info rows.
 * A paragraph that starts with "LABEL:" (capital letters) becomes its own row, e.g.
 *   MATERIAL: Cotton 100%
 *   SIZE: Shoulder 50 / Chest 60 / Length 70
 * Everything else goes into DESCRIPTION.
 */
function mta_info_rows( $html ) {
	$rows  = array();
	$plain = array();
	foreach ( preg_split( "/\n\s*\n/", mta_text( $html ) ) as $block ) {
		$block = trim( $block );
		if ( '' === $block ) {
			continue;
		}
		if ( preg_match( '/^([A-Z][A-Z0-9 &\/\-]{1,24}):\s*(.+)$/s', $block, $m ) ) {
			$rows[] = array( 'label' => trim( $m[1] ), 'body' => trim( $m[2] ) );
		} else {
			$plain[] = $block;
		}
	}
	if ( $plain ) {
		array_unshift( $rows, array( 'label' => 'DESCRIPTION', 'body' => implode( "\n\n", $plain ) ) );
	}
	return $rows;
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
			'info'    => mta_info_rows( $p->get_description() ),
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

/** MTA page: newest post with a video = the film; posts with a featured image = photo posts. */
function mta_posts() {
	$film  = null;
	$posts = array();
	$q     = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 40 ) );
	foreach ( $q as $post ) {
		$text = mta_text( strip_shortcodes( preg_replace( '/<video[\s\S]*?<\/video>|<!-- wp:video[\s\S]*?<!-- \/wp:video -->/i', '', $post->post_content ) ) );
		if ( ! $film ) {
			$videos = get_attached_media( 'video', $post->ID );
			$src    = $videos ? wp_get_attachment_url( reset( $videos )->ID ) : '';
			if ( ! $src && preg_match( '/<video[^>]+src="([^"]+)"/i', $post->post_content, $m ) ) {
				$src = $m[1];
			}
			if ( $src ) {
				$film = array( 'src' => $src, 'text' => $text );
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
		if ( $page && 'publish' === $page->post_status ) {
			$policies[] = array(
				'title' => html_entity_decode( get_the_title( $page ), ENT_QUOTES, 'UTF-8' ),
				'body'  => mta_text( apply_filters( 'the_content', $page->post_content ) ),
			);
		}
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
		'shipping' => (string) get_theme_mod( 'mta_shipping', '' ),
		'country'  => mta_country(),
		'cartUrl'  => add_query_arg( 'mta_cart', '', home_url( '/' ) ),
	);
}

/* ---------- output the app pages ---------- */

function mta_render( $which ) {
	$files = array( 'opening' => 'opening.html', 'shop' => 'shop.html', 'gate' => 'gate.html' );
	$html  = file_get_contents( get_template_directory() . '/app/' . $files[ $which ] );
	$json  = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;

	$inject = '<base href="' . esc_url( get_template_directory_uri() . '/app/' ) . '">';
	if ( 'opening' === $which ) {
		$inject .= '<script>window.MTA_SHOP_URL=' . wp_json_encode( add_query_arg( 'mta', 'shop', home_url( '/' ) ), $json )
			. ';window.MTA_GATE_URL=' . wp_json_encode( add_query_arg( 'mta', 'gate', home_url( '/' ) ), $json ) . ';</script>';
	} elseif ( 'shop' === $which ) {
		$inject .= '<script>window.MTA_DATA=' . wp_json_encode( mta_data(), $json ) . ';</script>';
	} else {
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
