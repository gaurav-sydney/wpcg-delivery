<?php
/**
 * One person's details in offers, through WordPress's own Tools > Export Personal Data and Erase Personal Data (AC-K7, #83).
 * Found by the email address an offer came with. An offer the committee is still working on, or a class still to come on the
 * website, is kept and named, so it is dropped or taken off first. Finished offers are erased by themselves after
 * privacy.keep_months; at 0 nothing is (#86, Gaurav's to decide).
 */

defined( 'ABSPATH' ) || exit;

/** Offers that came with this address: array( item, offer row ) each. */
function wpcg_offer_held_of( $email ) {
	global $wpdb;
	$email = strtolower( trim( (string) $email ) );
	if ( ! is_email( $email ) || WPCG_OFFER_DB !== get_option( 'wpcg_offer_db' ) ) {
		return array();
	}
	$like = '%' . $wpdb->esc_like( $email ) . '%';
	$out  = array();
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT item_id FROM ' . wpcg_appr_table( 'offers' ) . ' WHERE offered_by LIKE %s OR answers LIKE %s ORDER BY item_id', $like, $like ) ) as $id ) { // phpcs:ignore
		$item = wpcg_appr_get( $id );
		$o    = wpcg_offer_row( $id );
		if ( $item && $o && in_array( $email, array( strtolower( (string) ( $o['offered_by']['reply_to'] ?? '' ) ), strtolower( (string) ( $o['answers']['registration']['value']['to'] ?? '' ) ) ), true ) ) {
			$out[] = array( $item, $o );
		}
	}
	return $out;
}

add_filter( 'wp_privacy_personal_data_exporters', static function ( $all ) {
	$all['wpcg-offers'] = array(
		'exporter_friendly_name' => 'WPCG offers',
		'callback'               => static function ( $email ) {
			$data = array();
			foreach ( wpcg_offer_held_of( $email ) as list( $item, $o ) ) {
				$rows = array( 'Offer' => $item['title'], 'Received' => $item['created_at'], 'Name' => $o['offered_by']['name'] ?? '', 'Group' => $o['offered_by']['organisation'] ?? '', 'Email' => $o['offered_by']['reply_to'] ?? '', 'Phone' => $o['offered_by']['phone'] ?? '', 'How people register' => $o['answers']['registration']['value']['to'] ?? '', 'Wording' => $o['answers']['description']['value'] ?? $o['answers']['body']['value'] ?? '', 'Questions asked' => implode( ' ', $o['questions'] ) );
				$rows = array_filter( $rows, 'strlen' );
				$data[] = array( 'group_id' => 'wpcg-offers', 'group_label' => 'Offers to WPCG', 'item_id' => 'wpcg-offer-' . $item['id'], 'data' => array_map( static function ( $n, $v ) { return array( 'name' => $n, 'value' => $v ); }, array_keys( $rows ), array_values( $rows ) ) );
			}
			return array( 'data' => $data, 'done' => true );
		},
	);
	return $all;
} );

add_filter( 'wp_privacy_personal_data_erasers', static function ( $all ) {
	$all['wpcg-offers'] = array(
		'eraser_friendly_name' => 'WPCG offers',
		'callback'             => static function ( $email ) {
			$gone = false;
			$kept = array();
			foreach ( wpcg_offer_held_of( $email ) as list( $item, $o ) ) {
				if ( ! wpcg_offer_finished( $item ) ) {
					$kept[] = "\"{$item['title']}\" is still with the committee or on the website. Drop it or take it off first, then erase again.";
					continue;
				}
				wpcg_offer_erase( $item, $o, $email );
				$gone = true;
			}
			return array( 'items_removed' => $gone, 'items_retained' => (bool) $kept, 'messages' => $kept, 'done' => true );
		},
	);
	return $all;
} );

/** Nobody is working on it any more, and it isn't something still to come on the website. */
function wpcg_offer_finished( array $item ) {
	return ! in_array( $item['status'], array( 'needs_details', 'review' ), true ) && ( 'approved' !== $item['status'] || ( wpcg_offer_over( $item ) && 'event' === ( wpcg_appr_types()[ $item['type'] ]['publish'] ?? '' ) ) );
}

