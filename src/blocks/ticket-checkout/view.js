/**
 * Front-end ticket checkout widget. Vanilla JS (no React at runtime) — fetches
 * event + ticket catalog + tenant config from the tixfin/v1 REST proxy,
 * renders a quantity-based ticket selector, an optional voucher field, a
 * guest-details form, and submits to /checkout/guest.
 *
 * Response handling mirrors the backend contract: either a redirectUrl to a
 * hosted payment page (Adyen/PayPal/Mollie), or a `tickets` array for
 * zero-amount orders that complete immediately.
 *
 * Config (rest URL, nonce, i18n strings) travels via data-* attributes on the
 * container rather than wp_localize_script — this block's viewScript is
 * enqueued automatically by WordPress core whenever the block renders, and
 * separately by our own PHP for the shortcode fallback; reading config from
 * the DOM keeps both paths correct without depending on enqueue order.
 */
import './style.css';

( function () {
	function escapeHtml( value ) {
		const div = document.createElement( 'div' );
		div.textContent =
			value === undefined || value === null ? '' : String( value );
		// textContent → innerHTML escapes &, <, > but not quotes; this helper
		// is also used inside double-quoted HTML attributes (e.g.
		// data-ticket-type-id="${ escapeHtml( tt.id ) }"), so escape those too.
		return div.innerHTML.replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );
	}

	function formatPrice( cents, currency ) {
		const amount = ( Number( cents || 0 ) / 100 ).toFixed( 2 );
		return `${ amount } ${ ( currency || '' ).toUpperCase() }`.trim();
	}

	function effectivePriceCents( ticketType ) {
		if (
			ticketType.currentPriceCents !== undefined &&
			ticketType.currentPriceCents !== null
		) {
			return Number( ticketType.currentPriceCents );
		}
		if (
			ticketType.effectivePriceBreakdown &&
			ticketType.effectivePriceBreakdown.finalCents !== undefined &&
			ticketType.effectivePriceBreakdown.finalCents !== null
		) {
			return Number( ticketType.effectivePriceBreakdown.finalCents );
		}
		if (
			ticketType.basePriceCents !== undefined &&
			ticketType.basePriceCents !== null
		) {
			return Number( ticketType.basePriceCents );
		}
		if (
			ticketType.priceCents !== undefined &&
			ticketType.priceCents !== null
		) {
			return Number( ticketType.priceCents );
		}
		return 0;
	}

	function isPurchasable( ticketType ) {
		if ( ticketType.purchasableNow === false ) {
			return false;
		}
		if (
			typeof ticketType.remainingCount === 'number' &&
			ticketType.remainingCount <= 0
		) {
			return false;
		}
		return true;
	}

	async function fetchJson( url, options ) {
		let response;
		try {
			response = await fetch( url, options );
		} catch ( networkError ) {
			return { ok: false, status: 0, body: null };
		}
		let body = null;
		try {
			body = await response.json();
		} catch ( parseError ) {
			body = null;
		}
		return { ok: response.ok, status: response.status, body };
	}

	function parseI18n( raw ) {
		if ( ! raw ) {
			return {};
		}
		try {
			return JSON.parse( raw );
		} catch ( err ) {
			return {};
		}
	}

	class TixfinCheckoutWidget {
		constructor( container ) {
			this.container = container;
			this.eventId = container.dataset.tixfinEventId;
			this.restUrl = container.dataset.tixfinRestUrl;
			this.nonce = container.dataset.tixfinNonce;
			this.i18n = parseI18n( container.dataset.tixfinI18n );
			this.quantities = {};
			this.currency = 'EUR';
			this.projectId = null;
			this.ticketTypes = [];
			this.event = null;
			this.voucher = null;
			this.paymentMethods = [ 'ADYEN' ];
		}

		async init() {
			if ( ! this.restUrl || ! this.eventId ) {
				this.renderError( this.i18n.loadError );
				return;
			}

			try {
				const [ tenant, eventDetail ] = await Promise.all( [
					fetchJson( `${ this.restUrl }/tenant-config` ),
					fetchJson(
						`${ this.restUrl }/events/${ encodeURIComponent(
							this.eventId
						) }`
					),
				] );

				if ( tenant.ok && tenant.body ) {
					this.projectId = tenant.body.projectId || null;
					if ( tenant.body.enabledPaymentMethods ) {
						this.paymentMethods = String(
							tenant.body.enabledPaymentMethods
						)
							.split( ',' )
							.map( ( m ) => m.trim() )
							.filter( Boolean );
					}
				}

				if ( ! eventDetail.ok || ! eventDetail.body ) {
					this.renderError( this.i18n.loadError );
					return;
				}

				this.event = eventDetail.body.event || eventDetail.body;

				const catalogUrl = new URL(
					`${ this.restUrl }/tickets/catalog`,
					window.location.origin
				);
				catalogUrl.searchParams.set( 'eventId', this.eventId );
				catalogUrl.searchParams.set( 'size', '100' );
				if ( this.projectId ) {
					catalogUrl.searchParams.set( 'projectId', this.projectId );
				}

				const catalog = await fetchJson( catalogUrl.toString() );

				if ( ! catalog.ok || ! catalog.body ) {
					this.renderError( this.i18n.loadError );
					return;
				}

				this.ticketTypes = catalog.body.items || [];
				if (
					this.ticketTypes.length &&
					this.ticketTypes[ 0 ].currency
				) {
					this.currency = this.ticketTypes[ 0 ].currency;
				}

				this.render();
			} catch ( err ) {
				this.renderError( this.i18n.loadError );
			}
		}

		renderError( message ) {
			this.container.innerHTML = `<p class="tixfin-notice">${ escapeHtml(
				message || this.i18n.loadError
			) }</p>`;
		}

		subtotalCents() {
			return this.ticketTypes.reduce( ( sum, tt ) => {
				const qty = this.quantities[ tt.id ] || 0;
				return sum + qty * effectivePriceCents( tt );
			}, 0 );
		}

		totalQuantity() {
			return Object.values( this.quantities ).reduce(
				( a, b ) => a + ( b || 0 ),
				0
			);
		}

		render() {
			const i18n = this.i18n;
			const eventName =
				this.event && this.event.name ? this.event.name : '';
			const location =
				this.event && this.event.location ? this.event.location : '';

			const rowsHtml = this.ticketTypes
				.map( ( tt ) => {
					const price = formatPrice(
						effectivePriceCents( tt ),
						tt.currency || this.currency
					);
					const purchasable = isPurchasable( tt );
					const max =
						typeof tt.remainingCount === 'number' &&
						tt.remainingCount > 0
							? tt.remainingCount
							: 99;

					return `
						<div class="tixfin-ticket-row" data-ticket-type-id="${ escapeHtml( tt.id ) }">
							<div class="tixfin-ticket-row__info">
								<span class="tixfin-ticket-row__name">${ escapeHtml( tt.name ) }</span>
								<span class="tixfin-ticket-row__price">${ escapeHtml( price ) }</span>
							</div>
							${
								purchasable
									? `<input type="number" min="0" max="${ max }" value="0" class="tixfin-ticket-row__qty" data-ticket-type-id="${ escapeHtml(
											tt.id
									  ) }" aria-label="${ escapeHtml(
											i18n.quantity
									  ) }">`
									: `<span class="tixfin-sold-out">${ escapeHtml(
											i18n.soldOut
									  ) }</span>`
							}
						</div>`;
				} )
				.join( '' );

			const paymentSelectHtml =
				this.paymentMethods.length > 1
					? `<label class="tixfin-field">
							<span>${ escapeHtml( i18n.buyTickets ) }</span>
							<select class="tixfin-payment-method">
								${ this.paymentMethods
									.map(
										( m ) =>
											`<option value="${ escapeHtml(
												m
											) }">${ escapeHtml( m ) }</option>`
									)
									.join( '' ) }
							</select>
						</label>`
					: '';

			this.container.innerHTML = `
				<div class="tixfin-checkout__inner">
					<h3 class="tixfin-checkout__event-name">${ escapeHtml( eventName ) }</h3>
					${
						location
							? `<p class="tixfin-checkout__event-meta">${ escapeHtml(
									location
							  ) }</p>`
							: ''
					}

					<div class="tixfin-checkout__tickets">${ rowsHtml }</div>

					<div class="tixfin-checkout__voucher">
						<input type="text" class="tixfin-voucher-input" placeholder="${ escapeHtml(
							i18n.voucherCode
						) }" />
						<button type="button" class="tixfin-voucher-apply">${ escapeHtml(
							i18n.applyVoucher
						) }</button>
						<span class="tixfin-voucher-result"></span>
					</div>

					<form class="tixfin-checkout__form" novalidate>
						<label class="tixfin-field">
							<span>${ escapeHtml( i18n.email ) }</span>
							<input type="email" name="email" required />
						</label>
						<label class="tixfin-field">
							<span>${ escapeHtml( i18n.birthDate ) }</span>
							<input type="date" name="birthDate" required />
						</label>
						<label class="tixfin-field">
							<span>${ escapeHtml( i18n.firstName ) }</span>
							<input type="text" name="firstName" />
						</label>
						<label class="tixfin-field">
							<span>${ escapeHtml( i18n.lastName ) }</span>
							<input type="text" name="lastName" />
						</label>
						${ paymentSelectHtml }

						<p class="tixfin-checkout__total">
							${ escapeHtml( i18n.total ) }: <span class="tixfin-total-amount">${ escapeHtml(
								formatPrice( 0, this.currency )
							) }</span>
						</p>
						<p class="tixfin-checkout__error" hidden></p>
						<button type="submit" class="tixfin-checkout__submit" disabled>${ escapeHtml(
							i18n.buyTickets
						) }</button>
					</form>
				</div>`;

			this.bindEvents();
		}

		updateTotal() {
			const totalEl = this.container.querySelector(
				'.tixfin-total-amount'
			);
			if ( ! totalEl ) {
				return;
			}

			const submitEl = this.container.querySelector(
				'.tixfin-checkout__submit'
			);
			let cents = this.subtotalCents();
			if (
				this.voucher &&
				typeof this.voucher.discountedTotalCents === 'number'
			) {
				cents = this.voucher.discountedTotalCents;
			}

			totalEl.textContent = formatPrice( cents, this.currency );
			if ( submitEl ) {
				submitEl.disabled = this.totalQuantity() <= 0;
			}
		}

		bindEvents() {
			this.container
				.querySelectorAll( '.tixfin-ticket-row__qty' )
				.forEach( ( input ) => {
					input.addEventListener( 'input', () => {
						const id = input.dataset.ticketTypeId;
						const value = Math.max(
							0,
							parseInt( input.value, 10 ) || 0
						);
						this.quantities[ id ] = value;
						this.voucher = null;
						const result = this.container.querySelector(
							'.tixfin-voucher-result'
						);
						if ( result ) {
							result.textContent = '';
						}
						this.updateTotal();
					} );
				} );

			const voucherButton = this.container.querySelector(
				'.tixfin-voucher-apply'
			);
			if ( voucherButton ) {
				voucherButton.addEventListener( 'click', () =>
					this.applyVoucher()
				);
			}

			const form = this.container.querySelector(
				'.tixfin-checkout__form'
			);
			if ( form ) {
				form.addEventListener( 'submit', ( event ) => {
					event.preventDefault();
					this.submitCheckout( form );
				} );
			}
		}

		async applyVoucher() {
			const input = this.container.querySelector(
				'.tixfin-voucher-input'
			);
			const code = input ? input.value.trim() : '';

			if ( ! code || ! this.projectId ) {
				return;
			}

			const result = this.container.querySelector(
				'.tixfin-voucher-result'
			);
			const url = new URL(
				`${ this.restUrl }/voucher/validate`,
				window.location.origin
			);
			url.searchParams.set( 'code', code );
			url.searchParams.set(
				'priceCents',
				String( this.subtotalCents() )
			);
			url.searchParams.set( 'projectId', this.projectId );

			const response = await fetchJson( url.toString() );

			if (
				! response.ok ||
				! response.body ||
				response.body.valid === false
			) {
				this.voucher = null;
				if ( result ) {
					result.textContent =
						( response.body && response.body.message ) ||
						this.i18n.checkoutError;
				}
				this.updateTotal();
				return;
			}

			const body = response.body;
			const discountedTotal =
				body.discountedTotalCents ??
				body.discountedPriceCents ??
				body.finalPriceCents ??
				body.priceCents ??
				body.totalCents ??
				null;

			this.voucher = {
				code,
				discountedTotalCents:
					discountedTotal !== null ? Number( discountedTotal ) : null,
			};

			if ( result ) {
				result.textContent = body.message || '✓';
			}
			this.updateTotal();
		}

		async submitCheckout( form ) {
			const errorEl = this.container.querySelector(
				'.tixfin-checkout__error'
			);
			if ( this.totalQuantity() <= 0 ) {
				this.showError( errorEl, this.i18n.selectAtLeastOne );
				return;
			}

			const formData = new FormData( form );
			const email = formData.get( 'email' );
			const birthDate = formData.get( 'birthDate' );

			if ( ! email || ! birthDate ) {
				this.showError( errorEl, this.i18n.requiredFields );
				return;
			}

			const submitEl = this.container.querySelector(
				'.tixfin-checkout__submit'
			);
			const lineItems = this.ticketTypes
				.filter( ( tt ) => ( this.quantities[ tt.id ] || 0 ) > 0 )
				.map( ( tt ) => ( {
					eventId: this.eventId,
					ticketTypeId: tt.id,
					quantity: this.quantities[ tt.id ],
				} ) );

			const body = {
				eventId: this.eventId,
				email,
				birthDate,
				firstName: formData.get( 'firstName' ) || undefined,
				lastName: formData.get( 'lastName' ) || undefined,
				lineItems,
			};

			if ( this.voucher && this.voucher.code ) {
				body.voucherCode = this.voucher.code;
			}

			const paymentSelect = this.container.querySelector(
				'.tixfin-payment-method'
			);
			if ( paymentSelect ) {
				body.paymentMethod = paymentSelect.value;
			}

			this.hideError( errorEl );
			if ( submitEl ) {
				submitEl.disabled = true;
				submitEl.textContent = this.i18n.processing;
			}

			const response = await fetchJson(
				`${ this.restUrl }/checkout/guest`,
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': this.nonce,
					},
					body: JSON.stringify( body ),
				}
			);

			if ( response.ok && response.body && response.body.redirectUrl ) {
				window.location.href = response.body.redirectUrl;
				return;
			}

			if (
				response.ok &&
				response.body &&
				Array.isArray( response.body.tickets )
			) {
				this.container.innerHTML = `<p class="tixfin-notice tixfin-notice--success">${ escapeHtml(
					this.i18n.successEmail
				) }</p>`;
				return;
			}

			const upstreamMessage =
				response.body &&
				response.body.upstream_body &&
				response.body.upstream_body.message;
			this.showError(
				errorEl,
				upstreamMessage || this.i18n.checkoutError
			);

			if ( submitEl ) {
				submitEl.disabled = false;
				submitEl.textContent = this.i18n.buyTickets;
			}
		}

		showError( errorEl, message ) {
			if ( ! errorEl ) {
				return;
			}
			errorEl.textContent = message;
			errorEl.hidden = false;
		}

		hideError( errorEl ) {
			if ( ! errorEl ) {
				return;
			}
			errorEl.hidden = true;
			errorEl.textContent = '';
		}
	}

	function boot() {
		document
			.querySelectorAll( '.tixfin-checkout[data-tixfin-event-id]' )
			.forEach( ( container ) => {
				if ( container.dataset.tixfinInitialized ) {
					return;
				}
				container.dataset.tixfinInitialized = 'true';
				new TixfinCheckoutWidget( container ).init();
			} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
