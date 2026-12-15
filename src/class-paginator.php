<?php
namespace ColorMeShop;

class Paginator {
	/**
	 * offset が整数の範囲を超えないよう、ページ番号に上限を設ける
	 */
	const MAX_PAGE_NO = 100000;

	/**
	 * @var int
	 */
	private $total_pages;

	/**
	 * @var int
	 */
	private $current_page;

	/**
	 * @var array
	 */
	private $response;

	/**
	 * @param array $search_params
	 * @param array $response
	 * @param string $product_page_url
	 * @param string $page_name
	 * @param int $current_page_no
	 */
	public function __construct( $search_params, $response, $product_page_url, $page_name, $current_page_no ) {
		$this->total_pages  = ceil( $response['meta']['total'] / $response['meta']['limit'] );
		$this->current_page = self::page_no( $current_page_no );
		$this->response     = $response;
	}

	/**
	 * URL から受け取ったページ番号を、1 から MAX_PAGE_NO までの整数にする
	 *
	 * @param mixed $value
	 * @return int
	 */
	public static function page_no( $value ) {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) || preg_match( '/\A[1-9][0-9]*\z/', $value ) !== 1 ) {
			return 1;
		}
		$page_no = (int) $value;

		return $page_no <= self::MAX_PAGE_NO ? $page_no : 1;
	}

	/**
	 * @return string
	 */
	public function links() {
		return paginate_links(
			array(
				'total'     => $this->total_pages,
				'current'   => $this->current_page,
				'format'    => '?page_no=%#%',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
				'type'      => 'list',
			)
		);
	}

	/**
	 * @return array
	 */
	public function data() {
		return $this->response['products'];
	}

	/**
	 * @return int
	 */
	public function total() {
		return $this->response['meta']['total'];
	}
}
