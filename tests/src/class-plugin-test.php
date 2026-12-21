<?php
namespace ColorMeShop;

class Plugin_Test extends \WP_UnitTestCase {
	/**
	 * @test
	 */
	public function add_query_vars() {
		$plugin = new Plugin;
		$query_vars = $plugin->add_query_vars( [] );

		$this->assertContains( 'colorme_item', $query_vars );
		$this->assertContains( 'colorme_page', $query_vars );
		$this->assertContains( 'category_id_big', $query_vars );
		$this->assertContains( 'category_id_small', $query_vars );
		$this->assertContains( 'offset', $query_vars );
		$this->assertContains( 'page_no', $query_vars );
	}

	/**
	 * Guzzle の通信処理のクラスを php-vcr が差し替えたあとに読み込ませるため, カセットを指定する
	 *
	 * @test
	 * @vcr plugin/show_items.yml
	 */
	public function http_client_gives_up_before_php_time_limit() {
		$client = _get_container()['http_client'];

		$this->assertSame( 3, $client->getConfig( 'connect_timeout' ) );
		$this->assertSame( 10, $client->getConfig( 'timeout' ) );
	}

	/**
	 * @test
	 */
	public function services_calling_api_use_http_client() {
		$container                = _get_container();
		$http_client              = $this->createMock( \GuzzleHttp\ClientInterface::class );
		$container['http_client'] = $http_client;
		$product_api              = $container['api.product_api'];

		$this->assertSame( $http_client, $this->get_property( $product_api, 'http_client' ) );
		$this->assertSame( $http_client, $this->get_property( $this->get_property( $product_api->swagger_api, 'api' ), 'client' ) );
		$this->assertSame( $http_client, $this->get_property( $this->get_property( $container['swagger.api.shop'], 'api' ), 'client' ) );
		$this->assertSame( $http_client, $this->get_property( $this->get_property( $container['swagger.api.category'], 'api' ), 'client' ) );
	}

	/**
	 * @test
	 */
	public function services_calling_api_use_api_cache() {
		$container   = _get_container();
		$product_api = $container['api.product_api'];

		$this->assertSame( $container['api_cache'], $this->get_property( $product_api, 'cache' ) );
		$this->assertSame( $container['api_cache'], $this->get_property( $product_api->swagger_api, 'cache' ) );
		$this->assertSame( $container['api_cache'], $this->get_property( $container['swagger.api.shop'], 'cache' ) );
		$this->assertSame( $container['api_cache'], $this->get_property( $container['swagger.api.category'], 'cache' ) );
	}

	/**
	 * @param object $object
	 * @param string $name
	 * @return mixed
	 */
	private function get_property( $object, $name ) {
		$prop = new \ReflectionProperty( get_class( $object ), $name );
		$prop->setAccessible( true );

		return $prop->getValue( $object );
	}

	/**
	 * @test
	 * @vcr plugin/show_categories.yml
	 */
	public function handle_template_redirect_カテゴリ一覧を表示する() {
		$page = $this->factory->post->create_and_get( [
			'post_title' => 'テストページ',
			'post_type'  => 'page',
		] );
		$this->go_to( '/?page_id=' . $page->ID );

		_get_container()['model.setting']->update( [
			'product_page_id' => $page->ID,
		] );
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_page=categories' );

		$plugin = new Plugin;
		$plugin->handle_template_redirect();

		// - API のレスポンスで返ってくるカテゴリへのリンクが含まれていること
		$regex = <<<__EOS__
#
.*<a href="http://example.org/\?page_id={$page->ID}&colorme_page=items&category_id_big=2131603">.*
[\s\S]*<a href="http://example.org/\?page_id={$page->ID}&colorme_page=items&category_id_big=2131603&category_id_small=1">.*
[\s\S]*<a href="http://example.org/\?page_id={$page->ID}&colorme_page=items&category_id_big=2143688">.*
#
__EOS__;
		$this->expectOutputRegex( $regex );
		the_post();
		the_content();
	}

	/**
	 * @test
	 * @vcr plugin/show_items.yml
	 */
	public function handle_template_redirect_商品一覧を表示する() {
		$page = $this->factory->post->create_and_get( [
			'post_title' => 'テストページ',
			'post_type'  => 'page',
		] );
		$this->go_to( '/?page_id=' . $page->ID );

		_get_container()['model.setting']->update( [
			'product_page_id' => $page->ID,
		] );
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_page=items' );

		$plugin = new Plugin;
		$plugin->handle_template_redirect();

		// - API のレスポンスで返ってくる商品の詳細ページへのリンクが含まれていること
		// - 最初と最後の商品だけチェック
		$regex = <<<__EOS__
#
.*<a href="http://example\.org/\?page_id={$page->ID}&colorme_item=118849164">
[\s\S]*<a href="http://example\.org/\?page_id={$page->ID}&colorme_item=118849098">.*
#
__EOS__;
		$this->expectOutputRegex( $regex );
		the_post();
		the_content();
	}

