<?php
/**
 * The interest engine. Nothing about interest is stored: it is worked out
 * day by day from the note's terms and its ledger entries.
 *
 * Each advance is a "tranche" with its own rate when the rate is set at each
 * advance (as in a note that charges "4% or, if higher, the mid-term AFR in
 * effect at the time of each advance"). Principal repaid comes off the
 * oldest advance first.
 *
 * One day, in order:
 *   1. the day's interest accrues on the principal owed going into the day
 *      (rate x day-count weight);
 *   2. advances and adjustments dated that day are added. They earn interest
 *      from the next day, so interest runs for the days between dates
 *      (an advance on Nov 5 repaid Dec 31 earns 56 days);
 *   3. payments dated that day are applied: unpaid interest first, then
 *      principal (unless split by hand). A payment therefore covers
 *      interest through its own date;
 *   4. on an interest due date, unpaid interest is added to principal when
 *      the note compounds; a Schedule A line is written on due dates and
 *      on December 31.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/**
 * The share of a year one day counts for.
 *
 * @param string $date Y-m-d.
 * @param string $dc   act365|actact|365nl|act360|30360.
 * @return float
 */
function prom_day_weight( $date, $dc ) {
	$y    = (int) substr( $date, 0, 4 );
	$m    = (int) substr( $date, 5, 2 );
	$d    = (int) substr( $date, 8, 2 );
	$leap = ( 0 === $y % 4 && 0 !== $y % 100 ) || 0 === $y % 400;
	switch ( $dc ) {
		case 'actact':
			return 1 / ( $leap ? 366 : 365 );
		case '365nl':
			return ( 2 === $m && 29 === $d ) ? 0.0 : 1 / 365;
		case 'act360':
			return 1 / 360;
		case '30360':
			// Every month counts 30 days: the 31st counts none, the last day of
			// February makes up the difference (3 days, or 2 in a leap year).
			if ( 31 === $d ) {
				return 0.0;
			}
			if ( 2 === $m ) {
				$last = $leap ? 29 : 28;
				if ( $d === $last ) {
					return ( 30 - $last + 1 ) / 360;
				}
			}
			return 1 / 360;
		case 'act365':
		default:
			return 1 / 365;
	}
}

/**
 * The note's rate on a date, before any lock: fixed, AFR x percent, or the
 * AFR held between a minimum and maximum.
 *
 * @param array  $note Note.
 * @param string $date Y-m-d.
 * @return array array( 'rate' => float|null, 'warning' => string )
 */
function prom_rate_on( $note, $date ) {
	if ( 'fixed' === $note['rate_type'] ) {
		return array(
			'rate'    => null === $note['fixed_rate'] ? null : (float) $note['fixed_rate'],
			'warning' => '',
		);
	}
	$afr  = prom_afr_on( $date, $note['afr_term'], $note['afr_comp'] );
	$warn = '';
	$rate = null;
	if ( null !== $afr['rate'] ) {
		$rate = round( $afr['rate'] * (float) $note['afr_pct'] / 100, 4 );
		if ( ! $afr['exact'] ) {
			/* translators: 1: month needed 2: month used */
			$warn = sprintf( __( 'No AFR on file for %1$s; used %2$s.', 'promissory' ), prom_afr_month_label( substr( $date, 0, 7 ) . '-01' ), prom_afr_month_label( $afr['month'] ) );
		}
	} else {
		/* translators: %s: month */
		$warn = sprintf( __( 'No AFR on file for %s or before.', 'promissory' ), prom_afr_month_label( substr( $date, 0, 7 ) . '-01' ) );
	}
	if ( 'combo' === $note['rate_type'] ) {
		$min = null === $note['rate_min'] ? null : (float) $note['rate_min'];
		$max = null === $note['rate_max'] ? null : (float) $note['rate_max'];
		if ( null === $rate ) {
			$rate = null !== $min ? $min : $max; // Without an AFR, the floor (or cap) is all we know.
		} else {
			if ( null !== $min && $rate < $min ) {
				$rate = $min;
			}
			if ( null !== $max && $rate > $max ) {
				$rate = $max;
			}
		}
	}
	return array(
		'rate'    => $rate,
		'warning' => $warn,
	);
}

