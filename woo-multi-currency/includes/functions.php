<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Function include all files in folder
 *
 * @param $path   Directory address
 * @param $ext    array file extension what will include
 * @param $prefix string Class prefix
 */
if ( ! function_exists( 'vi_include_folder' ) ) {
	function vi_include_folder( $path, $prefix = '', $ext = array( 'php' ) ) {

		/*Include all files in payment folder*/
		if ( ! is_array( $ext ) ) {
			$ext = explode( ',', $ext );
			$ext = array_map( 'trim', $ext );
		}
		$sfiles = scandir( $path );
		if ( ! is_array( $sfiles ) ) {
			return;
		}
		foreach ( $sfiles as $sfile ) {
			if ( $sfile != '.' && $sfile != '..' ) {
				if ( is_file( $path . "/" . $sfile ) ) {
					$ext_file  = pathinfo( $path . "/" . $sfile );
					$file_name = $ext_file['filename'];
					if ( isset( $ext_file['extension'] ) && $ext_file['extension'] ) {
						if ( in_array( $ext_file['extension'], $ext ) ) {
							$class = preg_replace( '/\W/i', '_', $prefix . ucfirst( $file_name ) );

							if ( ! class_exists( $class ) ) {
								require_once $path . $sfile;
								if ( class_exists( $class ) ) {
									new $class;
								}
							}
						}
					}
				}
			}
		}
	}
}
if ( ! function_exists( 'wmc_get_template' ) ) {
	/**
	 * Load template. It can override in theme
	 *
	 * @param        $template_name
	 * @param array $args
	 * @param string $template_path
	 * @param string $default_path
	 */
	function wmc_get_template( $template_name, $args = array(), $template_path = '', $default_path = '' ) {
		if ( $args && is_array( $args ) ) {
			extract( $args );
		}

		$located = wmc_locate_template( $template_name, $template_path, $default_path );

		if ( ! file_exists( $located ) ) {
			_doing_it_wrong( __FUNCTION__, sprintf( '<code>%s</code> does not exist.', esc_url( $located ) ), '2.1' );

			return;
		}

		// Allow 3rd party plugin filter template file from their plugin.
		$located = apply_filters( 'wmc_get_template', $located, $template_name, $args, $template_path, $default_path );
		do_action( 'wmc_before_template_part', $template_name, $template_path, $located, $args );
		include( $located );
		do_action( 'wmc_template_part', $template_name, $template_path, $located, $args );
	}
}
if ( ! function_exists( 'wmc_locate_template' ) ) {
	/**
	 * Get path of template
	 *
	 * @param        $template_name
	 * @param string $template_path
	 * @param string $default_path
	 *
	 * @return mixed
	 */

	function wmc_locate_template( $template_name, $template_path = '', $default_path = '' ) {
		if ( ! $template_path ) {
			$template_path = '/woo-multi-currency/';
		}
		if ( ! $default_path ) {
			$default_path = WOOMULTI_CURRENCY_F_TEMPLATES;
		}
		// Look within passed path within the theme - this is priority.
		$template = locate_template( array( trailingslashit( $template_path ) . $template_name, $template_name ) );

		// Get default template/
		if ( ! $template ) {
			$template = $default_path . $template_name;
		}

		// Return what we found.
		return apply_filters( 'wmc_locate_template', $template, $template_name, $template_path );
	}
}
if ( ! function_exists( 'wmc_is_request_to_store_api' ) ) {
	/**
	 * Whether the current request targets WooCommerce Store API (/wc/store).
	 *
	 * @return bool
	 */
	function wmc_is_request_to_store_api() {
		$request_uri = '';
		if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
			$request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}
		if ( $request_uri && false !== stripos( $request_uri, '/wc/store' ) ) {
			return true;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- REST route detection only.
		if ( ! empty( $_REQUEST['rest_route'] ) ) {
			$rest_route = sanitize_text_field( wp_unslash( $_REQUEST['rest_route'] ) );
			if ( false !== stripos( $rest_route, '/wc/store' ) ) {
				return true;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return false;
	}
}
if ( ! function_exists( 'wmc_referer_is_checkout_page' ) ) {
	/**
	 * Whether the HTTP referer is the WooCommerce checkout page / checkout block.
	 *
	 * @return bool
	 */
	function wmc_referer_is_checkout_page() {
		$referer = wp_get_referer();
		if ( ! $referer ) {
			$referer = wp_get_raw_referer();
		}
		if ( ! $referer ) {
			return false;
		}

		$is_checkout = false;
		global $wp_rewrite;
		// wc_get_checkout_url() / url_to_postid() need WP_Rewrite; callers like woocommerce_currency
		// may run during plugin bootstrap (e.g. PayPal Payments) before rewrite is ready.
		if ( $wp_rewrite instanceof WP_Rewrite ) {
			if ( function_exists( 'wc_get_checkout_url' ) ) {
				$checkout_path = wp_parse_url( wc_get_checkout_url(), PHP_URL_PATH );
				$referer_path  = wp_parse_url( $referer, PHP_URL_PATH );
				if ( $checkout_path && $referer_path && untrailingslashit( $referer_path ) === untrailingslashit( $checkout_path ) ) {
					$is_checkout = true;
				}
			}

			if ( ! $is_checkout ) {
				$post_id = url_to_postid( $referer );
				if ( $post_id ) {
					$post        = get_post( $post_id );
					$is_checkout = is_a( $post, 'WP_Post' ) && ( has_block( 'woocommerce/checkout', $post ) || has_shortcode( $post->post_content, 'woocommerce_checkout' ) );
				}
			}
		}

		$is_checkout = (bool) apply_filters( 'wmc_referer_is_checkout_page', $is_checkout, $referer );
		do_action( 'wmc_referer_is_checkout_page_resolved', $is_checkout, $referer );

		return $is_checkout;
	}
}
if ( ! function_exists( 'wmc_get_store_api_request_route' ) ) {
	/**
	 * Resolve Store API route from WP_REST_Request when available; otherwise rest_route / URI fallback.
	 *
	 * @param WP_REST_Request|null $request Optional REST request.
	 *
	 * @return string
	 */
	function wmc_get_store_api_request_route( $request = null ) {
		if ( $request instanceof WP_REST_Request ) {
			$route = (string) $request->get_route();
			if ( $route ) {
				return $route;
			}
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- REST route detection only.
		if ( ! empty( $_REQUEST['rest_route'] ) ) {
			$rest_route = sanitize_text_field( wp_unslash( $_REQUEST['rest_route'] ) );
			if ( $rest_route ) {
				return $rest_route;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
			return esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}

		return '';
	}
}
if ( ! function_exists( 'wmc_store_api_route_has_endpoint' ) ) {
	/**
	 * Whether a Store API route contains a path endpoint segment (checkout|cart|batch).
	 *
	 * @param string $route    Route from WP_REST_Request::get_route() or fallback path.
	 * @param string $endpoint Endpoint name without slashes.
	 *
	 * @return bool
	 */
	function wmc_store_api_route_has_endpoint( $route, $endpoint ) {
		$route    = (string) $route;
		$endpoint = sanitize_key( $endpoint );
		if ( '' === $route || '' === $endpoint ) {
			return false;
		}

		$matched = (bool) preg_match(
			'#/wc/store(?:/v\d+)?/' . preg_quote( $endpoint, '#' ) . '(?:/|$)#i',
			$route
		);
		$matched = (bool) apply_filters( 'wmc_store_api_route_has_endpoint', $matched, $route, $endpoint );
		do_action( 'wmc_store_api_route_has_endpoint_checked', $matched, $route, $endpoint );

		return $matched;
	}
}
if ( ! function_exists( 'wmc_is_store_api_checkout_payment_request' ) ) {
	/**
	 * Store API checkout payment context: /checkout routes, or /cart* while on checkout (referer / session flag).
	 * Prefers WP_REST_Request::get_route() over raw REQUEST_URI / referer substring matching.
	 * Mini-cart cart API without checkout intent returns false so browse currency is preserved.
	 *
	 * @param WP_REST_Request|null $request Optional REST request (batch sub-paths).
	 *
	 * @return bool
	 */
	function wmc_is_store_api_checkout_payment_request( $request = null ) {
		$route = '';
		if ( $request instanceof WP_REST_Request ) {
			$route = (string) $request->get_route();
			if ( $route && ! wmc_store_api_route_has_endpoint( $route, 'checkout' )
				&& ! wmc_store_api_route_has_endpoint( $route, 'cart' )
				&& ! wmc_store_api_route_has_endpoint( $route, 'batch' )
				&& false === stripos( $route, '/wc/store' ) ) {
				return false;
			}
		}

		if ( ! $route ) {
			if ( ! wmc_is_request_to_store_api() ) {
				return false;
			}
			$route = wmc_get_store_api_request_route();
		}

		if ( wmc_store_api_route_has_endpoint( $route, 'checkout' ) ) {
			return true;
		}

		$batch_has_cart = false;
		if ( $request instanceof WP_REST_Request && wmc_store_api_route_has_endpoint( $route, 'batch' ) ) {
			$requests = $request->get_param( 'requests' );
			if ( is_array( $requests ) ) {
				foreach ( $requests as $sub_request ) {
					$path = is_array( $sub_request ) && ! empty( $sub_request['path'] ) ? (string) $sub_request['path'] : '';
					if ( ! $path ) {
						continue;
					}
					if ( wmc_store_api_route_has_endpoint( $path, 'checkout' ) ) {
						return true;
					}
					if ( wmc_store_api_route_has_endpoint( $path, 'cart' ) ) {
						$batch_has_cart = true;
					}
				}
			}
		}

		if ( ! $batch_has_cart && ! wmc_store_api_route_has_endpoint( $route, 'cart' ) ) {
			return false;
		}

		if ( function_exists( 'WC' ) && WC()->session && WC()->session->get( 'wmc_store_api_checkout_payment' ) ) {
			return true;
		}

		return wmc_referer_is_checkout_page();
	}
}
if ( ! function_exists( 'wmc_prepare_default_currency_for_checkout_payment' ) ) {
	/**
	 * Switch to default currency and recalculate cart totals for multi-pay OFF checkout payment.
	 *
	 * @param object|null $settings Data instance (free or pro).
	 *
	 * @return bool True when currency was switched or already default.
	 */
	function wmc_prepare_default_currency_for_checkout_payment( $settings = null ) {
		if ( ! $settings ) {
			$settings = WOOMULTI_CURRENCY_F_Data::get_ins();
		}
		if ( ! $settings || $settings->get_enable_multi_payment() ) {
			return false;
		}

		$default_currency = $settings->get_default_currency();
		if ( ! $default_currency ) {
			return false;
		}

		if ( $settings->get_current_currency() !== $default_currency ) {
			$settings->set_current_currency( $default_currency, false );
		}

		if ( $settings->get_current_currency() !== $default_currency ) {
			wmc_curcy_debug_log(
				'Failed to switch to default currency for checkout payment.',
				array(
					'expected' => $default_currency,
					'current'  => $settings->get_current_currency(),
				)
			);

			return false;
		}

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->calculate_totals();
		}

		return true;
	}
}
if ( ! function_exists( 'wmc_curcy_debug_log' ) ) {
	/**
	 * Write a debug entry to WooCommerce logs (WooCommerce → Status → Logs, source curcy_debug).
	 *
	 * @param string $message Log message.
	 * @param array  $context Optional context appended as JSON.
	 */
	function wmc_curcy_debug_log( $message, $context = array() ) {
		$message = (string) $message;
		if ( ! is_array( $context ) ) {
			$context = array();
		}
		$message = apply_filters( 'wmc_curcy_debug_log_message', $message, $context );
		if ( function_exists( 'wc_get_logger' ) ) {
			$payload = $message;
			if ( $context ) {
				$payload .= ' ' . wp_json_encode( $context );
			}
			wc_get_logger()->debug( $payload, array( 'source' => 'curcy_debug' ) );
		}
		do_action( 'wmc_curcy_debug_logged', $message, $context );
	}
}
if ( ! function_exists( 'wmc_abort_checkout_currency_mismatch' ) ) {
	/**
	 * Block checkout when the default-currency switch or order amount resync fails.
	 *
	 * @param string $message User-facing error message.
	 * @param array  $context Optional debug context.
	 *
	 * @return void
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException For Store API requests.
	 * @throws Exception For classic checkout.
	 */
	function wmc_abort_checkout_currency_mismatch( $message, $context = array() ) {
		$message = (string) $message;
		if ( ! is_array( $context ) ) {
			$context = array();
		}
		$message = apply_filters( 'wmc_abort_checkout_currency_mismatch_message', $message, $context );
		wmc_curcy_debug_log( $message, $context );
		do_action( 'wmc_abort_checkout_currency_mismatch', $message, $context );

		$safe_message = esc_html( $message );
		if ( wmc_is_request_to_store_api() && class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				'wmc_checkout_currency_mismatch',
				$safe_message,
				409
			);
		}

		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $safe_message, 'error' );
		}

		throw new Exception( $safe_message );
	}
}
if ( ! function_exists( 'wmc_resync_order_amounts_from_cart' ) ) {
	/**
	 * Rebuild priced order lines from the cart after cart totals were prepared in $currency.
	 * Leaves custom item types (e.g. gift_card) untouched.
	 *
	 * @param WC_Order $order    Order to sync.
	 * @param string   $currency Currency code already prepared for pricing.
	 *
	 * @return bool True when order lines were rebuilt.
	 */
	function wmc_resync_order_amounts_from_cart( $order, $currency ) {
		if ( ! $order instanceof WC_Order || ! $currency || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return false;
		}

		if ( ! WC()->checkout() ) {
			return false;
		}

		$current = WOOMULTI_CURRENCY_F_Data::get_ins()->get_current_currency();
		if ( $current !== $currency ) {
			wmc_curcy_debug_log(
				'wmc_resync_order_amounts_from_cart aborted: cart currency does not match target currency.',
				array(
					'order_id' => $order->get_id(),
					'expected' => $currency,
					'current'  => $current,
				)
			);

			return false;
		}

		$priced_types = array( 'line_item', 'fee', 'shipping', 'coupon' );
		if ( ! $order->get_items( $priced_types ) ) {
			return false;
		}

		$checkout = WC()->checkout();
		$cart     = WC()->cart;
		$shipping_methods = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : array();
		$packages         = WC()->shipping() ? WC()->shipping()->get_packages() : array();

		try {
			$order->remove_order_items( 'line_item' );
			$order->remove_order_items( 'fee' );
			$order->remove_order_items( 'shipping' );
			$order->remove_order_items( 'tax' );
			$order->remove_order_items( 'coupon' );

			$checkout->create_order_line_items( $order, $cart );
			$checkout->create_order_fee_lines( $order, $cart );
			$checkout->create_order_shipping_lines( $order, $shipping_methods, $packages );
			$checkout->create_order_tax_lines( $order, $cart );
			$checkout->create_order_coupon_lines( $order, $cart );

			$order->set_currency( $currency );
			$order->calculate_totals( true );
		} catch ( Exception $e ) {
			wmc_curcy_debug_log(
				'wmc_resync_order_amounts_from_cart exception: ' . sanitize_text_field( $e->getMessage() ),
				array(
					'order_id' => $order->get_id(),
					'currency' => $currency,
				)
			);
			// Recover empty priced lines if recreate failed mid-way.
			if ( ! $order->get_items( array( 'line_item' ) ) ) {
				try {
					$checkout->create_order_line_items( $order, $cart );
					$checkout->create_order_fee_lines( $order, $cart );
					$checkout->create_order_shipping_lines( $order, $shipping_methods, $packages );
					$checkout->create_order_tax_lines( $order, $cart );
					$checkout->create_order_coupon_lines( $order, $cart );
					$order->set_currency( $currency );
					$order->calculate_totals( true );
				} catch ( Exception $recover_exception ) {
					wmc_curcy_debug_log(
						'wmc_resync_order_amounts_from_cart recover failed: ' . sanitize_text_field( $recover_exception->getMessage() ),
						array(
							'order_id' => $order->get_id(),
							'currency' => $currency,
						)
					);

					return false;
				}

				return true;
			}

			return false;
		}

		return true;
	}
}
if ( ! function_exists( 'wmc_is_checkout_payment_context' ) ) {
	/**
	 * Checkout payment / totals request where multi-pay OFF must use the default currency.
	 * Detects classic WC AJAX before WOOCOMMERCE_CHECKOUT exists (defined on template_redirect),
	 * a classic checkout form POSTed to any URL (the place-order trigger of WC_Form_Handler::checkout_action),
	 * and Store API checkout / checkout-scoped cart requests.
	 *
	 * @return bool
	 */
	function wmc_is_checkout_payment_context() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- WooCommerce checkout request detection only; WooCommerce verifies its own checkout nonce.
		if ( isset( $_REQUEST['wc-ajax'] ) ) {
			$wc_ajax = sanitize_text_field( wp_unslash( $_REQUEST['wc-ajax'] ) );
			if ( in_array( $wc_ajax, array( 'checkout', 'update_order_review' ), true ) ) {
				return true;
			}
		}

		if ( isset( $_POST['woocommerce_checkout_place_order'] ) ) {
			return true;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}

		if ( class_exists( '\Automattic\Jetpack\Constants' ) && \Automattic\Jetpack\Constants::is_defined( 'WOOCOMMERCE_CHECKOUT' ) ) {
			return true;
		}

		if ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT ) {
			return true;
		}

		return wmc_is_store_api_checkout_payment_request();
	}
}
if ( ! function_exists( 'wmc_get_price' ) ) {
	function wmc_get_price( $price, $currency_code = false, $is_shipping = false, $match_decimals = false ) {

		if ( is_admin() && ! wp_doing_ajax() ) {
			return $price;
		}

		$setting             = WOOMULTI_CURRENCY_F_Data::get_ins();
		$allow_multi_pay     = $setting->get_enable_multi_payment();
		$equivalent_currency = $setting->get_param( 'equivalent_currency' );

		if ( isset( $price ) ) {
			$price = (float) str_replace( ',', '.', $price );
		}

		if ( ! $allow_multi_pay && ! $equivalent_currency && wmc_is_checkout_payment_context() ) {
			$default_currency = $setting->get_default_currency();
			if ( $setting->get_current_currency() !== $default_currency ) {
				$setting->set_current_currency( $default_currency, false );
			}

			return $price;
		}
		$match_decimals = apply_filters( 'wmc_convert_price_matching_decimals', $match_decimals, $currency_code, $is_shipping );
		/*Check currency*/
		$selected_currencies = $setting->get_list_currencies();
		$current_currency    = $setting->get_current_currency();

		if ( ! $current_currency ) {
			return $price;
		}
		if ( $price ) {
			if ( $currency_code && isset( $selected_currencies[ $currency_code ] ) ) {
				$price = $price * (float) $selected_currencies[ $currency_code ]['rate'];
				if ( $match_decimals ) {
					$price = WOOMULTI_CURRENCY_F_Data::convert_price_to_float( $price, array( 'decimals' => absint( $selected_currencies[ $currency_code ]['decimals'] ) ) );
				}
				$price = $is_shipping ? $price : apply_filters( 'wmc_get_price', $price, $currency_code );
				$price = WOOMULTI_CURRENCY_F_Frontend_Price::settle_price( $price, $currency_code );
//				$price = apply_filters( 'wmc_get_price', $price, $currency_code );
			} elseif ( isset( $selected_currencies[ $current_currency ] ) ) {
				$price = $price * (float) $selected_currencies[ $current_currency ]['rate'];
				if ( $match_decimals ) {
					$price = WOOMULTI_CURRENCY_F_Data::convert_price_to_float( $price, array( 'decimals' => absint( $selected_currencies[ $current_currency ]['decimals'] ) ) );
				}
				$price = $is_shipping ? $price : apply_filters( 'wmc_get_price', $price, $current_currency );
				$price = WOOMULTI_CURRENCY_F_Frontend_Price::settle_price( $price, $current_currency );
//				$price = apply_filters( 'wmc_get_price', $price, $current_currency );
			}
		}

		return (float) $price; //(float)
	}
}
if ( ! function_exists( 'wmc_get_exchange_rate' ) ) {
	function wmc_get_exchange_rate( $currency_code = '' ) {
		if ( ! $currency_code ) {
			return 1;
		}

		$setting             = WOOMULTI_CURRENCY_F_Data::get_ins();
		$selected_currencies = $setting->get_list_currencies();
		$rate                = 0.0;
		if ( ( is_string( $currency_code ) || is_int( $currency_code ) ) && is_array( $selected_currencies ) && isset( $selected_currencies[ $currency_code ] ) && is_array( $selected_currencies[ $currency_code ] ) && isset( $selected_currencies[ $currency_code ]['rate'] ) ) {
			$rate = (float) $selected_currencies[ $currency_code ]['rate'];
		}

		return $rate;
	}
}

