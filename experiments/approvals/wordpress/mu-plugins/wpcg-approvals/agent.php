<?php
/**
 * The submission helper (plan section 3.0): a member describes the item in their own words; the helper fills the
 * type's answers and the app shows them as a card to check. It never submits, approves or publishes, and it has no
 * free chat: its only tool is "fill these answers".
 *
 * Model calls run on WPCG's own key, kept on the server (helper.key), under one hidden monthly cap for all
 * of WPCG, a per-minute rate per member and a high monthly ceiling per member. Without a key, over a limit or on any
 * error it quietly falls back to a simple rules fill (dates, times, links, the first sentence as the title) and the
 * member carries on in the plain form. Members never see a limit or a number.
 */

defined( 'ABSPATH' ) || exit;

function wpcg_appr_ai_settings() {
	return array(
		'key'              => wpcg_appr_secret( 'helper.key' ),
		'model'            => 'claude-haiku-5-5',
		'monthly_cap_usd'  => (float) wpcg_appr_config( 'helper.a_month' ),
		'in_per_mtok'      => 1.0,   // price per million input tokens, for the cap
		'out_per_mtok'     => 5.0,
		'per_minute'       => 6,     // per member
		'member_month_max' => 300,   // only a script would reach this
	);
}

function wpcg_appr_ai_usage() {
	$u = get_option( 'wpcg_appr_ai_usage_' . gmdate( 'Ym' ), array() );
	return array_merge( array( 'calls' => 0, 'in' => 0, 'out' => 0, 'usd' => 0.0, 'fallbacks' => 0 ), is_array( $u ) ? $u : array() );
}

/** The helper is always offered to members who can submit; whether it uses the model is decided per call. */
function wpcg_appr_agent_available() {
	return true;
}

/** Why the model can't be used right now, or '' when it can. Never shown to members. */
function wpcg_appr_ai_blocked( $user_id ) {
	$s = wpcg_appr_ai_settings();
	if ( '' === $s['key'] ) {
		return 'no key';
	}
	if ( wpcg_appr_ai_usage()['usd'] >= (float) $s['monthly_cap_usd'] ) {
		return 'monthly cap';
	}
	$minute = 'wpcg_appr_ai_m_' . (int) $user_id;
	if ( (int) get_transient( $minute ) >= (int) $s['per_minute'] ) {
		return 'rate';
	}
	if ( (int) get_user_meta( $user_id, 'wpcg_appr_ai_' . gmdate( 'Ym' ), true ) >= (int) $s['member_month_max'] ) {
		return 'member ceiling';
	}
	return '';
}

