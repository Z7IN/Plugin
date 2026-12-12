<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap vcd-wrap">
	<h1><?php esc_html_e( 'Settings', 'vendor-credential-desk' ); ?></h1>
	<div class="vcd-grid vcd-two-col">
		<form method="post" class="vcd-card vcd-form">
			<?php wp_nonce_field( 'save_settings', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="save_settings">
			<h2><?php esc_html_e( 'Reminder restraint', 'vendor-credential-desk' ); ?></h2>
			<p><label for="offsets"><?php esc_html_e( 'Expiry reminder offsets (comma-separated days before expiry)', 'vendor-credential-desk' ); ?></label><input id="offsets" name="reminder_offsets" value="<?php echo esc_attr( implode( ',', (array) $settings['reminder_offsets'] ) ); ?>"></p>
			<p><label><?php esc_html_e( 'Expiring-soon threshold (days)', 'vendor-credential-desk' ); ?></label><input type="number" min="1" max="365" name="expiring_days" value="<?php echo (int) $settings['expiring_days']; ?>"></p>
			<p><label><?php esc_html_e( 'Follow-up after prior request (days)', 'vendor-credential-desk' ); ?></label><input type="number" min="7" max="365" name="followup_days" value="<?php echo (int) $settings['followup_days']; ?>"></p>
			<p><label><?php esc_html_e( 'Minimum interval between vendor messages (days)', 'vendor-credential-desk' ); ?></label><input type="number" min="1" max="90" name="min_interval_days" value="<?php echo (int) $settings['min_interval_days']; ?>"></p>
			<p><label><?php esc_html_e( 'Maximum automatic messages per rolling window', 'vendor-credential-desk' ); ?></label><input type="number" min="1" max="20" name="max_auto_messages" value="<?php echo (int) $settings['max_auto_messages']; ?>"></p>
			<p><label><?php esc_html_e( 'Rolling message window (days)', 'vendor-credential-desk' ); ?></label><input type="number" min="7" max="365" name="message_window_days" value="<?php echo (int) $settings['message_window_days']; ?>"></p>
			<h2><?php esc_html_e( 'Uploads and processing', 'vendor-credential-desk' ); ?></h2>
			<p><label><?php esc_html_e( 'Maximum upload size (MB)', 'vendor-credential-desk' ); ?></label><input type="number" min="1" max="50" name="max_upload_mb" value="<?php echo (int) $settings['max_upload_mb']; ?>"></p>
			<p><label><?php esc_html_e( 'Vendors processed per daily batch', 'vendor-credential-desk' ); ?></label><input type="number" min="10" max="500" name="batch_size" value="<?php echo (int) $settings['batch_size']; ?>"></p>
			<h2><?php esc_html_e( 'Sender', 'vendor-credential-desk' ); ?></h2>
			<p><label><?php esc_html_e( 'From name', 'vendor-credential-desk' ); ?></label><input name="from_name" value="<?php echo esc_attr( $settings['from_name'] ); ?>"></p>
			<p><label><?php esc_html_e( 'From / reply-to email', 'vendor-credential-desk' ); ?></label><input type="email" name="from_email" value="<?php echo esc_attr( $settings['from_email'] ); ?>"></p>
			<h2><?php esc_html_e( 'Data retention', 'vendor-credential-desk' ); ?></h2>
			<p><label class="vcd-check"><input type="checkbox" name="retention_locked" value="1" <?php checked( $settings['retention_locked'] ); ?>> <?php esc_html_e( 'Preserve vendor contact data during privacy-erasure requests', 'vendor-credential-desk' ); ?></label></p>
			<p><label class="vcd-check"><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( $settings['delete_on_uninstall'] ); ?>> <?php esc_html_e( 'Delete all plugin tables and private files when uninstalled (unsafe unless intentionally wiping records)', 'vendor-credential-desk' ); ?></label></p>
			<p><button class="button button-primary"><?php esc_html_e( 'Save settings', 'vendor-credential-desk' ); ?></button></p>
		</form>
		<aside>
			<section class="vcd-card"><h2><?php esc_html_e( 'Scheduler health', 'vendor-credential-desk' ); ?></h2>
				<p><strong><?php esc_html_e( 'Next scheduled event:', 'vendor-credential-desk' ); ?></strong> <?php echo $cron_next ? esc_html( wp_date( 'Y-m-d H:i:s', $cron_next ) ) : esc_html__( 'Not scheduled', 'vendor-credential-desk' ); ?></p>
				<p><strong><?php esc_html_e( 'Last scan:', 'vendor-credential-desk' ); ?></strong> <?php echo $settings['last_scan_at'] ? esc_html( $settings['last_scan_at'] ) : esc_html__( 'No completed scan recorded', 'vendor-credential-desk' ); ?></p>
				<p><strong><?php esc_html_e( 'Status:', 'vendor-credential-desk' ); ?></strong> <?php echo $settings['last_scan_status'] ? esc_html( $settings['last_scan_status'] ) : '—'; ?><br><?php echo esc_html( $settings['last_scan_message'] ); ?></p>
				<p class="vcd-muted"><?php esc_html_e( 'Low-traffic sites may delay WP-Cron. For reliable reminders, configure a real system cron to trigger WordPress scheduled events. The daily job processes one bounded vendor batch per run in this release; run it manually while validating large rosters.', 'vendor-credential-desk' ); ?></p>
			</section>
			<section class="vcd-card"><h2><?php esc_html_e( 'Email delivery', 'vendor-credential-desk' ); ?></h2><p><?php esc_html_e( 'Use a reputable SMTP plugin or transactional mail provider. A “sent” or “accepted” result in this plugin only means wp_mail() returned successfully.', 'vendor-credential-desk' ); ?></p><form method="post"><?php wp_nonce_field( 'test_email', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="test_email"><button class="button"><?php esc_html_e( 'Send test email to administrator', 'vendor-credential-desk' ); ?></button></form></section>
			<section class="vcd-card"><h2><?php esc_html_e( 'Private files', 'vendor-credential-desk' ); ?></h2><p><?php esc_html_e( 'Files are stored under wp-content/vcd-private with deny rules for Apache/IIS and randomized names. On Nginx, add a server rule denying direct access to that directory; downloads through this plugin always check authorization.', 'vendor-credential-desk' ); ?></p></section>
		</aside>
	</div>
</div>
