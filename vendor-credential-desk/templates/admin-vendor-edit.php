<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$is_new = ! $vendor;
$vendor = $vendor ? $vendor : (object) array(
	'id' => 0, 'name' => '', 'contact_name' => '', 'email' => '', 'phone' => '',
	'owner_id' => 0, 'profile_id' => 0, 'notes' => '', 'status' => 'active',
	'reminders_paused' => 0, 'external_ref' => '', 'portal_revoked' => 0,
);
$users = get_users( array( 'capability' => 'vcd_manage', 'number' => 100 ) );
?>
<div class="wrap vcd-wrap">
	<div class="vcd-page-head">
		<div><a href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-vendors' ) ); ?>">← <?php esc_html_e( 'All vendors', 'vendor-credential-desk' ); ?></a><h1><?php echo $is_new ? esc_html__( 'Add vendor', 'vendor-credential-desk' ) : esc_html( $vendor->name ); ?></h1></div>
		<?php if ( ! $is_new ) : ?>
			<div class="vcd-inline-actions">
				<form method="post"><?php wp_nonce_field( 'toggle_pause', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="toggle_pause"><input type="hidden" name="vendor_id" value="<?php echo (int) $vendor->id; ?>"><button class="button"><?php echo $vendor->reminders_paused ? esc_html__( 'Resume reminders', 'vendor-credential-desk' ) : esc_html__( 'Pause reminders', 'vendor-credential-desk' ); ?></button></form>
				<form method="post" onsubmit="return confirm('<?php esc_attr_e( 'Revoke all existing portal links for this vendor?', 'vendor-credential-desk' ); ?>');"><?php wp_nonce_field( 'revoke_portal', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="revoke_portal"><input type="hidden" name="vendor_id" value="<?php echo (int) $vendor->id; ?>"><button class="button"><?php esc_html_e( 'Revoke links', 'vendor-credential-desk' ); ?></button></form>
				<form method="post"><?php wp_nonce_field( $vendor->status === 'archived' ? 'restore_vendor' : 'archive_vendor', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="<?php echo $vendor->status === 'archived' ? 'restore_vendor' : 'archive_vendor'; ?>"><input type="hidden" name="vendor_id" value="<?php echo (int) $vendor->id; ?>"><button class="button"><?php echo $vendor->status === 'archived' ? esc_html__( 'Restore vendor', 'vendor-credential-desk' ) : esc_html__( 'Archive vendor', 'vendor-credential-desk' ); ?></button></form>
			</div>
		<?php endif; ?>
	</div>

	<div class="vcd-grid vcd-vendor-layout">
		<div>
			<section class="vcd-card">
				<h2><?php esc_html_e( 'Vendor details', 'vendor-credential-desk' ); ?></h2>
				<form method="post" class="vcd-form">
					<?php wp_nonce_field( 'save_vendor', 'vcd_nonce' ); ?>
					<input type="hidden" name="vcd_action" value="save_vendor"><input type="hidden" name="vendor_id" value="<?php echo (int) $vendor->id; ?>">
					<div class="vcd-form-grid">
						<p><label for="vcd-name"><?php esc_html_e( 'Organization name *', 'vendor-credential-desk' ); ?></label><input id="vcd-name" class="regular-text" required name="name" value="<?php echo esc_attr( $vendor->name ); ?>"></p>
						<p><label for="vcd-contact"><?php esc_html_e( 'Primary contact', 'vendor-credential-desk' ); ?></label><input id="vcd-contact" class="regular-text" name="contact_name" value="<?php echo esc_attr( $vendor->contact_name ); ?>"></p>
						<p><label for="vcd-email"><?php esc_html_e( 'Email for document requests', 'vendor-credential-desk' ); ?></label><input id="vcd-email" type="email" class="regular-text" name="email" value="<?php echo esc_attr( $vendor->email ); ?>"><span class="description"><?php esc_html_e( 'One address in this release.', 'vendor-credential-desk' ); ?></span></p>
						<p><label for="vcd-phone"><?php esc_html_e( 'Phone', 'vendor-credential-desk' ); ?></label><input id="vcd-phone" class="regular-text" name="phone" value="<?php echo esc_attr( $vendor->phone ); ?>"></p>
						<p><label for="vcd-profile"><?php esc_html_e( 'Requirement profile', 'vendor-credential-desk' ); ?></label><select id="vcd-profile" name="profile_id"><option value="0"><?php esc_html_e( '— No requirements assigned —', 'vendor-credential-desk' ); ?></option><?php foreach ( $profiles as $profile ) : ?><option value="<?php echo (int) $profile->id; ?>" <?php selected( $vendor->profile_id, $profile->id ); ?>><?php echo esc_html( $profile->name ); ?></option><?php endforeach; ?></select></p>
						<p><label for="vcd-owner"><?php esc_html_e( 'Internal owner', 'vendor-credential-desk' ); ?></label><select id="vcd-owner" name="owner_id"><option value="0"><?php esc_html_e( '— Unassigned —', 'vendor-credential-desk' ); ?></option><?php foreach ( $users as $user ) : ?><option value="<?php echo (int) $user->ID; ?>" <?php selected( $vendor->owner_id, $user->ID ); ?>><?php echo esc_html( $user->display_name ); ?></option><?php endforeach; ?></select></p>
						<p><label for="vcd-ref"><?php esc_html_e( 'External reference', 'vendor-credential-desk' ); ?></label><input id="vcd-ref" class="regular-text" name="external_ref" value="<?php echo esc_attr( $vendor->external_ref ); ?>"></p>
					<p><label class="vcd-check"><input type="checkbox" name="retention_locked" value="1" <?php checked( ! empty( $vendor->retention_locked ) ); ?>> <?php esc_html_e( 'Preserve this vendor’s records during a personal-data erasure request (legal or operational hold).', 'vendor-credential-desk' ); ?></label></p>
					</div>
					<p><label for="vcd-notes"><?php esc_html_e( 'Internal notes (never shown in the vendor portal)', 'vendor-credential-desk' ); ?></label><textarea id="vcd-notes" class="large-text" rows="3" name="notes"><?php echo esc_textarea( $vendor->notes ); ?></textarea></p>
					<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Save vendor', 'vendor-credential-desk' ); ?></button></p>
				</form>
			</section>

			<?php if ( ! $is_new ) : ?>
				<section class="vcd-card">
					<div class="vcd-section-head"><h2><?php esc_html_e( 'Requirements & current versions', 'vendor-credential-desk' ); ?></h2>
						<form method="post"><?php wp_nonce_field( 'send_request', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="send_request"><input type="hidden" name="vendor_id" value="<?php echo (int) $vendor->id; ?>"><label class="vcd-check"><input type="checkbox" name="confirm_short_interval" value="1"> <?php esc_html_e( 'Confirm short-interval resend', 'vendor-credential-desk' ); ?></label><button class="button button-primary" type="submit"><?php esc_html_e( 'Request all open items', 'vendor-credential-desk' ); ?></button></form>
					</div>
					<?php if ( empty( $requirements ) ) : ?>
						<p><?php esc_html_e( 'Assign and save a requirement profile above to track documents.', 'vendor-credential-desk' ); ?></p>
					<?php else : ?>
						<?php foreach ( $requirements as $requirement ) :
							$evaluation = VCD_Status::evaluate_requirement( $requirement, $settings );
							?>
							<article class="vcd-credential">
								<div class="vcd-credential-head">
									<div><h3><?php echo esc_html( $requirement->type_name ); ?></h3><span class="vcd-badge vcd-status-<?php echo esc_attr( $evaluation['status'] ); ?>"><?php echo esc_html( $evaluation['label'] ); ?></span></div>
									<span class="vcd-muted"><?php echo $requirement->expiry_date ? esc_html( vcd_display_date( $requirement->expiry_date ) ) : ''; ?></span>
								</div>
								<p class="vcd-next"><?php echo esc_html( $evaluation['next_action'] ); ?></p>
								<?php if ( $requirement->review_reason && 'rejected' === $requirement->review_status ) : ?><p class="vcd-error-text"><strong><?php esc_html_e( 'Correction message:', 'vendor-credential-desk' ); ?></strong> <?php echo esc_html( $requirement->review_reason ); ?></p><?php endif; ?>
								<?php if ( $requirement->version_id ) : ?>
									<p class="vcd-muted"><?php printf( esc_html__( 'Version %1$d · %2$s · reviewed %3$s', 'vendor-credential-desk' ), (int) $requirement->version_number, esc_html( $requirement->review_status ), $requirement->reviewed_at ? esc_html( $requirement->reviewed_at ) : '—' ); ?>
										<?php if ( $requirement->file_key ) : ?> · <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=vcd-vendors&vcd_action=download&version=' . $requirement->version_id ), 'vcd_download', 'vcd_nonce' ) ); ?>"><?php esc_html_e( 'Download current file', 'vendor-credential-desk' ); ?></a><?php endif; ?>
									</p>
									<?php if ( 'pending' === $requirement->review_status ) : ?>
										<form method="post" class="vcd-review-form">
											<?php wp_nonce_field( 'review_version', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="review_version"><input type="hidden" name="vendor_id" value="<?php echo (int) $vendor->id; ?>"><input type="hidden" name="version_id" value="<?php echo (int) $requirement->version_id; ?>">
											<label for="vcd-reason-<?php echo (int) $requirement->version_id; ?>"><?php esc_html_e( 'Review note / required correction reason', 'vendor-credential-desk' ); ?></label>
											<textarea id="vcd-reason-<?php echo (int) $requirement->version_id; ?>" rows="2" name="reason" placeholder="<?php esc_attr_e( 'Example: The expiry date is cut off; upload the full certificate.', 'vendor-credential-desk' ); ?>"></textarea>
											<p><button class="button button-primary" name="decision" value="approved"><?php esc_html_e( 'Approve record', 'vendor-credential-desk' ); ?></button> <button class="button" name="decision" value="rejected"><?php esc_html_e( 'Request correction', 'vendor-credential-desk' ); ?></button></p>
										</form>
									<?php endif; ?>
								<?php endif; ?>
								<details class="vcd-add-record"><summary><?php esc_html_e( 'Add a new version or offline record', 'vendor-credential-desk' ); ?></summary>
									<form method="post" enctype="multipart/form-data" class="vcd-form">
										<?php wp_nonce_field( 'add_record', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="add_record"><input type="hidden" name="vendor_id" value="<?php echo (int) $vendor->id; ?>"><input type="hidden" name="type_id" value="<?php echo (int) $requirement->type_id; ?>">
										<div class="vcd-form-grid">
											<p><label><?php esc_html_e( 'Carrier / issuer', 'vendor-credential-desk' ); ?></label><input name="carrier" class="regular-text" value="<?php echo esc_attr( $requirement->carrier ); ?>"></p>
											<p><label><?php esc_html_e( 'Policy / reference number', 'vendor-credential-desk' ); ?></label><input name="policy_number" class="regular-text" value="<?php echo esc_attr( $requirement->policy_number ); ?>"></p>
											<p><label><?php esc_html_e( 'Issue date', 'vendor-credential-desk' ); ?></label><input type="date" name="issue_date" value="<?php echo esc_attr( $requirement->issue_date ); ?>"></p>
											<p><label><?php esc_html_e( 'Expiry date', 'vendor-credential-desk' ); ?></label><input type="date" name="expiry_date" value="<?php echo esc_attr( $requirement->expiry_date ); ?>"></p>
											<p><label><?php esc_html_e( 'Coverage limit (informational only)', 'vendor-credential-desk' ); ?></label><input type="number" step="0.01" min="0" name="coverage_limit" value="<?php echo esc_attr( $requirement->coverage_limit ); ?>"></p>
											<p><label><?php esc_html_e( 'File (PDF, JPG, PNG)', 'vendor-credential-desk' ); ?></label><input type="file" name="credential_file" accept=".pdf,.jpg,.jpeg,.png"></p>
										</div>
										<p><button class="button" type="submit"><?php esc_html_e( 'Save as pending review', 'vendor-credential-desk' ); ?></button></p>
									</form>
								</details>
								<details class="vcd-request-one"><summary><?php esc_html_e( 'Request this item only', 'vendor-credential-desk' ); ?></summary>
									<form method="post">
										<?php wp_nonce_field( 'send_request', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="send_request"><input type="hidden" name="vendor_id" value="<?php echo (int) $vendor->id; ?>"><input type="hidden" name="type_ids[]" value="<?php echo (int) $requirement->type_id; ?>">
										<p><label><?php esc_html_e( 'Optional note included in this request', 'vendor-credential-desk' ); ?></label><textarea class="large-text" rows="2" name="intro"></textarea></p>
										<label class="vcd-check"><input type="checkbox" name="confirm_short_interval" value="1"> <?php esc_html_e( 'Confirm that I want to resend even if the minimum interval has not elapsed.', 'vendor-credential-desk' ); ?></label>
										<button class="button"><?php esc_html_e( 'Send request', 'vendor-credential-desk' ); ?></button>
									</form>
								</details>
							</article>
						<?php endforeach; ?>
					<?php endif; ?>
				</section>

				<section class="vcd-card">
					<h2><?php esc_html_e( 'Version and review history', 'vendor-credential-desk' ); ?></h2>
					<?php if ( empty( $versions ) ) : ?><p><?php esc_html_e( 'No credential versions yet.', 'vendor-credential-desk' ); ?></p><?php else : ?>
						<div class="vcd-table-wrap"><table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Type', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Version', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Status', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Expiry', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Source', 'vendor-credential-desk' ); ?></th></tr></thead><tbody>
						<?php foreach ( $versions as $version ) : $type = $repository->get_type( $version->type_id ); ?>
							<tr><td><?php echo $type ? esc_html( $type->name ) : (int) $version->type_id; ?></td><td><?php echo (int) $version->version_number; ?></td><td><?php echo esc_html( vcd_status_label( $version->status ) ); ?></td><td><?php echo esc_html( vcd_display_date( $version->expiry_date ) ); ?></td><td><?php echo esc_html( $version->submitted_by ); ?> · <?php echo esc_html( $version->created_at ); ?></td></tr>
						<?php endforeach; ?>
						</tbody></table></div>
					<?php endif; ?>
				</section>
			<?php endif; ?>
		</div>
		<?php if ( ! $is_new ) : ?>
		<aside>
			<section class="vcd-card"><h2><?php esc_html_e( 'Activity', 'vendor-credential-desk' ); ?></h2>
				<?php if ( empty( $activity ) ) : ?><p><?php esc_html_e( 'No portal activity recorded yet.', 'vendor-credential-desk' ); ?></p><?php else : ?><ul class="vcd-timeline"><?php foreach ( $activity as $event ) : ?><li><strong><?php echo esc_html( str_replace( '_', ' ', $event->event_type ) ); ?></strong><br><span class="vcd-muted"><?php echo esc_html( $event->created_at ); ?></span></li><?php endforeach; ?></ul><?php endif; ?>
			</section>
			<section class="vcd-card"><h2><?php esc_html_e( 'Communication control', 'vendor-credential-desk' ); ?></h2><p><?php esc_html_e( 'Automatic requests are consolidated and subject to the global interval and monthly cap. Pausing stops automatic messages only.', 'vendor-credential-desk' ); ?></p><p><a href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-messages&vendor=' . $vendor->id ) ); ?>"><?php esc_html_e( 'View this vendor’s messages', 'vendor-credential-desk' ); ?></a></p></section>
		</aside>
		<?php endif; ?>
	</div>
</div>
