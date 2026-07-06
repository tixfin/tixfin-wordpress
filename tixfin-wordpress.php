<?php
/**
 * Plugin Name:       Tixfin
 * Plugin URI:        https://tixfin.com
 * Description:       Sell Tixfin event tickets natively inside WordPress — event listings, ticket selection and guest checkout, powered directly by the Tixfin REST API.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Tixfin
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tixfin
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TIXFIN_WP_VERSION', '0.1.0' );
define( 'TIXFIN_WP_FILE', __FILE__ );
define( 'TIXFIN_WP_DIR', plugin_dir_path( __FILE__ ) );
define( 'TIXFIN_WP_URL', plugin_dir_url( __FILE__ ) );

require_once TIXFIN_WP_DIR . 'includes/class-tixfin-settings.php';
require_once TIXFIN_WP_DIR . 'includes/class-tixfin-api-client.php';
require_once TIXFIN_WP_DIR . 'includes/class-tixfin-rest-controller.php';
require_once TIXFIN_WP_DIR . 'includes/class-tixfin-blocks.php';
require_once TIXFIN_WP_DIR . 'includes/class-tixfin-shortcodes.php';
require_once TIXFIN_WP_DIR . 'includes/class-tixfin-plugin.php';

register_activation_hook( TIXFIN_WP_FILE, array( 'Tixfin_Plugin', 'activate' ) );
register_deactivation_hook( TIXFIN_WP_FILE, array( 'Tixfin_Plugin', 'deactivate' ) );

Tixfin_Plugin::instance();
