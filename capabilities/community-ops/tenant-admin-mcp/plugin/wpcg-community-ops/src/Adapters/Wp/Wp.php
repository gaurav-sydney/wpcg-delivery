<?php
/**
 * WordPress adapters for the community-ops ports. The only place that knows WordPress storage: posts and their
 * categories, The Events Calendar, Directorist meta, the partner-offer meta, the approvals engine (PR 6, wrapped as is,
 * D-K2) and the listing tiers abilities (PR 12). Ownership is the wpcg_owner tag `pnc` only (D-K3).
 */
namespace FX\CommunityOps\Adapters\Wp;

use FX\CommunityOps\Application\ChangeLog;
use FX\CommunityOps\Application\Delegates;
use FX\CommunityOps\Application\ItemStore;
use FX\CommunityOps\Application\Outbox;
use FX\CommunityOps\Application\Submissions;
use FX\CommunityOps\Domain\Ownership;
use FX\CommunityOps\Domain\Refused;
use FX\CommunityOps\Domain\Rules;

const OWNER_TAX = 'wpcg_owner';
const PNC_ORGANISER = 'Wentworth Point Public School P&C Assoc';

function iso( $local ) {
	if ( ! $local ) {
		return null;
	}
	try {
		return ( new \DateTimeImmutable( $local, wp_timezone() ) )->format( 'c' );
	} catch ( \Exception $e ) {
		return null;
	}
}

function owner_slugs( int $id ): array {
	if ( ! taxonomy_exists( OWNER_TAX ) ) {
		return array();
	}
	$t = wp_get_object_terms( $id, OWNER_TAX, array( 'fields' => 'slugs' ) );
	return is_wp_error( $t ) ? array() : $t;
}

function by_title( string $type, string $title ): int {
	if ( '' === $title ) {
		return 0;
	}
	foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 200, 'no_found_rows' => true ) ) as $p ) {
		if ( 0 === strcasecmp( html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ), $title ) ) {
			return (int) $p->ID;
		}
	}
	return 0;
}

function statuses( string $s ): array {
	return 'any' === $s || '' === $s ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : array( $s );
}

/** News posts and events (The Events Calendar). */
final class ContentStore implements ItemStore {
	private $kind;
	private $type;
	public function __construct( string $kind ) {
		$this->kind = $kind;
		$this->type = 'event' === $kind ? 'tribe_events' : 'post';
	}

