<?php
/**
 * The domain core of community operations: pure PHP, no WordPress (issue #17, #18, #19, #20).
 * Tenancy, access, ownership and the content rules, each a function of its inputs, so the unit tests run them on
 * fixtures and the twin and WordPress share one meaning. Rules are named as in design/community-ops/domain.yaml.
 */
namespace FX\CommunityOps\Domain;

final class Refused extends \RuntimeException {
	public $code_name;
	public function __construct( string $code, string $detail = '' ) {
		$this->code_name = $code;
		parent::__construct( $code . ': ' . ( '' !== $detail ? $detail : ( Contract::ERRORS[ $code ] ?? $code ) ) );
	}
}

final class Contract {
	const ERRORS = array(
		'wrong_tenant'         => 'The tool belongs to another tenant\'s server.',
		'forbidden'            => 'The caller\'s role may not use this tool.',
		'not_owned'            => 'The item does not belong to this tenant.',
		'not_found'            => 'No such item.',
		'category_not_allowed' => 'The category is not on this tenant\'s allow list.',
		'not_member'           => 'Only a signed-in member with a paid plan may submit.',
		'not_committee'        => 'Only committee members vote.',
		'invalid_input'        => 'An input is missing or has the wrong form.',
		'already_voted'        => 'This member has already voted on the item.',
	);
	/** @var array the compiled contract (contract.json) */
	public $c;
	public function __construct( array $compiled ) {
		$this->c = $compiled;
	}
	public static function load( string $file ): self {
		return new self( json_decode( (string) file_get_contents( $file ), true ) );
	}
	public function tools(): array {
		return $this->c['tools'];
	}
	public function tool( string $server, string $name ): ?array {
		foreach ( $this->c['tools'] as $t ) {
			if ( $t['server'] === $server && $t['name'] === $name ) {
				return $t;
			}
		}
		return null;
	}
	public function by_ability( string $ability ): ?array {
		foreach ( $this->c['tools'] as $t ) {
			if ( $t['ability'] === $ability ) {
				return $t;
			}
		}
		return null;
	}
	public function tenant( string $t ): array {
		return $this->c['tenants'][ $t ] ?? array();
	}
	public function alerts( string $t ): array {
		return $this->c['alerts'][ $t ] ?? array();
	}
	public function roles(): array {
		return $this->c['roles'];
	}
	public function servers(): array {
		return $this->c['servers'];
	}
}

/** R-T1, R-T2: who may call a tool, on which server. */
final class Access {
	/**
	 * Decide one call. $roles are the caller's design roles (visitor, wpcg_member, ...); $route_tenant is the MCP server
	 * the call came in on, or null for a direct ability call (the app's Manage screen).
	 * Returns true, or throws Refused (wrong_tenant, forbidden).
	 */
	public static function check( array $tool, array $roles, ?string $route_tenant ): bool {
		if ( null !== $route_tenant && $route_tenant !== $tool['server'] ) {
			throw new Refused( 'wrong_tenant' );
		}
		if ( ! array_intersect( $roles, $tool['access'] ) ) {
			throw new Refused( 'forbidden' );
		}
		return true;
	}
	public static function allows( array $tool, array $roles, ?string $route_tenant ): bool {
		try {
			return self::check( $tool, $roles, $route_tenant );
		} catch ( Refused $e ) {
			return false;
		}
	}
	/**
	 * AC-G7: where a site names the accounts that have the tools, only they keep their roles here; anyone else has none, so
	 * every tool refuses them. An empty list names nobody, and the roles decide alone.
	 */
	public static function named( array $roles, string $email, array $accounts ): array {
		return ! $accounts || ( '' !== $email && in_array( strtolower( $email ), array_map( 'strtolower', $accounts ), true ) ) ? $roles : array();
	}
	/** AC-T3: an assistant key opens only its own server. Returns the scope tenant, or null for an unscoped role. */
	public static function key_scope( array $roles, array $design_roles ): ?string {
		foreach ( $roles as $r ) {
			if ( ! empty( $design_roles[ $r ]['key_scope'] ) ) {
				return $design_roles[ $r ]['key_scope'];
			}
		}
		return null;
	}
}

