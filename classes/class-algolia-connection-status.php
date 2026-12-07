<?php
/**
 * Algolia connection checking and settings-page status notices.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Check Algolia search access and render safe connection diagnostics.
 */
final class AlgoliaConnectionStatus {

	/**
	 * Empty search request body, which needs search permission and returns no records.
	 */
	private const QUERY_BODY = '{"query":"","hitsPerPage":0,"analytics":false}';

	/**
	 * Connection status cached only for the current settings-page request.
	 *
	 * @var array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool}|null
	 */
	private $connection_status = null;

	/**
	 * Remove the secret key from diagnostic text before it can be displayed.
	 *
	 * @param string   $message  Diagnostic text from WordPress or Algolia.
	 * @param string[] $api_keys Configured API keys to redact.
	 * @return string Plain text with the secret redacted and a bounded length.
	 */
	private function sanitize_connection_diagnostic( $message, $api_keys ) {
		foreach ( $api_keys as $api_key ) {
			$message = str_replace( array( $api_key, rawurlencode( $api_key ) ), '[redacted]', $message );
		}
		return wp_html_excerpt( sanitize_text_field( $message ), 500, '…' );
	}

	/**
	 * Check authenticated index access once per request, without changing records.
	 *
	 * An empty search requires search permission and returns no product records.
	 * This uses the Search API Key, never the separate Write API Key.
	 *
	 * @param array<string, mixed> $settings Saved connection settings from the main plugin wrapper.
	 * @return array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} Notice type, emoji, title, explanatory message, and 'connected' => true
	 *               when Algolia accepted the keys.
	 */
	public function get_algolia_connection_status( $settings ) {
		if ( null !== $this->connection_status ) {
			return $this->connection_status;
		}

		$status = array(
			'type'    => 'warning',
			'emoji'   => '⚙️',
			'title'   => __( 'Connect your shop to Algolia', 'algolia-woo-indexer' ),
			'message' => __( 'Fill in the four fields below and save. The connection is then checked each time you open this page.', 'algolia-woo-indexer' ),
		);

		// Do not allow this public method to expose connection details to other users.
		if ( ! current_user_can( 'manage_options' ) ) {
			return $status;
		}

		$settings                = $this->normalize_algolia_connection_settings( $settings );
		$this->connection_status = $status;
		if ( null !== $settings ) {
			$this->connection_status = $this->check_algolia_connection( $settings );
		}

		return $this->connection_status;
	}

	/**
	 * Normalize complete settings, rejecting missing values and placeholders.
	 *
	 * @param array<string, mixed> $settings Saved connection settings.
	 * @return array<string, string>|null Trimmed settings, or null when configuration is incomplete.
	 */
	private function normalize_algolia_connection_settings( $settings ) {
		foreach ( $settings as $name => $value ) {
			if ( ! is_string( $value ) || '' === trim( $value ) || 0 === strcasecmp( trim( $value ), CHANGE_ME ) ) {
				return null;
			}
			$settings[ $name ] = trim( $value );
		}

		return $settings;
	}

	/**
	 * Make one connection-check request using normalized settings.
	 *
	 * @param array<string, string> $settings Complete, trimmed connection settings.
	 * @return array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} Connection notice, including diagnostics when needed.
	 */
	private function check_algolia_connection( $settings ) {
		$status = array(
			'type'    => 'error',
			'emoji'   => '❌',
			'title'   => __( 'Could not connect to Algolia', 'algolia-woo-indexer' ),
			'message' => __( 'Check that the Application ID, Search API Key and index name match your Algolia dashboard, then save again.', 'algolia-woo-indexer' ),
		);

		// Constrain the hostname to an Algolia application, never an arbitrary URL.
		if ( ! preg_match( '/^[a-zA-Z0-9]+$/', $settings['application_id'] ) ) {
			$status['title']   = __( 'Check your Application ID', 'algolia-woo-indexer' );
			$status['message'] = __( 'The Application ID can only contain letters and numbers. You can copy it from the API Keys page in your Algolia dashboard.', 'algolia-woo-indexer' );
			return $status;
		}

		$url = 'https://' . $settings['application_id'] . '.algolia.net/1/indexes/' . rawurlencode( $settings['index_name'] ) . '/query';

		// One bounded request, with no redirects that could forward the secret key.
		$response = wp_remote_post(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 65536,
				'headers'             => array(
					'X-Algolia-Application-Id' => $settings['application_id'],
					'X-Algolia-API-Key'        => $settings['search_api_key'],
					'Content-Type'             => 'application/json',
				),
				'body'                => self::QUERY_BODY,
			)
		);

