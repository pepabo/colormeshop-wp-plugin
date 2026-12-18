<?php
namespace ColorMeShop\Api;

use ColorMeShop\Paginator;
use ColorMeShop\Paginator_Factory;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use ColorMeShop\Swagger\ApiException;

/**
 * 商品データAPI
 *
 * @see https://shop-pro.jp/?mode=api_interface#get-v1productsjson
 */
class Product_Api {
	/**
	 * @var Paginator_Factory
	 */
	private $paginator_factory;

	/**
	 * @var int 1リクエストあたりの最大件数
	 */
	const MAXIMUM_NUMBER_PER_REQUEST = 50;

	/**
	 * 会員でない人にも表示してよい公開状態. プラグインは閲覧者が会員かどうかを知らないため, 会員のみに表示する商品は含めない
	 *
	 * @var string[]
	 */
	const PUBLIC_DISPLAY_STATES = array( 'showing', 'sale_for_members' );

	/**
	 * @var array
	 */
	private $caches = array();

	/**
	 * @var ClientInterface
	 */
	private $http_client;

	/**
	 * @var int 商品一覧の結果を使い回す秒数
	 */
	const LIST_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * @var Api_Cache|null
	 */
	private $cache;

	/**
	 * @param Paginator_Factory $paginator_factory
	 * @param \ColorMeShop\Swagger\Api\ProductApi $swagger_api
	 * @param ClientInterface|null $http_client
	 * @param Api_Cache|null $cache
	 */
	public function __construct( $paginator_factory, $swagger_api, ClientInterface $http_client = null, Api_Cache $cache = null ) {
		$this->paginator_factory = $paginator_factory;
		$this->swagger_api       = $swagger_api;
		$this->http_client       = $http_client;
		$this->cache             = $cache;
	}

	/**
	 * @return ClientInterface
	 */
	private function http_client() {
		if ( ! $this->http_client ) {
			$this->http_client = new Client();
		}

		return $this->http_client;
	}

	/**
	 * 商品データの取得
	 *
	 * @param int $product_id 商品ID (required)
	 * @throws \ColorMeShop\Swagger\ApiException on non-2xx response
	 * @throws \InvalidArgumentException
	 * @return \ColorMeShop\Swagger\Model\InlineResponse2007
	 */
	public function fetch( $product_id ) {
		if ( empty( $product_id ) ) {
			return array();
		}

		if ( ! self::is_id( $product_id ) ) {
			throw new ApiException( '商品 ID が数字ではありません', 404 );
		}

		if ( isset( $this->caches[ $product_id ] ) ) {
			return $this->caches[ $product_id ];
		}

		$response = $this->swagger_api->getProduct( $product_id );
		if (
			! isset( $response['product']['display_state'] )
			|| ! in_array( $response['product']['display_state'], self::PUBLIC_DISPLAY_STATES, true )
		) {
			throw new ApiException( '公開されていない商品です', 404 );
		}

		$this->caches[ $product_id ] = $response;

		return $this->caches[ $product_id ];
	}

	/**
	 * 商品数
	 *
	 * @return int
	 * @throws \RuntimeException
	 */
	public function total() {
		try {
			$response = $this->http_client()->send(
				$this->create_request(
					array(
						'limit'  => 1,
						'offset' => 0,
					)
				)
			);
		} catch ( RequestException $e ) {
			throw new \RuntimeException( '商品情報取得に失敗しました.' );
		}

		return self::decode_contents( $response->getBody()->getContents() )['meta']['total'];
	}

	/**
	 * @param \Closure $fulfilled
	 * @param int $initial_offset
	 * @param int $limit
	 * @return void
	 * @throws \RuntimeException
	 */
	public function fetch_with_callback( $fulfilled, $initial_offset, $limit ) {
		$total = $this->total();

		$should_continue = function ( $current_offset ) use ( $total, $initial_offset, $limit ) {
			return $current_offset < $total
				&& $current_offset < ( $initial_offset + $limit );
		};

		// 商品情報を取得
		$requests = function () use ( $initial_offset, $should_continue ) {
			for ( $offset = $initial_offset; $should_continue( $offset ); $offset += self::MAXIMUM_NUMBER_PER_REQUEST ) {
				yield $this->create_request(
					array(
						'limit'  => self::MAXIMUM_NUMBER_PER_REQUEST,
						'offset' => $offset,
					)
				);
			}
		};

		$pool = new Pool(
			$this->http_client(),
			$requests(),
			array(
				'concurrency' => 5,
				'fulfilled'   => $fulfilled,
				'rejected'    => function ( $reason ) {
					throw new \RuntimeException( $reason->getMessage() );
				},
			)
		);
		$pool->promise()->wait();
	}

	/**
	 * @param array $params
	 * @return Paginator
	 */
	public function paginate( $params ) {
		$params   = self::drop_invalid_category_ids( $params );
		$key      = 'paginate' . wp_json_encode( $params );
		$contents = $this->cache ? $this->cache->get( $key ) : false;
		if ( false === $contents ) {
			try {
				$response = $this->http_client()->send( $this->create_request( $params ) );
			} catch ( RequestException $e ) {
				throw new \RuntimeException( '商品情報取得に失敗しました.' );
			}
			$contents = self::decode_contents( $response->getBody()->getContents() );
			// 存在しないカテゴリーや最後より先のページの結果まで保存すると, URL を変えるたびに行が増える
			if ( $this->cache && ! empty( $contents['products'] ) ) {
				$this->cache->set( $key, $contents, self::LIST_TTL );
			}
		}

		return $this->paginator_factory->make( $params, $contents );
	}

	/**
	 * URL から受け取ったカテゴリー ID のうち、数字でないものを API に送らないよう取り除く
	 *
	 * @param array $params
	 * @return array
	 */
	public static function drop_invalid_category_ids( $params ) {
		foreach ( array( 'category_id_big', 'category_id_small' ) as $key ) {
			if ( isset( $params[ $key ] ) && ! self::is_id( $params[ $key ] ) ) {
				unset( $params[ $key ] );
			}
		}

		return $params;
	}

	/**
	 * @param mixed $value
	 * @return bool
	 */
	private static function is_id( $value ) {
		if ( is_int( $value ) ) {
			return $value >= 0;
		}

		return is_string( $value ) && preg_match( '/\A[0-9]+\z/', $value ) === 1;
	}

	/**
	 * @param array $params
	 * @return \Psr\Http\Message\RequestInterface
	 */
	private function create_request( $params ) {
		$params['display_state'] = 0;
		return new Request(
			'GET',
			'https://api.shop-pro.jp/v1/products.json?' . http_build_query( $params ),
			array(
				'Authorization' => 'Bearer ' . $this->swagger_api->getConfig()->getAccessToken(),
			)
		);
	}

	/**
	 * @param string $contents
	 * @return array
	 * @throws \RuntimeException
	 */
	public static function decode_contents( $contents ) {
		$contents = json_decode( $contents, true );
		if ( ! $contents ) {
			throw new \RuntimeException( '商品情報のデコードに失敗しました.' );
		}

		return $contents;
	}
}
