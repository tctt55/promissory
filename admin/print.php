<?php
/**
 * Print pages (admin-post.php?action=prom_print): a page of its own, made to
 * print on letter paper or save as PDF from the browser.
 *
 *   what=note       The note, then Schedule A (blank lines to fill in by
 *                   hand, or filled in from the ledger with sched=filled).
 *   what=statement  Schedule A filled in, with totals; &year=YYYY for one year.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/** The print page. */
function prom_handle_print() {
	prom_require_cap();
	$id = isset( $_GET['note'] ) ? absint( $_GET['note'] ) : 0;
	check_admin_referer( 'prom_print_' . $id );
	$n = prom_note( $id );
	if ( ! $n ) {
		wp_die( esc_html__( 'Note not found.', 'promissory' ), 404 );
	}
	$what  = isset( $_GET['what'] ) && 'statement' === $_GET['what'] ? 'statement' : 'note';
	$sched = isset( $_GET['sched'] ) && 'filled' === $_GET['sched'] ? 'filled' : 'blank';
	$year  = isset( $_GET['year'] ) && preg_match( '/^\d{4}$/', (string) $_GET['year'] ) ? (string) $_GET['year'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- matched digits only.
	nocache_headers();
	prom_render_print( $n, $what, $sched, $year );
	exit;
}
add_action( 'admin_post_prom_print', 'prom_handle_print' );

/**
 * Print the page.
 *
 * @param array  $n     Note.
 * @param string $what  note|statement.
 * @param string $sched blank|filled (note).
 * @param string $year  YYYY or '' (statement).
 */
function prom_render_print( $n, $what, $sched = 'blank', $year = '' ) {
	$id    = (int) $n['id'];
	$f     = prom_template_fields( $n );
	$link  = function ( $args ) use ( $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?' . http_build_query( array_merge( array( 'action' => 'prom_print', 'note' => $id ), $args ) ) ), 'prom_print_' . $id );
	};
	// Running footer for every printed page, as a CSS string (page-margin box).
	$foot_css = str_replace( array( '\\', '"', "\r", "\n", '<' ), array( '\\\\', '\\"', ' ', ' ', '\\3C ' ), 'Promissory Note from ' . ( $n['maker']['name'] ?? '' ) . ' to ' . ( $n['payee']['name'] ?? '' ) );
	$title    = 'note' === $what ? 'Promissory Note ' . ( $n['maker']['name'] ?? '' ) . ' ' . $n['dated'] : 'Schedule A ' . ( $n['maker']['name'] ?? '' ) . ( $year ? ' ' . $year : '' );
	?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?php echo esc_html( $title ); ?></title>
<style>
	@page { size: letter; margin: 0.9in 1in 0.9in; @bottom-center { content: "<?php echo $foot_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped for a CSS string above. ?>"; font-family: "Times New Roman", Times, serif; font-size: 9pt; } }
	body { font-family: "Times New Roman", Times, serif; font-size: 12pt; line-height: 1.35; color: #000; margin: 0; }
	.prom-bar { font-family: -apple-system, Segoe UI, Arial, sans-serif; font-size: 13px; background: #f0f0f1; border-bottom: 1px solid #c3c4c7; padding: 8px 16px; position: sticky; top: 0; }
	.prom-bar a, .prom-bar button { margin-right: 12px; }
	.prom-bar .on { font-weight: 700; text-decoration: none; color: #000; }
	.prom-page { max-width: 6.5in; margin: 24px auto 60px; }
	.prom-title { text-align: center; font-size: 13pt; font-weight: normal; margin: 0 0 18px; }
	.prom-legend { font-weight: bold; text-align: justify; margin: 0 0 20px; }
	.prom-dated { display: flex; justify-content: space-between; }
	.prom-intro { text-indent: 0.5in; text-align: justify; }
	.prom-sections { padding-left: 0.5in; }
	.prom-sections > li { margin: 0 0 10px; text-align: justify; padding-left: 0.25in; }
	.prom-sections ol { margin: 6px 0 0; padding-left: 0.3in; }
	.prom-sections ol li { margin: 0 0 4px; }
	.prom-witness { margin-top: 18px; }
	.prom-signature { margin: 36px 0 0 3.2in; break-inside: avoid; page-break-inside: avoid; }
	.prom-witness { break-after: avoid; page-break-after: avoid; }
	.prom-sig-line { border-bottom: 1px solid #000; height: 36px; margin-bottom: 4px; }
	.prom-sig-name, .prom-sig-maker { margin: 0; }
	.prom-break { page-break-before: always; break-before: page; }
	.prom-sched { width: 100%; border-collapse: collapse; font-size: 9.5pt; font-family: Arial, Helvetica, sans-serif; }
	.prom-sched th, .prom-sched td { border: 1px solid #000; padding: 3px 5px; vertical-align: bottom; }
	.prom-sched thead tr:first-child th { font-size: 11pt; }
	.prom-sched td:nth-child(n+3) { text-align: right; white-space: nowrap; }
	.prom-sched tr.is-blank td { height: 18px; }
	.prom-sched tr.is-year_end td, .prom-sched tr.is-due_year_end td { background: #f3f3f3; }
	.prom-summary { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; border-collapse: collapse; margin: 0 0 14px; }
	.prom-summary td { padding: 2px 16px 2px 0; }
	.prom-summary td + td { text-align: right; font-weight: 600; }
	h2.prom-h { font-size: 13pt; text-align: center; margin: 0 0 4px; }
	p.prom-sub { text-align: center; margin: 0 0 14px; font-size: 10pt; }
	.prom-foot { text-align: center; font-size: 9pt; margin-top: 28px; }
	@media print {
		.prom-bar { display: none; }
		.prom-page { margin: 0; max-width: none; }
		/* .prom-foot { position: fixed; bottom: -0.55in; left: 0; right: 0; margin: 0; } -- replaced by the @page footer */
		.prom-foot { display: none; }
	}
</style>
</head>
<body>
<div class="prom-bar">
	<button type="button" onclick="window.print()"><?php esc_html_e( 'Print / save as PDF', 'promissory' ); ?></button>
	<?php if ( 'note' === $what ) : ?>
		<?php esc_html_e( 'Schedule A:', 'promissory' ); ?>
		<a class="<?php echo 'blank' === $sched ? 'on' : ''; ?>" href="<?php echo esc_url( $link( array( 'what' => 'note' ) ) ); ?>"><?php esc_html_e( 'blank lines', 'promissory' ); ?></a>
		<a class="<?php echo 'filled' === $sched ? 'on' : ''; ?>" href="<?php echo esc_url( $link( array( 'what' => 'note', 'sched' => 'filled' ) ) ); ?>"><?php esc_html_e( 'filled in', 'promissory' ); ?></a>
	<?php else : ?>
		<a class="<?php echo $year ? '' : 'on'; ?>" href="<?php echo esc_url( $link( array( 'what' => 'statement' ) ) ); ?>"><?php esc_html_e( 'All years', 'promissory' ); ?></a>
		<?php
		$l0 = prom_ledger( $n );
		foreach ( array_keys( $l0->years ) as $y ) {
			echo '<a class="' . ( (string) $y === $year ? 'on' : '' ) . '" href="' . esc_url( $link( array( 'what' => 'statement', 'year' => $y ) ) ) . '">' . esc_html( $y ) . '</a>';
		}
		?>
	<?php endif; ?>
	<?php if ( 'draft' === $n['status'] ) : ?>
		<strong style="color:#b32d2e"><?php esc_html_e( 'Draft', 'promissory' ); ?></strong>
	<?php endif; ?>
</div>
<div class="prom-page">
	<?php if ( 'note' === $what ) : ?>
		<?php echo prom_note_html( $n ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template is kses-filtered on save; fields escaped in prom_template_fields(). ?>
		<div class="prom-break"></div>
		<?php
		$l = 'filled' === $sched ? prom_ledger( $n ) : null;
		echo prom_schedule_a_html( $n, $l, array( 'blank' => 32 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		?>
	<?php else : ?>
		<?php
		$to = $year ? min( $year . '-12-31', current_time( 'Y-m-d' ) ) : current_time( 'Y-m-d' );
		$l  = prom_ledger( $n, $year && $year . '-12-31' < current_time( 'Y-m-d' ) ? $year . '-12-31' : null );
		?>
		<h2 class="prom-h"><?php echo esc_html( $year ? sprintf( /* translators: %s: year */ __( 'Statement for %s', 'promissory' ), $year ) : __( 'Statement', 'promissory' ) ); ?></h2>
		<p class="prom-sub"><?php echo esc_html( prom_note_name( $n ) . ' · ' . __( 'dated', 'promissory' ) . ' ' . prom_date( $n['dated'] ) ); ?><br><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'As of %s', 'promissory' ), prom_date( $to ) ) ); ?></p>
		<table class="prom-summary">
			<?php
			$y   = $year ? ( $l->years[ $year ] ?? null ) : null;
			$sum = array();
			if ( $y ) {
				$sum[ __( 'Advanced during the year', 'promissory' ) ] = $y['advanced'];
				$sum[ __( 'Interest for the year', 'promissory' ) ]    = $y['interest'];
				$sum[ __( 'Interest paid', 'promissory' ) ]            = $y['interest_paid'];
				$sum[ __( 'Principal paid', 'promissory' ) ]           = $y['principal_paid'];
			} else {
				$sum[ __( 'Total advanced', 'promissory' ) ]       = $l->totals['advanced'];
				$sum[ __( 'Total interest', 'promissory' ) ]       = $l->totals['interest'];
				$sum[ __( 'Interest paid', 'promissory' ) ]        = $l->totals['interest_paid'];
				$sum[ __( 'Principal paid', 'promissory' ) ]       = $l->totals['principal_paid'];
			}
			$sum[ __( 'Principal balance', 'promissory' ) ]       = $l->principal();
			$sum[ __( 'Unpaid accrued interest', 'promissory' ) ] = $l->accrued;
			foreach ( $sum as $k => $v ) {
				echo '<tr><td>' . esc_html( $k ) . '</td><td>' . esc_html( prom_money( $v ) ) . '</td></tr>';
			}
			?>
		</table>
		<?php
		echo prom_schedule_a_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			$n,
			$l,
			array(
				'from'  => $year ? $year . '-01-01' : null,
				'to'    => $year ? $year . '-12-31' : null,
				'blank' => 0,
			)
		);
		?>
	<?php endif; ?>
	<p class="prom-foot"><?php echo $f['{footer}']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in prom_template_fields(). ?></p>
</div>
</body>
</html>
	<?php
}
