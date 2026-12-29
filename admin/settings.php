<?php
/**
 * Settings: emails, reminders, statements, AFR fetching, note defaults and
 * the note template.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/** The screen. */
function prom_settings_page() {
	prom_require_cap();
	$s   = prom_settings();
	$tpl = '' !== trim( (string) $s['template'] ) ? $s['template'] : prom_default_template();
	?>
	<div class="wrap prom">
		<h1><?php esc_html_e( 'Promissory settings', 'promissory' ); ?></h1>
		<?php prom_notices(); ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="prom_settings_save">
			<?php wp_nonce_field( 'prom_settings' ); ?>

			<h2><?php esc_html_e( 'Emails', 'promissory' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'From', 'promissory' ); ?></th><td>
					<input type="text" name="from_name" class="regular-text" value="<?php echo esc_attr( $s['from_name'] ); ?>" placeholder="<?php esc_attr_e( 'Name', 'promissory' ); ?>">
					<input type="email" name="from_email" class="regular-text" value="<?php echo esc_attr( $s['from_email'] ); ?>" placeholder="<?php esc_attr_e( 'Email', 'promissory' ); ?>">
					<p class="description"><?php esc_html_e( 'Use an address on this site\'s domain so the emails are not marked as spam.', 'promissory' ); ?></p>
				</td></tr>
				<tr><th><?php esc_html_e( 'Also send to', 'promissory' ); ?></th><td><input type="text" name="copy_to" class="large-text" value="<?php echo esc_attr( $s['copy_to'] ); ?>" placeholder="you@example.com, accountant@example.com"><p class="description"><?php esc_html_e( 'Copies of every email (besides both parties and their signers).', 'promissory' ); ?></p></td></tr>
				<tr><th><?php esc_html_e( 'On changes', 'promissory' ); ?></th><td><label><input type="checkbox" name="notify_default" value="1"<?php checked( $s['notify_default'] ); ?>> <?php esc_html_e( 'Tick "Email the parties" by default when saving', 'promissory' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'Payment reminders', 'promissory' ); ?></th><td><label><input type="checkbox" name="reminders" value="1"<?php checked( $s['reminders'] ); ?>> <?php esc_html_e( 'Send', 'promissory' ); ?></label> <input type="number" name="reminder_days" min="0" max="90" class="small-text" value="<?php echo (int) $s['reminder_days']; ?>"> <?php esc_html_e( 'days before each payment is due', 'promissory' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Yearly statements', 'promissory' ); ?></th><td><label><input type="checkbox" name="statements" value="1"<?php checked( $s['statements'] ); ?>> <?php esc_html_e( 'In January, email last year\'s Schedule A, interest and balance', 'promissory' ); ?></label></td></tr>
			</table>

			<h2><?php esc_html_e( 'AFR', 'promissory' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Fetch automatically', 'promissory' ); ?></th><td><label><input type="checkbox" name="afr_fetch" value="1"<?php checked( $s['afr_fetch'] ); ?>> <?php esc_html_e( 'Check the IRS every day for a missing month', 'promissory' ); ?></label></td></tr>
			</table>

			<h2><?php esc_html_e( 'New notes', 'promissory' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Governing law (state)', 'promissory' ); ?></th><td><input type="text" name="governing_law" value="<?php echo esc_attr( $s['governing_law'] ); ?>"></td></tr>
				<tr><th><?php esc_html_e( 'Venue', 'promissory' ); ?></th><td><input type="text" name="venue" class="regular-text" value="<?php echo esc_attr( $s['venue'] ); ?>"></td></tr>
			</table>

			<h2><?php esc_html_e( 'Note template', 'promissory' ); ?></h2>
			<p class="description"><?php esc_html_e( 'HTML for the printed note. The default follows a common family and business note; have it reviewed by your own attorney. Fields:', 'promissory' ); ?>
				<code><?php echo esc_html( implode( ' ', array_keys( prom_template_fields( prom_sample_note() ) ) ) ); ?></code></p>
			<textarea name="template" rows="24" class="large-text code"><?php echo esc_textarea( $tpl ); ?></textarea>
			<p><label><input type="checkbox" name="reset_template" value="1"> <?php esc_html_e( 'Go back to the default template', 'promissory' ); ?></label></p>

			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'promissory' ); ?></button></p>
		</form>
	</div>
	<?php
}

/**
 * A made-up note, for listing template fields.
 *
 * @return array
 */
function prom_sample_note() {
	return array(
		'principal'       => 100000,
		'dated'           => current_time( 'Y-m-d' ),
		'maturity_date'   => gmdate( 'Y-m-d', strtotime( '+5 years' ) ),
		'maker'           => array( 'name' => 'Borrower', 'kind' => 'individual', 'signers' => array() ),
		'payee'           => array( 'name' => 'Lender', 'kind' => 'individual', 'signers' => array() ),
		'maker_signer_id' => null,
		'advances'        => 0,
		'credit_limit'    => null,
		'rate_type'       => 'fixed',
		'fixed_rate'      => 5,
		'afr_term'        => 'mid',
		'afr_comp'        => 'annual',
		'afr_pct'         => 100,
		'rate_min'        => null,
		'rate_max'        => null,
		'rate_set'        => 'note',
		'day_count'       => 'act365',
		'compound'        => 'none',
		'interest_freq'   => 'annual',
		'interest_first'  => current_time( 'Y' ) . '-12-31',
		'principal_type'  => 'lump',
		'pay_freq'        => 'annual',
		'pay_first'       => null,
		'pay_amount'      => null,
		'amort_years'     => null,
		'grace_days'      => 30,
		'governing_law'   => 'Texas',
		'venue'           => '',
		'legend'          => 1,
		'extra_terms'     => '',
	);
}

/** Save settings. */
function prom_handle_settings_save() {
	prom_require_cap();
	check_admin_referer( 'prom_settings' );
	$p   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below.
	$tpl = ! empty( $p['reset_template'] ) ? '' : wp_kses_post( (string) ( $p['template'] ?? '' ) );
	if ( trim( $tpl ) === trim( prom_default_template() ) ) {
		$tpl = ''; // Unchanged: keep following the default.
	}
	update_option(
		'prom_settings',
		array(
			'from_name'      => sanitize_text_field( $p['from_name'] ?? '' ),
			'from_email'     => sanitize_email( $p['from_email'] ?? '' ),
			'copy_to'        => sanitize_text_field( $p['copy_to'] ?? '' ),
			'notify_default' => empty( $p['notify_default'] ) ? 0 : 1,
			'reminders'      => empty( $p['reminders'] ) ? 0 : 1,
			'reminder_days'  => max( 0, min( 90, (int) ( $p['reminder_days'] ?? 15 ) ) ),
			'statements'     => empty( $p['statements'] ) ? 0 : 1,
			'afr_fetch'      => empty( $p['afr_fetch'] ) ? 0 : 1,
			'governing_law'  => sanitize_text_field( $p['governing_law'] ?? '' ),
			'venue'          => sanitize_text_field( $p['venue'] ?? '' ),
			'template'       => $tpl,
		),
		false
	);
	prom_flash( 'success', __( 'Settings saved.', 'promissory' ) );
	prom_go( prom_url( 'prom-settings' ) );
}
add_action( 'admin_post_prom_settings_save', 'prom_handle_settings_save' );
