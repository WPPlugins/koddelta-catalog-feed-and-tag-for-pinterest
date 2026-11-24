<?php
defined( 'ABSPATH' ) || exit;

/**
 * Parça zinciri: her çalıştırma en çok 200 ürün işler, kalan varsa sıradaki parçayı kuyruğa atar.
 * Kilit (transient) çift üretimi engeller.
 */
class FATP_Feed_Scheduler {

	const PER_PAGE   = 200;
	const SAMPLE_MAX = 50;
	const WARN_MAX   = 50; // Uyarı örnekleri, atlananlardan ayrı sayılır.
	const WARN_CODE  = 20; // Tek kod bütün örnek hakkını yemesin (ör. marka eksikliği).
	const HOOK_CHUNK = 'fatp_feed_chunk';
	const HOOK_START = 'fatp_feed_start';
	const LOCK       = 'fatp_feed_lock';
	const PROGRESS   = 'fatp_feed_progress';
	const STATUS     = 'fatp_feed_status';

	public static function init() {
		add_action( self::HOOK_START, array( __CLASS__, 'start' ) );
		add_action( self::HOOK_CHUNK, array( __CLASS__, 'run_chunk' ) );
		add_action( 'update_option_' . FATP_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
		add_action( 'add_option_' . FATP_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
	}

	/** Ayar değişince yinelenen işi yeniden kurar. */
	public static function reschedule() {
		wp_clear_scheduled_hook( self::HOOK_START );
		if ( fatp_get_setting( 'feed_enabled' ) ) {
			wp_schedule_event( time() + 60, 'hourly' === fatp_get_setting( 'feed_schedule' ) ? 'hourly' : 'daily', self::HOOK_START );
			// Henüz üretim yoksa kullanıcı bir gün beklemesin.
			if ( ! get_option( self::STATUS ) ) {
				self::start();
			}
		}
	}

	/** Yeni üretimi başlatır (1. parçayı kuyruğa atar). */
	public static function start() {
		self::enqueue( 1 );
	}

	public static function enqueue( $page ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK_CHUNK, array( (int) $page ), 'fatp' );
		} else {
			wp_schedule_single_event( time(), self::HOOK_CHUNK, array( (int) $page ) );
		}
	}

	/** Satır eşlemesine verilecek bağlam. */
	public static function ctx() {
		$ctx = array(
			'currency'             => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'include_out_of_stock' => (bool) fatp_get_setting( 'include_out_of_stock' ),
			'brand_attribute'      => (string) fatp_get_setting( 'brand_attribute' ),
			'image_width'          => array( __CLASS__, 'image_width' ),
			'exclude'              => static function ( $p ) {
				return (string) apply_filters( 'fatp_feed_exclude', '', $p );
			},
		);
		return apply_filters( 'fatp_feed_ctx', $ctx );
	}

	/** Satır kimliğinin ana görselinin piksel genişliği; bulunamazsa null. */
	public static function image_width( $id ) {
		if ( ! function_exists( 'wc_get_product' ) || ! function_exists( 'wp_get_attachment_metadata' ) ) {
			return null;
		}
		$p = wc_get_product( $id );
		if ( ! $p ) {
			return null;
		}
		$image_id = $p->get_image_id();
		if ( ! $image_id && $p->get_parent_id() ) {
			$main     = wc_get_product( $p->get_parent_id() );
			$image_id = $main ? $main->get_image_id() : 0;
		}
		$meta = $image_id ? wp_get_attachment_metadata( $image_id ) : false;
		return is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : null;
	}

