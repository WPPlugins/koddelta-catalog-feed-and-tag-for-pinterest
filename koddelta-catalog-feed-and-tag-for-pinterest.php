<?php
/**
 * Plugin Name:       Koddelta Catalog Feed and Tag for Pinterest
 * Description:       Lightweight Pinterest catalog feed (CSV) and Pinterest Tag for WooCommerce. No OAuth: paste your Tag ID.
 * Version:           0.2.5
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 * Requires Plugins:  woocommerce
 * Author:            Artiwire
 * License:           GPL-2.0-or-later
 * Text Domain:       koddelta-catalog-feed-and-tag-for-pinterest
 *
 * Not affiliated with or endorsed by Pinterest.
 */

defined( 'ABSPATH' ) || exit;

define( 'FATP_VERSION', '0.2.5' );
define( 'FATP_FILE', __FILE__ );
define( 'FATP_DIR', plugin_dir_path( __FILE__ ) );
define( 'FATP_URL', plugin_dir_url( __FILE__ ) );

// Freemius kimliği. Boşken SDK yüklenmez ve eklenti Freemius'suz çalışır (docs/FREEMIUS.md).
if ( ! defined( 'FATP_FS_ID' ) ) {
	define( 'FATP_FS_ID', '44838' );
}
if ( ! defined( 'FATP_FS_PUBLIC_KEY' ) ) {
	define( 'FATP_FS_PUBLIC_KEY', 'pk_704042bbf560563f84c516ef5bcca' );
}

if ( ! function_exists( 'fatp_fs' ) ) {
	/**
	 * Freemius örneği; kimlik yoksa ya da SDK eksikse false.
	 *
	 * @return Freemius|false
	 */
	function fatp_fs() {
		global $fatp_fs;
		if ( isset( $fatp_fs ) ) {
			return $fatp_fs;
		}
		if ( '' === FATP_FS_ID || '' === FATP_FS_PUBLIC_KEY || ! file_exists( FATP_DIR . 'freemius/start.php' ) ) {
			$fatp_fs = false;
			return $fatp_fs;
		}
		require_once FATP_DIR . 'freemius/start.php';
		$fatp_fs = fs_dynamic_init(
			array(
				'id'                  => FATP_FS_ID,
				'slug'                => 'koddelta-catalog-feed-and-tag-for-pinterest',
				'type'                => 'plugin',
				'public_key'          => FATP_FS_PUBLIC_KEY,
				'is_premium'          => false,
				'premium_suffix'      => 'Pro',
				'has_premium_version' => true,
				'has_addons'          => false,
				'has_paid_plans'      => true,
				'is_org_compliant'    => true,
				'menu'                => array(
					'slug'    => 'fatp-settings',
					'account' => false,
					'contact' => false,
					'support' => false,
					'parent'  => array( 'slug' => 'woocommerce' ),
				),
			)
		);
		return $fatp_fs;
	}
}
fatp_fs();

require_once FATP_DIR . 'includes/uninstall-cleanup.php';
if ( fatp_fs() ) {
	fatp_fs()->add_action( 'after_uninstall', 'fatp_uninstall_run' );
} else {
	register_uninstall_hook( FATP_FILE, 'fatp_uninstall_run' );
}

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FATP_FILE, true );
		}
	}
);

register_activation_hook( FATP_FILE, 'fatp_activate' );
register_deactivation_hook( FATP_FILE, 'fatp_deactivate' );

/** Etkinleştirmede zamanlama bayrağı bırakır; Woo yüklenince fatp_boot() kurar. */
function fatp_activate() {
	update_option( 'fatp_needs_reschedule', 1 );
}

/** Devre dışı bırakınca cron ve kuyruk işlerini, kilidi temizler. */
function fatp_deactivate() {
	wp_clear_scheduled_hook( 'fatp_feed_start' );
	wp_clear_scheduled_hook( 'fatp_feed_chunk' );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'fatp_feed_chunk', array(), 'fatp' );
	}
	delete_transient( 'fatp_feed_lock' );
}

// WP Consent API'ye bu eklentinin onayı desteklediğini bildirir.
add_filter( 'wp_consent_api_registered_' . plugin_basename( FATP_FILE ), '__return_true' );

add_filter( 'plugin_action_links_' . plugin_basename( FATP_FILE ), 'fatp_action_links' );

/** Eklentiler listesinde "Settings" bağlantısı. */
function fatp_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=fatp-settings' ) ) . '">' . esc_html__( 'Settings', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</a>' );
	return $links;
}

/**
 * Woo yoksa yalnızca uyarı gösterir, hiçbir şey yüklemez.
 */
function fatp_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'fatp_missing_woo_notice' );
		return;
	}
	require_once FATP_DIR . 'includes/functions.php';
	require_once FATP_DIR . 'includes/class-fatp-admin-ui.php';
	require_once FATP_DIR . 'includes/class-fatp-settings.php';
	require_once FATP_DIR . 'includes/class-fatp-guide.php';
	require_once FATP_DIR . 'includes/class-fatp-promo.php';
	FATP_Promo::init();
	require_once FATP_DIR . 'includes/class-fatp-feed-row.php';
	require_once FATP_DIR . 'includes/class-fatp-feed-writer.php';
	require_once FATP_DIR . 'includes/class-fatp-feed-scheduler.php';
	FATP_Settings::init();
	FATP_Feed_Scheduler::init();
	if ( get_option( 'fatp_needs_reschedule' ) ) {
		FATP_Feed_Scheduler::reschedule();
		delete_option( 'fatp_needs_reschedule' );
	}
	require_once FATP_DIR . 'includes/class-fatp-tag.php';
	FATP_Tag::init();
	require_once FATP_DIR . 'includes/class-fatp-rich-pins.php';
	FATP_Rich_Pins::init();
	require_once FATP_DIR . 'includes/class-fatp-diagnostics.php';
	FATP_Diagnostics::init();
	FATP_Admin_UI::init();
}
add_action( 'plugins_loaded', 'fatp_boot' );

function fatp_missing_woo_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Koddelta Catalog Feed and Tag for Pinterest requires WooCommerce to be active.', 'koddelta-catalog-feed-and-tag-for-pinterest' ) . '</p></div>';
}
