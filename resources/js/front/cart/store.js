import { createStore } from 'vuex';
let storage_cart = {
    name: 'pk_cart',
    cart: { count: 0 }
};
let messages = {
    error: window.trans.errorr,
    cartAdd: window.trans.cartadd,
    cartUpdate: window.trans.cartppdate,
    cartRemove:  window.trans.cartremove,
    couponSuccess: window.trans.couponsuccess,
    couponError: window.trans.couponerror,
}

class AgService {

    /**
     *
     * @returns {*}
     */
    getCart() {
        return axios.get('cart/get')
        .then(response => { return response.data })
        .catch(error => { return this.returnError(messages.error) })
    }

    /**
     *
     * @param item
     * @returns {*}
     */
    checkCart(ids) {
        return axios.post('cart/check', {ids: ids})
        .then(response => { return response.data })
        .catch(error => { return this.returnError(messages.error) })
    }


    /**
     *
     * @param item
     * @returns {*}
     */
    trackCartAddition(previous, current) {
        if (!window.fbq) return;

        const contents = Object.values(current.items || {}).flatMap(line => {
            const before = previous.items?.[line.id];
            const quantity = Number(line.quantity) - Number(before?.quantity || 0);
            const productId = line.associatedModel?.id;
            return quantity > 0 && productId
                ? [{id: String(productId), quantity, item_price: Number(line.price)}]
                : [];
        });
        if (!contents.length) return;

        window.fbq('track', 'AddToCart', {
            content_ids: [...new Set(contents.map(line => line.id))],
            contents,
            content_type: 'product',
            currency: 'EUR',
            value: contents.reduce((total, line) => total + line.quantity * line.item_price, 0),
        });
    }

    addToCart(item) {
        return axios.post('cart/add', {item: item})
        .then(response => {
            if (response.data.error) {
                this.returnError(response.data.error);
                return false;
            }

         /*   let product = response.data.items[item.id].associatedModel;

            window.dataLayer = window.dataLayer || [];
            window.dataLayer.push({ ecommerce: null });
            window.dataLayer.push({
                'event': 'add_to_cart',
                'ecommerce': {
                    'items': [ product.dataLayer ]
                }
            });*/

            this.returnSuccess(messages.cartAdd);
            return response.data
        })
        .catch(error => { return this.returnError(messages.error) })
    }

    /**
     *
     * @param item
     * @returns {*}
     */
    updateCart(item) {
        return axios.post('cart/update/' + item.id, {item: item})
        .then(response => {
            if (response.data.error) {
                this.returnError(response.data.error);
                return false;
            }

            this.returnSuccess(messages.cartUpdate);
            return response.data
        })
        .catch(error => { return this.returnError(messages.error) })
    }

    /**
     *
     * @param item
     * @returns {*}
     */
    removeItem(item) {
        return axios.get('cart/remove/' + item.id)
        .then(response => {
            this.returnSuccess(messages.cartRemove);
            return response.data
        })
        .catch(error => { return this.returnError(messages.error) })
    }

    /**
     *
     * @param coupon
     * @returns {*}
     */
    checkCoupon(coupon) {
        if ( ! coupon) {
            coupon = null;
        }
        return axios.get('cart/coupon/' + coupon)
        .then(response => {
            this.returnSuccess(messages.couponSuccess);
            return response.data
        })
        .catch(error => { return this.returnError(messages.error) })
    }

    /**
     *
     * @param option
     * @returns {*}
     */
    checkOptions(option, is_parent) {
        return axios.get('products/options/' + option + '?is_parent=' + is_parent)
        .then(response => {
            return response.data
        })
        .catch(error => { return this.returnError(messages.error) })
    }

    /**
     *
     * @param coupon
     * @returns {*}
     */
    updateLoyalty(loyalty) {
        if ( ! loyalty) {
            loyalty = null;
        }
        return axios.get('cart/loyalty/' + loyalty)
        .then(response => {
            this.returnSuccess(messages.couponSuccess);
            return response.data
        })
        .catch(error => { return this.returnError(messages.error) })
    }

    /**
     *
     * @returns {*}
     */
    getSettings() {
        return axios.get('settings/get')
        .then(response => { return response.data })
        .catch(error => { return this.returnError(messages.error) })
    }

    /**
     *
     * @param msg
     * @returns {*}
     */
    returnSettings(settings) {
        window.AGSettings = settings;
    }

    /**
     *
     * @param msg
     * @returns {*}
     */
    returnError(msg) {
        window.ToastWarning.fire(msg);
    }

    /**
     *
     * @param msg
     * @returns {*}
     */
    returnSuccess(msg) {
        window.ToastSuccess.fire(msg);
    }

    /**
     * Returns HR formated price string.
     *
     * @param price
     * @returns {string}
     */
    formatPrice(price) {
        return Number(price).toLocaleString('hr-HR', {
            style: 'currency',
            //currencyDisplay: 'narrowSymbol',
            currencyDisplay: 'symbol',
            currency: 'HRK'
        });
    }

    /**
     * Returns HR formated price string.
     *
     * @param price
     * @returns {string}
     */
    formatMainPrice(price) {
        return this.resolvePrice(price, true);
    }

    formatSecondaryPrice(price) {
        return this.resolvePrice(price, false);
    }

