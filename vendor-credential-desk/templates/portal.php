<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$status_class = isset( $message_type ) && 'error' === $message_type ? 'vcd-portal-error' : 'vcd-portal-success';
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<title><?php esc_html_e( 'Document request', 'vendor-credential-desk' ); ?> · <?php echo esc_html( $site ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( VCD_PLUGIN_URL . 'assets/portal.css?ver=' . VCD_VERSION ); ?>">
</head>
<body class="vcd-portal-body">
<main class="vcd-portal-main">
	<header class="vcd-portal-header">
		<p class="vcd-portal-eyebrow"><?php echo esc_html( $site ); ?></p>
		<h1><?php esc_html_e( 'Your document checklist', 'vendor-credential-desk' ); ?></h1>
		<p><?php printf( esc_html__( 'Secure upload for %s. No account is needed.', 'vendor-credential-desk' ), esc_html( $vendor->name ) ); ?></p>
	</header>

	<?php if ( $message ) : ?>
		<div class="vcd-portal-notice <?php echo esc_attr( $status_class ); ?>" role="<?php echo 'error' === $message_type ? 'alert' : 'status'; ?>"><?php echo esc_html( $message ); ?></div>
	<?php endif; ?>

	<?php if ( empty( $requirements ) ) : ?>
		<section class="vcd-portal-card"><h2><?php esc_html_e( 'No documents are currently requested', 'vendor-credential-desk' ); ?></h2><p><?php esc_html_e( 'Contact the requesting organization if you expected an item on this list.', 'vendor-credential-desk' ); ?></p></section>
	<?php endif; ?>

	<?php foreach ( $requirements as $requirement ) : ?>
		<section class="vcd-portal-card">
			<div class="vcd-portal-card-head">
				<h2><?php echo esc_html( $requirement->type_name ); ?></h2>
				<span class="vcd-portal-status vcd-portal-status-<?php echo esc_attr( $requirement->status ); ?>"><?php echo esc_html( $requirement->status_label ); ?></span>
			</div>
			<?php if ( $requirement->instructions ) : ?><p><?php echo esc_html( $requirement->instructions ); ?></p><?php endif; ?>
			<?php if ( 'rejected' === $requirement->review_status && $requirement->review_reason ) : ?>
				<div class="vcd-portal-correction"><strong><?php esc_html_e( 'Correction requested', 'vendor-credential-desk' ); ?></strong><p><?php echo esc_html( $requirement->review_reason ); ?></p></div>
			<?php endif; ?>
			<?php if ( $requirement->expiry_date ) : ?><p class="vcd-portal-muted"><?php printf( esc_html__( 'Current expiry date on file: %s', 'vendor-credential-desk' ), esc_html( vcd_display_date( $requirement->expiry_date ) ) ); ?></p><?php endif; ?>
			<?php if ( $requirement->file_key ) : ?>
				<p><a class="vcd-portal-file-link" href="<?php echo esc_url( add_query_arg( array( 'vcd_download' => '1', 'token' => $raw, 'version' => $requirement->version_id ), home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Download the current submitted file', 'vendor-credential-desk' ); ?></a></p>
			<?php endif; ?>

			<?php if ( in_array( $requirement->status, array( 'missing', 'rejected', 'expired', 'expiring_soon', 'expiry_date_missing' ), true ) || ! $requirement->version_id ) : ?>
				<form method="post" enctype="multipart/form-data" class="vcd-portal-upload">
					<input type="hidden" name="vcd_portal_action" value="upload">
					<input type="hidden" name="vcd_portal_token" value="<?php echo esc_attr( $raw ); ?>">
					<input type="hidden" name="vcd_portal_nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<input type="hidden" name="type_id" value="<?php echo (int) $requirement->type_id; ?>">
					<label for="vcd-file-<?php echo (int) $requirement->type_id; ?>"><?php esc_html_e( 'Upload a PDF, JPG, or PNG', 'vendor-credential-desk' ); ?></label>
					<input id="vcd-file-<?php echo (int) $requirement->type_id; ?>" type="file" name="credential_file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
					<p class="vcd-portal-muted"><?php printf( esc_html__( 'Maximum size: %d MB. Your upload creates a new version for review and does not automatically approve the record.', 'vendor-credential-desk' ), (int) $max_mb ); ?></p>
					<button type="submit"><?php echo $requirement->version_id ? esc_html__( 'Upload replacement', 'vendor-credential-desk' ) : esc_html__( 'Upload document', 'vendor-credential-desk' ); ?></button>
				</form>
			<?php elseif ( 'awaiting_review' === $requirement->status ) : ?>
				<p class="vcd-portal-muted"><?php esc_html_e( 'Your latest document is waiting for the site team to review. You may still upload a replacement if you submitted the wrong file.', 'vendor-credential-desk' ); ?></p>
				<details><summary><?php esc_html_e( 'Upload a different replacement', 'vendor-credential-desk' ); ?></summary>
					<form method="post" enctype="multipart/form-data" class="vcd-portal-upload">
						<input type="hidden" name="vcd_portal_action" value="upload"><input type="hidden" name="vcd_portal_token" value="<?php echo esc_attr( $raw ); ?>"><input type="hidden" name="vcd_portal_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="type_id" value="<?php echo (int) $requirement->type_id; ?>">
						<label for="vcd-replace-<?php echo (int) $requirement->type_id; ?>"><?php esc_html_e( 'Choose replacement file', 'vendor-credential-desk' ); ?></label><input id="vcd-replace-<?php echo (int) $requirement->type_id; ?>" type="file" name="credential_file" accept=".pdf,.jpg,.jpeg,.png" required>
						<button type="submit"><?php esc_html_e( 'Submit replacement', 'vendor-credential-desk' ); ?></button>
					</form>
				</details>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
	<footer><p><?php esc_html_e( 'Questions? Reply to the email that sent you this link. Do not forward your private upload link.', 'vendor-credential-desk' ); ?></p></footer>
</main>
</body>
</html>
