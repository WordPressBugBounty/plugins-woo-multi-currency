<?php
/**
 * Register WooCommerce Blocks IntegrationInterface for Cart / Checkout / Mini Cart,
 * and Store API ExtendSchema (cart.extensions.wmc) for read-only currency metadata.
 *
 * Store API currency conversion rules stay in plugins/wc-block.php.
 *
 * @package WOOMULTI_CURRENCY_F
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WOOMULTI_CURRENCY_F_Plugin_Wc_Blocks_Integration
 */
class WOOMULTI_CURRENCY_F_Plugin_Wc_Blocks_Integration {
	/**
	 * @var WOOMULTI_CURRENCY_F_Data
	 */
	protected $settings;

	public function __construct() {
		$this->settings = WOOMULTI_CURRENCY_F_Data::get_ins();
		if ( ! $this->settings->get_enable() ) {
			return;
		}

		// Hooks only fire when Blocks is present; interface_exists is checked in register_integration().
		add_action( 'woocommerce_blocks_cart_block_registration', array( $this, 'register_integration' ) );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_integration' ) );
		add_action( 'woocommerce_blocks_mini-cart_block_registration', array( $this, 'register_integration' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_extend_store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register_extend_store_api' ) );
		}
	}

	/**
	 * Register read-only cart.extensions.wmc via Store API ExtendSchema.
	 *
	 * @return void
	 */
	public function register_extend_store_api() {
		$extension_file = WOOMULTI_CURRENCY_F_PLUGINS . 'wc-blocks-integration' . DIRECTORY_SEPARATOR . 'class-wc-blocks-store-api-extension.php';
		if ( ! class_exists( 'WOOMULTI_CURRENCY_F_Wc_Blocks_Store_Api_Extension' ) && file_exists( $extension_file ) ) {
			require_once $extension_file;
		}
		if ( class_exists( 'WOOMULTI_CURRENCY_F_Wc_Blocks_Store_Api_Extension' ) ) {
			WOOMULTI_CURRENCY_F_Wc_Blocks_Store_Api_Extension::register();
		}
	}

	/**
	 * @param mixed $integration_registry Blocks IntegrationRegistry.
	 *
	 * @return void
	 */
	public function register_integration( $integration_registry ) {
		if ( ! is_object( $integration_registry ) || ! method_exists( $integration_registry, 'register' ) ) {
			return;
		}
		if ( ! interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
			return;
		}

		$integration_file = WOOMULTI_CURRENCY_F_PLUGINS . 'wc-blocks-integration' . DIRECTORY_SEPARATOR . 'class-wc-blocks-integration.php';
		if ( ! class_exists( 'WOOMULTI_CURRENCY_F_Wc_Blocks_Integration' ) && file_exists( $integration_file ) ) {
			require_once $integration_file;
		}
		if ( ! class_exists( 'WOOMULTI_CURRENCY_F_Wc_Blocks_Integration' ) ) {
			return;
		}

		$integration_registry->register( new WOOMULTI_CURRENCY_F_Wc_Blocks_Integration() );
	}
}
