<?php
/**
 * Cross-vendor credential queue and export rows.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Queue
 */
class VCD_Queue {

	private $repository;

	public function __construct( $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Build evaluated rows. The supported SMB catalogue is bounded to 5,000
	 * requirement joins; larger deployments need indexed reason filtering.
	 *
	 * @param array $args Filters.
	 * @return array
	 */
	public function rows( $args = array() ) {
		global $wpdb;
		$defaults = array(
			'search'   => '',
			'profile'  => 0,
			'owner'    => 0,
			'type'     => 0,
			'reason'   => '',
			'review'   => '',
			'status'   => 'active',
			'expiry_from' => '',
			'expiry_to'   => '',
		);
		$args = wp_parse_args( $args, $defaults );
		$v    = vcd_table( 'vendors' );
		$p    = vcd_table( 'profiles' );
		$pr   = vcd_table( 'profile_requirements' );
		$t    = vcd_table( 'types' );
		$c    = vcd_table( 'credentials' );
		$ver  = vcd_table( 'versions' );
		$where = array( '1=1' );
		$params = array();

		if ( 'all' !== $args['status'] ) {
			$where[] = 'v.status=%s';
			$params[] = $args['status'];
		}
		if ( $args['profile'] ) {
			$where[] = 'v.profile_id=%d';
			$params[] = (int) $args['profile'];
		}
		if ( $args['owner'] ) {
			$where[] = 'v.owner_id=%d';
			$params[] = (int) $args['owner'];
		}
		if ( $args['type'] ) {
			$where[] = 't.id=%d';
			$params[] = (int) $args['type'];
		}
		if ( in_array( $args['review'], array( 'pending', 'approved', 'rejected' ), true ) ) {
			$where[] = 'ver.status=%s';
			$params[] = $args['review'];
		}
		if ( '' !== $args['search'] ) {
			$like = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(v.name LIKE %s OR v.contact_name LIKE %s OR v.email LIKE %s)';
			array_push( $params, $like, $like, $like );
		}
		if ( $args['expiry_from'] ) {
			$from = vcd_normalize_date( $args['expiry_from'] );
			if ( $from ) {
				$where[] = 'ver.expiry_date>=%s';
				$params[] = $from;
			}
		}
		if ( $args['expiry_to'] ) {
			$to = vcd_normalize_date( $args['expiry_to'] );
			if ( $to ) {
				$where[] = 'ver.expiry_date<=%s';
				$params[] = $to;
			}
		}

		$sql = "SELECT v.id AS vendor_id, v.name AS vendor_name, v.email AS vendor_email,
					v.owner_id, v.profile_id, v.reminders_paused,
					p.name AS profile_name, t.id AS type_id, t.name AS type_name,
					t.instructions, t.requires_expiry, c.id AS credential_id,
					ver.id AS version_id, ver.version_number, ver.status AS review_status,
					ver.expiry_date, ver.issue_date, ver.carrier, ver.policy_number,
					ver.coverage_limit, ver.file_key, ver.original_name, ver.review_reason,
					ver.reviewer_id, ver.reviewed_at
				FROM $v v
				INNER JOIN $pr pr ON pr.profile_id=v.profile_id
				INNER JOIN $t t ON t.id=pr.type_id AND t.is_active=1
				LEFT JOIN $p p ON p.id=v.profile_id
				LEFT JOIN $c c ON c.vendor_id=v.id AND c.type_id=t.id
				LEFT JOIN $ver ver ON ver.id=c.current_version_id
				WHERE " . implode( ' AND ', $where ) . "
				ORDER BY v.name ASC,pr.sort_order ASC,t.name ASC
				LIMIT 5000"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$settings = vcd_settings();
		$out = array();
		foreach ( $rows as $row ) {
			$evaluation = VCD_Status::evaluate_requirement( $row, $settings );
			if ( $args['reason'] && $args['reason'] !== $evaluation['status'] ) {
				continue;
			}
			$row->status      = $evaluation['status'];
			$row->status_label = $evaluation['label'];
			$row->next_action = $evaluation['next_action'];
			$row->days_left   = $evaluation['days_left'];
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Count reasons across an unfiltered reason query.
	 *
	 * @param array $args Filters.
	 * @return array
	 */
	public function reason_counts( $args = array() ) {
		$args['reason'] = '';
		$counts = array();
		foreach ( $this->rows( $args ) as $row ) {
			$counts[ $row->status ] = isset( $counts[ $row->status ] ) ? $counts[ $row->status ] + 1 : 1;
		}
		return $counts;
	}

	/**
	 * Overall vendor summary without relying only on displayed rows.
	 *
	 * @param array $args Vendor filters.
	 * @return array
	 */
	public function vendor_summaries( $args = array() ) {
		$vendors = $this->repository->get_vendors( array_merge( $args, array( 'per_page' => 200 ) ) );
		$settings = vcd_settings();
		$out = array();
		foreach ( $vendors as $vendor ) {
			$requirements = $this->repository->get_requirements( $vendor->id, $vendor->profile_id );
			$states = array();
			foreach ( $requirements as $requirement ) {
				$evaluation = VCD_Status::evaluate_requirement( $requirement, $settings );
				$states[] = $evaluation['status'];
			}
			$vendor->overall = VCD_Status::overall( $states );
			$vendor->requirements = $requirements;
			$out[] = $vendor;
		}
		return $out;
	}
}
