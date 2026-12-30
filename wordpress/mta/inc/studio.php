<?php
/**
 * STUDIO — the shop owner's own admin page at /studio/
 *
 * The page itself is app/studio.html. It talks to the REST routes below (/wp-json/mta/v1/…).
 * Who can use it: users who can manage WooCommerce (role "Shop manager" or "Administrator").
 * Everything is stored in normal WordPress / WooCommerce data, so the standard admin keeps working too.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const MTA_STUDIO_PATH = 'studio';

function mta_studio_url() {
	return get_option( 'permalink_structure' ) ? home_url( '/' . MTA_STUDIO_PATH . '/' ) : add_query_arg( 'mta', MTA_STUDIO_PATH, home_url( '/' ) );
}

function mta_is_studio_request() {
	if ( isset( $_GET['mta'] ) && MTA_STUDIO_PATH === $_GET['mta'] ) {
		return true;
	}
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	return trim( $home . '/' . MTA_STUDIO_PATH, '/' ) === $path;
}

/* Before the coming-soon gate (priority 0), so the owner can always log in. */
add_action( 'template_redirect', function () {
	if ( ! mta_is_studio_request() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	$ok   = current_user_can( 'manage_woocommerce' );
	$user = wp_get_current_user();
	$boot = array(
		'api'      => esc_url_raw( rest_url( 'mta/v1/' ) ),
		'ok'       => $ok,
		'loggedIn' => is_user_logged_in(),
		'woo'      => class_exists( 'WooCommerce' ),
		'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
		'name'     => $ok ? $user->display_name : '',
		'admin'    => current_user_can( 'manage_options' ) ? admin_url() : '',
		'lost'     => wp_lostpassword_url( mta_studio_url() ),
		'home'     => home_url( '/' ),
		'maxUpload' => wp_max_upload_size(),
	);
	$html   = file_get_contents( get_template_directory() . '/app/studio.html' );
	$inject = '<base href="' . esc_url( get_template_directory_uri() . '/app/' ) . '"><script>window.STUDIO=' . wp_json_encode( $boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ';</script>';
	$at     = '<meta charset="utf-8">';
	$html   = str_replace( $at, $at . $inject, $html );
	status_header( 200 );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'X-Robots-Tag: noindex' );
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- our own file + JSON encoded data
	exit;
}, -10 );

/* Stop WordPress from "correcting" /studio to some page with a similar name. */
add_filter( 'redirect_canonical', function ( $url ) {
	return mta_is_studio_request() ? false : $url;
} );

/* A shop manager who logs in on the normal WordPress screen lands in the studio. */
add_filter( 'login_redirect', function ( $to, $requested, $user ) {
	if ( $user instanceof WP_User && $user->has_cap( 'manage_woocommerce' ) && ! $user->has_cap( 'manage_options' ) ) {
		return mta_studio_url();
	}
	return $to;
}, 10, 3 );

/* ---------- routes ---------- */

add_action( 'rest_api_init', function () {
	$can   = function () {
		return current_user_can( 'manage_woocommerce' ) && class_exists( 'WooCommerce' );
	};
	$route = function ( $path, $method, $fn, $perm = null ) use ( $can ) {
		register_rest_route( 'mta/v1', $path, array( 'methods' => $method, 'callback' => $fn, 'permission_callback' => $perm ? $perm : $can ) );
	};
	$route( '/login', 'POST', 'mta_st_login', '__return_true' );
	$route( '/logout', 'POST', 'mta_st_logout', 'is_user_logged_in' );
	$route( '/stats', 'GET', 'mta_st_stats' );
	$route( '/products', 'GET', 'mta_st_products' );
	$route( '/products', 'POST', 'mta_st_product_save' );
	$route( '/products/sort', 'POST', 'mta_st_product_sort' );
	$route( '/products/(?P<id>\d+)', 'GET', 'mta_st_product_get' );
	$route( '/products/(?P<id>\d+)', 'POST', 'mta_st_product_save' );
	$route( '/products/(?P<id>\d+)/(?P<do>trash|restore|delete)', 'POST', 'mta_st_product_do' );
	$route( '/media', 'POST', 'mta_st_media' );
	$route( '/orders', 'GET', 'mta_st_orders' );
	$route( '/orders/csv', 'GET', 'mta_st_orders_csv' );
	$route( '/orders/(?P<id>\d+)', 'GET', 'mta_st_order_get' );
	$route( '/orders/(?P<id>\d+)/(?P<do>ship|paid|cancel|refund|note|tracking)', 'POST', 'mta_st_order_do' );
	$route( '/customers', 'GET', 'mta_st_customers' );
	$route( '/posts', 'GET', 'mta_st_posts' );
	$route( '/posts', 'POST', 'mta_st_post_save' );
	$route( '/posts/(?P<id>\d+)', 'POST', 'mta_st_post_save' );
	$route( '/posts/(?P<id>\d+)/delete', 'POST', 'mta_st_post_delete' );
	$route( '/pages', 'GET', 'mta_st_pages' );
	$route( '/info', 'GET', 'mta_st_info' );
	$route( '/info', 'POST', 'mta_st_info_save' );
	$route( '/pages/(?P<slug>[a-z\-]+)', 'POST', 'mta_st_page_save' );
	$route( '/settings', 'GET', 'mta_st_settings' );
	$route( '/settings', 'POST', 'mta_st_settings_save' );
} );

function mta_st_err( $msg, $status = 400 ) {
	return new WP_Error( 'mta_studio', $msg, array( 'status' => $status ) );
}

/* ---------- login ---------- */

function mta_st_login( WP_REST_Request $r ) {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
	$key = 'mta_try_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 8 ) {
		return mta_st_err( '失敗が続いたため、15分ほど待ってからもう一度お試しください。', 429 );
	}
	$user = wp_signon( array(
		'user_login'    => (string) $r['user'],
		'user_password' => (string) $r['pass'],
		'remember'      => true,
	), is_ssl() );
	if ( is_wp_error( $user ) ) {
		set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );
		return mta_st_err( 'ユーザー名かパスワードが違います。', 403 );
	}
	delete_transient( $key );
	if ( ! $user->has_cap( 'manage_woocommerce' ) ) {
		wp_logout();
		return mta_st_err( 'このユーザーにはショップを管理する権限がありません。', 403 );
	}
	return array( 'ok' => true );
}

