<?php
/**
 * The tool engine: runs any contract tool by its kind and guards, through the ports. No tool has its own code path;
 * a new tool is a contract entry plus, at most, a store. The contract twin runs the same kinds on mock data.
 */
namespace FX\CommunityOps\Application;

use FX\CommunityOps\Domain\Access;
use FX\CommunityOps\Domain\Contract;
use FX\CommunityOps\Domain\Ownership;
use FX\CommunityOps\Domain\Refused;
use FX\CommunityOps\Domain\Rules;

final class Engine {
	/** The guards this engine enforces, here or in Domain. A contract tool that names any other one is refused (#49). */
	const GUARDS = array( 'member_only', 'committee_only', 'owned_by_tenant', 'own_items_only', 'tenant_items_only', 'category_allowed', 'only_given_fields' );

	private $contract;
	private $stores;
	private $subs;
	private $log;
	private $outbox;
	private $delegates;
	private $today;
	private $publish_to;

	public function __construct( Contract $contract, array $stores, Submissions $subs, ChangeLog $log, Outbox $outbox, Delegates $delegates, callable $today, string $publish_to = 'site' ) {
		$this->contract  = $contract;
		$this->stores    = $stores;
		$this->subs      = $subs;
		$this->log       = $log;
		$this->outbox    = $outbox;
		$this->delegates = $delegates;
		$this->today     = $today;
		$this->publish_to = $publish_to;
	}

	/** Run one call. Throws Refused for every refusal the contract names. */
	public function run( array $tool, array $input, Caller $caller, ?string $route_tenant ): array {
		Access::check( $tool, $caller->roles, $route_tenant );
		$guards = $tool['guards'] ?? array();
		// Fail closed: a guard the design names but this code does not hold must stop the tool, not be skipped.
		if ( array_diff( $guards, self::GUARDS ) ) {
			throw new Refused( 'forbidden' );
		}
		if ( in_array( 'member_only', $guards, true ) && ! $this->subs->is_member( $caller->user_id ) && ! array_intersect( $caller->roles, array( 'wpcg_admin', 'administrator' ) ) ) {
			throw new Refused( 'not_member' );
		}
		if ( in_array( 'committee_only', $guards, true ) && ! $this->subs->is_committee( $caller->user_id ) && 'list' !== $tool['kind'] ) {
			throw new Refused( 'not_committee' );
		}
		$confirm = ! empty( $input['confirm'] );
		$today   = ( $this->today )();
		switch ( $tool['kind'] ) {
			case 'list':
				return $this->list_items( $tool, $input, $caller );
			case 'log':
				return $this->page( $this->log->recent( $tool['server'], (int) ( $input['limit'] ?? 10 ) ), array( 'per_page' => (int) ( $input['limit'] ?? 10 ) ) );
			case 'get':
				Rules::require_inputs( $tool, $input, false );
				return array( 'item' => $this->get( $tool, (int) $input['id'] ) );
			case 'passthrough':
				Rules::require_inputs( $tool, $input, false );
				return array( 'item' => $this->delegates->run( $tool['delegates'], $input ) );
			case 'save':
				return $this->save( $tool, $input, $caller, $confirm );
			case 'trash':
			case 'end':
				Rules::require_inputs( $tool, $input, false );
				$item = $this->get( $tool, (int) $input['id'] );
				if ( in_array( 'owned_by_tenant', $guards, true ) ) {
					Ownership::must_own( $tool['server'], $item['tenant'] ?? 'wpcg' );
				}
				$to      = 'trash' === $tool['kind'] ? array( 'status' => 'trash' ) : Rules::end_deal( $today );
				$changes = Rules::changes( $item, $to );
				if ( ! $confirm ) {
					return array( 'saved' => false, 'preview' => true, 'changes' => $changes, 'item' => array_merge( $item, $to ), 'event' => null );
				}
				$after = $this->stores[ $tool['item'] ]->remove( (int) $item['id'], $tool['kind'] );
				return $this->done( $tool, $caller, $item, $after, $changes, $tool['emits']['always'] ?? null );
			case 'submit':
				Rules::require_inputs( $tool, $input, false );
				$fields  = is_array( $input['fields'] ?? null ) ? $input['fields'] : array();
				$changes = array( array( 'field' => 'type', 'from' => null, 'to' => $input['type'] ), array( 'field' => 'title', 'from' => null, 'to' => $input['title'] ) );
				if ( ! $confirm ) {
					return array( 'saved' => false, 'preview' => true, 'changes' => $changes, 'item' => array( 'type' => $input['type'], 'title' => $input['title'], 'status' => 'review' ), 'event' => null );
				}
				$item = $this->subs->submit( $caller->user_id, $input['type'], $input['title'], $fields );
				$this->outbox->add( $tool['emits']['always'], $tool['server'], 'submission', (int) $item['id'] );
				return array( 'saved' => true, 'preview' => false, 'record_id' => (int) $item['id'], 'changes' => $changes, 'item' => $item, 'event' => $tool['emits']['always'] );
			case 'vote':
				Rules::require_inputs( $tool, $input, false );
				$changes = array( array( 'field' => 'vote', 'from' => null, 'to' => $input['vote'] ) );
				if ( ! $confirm ) {
					return array( 'saved' => false, 'preview' => true, 'changes' => $changes, 'item' => array( 'id' => (int) $input['id'] ), 'event' => null );
				}
				$item  = $this->subs->vote( (int) $input['id'], $caller->user_id, $input['vote'], (string) ( $input['note'] ?? '' ) );
				$event = in_array( $item['status'], array( 'approved', 'rejected' ), true ) ? ( $tool['emits']['decided'] ?? null ) : null;
				if ( $event ) {
					$this->outbox->add( $event, $tool['server'], 'submission', (int) $item['id'] );
				}
				return array( 'saved' => true, 'preview' => false, 'record_id' => (int) $item['id'], 'changes' => $changes, 'item' => $item, 'event' => $event );
		}
		throw new Refused( 'invalid_input', 'unknown kind ' . $tool['kind'] );
	}

