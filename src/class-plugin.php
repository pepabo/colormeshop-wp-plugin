<?php
namespace ColorMeShop;

use ColorMeShop\Models\Setting;
use ColorMeShop\Models\Sitemap;
use ColorMeShop\Api\Api_Cache;
use ColorMeShop\Api\Cached_Swagger_Api;
use ColorMeShop\Api\Product_Api;
use ColorMeShop\Swagger\Api\CategoryApi;
use ColorMeShop\Swagger\Api\ProductApi;
use ColorMeShop\Swagger\Api\ShopApi;
use ColorMeShop\Swagger\Configuration;
use GuzzleHttp\Client;
use Pepabo\OAuth2\Client\Provider\ColorMeShop as OAuth2Client;
use Pimple\Container;

/**
 * プラグインの動作に必要な各種初期化やショートコードの登録などを行う
 *
 * @package ColorMeShop
 */
class Plugin {
	/**
	 * @var int 商品一覧の 1 ページあたりの件数
	 */
	const ITEMS_PER_PAGE = 10;

	/**
	 * DI コンテナ
	 *
	 * @var \Pimple\Container
	 */
	private $container;

	/**
	 * Plugin constructor.
	 */
	public function __construct() {
		$this->initialize_container();
	}

	/**
	 * @return void
	 */
	public function register() {
		$this->register_shortcode();
		if ( is_admin() ) {
			$this->container['admin']->register();
		}

		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_action( 'update_option_' . Setting::KEY, array( $this, 'on_update_settings' ), 10, 2 );
		add_filter( 'document_title_parts', array( $this, 'filter_title' ) );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_filter( 'template_redirect', array( $this, 'handle_template_redirect' ), 1, 0 );
		register_activation_hook(
			dirname( __DIR__ ) . '/colormeshop-wp-plugin.php',
			array(
				$this,
				'flush_rewrite_rules',
			)
		);
	}

	/**
	 * 商品ページ用のリライトルールを追加する
	 *
	 * @param array $settings プラグインの設定. 管理画面で設定を更新した場合, 更新後の設定値が渡される.
	 * @return void
	 */
	public function add_rewrite_rules( $settings = null ) {
		$product_page_id = ( $settings && isset( $settings['product_page_id'] ) ) ? $settings['product_page_id'] : $this->container['model.setting']->product_page_id();
		if ( ! $this->container['model.setting']->is_valid_product_page_id( $product_page_id ) ) {
			return;
		}

		// サイトマップ用のリライトルール
		$product_page_path = str_replace( site_url(), '', get_permalink( $product_page_id ) );
		$trimmed           = trim( $product_page_path, '/' );
		add_rewrite_rule( '^' . $trimmed . '/sitemap\.xml$', 'index.php?page_id=' . $product_page_id . '&colorme_page=sitemap', 'top' );
	}

	/**
	 * @param array $settings プラグインの設定. 管理画面で設定を更新した場合, 更新後の設定値が渡される.
	 */
	public function flush_rewrite_rules( $settings = null ) {
		$this->add_rewrite_rules( $settings );
		flush_rewrite_rules();
	}

	/**
	 * プラグイン設定更新のコールバック
	 *
	 * @param array $old_settings 古い設定値
	 * @param array $new_settings 新しい設定値
	 * @return void
	 */
	public function on_update_settings( $old_settings, $new_settings ) {
		// 商品ページIDを元にサイトマップへのリライトを定義するため
		$this->flush_rewrite_rules( $new_settings );
	}


