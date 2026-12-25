<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WOOMULTI_CURRENCY_F_Shortcode_Output_Sanitizer
 */
class WOOMULTI_CURRENCY_F_Shortcode_Output_Sanitizer {

	/**
	 * @param string $url
	 *
	 * @return string
	 */
	public static function encode_shortcode_chars_in_url( $url ) {
		$url = str_replace(
			array( '[', ']', "\xC2\xA0" ),
			array( '%5B', '%5D', '%C2%A0' ),
			(string) $url
		);
		$url = apply_filters( 'wmc_encode_shortcode_chars_in_url', $url );
		do_action( 'wmc_encoded_shortcode_chars_in_url', $url );

		return $url;
	}

	/**
	 * @param string $html
	 *
	 * @return string
	 */
	public static function neutralize_shortcode_chars_in_html( $html ) {
		$html = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), (string) $html );
		$html = apply_filters( 'wmc_neutralize_shortcode_chars_in_html', $html );
		do_action( 'wmc_neutralized_shortcode_chars_in_html', $html );

		return $html;
	}
}
