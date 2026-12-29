<?php
/**
 * Database installer: creates and upgrades the plugin's tables.
 *
 *   prom_parties   Lenders and borrowers: individuals or companies.
 *   prom_signers   People who sign for a company, with their title
 *                  (capacity, e.g. "Manager of X GP, LLC, General Partner of X, LP").
 *   prom_notes     One row per note: parties, amount, rate, day count,
 *                  interest and principal schedules, maturity.
 *   prom_entries   The ledger (Schedule A): advances, payments, adjustments.
 *                  Interest is never stored; it is worked out from the entries.
 *   prom_afr       IRS Applicable Federal Rates by month (fetched or by hand).
 *   prom_files     Signed copies and other files (kept private).
 *   prom_log       What changed and every email sent.
 *
 * Bump PROM_DB_VERSION whenever a table definition changes (comment out the
 * old define and note what changed). dbDelta adds tables and columns but
 * never drops them.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

define( 'PROM_DB_VERSION', '1.0.0' ); // 1.0.0: parties, signers, notes, entries, AFR, files, log.

/**
 * @param string $name Table key.
 * @return string
 */
function prom_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'prom_' . $name;
}

/**
 * Runs when the plugin is activated.
 */
function prom_install() {
	prom_create_tables();
	prom_private_dir(); // Folder for signed copies, closed to the web (includes/files.php).
	update_option( 'prom_db_version', PROM_DB_VERSION );
}

/**
 * Create or update every table.
 */
function prom_create_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();

	dbDelta(
		'CREATE TABLE ' . prom_table( 'parties' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(20) NOT NULL DEFAULT 'individual',
  name varchar(200) NOT NULL,
  entity_type varchar(60) DEFAULT NULL,
  address text DEFAULT NULL,
  email varchar(200) DEFAULT NULL,
  phone varchar(40) DEFAULT NULL,
  notes text DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY name (name(50))
) {$c};"
	);
	dbDelta(
		'CREATE TABLE ' . prom_table( 'signers' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  party_id bigint(20) unsigned NOT NULL,
  name varchar(200) NOT NULL,
  title text DEFAULT NULL,
  email varchar(200) DEFAULT NULL,
  sort int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY party_id (party_id)
) {$c};"
	);
	dbDelta(
		'CREATE TABLE ' . prom_table( 'notes' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(200) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'draft',
  dated date DEFAULT NULL,
  maker_id bigint(20) unsigned NOT NULL,
  maker_signer_id bigint(20) unsigned DEFAULT NULL,
  payee_id bigint(20) unsigned NOT NULL,
  principal decimal(15,2) NOT NULL DEFAULT 0,
  advances tinyint(1) NOT NULL DEFAULT 0,
  credit_limit decimal(15,2) DEFAULT NULL,
  maturity_date date DEFAULT NULL,
  rate_type varchar(10) NOT NULL DEFAULT 'fixed',
  fixed_rate decimal(7,4) DEFAULT NULL,
  afr_term varchar(10) NOT NULL DEFAULT 'mid',
  afr_comp varchar(12) NOT NULL DEFAULT 'annual',
  afr_pct decimal(6,2) NOT NULL DEFAULT 100,
  rate_min decimal(7,4) DEFAULT NULL,
  rate_max decimal(7,4) DEFAULT NULL,
  rate_set varchar(10) NOT NULL DEFAULT 'advance',
  day_count varchar(10) NOT NULL DEFAULT 'act365',
  compound varchar(10) NOT NULL DEFAULT 'none',
  interest_freq varchar(10) NOT NULL DEFAULT 'annual',
  interest_first date DEFAULT NULL,
  principal_type varchar(15) NOT NULL DEFAULT 'lump',
  pay_freq varchar(10) NOT NULL DEFAULT 'annual',
  pay_first date DEFAULT NULL,
  pay_amount decimal(15,2) DEFAULT NULL,
  amort_years decimal(5,2) DEFAULT NULL,
  grace_days int(11) NOT NULL DEFAULT 30,
  governing_law varchar(60) DEFAULT NULL,
  venue varchar(150) DEFAULT NULL,
  legend tinyint(1) NOT NULL DEFAULT 1,
  extra_terms text DEFAULT NULL,
  notes text DEFAULT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY maker_id (maker_id),
  KEY payee_id (payee_id),
  KEY status (status)
) {$c};"
	);
	dbDelta(
		'CREATE TABLE ' . prom_table( 'entries' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  note_id bigint(20) unsigned NOT NULL,
  entry_date date NOT NULL,
  type varchar(12) NOT NULL,
  amount decimal(15,2) NOT NULL DEFAULT 0,
  alloc varchar(10) NOT NULL DEFAULT 'auto',
  to_interest decimal(15,2) DEFAULT NULL,
  to_principal decimal(15,2) DEFAULT NULL,
  rate decimal(7,4) DEFAULT NULL,
  initial tinyint(1) NOT NULL DEFAULT 0,
  memo varchar(255) DEFAULT NULL,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY note_date (note_id,entry_date)
) {$c};"
	);
	dbDelta(
		'CREATE TABLE ' . prom_table( 'afr' ) . " (
  month date NOT NULL,
  short_annual decimal(6,3) DEFAULT NULL,
  short_semi decimal(6,3) DEFAULT NULL,
  short_quarterly decimal(6,3) DEFAULT NULL,
  short_monthly decimal(6,3) DEFAULT NULL,
  mid_annual decimal(6,3) DEFAULT NULL,
  mid_semi decimal(6,3) DEFAULT NULL,
  mid_quarterly decimal(6,3) DEFAULT NULL,
  mid_monthly decimal(6,3) DEFAULT NULL,
  long_annual decimal(6,3) DEFAULT NULL,
  long_semi decimal(6,3) DEFAULT NULL,
  long_quarterly decimal(6,3) DEFAULT NULL,
  long_monthly decimal(6,3) DEFAULT NULL,
  source varchar(10) NOT NULL DEFAULT 'manual',
  ruling varchar(40) DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (month)
) {$c};"
	);
	dbDelta(
		'CREATE TABLE ' . prom_table( 'files' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  note_id bigint(20) unsigned NOT NULL,
  kind varchar(20) NOT NULL DEFAULT 'signed',
  name varchar(200) NOT NULL,
  file_key varchar(200) NOT NULL,
  mime varchar(100) DEFAULT NULL,
  size bigint(20) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY note_id (note_id)
) {$c};"
	);
	dbDelta(
		'CREATE TABLE ' . prom_table( 'log' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  note_id bigint(20) unsigned DEFAULT NULL,
  kind varchar(20) NOT NULL,
  ref varchar(40) DEFAULT NULL,
  summary varchar(255) DEFAULT NULL,
  detail text DEFAULT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY note_kind (note_id,kind,ref)
) {$c};"
	);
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
