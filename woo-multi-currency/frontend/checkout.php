<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WOOMULTI_CURRENCY_F_Frontend_Checkout
 */
class WOOMULTI_CURRENCY_F_Frontend_Checkout {
	public $settings;
	public $rate;

	public function __construct() {
		$this->settings = WOOMULTI_CURRENCY_F_Data::get_ins();
		if ( $this->settings->get_enable() ) {
			add_action( 'woocommerce_checkout_update_order_review', array(
				$this,
				'woocommerce_checkout_update_order_review'
			), 99 );
			add_action( 'woocommerce_checkout_create_order', array(
				$this,
				'enforce_default_order_currency'
			), 10, 2 );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array(
				$this,
				'store_api_checkout_update_order_from_request'
			), 10, 2 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array(
				$this,
				'enforce_default_order_currency'
			), 10, 1 );
			add_action( 'woocommerce_store_api_cart_update_order_from_request', array(
				$this,
				'store_api_cart_update_order_from_request'
			), 10, 2 );

			//Set order currency correctly
			add_filter( 'woocommerce_paypal_args', array( $this, 'woocommerce_paypal_args' ), 10, 2 );
			add_filter( 'woocommerce_twoco_args', array( $this, 'woocommerce_twoco_args' ) );
		}
	}

	/**
	 * When Pay in many currencies is off, order currency must match default (totals currency).
	 * If the order already has priced lines built in another currency, rebuild amounts from cart
	 * after switching to default — do not only relabel the currency code.
	 *
	 * @param WC_Order $order Order being created or updated.
	 */
	public function enforce_default_order_currency( $order ) {
		if ( ! $order instanceof WC_Order || $this->settings->get_enable_multi_payment() ) {
			return;
		}
		$default_currency = $this->settings->get_default_currency();
		if ( ! $default_currency ) {
			return;
		}

		// Capture mismatch before prepare() changes the in-request pricing currency.
		$needs_amount_sync = (
			$order->get_currency() !== $default_currency
			|| $this->settings->get_current_currency() !== $default_currency
		);

		if ( function_exists( 'wmc_prepare_default_currency_for_checkout_payment' ) ) {
			wmc_prepare_default_currency_for_checkout_payment( $this->settings );
		} elseif ( $this->settings->get_current_currency() !== $default_currency ) {
			$this->settings->set_current_currency( $default_currency, false );
			if ( function_exists( 'WC' ) && WC()->cart ) {
				WC()->cart->calculate_totals();
			}
		}

		if ( $order->get_currency() !== $default_currency ) {
			$order->set_currency( $default_currency );
		}

		// Classic create_order: lines are copied from cart after this hook — prepare is enough.
		// Store API draft orders already have lines — sync currency and amounts together.
		if ( $needs_amount_sync && function_exists( 'wmc_resync_order_amounts_from_cart' ) ) {
			wmc_resync_order_amounts_from_cart( $order, $default_currency );
		}
	}

	/**
	 * Enforce default currency on Store API checkout when multi-currency payment is disabled.
	 *
	 * @param WC_Order        $order   Order being updated.
	 * @param WP_REST_Request $request Request object.
	 */
	public function store_api_checkout_update_order_from_request( $order, $request ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'wmc_store_api_checkout_payment', 1 );
		}
		$this->enforce_default_order_currency( $order );
		do_action( 'wmc_store_api_checkout_update_order_currency', $order, $request );
	}

	/**
	 * When a draft order is synced from a Store API cart route during checkout payment,
	 * enforce default currency without relying only on route-string detection.
	 *
	 * @param WC_Order             $order   Draft order.
	 * @param WP_REST_Request|null $request Request.
	 *
	 * @return void
	 */
	public function store_api_cart_update_order_from_request( $order, $request = null ) {
		if ( $this->settings->get_enable_multi_payment() || ! $order instanceof WC_Order ) {
			return;
		}

		$from_checkout = false;
		if ( function_exists( 'WC' ) && WC()->session && WC()->session->get( 'wmc_store_api_checkout_payment' ) ) {
			$from_checkout = true;
		} elseif ( $request instanceof WP_REST_Request && function_exists( 'wmc_is_store_api_checkout_payment_request' ) ) {
			$from_checkout = wmc_is_store_api_checkout_payment_request( $request );
		}

		$from_checkout = (bool) apply_filters( 'wmc_store_api_cart_update_order_is_checkout', $from_checkout, $order, $request );
		do_action( 'wmc_store_api_cart_update_order_checkout_checked', $from_checkout, $order, $request );

		if ( ! $from_checkout ) {
			return;
		}

		$this->enforce_default_order_currency( $order );
	}

	/**
	 * Change currency to default and reload page if the payment method is the new PayPal gateway
	 *
	 * @param $data
	 */
	public function woocommerce_checkout_update_order_review( $data ) {
		if ( isset( $_REQUEST['_woo_multi_currency_nonce'] ) && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_woo_multi_currency_nonce'] ) ), 'woo_multi_currency_checkout' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$payment_method   = isset( $_POST['payment_method'] ) ? wc_clean( wp_unslash( $_POST['payment_method'] ) ) : '';
		$current_currency = $this->settings->get_current_currency();
		if ( $payment_method === 'ppcp-gateway' ) {
			$default_currency = $this->settings->get_default_currency();
			if ( ! $this->settings->get_enable_multi_payment() && ( $current_currency !== $default_currency || $this->settings->getcookie( 'wmc_current_currency_old' ) !== $default_currency ) ) {
				$this->settings->set_current_currency( $default_currency, true );
				$this->reload_after_update_order_review( true );
			}
		} elseif ( ! $this->settings->get_enable_multi_payment() ) {
			$default_currency = $this->settings->get_default_currency();
			if ( $current_currency !== $default_currency ) {
				$this->settings->set_current_currency( $default_currency, false );
			}
		}
	}

	/**
	 * @param bool $reload
	 * @param bool $update_checkout
	 */
	public function reload_after_update_order_review( $reload = false, $update_checkout = false ) {
		WC()->cart->calculate_shipping();
		WC()->cart->calculate_totals();
		// Get order review fragment
		ob_start();
		woocommerce_order_review();
		$woocommerce_order_review = ob_get_clean();

		// Get checkout payment fragment
		ob_start();
		woocommerce_checkout_payment();
		$woocommerce_checkout_payment = ob_get_clean();
		$args                         = array(
			'result'              => 'success',
			'messages'            => '',
			'reload'              => $reload,
			'wmc_update_checkout' => $update_checkout,
			'fragments'           => apply_filters(
				'woocommerce_update_order_review_fragments', array(
					'.woocommerce-checkout-review-order-table' => $woocommerce_order_review,
					'.woocommerce-checkout-payment'            => $woocommerce_checkout_payment,
				)
			),
		);
		if ( is_plugin_active( 'checkout-for-woocommerce/checkout-for-woocommerce.php' ) ) {
			$_cfw__settings = get_option( '_cfw__settings' );
			if ( isset( $_cfw__settings['enable'] ) && $_cfw__settings['enable'] === 'yes' ) {
				$args['redirect'] = wc_get_checkout_url();
			}
		}

		unset( WC()->session->refresh_totals, WC()->session->reload_checkout );
		wp_send_json( $args );
	}

	/**
	 * PayPal args
	 *
	 * @param $payment_args
	 * @param $order WC_Order
	 *
	 * @return mixed
	 */
	public function woocommerce_paypal_args( $payment_args, $order ) {
		if ( isset( $_REQUEST['_woo_multi_currency_nonce'] ) && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_woo_multi_currency_nonce'] ) ), 'woo_multi_currency_checkout' ) ) {
			return $payment_args;
		}
		if ( ! empty( $_GET['pay_for_order'] ) ) {
			$payment_args['currency_code'] = $order->get_currency();
		}

		return $payment_args;
	}

	/**
	 * WooCommerce 2Checkout Payment Gateway
	 *
	 * @param $payment_args
	 *
	 * @return mixed
	 */
	public function woocommerce_twoco_args( $payment_args ) {
		if ( isset( $_REQUEST['_woo_multi_currency_nonce'] ) && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_woo_multi_currency_nonce'] ) ), 'woo_multi_currency_checkout' ) ) {
			return $payment_args;
		}
		if ( ! empty( $_GET['pay_for_order'] ) ) {
			$order_id = isset( $payment_args['merchant_order_id'] ) ? $payment_args['merchant_order_id'] : '';
			if ( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( $order ) {
					$payment_args['currency_code'] = $order->get_currency();
				}
			}
		}

		return $payment_args;
	}
}