function mta_st_logout() {
	wp_logout();
	return array( 'ok' => true );
}

/* ---------- sales ---------- */

function mta_st_stats( WP_REST_Request $r ) {
	$range = in_array( $r['range'], array( '7', '30', '365' ), true ) ? (int) $r['range'] : 30;
	$tz    = wp_timezone();
	$today = new DateTimeImmutable( 'today', $tz );
	$month = 365 === $range;
	$start = $month ? $today->modify( 'first day of this month' )->modify( '-11 months' ) : $today->modify( '-' . ( $range - 1 ) . ' days' );
	$prev  = $month ? $start->modify( '-12 months' ) : $start->modify( '-' . $range . ' days' );
	$bars  = array();
	for ( $d = $start; $d <= $today; $d = $d->modify( $month ? '+1 month' : '+1 day' ) ) {
		$bars[ $d->format( $month ? 'Y-m' : 'Y-m-d' ) ] = array( 'label' => $d->format( $month ? 'n月' : 'n/j' ), 'total' => 0, 'count' => 0 );
	}
	$sum      = array( 'total' => 0, 'count' => 0, 'refund' => 0 );
	$before   = 0;
	$todaySum = 0;
	$methods  = array();
	$orders   = wc_get_orders( array(
		'limit'        => -1,
		'type'         => 'shop_order',
		'status'       => array( 'processing', 'completed', 'refunded' ),
		'date_created' => '>=' . $prev->modify( '-31 days' )->getTimestamp(),
	) );
	foreach ( $orders as $o ) {
		$paid = $o->get_date_paid() ? $o->get_date_paid() : $o->get_date_created();
		$when = ( new DateTimeImmutable( '@' . $paid->getTimestamp() ) )->setTimezone( $tz );
		$net  = mta_order_yen( $o, (float) $o->get_total() - (float) $o->get_total_refunded() );
		if ( $when < $prev ) {
			continue;
		}
		if ( $when < $start ) {
			$before += $net;
			continue;
		}
		$sum['refund'] += mta_order_yen( $o, $o->get_total_refunded() );
		if ( $when >= $today ) {
			$todaySum += $net;
		}
		if ( $net <= 0 ) {
			continue;
		}
		$k = $when->format( $month ? 'Y-m' : 'Y-m-d' );
		if ( isset( $bars[ $k ] ) ) {
			$bars[ $k ]['total'] += $net;
			$bars[ $k ]['count']++;
		}
		$sum['total'] += $net;
		$sum['count']++;
		$m             = $o->get_payment_method_title() ? $o->get_payment_method_title() : 'その他';
		$methods[ $m ] = ( isset( $methods[ $m ] ) ? $methods[ $m ] : 0 ) + $net;
	}
	arsort( $methods );
	$pay = array();
	foreach ( $methods as $m => $v ) {
		$pay[] = array( 'name' => $m, 'total' => $v );
	}
	$p      = mta_st_products();
	$counts = array( 'on' => 0, 'sold' => 0, 'archive' => 0, 'draft' => 0 );
	foreach ( $p['items'] as $i ) {
		if ( isset( $counts[ $i['state'] ] ) ) {
			$counts[ $i['state'] ]++;
		}
	}
	return array(
		'bars'    => array_values( $bars ),
		'sum'     => $sum,
		'before'  => $before,
		'today'   => $todaySum,
		'methods' => $pay,
		'counts'  => $counts,
		'todo'    => mta_st_todo(),
		'soon'    => mta_soon_on(),
		'recent'  => array_map( 'mta_st_order_row', wc_get_orders( array( 'limit' => 5, 'type' => 'shop_order', 'status' => mta_st_shown_statuses(), 'orderby' => 'date', 'order' => 'DESC' ) ) ),
	);
}