/** Rules fill: what can be read without a model. */
function wpcg_appr_rules_fill( $type, $text ) {
	$def  = wpcg_appr_types()[ $type ];
	$keys = array_column( $def['fields'], 'kind', 'key' );
	$out  = array();
	$text = trim( preg_replace( '/\s+/', ' ', (string) $text ) );
	if ( '' === $text ) {
		return $out;
	}
	$first = preg_split( '/(?<=[.!?])\s/', $text )[0];
	if ( isset( $keys['title'] ) ) {
		$out['title'] = mb_substr( rtrim( $first, '.!? ' ), 0, 90 );
	}
	foreach ( array( 'description', 'body', 'details', 'motion', 'why' ) as $k ) {
		if ( isset( $keys[ $k ] ) ) {
			$out[ $k ] = $text;
			break;
		}
	}
	if ( preg_match( '#https?://[^\s,]+#', $text, $m ) ) {
		foreach ( array( 'link', 'website' ) as $k ) {
			if ( isset( $keys[ $k ] ) ) {
				$out[ $k ] = rtrim( $m[0], '.)' );
				break;
			}
		}
	}
	// A date ("10 Jan 2027", "2027-01-10", "Saturday 10 January") and a time ("9am", "9:30 am", "18:00").
	$date = null;
	if ( preg_match( '/\b(\d{4}-\d{2}-\d{2})\b/', $text, $m ) ) {
		$date = $m[1];
	} elseif ( preg_match( '/\b(\d{1,2})(?:st|nd|rd|th)?\s+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?(?:\s+(\d{4}))?/i', $text, $m ) ) {
		$year = ! empty( $m[3] ) ? (int) $m[3] : (int) current_time( 'Y' );
		$ts   = strtotime( $m[1] . ' ' . $m[2] . ' ' . $year );
		if ( $ts && empty( $m[3] ) && $ts < current_time( 'timestamp' ) - DAY_IN_SECONDS ) {
			$ts = strtotime( $m[1] . ' ' . $m[2] . ' ' . ( $year + 1 ) );
		}
		$date = $ts ? gmdate( 'Y-m-d', $ts ) : null;
	}
	$times = array();
	if ( preg_match_all( '/\b(\d{1,2})(?::(\d{2}))?\s*(am|pm)\b|\b([01]?\d|2[0-3]):([0-5]\d)\b/i', $text, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $t ) {
			if ( ! empty( $t[3] ) ) {
				$h = (int) $t[1] % 12 + ( 'pm' === strtolower( $t[3] ) ? 12 : 0 );
				$times[] = sprintf( '%02d:%02d', $h, (int) ( $t[2] ?? 0 ) );
			} else {
				$times[] = sprintf( '%02d:%02d', (int) $t[4], (int) $t[5] );
			}
		}
	}
	if ( $date && isset( $keys['start'] ) ) {
		$out['start'] = $date . 'T' . ( $times[0] ?? '09:00' );
		$end          = $times[1] ?? gmdate( 'H:i', strtotime( '2000-01-01 ' . ( $times[0] ?? '09:00' ) ) + 2 * HOUR_IN_SECONDS );
		$out['end']   = $date . 'T' . $end;
	}
	if ( $date && isset( $keys['starts'] ) ) {
		$out['starts'] = $date;
	}
	if ( preg_match( '/\b(\d{1,3})\s?%\s?off\b/i', $text, $m ) && isset( $keys['discount'] ) ) {
		$out['discount'] = $m[1] . '% off';
	}
	if ( preg_match( '/\b(?:at|in)\s+([A-Z][\w\']+(?:\s+[A-Z][\w\']+){0,4})/', $text, $m ) && isset( $keys['venue'] ) ) {
		$out['venue'] = $m[1];
	}
	return $out;
}

/** The model fill: one forced tool call whose input is the type's answers. Returns array( fields, usage ) or null. */
function wpcg_appr_model_fill( $type, $text, array $known ) {
	$s     = wpcg_appr_ai_settings();
	$def   = wpcg_appr_types()[ $type ];
	$props = array();
	foreach ( $def['fields'] as $f ) {
		if ( 'file' === $f['kind'] || ! empty( $f['for_others'] ) ) {
			continue;       // who a role goes to is typed by a person, never guessed from a text
		}
		$p = array( 'type' => 'string', 'description' => $f['label'] );
		if ( 'datetime' === $f['kind'] ) {
			$p['description'] .= ' (format YYYY-MM-DDTHH:MM, Sydney time)';
		} elseif ( 'date' === $f['kind'] ) {
			$p['description'] .= ' (format YYYY-MM-DD)';
		} elseif ( 'select' === $f['kind'] ) {
			$p['enum'] = $f['options'];
		}
		$props[ $f['key'] ] = $p;
	}
	$res = wp_remote_post(
		'https://api.anthropic.com/v1/messages',
		array(
			'timeout' => 20,
			'headers' => array( 'x-api-key' => $s['key'], 'anthropic-version' => '2023-06-01', 'content-type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'model'       => $s['model'],
					'max_tokens'  => 700,
					'system'      => 'You fill in a ' . $def['label'] . ' submission form for the Wentworth Point Community Group from what a member wrote. Use only what they wrote; leave a field out when they did not say it. Today is ' . current_time( 'Y-m-d' ) . ' in Sydney.',
					'tools'       => array( array( 'name' => 'fill_answers', 'description' => 'Fill the form answers.', 'input_schema' => array( 'type' => 'object', 'properties' => $props ) ) ),
					'tool_choice' => array( 'type' => 'tool', 'name' => 'fill_answers' ),
					'messages'    => array( array( 'role' => 'user', 'content' => mb_substr( $text, 0, 3000 ) . ( $known ? "\n\nAlready filled: " . wp_json_encode( $known ) : '' ) ) ),
				)
			),
		)
	);
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	foreach ( (array) ( $body['content'] ?? array() ) as $block ) {
		if ( 'tool_use' === ( $block['type'] ?? '' ) && is_array( $block['input'] ?? null ) ) {
			return array( $block['input'], (array) ( $body['usage'] ?? array() ) );
		}
	}
	return null;
}

