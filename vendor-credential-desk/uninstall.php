<?php
/**
 * Uninstall handler. Data is preserved unless the administrator explicitly
 * enabled deletion in plugin settings.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Run uninstall cleanup for the current site.
 *
 * @return void
 */
function vcd_run_uninstall() {
	$settings = get_option( 'vcd_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
		return;
	}

	global $wpdb;
	$tables = array(
		'vendors',
		'profiles',
		'types',
		'profile_requirements',
		'credentials',
		'versions',
		'review_events',
		'tokens',
		'messages',
		'message_items',
		'activity',
	);
	foreach ( $tables as $suffix ) {
		$table = $wpdb->prefix . 'vcd_' . $suffix;
		$wpdb->query( "DROP TABLE IF EXISTS `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	$private_base = realpath( WP_CONTENT_DIR . '/vcd-private' );
	$content_base = realpath( WP_CONTENT_DIR );
	if ( $private_base && $content_base && 0 === strpos( $private_base, $content_base . DIRECTORY_SEPARATOR ) && is_dir( $private_base ) ) {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $private_base, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $item ) {
			$path = $item->getPathname();
			if ( $item->isDir() ) {
				@rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			} else {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		@rmdir( $private_base ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_vcd\\_import\\_%' OR option_name LIKE '\\_transient\\_timeout\\_vcd\\_import\\_%' OR option_name='_transient_vcd_reminder_lock' OR option_name='_transient_timeout_vcd_reminder_lock'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	delete_option( 'vcd_settings' );
	delete_option( 'vcd_db_version' );
	delete_option( 'vcd_seeded' );
	wp_clear_scheduled_hook( 'vcd_daily_reminders' );
	$role = get_role( 'credential_manager' );
	if ( $role ) {
		remove_role( 'credential_manager' );
	}
}

vcd_run_uninstall();