function mta_st_todo() {
	return (int) wc_orders_count( 'processing' );
}

/* ---------- products ---------- */

function mta_st_state( $p ) {
	if ( 'trash' === $p->get_status() ) {
		return 'trash';
	}
	if ( 'publish' !== $p->get_status() ) {
		return 'draft';
	}
	if ( mta_is_archive( $p->get_id() ) ) {
		return 'archive';
	}
	return $p->is_in_stock() ? 'on' : 'sold';
}

function mta_st_product_row( $p ) {
	return array(
		'id'    => $p->get_id(),
		'name'  => html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ),
		'price' => (float) $p->get_price(),
		'thumb' => $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'medium' ) : '',
		'state' => mta_st_state( $p ),
		'sold'  => ! $p->is_in_stock(),
		'cat'   => mta_cat( $p->get_id() ),
	);
}

function mta_st_products() {
	$list = wc_get_products( array(
		'status'  => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
		'limit'   => -1,
		'orderby' => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
	) );
	$cats = array();
	foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) as $t ) {
		if ( ! in_array( $t->slug, array( 'uncategorized', 'archive' ), true ) ) {
			$cats[] = html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' );
		}
	}
	$note = trim( (string) get_theme_mod( 'mta_shipping', '' ) );
	return array( 'items' => array_map( 'mta_st_product_row', $list ), 'cats' => $cats, 'ship' => $note ? $note : MTA_SHIP_NOTE );
}

function mta_st_product_get( WP_REST_Request $r ) {
	$p = wc_get_product( (int) $r['id'] );
	if ( ! $p ) {
		return mta_st_err( '商品が見つかりません。', 404 );
	}
	$row         = mta_st_product_row( $p );
	$row['info'] = mta_text( $p->get_description() );
	$row['imgs'] = array();
	foreach ( array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() ) as $id ) {
		$src = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
		if ( $src ) {
			$row['imgs'][] = array( 'id' => (int) $id, 'src' => $src );
		}
	}
	$row['archive'] = mta_is_archive( $p->get_id() );
	$row['draft']   = 'publish' !== $p->get_status();
	return $row;
}

/** Plain text from the form → safe HTML paragraphs. mta_text() turns it back into the same text. */
function mta_st_html( $text ) {
	$text = trim( str_replace( "\r\n", "\n", (string) $text ) );
	return '' === $text ? '' : wpautop( esc_html( $text ) );
}

function mta_st_product_save( WP_REST_Request $r ) {
	$id = (int) $r['id'];
	$p  = $id ? wc_get_product( $id ) : new WC_Product_Simple();
	if ( ! $p ) {
		return mta_st_err( '商品が見つかりません。', 404 );
	}
	$name  = sanitize_text_field( (string) $r['name'] );
	$price = preg_replace( '/[^\d]/', '', function_exists( 'mb_convert_kana' ) ? mb_convert_kana( (string) $r['price'], 'n' ) : (string) $r['price'] );
	$draft = (bool) $r['draft'];
	$imgs  = array_values( array_filter( array_map( 'absint', (array) $r['imgs'] ), 'wp_attachment_is_image' ) );
	if ( '' === $name ) {
		return mta_st_err( 'タイトルを入れてください。' );
	}
	if ( ! $draft && ( '' === $price || ! $imgs ) ) {
		return mta_st_err( '公開するには、写真と値段が必要です。途中なら「下書き」で保存できます。' );
	}
	$p->set_name( $name );
	$p->set_description( mta_st_html( $r['info'] ) );
	$p->set_regular_price( $price );
	$p->set_sale_price( '' );
	$p->set_status( $draft ? 'draft' : 'publish' );
	$p->set_catalog_visibility( 'visible' );
	$p->set_manage_stock( true );
	$p->set_backorders( 'no' );
	$p->set_sold_individually( true );
	$sold = (bool) $r['sold'];
	if ( ! $id || $sold === $p->is_in_stock() || null === $p->get_stock_quantity() ) {
		$p->set_stock_quantity( $sold ? 0 : 1 );
		$p->set_stock_status( $sold ? 'outofstock' : 'instock' );
	}
	$p->set_image_id( $imgs ? $imgs[0] : 0 );
	$p->set_gallery_image_ids( array_slice( $imgs, 1 ) );
	$cat    = sanitize_text_field( (string) $r['cat'] );
	$cat_id = 0;
	if ( '' !== $cat ) {
		$term   = term_exists( $cat, 'product_cat' );
		$term   = $term ? $term : wp_insert_term( $cat, 'product_cat' );
		$cat_id = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
	}
	$p->set_category_ids( $cat_id ? array( $cat_id ) : array() );
	if ( ! $id ) {
		$p->set_menu_order( 0 );
	}
	$id = $p->save();
	if ( ! $id ) {
		return mta_st_err( '保存できませんでした。もう一度お試しください。', 500 );
	}
	if ( $r['archive'] ) {
		wp_set_object_terms( $id, 'archive', 'product_tag', true );
	} else {
		foreach ( array( 'product_tag', 'product_cat' ) as $tax ) {
			if ( has_term( 'archive', $tax, $id ) ) {
				wp_remove_object_terms( $id, 'archive', $tax );
			}
		}
	}
	return mta_st_product_get( mta_st_req( $id ) );
}

