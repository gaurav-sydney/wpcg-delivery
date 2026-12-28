<?php
/**
 * Every setting of the engine by name (F-116, #95). The code is the same on every site: it never asks which site it is on.
 * What a site does differently is in one file, config.json beside this one, which the deploy copies from config/<site>.json
 * in the repo. config.schema.json says what each setting is, what it may be, and why it may differ between sites.
 *
 * An address, a key's fingerprint or a connector's web address is never in that file. The file holds a name for it, such as
 * @president, and the value is kept on the server: wp wpcg-appr private <name>.
 *
 * No file, a wrong one, or one made for another site: every door is closed and nobody can vote.
 */

defined( 'ABSPATH' ) || exit;

/** The settings there are: name => array( type, about, closed, and for some: of, min, max, differs ). */
function wpcg_appr_schema() {
	static $s = null;
	return $s ?? $s = (array) ( json_decode( (string) file_get_contents( WPCG_APPR_DIR . 'config.schema.json' ), true )['settings'] ?? array() );
}

/** What is wrong with one value, or ''. Pure. */
function wpcg_appr_config_wrong( array $is, $v ) {
	$private = static function ( $x ) { return is_string( $x ) && 1 === preg_match( '/^@[a-z][a-z0-9_]{1,40}$/', $x ); };
	$each    = static function ( $v, $ok ) { return is_array( $v ) && array_is_list( $v ) && count( $v ) === count( array_filter( $v, $ok ) ); };
	switch ( $is['type'] ) {
		case 'flag':
			return is_bool( $v ) ? '' : 'must be true or false';
		case 'whole':
			return is_int( $v ) && $v >= $is['min'] && $v <= $is['max'] ? '' : "must be a whole number from {$is['min']} to {$is['max']}";
		case 'money':
			return ( is_int( $v ) || is_float( $v ) ) && $v >= 0 && $v <= $is['max'] ? '' : "must be an amount from 0 to {$is['max']}";
		case 'choice':
			return in_array( $v, $is['of'], true ) ? '' : 'must be one of ' . implode( ', ', $is['of'] );
		case 'choices':
			return $each( $v, static function ( $x ) use ( $is ) { return in_array( $x, $is['of'], true ); } ) ? '' : 'must be a list of any of ' . implode( ', ', $is['of'] );
		case 'private':
			return '' === $v || $private( $v ) ? '' : 'must be a name that starts with @; the value itself is kept on the server';
		case 'privates':
			return $each( $v, $private ) ? '' : 'must be a list of names that start with @; the values themselves are kept on the server';
		case 'host':
			return is_string( $v ) && 1 === preg_match( '/^[a-z0-9.-]+$/', $v ) ? '' : 'must be a host name';
		case 'text':
			return is_string( $v ) && mb_strlen( $v ) <= 80 ? '' : 'must be a short text';
		case 'texts':
			return $each( $v, static function ( $x ) { return is_string( $x ) && '' !== $x && mb_strlen( $x ) <= 80; } ) ? '' : 'must be a list of short texts';
		case 'plans':
			return is_array( $v ) && $v && ! array_filter( $v, static function ( $p ) { return ! is_array( $p ) || ! is_string( $p['label'] ?? null ) || ! is_string( $p['price'] ?? null ); } ) ? '' : 'must give each plan a label and a price';
	}
	return 'has a type this version does not know';
}

/** Everything wrong with a file, one sentence each. Pure. */
function wpcg_appr_config_problems( array $values ) {
	$out = array();
	foreach ( wpcg_appr_schema() as $name => $is ) {
		$why = array_key_exists( $name, $values ) ? wpcg_appr_config_wrong( $is, $values[ $name ] ) : 'is missing';
		if ( '' === $why && preg_match( '/[^\s"@]+@[^\s"@]+\.[a-z]{2,}|(?<![0-9])(?:\+?61|0)[ ]?[2-478](?:[ ]?[0-9]){8}/i', (string) json_encode( $values[ $name ] ) ) ) {
			$why = 'holds an address or a phone number; give it a name that starts with @ instead';
		}
		if ( '' !== $why ) {
			$out[] = "{$name} {$why}.";
		}
	}
	foreach ( array_diff_key( $values, wpcg_appr_schema() ) as $name => $v ) {
		$out[] = "{$name} is not a setting.";
	}
	return $out;
}

/** What two files say differently: name => array( a, b, why ). why is '' when the schema doesn't say that it may. Pure. */
function wpcg_appr_config_differs( array $a, array $b ) {
	$out = array();
	foreach ( array_keys( $a + $b ) as $name ) {
		if ( ( $a[ $name ] ?? null ) !== ( $b[ $name ] ?? null ) ) {
			$out[ $name ] = array( 'a' => $a[ $name ] ?? null, 'b' => $b[ $name ] ?? null, 'why' => (string) ( wpcg_appr_schema()[ $name ]['differs'] ?? '' ) );
		}
	}
	return $out;
}

/** The settings a site runs on: the file's when it is right and made for this host, and closed ones otherwise. Pure. */
function wpcg_appr_config_from( $values, $host ) {
	if ( is_array( $values ) && $values && ! wpcg_appr_config_problems( $values ) && $values['site.host'] === $host ) {
		return $values;
	}
	return array_map( static function ( $is ) { return $is['closed']; }, wpcg_appr_schema() );
}