	private function get( array $tool, int $id ): array {
		$item = $this->stores[ $tool['item'] ]->get( $id );
		if ( ! $item ) {
			throw new Refused( 'not_found' );
		}
		return $item;
	}

	private function list_items( array $tool, array $input, Caller $caller ): array {
		Rules::require_inputs( $tool, $input, false );
		if ( 'submission' === $tool['item'] ) {
			$items = in_array( 'own_items_only', $tool['guards'], true ) ? $this->subs->mine( $caller->user_id ) : $this->subs->pending();
			return $this->page( $items, $input );
		}
		$filter = $input;
		if ( in_array( 'tenant_items_only', $tool['guards'] ?? array(), true ) ) {
			$filter['tenant'] = $tool['server'];
		}
		return $this->page( $this->stores[ $tool['item'] ]->find( $filter ), $input );
	}

	private function save( array $tool, array $input, Caller $caller, bool $confirm ): array {
		$before = isset( $input['id'] ) ? $this->get( $tool, (int) $input['id'] ) : null;
		Rules::require_inputs( $tool, $input, null === $before );
		if ( $before && in_array( 'owned_by_tenant', $tool['guards'], true ) ) {
			Ownership::must_own( $tool['server'], $before['tenant'] ?? 'wpcg' );
		}
		$given = $input;
		unset( $given['confirm'], $given['id'] );
		// Said at the preview already. What is public now stays so, and can still be corrected.
		if ( 'publish' !== ( $before['status'] ?? '' ) && ! Rules::may_be_public( $given, $this->publish_to ) ) {
			throw new Refused( 'invalid_input', 'this site keeps everything as a draft for now, so nothing can be published' );
		}
		$sets = array( 'tenant' => $tool['sets']['tenant_tag'] ?? ( in_array( $tool['item'], array( 'post', 'event' ), true ) ? $tool['server'] : null ) );
		if ( in_array( $tool['item'], array( 'post' ), true ) ) {
			$cat = Rules::category( $tool, $this->contract->tenant( $tool['server'] ), $given['category'] ?? null );
			unset( $given['category'] );
			if ( null !== $cat ) {
				$sets['category'] = $cat;
			}
		}
		if ( ! empty( $tool['sets']['organiser'] ) ) {
			$sets['organiser'] = $tool['sets']['organiser'];
		}
		if ( 'set-listing-featured' === $tool['name'] ) {
			$changes = array( array( 'field' => 'featured', 'from' => 'featured' === ( $before['tier'] ?? '' ), 'to' => (bool) $input['featured'] ) );
			if ( ! $confirm ) {
				return array( 'saved' => false, 'preview' => true, 'changes' => $changes, 'item' => $before, 'event' => null );
			}
			$this->delegates->run( $tool['delegates'], array( 'id' => (int) $input['id'], 'featured' => (bool) $input['featured'] ) );
			$after = $this->get( $tool, (int) $input['id'] );
			return $this->done( $tool, $caller, $before, $after, $changes, null );
		}
		$changes = Rules::changes( $before, $given );
		$store   = $this->stores[ $tool['item'] ];
		if ( ! $confirm ) {
			$item = $store->project( $before, $given, $sets );
			return array( 'saved' => false, 'preview' => true, 'changes' => $changes ? $changes : array( array( 'field' => '(none)', 'from' => null, 'to' => null ) ), 'item' => $item, 'event' => null );
		}
		$after = $store->save( $before ? (int) $before['id'] : null, $given, $sets );
		$first = 'publish' === ( $after['status'] ?? '' ) && 'publish' !== ( $before['status'] ?? '' );
		return $this->done( $tool, $caller, $before, $after, $changes, $first ? ( $tool['emits']['publish'] ?? null ) : null );
	}

	private function done( array $tool, Caller $caller, ?array $before, array $after, array $changes, ?string $event ): array {
		$this->log->add( array( 'tool' => $tool['server'] . '/' . $tool['name'], 'record' => $tool['item'] . ':' . $after['id'], 'title' => (string) ( $after['title'] ?? '' ),
			'tenant' => $tool['server'], 'user' => $caller->login, 'before' => $before, 'after' => $after ) );
		if ( $event ) {
			$this->outbox->add( $event, $tool['server'], $tool['item'], (int) $after['id'] );
		}
		return array( 'saved' => true, 'preview' => false, 'record_id' => (int) $after['id'], 'changes' => $changes, 'item' => $after, 'event' => $event );
	}

	private function page( array $items, array $input ): array {
		$per   = max( 1, min( 50, (int) ( $input['per_page'] ?? 20 ) ) );
		$page  = max( 1, (int) ( $input['page'] ?? 1 ) );
		$total = count( $items );
		return array( 'items' => array_values( array_slice( $items, ( $page - 1 ) * $per, $per ) ), 'total' => $total, 'page' => $page, 'pages' => max( 1, (int) ceil( $total / $per ) ) );
	}
}
