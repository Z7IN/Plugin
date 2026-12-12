<?php
/**
 * Requests, reminder eligibility, digest delivery, and message log.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Reminders
 */
class VCD_Reminders {

	private $repository;
	private $mailer;
	private $tokens;

	public function __construct( $repository ) {
		$this->repository = $repository;
		$this->mailer     = new VCD_Mailer();
		$this->tokens     = new VCD_Tokens();
		add_action( 'vcd_daily_reminders', array( $this, 'process_scheduled' ) );
	}

	/**
	 * Send a manual request.
	 *
	 * @param object $vendor Vendor.
	 * @param array  $requirements Selected requirement rows.
	 * @param int    $actor User ID.
	 * @param string $intro Optional message.
	 * @return int|WP_Error Message ID.
	 */
	public function send_manual( $vendor, $requirements, $actor = 0, $intro = '' ) {
		if ( empty( $requirements ) ) {
			return new WP_Error( 'vcd_no_requirements', __( 'Select at least one requested item.', 'vendor-credential-desk' ) );
		}
		if ( empty( $vendor->email ) ) {
			return new WP_Error( 'vcd_no_email', __( 'This vendor has no email address.', 'vendor-credential-desk' ) );
		}
		$raw = $this->tokens->issue( $vendor->id );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$url     = $this->tokens->url( $raw );
		$message = $this->mailer->request_message( $vendor, $requirements, $url, $intro );
		$accepted = $this->mailer->send( $vendor->email, $message['subject'], $message['body'] );
		$status  = is_wp_error( $accepted ) ? 'failed' : 'accepted';
		$id      = $this->insert_message( $vendor->id, 'vendor', 'manual', $message['subject'], $requirements, $status, '', $actor, is_wp_error( $accepted ) ? $accepted->get_error_message() : '', $vendor->email, $message['body'] );
		if ( 'accepted' === $status ) {
			foreach ( $requirements as $requirement ) {
				$this->insert_message_item( $id, $vendor->id, (int) $requirement->type_id, 'manual:' . $id . ':' . (int) $requirement->type_id );
			}
			VCD_Activity::record( $vendor->id, 'request_sent', array( 'message_id' => $id, 'status' => $status, 'manual' => 1 ), $id );
		} else {
			VCD_Activity::record( $vendor->id, 'request_failed', array( 'message_id' => $id, 'manual' => 1 ), $id );
		}
		return is_wp_error( $accepted ) ? new WP_Error( 'vcd_mail_failed', $accepted->get_error_message(), array( 'message_id' => $id ) ) : $id;
	}

	/**
	 * Process all active vendors in bounded batches.
	 *
	 * @param bool $force Ignore lock for tests.
	 * @return array Summary.
	 */
	public function process_scheduled( $force = false ) {
		if ( ! $force ) {
			if ( ! add_transient( 'vcd_reminder_lock', vcd_now(), 15 * MINUTE_IN_SECONDS ) ) {
				return array( 'skipped' => 'locked' );
			}
		}

		$summary = array( 'vendors' => 0, 'accepted' => 0, 'failed' => 0, 'skipped' => 0 );
		try {
			$this->recover_stale_claims();
		$settings = vcd_settings();
		$after    = isset( $settings['reminder_cursor'] ) ? (int) $settings['reminder_cursor'] : 0;
			$vendors  = $this->repository->get_vendors(
				array(
					'status'   => 'active',
					'per_page' => (int) $settings['batch_size'],
					'page'     => 1,
					'orderby'  => 'id',
					'order'    => 'ASC',
					'after'    => $after,
				)
			);
			$last_id  = $after;
			foreach ( $vendors as $vendor ) {
				$last_id = (int) $vendor->id;
				$result = $this->process_vendor( $vendor, $settings );
				$summary['vendors']++;
				if ( isset( $result['sent'] ) && $result['sent'] ) {
					$summary['accepted']++;
				} elseif ( isset( $result['failed'] ) && $result['failed'] ) {
					$summary['failed']++;
				} elseif ( ! empty( $result['skipped'] ) ) {
					$summary['skipped']++;
				}
			}
			$next_cursor = count( $vendors ) < (int) $settings['batch_size'] ? 0 : $last_id;
			vcd_update_settings(
				array(
					'last_scan_at'      => vcd_now(),
					'last_scan_status'  => 'ok',
					'last_scan_message' => sprintf( '%d vendor(s) evaluated; %d digest(s) accepted.', $summary['vendors'], $summary['accepted'] ),
					'reminder_cursor'   => $next_cursor,
				)
			);
		} catch ( Exception $exception ) {
			vcd_update_settings( array( 'last_scan_at' => vcd_now(), 'last_scan_status' => 'error', 'last_scan_message' => $exception->getMessage() ) );
			$summary['error'] = $exception->getMessage();
		}

		if ( ! $force ) {
			delete_transient( 'vcd_reminder_lock' );
		}
		return $summary;
	}

