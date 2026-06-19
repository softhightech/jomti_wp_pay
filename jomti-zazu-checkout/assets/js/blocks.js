(function () {
    if (
        !window.wc ||
        !window.wc.wcBlocksRegistry ||
        !window.wc.wcSettings ||
        !window.wp ||
        !window.wp.element ||
        !window.wp.htmlEntities
    ) {
        return;
    }

    var settings = window.wc.wcSettings.getSetting('jomti_zazu_data', {});
    var decode = window.wp.htmlEntities.decodeEntities;
    var el = window.wp.element.createElement;

    function getStoreApiNonce() {
        if (window.wc && window.wc.wcSettings && typeof window.wc.wcSettings.getSetting === 'function') {
            var nonceFromSettings = window.wc.wcSettings.getSetting('storeApiNonce', '');
            if (nonceFromSettings) {
                return nonceFromSettings;
            }
        }

        if (window.wcSettings && window.wcSettings.storeApiNonce) {
            return window.wcSettings.storeApiNonce;
        }

        if (window.JomtiZazuStoreApiNonce) {
            return window.JomtiZazuStoreApiNonce;
        }

        return '';
    }

    function isStoreApiUrl(url) {
        try {
            var parsed = new URL(url, window.location.origin);
            return parsed.origin === window.location.origin && parsed.pathname.indexOf('/wc/store/') !== -1;
        } catch (e) {
            return false;
        }
    }

    function installStoreApiNonceFetchPatch() {
        if (typeof window.fetch !== 'function' || window.__jomtiZazuStoreApiNoncePatchInstalled) {
            return;
        }

        var originalFetch = window.fetch;

        window.fetch = function (input, init) {
            var nonce = getStoreApiNonce();

            if (!nonce) {
                return originalFetch.apply(this, arguments);
            }

            var requestUrl = input instanceof Request ? input.url : String(input || '');

            if (!isStoreApiUrl(requestUrl)) {
                return originalFetch.apply(this, arguments);
            }

            if (input instanceof Request) {
                var requestHeaders = new Headers(input.headers || {});

                if (!requestHeaders.has('Nonce') && !requestHeaders.has('X-WC-Store-API-Nonce')) {
                    requestHeaders.set('Nonce', nonce);
                }

                input = new Request(input, { headers: requestHeaders });
                return originalFetch.call(this, input, init);
            }

            init = init || {};
            var headers = new Headers(init.headers || {});

            if (!headers.has('Nonce') && !headers.has('X-WC-Store-API-Nonce')) {
                headers.set('Nonce', nonce);
            }

            init.headers = headers;
            return originalFetch.call(this, input, init);
        };

        window.__jomtiZazuStoreApiNoncePatchInstalled = true;
    }
    if (
        window.wp &&
        window.wp.apiFetch &&
        !window.__jomtiZazuApiFetchMiddlewareInstalled
    ) {
        window.wp.apiFetch.use(function (options, next) {
            var nonce = getStoreApiNonce();

            if (nonce) {
                options.headers = options.headers || {};

                if (
                    !options.headers.Nonce &&
                    !options.headers['X-WC-Store-API-Nonce']
                ) {
                    options.headers.Nonce = nonce;
                }
            }

            return next(options);
        });

        window.__jomtiZazuApiFetchMiddlewareInstalled = true;
    }
    installStoreApiNonceFetchPatch();

    var title = decode(settings.title || 'Pay with Zazu');
    var description = decode(settings.description || 'Secure payment powered by Jomti.');

    var Label = function () {
        return el('span', { className: 'jomti-blocks-label' }, title);
    };

    var Content = function () {
        return el(
            'div',
            { className: 'jomti-checkout-card jomti-checkout-card--blocks' },
            el('p', { className: 'jomti-checkout-card__title' }, 'Secure Redirect Checkout'),
            el('p', { className: 'jomti-checkout-card__text' }, description)
        );
    };

    window.wc.wcBlocksRegistry.registerPaymentMethod({
        name: 'jomti_zazu',
        label: el(Label, null),
        ariaLabel: title,
        content: el(Content, null),
        edit: el(Content, null),
        canMakePayment: function () {
            return true;
        },
        supports: {
            features: settings.supports || ['products']
        }
    });
})();
