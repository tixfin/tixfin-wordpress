<?php
/**
 * Server-side render for tixfin/ticket-checkout.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner block content (unused, block has no children).
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo Tixfin_Plugin::instance()->blocks()->render_ticket_checkout( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