	/**
	 * Evaluate and send for one vendor.
	 *
	 * @param object $vendor Vendor.
	 * @param array  $settings Settings.
	 * @param string $today Optional date for tests.
	 * @return array
	 */
	public function process_vendor( $vendor, $settings = array(), $today = '' ) {
		$settings = wp_parse_args( $settings, vcd_settings() );
		$today    = $today ? vcd_normalize_date( $today ) : vcd_today();
		if ( empty( $vendor->email ) || $vendor->reminders_paused || ! $vendor->profile_id ) {
			return array( 'skipped' => 'paused_or_incomplete' );
		}
		$requirements = $this->repository->get_requirements( $vendor->id, $vendor->profile_id );
		$due          = array();
		foreach ( $requirements as $requirement ) {
			$evaluation = VCD_Status::evaluate_requirement( $requirement, $settings, $today );
			$key        = $this->dedupe_for_requirement( $vendor->id, $requirement, $evaluation, $settings, $today );
			if ( $key && ! $this->dedupe_exists( $key ) ) {
				$requirement->vcd_dedupe_key = $key;
				$due[] = $requirement;
			}
		}
		if ( empty( $due ) ) {
			return array( 'skipped' => 'nothing_due' );
		}

		$claimed = array();
		foreach ( $due as $requirement ) {
			if ( $this->claim_item( $vendor->id, (int) $requirement->type_id, $requirement->vcd_dedupe_key ) ) {
				$claimed[] = $requirement;
			}
		}
		$due = $claimed;
		if ( empty( $due ) ) {
			return array( 'skipped' => 'claimed_by_another_run' );
		}

		$last = $this->last_vendor_message( $vendor->id );
		if ( $last && $this->days_since( $last->created_at ) < (int) $settings['min_interval_days'] ) {
			$this->release_claims( $vendor->id, $due );
			$this->log_skipped_digest( $vendor, 'minimum_interval', 'deferred' );
			return array( 'deferred' => 'minimum_interval' );
		}
		$recent = $this->recent_automatic_count( $vendor->id, (int) $settings['message_window_days'] );
		if ( $recent >= (int) $settings['max_auto_messages'] ) {
			$this->release_claims( $vendor->id, $due );
			$this->log_skipped_digest( $vendor, 'message_cap' );
			return array( 'skipped' => 'message_cap' );
		}

		$raw = $this->tokens->issue( $vendor->id );
		if ( is_wp_error( $raw ) ) {
			$this->release_claims( $vendor->id, $due );
			return array( 'failed' => true, 'error' => $raw->get_error_message() );
		}
		$url     = $this->tokens->url( $raw );
		$message = $this->mailer->request_message( $vendor, $due, $url );
		$result  = $this->mailer->send( $vendor->email, $message['subject'], $message['body'] );
		$status  = is_wp_error( $result ) ? 'failed' : 'accepted';
		$keys    = array();
		foreach ( $due as $requirement ) {
			$keys[] = array(
				'type_id'    => (int) $requirement->type_id,
				'dedupe_key' => $requirement->vcd_dedupe_key,
			);
		}
		$id = $this->insert_message( $vendor->id, 'vendor', 'automatic', $message['subject'], $keys, $status, '', 0, is_wp_error( $result ) ? $result->get_error_message() : '', $vendor->email, $message['body'] );
		if ( 'accepted' === $status ) {
			foreach ( $keys as $item ) {
				$this->attach_claim( $id, $item['dedupe_key'] );
			}
			VCD_Activity::record( $vendor->id, 'request_sent', array( 'message_id' => $id, 'status' => $status, 'automatic' => 1 ), $id );
		} else {
			$this->release_claims( $vendor->id, $due );
			VCD_Activity::record( $vendor->id, 'request_failed', array( 'message_id' => $id, 'automatic' => 1 ), $id );
		}
		return is_wp_error( $result ) ? array( 'failed' => true, 'message_id' => $id ) : array( 'sent' => true, 'message_id' => $id );
	}

