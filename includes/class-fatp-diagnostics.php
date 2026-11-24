<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tanı sayfası (WooCommerce > Feed & Tag Status): son üretim, atlanan ürünler, feed adresi, Tag, son CAPI yanıtları.
 */
class FATP_Diagnostics {

	const PAGE = 'fatp-status';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_fatp_generate_now', array( __CLASS__, 'handle_generate' ) );
		add_action( 'admin_post_fatp_new_key', array( __CLASS__, 'handle_new_key' ) );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Feed & Tag Status', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			__( 'Feed & Tag Status', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/** Atlanma nedeni -> okunur ad. */
	public static function reason_label( $reason ) {
		$map = array(
			'no_image'      => __( 'No image', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'no_price'      => __( 'No price', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'not_published' => __( 'Not published', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'hidden'        => __( 'Hidden from catalog', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'out_of_stock'  => __( 'Out of stock', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'no_variations' => __( 'No variations', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'excluded'      => __( 'Excluded category', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
		);
		return isset( $map[ $reason ] ) ? $map[ $reason ] : $reason;
	}

	/** Uyarı kodu -> ne yapılacağını söyleyen kısa metin. */
	public static function warning_label( $code ) {
		$map = array(
			'long_title'     => __( 'Title is longer than 500 characters and was cut. Shorten it.', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'no_description' => __( 'No description. Add one so Pinterest can match searches.', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'not_https'      => __( 'Product or image link is not https. Pinterest may reject it.', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'small_image'    => __( 'Image is smaller than 600px. Pinterest shows larger images better.', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'no_brand'       => __( 'No brand. Set the brand attribute slug in the settings.', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : $code;
	}

	/**
	 * Saf: feed sağlığı. Boş liste = sağlıklı.
	 *
	 * $state: status (time, count, skipped), file_ok (bool: dosya var ve okunuyor), now (unix zamanı).
	 *
	 * @param array $state Durum.
	 * @return array Liste: ['level' => error|warning, 'message' => metin].
	 */
	public static function feed_health( array $state ) {
		$st  = ! empty( $state['status'] ) ? $state['status'] : array();
		$out = array();
		if ( ! $st ) {
			return $out;
		}
		$count   = (int) ( isset( $st['count'] ) ? $st['count'] : 0 );
		$skipped = (int) array_sum( isset( $st['skipped'] ) ? (array) $st['skipped'] : array() );
		$now     = isset( $state['now'] ) ? (int) $state['now'] : time();
		if ( 0 === $count ) {
			$out[] = array( 'level' => 'error', 'message' => __( 'The feed is empty. Pinterest will reject it.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) );
		} elseif ( empty( $state['file_ok'] ) ) {
			$out[] = array( 'level' => 'error', 'message' => __( 'The feed file is missing or unreadable. Generate it again.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) );
		}
		if ( $now - (int) $st['time'] > 2 * DAY_IN_SECONDS ) {
			$out[] = array( 'level' => 'warning', 'message' => __( 'The feed has not been updated for 2 days. Check that WP-Cron runs.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) );
		}
		if ( $count + $skipped > 0 && $skipped * 2 > $count + $skipped ) {
			$out[] = array( 'level' => 'warning', 'message' => __( 'More than half of your products are left out of the feed. See the list below.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) );
		}
		return $out;
	}

	/** Saf: sağlık listesi -> yeşil/sarı/kırmızı kutu (kaçışlı HTML). */
	public static function health_html( array $health ) {
		$level = 'ok';
		foreach ( $health as $m ) {
			if ( 'error' === $m['level'] ) {
				$level = 'error';
			} elseif ( 'ok' === $level ) {
				$level = 'warning';
			}
		}
		$color = array( 'ok' => '#00a32a', 'warning' => '#dba617', 'error' => '#d63638' );
		$h     = '<div class="fatp-health fatp-health-' . $level . '" style="border-left:4px solid ' . $color[ $level ] . ';background:#fff;padding:.6em 1em;margin:1em 0">';
		if ( ! $health ) {
			return $h . '<strong>' . esc_html__( 'Feed is healthy', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</strong></div>';
		}
		foreach ( $health as $m ) {
			$h .= '<p style="margin:.4em 0">' . esc_html( $m['message'] ) . '</p>';
		}
		return $h . '</div>';
	}

	/** Pinterest Tag bölümü (kaçışlı HTML). $tag: id, consent (bool), last (['time'] ya da boş). */
	public static function tag_html( array $tag ) {
		$h  = '<h2>' . esc_html__( 'Pinterest Tag', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</h2><table class="widefat striped"><tbody>';
		$h .= '<tr><th>' . esc_html__( 'Tag ID', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><td>' . ( '' === (string) $tag['id'] ? esc_html__( 'Not set', 'koddelta-catalog-feed-and-tag-for-pinterest' ) : esc_html( (string) $tag['id'] ) ) . '</td></tr>';
		$h .= '<tr><th>' . esc_html__( 'Consent mode', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><td>' . ( ! empty( $tag['consent'] ) ? esc_html__( 'WP Consent API found. The Tag waits for marketing consent.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) : esc_html__( 'No consent plugin found. The Tag loads for every visitor.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ) . '</td></tr>';
		$last = ! empty( $tag['last']['time'] )
			? esc_html( gmdate( 'Y-m-d H:i:s', (int) $tag['last']['time'] ) . ' UTC' )
			: esc_html__( 'never', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '<br /><span class="description">' . esc_html__( 'Place a test order to check that conversions are sent.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</span>';
		$h  .= '<tr><th>' . esc_html__( 'Last checkout event', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><td>' . $last . '</td></tr>';
		$h  .= '<tr><th>' . esc_html__( 'Check the Tag', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><td><a href="https://chromewebstore.google.com/detail/pinterest-tag-helper/gajphfoedmhmhgbbmkhifmeoknjnkdfi" target="_blank" rel="noopener">' . esc_html__( 'Pinterest Tag Helper extension', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a></td></tr>';
		return $h . '</tbody></table>';
	}

	/**
	 * Saf: durum dizisi -> tablo HTML'i.
	 *
	 * $s: status [time,duration,count,skipped], samples (liste: title, reason, edit_url), feed_url, tag_id, pro (bool), capi_log (liste).
	 */
	public static function render_html( array $s ) {
		$st   = ! empty( $s['status'] ) ? $s['status'] : array();
		$h    = isset( $s['health'] ) ? self::health_html( (array) $s['health'] ) : '';
		$h   .= '<h2>' . esc_html__( 'Feed', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</h2>';
		$h   .= '<table class="widefat striped"><tbody>';
		$last = $st
			? esc_html( gmdate( 'Y-m-d H:i:s', (int) $st['time'] ) . ' UTC (' . $st['duration'] . ' s)' )
			: esc_html__( 'Not generated yet.', 'koddelta-catalog-feed-and-tag-for-pinterest' );
		$h   .= '<tr><th>' . esc_html__( 'Last run', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><td>' . $last . '</td></tr>';
		$h   .= '<tr><th>' . esc_html__( 'Products in feed', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><td>' . esc_html( $st ? (string) $st['count'] : '0' ) . '</td></tr>';
		$h   .= '<tr><th>' . esc_html__( 'Feed URL', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><td><input type="text" id="fatp-feed-url" class="large-text" value="' . esc_attr( $s['feed_url'] ) . '" /> <button type="button" class="button fatp-copy" data-target="fatp-feed-url">' . esc_html__( 'Copy', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</button></td></tr>';
		$tag  = '' === (string) $s['tag_id']
			? esc_html__( 'Not set', 'koddelta-catalog-feed-and-tag-for-pinterest' )
			: esc_html( sprintf( /* translators: %s: Tag ID */ __( 'Set (ID %s)', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $s['tag_id'] ) );
		$h   .= '<tr><th>' . esc_html__( 'Pinterest Tag', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><td>' . $tag . '</td></tr>';
		$h   .= '</tbody></table>';

		$h .= '<h2>' . esc_html__( 'Skipped products', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</h2>';
		if ( empty( $st['skipped'] ) ) {
			$h .= '<p>' . esc_html__( 'None.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>';
		} else {
			$h .= '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Reason', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'Count', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th></tr></thead><tbody>';
			foreach ( $st['skipped'] as $reason => $n ) {
				$h .= '<tr><td>' . esc_html( self::reason_label( $reason ) ) . '</td><td>' . esc_html( (string) $n ) . '</td></tr>';
			}
			$h .= '</tbody></table>';
		}

		$left = array();
		$warn = array();
		foreach ( ! empty( $s['samples'] ) ? $s['samples'] : array() as $e ) {
			if ( isset( $e['kind'] ) && 'warn' === $e['kind'] ) {
				$warn[] = $e;
			} else {
				$left[] = $e;
			}
		}
		if ( $left || $warn ) {
			$h .= '<h2>' . esc_html__( 'Products to fix', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</h2>';
		}
		if ( $left ) {
			$h .= '<h3>' . esc_html__( 'Left out of the feed', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</h3>';
			$h .= self::samples_table( $left, 'reason_label' );
		}
		if ( $warn ) {
			$h .= '<h3>' . esc_html__( 'Will be accepted, but could do better', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</h3>';
			$h .= self::samples_table( $warn, 'warning_label' );
			if ( ! empty( $st['warnings'] ) ) {
				$h .= '<table class="widefat striped" style="margin-top:1em"><thead><tr><th>' . esc_html__( 'Issue', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'Count', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th></tr></thead><tbody>';
				foreach ( $st['warnings'] as $code => $n ) {
					$h .= '<tr><td>' . esc_html( self::warning_label( $code ) ) . '</td><td>' . esc_html( (string) $n ) . '</td></tr>';
				}
				$h .= '</tbody></table>';
			}
		}

		if ( isset( $s['tag'] ) ) {
			$h .= self::tag_html( (array) $s['tag'] );
		}

		$h .= '<h2>' . esc_html__( 'Conversions API', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</h2>';
		if ( empty( $s['pro'] ) ) {
			$h .= FATP_Settings::pro_pitch_html();
		} elseif ( empty( $s['capi_log'] ) ) {
			$h .= '<p>' . esc_html__( 'No responses yet.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>';
		} else {
			$h .= '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'Order', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'HTTP', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'Attempt', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'Response', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( array_reverse( $s['capi_log'] ), 0, 20 ) as $e ) {
				$h .= '<tr><td>' . esc_html( gmdate( 'Y-m-d H:i:s', (int) $e['time'] ) . ' UTC' ) . '</td><td>' . esc_html( $e['order_id'] ? (string) $e['order_id'] : '-' ) . '</td><td>' . esc_html( (string) $e['code'] ) . '</td><td>' . esc_html( (string) $e['attempt'] ) . '</td><td>' . esc_html( $e['message'] ) . '</td></tr>';
			}
			$h .= '</tbody></table>';
		}
		return $h;
	}

	/** Örnek tablosu (kaçışlı HTML); $label_fn: reason_label ya da warning_label. */
	private static function samples_table( array $rows, $label_fn ) {
		$h = '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Product', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'Reason', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $e ) {
			$edit = ! empty( $e['edit_url'] ) ? '<a href="' . esc_url( $e['edit_url'] ) . '">' . esc_html__( 'Edit', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a>' : '';
			$h   .= '<tr><td>' . esc_html( $e['title'] ) . '</td><td>' . esc_html( self::$label_fn( $e['reason'] ) ) . '</td><td>' . $edit . '</td></tr>';
		}
		return $h . '</tbody></table>';
	}

	/** Feed sağlığı (WordPress'e bağlı): dosya durumunu okuyup feed_health'e verir. */
	public static function health() {
		$key  = (string) fatp_get_setting( 'feed_key' );
		$file = '' === $key ? '' : FATP_Feed_Writer::feed_path( $key );
		return self::feed_health(
			array(
				'status'  => get_option( FATP_Feed_Scheduler::STATUS, array() ),
				'file_ok' => '' !== $file && is_readable( $file ),
				'now'     => time(),
			)
		);
	}

	/** WordPress'e bağlı durum toplama. */
	public static function state() {
		$key     = FATP_Settings::ensure_key();
		$status  = get_option( FATP_Feed_Scheduler::STATUS, array() );
		$samples = array();
		if ( ! empty( $status['samples'] ) ) {
			foreach ( (array) $status['samples'] as $pair ) {
				$id     = (int) $pair[0];
				$parent = (int) wp_get_post_parent_id( $id ); // Varyasyonun düzenleme sayfası ana üründedir.
				$samples[] = array(
					'title'    => (string) get_the_title( $id ),
					'reason'   => (string) $pair[1],
					'kind'     => isset( $pair[2] ) ? (string) $pair[2] : '',
					'edit_url' => (string) get_edit_post_link( $parent ? $parent : $id, 'raw' ),
				);
			}
		}
		return array(
			'status'   => $status,
			'samples'  => $samples,
			'feed_url' => '' === $key ? '' : FATP_Feed_Writer::feed_url( $key ),
			'tag_id'   => (string) fatp_get_setting( 'tag_id' ),
			'pro'      => fatp_is_pro(),
			'health'   => self::health(),
			'tag'      => array(
				'id'      => (string) fatp_get_setting( 'tag_id' ),
				'consent' => function_exists( 'wp_has_consent' ),
				'last'    => (array) get_option( 'fatp_tag_last', array() ),
			),
			'capi_log' => (array) get_option( 'fatp_capi_log', array() ),
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		echo '<div class="wrap fatp-wrap">';
		echo FATP_Admin_UI::header( 'status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- header() kaçışlar.
		$msg   = isset( $_GET['fatp_msg'] ) ? sanitize_key( wp_unslash( $_GET['fatp_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notes = array(
			'generated' => __( 'Feed generation started. Refresh in a minute.', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'newkey'    => __( 'New feed URL created. Update it in Pinterest.', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
		);
		if ( isset( $notes[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $notes[ $msg ] ) . '</p></div>';
		}
		$buttons = '';
		foreach ( array(
			'fatp_generate_now' => __( 'Generate now', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'fatp_new_key'      => __( 'Generate new feed URL', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
		) as $action => $label ) {
			$buttons .= '<form method="post" class="fatp-inline-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			$buttons .= '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
			$buttons .= wp_nonce_field( $action, '_wpnonce', true, false );
			ob_start();
			submit_button( $label, 'secondary', 'submit', false );
			$buttons .= ob_get_clean() . '</form>';
		}
		// render_html kaçışlar; düğme formları yukarıda kaçışlı üretildi.
		echo FATP_Admin_UI::card( '', self::render_html( self::state() ) . $buttons ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
		self::copy_script();
	}

	/** "Copy" düğmeleri için betik; ayar ve durum sayfası ortak kullanır. */
	public static function copy_script() {
		wp_print_inline_script_tag( "document.querySelectorAll('.fatp-copy').forEach(function(b){b.addEventListener('click',function(){var i=document.getElementById(b.dataset.target);i.select();if(navigator.clipboard){navigator.clipboard.writeText(i.value);}});});" );
	}

	/** Güvenlik kapısı: yetki + nonce, değilse durdurur. */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function back( $msg = '' ) {
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . ( '' === $msg ? '' : '&fatp_msg=' . $msg ) ) );
		exit;
	}

	public static function handle_generate() {
		self::guard( 'fatp_generate_now' );
		FATP_Feed_Scheduler::start();
		self::back( 'generated' );
	}

	/** Yeni anahtar: eski dosya silinir, yeni adres bir sonraki üretimde oluşur. */
	public static function handle_new_key() {
		self::guard( 'fatp_new_key' );
		$s = get_option( FATP_Settings::OPTION, array() );
		FATP_Feed_Writer::delete_feed( isset( $s['feed_key'] ) ? $s['feed_key'] : '' );
		$s             = is_array( $s ) ? $s : array();
		$s['feed_key'] = wp_generate_password( 32, false );
		update_option( FATP_Settings::OPTION, $s );
		FATP_Feed_Scheduler::start();
		self::back( 'newkey' );
	}
}