function mta_st_req( $id ) {
	$r       = new WP_REST_Request();
	$r['id'] = $id;
	return $r;
}

function mta_st_product_do( WP_REST_Request $r ) {
	$id = (int) $r['id'];
	if ( 'product' !== get_post_type( $id ) ) {
		return mta_st_err( '商品が見つかりません。', 404 );
	}
	if ( 'trash' === $r['do'] ) {
		$ok = wp_trash_post( $id );
	} elseif ( 'restore' === $r['do'] ) {
		$ok = wp_untrash_post( $id ); // comes back as a draft
	} elseif ( 'trash' === get_post_status( $id ) ) {
		$ok = wc_get_product( $id )->delete( true );
	} else {
		return mta_st_err( '完全に消せるのは、ゴミ箱に入っている商品だけです。' );
	}
	wc_delete_product_transients( $id );
	return $ok ? array( 'ok' => true ) : mta_st_err( '処理できませんでした。', 500 );
}

// The order in the shop. Only menu_order is touched, so the "last changed" date
// (used to sort the archive) stays as it is and long lists save quickly.
function mta_st_product_sort( WP_REST_Request $r ) {
	global $wpdb;
	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $r['ids'] ) ) ) );
	if ( ! $ids ) {
		return mta_st_err( '順番を保存できませんでした。もう一度お試しください。' );
	}
	foreach ( $ids as $i => $id ) {
		$post = get_post( $id );
		if ( ! $post || 'product' !== $post->post_type || (int) $post->menu_order === $i + 1 ) {
			continue;
		}
		if ( false === $wpdb->update( $wpdb->posts, array( 'menu_order' => $i + 1 ), array( 'ID' => $id ), array( '%d' ), array( '%d' ) ) ) {
			return mta_st_err( '順番を保存できませんでした。もう一度お試しください。', 500 );
		}
		clean_post_cache( $id );
	}
	do_action( 'woocommerce_after_product_ordering', $ids[0], array() );
	return array( 'ok' => true );
}

