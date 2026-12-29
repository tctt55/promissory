<?php
/**
 * Parties, signers, notes, ledger entries, the log, choice lists, settings.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/* ----- Choice lists ----- */

/** @return array */
function prom_choices( $list ) {
	$all = array(
		'kind'           => array(
			'individual' => __( 'Individual', 'promissory' ),
			'company'    => __( 'Company / entity', 'promissory' ),
		),
		'status'         => array(
			'draft'     => __( 'Draft', 'promissory' ),
			'active'    => __( 'Active', 'promissory' ),
			'paid'      => __( 'Paid in full', 'promissory' ),
			'cancelled' => __( 'Cancelled', 'promissory' ),
		),
		'rate_type'      => array(
			'fixed' => __( 'Fixed rate', 'promissory' ),
			'afr'   => __( 'Linked to the IRS AFR', 'promissory' ),
			'combo' => __( 'AFR with a minimum and/or maximum', 'promissory' ),
		),
		'afr_term'       => array(
			'short' => __( 'Short-term (3 years or less)', 'promissory' ),
			'mid'   => __( 'Mid-term (over 3, up to 9 years)', 'promissory' ),
			'long'  => __( 'Long-term (over 9 years)', 'promissory' ),
		),
		'afr_comp'       => array(
			'annual'    => __( 'Annual', 'promissory' ),
			'semi'      => __( 'Semiannual', 'promissory' ),
			'quarterly' => __( 'Quarterly', 'promissory' ),
			'monthly'   => __( 'Monthly', 'promissory' ),
		),
		'rate_set'       => array(
			'advance' => __( 'Set at each advance and kept for that advance', 'promissory' ),
			'note'    => __( 'Set once, on the note date', 'promissory' ),
			'annual'  => __( 'Resets every January 1', 'promissory' ),
			'monthly' => __( 'Resets every month', 'promissory' ),
		),
		'day_count'      => array(
			'act365' => __( 'Actual/365: every day 1/365 (a leap year earns 366/365)', 'promissory' ),
			'actact' => __( 'Actual/Actual: 1/366 per day in leap years', 'promissory' ),
			'365nl'  => __( '365/365: February 29 earns no interest', 'promissory' ),
			'act360' => __( 'Actual/360: every day 1/360', 'promissory' ),
			'30360'  => __( '30/360: every month counts 30 days', 'promissory' ),
		),
		'compound'       => array(
			'none'   => __( 'No: unpaid interest is carried, never earns interest', 'promissory' ),
			'at_due' => __( 'Yes: unpaid interest is added to principal on each interest due date', 'promissory' ),
		),
		'interest_freq'  => array(
			'monthly'   => __( 'Monthly', 'promissory' ),
			'quarterly' => __( 'Quarterly', 'promissory' ),
			'annual'    => __( 'Yearly', 'promissory' ),
			'maturity'  => __( 'At maturity', 'promissory' ),
		),
		'principal_type' => array(
			'lump'         => __( 'Lump sum at maturity', 'promissory' ),
			'installments' => __( 'Fixed principal installments (rest at maturity)', 'promissory' ),
			'amortized'    => __( 'Amortized: level payments of principal and interest', 'promissory' ),
			'balloon'      => __( 'Balloon: level payments on a longer schedule, rest at maturity', 'promissory' ),
		),
		'pay_freq'       => array(
			'monthly'   => __( 'Monthly', 'promissory' ),
			'quarterly' => __( 'Quarterly', 'promissory' ),
			'annual'    => __( 'Yearly', 'promissory' ),
		),
		'entry_type'     => array(
			'advance'    => __( 'Advance (money lent)', 'promissory' ),
			'payment'    => __( 'Payment received', 'promissory' ),
			'adjustment' => __( 'Adjustment', 'promissory' ),
		),
	);
	return $all[ $list ] ?? array();
}

/**
 * A value from a choice list, or the first choice.
 *
 * @param string $list  List.
 * @param mixed  $value Posted value.
 * @return string
 */
function prom_pick( $list, $value ) {
	$c = prom_choices( $list );
	return isset( $c[ (string) $value ] ) ? (string) $value : (string) key( $c );
}

/* ----- Settings ----- */