if ( ! function_exists( 'wmc_revert_price' ) ) {
	function wmc_revert_price( $price, $currency_code = '' ) {
		if ( '' === $price || null === $price || ! is_numeric( $price ) ) {
			return false;
		}
		$setting          = WOOMULTI_CURRENCY_F_Data::get_ins();
		$current_currency = $setting->get_current_currency();
		$currency         = $currency_code ? $currency_code : $current_currency;
		$rate             = wmc_get_exchange_rate( $currency );

		return $rate ? (float)WOOMULTI_CURRENCY_F_Frontend_Price::settle_price( $price / $rate, $currency, false ) : '';
	}
}

if ( ! function_exists( 'wmc_adjust_fixed_price' ) ) {
	/**
	 * @param $fixed_price
	 *  replace decimal separator with '.' to process data or to save to database
	 *
	 * @return array
	 */
	function wmc_adjust_fixed_price( $fixed_price ) {
		global $wmc_decimal_separator;
		if ( ! $wmc_decimal_separator ) {
			$wmc_decimal_separator = stripslashes( get_option( 'woocommerce_price_decimal_sep', '.' ) );
		}
		if ( $wmc_decimal_separator !== '.' && is_array( $fixed_price ) && count( $fixed_price ) ) {
			foreach ( $fixed_price as $key => $value ) {
				if ( is_array( $value ) ) {
					$fixed_price[ $key ] = str_replace( $wmc_decimal_separator, '.', $value );
				} else {
					$fixed_price[ $key ] = str_replace( $wmc_decimal_separator, '.', (string) $value );
				}
			}
		}

		return $fixed_price;
	}
}
if ( ! function_exists( 'villatheme_remove_object_filter' ) ) {
	/**
	 * Remove an object filter.
	 *
	 * @param string $tag Hook name.
	 * @param string $class Class name. Use 'Closure' for anonymous functions.
	 * @param string|void $method Method name. Leave empty for anonymous functions.
	 * @param string|int|void $priority Priority
	 *
	 * @return void
	 */
	function villatheme_remove_object_filter( $tag, $class, $method = null, $priority = null ) {
		global $wp_filter;
		$filters = $wp_filter[ $tag ] ?? '';
		if ( empty ( $filters ) ) {
			return;
		}
		foreach ( $filters as $p => $filter ) {

			if ( ! is_null( $priority ) && ( (int) $priority !== (int) $p ) ) {
				continue;
			}
			$remove = false;
			foreach ( $filter as $identifier => $function ) {
				$function = $function['function'];
				if (
					is_array( $function )
					&& (
						is_a( $function[0], $class )
						|| ( is_array( $function ) && $function[0] === $class )
					)
				) {
					$remove = ( $method && ( $method === $function[1] ) );
				} elseif ( $function instanceof Closure && $class === 'Closure' ) {
					$remove = true;
				}
				if ( $remove ) {
					$temp = $wp_filter[ $tag ][ $p ];
					unset( $temp[ $identifier ] );
					$wp_filter[ $tag ][ $p ] = $temp;
				}
			}
		}
	}
}
if ( ! function_exists( 'villatheme_woocommerce_version_check' ) ) {
	function villatheme_woocommerce_version_check( $version = '3.0' ) {
		global $woocommerce;

		if ( version_compare( $woocommerce->version, $version, ">=" ) ) {
			return true;
		}

		return false;
	}
}

