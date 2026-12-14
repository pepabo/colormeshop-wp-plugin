<?php
namespace ColorMeShop\Models;

use ColorMeShop\Api\Product_Api;
use Psr\Http\Message\ResponseInterface;
use Tackk\Cartographer\ChangeFrequency;
use Tackk\Cartographer\Sitemap as S;
use Tackk\Cartographer\SitemapIndex;

class Sitemap {
	/**
	 * @var \ColorMeShop\Models\Product_Api
	 */
	private $product_api;

	/**
	 * @var \ColorMeShop\Url_Builder
	 */
	private $url;

	/**
	 * @var \Tackk\Cartographer\Sitemap
	 */
	private $sitemap;

	/**
	 * @var int サイトマップの商品 URL 数
	 */
	const NUMBER_OF_ITEM_URLS_PER_PAGE = 1000;

	/**
	 * @var int サイトマップのキャッシュの有効期間 (秒)
	 */
	const CACHE_EXPIRATION = HOUR_IN_SECONDS;

	/**
	 * @var string サイトマップのキャッシュに使う transient 名の接頭辞
	 */
	const CACHE_KEY_PREFIX = 'colormeshop_sitemap_';

	/**
	 * @param \ColorMeShop\Models\Product_Api $product_api
	 * @param \ColorMeShop\Url_Builder $url
	 */
	public function __construct( $product_api, $url ) {
		$this->product_api = $product_api;
		$this->url         = $url;
		$this->sitemap     = new S();
	}

	/**
	 * サイトマップインデックスを生成する
	 *
	 * @return string
	 * @throws \RuntimeException
	 */
	public function generate_index() {
		return $this->remember(
			$this->url->sitemap_index(),
			function () {
				$sitemap_index = new SitemapIndex();
				$total         = $this->total();

				for ( $i = 0; $i <= $total; $i += self::NUMBER_OF_ITEM_URLS_PER_PAGE ) {
					$sitemap_index->add( $this->url->sitemap( $i ), null );
				}

				return $sitemap_index->toString();
			}
		);
	}

	/**
	 * サイトマップを生成する
	 *
	 * @param int $offset
	 * @return string
	 * @throws \RuntimeException
	 */
	public function generate( $offset ) {
		return $this->remember(
			$this->url->sitemap( $offset ),
			function () use ( $offset ) {
				$this->product_api->fetch_with_callback(
					function ( ResponseInterface $r ) {
						$contents = Product_Api::decode_contents( $r->getBody()->getContents() );
						foreach ( $contents['products'] as $p ) {
							$this->sitemap->add( $this->url->item( $p['id'] ), $p['update_date'], ChangeFrequency::WEEKLY, 0.5 );
						}
					},
					$offset,
					self::NUMBER_OF_ITEM_URLS_PER_PAGE
				);

				return $this->sitemap->toString();
			}
		);
	}

	/**
	 * サイトマップインデックスに載るオフセットかどうか
	 *
	 * @param mixed $offset
	 * @return bool
	 * @throws \RuntimeException
	 */
	public function is_valid_offset( $offset ) {
		if ( ! is_scalar( $offset ) || ! preg_match( '/\A(0|[1-9][0-9]*)\z/', (string) $offset ) ) {
			return false;
		}

		$offset = (int) $offset;

		return 0 === $offset % self::NUMBER_OF_ITEM_URLS_PER_PAGE && $offset <= $this->total();
	}

	/**
	 * @return int
	 * @throws \RuntimeException
	 */
	private function total() {
		return (int) $this->remember(
			$this->url->sitemap_index() . '#total',
			function () {
				return $this->product_api->total();
			}
		);
	}

	/**
	 * @param string $key
	 * @param \Closure $generate
	 * @return mixed
	 * @throws \RuntimeException
	 */
	private function remember( $key, $generate ) {
		$transient = self::CACHE_KEY_PREFIX . md5( $key );
		$cached    = get_transient( $transient );
		if ( false !== $cached ) {
			return $cached;
		}

		$value = $generate();
		set_transient( $transient, $value, self::CACHE_EXPIRATION );

		return $value;
	}
}