/** @return array */
function prom_settings() {
	$defaults = array(
		'from_name'      => get_bloginfo( 'name' ),
		'from_email'     => get_option( 'admin_email' ),
		'copy_to'        => '',
		'notify_default' => 1,
		'reminder_days'  => 15,
		'reminders'      => 1,
		'statements'     => 1,
		'afr_fetch'      => 1,
		'governing_law'  => 'Texas',
		'venue'          => '',
		'template'       => '',
	);
	return array_merge( $defaults, (array) get_option( 'prom_settings', array() ) );
}

/* ----- Money and dates ----- */

/**
 * Parse an amount typed by a person ("$200,000.00", "1,234.5").
 *
 * @param mixed $v Input.
 * @return float|null Null when blank or not a number.
 */
function prom_parse_money( $v ) {
	$v = trim( str_replace( array( '$', ',', ' ' ), '', (string) $v ) );
	if ( '' === $v || ! is_numeric( $v ) ) {
		return null;
	}
	return round( (float) $v, 2 );
}

/**
 * @param float $v Amount.
 * @return string $1,234.56 (negative as -$1,234.56).
 */
function prom_money( $v ) {
	$v = round( (float) $v, 2 );
	return ( $v < 0 ? '-' : '' ) . '$' . number_format( abs( $v ), 2 );
}

/**
 * @param float|null $v Rate in percent.
 * @return string 4.000%
 */
function prom_pct( $v ) {
	return null === $v || '' === $v ? '—' : rtrim( rtrim( number_format( (float) $v, 4 ), '0' ), '.' ) . '%';
}

/**
 * A date typed in a form: Y-m-d, null when blank, false when invalid.
 *
 * @param mixed $v Input.
 * @return string|null|false
 */
function prom_parse_date( $v ) {
	$v = trim( (string) $v );
	if ( '' === $v ) {
		return null;
	}
	$d = DateTime::createFromFormat( '!Y-m-d', $v );
	return $d && $d->format( 'Y-m-d' ) === $v ? $v : false;
}

/**
 * @param string|null $d Y-m-d.
 * @param string      $format PHP date format.
 * @return string
 */
function prom_date( $d, $format = 'F j, Y' ) {
	return $d && '0000-00-00' !== $d ? date_i18n( $format, strtotime( $d ) ) : '—';
}

/* ----- Parties and signers ----- */

/**
 * @param bool $with_signers Add 'signers' to each.
 * @return array[] id => row
 */
function prom_parties( $with_signers = false ) {
	global $wpdb;
	$out = array();
	foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . prom_table( 'parties' ) . ' ORDER BY name', ARRAY_A ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out[ (int) $p['id'] ] = $p;
	}
	if ( $with_signers && $out ) {
		foreach ( $out as $id => $p ) {
			$out[ $id ]['signers'] = array();
		}
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . prom_table( 'signers' ) . ' ORDER BY sort, id', ARRAY_A ) as $s ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( isset( $out[ (int) $s['party_id'] ] ) ) {
				$out[ (int) $s['party_id'] ]['signers'][ (int) $s['id'] ] = $s;
			}
		}
	}
	return $out;
}

/**
 * One party with its signers.
 *
 * @param int $id Party.
 * @return array|null
 */
function prom_party( $id ) {
	global $wpdb;
	$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'parties' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $p ) {
		return null;
	}
	$p['signers'] = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'signers' ) . ' WHERE party_id = %d ORDER BY sort, id', $id ), ARRAY_A ) as $s ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$p['signers'][ (int) $s['id'] ] = $s;
	}
	return $p;
}

/**
 * Add or update a party and replace its signers.
 *
 * @param array $data id, kind, name, entity_type, address, email, phone, notes,
 *                    signers => list of (id, name, title, email).
 * @return int Party ID, 0 on failure.
 */
