<?php
/**
 * Test bootstrap for WordPress Playground CLI.
 */
define( 'VCD_TESTING', true );
require_once '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$plugin = '/wordpress/wp-content/plugins/vendor-credential-desk/vendor-credential-desk.php';
if ( ! is_plugin_active( 'vendor-credential-desk/vendor-credential-desk.php' ) ) {
	activate_plugin( $plugin, '', false, true );
}
require_once $plugin;
VCD_Activator::activate();

// Test-only mail transport. Returning a non-null value short-circuits wp_mail().
$GLOBALS['vcd_test_mail'] = array(
	'fail'     => false,
	'messages' => array(),
);
add_filter(
	'pre_wp_mail',
	function ( $null, $atts ) {
		if ( ! empty( $GLOBALS['vcd_test_mail']['fail'] ) ) {
			return false;
		}
		$GLOBALS['vcd_test_mail']['messages'][] = $atts;
		return true;
	},
	10,
	2
);