	/**
	 * @test
	 * @dataProvider list_pages_and_api_errors
	 */
	public function handle_template_redirect_shows_empty_content_when_api_fails( $colorme_page, $service, $method, $exception ) {
		$page = $this->factory->post->create_and_get(
			array(
				'post_title' => 'テストページ',
				'post_type'  => 'page',
			)
		);
		$plugin    = new Plugin();
		$container = ( new \ReflectionClass( $plugin ) )->getProperty( 'container' );
		$container->setAccessible( true );
		$api = $this->getMockBuilder( $service['class'] )->disableOriginalConstructor()->getMock();
		$api->method( $method )->willThrowException( $exception );
		$container->getValue( $plugin )[ $service['name'] ] = $api;
		$container->getValue( $plugin )['model.setting']->update(
			array(
				'product_page_id' => $page->ID,
			)
		);
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_page=' . $colorme_page );
		$plugin->handle_template_redirect();
		$level = ob_get_level();

		$content = apply_filters( 'the_content', '' );

		$this->assertSame( '', $content );
		$this->assertSame( $level, ob_get_level() );
	}

	public function list_pages_and_api_errors() {
		$product_api  = array(
			'name'  => 'api.product_api',
			'class' => \ColorMeShop\Api\Product_Api::class,
		);
		$category_api = array(
			'name'  => 'swagger.api.category',
			'class' => \ColorMeShop\Swagger\Api\CategoryApi::class,
		);

		return array(
			'商品一覧で API への接続に失敗したとき'     => array( 'items', $product_api, 'paginate', new \RuntimeException( '商品情報取得に失敗しました.' ) ),
			'カテゴリー一覧で API がエラーを返したとき' => array( 'categories', $category_api, 'getProductCategories', new \ColorMeShop\Swagger\ApiException( 'Too Many Requests', 429 ) ),
		);
	}

	/**
	 * @test
	 * @dataProvider sitemap_offsets_not_in_index
	 */
	public function handle_template_redirect_returns_404_without_fetching_products_when_sitemap_offset_is_not_in_index( $offset ) {
		$page = $this->factory->post->create_and_get(
			array(
				'post_title' => 'テストページ',
				'post_type'  => 'page',
			)
		);
		$plugin    = new Plugin();
		$container = ( new \ReflectionClass( $plugin ) )->getProperty( 'container' );
		$container->setAccessible( true );
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->method( 'total' )->willReturn( 2000 );
		$product_api->expects( $this->never() )->method( 'fetch_with_callback' );
		$container->getValue( $plugin )['api.product_api'] = $product_api;
		$container->getValue( $plugin )['model.setting']->update(
			array(
				'product_page_id' => $page->ID,
			)
		);
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_page=sitemap&offset=' . rawurlencode( $offset ) );

		$plugin->handle_template_redirect();

		$this->assertTrue( is_404() );
		$this->assertFalse( apply_filters( 'redirect_canonical', 'http://example.com/', 'http://example.com/sitemap.xml' ) );
	}

	/**
	 * @test
	 */
	public function filter_title_returns_title_unchanged_when_product_is_not_public() {
		$page = $this->factory->post->create_and_get(
			array(
				'post_title' => 'テストページ',
				'post_type'  => 'page',
			)
		);
		$plugin    = new Plugin();
		$container = ( new \ReflectionClass( $plugin ) )->getProperty( 'container' );
		$container->setAccessible( true );
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->method( 'fetch' )->willThrowException( new \ColorMeShop\Swagger\ApiException( '公開されていない商品です', 404 ) );
		$container->getValue( $plugin )['api.product_api'] = $product_api;
		$container->getValue( $plugin )['model.setting']->update(
			array(
				'product_page_id' => $page->ID,
			)
		);
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_item=123' );

		$actual = $plugin->filter_title( array( 'title' => 'テストページ' ) );

		$this->assertSame( array( 'title' => 'テストページ' ), $actual );
	}

	/**
	 * @test
	 * @dataProvider fetch_errors_and_404
	 */
	public function handle_template_redirect_returns_404_only_when_product_is_not_found( $exception, $is_404 ) {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->method( 'fetch' )->willThrowException( $exception );
		list( $plugin, $page ) = $this->create_plugin_for_product_page( $product_api );
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_item=123' );

		$plugin->handle_template_redirect();

		$this->assertSame( $is_404, is_404() );
	}

