<?php
/**
 * Unit tests of the community-ops domain core and engine on in-memory adapters (no WordPress), run in CI (build
 * level). The mock data is the design's own (design/community-ops/mock/data.json), so the core is tested on the same
 * records as the contract twin and the wireframe.   php capabilities/community-ops/tenant-admin-mcp/tests/unit.php
 */
$base = dirname( __DIR__ ) . '/plugin/wpcg-community-ops';
require $base . '/src/Domain/Domain.php';
require $base . '/src/Application/Ports.php';
require $base . '/src/Application/Engine.php';
require $base . '/src/Adapters/Memory/Memory.php';

use FX\CommunityOps\Adapters\Memory\{MemoryStore, MemorySubmissions, MemoryLog, MemoryOutbox};
use FX\CommunityOps\Application\{Engine, Caller};
use FX\CommunityOps\Domain\{Contract, Refused, Access, Rules, Ownership};

$contract = Contract::load( $base . '/contract.json' );
$mock     = json_decode( file_get_contents( dirname( __DIR__, 4 ) . '/design/community-ops/mock/data.json' ), true );
$pass = 0; $fail = 0;
function check( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok || '' === $detail ? '' : " ($detail)" ) . "\n";
}
function refused( callable $fn ) {
	try { $fn(); return null; } catch ( Refused $e ) { return $e->code_name; }
}
function engine( &$log = null, &$out = null ) {
	global $contract, $mock;
	$stores = array();
	foreach ( array( 'post', 'event', 'listing', 'deal', 'donation' ) as $t ) {
		$stores[ $t ] = new MemoryStore( $mock[ $t ] ?? array() );
	}
	$log  = new MemoryLog();
	$out  = new MemoryOutbox();
	$subs = new MemorySubmissions( array( array( 'id' => 701, 'type' => 'guest_post', 'title' => 'x', 'status' => 'review', 'user_id' => 2 ) ), array( 2 ), array( 3 ) );
	return new Engine( $contract, $stores, $subs, $log, $out, $log, function () { return '2026-12-22'; } );
}
$c = function ( $role, $id = 1 ) { return new Caller( $id, "u-$role", array( $role ) ); };
$t = function ( $s, $n ) use ( $contract ) { return $contract->tool( $s, $n ); };

// Tenancy (AC-T1, AC-T2, AC-T5)
$e = engine();
check( 'AC-T1 a WPCG tool on the PNC route is wrong_tenant', 'wrong_tenant' === refused( fn() => $e->run( $t( 'wpcg', 'save-deal' ), array(), $c( 'administrator' ), 'pnc' ) ) );
check( 'AC-T2 a WPCG committee member is forbidden PNC tools', 'forbidden' === refused( fn() => $e->run( $t( 'pnc', 'list-posts' ), array(), $c( 'wpcg_admin' ), 'pnc' ) ) );
check( 'AC-T2 a PNC admin is forbidden WPCG tools', 'forbidden' === refused( fn() => $e->run( $t( 'wpcg', 'list-listings' ), array(), $c( 'pnc_admin' ), 'wpcg' ) ) );
check( 'AC-T2 an administrator holds both', Access::allows( $t( 'pnc', 'trash-post' ), array( 'administrator' ), 'pnc' ) && Access::allows( $t( 'wpcg', 'save-deal' ), array( 'administrator' ), 'wpcg' ) );
check( 'AC-T3 assistant keys are scoped', 'pnc' === Access::key_scope( array( 'pnc_assistant' ), $contract->roles() ) && null === Access::key_scope( array( 'pnc_admin' ), $contract->roles() ) );
check( 'AC-T5 ownership is by tag only', 'wpcg' === Ownership::tenant_of( array() ) && 'pnc' === Ownership::tenant_of( array( 'pnc' ) ) );
$r = $e->run( $t( 'pnc', 'list-posts' ), array( 'search' => 'fun run' ), $c( 'pnc_admin' ), 'pnc' );
check( 'AC-T5 a WPCG post naming the P&C is not listed for PNC', 0 === $r['total'] );

