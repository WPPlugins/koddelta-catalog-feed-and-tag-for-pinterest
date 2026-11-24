<?php
defined( 'ABSPATH' ) || exit;

/**
 * "Getting started" sekmesinin içeriği: altı kart, kaçışlı HTML.
 */
class FATP_Guide {

	/** @return string */
	public static function render() {
		return self::what_card() . self::who_card() . self::steps_card() . self::faq_card() . self::plans_card() . self::help_card();
	}

	private static function what_card() {
		$p = '<p>' . esc_html__( 'Koddelta Catalog Feed and Tag for Pinterest turns your WooCommerce catalog into a Pinterest product feed that refreshes on its own, and installs the Pinterest Tag so you can see which Pins and ads lead to sales. No code, no spreadsheets.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>';
		return FATP_Admin_UI::card( __( 'What it does', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $p );
	}

	private static function who_card() {
		$items = array(
			array( 'dashicons-store', __( 'Show your products on Pinterest', 'koddelta-catalog-feed-and-tag-for-pinterest' ), __( 'Put your products in a Pinterest catalog and get Shopping Pins.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ),
			array( 'dashicons-chart-line', __( 'Measure what sells', 'koddelta-catalog-feed-and-tag-for-pinterest' ), __( 'The Tag shows which sales came from Pinterest.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ),
			array( 'dashicons-shield', __( 'Stay out of trouble', 'koddelta-catalog-feed-and-tag-for-pinterest' ), __( 'See products Pinterest would reject on the Status page, before you upload them.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ),
		);
		$h = '<div class="fatp-grid">';
		foreach ( $items as $i ) {
			$h .= '<div class="fatp-grid-item"><span class="dashicons ' . esc_attr( $i[0] ) . '"></span><h3>' . esc_html( $i[1] ) . '</h3><p>' . esc_html( $i[2] ) . '</p></div>';
		}
		return FATP_Admin_UI::card( __( "Who it's for", 'koddelta-catalog-feed-and-tag-for-pinterest' ), $h . '</div>' );
	}

	/** Adım durumu rozeti. */
	private static function state( $done ) {
		return $done ? FATP_Admin_UI::badge( __( 'Done', 'koddelta-catalog-feed-and-tag-for-pinterest' ), 'ok' ) : FATP_Admin_UI::badge( __( 'To do', 'koddelta-catalog-feed-and-tag-for-pinterest' ), 'warn' );
	}

	/** Dış bağlantı (kaçışlı HTML). */
	private static function link( $url, $label ) {
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>';
	}

	private static function steps_card() {
		$status = get_option( FATP_Feed_Scheduler::STATUS, array() );
		$steps  = array(
			array( '' !== (string) fatp_get_setting( 'tag_id' ), esc_html__( 'Copy your Tag ID from Pinterest Ads > Conversions.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' ' . self::link( 'https://ads.pinterest.com/', __( 'Open Pinterest Ads', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ) ),
			array( '' !== (string) fatp_get_setting( 'domain_verify' ), esc_html__( 'Claim your website on Pinterest.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' ' . self::link( 'https://www.pinterest.com/settings/claim', __( 'Open the claim page', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ) ),
			array( (bool) fatp_get_setting( 'feed_enabled' ), esc_html__( 'On the Settings tab, tick "Generate the feed file" and save.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ),
			array( ! empty( $status ), esc_html__( 'Add the feed address under Catalogs > Data sources.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' ' . self::link( 'https://www.pinterest.com/business/catalogs/', __( 'Open Pinterest Catalogs', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ) ),
		);
		$h = '<ol class="fatp-guide-steps">';
		foreach ( $steps as $s ) {
			$h .= '<li>' . $s[1] . ' ' . self::state( $s[0] ) . '</li>';
		}
		$h .= '</ol><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . FATP_Settings::PAGE . '&tab=settings' ) ) . '">' . esc_html__( 'Go to Settings', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a></p>';
		return FATP_Admin_UI::card( __( 'Set it up in 4 steps', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $h );
	}

	private static function faq_card() {
		$faq = array(
			array( __( 'How long until products appear on Pinterest?', 'koddelta-catalog-feed-and-tag-for-pinterest' ), __( "Usually within a day after Pinterest first processes your feed. The Status page shows when the feed is ready.", 'koddelta-catalog-feed-and-tag-for-pinterest' ) ),
			array( __( 'Why was a product left out?', 'koddelta-catalog-feed-and-tag-for-pinterest' ), __( 'Status > Products to fix lists the reason and what to do: no image, no price, not https, and so on.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ),
			array( __( 'Does the Tag work with cookie banners?', 'koddelta-catalog-feed-and-tag-for-pinterest' ), __( 'Yes. It works with the WP Consent API: the Tag does not load until the visitor gives consent.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ),
			array( __( 'Do I need Pro?', 'koddelta-catalog-feed-and-tag-for-pinterest' ), __( "No. The feed, the Tag and Rich Pins are free. Pro adds the server-side Conversions API, which ad blockers and iOS limits don't affect, and campaign labels.", 'koddelta-catalog-feed-and-tag-for-pinterest' ) ),
		);
		$h = '';
		foreach ( $faq as $q ) {
			$h .= '<details><summary>' . esc_html( $q[0] ) . '</summary><p>' . esc_html( $q[1] ) . '</p></details>';
		}
		return FATP_Admin_UI::card( __( 'Common questions', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $h );
	}

	/** Yükseltme düğmesi (kaçışlı HTML); mantık Settings::pro_pitch_html ile aynı. */
	private static function upgrade_button() {
		if ( function_exists( 'fatp_fs' ) && is_object( fatp_fs() ) ) {
			$url = fatp_fs()->get_upgrade_url();
			return '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Upgrade to Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a>';
		}
		// WordPress.org paketinde SDK yok: düğme Freemius ödeme sayfasını açar.
		return '<a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url( 'https://checkout.freemius.com/plugin/44838/plan/79030/' ) . '">' . esc_html__( 'Upgrade to Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a>';
	}

	private static function plans_card() {
		$yes  = '<td>&#10003;</td>';
		$no   = '<td>&mdash;</td>';
		$rows = array(
			array( __( 'Product feed & auto refresh', 'koddelta-catalog-feed-and-tag-for-pinterest' ), true ),
			array( __( 'Pinterest Tag', 'koddelta-catalog-feed-and-tag-for-pinterest' ), true ),
			array( __( 'Rich Pins & Save button', 'koddelta-catalog-feed-and-tag-for-pinterest' ), true ),
			array( __( 'Feed status & product fixes', 'koddelta-catalog-feed-and-tag-for-pinterest' ), true ),
			array( __( 'Conversions API (server-side)', 'koddelta-catalog-feed-and-tag-for-pinterest' ), false ),
			array( __( 'Exclude categories', 'koddelta-catalog-feed-and-tag-for-pinterest' ), false ),
			array( __( 'Campaign labels (on sale / product tag)', 'koddelta-catalog-feed-and-tag-for-pinterest' ), false ),
		);
		$h = '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Feature', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'Free', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th><th>' . esc_html__( 'Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$h .= '<tr><td>' . esc_html( $r[0] ) . '</td>' . ( $r[1] ? $yes : $no ) . $yes . '</tr>';
		}
		$h .= '</tbody></table>';
		if ( fatp_is_pro() ) {
			$h .= '<p>' . esc_html__( 'You are on Pro. Thank you.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p>';
		} else {
			$h .= '<p>' . esc_html__( 'Free covers everything you need to start.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' ' . self::upgrade_button() . '</p>';
		}
		return FATP_Admin_UI::card( __( 'Free vs Pro', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $h );
	}

	private static function help_card() {
		$p = '<p>' . esc_html__( 'Stuck? Ask in the support forum.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . ' ' . self::link( 'https://wordpress.org/support/plugin/koddelta-catalog-feed-and-tag-for-pinterest/', __( 'Open the support forum', 'koddelta-catalog-feed-and-tag-for-pinterest' ) ) . '</p>';
		return FATP_Admin_UI::card( __( 'Need help?', 'koddelta-catalog-feed-and-tag-for-pinterest' ), $p );
	}
}