function mta_st_media() {
	if ( ! current_user_can( 'upload_files' ) || empty( $_FILES['file'] ) ) {
		return mta_st_err( 'ファイルを受け取れませんでした。容量が大きすぎる可能性があります。' );
	}
	$type = wp_check_filetype_and_ext( $_FILES['file']['tmp_name'], $_FILES['file']['name'] );
	if ( ! preg_match( '#^(image/(png|jpeg|webp|gif|avif)|video/(mp4|quicktime|webm))$#', (string) $type['type'] ) ) {
		return mta_st_err( '写真（PNG / JPG / WebP）か動画（MP4 / MOV）を選んでください。' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = media_handle_upload( 'file', 0 );
	if ( is_wp_error( $id ) ) {
		return mta_st_err( 'アップロードできませんでした：' . $id->get_error_message() );
	}
	mta_trim( $id );
	$src = wp_attachment_is_image( $id ) ? wp_get_attachment_image_url( $id, 'medium' ) : wp_get_attachment_url( $id );
	return array( 'id' => $id, 'src' => $src );
}

/* ---------- orders ---------- */

function mta_st_shown_statuses() {
	return array( 'pending', 'on-hold', 'processing', 'completed', 'cancelled', 'refunded', 'failed' );
}

function mta_st_order_row( $o ) {
	$names = array();
	$thumb = '';
	foreach ( $o->get_items() as $i ) {
		$names[] = $i->get_name();
		$p       = $i->get_product();
		if ( ! $thumb && $p && $p->get_image_id() ) {
			$thumb = wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' );
		}
	}
	return array(
		'id'     => $o->get_id(),
		'no'     => $o->get_order_number(),
		'date'   => $o->get_date_created() ? $o->get_date_created()->date_i18n( 'Y/n/j H:i' ) : '',
		'status' => $o->get_status(),
		'name'   => mta_st_person( $o ),
		'items'  => $names,
		'thumb'  => $thumb,
		'total'  => (float) $o->get_total(),
		'cur'    => $o->get_currency(),
		'yen'    => mta_order_yen( $o, $o->get_total() ),
	);
}

function mta_st_person( $o ) {
	$jp   = 'JP' === $o->get_billing_country();
	$name = $jp ? $o->get_billing_last_name() . ' ' . $o->get_billing_first_name() : $o->get_billing_first_name() . ' ' . $o->get_billing_last_name();
	$name = trim( $name );
	return $name ? $name : ( $o->get_billing_email() ? $o->get_billing_email() : 'お客さん' );
}

function mta_st_orders( WP_REST_Request $r ) {
	$map  = array(
		'todo'   => array( 'processing' ),
		'wait'   => array( 'pending', 'on-hold' ),
		'done'   => array( 'completed' ),
		'closed' => array( 'cancelled', 'refunded', 'failed' ),
	);
	$tab  = isset( $map[ $r['tab'] ] ) ? $map[ $r['tab'] ] : mta_st_shown_statuses();
	$q    = array( 'type' => 'shop_order', 'status' => $tab, 'limit' => 30, 'page' => max( 1, (int) $r['page'] ), 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC' );
	$word = trim( (string) $r['q'] );
	if ( '' !== $word ) {
		$ids = wc_order_search( ltrim( $word, '#' ) );
		if ( ! $ids ) {
			return array( 'items' => array(), 'pages' => 0, 'todo' => mta_st_todo() );
		}
		$q['post__in'] = $ids;
		$q['id']       = $ids;
	}
	$res = wc_get_orders( $q );
	return array( 'items' => array_map( 'mta_st_order_row', $res->orders ), 'pages' => (int) $res->max_num_pages, 'todo' => mta_st_todo() );
}

function mta_st_order( $id ) {
	$o = wc_get_order( $id );
	return $o instanceof WC_Order && 'shop_order' === $o->get_type() ? $o : null;
}

function mta_st_order_get( WP_REST_Request $r ) {
	$o = mta_st_order( (int) $r['id'] );
	if ( ! $o ) {
		return mta_st_err( '注文が見つかりません。', 404 );
	}
	$row            = mta_st_order_row( $o );
	$row['lines']   = array();
	foreach ( $o->get_items() as $i ) {
		$p              = $i->get_product();
		$row['lines'][] = array(
			'name'  => $i->get_name(),
			'qty'   => $i->get_quantity(),
			'total' => (float) $i->get_total() + (float) $i->get_total_tax(),
			'thumb' => $p && $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '',
			'pid'   => $p ? $p->get_id() : 0,
		);
	}
	$gateway           = wc_get_payment_gateway_by_order( $o );
	$addr              = $o->has_shipping_address() ? $o->get_formatted_shipping_address() : $o->get_formatted_billing_address();
	$row['shipTo']     = mta_text( $addr );
	$row['email']      = $o->get_billing_email();
	$row['phone']      = $o->get_billing_phone();
	$row['shipping']   = (float) $o->get_shipping_total() + (float) $o->get_shipping_tax();
	$row['fees']       = array();
	foreach ( $o->get_fees() as $f ) {
		$row['fees'][] = array( 'name' => $f->get_name(), 'total' => (float) $f->get_total() );
	}
	$row['shipName']   = $o->get_shipping_method();
	$row['method']     = $o->get_payment_method_title();
	$row['txn']        = $o->get_transaction_id();
	$row['paid']       = $o->get_date_paid() ? $o->get_date_paid()->date_i18n( 'Y/n/j H:i' ) : '';
	$row['refunded']   = (float) $o->get_total_refunded();
	$row['autoRefund'] = $gateway && $gateway->can_refund_order( $o );
	$row['memo']       = $o->get_customer_note();
	$row['carrier']    = (string) $o->get_meta( '_mta_carrier' );
	$row['tracking']   = (string) $o->get_meta( '_mta_tracking' );
	$row['notes']      = array();
	foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id(), 'limit' => 20 ) ) as $n ) {
		$row['notes'][] = array( 'date' => $n->date_created->date_i18n( 'n/j H:i' ), 'text' => mta_text( $n->content ) );
	}
	return $row;
}

