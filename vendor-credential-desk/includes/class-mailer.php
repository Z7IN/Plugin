<?php
/**
 * Outbound mail wrapper.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Mailer
 */
class VCD_Mailer {

	/**
	 * Send a plain-text message.
	 *
	 * @param string $to Recipient.
	 * @param string $subject Subject.
	 * @param string $body Body.
	 * @return true|WP_Error
	 */
	public function send( $to, $subject, $body ) {
		if ( ! is_email( $to ) ) {
			return new WP_Error( 'vcd_bad_recipient', __( 'The vendor email address is invalid.', 'vendor-credential-desk' ) );
		}
		$settings = vcd_settings();
		$from_name = sanitize_text_field( $settings['from_name'] );
		$from_email = is_email( $settings['from_email'] ) ? $settings['from_email'] : get_option( 'admin_email' );
		$headers = array(
			'Content-Type: text/plain; charset=UTF-8',
			'From: ' . $from_name . ' <' . $from_email . '>',
			'Reply-To: ' . $from_email,
		);
		$sent = wp_mail( $to, $subject, $body, $headers );
		if ( ! $sent ) {
			return new WP_Error( 'vcd_mail_failed', __( 'WordPress could not accept the email. Check SMTP and the message log.', 'vendor-credential-desk' ) );
		}
		return true;
	}

	/**
	 * Build a vendor request message.
	 *
	 * @param object $vendor Vendor.
	 * @param array  $requirements Requirement rows.
	 * @param string $url Portal URL.
	 * @param string $intro Optional intro.
	 * @return array Subject/body.
	 */
	public function request_message( $vendor, $requirements, $url, $intro = '' ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();
		foreach ( $requirements as $requirement ) {
			$lines[] = '- ' . $requirement->type_name;
			if ( 'rejected' === $this->requirement_review_status( $requirement ) && ! empty( $requirement->review_reason ) ) {
				$lines[] = '  Correction needed: ' . wp_strip_all_tags( $requirement->review_reason );
			} elseif ( ! empty( $requirement->instructions ) ) {
				$lines[] = '  ' . wp_strip_all_tags( $requirement->instructions );
			}
		}
		$body = sprintf(
			/* translators: 1: contact name, 2: organization, 3: site name, 4: checklist, 5: URL */
			__( "Hello %1\$s,\n\n%2\$s uses Vendor Credential Desk to collect and review current business documents.\n\nPlease review the following requested item(s):\n%3\$s\n\nUpload or replace documents here (no WordPress account is required):\n%4\$s\n\nThe link is specific to %2\$s. If it has expired, reply to this message and ask for a new one.\n\nThank you,\n%5\$s", 'vendor-credential-desk' ),
			$vendor->contact_name ? $vendor->contact_name : $vendor->name,
			$vendor->name,
			implode( "\n", $lines ),
			$url,
			$site
		);
		if ( $intro ) {
			$body = wp_strip_all_tags( $intro ) . "\n\n" . $body;
		}
		return array(
			'subject' => sprintf( __( 'Document request for %1$s — %2$s', 'vendor-credential-desk' ), $vendor->name, $site ),
			'body'    => $body,
		);
	}

	/**
	 * Detect review status from different row shapes.
	 *
	 * @param object $row Row.
	 * @return string
	 */
	private function requirement_review_status( $row ) {
		return isset( $row->review_status ) ? $row->review_status : '';
	}
}
