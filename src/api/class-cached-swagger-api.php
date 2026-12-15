<?php
namespace ColorMeShop\Api;

use ColorMeShop\Swagger\ApiException;

/**
 * Swagger のクライアントの結果を, メソッドごとに決めた秒数だけ使い回す
 */
class Cached_Swagger_Api {
	/**
	 * 存在しない ID で何度もアクセスされても API を呼ばないよう, 見つからなかったことも短く覚えておく
	 */
	const NOT_FOUND_TTL = MINUTE_IN_SECONDS;

	/**
	 * @var object
	 */
	private $api;

	/**
	 * @var Api_Cache
	 */
	private $cache;

	/**
	 * @var int[] メソッド名と, 結果を使い回す秒数
	 */
	private $ttls;

	/**
	 * @param object $api
	 * @param Api_Cache $cache
	 * @param int[] $ttls
	 */
	public function __construct( $api, Api_Cache $cache, array $ttls ) {
		$this->api   = $api;
		$this->cache = $cache;
		$this->ttls  = $ttls;
	}

	/**
	 * @param string $method
	 * @param array $args
	 * @return mixed
	 * @throws ApiException
	 */
	public function __call( $method, $args ) {
		if ( ! isset( $this->ttls[ $method ] ) ) {
			return call_user_func_array( array( $this->api, $method ), $args );
		}

		$key    = $method . wp_json_encode( $args );
		$cached = $this->cache->get( $key );
		if ( is_array( $cached ) && array_key_exists( 'response', $cached ) ) {
			return $cached['response'];
		}
		if ( is_array( $cached ) && isset( $cached['not_found'] ) ) {
			throw new ApiException( $cached['not_found'], 404 );
		}

		try {
			$response = call_user_func_array( array( $this->api, $method ), $args );
		} catch ( ApiException $e ) {
			if ( 404 === $e->getCode() ) {
				$this->cache->set( $key, array( 'not_found' => $e->getMessage() ), self::NOT_FOUND_TTL );
			}
			throw $e;
		}
		$this->cache->set( $key, array( 'response' => $response ), $this->ttls[ $method ] );

		return $response;
	}
}
