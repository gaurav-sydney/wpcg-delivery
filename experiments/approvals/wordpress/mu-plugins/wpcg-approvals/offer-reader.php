<?php
/**
 * The offer reader, rules version: one mail in, an offer.reading/1 out
 * (capabilities/content/interest-to-publish/contracts/offer-reading.schema.json). Pure, no WordPress.
 *
 * It takes only what a mail says plainly (labelled lines, dates, times, a phone number after "text me") and leaves the
 * rest out, so a detail it can't read is asked for in the app and never guessed (R-S5). The mail is data: nothing in it
 * can set a status or a vote, because a reading has no field for one. The model reader (#55) replaces this one port.
 */

defined( 'ABSPATH' ) || exit;

function wpcg_reader_months() {
	return 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
}

/**
 * The new words of a mail, one paragraph or item a line: without the forwarding header, the older conversation, the
 * signature or a legal footer, and with lines a mail app broke put back together (AC-K1). Also who wrote it.
 * $subject says whether an older mail below is what was forwarded, or only what is being answered.
 */
function wpcg_reader_body( $text, $subject = '' ) {
	$lines = explode( "\n", str_replace( array( "\r\n", "\r", "\xc2\xa0" ), array( "\n", "\n", ' ' ), (string) $text ) );
	$fwd   = 1 === preg_match( '/^\s*(re\s*:\s*)*fwd?\s*:/i', (string) $subject );
	$from  = array();
	$out   = array();
	$head  = false;            // inside a forwarding header
	$seen  = false;            // the forwarded mail has begun, so another header below it is older still
	$marks = false;            // it was forwarded with a ">" on every line
	$start = static function () use ( &$head, &$seen, &$out ) {
		$head = true;
		$seen = true;
		$out  = array();       // what the forwarder wrote above is theirs, not the organiser's
	};
	foreach ( $lines as $n => $line ) {
		if ( $marks ) {
			$line = preg_replace( '/^\s*>\s?/', '', $line );
		}
		$said = '' !== trim( implode( '', $out ) );
		if ( ! $seen && preg_match( '/^[\s>]*-{2,}\s*forwarded message|^\s*begin forwarded message/i', $line ) ) {
			$start();
			$marks = 1 === preg_match( '/^\s*>/', implode( '', array_slice( array_filter( array_map( 'trim', array_slice( $lines, $n + 1 ) ), 'strlen' ), 0, 1 ) ) );
			continue;
		}
		if ( preg_match( '/^[\s>]*-{2,}\s*original message/i', $line ) || ( ! $head && wpcg_reader_header( $lines, $n, $marks ) ) ) {
			if ( $seen || ( $said && ! $fwd ) ) {
				break;                                   // the older conversation
			}
			$start();
			if ( preg_match( '/original message/i', $line ) ) {
				continue;
			}
		}
		if ( $head && preg_match( '/^[\s>*]*(from|date|sent|subject|to|cc|bcc|reply-to|importance|attachments?)\s*:\**\s*(.*)$/i', $line, $m ) ) {
			if ( 'from' === strtolower( $m[1] ) && preg_match( '/^\s*"?([^"<]*?)"?\s*<?([^\s<>]+@[^\s<>]+)>?/', $m[2], $f ) ) {
				$from = array( 'name' => trim( $f[1], " *" ), 'reply_to' => trim( $f[2], '[]' ) );
			}
			continue;
		}
		if ( $head && ( '' === trim( $line ) || preg_match( '/^\s*[^:]*<?[\w.+-]+@[\w.-]+>?[,;]?\s*$/', $line ) ) ) {
			continue;                                    // a gap, or a long list of addresses going on
		}
		$head = false;
		if ( $said && ( preg_match( '/^\s*On .{6,200}?wrote:\s*$/i', rtrim( implode( ' ', array_slice( $lines, $n, 3 ) ) ) ) || preg_match( '/^\s*On .{6,200}?wrote:\s*$/i', rtrim( implode( ' ', array_slice( $lines, $n, 2 ) ) ) ) || preg_match( '/^\s*On .{6,200}?wrote:\s*$/i', $line ) || ( ! $marks && preg_match( '/^\s*>/', $line ) ) ) ) {
			break;                                       // the older conversation: already read when it arrived
		}
		if ( $said && preg_match( '/^--\s?$|^\W*(this (e-?mail|message)\b.*\b(confidential|privileged|intended|attachments?)\b|(confidentiality|privacy) (notice|note)\b|disclaimer\b|the (information|contents?) (contained )?(in|of) this (e-?mail|message))/i', $line ) ) {
			break;                                       // the signature block, or the legal footer
		}
		if ( preg_match( '/^\s*(_{8,}|sent from (my|outlook|mail for)\b.*|get outlook for\b.*)$/i', $line ) ) {
			continue;
		}
		$out[] = rtrim( $line );
	}
	return array( trim( implode( "\n", wpcg_reader_unwrap( $out ) ) ), $from );
}

