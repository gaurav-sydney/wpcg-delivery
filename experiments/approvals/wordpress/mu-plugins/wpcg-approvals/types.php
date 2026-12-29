<?php
/**
 * The submission types: their questions, who may send them and what "approved" does. WPCG-only content: the factory
 * engine (core.php) knows nothing about events or deals. Categories follow the Roles & Access sheet's Roles tab
 * (Events, Local Guide, Deals, Classes, Guest Post).
 */

defined( 'ABSPATH' ) || exit;

/**
 * Field kinds: text, textarea, datetime, date, url, email, select (with options), file (image or document).
 * 'who': members = paid members; committee = committee members only.
 */
function wpcg_appr_types() {
	$publish_on = array( 'key' => 'publish_on', 'label' => 'Publish on (optional)', 'kind' => 'date', 'hint' => 'Leave empty to publish as soon as it is approved.' );
	$types      = array(
		'whats_on'   => array(
			'label'   => "What's On event",
			'blurb'   => 'A community event for the events calendar.',
			'who'     => 'members',
			'publish' => 'event',
			'event_cat' => 'Community',
			'fields'  => array(
				array( 'key' => 'title', 'label' => 'Event name', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'start', 'label' => 'Starts', 'kind' => 'datetime', 'required' => true ),
				array( 'key' => 'end', 'label' => 'Ends', 'kind' => 'datetime', 'required' => true ),
				array( 'key' => 'venue', 'label' => 'Where', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'description', 'label' => 'What happens', 'kind' => 'textarea', 'required' => true ),
				array( 'key' => 'organiser', 'label' => 'Organised by', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'link', 'label' => 'Booking or info link (optional)', 'kind' => 'url' ),
				array( 'key' => 'file', 'label' => 'Poster (optional)', 'kind' => 'file' ),
			),
		),
		'class'      => array(
			'label'   => 'Class or workshop',
			'blurb'   => 'A regular class or a one-off workshop.',
			'who'     => 'members',
			'publish' => 'event',
			'event_cat' => 'Class',
			'fields'  => array(
				array( 'key' => 'title', 'label' => 'Class name', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'start', 'label' => 'First session starts', 'kind' => 'datetime', 'required' => true ),
				array( 'key' => 'end', 'label' => 'First session ends', 'kind' => 'datetime', 'required' => true ),
				array( 'key' => 'venue', 'label' => 'Where', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'description', 'label' => 'About the class', 'kind' => 'textarea', 'required' => true ),
				array( 'key' => 'organiser', 'label' => 'Run by', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'places', 'label' => 'How many places', 'kind' => 'number', 'required' => true ),
				array( 'key' => 'cost', 'label' => 'Cost (optional)', 'kind' => 'text' ),
				array( 'key' => 'link', 'label' => 'Your own booking link (optional)', 'kind' => 'url' ),
				array( 'key' => 'file', 'label' => 'Picture (optional)', 'kind' => 'file' ),
			),
		),
		'guest_post' => array(
			'label'   => 'Guest post',
			'blurb'   => 'An article for the community news.',
			'who'     => 'members',
			'publish' => 'post',
			'category' => 'Guest Post',
			'fields'  => array(
				array( 'key' => 'title', 'label' => 'Headline', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'body', 'label' => 'Article', 'kind' => 'textarea', 'required' => true, 'rows' => 10 ),
				array( 'key' => 'author_line', 'label' => 'About the author (one line)', 'kind' => 'text' ),
				array( 'key' => 'file', 'label' => 'Picture (optional)', 'kind' => 'file' ),
				$publish_on,
			),
		),
		'listing'    => array(
			'label'   => 'Business listing',
			'blurb'   => 'Your business in the Local Guide.',
			'who'     => 'members',
			'publish' => 'listing',
			'fields'  => array(
				array( 'key' => 'title', 'label' => 'Business name', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'category', 'label' => 'What kind of business', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'description', 'label' => 'About the business', 'kind' => 'textarea', 'required' => true ),
				array( 'key' => 'address', 'label' => 'Address or area', 'kind' => 'text' ),
				array( 'key' => 'website', 'label' => 'Website (optional)', 'kind' => 'url' ),
				array( 'key' => 'phone', 'label' => 'Business phone (optional)', 'kind' => 'text' ),
				array( 'key' => 'file', 'label' => 'Logo or photo (optional)', 'kind' => 'file' ),
			),
		),
		'deal'       => array(
			'label'   => 'Member deal',
			'blurb'   => 'An offer for WPCG members.',
			'who'     => 'members',
			'publish' => 'offer',
			'fields'  => array(
				array( 'key' => 'business', 'label' => 'Business name', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'title', 'label' => 'Offer', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'discount', 'label' => 'Discount in a few words (e.g. 10% off)', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'details', 'label' => 'Details and conditions', 'kind' => 'textarea', 'required' => true ),
				array( 'key' => 'claim', 'label' => 'How members claim it', 'kind' => 'textarea', 'required' => true ),
				array( 'key' => 'starts', 'label' => 'Starts', 'kind' => 'date', 'required' => true ),
				array( 'key' => 'ends', 'label' => 'Ends', 'kind' => 'date', 'required' => true ),
				array( 'key' => 'website', 'label' => 'Website (optional)', 'kind' => 'url' ),
				array( 'key' => 'file', 'label' => 'Logo or picture (optional)', 'kind' => 'file' ),
			),
		),
		'eoi'        => array(
			'label'   => 'Volunteer role (EOI)',
			'blurb'   => 'Offer to help as a contributor.',
			'who'     => 'members',
			'publish' => 'role',
			'fields'  => array(
				array(
					'key'      => 'role',
					'label'    => 'Role',
					'kind'     => 'select',
					'required' => true,
					'options'  => array( 'Events Contributor', 'Guest Author', 'Business Deal Contributor', 'Class Provider', 'Social Media Contributor' ),
				),
				array( 'key' => 'title', 'label' => 'Your name as it should appear', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'why', 'label' => 'Why you would like to help', 'kind' => 'textarea', 'required' => true ),
				array( 'key' => 'experience', 'label' => 'Anything relevant you have done (optional)', 'kind' => 'textarea' ),
				// Whose offer it is, when somebody else sends it (AC-A19). Not on a member's own form (AC-A20).
				array( 'key' => 'for_email', 'label' => "The volunteer's email, if it isn't you (optional)", 'kind' => 'email', 'for_others' => true, 'hint' => 'The role goes to the account with this email. Leave it empty when you offer to help yourself.' ),
			),
		),
		'proposal'   => array(
			'label'   => 'Committee proposal',
			'blurb'   => 'A motion for the committee to decide (committee members only).',
			'who'     => 'committee',
			'publish' => 'none',
			'fields'  => array(
				array( 'key' => 'title', 'label' => 'Proposal', 'kind' => 'text', 'required' => true ),
				array( 'key' => 'motion', 'label' => 'What the committee is asked to agree', 'kind' => 'textarea', 'required' => true ),
				array( 'key' => 'cost', 'label' => 'Cost to WPCG (optional)', 'kind' => 'text' ),
			),
		),
	);
	return apply_filters( 'wpcg_appr_types', $types );
}

