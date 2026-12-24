<?php
/**
 * The rules of an offer from outside (F-108, F-109; R-S4 to R-S7), ported from
 * capabilities/content/interest-to-publish/rules/offers.mjs: what is open, who settles it, what approval waits for and
 * what a connector is asked for. Pure: no WordPress, no database, no mail, so tests run them as they are.
 *
 * Which details a type needs and what it waits for are rows of entry-points.yaml, compiled into offers/entry-points.json.
 * Nothing here names classes, robots or TidyCal.
 */

defined( 'ABSPATH' ) || exit;

/** The compiled entry points: channels, needs_catalogue, types. */
function wpcg_offer_config() {
	static $c = null;
	if ( null === $c ) {
		$c = json_decode( (string) file_get_contents( __DIR__ . '/offers/entry-points.json' ), true );
	}
	return is_array( $c ) ? $c : array( 'channels' => array(), 'needs_catalogue' => array(), 'types' => array() );
}

function wpcg_offer_given( $a ) {
	return is_array( $a ) && isset( $a['value'] ) && '' !== $a['value'] && array() !== $a['value'];
}

function wpcg_offer_settled( $a ) {
	return wpcg_offer_given( $a ) && ( $a['confirmed'] ?? true ) !== false;
}

/** Phone numbers (digits only) and email addresses written in a text, except the ones a committee member ticked. */
function wpcg_offer_contacts( $text, array $ticked = array() ) {
	preg_match_all( '/[\w.+-]+@[\w-]+\.[\w.-]*\w/', (string) $text, $m );
	preg_match_all( '/(?<![\w-])(?:\+?61|\(?0)[\d\s().-]{7,}\d(?!\d)/', (string) $text, $t );
	$plain = static function ( $c ) { return false !== strpos( $c, '@' ) ? strtolower( $c ) : preg_replace( '/^61(?=\d{9}$)/', '0', preg_replace( '/\D/', '', $c ) ); };
	$ok    = array_map( $plain, $ticked );
	$phone = array_filter( array_map( static function ( $n ) { return preg_replace( '/\D/', '', $n ); }, $t[0] ), static function ( $n ) { return strlen( $n ) >= 9 && strlen( $n ) <= 12; } );
	return array_values( array_filter( array_unique( array_merge( array_map( 'strtolower', $m[0] ), $phone ) ), static function ( $c ) use ( $ok, $plain ) { return ! in_array( $plain( $c ), $ok, true ); } ) );
}

/** The one contact a committee member ticked for this class's page, as a list. */
function wpcg_offer_ticked( array $answers ) {
	$r = $answers['registration']['value'] ?? array();
	return in_array( $r['mode'] ?? '', array( 'text', 'email' ), true ) && ! empty( $r['show'] ) ? array( (string) $r['to'] ) : array();
}

/** A short text for the page with anyone's contact details taken out. */
function wpcg_offer_scrub( $text, array $ticked = array() ) {
	if ( ! wpcg_offer_contacts( $text, $ticked ) ) {
		return (string) $text;
	}
	$text = preg_replace( array( '/[\w.+-]+@[\w-]+\.[\w.-]*\w/', '/(?<![\w-])(?:\+?61|\(?0)[\d\s().-]{7,}\d(?!\d)/' ), '', (string) $text );
	return trim( preg_replace( '/\s{2,}/', ' ', $text ), " ,;:-" );
}

/** Why an answer that is there still needs the committee, or ''. AC-V2: nobody's contact details go out unticked. */
function wpcg_offer_hold_back( $key, $a, array $answers ) {
	if ( ! wpcg_offer_given( $a ) ) {
		return '';
	}
	if ( 'registration' === $key ) {
		return in_array( $a['value']['mode'] ?? '', array( 'text', 'email' ), true ) && empty( $a['value']['show'] ) ? 'Shown on the class page only if you tick it' : '';
	}
	return in_array( $key, array( 'description', 'body' ), true ) && wpcg_offer_contacts( $a['value'], wpcg_offer_ticked( $answers ) ) ? 'It has a phone number or email address in it' : '';
}

