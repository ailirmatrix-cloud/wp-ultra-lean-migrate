<?php
/**
 * Admin menu and AJAX endpoints registration.
 *
 * @package TheExporter
 */

namespace TheExporter\Admin;

defined( 'ABSPATH' ) || exit;

use TheExporter\Settings;

/**
 * Class AdminMenu
 */
class AdminMenu {

	/**
	 * Init admin actions.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		// Register AJAX actions
		add_action( 'wp_ajax_te_start_export', array( __CLASS__, 'ajax_start_export' ) );
		add_action( 'wp_ajax_te_export_chunk', array( __CLASS__, 'ajax_export_chunk' ) );
		add_action( 'wp_ajax_te_check_import_files', array( __CLASS__, 'ajax_check_import_files' ) );
		
		add_action( 'wp_ajax_te_import_files', array( __CLASS__, 'ajax_import_files' ) );
		add_action( 'wp_ajax_te_import_database', array( __CLASS__, 'ajax_import_database' ) );
		add_action( 'wp_ajax_te_import_finalize', array( __CLASS__, 'ajax_import_finalize' ) );
	}

	/**
	 * Register menu pages.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'The Exporter', 'the-exporter' ),
			__( 'The Exporter', 'the-exporter' ),
			'manage_options',
			'the-exporter-migrate',
			array( __CLASS__, 'render_migrate' ),
			'dashicons-database-export',
			80
		);

		// Subpages removed for ultra-lean version.
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'the-exporter' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'te-tokens',
			TE_PLUGIN_URL . 'admin/assets/css/tokens.css',
			array(),
			TE_VERSION
		);
		wp_enqueue_style(
			'te-glass',
			TE_PLUGIN_URL . 'admin/assets/css/glass.css',
			array( 'te-tokens' ),
			TE_VERSION
		);
		wp_enqueue_style(
			'te-admin',
			TE_PLUGIN_URL . 'admin/assets/css/admin.css',
			array( 'te-glass' ),
			TE_VERSION
		);

		wp_enqueue_script(
			'te-admin',
			TE_PLUGIN_URL . 'admin/assets/js/admin.js',
			array( 'jquery' ),
			TE_VERSION . '.' . time(),
			true
		);

		wp_localize_script( 'te-admin', 'teAdmin', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'te_migration_nonce' ),
			'home_url' => home_url(),
		) );
	}

	/**
	 * Render migrate views router.
	 */
	public static function render_migrate() {
		self::render_page( __( 'Migrate', 'the-exporter' ), 'migrate', 'views/migrate.php', true );
	}


	/**
	 * Render page template with layout shell.
	 *
	 * @param string $title
	 * @param string $active
	 * @param string $view_file
	 * @param bool   $wizard_mode
	 */
	private static function render_page( $title, $active, $view_file, $wizard_mode = false ) {
		ob_start();
		include TE_PLUGIN_DIR . 'admin/' . $view_file;
		$content = ob_get_clean();

		$active_page      = $active;
		$te_wizard_layout = $wizard_mode;
		include TE_PLUGIN_DIR . 'admin/views/layout.php';
	}

