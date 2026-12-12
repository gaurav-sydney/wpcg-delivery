<?php
/**
 * Plugin Name: FX Wrapper — WPCG
 * Description: Bounded fx/v1 agent endpoints for staging-only WPCG operations.
 * Version: 0.2.0
 */

defined( 'ABSPATH' ) || exit;

add_action(
    'rest_api_init',
    static function () {
        register_rest_route(
            'fx/v1',
            '/listing/update',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'permission_callback' => static function () {
                    return current_user_can( 'edit_at_biz_dirs' ) && current_user_can( 'publish_at_biz_dirs' );
                },
                'args'                => array(
                    'slug'        => array( 'required' => true, 'sanitize_callback' => 'sanitize_title' ),
                    'address'     => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
                    'description' => array( 'required' => true, 'sanitize_callback' => 'sanitize_textarea_field' ),
                ),
                'callback'            => static function ( WP_REST_Request $request ) {
                    $slug = sanitize_title( $request->get_param( 'slug' ) );
                    $post = get_page_by_path( $slug, OBJECT, 'at_biz_dir' );
                    if ( ! $post ) {
                        return new WP_Error( 'fx_listing_not_found', 'Directorist listing not found on staging.', array( 'status' => 404 ) );
                    }

                    $before = array(
                        'address'     => (string) get_post_meta( $post->ID, '_address', true ),
                        'description' => (string) get_post_meta( $post->ID, '_custom-textarea', true ),
                        'phone'       => (string) get_post_meta( $post->ID, '_phone', true ),
                        'website'     => (string) get_post_meta( $post->ID, '_website', true ),
                        'status'      => (string) get_post_status( $post->ID ),
                    );

                    update_post_meta( $post->ID, '_address', sanitize_text_field( $request->get_param( 'address' ) ) );
                    update_post_meta( $post->ID, '_custom-textarea', sanitize_textarea_field( $request->get_param( 'description' ) ) );
                    update_post_meta( $post->ID, 'fx_source', 'wpcg-agentification' );
                    if ( 'publish' !== get_post_status( $post->ID ) ) {
                        wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'publish' ) );
                    }

                    $after = array(
                        'address'     => (string) get_post_meta( $post->ID, '_address', true ),
                        'description' => (string) get_post_meta( $post->ID, '_custom-textarea', true ),
                        'phone'       => (string) get_post_meta( $post->ID, '_phone', true ),
                        'website'     => (string) get_post_meta( $post->ID, '_website', true ),
                        'status'      => (string) get_post_status( $post->ID ),
                        'fx_source'   => (string) get_post_meta( $post->ID, 'fx_source', true ),
                    );

                    return new WP_REST_Response( array( 'id' => (int) $post->ID, 'before' => $before, 'after' => $after ), 200 );
                },
            )
        );

        register_rest_route(
            'fx/v1',
            '/event/create',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'permission_callback' => static function () {
                    return current_user_can( 'edit_tribe_events' ) && current_user_can( 'publish_tribe_events' );
                },
                'args'                => array(
                    'title'      => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
                    'source_url' => array( 'required' => false, 'sanitize_callback' => 'esc_url_raw' ),
                ),
                'callback'            => static function ( WP_REST_Request $request ) {
                    if ( ! function_exists( 'tribe_create_event' ) ) {
                        return new WP_Error( 'fx_tec_unavailable', 'The Events Calendar creation API is unavailable.', array( 'status' => 503 ) );
                    }

                    $title      = sanitize_text_field( $request->get_param( 'title' ) );
                    $source_url = esc_url_raw( $request->get_param( 'source_url' ) );
                    $fx_source  = sanitize_key( $request->get_param( 'fx_source' ) );
                    if ( 'wpsc' === $fx_source ) {
                        $source_key = 'm4-grand-final';
                        $existing   = get_posts(
                            array(
                                'post_type'      => 'tribe_events',
                                'post_status'    => 'any',
                                'posts_per_page' => 1,
                                'meta_query'     => array(
                                    array( 'key' => 'fx_source_key', 'value' => $source_key ),
                                ),
                            )
                        );
                        if ( $existing ) {
                            return new WP_REST_Response(
                                array(
                                    'id'         => (int) $existing[0]->ID,
                                    'created'    => false,
                                    'status'     => get_post_status( $existing[0]->ID ),
                                    'url'        => get_permalink( $existing[0]->ID ),
                                    'fx_source'  => (string) get_post_meta( $existing[0]->ID, 'fx_source', true ),
                                    'start'      => (string) get_post_meta( $existing[0]->ID, 'fx_start', true ),
                                    'venue'      => (string) get_post_meta( $existing[0]->ID, 'fx_venue', true ),
                                ),
                                200
                            );
                        }
                        $description = wp_kses_post( (string) $request->get_param( 'description' ) );
                        $venue_label = sanitize_text_field( $request->get_param( 'venue' ) );
                        $venue_posts = get_posts(
                            array(
                                'post_type'      => 'tribe_venue',
                                'post_status'    => 'any',
                                'posts_per_page' => 1,
                                'title'          => $venue_label,
                            )
                        );
                        $venue_id = $venue_posts ? (int) $venue_posts[0]->ID : tribe_create_venue(
                            array(
                                'Venue'    => $venue_label,
                                'City'     => $venue_label,
                                'Province' => 'NSW',
                                'Country'  => 'Australia',
                            )
                        );
                        if ( is_wp_error( $venue_id ) || ! $venue_id ) {
                            return new WP_Error( 'fx_m4_venue_failed', 'The WPCG venue could not be created.', array( 'status' => 500 ) );
                        }
                        $event_id = tribe_create_event(
                            array(
                                'post_title'       => $title,
                                'post_content'     => $description,
                                'post_status'      => 'pending',
                                'EventStartDate'   => '',
                                'EventEndDate'     => '',
                                'EventTimezone'    => 'Australia/Sydney',
                                'EventShowMap'     => true,
                                'EventShowMapLink' => true,
                                'venue'            => array( 'VenueID' => $venue_id ),
                            )
                        );
                        if ( ! $event_id ) {
                            return new WP_Error( 'fx_m4_event_failed', 'The pending WPCG event could not be created.', array( 'status' => 500 ) );
                        }
                        update_post_meta( $event_id, 'fx_source', 'wpsc' );
                        update_post_meta( $event_id, 'fx_source_key', $source_key );
                        update_post_meta( $event_id, 'fx_start', 'TBD' );
                        update_post_meta( $event_id, 'fx_venue', $venue_label );
                        update_post_meta( $event_id, 'fx_status', 'pending' );
                        return new WP_REST_Response(
                            array(
                                'id'        => (int) $event_id,
                                'created'   => true,
                                'status'    => get_post_status( $event_id ),
                                'url'       => get_permalink( $event_id ),
                                'fx_source' => 'wpsc',
                                'start'     => 'TBD',
                                'venue'     => $venue_label,
                            ),
                            201
                        );
                    }
                    $existing = get_posts(
                        array(
                            'post_type'      => 'tribe_events',
                            'post_status'    => 'any',
                            'posts_per_page' => 1,
                            'meta_query'     => array(
                                array(
                                    'key'   => 'fx_source_url',
                                    'value' => $source_url,
                                ),
                            ),
                        )
                    );
                    $description = 'Get ready for a magical evening of festive fun as Marina Square’s Christmas Carols in the Park returns on Saturday, 5 December 2026! Bring the whole family along for an unforgettable celebration filled with live entertainment, Christmas carols, amusement rides, games, delicious food trucks and face painting. Little ones will be delighted by special appearances from Pinkfong & Baby Shark, along with festive meet-and-greets with Rudolph and other Christmas characters. Enjoy performances from local schools, Jumpin’ Kids, Rudolph’s Birthday Show and the Swings. As the evening draws to a close, gather with family and friends for a spectacular fireworks finale.';

                    $venue_posts = get_posts(
                        array(
                            'post_type'      => 'tribe_venue',
                            'post_status'    => 'any',
                            'posts_per_page' => 1,
                            'title'          => 'Marina Square Town Centre Park',
                        )
                    );
                    $venue_id = $venue_posts ? (int) $venue_posts[0]->ID : tribe_create_venue(
                        array(
                            'Venue'      => 'Marina Square Town Centre Park',
                            'Address'    => '5 Footbridge Boulevard',
                            'City'       => 'Wentworth Point',
                            'Province'   => 'NSW',
                            'Zip'        => '2127',
                            'Country'    => 'Australia',
                        )
                    );

                    $event_args = array(
                        'post_title'       => $title,
                        'post_content'     => $description,
                        'post_status'      => 'publish',
                        'EventStartDate'   => '2026-12-05',
                        'EventEndDate'     => '2026-12-05',
                        'EventStartTime'   => '16:30:00',
                        'EventEndTime'     => '21:00:00',
                        'EventTimezone'    => 'Australia/Sydney',
                        'EventShowMap'     => true,
                        'EventShowMapLink' => true,
                        'EventCost'        => '$2 gold coin donation per person',
                        'EventURL'         => $source_url,
                        'venue'            => array( 'VenueID' => $venue_id ),
                    );

                    if ( $existing ) {
                        $event_id = tribe_update_event( (int) $existing[0]->ID, $event_args );
                        if ( ! $event_id ) {
                            return new WP_Error( 'fx_event_repair_failed', 'Existing staging event could not be repaired.', array( 'status' => 500 ) );
                        }
                        $created = false;
                    } else {
                        $event_id = tribe_create_event( $event_args );
                        $created   = true;
                    }

                    if ( ! $event_id ) {
                        return new WP_Error( 'fx_event_create_failed', 'Events Calendar rejected the event creation request.', array( 'status' => 500 ) );
                    }

                    update_post_meta( $event_id, 'fx_source', 'wpcg-agentification' );
                    update_post_meta( $event_id, 'fx_source_url', $source_url );

                    require_once ABSPATH . 'wp-admin/includes/file.php';
                    require_once ABSPATH . 'wp-admin/includes/media.php';
                    require_once ABSPATH . 'wp-admin/includes/image.php';
                    $image_id = (int) get_post_thumbnail_id( $event_id );
                    if ( ! $image_id ) {
                        $poster_url = 'https://marinasquare.com.au/wp-content/uploads/2026/11/Navy-and-Gold-Christmas-Carols-Poster-1.png';
                        $image_id   = media_sideload_image( $poster_url, $event_id, $title . ' poster', 'id' );
                        if ( ! is_wp_error( $image_id ) && $image_id ) {
                            set_post_thumbnail( $event_id, $image_id );
                        }
                    }

                    return new WP_REST_Response(
                        array(
                            'id'          => (int) $event_id,
                            'created'     => $created,
                            'status'      => get_post_status( $event_id ),
                            'url'         => get_permalink( $event_id ),
                            'source_url'  => $source_url,
                            'poster_id'   => is_wp_error( $image_id ) ? 0 : (int) $image_id,
                            'poster_error' => is_wp_error( $image_id ) ? $image_id->get_error_message() : '',
                        ),
                        201
                    );
                },
            )
        );
        register_rest_route(
            'fx/v1',
            '/event/(?P<id>\\d+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'permission_callback' => static function () {
                    return current_user_can( 'edit_tribe_events' );
                },
                'callback'            => static function ( WP_REST_Request $request ) {
                    $id    = absint( $request['id'] );
                    $event = get_post( $id );
                    if ( ! $event || 'tribe_events' !== $event->post_type ) {
                        return new WP_Error( 'fx_event_not_found', 'WPCG event not found.', array( 'status' => 404 ) );
                    }
                    return new WP_REST_Response(
                        array(
                            'id'          => $id,
                            'title'       => get_the_title( $id ),
                            'status'      => get_post_status( $id ),
                            'url'         => get_permalink( $id ),
                            'fx_source'   => (string) get_post_meta( $id, 'fx_source', true ),
                            'fx_source_key' => (string) get_post_meta( $id, 'fx_source_key', true ),
                            'start'       => (string) get_post_meta( $id, 'fx_start', true ),
                            'venue'       => (string) get_post_meta( $id, 'fx_venue', true ),
                            'description' => get_post_field( 'post_content', $id ),
                        ),
                        200
                    );
                },
            )
        );
    }
);
