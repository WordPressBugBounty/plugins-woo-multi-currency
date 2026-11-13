/**
 * CURCY WooCommerce Blocks integration (read-only metadata + store refresh).
 * Invalidates wc/store/cart and wc/store/collections on currency change so Blocks
 * cart/checkout and product blocks refetch Store API.
 * Store API cart.extensions.wmc is registered via ExtendSchema (PHP); this script does not convert prices.
 */
(function (window, document) {
	'use strict';

	const SETTINGS_KEY = 'wmc-cart-checkout-blocks_data';
	const EXTENSION_NAMESPACE = 'wmc';

	const getSettings = function () {
		if (window.wc && window.wc.wcSettings && typeof window.wc.wcSettings.getSetting === 'function') {
			return window.wc.wcSettings.getSetting(SETTINGS_KEY, {}) || {};
		}
		return {};
	};

	/**
	 * Read-only metadata from Store API cart.extensions.wmc after cart has been fetched.
	 *
	 * @return {Object|null}
	 */
	const getStoreApiExtension = function () {
		if (!window.wp || !window.wp.data || typeof window.wp.data.select !== 'function') {
			return null;
		}

		try {
			const cartSelect = window.wp.data.select('wc/store/cart');
			if (!cartSelect || typeof cartSelect.getCartData !== 'function') {
				return null;
			}
			const cartData = cartSelect.getCartData();
			if (cartData && cartData.extensions && cartData.extensions[EXTENSION_NAMESPACE]) {
				return cartData.extensions[EXTENSION_NAMESPACE];
			}
		} catch (e) {
			return null;
		}

		return null;
	};

	/**
	 * Bootstrap metadata from wcSettings (page-load). May be stale after currency switch
	 * until full reload; prefer getStoreApiData() for live Store API values.
	 *
	 * @return {Object}
	 */
	const getData = function () {
		return getSettings();
	};

	/**
	 * Live metadata from cart.extensions.wmc when cart store has data; else wcSettings bootstrap.
	 *
	 * @return {Object}
	 */
	const getStoreApiData = function () {
		const extension = getStoreApiExtension();
		if (extension && typeof extension === 'object') {
			return extension;
		}
		return getSettings();
	};

	/**
	 * @param {string} storeKey wp.data store key.
	 * @return {boolean}
	 */
	const invalidateStoreByKey = function (storeKey) {
		if (!window.wp || !window.wp.data || typeof window.wp.data.dispatch !== 'function') {
			return false;
		}

		try {
			const store = window.wp.data.dispatch(storeKey);
			if (store && typeof store.invalidateResolutionForStore === 'function') {
				store.invalidateResolutionForStore();
				return true;
			}
		} catch (e) {
			return false;
		}

		return false;
	};

	/**
	 * Refresh integration metadata and invalidate the Blocks cart data store.
	 *
	 * @return {boolean}
	 */
	const invalidateCart = function () {
		if (window.wmcBlocksIntegration) {
			window.wmcBlocksIntegration.data = getData();
		}

		const didInvalidateStore = invalidateStoreByKey('wc/store/cart');

		return didInvalidateStore || !!window.wmcBlocksIntegration;
	};

	/**
	 * Invalidate product collections so Product Collection / All Products / Product Price refetch.
	 *
	 * @return {boolean}
	 */
	const invalidateProductCollections = function () {
		return invalidateStoreByKey('wc/store/collections');
	};

	/**
	 * Notify Blocks integration that the storefront currency changed.
	 *
	 * @return {boolean}
	 */
	const notifyCurrencyChanged = function () {
		const cartOk = invalidateCart();
		const collectionsOk = invalidateProductCollections();

		return cartOk || collectionsOk;
	};

	window.wmcBlocksIntegration = {
		data: getData(),
		getData: getData,
		getStoreApiData: getStoreApiData,
		getStoreApiExtension: getStoreApiExtension,
		invalidateCart: invalidateCart,
		invalidateProductCollections: invalidateProductCollections,
		notifyCurrencyChanged: notifyCurrencyChanged,
		extensionNamespace: EXTENSION_NAMESPACE
	};

	if (window.wp && window.wp.hooks && typeof window.wp.hooks.addAction === 'function') {
		window.wp.hooks.addAction('wmc_currency_changed', 'wmc-blocks-integration', function () {
			notifyCurrencyChanged();
		});
	}

	if (window.jQuery) {
		window.jQuery(document.body).on('wmc_currency_changed', function () {
			notifyCurrencyChanged();
		});
	}
})(window, document);
