<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store API / Blocks checkout currency for multi-pay OFF.
 *
 * Class WOOMULTI_CURRENCY_F_Plugin_Wc_Block
 */
class WOOMULTI_CURRENCY_F_Plugin_Wc_Block {
	/**
	 * @var WOOMULTI_CURRENCY_F_Data
	 */
	protected static $settings;

	/**
	 * @var bool
	 */
	protected static $formatter_registered = false;

	/**
	 * @var bool
	 */
	protected static $switching_before_totals = false;

	public function __construct() {
		self::$settings = WOOMULTI_CURRENCY_F_Data::get_ins();
		if ( ! self::$settings->get_enable() ) {
			return;
		}
		add_action( 'woocommerce_blocks_checkout_enqueue_data', array( $this, 'maybe_use_default_currency_on_checkout' ), 1 );
		add_action( 'woocommerce_blocks_cart_enqueue_data', array( $this, 'maybe_clear_checkout_payment_session' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_clear_checkout_payment_session_off_checkout' ), 1 );
		add_filter( 'rest_pre_dispatch', array( $this, 'maybe_use_default_currency_on_store_api' ), 1, 3 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'prepare_default_currency_on_store_api_checkout' ), 1, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'maybe_switch_default_currency_before_totals' ), 1 );
		add_action( 'init', array( $this, 'register_store_api_currency_formatter' ), 20 );
		add_action( 'rest_api_init', array( $this, 'register_store_api_currency_formatter' ), 1 );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api_currency_formatter' ), 20 );
		// AJAX / REST Store API requests (backup if formatter registration is late).
		add_filter( 'rest_post_dispatch', array( $this, 'filter_store_api_response_price_token' ), 20, 3 );
		add_filter( 'rest_pre_echo_response', array( $this, 'filter_store_api_echo_price_token' ), 20, 3 );
		// Cart/Checkout block initial hydration bypasses REST and calls the controller directly.
		add_filter( 'woocommerce_hydration_request_after_callbacks', array( $this, 'filter_store_api_response_price_token' ), 20, 3 );
	}

	/**
	 * Replace Store API CurrencyFormatter so #PRICE# is split into prefix/suffix at format time.
	 *
	 * @return void
	 */
	public function register_store_api_currency_formatter() {
		if ( self::$formatter_registered ) {
			return;
		}
		if ( ! class_exists( '\Automattic\WooCommerce\StoreApi\StoreApi' )
			|| ! class_exists( '\Automattic\WooCommerce\StoreApi\Formatters' ) ) {
			return;
		}
		if ( ! class_exists( 'WOOMULTI_CURRENCY_F_Store_Api_Currency_Formatter' ) ) {
			return;
		}

		try {
			$formatters = \Automattic\WooCommerce\StoreApi\StoreApi::container()->get(
				\Automattic\WooCommerce\StoreApi\Formatters::class
			);
			if ( is_object( $formatters ) && method_exists( $formatters, 'register' ) ) {
				$formatters->register( 'currency', 'WOOMULTI_CURRENCY_F_Store_Api_Currency_Formatter' );
				self::$formatter_registered = true;
			}
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		} catch ( Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
		}
	}

	/**
	 * Checkout block hydrates totals after init. Mark session and switch to default when multi-pay is off.
	 */
	public function maybe_use_default_currency_on_checkout() {
		$this->register_store_api_currency_formatter();

		if ( self::$settings->get_enable_multi_payment() ) {
			return;
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'wmc_store_api_checkout_payment', 1 );
		}

