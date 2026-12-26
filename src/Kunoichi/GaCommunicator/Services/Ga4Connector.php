<?php

namespace Kunoichi\GaCommunicator\Services;

/**
 * Abstract layer for GA4.
 */
trait Ga4Connector {

	use UniversalAnalyticsConnector;

	/**
	 * Get ednpoint for GA4 API.
	 *
	 * @param string $method Method name.
	 *
	 * @return string|\WP_Error
	 */
	private function ga4_endpoint( $method ) {
		$ga4_property = $this->setting->get_option( 'ga4-property' );
		if ( ! $ga4_property ) {
			return new \WP_Error( 'ga_communicator_api_error', __( 'GA4 property is not set.', 'ga-communicator' ), [
				'response' => 400,
			] );
		}
		return sprintf( 'https://analyticsdata.googleapis.com/v1beta/properties/%s:%s', $ga4_property, $method );
	}

	/**
	 * Get report from Google Analytics.
	 *
	 * @param array    $request  Request JSON to override.
	 * @param callable $callback Callback function.
	 *
	 * @return array[]|\WP_Error
	 */
	public function ga4_get_report( $request, $callback = null ) {
		try {
			$endpoint = $this->ga4_endpoint( 'runReport' );
			if ( is_wp_error( $endpoint ) ) {
				return $endpoint;
			}
			// GA4 is active.
			$json     = array_merge( $this->ga4_default_json(), $request );
			$response = $this->client->post( $endpoint, [
				'headers' => [
					'Content-Type' => 'application/json',
				],
				'json'    => $json,
			] );
			$result   = json_decode( (string) $response->getBody(), true );
			return $this->ga4_convert_rows( $result, $callback );
		} catch ( \Exception $e ) {
			return $this->exception_to_error( $e );
		}
	}

	/**
	 * Get multiple reports from Google Analytics at once.
	 *
	 * This is much faster than calling ga4_get_report() repeatedly.
	 * API accepts 5 reports per request, so more reports are divided into several requests.
	 *
	 * @see https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/batchRunReports
	 *
	 * @param array[]  $requests Array of request JSON to override. Same format as ga4_get_report().
	 * @param callable $callback Callback function applied to each row of all reports.
	 *
	 * @return array[]|\WP_Error Reports with the same keys as $requests. If any of them fails, returns WP_Error.
	 */
	public function ga4_batch_get_reports( array $requests, $callback = null ) {
		if ( ! $requests ) {
			return [];
		}
		try {
			$endpoint = $this->ga4_endpoint( 'batchRunReports' );
			if ( is_wp_error( $endpoint ) ) {
				return $endpoint;
			}
			$default = $this->ga4_default_json();
			$reports = [];
			foreach ( array_chunk( $requests, 5, true ) as $chunk ) {
				$json = [];
				foreach ( $chunk as $request ) {
					$json[] = array_merge( $default, $request );
				}
				$response = $this->client->post( $endpoint, [
					'json' => [
						'requests' => $json,
					],
				] );
				$result   = json_decode( (string) $response->getBody(), true );
				$results  = $result['reports'] ?? [];
				if ( count( $results ) !== count( $chunk ) ) {
					// Reports are matched by order, so they are unreliable if any of them is missing.
					throw new \Exception( __( 'Failed to get API response. Please try again later.', 'ga-communicator' ), 500 );
				}
				foreach ( array_keys( $chunk ) as $index => $key ) {
					$reports[ $key ] = $this->ga4_convert_rows( $results[ $index ], $callback );
				}
			}
			return $reports;
		} catch ( \Exception $e ) {
			return $this->exception_to_error( $e );
		}
	}

	/**
	 * Apply callback to rows in a report.
	 *
	 * @param array|null    $report   Report from API.
	 * @param callable|null $callback Callback function. Default is ga4_parse_report_result().
	 *
	 * @return array[]
	 */
	private function ga4_convert_rows( $report, $callback = null ) {
		return array_map( $callback ?? [ $this, 'ga4_parse_report_result' ], $report['rows'] ?? [] );
	}

