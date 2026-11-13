<?php
/**
 * WooCommerce Blocks IntegrationInterface implementation for CURCY free.
 *
 * @package WOOMULTI_CURRENCY_F
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Class WOOMULTI_CURRENCY_F_Wc_Blocks_Integration
 */
class WOOMULTI_CURRENCY_F_Wc_Blocks_Integration implements IntegrationInterface {
	/**
	 * Script handle shared with get_script_handles().
	 *
	 * @var string
	 */
	const SCRIPT_HANDLE = 'wmc-blocks-integration';

	/**
	 * Integration name used by Blocks as `{name}_data` in wcSettings.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'wmc-cart-checkout-blocks';
	}

	/**
	 * Register the Blocks-native script (Blocks enqueues via get_script_handles).
	 *
	 * @return void
	 */
	public function initialize() {
		$script_path = WOOMULTI_CURRENCY_F_JS_DIR . 'wc-blocks-integration.js';
		$script_url  = WOOMULTI_CURRENCY_F_JS . 'wc-blocks-integration.js';

		if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ) {
			$min_path = WOOMULTI_CURRENCY_F_JS_DIR . 'wc-blocks-integration.min.js';
			if ( file_exists( $min_path ) ) {
				$script_path = $min_path;
				$script_url  = WOOMULTI_CURRENCY_F_JS . 'wc-blocks-integration.min.js';
			}
		}

		$asset_path = WOOMULTI_CURRENCY_F_JS_DIR . 'wc-blocks-integration.asset.php';
		$asset      = file_exists( $asset_path )
			? require $asset_path
			: array(
				'dependencies' => array( 'wc-settings', 'wp-data', 'wp-hooks' ),
				'version'      => $this->get_file_version( $script_path ),
			);

		wp_register_script(
			self::SCRIPT_HANDLE,
			$script_url,
			isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
			isset( $asset['version'] ) ? $asset['version'] : $this->get_file_version( $script_path ),
			true
		);

		wp_set_script_translations(
			self::SCRIPT_HANDLE,
			'woo-multi-currency',
			WOOMULTI_CURRENCY_F_LANGUAGES
		);
	}

	/**
	 * @return string[]
	 */
	public function get_script_handles() {
		return array( self::SCRIPT_HANDLE );
	}

	/**
	 * No editor UI for this compatibility shim.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Read-only currency metadata for Blocks clients. Currency conversion stays server-side.
	 * Kept in sync with Store API cart.extensions.wmc via Store_Api_Extension::get_data().
	 *
	 * @return array
	 */
	public function get_script_data() {
		$extension_file = WOOMULTI_CURRENCY_F_PLUGINS . 'wc-blocks-integration' . DIRECTORY_SEPARATOR . 'class-wc-blocks-store-api-extension.php';
		if ( ! class_exists( 'WOOMULTI_CURRENCY_F_Wc_Blocks_Store_Api_Extension' ) && file_exists( $extension_file ) ) {
			require_once $extension_file;
		}
		if ( class_exists( 'WOOMULTI_CURRENCY_F_Wc_Blocks_Store_Api_Extension' ) ) {
			return WOOMULTI_CURRENCY_F_Wc_Blocks_Store_Api_Extension::get_data();
		}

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
	 * @param string $file Absolute path.
	 *
	 * @return string
	 */
	protected function get_file_version( $file ) {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG && is_string( $file ) && file_exists( $file ) ) {
			return (string) filemtime( $file );
		}

		return WOOMULTI_CURRENCY_F_VERSION;
	}
}
