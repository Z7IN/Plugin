<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/helpers.php';

$failures = 0;
$checks = 0;
function check( $condition, $label ) {
	global $failures, $checks;
	$checks++;
	if ( ! $condition ) { $failures++; echo "FAIL: {$label}\n"; }
}

global $wpdb;
$repo = vcd_repository();
$reminders = new VCD_Reminders( $repo );
$profile = $repo->get_profiles()[0];
$types = $repo->get_types();

// Full form can clear a hold while CSV-style partial data preserves it.
$vid = $repo->save_vendor( array( 'name' => 'Hold Clearing', 'email' => 'hold-clear-' . uniqid() . '@example.com', 'profile_id' => $profile->id, 'retention_locked' => 1 ) );
$repo->save_vendor( array( 'name' => 'Hold Clearing', 'email' => $repo->get_vendor( $vid )->email ), $vid );
check( 1 === (int) $repo->get_vendor( $vid )->retention_locked, 'partial update preserves hold' );
$repo->save_vendor( array( 'name' => 'Hold Clearing', 'email' => $repo->get_vendor( $vid )->email, 'vcd_full_vendor_form' => 1 ), $vid );
check( 0 === (int) $repo->get_vendor( $vid )->retention_locked, 'full form unchecked hold clears it' );

// Message bodies never retain raw portal URLs.
$requirements = $repo->get_requirements( $vid, $profile->id );
$manual = $reminders->send_manual( $repo->get_vendor( $vid ), $requirements, 1 );
check( is_int( $manual ), 'manual request sent' );
$message = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vcd_table( 'messages' ) . ' WHERE id=%d', $manual ) );
check( false === strpos( $message->body, 'vcd_portal=' ) && false === strpos( $message->body, 'http' ), 'audit body has no raw portal URL: ' . substr( $message->body, 0, 80 ) );
check( '' !== $message->recipient && 'request-v1' === $message->template_version, 'recipient and template audit fields retained' );

// Minimum interval creates an explicit deferred outcome once an item is due.
$settings = array_merge( vcd_default_settings(), array( 'min_interval_days' => 30, 'followup_days' => 0, 'max_auto_messages' => 20 ) );
vcd_update_settings( $settings );
$deferred = $reminders->process_vendor( $repo->get_vendor( $vid ), $settings );
check( isset( $deferred['deferred'] ), 'near-term repeat is deferred' );
$deferred_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . vcd_table( 'messages' ) . " WHERE vendor_id=%d AND status='deferred' ORDER BY id DESC LIMIT 1", $vid ) );
check( $deferred_row && 'deferred' === $deferred_row->status, 'deferred status persisted and distinguishable from skipped' );

// Duplicate-email privacy processing handles every matching row.
$email = 'shared-privacy-' . uniqid() . '@example.com';
$p1 = $repo->save_vendor( array( 'name' => 'Shared One', 'email' => $email, 'profile_id' => $profile->id ) );
$repo->set_vendor_status( $p1, 'archived' );
$p2 = $repo->save_vendor( array( 'name' => 'Shared Two', 'email' => $email, 'profile_id' => $profile->id ) );
// Simulate a pre-existing legacy duplicate that current validation would reject.
$wpdb->update( vcd_table( 'vendors' ), array( 'email' => $email ), array( 'id' => $p1 ) );
$matches = $repo->find_vendors_by_email( $email );
check( count( $matches ) >= 2, 'all duplicate email fixtures discoverable' );
$privacy = new VCD_Privacy( $repo );
$export = $privacy->export_data( $email );
check( count( $export['data'] ) >= 2, 'privacy export includes every matching vendor' );
$held_for_export = $repo->save_vendor( array( 'name' => 'Export Activity', 'email' => 'export-activity-' . uniqid() . '@example.com', 'profile_id' => $profile->id ) );
VCD_Activity::record( $held_for_export, 'portal_open' );
$activity_export = $privacy->export_data( $repo->get_vendor( $held_for_export )->email );
$groups = wp_list_pluck( $activity_export['data'], 'group_id' );
check( in_array( 'vcd-activity', $groups, true ), 'privacy export includes activity metadata' );
$erase = $privacy->erase_data( $email );
$remaining = $repo->find_vendors_by_email( $email );
$personal_left = false;
foreach ( $remaining as $row ) {
	if ( '' !== $row->contact_name || '' !== $row->external_ref || false === strpos( $row->email, 'erased-vendor-' ) ) {
		$personal_left = true;
	}
}
check( ! $personal_left, 'privacy erasure processes all matching vendor rows' );

