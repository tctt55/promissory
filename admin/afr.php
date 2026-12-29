<?php
/**
 * AFR rates screen: the monthly table, "Fetch from the IRS now", and a form
 * to type in or correct a month (a month typed in is never overwritten by a
 * fetch).
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/** The screen. */
function prom_afr_page() {
	prom_require_cap();
	$all   = prom_afr_all( true );
	$edit  = isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$edit  = preg_match( '/^\d{4}-\d{2}$/', $edit ) ? $edit . '-01' : '';
	$row   = $edit && isset( $all[ $edit ] ) ? $all[ $edit ] : array();
	$last  = get_option( 'prom_afr_last_fetch' );
	$terms = array(
		'short' => __( 'Short-term', 'promissory' ),
		'mid'   => __( 'Mid-term', 'promissory' ),
		'long'  => __( 'Long-term', 'promissory' ),
	);
	$comps = prom_choices( 'afr_comp' );
	?>
	<div class="wrap prom">
		<h1><?php esc_html_e( 'AFR rates', 'promissory' ); ?></h1>
		<?php prom_notices(); ?>
		<p><?php esc_html_e( 'IRS Applicable Federal Rates by month, used by notes linked to the AFR. The rate in effect for a date is that month\'s; if a month is missing, the latest earlier month is used and the note shows a warning.', 'promissory' ); ?>
			<a href="<?php echo esc_url( PROM_AFR_INDEX ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'IRS AFR rulings', 'promissory' ); ?></a></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="prom-inline">
			<input type="hidden" name="action" value="prom_afr_fetch">
			<?php wp_nonce_field( 'prom_afr_fetch' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Fetch from the IRS now', 'promissory' ); ?></button>
		</form>
		<?php if ( is_array( $last ) ) : ?>
			<span class="description">
				<?php
				/* translators: 1: date 2: result */
				echo esc_html( sprintf( __( 'Last fetch %1$s: %2$s', 'promissory' ), wp_date( 'n/j/Y g:i a', (int) $last['at'] ), $last['message'] ) );
				?>
			</span>
		<?php endif; ?>
		<p class="description"><?php echo prom_settings()['afr_fetch'] ? esc_html__( 'Checked every day; new months are added when the IRS publishes them (usually mid-month, for the next month).', 'promissory' ) : esc_html__( 'Automatic fetching is off (Settings).', 'promissory' ); ?></p>

		<?php if ( $all ) : ?>
			<table class="widefat striped prom-afr">
				<thead>
					<tr><th rowspan="2"><?php esc_html_e( 'Month', 'promissory' ); ?></th>
					<?php foreach ( $terms as $t ) : ?>
						<th colspan="4" class="prom-afr-term"><?php echo esc_html( $t ); ?></th>
					<?php endforeach; ?>
					<th rowspan="2"><?php esc_html_e( 'Source', 'promissory' ); ?></th><th rowspan="2"></th></tr>
					<tr>
					<?php foreach ( $terms as $t ) : ?>
						<?php foreach ( $comps as $c ) : ?>
							<th class="num"><small><?php echo esc_html( $c ); ?></small></th>
						<?php endforeach; ?>
					<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $all as $m => $r ) : ?>
					<tr>
						<td><strong><?php echo esc_html( prom_afr_month_label( $m ) ); ?></strong></td>
						<?php foreach ( prom_afr_columns() as $col ) : ?>
							<td class="num<?php echo 0 === strpos( $col, 'mid_' ) ? ' is-mid' : ''; ?>"><?php echo null === $r[ $col ] ? '—' : esc_html( rtrim( rtrim( $r[ $col ], '0' ), '.' ) . '%' ); ?></td>
						<?php endforeach; ?>
						<td><small><?php echo esc_html( 'irs' === $r['source'] ? ( $r['ruling'] ? $r['ruling'] : 'IRS' ) : __( 'Typed in', 'promissory' ) ); ?></small></td>
						<td><a href="<?php echo esc_url( prom_url( 'prom-afr', array( 'month' => substr( $m, 0, 7 ) ) ) . '#prom-afr-form' ); ?>"><?php esc_html_e( 'Edit', 'promissory' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p><?php esc_html_e( 'No rates yet. Fetch them, or type a month in below.', 'promissory' ); ?></p>
		<?php endif; ?>

		<h2 id="prom-afr-form"><?php echo $row ? esc_html( sprintf( /* translators: %s: month */ __( 'Correct %s', 'promissory' ), prom_afr_month_label( $edit ) ) ) : esc_html__( 'Type in a month', 'promissory' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="prom_afr_save">
			<?php wp_nonce_field( 'prom_afr_save' ); ?>
			<p><label><?php esc_html_e( 'Month', 'promissory' ); ?> <input type="month" name="month" required value="<?php echo esc_attr( $edit ? substr( $edit, 0, 7 ) : '' ); ?>"></label></p>
			<table class="widefat prom-afr-edit" style="max-width:720px">
				<thead><tr><th></th>
				<?php foreach ( $comps as $c ) : ?>
					<th><?php echo esc_html( $c ); ?></th>
				<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $terms as $tk => $t ) : ?>
					<tr><th><?php echo esc_html( $t ); ?></th>
					<?php foreach ( array_keys( $comps ) as $ck ) : ?>
						<td><input type="text" name="r[<?php echo esc_attr( $tk . '_' . $ck ); ?>]" class="small-text" value="<?php echo esc_attr( isset( $row[ $tk . '_' . $ck ] ) && null !== $row[ $tk . '_' . $ck ] ? rtrim( rtrim( $row[ $tk . '_' . $ck ], '0' ), '.' ) : '' ); ?>"> %</td>
					<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'From Table 1 of the month\'s revenue ruling. Fill in at least the ones your notes use. A month saved here is kept even when a fetch finds the same month.', 'promissory' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save month', 'promissory' ); ?></button></p>
		</form>
		<?php if ( $row ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this month? Notes will use the month before it.', 'promissory' ) ) ); ?>);">
				<input type="hidden" name="action" value="prom_afr_delete">
				<input type="hidden" name="month" value="<?php echo esc_attr( $edit ); ?>">
				<?php wp_nonce_field( 'prom_afr_delete' ); ?>
				<p><button type="submit" class="button-link prom-danger"><?php esc_html_e( 'Delete this month', 'promissory' ); ?></button></p>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

/** Fetch now. */
function prom_handle_afr_fetch() {
	prom_require_cap();
	check_admin_referer( 'prom_afr_fetch' );
	$r = prom_afr_fetch( 6 );
	prom_flash( $r['ok'] ? 'success' : 'error', $r['message'] );
	prom_go( prom_url( 'prom-afr' ) );
}
add_action( 'admin_post_prom_afr_fetch', 'prom_handle_afr_fetch' );

/** Save a month typed in. */
function prom_handle_afr_save() {
	prom_require_cap();
	check_admin_referer( 'prom_afr_save' );
	$m = isset( $_POST['month'] ) ? sanitize_text_field( wp_unslash( $_POST['month'] ) ) : '';
	$r = isset( $_POST['r'] ) && is_array( $_POST['r'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['r'] ) ) : array();
	$r = array_map(
		function ( $v ) {
			return trim( str_replace( '%', '', $v ) );
		},
		$r
	);
	$bad = array_filter(
		$r,
		function ( $v ) {
			return '' !== $v && ( ! is_numeric( $v ) || (float) $v < 0 || (float) $v > 30 );
		}
	);
	if ( ! preg_match( '/^\d{4}-\d{2}$/', $m ) || $bad || ! array_filter( $r, 'strlen' ) ) {
		prom_flash( 'error', __( 'Enter the month and at least one rate (percent, 0–30).', 'promissory' ) );
		prom_go( prom_url( 'prom-afr' ) );
	}
	$res = prom_afr_save( $m . '-01', $r, 'manual' );
	prom_log( null, 'afr', sprintf( /* translators: %s: month */ __( 'AFR for %s typed in', 'promissory' ), prom_afr_month_label( $m . '-01' ) ) );
	prom_flash( 'saved' === $res ? 'success' : 'error', 'saved' === $res ? __( 'Month saved.', 'promissory' ) : __( 'Not saved.', 'promissory' ) );
	prom_go( prom_url( 'prom-afr' ) );
}
add_action( 'admin_post_prom_afr_save', 'prom_handle_afr_save' );

/** Delete a month. */
function prom_handle_afr_delete() {
	global $wpdb;
	prom_require_cap();
	check_admin_referer( 'prom_afr_delete' );
	$m = isset( $_POST['month'] ) ? sanitize_text_field( wp_unslash( $_POST['month'] ) ) : '';
	if ( prom_parse_date( $m ) ) {
		$wpdb->delete( prom_table( 'afr' ), array( 'month' => $m ) );
		prom_flash( 'success', __( 'Month deleted.', 'promissory' ) );
	}
	prom_go( prom_url( 'prom-afr' ) );
}
add_action( 'admin_post_prom_afr_delete', 'prom_handle_afr_delete' );
