<?php
/**
 * Asset metadata for wc-blocks-integration.js.
 *
 * @package WOOMULTI_CURRENCY_F
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array(
		'wc-settings',
		'wp-data',
		'wp-hooks',
	),
	'version'      => WOOMULTI_CURRENCY_F_VERSION,
);
