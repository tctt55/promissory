<?php
/**
 * Admin menu and shared screen helpers. Site administrators only
 * (manage_options).
 *
 *   Notes        list; one note (terms, balance, Schedule A, payments to
 *                come, files, activity); add / edit.
 *   Parties      lenders and borrowers, with signers for companies.
 *   AFR rates    the IRS table, fetched monthly or typed in.
 *   Settings     emails, defaults, the note template.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

define( 'PROM_CAP', 'manage_options' );

require_once PROM_PATH . 'admin/notes.php';
require_once PROM_PATH . 'admin/parties.php';
require_once PROM_PATH . 'admin/afr.php';
require_once PROM_PATH . 'admin/settings.php';
require_once PROM_PATH . 'admin/print.php';

/** The menu. */
function prom_admin_menu() {
	add_menu_page( __( 'Promissory Notes', 'promissory' ), __( 'Promissory', 'promissory' ), PROM_CAP, 'promissory', 'prom_notes_page', 'dashicons-media-text', 30 );
	add_submenu_page( 'promissory', __( 'Notes', 'promissory' ), __( 'Notes', 'promissory' ), PROM_CAP, 'promissory', 'prom_notes_page' );
	add_submenu_page( 'promissory', __( 'Parties', 'promissory' ), __( 'Parties', 'promissory' ), PROM_CAP, 'prom-parties', 'prom_parties_page' );
	add_submenu_page( 'promissory', __( 'AFR rates', 'promissory' ), __( 'AFR rates', 'promissory' ), PROM_CAP, 'prom-afr', 'prom_afr_page' );
	add_submenu_page( 'promissory', __( 'Settings', 'promissory' ), __( 'Settings', 'promissory' ), PROM_CAP, 'prom-settings', 'prom_settings_page' );
}
add_action( 'admin_menu', 'prom_admin_menu' );

/**
 * @param string $page promissory|prom-parties|prom-afr|prom-settings.
 * @param array  $args Query args.
 * @return string
 */
function prom_url( $page = 'promissory', $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
}

/** Stop unless the user is an administrator. */
function prom_require_cap() {
	if ( ! current_user_can( PROM_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'promissory' ), 403 );
	}
}

/**
 * Keep a message for the next screen.
 *
 * @param string $type success|error|warning|info.
 * @param string $text Plain text.
 */
function prom_flash( $type, $text ) {
	$key   = 'prom_flash_' . get_current_user_id();
	$all   = (array) get_transient( $key );
	$all[] = array(
		'type' => $type,
		'text' => $text,
	);
	set_transient( $key, array_filter( $all ), 120 );
}

/** Show kept messages. */
function prom_notices() {
	$key = 'prom_flash_' . get_current_user_id();
	$all = get_transient( $key );
	if ( ! is_array( $all ) ) {
		return;
	}
	delete_transient( $key );
	foreach ( $all as $m ) {
		echo '<div class="notice notice-' . esc_attr( $m['type'] ) . ' is-dismissible"><p>' . esc_html( $m['text'] ) . '</p></div>';
	}
}

/**
 * Redirect and stop.
 *
 * @param string $url URL.
 */
function prom_go( $url ) {
	wp_safe_redirect( $url );
	exit;
}

/** Styles and the small script for the screens. */
function prom_admin_assets( $hook ) {
	if ( false === strpos( (string) $hook, 'promissory' ) && false === strpos( (string) $hook, 'prom-' ) ) {
		return;
	}
	wp_enqueue_style( 'prom-admin', PROM_URL . 'admin/admin.css', array(), PROM_VERSION );
	wp_enqueue_script( 'prom-admin', PROM_URL . 'admin/admin.js', array(), PROM_VERSION, true );
}
add_action( 'admin_enqueue_scripts', 'prom_admin_assets' );

/**
 * A <select>.
 *
 * @param string $name    Name.
 * @param array  $choices value => label.
 * @param string $current Selected.
 * @param array  $attrs   Extra attributes.
 */
function prom_select( $name, $choices, $current, $attrs = array() ) {
	$a = '';
	foreach ( $attrs as $k => $v ) {
		$a .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
	}
	echo '<select name="' . esc_attr( $name ) . '"' . $a . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	foreach ( $choices as $v => $l ) {
		echo '<option value="' . esc_attr( $v ) . '"' . selected( (string) $current, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select>';
}

/**
 * The "email the parties" box.
 *
 * @param bool $on Ticked.
 */
function prom_notify_box( $on = null ) {
	$on = null === $on ? (bool) prom_settings()['notify_default'] : $on;
	echo '<label class="prom-notify"><input type="checkbox" name="notify" value="1"' . checked( $on, true, false ) . '> ' . esc_html__( 'Email the parties about this change', 'promissory' ) . '</label>';
}

/**
 * Should a change email go out? (box ticked and the note is not a draft)
 *
 * @param array $note Note.
 * @return bool
 */
function prom_should_notify( $note ) {
	return ! empty( $_POST['notify'] ) && $note && 'draft' !== $note['status']; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the caller.
}
