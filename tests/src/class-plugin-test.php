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

	public function sitemap_offsets_not_in_index() {
		return array(
			'greater than total' => array( '3000' ),
			'not multiple'       => array( '50' ),
			'non numeric'        => array( 'abc' ),
		);
	}
}