	public function item( \WP_Post $p ): array {
		$tenant = Ownership::tenant_of( owner_slugs( $p->ID ) );
		$title  = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );
		if ( 'post' === $this->kind ) {
			$cats = wp_get_post_categories( $p->ID, array( 'fields' => 'slugs' ) );
			return array( 'id' => (int) $p->ID, 'title' => $title, 'content' => wp_strip_all_tags( $p->post_content ), 'excerpt' => $p->post_excerpt,
				'status' => $p->post_status, 'date' => get_post_time( 'c', false, $p ), 'categories' => array_values( (array) $cats ), 'tenant' => $tenant,
				'link' => (string) get_permalink( $p ) );
		}
		$venue = (int) get_post_meta( $p->ID, '_EventVenueID', true );
		$org   = (int) get_post_meta( $p->ID, '_EventOrganizerID', true );
		return array( 'id' => (int) $p->ID, 'title' => $title, 'description' => wp_strip_all_tags( $p->post_content ),
			'start' => iso( get_post_meta( $p->ID, '_EventStartDate', true ) ), 'end' => iso( get_post_meta( $p->ID, '_EventEndDate', true ) ),
			'venue' => $venue ? html_entity_decode( get_the_title( $venue ), ENT_QUOTES, 'UTF-8' ) : '', 'organiser' => $org ? html_entity_decode( get_the_title( $org ), ENT_QUOTES, 'UTF-8' ) : '',
			'status' => $p->post_status, 'tenant' => $tenant, 'link' => (string) get_permalink( $p ) );
	}

	public function find( array $f ): array {
		$q = array( 'post_type' => $this->type, 'post_status' => statuses( (string) ( $f['status'] ?? 'any' ) ), 'posts_per_page' => 200, 'no_found_rows' => true,
			'orderby' => 'date', 'order' => 'DESC', 'suppress_filters' => true, 'tribe_suppress_query_filters' => true );
		if ( ! empty( $f['search'] ) ) {
			$q['s'] = (string) $f['search'];
		}
		if ( isset( $f['tenant'] ) && taxonomy_exists( OWNER_TAX ) ) {
			$q['tax_query'] = array( array( 'taxonomy' => OWNER_TAX, 'field' => 'slug', 'terms' => array( 'pnc' ), 'operator' => 'pnc' === $f['tenant'] ? 'IN' : 'NOT IN' ) );
		}
		if ( 'event' === $this->kind && ! empty( $f['scope'] ) && 'all' !== $f['scope'] ) {
			$q['meta_query'] = array( array( 'key' => '_EventStartDate', 'value' => current_time( 'mysql' ), 'compare' => 'upcoming' === $f['scope'] ? '>=' : '<', 'type' => 'DATETIME' ) );
			$q['orderby']    = 'meta_value';
			$q['meta_key']   = '_EventStartDate';
			$q['order']      = 'upcoming' === $f['scope'] ? 'ASC' : 'DESC';
		}
		return array_map( array( $this, 'item' ), get_posts( $q ) );
	}

	public function get( int $id ): ?array {
		$p = get_post( $id );
		return $p && $p->post_type === $this->type ? $this->item( $p ) : null;
	}

	public function project( ?array $before, array $fields, array $sets ): array {
		$i = array_merge( $before ?? array( 'id' => 0, 'status' => 'draft', 'link' => '' ), $fields );
		if ( ! empty( $sets['tenant'] ) ) {
			$i['tenant'] = $sets['tenant'];
		}
		if ( ! empty( $sets['category'] ) ) {
			$i['categories'] = array( $sets['category'] );
		}
		if ( ! empty( $sets['organiser'] ) ) {
			$i['organiser'] = PNC_ORGANISER;
		}
		return $i;
	}

	public function save( ?int $id, array $fields, array $sets ): array {
		if ( 'event' === $this->kind ) {
			return $this->save_event( $id, $fields, $sets );
		}
		$post = array( 'post_type' => 'post' );
		if ( $id ) {
			$post['ID'] = $id;
		}
		foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'status' => 'post_status' ) as $k => $wp ) {
			if ( array_key_exists( $k, $fields ) ) {
				$post[ $wp ] = $fields[ $k ];
			}
		}
		if ( ! $id && ! isset( $post['post_status'] ) ) {
			$post['post_status'] = 'draft';
		}
		$new = $id ? wp_update_post( wp_slash( $post ), true ) : wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $new ) ) {
			throw new Refused( 'invalid_input', $new->get_error_message() );
		}
		if ( ! empty( $sets['category'] ) ) {
			$term = get_term_by( 'slug', $sets['category'], 'category' );   // R-C1: never created here
			if ( ! $term ) {
				throw new Refused( 'category_not_allowed', 'the category ' . $sets['category'] . ' does not exist' );
			}
			wp_set_post_categories( (int) $new, array( (int) $term->term_id ) );
		}
		$this->tag( (int) $new, $sets['tenant'] ?? null );
		update_post_meta( (int) $new, 'fx_source', 'community-ops' );
		return $this->item( get_post( (int) $new ) );
	}

	private function save_event( ?int $id, array $fields, array $sets ): array {
		$args = array();
		foreach ( array( 'title' => 'post_title', 'description' => 'post_content', 'status' => 'post_status' ) as $k => $wp ) {
			if ( array_key_exists( $k, $fields ) ) {
				$args[ $wp ] = $fields[ $k ];
			}
		}
		$tz = wp_timezone();
		foreach ( array( 'start' => 'Start', 'end' => 'End' ) as $k => $w ) {
			if ( ! empty( $fields[ $k ] ) ) {
				$d = ( new \DateTimeImmutable( $fields[ $k ] ) )->setTimezone( $tz );
				$args[ "Event{$w}Date" ]   = $d->format( 'Y-m-d' );
				$args[ "Event{$w}Hour" ]   = $d->format( 'H' );
				$args[ "Event{$w}Minute" ] = $d->format( 'i' );
			}
		}
		if ( ! empty( $fields['start'] ) && empty( $fields['end'] ) && ! $id ) {
			$d = ( new \DateTimeImmutable( $fields['start'] ) )->setTimezone( $tz )->modify( '+2 hours' );
			$args['EventEndDate'] = $d->format( 'Y-m-d' );
			$args['EventEndHour'] = $d->format( 'H' );
			$args['EventEndMinute'] = $d->format( 'i' );
		}
		if ( isset( $args['EventStartDate'] ) || isset( $args['EventEndDate'] ) ) {
			$args['EventTimezone'] = wp_timezone_string();
		}
		if ( ! empty( $fields['venue'] ) && ( $v = by_title( 'tribe_venue', $fields['venue'] ) ) ) {
			$args['Venue'] = array( 'VenueID' => $v );
		}
		if ( ! empty( $sets['organiser'] ) && ( $o = by_title( 'tribe_organizer', PNC_ORGANISER ) ) ) {
			$args['Organizer'] = array( 'OrganizerID' => $o );
		}
		if ( ! $id && ! isset( $args['post_status'] ) ) {
			$args['post_status'] = 'draft';
		}
		if ( ! function_exists( 'tribe_create_event' ) ) {
			throw new Refused( 'invalid_input', 'The Events Calendar is not active' );
		}
		$new = $id ? tribe_update_event( $id, $args ) : tribe_create_event( $args );
		if ( ! $new || is_wp_error( $new ) ) {
			throw new Refused( 'invalid_input', 'the calendar did not save the event' );
		}
		$this->tag( (int) $new, $sets['tenant'] ?? null );
		update_post_meta( (int) $new, 'fx_source', 'community-ops' );
		return $this->item( get_post( (int) $new ) );
	}

	/** Tag PNC items pnc (R-C1, R-C2). A WPCG save never adds the tag (AC-G5). */
	private function tag( int $id, ?string $tenant ): void {
		if ( 'pnc' === $tenant && taxonomy_exists( OWNER_TAX ) ) {
			wp_set_object_terms( $id, array( 'pnc' ), OWNER_TAX, true );
		}
	}

	public function remove( int $id, string $how ): array {
		wp_trash_post( $id );   // R-C3: the bin, restorable for 30 days (D-K1)
		return $this->item( get_post( $id ) );
	}
}

