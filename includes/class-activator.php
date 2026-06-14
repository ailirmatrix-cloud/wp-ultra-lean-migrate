<?php
/**
 * Plugin activation.
 *
 * @package TheExporter
 */

namespace TheExporter;

defined( 'ABSPATH' ) || exit;

/**
 * Class Activator
 */
class Activator {

	/**
	 * Run on activation.
	 */
	public static function activate() {
		self::create_directories();
		flush_rewrite_rules();
	}

	/**
	 * Create default export/import directories with protection.
	 */
	private static function create_directories() {
		$paths = array(
			WP_CONTENT_DIR . '/migration-exports',
			WP_CONTENT_DIR . '/migration-imports',
		);

		foreach ( $paths as $path ) {
			if ( ! is_dir( $path ) ) {
				wp_mkdir_p( $path );
			}
			self::protect_directory( $path );
		}
	}

	/**
	 * Protect directories with htaccess and index.php.
	 */
	private static function protect_directory( $path ) {
		$htaccess = $path . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			@file_put_contents( $htaccess, "Deny from all\n" );
		}
		$index = $path . '/index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php // Silence is golden\n" );
		}
	}
}