	/**
	 * Get request object.
	 *
	 * @see https://developers.google.com/analytics/devguides/reporting/data/v1/realtime-api-schema?hl=en
	 *
	 * @param array    $request  Request object. [ 'dimensions' => '', 'metrics' => '' ] Values should be array or csv value.
	 *
	 * @return array[]|\WP_Error
	 */
	public function ga4_realtime_report( $request = [] ) {
		try {
			$endpoint = $this->ga4_endpoint( 'runRealtimeReport' );
			if ( is_wp_error( $endpoint ) ) {
				return $endpoint;
			}
			$request = wp_parse_args( $request, [
				'dimensions' => 'country',
				'metrics'    => 'activeUsers,screenPageViews',
			] );
			foreach ( [ 'dimensions', 'metrics' ] as $key ) {
				$values = $request[ $key ];
				if ( ! is_array( $request[ $key ] ) ) {
					$values = array_filter( array_map( 'trim', explode( ',', $values ) ) );
				}
				$request_value = [];
				foreach ( $values as $v ) {
					$request_value[] = [
						'name' => $v,
					];
				}
				$request[ $key ] = $request_value;
			}
			$response = $this->client->post( $endpoint, [
				'headers' => [
					'Content-Type' => 'application/json',
				],
				'json'    => $request,
			] );
			$result   = json_decode( (string) $response->getBody(), true );
			if ( ! $result['rows'] ) {
				return [];
			}
			$response = [];
			foreach ( $result['rows'] as $row ) {
				$parsed = [];
				foreach ( [
					'dimensionValues' => 'dimensions',
					'metricValues'    => 'metrics',
				] as $key => $label ) {
					$parsed[ $label ] = array_map( function ( $v ) {
						return $v['value'];
					}, $row[ $key ] );
				}
				$response[] = $parsed;
			}
			return $response;
		} catch ( \Exception $e ) {
			return $this->exception_to_error( $e );
		}
	}

	/**
	 * Parse result from API.
	 *
	 * @param array $row Result.
	 * @return array
	 */
	public function ga4_parse_report_result( $row ) {
		return [ $row['dimensionValues'][0]['value'], $row['dimensionValues'][1]['value'], $row['metricValues'][0]['value'] ];
	}

	/**
	 * Get default JSON request for GA4.
	 *
	 * @return \array[][]
	 */
	public function ga4_default_json() {
		$json = $this->default_json_base();
		return array_merge( $json, [
			'dimensions' => [
				[
					'name' => 'pagePath',
				],
				[
					'name' => 'pageTitle',
				],
			],
			'metrics'    => [
				[
					'name' => 'screenPageViews',
				],
			],
			'orderBys'   => [
				[
					'metric' => [
						'metricName' => 'screenPageViews',
					],
					'desc'   => true,
				],
			],
			'limit'      => 10,
		] );
	}

	/**
	 * Get conditions.
	 *
	 * @see https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/FilterExpression
	 * @param array $conditions
	 * @return array
	 */
	public function ga4_popular_posts_args( array $conditions ) {
		$conditions = $this->get_date_range_condition( $conditions );
		$args       = [
			'limit'           => (int) $conditions['number'],
			'dateRanges'      => [
				[
					'startDate' => $conditions['start'],
					'endDate'   => $conditions['end'],
				],
			],
			'dimensionFilter' => [
				'filter' => [
					'fieldName'    => 'pagePath',
					'stringFilter' => [
						'matchType' => 'PARTIAL_REGEXP',
						'value'     => $conditions['path_regexp'],
					],
				],
			],
		];
		return apply_filters( 'ga_communicator_ga4_popular_posts_args', $args, $conditions );
	}

	/**
	 * Send post request to GA4 Measurement Protocol.
	 *
	 * @param array $payload An associative array of data to send to Google Analytics.
	 * @param bool  $test    If true, send request to test server.
	 * @see https://developers.google.com/analytics/devguides/collection/protocol/ga4/reference?hl=ja&client_type=gtag
	 *
	 * @return void|\WP_Error
	 */
	public function ga4_measurement_protocol( $payload = [], $test = false ) {
		$measurement_id = $this->setting->get_option( 'ga4-tracking-id' );
		$api_secret     = $this->setting->get_option( 'ga4-api-secret' );
		if ( ! $measurement_id || ! $api_secret ) {
			return new \WP_Error( 'ga4_bad_credentials', __( 'Credentials are not set.', 'ga-communicator' ), [
				'status' => 400,
			] );
		}
		$endpoint = add_query_arg( [
			'measurement_id' => $measurement_id,
			'api_secret'     => $api_secret,
		], sprintf( 'https://www.google-analytics.com/%smp/collect', ( $test ? 'debug/' : '' ) ) );
		$response = wp_remote_post( $endpoint, [
			'headers'     => [
				'Content-Type' => 'application/json; charset=utf-8',
			],
			'body'        => json_encode( $payload ),
			'data_format' => 'body',
		] );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return json_decode( $response['body'], true );
	}
}
