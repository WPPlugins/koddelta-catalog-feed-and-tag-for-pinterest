<?php
defined( 'ABSPATH' ) || exit;

/**
 * Yönetim arayüzü yardımcıları: başlık şeridi, sekmeler, kart ve rozet. Çıktılar kaçışlıdır.
 */
class FATP_Admin_UI {

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Saf: kanca soneki eklentinin iki sayfasından birine mi ait?
	 *
	 * @param string $hook Yönetim sayfası kancası.
	 * @return bool
	 */
	public static function is_our_screen( $hook ) {
		$hook = (string) $hook;
		return false !== strpos( $hook, FATP_Settings::PAGE ) || false !== strpos( $hook, FATP_Diagnostics::PAGE );
	}

	/** Tek küçük CSS dosyası, yalnız bizim sayfalarda. */
	public static function enqueue( $hook ) {
		if ( self::is_our_screen( $hook ) ) {
			wp_enqueue_style( 'fatp-admin', FATP_URL . 'assets/admin.css', array(), FATP_VERSION );
		}
	}

	/**
	 * Saf: ayarlar sayfasının açılacak sekmesi. Açıkça istenen geçerliyse o; yoksa
	 * Tag ID ya da feed eksikse "start", değilse "settings".
	 *
	 * @param string $requested    GET'ten gelen ham sekme.
	 * @param string $tag_id       Tag ID.
	 * @param mixed  $feed_enabled Feed açık mı.
	 * @return string
	 */
	public static function resolve_tab( $requested, $tag_id, $feed_enabled ) {
		$requested = sanitize_key( $requested );
		if ( in_array( $requested, array( 'start', 'settings' ), true ) ) {
			return $requested;
		}
		return ( '' === (string) $tag_id || empty( $feed_enabled ) ) ? 'start' : 'settings';
	}

	/**
	 * Başlık şeridi ve sekmeler (kaçışlı HTML).
	 *
	 * @param string $active_tab start|settings|status.
	 * @return string
	 */
	public static function header( $active_tab ) {
		$name = __( 'Koddelta Catalog Feed and Tag for Pinterest', 'koddelta-catalog-feed-and-tag-for-pinterest' );
		$tabs = array(
			'start'    => array( __( 'Getting started', 'koddelta-catalog-feed-and-tag-for-pinterest' ), 'admin.php?page=' . FATP_Settings::PAGE . '&tab=start' ),
			'settings' => array( __( 'Settings', 'koddelta-catalog-feed-and-tag-for-pinterest' ), 'admin.php?page=' . FATP_Settings::PAGE . '&tab=settings' ),
			'status'   => array( __( 'Status', 'koddelta-catalog-feed-and-tag-for-pinterest' ), 'admin.php?page=' . FATP_Diagnostics::PAGE ),
		);
		$h  = '<h1 class="screen-reader-text">' . esc_html( $name ) . '</h1>';
		$h .= '<div class="fatp-hero"><div class="fatp-hero-text"><p class="fatp-hero-title">' . esc_html( $name ) . '</p>';
		$h .= '<p class="fatp-hero-sub">' . esc_html__( 'Put your WooCommerce products on Pinterest and see what they sell.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p></div>';
		$h .= '<div class="fatp-hero-badges">' . self::badge( 'v' . FATP_VERSION, 'muted' ) . ' ';
		$h .= fatp_is_pro() ? self::badge( __( 'Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ), 'ok' ) : self::badge( __( 'Free', 'koddelta-catalog-feed-and-tag-for-pinterest' ), 'muted' );
		$h .= '</div></div><nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $tab ) {
			$h .= '<a class="nav-tab' . ( $key === $active_tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( $tab[1] ) ) . '">' . esc_html( $tab[0] ) . '</a>';
		}
		return $h . '</nav>';
	}

	/**
	 * Kart. $body_html çağıranda kaçışlanmıştır; başlık boşsa h2 basılmaz.
	 *
	 * @param string $title     Başlık (düz metin).
	 * @param string $body_html Gövde (kaçışlı HTML).
	 * @param string $class     Ek sınıf.
	 * @return string
	 */
	public static function card( $title, $body_html, $class = '' ) {
		$cls = trim( 'fatp-card ' . $class );
		$h   = '<div class="' . esc_attr( $cls ) . '">';
		if ( '' !== (string) $title ) {
			$h .= '<h2>' . esc_html( $title ) . '</h2>';
		}
		return $h . $body_html . '</div>';
	}

	/**
	 * Rozet.
	 *
	 * @param string $text Metin.
	 * @param string $kind ok|warn|error|muted.
	 * @return string
	 */
	public static function badge( $text, $kind = 'muted' ) {
		$kind = in_array( $kind, array( 'ok', 'warn', 'error', 'muted' ), true ) ? $kind : 'muted';
		return '<span class="fatp-badge fatp-badge-' . esc_attr( $kind ) . '">' . esc_html( $text ) . '</span>';
	}
}
