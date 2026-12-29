<?php
/**
 * IRS Applicable Federal Rates (AFR), one row per month.
 *
 * Fetching: the IRS lists each month's revenue ruling (a PDF) on
 * https://www.irs.gov/applicable-federal-rates. Once a day WordPress checks
 * whether this month or next month is missing; if so it reads that page,
 * downloads the newest rulings and reads Table 1 (short, mid and long-term
 * AFR for annual, semiannual, quarterly and monthly compounding). Months
 * entered or corrected by hand are never overwritten. When the IRS changes
 * its format the fetch reports an error and rates can still be typed in.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

define( 'PROM_AFR_INDEX', 'https://www.irs.gov/applicable-federal-rates' );

/** Columns: term_comp. */
function prom_afr_columns() {
	$out = array();
	foreach ( array( 'short', 'mid', 'long' ) as $t ) {
		foreach ( array( 'annual', 'semi', 'quarterly', 'monthly' ) as $c ) {
			$out[] = $t . '_' . $c;
		}
	}
	return $out;
}

/**
 * All months, newest first (cached for the request).
 *
 * @param bool $fresh Read again.
 * @return array[] 'Y-m-01' => row
 */
function prom_afr_all( $fresh = false ) {
	global $wpdb;
	static $all = null;
	if ( null === $all || $fresh ) {
		$all = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . prom_table( 'afr' ) . ' ORDER BY month DESC', ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$all[ $r['month'] ] = $r;
		}
	}
	return $all;
}

/**
 * The AFR in effect on a date: that month's, or the latest month before it.
 *
 * @param string $date Y-m-d.
 * @param string $term short|mid|long.
 * @param string $comp annual|semi|quarterly|monthly.
 * @return array array( 'rate' => float|null, 'month' => 'Y-m-01'|null, 'exact' => bool )
 */
function prom_afr_on( $date, $term, $comp ) {
	$want = substr( $date, 0, 7 ) . '-01';
	$col  = $term . '_' . $comp;
	foreach ( prom_afr_all() as $month => $r ) {
		if ( $month <= $want && null !== $r[ $col ] ) {
			return array(
				'rate'  => (float) $r[ $col ],
				'month' => $month,
				'exact' => $month === $want,
			);
		}
	}
	return array(
		'rate'  => null,
		'month' => null,
		'exact' => false,
	);
}

/**
 * Save a month. A fetched month never replaces one entered by hand.
 *
 * @param string $month  Y-m-01 (any day; the month is used).
 * @param array  $rates  column => percent.
 * @param string $source irs|manual.
 * @param string $ruling e.g. "Rev. Rul. 2027-2".
 * @return string saved|kept|error
 */
function prom_afr_save( $month, $rates, $source = 'manual', $ruling = '' ) {
	global $wpdb;
	$month = substr( $month, 0, 7 ) . '-01';
	if ( ! prom_parse_date( $month ) ) {
		return 'error';
	}
	$have = prom_afr_all()[ $month ] ?? null;
	if ( $have && 'irs' === $source && 'manual' === $have['source'] ) {
		return 'kept';
	}
	$row = array(
		'month'      => $month,
		'source'     => 'irs' === $source ? 'irs' : 'manual',
		'ruling'     => '' !== $ruling ? mb_substr( $ruling, 0, 40 ) : ( $have['ruling'] ?? null ),
		'updated_at' => current_time( 'mysql', true ),
	);
	foreach ( prom_afr_columns() as $c ) {
		$v         = $rates[ $c ] ?? null;
		$row[ $c ] = null === $v || '' === $v || ! is_numeric( $v ) ? null : round( (float) $v, 3 );
	}
	$ok = $wpdb->replace( prom_table( 'afr' ), $row );
	prom_afr_all( true );
	return false === $ok ? 'error' : 'saved';
}

/* ----- Reading a ruling ----- */

/**
 * Plain text lines from a PDF (uncompressed or Flate streams). Enough for
 * the IRS rulings, which are born-digital.
 *
 * @param string $pdf PDF bytes.
 * @return string[]
 */
