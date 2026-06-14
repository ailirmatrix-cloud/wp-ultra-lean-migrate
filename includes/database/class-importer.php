<?php
/**
 * Database importer and search-and-replace engine.
 *
 * @package TheExporter
 */

namespace TheExporter\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class Importer
 */
class Importer {

	/**
	 * Check if mysql CLI is available.
	 *
	 * @return bool
	 */
	public static function has_mysql_cli() {
		if ( ! function_exists( 'exec' ) || ! function_exists( 'escapeshellarg' ) ) {
			return false;
		}
		$out = array();
		$code = 0;
		@exec( 'mysql --version', $out, $code );
		return 0 === $code;
	}

	/**
	 * Import database from the specified path.
	 *
	 * @param string $file_path Source gz path.
	 * @return bool
	 */
	public static function import( $file_path ) {
		if ( ! file_exists( $file_path ) ) {
			return false;
		}

		if ( self::has_mysql_cli() ) {
			$success = self::import_cli( $file_path );
			if ( $success ) {
				return true;
			}
		}

		return self::import_php( $file_path );
	}

	/**
	 * Import using mysql CLI.
	 *
	 * @param string $file_path
	 * @return bool
	 */
	private static function import_cli( $file_path ) {
		$host = DB_HOST;
		$port = '';
		if ( false !== strpos( $host, ':' ) ) {
			list( $host, $port ) = explode( ':', $host, 2 );
		}

		// gunzip -c db.sql.gz | mysql ...
		$cmd = sprintf(
			'gunzip -c %s | mysql --host=%s %s --user=%s --password=%s %s',
			escapeshellarg( $file_path ),
			escapeshellarg( $host ),
			$port ? '--port=' . escapeshellarg( $port ) : '',
			escapeshellarg( DB_USER ),
			escapeshellarg( DB_PASSWORD ),
			escapeshellarg( DB_NAME )
		);

		$out = array();
		$code = 0;
		@exec( $cmd, $out, $code );
		return 0 === $code;
	}

	/**
	 * Fallback PHP database import.
	 *
	 * @param string $file_path
	 * @return bool
	 */
	private static function import_php( $file_path ) {
		global $wpdb;

		$gz = @gzopen( $file_path, 'rb' );
		if ( ! $gz ) {
			return false;
		}

		@set_time_limit( 0 );

		$wpdb->query( 'SET FOREIGN_KEY_CHECKS=0;' );
		$wpdb->query( 'START TRANSACTION;' );

		$query = '';
		$query_count = 0;

		while ( ! gzeof( $gz ) ) {
			$line = gzgets( $gz, 40960 );
			if ( false === $line ) {
				break;
			}

			// Skip comments and empty lines
			$trimmed = trim( $line );
			if ( '' === $trimmed || 0 === strpos( $trimmed, '--' ) || 0 === strpos( $trimmed, '/*' ) ) {
				continue;
			}

			$query .= $line;

			// Check if we reached the end of the query statement
			if ( ';' === substr( $trimmed, -1 ) ) {
				$wpdb->query( $query );
				$query = '';
				$query_count++;

				// Commit and restart transaction periodically to prevent PHP memory limits
				if ( 0 === $query_count % 3000 ) {
					$wpdb->query( 'COMMIT;' );
					$wpdb->query( 'START TRANSACTION;' );
				}
			}
		}

		$wpdb->query( 'COMMIT;' );
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS=1;' );

		gzclose( $gz );
		return true;
	}

	/**
	 * Run serialization-aware domain search and replace.
	 *
	 * @param string $search  Old domain URL.
	 * @param string $replace New domain URL.
	 * @return void
	 */
	public static function search_replace( $search, $replace ) {
		global $wpdb;

		if ( empty( $search ) || empty( $replace ) || $search === $replace ) {
			return;
		}

		@set_time_limit( 0 );

		// 1. Simple replacements on posts (content, excerpt, guid)
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->posts} SET 
				post_content = REPLACE(post_content, %s, %s),
				post_excerpt = REPLACE(post_excerpt, %s, %s),
				guid = REPLACE(guid, %s, %s)",
			$search, $replace, $search, $replace, $search, $replace
		) );

		// 2. Serialization-aware search and replace on options
		$options = $wpdb->get_results( $wpdb->prepare(
			"SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_value LIKE %s",
			'%' . $wpdb->esc_like( $search ) . '%'
		) );
		foreach ( $options as $opt ) {
			$new_val = self::search_replace_value( $opt->option_value, $search, $replace );
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_id = %d",
				$new_val, (int) $opt->option_id
			) );
		}

		// 3. Serialization-aware search and replace on postmeta
		$postmeta = $wpdb->get_results( $wpdb->prepare(
			"SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s",
			'%' . $wpdb->esc_like( $search ) . '%'
		) );
		foreach ( $postmeta as $meta ) {
			$new_val = self::search_replace_value( $meta->meta_value, $search, $replace );
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_id = %d",
				$new_val, (int) $meta->meta_id
			) );
		}

		// 4. Serialization-aware search and replace on usermeta
		$usermeta = $wpdb->get_results( $wpdb->prepare(
			"SELECT umeta_id, meta_value FROM {$wpdb->usermeta} WHERE meta_value LIKE %s",
			'%' . $wpdb->esc_like( $search ) . '%'
		) );
		foreach ( $usermeta as $meta ) {
			$new_val = self::search_replace_value( $meta->meta_value, $search, $replace );
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->usermeta} SET meta_value = %s WHERE umeta_id = %d",
				$new_val, (int) $meta->umeta_id
			) );
		}
	}

	/**
	 * Recursive serialization-safe search and replace helper.
	 *
	 * @param mixed  $data
	 * @param string $search
	 * @param string $replace
	 * @return mixed
	 */
	public static function search_replace_value( $data, $search, $replace ) {
		if ( is_string( $data ) ) {
			if ( self::is_serialized( $data ) ) {
				$unserialized = @unserialize( $data );
				if ( false !== $unserialized ) {
					$replaced = self::search_replace_value( $unserialized, $search, $replace );
					return serialize( $replaced );
				}
			}
			return str_replace( $search, $replace, $data );
		}
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $val ) {
				$data[ $key ] = self::search_replace_value( $val, $search, $replace );
			}
		}
		if ( is_object( $data ) ) {
			$props = get_object_vars( $data );
			foreach ( $props as $key => $val ) {
				$data->$key = self::search_replace_value( $val, $search, $replace );
			}
		}
		return $data;
	}

	/**
	 * Helper to check if string is serialized.
	 *
	 * @param string $data
	 * @return bool
	 */
	private static function is_serialized( $data ) {
		$data = trim( $data );
		if ( 'N;' === $data ) {
			return true;
		}
		if ( strlen( $data ) < 4 ) {
			return false;
		}
		if ( ':' !== $data[1] ) {
			return false;
		}
		$lastc = substr( $data, -1 );
		if ( ';' !== $lastc && '}' !== $lastc ) {
			return false;
		}
		$token = $data[0];
		switch ( $token ) {
			case 's':
				if ( '"' !== substr( $data, -2, 1 ) ) {
					return false;
				}
			case 'a':
			case 'O':
				return (bool) preg_match( "/^{$token}:[0-9]+:/s", $data );
			case 'b':
			case 'i':
			case 'd':
				$end = ';' === $lastc ? '' : ';';
				return (bool) preg_match( "/^{$token}:[0-9.E-]+$end/s", $data );
		}
		return false;
	}
}
