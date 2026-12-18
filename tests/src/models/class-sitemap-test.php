<?php
namespace ColorMeShop\Models;

class Sitemap_Test extends \WP_UnitTestCase {
	/**
	 * ネットショップ用 固定ページID
	 *
	 * @var int
	 */
	private $product_page_id;

	/**
	 * ネットショップ用 固定ページID
	 * (パーマリンクを http://xxx.xxx/xxx/ の形式に変更している)
	 *
	 * @var int
	 */
	private $permalink_customized_product_page_id;

	public function setUp() {
		parent::setUp();
		$this->product_page_id = _create_product_page();
		$this->permalink_customized_product_page_id = _create_product_page_with_customized_permalink();
	}

	/**
	 * @test
	 * @vcr models/sitemap/output_index_default_permalink.yml
	 */
	public function output_index_商品ページのパーマリンクがデフォルトの場合() {
		$expected = <<<__EOS__
<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap>
    <loc>http://example.org/?page_id={$this->product_page_id}&amp;colorme_page=sitemap&amp;offset=0</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/?page_id={$this->product_page_id}&amp;colorme_page=sitemap&amp;offset=1000</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/?page_id={$this->product_page_id}&amp;colorme_page=sitemap&amp;offset=2000</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/?page_id={$this->product_page_id}&amp;colorme_page=sitemap&amp;offset=3000</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/?page_id={$this->product_page_id}&amp;colorme_page=sitemap&amp;offset=4000</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/?page_id={$this->product_page_id}&amp;colorme_page=sitemap&amp;offset=5000</loc>
  </sitemap>
</sitemapindex>

__EOS__;

		$container = _get_container();
		$container['model.setting']->update( [
			'product_page_id' => $this->product_page_id,
		] );
		$sitemap = $container['model.sitemap'];
		$this->assertSame( $expected, $sitemap->generate_index() );
	}

	/**
	 * @test
	 * @vcr models/sitemap/output_index_customized_permalink.yml
	 */
	public function output_index_商品ページのパーマリンクがカスタマイズされている場合() {
		$expected = <<<__EOS__
<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap>
    <loc>http://example.org/shop/sitemap.xml?offset=0</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/shop/sitemap.xml?offset=1000</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/shop/sitemap.xml?offset=2000</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/shop/sitemap.xml?offset=3000</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/shop/sitemap.xml?offset=4000</loc>
  </sitemap>
  <sitemap>
    <loc>http://example.org/shop/sitemap.xml?offset=5000</loc>
  </sitemap>
</sitemapindex>

__EOS__;

		$container = _get_container();
		$container['model.setting']->update( [
			'product_page_id' => $this->permalink_customized_product_page_id,
		] );
		$sitemap = $container['model.sitemap'];
		$this->assertSame( $expected, $sitemap->generate_index() );
	}

	/**
	 * @test
	 * @vcr models/sitemap/output_default_permalink.yml
	 */
	public function output_商品ページのパーマリンクがデフォルトの場合() {
		// URL パラメータに colorme_item を追加する
		$expected = <<<__EOS__
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>http://example.org/?page_id={$this->product_page_id}&amp;colorme_item=118515509</loc>
    <lastmod>2017-05-30T05:45:30+00:00</lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.5</priority>
  </url>
  <url>
    <loc>http://example.org/?page_id={$this->product_page_id}&amp;colorme_item=117182895</loc>
    <lastmod>2017-06-05T01:23:54+00:00</lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.5</priority>
  </url>
</urlset>

__EOS__;

		$container = _get_container();
		$container['model.setting']->update( [
			'product_page_id' => $this->product_page_id,
		] );
		$sitemap = $container['model.sitemap'];
		$this->assertSame( $expected, $sitemap->generate( 0 ) );
	}

	/**
	 * @test
	 * @vcr models/sitemap/output_customized_permalink.yml
	 */
	public function output_商品ページのパーマリンクがカスタマイズされている場合() {
		// URL パラメータを追加する
		$expected = <<<__EOS__
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>http://example.org/shop/?colorme_item=118515509</loc>
    <lastmod>2017-05-30T05:45:30+00:00</lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.5</priority>
  </url>
  <url>
    <loc>http://example.org/shop/?colorme_item=117182895</loc>
    <lastmod>2017-06-05T01:23:54+00:00</lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.5</priority>
  </url>
</urlset>

__EOS__;

		$container = _get_container();
		$container['model.setting']->update( [
			'product_page_id' => $this->permalink_customized_product_page_id,
		] );
		$sitemap = $container['model.sitemap'];
		$this->assertSame( $expected, $sitemap->generate( 0 ) );
	}

	/**
	 * @test
	 * @vcr models/sitemap/output_more_than_50_items.yml
	 */
	public function output_商品数50以上の場合() {
		$container = _get_container();
		$container['model.setting']->update( [
			'product_page_id' => $this->permalink_customized_product_page_id,
		] );
		$sitemap = $container['model.sitemap'];

		$matches = [];
		preg_match_all( '#<loc>http://example\.org/shop/\?colorme_item=[0-9]+</loc>#', $sitemap->generate( 0 ), $matches );
		$this->assertCount( 101, $matches[0] );
	}