function mta_st_order_do( WP_REST_Request $r ) {
	$o = mta_st_order( (int) $r['id'] );
	if ( ! $o ) {
		return mta_st_err( '注文が見つかりません。', 404 );
	}
	$status = $o->get_status();
	switch ( $r['do'] ) {
		case 'ship':
			if ( 'processing' !== $status ) {
				return mta_st_err( '入金済みで未発送の注文だけ、発送済みにできます。' );
			}
			mta_st_set_tracking( $o, $r );
			$o->update_status( 'completed', 'STUDIOで発送済みに変更。' ); // WooCommerce sends the "completed" mail
			break;
		case 'tracking':
			mta_st_set_tracking( $o, $r );
			$o->save();
			break;
		case 'paid':
			if ( ! in_array( $status, array( 'pending', 'on-hold' ), true ) ) {
				return mta_st_err( 'この注文は入金待ちではありません。' );
			}
			$o->payment_complete();
			$o->add_order_note( 'STUDIOで入金済みに変更。' );
			break;
		case 'cancel':
			if ( ! in_array( $status, array( 'pending', 'on-hold' ), true ) ) {
				return mta_st_err( '入金済みの注文は、キャンセルではなく返金してください。' );
			}
			$o->update_status( 'cancelled', 'STUDIOでキャンセル。' ); // the piece goes back on sale
			break;
		case 'refund':
			$left   = (float) $o->get_total() - (float) $o->get_total_refunded();
			$amount = (float) $r['amount'];
			if ( ! in_array( $status, array( 'processing', 'completed' ), true ) || $left <= 0 ) {
				return mta_st_err( 'この注文は返金できません。' );
			}
			if ( $amount <= 0 || $amount > $left ) {
				return mta_st_err( '返金額は1から' . number_format( $left ) . '（' . $o->get_currency() . '）までで入れてください。' );
			}
			$items = array();
			if ( $r['restock'] && $amount === $left ) {
				foreach ( $o->get_items() as $iid => $i ) {
					$items[ $iid ] = array( 'qty' => $i->get_quantity(), 'refund_total' => 0, 'refund_tax' => array() );
				}
			}
			$res = wc_create_refund( array(
				'amount'         => $amount,
				'reason'         => sanitize_text_field( (string) $r['reason'] ),
				'order_id'       => $o->get_id(),
				'line_items'     => $items,
				'refund_payment' => (bool) $r['auto'],
				'restock_items'  => (bool) $items,
			) );
			if ( is_wp_error( $res ) ) {
				return mta_st_err( '返金できませんでした：' . $res->get_error_message() );
			}
			break;
		case 'note':
			$text = sanitize_textarea_field( (string) $r['text'] );
			if ( '' === $text ) {
				return mta_st_err( 'メモを入れてください。' );
			}
			$o->add_order_note( $text, 0, true ); // private, never mailed
			break;
	}
	return mta_st_order_get( mta_st_req( $o->get_id() ) );
}

function mta_st_set_tracking( $o, $r ) {
	$o->update_meta_data( '_mta_carrier', sanitize_text_field( (string) $r['carrier'] ) );
	$o->update_meta_data( '_mta_tracking', sanitize_text_field( (string) $r['tracking'] ) );
}

/* The tracking number is printed in the mail the customer gets when the order is shipped. */
add_action( 'woocommerce_email_before_order_table', function ( $o, $to_admin, $plain, $email = null ) {
	$no = $o instanceof WC_Order ? $o->get_meta( '_mta_tracking' ) : '';
	if ( ! $no || $to_admin || ( $email && 'customer_completed_order' !== $email->id ) ) {
		return;
	}
	$line = trim( $o->get_meta( '_mta_carrier' ) . ' ' . $no );
	echo $plain ? "\nTracking / 追跡番号: " . esc_html( $line ) . "\n\n" : '<p><strong>Tracking / 追跡番号</strong><br>' . esc_html( $line ) . '</p>';
}, 10, 4 );

function mta_st_orders_csv() {
	$rows = array( array( '注文番号', '日時', '状態', '名前', 'メール', '電話', '商品', '通貨', '送料', '合計', '返金', '合計（円）', '支払い方法', '追跡番号' ) );
	foreach ( wc_get_orders( array( 'limit' => -1, 'type' => 'shop_order', 'status' => mta_st_shown_statuses(), 'orderby' => 'date', 'order' => 'DESC' ) ) as $o ) {
		$b      = mta_st_order_row( $o );
		$rows[] = array( $b['no'], $b['date'], wc_get_order_status_name( $b['status'] ), $b['name'], $o->get_billing_email(), $o->get_billing_phone(), implode( ' / ', $b['items'] ), $b['cur'], $o->get_shipping_total(), $b['total'], $o->get_total_refunded(), $b['yen'], $o->get_payment_method_title(), $o->get_meta( '_mta_tracking' ) );
	}
	$csv = '';
	foreach ( $rows as $row ) {
		$csv .= implode( ',', array_map( function ( $v ) {
			$v = (string) $v;
			if ( preg_match( '/^[=+\-@\t]/', $v ) ) {
				$v = "'" . $v; // a spreadsheet must not run customer input as a formula
			}
			return '"' . str_replace( '"', '""', $v ) . '"';
		}, $row ) ) . "\r\n";
	}
	return array( 'csv' => $csv );
}

