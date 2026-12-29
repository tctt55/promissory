<?php
/**
 * One daily WordPress cron event, 'prom_daily'. AFR fetching (afr.php),
 * payment reminders and yearly statements (mail.php) hook into it.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/** Schedule the daily event if it is not scheduled. */
function prom_cron_schedule() {
	if ( ! wp_next_scheduled( 'prom_daily' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 06:00' ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'daily', 'prom_daily' );
	}
}
add_action( 'init', 'prom_cron_schedule' );

/** Stop it when the plugin is deactivated. */
function prom_cron_clear() {
	wp_clear_scheduled_hook( 'prom_daily' );
}
