<?php
/**
 * Local activity event log.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Activity
 */
class VCD_Activity {

	/**
	 * Record an event.
	 *
	 * @param int    $vendor_id Vendor.
	 * @param string $type Event type.
	 * @param array  $meta Metadata.
	 * @param int    $message_id Message.
	 * @return int
	 */
	public static function record( $vendor_id, $type, $meta = array(), $message_id = 0 ) {
		global $wpdb;
		$meta = is_array( $meta ) ? $meta : array();
		unset( $meta['token'], $meta['raw_token'], $meta['authorization'] );
		$wpdb->insert(
			vcd_table( 'activity' ),
			array(
				'vendor_id'  => (int) $vendor_id,
				'message_id' => (int) $message_id,
				'event_type' => sanitize_text_field( $type ),
				'meta'       => wp_json_encode( $meta ),
				'created_at' => vcd_now(),
			),
			array( '%d', '%d', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Events for a vendor.
	 *
	 * @param int $vendor_id Vendor.
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function for_vendor( $vendor_id, $limit = 100 ) {
		global $wpdb;
		$table = vcd_table( 'activity' );
		$limit = max( 1, min( 500, (int) $limit ) );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE vendor_id=%d ORDER BY created_at DESC,id DESC LIMIT $limit", (int) $vendor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Aggregate metrics for a period.
	 *
	 * @param string $from MySQL local datetime.
	 * @param string $to MySQL local datetime.
	 * @return array
	 */
	public static function metrics( $from, $to ) {
		global $wpdb;
		$activity = vcd_table( 'activity' );
		$messages = vcd_table( 'messages' );
		$events = $wpdb->get_results( $wpdb->prepare( "SELECT event_type, COUNT(*) AS total, COUNT(DISTINCT vendor_id) AS vendors FROM $activity WHERE created_at>=%s AND created_at<=%s GROUP BY event_type", $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out = array(
			'requests'      => 0,
			'portal_opens'  => 0,
			'uploads'       => 0,
			'upload_vendors' => 0,
			'accepted'      => 0,
			'failed'        => 0,
			'skipped'       => 0,
			'deferred'      => 0,
			'auto_accepted' => 0,
		);
		foreach ( $events as $event ) {
			if ( 'request_sent' === $event->event_type ) {
				$out['requests'] += (int) $event->total;
			} elseif ( 'portal_open' === $event->event_type ) {
				$out['portal_opens'] += (int) $event->total;
			} elseif ( 'upload_submitted' === $event->event_type ) {
				$out['uploads']       += (int) $event->total;
				$out['upload_vendors'] = (int) $event->vendors;
			}
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status,kind,COUNT(*) AS total FROM $messages WHERE created_at>=%s AND created_at<=%s GROUP BY status,kind", $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as $row ) {
			if ( isset( $out[ $row->status ] ) ) {
				$out[ $row->status ] += (int) $row->total;
			}
			if ( 'accepted' === $row->status && 'automatic' === $row->kind ) {
				$out['auto_accepted'] += (int) $row->total;
			}
		}
		$out['upload_rate'] = $out['requests'] ? round( 100 * $out['uploads'] / $out['requests'], 1 ) : 0;
		return $out;
	}
}