// Mixed retry only records available profile types.
$retry_vendor_id = $vid;
$failed = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . vcd_table( 'messages' ) . " WHERE vendor_id=%d AND status='failed' ORDER BY id DESC LIMIT 1", $retry_vendor_id ) );
if ( ! $failed ) {
	$GLOBALS['vcd_test_mail']['fail'] = true;
	$error_result = $reminders->send_manual( $repo->get_vendor( $retry_vendor_id ), array_slice( $requirements, 0, 2 ), 1 );
	$GLOBALS['vcd_test_mail']['fail'] = false;
	$failed = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . vcd_table( 'messages' ) . " WHERE vendor_id=%d AND status='failed' ORDER BY id DESC LIMIT 1", $retry_vendor_id ) );
}
check( $failed && 'failed' === $failed->status, 'mixed failed request fixture available' );
if ( $failed ) {
	$original_items = json_decode( $failed->requirement_keys, true );
	$original_type = (int) $original_items[0]['type_id'];
	$omitted_type = isset( $original_items[1]['type_id'] ) ? (int) $original_items[1]['type_id'] : 0;
	// Simulate the first type no longer being in the profile, so retry sends
	// only the second type and must not claim the omitted first type.
	if ( $omitted_type ) {
		global $wpdb;
		$pr = vcd_table( 'profile_requirements' );
		$wpdb->delete( $pr, array( 'profile_id' => $profile->id, 'type_id' => $original_type ), array( '%d', '%d' ) );
		$retry_result = $reminders->retry_message( $failed->id, 1 );
		check( true === $retry_result, 'mixed retry succeeds with available profile types' );
		$sent_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . vcd_table( 'message_items' ) . ' WHERE message_id=%d', $failed->id ) );
		$sent_types = array_map( 'intval', wp_list_pluck( $sent_rows, 'type_id' ) );
		check( in_array( $omitted_type, $sent_types, true ), 'retry persists actually sent type with numeric-string ID' );
		check( ! in_array( $original_type, $sent_types, true ), 'retry does not claim omitted type' );
		$updated_message = $wpdb->get_row( $wpdb->prepare( 'SELECT requirement_keys FROM ' . vcd_table( 'messages' ) . ' WHERE id=%d', $failed->id ) );
		$updated_types = array_map( 'intval', wp_list_pluck( json_decode( $updated_message->requirement_keys, true ), 'type_id' ) );
		check( ! in_array( $original_type, $updated_types, true ), 'retry message key list excludes omitted type' );
	}
}

// Stale orphan claims are recoverable in a non-UTC site timezone, while fresh
// claims from an active worker must not be deleted by the one-hour cutoff.
update_option( 'timezone_string', 'America/New_York' );
$stale_key = 'expiry:stale-test:' . uniqid();
$fresh_key = 'expiry:fresh-test:' . uniqid();
$wpdb->insert( vcd_table( 'message_items' ), array( 'message_id' => 0, 'vendor_id' => $vid, 'type_id' => $types[0]->id, 'dedupe_key' => $stale_key, 'created_at' => wp_date( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS, wp_timezone() ) ) );
$wpdb->insert( vcd_table( 'message_items' ), array( 'message_id' => 0, 'vendor_id' => $vid, 'type_id' => $types[0]->id, 'dedupe_key' => $fresh_key, 'created_at' => vcd_now() ) );
$reminders->process_scheduled( true );
$stale_exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . vcd_table( 'message_items' ) . ' WHERE dedupe_key=%s', $stale_key ) );
$fresh_exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . vcd_table( 'message_items' ) . ' WHERE dedupe_key=%s', $fresh_key ) );
check( ! $stale_exists, 'stale unattached claim removed by recovery in site-local time' );
check( $fresh_exists, 'fresh claim retained for active worker in negative-UTC timezone' );
update_option( 'timezone_string', 'UTC' );

// Direct capability check used by the controller for hold changes.
$manager_id = wp_insert_user( array( 'user_login' => 'hold-manager-' . uniqid(), 'user_pass' => wp_generate_password(), 'user_email' => 'hold-manager-' . uniqid() . '@example.com', 'role' => 'credential_manager' ) );
if ( ! is_wp_error( $manager_id ) ) {
	$manager = get_userdata( $manager_id );
	check( ! $manager->has_cap( 'manage_vendor_credentials' ), 'credential manager cannot change retention hold through sensitive capability gate' );
}

echo "R2/R3 REGRESSION CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
