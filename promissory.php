<?php
/**
 * Plugin Name:       Promissory
 * Description:       Promissory notes and loans: who borrowed what, the terms, the payment schedule, payments received and the balance.
 * Version:           0.1.0
 * Author:            Thomas Thompson
 * Text Domain:       promissory
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Keep in step with "Version:" in the header above.
define( 'PROM_VERSION', '0.1.0' );
define( 'PROM_PATH', plugin_dir_path( __FILE__ ) );
define( 'PROM_URL', plugin_dir_url( __FILE__ ) );

/*
 * Updates: WordPress checks GitHub releases of tctt55/promissory and offers
 * "Update now" on the Plugins screen when a release has a higher version.
 * Each release needs the plugin zip (made by build.ps1) attached. The library
 * is the same one TroopPress and Neighborhood Cat use; it copes with all
 * three loading it.
 */
if ( is_readable( PROM_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once PROM_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';
	$prom_update_checker = YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
		'https://github.com/tctt55/promissory/',
		__FILE__,
		'promissory'
	);
	$prom_update_checker->getVcsApi()->enableReleaseAssets( '/promissory.*\.zip($|[?&#])/i' );
}

require_once PROM_PATH . 'includes/install.php';  // Tables and upgrades.
require_once PROM_PATH . 'includes/data.php';     // Parties, notes, entries, log, settings.
require_once PROM_PATH . 'includes/afr.php';      // IRS AFR table, fetched monthly.
require_once PROM_PATH . 'includes/engine.php';   // Interest, schedules, what is due.
require_once PROM_PATH . 'includes/document.php'; // The printable note and Schedule A.
require_once PROM_PATH . 'includes/files.php';    // Signed copies, kept private.
require_once PROM_PATH . 'includes/mail.php';     // Emails to the parties, reminders, statements.
require_once PROM_PATH . 'includes/cron.php';     // Daily: AFR, reminders, statements.

if ( is_admin() ) {
	require_once PROM_PATH . 'admin/admin.php'; // Admin menu and screens.
}

register_activation_hook( __FILE__, 'prom_install' );
register_deactivation_hook( __FILE__, 'prom_cron_clear' );
