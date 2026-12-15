<?php
namespace ColorMeShop;

class Paginator_Test extends \WP_UnitTestCase {
	private $paginator;

	public function setUp() {
		parent::setUp();
		$this->paginator = new Paginator(
			[
				'limit' => 10,
				'offset' => 100,
			],
			[
				'products' => [
					[
						'id' => 1,
					],
					[
						'id' => 2,
					],
				],
				'meta' => [
					'total' => 10000,
					'limit' => 10,
					'offset' => 100,
				],
			],
			'https://example.com/shop/',
			'items',
			2
		);
	}

	/**
	 * @test
	 */
	public function links() {
		$expected = <<<__EOS__
<ul class='page-numbers'>
	<li><a class="prev page-numbers" href="http://example.org/">&laquo;</a></li>
	<li><a class="page-numbers" href="http://example.org/">1</a></li>
	<li><span aria-current="page" class="page-numbers current">2</span></li>
	<li><a class="page-numbers" href="http://example.org/?page_no=3">3</a></li>
	<li><a class="page-numbers" href="http://example.org/?page_no=4">4</a></li>
	<li><span class="page-numbers dots">&hellip;</span></li>
	<li><a class="page-numbers" href="http://example.org/?page_no=1000">1,000</a></li>
	<li><a class="next page-numbers" href="http://example.org/?page_no=3">&raquo;</a></li>
</ul>

__EOS__;

		$this->assertSame( $expected, (string) $this->paginator->links() );
	}

	/**
	 * @test
	 */
	public function data() {
		$this->assertSame( [
			[
				'id' => 1,
			],
			[
				'id' => 2,
			],
		], $this->paginator->data() );
	}

	/**
	 * @test
	 * @dataProvider page_nos
	 */
	public function page_no_returns_page_number_within_range( $value, $expected ) {
		$this->assertSame( $expected, Paginator::page_no( $value ) );
	}

	public function page_nos() {
		return array(
			'1'                     => array( '1', 1 ),
			'2'                     => array( '2', 2 ),
			'整数'                  => array( 3, 3 ),
			'上限'                  => array( '100000', 100000 ),
			'上限を超える'          => array( '100001', 1 ),
			'整数の範囲を超える'    => array( '99999999999999999999', 1 ),
			'空'                    => array( '', 1 ),
			'0'                     => array( '0', 1 ),
			'負の数'                => array( '-5', 1 ),
			'先頭が 0'              => array( '01', 1 ),
			'指数表記'              => array( '1e3', 1 ),
			'16 進数'               => array( '0x10', 1 ),
			'数字のあとに文字'      => array( '2abc', 1 ),
			'配列'                  => array( array( '2' ), 1 ),
			'null'                  => array( null, 1 ),
		);
	}

	/**
	 * @test
	 */
	public function links_treats_invalid_page_no_as_first_page() {
		$paginator = new Paginator(
			array(),
			array(
				'products' => array(),
				'meta'     => array(
					'total'  => 30,
					'limit'  => 10,
					'offset' => 0,
				),
			),
			'https://example.com/shop/',
			'items',
			'-5'
		);

		$this->assertContains( '<span aria-current="page" class="page-numbers current">1</span>', (string) $paginator->links() );
	}

	/**
	 * @test
	 */
	public function total() {
		$this->assertSame( 10000, $this->paginator->total() );
	}
}
