<?php
/**
 * Shared test helpers.
 */

function vcd_test_pdf( $path ) {
	file_put_contents( $path, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n" );
	return $path;
}

function vcd_test_png( $path ) {
	$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=' );
	file_put_contents( $path, $png );
	return $path;
}

function vcd_test_upload( $path, $name = 'credential.pdf', $type = 'application/pdf' ) {
	return array(
		'name'     => $name,
		'type'     => $type,
		'tmp_name' => $path,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $path ),
	);
}

function vcd_test_csv_upload( $contents, $name = 'vendors.csv' ) {
	$path = sys_get_temp_dir() . '/' . uniqid( 'vcd-csv-', true ) . '.csv';
	file_put_contents( $path, $contents );
	return array(
		'name'     => $name,
		'type'     => 'text/csv',
		'tmp_name' => $path,
		'error'    => UPLOAD_ERR_OK,
		'size'     => filesize( $path ),
	);
}

function vcd_test_reset_messages() {
	global $wpdb;
	$wpdb->query( 'DELETE FROM ' . vcd_table( 'message_items' ) );
	$wpdb->query( 'DELETE FROM ' . vcd_table( 'messages' ) );
	$wpdb->query( 'DELETE FROM ' . vcd_table( 'activity' ) );
}
