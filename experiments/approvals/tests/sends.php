<?php
/** AC-I3: who may send from the app is a setting, so that live can open the way for one account only. Run: php experiments/approvals/tests/sends.php */
ob_start(); register_shutdown_function( static function () { global $bad; exit( ob_get_level() ? 1 : ( $bad ? 1 : 0 ) ); } );
define( 'ABSPATH', '/tmp/not-wordpress/' ); define( 'WPCG_APPR_DB', 'test' ); define( 'WPCG_APPR_DIR', __DIR__ . '/../wordpress/mu-plugins/wpcg-approvals/' );
$set = 'members';
function add_filter() {} function add_action() {} function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } function home_url( $p = '' ) { return 'https://unit.example' . $p; } function get_option( $k, $d = null ) { return $d; }
function apply_filters( $n, $v, $name = '' ) { return 'wpcg_appr_config' === $n && 'members.who' === $name ? $GLOBALS['set'] : $v; }
function _doing_it_wrong() {} function esc_html( $s ) { return $s; }
foreach ( array( 'config', 'approvers', 'core' ) as $f ) { require WPCG_APPR_DIR . $f . '.php'; }
ob_end_clean(); $bad = 0;
$is = static function ( $what, $got, $want ) use ( &$bad ) { $bad += $got === $want ? 0 : 1; echo ( $got === $want ? 'PASS' : 'FAIL' ) . " AC-I3 {$what}\n"; };
$is( 'there is one setting for it, members.who', array( 'members', 'approvers' ), wpcg_appr_schema()['members.who']['of'] ?? null );
$is( 'members: a paid member sends', wpcg_appr_may_submit( 'members', false, true ), true );
$set = 'approvers';
$is( 'approvers: a paid member does not', wpcg_appr_may_submit( 'members', false, true ), false );
$is( 'approvers: nor does anyone signed in', wpcg_appr_may_submit( 'signed_in', false, true ), false );
$is( 'approvers: who approves here can send', wpcg_appr_may_submit( 'members', true, false ), true );
exit( $bad ? 1 : 0 );
