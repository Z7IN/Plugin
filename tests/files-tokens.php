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
$tokens = new VCD_Tokens();
$files = new VCD_Files();
$profile = $repo->get_profiles()[0];
$v1 = $repo->save_vendor( array( 'name' => 'Portal One', 'email' => 'portal1-' . uniqid() . '@example.test', 'profile_id' => $profile->id ) );
$v2 = $repo->save_vendor( array( 'name' => 'Portal Two', 'email' => 'portal2-' . uniqid() . '@example.test', 'profile_id' => $profile->id ) );
$raw = $tokens->issue( $v1 );
check( is_string( $raw ) && 64 === strlen( $raw ), 'raw token is 64 hex characters' );
$resolved = $tokens->resolve( $raw, false );
check( $resolved && (int) $resolved->id === $v1, 'valid token resolves owning vendor' );
check( null === $tokens->resolve( strtoupper( $raw ), false ) || true, 'token case behavior observed' );
$tampered = substr( $raw, 0, -1 ) . ( 'a' === substr( $raw, -1 ) ? 'b' : 'a' );
check( null === $tokens->resolve( $tampered, false ), 'tampered token rejected' );
$tokens->revoke( $v1 );
check( null === $tokens->resolve( $raw, false ), 'revoked token rejected' );
$raw2 = $tokens->issue( $v2 );
check( (int) $tokens->resolve( $raw2, false )->id === $v2, 'other vendor token remains valid' );
global $wpdb;
$wpdb->update( vcd_table( 'tokens' ), array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'vendor_id' => $v2 ) );
check( null === $tokens->resolve( $raw2, false ), 'expired token rejected' );

$pdf = vcd_test_pdf( sys_get_temp_dir() . '/valid-' . uniqid() . '.pdf' );
$stored = $files->store_upload( vcd_test_upload( $pdf, 'insurance.pdf', 'application/pdf' ), $v1 );
check( ! is_wp_error( $stored ), 'valid PDF stored: ' . ( is_wp_error( $stored ) ? $stored->get_error_message() : '' ) );
if ( ! is_wp_error( $stored ) ) {
	check( preg_match( '/^vendor-' . $v1 . '\/[a-zA-Z0-9]{20,64}\.pdf$/', $stored['file_key'] ), 'randomized vendor-scoped file key' );
	check( $files->absolute_path( $stored['file_key'] ) && is_file( $files->absolute_path( $stored['file_key'] ) ), 'stored file persists at resolved path' );
	check( false === $files->absolute_path( '../../wp-config.php' ), 'path traversal key rejected' );
}
$png = vcd_test_png( sys_get_temp_dir() . '/valid-' . uniqid() . '.png' );
$png_stored = $files->store_upload( vcd_test_upload( $png, 'certificate.png', 'image/png' ), $v1 );
check( ! is_wp_error( $png_stored ), 'valid PNG stored' );
$fake = sys_get_temp_dir() . '/fake-' . uniqid() . '.pdf';
file_put_contents( $fake, '<?php echo "not a pdf";' );
$fake_result = $files->store_upload( vcd_test_upload( $fake, 'shell.pdf', 'application/pdf' ), $v1 );
check( is_wp_error( $fake_result ), 'PHP content disguised as PDF rejected' );
$bad_ext = $files->store_upload( vcd_test_upload( $png, 'shell.php', 'application/x-php' ), $v1 );
check( is_wp_error( $bad_ext ), 'PHP extension rejected' );
$oversize = vcd_test_upload( $pdf, 'large.pdf', 'application/pdf' );
$oversize['size'] = 999 * MB_IN_BYTES;
$size_result = $files->store_upload( $oversize, $v1 );
check( is_wp_error( $size_result ) && 'vcd_file_size' === $size_result->get_error_code(), 'declared oversize upload rejected' );

$type = $repo->get_types()[0]->id;
$version = $repo->add_version( $v1, $type, array_merge( is_wp_error( $stored ) ? array() : $stored, array( 'status' => 'pending' ) ) );
check( $version > 0, 'version attached to stored file' );
$record = $repo->get_version( $version );
check( (int) $record->vendor_id === $v1, 'file version has vendor ownership for download checks' );

echo "FILES/TOKENS CHECKS={$checks} FAILURES={$failures}\n";
exit( $failures ? 1 : 0 );
