<?php
/**
 * The media port for event photos (R-M1 to R-M3).
 *
 * - Private store on the host: a folder outside the web root (default ~/wpcg-private/event-photos), with pending/,
 *   approved/ and rejected/ and a thumbs/ cache. It keeps the original the committee reviews (Drive has no fetch call)
 *   and is what the web copy is made from on approval.
 * - Google Drive, through n8n (WPCG Google account): every original is also sent to Drive's private "pending" folder,
 *   and moved to "approved" on approval. A rejected original stays in "pending" (deleting needs Gaurav's word).
 *   The webhook key lives only in WordPress (the engine's named key 'photos'); the address in private configuration.
 */

defined( 'ABSPATH' ) || exit;

class WPCG_Photos_Private_Store {
	private $root;

	public function __construct() {
		$default    = dirname( untrailingslashit( ABSPATH ), 3 ) . '/wpcg-private/event-photos';   // ~/ on Hostinger
		$this->root = untrailingslashit( (string) get_option( 'wpcg_photos_private_root', $default ) );
	}

	public function name() {
		return 'private folder outside the web root';
	}

	public function root() {
		return $this->root;
	}

	private function dir( $folder ) {
		$d = $this->root . '/' . $folder;
		if ( ! is_dir( $d ) ) {
			wp_mkdir_p( $d );
			@chmod( $d, 0700 ); // phpcs:ignore
		}
		return $d;
	}

	/** Stores an uploaded file in pending/. Returns its key (item-uniq.ext) or WP_Error. */
	public function put( $item_id, $tmp, $name ) {
		if ( 0 === strpos( realpath( $this->root ) ?: $this->root, untrailingslashit( ABSPATH ) ) ) {
			return new WP_Error( 'store', 'The private store must be outside the web root.' );
		}
		$ext = strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );
		$ext = in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'heic' ), true ) ? $ext : 'bin';
		$key = (int) $item_id . '-' . wp_generate_password( 12, false ) . '.' . $ext;
		$to  = $this->dir( 'pending' ) . '/' . $key;
		$ok  = is_uploaded_file( $tmp ) ? move_uploaded_file( $tmp, $to ) : copy( $tmp, $to );
		if ( ! $ok ) {
			return new WP_Error( 'store', 'Could not store the photo.' );
		}
		@chmod( $to, 0600 ); // phpcs:ignore
		return $key;
	}

	public function path( $key ) {
		$key = basename( (string) $key );
		foreach ( array( 'pending', 'approved', 'rejected' ) as $f ) {
			$p = $this->root . '/' . $f . '/' . $key;
			if ( is_file( $p ) ) {
				return $p;
			}
		}
		return '';
	}

	public function local_copy( $key ) {
		$p = $this->path( $key );
		return $p ? $p : new WP_Error( 'store', 'The original is missing.' );
	}

	public function move( $key, $folder ) {
		$from = $this->path( $key );
		if ( $from ) {
			@rename( $from, $this->dir( $folder ) . '/' . basename( (string) $key ) ); // phpcs:ignore
		}
	}

	/** A JPEG preview for the owner and the committee (480 or 1600 px), cached in thumbs/. Returns a path or ''. */
	public function preview( $key, $size ) {
		$px  = 'large' === $size ? max( 320, (int) wpcg_photos_settings()['web_px'] ) : 480;
		$out = $this->dir( 'thumbs' ) . '/' . basename( (string) $key ) . '-' . $px . '.jpg';
		if ( is_file( $out ) ) {
			return $out;
		}
		$src = $this->path( $key );
		if ( ! $src ) {
			return '';
		}
		$ed = wp_get_image_editor( $src );
		if ( is_wp_error( $ed ) ) {
			return '';
		}
		$ed->resize( $px, $px, false );
		$saved = $ed->save( $out, 'image/jpeg' );
		return is_wp_error( $saved ) ? '' : $saved['path'];
	}
}

function wpcg_photos_store() {
	static $s = null;
	return $s ?? ( $s = new WPCG_Photos_Private_Store() );
}

/* ---------- Google Drive through n8n ---------- */

