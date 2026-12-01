<?php
/**
 * Kaldırma: yalnız bu eklentinin kendi seçenekleri, zamanlanmış işleri ve uploads/fatp dizini silinir.
 * Freemius'un after_uninstall kancasından çağrılır (Freemius uninstall.php kabul etmiyor).
 */
defined( 'ABSPATH' ) || exit;

/** Dizini (iç içe değil, düz) siler; yalnız verilen dizin altındaki dosyalara dokunur. */
function fatp_uninstall_dir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	foreach ( (array) scandir( $dir ) as $name ) {
		$f = rtrim( $dir, '/\\' ) . '/' . $name;
		if ( '.' !== $name && '..' !== $name && is_file( $f ) ) {
			wp_delete_file( $f );
		}
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	global $wp_filesystem;
	if ( WP_Filesystem() && $wp_filesystem ) {
		$wp_filesystem->rmdir( $dir );
	}
}

function fatp_uninstall_run() {
	foreach ( array( 'fatp_settings', 'fatp_feed_status', 'fatp_capi_log', 'fatp_capi_buffer', 'fatp_feed_progress', 'fatp_tag_last' ) as $option ) {
		delete_option( $option );
	}
	delete_metadata( 'user', 0, 'fatp_promo_dismissed', '', true );
	delete_metadata( 'user', 0, 'fatp_setup_dismissed', '', true );
	delete_transient( 'fatp_feed_lock' );
	delete_transient( 'fatp_feed_progress' );

	foreach ( array( 'fatp_feed_start', 'fatp_feed_chunk', 'fatp_capi_send', 'fatp_capi_flush' ) as $hook ) {
		wp_unschedule_hook( $hook );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook );
		}
	}

	$u = wp_upload_dir();
	fatp_uninstall_dir( rtrim( $u['basedir'], '/\\' ) . '/fatp' );
}