function wpcg_appr_config_host() {
	return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
}

/** The file on this site, as it is, or null. */
function wpcg_appr_config_file() {
	$f = WPCG_APPR_DIR . 'config.json';
	$v = is_readable( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null;
	return is_array( $v ) ? $v : null;
}

/** One setting by name. The filter is for a check that runs in its own process (tests/staging-check.php). */
function wpcg_appr_config( $name ) {
	static $all = null;
	$all = $all ?? wpcg_appr_config_from( wpcg_appr_config_file(), wpcg_appr_config_host() );
	if ( ! array_key_exists( $name, $all ) ) {
		_doing_it_wrong( __FUNCTION__, esc_html( "No setting {$name}." ), '0.8.0' );
		return null;
	}
	return apply_filters( 'wpcg_appr_config', $all[ $name ], $name );
}

/** The value kept on the server for a name such as @president, or ''. */
function wpcg_appr_private( $name ) {
	$all = get_option( 'wpcg_appr_private', array() );
	return '' === (string) $name ? '' : (string) ( is_array( $all ) ? $all[ ltrim( (string) $name, '@' ) ] ?? '' : '' );
}

/** The value behind a private setting, and the values behind a list of them that are there. */
function wpcg_appr_secret( $setting ) {
	$v = wpcg_appr_config( $setting );
	return is_array( $v ) ? array_values( array_filter( array_map( 'wpcg_appr_private', $v ), 'strlen' ) ) : wpcg_appr_private( $v );
}

/** Private values that these settings use and this server doesn't have: @name => the setting that needs it. */
function wpcg_appr_config_missing( array $values ) {
	$out = array();
	foreach ( wpcg_appr_schema() as $name => $is ) {
		if ( in_array( $is['type'], array( 'private', 'privates' ), true ) && ( empty( $is['only_when'] ) || $values[ $is['only_when'][0] ] === $is['only_when'][1] ) ) {
			foreach ( array_filter( (array) $values[ $name ] ) as $p ) {
				if ( '' === wpcg_appr_private( $p ) ) {
					$out[ $p ] = $name;
				}
			}
		}
	}
	return $out;
}

/** Why this site isn't running on its file: sentences, none when all is right. A private value that isn't there is named. */
function wpcg_appr_config_state() {
	$v = wpcg_appr_config_file();
	if ( null === $v ) {
		return array( 'There is no config.json on this site, or it is not JSON.' );
	}
	$out = wpcg_appr_config_problems( $v );
	if ( ! $out && $v['site.host'] !== wpcg_appr_config_host() ) {
		$out[] = "The file is for {$v['site.host']}, and this is " . wpcg_appr_config_host() . '.';
	}
	foreach ( $out ? array() : wpcg_appr_config_missing( $v ) as $p => $name ) {
		$out[] = "{$name} needs the value of {$p}: wp wpcg-appr private " . ltrim( $p, '@' );
	}
	return $out;
}

/** Writes a changed file into the activity log once: which settings, never a private value (it isn't in the file). */
function wpcg_appr_config_noted() {
	$now = wpcg_appr_config_file() ?? array();
	$was = get_option( 'wpcg_appr_config_seen', null );
	if ( $was === $now ) {
		return;
	}
	$say = array();
	foreach ( is_array( $was ) ? wpcg_appr_config_differs( $was, $now ) : array() as $name => $d ) {
		$say[] = $name . ': ' . wp_json_encode( $d['a'], JSON_UNESCAPED_SLASHES ) . ' to ' . wp_json_encode( $d['b'], JSON_UNESCAPED_SLASHES );
	}
	update_option( 'wpcg_appr_config_seen', $now, false );
	wpcg_appr_log( 0, 'config', $say ? implode( '; ', $say ) : 'first settings for ' . ( $now['site.host'] ?? 'no site' ), 0 );
}

/* ---------- Old names, for the event photo code until it reads settings by name ---------- */

// Each only when it isn't there: before an upgrade from 0.7.0 this file is read beside the old engine, which has them.
if ( ! function_exists( 'wpcg_appr_staging' ) ) {
function wpcg_appr_staging() {
	return (bool) wpcg_appr_config( 'test.tools' );
}
}

if ( ! function_exists( 'wpcg_appr_settings' ) ) {
function wpcg_appr_settings() {
	return array_intersect_key( (array) get_option( 'wpcg_appr_settings', array() ), array( 'photos' => 1 ) ) + array(
		'doors'                 => wpcg_appr_config( 'doors.open' ),
		'member_plans'          => array_map( static function ( $p ) { return $p['label']; }, (array) wpcg_appr_config( 'members.plans' ) ),
		'committee_quiet_hours' => wpcg_appr_config( 'alerts.quiet_hours' ),
		'reminder_hours'        => wpcg_appr_config( 'alerts.reminder_hours' ),
		'from_name'             => wpcg_appr_config( 'mail.from_name' ),
		'reply_to'              => wpcg_appr_secret( 'mail.reply_to' ),
	);
}
}