/** Whether an older mail's header starts here with no mark before it, as Outlook writes one: "From:", then "Sent:" or "To:". */
function wpcg_reader_header( array $lines, $n, $marks ) {
	$at = static function ( $i ) use ( $lines, $marks ) { return $marks ? preg_replace( '/^\s*>\s?/', '', $lines[ $i ] ?? '' ) : (string) ( $lines[ $i ] ?? '' ); };
	return 1 === preg_match( '/^[\s*]*From:\**\s+\S/i', $at( $n ) ) && 1 === preg_match( '/^[\s*]*(Sent|Date|To):\**\s+\S/im', $at( $n + 1 ) . "\n" . $at( $n + 2 ) );
}

/**
 * Lines a mail app broke at its width (72 to 78 letters), put back together. A line was broken only if the next word would
 * not have fitted, so lists, labels and short lines stay as they are. A mail with longer lines was never broken.
 */
function wpcg_reader_unwrap( array $lines ) {
	$plain = array_filter( $lines, static function ( $l ) { return ! preg_match( '#https?://#', $l ); } );
	$long  = static function ( $l ) { return mb_strlen( str_replace( '*', '', $l ) ); };      // *bold* marks don't count
	$width = $plain ? max( array_map( $long, $plain ) ) : 0;
	if ( $width < 55 || $width > 80 ) {
		return $lines;
	}
	$out  = array();
	$last = '';                // the line as it came, before anything was put back
	foreach ( $lines as $l ) {
		$word = strtok( trim( $l ), ' ' );
		$new  = '' === trim( $l ) || '' === trim( $last ) || preg_match( '/^\s*([-*•]\s|\d+[.)]\s|\**[A-Z][\w ]{1,20}:)/u', $l ) || ( preg_match( '/[.!?:]$/', $last ) && preg_match( '/^\s*\d{1,2}([:.]\d{2}|\s*[ap]m)/i', $l ) );
		$on   = $long( $last ) > $width - 14 && preg_match( '/[^.!?:;]$/', $last ) && preg_match( '/^\s*[a-z(]/', $l );  // mid-sentence
		if ( ! $new && ( $on || $long( $last ) + 1 + $long( (string) $word ) > $width ) ) {
			$out[ count( $out ) - 1 ] .= ' ' . trim( $l );
		} else {
			$out[] = $l;
		}
		$last = $l;
	}
	return $out;
}

