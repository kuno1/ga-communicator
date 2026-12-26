<?php

require_once __DIR__ . '/trait-api-mock.php';

/**
 * Test for getting multiple reports at once.
 *
 * @package kunoichi
 */
class BatchReportsTest extends WP_UnitTestCase {

	use ApiMock;

	/**
	 * @inheritDoc
	 */
	public function set_up() {
		parent::set_up();
		$this->use_dummy_key();
		add_filter( 'pre_option_ga-ga4-property', function () {
			return '123456';
		} );
	}

	/**
	 * Create API response.
	 *
	 * @param string[] $paths Path for each report. If empty, the report has no rows.
	 *
	 * @return object
	 */
	private function reports( array $paths ) {
		return $this->guzzle( 'Psr7\\Response', 200, [], wp_json_encode( [
			'reports' => array_map( function ( $path ) {
				return ! $path ? [ 'rowCount' => 0 ] : [
					'rows' => [
						[
							'dimensionValues' => [ [ 'value' => $path ], [ 'value' => 'Title' ] ],
							'metricValues'    => [ [ 'value' => '10' ] ],
						],
					],
				];
			}, $paths ),
		] ) );
	}

	/**
	 * Keys are preserved and default values are merged.
	 */
	public function test_reports() {
		$handler = $this->mock_api( [ $this->reports( [ '/a', '' ] ) ] );
		$result  = ga_communicator_get_reports_ga4( [
			'popular' => [ 'limit' => 3 ],
			'empty'   => [],
		] );
		$this->assertSame( [
			'popular' => [ [ '/a', 'Title', '10' ] ],
			'empty'   => [],
		], $result );
		$request = $handler->getLastRequest();
		$this->assertStringEndsWith( '/properties/123456:batchRunReports', (string) $request->getUri() );
		$sent = json_decode( (string) $request->getBody(), true )['requests'];
		$this->assertSame( [ 0, 1 ], array_keys( $sent ) );
		$this->assertSame( [ 3, 10 ], wp_list_pluck( $sent, 'limit' ) );
		$this->assertSame( 'pagePath', $sent[0]['dimensions'][0]['name'] );
	}

	/**
	 * Callback is applied to each row.
	 */
	public function test_callback() {
		$this->mock_api( [ $this->reports( [ '/a', '/b' ] ) ] );
		$result = ga_communicator_get_reports_ga4( [ [], [] ], function ( $row ) {
			return $row['dimensionValues'][0]['value'];
		} );
		$this->assertSame( [ [ '/a' ], [ '/b' ] ], $result );
	}

	/**
	 * More than 5 reports are divided.
	 */
	public function test_chunk() {
		$handler = $this->mock_api( [
			$this->reports( [ '/0', '/1', '/2', '/3', '/4' ] ),
			$this->reports( [ '/5', '/6' ] ),
		] );
		$result  = ga_communicator_get_reports_ga4( array_fill( 0, 7, [] ) );
		$this->assertCount( 0, $handler );
		$this->assertSame( range( 0, 6 ), array_keys( $result ) );
		foreach ( $result as $i => $rows ) {
			$this->assertSame( '/' . $i, $rows[0][0] );
		}
	}

	/**
	 * No request is sent if nothing is required.
	 */
	public function test_no_reports() {
		$this->mock_api( [] );
		$this->assertSame( [], ga_communicator_get_reports_ga4( [] ) );
		// Even if GA4 is not set up.
		add_filter( 'pre_option_ga-ga4-property', '__return_empty_string', 11 );
		$this->assertSame( [], ga_communicator_get_reports_ga4( [] ) );
		$this->assertWPError( ga_communicator_get_reports_ga4( [ [] ] ) );
	}

	/**
	 * Any failure returns WP_Error.
	 */
	public function test_failure() {
		// Second request fails.
		$this->mock_api( [
			$this->reports( array_fill( 0, 5, '/a' ) ),
			$this->guzzle( 'Psr7\\Response', 429, [], '{"error":"quota"}' ),
		] );
		$error = ga_communicator_get_reports_ga4( array_fill( 0, 6, [] ) );
		$this->assertWPError( $error );
		$this->assertSame( '{"error":"quota"}', $error->get_error_message() );
		// Some reports are missing.
		$this->mock_api( [ $this->reports( [ '/a' ] ) ] );
		$this->assertWPError( ga_communicator_get_reports_ga4( [ [], [] ] ) );
	}
}