if ( ! function_exists( 'wmc_evaluate_conditional_tags' ) ) {
	/**
	 * Evaluate allowlisted WordPress/WooCommerce conditional tags without eval().
	 * Empty or invalid expressions return true (no display restriction).
	 *
	 * @param string $expr Boolean expression of allowlisted is_*() calls.
	 * @return bool
	 */
	function wmc_evaluate_conditional_tags( $expr ) {
		$expr = trim( (string) $expr );
		if ( '' === $expr ) {
			return true;
		}
		if ( preg_match( '/[^a-zA-Z0-9()_\'"\s!|&,\[\]]/', $expr ) ) {
			return true;
		}

		return wmc_eval_conditional_expression( $expr );
	}
}

if ( ! function_exists( 'wmc_eval_conditional_expression' ) ) {
	/**
	 * @param string $expr Expression.
	 * @return bool
	 */
	function wmc_eval_conditional_expression( $expr ) {
		$expr = trim( (string) $expr );
		if ( '' === $expr ) {
			return true;
		}

		while ( '(' === $expr[0] && ')' === substr( $expr, - 1 ) && wmc_conditional_parens_wrap( $expr ) ) {
			$expr = trim( substr( $expr, 1, - 1 ) );
			if ( '' === $expr ) {
				return true;
			}
		}

		$or_parts = wmc_split_boolean_expression( $expr, '||' );
		if ( count( $or_parts ) > 1 ) {
			foreach ( $or_parts as $part ) {
				if ( wmc_eval_conditional_expression( $part ) ) {
					return true;
				}
			}

			return false;
		}

		$and_parts = wmc_split_boolean_expression( $expr, '&&' );
		if ( count( $and_parts ) > 1 ) {
			foreach ( $and_parts as $part ) {
				if ( ! wmc_eval_conditional_expression( $part ) ) {
					return false;
				}
			}

			return true;
		}

		if ( '!' === $expr[0] ) {
			return ! wmc_eval_conditional_expression( substr( $expr, 1 ) );
		}

		return wmc_call_allowed_conditional( $expr );
	}
}