function mta_st_customers() {
	$out = array();
	foreach ( wc_get_orders( array( 'limit' => -1, 'type' => 'shop_order', 'status' => array( 'processing', 'completed', 'refunded' ), 'orderby' => 'date', 'order' => 'DESC' ) ) as $o ) {
		$k = strtolower( $o->get_billing_email() );
		if ( ! $k ) {
			continue;
		}
		if ( ! isset( $out[ $k ] ) ) {
			$out[ $k ] = array( 'email' => $k, 'name' => mta_st_person( $o ), 'country' => $o->get_billing_country(), 'last' => $o->get_date_created()->date_i18n( 'Y/n/j' ), 'count' => 0, 'total' => 0 );
		}
		$out[ $k ]['count']++;
		$out[ $k ]['total'] += mta_order_yen( $o, (float) $o->get_total() - (float) $o->get_total_refunded() );
	}
	return array( 'items' => array_values( $out ) );
}

/* ---------- MTA page posts ---------- */

function mta_st_posts() {
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => 60 ) ) as $p ) {
		$video = mta_post_video( $p );
		$thumb = get_post_thumbnail_id( $p );
		if ( ! $video && ! $thumb ) {
			continue; // not shown on the MTA page
		}
		$out[] = array(
			'id'    => $p->ID,
			'title' => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			'text'  => mta_post_text( $p ),
			'video' => $video,
			'img'   => $thumb ? wp_get_attachment_image_url( $thumb, 'medium' ) : '',
			'date'  => get_the_date( 'Y/n/j', $p ),
		);
	}
	return array( 'items' => $out );
}

function mta_st_post_save( WP_REST_Request $r ) {
	$id    = (int) $r['id'];
	$media = (int) $r['media'];
	if ( $id && 'post' !== get_post_type( $id ) ) {
		return mta_st_err( '投稿が見つかりません。', 404 );
	}
	$url = $media ? wp_get_attachment_url( $media ) : '';
	if ( ! $id && ! $url ) {
		return mta_st_err( '写真か動画を選んでください。' );
	}
	$isImg = $media && wp_attachment_is_image( $media );
	$video = $url && ! $isImg ? $url : ( $id && ! $isImg ? mta_post_video( get_post( $id ) ) : '' );
	$body  = mta_st_html( $r['text'] );
	if ( $video ) {
		$body = '<!-- wp:video --><figure class="wp-block-video"><video controls src="' . esc_url( $video ) . '"></video></figure><!-- /wp:video -->' . "\n" . $body;
	}
	$title = sanitize_text_field( (string) $r['title'] );
	$data  = array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title ? $title : ( $video ? 'Film' : 'Photo' ), 'post_content' => $body );
	if ( $id ) {
		$data['ID'] = $id;
	}
	$id = wp_insert_post( wp_slash( $data ), true );
	if ( is_wp_error( $id ) ) {
		return mta_st_err( $id->get_error_message() );
	}
	if ( $isImg ) {
		set_post_thumbnail( $id, $media );
	}
	return array( 'ok' => true, 'id' => $id );
}

function mta_st_post_delete( WP_REST_Request $r ) {
	$id = (int) $r['id'];
	return 'post' === get_post_type( $id ) && wp_trash_post( $id ) ? array( 'ok' => true ) : mta_st_err( '投稿が見つかりません。', 404 );
}

/* ---------- pages ---------- */

function mta_st_page_list() {
	return array( 'contact' => 'Contact', 'shipping' => 'Shipping', 'returns' => 'Returns', 'privacy-policy' => 'Privacy Policy', 'legal' => '特定商取引法に基づく表記' );
}

function mta_st_pages() {
	$out = array();
	foreach ( mta_st_page_list() as $slug => $title ) {
		$p     = get_page_by_path( $slug );
		$live  = $p && 'publish' === $p->post_status;
		$out[] = array( 'slug' => $slug, 'title' => $p ? html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) : $title, 'text' => $p ? mta_text( $p->post_content ) : '', 'live' => $live );
		if ( 'shipping' === $slug && ! ( $live && end( $out )['text'] ) ) {
			$out[ count( $out ) - 1 ]['text'] = MTA_SHIP_POLICY; // what the shop shows until this page is saved
			$out[ count( $out ) - 1 ]['live'] = true;
		}
	}
	return array( 'items' => $out );
}

function mta_st_page_save( WP_REST_Request $r ) {
	$slug = (string) $r['slug'];
	$list = mta_st_page_list();
	if ( ! isset( $list[ $slug ] ) ) {
		return mta_st_err( 'ページが見つかりません。', 404 );
	}
	$p     = get_page_by_path( $slug );
	$title = sanitize_text_field( (string) $r['title'] );
	$data  = array( 'post_type' => 'page', 'post_name' => $slug, 'post_status' => 'publish', 'post_title' => $title ? $title : $list[ $slug ], 'post_content' => mta_st_html( $r['text'] ) );
	if ( $p ) {
		$data['ID'] = $p->ID;
	}
	$id = wp_insert_post( wp_slash( $data ), true );
	return is_wp_error( $id ) ? mta_st_err( $id->get_error_message() ) : mta_st_pages();
}

