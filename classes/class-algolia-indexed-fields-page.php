<?php
/**
 * Render the Indexed Fields admin page.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Render the Indexed Fields admin page.
 *
 * Uses WordPress's own two-column edit-screen layout: one card per field group
 * on the left, and a summary card with the save buttons on the right. Below
 * 850px wide WordPress stacks the two columns.
 */
final class AlgoliaIndexedFieldsPage {

	/**
	 * The saved field selection, which also gives access to the field catalog.
	 *
	 * @var AlgoliaFieldSelection
	 */
	private $selection;

	/**
	 * Admin-screen helpers, used to read the posted keys and queue the notice.
	 *
	 * @var AlgoliaAdminScreens
	 */
	private $screens;

	/**
	 * Nonce and capability checks for the Indexed Fields form.
	 *
	 * @var AlgoliaNonces
	 */
	private $nonces;

	/**
	 * Create the page renderer.
	 *
	 * @param AlgoliaFieldSelection    $selection The saved field selection.
	 * @param AlgoliaAdminScreens|null $screens   Optional admin-screen helpers.
	 * @param AlgoliaNonces|null       $nonces    Optional nonce checks.
	 */
	public function __construct( AlgoliaFieldSelection $selection, ?AlgoliaAdminScreens $screens = null, ?AlgoliaNonces $nonces = null ) {
		$this->selection = $selection;
		$this->screens   = $screens ?? new AlgoliaAdminScreens();
		$this->nonces    = $nonces ?? new AlgoliaNonces();
	}

	/**
	 * Save or reset the Indexed Fields selection. Hooked on admin_init.
	 *
	 * Both the nonce and the manage_options capability are enforced before the
	 * option is written or deleted, for the reset button too.
	 *
	 * @return void
	 */
	public function handle_submission(): void {
		if ( ! $this->nonces->verify_fields_nonce() ) {
			return;
		}

		$option = ALGOWOO_DB_OPTION . ALGOWOO_EXCLUDED_FIELDS;

		if ( is_string( filter_input( INPUT_POST, 'algolia_woo_indexer_fields_reset', FILTER_DEFAULT ) ) ) {
			delete_option( $option );
			$this->screens->queue_success_notice( __( 'Default field selection restored. All fields will be sent.', 'algolia-woo-indexer' ) );
			return;
		}

		update_option( $option, $this->selection->sanitize_submission( $this->screens->get_posted_field_keys() ) );
		$this->screens->queue_success_notice( __( 'Field selection saved.', 'algolia-woo-indexer' ) );
	}