function prom_save_party( $data ) {
	global $wpdb;
	$name = trim( (string) ( $data['name'] ?? '' ) );
	if ( '' === $name ) {
		return 0;
	}
	$id  = (int) ( $data['id'] ?? 0 );
	$now = current_time( 'mysql', true );
	$row = array(
		'kind'        => prom_pick( 'kind', $data['kind'] ?? '' ),
		'name'        => mb_substr( $name, 0, 200 ),
		'entity_type' => mb_substr( trim( (string) ( $data['entity_type'] ?? '' ) ), 0, 60 ),
		'address'     => trim( (string) ( $data['address'] ?? '' ) ),
		'email'       => sanitize_email( (string) ( $data['email'] ?? '' ) ),
		'phone'       => mb_substr( trim( (string) ( $data['phone'] ?? '' ) ), 0, 40 ),
		'notes'       => trim( (string) ( $data['notes'] ?? '' ) ),
		'updated_at'  => $now,
	);
	if ( $id ) {
		if ( false === $wpdb->update( prom_table( 'parties' ), $row, array( 'id' => $id ) ) ) {
			return 0;
		}
	} else {
		$row['created_at'] = $now;
		if ( ! $wpdb->insert( prom_table( 'parties' ), $row ) ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
	}
	if ( isset( $data['signers'] ) ) {
		prom_save_signers( $id, 'company' === $row['kind'] ? (array) $data['signers'] : array() );
	}
	return $id;
}

/**
 * Replace a party's signers. Rows with an id are updated, rows without one
 * added, and signers left out are removed (unless a note names them, then
 * they stay).
 *
 * @param int   $party_id Party.
 * @param array $rows     Signers.
 */
function prom_save_signers( $party_id, $rows ) {
	global $wpdb;
	$t    = prom_table( 'signers' );
	$have = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE party_id = %d", $party_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$keep = array();
	$n    = 0;
	foreach ( $rows as $r ) {
		$name = trim( (string) ( $r['name'] ?? '' ) );
		if ( '' === $name ) {
			continue;
		}
		$n  += 10;
		$row = array(
			'name'  => mb_substr( $name, 0, 200 ),
			'title' => trim( (string) ( $r['title'] ?? '' ) ),
			'email' => sanitize_email( (string) ( $r['email'] ?? '' ) ),
			'sort'  => $n,
		);
		$sid = (int) ( $r['id'] ?? 0 );
		if ( $sid && in_array( $sid, $have, true ) ) {
			$wpdb->update( $t, $row, array( 'id' => $sid ) );
			$keep[] = $sid;
		} else {
			$row['party_id'] = $party_id;
			$wpdb->insert( $t, $row );
			$keep[] = (int) $wpdb->insert_id;
		}
	}
	foreach ( array_diff( $have, $keep ) as $sid ) {
		$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . prom_table( 'notes' ) . ' WHERE maker_signer_id = %d', $sid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $used ) {
			$wpdb->delete( $t, array( 'id' => $sid ) );
		}
	}
}

/**
 * Email addresses for a party: its own, then its signers'.
 *
 * @param array $party Party with signers.
 * @return string[]
 */
function prom_party_emails( $party ) {
	$out = array();
	if ( ! empty( $party['email'] ) && is_email( $party['email'] ) ) {
		$out[] = $party['email'];
	}
	foreach ( (array) ( $party['signers'] ?? array() ) as $s ) {
		if ( ! empty( $s['email'] ) && is_email( $s['email'] ) ) {
			$out[] = $s['email'];
		}
	}
	return array_values( array_unique( array_map( 'strtolower', $out ) ) );
}

/* ----- Notes ----- */

/**
 * @param int $id Note.
 * @return array|null With maker and payee (parties with signers).
 */
function prom_note( $id ) {
	global $wpdb;
	$n = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'notes' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $n ) {
		return null;
	}
	$n['maker'] = prom_party( (int) $n['maker_id'] );
	$n['payee'] = prom_party( (int) $n['payee_id'] );
	return $n;
}

/**
 * @return array[] All notes, newest first, with maker_name / payee_name.
 */