/** Opens a settled offer's details again, each with what was said, so any can be changed before the vote. */
function wpcg_offer_unsettle( $type, array $answers ) {
	foreach ( wpcg_offer_config()['types'][ $type ]['needs'] ?? array() as $key ) {
		if ( wpcg_offer_given( $answers[ $key ] ?? null ) && ( wpcg_offer_config()['needs_catalogue'][ $key ]['blocks'] ?? true ) !== false && 'organiser' !== $key ) {
			$answers[ $key ]['confirmed'] = false;
			if ( 'registration' === $key ) {
				unset( $answers[ $key ]['value']['show'] );
			}
		}
	}
	return $answers;
}

/** What is still open, from the type's needs and the answers so far. The only place that decides it. */
function wpcg_offer_open( $type, array $answers ) {
	$c   = wpcg_offer_config();
	$out = array();
	foreach ( $c['types'][ $type ]['needs'] ?? array() as $key ) {
		$need = $c['needs_catalogue'][ $key ];
		$a    = $answers[ $key ] ?? null;
		$hold = wpcg_offer_hold_back( $key, $a, $answers );
		if ( ( wpcg_offer_settled( $a ) && '' === $hold ) || ( ! empty( $need['only_if_given'] ) && ! $a ) ) {
			continue;
		}
		if ( isset( $need['only_when'] ) && ( $answers[ $need['only_when']['answer'] ]['value']['mode'] ?? null ) !== $need['only_when']['mode'] ) {
			continue;
		}
		$out[] = array(
			'key'     => $key,
			'ask'     => $need['ask'],
			'kind'    => $need['kind'],
			'blocks'  => ( $need['blocks'] ?? true ) !== false,
			'options' => $a['options'] ?? null,
			'value'   => $a['value'] ?? null,
			'note'    => '' !== $hold ? $hold : ( $a['note'] ?? null ),
			'owner'   => $a ? ( $need['owner_if_unconfirmed'] ?? 'wpcg' ) : $need['owner'],
		);
	}
	return $out;
}

function wpcg_offer_blocking( $type, array $answers ) {
	return array_values( array_filter( wpcg_offer_open( $type, $answers ), static function ( $n ) { return $n['blocks']; } ) );
}

/** First start and last end, in Sydney wall-clock time, or nulls. */
function wpcg_offer_span( array $answers ) {
	$day   = wpcg_offer_settled( $answers['date'] ?? null ) ? $answers['date']['value'] : null;
	$slots = wpcg_offer_given( $answers['sessions'] ?? null ) ? $answers['sessions']['value'] : array();
	if ( ! $day || ! $slots ) {
		return array( 'starts' => null, 'ends' => null );
	}
	return array( 'starts' => $day . 'T' . min( array_column( $slots, 'start' ) ), 'ends' => $day . 'T' . max( array_column( $slots, 'end' ) ) );
}

