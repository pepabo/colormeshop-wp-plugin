<?php
namespace ColorMeShop;

use ColorMeShop\Models\Setting;

class Admin_Test extends \WP_UnitTestCase {
	/** @var \Pimple\Container */
	private $container;

	public function setUp() {
		parent::setUp();
		$this->container                  = _get_container();
		$this->container['token']         = function ( $c ) {
			return 'dummy';
		};
		$this->container['client_id']     = function ( $c ) {
			return 'dummy_client_id';
		};
		$this->container['client_secret'] = function ( $c ) {
			return 'dummy_client_secret';
		};

		$this->container['model.setting']->update(
			[
				'token'         => 'dummy',
				'client_id'     => 'dummy_client_id',
				'client_secret' => 'dummy_client_secret',
			]
		);

		$this->container['oauth2_client'] = function ( $c ) {
			$access_token = $this->getMockBuilder( '\League\OAuth2\Client\Token\AccessToken' )
				->disableOriginalConstructor()
				->setMethods( [ 'getToken' ] )
				->getMock();
			$access_token->expects( $this->any() )
				->method( 'getToken' )
				->willReturn( 'test_token' );

			$oauth2_client = $this->getMockBuilder( '\Pepabo\OAuth2\Client\Provider\ColorMeShop' )
				->disableOriginalConstructor()
				->setMethods( [ 'getAccessToken', 'getAuthorizationUrl', 'getState' ] )
				->getMock();
			$oauth2_client->expects( $this->any() )
				->method( 'getAccessToken' )
				->willReturn( $access_token );
			$oauth2_client->expects( $this->any() )
				->method( 'getAuthorizationUrl' )
				->willReturn( 'https://api.shop-pro.jp/oauth/authorize?state=expected_state' );
			$oauth2_client->expects( $this->any() )
				->method( 'getState' )
				->willReturn( 'expected_state' );

			return $oauth2_client;
		};
	}

	/**
	 * @test
	 */
	public function create_admin_page_プラグインの設定に必要な要素を出力すること() {
		$regex = <<<__EOS__
/
.*<input type="text".*name="colorme_wp_settings\[client_id\]"
[\s\S]*<input type="text".*name="colorme_wp_settings\[client_secret\]"
[\s\S]*<input type="text".*name="colorme_wp_settings\[token\]"
[\s\S]*<input type="text".*name="colorme_wp_settings\[product_page_id\]".*
/
__EOS__;

		$this->expectOutputRegex( $regex );

		$this->container['admin']->page_init();
		$this->container['admin']->create_admin_page();
	}

	/**
	 * @test
	 */
	public function token_setting_callback() {
		$this->expectOutputString(
			<<<__EOS__
		<input type="text" id="message" name="colorme_wp_settings[token]"
			value="dummy" class="regular-text" />
		<br/>
		
__EOS__
		);
		$this->container['admin']->token_setting_callback();
	}

	/**
	 * @test
	 */
	public function client_id_setting_callback() {
		$this->expectOutputString(
			<<<__EOS__
		<input type="text" id="message" name="colorme_wp_settings[client_id]"
			value="dummy_client_id" class="regular-text" /><br/>
		
__EOS__
		);
		$this->container['admin']->client_id_setting_callback();
	}

	/**
	 * @test
	 */
	public function client_secret_setting_callback() {
		$this->expectOutputString(
			<<<__EOS__
		<input type="text" id="message" name="colorme_wp_settings[client_secret]"
			value="dummy_client_secret" class="regular-text" /><br/>
		
__EOS__
		);
		$this->container['admin']->client_secret_setting_callback();
	}

	/**
	 * @test
	 */
	public function is_valid_callback_returns_true_when_admin_returns_state_issued_to_them() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->container['admin']->authorization_url();

		$actual = $this->container['admin']->is_valid_callback( 'expected_state' );

		$this->assertTrue( $actual );
	}

	/**
	 * @test
	 */
	public function is_valid_callback_returns_false_when_state_differs() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->container['admin']->authorization_url();

		$actual = $this->container['admin']->is_valid_callback( 'other_state' );

		$this->assertFalse( $actual );
	}

	/**
	 * @test
	 */
	public function is_valid_callback_returns_false_when_state_was_not_issued() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$actual = $this->container['admin']->is_valid_callback( 'expected_state' );

		$this->assertFalse( $actual );
	}

	/**
	 * @test
	 */
	public function is_valid_callback_returns_false_when_state_is_reused() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->container['admin']->authorization_url();
		$this->container['admin']->is_valid_callback( 'expected_state' );

		$actual = $this->container['admin']->is_valid_callback( 'expected_state' );

		$this->assertFalse( $actual );
	}

	/**
	 * @test
	 */
	public function is_valid_callback_returns_false_when_state_was_issued_to_another_user() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->container['admin']->authorization_url();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$actual = $this->container['admin']->is_valid_callback( 'expected_state' );

		$this->assertFalse( $actual );
	}

	/**
	 * @test
	 */
	public function is_valid_callback_returns_false_when_user_cannot_manage_options() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->container['admin']->authorization_url();

		$actual = $this->container['admin']->is_valid_callback( 'expected_state' );

		$this->assertFalse( $actual );
	}

	/**
	 * @test
	 * @dataProvider invalid_states
	 */
	public function is_valid_callback_returns_false_when_state_is_not_string( $state ) {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->container['admin']->authorization_url();

		$actual = $this->container['admin']->is_valid_callback( $state );

		$this->assertFalse( $actual );
	}

	public function invalid_states() {
		return [
			[ null ],
			[ [ 'expected_state' ] ],
		];
	}

	/**
	 * @test
	 */
	public function wp_ajax_colormeshop_callback_dies_without_updating_token_when_state_is_invalid() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$_GET['code']  = 'attacker_code';
		$_GET['state'] = 'expected_state';

		try {
			$this->container['admin']->wp_ajax_colormeshop_callback();
			$this->fail( 'wp_die が呼ばれていない' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 'dummy', get_option( 'colorme_wp_settings' )['token'] );
		}
	}

	/**
	 * @test
	 * @preserveGlobalState disabled
	 */
	public function on_authorized() {
		// undefined index を避けるため
		$_GET['code'] = '';

		$this->container['admin']->on_authorized();
		$this->assertSame( 'test_token', get_option( 'colorme_wp_settings' )['token'] );
	}
}