/**
 * Add months, keeping the day of the month (or the month's last day when
 * the first date was a month end or the day does not exist).
 *
 * @param string $date Y-m-d.
 * @param int    $n    Months.
 * @return string
 */
function prom_add_months( $date, $n ) {
	$y   = (int) substr( $date, 0, 4 );
	$m   = (int) substr( $date, 5, 2 );
	$d   = (int) substr( $date, 8, 2 );
	$eom = (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $y ) ) === $d;
	$t   = $m - 1 + $n;
	$ny  = $y + intdiv( $t, 12 ) - ( $t < 0 && 0 !== $t % 12 ? 1 : 0 );
	$nm  = ( ( $t % 12 ) + 12 ) % 12 + 1;
	$len = (int) gmdate( 't', gmmktime( 0, 0, 0, $nm, 1, $ny ) );
	return sprintf( '%04d-%02d-%02d', $ny, $nm, $eom ? $len : min( $d, $len ) );
}

/** Months between payments. */
function prom_freq_months( $freq ) {
	return array(
		'monthly'   => 1,
		'quarterly' => 3,
		'annual'    => 12,
	)[ $freq ] ?? 12;
}

/**
 * Dates from $first every $freq, up to $last.
 *
 * @param string|null $first Y-m-d.
 * @param string      $freq  monthly|quarterly|annual.
 * @param string|null $last  Y-m-d (inclusive); null = 100 years.
 * @return string[]
 */
function prom_series( $first, $freq, $last ) {
	if ( ! $first ) {
		return array();
	}
	$out  = array();
	$step = prom_freq_months( $freq );
	for ( $k = 0; $k < 1200; $k++ ) {
		$d = prom_add_months( $first, $k * $step );
		if ( $last && $d > $last ) {
			break;
		}
		$out[] = $d;
	}
	return $out;
}

/**
 * Interest due dates: the series, then maturity.
 *
 * @param array $note Note.
 * @return string[] Y-m-d, sorted, unique.
 */
function prom_interest_dates( $note ) {
	$out = 'maturity' === $note['interest_freq'] ? array() : prom_series( $note['interest_first'], $note['interest_freq'], $note['maturity_date'] );
	if ( $note['maturity_date'] ) {
		$out[] = $note['maturity_date'];
	}
	$out = array_values( array_unique( $out ) );
	sort( $out );
	return $out;
}

/**
 * Level payment for a loan.
 *
 * @param float $p Principal.
 * @param float $r Rate per period (0.01 = 1%).
 * @param int   $n Payments.
 * @return float
 */
function prom_pmt( $p, $r, $n ) {
	if ( $n <= 0 ) {
		return $p;
	}
	if ( abs( $r ) < 1e-12 ) {
		return round( $p / $n, 2 );
	}
	return round( $p * $r / ( 1 - pow( 1 + $r, -$n ) ), 2 );
}

/**
 * The level payment for an amortized or balloon note: the one entered, or
 * worked out from the principal, the rate on the first payment date and the
 * number of payments (to maturity, or over the amortization years).
 *
 * @param array $note Note.
 * @return float
 */
function prom_level_payment( $note ) {
	if ( (float) $note['pay_amount'] > 0 ) {
		return (float) $note['pay_amount'];
	}
	$ppy = 12 / prom_freq_months( $note['pay_freq'] );
	$n   = 'balloon' === $note['principal_type'] && $note['amort_years']
		? (int) round( (float) $note['amort_years'] * $ppy )
		: count( prom_series( $note['pay_first'], $note['pay_freq'], $note['maturity_date'] ) );
	$rate = prom_rate_on( $note, $note['pay_first'] ? $note['pay_first'] : $note['dated'] )['rate'];
	return prom_pmt( (float) $note['principal'], (float) $rate / 100 / $ppy, max( 1, $n ) );
}

