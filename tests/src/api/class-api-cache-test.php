<?php
namespace ColorMeShop\Api;

class Api_Cache_Test extends \WP_UnitTestCase {
	/**
	 * @test
	 */
	public function get_returns_false_when_nothing_is_saved() {
		$cache = new Api_Cache( 'token' );

		$this->assertFalse( $cache->get( 'key' ) );
	}

	/**
	 * @test
	 */
	public function get_returns_saved_value() {
		$cache = new Api_Cache( 'token' );
		$cache->set( 'key', array( 'id' => 1 ), 60 );

		$this->assertSame( array( 'id' => 1 ), $cache->get( 'key' ) );
	}

	/**
	 * @test
	 */
	public function get_does_not_return_value_saved_with_other_token() {
		( new Api_Cache( 'old_token' ) )->set( 'key', array( 'id' => 1 ), 60 );

		$this->assertFalse( ( new Api_Cache( 'new_token' ) )->get( 'key' ) );
	}
}
