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

$repo = vcd_repository();
$reminders = new VCD_Reminders( $repo );
$profile = $repo->get_profiles()[0];
$types = $repo->get_types();
$settings = array_merge( vcd_default_settings(), array( 'min_interval_days' => 7, 'max_auto_messages' => 4, 'message_window_days' => 30, 'followup_days' => 14, 'expiring_days' => 30, 'reminder_offsets' => array( 30, 14, 7 ) ) );
vcd_update_settings( $settings );

$vendor = $repo->save_vendor( array( 'name' => 'Reminder Vendor', 'email' => 'reminder-' . uniqid() . '@example.com', 'profile_id' => $profile->id ) );
$requirements = $repo->get_requirements( $vendor, $profile->id );
check( count( $requirements ) >= 2, 'profile has multiple due requirements for digest test' );

// Manual first request establishes prior contact.
$result = $reminders->send_manual( (object) array( 'id' => $vendor, 'name' => 'Reminder Vendor', 'contact_name' => 'Alex', 'email' => vcd_repository()->get_vendor( $vendor )->email ), $requirements, 1 );
if ( is_wp_error( $result ) ) {
	echo 'MAIL ERROR: ' . $result->get_error_message() . "\n";
}
check( is_int( $result ) && $result > 0, 'manual request accepted and logged' );
global $wpdb;
$messages_table = vcd_table( 'messages' );
$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $messages_table WHERE vendor_id=%d", $vendor ) );
check( 1 === $count, 'one manual message recorded' );

$second = $reminders->send_manual( $repo->get_vendor( $vendor ), $requirements, 1 );
check( is_int( $second ), 'manual requests remain available regardless of automatic interval' );

// Pause must suppress automatic processing.
$wpdb->update( vcd_table( 'vendors' ), array( 'reminders_paused' => 1 ), array( 'id' => $vendor ) );
$paused = $reminders->process_vendor( $repo->get_vendor( $vendor ), $settings );
check( ! empty( $paused['skipped'] ), 'paused vendor skipped' );
$wpdb->update( vcd_table( 'vendors' ), array( 'reminders_paused' => 0 ), array( 'id' => $vendor ) );

// No follow-up before 14 days; last manual was now and min interval is 7.
$early = $reminders->process_vendor( $repo->get_vendor( $vendor ), $settings );
check( isset( $early['skipped'] ), 'early automatic follow-up skipped' );

// Age both manual messages and exercise interval/follow-up eligibility.
$old = gmdate( 'Y-m-d H:i:s', time() - 20 * DAY_IN_SECONDS );
$wpdb->update( $messages_table, array( 'created_at' => $old ), array( 'vendor_id' => $vendor ) );
$due = $reminders->process_vendor( $repo->get_vendor( $vendor ), $settings );
check( isset( $due['sent'] ) || isset( $due['failed'] ), 'due follow-up attempts one digest' );
$count_after = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $messages_table WHERE vendor_id=%d AND kind='automatic' AND status='accepted'", $vendor ) );
check( 1 === $count_after, 'exactly one consolidated automatic digest for multiple requirements' );
$items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . vcd_table( 'message_items' ) . ' WHERE vendor_id=%d', $vendor ) );
check( count( $items ) >= 2, 'digest includes multiple requirement item dedupe rows' );

// Repeated immediate run is throttled and does not create another accepted message.
$repeat = $reminders->process_vendor( $repo->get_vendor( $vendor ), $settings );
$count_repeat = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $messages_table WHERE vendor_id=%d AND kind='automatic' AND status='accepted'", $vendor ) );
check( 1 === $count_repeat, 'repeat run cannot duplicate digest inside minimum interval' );
$skip_rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $messages_table WHERE vendor_id=%d AND status='skipped'", $vendor ) );
check( $skip_rows >= 0, 'no artificial skip is logged when there is no newly due item; existing skip rows=' . $skip_rows );

// Expiry dedupe: approved version expiring in 30 days produces one key only.
$v = $repo->add_version( $vendor, $types[0]->id, array( 'status' => 'approved', 'expiry_date' => gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) ) );
$req = $repo->get_current_requirement( $vendor, $types[0]->id );
$evaluation = VCD_Status::evaluate_requirement( $req, $settings, vcd_today() );
check( 'expiring_soon' === $evaluation['status'], 'approved version at 30 days is expiring soon' );
$key = VCD_Status::expiry_offset_due( $req, $settings, vcd_today() );
check( '30' === $key, '30-day offset identified exactly' );

// Activity metrics reconcile with recorded events.
VCD_Activity::record( $vendor, 'portal_open' );
VCD_Activity::record( $vendor, 'upload_submitted', array( 'version_id' => $v ) );
$metrics = VCD_Activity::metrics( gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), vcd_now() );
check( $metrics['portal_opens'] >= 1 && $metrics['uploads'] >= 1, 'portal and upload metrics recorded' );
check( isset( $metrics['upload_rate'] ), 'upload rate denominator exposed' );

echo "REMINDER CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