	/**
	 * タイトルに商品情報を追加する
	 *
	 * @param array $title_parts
	 * @return array
	 */
	public function filter_title( $title_parts ) {
		$product_page_id = $this->container['model.setting']->product_page_id();
		if (
			! $this->container['target_id']
			|| ! $product_page_id
			|| ! is_page( $product_page_id )
		) {
			return $title_parts;
		}

		try {
			$title_parts['title'] = $this->container['api.product_api']->fetch( $this->container['target_id'] )['product']['name'] . ' - ' . $title_parts['title'];
		} catch ( \ColorMeShop\Swagger\ApiException $e ) {
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( 'タイトルのフィルタに失敗しました : ' . $e->getMessage() );
			}
		} catch ( \RuntimeException $e ) {
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( 'タイトルのフィルタに失敗しました : ' . $e->getMessage() );
			}
		}

		return $title_parts;
	}

	/**
	 * クエリ文字列を追加する
	 *
	 * @param array $query_vars
	 * @return array
	 */
	public function add_query_vars( $query_vars ) {
		$query_vars[] = 'colorme_item';
		$query_vars[] = 'colorme_page';
		$query_vars[] = 'category_id_big';
		$query_vars[] = 'category_id_small';
		$query_vars[] = 'offset';
		$query_vars[] = 'page_no';

		return $query_vars;
	}

	/**
	 * 商品ページに必要な前処理を行う
	 *
	 * @return void
	 */
	public function handle_template_redirect() {
		$product_page_id = $this->container['model.setting']->product_page_id();
		if ( ! $product_page_id || ! is_page( $product_page_id ) ) {
			return;
		}

		if ( get_query_var( 'colorme_page' ) === 'sitemap' ) {
			if ( get_query_var( 'offset' ) === '' || get_query_var( 'offset' ) === null ) {
				$this->output_sitemap_index();
			}
			$this->output_sitemap( get_query_var( 'offset' ) );
			return;
		}

		if ( get_query_var( 'colorme_page' ) === 'categories' ) {
			// テーマディレクトリに colorme-categories.php があれば優先する
			$template = get_template_directory() . '/colorme-categories.php';
			if ( file_exists( $template ) ) {
				include $template;
				exit;
			}
			// ヘッダやサイドバー等を残して、本文のみを差し替えるために the_content をフィルタする
			add_filter( 'the_content', array( $this, 'show_categories' ) );
			return;
		}

		if ( get_query_var( 'colorme_page' ) === 'items' ) {
			if ( ! $this->is_valid_items_request() ) {
				$this->show_404();
				return;
			}
			// テーマディレクトリに colorme-items.php があれば優先する
			$template = get_template_directory() . '/colorme-items.php';
			if ( file_exists( $template ) ) {
				include $template;
				exit;
			}
			add_filter( 'the_content', array( $this, 'show_items' ) );
			return;
		}

		if ( $this->is_product_not_found() ) {
			$this->show_404();
		}
	}

	/**
	 * 商品ページの URL が, 存在しない商品か公開されていない商品を指しているか
	 *
	 * @return bool
	 */
	private function is_product_not_found() {
		$target_id = $this->container['target_id'];
		if ( null === $target_id || '' === $target_id ) {
			return false;
		}

		try {
			$this->container['api.product_api']->fetch( $target_id );
		} catch ( \ColorMeShop\Swagger\ApiException $e ) {
			return 404 === $e->getCode();
		} catch ( \RuntimeException $e ) {
			return false;
		}

		return false;
	}

	/**
	 * URL から受け取った値で, 商品一覧の検索条件を作る
	 *
	 * @return array|null ページ番号かカテゴリー ID が正しくなければ null
	 */
	public function items_params() {
		$page_no = Paginator::parse_page_no( get_query_var( 'page_no' ) );
		if ( null === $page_no ) {
			return null;
		}
		$params = array(
			'limit'  => self::ITEMS_PER_PAGE,
			'offset' => self::ITEMS_PER_PAGE * ( $page_no - 1 ),
		);
		foreach ( array( 'category_id_big', 'category_id_small' ) as $key ) {
			$value = get_query_var( $key );
			if ( null === $value || '' === $value ) {
				continue;
			}
			if ( ! Product_Api::is_id( $value ) ) {
				return null;
			}
			$params[ $key ] = $value;
		}

		return $params;
	}

	/**
	 * 商品一覧の URL の値が正しく, 最後のページより先を指していないか
	 *
	 * @return bool
	 */
	private function is_valid_items_request() {
		$params = $this->items_params();
		if ( null === $params ) {
			return false;
		}
		if ( 0 === $params['offset'] ) {
			return true;
		}

		try {
			return $params['offset'] < $this->container['api.product_api']->paginate( $params )->total();
		} catch ( \RuntimeException $e ) {
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( '商品一覧のページ番号の確認に失敗しました : ' . $e->getMessage() );
			}
			return true;
		}
	}

	/**
	 * 商品カテゴリー 一覧を表示する
	 *
	 * @param string $content
	 * @return string
	 */
	public function show_categories( $content ) {
		if ( ! ob_start() ) {
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( '商品カテゴリー 一覧の表示に失敗しました' );
			}
			return '';
		}

		try {
			include __DIR__ . '/../templates/categories.php';
		} catch ( \Exception $e ) {
			ob_end_clean();
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( '商品カテゴリー 一覧の表示に失敗しました : ' . $e->getMessage() );
			}
			return '';
		}

		return ob_get_clean();
	}

	/**
	 * 商品一覧を表示する
	 *
	 * @param string $content
	 * @return string
	 */
	public function show_items( $content ) {
		if ( ! ob_start() ) {
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( '商品一覧の表示に失敗しました' );
			}
			return '';
		}

		try {
			include __DIR__ . '/../templates/items.php';
		} catch ( \Exception $e ) {
			ob_end_clean();
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( '商品一覧の表示に失敗しました : ' . $e->getMessage() );
			}
			return '';
		}

		return ob_get_clean();
	}

	/**
	 * 404 ページを表示する
	 *
	 * @return void
	 */
	private function show_404() {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		// 404 にしたあと redirect_canonical が推測した URL へリダイレクトし, 404 にならないため止める
		add_filter( 'redirect_canonical', '__return_false' );
	}

	/**
	 * サイトマップインデックスを出力する
	 *
	 * @return void
	 */
	private function output_sitemap_index() {
		global $wp_query;
		$wp_query->is_404  = false;
		$wp_query->is_feed = true;

		header( 'Content-Type:text/xml' );
		try {
			echo $this->container['model.sitemap']->generate_index();
		} catch ( \RuntimeException $e ) {
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( 'サイトマップインデックスの出力に失敗しました : ' . $e->getMessage() );
			}
		}
		exit;
	}

	/**
	 * サイトマップを出力する
	 *
	 * キャッシュはオフセットごとに持つので, インデックスに載らないオフセットを受け付けると
	 * 値を変えたアクセスのたびに API へのリクエストが出てしまう. そのため 404 を返す.
	 *
	 * @param string $offset
	 * @return void
	 */
	private function output_sitemap( $offset ) {
		try {
			$is_valid_offset = $this->container['model.sitemap']->is_valid_offset( $offset );
		} catch ( \RuntimeException $e ) {
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( 'サイトマップのオフセットの確認に失敗しました : ' . $e->getMessage() );
			}
			$is_valid_offset = false;
		}

		if ( ! $is_valid_offset ) {
			$this->show_404();
			return;
		}

		global $wp_query;
		$wp_query->is_404  = false;
		$wp_query->is_feed = true;

		header( 'Content-Type:text/xml' );
		try {
			echo $this->container['model.sitemap']->generate( (int) $offset );
		} catch ( \RuntimeException $e ) {
			if ( $this->container['WP_DEBUG_LOG'] ) {
				error_log( 'サイトマップの出力に失敗しました : ' . $e->getMessage() );
			}
		}
		exit;
	}

	/**
	 * DI コンテナの依存関係を定義する
	 *
	 * @return void
	 */
	private function initialize_container() {
		$container = new Container();

		$container['templates_dir'] = function ( $c ) {
			return __DIR__ . '/../templates';
		};

		$container['plugin_dir_url'] = function ( $c ) {
			return plugin_dir_url( dirname( __DIR__ ) . '/colormeshop-wp-plugin.php' );
		};

		$container['WP_DEBUG_LOG'] = function ( $c ) {
			return defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		};

		$container['oauth2_client'] = function ( $c ) {
			return new OAuth2Client(
				array(
					'clientId'     => $c['model.setting']->client_id(),
					'clientSecret' => $c['model.setting']->client_secret(),
					'redirectUri'  => admin_url( 'admin-ajax.php?action=colormeshop_callback' ),
				)
			);
		};

		$container['target_id'] = function ( $c ) {
			global $wp_query;

			return isset( $wp_query->query_vars['colorme_item'] ) ? $wp_query->query_vars['colorme_item'] : null;
		};

		$container['is_mobile'] = function ( $c ) {
			return wp_is_mobile();
		};

		$container['admin'] = function ( $c ) {
			return new Admin(
				$c['oauth2_client'],
				$c['model.setting'],
				$c['templates_dir'],
				$c['url_builder']
			);
		};

		// API が応答しないときに、ページの表示を待たせ続けないため
		$container['http_client'] = function ( $c ) {
			return new Client(
				array(
					'connect_timeout' => 3,
					'timeout'         => 10,
				)
			);
		};

		$container['api_cache'] = function ( $c ) {
			return new Api_Cache( $c['model.setting']->token() );
		};

		$container['api.product_api'] = function ( $c ) {
			return new Product_Api(
				$c['paginator_factory'],
				new Cached_Swagger_Api(
					new ProductApi( $c['http_client'], $c['swagger.configuration'] ),
					$c['api_cache'],
					array( 'getProduct' => 5 * MINUTE_IN_SECONDS )
				),
				$c['http_client'],
				$c['api_cache']
			);
		};

		$container['url_builder'] = function ( $c ) {
			return new Url_Builder( $c['model.setting'] );
		};

		$container['model.setting'] = function ( $c ) {
			return new Setting();
		};

		$container['model.sitemap'] = function ( $c ) {
			return new Sitemap( $c['api.product_api'], $c['url_builder'] );
		};

		$container['paginator_factory'] = function ( $c ) {
			return new Paginator_Factory( $c['url_builder'], get_query_var( 'page_no' ) );
		};

		$container['swagger.configuration'] = function ( $c ) {
			$configuration = new Configuration();
			$configuration->setAccessToken( $c['model.setting']->token() );

			return $configuration;
		};

		$container['swagger.api.shop'] = function ( $c ) {
			return new Cached_Swagger_Api(
				new ShopApi( $c['http_client'], $c['swagger.configuration'] ),
				$c['api_cache'],
				array( 'getShop' => 10 * MINUTE_IN_SECONDS )
			);
		};

		$container['swagger.api.category'] = function ( $c ) {
			return new Cached_Swagger_Api(
				new CategoryApi( $c['http_client'], $c['swagger.configuration'] ),
				$c['api_cache'],
				array( 'getProductCategories' => 10 * MINUTE_IN_SECONDS )
			);
		};

		$this->container = $container;
	}

	/**
	 * src/shortcodes 配下に定義されたショートコードを登録する
	 *
	 * @return void
	 */
	private function register_shortcode() {
		$to_invoker_methodname = function ( $klass ) {
			return '_' . str_replace( '/', '_', $klass );
		};

		$shortcode_invoker = new Shortcode_Invoker( $this->container );
		$classmap          = include __DIR__ . '/../vendor/composer/autoload_classmap.php';
		foreach ( $classmap as $class => $path ) {
			if ( strpos( $path, dirname( __DIR__ ) . '/src/shortcodes/' ) !== 0 ) {
				continue;
			}
			add_shortcode(
				call_user_func( array( $class, 'name' ) ),
				array( $shortcode_invoker, $to_invoker_methodname( $class ) )
			);
		}
	}
}