/**
 * Scheduled principal (lump and installments) or level payments (amortized
 * and balloon) by date. The maturity date always has 'rest' => true: what
 * is left is due then.
 *
 * @param array $note Note.
 * @return array[] Y-m-d => array( 'amount' => float, 'rest' => bool )
 */
function prom_principal_dates( $note ) {
	$out = array();
	if ( in_array( $note['principal_type'], array( 'installments', 'amortized', 'balloon' ), true ) ) {
		$amt = 'installments' === $note['principal_type'] ? (float) $note['pay_amount'] : prom_level_payment( $note );
		foreach ( prom_series( $note['pay_first'], $note['pay_freq'], $note['maturity_date'] ) as $d ) {
			$out[ $d ] = array(
				'amount' => $amt,
				'rest'   => false,
			);
		}
	}
	if ( $note['maturity_date'] ) {
		$out[ $note['maturity_date'] ] = array(
			'amount' => $out[ $note['maturity_date'] ]['amount'] ?? 0,
			'rest'   => true,
		);
	}
	ksort( $out );
	return $out;
}

/**
 * Day-by-day ledger for one note.
 */
class Prom_Ledger {

	/** @var array */
	public $note;
	/** @var array[] Entries not yet applied, in order. */
	protected $queue = array();
	/** @var string|null Last day done (Y-m-d). */
	public $day = null;
	/** @var array[] amt, rate (locked) or null, date. */
	public $tranches = array();
	/** @var float Unpaid interest. */
	public $accrued = 0.0;
	/** @var array Running totals. */
	public $totals = array(
		'advanced'       => 0.0,
		'interest'       => 0.0,
		'interest_paid'  => 0.0,
		'principal_paid' => 0.0,
		'paid'           => 0.0,
		'capitalized'    => 0.0,
	);
	/** @var array[] Year => interest, interest_paid, principal_paid, advanced. */
	public $years = array();
	/** @var array[] Schedule A lines. */
	public $rows = array();
	/** @var string[] */
	public $warnings = array();
	/** @var array Y-m-d => total interest accrued through that day (interest due dates). */
	public $snaps = array();
	/** @var bool Write Schedule A lines. */
	public $record = true;

	/** @var array Interest due dates as keys. */
	protected $due = array();
	/** @var float Interest since the last Schedule A line. */
	protected $since = 0.0;
	/** @var array Rate cache. */
	protected $rates = array();

	/**
	 * @param array      $note    Note row.
	 * @param array|null $entries Entries (null = read them).
	 */
	public function __construct( $note, $entries = null ) {
		$this->note  = $note;
		$this->queue = null === $entries ? prom_entries( (int) $note['id'] ) : array_values( $entries );
		usort(
			$this->queue,
			function ( $a, $b ) {
				$o = array(
					'advance'    => 0,
					'adjustment' => 1,
					'payment'    => 2,
				);
				return strcmp( $a['entry_date'], $b['entry_date'] ) ?: ( $o[ $a['type'] ] <=> $o[ $b['type'] ] ) ?: ( (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 ) );
			}
		);
		$this->due = array_flip( prom_interest_dates( $note ) );
		$start     = $note['dated'];
		if ( $this->queue && ( ! $start || $this->queue[0]['entry_date'] < $start ) ) {
			$start = $this->queue[0]['entry_date'];
		}
		$this->day = $start ? gmdate( 'Y-m-d', strtotime( $start . ' -1 day' ) ) : null;
	}

	/** Principal owed. */
	public function principal() {
		$s = 0.0;
		foreach ( $this->tranches as $t ) {
			$s += $t['amt'];
		}
		return round( $s, 2 );
	}

	/** Rate a tranche earns on a day. */
	public function rate( $t, $date ) {
		if ( null !== $t['rate'] ) {
			return $t['rate'];
		}
		$key = 'monthly' === $this->note['rate_set'] ? substr( $date, 0, 7 ) . '-01' : substr( $date, 0, 4 ) . '-01-01';
		if ( ! isset( $this->rates[ $key ] ) ) {
			$this->rates[ $key ] = $this->base( $key );
		}
		return $this->rates[ $key ];
	}

