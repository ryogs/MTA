<?php
/**
 * Shop details → the legal page, returns, privacy policy and contact page.
 * The owner types the details once in STUDIO; nothing personal is stored in the theme itself.
 * A page the owner has rewritten by hand is left alone (compared with the last text made here).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mta_info() {
	$d = array( 'name' => '', 'rep' => '', 'address' => '', 'phone' => '', 'hours' => '平日 11:00〜18:00', 'email' => '', 'insta' => '', 'license' => '', 'pay' => 'クレジットカード、PayPal', 'days' => 7, 'back' => 7 );
	return array_merge( $d, array_intersect_key( (array) get_option( 'mta_shop_info', array() ), $d ) );
}

/** Page texts made from the details: slug => [title, text]. */
function mta_info_pages( $i ) {
	$shop = 'META ERECTION';
	$days = (int) $i['days'];
	$back = (int) $i['back'];
	$ship = array();
	foreach ( mta_ship_rates() as $k => $r ) {
		if ( '' !== (string) $r[0] ) {
			$ship[] = mta_regions()[ $k ][1] . '：1点目 ' . number_format( (int) $r[0] ) . '円、追加1点ごとに ' . number_format( (int) $r[1] ) . '円';
		}
	}
	$conv = false !== mb_strpos( $i['pay'], 'コンビニ' );
	$bank = false !== mb_strpos( $i['pay'], '銀行' );
	$when = array( 'ご注文時にお支払いが確定します。' );
	if ( $conv ) {
		$when[] = 'コンビニ払い：ご注文後に表示される期限までにお支払いください。期限を過ぎたご注文はキャンセルとなります。';
	}
	if ( $bank ) {
		$when[] = '銀行振込：ご注文後に表示される期限までにお振り込みください。期限を過ぎたご注文はキャンセルとなります。';
	}
	$duty  = mta_us_duty();
	$extra = '送料（下記）' . ( $duty > 0 ? "\nアメリカ宛て：関税の前払い分として商品代金の" . rtrim( rtrim( number_format( $duty, 1 ), '0' ), '.' ) . '%（購入画面に表示します）' : '' ) . "\n日本・アメリカ以外の国：到着時に、関税・輸入税・手数料がかかる場合があり、お客様のご負担となります。\nインターネット接続の通信料は、お客様のご負担となります。";

	$legal = array(
		'販売事業者'         => $i['name'],
		'代表者名'           => $i['rep'] ? $i['rep'] : $i['name'],
		'ショップ名'         => $shop,
		'所在地'             => $i['address'],
		'電話番号'           => $i['phone'] . ( $i['hours'] ? "\n受付時間：" . $i['hours'] : '' ),
		'メールアドレス'     => $i['email'],
		'販売価格'           => '各商品のページに表示します（消費税込み）。請求は日本円で行います。',
		'商品代金以外の必要料金' => $extra,
		'送料（税込）'       => implode( "\n", $ship ),
		'支払い方法'         => $i['pay'],
		'支払い時期'         => implode( "\n", $when ),
		'商品の引き渡し時期' => "お支払いの確認後、{$days}日以内に東京から発送します。お届けまでの日数は、お届け先により異なります。",
		'返品・交換'         => "商品はすべて一点ものです。お客様のご都合による返品・交換・キャンセルはお受けしていません。\n商品に不良がある場合、または注文と違う商品が届いた場合は、到着後{$back}日以内にメールでご連絡ください。返品を受け付け、代金と返送料を当店が負担して返金します。同じ商品がないため、交換はできません。",
	);
	if ( $i['license'] ) {
		$legal['古物商許可'] = $i['license'];
	}
	$t = array();
	foreach ( $legal as $k => $v ) {
		$t[] = "【{$k}】\n{$v}";
	}

	$returns = "Every piece is one of one. We do not accept returns, exchanges or cancellations for a change of mind, including size or fit. Please read the details of each piece and ask us before you order.\n\n"
		. "If your piece arrives faulty or damaged, or is not the piece you ordered, email {$i['email']} within {$back} days of delivery with your order number and photos. We will take it back, pay for the return shipping and refund you in full, including the original shipping cost. We cannot exchange a piece, because there is only one of each.\n\n"
		. "Pieces are reworked by hand. Wear, fading, repairs and small irregularities are part of the work and are not faults.\n\n"
		. "Refunds go back to the payment method you used, in Japanese yen.\n\n"
		. "Your rights under the consumer law of your country are not affected.\n\n"
		. "—\n\n"
		. "商品はすべて一点ものです。サイズが合わない、イメージと違うなど、お客様のご都合による返品・交換・キャンセルはお受けしていません。\n\n"
		. "商品に不良や破損がある場合、または注文と違う商品が届いた場合は、到着後{$back}日以内に、注文番号と写真を添えて {$i['email']} までご連絡ください。返送料を当店が負担し、送料を含めた全額を返金します。同じ商品がないため、交換はできません。\n\n"
		. "手作業で作り直した服のため、古着ならではの使用感、色あせ、補修の跡は不良に含まれません。";

	$privacy = "{$shop} is run by the seller named on the legal page. This page explains how we use your personal information.\n\n"
		. "What we collect: your name, address, email address, phone number and order details, when you place an order or write to us.\n\n"
		. "Why we use it: to take payment, ship your order, handle returns, answer your questions, prevent fraud, and keep the records the law requires.\n\n"
		. "Who receives it: payment companies (KOMOJU, PayPal), delivery companies, customs authorities, and the company that hosts this site, only as far as each one needs it. Some of them may be outside your country. We do not sell your information.\n\n"
		. "Card details: these are handled by the payment company. We never see or store your card number.\n\n"
		. "Cookies and browser storage: used to keep your bag, your currency and your checkout working.\n\n"
		. "How long we keep it: as long as needed for your order and for tax and accounting law.\n\n"
		. "Your choices: you can ask to see, correct or delete your information at {$i['email']}.\n\n"
		. "—\n\n"
		. "当店は、お客様の個人情報を次のとおり取り扱います。\n\n"
		. "取得する情報：お名前、住所、メールアドレス、電話番号、注文の内容（ご注文時、お問い合わせ時）。\n\n"
		. "利用目的：代金の決済、商品の発送、返品の対応、お問い合わせへの返信、不正利用の防止、法令で必要な記録の保存。\n\n"
		. "第三者への提供：決済会社（KOMOJU、PayPal）、配送会社、税関、サーバー会社に、必要な範囲でのみ提供または取り扱いを委託します。提供先が海外の場合があります。法令に基づく場合を除き、それ以外の第三者には提供しません。\n\n"
		. "カード情報：決済会社が管理します。当店がカード番号を見たり、保存したりすることはありません。\n\n"
		. "Cookieなど：バッグの中身、通貨の表示、購入手続きのために使います。\n\n"
		. "開示・訂正・削除：{$i['email']} までご連絡ください。ご本人であることを確認のうえ、対応します。";

	return array(
		'legal'          => array( '特定商取引に関する法律に基づく表示', implode( "\n\n", $t ) ),
		'returns'        => array( 'Returns', $returns ),
		'privacy-policy' => array( 'Privacy Policy', $privacy ),
		'contact'        => array( 'Contact', $i['email'] . ( $i['insta'] ? "\n\nInstagram: @" . $i['insta'] : '' ) ),
	);
}

