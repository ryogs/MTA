<?php
/**
 * WORLD — selling abroad: charge currency, shipping by region, English checkout.
 *
 * Prices are stored in yen and charged in yen. The shop shows them in the visitor's currency, the checkout shows both.
 * Optional (studio > 設定 > 通貨): charge in the visitor's currency instead.
 * Exchange rates: open.er-api.com, refreshed twice a day. The settings are in /studio/ > 設定.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- exchange rates ---------- */

const MTA_FX_FALLBACK = array( 'JPY' => 1, 'USD' => 0.0066, 'EUR' => 0.0061, 'GBP' => 0.0052, 'CNY' => 0.047, 'HKD' => 0.051, 'TWD' => 0.21, 'KRW' => 9.2, 'SGD' => 0.0087, 'AUD' => 0.010, 'CAD' => 0.0092, 'CHF' => 0.0058 );

/* What the payment companies can really charge. KOMOJU: Visa / Mastercard in these currencies. */
const MTA_KOMOJU_CCY = array( 'JPY', 'USD', 'EUR', 'TWD', 'GBP', 'HKD', 'SGD', 'NZD', 'AUD', 'CHF', 'CAD', 'CNY', 'PHP', 'IDR', 'MYR', 'THB', 'VND' );
const MTA_PAYPAL_CCY = array( 'JPY', 'USD', 'EUR', 'TWD', 'GBP', 'HKD', 'SGD', 'NZD', 'AUD', 'CHF', 'CAD', 'PHP', 'THB', 'CZK', 'DKK', 'HUF', 'ILS', 'MXN', 'NOK', 'PLN', 'SEK' );

/** array( 't' => time of the rates, 'rates' => 1 yen in each currency ). */
function mta_fx_raw() {
	$saved = get_option( 'mta_fx' );
	$saved = is_array( $saved ) && ! empty( $saved['rates'] ) ? $saved : array( 't' => 0, 'rates' => MTA_FX_FALLBACK );
	if ( time() - $saved['t'] > 12 * HOUR_IN_SECONDS && ! get_transient( 'mta_fx_try' ) ) {
		set_transient( 'mta_fx_try', 1, 15 * MINUTE_IN_SECONDS );
		$res  = wp_remote_get( 'https://open.er-api.com/v6/latest/JPY', array( 'timeout' => 4 ) );
		$json = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! empty( $json['rates']['USD'] ) && ! empty( $json['rates']['EUR'] ) && 1 === (int) $json['rates']['JPY'] ) {
			$saved = array( 't' => time(), 'rates' => array_filter( array_map( 'floatval', $json['rates'] ) ) );
			update_option( 'mta_fx', $saved, false );
		}
	}
	return $saved;
}

/** Charge in the visitor's currency? Off = everybody pays in yen (lower fee, all card brands). */
function mta_multi() {
	return (bool) get_option( 'mta_multi', 0 );
}

/** Percent added to foreign prices, for the conversion fees of KOMOJU and PayPal. */
function mta_fx_margin() {
	if ( ! mta_multi() ) {
		return 0; // charged in yen: the shop shows the plain rate of the day
	}
	return min( 15, max( 0, (float) get_option( 'mta_fx_margin', 3 ) ) );
}

function mta_fx_rates() {
	static $out = null;
	if ( null === $out ) {
		$out = array();
		$k   = 1 + mta_fx_margin() / 100;
		foreach ( mta_fx_raw()['rates'] as $c => $r ) {
			$out[ $c ] = 'JPY' === $c ? 1 : $r * $k;
		}
	}
	return $out;
}

/** The currency that is charged when the shop shows $c. Old rates (4 days) are never used to charge: then it is yen. */
function mta_charge_ccy( $c ) {
	$c = strtoupper( (string) $c );
	if ( 'JPY' === $c || ! mta_multi() || 'JPY' !== get_option( 'woocommerce_currency' ) || time() - mta_fx_raw()['t'] > 4 * DAY_IN_SECONDS ) {
		return 'JPY';
	}
	$rates = mta_fx_rates();
	$ok    = array_unique( array_merge( MTA_KOMOJU_CCY, MTA_PAYPAL_CCY ) );
	if ( in_array( $c, $ok, true ) && isset( $rates[ $c ] ) ) {
		return $c;
	}
	return isset( $rates[ $c ], $rates['USD'] ) ? 'USD' : 'JPY'; // e.g. won: no payment company can charge it here
}

