<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$base = admin_url( 'admin.php?page=vcd-vendors' );
?>
<div class="wrap vcd-wrap">
	<div class="vcd-page-head">
		<div><h1><?php esc_html_e( 'Vendors', 'vendor-credential-desk' ); ?></h1><p class="vcd-muted"><?php esc_html_e( 'One record per organization. Archiving preserves all files and history.', 'vendor-credential-desk' ); ?></p></div>
		<a class="button button-primary" href="<?php echo esc_url( $base . '&action=new' ); ?>"><?php esc_html_e( 'Add vendor', 'vendor-credential-desk' ); ?></a>
	</div>
	<form method="get" class="vcd-filters">
		<input type="hidden" name="page" value="vcd-vendors">
		<label class="screen-reader-text" for="vcd-search"><?php esc_html_e( 'Search vendors', 'vendor-credential-desk' ); ?></label>
		<input id="vcd-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, contact, email, reference', 'vendor-credential-desk' ); ?>">
		<label for="vcd-vstatus"><?php esc_html_e( 'Show', 'vendor-credential-desk' ); ?></label>
		<select id="vcd-vstatus" name="vstatus">
			<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'vendor-credential-desk' ); ?></option>
			<option value="archived" <?php selected( $status, 'archived' ); ?>><?php esc_html_e( 'Archived', 'vendor-credential-desk' ); ?></option>
			<option value="all" <?php selected( $status, 'all' ); ?>><?php esc_html_e( 'All', 'vendor-credential-desk' ); ?></option>
		</select>
		<button class="button" type="submit"><?php esc_html_e( 'Filter', 'vendor-credential-desk' ); ?></button>
	</form>
	<?php if ( empty( $vendors ) ) : ?>
		<div class="vcd-card"><h2><?php esc_html_e( 'No vendors found', 'vendor-credential-desk' ); ?></h2><p><?php esc_html_e( 'Add your first vendor or import a CSV roster. You can create pending credential records from spreadsheets and review them later.', 'vendor-credential-desk' ); ?></p><p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vcd-data' ) ); ?>"><?php esc_html_e( 'Go to CSV import', 'vendor-credential-desk' ); ?></a></p></div>
	<?php else : ?>
		<div class="vcd-table-wrap"><table class="widefat striped vcd-table">
			<thead><tr><th><?php esc_html_e( 'Vendor', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Profile', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Overall state', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Reminders', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Updated', 'vendor-credential-desk' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $vendors as $vendor ) :
				$requirements = $repository->get_requirements( $vendor->id, $vendor->profile_id );
				$states = array();
				foreach ( $requirements as $requirement ) {
					$evaluation = VCD_Status::evaluate_requirement( $requirement, vcd_settings() );
					$states[] = $evaluation['status'];
				}
				$overall = VCD_Status::overall( $states );
				$profile = $vendor->profile_id ? $repository->get_profile( $vendor->profile_id ) : null;
				?>
				<tr>
					<td><strong><a href="<?php echo esc_url( $base . '&action=edit&vendor=' . $vendor->id ); ?>"><?php echo esc_html( $vendor->name ); ?></a></strong><br><span class="vcd-muted"><?php echo esc_html( $vendor->contact_name ? $vendor->contact_name . ' · ' . $vendor->email : $vendor->email ); ?></span></td>
					<td><?php echo $profile ? esc_html( $profile->name ) : '—'; ?></td>
					<td><span class="vcd-badge vcd-status-<?php echo esc_attr( $overall ); ?>"><?php echo esc_html( vcd_status_label( $overall ) ); ?></span></td>
					<td><?php echo $vendor->reminders_paused ? esc_html__( 'Paused', 'vendor-credential-desk' ) : esc_html__( 'Automatic', 'vendor-credential-desk' ); ?></td>
					<td><?php echo esc_html( $vendor->updated_at ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<?php
		$pages = ceil( $total / 30 );
		if ( $pages > 1 ) {
			echo '<nav class="tablenav"><div class="tablenav-pages">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				$url = add_query_arg( array( 'paged' => $i, 's' => $search, 'vstatus' => $status ), $base );
				printf( '<a class="button %s" href="%s">%d</a> ', $i === $paged ? 'button-primary' : '', esc_url( $url ), (int) $i );
			}
			echo '</div></nav>';
		}
		?>
	<?php endif; ?>
</div>
