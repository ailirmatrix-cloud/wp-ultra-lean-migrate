<?php
/**
 * Main plugin bootstrap.
 *
 * @package TheExporter
 */

namespace TheExporter;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
class Plugin {

	/**
	 * Initialize plugin.
	 */
	public static function init() {
		Settings::init();

		if ( is_admin() ) {
			Admin\AdminMenu::init();
		}
	}
}