/** Writes the pages. Returns the titles of pages left alone because the owner changed them by hand. */
function mta_info_write( $force = false ) {
	$i    = mta_info();
	$kept = array();
	if ( '' === $i['name'] ) {
		return $kept;
	}
	$made = (array) get_option( 'mta_shop_made', array() );
	foreach ( mta_info_pages( $i ) as $slug => $page ) {
		$p    = get_page_by_path( $slug );
		$live = $p && 'publish' === $p->post_status;
		$now  = $live ? mta_text( $p->post_content ) : '';
		if ( ! $force && '' !== $now && ( ! isset( $made[ $slug ] ) || $made[ $slug ] !== md5( $now ) ) ) {
			$kept[] = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );
			continue;
		}
		$data = array( 'post_type' => 'page', 'post_name' => $slug, 'post_status' => 'publish', 'post_title' => $page[0], 'post_content' => mta_st_html( $page[1] ) );
		if ( $p ) {
			$data['ID'] = $p->ID;
		}
		$id = wp_insert_post( wp_slash( $data ), true );
		if ( ! is_wp_error( $id ) ) {
			$made[ $slug ] = md5( mta_text( get_post( $id )->post_content ) );
		}
	}
	update_option( 'mta_shop_made', $made, false );
	return $kept;
}

function mta_st_info() {
	return mta_info();
}

function mta_st_info_save( WP_REST_Request $r ) {
	$b   = (array) $r->get_json_params();
	$num = function ( $v ) {
		return (int) preg_replace( '/[^\d]/', '', mb_convert_kana( (string) $v, 'n' ) );
	};
	$i = array();
	foreach ( array( 'name', 'rep', 'phone', 'hours', 'email', 'insta', 'license', 'pay' ) as $k ) {
		$i[ $k ] = trim( sanitize_text_field( (string) ( isset( $b[ $k ] ) ? $b[ $k ] : '' ) ) );
	}
	$i['address'] = trim( sanitize_textarea_field( (string) ( isset( $b['address'] ) ? $b['address'] : '' ) ) );
	$i['insta']   = ltrim( preg_replace( '#^https?://(www\.)?instagram\.com/|[/?].*$#', '', $i['insta'] ), '@' );
	$i['days']    = min( 60, max( 1, $num( isset( $b['days'] ) ? $b['days'] : 7 ) ) );
	$i['back']    = min( 60, max( 1, $num( isset( $b['back'] ) ? $b['back'] : 7 ) ) );
	foreach ( array( 'name' => '販売事業者の氏名', 'address' => '住所', 'phone' => '電話番号', 'email' => 'メールアドレス', 'pay' => '支払い方法' ) as $k => $label ) {
		if ( '' === $i[ $k ] ) {
			return mta_st_err( $label . 'を入力してください。' );
		}
	}
	if ( ! is_email( $i['email'] ) ) {
		return mta_st_err( 'メールアドレスを確認してください。' );
	}
	update_option( 'mta_shop_info', $i, false );
	return array( 'ok' => true, 'kept' => mta_info_write( ! empty( $b['force'] ) ) );
}