	/**
	 * Saf: bir satırın uyarı kodlarını ilerlemeye işler (kod başına sayım + en çok 50 örnek).
	 *
	 * @param array  $progress Üretim ilerlemesi (warnings, samples).
	 * @param string $id       Satır kimliği.
	 * @param array  $codes    Uyarı kodları.
	 * @return array
	 */
	public static function add_warnings( array $progress, $id, array $codes ) {
		if ( empty( $progress['warnings'] ) ) {
			$progress['warnings'] = array();
		}
		foreach ( $codes as $code ) {
			$progress['warnings'][ $code ] = ( isset( $progress['warnings'][ $code ] ) ? $progress['warnings'][ $code ] : 0 ) + 1;
			$total = 0;
			$same  = 0;
			foreach ( $progress['samples'] as $e ) {
				if ( isset( $e[2] ) && 'warn' === $e[2] ) {
					$total++;
					$same += $e[1] === $code ? 1 : 0;
				}
			}
			if ( $total < self::WARN_MAX && $same < self::WARN_CODE ) {
				$progress['samples'][] = array( (string) $id, $code, 'warn' );
			}
		}
		return $progress;
	}

	/** Bir sayfa ürün. Filtre null dışı dönerse onu kullanır (test/özelleştirme). */
	public static function products( $page ) {
		$custom = apply_filters( 'fatp_feed_products', null, $page, self::PER_PAGE );
		if ( null !== $custom ) {
			return (array) $custom;
		}
		return (array) wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => self::PER_PAGE,
				'paged'   => $page,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'type'    => array_merge( array_keys( wc_get_product_types() ), array( 'variable' ) ),
			)
		);
	}

	/**
	 * Bir parçayı işler.
	 *
	 * @param int $page 1'den başlar.
	 * @return string started|continued|done|locked|aborted|error
	 */
	public static function run_chunk( $page = 1 ) {
		$page = max( 1, (int) $page );
		$key  = FATP_Settings::ensure_key();
		$cols = FATP_Feed_Row::columns();

		if ( 1 === $page ) {
			if ( get_transient( self::LOCK ) ) {
				return 'locked';
			}
			set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
			if ( ! FATP_Feed_Writer::start( $key, $cols ) ) {
				delete_transient( self::LOCK );
				return 'error';
			}
			update_option( self::PROGRESS, array( 'started' => microtime( true ), 'count' => 0, 'skipped' => array(), 'warnings' => array(), 'samples' => array() ), false );
		} elseif ( ! get_transient( self::LOCK ) || ! is_array( get_option( self::PROGRESS ) ) ) {
			return 'aborted';
		} else {
			set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
		}

		$progress = get_option( self::PROGRESS );
		$ctx      = self::ctx();
		$products = self::products( $page );
		$rows     = array();
		foreach ( $products as $p ) {
			foreach ( FATP_Feed_Row::from_product( $p, $ctx ) as $r ) {
				if ( isset( $r['skip'] ) ) {
					$progress['skipped'][ $r['skip'] ] = ( isset( $progress['skipped'][ $r['skip'] ] ) ? $progress['skipped'][ $r['skip'] ] : 0 ) + 1;
					// Durum sayfasındaki "Products to fix" tablosu için en çok 50 örnek.
					$skip_samples = 0;
					foreach ( $progress['samples'] as $e ) {
						$skip_samples += isset( $e[2] ) ? 0 : 1;
					}
					if ( $skip_samples < self::SAMPLE_MAX ) {
						$progress['samples'][] = array( $r['id'], $r['skip'] );
					}
				} else {
					$rows[]   = $r;
					$progress = self::add_warnings( $progress, $r['id'], FATP_Feed_Row::warnings( $r, call_user_func( isset( $ctx['image_width'] ) ? $ctx['image_width'] : array( __CLASS__, 'image_width' ), $r['id'] ) ) );
				}
			}
		}
		FATP_Feed_Writer::append( $key, $rows, $cols );
		$progress['count'] += count( $rows );
		update_option( self::PROGRESS, $progress, false );

		if ( count( $products ) >= self::PER_PAGE ) {
			self::enqueue( $page + 1 );
			return 'continued';
		}

		FATP_Feed_Writer::finish( $key );
		update_option(
			self::STATUS,
			array(
				'time'     => time(),
				'duration' => round( microtime( true ) - $progress['started'], 2 ),
				'count'    => $progress['count'],
				'skipped'  => $progress['skipped'],
				'warnings' => $progress['warnings'],
				'samples'  => $progress['samples'],
			),
			false
		);
		delete_option( self::PROGRESS );
		delete_transient( self::LOCK );
		return 'done';
	}
}
