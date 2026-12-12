<?php
/**
 * Vendor portal tokens.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VCD_Tokens
 */
class VCD_Tokens {

	const TTL_DAYS = 90;

	/**
	 * Issue a token. The raw secret is returned once; only its hash is stored.
	 *
	 * @param int $vendor_id Vendor.
	 * @param int $ttl_days Lifetime.
	 * @return string|WP_Error
	 */
	public function issue( $vendor_id, $ttl_days = self::TTL_DAYS ) {
		global $wpdb;
		$vendor_id = (int) $vendor_id;
		if ( ! $vendor_id ) {
			return new WP_Error( 'vcd_token_vendor', __( 'A vendor is required for portal access.', 'vendor-credential-desk' ) );
		}
		$raw  = vcd_random_secret();
		$hash = hash( 'sha256', $raw );
		$now  = vcd_now();
		$expires = gmdate( 'Y-m-d H:i:s', time() + max( 1, (int) $ttl_days ) * DAY_IN_SECONDS );
		$inserted = $wpdb->insert(
			vcd_table( 'tokens' ),
			array(
				'vendor_id'  => $vendor_id,
				'token_hash' => $hash,
				'expires_at' => $expires,
				'created_at' => $now,
			),
			array( '%d', '%s', '%s', '%s' )
		);
		if ( false === $inserted ) {
			return new WP_Error( 'vcd_token_db', __( 'The portal link could not be created.', 'vendor-credential-desk' ) );
		}
		return $raw;
	}

	/**
	 * Resolve a raw token to an active vendor.
	 *
	 * @param string $raw Token.
	 * @param bool   $touch Update last-used timestamp.
	 * @return object|null
	 */
	public function resolve( $raw, $touch = true ) {
		global $wpdb;
		if ( ! is_string( $raw ) || ! preg_match( '/^[a-f0-9]{64}$/i', $raw ) ) {
			return null;
		}
		$hash  = hash( 'sha256', strtolower( $raw ) );
		$table = vcd_table( 'tokens' );
		$token = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE token_hash=%s LIMIT 1", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $token || $token->revoked_at || strtotime( $token->expires_at . ' UTC' ) <= time() ) {
			return null;
		}
		$vendor = vcd_repository()->get_vendor( $token->vendor_id );
		if ( ! $vendor || 'active' !== $vendor->status || $vendor->portal_revoked ) {
			return null;
		}
		if ( $touch ) {
			$wpdb->update( $table, array( 'last_used_at' => vcd_now() ), array( 'id' => $token->id ), array( '%s' ), array( '%d' ) );
		}
		$vendor->token_id = (int) $token->id;
		return $vendor;
	}

	/**
	 * Build a portal URL.
	 *
	 * @param string $raw Raw token.
	 * @return string
	 */
	public function url( $raw ) {
		return add_query_arg( 'vcd_portal', rawurlencode( $raw ), home_url( '/' ) );
	}

	/**
	 * Revoke all vendor tokens.
	 *
	 * @param int $vendor_id Vendor.
	 * @return void
	 */
	public function revoke( $vendor_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . vcd_table( 'tokens' ) . ' SET revoked_at=%s WHERE vendor_id=%d AND revoked_at IS NULL', vcd_now(), (int) $vendor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
