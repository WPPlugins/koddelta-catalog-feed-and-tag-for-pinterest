<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ayar sayfası (WooCommerce > Feed & Tag). Tek seçenek dizisi: fatp_settings.
 */
class FATP_Settings {

	const OPTION = 'fatp_settings';
	const PAGE   = 'fatp-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_dismiss' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		// Site doğrulama etiketi çerez iznine bağlı değil; head'in en başında basılır.
		add_action( 'wp_head', array( __CLASS__, 'print_verify_meta' ), 1 );
	}

	/** Pinterest site doğrulama etiketi (doluysa). */
	public static function print_verify_meta() {
		$code = self::verify_code( (string) fatp_get_setting( 'domain_verify' ) );
		if ( '' !== $code ) {
			echo '<meta name="p:domain_verify" content="' . esc_attr( $code ) . '"/>' . "\n";
		}
	}

	/**
	 * Saf: yapıştırılan ham değerden doğrulama kodunu ayıklar. Tüm <meta> etiketi gelirse
	 * content="..." değerini alır; sonuç yalnız [A-Za-z0-9], en çok 64 karakter.
	 *
	 * @param mixed $raw Ham giriş.
	 * @return string
	 */
	public static function verify_code( $raw ) {
		$raw = (string) $raw;
		if ( preg_match( '/content\s*=\s*["\']([^"\']*)["\']/i', $raw, $m ) ) {
			$raw = $m[1];
		}
		return substr( preg_replace( '/[^A-Za-z0-9]+/', '', $raw ), 0, 64 );
	}

	/**
	 * Saf: ilk kurulum bildirimi gösterilmeli mi?
	 *
	 * @param string $tag_id       Tag ID.
	 * @param mixed  $feed_enabled Feed açık mı.
	 * @param mixed  $dismissed    Kullanıcı kapattı mı.
	 * @param string $screen_id    Geçerli ekran kimliği.
	 * @return bool
	 */
	public static function should_show_setup_notice( $tag_id, $feed_enabled, $dismissed, $screen_id ) {
		if ( '' !== (string) $tag_id || ! empty( $feed_enabled ) || ! empty( $dismissed ) ) {
			return false;
		}
		return in_array( (string) $screen_id, array( 'plugins', 'woocommerce_page_wc-admin', 'toplevel_page_woocommerce' ), true );
	}

	/** Eklentiler ve WooCommerce ana ekranında kurulum hatırlatması. */
	public static function setup_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! self::should_show_setup_notice( (string) fatp_get_setting( 'tag_id' ), fatp_get_setting( 'feed_enabled' ), get_user_meta( get_current_user_id(), 'fatp_setup_dismissed', true ), $screen->id ) ) {
			return;
		}
		$dismiss = wp_nonce_url( add_query_arg( 'fatp_dismiss_setup', '1', admin_url( 'plugins.php' ) ), 'fatp_dismiss_setup' );
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Koddelta Catalog Feed and Tag for Pinterest is active.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Set it up in 2 minutes →', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a> <a href="' . esc_url( $dismiss ) . '" style="float:right">' . esc_html__( 'Dismiss', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a></p></div>';
	}

	/** Bildirimi kalıcı kapatır (nonce'lu bağlantı). */
	public static function handle_dismiss() {
		if ( ! isset( $_GET['fatp_dismiss_setup'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( 'fatp_dismiss_setup' );
		update_user_meta( get_current_user_id(), 'fatp_setup_dismissed', 1 );
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Koddelta Catalog Feed and Tag for Pinterest', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			__( 'Feed & Tag', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function register() {
		register_setting(
			'fatp_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => fatp_default_settings(),
			)
		);
	}

	/**
	 * Ayarları temizler. Yetkisiz kullanıcıda eski değerler korunur.
	 *
	 * @param mixed $input Ham giriş.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$old = get_option( self::OPTION, array() );
		$old = is_array( $old ) ? array_merge( fatp_default_settings(), $old ) : fatp_default_settings();
		if ( ! is_array( $input ) ) {
			return $old;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return $old;
		}
		$input = wp_unslash( $input );

		$key = isset( $old['feed_key'] ) ? (string) $old['feed_key'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $key ) ) {
			$key = wp_generate_password( 32, false );
		}

		$schedule = isset( $input['feed_schedule'] ) ? (string) $input['feed_schedule'] : 'daily';
		$token    = isset( $input['capi_token'] ) ? trim( sanitize_text_field( $input['capi_token'] ) ) : '';

		$clean = array(
			'tag_id'               => self::digits( isset( $input['tag_id'] ) ? $input['tag_id'] : '' ),
			'domain_verify'        => self::verify_code( isset( $input['domain_verify'] ) ? $input['domain_verify'] : '' ),
			'feed_enabled'         => empty( $input['feed_enabled'] ) ? 0 : 1,
			'feed_key'             => $key,
			'feed_schedule'        => in_array( $schedule, array( 'daily', 'hourly' ), true ) ? $schedule : 'daily',
			'include_out_of_stock' => empty( $input['include_out_of_stock'] ) ? 0 : 1,
			'brand_attribute'      => sanitize_key( isset( $input['brand_attribute'] ) ? $input['brand_attribute'] : '' ),
			'rich_pins'            => empty( $input['rich_pins'] ) ? 0 : 1,
			'save_button'          => empty( $input['save_button'] ) ? 0 : 1,
			'capi_enabled'         => empty( $input['capi_enabled'] ) ? 0 : 1,
			'ad_account_id'        => self::digits( isset( $input['ad_account_id'] ) ? $input['ad_account_id'] : '' ),
			'capi_token'           => '' === $token ? (string) $old['capi_token'] : $token,
		);
		return apply_filters( 'fatp_sanitize_settings', $clean, $input, $old );
	}

	/**
	 * Yalnız rakamları bırakır.
	 *
	 * @param mixed $v Değer.
	 * @return string
	 */
	public static function digits( $v ) {
		return preg_replace( '/\D+/', '', (string) $v );
	}

	/**
	 * Token ekranda maskeli gösterilir: yalnız son 4 karakter.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function mask( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			return '';
		}
		return str_repeat( '•', 8 ) . substr( $token, -4 );
	}

	/**
	 * Feed anahtarını döner; yoksa 32 karakterlik anahtar üretip saklar.
	 *
	 * @return string
	 */
	public static function ensure_key() {
		$key = (string) fatp_get_setting( 'feed_key' );
		if ( '' !== $key ) {
			return $key;
		}
		$key   = wp_generate_password( 32, false );
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? array_merge( fatp_default_settings(), $saved ) : fatp_default_settings();
		$saved['feed_key'] = $key;
		update_option( self::OPTION, $saved );
		return $key;
	}

	/** Pro tanıtımı (kaçışlı HTML): fayda cümlesi ve varsa yükseltme düğmesi. */
	public static function pro_pitch_html() {
		$h = '<p>' . esc_html__( "Send purchases server-side so ad blockers and iOS don't hide your sales.", 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>';
		if ( function_exists( 'fatp_fs' ) && is_object( fatp_fs() ) ) {
			$h .= '<p><a class="button button-primary" href="' . esc_url( fatp_fs()->get_upgrade_url() ) . '">' . esc_html__( 'Upgrade to Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a></p>';
		} else {
			// WordPress.org paketinde SDK yok: düğme Freemius ödeme sayfasını açar.
			$h .= '<p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( 'https://checkout.freemius.com/plugin/44838/plan/79030/' ) . '">' . esc_html__( 'Upgrade to Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a></p>';
		}
		return $h;
	}

	/** Kurulum adımı satırı (kaçışlı HTML). $body_html çağıranda kaçışlanmıştır. */
	private static function step( $done, $body_html, $arrow = false ) {
		if ( $arrow ) {
			$icon = '<span class="dashicons dashicons-arrow-right-alt fatp-step-next"></span>';
		} else {
			$icon = $done
				? '<span class="dashicons dashicons-yes-alt fatp-step-done"></span>'
				: '<span class="dashicons dashicons-marker fatp-step-todo"></span>';
		}
		return '<li>' . $icon . ' ' . $body_html . '</li>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$requested = isset( $_GET['tab'] ) ? (string) wp_unslash( $_GET['tab'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab       = FATP_Admin_UI::resolve_tab( $requested, (string) fatp_get_setting( 'tag_id' ), fatp_get_setting( 'feed_enabled' ) );
		echo '<div class="wrap fatp-wrap">';
		echo FATP_Admin_UI::header( $tab ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- header() kaçışlar.
		// Ayarlar kaydedilince WP'nin "Settings saved." bildirimi (tek kez).
		settings_errors();
		if ( 'start' === $tab ) {
			self::render_start();
		} else {
			self::render_settings();
		}
		if ( class_exists( 'FATP_Promo' ) ) {
			FATP_Promo::render();
		}
		echo '</div>';
		FATP_Diagnostics::copy_script();
	}

	/** "Getting started" sekmesi. */
	private static function render_start() {
		if ( class_exists( 'FATP_Guide' ) ) {
			echo FATP_Guide::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() kaçışlar.
			return;
		}
		$link = '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&tab=settings' ) ) . '">' . esc_html__( 'Go to Settings', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a></p>';
		echo FATP_Admin_UI::card( __( 'Getting started', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $link ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/** "Settings" sekmesi: kurulum listesi ve ayar formu kartları. */
	private static function render_settings() {
		$g   = static function ( $k ) {
			return fatp_get_setting( $k );
		};
		$o   = self::OPTION;
		$pro = fatp_is_pro();
		$status   = get_option( FATP_Feed_Scheduler::STATUS, array() );
		$saved    = get_option( self::OPTION, array() );
		$settings = is_array( $saved ) ? array_merge( fatp_default_settings(), $saved ) : fatp_default_settings();
		$feed_url = ( (int) $g( 'feed_enabled' ) && '' !== (string) $g( 'feed_key' ) ) ? FATP_Feed_Writer::feed_url( (string) $g( 'feed_key' ) ) : '';
		$problems = '';
		foreach ( FATP_Diagnostics::health() as $m ) {
			if ( 'error' === $m['level'] ) {
				$problems .= '<br /><span class="fatp-step-error"><strong>' . esc_html( $m['message'] ) . '</strong></span>';
			}
		}
		$steps = '<ol class="fatp-steps">';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- step() ve parçalar kaçışlı.
		$steps .= self::step(
			'' !== (string) $g( 'tag_id' ),
			'<strong>' . esc_html__( '1. Get your Tag ID.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</strong> ' . esc_html__( 'In your Pinterest Business account open Ads > Conversions, copy the Tag ID and paste it below.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' <a href="https://ads.pinterest.com/" target="_blank" rel="noopener">' . esc_html__( 'Open Pinterest Ads', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a>'
		);
		$steps .= self::step(
			'' !== (string) $g( 'domain_verify' ),
			'<strong>' . esc_html__( '2. Claim your website.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</strong> ' . esc_html__( 'Paste the HTML tag or code from Pinterest below, so Pinterest accepts your catalog.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' <a href="https://www.pinterest.com/settings/claim" target="_blank" rel="noopener">' . esc_html__( 'Open Pinterest claim page', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a>'
		);
		$steps .= self::step(
			(bool) $g( 'feed_enabled' ) && ! empty( $status ),
			'<strong>' . esc_html__( '3. Generate the feed.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</strong> ' . esc_html__( 'Tick "Generate the feed file" below and save.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . $problems
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		$step4 = '<strong>' . esc_html__( '4. Add the feed to Pinterest.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</strong> ' . esc_html__( 'Copy the feed URL and add it under Catalogs > Data sources.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' <a href="https://www.pinterest.com/business/catalogs/" target="_blank" rel="noopener">' . esc_html__( 'Open Pinterest Catalogs', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a>';
		if ( '' !== $feed_url ) {
			$step4 .= '<br />' . self::feed_url_field( $feed_url, 'fatp-feed-url-step' );
		}
		$steps .= self::step( false, $step4, true ) . '</ol>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo FATP_Admin_UI::card( __( 'Setup checklist', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $steps ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<form method="post" action="options.php">';
		settings_fields( 'fatp_settings_group' );

		$rows  = self::row( __( 'Pinterest Tag ID', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<input type="text" name="' . esc_attr( $o ) . '[tag_id]" value="' . esc_attr( $g( 'tag_id' ) ) . '" class="regular-text" inputmode="numeric" /><p class="description">' . esc_html__( 'Numbers only. Find it in Pinterest Ads > Conversions > Tag manager.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>' );
		$rows .= self::row( __( 'Website claim', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<input type="text" name="' . esc_attr( $o ) . '[domain_verify]" value="' . esc_attr( $g( 'domain_verify' ) ) . '" class="regular-text" /><p class="description">' . esc_html__( 'Paste the HTML tag or code from Pinterest > Settings > Claimed accounts > Websites.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>' );
		echo self::form_card( __( 'Pinterest connection', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$feed_field = '<label><input type="checkbox" name="' . esc_attr( $o ) . '[feed_enabled]" value="1"' . checked( 1, (int) $g( 'feed_enabled' ), false ) . ' /> ' . esc_html__( 'Generate the feed file', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</label>';
		if ( '' !== $feed_url ) {
			$feed_field .= '<br />' . self::feed_url_field( $feed_url, 'fatp-feed-url' );
		} else {
			$feed_field .= '<p class="fatp-hint">' . esc_html__( 'No feed yet. Tick the box and save to create it.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>';
		}
		$sched = (string) $g( 'feed_schedule' );
		$rows  = self::row( __( 'Catalog feed', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $feed_field );
		$rows .= self::row(
			__( 'Refresh', 'koddelta-catalog-feed-and-tag-for-pinterest' ),
			'<select name="' . esc_attr( $o ) . '[feed_schedule]"><option value="daily"' . selected( 'daily', $sched, false ) . '>' . esc_html__( 'Daily', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</option><option value="hourly"' . selected( 'hourly', $sched, false ) . '>' . esc_html__( 'Hourly', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</option></select>'
		);
		$rows .= self::row( __( 'Out-of-stock products', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<label><input type="checkbox" name="' . esc_attr( $o ) . '[include_out_of_stock]" value="1"' . checked( 1, (int) $g( 'include_out_of_stock' ), false ) . ' /> ' . esc_html__( 'Include in feed', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</label>' );
		$rows .= self::row( __( 'Brand attribute slug', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<input type="text" name="' . esc_attr( $o ) . '[brand_attribute]" value="' . esc_attr( $g( 'brand_attribute' ) ) . '" class="regular-text" placeholder="pa_brand" /><p class="description">' . esc_html__( 'Optional. Product attribute used as brand, e.g. pa_brand.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>' );
		echo self::form_card( __( 'Product catalog', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$rows  = self::row( __( 'Rich Pins', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<label><input type="checkbox" name="' . esc_attr( $o ) . '[rich_pins]" value="1"' . checked( 1, (int) $g( 'rich_pins' ), false ) . ' /> ' . esc_html__( 'Add product details to product pages', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</label><p class="description">' . esc_html__( 'Adds price and stock to Pins saved from your product pages.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>' );
		$rows .= self::row( __( 'Save button', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<label><input type="checkbox" name="' . esc_attr( $o ) . '[save_button]" value="1"' . checked( 1, (int) $g( 'save_button' ), false ) . ' /> ' . esc_html__( 'Show the Pinterest Save button', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</label><p class="description">' . esc_html__( "Shows Pinterest's Save button when visitors hover product images. Loads a script from Pinterest.", 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>' );
		echo self::form_card( __( 'On your product pages', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( $pro ) {
			$rows  = self::row( __( 'Conversions API', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<label><input type="checkbox" name="' . esc_attr( $o ) . '[capi_enabled]" value="1"' . checked( 1, (int) $g( 'capi_enabled' ), false ) . ' /> ' . esc_html__( 'Send server-side events', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</label>' );
			$rows .= self::row( __( 'Ad account ID', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<input type="text" name="' . esc_attr( $o ) . '[ad_account_id]" value="' . esc_attr( $g( 'ad_account_id' ) ) . '" class="regular-text" inputmode="numeric" />' );
			$rows .= self::row( __( 'Conversion token', 'koddelta-catalog-feed-and-tag-for-pinterest' ), '<input type="password" name="' . esc_attr( $o ) . '[capi_token]" value="" autocomplete="off" class="regular-text" placeholder="' . esc_attr( self::mask( $g( 'capi_token' ) ) ) . '" /><p class="description">' . esc_html__( 'Leave empty to keep the saved token.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>' );
			// Pro eklentisi (varsa) kendi satırlarını buraya ekler.
			ob_start();
			do_action( 'fatp_settings_rows', $settings );
			$rows .= ob_get_clean();
			echo self::form_card( __( 'Conversions API', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			$list = '<p class="fatp-lock"><span class="dashicons dashicons-lock"></span> ' . esc_html__( 'Available in Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p><ul class="fatp-list"><li>' . esc_html__( 'Conversions API', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</li><li>' . esc_html__( 'Exclude categories from the feed', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</li><li>' . esc_html__( 'Campaign labels: on sale / product tag', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</li></ul>' . self::pro_pitch_html();
			echo FATP_Admin_UI::card( __( 'Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $list, 'fatp-card-pro' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		submit_button();
		echo '</form>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . FATP_Diagnostics::PAGE ) ) . '">' . esc_html__( 'View feed status and skipped products →', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a></p>';
	}

	/** Salt okunur feed adresi alanı ve "Copy" düğmesi (kaçışlı HTML). */
	private static function feed_url_field( $url, $id ) {
		return '<input type="text" id="' . esc_attr( $id ) . '" class="large-text fatp-url-field" readonly="readonly" value="' . esc_attr( $url ) . '" /> <button type="button" class="button fatp-copy" data-target="' . esc_attr( $id ) . '">' . esc_html__( 'Copy', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</button>';
	}

	/** Satırları kendi form tablosuyla bir kartta toplar (kaçışlı HTML döner). */
	private static function form_card( $title, $rows_html ) {
		return FATP_Admin_UI::card( $title, '<table class="form-table" role="presentation">' . $rows_html . '</table>' );
	}

	/**
	 * Tablo satırı (HTML döner). $field_html çağıran tarafta kaçışlanmıştır.
	 */
	private static function row( $label, $field_html ) {
		return '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $field_html . '</td></tr>';
	}
}
