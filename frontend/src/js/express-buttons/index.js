import ExpressButtons from "./express-buttons";

document.addEventListener('DOMContentLoaded', function() {
    const expressButtons = document.querySelectorAll('[data-unzer-payment-express-buttons]');

    if (!expressButtons || expressButtons.length === 0) {
        return;
    }
    expressButtons.forEach(el => {
        if (!el.dataset.unzerExpressButtonsInit) {
            try {
                new ExpressButtons(el,JSON.parse(el.dataset.unzerPaymentExpressButtonsOptions) || {});
            } catch(err) {
                console.error(err);
            }
        }
    })
})