/** POST /app/api/approvals/agent {type, text, fields}: returns the answers to show on the card. */
function wpcg_appr_agent_fill( $user_id, array $b ) {
	$type = (string) ( $b['type'] ?? '' );
	if ( ! wpcg_appr_can_submit( $user_id, $type ) ) {
		return array( 'error' => 'Only paid WPCG members can submit.' );
	}
	$text  = mb_substr( sanitize_textarea_field( (string) ( $b['text'] ?? '' ) ), 0, 3000 );
	$known = array_filter( array_map( 'strval', (array) ( $b['fields'] ?? array() ) ) );
	if ( mb_strlen( trim( $text ) ) < 8 ) {
		return array( 'fields' => array(), 'line' => 'Tell me in a sentence or two what you would like to post, and I will fill in the form for you.' );
	}
	$why    = wpcg_appr_ai_blocked( $user_id );
	$fields = null;
	if ( '' === $why ) {
		$s = wpcg_appr_ai_settings();
		set_transient( 'wpcg_appr_ai_m_' . (int) $user_id, (int) get_transient( 'wpcg_appr_ai_m_' . (int) $user_id ) + 1, MINUTE_IN_SECONDS );
		$got = wpcg_appr_model_fill( $type, $text, $known );
		if ( $got ) {
			list( $fields, $usage ) = $got;
			$u          = wpcg_appr_ai_usage();
			$u['calls'] += 1;
			$u['in']    += (int) ( $usage['input_tokens'] ?? 0 );
			$u['out']   += (int) ( $usage['output_tokens'] ?? 0 );
			$u['usd']   += ( (int) ( $usage['input_tokens'] ?? 0 ) * $s['in_per_mtok'] + (int) ( $usage['output_tokens'] ?? 0 ) * $s['out_per_mtok'] ) / 1000000;
			update_option( 'wpcg_appr_ai_usage_' . gmdate( 'Ym' ), $u, false );
			$mk = 'wpcg_appr_ai_' . gmdate( 'Ym' );
			update_user_meta( $user_id, $mk, (int) get_user_meta( $user_id, $mk, true ) + 1 );
		} else {
			$why = 'model error';
		}
	}
	if ( null === $fields ) {
		$fields = wpcg_appr_rules_fill( $type, $text );
		$u      = wpcg_appr_ai_usage();
		$u['fallbacks'] += 1;
		update_option( 'wpcg_appr_ai_usage_' . gmdate( 'Ym' ), $u, false );
	}
	// Only the type's own answers, cleaned like the form's; known answers the member typed win.
	list( $clean ) = wpcg_appr_clean_fields( $type, array_merge( (array) $fields, $known ) );
	$clean         = array_filter( $clean, 'strlen' );
	$missing       = array();
	foreach ( wpcg_appr_types()[ $type ]['fields'] as $f ) {
		if ( ! empty( $f['required'] ) && empty( $clean[ $f['key'] ] ) ) {
			$missing[] = $f['label'];
		}
	}
	return array(
		'fields'  => $clean,
		'missing' => $missing,
		'line'    => $missing ? 'I filled what I could. Please add: ' . implode( ', ', $missing ) . '.' : 'Here is your form, filled in. Check it, then tap Submit.',
		'mode'    => wpcg_appr_config( 'test.tools' ) ? ( '' === $why ? 'model' : 'rules (' . $why . ')' ) : null,
	);
}
