<?php
/**
 * Server-side render for tixfin/event-list.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner block content (unused, block has no children).
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo Tixfin_Plugin::instance()->blocks()->render_event_list( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
