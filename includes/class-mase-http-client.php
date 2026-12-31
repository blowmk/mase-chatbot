<?php
if ( ! defined( 'ABSPATH' ) ) exit;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Nyholm\Psr7\Response;

/**
 * Transport PSR-18 care trimite cererile SDK-ului Anthropic prin biblioteca HTTP a WordPress
 * (wp_remote_request). Astfel se folosesc certificatele CA, proxy-ul și timeout-urile configurate
 * în WordPress, exact ca la celelalte module care apelează servicii externe.
 */
class MASE_HTTP_Network_Exception extends RuntimeException implements NetworkExceptionInterface {
	private RequestInterface $request;
	public function __construct( string $message, RequestInterface $request ) {
		parent::__construct( $message );
		$this->request = $request;
	}
	public function getRequest(): RequestInterface {
		return $this->request;
	}
}

class MASE_HTTP_Client implements ClientInterface {
	public function __construct( private int $timeout = 90 ) {}

	public function sendRequest( RequestInterface $request ): ResponseInterface {
		$headers = [];
		foreach ( $request->getHeaders() as $name => $values ) {
			if ( strtolower( $name ) === 'host' ) continue;
			$headers[ $name ] = implode( ', ', $values );
		}
		$body = (string) $request->getBody();
		$res = wp_remote_request( (string) $request->getUri(), [
			'method'      => $request->getMethod(),
			'headers'     => $headers,
			'body'        => $body === '' ? null : $body,
			'timeout'     => $this->timeout,
			'httpversion' => '1.1',
			'redirection' => 0,
			'stream'      => false,
			'decompress'  => true,
		] );
		if ( is_wp_error( $res ) ) {
			throw new MASE_HTTP_Network_Exception( 'WP HTTP: ' . $res->get_error_message(), $request );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw_headers = wp_remote_retrieve_headers( $res );
		$out_headers = [];
		$all = is_object( $raw_headers ) && method_exists( $raw_headers, 'getAll' ) ? $raw_headers->getAll() : (array) $raw_headers;
		foreach ( $all as $k => $v ) {
			if ( strtolower( (string) $k ) === 'content-encoding' ) continue; // corpul este deja decomprimat
			$out_headers[ (string) $k ] = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
		}
		return new Response( $code, $out_headers, (string) wp_remote_retrieve_body( $res ) );
	}
}