/** Is this a page or a request of a customer who is buying? Never the admin, the studio, webhooks or background jobs. */
function mta_is_buying() {
	static $yes = null;
	if ( null === $yes ) {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$rest = false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' ) || isset( $_GET['rest_route'] );
		$yes  = ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! isset( $_GET['wc-api'] )
			&& ( ! $rest || false !== strpos( $uri, 'wc/store' ) || false !== strpos( $uri, 'paypal' ) || false !== strpos( $uri, 'ppcp' ) );
	}
	return $yes;
}

function mta_ccy() {
	if ( empty( $_COOKIE['mta_ccy'] ) || ! mta_is_buying() ) {
		return 'JPY';
	}
	static $c = array();
	$want = (string) $_COOKIE['mta_ccy'];
	if ( ! isset( $c[ $want ] ) ) {
		$c[ $want ] = preg_match( '/^[A-Z]{3}$/', $want ) ? mta_charge_ccy( $want ) : 'JPY';
	}
	return $c[ $want ];
}

/** Yen → charge currency, in whole units, exactly like the shop shows it. */
function mta_conv( $yen, $c = null ) {
	$c = $c ? $c : mta_ccy();
	if ( 'JPY' === $c || '' === $yen || null === $yen ) {
		return $yen;
	}
	return (string) round( (float) $yen * mta_fx_rates()[ $c ] );
}

add_filter( 'woocommerce_currency', function ( $c ) {
	return 'JPY' === $c ? mta_ccy() : $c;
} );
foreach ( array( 'price', 'regular_price', 'sale_price' ) as $mta_p ) {
	add_filter( 'woocommerce_product_get_' . $mta_p, function ( $v ) {
		return mta_conv( $v );
	} );
}
add_filter( 'wc_get_price_decimals', function ( $d ) {
	return 'JPY' === get_option( 'woocommerce_currency' ) ? 0 : $d; // whole yen, whole euros
} );
add_filter( 'woocommerce_currency_symbol', function ( $s, $c ) {
	$own = array( 'JPY' => '¥', 'USD' => 'US$', 'AUD' => 'A$', 'CAD' => 'CA$', 'NZD' => 'NZ$', 'HKD' => 'HK$', 'SGD' => 'S$', 'TWD' => 'NT$', 'CNY' => 'CN¥', 'MXN' => 'MX$' );
	return isset( $own[ $c ] ) ? $own[ $c ] : $s;
}, 10, 2 );

/* Shipping prices are yen too. The currency is part of the package, so WooCommerce recalculates after a switch. */
add_filter( 'woocommerce_cart_shipping_packages', function ( $packages ) {
	foreach ( $packages as $i => $p ) {
		$packages[ $i ]['mta_ccy'] = mta_ccy() . mta_fx_raw()['t'];
	}
	return $packages;
} );
add_filter( 'woocommerce_package_rates', function ( $rates ) {
	if ( 'JPY' !== mta_ccy() ) {
		foreach ( $rates as $r ) {
			$r->set_cost( mta_conv( $r->get_cost() ) );
		}
	}
	return $rates;
}, 5 );

/* Only ways to pay that can charge this currency. */
add_filter( 'woocommerce_available_payment_gateways', function ( $list ) {
	$c  = mta_ccy();
	$to = function_exists( 'WC' ) && WC()->customer ? WC()->customer->get_billing_country() : '';
	if ( $to && 'JP' !== $to && mta_is_buying() ) {
		foreach ( array( 'konbini', 'pay_easy', 'bank_transfer', 'paypay', 'linepay', 'merpay', 'rakutenpay', 'aupay', 'docomo', 'softbank', 'komoju_au', 'paidy', 'web_money', 'bit_cash', 'net_cash' ) as $jp ) {
			foreach ( array_keys( $list ) as $id ) {
				if ( 0 === strpos( $id, 'komoju_' ) && false !== strpos( $id, $jp ) ) {
					unset( $list[ $id ] ); // only works for people in Japan
				}
			}
		}
	}
	if ( 'JPY' === $c ) {
		return $list;
	}
	foreach ( array_keys( $list ) as $id ) {
		$komoju = 0 === strpos( $id, 'komoju' );
		$card   = 'komoju' === $id || false !== strpos( $id, 'credit_card' );
		if ( $komoju && ! ( $card && in_array( $c, MTA_KOMOJU_CCY, true ) ) ) {
			unset( $list[ $id ] );
		} elseif ( 0 === strpos( $id, 'ppcp' ) && ! in_array( $c, MTA_PAYPAL_CCY, true ) ) {
			unset( $list[ $id ] );
		}
	}
	return $list;
}, 50 );

