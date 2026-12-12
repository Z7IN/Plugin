<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap vcd-wrap">
	<div class="vcd-page-head"><div><h1><?php esc_html_e( 'Message log', 'vendor-credential-desk' ); ?></h1><p class="vcd-muted"><?php esc_html_e( '“Accepted” means WordPress’s mail function accepted the handoff—not that the vendor received or opened the message.', 'vendor-credential-desk' ); ?></p></div>
	<form method="post"><?php wp_nonce_field( 'run_reminders', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="run_reminders"><button class="button button-primary"><?php esc_html_e( 'Run reminder scan now', 'vendor-credential-desk' ); ?></button></form></div>
	<form method="get" class="vcd-filters"><input type="hidden" name="page" value="vcd-messages"><label for="mstatus"><?php esc_html_e( 'Status', 'vendor-credential-desk' ); ?></label><select id="mstatus" name="mstatus"><option value=""><?php esc_html_e( 'All', 'vendor-credential-desk' ); ?></option><?php foreach ( array( 'accepted', 'failed', 'skipped', 'deferred' ) as $state ) : ?><option value="<?php echo esc_attr( $state ); ?>" <?php selected( $status, $state ); ?>><?php echo esc_html( ucfirst( $state ) ); ?></option><?php endforeach; ?></select><button class="button"><?php esc_html_e( 'Filter', 'vendor-credential-desk' ); ?></button></form>
	<div class="vcd-table-wrap"><table class="widefat striped vcd-table"><thead><tr><th><?php esc_html_e( 'Date', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Vendor', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Kind', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Status', 'vendor-credential-desk' ); ?></th><th><?php esc_html_e( 'Detail', 'vendor-credential-desk' ); ?></th><th></th></tr></thead><tbody>
	<?php if ( ! $messages ) : ?><tr><td colspan="6"><?php esc_html_e( 'No messages recorded yet.', 'vendor-credential-desk' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $messages as $message ) : $vendor = $repository->get_vendor( $message->vendor_id ); ?><tr>
		<td><?php echo esc_html( $message->created_at ); ?></td><td><?php echo $vendor ? '<a href="' . esc_url( admin_url( 'admin.php?page=vcd-vendors&action=edit&vendor=' . $vendor->id ) ) . '">' . esc_html( $vendor->name ) . '</a>' : (int) $message->vendor_id; ?></td>
		<td><?php echo esc_html( $message->kind ); ?></td><td><span class="vcd-badge vcd-message-<?php echo esc_attr( $message->status ); ?>"><?php echo esc_html( $message->status ); ?></span></td>
		<td><?php echo esc_html( $message->error_message ? $message->error_message : $message->subject ); ?></td><td><?php if ( 'failed' === $message->status ) : ?><form method="post"><?php wp_nonce_field( 'retry_message', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="retry_message"><input type="hidden" name="message_id" value="<?php echo (int) $message->id; ?>"><button class="button button-small"><?php esc_html_e( 'Retry', 'vendor-credential-desk' ); ?></button></form><?php endif; ?></td>
	</tr><?php endforeach; ?>
	</tbody></table></div>
</div>
