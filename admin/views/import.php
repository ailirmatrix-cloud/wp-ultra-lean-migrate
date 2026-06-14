<?php
/**
 * Simplified Import view template.
 *
 * @package TheExporter
 */

defined( 'ABSPATH' ) || exit;

use TheExporter\Admin\Components\UI;

$import_dir = WP_CONTENT_DIR . '/migration-imports';
?>

<div class="te-grid te-grid--1">
	<?php
	ob_start();
	?>
	<p class="te-text-muted" style="margin-bottom: 20px;">
		<?php esc_html_e( 'Restore your website database and files from a local backup package. Copy the two backup files into the folder below, then click check and import.', 'the-exporter' ); ?>
	</p>

	<div class="te-status-panel te-status-panel--info" id="te-import-status-panel" style="margin-bottom: 20px;">
		<span id="te-import-status-text"><?php esc_html_e( 'Checking for backup files on server...', 'the-exporter' ); ?></span>
	</div>

	<div id="te-import-ready-wrap" style="display: none; margin-bottom: 20px; border-bottom: 1px solid var(--te-border-color); padding-bottom: 20px;">
		<div style="margin-bottom: 20px;">
			<label class="te-label" for="te-import-old-url" style="display: block; margin-bottom: 8px; font-weight: bold;">
				<?php esc_html_e( 'Old Website URL (for search & replace)', 'the-exporter' ); ?>
			</label>
			<input type="url" class="te-input" id="te-import-old-url" value="" placeholder="https://old-domain.com" style="width: 100%;" autocomplete="off" />
			<p class="te-text-muted" style="font-size: 11px; margin-top: 5px;">
				<?php esc_html_e( 'Optional. Enter the original domain of the exported site to replace it with the new domain throughout the database.', 'the-exporter' ); ?>
			</p>
		</div>

		<div class="te-actions">
			<?php UI::button( __( 'Start Import', 'the-exporter' ), 'primary', array( 'id' => 'te-start-import-btn', 'style' => 'font-size: 16px; padding: 12px 24px; width: 100%;' ) ); ?>
		</div>
	</div>

	<div class="te-actions" id="te-import-check-wrap">
		<?php UI::button( __( 'Check Uploaded Files', 'the-exporter' ), 'secondary', array( 'id' => 'te-check-files-btn' ) ); ?>
	</div>

	<div class="te-export-path te-mt-md" style="margin-top: 25px; border-top: 1px solid var(--te-border-color); padding-top: 20px;">
		<h4 style="margin-bottom: 10px;"><?php esc_html_e( 'Upload Folder Location:', 'the-exporter' ); ?></h4>
		<code class="te-mono" style="font-size: 11px; display: block; padding: 10px; background: rgba(0,0,0,0.05); border-radius: 4px;"><?php echo esc_html( $import_dir ); ?></code>
		<p class="te-text-muted" style="font-size: 11px; margin-top: 8px;">
			<?php esc_html_e( 'Upload "db.sql.gz" and "files.tar" directly into this folder via cPanel File Manager or FTP, then click Check Uploaded Files.', 'the-exporter' ); ?>
		</p>
	</div>
	<?php
	UI::glass_card( __( 'Import Backup Package', 'the-exporter' ), ob_get_clean() );
	?>
</div>
