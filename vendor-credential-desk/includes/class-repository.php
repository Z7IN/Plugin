<?php
/**
 * Database repository. All record access belongs here or in focused callers
 * using $wpdb::prepare() with known table names.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Repository
 */
class VCD_Repository {

	/**
	 * Get a vendor.
	 *
	 * @param int $id Vendor ID.
	 * @return object|null
	 */
	public function get_vendor( $id ) {
		global $wpdb;
		$table = vcd_table( 'vendors' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Get vendor by normalized email.
	 *
	 * @param string $email Email.
	 * @param int    $exclude_id Excluded vendor.
	 * @return object|null
	 */
	public function find_vendors_by_email( $email ) {
		global $wpdb;
		$table = vcd_table( 'vendors' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE email=%s ORDER BY id ASC", vcd_normalize_email( $email ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function find_vendor_by_email( $email, $exclude_id = 0 ) {
		global $wpdb;
		$table = vcd_table( 'vendors' );
		$email = vcd_normalize_email( $email );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE email=%s AND id<>%d ORDER BY (status='active') DESC,id ASC LIMIT 1", $email, (int) $exclude_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Find an active duplicate by email.
	 *
	 * @param string $email Email.
	 * @param int    $exclude_id Excluded vendor.
	 * @return object|null
	 */
	public function find_active_vendor_by_email( $email, $exclude_id = 0 ) {
		global $wpdb;
		$table = vcd_table( 'vendors' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE email=%s AND status='active' AND id<>%d ORDER BY id LIMIT 1", vcd_normalize_email( $email ), (int) $exclude_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Find a vendor by external reference.
	 *
	 * @param string $reference Reference.
	 * @return object|null
	 */
	public function find_vendor_by_external_ref( $reference ) {
		global $wpdb;
		$table = vcd_table( 'vendors' );
		$reference = sanitize_text_field( $reference );
		if ( '' === $reference ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE external_ref=%s ORDER BY (status='active') DESC,id ASC LIMIT 1", $reference ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Get vendors with pagination and filters.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public function get_vendors( $args = array() ) {
		global $wpdb;
		$defaults = array(
			'search'   => '',
			'profile'  => 0,
			'owner'    => 0,
			'status'   => 'active',
			'after'    => 0,
			'orderby'  => 'name',
			'order'    => 'ASC',
			'per_page' => 30,
			'page'     => 1,
			'fields'   => 'all',
		);
		$args  = wp_parse_args( $args, $defaults );
		$table = vcd_table( 'vendors' );
		$where = array( '1=1' );
		$params = array();

		if ( 'all' !== $args['status'] ) {
			$where[]  = 'status=%s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['profile'] ) ) {
			$where[]  = 'profile_id=%d';
			$params[] = (int) $args['profile'];
		}
		if ( ! empty( $args['owner'] ) ) {
			$where[]  = 'owner_id=%d';
			$params[] = (int) $args['owner'];
		}
		if ( ! empty( $args['after'] ) ) {
			$where[]  = 'id>%d';
			$params[] = (int) $args['after'];
		}
		if ( '' !== $args['search'] ) {
			$like      = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]   = '(name LIKE %s OR contact_name LIKE %s OR email LIKE %s OR external_ref LIKE %s)';
			$params[]  = $like;
			$params[]  = $like;
			$params[]  = $like;
			$params[]  = $like;
		}

		$orderby = in_array( $args['orderby'], array( 'name', 'created_at', 'updated_at', 'id' ), true ) ? $args['orderby'] : 'name';
		$order   = 'DESC' === strtoupper( $args['order'] ) ? 'DESC' : 'ASC';
		$per_page = min( 500, max( 1, (int) $args['per_page'] ) );
		$offset   = max( 0, ( (int) $args['page'] - 1 ) * $per_page );
		$sql      = "SELECT * FROM $table WHERE " . implode( ' AND ', $where ) . " ORDER BY $orderby $order LIMIT $per_page OFFSET $offset"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Count vendors matching filters.
	 *
	 * @param array $args Same filters as get_vendors except pagination.
	 * @return int
	 */
	public function count_vendors( $args = array() ) {
		global $wpdb;
		$args  = wp_parse_args( $args, array( 'search' => '', 'profile' => 0, 'owner' => 0, 'status' => 'active' ) );
		$table = vcd_table( 'vendors' );
		$where = array( '1=1' );
		$params = array();
		if ( 'all' !== $args['status'] ) {
			$where[]  = 'status=%s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['profile'] ) ) {
			$where[]  = 'profile_id=%d';
			$params[] = (int) $args['profile'];
		}
		if ( ! empty( $args['owner'] ) ) {
			$where[]  = 'owner_id=%d';
			$params[] = (int) $args['owner'];
		}
		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(name LIKE %s OR contact_name LIKE %s OR email LIKE %s OR external_ref LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$sql = "SELECT COUNT(*) FROM $table WHERE " . implode( ' AND ', $where ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Create or update a vendor.
	 *
	 * @param array $data Vendor data.
	 * @param int   $id Vendor ID.
	 * @return int|WP_Error
	 */
	public function save_vendor( $data, $id = 0 ) {
		global $wpdb;
		$table = vcd_table( 'vendors' );
		$existing = $id ? $this->get_vendor( $id ) : null;
		if ( $id && ! $existing ) {
			return new WP_Error( 'vcd_vendor_not_found', __( 'Vendor not found.', 'vendor-credential-desk' ) );
		}
		$name  = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : ( $existing ? $existing->name : '' );
		$email = isset( $data['email'] ) ? vcd_normalize_email( $data['email'] ) : ( $existing ? $existing->email : '' );
		if ( '' === $name ) {
			return new WP_Error( 'vcd_vendor_name', __( 'Organization or vendor name is required.', 'vendor-credential-desk' ) );
		}
		if ( '' !== $email && ! is_email( $email ) ) {
			return new WP_Error( 'vcd_vendor_email', __( 'Enter one valid email address.', 'vendor-credential-desk' ) );
		}
		if ( $email ) {
			$duplicate = $this->find_active_vendor_by_email( $email, $id );
			if ( $duplicate ) {
				return new WP_Error( 'vcd_duplicate_email', __( 'Another active vendor already uses this email address.', 'vendor-credential-desk' ) );
			}
		}

		$values = array(
			'name'              => $name,
			'contact_name'      => array_key_exists( 'contact_name', $data ) ? sanitize_text_field( $data['contact_name'] ) : ( $existing ? $existing->contact_name : '' ),
			'email'             => $email,
			'phone'             => array_key_exists( 'phone', $data ) ? sanitize_text_field( $data['phone'] ) : ( $existing ? $existing->phone : '' ),
			'owner_id'          => array_key_exists( 'owner_id', $data ) ? (int) $data['owner_id'] : ( $existing ? (int) $existing->owner_id : 0 ),
			'profile_id'        => array_key_exists( 'profile_id', $data ) ? (int) $data['profile_id'] : ( $existing ? (int) $existing->profile_id : 0 ),
			'notes'             => array_key_exists( 'notes', $data ) ? sanitize_textarea_field( $data['notes'] ) : ( $existing ? $existing->notes : '' ),
			'reminders_paused'  => array_key_exists( 'reminders_paused', $data ) ? ( empty( $data['reminders_paused'] ) ? 0 : 1 ) : ( $existing ? (int) $existing->reminders_paused : 0 ),
			'external_ref'      => array_key_exists( 'external_ref', $data ) ? sanitize_text_field( $data['external_ref'] ) : ( $existing ? $existing->external_ref : '' ),
			'retention_locked'  => array_key_exists( 'retention_locked', $data ) ? ( empty( $data['retention_locked'] ) ? 0 : 1 ) : ( $existing && empty( $data['vcd_full_vendor_form'] ) ? (int) $existing->retention_locked : 0 ),
			'updated_at'        => vcd_now(),
		);

		if ( $id ) {
			$updated = $wpdb->update( $table, $values, array( 'id' => $id ), null, array( '%d' ) );
			if ( false === $updated ) {
				return new WP_Error( 'vcd_db', __( 'The vendor could not be updated.', 'vendor-credential-desk' ) );
			}
			return $id;
		}

		$values['status']     = 'active';
		$values['created_at'] = vcd_now();
		$inserted = $wpdb->insert( $table, $values );
		if ( false === $inserted ) {
			return new WP_Error( 'vcd_db', __( 'The vendor could not be created.', 'vendor-credential-desk' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Set vendor archive state.
	 *
	 * @param int    $id Vendor.
	 * @param string $status active|archived.
	 * @return bool
	 */
	public function set_vendor_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'active', 'archived' ), true ) ) {
			return false;
		}
		return false !== $wpdb->update( vcd_table( 'vendors' ), array( 'status' => $status, 'updated_at' => vcd_now() ), array( 'id' => (int) $id ), array( '%s', '%s' ), array( '%d' ) );
	}

	/**
	 * Get profiles.
	 *
	 * @param bool $active_only Active only.
	 * @return array
	 */
	public function get_profiles( $active_only = false ) {
		global $wpdb;
		$table = vcd_table( 'profiles' );
		$sql   = "SELECT * FROM $table";
		if ( $active_only ) {
			$sql .= $wpdb->prepare( ' WHERE is_active=%d', 1 );
		}
		$sql .= ' ORDER BY name ASC';
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Get a profile.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public function get_profile( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vcd_table( 'profiles' ) . ' WHERE id=%d', (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Save profile and its requirement ordering.
	 *
	 * @param array $data Profile data.
	 * @param int   $id ID.
	 * @return int|WP_Error
	 */
	public function save_profile( $data, $id = 0 ) {
		global $wpdb;
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'vcd_profile_name', __( 'Profile name is required.', 'vendor-credential-desk' ) );
		}
		$values = array(
			'name'        => $name,
			'description' => isset( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '',
			'is_active'   => empty( $data['is_active'] ) ? 0 : 1,
			'updated_at'  => vcd_now(),
		);
		if ( $id ) {
			$wpdb->update( vcd_table( 'profiles' ), $values, array( 'id' => $id ), array( '%s', '%s', '%d', '%s' ), array( '%d' ) );
		} else {
			$values['created_at'] = vcd_now();
			$wpdb->insert( vcd_table( 'profiles' ), $values );
			$id = (int) $wpdb->insert_id;
		}

		if ( array_key_exists( 'type_ids', $data ) && is_array( $data['type_ids'] ) ) {
			$wpdb->delete( vcd_table( 'profile_requirements' ), array( 'profile_id' => $id ), array( '%d' ) );
			$order = 0;
			foreach ( array_unique( array_map( 'intval', $data['type_ids'] ) ) as $type_id ) {
				if ( $type_id > 0 ) {
					$wpdb->insert(
						vcd_table( 'profile_requirements' ),
						array( 'profile_id' => $id, 'type_id' => $type_id, 'sort_order' => $order++ ),
						array( '%d', '%d', '%d' )
					);
				}
			}
		}
		return $id;
	}

	/**
	 * Get credential types.
	 *
	 * @param bool $active_only Active only.
	 * @return array
	 */
	public function get_types( $active_only = false ) {
		global $wpdb;
		$table = vcd_table( 'types' );
		$sql   = "SELECT * FROM $table";
		if ( $active_only ) {
			$sql .= $wpdb->prepare( ' WHERE is_active=%d', 1 );
		}
		$sql .= ' ORDER BY sort_order ASC, name ASC';
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Get one type.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public function get_type( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vcd_table( 'types' ) . ' WHERE id=%d', (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Save a credential type.
	 *
	 * @param array $data Data.
	 * @param int   $id ID.
	 * @return int|WP_Error
	 */
	public function save_type( $data, $id = 0 ) {
		global $wpdb;
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'vcd_type_name', __( 'Credential type name is required.', 'vendor-credential-desk' ) );
		}
		$values = array(
			'name'            => $name,
			'description'     => isset( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '',
			'instructions'    => isset( $data['instructions'] ) ? sanitize_textarea_field( $data['instructions'] ) : '',
			'requires_expiry' => empty( $data['requires_expiry'] ) ? 0 : 1,
			'is_active'       => empty( $data['is_active'] ) ? 0 : 1,
			'sort_order'      => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
			'updated_at'      => vcd_now(),
		);
		if ( $id ) {
			$wpdb->update( vcd_table( 'types' ), $values, array( 'id' => $id ), null, array( '%d' ) );
			return $id;
		}
		$values['created_at'] = vcd_now();
		$wpdb->insert( vcd_table( 'types' ), $values );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Requirement rows for a vendor/profile, including current version.
	 *
	 * @param int $vendor_id Vendor ID.
	 * @param int $profile_id Profile ID.
	 * @return array
	 */
	public function get_requirements( $vendor_id, $profile_id ) {
		global $wpdb;
		if ( ! $profile_id ) {
			return array();
		}
		$pr  = vcd_table( 'profile_requirements' );
		$t   = vcd_table( 'types' );
		$c   = vcd_table( 'credentials' );
		$v   = vcd_table( 'versions' );
		$sql = "SELECT t.id AS type_id, t.name AS type_name, t.instructions, t.requires_expiry,
					c.id AS credential_id, v.id AS id, v.id AS version_id, v.version_number,
					v.status AS review_status, v.expiry_date, v.issue_date, v.carrier,
					v.policy_number, v.coverage_limit, v.file_key, v.original_name,
					v.mime_type, v.file_size, v.review_reason, v.reviewer_id,
					v.reviewed_at, v.created_at AS submitted_at
				FROM $pr pr
				INNER JOIN $t t ON t.id=pr.type_id AND t.is_active=1
				LEFT JOIN $c c ON c.type_id=pr.type_id AND c.vendor_id=%d
				LEFT JOIN $v v ON v.id=c.current_version_id
				WHERE pr.profile_id=%d
				ORDER BY pr.sort_order ASC, t.name ASC"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( $sql, (int) $vendor_id, (int) $profile_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Get a specific current requirement by vendor and type.
	 *
	 * @param int $vendor_id Vendor.
	 * @param int $type_id Type.
	 * @return object|null
	 */
	public function get_current_requirement( $vendor_id, $type_id ) {
		global $wpdb;
		$c   = vcd_table( 'credentials' );
		$v   = vcd_table( 'versions' );
		$t   = vcd_table( 'types' );
		$sql = "SELECT t.id AS type_id, t.name AS type_name, t.instructions, t.requires_expiry,
					c.id AS credential_id, v.id AS version_id, v.credential_id,
					v.version_number, v.status AS review_status, v.status,
					v.carrier, v.policy_number, v.coverage_limit, v.issue_date,
					v.expiry_date, v.original_name, v.file_key, v.mime_type,
					v.file_size, v.review_reason, v.reviewer_id, v.reviewed_at,
					v.submitted_by, v.created_at
				FROM $c c
				INNER JOIN $t t ON t.id=c.type_id
				LEFT JOIN $v v ON v.id=c.current_version_id
				WHERE c.vendor_id=%d AND c.type_id=%d LIMIT 1"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( $sql, (int) $vendor_id, (int) $type_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Create a new immutable version.
	 *
	 * @param int   $vendor_id Vendor.
	 * @param int   $type_id Type.
	 * @param array $data Version data.
	 * @return int|WP_Error Version ID.
	 */
	public function add_version( $vendor_id, $type_id, $data ) {
		global $wpdb;
		$credential_table = vcd_table( 'credentials' );
		$version_table    = vcd_table( 'versions' );
		$vendor_id        = (int) $vendor_id;
		$type_id          = (int) $type_id;

		$credential_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $credential_table WHERE vendor_id=%d AND type_id=%d", $vendor_id, $type_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$now = vcd_now();
		if ( ! $credential_id ) {
			$inserted = $wpdb->insert(
				$credential_table,
				array( 'vendor_id' => $vendor_id, 'type_id' => $type_id, 'current_version_id' => 0, 'created_at' => $now, 'updated_at' => $now ),
				array( '%d', '%d', '%d', '%s', '%s' )
			);
			if ( false === $inserted ) {
				return new WP_Error( 'vcd_db', __( 'The credential record could not be created.', 'vendor-credential-desk' ) );
			}
			$credential_id = (int) $wpdb->insert_id;
			$version_number = 1;
		} else {
			$version_number = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(version_number),0) FROM $version_table WHERE credential_id=%d", $credential_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$status = isset( $data['status'] ) && in_array( $data['status'], array( 'pending', 'approved', 'rejected' ), true ) ? $data['status'] : 'pending';
		$values = array(
			'credential_id'  => $credential_id,
			'vendor_id'      => $vendor_id,
			'type_id'        => $type_id,
			'version_number' => $version_number,
			'status'         => $status,
			'carrier'        => isset( $data['carrier'] ) ? sanitize_text_field( $data['carrier'] ) : '',
			'policy_number'  => isset( $data['policy_number'] ) ? sanitize_text_field( $data['policy_number'] ) : '',
			'coverage_limit' => isset( $data['coverage_limit'] ) && '' !== $data['coverage_limit'] ? (float) $data['coverage_limit'] : null,
			'issue_date'     => ! empty( $data['issue_date'] ) ? vcd_normalize_date( $data['issue_date'] ) : null,
			'expiry_date'    => ! empty( $data['expiry_date'] ) ? vcd_normalize_date( $data['expiry_date'] ) : null,
			'original_name'  => isset( $data['original_name'] ) ? sanitize_file_name( $data['original_name'] ) : '',
			'file_key'       => isset( $data['file_key'] ) ? sanitize_text_field( $data['file_key'] ) : '',
			'mime_type'      => isset( $data['mime_type'] ) ? sanitize_text_field( $data['mime_type'] ) : '',
			'file_size'      => isset( $data['file_size'] ) ? (int) $data['file_size'] : 0,
			'review_reason'  => isset( $data['review_reason'] ) ? sanitize_textarea_field( $data['review_reason'] ) : '',
			'reviewer_id'    => isset( $data['reviewer_id'] ) ? (int) $data['reviewer_id'] : 0,
			'reviewed_at'    => isset( $data['reviewed_at'] ) ? $data['reviewed_at'] : null,
			'submitted_by'   => isset( $data['submitted_by'] ) && 'vendor' === $data['submitted_by'] ? 'vendor' : 'admin',
			'created_at'     => $now,
		);
		$formats = array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' );
		if ( null === $values['coverage_limit'] ) {
			$formats[7] = null;
		}
		if ( null === $values['issue_date'] ) {
			$formats[8] = null;
		}
		if ( null === $values['expiry_date'] ) {
			$formats[9] = null;
		}
		if ( null === $values['reviewed_at'] ) {
			$formats[16] = null;
		}
		$inserted = $wpdb->insert( $version_table, $values, $formats );
		if ( false === $inserted ) {
			return new WP_Error( 'vcd_db', __( 'The credential version could not be saved.', 'vendor-credential-desk' ) );
		}
		$version_id = (int) $wpdb->insert_id;
		$wpdb->update( $credential_table, array( 'current_version_id' => $version_id, 'updated_at' => $now ), array( 'id' => $credential_id ), array( '%d', '%s' ), array( '%d' ) );

		$this->add_review_event( $vendor_id, $version_id, 'submitted', '', $status, isset( $data['review_note'] ) ? $data['review_note'] : '', isset( $data['actor_id'] ) ? (int) $data['actor_id'] : 0, isset( $data['submitted_by'] ) && 'vendor' === $data['submitted_by'] ? 'vendor' : 'admin' );
		return $version_id;
	}

	/**
	 * Review current version.
	 *
	 * @param int    $version_id Version.
	 * @param string $decision approved|rejected|pending.
	 * @param string $reason Reason/note.
	 * @param int    $reviewer User.
	 * @return bool|WP_Error
	 */
	public function review_version( $version_id, $decision, $reason, $reviewer ) {
		global $wpdb;
		$table   = vcd_table( 'versions' );
		$version = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%d", (int) $version_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $version ) {
			return new WP_Error( 'vcd_not_found', __( 'Credential version not found.', 'vendor-credential-desk' ) );
		}
		if ( 'rejected' === $decision && '' === trim( (string) $reason ) ) {
			return new WP_Error( 'vcd_reason_required', __( 'A correction reason is required when rejecting a record.', 'vendor-credential-desk' ) );
		}
		if ( ! in_array( $decision, array( 'approved', 'rejected', 'pending' ), true ) ) {
			return new WP_Error( 'vcd_decision', __( 'Invalid review decision.', 'vendor-credential-desk' ) );
		}
		$current_version_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT current_version_id FROM ' . vcd_table( 'credentials' ) . ' WHERE id=%d', (int) $version->credential_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $current_version_id !== (int) $version->id ) {
			return new WP_Error( 'vcd_historical_version', __( 'Only the current version can be reviewed. Historical decisions are preserved in the audit trail.', 'vendor-credential-desk' ) );
		}
		$old = $version->status;
		$updated = $wpdb->update(
			$table,
			array(
				'status'        => $decision,
				'review_reason' => sanitize_textarea_field( $reason ),
				'reviewer_id'   => (int) $reviewer,
				'reviewed_at'   => vcd_now(),
			),
			array( 'id' => $version->id ),
			array( '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);
		if ( false === $updated ) {
			return new WP_Error( 'vcd_db', __( 'The review could not be saved.', 'vendor-credential-desk' ) );
		}
		$this->add_review_event( $version->vendor_id, $version->id, $decision, $old, $decision, $reason, $reviewer, 'admin' );
		return true;
	}

	/**
	 * Add review/audit event.
	 *
	 * @param int    $vendor Vendor.
	 * @param int    $version Version.
	 * @param string $action Action.
	 * @param string $from From.
	 * @param string $to To.
	 * @param string $note Note.
	 * @param int    $actor Actor.
	 * @param string $actor_type Actor type.
	 * @return int
	 */
	public function add_review_event( $vendor, $version, $action, $from, $to, $note, $actor = 0, $actor_type = 'admin' ) {
		global $wpdb;
		$wpdb->insert(
			vcd_table( 'review_events' ),
			array(
				'vendor_id'   => (int) $vendor,
				'version_id'  => (int) $version,
				'actor_type'  => 'vendor' === $actor_type ? 'vendor' : 'admin',
				'actor_id'    => (int) $actor,
				'action'      => sanitize_text_field( $action ),
				'from_status' => sanitize_text_field( $from ),
				'to_status'   => sanitize_text_field( $to ),
				'note'        => sanitize_textarea_field( $note ),
				'created_at'  => vcd_now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Get all versions for a vendor/type or all vendor.
	 *
	 * @param int $vendor_id Vendor.
	 * @param int $type_id Optional type.
	 * @return array
	 */
	public function get_versions( $vendor_id, $type_id = 0 ) {
		global $wpdb;
		$table = vcd_table( 'versions' );
		if ( $type_id ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE vendor_id=%d AND type_id=%d ORDER BY version_number DESC", (int) $vendor_id, (int) $type_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE vendor_id=%d ORDER BY created_at DESC,id DESC", (int) $vendor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Get a version.
	 *
	 * @param int $id Version ID.
	 * @return object|null
	 */
	public function get_version( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vcd_table( 'versions' ) . ' WHERE id=%d', (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Review timeline for a vendor.
	 *
	 * @param int $vendor_id Vendor.
	 * @return array
	 */
	public function get_review_events( $vendor_id ) {
		global $wpdb;
		$table = vcd_table( 'review_events' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE vendor_id=%d ORDER BY created_at ASC,id ASC", (int) $vendor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
