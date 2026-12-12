<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$reasons = array( '' => __( 'All states', 'vendor-credential-desk' ), 'missing' => __( 'Not received', 'vendor-credential-desk' ), 'rejected' => __( 'Correction needed', 'vendor-credential-desk' ), 'awaiting_review' => __( 'Awaiting review', 'vendor-credential-desk' ), 'expiry_date_missing' => __( 'Expiry date needed', 'vendor-credential-desk' ), 'expired' => __( 'Expired', 'vendor-credential-desk' ), 'expiring_soon' => __( 'Expiring soon', 'vendor-credential-desk' ), 'valid' => __( 'Approved / valid', 'vendor-credential-desk' ) );
$query = array_filter( $filters, 'strlen' );
?>
<div class="wrap vcd-wrap">
	<div class="vcd-page-head"><div><h1><?php esc_html_e( 'Exception queue', 'vendor-credential-desk' ); ?></h1><p class="vcd-muted"><?php esc_html_e( 'Every row explains the current reason and next action. Current versions only; older versions remain in vendor history.', 'vendor-credential-desk' ); ?></p></div>
	<form method="post"><?php wp_nonce_field( 'export_current', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="export_current"><?php foreach ( $query as $key => $value ) : ?><input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>"><?php endforeach; ?><button class="button" type="submit"><?php esc_html_e( 'Export filtered CSV', 'vendor-credential-desk' ); ?></button></form></div>
	<form method="get" class="vcd-filters">
		<input type="hidden" name="page" value="vcd-exceptions">
		<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Vendor or email', 'vendor-credential-desk' ); ?>" aria-label="<?php esc_attr_e( 'Search vendor', 'vendor-credential-desk' ); ?>">
		<select name="reason" aria-label="<?php esc_attr_e( 'Reason', 'vendor-credential-desk' ); ?>"><?php foreach ( $reasons as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['reason'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
		<select name="profile" aria-label="<?php esc_attr_e( 'Profile', 'vendor-credential-desk' ); ?>"><option value="0"><?php esc_html_e( 'All profiles', 'vendor-credential-desk' ); ?></option><?php foreach ( $profiles as $profile ) : ?><option value="<?php echo (int) $profile->id; ?>" <?php selected( $filters['profile'], $profile->id ); ?>><?php echo esc_html( $profile->name ); ?></option><?php endforeach; ?></select>
		<select name="type" aria-label="<?php esc_attr_e( 'Credential type', 'vendor-credential-desk' ); ?>"><option value="0"><?php esc_html_e( 'All credential types', 'vendor-credential-desk' ); ?></option><?php foreach ( $types as $type ) : ?><option value="<?php echo (int) $type->id; ?>" <?php selected( $filters['type'], $type->id ); ?>><?php echo esc_html( $type->name ); ?></option><?php endforeach; ?></select>
		<select name="owner" aria-label="<?php esc_attr_e( 'Internal owner', 'vendor-credential-desk' ); ?>"><option value="0"><?php esc_html_e( 'All owners', 'vendor-credential-desk' ); ?></option><?php foreach ( $owners as $owner ) : ?><option value="<?php echo (int) $owner->ID; ?>" <?php selected( $filters['owner'], $owner->ID ); ?>><?php echo esc_html( $owner->display_name ); ?></option><?php endforeach; ?></select>
		<select name="review" aria-label="<?php esc_attr_e( 'Review state', 'vendor-credential-desk' ); ?>"><option value=""><?php esc_html_e( 'Any review state', 'vendor-credential-desk' ); ?></option><?php foreach ( array( 'pending' => __( 'Pending', 'vendor-credential-desk' ), 'approved' => __( 'Approved', 'vendor-credential-desk' ), 'rejected' => __( 'Rejected', 'vendor-credential-desk' ) ) as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['review'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
		<label><?php esc_html_e( 'Expiry from', 'vendor-credential-desk' ); ?> <input type="date" name="expiry_from" value="<?php echo esc_attr( $filters['expiry_from'] ); ?>"></label>
		<label><?php esc_html_e( 'to', 'vendor-credential-desk' ); ?> <input type="date" name="expiry_to" value="<?php echo esc_attr( $filters['expiry_to'] ); ?>"></label>
		<button class="button" type="submit"><?php esc_html_e( 'Apply filters', 'vendor-credential-desk' ); ?></button>
	</form>
	<p class="vcd-muted"><?php printf( esc_html__( '%1$d requirement row(s) match. Page %2$d of %3$d. The queue is bounded to 5,000 joined rows in this release; refine filters for very large catalogues.', 'vendor-credential-desk' ), (int) $total_rows, (int) $paged, max( 1, $total_pages ) ); ?></p>
	<?php if ( ! $rows ) : ?><div class="vcd-card"><p><?php esc_html_e( 'No matching requirements. Clear filters or assign a requirement profile to vendors.', 'vendor-credential-desk' ); ?></p></div><?php else : ?>
	<div class="vcd-table-wrap"><table class="widefat striped vcd-table">
		<thead><tr><th><?php esc_html_e( 'Vendor / requirement', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Reason', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Expiry', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Reviewer / date', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Next action', 'vendor-credential-desk' ); ?></th></tr></thead>
		<tbody><?php foreach ( $rows as $row ) : ?><tr>
			<td><strong><a href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-vendors&action=edit&vendor=' . $row->vendor_id ) ); ?>"><?php echo esc_html( $row->vendor_name ); ?></a></strong><br><?php echo esc_html( $row->type_name ); ?><?php if ( $row->version_number ) : ?><br><span class="vcd-muted"><?php printf( esc_html__( 'Version %d', 'vendor-credential-desk' ), (int) $row->version_number ); ?></span><?php endif; ?></td>
			<td><span class="vcd-badge vcd-status-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( $row->status_label ); ?></span><?php if ( $row->review_reason && 'rejected' === $row->review_status ) : ?><br><span class="vcd-muted"><?php echo esc_html( $row->review_reason ); ?></span><?php endif; ?></td>
			<td><?php echo esc_html( vcd_display_date( $row->expiry_date ) ); ?><?php if ( null !== $row->days_left ) : ?><br><span class="vcd-muted"><?php printf( esc_html__( '%d day(s) from today', 'vendor-credential-desk' ), (int) $row->days_left ); ?></span><?php endif; ?></td>
			<td><?php echo $row->reviewer_id ? (int) $row->reviewer_id : '—'; ?><br><span class="vcd-muted"><?php echo $row->reviewed_at ? esc_html( $row->reviewed_at ) : '—'; ?></span></td>
			<td><?php echo esc_html( $row->next_action ); ?></td>
		</tr><?php endforeach; ?></tbody>
	</table></div>
	<?php if ( $total_pages > 1 ) : ?><nav class="tablenav"><div class="tablenav-pages">
		<?php for ( $i = 1; $i <= $total_pages; $i++ ) : $page_url = add_query_arg( array_merge( $filters, array( 'paged' => $i ) ), admin_url( 'admin.php?page=vcd-exceptions' ) ); ?>
			<a class="button <?php echo $i === $paged ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $page_url ); ?>"><?php echo (int) $i; ?></a>
		<?php endfor; ?>
	</div></nav><?php endif; ?>
	<?php endif; ?>
</div>
