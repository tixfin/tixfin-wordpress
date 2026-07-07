<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin HTTP client for the Tixfin backend.
 *
 * Every request carries the `x-project-slug` header (multi-tenant resolution).
 * GET endpoints are cached in transients (TTL from settings) to avoid hammering
 * the backend on every page view. The two bearer-gated endpoints (discount
 * preview, voucher validate) attach their secret token here, server-side only —
 * callers (REST controller, blocks) never see or pass the token themselves.
 */
class Tixfin_Api_Client {

	/**
	 * @return array|WP_Error {
	 *     @type int          $code
	 *     @type array        $headers
	 *     @type mixed        $body    Decoded JSON (array), or null if the body wasn't JSON.
	 *     @type string       $raw_body
	 * }
	 */
	private function request( $method, $path, array $query = array(), $body = null, $bearer = '', $follow_redirects = true, $timeout = 8 ) {
		$base_url = Tixfin_Settings::api_base_url();
		$slug     = Tixfin_Settings::project_slug();

		if ( '' === $base_url || '' === $slug ) {
			return new WP_Error( 'tixfin_not_configured', __( 'Tixfin is not configured yet. Set the API base URL and project slug under Settings > Tixfin.', 'tixfin' ) );
		}

		$url = untrailingslashit( $base_url ) . $path;
		if ( ! empty( $query ) ) {
			// add_query_arg() does not urlencode values on its own — pre-encode
			// each value ourselves so a value containing "&" or "=" (e.g. an
			// attacker-supplied voucher code) can't inject extra query params
			// into this outbound backend request.
			$encoded_query = array_map( 'rawurlencode', array_map( 'strval', $query ) );
			$url           = add_query_arg( $encoded_query, $url );
		}

		$headers = array(
			'x-project-slug' => $slug,
			'Accept'         => 'application/json',
		);

		if ( '' !== $bearer ) {
			$headers['Authorization'] = 'Bearer ' . $bearer;
		}

		$args = array(
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => $timeout,
			'redirection' => $follow_redirects ? 5 : 0,
		);

		if ( null !== $body ) {
			$headers['Content-Type'] = 'application/json';
			$args['headers']         = $headers;
			$args['body']            = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$raw_body  = wp_remote_retrieve_body( $response );
		$decoded   = null;
		if ( '' !== $raw_body ) {
			$maybe_json = json_decode( $raw_body, true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				$decoded = $maybe_json;
			}
		}

		return array(
			'code'     => wp_remote_retrieve_response_code( $response ),
			'headers'  => wp_remote_retrieve_headers( $response ),
			'body'     => $decoded,
			'raw_body' => $raw_body,
		);
	}

	private function cached_get( $cache_key, $callback ) {
		$ttl = Tixfin_Settings::cache_ttl();

		if ( $ttl > 0 ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$result = $callback();

		if ( $ttl > 0 && ! is_wp_error( $result ) && isset( $result['code'] ) && $result['code'] >= 200 && $result['code'] < 300 ) {
			set_transient( $cache_key, $result, $ttl );
		}

		return $result;
	}

	/**
	 * GET /events/next — paginated event listing.
	 */
	public function list_events( $page = 0, $size = 20, $project_id = null ) {
		$query = array(
			'page' => (int) $page,
			'size' => (int) $size,
		);
		if ( ! empty( $project_id ) ) {
			$query['projectId'] = $project_id;
		}

		$cache_key = 'tixfin_events_' . md5( Tixfin_Settings::project_slug() . wp_json_encode( $query ) );

		return $this->cached_get( $cache_key, function () use ( $query ) {
			return $this->request( 'GET', '/events/next', $query );
		} );
	}

	/**
	 * GET /events/{eventId} — single event detail (event + project + organizer).
	 */
	public function get_event( $event_id, $include_inactive = false ) {
		$query     = $include_inactive ? array( 'includeInactive' => 'true' ) : array();
		$cache_key = 'tixfin_event_' . md5( Tixfin_Settings::project_slug() . $event_id . wp_json_encode( $query ) );

		return $this->cached_get( $cache_key, function () use ( $event_id, $query ) {
			return $this->request( 'GET', '/events/' . rawurlencode( $event_id ), $query );
		} );
	}

	/**
	 * GET /tickets/catalog — ticket types for an event.
	 */
	public function get_ticket_catalog( $event_id, $project_id, $page = 0, $size = 50 ) {
		$query = array(
			'eventId'   => $event_id,
			'projectId' => $project_id,
			'page'      => (int) $page,
			'size'      => (int) $size,
		);

		$cache_key = 'tixfin_catalog_' . md5( Tixfin_Settings::project_slug() . wp_json_encode( $query ) );

		return $this->cached_get( $cache_key, function () use ( $query ) {
			return $this->request( 'GET', '/tickets/catalog', $query );
		} );
	}

	/**
	 * GET /public/tenant-config — resolved purely from the x-project-slug header.
	 * Gives us the project's UUID (needed by catalog/discount/voucher calls),
	 * branding, and enabled payment methods.
	 */
	public function get_tenant_config() {
		$cache_key = 'tixfin_tenant_config_' . md5( Tixfin_Settings::project_slug() );

		return $this->cached_get( $cache_key, function () {
			return $this->request( 'GET', '/public/tenant-config' );
		} );
	}

	/**
	 * POST /tickets/purchase/guest — guest checkout.
	 *
	 * The backend responds one of two ways:
	 *  - a redirect (Location header) to a hosted Adyen/PayPal/Mollie payment page
	 *  - a JSON array of created tickets directly, for zero-amount orders
	 *
	 * We disable automatic redirect-following so we can read the Location header
	 * ourselves and hand it back to the caller to perform the browser redirect.
	 *
	 * @return array|WP_Error {
	 *     @type string|null $redirect_url
	 *     @type array|null  $tickets
	 *     @type int         $code
	 * }
	 */
	public function guest_purchase( array $body ) {
		// Longer timeout: unlike the read endpoints above (render-path GETs,
		// tightened to a short default so a slow backend can't stall page
		// loads), purchase may involve real-time payment-gateway calls.
		$result = $this->request( 'POST', '/tickets/purchase/guest', array(), $body, '', false, 20 );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $result['code'] < 200 || $result['code'] >= 400 ) {
			return $result;
		}

		$redirect_url = null;

		if ( isset( $result['headers']['location'] ) ) {
			$redirect_url = is_array( $result['headers']['location'] )
				? reset( $result['headers']['location'] )
				: $result['headers']['location'];
		}

		// Defensive fallback: some deployments return the redirect target in the
		// JSON body instead of a Location header.
		if ( empty( $redirect_url ) && is_array( $result['body'] ) ) {
			foreach ( array( 'redirectUrl', 'redirectURL', 'checkoutUrl', 'checkoutURL', 'paymentUrl', 'paymentURL', 'url' ) as $field ) {
				if ( ! empty( $result['body'][ $field ] ) ) {
					$redirect_url = $result['body'][ $field ];
					break;
				}
			}
		}

		$tickets = null;
		if ( empty( $redirect_url ) && is_array( $result['body'] ) && self::is_list( $result['body'] ) ) {
			$tickets = $result['body'];
		}

		return array(
			'code'         => $result['code'],
			'redirect_url' => $redirect_url,
			'tickets'      => $tickets,
			'body'         => $result['body'],
		);
	}

	/**
	 * GET /billing/discount-actions/preview — bearer-gated, server-side only.
	 */
	public function discount_preview( $event_id, $ticket_type_id, $project_id, $price_cents, $quantity = 1 ) {
		$token = Tixfin_Settings::discount_token();
		if ( '' === $token ) {
			return new WP_Error( 'tixfin_no_discount_token', __( 'No discount preview token configured.', 'tixfin' ) );
		}

		return $this->request( 'GET', '/billing/discount-actions/preview', array(
			'eventId'      => $event_id,
			'ticketTypeId' => $ticket_type_id,
			'projectId'    => $project_id,
			'priceCents'   => (int) $price_cents,
			'quantity'     => (int) $quantity,
		), null, $token );
	}

	/**
	 * GET /billing/vouchers/validate — bearer-gated, server-side only.
	 */
	public function validate_voucher( $code, $price_cents, $project_id ) {
		$token = Tixfin_Settings::voucher_token();
		if ( '' === $token ) {
			return new WP_Error( 'tixfin_no_voucher_token', __( 'No voucher validation token configured.', 'tixfin' ) );
		}

		return $this->request( 'GET', '/billing/vouchers/validate', array(
			'code'       => $code,
			'priceCents' => (int) $price_cents,
			'projectId'  => $project_id,
		), null, $token );
	}

	/**
	 * Resolves the ticket type's effective display price, mirroring the
	 * precedence used by the reference Next.js storefront: currentPriceCents
	 * takes priority, then the dynamic-pricing breakdown, then the base/list
	 * price fields.
	 */
	public static function effective_price_cents( array $ticket_type ) {
		if ( isset( $ticket_type['currentPriceCents'] ) ) {
			return (int) $ticket_type['currentPriceCents'];
		}
		if ( isset( $ticket_type['effectivePriceBreakdown']['finalCents'] ) ) {
			return (int) $ticket_type['effectivePriceBreakdown']['finalCents'];
		}
		if ( isset( $ticket_type['basePriceCents'] ) ) {
			return (int) $ticket_type['basePriceCents'];
		}
		if ( isset( $ticket_type['priceCents'] ) ) {
			return (int) $ticket_type['priceCents'];
		}
		return 0;
	}

	public static function format_price( $cents, $currency ) {
		$amount = number_format( ( (int) $cents ) / 100, 2, '.', ',' );
		return trim( $amount . ' ' . strtoupper( (string) $currency ) );
	}

	/**
	 * PHP 7.4-compatible list check (array_is_list() is PHP 8.1+).
	 */
	private static function is_list( array $arr ) {
		if ( empty( $arr ) ) {
			return true;
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}
}
