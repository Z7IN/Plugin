<?php
/**
 * WordPress administration interface and action controller.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Admin
 */
class VCD_Admin {

	private $repository;
	private $files;
	private $tokens;
	private $reminders;
	private $queue;
	private $csv;
	private $notice = null;

	public function __construct( $repository ) {
		$this->repository = $repository;
		$this->files      = new VCD_Files();
		$this->tokens     = new VCD_Tokens();
		$this->reminders  = new VCD_Reminders( $repository );
		$this->queue      = new VCD_Queue( $repository );
		$this->csv        = new VCD_CSV( $repository );

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Register menu pages.
	 *
	 * @return void
	 */
	public function menu() {
		$cap = 'vcd_view';
		add_menu_page( __( 'Vendor Credentials', 'vendor-credential-desk' ), __( 'Credentials', 'vendor-credential-desk' ), $cap, 'vcd-dashboard', array( $this, 'render_dashboard' ), 'dashicons-clipboard', 56 );
		add_submenu_page( 'vcd-dashboard', __( 'Exception Queue', 'vendor-credential-desk' ), __( 'Exceptions', 'vendor-credential-desk' ), $cap, 'vcd-exceptions', array( $this, 'render_exceptions' ) );
		add_submenu_page( 'vcd-dashboard', __( 'Vendors', 'vendor-credential-desk' ), __( 'Vendors', 'vendor-credential-desk' ), $cap, 'vcd-vendors', array( $this, 'render_vendors' ) );
		add_submenu_page( 'vcd-dashboard', __( 'Credential Types & Profiles', 'vendor-credential-desk' ), __( 'Requirements', 'vendor-credential-desk' ), 'vcd_manage', 'vcd-requirements', array( $this, 'render_requirements' ) );
		add_submenu_page( 'vcd-dashboard', __( 'Message Log', 'vendor-credential-desk' ), __( 'Message Log', 'vendor-credential-desk' ), $cap, 'vcd-messages', array( $this, 'render_messages' ) );
		add_submenu_page( 'vcd-dashboard', __( 'Import & Export', 'vendor-credential-desk' ), __( 'Import / Export', 'vendor-credential-desk' ), 'vcd_manage', 'vcd-data', array( $this, 'render_data' ) );
		add_submenu_page( 'vcd-dashboard', __( 'Settings', 'vendor-credential-desk' ), __( 'Settings', 'vendor-credential-desk' ), 'vcd_settings', 'vcd-settings', array( $this, 'render_settings' ) );
	}

	/**
	 * Enqueue only plugin screens.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( false === strpos( $hook, 'vcd-' ) ) {
			return;
		}
		wp_enqueue_style( 'vcd-admin', VCD_PLUGIN_URL . 'assets/admin.css', array(), VCD_VERSION );
		wp_enqueue_script( 'vcd-admin', VCD_PLUGIN_URL . 'assets/admin.js', array(), VCD_VERSION, true );
	}

	/**
	 * Verify a POST action.
	 *
	 * @param string $action Nonce action.
	 * @param string $cap Capability.
	 * @return void
	 */
	private function verify_post( $action, $cap = 'vcd_manage' ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'vendor-credential-desk' ), 403 );
		}
		check_admin_referer( $action, 'vcd_nonce' );
	}

	/**
	 * Handle all POST actions and downloads before output.
	 *
	 * @return void
	 */
	public function handle_actions() {
		if ( ! isset( $_REQUEST['vcd_action'] ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_REQUEST['vcd_action'] ) );

		if ( 'download' === $action ) {
			$this->download_file();
			return;
		}
		if ( 'export_current' === $action || 'export_audit' === $action || 'download_template' === $action ) {
			$this->verify_post( $action, 'vcd_manage' );
			$this->csv->handle_export( $action );
			return;
		}

		$cap = 'save_settings' === $action ? 'vcd_settings' : 'vcd_manage';
		$this->verify_post( $action, $cap );
		if ( 'save_settings' === $action && ! current_user_can( 'manage_vendor_credentials' ) ) {
			wp_die( esc_html__( 'You do not have permission to change retention or delivery settings.', 'vendor-credential-desk' ), 403 );
		}

		switch ( $action ) {
			case 'save_vendor':
				$this->save_vendor();
				break;
			case 'archive_vendor':
				$this->set_vendor_status( 'archived' );
				break;
			case 'restore_vendor':
				$this->set_vendor_status( 'active' );
				break;
			case 'toggle_pause':
				$this->toggle_pause();
				break;
			case 'revoke_portal':
				$this->revoke_portal();
				break;
			case 'save_type':
				$this->save_type();
				break;
			case 'save_profile':
				$this->save_profile();
				break;
			case 'add_record':
				$this->add_record();
				break;
			case 'review_version':
				$this->review_version();
				break;
			case 'send_request':
				$this->send_request();
				break;
			case 'retry_message':
				$this->retry_message();
				break;
			case 'run_reminders':
				$result = $this->reminders->process_scheduled( true );
				$this->redirect( 'vcd-messages', array( 'vcd_notice' => 'scan_complete', 'summary' => isset( $result['accepted'] ) ? (int) $result['accepted'] : 0 ) );
				break;
			case 'save_settings':
				$this->save_settings();
				break;
			case 'test_email':
				$result = ( new VCD_Mailer() )->send( get_option( 'admin_email' ), __( 'Vendor Credential Desk test email', 'vendor-credential-desk' ), __( 'If WordPress accepted this message, your mail transport reached the handoff stage. Check actual delivery in your mail provider or SMTP logs.', 'vendor-credential-desk' ) );
				$this->redirect( 'vcd-settings', array( 'vcd_notice' => is_wp_error( $result ) ? 'mail_failed' : 'mail_accepted' ) );
				break;
			case 'preview_import':
				$this->preview_import();
				break;
			case 'confirm_import':
				$this->confirm_import();
				break;
		}
	}

	/**
	 * Save vendor and redirect.
	 *
	 * @return void
	 */
	private function save_vendor() {
		$id = isset( $_POST['vendor_id'] ) ? (int) $_POST['vendor_id'] : 0;
		$existing = $id ? $this->repository->get_vendor( $id ) : null;
		$requested_hold = empty( $_POST['retention_locked'] ) ? 0 : 1;
		$current_hold = $existing ? (int) $existing->retention_locked : 0;
		if ( $requested_hold !== $current_hold && ! current_user_can( 'manage_vendor_credentials' ) ) {
			wp_die( esc_html__( 'Changing a legal or operational retention hold requires the sensitive-data permission.', 'vendor-credential-desk' ), 403 );
		}
		$vendor_data = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- repository sanitizes each field.
		$vendor_data['vcd_full_vendor_form'] = 1;
		$result = $this->repository->save_vendor( $vendor_data, $id );
		if ( is_wp_error( $result ) ) {
			$this->redirect( 'vcd-vendors', array( 'vcd_notice' => 'error', 'message' => rawurlencode( $result->get_error_message() ), 'vendor_id' => $id ) );
		}
		$this->redirect( 'vcd-vendors', array( 'page' => 'vcd-vendors', 'action' => 'edit', 'vendor' => $result, 'vcd_notice' => 'vendor_saved' ) );
	}

	/**
	 * Archive/restore.
	 *
	 * @param string $status Status.
	 * @return void
	 */
	private function set_vendor_status( $status ) {
		$id = isset( $_POST['vendor_id'] ) ? (int) $_POST['vendor_id'] : 0;
		$this->repository->set_vendor_status( $id, $status );
		$this->redirect( 'vcd-vendors', array( 'vcd_notice' => 'vendor_updated' ) );
	}

	/**
	 * Pause/resume reminders.
	 *
	 * @return void
	 */
	private function toggle_pause() {
		$vendor = $this->vendor_from_post();
		global $wpdb;
		$paused = $vendor->reminders_paused ? 0 : 1;
		$wpdb->update( vcd_table( 'vendors' ), array( 'reminders_paused' => $paused ), array( 'id' => $vendor->id ), array( '%d' ), array( '%d' ) );
		$this->redirect_vendor( $vendor->id, 'reminder_updated' );
	}

	/**
	 * Revoke portal tokens.
	 *
	 * @return void
	 */
	private function revoke_portal() {
		$vendor = $this->vendor_from_post();
		$this->tokens->revoke( $vendor->id );
		$this->redirect_vendor( $vendor->id, 'portal_revoked' );
	}

	/**
	 * Save credential type.
	 *
	 * @return void
	 */
	private function save_type() {
		$id = isset( $_POST['type_id'] ) ? (int) $_POST['type_id'] : 0;
		$result = $this->repository->save_type( wp_unslash( $_POST ), $id ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$notice = is_wp_error( $result ) ? 'error' : 'type_saved';
		$args = array( 'vcd_notice' => $notice );
		if ( is_wp_error( $result ) ) {
			$args['message'] = rawurlencode( $result->get_error_message() );
		}
		$this->redirect( 'vcd-requirements', $args );
	}

	/**
	 * Save profile.
	 *
	 * @return void
	 */
	private function save_profile() {
		$id = isset( $_POST['profile_id'] ) ? (int) $_POST['profile_id'] : 0;
		$result = $this->repository->save_profile( wp_unslash( $_POST ), $id ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$notice = is_wp_error( $result ) ? 'error' : 'profile_saved';
		$args = array( 'vcd_notice' => $notice );
		if ( is_wp_error( $result ) ) {
			$args['message'] = rawurlencode( $result->get_error_message() );
		}
		$this->redirect( 'vcd-requirements', $args );
	}

	/**
	 * Add an admin/offline record or upload.
	 *
	 * @return void
	 */
	private function add_record() {
		$vendor  = $this->vendor_from_post();
		$type_id = isset( $_POST['type_id'] ) ? (int) $_POST['type_id'] : 0;
		$type    = $this->repository->get_type( $type_id );
		$allowed_type = false;
		foreach ( $this->repository->get_requirements( $vendor->id, $vendor->profile_id ) as $requirement ) {
			if ( $type && (int) $requirement->type_id === $type_id ) {
				$allowed_type = true;
				break;
			}
		}
		if ( ! $allowed_type ) {
			$this->redirect_vendor( $vendor->id, 'error', __( 'Choose an active credential type assigned to this vendor’s profile.', 'vendor-credential-desk' ) );
		}
		$data = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$data['submitted_by'] = 'admin';
		$data['actor_id']     = get_current_user_id();
		if ( ! empty( $_FILES['credential_file']['name'] ) ) {
			$stored = $this->files->store_upload( $_FILES['credential_file'], $vendor->id ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( is_wp_error( $stored ) ) {
				$this->redirect_vendor( $vendor->id, 'error', $stored->get_error_message() );
			}
			$data = array_merge( $data, $stored );
		}
		$data['status'] = 'pending';
		$result = $this->repository->add_version( $vendor->id, $type_id, $data );
		$notice = is_wp_error( $result ) ? 'error' : 'record_added';
		$message = is_wp_error( $result ) ? $result->get_error_message() : '';
		$this->redirect_vendor( $vendor->id, $notice, $message );
	}

	/**
	 * Review a version.
	 *
	 * @return void
	 */
	private function review_version() {
		$vendor = $this->vendor_from_post();
		$version_id = isset( $_POST['version_id'] ) ? (int) $_POST['version_id'] : 0;
		$version = $this->repository->get_version( $version_id );
		if ( ! $version || (int) $version->vendor_id !== (int) $vendor->id ) {
			wp_die( esc_html__( 'Credential version does not belong to this vendor.', 'vendor-credential-desk' ), 403 );
		}
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$reason   = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';
		$result = $this->repository->review_version( $version_id, $decision, $reason, get_current_user_id() );
		$this->redirect_vendor( $vendor->id, is_wp_error( $result ) ? 'error' : 'review_saved', is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * Send a request to a vendor.
	 *
	 * @return void
	 */
	private function send_request() {
		$vendor = $this->vendor_from_post();
		$selected = isset( $_POST['type_ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['type_ids'] ) ) : array();
		$requirements = array();
		foreach ( $this->repository->get_requirements( $vendor->id, $vendor->profile_id ) as $requirement ) {
			if ( ! $selected || in_array( (int) $requirement->type_id, $selected, true ) ) {
				$evaluation = VCD_Status::evaluate_requirement( $requirement, vcd_settings() );
				if ( VCD_Status::is_requestable( $evaluation['status'] ) ) {
					$requirements[] = $requirement;
				}
			}
		}
		$last_message = $this->reminders->last_vendor_message( $vendor->id );
		if ( $last_message && empty( $_POST['confirm_short_interval'] ) ) {
			$last_date = DateTime::createFromFormat( 'Y-m-d H:i:s', $last_message->created_at, wp_timezone() );
			$last_timestamp = $last_date ? $last_date->getTimestamp() : 0;
			$minimum_days = max( 1, (int) vcd_settings()['min_interval_days'] );
			if ( $last_timestamp && ( time() - $last_timestamp ) < $minimum_days * DAY_IN_SECONDS ) {
				$this->redirect_vendor( $vendor->id, 'error', __( 'A request was sent recently. Confirm the short-interval resend checkbox and submit again to avoid duplicate vendor emails.', 'vendor-credential-desk' ) );
			}
		}
		$intro = isset( $_POST['intro'] ) ? sanitize_textarea_field( wp_unslash( $_POST['intro'] ) ) : '';
		$result = $this->reminders->send_manual( $vendor, $requirements, get_current_user_id(), $intro );
		if ( is_wp_error( $result ) && $result->get_error_data() && isset( $result->get_error_data()['message_id'] ) ) {
			$this->redirect( 'vcd-messages', array( 'vcd_notice' => 'mail_failed' ) );
		}
		$this->redirect_vendor( $vendor->id, is_wp_error( $result ) ? 'error' : 'request_sent', is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * Retry failed message.
	 *
	 * @return void
	 */
	private function retry_message() {
		$id = isset( $_POST['message_id'] ) ? (int) $_POST['message_id'] : 0;
		$result = $this->reminders->retry_message( $id, get_current_user_id() );
		$this->redirect( 'vcd-messages', array( 'vcd_notice' => is_wp_error( $result ) ? 'error' : 'retried', 'message' => is_wp_error( $result ) ? rawurlencode( $result->get_error_message() ) : '' ) );
	}

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	private function save_settings() {
		$offsets = isset( $_POST['reminder_offsets'] ) ? sanitize_text_field( wp_unslash( $_POST['reminder_offsets'] ) ) : '';
		$offset_values = array_values( array_unique( array_filter( array_map( 'intval', array_map( 'trim', explode( ',', $offsets ) ) ) ) ) );
		sort( $offset_values );
		$values = array(
			'expiring_days'       => isset( $_POST['expiring_days'] ) ? max( 1, min( 365, (int) $_POST['expiring_days'] ) ) : 30,
			'critical_days'       => isset( $_POST['critical_days'] ) ? max( 0, min( 90, (int) $_POST['critical_days'] ) ) : 7,
			'reminder_offsets'    => $offset_values ? $offset_values : array( 30, 14, 7 ),
			'followup_days'       => isset( $_POST['followup_days'] ) ? max( 7, min( 365, (int) $_POST['followup_days'] ) ) : 14,
			'min_interval_days'    => isset( $_POST['min_interval_days'] ) ? max( 1, min( 90, (int) $_POST['min_interval_days'] ) ) : 7,
			'max_auto_messages'   => isset( $_POST['max_auto_messages'] ) ? max( 1, min( 20, (int) $_POST['max_auto_messages'] ) ) : 4,
			'message_window_days' => isset( $_POST['message_window_days'] ) ? max( 7, min( 365, (int) $_POST['message_window_days'] ) ) : 30,
			'batch_size'          => isset( $_POST['batch_size'] ) ? max( 10, min( 500, (int) $_POST['batch_size'] ) ) : 100,
			'max_upload_mb'       => isset( $_POST['max_upload_mb'] ) ? max( 1, min( 50, (int) $_POST['max_upload_mb'] ) ) : 10,
			'from_name'           => isset( $_POST['from_name'] ) ? sanitize_text_field( wp_unslash( $_POST['from_name'] ) ) : get_bloginfo( 'name' ),
			'from_email'          => isset( $_POST['from_email'] ) && is_email( sanitize_email( wp_unslash( $_POST['from_email'] ) ) ) ? sanitize_email( wp_unslash( $_POST['from_email'] ) ) : get_option( 'admin_email' ),
			'delete_on_uninstall' => empty( $_POST['delete_on_uninstall'] ) ? 0 : 1,
			'retention_locked'    => empty( $_POST['retention_locked'] ) ? 0 : 1,
			'has_completed_setup' => 1,
		);
		vcd_update_settings( $values );
		$this->redirect( 'vcd-settings', array( 'vcd_notice' => 'settings_saved' ) );
	}

	/**
	 * Handle CSV preview by storing only a transient, never database records.
	 *
	 * @return void
	 */
	private function preview_import() {
		if ( empty( $_FILES['csv_file']['tmp_name'] ) ) {
			$this->redirect( 'vcd-data', array( 'vcd_notice' => 'error', 'message' => rawurlencode( __( 'Choose a CSV file.', 'vendor-credential-desk' ) ) ) );
		}
		$mode = isset( $_POST['import_mode'] ) && 'update' === $_POST['import_mode'] ? 'update' : 'create';
		$preview = $this->csv->preview( $_FILES['csv_file'], $mode ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( is_wp_error( $preview ) ) {
			$this->redirect( 'vcd-data', array( 'vcd_notice' => 'error', 'message' => rawurlencode( $preview->get_error_message() ) ) );
		}
		set_transient( 'vcd_import_' . get_current_user_id(), $preview, HOUR_IN_SECONDS );
		$this->redirect( 'vcd-data', array( 'vcd_notice' => 'import_preview', 'import' => 'ready' ) );
	}

	/**
	 * Confirm a previously previewed import.
	 *
	 * @return void
	 */
	private function confirm_import() {
		$preview = get_transient( 'vcd_import_' . get_current_user_id() );
		if ( ! is_array( $preview ) || empty( $preview['rows'] ) ) {
			$this->redirect( 'vcd-data', array( 'vcd_notice' => 'error', 'message' => rawurlencode( __( 'The import preview expired. Upload the CSV again.', 'vendor-credential-desk' ) ) ) );
		}
		$result = $this->csv->import( $preview );
		delete_transient( 'vcd_import_' . get_current_user_id() );
		$this->redirect( 'vcd-data', array( 'vcd_notice' => 'import_complete', 'created' => $result['created'], 'updated' => $result['updated'], 'credentials' => $result['credentials'], 'errors' => $result['errors'] ) );
	}

	/**
	 * Stream authorized file.
	 *
	 * @return void
	 */
	private function download_file() {
		if ( ! current_user_can( 'vcd_manage' ) ) {
			wp_die( esc_html__( 'You do not have permission to download this file.', 'vendor-credential-desk' ), 403 );
		}
		check_admin_referer( 'vcd_download', 'vcd_nonce' );
		$version_id = isset( $_GET['version'] ) ? (int) $_GET['version'] : 0;
		$version = $this->repository->get_version( $version_id );
		if ( ! $version || ! $version->file_key ) {
			wp_die( esc_html__( 'File not found.', 'vendor-credential-desk' ), 404 );
		}
		$this->files->stream( $version );
	}

	/**
	 * Vendor from POST with authorization.
	 *
	 * @return object
	 */
	private function vendor_from_post() {
		$id = isset( $_POST['vendor_id'] ) ? (int) $_POST['vendor_id'] : 0;
		$vendor = $this->repository->get_vendor( $id );
		if ( ! $vendor ) {
			wp_die( esc_html__( 'Vendor not found.', 'vendor-credential-desk' ), 404 );
		}
		return $vendor;
	}

	/**
	 * Redirect to an admin page safely.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Arguments.
	 * @return void
	 */
	private function redirect( $page, $args = array() ) {
		$args['page'] = $page;
		$args['vcd_notice'] = isset( $args['vcd_notice'] ) ? $args['vcd_notice'] : '';
		$url = add_query_arg( array_filter( $args, 'strlen' ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Redirect to vendor detail.
	 *
	 * @param int    $id Vendor.
	 * @param string $notice Notice.
	 * @param string $message Message.
	 * @return void
	 */
	private function redirect_vendor( $id, $notice, $message = '' ) {
		$args = array( 'action' => 'edit', 'vendor' => $id, 'vcd_notice' => $notice );
		if ( $message ) {
			$args['message'] = rawurlencode( $message );
		}
		$this->redirect( 'vcd-vendors', $args );
	}

	/**
	 * Gate every registered admin page, including direct callback invocation.
	 *
	 * @param string $capability Required capability.
	 * @return void
	 */
	private function require_page_cap( $capability = 'vcd_view' ) {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'vendor-credential-desk' ), 403 );
		}
	}

	/**
	 * Render admin notice.
	 *
	 * @return void
	 */
	private function render_notice() {
		if ( empty( $_GET['vcd_notice'] ) ) {
			return;
		}
		$notice = sanitize_key( wp_unslash( $_GET['vcd_notice'] ) );
		$map = array(
			'vendor_saved'     => array( 'success', __( 'Vendor saved.', 'vendor-credential-desk' ) ),
			'vendor_updated'   => array( 'success', __( 'Vendor status updated. Credential history and files were preserved.', 'vendor-credential-desk' ) ),
			'reminder_updated' => array( 'success', __( 'Automatic reminder setting updated.', 'vendor-credential-desk' ) ),
			'portal_revoked'   => array( 'success', __( 'All existing portal links for this vendor were revoked.', 'vendor-credential-desk' ) ),
			'type_saved'       => array( 'success', __( 'Credential type saved.', 'vendor-credential-desk' ) ),
			'profile_saved'    => array( 'success', __( 'Requirement profile and ordering saved.', 'vendor-credential-desk' ) ),
			'record_added'     => array( 'success', __( 'New credential version added as pending review.', 'vendor-credential-desk' ) ),
			'review_saved'     => array( 'success', __( 'Review decision recorded in the version history.', 'vendor-credential-desk' ) ),
			'request_sent'     => array( 'success', __( 'Document request accepted by WordPress mail. Check the message log for failures; acceptance is not delivery confirmation.', 'vendor-credential-desk' ) ),
			'mail_failed'      => array( 'error', __( 'WordPress did not accept the email. Check SMTP and retry from the message log.', 'vendor-credential-desk' ) ),
			'settings_saved'   => array( 'success', __( 'Settings saved.', 'vendor-credential-desk' ) ),
			'mail_accepted'    => array( 'success', __( 'WordPress accepted the test email. Actual delivery must be confirmed with your SMTP/mail provider.', 'vendor-credential-desk' ) ),
			'retried'          => array( 'success', __( 'The failed message was retried and accepted by WordPress.', 'vendor-credential-desk' ) ),
			'scan_complete'    => array( 'success', sprintf( __( 'Reminder scan complete. Accepted digests: %d.', 'vendor-credential-desk' ), isset( $_GET['summary'] ) ? (int) $_GET['summary'] : 0 ) ),
			'import_complete'  => array( 'success', sprintf( __( 'Import complete: %1$d created, %2$d updated, %3$d credential rows, %4$d errors.', 'vendor-credential-desk' ), isset( $_GET['created'] ) ? (int) $_GET['created'] : 0, isset( $_GET['updated'] ) ? (int) $_GET['updated'] : 0, isset( $_GET['credentials'] ) ? (int) $_GET['credentials'] : 0, isset( $_GET['errors'] ) ? (int) $_GET['errors'] : 0 ) ),
			'error'            => array( 'error', isset( $_GET['message'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['message'] ) ) ) : __( 'The action could not be completed.', 'vendor-credential-desk' ) ),
		);
		if ( isset( $map[ $notice ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $map[ $notice ][0] ), esc_html( $map[ $notice ][1] ) );
		}
	}

	/**
	 * Render dashboard.
	 *
	 * @return void
	 */
	public function render_dashboard() {
		$this->require_page_cap();
		$this->render_notice();
		$settings = vcd_settings();
		$counts = $this->queue->reason_counts( array( 'status' => 'active' ) );
		$metric_from = new DateTime( '30 days ago', wp_timezone() );
		$metrics = VCD_Activity::metrics( $metric_from->format( 'Y-m-d H:i:s' ), vcd_now() );
		$recent = $this->queue->rows( array( 'status' => 'active' ) );
		$recent = array_filter( $recent, array( 'VCD_Admin', 'is_exception' ) );
		$recent = array_slice( $recent, 0, 12 );
		include VCD_PLUGIN_DIR . 'templates/admin-dashboard.php';
	}

	/**
	 * Whether row is an exception.
	 *
	 * @param object $row Row.
	 * @return bool
	 */
	public static function is_exception( $row ) {
		return 'valid' !== $row->status;
	}

	/**
	 * Render vendors or edit screen.
	 *
	 * @return void
	 */
	public function render_vendors() {
		$this->require_page_cap();
		$this->render_notice();
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'edit' === $action || 'new' === $action ) {
			$id = isset( $_GET['vendor'] ) ? (int) $_GET['vendor'] : 0;
			$vendor = $id ? $this->repository->get_vendor( $id ) : null;
			if ( $id && ! $vendor ) {
				wp_die( esc_html__( 'Vendor not found.', 'vendor-credential-desk' ), 404 );
			}
			$profiles = $this->repository->get_profiles();
			$requirements = $vendor ? $this->repository->get_requirements( $vendor->id, $vendor->profile_id ) : array();
			$settings = vcd_settings();
			$versions = $vendor ? $this->repository->get_versions( $vendor->id ) : array();
			$events = $vendor ? $this->repository->get_review_events( $vendor->id ) : array();
			$activity = $vendor ? VCD_Activity::for_vendor( $vendor->id, 50 ) : array();
			$reminders = $this->reminders;
			$repository = $this->repository;
			include VCD_PLUGIN_DIR . 'templates/admin-vendor-edit.php';
			return;
		}

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$status = isset( $_GET['vstatus'] ) ? sanitize_key( wp_unslash( $_GET['vstatus'] ) ) : 'active';
		$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$args = array( 'search' => $search, 'status' => $status, 'page' => $paged, 'per_page' => 30 );
		$vendors = $this->repository->get_vendors( $args );
		$total = $this->repository->count_vendors( $args );
		$profiles = $this->repository->get_profiles();
		$queue = $this->queue;
		$repository = $this->repository;
		include VCD_PLUGIN_DIR . 'templates/admin-vendors.php';
	}

	/**
	 * Render exception queue.
	 *
	 * @return void
	 */
	public function render_exceptions() {
		$this->require_page_cap();
		$this->render_notice();
		$filters = array(
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'profile' => isset( $_GET['profile'] ) ? (int) $_GET['profile'] : 0,
			'type' => isset( $_GET['type'] ) ? (int) $_GET['type'] : 0,
			'owner' => isset( $_GET['owner'] ) ? (int) $_GET['owner'] : 0,
			'review' => isset( $_GET['review'] ) ? sanitize_key( wp_unslash( $_GET['review'] ) ) : '',
			'reason' => isset( $_GET['reason'] ) ? sanitize_key( wp_unslash( $_GET['reason'] ) ) : '',
			'expiry_from' => isset( $_GET['expiry_from'] ) ? sanitize_text_field( wp_unslash( $_GET['expiry_from'] ) ) : '',
			'expiry_to' => isset( $_GET['expiry_to'] ) ? sanitize_text_field( wp_unslash( $_GET['expiry_to'] ) ) : '',
		);
		$all_rows = $this->queue->rows( $filters );
		$total_rows = count( $all_rows );
		$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$per_page = 50;
		$rows = array_slice( $all_rows, ( $paged - 1 ) * $per_page, $per_page );
		$total_pages = (int) ceil( $total_rows / $per_page );
		$profiles = $this->repository->get_profiles();
		$types = $this->repository->get_types();
		$owners = get_users( array( 'capability' => 'vcd_manage', 'number' => 100 ) );
		include VCD_PLUGIN_DIR . 'templates/admin-exceptions.php';
	}

	/**
	 * Render requirement types and profiles.
	 *
	 * @return void
	 */
	public function render_requirements() {
		$this->require_page_cap( 'vcd_manage' );
		$this->render_notice();
		$types = $this->repository->get_types();
		$profiles = $this->repository->get_profiles();
		$repository = $this->repository;
		include VCD_PLUGIN_DIR . 'templates/admin-requirements.php';
	}

	/**
	 * Render message log.
	 *
	 * @return void
	 */
	public function render_messages() {
		$this->require_page_cap();
		$this->render_notice();
		$status = isset( $_GET['mstatus'] ) ? sanitize_key( wp_unslash( $_GET['mstatus'] ) ) : '';
		$vendor_filter = isset( $_GET['vendor'] ) ? (int) $_GET['vendor'] : 0;
		$messages = $this->reminders->get_messages( array( 'status' => $status, 'vendor' => $vendor_filter, 'per_page' => 100 ) );
		$vendors = $this->repository->get_vendors( array( 'status' => 'all', 'per_page' => 500 ) );
		$repository = $this->repository;
		include VCD_PLUGIN_DIR . 'templates/admin-messages.php';
	}

	/**
	 * Render import/export.
	 *
	 * @return void
	 */
	public function render_data() {
		$this->require_page_cap( 'vcd_manage' );
		$this->render_notice();
		$preview = get_transient( 'vcd_import_' . get_current_user_id() );
		include VCD_PLUGIN_DIR . 'templates/admin-data.php';
	}

	/**
	 * Render settings.
	 *
	 * @return void
	 */
	public function render_settings() {
		$this->require_page_cap( 'vcd_settings' );
		$this->render_notice();
		$settings = vcd_settings();
		$cron_next = wp_next_scheduled( 'vcd_daily_reminders' );
		include VCD_PLUGIN_DIR . 'templates/admin-settings.php';
	}
}