	public function fetch_errors_and_404() {
		return array(
			'存在しないか公開されていない商品' => array( new \ColorMeShop\Swagger\ApiException( '公開されていない商品です', 404 ), true ),
			'API の回数制限'                   => array( new \ColorMeShop\Swagger\ApiException( 'Too Many Requests', 429 ), false ),
			'API に接続できない'               => array( new \RuntimeException( '商品情報取得に失敗しました.' ), false ),
		);
	}

	/**
	 * @test
	 */
	public function handle_template_redirect_does_not_fetch_product_when_product_is_not_specified() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->never() )->method( 'fetch' );
		list( $plugin, $page ) = $this->create_plugin_for_product_page( $product_api );
		$this->go_to( '/?page_id=' . $page->ID );

		$plugin->handle_template_redirect();

		$this->assertFalse( is_404() );
	}

	/**
	 * @param \ColorMeShop\Api\Product_Api $product_api
	 * @return array
	 */
	private function create_plugin_for_product_page( $product_api ) {
		$page      = $this->factory->post->create_and_get(
			array(
				'post_title' => 'テストページ',
				'post_type'  => 'page',
			)
		);
		$plugin    = new Plugin();
		$container = ( new \ReflectionClass( $plugin ) )->getProperty( 'container' );
		$container->setAccessible( true );
		$container->getValue( $plugin )['api.product_api'] = $product_api;
		$container->getValue( $plugin )['model.setting']->update(
			array(
				'product_page_id' => $page->ID,
			)
		);

		return array( $plugin, $page );
	}

	public function sitemap_offsets_not_in_index() {
		return array(
			'greater than total' => array( '3000' ),
			'not multiple'       => array( '50' ),
			'non numeric'        => array( 'abc' ),
		);
	}

	/**
	 * @test
	 * @dataProvider invalid_items_queries
	 */
	public function handle_template_redirect_returns_404_without_fetching_products_when_items_query_is_invalid( $query ) {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->never() )->method( 'paginate' );
		list( $plugin, $page ) = $this->create_plugin_with_product_api( $product_api );
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_page=items&' . $query );

		$plugin->handle_template_redirect();

		$this->assertTrue( is_404() );
	}

	public function invalid_items_queries() {
		return array(
			'ページ番号が 0'                => array( 'page_no=0' ),
			'ページ番号が負の数'            => array( 'page_no=-5' ),
			'ページ番号が指数表記'          => array( 'page_no=1e3' ),
			'ページ番号に文字が混ざる'      => array( 'page_no=2abc' ),
			'ページ番号が上限を超える'      => array( 'page_no=99999999999999999999' ),
			'大カテゴリー ID に文字が混ざる' => array( 'category_id_big=1%20OR%201%3D1' ),
			'小カテゴリー ID が負の数'      => array( 'category_id_big=1&category_id_small=-1' ),
		);
	}

	/**
	 * @test
	 * @dataProvider items_pages_and_404
	 */
	public function handle_template_redirect_returns_404_when_page_no_is_after_last_page( $page_no, $is_404 ) {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->method( 'paginate' )->willReturn(
			new Paginator(
				array(),
				array(
					'products' => array(),
					'meta'     => array(
						'total'  => 15,
						'limit'  => 10,
						'offset' => 0,
					),
				),
				'',
				'items',
				$page_no
			)
		);
		list( $plugin, $page ) = $this->create_plugin_with_product_api( $product_api );
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_page=items&page_no=' . $page_no );

		$plugin->handle_template_redirect();

		$this->assertSame( $is_404, is_404() );
	}

	public function items_pages_and_404() {
		return array(
			'最後のページ'           => array( '2', false ),
			'最後のページより先'     => array( '3', true ),
		);
	}

	/**
	 * @test
	 */
	public function handle_template_redirect_does_not_return_404_when_api_is_unavailable() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->method( 'paginate' )->willThrowException( new \RuntimeException( '商品情報取得に失敗しました.' ) );
		list( $plugin, $page ) = $this->create_plugin_with_product_api( $product_api );
		$this->go_to( '/?page_id=' . $page->ID . '&colorme_page=items&page_no=2' );

		$plugin->handle_template_redirect();

		$this->assertFalse( is_404() );
	}

	/**
	 * @param \ColorMeShop\Api\Product_Api $product_api
	 * @return array
	 */
	private function create_plugin_with_product_api( $product_api ) {
		$page      = $this->factory->post->create_and_get(
			array(
				'post_title' => 'テストページ',
				'post_type'  => 'page',
			)
		);
		$plugin    = new Plugin();
		$container = ( new \ReflectionClass( $plugin ) )->getProperty( 'container' );
		$container->setAccessible( true );
		$container->getValue( $plugin )['api.product_api'] = $product_api;
		$container->getValue( $plugin )['model.setting']->update(
			array(
				'product_page_id' => $page->ID,
			)
		);

		return array( $plugin, $page );
	}
}