/* The rate of the day stays on the order, so sales can be added up in yen. */
$mta_mark = function ( $o ) {
	$c = $o->get_currency();
	$o->update_meta_data( '_mta_rate', 'JPY' === $c ? 1 : mta_fx_rates()[ $c ] );
	$o->update_meta_data( '_mta_lang', mta_wants_english() ? 'en' : 'ja' );
};
add_action( 'woocommerce_checkout_create_order', $mta_mark );
add_action( 'woocommerce_store_api_checkout_update_order_meta', $mta_mark );

/** An amount of an order in yen. */
function mta_order_yen( $o, $amount ) {
	$rate = (float) $o->get_meta( '_mta_rate' );
	return 'JPY' === $o->get_currency() || $rate <= 0 ? (float) $amount : round( (float) $amount / $rate );
}

/* ---------- shipping by region ---------- */

/** First match wins, so the special countries come before their continent. */
function mta_regions() {
	return array(
		'jp'       => array( 'Japan', '日本', array( 'JP' ), array(), 2000, 500 ),
		'americas' => array( 'Americas', 'アメリカ大陸（北・中・南米）', array( 'US', 'PR', 'VI', 'GU', 'MP', 'AS', 'UM' ), array( 'NA', 'SA' ), 11500, 6000 ),
		'mea'      => array( 'Middle East & Africa', '中東・中央アジア・アフリカ', array( 'AE', 'SA', 'QA', 'KW', 'BH', 'OM', 'YE', 'IL', 'PS', 'JO', 'LB', 'SY', 'IQ', 'IR', 'TR', 'GE', 'AM', 'AZ', 'KZ', 'UZ', 'TM', 'TJ', 'KG', 'AF' ), array( 'AF' ), 10000, 7000 ),
		'asia'     => array( 'Asia', 'アジア', array(), array( 'AS' ), 6000, 3500 ),
		'europe'   => array( 'Europe', 'ヨーロッパ', array(), array( 'EU' ), 8500, 5500 ),
		'oceania'  => array( 'Oceania', 'オセアニア', array(), array( 'OC' ), 8500, 5500 ),
	);
}

/** array( 'jp' => array( first piece, each further piece ), … ) in yen. first = '' → no delivery there. */
function mta_ship_rates() {
	$saved = (array) get_option( 'mta_ship_rates', array() );
	$out   = array();
	foreach ( mta_regions() as $k => $r ) {
		$out[ $k ] = isset( $saved[ $k ] ) ? array_values( (array) $saved[ $k ] ) : array( $r[4], $r[5] );
	}
	return $out;
}

/** Writes the rates into WooCommerce's own shipping zones, where they also stay visible and editable. */
function mta_ship_sync( $rates ) {
	$ids  = (array) get_option( 'mta_ship_zones', array() );
	$have = array();
	foreach ( WC_Shipping_Zones::get_zones() as $z ) {
		$have[ $z['id'] ] = $z;
		if ( empty( $ids['jp'] ) && 1 === count( $z['zone_locations'] ) && 'country' === $z['zone_locations'][0]->type && 'JP' === $z['zone_locations'][0]->code ) {
			$ids['jp'] = $z['id']; // a Japan zone made earlier
		}
	}
	$n = 0;
	foreach ( mta_regions() as $k => $r ) {
		$zone = new WC_Shipping_Zone( ! empty( $ids[ $k ] ) && isset( $have[ $ids[ $k ] ] ) ? $ids[ $k ] : null );
		$zone->set_zone_name( $r[1] );
		$zone->set_zone_order( $n++ );
		$zone->clear_locations();
		foreach ( $r[2] as $c ) {
			$zone->add_location( $c, 'country' );
		}
		foreach ( $r[3] as $c ) {
			$zone->add_location( $c, 'continent' );
		}
		$zone->save();
		$ids[ $k ] = $zone->get_id();
		$iid       = 0;
		foreach ( $zone->get_shipping_methods() as $m ) {
			if ( 'flat_rate' === $m->id ) {
				$iid = $m->instance_id;
				break;
			}
		}
		list( $first, $more ) = $rates[ $k ];
		if ( '' === (string) $first ) {
			if ( $iid ) {
				$zone->delete_shipping_method( $iid );
			}
			continue;
		}
		$iid               = $iid ? $iid : $zone->add_shipping_method( 'flat_rate' );
		$key               = 'woocommerce_flat_rate_' . $iid . '_settings';
		$opt               = (array) get_option( $key, array() );
		$opt['title']      = 'jp' === $k ? 'Shipping (Japan)' : 'International shipping (' . $r[0] . ')';
		$opt['tax_status'] = 'none';
		$opt['cost']       = $more > 0 ? (int) $first . ' + ' . (int) $more . ' * ( [qty] - 1 )' : (string) (int) $first;
		update_option( $key, $opt );
	}
	update_option( 'mta_ship_zones', $ids );
	update_option( 'mta_ship_rates', $rates );
	WC_Cache_Helper::get_transient_version( 'shipping', true );
}

