<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin settings page under Settings > Tixfin.
 *
 * Holds the connection details for the tenant's Tixfin backend. The two bearer
 * tokens (discount preview / voucher validate) are server-side secrets — they
 * are only ever read in PHP (Tixfin_Api_Client) and never sent to the browser.
 */
class Tixfin_Settings {

	const OPTION_GROUP = 'tixfin_settings';
	const PAGE_SLUG    = 'tixfin-settings';

	const OPT_API_BASE_URL       = 'tixfin_api_base_url';
	const OPT_PROJECT_SLUG       = 'tixfin_project_slug';
	const OPT_DISCOUNT_TOKEN     = 'tixfin_discount_preview_token';
	const OPT_VOUCHER_TOKEN      = 'tixfin_voucher_validate_token';
	const OPT_CACHE_TTL          = 'tixfin_cache_ttl';

	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public function register_menu() {
		add_options_page(
			__( 'Tixfin', 'tixfin' ),
			__( 'Tixfin', 'tixfin' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function register_settings() {
		register_setting( self::OPTION_GROUP, self::OPT_API_BASE_URL, array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_base_url' ),
			'default'           => 'https://api.tixfin.com',
		) );

		register_setting( self::OPTION_GROUP, self::OPT_PROJECT_SLUG, array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_title',
			'default'           => '',
		) );

		register_setting( self::OPTION_GROUP, self::OPT_DISCOUNT_TOKEN, array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		) );

		register_setting( self::OPTION_GROUP, self::OPT_VOUCHER_TOKEN, array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		) );

		register_setting( self::OPTION_GROUP, self::OPT_CACHE_TTL, array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 60,
		) );

		add_settings_section(
			'tixfin_connection',
			__( 'Connection', 'tixfin' ),
			function () {
				echo '<p>' . esc_html__( 'Connect this site to your Tixfin project. Find your project slug and API base URL in your Tixfin dashboard.', 'tixfin' ) . '</p>';
			},
			self::PAGE_SLUG
		);

		$this->add_field( self::OPT_API_BASE_URL, __( 'API Base URL', 'tixfin' ), 'text' );
		$this->add_field( self::OPT_PROJECT_SLUG, __( 'Project Slug', 'tixfin' ), 'text' );

		add_settings_section(
			'tixfin_secrets',
			__( 'Server-side Secrets', 'tixfin' ),
			function () {
				echo '<p>' . esc_html__( 'Optional. Required only if your Tixfin project uses automatic discount actions or voucher codes. These tokens are stored server-side and are never exposed to visitors.', 'tixfin' ) . '</p>';
			},
			self::PAGE_SLUG
		);

		$this->add_field( self::OPT_DISCOUNT_TOKEN, __( 'Discount Preview Bearer Token', 'tixfin' ), 'password' );
		$this->add_field( self::OPT_VOUCHER_TOKEN, __( 'Voucher Validate Bearer Token', 'tixfin' ), 'password' );

		add_settings_section(
			'tixfin_advanced',
			__( 'Advanced', 'tixfin' ),
			'__return_empty_string',
			self::PAGE_SLUG
		);

		$this->add_field( self::OPT_CACHE_TTL, __( 'Cache TTL (seconds)', 'tixfin' ), 'number' );
	}

	private function add_field( $option, $label, $type ) {
		add_settings_field(
			$option,
			$label,
			function () use ( $option, $type ) {
				$value = get_option( $option, '' );
				printf(
					'<input type="%1$s" name="%2$s" id="%2$s" value="%3$s" class="regular-text" autocomplete="off" />',
					esc_attr( $type ),
					esc_attr( $option ),
					esc_attr( $value )
				);
			},
			self::PAGE_SLUG,
			'text' === $type || 'number' === $type
				? ( self::OPT_API_BASE_URL === $option || self::OPT_PROJECT_SLUG === $option ? 'tixfin_connection' : 'tixfin_advanced' )
				: 'tixfin_secrets'
		);
	}

	public function sanitize_base_url( $value ) {
		$value = untrailingslashit( trim( (string) $value ) );
		return esc_url_raw( $value );
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Tixfin Settings', 'tixfin' ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	public static function api_base_url() {
		return get_option( self::OPT_API_BASE_URL, 'https://api.tixfin.com' );
	}

	public static function project_slug() {
		return get_option( self::OPT_PROJECT_SLUG, '' );
	}

	public static function discount_token() {
		return get_option( self::OPT_DISCOUNT_TOKEN, '' );
	}

	public static function voucher_token() {
		return get_option( self::OPT_VOUCHER_TOKEN, '' );
	}

	public static function cache_ttl() {
		$ttl = (int) get_option( self::OPT_CACHE_TTL, 60 );
		return max( 0, $ttl );
	}

	public static function is_configured() {
		return '' !== self::project_slug() && '' !== self::api_base_url();
	}
}