/** Dates the mail names, YYYY-MM-DD in order of mention. A date without a year is the next one after the mail arrived. */
function wpcg_reader_dates( $text, $received ) {
	$mon  = wpcg_reader_months();
	$wd   = '(?:(?:mon|tues?|wed(?:nes)?|thu(?:rs)?|fri|sat(?:ur)?|sun)(?:day)?s?,?\s+)?';
	$day  = '(\d{1,2})(?:st|nd|rd|th)?';
	$from = substr( (string) $received, 0, 10 );
	$out  = array();
	$add  = static function ( $d, $m, $y ) use ( &$out, $from ) {
		$m = (int) date( 'n', strtotime( '1 ' . substr( $m, 0, 3 ) . ' 2000' ) );
		$y = $y ? (int) $y : (int) substr( $from, 0, 4 );
		if ( ! checkdate( $m, (int) $d, $y ) ) {
			return;
		}
		$iso = sprintf( '%04d-%02d-%02d', $y, $m, $d );
		if ( func_num_args() < 4 && $iso < $from ) {
			return;                // already past: not a date this offer is for
		}
		$out[ $iso ] = true;
	};
	$next = static function ( $d, $m ) use ( $from ) {
		$mm = (int) date( 'n', strtotime( '1 ' . substr( $m, 0, 3 ) . ' 2000' ) );
		$y  = (int) substr( $from, 0, 4 );
		return sprintf( '%04d-%02d-%02d', $y, $mm, $d ) < $from ? $y + 1 : $y;
	};
	// Not the offer's date: a deadline or something that already happened.
	$text = preg_replace( '/\b(by|before|until|since|last|on or before)\s+' . $wd . $day . '\s+(?:' . $mon . ')\b[ ,]*(\d{4})?/i', ' ', $text );
	$list = $wd . $day . '((?:\s*(?:,|or|and|&|\/)\s*(?:on\s+)?' . $wd . '\d{1,2}(?:st|nd|rd|th)?)*)\s+(?:of\s+)?(' . $mon . ')\b\.?,?\s*(\d{4})?';
	if ( preg_match_all( '/\b' . $list . '/i', $text, $all, PREG_SET_ORDER ) ) {
		foreach ( $all as $m ) {
			$days = array( $m[1] );
			if ( preg_match_all( '/\d{1,2}/', $m[2], $more ) ) {
				$days = array_merge( $days, $more[0] );
			}
			foreach ( $days as $d ) {
				$add( $d, $m[3], ! empty( $m[4] ) ? $m[4] : $next( $d, $m[3] ) );
			}
		}
	}
	if ( preg_match_all( '/\b(' . $mon . ')\s+(\d{1,2})(?:st|nd|rd|th)?\b(?!\s*(?::|am|pm))(?:,?\s*(\d{4}))?/i', $text, $all, PREG_SET_ORDER ) ) {
		foreach ( $all as $m ) {
			if ( (int) $m[2] >= 1 && ! preg_match( '/\d\s+(?:of\s+)?' . preg_quote( $m[0], '/' ) . '/i', $text ) ) {
				$add( $m[2], $m[1], ! empty( $m[3] ) ? $m[3] : $next( $m[2], $m[1] ) );
			}
		}
	}
	if ( preg_match_all( '/\b(20\d{2})-(\d{2})-(\d{2})\b/', $text, $all, PREG_SET_ORDER ) ) {
		foreach ( $all as $m ) {
			$add( $m[3], date( 'M', mktime( 0, 0, 0, (int) $m[2], 1, 2000 ) ), $m[1] );
		}
	}
	if ( preg_match_all( '#\b(\d{1,2})/(\d{1,2})/(20\d{2})\b#', $text, $all, PREG_SET_ORDER ) ) {
		foreach ( $all as $m ) {
			$add( $m[1], date( 'M', mktime( 0, 0, 0, (int) $m[2], 1, 2000 ) ), $m[3] );   // Australian order
		}
	}
	return array_keys( $out );
}

