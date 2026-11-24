<?php
defined( 'ABSPATH' ) || exit;

/**
 * Varsayılan ayarlar.
 *
 * @return array
 */
function fatp_default_settings() {
	return array(
		'tag_id'              => '',
		'domain_verify'       => '',
		'feed_enabled'        => 0,
		'feed_key'            => '',
		'feed_schedule'       => 'daily',
		'include_out_of_stock' => 0,
		'brand_attribute'     => '',
		'rich_pins'           => 1,
		'save_button'         => 0,
		'capi_enabled'        => 0,
		'ad_account_id'       => '',
		'capi_token'          => '',
	);
}

/**
 * Tek ayar değeri. Bilinmeyen anahtar null döner.
 *
 * @param string $key Ayar adı.
 * @return mixed
 */
function fatp_get_setting( $key ) {
	$defaults = fatp_default_settings();
	if ( ! array_key_exists( $key, $defaults ) ) {
		return null;
	}
	$saved = get_option( 'fatp_settings', array() );
	if ( is_array( $saved ) && array_key_exists( $key, $saved ) ) {
		return $saved[ $key ];
	}
	return $defaults[ $key ];
}

/**
 * Pro kapısı. Freemius varsa lisansa bakar; yoksa false. Pro kodu ücretsiz pakette
 * zaten bulunmadığı için bu kapı yalnız Pro paketinde bir şey açar.
 *
 * @return bool
 */
function fatp_is_pro() {
	$pro = false;
	if ( function_exists( 'fatp_fs' ) ) {
		$fs = fatp_fs();
		if ( is_object( $fs ) ) {
			$pro = (bool) $fs->can_use_premium_code();
		}
	}
	return (bool) apply_filters( 'fatp_is_pro', $pro );
}
