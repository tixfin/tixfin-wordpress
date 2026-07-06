<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin bootstrap (singleton).
 */
class Tixfin_Plugin {

	private static $instance = null;

	private $settings;
	private $api_client;
	private $rest_controller;
	private $blocks;
	private $shortcodes;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->settings        = new Tixfin_Settings();
		$this->api_client      = new Tixfin_Api_Client();
		$this->rest_controller = new Tixfin_Rest_Controller( $this->api_client );
		$this->blocks          = new Tixfin_Blocks( $this->api_client );
		$this->shortcodes      = new Tixfin_Shortcodes( $this->blocks );

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );

		$this->settings->init();
		$this->rest_controller->init();
		$this->blocks->init();
		$this->shortcodes->init();
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'tixfin', false, dirname( plugin_basename( TIXFIN_WP_FILE ) ) . '/languages' );
	}

	public function api_client() {
		return $this->api_client;
	}

	public function blocks() {
		return $this->blocks;
	}

	public static function activate() {
		flush_rewrite_rules();
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}
}