		if ( function_exists( 'wmc_prepare_default_currency_for_checkout_payment' ) ) {
			wmc_prepare_default_currency_for_checkout_payment( self::$settings );
		}
	}

	/**
	 * Drop checkout-payment session flag on the full cart page so mini-cart stays in visitor currency.
	 */
	public function maybe_clear_checkout_payment_session() {
		if ( ! $this->is_full_cart_page() ) {
			return;
		}
		$this->clear_checkout_payment_session();
	}

	/**
	 * Clear checkout-payment session when leaving the checkout page (shop/home/etc.).
	 */
	public function maybe_clear_checkout_payment_session_off_checkout() {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return;
		}
		$this->clear_checkout_payment_session();
	}

	/**
	 * @return void
	 */
	protected function clear_checkout_payment_session() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'wmc_store_api_checkout_payment', null );
		}
	}

	/**
	 * Switch to default currency before Store API cart/checkout handlers calculate totals.
	 *
	 * @param mixed           $result  Response to replace the requested version with.
	 * @param WP_REST_Server  $server  Server instance.
	 * @param WP_REST_Request $request Request used to generate the response.
	 *
	 * @return mixed
	 */
	public function maybe_use_default_currency_on_store_api( $result, $server, $request ) {
		$this->register_store_api_currency_formatter();

		if ( self::$settings->get_enable_multi_payment() ) {
			return $result;
		}
		if ( ! $request instanceof WP_REST_Request ) {
			return $result;
		}
		if ( ! function_exists( 'wmc_is_store_api_checkout_payment_request' ) || ! wmc_is_store_api_checkout_payment_request( $request ) ) {
			return $result;
		}
		$this->prepare_default_currency_on_store_api_checkout( null, $request );

		return $result;
	}

	/**
	 * Named Store API checkout hook: enforce default currency before order totals continue.
	 * Does not depend on route-string matching.
	 *
	 * @param WC_Order|null        $order   Order when fired from checkout update; null from REST pre-dispatch.
	 * @param WP_REST_Request|null $request Request object.
	 *
	 * @return void
	 */
	public function prepare_default_currency_on_store_api_checkout( $order = null, $request = null ) {

		if ( self::$settings->get_enable_multi_payment() ) {
			return;
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'wmc_store_api_checkout_payment', 1 );
		}
		$prepared = wmc_prepare_default_currency_for_checkout_payment( self::$settings );
		$prepared = (bool) apply_filters( 'wmc_prepare_default_currency_on_store_api_checkout', $prepared, self::$settings, $order, $request );
		do_action( 'wmc_prepared_default_currency_on_store_api_checkout', $prepared, self::$settings, $order, $request );
	}

	/**
	 * Before cart totals: if Blocks checkout marked payment context, switch to default currency.
	 * Uses the session flag (set on checkout hooks/enqueue), not fragile route-string matching.
	 * Does not call calculate_totals() — already inside that flow.
	 *
	 * @param WC_Cart $cart Cart.
	 *
	 * @return void
	 */
	public function maybe_switch_default_currency_before_totals( $cart ) {

		if ( self::$switching_before_totals || self::$settings->get_enable_multi_payment() ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->session->get( 'wmc_store_api_checkout_payment' ) ) {
			return;
		}

		$default_currency = self::$settings->get_default_currency();
		if ( ! $default_currency || self::$settings->get_current_currency() === $default_currency ) {
			return;
		}

		$should_switch = (bool) apply_filters( 'wmc_switch_default_currency_before_totals', true, $default_currency, self::$settings );
		if ( ! $should_switch ) {
			return;
		}

		self::$switching_before_totals = true;
		self::$settings->set_current_currency( $default_currency, false );
		self::$switching_before_totals = false;

		do_action( 'wmc_switched_default_currency_before_totals', $default_currency, self::$settings );
	}

	/**
	 * True on the WooCommerce cart page / cart block page, not mini-cart on other pages.
	 *
	 * @return bool
	 */
	protected function is_full_cart_page() {
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}

		global $post;
		if ( ! is_a( $post, 'WP_Post' ) ) {
			return false;
		}

		return has_block( 'woocommerce/cart', $post ) || has_shortcode( $post->post_content, 'woocommerce_cart' );
	}

	/**
	 * Make #PRICE# custom symbols work for WC Cart/Checkout Blocks via Store API payloads.
	 *
	 * @param mixed           $response REST/hydration response.
	 * @param mixed           $context  WP_REST_Server or hydration route handler.
	 * @param WP_REST_Request $request  Request.
	 *
	 * @return mixed
	 */
	public function filter_store_api_response_price_token( $response, $context, $request ) {
		unset( $context );
		$this->register_store_api_currency_formatter();

		if ( ! $request instanceof WP_REST_Request || ! ( $response instanceof WP_REST_Response || $response instanceof WP_HTTP_Response ) ) {
			return $response;
		}

		if ( ! $this->is_store_api_request( $request ) ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}

		if ( ! $this->data_contains_price_token( $data ) ) {
			return $response;
		}

		$this->fix_store_api_currency_price_token( $data );
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Rewrite #PRICE# in the final REST response array before it is echoed.
	 *
	 * @param mixed           $result  Response data.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 *
	 * @return mixed
	 */
	public function filter_store_api_echo_price_token( $result, $server, $request ) {
		unset( $server );
		$this->register_store_api_currency_formatter();

		if ( ! is_array( $result ) || ! $request instanceof WP_REST_Request ) {
			return $result;
		}
		if ( ! $this->is_store_api_request( $request ) ) {
			return $result;
		}
		if ( ! $this->data_contains_price_token( $result ) ) {
			return $result;
		}

		$this->fix_store_api_currency_price_token( $result );

		return $result;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 *
	 * @return bool
	 */
	protected function is_store_api_request( $request ) {
		$route = $request->get_route();
		if ( is_string( $route ) && false !== stripos( $route, '/wc/store' ) ) {
			return true;
		}

		return function_exists( 'wmc_is_request_to_store_api' ) && wmc_is_request_to_store_api();
	}

	/**
	 * @param array $data Response data.
	 *
	 * @return bool
	 */
	protected function data_contains_price_token( $data ) {
		$encoded = wp_json_encode( $data );

		return is_string( $encoded ) && false !== strpos( $encoded, '#PRICE#' );
	}

	/**
	 * Split a custom symbol that uses #PRICE# into Store API prefix/suffix parts.
	 *
	 * @param mixed $symbol Custom currency symbol.
	 *
	 * @return array{prefix:string,suffix:string,symbol:string}|null
	 */
	public static function parse_custom_symbol_with_price_token( $symbol ) {
		if ( ! is_string( $symbol ) || false === strpos( $symbol, '#PRICE#' ) ) {
			return null;
		}

		$parts  = explode( '#PRICE#', $symbol, 2 );
		$prefix = str_replace( '#PRICE#', '', $parts[0] );
		$suffix = isset( $parts[1] ) ? str_replace( '#PRICE#', '', $parts[1] ) : '';
		$left   = trim( $prefix );
		$right  = trim( $suffix );

		if ( $left !== '' && $right !== '' ) {
			$had_space    = (bool) preg_match( '/\s/', $prefix . $suffix );
			$clean_symbol = $had_space ? ( $left . ' ' . $right ) : ( $left . $right );
		} else {
			$clean_symbol = $left !== '' ? $left : $right;
		}

		return array(
			'prefix' => $prefix,
			'suffix' => $suffix,
			'symbol' => $clean_symbol,
		);
	}

	/**
	 * Recursively rewrite Store API currency_* fields that still contain #PRICE#.
	 *
	 * @param mixed $data Response data by reference.
	 *
	 * @return void
	 */
	protected function fix_store_api_currency_price_token( &$data ) {
		if ( ! is_array( $data ) ) {
			return;
		}

		$candidate = null;
		foreach ( array( 'currency_symbol', 'currency_prefix', 'currency_suffix' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) && false !== strpos( $data[ $key ], '#PRICE#' ) ) {
				$candidate = $data[ $key ];
				break;
			}
		}

		if ( null !== $candidate ) {
			$parsed = self::parse_custom_symbol_with_price_token( $candidate );
			if ( $parsed ) {
				$data['currency_prefix'] = $parsed['prefix'];
				$data['currency_suffix'] = $parsed['suffix'];
				$data['currency_symbol'] = $parsed['symbol'];
			}
		}

		foreach ( $data as &$value ) {
			if ( is_array( $value ) ) {
				$this->fix_store_api_currency_price_token( $value );
			}
		}
		unset( $value );
	}
}