	/** The note's rate on a date (warnings collected). */
	protected function base( $date ) {
		$r = prom_rate_on( $this->note, $date );
		if ( $r['warning'] ) {
			$this->warnings[ $r['warning'] ] = $r['warning'];
		}
		return null === $r['rate'] ? 0.0 : (float) $r['rate'];
	}

	/** Locked rate for a new tranche, or null when it floats. */
	protected function lock( $date, $given = null ) {
		if ( null !== $given && '' !== $given ) {
			return (float) $given;
		}
		switch ( $this->note['rate_set'] ) {
			case 'note':
				return $this->base( $this->note['dated'] ? $this->note['dated'] : $date );
			case 'advance':
				return $this->base( $date );
			default:
				return null;
		}
	}

	/** Add principal (an advance, adjustment or capitalized interest). */
	protected function add( $amt, $date, $rate = null ) {
		$t                = array(
			'amt'  => (float) $amt,
			'rate' => $this->lock( $date, $rate ),
			'date' => $date,
		);
		$this->tranches[] = $t;
		return $t;
	}

	/** Take principal off, oldest advance first. Returns what came off. */
	protected function reduce( $amt ) {
		$left = (float) $amt;
		foreach ( $this->tranches as $i => $t ) {
			if ( $left <= 0 ) {
				break;
			}
			$take                      = min( $t['amt'], $left );
			$this->tranches[ $i ]['amt'] = round( $t['amt'] - $take, 10 );
			$left                     -= $take;
		}
		$this->tranches = array_values(
			array_filter(
				$this->tranches,
				function ( $t ) {
					return abs( $t['amt'] ) > 0.0000001;
				}
			)
		);
		if ( $left > 0.005 ) {
			// Overpaid: carried as a credit (negative principal).
			$this->tranches[] = array(
				'amt'  => -$left,
				'rate' => 0.0,
				'date' => $this->day,
			);
			$this->warnings['over'] = __( 'More principal was repaid than was owed; the excess shows as a credit.', 'promissory' );
		}
		return (float) $amt;
	}

	/** @param string $y Year. */
	protected function year( $y ) {
		if ( ! isset( $this->years[ $y ] ) ) {
			$this->years[ $y ] = array(
				'interest'       => 0.0,
				'interest_paid'  => 0.0,
				'principal_paid' => 0.0,
				'advanced'       => 0.0,
			);
		}
	}

	/** Write a Schedule A line. */
	protected function line( $kind, $extra = array() ) {
		$y = substr( $this->day, 0, 4 );
		$this->year( $y );
		if ( $this->record ) {
			$this->rows[] = array_merge(
				array(
					'date'         => $this->day,
					'kind'         => $kind,
					'memo'         => '',
					'entry_id'     => 0,
					'advance'      => 0.0,
					'rate'         => null,
					'interest'     => round( $this->since, 2 ),
					'interest_ytd' => round( $this->years[ $y ]['interest'], 2 ),
					'repayment'    => 0.0,
					'to_interest'  => 0.0,
					'to_principal' => 0.0,
					'accrued'      => round( $this->accrued, 2 ),
					'balance'      => $this->principal(),
				),
				$extra
			);
		}
		$this->since = 0.0;
	}

	/**
	 * Apply one payment (also used for projected payments).
	 *
	 * @param float      $amount Amount.
	 * @param float|null $to_int Interest part (null = unpaid interest first).
	 * @return array to_interest, to_principal.
	 */
	public function pay( $amount, $to_int = null ) {
		$amount = (float) $amount;
		$ti     = null === $to_int ? min( $amount, max( 0.0, round( $this->accrued, 2 ) ) ) : (float) $to_int;
		$tp     = round( $amount - $ti, 2 );
		$this->accrued -= $ti;
		if ( abs( $this->accrued ) < 0.005 ) {
			$this->accrued = 0.0;
		}
		if ( $tp > 0 ) {
			$this->reduce( $tp );
		}
		$y = substr( $this->day, 0, 4 );
		$this->year( $y );
		$this->years[ $y ]['interest_paid']  += $ti;
		$this->years[ $y ]['principal_paid'] += $tp;
		$this->totals['interest_paid']       += $ti;
		$this->totals['principal_paid']      += $tp;
		$this->totals['paid']                += $amount;
		return array(
			'to_interest'  => round( $ti, 2 ),
			'to_principal' => $tp,
		);
	}