/** Directorist listings (at_biz_dir). WPCG only; tiers stay with PR 12's abilities. */
final class ListingStore implements ItemStore {
	const META = array( 'address' => '_address', 'phone' => '_phone', 'website' => '_website' );
	public function item( \WP_Post $p ): array {
		$cats = taxonomy_exists( 'at_biz_dir-category' ) ? wp_get_object_terms( $p->ID, 'at_biz_dir-category', array( 'fields' => 'names' ) ) : array();
		$tier = function_exists( 'wpcg_lt_tier' ) ? ( wpcg_lt_tier( $p->ID )['tier'] ?? null ) : null;
		$i    = array( 'id' => (int) $p->ID, 'title' => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ), 'description' => wp_strip_all_tags( $p->post_content ),
			'status' => $p->post_status, 'category' => is_array( $cats ) && $cats ? $cats[0] : '', 'tier' => $tier ? $tier : ( get_post_meta( $p->ID, '_featured', true ) ? 'featured' : 'basic' ),
			'link' => (string) get_permalink( $p ), 'tenant' => 'wpcg' );
		foreach ( self::META as $k => $m ) {
			$i[ $k ] = (string) get_post_meta( $p->ID, $m, true );
		}
		return $i;
	}
	public function find( array $f ): array {
		$q = array( 'post_type' => 'at_biz_dir', 'post_status' => statuses( (string) ( $f['status'] ?? 'any' ) ), 'posts_per_page' => 200, 'no_found_rows' => true, 'orderby' => 'title', 'order' => 'ASC' );
		if ( ! empty( $f['search'] ) ) {
			$q['s'] = (string) $f['search'];
		}
		return array_map( array( $this, 'item' ), get_posts( $q ) );
	}
	public function get( int $id ): ?array {
		$p = get_post( $id );
		return $p && 'at_biz_dir' === $p->post_type ? $this->item( $p ) : null;
	}
	public function project( ?array $before, array $fields, array $sets ): array {
		return array_merge( (array) $before, $fields );
	}
	public function save( ?int $id, array $fields, array $sets ): array {
		if ( ! $id ) {
			throw new Refused( 'invalid_input', 'new listings come through a member submission' );
		}
		$post = array( 'ID' => $id );
		foreach ( array( 'title' => 'post_title', 'description' => 'post_content', 'status' => 'post_status' ) as $k => $wp ) {
			if ( array_key_exists( $k, $fields ) ) {
				$post[ $wp ] = $fields[ $k ];
			}
		}
		if ( count( $post ) > 1 ) {
			$r = wp_update_post( wp_slash( $post ), true );
			if ( is_wp_error( $r ) ) {
				throw new Refused( 'invalid_input', $r->get_error_message() );
			}
		}
		foreach ( self::META as $k => $m ) {   // R-D1: only the fields given
			if ( array_key_exists( $k, $fields ) ) {
				update_post_meta( $id, $m, sanitize_text_field( (string) $fields[ $k ] ) );
			}
		}
		return $this->item( get_post( $id ) );
	}
	public function remove( int $id, string $how ): array {
		throw new Refused( 'forbidden', 'listings are not removed through this server' );
	}
}

