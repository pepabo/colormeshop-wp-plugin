<?php
namespace ColorMeShop\Api;

use ColorMeShop\Swagger\ApiException;

class Cached_Swagger_Api_Test extends \WP_UnitTestCase {
	/**
	 * @test
	 */
	public function call_returns_saved_response_without_calling_api_again() {
		$api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$api->expects( $this->once() )->method( 'getProduct' )->with( '123' )->willReturn( array( 'product' => array( 'id' => 123 ) ) );
		$cached = new Cached_Swagger_Api( $api, new Api_Cache( 'token' ), array( 'getProduct' => 60 ) );

		$cached->getProduct( '123' );
		$actual = $cached->getProduct( '123' );

		$this->assertSame( array( 'product' => array( 'id' => 123 ) ), $actual );
	}

	/**
	 * @test
	 */
	public function call_saves_response_for_each_argument() {
		$api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$api->expects( $this->exactly( 2 ) )->method( 'getProduct' )->willReturn( array() );
		$cached = new Cached_Swagger_Api( $api, new Api_Cache( 'token' ), array( 'getProduct' => 60 ) );

		$cached->getProduct( '123' );
		$cached->getProduct( '456' );
	}

	/**
	 * @test
	 */
	public function call_does_not_save_response_of_method_without_ttl() {
		$api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$api->expects( $this->exactly( 2 ) )->method( 'getConfig' )->willReturn( null );
		$cached = new Cached_Swagger_Api( $api, new Api_Cache( 'token' ), array( 'getProduct' => 60 ) );

		$cached->getConfig();
		$cached->getConfig();
	}

	/**
	 * @test
	 */
	public function call_throws_not_found_without_calling_api_again_when_api_returned_not_found() {
		$api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$api->expects( $this->once() )->method( 'getProduct' )->willThrowException( new ApiException( 'Not Found', 404 ) );
		$cached = new Cached_Swagger_Api( $api, new Api_Cache( 'token' ), array( 'getProduct' => 60 ) );
		try {
			$cached->getProduct( '123' );
		} catch ( ApiException $e ) {
			$this->assertSame( 404, $e->getCode() );
		}

		$this->expectException( ApiException::class );
		$this->expectExceptionCode( 404 );

		$cached->getProduct( '123' );
	}

	/**
	 * @test
	 */
	public function call_calls_api_again_when_api_returned_error_other_than_not_found() {
		$api = $this->createMock( \ColorMeShop\Swagger\Api\ShopApi::class );
		$api->expects( $this->exactly( 2 ) )->method( 'getShop' )->willThrowException( new ApiException( 'Too Many Requests', 429 ) );
		$cached = new Cached_Swagger_Api( $api, new Api_Cache( 'token' ), array( 'getShop' => 60 ) );

		foreach ( array( 1, 2 ) as $i ) {
			try {
				$cached->getShop();
			} catch ( ApiException $e ) {
				$this->assertSame( 429, $e->getCode() );
			}
		}
	}
}
