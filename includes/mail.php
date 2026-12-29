<?php
/**
 * Emails to the parties (both parties' own addresses and their signers'),
 * plus any "copy to" addresses in Settings:
 *
 *   change     When a note, entry or signed copy is saved (unless the
 *              "email the parties" box is unticked).
 *   reminder   A set number of days before each payment is due.
 *   statement  In January: last year's Schedule A, interest and balance.
 *
 * Every email is logged on the note; reminders and statements are never
 * sent twice for the same date or year.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/**
 * Who gets a note's emails.
 *
 * @param array $n Note (with maker and payee).
 * @return string[]
 */
function prom_recipients( $n ) {
	$to = array_merge( prom_party_emails( (array) $n['maker'] ), prom_party_emails( (array) $n['payee'] ) );
	foreach ( preg_split( '/[\s,;]+/', (string) prom_settings()['copy_to'] ) as $a ) {
		if ( is_email( $a ) ) {
			$to[] = strtolower( $a );
		}
	}
	return array_values( array_unique( $to ) );
}

/**
 * Wrap an email body.
 *
 * @param array  $n     Note.
 * @param string $title Heading.
 * @param string $inner HTML.
 * @return string
 */
function prom_mail_wrap( $n, $title, $inner ) {
	return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#1d2327;max-width:760px">'
		. '<h2 style="font-size:18px;margin:0 0 4px">' . esc_html( $title ) . '</h2>'
		. '<p style="margin:0 0 14px;color:#50575e">' . esc_html( prom_note_name( $n ) ) . ' · ' . esc_html__( 'dated', 'promissory' ) . ' ' . esc_html( prom_date( $n['dated'] ) ) . '</p>'
		. $inner
		. '<p style="margin-top:18px;color:#787c82;font-size:12px">' . esc_html__( 'Sent to the parties to this note. Reply to this email with any questions.', 'promissory' ) . '</p></div>';
}

/**
 * The balance summary used in every email.
 *
 * @param array       $n Note.
 * @param Prom_Ledger $l Ledger through today.
 * @return string HTML table.
 */
function prom_mail_summary( $n, $l ) {
	$st   = prom_status( $n, $l );
	$rows = array(
		__( 'Principal balance', 'promissory' )      => prom_money( $l->principal() ),
		__( 'Unpaid accrued interest', 'promissory' ) => prom_money( $l->accrued ),
		/* translators: %s: date */
		sprintf( __( 'Payoff as of %s', 'promissory' ), prom_date( $l->day ) ) => prom_money( $st['payoff'] ),
		__( 'Interest rate', 'promissory' )          => prom_rate_label( $l ),
		__( 'Maturity date', 'promissory' )          => prom_date( $n['maturity_date'] ),
	);
	if ( $st['next'] ) {
		/* translators: 1: date 2: interest 3: principal */
		$rows[ __( 'Next payment', 'promissory' ) ] = sprintf( __( '%1$s: about %2$s', 'promissory' ), prom_date( $st['next']['date'] ), prom_money( $st['next']['total'] ) );
	}
	if ( $st['due_now'] > 0.004 ) {
		$rows[ __( 'Due now', 'promissory' ) ] = prom_money( $st['due_now'] );
	}
	$html = '<table style="border-collapse:collapse;font-size:14px">';
	foreach ( $rows as $k => $v ) {
		$html .= '<tr><td style="padding:3px 14px 3px 0;color:#50575e">' . esc_html( $k ) . '</td><td style="padding:3px 0;font-weight:600">' . esc_html( $v ) . '</td></tr>';
	}
	return $html . '</table>';
}

/**
 * Send an email about a note and log it.
 *
 * @param array  $n       Note.
 * @param string $kind    change|reminder|statement.
 * @param string $subject Subject.
 * @param string $html    Body.
 * @param string $ref     Log key.
 * @return bool
 */
function prom_send( $n, $kind, $subject, $html, $ref = '' ) {
	$to  = prom_recipients( $n );
	$log = 'change' === $kind ? 'email' : $kind; // Change emails are logged as 'email', apart from the change itself.
	if ( ! $to ) {
		prom_log( (int) $n['id'], $log, __( 'Not emailed: no email addresses on the parties.', 'promissory' ), '', $ref );
		return false;
	}
	$s       = prom_settings();
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( is_email( $s['from_email'] ) ) {
		$headers[] = 'From: ' . str_replace( array( "\r", "\n", '<', '>', '"' ), '', $s['from_name'] ) . ' <' . $s['from_email'] . '>';
	}
	$ok = wp_mail( $to, $subject, $html, $headers );
	prom_log( (int) $n['id'], $log, ( $ok ? '' : __( 'FAILED: ', 'promissory' ) ) . $subject, implode( ', ', $to ), $ref );
	return $ok;
}

/**
 * Email the parties about a change.
 *
 * @param int    $note_id Note.
 * @param string $what    What changed (one line).
 * @param string $detail  More (plain text, optional).
 * @return bool
 */
function prom_notify_change( $note_id, $what, $detail = '' ) {
	$n = prom_note( $note_id );
	if ( ! $n ) {
		return false;
	}
	$l     = prom_ledger( $n );
	$inner = '<p style="font-size:15px">' . esc_html( $what ) . '</p>'
		. ( $detail ? '<p>' . nl2br( esc_html( $detail ) ) . '</p>' : '' )
		. prom_mail_summary( $n, $l );
	/* translators: 1: note 2: what changed */
	return prom_send( $n, 'change', sprintf( __( '%1$s: %2$s', 'promissory' ), prom_note_name( $n ), $what ), prom_mail_wrap( $n, $what, $inner ) );
}