/** Member deals (wpcg_partner_offer, the partner offers plugin's meta). */
final class DealStore implements ItemStore {
	const META = array( 'business' => '_wpcg_cpo_business_name', 'title' => '_wpcg_cpo_offer_title', 'discount' => '_wpcg_cpo_discount_label',
		'details' => '_wpcg_cpo_offer_details', 'claim' => '_wpcg_cpo_claim_instructions', 'start_date' => '_wpcg_cpo_start_date', 'end_date' => '_wpcg_cpo_end_date' );
	public function item( \WP_Post $p ): array {
		$i = array( 'id' => (int) $p->ID, 'status' => $p->post_status, 'link' => (string) get_permalink( $p ), 'tenant' => 'wpcg' );
		foreach ( self::META as $k => $m ) {
			$i[ $k ] = (string) get_post_meta( $p->ID, $m, true );
		}
		if ( '' === $i['title'] ) {
			$i['title'] = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );
		}
		$i['current'] = Rules::deal_current( $p->post_status, $i['end_date'], current_time( 'Y-m-d' ) );
		return $i;
	}
	public function find( array $f ): array {
		$all   = array_map( array( $this, 'item' ), get_posts( array( 'post_type' => 'wpcg_partner_offer', 'post_status' => statuses( 'any' ), 'posts_per_page' => 200, 'no_found_rows' => true ) ) );
		$scope = $f['scope'] ?? 'current';
		return array_values( array_filter( $all, function ( $d ) use ( $scope ) {
			return 'all' === $scope || ( 'current' === $scope ) === $d['current'];
		} ) );
	}
	public function get( int $id ): ?array {
		$p = get_post( $id );
		return $p && 'wpcg_partner_offer' === $p->post_type ? $this->item( $p ) : null;
	}
	public function project( ?array $before, array $fields, array $sets ): array {
		$i            = array_merge( $before ?? array( 'id' => 0, 'status' => 'draft', 'link' => '', 'tenant' => 'wpcg' ), $fields );
		$i['current'] = Rules::deal_current( $i['status'], $i['end_date'] ?? null, current_time( 'Y-m-d' ) );
		return $i;
	}
	public function save( ?int $id, array $fields, array $sets ): array {
		$before = $id ? $this->get( $id ) : array();
		$merged = array_merge( (array) $before, $fields );
		$post   = array( 'post_type' => 'wpcg_partner_offer', 'post_title' => trim( ( $merged['business'] ?? '' ) . ': ' . ( $merged['title'] ?? '' ), ': ' ) );
		if ( $id ) {
			$post['ID'] = $id;
		}
		if ( isset( $fields['status'] ) ) {
			$post['post_status'] = $fields['status'];
		} elseif ( ! $id ) {
			$post['post_status'] = 'draft';
		}
		if ( isset( $fields['details'] ) ) {
			$post['post_content'] = $fields['details'];
		}
		$new = $id ? wp_update_post( wp_slash( $post ), true ) : wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $new ) ) {
			throw new Refused( 'invalid_input', $new->get_error_message() );
		}
		foreach ( self::META as $k => $m ) {
			if ( array_key_exists( $k, $fields ) ) {
				update_post_meta( (int) $new, $m, sanitize_text_field( (string) $fields[ $k ] ) );
			}
		}
		update_post_meta( (int) $new, '_wpcg_cpo_publish_permission', 'yes' );
		update_post_meta( (int) $new, 'fx_source', 'community-ops' );
		return $this->item( get_post( (int) $new ) );
	}
	public function remove( int $id, string $how ): array {
		$end = Rules::end_deal( current_time( 'Y-m-d' ) );
		update_post_meta( $id, '_wpcg_cpo_end_date', $end['end_date'] );   // R-D2
		return $this->item( get_post( $id ) );
	}
}