// PNC server (AC-P2..P6)
$r = $e->run( $t( 'pnc', 'list-posts' ), array(), $c( 'pnc_admin' ), 'pnc' );
check( 'AC-P2 PNC lists only PNC posts', $r['total'] > 0 && ! array_filter( $r['items'], fn( $i ) => 'pnc' !== $i['tenant'] ) );
$r = $e->run( $t( 'pnc', 'save-post' ), array( 'title' => 'T', 'content' => 'C' ), $c( 'pnc_assistant' ), 'pnc' );
check( 'AC-P3 save-post without confirm is a preview', false === $r['saved'] && $r['changes'] );
check( 'AC-P3 a category off the allow list is refused', 'category_not_allowed' === refused( fn() => $e->run( $t( 'pnc', 'save-post' ), array( 'title' => 'T', 'content' => 'C', 'category' => 'deals', 'confirm' => true ), $c( 'pnc_admin' ), 'pnc' ) ) );
$e = engine( $log, $out );
$r = $e->run( $t( 'pnc', 'save-post' ), array( 'title' => 'T', 'content' => 'C', 'status' => 'publish', 'confirm' => true ), $c( 'pnc_admin' ), 'pnc' );
check( 'AC-P3 a confirmed PNC post is tagged pnc in pnc-news', $r['saved'] && 'pnc' === $r['item']['tenant'] && array( 'pnc-news' ) === $r['item']['categories'] );
check( 'AC-P6 the save is logged with before and after', 1 === count( $log->changes ) && 'pnc/save-post' === $log->changes[0]['tool'] && array_key_exists( 'before', $log->changes[0] ) );
check( 'AC-N1 publishing records the domain event', array( 'community.post.published', 'pnc', 'post', $r['record_id'] ) === $out->events[0] );
$r = $e->run( $t( 'pnc', 'save-event' ), array( 'title' => 'E', 'start' => '2027-03-12T18:30:00+11:00', 'confirm' => true ), $c( 'pnc_admin' ), 'pnc' );
check( 'AC-P4 a PNC event has the P&C organiser and tag', 'pnc' === $r['item']['tenant'] && false !== strpos( $r['item']['organiser'], 'P&C' ) );
check( 'AC-P5 binning a WPCG post from PNC is not_owned', 'not_owned' === refused( fn() => $e->run( $t( 'pnc', 'trash-post' ), array( 'id' => 9202, 'confirm' => true ), $c( 'pnc_admin' ), 'pnc' ) ) );
$r = $e->run( $t( 'pnc', 'trash-post' ), array( 'id' => 9101, 'confirm' => true ), $c( 'pnc_admin' ), 'pnc' );
check( 'AC-P5 binning a PNC post moves it to the bin', 'trash' === $r['item']['status'] );

// WPCG server (AC-G2, AC-G3, AC-G5)
$r = $e->run( $t( 'wpcg', 'save-listing' ), array( 'id' => 9501, 'phone' => '+61 400 000 009' ), $c( 'wpcg_admin' ), 'wpcg' );
check( 'AC-G2 save-listing previews only the phone', array( 'phone' ) === array_column( $r['changes'], 'field' ) );
$r = $e->run( $t( 'wpcg', 'end-deal' ), array( 'id' => 9601, 'confirm' => true ), $c( 'wpcg_assistant' ), 'wpcg' );
check( 'AC-G3 an ended deal\'s last day is yesterday and it is not current', '2026-12-21' === $r['item']['end_date'] && false === $r['item']['current'] );
$r = $e->run( $t( 'wpcg', 'list-deals' ), array( 'scope' => 'current' ), $c( 'wpcg_assistant' ), 'wpcg' );
check( 'AC-G3 current deals leave the ended one out', ! array_filter( $r['items'], fn( $i ) => 9601 === $i['id'] ) );
check( 'AC-G5 a PNC event cannot be changed from WPCG', 'not_owned' === refused( fn() => $e->run( $t( 'wpcg', 'save-event' ), array( 'id' => 9301, 'title' => 'x', 'confirm' => true ), $c( 'wpcg_admin' ), 'wpcg' ) ) );
check( 'AC-G4 the tenant assistant cannot vote', 'forbidden' === refused( fn() => $e->run( $t( 'wpcg', 'vote' ), array( 'id' => 701, 'vote' => 'approve', 'confirm' => true ), $c( 'wpcg_assistant' ), 'wpcg' ) ) );
check( 'AC-G4 a non-committee admin cannot vote', 'not_committee' === refused( fn() => $e->run( $t( 'wpcg', 'vote' ), array( 'id' => 701, 'vote' => 'approve', 'confirm' => true ), $c( 'wpcg_admin', 9 ), 'wpcg' ) ) );
$r = $e->run( $t( 'wpcg', 'vote' ), array( 'id' => 701, 'vote' => 'approve', 'confirm' => true ), $c( 'wpcg_admin', 3 ), 'wpcg' );
check( 'AC-G4 a committee vote decides and records the event', 'approved' === $r['item']['status'] && 'community.submission.decided' === $r['event'] );