/** Roles tab: what an approved EOI gives (WordPress role and category). */
function wpcg_appr_eoi_roles() {
	return array(
		'Events Contributor'        => array( 'role' => 'contributor', 'category' => 'Events' ),
		'Guest Author'              => array( 'role' => 'contributor', 'category' => 'Guest Post' ),
		'Business Deal Contributor' => array( 'role' => 'contributor', 'category' => 'Deals' ),
		'Class Provider'            => array( 'role' => 'contributor', 'category' => 'Classes' ),
		'Social Media Contributor'  => array( 'role' => '', 'category' => '' ),
	);
}

/**
 * Whose account an approved volunteer offer is about: the one with the volunteer's email when somebody else sent it, or
 * null when there is none; otherwise the sender's own (AC-A19, AC-A20). Whatever gives or takes back the role asks here.
 */
function wpcg_appr_role_account( array $item ) {
	$f   = json_decode( (string) $item['fields'], true ) ?: array();
	$for = (string) ( $f['for_email'] ?? '' );
	return ( '' !== $for ? get_user_by( 'email', $for ) : get_user_by( 'id', (int) $item['submitter_id'] ) ) ?: null;
}

/** Cleans the answers for a type. Returns array( $clean, $errors ). Files are handled separately. */
function wpcg_appr_clean_fields( $type, array $in ) {
	$def    = wpcg_appr_types()[ $type ] ?? null;
	$clean  = array();
	$errors = array();
	if ( ! $def ) {
		return array( array(), array( 'type' => 'Unknown submission type.' ) );
	}
	foreach ( $def['fields'] as $f ) {
		if ( 'file' === $f['kind'] ) {
			continue;
		}
		$v = isset( $in[ $f['key'] ] ) ? (string) $in[ $f['key'] ] : '';
		switch ( $f['kind'] ) {
			case 'textarea':
				$v = sanitize_textarea_field( $v );
				$v = mb_substr( $v, 0, 'body' === $f['key'] ? 12000 : 3000 );
				break;
			case 'url':
				$v = '' === trim( $v ) ? '' : esc_url_raw( trim( $v ), array( 'http', 'https' ) );
				if ( '' !== trim( (string) ( $in[ $f['key'] ] ?? '' ) ) && '' === $v ) {
					$errors[ $f['key'] ] = 'That is not a web address.';
				}
				break;
			case 'email':
				$v = trim( $v );
				if ( '' !== $v && ! is_email( $v ) ) {
					$errors[ $f['key'] ] = 'That is not an email address.';
				}
				$v = is_email( $v ) ? sanitize_email( $v ) : '';
				break;
			case 'date':
				$v = preg_match( '/^\d{4}-\d{2}-\d{2}$/', trim( $v ) ) ? trim( $v ) : ( '' === trim( $v ) ? '' : '!' );
				if ( '!' === $v ) {
					$errors[ $f['key'] ] = 'Use a date like 2027-01-31.';
					$v                   = '';
				}
				break;
			case 'datetime':
				$v = trim( str_replace( ' ', 'T', $v ) );
				$v = preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', substr( $v, 0, 16 ) ) ? substr( $v, 0, 16 ) : ( '' === $v ? '' : '!' );
				if ( '!' === $v ) {
					$errors[ $f['key'] ] = 'Use a date and time.';
					$v                   = '';
				}
				break;
			case 'number':
				$v = preg_match( '/^\d{1,3}$/', trim( $v ) ) && (int) $v > 0 ? (string) (int) $v : '';
				break;
			case 'select':
				$v = in_array( $v, $f['options'], true ) ? $v : '';
				break;
			default:
				$v = mb_substr( sanitize_text_field( $v ), 0, 200 );
		}
		if ( ! empty( $f['required'] ) && '' === $v && empty( $errors[ $f['key'] ] ) ) {
			$errors[ $f['key'] ] = 'Needed.';
		}
		$clean[ $f['key'] ] = $v;
	}
	foreach ( array( array( 'start', 'end' ), array( 'starts', 'ends' ) ) as $pair ) {
		if ( ! empty( $clean[ $pair[0] ] ) && ! empty( $clean[ $pair[1] ] ) && strcmp( $clean[ $pair[1] ], $clean[ $pair[0] ] ) < 0 ) {
			$errors[ $pair[1] ] = 'Ends before it starts.';
		}
	}
	return array( $clean, $errors );
}