	/**
	 * Run through a date (inclusive).
	 *
	 * @param string $until Y-m-d.
	 */
	public function run_to( $until, $hold_due = false ) {
		if ( ! $this->day ) {
			return;
		}
		$this->finish_day();
		while ( $this->day < $until ) {
			$this->day = gmdate( 'Y-m-d', strtotime( $this->day . ' +1 day' ) );
			$this->one_day( $hold_due && $this->day >= $until );
		}
	}

	/** @var bool The last day ran without its due-date step (see run_to( $d, true )). */
	protected $held = false;

	/** Run the due-date step that run_to( $d, true ) held back. */
	public function finish_day() {
		if ( $this->held ) {
			$this->held = false;
			$this->due_step();
		}
	}

	/**
	 * The day in $this->day.
	 *
	 * @param bool $hold_due Leave the due-date step for finish_day() (so a
	 *                       projected payment lands before interest compounds).
	 */
	protected function one_day( $hold_due = false ) {
		$d = $this->day;
		$y = substr( $d, 0, 4 );
		$this->year( $y );

		// 1. The day's interest, on what was owed going into the day.
		$w = prom_day_weight( $d, $this->note['day_count'] );
		if ( $w > 0 ) {
			$day = 0.0;
			foreach ( $this->tranches as $t ) {
				if ( $t['amt'] > 0 ) {
					$day += $t['amt'] * $this->rate( $t, $d ) / 100 * $w;
				}
			}
			$this->accrued                 += $day;
			$this->since                   += $day;
			$this->totals['interest']      += $day;
			$this->years[ $y ]['interest'] += $day;
		}

		// 2. Advances and adjustments (earning interest from tomorrow).
		$payments = array();
		while ( $this->queue && $this->queue[0]['entry_date'] === $d ) {
			$e = array_shift( $this->queue );
			if ( 'payment' === $e['type'] ) {
				$payments[] = $e;
				continue;
			}
			if ( 'advance' === $e['type'] ) {
				$t                              = $this->add( (float) $e['amount'], $d, $e['rate'] );
				$this->totals['advanced']      += (float) $e['amount'];
				$this->years[ $y ]['advanced'] += (float) $e['amount'];
				$this->line(
					'advance',
					array(
						'entry_id' => (int) ( $e['id'] ?? 0 ),
						'memo'     => (string) $e['memo'],
						'advance'  => (float) $e['amount'],
						'rate'     => null !== $t['rate'] ? $t['rate'] : $this->rate( $t, $d ),
					)
				);
			} else { // Adjustment: change in interest and/or principal owed.
				$ti = (float) $e['to_interest'];
				$tp = (float) $e['to_principal'];
				$this->accrued                 += $ti;
				$this->totals['interest']      += $ti;
				$this->years[ $y ]['interest'] += $ti;
				if ( $tp > 0 ) {
					$this->add( $tp, $d );
				} elseif ( $tp < 0 ) {
					$this->reduce( -$tp );
				}
				$this->line(
					'adjustment',
					array(
						'entry_id'     => (int) ( $e['id'] ?? 0 ),
						'memo'         => (string) $e['memo'],
						'to_interest'  => $ti,
						'to_principal' => $tp,
					)
				);
			}
		}

		// 3. Payments.
		foreach ( $payments as $e ) {
			$split = $this->pay( (float) $e['amount'], 'manual' === $e['alloc'] ? (float) $e['to_interest'] : null );
			$this->line(
				'payment',
				array(
					'entry_id'     => (int) ( $e['id'] ?? 0 ),
					'memo'         => (string) $e['memo'],
					'repayment'    => (float) $e['amount'],
					'to_interest'  => $split['to_interest'],
					'to_principal' => $split['to_principal'],
				)
			);
		}

		if ( $hold_due ) {
			$this->held = true;
			return;
		}
		$this->due_step();
	}

