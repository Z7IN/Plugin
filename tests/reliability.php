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
$settings = array_merge( vcd_default_settings(), array( 'batch_size' => 1, 'min_interval_days' => 0, 'followup_days' => 0, 'max_auto_messages' => 20, 'reminder_offsets' => array( 30 ) ) );
vcd_update_settings( $settings );

$ids = array();
for ( $i = 0; $i < 3; $i++ ) {
	$ids[] = $repo->save_vendor( array( 'name' => 'Cursor Vendor ' . $i, 'email' => 'cursor-' . $i . '-' . uniqid() . '@example.com', 'profile_id' => $profile->id ) );
}
$first = $reminders->process_scheduled( true );
$cursor = (int) vcd_settings()['reminder_cursor'];
check( 1 === $first['vendors'] && $cursor === $ids[0], 'first batch processes first vendor and stores cursor' );
$second = $reminders->process_scheduled( true );
check( 1 === $second['vendors'] && (int) vcd_settings()['reminder_cursor'] === $ids[1], 'second batch advances to next vendor' );
$third = $reminders->process_scheduled( true );
check( 1 === $third['vendors'] && (int) vcd_settings()['reminder_cursor'] === $ids[2], 'third batch reaches final vendor' );
$fourth = $reminders->process_scheduled( true );
check( 0 === $fourth['vendors'] && 0 === (int) vcd_settings()['reminder_cursor'], 'wrap-around resets cursor after short final batch' );

// Failed automatic send does not consume dedupe or create a request item.
$vendor_id = $ids[0];
$type_id = (int) $repo->get_types()[0]->id;
$expiry = gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS );
$repo->add_version( $vendor_id, $type_id, array( 'status' => 'approved', 'expiry_date' => $expiry ) );
$raw_before = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . vcd_table( 'message_items' ) . ' WHERE vendor_id=%d', $vendor_id ) );
$GLOBALS['vcd_test_mail']['fail'] = true;
$failed = $reminders->process_vendor( $repo->get_vendor( $vendor_id ), $settings );
$GLOBALS['vcd_test_mail']['fail'] = false;
check( isset( $failed['failed'] ), 'mail failure recorded' );
$failed_message = $wpdb->get_row( 'SELECT * FROM ' . vcd_table( 'messages' ) . " WHERE status='failed' ORDER BY id DESC LIMIT 1" );
check( $failed_message && 'failed' === $failed_message->status, 'failed message row exists' );
$items_after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . vcd_table( 'message_items' ) . ' WHERE vendor_id=%d', $vendor_id ) );
check( (int) $raw_before === $items_after, 'failed send consumes no dedupe item' );
$retry = $reminders->retry_message( $failed_message->id, 1 );
check( true === $retry, 'failed message retries successfully' );
$retried = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vcd_table( 'messages' ) . ' WHERE id=%d', $failed_message->id ) );
check( 'accepted' === $retried->status, 'retry changes message status to accepted' );

// Expiry key excludes version ID so retry and later runs refer to same expiry occurrence.
$req = $repo->get_current_requirement( $vendor_id, $type_id );
check( $req && 'approved' === $req->review_status, 'approved expiry fixture current' );
$offset = VCD_Status::expiry_offset_due( $req, $settings, vcd_today() );
check( '30' === $offset, 'expiry offset remains deterministically 30 days' );

echo "RELIABILITY CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
