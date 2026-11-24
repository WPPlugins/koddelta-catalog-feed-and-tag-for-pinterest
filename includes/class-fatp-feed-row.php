<?php
defined( 'ABSPATH' ) || exit;

/**
 * Saf eşleme: ürün nesnesi -> feed satırları. Veritabanına yalnızca $ctx içindeki
 * kancalar üzerinden dokunur; testte taklit nesne ve kanca verilir.
 */
class FATP_Feed_Row {

	/** Feed sütunları, yazıcı bu sırayı kullanır. */
	public static function columns() {
		return apply_filters( 'fatp_feed_columns', array( 'id', 'title', 'description', 'link', 'image_link', 'price', 'availability', 'sale_price', 'item_group_id', 'additional_image_link', 'brand', 'condition', 'product_type' ) );
	}

	/**
	 * Bir ürün için sonuç listesi döner. Her öğe ya satır dizisidir ya da
	 * ['skip' => neden, 'id' => ürün kimliği]. Varyasyonlu üründe varyasyon başına bir öğe.
	 *
	 * $ctx: currency, include_out_of_stock, brand_attribute, permalink (callable $p),
	 *       category_path (callable $p), image_url (callable $id), get_product (callable $id),
	 *       exclude (callable $p: neden metni ya da '').
	 *
	 * @param object $p   Ürün.
	 * @param array  $ctx Bağlam.
	 * @return array
	 */
	public static function from_product( $p, $ctx ) {
		$ctx = array_merge(
			array(
				'currency'             => 'USD',
				'include_out_of_stock' => false,
				'brand_attribute'      => '',
				'permalink'            => array( __CLASS__, 'product_link' ),
				'category_path'        => array( __CLASS__, 'product_category_path' ),
				'image_url'            => 'wp_get_attachment_url',
				'get_product'          => 'wc_get_product',
				'exclude'              => static function () {
					return '';
				},
			),
			$ctx
		);

		$why = (string) call_user_func( $ctx['exclude'], $p );
		if ( '' !== $why ) {
			return array( array( 'skip' => $why, 'id' => (string) $p->get_id() ) );
		}

		if ( 'variable' === $p->get_type() ) {
			$reason = self::parent_skip( $p );
			if ( $reason ) {
				return array( array( 'skip' => $reason, 'id' => (string) $p->get_id() ) );
			}
			$out = array();
			foreach ( (array) $p->get_children() as $child_id ) {
				$v = call_user_func( $ctx['get_product'], $child_id );
				if ( ! $v ) {
					continue;
				}
				$out[] = self::build( $v, $ctx, $p );
			}
			return $out ? $out : array( array( 'skip' => 'no_variations', 'id' => (string) $p->get_id() ) );
		}

		return array( self::build( $p, $ctx, null ) );
	}

	private static function parent_skip( $p ) {
		if ( 'publish' !== $p->get_status() ) {
			return 'not_published';
		}
		if ( 'hidden' === $p->get_catalog_visibility() ) {
			return 'hidden';
		}
		return '';
	}

	/**
	 * Tek satır ya da atlama. $main varyasyonda ana üründür.
	 */
	private static function build( $p, $ctx, $main ) {
		$id   = (string) $p->get_id();
		$skip = static function ( $reason ) use ( $id ) {
			return array( 'skip' => $reason, 'id' => $id );
		};
		$top = $main ? $main : $p;

		if ( 'publish' !== $p->get_status() ) {
			return $skip( 'not_published' );
		}
		if ( ! $main ) {
			$reason = self::parent_skip( $p );
			if ( $reason ) {
				return $skip( $reason );
			}
		}

		$regular = (float) $p->get_regular_price();
		if ( $regular <= 0 ) {
			$regular = (float) $p->get_price();
		}
		if ( $regular <= 0 ) {
			return $skip( 'no_price' );
		}

		$image_id = $p->get_image_id();
		if ( ! $image_id && $main ) {
			$image_id = $main->get_image_id();
		}
		$image = $image_id ? call_user_func( $ctx['image_url'], $image_id ) : '';
		if ( ! $image ) {
			return $skip( 'no_image' );
		}

		$status = $p->get_stock_status();
		if ( 'outofstock' === $status && empty( $ctx['include_out_of_stock'] ) ) {
			return $skip( 'out_of_stock' );
		}
		$map = array(
			'instock'     => 'in stock',
			'outofstock'  => 'out of stock',
			'onbackorder' => 'preorder',
		);

		$title = self::clean( $p->get_name(), 500 );
		$desc  = $p->get_description();
		if ( '' === trim( (string) $desc ) ) {
			$desc = $p->get_short_description();
		}
		if ( '' === trim( (string) $desc ) && $main ) {
			$desc = $main->get_description();
			if ( '' === trim( (string) $desc ) ) {
				$desc = $main->get_short_description();
			}
		}
		$desc = self::clean( $desc, 10000 );
		if ( '' === $desc ) {
			$desc = $title;
		}

		$cur  = ' ' . $ctx['currency'];
		$row  = array(
			'id'                    => $id,
			'title'                 => $title,
			'description'           => $desc,
			'link'                  => (string) call_user_func( $ctx['permalink'], $p ),
			'image_link'            => $image,
			'price'                 => number_format( $regular, 2, '.', '' ) . $cur,
			'availability'          => isset( $map[ $status ] ) ? $map[ $status ] : 'in stock',
			'sale_price'            => '',
			'item_group_id'         => $main ? (string) $main->get_id() : '',
			'additional_image_link' => '',
			'brand'                 => '',
			'condition'             => 'new',
			'product_type'          => (string) call_user_func( $ctx['category_path'], $top ),
		);

		if ( $p->is_on_sale() && (float) $p->get_sale_price() > 0 && (float) $p->get_sale_price() < $regular ) {
			$row['sale_price'] = number_format( (float) $p->get_sale_price(), 2, '.', '' ) . $cur;
		}

		$extra = array();
		foreach ( array_slice( (array) $top->get_gallery_image_ids(), 0, 10 ) as $gid ) {
			$url = call_user_func( $ctx['image_url'], $gid );
			if ( $url ) {
				$extra[] = $url;
			}
		}
		$row['additional_image_link'] = implode( ',', $extra );

		if ( ! empty( $ctx['brand_attribute'] ) ) {
			$row['brand'] = self::clean( $top->get_attribute( $ctx['brand_attribute'] ), 100 );
		}

		return apply_filters( 'fatp_feed_row', $row, $p, $top );
	}