/**
 * Store API currency formatter that supports CURCY #PRICE# custom symbols.
 */
class WOOMULTI_CURRENCY_F_Store_Api_Currency_Formatter {
	/**
	 * @param array $value   Monetary values.
	 * @param array $options Formatter options.
	 *
	 * @return array
	 */
	public function format( $value, array $options = array() ) {
		unset( $options );

		$position = get_option( 'woocommerce_currency_pos' );
		$symbol   = html_entity_decode( (string) get_woocommerce_currency_symbol() );
		$prefix   = '';
		$suffix   = '';

		$parsed = WOOMULTI_CURRENCY_F_Plugin_Wc_Block::parse_custom_symbol_with_price_token( $symbol );
		if ( $parsed ) {
			$prefix = $parsed['prefix'];
			$suffix = $parsed['suffix'];
			$symbol = $parsed['symbol'];
		} else {
			switch ( $position ) {
				case 'left_space':
					$prefix = $symbol . ' ';
					break;
				case 'left':
					$prefix = $symbol;
					break;
				case 'right_space':
					$suffix = ' ' . $symbol;
					break;
				case 'right':
					$suffix = $symbol;
					break;
			}
		}

		$decimal_separator  = class_exists( '\Automattic\WooCommerce\Internal\Utilities\PriceSeparators' )
			? \Automattic\WooCommerce\Internal\Utilities\PriceSeparators::get_decimal()
			: wc_get_price_decimal_separator();
		$thousand_separator = class_exists( '\Automattic\WooCommerce\Internal\Utilities\PriceSeparators' )
			? \Automattic\WooCommerce\Internal\Utilities\PriceSeparators::get_thousand()
			: wc_get_price_thousand_separator();

		return array_merge(
			(array) $value,
			array(
				'currency_code'               => get_woocommerce_currency(),
				'currency_symbol'             => $symbol,
				'currency_minor_unit'         => wc_get_price_decimals(),
				'currency_decimal_separator'  => $decimal_separator,
				'currency_thousand_separator' => $thousand_separator,
				'currency_prefix'             => $prefix,
				'currency_suffix'             => $suffix,
			)
		);
	}
}