// Finished offers keep an organiser's details for privacy.keep_months, counted from the day itself or the decision (AC-C11).
add_action( 'wpcg_appr_hourly', static function () {
	$months = (int) wpcg_appr_config( 'privacy.keep_months' );
	if ( $months < 1 || WPCG_OFFER_DB !== get_option( 'wpcg_offer_db' ) ) {
		return;
	}
	global $wpdb;
	$i   = wpcg_appr_table( 'items' );
	$cut = gmdate( 'Y-m-d', strtotime( "-{$months} months", current_time( 'timestamp' ) ) );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT i.* FROM {$i} i JOIN " . wpcg_appr_table( 'offers' ) . " o ON o.item_id = i.id WHERE o.offered_by NOT IN ('[]','{}','') AND GREATEST(DATE(COALESCE(i.decided_at, i.created_at)), COALESCE(o.event_date, '2000-01-01')) < %s LIMIT 20", $cut ), ARRAY_A ) as $item ) { // phpcs:ignore
		$o = wpcg_offer_row( $item['id'] );
		if ( $o && wpcg_offer_finished( $item ) ) {
			wpcg_offer_erase( $item, $o, (string) ( $o['offered_by']['reply_to'] ?? '' ), "kept {$months} months" );
		}
	}
} );

/** Takes one person out of a finished offer: its answers, its row, and its page's words. The title, day and votes stay. */
function wpcg_offer_erase( array $item, array $o, $email, $why = 'on request' ) {
	global $wpdb;
	$id    = (int) $item['id'];
	$to    = (string) ( $o['answers']['registration']['value']['to'] ?? '' );
	$words = array_filter( array( $o['offered_by']['name'] ?? '', $o['offered_by']['phone'] ?? '', $o['offered_by']['reply_to'] ?? '', $to, $email ), 'strlen' );
	$joins = array_filter( array( wpcg_offer_join( $o['answers'], true ), wpcg_offer_join( $o['answers'] ) ), 'strlen' );
	$clean = static function ( $v ) use ( &$clean, $words, $joins ) {
		return is_array( $v ) ? array_map( $clean, $v ) : ( is_string( $v ) ? wpcg_offer_without( str_replace( $joins, '', $v ), $words ) : $v );
	};
	unset( $o['answers']['registration'] );
	$o['answers']    = $clean( $o['answers'] );
	$o['questions']  = array();
	$o['offered_by'] = array();
	$o['updates']    = array_map( static function ( $u ) { return array( 'subject' => '' ) + $u; }, $o['updates'] );
	foreach ( array( 'slots', 'spare' ) as $g ) {
		foreach ( $o['booking'][ $g ] ?? array() as $k => $s ) {
			$o['booking'][ $g ][ $k ]['ask']['provider_name'] = $clean( (string) ( $s['ask']['provider_name'] ?? '' ) );
		}
	}
	$title = $clean( $item['title'] ) ?: 'Offer';
	wpcg_offer_save( $id, $item['type'], $item['status'], $o );
	$wpdb->update( wpcg_appr_table( 'items' ), array( 'title' => $title, 'summary' => $clean( $item['summary'] ), 'fields' => wp_json_encode( $clean( (array) json_decode( (string) $item['fields'], true ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ), array( 'id' => $id ) );
	$post = get_post( wpcg_offer_own_page( $item ) );
	if ( $post ) {
		kses_remove_filters();
		$text = preg_replace( '#<p><strong>Run by:</strong>\s*</p>|<p>\s*</p>#', '', $clean( str_replace( array_map( 'esc_html', $joins ), '', $post->post_content ) ) );
		wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_title' => $clean( $post->post_title ), 'post_content' => $text ) ) );
		foreach ( wp_get_post_revisions( $post->ID ) as $r ) {
			wp_delete_post_revision( $r->ID );
		}
		kses_init();
	}
	wpcg_appr_log( $id, 'erased', 'personal details, ' . $why );
}