/** One line that says what the item is, for lists, mails and pushes. */
function wpcg_appr_summary( $type, array $f ) {
	switch ( $type ) {
		case 'whats_on':
		case 'class':
			return trim( wpcg_appr_when( $f['start'] ?? '' ) . ' · ' . ( $f['venue'] ?? '' ), ' ·' );
		case 'deal':
			return trim( ( $f['business'] ?? '' ) . ' · ' . ( $f['discount'] ?? '' ), ' ·' );
		case 'listing':
			return (string) ( $f['category'] ?? '' );
		case 'eoi':
			return (string) ( $f['role'] ?? '' );
		case 'guest_post':
			return wp_trim_words( (string) ( $f['body'] ?? '' ), 14 );
		case 'proposal':
			return wp_trim_words( (string) ( $f['motion'] ?? '' ), 14 );
	}
	return '';
}

function wpcg_appr_when( $local ) {
	if ( ! $local ) {
		return '';
	}
	$d = date_create_immutable( str_replace( 'T', ' ', $local ), wp_timezone() );
	return $d ? $d->format( 'D j M, g:i a' ) : '';
}

/* ---------- What "approved" does, per type. Draft posts are made at submit (status pending). ---------- */

function wpcg_appr_term_id( $taxonomy, $name ) {
	$t = get_term_by( 'name', $name, $taxonomy );
	return $t ? (int) $t->term_id : 0;
}

