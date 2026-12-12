<?php
/**
 * Shared helper functions.
 *
 * @package VendorCredentialDesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return a plugin table name.
 *
 * @param string $name Table suffix.
 * @return string
 */
function vcd_table( $name ) {
	global $wpdb;
	$allowed = array(
		'vendors',
		'profiles',
		'types',
		'profile_requirements',
		'credentials',
		'versions',
		'review_events',
		'tokens',
		'messages',
		'message_items',
		'activity',
	);
	if ( ! in_array( $name, $allowed, true ) ) {
		return '';
	}
	return $wpdb->prefix . 'vcd_' . $name;
}

/**
 * Default settings.
 *
 * @return array
 */
function vcd_default_settings() {
	return array(
		'expiring_days'       => 30,
		'critical_days'       => 7,
		'reminder_offsets'    => array( 30, 14, 7 ),
		'followup_days'       => 14,
		'min_interval_days'   => 7,
		'max_auto_messages'   => 4,
		'message_window_days' => 30,
		'batch_size'          => 100,
		'max_upload_mb'       => 10,
		'reminder_time'      => '09:00',
		'delete_on_uninstall' => 0,
		'retention_locked'    => 0,
		'from_name'           => get_bloginfo( 'name' ),
		'from_email'          => get_option( 'admin_email' ),
		'has_completed_setup' => 0,
		'last_scan_at'        => '',
		'last_scan_status'    => '',
		'last_scan_message'   => '',
		'reminder_cursor'     => 0,
	);
}

/**
 * Retrieve merged settings.
 *
 * @return array
 */
function vcd_settings() {
	$stored = get_option( 'vcd_settings', array() );
	if ( ! is_array( $stored ) ) {
		$stored = array();
	}
	return wp_parse_args( $stored, vcd_default_settings() );
}

/**
 * Update settings.
 *
 * @param array $values Values to merge.
 * @return array
 */
function vcd_update_settings( $values ) {
	$settings = array_merge( vcd_settings(), $values );
	update_option( 'vcd_settings', $settings );
	return $settings;
}

/**
 * Current MySQL datetime in site-local time.
 *
 * @return string
 */
function vcd_now() {
	return current_time( 'mysql' );
}

/**
 * Today in site timezone.
 *
 * @return string Y-m-d.
 */
function vcd_today() {
	return current_time( 'Y-m-d' );
}

/**
 * Convert a date to Y-m-d without timezone conversion.
 *
 * @param mixed $value Date string.
 * @return string
 */
function vcd_normalize_date( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || '0000-00-00' === $value ) {
		return '';
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		$date = DateTime::createFromFormat( '!Y-m-d', $value );
	} else {
		$timestamp = strtotime( $value );
		if ( false === $timestamp ) {
			return '';
		}
		$date = new DateTime( '@' . $timestamp );
		$date->setTimezone( wp_timezone() );
	}
	if ( ! $date || $date->format( 'Y-m-d' ) !== $value && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return '';
	}
	return $date->format( 'Y-m-d' );
}

/**
 * Days from today until a date. Negative means expired.
 *
 * @param string $date Date.
 * @param string $today Optional today.
 * @return int|null
 */
function vcd_days_until( $date, $today = '' ) {
	$date = vcd_normalize_date( $date );
	if ( '' === $date ) {
		return null;
	}
	$today = $today ? vcd_normalize_date( $today ) : vcd_today();
	$a     = new DateTime( $today, wp_timezone() );
	$b     = new DateTime( $date, wp_timezone() );
	return (int) $a->diff( $b )->format( '%r%a' );
}

/**
 * Normalize an email address.
 *
 * @param string $email Email.
 * @return string
 */
function vcd_normalize_email( $email ) {
	return strtolower( trim( (string) $email ) );
}

/**
 * Escape a value for CSV, preventing formula execution.
 *
 * @param mixed $value Cell.
 * @return string
 */
function vcd_csv_cell( $value ) {
	$value = (string) $value;
	if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		$value = "'" . $value;
	}
	return $value;
}

/**
 * Format a date for display.
 *
 * @param string $date Date.
 * @return string
 */
function vcd_display_date( $date ) {
	$date = vcd_normalize_date( $date );
	if ( '' === $date ) {
		return '—';
	}
	try {
		$datetime = new DateTime( $date . ' 00:00:00', wp_timezone() );
		return wp_date( get_option( 'date_format', 'Y-m-d' ), $datetime->getTimestamp() );
	} catch ( Exception $exception ) {
		return $date;
	}
}

/**
 * Retrieve a vendor-facing or admin-facing status label.
 *
 * @param string $status Status code.
 * @return string
 */
function vcd_status_label( $status ) {
	$labels = array(
		'missing'             => __( 'Not received', 'vendor-credential-desk' ),
		'rejected'            => __( 'Correction needed', 'vendor-credential-desk' ),
		'awaiting_review'     => __( 'Submitted for review', 'vendor-credential-desk' ),
		'expiry_date_missing' => __( 'Expiry date needed', 'vendor-credential-desk' ),
		'expired'             => __( 'Expired', 'vendor-credential-desk' ),
		'expiring_soon'       => __( 'Expiring soon', 'vendor-credential-desk' ),
		'valid'               => __( 'Approved record', 'vendor-credential-desk' ),
		'action_required'    => __( 'Action required', 'vendor-credential-desk' ),
		'pending_review'      => __( 'Pending review', 'vendor-credential-desk' ),
		'approved'            => __( 'Approved', 'vendor-credential-desk' ),
		'rejected_version'    => __( 'Needs correction', 'vendor-credential-desk' ),
	);
	return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( str_replace( '_', ' ', $status ) );
}

/**
 * Generate a cryptographically safe random token.
 *
 * @return string
 */
function vcd_random_secret() {
	try {
		return bin2hex( random_bytes( 32 ) );
	} catch ( Exception $exception ) {
		return wp_generate_password( 64, true, true );
	}
}
