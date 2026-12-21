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
			->willReturn( array( 'product' => array( 'id' => 123, 'display_state' => 'showing' ) ) );
		$product_api = new Product_Api( null, $swagger_api );

		$actual = $product_api->fetch( '123' );

		$this->assertSame( array( 'product' => array( 'id' => 123, 'display_state' => 'showing' ) ), $actual );
	}

	/**
	 * @test
	 * @dataProvider public_display_states
	 */
	public function fetch_returns_product_when_display_state_is_public_to_non_members( $display_state ) {
		$product_api = $this->create_product_api_returning( $display_state );

		$actual = $product_api->fetch( '123' );

		$this->assertSame( $display_state, $actual['product']['display_state'] );
	}

	public function public_display_states() {
		return array(
			array( 'showing' ),
			array( 'sale_for_members' ),
		);
	}

	/**
	 * @test
	 * @dataProvider non_public_display_states
	 */
	public function fetch_throws_not_found_when_display_state_is_not_public_to_non_members( $display_state ) {
		$product_api = $this->create_product_api_returning( $display_state );

		$this->expectException( \ColorMeShop\Swagger\ApiException::class );
		$this->expectExceptionCode( 404 );

		$product_api->fetch( '123' );
	}

	public function non_public_display_states() {
		return array(
			array( 'hidden' ),
			array( 'showing_for_members' ),
			array( null ),
		);
	}

	/**
	 * @param string|null $display_state
	 * @return Product_Api
	 */
	private function create_product_api_returning( $display_state ) {
		$swagger_api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$swagger_api->method( 'getProduct' )->willReturn(
			array(
				'product' => array(
					'id'            => 123,
					'display_state' => $display_state,
				),
			)
		);

		return new Product_Api( null, $swagger_api );
	}

	/**
	 * @test
	 * @dataProvider paginate_responses_and_api_calls
	 */
	public function paginate_saves_response_only_when_products_exist( $body, $api_calls ) {
		$http_client = $this->createMock( \GuzzleHttp\ClientInterface::class );
		$http_client->expects( $this->exactly( $api_calls ) )
			->method( 'send' )
			->willReturnCallback(
				function () use ( $body ) {
					return new \GuzzleHttp\Psr7\Response( 200, array(), $body );
				}
			);
		$swagger_api = $this->createMock( \ColorMeShop\Swagger\Api\ProductApi::class );
		$swagger_api->method( 'getConfig' )->willReturn( new \ColorMeShop\Swagger\Configuration() );
		$factory = $this->createMock( \ColorMeShop\Paginator_Factory::class );
		$factory->expects( $this->exactly( 2 ) )->method( 'make' )->with( array( 'limit' => 10 ), json_decode( $body, true ) );
		$product_api = new Product_Api( $factory, $swagger_api, $http_client, new Api_Cache( 'token' ) );

		$product_api->paginate( array( 'limit' => 10 ) );
		$product_api->paginate( array( 'limit' => 10 ) );
	}

	public function paginate_responses_and_api_calls() {
		return array(
			'商品がある'     => array( '{"products":[{"id":1}],"meta":{"total":1,"limit":10,"offset":0}}', 1 ),
			'商品が 0 件'    => array( '{"products":[],"meta":{"total":0,"limit":10,"offset":0}}', 2 ),
		);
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
