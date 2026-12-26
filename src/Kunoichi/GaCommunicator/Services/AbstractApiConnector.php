<?php

namespace Kunoichi\GaCommunicator\Services;


use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\Middleware\AuthTokenMiddleware;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use Kunoichi\GaCommunicator\Screen\Settings;
use Psr\Http\Message\ResponseInterface;

/**
 * Google API connector.
 *
 * @property-read Client   $client
 * @property-read Settings $setting
 */
trait AbstractApiConnector {

	private $_client = null;

	private $client_initialized = false;

	/**
	 * Make request.
	 *
	 * @param string $url
	 *
	 * @return array
	 */
	protected function request( $url ) {
		$response = $this->client->get( $url );
		$body     = (string) $response->getBody();
		$json     = json_decode( $body, true );
		if ( ! $json ) {
			throw new \Exception( __( 'Failed to get API response. Please try again later.', 'ga-communicator' ), 500 );
		}
		return $json;
	}

	/**
	 * Convert exception to error object.
	 *
	 * Uses the response body if the exception has one, because it contains the detail from Google.
	 * Which exceptions have getResponse() (and whether it returns null) depends on the version of Guzzle,
	 * so check the method and its result instead of the exception class.
	 *
	 * @param \Exception $e Exception thrown while requesting API.
	 *
	 * @return \WP_Error
	 */
	protected function exception_to_error( \Exception $e ) {
		$response = method_exists( $e, 'getResponse' ) ? $e->getResponse() : null;
		$body     = $response instanceof ResponseInterface ? (string) $response->getBody() : '';
		return new \WP_Error( 'ga_communicator_api_error', $body ?: $e->getMessage(), [
			'response' => $e->getCode(),
		] );
	}

	/**
	 * Default JSON base.
	 *
	 * @return \array[][]
	 */
	protected function default_json_base() {
		return [
			'dateRanges' => [
				[
					// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
					'startDate' => date_i18n( 'Y-m-d', current_time( 'timestamp' ) - 60 * 60 * 24 * 30 ),
					'endDate'   => date_i18n( 'Y-m-d' ),
				],
			],
		];
	}

	/**
	 * Get date range condition.
	 *
	 * @param array $condition Get date range conditon.
	 *
	 * @return mixed
	 */
	protected function get_date_range_condition( $condition ) {
		$end = null;
		foreach ( [ 'end', 'start' ] as $key ) {
			if ( isset( $condition[ $key ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/u', $condition[ $key ] ) ) {
				// Valid date already set.
				if ( 'end' === $key ) {
					$end = $condition[ $key ];
				}
				continue;
			}
			switch ( $key ) {
				case 'end':
					$offset_days = $condition['offset_days'] ?? 0;
					// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
					$end              = current_time( 'timestamp' ) - 60 * 60 * 24 * $offset_days;
					$condition['end'] = date_i18n( 'Y-m-d', $end );
					break;
				case 'start':
					$days_before        = $condition['days_before'] ?? 7;
					$time               = $end ?: time();
					$condition['start'] = date_i18n( 'Y-m-d', $time - 60 * 60 * 24 * $days_before );
					break;
			}
		}
		return $condition;
	}

	/**
	 * Getter
	 *
	 * @param string $name Property name.
	 *
	 * @return mixed
	 * @throws \Exception
	 */
	public function __get( $name ) {
		switch ( $name ) {
			case 'client':
				if ( ! $this->client_initialized ) {
					$scopes = apply_filters( 'ga_communicator_api_scopes', [ 'https://www.googleapis.com/auth/analytics.readonly' ] );
					$key    = $this->setting->service_key();
					if ( ! $key ) {
						throw new \Exception( __( 'Service key is not set.', 'ga-communicator' ), 500 );
					}
					$json = json_decode( $key, true );
					if ( ! $json ) {
						throw new \Exception( __( 'Invalid API service key.', 'ga-communicator' ), 500 );
					}
					$sa         = new ServiceAccountCredentials( $scopes, $json );
					$middleware = new AuthTokenMiddleware( $sa );
					$stack      = HandlerStack::create();
					$stack->push( $middleware );
					$this->_client = new Client( [
						'handler'  => $stack,
						'base_uri' => 'https://www.googleapis.com',
						'auth'     => 'google_auth',
					]);
				}
				return $this->_client;
				break;
			case 'setting':
				return Settings::get_instance();
			default:
				return null;
		}
	}
}