function prom_pdf_lines( $pdf ) {
	if ( ! preg_match_all( '/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m ) ) {
		return array();
	}
	$text = '';
	foreach ( $m[1] as $raw ) {
		// Flate streams start with a zlib header (deflate method, check bits); others are used as they are.
		$zlib = isset( $raw[1] ) && 8 === ( ord( $raw[0] ) & 0x0F ) && 0 === ( ord( $raw[0] ) * 256 + ord( $raw[1] ) ) % 31;
		$d    = $zlib && function_exists( 'gzuncompress' ) ? @gzuncompress( $raw ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $d ) {
			$d = $raw;
		}
		if ( false === strpos( $d, 'BT' ) ) {
			continue;
		}
		preg_match_all( '/\[((?:\\\\.|[^\]])*)\]\s*TJ|\(((?:\\\\.|[^)])*)\)\s*Tj|(-?[\d.]+)\s+(-?[\d.]+)\s+T[dD]|T\*|(?:-?[\d.]+\s+){5}(-?[\d.]+)\s+Tm/s', $d, $ops, PREG_SET_ORDER );
		foreach ( $ops as $o ) {
			if ( isset( $o[1] ) && '' !== $o[1] ) {
				preg_match_all( '/\(((?:\\\\.|[^)])*)\)/s', $o[1], $p );
				$text .= implode( '', $p[1] );
			} elseif ( isset( $o[2] ) && '' !== $o[2] ) {
				$text .= $o[2];
			} elseif ( isset( $o[4] ) && '' !== $o[4] ) {
				$text .= 0.0 !== (float) $o[4] ? "\n" : ' ';
			} else {
				$text .= "\n";
			}
		}
		$text .= "\n";
	}
	$text = preg_replace( '/[ \t]+/', ' ', stripcslashes( $text ) );
	return array_values( array_filter( array_map( 'trim', explode( "\n", $text ) ), 'strlen' ) );
}

/**
 * Read Table 1 of an AFR ruling. The PDF's line breaks fall in different
 * places from month to month ("REV. RUL. 2026 / - / 24 TABLE 1", "AFR" on
 * a line of its own), so the table is read as one run of text: the plain
 * "AFR" rows (not "110% AFR" and the like) are short, mid and long-term,
 * each followed by the annual, semiannual, quarterly and monthly rates.
 *
 * @param string[] $lines From prom_pdf_lines().
 * @return array|string array( 'month' => 'Y-m-01', 'ruling' => '...', 'rates' => column => pct ), or an error.
 */
function prom_afr_parse( $lines ) {
	$text = preg_replace( '/\s+/', ' ', implode( ' ', (array) $lines ) );
	if ( ! preg_match( '/REV\.\s*RUL\.\s*(\d{4})\s*-\s*(\d+)\s+TABLE\s+1\b(.*?)(?:TABLE\s+2\b|$)/is', $text, $t ) ) {
		return __( 'Table 1 was not found in the ruling.', 'promissory' );
	}
	$ruling = 'Rev. Rul. ' . $t[1] . '-' . (int) $t[2];
	$table  = $t[3];
	$month  = null;
	if ( preg_match( '/Applicable Federal Rates \(AFR\) for ([A-Za-z]+)\s+(\d{4})/i', $table, $m ) ) {
		$ts = strtotime( '1 ' . $m[1] . ' ' . $m[2] );
		if ( $ts ) {
			$month = gmdate( 'Y-m-01', $ts );
		}
	}
	if ( ! $month ) {
		return __( 'The month was not found in the ruling.', 'promissory' );
	}
	// "AFR 4.60% 4.55% 4.52% 4.51%", but not "110% AFR ...".
	preg_match_all( '/(?<!%)(?<!% )\bAFR\s+([\d.]+)\s*%\s+([\d.]+)\s*%\s+([\d.]+)\s*%\s+([\d.]+)\s*%/', $table, $rows, PREG_SET_ORDER );
	$found = array();
	foreach ( $rows as $r ) {
		$found[] = array_slice( $r, 1, 4 );
	}
	if ( count( $found ) < 3 ) {
		return __( 'Table 1 (short, mid and long-term AFR) was not found in the ruling.', 'promissory' );
	}
	$rates = array();
	foreach ( array( 'short', 'mid', 'long' ) as $i => $term ) {
		foreach ( array( 'annual', 'semi', 'quarterly', 'monthly' ) as $j => $comp ) {
			$v = (float) $found[ $i ][ $j ];
			if ( $v <= 0 || $v > 30 ) {
				return __( 'A rate in Table 1 looks wrong; not saved.', 'promissory' );
			}
			$rates[ $term . '_' . $comp ] = $v;
		}
	}
	return array(
		'month'  => $month,
		'ruling' => $ruling,
		'rates'  => $rates,
	);
}

/**
 * Fetch from the IRS: read the list of rulings and save the newest months
 * that are missing.
 *
 * @param int $max Rulings to look at (newest first).
 * @return array array( 'ok' => bool, 'message' => string, 'saved' => string[] months )
 */
function prom_afr_fetch( $max = 3 ) {
	$out  = array(
		'ok'      => false,
		'message' => '',
		'saved'   => array(),
	);
	$page = wp_remote_get(
		PROM_AFR_INDEX,
		array(
			'timeout'    => 20,
			'user-agent' => 'WordPress; Promissory plugin', // Generic: nothing about this site is sent.
		)
	);
	if ( is_wp_error( $page ) || 200 !== wp_remote_retrieve_response_code( $page ) ) {
		$out['message'] = __( 'Could not read the IRS rates page.', 'promissory' ) . ( is_wp_error( $page ) ? ' ' . $page->get_error_message() : ' HTTP ' . wp_remote_retrieve_response_code( $page ) );
		return prom_afr_fetch_done( $out );
	}
	if ( ! preg_match_all( '#href="((?:https://www\.irs\.gov)?/pub/irs-drop/rr-(\d\d)-(\d\d)\.pdf)"#i', wp_remote_retrieve_body( $page ), $m, PREG_SET_ORDER ) ) {
		$out['message'] = __( 'No rulings found on the IRS rates page (its layout may have changed).', 'promissory' );
		return prom_afr_fetch_done( $out );
	}
	// Newest first by year and number; no duplicates.
	$links = array();
	foreach ( $m as $l ) {
		$links[ $l[2] . $l[3] ] = 0 === strpos( $l[1], 'http' ) ? $l[1] : 'https://www.irs.gov' . $l[1];
	}
	krsort( $links );
	$links  = array_slice( $links, 0, $max, true );
	$errors = array();
	foreach ( $links as $url ) {
		$pdf = wp_remote_get( $url, array( 'timeout' => 30 ) );
		if ( is_wp_error( $pdf ) || 200 !== wp_remote_retrieve_response_code( $pdf ) ) {
			$errors[] = basename( $url ) . ': ' . __( 'download failed', 'promissory' );
			continue;
		}
		$r = prom_afr_parse( prom_pdf_lines( wp_remote_retrieve_body( $pdf ) ) );
		if ( is_string( $r ) ) {
			$errors[] = basename( $url ) . ': ' . $r;
			continue;
		}
		$have = prom_afr_all()[ $r['month'] ] ?? null;
		if ( $have && 'irs' === $have['source'] ) {
			continue; // Already fetched.
		}
		if ( 'saved' === prom_afr_save( $r['month'], $r['rates'], 'irs', $r['ruling'] ) ) {
			$out['saved'][] = $r['month'];
		}
	}
	$out['ok']      = ! $errors || $out['saved'];
	$out['message'] = $out['saved']
		/* translators: %s: months */
		? sprintf( __( 'Saved: %s.', 'promissory' ), implode( ', ', array_map( 'prom_afr_month_label', $out['saved'] ) ) )
		: __( 'No new months.', 'promissory' );
	if ( $errors ) {
		$out['message'] .= ' ' . implode( '; ', $errors );
	}
	return prom_afr_fetch_done( $out );
}

/** Remember the last fetch and log it. */
function prom_afr_fetch_done( $out ) {
	update_option(
		'prom_afr_last_fetch',
		array(
			'at'      => time(),
			'ok'      => $out['ok'],
			'message' => $out['message'],
		),
		false
	);
	prom_log( null, 'afr', mb_substr( $out['message'], 0, 255 ) );
	return $out;
}

/** "January 2027". */
function prom_afr_month_label( $month ) {
	return date_i18n( 'F Y', strtotime( $month ) );
}

/**
 * Daily: fetch when this month (or, from the 15th, next month) is missing.
 */
function prom_afr_daily() {
	if ( ! prom_settings()['afr_fetch'] ) {
		return;
	}
	$now  = current_time( 'Y-m-d' );
	$want = array( substr( $now, 0, 7 ) . '-01' );
	if ( (int) substr( $now, 8, 2 ) >= 15 ) {
		$want[] = gmdate( 'Y-m-01', strtotime( substr( $now, 0, 7 ) . '-01 +1 month' ) );
	}
	$all = prom_afr_all( true );
	foreach ( $want as $m ) {
		if ( ! isset( $all[ $m ] ) ) {
			prom_afr_fetch();
			return;
		}
	}
}
add_action( 'prom_daily', 'prom_afr_daily', 5 );
