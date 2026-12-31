<?php
/**
 * HTTP helpers built on the WordPress HTTP API.
 *
 * @package ConexSeoAudit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Performs the requests the audit needs and normalizes the results.
 */
class CXSEO_Http {

	/**
	 * User agent sent by the crawler.
	 *
	 * @return string
	 */
	public static function user_agent() {
		return 'Mozilla/5.0 (compatible; ConexSEOAudit/' . CXSEO_VERSION . '; +https://conex.cl/)';
	}

	/**
	 * Single request without following redirects.
	 *
	 * @param string $url    URL to request.
	 * @param string $method HTTP method.
	 * @param array  $args   Extra arguments for wp_safe_remote_request().
	 * @return array
	 */
	public static function request( $url, $method = 'GET', $args = array() ) {
		$headers = array(
			'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
			'Accept-Language' => str_replace( '_', '-', get_locale() ) . ',en;q=0.5',
		);
		if ( isset( $args['headers'] ) && is_array( $args['headers'] ) ) {
			$headers = array_merge( $headers, $args['headers'] );
			unset( $args['headers'] );
		}
		$args = array_merge(
			array(
				'method'              => $method,
				'timeout'             => 8,
				'redirection'         => 0,
				'user-agent'          => self::user_agent(),
				'limit_response_size' => 3 * 1024 * 1024,
				'headers'             => $headers,
			),
			$args
		);

		$start    = microtime( true );
		$response = wp_safe_remote_request( $url, $args );
		$ms       = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'error'   => $response->get_error_message(),
				'code'    => 0,
				'headers' => array(),
				'body'    => '',
				'ms'      => $ms,
				'url'     => $url,
			);
		}

		$headers = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$headers[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}

		return array(
			'ok'      => true,
			'error'   => '',
			'code'    => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => $headers,
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'ms'      => $ms,
			'url'     => $url,
		);
	}

	/**
	 * Requests a URL following up to $max redirects and keeps the chain.
	 *
	 * @param string $url  URL.
	 * @param int    $max  Maximum redirects.
	 * @param array  $args Extra arguments.
	 * @return array
	 */
	public static function follow( $url, $max = 5, $args = array() ) {
		$chain   = array();
		$current = $url;
		$result  = array();
		for ( $i = 0; $i <= $max; $i++ ) {
			$result  = self::request( $current, 'GET', $args );
			$chain[] = array(
				'url'  => $current,
				'code' => $result['code'],
			);
			$is_redirect = $result['ok'] && $result['code'] >= 300 && $result['code'] < 400 && ! empty( $result['headers']['location'] );
			if ( ! $is_redirect ) {
				$result['chain']     = $chain;
				$result['final_url'] = $current;
				return $result;
			}
			$current = CXSEO_Html::absolute( $result['headers']['location'], $current );
		}
		$result['chain']     = $chain;
		$result['final_url'] = $current;
		$result['too_many']  = true;
		return $result;
	}

	/**
	 * Keeps only the response headers the audit uses.
	 *
	 * @param array $headers Lower-cased headers.
	 * @return array
	 */
	public static function pick_headers( $headers ) {
		$keep = array(
			'content-type',
			'content-encoding',
			'content-length',
			'cache-control',
			'expires',
			'x-robots-tag',
			'location',
			'strict-transport-security',
			'x-content-type-options',
			'x-frame-options',
			'content-security-policy',
			'referrer-policy',
			'permissions-policy',
			'server',
			'x-litespeed-cache',
			'x-lsadc-cache',
			'cf-cache-status',
			'x-cache',
			'x-cache-status',
			'x-proxy-cache',
			'x-sg-cache',
			'x-kinsta-cache',
			'x-wpe-cached',
			'x-wp-super-cache',
			'x-rocket-nginx-bypass',
			'x-nitro-cache',
			'x-hcdn-cache-status',
			'x-qc-cache',
			'age',
			'vary',
			'alt-svc',
			'link',
		);
		$out = array();
		foreach ( $keep as $name ) {
			if ( isset( $headers[ $name ] ) ) {
				$out[ $name ] = CXSEO_Html::cut( $headers[ $name ], 500 );
			}
		}
		return $out;
	}

	/**
	 * Whether a response looks like an HTML document.
	 *
	 * @param array $response Result of request().
	 * @return bool
	 */
	public static function is_html( $response ) {
		$type = isset( $response['headers']['content-type'] ) ? strtolower( $response['headers']['content-type'] ) : '';
		if ( '' === $type ) {
			return false !== stripos( substr( $response['body'], 0, 2000 ), '<html' );
		}
		return false !== strpos( $type, 'text/html' ) || false !== strpos( $type, 'application/xhtml' );
	}

	/**
	 * Reads the TLS certificate presented by a host.
	 *
	 * @param string $host Host name.
	 * @param int    $port Port.
	 * @return array|null Null when the server cannot open TLS sockets.
	 */
	public static function ssl_info( $host, $port = 443 ) {
		if ( ! function_exists( 'stream_socket_client' ) || ! function_exists( 'openssl_x509_parse' ) ) {
			return null;
		}
		$context = stream_context_create(
			array(
				'ssl' => array(
					'capture_peer_cert' => true,
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'SNI_enabled'       => true,
					'peer_name'         => $host,
				),
			)
		);
		$errno  = 0;
		$errstr = '';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed handshake is reported in the audit, not as a PHP warning.
		$client = @stream_socket_client( 'ssl://' . $host . ':' . (int) $port, $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $context );
		if ( ! $client ) {
			return array( 'error' => '' !== $errstr ? $errstr : 'TLS connection failed' );
		}
		$params = stream_context_get_params( $client );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a network socket, not a file.
		fclose( $client );
		if ( empty( $params['options']['ssl']['peer_certificate'] ) ) {
			return array( 'error' => 'No certificate' );
		}
		$cert = openssl_x509_parse( $params['options']['ssl']['peer_certificate'] );
		if ( ! is_array( $cert ) ) {
			return array( 'error' => 'Unreadable certificate' );
		}
		$issuer = '';
		if ( ! empty( $cert['issuer']['O'] ) ) {
			$issuer = is_array( $cert['issuer']['O'] ) ? implode( ', ', $cert['issuer']['O'] ) : $cert['issuer']['O'];
		} elseif ( ! empty( $cert['issuer']['CN'] ) ) {
			$issuer = is_array( $cert['issuer']['CN'] ) ? implode( ', ', $cert['issuer']['CN'] ) : $cert['issuer']['CN'];
		}
		return array(
			'valid_to'   => isset( $cert['validTo_time_t'] ) ? (int) $cert['validTo_time_t'] : 0,
			'valid_from' => isset( $cert['validFrom_time_t'] ) ? (int) $cert['validFrom_time_t'] : 0,
			'issuer'     => CXSEO_Html::cut( $issuer, 120 ),
			'names'      => isset( $cert['extensions']['subjectAltName'] ) ? CXSEO_Html::cut( $cert['extensions']['subjectAltName'], 600 ) : '',
		);
	}
}
