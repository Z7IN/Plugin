<?php
/**
 * WordPress personal-data tools and explicit uninstall behavior.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Privacy
 */
class VCD_Privacy {

	private $repository;

	public function __construct( $repository ) {
		$this->repository = $repository;
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['vcd-vendor'] = array(
			'exporter_friendly_name' => __( 'Vendor Credential Desk records', 'vendor-credential-desk' ),
			'callback'               => array( $this, 'export_data' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['vcd-vendor'] = array(
			'eraser_friendly_name' => __( 'Vendor Credential Desk contact/activity data', 'vendor-credential-desk' ),
			'callback'             => array( $this, 'erase_data' ),
		);
		return $erasers;
	}

	/**
	 * Export vendor data by email.
	 *
	 * @param string $email Address.
	 * @param int    $page Page.
	 * @return array
	 */
	public function export_data( $email, $page = 1 ) {
		$vendors = $this->repository->find_vendors_by_email( $email );
		$items = array();
		foreach ( $vendors as $vendor ) {
			$data = array(
				'group_id'    => 'vcd-vendor',
				'group_label' => __( 'Vendor profile', 'vendor-credential-desk' ),
				'item_id'     => 'vcd-vendor-' . $vendor->id,
				'data'        => array(
					array( 'name' => __( 'Organization', 'vendor-credential-desk' ), 'value' => $vendor->name ),
					array( 'name' => __( 'Contact name', 'vendor-credential-desk' ), 'value' => $vendor->contact_name ),
					array( 'name' => __( 'Email', 'vendor-credential-desk' ), 'value' => $vendor->email ),
					array( 'name' => __( 'Phone', 'vendor-credential-desk' ), 'value' => $vendor->phone ),
					array( 'name' => __( 'Notes', 'vendor-credential-desk' ), 'value' => $vendor->notes ),
				),
			);
			$items[] = $data;
			foreach ( VCD_Activity::for_vendor( $vendor->id, 100 ) as $event ) {
				$items[] = array(
					'group_id' => 'vcd-activity',
					'group_label' => __( 'Portal activity', 'vendor-credential-desk' ),
					'item_id' => 'vcd-activity-' . $event->id,
					'data' => array(
						array( 'name' => __( 'Event', 'vendor-credential-desk' ), 'value' => $event->event_type ),
						array( 'name' => __( 'Time', 'vendor-credential-desk' ), 'value' => $event->created_at ),
					),
				);
			}
			$reminders = new VCD_Reminders( $this->repository );
			foreach ( $reminders->get_messages( array( 'vendor' => $vendor->id, 'per_page' => 100 ) ) as $message ) {
				$items[] = array(
					'group_id' => 'vcd-message',
					'group_label' => __( 'Message metadata', 'vendor-credential-desk' ),
					'item_id' => 'vcd-message-' . $message->id,
					'data' => array(
						array( 'name' => __( 'Date', 'vendor-credential-desk' ), 'value' => $message->created_at ),
						array( 'name' => __( 'Kind', 'vendor-credential-desk' ), 'value' => $message->kind ),
						array( 'name' => __( 'Status', 'vendor-credential-desk' ), 'value' => $message->status ),
						array( 'name' => __( 'Subject', 'vendor-credential-desk' ), 'value' => $message->subject ),
						array( 'name' => __( 'Audit body', 'vendor-credential-desk' ), 'value' => $message->body ),
					),
				);
			}
			foreach ( $this->repository->get_versions( $vendor->id ) as $version ) {
				$items[] = array(
					'group_id'    => 'vcd-credential',
					'group_label' => __( 'Credential metadata', 'vendor-credential-desk' ),
					'item_id'     => 'vcd-version-' . $version->id,
					'data'        => array(
						array( 'name' => __( 'Original filename', 'vendor-credential-desk' ), 'value' => $version->original_name ),
						array( 'name' => __( 'Carrier', 'vendor-credential-desk' ), 'value' => $version->carrier ),
						array( 'name' => __( 'Policy number', 'vendor-credential-desk' ), 'value' => $version->policy_number ),
						array( 'name' => __( 'Expiry date', 'vendor-credential-desk' ), 'value' => $version->expiry_date ),
						array( 'name' => __( 'Review reason', 'vendor-credential-desk' ), 'value' => $version->review_reason ),
					),
				);
			}
		}
		return array( 'data' => $items, 'done' => true );
	}

	/**
	 * Anonymize contact data unless retention is locked. Credential history is
	 * retained by default because deletion could destroy audit evidence.
	 *
	 * @param string $email Address.
	 * @param int    $page Page.
	 * @return array
	 */
	public function erase_data( $email, $page = 1 ) {
		global $wpdb;
		$vendors = $this->repository->find_vendors_by_email( $email );
		$removed = false;
		$retained = false;
		foreach ( $vendors as $vendor ) {
		if ( $vendor && ! $vendor->retention_locked && ! vcd_settings()['retention_locked'] ) {
			$wpdb->update(
				vcd_table( 'vendors' ),
				array(
					'name'         => 'Erased vendor ' . $vendor->id,
					'contact_name' => '',
					'email'        => 'erased-vendor-' . $vendor->id . '@invalid.local',
					'phone'        => '',
					'notes'        => '',
					'external_ref' => '',
					'updated_at'   => vcd_now(),
				),
				array( 'id' => $vendor->id ),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			$wpdb->delete( vcd_table( 'tokens' ), array( 'vendor_id' => $vendor->id ), array( '%d' ) );
			$wpdb->delete( vcd_table( 'activity' ), array( 'vendor_id' => $vendor->id ), array( '%d' ) );
			$wpdb->update( vcd_table( 'messages' ), array( 'recipient' => '', 'body' => '', 'subject' => __( 'Erased personal data', 'vendor-credential-desk' ), 'error_message' => '' ), array( 'vendor_id' => $vendor->id ), array( '%s', '%s', '%s', '%s' ), array( '%d' ) );
			$removed = true;
		} elseif ( $vendor ) {
			$retained = true;
		}
		}
		return array( 'items_removed' => $removed, 'items_retained' => $retained, 'messages' => array(), 'done' => true );
	}
}
