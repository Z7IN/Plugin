<?php
require __DIR__ . '/bootstrap.php';

$failures = 0;
$checks = 0;
function check( $condition, $label ) {
	global $failures, $checks;
	$checks++;
	if ( ! $condition ) { $failures++; echo "FAIL: {$label}\n"; }
}

$repo = vcd_repository();
$admin_id = 1;
$manager_id = wp_insert_user( array( 'user_login' => 'auth-manager-' . uniqid(), 'user_pass' => wp_generate_password(), 'user_email' => 'auth-manager-' . uniqid() . '@example.com', 'role' => 'credential_manager' ) );
$subscriber_id = wp_insert_user( array( 'user_login' => 'auth-subscriber-' . uniqid(), 'user_pass' => wp_generate_password(), 'user_email' => 'auth-subscriber-' . uniqid() . '@example.com', 'role' => 'subscriber' ) );
check( ! is_wp_error( $manager_id ) && ! is_wp_error( $subscriber_id ), 'role fixtures created' );

$admin = new VCD_Admin( $repo );
$pages = array(
	'render_dashboard'   => 'vcd_view',
	'render_vendors'     => 'vcd_view',
	'render_exceptions'  => 'vcd_view',
	'render_messages'    => 'vcd_view',
	'render_requirements' => 'vcd_manage',
	'render_data'        => 'vcd_manage',
	'render_settings'    => 'vcd_settings',
);

foreach ( array( $subscriber_id, $manager_id ) as $user_id ) {
	wp_set_current_user( $user_id );
	$is_manager = $manager_id === $user_id;
	foreach ( $pages as $method => $capability ) {
		$expected_allowed = $is_manager && 'vcd_settings' !== $capability;
		check( user_can( $user_id, $capability ) === $expected_allowed, "$method expected capability mapping for user $user_id" );
	}
	check( ! user_can( $user_id, 'manage_vendor_credentials' ) || user_can( $user_id, 'vcd_settings' ) === false, 'sensitive hold/settings cap separated from manager' );
}

wp_set_current_user( $admin_id );
foreach ( $pages as $method => $capability ) {
	check( current_user_can( $capability ), "administrator retains $capability" );
}

// Map wp_die to an exception so every denied callback can be exercised in one
// disposable Playground process without terminating the suite.
add_filter(
	'wp_die_handler',
	function () {
		return function ( $message, $title = '', $args = array() ) {
			$GLOBALS['vcd_test_die_status'] = isset( $args['response'] ) ? (int) $args['response'] : 0;
			throw new RuntimeException( 'VCD_DIE' );
		};
	}
);

function vcd_capture_callback( $callback ) {
	$previous_level = ob_get_level();
	ob_start();
	$thrown = '';
	try {
		call_user_func( $callback );
	} catch ( RuntimeException $exception ) {
		$thrown = $exception->getMessage();
	} catch ( Exception $exception ) {
		$thrown = 'EXCEPTION:' . $exception->getMessage();
	}
	while ( ob_get_level() > $previous_level ) {
		ob_end_clean();
	}
	return $thrown;
}

function vcd_expect_denied( $callback, $label ) {
	global $checks, $failures;
	$checks++;
	$thrown = vcd_capture_callback( $callback );
	$denied = 'VCD_DIE' === $thrown && 403 === $GLOBALS['vcd_test_die_status'];
	if ( ! $denied ) {
		$failures++;
		echo "FAIL: {$label} (thrown={$thrown}, status=" . (int) $GLOBALS['vcd_test_die_status'] . ")\n";
	}
	$GLOBALS['vcd_test_die_status'] = 0;
}

function vcd_expect_allowed( $callback, $label ) {
	global $checks, $failures;
	$checks++;
	$thrown = vcd_capture_callback( $callback );
	$allowed = '' === $thrown;
	if ( ! $allowed ) {
		$failures++;
		echo "FAIL: {$label} (thrown={$thrown}, status=" . (int) $GLOBALS['vcd_test_die_status'] . ")\n";
	}
	$GLOBALS['vcd_test_die_status'] = 0;
}

wp_set_current_user( $admin_id );
foreach ( array_keys( $pages ) as $method ) {
	vcd_expect_allowed( array( $admin, $method ), "$method allowed renderer completes for administrator" );
}

foreach ( array( $subscriber_id, $manager_id ) as $user_id ) {
	wp_set_current_user( $user_id );
	$is_manager = $manager_id === $user_id;
	foreach ( $pages as $method => $capability ) {
		$expected_allowed = $is_manager && 'vcd_settings' !== $capability;
		if ( $expected_allowed ) {
			vcd_expect_allowed( array( $admin, $method ), "$method allowed renderer completes for user $user_id" );
		} else {
			vcd_expect_denied( array( $admin, $method ), "$method direct callback denied with 403 for user $user_id" );
		}
	}
}

$denied_actions = array(
	'subscriber save_vendor'    => array( $subscriber_id, 'save_vendor', 'save_vendor' ),
	'subscriber export_current' => array( $subscriber_id, 'export_current', 'export_current' ),
	'subscriber download'       => array( $subscriber_id, 'download', 'vcd_download' ),
	'manager save_settings'     => array( $manager_id, 'save_settings', 'save_settings' ),
);
foreach ( $denied_actions as $label => $fixture ) {
	list( $user_id, $action, $nonce_action ) = $fixture;
	wp_set_current_user( $user_id );
	$_REQUEST['vcd_action'] = $action;
	$_GET['vcd_action']     = $action;
	$_POST['vcd_action']    = $action;
	$_REQUEST['vcd_nonce']  = wp_create_nonce( $nonce_action );
	$_POST['vcd_nonce']     = $_REQUEST['vcd_nonce'];
	$_GET['vcd_nonce']      = $_REQUEST['vcd_nonce'];
	vcd_expect_denied( array( $admin, 'handle_actions' ), "$label valid-nonce action blocked by capability before processing" );
	unset( $_REQUEST['vcd_action'], $_POST['vcd_action'], $_GET['vcd_action'], $_REQUEST['vcd_nonce'], $_POST['vcd_nonce'], $_GET['vcd_nonce'] );
}

// Use an action the manager may perform so this reaches nonce verification.
wp_set_current_user( $manager_id );
$_REQUEST['vcd_action'] = 'save_vendor';
$_POST['vcd_action']    = 'save_vendor';
$_REQUEST['vcd_nonce']  = 'invalid-nonce';
$_POST['vcd_nonce']     = 'invalid-nonce';
$checks++;
$csrf_thrown = vcd_capture_callback( array( $admin, 'handle_actions' ) );
if ( 'VCD_DIE' !== $csrf_thrown || 403 !== (int) $GLOBALS['vcd_test_die_status'] ) {
	$failures++;
	echo "FAIL: invalid admin nonce rejected (thrown={$csrf_thrown})\n";
}
unset( $_REQUEST['vcd_action'], $_POST['vcd_action'], $_REQUEST['vcd_nonce'], $_POST['vcd_nonce'] );

echo "AUTHORIZATION CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