/** R-T3: ownership by the wpcg_owner tag only (D-K3). */
final class Ownership {
	public static function tenant_of( array $owner_tags ): string {
		return in_array( 'pnc', $owner_tags, true ) ? 'pnc' : 'wpcg';
	}
	public static function must_own( string $tool_tenant, string $item_tenant ): void {
		if ( $tool_tenant !== $item_tenant ) {
			throw new Refused( 'not_owned' );
		}
	}
}

/** R-C1..R-C4, R-D1, R-D2: content rules and the preview. */
final class Rules {
	public static function category( array $tool, array $tenant, ?string $asked ): ?string {
		if ( in_array( 'category_allowed', $tool['guards'], true ) ) {
			if ( null !== $asked && '' !== $asked && ! in_array( $asked, $tenant['category_allow_list'] ?? array(), true ) ) {
				throw new Refused( 'category_not_allowed' );
			}
			return ( null !== $asked && '' !== $asked ) ? $asked : ( $tool['sets']['category'] ?? null );
		}
		return ( null !== $asked && '' !== $asked ) ? $asked : null;
	}
	/** R-D1, R-C4: the changes a save would make, field by field; only the fields given. */
	public static function changes( ?array $before, array $given ): array {
		$out = array();
		foreach ( $given as $field => $to ) {
			if ( in_array( $field, array( 'confirm', 'id' ), true ) ) {
				continue;
			}
			$from = $before[ $field ] ?? null;
			if ( wp_json( $from ) !== wp_json( $to ) ) {
				$out[] = array( 'field' => $field, 'from' => $from, 'to' => $to );
			}
		}
		return $out;
	}
	/** AC-G8: while the site keeps what is approved as a draft, no tool makes a page public or gives it a day to go public. */
	public static function may_be_public( array $given, string $publish_to ): bool {
		return 'site' === $publish_to || ! in_array( $given['status'] ?? '', array( 'publish', 'future' ), true );
	}
	/** R-D2: ending a deal makes yesterday its last day, so it leaves the current deals today. */
	public static function end_deal( string $today ): array {
		return array( 'end_date' => gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) ), 'current' => false );
	}
	public static function deal_current( string $status, ?string $end, string $today ): bool {
		return 'publish' === $status && ( null === $end || '' === $end || $end >= $today );
	}
	/** Required inputs, by the contract. */
	public static function require_inputs( array $tool, array $input, bool $is_new ): void {
		$need = array_merge( $tool['required'] ?? array(), $is_new ? ( $tool['required_new'] ?? array() ) : array() );
		foreach ( $need as $k ) {
			if ( ! isset( $input[ $k ] ) || '' === $input[ $k ] ) {
				throw new Refused( 'invalid_input', $k . ' is required' );
			}
		}
		foreach ( $input as $k => $v ) {
			$p = $tool['input_schema']['properties'][ $k ] ?? null;
			if ( null === $p ) {
				throw new Refused( 'invalid_input', 'unknown input ' . $k );
			}
			if ( isset( $p['enum'] ) && ! in_array( $v, $p['enum'], true ) ) {
				throw new Refused( 'invalid_input', $k . ' must be one of ' . implode( ', ', $p['enum'] ) );
			}
			if ( isset( $p['maxLength'] ) && is_string( $v ) && strlen( $v ) > $p['maxLength'] ) {
				throw new Refused( 'invalid_input', $k . ' is too long' );
			}
		}
	}
	/** R-N1, R-N2: the alert a domain event raises for a tenant, or null. */
	public static function alert_for( string $event, string $tenant, array $alerts ): ?string {
		$map = array(
			'community.post.published'    => 'news_new',
			'community.event.published'   => 'event_new',
			'community.deal.published'    => 'deal_new',
			'community.listing.published' => 'business_new',
		);
		$kind = $map[ $event ] ?? null;
		return ( $kind && in_array( $kind, $alerts, true ) ) ? $kind : null;
	}
}

function wp_json( $v ): string {
	return json_encode( $v );
}
