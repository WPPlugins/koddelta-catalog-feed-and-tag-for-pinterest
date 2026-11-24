<?php
defined( 'ABSPATH' ) || exit;

/**
 * Feed dosyası yazımı: uploads/fatp/feed-<anahtar>.csv. Parça parça geçici dosyaya
 * eklenir, son parçada rename edilir; yarım dosya hiç yayınlanmaz.
 */
class FATP_Feed_Writer {

	/** Feed dizini (sonda eğik çizgi yok). */
	public static function dir() {
		$u = wp_upload_dir();
		return rtrim( $u['basedir'], '/\\' ) . '/fatp';
	}

	public static function feed_path( $key ) {
		return self::dir() . '/feed-' . preg_replace( '/[^A-Za-z0-9]/', '', (string) $key ) . '.csv';
	}

	public static function tmp_path( $key ) {
		return self::feed_path( $key ) . '.tmp';
	}

	public static function feed_url( $key ) {
		$u = wp_upload_dir();
		return rtrim( $u['baseurl'], '/' ) . '/fatp/feed-' . preg_replace( '/[^A-Za-z0-9]/', '', (string) $key ) . '.csv';
	}

	/** Dizini ve dizin listelemeyi kapatan index.php'yi oluşturur. */
	public static function ensure_dir() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$idx = $dir . '/index.php';
		if ( is_dir( $dir ) && ! file_exists( $idx ) ) {
			file_put_contents( $idx, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return is_dir( $dir ) && is_writable( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Bir CSV alanı: virgül, tırnak, satır sonu varsa tırnaklanır, tırnak ikilenir. */
	public static function csv_field( $v ) {
		$v = (string) $v;
		if ( preg_match( '/[",\r\n]/', $v ) ) {
			return '"' . str_replace( '"', '""', $v ) . '"';
		}
		return $v;
	}

	/** Sütun sırasına göre tek satır (sonunda "\n"). */
	public static function csv_line( array $row, array $columns ) {
		$out = array();
		foreach ( $columns as $c ) {
			$out[] = self::csv_field( isset( $row[ $c ] ) ? $row[ $c ] : '' );
		}
		return implode( ',', $out ) . "\n";
	}

	/** Geçici dosyayı başlık satırıyla sıfırlar. */
	public static function start( $key, array $columns ) {
		if ( ! self::ensure_dir() ) {
			return false;
		}
		return false !== file_put_contents( self::tmp_path( $key ), implode( ',', $columns ) . "\n", LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Satırları geçici dosyaya ekler. */
	public static function append( $key, array $rows, array $columns ) {
		$buf = '';
		foreach ( $rows as $row ) {
			$buf .= self::csv_line( $row, $columns );
		}
		return false !== file_put_contents( self::tmp_path( $key ), $buf, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Geçici dosyayı yayına alır. */
	public static function finish( $key ) {
		return rename( self::tmp_path( $key ), self::feed_path( $key ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Anahtara ait feed ve geçici dosyayı siler. */
	public static function delete_feed( $key ) {
		foreach ( array( self::feed_path( $key ), self::tmp_path( $key ) ) as $f ) {
			if ( file_exists( $f ) ) {
				unlink( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
	}
}
