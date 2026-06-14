<?php
/**
 * Simplified Export view template.
 *
 * @package TheExporter
 */

defined( 'ABSPATH' ) || exit;

use TheExporter\Admin\Components\UI;

$export_dir = WP_CONTENT_DIR . '/migration-exports';
$db_url = content_url( 'migration-exports/db.sql.gz' );
$files_url = content_url( 'migration-exports/files.tar' );
?>

<div class="te-grid te-grid--1">
	<?php
	ob_start();
	?>
	<p class="te-text-muted" style="margin-bottom: 20px;">
		<?php esc_html_e( 'Export your WordPress website database and wp-content files into two standard files (compressed database and raw files package). These files will be stored on your server, ready for download or manual copy.', 'the-exporter' ); ?>
	</p>

	<div class="te-status-panel te-status-panel--info" id="te-export-status-panel" style="margin-bottom: 20px;">
		<span id="te-export-status-text"><?php esc_html_e( 'Ready to generate backup.', 'the-exporter' ); ?></span>
	</div>

	<div class="te-actions">
		<?php UI::button( __( 'Generate Backup', 'the-exporter' ), 'primary', array( 'id' => 'te-start-export-btn', 'style' => 'font-size: 16px; padding: 12px 24px;' ) ); ?>
	</div>

	<div class="te-export-path te-mt-md" style="margin-top: 25px; border-top: 1px solid var(--te-border-color); padding-top: 20px;">
		<h4 style="margin-bottom: 10px;"><?php esc_html_e( 'Expected Backup Files:', 'the-exporter' ); ?></h4>
		<ul style="list-style: none; padding-left: 0; margin-bottom: 0;">
			<li style="margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
				<span><strong>db.sql.gz</strong> (Database Dump)</span>
				<code class="te-mono" style="font-size: 11px;"><?php echo esc_html( $export_dir . '/db.sql.gz' ); ?></code>
			</li>
			<li style="display: flex; align-items: center; justify-content: space-between;">
				<span><strong>files.tar</strong> (wp-content Files)</span>
				<code class="te-mono" style="font-size: 11px;"><?php echo esc_html( $export_dir . '/files.tar' ); ?></code>
			</li>
		</ul>
	</div>

	<div id="te-export-downloads-wrap" style="display: none; margin-top: 25px; border-top: 1px solid var(--te-border-color); padding-top: 20px;">
		<h4 style="margin-bottom: 15px; color: var(--te-success-color);"><?php esc_html_e( '✓ Backup Generated Successfully!', 'the-exporter' ); ?></h4>
		<div style="display: flex; gap: 15px;">
			<a href="<?php echo esc_url( $db_url ); ?>" class="te-btn te-btn--secondary" download style="flex: 1; text-align: center; text-decoration: none;">
				<?php esc_html_e( 'Download db.sql.gz', 'the-exporter' ); ?>
			</a>
			<a href="<?php echo esc_url( $files_url ); ?>" class="te-btn te-btn--secondary" download style="flex: 1; text-align: center; text-decoration: none;">
				<?php esc_html_e( 'Download files.tar', 'the-exporter' ); ?>
			</a>
		</div>
		<p class="te-text-muted te-mt-sm" style="margin-top: 10px; font-size: 12px; text-align: center;">
			<?php esc_html_e( 'Or copy these files directly using cPanel File Manager or FTP from the paths listed above.', 'the-exporter' ); ?>
		</p>
	</div>
	<?php
	UI::glass_card( __( 'Export Backup Package', 'the-exporter' ), ob_get_clean() );
	?>
</div>
