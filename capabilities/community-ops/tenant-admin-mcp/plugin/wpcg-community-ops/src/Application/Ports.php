<?php
/** The ports the engine needs (hexagonal: the domain asks, adapters answer). WordPress adapters in Adapters/Wp, in-memory ones in Adapters/Memory for the unit tests. */
namespace FX\CommunityOps\Application;

interface ItemStore {
	/** Items of this type matching the filter (status, scope, search, tenant); each item has the contract's fields. */
	public function find( array $filter ): array;
	public function get( int $id ): ?array;
	/** Create ($id null) or change the item with the given fields; $sets are the tenant's fixed values. Returns the item after. */
	public function save( ?int $id, array $fields, array $sets ): array;
	/** Move to the bin (posts, events) or end (deals). Returns the item after. */
	public function remove( int $id, string $how ): array;
	/** Fill the item as it would be, without saving (for the preview). */
	public function project( ?array $before, array $fields, array $sets ): array;
}

interface Submissions {
	public function is_member( int $user_id ): bool;
	public function is_committee( int $user_id ): bool;
	public function pending(): array;
	public function mine( int $user_id ): array;
	public function submit( int $user_id, string $type, string $title, array $fields ): array;
	public function vote( int $id, int $user_id, string $vote, string $note ): array;
}

interface ChangeLog {
	public function add( array $change ): int;
	public function recent( string $tenant, int $limit ): array;
}

interface Outbox {
	public function add( string $event, string $tenant, string $item_type, int $item_id ): void;
}

interface Delegates {
	/** Run another capability's ability (the listing tiers of PR 12) as the caller. */
	public function run( string $ability, array $input );
}

final class Caller {
	public $user_id;
	public $login;
	public $roles;
	public function __construct( int $user_id, string $login, array $roles ) {
		$this->user_id = $user_id;
		$this->login   = $login;
		$this->roles   = $roles;
	}
}