	/** Ürün bağlantısı; varyasyonda Woo ana ürün adresini nitelik sorgusuyla verir. */
	public static function product_link( $p ) {
		if ( method_exists( $p, 'get_permalink' ) ) {
			return $p->get_permalink();
		}
		return get_permalink( $p->get_id() );
	}

	/** İlk kategorinin üst > alt yolu, en çok 4 düzey. Woo yoksa ''. */
	public static function product_category_path( $p ) {
		if ( ! function_exists( 'wc_get_product_term_ids' ) || ! function_exists( 'get_ancestors' ) || ! function_exists( 'get_term' ) ) {
			return '';
		}
		$ids = wc_get_product_term_ids( $p->get_id(), 'product_cat' );
		if ( empty( $ids ) ) {
			return '';
		}
		$first = (int) reset( $ids );
		$chain = array_merge( array_reverse( get_ancestors( $first, 'product_cat' ) ), array( $first ) );
		$names = array();
		foreach ( array_slice( $chain, 0, 4 ) as $term_id ) {
			$t = get_term( $term_id, 'product_cat' );
			if ( $t && ! is_wp_error( $t ) ) {
				$names[] = $t->name;
			}
		}
		return self::clean( implode( ' > ', $names ), 750 );
	}

	/**
	 * Saf: satır feed'e girecek ama Pinterest'te daha iyi görünebilir. Kod listesi döner.
	 * Başlık satırda zaten 500'e kırpıldığı için 500 karakter = kırpılmış sayılır.
	 *
	 * @param array    $row         Feed satırı.
	 * @param int|null $image_width Ana görselin piksel genişliği; bilinmiyorsa null.
	 * @return array
	 */
	public static function warnings( array $row, $image_width = null ) {
		$codes = array();
		$title = isset( $row['title'] ) ? (string) $row['title'] : '';
		$desc  = isset( $row['description'] ) ? trim( (string) $row['description'] ) : '';
		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $title, 'UTF-8' ) : strlen( $title );
		if ( $len >= 500 ) {
			$codes[] = 'long_title';
		}
		// Açıklama boşsa satır eşlemesi başlığı açıklama yapar.
		if ( '' === $desc || $desc === $title ) {
			$codes[] = 'no_description';
		}
		foreach ( array( 'link', 'image_link' ) as $k ) {
			if ( 0 !== strpos( isset( $row[ $k ] ) ? (string) $row[ $k ] : '', 'https://' ) ) {
				$codes[] = 'not_https';
				break;
			}
		}
		if ( null !== $image_width && (int) $image_width > 0 && (int) $image_width < 600 ) {
			$codes[] = 'small_image';
		}
		if ( '' === trim( isset( $row['brand'] ) ? (string) $row['brand'] : '' ) ) {
			$codes[] = 'no_brand';
		}
		return $codes;
	}

	/**
	 * HTML'siz, boşlukları tekleştirilmiş, en çok $max karakterlik metin.
	 */
	public static function clean( $text, $max ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max, 'UTF-8' );
		}
		return substr( $text, 0, $max );
	}
}
