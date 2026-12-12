<?php
/**
 * Activation, schema, roles, and scheduled jobs.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Activator
 */
class VCD_Activator {

	/**
	 * Activate the plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install_schema();
		self::add_roles();
		self::seed_defaults();
		self::schedule();
		update_option( 'vcd_db_version', VCD_DB_VERSION );
	}

	/**
	 * Deactivate scheduled work; data is retained.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'vcd_daily_reminders' );
	}

	/**
	 * Install or upgrade tables.
	 *
	 * @return void
	 */
	private static function install_schema() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		$sql = array();

		$sql[] = 'CREATE TABLE ' . vcd_table( 'vendors' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			contact_name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(100) NOT NULL DEFAULT '',
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			profile_id bigint(20) unsigned NOT NULL DEFAULT 0,
			notes text NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			reminders_paused tinyint(1) NOT NULL DEFAULT 0,
			portal_revoked tinyint(1) NOT NULL DEFAULT 0,
			retention_locked tinyint(1) NOT NULL DEFAULT 0,
			external_ref varchar(190) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY email (email),
			KEY status_profile (status,profile_id),
			KEY external_ref (external_ref),
			KEY owner_id (owner_id)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'profiles' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			description text NULL,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY active_name (is_active,name)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'types' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			description text NULL,
			instructions text NULL,
			requires_expiry tinyint(1) NOT NULL DEFAULT 1,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			sort_order int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY active_sort (is_active,sort_order)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'profile_requirements' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			profile_id bigint(20) unsigned NOT NULL,
			type_id bigint(20) unsigned NOT NULL,
			sort_order int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY profile_type (profile_id,type_id),
			KEY type_id (type_id)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'credentials' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL,
			type_id bigint(20) unsigned NOT NULL,
			current_version_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY vendor_type (vendor_id,type_id),
			KEY current_version (current_version_id),
			KEY type_id (type_id)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'versions' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			credential_id bigint(20) unsigned NOT NULL,
			vendor_id bigint(20) unsigned NOT NULL,
			type_id bigint(20) unsigned NOT NULL,
			version_number int(11) NOT NULL DEFAULT 1,
			status varchar(30) NOT NULL DEFAULT 'pending',
			carrier varchar(190) NOT NULL DEFAULT '',
			policy_number varchar(190) NOT NULL DEFAULT '',
			coverage_limit decimal(18,2) NULL,
			issue_date date NULL,
			expiry_date date NULL,
			original_name varchar(255) NOT NULL DEFAULT '',
			file_key varchar(255) NOT NULL DEFAULT '',
			mime_type varchar(100) NOT NULL DEFAULT '',
			file_size bigint(20) unsigned NOT NULL DEFAULT 0,
			review_reason text NULL,
			reviewer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			reviewed_at datetime NULL,
			submitted_by varchar(20) NOT NULL DEFAULT 'admin',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY credential_version (credential_id,version_number),
			KEY vendor_type (vendor_id,type_id),
			KEY status_expiry (status,expiry_date),
			KEY expiry_date (expiry_date)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'review_events' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL,
			version_id bigint(20) unsigned NOT NULL,
			actor_type varchar(20) NOT NULL DEFAULT 'admin',
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(40) NOT NULL,
			from_status varchar(30) NOT NULL DEFAULT '',
			to_status varchar(30) NOT NULL DEFAULT '',
			note text NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY vendor_created (vendor_id,created_at),
			KEY version_id (version_id)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'tokens' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL,
			token_hash char(64) NOT NULL,
			expires_at datetime NOT NULL,
			revoked_at datetime NULL,
			last_used_at datetime NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY vendor_id (vendor_id),
			KEY expires_at (expires_at)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'messages' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL,
			recipient varchar(190) NOT NULL DEFAULT '',
			channel varchar(20) NOT NULL DEFAULT 'vendor',
			kind varchar(30) NOT NULL DEFAULT 'request',
			subject varchar(255) NOT NULL DEFAULT '',
			body text NULL,
			template_version varchar(40) NOT NULL DEFAULT '',
			requirement_keys text NULL,
			status varchar(20) NOT NULL DEFAULT 'accepted',
			dedupe_key varchar(190) NOT NULL DEFAULT '',
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			error_message text NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			sent_at datetime NULL,
			PRIMARY KEY  (id),
			KEY vendor_created (vendor_id,created_at),
			KEY status_created (status,created_at),
			KEY dedupe_key (dedupe_key),
			KEY kind (kind)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'message_items' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			message_id bigint(20) unsigned NOT NULL,
			vendor_id bigint(20) unsigned NOT NULL,
			type_id bigint(20) unsigned NOT NULL,
			dedupe_key varchar(190) NOT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY dedupe_key (dedupe_key),
			KEY message_id (message_id),
			KEY vendor_type (vendor_id,type_id)
		) $charset;";

