<?php
namespace ColorMeShop\Api;

/**
 * API の結果を transient に保存する
 *
 * 連携し直したときに古い結果を使わないよう, キーにアクセストークンのハッシュを含める
 */
class Api_Cache {
	const PREFIX = 'colormeshop_api_';

	/**
	 * @var string
	 */
	private $token_hash;

	/**
	 * @param string $token
	 */
	public function __construct( $token ) {
		$this->token_hash = md5( (string) $token );
	}

	/**
	 * @param string $key
	 * @return mixed 保存されていなければ false
	 */
	public function get( $key ) {
		return get_transient( $this->name( $key ) );
	}

	/**
	 * @param string $key
	 * @param mixed $value
	 * @param int $ttl
	 * @return void
	 */
	public function set( $key, $value, $ttl ) {
		set_transient( $this->name( $key ), $value, $ttl );
	}

	/**
	 * @param string $key
	 * @return string
	 */
	private function name( $key ) {
		return self::PREFIX . md5( $this->token_hash . $key );
	}
}