function prom_notes() {
	global $wpdb;
	$p = prom_table( 'parties' );
	return (array) $wpdb->get_results( 'SELECT n.*, m.name AS maker_name, y.name AS payee_name FROM ' . prom_table( 'notes' ) . " n LEFT JOIN {$p} m ON m.id = n.maker_id LEFT JOIN {$p} y ON y.id = n.payee_id ORDER BY n.dated DESC, n.id DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * A note's display name: its title, or "Maker to Payee".
 *
 * @param array $n Note (from prom_note or prom_notes).
 * @return string
 */
function prom_note_name( $n ) {
	if ( ! empty( $n['title'] ) ) {
		return $n['title'];
	}
	$m = $n['maker']['name'] ?? ( $n['maker_name'] ?? '?' );
	$p = $n['payee']['name'] ?? ( $n['payee_name'] ?? '?' );
	/* translators: 1: amount 2: borrower 3: lender */
	return sprintf( __( '%1$s note: %2$s to %3$s', 'promissory' ), prom_money( $n['principal'] ), $m, $p );
}

/**
 * Check and clean note fields from a form.
 *
 * @param array $in Raw (unslashed) input.
 * @return array array( 'row' => fields, 'errors' => string[] )
 */
function prom_clean_note( $in ) {
	$e   = array();
	$row = array(
		'title'          => mb_substr( sanitize_text_field( (string) ( $in['title'] ?? '' ) ), 0, 200 ),
		'status'         => prom_pick( 'status', $in['status'] ?? 'draft' ),
		'maker_id'       => absint( $in['maker_id'] ?? 0 ),
		'maker_signer_id' => absint( $in['maker_signer_id'] ?? 0 ) ? absint( $in['maker_signer_id'] ) : null,
		'payee_id'       => absint( $in['payee_id'] ?? 0 ),
		'advances'       => empty( $in['advances'] ) ? 0 : 1,
		'rate_type'      => prom_pick( 'rate_type', $in['rate_type'] ?? '' ),
		'afr_term'       => prom_pick( 'afr_term', $in['afr_term'] ?? 'mid' ),
		'afr_comp'       => prom_pick( 'afr_comp', $in['afr_comp'] ?? '' ),
		'rate_set'       => prom_pick( 'rate_set', $in['rate_set'] ?? '' ),
		'day_count'      => prom_pick( 'day_count', $in['day_count'] ?? '' ),
		'compound'       => prom_pick( 'compound', $in['compound'] ?? '' ),
		'interest_freq'  => prom_pick( 'interest_freq', $in['interest_freq'] ?? 'annual' ),
		'principal_type' => prom_pick( 'principal_type', $in['principal_type'] ?? '' ),
		'pay_freq'       => prom_pick( 'pay_freq', $in['pay_freq'] ?? 'annual' ),
		'grace_days'     => max( 0, (int) ( $in['grace_days'] ?? 30 ) ),
		'governing_law'  => mb_substr( sanitize_text_field( (string) ( $in['governing_law'] ?? '' ) ), 0, 60 ),
		'venue'          => mb_substr( sanitize_text_field( (string) ( $in['venue'] ?? '' ) ), 0, 150 ),
		'legend'         => empty( $in['legend'] ) ? 0 : 1,
		'extra_terms'    => sanitize_textarea_field( (string) ( $in['extra_terms'] ?? '' ) ),
		'notes'          => sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ),
	);
	foreach ( array( 'dated', 'maturity_date', 'interest_first', 'pay_first' ) as $k ) {
		$d = prom_parse_date( $in[ $k ] ?? '' );
		if ( false === $d ) {
			$e[] = sprintf( /* translators: %s: field */ __( '%s is not a valid date.', 'promissory' ), $k );
			$d   = null;
		}
		$row[ $k ] = $d;
	}
	$row['principal']    = prom_parse_money( $in['principal'] ?? '' );
	$row['credit_limit'] = prom_parse_money( $in['credit_limit'] ?? '' );
	$row['pay_amount']   = prom_parse_money( $in['pay_amount'] ?? '' );
	foreach ( array( 'fixed_rate', 'rate_min', 'rate_max', 'afr_pct', 'amort_years' ) as $k ) {
		$v         = trim( str_replace( '%', '', (string) ( $in[ $k ] ?? '' ) ) );
		$row[ $k ] = '' === $v || ! is_numeric( $v ) ? null : (float) $v;
	}
	if ( null === $row['afr_pct'] ) {
		$row['afr_pct'] = 100;
	}

	if ( ! $row['maker_id'] || ! $row['payee_id'] ) {
		$e[] = __( 'Choose the borrower (maker) and the lender (payee).', 'promissory' );
	} elseif ( $row['maker_id'] === $row['payee_id'] ) {
		$e[] = __( 'The borrower and the lender must be different.', 'promissory' );
	}
	if ( ! $row['dated'] ) {
		$e[] = __( 'Enter the date of the note.', 'promissory' );
	}
	if ( null === $row['principal'] || $row['principal'] < 0 ) {
		$e[] = __( 'Enter the principal amount.', 'promissory' );
		$row['principal'] = 0;
	}
	if ( $row['maturity_date'] && $row['dated'] && $row['maturity_date'] <= $row['dated'] ) {
		$e[] = __( 'The maturity date must be after the note date.', 'promissory' );
	}
	if ( 'fixed' === $row['rate_type'] && null === $row['fixed_rate'] ) {
		$e[] = __( 'Enter the fixed interest rate.', 'promissory' );
	}
	if ( 'combo' === $row['rate_type'] && null === $row['rate_min'] && null === $row['rate_max'] ) {
		$e[] = __( 'Enter a minimum and/or maximum rate.', 'promissory' );
	}
	if ( null !== $row['rate_min'] && null !== $row['rate_max'] && $row['rate_min'] > $row['rate_max'] ) {
		$e[] = __( 'The minimum rate is above the maximum.', 'promissory' );
	}
	if ( 'fixed' === $row['rate_type'] ) {
		$row['rate_set'] = 'note';
	}
	if ( in_array( $row['principal_type'], array( 'installments', 'amortized', 'balloon' ), true ) && ! $row['pay_first'] ) {
		$e[] = __( 'Enter the first payment date.', 'promissory' );
	}
	if ( 'installments' === $row['principal_type'] && ! $row['pay_amount'] ) {
		$e[] = __( 'Enter the installment amount.', 'promissory' );
	}
	if ( 'balloon' === $row['principal_type'] && ! $row['amort_years'] ) {
		$e[] = __( 'Enter the amortization period (years) for the balloon.', 'promissory' );
	}
	if ( in_array( $row['principal_type'], array( 'amortized', 'balloon' ), true ) ) {
		$row['interest_freq'] = $row['pay_freq']; // Interest is paid with each level payment.
	}
	if ( 'maturity' !== $row['interest_freq'] && ! $row['interest_first'] && $row['dated'] ) {
		$row['interest_first'] = in_array( $row['principal_type'], array( 'amortized', 'balloon' ), true ) && $row['pay_first'] ? $row['pay_first'] : substr( $row['dated'], 0, 4 ) . '-12-31';
	}
	if ( in_array( $row['status'], array( 'active', 'paid' ), true ) && ! $row['maturity_date'] ) {
		$e[] = __( 'Enter the maturity date.', 'promissory' );
	}
	return array(
		'row'    => $row,
		'errors' => $e,
	);
}

/**
 * Save a note (fields already cleaned).
 *
 * @param array $row Fields.
 * @param int   $id  Note to update (0 = new).
 * @return int Note ID, 0 on failure.
 */
function prom_save_note( $row, $id = 0 ) {
	global $wpdb;
	$now               = current_time( 'mysql', true );
	$row['updated_at'] = $now;
	if ( $id ) {
		return false === $wpdb->update( prom_table( 'notes' ), $row, array( 'id' => $id ) ) ? 0 : $id;
	}
	$row['created_at'] = $now;
	$row['created_by'] = get_current_user_id() ? get_current_user_id() : null;
	return $wpdb->insert( prom_table( 'notes' ), $row ) ? (int) $wpdb->insert_id : 0;
}

/* ----- Ledger entries ----- */

/**
 * A note's entries in date order (advances before payments on the same day).
 *
 * @param int $note_id Note.
 * @return array[]
 */
function prom_entries( $note_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'entries' ) . " WHERE note_id = %d ORDER BY entry_date, FIELD(type, 'advance', 'adjustment', 'payment'), id", $note_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Add or update an entry.
 *
 * @param array $data note_id, entry_date, type, amount, alloc (auto|manual), to_interest, to_principal, memo; id to update.
 * @return int|string Entry ID, or an error message.
 */
function prom_save_entry( $data ) {
	global $wpdb;
	$type = prom_pick( 'entry_type', $data['type'] ?? '' );
	$date = prom_parse_date( $data['entry_date'] ?? '' );
	if ( ! $date ) {
		return __( 'Enter a valid date.', 'promissory' );
	}
	$row = array(
		'note_id'      => (int) $data['note_id'],
		'entry_date'   => $date,
		'type'         => $type,
		'alloc'        => 'auto',
		'to_interest'  => null,
		'to_principal' => null,
		'memo'         => mb_substr( sanitize_text_field( (string) ( $data['memo'] ?? '' ) ), 0, 255 ),
		'rate'         => null,
		'updated_at'   => current_time( 'mysql', true ),
	);
	if ( 'advance' === $type ) {
		// A rate typed in locks this advance to it; blank = worked out from the note's terms.
		$r = trim( str_replace( '%', '', (string) ( $data['rate'] ?? '' ) ) );
		if ( '' !== $r ) {
			if ( ! is_numeric( $r ) || (float) $r < 0 || (float) $r > 100 ) {
				return __( 'The rate must be a percent between 0 and 100.', 'promissory' );
			}
			$row['rate'] = (float) $r;
		}
		if ( isset( $data['initial'] ) ) {
			$row['initial'] = $data['initial'] ? 1 : 0;
		}
	}
	if ( 'adjustment' === $type ) {
		$ti = prom_parse_money( $data['to_interest'] ?? '' );
		$tp = prom_parse_money( $data['to_principal'] ?? '' );
		if ( ! $ti && ! $tp ) {
			return __( 'An adjustment needs an interest and/or principal amount (use minus to reduce).', 'promissory' );
		}
		$row['alloc']        = 'manual';
		$row['to_interest']  = $ti ? $ti : 0;
		$row['to_principal'] = $tp ? $tp : 0;
		$row['amount']       = round( $row['to_interest'] + $row['to_principal'], 2 );
	} else {
		$amt = prom_parse_money( $data['amount'] ?? '' );
		if ( ! $amt || $amt <= 0 ) {
			return __( 'Enter an amount above zero.', 'promissory' );
		}
		$row['amount'] = $amt;
		if ( 'payment' === $type && 'manual' === ( $data['alloc'] ?? '' ) ) {
			$ti = prom_parse_money( $data['to_interest'] ?? '' );
			$ti = null === $ti ? 0 : $ti;
			if ( $ti < 0 || $ti > $amt ) {
				return __( 'The interest part must be between zero and the payment.', 'promissory' );
			}
			$row['alloc']        = 'manual';
			$row['to_interest']  = $ti;
			$row['to_principal'] = round( $amt - $ti, 2 );
		}
	}
	$id = (int) ( $data['id'] ?? 0 );
	if ( $id ) {
		return false === $wpdb->update( prom_table( 'entries' ), $row, array( 'id' => $id, 'note_id' => $row['note_id'] ) ) ? __( 'Not saved.', 'promissory' ) : $id;
	}
	$row['created_at'] = $row['updated_at'];
	$row['created_by'] = get_current_user_id() ? get_current_user_id() : null;
	return $wpdb->insert( prom_table( 'entries' ), $row ) ? (int) $wpdb->insert_id : __( 'Not saved.', 'promissory' );
}

/* ----- Log ----- */

/**
 * @param int|null $note_id Note.
 * @param string   $kind    change|email|reminder|statement|afr.
 * @param string   $summary One line.
 * @param string   $detail  More.
 * @param string   $ref     Key for "already done" checks (e.g. a due date).
 */
function prom_log( $note_id, $kind, $summary, $detail = '', $ref = '' ) {
	global $wpdb;
	$wpdb->insert(
		prom_table( 'log' ),
		array(
			'note_id'    => $note_id ? (int) $note_id : null,
			'kind'       => $kind,
			'ref'        => '' !== $ref ? mb_substr( $ref, 0, 40 ) : null,
			'summary'    => mb_substr( $summary, 0, 255 ),
			'detail'     => $detail,
			'user_id'    => get_current_user_id() ? get_current_user_id() : null,
			'created_at' => current_time( 'mysql', true ),
		)
	);
}

/**
 * Was this logged already?
 *
 * @param int    $note_id Note.
 * @param string $kind    Kind.
 * @param string $ref     Ref.
 * @return bool
 */
function prom_logged( $note_id, $kind, $ref ) {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . prom_table( 'log' ) . ' WHERE note_id = %d AND kind = %s AND ref = %s LIMIT 1', $note_id, $kind, $ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * @param int $note_id Note.
 * @param int $limit   Rows.
 * @return array[]
 */
function prom_log_for( $note_id, $limit = 50 ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'log' ) . ' WHERE note_id = %d ORDER BY id DESC LIMIT %d', $note_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
