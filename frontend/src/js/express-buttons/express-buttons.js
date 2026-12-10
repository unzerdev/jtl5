import ErrorHandler from "../utils/errors";

/** @typedef {import('./types').ExpressButtonsOptions} ExpressButtonsOptions */
/** @typedef {import('./types').UnzerPaymentElement} UnzerPaymentElement */
/** @typedef {import('./types').UnzerSubmitResult} UnzerSubmitResult */

export default class ExpressButtons {
    /** @type {HTMLElement} */
    el;

    /** @type {ErrorHandler} */
    errorHandler;

    /** @type {ExpressButtonsOptions} */
    options;

    /** @type {Boolean} PayPal express payment is currently being started (prevents multiple payments on double click) */
    paypalPending = false;

    /**
     * @param {HTMLElement} el Container element holding the express buttons
     * @param {ExpressButtonsOptions} options
     */
    constructor(el, options) {
        this.el = el;
        this.el.dataset.unzerExpressButtonsInit = "1";
        // Only use the error container of these buttons (there may be multiple express button containers on the page)
        this.errorHandler = new ErrorHandler($(this.el).find('.error-container'), null);
        this.options = options;

        this.includeJs();
        this.boot();
    }

    /**
     * Load the Unzer UI components script once per page
     */
    includeJs() {
        if (
            !document.querySelector(
                'script[src*="static-v2.unzer.com/v2/ui-components/index.js"]'
            )
        ) {
            const script = document.createElement('script');
            script.type = 'module';
            script.src =
                'https://static-v2.unzer.com/v2/ui-components/index.js';
            document.head.appendChild(script);
        }
    }

    /**
     * Register the express buttons once the <unzer-payment> component is defined
     */
    boot() {
        customElements.whenDefined('unzer-payment').then(() => {
            /** @type {UnzerPaymentElement|null} */
            const unzerExpressPayment = this.el.querySelector('.unzer-express-payment');

            /** @type {HTMLElement|null} */
            const unzerPaypalExpress = this.el.querySelector('.unzer-paypal-express');

            /** @type {HTMLElement|null} */
            const unzerGooglePay = this.el.querySelector('.unzer-google-pay');

            /** @type {HTMLElement|null} */
            const unzerApplePay = this.el.querySelector('.unzer-apple-pay');

            if (!unzerExpressPayment) {
                return;
            }

            if (this.options.keyPairConfig) {
                unzerExpressPayment.setMerchantConfigData(
                    this.options.keyPairConfig
                );
            }

            if (unzerPaypalExpress) {
                this.registerPaypalExpress(unzerPaypalExpress, unzerExpressPayment);
            }

            if (unzerGooglePay) {
                this.registerGooglePay(unzerGooglePay, unzerExpressPayment);
                const container = unzerGooglePay.parentNode;
                unzerGooglePay.remove();
                container.appendChild(unzerGooglePay);
            }

            if (unzerApplePay) {
                this.registerApplePay(unzerApplePay, unzerExpressPayment);
                const container = unzerApplePay.parentNode;
                unzerApplePay.remove();
                container.appendChild(unzerApplePay);
            }
        }).catch(() => {
            this.showError();
        });
    }

    /**
     * @param {HTMLElement} unzerGooglePay The <unzer-google-pay> element
     * @param {UnzerPaymentElement} unzerExpressPayment
     */
    registerGooglePay(unzerGooglePay, unzerExpressPayment) {
        unzerExpressPayment.setGooglePayData({
            gatewayMerchantId: this.options.googlePay.gatewayMerchantId,
            merchantInfo: this.options.googlePay.merchantInfo,
            transactionInfo: {
                currencyCode: this.options.googlePay.transactionInfo.currencyCode,
                countryCode: this.options.googlePay.transactionInfo.countryCode,
                totalPriceStatus: 'ESTIMATED',
                checkoutOption: 'DEFAULT',
                totalPrice: this.options.googlePay.transactionInfo.totalPrice,
            },
            buttonOptions: {
                buttonColor: this.options.googlePay.buttonOptions.buttonColor,
                buttonSizeMode: this.options.googlePay.buttonOptions.buttonSize,
            },
            allowedCardNetworks: this.options.googlePay.allowedCardNetworks,
            allowCreditCards: this.options.googlePay.allowCreditCards,
            allowPrepaidCards: this.options.googlePay.allowPrepaidCards,
            billingAddressParameters: { format: 'FULL' },
            billingAddressRequired: true,
            emailRequired: true,
            shippingAddressRequired: true,
            shippingOptionRequired: false,
            shippingOptionParameters: {},
            onPaymentDataChangedCallback: () => ({}),
            /**
             * @param {Object} paymentData Google Pay PaymentData
             * @param {Function} approve
             * @param {Function} reject
             * @returns {Promise<void>}
             */
            onPaymentAuthorizedCallback: async (
                paymentData,
                approve,
                reject
            ) => {
                await this.onPaymentAuthorizedCallback(
                    's360_unzer_shop5:express:googlepay',
                    unzerExpressPayment,
                    [paymentData],
                    approve,
                    reject
                );
            },
        });
    }

