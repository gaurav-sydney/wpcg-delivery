<?php
/** What the admin tools may do on live (F-97, issue 19). Run: php capabilities/community-ops/tenant-admin-mcp/tests/live-rules.php */
require dirname( __DIR__ ) . '/plugin/wpcg-community-ops/src/Domain/Domain.php';
use FX\CommunityOps\Domain\{Access, Rules};
$bad = 0; $is = static function ( $what, $call, $want ) use ( &$bad ) { try { $got = $call(); } catch ( Throwable $e ) { $got = $e->getMessage(); } $bad += $got === $want ? 0 : 1; echo ( $got === $want ? 'PASS' : 'FAIL' ) . " {$what}" . ( $got === $want ? '' : ' (' . json_encode( $got ) . ')' ) . "\n"; };
$ada = 'ada@example.test'; $roles = array( 'administrator', 'wpcg_member' );
$is( 'AC-G7 with accounts named, that administrator keeps the tools', static function () use ( $ada, $roles ) { return Access::named( $roles, strtoupper( $ada ), array( $ada ) ); }, $roles );
$is( 'AC-G7 and every other administrator has none of them', static function () use ( $ada, $roles ) { return Access::named( $roles, 'max@example.test', array( $ada ) ); }, array() );
$is( 'AC-G7 a site that names nobody works as today', static function () use ( $roles ) { return Access::named( $roles, 'max@example.test', array() ); }, $roles );
$is( 'AC-G8 while publishing is held at draft, no tool publishes or schedules', static function () { return array( Rules::may_be_public( array( 'status' => 'publish' ), 'draft' ), Rules::may_be_public( array( 'status' => 'future' ), 'draft' ), Rules::may_be_public( array( 'status' => 'draft' ), 'draft' ), Rules::may_be_public( array( 'status' => 'publish' ), 'site' ) ); }, array( false, false, true, true ) );
exit( $bad ? 1 : 0 );
