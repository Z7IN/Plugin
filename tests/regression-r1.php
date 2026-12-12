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
$profile = $repo->get_profiles()[0];
$type = $repo->get_types()[0];
$admin_id = 1;

// Partial update preserves operational fields.
$vid = $repo->save_vendor( array(
	'name' => 'Preserve Fields', 'email' => 'preserve-' . uniqid() . '@example.com',
	'profile_id' => $profile->id, 'owner_id' => 1, 'notes' => 'Private note',
	'reminders_paused' => 1, 'retention_locked' => 1, 'external_ref' => 'REF-PRESERVE',
) );
$repo->save_vendor( array( 'name' => 'Preserve Fields Renamed', 'email' => $repo->get_vendor( $vid )->email, 'profile_id' => $profile->id ), $vid );
$after = $repo->get_vendor( $vid );
check( (int) $after->reminders_paused === 1, 'partial update preserves pause' );
check( (int) $after->owner_id === 1 && 'Private note' === $after->notes, 'partial update preserves owner and notes' );
check( (int) $after->retention_locked === 1 && 'REF-PRESERVE' === $after->external_ref, 'partial update preserves hold and reference' );

// Archived oldest duplicate does not hide a second active duplicate.
$email = 'duplicate-' . uniqid() . '@example.com';
$a = $repo->save_vendor( array( 'name' => 'A Archived', 'email' => $email, 'profile_id' => $profile->id ) );
$repo->set_vendor_status( $a, 'archived' );
$b = $repo->save_vendor( array( 'name' => 'B Active', 'email' => $email, 'profile_id' => $profile->id ) );
$c = $repo->save_vendor( array( 'name' => 'C Duplicate', 'email' => $email, 'profile_id' => $profile->id ) );
check( is_wp_error( $c ) && 'vcd_duplicate_email' === $c->get_error_code(), 'active duplicate detected despite older archived row' );
check( (int) $repo->find_vendor_by_email( $email )->id === $b, 'deterministic lookup prefers active vendor' );
$ref = $repo->find_vendor_by_external_ref( 'REF-PRESERVE' );
check( $ref && (int) $ref->id === $vid, 'external reference lookup works' );

// Historical review is rejected and prior decision remains.
$v1 = $repo->add_version( $vid, $type->id, array( 'status' => 'pending', 'expiry_date' => '2027-01-01' ) );
$repo->review_version( $v1, 'rejected', 'Original correction', $admin_id );
$v2 = $repo->add_version( $vid, $type->id, array( 'status' => 'pending', 'expiry_date' => '2027-02-01' ) );
$old_before = $repo->get_version( $v1 );
$historical = $repo->review_version( $v1, 'approved', 'Rewrite history', $admin_id );
$old_after = $repo->get_version( $v1 );
check( is_wp_error( $historical ) && 'vcd_historical_version' === $historical->get_error_code(), 'old version cannot be reviewed again' );
check( $old_before->status === $old_after->status && $old_before->review_reason === $old_after->review_reason && $old_before->reviewed_at === $old_after->reviewed_at, 'old review fields unchanged' );

// Missing-only failed manual request can retry from profile requirements.
$mailer = new VCD_Mailer();
$reminders = new VCD_Reminders( $repo );
$missing_vendor = $repo->get_vendor( $vid );
$GLOBALS['vcd_test_mail']['fail'] = true;
$failed_id = $reminders->send_manual( $missing_vendor, $repo->get_requirements( $vid, $profile->id ), $admin_id );
$GLOBALS['vcd_test_mail']['fail'] = false;
check( is_wp_error( $failed_id ), 'missing-only manual request fails as expected' );
$failed_row = $wpdb->get_row( "SELECT * FROM " . vcd_table( 'messages' ) . " WHERE status='failed' ORDER BY id DESC LIMIT 1" );
check( $failed_row && '' !== $failed_row->recipient && '' !== $failed_row->body, 'failed message retains recipient and rendered audit body' );
$retry = $reminders->retry_message( $failed_row->id, $admin_id );
check( true === $retry, 'missing-only request retries from assigned profile' );

// Profile empty selection clears requirements.
$empty_profile = $repo->save_profile( array( 'name' => 'Empty Profile', 'is_active' => 1, 'type_ids' => array() ) );
$repo->save_profile( array( 'name' => 'Empty Profile', 'is_active' => 1, 'type_ids' => array( $type->id ) ), $empty_profile );
$repo->save_profile( array( 'name' => 'Empty Profile', 'is_active' => 1, 'type_ids' => array( 0 ) ), $empty_profile );
check( count( $repo->get_requirements( 0, $empty_profile ) ) === 0, 'explicit zero/empty type list clears profile' );

// Calendar date display in negative UTC offset.
update_option( 'timezone_string', 'America/New_York' );
check( '2027-06-15' === wp_date( 'Y-m-d', ( new DateTime( '2027-06-15 00:00:00', wp_timezone() ) )->getTimestamp() ), 'timezone fixture setup correct' );
$display = vcd_display_date( '2027-06-15' );
check( false !== strpos( $display, 'June 15, 2027' ), 'negative-UTC display keeps stored day: ' . $display );
update_option( 'timezone_string', 'UTC' );

// Nonempty template rendering for previously fatal screens.
wp_set_current_user( $admin_id );
set_current_screen( 'admin' );
$admin = new VCD_Admin( $repo );
ob_start();
$admin->render_messages();
$messages_html = ob_get_clean();
check( strlen( $messages_html ) > 1000 && false === strpos( $messages_html, 'Fatal error' ), 'message log renders with rows' );
ob_start();
$admin->render_vendors();
$vendors_html = ob_get_clean();
check( strlen( $vendors_html ) > 1000 && false === strpos( $vendors_html, 'Fatal error' ), 'vendor list and detail route render with rows' );
$_GET['action'] = 'edit';
$_GET['vendor'] = $vid;
ob_start();
$admin->render_vendors();
$detail_html = ob_get_clean();
check( false !== strpos( $detail_html, 'Version and review history' ) && false === strpos( $detail_html, 'Fatal error' ), 'vendor detail renders with versions' );

echo "R1 REGRESSION CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