    /**
     * @param {HTMLElement} unzerApplePay The <unzer-apple-pay> element
     * @param {UnzerPaymentElement} unzerExpressPayment
     */
    registerApplePay(unzerApplePay, unzerExpressPayment) {
        /** @type {Object} */
        const applePayPaymentRequest = {
            countryCode: this.options.applePay.countryCode,
            currencyCode: this.options.applePay.currencyCode,
            supportedNetworks: this.options.applePay.supportedNetworks,
            merchantCapabilities: this.options.applePay.merchantCapabilities,
            total: this.options.applePay.total,
            requiredShippingContactFields: [
                'postalAddress',
                'name',
                'email',
                'phone',
            ],
            requiredBillingContactFields: [
                'postalAddress',
                'name',
                'email',
                'phone',
            ],

            /**
             * @param {Object} paymentData Apple Pay payment
             * @param {Function} approve
             * @param {Function} reject
             * @param {{payment: {shippingContact: Object, billingContact: Object}}} event
             * @returns {Promise<void>}
             */
            onPaymentAuthorizedCallback: async (
                paymentData,
                approve,
                reject,
                event
            ) => {
                let shippingContact = event.payment.shippingContact; // Store the shipping contact data for express checkout
                let billingContact = event.payment.billingContact; // Store the billing contact data for express checkout

                await this.onPaymentAuthorizedCallback(
                    's360_unzer_shop5:express:applepay',
                    unzerExpressPayment,
                    [paymentData, shippingContact, billingContact],
                    approve,
                    reject
                );
            },
        };

        // applePayPaymentRequest.initApplePaySession = (applePaySession) => {
        //     const session = applePaySession;
        // };
        unzerExpressPayment?.setApplePayData(applePayPaymentRequest);
    }

    /**
     * @param {HTMLElement} paypalButton The <unzer-paypal-express> element
     * @param {UnzerPaymentElement} unzerExpressPayment
     */
    registerPaypalExpress(paypalButton, unzerExpressPayment) {
        paypalButton.id = 'unzer-paypal-button-' + Math.floor(Math.random() * 10000);
        paypalButton.addEventListener("click", async (/** @type {MouseEvent} */ event) => {
            event.stopPropagation();

            if (this.paypalPending) {
                return;
            }

            this.paypalPending = true;
            const redirecting = await this.onPaymentAuthorizedCallback('s360_unzer_shop5:express:paypal', unzerExpressPayment);

            // Allow a new attempt if the payment could not be started (on success we are redirected to PayPal)
            if (!redirecting) {
                this.paypalPending = false;
            }
        });
    }

    /**
     *
     * @param {String} endpoint
     * @param {UnzerPaymentElement} unzerExpressPayment
     * @param {Array} payload
     * @param {Function} approve
     * @param {Function} reject
     * @returns {Promise<Boolean>} true if the customer is redirected to the next step
     */
    async onPaymentAuthorizedCallback(
        endpoint,
        unzerExpressPayment,
        payload = [],
        approve = () => {},
        reject = () => {}
    ) {
        // Create the payment type
        let response;
        try {
            response = await unzerExpressPayment.submit();
        } catch (error) {
            reject();
            console.warn(error);
            this.showError();
            return false;
        }

        if (!response?.submitResponse?.success) {
            reject();
            this.showError();
            return false;
        }

        // Create the checkout session on the server (customer, shipping and payment method) first and only approve
        // the wallet payment (Google Pay / Apple Pay) if this succeeded. Otherwise, the wallet would show a success
        // although the checkout could not be started.
        /** @type {{success?: Boolean, redirectUrl?: String}} */
        let data;
        try {
            data = await this.ioRequest(endpoint, [response.submitResponse.data.id, ...payload]);
        } catch (error) {
            reject();
            console.warn(error);
            this.showError();
            return false;
        }

        if (data?.success === false) {
            reject();

            // The server saved an error alert in the session and may redirect e.g. to the registration form
            if (data.redirectUrl) {
                location.href = data.redirectUrl;
                return true;
            }

            this.showError();
            return false;
        }

        if (!data?.redirectUrl) {
            reject();
            this.showError();
            return false;
        }

        approve();
        location.href = data.redirectUrl;
        return true;
    }

    /**
     * Promise wrapper for a JTL IO request
     *
     * @param {String} name IO endpoint
     * @param {Array} params
     * @returns {Promise<Object>}
     */
    ioRequest(name, params) {
        return new Promise((resolve, reject) => {
            $.evo.io().request(
                { name, params },
                {},
                /**
                 * @param {*} error
                 * @param {Object} data
                 */
                (error, data) => (error ? reject(error) : resolve(data))
            );
        });
    }

    showError() {
        this.errorHandler.$wrapper.show();
    }
}