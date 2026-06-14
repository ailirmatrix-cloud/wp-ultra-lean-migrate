<?php
/**
 * Database exporter.
 *
 * @package TheExporter
 */

namespace TheExporter\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class Dumper
 */
class Dumper {

	/**
	 * Check if mysqldump CLI is available.
	 *
	 * @return bool
	 */
	public static function has_mysqldump() {
		if ( ! function_exists( 'exec' ) || ! function_exists( 'escapeshellarg' ) ) {
			return false;
		}
		$out = array();
		$code = 0;
		@exec( 'mysqldump --version', $out, $code );
		return 0 === $code;
	}

	/**
	 * Export database to the specified path.
	 *
	 * @param string $file_path Destination gz path.
	 * @return bool
	 */
	public static function export( $file_path ) {
		// Ensure destination folder exists
		wp_mkdir_p( dirname( $file_path ) );

		if ( self::has_mysqldump() ) {
			$success = self::export_cli( $file_path );
			if ( $success && file_exists( $file_path ) && filesize( $file_path ) > 0 ) {
				return true;
			}
		}

		return self::export_php( $file_path );
	}

	/**
	 * Export using mysqldump CLI.
	 *
	 * @param string $file_path
	 * @return bool
	 */
	private static function export_cli( $file_path ) {
		$host = DB_HOST;
		$port = '';
		if ( false !== strpos( $host, ':' ) ) {
			list( $host, $port ) = explode( ':', $host, 2 );
		}

		$cmd = sprintf(
			'mysqldump --opt --single-transaction --host=%s %s --user=%s --password=%s %s | gzip > %s',
			escapeshellarg( $host ),
			$port ? '--port=' . escapeshellarg( $port ) : '',
			escapeshellarg( DB_USER ),
			escapeshellarg( DB_PASSWORD ),
			escapeshellarg( DB_NAME ),
			escapeshellarg( $file_path )
		);

		$out = array();
		$code = 0;
		@exec( $cmd, $out, $code );
		return 0 === $code;
	}

	/**
	 * Fallback PHP database export.
	 *
	 * @param string $file_path
	 * @return bool
	 */
	private static function export_php( $file_path ) {
		global $wpdb;

		$gz = @gzopen( $file_path, 'wb9' );
		if ( ! $gz ) {
			return false;
		}

		gzwrite( $gz, "-- The Exporter Ultra-Lean PHP Dump\n" );
		gzwrite( $gz, "-- Date: " . gmdate( 'Y-m-d H:i:s' ) . " GMT\n\n" );
		gzwrite( $gz, "SET FOREIGN_KEY_CHECKS=0;\n\n" );

		$tables = $wpdb->get_col( "SHOW TABLES" );
		foreach ( $tables as $table ) {
			$create_res = $wpdb->get_row( "SHOW CREATE TABLE `$table`", ARRAY_N );
			if ( ! $create_res ) {
				continue;
			}
			gzwrite( $gz, "DROP TABLE IF EXISTS `$table`;\n" );
			gzwrite( $gz, $create_res[1] . ";\n\n" );

			$columns = $wpdb->get_col( "DESCRIBE `$table`" );
			$col_list = implode( '`, `', $columns );

			$offset = 0;
			$batch_size = 1000;
			while ( true ) {
				$rows = $wpdb->get_results( "SELECT * FROM `$table` LIMIT $batch_size OFFSET $offset", ARRAY_N );
				if ( empty( $rows ) ) {
					break;
				}

				$insert_queries = array();
				foreach ( $rows as $row ) {
					$values = array();
					foreach ( $row as $val ) {
						if ( is_null( $val ) ) {
							$values[] = 'NULL';
						} else {
							$values[] = "'" . esc_sql( $val ) . "'";
						}
					}
					$insert_queries[] = "(" . implode( ', ', $values ) . ")";
				}

				if ( ! empty( $insert_queries ) ) {
					$sql = "INSERT INTO `$table` (`$col_list`) VALUES \n" . implode( ",\n", $insert_queries ) . ";\n";
					gzwrite( $gz, $sql );
				}

				$offset += $batch_size;
				unset( $rows, $insert_queries );
			}
			gzwrite( $gz, "\n" );
		}

		gzwrite( $gz, "SET FOREIGN_KEY_CHECKS=1;\n" );
		gzclose( $gz );
		return true;
	}
}