/** Makes the draft post for a publishing type, in WordPress "Pending review". Returns the post id or 0. $into: a post to use again. */
function wpcg_appr_make_draft( array $item, array $f, $file_id, $into = 0 ) {
	$type   = $item['type'];
	$def    = wpcg_appr_types()[ $type ];
	$test   = ! empty( $item['is_test'] );
	$title  = ( $test ? '[TEST] ' : '' ) . ( $f['title'] ?? $def['label'] );
	$author = (int) $item['submitter_id'];
	$post   = null;
	switch ( $def['publish'] ) {
		case 'event':
			$content = wpautop( esc_html( $f['description'] ?? '' ) );
			if ( ! empty( $f['cost'] ) ) {
				$content .= '<p><strong>Cost:</strong> ' . esc_html( $f['cost'] ) . '</p>';
			}
			if ( ! empty( $f['organiser'] ) ) {
				$content .= '<p><strong>Run by:</strong> ' . esc_html( $f['organiser'] ) . '</p>';
			}
			$post = array( 'post_type' => 'tribe_events', 'post_title' => $title, 'post_content' => $content );
			break;
		case 'post':
			$body = wpautop( esc_html( $f['body'] ?? '' ) );
			if ( ! empty( $f['author_line'] ) ) {
				$body .= '<p><em>' . esc_html( $f['author_line'] ) . '</em></p>';
			}
			$cat  = wpcg_appr_term_id( 'category', $def['category'] );
			$post = array( 'post_type' => 'post', 'post_title' => $title, 'post_content' => $body, 'post_category' => $cat ? array( $cat ) : array() );
			break;
		case 'listing':
			$body = wpautop( esc_html( $f['description'] ?? '' ) );
			$post = array( 'post_type' => defined( 'ATBDP_POST_TYPE' ) ? ATBDP_POST_TYPE : 'at_biz_dir', 'post_title' => $title, 'post_content' => $body );
			break;
		case 'offer':
			$post = array( 'post_type' => 'wpcg_partner_offer', 'post_title' => ( $test ? '[TEST] ' : '' ) . ( $f['business'] ?? '' ) . ': ' . ( $f['title'] ?? '' ), 'post_content' => wpautop( esc_html( $f['details'] ?? '' ) ) );
			break;
		default:
			return 0;
	}
	$post['post_status'] = 'pending';
	$post['post_author'] = $author;
	$id                  = $into ? wp_update_post( wp_slash( array( 'ID' => $into ) + $post ), true ) : wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	update_post_meta( $id, '_wpcg_appr_item', (int) $item['id'] );
	if ( $test ) {
		update_post_meta( $id, '_wpcg_appr_test', 1 );
	}
	if ( $file_id && wp_attachment_is_image( $file_id ) ) {
		set_post_thumbnail( $id, $file_id );
	}
	if ( 'event' === $def['publish'] ) {
		$tz    = wp_timezone_string();
		$start = str_replace( 'T', ' ', $f['start'] ) . ':00';
		$end   = str_replace( 'T', ' ', $f['end'] ) . ':00';
		update_post_meta( $id, '_EventStartDate', $start );
		update_post_meta( $id, '_EventEndDate', $end );
		update_post_meta( $id, '_EventTimezone', $tz );
		$utc = static function ( $local ) {
			$d = date_create_immutable( $local, wp_timezone() );
			return $d ? $d->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : $local;
		};
		update_post_meta( $id, '_EventStartDateUTC', $utc( $start ) );
		update_post_meta( $id, '_EventEndDateUTC', $utc( $end ) );
		update_post_meta( $id, '_EventDuration', max( 0, strtotime( $end ) - strtotime( $start ) ) );
		if ( ! empty( $f['link'] ) ) {
			update_post_meta( $id, '_EventURL', $f['link'] );
		} elseif ( $into ) {
			delete_post_meta( $id, '_EventURL' );
		}
		if ( ! empty( $f['cost'] ) ) {
			update_post_meta( $id, '_EventCost', $f['cost'] );
		}
		update_post_meta( $id, '_wpcg_appr_venue_text', $f['venue'] ?? '' );
		$cat = wpcg_appr_term_id( 'tribe_events_cat', $def['event_cat'] ?? '' );
		if ( $cat ) {
			wp_set_object_terms( $id, array( $cat ), 'tribe_events_cat' );
		}
		// The events calendar keeps its own lookup table; ask it to refresh this event when it can.
		if ( function_exists( 'tribe' ) ) {
			do_action( 'tribe_events_update_meta', $id, array(), get_post( $id ) );
		}
	}
	if ( 'listing' === $def['publish'] ) {
		update_post_meta( $id, '_never_expire', 1 );
		update_post_meta( $id, '_featured', 0 );
		$dir = (int) get_option( 'atbdp_default_directory', 0 );
		if ( ! $dir ) {
			$terms = get_terms( array( 'taxonomy' => 'atbdp_listing_types', 'hide_empty' => false, 'number' => 1 ) );
			$dir   = ( ! is_wp_error( $terms ) && $terms ) ? (int) $terms[0]->term_id : 0;
		}
		if ( $dir ) {
			update_post_meta( $id, '_directory_type', $dir );
			wp_set_object_terms( $id, array( $dir ), 'atbdp_listing_types' );
		}
		foreach ( array( 'address' => '_address', 'website' => '_website', 'phone' => '_phone' ) as $k => $meta ) {
			if ( ! empty( $f[ $k ] ) ) {
				update_post_meta( $id, $meta, $f[ $k ] );
			}
		}
		if ( $file_id ) {
			update_post_meta( $id, '_listing_prv_img', $file_id );
		}
		update_post_meta( $id, '_wpcg_appr_category_text', $f['category'] ?? '' );
	}
	if ( 'offer' === $def['publish'] ) {
		$map = array(
			'business' => '_wpcg_cpo_business_name',
			'title'    => '_wpcg_cpo_offer_title',
			'discount' => '_wpcg_cpo_discount_label',
			'details'  => '_wpcg_cpo_offer_details',
			'claim'    => '_wpcg_cpo_claim_instructions',
			'starts'   => '_wpcg_cpo_start_date',
			'ends'     => '_wpcg_cpo_end_date',
			'website'  => '_wpcg_cpo_offer_url',
		);
		foreach ( $map as $k => $meta ) {
			if ( isset( $f[ $k ] ) && '' !== $f[ $k ] ) {
				update_post_meta( $id, $meta, $f[ $k ] );
			}
		}
		update_post_meta( $id, '_wpcg_cpo_source_submission', 'wpcg-approvals #' . (int) $item['id'] );
		update_post_meta( $id, '_wpcg_cpo_publish_permission', 'yes' );
		if ( $file_id ) {
			update_post_meta( $id, '_wpcg_cpo_logo_url', wp_get_attachment_url( $file_id ) );
		}
	}
	return (int) $id;
}

