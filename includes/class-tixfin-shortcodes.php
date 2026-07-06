<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode fallback for classic themes / page builders that don't use the
 * block editor. Delegates to the same rendering helpers as the blocks so
 * both entry points stay in sync.
 */
class Tixfin_Shortcodes {

	/** @var Tixfin_Blocks */
	private $blocks;

	public function __construct( Tixfin_Blocks $blocks ) {
		$this->blocks = $blocks;
	}

	public function init() {
		add_shortcode( 'tixfin_events', array( $this, 'render_events' ) );
		add_shortcode( 'tixfin_checkout', array( $this, 'render_checkout' ) );
	}

	public function render_events( $atts ) {
		$atts = shortcode_atts( array(
			'per_page'      => 6,
			'layout'        => 'grid',
			'detail_page_id' => 0,
		), $atts, 'tixfin_events' );

		$this->blocks->enqueue_event_list_assets_for_shortcode();

		return $this->blocks->render_event_list( array(
			'eventsPerPage' => (int) $atts['per_page'],
			'layout'        => $atts['layout'],
			'detailPageId'  => (int) $atts['detail_page_id'],
		) );
	}

	public function render_checkout( $atts ) {
		$atts = shortcode_atts( array(
			'event_id' => '',
		), $atts, 'tixfin_checkout' );

		$this->blocks->enqueue_checkout_assets_for_shortcode();

		return $this->blocks->render_ticket_checkout( array(
			'eventId' => $atts['event_id'],
		) );
	}
}
