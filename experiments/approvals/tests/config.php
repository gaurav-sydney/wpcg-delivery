<?php
/**
 * F-116 (#95, #96) without WordPress: the settings and their checks, the named voting rules and what a committee sheet may
 * say. Included by unit.php.
 */

$engine  = __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals';
$schema  = wpcg_appr_schema();
$file    = static function ( $env ) { return (array) json_decode( (string) file_get_contents( __DIR__ . "/../config/{$env}.json" ), true ); };
$staging = $file( 'staging' );
$live    = $file( 'live' );

// AC-F1 the engine never asks which site it is on.
$asks = array();
foreach ( array_merge( glob( $engine . '/*.php' ), array( $engine . '.php' ) ) as $f ) {
	foreach ( file( $f ) as $n => $l ) {
		if ( preg_match( '/fx_staging_guard|WP_ENVIRONMENT_TYPE|wp_get_environment_type|hostingersite|wentworthpointcommunitygroup|(?<!function )wpcg_appr_staging\(/', $l ) ) {
			$asks[] = basename( $f ) . ':' . ( $n + 1 );
		}
	}
}
check( 'AC-F1 no file of the engine asks which site this is', $asks, array() );
check( 'AC-F1 with no file, every door is closed and nobody votes', array( wpcg_appr_config_from( null, 'x.example' )['doors.open'], wpcg_appr_config_from( null, 'x.example' )['approvers.only'] ), array( array(), '' ) );
check( 'AC-F1 so it is with a file made for another site', wpcg_appr_config_from( $live, 'copy.example' )['doors.open'], array() );
check( 'AC-F1 and with one wrong value', wpcg_appr_config_from( array( 'voting.rule' => 'whatever I say' ) + $live, $live['site.host'] )['doors.open'], array() );
check( 'AC-F1 the right file on its own site is used', wpcg_appr_config_from( $live, $live['site.host'] )['doors.open'], array( 'email', 'members' ) );

// AC-F2 one schema.
foreach ( array( 'staging', 'live', 'ci' ) as $env ) {
	check( "AC-F2 {$env}.json holds every setting, and each is right", wpcg_appr_config_problems( $file( $env ) ), array() );
}
$why = static function ( array $more, array $less = array() ) use ( $live ) { return implode( ' ', wpcg_appr_config_problems( array_diff_key( $more + $live, array_flip( $less ) ) ) ); };
check( 'AC-F2 a setting nobody knows is named', 1 === preg_match( '/votng\.rule.*not a setting/', $why( array( 'votng.rule' => 'any_one' ) ) ), true );
check( 'AC-F2 a missing one is named', 1 === preg_match( '/doors\.open.*missing/', $why( array(), array( 'doors.open' ) ) ), true );
check( 'AC-F2 a wrong one is named, with what it may be', 1 === preg_match( '/voting\.rule.*more_than_half/', $why( array( 'voting.rule' => 'half' ) ) ), true );
check( 'AC-F2 a number out of range is named', '' !== $why( array( 'voting.number' => 0 ) ), true );
check( 'AC-F2 an address written into the file is refused', 1 === preg_match( '/approvers\.only.*@/', $why( array( 'approvers.only' => 'someone@example.org' ) ) ), true );
check( 'AC-F2 so is a web address of a connector', '' !== $why( array( 'booking.url' => 'https://connector.example.test/x' ) ), true );

// AC-F3 what differs is declared.
$diff = wpcg_appr_config_differs( $staging, $live );
check( 'AC-F3 staging and live differ only where the schema says why', array_filter( $diff, static function ( $d ) { return '' === $d['why']; } ), array() );
check( 'AC-F3 a difference nobody declared is caught', wpcg_appr_config_differs( $staging, array( 'voting.rule' => 'any_one' ) + $live )['voting.rule']['why'] ?? null, '' );
check( 'AC-F3 the rule and who approves are the same on both', array_intersect( array( 'voting.rule', 'voting.number', 'approvers.from', 'approvers.only' ), array_keys( $diff ) ), array() );

