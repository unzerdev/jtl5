{include file="{$hpAdmin.adminTemplatePath}partials/_header.tpl"}

<div class="hp-admin-content">
    <form action="{$hpSettings.formAction}" method="post">
        {$jtl_token}
        <h3 class="subheading1">{__('settingsGeneral')}</h3>
        <hr class="mb-3" />

        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-use-express-paypal">{__('Use PayPal Express Checkout?')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <input type="checkbox" class="checkbox" name="use_express_paypal" id="hpSettings-use-express-paypal" {if !empty($hpSettings.config.use_express_paypal)}checked{/if} />
                <small class="form-text help-block text-muted">{__('Show the PayPal express button in the cart.')}</small>
            </div>
        </div>

        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-default_express_shipping_method_paypal">{__('Default shipping method for paypal express')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <select class="form-control" name="default_express_shipping_method_paypal" id="hpSettings-default_express_shipping_method_paypal">
                    <option value="">{__('choose')}</option>
                    {foreach $hpSettings.paymentMethods.paypal as $paymentMethod}
                        <option
                            value="{$paymentMethod.kVersandart}"
                            {if isset($hpSettings.config.default_express_shipping_method_paypal) && $hpSettings.config.default_express_shipping_method_paypal == $paymentMethod.kVersandart}selected{/if}
                        >
                            {$paymentMethod.cName}
                        </option>
                    {/foreach}
                </select>
                <small class="form-text help-block text-muted">{__('The shipping method to be used by default when checking out via paypal express.')}</small>
            </div>
        </div>

        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-use-express-applepay">{__('Use ApplePay Express Checkout?')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <input type="checkbox" class="checkbox" name="use_express_applepay" id="hpSettings-use-express-applepay" {if !empty($hpSettings.config.use_express_applepay)}checked{/if} />
                <small class="form-text help-block text-muted">{__('Show the ApplePay express button in the cart.')}</small>
            </div>
        </div>

        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-default_express_shipping_method_applepay">{__('Default shipping method for applepay express')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <select class="form-control" name="default_express_shipping_method_applepay" id="hpSettings-default_express_shipping_method_applepay">
                    <option value="">{__('choose')}</option>
                    {foreach $hpSettings.paymentMethods.applepay as $paymentMethod}
                        <option
                                value="{$paymentMethod.kVersandart}"
                                {if isset($hpSettings.config.default_express_shipping_method_applepay) && $hpSettings.config.default_express_shipping_method_applepay == $paymentMethod.kVersandart}selected{/if}
                        >
                            {$paymentMethod.cName}
                        </option>
                    {/foreach}
                </select>
                <small class="form-text help-block text-muted">{__('The shipping method to be used by default when checking out via applepay express.')}</small>
            </div>
        </div>

        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-use-express-googlepay">{__('Use GooglePay Express Checkout?')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <input type="checkbox" class="checkbox" name="use_express_googlepay" id="hpSettings-use-express-googlepay" {if !empty($hpSettings.config.use_express_googlepay)}checked{/if} />
                <small class="form-text help-block text-muted">{__('Show the GooglePay express button in the cart.')}</small>
            </div>
        </div>

        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-default_express_shipping_method_googlepay">{__('Default shipping method for googlepay express')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <select class="form-control" name="default_express_shipping_method_googlepay" id="hpSettings-default_express_shipping_method_googlepay">
                    <option value="">{__('choose')}</option>
                    {foreach $hpSettings.paymentMethods.googlepay as $paymentMethod}
                        <option
                                value="{$paymentMethod.kVersandart}"
                                {if isset($hpSettings.config.default_express_shipping_method_googlepay) && $hpSettings.config.default_express_shipping_method_googlepay == $paymentMethod.kVersandart}selected{/if}
                        >
                            {$paymentMethod.cName}
                        </option>
                    {/foreach}
                </select>
                <small class="form-text help-block text-muted">{__('The shipping method to be used by default when checking out via googlepay express.')}</small>
            </div>
        </div>

        {* PQ Selector Bestellabschluss Form *}
        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-express_buttons_selector_mini_basket">{__('PQ-Selector for Express Checkout Buttons (Mini-Basket)')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <input type="text" class="form-control" name="express_buttons_selector_mini_basket" id="hpSettings-express_buttons_selector_mini_basket" placeholder=".cart-dropdown-buttons" value="{if isset($hpSettings.config.express_buttons_selector_mini_basket)}{$hpSettings.config.express_buttons_selector_mini_basket}{else}.cart-dropdown-buttons{/if}" />
                <small class="form-text help-block text-muted">{__('The PHP Query Selector for the injection of the express checkout buttons into the cart (Mini-Basket).')}</small>
            </div>
        </div>
        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-express_buttons_method_mini_basket">{__('PQ-Method for the Express Checkout Buttons (Mini-Basket)')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <select class="form-control" name="express_buttons_method_mini_basket" id="hpSettings-express_buttons_method_mini_basket">
                    <option value="append" {if isset($hpSettings.config.express_buttons_method_mini_basket) && $hpSettings.config.express_buttons_method_mini_basket == 'append' || empty($hpSettings.config.express_buttons_method_mini_basket)}selected{/if}>{__('hpSettingsAppend')}</option>
                    <option value="prepend" {if isset($hpSettings.config.express_buttons_method_mini_basket) && $hpSettings.config.express_buttons_method_mini_basket == 'prepend'}selected{/if}>{__('hpSettingsPrepend')}</option>
                    <option value="before" {if isset($hpSettings.config.express_buttons_method_mini_basket) && $hpSettings.config.express_buttons_method_mini_basket == 'before'}selected{/if}>{__('hpSettingsBefore')}</option>
                    <option value="after" {if isset($hpSettings.config.express_buttons_method_mini_basket) && $hpSettings.config.express_buttons_method_mini_basket == 'after'}selected{/if}>{__('hpSettingsAfter')}</option>
                    <option value="replaceWith" {if isset($hpSettings.config.express_buttons_method_mini_basket) && $hpSettings.config.express_buttons_method_mini_basket == 'replaceWith'}selected{/if}>{__('hpSettingsReplace')}</option>
                </select>
                <small class="form-text help-block text-muted">{__('The PHP Query Method for the injection of the express checkout buttons into the cart. (Mini-Basket)')}</small>
            </div>
        </div>
        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-express_buttons_selector_basket_page">{__('PQ-Selector for Express Checkout Buttons (Basket Page)')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <input type="text" class="form-control" name="express_buttons_selector_basket_page" id="hpSettings-express_buttons_selector_basket_page" placeholder="#cart-checkout-btn" value="{if isset($hpSettings.config.express_buttons_selector_basket_page)}{$hpSettings.config.express_buttons_selector_basket_page}{else}#cart-checkout-btn{/if}" />
                <small class="form-text help-block text-muted">{__('The PHP Query Selector for the injection of the express checkout buttons into the cart (Basket Page).')}</small>
            </div>
        </div>
        <div class="form-group form-row">
            <label class="col col-sm-4 col-form-label text-sm-right" for="hpSettings-express_buttons_method_basket_page">{__('PQ-Method for the Express Checkout Buttons (Basket Page)')}</label>
            <div class="col-sm pl-sm-3 order-last order-sm-2 ">
                <select class="form-control" name="express_buttons_method_basket_page" id="hpSettings-express_buttons_method_basket_page">
                    <option value="append" {if isset($hpSettings.config.express_buttons_method_basket_page) && $hpSettings.config.express_buttons_method_basket_page == 'append'}selected{/if}>{__('hpSettingsAppend')}</option>
                    <option value="prepend" {if isset($hpSettings.config.express_buttons_method_basket_page) && $hpSettings.config.express_buttons_method_basket_page == 'prepend'}selected{/if}>{__('hpSettingsPrepend')}</option>
                    <option value="before" {if isset($hpSettings.config.express_buttons_method_basket_page) && $hpSettings.config.express_buttons_method_basket_page == 'before'}selected{/if}>{__('hpSettingsBefore')}</option>
                    <option value="after" {if isset($hpSettings.config.express_buttons_method_basket_page) && $hpSettings.config.express_buttons_method_basket_page == 'after' || empty($hpSettings.config.express_buttons_method_basket_page)}selected{/if}>{__('hpSettingsAfter')}</option>
                    <option value="replaceWith" {if isset($hpSettings.config.express_buttons_method_basket_page) && $hpSettings.config.express_buttons_method_basket_page == 'replaceWith'}selected{/if}>{__('hpSettingsReplace')}</option>
                </select>
                <small class="form-text help-block text-muted">{__('The PHP Query Method for the injection of the express checkout buttons into the cart. (Basket Page)')}</small>
            </div>
        </div>

        {* Save Button *}
        <div class="save-wrapper">
            <button class="btn btn-primary" type="submit" name="saveExpressCheckout" value="1">
                <i class="fal fa-save"></i>&nbsp; {__('save')}
            </button>
        </div>
    </form>
</div>