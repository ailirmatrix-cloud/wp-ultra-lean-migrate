<?php
/**
 * Unified migration view using native PHP templates.
 *
 * @package TheExporter
 */

defined( 'ABSPATH' ) || exit;

use TheExporter\Admin\Components\UI;
use TheExporter\Settings;

$role = Settings::get( 'site_role', '' );

// Handle role selection / change request
if ( isset( $_POST['te_select_role'] ) && check_admin_referer( 'te_select_role_action' ) ) {
	$new_role = sanitize_key( $_POST['te_select_role'] );
	if ( in_array( $new_role, array( 'export', 'import', '' ), true ) ) {
		Settings::update( array( 'site_role' => $new_role ) );
		$role = $new_role;
	}
}
?>

<div class="te-migrate-root-native">
	<?php if ( ! empty( $role ) ) : ?>
		<div style="display: flex; justify-content: flex-end; margin-bottom: 15px;">
			<form method="post">
				<?php wp_nonce_field( 'te_select_role_action' ); ?>
				<button type="submit" name="te_select_role" value="" class="te-btn te-btn--ghost te-btn--sm" style="font-size: 11px;">
					<?php esc_html_e( '← Change site role', 'the-exporter' ); ?>
				</button>
			</form>
		</div>
	<?php endif; ?>

	<?php
	if ( 'export' === $role ) {
		include TE_PLUGIN_DIR . 'admin/views/export.php';
	} elseif ( 'import' === $role ) {
		include TE_PLUGIN_DIR . 'admin/views/import.php';
	} else {
		// Native Role Picker Screen
		ob_start();
		?>
		<p class="te-text-muted te-mb-lg" style="margin-bottom: 25px; text-align: center;">
			<?php esc_html_e( 'Choose whether this WordPress site is the source (export files) or destination (receive files).', 'the-exporter' ); ?>
		</p>
		<div style="display: flex; gap: 20px; flex-wrap: wrap;">
			<form method="post" style="flex: 1; min-width: 250px;">
				<?php wp_nonce_field( 'te_select_role_action' ); ?>
				<button type="submit" name="te_select_role" value="export" class="te-btn te-btn--primary" style="width: 100%; padding: 40px 20px; height: auto; border-radius: 12px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; cursor: pointer; text-align: center; background: linear-gradient(135deg, var(--te-primary-color) 0%, #3b82f6 100%);">
					<span style="font-size: 20px; font-weight: bold; color: #fff;"><?php esc_html_e( 'Export Site', 'the-exporter' ); ?></span>
					<span style="font-size: 13px; font-weight: normal; color: rgba(255,255,255,0.8);"><?php esc_html_e( 'Copy this site to another server', 'the-exporter' ); ?></span>
				</button>
			</form>
			<form method="post" style="flex: 1; min-width: 250px;">
				<?php wp_nonce_field( 'te_select_role_action' ); ?>
				<button type="submit" name="te_select_role" value="import" class="te-btn te-btn--secondary" style="width: 100%; padding: 40px 20px; height: auto; border-radius: 12px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; cursor: pointer; text-align: center; border: 1px solid var(--te-border-color); background: rgba(255, 255, 255, 0.05);">
					<span style="font-size: 20px; font-weight: bold;"><?php esc_html_e( 'Import Site', 'the-exporter' ); ?></span>
					<span style="font-size: 13px; font-weight: normal; color: var(--te-text-muted);"><?php esc_html_e( 'Receive a migration from another site', 'the-exporter' ); ?></span>
				</button>
			</form>
		</div>
		<?php
		UI::glass_card( __( 'What is this site?', 'the-exporter' ), ob_get_clean() );
	}
	?>
</div>