/* Once, when the theme with regional shipping arrives. */
add_action( 'wp_loaded', function () {
	if ( class_exists( 'WC_Shipping_Zones' ) && add_option( 'mta_ship_ready', 1 ) ) {
		mta_ship_sync( mta_ship_rates() );
	}
} );

/** For the shop: the list in the shipping policy. */
function mta_ship_public() {
	$out = array();
	foreach ( mta_ship_rates() as $k => $r ) {
		if ( '' !== (string) $r[0] ) {
			$out[] = array( 'name' => mta_regions()[ $k ][0], 'cost' => (int) $r[0], 'more' => (int) $r[1] );
		}
	}
	return $out;
}

/* ---------- United States: the sender must pay the import duty in advance ---------- */

function mta_us_duty() {
	return min( 60, max( 0, (float) get_option( 'mta_us_duty', 20 ) ) );
}

add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	$to    = WC()->customer ? WC()->customer->get_shipping_country() : '';
	$pct   = mta_us_duty();
	$goods = (float) $cart->get_cart_contents_total();
	if ( ! $pct || ! in_array( $to, array( 'US', 'PR', 'VI', 'GU', 'MP', 'AS', 'UM' ), true ) || $goods <= 0 ) {
		return;
	}
	$rates = mta_fx_raw()['rates'];
	$usd   = 'JPY' === mta_ccy() ? $goods * $rates['USD'] : $goods / mta_fx_rates()[ mta_ccy() ] * $rates['USD'];
	if ( $usd > 2500 ) {
		return; // above this, customs collects from the recipient
	}
	$cart->add_fee( 'US import duties (prepaid)', round( $goods * $pct / 100 ), false );
} );

/* ---------- language ---------- */

/** The checkout is English, unless the visitor's browser is Japanese. */
function mta_wants_english() {
	$l = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? strtolower( substr( trim( (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] ), 0, 2 ) ) : '';
	return 'ja' !== $l;
}

add_filter( 'determine_locale', function ( $locale ) {
	if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
		return $locale;
	}
	return mta_is_buying() && mta_wants_english() ? 'en_US' : $locale;
} );

/* Mails to the customer keep the language of the checkout. Mails to the shop stay in the shop's language. */
$mta_mail_on = function ( $order_id ) {
	$o = wc_get_order( $order_id );
	if ( $o && 'en' === $o->get_meta( '_mta_lang' ) && switch_to_locale( 'en_US' ) ) {
		$GLOBALS['mta_mail_en'] = true;
	}
};
$mta_mail_off = function () {
	if ( ! empty( $GLOBALS['mta_mail_en'] ) ) {
		$GLOBALS['mta_mail_en'] = false;
		restore_previous_locale();
	}
};
foreach ( array( 'pending_to_processing', 'pending_to_on-hold', 'on-hold_to_processing', 'failed_to_processing', 'failed_to_on-hold', 'cancelled_to_processing', 'cancelled_to_on-hold', 'completed', 'on-hold_to_cancelled', 'processing_to_cancelled' ) as $mta_s ) {
	add_action( 'woocommerce_order_status_' . $mta_s . '_notification', $mta_mail_on, 1 );
	add_action( 'woocommerce_order_status_' . $mta_s . '_notification', $mta_mail_off, 999 );
}
foreach ( array( 'fully', 'partially' ) as $mta_s ) {
	add_action( 'woocommerce_order_' . $mta_s . '_refunded_notification', $mta_mail_on, 1 );
	add_action( 'woocommerce_order_' . $mta_s . '_refunded_notification', $mta_mail_off, 999 );
}
add_filter( 'woocommerce_allow_switching_email_locale', function ( $ok, $mail ) {
	return ! empty( $GLOBALS['mta_mail_en'] ) && $mail->is_customer_email() ? false : $ok;
}, 10, 2 );
add_filter( 'woocommerce_allow_restoring_email_locale', function ( $ok, $mail ) {
	return ! empty( $GLOBALS['mta_mail_en'] ) && $mail->is_customer_email() ? false : $ok;
}, 10, 2 );