/* ---------- settings ---------- */

function mta_st_gateways() {
	$out = array();
	foreach ( WC()->payment_gateways()->payment_gateways() as $g ) {
		$out[] = array( 'id' => $g->id, 'name' => wp_strip_all_tags( $g->get_method_title() ? $g->get_method_title() : $g->get_title() ), 'on' => 'yes' === $g->enabled );
	}
	return $out;
}

function mta_st_settings() {
	$new = (array) get_option( 'woocommerce_new_order_settings', array() );
	$key = (string) get_option( 'komoju_woocommerce_secret_key', '' );
	return array(
		'soon'       => mta_soon_on(),
		'preview'    => (string) get_theme_mod( 'mta_preview', '' ),
		'shipNote'   => (string) get_theme_mod( 'mta_shipping', '' ) ? (string) get_theme_mod( 'mta_shipping', '' ) : MTA_SHIP_NOTE,
		'regions'    => array_map( function ( $k ) {
			$r = mta_ship_rates()[ $k ];
			return array( 'id' => $k, 'name' => mta_regions()[ $k ][1], 'first' => (string) $r[0], 'more' => (string) $r[1] );
		}, array_keys( mta_regions() ) ),
		'multi'      => mta_multi(),
		'margin'     => (float) get_option( 'mta_fx_margin', 3 ),
		'usDuty'     => mta_us_duty(),
		'fxAge'      => mta_fx_raw()['t'] ? human_time_diff( mta_fx_raw()['t'] ) : '',
		'fxOk'       => time() - mta_fx_raw()['t'] <= 4 * DAY_IN_SECONDS,
		'mail'       => ! empty( $new['recipient'] ) ? $new['recipient'] : get_option( 'admin_email' ),
		'gateways'   => mta_st_gateways(),
		'komoju'     => '' === $key ? 'none' : ( 0 === strpos( $key, 'sk_test' ) ? 'test' : 'live' ),
	);
}

function mta_st_settings_save( WP_REST_Request $r ) {
	$b = (array) $r->get_json_params();
	if ( isset( $b['mail'] ) ) {
		$mails = array_filter( array_map( 'trim', explode( ',', (string) $b['mail'] ) ) );
		if ( ! $mails || array_filter( $mails, function ( $m ) { return ! is_email( $m ); } ) ) {
			return mta_st_err( '通知先のメールアドレスを確認してください。' );
		}
		$opt              = (array) get_option( 'woocommerce_new_order_settings', array() );
		$opt['recipient'] = implode( ', ', $mails );
		$opt              = $opt + array( 'enabled' => 'yes' );
		update_option( 'woocommerce_new_order_settings', $opt );
	}
	if ( isset( $b['soon'] ) ) {
		set_theme_mod( 'mta_soon', (bool) $b['soon'] );
	}
	if ( isset( $b['preview'] ) ) {
		set_theme_mod( 'mta_preview', sanitize_key( (string) $b['preview'] ) );
	}
	if ( isset( $b['shipNote'] ) ) {
		set_theme_mod( 'mta_shipping', sanitize_textarea_field( (string) $b['shipNote'] ) );
	}
	if ( isset( $b['regions'] ) && is_array( $b['regions'] ) ) {
		$rates = mta_ship_rates();
		foreach ( $rates as $k => $old ) {
			if ( isset( $b['regions'][ $k ] ) ) {
				$two         = array_map( function ( $v ) {
					return preg_replace( '/[^\d]/', '', function_exists( 'mb_convert_kana' ) ? mb_convert_kana( (string) $v, 'n' ) : (string) $v );
				}, array_pad( array_values( (array) $b['regions'][ $k ] ), 2, '' ) );
				$rates[ $k ] = array( '' === $two[0] ? '' : (int) $two[0], (int) $two[1] );
			}
		}
		mta_ship_sync( $rates );
	}
	if ( isset( $b['multi'] ) ) {
		update_option( 'mta_multi', $b['multi'] ? 1 : 0 );
	}
	if ( isset( $b['margin'] ) ) {
		update_option( 'mta_fx_margin', min( 15, max( 0, (float) $b['margin'] ) ) );
	}
	if ( isset( $b['usDuty'] ) ) {
		update_option( 'mta_us_duty', min( 60, max( 0, (float) $b['usDuty'] ) ) );
	}
	if ( isset( $b['regions'] ) || isset( $b['usDuty'] ) ) {
		mta_info_write(); // the legal page lists the shipping prices
	}
	if ( isset( $b['gateway'] ) ) {
		foreach ( WC()->payment_gateways()->payment_gateways() as $g ) {
			if ( $g->id === $b['gateway'] ) {
				$g->update_option( 'enabled', ! empty( $b['on'] ) ? 'yes' : 'no' );
				$g->enabled = ! empty( $b['on'] ) ? 'yes' : 'no';
			}
		}
	}
	return mta_st_settings();
}