	/**
	 * Build a dedupe key when a reminder is due.
	 *
	 * @param int    $vendor_id Vendor.
	 * @param object $row Requirement.
	 * @param array  $evaluation Evaluation.
	 * @param array  $settings Settings.
	 * @param string $today Today.
	 * @return string
	 */
	private function dedupe_for_requirement( $vendor_id, $row, $evaluation, $settings, $today ) {
		$status = $evaluation['status'];
		if ( 'expiring_soon' === $status && 'approved' === $row->review_status ) {
			$offset = VCD_Status::expiry_offset_due( $row, $settings, $today );
			if ( $offset ) {
				return 'expiry:' . $vendor_id . ':' . $row->type_id . ':' . $row->expiry_date . ':' . $offset;
			}
			return '';
		}
		if ( ! in_array( $status, array( 'missing', 'rejected', 'expired', 'expiry_date_missing' ), true ) ) {
			return '';
		}
		if ( ! $this->has_prior_request( $vendor_id, $row->type_id ) ) {
			return '';
		}
		$last_request = $this->last_request_for_type( $vendor_id, $row->type_id );
		if ( ! $last_request || $this->days_since( $last_request->created_at ) < (int) $settings['followup_days'] ) {
			return '';
		}
		return 'followup:' . $vendor_id . ':' . $row->type_id . ':' . $last_request->id;
	}

	/**
	 * Whether any request included a type.
	 *
	 * @param int $vendor Vendor.
	 * @param int $type Type.
	 * @return bool
	 */
	private function has_prior_request( $vendor, $type ) {
		return (bool) $this->last_request_for_type( $vendor, $type );
	}