		return $this->get_algolia_response_status( $response, $settings, $status );
	}

	/**
	 * Translate an HTTP or transport response into a connection notice.
	 *
	 * @param array<string, mixed>|\WP_Error                                                                         $response WordPress HTTP response or transport error.
	 * @param array<string, string>                                                                                  $settings Connection settings containing the keys to redact.
	 * @param array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} $status Default error notice.
	 * @return array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} Connection notice with redacted diagnostic details on failure.
	 */
	private function get_algolia_response_status( $response, $settings, $status ) {
		if ( $response instanceof \WP_Error ) {
			return $this->get_transport_error_status( $response, $settings, $status );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		// A search response always has a hits array, even with hitsPerPage set to 0.
		if ( 200 === $code && is_array( $body['hits'] ?? null ) ) {
			return array(
				'type'      => 'success',
				'emoji'     => '✅',
				'title'     => __( 'Connected to Algolia', 'algolia-woo-indexer' ),
				'message'   => __( 'Your shop is connected and ready to send products.', 'algolia-woo-indexer' ),
				'connected' => true,
			);
		}

		// A 404 means Algolia accepted the keys and only the index is missing.
		return 404 === $code
			? $this->get_missing_index_status( $settings, $status )
			: $this->get_http_error_status( $response, $code, $body, $settings, $status );
	}

	/**
	 * Describe a transport error, such as a DNS failure or a blocked connection.
	 *
	 * @param \WP_Error                                                                                              $response Transport error from the WordPress HTTP API.
	 * @param array<string, string>                                                                                  $settings Connection settings containing the keys to redact.
	 * @param array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} $status Default error notice.
	 * @return array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} Connection notice with redacted transport details.
	 */
	private function get_transport_error_status( $response, $settings, $status ) {
		$status['title']   = __( 'Could not reach Algolia', 'algolia-woo-indexer' );
		$status['message'] = __( 'Your website could not reach Algolia. First check that the Application ID is correct. If it is, your hosting provider may be blocking the connection: send them the technical details below.', 'algolia-woo-indexer' );
		$status['details'] = $this->sanitize_connection_diagnostic(
			sprintf(
				/* translators: 1: WordPress HTTP error code, 2: Transport error message. */
				__( 'Transport error (%1$s): %2$s', 'algolia-woo-indexer' ),
				$response->get_error_code(),
				$response->get_error_message()
			),
			array( $settings['api_key'], $settings['search_api_key'] )
		);
		return $status;
	}

	/**
	 * Describe a missing index, which Algolia reports after accepting the keys.
	 *
	 * A missing index is expected for a new shop, so there is nothing to debug and
	 * the notice has no details.
	 *
	 * @param array<string, string>                                                                                  $settings Connection settings containing the index name.
	 * @param array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} $status Default error notice.
	 * @return array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} Connected warning notice.
	 */
	private function get_missing_index_status( $settings, $status ) {
		$status['type']    = 'warning';
		$status['emoji']   = '⚠️';
		$status['title']   = __( 'Connected, but the index does not exist yet', 'algolia-woo-indexer' );
		$status['message'] = sprintf(
			/* translators: %s: Algolia index name. */
			__( 'There is no index called "%s" in Algolia yet. It is created the first time you send products. If it should already exist, check the spelling.', 'algolia-woo-indexer' ),
			$settings['index_name']
		);
		$status['connected'] = true;
		return $status;
	}

	/**
	 * Describe a failed HTTP response, with advice for the codes a shop owner can act on.
	 *
	 * @param array<string, mixed>                                                                                   $response WordPress HTTP response.
	 * @param mixed                                                                                                  $code HTTP response code.
	 * @param mixed                                                                                                  $body Decoded JSON response body.
	 * @param array<string, string>                                                                                  $settings Connection settings containing the keys to redact.
	 * @param array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} $status Default error notice.
	 * @return array{type: string, emoji: string, title: string, message: string, details?: string, connected?: bool} Connection notice with redacted HTTP details.
	 */
	private function get_http_error_status( $response, $code, $body, $settings, $status ) {
		$details = $this->sanitize_connection_diagnostic(
			sprintf(
				/* translators: 1: HTTP response code, 2: HTTP reason phrase, 3: API error or response diagnostic. */
				__( 'HTTP %1$d (%2$s): %3$s', 'algolia-woo-indexer' ),
				$code,
				wp_remote_retrieve_response_message( $response ),
				$this->get_algolia_response_reason( $body, $code )
			),
			array( $settings['api_key'], $settings['search_api_key'] )
		);

		$rejected_key = array(
			'title'   => __( 'Algolia did not accept the Search API Key', 'algolia-woo-indexer' ),
			'message' => __( 'Copy the Search API Key from the same Algolia application as the Application ID, paste it below and save again.', 'algolia-woo-indexer' ),
		);
		$advice       = array(
			400 => array(
				'message' => __( 'Algolia could not use these settings. Check the Application ID and index name, then save again.', 'algolia-woo-indexer' ),
			),
			401 => $rejected_key,
			403 => $rejected_key,
			429 => array(
				'title'   => __( 'Algolia is busy', 'algolia-woo-indexer' ),
				'message' => __( 'Too many requests were sent in a short time. Wait a minute, then reload this page.', 'algolia-woo-indexer' ),
			),
			500 => array(
				'title'   => __( 'Algolia is having problems', 'algolia-woo-indexer' ),
				'message' => __( 'This is usually temporary. Reload this page in a few minutes.', 'algolia-woo-indexer' ),
			),
		);

		// Every 5xx response gets the same advice. Other codes, and a malformed
		// response whose code is '' or null, keep the default notice.
		$key = (int) $code >= 500 ? 500 : (int) $code;
		return array_merge( $status, array( 'details' => $details ), $advice[ $key ] ?? array() );
	}

	/**
	 * Describe the API error or unexpected response without exposing raw HTML.
	 *
	 * @param mixed $body Decoded JSON response body.
	 * @param int   $code HTTP response code.
	 * @return string Diagnostic explanation before secret redaction.
	 */
	private function get_algolia_response_reason( $body, $code ) {
		$reason = __( 'The response did not include an Algolia error message.', 'algolia-woo-indexer' );
		if ( is_array( $body ) && isset( $body['message'] ) && is_string( $body['message'] ) ) {
			$reason = $body['message'];
		} elseif ( ! is_array( $body ) ) {
			$reason = __( 'The response was not valid JSON. A proxy, firewall, or upstream service may have returned it instead of Algolia.', 'algolia-woo-indexer' );
		} elseif ( 200 === $code ) {
			$reason = __( 'Algolia returned an unexpected search response, so index access could not be verified.', 'algolia-woo-indexer' );
		}
		return $reason;
	}

	/**
	 * Display the connection status before the settings forms.
	 *
	 * @param array<string, mixed> $settings Saved connection settings from the main plugin wrapper.
	 * @return void
	 */
	public function display_algolia_connection_status( $settings ) {
		$status = $this->get_algolia_connection_status( $settings );
		?>
		<div class="notice notice-<?php echo esc_attr( $status['type'] ); ?> inline">
			<p><strong><?php echo esc_html( $status['title'] ); ?></strong></p>
			<p><?php echo esc_html( $status['message'] ); ?></p>
			<?php if ( ! empty( $status['details'] ) ) : ?>
				<details class="algowoo-connection-details">
					<summary><?php echo esc_html__( 'Technical details', 'algolia-woo-indexer' ); ?></summary>
					<p><?php echo esc_html__( 'Useful for your developer or hosting provider. API keys are never shown.', 'algolia-woo-indexer' ); ?></p>
					<p><code><?php echo esc_html( $status['details'] ); ?></code></p>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}
}
