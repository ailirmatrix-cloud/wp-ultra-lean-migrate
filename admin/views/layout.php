<?php
/**
 * Admin layout shell.
 *
 * @package TheExporter
 *
 * @var string $title       Page title.
 * @var string $content     Page content.
 * @var string $active_page Active nav slug.
 */

defined( 'ABSPATH' ) || exit;

use TheExporter\Settings;

$nav_items = array(
	'migrate'  => array( 'label' => __( 'Migrate', 'the-exporter' ), 'url' => admin_url( 'admin.php?page=the-exporter-migrate' ) ),
	'advanced' => array( 'label' => __( 'Advanced', 'the-exporter' ), 'url' => admin_url( 'admin.php?page=the-exporter-advanced' ) ),
);
$layout_class = ! empty( $te_wizard_layout ) ? ' te-layout--wizard' : '';
?>
<div class="te-app" id="te-app">
	<header class="te-topbar te-glass-panel">
		<div class="te-topbar__brand">
			<svg class="te-topbar__logo" width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M12 3L3 9v12h6v-7h6v7h6V9L12 3z" stroke="currentColor" stroke-width="1.5"/></svg>
			<span class="te-topbar__title"><?php esc_html_e( 'The Exporter', 'the-exporter' ); ?></span>
		</div>
		<div class="te-topbar__meta">
			<span class="te-chip" id="te-env-wp">WP <?php echo esc_html( get_bloginfo( 'version' ) ); ?></span>
			<span class="te-chip" id="te-env-php">PHP <?php echo esc_html( PHP_VERSION ); ?></span>
		</div>
	</header>

	<div class="te-layout<?php echo esc_attr( $layout_class ); ?>">
		<nav class="te-sidebar te-glass-panel" aria-label="<?php esc_attr_e( 'The Exporter navigation', 'the-exporter' ); ?>">
			<ul class="te-sidebar__nav">
				<?php foreach ( $nav_items as $slug => $item ) : ?>
					<li>
						<a href="<?php echo esc_url( $item['url'] ); ?>"
							class="te-sidebar__link<?php echo $active_page === $slug ? ' te-sidebar__link--active' : ''; ?>">
							<?php echo esc_html( $item['label'] ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>

		<main class="te-main">
			<div class="te-page-header">
				<h1 class="te-page-title"><?php echo esc_html( $title ); ?></h1>
			</div>
			<div class="te-content">
				<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</main>
	</div>

	<footer class="te-footer te-glass-panel" style="display: flex; justify-content: space-between; font-size: 11px;">
		<span>
			<?php
			$free_space = function_exists( 'disk_free_space' ) ? @disk_free_space( WP_CONTENT_DIR ) : false;
			if ( false !== $free_space ) {
				printf( esc_html__( 'Free disk: %s', 'the-exporter' ), size_format( $free_space ) );
			} else {
				esc_html_e( 'Free disk: Unknown', 'the-exporter' );
			}
			?>
		</span>
		<span>
			<?php
			$tar = \TheExporter\Files\Tar::has_tar_cli() ? 'tar: CLI' : 'tar: PHP';
			$dump = \TheExporter\Database\Dumper::has_mysqldump() ? 'mysqldump: CLI' : 'mysqldump: PHP';
			$import = \TheExporter\Database\Importer::has_mysql_cli() ? 'mysql: CLI' : 'mysql: PHP';
			printf( esc_html__( 'Mode: %s | %s | %s', 'the-exporter' ), $tar, $dump, $import );
			?>
		</span>
	</footer>
</div>
