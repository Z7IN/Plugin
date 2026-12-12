<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<div class="wrap vcd-wrap">
	<h1><?php esc_html_e( 'Credential types & requirement profiles', 'vendor-credential-desk' ); ?></h1>
	<p class="vcd-muted"><?php esc_html_e( 'A profile defines the requested checklist for each vendor. Removing a type from a profile does not delete its version history.', 'vendor-credential-desk' ); ?></p>
	<div class="vcd-grid vcd-two-col">
		<section class="vcd-card">
			<h2><?php esc_html_e( 'Requirement profiles', 'vendor-credential-desk' ); ?></h2>
			<?php foreach ( $profiles as $profile ) : $required = $repository->get_requirements( 0, $profile->id ); ?>
				<details class="vcd-box" open><summary><strong><?php echo esc_html( $profile->name ); ?></strong></summary>
					<form method="post" class="vcd-form">
						<?php wp_nonce_field( 'save_profile', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="save_profile"><input type="hidden" name="profile_id" value="<?php echo (int) $profile->id; ?>">
						<p><label><?php esc_html_e( 'Profile name', 'vendor-credential-desk' ); ?></label><input class="regular-text" name="name" value="<?php echo esc_attr( $profile->name ); ?>" required></p>
						<p><label><?php esc_html_e( 'Description', 'vendor-credential-desk' ); ?></label><textarea class="large-text" rows="2" name="description"><?php echo esc_textarea( $profile->description ); ?></textarea></p>
						<fieldset><legend><?php esc_html_e( 'Included credential types', 'vendor-credential-desk' ); ?></legend>
					<input type="hidden" name="type_ids[]" value="0">
					<?php $selected = wp_list_pluck( $required, 'type_id' ); foreach ( $types as $type ) : ?>
							<label class="vcd-check"><input type="checkbox" name="type_ids[]" value="<?php echo (int) $type->id; ?>" <?php checked( in_array( $type->id, $selected, true ) ); ?>> <?php echo esc_html( $type->name ); ?></label>
						<?php endforeach; ?></fieldset>
						<label class="vcd-check"><input type="checkbox" name="is_active" value="1" <?php checked( $profile->is_active ); ?>> <?php esc_html_e( 'Active', 'vendor-credential-desk' ); ?></label>
						<p><button class="button button-primary"><?php esc_html_e( 'Save profile', 'vendor-credential-desk' ); ?></button></p>
					</form>
				</details>
			<?php endforeach; ?>
			<details class="vcd-box"><summary><strong><?php esc_html_e( 'Add a new profile', 'vendor-credential-desk' ); ?></strong></summary>
				<form method="post"><?php wp_nonce_field( 'save_profile', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="save_profile"><p><label><?php esc_html_e( 'Name', 'vendor-credential-desk' ); ?></label><input name="name" required></p><p><label><?php esc_html_e( 'Description', 'vendor-credential-desk' ); ?></label><textarea name="description" rows="2"></textarea></p><?php foreach ( $types as $type ) : ?><label class="vcd-check"><input type="checkbox" name="type_ids[]" value="<?php echo (int) $type->id; ?>"> <?php echo esc_html( $type->name ); ?></label><?php endforeach; ?><input type="hidden" name="is_active" value="1"><p><button class="button"><?php esc_html_e( 'Create profile', 'vendor-credential-desk' ); ?></button></p></form>
			</details>
		</section>
		<section class="vcd-card">
			<h2><?php esc_html_e( 'Credential types', 'vendor-credential-desk' ); ?></h2>
			<?php foreach ( $types as $type ) : ?>
				<details class="vcd-box"><summary><strong><?php echo esc_html( $type->name ); ?></strong></summary>
					<form method="post"><?php wp_nonce_field( 'save_type', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="save_type"><input type="hidden" name="type_id" value="<?php echo (int) $type->id; ?>">
						<p><label><?php esc_html_e( 'Name', 'vendor-credential-desk' ); ?></label><input name="name" value="<?php echo esc_attr( $type->name ); ?>" required></p>
						<p><label><?php esc_html_e( 'Vendor instructions', 'vendor-credential-desk' ); ?></label><textarea class="large-text" rows="3" name="instructions"><?php echo esc_textarea( $type->instructions ); ?></textarea></p>
						<p><label><?php esc_html_e( 'Internal description', 'vendor-credential-desk' ); ?></label><textarea class="large-text" rows="2" name="description"><?php echo esc_textarea( $type->description ); ?></textarea></p>
						<p><label><?php esc_html_e( 'Sort order', 'vendor-credential-desk' ); ?></label><input type="number" name="sort_order" value="<?php echo (int) $type->sort_order; ?>"></p>
						<label class="vcd-check"><input type="checkbox" name="requires_expiry" value="1" <?php checked( $type->requires_expiry ); ?>> <?php esc_html_e( 'Expiry date is required for an approved record', 'vendor-credential-desk' ); ?></label><br>
						<label class="vcd-check"><input type="checkbox" name="is_active" value="1" <?php checked( $type->is_active ); ?>> <?php esc_html_e( 'Active and available to profiles', 'vendor-credential-desk' ); ?></label>
						<p><button class="button"><?php esc_html_e( 'Save type', 'vendor-credential-desk' ); ?></button></p>
					</form>
				</details>
			<?php endforeach; ?>
			<details class="vcd-box"><summary><strong><?php esc_html_e( 'Add a credential type', 'vendor-credential-desk' ); ?></strong></summary>
				<form method="post"><?php wp_nonce_field( 'save_type', 'vcd_nonce' ); ?><input type="hidden" name="vcd_action" value="save_type"><p><label><?php esc_html_e( 'Name', 'vendor-credential-desk' ); ?></label><input name="name" required></p><p><label><?php esc_html_e( 'Vendor instructions', 'vendor-credential-desk' ); ?></label><textarea name="instructions" rows="3"></textarea></p><input type="hidden" name="requires_expiry" value="1"><input type="hidden" name="is_active" value="1"><p><button class="button"><?php esc_html_e( 'Create type', 'vendor-credential-desk' ); ?></button></p></form>
			</details>
		</section>
	</div>
</div>
