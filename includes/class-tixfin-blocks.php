<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Gutenberg blocks and holds the shared rendering helpers used
 * by both the blocks (via each block's render.php) and the shortcodes
 * fallback (Tixfin_Shortcodes).
 */
class Tixfin_Blocks {

	/** @var Tixfin_Api_Client */
	private $client;

	public function __construct( Tixfin_Api_Client $client ) {
		$this->client = $client;
	}

	public function init() {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	public function register_blocks() {
		$event_list_dir      = TIXFIN_WP_DIR . 'build/blocks/event-list';
		$ticket_checkout_dir = TIXFIN_WP_DIR . 'build/blocks/ticket-checkout';

		if ( file_exists( $event_list_dir . '/block.json' ) ) {
			register_block_type( $event_list_dir );
		}

		if ( file_exists( $ticket_checkout_dir . '/block.json' ) ) {
			register_block_type( $ticket_checkout_dir );
		}
	}

	public function client() {
		return $this->client;
	}

	/**
	 * Analogous to enqueue_checkout_assets_for_shortcode(): the event-list
	 * block's style is enqueued automatically by WordPress core when the
	 * block renders; the shortcode fallback needs it enqueued explicitly.
	 */
	public function enqueue_event_list_assets_for_shortcode() {
		wp_enqueue_style(
			'tixfin-event-list-style-shortcode',
			TIXFIN_WP_URL . 'build/blocks/event-list/style-view.css',
			array(),
			TIXFIN_WP_VERSION
		);
	}

	/**
	 * Shared event-list markup, used by the block's render.php and by
	 * [tixfin_events].
	 */
	public function render_event_list( array $attributes ) {
		$events_per_page = isset( $attributes['eventsPerPage'] ) ? (int) $attributes['eventsPerPage'] : 6;
		$detail_page_id   = isset( $attributes['detailPageId'] ) ? (int) $attributes['detailPageId'] : 0;
		$layout           = isset( $attributes['layout'] ) && 'list' === $attributes['layout'] ? 'list' : 'grid';

		if ( ! Tixfin_Settings::is_configured() ) {
			return $this->notice( __( 'Tixfin is not configured yet. An administrator needs to set the API base URL and project slug under Settings > Tixfin.', 'tixfin' ) );
		}

		$result = $this->client->list_events( 0, $events_per_page );

		if ( is_wp_error( $result ) ) {
			return $this->notice( sprintf(
				/* translators: %s: error message */
				__( 'Could not load events: %s', 'tixfin' ),
				esc_html( $result->get_error_message() )
			) );
		}

		if ( $result['code'] < 200 || $result['code'] >= 300 || ! is_array( $result['body'] ) ) {
			return $this->notice( __( 'Could not load events right now. Please try again later.', 'tixfin' ) );
		}

		$items = isset( $result['body']['items'] ) && is_array( $result['body']['items'] ) ? $result['body']['items'] : array();

		if ( empty( $items ) ) {
			return $this->notice( __( 'No upcoming events right now.', 'tixfin' ) );
		}

		ob_start();
		?>
		<div class="tixfin-event-list tixfin-event-list--<?php echo esc_attr( $layout ); ?>">
			<?php foreach ( $items as $event ) : ?>
				<?php
				$event_id  = isset( $event['eventId'] ) ? $event['eventId'] : '';
				$name      = isset( $event['name'] ) ? $event['name'] : '';
				$location  = isset( $event['location'] ) ? $event['location'] : '';
				$starts_at = isset( $event['startsAt'] ) ? $event['startsAt'] : '';
				$detail_url = $this->build_detail_url( $detail_page_id, $event_id );
				?>
				<article class="tixfin-event-card">
					<h3 class="tixfin-event-card__title"><?php echo esc_html( $name ); ?></h3>
					<?php if ( $starts_at ) : ?>
						<p class="tixfin-event-card__date"><?php echo esc_html( $this->format_datetime( $starts_at ) ); ?></p>
					<?php endif; ?>
					<?php if ( $location ) : ?>
						<p class="tixfin-event-card__location"><?php echo esc_html( $location ); ?></p>
					<?php endif; ?>
					<a class="tixfin-event-card__cta" href="<?php echo esc_url( $detail_url ); ?>">
						<?php esc_html_e( 'View tickets', 'tixfin' ); ?>
					</a>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	private function build_detail_url( $detail_page_id, $event_id ) {
		if ( $detail_page_id > 0 ) {
			$page_url = get_permalink( $detail_page_id );
			if ( $page_url ) {
				return add_query_arg( 'tixfin_event_id', rawurlencode( $event_id ), $page_url );
			}
		}
		return add_query_arg( 'tixfin_event_id', rawurlencode( $event_id ) );
	}

	private function format_datetime( $iso_string ) {
		$timestamp = strtotime( $iso_string );
		if ( ! $timestamp ) {
			return $iso_string;
		}
		return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Shared checkout container markup + asset enqueue, used by the block's
	 * render.php and by [tixfin_checkout].
	 */
	public function render_ticket_checkout( array $attributes ) {
		$event_id = isset( $attributes['eventId'] ) && '' !== $attributes['eventId']
			? sanitize_text_field( $attributes['eventId'] )
			: sanitize_text_field( isset( $_GET['tixfin_event_id'] ) ? wp_unslash( $_GET['tixfin_event_id'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! Tixfin_Settings::is_configured() ) {
			return $this->notice( __( 'Tixfin is not configured yet. An administrator needs to set the API base URL and project slug under Settings > Tixfin.', 'tixfin' ) );
		}

		if ( '' === $event_id ) {
			return $this->notice( __( 'No event selected. Link to this page with a ?tixfin_event_id=... query parameter, or set a fixed Event ID on the block.', 'tixfin' ) );
		}

		$instance_id = wp_unique_id( 'tixfin-checkout-' );

		return sprintf(
			'<div id="%1$s" class="tixfin-checkout" data-tixfin-event-id="%2$s" data-tixfin-rest-url="%3$s" data-tixfin-nonce="%4$s" data-tixfin-i18n="%5$s">%6$s</div>',
			esc_attr( $instance_id ),
			esc_attr( $event_id ),
			esc_attr( esc_url_raw( rest_url( 'tixfin/v1' ) ) ),
			esc_attr( wp_create_nonce( 'wp_rest' ) ),
			esc_attr( wp_json_encode( $this->checkout_i18n() ) ),
			esc_html__( 'Loading tickets…', 'tixfin' )
		);
	}

	private function checkout_i18n() {
		return array(
			'loading'          => __( 'Loading tickets…', 'tixfin' ),
			'loadError'        => __( 'Could not load this event. Please try again later.', 'tixfin' ),
			'soldOut'          => __( 'Sold out', 'tixfin' ),
			'quantity'         => __( 'Quantity', 'tixfin' ),
			'email'            => __( 'Email', 'tixfin' ),
			'birthDate'        => __( 'Date of birth', 'tixfin' ),
			'firstName'        => __( 'First name', 'tixfin' ),
			'lastName'         => __( 'Last name', 'tixfin' ),
			'voucherCode'      => __( 'Voucher code', 'tixfin' ),
			'applyVoucher'     => __( 'Apply', 'tixfin' ),
			'buyTickets'       => __( 'Buy tickets', 'tixfin' ),
			'processing'       => __( 'Processing…', 'tixfin' ),
			'selectAtLeastOne' => __( 'Select at least one ticket.', 'tixfin' ),
			'requiredFields'   => __( 'Email and date of birth are required.', 'tixfin' ),
			'checkoutError'    => __( 'Checkout failed. Please check your details and try again.', 'tixfin' ),
			'successEmail'     => __( 'Your tickets have been booked! Check your email for confirmation.', 'tixfin' ),
			'total'            => __( 'Total', 'tixfin' ),
		);
	}

	/**
	 * The block's viewScript/style (declared in block.json) are enqueued
	 * automatically by WordPress core whenever `tixfin/ticket-checkout`
	 * renders through the normal block pipeline. The shortcode fallback
	 * bypasses that pipeline entirely, so it needs to enqueue explicitly.
	 */
	public function enqueue_checkout_assets_for_shortcode() {
		$script_asset_file = TIXFIN_WP_DIR . 'build/blocks/ticket-checkout/view.asset.php';
		$deps              = array();
		$version           = TIXFIN_WP_VERSION;

		if ( file_exists( $script_asset_file ) ) {
			$asset   = include $script_asset_file;
			$deps    = isset( $asset['dependencies'] ) ? $asset['dependencies'] : array();
			$version = isset( $asset['version'] ) ? $asset['version'] : $version;
		}

		wp_enqueue_script(
			'tixfin-checkout-view-shortcode',
			TIXFIN_WP_URL . 'build/blocks/ticket-checkout/view.js',
			$deps,
			$version,
			true
		);

		wp_enqueue_style(
			'tixfin-checkout-style-shortcode',
			TIXFIN_WP_URL . 'build/blocks/ticket-checkout/style-view.css',
			array(),
			$version
		);
	}

	private function notice( $message ) {
		return sprintf( '<p class="tixfin-notice">%s</p>', esc_html( $message ) );
	}
}