if ( ! function_exists( 'wmc_conditional_parens_wrap' ) ) {
	/**
	 * @param string $expr Expression including wrapping parentheses.
	 * @return bool
	 */
	function wmc_conditional_parens_wrap( $expr ) {
		$depth  = 0;
		$length = strlen( $expr );
		for ( $i = 0; $i < $length; $i ++ ) {
			if ( '(' === $expr[ $i ] ) {
				++ $depth;
			} elseif ( ')' === $expr[ $i ] ) {
				-- $depth;
				if ( 0 === $depth && $i < $length - 1 ) {
					return false;
				}
			}
		}

		return 0 === $depth;
	}
}

if ( ! function_exists( 'wmc_split_boolean_expression' ) ) {
	/**
	 * @param string $expr Expression.
	 * @param string $op   '||' or '&&'.
	 * @return array
	 */
	function wmc_split_boolean_expression( $expr, $op ) {
		$parts  = array();
		$buf    = '';
		$depth  = 0;
		$length = strlen( $expr );
		$op_len = strlen( $op );
		for ( $i = 0; $i < $length; $i ++ ) {
			$ch = $expr[ $i ];
			if ( '(' === $ch ) {
				++ $depth;
			} elseif ( ')' === $ch ) {
				-- $depth;
			}
			if ( 0 === $depth && $op === substr( $expr, $i, $op_len ) ) {
				$parts[] = trim( $buf );
				$buf     = '';
				$i      += $op_len - 1;
				continue;
			}
			$buf .= $ch;
		}
		$parts[] = trim( $buf );

		return $parts;
	}
}

