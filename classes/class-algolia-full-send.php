<?php
/**
 * Send every published product to Algolia in the background, one page per job.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Send every published product to Algolia in the background, one page per job.
 *
 * The "Send products to Algolia" button only checks the settings, counts the
 * products and queues the first page as a WooCommerce Action Scheduler job.
 * Each job sends one page and queues the next, so no request has to load the
 * whole catalogue and the admin page never waits for Algolia. The progress is
 * stored for the Settings page.
 */
final class AlgoliaFullSend {

	/**
	 * Action Scheduler hook that sends one page of products.
	 */
	const ACTION = 'algowoo_send_all_page';

	/**
	 * Products sent per job, unless changed with the algowoo_full_send_page_size filter.
	 */
	const PER_PAGE = 200;

	/**
	 * Sender that sends each page.
	 *
	 * @var AlgoliaProductSender
	 */
	private $sender;

	/**
	 * Requirement checks and admin notices.
	 *
	 * @var AlgoliaRequirements
	 */
	private $requirements;

	/**
	 * Create the background send.
	 *
	 * @param AlgoliaProductSender|null $sender       Optional product sender.
	 * @param AlgoliaRequirements|null  $requirements Optional requirement checks.
	 */
	public function __construct( ?AlgoliaProductSender $sender = null, ?AlgoliaRequirements $requirements = null ) {
		$this->requirements = $requirements ?? new AlgoliaRequirements();
		$this->sender       = $sender ?? new AlgoliaProductSender( $this->requirements );
	}

	/**
	 * Hook the page job. Called on every request type, because jobs run from cron and loopback requests.
	 *
	 * @return void
	 */
	public function register() {
		add_action( self::ACTION, array( $this, 'send_page' ) );
	}

	/**
	 * Start sending every published product. Called by the verified "Send products" form.
	 *
	 * @return void
	 */
	public function start() {
		list( $application_id, $api_key, $index_name ) = $this->sender->get_connection_settings();

		// Queues its own admin notice when a value is missing.
		if ( ! $this->requirements->check_algolia_input_values( $application_id, $api_key, $index_name ) ) {
			return;
		}

		$total = $this->count_products();
		if ( 0 === $total ) {
			$this->queue_empty_catalog_notice();
			return;
		}

		if ( $this->is_running() ) {
			$this->requirements->queue_admin_notice( __( 'Products are already being sent to Algolia. Wait for that send to finish, then try again.', 'algolia-woo-indexer' ), 'warning' );
			return;
		}

		$this->save_status(
			array(
				'started'     => time(),
				'total'       => $total,
				'sent'        => 0,
				'removed'     => 0,
				'not_removed' => 0,
				'done'        => false,
				'error'       => '',
			)
		);
		$this->requirements->queue_admin_notice(
			sprintf(
				/* translators: %s: Number of published products. */
				_n( 'Sending %s product to Algolia. The progress is shown below.', 'Sending %s products to Algolia. The progress is shown below.', $total, 'algolia-woo-indexer' ),
				number_format_i18n( $total )
			),
			'info'
		);
		$this->schedule_page( 1 );
	}

	/**
	 * Send one page of products and queue the next. The Action Scheduler job callback.
	 *
	 * A page with fewer products than the page size is the last one. A failed
	 * page stops the send; its error is stored and written to the WooCommerce
	 * log.
	 *
	 * @param int $page Page number, starting at 1.
	 * @return void
	 */
	public function send_page( $page ) {
		$page = max( 1, (int) $page );

		/**
		 * Filter how many products each background job sends.
		 *
		 * @param int $per_page Products per job. Default 200.
		 */
		$per_page = max( 1, (int) apply_filters( 'algowoo_full_send_page_size', self::PER_PAGE ) );
		$result   = $this->sender->send_page( $page, $per_page );
		$status   = $this->get_status();

		if ( $result instanceof \WP_Error ) {
			$status['error'] = $result->get_error_message();
			$status['done']  = true;
			$this->save_status( $status );
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Sending all products to Algolia failed: ' . $status['error'], array( 'source' => 'algolia-woo-indexer' ) );
			}
			return;
		}

		$status['sent']        += $result['sent'];
		$status['removed']     += $result['removed'];
		$status['not_removed'] += $result['not_removed'];
		$status['done']         = $result['fetched'] < $per_page;
		$this->save_status( $status );

		if ( ! $status['done'] ) {
			$this->schedule_page( $page + 1 );
		}
	}

	/**
	 * Read the progress of the current or last send, with every key present.
	 *
	 * @return array{started: int, total: int, sent: int, removed: int, not_removed: int, done: bool, error: string}
	 */
	public function get_status() {
		$saved = get_option( ALGOWOO_DB_OPTION . ALGOWOO_LAST_FULL_SEND );
		$saved = is_array( $saved ) ? $saved : array();

		return array(
			'started'     => (int) ( $saved['started'] ?? 0 ),
			'total'       => (int) ( $saved['total'] ?? 0 ),
			'sent'        => (int) ( $saved['sent'] ?? 0 ),
			'removed'     => (int) ( $saved['removed'] ?? 0 ),
			'not_removed' => (int) ( $saved['not_removed'] ?? 0 ),
			'done'        => (bool) ( $saved['done'] ?? false ),
			'error'       => (string) ( $saved['error'] ?? '' ),
		);
	}

	/**
	 * Count the published products.
	 *
	 * @return int
	 */
	private function count_products() {
		$result = wc_get_products(
			array(
				'status'   => 'publish',
				'limit'    => 1,
				'return'   => 'ids',
				'paginate' => true,
			)
		);

		return (int) ( $result->total ?? 0 );
	}

	/**
	 * Whether a page job is still waiting or running.
	 *
	 * @return bool
	 */
	private function is_running() {
		return function_exists( 'as_has_scheduled_action' ) && false !== as_has_scheduled_action( self::ACTION, null, AlgoliaAutoSendQueue::GROUP );
	}

	/**
	 * Queue a page as a background job.
	 *
	 * Without Action Scheduler, which ships with WooCommerce, the page is sent
	 * straight away instead, so every page is sent within this request.
	 *
	 * @param int $page Page number.
	 * @return void
	 */
	private function schedule_page( $page ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ACTION, array( $page ), AlgoliaAutoSendQueue::GROUP );
			return;
		}

		$this->send_page( $page );
	}

	/**
	 * Store the progress, without autoloading it.
	 *
	 * @param array<string, mixed> $status Progress to store.
	 * @return void
	 */
	private function save_status( array $status ) {
		update_option( ALGOWOO_DB_OPTION . ALGOWOO_LAST_FULL_SEND, $status, false );
	}

	/**
	 * Explain an empty catalog instead of reloading the page silently, for example on a new store.
	 *
	 * @return void
	 */
	private function queue_empty_catalog_notice() {
		add_action(
			'admin_notices',
			function () {
				printf(
					'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
					esc_html__( 'There are no published products to send yet. Publish a product in WooCommerce, then send again.', 'algolia-woo-indexer' ),
					esc_url( admin_url( 'post-new.php?post_type=product' ) ),
					esc_html__( 'Add a product', 'algolia-woo-indexer' )
				);
			}
		);
	}
}
