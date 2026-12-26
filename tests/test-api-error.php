<?php

use Kunoichi\GaCommunicator;

/**
 * API failures should be returned as WP_Error, never as fatal errors.
 *
 * @package kunoichi
 */
class ApiErrorTest extends WP_UnitTestCase {

	/**
	 * @inheritDoc
	 */
	public function set_up() {
		parent::set_up();
		add_filter( 'pre_option_ga-ga4-property', [ $this, 'ga4_property' ] );
	}

	/**
	 * @inheritDoc
	 */
	public function tear_down() {
		$this->set_client( null, false );
		parent::tear_down();
	}

	/**
	 * Create an instance of a Guzzle class, prefixed or not.
	 *
	 * @param string $class_name Class name under GuzzleHttp namespace.
	 * @param mixed  ...$args    Constructor arguments.
	 *
	 * @return object
	 */
	private function guzzle( $class_name, ...$args ) {
		$prefixed   = 'GaCommunicatorVendor\\GuzzleHttp\\' . $class_name;
		$class_name = class_exists( $prefixed ) ? $prefixed : 'GuzzleHttp\\' . $class_name;
		return new $class_name( ...$args );
	}

	/**
	 * Fake GA4 property ID.
	 *
	 * @return string
	 */
	public function ga4_property() {
		return '123456';
	}

	/**
	 * Replace the API client.
	 *
	 * @param object|null $client      Client to use.
	 * @param bool        $initialized Whether the client is regarded as initialized.
	 */
	private function set_client( $client, $initialized = true ) {
		foreach ( [
			'_client'            => $client,
			'client_initialized' => $initialized,
		] as $name => $value ) {
			$property = new ReflectionProperty( GaCommunicator::class, $name );
			$property->setAccessible( true );
			$property->setValue( GaCommunicator::get_instance(), $value );
		}
	}

	/**
	 * Methods which request reports.
	 *
	 * @return array[]
	 */
	public function report_methods() {
		return [
			'UA'           => [ 'get_report' ],
			'GA4'          => [ 'ga4_get_report' ],
			'GA4 realtime' => [ 'ga4_realtime_report' ],
		];
	}

	/**
	 * Call a report method whose request ends up with the specified result.
	 *
	 * @param string $method Method name.
	 * @param object $result Response or exception.
	 *
	 * @return array|WP_Error
	 */
	private function call( $method, $result ) {
		$stack = $this->guzzle( 'HandlerStack', $this->guzzle( 'Handler\\MockHandler', [ $result ] ) );
		// Client regards 4xx and 5xx as an exception with this middleware.
		$middleware = str_replace( 'HandlerStack', 'Middleware', get_class( $stack ) );
		$stack->push( $middleware::httpErrors() );
		$this->set_client( $this->guzzle( 'Client', [ 'handler' => $stack ] ) );
		return GaCommunicator::get_instance()->{$method}( [] );
	}

	/**
	 * Error response from API: body should be the message.
	 *
	 * @dataProvider report_methods
	 * @param string $method Method name.
	 */
	public function test_error_response( $method ) {
		$error = $this->call( $method, $this->guzzle( 'Psr7\\Response', 403, [], '{"error":"denied"}' ) );
		$this->assertWPError( $error );
		$this->assertSame( '{"error":"denied"}', $error->get_error_message() );
		$this->assertSame( [ 'response' => 403 ], $error->get_error_data() );
	}

	/**
	 * Error response without body: fallback to the exception message.
	 *
	 * @dataProvider report_methods
	 * @param string $method Method name.
	 */
	public function test_empty_error_response( $method ) {
		$error = $this->call( $method, $this->guzzle( 'Psr7\\Response', 503 ) );
		$this->assertWPError( $error );
		$this->assertStringContainsString( '503', $error->get_error_message() );
	}

	/**
	 * Connection failure: no response exists.
	 *
	 * @dataProvider report_methods
	 * @param string $method Method name.
	 */
	public function test_connection_failure( $method ) {
		$error = $this->call( $method, $this->guzzle( 'Exception\\ConnectException', 'Connection timed out', $this->guzzle( 'Psr7\\Request', 'POST', 'https://example.com' ) ) );
		$this->assertWPError( $error );
		$this->assertSame( 'Connection timed out', $error->get_error_message() );
	}

	/**
	 * Exceptions outside of Guzzle, e.g. failure in fetching a token.
	 *
	 * @dataProvider report_methods
	 * @param string $method Method name.
	 */
	public function test_non_http_exception( $method ) {
		$error = $this->call( $method, new \Exception( 'Invalid token', 500 ) );
		$this->assertWPError( $error );
		$this->assertSame( 'Invalid token', $error->get_error_message() );
		$this->assertSame( [ 'response' => 500 ], $error->get_error_data() );
	}
}
