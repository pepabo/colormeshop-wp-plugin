<?php
namespace ColorMeShop\Shortcodes\Cart;

class Button_Test extends \WP_UnitTestCase {
	public function setUp() {
		parent::setUp();

		$this->container = _get_container();
		$this->container['token'] = function ( $c ) {
			return 'dummy';
		};
	}

	/**
	 * @test
	 */
	public function name_ショートコード名を返す() {
		$this->assertSame( 'colormeshop_cart_button', Button::name() );
	}

	/**
	 * @test
	 * @vcr shortcodes/cart/button/script_tag.yml
	 */
	public function show_カートボタン用のscriptタグを返す() {
		$this->assertSame(
			'<script type="text/javascript" src="https://test.shop-pro.jp/?mode=cartjs&pid=123&style=basic&name=n&img=n&expl=n&stock=n&price=n&inq=n&sk=n" charset="euc-jp"></script>',
			Button::show(
				$this->container,
				[
					'product_id' => 123,
				],
				null,
				null
			)
		);
	}

	/**
	 * @test
	 * @vcr shortcodes/cart/button/style.yml
	 */
	public function show_styleを指定できる() {
		$this->assertSame(
			'<script type="text/javascript" src="https://test.shop-pro.jp/?mode=cartjs&pid=123&style=washi&name=n&img=n&expl=n&stock=n&price=n&inq=n&sk=n" charset="euc-jp"></script>',
			Button::show(
				$this->container,
				[
					'product_id' => 123,
					'style' => 'washi',
				],
				null,
				null
			)
		);
	}

	/**
	 * @test
	 * @dataProvider invalid_styles
	 */
	public function show_styleに英小文字と数字と下線以外を含む場合_空文字を返す( $style ) {
		$this->assertSame(
			'',
			Button::show(
				$this->container,
				[
					'product_id' => 123,
					'style' => $style,
				],
				null,
				null
			)
		);
	}

	/**
	 * @test
	 * @dataProvider invalid_product_ids
	 */
	public function show_returns_empty_string_when_product_id_is_not_digits( $product_id ) {
		$this->assertSame( '', Button::show( $this->container, array( 'product_id' => $product_id ), null, null ) );
	}

	public function invalid_product_ids() {
		return array(
			'数字のあとに文字' => array( '12abc' ),
			'指数表記'         => array( '1e3' ),
			'負の数'           => array( '-7' ),
			'空'               => array( '' ),
			'未指定'           => array( null ),
			'配列'             => array( array( '12' ) ),
		);
	}

	public function invalid_styles() {
		return [
			[ 'basic" onload="alert(1)' ],
			[ 'basic&name=y' ],
			[ '' ],
			[ [ 'basic' ] ],
		];
	}
}
