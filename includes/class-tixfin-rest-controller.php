<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP REST API proxy (`tixfin/v1`) in front of the Tixfin backend.
 *
 * Blocks and shortcodes talk to these same-origin routes instead of the
 * backend directly, so: no CORS setup needed on the backend, the project
 * slug is injected server-side, and the two bearer-gated endpoints
 * (discount preview / voucher validate) never need their secret token to
 * leave the server.
 */
class Tixfin_Rest_Controller {

	const NAMESPACE_ = 'tixfin/v1';

	/** @var Tixfin_Api_Client */
	private $client;

	public function __construct( Tixfin_Api_Client $client ) {
		$this->client = $client;
	}

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route( self::NAMESPACE_, '/events', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_events' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'page'      => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
				'size'      => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
				'projectId' => array( 'type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ),
			),
		) );

		register_rest_route( self::NAMESPACE_, '/events/(?P<id>[A-Za-z0-9\-]+)', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_event' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'id'              => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				'includeInactive' => array( 'type' => 'boolean', 'default' => false ),
			),
		) );

		register_rest_route( self::NAMESPACE_, '/tickets/catalog', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_ticket_catalog' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'eventId'   => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				'projectId' => array( 'type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ),
				'page'      => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
				'size'      => array( 'type' => 'integer', 'default' => 50, 'sanitize_callback' => 'absint' ),
			),
		) );

		register_rest_route( self::NAMESPACE_, '/tenant-config', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_tenant_config' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( self::NAMESPACE_, '/checkout/guest', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'post_guest_checkout' ),
			'permission_callback' => array( $this, 'check_nonce' ),
		) );

		register_rest_route( self::NAMESPACE_, '/discount-preview', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_discount_preview' ),
			'permission_callback' => array( $this, 'check_rate_limit' ),
			'args'                => array(
				'eventId'      => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				'ticketTypeId' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				'projectId'    => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				'priceCents'   => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
				'quantity'     => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
			),
		) );

		register_rest_route( self::NAMESPACE_, '/voucher/validate', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_voucher_validate' ),
			'permission_callback' => array( $this, 'check_rate_limit' ),
			'args'                => array(
				'code'       => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				'priceCents' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
				'projectId'  => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
			),
		) );
	}

	/**
	 * The only state-changing route (checkout) requires a valid `wp_rest`
	 * nonce, same as any other same-origin WP REST write request. Guest
	 * purchases themselves need no WP user session — this just keeps the
	 * endpoint from being blindly hammered cross-site.
	 */
	public function check_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'tixfin_invalid_nonce', __( 'Invalid or missing nonce.', 'tixfin' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Discount-preview and voucher-validate both spend the site's secret
	 * bearer token on every call and hit the live backend uncached (correctness
	 * requires a fresh check) — throttle per IP so they can't be used for
	 * unbounded voucher-code brute-forcing or backend-cost amplification.
	 */
	public function check_rate_limit( WP_REST_Request $request ) {
		$ip = $this->client_ip();
		if ( '' === $ip ) {
			return true;
		}

		$key   = 'tixfin_rl_' . md5( $request->get_route() . '|' . $ip );
		$count = (int) get_transient( $key );

		if ( $count >= 20 ) {
			return new WP_Error( 'tixfin_rate_limited', __( 'Too many requests, please try again shortly.', 'tixfin' ), array( 'status' => 429 ) );
		}

		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	private function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	private function respond( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$code = isset( $result['code'] ) ? (int) $result['code'] : 502;
		$body = isset( $result['body'] ) ? $result['body'] : null;

		if ( $code < 200 || $code >= 300 ) {
			return new WP_REST_Response(
				array(
					'error'          => true,
					'upstream_status' => $code,
					'upstream_body'  => $body,
				),
				$code >= 400 && $code < 600 ? $code : 502
			);
		}

		return new WP_REST_Response( $body, $code );
	}

	public function get_events( WP_REST_Request $request ) {
		return $this->respond(
			$this->client->list_events(
				$request->get_param( 'page' ),
				$request->get_param( 'size' ),
				$request->get_param( 'projectId' )
			)
		);
	}

	public function get_event( WP_REST_Request $request ) {
		return $this->respond(
			$this->client->get_event(
				$request->get_param( 'id' ),
				(bool) $request->get_param( 'includeInactive' )
			)
		);
	}

	public function get_ticket_catalog( WP_REST_Request $request ) {
		$project_id = $request->get_param( 'projectId' );

		if ( empty( $project_id ) ) {
			$tenant = $this->client->get_tenant_config();
			if ( is_wp_error( $tenant ) || $tenant['code'] < 200 || $tenant['code'] >= 300 ) {
				return $this->respond( $tenant );
			}
			$project_id = isset( $tenant['body']['projectId'] ) ? $tenant['body']['projectId'] : null;
		}

		return $this->respond(
			$this->client->get_ticket_catalog(
				$request->get_param( 'eventId' ),
				$project_id,
				$request->get_param( 'page' ),
				$request->get_param( 'size' )
			)
		);
	}

	public function get_tenant_config() {
		return $this->respond( $this->client->get_tenant_config() );
	}

	/**
	 * Fields the backend's guest-purchase contract actually expects. Forwarding
	 * an allowlisted body — rather than the raw client-supplied JSON verbatim —
	 * means an unexpected field a malicious client adds (e.g. anything
	 * resembling a redirect/return-URL override) never reaches the backend
	 * through this plugin, regardless of whether the backend itself would
	 * honor it.
	 */
	const GUEST_PURCHASE_FIELDS = array(
		'eventId',
		'ticketTypeId',
		'quantity',
		'lineItems',
		'idempotencyKey',
		'occurrenceDate',
		'seatIds',
		'addonIds',
		'language',
		'referralCode',
		'voucherCode',
		'firstName',
		'lastName',
		'email',
		'birthDate',
		'paymentMethod',
	);

	public function post_guest_checkout( WP_REST_Request $request ) {
		$raw_body = $request->get_json_params();

		if ( ! is_array( $raw_body ) || empty( $raw_body['email'] ) || empty( $raw_body['birthDate'] ) ) {
			return new WP_Error( 'tixfin_missing_fields', __( 'email and birthDate are required.', 'tixfin' ), array( 'status' => 400 ) );
		}

		$body = array_intersect_key( $raw_body, array_flip( self::GUEST_PURCHASE_FIELDS ) );

		$result = $this->client->guest_purchase( $body );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// guest_purchase() already treats 200-399 as success (3xx is the
		// normal hosted-payment redirect, not an error) and resolves
		// redirect_url/tickets accordingly — only >=400 is a real failure here.
		if ( $result['code'] < 200 || $result['code'] >= 400 ) {
			return new WP_REST_Response(
				array(
					'error'          => true,
					'upstream_status' => $result['code'],
					'upstream_body'  => $result['body'],
				),
				$result['code'] >= 400 && $result['code'] < 600 ? $result['code'] : 502
			);
		}

		return new WP_REST_Response(
			array(
				'redirectUrl' => $result['redirect_url'],
				'tickets'     => $result['tickets'],
			),
			200
		);
	}

	public function get_discount_preview( WP_REST_Request $request ) {
		return $this->respond(
			$this->client->discount_preview(
				$request->get_param( 'eventId' ),
				$request->get_param( 'ticketTypeId' ),
				$request->get_param( 'projectId' ),
				$request->get_param( 'priceCents' ),
				$request->get_param( 'quantity' )
			)
		);
	}

	public function get_voucher_validate( WP_REST_Request $request ) {
		return $this->respond(
			$this->client->validate_voucher(
				$request->get_param( 'code' ),
				$request->get_param( 'priceCents' ),
				$request->get_param( 'projectId' )
			)
		);
	}
}
