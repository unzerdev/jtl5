import ErrorHandler from "../utils/errors";

export default class
{
    inputNames = {
        'resourceId': 'paymentData[resourceId]',
        'customerId': 'paymentData[customerId]',
        'threatMetrixId': 'paymentData[threatMetrixId]',
        'saveInfo': 'paymentData[saveInfo]'
    };

    unzerCheckout = null;
    unzerPayment = null;

    /** @type {HTMLElement|null} mandate element shown while a stored SEPA type is selected */
    sepaMandate = null;

    /** @type {HTMLElement[]} detached elements of the "new payment" form while a stored type is selected */
    detachedNewPaymentElements = [];

    /**
     * @param {HTMLElement} el
     * @param {{component: string, hasSavedInfo: boolean, autoSubmit: boolean, ?customer: object, ?basket:object, ?submitButton: string, ?isB2B: boolean}} settings
     */
    constructor(el, settings) {
        this.el = el;
        this.settings = settings;
        this.customElement = "unzer-" + settings.component;
        this.submitButton = document.querySelector(settings.submitButton);
        this.errorHandler = new ErrorHandler();

        this.boot();
        this.register();
    }

    boot() {
        this.initUnzerCheckoutButton();
    }

    register() {
        // form
        this.submitButton?.addEventListener('click', e => {
            e.preventDefault();

            // Submit the form when we use a saved payment instead of the UI component.
            // Stored types which require a mandate (SEPA) are submitted via <unzer-checkout> instead (see onPaymentSubmit)
            if (!this.settings.storedTypeMandate && this.isStoredTypeSelected()) {
                this.el.closest('form').submit();
            }
        });

        // Radio Group for saved payment data
        if (this.settings.hasSavedInfo) {
            const radioButtons = this.el.querySelectorAll("input[name='" + this.inputNames.resourceId + "']");

            for (let i = 0; i < radioButtons.length; i++) {
                radioButtons[i].addEventListener('change', (event) => {
                    const targetElement = event.target;

                    // Stored type which requires a mandate: keep the UI component and swap
                    // the "new payment" form with the mandate component (only one mandate at a time)
                    if (this.settings.storedTypeMandate) {
                        if (targetElement.value !== 'new') {
                            this.showStoredTypeMandate();
                        } else {
                            this.hideStoredTypeMandate();
                        }

                        return;
                    }

                    const unzerElementWrapper = this.el.querySelector('unzer-payment');
                    unzerElementWrapper.hidden = targetElement.value !== 'new';

                    if (targetElement.value !== 'new') {
                        this.destroyUnzerCheckoutButton();
                    } else {
                        this.initUnzerCheckoutButton();
                    }
                });
            }

            document
                .querySelector("input[name='" + this.inputNames.resourceId + "']:checked")
                .dispatchEvent(new Event('change'));
        }
    }

    mounted() {
        if (! this.unzerCheckout) {
            return;
        }

        // this.unzerCheckout.autoDisable = true;
        this.unzerCheckout.onPaymentSubmit = this.onPaymentSubmit.bind(this);

        // Small style fix if needed
        if (this.unzerCheckout.shadowRoot.querySelector('.unzer-checkout')) {
            this.unzerCheckout.shadowRoot.querySelector('.unzer-checkout').style.width = '100%';
        }

        // Merchant Config
        if (this.settings.merchantConfig) {
            this.unzerPayment.setMerchantConfigData(this.settings.merchantConfig);
        }

        // Set customer data if available
        if (this.settings.customer) {
            if (this.settings.isB2B) {
                this.settings.customer.customerSettings = {'type': 'B2B'};
            }

            this.unzerPayment.setCustomerData(this.settings.customer);
        }

        // Set basket data if available
        if (this.settings.basket) {
            this.unzerPayment.setBasketData(this.settings.basket);
        }

        // Autosubmit form
        if (this.settings.autoSubmit) {
            // document.querySelector('unzer-checkout > button[type="submit"]').click();
            this.submitButton?.click();
        }
    }

    /**
     * Whether a stored (saved) payment type is selected instead of a new one.
     * @returns {boolean}
     */
    isStoredTypeSelected() {
        if (!this.settings.hasSavedInfo) {
            return false;
        }

        const checked = this.el.querySelector("input[name='" + this.inputNames.resourceId + "']:checked");
        return !!checked && checked.value !== 'new';
    }

    /**
     * Replace the "new payment" form with the mandate component for stored types.
     * The mandate is always one-off (recurring=false) for stored types.
     */
    showStoredTypeMandate() {
        const unzerPayment = this.el.querySelector('unzer-payment');
        if (!unzerPayment || this.sepaMandate) {
            return;
        }

        this.detachedNewPaymentElements = Array.from(unzerPayment.children);
        this.detachedNewPaymentElements.forEach(child => child.remove());

        this.sepaMandate = document.createElement('unzer-sepa-mandate');
        this.sepaMandate.setAttribute('recurring', 'false');
        unzerPayment.appendChild(this.sepaMandate);
        this.errorHandler.hide();
    }