    resolvePrice(price, main) {
        if (price == null || !Number.isFinite(Number(price))) return '';
        const currencies = store.state.settings?.['currency.list'] || [];
        const currency = currencies.find(item =>
            Number(item.main) === Number(main) && (item.status == null || Number(item.status) === 1)
        );
        if (!currency) {
            return main ? Number(price).toLocaleString('hr-HR', {style: 'currency', currency: 'EUR'}) : '';
        }
        const amount = (Number(price) * Number(currency.value)).toLocaleString('hr-HR', {
            minimumFractionDigits: Number(currency.decimal_places),
            maximumFractionDigits: Number(currency.decimal_places),
        });
        return (currency.symbol_left || '') + amount + (currency.symbol_right || '');
    }

    /**
     * Calculate tax on items.
     * Item can be number or object.
     *
     * @param items
     * @return {string}
     */
    getDiscountAmount(price, special) {
        let discount = ((price - special) / price) * 100;

        return Math.round(discount).toFixed(0);
    }

    /**
     * Set discount and get result on price.
     *
     * @param items
     * @return {string}
     */
    setDiscount(discount, price) {
        let amount = price - (price * (discount / 100));

        return amount;
    }

    /**
     * Calculate tax on items.
     * Item can be number or object.
     *
     * @param items
     * @return {string}
     */
    calculateItemsTax(items) {
        let tax = 0;

        if (isNaN(items)) {
            for (const key in items) {
                tax += items[key].price - (items[key].price / (Number(items[key].attributes.tax.rate) / 100 + 1));
            }
        } else {
            tax = items - (items / 1.25);
        }

        return tax;
    }
}


class AgStorage {

    /**
     *
     * @returns {JSON}
     */
    getCart() {
        let item = localStorage.getItem(storage_cart.name);

        return (item && item != 'undefined') ? JSON.parse(item) : null;
    }

    /**
     *
     * @param value
     * @returns localStorage item
     */
    setCart(value) {
        return localStorage.setItem(storage_cart.name, JSON.stringify(value));
    }
}

/**/
const store = createStore({
    state: {
        storage: new AgStorage(),
        service: new AgService(),
        cart: storage_cart.cart,
        messages: messages,
        settings: null
    },

    actions: {
        /**
         *
         * @param context
         * @returns {*}
         */
        getCart(context) {
            context.commit('setCart');
        },

        /**
         *
         * @param context
         * @param item
         */
        addToCart(context, item) {
            let state = context.state;

            state.service.addToCart(item).then(cart => {
                if (cart) {
                    const previous = state.cart || {};
                    state.storage.setCart(cart);
                    state.cart = cart;
                    state.service.trackCartAddition(previous, cart);
                }
            });
        },

        /**
         *
         * @param context
         * @param item
         */
        updateCart(context, item) {
            let state = context.state;

            state.service.updateCart(item).then(cart => {
                if (cart) {
                    const previous = state.cart || {};
                    state.storage.setCart(cart);
                    state.cart = cart;
                    state.service.trackCartAddition(previous, cart);
                }
            });
        },

        /**
         *
         * @param context
         * @param item
         */
        removeFromCart(context, item) {
            let state = context.state;

            state.service.removeItem(item).then(cart => {
                state.storage.setCart(cart);
                state.cart = cart;
            });
        },

        /**
         *
         * @param context
         * @param ids
         */
        checkCart(context, ids) {
            let state = context.state;

            state.service.checkCart(ids).then(response => {
                if (!response?.cart) return;
                state.cart = response.cart;
                state.storage.setCart(response.cart);

                if (response.message && window.location.pathname != '/uspjeh') {
                    window.ToastWarningLong.fire(response.message)

                    if (window.location.pathname != '/kosarica') {
                        window.setTimeout(() => {
                            window.location.href = '/kosarica';
                        }, 5000);
                    }
                }

            })
        },

        /**
         *
         * @param context
         * @param coupon
         */
        checkCoupon(context, coupon) {
            let state = context.state;

            state.cart.coupon = coupon;
            state.storage.setCart(state.cart);

            state.service.checkCoupon(coupon).then(response => {
                if (response) {
                    state.service.returnSuccess(messages.couponSuccess);
                } else {
                    state.service.returnError(messages.couponError);
                }

                context.commit('setCart');
            });
        },

        /**
         *
         * @param context
         * @param coupon
         */
        updateLoyalty(context, loyalty) {
            let state = context.state;

            state.cart.loyalty = loyalty;
            state.storage.setCart(state.cart);

            state.service.updateLoyalty(loyalty).then(response => {
                if (response) {
                    state.service.returnSuccess(messages.couponSuccess);
                } else {
                    state.service.returnError(messages.couponError);
                }

                context.commit('setCart');
            });
        },

        /**
         *
         * @param context
         */
        flushCart(context) {
            context.state.cart = context.state.storage.setCart(storage_cart.cart);
        },

        /**
         *
         * @param context
         * @param item
         */
        getSettings(context, item) {
            let state = context.state;

            state.service.getSettings(item).then(settings => {
                if (settings) {
                    state.settings = settings;
                }
            });
        },
    },

    mutations: {

        /**
         *
         * @param state
         * @returns {*}
         */
        setCart(state) {
            return state.service.getCart().then(cart => {
                if (!cart) return;
                state.cart = cart;

                return state.storage.setCart(cart);
            });
        }
    },
});

export default store;
