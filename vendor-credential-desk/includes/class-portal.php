<?php
/**
 * Account-free vendor portal.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Portal
 */
class VCD_Portal {

	private $repository;
	private $tokens;
	private $files;

	public function __construct( $repository ) {
		$this->repository = $repository;
		$this->tokens     = new VCD_Tokens();
		$this->files      = new VCD_Files();
		add_action( 'template_redirect', array( $this, 'route' ), 0 );
	}

	/**
	 * Route portal pages, POST uploads, and downloads.
	 *
	 * @return void
	 */
	public function route() {
		if ( isset( $_GET['vcd_download'] ) ) {
			$this->download();
			return;
		}
		if ( ! isset( $_GET['vcd_portal'] ) && ! isset( $_POST['vcd_portal_token'] ) ) {
			return;
		}

		$raw = isset( $_POST['vcd_portal_token'] ) ? sanitize_text_field( wp_unslash( $_POST['vcd_portal_token'] ) ) : sanitize_text_field( wp_unslash( $_GET['vcd_portal'] ) );
		$vendor = $this->tokens->resolve( $raw, true );
		if ( ! $vendor ) {
			$this->deny();
		}

		if ( isset( $_POST['vcd_portal_action'] ) && 'upload' === $_POST['vcd_portal_action'] ) {
			$this->handle_upload( $vendor, $raw );
			return;
		}

		VCD_Activity::record( $vendor->id, 'portal_open', array( 'token_id' => isset( $vendor->token_id ) ? (int) $vendor->token_id : 0 ) );
		$this->render( $vendor, $raw );
	}

	/**
	 * Handle vendor upload.
	 *
	 * @param object $vendor Vendor.
	 * @param string $raw Raw token for nonce action.
	 * @return void
	 */
	private function handle_upload( $vendor, $raw ) {
		if ( ! isset( $_POST['vcd_portal_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vcd_portal_nonce'] ) ), 'vcd_portal_upload_' . $vendor->id ) ) {
			$this->deny();
		}
		$type_id = isset( $_POST['type_id'] ) ? (int) $_POST['type_id'] : 0;
		$requirements = $this->repository->get_requirements( $vendor->id, $vendor->profile_id );
		$allowed = false;
		foreach ( $requirements as $requirement ) {
			if ( (int) $requirement->type_id === $type_id ) {
				$allowed = true;
				break;
			}
		}
		if ( ! $allowed ) {
			$this->deny();
		}
		if ( empty( $_FILES['credential_file'] ) ) {
			$this->render( $vendor, $raw, __( 'Choose a file before submitting.', 'vendor-credential-desk' ), 'error' );
			return;
		}
		$stored = $this->files->store_upload( $_FILES['credential_file'], $vendor->id ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( is_wp_error( $stored ) ) {
			$this->render( $vendor, $raw, $stored->get_error_message(), 'error' );
			return;
		}
		$version = $this->repository->add_version(
			$vendor->id,
			$type_id,
			array_merge(
				$stored,
				array(
					'status'       => 'pending',
					'submitted_by' => 'vendor',
					'actor_id'     => 0,
				)
			)
		);
		if ( is_wp_error( $version ) ) {
			$this->render( $vendor, $raw, $version->get_error_message(), 'error' );
			return;
		}
		VCD_Activity::record( $vendor->id, 'upload_submitted', array( 'version_id' => (int) $version, 'type_id' => $type_id ) );
		$url = add_query_arg( array( 'vcd_portal' => $raw, 'uploaded' => '1' ), home_url( '/' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Download own version.
	 *
	 * @return void
	 */
	private function download() {
		$raw = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$vendor = $this->tokens->resolve( $raw, false );
		$version_id = isset( $_GET['version'] ) ? (int) $_GET['version'] : 0;
		$version = $this->repository->get_version( $version_id );
		if ( ! $vendor || ! $version || (int) $version->vendor_id !== (int) $vendor->id || ! $version->file_key ) {
			$this->deny();
		}
		$this->files->stream( $version );
	}

	/**
	 * Render portal using a minimal standalone document to avoid theme leakage.
	 *
	 * @param object $vendor Vendor.
	 * @param string $raw Raw token.
	 * @param string $message Message.
	 * @param string $message_type success|error.
	 * @return void
	 */
	private function render( $vendor, $raw, $message = '', $message_type = 'success' ) {
		$requirements = $this->repository->get_requirements( $vendor->id, $vendor->profile_id );
		$settings = vcd_settings();
		foreach ( $requirements as $requirement ) {
			$evaluation = VCD_Status::evaluate_requirement( $requirement, $settings );
			$requirement->status = $evaluation['status'];
			$requirement->status_label = $evaluation['label'];
		}
		$uploaded = isset( $_GET['uploaded'] ) ? sanitize_key( wp_unslash( $_GET['uploaded'] ) ) : '';
		if ( '1' === $uploaded && ! $message ) {
			$message = __( 'Document submitted for review. It is not yet approved; the site team will contact you if a correction is needed.', 'vendor-credential-desk' );
			$message_type = 'success';
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$upload_url = home_url( '/' );
		$nonce = wp_create_nonce( 'vcd_portal_upload_' . $vendor->id );
		$max_mb = (int) $settings['max_upload_mb'];
		include VCD_PLUGIN_DIR . 'templates/portal.php';
		exit;
	}

	/**
	 * Generic denial without revealing vendor information.
	 *
	 * @return void
	 */
	private function deny() {
		status_header( 403 );
		nocache_headers();
		?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php esc_html_e( 'Link unavailable', 'vendor-credential-desk' ); ?></title><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet ?></head><body style="font-family:sans-serif;max-width:640px;margin:10vh auto;padding:24px;line-height:1.5;color:#172033"><h1><?php esc_html_e( 'This secure upload link is unavailable', 'vendor-credential-desk' ); ?></h1><p><?php esc_html_e( 'It may have expired, been revoked, or been copied incorrectly. Contact the organization that requested your documents and ask for a new link.', 'vendor-credential-desk' ); ?></p></body></html><?php
		exit;
	}
}
