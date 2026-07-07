<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$options = array(
	'tixfin_api_base_url',
	'tixfin_project_slug',
	'tixfin_discount_preview_token',
	'tixfin_voucher_validate_token',
	'tixfin_cache_ttl',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tixfin\\_%' OR option_name LIKE '\\_transient\\_timeout\\_tixfin\\_%'" );
