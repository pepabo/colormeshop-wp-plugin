<?php
namespace ColorMeShop\Api;

class Product_Api_Test extends \WP_UnitTestCase {
	/**
	 * @test
	 */
	public function drop_invalid_category_ids_keeps_numeric_ids() {
		$params = array(
			'category_id_big'   => '123',
			'category_id_small' => 4,
			'limit'             => 10,
		);

		$actual = Product_Api::drop_invalid_category_ids( $params );

		$this->assertSame( $params, $actual );
	}

	/**
	 * @test
	 * @dataProvider non_numeric_ids
	 */
	public function drop_invalid_category_ids_removes_non_numeric_ids( $id ) {
		$params = array(
			'category_id_big'   => $id,
			'category_id_small' => $id,
			'limit'             => 10,
		);

		$actual = Product_Api::drop_invalid_category_ids( $params );

		$this->assertSame( array( 'limit' => 10 ), $actual );
	}

	/**
	 * @test
	 * @dataProvider non_numeric_ids
	 */
	public function fetch_throws_not_found_without_calling_api_when_product_id_is_not_numeric( $id ) {
		$swagger_api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$swagger_api->expects( $this->never() )->method( 'getProduct' );
		$product_api = new Product_Api( null, $swagger_api );

		$this->expectException( \ColorMeShop\Swagger\ApiException::class );
		$this->expectExceptionCode( 404 );

		$product_api->fetch( $id );
	}

	/**
	 * @test
	 */
	public function fetch_calls_api_when_product_id_is_numeric() {
		$swagger_api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$swagger_api->expects( $this->once() )
			->method( 'getProduct' )
			->with( '123' )
			->willReturn( array( 'product' => array( 'id' => 123 ) ) );
		$product_api = new Product_Api( null, $swagger_api );

		$actual = $product_api->fetch( '123' );

		$this->assertSame( array( 'product' => array( 'id' => 123 ) ), $actual );
	}

	/**
	 * @test
	 */
	public function paginate_uses_saved_response_for_same_params() {
		$http_client = $this->createMock( \GuzzleHttp\ClientInterface::class );
		$http_client->expects( $this->once() )
			->method( 'send' )
			->willReturn( new \GuzzleHttp\Psr7\Response( 200, array(), '{"products":[],"meta":{"total":0,"limit":10,"offset":0}}' ) );
		$swagger_api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$swagger_api->method( 'getConfig' )->willReturn( new \ColorMeShop\Swagger\Configuration() );
		$factory = $this->createMock( \ColorMeShop\Paginator_Factory::class );
		$factory->expects( $this->exactly( 2 ) )
			->method( 'make' )
			->with( array( 'limit' => 10 ), array( 'products' => array(), 'meta' => array( 'total' => 0, 'limit' => 10, 'offset' => 0 ) ) );
		$product_api = new Product_Api( $factory, $swagger_api, $http_client, new Api_Cache( 'token' ) );

		$product_api->paginate( array( 'limit' => 10 ) );
		$product_api->paginate( array( 'limit' => 10 ) );
	}

	public function non_numeric_ids() {
		return array(
			'contains SQL'           => array( '123 AND 1=1' ),
			'contains escaped quote' => array( "123\\'" ),
			'ends with newline'      => array( "123\n" ),
			'negative integer'       => array( -1 ),
			'array'                  => array( array( '123' ) ),
		);
	}
}