	/**
	 * @test
	 */
	public function generate_index_does_not_call_api_again_when_called_twice() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->once() )->method( 'total' )->willReturn( 1500 );
		$sitemap = $this->create_sitemap( $product_api );

		$first  = $sitemap->generate_index();
		$second = $sitemap->generate_index();

		$this->assertSame( $first, $second );
	}

	/**
	 * @test
	 */
	public function generate_index_calls_api_again_when_previous_call_failed() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->exactly( 2 ) )->method( 'total' )->will(
			$this->onConsecutiveCalls(
				$this->throwException( new \RuntimeException( 'API error' ) ),
				1500
			)
		);
		$sitemap = $this->create_sitemap( $product_api );
		try {
			$sitemap->generate_index();
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'API error', $e->getMessage() );
		}

		$actual = $sitemap->generate_index();

		$this->assertContains( 'offset=1000', $actual );
	}

	/**
	 * @test
	 */
	public function generate_does_not_call_api_again_when_called_twice_with_same_offset() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->once() )->method( 'fetch_with_callback' );
		$sitemap = $this->create_sitemap( $product_api );

		$first  = $sitemap->generate( 1000 );
		$second = $sitemap->generate( 1000 );

		$this->assertSame( $first, $second );
	}

	/**
	 * @test
	 */
	public function generate_calls_api_for_each_offset_when_offsets_differ() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->exactly( 2 ) )->method( 'fetch_with_callback' )->withConsecutive(
			array( $this->anything(), 0, Sitemap::NUMBER_OF_ITEM_URLS_PER_PAGE ),
			array( $this->anything(), 1000, Sitemap::NUMBER_OF_ITEM_URLS_PER_PAGE )
		);
		$sitemap = $this->create_sitemap( $product_api );

		$sitemap->generate( 0 );
		$sitemap->generate( 1000 );
	}

	/**
	 * @test
	 * @dataProvider offsets_in_index
	 */
	public function is_valid_offset_returns_true_when_offset_is_listed_in_index( $offset ) {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->method( 'total' )->willReturn( 2000 );
		$sitemap = $this->create_sitemap( $product_api );

		$actual = $sitemap->is_valid_offset( $offset );

		$this->assertTrue( $actual );
	}

	public function offsets_in_index() {
		return array(
			'zero'           => array( '0' ),
			'multiple'       => array( '1000' ),
			'equal to total' => array( '2000' ),
			'integer'        => array( 1000 ),
		);
	}

	/**
	 * @test
	 * @dataProvider offsets_not_in_index
	 */
	public function is_valid_offset_returns_false_when_offset_is_not_listed_in_index( $offset ) {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->method( 'total' )->willReturn( 2000 );
		$sitemap = $this->create_sitemap( $product_api );

		$actual = $sitemap->is_valid_offset( $offset );

		$this->assertFalse( $actual );
	}

	public function offsets_not_in_index() {
		return array(
			'greater than total'  => array( '3000' ),
			'not multiple'        => array( '50' ),
			'negative'            => array( '-1000' ),
			'leading zero'        => array( '01000' ),
			'exponent'            => array( '1e3' ),
			'trailing characters' => array( '1000abc' ),
			'leading space'       => array( ' 1000' ),
			'trailing newline'    => array( "1000\n" ),
			'non numeric'         => array( 'abc' ),
			'empty'               => array( '' ),
			'array'               => array( array( '1000' ) ),
		);
	}

	/**
	 * @test
	 */
	public function is_valid_offset_does_not_call_api_when_offset_is_malformed() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->never() )->method( 'total' );
		$sitemap = $this->create_sitemap( $product_api );

		$actual = $sitemap->is_valid_offset( 'abc' );

		$this->assertFalse( $actual );
	}

	/**
	 * @test
	 */
	public function is_valid_offset_does_not_call_api_when_index_is_already_generated() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->once() )->method( 'total' )->willReturn( 2000 );
		$sitemap = $this->create_sitemap( $product_api );
		$sitemap->generate_index();

		$actual = $sitemap->is_valid_offset( '3000' );

		$this->assertFalse( $actual );
	}

	/**
	 * @test
	 */
	public function is_valid_offset_calls_api_again_when_product_page_is_changed() {
		$product_api = $this->createMock( \ColorMeShop\Api\Product_Api::class );
		$product_api->expects( $this->exactly( 2 ) )->method( 'total' )->willReturnOnConsecutiveCalls( 2000, 0 );
		$this->create_sitemap( $product_api )->is_valid_offset( '1000' );

		$actual = $this->create_sitemap( $product_api, $this->permalink_customized_product_page_id )->is_valid_offset( '1000' );

		$this->assertFalse( $actual );
	}

	/**
	 * @param \ColorMeShop\Api\Product_Api $product_api
	 * @param int|null $product_page_id
	 * @return Sitemap
	 */
	private function create_sitemap( $product_api, $product_page_id = null ) {
		$container = _get_container();
		$container['model.setting']->update(
			array(
				'product_page_id' => null === $product_page_id ? $this->product_page_id : $product_page_id,
			)
		);

		return new Sitemap( $product_api, $container['url_builder'] );
	}
}