	/** 4. Due dates and year end, for the day in $this->day. */
	protected function due_step() {
		$d    = $this->day;
		$owed = abs( $this->principal() ) > 0.004 || abs( $this->accrued ) > 0.004;
		if ( isset( $this->due[ $d ] ) ) {
			$this->snaps[ $d ] = $this->totals['interest'];
			if ( $owed ) {
				$this->line( '12-31' === substr( $d, 5 ) ? 'due_year_end' : 'due' );
			}
			if ( 'at_due' === $this->note['compound'] && $this->accrued > 0.005 ) {
				$amt                            = round( $this->accrued, 2 );
				$this->accrued                 -= $amt;
				$this->totals['capitalized']   += $amt;
				$this->add( $amt, $d );
				$this->line( 'capitalized', array( 'to_principal' => $amt ) );
			}
		} elseif ( '12-31' === substr( $d, 5 ) && $owed ) {
			$this->line( 'year_end' );
		}
	}
}

/**
 * A note's ledger through a date (today by default).
 *
 * @param array       $note    Note.
 * @param string|null $until   Y-m-d.
 * @param array|null  $entries Entries (null = read).
 * @return Prom_Ledger
 */
function prom_ledger( $note, $until = null, $entries = null ) {
	$l = new Prom_Ledger( $note, $entries );
	$l->run_to( $until ? $until : current_time( 'Y-m-d' ) );
	return $l;
}

/**
 * Labels for Schedule A lines.
 *
 * @return string[]
 */
function prom_row_labels() {
	return array(
		'advance'      => __( 'Advance', 'promissory' ),
		'payment'      => __( 'Payment', 'promissory' ),
		'adjustment'   => __( 'Adjustment', 'promissory' ),
		'due'          => __( 'Interest due', 'promissory' ),
		'due_year_end' => __( 'Interest due (year end)', 'promissory' ),
		'year_end'     => __( 'Year end', 'promissory' ),
		'capitalized'  => __( 'Unpaid interest added to principal', 'promissory' ),
	);
}

/**
 * Payments to come, from today to maturity, assuming each is paid in full
 * on its date and nothing else changes.
 *
 * @param array       $note   Note.
 * @param Prom_Ledger $ledger Ledger through today (not changed).
 * @param int         $limit  Most lines.
 * @return array[] date, interest, principal, total, balance (after).
 */
