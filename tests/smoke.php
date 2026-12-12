<?php
require __DIR__ . '/bootstrap.php';

function vcd_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
	echo "PASS: {$message}\n";
}

global $wpdb;
$tables = array( 'vendors', 'profiles', 'types', 'profile_requirements', 'credentials', 'versions', 'review_events', 'tokens', 'messages', 'message_items', 'activity' );
foreach ( $tables as $table ) {
	$name = vcd_table( $table );
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );
	vcd_test_assert( $found === $name, "table {$table} exists" );
}
vcd_test_assert( get_option( 'vcd_db_version' ) === VCD_DB_VERSION, 'database version recorded' );
vcd_test_assert( get_role( 'credential_manager' )->has_cap( 'vcd_manage' ), 'manager capability exists' );
$profiles = vcd_repository()->get_profiles();
vcd_test_assert( count( $profiles ) >= 2, 'starter profiles seeded' );
echo "SMOKE OK\n";
