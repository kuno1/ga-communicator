<?php

use Kunoichi\GaCommunicator;

require_once __DIR__ . '/trait-api-mock.php';

/**
 * API client should be reused and never request access tokens.
 *
 * @package kunoichi
 */
class ApiClientTest extends WP_UnitTestCase {

	use ApiMock;

	/**
	 * @inheritDoc
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'pre_option_ga-ga4-property', function () {
			return '123456';
		} );
	}

	/**
	 * @inheritDoc
	 */
	public function tear_down() {
		$this->vendor_class( 'Google\\Auth\\HttpHandler\\HttpClientCache' )::setHttpClient( null );
		parent::tear_down();
	}

	/**
	 * Requests are authorized with self-signed JWT, without token requests.
	 */
	public function test_no_token_request() {
		$this->use_dummy_key();
		// Any request for a token reaches this handler.
		$tokens = 0;
		$this->vendor_class( 'Google\\Auth\\HttpHandler\\HttpClientCache' )::setHttpClient( $this->guzzle( 'Client', [
			'handler' => function () use ( &$tokens ) {
				++$tokens;
				$promise = $this->vendor_class( 'GuzzleHttp\\Promise\\Create' );
				return $promise::promiseFor( $this->guzzle( 'Psr7\\Response', 200, [], '{"access_token":"remote","expires_in":3600}' ) );
			},
		] ) );
		$handler = $this->mock_api( array_fill( 0, 3, $this->guzzle( 'Psr7\\Response', 200, [], '{"rows":[]}' ) ) );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertSame( [], GaCommunicator::get_instance()->ga4_get_report( [] ) );
		}
		$this->assertSame( 0, $tokens, 'No token should be requested.' );
		$this->assertCount( 0, $handler, 'All requests should be sent by the same client.' );

		$header = $handler->getLastRequest()->getHeaderLine( 'authorization' );
		$this->assertMatchesRegularExpression( '/^Bearer [^.]+\.[^.]+\.[^.]+$/', $header );
		$claims = json_decode( base64_decode( strtr( explode( '.', $header )[1], '-_', '+/' ) ), true );
		$this->assertSame( 'test@example.com', $claims['iss'] );
		$this->assertSame( 'https://www.googleapis.com/auth/analytics.readonly', $claims['scope'] );
	}

	/**
	 * Requests have timeout, and it can be changed.
	 */
	public function test_timeout() {
		$this->use_dummy_key();
		$send = function () {
			$handler = $this->mock_api( [ $this->guzzle( 'Psr7\\Response', 200, [], '{"rows":[]}' ) ] );
			$this->assertSame( [], GaCommunicator::get_instance()->ga4_get_report( [] ) );
			$options = $handler->getLastOptions();
			return [ $options['timeout'], $options['connect_timeout'] ];
		};
		$this->assertSame( [ 30, 5 ], $send() );
		// Changed partially, after a client is created.
		add_filter( 'ga_communicator_api_timeout', function () {
			return [ 'timeout' => 10 ];
		} );
		$this->assertSame( [ 10, 5 ], $send() );
	}

	/**
	 * Client is reused only for the same key and scopes.
	 */
	public function test_client_for_each_credential() {
		$ga       = GaCommunicator::get_instance();
		$callback = $this->use_dummy_key();
		$first    = $ga->client;
		$this->assertSame( $first, $ga->client );

		// Another key, e.g. switched to another site.
		remove_filter( 'ga_communicator_predefined_key', $callback );
		$another_callback = $this->use_dummy_key();
		$this->assertNotSame( $first, $ga->client );

		// Back to the first key.
		remove_filter( 'ga_communicator_predefined_key', $another_callback );
		add_filter( 'ga_communicator_predefined_key', $callback );
		$this->assertSame( $first, $ga->client );

		// Another scope.
		add_filter( 'ga_communicator_api_scopes', function () {
			return [ 'https://www.googleapis.com/auth/analytics' ];
		} );
		$this->assertNotSame( $first, $ga->client );
	}
}
