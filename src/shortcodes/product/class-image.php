<?php
namespace ColorMeShop\Shortcodes\Product;

use ColorMeShop\Shortcode_Interface;
use ColorMeShop\Swagger\ApiException;

class Image implements Shortcode_Interface {
	/**
	 * @return string
	 */
	public static function name() {
		return 'colormeshop_image';
	}

	/**
	 * @param \Pimple\Container $container
	 * @param array $atts
	 * @param string $content
	 * @param string $tag
	 * @return string
	 */
	public static function show( $container, $atts, $content, $tag ) {
		$filtered_atts = shortcode_atts(
			array(
				'product_id' => $container['target_id'],
				'type'       => 'main',
			),
			$atts
		);

		if ( empty( $filtered_atts['product_id'] ) ) {
			if ( $container['WP_DEBUG_LOG'] ) {
				error_log( '商品IDのパラメータが不足しています. atts: ' . json_encode( $filtered_atts ) );
			}
			return '';
		}

		$attributes = '';
		// 引数なしでショートコードを使った場合 $atts は空文字になる
		if ( is_array( $atts ) ) {
			foreach ( array_diff_key( $atts, $filtered_atts ) as $k => $v ) {
				// 名前のない語（[colormeshop_image product_id="1" hidden] の hidden）は、属性ではないので出力しない
				if ( is_int( $k ) ) {
					continue;
				}
				if ( ! self::is_allowed_attribute_name( $k ) ) {
					if ( $container['WP_DEBUG_LOG'] ) {
						error_log( '画像のショートコードに使えない属性が指定されています. 属性: ' . wp_json_encode( $k ) );
					}
					return '';
				}
				$attributes .= sprintf( ' %s="%s"', $k, esc_attr( $v ) );
			}
		}

		try {
			$product = $container['api.product_api']->fetch( $filtered_atts['product_id'] )['product'];
		} catch ( ApiException $e ) {
			if ( $container['WP_DEBUG_LOG'] ) {
				error_log( $e );
			}
			return '';
		}

		switch ( $filtered_atts['type'] ) {
			case 'main':
				$image_url = $product['image_url'];
				break;
			case 'thumbnail':
				$image_url = $product['thumbnail_image_url'];
				break;
			default:
				if ( ! self::is_request_for_other_image( $filtered_atts ) ) {
					return '';
				}
				$image_url = self::extract_other_image( $container, $filtered_atts );
				break;
		}

		if ( ! $image_url ) {
			return '';
		}

		return sprintf(
			'<img src="%s"%s />',
			esc_url( $image_url ),
			$attributes
		);
	}

	/**
	 * 投稿者の権限でも使えるショートコードなので, イベントハンドラーの属性は受け付けない
	 *
	 * @param mixed $name
	 * @return bool
	 */
	private static function is_allowed_attribute_name( $name ) {
		return is_string( $name )
			&& preg_match( '/\A[a-zA-Z][a-zA-Z0-9_.:-]*\z/', $name ) === 1
			&& stripos( $name, 'on' ) !== 0;
	}

	/**
	 * @param array $filtered_atts
	 * @return bool
	 */
	private static function is_request_for_other_image( $filtered_atts ) {
		return preg_match( '/\Aother[0-9]+\z/', $filtered_atts['type'] ) === 1;
	}

	/**
	 * @param string $other_image_type
	 * @return int
	 */
	private static function extract_other_image_index( $other_image_type ) {
		return (int) str_replace( 'other', '', $other_image_type );
	}

	/**
	 * @param \stdClass $product
	 * @return array
	 */
	private static function extract_other_images( $product ) {
		// その他画像のリストからフィーチャーフォン版用画像を取り除く
		$filtered_images = array_filter(
			$product['images'],
			function ( $image ) {
				return ! $image['mobile'];
			}
		);

		return array_values( $filtered_images );
	}

	/**
	 * その他画像の URL を返す
	 *
	 * @param \Pimple\Container $container
	 * @param array $filtered_atts
	 * @return string
	 */
	private static function extract_other_image( $container, $filtered_atts ) {
		$index        = self::extract_other_image_index( $filtered_atts['type'] );
		$other_images = self::extract_other_images(
			$container['api.product_api']->fetch( $filtered_atts['product_id'] )['product']
		);

		return isset( $other_images[ $index - 1 ] ) ? $other_images[ $index - 1 ]['src'] : '';
	}
}
