jQuery(document).ready(function ($) {
    'use strict';
    $(document.body).on('updated_checkout', function (event, response) {
        if (response.hasOwnProperty('wmc_update_checkout') && response.wmc_update_checkout) {
            $(document.body).trigger('update_checkout');
        }
    });
    $(document.body).on('payment_method_selected', function (event, response) {
        let selectedPaymentMethod = $('.woocommerce-checkout input[name="payment_method"]:checked').val();
        if (selectedPaymentMethod === 'ppcp-gateway') {
            $(document.body).trigger('update_checkout');
        }
    });
    window.woo_multi_currency = {
        init: function () {
            this.design();
            this.checkPosition();
            this.cacheCompatible();
            this.ajaxComplete();
        },

        design: function () {
            var windowsize = jQuery(window).width();
            if (windowsize <= 768) {
                jQuery('.woo-multi-currency.wmc-sidebar').on('click', function () {
                    jQuery(this).toggleClass('wmc-hover');
                    if (jQuery(this).hasClass('wmc-hover')) {
                        jQuery('html').css({'overflow': 'hidden'});
                    } else {
                        jQuery('html').css({'overflow': 'visible'});
                    }
                })
            } else {
                /*replace hover with mouseenter mouseleave in some cases to work correctly*/
                jQuery('.woo-multi-currency.wmc-sidebar').on('mouseenter', function () {
                    let $this = jQuery(this);
                    $this.addClass('wmc-hover');
                });
                jQuery('.woo-multi-currency.wmc-sidebar').on('mouseleave', function () {
                    let $this = jQuery(this);
                    $this.removeClass('wmc-hover');
                })
            }
        },

        checkPosition: function () {
            jQuery('.woo-multi-currency .wmc-currency-wrapper').on('mouseenter', function () {
                if (this.getBoundingClientRect().top / $(window).height() > 0.5) {
                    $('.woo-multi-currency .wmc-sub-currency').addClass('wmc-show-up');
                } else {
                    $('.woo-multi-currency .wmc-sub-currency').removeClass('wmc-show-up');
                }
            });
        },

        // Called from cacheCompatible() success in this file. User request: fix Approximate/cache HTML AJAX on product blocks.
        // Reads AJAX approximates[] / current_currency; writes DOM approximate on product blocks; invalidates wc/store stores.
        collectProductBlockProductIds() {
            const pids = [];
            const pushId = (value) => {
                const id = parseInt(value, 10);
                if (id > 0) {
                    pids.push(id);
                }
            };

            $('.wc-block-grid__product [data-product_id], .wc-block-grid__product [data-product-id]').each(function () {
                pushId($(this).attr('data-product_id') || $(this).attr('data-product-id') || $(this).data('product_id') || $(this).data('product-id'));
            });

            $('[data-wp-context*="productId"]').each(function () {
                try {
                    const ctx = JSON.parse(this.getAttribute('data-wp-context') || '{}');
                    pushId(ctx.productId || ctx.product_id);
                } catch (e) {
                    // Ignore invalid context JSON.
                }
            });

            if ($('body').hasClass('single-product') && $('.wp-block-woocommerce-product-price, .wc-block-components-product-price').length) {
                const $form = $('form.cart').first();
                pushId($form.data('product_id') || $form.find('[name="add-to-cart"]').val());
            }

            return pids;
        },

        refreshWooProductBlockStores() {
            if (window.wmcBlocksIntegration && typeof window.wmcBlocksIntegration.notifyCurrencyChanged === 'function') {
                return !!window.wmcBlocksIntegration.notifyCurrencyChanged();
            }
            if (!window.wp || !window.wp.data || typeof window.wp.data.dispatch !== 'function') {
                return false;
            }
            let refreshed = false;
            try {
                const cartStore = window.wp.data.dispatch('wc/store/cart');
                if (cartStore && typeof cartStore.invalidateResolutionForStore === 'function') {
                    cartStore.invalidateResolutionForStore();
                    refreshed = true;
                }
            } catch (e) {
                // Store may be unavailable on pages without cart blocks.
            }
            try {
                const collectionsStore = window.wp.data.dispatch('wc/store/collections');
                if (collectionsStore && typeof collectionsStore.invalidateResolutionForStore === 'function') {
                    collectionsStore.invalidateResolutionForStore();
                    refreshed = true;
                }
            } catch (e) {
                // Store may be unavailable on pages without product blocks.
            }
            return refreshed;
        },

        findProductBlockPriceTargets(productId) {
            const id = String(productId);
            const nodes = [];

            $('.wc-block-grid__product').each(function () {
                const $card = $(this);
                const pid = $card.find('[data-product_id]').first().attr('data-product_id')
                    || $card.find('[data-product-id]').first().attr('data-product-id')
                    || $card.find('a.add_to_cart_button').data('product_id');
                if (String(pid) !== id) {
                    return;
                }
                const priceNode = $card.find('.wc-block-grid__product-price, .wc-block-components-product-price, .price').get(0);
                if (priceNode) {
                    nodes.push(priceNode);
                }
            });

            $('[data-wp-context*="productId"]').each(function () {
                let ctx;
                try {
                    ctx = JSON.parse(this.getAttribute('data-wp-context') || '{}');
                } catch (e) {
                    return;
                }
                if (String(ctx.productId || ctx.product_id || '') !== id) {
                    return;
                }
                const priceNode = $(this).find('.wc-block-components-product-price, .wc-block-product-price, .price').addBack('.wc-block-components-product-price').get(0);
                if (priceNode) {
                    nodes.push(priceNode);
                }
            });

            if ($('body').hasClass('single-product')) {
                const $form = $('form.cart').first();
                const singleId = $form.data('product_id') || $form.find('[name="add-to-cart"]').val();
                if (String(singleId) === id) {
                    $('.wp-block-woocommerce-product-price .wc-block-components-product-price, .wp-block-woocommerce-product-price').each(function () {
                        nodes.push(this);
                    });
                }
            }

            return $(nodes);
        },

        applyApproximateToProductBlocks(approximates, prices) {
            if (!approximates || typeof approximates !== 'object') {
                return;
            }
            const priceMap = prices && typeof prices === 'object' ? prices : {};
            const apply = () => {
                Object.keys(approximates).forEach((productId) => {
                    const html = approximates[productId];
                    if (!html) {
                        return;
                    }
                    const priceHtml = priceMap[productId] ? String(priceMap[productId]) : '';
                    const prepend = priceHtml.indexOf(html) === 0;
                    this.findProductBlockPriceTargets(productId).each(function () {
                        const $price = $(this);
                        $price.find('.wmc-approximately').remove();
                        if (prepend) {
                            $price.prepend(html);
                        } else {
                            $price.append(html);
                        }
                    });
                });
            };
            apply();
            // Re-apply after Blocks collections may re-render from Store API refetch.
            [150, 500, 1200, 2500].forEach((ms) => {
                window.setTimeout(apply, ms);
            });
            if (window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function') {
                let ticks = 0;
                const unsubscribe = window.wp.data.subscribe(() => {
                    apply();
                    ticks++;
                    if (ticks >= 8) {
                        unsubscribe();
                    }
                });
                window.setTimeout(() => {
                    try {
                        unsubscribe();
                    } catch (e) {
                        // Unsubscribe may already have run.
                    }
                }, 3000);
            }
        },

        syncProductBlocksAfterCacheAjax(data) {
            data = data || {};
            const currencyChanged = !!(data.current_currency && data.current_currency !== wooMultiCurrencyParams.current_currency);
            if (currencyChanged) {
                this.refreshWooProductBlockStores();
            }
            if (data.approximates && typeof data.approximates === 'object' && Object.keys(data.approximates).length) {
                this.applyApproximateToProductBlocks(data.approximates, data.prices);
            }
            if (currencyChanged && data.current_currency) {
                wooMultiCurrencyParams.current_currency = data.current_currency;
            }
        },

        cacheCompatible() {
            if (wooMultiCurrencyParams.enableCacheCompatible === '1') {

                if (typeof wc_checkout_params !== 'undefined') {
                    if (parseInt(wc_checkout_params.is_checkout) === 1) return;
                }

                let pids = [];
                let simpleCache = $('.wmc-cache-pid');
                if (simpleCache.length) {
                    simpleCache.each(function (i, element) {
                        let wmc_product_id = $(element).data('wmc_product_id');
                        if (wmc_product_id) {
                            pids.push(wmc_product_id);
                        }
                    });
                }

                pids = pids.concat(this.collectProductBlockProductIds());

                let variationCache = $('.variations_form');
                if (variationCache.length) {
                    variationCache.each(function (index, variation) {
                        let data = $(variation).data('product_variations');
                        if (data.length) {
                            data.forEach((element) => {
                                pids.push(element.variation_id);
                            });
                        }
                    });
                }

                let $shortcodes = $('.woo-multi-currency.wmc-shortcode').not('.wmc-list-currency-rates'),
                    shortcodes = [];
                $shortcodes.map(function () {
                    let $shortcode = $(this);
                    shortcodes.push({
                        layout: $shortcode.data('layout') ? $shortcode.data('layout') : 'default',
                        flag_size: $shortcode.data('flag_size'),
                    });
                });
                if (pids.length) pids = [...new Set(pids)]; //remove duplicate element

                let exchangePrice = [];
                $('.wmc-cache-value').each(function (i, element) {
                    exchangePrice.push({
                        price: $(element).data('price'),
                        original_price: $(element).data('original_price'),
                        currency: $(element).data('currency'),
                        product_id: $(element).data('product_id'),
                        keep_format: $(element).data('keep_format')
                    });
                });
                exchangePrice = [...new Set(exchangePrice.map(JSON.stringify))].map(JSON.parse);

                $.ajax({
                    url: wooMultiCurrencyParams.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'wmc_get_products_price',
                        pids: pids,
                        shortcodes: shortcodes,
                        wmc_current_url: $('.wmc-current-url').val(),
                        exchange: exchangePrice,
                        _woo_multi_currency_nonce: wooMultiCurrencyParams.nonce
                    },
                    success(res) {
                        if (res.success) {
                            let prices = res.data.prices || '',
                                currentCurrency = res.data.current_currency || '',
                                exSc = res.data.exchange || '';

                            if (shortcodes.length > 0 && shortcodes.length === res.data.shortcodes.length) {
                                for (let i = 0; i < shortcodes.length; i++) {
                                    $shortcodes.eq(i).replaceWith(res.data.shortcodes[i]);
                                }
                            }

                            if (wooMultiCurrencyParams.switchByJS !== '1') {
                                $('.wmc-currency a').off();
                            }

                            if (currentCurrency) {
                                /*Sidebar*/
                                $('.wmc-sidebar .wmc-currency').removeClass('wmc-active');
                                $(`.wmc-sidebar .wmc-currency[data-currency=${currentCurrency}]`).addClass('wmc-active');
                                /*Product price switcher*/
                                $('.wmc-price-switcher .wmc-current-currency i').removeClass().addClass('vi-flag-64 flag-' + res.data.current_country);
                                $(`.wmc-price-switcher .wmc-sub-currency-current`).removeClass('wmc-sub-currency-current');
                                $(`.wmc-price-switcher .wmc-currency[data-currency=${currentCurrency}]`).addClass('wmc-sub-currency-current');

                                $(`select.wmc-nav option[data-currency=${currentCurrency}]`).prop('selected', true);
                                $('body').removeClass(`woocommerce-multi-currency-${wooMultiCurrencyParams.current_currency}`).addClass(`woocommerce-multi-currency-${currentCurrency}`);
                            }
                            // woo_multi_currency.disableCurrentCurrencyLink();
                            if (typeof woo_multi_currency_switcher !== 'undefined') {
                                woo_multi_currency_switcher.init();
                            }


                            if (prices) {
                                for (let id in prices) {
                                    let priceBlock = $(`.wmc-cache-pid[data-wmc_product_id=${id}]`),
                                        priceContainer = $(priceBlock).parent();
                                    if (wooMultiCurrencyParams.woo_subscription === '1') {
                                        $(priceContainer).find('.subscription-details').remove();
                                    }
                                    $(priceBlock).replaceWith(prices[id]);
                                }

                                $('.variations_form').each((i, form) => {
                                    let data = $(form).data('product_variations');
                                    if (data) {
                                        data.map((element) => {
                                            let pid = element.variation_id;
                                            element.price_html = prices[pid];
                                            return element
                                        });
                                        $(form).data('product_variations', data);
                                    }
                                });
                            }

                            if (exSc) {
                                for (let i in exSc) {
                                    $(`.wmc-cache-value[data-price="${exSc[i]['price']}"][data-product_id="${exSc[i]['product_id']}"][data-keep_format="${exSc[i]['keep_format']}"][data-original_price="${exSc[i]['original_price']}"][data-currency="${exSc[i]['currency']}"]`).replaceWith(exSc[i]['shortcode']);
                                }
                            }
                            // Product blocks: invalidate collections + inject approximate; classic .wmc-cache-pid path above unchanged.
                            woo_multi_currency.syncProductBlocksAfterCacheAjax(res.data);
                            jQuery(document.body).trigger("wmc_cache_compatible_finish", [res.data]);
                        }
                    }
                });
            }
        },

        ajaxComplete() {
            $(document).on('append.infiniteScroll', () => {
                this.cacheCompatible();
            });
        }
    };

    woo_multi_currency.init();
});
