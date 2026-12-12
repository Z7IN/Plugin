<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$reason_tiles = array(
	'missing' => __( 'Not received', 'vendor-credential-desk' ),
	'rejected' => __( 'Correction needed', 'vendor-credential-desk' ),
	'awaiting_review' => __( 'Awaiting review', 'vendor-credential-desk' ),
	'expired' => __( 'Expired', 'vendor-credential-desk' ),
	'expiring_soon' => __( 'Expiring soon', 'vendor-credential-desk' ),
);
?>
<div class="wrap vcd-wrap">
	<div class="vcd-page-head">
		<div>
			<h1><?php esc_html_e( 'Credential overview', 'vendor-credential-desk' ); ?></h1>
			<p class="vcd-muted"><?php esc_html_e( 'See exactly what needs attention, why, and what to do next. “Approved” means your team reviewed the record; it is not an insurance coverage determination.', 'vendor-credential-desk' ); ?></p>
		</div>
		<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-vendors&action=new' ) ); ?>"><?php esc_html_e( 'Add vendor', 'vendor-credential-desk' ); ?></a>
	</div>

	<?php if ( ! $settings['has_completed_setup'] ) : ?>
		<section class="vcd-card vcd-setup">
			<h2><?php esc_html_e( 'Start with one vendor', 'vendor-credential-desk' ); ?></h2>
			<ol class="vcd-steps">
				<li><strong><?php esc_html_e( 'Add or import vendors', 'vendor-credential-desk' ); ?></strong><span><?php esc_html_e( 'Use the CSV template to migrate names, profiles, and credential metadata.', 'vendor-credential-desk' ); ?></span></li>
				<li><strong><?php esc_html_e( 'Check requirement profiles', 'vendor-credential-desk' ); ?></strong><span><?php esc_html_e( 'Choose which documents each vendor type must provide.', 'vendor-credential-desk' ); ?></span></li>
				<li><strong><?php esc_html_e( 'Send one consolidated request', 'vendor-credential-desk' ); ?></strong><span><?php esc_html_e( 'Vendors use a secure link without creating a WordPress account.', 'vendor-credential-desk' ); ?></span></li>
			</ol>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-data' ) ); ?>"><?php esc_html_e( 'Import CSV', 'vendor-credential-desk' ); ?></a> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-requirements' ) ); ?>"><?php esc_html_e( 'Review requirements', 'vendor-credential-desk' ); ?></a></p>
		</section>
	<?php endif; ?>

	<div class="vcd-grid vcd-stat-grid">
		<?php foreach ( $reason_tiles as $reason => $label ) : ?>
			<a class="vcd-stat" href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-exceptions&reason=' . $reason ) ); ?>">
				<span class="vcd-stat-number"><?php echo (int) ( isset( $counts[ $reason ] ) ? $counts[ $reason ] : 0 ); ?></span>
				<span><?php echo esc_html( $label ); ?></span>
			</a>
		<?php endforeach; ?>
	</div>

	<div class="vcd-grid vcd-two-col">
		<section class="vcd-card">
			<h2><?php esc_html_e( 'Recent exceptions', 'vendor-credential-desk' ); ?></h2>
			<?php if ( empty( $recent ) ) : ?>
				<p><?php esc_html_e( 'No open exceptions for active vendors. Assign a requirement profile to begin tracking.', 'vendor-credential-desk' ); ?></p>
			<?php else : ?>
				<div class="vcd-table-wrap"><table class="widefat striped vcd-table">
					<thead><tr><th><?php esc_html_e( 'Vendor', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Requirement', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Reason', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Next action', 'vendor-credential-desk' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $recent as $row ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-vendors&action=edit&vendor=' . $row->vendor_id ) ); ?>"><?php echo esc_html( $row->vendor_name ); ?></a></td>
							<td><?php echo esc_html( $row->type_name ); ?></td>
							<td><span class="vcd-badge vcd-status-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( $row->status_label ); ?></span></td>
							<td><?php echo esc_html( $row->next_action ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-exceptions' ) ); ?>"><?php esc_html_e( 'View all exceptions and filters →', 'vendor-credential-desk' ); ?></a></p>
			<?php endif; ?>
		</section>
		<section class="vcd-card">
			<h2><?php esc_html_e( 'Last 30 days', 'vendor-credential-desk' ); ?></h2>
			<dl class="vcd-metrics">
				<div><dt><?php esc_html_e( 'Requests accepted by WordPress', 'vendor-credential-desk' ); ?></dt><dd><?php echo (int) $metrics['requests']; ?></dd></div>
				<div><dt><?php esc_html_e( 'Portal opens', 'vendor-credential-desk' ); ?></dt><dd><?php echo (int) $metrics['portal_opens']; ?></dd></div>
				<div><dt><?php esc_html_e( 'Successful uploads', 'vendor-credential-desk' ); ?></dt><dd><?php echo (int) $metrics['uploads']; ?></dd></div>
				<div><dt><?php esc_html_e( 'Uploads / request events', 'vendor-credential-desk' ); ?></dt><dd><?php echo esc_html( $metrics['upload_rate'] ); ?>%</dd></div>
				<div><dt><?php esc_html_e( 'Failed sends', 'vendor-credential-desk' ); ?></dt><dd><?php echo (int) $metrics['failed']; ?></dd></div>
				<div><dt><?php esc_html_e( 'Skipped / throttled', 'vendor-credential-desk' ); ?></dt><dd><?php echo (int) $metrics['skipped'] + (int) $metrics['deferred']; ?></dd></div>
			</dl>
			<p class="vcd-muted"><?php esc_html_e( 'This is a rough request-event ratio, not a cohort conversion rate. WordPress “accepted” does not prove email delivery.', 'vendor-credential-desk' ); ?></p>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-messages' ) ); ?>"><?php esc_html_e( 'Inspect message log', 'vendor-credential-desk' ); ?></a></p>
		</section>
	</div>
</div>
