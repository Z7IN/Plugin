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
$profile = $repo->get_profiles()[0];
$type = $repo->get_types()[0];
$email = 'csv-' . uniqid() . '@example.test';
$csv = "vendor_name,contact_name,email,phone,profile,credential_type,carrier,policy_number,issue_date,expiry_date,coverage_limit\n";
$csv .= "=Formula Vendor,Alex,{$email},555-0100,\"{$profile->name}\",\"{$type->name}\",Carrier,P-1,2026-01-01,2027-01-01,1000000\n";
$upload = vcd_test_csv_upload( $csv );
$importer = new VCD_CSV( $repo );
$preview = $importer->preview( $upload, 'create' );
check( ! is_wp_error( $preview ), 'valid CSV previews: ' . ( is_wp_error( $preview ) ? $preview->get_error_message() : '' ) );
check( 1 === count( $preview['rows'] ) && ! $preview['rows'][0]['errors'], 'one valid row' );
check( ! $repo->find_vendor_by_email( $email ), 'no vendor written before confirmation' );
$result = $importer->import( $preview );
check( 1 === $result['created'] && 1 === $result['credentials'] && 0 === $result['errors'], 'confirmed import creates vendor and credential' );
$vendor = $repo->find_vendor_by_email( $email );
check( $vendor && '=Formula Vendor' === $vendor->name, 'vendor name preserved for later CSV escaping' );
$version = $repo->get_versions( $vendor->id, $type->id )[0];
check( 'pending' === $version->status, 'imported credential is pending regardless of source metadata' );

$duplicate = $importer->preview( $upload, 'create' );
check( ! is_wp_error( $duplicate ) && $duplicate['rows'][0]['errors'], 'duplicate flagged in create mode' );
$update = $importer->preview( $upload, 'update' );
check( ! is_wp_error( $update ) && ! $update['rows'][0]['errors'], 'duplicate accepted in update mode' );
$update_result = $importer->import( $update );
check( 1 === $update_result['updated'], 'update mode updates existing vendor' );

$bad = "vendor_name,email,profile,credential_type,issue_date,coverage_limit\n";
$bad .= "Bad Date,bad-email,Missing Profile,Missing Type,13/40/2026,not-number\n";
$bad_upload = vcd_test_csv_upload( $bad );
$bad_preview = $importer->preview( $bad_upload, 'create' );
check( ! is_wp_error( $bad_preview ) && count( $bad_preview['rows'][0]['errors'] ) >= 4, 'invalid email/profile/type/date/number produce row errors' );
$missing_header = vcd_test_csv_upload( "name,email\nx,y@example.test\n" );
$header_result = $importer->preview( $missing_header, 'create' );
check( is_wp_error( $header_result ) && 'vcd_csv_header' === $header_result->get_error_code(), 'missing required columns rejected' );

$cell = vcd_csv_cell( '=HYPERLINK("http://example.test")' );
check( "'=HYPERLINK(\"http://example.test\")" === $cell, 'formula cell neutralized with leading apostrophe' );
check( 'normal text' === vcd_csv_cell( 'normal text' ), 'normal cell unchanged' );

echo "CSV CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