if ( ! function_exists( 'wmc_call_allowed_conditional' ) ) {
	/**
	 * @param string $call Function call string.
	 * @return bool
	 */
	function wmc_call_allowed_conditional( $call ) {
		$call = trim( $call );
		if ( ! preg_match( '/^([a-zA-Z_][a-zA-Z0-9_]*)\s*\((.*)\)\s*$/s', $call, $match ) ) {
			return false;
		}
		$func       = $match[1];
		$args       = trim( $match[2] );
		$allow_func = array(
			'is_home',
			'is_front_page',
			'is_single',
			'is_page',
			'is_attachment',
			'is_singular',
			'is_archive',
			'is_category',
			'is_tag',
			'is_author',
			'is_date',
			'is_year',
			'is_month',
			'is_day',
			'is_search',
			'is_404',
			'is_post_type_archive',
			'is_admin',
			'is_user_logged_in',
			'is_active_sidebar',
			'is_woocommerce',
			'is_shop',
			'is_product',
			'is_product_category',
			'is_product_tag',
			'is_product_taxonomy',
			'is_account_page',
			'is_cart',
			'is_checkout',
			'is_order_received_page',
		);
		if ( ! in_array( $func, $allow_func, true ) || ! function_exists( $func ) ) {
			return false;
		}
		if ( '' === $args ) {
			return (bool) call_user_func( $func );
		}
		if ( preg_match( '/^([\'"])(.*)\1$/', $args, $str ) ) {
			return (bool) call_user_func( $func, $str[2] );
		}
		if ( is_numeric( $args ) ) {
			return (bool) call_user_func( $func, 0 + $args );
		}
		if ( preg_match( '/^array\s*\((.*)\)\s*$/is', $args, $arr ) ) {
			$items = wmc_parse_conditional_array_args( $arr[1] );
			if ( null === $items ) {
				return false;
			}

			return (bool) call_user_func( $func, $items );
		}

		return false;
	}
}

