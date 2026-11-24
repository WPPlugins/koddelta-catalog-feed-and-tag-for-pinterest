<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pinterest Tag: ön yüzde yalnızca sayfada zaten olan veriyle olay basar.
 * JS üreten fonksiyonlar saftır; WordPress'e dokunan kısım ince tutulmuştur.
 */
class FATP_Tag {

	const SESSION_KEY = 'fatp_pending';
	const META_SENT   = '_fatp_tag_sent';
	const LOADER      = '!function(e){if(!window.pintrk){window.pintrk=function(){window.pintrk.queue.push(Array.prototype.slice.call(arguments))};var n=window.pintrk;n.queue=[],n.version="3.0";var t=document.createElement("script");t.async=!0,t.src=e;var r=document.getElementsByTagName("script")[0];r.parentNode.insertBefore(t,r)}}("https://s.pinimg.com/ct/core.js");';

	/** Çerez izni: WP Consent API varsa pazarlama onayına bakar; filtre ile geçersiz kılınabilir. */
	public static function allowed() {
		$ok = true;
		if ( function_exists( 'wp_has_consent' ) ) {
			$ok = wp_has_consent( 'marketing' );
		}
		return (bool) apply_filters( 'fatp_tag_allowed', $ok );
	}

	public static function init() {
		if ( is_admin() || '' === (string) fatp_get_setting( 'tag_id' ) ) {
			return;
		}
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'queue_add_to_cart' ), 10, 4 );
		add_action( 'wp_footer', array( __CLASS__, 'print_tag' ), 20 );
	}

	/* ---------- saf üreticiler ---------- */

	/** JSON, </script> güvenli. */
	public static function js_json( $data ) {
		return wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/** Tek olay satırı. */
	public static function event_js( $name, array $data ) {
		return "pintrk('track', '" . $name . "', " . self::js_json( $data ) . ');';
	}

	/** E-posta -> sha256 (küçük harf, kırpılmış). Boşsa ''. */
	public static function hash_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		return '' === $email ? '' : hash( 'sha256', $email );
	}

	public static function line_item( $id, $name, $price, $qty = 0 ) {
		$item = array(
			'product_id'    => (string) $id,
			'product_name'  => (string) $name,
			'product_price' => (float) number_format( (float) $price, 2, '.', '' ),
		);
		if ( $qty > 0 ) {
			$item['product_quantity'] = (int) $qty;
		}
		return $item;
	}

	/**
	 * Sayfa betimleyicisinden olay listesi: [ [ad, veri], ... ].
	 *
	 * $page: type (product|category|search|none), currency, product [id,name,price],
	 *        query, order [id,total,qty,items[]], pending [ [ad, veri], ... ].
	 * $uuid: event_id üreten callable.
	 */
	public static function page_events( array $page, $uuid ) {
		$events = array();
		$cur    = isset( $page['currency'] ) ? $page['currency'] : 'USD';
		$type   = isset( $page['type'] ) ? $page['type'] : 'none';

		if ( 'product' === $type && ! empty( $page['product'] ) ) {
			$p        = $page['product'];
			$events[] = array(
				'pagevisit',
				array(
					'event_id'   => call_user_func( $uuid ),
					'currency'   => $cur,
					'value'      => (float) number_format( (float) $p['price'], 2, '.', '' ),
					'line_items' => array( self::line_item( $p['id'], $p['name'], $p['price'] ) ),
				),
			);
		} elseif ( 'category' === $type ) {
			$events[] = array( 'viewcategory', array( 'event_id' => call_user_func( $uuid ) ) );
		} elseif ( 'search' === $type ) {
			$events[] = array(
				'search',
				array(
					'event_id'     => call_user_func( $uuid ),
					'search_query' => isset( $page['query'] ) ? (string) $page['query'] : '',
				),
			);
		}

		if ( ! empty( $page['order'] ) ) {
			$o        = $page['order'];
			$events[] = array(
				'checkout',
				array(
					'event_id'       => 'order_' . $o['id'],
					'order_id'       => (string) $o['id'],
					'value'          => (float) number_format( (float) $o['total'], 2, '.', '' ),
					'order_quantity' => (int) $o['qty'],
					'currency'       => ! empty( $o['currency'] ) ? $o['currency'] : $cur,
					'line_items'     => $o['items'],
				),
			);
		}

		foreach ( isset( $page['pending'] ) ? (array) $page['pending'] : array() as $ev ) {
			$events[] = $ev;
		}
		return $events;
	}

	/** Saf: olay listesinde checkout var mı. */
	public static function has_checkout( array $events ) {
		foreach ( $events as $ev ) {
			if ( 'checkout' === $ev[0] ) {
				return true;
			}
		}
		return false;
	}

	/** Eklenen ürün için addtocart olayı. */
	public static function add_to_cart_event( $id, $name, $price, $qty, $currency, $event_id ) {
		$qty = max( 1, (int) $qty );
		return array(
			'addtocart',
			array(
				'event_id'       => $event_id,
				'value'          => (float) number_format( (float) $price * $qty, 2, '.', '' ),
				'order_quantity' => $qty,
				'currency'       => $currency,
				'line_items'     => array( self::line_item( $id, $name, $price, $qty ) ),
			),
		);
	}

	/** Betiğin tamamı (script etiketi hariç). $tag_id boşsa ''. */
	public static function build_js( $tag_id, $email_hash, array $events ) {
		$tag_id = preg_replace( '/\D+/', '', (string) $tag_id );
		if ( '' === $tag_id ) {
			return '';
		}
		$lines   = array( self::LOADER );
		$lines[] = '' === $email_hash
			? "pintrk('load', '" . $tag_id . "');"
			: "pintrk('load', '" . $tag_id . "', {em: '" . $email_hash . "'});";
		$lines[] = "pintrk('page');";
		foreach ( $events as $ev ) {
			$lines[] = self::event_js( $ev[0], $ev[1] );
		}
		return implode( "\n", $lines );
	}

	/* ---------- sipariş: bir kez ---------- */

	/**
	 * Teşekkür sayfası siparişinin olay verisi; daha önce basıldıysa null.
	 * Başarıyla dönerse siparişe _fatp_tag_sent işlenir (aynı sayfa yenilenince tekrar basılmaz).
	 */
	public static function consume_order( $order ) {
		if ( ! $order || $order->get_meta( self::META_SENT ) ) {
			return null;
		}
		$items = array();
		$qty   = 0;
		foreach ( $order->get_items() as $it ) {
			$id    = $it->get_variation_id() ? $it->get_variation_id() : $it->get_product_id();
			$q     = max( 1, (int) $it->get_quantity() );
			$qty  += $q;
			$items[] = self::line_item( $id, $it->get_name(), (float) $it->get_total() / $q, $q );
		}
		$order->update_meta_data( self::META_SENT, 1 );
		$order->save();
		return array(
			'id'       => $order->get_id(),
			'total'    => $order->get_total(),
			'qty'      => $qty,
			'items'    => $items,
			'currency' => $order->get_currency(),
		);
	}

	/**
	 * Sunucu tarafı (CAPI) aynı event_id ile dinleyebilsin diye olayı duyurur.
	 * addtocart eklenme anında, pagevisit basıldığı anda duyurulur (bir kez).
	 */
	public static function emit( $name, array $data ) {
		do_action( 'fatp_tag_event', $name, $data );
	}

	/* ---------- WordPress'e bağlı ince katman ---------- */

	/** woocommerce_add_to_cart: olayı oturuma yazar, sonraki sayfada basılır. */
	public static function queue_add_to_cart( $cart_key, $product_id, $quantity, $variation_id ) {
		if ( ! self::allowed() || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$id = $variation_id ? $variation_id : $product_id;
		$p  = wc_get_product( $id );
		if ( ! $p ) {
			return;
		}
		$pending   = (array) WC()->session->get( self::SESSION_KEY, array() );
		$ev        = self::add_to_cart_event( $id, $p->get_name(), $p->get_price(), $quantity, get_woocommerce_currency(), wp_generate_uuid4() );
		$pending[] = $ev;
		self::emit( $ev[0], $ev[1] );
		WC()->session->set( self::SESSION_KEY, array_slice( $pending, -10 ) );
		if ( method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
			WC()->session->set_customer_session_cookie( true );
		}
	}

	/**
	 * Varyasyonlu ürün sayfası için feed'deki bir varyasyonu seçer: önce varsayılan
	 * nitelikler, yoksa ilk satın alınabilir varyasyon. Bulunamazsa ana ürün.
	 *
	 * @param WC_Product $main Varyasyonlu ürün.
	 * @return WC_Product
	 */
	public static function feed_variation( $main ) {
		$id = 0;
		if ( class_exists( 'WC_Data_Store' ) ) {
			$defaults = (array) $main->get_default_attributes();
			if ( $defaults ) {
				$attrs = array();
				foreach ( $defaults as $k => $v ) {
					$attrs[ 'attribute_' . sanitize_title( $k ) ] = $v;
				}
				$id = (int) WC_Data_Store::load( 'product' )->find_matching_product_variation( $main, $attrs );
			}
		}
		if ( ! $id ) {
			foreach ( (array) $main->get_children() as $child ) {
				$v = wc_get_product( $child );
				if ( $v && $v->is_purchasable() && '' !== (string) $v->get_price() ) {
					$id = (int) $child;
					break;
				}
			}
		}
		$v = $id ? wc_get_product( $id ) : false;
		return $v ? $v : $main;
	}

	public static function print_tag() {
		$tag_id = (string) fatp_get_setting( 'tag_id' );
		if ( '' === $tag_id || ! self::allowed() ) {
			return;
		}
		$page        = array( 'type' => 'none', 'currency' => get_woocommerce_currency() );
		$guest_email = '';

		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			$order_id = absint( get_query_var( 'order-received' ) );
			$order    = $order_id ? wc_get_order( $order_id ) : false;
			$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( $order && hash_equals( (string) $order->get_order_key(), $key ) ) {
				$page['order'] = self::consume_order( $order );
				$guest_email   = (string) $order->get_billing_email();
			}
		} elseif ( is_product() ) {
			$p = wc_get_product( get_queried_object_id() );
			if ( $p && $p->is_type( 'variable' ) ) {
				// Feed'de yalnız varyasyon satırları var; olay kimliği feed kimliğiyle eşleşmeli.
				$p = self::feed_variation( $p );
			}
			if ( $p ) {
				$page['type']    = 'product';
				$page['product'] = array( 'id' => $p->get_id(), 'name' => $p->get_name(), 'price' => $p->get_price() );
			}
		} elseif ( is_product_category() ) {
			$page['type'] = 'category';
		} elseif ( is_search() ) {
			$page['type']  = 'search';
			$page['query'] = get_search_query();
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			$page['pending'] = (array) WC()->session->get( self::SESSION_KEY, array() );
			if ( $page['pending'] ) {
				WC()->session->set( self::SESSION_KEY, array() );
			}
		}

		$email = '';
		if ( is_user_logged_in() ) {
			$u     = wp_get_current_user();
			$email = self::hash_email( $u->user_email );
		} elseif ( '' !== $guest_email ) {
			$email = self::hash_email( $guest_email );
		}
		$events = self::page_events( $page, 'wp_generate_uuid4' );
		foreach ( $events as $ev ) {
			if ( 'pagevisit' === $ev[0] ) {
				self::emit( $ev[0], $ev[1] );
			}
		}
		// Durum sayfası için son checkout zamanı; yalnız checkout'ta yazılır (her istekte değil).
		if ( self::has_checkout( $events ) ) {
			update_option( 'fatp_tag_last', array( 'time' => time(), 'event' => 'checkout' ), false );
		}
		$js = self::build_js( $tag_id, $email, $events );
		if ( '' !== $js ) {
			wp_print_inline_script_tag( $js, array( 'id' => 'fatp-pinterest-tag' ) );
		}
	}
}