	/**
	 * Last message containing a type.
	 *
	 * @param int $vendor Vendor.
	 * @param int $type Type.
	 * @return object|null
	 */
	private function last_request_for_type( $vendor, $type ) {
		global $wpdb;
		$items    = vcd_table( 'message_items' );
		$messages = vcd_table( 'messages' );
		$sql = "SELECT m.* FROM $items i INNER JOIN $messages m ON m.id=i.message_id
				WHERE i.vendor_id=%d AND i.type_id=%d AND m.status='accepted'
				ORDER BY m.created_at DESC,m.id DESC LIMIT 1"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( $sql, (int) $vendor, (int) $type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Last accepted vendor message.
	 *
	 * @param int $vendor Vendor.
	 * @return object|null
	 */
	public function last_vendor_message( $vendor ) {
		global $wpdb;
		$table = vcd_table( 'messages' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE vendor_id=%d AND channel='vendor' AND status='accepted' ORDER BY created_at DESC,id DESC LIMIT 1", (int) $vendor ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Count accepted automatic messages in a rolling window.
	 *
	 * @param int $vendor Vendor.
	 * @param int $days Days.
	 * @return int
	 */
	private function recent_automatic_count( $vendor, $days ) {
		global $wpdb;
		$table = vcd_table( 'messages' );
		$date = new DateTime( 'now', wp_timezone() );
		$date->modify( '-' . max( 1, $days ) . ' days' );
		$after = $date->format( 'Y-m-d H:i:s' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE vendor_id=%d AND kind='automatic' AND status='accepted' AND created_at>=%s", (int) $vendor, $after ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Check dedupe item existence regardless of send result.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	private function dedupe_exists( $key ) {
		global $wpdb;
		$table = vcd_table( 'message_items' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE dedupe_key=%s LIMIT 1", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Days since a local datetime.
	 *
	 * @param string $datetime Date.
	 * @return int
	 */
	private function days_since( $datetime ) {
		$date = DateTime::createFromFormat( 'Y-m-d H:i:s', $datetime, wp_timezone() );
		if ( ! $date ) {
			return 0;
		}
		return (int) floor( ( time() - $date->getTimestamp() ) / DAY_IN_SECONDS );
	}

	/**
	 * Remove bearer portal URLs before persisting the audit body.
	 *
	 * @param string $body Rendered email body.
	 * @return string
	 */
	private function audit_body( $body ) {
		$body = preg_replace( '#https?://[^\s]+(?:vcd_portal|vcd_download)[^\s]*#i', '[private portal link redacted]', (string) $body );
		return sanitize_textarea_field( $body );
	}

	/**
	 * Insert a message without storing the raw portal URL/token in the body.
	 *
	 * @param int    $vendor Vendor.
	 * @param string $channel Channel.
	 * @param string $kind Kind.
	 * @param string $subject Subject.
	 * @param array  $items Requirement/item data.
	 * @param string $status Status.
	 * @param string $dedupe Dedupe.
	 * @param int    $actor Actor.
	 * @param string $error Error.
	 * @return int
	 */
	private function insert_message( $vendor, $channel, $kind, $subject, $items, $status, $dedupe = '', $actor = 0, $error = '', $recipient = '', $body = '' ) {
		global $wpdb;
		$safe_items = array();
		foreach ( $items as $item ) {
			if ( is_object( $item ) ) {
				$safe_items[] = array( 'type_id' => (int) $item->type_id );
			} elseif ( is_array( $item ) ) {
				$safe_items[] = $item;
			}
		}
		$wpdb->insert(
			vcd_table( 'messages' ),
			array(
				'vendor_id'          => (int) $vendor,
				'recipient'          => sanitize_email( $recipient ),
				'channel'            => sanitize_text_field( $channel ),
				'kind'               => sanitize_text_field( $kind ),
				'subject'            => sanitize_text_field( $subject ),
				'body'               => $this->audit_body( $body ),
				'template_version'   => 'request-v1',
				'requirement_keys'   => wp_json_encode( $safe_items ),
				'status'             => sanitize_text_field( $status ),
				'dedupe_key'         => sanitize_text_field( $dedupe ),
				'actor_id'           => (int) $actor,
				'error_message'      => sanitize_textarea_field( $error ),
				'created_at'         => vcd_now(),
				'sent_at'            => 'accepted' === $status ? vcd_now() : null,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Insert a message item.
	 *
	 * @param int    $message Message.
	 * @param int    $vendor Vendor.
	 * @param int    $type Type.
	 * @param string $key Dedupe.
	 * @return void
	 */
	/**
	 * Release claims from workers that did not finish within one hour.
	 * Accepted/attached claims have a nonzero message_id and are untouched.
	 *
	 * @return void
	 */
	private function recover_stale_claims() {
		global $wpdb;
		$table = vcd_table( 'message_items' );
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS, wp_timezone() );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE message_id=0 AND created_at<%s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private function claim_item( $vendor, $type, $key ) {
		global $wpdb;
		$table = vcd_table( 'message_items' );
		$inserted = $wpdb->insert(
			$table,
			array( 'message_id' => 0, 'vendor_id' => (int) $vendor, 'type_id' => (int) $type, 'dedupe_key' => $key, 'created_at' => vcd_now() ),
			array( '%d', '%d', '%d', '%s', '%s' )
		);
		return false !== $inserted;
	}

	private function attach_claim( $message, $key ) {
		global $wpdb;
		return false !== $wpdb->update( vcd_table( 'message_items' ), array( 'message_id' => (int) $message ), array( 'dedupe_key' => $key, 'message_id' => 0 ), array( '%d' ), array( '%s', '%d' ) );
	}

	private function release_claims( $vendor, $requirements ) {
		global $wpdb;
		$table = vcd_table( 'message_items' );
		foreach ( $requirements as $requirement ) {
			if ( empty( $requirement->vcd_dedupe_key ) ) {
				continue;
			}
			$wpdb->delete( $table, array( 'vendor_id' => (int) $vendor, 'dedupe_key' => $requirement->vcd_dedupe_key, 'message_id' => 0 ), array( '%d', '%s', '%d' ) );
		}
	}

	private function insert_message_item( $message, $vendor, $type, $key ) {
		global $wpdb;
		$table = vcd_table( 'message_items' );
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE dedupe_key=%s LIMIT 1", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $exists ) {
			return;
		}
		$wpdb->insert(
			vcd_table( 'message_items' ),
			array(
				'message_id'  => (int) $message,
				'vendor_id'   => (int) $vendor,
				'type_id'     => (int) $type,
				'dedupe_key'  => $key,
				'created_at'  => vcd_now(),
			)
		);
	}

	/**
	 * Log a throttled digest at most once per vendor/day/reason.
	 *
	 * @param object $vendor Vendor.
	 * @param string $reason Reason.
	 * @return void
	 */
	private function log_skipped_digest( $vendor, $reason, $status = 'skipped' ) {
		global $wpdb;
		$status = 'deferred' === $status ? 'deferred' : 'skipped';
		$dedupe = ( 'deferred' === $status ? 'defer:' : 'skip:' ) . $vendor->id . ':' . vcd_today() . ':' . $reason;
		$table  = vcd_table( 'messages' );
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE dedupe_key=%s LIMIT 1", $dedupe ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $exists ) {
			return;
		}
		$this->insert_message( $vendor->id, 'vendor', 'automatic', sprintf( 'Automatic request %s: %s', $status, $reason ), array(), $status, $dedupe );
	}

	/**
	 * Get messages for admin log.
	 *
	 * @param array $args Filters.
	 * @return array
	 */
	public function get_messages( $args = array() ) {
		global $wpdb;
		$defaults = array( 'status' => '', 'vendor' => 0, 'per_page' => 50, 'page' => 1 );
		$args = wp_parse_args( $args, $defaults );
		$table = vcd_table( 'messages' );
		$where = array( '1=1' );
		$params = array();
		if ( $args['status'] ) {
			$where[] = 'status=%s';
			$params[] = $args['status'];
		}
		if ( $args['vendor'] ) {
			$where[] = 'vendor_id=%d';
			$params[] = (int) $args['vendor'];
		}
		$per = min( 200, max( 1, (int) $args['per_page'] ) );
		$offset = max( 0, ( (int) $args['page'] - 1 ) * $per );
		$sql = "SELECT * FROM $table WHERE " . implode( ' AND ', $where ) . " ORDER BY created_at DESC,id DESC LIMIT $per OFFSET $offset"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Retry a failed message by ID.
	 *
	 * @param int $message_id Message.
	 * @param int $actor Actor.
	 * @return true|WP_Error
	 */
	public function retry_message( $message_id, $actor = 0 ) {
		global $wpdb;
		$table = vcd_table( 'messages' );
		$message = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%d", (int) $message_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $message || 'failed' !== $message->status ) {
			return new WP_Error( 'vcd_retry_state', __( 'Only a failed message can be retried.', 'vendor-credential-desk' ) );
		}
		$vendor = $this->repository->get_vendor( $message->vendor_id );
		if ( ! $vendor || ! $vendor->email ) {
			return new WP_Error( 'vcd_no_vendor', __( 'The vendor or email address is unavailable.', 'vendor-credential-desk' ) );
		}
		$raw = $this->tokens->issue( $vendor->id );
		$url = $this->tokens->url( $raw );
		$requirements = array();
		$items = json_decode( $message->requirement_keys, true );
		$type_ids = array();
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				$type = isset( $item['type_id'] ) ? (int) $item['type_id'] : 0;
				if ( $type ) {
					$type_ids[ $type ] = $type;
				}
			}
		}
		$profile_requirements = $this->repository->get_requirements( $vendor->id, $vendor->profile_id );
		foreach ( $profile_requirements as $requirement ) {
			if ( isset( $type_ids[ (int) $requirement->type_id ] ) ) {
				$requirements[] = $requirement;
			}
		}
		if ( ! $requirements ) {
			return new WP_Error( 'vcd_retry_items', __( 'The original requested items are no longer available. Send a new request instead.', 'vendor-credential-desk' ) );
		}
		$composed = $this->mailer->request_message( $vendor, $requirements, $url );
		$result = $this->mailer->send( $vendor->email, $composed['subject'], $composed['body'] );
		if ( is_wp_error( $result ) ) {
			$wpdb->update( $table, array( 'error_message' => sanitize_textarea_field( $result->get_error_message() ) ), array( 'id' => $message->id ), array( '%s' ), array( '%d' ) );
			return $result;
		}
		$wpdb->update( $table, array( 'status' => 'accepted', 'error_message' => '', 'sent_at' => vcd_now(), 'actor_id' => (int) $actor ), array( 'id' => $message->id ), array( '%s', '%s', '%s', '%d' ), array( '%d' ) );
		$sent_type_ids = array_map( 'intval', wp_list_pluck( $requirements, 'type_id' ) );
		foreach ( $items as $item ) {
			$type = isset( $item['type_id'] ) ? (int) $item['type_id'] : 0;
			if ( ! $type || ! in_array( $type, $sent_type_ids, true ) ) {
				continue;
			}
			$dedupe = isset( $item['dedupe_key'] ) && $item['dedupe_key'] ? $item['dedupe_key'] : 'manual:' . $message->id . ':' . $type;
			$this->insert_message_item( $message->id, $vendor->id, $type, $dedupe );
		}
		$wpdb->update( $table, array( 'requirement_keys' => wp_json_encode( array_map( function ( $requirement ) { return array( 'type_id' => (int) $requirement->type_id ); }, $requirements ) ) ), array( 'id' => $message->id ), array( '%s' ), array( '%d' ) );
		VCD_Activity::record( $vendor->id, 'request_sent', array( 'message_id' => $message->id, 'status' => 'accepted', 'retry' => 1 ), $message->id );
		return true;
	}
}
