<?php
/** In-memory adapters: the mocks the unit tests run the engine on, seeded from design/community-ops/mock/data.json. */
namespace FX\CommunityOps\Adapters\Memory;

use FX\CommunityOps\Application\ChangeLog;
use FX\CommunityOps\Application\Delegates;
use FX\CommunityOps\Application\ItemStore;
use FX\CommunityOps\Application\Outbox;
use FX\CommunityOps\Application\Submissions;

final class MemoryStore implements ItemStore {
	public $items = array();
	private $next = 50000;
	public function __construct( array $items ) {
		foreach ( $items as $i ) {
			$this->items[ $i['id'] ] = $i;
		}
	}
	public function find( array $f ): array {
		return array_values( array_filter( $this->items, function ( $i ) use ( $f ) {
			if ( isset( $f['tenant'] ) && ( $i['tenant'] ?? 'wpcg' ) !== $f['tenant'] ) {
				return false;
			}
			if ( ! empty( $f['search'] ) && false === stripos( json_encode( $i ), $f['search'] ) ) {
				return false;
			}
			$st = $f['status'] ?? 'any';
			if ( 'any' === $st ? 'trash' === ( $i['status'] ?? '' ) : ( $i['status'] ?? '' ) !== $st ) {
				return false;
			}
			if ( isset( $f['scope'] ) && 'all' !== $f['scope'] && isset( $i['current'] ) ) {
				return ( 'current' === $f['scope'] ) === (bool) $i['current'];
			}
			return true;
		} ) );
	}
	public function get( int $id ): ?array {
		return $this->items[ $id ] ?? null;
	}
	public function project( ?array $before, array $fields, array $sets ): array {
		$i = array_merge( $before ?? array( 'id' => 0, 'status' => 'draft' ), $fields );
		if ( ! empty( $sets['tenant'] ) ) {
			$i['tenant'] = $sets['tenant'];
		}
		if ( ! empty( $sets['category'] ) ) {
			$i['categories'] = array( $sets['category'] );
		}
		if ( ! empty( $sets['organiser'] ) ) {
			$i['organiser'] = 'Wentworth Point Public School P&C Assoc';
		}
		return $i;
	}
	public function save( ?int $id, array $fields, array $sets ): array {
		$i       = $this->project( $id ? $this->items[ $id ] : null, $fields, $sets );
		$i['id'] = $id ? $id : $this->next++;
		return $this->items[ $i['id'] ] = $i;
	}
	public function remove( int $id, string $how ): array {
		if ( 'trash' === $how ) {
			$this->items[ $id ]['status'] = 'trash';
		} else {
			$this->items[ $id ]['end_date'] = '2026-12-21';
			$this->items[ $id ]['current']  = false;
		}
		return $this->items[ $id ];
	}
}

final class MemorySubmissions implements Submissions {
	public $items;
	public $members;
	public $committee;
	public function __construct( array $items, array $members, array $committee ) {
		$this->items     = $items;
		$this->members   = $members;
		$this->committee = $committee;
	}
	public function is_member( int $u ): bool {
		return in_array( $u, $this->members, true );
	}
	public function is_committee( int $u ): bool {
		return in_array( $u, $this->committee, true );
	}
	public function pending(): array {
		return array_values( array_filter( $this->items, function ( $i ) { return 'review' === $i['status']; } ) );
	}
	public function mine( int $u ): array {
		return array_values( array_filter( $this->items, function ( $i ) use ( $u ) { return ( $i['user_id'] ?? 0 ) === $u; } ) );
	}
	public function submit( int $u, string $type, string $title, array $fields ): array {
		$i             = array( 'id' => 800 + count( $this->items ), 'type' => $type, 'title' => $title, 'status' => 'review', 'user_id' => $u );
		$this->items[] = $i;
		return $i;
	}
	public function vote( int $id, int $u, string $vote, string $note ): array {
		foreach ( $this->items as &$i ) {
			if ( $i['id'] === $id ) {
				$i['status'] = 'approve' === $vote ? 'approved' : 'rejected';
				return $i;
			}
		}
		return array();
	}
}

final class MemoryLog implements ChangeLog, Delegates {
	public $changes = array();
	public $delegated = array();
	public function add( array $change ): int {
		array_unshift( $this->changes, $change );
		return count( $this->changes );
	}
	public function recent( string $tenant, int $limit ): array {
		return array_slice( array_values( array_filter( $this->changes, function ( $c ) use ( $tenant ) { return $c['tenant'] === $tenant; } ) ), 0, $limit );
	}
	public function run( string $ability, array $input ) {
		$this->delegated[] = array( $ability, $input );
		return array( 'id' => $input['id'] ?? 0, 'tier' => 'basic' );
	}
}

final class MemoryOutbox implements Outbox {
	public $events = array();
	public function add( string $event, string $tenant, string $item_type, int $item_id ): void {
		$this->events[] = array( $event, $tenant, $item_type, $item_id );
	}
}
