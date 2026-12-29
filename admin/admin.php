<?php
/**
 * Admin menu. For now only site administrators can open it (manage_options);
 * a role of its own can come with the features.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

define( 'PROM_CAP', 'manage_options' );

/** The Promissory menu. */
function prom_admin_menu() {
	add_menu_page(
		__( 'Promissory Notes', 'promissory' ),
		__( 'Promissory', 'promissory' ),
		PROM_CAP,
		'promissory',
		'prom_render_dashboard',
		'dashicons-media-text',
		30
	);
}
add_action( 'admin_menu', 'prom_admin_menu' );

/** Placeholder screen until the notes are built. */
function prom_render_dashboard() {
	if ( ! current_user_can( PROM_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'promissory' ), 403 );
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Promissory Notes', 'promissory' ); ?></h1>
		<p><?php esc_html_e( 'Notes, payment schedules and balances will appear here.', 'promissory' ); ?></p>
		<p class="description">
			<?php
			/* translators: 1: plugin version, 2: database version */
			echo esc_html( sprintf( __( 'Version %1$s · database %2$s', 'promissory' ), PROM_VERSION, get_option( 'prom_db_version', '—' ) ) );
			?>
		</p>
	</div>
	<?php
}
