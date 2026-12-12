<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap vcd-wrap">
	<h1><?php esc_html_e( 'Import & export', 'vendor-credential-desk' ); ?></h1>
	<div class="vcd-grid vcd-two-col">
		<section class="vcd-card">
			<h2><?php esc_html_e( '1. Download the CSV template', 'vendor-credential-desk' ); ?></h2>
			<p><?php esc_html_e( 'Required columns: vendor_name, email, profile. Credential metadata is optional. Use exact profile and credential type names and YYYY-MM-DD dates.', 'vendor-credential-desk' ); ?></p>
			<form method="post"><?php wp_nonce_field( 'download_template', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="download_template"><button class="button"><?php esc_html_e( 'Download template', 'vendor-credential-desk' ); ?></button></form>
			<h2><?php esc_html_e( '2. Upload and preview', 'vendor-credential-desk' ); ?></h2>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'preview_import', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="preview_import">
				<p><label for="vcd-csv"><?php esc_html_e( 'CSV file (max 2 MB / 1,000 rows)', 'vendor-credential-desk' ); ?></label><input id="vcd-csv" type="file" name="csv_file" accept=".csv,text/csv" required></p>
				<p><label for="vcd-import-mode"><?php esc_html_e( 'Duplicate email handling', 'vendor-credential-desk' ); ?></label><select id="vcd-import-mode" name="import_mode"><option value="create"><?php esc_html_e( 'Create only; flag existing emails', 'vendor-credential-desk' ); ?></option><option value="update"><?php esc_html_e( 'Update existing vendor contact/profile fields', 'vendor-credential-desk' ); ?></option></select></p>
				<p><button class="button button-primary"><?php esc_html_e( 'Preview import', 'vendor-credential-desk' ); ?></button></p>
			</form>
			<p class="vcd-muted"><?php esc_html_e( 'Nothing is written during preview. Only valid rows are imported after confirmation. Every imported credential version starts as pending review—even if the spreadsheet says approved.', 'vendor-credential-desk' ); ?></p>
		</section>
		<section class="vcd-card">
			<h2><?php esc_html_e( 'Export records', 'vendor-credential-desk' ); ?></h2>
			<p><?php esc_html_e( 'Current export uses the active exception-queue filters when supplied in the URL. Audit export contains immutable review events for all visible vendor records or one vendor.', 'vendor-credential-desk' ); ?></p>
			<form method="post"><?php wp_nonce_field( 'export_current', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="export_current"><button class="button"><?php esc_html_e( 'Export current requirement rows', 'vendor-credential-desk' ); ?></button></form>
			<form method="post"><?php wp_nonce_field( 'export_audit', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="export_audit"><p><label for="audit-vendor"><?php esc_html_e( 'Optional vendor ID (blank exports all vendors)', 'vendor-credential-desk' ); ?></label><input id="audit-vendor" type="number" min="1" name="vendor"></p><button class="button"><?php esc_html_e( 'Export complete audit history', 'vendor-credential-desk' ); ?></button></form>
		</section>
	</div>
	<?php if ( is_array( $preview ) && ! empty( $preview['rows'] ) ) : $valid = 0; $invalid = 0; foreach ( $preview['rows'] as $row ) { if ( empty( $row['errors'] ) ) { $valid++; } else { $invalid++; } } ?>
		<section class="vcd-card">
			<h2><?php esc_html_e( 'Import preview', 'vendor-credential-desk' ); ?></h2>
			<p><strong><?php echo (int) $valid; ?> <?php esc_html_e( 'valid row(s)', 'vendor-credential-desk' ); ?></strong> · <?php echo (int) $invalid; ?> <?php esc_html_e( 'row(s) with errors will be skipped.', 'vendor-credential-desk' ); ?></p>
			<?php if ( $invalid ) : ?><div class="vcd-table-wrap"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Line', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Vendor', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Errors', 'vendor-credential-desk' ); ?></th></tr></thead><tbody>
			<?php foreach ( $preview['rows'] as $row ) : if ( empty( $row['errors'] ) ) { continue; } ?><tr><td><?php echo (int) $row['line']; ?></td><td><?php echo esc_html( $row['data']['vendor_name'] ); ?></td><td><?php echo esc_html( implode( '; ', $row['errors'] ) ); ?></td></tr><?php endforeach; ?>
			</tbody></table></div><?php endif; ?>
			<form method="post"><?php wp_nonce_field( 'confirm_import', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="confirm_import"><p><button class="button button-primary" <?php disabled( ! $valid ); ?>><?php esc_html_e( 'Confirm valid rows only', 'vendor-credential-desk' ); ?></button> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-data' ) ); ?>"><?php esc_html_e( 'Cancel preview', 'vendor-credential-desk' ); ?></a></p></form>
		</section>
	<?php endif; ?>
</div>
