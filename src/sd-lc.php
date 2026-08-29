<?php
/**
 * Plugin Name: SD - Link Creator
 * Plugin URI:  https://github.com/im-JvD/secure-downloads
 * Description: Secure, modular and extensible download manager for WordPress.
 * Version:     1.0.1
 * Author:      im-JvD
 * Author URI:  https://mohamadjavadkarimi.ir/
 * Text Domain: secure-downloads
 * Domain Path: /languages
 *
 * Requires at least: 6.0
 * Requires PHP: 8.2
 *
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// -----------------------------------------------------------------------------
// Debug support
// -----------------------------------------------------------------------------
if ( ! defined( 'SD_DEBUG' ) ) {
	define( 'SD_DEBUG', ( defined( 'WP_DEBUG' ) && WP_DEBUG ) );
}

if ( SD_DEBUG ) {
	@ini_set( 'display_errors', '0' );
	@ini_set( 'log_errors', '1' );
	@ini_set( 'error_log', WP_CONTENT_DIR . '/debug.log' );
}

// -----------------------------------------------------------------------------
// Plugin constants
// -----------------------------------------------------------------------------
define( 'SD_VERSION', '1.0.1' );
define( 'SD_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Centralized public identity/release configuration (also used by tooling).
require_once SD_PLUGIN_DIR . 'includes/config.php';
require_once SD_PLUGIN_DIR . 'includes/core/class-plugin-config.php';

// -----------------------------------------------------------------------------
// Core files
// -----------------------------------------------------------------------------
require_once SD_PLUGIN_DIR . 'includes/class-loader.php';
require_once SD_PLUGIN_DIR . 'includes/class-activator.php';
require_once SD_PLUGIN_DIR . 'includes/class-deactivator.php';
require_once SD_PLUGIN_DIR . 'includes/class-i18n.php';
require_once SD_PLUGIN_DIR . 'includes/class-plugin.php';

// -----------------------------------------------------------------------------
// Activation / Deactivation hooks
// -----------------------------------------------------------------------------
register_activation_hook( __FILE__, array( 'SD_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SD_Deactivator', 'deactivate' ) );

// -----------------------------------------------------------------------------
// Bootstrap plugin
// -----------------------------------------------------------------------------
function run_secure_downloads() {
	static $plugin = null;

	if ( null === $plugin ) {
		$plugin = new SD_Plugin();
	}

	$plugin->run();
}

run_secure_downloads();
