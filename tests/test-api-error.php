<?php

use Kunoichi\GaCommunicator;

require_once __DIR__ . '/trait-api-mock.php';

/**
 * API failures should be returned as WP_Error, never as fatal errors.
 *
 * @package kunoichi
 */
class ApiErrorTest extends WP_UnitTestCase {

	use ApiMock;

	/**
	 * @inheritDoc
	 */
	public function set_up() {
		parent::set_up();
		$this->use_dummy_key();
		add_filter( 'pre_option_ga-ga4-property', [ $this, 'ga4_property' ] );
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
		$this->mock_api( [ $result ] );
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
