<?php
require __DIR__ . '/bootstrap.php';

$failures = 0;
$checks = 0;
function check( $condition, $label ) {
	global $failures, $checks;
	$checks++;
	if ( ! $condition ) {
		$failures++;
		echo "FAIL: {$label}\n";
	}
}

$settings = array( 'expiring_days' => 30, 'reminder_offsets' => array( 30, 14, 7 ) );
$today = '2026-12-10';
$base = (object) array(
	'version_id' => 1,
	'review_status' => 'approved',
	'requires_expiry' => 1,
	'expiry_date' => '2027-12-31',
);

$cases = array(
	array( (object) array( 'version_id' => 0 ), 'missing' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'rejected' ), 'rejected' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'pending' ), 'awaiting_review' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'approved', 'requires_expiry' => 1, 'expiry_date' => null ), 'expiry_date_missing' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'approved', 'requires_expiry' => 1, 'expiry_date' => '2026-12-09' ), 'expired' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'approved', 'requires_expiry' => 1, 'expiry_date' => $today ), 'expiring_soon' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'approved', 'requires_expiry' => 1, 'expiry_date' => '2027-01-09' ), 'expiring_soon' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'approved', 'requires_expiry' => 1, 'expiry_date' => '2027-01-10' ), 'valid' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'approved', 'requires_expiry' => 0, 'expiry_date' => null ), 'valid' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'pending', 'expiry_date' => '2020-01-01' ), 'awaiting_review' ),
	array( (object) array( 'version_id' => 1, 'review_status' => 'rejected', 'expiry_date' => '2099-01-01' ), 'rejected' ),
);
foreach ( $cases as $index => $case ) {
	$result = VCD_Status::evaluate_requirement( $case[0], $settings, $today );
	check( $result['status'] === $case[1], "state case {$index}: expected {$case[1]}, got {$result['status']}" );
	check( '' !== $result['next_action'], "state case {$index} has next action" );
}

$overall = array(
	array( array( 'valid', 'missing' ), 'action_required' ),
	array( array( 'rejected', 'awaiting_review' ), 'action_required' ),
	array( array( 'expired', 'awaiting_review' ), 'action_required' ),
	array( array( 'expiry_date_missing', 'awaiting_review' ), 'action_required' ),
	array( array( 'awaiting_review', 'expiring_soon' ), 'pending_review' ),
	array( array( 'expiring_soon', 'valid' ), 'expiring_soon' ),
	array( array( 'valid', 'valid' ), 'valid' ),
);
foreach ( $overall as $case ) {
	check( VCD_Status::overall( $case[0] ) === $case[1], 'overall ' . implode( ',', $case[0] ) . ' => ' . $case[1] );
}

foreach ( array(
	array( '2026-12-20', '14' ),
	array( '2026-12-10', '7' ),
	array( '2026-12-03', '' ),
	array( '2027-01-09', '30' ),
	array( '2026-12-17', '7' ),
	array( '2027-01-20', '' ),
) as $case ) {
	$base->expiry_date = $case[0];
	check( VCD_Status::expiry_offset_due( $base, $settings, $today ) === $case[1], "offset {$case[0]} => {$case[1]}" );
}

$repo = vcd_repository();
$profile = $repo->get_profiles()[0];
$type_id = (int) $repo->get_types()[0]->id;
$vendor_id = $repo->save_vendor( array( 'name' => 'Status Test Vendor', 'email' => 'status-' . uniqid() . '@example.test', 'profile_id' => $profile->id ) );
check( ! is_wp_error( $vendor_id ), 'vendor created for lifecycle' );
$v1 = $repo->add_version( $vendor_id, $type_id, array( 'status' => 'pending', 'expiry_date' => '2027-01-01', 'submitted_by' => 'vendor' ) );
check( is_int( $v1 ) && $v1 > 0, 'v1 created pending' );
$req = $repo->get_current_requirement( $vendor_id, $type_id );
check( ! $wpdb->last_error, 'current requirement query has no database error: ' . $wpdb->last_error );
check( $req && (int) $req->version_id === $v1 && 'pending' === $req->review_status, 'current v1 pending' );
$bad = $repo->review_version( $v1, 'rejected', '', 1 );
check( is_wp_error( $bad ) && 'vcd_reason_required' === $bad->get_error_code(), 'rejection requires reason' );
$review = $repo->review_version( $v1, 'rejected', 'Full expiry date is missing.', 1 );
check( true === $review, 'v1 rejected with reason' );
$v2 = $repo->add_version( $vendor_id, $type_id, array( 'status' => 'pending', 'expiry_date' => '2027-02-01', 'submitted_by' => 'vendor' ) );
check( $v2 > $v1, 'v2 created' );
$req = $repo->get_current_requirement( $vendor_id, $type_id );
check( (int) $req->version_id === $v2 && 2 === (int) $req->version_number, 'current pointer moved to v2' );
$versions = $repo->get_versions( $vendor_id, $type_id );
check( 2 === count( $versions ), 'both versions retained' );
$old = $repo->get_version( $v1 );
check( 'rejected' === $old->status && 'Full expiry date is missing.' === $old->review_reason, 'v1 decision and reason immutable after replacement' );
$events = $repo->get_review_events( $vendor_id );
check( count( $events ) >= 3, 'submission/review audit events retained' );
$archive = $repo->set_vendor_status( $vendor_id, 'archived' );
check( true === $archive, 'vendor archived' );
$after = $repo->get_vendor( $vendor_id );
check( 'archived' === $after->status && 2 === count( $repo->get_versions( $vendor_id, $type_id ) ), 'archive preserves versions' );

echo "STATUS CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