/**
 * Daily: reminders before payments are due.
 *
 * @param string|null $today Y-m-d (tests).
 * @return int Sent.
 */
function prom_send_reminders( $today = null ) {
	$s = prom_settings();
	if ( ! $s['reminders'] ) {
		return 0;
	}
	$today = $today ? $today : current_time( 'Y-m-d' );
	$days  = max( 0, (int) $s['reminder_days'] );
	$sent  = 0;
	foreach ( prom_notes() as $row ) {
		if ( 'active' !== $row['status'] ) {
			continue;
		}
		$n    = prom_note( (int) $row['id'] );
		$l    = prom_ledger( $n, $today );
		$next = prom_projection( $n, $l, 1 );
		if ( ! $next ) {
			continue;
		}
		$due = $next[0];
		if ( $due['date'] > gmdate( 'Y-m-d', strtotime( $today . ' +' . $days . ' days' ) ) || prom_logged( (int) $n['id'], 'reminder', $due['date'] ) ) {
			continue;
		}
		/* translators: 1: amount 2: date */
		$title = sprintf( __( 'Payment of about %1$s due %2$s', 'promissory' ), prom_money( $due['total'] ), prom_date( $due['date'] ) );
		$inner = '<table style="border-collapse:collapse;font-size:14px;margin-bottom:14px">'
			. '<tr><td style="padding:3px 14px 3px 0;color:#50575e">' . esc_html__( 'Interest', 'promissory' ) . '</td><td style="font-weight:600">' . esc_html( prom_money( $due['interest'] ) ) . '</td></tr>'
			. '<tr><td style="padding:3px 14px 3px 0;color:#50575e">' . esc_html__( 'Principal', 'promissory' ) . '</td><td style="font-weight:600">' . esc_html( prom_money( $due['principal'] ) ) . '</td></tr>'
			. '<tr><td style="padding:3px 14px 3px 0;color:#50575e">' . esc_html__( 'Total', 'promissory' ) . '</td><td style="font-weight:600">' . esc_html( prom_money( $due['total'] ) ) . '</td></tr></table>'
			. '<p style="color:#50575e">' . esc_html__( 'Interest is worked out to the due date; the amount changes if payments or advances are made before then.', 'promissory' ) . '</p>'
			. prom_mail_summary( $n, $l );
		if ( prom_send( $n, 'reminder', prom_note_name( $n ) . ': ' . $title, prom_mail_wrap( $n, $title, $inner ), $due['date'] ) ) {
			++$sent;
		}
	}
	return $sent;
}

/**
 * Daily, January to March: last year's statement, once per note.
 *
 * @param string|null $today Y-m-d (tests).
 * @return int Sent.
 */
function prom_send_statements( $today = null ) {
	if ( ! prom_settings()['statements'] ) {
		return 0;
	}
	$today = $today ? $today : current_time( 'Y-m-d' );
	if ( (int) substr( $today, 5, 2 ) > 3 ) {
		return 0;
	}
	$year = (string) ( (int) substr( $today, 0, 4 ) - 1 );
	$sent = 0;
	foreach ( prom_notes() as $row ) {
		if ( ! in_array( $row['status'], array( 'active', 'paid' ), true ) || ! $row['dated'] || $row['dated'] > $year . '-12-31' ) {
			continue;
		}
		if ( prom_logged( (int) $row['id'], 'statement', $year ) ) {
			continue;
		}
		$n = prom_note( (int) $row['id'] );
		$l = prom_ledger( $n, $year . '-12-31' );
		$y = $l->years[ $year ] ?? null;
		if ( ! $y || ( abs( $l->principal() ) < 0.005 && abs( $l->accrued ) < 0.005 && $y['interest'] < 0.005 && $y['principal_paid'] < 0.005 ) ) {
			continue; // Nothing owed or moved that year.
		}
		/* translators: %s: year */
		$title = sprintf( __( '%s statement', 'promissory' ), $year );
		$tbl   = array(
			__( 'Advanced during the year', 'promissory' )   => prom_money( $y['advanced'] ),
			__( 'Interest for the year', 'promissory' )      => prom_money( $y['interest'] ),
			__( 'Interest paid', 'promissory' )              => prom_money( $y['interest_paid'] ),
			__( 'Principal paid', 'promissory' )             => prom_money( $y['principal_paid'] ),
			/* translators: %s: date */
			sprintf( __( 'Principal balance %s', 'promissory' ), prom_date( $year . '-12-31' ) ) => prom_money( $l->principal() ),
			sprintf( __( 'Unpaid accrued interest %s', 'promissory' ), prom_date( $year . '-12-31' ) ) => prom_money( $l->accrued ),
		);
		$inner = '<table style="border-collapse:collapse;font-size:14px;margin-bottom:16px">';
		foreach ( $tbl as $k => $v ) {
			$inner .= '<tr><td style="padding:3px 14px 3px 0;color:#50575e">' . esc_html( $k ) . '</td><td style="font-weight:600;text-align:right">' . esc_html( $v ) . '</td></tr>';
		}
		$inner .= '</table>' . prom_schedule_a_html(
			$n,
			$l,
			array(
				'from'  => $year . '-01-01',
				'to'    => $year . '-12-31',
				'blank' => 0,
				'email' => true,
			)
		);
		if ( prom_send( $n, 'statement', prom_note_name( $n ) . ': ' . $title, prom_mail_wrap( $n, $title, $inner ), $year ) ) {
			++$sent;
		}
	}
	return $sent;
}

/** The daily job for emails. */
function prom_mail_daily() {
	prom_send_reminders();
	prom_send_statements();
}
add_action( 'prom_daily', 'prom_mail_daily', 20 );
