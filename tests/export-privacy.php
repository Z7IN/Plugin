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
$csv = new VCD_CSV( $repo );
$profile = $repo->get_profiles()[0];
$type = $repo->get_types()[0];
$email = 'privacy-' . uniqid() . '@example.com';
$vid = $repo->save_vendor( array( 'name' => 'Private Evidence Co', 'contact_name' => 'Taylor Private', 'email' => $email, 'external_ref' => 'PRIVATE-REF', 'profile_id' => $profile->id ) );
$version = $repo->add_version( $vid, $type->id, array( 'status' => 'approved', 'carrier' => 'Carrier X', 'policy_number' => 'POL-X', 'expiry_date' => '2027-12-31' ) );
$tokens = new VCD_Tokens();
$raw = $tokens->issue( $vid );
VCD_Activity::record( $vid, 'portal_open' );

// Audit export captures current, version, and event records for one vendor.
ob_start();
$output = fopen( 'php://output', 'w' );
$_GET['vendor'] = $vid;
$csv_reflection = new ReflectionClass( $csv );
$method = $csv_reflection->getMethod( 'write_audit_export' );
$method->setAccessible( true );
$method->invoke( $csv, $output );
fclose( $output );
$audit = ob_get_clean();
check( false !== strpos( $audit, 'current_requirement' ) && false !== strpos( $audit, 'version' ) && false !== strpos( $audit, 'review_event' ), 'audit export includes all three record types' );
check( false !== strpos( $audit, 'Carrier X' ) && false !== strpos( $audit, 'POL-X' ) && false !== strpos( $audit, '2027-12-31' ), 'audit export includes version metadata' );
check( false === strpos( $audit, 'Northgate Events' ), 'vendor-scoped audit excludes other vendors' );

// Current export honors expiry and review filters through queue.
$queue = new VCD_Queue( $repo );
$rows = $queue->rows( array( 'search' => 'Private Evidence', 'review' => 'approved', 'expiry_from' => '2027-12-01', 'expiry_to' => '2027-12-31' ) );
check( count( $rows ) === 1 && (int) $rows[0]->version_id === $version, 'expiry/review filtered row found' );
$excluded = $queue->rows( array( 'search' => 'Private Evidence', 'expiry_from' => '2028-01-01' ) );
check( count( $excluded ) === 0, 'expiry upper/lower filter excludes out-of-range rows' );

// Erasure anonymizes identifiers and removes token/activity; messages are stripped.
$privacy = new VCD_Privacy( $repo );
$result = $privacy->erase_data( $email );
check( ! empty( $result['items_removed'] ), 'privacy erasure reports removal' );
$erased = $repo->get_vendor( $vid );
check( '' === $erased->contact_name && '' === $erased->external_ref && false === strpos( $erased->email, $email ), 'personal identifiers removed' );
check( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . vcd_table( 'tokens' ) . ' WHERE vendor_id=%d', $vid ) ), 'portal tokens deleted' );
check( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . vcd_table( 'activity' ) . ' WHERE vendor_id=%d', $vid ) ), 'activity rows deleted' );

// Held vendor is retained.
$held_email = 'held-' . uniqid() . '@example.com';
$held = $repo->save_vendor( array( 'name' => 'Held Vendor', 'email' => $held_email, 'profile_id' => $profile->id, 'retention_locked' => 1 ) );
$held_result = $privacy->erase_data( $held_email );
check( empty( $held_result['items_removed'] ) && ! empty( $held_result['items_retained'] ), 'per-vendor hold prevents erasure' );
check( $held_email === $repo->get_vendor( $held )->email, 'held contact remains intact' );

echo "EXPORT/PRIVACY CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