function wpcg_photos_n8n( array $body ) {
	// The workflow address is private configuration (constant WPCG_PHOTOS_N8N_URL in wp-config.php, or option
	// wpcg_photos_n8n_url set on the server), never in this public repo. Without it, copies wait as queued.
	$url = defined( 'WPCG_PHOTOS_N8N_URL' ) ? (string) WPCG_PHOTOS_N8N_URL : (string) ( wpcg_photos_settings()['workflow_url'] ?: get_option( 'wpcg_photos_n8n_url', '' ) );
	if ( ! $url ) {
		return new WP_Error( 'drive', 'no workflow address set' );
	}
	// The engine's named key (wp wpcg-appr key photos) wins; the plugin's own option is the fallback.
	$key = function_exists( 'wpcg_appr_key' ) ? wpcg_appr_key( 'photos' ) : '';
	$key = $key ? $key : (string) get_option( 'wpcg_photos_n8n_key', '' );
	if ( ! $key ) {
		return new WP_Error( 'drive', 'no key set' );
	}
	$r = wp_remote_post(
		$url,
		array(
			'timeout' => 45,
			'headers' => array( 'Content-Type' => 'application/json', 'X-WPCG-Key' => $key ),
			'body'    => wp_json_encode( $body ),
		)
	);
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	$json = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	if ( $code < 200 || $code > 299 || ! is_array( $json ) ) {
		return new WP_Error( 'drive', 'n8n answered ' . $code . ( is_array( $json ) && isset( $json['error'] ) ? ': ' . substr( (string) $json['error'], 0, 120 ) : '' ) );
	}
	return $json;
}

/** Sends one original to Drive (pending folder) and checks the md5 n8n reports. */
function wpcg_photos_drive_store( $photo_id ) {
	global $wpdb;
	$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_photos_table() . ' WHERE id = %d', (int) $photo_id ), ARRAY_A ); // phpcs:ignore
	if ( ! $p || $p['drive_file_id'] ) {
		return;
	}
	$path = wpcg_photos_store()->path( $p['store_key'] );
	$mime = in_array( $p['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ? $p['mime'] : '';
	if ( ! $path || ! $mime ) {
		$wpdb->update( wpcg_photos_table(), array( 'drive_status' => 'skipped' ), array( 'id' => (int) $p['id'] ) );   // HEIC: Drive takes jpeg, png, webp only
		return;
	}
	$bytes = (string) file_get_contents( $path ); // phpcs:ignore
	$out   = wpcg_photos_n8n( array( 'action' => 'store', 'event_id' => (int) $p['event_id'], 'photo_id' => (int) $p['id'], 'mime' => $mime, 'data_base64' => base64_encode( $bytes ) ) ); // phpcs:ignore
	if ( is_wp_error( $out ) || empty( $out['file_id'] ) ) {
		$wpdb->update( wpcg_photos_table(), array( 'drive_status' => 'queued' ), array( 'id' => (int) $p['id'] ) );
		update_option( 'wpcg_photos_drive_last_error', is_wp_error( $out ) ? $out->get_error_message() : 'no file_id', false );
		return;
	}
	if ( strtolower( (string) ( $out['md5'] ?? '' ) ) !== md5( $bytes ) ) {
		$wpdb->update( wpcg_photos_table(), array( 'drive_status' => 'failed', 'drive_file_id' => (string) $out['file_id'] ), array( 'id' => (int) $p['id'] ) );
		update_option( 'wpcg_photos_drive_last_error', 'md5 mismatch for photo ' . (int) $p['id'], false );
		return;
	}
	$wpdb->update( wpcg_photos_table(), array( 'drive_status' => 'pending', 'drive_file_id' => (string) $out['file_id'] ), array( 'id' => (int) $p['id'] ) );
}

/** Moves an approved original to Drive's approved folder. */
function wpcg_photos_drive_approve( $photo_id ) {
	global $wpdb;
	$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wpcg_photos_table() . ' WHERE id = %d', (int) $photo_id ), ARRAY_A ); // phpcs:ignore
	if ( ! $p || 'pending' !== $p['drive_status'] || ! $p['drive_file_id'] ) {
		return;
	}
	$out = wpcg_photos_n8n( array( 'action' => 'approve', 'file_id' => $p['drive_file_id'] ) );
	if ( ! is_wp_error( $out ) && 'approved' === ( $out['folder'] ?? '' ) ) {
		$wpdb->update( wpcg_photos_table(), array( 'drive_status' => 'approved' ), array( 'id' => (int) $p['id'] ) );
	} else {
		update_option( 'wpcg_photos_drive_last_error', is_wp_error( $out ) ? $out->get_error_message() : 'approve: unexpected answer', false );
	}
}
