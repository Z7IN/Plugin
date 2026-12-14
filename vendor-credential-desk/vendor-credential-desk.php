<?php
/**
 * Plugin Name: Vendor Credential Desk
 * Plugin URI: https://example.com/vendor-credential-desk
 * Description: Vendor credential requests, renewal reminders, human review, and explainable exception reporting for WordPress.
 * Version: 0.1.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Vendor Credential Desk
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: vendor-credential-desk
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VCD_VERSION', '0.1.1' );
define( 'VCD_DB_VERSION', '0.1.1' );
define( 'VCD_PLUGIN_FILE', __FILE__ );
define( 'VCD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VCD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once VCD_PLUGIN_DIR . 'includes/functions.php';
require_once VCD_PLUGIN_DIR . 'includes/class-activator.php';
require_once VCD_PLUGIN_DIR . 'includes/class-status.php';
require_once VCD_PLUGIN_DIR . 'includes/class-repository.php';
require_once VCD_PLUGIN_DIR . 'includes/class-files.php';
require_once VCD_PLUGIN_DIR . 'includes/class-tokens.php';
require_once VCD_PLUGIN_DIR . 'includes/class-mailer.php';
require_once VCD_PLUGIN_DIR . 'includes/class-activity.php';
require_once VCD_PLUGIN_DIR . 'includes/class-reminders.php';
require_once VCD_PLUGIN_DIR . 'includes/class-queue.php';
require_once VCD_PLUGIN_DIR . 'includes/class-csv.php';
require_once VCD_PLUGIN_DIR . 'includes/class-admin.php';
require_once VCD_PLUGIN_DIR . 'includes/class-portal.php';
require_once VCD_PLUGIN_DIR . 'includes/class-privacy.php';

register_activation_hook( __FILE__, array( 'VCD_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'VCD_Activator', 'deactivate' ) );

/**
 * Return the shared repository instance.
 *
 * @return VCD_Repository
 */
function vcd_repository() {
	static $repository = null;
	if ( null === $repository ) {
		$repository = new VCD_Repository();
	}
	return $repository;
}

/**
 * Bootstrap the plugin.
 *
 * @return void
 */
function vcd_bootstrap() {
	load_plugin_textdomain( 'vendor-credential-desk', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	if ( get_option( 'vcd_db_version' ) !== VCD_DB_VERSION ) {
		VCD_Activator::activate();
	}

	if ( is_admin() ) {
		new VCD_Admin( vcd_repository() );
	}

	new VCD_Portal( vcd_repository() );
	new VCD_Reminders( vcd_repository() );
	new VCD_Privacy( vcd_repository() );
}
add_action( 'plugins_loaded', 'vcd_bootstrap', 5 );