/** Whether an answer a committee member typed or tapped is a real one for this kind of detail. $today: YYYY-MM-DD, Sydney. */
function wpcg_offer_answer_ok( $kind, $v, $today ) {
	switch ( $kind ) {
		case 'date':
			return is_string( $v ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && $v >= $today;
		case 'sessions':
			if ( ! is_array( $v ) || ! $v || count( $v ) > 6 ) {
				return false;
			}
			foreach ( $v as $s ) {
				$hhmm = '/^([01]\d|2[0-3]):[0-5]\d$/';
				if ( ! is_array( $s ) || ! preg_match( $hhmm, (string) ( $s['start'] ?? '' ) ) || ! preg_match( $hhmm, (string) ( $s['end'] ?? '' ) ) || $s['start'] >= $s['end'] ) {
					return false;
				}
			}
			return true;
		case 'registration':
			$mode = is_array( $v ) ? ( $v['mode'] ?? '' ) : '';
			$to   = is_array( $v ) ? trim( (string) ( $v['to'] ?? '' ) ) : '';
			if ( in_array( $mode, array( 'tidycal', 'none' ), true ) ) {
				return true;
			}
			return ( 'link' === $mode && 1 === preg_match( '#^https?://[^\s]+\.[^\s]+$#', $to ) )
				|| ( 'email' === $mode && ! empty( $v['show'] ) && false !== filter_var( $to, FILTER_VALIDATE_EMAIL ) )
				|| ( 'text' === $mode && ! empty( $v['show'] ) && strlen( preg_replace( '/\D/', '', $to ) ) >= 8 );
		case 'number':
			return is_int( $v ) && $v > 0 && $v < 1000;
		case 'text':
		case 'file':
			return is_string( $v ) && '' !== trim( $v );
	}
	return false;
}

/** What approval waits for, from the type's waits_for rows: for example array( 'booking_link' ). */
function wpcg_offer_wants( $type, array $answers ) {
	$out = array();
	foreach ( wpcg_offer_config()['types'][ $type ]['waits_for'] ?? array() as $want => $w ) {
		if ( ( $answers[ $w['answer'] ]['value']['mode'] ?? null ) === $w['mode'] ) {
			$out[] = $want;
		}
	}
	return $out;
}

/** What the connector says of a page's open times: 'right' (the class time and no other), 'wrong' or 'unknown'. */
function wpcg_offer_times( array $answer ) {
	if ( ! isset( $answer['class_slot'], $answer['other_slots'] ) ) {
		return 'unknown';
	}
	return true === $answer['class_slot'] && 0 === (int) $answer['other_slots'] ? 'right' : 'wrong';
}

/**
 * One booking per session, as the booking connector asks for it. Never the organiser's email or phone.
 * $fixed: a test id every booking shares, so staging makes one page however often it is walked.
 */
function wpcg_offer_bookings( $item_id, $title, array $answers, $prefix = 'wpcg-', $fixed = '', $zone = 'Australia/Sydney' ) {
	$mins = static function ( $t ) { return (int) substr( $t, 0, 2 ) * 60 + (int) substr( $t, 3 ); };
	$many = count( $answers['sessions']['value'] ) > 1;
	$utc  = static function ( $t ) use ( $answers, $zone ) { return ( new DateTimeImmutable( $answers['date']['value'] . ' ' . $t, new DateTimeZone( $zone ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ); };
	$day  = ( new DateTimeImmutable( $answers['date']['value'] ) )->format( 'l j F Y' );
	$out  = array();
	foreach ( $answers['sessions']['value'] as $i => $s ) {
		$out[] = array(
			'unique_id'        => $fixed ? $fixed : $prefix . $item_id . '-' . ( $i + 1 ),
			'request_id'       => $prefix . $item_id . '-' . ( $i + 1 ),
			'title'            => $many && ! empty( $s['label'] ) ? $title . ': ' . $s['label'] : $title,
			'provider_name'    => (string) $answers['organiser']['value'],
			'class_date'       => $answers['date']['value'],
			'start_time'       => $s['start'],
			'duration_minutes' => $mins( $s['end'] ) - $mins( $s['start'] ),
			'max_participants' => (int) $answers['capacity']['value'],
			'starts_at'        => $utc( $s['start'] ),
			'ends_at'          => $utc( $s['end'] ),
			'description'      => '<p>' . $day . ', ' . wpcg_offer_clock( $s['start'] ) . ' to ' . wpcg_offer_clock( $s['end'] ) . ', ' . htmlspecialchars( wpcg_offer_scrub( $answers['venue']['value'] ?? '' ), ENT_QUOTES ) . '.</p>',
		);
	}
	return $out;
}

/** A booking page is https on tidycal.com or on the site's own booking address (a setting), whole host names only. */
function wpcg_offer_booking_url_ok( $url, array $hosts = array() ) {
	$p = parse_url( (string) $url );
	return 'https' === ( $p['scheme'] ?? '' ) && empty( $p['user'] ) && in_array( strtolower( $p['host'] ?? '' ), array_merge( array( 'tidycal.com' ), array_map( 'strtolower', $hosts ) ), true );
}

function wpcg_offer_clock( $t ) {
	$h = (int) substr( $t, 0, 2 );
	return ( $h % 12 ?: 12 ) . ':' . substr( $t, 3, 2 ) . ( $h < 12 ? ' am' : ' pm' );
}

/** The line that tells people how to join. */
function wpcg_offer_join( array $answers ) {
	$r = $answers['registration']['value'] ?? null;
	if ( ! $r || ( in_array( $r['mode'], array( 'text', 'email' ), true ) && empty( $r['show'] ) ) ) {
		return '';
	}
	$r['note'] = wpcg_offer_scrub( $r['note'] ?? '' );
	switch ( $r['mode'] ) {
		case 'text':
			return 'To register, text ' . $r['to'] . ( empty( $r['note'] ) ? '.' : ' with: ' . lcfirst( rtrim( $r['note'], '. ' ) ) . '.' );
		case 'email':
			return 'To register, email ' . $r['to'] . '.';
		case 'link':
			return 'Register at ' . $r['to'];
		case 'tidycal':
			return 'Book online.';           // the booking links take its place when the page is published
	}
	return 'Just turn up.';
}

/** The engine's own answers for this type, so its draft post, mails and voting screen work as for any submission. */
function wpcg_offer_fields( $type, $title, array $answers ) {
	$ticked = wpcg_offer_ticked( $answers );
	$title  = wpcg_offer_scrub( $title );
	$v      = static function ( $k ) use ( $answers, $ticked ) { return in_array( $k, array( 'description', 'body' ), true ) ? (string) ( $answers[ $k ]['value'] ?? '' ) : wpcg_offer_scrub( $answers[ $k ]['value'] ?? '', $ticked ); };
	if ( 'guest_post' === $type ) {
		return array( 'title' => $title, 'body' => $v( 'body' ), 'author_line' => $v( 'author_line' ) );
	}
	$span  = wpcg_offer_span( $answers );
	$lines = array( $v( 'description' ) );
	$slots = $answers['sessions']['value'] ?? array();
	if ( count( $slots ) > 1 ) {
		$rows = array();
		foreach ( $slots as $s ) {
			$s      = array( 'label' => wpcg_offer_scrub( $s['label'] ?? '' ), 'about' => wpcg_offer_scrub( $s['about'] ?? '' ) ) + $s;
			$rows[] = wpcg_offer_clock( $s['start'] ) . ' to ' . wpcg_offer_clock( $s['end'] ) . ( empty( $s['label'] ) ? '' : ', ' . $s['label'] ) . ( empty( $s['about'] ) ? '' : ': ' . $s['about'] );
		}
		$lines[] = implode( "\n", $rows );
	}
	// "Book online" only where approval really waits for a booking page.
	$lines[] = 'tidycal' === ( $answers['registration']['value']['mode'] ?? '' ) && ! wpcg_offer_wants( $type, $answers ) ? '' : wpcg_offer_join( $answers );
	return array(
		'title'       => $title,
		'start'       => (string) $span['starts'],
		'end'         => (string) $span['ends'],
		'venue'       => $v( 'venue' ),
		'description' => implode( "\n\n", array_filter( $lines, 'strlen' ) ),
		'organiser'   => $v( 'organiser' ),
		'cost'        => $v( 'cost' ),
		'link'        => 'link' === ( $answers['registration']['value']['mode'] ?? '' ) ? $answers['registration']['value']['to'] : '',
	);
}