/**
 * The Events Calendar finds an event's page through its own tables, which it fills when a request ends well. Fill them
 * now, so the page is there the moment the committee is told it is live (without it the address answers 404).
 */
/**
 * Where the 'announce' door is closed, the app must not alert residents' phones about this event: its rows in the app's
 * notice list are written first, as cancelled, so the app's own 15-minute sync finds them there and sends nothing (AC-L2).
 */
function wpcg_appr_hush( $post_id, $force = false ) {
	if ( ( ! $force && wpcg_appr_door( 'announce' ) ) || 'tribe_events' !== get_post_type( $post_id ) || ! function_exists( 'wpcg_notice_event_rows' ) || ! function_exists( 'wpcg_notice_add' ) ) {
		return 0;
	}
	wpcg_notice_install();
	$e = wpcg_notice_event( $post_id );
	$n = wpcg_notice_add( array( 'notice_key' => 'event_new:' . (int) $post_id, 'kind' => 'event_new', 'item_id' => (int) $post_id, 'title' => 'New event: ' . $e['title'], 'message' => 'Not announced: trial', 'link' => $e['url'], 'send_at' => current_time( 'mysql' ) ), 'cancelled' );
	foreach ( wpcg_notice_event_rows( $e ) as $row ) {
		$n += wpcg_notice_add( $row, 'cancelled' );
	}
	return $n;
}