/**
 * The P&C Donation orders (#35): ProfilePress orders of the plans capabilities/engagement/pnc-donation made (their ids
 * are in the option wpcg_pnc_donation_plan_ids). Read only: the donation is bought on the checkout, never here.
 * The donor is the WordPress display name only (no email or address).
 */
final class DonationStore implements ItemStore {
	private function plans(): array {
		$out = array();
		foreach ( (array) get_option( 'wpcg_pnc_donation_plan_ids', array() ) as $id ) {
			$plan = function_exists( 'ppress_get_plan' ) ? ppress_get_plan( (int) $id ) : null;
			if ( $plan && $plan->exists() ) {
				$out[ (int) $id ] = html_entity_decode( (string) $plan->get_name(), ENT_QUOTES, 'UTF-8' );
			}
		}
		return $out;
	}
	private function rows( array $plans, ?int $id = null ): array {
		global $wpdb;
		if ( ! $plans ) {
			return array();
		}
		$in  = implode( ',', array_map( 'intval', array_keys( $plans ) ) );
		$one = $id ? $wpdb->prepare( ' AND o.id = %d', $id ) : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integer ids only
		$rows = $wpdb->get_results( "SELECT o.id, o.plan_id, o.total, o.status, o.date_created, c.user_id FROM {$wpdb->prefix}ppress_orders o LEFT JOIN {$wpdb->prefix}ppress_customers c ON c.id = o.customer_id WHERE o.plan_id IN ({$in}){$one} ORDER BY o.date_created DESC, o.id DESC LIMIT 200", ARRAY_A );
		return array_map( static function ( $r ) use ( $plans ) {
			$u = $r['user_id'] ? get_userdata( (int) $r['user_id'] ) : null;
			return array( 'id' => (int) $r['id'], 'title' => $plans[ (int) $r['plan_id'] ] ?? '', 'plan_id' => (string) (int) $r['plan_id'],
				'amount' => '$' . number_format( (float) $r['total'], 2 ), 'date' => substr( (string) $r['date_created'], 0, 16 ),
				'donor' => $u ? html_entity_decode( (string) $u->display_name, ENT_QUOTES, 'UTF-8' ) : 'Guest', 'status' => (string) $r['status'], 'tenant' => 'pnc' );
		}, (array) $rows );
	}
	public function find( array $f ): array {
		$all = $this->rows( $this->plans() );
		return isset( $f['tenant'] ) ? array_values( array_filter( $all, static function ( $d ) use ( $f ) { return $d['tenant'] === $f['tenant']; } ) ) : $all;
	}
	public function get( int $id ): ?array {
		return $this->rows( $this->plans(), $id )[0] ?? null;
	}
	public function project( ?array $before, array $fields, array $sets ): array {
		throw new Refused( 'invalid_input', 'donations are read only' );
	}
	public function save( ?int $id, array $fields, array $sets ): array {
		throw new Refused( 'invalid_input', 'donations are read only' );
	}
	public function remove( int $id, string $how ): array {
		throw new Refused( 'invalid_input', 'donations are read only' );
	}
}

