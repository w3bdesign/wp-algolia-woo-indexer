<?php
/**
 * Getting-started checklist for the Settings page.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Getting-started checklist for the Settings page.
 *
 * Tells a new store what is still missing before products can be sent:
 * a working Algolia connection and at least one published product, plus the
 * optional global attributes. It disappears once the store is ready, so
 * established stores never see it.
 */
final class AlgoliaSetupChecklist {

	/**
	 * The checklist steps for a connection status.
	 *
	 * @param array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} $connection_status Result of AlgoliaConnectionStatus::get_algolia_connection_status().
	 * @return list<array{key: string, label: string, done: bool, optional: bool, url: string, link: string}>
	 */
	public function get_steps( array $connection_status ): array {
		$product_counts = wp_count_posts( 'product' );
		$has_products   = isset( $product_counts->publish ) && (int) $product_counts->publish > 0;
		$has_attributes = function_exists( 'wc_get_attribute_taxonomies' ) && array() !== wc_get_attribute_taxonomies();

		return array(
			array(
				'key'      => 'connect',
				'label'    => __( 'Connect to Algolia', 'algolia-woo-indexer' ),
				'done'     => ! empty( $connection_status['connected'] ),
				'optional' => false,
				'url'      => admin_url( 'admin.php?page=algolia-woo-indexer-settings#algolia_woo_indexer_application_id' ),
				'link'     => __( 'Enter your Algolia details', 'algolia-woo-indexer' ),
			),
			array(
				'key'      => 'products',
				'label'    => __( 'Publish at least one product', 'algolia-woo-indexer' ),
				'done'     => $has_products,
				'optional' => false,
				'url'      => admin_url( 'post-new.php?post_type=product' ),
				'link'     => __( 'Add a product', 'algolia-woo-indexer' ),
			),
			array(
				'key'      => 'attributes',
				'label'    => __( 'Add attributes such as Color and Size, so shoppers can filter by them', 'algolia-woo-indexer' ),
				'done'     => $has_attributes,
				'optional' => true,
				'url'      => admin_url( 'edit.php?post_type=product&page=product_attributes' ),
				'link'     => __( 'Add attributes', 'algolia-woo-indexer' ),
			),
		);
	}

	/**
	 * Whether every required step is done, so the checklist can be hidden.
	 *
	 * @param list<array{key: string, label: string, done: bool, optional: bool, url: string, link: string}> $steps Checklist steps.
	 * @return bool
	 */
	public function is_ready( array $steps ): bool {
		foreach ( $steps as $step ) {
			if ( ! $step['optional'] && ! $step['done'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Print the checklist, unless the store is already ready.
	 *
	 * @param array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} $connection_status Result of AlgoliaConnectionStatus::get_algolia_connection_status().
	 * @return void
	 */
	public function render( array $connection_status ): void {
		$steps = $this->get_steps( $connection_status );
		if ( $this->is_ready( $steps ) ) {
			return;
		}
		?>
		<div class="notice notice-info inline algowoo-checklist">
			<h2><?php echo esc_html__( 'Getting started', 'algolia-woo-indexer' ); ?></h2>
			<p><?php echo esc_html__( 'Finish these steps before sending products to Algolia. This box disappears when you are ready.', 'algolia-woo-indexer' ); ?></p>
			<ol>
				<?php foreach ( $steps as $step ) : ?>
					<?php list( $state, $icon, $text ) = $this->get_step_state( $step ); ?>
					<li class="algowoo-checklist-step algowoo-checklist-<?php echo esc_attr( $state ); ?>" data-algowoo-step="<?php echo esc_attr( $step['key'] ); ?>">
						<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
						<span class="algowoo-checklist-state"><?php echo esc_html( $text ); ?></span>
						<span class="algowoo-checklist-label"><?php echo esc_html( $step['label'] ); ?></span>
						<?php if ( ! $step['done'] ) : ?>
							<a href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['link'] ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
		<?php
	}

	/**
	 * The state of one checklist step, with its icon and visible text.
	 *
	 * The state is shown as visible text, not only as an icon or colour.
	 *
	 * @param array{key: string, label: string, done: bool, optional: bool, url: string, link: string} $step Checklist step.
	 * @return array{string, string, string} State slug, dashicon class and state text.
	 */
	private function get_step_state( array $step ): array {
		$states = array(
			'done'     => array( 'dashicons-yes-alt', __( 'Done', 'algolia-woo-indexer' ) ),
			'optional' => array( 'dashicons-marker', __( 'Optional', 'algolia-woo-indexer' ) ),
			'todo'     => array( 'dashicons-warning', __( 'To do', 'algolia-woo-indexer' ) ),
		);
		$state  = 'todo';
		if ( $step['optional'] ) {
			$state = 'optional';
		}
		if ( $step['done'] ) {
			$state = 'done';
		}

		return array( $state, $states[ $state ][0], $states[ $state ][1] );
	}
}