function wpcg_appr_sync_event( $post_id ) {
	$updates = '\TEC\Events\Custom_Tables\V1\Updates\Events';
	if ( 'tribe_events' !== get_post_type( $post_id ) || ! function_exists( 'tribe' ) || ! class_exists( $updates ) ) {
		return;
	}
	try {
		tribe( $updates )->update( $post_id );
	} catch ( \Throwable $e ) {
		wpcg_appr_log( 0, 'event-sync', 'post ' . $post_id . ': ' . $e->getMessage(), 0 );
	}
}

/**
 * Runs "approved" for an item. Publishing types publish their draft now, or on the date asked for (WordPress
 * schedules it). EOI records the role to give; on a test item it gives nothing. Proposal records the decision.
 * Returns a line for the log.
 */
function wpcg_appr_on_approve( array $item ) {
	$def = wpcg_appr_types()[ $item['type'] ] ?? null;
	$f   = json_decode( (string) $item['fields'], true ) ?: array();
	if ( ! $def ) {
		return 'unknown type';
	}
	// A type added by another plugin can publish its own way (event photos to the gallery): it returns the log line.
	$own = apply_filters( 'wpcg_appr_publish_' . $def['publish'], null, $item, $f );
	if ( null !== $own ) {
		return (string) $own;
	}
	if ( 'role' === $def['publish'] ) {
		$map = wpcg_appr_eoi_roles()[ $f['role'] ?? '' ] ?? null;
		if ( ! empty( $item['is_test'] ) ) {
			return 'test item: would give role ' . ( $map['role'] ?: 'none (Drive folder only)' ) . ' / ' . ( $map['category'] ?: '-' ) . '; nothing changed';
		}
		if ( $map && $map['role'] ) {
			$u = wpcg_appr_role_account( $item );
			if ( ! $u ) {
				return 'no role given: the volunteer has no account here yet';
			}
			if ( $u && ! user_can( $u, 'edit_posts' ) ) {
				$u->add_role( $map['role'] );
				$GLOBALS['wpdb']->update( wpcg_appr_table( 'items' ), array( 'gave' => $map['role'] ), array( 'id' => (int) $item['id'] ) );   // so undo takes back this one and no other
			} else {
				return 'no role given: they can write here already';
			}
			return 'gave role ' . $map['role'];
		}
		return 'no WordPress role for this volunteer role (Drive folder is shared by Muse)';
	}
	if ( 'none' === $def['publish'] || ! $item['post_id'] ) {
		return 'decision recorded';
	}
	$post_id = (int) $item['post_id'];
	wpcg_appr_hush( $post_id );
	$when    = $f['publish_on'] ?? '';
	if ( $when && strtotime( $when . ' 08:00:00' ) > current_time( 'timestamp' ) ) {
		$local = $when . ' 08:00:00';
		wp_update_post( array( 'ID' => $post_id, 'post_status' => 'future', 'post_date' => $local, 'post_date_gmt' => get_gmt_from_date( $local ), 'edit_date' => true ) );
		return 'scheduled for ' . $local;
	}
	wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
	wpcg_appr_sync_event( $post_id );
	return 'published post ' . $post_id;
}

/** Runs "rejected": the draft goes back to draft (kept for the record, never published). */
function wpcg_appr_on_reject( array $item ) {
	$def = wpcg_appr_types()[ $item['type'] ] ?? array( 'publish' => 'none' );
	$own = apply_filters( 'wpcg_appr_reject_' . $def['publish'], null, $item );
	if ( null !== $own ) {
		return (string) $own;
	}
	if ( $item['post_id'] ) {
		wp_update_post( array( 'ID' => (int) $item['post_id'], 'post_status' => 'draft' ) );
		return 'draft kept, not published';
	}
	return 'decision recorded';
}