	/**
	 * AJAX helper to capture any fatal errors or exceptions and return them as JSON.
	 *
	 * @param callable $callback Function to execute.
	 */
	private static function run_ajax_with_error_capture( $callback ) {
		@ini_set( 'display_errors', 0 );
		error_reporting( E_ALL );

		ob_start();

		set_error_handler( function( $errno, $errstr, $errfile, $errline ) {
			if ( 0 === error_reporting() ) {
				return false;
			}
			throw new \ErrorException( $errstr, 0, $errno, $errfile, $errline );
		} );

		register_shutdown_function( function() {
			$error = error_get_last();
			if ( $error && in_array( $error['type'], array( E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true ) ) {
				if ( ob_get_length() ) {
					ob_clean();
				}
				wp_send_json_error( array(
					'error' => sprintf( 'Fatal Error: %s in %s on line %d', $error['message'], $error['file'], $error['line'] )
				) );
			}
		} );

		try {
			call_user_func( $callback );
			$output = ob_get_clean();
			if ( ! empty( $output ) ) {
				wp_send_json_error( array( 'error' => 'Unexpected output: ' . $output ) );
			}
		} catch ( \Throwable $e ) {
			if ( ob_get_length() ) {
				ob_clean();
			}
			wp_send_json_error( array(
				'error' => sprintf( 'Exception: %s in %s on line %d', $e->getMessage(), $e->getFile(), $e->getLine() )
			) );
		}
	}

	/**
	 * AJAX: Start backup export.
	 */
	public static function ajax_start_export() {
		self::run_ajax_with_error_capture( function() {
			@set_time_limit( 300 );
			@ini_set( 'memory_limit', '512M' );
			@ini_set( 'max_execution_time', '300' );

			check_ajax_referer( 'te_migration_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'error' => __( 'Permission denied', 'the-exporter' ) ) );
			}

			$export_dir = WP_CONTENT_DIR . '/migration-exports';
			$db_file = $export_dir . '/db.sql.gz';
			$files_file = $export_dir . '/files.tar';

			// Step 1: Database dump
			$db_success = \TheExporter\Database\Dumper::export( $db_file );
			if ( ! $db_success ) {
				wp_send_json_error( array( 'error' => __( 'Database export failed', 'the-exporter' ) ) );
			}

			// Step 2: Files packing (initiates list or uses CLI)
			$result = \TheExporter\Files\Tar::pack( $files_file );

			if ( isset( $result['status'] ) && 'partial' === $result['status'] ) {
				wp_send_json_success( array(
					'status'     => 'partial',
					'next_index' => 0
				) );
			} elseif ( isset( $result['status'] ) && 'done' === $result['status'] ) {
				wp_send_json_success( array(
					'status'     => 'done',
					'db_size'    => file_exists( $db_file ) ? filesize( $db_file ) : 0,
					'files_size' => file_exists( $files_file ) ? filesize( $files_file ) : 0,
				) );
			} else {
				$msg = isset( $result['message'] ) ? $result['message'] : __( 'Files packing failed', 'the-exporter' );
				wp_send_json_error( array( 'error' => $msg ) );
			}
		} );
	}

	/**
	 * AJAX: Chunked file packing.
	 */
	public static function ajax_export_chunk() {
		self::run_ajax_with_error_capture( function() {
			check_ajax_referer( 'te_migration_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'error' => __( 'Permission denied', 'the-exporter' ) ) );
			}

			$export_dir = WP_CONTENT_DIR . '/migration-exports';
			$files_file = $export_dir . '/files.tar';
			$manifest_path = $export_dir . '/files_list.txt';
			$next_index = isset( $_POST['next_index'] ) ? (int) $_POST['next_index'] : 0;

			$result = \TheExporter\Files\Tar::pack_chunk( $files_file, $manifest_path, $next_index );

			if ( isset( $result['status'] ) && 'partial' === $result['status'] ) {
				wp_send_json_success( array(
					'status'     => 'partial',
					'next_index' => $result['next_index'],
					'percentage' => $result['percentage']
				) );
			} elseif ( isset( $result['status'] ) && 'done' === $result['status'] ) {
				$db_file = $export_dir . '/db.sql.gz';
				wp_send_json_success( array(
					'status'     => 'done',
					'db_size'    => file_exists( $db_file ) ? filesize( $db_file ) : 0,
					'files_size' => file_exists( $files_file ) ? filesize( $files_file ) : 0,
				) );
			} else {
				$msg = isset( $result['message'] ) ? $result['message'] : __( 'Files packing failed', 'the-exporter' );
				wp_send_json_error( array( 'error' => $msg ) );
			}
		} );
	}

	/**
	 * AJAX: Check if uploaded files exist in imports folder.
	 */
	public static function ajax_check_import_files() {
		self::run_ajax_with_error_capture( function() {
			check_ajax_referer( 'te_migration_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'error' => __( 'Permission denied', 'the-exporter' ) ) );
			}

			$import_dir = WP_CONTENT_DIR . '/migration-imports';
			$db_file = $import_dir . '/db.sql.gz';
			$files_file = $import_dir . '/files.tar';

			$db_exists = file_exists( $db_file ) && filesize( $db_file ) > 0;
			$files_exists = file_exists( $files_file ) && filesize( $files_file ) > 0;

			wp_send_json_success( array(
				'db_exists'    => $db_exists,
				'db_size'      => $db_exists ? filesize( $db_file ) : 0,
				'files_exists' => $files_exists,
				'files_size'   => $files_exists ? filesize( $files_file ) : 0,
				'import_path'  => $import_dir,
			) );
		} );
	}

	/**
	 * AJAX: Import Step 1 - Extract Files.
	 */
	public static function ajax_import_files() {
		self::run_ajax_with_error_capture( function() {
			@set_time_limit( 300 );
			@ini_set( 'memory_limit', '512M' );
			@ini_set( 'max_execution_time', '300' );

			check_ajax_referer( 'te_migration_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'error' => __( 'Permission denied', 'the-exporter' ) ) );
			}

			$import_dir = WP_CONTENT_DIR . '/migration-imports';
			$files_file = $import_dir . '/files.tar';
			$offset     = isset( $_POST['offset'] ) ? (int) $_POST['offset'] : 0;

			if ( ! file_exists( $files_file ) ) {
				wp_send_json_error( array( 'error' => __( 'Files backup missing', 'the-exporter' ) ) );
			}

			$result = \TheExporter\Files\Tar::unpack( $files_file, $offset );
			
			if ( isset( $result['status'] ) && 'partial' === $result['status'] ) {
				wp_send_json_success( array( 'status' => 'partial', 'offset' => $result['offset'] ) );
			} elseif ( isset( $result['status'] ) && 'done' === $result['status'] ) {
				wp_send_json_success( array( 'status' => 'done' ) );
			} else {
				$msg = isset( $result['message'] ) ? $result['message'] : __( 'Files extraction failed or timed out', 'the-exporter' );
				wp_send_json_error( array( 'error' => $msg ) );
			}
		} );
	}

	/**
	 * AJAX: Import Step 2 - Import Database.
	 */
	public static function ajax_import_database() {
		self::run_ajax_with_error_capture( function() {
			@set_time_limit( 300 );
			@ini_set( 'memory_limit', '512M' );
			@ini_set( 'max_execution_time', '300' );

			check_ajax_referer( 'te_migration_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'error' => __( 'Permission denied', 'the-exporter' ) ) );
			}

			$import_dir = WP_CONTENT_DIR . '/migration-imports';
			$db_file = $import_dir . '/db.sql.gz';

			if ( ! file_exists( $db_file ) ) {
				wp_send_json_error( array( 'error' => __( 'Database backup missing', 'the-exporter' ) ) );
			}

			$db_success = \TheExporter\Database\Importer::import( $db_file );
			if ( ! $db_success ) {
				wp_send_json_error( array( 'error' => __( 'Database import failed', 'the-exporter' ) ) );
			}

			wp_send_json_success();
		} );
	}

	/**
	 * AJAX: Import Step 3 - Search & Replace and Cleanup.
	 */
	public static function ajax_import_finalize() {
		self::run_ajax_with_error_capture( function() {
			@set_time_limit( 300 );
			@ini_set( 'memory_limit', '512M' );
			@ini_set( 'max_execution_time', '300' );

			check_ajax_referer( 'te_migration_nonce', 'nonce' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'error' => __( 'Permission denied', 'the-exporter' ) ) );
			}

			$old_url = isset( $_POST['old_url'] ) ? esc_url_raw( wp_unslash( $_POST['old_url'] ) ) : '';
			$new_url = home_url();

			$old_url = untrailingslashit( $old_url );
			$new_url = untrailingslashit( $new_url );

			if ( ! empty( $old_url ) && $old_url !== $new_url ) {
				\TheExporter\Database\Importer::search_replace( $old_url, $new_url );
			}

			$import_dir = WP_CONTENT_DIR . '/migration-imports';
			@unlink( $import_dir . '/db.sql.gz' );
			@unlink( $import_dir . '/files.tar' );

			wp_send_json_success( array( 'message' => __( 'Import completed successfully', 'the-exporter' ) ) );
		} );
	}
}