if ( ! function_exists( 'wmc_parse_conditional_array_args' ) ) {
	/**
	 * Parse array('a','b') / array(1, 2) argument lists for conditional tags.
	 *
	 * @param string $inner Inner contents of array().
	 * @return array|null
	 */
	function wmc_parse_conditional_array_args( $inner ) {
		$inner = trim( $inner );
		if ( '' === $inner ) {
			return array();
		}
		$items = array();
		if ( ! preg_match_all( '/([\'"])((?:\\\\.|(?!\1).)*)\1|(-?\d+(?:\.\d+)?)/', $inner, $matches, PREG_SET_ORDER ) ) {
			return null;
		}
		foreach ( $matches as $match ) {
			if ( isset( $match[1] ) && '' !== $match[1] ) {
				$items[] = isset( $match[2] ) ? stripcslashes( $match[2] ) : '';
			} elseif ( isset( $match[3] ) && '' !== $match[3] ) {
				$items[] = 0 + $match[3];
			}
		}

		return $items;
	}
}

if ( ! function_exists( 'wmc_frontend_ignore_nonce_verify' ) ) {
	/**
	 * Whether frontend AJAX should skip nonce verification.
	 * Default true when wmc_enable_cache_compatible_frontend resolves to 1
	 * (Use cache plugin).
	 *
	 * @return bool True = skip nonce verify.
	 */
	function wmc_frontend_ignore_nonce_verify() {
		$cache_compatible_mode = apply_filters(
			'wmc_enable_cache_compatible_frontend',
			WOOMULTI_CURRENCY_F_Data::get_ins()->get_param( 'cache_compatible' )
		);

		return (bool) apply_filters( 'wmc_frontend_ignore_nonce_verify', 1 === (int) $cache_compatible_mode );
	}
}