/** The committee approvals engine of PR 6, wrapped as it is (D-K2). The seam: replace this class when PR 14's refactor lands. */
final class ApprovalsSubmissions implements Submissions {
	private function ready(): void {
		if ( ! function_exists( 'wpcg_appr_submit' ) ) {
			throw new Refused( 'invalid_input', 'the approvals engine is not installed' );
		}
	}
	public function is_member( int $u ): bool {
		return function_exists( 'wpcg_appr_member_plan' ) && null !== wpcg_appr_member_plan( $u );
	}
	public function is_committee( int $u ): bool {
		return function_exists( 'wpcg_appr_is_committee' ) && wpcg_appr_is_committee( $u );
	}
	private function item( array $r ): array {
		list( $for, $against ) = function_exists( 'wpcg_appr_counts' ) ? wpcg_appr_counts( (int) $r['id'] ) : array( 0, 0 );
		$u = get_userdata( (int) $r['submitter_id'] );
		return array( 'id' => (int) $r['id'], 'type' => $r['type'], 'title' => $r['title'], 'status' => $r['status'], 'submitted_by' => $u ? $u->user_login : '',
			'submitted_at' => iso( $r['created_at'] ), 'votes_for' => $for, 'votes_against' => $against,
			'threshold' => function_exists( 'wpcg_appr_threshold' ) ? wpcg_appr_threshold( count( wpcg_appr_committee_ids() ) ) : 0 );
	}
	private function rows( string $where, array $args ): array {
		global $wpdb;
		$this->ready();
		$t = wpcg_appr_table( 'items' );
		return array_map( array( $this, 'item' ), (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY id DESC LIMIT 100", $args ), ARRAY_A ) ); // phpcs:ignore
	}
	public function pending(): array {
		return $this->rows( 'status = %s', array( 'review' ) );
	}
	public function mine( int $u ): array {
		return $this->rows( 'submitter_id = %d', array( $u ) );
	}
	public function submit( int $u, string $type, string $title, array $fields ): array {
		$this->ready();
		$r = wpcg_appr_submit( $u, $type, array_merge( $fields, array( 'title' => $title ) ), array( 'source' => 'agent' ) );
		if ( is_wp_error( $r ) ) {
			throw new Refused( 'member' === $r->get_error_code() ? 'not_member' : 'invalid_input', $r->get_error_message() );
		}
		return $this->item( $r );
	}
	public function vote( int $id, int $u, string $vote, string $note ): array {
		$this->ready();
		$r = wpcg_appr_vote( $id, $u, $vote, $note );
		if ( is_wp_error( $r ) ) {
			$map = array( 'committee' => 'not_committee', 'voted' => 'already_voted' );
			throw new Refused( $map[ $r->get_error_code() ] ?? 'invalid_input', $r->get_error_message() );
		}
		return $this->item( wpcg_appr_get( $id ) );
	}
}

/** The change log and the outbox: two small tables. */
final class Tables implements Delegates {
	const VERSION = '1';
	public static function changes(): string {
		global $wpdb;
		return $wpdb->prefix . 'fx_co_changes';
	}
	public static function outbox(): string {
		global $wpdb;
		return $wpdb->prefix . 'fx_co_outbox';
	}
	public static function install(): void {
		if ( self::VERSION === get_option( 'fx_co_tables' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::changes() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tool varchar(60) NOT NULL, record varchar(60) NOT NULL, title varchar(255) NOT NULL DEFAULT '', tenant varchar(20) NOT NULL,
			user_login varchar(60) NOT NULL, at datetime NOT NULL, before_json longtext NULL, after_json longtext NULL,
			PRIMARY KEY  (id), KEY tenant (tenant, at)
		) {$cs};" );
		dbDelta( 'CREATE TABLE ' . self::outbox() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event varchar(60) NOT NULL, tenant varchar(20) NOT NULL, item_type varchar(30) NOT NULL, item_id bigint(20) NOT NULL,
			alert varchar(40) NOT NULL DEFAULT '', at datetime NOT NULL, status varchar(20) NOT NULL DEFAULT 'new',
			PRIMARY KEY  (id), KEY status (status, at)
		) {$cs};" );
		update_option( 'fx_co_tables', self::VERSION, false );
	}
	public function recent( string $tenant, int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::changes() . ' WHERE tenant = %s ORDER BY id DESC LIMIT %d', $tenant, max( 1, min( 50, $limit ) ) ), ARRAY_A ); // phpcs:ignore
		return array_map( function ( $r ) {
			return array( 'id' => (int) $r['id'], 'tool' => $r['tool'], 'record' => $r['record'], 'title' => $r['title'], 'tenant' => $r['tenant'],
				'user' => $r['user_login'], 'at' => iso( $r['at'] ), 'before' => json_decode( (string) $r['before_json'], true ), 'after' => json_decode( (string) $r['after_json'], true ) );
		}, (array) $rows );
	}
	public function run( string $ability, array $input ) {
		$a = function_exists( 'wp_get_ability' ) ? wp_get_ability( $ability ) : null;
		if ( ! $a ) {
			throw new Refused( 'invalid_input', $ability . ' is not available' );
		}
		$r = $a->execute( $input );
		if ( is_wp_error( $r ) ) {
			throw new Refused( 'invalid_input', $r->get_error_message() );
		}
		return $r;
	}
}

final class WpChangeLog implements ChangeLog {
	public function add( array $c ): int {
		global $wpdb;
		$wpdb->insert( Tables::changes(), array( 'tool' => $c['tool'], 'record' => $c['record'], 'title' => mb_substr( (string) $c['title'], 0, 255 ), 'tenant' => $c['tenant'],
			'user_login' => $c['user'], 'at' => current_time( 'mysql' ), 'before_json' => wp_json_encode( $c['before'] ), 'after_json' => wp_json_encode( $c['after'] ) ) );
		return (int) $wpdb->insert_id;
	}
	public function recent( string $tenant, int $limit ): array {
		return ( new Tables() )->recent( $tenant, $limit );
	}
}

/** R-N1: the outbox row, then the alert leaf: the notice ledger picks the item up (wpcg-app notify.php). */
final class WpOutbox implements Outbox {
	private $alerts;
	public function __construct( array $alerts ) {
		$this->alerts = $alerts;
	}
	public function add( string $event, string $tenant, string $item_type, int $item_id ): void {
		global $wpdb;
		$alert = Rules::alert_for( $event, $tenant, $this->alerts[ $tenant ] ?? array() );
		$wpdb->insert( Tables::outbox(), array( 'event' => $event, 'tenant' => $tenant, 'item_type' => $item_type, 'item_id' => $item_id,
			'alert' => (string) $alert, 'at' => current_time( 'mysql' ), 'status' => 'new' ) );
		$row = (int) $wpdb->insert_id;
		do_action( 'fx_community_event', $event, $tenant, $item_type, $item_id, $alert );
		// The outbox row says what the leaf did, read back from the ledger, not assumed (AC-N1).
		$status = 'no_alert';
		if ( $alert && function_exists( 'wpcg_notice_table' ) ) {
			$n      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . wpcg_notice_table() . ' WHERE item_id = %d AND kind = %s', $item_id, $alert ) ); // phpcs:ignore
			$status = $n ? 'in_ledger' : 'not_in_ledger';
		}
		$wpdb->update( Tables::outbox(), array( 'status' => $status ), array( 'id' => $row ) );
	}
}
