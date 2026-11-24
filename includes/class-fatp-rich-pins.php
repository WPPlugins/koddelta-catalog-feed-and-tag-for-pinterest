<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ürün sayfası meta etiketleri (Rich Pins) ve isteğe bağlı Pinterest Save düğmesi.
 * Etiket listesini üreten fonksiyonlar saftır; WordPress'e dokunan kısım ince tutulmuştur.
 */
class FATP_Rich_Pins {

	const PINIT = 'https://assets.pinterest.com/js/pinit.js';

	public static function init() {
		if ( is_admin() ) {
			return;
		}
		if ( fatp_get_setting( 'rich_pins' ) ) {
			// SEO eklentileri head'e kendi etiketlerini basar; fiyat etiketleri onlardan sonra gelsin.
			add_action( 'wp_head', array( __CLASS__, 'print_meta' ), 20 );
		}
		if ( fatp_get_setting( 'save_button' ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'print_save_button' ), 20 );
		}
	}

	/** Bilinen SEO eklentilerinden biri açık mı (Open Graph etiketlerini onlar basar). */
	public static function seo_active() {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || class_exists( 'The_SEO_Framework\Load' );
	}

	/** Woo stok durumu -> product:availability değeri. */
	public static function availability( $status ) {
		$map = array(
			'instock'     => 'in stock',
			'outofstock'  => 'out of stock',
			'onbackorder' => 'preorder',
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : 'in stock';
	}

	/**
	 * Saf: etiket listesi [ [property, içerik], ... ].
	 *
	 * $d: price, currency, stock (Woo stok durumu), title, description, url, image, site_name.
	 * Fiyat etiketleri her zaman; og:* yalnız $seo_active false iken. Boş değerli etiket atlanır.
	 *
	 * @param array $d          Ürün verisi.
	 * @param bool  $seo_active SEO eklentisi var mı.
	 * @return array
	 */
	public static function tags( array $d, $seo_active ) {
		$g   = static function ( $k ) use ( $d ) {
			return isset( $d[ $k ] ) ? (string) $d[ $k ] : '';
		};
		$price = '' === $g( 'price' ) ? '' : number_format( (float) $g( 'price' ), 2, '.', '' );
		$tags  = array(
			array( 'product:price:amount', $price ),
			array( 'product:price:currency', $g( 'currency' ) ),
			array( 'og:price:amount', $price ),
			array( 'og:price:currency', $g( 'currency' ) ),
			array( 'product:availability', self::availability( $g( 'stock' ) ) ),
		);
		if ( ! $seo_active ) {
			$tags[] = array( 'og:type', 'product' );
			$tags[] = array( 'og:title', $g( 'title' ) );
			$tags[] = array( 'og:description', $g( 'description' ) );
			$tags[] = array( 'og:url', $g( 'url' ) );
			$tags[] = array( 'og:image', $g( 'image' ) );
			$tags[] = array( 'og:site_name', $g( 'site_name' ) );
		}
		return array_values(
			array_filter(
				$tags,
				static function ( $t ) {
					return '' !== $t[1];
				}
			)
		);
	}

	/** Saf: etiket listesi -> kaçışlı <meta> satırları. */
	public static function html( array $tags ) {
		$h = '';
		foreach ( $tags as $t ) {
			$h .= '<meta property="' . esc_attr( $t[0] ) . '" content="' . esc_attr( $t[1] ) . '" />' . "\n";
		}
		return $h;
	}

	/** Saf: pinit.js betiğinin öznitelikleri. */
	public static function save_button_attrs() {
		return array(
			'src'            => self::PINIT,
			'async'          => true,
			'data-pin-hover' => 'true',
		);
	}

	/** wp_head: tekil ürün sayfasında fiyat/stok etiketleri. Çerez iznine bağlı değil. */
	public static function print_meta() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$p = wc_get_product( get_queried_object_id() );
		if ( ! $p ) {
			return;
		}
		$image = wp_get_attachment_url( $p->get_image_id() );
		$desc  = FATP_Feed_Row::clean( $p->get_short_description() ? $p->get_short_description() : $p->get_description(), 300 );
		$tags  = self::tags(
			array(
				'price'       => $p->get_price(),
				'currency'    => get_woocommerce_currency(),
				'stock'       => $p->get_stock_status(),
				'title'       => $p->get_name(),
				'description' => $desc,
				'url'         => get_permalink( $p->get_id() ),
				'image'       => $image ? $image : '',
				'site_name'   => get_bloginfo( 'name' ),
			),
			self::seo_active()
		);
		echo self::html( $tags ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() kaçışlar.
	}

	/** wp_footer: Save düğmesi betiği; Tag ile aynı çerez izni kontrolü. */
	public static function print_save_button() {
		if ( ! function_exists( 'is_product' ) || ! is_product() || ! FATP_Tag::allowed() ) {
			return;
		}
		wp_print_script_tag( self::save_button_attrs() );
	}
}
