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

	/**
	 * API clients. Key is the hash of the service key, scopes, and timeout.
	 *
	 * @var Client[]
	 */
	private $clients = [];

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
	 * Get API client.
	 *
	 * The client is reused to keep the connection to API alive.
	 * Service key may change in the same process(e.g. switch_to_blog), so clients are stored for each key.
	 *
	 * @return Client
	 * @throws \Exception If service key is not set or invalid.
	 */
	private function get_client() {
		$scopes = apply_filters( 'ga_communicator_api_scopes', [ 'https://www.googleapis.com/auth/analytics.readonly' ] );
		$key    = $this->setting->service_key();
		if ( ! $key ) {
			throw new \Exception( __( 'Service key is not set.', 'ga-communicator' ), 500 );
		}
		$json = json_decode( $key, true );
		if ( ! $json ) {
			throw new \Exception( __( 'Invalid API service key.', 'ga-communicator' ), 500 );
		}
		$default = [
			'timeout'         => 30,
			'connect_timeout' => 5,
		];
		/**
		 * Filters timeout of API requests in seconds. Without them, PHP waits for the response endlessly.
		 *
		 * "connect_timeout" works only with the cURL extension. "timeout" works without it.
		 *
		 * @param array $timeout "timeout" is for the whole request, "connect_timeout" is for the connection.
		 */
		$timeout = wp_parse_args( apply_filters( 'ga_communicator_api_timeout', $default ), $default );
		$hash    = md5( wp_json_encode( [ $key, $scopes, $timeout ] ) );
		if ( ! isset( $this->clients[ $hash ] ) ) {
			$sa = new ServiceAccountCredentials( $scopes, $json );
			// Sign the token locally instead of requesting it to Google every time.
			// Official clients of Google also do this by default.
			$sa->useJwtAccessWithScope();
			$stack = HandlerStack::create();
			$stack->push( new AuthTokenMiddleware( $sa ) );
			$this->clients[ $hash ] = new Client( [
				'handler'         => $stack,
				'base_uri'        => 'https://www.googleapis.com',
				'auth'            => 'google_auth',
				'timeout'         => $timeout['timeout'],
				'connect_timeout' => $timeout['connect_timeout'],
			] );
		}
		return $this->clients[ $hash ];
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
				return $this->get_client();
			case 'setting':
				return Settings::get_instance();
			default:
				return null;
		}
	}
}
