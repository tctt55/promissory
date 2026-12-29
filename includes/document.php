<?php
/**
 * The printable note and Schedule A.
 *
 * The note is an HTML template (Settings → Note template) with {fields}.
 * The clauses that depend on the terms (rate, day count, payment schedule,
 * signature block) are written here from the note's settings. The default
 * template follows the layout of a common family/business note; have it
 * reviewed by your own attorney before relying on it.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/**
 * A whole number in words (up to the trillions). Works in floats, so it is
 * safe on 32-bit PHP for amounts over 2,147,483,647.
 *
 * @param int|float $n Number.
 * @return string Lower case.
 */
function prom_words( $n ) {
	$n     = floor( abs( (float) $n ) );
	$ones  = array( 'zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen' );
	$tens  = array( '', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety' );
	$small = function ( $n ) use ( $ones, $tens ) {
		$out = array();
		if ( $n >= 100 ) {
			$out[] = $ones[ intdiv( $n, 100 ) ] . ' hundred';
			$n    %= 100;
		}
		if ( $n >= 20 ) {
			$out[] = $tens[ intdiv( $n, 10 ) ] . ( $n % 10 ? '-' . $ones[ $n % 10 ] : '' );
		} elseif ( $n > 0 ) {
			$out[] = $ones[ $n ];
		}
		return implode( ' ', $out );
	};
	if ( $n < 1 ) {
		return 'zero';
	}
	$out = array();
	foreach ( array( array( 1e12, 'trillion' ), array( 1e9, 'billion' ), array( 1e6, 'million' ), array( 1e3, 'thousand' ), array( 1.0, '' ) ) as $s ) {
		if ( $n >= $s[0] ) {
			$chunk = floor( $n / $s[0] );
			$out[] = trim( $small( (int) $chunk ) . ' ' . $s[1] );
			$n    -= $chunk * $s[0];
		}
	}
	return implode( ' ', $out );
}

/**
 * "TWO HUNDRED THOUSAND AND NO/100 DOLLARS".
 *
 * @param float $amount Amount.
 * @return string
 */
function prom_money_words( $amount ) {
	$amount  = round( abs( (float) $amount ), 2 );
	$dollars = floor( $amount );
	$c       = (int) round( ( $amount - $dollars ) * 100 );
	if ( 100 === $c ) {
		++$dollars;
		$c = 0;
	}
	return strtoupper( prom_words( $dollars ) ) . ' AND ' . ( $c ? sprintf( '%02d', $c ) : 'NO' ) . '/100 DOLLARS';
}

/**
 * "four percent (4.0%)" for whole numbers, else "4.25%".
 *
 * @param float $pct Percent.
 * @return string
 */
function prom_pct_words( $pct ) {
	$pct = (float) $pct;
	if ( abs( $pct - round( $pct ) ) < 0.00001 ) {
		return prom_words( (int) round( $pct ) ) . ' percent (' . number_format( $pct, 1 ) . '%)';
	}
	return prom_pct( $pct );
}

/** "1st", "2nd", "31st". */
function prom_ordinal( $n ) {
	$n = (int) $n;
	$s = array( 'th', 'st', 'nd', 'rd' );
	$v = $n % 100;
	return $n . ( $s[ ( $v - 20 ) % 10 ] ?? $s[ $v ] ?? $s[0] );
}

/**
 * "on December 31 of each year", "on the 15th day of each month"...
 *
 * @param string $first Y-m-d.
 * @param string $freq  monthly|quarterly|annual.
 * @return string
 */
function prom_when_phrase( $first, $freq ) {
	$d   = (int) substr( $first, 8, 2 );
	$eom = (int) gmdate( 't', strtotime( $first ) ) === $d;
	switch ( $freq ) {
		case 'monthly':
			return $eom ? 'on the last day of each month' : 'on the ' . prom_ordinal( $d ) . ' day of each month';
		case 'quarterly':
			return 'quarterly on ' . prom_date( $first, 'F j' ) . ' and on the same day every third month thereafter';
		default:
			return 'on ' . prom_date( $first, 'F j' ) . ' of each year';
	}
}

/**
 * The rate part of "together with interest ...".
 *
 * @param array $n Note.
 * @return string
 */
function prom_rate_clause( $n ) {
	if ( 'fixed' === $n['rate_type'] ) {
		return 'at ' . prom_pct_words( $n['fixed_rate'] ) . ' per year';
	}
	$terms = array(
		'short' => 'short-term',
		'mid'   => 'mid-term',
		'long'  => 'long-term',
	);
	$comp  = array(
		'annual'    => 'annual',
		'semi'      => 'semiannual',
		'quarterly' => 'quarterly',
		'monthly'   => 'monthly',
	);
	$when  = array(
		'advance' => $n['advances'] ? 'in effect at the time of each advance' : 'in effect on the date of this note',
		'note'    => 'in effect on the date of this note',
		'annual'  => 'in effect for January of each year, adjusted each January 1',
		'monthly' => 'in effect for each month, adjusted monthly',
	);
	$pct   = abs( (float) $n['afr_pct'] - 100 ) > 0.001 ? rtrim( rtrim( number_format( (float) $n['afr_pct'], 2 ), '0' ), '.' ) . '% of ' : '';
	$afr   = $pct . 'the ' . $terms[ $n['afr_term'] ] . ' Applicable Federal Rate (' . $comp[ $n['afr_comp'] ] . ' compounding) published by the Internal Revenue Service ' . $when[ $n['rate_set'] ];
	if ( 'afr' === $n['rate_type'] ) {
		return 'at a rate per year equal to ' . $afr;
	}
	$min = null === $n['rate_min'] ? null : (float) $n['rate_min'];
	$max = null === $n['rate_max'] ? null : (float) $n['rate_max'];
	if ( null !== $min && null === $max ) {
		return 'at ' . prom_pct_words( $min ) . ' per year or, if higher, ' . $afr;
	}
	if ( null === $min && null !== $max ) {
		return 'at a rate per year equal to ' . $afr . ', but not more than ' . prom_pct_words( $max ) . ' per year';
	}
	return 'at a rate per year equal to ' . $afr . ', but not less than ' . prom_pct_words( $min ) . ' nor more than ' . prom_pct_words( $max ) . ' per year';
}

/** Day count sentence. */
function prom_day_count_clause( $dc ) {
	return array(
		'act365' => 'Interest shall be computed on the basis of a 365-day year for the actual number of days elapsed.',
		'actact' => 'Interest shall be computed for the actual number of days elapsed on the basis of a 365-day year, or a 366-day year in a leap year.',
		'365nl'  => 'Interest shall be computed on the basis of a 365-day year for the actual number of days elapsed, except that no interest shall accrue on February 29.',
		'act360' => 'Interest shall be computed on the basis of a 360-day year for the actual number of days elapsed.',
		'30360'  => 'Interest shall be computed on the basis of a 360-day year consisting of twelve 30-day months.',
	)[ $dc ] ?? '';
}

/**
 * The payment schedule items (a., b., c. ...), as <li> HTML.
 *
 * @param array $n Note.
 * @return string
 */
function prom_payment_items( $n ) {
	$li    = array();
	$level = in_array( $n['principal_type'], array( 'amortized', 'balloon' ), true );
	if ( ! $level ) {
		if ( 'maturity' === $n['interest_freq'] || ! $n['interest_first'] ) {
			$li[] = 'Accrued interest shall be due and payable on the Maturity Date.';
		} else {
			$li[] = 'Accrued interest on the outstanding principal balance shall be due and payable ' . prom_when_phrase( $n['interest_first'], $n['interest_freq'] ) . ', beginning ' . prom_date( $n['interest_first'] ) . ', and continuing until all principal and accrued interest have been paid in full.';
		}
	}
	$unit = array(
		'monthly'   => 'month',
		'quarterly' => 'quarter',
		'annual'    => 'year',
	)[ $n['pay_freq'] ] ?? 'year';
	if ( 'installments' === $n['principal_type'] && $n['pay_first'] ) {
		$amt  = (float) $n['pay_amount'];
		$li[] = 'Beginning ' . prom_date( $n['pay_first'] ) . ', and ' . prom_when_phrase( $n['pay_first'], $n['pay_freq'] ) . ' thereafter, Maker shall pay Payee ' . prom_money_words( $amt ) . ' (' . prom_money( $amt ) . ') toward the outstanding principal balance, or the remaining principal balance if less than ' . prom_money( $amt ) . '.';
	}
	if ( $level && $n['pay_first'] ) {
		$amt  = prom_level_payment( $n );
		$freq = array(
			'monthly'   => 'monthly',
			'quarterly' => 'quarterly',
			'annual'    => 'annual',
		)[ $n['pay_freq'] ];
		$s    = 'Beginning ' . prom_date( $n['pay_first'] ) . ', and ' . prom_when_phrase( $n['pay_first'], $n['pay_freq'] ) . ' thereafter, Maker shall pay Payee equal ' . $freq . ' installments of principal and interest of ' . prom_money_words( $amt ) . ' (' . prom_money( $amt ) . ') each';
		if ( 'balloon' === $n['principal_type'] && $n['amort_years'] ) {
			$s .= ', calculated on a ' . rtrim( rtrim( number_format( (float) $n['amort_years'], 2 ), '0' ), '.' ) . '-year amortization schedule';
		}
		$li[] = $s . ', applied first to accrued interest and then to principal.';
	}
	$li[] = 'All outstanding principal and accrued but unpaid interest shall be due and payable in full on the Maturity Date.';
	unset( $unit );
	return '<li>' . implode( '</li><li>', array_map( 'esc_html', $li ) ) . '</li>';
}

/**
 * The maker's signature block.
 *
 * @param array $n Note (with maker).
 * @return string HTML.
 */
function prom_signature_block( $n ) {
	$m = $n['maker'];
	if ( ! $m ) {
		return '';
	}
	$line = '<div class="prom-sig-line"></div>';
	if ( 'company' === $m['kind'] ) {
		$s = null;
		if ( $n['maker_signer_id'] && isset( $m['signers'][ (int) $n['maker_signer_id'] ] ) ) {
			$s = $m['signers'][ (int) $n['maker_signer_id'] ];
		} elseif ( $m['signers'] ) {
			$s = reset( $m['signers'] );
		}
		return '<p class="prom-sig-maker"><strong>' . esc_html( $m['name'] ) . '</strong></p>' . $line
			. '<p class="prom-sig-name">By: ' . esc_html( $s ? $s['name'] : '' ) . ( $s && $s['title'] ? '<br>' . nl2br( esc_html( $s['title'] ) ) : '' ) . '</p>';
	}
	return $line . '<p class="prom-sig-name">' . esc_html( $m['name'] ) . '</p>';
}

/** The default note template. */
function prom_default_template() {
	return <<<'HTML'
<h1 class="prom-title">Promissory Note</h1>
{legend}
<p class="prom-dated"><strong>Dated: <u>{dated}</u></strong><span><strong>{principal}</strong></span></p>
<p class="prom-intro">FOR VALUE RECEIVED, {maker_name} promises to pay to the order of {payee_name}, in immediately available funds, the principal sum of <strong>{principal_words} ({principal})</strong>{advances_clause}, along with interest {rate_clause}.</p>
<ol class="prom-sections">
<li><strong>Definitions.</strong> The following terms shall have the respective meanings indicated:
<ol type="a">
<li>"Debt" means the indebtedness evidenced by this note{advances_debt}.</li>
<li>"Maker" means {maker_name}.</li>
<li>"Maturity Date" means {maturity_date}, or such earlier date as all amounts owed under this note have been paid in full.</li>
<li>"Payee" means {payee_name}.</li>
</ol></li>
<li><strong>Interest.</strong> {day_count_clause} {compound_clause}</li>
<li><strong>Payment Schedule.</strong><ol type="a">{payment_items}</ol></li>
<li><strong>Prepayment.</strong> Maker may at any time pay the full amount or any part of this note without the payment of any premium or fee. Payments shall be applied first to accrued but unpaid interest and then to principal.</li>
<li><strong>Default.</strong> The Maker shall be in default under this note if the Maker (i) fails to make any payment owed to the Payee hereunder within {grace_days} days of the date due, or (ii) files for bankruptcy protection, in which case the holder hereof shall have the option to exercise any rights, powers and remedies afforded by law, including the right to declare the unpaid balance on this note mature and payable.</li>
<li><strong>No Waiver by Payee.</strong> No delay by Payee in exercising any power, right or remedy accruing to Payee shall impair any such power, right or remedy or shall be construed to be a waiver of the right to exercise any such power, right or remedy.</li>
<li><strong>Waivers by Maker.</strong> Maker hereby waives notice (including, but not limited to, notices of intent to accelerate, actual acceleration, protest and dishonor), demand and presentment for payment.</li>
<li><strong>Paragraph Headings.</strong> Paragraph headings in this note are for convenience only and shall not be used to interpret or limit the meaning of any provision of this note.</li>
<li><strong>Venue; Choice of Law.</strong> {venue_clause}</li>
<li><strong>Successors and Assigns.</strong> This note and all covenants and agreements contained herein shall be binding upon, and shall inure to the benefit of, the respective legal representatives, heirs, successors and assigns of Maker and Payee.</li>
<li><strong>Records of Payments.</strong> Payee's records, including Schedule A, shall be prima facie evidence of the amounts owing on this note.</li>
<li><strong>Severability.</strong> If any provision of this note is held to be illegal, invalid or unenforceable under present or future laws, the remaining provisions shall not be affected thereby, and this note shall be liberally construed so as to carry out the intent of the parties to it.</li>
<li><strong>Sale and Assignment.</strong> Payee reserves the right, without notice to Maker, to sell participations or assign his, her or its interest, or both, in all or any part of this note.</li>
{extra_terms}
</ol>
<p class="prom-witness">IN WITNESS WHEREOF, this note is executed effective as of the date set forth above.</p>
<div class="prom-signature">{maker_signature}</div>
HTML;
}

/**
 * Fields for the template.
 *
 * @param array $n Note (with maker and payee).
 * @return array {field} => HTML.
 */
function prom_template_fields( $n ) {
	$e      = 'esc_html';
	$law    = $n['governing_law'] ? $n['governing_law'] : prom_settings()['governing_law'];
	$venue  = $n['venue'] ? $n['venue'] : prom_settings()['venue'];
	$extras = '';
	foreach ( preg_split( '/\R{2,}/', trim( (string) $n['extra_terms'] ) ) as $p ) {
		if ( '' !== trim( $p ) ) {
			$extras .= '<li>' . nl2br( esc_html( trim( $p ) ) ) . '</li>';
		}
	}
	return array(
		'{legend}'           => $n['legend'] ? '<p class="prom-legend">THIS NOTE HAS NOT BEEN REGISTERED UNDER THE SECURITIES ACT OF 1933, OR QUALIFIED UNDER ANY STATE BLUE SKY LAW AND NO PORTION HEREOF MAY BE OFFERED OR SOLD UNLESS REGISTERED AND QUALIFIED PURSUANT TO PROVISIONS OF SAID ACTS OR AN EXEMPTION FROM SUCH REGISTRATION AND QUALIFICATION IS AVAILABLE.</p>' : '',
		'{dated}'            => $e( prom_date( $n['dated'] ) ),
		'{principal}'        => $e( prom_money( $n['principal'] ) ),
		'{principal_words}'  => $e( prom_money_words( $n['principal'] ) ),
		'{maker_name}'       => $e( $n['maker']['name'] ?? '' ),
		'{payee_name}'       => $e( $n['payee']['name'] ?? '' ),
		'{advances_clause}'  => $n['advances'] ? ', plus such future advances as the Payee makes to the Maker' . ( (float) $n['credit_limit'] > 0 ? ' (not more than ' . $e( prom_money( $n['credit_limit'] ) ) . ' outstanding in all)' : '' ) : '',
		'{advances_debt}'    => $n['advances'] ? ', including all future advances' : '',
		'{rate_clause}'      => $e( prom_rate_clause( $n ) ),
		'{maturity_date}'    => $e( prom_date( $n['maturity_date'] ) ),
		'{day_count_clause}' => $e( prom_day_count_clause( $n['day_count'] ) ),
		'{compound_clause}'  => 'at_due' === $n['compound'] ? 'Interest not paid when due shall be added to principal on each interest payment date and shall thereafter bear interest as principal.' : 'Accrued but unpaid interest shall not bear interest.',
		'{payment_items}'    => prom_payment_items( $n ),
		'{grace_days}'       => $e( prom_words( (int) $n['grace_days'] ) . ' (' . (int) $n['grace_days'] . ')' ),
		'{venue_clause}'     => $e( ( $venue ? 'This note is performable in ' . $venue . ', which shall be the proper place of venue, and it' : 'This note' ) . ' SHALL BE GOVERNED BY AND CONSTRUED UNDER THE LAWS OF THE STATE OF ' . strtoupper( $law ) . ' AND THE UNITED STATES.' ),
		'{extra_terms}'      => $extras,
		'{maker_signature}'  => prom_signature_block( $n ),
		'{footer}'           => $e( 'Promissory Note from ' . ( $n['maker']['name'] ?? '' ) . ' to ' . ( $n['payee']['name'] ?? '' ) ),
	);
}

/**
 * The note as HTML (body only).
 *
 * @param array $n Note (with maker and payee).
 * @return string
 */
function prom_note_html( $n ) {
	$tpl = trim( (string) prom_settings()['template'] );
	return strtr( '' !== $tpl ? $tpl : prom_default_template(), prom_template_fields( $n ) );
}

/**
 * Schedule A as an HTML table.
 *
 * @param array            $n      Note.
 * @param Prom_Ledger|null $ledger Filled from the ledger; null = blank lines.
 * @param array            $opts   blank (lines when empty, default 30), from, to (Y-m-d), email (inline styles).
 * @return string
 */
function prom_schedule_a_html( $n, $ledger = null, $opts = array() ) {
	$opts  = array_merge(
		array(
			'blank' => 30,
			'from'  => null,
			'to'    => null,
			'email' => false,
		),
		$opts
	);
	$td    = $opts['email'] ? ' style="border:1px solid #999;padding:3px 6px;text-align:right"' : '';
	$tdl   = $opts['email'] ? ' style="border:1px solid #999;padding:3px 6px"' : '';
	$th    = $opts['email'] ? ' style="border:1px solid #999;padding:3px 6px;background:#eee"' : '';
	$label = prom_row_labels();
	$html  = '<table class="prom-sched"' . ( $opts['email'] ? ' style="border-collapse:collapse;font-size:12px"' : '' ) . '><thead>';
	$html .= '<tr><th colspan="8"' . $th . '>Schedule A<br>Loan Advances and Repayments</th></tr><tr>';
	foreach ( array( 'Date of Advance or Repayment', 'Description', 'Amount of Advance', 'Interest Rate %', 'Interest for Current Year (or Partial Year)', 'Unpaid Accrued Interest', 'Repayments Made', 'Balance Owed' ) as $h ) {
		$html .= '<th' . $th . '>' . esc_html( $h ) . '</th>';
	}
	$html .= '</tr></thead><tbody>';
	$rows  = $ledger ? $ledger->rows : array();
	$shown = 0;
	foreach ( $rows as $r ) {
		if ( ( $opts['from'] && $r['date'] < $opts['from'] ) || ( $opts['to'] && $r['date'] > $opts['to'] ) ) {
			continue;
		}
		++$shown;
		$desc = $label[ $r['kind'] ] ?? $r['kind'];
		if ( 'payment' === $r['kind'] ) {
			if ( abs( $r['to_principal'] ) < 0.005 ) {
				$desc .= ' (' . __( 'interest', 'promissory' ) . ')';
			} elseif ( abs( $r['to_interest'] ) < 0.005 ) {
				$desc .= ' (' . __( 'principal', 'promissory' ) . ')';
			} else {
				$desc .= ' (' . prom_money( $r['to_interest'] ) . ' interest, ' . prom_money( $r['to_principal'] ) . ' principal)';
			}
		} elseif ( 'adjustment' === $r['kind'] ) {
			$desc .= ' (' . ( $r['to_interest'] ? prom_money( $r['to_interest'] ) . ' interest' : '' ) . ( $r['to_interest'] && $r['to_principal'] ? ', ' : '' ) . ( $r['to_principal'] ? prom_money( $r['to_principal'] ) . ' principal' : '' ) . ')';
		}
		if ( $r['memo'] ) {
			$desc .= ': ' . $r['memo'];
		}
		$html .= '<tr class="is-' . esc_attr( $r['kind'] ) . '">'
			. '<td' . $tdl . '>' . esc_html( prom_date( $r['date'], 'n/j/Y' ) ) . '</td>'
			. '<td' . $tdl . '>' . esc_html( $desc ) . '</td>'
			. '<td' . $td . '>' . ( $r['advance'] ? esc_html( prom_money( $r['advance'] ) ) : '' ) . '</td>'
			. '<td' . $td . '>' . ( null !== $r['rate'] ? esc_html( prom_pct( $r['rate'] ) ) : '' ) . '</td>'
			. '<td' . $td . '>' . esc_html( prom_money( $r['interest_ytd'] ) ) . '</td>'
			. '<td' . $td . '>' . esc_html( prom_money( $r['accrued'] ) ) . '</td>'
			. '<td' . $td . '>' . ( $r['repayment'] ? esc_html( prom_money( $r['repayment'] ) ) : '' ) . '</td>'
			. '<td' . $td . '>' . esc_html( prom_money( $r['balance'] ) ) . '</td></tr>';
	}
	if ( ! $shown ) {
		for ( $i = 0; $i < (int) $opts['blank']; $i++ ) {
			$html .= '<tr class="is-blank">' . str_repeat( '<td' . $td . '>&nbsp;</td>', 8 ) . '</tr>';
		}
	}
	return $html . '</tbody></table>';
}
