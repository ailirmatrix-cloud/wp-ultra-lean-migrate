<?php
/**
 * Tar compression and extraction engine (Uncompressed for hypersonic chunking).
 *
 * @package TheExporter
 */

namespace TheExporter\Files;

defined( 'ABSPATH' ) || exit;

/**
 * Class Tar
 */
class Tar {

	/**
	 * Check if tar CLI command is available.
	 *
	 * @return bool
	 */
	public static function has_tar_cli() {
		if ( ! function_exists( 'exec' ) || ! function_exists( 'escapeshellarg' ) ) {
			return false;
		}
		$out = array();
		$code = 0;
		@exec( 'tar --version', $out, $code );
		return 0 === $code;
	}

	/**
	 * Pack wp-content files into files.tar.
	 *
	 * @param string $file_path Destination tar path.
	 * @return array
	 */
	public static function pack( $file_path ) {
		wp_mkdir_p( dirname( $file_path ) );

		if ( self::has_tar_cli() ) {
			$success = self::pack_cli( $file_path );
			if ( $success && file_exists( $file_path ) && filesize( $file_path ) > 0 ) {
				return array( 'status' => 'done' );
			}
		}

		// Fallback: build file list to begin chunked export
		$manifest_path = dirname( $file_path ) . '/files_list.txt';
		$success = self::build_file_list( $manifest_path );
		if ( ! $success ) {
			return array( 'status' => 'error', 'message' => 'Failed to create file list manifest' );
		}

		return array( 'status' => 'partial', 'next_index' => 0 );
	}

	/**
	 * Unpack files.tar into wp-content.
	 *
	 * @param string $file_path Source tar path.
	 * @param int    $start_offset Offset to resume from.
	 * @return array
	 */
	public static function unpack( $file_path, $start_offset = 0 ) {
		if ( ! file_exists( $file_path ) ) {
			return array( 'status' => 'error', 'message' => 'File missing' );
		}

		// Only use CLI if we are starting fresh
		if ( 0 === (int) $start_offset ) {
			if ( self::has_tar_cli() ) {
				$success = self::unpack_cli( $file_path );
				if ( $success ) {
					return array( 'status' => 'done' );
				}
			}
		}

		return self::unpack_php( $file_path, $start_offset );
	}

	/**
	 * Pack files using system tar CLI (Uncompressed).
	 *
	 * @param string $file_path
	 * @return bool
	 */
	private static function pack_cli( $file_path ) {
		$source = WP_CONTENT_DIR;
		
		$cmd = sprintf(
			'tar -cf %s -C %s --exclude=migration-exports --exclude=migration-imports --exclude=cache --exclude=.git .',
			escapeshellarg( $file_path ),
			escapeshellarg( $source )
		);

		$out = array();
		$code = 0;
		@exec( $cmd, $out, $code );
		return 0 === $code;
	}

	/**
	 * Unpack files using system tar CLI (Uncompressed).
	 *
	 * @param string $file_path
	 * @return bool
	 */
	private static function unpack_cli( $file_path ) {
		$dest = WP_CONTENT_DIR;
		
		$cmd = sprintf(
			'tar -xf %s -C %s',
			escapeshellarg( $file_path ),
			escapeshellarg( $dest )
		);

		$out = array();
		$code = 0;
		@exec( $cmd, $out, $code );
		return 0 === $code;
	}

	/**
	 * Build text manifest of all files to pack.
	 *
	 * @param string $manifest_path Destination path for manifest.
	 * @return bool
	 */
	public static function build_file_list( $manifest_path ) {
		$source_dir = wp_normalize_path( WP_CONTENT_DIR );
		$fh = @fopen( $manifest_path, 'wb' );
		if ( ! $fh ) {
			return false;
		}

		$exclude_folders = array( 'migration-exports', 'migration-imports', 'cache', '.git' );

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $source_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $item ) {
			/** @var \SplFileInfo $item */
			if ( $item->isDir() ) {
				continue;
			}
			$pathname = wp_normalize_path( $item->getPathname() );
			$rel_path = ltrim( str_replace( $source_dir, '', $pathname ), '/' );

			// Check exclusions
			$skip = false;
			foreach ( $exclude_folders as $exclude ) {
				if ( 0 === strpos( $rel_path, $exclude . '/' ) || $rel_path === $exclude ) {
					$skip = true;
					break;
				}
			}
			if ( $skip ) {
				continue;
			}

			fwrite( $fh, $rel_path . "\n" );
		}

