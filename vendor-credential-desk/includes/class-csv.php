<?php
/**
 * CSV import and portable exports.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_CSV
 */
class VCD_CSV {

	private $repository;

	public function __construct( $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Template columns.
	 *
	 * @return array
	 */
	public static function columns() {
		return array(
			'vendor_name',
			'contact_name',
			'email',
			'phone',
			'profile',
			'external_ref',
			'credential_type',
			'carrier',
			'policy_number',
			'issue_date',
			'expiry_date',
			'coverage_limit',
		);
	}

	/**
	 * Parse and validate an uploaded CSV without writing.
	 *
	 * @param array  $file Upload.
	 * @param string $mode create|update.
	 * @return array|WP_Error
	 */
	public function preview( $file, $mode = 'create' ) {
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) && ! defined( 'VCD_TESTING' ) ) {
			return new WP_Error( 'vcd_csv_upload', __( 'The CSV upload could not be verified.', 'vendor-credential-desk' ) );
		}
		if ( ! empty( $file['size'] ) && (int) $file['size'] > 2 * MB_IN_BYTES ) {
			return new WP_Error( 'vcd_csv_size', __( 'The CSV must be 2 MB or smaller.', 'vendor-credential-desk' ) );
		}
		$handle = fopen( $file['tmp_name'], 'rb' );
		if ( ! $handle ) {
			return new WP_Error( 'vcd_csv_open', __( 'The CSV could not be opened.', 'vendor-credential-desk' ) );
		}
		$header = fgetcsv( $handle );
		if ( $header && isset( $header[0] ) ) {
			$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] );
		}
		$header = array_map( array( $this, 'header_normalize' ), (array) $header );
		$missing = array_diff( array( 'vendor_name', 'email', 'profile' ), $header );
		if ( $missing ) {
			fclose( $handle );
			return new WP_Error( 'vcd_csv_header', sprintf( __( 'Missing required column(s): %s', 'vendor-credential-desk' ), implode( ', ', $missing ) ) );
		}

		$profiles = array();
		foreach ( $this->repository->get_profiles() as $profile ) {
			$profiles[ strtolower( $profile->name ) ] = $profile;
		}
		$types = array();
		foreach ( $this->repository->get_types() as $type ) {
			$types[ strtolower( $type->name ) ] = $type;
		}
		$rows = array();
		$line = 1;
		$vendor_rows = array();
		$credential_rows = array();
		while ( ( $data = fgetcsv( $handle ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$line++;
			if ( array( null ) === $data || ! array_filter( $data, 'strlen' ) ) {
				continue;
			}
			if ( count( $rows ) >= 1000 ) {
				fclose( $handle );
				return new WP_Error( 'vcd_csv_rows', __( 'The CSV exceeds 1,000 data rows.', 'vendor-credential-desk' ) );
			}
			$assoc = array();
			foreach ( self::columns() as $column ) {
				$index = array_search( $column, $header, true );
				$assoc[ $column ] = false !== $index && isset( $data[ $index ] ) ? trim( (string) $data[ $index ] ) : '';
			}
			$errors = array();
			$email = vcd_normalize_email( $assoc['email'] );
			if ( '' === $assoc['vendor_name'] ) {
				$errors[] = __( 'vendor_name is required', 'vendor-credential-desk' );
			}
			if ( ! is_email( $email ) ) {
				$errors[] = __( 'a valid email is required', 'vendor-credential-desk' );
			}
			$profile_key = strtolower( $assoc['profile'] );
			if ( ! isset( $profiles[ $profile_key ] ) ) {
				$errors[] = __( 'profile does not match an existing profile name', 'vendor-credential-desk' );
			}
			$type_id = 0;
			if ( '' !== $assoc['credential_type'] ) {
				$type_key = strtolower( $assoc['credential_type'] );
				if ( ! isset( $types[ $type_key ] ) ) {
					$errors[] = __( 'credential_type does not match an existing type name', 'vendor-credential-desk' );
				} else {
					$type_id = (int) $types[ $type_key ]->id;
				}
			}
			foreach ( array( 'issue_date', 'expiry_date' ) as $date_field ) {
				if ( '' !== $assoc[ $date_field ] && ! vcd_normalize_date( $assoc[ $date_field ] ) ) {
					$errors[] = sprintf( __( '%s must be YYYY-MM-DD', 'vendor-credential-desk' ), $date_field );
				}
			}
			if ( '' !== $assoc['coverage_limit'] && ! is_numeric( $assoc['coverage_limit'] ) ) {
				$errors[] = __( 'coverage_limit must be numeric', 'vendor-credential-desk' );
			}

			$existing = null;
			if ( '' !== $assoc['external_ref'] ) {
				$existing = $this->repository->find_vendor_by_external_ref( $assoc['external_ref'] );
			}
			if ( ! $existing && $email ) {
				$existing = $this->repository->find_vendor_by_email( $email );
			}
			if ( $existing && 'create' === $mode && ! isset( $vendor_rows[ $email ] ) ) {
				$errors[] = __( 'email or external reference already belongs to another vendor; choose update mode or use a different value', 'vendor-credential-desk' );
			}
			if ( $email && $type_id ) {
				$pair = $email . ':' . $type_id;
				if ( isset( $credential_rows[ $pair ] ) ) {
					$errors[] = __( 'duplicate credential_type for this vendor in the CSV; combine metadata into one row', 'vendor-credential-desk' );
				}
				$credential_rows[ $pair ] = $line;
			}
			if ( $email ) {
				$vendor_rows[ $email ] = true;
			}
			$rows[] = array(
				'line'       => $line,
				'data'       => $assoc,
				'email'      => $email,
				'profile_id' => isset( $profiles[ $profile_key ] ) ? (int) $profiles[ $profile_key ]->id : 0,
				'type_id'    => $type_id,
				'errors'     => $errors,
			);
		}
		fclose( $handle );
		if ( ! $rows ) {
			return new WP_Error( 'vcd_csv_empty', __( 'The CSV contains no data rows.', 'vendor-credential-desk' ) );
		}
		return array(
			'rows'      => $rows,
			'mode'      => 'update' === $mode ? 'update' : 'create',
			'filename'  => sanitize_file_name( $file['name'] ),
			'previewed' => vcd_now(),
		);
	}

	/**
	 * Execute a previewed import. Only valid rows are imported; invalid rows
	 * are counted and reported in the redirect summary.
	 *
	 * @param array $preview Preview.
	 * @return array
	 */
	public function import( $preview ) {
		$created = 0;
		$updated = 0;
		$credentials = 0;
		$errors = 0;
		$vendor_cache = array();
		foreach ( $preview['rows'] as $row ) {
			if ( ! empty( $row['errors'] ) ) {
				$errors++;
				continue;
			}
			$data = $row['data'];
			$email = $row['email'];
			if ( ! isset( $vendor_cache[ $email ] ) ) {
				$existing = null;
				if ( '' !== $data['external_ref'] ) {
					$existing = $this->repository->find_vendor_by_external_ref( $data['external_ref'] );
				}
				if ( ! $existing ) {
					$existing = $this->repository->find_vendor_by_email( $email );
				}
				if ( $existing && 'create' === $preview['mode'] ) {
					$errors++;
					continue;
				}
				$vendor_data = array(
					'name'         => $data['vendor_name'],
					'contact_name' => $data['contact_name'],
					'email'        => $email,
					'phone'        => $data['phone'],
					'profile_id'   => $row['profile_id'],
					'external_ref' => $data['external_ref'],
				);
				$id = $this->repository->save_vendor( $vendor_data, $existing ? $existing->id : 0 );
				if ( is_wp_error( $id ) ) {
					$errors++;
					continue;
				}
				if ( $existing ) {
					$updated++;
				} else {
					$created++;
				}
				$vendor_cache[ $email ] = $id;
			}
			$vendor_id = $vendor_cache[ $email ];
			if ( $row['type_id'] ) {
				$version = $this->repository->add_version(
					$vendor_id,
					$row['type_id'],
					array(
						'status'         => 'pending',
						'carrier'        => $data['carrier'],
						'policy_number'  => $data['policy_number'],
						'issue_date'     => $data['issue_date'],
						'expiry_date'    => $data['expiry_date'],
						'coverage_limit' => $data['coverage_limit'],
						'submitted_by'   => 'admin',
						'actor_id'       => get_current_user_id(),
						'review_note'    => __( 'Imported from CSV; human review required.', 'vendor-credential-desk' ),
					)
				);
				if ( is_wp_error( $version ) ) {
					$errors++;
				} else {
					$credentials++;
				}
			}
		}
		return compact( 'created', 'updated', 'credentials', 'errors' );
	}

	/**
	 * Output template or CSV export and exit.
	 *
	 * @param string $action export_current|export_audit|download_template.
	 * @return void
	 */
	public function handle_export( $action ) {
		if ( 'export_audit' === $action && isset( $_POST['vendor'] ) ) {
			$_GET['vendor'] = (int) $_POST['vendor'];
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		$stamp = gmdate( 'Y-m-d-His' );
		$filename = 'vcd-' . sanitize_key( $action ) . '-' . $stamp . '.csv';
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		$output = fopen( 'php://output', 'w' );
		fwrite( $output, "\xEF\xBB\xBF" );

		if ( 'download_template' === $action ) {
			fputcsv( $output, self::columns() );
			fputcsv( $output, array( 'Example Property Management', 'Alex Morgan', 'vendor@example.com', '555-0100', 'Contractor / service vendor', 'V-001', 'General liability insurance', 'Example Carrier', 'POLICY-123', '2026-01-01', '2027-01-01', '1000000' ) );
			fclose( $output );
			exit;
		}

		if ( 'export_audit' === $action ) {
			$this->write_audit_export( $output );
		} else {
			$this->write_current_export( $output );
		}
		fclose( $output );
		exit;
	}

	/**
	 * Current filtered rows export.
	 *
	 * @param resource $output Stream.
	 * @return void
	 */
	private function write_current_export( $output ) {
		$queue = new VCD_Queue( $this->repository );
		$rows = $queue->rows(
			array(
				'search'  => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'profile' => isset( $_GET['profile'] ) ? (int) $_GET['profile'] : 0,
				'type'    => isset( $_GET['type'] ) ? (int) $_GET['type'] : 0,
				'reason'  => isset( $_GET['reason'] ) ? sanitize_key( wp_unslash( $_GET['reason'] ) ) : '',
				'profile' => isset( $_GET['profile'] ) ? (int) $_GET['profile'] : 0,
				'owner'   => isset( $_GET['owner'] ) ? (int) $_GET['owner'] : 0,
				'review'  => isset( $_GET['review'] ) ? sanitize_key( wp_unslash( $_GET['review'] ) ) : '',
				'expiry_from' => isset( $_GET['expiry_from'] ) ? sanitize_text_field( wp_unslash( $_GET['expiry_from'] ) ) : '',
				'expiry_to'   => isset( $_GET['expiry_to'] ) ? sanitize_text_field( wp_unslash( $_GET['expiry_to'] ) ) : '',
			)
		);
		fputcsv( $output, array( 'Vendor', 'Email', 'Profile', 'Requirement', 'Reason', 'Next action', 'Version', 'Review status', 'Carrier', 'Policy number', 'Expiry date', 'Reviewer ID', 'Reviewed at' ) );
		foreach ( $rows as $row ) {
			fputcsv( $output, array_map( 'vcd_csv_cell', array( $row->vendor_name, $row->vendor_email, $row->profile_name, $row->type_name, $row->status, $row->next_action, $row->version_id, $row->review_status, $row->carrier, $row->policy_number, $row->expiry_date, $row->reviewer_id, $row->reviewed_at ) ) );
		}
	}

	/**
	 * Audit history export for one vendor or all bounded vendors.
	 *
	 * @param resource $output Stream.
	 * @return void
	 */
	private function write_audit_export( $output ) {
		$vendor_id = isset( $_GET['vendor'] ) ? (int) $_GET['vendor'] : 0;
		$vendors = array();
		if ( $vendor_id ) {
			$vendors = array( $this->repository->get_vendor( $vendor_id ) );
		} else {
			$page = 1;
			do {
				$batch = $this->repository->get_vendors( array( 'status' => 'all', 'per_page' => 500, 'page' => $page ) );
				$vendors = array_merge( $vendors, $batch );
				$page++;
			} while ( count( $batch ) === 500 );
		}
		fputcsv( $output, array( 'Record type', 'Vendor ID', 'Vendor', 'Requirement', 'Version ID', 'Version', 'Event time', 'Expiry', 'Issue date', 'Carrier', 'Policy number', 'Coverage limit', 'Version status', 'Action', 'From', 'To', 'Note', 'Actor type', 'Actor ID' ) );
		foreach ( $vendors as $vendor ) {
			if ( ! $vendor ) {
				continue;
			}
			foreach ( $this->repository->get_requirements( $vendor->id, $vendor->profile_id ) as $requirement ) {
				fputcsv( $output, array_map( 'vcd_csv_cell', array( 'current_requirement', $vendor->id, $vendor->name, $requirement->type_name, $requirement->version_id, $requirement->version_number, $requirement->reviewed_at, $requirement->expiry_date, $requirement->issue_date, $requirement->carrier, $requirement->policy_number, $requirement->coverage_limit, $requirement->review_status, 'current', '', '', $requirement->review_reason, '', $requirement->reviewer_id ) ) );
			}
			foreach ( $this->repository->get_versions( $vendor->id ) as $version ) {
				$type = $this->repository->get_type( $version->type_id );
				fputcsv( $output, array_map( 'vcd_csv_cell', array( 'version', $vendor->id, $vendor->name, $type ? $type->name : $version->type_id, $version->id, $version->version_number, $version->created_at, $version->expiry_date, $version->issue_date, $version->carrier, $version->policy_number, $version->coverage_limit, $version->status, 'stored', '', '', $version->review_reason, $version->submitted_by, $version->reviewer_id ) ) );
			}
			foreach ( $this->repository->get_review_events( $vendor->id ) as $event ) {
				fputcsv( $output, array_map( 'vcd_csv_cell', array( 'review_event', $vendor->id, $vendor->name, '', $event->version_id, '', $event->created_at, '', '', '', '', '', '', $event->action, $event->from_status, $event->to_status, $event->note, $event->actor_type, $event->actor_id ) ) );
			}
		}
	}

	/**
	 * Normalize CSV header.
	 *
	 * @param string $header Header.
	 * @return string
	 */
	private function header_normalize( $header ) {
		return strtolower( trim( preg_replace( '/[^a-zA-Z0-9_]+/', '_', $header ) ) );
	}
}