		$sql[] = 'CREATE TABLE ' . vcd_table( 'activity' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL,
			message_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_type varchar(40) NOT NULL,
			meta text NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY vendor_event_created (vendor_id,event_type,created_at),
			KEY message_id (message_id),
			KEY created_at (created_at)
		) $charset;";

		foreach ( $sql as $query ) {
			dbDelta( $query );
		}
	}

	/**
	 * Add scoped roles and capabilities.
	 *
	 * @return void
	 */
	private static function add_roles() {
		$manager = get_role( 'credential_manager' );
		if ( ! $manager ) {
			add_role(
				'credential_manager',
				__( 'Credential Manager', 'vendor-credential-desk' ),
				array(
					'read'                   => true,
					'vcd_view'               => true,
					'vcd_manage'             => true,
					'upload_files'           => true,
				)
			);
		} else {
			$manager->add_cap( 'read' );
			$manager->add_cap( 'vcd_view' );
			$manager->add_cap( 'vcd_manage' );
			$manager->add_cap( 'upload_files' );
		}
		// Retention/uninstall control remains administrator-only unless an
		// explicit role editor grants this separate capability.

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array( 'vcd_view', 'vcd_manage', 'vcd_settings', 'manage_vendor_credentials' ) as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * Seed settings and useful starter records once.
	 *
	 * @return void
	 */
	private static function seed_defaults() {
		if ( false === get_option( 'vcd_settings', false ) ) {
			add_option( 'vcd_settings', vcd_default_settings() );
		}

		if ( get_option( 'vcd_seeded' ) ) {
			return;
		}

		global $wpdb;
		$now = vcd_now();
		$types = array(
			array( 'General liability insurance', 'Coverage limits and endorsements remain subject to your own review.' ),
			array( 'Workers’ compensation insurance', 'Required where applicable to the vendor’s work and jurisdiction.' ),
			array( 'Auto insurance', 'Include vehicles used for site or business work when applicable.' ),
			array( 'Business licence or permit', 'A current local licence or permit when required.' ),
		);
		$type_ids = array();
		foreach ( $types as $index => $type ) {
			$wpdb->insert(
				vcd_table( 'types' ),
				array(
					'name'           => $type[0],
					'instructions'   => $type[1],
					'requires_expiry' => 1,
					'is_active'      => 1,
					'sort_order'     => $index,
					'created_at'     => $now,
					'updated_at'     => $now,
				)
			);
			$type_ids[] = (int) $wpdb->insert_id;
		}

		$profiles = array(
			'Contractor / service vendor' => array( 0, 1, 2 ),
			'Event supplier'              => array( 0, 3 ),
		);
		foreach ( $profiles as $name => $indexes ) {
			$wpdb->insert(
				vcd_table( 'profiles' ),
				array(
					'name'       => $name,
					'is_active'  => 1,
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
			$profile_id = (int) $wpdb->insert_id;
			$order      = 0;
			foreach ( $indexes as $index ) {
				$wpdb->insert(
					vcd_table( 'profile_requirements' ),
					array(
						'profile_id' => $profile_id,
						'type_id'    => $type_ids[ $index ],
						'sort_order' => $order++,
					)
				);
			}
		}
		add_option( 'vcd_seeded', VCD_VERSION );
	}

	/**
	 * Schedule daily processing.
	 *
	 * @return void
	 */
	private static function schedule() {
		if ( ! wp_next_scheduled( 'vcd_daily_reminders' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'vcd_daily_reminders' );
		}
	}
}
