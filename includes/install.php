<?php
/**
 * Database installer: creates and upgrades the plugin's tables.
 *
 * Bump PROM_DB_VERSION whenever a table definition changes (comment out the
 * old define and note what changed). dbDelta adds tables and columns but
 * never drops them.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

define( 'PROM_DB_VERSION', '1.0.0' ); // 1.0.0: plugin set up (no tables yet).

/**
 * Runs when the plugin is activated.
 */
function prom_install() {
	prom_create_tables();
	update_option( 'prom_db_version', PROM_DB_VERSION );
}

/**
 * Create or update every table. Tables are added here as features are built.
 */
function prom_create_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate(); // phpcs:ignore -- used by the CREATE TABLE statements to come.
}

/**
 * Upgrade the tables after an update (plugins are not re-activated on update).
 */
function prom_maybe_upgrade() {
	$installed = get_option( 'prom_db_version' );
	if ( $installed === PROM_DB_VERSION ) {
		return;
	}
	prom_create_tables();
	update_option( 'prom_db_version', PROM_DB_VERSION );
}
add_action( 'plugins_loaded', 'prom_maybe_upgrade' );