	/**
	 * Print the Indexed Fields page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Action not allowed.', 'algolia-woo-indexer' ) );
		}
		?>
		<div class="wrap algowoo-settings algowoo-indexed-fields">
			<h1><?php echo esc_html__( 'Indexed Fields', 'algolia-woo-indexer' ); ?></h1>
			<p><?php echo esc_html__( 'Choose which product data is sent to Algolia. Everything is sent by default.', 'algolia-woo-indexer' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=algolia-woo-indexer-fields' ) ); ?>">
				<?php wp_nonce_field( 'algolia_woo_indexer_fields_nonce_action', 'algolia_woo_indexer_fields_nonce_name' ); ?>
				<div id="poststuff">
					<div id="post-body" class="metabox-holder columns-2">
						<div id="post-body-content">
							<?php
							foreach ( $this->selection->get_catalog()->get_field_groups() as $group_key => $group ) {
								$this->render_group( (string) $group_key, $group );
							}
							?>
						</div>
						<div id="postbox-container-1" class="postbox-container">
							<?php $this->render_summary(); ?>
						</div>
					</div>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Print one card for a group of fields.
	 *
	 * @param string                                                                                                                     $group_key Group key, such as 'details'.
	 * @param array{label:string, description:string, fields: list<array{key:string,label:string,record_key:string,description:string}>} $group     Group definition.
	 * @return void
	 */
	private function render_group( string $group_key, array $group ): void {
		$heading_id     = 'algowoo-group-' . sanitize_key( $group_key );
		$description_id = $heading_id . '-description';
		/* translators: %s: name of a group of fields, such as Pricing. */
		$group_suffix = sprintf( __( 'in %s', 'algolia-woo-indexer' ), $group['label'] );
		?>
		<div class="postbox algowoo-group" data-algowoo-group="<?php echo esc_attr( $group_key ); ?>">
			<div class="postbox-header">
				<h2 class="hndle" id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $group['label'] ); ?></h2>
				<?php if ( count( $group['fields'] ) >= 2 ) : ?>
					<div class="handle-actions algowoo-group-actions hide-if-no-js">
						<button type="button" class="button-link" data-algowoo-action="all"><?php echo esc_html__( 'Select all', 'algolia-woo-indexer' ); ?> <span class="screen-reader-text"><?php echo esc_html( $group_suffix ); ?></span></button>
						<span aria-hidden="true">|</span>
						<button type="button" class="button-link" data-algowoo-action="none"><?php echo esc_html__( 'Deselect all', 'algolia-woo-indexer' ); ?> <span class="screen-reader-text"><?php echo esc_html( $group_suffix ); ?></span></button>
					</div>
				<?php endif; ?>
			</div>
			<div class="inside">
				<fieldset aria-describedby="<?php echo esc_attr( $description_id ); ?>">
					<legend class="screen-reader-text"><span><?php echo esc_html( $group['label'] ); ?></span></legend>
					<p class="algowoo-group-description" id="<?php echo esc_attr( $description_id ); ?>"><?php echo esc_html( $group['description'] ); ?></p>
					<?php
					if ( empty( $group['fields'] ) ) {
						$this->render_empty_attributes();
					}
					foreach ( $group['fields'] as $field ) {
						$this->render_field( $field );
					}
					?>
				</fieldset>
			</div>
		</div>
		<?php
	}

	/**
	 * Print one field checkbox with its description and record key.
	 *
	 * @param array{key:string,label:string,record_key:string,description:string} $field Field definition.
	 * @return void
	 */
	private function render_field( array $field ): void {
		$field_id       = 'algowoo-field-' . sanitize_key( str_replace( array( '.', ':' ), '-', $field['key'] ) );
		$description_id = $field_id . '-description';
		?>
		<div class="algowoo-field">
			<label for="<?php echo esc_attr( $field_id ); ?>"><input type="checkbox" name="algolia_woo_indexer_fields[]" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $field['key'] ); ?>" aria-describedby="<?php echo esc_attr( $description_id ); ?>" <?php checked( $this->selection->is_enabled( $field['key'] ) ); ?> /> <?php echo esc_html( $field['label'] ); ?></label>
			<p class="description" id="<?php echo esc_attr( $description_id ); ?>">
				<?php echo esc_html( $field['description'] ); ?>
				<?php
				printf(
					/* translators: %s: name of the field in the Algolia record, such as product_name. */
					esc_html__( 'Sent as %s.', 'algolia-woo-indexer' ),
					'<code>' . esc_html( $field['record_key'] ) . '</code>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Explain how to add product attributes when the store has none.
	 *
	 * @return void
	 */
	private function render_empty_attributes(): void {
		?>
		<p><strong><?php echo esc_html__( 'No product attributes yet.', 'algolia-woo-indexer' ); ?></strong></p>
		<p class="description"><?php echo esc_html__( 'Attributes such as Color and Size appear here once you create them, and are then sent automatically.', 'algolia-woo-indexer' ); ?></p>
		<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=product_attributes' ) ); ?>"><?php echo esc_html__( 'Create attributes under Products → Attributes', 'algolia-woo-indexer' ); ?></a></p>
		<?php
	}

	/**
	 * Print the summary card with the live field count and the save buttons.
	 *
	 * The count is rendered here for the saved selection, and
	 * assets/js/indexed-fields.js keeps it current as boxes are ticked, using
	 * the translated format in data-algowoo-format. The total cannot change on
	 * the page, so the plural form chosen here stays correct.
	 *
	 * @return void
	 */
	private function render_summary(): void {
		$keys    = $this->selection->get_catalog()->get_all_keys();
		$total   = count( $keys );
		$enabled = count( array_filter( $keys, array( $this->selection, 'is_enabled' ) ) );
		/* translators: 1: number of fields that will be sent, 2: total number of fields. */
		$format = _n( 'Sending %1$s of %2$s field', 'Sending %1$s of %2$s fields', $total, 'algolia-woo-indexer' );
		?>
		<div class="postbox algowoo-summary">
			<div class="postbox-header">
				<h2 class="hndle"><?php echo esc_html__( 'Summary', 'algolia-woo-indexer' ); ?></h2>
			</div>
			<div class="inside">
				<p class="algowoo-count" aria-live="polite" data-algowoo-format="<?php echo esc_attr( $format ); ?>" data-algowoo-total="<?php echo esc_attr( (string) $total ); ?>"><?php echo esc_html( sprintf( $format, number_format_i18n( $enabled ), number_format_i18n( $total ) ) ); ?></p>
				<p class="description"><?php echo esc_html__( 'The product ID is always sent, so Algolia can tell your products apart.', 'algolia-woo-indexer' ); ?></p>
				<p class="description">
					<?php
					printf(
						/* translators: %s: link to the plugin's Settings page. */
						esc_html__( 'Changes apply the next time products are sent. To update products already in Algolia, send them again from the %s.', 'algolia-woo-indexer' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=algolia-woo-indexer-settings' ) ) . '">' . esc_html__( 'Settings page', 'algolia-woo-indexer' ) . '</a>'
					);
					?>
				</p>
			</div>
			<div class="algowoo-summary-actions">
				<?php
				// Save comes first in the source so it is the form's default button; CSS shows it on the right.
				submit_button( __( 'Save Changes', 'algolia-woo-indexer' ), 'primary large', 'submit', false );
				?>
				<button type="submit" name="algolia_woo_indexer_fields_reset" value="1" class="button-link algowoo-reset"><?php echo esc_html__( 'Restore defaults', 'algolia-woo-indexer' ); ?></button>
			</div>
		</div>
		<?php
	}
}
