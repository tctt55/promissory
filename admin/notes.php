<?php
/**
 * Notes: the list, one note, add / edit, and their handlers.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/** Router for admin.php?page=promissory. */
function prom_notes_page() {
	prom_require_cap();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- screen choice only.
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
	$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	// phpcs:enable
	echo '<div class="wrap prom">';
	if ( 'edit' === $action || 'new' === $action ) {
		prom_note_form( 'new' === $action ? 0 : $id );
	} elseif ( 'view' === $action && $id ) {
		prom_note_view( $id );
	} else {
		prom_notes_list();
	}
	echo '</div>';
}

/** The list. */
function prom_notes_list() {
	$status = prom_choices( 'status' );
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Promissory Notes', 'promissory' ); ?></h1>
	<a href="<?php echo esc_url( prom_url( 'promissory', array( 'action' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add note', 'promissory' ); ?></a>
	<hr class="wp-header-end">
	<?php prom_notices(); ?>
	<?php
	$notes = prom_notes();
	if ( ! prom_parties() ) {
		echo '<p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Start by adding the lenders and borrowers on <a href="%s">Parties</a>.', 'promissory' ), esc_url( prom_url( 'prom-parties', array( 'action' => 'new' ) ) ) ) ) . '</p>';
	}
	if ( ! $notes ) {
		echo '<p>' . esc_html__( 'No notes yet.', 'promissory' ) . '</p>';
		return;
	}
	?>
	<table class="widefat striped prom-list">
		<thead><tr>
			<th><?php esc_html_e( 'Note', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Borrower', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Lender', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Dated', 'promissory' ); ?></th>
			<th class="num"><?php esc_html_e( 'Principal owed', 'promissory' ); ?></th>
			<th class="num"><?php esc_html_e( 'Unpaid interest', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Rate', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Next payment', 'promissory' ); ?></th>
			<th><?php esc_html_e( 'Status', 'promissory' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $notes as $row ) : ?>
			<?php
			$n  = prom_note( (int) $row['id'] );
			$l  = prom_ledger( $n );
			$st = prom_status( $n, $l );
			?>
			<tr>
				<td><a href="<?php echo esc_url( prom_url( 'promissory', array( 'action' => 'view', 'id' => (int) $n['id'] ) ) ); ?>"><strong><?php echo esc_html( prom_note_name( $n ) ); ?></strong></a></td>
				<td><?php echo esc_html( $row['maker_name'] ); ?></td>
				<td><?php echo esc_html( $row['payee_name'] ); ?></td>
				<td><?php echo esc_html( prom_date( $n['dated'], 'n/j/Y' ) ); ?></td>
				<td class="num"><?php echo esc_html( prom_money( $l->principal() ) ); ?></td>
				<td class="num"><?php echo esc_html( prom_money( $l->accrued ) ); ?></td>
				<td><?php echo esc_html( prom_rate_label( $l ) ); ?></td>
				<td>
					<?php
					if ( $st['late'] > 0.004 ) {
						/* translators: %s: amount */
						echo '<span class="prom-badge is-late">' . esc_html( sprintf( __( 'Late: %s', 'promissory' ), prom_money( $st['late'] ) ) ) . '</span><br>';
					} elseif ( $st['due_now'] > 0.004 ) {
						/* translators: %s: amount */
						echo '<span class="prom-badge is-due">' . esc_html( sprintf( __( 'Due: %s', 'promissory' ), prom_money( $st['due_now'] ) ) ) . '</span><br>';
					}
					echo $st['next'] ? esc_html( prom_date( $st['next']['date'], 'n/j/Y' ) . ' · ' . prom_money( $st['next']['total'] ) ) : '—';
					?>
				</td>
				<td><span class="prom-badge is-<?php echo esc_attr( $n['status'] ); ?>"><?php echo esc_html( $status[ $n['status'] ] ?? $n['status'] ); ?></span></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * Terms in plain words, for the note screen.
 *
 * @param array $n Note.
 * @return array label => text
 */
function prom_terms_summary( $n ) {
	$c   = 'prom_choices';
	$out = array();
	$out[ __( 'Rate', 'promissory' ) ]      = ucfirst( prom_rate_clause( $n ) ) . '.';
	$out[ __( 'Day count', 'promissory' ) ] = $c( 'day_count' )[ $n['day_count'] ];
	$out[ __( 'Unpaid interest compounds', 'promissory' ) ] = $c( 'compound' )[ $n['compound'] ];
	$items = array();
	if ( preg_match_all( '#<li>(.*?)</li>#s', prom_payment_items( $n ), $m ) ) {
		$items = array_map( 'html_entity_decode', $m[1] );
	}
	$out[ __( 'Payments', 'promissory' ) ] = implode( "\n", $items );
	if ( $n['advances'] ) {
		$out[ __( 'Future advances', 'promissory' ) ] = __( 'Allowed', 'promissory' ) . ( (float) $n['credit_limit'] > 0 ? ' · ' . sprintf( /* translators: %s: amount */ __( 'up to %s outstanding', 'promissory' ), prom_money( $n['credit_limit'] ) ) : '' );
	}
	/* translators: %d: days */
	$out[ __( 'Default', 'promissory' ) ] = sprintf( __( 'A payment more than %d days late', 'promissory' ), (int) $n['grace_days'] );
	return $out;
}

/**
 * One note.
 *
 * @param int $id Note.
 */
function prom_note_view( $id ) {
	$n = prom_note( $id );
	if ( ! $n ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Note not found.', 'promissory' ) . '</p></div>';
		return;
	}
	$l       = prom_ledger( $n );
	$st      = prom_status( $n, $l );
	$entries = array();
	foreach ( prom_entries( $id ) as $e ) {
		$entries[ (int) $e['id'] ] = $e;
	}
	$edit    = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$editing = $edit && isset( $entries[ $edit ] ) ? $entries[ $edit ] : null;
	$status  = prom_choices( 'status' );
	$labels  = prom_row_labels();
	$print   = function ( $what, $extra = array() ) use ( $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?' . http_build_query( array_merge( array( 'action' => 'prom_print', 'note' => $id, 'what' => $what ), $extra ) ) ), 'prom_print_' . $id );
	};
	?>
	<p class="prom-back"><a href="<?php echo esc_url( prom_url() ); ?>">← <?php esc_html_e( 'Notes', 'promissory' ); ?></a></p>
	<h1 class="wp-heading-inline"><?php echo esc_html( prom_note_name( $n ) ); ?></h1>
	<span class="prom-badge is-<?php echo esc_attr( $n['status'] ); ?>"><?php echo esc_html( $status[ $n['status'] ] ); ?></span>
	<a class="page-title-action" href="<?php echo esc_url( prom_url( 'promissory', array( 'action' => 'edit', 'id' => $id ) ) ); ?>"><?php esc_html_e( 'Edit terms', 'promissory' ); ?></a>
	<a class="page-title-action" target="_blank" href="<?php echo esc_url( $print( 'note' ) ); ?>"><?php esc_html_e( 'Print note', 'promissory' ); ?></a>
	<a class="page-title-action" target="_blank" href="<?php echo esc_url( $print( 'statement' ) ); ?>"><?php esc_html_e( 'Print Schedule A', 'promissory' ); ?></a>
	<hr class="wp-header-end">
	<?php prom_notices(); ?>
	<?php foreach ( $l->warnings as $w ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html( $w ); ?></p></div>
	<?php endforeach; ?>

	<div class="prom-cards">
		<div class="prom-card"><span><?php esc_html_e( 'Principal owed', 'promissory' ); ?></span><strong><?php echo esc_html( prom_money( $l->principal() ) ); ?></strong></div>
		<div class="prom-card"><span><?php esc_html_e( 'Unpaid interest', 'promissory' ); ?></span><strong><?php echo esc_html( prom_money( $l->accrued ) ); ?></strong></div>
		<div class="prom-card"><span><?php /* translators: %s: date */ echo esc_html( sprintf( __( 'Payoff %s', 'promissory' ), prom_date( $l->day, 'n/j/Y' ) ) ); ?></span><strong><?php echo esc_html( prom_money( $st['payoff'] ) ); ?></strong></div>
		<div class="prom-card"><span><?php esc_html_e( 'Rate now', 'promissory' ); ?></span><strong><?php echo esc_html( prom_rate_label( $l ) ); ?></strong></div>
		<div class="prom-card"><span><?php esc_html_e( 'Next payment', 'promissory' ); ?></span><strong><?php echo $st['next'] ? esc_html( prom_money( $st['next']['total'] ) ) : '—'; ?></strong><?php echo $st['next'] ? '<em>' . esc_html( prom_date( $st['next']['date'] ) ) . '</em>' : ''; ?></div>
		<?php if ( $st['late'] > 0.004 ) : ?>
			<div class="prom-card is-late"><span><?php esc_html_e( 'Late', 'promissory' ); ?></span><strong><?php echo esc_html( prom_money( $st['late'] ) ); ?></strong><em><?php /* translators: %d: days */ echo esc_html( sprintf( __( 'more than %d days past due', 'promissory' ), (int) $n['grace_days'] ) ); ?></em></div>
		<?php elseif ( $st['due_now'] > 0.004 ) : ?>
			<div class="prom-card is-due"><span><?php esc_html_e( 'Due now', 'promissory' ); ?></span><strong><?php echo esc_html( prom_money( $st['due_now'] ) ); ?></strong></div>
		<?php endif; ?>
	</div>

	<div class="prom-cols">
		<div class="prom-panel">
			<h2><?php esc_html_e( 'Terms', 'promissory' ); ?></h2>
			<dl class="prom-dl">
				<dt><?php esc_html_e( 'Borrower (maker)', 'promissory' ); ?></dt><dd><?php echo esc_html( $n['maker']['name'] ?? '?' ); ?><?php echo prom_signer_line( $n ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></dd>
				<dt><?php esc_html_e( 'Lender (payee)', 'promissory' ); ?></dt><dd><?php echo esc_html( $n['payee']['name'] ?? '?' ); ?></dd>
				<dt><?php esc_html_e( 'Dated', 'promissory' ); ?></dt><dd><?php echo esc_html( prom_date( $n['dated'] ) ); ?></dd>
				<dt><?php esc_html_e( 'Principal', 'promissory' ); ?></dt><dd><?php echo esc_html( prom_money( $n['principal'] ) ); ?></dd>
				<dt><?php esc_html_e( 'Maturity', 'promissory' ); ?></dt><dd><?php echo esc_html( prom_date( $n['maturity_date'] ) ); ?></dd>
				<?php foreach ( prom_terms_summary( $n ) as $k => $v ) : ?>
					<dt><?php echo esc_html( $k ); ?></dt><dd><?php echo nl2br( esc_html( $v ) ); ?></dd>
				<?php endforeach; ?>
				<?php if ( $n['notes'] ) : ?>
					<dt><?php esc_html_e( 'Notes', 'promissory' ); ?></dt><dd><?php echo nl2br( esc_html( $n['notes'] ) ); ?></dd>
				<?php endif; ?>
			</dl>
		</div>

		<div class="prom-panel" id="prom-entry">
			<h2><?php echo $editing ? esc_html__( 'Edit entry', 'promissory' ) : esc_html__( 'Record an advance or payment', 'promissory' ); ?></h2>
			<?php prom_entry_form( $n, $editing ); ?>
		</div>
	</div>

	<div class="prom-panel">
		<h2><?php esc_html_e( 'Schedule A: advances and repayments', 'promissory' ); ?></h2>
		<?php if ( ! $l->rows ) : ?>
			<p><?php esc_html_e( 'Nothing recorded yet.', 'promissory' ); ?></p>
		<?php else : ?>
			<table class="widefat prom-sched-admin">
				<thead><tr>
					<th><?php esc_html_e( 'Date', 'promissory' ); ?></th>
					<th><?php esc_html_e( 'What', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Advance', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Rate', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Interest since last line', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Interest this year', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Unpaid interest', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Repayment', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Principal owed', 'promissory' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $l->rows as $r ) : ?>
					<tr class="is-<?php echo esc_attr( $r['kind'] ); ?>">
						<td><?php echo esc_html( prom_date( $r['date'], 'n/j/Y' ) ); ?></td>
						<td>
							<?php
							echo esc_html( $labels[ $r['kind'] ] ?? $r['kind'] );
							if ( 'payment' === $r['kind'] ) {
								/* translators: 1: interest 2: principal */
								echo '<br><small>' . esc_html( sprintf( __( '%1$s interest · %2$s principal', 'promissory' ), prom_money( $r['to_interest'] ), prom_money( $r['to_principal'] ) ) ) . '</small>';
							} elseif ( 'adjustment' === $r['kind'] || 'capitalized' === $r['kind'] ) {
								/* translators: 1: interest 2: principal */
								echo '<br><small>' . esc_html( sprintf( __( 'interest %1$s · principal %2$s', 'promissory' ), prom_money( $r['to_interest'] ), prom_money( $r['to_principal'] ) ) ) . '</small>';
							}
							if ( $r['memo'] ) {
								echo '<br><small>' . esc_html( $r['memo'] ) . '</small>';
							}
							?>
						</td>
						<td class="num"><?php echo $r['advance'] ? esc_html( prom_money( $r['advance'] ) ) : ''; ?></td>
						<td class="num"><?php echo null !== $r['rate'] ? esc_html( prom_pct( $r['rate'] ) ) : ''; ?></td>
						<td class="num"><?php echo esc_html( prom_money( $r['interest'] ) ); ?></td>
						<td class="num"><?php echo esc_html( prom_money( $r['interest_ytd'] ) ); ?></td>
						<td class="num"><?php echo esc_html( prom_money( $r['accrued'] ) ); ?></td>
						<td class="num"><?php echo $r['repayment'] ? esc_html( prom_money( $r['repayment'] ) ) : ''; ?></td>
						<td class="num"><?php echo esc_html( prom_money( $r['balance'] ) ); ?></td>
						<td class="prom-actions">
							<?php if ( $r['entry_id'] ) : ?>
								<a href="<?php echo esc_url( prom_url( 'promissory', array( 'action' => 'view', 'id' => $id, 'entry' => $r['entry_id'] ) ) . '#prom-entry' ); ?>"><?php esc_html_e( 'Edit', 'promissory' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Interest is worked out day by day from the entries and the terms; change an entry or the terms and every line is worked out again.', 'promissory' ); ?></p>
		<?php endif; ?>
	</div>

	<?php
	$proj = prom_projection( $n, $l );
	if ( $proj ) :
		?>
		<div class="prom-panel">
			<h2><?php esc_html_e( 'Payments to come', 'promissory' ); ?></h2>
			<p class="description"><?php esc_html_e( 'If each is paid in full on its date and nothing else changes. Interest on AFR-linked notes uses the latest rate on file.', 'promissory' ); ?></p>
			<table class="widefat striped prom-proj">
				<thead><tr>
					<th><?php esc_html_e( 'Due', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Interest', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Principal', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Total', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Principal after', 'promissory' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $proj as $i => $p ) : ?>
					<tr<?php echo $i >= 12 ? ' class="prom-more" hidden' : ''; ?>>
						<td><?php echo esc_html( prom_date( $p['date'], 'n/j/Y' ) ); ?></td>
						<td class="num"><?php echo esc_html( prom_money( $p['interest'] ) ); ?></td>
						<td class="num"><?php echo esc_html( prom_money( $p['principal'] ) ); ?></td>
						<td class="num"><strong><?php echo esc_html( prom_money( $p['total'] ) ); ?></strong></td>
						<td class="num"><?php echo esc_html( prom_money( $p['balance'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( count( $proj ) > 12 ) : ?>
				<p><button type="button" class="button-link" data-prom-more><?php /* translators: %d: count */ echo esc_html( sprintf( __( 'Show all %d', 'promissory' ), count( $proj ) ) ); ?></button></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $l->years ) : ?>
		<div class="prom-panel">
			<h2><?php esc_html_e( 'By year', 'promissory' ); ?></h2>
			<table class="widefat striped prom-years">
				<thead><tr>
					<th><?php esc_html_e( 'Year', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Advanced', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Interest earned', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Interest paid', 'promissory' ); ?></th>
					<th class="num"><?php esc_html_e( 'Principal paid', 'promissory' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $l->years as $y => $t ) : ?>
					<tr>
						<td><?php echo esc_html( $y ); ?><?php echo (string) $y === substr( $l->day, 0, 4 ) ? ' <small>(' . esc_html__( 'to date', 'promissory' ) . ')</small>' : ''; ?></td>
						<td class="num"><?php echo esc_html( prom_money( $t['advanced'] ) ); ?></td>
						<td class="num"><?php echo esc_html( prom_money( $t['interest'] ) ); ?></td>
						<td class="num"><?php echo esc_html( prom_money( $t['interest_paid'] ) ); ?></td>
						<td class="num"><?php echo esc_html( prom_money( $t['principal_paid'] ) ); ?></td>
						<td><a target="_blank" href="<?php echo esc_url( $print( 'statement', array( 'year' => $y ) ) ); ?>"><?php esc_html_e( 'Statement', 'promissory' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>

	<div class="prom-cols">
		<div class="prom-panel">
			<h2><?php esc_html_e( 'Signed copies and files', 'promissory' ); ?></h2>
			<?php $files = prom_files( $id ); ?>
			<?php if ( $files ) : ?>
				<ul class="prom-files">
					<?php foreach ( $files as $f ) : ?>
						<li>
							<a href="<?php echo esc_url( prom_file_url( $f ) ); ?>" target="_blank"><?php echo esc_html( $f['name'] ); ?></a>
							<small><?php echo esc_html( ( 'signed' === $f['kind'] ? __( 'Signed copy', 'promissory' ) : __( 'File', 'promissory' ) ) . ' · ' . size_format( (int) $f['size'] ) . ' · ' . get_date_from_gmt( $f['created_at'], 'n/j/Y' ) ); ?></small>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="prom-inline" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this file?', 'promissory' ) ) ); ?>);">
								<input type="hidden" name="action" value="prom_file_delete">
								<input type="hidden" name="note_id" value="<?php echo (int) $id; ?>">
								<input type="hidden" name="file_id" value="<?php echo (int) $f['id']; ?>">
								<?php wp_nonce_field( 'prom_file_delete_' . (int) $f['id'] ); ?>
								<button type="submit" class="button-link prom-danger"><?php esc_html_e( 'Delete', 'promissory' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'No signed copy yet. Print the note, sign it, then add the scan here.', 'promissory' ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="prom-upload">
				<input type="hidden" name="action" value="prom_file_upload">
				<input type="hidden" name="note_id" value="<?php echo (int) $id; ?>">
				<?php wp_nonce_field( 'prom_file_upload_' . $id ); ?>
				<p>
					<?php prom_select( 'kind', array( 'signed' => __( 'Signed copy', 'promissory' ), 'other' => __( 'Other file', 'promissory' ) ), 'signed' ); ?>
					<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required>
				</p>
				<p><?php prom_notify_box(); ?></p>
				<p><button type="submit" class="button"><?php esc_html_e( 'Add file', 'promissory' ); ?></button></p>
			</form>
		</div>

		<div class="prom-panel">
			<h2><?php esc_html_e( 'Activity and emails', 'promissory' ); ?></h2>
			<?php $log = prom_log_for( $id ); ?>
			<?php if ( ! $log ) : ?>
				<p><?php esc_html_e( 'Nothing yet.', 'promissory' ); ?></p>
			<?php else : ?>
				<ul class="prom-log">
					<?php foreach ( $log as $g ) : ?>
						<?php $u = $g['user_id'] ? get_userdata( (int) $g['user_id'] ) : null; ?>
						<li>
							<span class="prom-log-when"><?php echo esc_html( get_date_from_gmt( $g['created_at'], 'n/j/Y g:i a' ) ); ?></span>
							<span class="prom-log-kind is-<?php echo esc_attr( $g['kind'] ); ?>"><?php echo esc_html( $g['kind'] ); ?></span>
							<?php echo esc_html( $g['summary'] ); ?>
							<?php if ( $g['detail'] ) : ?>
								<br><small><?php echo esc_html( ( 'change' === $g['kind'] ? '' : __( 'To: ', 'promissory' ) ) . $g['detail'] ); ?></small>
							<?php endif; ?>
							<?php echo $u ? '<small> · ' . esc_html( $u->display_name ) . '</small>' : ''; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( ! $entries || 'draft' === $n['status'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this note, its entries and files? This cannot be undone.', 'promissory' ) ) ); ?>);">
			<input type="hidden" name="action" value="prom_note_delete">
			<input type="hidden" name="note_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'prom_note_delete_' . $id ); ?>
			<p><button type="submit" class="button-link prom-danger"><?php esc_html_e( 'Delete this note', 'promissory' ); ?></button></p>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * "Signed by Name, Title" under the maker.
 *
 * @param array $n Note.
 * @return string HTML.
 */
function prom_signer_line( $n ) {
	$m = $n['maker'];
	if ( ! $m || 'company' !== $m['kind'] ) {
		return '';
	}
	$s = $n['maker_signer_id'] && isset( $m['signers'][ (int) $n['maker_signer_id'] ] ) ? $m['signers'][ (int) $n['maker_signer_id'] ] : ( $m['signers'] ? reset( $m['signers'] ) : null );
	if ( ! $s ) {
		return '<br><small class="prom-warn">' . esc_html__( 'No signer on file for this company.', 'promissory' ) . '</small>';
	}
	/* translators: %s: signer */
	return '<br><small>' . esc_html( sprintf( __( 'Signed by %s', 'promissory' ), $s['name'] . ( $s['title'] ? ', ' . preg_replace( '/\s*\R\s*/', ' ', $s['title'] ) : '' ) ) ) . '</small>';
}

/**
 * The entry form (new or edit).
 *
 * @param array      $n Note.
 * @param array|null $e Entry being edited.
 */
function prom_entry_form( $n, $e = null ) {
	$type = $e ? $e['type'] : ( $n['advances'] || ! prom_entries( (int) $n['id'] ) ? 'advance' : 'payment' );
	$num  = function ( $v ) {
		return null === $v || '' === $v ? '' : number_format( (float) $v, 2, '.', '' );
	};
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="prom-entry-form" data-type="<?php echo esc_attr( $type ); ?>">
		<input type="hidden" name="action" value="prom_entry_save">
		<input type="hidden" name="note_id" value="<?php echo (int) $n['id']; ?>">
		<input type="hidden" name="entry_id" value="<?php echo $e ? (int) $e['id'] : 0; ?>">
		<?php wp_nonce_field( 'prom_entry_' . (int) $n['id'] ); ?>
		<p class="prom-row">
			<label><?php esc_html_e( 'Type', 'promissory' ); ?><br><?php prom_select( 'type', prom_choices( 'entry_type' ), $type, array( 'data-prom-type' => '1' ) ); ?></label>
			<label><?php esc_html_e( 'Date', 'promissory' ); ?><br><input type="date" name="entry_date" required value="<?php echo esc_attr( $e ? $e['entry_date'] : current_time( 'Y-m-d' ) ); ?>"></label>
			<label data-show="advance payment"><?php esc_html_e( 'Amount', 'promissory' ); ?><br><input type="text" name="amount" inputmode="decimal" class="prom-money" value="<?php echo esc_attr( $e && 'adjustment' !== $e['type'] ? $num( $e['amount'] ) : '' ); ?>" placeholder="0.00"></label>
		</p>
		<p class="prom-row" data-show="advance">
			<label><?php esc_html_e( 'Rate for this advance (optional)', 'promissory' ); ?><br><input type="text" name="rate" class="small-text" value="<?php echo esc_attr( $e && null !== $e['rate'] ? rtrim( rtrim( $e['rate'], '0' ), '.' ) : '' ); ?>" placeholder="%"></label>
			<span class="description"><?php esc_html_e( 'Leave blank to work it out from the note\'s terms and the AFR on file.', 'promissory' ); ?></span>
		</p>
		<p class="prom-row" data-show="payment">
			<label><input type="checkbox" name="alloc" value="manual" data-prom-alloc<?php checked( $e && 'manual' === $e['alloc'] ); ?>> <?php esc_html_e( 'Split by hand', 'promissory' ); ?></label>
			<label data-show-alloc><?php esc_html_e( 'Interest part', 'promissory' ); ?><br><input type="text" name="to_interest_pay" class="prom-money" value="<?php echo esc_attr( $e && 'payment' === $e['type'] && 'manual' === $e['alloc'] ? $num( $e['to_interest'] ) : '' ); ?>"></label>
			<span class="description" data-hide-alloc><?php esc_html_e( 'Applied to unpaid interest first, then principal.', 'promissory' ); ?></span>
		</p>
		<p class="prom-row" data-show="adjustment">
			<label><?php esc_html_e( 'Interest owed changes by', 'promissory' ); ?><br><input type="text" name="to_interest" class="prom-money" value="<?php echo esc_attr( $e && 'adjustment' === $e['type'] ? $num( $e['to_interest'] ) : '' ); ?>" placeholder="-0.00"></label>
			<label><?php esc_html_e( 'Principal owed changes by', 'promissory' ); ?><br><input type="text" name="to_principal" class="prom-money" value="<?php echo esc_attr( $e && 'adjustment' === $e['type'] ? $num( $e['to_principal'] ) : '' ); ?>" placeholder="-0.00"></label>
			<span class="description"><?php esc_html_e( 'Use a minus sign to reduce what is owed (e.g. interest forgiven).', 'promissory' ); ?></span>
		</p>
		<p><label><?php esc_html_e( 'Memo', 'promissory' ); ?><br><input type="text" name="memo" class="large-text" maxlength="255" value="<?php echo esc_attr( $e ? $e['memo'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. check 1042, wire', 'promissory' ); ?>"></label></p>
		<p><?php prom_notify_box(); ?></p>
		<p>
			<button type="submit" class="button button-primary"><?php echo $e ? esc_html__( 'Save entry', 'promissory' ) : esc_html__( 'Record', 'promissory' ); ?></button>
			<?php if ( $e ) : ?>
				<a class="button" href="<?php echo esc_url( prom_url( 'promissory', array( 'action' => 'view', 'id' => (int) $n['id'] ) ) ); ?>"><?php esc_html_e( 'Cancel', 'promissory' ); ?></a>
				<button type="submit" name="delete" value="1" class="button-link prom-danger" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this entry?', 'promissory' ) ) ); ?>);"><?php esc_html_e( 'Delete entry', 'promissory' ); ?></button>
			<?php endif; ?>
		</p>
	</form>
	<?php
}

/**
 * Add / edit a note.
 *
 * @param int $id Note (0 = new).
 */
function prom_note_form( $id ) {
	$n       = $id ? prom_note( $id ) : null;
	$s       = prom_settings();
	$parties = prom_parties( true );
	$old     = get_transient( 'prom_note_form_' . get_current_user_id() );
	if ( is_array( $old ) ) {
		delete_transient( 'prom_note_form_' . get_current_user_id() );
		$n = array_merge( (array) $n, $old ); // Show what was typed after an error.
	}
	$v = function ( $k, $default = '' ) use ( $n ) {
		return null !== $n && array_key_exists( $k, $n ) && null !== $n[ $k ] ? $n[ $k ] : $default;
	};
	$money = function ( $k ) use ( $v ) {
		$x = $v( $k, '' );
		return '' === $x ? '' : number_format( (float) $x, 2 );
	};
	$rate = function ( $k ) use ( $v ) {
		$x = $v( $k, '' );
		return '' === $x ? '' : rtrim( rtrim( (string) $x, '0' ), '.' );
	};
	$signers = array();
	foreach ( $parties as $pid => $p ) {
		if ( 'company' === $p['kind'] ) {
			foreach ( $p['signers'] as $sid => $sg ) {
				$signers[ $pid ][] = array(
					'id'   => $sid,
					'name' => $sg['name'] . ( $sg['title'] ? ' — ' . preg_replace( '/\s*\R\s*/', ' ', $sg['title'] ) : '' ),
				);
			}
		}
	}
	$plist = array( '' => __( '— Choose —', 'promissory' ) );
	foreach ( $parties as $pid => $p ) {
		$plist[ $pid ] = $p['name'] . ( 'company' === $p['kind'] && $p['entity_type'] ? ' (' . $p['entity_type'] . ')' : '' );
	}
	?>
	<p class="prom-back"><a href="<?php echo esc_url( $id ? prom_url( 'promissory', array( 'action' => 'view', 'id' => $id ) ) : prom_url() ); ?>">← <?php echo $id ? esc_html__( 'Back to the note', 'promissory' ) : esc_html__( 'Notes', 'promissory' ); ?></a></p>
	<h1><?php echo $id ? esc_html__( 'Edit note terms', 'promissory' ) : esc_html__( 'Add a note', 'promissory' ); ?></h1>
	<?php prom_notices(); ?>
	<?php if ( count( $parties ) < 2 ) : ?>
		<div class="notice notice-warning inline"><p><?php echo wp_kses_post( sprintf( /* translators: %s: link */ __( 'A note needs two parties. <a href="%s">Add parties</a> first.', 'promissory' ), esc_url( prom_url( 'prom-parties', array( 'action' => 'new' ) ) ) ) ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="prom-note-form" data-signers="<?php echo esc_attr( wp_json_encode( $signers ) ); ?>">
		<input type="hidden" name="action" value="prom_note_save">
		<input type="hidden" name="note_id" value="<?php echo (int) $id; ?>">
		<?php wp_nonce_field( 'prom_note_save_' . $id ); ?>

		<h2><?php esc_html_e( 'Parties', 'promissory' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th><?php esc_html_e( 'Borrower (maker)', 'promissory' ); ?></th><td>
				<?php prom_select( 'maker_id', $plist, $v( 'maker_id' ), array( 'required' => 'required', 'data-prom-maker' => '1' ) ); ?>
				<span data-prom-signer-wrap>
					<label><?php esc_html_e( 'signed by', 'promissory' ); ?> <select name="maker_signer_id" data-prom-signer data-current="<?php echo esc_attr( $v( 'maker_signer_id' ) ); ?>"></select></label>
				</span>
			</td></tr>
			<tr><th><?php esc_html_e( 'Lender (payee)', 'promissory' ); ?></th><td><?php prom_select( 'payee_id', $plist, $v( 'payee_id' ), array( 'required' => 'required' ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Title (optional)', 'promissory' ); ?></th><td><input type="text" name="title" class="regular-text" maxlength="200" value="<?php echo esc_attr( $v( 'title' ) ); ?>" placeholder="<?php esc_attr_e( 'Shown instead of "$amount note: borrower to lender"', 'promissory' ); ?>"></td></tr>
			<tr><th><?php esc_html_e( 'Status', 'promissory' ); ?></th><td><?php prom_select( 'status', prom_choices( 'status' ), $v( 'status', 'draft' ) ); ?> <span class="description"><?php esc_html_e( 'No emails go out while a note is a draft.', 'promissory' ); ?></span></td></tr>
		</table>

		<h2><?php esc_html_e( 'Amount and dates', 'promissory' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th><?php esc_html_e( 'Date of the note', 'promissory' ); ?></th><td><input type="date" name="dated" required value="<?php echo esc_attr( $v( 'dated', current_time( 'Y-m-d' ) ) ); ?>"></td></tr>
			<tr><th><?php esc_html_e( 'Principal', 'promissory' ); ?></th><td>
				<input type="text" name="principal" class="prom-money" required inputmode="decimal" value="<?php echo esc_attr( $money( 'principal' ) ); ?>" placeholder="0.00">
				<?php if ( ! $id ) : ?>
					<br><label><input type="checkbox" name="initial_advance" value="1" checked> <?php esc_html_e( 'Record the principal as advanced on the note date', 'promissory' ); ?></label>
				<?php endif; ?>
			</td></tr>
			<tr><th><?php esc_html_e( 'Future advances', 'promissory' ); ?></th><td>
				<label><input type="checkbox" name="advances" value="1"<?php checked( (int) $v( 'advances', 0 ) ); ?>> <?php esc_html_e( 'The lender may make more advances under this note', 'promissory' ); ?></label>
				<br><label><?php esc_html_e( 'Limit (optional)', 'promissory' ); ?> <input type="text" name="credit_limit" class="prom-money" value="<?php echo esc_attr( $money( 'credit_limit' ) ); ?>"></label>
			</td></tr>
			<tr><th><?php esc_html_e( 'Maturity date', 'promissory' ); ?></th><td><input type="date" name="maturity_date" value="<?php echo esc_attr( $v( 'maturity_date' ) ); ?>"></td></tr>
		</table>

		<h2><?php esc_html_e( 'Interest rate', 'promissory' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th><?php esc_html_e( 'Kind of rate', 'promissory' ); ?></th><td><?php prom_select( 'rate_type', prom_choices( 'rate_type' ), $v( 'rate_type', 'fixed' ), array( 'data-prom-rate' => '1' ) ); ?></td></tr>
			<tr data-rate="fixed"><th><?php esc_html_e( 'Rate', 'promissory' ); ?></th><td><input type="text" name="fixed_rate" class="small-text" value="<?php echo esc_attr( $rate( 'fixed_rate' ) ); ?>"> % <?php esc_html_e( 'per year', 'promissory' ); ?></td></tr>
			<tr data-rate="afr combo"><th><?php esc_html_e( 'AFR', 'promissory' ); ?></th><td>
				<?php prom_select( 'afr_term', prom_choices( 'afr_term' ), $v( 'afr_term', 'mid' ) ); ?>
				<?php prom_select( 'afr_comp', prom_choices( 'afr_comp' ), $v( 'afr_comp', 'annual' ) ); ?> <?php esc_html_e( 'compounding', 'promissory' ); ?>
				<br><label><input type="text" name="afr_pct" class="small-text" value="<?php echo esc_attr( $rate( 'afr_pct' ) ? $rate( 'afr_pct' ) : '100' ); ?>"> <?php esc_html_e( '% of the AFR (100 = the AFR itself; e.g. 120 for 120% AFR)', 'promissory' ); ?></label>
			</td></tr>
			<tr data-rate="combo"><th><?php esc_html_e( 'Minimum / maximum', 'promissory' ); ?></th><td>
				<label><?php esc_html_e( 'At least', 'promissory' ); ?> <input type="text" name="rate_min" class="small-text" value="<?php echo esc_attr( $rate( 'rate_min' ) ); ?>"> %</label>
				&nbsp; <label><?php esc_html_e( 'at most', 'promissory' ); ?> <input type="text" name="rate_max" class="small-text" value="<?php echo esc_attr( $rate( 'rate_max' ) ); ?>"> %</label>
				<p class="description"><?php esc_html_e( 'Fill in either or both. "4% or, if higher, the AFR" = at least 4.', 'promissory' ); ?></p>
			</td></tr>
			<tr data-rate="afr combo"><th><?php esc_html_e( 'When the rate is set', 'promissory' ); ?></th><td><?php prom_select( 'rate_set', prom_choices( 'rate_set' ), $v( 'rate_set', 'advance' ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Day count', 'promissory' ); ?></th><td><?php prom_select( 'day_count', prom_choices( 'day_count' ), $v( 'day_count', 'act365' ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Unpaid interest', 'promissory' ); ?></th><td><?php prom_select( 'compound', prom_choices( 'compound' ), $v( 'compound', 'none' ) ); ?></td></tr>
		</table>

		<h2><?php esc_html_e( 'Payments', 'promissory' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th><?php esc_html_e( 'Principal', 'promissory' ); ?></th><td><?php prom_select( 'principal_type', prom_choices( 'principal_type' ), $v( 'principal_type', 'lump' ), array( 'data-prom-ptype' => '1' ) ); ?></td></tr>
			<tr data-ptype="installments amortized balloon"><th><?php esc_html_e( 'Payments', 'promissory' ); ?></th><td>
				<?php prom_select( 'pay_freq', prom_choices( 'pay_freq' ), $v( 'pay_freq', 'annual' ) ); ?>
				<label><?php esc_html_e( 'first on', 'promissory' ); ?> <input type="date" name="pay_first" value="<?php echo esc_attr( $v( 'pay_first' ) ); ?>"></label>
			</td></tr>
			<tr data-ptype="installments amortized balloon"><th><?php esc_html_e( 'Amount of each', 'promissory' ); ?></th><td>
				<input type="text" name="pay_amount" class="prom-money" value="<?php echo esc_attr( $money( 'pay_amount' ) ); ?>">
				<span class="description" data-ptype="amortized balloon"><?php esc_html_e( 'Leave blank to work out the level payment.', 'promissory' ); ?></span>
				<span class="description" data-ptype="installments"><?php esc_html_e( 'Principal each time (interest is paid on its own schedule).', 'promissory' ); ?></span>
			</td></tr>
			<tr data-ptype="balloon"><th><?php esc_html_e( 'Amortized over', 'promissory' ); ?></th><td><input type="text" name="amort_years" class="small-text" value="<?php echo esc_attr( $rate( 'amort_years' ) ); ?>"> <?php esc_html_e( 'years (the rest is due at maturity)', 'promissory' ); ?></td></tr>
			<tr data-ptype="lump installments"><th><?php esc_html_e( 'Interest paid', 'promissory' ); ?></th><td>
				<?php prom_select( 'interest_freq', prom_choices( 'interest_freq' ), $v( 'interest_freq', 'annual' ) ); ?>
				<label><?php esc_html_e( 'first on', 'promissory' ); ?> <input type="date" name="interest_first" value="<?php echo esc_attr( $v( 'interest_first' ) ); ?>"></label>
				<span class="description"><?php esc_html_e( 'Blank = December 31 of the note\'s year (yearly).', 'promissory' ); ?></span>
			</td></tr>
			<tr><th><?php esc_html_e( 'Late after', 'promissory' ); ?></th><td><input type="number" name="grace_days" min="0" class="small-text" value="<?php echo esc_attr( $v( 'grace_days', 30 ) ); ?>"> <?php esc_html_e( 'days (default)', 'promissory' ); ?></td></tr>
		</table>

		<h2><?php esc_html_e( 'The printed note', 'promissory' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th><?php esc_html_e( 'Governing law (state)', 'promissory' ); ?></th><td><input type="text" name="governing_law" value="<?php echo esc_attr( $v( 'governing_law', $s['governing_law'] ) ); ?>"></td></tr>
			<tr><th><?php esc_html_e( 'Venue', 'promissory' ); ?></th><td><input type="text" name="venue" class="regular-text" value="<?php echo esc_attr( $v( 'venue', $s['venue'] ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Harris County, Texas', 'promissory' ); ?>"></td></tr>
			<tr><th><?php esc_html_e( 'Securities legend', 'promissory' ); ?></th><td><label><input type="checkbox" name="legend" value="1"<?php checked( (int) $v( 'legend', 1 ) ); ?>> <?php esc_html_e( 'Print the "not registered under the Securities Act of 1933" legend', 'promissory' ); ?></label></td></tr>
			<tr><th><?php esc_html_e( 'More terms', 'promissory' ); ?></th><td><textarea name="extra_terms" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Each paragraph (separated by a blank line) becomes another numbered section.', 'promissory' ); ?>"><?php echo esc_textarea( $v( 'extra_terms' ) ); ?></textarea></td></tr>
			<tr><th><?php esc_html_e( 'Private notes', 'promissory' ); ?></th><td><textarea name="notes" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Not printed or emailed.', 'promissory' ); ?>"><?php echo esc_textarea( $v( 'notes' ) ); ?></textarea></td></tr>
		</table>

		<?php if ( $id && 'draft' !== $v( 'status' ) ) : ?>
			<p><?php prom_notify_box(); ?></p>
		<?php endif; ?>
		<p><button type="submit" class="button button-primary"><?php echo $id ? esc_html__( 'Save terms', 'promissory' ) : esc_html__( 'Add note', 'promissory' ); ?></button></p>
	</form>
	<?php
}

/* ----- Handlers ----- */

/** Save a note's terms. */
function prom_handle_note_save() {
	prom_require_cap();
	$id = isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0;
	check_admin_referer( 'prom_note_save_' . $id );
	$old = $id ? prom_note( $id ) : null;
	if ( $id && ! $old ) {
		prom_go( prom_url() );
	}
	$c = prom_clean_note( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned field by field in prom_clean_note().
	if ( $c['errors'] ) {
		foreach ( $c['errors'] as $msg ) {
			prom_flash( 'error', $msg );
		}
		set_transient( 'prom_note_form_' . get_current_user_id(), $c['row'], 300 );
		prom_go( prom_url( 'promissory', array( 'action' => $id ? 'edit' : 'new', 'id' => $id ) ) );
	}
	$new = prom_save_note( $c['row'], $id );
	if ( ! $new ) {
		prom_flash( 'error', __( 'The note could not be saved.', 'promissory' ) );
		prom_go( prom_url() );
	}
	if ( ! $id ) {
		if ( ! empty( $_POST['initial_advance'] ) && $c['row']['principal'] > 0 ) {
			prom_save_entry(
				array(
					'note_id'    => $new,
					'entry_date' => $c['row']['dated'],
					'type'       => 'advance',
					'amount'     => $c['row']['principal'],
					'memo'       => __( 'Initial advance', 'promissory' ),
					'initial'    => 1,
				)
			);
		}
		prom_log( $new, 'change', __( 'Note added', 'promissory' ) );
		prom_flash( 'success', __( 'Note added.', 'promissory' ) );
	} else {
		// Keep the initial advance in step with the principal and date.
		global $wpdb;
		$wpdb->update(
			prom_table( 'entries' ),
			array(
				'amount'     => $c['row']['principal'],
				'entry_date' => $c['row']['dated'],
			),
			array(
				'note_id' => $id,
				'initial' => 1,
			)
		);
		$changed = prom_note_changes( $old, $c['row'] );
		prom_log( $id, 'change', __( 'Terms changed', 'promissory' ), implode( '; ', $changed ) );
		$note = prom_note( $id );
		if ( $changed && prom_should_notify( $note ) ) {
			prom_notify_change( $id, __( 'The terms of the note were changed', 'promissory' ), implode( "\n", $changed ) );
		}
		prom_flash( 'success', $changed ? __( 'Terms saved.', 'promissory' ) : __( 'Nothing changed.', 'promissory' ) );
	}
	prom_go( prom_url( 'promissory', array( 'action' => 'view', 'id' => $new ) ) );
}
add_action( 'admin_post_prom_note_save', 'prom_handle_note_save' );

/**
 * What changed, in words.
 *
 * @param array $old Note before.
 * @param array $new Fields after.
 * @return string[]
 */
function prom_note_changes( $old, $new ) {
	$names = array(
		'status'         => __( 'Status', 'promissory' ),
		'dated'          => __( 'Date', 'promissory' ),
		'principal'      => __( 'Principal', 'promissory' ),
		'maturity_date'  => __( 'Maturity date', 'promissory' ),
		'rate_type'      => __( 'Kind of rate', 'promissory' ),
		'fixed_rate'     => __( 'Rate', 'promissory' ),
		'rate_min'       => __( 'Minimum rate', 'promissory' ),
		'rate_max'       => __( 'Maximum rate', 'promissory' ),
		'afr_term'       => __( 'AFR term', 'promissory' ),
		'afr_comp'       => __( 'AFR compounding', 'promissory' ),
		'afr_pct'        => __( 'Percent of AFR', 'promissory' ),
		'rate_set'       => __( 'When the rate is set', 'promissory' ),
		'day_count'      => __( 'Day count', 'promissory' ),
		'compound'       => __( 'Compounding', 'promissory' ),
		'interest_freq'  => __( 'Interest payments', 'promissory' ),
		'interest_first' => __( 'First interest date', 'promissory' ),
		'principal_type' => __( 'Principal payments', 'promissory' ),
		'pay_freq'       => __( 'Payment frequency', 'promissory' ),
		'pay_first'      => __( 'First payment', 'promissory' ),
		'pay_amount'     => __( 'Payment amount', 'promissory' ),
		'amort_years'    => __( 'Amortization years', 'promissory' ),
		'grace_days'     => __( 'Days before late', 'promissory' ),
		'maker_id'       => __( 'Borrower', 'promissory' ),
		'payee_id'       => __( 'Lender', 'promissory' ),
		'advances'       => __( 'Future advances', 'promissory' ),
		'credit_limit'   => __( 'Advance limit', 'promissory' ),
	);
	$out = array();
	foreach ( $names as $k => $label ) {
		$a = $old[ $k ] ?? null;
		$b = $new[ $k ] ?? null;
		if ( is_numeric( $a ) && is_numeric( $b ) ? abs( (float) $a - (float) $b ) < 0.00001 : (string) $a === (string) $b ) {
			continue;
		}
		$show = function ( $x ) use ( $k ) {
			if ( null === $x || '' === $x ) {
				return '—';
			}
			if ( in_array( $k, array( 'principal', 'pay_amount', 'credit_limit' ), true ) ) {
				return prom_money( $x );
			}
			if ( in_array( $k, array( 'fixed_rate', 'rate_min', 'rate_max' ), true ) ) {
				return prom_pct( $x );
			}
			if ( in_array( $k, array( 'maker_id', 'payee_id' ), true ) ) {
				$p = prom_party( (int) $x );
				return $p ? $p['name'] : '?';
			}
			$c = prom_choices( $k );
			return $c[ $x ] ?? (string) $x;
		};
		$out[] = $label . ': ' . $show( $a ) . ' → ' . $show( $b );
	}
	return $out;
}

/** Save or delete an entry. */
function prom_handle_entry_save() {
	global $wpdb;
	prom_require_cap();
	$nid = isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0;
	check_admin_referer( 'prom_entry_' . $nid );
	$n = prom_note( $nid );
	if ( ! $n ) {
		prom_go( prom_url() );
	}
	$eid  = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
	$back = prom_url( 'promissory', array( 'action' => 'view', 'id' => $nid ) );
	$old  = $eid ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'entries' ) . ' WHERE id = %d AND note_id = %d', $eid, $nid ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$type = prom_choices( 'entry_type' );

	if ( $eid && ! empty( $_POST['delete'] ) ) {
		if ( $old && $wpdb->delete( prom_table( 'entries' ), array( 'id' => $eid ) ) ) {
			/* translators: 1: type 2: amount 3: date */
			$what = sprintf( __( 'Removed: %1$s of %2$s on %3$s', 'promissory' ), strtolower( $type[ $old['type'] ] ), prom_money( $old['amount'] ), prom_date( $old['entry_date'] ) );
			prom_log( $nid, 'change', $what );
			if ( prom_should_notify( $n ) ) {
				prom_notify_change( $nid, $what );
			}
			prom_flash( 'success', __( 'Entry deleted.', 'promissory' ) );
		}
		prom_go( $back );
	}

	$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field cleaned in prom_save_entry().
	$t = sanitize_key( $p['type'] ?? '' );
	$r = prom_save_entry(
		array(
			'id'           => $old ? $eid : 0,
			'note_id'      => $nid,
			'entry_date'   => sanitize_text_field( $p['entry_date'] ?? '' ),
			'type'         => $t,
			'amount'       => sanitize_text_field( $p['amount'] ?? '' ),
			'rate'         => sanitize_text_field( $p['rate'] ?? '' ),
			'alloc'        => ! empty( $p['alloc'] ) ? 'manual' : 'auto',
			'to_interest'  => sanitize_text_field( 'payment' === $t ? ( $p['to_interest_pay'] ?? '' ) : ( $p['to_interest'] ?? '' ) ),
			'to_principal' => sanitize_text_field( $p['to_principal'] ?? '' ),
			'memo'         => $p['memo'] ?? '',
		)
	);
	if ( is_string( $r ) ) {
		prom_flash( 'error', $r );
		prom_go( $old ? add_query_arg( 'entry', $eid, $back ) . '#prom-entry' : $back . '#prom-entry' );
	}
	$e = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'entries' ) . ' WHERE id = %d', $r ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( 'adjustment' === $e['type'] ) {
		/* translators: 1: interest 2: principal 3: date */
		$what = sprintf( __( 'Adjustment on %3$s: interest %1$s, principal %2$s', 'promissory' ), prom_money( $e['to_interest'] ), prom_money( $e['to_principal'] ), prom_date( $e['entry_date'] ) );
	} else {
		/* translators: 1: type 2: amount 3: date */
		$what = sprintf( __( '%1$s of %2$s on %3$s', 'promissory' ), 'advance' === $e['type'] ? __( 'Advance', 'promissory' ) : __( 'Payment', 'promissory' ), prom_money( $e['amount'] ), prom_date( $e['entry_date'] ) );
	}
	if ( $old ) {
		/* translators: %s: entry */
		$what = sprintf( __( 'Corrected: %s', 'promissory' ), $what );
	}
	// Advances over the limit: saved, with a warning.
	if ( 'advance' === $e['type'] && (float) $n['credit_limit'] > 0 ) {
		$l = prom_ledger( $n, max( current_time( 'Y-m-d' ), $e['entry_date'] ) ); // Through the advance, even one dated ahead.
		if ( $l->principal() > (float) $n['credit_limit'] + 0.004 ) {
			/* translators: %s: limit */
			prom_flash( 'warning', sprintf( __( 'Principal owed is now over the %s limit.', 'promissory' ), prom_money( $n['credit_limit'] ) ) );
		}
	}
	prom_log( $nid, 'change', $what, (string) $e['memo'] );
	if ( prom_should_notify( $n ) ) {
		prom_notify_change( $nid, $what, (string) $e['memo'] );
	}
	prom_flash( 'success', $what );
	prom_go( $back );
}
add_action( 'admin_post_prom_entry_save', 'prom_handle_entry_save' );

/** Add a file. */
function prom_handle_file_upload() {
	prom_require_cap();
	$nid = isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0;
	check_admin_referer( 'prom_file_upload_' . $nid );
	$n    = prom_note( $nid );
	$back = prom_url( 'promissory', array( 'action' => 'view', 'id' => $nid ) );
	if ( ! $n ) {
		prom_go( prom_url() );
	}
	$f = $_FILES['file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in prom_store_file().
	if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
		prom_flash( 'error', __( 'No file was received (it may be too large for this server).', 'promissory' ) );
		prom_go( $back );
	}
	$kind = isset( $_POST['kind'] ) && 'other' === $_POST['kind'] ? 'other' : 'signed';
	$r    = prom_store_file( $nid, $f['tmp_name'], wp_unslash( $f['name'] ), $kind );
	if ( is_string( $r ) ) {
		prom_flash( 'error', $r );
		prom_go( $back );
	}
	/* translators: %s: file name */
	$what = sprintf( 'signed' === $kind ? __( 'Signed copy added: %s', 'promissory' ) : __( 'File added: %s', 'promissory' ), sanitize_text_field( wp_unslash( $f['name'] ) ) );
	prom_log( $nid, 'change', $what );
	if ( prom_should_notify( $n ) ) {
		prom_notify_change( $nid, $what );
	}
	prom_flash( 'success', $what );
	prom_go( $back );
}
add_action( 'admin_post_prom_file_upload', 'prom_handle_file_upload' );

/** Delete a file. */
function prom_handle_file_delete() {
	prom_require_cap();
	$nid = isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0;
	$fid = isset( $_POST['file_id'] ) ? absint( $_POST['file_id'] ) : 0;
	check_admin_referer( 'prom_file_delete_' . $fid );
	$f = prom_file( $fid );
	if ( $f && (int) $f['note_id'] === $nid && prom_delete_file( $fid ) ) {
		/* translators: %s: file name */
		prom_log( $nid, 'change', sprintf( __( 'File deleted: %s', 'promissory' ), $f['name'] ) );
		prom_flash( 'success', __( 'File deleted.', 'promissory' ) );
	}
	prom_go( prom_url( 'promissory', array( 'action' => 'view', 'id' => $nid ) ) );
}
add_action( 'admin_post_prom_file_delete', 'prom_handle_file_delete' );

/** Delete a note (drafts, or notes with nothing recorded). */
function prom_handle_note_delete() {
	global $wpdb;
	prom_require_cap();
	$nid = isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0;
	check_admin_referer( 'prom_note_delete_' . $nid );
	$n = prom_note( $nid );
	if ( $n && ( 'draft' === $n['status'] || ! prom_entries( $nid ) ) ) {
		foreach ( prom_files( $nid ) as $f ) {
			prom_delete_file( (int) $f['id'] );
		}
		$wpdb->delete( prom_table( 'entries' ), array( 'note_id' => $nid ) );
		$wpdb->delete( prom_table( 'log' ), array( 'note_id' => $nid ) );
		$wpdb->delete( prom_table( 'notes' ), array( 'id' => $nid ) );
		prom_flash( 'success', __( 'Note deleted.', 'promissory' ) );
	} else {
		prom_flash( 'error', __( 'Only drafts, or notes with nothing recorded, can be deleted. Mark it Cancelled instead.', 'promissory' ) );
	}
	prom_go( prom_url() );
}
add_action( 'admin_post_prom_note_delete', 'prom_handle_note_delete' );
