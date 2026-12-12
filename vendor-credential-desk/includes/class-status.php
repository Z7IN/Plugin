<?php
/**
 * Deterministic credential status rules.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Status
 */
class VCD_Status {

	/**
	 * Evaluate one requirement row.
	 *
	 * @param object|array $row Requirement row.
	 * @param array         $settings Settings.
	 * @param string        $today Optional site-local today.
	 * @return array
	 */
	public static function evaluate_requirement( $row, $settings = array(), $today = '' ) {
		$row      = (object) $row;
		$settings = wp_parse_args( $settings, vcd_default_settings() );
		$today    = $today ? vcd_normalize_date( $today ) : vcd_today();
		$status   = 'missing';

		if ( ! empty( $row->version_id ) ) {
			$review = isset( $row->review_status ) ? $row->review_status : 'pending';
			if ( 'rejected' === $review ) {
				$status = 'rejected';
			} elseif ( 'pending' === $review ) {
				$status = 'awaiting_review';
			} elseif ( 'approved' === $review ) {
				$requires_expiry = ! isset( $row->requires_expiry ) || (int) $row->requires_expiry;
				$expiry          = isset( $row->expiry_date ) ? $row->expiry_date : '';
				$days            = vcd_days_until( $expiry, $today );

				if ( $requires_expiry && null === $days ) {
					$status = 'expiry_date_missing';
				} elseif ( null !== $days && $days < 0 ) {
					$status = 'expired';
				} elseif ( null !== $days && $days <= (int) $settings['expiring_days'] ) {
					$status = 'expiring_soon';
				} else {
					$status = 'valid';
				}
			}
		}

		return array(
			'status'      => $status,
			'label'       => vcd_status_label( $status ),
			'next_action' => self::next_action( $status ),
			'days_left'   => isset( $row->expiry_date ) ? vcd_days_until( $row->expiry_date, $today ) : null,
		);
	}

	/**
	 * Next action copy.
	 *
	 * @param string $status Reason code.
	 * @return string
	 */
	public static function next_action( $status ) {
		$actions = array(
			'missing'             => __( 'Request the credential or add an offline record.', 'vendor-credential-desk' ),
			'rejected'            => __( 'Ask for a replacement or review the correction details.', 'vendor-credential-desk' ),
			'awaiting_review'     => __( 'Review the submitted version.', 'vendor-credential-desk' ),
			'expiry_date_missing' => __( 'Add the expiry date or request a corrected record.', 'vendor-credential-desk' ),
			'expired'             => __( 'Request a current replacement.', 'vendor-credential-desk' ),
			'expiring_soon'       => __( 'Confirm renewal before the expiry date.', 'vendor-credential-desk' ),
			'valid'               => __( 'No action required; keep the record current.', 'vendor-credential-desk' ),
		);
		return isset( $actions[ $status ] ) ? $actions[ $status ] : '';
	}

	/**
	 * Aggregate requirement states for a vendor.
	 *
	 * @param array $statuses Status codes.
	 * @return string
	 */
	public static function overall( $statuses ) {
		$statuses = array_values( (array) $statuses );
		$hard     = array( 'missing', 'rejected', 'expired', 'expiry_date_missing' );
		if ( array_intersect( $statuses, $hard ) ) {
			return 'action_required';
		}
		if ( in_array( 'awaiting_review', $statuses, true ) ) {
			return 'pending_review';
		}
		if ( in_array( 'expiring_soon', $statuses, true ) ) {
			return 'expiring_soon';
		}
		return 'valid';
	}

	/**
	 * Whether a status needs a vendor request.
	 *
	 * @param string $status Requirement status.
	 * @return bool
	 */
	public static function is_requestable( $status ) {
		return in_array( $status, array( 'missing', 'rejected', 'expired', 'expiring_soon', 'expiry_date_missing' ), true );
	}

	/**
	 * Calculate the expiry reminder offset for a requirement.
	 *
	 * @param object $row Requirement row.
	 * @param array  $settings Settings.
	 * @param string $today Today.
	 * @return string Empty when no offset is due.
	 */
	public static function expiry_offset_due( $row, $settings, $today = '' ) {
		if ( empty( $row->version_id ) || empty( $row->expiry_date ) || 'approved' !== $row->review_status ) {
			return '';
		}
		$days = vcd_days_until( $row->expiry_date, $today );
		if ( null === $days || $days < 0 ) {
			return '';
		}

		$offsets = array_map( 'intval', (array) $settings['reminder_offsets'] );
		$offsets = array_filter( $offsets );
		sort( $offsets );
		// Choose the smallest threshold at or above the days remaining.
		// If the site was offline at 30 days and resumes at 20, the 30-day
		// reminder is still due; after its dedupe key is accepted, the next
		// new key is the 14-day threshold when that window is reached.
		foreach ( $offsets as $offset ) {
			if ( $days <= $offset ) {
				return (string) $offset;
			}
		}
		return '';
	}
}