/* ---------- from the shop into the checkout ---------- */

/** /?mta_cart=101,102&ccy=EUR&cc=DE : remember the currency and suggest the country. */
function mta_checkout_prepare() {
	$ccy = isset( $_GET['ccy'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['ccy'] ) ) ) : 'JPY';
	$ccy = preg_match( '/^[A-Z]{3}$/', $ccy ) ? $ccy : 'JPY';
	setcookie( 'mta_ccy', $ccy, time() + 30 * DAY_IN_SECONDS, '/', '', is_ssl(), true );
	$_COOKIE['mta_ccy'] = $ccy;

	$cc = isset( $_GET['cc'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['cc'] ) ) ) : '';
	$c  = WC()->customer;
	if ( $cc && $c && ! $c->get_shipping_address_1() && ! $c->get_billing_address_1() && isset( WC()->countries->get_shipping_countries()[ $cc ] ) && $c->get_shipping_country() !== $cc ) {
		$c->set_shipping_location( $cc, '', '', '' );
		$c->set_billing_location( $cc, '', '', '' );
		$c->save();
	}
}

/* ---------- a shorter checkout ---------- */

add_filter( 'pre_option_woocommerce_checkout_phone_field', function () {
	return 'required'; // express mail needs a phone number abroad
} );
add_filter( 'woocommerce_coupons_enabled', function ( $on ) {
	return mta_is_buying() ? false : $on;
} );
/* No "State (optional)" in countries that do not use it in an address. */
add_filter( 'woocommerce_get_country_locale', function ( $all ) {
	foreach ( array( 'DE', 'FR', 'GB', 'NL', 'BE', 'AT', 'CH', 'SE', 'NO', 'DK', 'FI', 'PT', 'PL', 'CZ', 'HU', 'GR', 'SG', 'TW', 'KR', 'NZ', 'LU', 'EE', 'LV', 'LT', 'SK', 'SI', 'HR', 'BG', 'IL', 'IS' ) as $c ) {
		if ( empty( $all[ $c ]['state']['required'] ) ) {
			$all[ $c ]['state'] = array( 'required' => false, 'hidden' => true );
		}
	}
	return $all;
} );
add_filter( 'woocommerce_order_item_permalink', '__return_false' );

/** Under the "Checkout" title: the total in the visitor's own currency, kept up to date while they fill in the form. */
function mta_approx_line() {
	$want  = isset( $_COOKIE['mta_ccy'] ) ? (string) $_COOKIE['mta_ccy'] : 'JPY';
	$rates = mta_fx_rates();
	if ( 'JPY' === $want || 'JPY' !== mta_ccy() || empty( $rates[ $want ] ) ) {
		return;
	}
	echo '<p class="mta-approx">You pay in Japanese yen. <span id="mta-approx"></span>Your card company converts it to your currency.</p>';
	wp_add_inline_script( 'wc-blocks-checkout', '(function(){var c=' . wp_json_encode( $want ) . ',r=' . (float) $rates[ $want ] . ',e=document.getElementById("mta-approx"),last="";function f(){var s=window.wp&&wp.data&&wp.data.select("wc/store/cart");if(!s||!e)return;var t=s.getCartTotals();if(!t||t.currency_code!=="JPY")return;var v=Number(t.total_price)*r,x="";if(v>0){try{x=new Intl.NumberFormat("en-US",{style:"currency",currency:c,maximumFractionDigits:0}).format(v)}catch(_){x=c+" "+Math.round(v)}x="The total is about "+x+". "}if(x!==last){last=x;e.textContent=x}}if(window.wp&&wp.data){wp.data.subscribe(f);f()}})();' );
}

/* ---------- texts ---------- */

const MTA_SHIP_NOTE = "Ships worldwide from Tokyo, Japan.\nEnter your delivery address at checkout to see the shipping cost.";

const MTA_SHIP_POLICY = "We ship worldwide from Tokyo, Japan, by tracked express mail.\n\nThe shipping cost depends on the region you live in. Enter your delivery address at checkout to see the exact amount before you pay.\n\nYou will receive a tracking number by email when your order ships. Delivery times vary with the destination and customs processing.\n\nImport duties and taxes\nOrders to the United States: import duties are collected at checkout and paid in advance by us.\nAll other countries: import duties, taxes and customs fees are not included, and are paid by the recipient on delivery.";
