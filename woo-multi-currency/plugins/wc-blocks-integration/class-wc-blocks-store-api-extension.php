<?php
/**
 * Store API ExtendSchema: read-only multi-currency metadata on cart.
 *
 * Does not convert prices or change checkout/payment currency rules
 * (those remain in plugins/wc-block.php and frontend price filters).
 *
 * @package WOOMULTI_CURRENCY_F
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;

/**
 * Class WOOMULTI_CURRENCY_F_Wc_Blocks_Store_Api_Extension
 */
class WOOMULTI_CURRENCY_F_Wc_Blocks_Store_Api_Extension {
	/**
	 * Namespace under Store API cart.extensions.
	 *
	 * @var string
	 */
	const NAMESPACE = 'wmc';

	/**
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register cart endpoint extension once.
	 *
	 * @return void
	 */
	public static function register() {
		if ( self::$registered ) {
			return;
		}
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		if ( ! class_exists( CartSchema::class ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( __CLASS__, 'get_data' ),
				'schema_callback' => array( __CLASS__, 'get_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);

		self::$registered = true;
	}

	/**
	 * Read-only currency metadata for Store API / Blocks clients.
	 *
	 * @return array
	 */
	public static function get_data() {
		$settings = WOOMULTI_CURRENCY_F_Data::get_ins();
		$current  = (string) $settings->get_current_currency();
		$list     = $settings->get_list_currencies();
		$rate     = ( is_array( $list ) && isset( $list[ $current ]['rate'] ) )
			? (string) $list[ $current ]['rate']
			: '';

		return array(
			'currentCurrency'    => $current,
			'defaultCurrency'    => (string) $settings->get_default_currency(),
			'enableMultiPayment' => (bool) $settings->get_enable_multi_payment(),
			'rate'               => $rate,
			'integrationVersion' => WOOMULTI_CURRENCY_F_VERSION,
		);
	}

	/**
	 * Schema for {@see get_data()}.
	 *
	 * @return array
	 */
	public static function get_schema() {
		return array(
			'currentCurrency'    => array(
				'description' => __( 'Active storefront currency code.', 'woo-multi-currency' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'defaultCurrency'    => array(
				'description' => __( 'Default store currency code.', 'woo-multi-currency' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'enableMultiPayment' => array(
				'description' => __( 'Whether pay in many currencies is enabled.', 'woo-multi-currency' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'rate'               => array(
				'description' => __( 'Exchange rate of the active currency (including fee), as configured.', 'woo-multi-currency' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'integrationVersion' => array(
				'description' => __( 'CURCY plugin version that registered this extension.', 'woo-multi-currency' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}
}