		fclose( $fh );
		return true;
	}

	/**
	 * Pack a chunk of files into files.tar.
	 *
	 * @param string $tar_path      Destination tar path.
	 * @param string $manifest_path Text file containing relative paths to pack.
	 * @param int    $start_index   Line index to start from in the manifest.
	 * @return array Status, next_index, percentage, etc.
	 */
	public static function pack_chunk( $tar_path, $manifest_path, $start_index = 0 ) {
		if ( ! file_exists( $manifest_path ) ) {
			return array( 'status' => 'error', 'message' => 'Manifest file missing' );
		}

		$source_dir = wp_normalize_path( WP_CONTENT_DIR );
		
		$mode = ( 0 === (int) $start_index ) ? 'wb' : 'ab';
		$tar = @fopen( $tar_path, $mode );
		if ( ! $tar ) {
			return array( 'status' => 'error', 'message' => 'Cannot open tar file for writing' );
		}

		$manifest_fh = @fopen( $manifest_path, 'rb' );
		if ( ! $manifest_fh ) {
			fclose( $tar );
			return array( 'status' => 'error', 'message' => 'Cannot open manifest file' );
		}

		// Count total lines to report percentage
		$total_files = 0;
		while ( ! feof( $manifest_fh ) ) {
			if ( fgets( $manifest_fh ) !== false ) {
				$total_files++;
			}
		}
		@rewind( $manifest_fh );

		// Seek to start_index
		$current_index = 0;
		while ( $current_index < $start_index && ! feof( $manifest_fh ) ) {
			fgets( $manifest_fh );
			$current_index++;
		}

		@set_time_limit( 0 );
		$start_time = time();

		while ( ! feof( $manifest_fh ) ) {
			// Yield after 15 seconds
			if ( time() - $start_time > 15 ) {
				fclose( $manifest_fh );
				fclose( $tar );
				return array(
					'status'     => 'partial',
					'next_index' => $current_index,
					'total'      => $total_files,
					'percentage' => $total_files > 0 ? round( ( $current_index / $total_files ) * 100 ) : 0
				);
			}

			$line = fgets( $manifest_fh );
			if ( false === $line ) {
				break;
			}

			$rel_path = trim( $line );
			if ( '' === $rel_path ) {
				$current_index++;
				continue;
			}

			$pathname = $source_dir . '/' . $rel_path;
			if ( ! file_exists( $pathname ) || is_dir( $pathname ) ) {
				$current_index++;
				continue;
			}

			$size  = (int) filesize( $pathname );
			$mtime = (int) filemtime( $pathname );

			$header = self::get_tar_header( $rel_path, $size, $mtime );
			fwrite( $tar, $header );

			// Write file content in blocks
			$handle = @fopen( $pathname, 'rb' );
			if ( $handle ) {
				while ( ! feof( $handle ) ) {
					$data = fread( $handle, 512 * 100 );
					if ( '' !== $data && false !== $data ) {
						fwrite( $tar, $data );
					}
				}
				fclose( $handle );
			}

			// Pad file contents to 512 bytes boundary
			$rem = $size % 512;
			if ( $rem > 0 ) {
				fwrite( $tar, str_repeat( "\0", 512 - $rem ) );
			}

			$current_index++;
		}

		// Write two 512-byte end blocks if we completed the list
		if ( feof( $manifest_fh ) ) {
			fwrite( $tar, str_repeat( "\0", 1024 ) );
			fclose( $manifest_fh );
			fclose( $tar );
			@unlink( $manifest_path );
			return array(
				'status'     => 'done',
				'total'      => $total_files,
				'percentage' => 100
			);
		}

		fclose( $manifest_fh );
		fclose( $tar );

		return array(
			'status'     => 'partial',
			'next_index' => $current_index,
			'total'      => $total_files,
			'percentage' => $total_files > 0 ? round( ( $current_index / $total_files ) * 100 ) : 0
		);
	}

	/**
	 * Fallback PHP Tar extractor (Chunked, Uncompressed).
	 *
	 * @param string $file_path
	 * @param int    $start_offset
	 * @return array
	 */
	public static function unpack_php( $file_path, $start_offset = 0 ) {
		$dest_dir = wp_normalize_path( WP_CONTENT_DIR );
		$fh = @fopen( $file_path, 'rb' );
		if ( ! $fh ) {
			return array( 'status' => 'error', 'message' => 'Cannot open tar file' );
		}

		@set_time_limit( 0 );
		$start_time = time();

		if ( $start_offset > 0 ) {
			@fseek( $fh, $start_offset );
		}

		$next_name = '';

		while ( ! feof( $fh ) ) {
			// Stop and yield to browser after 15 seconds
			if ( time() - $start_time > 15 ) {
				$offset = ftell( $fh );
				fclose( $fh );
				return array( 'status' => 'partial', 'offset' => $offset );
			}

			$header = fread( $fh, 512 );
			if ( false === $header || strlen( $header ) < 512 ) {
				break;
			}

			// If header is all null bytes, we are done
			if ( str_repeat( "\0", 512 ) === $header ) {
				break;
			}

			// Parse header
			$data = unpack(
				'a100name/a8mode/a8uid/a8gid/a12size/a12mtime/a8chksum/a1typeflag/a100linkname/a6magic/a2version/a32uname/a32gname/a8devmajor/a8devminor/a155prefix',
				$header
			);

			$name   = trim( str_replace( "\0", '', $data['name'] ) );
			$prefix = trim( str_replace( "\0", '', $data['prefix'] ) );
			$size   = octdec( trim( str_replace( "\0", '', $data['size'] ) ) );
			$type   = str_replace( "\0", '', $data['typeflag'] );

			// Handle GNU long link / long name
			if ( 'L' === $type || 'K' === $type ) {
				// Read name content
				$long_data = '';
				$remaining = $size;
				while ( $remaining > 0 ) {
					$read_size = min( $remaining, 512 * 100 );
					$chunk = fread( $fh, $read_size );
					if ( false === $chunk ) {
						break;
					}
					$long_data .= $chunk;
					$remaining -= strlen( $chunk );
				}
				// Skip padding bytes in tar stream
				$rem = $size % 512;
				if ( $rem > 0 ) {
					fread( $fh, 512 - $rem );
				}

				if ( 'L' === $type ) {
					$next_name = trim( str_replace( "\0", '', $long_data ) );
				}
				continue;
			}

			// Handle pax extended headers or other metadata blocks
			if ( 'x' === $type || 'g' === $type ) {
				// Read and discard pax content
				$remaining = $size;
				while ( $remaining > 0 ) {
					$read_size = min( $remaining, 512 * 100 );
					$chunk = fread( $fh, $read_size );
					if ( false === $chunk ) {
						break;
					}
					$remaining -= strlen( $chunk );
				}
				$rem = $size % 512;
				if ( $rem > 0 ) {
					fread( $fh, 512 - $rem );
				}
				continue;
			}

			// Determine target path
			if ( ! empty( $next_name ) ) {
				$rel_path = $next_name;
				$next_name = ''; // Reset for next file
			} else {
				$rel_path = $prefix ? $prefix . '/' . $name : $name;
			}

			$target_path = $dest_dir . '/' . ltrim( $rel_path, '/' );

			// Handle directories
			if ( '5' === $type ) {
				wp_mkdir_p( $target_path );
				continue;
			}

			if ( '0' === $type || "\0" === $type || '' === $type ) {
				// Standard file
				wp_mkdir_p( dirname( $target_path ) );
				$out = @fopen( $target_path, 'wb' );
				$remaining = $size;
				while ( $remaining > 0 ) {
					$read_size = min( $remaining, 512 * 100 );
					$chunk = fread( $fh, $read_size );
					if ( false === $chunk ) {
						break;
					}
					if ( $out ) {
						fwrite( $out, $chunk );
					}
					$remaining -= strlen( $chunk );
				}
				if ( $out ) {
					fclose( $out );
				}

				// Skip padding bytes in tar stream
				$rem = $size % 512;
				if ( $rem > 0 ) {
					fread( $fh, 512 - $rem );
				}
			} else {
				// Unknown typeflag, but we MUST advance the stream pointer if size > 0
				$remaining = $size;
				while ( $remaining > 0 ) {
					$read_size = min( $remaining, 512 * 100 );
					$chunk = fread( $fh, $read_size );
					if ( false === $chunk ) {
						break;
					}
					$remaining -= strlen( $chunk );
				}
				$rem = $size % 512;
				if ( $rem > 0 ) {
					fread( $fh, 512 - $rem );
				}
			}
		}

		fclose( $fh );
		return array( 'status' => 'done' );
	}

	/**
	 * Build standard USTAR 512-byte tar header.
	 *
	 * @param string $rel_path
	 * @param int    $size
	 * @param int    $mtime
	 * @return string
	 */
	private static function get_tar_header( $rel_path, $size, $mtime ) {
		$prefix = '';
		$name   = $rel_path;
		if ( strlen( $name ) >= 100 ) {
			$parts = explode( '/', $name );
			$name  = array_pop( $parts );
			$prefix = implode( '/', $parts );
			if ( strlen( $name ) >= 100 || strlen( $prefix ) >= 155 ) {
				$name = substr( $name, 0, 99 );
				$prefix = substr( $prefix, 0, 154 );
			}
		}

		$header = pack(
			'a100a8a8a8a12a12a8a1a100a6a2a32a32a8a8a155',
			$name,
			sprintf( '%07o', 0644 ),
			sprintf( '%07o', 0 ),
			sprintf( '%07o', 0 ),
			sprintf( '%011o', $size ),
			sprintf( '%011o', $mtime ),
			'        ',
			'0',
			'',
			'ustar',
			'00',
			'wordpress',
			'wordpress',
			'',
			'',
			$prefix
		);

		$checksum = 0;
		for ( $i = 0; $i < 512; $i++ ) {
			$checksum += ord( $header[ $i ] );
		}

		$checksum_octal = sprintf( '%06o', $checksum ) . "\0 ";
		for ( $i = 0; $i < 8; $i++ ) {
			$header[ 148 + $i ] = $checksum_octal[ $i ];
		}

		return $header;
	}
}