// AC-F4 the rules by name: votes needed to approve, and to reject, of n people.
$need = static function ( $rule, $n, $number = 2 ) { $t = array(); foreach ( $n as $k ) { $t[] = wpcg_appr_need( $rule, $number, $k ); } return $t; };
check( 'AC-F4 more than half', $need( 'more_than_half', array( 1, 2, 3, 4, 5 ) ), array( array( 1, 1 ), array( 2, 2 ), array( 2, 2 ), array( 3, 3 ), array( 3, 3 ) ) );
check( 'AC-F4 any one', $need( 'any_one', array( 1, 5 ) ), array( array( 1, 1 ), array( 1, 1 ) ) );
check( 'AC-F4 everyone: one no is enough to end it', $need( 'everyone', array( 1, 3 ) ), array( array( 1, 1 ), array( 3, 1 ) ) );
check( 'AC-F4 a number, never lowered because fewer people are left', $need( 'number', array( 5, 2, 1 ), 3 ), array( array( 3, 3 ), array( 3, 3 ), array( 3, 3 ) ) );
check( 'AC-F4 a rule it does not know decides nothing', $need( 'chair says', array( 3 ) ), array( array( PHP_INT_MAX, PHP_INT_MAX ) ) );
check( 'AC-F4 one approver decides alone under more than half, any one and everyone', array_map( static function ( $r ) { return wpcg_appr_outcome( 1, 0, 1, $r, 2 ); }, array( 'more_than_half', 'any_one', 'everyone' ) ), array( 'approved', 'approved', 'approved' ) );
check( 'AC-F4 nobody on the list, nothing is decided', wpcg_appr_outcome( 9, 0, 0, 'any_one', 1 ), 'review' );
check( 'AC-F4 the words fit the rule', array( wpcg_appr_rule_says( 'more_than_half', 2, 1 ), wpcg_appr_rule_says( 'more_than_half', 2, 3 ), wpcg_appr_rule_says( 'any_one', 2, 3 ), wpcg_appr_rule_says( 'everyone', 2, 3 ), wpcg_appr_rule_says( 'number', 2, 5 ) ), array( 'Your vote decides.', 'More than half of the committee decides: 2 of 3 votes.', 'Any one of the committee decides.', 'All 3 of the committee must approve.', '2 votes of the 5 on the committee decide.' ) );

// AC-F6, AC-F7 what the sheet says. Invented people.
$row  = static function ( $email, $role = 'Committee Member', $status = 'Approved' ) { return array( 'email' => $email, 'role' => $role, 'status' => $status ); };
$read = static function ( $body ) { return wpcg_appr_sheet_read( $body, array( 'Committee Member', 'President' ), array( 'Approved' ) ); };
check( 'AC-F6 only approved rows with a voting role count, however they are typed', $read( array( 'contract' => 1, 'people' => array( $row( ' Ana@Example.test ' ), $row( 'pat@example.test', 'president', 'approved ' ), $row( 'sue@example.test', 'Guest Author' ), $row( 'tim@example.test', 'Committee Member', 'Revoked' ), $row( '' ), $row( 'ana@example.test' ) ) ) ), array( 'emails' => array( 'ana@example.test', 'pat@example.test' ), 'no_email' => 1, 'why' => '' ) );
foreach ( array( 'an empty sheet' => array( 'contract' => 1, 'people' => array() ), 'no answer' => array(), 'a renamed column' => array( 'contract' => 1, 'people' => array( array( 'mail' => 'ana@example.test', 'role' => 'President', 'status' => 'Approved' ) ) ), 'nobody approved' => array( 'contract' => 1, 'people' => array( $row( 'ana@example.test', 'President', 'Pending' ) ) ), 'another contract' => array( 'contract' => 2, 'people' => array( $row( 'ana@example.test' ) ) ) ) as $what => $body ) {
	$r = $read( $body );
	check( "AC-F7 {$what} names nobody and says why", array( $r['emails'], '' !== $r['why'] ), array( array(), true ) );
}