// Member (AC-S1..S4)
check( 'AC-S3 a signed-in user with no plan is not_member', 'not_member' === refused( fn() => $e->run( $t( 'wpcg', 'submit' ), array( 'type' => 'guest_post', 'title' => 'x', 'confirm' => true ), $c( 'wpcg_user', 7 ), 'wpcg' ) ) );
$r = $e->run( $t( 'wpcg', 'submit' ), array( 'type' => 'guest_post', 'title' => 'G', 'fields' => array( 'body' => 'b' ), 'confirm' => true ), $c( 'wpcg_member', 2 ), 'wpcg' );
check( 'AC-S1 a member submission goes to review', 'review' === $r['item']['status'] );
$r = $e->run( $t( 'wpcg', 'my-submissions' ), array(), $c( 'wpcg_member', 2 ), 'wpcg' );
check( 'AC-S2 my-submissions lists only my items', $r['total'] >= 1 && ! array_filter( $r['items'], fn( $i ) => 2 !== $i['user_id'] ) );
check( 'AC-S4 a member is forbidden admin tools', 'forbidden' === refused( fn() => $e->run( $t( 'wpcg', 'save-post' ), array( 'title' => 'x', 'content' => 'y' ), $c( 'wpcg_member', 2 ), 'wpcg' ) ) );

// Notifications (AC-N2)
check( 'AC-N2 a PNC deal raises no PNC alert', null === Rules::alert_for( 'community.deal.published', 'pnc', $contract->alerts( 'pnc' ) ) );
check( 'AC-N2 a PNC post raises news_new', 'news_new' === Rules::alert_for( 'community.post.published', 'pnc', $contract->alerts( 'pnc' ) ) );
check( 'AC-N3 a WPCG deal raises deal_new', 'deal_new' === Rules::alert_for( 'community.deal.published', 'wpcg', $contract->alerts( 'wpcg' ) ) );
check( 'R-C4 an unknown input is invalid_input', 'invalid_input' === refused( fn() => $e->run( $t( 'pnc', 'save-post' ), array( 'colour' => 'red' ), $c( 'pnc_admin' ), 'pnc' ) ) );

// P&C Donation on the P&C admin (issue #35, AC-D2)
$e    = engine();
$tool = $t( 'pnc', 'list-donations' );
check( 'AC-D2 the P&C server has a list-donations tool', null !== $tool && 'list' === $tool['kind'] && 'donation' === $tool['item'] );
$r = $tool ? $e->run( $tool, array(), $c( 'pnc_admin' ), 'pnc' ) : array( 'total' => 0, 'items' => array() );
check( 'AC-D2 a P&C admin lists the P&C donations with amount, date and donor', $r['total'] > 0 && ! array_filter( $r['items'], fn( $i ) => '' === (string) ( $i['amount'] ?? '' ) || '' === (string) ( $i['date'] ?? '' ) || '' === (string) ( $i['donor'] ?? '' ) ) );
check( 'AC-D2 only the P&C tenant\'s donations are listed', $r['total'] > 0 && ! array_filter( $r['items'], fn( $i ) => 'pnc' !== ( $i['tenant'] ?? '' ) ) );
check( 'AC-D2 a WPCG committee member cannot list P&C donations', $tool && 'forbidden' === refused( fn() => $e->run( $tool, array(), $c( 'wpcg_admin' ), 'pnc' ) ) );

// The P&C MCP server reads the donations (issue #35, AC-D3)
check( 'AC-D3 the P&C assistant may read donations on the P&C MCP server', $tool && Access::allows( $tool, array( 'pnc_assistant' ), 'pnc' ) );
$r = $tool ? $e->run( $tool, array(), $c( 'pnc_assistant' ), 'pnc' ) : array( 'total' => 0 );
check( 'AC-D3 the P&C assistant\'s call lists the donations', $r['total'] > 0 );
check( 'AC-D3 the tool is not served on the WPCG route', $tool && 'wrong_tenant' === refused( fn() => $e->run( $tool, array(), $c( 'administrator' ), 'wpcg' ) ) );

// WPCG's surfaces don't offer the P&C donation (issue #35, AC-D4)
check( 'AC-D4 the WPCG MCP server has no donation tool', ! array_filter( $contract->tools(), fn( $x ) => 'wpcg' === $x['server'] && ( 'donation' === $x['item'] || false !== stripos( $x['name'], 'donat' ) ) ) );
check( 'AC-D4 no WPCG role reaches the P&C donations', $tool && ! array_filter( array( 'wpcg_admin', 'wpcg_assistant', 'wpcg_member', 'wpcg_user' ), fn( $r ) => Access::allows( $tool, array( $r ), 'pnc' ) ) );

// #49: a guard this engine does not know stops the tool; it is never skipped.
$tool = array_merge( $t( 'wpcg', 'save-post' ), array( 'guards' => array( 'a_guard_from_the_future' ) ) );
check( '#49 a tool with an unknown guard is refused', 'forbidden' === refused( fn() => engine()->run( $tool, array( 'title' => 'x', 'content' => 'y', 'confirm' => true ), $c( 'administrator' ), 'wpcg' ) ) );
check( '#49 the same tool with the guards it knows runs', null === refused( fn() => engine()->run( $t( 'wpcg', 'save-post' ), array( 'title' => 'x', 'content' => 'y' ), $c( 'administrator' ), 'wpcg' ) ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