function prom_projection( $note, $ledger, $limit = 400 ) {
	if ( ! $note['maturity_date'] || ! $ledger->day ) {
		return array();
	}
	$l         = clone $ledger;
	$l->record = false;
	$today     = $ledger->day;
	$idates    = array_flip( prom_interest_dates( $note ) );
	$pdates    = prom_principal_dates( $note );
	$level     = in_array( $note['principal_type'], array( 'amortized', 'balloon' ), true );
	$dates     = array_unique( array_merge( array_keys( $idates ), array_keys( $pdates ) ) );
	sort( $dates );
	$out = array();
	foreach ( $dates as $d ) {
		if ( $d <= $today ) {
			continue;
		}
		$l->run_to( $d, true ); // Stop before the due-date step, so the payment comes before any compounding.
		$bal  = $l->principal();
		$acc  = max( 0.0, round( $l->accrued, 2 ) );
		$rest = ! empty( $pdates[ $d ]['rest'] );
		if ( $rest ) {
			$int  = $acc;
			$prin = max( 0.0, $bal );
		} elseif ( $level ) {
			$pay  = min( (float) ( $pdates[ $d ]['amount'] ?? 0 ), $acc + max( 0.0, $bal ) );
			$int  = min( $acc, $pay );
			$prin = round( $pay - $int, 2 );
		} else {
			$int  = isset( $idates[ $d ] ) ? $acc : 0.0;
			$prin = min( max( 0.0, $bal ), (float) ( $pdates[ $d ]['amount'] ?? 0 ) );
		}
		if ( $int + $prin < 0.005 ) {
			continue;
		}
		$l->pay( $int + $prin, $int );
		$l->finish_day();
		$out[] = array(
			'date'      => $d,
			'interest'  => round( $int, 2 ),
			'principal' => round( $prin, 2 ),
			'total'     => round( $int + $prin, 2 ),
			'balance'   => $l->principal(),
		);
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

/**
 * What is owed now: past due (and late, past the grace days), and the next
 * payment.
 *
 * @param array       $note   Note.
 * @param Prom_Ledger $ledger Ledger through today.
 * @return array due_now, late, late_since, next (projection line or null), payoff.
 */
function prom_status( $note, $ledger ) {
	$today = $ledger->day ? $ledger->day : current_time( 'Y-m-d' );
	$grace = (int) $note['grace_days'];
	$level = in_array( $note['principal_type'], array( 'amortized', 'balloon' ), true );
	$pd    = prom_principal_dates( $note );
	$owed  = function ( $cutoff ) use ( $note, $ledger, $pd, $level ) {
		if ( ! $cutoff ) {
			return 0.0;
		}
		$sum  = 0.0;
		$rest = false;
		foreach ( $pd as $d => $p ) {
			if ( $d > $cutoff ) {
				break;
			}
			$sum += $p['amount'];
			$rest = $rest || $p['rest'];
		}
		$paid_p = $ledger->totals['principal_paid'];
		$paid   = $ledger->totals['paid'];
		if ( $rest ) {
			return max( 0.0, $ledger->principal() ) + max( 0.0, round( $ledger->accrued, 2 ) );
		}
		if ( $level ) {
			return max( 0.0, round( $sum - $paid, 2 ) );
		}
		// Interest: everything accrued through the last interest due date.
		$int_due = 0.0;
		foreach ( $ledger->snaps as $d => $total ) {
			if ( $d <= $cutoff ) {
				$int_due = $total;
			}
		}
		$cap = $ledger->totals['capitalized'];
		return max( 0.0, round( $int_due - $cap - $ledger->totals['interest_paid'], 2 ) ) + max( 0.0, round( $sum - $paid_p, 2 ) );
	};
	$due_now = 'active' === $note['status'] ? $owed( $today ) : 0.0;
	$cut     = gmdate( 'Y-m-d', strtotime( $today . ' -' . $grace . ' days' ) );
	$late    = 'active' === $note['status'] ? $owed( $cut ) : 0.0;
	$proj    = 'active' === $note['status'] ? prom_projection( $note, $ledger, 1 ) : array();
	return array(
		'due_now' => $due_now,
		'late'    => $late,
		'next'    => $proj ? $proj[0] : null,
		'payoff'  => round( $ledger->principal() + $ledger->accrued, 2 ),
	);
}

/**
 * The rate (or rates) owed now, for display.
 *
 * @param Prom_Ledger $ledger Ledger.
 * @return string e.g. "4%" or "4% – 4.71%".
 */
function prom_rate_label( $ledger ) {
	$rates = array();
	foreach ( $ledger->tranches as $t ) {
		if ( $t['amt'] > 0 ) {
			$rates[] = (float) $ledger->rate( $t, $ledger->day );
		}
	}
	if ( ! $rates ) {
		$r = prom_rate_on( $ledger->note, $ledger->day ? $ledger->day : current_time( 'Y-m-d' ) )['rate'];
		return prom_pct( $r );
	}
	$lo = min( $rates );
	$hi = max( $rates );
	return abs( $hi - $lo ) < 0.00005 ? prom_pct( $lo ) : prom_pct( $lo ) . ' – ' . prom_pct( $hi );
}