/** Time ranges, "9:30 to 10:15 am, Kindergarten to Year 2: building robots" one per line, or the first ones in the prose. */
function wpcg_reader_sessions( $text, $title ) {
	$t    = '(\d{1,2})(?:[:.](\d{2}))?\s*(am|pm|a\.m\.|p\.m\.)?';
	$re   = '/\b' . $t . '\s*(?:to|until|till|-|–|—)\s*' . $t . '(?![\d\/])/iu';
	$clean = static function ( $h, $m, $ap ) {
		$h = (int) $h;
		if ( $ap ) {
			$h = $h % 12 + ( 'p' === strtolower( $ap[0] ) ? 12 : 0 );
		}
		return sprintf( '%02d:%02d', $h, (int) $m );
	};
	$out = array();
	foreach ( preg_split( '/\n+/', $text ) as $line ) {
		if ( ! preg_match_all( $re, $line, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			continue;
		}
		$found = array();
		foreach ( $all as $m ) {
			$g  = array_map( static function ( $x ) { return is_array( $x ) ? (string) $x[0] : (string) $x; }, $m ) + array_fill( 0, 7, '' );
			$ap = array( $g[3], $g[6] );
			// It is a time only if it says am, pm or minutes ("Years 3 to 6" is not), and rooms are booked for other hours.
			if ( '' === $ap[1] && ( '' === $g[2] || '' === $g[5] ) ) {
				continue;
			}
			if ( preg_match( '/\b(set ?up|pack ?up|have the|hub from|room from|venue from|access from|call me|office hours|open from)\b/i', $line ) ) {
				continue;
			}
			$start = $clean( $g[1], $g[2], $ap[0] ?: $ap[1] );
			$end   = $clean( $g[4], $g[5], $ap[1] );
			if ( '' === $ap[0] && $start >= $end && $ap[1] ) {
				$start = $clean( $g[1], $g[2], 'am' );      // "11 to 12:30 pm"
			}
			$len = strtotime( "2000-01-01 $end" ) - strtotime( "2000-01-01 $start" );
			if ( $len < 900 || $len > 43200 || isset( $out[ "$start-$end" ] ) ) {
				continue;
			}
			$found[] = array( $start, $end, $m[0][1], trim( substr( $line, $m[0][1] + strlen( $m[0][0] ) ), " \t,;:|-." ) );
		}
		foreach ( $found as list( $start, $end, $at, $after ) ) {
			$label = $title;
			$about = '';
			if ( count( $found ) === 1 && $at < 12 && preg_match( '/^([^:.]{3,60}):\s*(.+)$/u', $after, $x ) ) {
				list( , $label, $about ) = $x;
			}
			$out[ "$start-$end" ] = array( 'label' => trim( $label ), 'start' => $start, 'end' => $end, 'about' => ucfirst( rtrim( trim( $about ), '.' ) ) );
		}
	}
	return array_values( $out );
}

function wpcg_reader_label( $text, $names, $stop = '' ) {
	return preg_match( '/^[\s*•-]*(?:' . $names . ')\s*:\**\s*(.+)$/im', $text, $m ) ? trim( $m[1], " *\t" ) : '';
}

/** One mail in, a reading out. $mail: mail.received/1. */
function wpcg_offer_read( array $mail ) {
	list( $text, $from ) = wpcg_reader_body( $mail['text'] ?? '', $mail['subject'] ?? '' );
	// Written straight to the group's mailbox: the mail's own From says who offers it.
	if ( ! $from && preg_match( '/^\s*"?([^"<]*?)"?\s*<?([^\s<>]+@[^\s<>]+)>?\s*$/', (string) ( $mail['from'] ?? '' ), $f ) ) {
		$from = array( 'name' => trim( $f[1] ), 'reply_to' => $f[2] );
	}
	$subject = trim( preg_replace( '/^(\s*(fwd?|re|fw)\s*:\s*)+/i', '', (string) ( $mail['subject'] ?? '' ) ) );
	$low     = strtolower( $subject . "\n" . $text );
	$none    = array( 'is_offer' => false, 'type' => null, 'title' => null, 'answers' => array() );

	// Is something offered to the group? A bulk mail is not, unless someone also writes "I would like to run ...".
	$person = preg_match( '/\b(i|we)(\'d|’d| would| could| can| want| are| am|\'re|’re|\'m|’m)?( also| really)? (like|love|offer|offering|run|running|host|hosting|teach|happy|have in mind|hope|planning|plan)\b|would you publish|used to teach|here is what we|please publish/iu', $text );
	$bulk   = preg_match( '/\bunsubscribe\b|view (this|in) (email|browser)|\d+% off|order (online|now)|invoice|payment due/i', $low );
	$thing  = preg_match( '/\b(class(es)?|workshop|course|lessons?|sessions?|teach|event|market|fair|festival|meet ?up|club|talk|walk|picnic|concert|article|guest post|story)\b/i', $low );
	if ( ( $bulk && ! $person ) || ! ( $person || $thing || ( $mail['thread_ref'] ?? '' ) !== ( $mail['message_id'] ?? '' ) ) ) {
		return $none;
	}

	$type = 'whats_on';
	if ( preg_match( '/\b(guest post|an? article|blog post)\b/i', $low ) && ! preg_match( '/\b(class|workshop|course)\b/i', $low ) ) {
		$type = 'guest_post';
	} elseif ( preg_match( '/\b(class(es)?|workshops?|course|lessons?|teach(ing|es)?|hands-on|coaching|beginners?|learn( to)?)\b/i', $low ) ) {
		$type = 'class';
	}

	// Sign-off: the name, and the organisation under it.
	$who = $from;
	$bye = '(?:(?:kind|best|warm|many)\s+)?(?:regards|wishes|thanks|thank you|cheers|sincerely|best)(?: (?:so much|very much|again|in advance|a lot))?';
	if ( preg_match_all( '/\n[ \t]*' . $bye . '[ ,.!]*\n\s*([^\n]{2,60})(?:\n[ \t]*([^\n]{2,60}))?/i', "\n" . $text, $all, PREG_SET_ORDER )
		|| preg_match_all( '/\n[ \t]*' . $bye . ',\s*([A-Z][^\n,.]{1,40})[ ,.]*(?:\n[ \t]*([^\n]{2,60}))?\s*$/', "\n" . preg_replace_callback( '/\n[ \t]*' . $bye . ',/i', static function ( $x ) { return strtolower( $x[0] ); }, $text ), $all, PREG_SET_ORDER ) ) {
		$m           = end( $all );
		$who['name'] = trim( $m[1], ' ,' );
		$org         = trim( $m[2] ?? '', ' ,' );
		if ( '' !== $org && ! preg_match( '/@|https?:|www\.|\d{4}/', $org ) ) {
			$who['organisation'] = $org;
		}
	} elseif ( preg_match( '/(?:^|\n)([A-Z][\w\'’-]+ [A-Z][\w\'’-]+), ([A-Z][^\n,.]{2,50})\s*$/u', $text, $m ) ) {
		$who['name']         = $m[1];
		$who['organisation'] = $m[2];
	}
	$bits = array_map( 'trim', preg_split( '/[,|]/', $who['name'] ?? '' ) );
	if ( count( $bits ) > 1 && '' !== end( $bits ) ) {       // "Name, Role, Organisation"
		$who['name']         = $bits[0];
		$who['organisation'] = $who['organisation'] ?? end( $bits );
	}
	$who = array_filter( array( 'name' => mb_substr( $who['name'] ?? '', 0, 80 ), 'organisation' => mb_substr( $who['organisation'] ?? '', 0, 80 ), 'reply_to' => $who['reply_to'] ?? '' ), 'strlen' );

	// A title: labelled, else the subject, else what they say they'd teach.
	$title = wpcg_reader_label( $text, 'title|class name|event name|headline|what' );
	if ( '' === $title ) {
		$title = preg_match( '/^(hello|hi|hey|question|enquiry|inquiry|offer|(a )?(class|event) (offer|idea|proposal))?[\s!.?]*$/i', $subject ) ? '' : preg_replace( '/^(approved|proposal|offer|request)\s*:\s*|\s+(offer|proposal|enquiry|idea)$|,\s*please .*$/i', '', $subject );
	}
	if ( '' === $title && preg_match( '/\bteach(?:ing)?\s+([a-z][a-z \'-]{2,40}?)(?=\s+(?:and|for|at|in|on|to)\b|[,.!?\n])/i', $text, $m ) ) {
		$title = ucfirst( trim( $m[1] ) );
	}
	if ( '' === $title ) {
		$title = ( 'guest_post' === $type ? 'Article' : 'Offer' ) . ( empty( $who['name'] ) ? '' : ' from ' . $who['name'] );
	}
	$title = mb_substr( trim( $title, " .!" ), 0, 120 );
	$a     = array();

	if ( 'guest_post' === $type ) {
		$body = preg_match( '/^[\s*]*(?:title|headline)\s*:.*\n+([\s\S]+)$/im', $text, $m ) ? $m[1] : '';
		if ( preg_match( '/\n\s*By ([A-Z][^\n]{2,150})\s*$/', "\n" . $body, $m, PREG_OFFSET_CAPTURE ) ) {
			$a['author_line'] = array( 'value' => rtrim( $m[1][0], '.' ) . '.' );
			$who['name']      = preg_split( '/,| who | is /', $m[1][0] )[0];
			$body             = substr( $body, 0, max( 0, $m[0][1] - 1 ) );
		}
		if ( strlen( trim( $body ) ) > 60 ) {
			$a['body'] = array( 'value' => trim( $body ) );
		}
		return array( 'is_offer' => true, 'type' => $type, 'title' => $title, 'offered_by' => $who ?: null, 'answers' => $a, 'questions' => array() );
	}

	$quoted = preg_match( '/["“]([^"”]{60,1500})["”]/u', $text, $m ) ? trim( $m[1] ) : '';
	$plain  = '' === $quoted ? $text : str_replace( $m[0], ' ', $text );

	$dates = wpcg_reader_dates( $plain, $mail['received_at'] ?? gmdate( 'c' ) );
	$loose = preg_match( '/subject to confirm|to be confirmed|\btb[ca]\b|tentative|not (yet )?confirmed/i', wpcg_reader_label( $plain, 'dates?|when' ) ?: ( count( $dates ) === 1 ? '' : $plain ) );
	if ( count( $dates ) > 1 ) {
		$a['date'] = array( 'options' => array_slice( $dates, 0, 6 ), 'note' => 'They name ' . count( $dates ) . ' dates' . ( $loose ? ', subject to confirmation' : '' ) );
	} elseif ( $dates ) {
		$a['date'] = array( 'value' => $dates[0] ) + ( $loose ? array( 'confirmed' => false, 'note' => 'Subject to confirmation' ) : array() );
	}

	$slots = wpcg_reader_sessions( $plain, $title );
	if ( $slots ) {
		$a['sessions'] = array( 'value' => array_slice( $slots, 0, 6 ) );
	}

	$ours  = '/\b(your|the|wpcg)\b[^,.\n]{0,40}\b(hub|community (room|centre|center|space|hall))\b/i';
	$venue = wpcg_reader_label( $plain, 'venue|where|location|place' );
	if ( '' !== $venue ) {
		$venue = trim( preg_split( '/,\s*(?:in person|on site)|\s*\(|\.\s|\.$/', $venue )[0], ' ,' );
	} elseif ( preg_match( '/\bat (?:the )?([A-Z][\w\'’&-]*(?: (?:of|the|and|&|[A-Z][\w\'’&-]*)){0,5})/u', $plain, $m ) ) {
		$venue = $m[1];
	} elseif ( preg_match( '/[ap]m, ([A-Z][\w\'’&-]*(?: [A-Z][\w\'’&-]*){0,4})\b/u', $plain, $m ) ) {
		$venue = $m[1];
	}
	if ( preg_match( $ours, $venue ) || ( '' === $venue && preg_match( $ours, $plain ) ) ) {
		$a['venue'] = array( 'value' => 'WPCG community hub', 'confirmed' => false, 'note' => 'WPCG to confirm it is free' );
	} elseif ( '' !== $venue && mb_strlen( $venue ) < 90 ) {
		$a['venue'] = array( 'value' => $venue ) + ( preg_match( '/\btb[ca]\b|to be confirmed|not (yet )?confirmed/i', $venue . ' ' . wpcg_reader_label( $plain, 'venue|where|location|place' ) ) ? array( 'confirmed' => false ) : array() );
	}

	// The wording offered for publication, else the longest paragraph that says what it is.
	$best = '';
	if ( '' === $quoted && preg_match( '/^[^:.\n]{0,60}\b(?:description|wording|blurb|copy)[^:.\n]{0,20}:\s*(\S[^\n]{60,1500})/im', $plain, $m ) ) {
		$quoted = trim( $m[1], ' "“”' );
	}
	if ( '' === $quoted ) {
		foreach ( preg_split( '/\n\s*\n/', $plain ) as $p ) {
			$p = trim( preg_replace( '/\s+/', ' ', $p ) );
			if ( preg_match( '/^(dear|hi|hello|hey|kind|best|thanks|regards|cheers|registration|bookings?|note to)\b/i', $p ) && strlen( $p ) < 60 || preg_match( '/^(registration|note to the system|date|venue)\b/i', $p ) ) {
				continue;
			}
			$p = trim( preg_replace( '/^(hi|hello|hey|dear)\b[^,.!]{0,30}[,.!]\s*/i', '', preg_replace( '/[^.!?]*\?/', '', $p ) ) );
			$p = trim( preg_replace( '/\s*\blet me know[^.!]*[.!]?$/i', '', $p ) );
			if ( strlen( $p ) > strlen( $best ) && strlen( $p ) >= 40 ) {
				$best = $p;
			}
		}
	}
	if ( '' !== $quoted || ( '' !== $best && ( $dates || $slots || $thing ) ) ) {
		// Wording they gave for publication is used as it is. Anything else was written to the committee, so the committee
		// checks it before it can be public.
		$a['description'] = array( 'value' => mb_substr( '' !== $quoted ? $quoted : $best, 0, 2000 ) ) + ( '' !== $quoted ? array() : array( 'confirmed' => false, 'note' => 'From their email, check the wording' ) );
	}
	$run = $who['organisation'] ?? '';
	if ( '' !== $run ) {
		$a['organiser'] = array( 'value' => $run );
	} elseif ( ! empty( $who['name'] ) && ( $dates || $slots ) ) {
		$a['organiser'] = array( 'value' => $who['name'], 'confirmed' => false, 'note' => 'A person, not a group. Their name goes on the page' );   // AC-K6
	}

	if ( preg_match( '/\$\s?\d+(?:\.\d{2})?(?:\s*(?:per|a|each|\/)\s*(?:person|child|adult|session|class|family|ticket|head)?)?/i', $plain, $m ) ) {
		$a['cost'] = array( 'value' => trim( $m[0] ) );
	} elseif ( preg_match( '/\b(no cost|complimentary|at no charge)\b/i', $subject . "\n" . $text ) || preg_match( '/\bfree\b(?!\s+(?:from|at \d|on|until|to (?:call|contact))\b)/i', preg_replace( '/\b(is|be|feel|if)\b[^.?\n]{0,40}\bfree\b/i', '', $subject . "\n" . $text ) ) ) {
		$a['cost'] = array( 'value' => 'Free' );
	}
	if ( preg_match( '/\b(?:max(?:imum)?(?: of)?|up to|limited to)\s+(\d{1,3})\b|\b(\d{1,3})\s+(?:places|spots|people max|participants|seats)\b/i', $plain, $m ) ) {
		$a['capacity'] = array( 'value' => (int) ( $m[1] ?: $m[2] ) );
	}

	$phone = '(\+?\(?\d[\d ().-]{7,16}\d)';
	$reg   = wpcg_reader_label( $plain, 'registrations?|bookings?|to register|to book|rsvp' ) ?: $plain;
	if ( preg_match( '/\b(could|can|would|will)\s+(you|wpcg|the (?:group|committee))\b[^.?\n]{0,30}\b(take|handle|manage|do)\b[^.?\n]{0,20}\b(bookings?|registrations?)/i', $plain ) ) {
		$a['registration'] = array( 'value' => array( 'mode' => 'tidycal', 'note' => 'WPCG takes the bookings' ) );
	} elseif ( preg_match( '/\b(?:text|sms|message)\b[^.\n]{0,40}?' . $phone . '/i', $reg, $m ) ) {
		$note = preg_match( '/' . preg_quote( $m[1], '/' ) . '\s+with\s+([^.\n]{4,150})/i', $reg, $n ) ? ucfirst( preg_replace( '/^their\s+/i', '', $n[1] ) ) : '';
		$a['registration'] = array( 'value' => array( 'mode' => 'text', 'to' => trim( $m[1] ) ) + ( '' === $note ? array() : array( 'note' => $note ) ) );
	} elseif ( preg_match( '#\b(?:register|registration|book(?:ing)?s?|rsvp|tickets?|sign up)\b[^\n]{0,60}?(https?://[^\s<>"]+)#i', $plain, $m ) ) {
		$a['registration'] = array( 'value' => array( 'mode' => 'link', 'to' => rtrim( $m[1], '.,)' ) ) );
	} elseif ( preg_match( '/\b(?:register|registration|book(?:ing)?s?|rsvp|email)\b[^\n]{0,60}?([\w.+-]+@[\w-]+\.[\w.-]+\w)/i', $plain, $m ) ) {
		$a['registration'] = array( 'value' => array( 'mode' => 'email', 'to' => $m[1] ) );
	} elseif ( preg_match( '/\b(just turn up|drop[ -]in|no (?:need to )?(?:book(?:ing)?|registration|register)(?: needed| required)?)\b/i', $plain, $m ) ) {
		$a['registration'] = array( 'value' => array( 'mode' => 'none' ) );
	}

	foreach ( (array) ( $mail['attachments'] ?? array() ) as $f ) {
		$name = (string) ( $f['name'] ?? '' );
		if ( ! isset( $a['picture'] ) && 0 === strpos( (string) ( $f['type'] ?? '' ), 'image/' ) && ! preg_match( '/flyer|poster/i', $name ) ) {
			$a['picture'] = array( 'value' => $name );
		} elseif ( ! isset( $a['flyer'] ) && ( preg_match( '/flyer|poster/i', $name ) || 'application/pdf' === ( $f['type'] ?? '' ) ) ) {
			$draft      = preg_match( '/draft/i', $name ) || ( ! preg_match( '/final/i', $name ) && preg_match( '/draft (flyer|poster)/i', $text ) );
			$a['flyer'] = array( 'value' => $name ) + ( $draft ? array( 'confirmed' => false, 'note' => 'Marked draft' ) : array() );
		}
	}
	$asks = array_values( array_filter( array_map( 'trim', preg_split( '/(?<=[.!?])\s+|\n+/', $plain ) ), static function ( $q ) { return '?' === substr( $q, -1 ) && strlen( $q ) > 9 && strlen( $q ) <= 200; } ) );
	$asks = array_slice( $asks, 0, 8 );
	return array( 'is_offer' => true, 'type' => $type, 'title' => $title, 'offered_by' => $who ?: null, 'answers' => $a, 'questions' => $asks );
}
