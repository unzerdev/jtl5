<style>
    .apple-pay-button {
        display: inline-block;
        -webkit-appearance: -apple-pay-button;
        -apple-pay-button-type: buy;
        --apple-pay-button-width: 100%;
        --apple-pay-button-height: 30px;
        --apple-pay-button-border-radius: 5px;
        --apple-pay-button-padding: 5px 0px;
        width: 100%;
    }
    .apple-pay-button-black {
        -apple-pay-button-style: black;
    }
</style>

<div class="unzer-express-buttons"
     id="unzer-express-buttons-{$s360_unzer_express_buttons.variant}"
     data-unzer-payment-express-buttons="true"
     data-unzer-payment-express-buttons-options="{json_encode($s360_unzer_express_buttons.express_button_options)|escape:'html'}"
>
    <div class="error-container" style="display: none">
        <div class="alert alert-danger">
            {lang key='s360_hp_express_buttons_error' section='s360_unzer_shop5'}
        </div>
    </div>

    <unzer-payment class="unzer-express-payment"
               {if $s360_unzer_express_buttons.express_button_options.keyPairConfig}skipFetchingMerchantConfig{/if}
               publicKey="{$s360_unzer_express_buttons.publicKey}"
               locale="{$s360_unzer_express_buttons.locale}"
    >
        {if $s360_unzer_express_buttons.usePaypal}
            <div class="unzer-paypal-express-container mt-1">
                <unzer-paypal-express class="unzer-paypal-express"></unzer-paypal-express>
            </div>
        {/if}

        {if $s360_unzer_express_buttons.useGooglePay && $hpPayment.googlepay}
            <div class="unzer-google-pay-express-container mt-1">
                <unzer-google-pay class="unzer-google-pay"></unzer-google-pay>
            </div>
        {/if}

        {if $s360_unzer_express_buttons.useApplePay && $hpPayment.paymentRequest}
            <div class="unzer-applepay-express-container mt-1">
                <unzer-apple-pay class="unzer-apple-pay"></unzer-apple-pay>
            </div>
        {/if}
    </unzer-payment>
</div>