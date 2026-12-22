<?php
/**
 * Web Push from PHP: VAPID (RFC 8292) and an aes128gcm payload (RFC 8291), OpenSSL only.
 * A port of the template's src/server/webpush.ts (harvested from HomeBase) for the WordPress binding.
 * No WordPress calls in here except the send, so the evals can run it with the PHP command line.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCG_APP_TEST' ) ) {
	exit;
}

function wpcg_push_b64u( $bytes ) {
	return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
}

function wpcg_push_unb64u( $text ) {
	$t = strtr( (string) $text, '-_', '+/' );
	return (string) base64_decode( $t . str_repeat( '=', ( 4 - strlen( $t ) % 4 ) % 4 ), true );
}

/** A new P-256 key pair: private key as PEM, public key as the 65-byte point, base64url. */
function wpcg_push_new_keys() {
	$key = openssl_pkey_new( array( 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1' ) );
	if ( ! $key ) {
		return null;
	}
	openssl_pkey_export( $key, $pem );
	return array( 'private' => $pem, 'public' => wpcg_push_b64u( wpcg_push_raw_public( $key ) ) );
}

/** The uncompressed point (0x04 | x | y) of a P-256 key. */
function wpcg_push_raw_public( $key ) {
	$d = openssl_pkey_get_details( $key );
	$x = str_pad( $d['ec']['x'], 32, "\0", STR_PAD_LEFT );
	$y = str_pad( $d['ec']['y'], 32, "\0", STR_PAD_LEFT );
	return "\x04" . $x . $y;
}

/** A browser's 65-byte public point as an OpenSSL public key (SubjectPublicKeyInfo around the point). */
function wpcg_push_public_key( $raw ) {
	if ( 65 !== strlen( $raw ) || "\x04" !== $raw[0] ) {
		return null;
	}
	$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $raw;
	$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	return openssl_pkey_get_public( $pem ) ?: null;
}

/** RFC 8291 keys, the same steps as the template's deriveKeys. */
function wpcg_push_derive( $ecdh, $auth, $ua_public, $as_public, $salt ) {
	$prk_key = hash_hmac( 'sha256', $ecdh, $auth, true );
	$ikm     = hash_hmac( 'sha256', "WebPush: info\0" . $ua_public . $as_public . "\x01", $prk_key, true );
	$prk     = hash_hmac( 'sha256', $ikm, $salt, true );
	return array(
		'cek'   => substr( hash_hmac( 'sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true ), 0, 16 ),
		'nonce' => substr( hash_hmac( 'sha256', "Content-Encoding: nonce\0\x01", $prk, true ), 0, 12 ),
	);
}

/** Encrypts a payload for one subscription: salt | rs | idlen | as_public | ciphertext+tag. Null on a bad key. */
function wpcg_push_encrypt( $p256dh, $auth_b64u, $payload ) {
	$ua_public = wpcg_push_unb64u( $p256dh );
	$auth      = wpcg_push_unb64u( $auth_b64u );
	$ua        = wpcg_push_public_key( $ua_public );
	if ( ! $ua || 16 !== strlen( $auth ) ) {
		return null;
	}
	$as = openssl_pkey_new( array( 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1' ) );
	if ( ! $as ) {
		return null;
	}
	$as_public = wpcg_push_raw_public( $as );
	$ecdh      = openssl_pkey_derive( $ua, $as, 32 );
	if ( false === $ecdh ) {
		return null;
	}
	$salt = random_bytes( 16 );
	$keys = wpcg_push_derive( $ecdh, $auth, $ua_public, $as_public, $salt );
	$tag  = '';
	$body = openssl_encrypt( $payload . "\x02", 'aes-128-gcm', $keys['cek'], OPENSSL_RAW_DATA, $keys['nonce'], $tag, '', 16 );
	if ( false === $body ) {
		return null;
	}
	return $salt . pack( 'N', 4096 ) . chr( 65 ) . $as_public . $body . $tag;
}

/** DER ECDSA signature to the 64-byte r | s that JWT wants. */
function wpcg_push_der_to_raw( $der ) {
	$pos = 2;
	if ( "\x81" === $der[1] ) {
		$pos = 3;
	}
	$out = '';
	for ( $i = 0; $i < 2; $i++ ) {
		$len  = ord( $der[ $pos + 1 ] );
		$int  = substr( $der, $pos + 2, $len );
		$int  = ltrim( $int, "\0" );
		$out .= str_pad( $int, 32, "\0", STR_PAD_LEFT );
		$pos += 2 + $len;
	}
	return $out;
}

/** The VAPID Authorization header for one push service. */
function wpcg_push_vapid_header( $endpoint, $vapid, $now = null ) {
	$parts  = parse_url( $endpoint );
	$aud    = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	$head   = wpcg_push_b64u( json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) );
	$claims = wpcg_push_b64u( json_encode( array( 'aud' => $aud, 'exp' => ( $now ?? time() ) + 12 * 3600, 'sub' => $vapid['subject'] ), JSON_UNESCAPED_SLASHES ) );
	$key    = openssl_pkey_get_private( $vapid['private'] );
	if ( ! $key || ! openssl_sign( $head . '.' . $claims, $der, $key, OPENSSL_ALGO_SHA256 ) ) {
		return '';
	}
	return 'vapid t=' . $head . '.' . $claims . '.' . wpcg_push_b64u( wpcg_push_der_to_raw( $der ) ) . ', k=' . $vapid['public'];
}

/**
 * Push services the app may post to. Nothing else, so a made-up subscription can't make the site call another
 * address.
 */
function wpcg_push_endpoint_ok( $endpoint ) {
	$parts = parse_url( (string) $endpoint );
	if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['port'] ) || isset( $parts['user'] ) || strlen( $endpoint ) > 1000 ) {
		return false;
	}
	$host = strtolower( $parts['host'] ?? '' );
	foreach ( array( 'fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com' ) as $exact ) {
		if ( $host === $exact ) {
			return true;
		}
	}
	foreach ( array( '.push.apple.com', '.notify.windows.com', '.push.services.mozilla.com' ) as $suffix ) {
		if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
			return true;
		}
	}
	return false;
}

/** Sends one push. Returns the HTTP status (0 when it could not be sent); 404 and 410 mean the device is gone. */
function wpcg_push_send( $target, $payload, $vapid, $ttl = 21600 ) {
	if ( ! wpcg_push_endpoint_ok( $target['endpoint'] ) ) {
		return 0;
	}
	$body = wpcg_push_encrypt( $target['p256dh'], $target['auth'], $payload );
	$auth = wpcg_push_vapid_header( $target['endpoint'], $vapid );
	if ( null === $body || '' === $auth ) {
		return 0;
	}
	$res = wp_remote_post(
		$target['endpoint'],
		array(
			'timeout'     => 10,
			'redirection' => 0,
			'headers'     => array(
				'Authorization'    => $auth,
				'Content-Encoding' => 'aes128gcm',
				'Content-Type'     => 'application/octet-stream',
				'TTL'              => (string) $ttl,
				'Urgency'          => 'normal',
			),
			'body'        => $body,
		)
	);
	return is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
}
