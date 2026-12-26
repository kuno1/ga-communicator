<?php

use Kunoichi\GaCommunicator;

/**
 * Mock API responses under the real client.
 *
 * @package kunoichi
 */
trait ApiMock {

	/**
	 * Create an instance of a Guzzle class, prefixed or not.
	 *
	 * @param string $class_name Class name under GuzzleHttp namespace.
	 * @param mixed  ...$args    Constructor arguments.
	 *
	 * @return object
	 */
	private function guzzle( $class_name, ...$args ) {
		$class_name = $this->vendor_class( 'GuzzleHttp\\' . $class_name );
		return new $class_name( ...$args );
	}

	/**
	 * Get class name of a dependency, prefixed or not.
	 *
	 * @param string $class_name Class name.
	 *
	 * @return string
	 */
	private function vendor_class( $class_name ) {
		$prefixed = 'GaCommunicatorVendor\\' . $class_name;
		return class_exists( $prefixed ) ? $prefixed : $class_name;
	}

	/**
	 * Generate a dummy service key and use it.
	 *
	 * @return callable Filter callback, to be removed when the key is no longer in use.
	 */
	private function use_dummy_key() {
		$pkey = openssl_pkey_new( [
			'private_key_bits' => 2048,
			'private_key_type' => OPENSSL_KEYTYPE_RSA,
		] );
		openssl_pkey_export( $pkey, $private_key );
		$callback = function () use ( $private_key ) {
			return wp_json_encode( [
				'type'         => 'service_account',
				'client_email' => 'test@example.com',
				'private_key'  => $private_key,
			] );
		};
		add_filter( 'ga_communicator_predefined_key', $callback );
		return $callback;
	}

	/**
	 * Set results which the current API client receives.
	 *
	 * @param object[] $results Responses or exceptions.
	 *
	 * @return object Mock handler.
	 */
	private function mock_api( array $results ) {
		$handler = $this->guzzle( 'Handler\\MockHandler', $results );
		GaCommunicator::get_instance()->client->getConfig( 'handler' )->setHandler( $handler );
		return $handler;
	}
}
