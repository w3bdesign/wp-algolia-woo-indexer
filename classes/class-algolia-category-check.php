<?php
/**
 * Require every product to have a real category before it is sent to Algolia.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Require every product to have a real category before it is sent to Algolia.
 *
 * WooCommerce puts a product with no category in its default category,
 * usually called "Uncategorized", so a product only has a real category when
 * it is in at least one other category. Products without one are not sent,
 * and the Settings page lists them so the shop owner can fix them.
 */
final class AlgoliaCategoryCheck {

	/**
	 * WooCommerce's product category taxonomy.
	 */
	const TAXONOMY = 'product_cat';

	/**
	 * How many products the Settings page warning lists by name.
	 */
	const LIST_LIMIT = 20;

	/**
	 * ID of WooCommerce's default category, read once per instance.
	 *
	 * @var int|null
	 */
	private $default_category_id = null;

	/**
	 * ID of WooCommerce's default product category, usually "Uncategorized".
	 *
	 * @return int The term ID, or 0 when WooCommerce has not set one.
	 */
	public function get_default_category_id(): int {
		if ( null === $this->default_category_id ) {
			$this->default_category_id = (int) get_option( 'default_product_cat' );
		}

		return $this->default_category_id;
	}

	/**
	 * Whether a product is in at least one category other than the default one.
	 *
	 * Reads the category IDs WooCommerce already loaded with the product, so
	 * this adds no database queries.
	 *
	 * @param \WC_Product $product Product to check.
	 * @return bool
	 */
	public function is_categorized( $product ): bool {
		$category_ids = array_map( 'intval', (array) $product->get_category_ids() );

		return array() !== array_diff( $category_ids, array( $this->get_default_category_id() ) );
	}

	/**
	 * Find the published products that have no category other than the default one.
	 *
	 * Asks for IDs only, so a large catalogue stays cheap, and loads the names
	 * of the first few for the list.
	 *
	 * @param int $limit How many products to return with their name and edit link.
	 * @return array The number of products ('total') and the first $limit of them ('products'), each with its id, name and edit_url.
	 * @phpstan-return array{total: int, products: list<array{id: int, name: string, edit_url: string}>}
	 */
	public function find_uncategorized( $limit = self::LIST_LIMIT ): array {
		$query = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
		);

		$category_ids = $this->get_real_category_ids();
		// Without any real category, every product is uncategorized.
		if ( array() !== $category_ids ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Runs only on the plugin's Settings page.
			$query['tax_query'] = array(
				array(
					'taxonomy'         => self::TAXONOMY,
					'field'            => 'term_id',
					'terms'            => $category_ids,
					'operator'         => 'NOT IN',
					'include_children' => false,
				),
			);
		}

		$ids      = array_map( 'intval', (array) get_posts( $query ) );
		$products = array();
		foreach ( array_slice( $ids, 0, max( 0, (int) $limit ) ) as $product_id ) {
			$products[] = array(
				'id'       => $product_id,
				'name'     => (string) get_the_title( $product_id ),
				'edit_url' => (string) get_edit_post_link( $product_id, 'raw' ),
			);
		}

		return array(
			'total'    => count( $ids ),
			'products' => $products,
		);
	}

	/**
	 * Print a warning listing the products that will not be sent, if there are any.
	 *
	 * @return void
	 */
	public function render(): void {
		$result = $this->find_uncategorized();
		$total  = $result['total'];
		if ( 0 === $total ) {
			return;
		}
		?>
		<div class="notice notice-warning inline algowoo-uncategorized">
			<h3>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: Number of products without a category. */
						_n( '%s product has no category and will not be sent to Algolia', '%s products have no category and will not be sent to Algolia', $total, 'algolia-woo-indexer' ),
						number_format_i18n( $total )
					)
				);
				?>
			</h3>
			<p><?php echo esc_html__( 'All products must have a category. Uncategorized does not count as a category. Give these products a category, then send your products again.', 'algolia-woo-indexer' ); ?></p>
			<ul class="algowoo-uncategorized-list">
				<?php foreach ( $result['products'] as $product ) : ?>
					<li><a href="<?php echo esc_url( $product['edit_url'] ); ?>"><?php echo esc_html( '' === $product['name'] ? '#' . $product['id'] : $product['name'] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<?php $this->render_view_all( $total, count( $result['products'] ) ); ?>
		</div>
		<?php
	}

	/**
	 * Print a link to every uncategorized product when the list does not show them all.
	 *
	 * @param int $total  Number of products without a category.
	 * @param int $listed Number of products listed by name.
	 * @return void
	 */
	private function render_view_all( $total, $listed ): void {
		if ( $total <= $listed ) {
			return;
		}

		$path = 'edit.php?post_type=product';
		$term = get_term( $this->get_default_category_id(), self::TAXONOMY );
		if ( is_object( $term ) && isset( $term->slug ) ) {
			$path .= '&' . self::TAXONOMY . '=' . rawurlencode( (string) $term->slug );
		}

		printf(
			'<p><a href="%s">%s</a></p>',
			esc_url( admin_url( $path ) ),
			esc_html(
				sprintf(
					/* translators: %s: Number of products without a category. */
					__( 'View all %s products without a category', 'algolia-woo-indexer' ),
					number_format_i18n( $total )
				)
			)
		);
	}

	/**
	 * IDs of every product category except the default one.
	 *
	 * @return list<int>
	 */
	private function get_real_category_ids(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'fields'     => 'ids',
				'hide_empty' => false,
				'exclude'    => array( $this->get_default_category_id() ),
			)
		);

		return is_array( $terms ) ? array_map( 'intval', $terms ) : array();
	}
}