    /**
     * Remove the mandate component and restore the "new payment" form.
     */
    hideStoredTypeMandate() {
        const unzerPayment = this.el.querySelector('unzer-payment');
        if (!unzerPayment || !this.sepaMandate) {
            return;
        }

        this.sepaMandate.remove();
        this.sepaMandate = null;
        this.detachedNewPaymentElements.forEach(child => unzerPayment.appendChild(child));
        this.detachedNewPaymentElements = [];
        this.errorHandler.hide();
    }

    onPaymentSubmit(response) {
        try {
            // Stored type with mandate: the mandate component creates no type,
            // the selected stored type id is posted via the radio button and charged server side.
            if (this.settings.storedTypeMandate && this.isStoredTypeSelected()) {
                if (!response.submitResponse || !response.submitResponse.success) {
                    // do not charge the stored type and do not retry
                    throw new Error(response.submitResponse?.message ?? 'Failed payment response: ' + JSON.stringify(response, null, 2));
                }

                this.appendCustomerAndThreatMetrix(response);
                this.el.closest('form').submit();
                return;
            }

            if (this.settings.component === 'card' && response.submitResponse?.success !== true) {
                if (!response.submitResponse || response.submitResponse.status !== 'SUCCESS') {
                    throw new Error(response.submitResponse.message ?? 'Failed payment response: ' + JSON.stringify(response, null, 2));
                }
            } else {
                if (!response.submitResponse || !response.submitResponse.success) {
                    throw new Error(response.submitResponse.message ?? 'Failed payment response: ' + JSON.stringify(response, null, 2));
                }
            }

            console.log({ response });

            // Append payment resource id
            const resourceIdInput = document.createElement('input');
            resourceIdInput.setAttribute('type', 'hidden');
            resourceIdInput.setAttribute('name', this.inputNames.resourceId);
            resourceIdInput.setAttribute('value', response.submitResponse.data.id);
            this.el.appendChild(resourceIdInput);

            this.appendCustomerAndThreatMetrix(response);

            // COF payments
            if (response.saveInfoValue) {
                const saveInfoValueInput = document.createElement('input');
                saveInfoValueInput.setAttribute('type', 'hidden');
                saveInfoValueInput.setAttribute('name', this.inputNames.saveInfo);
                saveInfoValueInput.setAttribute('value', JSON.stringify(response.submitResponse.data));
                this.el.appendChild(saveInfoValueInput);
            }

            // submit ids to server side intergration to perform payment transaction
            this.el.closest('form').submit();
        } catch(err) {
            this.logError(err);
        }
    }

    appendCustomerAndThreatMetrix(response) {
        // append customer id
        if (response.customerResponse && response.customerResponse.success) {
            const customerIdInput = document.createElement('input');
            customerIdInput.setAttribute('type', 'hidden');
            customerIdInput.setAttribute('name', this.inputNames.customerId);
            customerIdInput.setAttribute('value', response.customerResponse.data.id);
            this.el.appendChild(customerIdInput);
        }

        // append threatmetrix id
        if (response.threatMetrixId) {
            const threatmetrixIdInput = document.createElement('input');
            threatmetrixIdInput.setAttribute('type', 'hidden');
            threatmetrixIdInput.setAttribute('name', this.inputNames.threatMetrixId);
            threatmetrixIdInput.setAttribute('value', response.threatMetrixId);
            this.el.appendChild(threatmetrixIdInput);
        }
    }

    logError(err) {
        this.errorHandler.show(err);
        console.error('Unzer UI Component Error', {err})
    }

    initUnzerCheckoutButton() {
        // Only wrap the submit button once
        if (document.querySelector('unzer-checkout')) {
            return;
        }

        const wrapper = document.createElement('unzer-checkout');

        if (this.submitButton) {
            // Wrap Submit Button with <unzer-checkout /> for
            // "automatic handling for enabling/disabling the submit button depending on the current status,
            // and showing/hiding of brand icons."
            wrapper.id = "unzer-checkout-wrapper"
            this.submitButton.parentNode.insertBefore(wrapper, this.submitButton);
            wrapper.appendChild(this.submitButton);
            this.submitButton.id = 'unzerUiComponentCheckoutBtn';
        } else {
            this.el.appendChild(wrapper);
        }

        // Wait for ui components to be loaded
        // Promise.all([
        //     customElements.whenDefined("unzer-payment"),
        //     customElements.whenDefined("unzer-checkout"),
        //     customElements.whenDefined(this.customElement)
        // ]).then(() => {
        customElements.whenDefined("unzer-payment").then(() => {
            this.unzerPayment = document.querySelector('unzer-payment');
            this.unzerCheckout = document.querySelector('unzer-checkout');
            this.mounted();
        })
        .catch((err) => this.logError(err));
    }

    destroyUnzerCheckoutButton() {
        const unzerCheckoutWrapper = document.querySelector('unzer-checkout');
        this.submitButton.disabled = false;

        if (unzerCheckoutWrapper) {
            while (unzerCheckoutWrapper.firstChild) {
                unzerCheckoutWrapper.parentNode.insertBefore(unzerCheckoutWrapper.firstChild, unzerCheckoutWrapper);
            }
            unzerCheckoutWrapper.remove();
        }
    }
}